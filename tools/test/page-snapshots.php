<?php
/**
 * Page snapshots — capture every fixture page's rendered HTML, normalize away per-render
 * churn, and diff it against a committed baseline.
 *
 * THIS FILE NEEDS A SERVED FIXTURE SITE, which nothing else under `tools/test/` does.
 * (`control-order-test.php` is already documented as "not pure and cannot be", but it still
 * runs against no world at all — its impurity is that it sees all three registration
 * constructors at once. This one is impure in a larger way: no site, no run.) That
 * dependency is the entire point of the file, for the reason below. The pure half —
 * normalization, diffing, and deriving the page set — is callable with no WordPress and no
 * network, and `page-snapshot-normalize-test.php` is what exercises it.
 *
 * WHY IT EXISTS: THE FIXTURE PAGES ARE THE ONLY CORPUS RENDERED THE WAY A VISITOR GETS IT.
 * `wp bws render-tag` and `tools/harvest-replay/replay-tags.php` both call
 * GenerateBlocks_Register_Dynamic_Tag::replace_tags() directly. That DOES reach
 * `generateblocks_dynamic_tag_replacement` — the filter is applied inside replace_tags()
 * itself. An earlier version of this header said the opposite, on a measurement that did
 * not reproduce: re-measured 2026-08-24, `{{text key:bws_zero_probe}}` through render-tag
 * returns three bytes, the third being the trailing space includes/hooks.php's guard adds
 * to a bare '0'. `verify.php` now pins that rather than leaving it to prose.
 *
 * What a direct call cannot produce is the RENDER AROUND the tag: `$block` arrives as
 * array(), so anything keyed on real block markup or GB's block-name gate is unreachable;
 * `--loop-item` fakes only queryType 'WP_Query', so a TERM or USER query loop cannot be
 * produced at any flag combination; and the_content filters, wptexturize included, never
 * run. The loop gap is the load-bearing one — it is the exact shape of the leak this
 * instrument was built to measure, so acceptance evidence for it cannot come from
 * render-tag. That is also what keeps the mandatory-visible-blocks rule load-bearing
 * rather than hygiene: a matrix row that never became a block is outside this instrument.
 *
 * THE PAGE SET COMES FROM THE MANIFEST, NOT FROM A LIST KEPT HERE. A hand-kept URL list
 * would be a second source of truth over the blueprint, which is the same objection that
 * rejected a matrix-row runner (spec D24). Three provenances, and the rule holds for all
 * three because the blueprint states or implies every one of them:
 *
 *   POST-DERIVED   Every `posts` entry carrying a `content_builder` is a page built to be
 *                  looked at, so it is worth pinning; a new fixture page enters the set by
 *                  existing. Guarded by the permalink comparison below.
 *   DERIVED        A post-type archive exists because a post type does, and a date archive
 *                  exists because a post has a date. Both are read off the manifest rather
 *                  than written down twice, so a new CPT gets its archive for free and the
 *                  date archive follows the post that creates it.
 *   DECLARED       URLs that exist because of a REQUEST SHAPE — a search query, a path
 *                  nothing claims, the site root. Nothing implies them, so the manifest's
 *                  `context_pages` states them. They are still blueprint facts: a search
 *                  term matches because of what this blueprint seeds.
 *
 * THE LAST TWO CANNOT USE THE PERMALINK GUARD, so they carry a body class instead. There is
 * no permalink to compare a request-shaped URL against, and their failure mode is the one
 * this instrument is blindest to: an archive that empties, or a front page that acquires a
 * static assignment, degrades into a document that normalizes perfectly well and diffs clean
 * forever. Each such row states the class its page must carry, asserted on the RAW response
 * before normalization, and a miss is a capture BLOCKER rather than a warning — a degraded
 * page must not be allowed to become the baseline that hides it.
 *
 * PERMALINKS ARE DERIVED, AND THE DERIVATION IS PINNED. With no WordPress there is no
 * `get_permalink()`, so the URL is built from the manifest: a `page` is `/<slug>/` and any
 * other post type is `/<post_type>/<slug>/`. That rule can rot (a rewrite slug, a changed
 * permastruct) and would rot SILENTLY, capturing 404s that normalize to a stable
 * diff-clean baseline. So when WordPress IS loaded — which is the case verify.php runs in —
 * every derived URL is compared against `get_permalink()` and a divergence is reported as a
 * failure. The cheap path stays cheap and cannot drift unobserved.
 *
 * CAPTURE IS HOST-SIDE BY NECESSITY. The repo is bind-mounted READ-ONLY into the container,
 * so nothing running under `wp eval-file` can write `tools/test/snapshots/`. Comparison
 * only reads, so it runs happily in either place; capture runs on the host.
 *
 * WHAT A CLEAN DIFF PROVES, AND WHAT IT DOES NOT: `docs/update-triggers.md` owns that rule.
 * `docs/testbed.md` owns operating this. Neither is restated here.
 *
 * Run (host, from the repo root):
 *   php tools/test/page-snapshots.php --capture    # write/refresh the baseline
 *   php tools/test/page-snapshots.php              # compare against it (exit 1 on diff)
 *   php tools/test/page-snapshots.php --base-url=https://other.test
 *
 * As a library (verify.php does this):
 *   require .../page-snapshots.php;  bws_page_snapshot_compare_all( $opts );
 *
 * @package BWS_Dynamic_Tags
 */

/** The fixture site this instrument points at unless told otherwise. */
define( 'BWS_PAGE_SNAPSHOT_DEFAULT_BASE_URL', 'https://testbed.test' );

/** Where the committed baseline lives. */
define( 'BWS_PAGE_SNAPSHOT_DIR', __DIR__ . '/snapshots' );

/** The blueprint whose manifest supplies the page set. */
define( 'BWS_PAGE_SNAPSHOT_MANIFEST', dirname( __DIR__ ) . '/fixtures/core-structures/manifest.php' );

/** The dependency-version record a snapshot diff is read against. */
define( 'BWS_PAGE_SNAPSHOT_ENV_RECORD', dirname( __DIR__ ) . '/fixtures/core-structures/env-versions.php' );

/* -------------------------------------------------------------------------
 * The page set
 * ---------------------------------------------------------------------- */

/**
 * Every fixture page worth snapshotting, as key => array( post_type, slug, path ).
 *
 * The `content_builder` key is the selector: it marks an entry whose content was generated
 * to be READ, which is exactly the population a rendered-output baseline is about. Fixture
 * entries with no builder (relationship targets carrying only field values, the two
 * products that exist only to be iterated, and the wp_block pattern, which has no permalink
 * at all) render none of our tags and would contribute a page of theme chrome to every diff.
 */
