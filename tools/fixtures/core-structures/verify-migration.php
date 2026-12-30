<?php
/**
 * core-structures blueprint — the modifier→base MIGRATION, end to end (#86).
 *
 * What no pure harness can reach: the converter reading REAL stored content, rewriting it,
 * and the rewritten wire RENDERING through the real source factory against a real field
 * read. modifier-base-migration-test.php owns the transform and the generated entries as
 * strings; this owns "the page renders after the run".
 *
 * NO PRE-CONVERSION SIDE, since `register_modifier()` is deleted — the seeded `fixture_*`
 * wire is unregistered and renders its own braces, so there is no "before" to
 * compare against and byte-identity is not a property this can measure. That is the accepted
 * cost recorded on the registrar in schema.php. What is left is the shape that matters after
 * a prefix is retired: the converter still finds the wire, still rewrites it, and what it
 * writes still renders. The expected VALUES of the converted wire are pinned in verify.php,
 * which renders each FR3 target directly.
 *
 * MUTATES THE CORPUS ON PURPOSE. It converts /matrix-fixture-roots/ in place, exactly as an
 * admin clicking Migrate would — and its reach probe (§5) then runs over every OTHER post
 * the converter reports, which is what a real bulk run does. That is why the corpus is a
 * blueprint: reseed and the pre-conversion wire is back, so this is repeatable rather than
 * one-shot. RESEED AFTERWARDS; other matrices read those pages.
 *
 * Run (after seed.php, from the wp-litespeed env):
 *   bin/wp.sh <site> eval-file <mounted-repo>/tools/fixtures/core-structures/verify-migration.php \
 *     --url=https://<site-domain>/matrix-fixture-roots/
 *   bin/seed.sh <site> core-structures     # ← put the corpus back
 *
 * The three properties, in the order the converter meets them:
 *
 *   REPORT   scan() names this page, and names every `fixture_*` tag in it as having a
 *            migration path. A report that lists work the run will not do (or the reverse)
 *            is the failure mode the shared match rule exists to prevent.
 *   RUN      migrate_post() rewrites every one of them, and a SECOND scan no longer sees
 *            the page — report and run agreeing is stated as "nothing left to report".
 *   RENDER   every converted tag renders something, and the wire it replaced renders its own
 *            braces. Both halves are needed: the first is the non-vacuity the byte-identity
 *            check used to supply, and the second is the statement the whole FW-129 gate
 *            rests on — unconverted wire on a published page is visible breakage.
 *
 * Also pinned: the converted wire states its source ONCE — the retired flat controls
 * (`ref`, `srcTermIn`, the legacy `source` spelling) are gone, which is the authoring
 * promise the migration is for.
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	echo "Run via wp-cli eval-file.\n";
	exit( 1 );
}

$fail  = 0;
$check = function ( $label, $ok, $detail = '' ) use ( &$fail ) {
	printf( "[%s] %s%s\n", $ok ? 'PASS' : 'FAIL', $label, '' !== $detail ? " — {$detail}" : '' );
	if ( ! $ok ) { $fail++; }
};

// The shipped converter always runs as an authenticated administrator, and WP-CLI runs as
// nobody, so this drives migrate_post() in a different capability context unless told
// otherwise (#99). See lib-admin-context.php for the measurement, and for why
// replay-tags.php is deliberately excluded from the same treatment.
require_once __DIR__ . '/lib-admin-context.php';
bws_fixture_assume_administrator( static function ( $m ) { printf( "[INFO] %s\n", $m ); } );

wp(); // real main query from --url

$instance          = new stdClass();
$instance->context = [];

$slug = 'matrix-fixture-roots';
$page = get_page_by_path( $slug );
$check( "page {$slug} exists", $page instanceof WP_Post );

// AMBIENT-CONTEXT GATE, same reasoning as verify.php: the FR rows that are NOT rooted read
// the current post, so without --url every comparison below is empty-vs-empty and passes
// vacuously. That is worse than failing.
if ( ! $page instanceof WP_Post || get_queried_object_id() !== $page->ID ) {
	printf(
		"\nABORT — no ambient context (queried object: %s, expected {$slug}: %s).\n"
		. "Re-run with the page URL:\n"
		. "  wp eval-file <repo>/tools/fixtures/core-structures/verify-migration.php --url=https://<site-domain>/{$slug}/\n",
		var_export( get_queried_object_id(), true ),
		$page instanceof WP_Post ? $page->ID : 'MISSING'
	);
	exit( 2 );
}

/** Every `{{fixture_… }}` tag string in a body of content, in document order. */
$modifier_tags = static function ( string $content ): array {
	preg_match_all( '/\{\{fixture_[a-z_]+(?:\s[^}]*)?\}\}/', $content, $m );
	return $m[0];
};

