<?php
/**
 * core-structures blueprint — GB block markup generator.
 *
 * Builds GenerateBlocks page content for the matrix pages from tag strings.
 * Four shapes cover every flat matrix row (reference corpus:
 * tools/debug/matrix-page-blocks.html):
 *
 *  1. section wrapper — generateblocks/element div + wp:heading
 *  2. text row       — generateblocks/text p, tag string in body
 *  3. media row      — tag string duplicated in comment-JSON htmlAttributes.src
 *                      AND the rendered <img src>; the two copies MUST match,
 *                      and the per-block css string is keyed to the uniqueId
 *  4. query/looper   — query → looper → loop-item → text; fixed skeleton
 *
 * uniqueId is 8 hex chars, any unique value — derived deterministically from
 * content so reseeding is diff-stable.
 *
 * Complex styled/structural surfaces are OUT of scope — those stay
 * hand-build + snapshot (fixture-testbed plan, block-generation pin).
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WP_CLI' ) ) {
	exit;
}

/** Deterministic 8-hex uniqueId. */
function bws_fixture_gb_uid( $seed ) {
	return substr( md5( 'bwsfx:' . $seed ), 0, 8 );
}

/** Shape 2 — text row. Body may be a tag string, label text, or both. */
function bws_fixture_gb_text_block( $body, $seed = '' ) {
	$uid = bws_fixture_gb_uid( $seed !== '' ? $seed : $body );

	// `<` ONLY, and after the uid is seeded off the raw body so no id moves.
	// A row label naming markup it expects (`<caption id>`, `<th>`) writes a real tag into
	// the block's saved HTML, and the editor's saved-vs-parsed check then fails the block
	// with "unexpected or invalid content" -- an error that renders on the LABEL block ABOVE
	// the row it describes, so it reads as a defect in the row before it.
	//
	// NOT `>`, measured: dozens of labels use `->` as a prose arrow, and escaping it moved 16
	// of 17 pages in the snapshot baseline for a defect a lone `>` does not cause -- it is
	// valid literal text in HTML and the committed baseline carries it raw. NOT esc_html()
	// either, which would additionally entity-encode every label's quotes.
	$body = str_replace( '<', '&lt;', $body );
	// A {{content}} row prints block-level markup (FW-144), so it is hosted in a div: a <p>
	// around it would nest paragraphs and the browser would split the row.
	$el = preg_match( '/\{\{(?:try_)?content[ }]/', $body ) ? 'div' : 'p';
	return sprintf(
		"<!-- wp:generateblocks/text {\"uniqueId\":\"%1\$s\",\"tagName\":\"%3\$s\",\"className\":\"\"} -->\n<%3\$s class=\"gb-text\">%2\$s</%3\$s>\n<!-- /wp:generateblocks/text -->",
		$uid,
		$body,
		$el
	);
}

/**
 * Shape 2b — block-host row for a tag that outputs whole HTML (e.g. {{table}}).
 *
 * {{table}} emits a full <table>; it must NOT sit in a <p> (the tag warns of
 * this). Host it in a generateblocks/TEXT block with tagName:div — the SAME
 * dynamic-tag-resolving block as the <p> text row, just a div wrapper (the
 * "text-as-div" host, {{content}} precedent). NOT generateblocks/element (a
 * container that does NOT parse dynamic tags in its body → "invalid content").
 * A label line precedes it (own <p>) so the front-end output maps to a matrix id.
 */
function bws_fixture_gb_block_host_row( $label, $tag ) {
	$uid   = bws_fixture_gb_uid( 'blockhost:' . $label . $tag );
	$lbl   = bws_fixture_gb_text_block( $label . ':', 'blockhost-label:' . $label );
	$inner = $lbl . "\n\n<!-- wp:generateblocks/text {\"uniqueId\":\"{$uid}\",\"tagName\":\"div\",\"className\":\"\"} -->\n"
		. "<div class=\"gb-text\">{$tag}</div>\n<!-- /wp:generateblocks/text -->";
	return $inner;
}

/** Shape 3 — media row. Tag string duplicated in JSON attrs and rendered HTML. */
function bws_fixture_gb_media_block( $tag, $seed = '' ) {
	$uid  = bws_fixture_gb_uid( 'media:' . ( $seed !== '' ? $seed : $tag ) );
	$json = json_encode(
		array(
			'uniqueId'       => $uid,
			'tagName'        => 'img',
			'styles'         => array(
				'height'    => 'auto',
				'maxWidth'  => '100%',
				'objectFit' => 'cover',
				'width'     => 'auto',
			),
			'css'            => ".gb-media-{$uid}{height:auto;max-width:100%;object-fit:cover;width:auto}",
			'htmlAttributes' => array(
				'alt' => '',
				'src' => $tag,
			),
			'className'      => '',
		)
	);
	return sprintf(
		"<!-- wp:generateblocks/media %s -->\n<img class=\"gb-media-%s\" alt=\"\" src=\"%s\"/>\n<!-- /wp:generateblocks/media -->",
		$json,
		$uid,
		$tag
	);
}

/** Shape 4 — query/looper nest around one inner tag string. Post loops only; see 4b. */
function bws_fixture_gb_query_loop( array $query, $inner_tag, $seed ) {
	return bws_fixture_gb_query_loop_blocks(
		$query,
		bws_fixture_gb_text_block( $inner_tag, 'loop-inner:' . $seed ),
		$seed
	);
}

/**
 * Shape 4b — the same nest around ALREADY-BUILT inner blocks.
 *
 * Exists for the one case Shape 4 cannot express: a loop item whose tag is EXPECTED to
 * render empty. GB hides a text block whose tag resolves to nothing and hides the WHOLE
 * block, so a single-block item inside a loop takes its own static label with it and the
 * case reads as missing fixture — exactly what bws_fixture_gb_empty_row() solves outside
 * a loop, and it needs two blocks to do it.
 *
 * Shape 4 delegates here rather than the two carrying a copy of the nest each: the query
 * / looper / loop-item wrapper is one structure and GB's block grammar is where it is
 * defined, not here.
 *
 * `$query_type` is the block attribute GB dispatches the query on, and the same reason
 * keeps it here: a term loop and a user loop differ from a post loop in that string and
 * in the `query` args, not in the nest. The two non-post values belong to the co-resident
 * query extension, and BLOCK MARKUP IS THE ONE PLACE THAT MAY NAME THEM — an author
 * building the loop in the editor picks it from that extension's own control. Nothing
 * under includes/ keys on them: recognition there is on the shape of the loop item, so it
 * holds for any extension. Shape 4 does not take it: post loops are what it is for, and a
 * parameter with no caller is a guess about the next one.
 *
 * @since 1.17.0
 * @since 1.19.0 $query_type.
 */
function bws_fixture_gb_query_loop_blocks( array $query, $inner_blocks, $seed, $query_type = 'WP_Query' ) {
	$q_uid  = bws_fixture_gb_uid( 'query:' . $seed );
	$l_uid  = bws_fixture_gb_uid( 'looper:' . $seed );
	$i_uid  = bws_fixture_gb_uid( 'item:' . $seed );
	$q_json = json_encode(
		array(
			'uniqueId'  => $q_uid,
			'tagName'   => 'div',
			'queryType' => $query_type,
			'query'     => $query,
			'className' => '',
		)
	);
	$inner = $inner_blocks;
	return "<!-- wp:generateblocks/query {$q_json} -->\n<div>"
		. "<!-- wp:generateblocks/looper {\"uniqueId\":\"{$l_uid}\",\"tagName\":\"ol\",\"className\":\"\"} -->\n<ol>"
		. "<!-- wp:generateblocks/loop-item {\"uniqueId\":\"{$i_uid}\",\"tagName\":\"li\",\"className\":\"\"} -->\n"
		. "<li class=\"gb-loop-item\">{$inner}</li>\n"
		. "<!-- /wp:generateblocks/loop-item --></ol>\n"
		. "<!-- /wp:generateblocks/looper --></div>\n"
		. "<!-- /wp:generateblocks/query -->";
}

/**
 * A GB Pro POST_META query loop — one item per ACF repeater row.
 *
 * The ONLY fixture whose loop is on repeater rows, and it cannot be substituted. An item
 * here is a bare ACF sub-field ARRAY with no `ID` key, so `bws_get_loop_item_context()`
 * reports `in_loop` with `item_post_id` FALSE — no post entity to bind. The source factory
 * resolves a `meta_row`, and the family's row arm reads the value off that row.
 *
 * A `WP_Query` loop (bws_fixture_gb_query_loop) CANNOT stand in for this: its items are
 * WP_Post objects, so a post id always resolves and no row source is built. Neither can
 * `wp bws render-tag --loop-item=<post_id>`, which takes a post id by construction.
 *
 * `meta_key_id` empty = read the repeater off the CURRENT post, which is the page these
 * rows are seeded onto. `posts_per_page` is the string '-1' because GB Pro compares it
 * with `===` against a string before treating it as "all rows".
 *
 * @since 1.17.0
 */
function bws_fixture_gb_post_meta_loop( $meta_key, $inner_tag, $seed ) {
	$q_uid  = bws_fixture_gb_uid( 'metaquery:' . $seed );
	$l_uid  = bws_fixture_gb_uid( 'metalooper:' . $seed );
	$i_uid  = bws_fixture_gb_uid( 'metaitem:' . $seed );
	$q_json = json_encode(
		array(
			'uniqueId'  => $q_uid,
			'tagName'   => 'div',
			'queryType' => 'post_meta',
			'query'     => array(
				'meta_key'       => $meta_key,
				'meta_key_id'    => '',
				'posts_per_page' => '-1',
			),
			'className' => '',
		)
	);
	$inner = bws_fixture_gb_text_block( $inner_tag, 'metaloop-inner:' . $seed );
	return "<!-- wp:generateblocks/query {$q_json} -->\n<div>"
		. "<!-- wp:generateblocks/looper {\"uniqueId\":\"{$l_uid}\",\"tagName\":\"ol\",\"className\":\"\"} -->\n<ol>"
		. "<!-- wp:generateblocks/loop-item {\"uniqueId\":\"{$i_uid}\",\"tagName\":\"li\",\"className\":\"\"} -->\n"
		. "<li class=\"gb-loop-item\">{$inner}</li>\n"
		. "<!-- /wp:generateblocks/loop-item --></ol>\n"
		. "<!-- /wp:generateblocks/looper --></div>\n"
		. "<!-- /wp:generateblocks/query -->";
}

/** Shape 1 — section wrapper. $rows = array of already-built block strings. */
function bws_fixture_gb_section( $title, array $rows ) {
	$uid     = bws_fixture_gb_uid( 'section:' . $title );
	$heading = "<!-- wp:heading {\"className\":\"\"} -->\n<h2 class=\"wp-block-heading\">{$title}</h2>\n<!-- /wp:heading -->";
	$inner   = $heading . "\n\n" . implode( "\n\n", $rows );
	return "<!-- wp:generateblocks/element {\"uniqueId\":\"{$uid}\",\"tagName\":\"div\",\"className\":\"\"} -->\n<div>{$inner}</div>\n<!-- /wp:generateblocks/element -->";
}

/** Labeled matrix row: "PH0.1: " prefix + tag, so front-end output maps to matrix rows. */
function bws_fixture_gb_row( $label, $tag ) {
	return bws_fixture_gb_text_block( $label . ': ' . $tag, $label . $tag );
}

/**
 * Shape 2c — row whose tag is EXPECTED to render empty.
 *
 * GB hides a text block whose dynamic tag resolves to nothing, and it hides the
 * WHOLE block — so a one-block row takes its own static label down with it and
 * the case reads as MISSING FIXTURE rather than as the asserted empty. Splitting
 * the label into its own block keeps it visible with nothing after it, which is
 * what "renders empty" should look like on the page.
 *
 * Use ONLY where empty is the expectation; a row that empties unexpectedly should
 * disappear, because that is the signal.
 */
function bws_fixture_gb_empty_row( $label, $tag ) {
	return bws_fixture_gb_text_block( $label . ':', 'emptyrow-label:' . $label )
		. "\n\n" . bws_fixture_gb_text_block( $tag, 'emptyrow:' . $label . $tag );
}

/**
 * Page content: matrix-post-meta (page-matrix-post-meta).
 * Split axis is SOURCE-STATE: this page = explicit reads off the current post
 * (+ src:site, src:ref). One section group per tag family — phone now; other
 * families append their sections here as they accrete (Deliverable B).
 * Settings-dependent rows (global CC / strip toggles) render the same tag; the
 * matrix says which setting state to view under.
 */
function bws_fixture_page_content_matrix_post_meta() {
	$sections = array();

	// E1 — the email fixed read (FW-141 04); email-test-matrix.md. Obfuscation is seeded OFF.
	$sections[] = bws_fixture_gb_section( 'Email E1 - fixed read (FW-141)', array(
		bws_fixture_gb_row( 'E1.1 (expect info@example.com as a mailto link)', '{{email fixed:info@example.com}}' ),
		bws_fixture_gb_row( 'E1.2 (expect a mailto link carrying ?subject=Hello%20there)', '{{email fixed:info@example.com|subject:Hello there}}' ),
		bws_fixture_gb_row( 'E1.3 (expect info@example.com, plain text)', '{{email fixed:info@example.com|noLink}}' ),
		bws_fixture_gb_row( 'E1.4 (expect info@example.com / info@example.com)', '{{email src:refs,related_staff|fixed:info@example.com|noLink|sep: / }}' ),
		bws_fixture_gb_row( 'E1.5 (expect sales@example.test - no source resolved, so the fallback fires)', '{{email src:refs,no_such_rel|fixed:info@example.com|fallback:sales@example.test|noLink}}' ),
		bws_fixture_gb_row( 'E1.6 (expect sales@example.test - the invalid entry is empty)', '{{email fixed:not-an-email|fallback:sales@example.test|noLink}}' ),
		bws_fixture_gb_empty_row( 'E1.7 (expect EMPTY - invalid entry, no fallback)', '{{email fixed:not-an-email}}' ),
		bws_fixture_gb_row( 'E1.8 (expect jane@example.test - a stored key+fixed pair reads the key)', '{{email src:ref|ref:related_staff|key:contact_email|fixed:info@example.com|noLink}}' ),
		bws_fixture_gb_row( 'E1.9 (expect info@example.com - the site is a source)', '{{email src:site|fixed:info@example.com|noLink}}' ),
	) );

	// E2 — a fixed try_email attempt (FW-141 05); email-test-matrix.md §E2. Obfuscation is seeded OFF.
	$sections[] = bws_fixture_gb_section( 'Email E2 - fixed try_email attempt (FW-141 05)', array(
		bws_fixture_gb_row( 'E2.1 (expect info@example.com)', '{{try_email A:fixed(info@example.com)|noLink}}' ),
		bws_fixture_gb_row( 'E2.2 (expect jane@example.test, tom@example.test - the field attempt has a value, so the fixed one never runs)', '{{try_email A:src(refs,related_staff);key(contact_email)|B:fixed(info@example.com)|noLink}}' ),
		bws_fixture_gb_row( 'E2.3 (expect info@example.com - the empty field attempt falls through)', '{{try_email A:key(nonexistent_field)|B:fixed(info@example.com)|noLink}}' ),
		bws_fixture_gb_row( 'E2.4 (expect info@example.com - the invalid first attempt is empty)', '{{try_email A:fixed(not-an-email)|B:fixed(info@example.com)|noLink}}' ),
		bws_fixture_gb_row( 'E2.5 (expect sales@example.test - the fixed attempt resolved no source)', '{{try_email A:src(refs,no_such_rel);fixed(info@example.com)|fallback:sales@example.test|noLink}}' ),
		bws_fixture_gb_row( 'E2.6 (expect a mailto link carrying ?subject=Hello)', '{{try_email A:fixed(info@example.com)|subject:Hello}}' ),
		bws_fixture_gb_row( 'E2.7 (expect info@example.com / info@example.com - once per staff post)', '{{try_email A:src(refs,related_staff);fixed(info@example.com)|sep: / |noLink}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Phone PH0 - href rebuild', array(
		bws_fixture_gb_row( 'PH0.1', '{{phone key:main_line}}' ),
		bws_fixture_gb_row( 'PH0.2', '{{phone key:booking_line}}' ),
		bws_fixture_gb_row( 'PH0.3', '{{phone key:after_hours_line}}' ),
		bws_fixture_gb_row( 'PH0.4', '{{phone key:sms_number}}' ),
		bws_fixture_gb_row( 'PH0.5', '{{phone key:intl_desk}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Phone PH1 - country code + trunk-0', array(
		bws_fixture_gb_row( 'PH1.1', '{{phone key:us_toll_free}}' ),
		bws_fixture_gb_row( 'PH1.2', '{{phone key:intl_exchange}}' ),
		bws_fixture_gb_row( 'PH1.3/PH1.4', '{{phone key:uk_mobile}}' ),
		bws_fixture_gb_row( 'PH1.5', '{{phone key:sms_number}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Phone PH2 - separated-CC dedupe', array(
		bws_fixture_gb_row( 'PH2.1/PH2.2/PH2.6', '{{phone key:support_tollfree}}' ),
		bws_fixture_gb_row( 'PH2.3', '{{phone key:sales_tollfree}}' ),
		bws_fixture_gb_row( 'PH2.4', '{{phone key:fax_tollfree}}' ),
		bws_fixture_gb_row( 'PH2.5', '{{phone key:intl_support}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Phone PH2b - flat leading CC', array(
		bws_fixture_gb_row( 'PH2b.1/PH2b.2/PH2b.4', '{{phone key:flat_tollfree}}' ),
		bws_fixture_gb_row( 'PH2b.3', '{{phone key:flat_local}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Phone PH3 - noLink / list / fallback', array(
		bws_fixture_gb_row( 'PH3.1', '{{phone key:uk_mobile|noLink}}' ),
		bws_fixture_gb_row( 'PH3.2', '{{phone srcTermIn:department|key:phone|limit:5}}' ),
		bws_fixture_gb_row( 'PH3.5', '{{phone key:unused_line}}' ),
		bws_fixture_gb_row( 'PH3.6', '{{phone key:short_code}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Phone PH4 - extension + sources', array(
		bws_fixture_gb_row( 'PH4.1', '{{phone key:front_desk_ext}}' ),
		bws_fixture_gb_row( 'PH4.2', '{{phone src:site|key:org_phone}}' ),
		bws_fixture_gb_row( 'PH4.3', '{{phone src:current|key:main_line}}' ),
		bws_fixture_gb_row( 'PH4.4', '{{phone src:ref|ref:related_staff|key:main_line}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Phone PH6 - security', array(
		bws_fixture_gb_row( 'PH6.1', '{{phone key:hacked_line}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Phone PH7 - fixed read (FW-141)', array(
		bws_fixture_gb_row( 'PH7.1 (expect 555-867-5309 as a tel link)', '{{phone fixed:555-867-5309}}' ),
		bws_fixture_gb_row( 'PH7.2 (expect the same link twice, one per staff post)', '{{phone src:refs,related_staff|fixed:555-867-5309}}' ),
		bws_fixture_gb_row( 'PH7.3 (expect the link once - the step limit applies)', '{{phone src:refs,related_staff,limit(1)|fixed:555-867-5309}}' ),
		bws_fixture_gb_row( 'PH7.4 (expect 555-867-5309, plain text)', '{{phone fixed:555-867-5309|noLink}}' ),
		bws_fixture_gb_row( 'PH7.5 (expect 555-000-1111 - no source resolved, so the fallback fires)', '{{phone src:refs,no_such_rel|fixed:555-867-5309|fallback:555-000-1111}}' ),
		bws_fixture_gb_row( 'PH7.6 (expect 555-000-1111 - the entry will not normalize)', '{{phone fixed:abc|fallback:555-000-1111}}' ),
		bws_fixture_gb_row( 'PH7.7 (expect (987) 654-3210 - a stored key+fixed pair reads the key)', '{{phone key:main_line|fixed:555-867-5309}}' ),
		bws_fixture_gb_row( 'PH7.8 (expect 555-867-5309 - the site is a source)', '{{phone src:site|fixed:555-867-5309}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Phone PH8 - fixed try_phone attempt (FW-141 05)', array(
		bws_fixture_gb_row( 'PH8.1 (expect 555-867-5309 as a tel link)', '{{try_phone A:fixed(555-867-5309)}}' ),
		bws_fixture_gb_row( 'PH8.2 (expect (987) 654-3210 - the field attempt has a value, so the fixed one never runs)', '{{try_phone A:key(main_line)|B:fixed(555-867-5309)|noLink}}' ),
		bws_fixture_gb_row( 'PH8.3 (expect 555-867-5309 - the empty field attempt falls through)', '{{try_phone A:key(nonexistent_field)|B:fixed(555-867-5309)|noLink}}' ),
		bws_fixture_gb_row( 'PH8.4 (expect 555-867-5309 - the entry that will not normalize is empty)', '{{try_phone A:fixed(abc)|B:fixed(555-867-5309)|noLink}}' ),
		bws_fixture_gb_row( 'PH8.5 (expect 555-000-1111 - the fixed attempt resolved no source)', '{{try_phone A:src(refs,no_such_rel);fixed(555-867-5309)|fallback:555-000-1111|noLink}}' ),
		bws_fixture_gb_row( 'PH8.6 (expect 555-867-5309 / 555-867-5309 - once per staff post)', '{{try_phone A:src(refs,related_staff);fixed(555-867-5309)|sep: / |noLink}}' ),
	) );

	// text read-seam matrix (text-test-matrix.md). Standing rendered rows for
	// bws_base_text_resolve_value + the shell wrap gate. Term-hop rows (T4) live
	// on the term-archive pages; the src:ref target order (jane first) is pinned
	// by the manifest.
	$sections[] = bws_fixture_gb_section( 'Text T1 - post arm + wrap gate', array(
		bws_fixture_gb_row( 'T1.1', '{{text key:main_line}}' ),
		bws_fixture_gb_row( 'T1.2', '{{text key:main_line|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'T1.3', '{{text use:title|linkTo:permalink|newTab}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Text T3 - srcTermIn list: multi never wraps', array(
		bws_fixture_gb_row( 'T3.1', '{{text srcTermIn:department|use:title|limit:2}}' ),
		bws_fixture_gb_row( 'T3.2', '{{text srcTermIn:department|use:title|limit:2|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'T3.3', '{{text srcTermIn:department|use:title|limit:1|linkTo:permalink}}' ),
	) );

	// T5 — what the '0' guard in includes/hooks.php PRODUCES, observed. Four of these six
	// rows are FIRST-PARTY GB tags: T5.2, T5.4 and T5.5 come back with the zero intact, T5.3
	// comes back empty. T5.4 is the row that breaks first if the guard is ever narrowed to our
	// own tags, and it needs no author setup beyond ticking a checkbox.
	//
	// T5.1b is the SIXTH row and the only one here whose subject is not the guard: it is the
	// same zero read as T5.1 with a fallback attached, and what it holds is that a zero which
	// SURVIVED the guard then survives the hand-off to GB. Before the output boundary it did
	// not — a co-resident extension re-applies `fallback` on an `empty()` test, and `'0'` is
	// empty to PHP. Added 2026-08-26; the rule is at includes/helpers/gb-output-boundary.php.
	//
	// The FOURTH tag NOT OURS reaching the guard is not here and never was: {{term_count}}
	// needs a term query loop, so it is pinned on /matrix-loops/ (loop matrix §QL3). All four
	// are pinned as of blueprint v16.
	//
	// Per-row expectations live in tools/test/text-test-matrix.md §T5; what the guard applies
	// to is decided at the guard itself, not here or there. Measured 2026-08-24 against
	// GB 2.4.1 / GB Pro 2.7.0.
	$sections[] = bws_fixture_gb_section( 'Text T5 - zero preservation', array(
		bws_fixture_gb_row( 'T5.1 (expect 0 - our text tag preserves a field holding zero)', '{{text key:bws_zero_probe}}' ),
		bws_fixture_gb_row( 'T5.1b (expect 0, NOT the word REPLACED - the same zero read, now carrying a fallback; a co-resident extension re-applies fallback whenever the output tests empty(), and zero is empty to PHP, so before the output boundary this row printed its fallback instead of the zero)', '{{text key:bws_zero_probe|fallback:REPLACED}}' ),
		bws_fixture_gb_row( 'T5.2 (expect 0 - a GB CORE tag, zero intact; this page has no comments, so the none label prints and it is a bare zero)', '{{comments_count none:0}}' ),
		bws_fixture_gb_empty_row( 'T5.3 (expect EMPTY, DISAGREEING with T5.1 on the same field - GB core meta read, which comes back empty for a zero)', '{{post_meta key:bws_zero_probe}}' ),
		bws_fixture_gb_query_loop(
			array( 'post_type' => 'staff', 'posts_per_page' => 2, 'orderby' => 'title', 'order' => 'ASC' ),
			'T5.4 THE PIN (expect 0 then 1 - GB Pro loop index, zero-based; item 1 is a bare zero, and its whole block goes with it if the guard stops covering this tag): {{loop_index zeroBased:1}}',
			't5-4-loop-index-zero-based'
		),
		bws_fixture_gb_post_meta_loop(
			'team_members',
			'T5.5 (expect 0 then 4 - GB Pro loop item on the qty sub-field; row 1 holds the string zero, so the guard acts per VALUE inside one loop): {{loop_item key:qty}}',
			't5-5-loop-item-zero'
		),
	) );

	$sections[] = bws_fixture_gb_section( 'Text T7 - src:ref list mode', array(
		bws_fixture_gb_row( 'T7.1', '{{text src:ref|ref:related_staff|use:title}}' ),
		bws_fixture_gb_row( 'T7.2', '{{text src:ref|ref:related_staff|use:title|limit:5}}' ),
		bws_fixture_gb_row( 'T7.3', '{{text src:ref|ref:related_staff|use:title|limit:5|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'T7.4', '{{text src:ref|ref:related_staff|use:title|linkTo:permalink}}' ),
	) );

	// T12 — the fixed read (FW-141): the author's text, once per resolved source. The HTML
	// strip row (T12.8) is render-tag only; see text-test-matrix.md §T12.
	$sections[] = bws_fixture_gb_section( 'Text T12 - fixed read (FW-141)', array(
		bws_fixture_gb_row( 'T12.1 (expect Varsity)', '{{text fixed:Varsity}}' ),
		bws_fixture_gb_row( 'T12.2 (expect Read more twice, each linked to its own staff page)', '{{text src:refs,related_staff|fixed:Read more|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'T12.3 (expect Staff / Staff)', '{{text src:refs,related_staff|fixed:Staff|sep: / }}' ),
		bws_fixture_gb_row( 'T12.4 (expect Staff once - the step limit applies)', '{{text src:refs,related_staff,limit(1)|fixed:Staff}}' ),
		bws_fixture_gb_row( 'T12.5 (expect NONE - no source resolved, so the fallback fires)', '{{text src:refs,no_such_rel|fixed:Read more|fallback:NONE}}' ),
		bws_fixture_gb_row( 'T12.6 (expect VARSITY - GB case applies)', '{{text fixed:Varsity|case:upper}}' ),
		bws_fixture_gb_row( 'T12.7 (expect Note: see | this - escaped colon and bar)', '{{text fixed:Note\: see \| this}}' ),
		bws_fixture_gb_row( 'T12.9 (expect the main line number, not Bar - a stored key+fixed pair reads the key)', '{{text key:main_line|fixed:Bar}}' ),
		bws_fixture_gb_row( 'T12.10 (expect Varsity - the site is a source)', '{{text src:site|fixed:Varsity}}' ),
	) );

	// T13 — a fixed try_text attempt (FW-141 03); text-test-matrix.md §T13.
	$sections[] = bws_fixture_gb_section( 'Text T13 - fixed try_text attempt (FW-141 03)', array(
		bws_fixture_gb_row( 'T13.1 (expect Varsity)', '{{try_text A:fixed(Varsity)}}' ),
		bws_fixture_gb_row( 'T13.2 (expect the main line number, not Bar - the field attempt wins)', '{{try_text A:key(main_line)|B:fixed(Bar)}}' ),
		bws_fixture_gb_row( 'T13.3 (expect Team - the empty field attempt falls through)', '{{try_text A:key(nonexistent_field)|B:fixed(Team)|fallback:NONE}}' ),
		bws_fixture_gb_row( 'T13.4 (expect Team - the first fixed attempt resolved no source)', '{{try_text A:src(refs,no_such_rel);fixed(Read more)|B:fixed(Team)|fallback:NONE}}' ),
		bws_fixture_gb_row( 'T13.5 (expect NONE - every attempt empty)', '{{try_text A:src(refs,no_such_rel);fixed(Read more)|fallback:NONE}}' ),
		bws_fixture_gb_row( 'T13.6 (expect Staff / Staff)', '{{try_text A:src(refs,related_staff);fixed(Staff)|sep: / }}' ),
		bws_fixture_gb_row( 'T13.7 (expect Read more twice, each linked to its own staff page)', '{{try_text A:src(refs,related_staff);fixed(Read more)|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'T13.8 (expect Note: see | this, and; more)', '{{try_text A:fixed(Note\: see \| this, and; more)}}' ),
	) );

	// T14 — a datetime-shaped `key` pasted onto {{text}} reads its first field only;
	// text-test-matrix.md §T14. Two different values (the number, and the zero) make "first"
	// observable in both orders.
	$sections[] = bws_fixture_gb_section( 'Text T14 - datetime-shaped key on text', array(
		bws_fixture_gb_row( 'T14.1 (expect the main line number only - the first read)', '{{text key:main_line;bws_zero_probe}}' ),
		bws_fixture_gb_row( 'T14.2 (expect 0 only - the first read, the order reversed)', '{{text key:bws_zero_probe;main_line}}' ),
		bws_fixture_gb_row( 'T14.3 (expect the main line number only - the first operand)', '{{text key:main_line+bws_zero_probe}}' ),
		bws_fixture_gb_row( 'T14.4 (expect 0 only - the first operand, the order reversed)', '{{text key:bws_zero_probe+main_line}}' ),
		bws_fixture_gb_row( 'T14.5 (expect NONE - the first read is empty and the second does not rescue it)', '{{text key:no_such_field;main_line|fallback:NONE}}' ),
	) );

	// src:site matrix (src-site-test-matrix.md) — SS7 try_ site-slot rows (FW-4,
	// 1.15.0). SS7.8 (WYSIWYG option), SS7.9-positive (site logo) and SS7.12
	// (org_email) need [SUB] state the fixture doesn't seed — matrix notes them;
	// SS7.11 is editor-only (open any try_ block below, check slot src dropdowns).
	$sections[] = bws_fixture_gb_section( 'Site SS7 - try_ site slots', array(
		bws_fixture_gb_row( 'SS7.1', '{{try_title src:site}}' ),
		bws_fixture_gb_row( 'SS7.2', '{{try_permalink src:site}}' ),
		bws_fixture_gb_row( 'SS7.3', '{{try_text src:site|use:title}}' ),
		bws_fixture_gb_row( 'SS7.4', '{{try_text src:site|use:key|key:blogname}}' ),
		bws_fixture_gb_row( 'SS7.5', '{{try_text key:no_such_meta|2-src:site|2-use:key|2-key:blogname}}' ),
		bws_fixture_gb_row( 'SS7.6', '{{try_title src:site|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'SS7.7', '{{try_content src:site}}' ),
		bws_fixture_gb_row( 'SS7.10', '{{try_image as:url|src:site}}' ),
	) );

	// src:site matrix — SS9 keyed image options and GB text options (#193).
	$sections[] = bws_fixture_gb_section( 'Site SS9 - image options and text options', array(
		bws_fixture_gb_row( 'SS9.1 (-> the photo URL)', '{{image as:url|src:site|key:org_logo_array}}' ),
		bws_fixture_gb_row( 'SS9.2 (-> Fixture photo alt text)', '{{image as:alt|src:site|key:org_logo_array}}' ),
		bws_fixture_gb_row( 'SS9.3 (-> the 150x150 photo URL)', '{{image as:url,thumbnail|src:site|key:org_logo_id}}' ),
		bws_fixture_gb_row( 'SS9.4 (-> the photo URL)', '{{image as:url|src:site|key:org_logo_url}}' ),
		bws_fixture_gb_row( 'SS9.5 (-> 900003)', '{{image as:id|src:site|key:org_logo_url}}' ),
		bws_fixture_gb_row( 'SS9.6 (-> the diagram URL, since a site name is not an image)', '{{image as:url|src:site|key:blogname|fallback:media,900001}}' ),
		bws_fixture_gb_row( 'SS9.7 (-> the site name in capitals)', '{{title src:site|case:upper}}' ),
		bws_fixture_gb_row( 'SS9.8 (-> the site name in capitals)', '{{try_text src:site|use:title|case:upper}}' ),
	) );

	// src:site matrix — SS8 datetime try_ site slots (FW-84). The two datetime_
	// templates were the last families without a site slot; FW-4 wired five and
	// left these out. Their keys are TAG-LEVEL, not per-slot, so the fallthrough
	// rows vary only the SOURCE and read one key from whichever store the winning
	// slot names. The property under test is byte-parity with the base tag.
	$sections[] = bws_fixture_gb_section( 'Site SS8 - datetime try_ site slots', array(
		bws_fixture_gb_row( 'SS8.1 (expect September 20, 2030 6:00 PM)', '{{try_datetime_single src:site|key:org_party_datetime}}' ),
		bws_fixture_gb_row( 'SS8.2 (expect January 15, 2020 - custom format over the ACF return format)', '{{try_datetime_single src:site|key:organization_founded|format:F j, Y}}' ),
		bws_fixture_gb_row( 'SS8.3 (expect September 20 9:00 am-September 22, 2030 5:00 pm - site range pair, times included)', '{{try_datetime_range src:site|startKey:org_conference_start|endKey:org_conference_end}}' ),
		bws_fixture_gb_row( 'SS8.4 (expect the date LINKED to the home URL - site sentinel wrap)', '{{try_datetime_single src:site|key:org_party_datetime|linkTo:key|linkKey:home}}' ),
		bws_fixture_gb_row( 'SS8.5 (expect September 20, 2030 6:00 PM - slot A misses on this page, site slot wins)', '{{try_datetime_single key:org_party_datetime|2-src:site}}' ),
		bws_fixture_gb_row( 'SS8.6 (expect August 12, 2030 9:00 AM - slot A hits, site slot never reached)', '{{try_datetime_single key:event_datetime|2-src:site}}' ),
		bws_fixture_gb_row( 'SS8.7 (expect September 20 9:00 am-September 22, 2030 5:00 pm - range falls through to the site slot)', '{{try_datetime_range startKey:org_conference_start|endKey:org_conference_end|2-src:site}}' ),
	) );

	// FW-52 serialization-order editor rows (fw52-order-test-matrix.md). These are
	// EDITOR-EYEBALL fixtures: the point is to OPEN each block in the GB editor and
	// read the reordered tag string (as-front, source contiguous, N- slots grouped),
	// not the front-end render. The tag strings below are intentionally authored in
	// a NON-canonical key order so the normalizer visibly re-sorts them on open.
	// Rendered output is unchanged and secondary; feature_image (matrix-post-meta)
	// backs the image reads with a real seeded attachment.
	$sections[] = bws_fixture_gb_section( 'FW-52 O1 - image as-front (open in editor)', array(
		// O1.1 media block: {{image as:url}} → real <img src>. On open the string
		// should lead with `as:url` (format-front), then src/use/key.
		bws_fixture_gb_media_block( '{{image use:key|key:feature_image|as:url}}', 'fw52-o1-1' ),
		// O1.2-O1.4 nullary return modes (text blocks — output is the raw datum).
		bws_fixture_gb_row( 'O1.2', '{{image key:feature_image|use:key|as:alt}}' ),
		bws_fixture_gb_row( 'O1.3', '{{image key:feature_image|use:key|as:id}}' ),
		bws_fixture_gb_row( 'O1.4', '{{image key:feature_image|use:key|as:caption}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'FW-52 O2 - multi-slot try_text contiguity (open in editor)', array(
		// O2.1 three slots authored scrambled: on open each slot's keys should
		// group contiguously and ascend (1- keys, then 2-, then 3-).
		bws_fixture_gb_row( 'O2.1', '{{try_text 3-use:title|key:name_first|use:key|2-src:site|2-use:key|2-key:blogname|3-src:current}}' ),
		// O2.2 reset-scatter: slot-1 key added last (globally-last in the string)
		// should rejoin its slot-1 siblings on open.
		bws_fixture_gb_row( 'O2.2', '{{try_text use:key|2-src:site|2-use:title|key:name_last}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'FW-52 O3 - datetime format-front + link (open in editor)', array(
		// O3.1 single: authored source-first + link before format; on open the
		// string should lead with the format block (as/format), then source, link,
		// fallback.
		bws_fixture_gb_row( 'O3.1', '{{datetime_single key:event_datetime|linkTo:permalink|as:date|format:F j, Y|fallback:TBA}}' ),
		// O3.2 range: format block (as/rangeSep/format) leads, start/end keys in
		// source, link after.
		bws_fixture_gb_row( 'O3.2', '{{datetime_range startKey:event_start_date|endKey:event_end_date|linkTo:permalink|as:date|rangeSep:–}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'FW-52 O4 - image as+size fold (open in editor)', array(
		// O4.1 media block: {{image as:url,medium}} → real <img src>. Authored
		// scrambled (key/use before as); on open the folded `as:url,medium` token
		// should lead (format group). In the modal, flip Return As URL->alt->URL:
		// the size dropdown hides on nullary and RESTORES `medium` back on URL.
		bws_fixture_gb_media_block( '{{image use:key|key:feature_image|as:url,medium}}', 'fw52-o4-1' ),
		// O4.2 size arg absent: composite writes the default (`full`) on open, so
		// the string should read `as:url,full` (default size always-serialized).
		bws_fixture_gb_row( 'O4.2', '{{image use:key|key:feature_image|as:url}}' ),
		// O4.3 nullary mode: NO size sub-slot (bare `as:alt`); size dropdown hidden
		// in the modal. String must carry no interior `,,`.
		bws_fixture_gb_row( 'O4.3', '{{image use:key|key:feature_image|as:alt}}' ),
		// O4.4 migration round-trip: LEGACY split wire (`size:` separate) — on open
		// the transform folds it into `as:url,medium`; orphan `size:` token gone.
		bws_fixture_gb_row( 'O4.4', '{{image as:url|size:medium|use:key|key:feature_image}}' ),
		// O4.5 migration: legacy `size:` on a nullary mode is DROPPED (was dead at
		// render) — on open the string is a bare `as:alt`, no size token.
		bws_fixture_gb_row( 'O4.5', '{{image as:alt|size:large|key:feature_image|use:key}}' ),
	) );

	// limit-default matrix (limit-default-test-matrix.md, 1.17.0). Cross-cutting
	// like the FW-52 rows above — named for the PROPERTY, not a tag family. L1
	// pins the regression floor (unset limit stays 1 AND exactly one anchor prints,
	// linking being per item); L2 pins explicit values; L3 exercises the new `0` = UNLIMITED
	// semantics. Fixture state: this page carries two valid department terms
	// (Support, Sales) and related_staff = jane, tom (jane FIRST), so every list
	// row has ≥2 candidates and a 1→many flip is VISIBLE.
	// The L1 rows are the ones to read first after any limit-touching change: a
	// silent flip drops the <a> while the text still reads fine.
	$sections[] = bws_fixture_gb_section( 'Limit L1 - unset limit MUST stay 1 (one value AND link present)', array(
		bws_fixture_gb_row( 'L1.1 (expect ONE dept name, linked)', '{{text srcTermIn:department|use:title|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'L1.2 (expect Jane Partner only, linked)', '{{text src:ref|ref:related_staff|use:title|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'L1.3 (expect Jane Partner only, linked)', '{{title src:ref|ref:related_staff|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'L1.4 (expect ONE dept name, linked)', '{{title srcTermIn:department|linkTo:permalink}}' ),
		bws_fixture_gb_row( "L1.5 (expect ONE date - jane's - linked)", '{{datetime_single src:ref|ref:related_staff|key:event_datetime|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'L1.6 (expect ONE date, no separator)', '{{datetime_range srcTermIn:department|startKey:event_date}}' ),
		bws_fixture_gb_row( 'L1.7 (expect ONE dept name, no separator)', '{{try_text srcTermIn:department|use:title}}' ),
		bws_fixture_gb_row( 'L1.8 (expect ONE mailto anchor)', '{{email src:ref|ref:related_staff|key:contact_email}}' ),
		bws_fixture_gb_row( 'L1.9 (expect ONE tel anchor)', '{{phone src:ref|ref:related_staff|key:main_line}}' ),
		bws_fixture_gb_row( 'L1.10 (expect ONE dept name joined to THAT term\'s blurb -> Sales, Sales handles quotes...)', '{{join srcTermIn:department|use:title|2-key:blurb}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Limit L2 - explicit values still behave', array(
		bws_fixture_gb_row( 'L2.1 (expect BOTH names comma-joined, EACH its own link)', '{{text src:ref|ref:related_staff|use:title|limit:2|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'L2.2 (expect Jane Partner linked - explicit 1 === unset 1)', '{{text src:ref|ref:related_staff|use:title|limit:1|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'L2.3 (expect both dept names - no ceiling)', '{{text srcTermIn:department|use:title|limit:99}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Limit L3 - 0 = UNLIMITED (1.17.0 semantics change)', array(
		bws_fixture_gb_row( 'L3.1 (expect BOTH names - rendered ONE before 1.17.0)', '{{text src:ref|ref:related_staff|use:title|limit:0}}' ),
		bws_fixture_gb_row( 'L3.2 (expect BOTH names - -1 parsed tolerantly)', '{{text src:ref|ref:related_staff|use:title|limit:-1}}' ),
		bws_fixture_gb_row( 'L3.3 (expect Jane Partner linked - is_numeric guard, garbage is NOT unlimited)', '{{text src:ref|ref:related_staff|use:title|limit:abc|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'L3.4 (expect both dept names - try_ dispatch does not break early at 0)', '{{try_text srcTermIn:department|use:title|limit:0}}' ),
		bws_fixture_gb_row( 'L3.5 (expect both dept event dates)', '{{datetime_single srcTermIn:department|key:event_date|limit:0}}' ),
		bws_fixture_gb_row( 'L3.6 (expect both names, EACH its own link - unlimited fans the list and every value it fans to links)', '{{text srcTermIn:department|use:title|limit:0|linkTo:permalink}}' ),
	) );

	// L4 — the unset default is no longer ONE number. Flat wire bounds at 1, chain
	// wire does not (bws_limit_default), which is the whole compatibility
	// mechanism for base-tag source chains: it works on wire no migration can
	// reach. Rows are PAIRS OF SPELLINGS for the same source, and each asserts the
	// link too: chain wire defaulting to many changes how many ANCHORS print as well
	// as how many values do, now that each value carries its own (FW-85).
	$sections[] = bws_fixture_gb_section( 'Limit L4 - the SPELLING selects the unset default (1.17.0)', array(
		bws_fixture_gb_row( 'L4.1 FLAT unset (expect Jane Partner only, linked - the floor)', '{{text src:ref|ref:related_staff|use:title|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'L4.2 CHAIN unset (expect BOTH names, EACH its own link - unlimited fans the list, and the second anchor is what the fan bought)', '{{text src:refs,related_staff|use:title|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'L4.3 CHAIN + explicit 1 (expect Jane Partner only, linked - HAND-WRITTEN wire; a converted tag is L4.10, and OPENING this row absorbs the 1 onto the step)', '{{text src:refs,related_staff|use:title|limit:1|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'L4.4 FLAT term hop unset (expect ONE dept name)', '{{text srcTermIn:department|use:title}}' ),
		bws_fixture_gb_row( 'L4.5 CHAIN term hop unset (expect Sales, Support)', '{{text src:terms,department|use:title}}' ),
		bws_fixture_gb_row( 'L4.6 CHAIN + garbage limit (expect BOTH names - the is_numeric guard falls to the CHAIN default, not to 1)', '{{text src:refs,related_staff|use:title|limit:abc}}' ),
		bws_fixture_gb_row( 'L4.7 root-only chain does not fan (expect Captain, linked)', '{{text src:current|key:role|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'L4.8 PER-STEP limit is a different quantity (expect Jane Partner only, linked)', '{{text src:refs,related_staff,limit(1)|use:title|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'L4.9 L4.8-s partner - without it a per-step limit that did nothing would still pass (expect BOTH names)', '{{text src:refs,related_staff,limit(2)|use:title}}' ),
		// L4.10/L4.11 — what MIGRATION writes, as opposed to what a hand-authored
		// limit does. Each is paired with its flat original, and L4.11 additionally
		// with an unlimited partner, so a mapping that did nothing cannot pass.
		bws_fixture_gb_row( 'L4.10 what MIGRATION writes for L4.1 (expect Jane Partner only, linked - identical to the flat row it replaces)', '{{text src:refs,related_staff,limit(1)|use:title|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'L4.11a TWO fanning steps, FLAT original (expect All Users)', '{{text src:ref|ref:related_staff|srcTermIn:access_tier|use:title}}' ),
		bws_fixture_gb_row( 'L4.11b the same source MIGRATED - both steps limited (expect All Users, same as L4.11a)', '{{text src:refs,related_staff,limit(1);terms,access_tier,limit(1)|use:title}}' ),
		bws_fixture_gb_row( 'L4.11c L4.11b-s partner, no step limits (expect All Users, All Users - this is what makes the pair non-vacuous)', '{{text src:refs,related_staff;terms,access_tier|use:title}}' ),
		// L5.8's SUBJECT: a flat tag carrying an author-stated limit, there to be
		// converted in the editor. Front-end expectation is the pre-conversion one.
		bws_fixture_gb_row( 'L5.8 subject - FLAT with an author-stated limit:3 (expect BOTH names; convert it in the editor and the 3 moves onto the last step)', '{{text src:ref|ref:related_staff|use:title|limit:3}}' ),
	) );

	// join matrix (join-test-matrix.md) — the POST-ARM rows (height / role /
	// absorb: src:same, src:ref, src:site, srcTermIn limit). Name rows resolve
	// on the staff singles (staff_join builder), NOT here. J23/J24 stay in the
	// pure harness (no per-field blanking on a page). J20 (reveal) is visible
	// by opening any join block below in the editor.
	$sections[] = bws_fixture_gb_section( 'Join - separator / zero', array(
		bws_fixture_gb_row( 'J4', '{{join key:height_in_zero|2-key:role}}' ),
	) );

	// Fixed-text read on a join slot (FW-141 02) — join-test-matrix.md §Fixed-text
	// slots, fold-test-matrix.md §F24.
	$sections[] = bws_fixture_gb_section( 'Join - fixed-text slots (FW-141 02)', array(
		bws_fixture_gb_row( 'J29 (expect Varsity)', '{{join A:fixed(Varsity)}}' ),
		bws_fixture_gb_row( 'J30 (expect Jane, Team)', '{{join A:key(name_first)|B:fixed(Team)}}' ),
		bws_fixture_gb_row( 'J31 (expect Team - empty field slot drops)', '{{join A:fixed(Team)|B:key(nonexistent_field)}}' ),
		bws_fixture_gb_row( 'J32 (expect Varsity, Inc: The Best|Team)', '{{join A:fixed(Varsity, Inc\: The Best\|Team)}}' ),
		bws_fixture_gb_row( 'J33 (expect empty - unresolvable chain refuses before the fixed text is reached)', '{{join A:src(refs,missing_rel);fixed(Team)}}' ),
		bws_fixture_gb_row( 'J34 (expect Team, Team - once per resolved source)', '{{join A:src(refs,related_staff);fixed(Team)}}' ),
		bws_fixture_gb_row( 'J35 (expect Team, Jane - step limit[1] bounds the fixed slot)', '{{join A:src(refs,related_staff,limit[1]);fixed(Team)|B:key(name_first)}}' ),
		bws_fixture_gb_row( 'J36 (expect NONE - no source, so the tag fallback fires)', '{{join A:src(refs,missing_rel);fixed(Team)|fallback:NONE}}' ),
		bws_fixture_gb_row( 'J37 (expect Other - the sourceless fixed slot drops)', '{{join A:src(refs,missing_rel);fixed(Team)|B:fixed(Other)}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Join - unit suffix (height)', array(
		bws_fixture_gb_row( 'J11', '{{join mode:template|format:%1\'%2"|key:height_ft|2-key:height_in}}' ),
		bws_fixture_gb_row( 'J11b', '{{join mode:template|format:%1′%2″|key:height_ft|2-key:height_in}}' ),
		bws_fixture_gb_row( 'J12', '{{join mode:template|format:%1\'%2"|key:height_ft|2-key:height_in_blank}}' ),
		bws_fixture_gb_row( 'J13', '{{join mode:template|format:%1\'%2"|key:name_generation|2-key:height_in_blank|fallback_text:—}}' ),
		bws_fixture_gb_row( 'J14', '{{join mode:template|format:%1\'%2"|key:height_ft|2-key:height_in_zero}}' ),
	) );

	// J11c/J11d — NEGATIVE control for the wptexturize surface. Same two formats
	// as J11/J11b but inside a query-loop item, to pin that being loop-generated
	// does NOT exempt a row from wptexturize: do_blocks runs on the_content at
	// priority 9 and wptexturize at 10, so rows are already inline in the string
	// when texturize sweeps it. EXPECT J11c === J11 (both `5’11”`) — an inequality
	// here means the ordering assumption broke. The real exempt path is a GP
	// Element (no the_content at all), which a page fixture cannot reach; see the
	// matrix note. Loop is over this page itself so the height meta is in row
	// scope and placement is the only variable vs J11.
	$sections[] = bws_fixture_gb_section( 'Join - unit suffix in a query loop (texturize control)', array(
		bws_fixture_gb_query_loop(
			array(
				'post_type'      => 'page',
				'post_name__in'  => array( 'matrix-post-meta' ),
				'posts_per_page' => 1,
			),
			'J11c: {{join mode:template|format:%1\'%2"|key:height_ft|2-key:height_in}}',
			'j11c-loop-straight'
		),
		bws_fixture_gb_query_loop(
			array(
				'post_type'      => 'page',
				'post_name__in'  => array( 'matrix-post-meta' ),
				'posts_per_page' => 1,
			),
			'J11d: {{join mode:template|format:%1′%2″|key:height_ft|2-key:height_in}}',
			'j11d-loop-prime'
		),
	) );

	// ~…~ unit groups (Step 0, 1.15.0) — group + separator shed vs unwrap vs
	// literal tilde. Wire round-trip surface: ~ rides the GB tag string raw.
	$sections[] = bws_fixture_gb_section( 'Join - unit groups (~…~)', array(
		bws_fixture_gb_row( 'J25', '{{join mode:template|format:%1 ~(%2)~|key:name_first|2-key:role}}' ),
		bws_fixture_gb_row( 'J26', '{{join mode:template|format:%1′ / ~%2 in~|key:height_ft|2-key:height_in_blank}}' ),
		bws_fixture_gb_row( 'J27', '{{join mode:template|format:~%1 ft~ / ~%2 in~|key:name_generation|2-key:height_in_blank|fallback_text:—}}' ),
		bws_fixture_gb_row( 'J28', '{{join mode:template|format:%1 ~~ %2|key:height_ft|2-key:height_in}}' ),
		bws_fixture_gb_row( 'J28b', '{{join mode:template|format:~%1 in~ ~~ ~%2 cm~|key:height_ft|2-key:height_in}}' ),
		bws_fixture_gb_row( 'J28c', '{{join mode:template|format:~%1 ft~ ~~ ~%2 in~|key:height_ft|2-key:height_in_blank}}' ),
	) );

	// datetime matrix (datetime-test-matrix.md) — D0/D1/D2 baseline rows, D3
	// (#25) + D4 src:ref (#30) new-behavior rows, D5 sources. Term-hop D4 rows
	// live on the term pages (matrix_term_hop); D5.5 loop-item is
	// render-tag-only (stated exception in the matrix).
	$sections[] = bws_fixture_gb_section( 'Datetime D0 - single basics', array(
		bws_fixture_gb_row( 'D0.1', '{{datetime_single key:event_start_date}}' ),
		bws_fixture_gb_row( 'D0.2', '{{datetime_single key:event_datetime}}' ),
		bws_fixture_gb_row( 'D0.3', '{{datetime_single key:event_datetime|format:Y-m-d}}' ),
		bws_fixture_gb_row( 'D0.4', '{{datetime_single key:event_thisyear}}' ),
		bws_fixture_gb_row( 'D0.5', '{{datetime_single key:event_thisyear|showCurrentYear}}' ),
		bws_fixture_gb_row( 'D0.6', '{{datetime_single key:event_midnight}}' ),
		bws_fixture_gb_row( 'D0.7', '{{datetime_single key:event_midnight|showMidnight}}' ),
		bws_fixture_gb_row( 'D0.8', '{{datetime_single key:event_start_date|timeKey:event_time}}' ),
		bws_fixture_gb_row( 'D0.9', '{{datetime_single key:event_start_date|timeKey:event_time|timeSep: @ }}' ),
		bws_fixture_gb_row( 'D0.10', '{{datetime_single key:plain_meta_date}}' ),
		bws_fixture_gb_row( 'D0.11', '{{datetime_single key:event_date_dmy}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Datetime D1 - as: narrowing', array(
		bws_fixture_gb_row( 'D1.1', '{{datetime_single key:event_datetime|as:date}}' ),
		bws_fixture_gb_row( 'D1.2', '{{datetime_single key:event_datetime|as:time}}' ),
		bws_fixture_gb_row( 'D1.3', '{{datetime_single key:event_time|as:time}}' ),
		bws_fixture_gb_row( 'D1.4', '{{datetime_range startKey:event_datetime|as:time}}' ),
		bws_fixture_gb_row( 'D1.5', '{{datetime_range startKey:event_datetime|as:time|format:H:i}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Datetime D2 - range basics', array(
		bws_fixture_gb_row( 'D2.1', '{{datetime_range startKey:event_start_date|endKey:event_end_date}}' ),
		bws_fixture_gb_row( 'D2.2', '{{datetime_range startKey:event_start_date|endKey:event_end_date|rangeSep: to }}' ),
		bws_fixture_gb_row( 'D2.3', '{{datetime_range startKey:event_datetime|endKey:event_end_datetime}}' ),
		bws_fixture_gb_row( 'D2.4', '{{datetime_range startKey:event_midnight|endKey:event_end_datetime}}' ),
		bws_fixture_gb_row( 'D2.5', '{{datetime_range startKey:event_datetime|endKey:event_end_datetime|as:time}}' ),
		bws_fixture_gb_row( 'D2.6', '{{datetime_range startKey:event_time|endKey:event_end_time|as:time}}' ),
		bws_fixture_gb_row( 'D2.7 expect "August 12, 2030, 9:00 AM to 5:00 PM"', '{{datetime_range startKey:event_datetime|endKey:event_end_datetime|rangeSep: to }}' ),
		bws_fixture_gb_row( 'D2.8 expect "9:00 to 11:30 am"', '{{datetime_range startKey:event_time|endKey:event_end_time|as:time|rangeSep: to }}' ),
		bws_fixture_gb_row( 'D2.9 expect "August 12, 2030 @ 9:00 AM-5:00 PM"', '{{datetime_range startKey:event_datetime|endKey:event_end_datetime|timeSep: @ }}' ),
		bws_fixture_gb_row( 'D2.10 expect "August 12, 2030 @ 9:00 AM-5:00 PM" (custom Format, separator still applies)', '{{datetime_range startKey:event_datetime|endKey:event_end_datetime|timeSep: @ |format:F j, Y g:i A}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Datetime D3 - #25 two-ended as:time custom format', array(
		bws_fixture_gb_row( 'D3.1', '{{datetime_range startKey:event_datetime|endKey:event_end_datetime|as:time|format:H:i}}' ),
		bws_fixture_gb_row( 'D3.2', '{{datetime_range startKey:event_datetime|endKey:event_end_datetime|as:time|format:g:i}}' ),
		bws_fixture_gb_row( 'D3.3', '{{datetime_range startKey:event_time|endKey:event_end_time|as:time|format:g:i A}}' ),
		bws_fixture_gb_row( 'D3.4', '{{datetime_range startKey:event_midnight|endKey:event_end_datetime|as:time|format:H:i}}' ),
	) );

	// #125 / #126. Labels state the EXPECTED output: every row here rendered
	// something different before the fix, so an id alone would not show which.
	$sections[] = bws_fixture_gb_section( 'Datetime D8 - all-day range + consolidation (#125/#126)', array(
		bws_fixture_gb_row( 'D8.1 expect "August 12, 2030" (no stray 11:59 PM)', '{{datetime_range startKey:event_midnight|endKey:event_allday_end}}' ),
		bws_fixture_gb_row( 'D8.2 expect "August 12-August 14, 2030" (multi-day, both ends bare)', '{{datetime_range startKey:event_midnight|endKey:event_allday_end_multi}}' ),
		bws_fixture_gb_empty_row( 'D8.3 expect EMPTY (as:time on an all-day span has no time to show)', '{{datetime_range startKey:event_midnight|endKey:event_allday_end|as:time}}' ),
		bws_fixture_gb_row( 'D8.4 expect "12:00 AM-11:59 PM" (showMidnight opts back in to both ends)', '{{datetime_range startKey:event_midnight|endKey:event_allday_end|as:time|showMidnight}}' ),
		bws_fixture_gb_row( 'D8.5 expect "9:00-11:30 am" consolidated EVEN WITH showMidnight on (#125)', '{{datetime_range startKey:event_time|endKey:event_end_time|as:time|showMidnight}}' ),
		bws_fixture_gb_row( 'D8.6 expect "9:00 AM-5:00 PM" (cross-meridiem stays full under showMidnight)', '{{datetime_range startKey:event_datetime|endKey:event_end_datetime|as:time|showMidnight}}' ),
		bws_fixture_gb_row( 'D8.7 expect "09:00-11:30" (24-hour format gate still blocks consolidation)', '{{datetime_range startKey:event_time|endKey:event_end_time|as:time|format:H:i|showMidnight}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Datetime D4 - src:ref list mode (#30)', array(
		bws_fixture_gb_row( 'D4.6', '{{datetime_single src:ref|ref:related_staff|key:event_datetime|limit:5}}' ),
		bws_fixture_gb_row( 'D4.7', '{{datetime_range src:ref|ref:related_staff|startKey:event_datetime|endKey:event_end_datetime|limit:3|sep:; }}' ),
		bws_fixture_gb_row( 'D4.8', '{{datetime_single src:ref|ref:related_staff|key:event_datetime|limit:5|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'D4.8b (expect EACH whole range in its own link to its own staff post, the ; separator outside both anchors)', '{{datetime_range src:ref|ref:related_staff|startKey:event_datetime|endKey:event_end_datetime|limit:3|sep:; |linkTo:permalink}}' ),
		bws_fixture_gb_row( 'D4.9', '{{datetime_single src:ref|ref:related_staff|key:event_datetime|linkTo:permalink}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Datetime D5 - sources + fallback', array(
		bws_fixture_gb_row( 'D5.1', '{{datetime_single src:site|key:organization_founded}}' ),
		bws_fixture_gb_row( 'D5.2', '{{datetime_single src:site|key:organization_founded|format:F j, Y}}' ),
		bws_fixture_gb_row( 'D5.3', '{{datetime_single src:site|key:org_party_datetime}}' ),
		bws_fixture_gb_row( 'D5.4', '{{datetime_single src:ref|ref:related_staff|key:event_datetime}}' ),
		bws_fixture_gb_row( 'D5.6', '{{datetime_single key:missing_dt_field|fallback:Date TBA}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Join - per-slot src / use / site / list (absorb)', array(
		bws_fixture_gb_row( 'J15', '{{join use:title|2-use:key|2-key:role|valueSep: / }}' ),
		bws_fixture_gb_row( 'J16', '{{join key:main_line|2-src:same|2-key:booking_line}}' ),
		bws_fixture_gb_row( 'J16b', '{{join src:ref|ref:related_staff|use:key|key:main_line|2-src:same|2-key:contact_email}}' ),
		bws_fixture_gb_row( 'J17', '{{join key:name_first|2-src:ref|2-ref:related_staff|2-use:title}}' ),
		bws_fixture_gb_row( 'J18', '{{join key:name_first|2-src:site|2-key:organization_email}}' ),
		bws_fixture_gb_row( 'J19', '{{join srcTermIn:department|use:title|limit:2}}' ),
	) );

	// --- Folded slot wire + src chain (FW-56/57, 1.17.0) ---------------------
	// Rows: tools/test/fold-test-matrix.md. PLACEMENT: this cluster sits between
	// the Join group and the Table group deliberately. The fold is a WIRE-FORM
	// axis, not a tag family, so Catalog order has no slot of its own for it —
	// but its containers are join and try_ (both multislot) and {{table}} arrives
	// folded, so "multislot wire" reads correctly exactly here.
	//
	// Every F1/F2 row is a PAIR: the legacy spelling then the folded one, adjacent
	// on the page, because the assertion is that they render IDENTICALLY. An
	// eyeball comparison is the whole point, so do NOT split the pairs.
	$sections[] = bws_fixture_gb_section( 'Fold F1 - join folded == legacy (pairs must match)', array(
		bws_fixture_gb_row( 'F1.1 legacy (-> Jane)', '{{join key:name_first|2-key:name_last}}' ),
		bws_fixture_gb_row( 'F1.1 folded (-> Jane, same as above)', '{{join A:key(name_first)|B:key(name_last)}}' ),
		bws_fixture_gb_row( 'F1.2 legacy (-> Matrix: Post Meta / Captain)', '{{join use:title|2-use:key|2-key:role|valueSep: / }}' ),
		bws_fixture_gb_row( 'F1.2 folded (-> same)', '{{join A:use(title)|B:use(key);key(role)|valueSep: / }}' ),
		bws_fixture_gb_row( 'F1.3 legacy (-> (987) 654-3210, 987.654.3210)', '{{join key:main_line|2-src:same|2-key:booking_line}}' ),
		bws_fixture_gb_row( 'F1.3 folded (-> same)', '{{join A:key(main_line)|B:src(same);key(booking_line)}}' ),
		bws_fixture_gb_row( 'F1.4 legacy (-> (555) 200-3000, jane@example.test; slot 2 CARRIES OVER the ref hop)', '{{join src:ref|ref:related_staff|use:key|key:main_line|2-src:same|2-key:contact_email}}' ),
		bws_fixture_gb_row( 'F1.4 folded, as MIGRATION writes it - limit[1] states what the flat spelling implied (-> same)', '{{join A:src(refs,related_staff,limit[1]);use(key);key(main_line)|B:src(refs,related_staff,limit[1]);key(contact_email)}}' ),
		bws_fixture_gb_row( 'F1.5 legacy (-> Jane, Jane Partner)', '{{join key:name_first|2-src:ref|2-ref:related_staff|2-use:title}}' ),
		bws_fixture_gb_row( 'F1.5 folded, as MIGRATION writes it (-> same; drop the limit[1] and it reads Jane, Jane Partner, Tom Associate)', '{{join A:key(name_first)|B:src(refs,related_staff,limit[1]);use(title)}}' ),
		bws_fixture_gb_row( 'F1.6 legacy (-> Jane, info@example.test)', '{{join key:name_first|2-src:site|2-key:organization_email}}' ),
		bws_fixture_gb_row( 'F1.6 folded (-> same)', '{{join A:key(name_first)|B:src(site);key(organization_email)}}' ),
		bws_fixture_gb_row( 'F1.7 legacy (-> Sales, Support)', '{{join srcTermIn:department|use:title|limit:2}}' ),
		bws_fixture_gb_row( 'F1.7 folded (-> same; the term hop WORKS in a slot - contrast F9.1)', '{{join A:src(terms,department);use(title);limit(2)}}' ),
		bws_fixture_gb_row( 'F1.10 folded (-> em dash: both slots empty on this page, fallback fires)', '{{join A:key(name_generation)|B:key(name_credential)|fallback:—}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Fold F2 - mixed-era wire (era is per SLOT, not per tag)', array(
		bws_fixture_gb_row( 'F2.1 folded slot 1 + legacy slot 2 carrying over from it (-> (987) 654-3210, 987.654.3210)', '{{join A:key(main_line)|2-src:same|2-key:booking_line}}' ),
		bws_fixture_gb_row( 'F2.2 legacy slot 1 + folded slot 2 carrying over from it (-> same)', '{{join key:main_line|B:src(same);key(booking_line)}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Fold F3-F5 - try_ slots, all three read shapes', array(
		bws_fixture_gb_row( 'F3.1 enum+picker: slot 1 empty, slot 2 wins (-> Captain)', '{{try_text A:key(missing_field)|B:key(role)}}' ),
		bws_fixture_gb_row( 'F3.2 slot 1 resolves, slot 2 never runs (-> Captain)', '{{try_text A:key(role)|B:key(name_first)}}' ),
		bws_fixture_gb_row( 'F3.4 slot 2 hops a relationship (-> Jane Partner)', '{{try_text A:key(missing_field)|B:src(refs,related_staff);use(title)}}' ),
		bws_fixture_gb_row( 'F3.6 legacy twin of F3.1 (-> Captain)', '{{try_text key:missing_field|2-use:key|2-key:role}}' ),
		bws_fixture_gb_row( 'F4.2 picker-alone shape: unused_line is EMPTY so slot 1 is a real skip (-> (987) 654-3210)', '{{try_phone A:key(unused_line)|B:key(main_line)}}' ),
		bws_fixture_gb_row( 'F4.4 legacy twin of F4.2 (-> same; try_phone flat wire never had a use, FW-141 05)', '{{try_phone key:unused_line|2-key:main_line}}' ),
		bws_fixture_gb_row( 'F4.4b what the converter and editor mount write for F4.4 (-> (987) 654-3210)', '{{try_phone A:key(unused_line)|B:src(same);key(main_line)}}' ),
		bws_fixture_gb_empty_row( 'F4.5 EMPTY AND CORRECT: key is a SLOT axis on try_phone, so a tag-level key configures nothing', '{{try_phone A:src(refs,related_staff)|B:src(current)|key:main_line}}' ),
		bws_fixture_gb_row( 'F5.1 no-read shape: an EMPTY slot 1 value is the default attempt (-> Matrix: Post Meta)', '{{try_title 1:|B:src(site)}}' ),
		bws_fixture_gb_row( 'F5.2 same, via an explicit src(current) - the 5f bug was this rendering NOTHING', '{{try_title A:src(current)|B:src(site)}}' ),
		bws_fixture_gb_row( 'F5.3 (-> https://testbed.test/staff/jane-partner/)', '{{try_permalink A:src(refs,related_staff)|B:src(site)}}' ),
		bws_fixture_gb_row( 'F5.5 slot 1 genuinely wins - the staff list, not the page\'s own date (-> May 1, 2030 10:00 AM, June 1, 2030 11:00 AM)', '{{try_datetime_single A:src(refs,related_staff)|B:src(current)|key:event_datetime}}' ),
		bws_fixture_gb_row( 'F5.6 legacy twin of F5.4 - slot 1 hop misses, slot 2 reads current (-> August 12, 2030 9:00 AM)', '{{try_datetime_single src:ref|ref:missing_rel|2-src:current|key:event_datetime}}' ),
		bws_fixture_gb_row( 'F5.8 try_datetime twin of F5.4 - slot 1 hop misses, slot 2 reads current (-> August 12, 2030 9:00 AM)', '{{try_datetime A:src(refs,missing_rel);key(event_datetime)|B:src(current)}}' ),
		bws_fixture_gb_row( 'F5.9 try_datetime twin of F5.5 - slot 1 wins with the staff list, not the current post (-> May 1, 2030 10:00 AM, June 1, 2030 11:00 AM)', '{{try_datetime A:src(refs,related_staff);key(event_datetime)|B:src(current)}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Fold F6-F7 - carry-over vs RESET, and slot-level limit', array(
		bws_fixture_gb_row( 'F6.1 absent chain at slot 2 = RESET to the page, NOT a carry-over (-> (987) 654-3210)', '{{try_text A:src(refs,related_staff);key(missing)|B:key(main_line)}}' ),
		bws_fixture_gb_row( 'F6.2 explicit src(same) carries over jane (-> (555) 200-3000)', '{{try_text A:src(refs,related_staff);key(missing)|B:src(same);key(main_line)}}' ),
		bws_fixture_gb_row( 'F6.3 slot 2 RESETS to the page, which has no contact_email, so it drops (-> (555) 200-3000, (555) 200-4000)', '{{join A:src(refs,related_staff);use(key);key(main_line)|B:key(contact_email)}}' ),
		bws_fixture_gb_row( 'F6.4 slot 1 chain-spelled = UNBOUNDED, slot 2 carries over both axes and keeps the flat 1 (-> Jane Partner, Tom Associate, Jane Partner)', '{{join A:src(refs,related_staff);use(title)|B:src(same);use(same)}}' ),
		// F7a - a slot's own spelling decides its own limit (#60). The refs half; the
		// terms half lives on the term-hop pages, where the fixture has real terms.
		bws_fixture_gb_row( 'F7a.4 a refs-spelled slot returns EVERY target - no limit anywhere (-> (555) 200-3000, (555) 200-4000)', '{{join A:src(refs,related_staff);use(key);key(main_line)}}' ),
		bws_fixture_gb_row( 'F7a.4b the legacy spelling still bounds at 1 - the row that makes F7a.4 non-vacuous (-> (555) 200-3000)', '{{join src:ref|ref:related_staff|use:key|key:main_line}}' ),
		bws_fixture_gb_row( 'F7a.12 legacy: no fanning step, so slot A keeps limit:4 as its own on update (-> Captain)', '{{try_text key:role|limit:4}}' ),
		bws_fixture_gb_row( 'F7b.3 MIGRATED twin - the slot does not fan, so it states the 4 render read as its bound (#197) (-> same)', '{{try_text A:limit(4);key(role)}}' ),
		bws_fixture_gb_row( 'F7b.4b legacy-era fold: slot 2 carries slot 1 unlimited default, beside a tag-level 1 (-> Sales)', '{{try_text A:src(terms,department);use(title)|B:key(role)|limit:1}}' ),
		bws_fixture_gb_row( 'F7b.4c MIGRATED twin - slot 2 states the 0 it carried (#197) (-> same)', '{{try_text A:src(terms,department,limit[1]);use(title)|B:limit(0);key(role)}}' ),
		bws_fixture_gb_row( 'F7a.13 join legacy: join owns limit PER SLOT, so slot 1 bare key IS its own (-> (987) 654-3210, 987.654.3210)', '{{join key:main_line|limit:4|2-key:booking_line}}' ),
		bws_fixture_gb_row( 'F7a.13b MIGRATED twin - it stays a slot-level token (-> same)', '{{join A:limit(4);key(main_line)|B:key(booking_line)}}' ),
		// F7b (#61) - the refs half of the carrying-slot pair. Both sides render
		// `Jane Partner` because the try_ refs arm is first-only, so the carried bound
		// is invisible here until FW-63; the row exists to show the pair does not MOVE.
		bws_fixture_gb_row( 'F7b.6 legacy: slot 1 fans on refs and misses, slot 2 carries over the source (-> Jane Partner)', '{{try_text src:ref|ref:related_staff|use:key|key:no_such|2-src:same|2-use:title|limit:2}}' ),
		bws_fixture_gb_row( 'F7b.6b MIGRATED twin - the tag-level key is gone and slot 2 carries the bound with the source (-> same)', '{{try_text A:src(refs,related_staff,limit[2]);key(no_such)|B:src(same);use(title)}}' ),
		// The PAIRS CROSS here, and these four rows are the cheapest way to see it:
		// legacy absence means CARRY-OVER (it materializes to src(same) through the
		// mapper), folded absence means RESET. So folded `2:key(x)` twins legacy
		// `2-src:current|2-key:x`, and folded `2:src(same);key(x)` twins legacy
		// `2-key:x`. jane carries no `role`, so the two readings differ VISIBLY:
		// reset reads the page (Captain), carry-over reads jane (nothing).
		bws_fixture_gb_row( 'F7.1 folded, slot-level limit(2), slot 2 RESETS to the page (-> Jane Partner, Tom Associate, Captain)', '{{join A:src(refs,related_staff);use(title);limit(2)|B:key(role)}}' ),
		bws_fixture_gb_row( 'F7.1 legacy twin - needs an EXPLICIT 2-src:current to mean reset (-> same)', '{{join src:ref|ref:related_staff|use:title|limit:2|2-src:current|2-key:role}}' ),
		bws_fixture_gb_row( 'F7.2 legacy absence = CARRY OVER jane, who has no role -> slot 2 drops (-> Jane Partner, Tom Associate)', '{{join src:ref|ref:related_staff|use:title|limit:2|2-key:role}}' ),
		bws_fixture_gb_row( 'F7.2 folded twin - src(same) is how the fold spells that carry-over (-> same)', '{{join A:src(refs,related_staff);use(title);limit(2)|B:src(same);key(role)}}' ),
	) );

	// F7c (#62) - the tag-level Result Limit CONTROL is unregistered on every
	// chain-authoring base tag, and the VALUE is still read. Removing an option never
	// removes its value: GB seeds state from the parsed tag string, not the registry.
	// F7c.2 is the non-vacuous partner - unset still bounds at 1 on flat wire, so a row
	// printing two terms is the stored limit being honored rather than a default fan-out.
	$sections[] = bws_fixture_gb_section( 'Fold F7c - stored limit renders with NO control (#62)', array(
		bws_fixture_gb_row( 'F7c.1 text, stored limit:2 (-> Sales, Support)', '{{text srcTermIn:department|use:title|limit:2}}' ),
		bws_fixture_gb_row( 'F7c.2 text, limit UNSET - still 1 on flat wire, which makes F7c.1 mean something (-> Sales)', '{{text srcTermIn:department|use:title}}' ),
		bws_fixture_gb_row( 'F7c.3 text, stored limit:0 is still UNLIMITED (-> Sales, Support)', '{{text srcTermIn:department|use:title|limit:0}}' ),
		bws_fixture_gb_row( 'F7c.4 title, stored limit:2 (-> Sales, Support)', '{{title srcTermIn:department|limit:2}}' ),
		bws_fixture_gb_row( 'F7c.5 email, stored limit:2 (-> jane@example.test, tom@example.test)', '{{email src:ref|ref:related_staff|key:contact_email|limit:2|noLink}}' ),
		bws_fixture_gb_row( 'F7c.6 phone, stored limit:2 (-> (555) 200-3000, (555) 200-4000)', '{{phone src:ref|ref:related_staff|key:main_line|limit:2|noLink}}' ),
		bws_fixture_gb_row( 'F7c.7 datetime_single, stored limit:2 (-> May 1, 2030, June 1, 2030)', '{{datetime_single src:ref|ref:related_staff|key:event_datetime|limit:2|as:date}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Fold F8 - src CHAIN on base tags (5h compiler)', array(
		bws_fixture_gb_row( 'F8.2 legacy (-> (555) 200-3000)', '{{phone src:ref|ref:related_staff|key:main_line}}' ),
		bws_fixture_gb_row( 'F8.2 chain (-> same)', '{{phone src:refs,related_staff|key:main_line}}' ),
		bws_fixture_gb_row( 'F8.3 legacy (-> Jane Partner)', '{{text src:ref|ref:related_staff|use:title}}' ),
		bws_fixture_gb_row( 'F8.3 chain (-> same)', '{{text src:refs,related_staff|use:title}}' ),
		bws_fixture_gb_row( 'F8.4 chain, no hop limit (-> BOTH numbers)', '{{phone src:refs,related_staff|key:main_line|limit:0}}' ),
		bws_fixture_gb_row( 'F8.5 PER-HOP limit(1) bounds the fan-out (-> ONE number, despite limit:0)', '{{phone src:refs,related_staff,limit(1)|key:main_line|limit:0}}' ),
		bws_fixture_gb_row( 'F8.6 per-hop limit(2) (-> both numbers again)', '{{phone src:refs,related_staff,limit(2)|key:main_line|limit:0}}' ),
		bws_fixture_gb_row( 'F8.7 TWO relationship steps - the spec headline case, data two relationships away (-> Jane Partner, who is the only reports_to target; Jane herself has none, so that branch drops)', '{{text src:refs,related_staff;refs,reports_to|use:title}}' ),
		bws_fixture_gb_empty_row( 'F8.8 F8.7 with step 1 bounded to Jane, who reports to nobody (-> EMPTY: the step limit bounds step 1 and the chain short-circuits)', '{{text src:refs,related_staff,limit(1);refs,reports_to|use:title}}' ),
		bws_fixture_gb_row( 'F8.9 F8.7 reading a FIELD off the second-degree post, not its title (-> (555) 200-3000, Jane\'s line)', '{{text src:refs,related_staff;refs,reports_to|use:key|key:main_line}}' ),
		bws_fixture_gb_row( 'F8.10 a LATER step\'s limit is PER-INPUT (#72): one term from EACH ref\'d staff (-> All Users, All Users; whole-output rendered one)', '{{text src:refs,related_staff;terms,access_tier,limit(1)|use:title}}' ),
		// F8b (#74) - an ARGLESS step on a base tag reads EMPTY, not the ambient entity.
		// Through 1.16.x the compiler DROPPED it, leaving a chain with no steps, and a
		// chain with no steps resolves the ambient entity - so these returned THIS page's
		// own main_line from a tag naming a relationship. Empty rows: GB hides a block
		// whose tag renders nothing, taking a single-block row's label with it.
		bws_fixture_gb_empty_row( 'F8b.1 argless src:ref reads EMPTY, not this page\'s own main_line', '{{text src:ref|use:key|key:main_line}}' ),
		bws_fixture_gb_empty_row( 'F8b.2 same in chain spelling - argless refs step, EMPTY', '{{text src:refs|use:key|key:main_line}}' ),
		bws_fixture_gb_row( 'F8b.3 NEGATIVE CONTROL - a step WITH its argument is untouched (-> (555) 200-3000)', '{{text src:ref|ref:related_staff|use:key|key:main_line}}' ),
		bws_fixture_gb_empty_row( 'F11.1 unknown hop slug SHORT-CIRCUITS (-> empty, and that is correct)', '{{phone src:refs,related_staff;bogus,x|key:main_line}}' ),
		bws_fixture_gb_empty_row( 'F11.2 a ROOT slug at a HOP position (-> empty)', '{{phone src:refs,related_staff;site|key:main_line}}' ),
	) );

	// F11a/F11b (#112) - a source that is PRESENT BUT UNUSABLE renders nothing.
	//
	// EVERY ROW HERE NAMES A KEY THIS PAGE ACTUALLY CARRIES, and that is the point.
	// Until 1.17.0 these shapes rendered a real value read off the ambient entity, so a
	// row keyed on a real field could not tell a refusal from a leak; the rows that
	// predate the fix (F14.18-22) all name `bio`, which is on no fixture. The pre-fix
	// answer is in each label - if one comes back, the refusal regressed.
	//
	// {{email}}/{{phone}} are deliberately absent: they read through the engine seam
	// (F11.1/.2 above), which refused these already, so they cannot show a regression.
	$sections[] = bws_fixture_gb_section( 'Fold F11a - a present-but-unusable source renders nothing (#75/#76/#109)', array(
		bws_fixture_gb_empty_row( 'F11a.1 unregistered token - a source the wire NAMES, not an absent one (-> EMPTY; was the page title, Matrix: Post Meta)', '{{title src:currnet}}' ),
		bws_fixture_gb_empty_row( 'F11a.2 same token, a field read (-> EMPTY; was Captain, this page\'s own role)', '{{text src:currnet|use:key|key:role}}' ),
		bws_fixture_gb_empty_row( 'F11a.3 a REGISTERED source whose resolve is inert - the standing pre-migration state of every tag the related_post entry repairs (-> EMPTY; was Captain)', '{{text src:related_post|use:key|key:role}}' ),
		bws_fixture_gb_empty_row( 'F11a.4 a registered source, correctly written, resolving nothing on THIS page - the measured real-wire shape (-> EMPTY; was Captain)', '{{text src:fixture_scoped|use:key|key:role}}' ),
		bws_fixture_gb_empty_row( 'F11a.4b the image arm, which is one of the seven and reads on its own seam (-> EMPTY; was this page\'s feature_image)', '{{image src:currnet|use:key|key:feature_image}}' ),
		bws_fixture_gb_empty_row( 'F11a.6 the unknown-STEP door, disjoint from the rows above by POSITION (-> EMPTY; was Jane Partner, the chain prefix collapsed to its first result)', '{{title src:refs,related_staff;bogus,x}}' ),
		// THE CONTROL. Absence is not refusal: a bare tag still reads the ambient entity,
		// which is what a source being unset SPELLS. If this row goes empty the refusal
		// over-reached and every bare tag on every site is blank.
		bws_fixture_gb_row( 'F11a.7 CONTROL - an ABSENT source still means the ambient entity (-> Captain)', '{{text use:key|key:role}}' ),
		// The unregistered-ROOT door on the engine-seam families. The unknown-STEP door
		// already reached them (F11.1/.2 above), but this one does not: the token never
		// gets as far as the engine, and these two take none of the seven arms.
		bws_fixture_gb_empty_row( 'F11a.8 phone, unregistered root - the door F11.1/.2 do not reach (-> EMPTY; was this page\'s own main_line)', '{{phone src:currnet|key:main_line}}' ),
		bws_fixture_gb_empty_row( 'F11a.9 email, same door - its own row because the two families wrap a value differently (-> EMPTY)', '{{email src:currnet|key:contact_email}}' ),
		bws_fixture_gb_row( 'F11a.10 CONTROL for F11a.8/.9 on this seam (-> the page number, tel:-wrapped)', '{{phone key:main_line}}' ),
	) );

	// F11c - the root door IN A QUERY LOOP. F11c.2/.3 catch the source factory resolving an
	// unregistered or inert `src` token to the loop item (they print the item's own number).
	// They do not catch the text arm's guard: the cores read nothing on a falsy id inside a
	// loop too, so they render empty with or without it (fold-test-matrix.md §F11c, both
	// measured). F11a pins the unknown-STEP door, which IS observable.
	//
	// Loop over `staff`, so each item's ambient entity carries values of its own.
	$sections[] = bws_fixture_gb_section( 'Fold F11c - the root door in a QUERY LOOP', array(
		bws_fixture_gb_query_loop(
			array( 'post_type' => 'staff', 'posts_per_page' => 2, 'orderby' => 'title', 'order' => 'ASC' ),
			'F11c.1 CONTROL - a bare tag in a loop reads the loop ITEM, and must go on doing so (-> each item\'s own number): {{text use:key|key:main_line}}',
			'f11c1-loop-control'
		),
		// Split-label form, inside the loop: an empty tag takes its whole block down, so
		// a one-block loop item would read as missing fixture rather than as the asserted
		// empty. Two rows print, each a label with nothing after it.
		bws_fixture_gb_query_loop_blocks(
			array( 'post_type' => 'staff', 'posts_per_page' => 2, 'orderby' => 'title', 'order' => 'ASC' ),
			bws_fixture_gb_empty_row(
				'F11c.2 unregistered token inside a query loop (-> EMPTY, never this item\'s own number)',
				'{{text src:currnet|use:key|key:main_line}}'
			),
			'f11c2-loop-unregistered'
		),
		bws_fixture_gb_query_loop_blocks(
			array( 'post_type' => 'staff', 'posts_per_page' => 2, 'orderby' => 'title', 'order' => 'ASC' ),
			bws_fixture_gb_empty_row(
				'F11c.3 registered-but-inert token, same door (-> EMPTY)',
				'{{text src:related_post|use:key|key:main_line}}'
			),
			'f11c3-loop-inert'
		),
	) );

	// Asserted separately from F11a because "renders empty" passes whether or not the
	// fallback fired - and a refusal that suppressed the fallback would be one
	// pre-emption traded for another, which is not a fix. Three of these route past a
	// core that OWNS the family's fallback emit, so they are the rows that catch a guard
	// which returned early instead of landing on the arm's own empty path.
	// F11b.3b runs the other way and is not about a refusal at all: its fallback CANNOT
	// fire, and the assertion is that nothing prints - least of all the fallback's own
	// argument. Its id is chosen never to exist, which is what makes it VISIBLE where
	// F11b.3 (a seeded attachment id) can only be a render-tag row.
	$sections[] = bws_fixture_gb_section( 'Fold F11b - the stated fallback fires; the other two containers do not blank', array(
		bws_fixture_gb_row( 'F11b.1 text: the fallback fires, not empty (-> No source)', '{{text src:currnet|use:key|key:role|fallback:No source}}' ),
		bws_fixture_gb_row( 'F11b.2 content: its fallback lives INSIDE the core a refusal must not run (-> No source)', '{{content src:currnet|use:key|key:role|fallback:No source}}' ),
		bws_fixture_gb_empty_row( 'F11b.3b image, a fallback that CANNOT fire: expects EMPTY - a broken fallback attachment must not print its raw id (no feature_image_missing on this page, no attachment 999999)', '{{image key:feature_image_missing|fallback:999999|as:url}}' ),
		bws_fixture_gb_row( 'F11b.4 datetime: its all-empty fallback is gated on the chain FANNING, which a root-refused tag does not (-> No date)', '{{datetime_single src:currnet|key:event_datetime|fallback:No date}}' ),
		bws_fixture_gb_row( 'F11b.5 join DROPS the field from the composite (-> Jane; was Captain, Jane - the misattribution the whole fix is about)', '{{join A:src(bogus,x);key(role)|B:key(name_first)}}' ),
		bws_fixture_gb_row( 'F11b.6 try_ ADVANCES to attempt B (-> Jane; was Captain - attempt A read the ambient entity, SUCCEEDED, and stopped the chain so B never ran)', '{{try_text A:src(currnet);use(key);key(role)|B:use(key);key(name_first)}}' ),
	) );

	// F9 — the recorded DIVERGENCES. On the page deliberately: a reader who
	// eyeballs the fold rows must see that chain wire on a BASE tag is not yet a
	// supported authoring surface, and see it beside F1.7, which is the same term
	// hop working in a slot. Do not "fix" these with a guard — the fix is the
	// verb-agnostic resolver refactor (arms dispatching by terminal step KIND).
	// Was the DIVERGENCE section; the arm refactor (FW-63) turned it into
	// acceptance criteria. Every arm now asks bws_fold_src_resolution() — what the
	// chain RESOLVES TO plus whether it fans — instead of comparing src to
	// 'ref'/'site' or reading flat srcTermIn, so the two spellings take the same
	// arm. Read the PAIRS: a wrong arm renders a PLAUSIBLE value, not an empty
	// one, so a row that "looks fine" on its own is not evidence.
	// NB the chain rows carry NO limit — flat wire bounds at 1, chain wire does not
	// (bws_limit_default), which is the whole compatibility mechanism.
	$sections[] = bws_fixture_gb_section( 'Fold F9 - arm dispatch: chain wire on a BASE tag (pairs must match)', array(
		bws_fixture_gb_row( 'F9.1 legacy term hop (-> Sales, Support)', '{{text srcTermIn:department|use:title|limit:0}}' ),
		bws_fixture_gb_row( 'F9.1 chain term hop, no limit needed (-> Sales, Support; rendered the PAGE TITLE before FW-63)', '{{text src:terms,department|use:title}}' ),
		bws_fixture_gb_row( 'F9.2 legacy list mode (-> Jane Partner, Tom Associate)', '{{text src:ref|ref:related_staff|use:title|limit:0}}' ),
		bws_fixture_gb_row( 'F9.2 chain list mode, no limit needed (-> Jane Partner, Tom Associate; gave ONE before FW-63)', '{{text src:refs,related_staff|use:title}}' ),
		// F9.3's expectation is EMPTY, so it needs the split label form AND a
		// non-vacuity twin: an empty read and a dropped hop both print nothing, and
		// before FW-63 this rendered "Jane Partner" (the wrapper took the leading run
		// of ref steps and stopped, so the term hop vanished).
		bws_fixture_gb_empty_row( 'F9.3 a NON-LEADING hop now runs (-> empty; jane and tom carry no department terms). Rendered Jane Partner before FW-63', '{{text src:refs,related_staff;terms,department|use:title}}' ),
		bws_fixture_gb_row( 'F9.3b non-vacuity control for F9.3 (-> NOHOP; proves the chain resolved and found nothing)', '{{text src:refs,related_staff;terms,department|use:title|fallback:NOHOP}}' ),
		bws_fixture_gb_row( 'F9.4 site read (-> info@example.test)', '{{text src:site|key:organization_email}}' ),
		bws_fixture_gb_row( 'F9.4 site read still WINS over a hand-edited term hop - the pair is hand-edit only, and every arm has always let site win (-> info@example.test, the same value)', '{{text src:site|srcTermIn:department|key:organization_email}}' ),
		// LIVE since FW-74 — the base text arm consumes a meta_row now, so this row
		// stopped being an empty one and takes the ordinary row form.
		bws_fixture_gb_row( 'F9.5 a rows chain reads its repeater rows (-> Alice Adams, Bob Brown; rendered EMPTY before FW-74)', '{{text src:rows,team_members|use:key|key:name|limit:0}}' ),
		bws_fixture_gb_row( 'F9.5b the tag list seam applies across rows - limit slices the row list (-> Alice Adams, one of two)', '{{text src:rows,team_members|use:key|key:name|limit:1}}' ),
		// The ANALOG half of the same arm, stated because "renders empty" has two
		// causes and only one of them is right: a row is not an entity and has no
		// title, so the analog refuses rather than reading some other entity's.
		bws_fixture_gb_empty_row( 'F9.5c an ANALOG refuses on a row (-> empty; a row has no title, and a wrong entity read would print one)', '{{text src:rows,team_members|use:title|limit:0}}' ),
		// The remaining keyed families (FW-74 ticket 04). F9.5d COLLAPSES where
		// F9.5 fans - {{content}} is takes_first_usable and carries no limit/sep.
		bws_fixture_gb_row( 'F9.5d a COLLAPSING family reads the FIRST row only (-> Founding partner, not both rows; rendered EMPTY before)', '{{content src:rows,team_members|use:key|key:description}}' ),
		// Not a new refusal - a wrong-entity FIX. This printed the whole page's
		// content before the arm landed, which is why it is worth looking at.
		bws_fixture_gb_empty_row( 'F9.5e content analog refuses on a row (-> empty; printed the WHOLE PAGE CONTENT before FW-74)', '{{content src:rows,team_members}}' ),
		bws_fixture_gb_empty_row( 'F9.5e excerpt analog, same assertion (-> empty; printed the page excerpt before FW-74)', '{{content src:rows,team_members|use:excerpt}}' ),
		// email/phone base tags read rows through the kind-agnostic value resolver
		// and did so BEFORE ticket 04 - nothing pinned it, which is the gap.
		bws_fixture_gb_row( 'F9.5f the email tag on rows, needed no arm (-> alice@example.test, bob@example.test as mailto links)', '{{email src:rows,team_members|key:email}}' ),
		bws_fixture_gb_row( 'F9.5g the phone tag on rows, needed no arm (-> (617) 555-0142, (617) 555-0187 as tel links)', '{{phone src:rows,team_members|key:phone}}' ),
		// The try_ half IS what ticket 04 wired: a template with no try_row_fn fell
		// through to the post arm and rendered empty on a rows slot.
		bws_fixture_gb_row( 'F9.5h try_content on a row slot (-> Founding partner; rendered EMPTY before FW-74)', '{{try_content A:src(rows,team_members);use(key);key(description)}}' ),
		bws_fixture_gb_row( 'F9.5h try_email on a row slot (-> both addresses as mailto links; rendered EMPTY before FW-74)', '{{try_email A:src(rows,team_members);key(email)}}' ),
		bws_fixture_gb_row( 'F9.5h try_phone on a row slot, limit(1) slices (-> (617) 555-0142 alone; rendered EMPTY before FW-74)', '{{try_phone A:src(rows,team_members);key(phone);limit(1)}}' ),
		bws_fixture_gb_row( 'F9.5i a refusing row slot ADVANCES the attempt chain (-> (987) 654-3210 from slot B, the ambient page field)', '{{try_content A:src(rows,team_members);use(content)|B:use(key);key(main_line)}}' ),
		// FAMILIES WITH NO ROW ARM (FW-74 ticket 04b). Each refusal is PAIRED with its
		// bare-tag control, and the pair is the whole point: the control shows what the
		// refusing row printed before 1.21.0, so a reader can tell a refusal from a
		// coincidence. Before the unserved-kind refusal these all read the SURROUNDING
		// PAGE off the post tail's empty-fan leg.
		bws_fixture_gb_empty_row( 'F9.5j title has NO row arm and REFUSES (-> empty; printed "Matrix: Post Meta" before FW-74)', '{{title src:rows,team_members}}' ),
		bws_fixture_gb_row( 'F9.5j CONTROL, the bare tag on the same page (-> Matrix: Post Meta - what the row above used to print)', '{{title}}' ),
		bws_fixture_gb_empty_row( 'F9.5k permalink has NO row arm and REFUSES (-> empty; printed this page URL before FW-74)', '{{permalink src:rows,team_members}}' ),
		bws_fixture_gb_row( 'F9.5k CONTROL (-> https://testbed.test/matrix-post-meta/ - what the row above used to print)', '{{permalink}}' ),
		// The image family's row arm (FW-74 ticket 05). The CONTROL stays beside the read
		// for the reason it stood beside the refusal: the page carries its own image, so
		// the two URLs next to each other are what say the read is the ROW's. Three
		// formats because ACF formats a sub-field on the way out and only the array one
		// needed the raw read seam.
		bws_fixture_gb_row( 'F9.5l an image sub-field inside a row, ACF array format (-> fixture-photo-alice.png, the FIRST row photo; REFUSED before FW-74, and printed the feature_image of THIS page before that)', '{{image src:rows,team_members|use:key|key:photo|as:url}}' ),
		bws_fixture_gb_row( 'F9.5l CONTROL (-> fixture-photo.png, the image on THIS page - a row read that printed this one is the old leak)', '{{image use:key|key:feature_image|as:url}}' ),
		bws_fixture_gb_row( 'F9.5l2 same picture through the ACF id format (-> the SAME fixture-photo-alice.png URL)', '{{image src:rows,team_members|use:key|key:photo_id|as:url}}' ),
		bws_fixture_gb_row( 'F9.5l3 same picture through the ACF url format, the one the string seam could always carry (-> the SAME URL again)', '{{image src:rows,team_members|use:key|key:photo_url|as:url}}' ),
		bws_fixture_gb_empty_row( 'F9.5l4 the image analog refuses on a row (-> empty; a row has no featured image, and reading the one on the surrounding post would be a plausible wrong value)', '{{image src:rows,team_members|use:featured|as:url}}' ),
		bws_fixture_gb_row( 'F9.5l5 try_image on a row slot (-> the same fixture-photo-alice.png; rendered EMPTY before FW-74)', '{{try_image A:src(rows,team_members);use(key);key(photo)}}' ),
		// The datetime families' row arms (FW-74 ticket 06). TWO families, two refusal
		// call sites, so both halves are shown - a $serves list wrong on one of them
		// goes unpinned by the other. The CONTROL stays beside each read for the reason
		// it stood beside the refusal: the page carries its own date fields, so a row
		// read that printed one of those is the pre-1.21.0 leak wearing the arm's clothes.
		bws_fixture_gb_row( 'F9.5m a date sub-field inside a row, fanning across both rows, shown in the Y-m-d return format of its field (-> 2029-03-04, 2030-06-10; REFUSED before FW-74, and printed the 15/08/2030 below before that)', '{{datetime_single src:rows,team_members|key:contract_start}}' ),
		bws_fixture_gb_row( 'F9.5m CONTROL (-> 15/08/2030, the date field on THIS page - a row read that printed this one is the old leak)', '{{datetime_single key:event_date_dmy}}' ),
		bws_fixture_gb_row( 'F9.5m2 a step limit bounds the row fan (-> 2029-03-04 alone)', '{{datetime_single src:rows,team_members,limit(1)|key:contract_start}}' ),
		bws_fixture_gb_row( 'F9.5m3 the tag sep joins the row fan (-> 2029-03-04 / 2030-06-10)', '{{datetime_single src:rows,team_members|key:contract_start|sep: / }}' ),
		// THE ROW'S RETURN FORMAT, shown on the value that needs it. Row 1 (04/03/2030)
		// is ambiguous to a format-agnostic parse, which tries m/d/Y before d/m/Y and would
		// read the wrong month; the row's own d/m/Y return format parses it as 4 March, and
		// is also what displays. Row 2 (22/11/2030) is unambiguous either way.
		bws_fixture_gb_row( 'F9.5m4 a d/m/Y sub-field parses with its own return format on a row, and displays in it (-> 04/03/2030, 22/11/2030; row 1 means 4 March, and the old format-agnostic parse printed April 3, 2030)', '{{datetime_single src:rows,team_members|key:review_dmy}}' ),
		bws_fixture_gb_row( 'F9.5m5 try_datetime_single on a row slot, tag-level key as always (-> the same two dates as F9.5m, 2029-03-04, 2030-06-10; rendered EMPTY before FW-74)', '{{try_datetime_single A:src(rows,team_members)|key:contract_start}}' ),
		bws_fixture_gb_row( 'F9.5n datetime_range is a SEPARATE family with its own refusal site, and reads a row pair (-> 2029-03-04–2031-03-03, 2030-06-10–2032-06-09; REFUSED before FW-74)', '{{datetime_range src:rows,team_members|startKey:contract_start|endKey:contract_end}}' ),
		bws_fixture_gb_row( 'F9.5n CONTROL (-> August 1–9, 2030, the range on THIS page - what the row above printed before FW-74)', '{{datetime_range startKey:event_start_date|endKey:event_end_date}}' ),
		bws_fixture_gb_row( 'F9.5n2 try_datetime_range on a row slot (-> the same two ranges as F9.5n, 2029-03-04–2031-03-03, 2030-06-10–2032-06-09; rendered EMPTY before FW-74)', '{{try_datetime_range A:src(rows,team_members)|startKey:contract_start|endKey:contract_end}}' ),
		// The one flat-wire behaviour change, shown rather than hidden. It uses
		// access_tier, NOT department: jane and tom carry no department terms,
		// so that taxonomy makes the row empty either way and it asserts nothing.
		// Drop the limit:0 and this reads All Users on both eras - the floor holding.
		bws_fixture_gb_row( 'F9.6 flat ref+term with an EXPLICIT limit now fans across every ref-d post (-> All Users, All Users; was All Users)', '{{text src:ref|ref:related_staff|srcTermIn:access_tier|use:title|limit:0}}' ),
		bws_fixture_gb_row( 'F9.6b the compatibility FLOOR: same tag, limit unset (-> All Users, unchanged from before)', '{{text src:ref|ref:related_staff|srcTermIn:access_tier|use:title}}' ),
		// Matches on the AMBIENT page's content, not jane's: {{content}} ignores the
		// relationship step entirely (issue #58, measured identically on main). The
		// PAIR agreeing is the arm-dispatch property; it is not proof the hop works.
		bws_fixture_gb_row( "F9a.3 legacy content ref (-> jane's excerpt, HER values: Jane, Johnson - the pair must MATCH; entity correctness is CT1-CT3 on /matrix-content/)", '{{content src:ref|ref:related_staff|use:excerpt}}' ),
		bws_fixture_gb_row( 'F9a.3 chain content ref (-> same as the legacy row above)', '{{content src:refs,related_staff|use:excerpt}}' ),
	) );

	// F9b — the same arm-dispatch question, one release later, on the try_ SLOT
	// arms (#103). FW-63 converted the BASE arms and left try_'s four testing the
	// flat tokens, which is why the F7a note predicting they would clear with FW-63
	// was wrong. Read the rows in PAIRS again: the two behaviour changes are both
	// reachable only from wire that states an explicit unlimited or spells its
	// source as a chain, and the FLOOR rows beside them are what show that ordinary
	// saved wire did not move. F9b.5 is the odd one out and worth understanding:
	// nothing fans there, the PRECEDENCE between two arms changed.
	$sections[] = bws_fixture_gb_section( 'Fold F9b - arm dispatch: the try_ SLOT arms (#103)', array(
		bws_fixture_gb_row( 'F9b.1 chain-spelled ref attempt now fans (-> Jane Partner, Tom Associate; gave Jane Partner alone before #103)', '{{try_text A:src(refs,related_staff);use(title)}}' ),
		bws_fixture_gb_row( 'F9b.2 flat ref attempt with an EXPLICIT unlimited (-> Jane Partner, Tom Associate; was Jane Partner)', '{{try_text src:ref|ref:related_staff|use:title|limit:0}}' ),
		bws_fixture_gb_row( 'F9b.6 the compatibility FLOOR for both rows above: same tag, limit unset (-> Jane Partner, unchanged)', '{{try_text src:ref|ref:related_staff|use:title}}' ),
		bws_fixture_gb_row( 'F9b.3 the same change in another family, where each value self-wraps (-> both numbers; was one)', '{{try_phone src:ref|ref:related_staff|key:main_line|limit:0}}' ),
		bws_fixture_gb_row( 'F9b.4 the try_ twin of F9.6: ref+term with an explicit unlimited (-> All Users, All Users; was All Users)', '{{try_text src:ref|ref:related_staff|srcTermIn:access_tier|use:title|limit:0}}' ),
		// A PRECEDENCE change, not a fanning one. The old arms tested srcTermIn
		// FIRST, so this attempt took the term arm, resolved no post from a site
		// source, and skipped whole. Kind dispatch answers `site`, which is what the
		// base tag has always done — F9.4 above is the unchanged control for it.
		bws_fixture_gb_row( 'F9b.5 site read now WINS over a hand-edited term hop, as it always has on the base tag (-> the org phone; rendered NOTHING before #103)', '{{try_phone src:site|srcTermIn:department|key:org_phone}}' ),
		bws_fixture_gb_row( 'F9b.7 control for F9b.5: the plain site attempt, which never broke (-> the same number)', '{{try_phone src:site|key:org_phone}}' ),
		bws_fixture_gb_row( 'F9b.8 the ambient-TERM attempt is a branch off the root-only kind now, not a src:current test (-> the ambient page title here; Sales on /department/sales/)', '{{try_title}}' ),
		bws_fixture_gb_row( 'F9b.10 per-arm link-wrap survived the merge into one emit (-> the term title, LINKED)', '{{try_text srcTermIn:department|use:title|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'F9b.11 a repeater-row source RESOLVES since FW-74, so attempt 1 wins and attempt 2 never runs (-> Alice Adams, Bob Brown; was Captain, slot 2)', '{{try_text A:src(rows,team_members);use(key);key(name)|B:key(role)}}' ),
		bws_fixture_gb_row( 'F9b.12 an inexpressible chain still skips at the SEAM, which #103 did not touch (-> Captain)', '{{try_text A:src(refs,related_staff;terms,department);use(title)|B:key(role)}}' ),
		// F9b.13 IS NOT HERE, and the omission is the stated exception: the I6 parity
		// defect needs an AUTHOR ARCHIVE as ambient context, which has no page
		// content to hang a fixture row on — the same exception text T4 takes for a
		// term archive. It is render-tag-only, and the matrix says so.
	) );

	// F9c — the query loop's REPEATER ROW, the flat ACF shape, which had NO rendered coverage on any
	// tag family until #103. It matters here for two reasons and the second is the
	// bigger one.
	//
	// (1) `meta_row` names ONE resolved-source kind and a slot can arrive at it two
	// ways. Off the WIRE (`src(rows,…)`) the author asked for repeater rows, and
	// since FW-74 the row arm consumes them — a NESTED repeater, read from the row
	// the loop is standing in. Off the AMBIENT CONTEXT (silent wire, standing inside
	// a repeater row) the author asked for "here", and refusing would blank an
	// ordinary tag — so the row arm reads that row too (bws_base_reads_rows()). F9c.4 is
	// the row where both meet on one page and stay apart.
	//
	// (2) The gate that keeps (1) working is `'current' === $last_src` — a literal
	// FLAT-TOKEN test, of exactly the kind #104 replaces when the seam starts handing
	// a slot's source on as chain wire. These rows exist so that change has something
	// to break. Written after it, they would be worth much less.
	//
	// NOTHING ELSE REACHES THIS. A WP_Query loop's items are WP_Post objects, so a post
	// id always resolves and the branch never runs; `render-tag --loop-item` takes a
	// post id by construction. The fixture builder's docblock carries the detail.
	$sections[] = bws_fixture_gb_section( 'Fold F9c - the query loop\'s repeater row, the flat ACF shape (loop fallthrough)', array(
		bws_fixture_gb_post_meta_loop( 'team_members', 'F9c.1 base tag in a repeater row (-> Alice Adams / Bob Brown, one per row): {{text key:name}}', 'f9c1-base' ),
		bws_fixture_gb_post_meta_loop( 'team_members', 'F9c.2 the try_ twin, which is the loop fallthrough (-> the SAME two names): {{try_text A:key(name)}}', 'f9c2-try' ),
		bws_fixture_gb_post_meta_loop( 'team_members', 'F9c.3 the attempt chain still advances inside a row: slot 1 misses, slot 2 hits (-> Engineering / Operations): {{try_text A:key(nope)|B:key(role)}}', 'f9c3-advance' ),
		// The row that proves the two arrival routes do not collide. Slot 1 names a
		// repeater source ON THE WIRE while STANDING IN a repeater row: since FW-74
		// that is a real attempt at a NESTED `team_members`, which no row carries, so
		// it finds nothing and slot 2's ambient read still takes the fallthrough. The
		// output did not move when the arm landed; the reason did.
		bws_fixture_gb_post_meta_loop( 'team_members', 'F9c.4 a WIRE-stated repeater source reads a NESTED repeater from inside a row, finds none, and the ambient attempt still resolves (-> Engineering / Operations): {{try_text A:src(rows,team_members);use(key);key(name)|B:key(role)}}', 'f9c4-axes' ),
		bws_fixture_gb_post_meta_loop( 'team_members', 'F9c.5 a sub-field that is a relationship still hops out of the row (-> Jane Partner / empty; row 2 leaves lead_ref blank): {{try_text A:src(refs,lead_ref);use(title)}}', 'f9c5-hop' ),
		// F9c.6 IS THE ROW THAT FAILS WHEN THE TWO AXES ARE CONFLATED, and it was added
		// with the FW-74 arm because nothing here failed for it. MEASURED 2026-09-16,
		// both mutation shapes, front end:
		//
		//   (a) the base text arm's row branch reads $base['kind'] IN PLACE — F9c.1-5 do
		//       not move AT ALL, and neither does this row: the wire's entity branches
		//       still run first, so nothing reaches the mutated test. What fails is F9.5
		//       and its siblings, which go empty. That is the axis pin.
		//   (b) the row branch is hoisted AHEAD of the entity branches and dispatches off
		//       $base — the shape "dispatch on the resolved source" naturally produces.
		//       F9c.1-5 STILL do not move, because a bare tag's meta_row base carries the
		//       row and the row branch reads the very value the post-arm fallthrough
		//       would. THIS ROW IS THE ONLY ONE THAT FAILS: its wire says `post`, so a
		//       base-kind branch filters the chain's POST output to meta_row, finds none,
		//       and the hop out of the row disappears.
		bws_fixture_gb_post_meta_loop( 'team_members', 'F9c.6 the BASE twin of F9c.5, and the conflation pin: a chain inside a row follows the WIRE (-> Jane Partner / empty; EMPTY on both rows if the branch dispatches on the resolved base kind): {{text src:refs,lead_ref|use:title}}', 'f9c6-base-hop' ),
		// The image family's half of (1), added with its row arm (FW-74 ticket 05). The
		// loop fallthrough is what a BARE image tag inside a repeater row rides — the
		// factory resolves a meta_row, no post id comes out, and bws_custom_image_core()
		// reads the row off the loop item anyway. It had no rendered coverage until the
		// photo sub-fields existed, and it is the path the new row branch would delete if
		// it tested the resolved base's kind instead of the wire's.
		bws_fixture_gb_post_meta_loop( 'team_members', 'F9c.7 a bare image tag in a repeater row takes the loop fallthrough (-> the alice photo URL then the bob one, one per row): {{image key:photo|as:url}}', 'f9c7-image-loop' ),
		// The datetime family's half of (1), added with its row arm (FW-74 ticket 06).
		// This is the path both datetime cores' INVARIANT is written about (issue #22 -
		// do not hard-bail on a falsy id when the field read can still be served off the
		// loop item), and until this row the family had no rendered coverage of it.
		//
		// IT IS A CONTROL, NOT A CONFLATION PIN, and that was MEASURED rather than
		// assumed: both mutation shapes were run against it (2026-09-17) and NEITHER
		// moves it. In place, the wire's post branch catches a bare tag first and the
		// mutated test is never reached; hoisted, the row branch reads the very value the
		// post-arm fallthrough would, because a bare tag's meta_row base CARRIES the row
		// - the same coincidence F9c.1-5 record for {{text}}. The datetime axis pin is
		// §F9.5m/m2/m3/m4, which go empty under both shapes.
		bws_fixture_gb_post_meta_loop( 'team_members', 'F9c.8 a bare datetime tag in a repeater row reads the row, in its field\'s Y-m-d return format (-> 2029-03-04 then 2030-06-10, one per row; March 4, 2029 before FW-194 reached the format): {{datetime_single key:contract_start}}', 'f9c8-datetime-loop' ),
	) );

	// F10 INVERTED at #104: the seam stopped re-spelling a slot's chain as a flat
	// triple, so a multi-step slot source RESOLVES. Read the rows in PAIRS - the
	// BASE twin is the property, not decoration: identical wire in a slot and on a
	// base tag must render identically ([I16]), and a slot row on its own cannot
	// tell "resolved correctly" from "resolved plausibly".
	//
	// F10.1/2 need access_tier and NOT department: jane and tom carry no
	// department terms, so that taxonomy makes the row empty either way and asserts
	// nothing. That exact vacuity is what the old F10.3 negative control was for.
	//
	// F10.3/4 still print what they printed as SKIPS, and that is expected: a skip
	// and an empty read are indistinguishable on the front end. slot-fold-test.php
	// §P13.5 is what says the chain is now run rather than refused.
	$sections[] = bws_fixture_gb_section( 'Fold F10 - a MULTI-STEP slot source resolves (#104; pairs must match)', array(
		bws_fixture_gb_row( 'F10.1 join slot, two hops (-> All Users, All Users; printed NOTHING before #104)', '{{join A:src(refs,related_staff;terms,access_tier);use(title)}}' ),
		bws_fixture_gb_row( 'F10.1 BASE twin - the identity under test (-> same)', '{{text src:refs,related_staff;terms,access_tier|use:title}}' ),
		bws_fixture_gb_row( 'F10.2 try_ slot, same chain; slot 2 must NOT run because slot 1 resolved (-> All Users, All Users)', '{{try_text A:src(refs,related_staff;terms,access_tier);use(title)|B:key(role)}}' ),
		bws_fixture_gb_row( 'F10.3 a SECOND ref hop now runs and finds nothing (staff carry no related_staff of their own), so slot 2 answers (-> Captain, as it did when slot 1 was SKIPPED)', '{{join A:src(refs,related_staff;refs,related_staff);use(title)|B:key(role)}}' ),
		bws_fixture_gb_row( 'F10.4 a rows step resolves and its rows JOIN with the next slot since FW-74 (-> Alice Adams, Bob Brown, Captain; was Captain alone)', '{{join A:src(rows,team_members);use(key);key(name)|B:key(role)}}' ),
		bws_fixture_gb_row( 'F10.4 BASE twin - a slot absorbs the row read through the text seam, so the plain tag reads the same rows (-> Alice Adams, Bob Brown; F9.5 is the same fact stated on the base tag)', '{{text src:rows,team_members|use:key|key:name}}' ),
		bws_fixture_gb_row( 'F10.5 ref+term on department - expressible before #104 too, empty then and now (-> Captain)', '{{join A:src(refs,related_staff;terms,department);use(title)|B:key(role)}}' ),
		bws_fixture_gb_row( 'F10.6 a SITE root never takes the legacy term step, on the slot as on the base tag (-> the org number)', '{{join src:site|srcTermIn:department|key:org_phone}}' ),
		// F10.6b - the shape #104's first draft deleted. The old editor authored this pair
		// directly: leave slot 2's source alone, pick a different taxonomy. A carried hop
		// is a DEFAULT, so slot 2 REPLACES it; appending hops off a TERM input, which has no
		// post to read, and the slot vanishes from the join. This page carries no department
		// terms, hence the pair reads on /matrix-terms-valid/ - the rows below are the
		// FOLDED twin, which is the one that renders here.
		bws_fixture_gb_row( 'F10.6b a carried hop is REPLACED by the slot own hop, not followed by it (-> Sales, Support, All Users)', '{{join A:src(terms,department);use(title)|B:src(same;terms,access_tier);use(title)}}' ),
		bws_fixture_gb_row( 'F10.6c the shape the rule exists for: a rooted BASE plus two different taxonomies, slot 2 carrying over (-> All Users; slot 2 keeps the carried base and replaces only the taxonomy, so the wire needs no duplicate of the base)', '{{join src:ref|ref:related_staff|srcTermIn:department|use:title|2-src:same|2-srcTermIn:access_tier|2-use:title}}' ),
		bws_fixture_gb_row( 'F10.6d the row that BOUNDS the rule: refs is post-to-post, so a carried ref hop must NOT be dropped (-> Jane Partner, Tom Associate, Jane Partner; slot B equals the base twin below)', '{{join A:src(refs,related_staff);use(title)|B:src(same;refs,reports_to);use(title)}}' ),
		bws_fixture_gb_row( 'F10.6d BASE twin for slot B (-> Jane Partner)', '{{text src:refs,related_staff;refs,reports_to|use:title}}' ),
		bws_fixture_gb_row( 'F10.6b LEGACY twin - the pair the old editor authored (-> Sales, All Users; ONE department term, because flat wire bounds at 1 and chain wire does not - the SLOT, not the count, is what must match)', '{{join srcTermIn:department|use:title|2-src:same|2-srcTermIn:access_tier|2-use:title}}' ),
		bws_fixture_gb_row( 'F10.6 BASE twin (-> the same number)', '{{phone src:site|srcTermIn:department|key:org_phone}}' ),
		bws_fixture_gb_empty_row( 'F10.7 hand-written chain wire SAYS the term step, so it keeps it and resolves nothing (-> EMPTY; the deliberate contrast to F10.6)', '{{join A:src(site;terms,department);key(org_phone)}}' ),
		bws_fixture_gb_empty_row( 'F10.7 BASE twin (-> EMPTY too; a term step needs a post input)', '{{phone src:site;terms,department|key:org_phone}}' ),
	) );

	// F9d - the one STATED behaviour change #104 makes to wire that already
	// existed. A slot's per-step limits used to collapse into the ONE number the
	// flat triple could hold (every hop unbounded, items sliced at the end); they
	// ride the wire now and bound each hop, as they do on the base tag. Reachable
	// ONLY where a slot fans TWICE, which is refs+terms - the one two-fanning-step
	// shape the flat triple could express.
	$sections[] = bws_fixture_gb_section( 'Fold F9d - per-step bounds now reach the ENGINE (stated change, #104)', array(
		bws_fixture_gb_row( 'F9d.1 flat ref+term with an explicit limit: terms of the FIRST ref-d post, first 2 (-> All Users; was terms of ALL ref-d posts, first 2 = All Users, All Users)', '{{join src:ref|ref:related_staff|srcTermIn:access_tier|use:title|limit:2}}' ),
		bws_fixture_gb_row( 'F9d.2 the MIGRATED twin of F9d.1 - the wire that says what now happens (-> identical to F9d.1; that agreement is the property)', '{{join A:src(refs,related_staff,limit[1];terms,access_tier,limit[2]);use(title)}}' ),
		bws_fixture_gb_row( 'F9d.3 the compatibility FLOOR: ONE fanning step, so per-hop and total coincide (-> Jane Partner, Tom Associate; unchanged)', '{{join src:ref|ref:related_staff|use:title|limit:0}}' ),
	) );

	// F14b - the INERT-CHAIN warnings (#105). EDITOR-ONLY evidence, and doubly so:
	// an inert chain is indistinguishable from an ordinary empty read in output,
	// AND the preview only exists where the tag resolves EMPTY.
	//
	// THE FIELD KEY IS `bio`, WHICH NOTHING ON THIS PAGE CARRIES, AND THAT IS
	// FORCED. A base tag with an unresolvable source does NOT render nothing - it
	// renders a plausible WRONG value (measured 2026-08-17: an unidentifiable
	// source token reads the AMBIENT entity, #75; an unknown STEP slug is dropped
	// and the chain's PREFIX is read, #109). Both are [I15] leaks. A row keyed on a field the page HAS would
	// therefore render a plausible wrong value and show no preview at all, which
	// is the opposite of what these rows are for. Once the leak is fixed the key
	// can go back to a real one and these rows keep working.
	$sections[] = bws_fixture_gb_section( 'Fold F14b - INERT chain warnings (EDITOR evidence; all resolve empty)', array(
		bws_fixture_gb_empty_row( 'F14.18 unregistered ROOT: was invisible before #105 - previewed exactly like a bare tag (-> EMPTY; preview must read [warn Unknown source "currnet"])', '{{text src:currnet|use:key|key:bio}}' ),
		bws_fixture_gb_empty_row( 'F14.19 unknown STEP behind a good one: only a WALK sees it - the kind here is blank, and mid-chain it reads post off the TAIL while nothing resolves (-> EMPTY; preview [warn Unknown source step "bogus"])', '{{text src:refs,related_staff;bogus,x|use:key|key:bio}}' ),
		bws_fixture_gb_empty_row( 'F14.20 RETIRED token: registered, so not unknown - its own sentence, and the only warning with a named repair (-> EMPTY; preview [warn Source "related_post" is no longer supported - run the Tag Converter])', '{{text src:related_post|use:key|key:bio}}' ),
		bws_fixture_gb_empty_row( 'F14.21 slot form: the LETTER names the slot and the detail is KEPT while only one slot has a problem (-> EMPTY; preview [warn Join: A unknown source "bogus"] - slot B is fine and says nothing)', '{{join A:src(bogus,x);key(bio)|B:key(bio)}}' ),
		bws_fixture_gb_empty_row( 'F14.22 two slots, DIFFERENT problems: the collapse rule drops the detail (-> EMPTY; preview [warn Try: A, B misconfigured])', '{{try_text A:src(bogus,x);use(key);key(bio)|B:src(currnet);use(key);key(bio)}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Fold F12 - ref-hop RETURN FORMATS (blueprint v6; all three must agree)', array(
		bws_fixture_gb_row( 'F12.1 relationship + return_format id (-> both numbers)', '{{phone src:refs,related_staff|key:main_line|limit:0}}' ),
		bws_fixture_gb_row( 'F12.2 relationship + object = WP_Post[] (-> IDENTICAL to F12.1)', '{{phone src:refs,related_staff_obj|key:main_line|limit:0}}' ),
		bws_fixture_gb_row( 'F12.3 post_object + object = ONE WP_Post, the non-array wrap (-> (555) 200-3000 alone)', '{{phone src:refs,lead_staff_obj|key:main_line|limit:0}}' ),
		bws_fixture_gb_row( 'F12.4 the format is invisible to the flat spelling too (-> identical to F12.2)', '{{phone src:ref|ref:related_staff_obj|key:main_line|limit:0}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Fold F13 - TAG-level axes must survive the fold', array(
		bws_fixture_gb_row( 'F13.1 tag-level key on try_datetime_* is NOT slot 1\'s read (-> May 1, 2030 10:00 AM)', '{{try_datetime_single A:src(refs,related_staff)|B:src(current)|key:event_datetime}}' ),
		bws_fixture_gb_row( 'F13.2 tag-level limit on a try_ list template is the TAG limit (-> (555) 200-3000)', '{{try_phone A:src(refs,related_staff);key(main_line)|B:src(current);key(main_line)|limit:2}}' ),
		bws_fixture_gb_row( 'F13.3 legacy twin of F13.2 (-> same output; that agreement IS the property)', '{{try_phone src:ref|ref:related_staff|key:main_line|2-key:main_line|limit:2}}' ),
	) );

	// F15/F16 — determinism (ADR 0007, the 2026-08-21 reversal). Rows:
	// tools/test/fold-test-matrix.md §F15/§F16. Post-route rows here; the term-route
	// rows live in the term-hop builder (they need the department terms as fixture).
	// Needs blueprint v12 (feature_image on Tom alone — Jane deliberately has none).
	//
	// READ .3/.4/.5 TOGETHER: three field keys, one source path, and all three read
	// JANE. That is the property the reversal bought — a title from one post can no
	// longer pair with an image from another — so two of them rendering empty is the
	// assertion, not a gap in the fixture.
	$sections[] = bws_fixture_gb_section( 'Fold F15 - collapsing tags read the first USABLE SOURCE (ADR 0007)', array(
		bws_fixture_gb_row( 'F15.2 fan dead-ends vanish at RESOLUTION, path by path: Jane has no reports_to, Tom\'s is Jane, and the intermediate limit(1) is still ignored (-> Jane staff URL)', '{{permalink src:refs,related_staff,limit(1);refs,reports_to}}' ),
		bws_fixture_gb_empty_row( 'F15.3 Jane is the first usable SOURCE and her honorific is empty - the tag does NOT skip to Tom (-> EMPTY; the 1.17.0 build read Dr.)', '{{content src:refs,related_staff|use:key|key:name_honorific}}' ),
		bws_fixture_gb_empty_row( 'F15.4 same path, different field: Jane has no feature_image, and the tag reads HER, not whichever post has a photo (-> EMPTY; the search survives only as FW-88\'s dormant opt-in)', '{{image src:refs,related_staff|use:key|key:feature_image|as:url,full}}' ),
		bws_fixture_gb_row( 'F15.5 the same source, a field she DOES carry - selection never depended on the field, so this row is unchanged (-> Jane)', '{{content src:refs,related_staff|use:key|key:name_first}}' ),
		bws_fixture_gb_empty_row( 'F15.6 try_ inherits the base rule WITHIN a slot: the attempt reads Jane, gets nothing, and there is no attempt B (-> EMPTY; across-slot fallback is §F13\'s)', '{{try_content A:src(refs,related_staff);use(key);key(name_honorific)}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Fold F16 - the site branch is taken by RESOLVED KIND (email/phone)', array(
		bws_fixture_gb_row( 'F16.1 flat spelling - the previously-working one, must not move (-> site email, decoded info@example.test)', '{{email src:site|key:organization_email}}' ),
		bws_fixture_gb_row( 'F16.2 DECORATED root-only site chain - the compare-miss shape that read the AMBIENT entity before (-> same as F16.1 decoded)', '{{email src:site,limit(2)|key:organization_email}}' ),
		bws_fixture_gb_row( 'F16.3 flat spelling (-> (987) 555-0000)', '{{phone src:site|key:org_phone}}' ),
		bws_fixture_gb_row( 'F16.4 decorated twin (-> same as F16.3)', '{{phone src:site,limit(2)|key:org_phone}}' ),
		bws_fixture_gb_row( 'F16.5 an attempt whose source cannot resolve is SKIPPED - B renders, and WHICH attempt won is the assertion (-> site email)', '{{try_email A:src(fixture_scoped);key(contact_email)|B:src(site);key(organization_email)}}' ),
		bws_fixture_gb_row( 'F16.6 the decorated site SLOT takes the site arm read - the [I15] wrong-entity leak, closed (-> site phone)', '{{try_phone A:src(site,limit[2]);key(org_phone)}}' ),
	) );

	// {{table}}: the ambient control. Every other {{table}} row lives on matrix-table (TB shape,
	// TK resolved kind, TP presentation) and pins THIS page by id; this one row keeps the
	// unpinned spelling, a `rows` step off the current post.
	$sections[] = bws_fixture_gb_section( 'Table TB0 - the ambient root', array(
		bws_fixture_gb_block_host_row( 'TB0 (no root named, so the rows step runs off THIS page -> 2-row table: Alice Adams/Engineering, Bob Brown/Operations)', '{{table src:rows,team_members|A:header(Name);key(name)|B:header(Role);key(role)}}' ),
	) );

	// Term context on a SINGULAR page, in base spellings (FW-129, 1.21.0). This group was
	// three `term_*` rows pinning the 1.20.0 ambient-term guard; the family is gone and so
	// is the guard, and what outlived both is the resolution the rows rode on — a term
	// SOURCE and a term CONTEXT are different things, and only the second moves with the
	// page. Two of the three rows had exact base twins already visible on
	// `/matrix-pinned-roots/` and were deleted rather than duplicated here: CT-A (ambient
	// on a page that is not about a term) is F20.2, CT-B (a stated term, unmoved by the
	// page) is F20.1. `context-test-matrix.md` §C-TERM/CT carries the pointers.
	//
	// CT-C stays HERE because it is the one that needs this page's fixture state: a `terms`
	// step reads the terms of the current post, and `/matrix-pinned-roots/` carries none.
	// It is also the row the old ambient read starved — `tax` meant "the first term of the
	// current post in this taxonomy" and the unchecked ambient read answered before that
	// tier could run, so the option described a behavior it could not deliver.
	//
	// THE CHAIN SPELLING SAYS THE SAME THING HERE AND ONLY HERE. A `terms` step needs a
	// post input, so the two shapes diverge the moment there is no post -- which is what
	// C-CONV6/C-CONV7 measure on a term archive, and why the converter leaves the flat
	// `tax`-without-`id` shape alone rather than rewriting it (`bws_modifier_skip_reason()`
	// owns that rule). This row is a singular page, so the input exists and the reading is
	// the one the flat key promised.
	$sections[] = bws_fixture_gb_section( 'Term context CT - a term source on a page that is NOT about a term', array(
		bws_fixture_gb_row(
			'CT-C first department term of THIS post, its phone field (-> (987) 333-4444). Sales leads, so the step limit is what makes this one value rather than both ((987) 333-4444, (987) 111-2222)',
			'{{text src:terms,department,limit(1)|key:phone}}'
		),
	) );

	return implode( "\n\n", $sections );
}

/**
 * Page content: staff singles (staff-jane-partner / staff-tom-associate).
 * join NAME rows — same tag strings on both; the FIXTURE data makes the case
 * (tom dense / jane sparse), so one builder serves both staff. These resolve
 * off the current staff post (name_* fields live on the Staff Contact group).
 */
function bws_fixture_page_content_staff_join() {
	$sections = array();

	$sections[] = bws_fixture_gb_section( 'Join - separator mode (name)', array(
		bws_fixture_gb_row( 'J1', '{{join key:name_first|2-key:name_last}}' ),
		bws_fixture_gb_row( 'J1b', '{{join key:name_first|2-key:name_last|valueSep: }}' ),
		bws_fixture_gb_row( 'J2', '{{join key:name_first|2-key:name_generation|3-key:name_last}}' ),
		// `fallback`, NOT `fallback_text` — renamed 1.16.0 (FW-50). This row carried
		// the dead key and so rendered EMPTY where the matrix claimed the em dash.
		bws_fixture_gb_row( 'J3 (jane: both slots empty -> em dash fallback; tom: Jr., PhD)', '{{join key:name_generation|2-key:name_credential|fallback:—}}' ),
		bws_fixture_gb_row( 'J3b (same without a fallback -> empty on jane, so GB hides the block)', '{{join key:name_generation|2-key:name_credential}}' ),
	) );

	// Folded twins of the name rows above (FW-56/57, fold-test-matrix.md §F1).
	// Same fixture data, so each row must equal its legacy twin on BOTH staff
	// singles — jane collapsed, tom dense. Pairs stay adjacent for the eyeball.
	$sections[] = bws_fixture_gb_section( 'Fold F1 - join folded == legacy (name rows)', array(
		bws_fixture_gb_row( 'F1.1 legacy (jane: Jane, Johnson / tom: Tom, Smith)', '{{join key:name_first|2-key:name_last}}' ),
		bws_fixture_gb_row( 'F1.1 folded (-> same)', '{{join A:key(name_first)|B:key(name_last)}}' ),
		bws_fixture_gb_row( 'F1.8 legacy template mode (jane: Jane (Johnson) / tom: Tom (Smith))', '{{join mode:template|format:%1 (%2)|key:name_first|2-key:name_last}}' ),
		bws_fixture_gb_row( 'F1.8 folded, canonical %A tokens (-> same)', '{{join mode:template|format:%A (%B)|A:key(name_first)|B:key(name_last)}}' ),
		bws_fixture_gb_row( 'F1.8b folded wire, DIGIT tokens still read (-> same)', '{{join mode:template|format:%1 (%2)|A:key(name_first)|B:key(name_last)}}' ),
		bws_fixture_gb_row( 'F1.8c %%B is a LITERAL, so slot 2 is never read (jane: Jane (%B) / tom: Tom (%B))', '{{join mode:template|format:%A (%%B)|A:key(name_first)}}' ),
		bws_fixture_gb_row( 'F1.10 legacy fallback (jane: em dash / tom: Jr., PhD)', '{{join key:name_generation|2-key:name_credential|fallback:—}}' ),
		bws_fixture_gb_row( 'F1.10 folded (-> same)', '{{join A:key(name_generation)|B:key(name_credential)|fallback:—}}' ),
		bws_fixture_gb_row( 'F1.9 folded 7-slot full name (jane: Jane Johnson / tom: Dr. Tom M. Smith Jr., PhD, USN (Ret.))', '{{join mode:template|format:%A %B %C. %D %E, %F, %G|A:key(name_honorific)|B:key(name_first)|C:key(name_middle_initial)|D:key(name_last)|E:key(name_generation)|F:key(name_credential)|G:key(name_service)}}' ),
		// §F9b.9's visible half, which it never had: the row is on a STAFF SINGLE
		// because its claim is about the post arm's link identity, and the matrix
		// pages are the wrong ambient entity for it. Its twin F9b.10 (the term
		// arm) lives on /matrix-post-meta/.
		bws_fixture_gb_row( 'F9b.9 per-arm link-wrap survived the merge into one emit (-> this staff single\'s title, LINKED)', '{{try_title linkTo:permalink}}' ),
		bws_fixture_gb_row( 'F5.7 try_permalink, no-read shape (-> this staff single\'s URL)', '{{try_permalink A:src(current)|B:src(site)}}' ),
		bws_fixture_gb_row( 'N6 try_text fallback on empty slots (jane: None / tom: Jr.)', '{{try_text A:key(name_generation)|B:key(name_credential)|fallback:None}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Join - template mode (name)', array(
		bws_fixture_gb_row( 'J5', '{{join mode:template|format:%1 (%2)|key:name_first|2-key:name_last}}' ),
		bws_fixture_gb_row( 'J6', '{{join mode:template|format:%1 (%2)|key:name_first|2-key:name_generation}}' ),
		bws_fixture_gb_row( 'J7', '{{join mode:template|format:%1 · %2|key:name_generation|2-key:name_last}}' ),
		bws_fixture_gb_row( 'J8', '{{join mode:template|format:%1 (%2.)|key:name_first|2-key:name_generation}}' ),
		bws_fixture_gb_row( 'J9', '{{join mode:template|format:%1 (%2.)|key:name_generation|2-key:name_first}}' ),
		bws_fixture_gb_row( 'J10', '{{join mode:template|format:%1 (%2)|key:name_generation|2-key:name_credential|fallback_text:—}}' ),
	) );

	// Full-name stress case — one format string, dense (tom) vs collapsed (jane).
	$sections[] = bws_fixture_gb_section( 'Join - full personal name', array(
		bws_fixture_gb_row( 'J21/J22', '{{join mode:template|format:%1 %2 %3. %4 %5, %6, %7|key:name_honorific|2-key:name_first|3-key:name_middle_initial|4-key:name_last|5-key:name_generation|6-key:name_credential|7-key:name_service}}' ),
	) );

	$post_meta    = get_page_by_path( 'matrix-post-meta' );
	$post_meta_id = $post_meta ? (int) $post_meta->ID : 0;
	$sections[]   = bws_fixture_gb_section( 'Join - tag source (FW-120)', array(
		bws_fixture_gb_row( 'J38 (-> (987) 654-3210, 987.654.3210)', "{{join src:post,{$post_meta_id}|A:key(main_line)|B:key(booking_line)}}" ),
		bws_fixture_gb_row( 'J39 (-> jane: Jane, Jane, Tom, Jane / tom: Jane, Tom, Tom, Tom)', "{{join src:post,{$post_meta_id};refs,related_staff|A:key(name_first)|B:src(current);key(name_first)}}" ),
		bws_fixture_gb_row( 'J40 (-> Jane, (987) 654-3210)', "{{join src:post,{$post_meta_id}|A:src(inherit;refs,related_staff,limit[1]);key(name_first)|B:key(main_line)}}" ),
		bws_fixture_gb_row( 'J41 (-> jane: Team, Jane / tom: Team, Tom)', "{{join src:post,{$post_meta_id};refs,missing_rel|A:key(name_first)|B:fixed(Team)|C:src(current);key(name_first)}}" ),
		bws_fixture_gb_row( 'J42 (-> NONE)', "{{join src:post,{$post_meta_id};refs,missing_rel|A:key(name_first)|B:use(title)|fallback:NONE}}" ),
		bws_fixture_gb_row( 'J43 (-> jane: info@example.test, Jane / tom: info@example.test, Tom)', '{{join src:site|key:organization_email|2-src:current|2-key:name_first}}' ),
		bws_fixture_gb_row( 'J44 (-> jane: Jane, Johnson / tom: Tom, Smith)', '{{join src:current|key:name_first|2-key:name_last}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Join - a tag source that finds several (FW-120)', array(
		bws_fixture_gb_row( 'J45 (-> Jane Johnson / Tom Smith)', "{{join src:post,{$post_meta_id};refs,related_staff|valueSep: |sep: / |A:key(name_first)|B:key(name_last)}}" ),
		bws_fixture_gb_row( 'J46 (-> Jane, Tom)', "{{join src:post,{$post_meta_id};refs,related_staff|A:key(name_first)}}" ),
		bws_fixture_gb_row( 'J47 (-> Jane)', "{{join src:post,{$post_meta_id};refs,related_staff,limit(1)|A:key(name_first)}}" ),
		bws_fixture_gb_row( 'J48 (-> Jr.)', "{{join src:post,{$post_meta_id};refs,related_staff|sep: / |A:key(name_generation)}}" ),
		bws_fixture_gb_row( 'J49 (-> NONE)', "{{join src:post,{$post_meta_id};refs,related_staff|A:key(missing_field)|fallback:NONE}}" ),
		bws_fixture_gb_row( 'J50 (-> Jane (Johnson) / Tom (Smith))', "{{join src:post,{$post_meta_id};refs,related_staff|mode:template|format:%A (%B)|sep: / |A:key(name_first)|B:key(name_last)}}" ),
	) );

	return implode( "\n\n", $sections );
}

/**
 * Page content: term-hop pages (page-matrix-terms-mixed / page-matrix-terms-junk).
 * Same tags; the page's assigned terms make the case (PH3.3 mixed / PH3.4 all-junk).
 */
function bws_fixture_page_content_matrix_term_hop() {
	return bws_fixture_gb_section( 'Phone term hop (PH3.2-PH3.4)', array(
		bws_fixture_gb_row( 'no fallback', '{{phone srcTermIn:department|key:phone|limit:5}}' ),
		bws_fixture_gb_row( 'with fallback', '{{phone srcTermIn:department|key:phone|limit:5|fallback:555-123-4567}}' ),
	) )
	// text srcTermIn hop, term ACF field (email) — a post-context read of its
	// terms' fields. Matrix T4 proper (BARE tag on a term ARCHIVE → term-analog
	// arm) is NOT page-embeddable — it needs the archive as ambient context;
	// run it via `render-tag --url=/department/support/` (matrix T4.1/T4.2).
	. "\n\n" . bws_fixture_gb_section( 'Text - term field via srcTermIn hop', array(
		bws_fixture_gb_row( 'text-term-hop', '{{text srcTermIn:department|key:email|limit:2}}' ),
	) )
	// F7a (#60) — a slot's own source spelling decides its own limit, exactly as a
	// base tag's does. The base tag is the reference; the two containers must match
	// it; the flat row is what stops the set being vacuous. Only meaningful where the
	// page actually carries department terms, which is why it lives here.
	. "

" . bws_fixture_gb_section( 'Fold F7a - a slot spelling decides its own limit (#60)', array(
		bws_fixture_gb_row( 'F7a.1 BASE tag, chain-spelled - the reference (-> every department term)', '{{text src:terms,department|use:title}}' ),
		bws_fixture_gb_row( 'F7a.2 try_ slot, same spelling - must MATCH F7a.1 (was one term)', '{{try_text A:src(terms,department);use(title)}}' ),
		bws_fixture_gb_row( 'F7a.3 join slot, same spelling - must MATCH F7a.1', '{{join A:src(terms,department);use(title)}}' ),
		bws_fixture_gb_row( 'F7a.5 the FLAT spelling still bounds at 1 - makes the three above non-vacuous (-> ONE term)', '{{try_text srcTermIn:department|use:title}}' ),
		bws_fixture_gb_row( 'F7a.7 MIGRATED twin of F7a.5 - limit[1] states what the flat spelling implied (-> same as F7a.5)', '{{try_text A:src(terms,department,limit[1]);use(title)}}' ),
		bws_fixture_gb_row( 'F7a.8 legacy tag-level limit:2 (-> two terms)', '{{try_text srcTermIn:department|use:title|limit:2}}' ),
		bws_fixture_gb_row( 'F7b.1 MIGRATED twin - the number lands on the slot own fanning step and the tag-level key is RETIRED (-> same as F7a.8)', '{{try_text A:src(terms,department,limit[2]);use(title)}}' ),
		// F7b (#61) - the shape the ticket names: slots ALREADY folded, only the
		// retiring key left. It carries no legacy slot key, so it reaches the entry
		// only because `limit` is on the MATCH surface.
		bws_fixture_gb_row( 'F7b.2 already-folded slot beside the retiring key - pre-#61 storage (-> two terms)', '{{try_text A:src(terms,department);use(title)|limit:2}}' ),
		bws_fixture_gb_row( 'F7b.2b MIGRATED twin - the number moved onto the slot own last fanning step (-> same as F7b.2)', '{{try_text A:src(terms,department,limit[2]);use(title)}}' ),
		bws_fixture_gb_row( 'F7b.5 join CONTRAST - a bare limit is slot 1 own axis, never pushed into a folded slot, and join has no tag-level fallback to read it with (-> every term)', '{{join A:src(terms,department);use(title)|limit:3}}' ),
		bws_fixture_gb_row( 'F7b.7 join carrying slot - carries the HOP but not the BOUND, so ONE blurb after the two titles', '{{join A:src(terms,department,limit[2]);use(title)|B:src(same);key(blurb)}}' ),
		// F7d (#74) - `src(same)` carries over the term hop. Before the fix slot B carried
		// an empty source (a leading `terms` step leaves `src` unset) and read the PAGE,
		// which is why .2 rendered the page title and looked like a working tag.
		bws_fixture_gb_row( 'F7d.1 join carrying slot reads the TERM phone, not the page (-> two titles then (987) 333-4444)', '{{join A:src(terms,department,limit[2]);use(title)|B:src(same);key(phone)}}' ),
		bws_fixture_gb_row( 'F7d.2 same-read carrying slot reads the TERM title, not the page title (-> Sales, Support, Sales)', '{{join A:src(terms,department,limit[2]);use(title)|B:src(same);use(same)}}' ),
		bws_fixture_gb_row( 'F7d.2b LEGACY twin of F7d.2 - the fix is uniform across eras (-> same as F7d.2)', '{{join srcTermIn:department|use:title|limit:2|2-src:same|2-use:same}}' ),
		bws_fixture_gb_row( 'F7d.3 a slot stating its OWN root does not acquire the carried hop (-> two titles only, page has no phone)', '{{join A:src(terms,department,limit[2]);use(title)|B:src(current);key(phone)}}' ),
		bws_fixture_gb_row( 'F7d.4 a carried hop is a DEFAULT - the slot own terms step REPLACES it (-> Sales, Support, Warehouse)', '{{join A:src(terms,department);use(title)|B:src(same;terms,office);use(title)}}' ),
		bws_fixture_gb_row( 'F7a.9 join legacy (-> ONE term)', '{{join srcTermIn:department|use:title}}' ),
		bws_fixture_gb_row( 'F7a.9b join MIGRATED twin (-> same as F7a.9)', '{{join A:src(terms,department,limit[1]);use(title)}}' ),
		bws_fixture_gb_row( 'F7a.10 join legacy limit:2 - join owns limit PER SLOT, so it is slot 1 own (-> two terms)', '{{join srcTermIn:department|use:title|limit:2}}' ),
		bws_fixture_gb_row( 'F7a.10b join MIGRATED twin - the 2 lands on the slot own fanning step (-> same as F7a.10)', '{{join A:src(terms,department,limit[2]);use(title)}}' ),
		bws_fixture_gb_row( 'F7a.11 an explicit legacy limit:0 KEEPS its carrier - unmigrated wire takes the flat default (-> every term)', '{{try_text srcTermIn:department|use:title|limit:0}}' ),
		bws_fixture_gb_row( 'F7b.4 MIGRATED twin - an explicit unlimited moves onto the step like any other number (-> same as F7a.11)', '{{try_text A:src(terms,department,limit[0]);use(title)}}' ),
		// The LINK half (limit-default-test-matrix.md L4a). Since FW-136 flipped try_text
		// onto the base resolve seam, an attempt reads through the same list fold a base
		// tag does, so a slot returning several values wraps each of them against its OWN
		// identity (FW-85) instead of dropping the anchor on count. Eyeball the anchors,
		// not just the text.
		bws_fixture_gb_row( 'L4a.1 flat slot, unset - ONE term, and it IS a link', '{{try_text srcTermIn:department|use:title|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'L4a.2 chain slot, unset - every term, EACH its own link', '{{try_text A:src(terms,department);use(title)|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'L4a.3 MIGRATED twin of L4a.1 - ONE term, link back (-> same as L4a.1)', '{{try_text A:src(terms,department,limit[1]);use(title)|linkTo:permalink}}' ),
	) )
	// datetime matrix D4 (#30) — srcTermIn list rows. The page's assigned terms
	// make the case (valid / mixed-junk / all-junk), same as the phone rows.
	. "\n\n" . bws_fixture_gb_section( 'Datetime D4 - srcTermIn list (#30)', array(
		bws_fixture_gb_row( 'D4.1', '{{datetime_single srcTermIn:department|key:event_date|limit:5}}' ),
		bws_fixture_gb_row( 'D4.2', '{{datetime_single srcTermIn:department|key:event_date}}' ),
		bws_fixture_gb_row( 'D4.3', '{{datetime_single srcTermIn:department|key:event_date|limit:5|sep: / }}' ),
		bws_fixture_gb_row( 'D4.4', '{{datetime_single srcTermIn:department|key:event_date|limit:5|fallback:Dates TBA}}' ),
		bws_fixture_gb_row( 'D4.5', '{{datetime_range srcTermIn:department|startKey:event_date|limit:5|sep:; }}' ),
	) )
	// F15 TERM route — determinism (ADR 0007, the 2026-08-21 reversal). Rows:
	// tools/test/fold-test-matrix.md §F15. Expectations stated for
	// /matrix-terms-mixed/ (Sales, Support, Warehouse alphabetically; only
	// Warehouse carries `charter`, blueprint v12) — so the FIRST term is Sales,
	// whose charter is empty, and the read stops there. All four rows are empty on
	// every term page, and they are empty for the SAME reason on each.
	//
	// This is the group that changed direction: the 1.17.0 build searched past Sales
	// and Support to Warehouse's charter. That search is what the reversal removed,
	// and it is the subtraction the Upgrade Notice carries.
	. "

" . bws_fixture_gb_section( 'Fold F15 - collapsing TERM route: the first usable SOURCE, empty field and all (ADR 0007; expectations on /matrix-terms-mixed/)', array(
		bws_fixture_gb_empty_row( 'F15.1 the 1.17.0 stamped limit(1) is still IGNORED, but the first term (Sales) carries no charter and the tag does not move on (-> EMPTY; the 1.17.0 build printed the Warehouse charter)', '{{content src:terms,department,limit(1)|use:key|key:charter}}' ),
		bws_fixture_gb_empty_row( 'F15.1b a limit the author TYPED is ignored on the same terms - one rule (-> EMPTY, same as F15.1)', '{{content src:terms,department,limit(2)|use:key|key:charter}}' ),
		bws_fixture_gb_empty_row( 'F15.1c the unlimited twin - all three rows must be EQUAL, which is now because selection is deterministic rather than because a search succeeded', '{{content src:terms,department|use:key|key:charter}}' ),
		// NO BRACES IN A LABEL. A label is a GB text block like any other, so a
		// literal {{tag}} spelled in one is PARSED — this row's label named the text
		// tag, resolved to nothing, and GB took the whole label block down with it.
		// The row then read as missing fixture, which is precisely the failure the
		// split-label shape exists to prevent.
		bws_fixture_gb_empty_row( 'F15.7 a list-mode text tag slices before it reads, and that is now the DESIGNED rule rather than a disclosure: limit(1) reads Sales, whose field is empty (-> EMPTY)', '{{text src:terms,department,limit(1)|use:key|key:charter}}' ),
	) );
}

/**
 * Page content: matrix-content (page-matrix-content) — content-test-matrix.md.
 *
 * Its own page because the property under test is WHICH ENTITY the read lands
 * on, and a hopped {{content}} renders a whole other page's blocks inline. The
 * matrix pages carry values that would then appear twice from two entities on
 * one screen; here the page's own field values are deliberately distinct from
 * the staff singles' so ambient-vs-hopped is legible at a glance (#58).
 *
 * A BARE {{content}} row is absent by design: it would recurse into the page
 * being rendered, which the ContentProcessor stack guard answers with '' — the
 * recursion guard's own coverage, not this page's.
 */
function bws_fixture_page_content_matrix_content() {
	$sections = array();

	// CT1-CT3 — the hop reads the TARGET post, inner tags included (#58). Jane's
	// content is the join NAME rows off her own name_* fields, so her rows read
	// `Jane, Johnson` here; before the context swap they read this page's values.
	$sections[] = bws_fixture_gb_section( 'Content CT1-CT3 - a hopped read lands on the TARGET entity (#58)', array(
		bws_fixture_gb_row( "CT1 plain hop (-> jane's blocks, and her J1 row reads Jane, Johnson - NOT this page's values)", '{{content src:ref|ref:related_staff}}' ),
		bws_fixture_gb_row( "CT2 chain-spelled twin (-> same as CT1)", '{{content src:refs,related_staff}}' ),
		bws_fixture_gb_row( "CT3 excerpt hop (-> jane's content trimmed, her values, and the read-more link points at /staff/jane-partner/)", '{{content src:ref|ref:related_staff|use:excerpt}}' ),
	) );

	// CT4-CT5 — the other two arms of the same callback. Neither renders blocks,
	// so neither can drift on entity the way CT1-CT3 did; they are here so the
	// content family's arms are covered in one place.
	$sections[] = bws_fixture_gb_section( 'Content CT4-CT5 - the field-read arms', array(
		bws_fixture_gb_row( "CT4 post arm, use:key (-> jane's main line, (555) 200-3000)", '{{content src:ref|ref:related_staff|use:key|key:main_line}}' ),
		bws_fixture_gb_row( 'CT5 term arm, use:key - the FIRST usable source is Sales (WP hands terms back by name), and Sales is the one carrying a blurb (-> the Sales blurb). Support has none, so a read in ASSIGNMENT order would print nothing: this row pins the order, not a search', '{{content srcTermIn:department|use:key|key:blurb}}' ),
	) );

	// CT9 — {{content}} always prints block-level markup (FW-144). Each row is a read whose
	// value carries no block tag, except CT9.5, which already has them and must come back
	// exactly as stored. The ids are resolved, never hand-typed (see the pinned-roots page).
	$annex_id = function_exists( 'bws_fixture_seeded_term_id' ) ? bws_fixture_seeded_term_id( 'annex', 'department' ) : false;
	$self_id  = function_exists( 'bws_fixture_seeded_post_id' ) ? bws_fixture_seeded_post_id( 'matrix-content', 'page' ) : false;
	if ( $annex_id && $self_id ) {
		$sections[] = bws_fixture_gb_section( 'Content CT9 - always block-level (FW-144): a bare value is wrapped in paragraphs, a formatted one is left alone', array(
			bws_fixture_gb_row( 'CT9.1 term description, pinned term (-> TWO paragraphs: The Annex handles overflow orders. / It shares the bold Warehouse dock and is open on weekdays.)', "{{content src:term,{$annex_id}}}" ),
			bws_fixture_gb_row( 'CT9.2 the try_ twin of CT9.1 (-> byte-identical to CT9.1)', "{{try_content src:term,{$annex_id}}}" ),
			bws_fixture_gb_row( 'CT9.3 manual excerpt (-> ONE paragraph: A hand-written excerpt.)', "{{content src:post,{$self_id}|use:excerpt}}" ),
			bws_fixture_gb_row( 'CT9.4 plain-text field (-> TWO paragraphs: Plain line one. / Plain line two.)', '{{content use:key|key:bws_block_plain}}' ),
			bws_fixture_gb_row( 'CT9.5 already-formatted field (-> exactly as stored: two paragraphs, a soft line break after Formatted one, and NO br tag added)', '{{content use:key|key:bws_block_formatted}}' ),
			bws_fixture_gb_row( 'CT9.6 stated fallback on a missing field (-> ONE paragraph: Nothing stored.)', '{{content use:key|key:bws_missing_key|fallback:Nothing stored.}}' ),
			bws_fixture_gb_empty_row( 'CT9.7 missing field, no fallback (-> EMPTY, never an empty paragraph)', '{{content use:key|key:bws_missing_key}}' ),
		) );
	}

	// CT11 — the stated fallback fires on every empty {{content}} read (#192). CT11.9 is
	// the control: the same empty read with no fallback prints nothing.
	$support_id = function_exists( 'bws_fixture_seeded_term_id' ) ? bws_fixture_seeded_term_id( 'support', 'department' ) : false;
	$bare_id    = function_exists( 'bws_fixture_seeded_post_id' ) ? bws_fixture_seeded_post_id( 'matrix-parent-orphan', 'page' ) : false;
	if ( $support_id && $bare_id ) {
		$sections[] = bws_fixture_gb_section( 'Content CT11 - the stated fallback fires on every empty read (#192)', array(
			bws_fixture_gb_row( 'CT11.1 site source, which has no content analog (-> None stated.)', '{{content src:site|fallback:None stated.}}' ),
			bws_fixture_gb_row( 'CT11.2 site option that is not there (-> None stated.)', '{{content src:site|use:key|key:bws_missing_key|fallback:None stated.}}' ),
			bws_fixture_gb_row( 'CT11.3 term with an empty description (-> None stated.)', "{{content src:term,{$support_id}|fallback:None stated.}}" ),
			bws_fixture_gb_row( 'CT11.4 term, keyed read with no key (-> None stated.)', "{{content src:term,{$support_id}|use:key|fallback:None stated.}}" ),
			bws_fixture_gb_row( 'CT11.5 term step on a post with no terms (-> None stated.)', "{{content src:post,{$bare_id};terms,department|fallback:None stated.}}" ),
			bws_fixture_gb_row( 'CT11.6 keyed term step on a post with no terms (-> None stated.)', "{{content src:post,{$bare_id};terms,department|use:key|key:blurb|fallback:None stated.}}" ),
			bws_fixture_gb_row( 'CT11.7 repeater with no rows (-> None stated.)', '{{content src:rows,bws_missing_rows|use:key|key:shift_day|fallback:None stated.}}' ),
			bws_fixture_gb_row( 'CT11.8 empty excerpt (-> None stated.)', "{{content src:post,{$bare_id}|use:excerpt|fallback:None stated.}}" ),
			bws_fixture_gb_empty_row( 'CT11.9 empty term description, no fallback (-> EMPTY)', "{{content src:term,{$support_id}}}" ),
			bws_fixture_gb_row( 'CT11.10 try_content, every attempt empty (-> one paragraph: None stated.)', "{{try_content A:src(site)|B:src(term,{$support_id})|fallback:None stated.}}" ),
		) );
	}

	// CT6 — the ambient read is the contrast that makes CT1 non-vacuous: same tag,
	// no hop, so it must show THIS page's own values.
	$sections[] = bws_fixture_gb_section( 'Content CT6 - the ambient contrast', array(
		bws_fixture_gb_row( "CT6 no hop, this page's own field (-> (321) 555-0100, this page's line, NOT jane's)", '{{text key:main_line}}' ),
	) );

	// CT8 — a field token IMPLIES the read (FW-142): `key` alone is the keyed read, and
	// an explicit `use` still wins over a stale `key` beside it. CT8.1 rendered jane's
	// whole content before FW-142, since `content`'s stripped default is the analog.
	$sections[] = bws_fixture_gb_section( 'Content CT8 - key alone implies the keyed read (FW-142)', array(
		bws_fixture_gb_row( "CT8.1 implied, key alone (-> jane's main line, (555) 200-3000)", '{{content src:ref|ref:related_staff|key:main_line}}' ),
		bws_fixture_gb_row( 'CT8.2 explicit use:key, the old wire (-> same as CT8.1)', '{{content src:ref|ref:related_staff|use:key|key:main_line}}' ),
		bws_fixture_gb_row( "CT8.3 explicit use:excerpt beside a stale key (-> same as CT3, jane's excerpt, NOT her main line)", '{{content src:ref|ref:related_staff|use:excerpt|key:main_line}}' ),
		bws_fixture_gb_row( 'CT8.4 text: explicit use:title beside a stale key (-> Jane Partner, NOT her main line)', '{{text src:ref|ref:related_staff|use:title|key:main_line}}' ),
	) );
	// CT8.5 — image, pinned at Tom: the only staff single carrying `feature_image`, and
	// no featured image is seeded, so the explicit `featured` read is EMPTY where the
	// keyed read is not. The pair is what makes the empty row diagnostic.
	$tom_id = function_exists( 'bws_fixture_seeded_post_id' ) ? bws_fixture_seeded_post_id( 'tom-associate', 'staff' ) : false;
	if ( $tom_id ) {
		$sections[] = bws_fixture_gb_section( 'Content CT8.5 - image: explicit use wins over a stale key (FW-142)', array(
			bws_fixture_gb_row( "CT8.5a image key alone at Tom (-> an attachment id)", "{{image src:post,{$tom_id}|key:feature_image|as:id}}" ),
			bws_fixture_gb_empty_row( 'CT8.5b image explicit use:featured beside a stale key (-> EMPTY, no featured image seeded; NOT the CT8.5a id)', "{{image src:post,{$tom_id}|use:featured|key:feature_image|as:id}}" ),
		) );
	}

	return implode( "\n\n", $sections );
}

/**
 * matrix-fixture-roots — the external-source contract's corpus page (#85).
 *
 * Three things live here, and they read against each other on purpose:
 *
 *  FR1/FR2  the two REGISTERED ROOTS (class route `fixture`, filter route `fixture_alt`)
 *           on a base tag and inside a folded slot. Open any of these in the editor to
 *           see both rows in the Source control — the enum is the other half of the
 *           assertion, and only the editor shows it.
 *  FR3      seeded wire for a RETIRED prefix, in the six shapes #84's transform maps. This
 *           is the reseedable corpus the converter runs against (#86); after a run the rows
 *           are base tags, and a reseed puts them back. Nothing mints `fixture_*` since
 *           FW-129, so every FR3 row prints its own braces until it is converted — which is
 *           the visible cost of unconverted wire, and the reason the converter exists.
 *  FR4      each shape beside the base-tag wire it must become, so what the migration
 *           produces is eyeballable against what the retired spelling asked for.
 *
 * The page carries its own ambient values (role, main_line, Support term) that are unlike
 * the root's (Sales) and unlike the hop target's (Warehouse). A rooted row landing on the
 * wrong entity therefore prints the wrong words rather than the right ones.
 *
 * Limits are stated EXPLICITLY on both sides of every FR4 pair. Since 1.17.0 an unset
 * limit is resolved by the source SPELLING — flat wire bounds at 1, chain wire does not —
 * so a bare-versus-bare comparison compares two different quantities and diverges by
 * design (the same reason verify.php pins limit:1 on its chain-vs-flat check).
 */
function bws_fixture_page_content_matrix_fixture_roots() {
	$sections = array();

	$sections[] = bws_fixture_gb_section( 'FR1 - registered roots on a base tag', array(
		bws_fixture_gb_row( 'FR1.1 class-route root, bare read (-> Fixture Root Role)', '{{text src:fixture|key:role}}' ),
		bws_fixture_gb_row( 'FR1.2 the ambient contrast, same key, no root (-> Ambient Page Role)', '{{text key:role}}' ),
		bws_fixture_gb_row( 'FR1.3 filter-route root, bare read (-> Chatham, sample-event\'s venue_city)', '{{text src:fixture_alt|key:venue_city}}' ),
		bws_fixture_gb_row( 'FR1.4 root then a relationship step (-> Fixture Ref Target)', '{{text src:fixture;refs,related_staff|use:title|limit:1}}' ),
		bws_fixture_gb_row( 'FR1.5 root then a taxonomy step (-> Sales, the ROOT\'s term, NOT this page\'s Support)', '{{text src:fixture;terms,department|use:title|limit:1}}' ),
		bws_fixture_gb_row( 'FR1.6 root, relationship, taxonomy (-> Warehouse, the hop TARGET\'s term)', '{{text src:fixture;refs,related_staff;terms,department|use:title|limit:1}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'FR2 - registered roots inside a folded slot', array(
		bws_fixture_gb_row( 'FR2.1 try_ attempt rooted at the class route (-> Fixture Root Role)', '{{try_text A:src(fixture);use(key);key(role)}}' ),
		bws_fixture_gb_row( 'FR2.2 try_ attempt rooted at the filter route (-> Chatham)', '{{try_text A:src(fixture_alt);use(key);key(venue_city)}}' ),
		bws_fixture_gb_row( 'FR2.3 try_ falls PAST an empty rooted attempt to the ambient one (-> Ambient Page Role)', '{{try_text A:src(fixture);use(key);key(no_such_field)|B:use(key);key(role)}}' ),
		bws_fixture_gb_row( 'FR2.4 join mixes both roots in one string (-> Fixture Root Role of Chatham)', '{{join mode:template|A:src(fixture);use(key);key(role)|B:src(fixture_alt);use(key);key(venue_city)|format:%A of %B}}' ),
	) );

	// FR2b (#112) - THE NON-VACUITY HALF of the fold matrix's F11a.4.
	//
	// `fixture_scoped` refuses on /matrix-post-meta/, where F11a.4 reads it and expects
	// nothing. A source that could never resolve anywhere would satisfy that row while
	// asserting nothing at all, so the row that makes it mean something is HERE, on the
	// one page the root is scoped to. Read the two together: same tag, two pages, and the
	// difference is the whole behaviour under test.
	$sections[] = bws_fixture_gb_section( 'FR2b - the SCOPE-BOUND root, on its own page (non-vacuity for fold F11a.4)', array(
		bws_fixture_gb_row( 'FR2b.1 scoped root resolves HERE (-> Fixture Root Role). The same tag on /matrix-post-meta/ is fold F11a.4 and renders NOTHING', '{{text src:fixture_scoped|use:key|key:role}}' ),
		bws_fixture_gb_row( 'FR2b.2 the ambient contrast, same key, no root (-> Ambient Page Role)', '{{text key:role}}' ),
	) );

	// FR3 - THE RETIRED-PREFIX CORPUS. register_modifier() is deleted, so
	// nothing mints a `fixture_*` tag and every row
	// here renders its own braces: this is seeded wire for a prefix whose family is gone,
	// which is the population the converter exists for and the state a retirement leaves on
	// a published page. Each label states the
	// literal it must print, per the visible-row mandate, and names the value its migrated
	// form renders (FR4 shows that side live).
	//
	// FR3.6 is HAND-WIRE ONLY, and that is not an oversight: `site` was filtered out of
	// every rooting-modifier Source dropdown (#37), so this shape could never be authored
	// through a control. It is stored wire a site can hold, which is exactly the population
	// a migration has to answer for.
	$sections[] = bws_fixture_gb_section( 'FR3 - retired-prefix corpus (the migration\'s six shapes, pre-conversion — all render LITERALLY)', array(
		// NO TAG BRACES IN A LABEL, here or anywhere on this page: the converter rewrites
		// every `{{fixture_…}}` string in the post body, a label included, so a label
		// quoting its own tag is rewritten out from under itself by §FR6's run.
		bws_fixture_gb_row( 'FR3.1 bare, no source stated — prints its own braces; migrates to Fixture Root Role', '{{fixture_text key:role}}' ),
		bws_fixture_gb_row( 'FR3.2 src:current — prints its own braces; migrates to the same wire as FR3.1, so Fixture Root Role', '{{fixture_text src:current|key:role}}' ),
		bws_fixture_gb_row( 'FR3.3 relationship hop — prints its own braces; migrates to Fixture Ref Role', '{{fixture_text src:ref|ref:related_staff|key:role|limit:1}}' ),
		bws_fixture_gb_row( 'FR3.4 taxonomy sidecar — prints its own braces; migrates to sales@example.test, the ROOT\'s term', '{{fixture_text srcTermIn:department|key:email}}' ),
		bws_fixture_gb_row( 'FR3.5 both sidecars — prints its own braces; migrates to warehouse@example.test, the hop TARGET\'s term', '{{fixture_text src:ref|ref:related_staff|srcTermIn:department|key:email}}' ),
		bws_fixture_gb_row( 'FR3.6 src:site with inert sidecars — prints its own braces; migrates to info@example.test with the sidecars DROPPED', '{{fixture_text src:site|ref:related_staff|srcTermIn:department|use:key|key:organization_email}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'FR4 - each shape beside the base-tag wire it must become', array(
		// Numbered to MATCH its FR3 partner, so a divergent pair is read off one digit.
		// There is deliberately no FR4.2: src:current and a stated-nothing source map to
		// the same wire, which is FR4.1.
		bws_fixture_gb_row( 'FR4.1 == FR3.1 and FR3.2 (-> Fixture Root Role)', '{{text src:fixture|key:role}}' ),
		bws_fixture_gb_row( 'FR4.3 == FR3.3 (-> Fixture Ref Role)', '{{text src:fixture;refs,related_staff|key:role|limit:1}}' ),
		bws_fixture_gb_row( 'FR4.4 == FR3.4 (-> sales@example.test)', '{{text src:fixture;terms,department|key:email|limit:1}}' ),
		bws_fixture_gb_row( 'FR4.5 == FR3.5 (-> warehouse@example.test)', '{{text src:fixture;refs,related_staff;terms,department|key:email|limit:1}}' ),
		bws_fixture_gb_row( 'FR4.6 what FR3.6 becomes — sidecars DROPPED (-> info@example.test)', '{{text src:site|use:key|key:organization_email}}' ),
	) );

	// FR7 (#88) is GONE, not moved. Its two rows measured register_modifier()'s `use`
	// dispatch on a minted `fixture_*` tag; the constructor is deleted, so there is no
	// dispatch left to observe. The base tags' own `use` dispatch is
	// covered by text-test-matrix.md §T1 and content-test-matrix.md §CT3, which never rode
	// the modifier path.

	return implode( "\n\n", $sections );
}

/**
 * matrix-gate — the SOURCE GATE corpus (1.18.0, ADR 0007; blueprint v13).
 *
 * The one page in the blueprint whose rows read DIFFERENTLY depending on who is
 * looking, and that is the property under test: the gate's visible level is
 * viewer-relative, so an anonymous visitor and an administrator resolve different
 * entities from identical wire. Read the front end and the editor side by side —
 * the divergence IS the assertion, and a page cache that serves one viewer's copy
 * to the other is the hazard the tag-reference gate paragraph warns about.
 *
 * Expected on the FRONT END, logged out (`?nocache=` bust after a reseed):
 * Grace everywhere, and F17.4 empty. Expected in the EDITOR, as an administrator:
 * Dana for the gate rows, and F17.4 resolving to Grace through her.
 *
 * F17.1b is the non-vacuity row and is not optional: without it every gate row
 * could be passing because `gate_staff` is unseeded, which looks exactly the same
 * from the front end.
 *
 * §F18 (1.19.0, #122) reaches the SAME criterion through a query loop's own item
 * rather than through a chain, and it inverts the reading instruction above: those
 * rows are VACUOUS logged out and are measured in the PRIVILEGED arm, because GB
 * clamps a non-publish post_status back to publish for anyone without
 * `read_private_posts`. F18.2 is the row that says so; see the note above the group.
 */
function bws_fixture_page_content_matrix_gate() {
	$sections = array();

	$sections[] = bws_fixture_gb_section( 'Fold F17 - the source gate: EXISTS + VISIBLE (ADR 0007)', array(
		bws_fixture_gb_row( 'F17.1/F17.2 gate_staff leads with a DRAFT and a PRIVATE staff post - logged out the first usable source is the third target (-> Grace); in the editor, as an administrator, the same wire reads the draft (-> Dana)', '{{content src:refs,gate_staff|use:key|key:name_first}}' ),
		bws_fixture_gb_row( 'F17.1b NON-VACUITY: the same path in list mode, so the row names every source that survived the gate (-> logged out: Grace alone; administrator: Dana, Paul, Grace)', '{{text src:refs,gate_staff|use:key|key:name_first|limit:0|sep:, }}' ),
		bws_fixture_gb_row( 'F17.3 EXISTS, not visible: stale_ref is plain meta holding a DELETED id ahead of a live one, and the dead id spends no limit budget, so limit:1 still reaches a real entity (-> Grace, for every viewer)', '{{text src:refs,stale_ref|use:key|key:name_first|limit:1}}' ),
		bws_fixture_gb_empty_row( 'F17.4/F17.5 STEPPING-STONE CUT: the chain routes through the draft, whose own reports_to IS published - logged out the chain is cut at that hop (-> EMPTY); as an administrator the same wire resolves it (-> Grace)', '{{content src:refs,via_draft;refs,reports_to|use:key|key:name_first}}' ),
		bws_fixture_gb_row( 'F17.6/F17.7 WHO IS ASKING, not who is logged in: the draft is owned by fixture-author, so THAT user reads it (-> Dana) while a different author-role user does not (-> Grace). Both arms are logged in; only the owner differs', '{{content src:refs,gate_staff|use:key|key:name_first}}' ),
		bws_fixture_gb_row( 'F17.8 TRASHED: trash_ref is plain meta naming a TRASHED post ahead of a live one. A trashed post EXISTS, so this is the visible half - and it is refused for EVERY viewer, so limit:1 reaches Grace here and in the editor alike (-> Grace, both)', '{{text src:refs,trash_ref|use:key|key:name_first|limit:1}}' ),
		bws_fixture_gb_row( 'F17.9 ATTACHMENT AS A SOURCE: hopping onto an image field reaches an attachment, whose stored status is the INTERNAL inherit - a gate reading that column raw drops it for logged-out visitors only. Same value in both arms (-> Fixture Photo)', '{{text src:refs,feature_image|use:title}}' ),
	) );

	// F18 — the gate's SECOND application site (#122). Same four staff singles as F17
	// and the same criterion, reached the other way: not through a chain the wire
	// states, but through the QUERY LOOP's own item. Scoped by post_name rather than
	// by id, so a reseed cannot silently repoint it.
	//
	// THESE ROWS ARE VACUOUS LOGGED OUT, AND THAT IS THE MEASUREMENT, not a fixture
	// fault. GB clamps a non-`publish` post_status back to `publish` for any viewer
	// without `read_private_posts` (class-query-loop.php / class-query-utils.php), so
	// a visitor's loop is handed one item and the unreadable three never arrive.
	// Measured 2026-08-28: the whole section renders identically with the gate call
	// deleted. The arm where it is NOT vacuous is a viewer who HAS that capability,
	// where all four items present and the pre-fix build printed TRISH — a trashed
	// row, which is the one status 1.18.0 promised resolves for nobody at all. F18.2
	// is what keeps the logged-out arm honest instead of looking like a passing test.
	$gate_loop_query = array(
		'post_type'      => 'staff',
		'post_name__in'  => array( 'gate-draft', 'gate-private', 'gate-public', 'gate-trashed' ),
		'post_status'    => array( 'publish', 'draft', 'private', 'trash' ),
		'orderby'        => 'post_name__in',
		'posts_per_page' => 4,
	);

	$sections[] = bws_fixture_gb_section( 'Fold F18 - the source gate on a QUERY LOOP item (#122)', array(
		bws_fixture_gb_query_loop(
			$gate_loop_query,
			'F18.1 THE LEAK ROW - a meta read off the loop item, whose post is a draft, a private, a published and a TRASHED staff single in that order. Logged out ONE line prints and the row proves nothing (-> Grace, gate or no gate - see F18.2). As an ADMINISTRATOR three print (-> Dana, Paul, Grace); the pre-fix build printed a fourth, Trish, off a TRASHED post: {{text key:name_first}}',
			'f18-1-loop-gate-leak'
		),
		bws_fixture_gb_query_loop(
			$gate_loop_query,
			'F18.2 WHY F18.1 IS VACUOUS LOGGED OUT - the loop index counts the items the QUERY presented, before any gate of ours. Logged out ONE line (-> 1): GB clamps post_status back to publish for a viewer without read_private_posts, so the unreadable three never reach the loop. As an administrator FOUR (-> 1, 2, 3, 4), which is the arm F18.1 and F18.3 are actually measured in: {{loop_index}}',
			'f18-2-loop-gate-count'
		),
		bws_fixture_gb_query_loop(
			$gate_loop_query,
			'F18.3 THE SAME GATE THROUGH THE try_ FAMILY - a slot with no source of its own takes the loop fallthrough and lands on the same read, so it must blank with it. Same two arms as F18.1 (-> Grace logged out; Dana, Paul, Grace as an administrator): {{try_text A:key(name_first)}}',
			'f18-3-loop-gate-try'
		),
	) );

	return implode( "\n\n", $sections );
}

/**
 * matrix-loops — the QUERY LOOP corpus (1.19.0; blueprint v16).
 *
 * The only fixture page whose loops iterate something that is not a post. A term
 * loop and a user loop are ONE mechanism with two item shapes, which is why they
 * share a page: splitting them would hide that, and the fix keys on the shape.
 *
 * WHAT THESE ROWS GUARD, AND IT USED TO BE THE BUG. Inside either loop, the
 * co-resident query extension supplies the loop item's id to
 * `generateblocks_dynamic_tag_id`, and GB does not pass a fallback type to that
 * filter — so the term or user id overrides our POST fallback and a bare tag of ours
 * read whatever post carried that id. Term ids and post ids collide on every
 * install. Since 1.19.0 a bare tag takes the loop ITEM's own kind instead, so each
 * group now reads the same datum three ways side by side and all three agree: a BARE
 * tag, an explicit source, and the query extension's own tag. A row that disagrees
 * with its neighbours is the leak coming back.
 *
 * THE BARE ROWS WERE SEEDED WRONG ON PURPOSE and their first snapshot baseline
 * recorded the leaked values, so the fix's diff was proof rather than assertion.
 * Measured on the reference site before and after: QL1.1 `Hello world!` →
 * `Uncategorized`, QL1.4 empty → the department names, QL2.1 `Sample Page`/empty →
 * the two author display names, QL2.4 a `/sample-page/` permalink → empty.
 *
 * BOTH SHAPES OF THE LEAK WERE HERE, and they looked unalike to a reader: one landed
 * on a real post and printed a plausible value from the wrong entity (QL1.1, QL2.1's
 * first item), the other landed on nothing and printed empty (QL1.4, and QL2.1's
 * second item, whose user id no post carries). Both now print the loop's own entity,
 * so both are ordinary inline rows; QL2.4 is the ONE row still expected empty and
 * keeps the split-label form, for the reason bws_fixture_gb_empty_row() states.
 *
 * The USER group has two reads, not three, and says so in a row of its own. There
 * is no explicit user source token today — user entities are reachable only
 * ambiently, on an author archive (context matrix C3) — so the middle read cannot
 * be written, and the absence IS the finding: closing the bare row is what makes a
 * user readable inside a loop at all.
 *
 * QL3 IS NOT THE LEAK. It rides this page because it needs a term query loop and
 * nothing else has one — see its own preamble.
 *
 * Requires the query extension to be ACTIVE (env-versions.php declares it required,
 * verify.php fails without it). Absent, every loop here renders nothing at all and
 * the page reads as broken rather than as three empty groups.
 */
function bws_fixture_page_content_matrix_loops() {
	$sections = array();

	// QL1 — the leak, term shape. The three reads are inside ONE loop item, so each
	// term prints wrong/right/right adjacent rather than three groups a reader has
	// to align by eye.
	//
	// THE LOOP IS OVER `category`, RESTRICTED TO THE DEFAULT TERM, because that is
	// where the collision is GUARANTEED: WordPress creates Uncategorized as term 1
	// and "Hello world!" as post 1 on every install, so the leaked read lands on a
	// real post and prints a title from the wrong entity. That is the shape the
	// finding is about, and it is what was measured. Restricted by SLUG rather than
	// by id: the id is what makes the collision, but writing it into the query would
	// make this fixture depend on the number instead of on the install rule. The
	// blueprint's own `department` terms cannot serve here — their ids are whatever
	// the seed produced (6/7/8 on the reference site) and no post carries them, so
	// the leak lands on nothing. QL1.4 is that second shape, deliberately kept.
	//
	// QL1.3 uses the extension's ARCHIVE URL tag rather than its title tag on
	// purpose: we register a `term_title` of our own, so that name is a registration
	// collision (spec D4) and which plugin answers depends on load order. This row
	// exists to show a third-party read landing on the loop's term, not to measure
	// whose registration won.
	$sections[] = bws_fixture_gb_section( 'Loops QL1 - a query loop over TERMS: the id leak', array(
		bws_fixture_gb_query_loop_blocks(
			array(
				'taxonomy'       => 'category',
				'slug'           => 'uncategorized',
				'posts_per_page' => 5,
				'orderby'        => 'name',
				'order'          => 'ASC',
				'hide_empty'     => false,
			),
			bws_fixture_gb_row( 'QL1.1 BARE tag, and the row the whole page exists for (-> the loop term name, matching the row under it; before item-shape recognition it rendered the post that shares the term id, which on a WordPress install is the first post)', '{{title}}' )
				. "\n\n" . bws_fixture_gb_empty_row(
					// D8/FW-39 (v20): `term` DECLARING a pinning argument moved this row's
					// answer. An EXPLICIT `src:term` with no argument now REFUSES at the
					// factory seam rather than falling through to resolve_id()'s own
					// loop-aware detection -- the same refusal a hand-typed, argument-less
					// PIN gets, because the wire cannot tell the two intents apart. Before
					// v20 this read the SAME loop term QL1.1 does ("correct today" was the
					// row's own label); a MEASURED, DELIBERATE choice (not an oversight) --
					// D8's literal rule was kept over D2's narrower equivalence claim once the
					// conflict surfaced here. See CONTEXT.md I15's fifth shape.
					'QL1.2 the SAME read with an EXPLICIT `src:term` -- EMPTY since v20 (was the loop term name through 1.20.0-pre; D8 now refuses an argless declaring root unconditionally, even where resolve_id() would have found the loop\'s own term)',
					'{{title src:term}}'
				)
				. "\n\n" . bws_fixture_gb_row( 'QL1.3 the query extension own term tag, correct today (-> the loop term archive URL)', '{{term_archive_url}}' )
				// QL1.5 WAS HERE and was the term_* family reading this loop's term through
				// TaxonomyTerm::resolve_id(), beside QL1.6 reading it through
				// bws_resolve_base_source(). The family is gone (FW-129) and that route with
				// it, so the row was deleted rather than rewritten -- its base spelling IS
				// QL1.6, which was already sitting under it.
				//
				// QL1.6 keeps the whole job. A query loop is the one context `render-tag`
				// cannot fake at any flag combination -- the loop hands its row's term down
				// through GB's `generateblocks_dynamic_tag_id` filter, not through the
				// queried object -- so nothing off this page stands under the loop-item
				// classification path, and QL1.1 above is the only other route to the same
				// term. Two routes, one term, and they must agree.
				. "\n\n" . bws_fixture_gb_row( 'QL1.6 the SAME loop term as QL1.1 through the text tag (-> the loop term name; QL1.1 takes the loop item as a bare title, this takes it through the use:title absorb seam, and the two must agree)', '{{text use:title}}' ),
			'ql1-term-loop-leak',
			'WP_Term_Query'
		),
		// The same leak with nothing to land on. Kept because the two shapes failed
		// differently for a reader: QL1.1 printed a plausible value from the wrong
		// entity, this one printed nothing at all and read like a tag that declined.
		// Both were the id leak, and both flipped to the term name together.
		bws_fixture_gb_query_loop_blocks(
			array(
				'taxonomy'       => 'department',
				'posts_per_page' => 10,
				'orderby'        => 'name',
				'order'          => 'ASC',
				'hide_empty'     => true,
			),
			bws_fixture_gb_row( 'QL1.4 the SAME bare tag on fixture terms whose ids no post carries (-> the loop term name, matching the row under it; before item-shape recognition it rendered nothing at all, which was the leak with nowhere to land)', '{{title}}' )
				// NON-VACUITY switched off `{{title src:term}}` in v20 (FW-39): that
				// explicit-source read is what D8 now REFUSES unconditionally (see QL1.2's
				// own note above), so it can no longer prove the loop ran -- refusing and
				// "the loop never rendered this section" would read identically. The query
				// extension's OWN term tag (already proven independent, QL1.3) takes over
				// the same non-vacuity role for this SECOND loop.
				. "\n\n" . bws_fixture_gb_row( 'QL1.4b NON-VACUITY for the row above, and the proof the loop ran (-> the loop term archive URL)', '{{term_archive_url}}' ),
			'ql1-term-loop-no-collision',
			'WP_Term_Query'
		),
	) );

	// QL2 — the leak, user shape. Same mechanism, and the rows are deliberately the
	// same three positions so the two groups read as one finding.
	//
	// role__in rather than ids: the two author-role fixture users are stable by
	// role and display name, while their ids are whatever the seed order produced.
	//
	// QL2.1 was a split-label row while it leaked, because the expectation differed
	// per loop item — it printed for one user and vanished for the next, which reads
	// as a broken fixture on the second. It prints for every user now, so it is an
	// ordinary inline row. QL2.4 keeps the split-label form and is the only row on
	// this page still expected empty.
	$sections[] = bws_fixture_gb_section( 'Loops QL2 - a query loop over USERS: the same leak, second item shape', array(
		bws_fixture_gb_query_loop_blocks(
			array(
				'role__in'       => array( 'author' ),
				'posts_per_page' => 5,
				'orderby'        => 'display_name',
				'order'          => 'ASC',
			),
			bws_fixture_gb_row( 'QL2.1 BARE tag, the user shape of the row QL1.1 is (-> the loop user display name, matching QL2.3 under it; before item-shape recognition it rendered the post that shares the user id, or nothing where no post carried it)', '{{title}}' )
				. "\n\n" . bws_fixture_gb_text_block( 'QL2.2 NO FIRST-PARTY EQUIVALENT EXISTS - there is no explicit user source token, so the middle read of QL1 cannot be written here. Reaching a user ambiently inside a loop is exactly what QL2.1 now does.', 'ql2-2-absence' )
				. "\n\n" . bws_fixture_gb_row( 'QL2.3 the query extension own user tag, correct throughout (-> the loop user display name)', '{{user_display_name}}' )
				. "\n\n" . bws_fixture_gb_empty_row( 'QL2.4 a URL read leaked the same way and is the one row that does NOT become correct, expect EMPTY (-> nothing: the loop user IS recognized now, and a user has no permalink of ours to give - a deferred author analog reached by a new route, not a regression; before item-shape recognition it rendered an unrelated post permalink)', '{{permalink}}' ),
			'ql2-user-loop-leak',
			'WP_User_Query'
		),
	) );

	// QL3 — NOT the leak. `{{term_count}}` on an empty term returns a bare '0', the
	// fourth tag NOT ours measured reaching the falsy-replacement guard in
	// includes/hooks.php and the only one that could not be pinned before this page:
	// pinning it needs a term query loop, and nothing else in the blueprint has one.
	//
	// QL3.2 inlines its tag rather than splitting the label, which is the T5.4 idiom
	// and deliberate: the row disappearing IS the signal, and QL3.1 beside it keeps
	// the term visible so a reader can see WHICH row went.
	//
	// QL3.1 IS NOW EMPTY, since 1.20.0 (FW-39, D8) — the SAME cause as QL1.2 above,
	// and left UNFIXED here rather than given QL1.4b's fix, for a reason worth
	// recording. `term` now declares a pinning argument, so this row's explicit,
	// argument-less `src:term` REFUSES at the factory seam instead of reaching the
	// loop-aware TaxonomyTerm::resolve_id() it relied on, and GB hides a text block
	// whose tag resolves empty — taking this row's own label down with it, silently.
	//
	// `{{term_archive_url}}` — QL1.4b's OWN fix for the identical shape — was TRIED
	// here first and does NOT carry over: this is the SECOND `department`-taxonomy
	// WP_Term_Query loop on this page (QL1.4's is the first), and GBQE's own
	// get_term_archive_url() (gb-query-enhancements/includes/Dynamic_Tags.php,
	// read 2026-09-08) additionally requires `Utils::get_key( $loop_item,
	// 'taxonomy' )`, which comes back empty for every item of this SECOND
	// same-taxonomy loop while the id getter `{{term_count}}` also uses (and QL3.2
	// proves resolves correctly per item here) does not. Bare `{{title}}` — OUR
	// OWN item-shape recognition, proven correct in a term loop by QL1.1/QL1.4 —
	// was tried too and empties identically, so whatever GBQE's second-loop gap
	// is, it is not confined to GBQE's own tags. Left as a discovered, unexplained
	// GBQE second-same-taxonomy-loop gap rather than chasing a third tag; QL3.2's
	// own counts (6, 6, 3, 0) remain the non-vacuity control, though they can no
	// longer disambiguate WHICH staffed department a tied count (6, 6) belongs to.
	//
	// `hide_empty` OFF here, which is what reaches the unstaffed Workshop term at
	// all. The staffed departments loop with it and are the non-vacuity control: a
	// zero beside real counts is the guard working, while a column of nothing is a
	// loop that did not run. What the guard applies to is decided at the guard.
	$sections[] = bws_fixture_gb_section( 'Loops QL3 - a preserved zero in a term loop (not the leak)', array(
		bws_fixture_gb_query_loop_blocks(
			array(
				'taxonomy'       => 'department',
				'posts_per_page' => 10,
				'orderby'        => 'name',
				'order'          => 'ASC',
				'hide_empty'     => false,
			),
			bws_fixture_gb_empty_row( 'QL3.1 the identity for the count beside it, EMPTY since 1.20.0 (FW-39, D8) — see the note above; was `Sales`/`Support`/`Warehouse`/`Workshop` through 1.20.0-pre', '{{title src:term}}' )
				. "\n\n" . bws_fixture_gb_row( 'QL3.2 count (expect real counts for the staffed departments and a bare 0 for Workshop, which is assigned to no post; this whole row goes with the zero if the guard stops covering the tag)', '{{term_count}}' ),
			'ql3-term-count-zero',
			'WP_Term_Query'
		),
	) );


	// QL4 / QL5 — NESTED loops, both directions. What every group above tests is a
	// loop standing on its own; these two test what a loop item's context does to the
	// loop INSIDE it, which is the one thing no unit harness can reach. The factory's
	// precedence is already pinned pure (traversal-pipeline-test.php "V1 loop item
	// wins over ambient term"); what is NOT pure is what WordPress and GB actually put
	// in $instance->context when loops nest, since block context is inherited and the
	// co-resident extension plants termId/userId AND a post-shaped postId on every
	// item (docs/coresident/gb-query-enhancements.md).
	//
	// THE TWO CORPORA ARE THE SAME PAIR, MIRRORED, and that is the whole design: the
	// #85 contrast pair carries one department each (Fixture Root Entity → Sales,
	// Fixture Ref Target → Warehouse), so QL4 walks term → staff and QL5 walks staff →
	// term over the same two links in opposite directions. Every expected value is
	// therefore DISTINCT from every other on the page, and a nested read that leaked
	// its container prints THE SAME VALUE TWICE rather than a plausible near-miss. A
	// corpus of equal values would pass whichever entity the inner loop resolved.
	//
	// QL5's outer loop is restricted by post_name rather than by id, the QL1.1 rule:
	// the ids are whatever the seed produced, the names are the blueprint's.
	//
	// The inner queries use the extension's own 'current' token in both directions —
	// tax_query terms for QL4, object_ids for QL5 — so these rows also happen to be
	// the only fixture exercising that substitution at all. It rides
	// generateblocks_query_wp_query_args, which GB skips entirely under inheritQuery;
	// neither block here sets that attribute and neither should gain one.
	$sections[] = bws_fixture_gb_section( 'Loops QL4 - a POST query nested inside a TERM query loop', array(
		bws_fixture_gb_query_loop_blocks(
			array(
				'taxonomy'       => 'department',
				'slug'           => array( 'sales', 'warehouse' ),
				'posts_per_page' => 5,
				'orderby'        => 'name',
				'order'          => 'ASC',
				'hide_empty'     => false,
			),
			bws_fixture_gb_row( 'QL4.1 the OUTER term item, beside the nested query (-> Sales then Warehouse; proves the outer loop ran and that nesting did not move its own reads)', '{{title}}' )
				. "\n\n" . bws_fixture_gb_query_loop_blocks(
					array(
						'post_type'      => array( 'staff' ),
						'posts_per_page' => 5,
						'orderby'        => 'title',
						'order'          => 'ASC',
						'tax_query'      => array(
							array(
								'taxonomy'        => 'department',
								'terms'           => array( 'current' ),
								'operator'        => 'IN',
								'includeChildren' => false,
							),
						),
					),
					bws_fixture_gb_row( 'QL4.2 THE ASSERTION - a bare tag in the INNER post loop reads that loop item, not the term it is nested inside (-> Fixture Root Entity under Sales, Fixture Ref Target under Warehouse; the outer department name repeated here would be the inherited-context leak)', '{{title}}' ),
					'ql4-inner-post-loop'
				),
			'ql4-outer-term-loop',
			'WP_Term_Query'
		),
	) );

	// QL5 — the inverse, and NOT a duplicate of QL4. The threat is different: the outer
	// post loop has called the_post(), so get_the_ID() inside the inner term loop
	// returns a REAL, PLAUSIBLE post. QL4's container is a term, which no post-shaped
	// fallback can answer with. A regression here therefore prints a staff name where a
	// department belongs — a value that looks like working output — while the same
	// regression in QL4 prints something obviously wrong.
	$sections[] = bws_fixture_gb_section( 'Loops QL5 - a TERM query nested inside a POST query loop', array(
		bws_fixture_gb_query_loop_blocks(
			array(
				'post_type'      => array( 'staff' ),
				'post_name__in'  => array( 'fixture-ref', 'fixture-root' ),
				'posts_per_page' => 5,
				'orderby'        => 'title',
				'order'          => 'ASC',
			),
			bws_fixture_gb_row( 'QL5.1 the OUTER post item, beside the nested query (-> Fixture Ref Target then Fixture Root Entity; the non-vacuity control, and the reason the inner values below are crossed against QL4 rather than repeated)', '{{title}}' )
				. "\n\n" . bws_fixture_gb_query_loop_blocks(
					array(
						'taxonomy'       => 'department',
						'object_ids'     => array( 'current' ),
						'posts_per_page' => 5,
						'orderby'        => 'name',
						'order'          => 'ASC',
						'hide_empty'     => false,
					),
					bws_fixture_gb_row( 'QL5.2 THE ASSERTION - a bare tag in the INNER term loop reads that term, not the post it is nested inside (-> Warehouse under Fixture Ref Target, Sales under Fixture Root Entity; the outer staff name repeated here would be the live get_the_ID() fallback winning)', '{{title}}' ),
					'ql5-inner-term-loop',
					'WP_Term_Query'
				),
			'ql5-outer-post-loop'
		),
	) );

	// QL6 — a SPELLED source inside a post loop. `src:site` names the options page, so the
	// loop item must not answer for it. The staff items carry no `org_party_datetime`, so a
	// read that let the loop post outrank the option renders each item EMPTY; the datetime
	// matrix's §D5.8 is this row. The repeater-row half is QL6.2 on matrix-repeaters; the
	// term-archive half is §D5.7, render-tag only.
	$sections[] = bws_fixture_gb_section( 'Loops QL6 - a site-sourced date inside a POST query loop', array(
		bws_fixture_gb_query_loop(
			array( 'post_type' => 'staff', 'posts_per_page' => 2, 'orderby' => 'title', 'order' => 'ASC' ),
			'QL6.1 (expect September 20, 2030 6:00 PM on BOTH items - the options page, never the looped staff post): {{datetime_single src:site|key:org_party_datetime}}',
			'ql6-1-site-datetime-in-post-loop'
		),
	) );

	// QL7 — a chain that reaches NOTHING inside a post loop prints its fallback, never the
	// looped post's own field. Tom reports to Jane and Jane reports to no one, so
	// `refs,reports_to` is empty on Jane and Jane's own number on Tom: a leak prints Jane's
	// number on HER row too. Tom carries the only staff feature_image, and the second-degree
	// chain is empty on both items, so a leaked image is Tom's own photo on his row.
	$ql7_mgr = 'src:refs,reports_to|use:key|key:main_line';
	$ql7_img = 'src:refs,reports_to;refs,reports_to|use:key|key:feature_image|as:url';
	$sections[] = bws_fixture_gb_section( 'Loops QL7 - a source chain that reaches nothing inside a POST query loop', array(
		bws_fixture_gb_query_loop_blocks(
			array(
				'post_type'      => array( 'staff' ),
				'post_name__in'  => array( 'jane-partner', 'tom-associate' ),
				'posts_per_page' => 2,
				'orderby'        => 'title',
				'order'          => 'ASC',
			),
			bws_fixture_gb_row( 'QL7.1 CONTROL - the loop item (-> Jane Partner, then Tom Associate)', '{{title}}' )
				. "\n\n" . bws_fixture_gb_empty_row( 'QL7.2 the manager\'s number (-> EMPTY under Jane, who reports to no one; (555) 200-3000 under Tom. Jane\'s own (555) 200-3000 under Jane is the leak)', '{{content ' . $ql7_mgr . '}}' )
				. "\n\n" . bws_fixture_gb_row( 'QL7.3 the same with a fallback (-> (no manager) under Jane; (555) 200-3000 under Tom)', '{{content ' . $ql7_mgr . '|fallback:(no manager)}}' )
				. "\n\n" . bws_fixture_gb_empty_row( 'QL7.4 the manager\'s manager\'s photo URL (-> EMPTY on both; Tom\'s own photo under Tom is the leak)', '{{image ' . $ql7_img . '}}' )
				. "\n\n" . bws_fixture_gb_empty_row( 'QL7.5 try_content, the same read as QL7.2 (-> EMPTY under Jane; (555) 200-3000 under Tom)', '{{try_content ' . $ql7_mgr . '}}' )
				. "\n\n" . bws_fixture_gb_empty_row( 'QL7.6 try_image, the same read as QL7.4 (-> EMPTY on both)', '{{try_image ' . $ql7_img . '}}' )
				. "\n\n" . bws_fixture_gb_empty_row( 'QL7.7 CONTROL - the text tag, which never leaked (-> EMPTY under Jane; (555) 200-3000 under Tom)', '{{text ' . $ql7_mgr . '}}' ),
			'ql7-empty-chain-in-post-loop'
		),
	) );
	return implode( "\n\n", $sections );
}

/**
 * matrix-pinned-roots — PINNED ENTITY ROOTS corpus (v20, FW-39, §F20 + §F21).
 *
 * The whole point of a pin is that it resolves the SAME wherever it is authored, so this
 * page's own field values are deliberately unlike the pinned entities' ("Matrix: Pinned
 * Entity Roots" the page title, "Sales" / "Tom Associate" / "Jane Partner" the pinned
 * answers) — a row that happened to match ambient content would pass whether the pin
 * resolved or not.
 *
 * The Sales department term's and Tom's staff post's real ids are resolved at BUILD TIME
 * (bws_fixture_seeded_term_id() / bws_fixture_seeded_post_id()), never hand-typed: a pin
 * is authored by ID (D9), and a fresh install's ids are not guaranteed to land on any
 * particular number.
 *
 * §F21 (FW-39 ticket 03) reuses EXISTING staff fixture state — `staff-tom-associate`'s own
 * `reports_to` (-> `staff-jane-partner`, v7) — rather than seeding anything new: `post`'s
 * pinning offering needed no new manifest data to demonstrate, only a wire and a page to
 * show it on, unlike `dept_lead` above which v20 added purpose-built.
 *
 * @return string
 */
function bws_fixture_page_content_matrix_pinned_roots() {
	$sales_id = function_exists( 'bws_fixture_seeded_term_id' ) ? bws_fixture_seeded_term_id( 'sales', 'department' ) : false;
	$tom_id   = function_exists( 'bws_fixture_seeded_post_id' ) ? bws_fixture_seeded_post_id( 'tom-associate', 'staff' ) : false;
	// F22.6 pins the page that OWNS the `team_members` repeater, so a `rows` step can run
	// off a pin from a page that is not that one. Resolved the same way, for the same reason.
	$meta_id  = function_exists( 'bws_fixture_seeded_post_id' ) ? bws_fixture_seeded_post_id( 'matrix-post-meta', 'page' ) : false;
	if ( ! $sales_id || ! $tom_id || ! $meta_id ) {
		// Either seed is missing (a partial/out-of-order seed run) — render a single
		// visible flag rather than a page of tags naming a bogus id, which would
		// misreport as "the pin doesn't resolve" instead of "reseed first".
		return bws_fixture_gb_text_block(
			'PINNED-ROOTS FIXTURE ERROR: the "sales" department term, the "tom-associate" staff post or the "matrix-post-meta" page was not found. Reseed terms + staff + pages before this page.',
			'pinned-roots-missing-term'
		);
	}

	$sections = array();

	$sections[] = bws_fixture_gb_section( 'F20 - a PINNED TERM resolves the same wherever it is authored', array(
		bws_fixture_gb_row( "F20.1 base tag pinned at term,{$sales_id} (-> Sales)", "{{text src:term,{$sales_id}|use:title}}" ),
		bws_fixture_gb_row( 'F20.2 the ambient contrast, same key, no root (-> Matrix: Pinned Entity Roots, THIS page)', '{{text use:title}}' ),
		bws_fixture_gb_empty_row( 'F20.3 bare `src:term`, no argument - D2/D8 refusal, hand-wire only (nothing offers this in the UI) - EMPTY, never the page\'s own entity', '{{text src:term|use:title}}' ),
		bws_fixture_gb_empty_row( 'F20.4 pinned at a term id that does not exist - EMPTY, a deleted pin does not fall back either', '{{text src:term,999999|use:title}}' ),
		bws_fixture_gb_row( "F20.5 the SAME pin inside a try_ attempt (-> Sales)", "{{try_text A:src(term,{$sales_id});use(title)}}" ),
		bws_fixture_gb_row(
			"F20.6 the SAME pin composed inside a join with the ambient title (-> Sales / Matrix: Pinned Entity Roots)",
			"{{join mode:template|A:src(term,{$sales_id});use(title)|B:src(current);use(title)|format:%A / %B}}"
		),
		// D3 - a RELATIONSHIP STEP running OFF a pinned term root. `dept_lead` (v20) and
		// `dept_liaison` (v30) are the term-meta fields in the blueprint that resolve a
		// POST reference, so this is the only page that can express "the term this page is
		// pinned to, then hop to a post" rather than the reverse (a post hopping INTO a term).
		bws_fixture_gb_row( "F20.7 a relationship step off the pinned root (-> Tom Associate, the Sales dept_lead)", "{{text src:term,{$sales_id};refs,dept_lead|use:title}}" ),
		bws_fixture_gb_row( "F20.8 the same step through a single post_object field storing a bare post id (-> Jane Partner, the Sales dept_liaison)", "{{text src:term,{$sales_id};refs,dept_liaison|use:title}}" ),
	) );

	$sections[] = bws_fixture_gb_section( 'F21 - a PINNED POST resolves the same wherever it is authored (FW-39 ticket 03)', array(
		bws_fixture_gb_row( "F21.1 base tag pinned at post,{$tom_id} (-> Tom Associate)", "{{text src:post,{$tom_id}|use:title}}" ),
		bws_fixture_gb_row( 'F21.2 the ambient contrast, same key, no root (-> Matrix: Pinned Entity Roots, THIS page)', '{{text use:title}}' ),
		bws_fixture_gb_empty_row( 'F21.3 bare `src:post`, no argument - D2/D8 refusal, hand-wire only (nothing offers this in the UI) - EMPTY, never the page\'s own entity', '{{text src:post|use:title}}' ),
		bws_fixture_gb_empty_row( 'F21.4 pinned at a post id that does not exist - EMPTY, a deleted pin does not fall back either', '{{text src:post,999999|use:title}}' ),
		bws_fixture_gb_row( "F21.5 the SAME pin inside a try_ attempt (-> Tom Associate)", "{{try_text A:src(post,{$tom_id});use(title)}}" ),
		bws_fixture_gb_row(
			"F21.6 the SAME pin composed inside a join with the ambient title (-> Tom Associate / Matrix: Pinned Entity Roots)",
			"{{join mode:template|A:src(post,{$tom_id});use(title)|B:src(current);use(title)|format:%A / %B}}"
		),
		// D3 - a RELATIONSHIP STEP running OFF a pinned POST root, the twin of F20.7 in
		// the other direction (a post hopping to another post rather than a term hopping
		// to one) - `reports_to` is Tom's existing staff->staff link (v7), reused rather
		// than seeded new: pinning `post` needed no purpose-built state to demonstrate.
		bws_fixture_gb_row( "F21.7 a relationship step off the pinned root (-> Jane Partner, Tom's reports_to)", "{{text src:post,{$tom_id};refs,reports_to|use:title}}" ),
	) );

	// F22 (FW-39 ticket 04) - STEPS off a pinned root. F20.7/F21.7 above are the ONE-STEP
	// half and are not repeated here; these add the two-step chains, the same chain in all
	// three containers, and the step the engine refuses.
	$two_step = "src:term,{$sales_id};refs,dept_lead;refs,reports_to";
	$sections[] = bws_fixture_gb_section( 'F22 - STEPS run off a pinned root, exactly as off any other root (FW-39 ticket 04)', array(
		bws_fixture_gb_row( "F22.1 TWO steps off the pin: Sales -> its dept_lead (Tom) -> Tom's reports_to (-> Jane Partner)", "{{text {$two_step}|use:title}}" ),
		// The literal D3 shape, term -> post -> term. `access_tier` and NOT
		// `department`: jane and tom carry no department terms (F9.3), so that taxonomy
		// would render empty here for a reason having nothing to do with pins.
		bws_fixture_gb_row( "F22.2 the D3 shape term->post->term: the pin, its dept_lead, then that post's visibility terms (-> All Users)", "{{text src:term,{$sales_id};refs,dept_lead;terms,access_tier|use:title}}" ),
		bws_fixture_gb_row( "F22.3 the SAME two-step chain inside a try_ attempt (-> Jane Partner, identical to F22.1)", "{{try_text A:src(term,{$sales_id};refs,dept_lead;refs,reports_to);use(title)}}" ),
		bws_fixture_gb_row(
			"F22.4 the SAME two-step chain inside a join slot, composed with the ambient title (-> Jane Partner / Matrix: Pinned Entity Roots)",
			"{{join mode:template|A:src(term,{$sales_id};refs,dept_lead;refs,reports_to);use(title)|B:src(current);use(title)|format:%A / %B}}"
		),
		// THE REFUSED STEP: a `terms` step off a TERM source renders nothing, whether that
		// term came from a pin or from anywhere else. What decides that is not this file's
		// to state - see BWS_TRAVERSAL_STEP_INPUT_KINDS in traversal-pipeline.php. Hand-wire
		// only: the editor does not offer this step off a term-kind root.
		bws_fixture_gb_empty_row( 'F22.5 a `terms` step off the pinned TERM root - EMPTY: there is no term-to-term edge, and F20.1 already proves the pin itself resolves', "{{text src:term,{$sales_id};terms,department|use:title}}" ),
		// ...and its NON-VACUITY partner: the same step type off a pinned POST root DOES
		// run. Without this row, F22.5 reads identically to "the terms step is broken".
		bws_fixture_gb_row( "F22.5b the SAME step type off a pinned POST root (-> All Users) - F22.5 is a KIND refusal, not a broken step", "{{text src:post,{$tom_id};terms,access_tier|use:title}}" ),
		// A `rows` step off a pin, shown through {{table}} because that is the container
		// that ASSEMBLES a row into cells - the base/join/try_ arms read one key per row
		// (F9.5/F10.4) rather than tabulating. The pinned page is matrix-post-meta, which
		// OWNS the repeater; this page does not.
		bws_fixture_gb_block_host_row( "F22.6 a `rows` step off a pinned POST root: the team_members repeater read off matrix-post-meta, from this page (-> 2-row table: Alice Adams/Engineering, Bob Brown/Operations)", "{{table src:post,{$meta_id};rows,team_members|A:header(Name);key(name)|B:header(Role);key(role)}}" ),
	) );

	return implode( "\n\n", $sections );
}

/**
 * Page content: matrix-repeaters (page-matrix-repeaters).
 *
 * Split axis is REPEATER DEPTH, not source-state: the rows read the `duty_roster`
 * repeater seeded on this page, and what separates them is how many `rows` steps the
 * chain takes; F23.9 reads the page's `duty_log` Flexible Content field instead. The
 * visible half of fold-test-matrix.md §F23.
 *
 * WHY A PAGE OF ITS OWN, when the repeater corpus otherwise lives on matrix-post-meta.
 * The nested read is a TWO-STEP chain, and on a page carrying every family's state a
 * failed second step still meets something that answers; here the page holds no other
 * family's state, so an unexpected value has one possible source. It also keeps the field the
 * chain-step control is driven against openable in the editor without loading the ~380
 * blocks matrix-post-meta carries.
 *
 * WHAT THIS PAGE TAKES OVER. §F9c.4 states a repeater source from inside a repeater row
 * — a nested read by construction — and passes by finding NOTHING, because until this
 * blueprint no post carried a repeater inside a repeater. A miss reads identically
 * whether the nested read works or is broken, so these rows are the ones that say it
 * works; F9c.4 keeps its own job, which is that the two arrival routes stay apart.
 *
 * The ORDER is the assertion in F23.1/F23.2: the seeded days interleave across the two
 * parent rows (Mon/Thu, then Tue/Fri), so a read reaching only the first parent, or
 * flattening the parents together, prints a different sequence rather than the same one.
 */
function bws_fixture_page_content_matrix_repeaters() {
	$sections = array();

	$sections[] = bws_fixture_gb_section( 'Fold F23 - a GENUINE nested repeater (row inside a row)', array(
		// The non-vacuity control. This page holds repeating fields and nothing else, so
		// without a row that reads the page itself, a page rendering no dynamic tags at
		// all would look exactly like a nested read returning nothing.
		bws_fixture_gb_row( 'F23.0 the ambient control: this page renders our tags at all (-> Matrix: Nested Repeaters)', '{{text use:title}}' ),
		bws_fixture_gb_row( 'F23.1 THE nested read: two rows steps, inner sub-field, document order across BOTH parents (-> Monday, Thursday, Tuesday, Friday)', '{{text src:rows,duty_roster;rows,shifts|use:key|key:shift_day|limit:0}}' ),
		bws_fixture_gb_row( 'F23.2 the same chain on the OTHER inner sub-field, so a read returning the row rather than the named cell cannot pass on one key (-> 8am to 4pm, 10am to 6pm, 7am to 3pm, 12pm to 8pm)', '{{text src:rows,duty_roster;rows,shifts|use:key|key:shift_hours|limit:0}}' ),
		bws_fixture_gb_row( 'F23.3 the list seam slices ACROSS the parent boundary: three of the four inner rows, which is both of the first parent and one of the second (-> Monday, Thursday, Tuesday)', '{{text src:rows,duty_roster;rows,shifts|use:key|key:shift_day|limit:3}}' ),
		bws_fixture_gb_row( 'F23.4 the ONE-step control: the outer repeater on its own, so an empty F23.1 separates "the second step" from "the repeater" (-> Priya Raman, Luis Ortega)', '{{text src:rows,duty_roster|use:key|key:member|limit:0}}' ),
		bws_fixture_gb_empty_row( 'F23.5 a nested repeater the rows do NOT carry - the shape F9c.4 has been passing on, here beside a nested read that works (-> EMPTY)', '{{text src:rows,duty_roster;rows,nope|use:key|key:shift_day|limit:0}}' ),
		bws_fixture_gb_row( 'F23.6 the try_ slot spelling of F23.1, which is the container F9c.4 states its claim in (-> the SAME four days)', '{{try_text A:src(rows,duty_roster;rows,shifts);use(key);key(shift_day);limit(0)}}' ),
		bws_fixture_gb_row( 'F23.7 a date read off a NESTED row honors the d/m/Y return format of the sub-field (-> 04/03/2030, 07/03/2030, 05/03/2030, 08/03/2030; a read that ignored it prints April 3, July 3, May 3, August 3)', '{{datetime src:rows,duty_roster;rows,shifts|key:shift_date|limit:0}}' ),
		bws_fixture_gb_empty_row( 'F23.8 a refs step off a NESTED row refuses a Taxonomy sub-field (-> EMPTY, never Wrong Post: shares the Support department id)', '{{text src:rows,duty_roster;rows,shifts;refs,shift_team|use:title|limit:0}}' ),
		bws_fixture_gb_row( 'F23.9 a date read off a FLEXIBLE CONTENT row honors the return format of its own layout (-> 04/03/2030, 2030.05.06; a read that ignored the d/m/Y layout prints April 3)', '{{datetime src:rows,duty_log|key:log_date|limit:0}}' ),
	) );

	// QL6.2 is NOT a depth row. It rides this page because it needs a repeater query loop
	// and `duty_roster` is the one repeater no other row on its page competes with; it is
	// the repeater-row half of loop-test-matrix.md §QL6 (QL6.1, the post-loop half, is on
	// matrix-loops). The rows carry no `org_party_datetime`, so a row answering for the
	// option renders each item EMPTY.
	$sections[] = bws_fixture_gb_section( 'Loops QL6 - a site-sourced date inside a REPEATER query loop', array(
		bws_fixture_gb_post_meta_loop(
			'duty_roster',
			'QL6.2 (expect September 20, 2030 6:00 PM on BOTH rows - the options page, never the repeater row): {{datetime_single src:site|key:org_party_datetime}}',
			'ql6-2-site-datetime-in-repeater-loop'
		),
	) );

	return implode( "\n\n", $sections );
}

/**
 * Page content: matrix-self-excerpt (page-matrix-self-excerpt), content-test-matrix.md CT10.
 *
 * Every row reads THIS page's excerpt from inside this page's own content, and the page
 * carries no manual excerpt, so WordPress builds the excerpt by rendering the page's blocks
 * and each tag re-enters itself (#180). Before the guard this page's front end died on the
 * first row. Kept to a few rows on purpose: the generated excerpt is made of the page's whole
 * text, so every added row lengthens every other row's expected string. No `seeded_post_id`
 * lookup: the rows read the ambient page.
 */
function bws_fixture_page_content_matrix_self_excerpt() {
	return bws_fixture_gb_section( 'Self excerpt CT10 - a page reading its own generated excerpt (#180)', array(
		bws_fixture_gb_row( 'CT10.1 bare use:excerpt (-> the generated excerpt: the heading, then the CT10.2 row with its fallback)', '{{content use:excerpt}}' ),
		bws_fixture_gb_row( 'CT10.2 use:excerpt with a fallback (-> same as CT10.1; the blocked inner read prints the fallback)', '{{content use:excerpt|fallback:No excerpt available}}' ),
		bws_fixture_gb_row( 'CT10.3 try_content, slot A reads the excerpt (-> same as CT10.1)', '{{try_content A:use(excerpt)}}' ),
	) );
}

/**
 * Page content: matrix-media-root (page-matrix-media-root), media-root-test-matrix.md.
 *
 * Split axis is WHAT THE ROOT NAMES (FW-197): `src:media,<ID>` against an image attachment,
 * a non-image attachment with and without a thumbnail of its own, and the four ways it
 * resolves nothing, then the same root on a tag that is not `{{image}}`. The attachments
 * are the pinned ids manifest.php seeds (900003 fixture-photo; 900004 alice; 900005 bob;
 * 900006 a PDF; 900007 an audio file carrying alice's photo as its thumbnail; 900008 an
 * audio file with none). Every refusal row states the SAME fallback (bob's photo, 900005),
 * so "the root resolved nothing" prints a value and cannot read as a missing fixture.
 */
function bws_fixture_page_content_matrix_media_root() {
	$sections = array();
	$self_id  = function_exists( 'bws_fixture_seeded_post_id' ) ? (int) bws_fixture_seeded_post_id( 'matrix-media-root', 'page' ) : 0;
	$meta_id  = function_exists( 'bws_fixture_seeded_post_id' ) ? (int) bws_fixture_seeded_post_id( 'matrix-post-meta', 'page' ) : 0;

	$sections[] = bws_fixture_gb_section( 'Media root MR1 - an image attachment renders itself', array(
		bws_fixture_gb_row( 'MR1.1 as:url, the default size (-> the fixture-photo URL, .../fixture-photo.png)', '{{image src:media,900003|as:url}}' ),
		bws_fixture_gb_row( 'MR1.2 as:url,thumbnail, the size rides the same slot (-> the 150x150 file, .../fixture-photo-150x150.png)', '{{image src:media,900003|as:url,thumbnail}}' ),
		bws_fixture_gb_row( 'MR1.3 as:id (-> 900003)', '{{image src:media,900003|as:id}}' ),
		bws_fixture_gb_row( 'MR1.4 as:alt (-> Fixture photo alt text)', '{{image src:media,900003|as:alt}}' ),
		bws_fixture_gb_row( 'MR1.5 as:title (-> Fixture Photo)', '{{image src:media,900003|as:title}}' ),
		bws_fixture_gb_row( 'MR1.6 as:caption (-> Fixture photo caption)', '{{image src:media,900003|as:caption}}' ),
		bws_fixture_gb_row( 'MR1.7 use and key are ignored: a hand-written use:key with a key that names a field changes nothing (-> 900003)', '{{image src:media,900003|use:key|key:feature_image|as:id}}' ),
		bws_fixture_gb_row( 'MR1.8 use:featured is ignored too (-> 900003)', '{{image src:media,900003|use:featured|as:id}}' ),
		bws_fixture_gb_row( 'MR1.9 the item beats the page: this page has no featured image and the read is still the item (-> 900004)', '{{image src:media,900004|as:id}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Media root MR2 - a non-image attachment renders its own thumbnail, else the fallback', array(
		bws_fixture_gb_row( 'MR2.1 audio WITH a thumbnail, as:id (-> 900004, the thumbnail alice)', '{{image src:media,900007|as:id}}' ),
		bws_fixture_gb_row( 'MR2.2 audio with a thumbnail, as:url (-> the alice photo URL)', '{{image src:media,900007|as:url}}' ),
		bws_fixture_gb_row( 'MR2.3 audio with a thumbnail, as:alt (-> Alice photo alt text)', '{{image src:media,900007|as:alt}}' ),
		bws_fixture_gb_row( 'MR2.4 audio WITHOUT a thumbnail, as:id (-> 900005, the stated fallback)', '{{image src:media,900008|as:id|fallback:900005}}' ),
		bws_fixture_gb_row( 'MR2.5 the PDF, as:id: measured, recorded in the matrix (-> 900005 when the PDF has no thumbnail of its own)', '{{image src:media,900006|as:id|fallback:900005}}' ),
		bws_fixture_gb_row( 'MR2.6 the PDF, as:url: measured, recorded in the matrix (-> the bob photo URL when it has none)', '{{image src:media,900006|as:url|fallback:900005}}' ),
		bws_fixture_gb_row( 'MR2.7 the PDF, as:alt: measured, recorded in the matrix (-> Bob photo alt text when it has none)', '{{image src:media,900006|as:alt|fallback:900005}}' ),
		bws_fixture_gb_row( 'MR2.8 audio WITH a thumbnail, as:title (-> Alice Photo, the thumbnail title)', '{{image src:media,900007|as:title}}' ),
		bws_fixture_gb_row( 'MR2.9 audio with a thumbnail, as:caption (-> Alice photo caption)', '{{image src:media,900007|as:caption}}' ),
		bws_fixture_gb_empty_row( 'MR2.10a the PDF, as:title, no fallback stated (-> EMPTY)', '{{image src:media,900006|as:title}}' ),
		bws_fixture_gb_empty_row( 'MR2.10b the PDF, as:caption, no fallback stated (-> EMPTY)', '{{image src:media,900006|as:caption}}' ),
		bws_fixture_gb_row( 'MR2.11 the PDF, as:caption with the fallback (-> Bob photo caption, the fallback caption)', '{{image src:media,900006|as:caption|fallback:900005}}' ),
		bws_fixture_gb_row( 'MR2.12 the PDF, as:title with the fallback (-> Bob Photo, the title of the fallback)', '{{image src:media,900006|as:title|fallback:900005}}' ),
		bws_fixture_gb_empty_row( 'MR2.13a audio WITHOUT a thumbnail, as:title, no fallback stated (-> EMPTY)', '{{image src:media,900008|as:title}}' ),
		bws_fixture_gb_empty_row( 'MR2.13b audio without a thumbnail, as:caption, no fallback stated (-> EMPTY)', '{{image src:media,900008|as:caption}}' ),
		bws_fixture_gb_row( 'MR2.13c audio without a thumbnail, as:caption with the fallback (-> Bob photo caption)', '{{image src:media,900008|as:caption|fallback:900005}}' ),
		bws_fixture_gb_row( 'MR2.13d audio without a thumbnail, as:title with the fallback (-> Bob Photo, the title of the fallback, as MR2.12)', '{{image src:media,900008|as:title|fallback:900005}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Media root MR3 - what resolves nothing states the fallback (900005)', array(
		bws_fixture_gb_row( 'MR3.1 a non-attachment id, this page itself (-> 900005)', '{{image src:media,' . $self_id . '|as:id|fallback:900005}}' ),
		bws_fixture_gb_row( 'MR3.2 an id nothing has (-> 900005)', '{{image src:media,999999|as:id|fallback:900005}}' ),
		bws_fixture_gb_row( 'MR3.3 a bare media (-> 900005), never this page or its featured image', '{{image src:media|as:id|fallback:900005}}' ),
		bws_fixture_gb_row( 'MR3.4 a step after the root, parent (-> 900005)', '{{image src:media,900003;parent|as:id|fallback:900005}}' ),
		bws_fixture_gb_row( 'MR3.5 a step after the root, refs (-> 900005)', '{{image src:media,900003;refs,feature_image|as:id|fallback:900005}}' ),
		bws_fixture_gb_row( 'MR3.6 a step after the root, terms (-> 900005)', '{{image src:media,900003;terms,department|as:id|fallback:900005}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Media root MR4 - the other image roots keep their reads, and the root resolves on any tag', array(
		bws_fixture_gb_empty_row( 'MR4.1 src:post,<attachment> keeps the featured-image read: an attachment has none (-> EMPTY)', '{{image src:post,900003|use:featured|as:id}}' ),
		bws_fixture_gb_row( 'MR4.2 a text tag on a media root reads the item as a post (-> Fixture Photo)', '{{text src:media,900003|use:title}}' ),
		bws_fixture_gb_empty_row( 'MR4.3 a text tag with a step after the root resolves nothing, on every tag (-> EMPTY)', '{{text src:media,900003;parent|use:title}}' ),
		bws_fixture_gb_row( 'MR4.4 a permalink tag on a media root is the attachment page (-> ends .../fixture-photo/)', '{{permalink src:media,900003}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Media root MR5 - try_image slots read the media item at every position (FW-197, decision 6)', array(
		bws_fixture_gb_row( 'MR5.1 slot A media, no read stated (-> 900003)', '{{try_image A:src(media,900003)|as:id}}' ),
		bws_fixture_gb_row( 'MR5.2 slot B media after a refusing slot A (-> 900004)', '{{try_image A:src(media,999999)|B:src(media,900004)|as:id}}' ),
		bws_fixture_gb_row( 'MR5.3 slot B media with use(same) (-> 900004)', '{{try_image A:src(media,999999)|B:src(media,900004);use(same)|as:id}}' ),
		bws_fixture_gb_row( 'MR5.4 slot B media with use(key) and no key (-> 900004)', '{{try_image A:src(media,999999)|B:src(media,900004);use(key)|as:id}}' ),
		bws_fixture_gb_row( 'MR5.5 slot B media with use(featured) (-> 900004)', '{{try_image A:src(media,999999)|B:src(media,900004);use(featured)|as:id}}' ),
		bws_fixture_gb_row( 'MR5.6 slot C media after a keyed slot A that misses: the carried key is not consulted (-> 900004)', '{{try_image A:key(no_such_field)|B:src(media,999999)|C:src(media,900004)|as:id}}' ),
		bws_fixture_gb_row( 'MR5.7 first usable wins: slot A media beats slot B media (-> 900003)', '{{try_image A:src(media,900003)|B:src(media,900004)|as:id}}' ),
		bws_fixture_gb_row( 'MR5.8 every media slot resolves nothing: the stated fallback (-> 900005)', '{{try_image A:src(media,999999)|B:src(media,999998)|as:id|fallback:900005}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Media root MR6 - as:title is the attachment title on every image read, not its URL', array(
		bws_fixture_gb_row( 'MR6.1 a keyed field holding an attachment, as:title (-> Fixture Photo)', '{{image src:post,' . $meta_id . '|use:key|key:feature_image|as:title}}' ),
		bws_fixture_gb_row( 'MR6.2 the same read with a fallback stated: the field has a value, so the fallback stays out (-> Fixture Photo)', '{{image src:post,' . $meta_id . '|use:key|key:feature_image|as:title|fallback:900005}}' ),
		bws_fixture_gb_row( 'MR6.3 a keyed field that holds nothing, as:title with the fallback (-> Bob Photo, the title of the fallback)', '{{image src:post,' . $meta_id . '|use:key|key:no_such_field|as:title|fallback:900005}}' ),
	) );

	return implode( "\n\n", $sections );
}

/**
 * Page content: matrix-loop-rows (page-matrix-loop-rows), loop-test-matrix.md §LR.
 *
 * Split axis is the LOOP a repeater row arrives through (FW-194): GB Pro repeater query
 * loops in every shape the enclosing-loops record handles, each reading date sub-fields
 * whose return format reaches the read only when the row carries the sub-field's
 * definition (`fields`). The d/m/Y rows are the readable ones: with the format, 05/03/2031
 * prints as itself; without it, the format-agnostic parse reads May 3 and prints the
 * default date format instead.
 *
 * The page carries its own two `team_members` rows, every value distinct from
 * matrix-post-meta's, so a loop that resolved the wrong parent prints the other page's
 * dates rather than plausible ones. The options-page repeater `org_holidays` backs the
 * `option` loop. LR7 to LR9 loop a dot-path `meta_key` on matrix-repeaters, by id.
 *
 * Not visible here: a paged loop beyond page 1 (a page renders page 1 only; the probe in
 * the FW-194 spec measured page 2 through `do_blocks()`), and a row with no enclosing-loop
 * entry, which only GB Pro's editor preview produces.
 */
function bws_fixture_page_content_matrix_loop_rows() {
	$meta_id    = function_exists( 'bws_fixture_seeded_post_id' ) ? bws_fixture_seeded_post_id( 'matrix-post-meta', 'page' ) : false;
	$self_id    = function_exists( 'bws_fixture_seeded_post_id' ) ? bws_fixture_seeded_post_id( 'matrix-loop-rows', 'page' ) : false;
	$support_id = function_exists( 'bws_fixture_seeded_term_id' ) ? bws_fixture_seeded_term_id( 'support', 'department' ) : false;
	$sales_id   = function_exists( 'bws_fixture_seeded_term_id' ) ? bws_fixture_seeded_term_id( 'sales', 'department' ) : false;

	// One loop item = several labelled text blocks, each a tag; the label states what
	// every row of the loop prints, in row order.
	$item = static function ( $seed, array $rows ) {
		$blocks = array();
		foreach ( $rows as $label => $tag ) {
			$blocks[] = bws_fixture_gb_text_block( $label . ': ' . $tag, 'lr:' . $seed . ':' . $label );
		}
		return implode( "\n\n", $blocks );
	};
	$team = static function ( array $extra = array() ) {
		return array_merge( array( 'meta_key' => 'team_members', 'meta_key_id' => '', 'posts_per_page' => '-1' ), $extra );
	};

	$sections = array();

	$sections[] = bws_fixture_gb_section( 'Loops LR1 - a repeater loop on THIS page: each row reads its fields in their own return format', array(
		bws_fixture_gb_query_loop_blocks(
			$team(),
			$item( 'lr1', array(
				'LR1.1 the control, a text sub-field (-> Carmen Diaz, then Dev Patel)' => '{{text key:name}}',
				'LR1.2 a d/m/Y date shown in its own format (-> 05/03/2031, then 23/11/2031; before FW-194 the format was unknown and row 1 read as May 3, 2031)' => '{{datetime_single key:review_dmy}}',
				'LR1.3 a Y-m-d date shown in its own format (-> 2031-03-05, then 2031-11-23; before FW-194 March 5, 2031 and November 23, 2031)' => '{{datetime_single key:contract_start}}',
				'LR1.4 a date-only range in the field\'s format (-> 2031-03-05 to 2033-03-04, then 2031-11-23 to 2033-11-22, joined by an en dash)' => '{{datetime_range startKey:contract_start|endKey:contract_end}}',
				'LR1.5 fixed text prints once per row (-> On duty, then On duty; before FW-194 nothing)' => '{{text use:fixed|fixed:On duty}}',
				'LR1.6 a content field, and its fallback on the row that has none (-> Field engineer, then (no description))' => '{{content use:key|key:description|fallback:(no description)}}',
				'LR1.7 a chain stepping OUT of the row to a related staff member; row 2 has none and prints the fallback, never its own role (-> Jane Partner, then (no lead))' => '{{text src:refs,lead_ref|use:title|fallback:(no lead)}}',
				'LR1.8 the same step-out read through content, whose staff member carries no role (-> (no lead), then (no lead); before FW-194 row 2 printed its own role, Training)' => '{{content src:refs,lead_ref|use:key|key:role|fallback:(no lead)}}',
				'LR1.9 a timed d/m/Y sub-field shows its date and time (-> 5 March 2031 at 2:30 pm, then 23 November 2031 at 9:15 am, each in that field format)' => '{{datetime_single key:next_call}}',
			) ),
			'lr1-this-page',
			'post_meta'
		),
	) );

	$sections[] = bws_fixture_gb_section( 'Loops LRJ - join inside a repeater loop and a post loop (FW-120)', array(
		bws_fixture_gb_query_loop_blocks(
			$team(),
			$item( 'lrj', array(
				'J51 a bare join reads the row (-> Carmen Diaz, Team, then Dev Patel, Team)' => '{{join A:key(name)|B:fixed(Team)}}',
				'J52 a tag source stepping out of the row (-> Jane Partner, then (no lead))' => '{{join src:refs,lead_ref|A:use(title)|fallback:(no lead)}}',
			) ),
			'lrj-repeater',
			'post_meta'
		),
		bws_fixture_gb_query_loop(
			array( 'post_type' => 'staff', 'post__in' => array( (int) bws_fixture_seeded_post_id( 'jane-partner', 'staff' ), (int) bws_fixture_seeded_post_id( 'tom-associate', 'staff' ) ), 'posts_per_page' => 2, 'orderby' => 'title', 'order' => 'ASC' ),
			'J53 a bare join reads the loop post (-> Jane, Johnson, then Tom, Smith): {{join A:key(name_first)|B:key(name_last)}}',
			'lrj-post'
		),
	) );

	$sections[] = bws_fixture_gb_section( 'Loops LR2 - a repeater loop on ANOTHER post (matrix-post-meta, by id)', array(
		bws_fixture_gb_query_loop_blocks(
			$team( array( 'meta_key_id' => (string) (int) $meta_id ) ),
			$item( 'lr2', array(
				'LR2.1 the other post\'s rows (-> Alice Adams, then Bob Brown)' => '{{text key:name}}',
				'LR2.2 its d/m/Y dates in their format, looked up on THAT post (-> 04/03/2030, then 22/11/2030; before FW-194 row 1 read as April 3, 2030)' => '{{datetime_single key:review_dmy}}',
			) ),
			'lr2-other-post',
			'post_meta'
		),
	) );

	$sections[] = bws_fixture_gb_section( 'Loops LR3 - the query offset moves which stored row a loop item is', array(
		bws_fixture_gb_query_loop_blocks(
			$team( array( 'offset' => '1' ) ),
			$item( 'lr3', array(
				'LR3.1 offset 1: only the second row (-> Dev Patel)' => '{{text key:name}}',
				'LR3.2 and its date, from the same stored row (-> 23/11/2031)' => '{{datetime_single key:review_dmy}}',
			) ),
			'lr3-offset',
			'post_meta'
		),
		bws_fixture_gb_query_loop_blocks(
			$team( array( 'offset' => '1', 'posts_per_page' => '1' ) ),
			$item( 'lr3b', array(
				'LR3.3 one row per page with offset 1, page 1 (-> Dev Patel)' => '{{text key:name}}',
				'LR3.4 and its date (-> 23/11/2031)' => '{{datetime_single key:review_dmy}}',
			) ),
			'lr3-offset-paged',
			'post_meta'
		),
	) );

	$sections[] = bws_fixture_gb_section( 'Loops LR4 - an OPTIONS-PAGE repeater loop', array(
		bws_fixture_gb_query_loop_blocks(
			array( 'meta_key' => 'org_holidays', 'posts_per_page' => '-1' ),
			$item( 'lr4', array(
				'LR4.1 the options-page rows (-> Spring Holiday, then Founders Day)' => '{{text key:holiday_name}}',
				'LR4.2 their d/m/Y dates in their format (-> 07/03/2031, then 15/07/2031; before FW-194 row 1 read as July 3, 2031)' => '{{datetime_single key:holiday_date}}',
			) ),
			'lr4-option',
			'option'
		),
		bws_fixture_gb_query_loop_blocks(
			array( 'meta_key' => 'org_holidays', 'posts_per_page' => '-1', 'offset' => '1' ),
			$item( 'lr4b', array(
				'LR4.3 offset 1 on the options page (-> Founders Day, 15/07/2031)' => '{{text key:holiday_name}} {{datetime_single key:holiday_date}}',
			) ),
			'lr4-option-offset',
			'option'
		),
	) );

	$sections[] = bws_fixture_gb_section( 'Loops LR5 - a repeater loop NESTED inside a term loop and inside a post loop', array(
		bws_fixture_gb_query_loop_blocks(
			array(
				'taxonomy'       => 'department',
				'include'        => array_values( array_filter( array( (int) $sales_id, (int) $support_id ) ) ),
				'posts_per_page' => 2,
				'orderby'        => 'name',
				'order'          => 'ASC',
				'hide_empty'     => false,
			),
			bws_fixture_gb_row( 'LR5.1 the term this item is (-> Sales, then Support)', '{{text use:title}}' )
				. "\n\n" . bws_fixture_gb_query_loop_blocks(
					$team(),
					$item( 'lr5', array(
						'LR5.2 inside each term, the repeater on THIS page (-> Carmen Diaz 05/03/2031, then Dev Patel 23/11/2031, under each term)' => '{{text key:name}} {{datetime_single key:review_dmy}}',
					) ),
					'lr5-inner-repeater',
					'post_meta'
				),
			'lr5-term-loop',
			'WP_Term_Query'
		),
		bws_fixture_gb_query_loop_blocks(
			array(
				'post_type'      => 'page',
				'post__in'       => array_values( array_filter( array( (int) $self_id, (int) $meta_id ) ) ),
				'orderby'        => 'post__in',
				'posts_per_page' => 2,
			),
			bws_fixture_gb_row( 'LR5.3 the page this item is (-> Matrix: Loop Rows, then the matrix-post-meta page title)', '{{text use:title}}' )
				. "\n\n" . bws_fixture_gb_query_loop_blocks(
					$team(),
					$item( 'lr5b', array(
						'LR5.4 inside each page, THAT page\'s repeater (-> Carmen Diaz 05/03/2031 and Dev Patel 23/11/2031, then Alice Adams 04/03/2030 and Bob Brown 22/11/2030)' => '{{text key:name}} {{datetime_single key:review_dmy}}',
					) ),
					'lr5-post-loop-inner-repeater',
					'post_meta'
				),
			'lr5-post-loop',
			'WP_Query'
		),
	) );

	$rep_id = function_exists( 'bws_fixture_seeded_post_id' ) ? bws_fixture_seeded_post_id( 'matrix-repeaters', 'page' ) : false;

	$sections[] = bws_fixture_gb_section( 'Loops LR6 - a loop over a FLEXIBLE CONTENT field (duty_log on matrix-repeaters, by id)', array(
		bws_fixture_gb_query_loop_blocks(
			array( 'meta_key' => 'duty_log', 'meta_key_id' => (string) (int) $rep_id, 'posts_per_page' => '-1' ),
			$item( 'lr6', array(
				'LR6.1 each row\'s date in the return format of its OWN layout (-> 04/03/2030, then 2030.05.06; before FW-204 row 1 read as April 3, 2030 and row 2 printed nothing)' => '{{datetime key:log_date}}',
			) ),
			'lr6-flexible-content',
			'post_meta'
		),
	) );

	// A dot-path `meta_key` (FW-207). Row 1 is the first index the walk accepts (LR9 shows
	// what an index of 0 does).
	$roster = static function ( $meta_key ) use ( $rep_id ) {
		return array( 'meta_key' => $meta_key, 'meta_key_id' => (string) (int) $rep_id, 'posts_per_page' => '-1' );
	};

	$sections[] = bws_fixture_gb_section( 'Loops LR7 - a repeater NESTED in a repeater, by a dot path at row 1 (duty_roster.1.shifts on matrix-repeaters, by id)', array(
		bws_fixture_gb_query_loop_blocks(
			$roster( 'duty_roster.1.shifts' ),
			$item( 'lr7', array(
				'LR7.1 the control, a text sub-field of the inner rows (-> Tuesday, then Friday)' => '{{text key:shift_day}}',
				'LR7.2 a d/m/Y date in its own format (-> 05/03/2030, then 08/03/2030; before FW-207 the format was unknown and row 1 read as May 3, 2030)' => '{{datetime key:shift_date}}',
				'LR7.3 a refs step off a Taxonomy sub-field refuses it and prints the fallback (-> (no team), then (no team); before FW-207 the term id was read as a post)' => '{{text src:refs,shift_team|use:title|fallback:(no team)}}',
			) ),
			'lr7-nested-repeater',
			'post_meta'
		),
	) );

	$sections[] = bws_fixture_gb_section( 'Loops LR8 - a repeater INSIDE A GROUP, by a dot path (duty_cover.cover_shifts on matrix-repeaters, by id)', array(
		bws_fixture_gb_query_loop_blocks(
			$roster( 'duty_cover.cover_shifts' ),
			$item( 'lr8', array(
				'LR8.1 the control, a text sub-field (-> Wednesday, then Saturday)' => '{{text key:cover_day}}',
				'LR8.2 a d/m/Y date in its own format (-> 06/03/2030, then 09/03/2030; before FW-207 row 1 read as June 3, 2030)' => '{{datetime key:cover_date}}',
				'LR8.3 a refs step off a Taxonomy sub-field refuses it and prints the fallback (-> (no team), then (no team); before FW-207 the term id was read as a post)' => '{{text src:refs,cover_team|use:title|fallback:(no team)}}',
			) ),
			'lr8-group-repeater',
			'post_meta'
		),
	) );

	$sections[] = bws_fixture_gb_section( 'Loops LR9 - a dot path GB Pro does NOT read as written loops the OUTER rows (the outputs match the previous build)', array(
		bws_fixture_gb_query_loop_blocks(
			$roster( 'duty_roster.0.shifts' ),
			$item( 'lr9', array(
				'LR9.1 an index of 0 makes GB Pro loop the outer repeater (-> Priya Raman, then Luis Ortega)' => '{{text key:member}}',
			) ),
			'lr9-zero-index',
			'post_meta'
		),
		bws_fixture_gb_query_loop_blocks(
			$roster( 'duty_roster.99.shifts' ),
			$item( 'lr9b', array(
				'LR9.2 an index past the last row loops the outer repeater too (-> Priya Raman, then Luis Ortega)' => '{{text key:member}}',
			) ),
			'lr9-index-past-the-end',
			'post_meta'
		),
	) );

	return implode( "\n\n", $sections );
}

/**
 * Page content: matrix-table (page-matrix-table).
 *
 * Split axis is the TABLE FAMILY, not source-state. Three row groups, each with its own id
 * prefix so the numbering schemes never collide: TB is table SHAPE (headers, caption, the
 * chain's cardinality, column edge cases), TK is the RESOLVED KIND of the row (one table
 * per kind, each crossed with a keyed, an analog and a fixed-text column; the kinds are
 * the ones `bws_read_resolved_source_value()`'s PHPDoc lists), TP is PRESENTATION (layout, width, the six text keys,
 * stripes, borders, column tokens). Rows read the `team_members` repeater that
 * matrix-post-meta OWNS, pinned by id the way F22.6 does, except where a row's whole point
 * is a different kind of row.
 *
 * WHY A PAGE OF ITS OWN. matrix-post-meta carries ~380 blocks, so opening it in the editor
 * to drive a table control means waiting on a REST preview request per dynamic-tag block.
 * This page holds only table tags, so it opens fast and a hard refresh after an editor
 * change stays cheap. Table rows are also two-dimensional, which makes them unreadable
 * interleaved among scalar rows.
 *
 * Two data rows keep stripe counting readable by eye: the default (even) target shades
 * body row 1, `odd` shades the header and body row 2. The one unpinned `rows` row, TB0, is
 * the ambient control and stays on matrix-post-meta, whose page owns the repeater.
 *
 * EDITOR-ONLY rows (TE, and the TP rows whose label says the editor shows a message) are
 * read in the editor; the front end only shows what the key draws.
 */
function bws_fixture_page_content_matrix_table() {
	$meta_id = function_exists( 'bws_fixture_seeded_post_id' ) ? bws_fixture_seeded_post_id( 'matrix-post-meta', 'page' ) : false;
	if ( ! $meta_id ) {
		return bws_fixture_gb_text_block(
			'MATRIX-TABLE FIXTURE ERROR: the "matrix-post-meta" page was not found. Reseed pages before this page.',
			'matrix-table-missing-source'
		);
	}

	// The nested repeater matrix-repeaters owns: TK4b reuses it for a row-set whose parent is a row.
	$rep_id = function_exists( 'bws_fixture_seeded_post_id' ) ? bws_fixture_seeded_post_id( 'matrix-repeaters', 'page' ) : false;
	if ( ! $rep_id ) {
		return bws_fixture_gb_text_block(
			'MATRIX-TABLE FIXTURE ERROR: the "matrix-repeaters" page was not found. Reseed pages before this page.',
			'matrix-table-missing-repeaters'
		);
	}

	$src  = "src:post,{$meta_id};rows,team_members";
	$cols = 'A:header(Name);key(name)|B:header(Role);key(role)|C:header(Note);key(description)';

	$sections = array();

	// TB - shape: headers, caption, chain cardinality, column edge cases. Hosted in a DIV
	// (block-host row), never a <p>: {{table}} emits whole-table HTML.
	$sections[] = bws_fixture_gb_section( 'Table TB - shape: headers, caption, rows, columns', array(
		bws_fixture_gb_block_host_row( 'TB1 (3 scalar cols + headers -> 2-row table: Alice/Engineering/Founding partner, Bob/Operations/Support lead)', "{{table {$src}|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TB2 (no headers -> header-less table, no thead row)', "{{table {$src}|A:key(name)|B:key(role)}}" ),
		bws_fixture_gb_block_host_row( 'TB3 (use:title ref-hop col -> Lead column: row1 Jane Partner, row2 blank lead_ref = empty cell)', "{{table {$src}|A:header(Name);key(name)|B:header(Lead);src(inherit;refs,lead_ref);use(title)}}" ),
		bws_fixture_gb_block_host_row( 'TB4 (caption "Our Team" -> caption id + wrapper aria-labelledby that id, role=region tabindex=0)', "{{table {$src}|caption:Our Team|A:header(Name);key(name)|B:header(Role);key(role)}}" ),
		bws_fixture_gb_block_host_row( 'TB5 (header-only column C -> thead Name/Role/Spacer, Spacer cells EMPTY on both rows, no warning)', "{{table {$src}|A:header(Name);key(name)|B:header(Role);key(role)|C:header(Spacer)}}" ),
		bws_fixture_gb_block_host_row( 'TB6 (one header among three columns -> thead with one filled th (Role) and two blank th, 3 cells per body row)', "{{table {$src}|A:key(name)|B:header(Role);key(role)|C:key(description)}}" ),
		bws_fixture_gb_block_host_row( 'TB7 no source named (-> the current context is the one row: Matrix: Table / Row)', '{{table A:header(Page);use(title)|B:header(Fixed);fixed(Row)}}' ),
		bws_fixture_gb_block_host_row( 'TB8 a chain that resolves to ZERO rows (-> nothing on the front end: this label stands alone, no table and no empty body)', "{{table src:post,{$meta_id};rows,no_such_repeater|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TB9 a refs tail bounded by its limit(1) (-> ONE row: Jane Partner, though the field holds Jane and Tom)', "{{table src:post,{$meta_id};refs,related_staff,limit(1)|A:header(Staff);use(title)}}" ),
		bws_fixture_gb_block_host_row( 'TB10 the same refs tail with no limit (-> BOTH rows: Jane Partner, Tom Associate; the table registers no row count of its own)', "{{table src:post,{$meta_id};refs,related_staff|A:header(Staff);use(title)}}" ),
		bws_fixture_gb_block_host_row( 'TB11 a column with a header and a hop but no read (-> Office cells EMPTY on both rows, and the next column src(same) carries the ROW, so Role reads Engineering / Operations, not an office)', "{{table {$src}|A:header(Name);key(name)|B:header(Office);src(inherit;refs,lead_ref)|C:header(Role);src(same);key(role)}}" ),
		bws_fixture_gb_block_host_row( 'TB12 a whitespace-only header is no header (-> NO thead, two body columns)', "{{table {$src}|A:header( );key(name)|B:key(role)}}" ),
		bws_fixture_gb_block_host_row( 'TB13 a header with an unfinished step is still a column (-> Name and Lead headers, Lead cells EMPTY on both rows)', "{{table {$src}|A:header(Name);key(name)|B:header(Lead);src(inherit;refs)}}" ),
		bws_fixture_gb_block_host_row( 'TB14 a copied chain, as Copy Previous Column Source writes it (-> row1 Jane Partner / (555) 200-3000, row2 both empty)', "{{table {$src}|A:header(Lead);src(inherit;refs,lead_ref);use(title)|B:header(Line);src(inherit;refs,lead_ref);key(main_line)}}" ),
		bws_fixture_gb_block_host_row( 'TB15 the same table with a hand-written src(same) on column B (-> renders exactly like TB14)', "{{table {$src}|A:header(Lead);src(inherit;refs,lead_ref);use(title)|B:header(Line);src(same);key(main_line)}}" ),
		bws_fixture_gb_block_host_row( 'TB16 a fixed-text column that hops off the row (-> Has lead on row 1 Alice, whose lead_ref resolves, EMPTY on row 2 Bob, whose does not)', "{{table {$src}|A:header(Name);key(name)|B:header(Lead);src(inherit;refs,lead_ref);fixed(Has lead)}}" ),
		bws_fixture_gb_block_host_row( 'TB17 the same fixed-text column beside layout:fixed (-> the same cells as TB16, in an equal-width fixed table)', "{{table {$src}|layout:fixed|A:header(Name);key(name)|B:header(Lead);src(inherit;refs,lead_ref);fixed(Has lead)}}" ),
		bws_fixture_gb_block_host_row( 'TB18 a bare column roots at its ROW, and the escapes leave it (-> per staff row: its own title in Staff, BWS Testbed in Site, Matrix: Table in Page)', "{{table src:post,{$meta_id};refs,related_staff|A:header(Staff);use(title)|B:header(Site);src(site);use(title)|C:header(Page);src(current);use(title)}}" ),
	) );

	// TK - the RESOLVED KIND of the row: one table per kind, each crossed with the three
	// reads a text column makes (keyed, analog, fixed). A kind with no row here is a gap.
	// The user row sits in a user query loop: a user is reached ambiently only, as the loop
	// item (or on an author archive, which has no page content to carry a row).
	$kind_cols = static function ( $key_header, $key, $fixed ) {
		return "A:header(Title);use(title)|B:header({$key_header});key({$key})|C:header(Fixed);fixed({$fixed})";
	};
	$sections[] = bws_fixture_gb_section( 'Table TK - rows by resolved kind', array(
		bws_fixture_gb_block_host_row( 'TK1 post rows, refs tail (-> 2 rows: Jane Partner and Tom Associate; Main line their own numbers; Fixed text on both)', "{{table src:post,{$meta_id};refs,related_staff|" . $kind_cols( 'Main line', 'main_line', 'Staff' ) . '}}' ),
		bws_fixture_gb_block_host_row( 'TK2 term rows, terms tail (-> 2 rows: Sales and Support; Phone their own numbers; Fixed text on both)', "{{table src:post,{$meta_id};terms,department|" . $kind_cols( 'Phone', 'phone', 'Dept' ) . '}}' ),
		bws_fixture_gb_block_host_row( 'TK3 site row (-> ONE row: the site title, BWS Testbed in Title and Option, Site in Fixed)', '{{table src:site|' . $kind_cols( 'Option', 'blogname', 'Site' ) . '}}' ),
		bws_fixture_gb_block_host_row( 'TK4 meta_row rows, rows tail (-> 2 rows: Title EMPTY on both, never the page title, since a repeater row has no analog; Name Alice Adams and Bob Brown; Fixed text Team on both, since the fixed read applies to every kind)', "{{table {$src}|" . $kind_cols( 'Name', 'name', 'Team' ) . '}}' ),
		bws_fixture_gb_block_host_row( 'TK4b meta_row rows, a NESTED repeater off matrix-repeaters (-> 4 rows in document order across both parents: Monday 8am to 4pm, Thursday 10am to 6pm, Tuesday 7am to 3pm, Friday 12pm to 8pm; Title EMPTY on every row)', "{{table src:post,{$rep_id};rows,duty_roster;rows,shifts|A:header(Day);key(shift_day)|B:header(Hours);key(shift_hours)|C:header(Title);use(title)}}" ),
		bws_fixture_gb_query_loop_blocks(
			array(
				'role__in'       => array( 'author' ),
				'posts_per_page' => 5,
				'orderby'        => 'display_name',
				'order'          => 'ASC',
			),
			bws_fixture_gb_block_host_row( 'TK5 user row, inside the user loop (-> per author a ONE-row table: the display name in Title; Bio their own biography, EMPTY for an author with none; Fixed text Author)', '{{table ' . $kind_cols( 'Bio', 'description', 'Author' ) . '}}' ),
			'tk5-user-loop',
			'WP_User_Query'
		),
	) );

	$sections[] = bws_fixture_gb_section( 'Table TP - presentation: sizing, typography, stripes, column styling', array(
		bws_fixture_gb_block_host_row( 'TP0 control: no presentation keys (-> plain table, no scope class, no rules)', "{{table {$src}|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP1 fixed layout alone (-> table-layout:fixed and width:100%, equal columns)', "{{table {$src}|layout:fixed|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP2 fixed layout, 70% table, a 50% Name column (-> Name wide, the other two share the rest)', "{{table {$src}|layout:fixed|width:70%|A:header(Name);key(name);width(50%)|B:header(Role);key(role)|C:header(Note);key(description)}}" ),
		bws_fixture_gb_block_host_row( 'TP3 Text Color from a site color (-> all text in the Contrast 2 grey; the editor swatch shows the same color)', "{{table {$src}|color:var(--contrast-2)|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP4 Text Color with a Header override (-> body text blue-grey, header text accent blue)', "{{table {$src}|color:#475569;header,var(--accent)|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP5 typography matrix (-> body normal weight and italic, header bold uppercase and centered)', "{{table {$src}|fontWeight:normal;header,bold|fontStyle:italic|textAlign:left;header,center|textTransform:header,uppercase|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP6 Font Size (-> small text, 0.875rem, in header and body)', "{{table {$src}|fontSize:0.875rem|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP7 row stripes, bare (-> body row 1 Alice shaded at the default 5% of the text color, row 2 plain)', "{{table {$src}|stripe:rows|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP8 row stripes, odd, blue 25% (-> the header row and body row 2 Bob shaded blue, Alice plain)', "{{table {$src}|stripe:rows,odd,#1e73be,25%|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP9 column stripes (-> even columns shaded, header cells included: Role)', "{{table {$src}|stripe:cols|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP10 rows AND columns, one look (-> both shaded, the overlap darker; the editor shows Same as Rows)', "{{table {$src}|stripe:rows,#c00,10%;cols,#c00,10%|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP11 rows and columns, different looks (-> rows blue, columns red; the editor offers Use the Rows color for both)', "{{table {$src}|stripe:rows,#1e73be,20%;cols,#c00,10%|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP12 a stripe color with its own alpha (-> rows shaded at that alpha; the editor shows Opacity is set by the color in place of the bar)', "{{table {$src}|stripe:rows,rgba(0,0,0,.12)|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP13 a stripe color from a site variable (-> rows shaded in the Accent blue at 30%)', "{{table {$src}|stripe:rows,var(--accent),30%|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP14 column styling (-> Name 10rem and right-aligned, Role centered and red, Note bold in the header only)', "{{table {$src}|A:header(Name);key(name);width(10rem);textAlign(right)|B:header(Role);key(role);textAlign(center);color(#c00)|C:header(Note);key(description);fontWeight(header,bold)}}" ),
	) );

	// Borders: the `border` and `borderRadius` keys. TP18, TP19, TP22 and TP23 are read in the EDITOR
	// (their labels say which message); the front end only shows what the key draws.
	$sections[] = bws_fixture_gb_section( 'Table TP - borders and corner radius', array(
		bws_fixture_gb_block_host_row( 'TP15 base width and color (-> all four lines 2px grey: the outer edge, under the header, between rows, between columns)', "{{table {$src}|border:2px,#888|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP16 base plus line overrides (-> 1px grey lines, 3px under the header, dotted between rows)', "{{table {$src}|border:1px,#888;header,3px;rows,dotted|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP17 base style none plus one line (-> no lines at all except a 2px line between rows)', "{{table {$src}|border:none;rows,2px|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP18 a ticked line with nothing set (-> same as TP0, the theme borders untouched; the editor shows Between rows ticked, its Style Default and its Width Theme default)', "{{table {$src}|border:rows|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP19 radius alone (-> corners rounded, with the theme own borders: a rounded border under GeneratePress; the editor shows Outer ticked, its Style Solid and Radius 12px, with no message)', "{{table {$src}|borderRadius:outer,12px|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP20 outer line plus radius (-> a 2px grey rounded border around the table, inner lines left to the theme)', "{{table {$src}|border:outer,2px,#888|borderRadius:outer,12px|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP21 radius on a table with no header (-> rounded corners and the top line is still drawn above the first row)', "{{table {$src}|borderRadius:outer,12px|A:key(name)|B:key(role)|C:key(description)}}" ),
		bws_fixture_gb_block_host_row( 'TP22 a bare radius (-> no rounding; the editor shows an error that 8px on its own is reserved for cell corners, with a Fix button that applies it as the Outer Radius)', "{{table {$src}|borderRadius:8px|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP23 a mistyped line name (-> row is not a line, so 2px is the base and all four lines draw at 2px; the editor shows an error that row is not a width, a style, a color or an opacity, with a Fix button that drops it)', "{{table {$src}|border:row,2px|{$cols}}}" ),
	) );

	// The text-key cascade, the layout and width forms and the stripe edge cases the first TP
	// group does not reach. The hand-broken rows each break ONE item of an otherwise valid
	// key, so the segments around it show what survives.
	$sections[] = bws_fixture_gb_section( 'Table TP - presentation: the cascade, layout, width and stripe cases', array(
		bws_fixture_gb_block_host_row( 'TP24 table-level text keys with a Header override on each (-> body centered bold blue-grey; header left, normal weight, red)', "{{table {$src}|textAlign:center;header,left|fontWeight:bold;header,normal|color:#475569;header,#c00|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP25 column keys with no Header segment (-> Name column right-aligned INCLUDING its header; the Role column red and the Note column bold in the body only, their headers untouched)', "{{table {$src}|A:header(Name);key(name);textAlign(right)|B:header(Role);key(role);color(#c00)|C:header(Note);key(description);fontWeight(bold)}}" ),
		bws_fixture_gb_block_host_row( 'TP26 a Header-only override with no table-level value (-> only the header row bold, the body normal)', "{{table {$src}|fontWeight:header,bold|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP27 the CSS globals on a header, and a size keyword (-> all text larger and red, body centered; the header alignment is inherit, so it takes what the row gives it, and the header color is revert, back to the browser default)', "{{table {$src}|textAlign:center;header,inherit|color:#c00;header,revert|fontSize:larger|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP28 a repeated header segment (-> the second header, right, is dropped; the first stands: body left, header centered)', "{{table {$src}|textAlign:left;header,center;header,right|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP29 an unknown head (-> footer is dropped; the base centered still applies to the whole table)', "{{table {$src}|textAlign:center;footer,right|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP30 a bad value in one segment (-> the header segment nope is dropped; the body stays red and the header follows it)', "{{table {$src}|color:#c00;header,nope|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP31 layout auto (-> table-layout:auto, columns fit their content)', "{{table {$src}|layout:auto|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP32 fixed layout with width auto (-> table-layout:fixed and width:auto, as written, not full width)', "{{table {$src}|layout:fixed|width:auto|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP33 a table width in rem with no layout (-> width:40rem, columns fit their content)', "{{table {$src}|width:40rem|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP34 a table width from a variable with a fallback, fixed layout (-> width:var(--table-w, 40rem), 40rem as the variable is unset)', "{{table {$src}|layout:fixed|width:var(--table-w, 40rem)|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP35 a column width under fixed layout (-> Name 12rem, the other two share the rest)', "{{table {$src}|layout:fixed|A:header(Name);key(name);width(12rem)|B:header(Role);key(role)|C:header(Note);key(description)}}" ),
		bws_fixture_gb_block_host_row( 'TP36 the same column width under auto layout (-> Name 12rem as a width hint the content can still overrule)', "{{table {$src}|layout:auto|A:header(Name);key(name);width(12rem)|B:header(Role);key(role)|C:header(Note);key(description)}}" ),
		bws_fixture_gb_block_host_row( 'TP37 a stripe in currentColor with an opacity (-> body row 1 shaded at 10% of the text color)', "{{table {$src}|stripe:rows,currentColor,10%|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP38 a solid stripe, 100% (-> body row 1 filled solid blue)', "{{table {$src}|stripe:rows,#1e73be,100%|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP39 row stripes on a table with no headers (-> counting from the first body row: Alice row 1 plain, Bob row 2 shaded, the reverse of TP7)', "{{table {$src}|stripe:rows|A:key(name)|B:key(role)|C:key(description)}}" ),
		bws_fixture_gb_block_host_row( 'TP40 two tables with identical styling, first (-> red 10% row stripe; ONE shared style block serves both)', "{{table {$src}|stripe:rows,#c00,10%|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP41 two tables with identical styling, second (-> the same look as TP40 and the same scope class)', "{{table {$src}|stripe:rows,#c00,10%|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP42 a differently styled table beside them (-> blue 10% row stripe under its own scope class)', "{{table {$src}|stripe:rows,#1e73be,10%|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP43 a repeated stripe target (-> the second rows is dropped; the first stands: body row 1 shaded)', "{{table {$src}|stripe:rows;rows,odd|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP44 two stripe colors (-> the second color is dropped; body row 1 shaded in the first, blue, at the default 5%)', "{{table {$src}|stripe:rows,#1e73be,#c00|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP45 a bad stripe sequence, odd then even (-> the extra sequence word is dropped; rows shaded on the odd sequence)', "{{table {$src}|stripe:rows,odd,even|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP46 an unknown stripe target (-> banana is dropped; the column stripe still draws)', "{{table {$src}|stripe:banana;cols|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP47 an unbalanced bracket in a stripe color (-> the whole stripe key is dropped: no stripes)', "{{table {$src}|stripe:rows,rgba(0,0,0|{$cols}}}" ),
		bws_fixture_gb_block_host_row( 'TP48 both presentation flags together (-> fixed layout at full width AND body row 1 shaded: one scope class carrying both rules)', "{{table {$src}|layout:fixed|stripe:rows|{$cols}}}" ),
	) );

	// The editor preview's three states. Only TE1 renders on the front end; TE2-TE5 are
	// read in the EDITOR, which is what their labels describe. Post 999999 is an id the
	// fixture never seeds: the unresolvable source.
	$sections[] = bws_fixture_gb_section( 'Table TE - editor preview: the real table, or a skeleton', array(
		bws_fixture_gb_block_host_row( 'TE1 rows resolve (-> the real 2-row table, front end and editor alike: Alice Adams/Staff, Bob Brown/Staff)', "{{table {$src}|A:header(Name);key(name)|B:header(Team);fixed(Staff)}}" ),
		bws_fixture_gb_block_host_row( 'TE2 the chain resolves to zero rows (-> front end nothing; editor the real table, header Name/Team and an empty body, no dashed outline)', "{{table src:post,{$meta_id};rows,no_such_repeater|A:header(Name);key(name)|B:header(Team);fixed(Staff)}}" ),
		bws_fixture_gb_block_host_row( 'TE3 unresolvable source, styled (-> front end nothing; editor a dashed skeleton, note "Table: post 999999 (not available)", header Name/Team, 3 rows of \'name\' / "Staff" in blue-grey with row stripes)', "{{table src:post,999999;rows,team_members|color:#475569|stripe:rows|A:header(Name);key(name)|B:header(Team);fixed(Staff)}}" ),
		bws_fixture_gb_block_host_row( 'TE4 unresolvable source, no headers (-> front end nothing; editor a dashed skeleton with NO header row, 3 rows of \'name\' / \'role\')', "{{table src:post,999999;rows,team_members|A:key(name)|B:key(role)}}" ),
		bws_fixture_gb_block_host_row( 'TE5 no columns (-> front end nothing; editor a dashed skeleton, note "Table: no columns set", one column reading No columns)', "{{table {$src}}}" ),
	) );

	return implode( "\n\n", $sections );
}

/**
 * Page content: matrix-datetime (page-matrix-datetime).
 *
 * Split axis is the DATETIME FAMILY, not source-state: rows for the merged `{{datetime}}`
 * tag (FW-81), single and range alike. matrix-post-meta is saturated, so the family gets
 * a page and later datetime work has somewhere to land that is not post 22.
 *
 * Every row reads matrix-post-meta's fields, pinned by id the way the table page's rows are
 * (`src:post,<id>`), so this page seeds no data of its own. Each D9 row is the merged
 * spelling of a row the old tags already have, and its label names that row: the assertion
 * is that the two print the same bytes, so the expected text in a label is the old row's.
 * `{{datetime}}` renders from the merged seam, the old tags from their own callbacks, which
 * is what makes the equality a measurement and not a tautology.
 */
function bws_fixture_page_content_matrix_datetime() {
	$meta_id = function_exists( 'bws_fixture_seeded_post_id' ) ? bws_fixture_seeded_post_id( 'matrix-post-meta', 'page' ) : false;
	$sales_id     = function_exists( 'bws_fixture_seeded_term_id' ) ? bws_fixture_seeded_term_id( 'sales', 'department' ) : false;
	$warehouse_id = function_exists( 'bws_fixture_seeded_term_id' ) ? bws_fixture_seeded_term_id( 'warehouse', 'department' ) : false;
	$jane_id      = function_exists( 'bws_fixture_seeded_post_id' ) ? bws_fixture_seeded_post_id( 'jane-partner', 'staff' ) : false;
	if ( ! $meta_id || ! $sales_id || ! $warehouse_id || ! $jane_id ) {
		return bws_fixture_gb_text_block(
			'MATRIX-DATETIME FIXTURE ERROR: the "matrix-post-meta" page, a department term or the "jane-partner" staff post was not found. Reseed pages before this page.',
			'matrix-datetime-missing-source'
		);
	}

	$sections = array();

	$sections[] = bws_fixture_gb_section( 'Datetime D9 - merged tag, one read (key:a, key:a+b)', array(
		bws_fixture_gb_row( 'D9.1 (= D0.1) expect "August 1, 2030"', "{{datetime src:post,{$meta_id}|key:event_start_date}}" ),
		bws_fixture_gb_row( 'D9.2 (= D0.2) expect "August 12, 2030 9:00 AM"', "{{datetime src:post,{$meta_id}|key:event_datetime}}" ),
		bws_fixture_gb_row( 'D9.3 (= D0.3) expect "2030-08-12 9:00 am"', "{{datetime src:post,{$meta_id}|key:event_datetime|format:Y-m-d}}" ),
		bws_fixture_gb_row( 'D9.4 (= D0.4) expect "April 10"', "{{datetime src:post,{$meta_id}|key:event_thisyear}}" ),
		bws_fixture_gb_row( 'D9.5 (= D0.5) expect "April 10 and the current year"', "{{datetime src:post,{$meta_id}|key:event_thisyear|showCurrentYear}}" ),
		bws_fixture_gb_row( 'D9.6 (= D0.6) expect "August 12, 2030"', "{{datetime src:post,{$meta_id}|key:event_midnight}}" ),
		bws_fixture_gb_row( 'D9.7 (= D0.7) expect "August 12, 2030 12:00 AM"', "{{datetime src:post,{$meta_id}|key:event_midnight|showMidnight}}" ),
		bws_fixture_gb_row( 'D9.8 (= D0.8) expect "August 1, 2030, 9:00 am"', "{{datetime src:post,{$meta_id}|key:event_start_date+event_time}}" ),
		bws_fixture_gb_row( 'D9.9 (= D0.9) expect "August 1, 2030 @ 9:00 am"', "{{datetime src:post,{$meta_id}|key:event_start_date+event_time|timeSep: @ }}" ),
		bws_fixture_gb_row( 'D9.10 (= D0.10) expect "June 15, 2030"', "{{datetime src:post,{$meta_id}|key:plain_meta_date}}" ),
		bws_fixture_gb_row( 'D9.11 (= D0.11) expect "15/08/2030"', "{{datetime src:post,{$meta_id}|key:event_date_dmy}}" ),
		bws_fixture_gb_row( 'D9.12 (= D1.1) expect "August 12, 2030"', "{{datetime src:post,{$meta_id}|key:event_datetime|as:date}}" ),
		bws_fixture_gb_row( 'D9.13 (= D1.2) expect "9:00 AM"', "{{datetime src:post,{$meta_id}|key:event_datetime|as:time}}" ),
		bws_fixture_gb_row( 'D9.14 (= D1.3) expect "9:00 am"', "{{datetime src:post,{$meta_id}|key:event_time|as:time}}" ),
	) );

	$sections[] = bws_fixture_gb_section( 'Datetime D9 - merged tag, two reads (key:a;b)', array(
		bws_fixture_gb_row( 'D9.15 (= D1.4) expect "9:00 AM"', "{{datetime src:post,{$meta_id}|key:event_datetime;|as:time}}" ),
		bws_fixture_gb_row( 'D9.16 (= D1.5) expect "09:00"', "{{datetime src:post,{$meta_id}|key:event_datetime;|as:time|format:H:i}}" ),
		bws_fixture_gb_row( 'D9.17 (= D2.1) expect "August 1-9, 2030"', "{{datetime src:post,{$meta_id}|key:event_start_date;event_end_date}}" ),
		bws_fixture_gb_row( 'D9.18 (= D2.2) expect "August 1 to 9, 2030"', "{{datetime src:post,{$meta_id}|key:event_start_date;event_end_date|rangeSep: to }}" ),
		bws_fixture_gb_row( 'D9.19 (= D2.3) expect "August 12, 2030, 9:00 AM-5:00 PM"', "{{datetime src:post,{$meta_id}|key:event_datetime;event_end_datetime}}" ),
		bws_fixture_gb_row( 'D9.20 (= D2.4) expect "August 12, 2030, 5:00 PM"', "{{datetime src:post,{$meta_id}|key:event_midnight;event_end_datetime}}" ),
		bws_fixture_gb_row( 'D9.21 (= D2.5) expect "9:00 AM-5:00 PM"', "{{datetime src:post,{$meta_id}|key:event_datetime;event_end_datetime|as:time}}" ),
		bws_fixture_gb_row( 'D9.22 (= D2.6) expect "9:00-11:30 am"', "{{datetime src:post,{$meta_id}|key:event_time;event_end_time|as:time}}" ),
		bws_fixture_gb_row( 'D9.23 (= D3.1) expect "09:00-17:00"', "{{datetime src:post,{$meta_id}|key:event_datetime;event_end_datetime|as:time|format:H:i}}" ),
		bws_fixture_gb_row( 'D9.24 (= D3.2) expect "9:00-5:00"', "{{datetime src:post,{$meta_id}|key:event_datetime;event_end_datetime|as:time|format:g:i}}" ),
		bws_fixture_gb_row( 'D9.25 (= D3.3) expect "9:00-11:30 AM"', "{{datetime src:post,{$meta_id}|key:event_time;event_end_time|as:time|format:g:i A}}" ),
		bws_fixture_gb_row( 'D9.26 (= D3.4) expect "17:00"', "{{datetime src:post,{$meta_id}|key:event_midnight;event_end_datetime|as:time|format:H:i}}" ),
		bws_fixture_gb_row( 'D9.27 (= D8.1) expect "August 12, 2030"', "{{datetime src:post,{$meta_id}|key:event_midnight;event_allday_end}}" ),
		bws_fixture_gb_row( 'D9.28 (= D8.2) expect "August 12-August 14, 2030"', "{{datetime src:post,{$meta_id}|key:event_midnight;event_allday_end_multi}}" ),
		bws_fixture_gb_empty_row( 'D9.29 (= D8.3) expect EMPTY (no time part on either end)', "{{datetime src:post,{$meta_id}|key:event_midnight;event_allday_end|as:time}}" ),
		bws_fixture_gb_row( 'D9.30 (= D8.4) expect "12:00 AM-11:59 PM"', "{{datetime src:post,{$meta_id}|key:event_midnight;event_allday_end|as:time|showMidnight}}" ),
		bws_fixture_gb_row( 'D9.31 (= D8.5) expect "9:00-11:30 am"', "{{datetime src:post,{$meta_id}|key:event_time;event_end_time|as:time|showMidnight}}" ),
		bws_fixture_gb_row( 'D9.32 (= D8.6) expect "9:00 AM-5:00 PM"', "{{datetime src:post,{$meta_id}|key:event_datetime;event_end_datetime|as:time|showMidnight}}" ),
		bws_fixture_gb_row( 'D9.33 (= D8.7) expect "09:00-11:30"', "{{datetime src:post,{$meta_id}|key:event_time;event_end_time|as:time|format:H:i|showMidnight}}" ),
		bws_fixture_gb_row( 'D9.34 (= new combination) expect "August 1, 9:00 am-August 9, 2030, 11:30 am"', "{{datetime src:post,{$meta_id}|key:event_start_date+event_time;event_end_date+event_end_time}}" ),
		bws_fixture_gb_row( 'D9.35 (= new combination) expect "August 1, 2030, 9:00-11:30 am"', "{{datetime src:post,{$meta_id}|key:event_start_date+event_time;+event_end_time}}" ),
		bws_fixture_gb_row( 'D9.36 (= new combination) expect "August 12, 2030, 9:00-11:30 AM"', "{{datetime src:post,{$meta_id}|key:event_datetime;+event_end_time}}" ),
		bws_fixture_gb_row( 'D9.37 (= new combination) expect "August 1, 2030, 9:00 am"', "{{datetime src:post,{$meta_id}|key:event_start_date+event_time;}}" ),
		bws_fixture_gb_row( 'D9.38 (= new combination) expect "August 1, 2030"', "{{datetime src:post,{$meta_id}|key:event_start_date;missing_field|fallback:FB}}" ),
		bws_fixture_gb_row( 'D9.52 (= new combination) expect "August 1, 2030, 9:00-11:30 am" (a time-only END field takes the start date)', "{{datetime src:post,{$meta_id}|key:event_start_date+event_time;event_end_time}}" ),
		bws_fixture_gb_row( 'D9.53 (= new combination) expect "August 12, 2030, 9:00-11:30 AM" (a datetime start, a time-only end)', "{{datetime src:post,{$meta_id}|key:event_datetime;event_end_time}}" ),
	) );

	$sections[] = bws_fixture_gb_section( 'Datetime D9 - merged tag, sources, lists, fallback', array(
		bws_fixture_gb_row( 'D9.39 (= D4.6) expect "May 1, 2030 10:00 AM, June 1, 2030 11:00 AM"', "{{datetime src:post,{$meta_id};refs,related_staff,limit[5]|key:event_datetime}}" ),
		bws_fixture_gb_row( 'D9.40 (= D4.7) expect "May 1 10:00 AM-May 3, 2030 3:00 PM; June 1 11:00 AM-June 5, 2030 12:00 PM"', "{{datetime src:post,{$meta_id};refs,related_staff,limit[3]|key:event_datetime;event_end_datetime|sep:; }}" ),
		bws_fixture_gb_row( 'D9.41 (= D4.8) expect EACH date in its own link to the staff post it was read from, Jane then Tom', "{{datetime src:post,{$meta_id};refs,related_staff,limit[5]|key:event_datetime|linkTo:permalink}}" ),
		bws_fixture_gb_row( 'D9.42 (= D4.8b) expect EACH whole range in its own link to its own staff post, the ; separator outside both anchors', "{{datetime src:post,{$meta_id};refs,related_staff,limit[3]|key:event_datetime;event_end_datetime|sep:; |linkTo:permalink}}" ),
		bws_fixture_gb_row( 'D9.43 (= D4.9) expect ONE link, to Jane Partner, wrapping the date', "{{datetime src:post,{$meta_id};refs,related_staff,limit[1]|key:event_datetime|linkTo:permalink}}" ),
		bws_fixture_gb_row( 'D9.44 (= D5.1) expect "20200115"', "{{datetime src:site|key:organization_founded}}" ),
		bws_fixture_gb_row( 'D9.45 (= D5.2) expect "January 15, 2020"', "{{datetime src:site|key:organization_founded|format:F j, Y}}" ),
		bws_fixture_gb_row( 'D9.46 (= D5.3) expect "September 20, 2030 6:00 PM"', "{{datetime src:site|key:org_party_datetime}}" ),
		bws_fixture_gb_row( 'D9.47 (= D5.4) expect "May 1, 2030 10:00 AM"', "{{datetime src:post,{$meta_id};refs,related_staff,limit[1]|key:event_datetime}}" ),
		bws_fixture_gb_row( 'D9.48 (= D5.6) expect "Date TBA"', "{{datetime key:missing_dt_field|fallback:Date TBA}}" ),
		bws_fixture_gb_row( 'D9.49 (= new combination) expect "No field"', "{{datetime fallback:No field}}" ),
		bws_fixture_gb_row( 'D9.50 (= SS5.3) expect "September 20, 2030 6:00 PM"', "{{datetime src:site|key:org_party_datetime;}}" ),
	) );

	// A pinned post or term with an empty read prints the stated fallback, unwrapped, as `{{text}}`
	// does. The rule is stated at the tail of bws_base_datetime_resolve_value().
	$sections[] = bws_fixture_gb_section( 'Datetime D9 - a pinned source prints the fallback', array(
		bws_fixture_gb_row( 'D9.58 (= D9.48, pinned post) expect "Date TBA"', "{{datetime src:post,{$meta_id}|key:missing_dt_field|fallback:Date TBA}}" ),
		bws_fixture_gb_row( 'D9.59 (= D9.58, single tag) expect "Date TBA"', "{{datetime_single src:post,{$meta_id}|key:missing_dt_field|fallback:Date TBA}}" ),
		bws_fixture_gb_row( 'D9.60 (= D9.58, range tag) expect "FB"', "{{datetime_range src:post,{$meta_id}|startKey:missing_a|endKey:missing_b|fallback:FB}}" ),
		bws_fixture_gb_row( 'D9.61 (= control) expect "August 1, 2030" (the value wins, fallback idle)', "{{datetime src:post,{$meta_id}|key:event_start_date|fallback:Date TBA}}" ),
		bws_fixture_gb_row( 'D9.62 (= D9.58, pinned term) expect "Date TBA"', "{{datetime src:term,{$sales_id}|key:missing_dt_field|fallback:Date TBA}}" ),
		bws_fixture_gb_row( 'D9.63 (= D7.6, pinned term) expect "Date TBA" (a real key, an empty term field)', "{{datetime_single src:term,{$warehouse_id}|key:event_date|fallback:Date TBA}}" ),
		bws_fixture_gb_row( 'D9.64 (= D9.60, pinned term) expect "FB"', "{{datetime_range src:term,{$sales_id}|startKey:missing_a|endKey:missing_b|fallback:FB}}" ),
		bws_fixture_gb_row( 'D9.65 (= control) expect "November 12, 2030" (the value wins, fallback idle)', "{{datetime src:term,{$sales_id}|key:event_date|fallback:Date TBA}}" ),
		bws_fixture_gb_row( 'D9.66 (= new combination) expect "Date TBA" anchored to the page read (FW-191: one entity, so the fallback links)', "{{datetime src:post,{$meta_id}|key:missing_dt_field|fallback:Date TBA|linkTo:permalink}}" ),
		bws_fixture_gb_empty_row( 'D9.67 (= new combination) expect EMPTY (no fallback stated)', "{{datetime src:post,{$meta_id}|key:missing_dt_field}}" ),
		bws_fixture_gb_row( 'D9.68 (= D2.7) expect "August 12, 2030, 9:00 AM to 5:00 PM"', "{{datetime src:post,{$meta_id}|key:event_datetime;event_end_datetime|rangeSep: to }}" ),
		bws_fixture_gb_row( 'D9.69 (= D2.8) expect "9:00 to 11:30 am"', "{{datetime src:post,{$meta_id}|key:event_time;event_end_time|as:time|rangeSep: to }}" ),
		bws_fixture_gb_row( 'D9.70 (= D2.9) expect "August 12, 2030 @ 9:00 AM-5:00 PM"', "{{datetime src:post,{$meta_id}|key:event_datetime;event_end_datetime|timeSep: @ }}" ),
		bws_fixture_gb_row( 'D9.71 (= D2.10) expect "August 12, 2030 @ 9:00 AM-5:00 PM" (custom Format, separator still applies)', "{{datetime src:post,{$meta_id}|key:event_datetime;event_end_datetime|timeSep: @ |format:F j, Y g:i A}}" ),
		bws_fixture_gb_row( 'D9.72 (= D9.35) expect "August 1, 2030 @ 9:00-11:30 am" (separate fields, same day: the separator prints once)', "{{datetime src:post,{$meta_id}|key:event_start_date+event_time;+event_end_time|timeSep: @ }}" ),
	) );

	// An OLD tag keeps its family whatever its options say: the range tag given a bare `key`
	// still reads through the range core, the single tag given `a;b` still reads only `a`. The
	// derived mode would send the first to the single core and read both for the second.
	$sections[] = bws_fixture_gb_section( 'Datetime D9 - an old tag keeps its family', array(
		bws_fixture_gb_row( 'D9.54 (= new combination) expect "9:00 AM-5:00 PM" (the RANGE core reads both entries; the single core would read only the first and print 9:00 AM)', "{{datetime_range src:post,{$meta_id}|key:event_datetime;event_end_datetime|as:time}}" ),
		bws_fixture_gb_row( 'D9.55 (= new combination) expect "August 1, 2030" (a single tag reads only the first entry)', "{{datetime_single src:post,{$meta_id}|key:event_start_date;event_end_date}}" ),
		bws_fixture_gb_row( 'D9.56 (= D9.54, try_ twin) expect "9:00 AM-5:00 PM"', "{{try_datetime_range src:post,{$meta_id}|key:event_datetime;event_end_datetime|as:time}}" ),
		bws_fixture_gb_row( 'D9.57 (= D9.55, try_ twin) expect "August 1, 2030"', "{{try_datetime_single src:post,{$meta_id}|key:event_start_date;event_end_date}}" ),
	) );

	// ONE time display (#164). Each case below is rendered through the old single tag, the old
	// range tag and the merged tag, and every spelling of a case must print the same bytes: the
	// single core and the range core now share bws_format_time_display(), so a case that splits
	// by tag is the defect. `event_time` returns `g:i a` and `event_datetime` returns
	// `F j, Y g:i A`, so the field's OWN format, not the WP `time_format` (`g:i a`), decides
	// the case of the meridiem on `event_datetime`.
	$time_cases = array(
		array( 'D10.1', '9:00 AM', 'as:time on a datetime field uses the field\'s own tokens (the WP option is g:i a)', array(
			array( 'datetime_single', 'key:event_datetime|as:time' ), array( 'datetime_range', 'startKey:event_datetime|as:time' ),
			array( 'datetime', 'key:event_datetime|as:time' ), array( 'datetime', 'key:event_datetime;|as:time' ) ) ),
		array( 'D10.2', '9:00 am', 'as:time on a time-only field, in its own return format', array(
			array( 'datetime_single', 'key:event_time|as:time' ), array( 'datetime_range', 'startKey:event_time|as:time' ),
			array( 'datetime', 'key:event_time|as:time' ), array( 'datetime', 'key:event_time;|as:time' ) ) ),
		array( 'D10.3', '9:00 am', 'a time-only field with no `as` prints the bare time, never a "Start time:" label', array(
			array( 'datetime_single', 'key:event_time' ), array( 'datetime_range', 'startKey:event_time' ),
			array( 'datetime', 'key:event_time' ), array( 'datetime', 'key:event_time;' ) ) ),
		array( 'D10.4', '', 'as:time on a midnight value is hidden by default', array(
			array( 'datetime_single', 'key:event_midnight|as:time' ), array( 'datetime_range', 'startKey:event_midnight|as:time' ),
			array( 'datetime', 'key:event_midnight|as:time' ), array( 'datetime', 'key:event_midnight;|as:time' ) ) ),
		array( 'D10.5', '12:00 AM', 'as:time on a midnight value prints once showMidnight is on', array(
			array( 'datetime_single', 'key:event_midnight|as:time|showMidnight' ), array( 'datetime_range', 'startKey:event_midnight|as:time|showMidnight' ),
			array( 'datetime', 'key:event_midnight|as:time|showMidnight' ), array( 'datetime', 'key:event_midnight;|as:time|showMidnight' ) ) ),
		array( 'D10.6', '', 'as:time on a date-only field has no time to show (its midnight anchor never prints)', array(
			array( 'datetime_single', 'key:event_start_date|as:time' ), array( 'datetime_range', 'startKey:event_start_date|as:time' ),
			array( 'datetime', 'key:event_start_date|as:time' ), array( 'datetime', 'key:event_start_date;|as:time' ) ) ),
		array( 'D10.7', 'FB', 'the same date-only read takes the stated fallback', array(
			array( 'datetime_single', 'key:event_start_date|as:time|fallback:FB' ), array( 'datetime_range', 'startKey:event_start_date|as:time|fallback:FB' ),
			array( 'datetime', 'key:event_start_date|as:time|fallback:FB' ), array( 'datetime', 'key:event_start_date;|as:time|fallback:FB' ) ) ),
		array( 'D10.8', '09:00', 'a custom format is honored on a time-only field', array(
			array( 'datetime_single', 'key:event_time|format:H:i' ), array( 'datetime_range', 'startKey:event_time|format:H:i' ),
			array( 'datetime', 'key:event_time|format:H:i' ), array( 'datetime', 'key:event_time;|format:H:i' ) ) ),
		array( 'D10.9', '9:00 AM-5:00 PM', 'a two-ended as:time range, in the start field\'s own tokens', array(
			array( 'datetime_range', 'startKey:event_datetime|endKey:event_end_datetime|as:time' ),
			array( 'datetime', 'key:event_datetime;event_end_datetime|as:time' ) ) ),
		array( 'D10.10', '9:00-11:30 am', 'two time-only fields with no `as` print the time range, never labels', array(
			array( 'datetime_range', 'startKey:event_time|endKey:event_end_time' ),
			array( 'datetime', 'key:event_time;event_end_time' ) ) ),
		array( 'D10.11', '9:00 am-5:00 pm', 'a time-only start with a date-time end prints both times and drops the end\'s date', array(
			array( 'datetime_range', 'startKey:event_time|endKey:event_end_datetime' ),
			array( 'datetime', 'key:event_time;event_end_datetime' ) ) ),
		array( 'D10.12', '', 'a missing start reads nothing, even when the end has a value', array(
			array( 'datetime_range', 'startKey:missing_a|endKey:event_end_time' ),
			array( 'datetime', 'key:missing_a;event_end_time' ) ) ),
		array( 'D10.13', 'FB', 'the same missing start takes the stated fallback (it used to print "End time: ..." instead)', array(
			array( 'datetime_range', 'startKey:missing_a|endKey:event_end_time|fallback:FB' ),
			array( 'datetime', 'key:missing_a;event_end_time|fallback:FB' ) ) ),
		array( 'D10.14', '9:00 am', 'a start given only as a time key is a time-only start', array(
			array( 'datetime_single', 'timeKey:event_time' ), array( 'datetime_range', 'startTimeKey:event_time' ),
			array( 'datetime', 'key:+event_time' ), array( 'datetime', 'key:+event_time;' ) ) ),
		array( 'D10.15', '9:00 am-5:00 pm', 'a time-key-only start with a date-time end', array(
			array( 'datetime_range', 'startTimeKey:event_time|endKey:event_end_datetime' ),
			array( 'datetime', 'key:+event_time;event_end_datetime' ) ) ),
		array( 'D10.16', '', 'as:date on a time-only field has no date to show', array(
			array( 'datetime_single', 'key:event_time|as:date' ), array( 'datetime_range', 'startKey:event_time|as:date' ),
			array( 'datetime', 'key:event_time|as:date' ), array( 'datetime', 'key:event_time;|as:date' ) ) ),
	);
	$rows = array();
	foreach ( $time_cases as $case ) {
		list( $id, $expect, $what, $spellings ) = $case;
		foreach ( $spellings as $i => $sp ) {
			$tag    = '{{' . $sp[0] . ' src:post,' . $meta_id . '|' . $sp[1] . '}}';
			$label  = sprintf( '%s%s expect %s (%s)', $id, chr( 97 + $i ), '' === $expect ? 'EMPTY' : '"' . $expect . '"', $what );
			$rows[] = '' === $expect ? bws_fixture_gb_empty_row( $label, $tag ) : bws_fixture_gb_row( $label, $tag );
		}
	}
	$sections[] = bws_fixture_gb_section( 'Datetime D10 - one time display (single, range and merged agree)', $rows );

	// THE `use` READ LIST (FW-81). `page-matrix-post-meta` pins its published and modified dates
	// (manifest v47), so a post verb has a date a label can state. A post verb reads only from a
	// post, so a term and the site print the fallback. `now` moves, so a row that shows it states
	// the current YEAR, which is the one part that cannot differ between two loads (and the one
	// part that needs a re-capture each January, as D0.5 and D9.5 do).
	$sections[] = bws_fixture_gb_section( 'Datetime D11 - verbs and the use list (published, modified, now)', array(
		bws_fixture_gb_row( 'D11.1 expect "March 3, 2025" (the post\'s published date, as a date)', "{{datetime src:post,{$meta_id}|use:published}}" ),
		bws_fixture_gb_row( 'D11.2 expect "April 4, 2025" (the post\'s modified date)', "{{datetime src:post,{$meta_id}|use:modified}}" ),
		bws_fixture_gb_row( 'D11.3 expect "2025-03-03" (a custom format applies to a verb)', "{{datetime src:post,{$meta_id}|use:published|format:Y-m-d}}" ),
		bws_fixture_gb_row( 'D11.4 expect "FB" (a published date carries no time, so as:time has nothing to show)', "{{datetime src:post,{$meta_id}|use:published|as:time|fallback:FB}}" ),
		bws_fixture_gb_row( 'D11.5 expect "Date TBA" (a post verb on a term falls through to the fallback)', "{{datetime src:term,{$sales_id}|use:published|fallback:Date TBA}}" ),
		bws_fixture_gb_row( 'D11.6 expect "Date TBA" (a post verb on the site source)', "{{datetime src:site|use:modified|fallback:Date TBA}}" ),
		bws_fixture_gb_empty_row( 'D11.7 expect EMPTY (a post verb on a term, no fallback stated)', "{{datetime src:term,{$sales_id}|use:modified}}" ),
		bws_fixture_gb_row( 'D11.8 expect "March 3, 2025-August 1, 2030" (published until a field)', "{{datetime src:post,{$meta_id}|use:published;key|key:event_start_date}}" ),
		bws_fixture_gb_row( 'D11.9 expect "August 1, 2030-April 4, 2025" (a field until modified: the order spelled is the order printed)', "{{datetime src:post,{$meta_id}|use:key;modified|key:event_start_date}}" ),
		bws_fixture_gb_row( 'D11.10 expect "March 3-April 4, 2025" (two verbs, no key at all)', "{{datetime src:post,{$meta_id}|use:published;modified}}" ),
		bws_fixture_gb_row( 'D11.11 expect "March 3, 2025 9:15 AM-August 12, 2030 9:00 AM" (a verb takes the time display of the field beside it)', "{{datetime src:post,{$meta_id}|use:published;key|key:event_datetime}}" ),
		bws_fixture_gb_row( 'D11.12 expect the CURRENT YEAR alone (now, alone, as a date)', "{{datetime use:now|as:date|format:Y|showCurrentYear}}" ),
		bws_fixture_gb_row( 'D11.13 expect "2020-" then the current year (from a field until now)', "{{datetime src:site|use:key;now|key:organization_founded|format:Y}}" ),
		bws_fixture_gb_row( 'D11.14 expect the current year, then "-2020" (from now until a field: the same field, the other order)', "{{datetime src:site|use:now;key|key:organization_founded|format:Y}}" ),
		bws_fixture_gb_row( 'D11.15 expect "August 1-9, 2030" (an all-key list is the default: two entries, a range)', "{{datetime src:post,{$meta_id}|use:key;key|key:event_start_date;event_end_date}}" ),
		bws_fixture_gb_row( 'D11.16 expect "August 1-9, 2030" (use:key alone is no use at all, so the two entries still make a range)', "{{datetime src:post,{$meta_id}|use:key|key:event_start_date;event_end_date}}" ),
		bws_fixture_gb_row( 'D11.17 expect "FB" (a key in the list with no key entry is an empty read, and an empty start reads nothing)', "{{datetime src:post,{$meta_id}|use:key;published|fallback:FB}}" ),
		bws_fixture_gb_row( 'D11.18 expect "March 3, 2025-August 1, 2030" (a surplus key entry is ignored)', "{{datetime src:post,{$meta_id}|use:published;key|key:event_start_date;event_end_date}}" ),
		bws_fixture_gb_row( 'D11.19 expect "March 3, 2025" (a key beside a verb-only use is ignored)', "{{datetime src:post,{$meta_id}|use:published|key:event_start_date}}" ),
		bws_fixture_gb_row( 'D11.20 expect "August 1, 2030" (a name that is neither key nor a verb is dropped)', "{{datetime src:post,{$meta_id}|use:nope;key|key:event_start_date}}" ),
		bws_fixture_gb_row( 'D11.21 expect "August 1, 2030" (the old single tag has no use: it reads its key)', "{{datetime_single src:post,{$meta_id}|use:published|key:event_start_date}}" ),
	) );

	// try_datetime (FW-81, FW-193). Each attempt carries its own read; one with no read reuses the
	// previous resolving attempt's whole read. `refs,missing_rel` is an attempt that reads nothing on
	// this page; the two pinned posts are the attempts that do, with different dates (jane's is the
	// May one), so a walk that stopped at the wrong attempt prints the wrong date, not the same one.
	$sections[] = bws_fixture_gb_section( 'Datetime D12 - try_datetime (first attempt that reads wins)', array(
		bws_fixture_gb_row( 'D12.1 expect "August 12, 2030 9:00 AM" (the first attempt reads, so it wins; the second reuses its read and would print May 1)', "{{try_datetime A:src(post,{$meta_id});key(event_datetime)|B:src(post,{$jane_id})}}" ),
		bws_fixture_gb_row( 'D12.2 expect "May 1, 2030 10:00 AM" (the first attempt reads nothing, the second reuses its read and wins)', "{{try_datetime A:src(refs,missing_rel);key(event_datetime)|B:src(post,{$jane_id})}}" ),
		bws_fixture_gb_row( 'D12.3 expect "May 1, 2030 10:00 AM" (= D12.2 through the old try_datetime_single, which still renders)', "{{try_datetime_single A:src(refs,missing_rel)|B:src(post,{$jane_id})|key:event_datetime}}" ),
		bws_fixture_gb_row( 'D12.4 expect "August 1-9, 2030" (two key entries make the attempt a range, and the second attempt reuses them)', "{{try_datetime A:src(refs,missing_rel);key(event_start_date;event_end_date)|B:src(post,{$meta_id})}}" ),
		bws_fixture_gb_row( 'D12.5 expect "August 1-9, 2030" (= D12.4 through the old try_datetime_range)', "{{try_datetime_range A:src(refs,missing_rel)|B:src(post,{$meta_id})|startKey:event_start_date|endKey:event_end_date}}" ),
		bws_fixture_gb_row( 'D12.6 expect "August 1, 2030, 9:00 am" (a date field joined to a time field with +, read by the second attempt)', "{{try_datetime A:src(refs,missing_rel);key(event_start_date+event_time)|B:src(post,{$meta_id})}}" ),
		bws_fixture_gb_row( 'D12.7 expect "March 3, 2025" (a verb read: the published date of the post, from the second attempt)', "{{try_datetime A:src(refs,missing_rel);use(published)|B:src(post,{$meta_id})}}" ),
		bws_fixture_gb_row( 'D12.8 expect "August 1, 2030-March 3, 2025" (a field until published: the whole use list reaches the second attempt)', "{{try_datetime A:src(refs,missing_rel);use(key;published);key(event_start_date)|B:src(post,{$meta_id})}}" ),
		bws_fixture_gb_row( 'D12.9 expect "Date TBA" (every attempt reads nothing, so the fallback prints once)', "{{try_datetime A:src(refs,missing_rel);key(event_datetime)|B:src(site)|fallback:Date TBA}}" ),
		bws_fixture_gb_empty_row( 'D12.10 expect EMPTY (a bare try_datetime has no read and no fallback)', "{{try_datetime}}" ),
		bws_fixture_gb_row( 'D12.11 expect "August 12, 2030 9:00 AM" LINKED to the matrix-post-meta page (the link follows the attempt that won)', "{{try_datetime A:src(post,{$meta_id});key(event_datetime)|linkTo:permalink}}" ),
		bws_fixture_gb_row( 'D12.12 expect "August 12, 2030 9:00 AM" (= D12.1 through the old try_datetime_single, which still renders)', "{{try_datetime_single A:src(post,{$meta_id})|B:src(post,{$jane_id})|key:event_datetime}}" ),
		bws_fixture_gb_row( 'D12.13 expect "August 12, 2030 9:00 AM" (a range that reads nothing falls to the single behind it: each attempt has its own mode)', "{{try_datetime A:src(refs,missing_rel);key(event_start_date;event_end_date)|B:src(post,{$meta_id});key(event_datetime)}}" ),
		bws_fixture_gb_row( 'D12.14 expect "August 1-9, 2030" (the range in the first attempt reads, so it wins over the single behind it)', "{{try_datetime A:src(post,{$meta_id});key(event_start_date;event_end_date)|B:src(post,{$meta_id});key(event_datetime)}}" ),
		bws_fixture_gb_row( 'D12.15 expect "March 3, 2025" (a verb as the last attempt: the published date when the field above read nothing)', "{{try_datetime A:src(refs,missing_rel);key(event_datetime)|B:src(post,{$meta_id});use(published)}}" ),
		bws_fixture_gb_row( 'D12.16 expect "May 1, 2030 10:00 AM" (= D12.2 with the carry-over spelled use(same))', "{{try_datetime A:src(refs,missing_rel);key(event_datetime)|B:src(post,{$jane_id});use(same)}}" ),
		bws_fixture_gb_row( 'D12.17 expect "May 1, 2030 10:00 AM" (each attempt reads its own field: the first names a field the post does not have)', "{{try_datetime A:src(post,{$meta_id});key(no_such_field)|B:src(post,{$jane_id});key(event_datetime)}}" ),
		bws_fixture_gb_row( 'D12.18 expect "May 1, 2030 10:00 AM" (the first attempt has no read, so it prints nothing and the second takes over)', "{{try_datetime A:src(post,{$meta_id})|B:src(post,{$jane_id});key(event_datetime)}}" ),
		bws_fixture_gb_empty_row( 'D12.19 expect EMPTY (the first attempt has no read and nothing follows it)', "{{try_datetime A:src(post,{$meta_id})}}" ),
		bws_fixture_gb_row( 'D12.20 expect "May 1, 2030 10:00 AM" (a use list that needs a field and has none reads nothing; the second attempt states its own read and borrows nothing)', "{{try_datetime A:src(post,{$meta_id});use(key;now)|B:src(post,{$jane_id});key(event_datetime)}}" ),
		bws_fixture_gb_row( 'D12.21 expect "FB" (the same use list alone: an empty read, so the fallback prints once)', "{{try_datetime A:src(post,{$meta_id});use(key;now)|fallback:FB}}" ),
		bws_fixture_gb_row( 'D12.22 expect "August 1, 2030" (a tag-level key is not an option of try_datetime, so the key(event_start_date) in the attempt is what reads)', "{{try_datetime key:event_end_date|A:src(post,{$meta_id});key(event_start_date)}}" ),
		bws_fixture_gb_empty_row( 'D12.23 expect EMPTY (a tag-level key is ignored, and the attempt states no read)', "{{try_datetime key:event_datetime|A:src(post,{$meta_id})}}" ),
		bws_fixture_gb_empty_row( 'D12.24 expect EMPTY (a tag-level key alone is ignored, not recovered into the first attempt)', "{{try_datetime key:event_datetime}}" ),
	) );

	// The Migration Tool on the old tags (FW-81). Every old-form row on this page is rewritten
	// by a run and must print the same afterwards; these are the one shape a run leaves whole: a range
	// that states an end and no start. Each prints its fallback today, a rename would give it a read, so
	// the tool lists it as needing a hand fix and leaves it under its old name.
	$sections[] = bws_fixture_gb_section( 'Datetime D13 - an old range with no start (the Migration Tool leaves it whole)', array(
		bws_fixture_gb_row( 'D13.1 expect "FB" (an end date and no start: the range prints its fallback)', "{{datetime_range src:post,{$meta_id}|endKey:event_end_date|fallback:FB}}" ),
		bws_fixture_gb_empty_row( 'D13.2 expect EMPTY (the same range with no fallback stated)', "{{datetime_range src:post,{$meta_id}|endKey:event_end_date}}" ),
		bws_fixture_gb_row( 'D13.3 expect "FB" (an end time and no start)', "{{datetime_range src:post,{$meta_id}|endTimeKey:event_end_time|fallback:FB}}" ),
		bws_fixture_gb_row( 'D13.4 expect "FB" (= D13.1 through the old try_datetime_range)', "{{try_datetime_range A:src(post,{$meta_id})|endKey:event_end_date|fallback:FB}}" ),
	) );

	// A date-only side beside a timed one (FW-195): the format carries a time because one side
	// has it, and the date-only side shows none, whatever showMidnight says. `event_day` is
	// event_datetime's day; `event_date_dmy` is three days later. The WP time_format is g:i a,
	// which is the time style a date-only start lends the range.
	$sections[] = bws_fixture_gb_section( 'Datetime D14 - a date-only side beside a timed one shows no time', array(
		bws_fixture_gb_row( 'D14.1 expect "August 1-August 12, 2030 5:00 pm" (date-only start, different days)', "{{datetime src:post,{$meta_id}|key:event_start_date;event_end_datetime}}" ),
		bws_fixture_gb_row( 'D14.1b expect "August 1-August 12, 2030 5:00 pm" (= D14.1 through the old datetime_range)', "{{datetime_range src:post,{$meta_id}|startKey:event_start_date|endKey:event_end_datetime}}" ),
		bws_fixture_gb_row( 'D14.2 expect "August 12 9:00 AM-August 15, 2030" (date-only end, different days)', "{{datetime src:post,{$meta_id}|key:event_datetime;event_date_dmy}}" ),
		bws_fixture_gb_row( 'D14.3 expect "August 12, 2030, 5:00 pm" (date-only start, same day: the end\'s time alone)', "{{datetime src:post,{$meta_id}|key:event_day;event_end_datetime}}" ),
		bws_fixture_gb_row( 'D14.4 expect "August 12, 2030, 9:00 AM" (date-only end, same day: the start\'s time alone)', "{{datetime src:post,{$meta_id}|key:event_datetime;event_day}}" ),
		bws_fixture_gb_row( 'D14.5 expect "August 12, 2030, 5:00 pm" (= D14.3 with showMidnight: still no time on the date-only side)', "{{datetime src:post,{$meta_id}|key:event_day;event_end_datetime|showMidnight}}" ),
		bws_fixture_gb_row( 'D14.6 expect "August 12, 2030" (the timed end is the 11:59 PM all-day sentinel, hidden by default)', "{{datetime src:post,{$meta_id}|key:event_day;event_allday_end}}" ),
		bws_fixture_gb_row( 'D14.7 expect "August 12, 2030, 11:59 pm" (= D14.6 with showMidnight)', "{{datetime src:post,{$meta_id}|key:event_day;event_allday_end|showMidnight}}" ),
	) );

	// Literal text in a format (FW-201): a Date/Time Separator with letters prints as text, and a
	// custom Format's escapes stay text when a part is dropped. Single-quoted tag strings, so a
	// backslash reaches the block as typed.
	$dt_src = "{{datetime src:post,{$meta_id}|";
	$sections[] = bws_fixture_gb_section( 'Datetime D15 - letters in a separator or an escaped Format print as text', array(
		bws_fixture_gb_row( 'D15.1 expect "August 1, 2030 at 9:00 am"', $dt_src . 'key:event_start_date+event_time|timeSep: at }}' ),
		bws_fixture_gb_row( 'D15.2 expect "August 1, 2030 at 9:00-11:30 am" (same-day range)', $dt_src . 'key:event_start_date+event_time;+event_end_time|timeSep: at }}' ),
		bws_fixture_gb_row( 'D15.3 expect "August 1 at 9:00 am-August 9, 2030 at 11:30 am" (multi-day range)', $dt_src . 'key:event_start_date+event_time;event_end_date+event_end_time|timeSep: at }}' ),
		bws_fixture_gb_row( 'D15.4 expect "August 1, 2030" (Date Only: the separator leaves with the time)', $dt_src . 'key:event_start_date+event_time|timeSep: at |as:date}}' ),
		bws_fixture_gb_row( 'D15.5 expect "9:00 am" (Time Only)', $dt_src . 'key:event_start_date+event_time|timeSep: at |as:time}}' ),
		bws_fixture_gb_row( 'D15.6 expect "August 1, 2030 on 9:00 am" (o is a year code)', $dt_src . 'key:event_start_date+event_time|timeSep: on }}' ),
		bws_fixture_gb_row( 'D15.7 expect "August 12 at 9:00 AM" (escaped Format as written)', $dt_src . 'key:event_datetime|format:F j \a\t g:i A}}' ),
		bws_fixture_gb_row( 'D15.8 expect "August 12" (escaped Format, Date Only)', $dt_src . 'key:event_datetime|format:F j \a\t g:i A|as:date}}' ),
		bws_fixture_gb_row( 'D15.9 expect "Monday the 12th of August" (escaped words between kept parts stay)', $dt_src . 'key:event_datetime|format:l \t\h\e jS \o\f F, g:i A|as:date}}' ),
		bws_fixture_gb_row( 'D15.10 expect "9:00 AM" (escaped words around the date go with it)', $dt_src . 'key:event_datetime|format:l \t\h\e jS \o\f F, g:i A|as:time}}' ),
		bws_fixture_gb_row( 'D15.11 expect "August 1, 2030, 9:00 am" (default separator, unchanged)', $dt_src . 'key:event_start_date+event_time}}' ),
		bws_fixture_gb_row( 'D15.12 expect "August 12, 2030 at 9:00 AM-5:00 PM" (two combined fields, unchanged)', $dt_src . 'key:event_datetime;event_end_datetime|timeSep: at }}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Datetime D16 - a Timestamp field keeps its time; a leading am/pm stays in front', array(
		bws_fixture_gb_row( 'D16.1 expect "August 12, 2030 6:00 pm" (Timestamp field, shown in the site\'s date and time settings)', $dt_src . 'key:event_timestamp}}' ),
		bws_fixture_gb_row( 'D16.2 expect "6:00 pm" (Timestamp field, Time Only)', $dt_src . 'key:event_timestamp|as:time}}' ),
		bws_fixture_gb_row( 'D16.3 expect "am 9:00-11:30" (shared am/pm written ahead of the hour)', $dt_src . 'key:event_time;event_end_time|as:time|format:a g:i}}' ),
	) );

	// The read control's notices (FW-81, matrix D6.5): each row is for opening in the editor, where
	// the tag's settings name what its reads cannot show. The front end prints what the render
	// takes, which is what the label states; the notice is the editor half.
	$sections[] = bws_fixture_gb_section( 'Datetime D6.5 - open in the editor: the read control names what it cannot show', array(
		bws_fixture_gb_row( 'D6.5.1 expect "March 3, 2025-August 1, 2030"; in the editor a notice names event_end_date, removed on the next change (no read takes it)', "{{datetime src:post,{$meta_id}|use:published;key|key:event_start_date;event_end_date}}" ),
		bws_fixture_gb_row( 'D6.5.2 expect "August 1, 2030, 9:00 am"; in the editor a notice names event_end_time as ignored (a third field joined with +)', "{{datetime src:post,{$meta_id}|key:event_start_date+event_time+event_end_time}}" ),
		bws_fixture_gb_row( 'D6.5.3 expect "August 1-9, 2030"; in the editor two reads show and a notice names event_datetime, removed on the next change (past the most reads)', "{{datetime src:post,{$meta_id}|key:event_start_date;event_end_date;event_datetime}}" ),
		bws_fixture_gb_row( 'D6.5.4 expect "August 1-9, 2030"; in the editor no notice (every field has a read)', "{{datetime src:post,{$meta_id}|key:event_start_date;event_end_date}}" ),
	) );

	return implode( "\n\n", $sections );
}

/**
 * Page content: matrix-links (page-matrix-links).
 *
 * Split axis is the LINK DESTINATION, not source-state: every row here is a fanning tag
 * with Link To set, and what separates them is where each value's anchor points — its
 * term archive, its permalink, or a URL stored on the entity itself. The visible half of
 * per-item link wrapping (text matrix §T11, FW-85).
 *
 * WHAT THE PAGE IS FOR, since the wrapping is already pinned by a harness: the harness
 * asserts the markup, and this page asserts the TARGETS. "Each value links to its own
 * entity" is a claim about hrefs, and an anchor pointing at the wrong sibling renders
 * character-for-character like one pointing at the right sibling unless the entities
 * disagree about where they live. So every entity in every list here has a destination
 * no other entity in that list shares, and the rows are read by following them.
 *
 * WHY THE URL-FIELD HREFS LOOK NOTHING LIKE PERMALINKS. `profile_url` holds an external
 * address on example.test, deliberately unrelated to the staff single's own permalink:
 * LK.2 and LK.3 print the SAME three names and differ only in where they point, so a
 * key-mode read that fell through to the permalink route would otherwise produce a row
 * that still looks entirely correct.
 *
 * LK.1b IS NOT DECORATION. Every other row on the page prints anchors, so a build that
 * wrapped unconditionally — ignoring Link To rather than honouring it — would pass all of
 * them. The one row with no Link To set is what that build fails.
 *
 * WHY THE TERM ROWS TAKE A HOP TO GET THERE. This page is assigned no department term of
 * its own: the count of every department term is printed on /matrix-loops/ (QL3.2), so
 * assigning one here moves a baseline this corpus has nothing to say about — measured,
 * and the manifest's `post_terms` note records the numbers. The rows hop to
 * /matrix-terms-mixed/ and walk the three departments it already carries, which costs one
 * chain step and changes no other page. What the row asserts is unaffected: the values are
 * still terms, and each still has to point at its own archive.
 */
function bws_fixture_page_content_matrix_links() {
	$sections = array();

	$sections[] = bws_fixture_gb_section( 'Links LK - a fanning tag links EACH value, to its OWN entity (FW-85)', array(
		// The ambient control. This page carries one corpus and nothing else, so without
		// a row reading the page itself, a page rendering no tags of ours at all would
		// look the same as every list below coming back empty.
		bws_fixture_gb_row( 'LK.0 the ambient control: this page renders our tags at all (-> Matrix: Per-Item Links)', '{{text use:title}}' ),
		bws_fixture_gb_row( 'LK.1 TERM list, each term linked to ITS OWN archive (-> Sales -> /department/sales/, Support -> /department/support/, Warehouse -> /department/warehouse/; three different archives, and the comma sits outside all three anchors)', '{{text src:refs,link_term_host;terms,department|use:title|limit:0|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'LK.1b the same list with NO Link To set (-> Sales, Support, Warehouse as plain text, no anchors anywhere - the row a build that wraps regardless of the setting fails)', '{{text src:refs,link_term_host;terms,department|use:title|limit:0}}' ),
		bws_fixture_gb_row( 'LK.2 POST list, each post linked to ITS OWN permalink (-> Jane Partner -> /staff/jane-partner/, Tom Associate -> /staff/tom-associate/, Fixture Ref Target -> /staff/fixture-ref/)', '{{text src:refs,link_staff|use:title|limit:0|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'LK.3 the SAME three posts linked through a PER-ENTITY URL field (-> the same three names, each anchored to its own https://example.test/profiles/<slug>/ - three hrefs that are not permalinks, which is what separates this row from LK.2)', '{{text src:refs,link_staff|use:title|limit:0|linkTo:key|linkKey:profile_url}}' ),
		bws_fixture_gb_row( 'LK.4 MIXED list, exactly one member with no URL to point at (-> Jane Partner anchored, Fixture Root Entity as PLAIN TEXT between two anchors, Tom Associate anchored - one empty field costs its own value its link and nothing else its own)', '{{text src:refs,link_staff_gap|use:title|limit:0|linkTo:key|linkKey:profile_url}}' ),
		// The try_ TWINS of LK.2 and LK.4 (FW-136 ticket 04, fold-test-matrix.md §F9b).
		// Since try_title resolves each attempt through the BASE seam, a fanning attempt
		// rides the same list fold the base tag does — so these two must print exactly what
		// the rows above them print. Before the flip both rendered the names JOINED AND
		// UNLINKED, which is the FW-135 defect the merge dissolves rather than patches.
		bws_fixture_gb_row( 'LK.5 try_ twin of LK.2: a fanning ATTEMPT links each post to ITS OWN permalink (-> same three names and hrefs as LK.2; was joined and unlinked)', '{{try_title A:src(refs,link_staff)|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'LK.6 try_ twin of LK.4: one member with no stored URL prints PLAIN between two anchors (-> same as LK.4; an unresolvable value costs its own link and no sibling\'s)', '{{try_title A:src(refs,link_staff_gap)|linkTo:key|linkKey:profile_url}}' ),
		// The DATETIME pair (FW-136 ticket 07, fold-test-matrix.md §F9b.4d). A third family
		// reading the same three posts, and the reason it is worth its own pair: LK.5's
		// values ARE the entity's own title, so a build that took the link from the VALUE
		// rather than from the source it was read off would still look right there. A date
		// says nothing about where it lives, so this row only passes when the identity
		// travelled with the source.
		//
		// TWO values, not three: Fixture Ref Target carries no event_datetime, and the fold
		// drops an empty read rather than printing an anchor around nothing.
		bws_fixture_gb_row( 'LK.7 DATE list, each date linked to ITS OWN post (-> May 1, 2030 10:00 AM -> /staff/jane-partner/, June 1, 2030 11:00 AM -> /staff/tom-associate/; two values, since the third staff post has no date)', '{{datetime_single src:refs,link_staff|key:event_datetime|limit:0|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'LK.8 try_ twin of LK.7: a fanning ATTEMPT links each date to ITS OWN post (-> byte for byte what LK.7 prints; was the two dates joined and unlinked)', '{{try_datetime_single A:src(refs,link_staff)|key:event_datetime|linkTo:permalink}}' ),
		// The RANGE pair (FW-136 ticket 08, fold-test-matrix.md §F9b.4e) — the fourth and
		// last family FW-135 dissolves on. What it adds over LK.8, which is why the range
		// earns its own pair rather than riding the single's: a range is TWO reads joined
		// by rangeSep before the fold ever sees it, so this is the one row where the
		// per-item wrap has to go around an already-assembled pair. The anchor sits
		// outside the whole range, and `sep` still joins whole ranges between anchors.
		//
		// TWO values, not three, for the same reason LK.7 gives.
		bws_fixture_gb_row( 'LK.9 RANGE list, each whole range linked to ITS OWN post (-> May 1 10:00 AM-May 3, 2030 3:00 PM -> /staff/jane-partner/, June 1 11:00 AM-June 5, 2030 12:00 PM -> /staff/tom-associate/; the anchor wraps the whole range, the comma between them does not)', '{{datetime_range src:refs,link_staff|startKey:event_datetime|endKey:event_end_datetime|limit:0|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'LK.10 try_ twin of LK.9: a fanning ATTEMPT links each whole range to ITS OWN post (-> byte for byte what LK.9 prints; was the two ranges joined and unlinked)', '{{try_datetime_range A:src(refs,link_staff)|startKey:event_datetime|endKey:event_end_datetime|linkTo:permalink}}' ),
	) );

	// FW-191 (text matrix §T11): the STATED FALLBACK links when the read reached exactly one
	// entity, and prints plain otherwise. No staff post, term or site option carries
	// `nickname`, so every row below prints its fallback. {{title}} has no rows: it states
	// no fallback.
	$jane_id  = function_exists( 'bws_fixture_seeded_post_id' ) ? bws_fixture_seeded_post_id( 'jane-partner', 'staff' ) : false;
	$root_id  = function_exists( 'bws_fixture_seeded_post_id' ) ? bws_fixture_seeded_post_id( 'fixture-root', 'staff' ) : false;
	$meta_id  = function_exists( 'bws_fixture_seeded_post_id' ) ? bws_fixture_seeded_post_id( 'matrix-post-meta', 'page' ) : false;
	$sales_id = function_exists( 'bws_fixture_seeded_term_id' ) ? bws_fixture_seeded_term_id( 'sales', 'department' ) : false;
	if ( ! $jane_id || ! $root_id || ! $meta_id || ! $sales_id ) {
		$sections[] = bws_fixture_gb_text_block( 'FALLBACK-LINK FIXTURE ERROR: jane-partner, fixture-root, matrix-post-meta or the sales term was not found. Reseed staff + pages + terms before this page.', 'fw191-fixture-error' );
		return implode( "\n\n", $sections );
	}
	$miss = 'use:key|key:nickname|fallback:No nickname';
	$sections[] = bws_fixture_gb_section( 'Links LK - a stated fallback links to the ONE entity read, else prints plain (FW-191)', array(
		bws_fixture_gb_row( 'LK.11 PINNED post (-> No nickname anchored to /staff/jane-partner/)', "{{text src:post,{$jane_id}|{$miss}|linkTo:permalink}}" ),
		bws_fixture_gb_row( 'LK.12 PINNED term (-> No nickname anchored to /department/sales/)', "{{text src:term,{$sales_id}|{$miss}|linkTo:permalink}}" ),
		bws_fixture_gb_row( 'LK.13 RELATED post, one read (-> No nickname anchored to /staff/jane-partner/)', "{{text src:refs,link_staff|limit:1|{$miss}|linkTo:permalink}}" ),
		bws_fixture_gb_row( 'LK.14 srcTermIn, one term read (-> No nickname anchored to /department/sales/)', "{{text src:refs,link_term_host|srcTermIn:department|limit:1|{$miss}|linkTo:permalink}}" ),
		bws_fixture_gb_row( 'LK.15 NO src, this page (-> No nickname anchored to /matrix-links/)', "{{text {$miss}|linkTo:permalink}}" ),
		bws_fixture_gb_row( 'LK.16 src:site (-> No nickname anchored to the home page)', "{{text src:site|{$miss}|linkTo:permalink}}" ),
		bws_fixture_gb_row( 'LK.17 newTab applies (-> No nickname anchored to /staff/jane-partner/, opening in a new tab)', "{{text src:post,{$jane_id}|{$miss}|linkTo:permalink|newTab:true}}" ),
		bws_fixture_gb_row( 'LK.18 FAN of two (-> No nickname as PLAIN text: two staff posts read, so it belongs to neither)', "{{text src:refs,link_staff|limit:2|{$miss}|linkTo:permalink}}" ),
		bws_fixture_gb_row( 'LK.19 repeater ROWS (-> No nickname as PLAIN text: a row has no URL)', "{{text src:post,{$meta_id};rows,team_members|{$miss}|linkTo:permalink}}" ),
		bws_fixture_gb_row( 'LK.20 Link To a URL field the entity leaves empty (-> No nickname as PLAIN text: Fixture Root Entity has no profile_url)', "{{text src:post,{$root_id}|{$miss}|linkTo:key|linkKey:profile_url}}" ),
	) );

	// FW-191 ticket 03 (datetime-test-matrix.md D9.66): the same rule for the date tags. No
	// entity carries `missing_dt_field`, so every row prints its stated fallback.
	$dmiss      = 'key:missing_dt_field|fallback:Date TBA';
	$sections[] = bws_fixture_gb_section( 'Links LK - a stated DATE fallback links to the ONE entity read, else prints plain (FW-191)', array(
		bws_fixture_gb_row( 'LK.21 datetime PINNED post (-> Date TBA anchored to /matrix-post-meta/)', "{{datetime src:post,{$meta_id}|{$dmiss}|linkTo:permalink}}" ),
		bws_fixture_gb_row( 'LK.22 datetime PINNED term (-> Date TBA anchored to /department/sales/)', "{{datetime src:term,{$sales_id}|{$dmiss}|linkTo:permalink}}" ),
		bws_fixture_gb_row( 'LK.23 datetime RELATED post, one read (-> Date TBA anchored to /staff/jane-partner/)', "{{datetime src:refs,link_staff|limit:1|{$dmiss}|linkTo:permalink}}" ),
		bws_fixture_gb_row( 'LK.24 datetime NO src, this page (-> Date TBA anchored to /matrix-links/)', "{{datetime {$dmiss}|linkTo:permalink}}" ),
		bws_fixture_gb_row( 'LK.25 datetime src:site (-> Date TBA anchored to the home page)', "{{datetime src:site|{$dmiss}|linkTo:permalink}}" ),
		bws_fixture_gb_row( 'LK.26 datetime FAN of two (-> Date TBA as PLAIN text: two staff posts read, so it belongs to neither)', "{{datetime src:refs,link_staff|limit:2|{$dmiss}|linkTo:permalink}}" ),
		bws_fixture_gb_row( 'LK.27 datetime repeater ROWS (-> Date TBA as PLAIN text: a row has no URL)', "{{datetime src:post,{$meta_id};rows,team_members|{$dmiss}|linkTo:permalink}}" ),
		bws_fixture_gb_row( 'LK.28 datetime_single PINNED post (-> the twin of LK.21: Date TBA anchored to /matrix-post-meta/)', "{{datetime_single src:post,{$meta_id}|{$dmiss}|linkTo:permalink}}" ),
		bws_fixture_gb_row( 'LK.29 datetime_range PINNED post (-> FB anchored to /matrix-post-meta/)', "{{datetime_range src:post,{$meta_id}|startKey:missing_a|endKey:missing_b|fallback:FB|linkTo:permalink}}" ),
		bws_fixture_gb_row( 'LK.30 datetime reading ONLY now, no source (-> the current year as PLAIN text: it reads no entity)', "{{datetime use:now|as:date|format:Y|showCurrentYear|linkTo:permalink}}" ),
	) );

	// FW-191 ticket 04 (text-test-matrix.md §T11): a try_ fallback links when every attempt's
	// read agrees on one entity. Same missing fields as above, so every walk exhausts.
	$sections[] = bws_fixture_gb_section( 'Links LK - a try_ fallback links when EVERY attempt read the same ONE entity (FW-191)', array(
		bws_fixture_gb_row( 'LK.31 try_text, two fields of ONE post (-> No nickname anchored to /staff/jane-partner/)', "{{try_text A:src(post,{$jane_id});key(nickname)|B:src(same);key(nickname_alt)|fallback:No nickname|linkTo:permalink}}" ),
		bws_fixture_gb_row( 'LK.32 try_text, this page then the site (-> No nickname as PLAIN text: two sources, so it belongs to neither)', '{{try_text A:key(nickname)|B:src(site);key(nickname)|fallback:No nickname|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'LK.33 try_text, a slot that resolved nothing is ignored (-> No nickname anchored to /staff/jane-partner/)', "{{try_text A:src(refs,no_such_rel);key(nickname)|B:src(post,{$jane_id});key(nickname)|fallback:No nickname|linkTo:permalink}}" ),
		bws_fixture_gb_row( 'LK.34 try_text, a slot that read two staff posts (-> No nickname as PLAIN text: it belongs to neither)', '{{try_text A:src(refs,link_staff);key(nickname);limit(2)|fallback:No nickname|linkTo:permalink}}' ),
		bws_fixture_gb_row( 'LK.35 try_datetime, two fields of ONE post (-> Date TBA anchored to /matrix-post-meta/)', "{{try_datetime A:src(post,{$meta_id});key(missing_dt_field)|B:src(same);key(missing_dt_alt)|fallback:Date TBA|linkTo:permalink}}" ),
		bws_fixture_gb_row( 'LK.36 try_datetime, this page then the site (-> Date TBA as PLAIN text: two sources, so it belongs to neither)', '{{try_datetime A:key(missing_dt_field)|B:src(site);key(missing_dt_field)|fallback:Date TBA|linkTo:permalink}}' ),
	) );

	return implode( "\n\n", $sections );
}

/**
 * matrix-core-blocks — tags inside CORE blocks (FW-156; blueprint v34).
 *
 * The page's axis is WHICH BLOCK a tag sits in, which no other page splits on. Rows are
 * written against the testbed's settings baseline (manifest `wp_options`): core/paragraph,
 * core/heading, core/list-item, core/table, core/button, core/verse, core/preformatted,
 * core/code, core/pullquote, core/details, core/file, core/read-more, core/group, core/html,
 * and core/navigation-link are SELECTED, core/image (unclassified) and core/freeform are not. A row is a label block (GB text, so it never carries a
 * literal tag) followed by the core block under test: when the tag blanks the block, as
 * `{{table}}` does in an inline-only block, the label stands alone, which is the
 * expectation and not missing fixture (bws_fixture_gb_empty_row() has the same reason).
 *
 * THE PAGE'S OWN VALUES ARE THE CONTRAST (manifest `post_fields`): `role` Director against
 * the two repeater rows' Design / Platform, `main_line` (919) 555-0134 against the two
 * staff singles' own. A loop row that read the page prints Director, not a row's word.
 *
 * SURVEY (§CB6) has no page row of its own beyond the core/table cells here and CB6.6/CB6.7:
 * the block widget it must also reach is seeded in `wp_options` and held by no sidebar, so
 * nothing can render it. CB6.6 and CB6.7 are the visible twins of the two strings (a
 * deprecated name, an unregistered one) the widget holds beside its registered pair. The
 * matrix states that exception.
 *
 * @since 1.24.0
 * @return string
 */
function bws_fixture_page_content_matrix_core_blocks() {
	$meta_id = function_exists( 'bws_fixture_seeded_post_id' ) ? bws_fixture_seeded_post_id( 'matrix-post-meta', 'page' ) : false;
	$jane_id = function_exists( 'bws_fixture_seeded_post_id' ) ? bws_fixture_seeded_post_id( 'jane-partner', 'staff' ) : false;
	$tom_id  = function_exists( 'bws_fixture_seeded_post_id' ) ? bws_fixture_seeded_post_id( 'tom-associate', 'staff' ) : false;
	if ( ! $meta_id || ! $jane_id || ! $tom_id ) {
		return bws_fixture_gb_text_block(
			'MATRIX-CORE-BLOCKS FIXTURE ERROR: the "matrix-post-meta" page or the two staff singles were not found. Reseed them before this page.',
			'matrix-core-blocks-missing-source'
		);
	}

	// Core block markup, as the editor saves it. $inner is the tag string or the text around one.
	$paragraph = static function ( $inner ) {
		return "<!-- wp:paragraph -->\n<p>{$inner}</p>\n<!-- /wp:paragraph -->";
	};
	$heading   = static function ( $inner ) {
		return "<!-- wp:heading {\"level\":3} -->\n<h3 class=\"wp-block-heading\">{$inner}</h3>\n<!-- /wp:heading -->";
	};
	$list      = static function ( $inner ) {
		return "<!-- wp:list -->\n<ul class=\"wp-block-list\"><!-- wp:list-item -->\n<li>{$inner}</li>\n<!-- /wp:list-item --></ul>\n<!-- /wp:list -->";
	};
	$table     = static function ( $inner ) {
		return "<!-- wp:table -->\n<figure class=\"wp-block-table\"><table class=\"has-fixed-layout\"><tbody><tr><td>{$inner}</td></tr></tbody></table></figure>\n<!-- /wp:table -->";
	};
	$button    = static function ( $text, $href ) {
		return "<!-- wp:buttons -->\n<div class=\"wp-block-buttons\"><!-- wp:button -->\n<div class=\"wp-block-button\"><a class=\"wp-block-button__link wp-element-button\" href=\"{$href}\">{$text}</a></div>\n<!-- /wp:button --></div>\n<!-- /wp:buttons -->";
	};
	$verse     = static function ( $inner ) {
		return "<!-- wp:verse -->\n<pre class=\"wp-block-verse\">{$inner}</pre>\n<!-- /wp:verse -->";
	};
	$preformat = static function ( $inner ) {
		return "<!-- wp:preformatted -->\n<pre class=\"wp-block-preformatted\">{$inner}</pre>\n<!-- /wp:preformatted -->";
	};
	$code      = static function ( $inner ) {
		return "<!-- wp:code -->\n<pre class=\"wp-block-code\"><code>{$inner}</code></pre>\n<!-- /wp:code -->";
	};
	$pullquote = static function ( $inner ) {
		return "<!-- wp:pullquote -->\n<figure class=\"wp-block-pullquote\"><blockquote><p>{$inner}</p></blockquote></figure>\n<!-- /wp:pullquote -->";
	};
	// The tag sits in the summary; the body is a paragraph with no tag.
	$details   = static function ( $inner ) {
		return "<!-- wp:details -->\n<details class=\"wp-block-details\"><summary>{$inner}</summary><!-- wp:paragraph -->\n<p>The details body.</p>\n<!-- /wp:paragraph --></details>\n<!-- /wp:details -->";
	};
	$file      = static function ( $inner ) {
		return "<!-- wp:file -->\n<div class=\"wp-block-file\"><a href=\"#\">{$inner}</a></div>\n<!-- /wp:file -->";
	};
	// A dynamic block: its text is the `content` attribute, so the tag rides in the comment's JSON.
	$readmore  = static function ( $inner ) {
		return "<!-- wp:read-more {\"content\":\"{$inner}\"} /-->";
	};
	// A container: the tag sits in a child block; the group itself holds no text.
	$group     = static function ( $child ) {
		return "<!-- wp:group -->
<div class=\"wp-block-group\">{$child}</div>
<!-- /wp:group -->";
	};
	// core/html takes raw markup, so the tag sits in a div.
	$html      = static function ( $inner ) {
		return "<!-- wp:html -->
<div class=\"custom\">{$inner}</div>
<!-- /wp:html -->";
	};
	// core/navigation-link is only valid inside core/navigation; its label is a comment attribute.
	$navlink   = static function ( $inner ) {
		return "<!-- wp:navigation -->
<!-- wp:navigation-link {\"label\":\"{$inner}\",\"type\":\"custom\",\"url\":\"" . esc_url( home_url( '/matrix-core-blocks/' ) ) . "\",\"kind\":\"custom\"} /-->
<!-- /wp:navigation -->";
	};
	// core/freeform (the Classic block) as the editor saves it: undelimited, so it has no block name.
	$freeraw   = static function ( $inner ) {
		return "<p>{$inner}</p>";
	};
	// core/image is NOT classified, so it is the unselected control: the tag sits in its caption.
	$image_id  = function_exists( 'bws_fixture_seeded_attachment_id' ) ? bws_fixture_seeded_attachment_id( 'fixture-photo' ) : false;
	$image_url = $image_id ? (string) wp_get_attachment_url( $image_id ) : '';
	$image     = static function ( $inner ) use ( $image_url ) {
		return "<!-- wp:image -->\n<figure class=\"wp-block-image\"><img src=\"" . esc_url( $image_url ) . "\" alt=\"\"/><figcaption class=\"wp-element-caption\">{$inner}</figcaption></figure>\n<!-- /wp:image -->";
	};
	// A label block, then the core block under test.
	$row       = static function ( $label, $core ) {
		return bws_fixture_gb_text_block( $label . ':', 'cb-label:' . $label ) . "\n\n" . $core;
	};

	$role  = '{{text key:role}}';
	$plain = '{{content use:key|key:bws_block_plain}}';
	$inl   = '{{content use:key|key:bws_block_inline}}';
	$tbl   = "{{table src:post,{$meta_id};rows,team_members|A:header(Name);key(name)|B:header(Role);key(role)}}";
	// The same tag with GB's Required to render turned off (the editor writes `required:false` first).
	$tbl_optional = "{{table required:false|src:post,{$meta_id};rows,team_members|A:header(Name);key(name)|B:header(Role);key(role)}}";

	$sections = array();

	// CB1 - text: a selected block renders, an unselected one prints as typed.
	$sections[] = bws_fixture_gb_section( 'Text CB1 - a tag in a SELECTED core block renders; in an unselected one it prints as typed (FW-156)', array(
		$row( 'CB1.1 core/paragraph, selected (-> Director)', $paragraph( $role ) ),
		$row( 'CB1.2 core/heading, selected (-> Director, as a level 3 heading)', $heading( $role ) ),
		$row( 'CB1.3 core/list-item, selected (-> Director, as the one bullet)', $list( $role ) ),
		$row( 'CB1.4 core/table cell, selected (-> Director, in the one cell)', $table( $role ) ),
		bws_fixture_gb_row( 'CB1.5 the GB text block control (-> Director)', $role ),
		$row( 'CB1.6 core/image caption, NOT selected (-> the tag printed literally, as typed)', $image( $role ) ),
		$row( 'CB1.7 core/image caption, NOT selected, an email tag (-> the tag printed literally, as typed)', $image( '{{email key:contact_email}}' ) ),
	) );

	// CB2 - loop context: a selected core block inside a loop reads the loop item.
	$staff_query = array(
		'post_type'      => 'staff',
		'post__in'       => array( (int) $jane_id, (int) $tom_id ),
		'orderby'        => 'post__in',
		'posts_per_page' => 2,
	);
	$loop_item   = static function ( $tag ) use ( $paragraph ) {
		return bws_fixture_gb_text_block( 'GB text: ' . $tag, 'cb-loop-gb:' . $tag ) . "\n\n" . $paragraph( 'core/paragraph: ' . $tag );
	};
	$sections[]  = bws_fixture_gb_section( 'Text CB2 - inside a loop a selected core block reads the LOOP ITEM, never the page (FW-156 Invariant 2)', array(
		bws_fixture_gb_text_block( 'CB2.1 repeater rows, a GB Pro post_meta loop over this page team_members (-> per row the GB text block and core/paragraph agree: Design and Design, then Platform and Platform; Director would be the page leaking in):', 'cb-label:CB2.1' ),
		bws_fixture_gb_query_loop_blocks(
			array( 'meta_key' => 'team_members', 'meta_key_id' => '', 'posts_per_page' => '-1' ),
			$loop_item( $role ),
			'cb-loop-repeater',
			'post_meta'
		),
		bws_fixture_gb_text_block( 'CB2.2 WP_Query loop over Jane Partner then Tom Associate (-> per post both agree: (555) 200-3000, then (555) 200-4000; (919) 555-0134 would be the page leaking in):', 'cb-label:CB2.2' ),
		bws_fixture_gb_query_loop_blocks(
			$staff_query,
			$loop_item( '{{text use:key|key:main_line}}' ),
			'cb-loop-staff'
		),
	) );

	// CB3 - content: block markup is reduced to inline text in an inline-only block.
	$sections[] = bws_fixture_gb_section( 'Content CB3 - the content tag in an inline-only core block is reduced to inline text; a GB container is untouched (FW-156)', array(
		$row( 'CB3.1 core/paragraph, two-paragraph value (-> ONE paragraph: Plain line one. Plain line two. with one space between, no nested paragraph)', $paragraph( $plain ) ),
		$row( 'CB3.2 core/heading, the same value (-> Plain line one. Plain line two. inside the one heading)', $heading( $plain ) ),
		$row( 'CB3.3 core/paragraph, a formatted value (-> Formatted one, with a soft line break. Formatted two. in one paragraph)', $paragraph( '{{content use:key|key:bws_block_formatted}}' ) ),
		$row( 'CB3.4 core/paragraph, a bare run from a stated fallback (-> Nothing stored. unchanged)', $paragraph( '{{content use:key|key:bws_missing_key|fallback:Nothing stored.}}' ) ),
		$row( 'CB3.5 core/paragraph, a value carrying inline tags (-> Open weekdays in bold and holidays in italics, then our hours as a LINK to example.test/hours/: all three kept)', $paragraph( $inl ) ),
		$row( 'CB3.6 core/button, the same value (-> the button is hidden: content is refused in a button; only the empty buttons wrapper remains, matrix note N1)', $button( $inl, '#' ) ),
		bws_fixture_gb_block_host_row( 'CB3.7 GB text block control (-> TWO separate paragraphs: Plain line one. / Plain line two.)', $plain ),
	) );

	// CB4 - the link wrap: a core/button gets the bare value, a GB block still wraps.
	$link_tag   = '{{text key:role|linkTo:permalink}}';
	$mail_tag   = '{{email key:contact_email}}';
	$phone_tag  = '{{phone key:main_line}}';
	$sections[] = bws_fixture_gb_section( 'Link wrap CB4 - in core/button a tag that would print a link prints the BARE value, in the text and in the href; a GB block still wraps (FW-156)', array(
		$row( 'CB4.1 core/button, a text tag with Link To (-> button text Director with no anchor inside the button; the link holds the same bare value, which GB makes http://Director because a link with no scheme gets one)', $button( $link_tag, $link_tag ) ),
		$row( 'CB4.2 core/button, email (-> button text blocks@example.test with no mailto; the link holds the same bare value, which GB makes http://blocks@example.test because a link with no scheme gets one)', $button( $mail_tag, $mail_tag ) ),
		$row( 'CB4.3 core/button, phone (-> button text (919) 555-0134 with no tel; the link holds the same bare value, which GB makes http://(919)%20555-0134 because a link with no scheme gets one)', $button( $phone_tag, $phone_tag ) ),
		$row( 'CB4.7 core/button, the author types the scheme: mailto: before the email tag in the link (-> button text blocks@example.test; href mailto:blocks@example.test, a working mail link)', $button( $mail_tag, 'mailto:' . $mail_tag ) ),
		$row( 'CB4.8 core/button, tel: before the phone tag, the stored (919) 555-0134 (-> button text (919) 555-0134; href tel:(919)%20555-0134, spaces percent-encoded by GB)', $button( $phone_tag, 'tel:' . $phone_tag ) ),
		$row( 'CB4.9 core/button, tel: before the phone tag, a field stored as +19195550134 (-> button text +19195550134; href tel:+19195550134, digits only)', $button( '{{phone key:sms_number}}', 'tel:{{phone key:sms_number}}' ) ),
		bws_fixture_gb_row( 'CB4.4 GB text block, the same Link To (-> Director as a link to /matrix-core-blocks/)', $link_tag ),
		bws_fixture_gb_row( 'CB4.5 GB text block, email (-> blocks@example.test as a mailto link)', $mail_tag ),
		bws_fixture_gb_row( 'CB4.6 GB text block, phone (-> (919) 555-0134 as a tel link)', $phone_tag ),
	) );

	// CB5 - table: refused in an inline-only block, which blanks the block; a GB block renders it.
	$sections[] = bws_fixture_gb_section( 'Table CB5 - the table tag in an inline-only core block prints nothing, so the block is hidden; a GB block renders it (FW-156)', array(
		$row( 'CB5.1 core/paragraph (-> EMPTY: nothing follows this label)', $paragraph( $tbl ) ),
		$row( 'CB5.2 core/heading (-> EMPTY: nothing follows this label)', $heading( $tbl ) ),
		$row( 'CB5.3 core/table cell (-> EMPTY: the whole table block is hidden, nothing follows this label)', $table( $tbl ) ),
		$row( 'CB5.4 core/button (-> the button is hidden; only the empty buttons wrapper around it remains, matrix note N1)', $button( $tbl, '#' ) ),
		bws_fixture_gb_block_host_row( 'CB5.5 GB text block control (-> a 2-row table: Alice Adams / Engineering, Bob Brown / Operations, read off matrix-post-meta)', $tbl ),
		$row( 'CB5.6 core/paragraph, Required to render OFF (-> the block stays, as an EMPTY paragraph: an empty line follows this label)', $paragraph( $tbl_optional ) ),
		$row( 'CB5.7 core/table cell, Required to render OFF (-> the table block stays, its one cell EMPTY)', $table( $tbl_optional ) ),
		$row( 'CB5.8 core/button, Required to render OFF (-> the button stays with NO TEXT: an empty link inside the buttons wrapper)', $button( $tbl_optional, '#' ) ),
	) );

	// CB6 - the three strings the seeded block widget also holds (manifest `widget_block`, FW-73):
	// the widget itself renders nowhere, so these are its visible twins. The first two names are
	// not registered, so a selected block prints each as typed; the third is a registered tag
	// carrying a legacy option, so it prints its value.
	$sections[] = bws_fixture_gb_section( 'Survey CB6 - the three tags the seeded block widget holds, in a SELECTED core block: the deprecated and the unregistered name print as typed, the registered tag with a legacy option prints its value (FW-73)', array(
		$row( 'CB6.6 core/paragraph, a deprecated tag name (-> the tag printed literally, as typed)', $paragraph( '{{post_custom_datetime_single date_time_field:event_midnight}}' ) ),
		$row( 'CB6.7 core/paragraph, an unregistered tag name (-> the tag printed literally, as typed)', $paragraph( '{{bws_fixture_unregistered key:role}}' ) ),
		$row( 'CB6.16 core/paragraph, a registered tag carrying the legacy option fallback_text (-> Varsity; the legacy option changes nothing here, so a migrate must not change this line)', $paragraph( 'Team: {{text src:site|fixed:Varsity|fallback_text:none}}' ) ),
	) );

	// CB7 - the text-holding kinds (FW-156 core-block kinds): per block, the text tag, the content
	// tag and the table tag, grouped by tag in Catalog order.
	$link_role  = '{{text key:role|linkTo:permalink}}';
	$sections[] = bws_fixture_gb_section( 'Text CB7 - a text tag in each text-holding core block (FW-156)', array(
		$row( 'CB7.1 core/verse (-> Director, inside the verse block)', $verse( $role ) ),
		$row( 'CB7.2 core/preformatted (-> Director, inside the preformatted block)', $preformat( $role ) ),
		$row( 'CB7.3 core/code (-> Director, inside the code block)', $code( $role ) ),
		$row( 'CB7.4 core/pullquote (-> Director, as the pullquote text)', $pullquote( $role ) ),
		$row( 'CB7.5 core/details summary (-> Director as the summary; the body line The details body. is untouched)', $details( $role ) ),
		$row( 'CB7.6 core/file link text (-> Director as the file link text)', $file( $role ) ),
		$row( 'CB7.7 core/read-more link text (-> Director as the link text, linking to this page; the hidden screen-reader suffix is WordPress own)', $readmore( $role ) ),
		$row( 'CB7.8 core/file link text, Link To (-> Director as the file link text, the bare value: no anchor nested inside the file link, same as CB7.6)', $file( $link_role ) ),
		$row( 'CB7.9 core/read-more link text, Link To (-> Director as the link text, the bare value: no anchor nested inside the read-more link, same as CB7.7)', $readmore( $link_role ) ),
		$row( 'CB7.24 core/group around a core/image whose caption holds the tag (-> the tag printed literally: enabling the group does nothing for its child)', $group( $image( $role ) ) ),
		$row( 'CB7.25 core/group around a core/paragraph (-> Director: the paragraph is enabled in its own right)', $group( $paragraph( $role ) ) ),
		$row( 'CB7.26 core/html (-> Director inside the div)', $html( $role ) ),
		$row( 'CB7.27 core/navigation-link inside core/navigation (-> Director as the link label)', $navlink( $role ) ),
		$row( 'CB7.28 core/navigation-link inside core/navigation, Link To (-> Director as the label, the bare value: no anchor nested inside the navigation link)', $navlink( $link_role ) ),
	) );
	$sections[] = bws_fixture_gb_section( 'Content CB7 - the content tag in each text-holding core block: preformatted blocks join with a newline, inline ones with a space, link blocks are hidden (FW-156)', array(
		$row( 'CB7.10 core/verse (-> TWO lines inside the verse block: Plain line one. then Plain line two., joined by a newline)', $verse( $plain ) ),
		$row( 'CB7.11 core/preformatted (-> TWO lines: Plain line one. then Plain line two., joined by a newline)', $preformat( $plain ) ),
		$row( 'CB7.12 core/code (-> TWO lines: Plain line one. then Plain line two., joined by a newline)', $code( $plain ) ),
		$row( 'CB7.13 core/pullquote (-> ONE line: Plain line one. Plain line two., joined by a space)', $pullquote( $plain ) ),
		$row( 'CB7.14 core/details summary (-> ONE line as the summary: Plain line one. Plain line two., joined by a space)', $details( $plain ) ),
		$row( 'CB7.15 core/file (-> EMPTY: the file block is hidden, nothing follows this label)', $file( $plain ) ),
		$row( 'CB7.16 core/read-more (-> EMPTY: the read-more block is hidden, nothing follows this label)', $readmore( $plain ) ),
		$row( 'CB7.30 core/html (-> TWO paragraphs kept: Plain line one. and Plain line two., no strip)', $html( $plain ) ),
		$row( 'CB7.31 core/navigation-link inside core/navigation (-> EMPTY: the link is hidden, nothing follows this label)', $navlink( $plain ) ),
	) );
	$sections[] = bws_fixture_gb_section( 'Table CB7 - the table tag in each text-holding core block prints nothing, so the block is hidden (FW-156)', array(
		$row( 'CB7.17 core/verse (-> EMPTY: the block is hidden, nothing follows this label)', $verse( $tbl ) ),
		$row( 'CB7.18 core/preformatted (-> EMPTY: the block is hidden, nothing follows this label)', $preformat( $tbl ) ),
		$row( 'CB7.19 core/code (-> EMPTY: the block is hidden, nothing follows this label)', $code( $tbl ) ),
		$row( 'CB7.20 core/pullquote (-> EMPTY: the block is hidden, nothing follows this label)', $pullquote( $tbl ) ),
		$row( 'CB7.21 core/details summary (-> EMPTY: the whole details block is hidden, nothing follows this label)', $details( $tbl ) ),
		$row( 'CB7.22 core/file (-> EMPTY: the block is hidden, nothing follows this label)', $file( $tbl ) ),
		$row( 'CB7.23 core/read-more (-> EMPTY: the block is hidden, nothing follows this label)', $readmore( $tbl ) ),
		$row( 'CB7.33 core/html (-> the two-row table, rendered)', $html( $tbl ) ),
		$row( 'CB7.34 core/navigation-link inside core/navigation (-> EMPTY: the link is hidden, nothing follows this label)', $navlink( $tbl ) ),
	) );

	// Classic content as the editor saves it has no block delimiters, so it parses with no block name and is
	// unreachable (matrix N4). Inside a GB element it is just part of that element's own innerHTML, and GB
	// then replaces the tag string everywhere in the element's output, which fills a literal tag in a
	// sibling row. So these rows are NOT wrapped in a section element.
	$sections[] = "<!-- wp:heading {\"className\":\"\"} -->\n<h2 class=\"wp-block-heading\">CB7 core/freeform as the editor saves it, WITHOUT block delimiters (FW-156)</h2>\n<!-- /wp:heading -->"
		. "\n\n" . $row( 'CB7.36 core/freeform, stored WITHOUT delimiters, a text tag (-> the tag printed literally: editor-made Classic content has no block name, so no setting reaches it)', $freeraw( $role ) )
		. "\n\n" . $row( 'CB7.37 core/freeform, stored WITHOUT delimiters, the content tag (-> the tag printed literally, as CB7.36)', $freeraw( $plain ) );

	return implode( "\n\n", $sections );
}

/** Dispatcher: manifest content_builder name → page content. */
/**
 * matrix-products — the PRODUCT LOOP corpus (FW-100; blueprint v21, flipped in v22).
 *
 * A THIRD query-loop item shape. It was the first one this plugin REFUSED: item-shape
 * recognition (1.19.0) read four shapes — post, term, user, repeater row — and a
 * WooCommerce product record satisfied none of them, so every bare tag of ours inside
 * this loop rendered NOTHING and the rows below were seeded against that refusal on
 * purpose, the same method blueprint v16 used for the leaked bare rows one recognition
 * rule earlier. **1.20.0 taught the recognizer an object-shaped item that NAMES A POST,
 * and QLP1.1/QLP1.2 flipped from empty to the product's own name and permalink.** That
 * flip, against the v21 snapshot baseline, is what the change was measured by; what
 * decides whether an item is recognized is `bws_classify_loop_item()`'s PHPDoc and is
 * not restated here.
 *
 * WHY THE REFUSAL WAS RIGHT WHILE IT LASTED, since it looks from here like a bug that
 * shipped: a product id IS a post id, so before 1.19.0 the leaked read landed on the
 * right entity by arithmetic coincidence — the same coincidence that hid the term-id
 * leak (#123) until it landed on the wrong one. A shape we cannot identify says
 * nothing (CONTEXT.md I15), and the repair was to make the shape identifiable rather
 * than to let an unidentified one through.
 *
 * TWO NON-VACUITY ROWS, FROM TWO DIFFERENT VENDORS, kept after the flip rather than
 * retired with it: QLP1.3 is the query extension's own product tag and QLP1.4 is GB's
 * loop index, and between them they still separate "our rows went empty" from "the
 * loop stopped running", which is the regression direction now that our rows carry
 * values.
 *
 * QLP2 IS THE SAME THREE PRODUCTS THROUGH AN ORDINARY POST QUERY, and it is the
 * control the loop above cannot be: its items are WP_Post objects recognized since
 * 1.19.0, so it renders the same values by a different route. Reading QLP1 alone
 * cannot tell a working recognizer from a working query extension; the pair can.
 *
 * Requires WooCommerce and the query extension ACTIVE (env-versions.php declares both
 * required, verify.php fails without either). Absent WooCommerce, seed.php skips the
 * products with a log line and this page renders nothing at all.
 */
function bws_fixture_page_content_matrix_products() {
	$sections = array();

	// ONE loop, all four reads inside it, so each product prints refused/refused/
	// present/present adjacent rather than four groups a reader has to align by eye —
	// the QL1 rule.
	//
	// Ordered by TITLE ASC rather than by the extension's own `date DESC` default:
	// the seed inserts all three in one run, so a date order is whatever the second
	// granularity of that run produced, while the titles are the blueprint's.
	$sections[] = bws_fixture_gb_section( 'Products QLP1 - a query loop over WooCommerce PRODUCTS: the object-shaped item that names a post', array(
		bws_fixture_gb_query_loop_blocks(
			array(
				'type'           => array( 'simple' ),
				'status'         => 'publish',
				'posts_per_page' => 10,
				'orderby'        => 'title',
				'order'          => 'ASC',
			),
			bws_fixture_gb_row(
				'QLP1.1 BARE tag, and the row this page exists for - EXPECT the product name (-> Adjustable Desk Riser, Cable Management Kit, Workshop Tool Chest, matching QLP1.3 order). EMPTY here is the FW-100 regression back: it was empty through 1.19.x, and the flip against that baseline is what 1.20.0 was measured by',
				'{{title}}'
			)
			. "

" . bws_fixture_gb_row(
				'QLP1.2 the SAME read on a URL - EXPECT the product permalink (-> /product/<slug>/ per row). Kept beside QLP1.1 because it is the row that separates a product from the USER shape: QL2.4 on the loops page is empty PERMANENTLY (a user has no permalink of ours to give), while a product is a post and has one',
				'{{permalink}}'
			)
			. "

" . bws_fixture_gb_row( 'QLP1.3 NON-VACUITY, and the identity for the two rows above - the query extension own product tag (-> BWSFX-DR-01, BWSFX-CM-02, BWSFX-TC-03, in that order; this row absent with QLP1.1 present is the extension, this row absent too is a loop that never ran)', '{{product_sku}}' )
			// A SECOND non-vacuity row from a DIFFERENT vendor, and not redundant with
			// QLP1.3. That one proves the query returned products; this proves the LOOP
			// iterated, which is the half that fails when the query type resolves but the
			// looper's inner block never renders. QL3.1's note on the loops page is the
			// standing reminder that a co-resident tag can go empty for reasons that are
			// neither ours nor the fixture's.
			. "

" . bws_fixture_gb_row( 'QLP1.4 SECOND non-vacuity, different vendor - GB own loop index (-> 1, 2, 3)', '{{loop_index}}' ),
			'qlp1-product-loop-refusal',
			'WooCommerce'
		),
	) );

	// THE OTHER ROUTE TO THE SAME THREE PRODUCTS. An ordinary WP_Query narrowed to the
	// product post type hands the looper WP_Post objects, a shape recognized since
	// 1.19.0 and untouched by this work — so these rows rendered before QLP1's did and
	// must keep rendering after. What they measure is the user's own framing: the choice
	// of query type is not a hidden capability switch, and a product read the ordinary
	// way is an ordinary post.
	//
	// Values are deliberately the SAME two reads as QLP1.1/QLP1.2, so the two groups are
	// read against each other rather than each against prose.
	$sections[] = bws_fixture_gb_section( 'Products QLP2 - the SAME three products through an ordinary post query', array(
		bws_fixture_gb_query_loop_blocks(
			array(
				'post_type'      => array( 'product' ),
				'post_status'    => 'publish',
				'posts_per_page' => 10,
				'orderby'        => 'title',
				'order'          => 'ASC',
			),
			bws_fixture_gb_row(
				'QLP2.1 BARE tag under WP_Query - EXPECT the same three names in the same order as QLP1.1 (-> Adjustable Desk Riser, Cable Management Kit, Workshop Tool Chest). A disagreement between the two groups is a recognizer that answers one route and not the other',
				'{{title}}'
			)
			. "

" . bws_fixture_gb_row(
				'QLP2.2 the URL read under WP_Query - EXPECT the same three permalinks as QLP1.2 (-> /product/<slug>/ per row)',
				'{{permalink}}'
			)
			. "

" . bws_fixture_gb_row( 'QLP2.3 NON-VACUITY - GB own loop index (-> 1, 2, 3). The extension own product tag is NOT repeated here: this query is not its query, and a row that went empty would say nothing about either', '{{loop_index}}' ),
			'qlp2-product-wp-query'
		),
	) );

	return implode( "

", $sections );
}

/**
 * A single PRODUCT'S OWN page content — the AMBIENT product surface (FW-100, v22).
 *
 * Every other product row in this blueprint is inside a loop. These are not: they ride
 * the ambient single-post route, on a post whose type happens to be `product`. The
 * expectation before the measurement was that no code is needed, because nothing in the
 * read path was believed to treat one post type differently from another — and an
 * expectation derived from the code's shape is not evidence here, which is why these rows
 * exist rather than a sentence saying so. What the source gate actually decides on is
 * bws_is_source_usable()'s own PHPDoc and is not restated here.
 *
 * THIS CONTENT IS THE PRODUCT'S DESCRIPTION. WooCommerce renders it through `the_content`
 * on the single-product template, so the blocks below are the product's own body and not
 * a page that references it. `{{content}}` is deliberately absent: it would read the very
 * field these blocks live in.
 *
 * Rows are documented in `tools/test/context-test-matrix.md` §C-PROD, beside the other
 * ambient-context rows, rather than in the loop matrix that owns QLP.
 */
function bws_fixture_page_content_product_single() {
	return bws_fixture_gb_section( 'Products C-PROD - our tags on a product OWN page, outside any loop', array(
		bws_fixture_gb_row( 'C-PROD.1 bare tag on the product own single - EXPECT Adjustable Desk Riser (the ambient route, no loop item present)', '{{title}}' ),
		bws_fixture_gb_row( 'C-PROD.2 the URL read - EXPECT https://testbed.test/product/adjustable-desk-riser/', '{{permalink}}' ),
		bws_fixture_gb_row( 'C-PROD.3 a CUSTOM FIELD read off the product - EXPECT Ships flat-packed in two cartons. (plain postmeta `product_note`, seeded for this row; a product custom field is ordinary postmeta and this is the row that says so)', '{{text key:product_note}}' ),
	) );
}

/**
 * Page content: the LEAF of the parent chain (page-matrix-parent-leaf). The visible half of
 * fold-test-matrix.md §F25 (FW-169, the `parent` chain step).
 *
 * The leaf is the page that HAS a parent, so the ambient rows (`src:current;parent`) read
 * its middle page; the fixture's shape and what it asserts are in the matrix §F25 intro. The
 * top page (bws_fixture_page_content_matrix_parent_top) is the empty case; the middle page
 * only has a body and an image to be read.
 *
 * Ids a pin needs are resolved at BUILD TIME, never hand-typed, as in matrix-pinned-roots.
 * A term ARCHIVE as the ambient context is `render-tag` only (the testbed's stated exception),
 * so the matrix carries those rows and this page does not.
 *
 * @return string
 */
function bws_fixture_page_content_matrix_parent_leaf() {
	$mid_id     = function_exists( 'bws_fixture_seeded_post_id' ) ? bws_fixture_seeded_post_id( 'matrix-parent-mid', 'page' ) : false;
	$orphan_id  = function_exists( 'bws_fixture_seeded_post_id' ) ? bws_fixture_seeded_post_id( 'matrix-parent-orphan', 'page' ) : false;
	$coastal_id = function_exists( 'bws_fixture_seeded_term_id' ) ? bws_fixture_seeded_term_id( 'coastal', 'kb_topic' ) : false;
	$att_id     = function_exists( 'bws_fixture_seeded_attachment_id' ) ? bws_fixture_seeded_attachment_id( 'kb-diagram' ) : 0;
	if ( ! $mid_id || ! $orphan_id || ! $coastal_id || ! $att_id ) {
		return bws_fixture_gb_text_block(
			'PARENT-STEP FIXTURE ERROR: the parent-chain pages, the "coastal" kb_topic term or the "kb-diagram" attachment was not found. Reseed before this page.',
			'parent-missing'
		);
	}

	$sections = array();

	$sections[] = bws_fixture_gb_section( 'Fold F25 - the parent step on text (FW-169): this page is the LEAF', array(
		bws_fixture_gb_row( 'F25.1 the parent POST off the ambient root (-> Matrix: Parent (middle))', '{{text src:current;parent|use:title}}' ),
		bws_fixture_gb_row( 'F25.2 the parent\'s FIELD, which this page does not hold itself (-> (555) 310-2200)', '{{text src:current;parent|key:main_line}}' ),
		bws_fixture_gb_empty_row( 'F25.3 the NON-VACUITY control for F25.2: the same field read off THIS page - EMPTY, so F25.2 can only have come from the parent', '{{text key:main_line}}' ),
		bws_fixture_gb_row( 'F25.4 two parent steps (-> Matrix: Parent (top))', '{{text src:current;parent;parent|use:title}}' ),
		bws_fixture_gb_empty_row( 'F25.5 a third parent step runs past the top of the chain - EMPTY, never the page it started from', '{{text src:current;parent;parent;parent|use:title}}' ),
		bws_fixture_gb_row( 'F25.6 after a relationship step: related_page is the middle page, so its parent is the top (-> Matrix: Parent (top))', '{{text src:refs,related_page;parent|use:title}}' ),
		bws_fixture_gb_row( 'F25.7 after a taxonomy step: this page is in Coastal, so the parent TERM (-> East)', '{{text src:terms,kb_topic;parent|use:title}}' ),
		bws_fixture_gb_row( "F25.8 off a PINNED post root, the middle page (-> Matrix: Parent (top))", "{{text src:post,{$mid_id};parent|use:title}}" ),
		bws_fixture_gb_row( "F25.9 off a PINNED term root, Coastal (-> East)", "{{text src:term,{$coastal_id};parent|use:title}}" ),
		bws_fixture_gb_row( "F25.10 an ATTACHMENT's parent is the post it is attached to (-> Matrix: Parent (middle))", "{{text src:post,{$att_id};parent|use:title}}" ),
		bws_fixture_gb_empty_row( "F25.11 the parent is a DRAFT page: the source gate cuts it at the hop for a visitor (-> EMPTY; logged in as an administrator, Matrix: Parent (draft))", "{{text src:post,{$orphan_id};parent|use:title}}" ),
		bws_fixture_gb_row( "F25.11b NON-VACUITY for F25.11: the same orphan page read WITHOUT the step (-> Matrix: Parent (under a draft)), so the empty above is the hop and not the pin", "{{text src:post,{$orphan_id}|use:title}}" ),
		bws_fixture_gb_empty_row( 'F25.12 a root the step does not accept (site) - EMPTY', '{{text src:site;parent|use:title}}' ),
		bws_fixture_gb_row( 'F25.12b NON-VACUITY for F25.12: the site root WITHOUT the step (-> BWS Testbed)', '{{text src:site|use:title}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Fold F25 - the parent step on the other tags (FW-169)', array(
		bws_fixture_gb_block_host_row( 'F25.20 content of the parent page (-> This is the body of the middle page in the parent chain.)', '{{content src:current;parent}}' ),
		bws_fixture_gb_row( 'F25.21 title (-> Matrix: Parent (middle))', '{{title src:current;parent}}' ),
		bws_fixture_gb_row( 'F25.22 permalink (-> https://testbed.test/matrix-parent/matrix-parent-mid/)', '{{permalink src:current;parent}}' ),
		bws_fixture_gb_row( 'F25.23 image, the parent\'s feature_image alt text (-> Fixture photo alt text)', '{{image src:current;parent|key:feature_image|use:key|as:alt}}' ),
	) );

	$sections[] = bws_fixture_gb_section( 'Fold F25 - the parent step in a container (FW-169)', array(
		bws_fixture_gb_row( 'F25.30 try_ falls back through the RELATIONSHIP: this page has no main_line, related_page does (-> (555) 310-2200)', '{{try_text A:key(main_line)|B:src(refs,related_page);key(main_line)}}' ),
		bws_fixture_gb_row( 'F25.31 try_ falls back through the HIERARCHY, same value by the other route (-> (555) 310-2200)', '{{try_text A:key(main_line)|B:src(current;parent);key(main_line)}}' ),
		bws_fixture_gb_row( 'F25.32 try_ keeps its own value when it has one, the parent attempt never runs (-> Matrix: Parent (leaf))', '{{try_text A:src(current);use(title)|B:src(current;parent);use(title)}}' ),
		bws_fixture_gb_row( 'F25.33 join composes the parent with the page itself (-> Matrix: Parent (middle) / Matrix: Parent (leaf))', '{{join mode:template|A:src(current;parent);use(title)|B:src(current);use(title)|format:%A / %B}}' ),
	) );

	return implode( "\n\n", $sections );
}

/**
 * Page content: the TOP of the parent chain (page-matrix-parent). The EMPTY case of
 * fold-test-matrix.md §F25: a top-level page has no parent, and every tag must say so
 * rather than print the page it was asked from (the leak fw-169/01 found on the singular
 * permalink, content and image routes, which is why those three rows are here and not only
 * title and text).
 *
 * @return string
 */
function bws_fixture_page_content_matrix_parent_top() {
	return bws_fixture_gb_section( 'Fold F25 - a TOP-LEVEL page has no parent (FW-169): every row here is EMPTY', array(
		bws_fixture_gb_empty_row( 'F25.40 text - EMPTY, not Matrix: Parent (top)', '{{text src:current;parent|use:title}}' ),
		bws_fixture_gb_empty_row( 'F25.41 content - EMPTY, not this page\'s own body (the matrix says why render-tag is the evidence for this one)', '{{content src:current;parent}}' ),
		bws_fixture_gb_empty_row( 'F25.42 title - EMPTY', '{{title src:current;parent}}' ),
		bws_fixture_gb_empty_row( 'F25.43 permalink - EMPTY, not this page\'s own URL', '{{permalink src:current;parent}}' ),
		bws_fixture_gb_empty_row( 'F25.44 image - EMPTY (this page has a feature_image of its own, so a leak would print it)', '{{image src:current;parent|key:feature_image|use:key|as:alt}}' ),
		bws_fixture_gb_row( 'F25.45 try_ moves PAST the empty parent attempt to the next one (-> Matrix: Parent (top))', '{{try_text A:src(current;parent);use(title)|B:src(current);use(title)}}' ),
	) );
}

/**
 * Page content: the MIDDLE of the parent chain (page-matrix-parent-mid). Only a body to be
 * read by `{{content}}`, free of any tag (the standing fixture caution), and no rows: this
 * page's own `main_line` and `feature_image` are what the leaf's rows read.
 *
 * @return string
 */
function bws_fixture_page_content_matrix_parent_mid() {
	return bws_fixture_gb_text_block( 'This is the body of the middle page in the parent chain.', 'parent-mid-body' );
}

/**
 * Page content: matrix-refs (page-matrix-refs). Fold matrix §F27, #184. A `refs` step through
 * the page's Taxonomy and User fields must print nothing: a post shares each stored id (the two
 * collision pages), so a step that read them as post ids prints that post's title. The two
 * pinned-root rows at the end are the non-vacuity controls: they read the collision pages
 * directly. Fold matrix §F28 (FW-203) is the same page's other half: a step that states
 * `(terms)` lands on the terms those fields, a Credits repeater, a term, the options page and
 * plain meta hold, and §F29 the same for `(users)`.
 *
 * @return string
 */
function bws_fixture_page_content_matrix_refs() {
	$term_hit = function_exists( 'bws_fixture_seeded_post_id' ) ? bws_fixture_seeded_post_id( 'refs-collision-term', 'page' ) : false;
	$user_hit = function_exists( 'bws_fixture_seeded_post_id' ) ? bws_fixture_seeded_post_id( 'refs-collision-user', 'page' ) : false;
	if ( ! $term_hit || ! $user_hit ) {
		return bws_fixture_gb_text_block( 'Fold F27 needs the two collision pages; reseed core-structures.', 'refs-missing' );
	}
	$sales_id = function_exists( 'bws_fixture_seeded_term_id' ) ? bws_fixture_seeded_term_id( 'sales', 'department' ) : false;
	if ( ! $sales_id ) {
		return bws_fixture_gb_text_block( 'Fold F28 needs the Sales department term; reseed core-structures.', 'refs-missing-term' );
	}
	$f28 = bws_fixture_gb_section( 'Fold F28 - a refs step that states the kind it lands on, (terms) (FW-203)', array(
		bws_fixture_gb_row( 'F28.1 a Taxonomy field, ID format (-> Support)', '{{title src:refs(terms),departments_served}}' ),
		bws_fixture_gb_row( 'F28.2 a Taxonomy field, Object format (-> Support)', '{{title src:refs(terms),home_department}}' ),
		bws_fixture_gb_row( 'F28.3 a Taxonomy sub-field in each Credits row, ID format (-> Support, Sales)', '{{title src:rows,credits;refs(terms),credit_dept}}' ),
		bws_fixture_gb_row( 'F28.4 the same sub-field in Object format (-> Sales, Support)', '{{title src:rows,credits;refs(terms),credit_dept_obj}}' ),
		bws_fixture_gb_row( 'F28.5 a Taxonomy field held on a term, read off a pinned term root (-> Support, Warehouse)', "{{title src:term,{$sales_id};refs(terms),dept_partners}}" ),
		bws_fixture_gb_row( 'F28.6 a Taxonomy field held on the options page (-> Sales)', '{{title src:site;refs(terms),org_home_dept}}' ),
		bws_fixture_gb_row( 'F28.7 plain meta holding term ids, no field definition behind it (-> Support, Sales)', '{{title src:refs(terms),plain_dept_ids}}' ),
		bws_fixture_gb_empty_row( 'F28.8 the same Credits sub-field with no qualifier - EMPTY, not Wrong Post', '{{title src:rows,credits;refs,credit_dept}}' ),
		bws_fixture_gb_empty_row( 'F28.9 (terms) on a Relationship field - EMPTY, the field says posts', '{{title src:refs(terms),related_staff}}' ),
		bws_fixture_gb_empty_row( 'F28.10 (posts) on a Taxonomy field - EMPTY, the field says terms', '{{title src:refs(posts),departments_served}}' ),
		bws_fixture_gb_row( 'F28.11 text with a key reads the term meta, one value per Credits row (-> (987) 111-2222, (987) 333-4444)', '{{text src:rows,credits;refs(terms),credit_dept|use:key|key:phone}}' ),
		bws_fixture_gb_row( 'F28.12 join over a terms chain, the qualifier re-leveled inside the slot (-> Support, Sales)', '{{join A:src(rows,credits;refs[terms],credit_dept);use(title)}}' ),
		bws_fixture_gb_block_host_row( 'F28.13 table over a terms chain, one row per term (-> 2-row table: Support/(987) 111-2222, Sales/(987) 333-4444)', '{{table src:rows,credits;refs(terms),credit_dept|A:header(Department);use(title)|B:header(Phone);key(phone)}}' ),
	) );
	$f29 = bws_fixture_gb_section( 'Fold F29 - a refs step that states (users) (FW-203)', array(
		bws_fixture_gb_row( 'F29.1 a User field, ID format, title (-> Fixture Author)', '{{title src:refs(users),account_manager}}' ),
		bws_fixture_gb_row( 'F29.2 a User field, Object format (-> Fixture Author)', '{{title src:refs(users),account_manager_obj}}' ),
		bws_fixture_gb_row( 'F29.3 a User field, array format (-> Fixture Author)', '{{title src:refs(users),account_manager_arr}}' ),
		bws_fixture_gb_row( 'F29.4 a multiple User field keeps stored order (-> Other Author, Fixture Author)', '{{title src:refs(users),reviewers}}' ),
		bws_fixture_gb_row( 'F29.5 a User sub-field in each Credits row (-> Fixture Author, Other Author)', '{{title src:rows,credits;refs(users),credit_reviewer}}' ),
		bws_fixture_gb_row( 'F29.6 title with a limit of 1 on the step keeps the first user (-> Other Author)', '{{title src:refs(users),reviewers,limit(1)}}' ),
		bws_fixture_gb_block_host_row( 'F29.7 content prints the biographical info (-> the Fixture Author bio)', '{{content src:refs(users),account_manager}}' ),
		bws_fixture_gb_row( 'F29.8 text with a key reads the user meta, one value per user (-> Copy Editor, Staff Writer)', '{{text src:refs(users),reviewers|use:key|key:author_job_title}}' ),
		bws_fixture_gb_row( 'F29.9 text with use:title prints the display names (-> Other Author, Fixture Author)', '{{text src:refs(users),reviewers|use:title}}' ),
		bws_fixture_gb_row( 'F29.10 image reads the user own image field (-> the fixture photo attachment id)', '{{image src:refs(users),account_manager|key:author_photo_id|as:id}}' ),
		bws_fixture_gb_row( 'F29.11 join over a users chain, the qualifier re-leveled inside the slot (-> Other Author, Fixture Author)', '{{join A:src(refs[users],reviewers);use(title)}}' ),
		bws_fixture_gb_row( 'F29.12 plain meta holding user ids, no field definition behind it (-> Other Author, Fixture Author)', '{{title src:refs(users),plain_user_ids}}' ),
		bws_fixture_gb_empty_row( 'F29.13 permalink over a users chain - EMPTY, a user has no permalink read here', '{{permalink src:refs(users),account_manager}}' ),
		bws_fixture_gb_empty_row( 'F29.14 datetime_single over a users chain - EMPTY, a user has no datetime read here', '{{datetime_single src:refs(users),account_manager|key:event_datetime}}' ),
		bws_fixture_gb_empty_row( 'F29.15 a multiple User field with no qualifier - EMPTY, not Wrong Post (it holds the id a collision page shares)', '{{title src:refs,reviewers}}' ),
		bws_fixture_gb_empty_row( 'F29.16 (users) on a Relationship field - EMPTY, the field says posts', '{{title src:refs(users),related_staff}}' ),
		bws_fixture_gb_empty_row( 'F29.17 (users) on a Taxonomy field - EMPTY, the field says terms', '{{title src:refs(users),departments_served}}' ),
		bws_fixture_gb_empty_row( 'F29.18 (terms) on a User field - EMPTY, the field says users', '{{title src:refs(terms),account_manager}}' ),
		bws_fixture_gb_empty_row( 'F29.19 (posts) on a User field - EMPTY, the field says users', '{{title src:refs(posts),account_manager}}' ),
	) );
	$f27 = bws_fixture_gb_section( 'Fold F27 - a refs step through a field that holds term or user ids (#184)', array(
		bws_fixture_gb_row( 'F27.1 a Relationship field, the control (-> Jane Partner)', '{{title src:refs,related_staff}}' ),
		bws_fixture_gb_empty_row( 'F27.2 a Taxonomy field, ID format - EMPTY, not Wrong Post', '{{title src:refs,departments_served}}' ),
		bws_fixture_gb_empty_row( 'F27.3 a Taxonomy field, Object format - EMPTY, not Wrong Post', '{{title src:refs,home_department}}' ),
		bws_fixture_gb_empty_row( 'F27.4 a User field, ID format - EMPTY, not Wrong Post', '{{title src:refs,account_manager}}' ),
		bws_fixture_gb_empty_row( 'F27.5 a User field, Object format - EMPTY, not Wrong Post', '{{title src:refs,account_manager_obj}}' ),
		bws_fixture_gb_row( 'F27.6 the post that shares the Support department id exists (-> Wrong Post: shares the Support department id)', "{{title src:post,{$term_hit}}}" ),
		bws_fixture_gb_row( 'F27.7 the post that shares the Fixture Author user id exists (-> Wrong Post: shares the Fixture Author user id)', "{{title src:post,{$user_hit}}}" ),
	) );
	return $f27 . "\n\n" . $f28 . "\n\n" . $f29;
}

/**
 * Core's Terms Query over the named departments, in the order given.
 *
 * @since Unreleased
 */
function bws_fixture_core_terms_query( array $slugs, $inner ) {
	$ids = array();
	foreach ( $slugs as $slug ) {
		$term  = get_term_by( 'slug', $slug, 'department' );
		$ids[] = $term ? (int) $term->term_id : 0;
	}
	$json = json_encode(
		array(
			'termQuery' => array(
				'perPage'    => count( $ids ),
				'taxonomy'   => 'department',
				'order'      => 'asc',
				'orderBy'    => 'name',
				'include'    => $ids,
				'hideEmpty'  => false,
				'showNested' => true,
				'inherit'    => false,
			),
		)
	);
	return "<!-- wp:terms-query {$json} -->\n<div class=\"wp-block-terms-query\"><!-- wp:term-template -->\n{$inner}\n<!-- /wp:term-template --></div>\n<!-- /wp:terms-query -->";
}

/**
 * Core's Query Loop over the one item a search finds.
 *
 * @since Unreleased
 */
function bws_fixture_core_query_loop( $post_type, $search, $inner ) {
	$json = json_encode(
		array(
			'queryId' => 1,
			'query'   => array(
				'perPage'  => 1,
				'postType' => $post_type,
				'order'    => 'asc',
				'orderBy'  => 'title',
				'search'   => $search,
				'inherit'  => false,
			),
		)
	);
	// The one body word `/?s=…` pins its result list on (manifest.php, ctx-search) is
	// written escaped, so a page holding this loop does not join that list.
	$json = str_replace( 'searchpin', 'searchp\u0069n', $json );
	return "<!-- wp:query {$json} -->\n<div class=\"wp-block-query\"><!-- wp:post-template -->\n{$inner}\n<!-- /wp:post-template --></div>\n<!-- /wp:query -->";
}

/**
 * Rows inside core's Terms Query and Query Loop (loop-test-matrix.md §CW, #223, #224).
 *
 * @since Unreleased
 */
function bws_fixture_page_content_matrix_core_loops() {
	$lead_id = (int) bws_fixture_seeded_post_id( 'home-lead', 'post' );
	if ( ! $lead_id ) {
		return bws_fixture_gb_text_block( 'MATRIX-CORE-LOOPS FIXTURE ERROR: the home lead post was not found.', 'matrix-core-loops-missing' );
	}
	$row     = 'bws_fixture_gb_row';
	$gb_loop = static function ( $inner, $seed ) use ( $lead_id ) {
		return bws_fixture_gb_query_loop_blocks(
			array(
				'post_type'      => array( 'post' ),
				'post__in'       => array( $lead_id ),
				'posts_per_page' => 1,
			),
			$inner,
			$seed
		);
	};
	$other_id = (int) bws_fixture_seeded_post_id( 'matrix-post-meta', 'page' );
	$gb_page  = static function ( $inner ) use ( $other_id ) {
		return bws_fixture_gb_query_loop_blocks(
			array(
				'post_type'      => array( 'page' ),
				'post__in'       => array( $other_id ),
				'posts_per_page' => 1,
			),
			$inner,
			'cw3-page'
		);
	};
	$lead = static function ( $inner ) {
		return bws_fixture_core_query_loop( 'post', 'searchpin', $inner );
	};
	$sales = static function ( $inner ) {
		return bws_fixture_core_terms_query( array( 'sales' ), $inner );
	};

	$sections   = array();
	$sections[] = bws_fixture_gb_section( 'Core loops CW1 - Terms Query rows (Sales, then Support)', array(
		bws_fixture_core_terms_query(
			array( 'sales', 'support' ),
			implode( "\n\n", array(
				$row( 'CW1.1 title (-> the row department)', '{{title}}' ),
				$row( 'CW1.2 permalink (-> the row department URL)', '{{permalink}}' ),
				$row( 'CW1.3 content (-> the Sales description; No description on Support)', '{{content fallback:No description}}' ),
				$row( 'CW1.4 a Terms in Taxonomy step starts only from a post (-> none here)', '{{text src:terms,department|use:title|fallback:none here}}' ),
				bws_fixture_gb_section( 'CW1.5 nested container', array( $row( 'CW1.5 (-> the row department)', '{{title}}' ) ) ),
				"<!-- wp:paragraph -->\n<p>CW1.6 core paragraph (-> the row department): {{title}}</p>\n<!-- /wp:paragraph -->",
			) )
		),
	) );
	$sections[] = bws_fixture_gb_section( 'Core loops CW2 - core loops nested both ways', array(
		$sales(
			$lead( $row( 'CW2.1 Query Loop inside Terms Query (-> the lead post title)', '{{title}}' ) )
			. "\n\n" . $row( 'CW2.2 after that loop ends (-> Sales)', '{{title}}' )
		),
		$lead(
			$sales( $row( 'CW2.3 Terms Query inside Query Loop (-> Sales)', '{{title}}' ) )
			. "\n\n" . $row( 'CW2.4 after that loop ends (-> the lead post title)', '{{title}}' )
		),
	) );
	$sections[] = bws_fixture_gb_section( 'Core loops CW3 - GenerateBlocks loops nested with core ones', array(
		$sales(
			$gb_loop( $row( 'CW3.1 GB loop inside Terms Query (-> the lead post title)', '{{title}}' ), 'cl3-in' )
			. "\n\n" . $row( 'CW3.2 after that loop ends (-> Sales)', '{{title}}' )
		),
		$gb_loop(
			$sales( $row( 'CW3.3 Terms Query inside GB loop (-> Sales)', '{{title}}' ) )
			. "\n\n" . $row( 'CW3.4 after that loop ends (-> the lead post title)', '{{title}}' ),
			'cl3-out'
		),
		$lead(
			$gb_page( $row( 'CW3.5 GB loop inside Query Loop (-> the post meta matrix page title)', '{{title}}' ) )
			. "\n\n" . $row( 'CW3.6 after that loop ends (-> the lead post title)', '{{title}}' )
		),
		bws_fixture_gb_query_loop_blocks(
			array(
				'post_type'      => array( 'page' ),
				'post__in'       => array( $other_id ),
				'posts_per_page' => 1,
			),
			$lead( $row( 'CW3.7 Query Loop inside GB loop (-> the lead post title)', '{{title}}' ) )
			. "\n\n" . $row( 'CW3.8 after that loop ends (-> the post meta matrix page title)', '{{title}}' ),
			'cw3-page-out'
		),
	) );
	$sections[] = bws_fixture_gb_section( 'Core loops CW4 - a nested row listing the page being viewed', array(
		$sales( bws_fixture_core_query_loop( 'page', 'bwsfxcoreloopself', $row( 'CW4.1 (-> Matrix: Core Loops, the post row, not Sales)', '{{title}}' ) ) ),
		// Another plugin's post loop, which passes its post as `postId` and no loop item.
		$sales(
			'<!-- wp:woocommerce/product-collection {"queryId":9,"query":{"perPage":1,"pages":1,"offset":0,"postType":"product","order":"asc","orderBy":"title","inherit":false,"isProductCollectionBlock":true}} -->'
			. "\n<div class=\"wp-block-woocommerce-product-collection\"><!-- wp:woocommerce/product-template -->\n"
			. $row( 'CW4.2 a WooCommerce product loop in a term row (-> the product title, not Sales)', '{{title}}' )
			. "\n<!-- /wp:woocommerce/product-template --></div>\n<!-- /wp:woocommerce/product-collection -->"
		),
	) );

	return implode( "\n\n", $sections );
}

function bws_fixture_build_page_content( $builder ) {
	$map = array(
		'matrix_refs'          => 'bws_fixture_page_content_matrix_refs',
		'matrix_parent_leaf'   => 'bws_fixture_page_content_matrix_parent_leaf',
		'matrix_parent_top'    => 'bws_fixture_page_content_matrix_parent_top',
		'matrix_parent_mid'    => 'bws_fixture_page_content_matrix_parent_mid',
		'matrix_post_meta'     => 'bws_fixture_page_content_matrix_post_meta',
		'matrix_term_hop'      => 'bws_fixture_page_content_matrix_term_hop',
		'matrix_content'       => 'bws_fixture_page_content_matrix_content',
		'staff_join'           => 'bws_fixture_page_content_staff_join',
		'matrix_fixture_roots' => 'bws_fixture_page_content_matrix_fixture_roots',
		'matrix_gate'          => 'bws_fixture_page_content_matrix_gate',
		'matrix_loops'         => 'bws_fixture_page_content_matrix_loops',
		'matrix_core_loops'    => 'bws_fixture_page_content_matrix_core_loops',
		'matrix_products'      => 'bws_fixture_page_content_matrix_products',
		'product_single'       => 'bws_fixture_page_content_product_single',
		'matrix_pinned_roots'  => 'bws_fixture_page_content_matrix_pinned_roots',
		'matrix_repeaters'     => 'bws_fixture_page_content_matrix_repeaters',
		'matrix_loop_rows'     => 'bws_fixture_page_content_matrix_loop_rows',
		'matrix_media_root'    => 'bws_fixture_page_content_matrix_media_root',
		'matrix_self_excerpt'  => 'bws_fixture_page_content_matrix_self_excerpt',
		'matrix_links'         => 'bws_fixture_page_content_matrix_links',
		'matrix_table'         => 'bws_fixture_page_content_matrix_table',
		'matrix_datetime'      => 'bws_fixture_page_content_matrix_datetime',
		'matrix_core_blocks'   => 'bws_fixture_page_content_matrix_core_blocks',
		'pattern_legacy_wire'  => 'bws_fixture_pattern_content_legacy_wire',
		'context_header'       => 'bws_fixture_element_content_context_header',
		'home_lead'            => 'bws_fixture_page_content_home_lead',
	);
	if ( ! isset( $map[ $builder ] ) ) {
		return '';
	}
	return call_user_func( $map[ $builder ] );
}


/**
 * The GP Element carrying the query-context rows (context-test-matrix C-rows).
 *
 * WHY AN ELEMENT AND NOT A PAGE. Every other fixture row group lives in page content, and
 * that route is closed here: all five query contexts need a NON-SINGULAR main query, where
 * page content does not exist. The matrix has recorded that exception since the C-rows were
 * written, and named this as the eventual visible surface; a kind shipping is what makes it
 * due. Without it the query-context snapshots pin theme chrome and nothing of ours, and the
 * only evidence for what a tag renders on an archive comes from `render-tag`, which cannot
 * reach `the_content`, a real block render, or wptexturize.
 *
 * DISPLAY CONDITIONS EXCLUDE SINGULAR, deliberately. The element is scoped to blog +
 * archive + search + 404 (see the manifest's `elements` section), so the ten singular
 * baselines are untouched and only the context rows move. Scoping it site-wide would have
 * re-captured every page to measure six.
 *
 * `{{content}}` uses the empty-expecting row shape on purpose: it resolves on a post-type
 * archive alone (the post type's own description) and is empty by design on date, search,
 * 404 and latest-home. GB hides a text block whose tag renders nothing, taking a combined
 * label down with it, so a one-block row would read as missing fixture rather than as the
 * asserted empty.
 *
 * C-C2/C-DT1/C-DT2 pin a regression (this session): `bws_base_ambient_analog()`'s query_context
 * case claimed content/datetime_single/datetime_range unconditionally on every context here,
 * and its reader has no analog for most of them, so a CONFIGURED `fallback` never got a chance
 * to fire — the tag rendered bare empty instead. Unlike C-I1 (image's twin of this row, still
 * render-tag-only — see `context-test-matrix.md`), these three need no seeded Media Library id:
 * `fallback` is plain text, stable across every reseed, so they are fully visible here.
 *
 * C-TERM1/C-TERM2 WERE HERE and were the `term_*` half of the 1.20.0 ambient-term guard.
 * The family is gone (FW-129), and their base spellings were already on this element under
 * other names — the ambient arm is C-X1, the stated-term arm is C-CONV11 — so they were
 * deleted rather than duplicated a third time. `context-test-matrix.md` §C-TERM/CT carries
 * the pointers and the per-context expectations. `/department/sales/` stays among the
 * context pages: the term archive is still the one context where an ambient read and a
 * stated term source can be told apart at all.
 *
 * @since 1.19.0
 * C-CONV1..7 are the MIGRATION half of the same question, and they are PAIRS on purpose: an
 * unpinned `term_*` tag beside the base tag it converts to, on all seven contexts at once.
 * What they measure is a DIRECTION, and a single row cannot show one. On the UNPINNED arm
 * every difference runs empty→value; C-CONV6/7 are the pair that runs the other way, which
 * is why that shape is skipped rather than converted, and keeping the refused shape visible
 * beside the allowed ones is what stops the exemption reading as "term_ tags may change".
 *
 * The PINNED arm (C-CONV10..14) claims no exemption at all — a tag that named its own term
 * still names it, so those pairs are byte-identical in both directions. C-CONV13/14 are the
 * one exception and are labelled as such: a pin whose term is GONE renders the page's own
 * term before the rewrite and nothing after it.
 *
 * @since 1.19.1 C-C2/C-DT1/C-DT2 added
 * @since 1.26.0 C-C2.7 added (`use:excerpt` with a fallback, FW-116)
 * @since 1.20.0 C-TERM1/C-TERM2 added, then C-CONV1..9 and the pinned C-CONV10..14 (FW-39)
 * @since 1.21.0 C-TERM1/C-TERM2 removed with the `term_` family (FW-129)
 * @return string
 */
function bws_fixture_element_content_context_header() {
	// The PINNED conversion rows (C-CONV10..12) name a term by id on BOTH sides, so the id is
	// resolved at build time rather than hand-typed — same rule as the pinned-roots page.
	// A failed lookup renders the rows against id `0`, which resolves nothing on either side
	// and reads as "reseed", not as a broken pin — the pair stays honest because both halves
	// fail together.
	$support_id = function_exists( 'bws_fixture_seeded_term_id' )
		? (int) bws_fixture_seeded_term_id( 'support', 'department' )
		: 0;
	// The T8.22..T8.28 fallback rows name an attachment by id; resolved here for the reason above.
	$fallback_att_id = function_exists( 'bws_fixture_seeded_attachment_id' )
		? bws_fixture_seeded_attachment_id( 'fixture-photo-alice' )
		: 0;

	return bws_fixture_gb_section(
		'Query-context rows (C-rows)',
		array(
			bws_fixture_gb_row(
				'C-T1 bare title -> this context\'s own heading (PTA label / date span / search phrase / 404 line / site name)',
				'{{title}}'
			),
			bws_fixture_gb_empty_row(
				'C-C1 bare content -> the post type description on a PTA; the GP text borrow on a 404; EMPTY on date, search and latest-home',
				'{{content}}'
			),
			bws_fixture_gb_row(
				'C-X1 text use:title -> SAME value as C-T1 on every context (the absorb seam and the title callback must agree)',
				'{{text use:title}}'
			),
			bws_fixture_gb_row(
				'C-X2 try_text key-first -> a custom heading where an author set one, else this context\'s canonical title -> SAME value as C-T1 here (no post carries the key on these URLs; I6: slot == standalone)',
				'{{try_text 1-key:context_custom_heading|2-use:title}}'
			),
			bws_fixture_gb_row(
				'C-C2 content WITH a fallback - fires on the three analog-less contexts (date/search/latest-home -> No description available), stays out of the way of a real analog on the other three (PTA/author/404, unchanged from C12/C13/C16). context-test-matrix.md has the per-context table',
				'{{content fallback:No description available}}'
			),
			bws_fixture_gb_row(
				'C-C2.7 content use:excerpt WITH a fallback - fires where no excerpt analog answers (date/search/latest-home, and a term archive with no description -> No excerpt available), stays out of the way of a real analog on the others (PTA/author/404/a described term). context-test-matrix.md has the per-context table',
				'{{content use:excerpt|fallback:No excerpt available}}'
			),
			// §CW5..§CW7 (loop-test-matrix.md): a row of core's loops on a non-singular page
			// reads the row, not the archive (#224, #223).
			bws_fixture_core_query_loop(
				'post',
				'searchpin',
				bws_fixture_gb_row( 'CW5 Query Loop row title (-> the lead post title on all seven)', '{{title}}' )
					. "\n\n" . bws_fixture_gb_row( 'CW6 GenerateBlocks post_title, the control (-> the same)', '{{post_title}}' )
			),
			bws_fixture_core_terms_query(
				array( 'support' ),
				bws_fixture_gb_row( 'CW7 Terms Query row title (-> Support on all seven, the Sales archive included)', '{{title}}' )
			),
			// T8.13..T8.21 — the author archive's keyed {{image}} read (#144). Text-matrix T8
			// owns the expectations; they live HERE because this element sits outside the
			// archive loop (generate_after_header), so the rows read the AUTHOR and not the
			// loop's post. Every row is an empty row: each is empty on the six contexts that
			// have no user to read.
			bws_fixture_gb_empty_row(
				'T8.13 image, ACF array-format user field -> the fixture photo attachment id on the AUTHOR archive, EMPTY on the other six',
				'{{image key:author_photo_array|as:id}}'
			),
			bws_fixture_gb_empty_row(
				'T8.14 image, ACF URL-format user field -> SAME id as T8.13 on the author archive (ACF stores the id whichever format the field returns)',
				'{{image key:author_photo_url|as:id}}'
			),
			bws_fixture_gb_empty_row(
				'T8.15 image, ACF ID-format user field -> SAME id as T8.13 on the author archive',
				'{{image key:author_photo_id|as:id}}'
			),
			bws_fixture_gb_empty_row(
				'T8.16 image, plain user meta holding a bare attachment id (no ACF field) -> SAME id as T8.13 on the author archive',
				'{{image key:author_photo_plain|as:id}}'
			),
			bws_fixture_gb_empty_row(
				'T8.17 image as:alt -> Fixture photo alt text on the author archive',
				'{{image key:author_photo_array|as:alt}}'
			),
			bws_fixture_gb_empty_row(
				'T8.18 image, a key no user carries -> EMPTY on all seven (a miss with no stated fallback)',
				'{{image key:author_photo_missing|as:id}}'
			),
			bws_fixture_gb_empty_row(
				'T8.19 image use:featured -> EMPTY on all seven. An author has no featured image; the avatar analog is the open design call at FW-47',
				'{{image use:featured|as:id}}'
			),
			bws_fixture_gb_empty_row(
				'T8.20 try_image, a keyed attempt -> SAME id as T8.13 on the author archive (slot == standalone, I6)',
				'{{try_image A:key(author_photo_id)|as:id}}'
			),
			bws_fixture_gb_empty_row(
				'T8.21 try_image, attempt A misses and B hits -> SAME id as T8.13 on the author archive: a user key MISS skips to the next attempt',
				'{{try_image A:key(author_photo_missing)|B:key(author_photo_array)|as:id}}'
			),
			// T8.22..T8.28 carry a stated fallback, naming an attachment OTHER than the fixture
			// photo so a hit and a fallback cannot print the same number. A fallback prints on
			// every context with nothing to read, so these are ordinary rows, not empty rows.
			bws_fixture_gb_row(
				'T8.22 image, a keyed miss WITH a stated fallback -> the fallback attachment id (not the fixture photo) on all seven',
				"{{image key:author_photo_missing|as:id|fallback:{$fallback_att_id}}}"
			),
			bws_fixture_gb_row(
				'T8.23 image use:featured WITH a stated fallback -> the fallback attachment id on all seven (an author has no featured image)',
				"{{image use:featured|as:id|fallback:{$fallback_att_id}}}"
			),
			bws_fixture_gb_row(
				'T8.24 image, a keyed HIT with a stated fallback -> the fixture photo id on the author archive (a hit beats the fallback), the fallback id on the other six',
				"{{image key:author_photo_id|as:id|fallback:{$fallback_att_id}}}"
			),
			bws_fixture_gb_row(
				'T8.25 try_image, every attempt misses, WITH a stated fallback -> the fallback attachment id on all seven',
				"{{try_image A:key(author_photo_missing)|as:id|fallback:{$fallback_att_id}}}"
			),
			bws_fixture_gb_empty_row(
				'T8.26 image with NO key and no fallback -> EMPTY on all seven',
				'{{image as:id}}'
			),
			bws_fixture_gb_row(
				'T8.27 image with NO key WITH a stated fallback -> the fallback attachment id on all seven',
				"{{image as:id|fallback:{$fallback_att_id}}}"
			),
			bws_fixture_gb_row(
				'T8.28 try_image, attempt A misses and B hits, WITH a stated fallback -> the fixture photo id on the author archive (the fallback does not end the walk), the fallback id on the other six',
				"{{try_image A:key(author_photo_missing)|B:key(author_photo_array)|as:id|fallback:{$fallback_att_id}}}"
			),
			// T8.29..T8.32 — the stated fallback in the `media,<ID>` shape (FW-197). T8.22 and T8.25
			// are the bare-id twins that stay valid forever; 29 and 30 must print what those print.
			bws_fixture_gb_row(
				'T8.29 image, a keyed miss WITH fallback:media,<ID> -> the SAME fallback attachment id as T8.22 on all seven',
				"{{image key:author_photo_missing|as:id|fallback:media,{$fallback_att_id}}}"
			),
			bws_fixture_gb_row(
				'T8.30 try_image, every attempt misses, WITH fallback:media,<ID> -> the SAME id as T8.25 on all seven',
				"{{try_image A:key(author_photo_missing)|as:id|fallback:media,{$fallback_att_id}}}"
			),
			bws_fixture_gb_empty_row(
				'T8.31 image, fallback:media,<ID> naming no attachment (999999) -> EMPTY on all seven; the raw value never prints',
				'{{image as:id|fallback:media,999999}}'
			),
			bws_fixture_gb_empty_row(
				'T8.32 image, a malformed fallback:media,abc -> EMPTY on all seven; it is not read as a URL either',
				'{{image as:id|fallback:media,abc}}'
			),
			// T4.3..T4.7 — the term archive's keyed {{image}} read (#143). Text-matrix T4 owns
			// the expectations; same placement reason as T8.13: outside the archive loop, so the
			// rows read the TERM (Sales) and not the loop's post.
			bws_fixture_gb_empty_row(
				'T4.3 image, ACF array-format term field -> the fixture photo attachment id on the TERM archive, EMPTY on the other six',
				'{{image key:dept_logo_array|as:id}}'
			),
			bws_fixture_gb_empty_row(
				'T4.4 image, ACF URL-format term field -> SAME id as T4.3 on the term archive',
				'{{image key:dept_logo_url|as:id}}'
			),
			bws_fixture_gb_empty_row(
				'T4.5 image, ACF ID-format term field -> SAME id as T4.3 on the term archive',
				'{{image key:dept_logo_id|as:id}}'
			),
			bws_fixture_gb_empty_row(
				'T4.6 image as:alt on the ID-format field -> Fixture photo alt text on the term archive',
				'{{image key:dept_logo_id|as:alt}}'
			),
			bws_fixture_gb_empty_row(
				'T4.7 try_image, attempt A misses and B hits the URL-format field -> SAME id as T4.3 on the term archive',
				'{{try_image A:key(dept_logo_missing)|B:key(dept_logo_url)|as:id}}'
			),
			bws_fixture_gb_row(
				'C-DT1 datetime_single WITH a fallback (-> TBA on every context here - none carries a datetime analog)',
				'{{datetime_single fallback:TBA}}'
			),
			bws_fixture_gb_row(
				'C-DT2 datetime_range WITH a fallback (-> TBA, same reasoning as C-DT1)',
				'{{datetime_range fallback:TBA}}'
			),
			bws_fixture_gb_empty_row(
				'C-CONV1 the CONVERTED form of the unpinned arm -> Sales on the term archive, this context own heading everywhere else. Its before-half was the C-TERM1 row deleted with the family (FW-129); what it converted FROM is now the recorded value in context-test-matrix.md, not a row beside it. Still byte-identical to C-X1 above, and kept under this name so the C-CONV table keeps a row to point at',
				'{{text use:title}}'
			),
			bws_fixture_gb_empty_row(
				'C-CONV2 unpinned term_content, the BEFORE half of the collapsing template -> the Sales term description on the term archive, EMPTY on all six others',
				'{{term_content}}'
			),
			bws_fixture_gb_empty_row(
				'C-CONV3 what C-CONV2 converts to -> the SAME term description on the term archive; on the six others it renders the page own analog (PTA description, author bio, 404 borrow) where C-CONV2 renders nothing. Empty->value, never value->value: that direction is the whole exemption',
				'{{content}}'
			),
			bws_fixture_gb_empty_row(
				'C-CONV4 the CHAINED unpinned arm, before -> Tom Associate on the term archive (the Sales term dept_lead relationship), EMPTY on all six others',
				'{{term_text src:ref|ref:dept_lead|use:title}}'
			),
			bws_fixture_gb_empty_row(
				'C-CONV5 what C-CONV4 converts to -> Tom Associate on the term archive, EMPTY on all six others. Identical to C-CONV4 in BOTH directions on every context: the ambient root is the only thing that moved, and a chained tag states its own steps',
				'{{text src:refs,dept_lead,limit(1)|use:title}}'
			),
			bws_fixture_gb_empty_row(
				'C-CONV6 a SKIPPED shape, `tax` with no `id` -> the phone of the term the page is about ((987) 333-4444 on the Sales archive; the stated taxonomy is ignored), EMPTY elsewhere. The converter leaves it byte-identical: its only faithful rewrite renders empty here, which is the direction the exemption does not cover',
				'{{term_text tax:department|key:phone}}'
			),
			bws_fixture_gb_empty_row(
				'C-CONV7 what C-CONV6 would convert to if it were converted -> EMPTY on the term archive (a terms hop needs a post input) and (987) 333-4444 on nothing here. Value->empty is why C-CONV6 is skipped, and this row is what shows it',
				'{{text src:terms,department|key:phone|limit:1}}'
			),
			bws_fixture_gb_empty_row(
				'C-CONV8 an INERT srcTermIn, the before half -> (987) 333-4444 on the Sales archive (the term this page is about; the stated taxonomy is ignored, because a terms step needs a post input this family only supplies through ref), EMPTY on every other context',
				'{{term_text srcTermIn:department|key:phone}}'
			),
			bws_fixture_gb_empty_row(
				'C-CONV9 what C-CONV8 converts to -> (987) 333-4444 on the Sales archive, EQUAL to C-CONV8 on all seven contexts. The inert key leaves with the source axis it belonged to; folding it into a terms step instead rendered empty here, which is C-CONV7 one root over',
				'{{text key:phone}}'
			),
			bws_fixture_gb_row(
				'C-CONV10 a PINNED tag, the before half -> Support on EVERY context, term archive included (a pin is not an ambient read). Deliberately NOT the term the archive is about: a row pinned at Sales would pass here whether the pin resolved or not',
				"{{term_text id:{$support_id}|use:title}}"
			),
			bws_fixture_gb_row(
				'C-CONV11 what C-CONV10 converts to -> Support on all seven contexts, EQUAL to C-CONV10 on every one. The pinned direction is the only one in this section with no exemption to claim: a tag that named its own term still names it',
				"{{text src:term,{$support_id}|use:title}}"
			),
			bws_fixture_gb_row(
				'C-CONV12 the SAME pin carrying a `tax` -> Support, identical to C-CONV10 everywhere. It converts to C-CONV11 with the taxonomy GONE: a term id is globally unique, so the key adds nothing to a pinned read. This is the one shape `tax` is dropped from - with no `id` beside it the same key is C-CONV6, skipped whole',
				"{{term_text id:{$support_id}|tax:department|use:title}}"
			),
			bws_fixture_gb_empty_row(
				'C-CONV13 a DEAD pin, the before half -> Sales on the TERM ARCHIVE and empty on the other six. A pin naming a term that no longer exists does not render blank: the family falls through to the ambient term and shows whichever term the page is about, as if the author had picked it',
				'{{term_text id:999999|use:title}}'
			),
			bws_fixture_gb_empty_row(
				'C-CONV14 what C-CONV13 converts to -> EMPTY on all seven, term archive included. THE ONE ROW IN THIS SECTION THAT RUNS value->empty: the conversion is not output-neutral for a dead pin, and that is the decided outcome - a broken pin reads as broken (and as `(not available)` in the editor) instead of silently borrowing the page term. Every other pinned row above is byte-identical in both directions',
				'{{text src:term,999999|use:title}}'
			),
		)
	);
}

/**
 * Content for the post that leads the latest-posts home.
 *
 * IT EXISTS TO BE NON-EMPTY. `{{content}}` on a latest-posts home reads whatever post the
 * main query put first, and on this shared fixture site that was `BWSUT Target Post` —
 * another plugin's fixture, carrying zero bytes of content. So the C-row would have pinned
 * "empty" and proved nothing, then flipped to a real value the moment anyone reseeded
 * anything. A post this blueprint owns, with content, dated to lead, makes the row mean
 * what it says.
 *
 * Kept deliberately short: it renders inside the home page's post list, so every byte of it
 * is in the ctx-home-latest baseline.
 *
 * @since 1.19.0
 * @return string
 */
function bws_fixture_page_content_home_lead() {
	// NO LITERAL TAG SYNTAX IN FIXTURE BODY TEXT. The first wording of this sentence
	// named the content tag in braces, GB parsed it as a real dynamic tag, the
	// self-reference resolved empty, and GB hid the whole block — so the post that exists
	// to be non-empty rendered an empty body everywhere, its own page included.
	// `searchpin` is the ctx-search row's whole result set, on purpose. A search for a
	// word many fixtures contain returns a set of same-second posts whose relevance ties
	// MySQL breaks differently per query plan — measured: the same URL served different
	// post lists to the host and the container, so the snapshot could never be stable.
	// One post matching, and it a post this blueprint owns, is what determinism costs.
	return bws_fixture_gb_text_block(
		'Lead post for the latest-posts home context row. Its body is what a bare content read resolves to on that context. Search pin: searchpin.',
		'home-lead'
	);
}

/**
 * Block pattern content for the GB Pro pattern-cache fixture (#99).
 *
 * Carries a MIGRATABLE tag (`post_custom_datetime_single` is a pre-1.6 tag name, so its era
 * is established by construction and the converter always rewrites it) — without one, the
 * fixture cannot be made to diverge and the reconcile has nothing to repair.
 *
 * IT ALSO CARRIES LITERAL BACKSLASHES, in two places, and that is the point of the shape
 * rather than decoration. The escaping hazard this fixture exists to pin lives in the meta
 * layer: update_post_meta() calls wp_unslash(), which strips slashes RECURSIVELY through
 * arrays, so a read-modify-write that does not slash the whole structure back strips one
 * level from every string in the entry on every pass. A corpus with no backslash in it
 * survives that bug intact and the assertion passes while testing nothing.
 *
 *   - the block-comment JSON (`metadata.name` holds an escaped quote) — damages the
 *     `pattern` field, which is what the reconcile writes;
 *   - the rendered code block (a regex, i.e. the ordinary reason real pattern content holds
 *     backslashes) — damages `preview`, which the reconcile must leave alone.
 *
 * verify-pattern-cache.php asserts the backslashes are actually present before relying on
 * them, so a later edit that flattens this string fails loudly instead of going quiet.
 *
 * NOWDOC, not heredoc: every backslash here is literal wire, and PHP interpolation would
 * silently consume some of them.
 *
 * @since 1.17.0
 * @return string
 */
function bws_fixture_pattern_content_legacy_wire() {
	return <<<'HTML'
<!-- wp:paragraph {"metadata":{"name":"He said \"hello\""}} -->
<p>Pattern-cache fixture (#99). Pre-migration wire: {{post_custom_datetime_single date_time_field:event_midnight}}</p>
<!-- /wp:paragraph -->

<!-- wp:code -->
<pre class="wp-block-code"><code>preg_match( '/^\d+\s\w+/', $subject )</code></pre>
<!-- /wp:code -->
HTML;
}