function bws_page_snapshot_pages( $manifest = null ) {
	if ( null === $manifest ) {
		$manifest = require BWS_PAGE_SNAPSHOT_MANIFEST;
	}

	$out = array();

	// PRODUCTS JOIN THE POSTS, rather than getting a loop of their own. A WooCommerce
	// product IS a post — the whole finding FW-100 rests on — so a product carrying a
	// builder is post-derived in exactly the sense this loop means, and giving it a
	// second loop would duplicate the permastruct rule below at the one place it is
	// most likely to rot. The blueprint spells a product's slug `slug` (WooCommerce's
	// CRUD name for it) where a post spells it `post_name`, so the key is normalized
	// here and nothing else changes.
	$post_entries = (array) ( isset( $manifest['posts'] ) ? $manifest['posts'] : array() );

	foreach ( (array) ( isset( $manifest['products'] ) ? $manifest['products'] : array() ) as $key => $entry ) {
		$post_entries[ $key ] = array(
			'post_name'       => isset( $entry['slug'] ) ? $entry['slug'] : '',
			'post_type'       => 'product',
			'content_builder' => isset( $entry['content_builder'] ) ? $entry['content_builder'] : '',
		);
	}

	foreach ( $post_entries as $key => $entry ) {
		if ( empty( $entry['content_builder'] ) || empty( $entry['post_name'] ) ) {
			continue;
		}

		$type = isset( $entry['post_type'] ) ? $entry['post_type'] : 'post';
		$slug = $entry['post_name'];

		// A PAGE under a parent lives at /parent/child/, not /child/. The chain is read off the
		// manifest's own `post_parent` keys; the depth cap only stops a mistyped cycle.
		$segments = array( $slug );
		$cursor   = $entry;
		while ( 'page' === $type && ! empty( $cursor['post_parent'] ) && isset( $post_entries[ $cursor['post_parent'] ] ) && count( $segments ) < 10 ) {
			$cursor = $post_entries[ $cursor['post_parent'] ];
			array_unshift( $segments, $cursor['post_name'] );
		}
		$slug_path = implode( '/', $segments );

		$out[ $key ] = array(
			'key'        => $key,
			'provenance' => 'post',
			'post_type'  => $type,
			'slug'       => $slug,
			// The derivation the docblock describes, and the thing
			// bws_page_snapshot_assert_permalinks() checks when WP is around.
			// `page` AND `post` are flat under this site's /%postname%/ permastruct;
			// every other type is prefixed. The rule can rot, which is exactly what
			// bws_page_snapshot_assert_permalinks() exists to catch under WP.
			'path'       => in_array( $type, array( 'page', 'post' ), true ) ? "/{$slug_path}/" : "/{$type}/{$slug}/",
		);
	}

	// DERIVED — a post-type archive exists because a post type does, so it enters the set
	// the same way a page does: by the blueprint declaring the type. A new CPT gets its
	// archive snapshot with no registration step, which is the manifest-derived property
	// this file already has for singles, one level up.
	foreach ( (array) ( isset( $manifest['defines']['post_types'] ) ? $manifest['defines']['post_types'] : array() ) as $type ) {
		$out[ 'ctx-pta-' . $type ] = array(
			'key'        => 'ctx-pta-' . $type,
			'provenance' => 'derived',
			// `?bwsfx_scope=core` is the fixture mu-plugin's narrowing (schema.php,
			// bws_fixture_core_structures_scope_archive): the archive lists every post of the
			// type a visitor may see, so without it another fixture set's post moves the page.
			'path'       => "/{$type}/?bwsfx_scope=core",
			'body_class' => 'post-type-archive-' . $type,
		);
	}

	// DERIVED — the date archive's URL IS a post's date, so it is read off the post rather
	// than written down twice. Declaring it instead is what made the C1 row depend on the
	// month the fixture happened to be seeded in; deriving it means the row follows the
	// post that creates it. Only a post pinning `post_date` qualifies: an unpinned one is
	// dated at insert and would move the archive under the baseline.
	foreach ( (array) ( isset( $manifest['posts'] ) ? $manifest['posts'] : array() ) as $key => $entry ) {
		// OPT-IN, not implied by the date. A second pinned post exists to lead the
		// latest-posts home, and its month is full of other plugins' fixtures — an
		// archive row there would pin THEIR content and move whenever they reseed. So a
		// post says whether its archive is one a row actually names.
		if ( empty( $entry['post_date'] ) || empty( $entry['date_archive'] ) ) {
			continue;
		}

		$parts = explode( '-', substr( (string) $entry['post_date'], 0, 7 ) );

		if ( 2 !== count( $parts ) ) {
			continue;
		}

		$path = '/' . $parts[0] . '/' . $parts[1] . '/';

		// Two pinned posts in the same month are one archive, not two rows.
		$out[ 'ctx-date-' . $parts[0] . $parts[1] ] = array(
			'key'        => 'ctx-date-' . $parts[0] . $parts[1],
			'provenance' => 'derived',
			'path'       => $path,
			'body_class' => 'date',
		);
	}

	// DECLARED — URLs that exist because of a request shape. Nothing implies them, so the
	// blueprint states them; see the manifest's own `context_pages` comment for why they
	// live there and not here.
	foreach ( (array) ( isset( $manifest['context_pages'] ) ? $manifest['context_pages'] : array() ) as $key => $entry ) {
		if ( empty( $entry['path'] ) ) {
			continue;
		}

		$row = array(
			'key'        => $key,
			'provenance' => 'declared',
			'path'       => $entry['path'],
		);

		if ( ! empty( $entry['body_class'] ) ) {
			$row['body_class'] = $entry['body_class'];
		}

		if ( isset( $entry['expect_status'] ) ) {
			$row['expect_status'] = (int) $entry['expect_status'];
		}

		$out[ $key ] = $row;
	}

	ksort( $out );

	return $out;
}

/**
 * The body class a page must carry, or '' when the row asserts none.
 *
 * WHY A DECLARED URL NEEDS THIS AND A POST-DERIVED ONE DOES NOT. A post-derived path is
 * checked against get_permalink() (below), which catches a stale derivation. A declared or
 * context-derived path has no permalink to compare against, and its failure mode is the one
 * this whole instrument is most blind to: an archive that empties, or a front page that
 * gets assigned, degrades into a page that normalizes perfectly well and diffs clean
 * forever. The class is the cheapest thing that distinguishes "this is still a date
 * archive" from "this is now a 404".
 *
 * Pure: no filesystem, no network.
 *
 * @param array $page One page-set row.
 * @return string Expected body class token, '' when the row asserts none.
 */
function bws_page_snapshot_expected_body_class( array $page ) {
	return isset( $page['body_class'] ) ? (string) $page['body_class'] : '';
}

/**
 * Whether a fetched document carries a body class token.
 *
 * Runs on the RAW response, before normalization, deliberately: an assertion made against
 * normalized output can be silently defeated by a later normalization rule, which is how the
 * permalink derivation acquired the blind spot this function exists to cover.
 *
 * Matches the token within the class attribute rather than anywhere in the document, so a
 * theme printing the word elsewhere cannot satisfy it.
 *
 * Pure: no filesystem, no network.
 *
 * @param string $html  Raw response body.
 * @param string $token Expected class token ('' asserts nothing and always passes).
 * @return bool
 */
function bws_page_snapshot_has_body_class( $html, $token ) {
	if ( '' === $token ) {
		return true;
	}

	if ( ! preg_match( '/<body\b([^>]*)>/i', (string) $html, $tag ) ) {
		return false;
	}

	// Quote style is matched per-variant rather than with a backreference: WordPress
	// themes emit either, and the two-pattern form stays readable in a single-quoted
	// PHP literal where an escaped delimiter would not.
	if ( ! preg_match( '/\bclass\s*=\s*"([^"]*)"/i', $tag[1], $m )
		&& ! preg_match( "/\bclass\s*=\s*'([^']*)'/i", $tag[1], $m ) ) {
		return false;
	}

	$classes = preg_split( '/\s+/', trim( $m[1] ) );

	return in_array( $token, (array) $classes, true );
}