/** Every `{{<base tag> …}}` string in document order, for the same tag list. */
$base_tags = static function ( string $content, array $names ): array {
	$pattern = '/\{\{(?:' . implode( '|', array_map( 'preg_quote', $names ) ) . ')(?:\s[^}]*)?\}\}/';
	preg_match_all( $pattern, $content, $m );
	return $m[0];
};

$render = static function ( string $tag ) use ( $instance ): string {
	return trim( (string) GenerateBlocks_Register_Dynamic_Tag::replace_tags( $tag, [], $instance ) );
};

// ---------------------------------------------------------------------------
// 0. The corpus, before anything runs.
// ---------------------------------------------------------------------------
$before      = $page->post_content;
$before_tags = $modifier_tags( $before );

$check( 'corpus holds the FR3 modifier tags', count( $before_tags ) >= 6, 'found=' . count( $before_tags ) );

// THE STATE THE CONVERTER IS FOR, asserted at the top so nothing below can be read as
// measuring a registered family: unconverted `fixture_*` wire renders its own braces. GB
// hands an unknown tag back untouched, so "renders literally" is the tag string itself.
$before_render = array();
foreach ( $before_tags as $tag ) {
	$before_render[ $tag ] = $render( $tag );
}
$rendered_live = array_keys( array_filter( $before_render, static fn( $v, $t ) => $v !== $t, ARRAY_FILTER_USE_BOTH ) );
$check( 'every seeded modifier tag renders LITERALLY before conversion', array() === $rendered_live, 'not literal: ' . implode( ' ', $rendered_live ) );

// ---------------------------------------------------------------------------
// 1. REPORT — the converter's scan.
// ---------------------------------------------------------------------------
$scan = \BWS\DynamicTags\Admin\TagConverter::scan();
$row  = null;
foreach ( $scan as $r ) {
	if ( 'widget' !== ( $r['kind'] ?? 'post' ) && (int) $r['post_id'] === (int) $page->ID ) {
		$row = $r;
		break;
	}
}

$check( 'scan reports the corpus page', null !== $row, 'scanned=' . count( $scan ) . ' posts' );

$reported = $row ? wp_list_pluck( $row['deprecated_tags'], 'tag' ) : array();
$expected = array_values( array_unique( array_map(
	static function ( $t ) {
		[ $name ] = \BWS\DynamicTags\MigrationRegistry::parse_tag_string( $t );
		return $name;
	},
	$before_tags
) ) );
sort( $reported );
sort( $expected );
$check( 'scan names every modifier tag the page holds', $reported === $expected, 'reported=' . implode( ',', $reported ) . ' expected=' . implode( ',', $expected ) );

$with_path = $row ? array_filter( $row['deprecated_tags'], static fn( $d ) => ! empty( $d['has_migration'] ) ) : array();
$check( 'every reported tag has a migration PATH (the generated entries carry new_tag)', $row && count( $with_path ) === count( $row['deprecated_tags'] ), 'with_path=' . count( $with_path ) . '/' . ( $row ? count( $row['deprecated_tags'] ) : 0 ) );

// ---------------------------------------------------------------------------
// 2. RUN — migrate the page, exactly as the admin button does.
// ---------------------------------------------------------------------------
$result = \BWS\DynamicTags\Admin\TagConverter::migrate_post( (int) $page->ID );
$check( 'migrate_post rewrote the page', ! empty( $result['changed'] ), 'result=' . wp_json_encode( $result ) );
$check( 'one rewrite per modifier tag', (int) $result['tag_count'] === count( $before_tags ), 'tag_count=' . $result['tag_count'] . ' tags=' . count( $before_tags ) );

$after = get_post( $page->ID )->post_content;
$check( 'no modifier tag survives the run', array() === $modifier_tags( $after ), 'left=' . implode( ' ', $modifier_tags( $after ) ) );

// REPORT/RUN AGREEMENT, stated as the converter's own next answer: a second scan has
// nothing left to say about this page. A report that outlived its run would mean the two
// halves disagree about what a migration IS.
$rescan = \BWS\DynamicTags\Admin\TagConverter::scan();
$still  = false;
foreach ( $rescan as $r ) {
	if ( 'widget' !== ( $r['kind'] ?? 'post' ) && (int) $r['post_id'] === (int) $page->ID && ! empty( $r['deprecated_tags'] ) ) {
		$still = true;
	}
}
$check( 'a second scan reports no deprecated tag on the page', ! $still );

// ---------------------------------------------------------------------------
// 3. RENDER — byte identity, tag by tag, in document order.
// ---------------------------------------------------------------------------
$base_names = array();
foreach ( \BWS\DynamicTags\TagTemplateRegistry::get_modifier_templates() as $tpl ) {
	$base_names[] = $tpl['key'];
}
$after_tags = $base_tags( $after, $base_names );

// The FR4 section already held base tags before the run, so the after-list is longer than
// the modifier list and cannot be paired off by index. Re-derive each converted string
// instead — the SAME two shipped calls migrate_post() makes, in that order (rename step,
// then the option cascade). That mirroring is a trip-hazard on its own, so it is never
// trusted: the very next check requires each derived string to be present in the stored
// page, which fails loudly if this order ever stops matching the converter's.
$converted = array();
foreach ( $before_tags as $tag ) {
	[ $name ]        = \BWS\DynamicTags\MigrationRegistry::parse_tag_string( $tag );
	$renamed         = \BWS\DynamicTags\Admin\TagConverter::resolve_full_chain( $name, $tag );
	[ $now ]         = \BWS\DynamicTags\MigrationRegistry::parse_tag_string( $renamed );
	$converted[$tag] = \BWS\DynamicTags\MigrationRegistry::apply_option_migration( $now, $renamed );
}

$check(
	'every converted string is what the stored page now holds',
	0 === count( array_filter( $converted, static fn( $c ) => false === strpos( $after, $c ) ) ),
	'missing=' . implode( ' ', array_filter( $converted, static fn( $c ) => false === strpos( $after, $c ) ) )
);

// NON-VACUITY, and the only render property left once there is no "before" to compare with:
// every converted row renders a value, and none of them renders braces. A conversion that
// produced wire the renderer does not recognize would otherwise pass §2 and §4 untouched.
// The VALUES are verify.php's, which renders each of these targets directly.
foreach ( $converted as $old => $new ) {
	$out   = $render( $new );
	$label = "{$old}  →  {$new}";
	$check( 'the converted wire renders: ' . $label, '' !== $out && $out !== $new, 'after=' . var_export( $out, true ) );
}

// ---------------------------------------------------------------------------
// 4. The AUTHORING promise: the source is stated in exactly one place.
// ---------------------------------------------------------------------------
$retired = array();
foreach ( $converted as $new ) {
	[ , $options ] = \BWS\DynamicTags\MigrationRegistry::parse_tag_string( $new );
	foreach ( array( 'ref', 'rel', 'srcTermIn', 'source' ) as $flat ) {
		if ( array_key_exists( $flat, $options ) ) {
			$retired[] = "{$flat} in {$new}";
		}
	}
}
$check( 'the retired flat source controls are gone from every converted tag', array() === $retired, implode( '; ', $retired ) );