/**
 * Compare every derived path against WordPress's own permalink.
 *
 * Returns human-readable mismatch strings (empty array = agreement). This is what keeps the
 * WordPress-free derivation above from rotting silently: a stale rule would otherwise
 * capture 404 pages, which normalize perfectly well and diff clean forever.
 *
 * Needs WordPress; a no-op without it.
 */
function bws_page_snapshot_assert_permalinks( array $pages, $base_url ) {
	$bad = array();

	if ( ! function_exists( 'get_posts' ) || ! function_exists( 'get_permalink' ) ) {
		return $bad;
	}

	foreach ( $pages as $page ) {
		// Post-derived rows only. A derived or declared context URL has no post behind
		// it and nothing for get_permalink() to answer; what guards those is the body
		// class assert in bws_page_snapshot_capture_all(), which is a different axis and
		// not a weaker version of this one.
		if ( 'post' !== ( isset( $page['provenance'] ) ? $page['provenance'] : 'post' ) ) {
			continue;
		}

		$found = get_posts(
			array(
				'name'        => $page['slug'],
				'post_type'   => $page['post_type'],
				'post_status' => 'publish',
				'numberposts' => 1,
			)
		);

		if ( ! $found ) {
			$bad[] = sprintf(
				'%s: no published %s with slug "%s" — is the site seeded?',
				$page['key'],
				$page['post_type'],
				$page['slug']
			);
			continue;
		}

		$actual  = (string) get_permalink( $found[0] );
		$derived = rtrim( $base_url, '/' ) . $page['path'];

		if ( $actual !== $derived ) {
			$bad[] = sprintf(
				'%s: derived %s but WordPress says %s — the permalink rule in page-snapshots.php is stale.',
				$page['key'],
				$derived,
				$actual
			);
		}
	}

	return $bad;
}

/* -------------------------------------------------------------------------
 * Fetching
 * ---------------------------------------------------------------------- */

/**
 * Fetch one URL, cache-busted.
 *
 * THE BUST IS NOT OPTIONAL. Front-end pages are LiteSpeed-cached, so a plain request can
 * return a page rendered before the change under test — which reads as "no diff", the pass
 * condition, from an instrument that never saw the new code. `docs/testbed.md` §The page
 * cache has the rest, including why `$RANDOM` cannot be used to generate the value.
 *
 * The value is unique per CALL rather than per run: a retry of one URL inside a single run
 * must not be served the entry the first attempt just created.
 *
 * Returns array( 'body' => string, 'error' => string|null, 'status' => int ).
 */