// ---------------------------------------------------------------------------
// 4b. DATETIME (FW-81) — the four old datetime tags on /matrix-datetime/. Unlike the
// modifier corpus above, these tags are STILL REGISTERED and render, so this half has a real
// "before": every old tag is rendered first, the run rewrites the page, and each rewritten string
// must print byte for byte what its old form printed. The one shape a run leaves whole is a range
// that states an end and no start (it prints its fallback today, and a rename would give it a
// read): it must be REPORTED by the scan, still be on the page afterwards, and still print the same.
// ---------------------------------------------------------------------------
$dt_page = get_page_by_path( 'matrix-datetime' );
$check( 'page matrix-datetime exists', $dt_page instanceof WP_Post );

if ( $dt_page instanceof WP_Post ) {
	$old_datetime = static function ( string $content ): array {
		preg_match_all( '/\{\{(?:try_)?datetime_(?:single|range)(?:\s[^}]*)?\}\}/', $content, $m );
		return $m[0];
	};
	$dt_row       = static function () use ( $dt_page ) {
		foreach ( \BWS\DynamicTags\Admin\TagConverter::scan() as $r ) {
			if ( 'widget' !== ( $r['kind'] ?? 'post' ) && (int) $r['post_id'] === (int) $dt_page->ID ) {
				return $r;
			}
		}
		return null;
	};

	$dt_before = $dt_page->post_content;
	$dt_old    = array_values( array_unique( $old_datetime( $dt_before ) ) );
	$check( 'the datetime page holds old datetime tags to migrate', count( $dt_old ) >= 20, 'distinct=' . count( $dt_old ) );

	$dt_render_before = array();
	foreach ( $dt_old as $tag ) {
		$dt_render_before[ $tag ] = $render( $tag );
	}

	// REPORT: a convertible tag is listed to convert, and each end-only range is listed as SKIPPED
	// under the datetime reason, once per old range name.
	$row = $dt_row();
	$check( 'scan reports the datetime page', null !== $row );
	$by_status = array();
	foreach ( (array) ( $row['deprecated_tags'] ?? array() ) as $r ) {
		$by_status[ $r['status'] ][] = $r['tag'] . ( '' !== $r['reason'] ? ':' . $r['reason'] : '' );
	}
	$check( 'the scan lists old datetime tags to convert', ! empty( $by_status['convert'] ), 'statuses=' . wp_json_encode( $by_status ) );
	$skipped_listed = (array) ( $by_status['skipped'] ?? array() );
	sort( $skipped_listed );
	$check(
		'the scan lists the end-only ranges as skipped (the range_without_start reason), each old range name once',
		array( 'datetime_range:range_without_start', 'try_datetime_range:range_without_start' ) === $skipped_listed,
		'skipped=' . implode( ',', $skipped_listed )
	);

	// RUN.
	$dt_result = \BWS\DynamicTags\Admin\TagConverter::migrate_post( (int) $dt_page->ID );
	$check( 'migrate_post rewrote the datetime page', ! empty( $dt_result['changed'] ), 'result=' . wp_json_encode( $dt_result ) );
	$dt_after = get_post( $dt_page->ID )->post_content;
	$dt_left  = array_values( array_unique( $old_datetime( $dt_after ) ) );

	// WHAT IS LEFT is the end-only ranges (reported above), plus the tags a rename cannot carry (the old
	// single read `key:a;b` as one field name, and the old tags ignore `use`). The plan is the shipped
	// decision for which; the render check below is what proves leaving or rewriting each one moved nothing.
	// (The option pass may still fold a flat `src` into a slot on a `try_` tag, so a left tag is compared
	// by the plan and not byte for byte.)
	$planned_whole = array_values( array_filter( $dt_left, static fn( $t ) => $t !== bws_datetime_legacy_plan( $t )['string'] ) );
	$check( 'every tag the run left is one the plan leaves whole', array() === $planned_whole, 'not whole: ' . implode( ' ', $planned_whole ) );
	$end_only = array_values( array_filter( $dt_left, static fn( $t ) => 1 === preg_match( '/^\{\{(?:try_)?datetime_range\s/', $t ) && function_exists( 'bws_datetime_legacy_range_is_end_only' ) && bws_datetime_legacy_range_is_end_only( \BWS\DynamicTags\MigrationRegistry::parse_tag_string( $t )[1] ) ) );
	$check( 'the end-only ranges are still on the page under their old names', count( $end_only ) >= 4, 'end-only left=' . count( $end_only ) );
	$check( 'and nothing else with a clean range or single is left', array() === array_filter( $dt_left, static fn( $t ) => ! in_array( $t, $end_only, true ) && 1 === preg_match( '/^\{\{(?:try_)?datetime_range\s/', $t ) ), 'left=' . implode( ' ', $dt_left ) );

	// REPORT/RUN AGREEMENT: a second scan has no convertible tag left on the page, and still lists the skips.
	$row2 = $dt_row();
	$st2  = array();
	foreach ( (array) ( $row2['deprecated_tags'] ?? array() ) as $r ) {
		$st2[ $r['status'] ] = true;
	}
	$check( 'a second scan has nothing left to convert on the datetime page', empty( $st2['convert'] ), 'statuses=' . implode( ',', array_keys( $st2 ) ) );
	$check( 'and still lists the end-only ranges as skipped', ! empty( $st2['skipped'] ) );

	// RENDER — byte identity, tag by tag. The converted string is derived by the converter's own two calls
	// and must be on the stored page (as §3 does for the modifier corpus), then print what the old tag did.
	$bad = array();
	$n   = 0;
	foreach ( $dt_old as $tag ) {
		[ $name ] = \BWS\DynamicTags\MigrationRegistry::parse_tag_string( $tag );
		$renamed  = \BWS\DynamicTags\Admin\TagConverter::resolve_full_chain( $name, $tag );
		[ $now ]  = \BWS\DynamicTags\MigrationRegistry::parse_tag_string( $renamed );
		$new      = \BWS\DynamicTags\MigrationRegistry::apply_option_migration( $now, $renamed );
		if ( $new !== $tag ) {
			++$n;
			if ( false === strpos( $dt_after, $new ) ) {
				$bad[] = "not on the page: {$new}";
			}
		}
		if ( $render( $new ) !== $dt_render_before[ $tag ] ) {
			$bad[] = "{$tag} => " . var_export( $dt_render_before[ $tag ], true ) . ' became ' . var_export( $render( $new ), true ) . " ({$new})";
		}
	}
	$check( 'every migrated datetime tag prints byte for byte what its old form printed (' . $n . ' rewritten, ' . count( $dt_old ) . ' checked)', array() === $bad && $n >= 20, implode( '; ', array_slice( $bad, 0, 5 ) ) );
}

// ---------------------------------------------------------------------------
// 4c. IMAGE FALLBACK → media (FW-197) — `{{image}}` stored with its `fallback` as a bare
// attachment id (1.7.3 on) or as a URL (before that). Three throwaway posts, one shape each, created
// here and deleted below rather than seeded: no page carries these shapes, and a blueprint page
// would enter the page-snapshot set. Expected: the bare id and the URL that names an attachment
// both convert to `fallback:media,<ID>` and print the same image afterwards; the URL that names
// none is SKIPPED with `unresolvable_fallback_url`, left byte for byte on the page, and still
// prints what it printed. Ids come from the pinned attachments (`fixture-photo-bob` 900005,
// `fixture-photo-alice` 900004), so a drift in the manifest fails here by name.
// ---------------------------------------------------------------------------
$fb_alice_url = (string) wp_get_attachment_url( 900004 );
$check( 'the attachment the URL case points at exists (900004)', '' !== $fb_alice_url, 'url=' . var_export( $fb_alice_url, true ) );

// `key:` names a field no post has, so the read always misses and what prints is the fallback.
$fb_cases = array(
	'bare id'          => array( 'was' => '900005', 'tag' => '{{image key:bws_vm_no_such_field|as:id|fallback:900005}}', 'to' => 'media,900005', 'out' => '900005' ),
	'resolving URL'    => array( 'was' => $fb_alice_url, 'tag' => '{{image key:bws_vm_no_such_field|as:id|fallback:' . $fb_alice_url . '}}', 'to' => 'media,900004', 'out' => '900004' ),
	'dead URL'         => array( 'tag' => '{{image key:bws_vm_no_such_field|as:id|fallback:https://example.com/bws-vm-nothing-here.png}}', 'to' => null, 'out' => '' ),
);
$fb_ids = array();
foreach ( $fb_cases as $name => $case ) {
	$fb_ids[ $name ] = (int) wp_insert_post( array(
		'post_title'   => 'bws-vm image fallback: ' . $name,
		'post_name'    => 'bws-vm-image-fallback-' . sanitize_title( $name ),
		'post_status'  => 'publish',
		'post_type'    => 'post',
		'post_content' => "<!-- wp:paragraph -->\n<p>" . $case['tag'] . "</p>\n<!-- /wp:paragraph -->",
	) );
	$check( "created the {$name} post", $fb_ids[ $name ] > 0 );
}