function bws_page_snapshot_fetch( $url, $expect_status = 200 ) {
	static $seq = 0;

	$expect_status = (int) $expect_status;

	// UNIQUE ACROSS PROCESSES, not merely within one. `time()` alone collides between two
	// runs started in the same second, and a collision means the second run is served the
	// entry the first one created — a page rendered BEFORE the change under test. That reads
	// as "no diff", the pass condition, from an instrument that never saw the new code:
	// precisely the silent failure the bust exists to prevent.
	$seq++;
	$bust = sprintf( '%d%05d%05d%04d', time(), getmypid() % 100000, mt_rand( 0, 99999 ), $seq % 10000 );
	$sep  = false === strpos( $url, '?' ) ? '?' : '&';
	$url  = $url . $sep . 'nocache=' . $bust;

	if ( function_exists( 'wp_remote_get' ) ) {
		$res = wp_remote_get(
			$url,
			array(
				'timeout'     => 60,
				'redirection' => 3,
				// The testbed serves a self-signed certificate. This is a local
				// fixture site by construction; no transport claim is being made.
				'sslverify'   => false,
			)
		);

		if ( is_wp_error( $res ) ) {
			return array(
				'body'   => '',
				'error'  => $res->get_error_message(),
				'status' => 0,
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $res );

		return array(
			'body'   => (string) wp_remote_retrieve_body( $res ),
			'error'  => $expect_status === $code ? null : "HTTP {$code} (expected {$expect_status})",
			'status' => $code,
		);
	}

	$ctx = stream_context_create(
		array(
			'http' => array(
				'timeout'         => 60,
				'ignore_errors'   => true,
				'follow_location' => 1,
			),
			'ssl'  => array(
				'verify_peer'      => false,
				'verify_peer_name' => false,
			),
		)
	);

	$http_response_header = array();
	$body                 = @file_get_contents( $url, false, $ctx );
	$code                 = 0;

	foreach ( (array) $http_response_header as $header ) {
		if ( preg_match( '#^HTTP/\S+\s+(\d{3})#', $header, $m ) ) {
			$code = (int) $m[1];
		}
	}

	if ( false === $body ) {
		return array(
			'body'   => '',
			'error'  => 'request failed (is the testbed up?)',
			'status' => $code,
		);
	}

	return array(
		'body'   => $body,
		'error'  => $expect_status === $code ? null : "HTTP {$code} (expected {$expect_status})",
		'status' => $code,
	);
}

/* -------------------------------------------------------------------------
 * Normalization — the pure half
 * ---------------------------------------------------------------------- */

/**
 * Strip everything that differs between two renders of an unchanged page.
 *
 * THE ACCEPTANCE TEST FOR THIS FUNCTION IS EMPIRICAL: capture twice with no code change and
 * the diff must be empty. Every rule below was derived that way, against a real capture,
 * rather than from a guess about what a page contains. Two of them would not have been
 * guessed:
 *
 *   - ANTISPAMBOT RANDOMIZES. WordPress's antispambot() decides per CHARACTER, via
 *     mt_rand(), whether to emit a literal or a numeric entity, so every {{email}} on the
 *     page renders differently on every single request. It is the largest churn source on
 *     the fixture site by line count and it is invisible to reasoning — the markup looks
 *     stable until two captures are diffed.
 *   - THE CACHE PLUGIN SIGNS ITS WORK with a timestamped HTML comment in the footer.
 *
 * WHAT IS DELIBERATELY NOT NORMALIZED: `<style>` blocks whose id begins with `bws-`. Those
 * are OUR output ({{table}}'s footer CSS is one), and that feature's update trigger says to
 * confirm on the front end that it prints exactly once — a normalization that erased it
 * would answer that question "yes" forever. Every other generated stylesheet is dependency
 * churn and its BODY goes, while the tag and id stay, so a block vanishing entirely is
 * still a visible diff.
 *
 * WHAT IS DELIBERATELY NOT CAPTURED AT ALL: the document HEAD, bar a whitelist of three
 * lines. Rule 8 owns that decision and the reason; it is called out here because it is the
 * one rule that removes a REGION rather than collapsing a value, and a reader looking for
 * why a head-only change did not fail will not find it in any of the rules above.
 *
 * Pure: no WordPress, no network, no filesystem.
 */
function bws_page_snapshot_normalize( $html, $base_url = BWS_PAGE_SNAPSHOT_DEFAULT_BASE_URL ) {
	$s = (string) $html;

	// Uniform line endings first, so every rule below can assume "\n".
	$s = str_replace( array( "\r\n", "\r" ), "\n", $s );

	// 1a. POST-LIFECYCLE TIMESTAMPS. `post_modified` moves every time the seeder touches a
	//     post, so without this rule `bin/seed.sh` — the operation `docs/testbed.md` tells
	//     you to run — invalidates every baseline at once and the instrument cries wolf
	//     on its own maintenance. Confirmed empirically: every fixture page carries four of
	//     these, all derived from the post row rather than from anything we render.
	//
	//     NAMED CARRIERS ONLY, NEVER A GENERIC DATE PATTERN. Rendered {{datetime_*}} output
	//     is on these same pages and IS the signal — `D0.3: 2030-08-12 9:00 am` is a tag
	//     result, not chrome. The carriers below are head metadata WordPress derives from
	//     post_date/post_modified; nothing our tags emit can land inside one.
	//
	//     `\x27` rather than a literal apostrophe so the PCRE class needs no PHP-level
	//     escaping — the pattern reads the same in both languages.
	$s = preg_replace(
		'#((?:article:(?:published|modified)_time|og:updated_time)["\x27]\s+content=["\x27])[^"\x27]+#i',
		'${1}TIMESTAMP',
		$s
	);
	$s = preg_replace( '#("(?:datePublished|dateModified)"\s*:\s*")[^"]+#i', '${1}TIMESTAMP', $s );

	//     GP's visible posted-on MODIFIED time is the fourth named carrier, and it is
	//     BODY markup rather than head metadata — found 2026-08-29, the first reseed
	//     after the context corpus added pages that render GP's single/loop templates
	//     (post-home-lead, the author and date archives). `<time class="updated">`
	//     carries post_modified in both its datetime attribute (seconds precision —
	//     moves on EVERY reseed) and its text (day precision — moves on the next
	//     reseed after midnight), so the whole element is replaced. Still a named
	//     carrier: the class pair is GP's own posted-on markup, derived from the post
	//     row; our datetime tags emit plain text, never a <time> element. The
	//     PUBLISHED twin (`entry-date published`) is manifest-stable post_date and is
	//     deliberately left asserted.
	$s = preg_replace(
		'#<time\s+class="updated"\s+datetime="[^"]*"[^>]*>.*?</time>#s',
		'<time class="updated">TIMESTAMP</time>',
		$s
	);

	// 1b. Cache-plugin footprints. Timestamped by construction.
	//
	// BOTH VERBS. LiteSpeed stamps `Page cached` on a page it served from cache and
	// `Page uncached` on one it declined to cache, and only the second carries a live
	// clock on every render. No fixture page produced it until the context corpus
	// arrived: a search URL is uncacheable by construction, so it emits the uncached
	// form with a fresh timestamp each time and would fail its own row forever.
	$s = preg_replace( '#<!--\s*Page (?:un)?cached by LiteSpeed Cache.*?-->#s', '', $s );
	$s = preg_replace( '#<!--\s*(?:QUIC\.cloud|Powered by LiteSpeed).*?-->#s', '', $s );

	// 2. Generated <style> bodies. Ours (id="bws-*") are content, not churn — see docblock.
	$s = preg_replace_callback(
		'#(<style\b[^>]*>)(.*?)(</style\s*>)#s',
		static function ( $m ) {
			if ( preg_match( '#\bid=(["\'])bws-#i', $m[1] ) ) {
				return $m[0];
			}

			return $m[1] . "\n/* normalized-away */\n" . $m[3];
		},
		$s
	);

	// 3. Nonces. Regenerated on a 12-hour tick, so without this a baseline goes stale by the
	//    clock rather than by anything having changed.
	$s = preg_replace( '#(_wpnonce=)[0-9a-f]{6,}#i', '${1}NONCE', $s );
	$s = preg_replace( '#(["\']?nonce["\']?\s*[:=]\s*["\'])[0-9a-f]{6,}#i', '${1}NONCE', $s );

	// 4. Cache-busting and asset-version query strings. `?ver=` moves on every dependency
	//    upgrade; that IS the drift env-versions.php reports, and reporting it once beats
	//    scattering it across a hundred diff lines where it drowns the real change.
	//    THE SEPARATOR IS MATCHED IN ITS ENCODED FORMS TOO. WordPress emits `&amp;` (and
	//    occasionally `&#038;`) between query args inside an HTML attribute, so a bare
	//    `[?&]` class reaches only the FIRST argument — any asset carrying `ver` in second
	//    position would leak its dependency version straight into the diff, which is exactly
	//    the noise this rule exists to keep out.
	$sep = '(?:[?&]|&amp;|&\#0?38;)';

	$s = preg_replace( '#(' . $sep . ')nocache=[^"\x27&\s>]*#', '${1}nocache=BUST', $s );
	$s = preg_replace( '#(' . $sep . ')ver=[^"\x27&\s>]*#', '${1}ver=VER', $s );

	// 5. Absolute URLs → root-relative. The host is an operator's choice, not a property of
	//    the output, so a baseline captured on one env must diff clean on another.
	$host = preg_replace( '#^https?://#', '', rtrim( (string) $base_url, '/' ) );

	if ( '' !== $host ) {
		$s = preg_replace( '#(?:https?:)?//' . preg_quote( $host, '#' ) . '#i', '', $s );
	}

	// Any remaining local-dev host, so a capture taken against a differently-named env still
	// lands on the same bytes.
	$s = preg_replace( '#https?://[a-z0-9-]+\.(?:test|local)\b#i', '', $s );

	// 6. Generated block ids. GB derives per-block class suffixes and WP emits per-block
	//    element ids and container classes; all are regenerated by a reseed, so they churn
	//    against content that did not change.
	$s = preg_replace( '#\bgb-([a-z]+)-[0-9a-f]{6,12}\b#i', 'gb-$1-ID', $s );
	$s = preg_replace( '#\bid="block-[0-9a-f-]{8,}"#i', 'id="block-ID"', $s );
	$s = preg_replace( '#\bwp-container-[a-z0-9-]*[0-9a-f]{6,}\b#i', 'wp-container-ID', $s );
	//    WooCommerce's add-to-cart quantity field, whose id comes from uniqid() and so is
	//    new on EVERY REQUEST rather than merely on every reseed — the sharpest member of
	//    this class, since it fails a baseline captured seconds earlier. Reached only by
	//    the product single (§C-PROD).
	$s = preg_replace( '#\bquantity_[0-9a-f]{8,}\b#i', 'quantity_ID', $s );

	// 7. antispambot()'s per-character coin flip. Decoding numeric references in the ASCII
	//    range collapses every spelling it can produce onto one. The five markup-significant
	//    characters are excluded: this artifact is read as text, but a decoded `&#60;` would
	//    make a diff line unreadable, and antispambot cannot emit them anyway — an email
	//    address contains none of them.
	$s = preg_replace_callback(
		'#&\#(?:x([0-9a-f]{1,2})|(\d{1,3}));#i',
		static function ( $m ) {
			$code = ( isset( $m[1] ) && '' !== $m[1] ) ? hexdec( $m[1] ) : (int) $m[2];

			if ( $code < 32 || $code > 127 ) {
				return $m[0];
			}

			if ( in_array( $code, array( 34, 38, 39, 60, 62 ), true ) ) {
				return $m[0];
			}

			return chr( $code );
		},
		$s
	);

	// 8. THE DOCUMENT HEAD IS NOT ASSERTED, and the reason is that it is not ours. Roughly a
	//    third of each fixture page's lines are head, and every co-resident stylesheet <link>
	//    and generated <style id> lives there — so activating or deactivating any unrelated
	//    plugin on the fixture site re-flowed every baseline at once, in a diff carrying no
	//    tag output at all. `env-versions.php`'s `captured` note records the 2026-08-28
	//    instance: 252 lines over ten pages, from two plugins we do not ship.
	//
	//    NARROWING THE CAPTURE, NOT SUPPRESSING THE LINES. Dropping non-`bws-` <link> and
	//    <style id> lines wherever they appear would mask the same noise while costing the
	//    property rule 2 keeps deliberately — a block VANISHING entirely is still a visible
	//    diff — across the whole document. Removing the region those lines live in costs that
	//    only inside the head, which is the region this rule has just declined to assert.
	//
	//    THREE HEAD LINES ARE STILL ASSERTED, and they are the ones our own output can reach:
	//    <title>, meta name="description" and og:description are built from the post excerpt,
	//    so a {{...}} inside an excerpt renders into them. No fixture page does that today and
	//    nothing forbids one; silently stopping watching a surface our tags reach is the
	//    failure this instrument exists to prevent. A bws-* <style> is kept too — rule 2's
	//    exemption should not depend on {{table}} emitting at wp_footer:5, which is a fact
	//    about another file.
	//
	//    WHAT THIS GIVES UP, stated because a later reader has to be able to tell "we chose
	//    not to look" from "we looked and it was fine": a head-only regression is now
	//    invisible here, and the artifact says so in its own text. Rule 1a's og/article
	//    timestamp half consequently no longer fires on a real capture — it is kept for the
	//    whitelist and pinned by the harness, and its JSON-LD half is still live because
	//    slim-seo prints that block in the footer.
	$s = preg_replace_callback(
		'#(<head\b[^>]*>)(.*?)(</head\s*>)#is',
		static function ( $m ) {
			$kept = array();

			preg_match_all(
				'#<title\b[^>]*>.*?</title\s*>'
				. '|<meta\b[^>]*\bname=(["\'])description\1[^>]*>'
				. '|<meta\b[^>]*\bproperty=(["\'])og:description\2[^>]*>'
				. '|<style\b[^>]*\bid=(["\'])bws-.*?</style\s*>#is',
				$m[2],
				$found
			);

			if ( ! empty( $found[0] ) ) {
				$kept = $found[0];
			}

			return $m[1] . "\n<!-- head not asserted; see bws_page_snapshot_normalize() rule 8 -->\n"
				. ( $kept ? implode( "\n", $kept ) . "\n" : '' )
				. $m[3];
		},
		$s
	);

	// 10. POST, TERM, USER AND MENU-ITEM IDS. Allocation order, so they differ between two
	//     sites holding the same fixtures. Named carriers only: an id our tags print as text
	//     (`as:id`) is the signal, and the fixture seed pins those instead. COST: a changed id
	//     no longer shows in a diff by itself.
	$s = preg_replace(
		'#(?<![\w-])(post|postid|page-id|parent-pageid|term|author|menu-item|cat-item|product)-\d+\b#',
		'$1-ID',
		$s
	);
	//     Fixture row labels quote the tag strings they test, ids included.
	$s = preg_replace( '#\b(term,|post,|id:)\d+\b#', '${1}ID', $s );
	$s = preg_replace( '#(productId(?:&quot;|")\s*:\s*)\d+#', '${1}ID', $s );
	$s = preg_replace(
		'#(\bname=(["\'])(?:comment_post_ID|add-to-cart)\2[^>]*?\bvalue=(["\']))\d+#',
		'${1}ID',
		$s
	);

	// 11. Upload month. A clean seed files every image under the month it runs in.
	$s = preg_replace( '#\buploads/\d{4}/\d{2}/#', 'uploads/YYYY/MM/', $s );

	// 12. WooCommerce's offer expiry, derived from the current year.
	$s = preg_replace( '#("(?:priceValidUntil|validThrough)"\s*:\s*")[^"]+#', '${1}TIMESTAMP', $s );

	// 14. The theme footer's copyright year. Matched by its class, so a year a tag prints is
	//     still asserted.
	$s = preg_replace( '#(<span class="copyright">&copy; )\d{4}\b#', '${1}YYYY', $s );

	// 13. THE THEME'S NAVIGATION IS NOT ASSERTED: other blueprints assign its menu locations,
	//     and with none assigned the theme lists every page on the site. Matched by element id
	//     only, never by tag or class: core Navigation blocks carry labels that are tags under
	//     test.
	$s = preg_replace(
		'#<nav\b[^>]*?\sid=(["\'])(?:site-navigation|secondary-navigation|mobile-header|mobile-menu-control-wrapper)\1[^>]*>.*?</nav\s*>#s',
		'',
		$s
	);
	$s = preg_replace_callback(
		'#(<body\b[^>]*?\sclass=")([^"]*)"#',
		static function ( $m ) {
			$classes = preg_grep(
				'#^(?:secondary-nav-|nav-|dropdown-|sticky-menu-|mobile-header|gp-no-secondary-nav)#',
				preg_split( '#\s+#', $m[2], -1, PREG_SPLIT_NO_EMPTY ),
				PREG_GREP_INVERT
			);

			return $m[1] . implode( ' ', $classes ) . '"';
		},
		$s
	);

	// 9. Trailing whitespace and blank lines, LAST so that no rule above can leave a gap that
	//    differs from a page where the removed element never printed.
	$s = preg_replace( '#[ \t]+$#m', '', $s );
	$s = preg_replace( "#\n{2,}#", "\n", $s );

	return trim( $s ) . "\n";
}

/* -------------------------------------------------------------------------
 * Diffing — the other pure half
 * ---------------------------------------------------------------------- */

/**
 * Line-level differences between two normalized snapshots.
 *
 * Deliberately NOT an LCS diff. An LCS would report an inserted line as one insertion,
 * where a positional compare reports it as a long run of changes. That is the wrong
 * tradeoff for READING and the right one for a GATE: the question here is "did anything
 * move", the answer is binary, and the report exists to point a human at the first place to
 * look. A real diff algorithm would be complexity bought to make a failure prettier.
 *
 * Returns array of array( 'line' => int, 'baseline' => string|null, 'current' => string|null );
 * beyond $limit the entries are counted but carry null text, so a wholesale change does not
 * print a book.
 */
function bws_page_snapshot_diff( $baseline, $current, $limit = 12 ) {
	$a = explode( "\n", (string) $baseline );
	$b = explode( "\n", (string) $current );
	$n = max( count( $a ), count( $b ) );

	$diffs = array();

	for ( $i = 0; $i < $n; $i++ ) {
		$la = isset( $a[ $i ] ) ? $a[ $i ] : '<<absent>>';
		$lb = isset( $b[ $i ] ) ? $b[ $i ] : '<<absent>>';

		if ( $la === $lb ) {
			continue;
		}

		if ( count( $diffs ) < $limit ) {
			$diffs[] = array(
				'line'     => $i + 1,
				'baseline' => $la,
				'current'  => $lb,
			);
		} else {
			$diffs[] = array(
				'line'     => $i + 1,
				'baseline' => null,
				'current'  => null,
			);
		}
	}

	return $diffs;
}

/* -------------------------------------------------------------------------
 * Baseline I/O
 * ---------------------------------------------------------------------- */

function bws_page_snapshot_path( $key ) {
	return BWS_PAGE_SNAPSHOT_DIR . '/' . $key . '.html';
}

function bws_page_snapshot_read( $key ) {
	$path = bws_page_snapshot_path( $key );

	return is_readable( $path ) ? file_get_contents( $path ) : null;
}

/**
 * Is a captured page already what the baseline file holds?
 *
 * The disk copy is compared with CRLF folded to LF, because a working tree with
 * core.autocrlf checks the baseline out as CRLF while a capture is always LF. Without the
 * fold, every unchanged page is rewritten and shows as modified.
 *
 * @param string|null $disk     The baseline file's bytes, or null when there is none.
 * @param string      $captured The normalized capture.
 */
function bws_page_snapshot_unchanged( $disk, $captured ) {
	return null !== $disk && str_replace( "\r\n", "\n", $disk ) === $captured;
}

/* -------------------------------------------------------------------------
 * The two operations
 * ---------------------------------------------------------------------- */

/**
 * Fetch + normalize every fixture page.
 *
 * Returns array( 'shots' => array( key => normalized|null ), 'errors' => array( key => msg ) ).
 */
function bws_page_snapshot_capture_all( array $opts = array() ) {
	$base  = rtrim( isset( $opts['base_url'] ) ? $opts['base_url'] : BWS_PAGE_SNAPSHOT_DEFAULT_BASE_URL, '/' );
	$pages = isset( $opts['pages'] ) ? $opts['pages'] : bws_page_snapshot_pages();

	$shots  = array();
	$errors = array();

	foreach ( $pages as $key => $page ) {
		$expect = isset( $page['expect_status'] ) ? (int) $page['expect_status'] : 200;
		$res    = bws_page_snapshot_fetch( $base . $page['path'], $expect );

		if ( null !== $res['error'] ) {
			$errors[ $key ] = $res['error'];
			$shots[ $key ]  = null;
			continue;
		}

		// THE CONTEXT ASSERT, and it runs BEFORE normalization on purpose. A row whose
		// page has stopped being what the row is named for — an archive that emptied to
		// a 404, a front page that acquired a static assignment — still normalizes
		// perfectly well and would diff clean forever after. Failing here makes it a
		// capture BLOCKER, so a degraded page cannot become the baseline that hides it.
		$class = bws_page_snapshot_expected_body_class( $page );

		if ( ! bws_page_snapshot_has_body_class( $res['body'], $class ) ) {
			$errors[ $key ] = sprintf(
				'expected body class "%s" is absent — %s is no longer the context this row pins',
				$class,
				$page['path']
			);
			$shots[ $key ] = null;
			continue;
		}

		if ( bws_page_snapshot_has_fixture_error( $res['body'] ) ) {
			$errors[ $key ] = sprintf( '%s prints a FIXTURE ERROR: its builder did not build the rows', $page['path'] );
			$shots[ $key ]  = null;
			continue;
		}

		$shots[ $key ] = bws_page_snapshot_normalize( $res['body'], $base );
	}

	return array(
		'shots'  => $shots,
		'errors' => $errors,
	);
}

/**
 * Whether a fixture builder printed its error in place of its rows. The builders in
 * `tools/fixtures/core-structures/blocks.php` spell it `FIXTURE ERROR`.
 *
 * @param string $html Fetched page.
 * @return bool
 */
function bws_page_snapshot_has_fixture_error( $html ) {
	return false !== strpos( (string) $html, 'FIXTURE ERROR' );
}

/**
 * Which pages block a baseline write.
 *
 * ALL OR NOTHING, AND THE REASON IS THE FAILURE THAT FOLLOWS A PARTIAL ONE. Writing the
 * reachable pages and printing a warning leaves 8 fresh files beside 1 stale one, which is
 * exactly the state a `git add -A` commits; the stale file then diffs clean forever, so the
 * warning is announced once, at the moment nobody is looking, and is silent from then on.
 * Refusing costs nothing here because bws_page_snapshot_capture_all() completes every fetch
 * before the caller writes anything.
 *
 * A null shot with no recorded error counts too: an unexplained empty capture is the one
 * shape that would otherwise be written out as a legitimate baseline.
 *
 * WHAT THIS CANNOT PROMISE: atomicity. A write can still fail on file 5 of 9, leaving a mixed
 * set — the caller reports that separately, and both docs state the limit rather than implying
 * it away.
 *
 * Pure: no filesystem, no network.
 *
 * @param array $captured Return value of bws_page_snapshot_capture_all().
 * @return array Page keys that make the capture uncommittable; empty means write.
 */
function bws_page_snapshot_capture_blockers( array $captured ) {
	$errors = isset( $captured['errors'] ) ? (array) $captured['errors'] : array();
	$shots  = isset( $captured['shots'] ) ? (array) $captured['shots'] : array();

	$blockers = array_keys( $errors );

	foreach ( $shots as $key => $shot ) {
		if ( null === $shot && ! isset( $errors[ $key ] ) ) {
			$blockers[] = $key;
		}
	}

	sort( $blockers, SORT_STRING );

	return array_values( array_unique( $blockers ) );
}

/**
 * Compare live pages against the committed baseline.
 *
 * Returns a report: per-page status ('same' | 'differs' | 'missing-baseline' |
 * 'fetch-failed'), the diff hunks, and a failure count. REPORTING ONLY — the caller decides
 * what a failure means, because verify.php and the CLI print differently.
 */
function bws_page_snapshot_compare_all( array $opts = array() ) {
	$base  = rtrim( isset( $opts['base_url'] ) ? $opts['base_url'] : BWS_PAGE_SNAPSHOT_DEFAULT_BASE_URL, '/' );
	$pages = isset( $opts['pages'] ) ? $opts['pages'] : bws_page_snapshot_pages();

	$captured = bws_page_snapshot_capture_all(
		array(
			'base_url' => $base,
			'pages'    => $pages,
		)
	);

	$report = array(
		'pages'    => array(),
		'failed'   => 0,
		'compared' => 0,
	);

	foreach ( $pages as $key => $page ) {
		$row = array(
			'key'    => $key,
			'path'   => $page['path'],
			'status' => 'same',
			'diffs'  => array(),
			'detail' => '',
		);

		if ( isset( $captured['errors'][ $key ] ) ) {
			$row['status'] = 'fetch-failed';
			$row['detail'] = $captured['errors'][ $key ];
			$report['failed']++;
			$report['pages'][ $key ] = $row;
			continue;
		}

		$baseline = bws_page_snapshot_read( $key );

		if ( null === $baseline ) {
			$row['status'] = 'missing-baseline';
			$row['detail'] = 'no committed snapshot — run --capture and commit it';
			$report['failed']++;
			$report['pages'][ $key ] = $row;
			continue;
		}

		$report['compared']++;

		$baseline = str_replace( array( "\r\n", "\r" ), "\n", $baseline );
		$current  = $captured['shots'][ $key ];

		if ( $baseline !== $current ) {
			$row['status'] = 'differs';
			$row['diffs']  = bws_page_snapshot_diff( $baseline, $current );
			$report['failed']++;
		}

		$report['pages'][ $key ] = $row;
	}

	return $report;
}

/* -------------------------------------------------------------------------
 * The dependency-version record
 * ---------------------------------------------------------------------- */

/**
 * Compare a dependency record against a map of what is installed. PURE.
 *
 * `$installed` is keyed by plugin file, each entry array( 'version' => string, 'active' =>
 * bool ) — the shape bws_page_snapshot_env_drift() builds from WordPress. Splitting it out
 * is what lets the rule below be pinned with no site at all; the WordPress half is a
 * lookup, and a lookup was never the part that could be wrong.
 *
 * Returns array(
 *   'drift'        => string[]  version disagreements, one human line each,
 *   'active_drift' => string[]  active-set disagreements, both directions — NEVER blocking,
 *   'missing'      => array[]   each array( file, label, reason, required ),
 *   'blocking'     => int       how many of those are REQUIRED,
 *   'checked'      => int,
 *   'captured'     => string,
 * ).
 *
 * STILL REPORTING ONLY. What a caller DOES with the two lists — warn on one, fail on the
 * other — is verify.php's business, and `env-versions.php`'s header owns why they differ.
 *
 * NOT ACTIVE COUNTS AS MISSING, and it is the case worth naming: an installed-but-inactive
 * plugin runs no filters and registers no tags, so it changes rendered output exactly as
 * much as an absent one does, while passing any check that only asks whether the files are
 * on disk. Its version is deliberately not compared afterwards — a version line about a
 * plugin that is not running would be a second, quieter statement contradicting the first.
 */
function bws_page_snapshot_env_compare( array $record, array $installed, $wp_version = null ) {
	$out = array(
		'drift'        => array(),
		'active_drift' => array(),
		'missing'      => array(),
		'blocking' => 0,
		'checked'  => 0,
		'captured' => isset( $record['captured'] ) ? $record['captured'] : '?',
	);

	foreach ( (array) ( isset( $record['plugins'] ) ? $record['plugins'] : array() ) as $file => $spec ) {
		$out['checked']++;

		$label = isset( $spec['label'] ) ? $spec['label'] : $file;

		// SILENCE MEANS REQUIRED — env-versions.php's header owns why an entry that says
		// nothing is read as must-be-present rather than as optional.
		$required = ! isset( $spec['required'] ) || $spec['required'];

		$reason = '';

		if ( ! isset( $installed[ $file ] ) ) {
			$reason = 'NOT INSTALLED';
		} elseif ( empty( $installed[ $file ]['active'] ) ) {
			$reason = 'installed but NOT ACTIVE';
		}

		if ( '' !== $reason ) {
			$out['missing'][] = array(
				'file'     => $file,
				'label'    => $label,
				'reason'   => $reason,
				'required' => $required,
			);

			if ( $required ) {
				$out['blocking']++;
			}

			continue;
		}

		$live     = isset( $installed[ $file ]['version'] ) ? (string) $installed[ $file ]['version'] : '';
		$recorded = isset( $spec['version'] ) ? (string) $spec['version'] : '';

		if ( '' === $recorded ) {
			// An entry with no recorded version pins nothing. Say that, rather than
			// reporting drift against the empty string on every single run.
			$out['drift'][] = sprintf( '%s: no version recorded — the entry pins nothing.', $label );
			continue;
		}

		if ( $live !== $recorded ) {
			$out['drift'][] = sprintf( '%s: recorded %s, installed %s', $label, $recorded, $live );
		}
	}

	// WORDPRESS CORE, A VERSION LINE AND NOTHING MORE. Same warning as a plugin version change,
	// never blocking, and never counted in `checked` — core cannot be absent from a site that
	// answered at all. A null `$wp_version` means the caller did not look, which is not a
	// disagreement and prints nothing — not even the unpinned line below.
	if ( null === $wp_version ) {
		// Nothing to compare.
	} elseif ( ! isset( $record['wordpress'] ) ) {
		$out['drift'][] = 'WordPress: no version recorded — the record pins nothing on core.';
	} elseif ( (string) $wp_version !== (string) $record['wordpress'] ) {
		$out['drift'][] = sprintf( 'WordPress: recorded %s, installed %s', $record['wordpress'], $wp_version );
	}

	// THE ACTIVE SET IS A PROVENANCE AXIS, AND IT NEVER BLOCKS. The four `required` entries
	// above are where "must be running" is enforced; this answers a different question —
	// what ELSE was running when the baseline was captured. Rule 8 of the normalizer stops an
	// unrelated plugin toggle from re-flowing every baseline, but it does not make the toggle
	// VISIBLE, and those are different jobs: the 2026-08-28 re-capture was attributed only
	// because someone went looking for what had changed on the box.
	//
	// A WARNING, LIKE A VERSION CHANGE, for the reason env-versions.php gives: only a human
	// can judge whether a co-resident plugin matters. Failing on an unexpected one would make
	// the fixture site unusable for anything else, which is the opposite of what a fixture
	// site is for.
	if ( ! isset( $record['active'] ) ) {
		// SILENCE PINS NOTHING, said once. Comparing against an absent key would report every
		// running plugin as newly active — the loudest possible output, for the one reason
		// that says nothing at all about the site.
		$out['active_drift'][] = 'no active plugin set recorded — this record pins nothing on that axis.';
	} else {
		$recorded_active = array_map( 'strval', (array) $record['active'] );

		$live_active = array();

		foreach ( $installed as $file => $spec ) {
			if ( ! empty( $spec['active'] ) ) {
				$live_active[] = (string) $file;
			}
		}

		// BOTH DIRECTIONS, ALWAYS BOTH. Deactivating one plugin and activating another is a
		// single operator action on the plugins screen; reporting only the first found would
		// attribute a moved baseline to half its cause.
		foreach ( array_diff( $live_active, $recorded_active ) as $added ) {
			$out['active_drift'][] = sprintf( 'ACTIVE since capture: %s', $added );
		}

		foreach ( array_diff( $recorded_active, $live_active ) as $gone ) {
			$out['active_drift'][] = sprintf( 'INACTIVE since capture: %s — the baseline was captured with it running.', $gone );
		}

		sort( $out['active_drift'], SORT_STRING );
	}

	return $out;
}

/**
 * Read the dependency record and compare it against this site. The WordPress half.
 *
 * Returns whatever bws_page_snapshot_env_compare() returns — see there for the shape and
 * for the rules. All this adds is the lookup: get_plugins() for what is on disk and at
 * which version, is_plugin_active() for whether it is running, get_bloginfo() for core.
 *
 * Needs WordPress: both are admin-side functions.
 */
function bws_page_snapshot_env_drift( $record = null ) {
	if ( null === $record ) {
		$record = is_readable( BWS_PAGE_SNAPSHOT_ENV_RECORD ) ? require BWS_PAGE_SNAPSHOT_ENV_RECORD : array();
	}

	$record = (array) $record;

	if ( ! function_exists( 'get_plugins' ) || ! function_exists( 'is_plugin_active' ) ) {
		if ( ! defined( 'ABSPATH' ) || ! is_readable( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
			// CANNOT LOOK, WHICH IS NOT THE SAME AS LOOKING AND FINDING NOTHING. Handing
			// the comparison an empty installed map would turn "no WordPress here" into
			// "every dependency is missing" — the loudest possible failure, for the one
			// reason that says nothing at all about the site. Report zero comparisons and
			// let the caller's non-empty check speak.
			return array(
				'drift'        => array(),
				// NOT the "pins nothing" line: that reports on the RECORD, and we did not fail
				// to read the record — we failed to read the site.
				'active_drift' => array(),
				'missing'      => array(),
				'blocking'     => 0,
				'checked'      => 0,
				'captured'     => isset( $record['captured'] ) ? $record['captured'] : '?',
			);
		}

		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	$installed = array();

	foreach ( get_plugins() as $file => $data ) {
		$installed[ $file ] = array(
			'version' => isset( $data['Version'] ) ? (string) $data['Version'] : '',
			'active'  => is_plugin_active( $file ),
		);
	}

	return bws_page_snapshot_env_compare( $record, $installed, get_bloginfo( 'version' ) );
}

/* -------------------------------------------------------------------------
 * CLI
 * ---------------------------------------------------------------------- */

/**
 * True when this file was invoked directly as a script, false when it was require()d.
 *
 * `wp eval-file` includes the file in a CLI process, so PHP_SAPI alone cannot tell the two
 * apart — compare the entry script instead.
 */
function bws_page_snapshot_is_cli_entry() {
	if ( 'cli' !== PHP_SAPI ) {
		return false;
	}

	$entry = '';

	if ( ! empty( $_SERVER['SCRIPT_FILENAME'] ) ) {
		$entry = $_SERVER['SCRIPT_FILENAME'];
	} elseif ( ! empty( $_SERVER['argv'][0] ) ) {
		$entry = $_SERVER['argv'][0];
	}

	return '' !== $entry && realpath( $entry ) === realpath( __FILE__ );
}

if ( bws_page_snapshot_is_cli_entry() ) {
	$bws_argv     = isset( $_SERVER['argv'] ) ? $_SERVER['argv'] : array();
	$bws_capture  = in_array( '--capture', $bws_argv, true );
	$bws_base_url = BWS_PAGE_SNAPSHOT_DEFAULT_BASE_URL;

	foreach ( $bws_argv as $bws_arg ) {
		if ( 0 === strpos( $bws_arg, '--base-url=' ) ) {
			$bws_base_url = substr( $bws_arg, strlen( '--base-url=' ) );
		}
	}

	$bws_pages = bws_page_snapshot_pages();

	if ( ! $bws_pages ) {
		fwrite( STDERR, "No fixture pages found in the manifest — is BWS_PAGE_SNAPSHOT_MANIFEST right?\n" );
		exit( 2 );
	}

	if ( $bws_capture ) {
		if ( ! is_dir( BWS_PAGE_SNAPSHOT_DIR ) && ! mkdir( BWS_PAGE_SNAPSHOT_DIR, 0777, true ) && ! is_dir( BWS_PAGE_SNAPSHOT_DIR ) ) {
			fwrite( STDERR, 'Cannot create ' . BWS_PAGE_SNAPSHOT_DIR . "\n" );
			exit( 2 );
		}

		$bws_res = bws_page_snapshot_capture_all(
			array(
				'base_url' => $bws_base_url,
				'pages'    => $bws_pages,
			)
		);

		// REFUSE BEFORE WRITING ANYTHING. Every fetch is already done at this point, so a
		// single unreachable page means no file is touched at all — see
		// bws_page_snapshot_capture_blockers() for why a warned-about partial baseline is
		// worse than none.
		$bws_blockers = bws_page_snapshot_capture_blockers( $bws_res );

		if ( $bws_blockers ) {
			foreach ( $bws_blockers as $bws_key ) {
				printf(
					"[FAIL] %-26s %s — %s\n",
					$bws_key,
					isset( $bws_pages[ $bws_key ]['path'] ) ? $bws_pages[ $bws_key ]['path'] : '?',
					isset( $bws_res['errors'][ $bws_key ] ) ? $bws_res['errors'][ $bws_key ] : 'captured nothing, with no error reported'
				);
			}

			printf(
				"\nNOTHING WRITTEN — %d of %d page(s) unreachable. The baseline on disk is untouched.\n",
				count( $bws_blockers ),
				count( $bws_pages )
			);

			exit( 1 );
		}

		$bws_bad = 0;

		foreach ( $bws_pages as $bws_key => $bws_page ) {
			if ( bws_page_snapshot_unchanged( bws_page_snapshot_read( $bws_key ), $bws_res['shots'][ $bws_key ] ) ) {
				printf( "[same]    %-24s %s (left as is)\n", $bws_key, $bws_page['path'] );
				continue;
			}

			$bws_written = file_put_contents( bws_page_snapshot_path( $bws_key ), $bws_res['shots'][ $bws_key ] );

			if ( false === $bws_written ) {
				// A capture that PRINTS success while writing nothing leaves the previous
				// baseline in place, and that stale file then diffs clean forever.
				printf( "[FAIL] %-26s could not write %s\n", $bws_key, bws_page_snapshot_path( $bws_key ) );
				$bws_bad++;
				continue;
			}

			printf( "[capture] %-24s %s (%d bytes normalized)\n", $bws_key, $bws_page['path'], $bws_written );
		}

		// The residual case the refusal above cannot reach: every page fetched, but a write
		// failed partway through. That DOES leave a mixed set on disk, and saying so is the
		// only thing left to do about it.
		echo $bws_bad
			? "\nCAPTURE INCOMPLETE — {$bws_bad} page(s) fetched but not written, so the baseline on disk is MIXED. Do not commit it; re-run.\n"
			: "\nBaseline written to tools/test/snapshots/. If verify.php reports version or active-plugin drift, re-record env-versions.php in the SAME commit.\n";

		exit( $bws_bad ? 1 : 0 );
	}

	$bws_report = bws_page_snapshot_compare_all(
		array(
			'base_url' => $bws_base_url,
			'pages'    => $bws_pages,
		)
	);

	foreach ( $bws_report['pages'] as $bws_key => $bws_row ) {
		if ( 'same' === $bws_row['status'] ) {
			printf( "[PASS] %-26s %s\n", $bws_key, $bws_row['path'] );
			continue;
		}

		printf(
			"[FAIL] %-26s %s — %s\n",
			$bws_key,
			$bws_row['path'],
			'differs' === $bws_row['status'] ? count( $bws_row['diffs'] ) . ' line(s) differ' : $bws_row['detail']
		);

		foreach ( $bws_row['diffs'] as $bws_d ) {
			if ( null === $bws_d['baseline'] ) {
				continue;
			}

			printf( "         L%-6d - %s\n", $bws_d['line'], substr( $bws_d['baseline'], 0, 160 ) );
			printf( "         %-7s + %s\n", '', substr( $bws_d['current'], 0, 160 ) );
		}
	}

	echo $bws_report['failed']
		? "\nPAGE SNAPSHOTS FAILED ({$bws_report['failed']} of " . count( $bws_report['pages'] ) . ")\n"
		: "\nPAGE SNAPSHOTS PASSED ({$bws_report['compared']} pages)\n";

	exit( $bws_report['failed'] ? 1 : 0 );
}