// BEFORE: each case prints through the reader that accepts the old shapes, so this is the render the
// run must not move. The dead URL prints nothing, which is why its row below also checks the scan.
foreach ( $fb_cases as $name => $case ) {
	$fb_cases[ $name ]['before'] = $render( $case['tag'] );
	$check( "{$name}: renders before the run", $case['out'] === $fb_cases[ $name ]['before'], 'out=' . var_export( $fb_cases[ $name ]['before'], true ) . ' expected=' . var_export( $case['out'], true ) );
}

// REPORT.
$fb_scan = static function ( int $id ) {
	foreach ( \BWS\DynamicTags\Admin\TagConverter::scan() as $r ) {
		if ( 'widget' !== ( $r['kind'] ?? 'post' ) && (int) $r['post_id'] === $id ) {
			return $r;
		}
	}
	return null;
};
foreach ( $fb_cases as $name => $case ) {
	$r      = $fb_scan( $fb_ids[ $name ] );
	$labels = $r ? wp_list_pluck( (array) $r['option_migrations'], 'label' ) : array();
	$fires  = (bool) array_filter( $labels, static fn( $l ) => false !== strpos( $l, 'fallback image' ) );
	$skips  = $r ? array_values( array_filter( (array) $r['deprecated_tags'], static fn( $d ) => 'skipped' === $d['status'] ) ) : array();
	if ( null !== $case['to'] ) {
		$check( "{$name}: the scan lists the fallback conversion", $fires && array() === $skips, 'labels=' . implode( ' | ', $labels ) . ' skips=' . wp_json_encode( $skips ) );
	} else {
		$check(
			"{$name}: the scan lists it as skipped (unresolvable_fallback_url) and lists no conversion",
			! $fires && 1 === count( $skips ) && 'unresolvable_fallback_url' === $skips[0]['reason'] && 'image' === $skips[0]['tag'],
			'labels=' . implode( ' | ', $labels ) . ' skips=' . wp_json_encode( $skips )
		);
	}
}

// RUN.
foreach ( $fb_cases as $name => $case ) {
	$res   = \BWS\DynamicTags\Admin\TagConverter::migrate_post( $fb_ids[ $name ] );
	$after = get_post( $fb_ids[ $name ] )->post_content;
	if ( null !== $case['to'] ) {
		$new = str_replace( 'fallback:' . $case['was'], 'fallback:' . $case['to'], $case['tag'] );
		$check( "{$name}: the run rewrote it to {$case['to']}", ! empty( $res['changed'] ) && false !== strpos( $after, $new ), 'after=' . $after );
		$check( "{$name}: prints the same image after the run", $render( $new ) === $case['before'], 'before=' . var_export( $case['before'], true ) . ' after=' . var_export( $render( $new ), true ) );
	} else {
		$check( "{$name}: the run left it on the page byte for byte", false !== strpos( $after, $case['tag'] ) && empty( $res['changed'] ), 'result=' . wp_json_encode( $res ) . ' after=' . $after );
		$check( "{$name}: prints what it printed before", $render( $case['tag'] ) === $case['before'] );
	}
}

// REPORT/RUN AGREEMENT: a second scan has nothing left to convert on any of the three, and still lists the dead URL.
foreach ( $fb_cases as $name => $case ) {
	$r      = $fb_scan( $fb_ids[ $name ] );
	$fires  = $r && array_filter( wp_list_pluck( (array) $r['option_migrations'], 'label' ), static fn( $l ) => false !== strpos( $l, 'fallback image' ) );
	$skips  = $r ? array_filter( (array) $r['deprecated_tags'], static fn( $d ) => 'skipped' === $d['status'] ) : array();
	$check( "{$name}: a second scan has nothing to convert", ! $fires );
	$check( "{$name}: a second scan " . ( null === $case['to'] ? 'still lists it as skipped' : 'lists no skip' ), null === $case['to'] ? 1 === count( $skips ) : 0 === count( $skips ) );
}

foreach ( $fb_ids as $id ) {
	wp_delete_post( $id, true );
}

// ---------------------------------------------------------------------------
// 4d. JOIN CARRY (FW-120) — `{{join}}` wire where a later slot takes its source, field, or limit
// from an earlier one. One throwaway post, deleted below. The first slot names Matrix: Post Meta by
// id, so the relationship is read whatever page this runs on. join-rewrite-test.php owns what each
// slot resolves to; this owns that the page prints the same after the run.
// ---------------------------------------------------------------------------
$jc_root = get_page_by_path( 'matrix-post-meta' );
$jc_src  = 'src(post,' . ( $jc_root ? $jc_root->ID : 0 ) . ';refs,related_staff';
$jc_tags = array(
	"{{join A:{$jc_src});key(name_first)|B:src(same);use(same)}}",
	"{{join A:{$jc_src},limit[2]);key(name_first)|B:src(same);key(main_line)}}",
	"{{join A:{$jc_src});use(title)|B:src(refs);key(contact_email)}}",
);
$jc_id   = wp_insert_post( wp_slash( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'join carry migration', 'post_content' => implode( "\n\n", array_map( static fn( $t ) => "<!-- wp:paragraph -->\n<p>{$t}</p>\n<!-- /wp:paragraph -->", $jc_tags ) ) ) ) );
$jc_read = static function () use ( $jc_id, $render ): array {
	clean_post_cache( $jc_id );
	preg_match_all( '~<p>(.*?)</p>~s', (string) get_post( $jc_id )->post_content, $m );
	return array( $m[1], array_map( $render, $m[1] ) );
};
list( , $jc_before ) = $jc_read();
$jc_result           = \BWS\DynamicTags\Admin\TagConverter::migrate_post( $jc_id );
list( $jc_wire, $jc_after ) = $jc_read();
foreach ( $jc_tags as $i => $tag ) {
	// Empty before and after would compare equal and prove nothing.
	$check( 'join carry ' . ( $i + 1 ) . ': prints something before the run', '' !== $jc_before[ $i ] && $tag !== $jc_before[ $i ], 'out=' . var_export( $jc_before[ $i ], true ) );
	$check( 'join carry ' . ( $i + 1 ) . ': rewritten without same', ( $jc_wire[ $i ] ?? '' ) !== $tag && false === strpos( $jc_wire[ $i ] ?? 'same', 'same' ) && false === strpos( $jc_wire[ $i ] ?? '', 'src(refs)' ), 'wire=' . ( $jc_wire[ $i ] ?? '' ) . ' result=' . wp_json_encode( $jc_result ) );
	$check( 'join carry ' . ( $i + 1 ) . ': prints the same after the run', $jc_before[ $i ] === ( $jc_after[ $i ] ?? null ), 'before=' . var_export( $jc_before[ $i ], true ) . ' after=' . var_export( $jc_after[ $i ] ?? null, true ) );
}
wp_delete_post( $jc_id, true );

// ---------------------------------------------------------------------------
// 5. REACH — asserted, not merely stated. scan() reaches two stores: the POSTS table and, since
// FW-73, the `widget_block` option (one row per instance, `kind: widget`). Any OTHER option
// is out of reach: it is neither reported nor rewritten, and once the prefix is retired it
// renders its own braces there forever. Probed with a real option rather than described in
// a comment, because "the converter does not reach it" and "the converter reached it and
// left it alone" are the same picture from the outside and only one of them is true.
// ---------------------------------------------------------------------------
$widget_option = 'bws_fixture_widget_probe';
$widget_wire   = '{{fixture_text key:role}}';
update_option( $widget_option, $widget_wire, false );

$widget_scan = \BWS\DynamicTags\Admin\TagConverter::scan();
$post_rows   = array_filter( $widget_scan, static fn( $r ) => 'widget' !== ( $r['kind'] ?? 'post' ) );
$widget_rows = array_filter( $widget_scan, static fn( $r ) => 'widget' === ( $r['kind'] ?? 'post' ) );
$widget_ids  = wp_list_pluck( $post_rows, 'post_id' );
foreach ( $widget_ids as $id ) {
	\BWS\DynamicTags\Admin\TagConverter::migrate_post( (int) $id );
}

// The scan names posts and `widget_block` instances only, so the probe's immunity is the
// assertion: a full run over everything the converter reports leaves it byte-identical.
$check( 'a modifier tag in an OTHER option survives a full converter run byte-identical', $widget_wire === get_option( $widget_option ), 'stored=' . var_export( get_option( $widget_option ), true ) . ' ran over ' . count( $widget_ids ) . ' reported posts' );

// THE COST OF BEING OUT OF REACH, now that the prefix is retired: it does not go on
// rendering, it renders its own braces on a published surface with nothing left to fix it.
// This is FW-129's gate stated as a measurement rather than as a paragraph.
$widget_render = $render( get_option( $widget_option ) );
$check( 'and it renders its own braces — out of reach is permanent, and after retirement it is visible', $widget_wire === $widget_render, 'out=' . var_export( $widget_render, true ) );

delete_option( $widget_option );

// The seeded `widget_block` instance 9001 IS reached (FW-73): scan() lists it, the widget
// migrate rewrites its deprecated tag and nothing beside it, restore puts the stored bytes back.
$seeded_before = get_option( 'widget_block' );
$seed_row      = array_values( array_filter( $widget_rows, static fn( $r ) => 'widget:9001' === $r['row_id'] ) );
$check( 'scan lists the seeded block widget as widget:9001', 1 === count( $seed_row ), 'widget rows=' . implode( ',', wp_list_pluck( $widget_rows, 'row_id' ) ) );

$tc      = \BWS\DynamicTags\Admin\TagConverter::class;
$ran     = $tc::migrate_widgets( array( 9001 ) );
$now     = get_option( 'widget_block' );
$content = (string) ( $now[9001]['content'] ?? '' );
$check( 'migrating widget 9001 rewrote it', ! empty( $ran[9001]['changed'] ), 'ran=' . wp_json_encode( $ran ) );
$check( 'its deprecated tag is gone', false === strpos( $content, '{{post_custom_datetime_single' ), 'content=' . $content );
$check( 'the registered and the unregistered tags beside it are untouched', false !== strpos( $content, '{{phone key:main_line}}' ) && false !== strpos( $content, '{{email key:contact_email}}' ) && false !== strpos( $content, '{{bws_fixture_unregistered key:role}}' ), 'content=' . $content );
$check( 'the registered tag carrying a legacy option has it renamed, and keeps its value tag (v37)', false === strpos( $content, 'fallback_text' ) && 1 === preg_match( '/\{\{text [^}]*fixed:Varsity[^}]*fallback:none[^}]*\}\}/', $content ), 'content=' . $content );
$check( '_multiwidget survives the write', 1 === ( $now['_multiwidget'] ?? null ), 'widget_block keys=' . implode( ',', array_keys( (array) $now ) ) );
$check( 'a backup exists, so Restore shows', '' !== $tc::widget_backup_line() );

$restored = $tc::restore_widgets();
$check( 'restore reverts the widget byte-identical to what was seeded', array( 9001 ) === $restored['restored'] && $seeded_before === get_option( 'widget_block' ), 'restored=' . wp_json_encode( $restored ) );
$check( 'and the backup is gone, so the button is too', '' === $tc::widget_backup_line() );

echo $fail
	? "\nMIGRATION VERIFY FAILED ({$fail})\n"
	: "\nMIGRATION VERIFY PASSED — reseed to restore the pre-conversion corpus:\n  bin/seed.sh <site> core-structures\n";
exit( $fail ? 1 : 0 );
