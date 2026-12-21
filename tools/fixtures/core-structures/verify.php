<?php
/**
 * core-structures blueprint — post-seed smoke test.
 *
 * Renders through the real seam (wp() + fake GB instance) against the seeded
 * /matrix-post-meta/ page. NOT a matrix replacement — the matrices own the full
 * assertion set; this proves the applier landed and the seam reads it.
 *
 * Run (after seed.php, from the wp-litespeed env):
 *   bin/wp.sh <site> eval-file <mounted-repo>/tools/fixtures/core-structures/verify.php \
 *     --url=https://<site-domain>/matrix-post-meta/
 *
 * Assumes the seeded settings baseline (global CC 1, strip OFF).
 */
$fail  = 0;
$check = function ( $label, $ok, $detail = '' ) use ( &$fail ) {
	printf( "[%s] %s%s\n", $ok ? 'PASS' : 'FAIL', $label, $detail !== '' ? " — {$detail}" : '' );
	if ( ! $ok ) { $fail++; }
};

wp(); // real main query from --url

$instance          = new stdClass();
$instance->context = [];

$page = get_page_by_path( 'matrix-post-meta' );
$check( 'page matrix-post-meta exists', $page instanceof WP_Post );
$check( 'page has generated GB content', $page && strpos( $page->post_content, 'wp:generateblocks/text' ) !== false );
$check( 'page meta main_line', get_post_meta( $page->ID, 'main_line', true ) === '(987) 654-3210', var_export( get_post_meta( $page->ID, 'main_line', true ), true ) );

$term = get_term_by( 'slug', 'support', 'department' );
$check( 'term support exists', $term instanceof WP_Term );
$check( 'term meta phone', $term && get_term_meta( $term->term_id, 'phone', true ) === '(987) 111-2222' );

$check( 'option org_phone', get_option( 'options_org_phone' ) === '(987) 555-0000', var_export( get_option( 'options_org_phone' ), true ) );

// AMBIENT-CONTEXT GATE. Everything below this line reads the current post, so
// without --url the main query resolves nothing, $post is null, and every
// context-rooted row fails with an empty render — five FAILs that look like a
// code regression and are not. Bail with the invocation instead.
if ( ! $page instanceof WP_Post || get_queried_object_id() !== $page->ID ) {
	printf(
		"\nABORT — no ambient context (queried object: %s, expected matrix-post-meta: %s).\n"
		. "Re-run with the page URL, or every context-rooted check below fails empty:\n"
		. "  wp eval-file <repo>/tools/fixtures/core-structures/verify.php --url=https://<site-domain>/matrix-post-meta/\n",
		var_export( get_queried_object_id(), true ),
		$page instanceof WP_Post ? $page->ID : 'MISSING'
	);
	exit( 2 );
}

// Render seam end-to-end: phone tag off the matrix-post-meta page context.
$out = GenerateBlocks_Register_Dynamic_Tag::replace_tags( '{{phone key:main_line}}', [], $instance );
$check( 'render {{phone key:main_line}} on /matrix-post-meta/ (CC 1 baseline)', strpos( (string) $out, 'tel:+1-987-654-3210' ) !== false, 'out=' . var_export( $out, true ) );

$out2 = GenerateBlocks_Register_Dynamic_Tag::replace_tags( '{{phone srcTermIn:department|key:phone|limit:5}}', [], $instance );
$check( 'term-hop renders both valid dept numbers', strpos( (string) $out2, '987-111-2222' ) !== false && strpos( (string) $out2, '987-333-4444' ) !== false, 'out=' . var_export( $out2, true ) );

$out3 = GenerateBlocks_Register_Dynamic_Tag::replace_tags( '{{phone src:site|key:org_phone}}', [], $instance );
$check( 'src:site option renders', strpos( (string) $out3, '987-555-0000' ) !== false, 'out=' . var_export( $out3, true ) );

$out4 = GenerateBlocks_Register_Dynamic_Tag::replace_tags( '{{phone src:ref|ref:related_staff|key:main_line}}', [], $instance );
$check( 'src:ref hops to jane-partner', strpos( (string) $out4, '555-200-3000' ) !== false, 'out=' . var_export( $out4, true ) );

// ref-hop RETURN-FORMAT equivalence (RF1/RF2). The reader type-guards
// relationship|post_object and the coercer handles WP_Post as well as ids, but
// until manifest v6 every fixture field returned an ID — so these arms were
// asserted only against a harness shim's guess at ACF's shape. Compared to
// $out4 rather than to a literal: the POINT is that the format is invisible.
$out4b = GenerateBlocks_Register_Dynamic_Tag::replace_tags( '{{phone src:ref|ref:related_staff_obj|key:main_line}}', [], $instance );
$check( 'RF1 relationship return_format:object == id format', (string) $out4b === (string) $out4, 'obj=' . var_export( $out4b, true ) . ' id=' . var_export( $out4, true ) );

$out4c = GenerateBlocks_Register_Dynamic_Tag::replace_tags( '{{phone src:ref|ref:lead_staff_obj|key:main_line}}', [], $instance );
$check( 'RF2 post_object return_format:object == id format', (string) $out4c === (string) $out4, 'obj=' . var_export( $out4c, true ) . ' id=' . var_export( $out4, true ) );

// Same two fields through the CHAIN spelling (5h): `refs,<field>` compiles to
// the same ref step, so all four spellings above must agree.
//
// BOTH SIDES STATE THE LIMIT EXPLICITLY, and that is not tidiness. Since 1.17.0 the
// UNSET tag-level default is selected by the source SPELLING — flat wire bounds at 1,
// chain wire does not (bws_limit_default) — so comparing a bare chain against a bare
// flat tag compares two different quantities and fails by design. Pinning `limit:1`
// on both asks the question this check exists to ask: do the two spellings reach the
// same SOURCE. The differing default is pinned separately, in
// tools/test/limit-default-test-matrix.md §L4.
$out4e = GenerateBlocks_Register_Dynamic_Tag::replace_tags( '{{phone src:ref|ref:related_staff_obj|key:main_line|limit:1}}', [], $instance );
$out4d = GenerateBlocks_Register_Dynamic_Tag::replace_tags( '{{phone src:refs,related_staff_obj|key:main_line|limit:1}}', [], $instance );
$check( 'RF1 chain spelling == flat spelling (limit stated on both)', (string) $out4d === (string) $out4e, 'chain=' . var_export( $out4d, true ) . ' flat=' . var_export( $out4e, true ) );

// And the DIFFERING default is itself asserted, so a future change that quietly
// re-unified the two spellings shows up here rather than only in the matrix.
$out4f = GenerateBlocks_Register_Dynamic_Tag::replace_tags( '{{phone src:refs,related_staff_obj|key:main_line}}', [], $instance );
$check(
	'unset limit: chain wire fans where flat wire bounds at 1',
	(string) $out4f !== (string) $out4 && '' !== (string) $out4f,
	'chain=' . var_export( $out4f, true ) . ' flat=' . var_export( $out4, true )
);

// datetime surface (manifest v3): ACF datetime pair + term date + site datetime.
$check( 'page field event_datetime seeded', get_post_meta( $page->ID, 'event_datetime', true ) === '2030-08-12 09:00:00', var_export( get_post_meta( $page->ID, 'event_datetime', true ), true ) );
$check( 'page field event_thisyear in current year', 0 === strpos( (string) get_post_meta( $page->ID, 'event_thisyear', true ), wp_date( 'Y' ) ), var_export( get_post_meta( $page->ID, 'event_thisyear', true ), true ) );
$check( 'term event_date seeded', $term && get_term_meta( $term->term_id, 'event_date', true ) === '20301005', $term ? var_export( get_term_meta( $term->term_id, 'event_date', true ), true ) : '' );

// The all-day encoding's two ends (manifest v19, #126). Asserting the SECONDS is
// the point: the sentinel matches on H:i, so a seeder that rounded 23:59:00 to the
// next hour would leave the D8 rows passing for the wrong reason.
$check( 'page field event_allday_end seeded at 23:59', get_post_meta( $page->ID, 'event_allday_end', true ) === '2030-08-12 23:59:00', var_export( get_post_meta( $page->ID, 'event_allday_end', true ), true ) );
$check( 'page field event_allday_end_multi seeded at 23:59, two days on', get_post_meta( $page->ID, 'event_allday_end_multi', true ) === '2030-08-14 23:59:00', var_export( get_post_meta( $page->ID, 'event_allday_end_multi', true ), true ) );

$out5 = GenerateBlocks_Register_Dynamic_Tag::replace_tags( '{{datetime_single key:event_datetime}}', [], $instance );
$check( 'render {{datetime_single key:event_datetime}} on /matrix-post-meta/', strpos( (string) $out5, '2030' ) !== false, 'out=' . var_export( $out5, true ) );

$out6 = GenerateBlocks_Register_Dynamic_Tag::replace_tags( '{{datetime_single src:site|key:org_party_datetime}}', [], $instance );
$check( 'src:site datetime option renders', strpos( (string) $out6, '2030' ) !== false, 'out=' . var_export( $out6, true ) );

// content surface (#58): the fixture state the CT rows need. The hop's own
// correctness is the matrix's job — this asserts only that the state exists,
// i.e. that a CT row failing means the CODE moved and not the seed.
$content_page = get_page_by_path( 'matrix-content' );
$check( 'page matrix-content exists', $content_page instanceof WP_Post );
$check(
	'matrix-content field values differ from jane\'s (CT rows need the contrast)',
	$content_page && '(321) 555-0100' === get_post_meta( $content_page->ID, 'main_line', true ),
	$content_page ? var_export( get_post_meta( $content_page->ID, 'main_line', true ), true ) : ''
);
// CT3 asserts the excerpt's read-more link points at the EXCERPTED post, which
// is only readable if the two permalinks differ — cheap to assert, and a seed
// change that collapsed them would make the row silently vacuous.
$jane = get_page_by_path( 'jane-partner', OBJECT, 'staff' );
$check(
	'jane\'s permalink differs from matrix-content\'s (CT3 read-more target)',
	$jane && $content_page && get_permalink( $jane->ID ) !== get_permalink( $content_page->ID ),
	$jane && $content_page ? get_permalink( $jane->ID ) . ' vs ' . get_permalink( $content_page->ID ) : 'missing fixture'
);
$sales = get_term_by( 'slug', 'sales', 'department' );
$check(
	'term blurb seeded on sales, absent on support (CT5 walk)',
	$sales && '' !== (string) get_term_meta( $sales->term_id, 'blurb', true )
		&& $term && '' === (string) get_term_meta( $term->term_id, 'blurb', true ),
	'sales=' . ( $sales ? var_export( get_term_meta( $sales->term_id, 'blurb', true ), true ) : 'no term' )
		. ' support=' . ( $term ? var_export( get_term_meta( $term->term_id, 'blurb', true ), true ) : 'no term' )
);

// Featured-image pair (v42): the parent holds the fixture photo as its thumbnail, the child holds none.
$feat_parent = get_page_by_path( 'matrix-featured' );
$feat_child  = get_page_by_path( 'matrix-featured/matrix-featured-child' );
$feat_att    = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'numberposts' => 1, 'meta_key' => '_bws_fixture_slug', 'meta_value' => 'fixture-photo', 'fields' => 'ids' ) );
$check(
	'matrix-featured has the fixture photo as its featured image; its child has none and is its child',
	$feat_parent && $feat_child && ! empty( $feat_att ) && (int) get_post_thumbnail_id( $feat_parent->ID ) === (int) $feat_att[0] && 0 === (int) get_post_thumbnail_id( $feat_child->ID ) && (int) $feat_child->post_parent === (int) $feat_parent->ID,
	'parent=' . ( $feat_parent ? (int) get_post_thumbnail_id( $feat_parent->ID ) : 'missing' ) . ' child=' . ( $feat_child ? (int) get_post_thumbnail_id( $feat_child->ID ) : 'missing' )
);

// Author image corpus (v29, #144): every user field holds the SAME seeded attachment id, so the
// four rows that read them (text matrix T8.13-T8.16) can only differ by the read, never the data.
$author_user = get_user_by( 'login', 'fixture-author' );
$photo_atts  = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'numberposts' => 1, 'meta_key' => '_bws_fixture_slug', 'meta_value' => 'fixture-photo', 'fields' => 'ids' ) );
$photo_id    = (int) ( $photo_atts[0] ?? 0 );
$photo_stored = array();
foreach ( array( 'author_photo_array', 'author_photo_url', 'author_photo_id', 'author_photo_plain' ) as $photo_key ) {
	$photo_stored[ $photo_key ] = $author_user ? (int) get_user_meta( $author_user->ID, $photo_key, true ) : 0;
}
$check(
	'fixture-author carries the fixture photo id in all four author_photo_* user meta keys',
	$photo_id > 0 && 4 === count( array_filter( $photo_stored, static fn( $v ) => $v === $photo_id ) ),
	'photo=' . $photo_id . ' stored=' . wp_json_encode( $photo_stored )
);

// Refs through a non-post field (v61, #184, fold matrix §F27). Each collision page must share its
// id with the term or user the Linked Records fields store, and those fields must store exactly
// that id: otherwise the EMPTY rows on /matrix-refs/ pass on the leaking build too.
$refs_page      = get_page_by_path( 'matrix-refs' );
$refs_term_hit  = get_page_by_path( 'refs-collision-term' );
$refs_user_hit  = get_page_by_path( 'refs-collision-user' );
$refs_stored    = $refs_page ? array(
	'departments_served'  => get_post_meta( $refs_page->ID, 'departments_served', true ),
	'home_department'     => get_post_meta( $refs_page->ID, 'home_department', true ),
	'account_manager'     => get_post_meta( $refs_page->ID, 'account_manager', true ),
	'account_manager_obj' => get_post_meta( $refs_page->ID, 'account_manager_obj', true ),
) : array();
$check(
	'refs collision pages share their ids with the support term and fixture-author, and the Linked Records fields store those ids (§F27)',
	$term && $author_user && $refs_term_hit && $refs_user_hit && 'publish' === $refs_term_hit->post_status && 'publish' === $refs_user_hit->post_status
		&& (int) $refs_term_hit->ID === (int) $term->term_id && (int) $refs_user_hit->ID === (int) $author_user->ID
		&& array( (string) $term->term_id ) === array_map( 'strval', (array) ( $refs_stored['departments_served'] ?? array() ) )
		&& (string) $term->term_id === (string) ( $refs_stored['home_department'] ?? '' )
		&& (string) $author_user->ID === (string) ( $refs_stored['account_manager'] ?? '' )
		&& (string) $author_user->ID === (string) ( $refs_stored['account_manager_obj'] ?? '' ),
	'term=' . ( $term ? $term->term_id : 'missing' ) . ' user=' . ( $author_user ? $author_user->ID : 'missing' )
		. ' term_hit=' . ( $refs_term_hit ? $refs_term_hit->ID : 'missing' ) . ' user_hit=' . ( $refs_user_hit ? $refs_user_hit->ID : 'missing' )
		. ' stored=' . wp_json_encode( $refs_stored )
);

// A `refs(terms)` step lands on terms (v68, FW-203, fold matrix §F28). The fixtures hold what the rows
// expect: a Credits row per department, a Taxonomy field on a term, a user and the options page, and
// plain meta with two term ids. Held as term ids, because that is what each Taxonomy field stores.
$support_term = get_term_by( 'slug', 'support', 'department' );
$sales_term   = get_term_by( 'slug', 'sales', 'department' );
$f28_term_ids = static fn( $terms ) => array_map( static fn( $t ) => $t ? (int) $t->term_id : 0, $terms );
$f28_credits  = $refs_page ? (array) get_field( 'credits', $refs_page->ID, false ) : array();
$f28_stored   = array(
	'credits'          => array_map( static fn( $row ) => array_map( 'intval', array( $row['field_bwsfx_credit_dept'] ?? 0, $row['field_bwsfx_credit_dept_obj'] ?? 0 ) ), array_values( $f28_credits ) ),
	'dept_partners'    => $sales_term ? array_map( 'intval', (array) get_term_meta( $sales_term->term_id, 'dept_partners', true ) ) : array(),
	'author_home_dept' => $author_user ? (int) get_user_meta( $author_user->ID, 'author_home_dept', true ) : 0,
	'org_home_dept'    => (int) get_option( 'options_org_home_dept' ),
	'plain_dept_ids'   => $refs_page ? array_map( 'intval', (array) get_post_meta( $refs_page->ID, 'plain_dept_ids', true ) ) : array(),
);
$f28_want = $f28_term_ids( array( $support_term, $sales_term ) );
$check(
	'refs(terms) fixtures store the Support and Sales term ids where the §F28 rows read them',
	$support_term && $sales_term
		&& array( array( $f28_want[0], $f28_want[1] ), array( $f28_want[1], $f28_want[0] ) ) === $f28_stored['credits']
		&& 2 === count( $f28_stored['dept_partners'] ) && $f28_want[0] === $f28_stored['dept_partners'][0]
		&& $f28_want[0] === $f28_stored['author_home_dept'] && $f28_want[1] === $f28_stored['org_home_dept']
		&& $f28_want === $f28_stored['plain_dept_ids'],
	'want=' . wp_json_encode( $f28_want ) . ' stored=' . wp_json_encode( $f28_stored )
);

// A `refs(users)` step lands on users (v69, FW-203, fold matrix §F29). This pins the FIXTURE, not product
// code: no revert of the engine fails it. The fixtures hold what the rows
// expect: the three User return formats name Fixture Author, the multiple field and the plain meta name
// Other Author first, and a Credits row each. Held as user ids, because that is what a User field stores.
$other_user  = get_user_by( 'login', 'fixture-other-author' );
$f29_credits = $refs_page ? array_values( (array) get_field( 'credits', $refs_page->ID, false ) ) : array();
$f29_ids     = static fn( $v ) => array_map( 'intval', (array) $v );
$f29_stored  = $refs_page ? array(
	'single'    => array_map( static fn( $n ) => (int) get_post_meta( $refs_page->ID, $n, true ), array( 'account_manager', 'account_manager_obj', 'account_manager_arr' ) ),
	'reviewers' => $f29_ids( get_post_meta( $refs_page->ID, 'reviewers', true ) ),
	'credits'   => array_map( static fn( $row ) => (int) ( $row['field_bwsfx_credit_reviewer'] ?? 0 ), $f29_credits ),
	'plain'     => $f29_ids( get_post_meta( $refs_page->ID, 'plain_user_ids', true ) ),
	'titles'    => array( $author_user ? get_user_meta( $author_user->ID, 'author_job_title', true ) : '', $other_user ? get_user_meta( $other_user->ID, 'author_job_title', true ) : '' ),
) : array();
$f29_want = ( $author_user && $other_user ) ? array( (int) $author_user->ID, (int) $other_user->ID ) : array( 0, 0 );
$check(
	'refs(users) fixtures store Fixture Author and Other Author where the §F29 rows read them',
	$author_user && $other_user && $refs_page
		&& array( $f29_want[0], $f29_want[0], $f29_want[0] ) === $f29_stored['single']
		&& array( $f29_want[1], $f29_want[0] ) === $f29_stored['reviewers']
		&& $f29_want === $f29_stored['credits']
		&& array( $f29_want[1], $f29_want[0] ) === $f29_stored['plain']
		&& array( 'Staff Writer', 'Copy Editor' ) === $f29_stored['titles'],
	'want=' . wp_json_encode( $f29_want ) . ' stored=' . wp_json_encode( $f29_stored )
);

// -----------------------------------------------------------------------------
// External-source contract (#85): the two registered roots, the fixture source's
// deterministic resolution, and the migration entries the FR3 corpus converts through.
//
// These read through the ROOT, not through the ambient page, so they are valid
// under this file's --url even though that url is matrix-post-meta: a registered
// root resolves its own entity. That independence is the property.
// -----------------------------------------------------------------------------
$root_target = get_page_by_path( 'fixture-root', OBJECT, 'staff' );
$check( 'fixture root target staff/fixture-root exists', $root_target instanceof WP_Post );
$check(
	'fixture root target carries its own role (the ambient contrast)',
	$root_target && 'Fixture Root Role' === get_post_meta( $root_target->ID, 'role', true ),
	$root_target ? var_export( get_post_meta( $root_target->ID, 'role', true ), true ) : ''
);

$root_rows = function_exists( 'bws_registered_root_rows' ) ? bws_registered_root_rows() : array();
$root_keys = wp_list_pluck( $root_rows, 'value' );
$check( 'class-route root offered in the chain-root rows', in_array( 'fixture', $root_keys, true ), 'rows=' . implode( ',', $root_keys ) );
$check( 'filter-route root offered in the chain-root rows', in_array( 'fixture_alt', $root_keys, true ), 'rows=' . implode( ',', $root_keys ) );

$fx1 = GenerateBlocks_Register_Dynamic_Tag::replace_tags( '{{text src:fixture|key:role}}', [], $instance );
$check( 'class-route root resolves from seeded content', 'Fixture Root Role' === trim( (string) $fx1 ), 'out=' . var_export( $fx1, true ) );

$fx2 = GenerateBlocks_Register_Dynamic_Tag::replace_tags( '{{text src:fixture_alt|key:venue_city}}', [], $instance );
$check( 'filter-route root resolves from seeded content', 'Chatham' === trim( (string) $fx2 ), 'out=' . var_export( $fx2, true ) );

// NOT REQUEST STATE: the same tag renders the same value with a DIFFERENT ambient
// post queried. A root that quietly fell through to the ambient entity would
// answer this page's 'Ambient Page Role' on one of the two.
$corpus_page = get_page_by_path( 'matrix-fixture-roots' );
$check( 'page matrix-fixture-roots exists', $corpus_page instanceof WP_Post );
$check(
	'corpus page carries the ambient contrast value',
	$corpus_page && 'Ambient Page Role' === get_post_meta( $corpus_page->ID, 'role', true ),
	$corpus_page ? var_export( get_post_meta( $corpus_page->ID, 'role', true ), true ) : ''
);
if ( $corpus_page instanceof WP_Post ) {
	$prev_post = $GLOBALS['post'] ?? null;
	$GLOBALS['post'] = $corpus_page;
	setup_postdata( $corpus_page );
	$fx3 = GenerateBlocks_Register_Dynamic_Tag::replace_tags( '{{text src:fixture|key:role}}', [], $instance );
	$fx4 = GenerateBlocks_Register_Dynamic_Tag::replace_tags( '{{text key:role}}', [], $instance );
	$GLOBALS['post'] = $prev_post;
	if ( $prev_post ) {
		setup_postdata( $prev_post );
	}
	$check( 'rooted read is INVARIANT under a different ambient post', trim( (string) $fx3 ) === trim( (string) $fx1 ), 'here=' . var_export( $fx3, true ) . ' there=' . var_export( $fx1, true ) );
	$check( 'the unrooted read on that same post is DIFFERENT (so the row is not vacuous)', 'Ambient Page Role' === trim( (string) $fx4 ), 'out=' . var_export( $fx4, true ) );
}

// THE POST-REMOVAL SHAPE, asserted rather than assumed (FW-129). No `fixture_*` tag is
// minted any more — `register_modifier()` is deleted — so the seeded FR3 wire is unregistered wire, which is precisely the
// state the converter has to keep working in.
// Asserted as a NEGATIVE because the whole corpus below is about strings the converter
// matches, and a family that quietly came back would make every one of them vacuous.
$tags = class_exists( 'GenerateBlocks_Register_Dynamic_Tag' ) ? array_keys( GenerateBlocks_Register_Dynamic_Tag::get_tags() ?? [] ) : array();
$fx_family = preg_grep( '/^fixture_/', $tags );
$check( 'no fixture_* tag family is registered', array() === $fx_family, 'found=' . implode( ',', $fx_family ) );

// And the entries ARE: one for every `fixture_*` shape the corpus page stores. The generator
// takes its keys from its caller (schema.php lists them), so the expectation is read off the
// seeded wire itself — a shape seeded without an entry fails here instead of rendering
// unconverted without notice.
$fx_entries = array();
if ( class_exists( 'BWS\DynamicTags\MigrationRegistry' ) ) {
	foreach ( \BWS\DynamicTags\MigrationRegistry::get_by_type( 'tag' ) as $entry ) {
		if ( 0 === strpos( (string) ( $entry['match_tag'] ?? '' ), 'fixture_' ) ) {
			$fx_entries[] = (string) $entry['match_tag'];
		}
	}
}
$fx_seeded = array();
if ( $corpus_page instanceof WP_Post ) {
	preg_match_all( '/\{\{(fixture_[a-z_]+)/', (string) $corpus_page->post_content, $fx_m );
	$fx_seeded = array_values( array_unique( $fx_m[1] ) );
}
$check( 'every seeded fixture_* shape has a MIGRATION ENTRY', array() !== $fx_seeded && array() === array_diff( $fx_seeded, $fx_entries ), 'seeded=' . implode( ',', $fx_seeded ) . ' entries=' . implode( ',', $fx_entries ) );

// THE FOUR FR3 SHAPES, read through the wire each one MIGRATES TO. This is the half of the
// old pair that survives the family: verify-migration.php pins that the converter produces
// exactly these strings from the seeded wire, and these pin that they render the values the
// matrix rows claim. The `fixture_*` side is gone — unregistered wire renders its own
// braces, which is the accepted cost recorded on the registrar in schema.php.
$base2 = GenerateBlocks_Register_Dynamic_Tag::replace_tags( '{{text src:fixture;refs,related_staff|key:role|limit:1}}', [], $instance );
$check( 'relationship-hop shape: the migrated chain wire renders', 'Fixture Ref Role' === trim( (string) $base2 ), 'chain=' . var_export( $base2, true ) );

$base3 = GenerateBlocks_Register_Dynamic_Tag::replace_tags( '{{text src:fixture;terms,department|key:email|limit:1}}', [], $instance );
$check( 'taxonomy-sidecar shape: the migrated chain wire renders (-> the ROOT\'s term)', 'sales@example.test' === trim( (string) $base3 ), 'chain=' . var_export( $base3, true ) );

$base4 = GenerateBlocks_Register_Dynamic_Tag::replace_tags( '{{text src:fixture;refs,related_staff;terms,department|key:email|limit:1}}', [], $instance );
$check( 'both-sidecars shape: the migrated chain wire renders (-> the hop TARGET\'s term)', 'warehouse@example.test' === trim( (string) $base4 ), 'chain=' . var_export( $base4, true ) );

// FR3.6's target. The modifier it replaced returned on `site` before reading either
// sidecar and rendered EMPTY; that divergence is no longer measurable here (there is no
// modifier left to render), so what stays is the half that still means something: the
// migrated wire renders the site read, and a future change that re-blanked it fails.
$base5 = GenerateBlocks_Register_Dynamic_Tag::replace_tags( '{{text src:site|use:key|key:organization_email}}', [], $instance );
$check( 'site shape: the migrated wire renders the site read', 'info@example.test' === trim( (string) $base5 ), 'migrated=' . var_export( $base5, true ) );

// THE CONVERTER'S OWNERSHIP GUARD, against a REAL co-resident registry. GB Query Enhancements
// is a required active plugin on this site and registers `term_title` and `term_description`,
// two names the converter still migrates and no tag of ours registers. Our
// registration pass no longer touches either, so the collision record is empty for both and
// only the live registry can say another plugin answers for them. converter-ownership-test.php
// holds the rule with a fake registry; this holds that the real one reaches it.
if ( class_exists( 'BWS\DynamicTags\Admin\TagConverter' ) && function_exists( 'bws_gb_tag_held_by_other' ) ) {
	$gbqe_active = isset( GenerateBlocks_Register_Dynamic_Tag::get_tags()['term_title'] );
	$check( 'GB Query Enhancements holds term_title in the live registry (precondition)', $gbqe_active );

	$ownership_cases = array(
		'term_title'       => array( 'declined', 'name_not_ours' ),
		'term_description' => array( 'declined', 'name_not_ours' ),
		'term_text'        => array( 'convert', '' ),
		'term_name'        => array( 'convert', '' ),
	);
	foreach ( $ownership_cases as $own_tag => $own_expect ) {
		$own = \BWS\DynamicTags\Admin\TagConverter::classify_tag( $own_tag, $own_tag );
		$check( "converter classifies stored {{{$own_tag}}} as {$own_expect[0]}" . ( '' !== $own_expect[1] ? " ({$own_expect[1]})" : '' ), $own_expect[0] === $own['status'] && $own_expect[1] === $own['reason'], 'got=' . $own['status'] . '/' . $own['reason'] );
	}

	// The decline line must NAME the plugin, though the collision record has nothing for these names.
	$own_report = \BWS\DynamicTags\Admin\TagConverter::report_channels( array(
		array( 'deprecated_tags' => array( array( 'tag' => 'term_title', 'status' => 'declined', 'reason' => 'name_not_ours', 'count' => 1, 'sample' => '{{term_title}}' ) ) ),
	) );
	$own_line = (string) ( $own_report['declined'][0]['line'] ?? '' );
	$check( 'the decline line names the plugin that holds the name', false !== strpos( $own_line, 'GB Query Enhancements' ), 'line=' . var_export( $own_line, true ) );
}

// ---------------------------------------------------------------------------
// SOURCE GATE corpus (v13, ADR 0007) — fold matrix §F17.
// ---------------------------------------------------------------------------
// The only fixture in the blueprint whose rows READ DIFFERENTLY PER VIEWER, which is
// why it is asserted here rather than left to the matrix alone: a hand run measures
// whichever viewer the operator happened to be, and the two arms are the property.
// Each shape is rendered TWICE off one ambient post, as administrator (this script's
// own context) and as nobody, and the assertions are on the DIVERGENCE.
//
// Fixture integrity first. Every render below reads `Grace` when the gate works and
// also when `gate_staff` is empty, so an unseeded field would pass the anonymous arm
// silently — these four checks are what make the arms mean something.
$gate_page = get_page_by_path( 'matrix-gate' );
$check( 'page matrix-gate exists', $gate_page instanceof WP_Post );
if ( $gate_page instanceof WP_Post ) {
	$gate_refs   = (array) get_post_meta( $gate_page->ID, 'gate_staff', true );
	$gate_status = array_map(
		function ( $id ) {
			$p = get_post( (int) $id );
			return $p ? $p->post_status : 'MISSING';
		},
		$gate_refs
	);
	$check(
		'gate_staff names a draft, then a private, then a published staff single',
		array( 'draft', 'private', 'publish' ) === array_values( $gate_status ),
		'statuses=' . implode( ',', $gate_status )
	);

	$stale = (array) get_post_meta( $gate_page->ID, 'stale_ref', true );
	$check(
		'stale_ref leads with a genuinely DELETED id and follows with a live one',
		2 === count( $stale ) && null === get_post( (int) $stale[0] ) && null !== get_post( (int) ( $stale[1] ?? 0 ) ),
		'stale_ref=' . implode( ',', $stale )
	);

	$draft_ref = (array) get_post_meta( $gate_page->ID, 'via_draft', true );
	$draft_id  = (int) ( $draft_ref[0] ?? 0 );
	$check(
		'via_draft names the draft, whose own reports_to is PUBLISHED (so §F17.4 is about the stone)',
		$draft_id && 'draft' === get_post_status( $draft_id )
			&& 'publish' === get_post_status( (int) ( ( (array) get_post_meta( $draft_id, 'reports_to', true ) )[0] ?? 0 ) ),
		'via_draft=' . $draft_id
	);

	// Both arms, one ambient post. The user swap is restored before the summary.
	$prev_post       = $GLOBALS['post'] ?? null;
	$prev_user       = get_current_user_id();
	$GLOBALS['post'] = $gate_page;
	setup_postdata( $gate_page );

	$render = function ( $tag ) use ( $instance ) {
		return trim( (string) GenerateBlocks_Register_Dynamic_Tag::replace_tags( $tag, [], $instance ) );
	};
	$first_tag = '{{content src:refs,gate_staff|use:key|key:name_first}}';
	$hop_tag   = '{{content src:refs,via_draft;refs,reports_to|use:key|key:name_first}}';
	$stale_tag = '{{text src:refs,stale_ref|use:key|key:name_first|limit:1}}';
	$trash_tag = '{{text src:refs,trash_ref|use:key|key:name_first|limit:1}}';
	$att_tag   = '{{text src:refs,feature_image|use:title}}';

	// WP-CLI runs with NO current user unless --user is passed, and this script does
	// not assume one the way seed.php does — so the administrator arm has to set one
	// explicitly. Without it BOTH arms are anonymous, they agree, and the divergence
	// this section exists to assert reads as a code regression.
	$admins   = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
	$admin_id = (int) ( $admins[0] ?? 0 );
	$check( 'an administrator exists to run the viewer-relative arm as', $admin_id > 0, 'user=' . $admin_id );

	// The two AUTHOR arms (v14, §F17.6/§F17.7). Both are logged in and neither can
	// read every draft, so what separates them is ownership alone — which is the
	// difference between a viewer-relative gate and a logged-in-relative one.
	$owner_user = get_user_by( 'login', 'fixture-author' );
	$owner_id   = $owner_user ? (int) $owner_user->ID : 0;
	$other_user = get_user_by( 'login', 'fixture-other-author' );
	$other_id   = $other_user ? (int) $other_user->ID : 0;
	$check( 'the gate draft is OWNED by fixture-author (an admin-authored draft cannot measure ownership)', $owner_id > 0 && $draft_id && (int) get_post_field( 'post_author', $draft_id ) === $owner_id, 'owner=' . $owner_id . ' draft_author=' . ( $draft_id ? get_post_field( 'post_author', $draft_id ) : 'n/a' ) );
	$check( 'a SECOND author-role user exists for the negative arm', $other_id > 0 && in_array( 'author', (array) ( $other_user->roles ?? array() ), true ), 'user=' . $other_id );

	$trash_ref = (array) get_post_meta( $gate_page->ID, 'trash_ref', true );
	$check(
		'trash_ref leads with a TRASHED post and follows with a live one',
		2 === count( $trash_ref ) && 'trash' === get_post_status( (int) $trash_ref[0] ) && 'publish' === get_post_status( (int) ( $trash_ref[1] ?? 0 ) ),
		'statuses=' . get_post_status( (int) ( $trash_ref[0] ?? 0 ) ) . ',' . get_post_status( (int) ( $trash_ref[1] ?? 0 ) )
	);
	$att_id = (int) get_post_meta( $gate_page->ID, 'feature_image', true );
	$check(
		'feature_image on the gate page names an ATTACHMENT whose raw status is the internal `inherit`',
		$att_id && 'attachment' === get_post_type( $att_id ) && 'inherit' === get_post_field( 'post_status', $att_id ),
		'att=' . $att_id . ' raw=' . ( $att_id ? get_post_field( 'post_status', $att_id ) : 'n/a' )
	);

	wp_set_current_user( $admin_id );
	$admin_first = $render( $first_tag );
	$admin_hop   = $render( $hop_tag );
	$admin_stale = $render( $stale_tag );
	$admin_trash = $render( $trash_tag );
	$admin_att   = $render( $att_tag );

	wp_set_current_user( $owner_id );
	$owner_first = $render( $first_tag );

	wp_set_current_user( $other_id );
	$other_first = $render( $first_tag );

	wp_set_current_user( 0 );
	$anon_first = $render( $first_tag );
	$anon_hop   = $render( $hop_tag );
	$anon_stale = $render( $stale_tag );
	$anon_trash = $render( $trash_tag );
	$anon_att   = $render( $att_tag );

	wp_set_current_user( $prev_user );
	$GLOBALS['post'] = $prev_post;
	if ( $prev_post ) {
		setup_postdata( $prev_post );
	}

	$check( 'F17.1 anonymous reads the first VISIBLE source, past the draft and the private one', '<p>Grace</p>' === $anon_first, 'out=' . var_export( $anon_first, true ) );
	$check( 'F17.2 an administrator reads the DRAFT — the visible level is viewer-relative', '<p>Dana</p>' === $admin_first, 'out=' . var_export( $admin_first, true ) );
	$check( 'F17.4 the chain through the draft is CUT for a visitor', '' === $anon_hop, 'out=' . var_export( $anon_hop, true ) );
	$check( 'F17.5 the same chain resolves for a viewer who may read the stone (so F17.4 is not a missing hop)', '<p>Grace</p>' === $admin_hop, 'out=' . var_export( $admin_hop, true ) );
	// EXISTS is not viewer-relative, so this pair must AGREE. A divergence here means
	// the deleted id started being answered by a capability check.
	$check( 'F17.3 a deleted id fails for BOTH viewers and spends no limit budget', 'Grace' === $anon_stale && $anon_stale === $admin_stale, 'anon=' . var_export( $anon_stale, true ) . ' admin=' . var_export( $admin_stale, true ) );
	$check( 'F17.6 the draft OWNER reads their own draft', '<p>Dana</p>' === $owner_first, 'out=' . var_export( $owner_first, true ) );
	// The pair is the assertion, not either half: 'Grace' alone would also be
	// printed by a gate that refused every logged-in non-admin, and 'Dana' alone by
	// one that resolved any draft for anyone signed in.
	$check( 'F17.7 a DIFFERENT author, equally logged in, does not', '<p>Grace</p>' === $other_first, 'out=' . var_export( $other_first, true ) );
	// Trash is the one status where EXISTS passes and VISIBLE fails for everyone, so
	// this pair must AGREE while F17.1/F17.2 diverge on the same page.
	$check( 'F17.8 a TRASHED source is refused for both viewers and spends no limit budget', 'Grace' === $anon_trash && $anon_trash === $admin_trash, 'anon=' . var_export( $anon_trash, true ) . ' admin=' . var_export( $admin_trash, true ) );
	$check( 'F17.9 an ATTACHMENT source resolves for a visitor (its `inherit` is the PARENT status, not an internal refusal)', 'Fixture Photo' === $anon_att && $anon_att === $admin_att, 'anon=' . var_export( $anon_att, true ) . ' admin=' . var_export( $admin_att, true ) );

	// THE VISIBILITY FILTER (FW-89), registered in-process and removed after each arm, so no
	// fixture page moves. One stub consumer refuses one id; the contract under test is that a
	// filter refusal behaves exactly like a default refusal, and that the filter never sees
	// a source the default already refused (restrict-only by construction, not by convention).
	$dana_id  = (int) ( $gate_refs[0] ?? 0 );
	$paul_id  = (int) ( $gate_refs[1] ?? 0 );
	$grace_id = (int) ( $gate_refs[2] ?? 0 );
	$refuse   = 0;
	$seen     = array();
	$stub     = static function ( $ok, $source ) use ( &$refuse, &$seen ) {
		$seen[] = (int) ( $source['id'] ?? 0 );
		if ( ! $ok ) {
			return $ok;
		}
		return $refuse !== (int) ( $source['id'] ?? 0 );
	};
	add_filter( 'bws_dynamic_tags_source_visible', $stub, 10, 2 );

	$GLOBALS['post'] = $gate_page;
	setup_postdata( $gate_page );

	wp_set_current_user( 0 );
	$refuse          = $grace_id;
	$seen            = array();
	$anon_filtered   = $render( $first_tag );
	$anon_seen       = $seen;

	wp_set_current_user( $admin_id );
	$refuse          = $dana_id;
	$admin_filtered  = $render( $first_tag );
	// limit:2 over draft, private, published: a refused Dana that still spent a slot
	// would leave room for Paul alone.
	$admin_limited   = $render( '{{text src:refs,gate_staff|use:key|key:name_first|limit:2|sep:, }}' );

	// The query-loop route: the factory hands the loop item on as a post source and the
	// traversal gates it, the same function a chain reaches. Same fake instance shape
	// `bws render-tag --loop-item=` builds.
	wp_set_current_user( 0 );
	$loop_instance          = new stdClass();
	$loop_instance->context = array(
		'generateblocks/loopItem'  => $grace_id,
		'generateblocks/queryType' => 'WP_Query',
	);
	$loop_render = static function () use ( $loop_instance ) {
		return trim( (string) GenerateBlocks_Register_Dynamic_Tag::replace_tags( '{{text key:name_first}}', [], $loop_instance ) );
	};
	$refuse        = 0;
	$loop_open     = $loop_render();
	$refuse        = $grace_id;
	$loop_filtered = $loop_render();

	remove_filter( 'bws_dynamic_tags_source_visible', $stub, 10 );
	wp_set_current_user( $prev_user );
	$GLOBALS['post'] = $prev_post;
	if ( $prev_post ) {
		setup_postdata( $prev_post );
	}

	$check( 'FW-89.1 a filter refusing the only visible source leaves the tag EMPTY for a visitor', '' === $anon_filtered, 'out=' . var_export( $anon_filtered, true ) );
	$check( 'FW-89.2 a filter-refused source is passed over: the next usable one is read', '<p>Paul</p>' === $admin_filtered, 'out=' . var_export( $admin_filtered, true ) );
	$check( 'FW-89.2b a filter-refused source spends no limit slot (limit:2 still reads two)', 'Paul, Grace' === $admin_limited, 'out=' . var_export( $admin_limited, true ) );
	// Both halves: absent ids prove restrict-only; Grace present proves the stub ran at all.
	$check(
		'FW-89.3 the filter never sees a source the default refused (draft + private absent, Grace present)',
		$grace_id && in_array( $grace_id, $anon_seen, true ) && ! in_array( $dana_id, $anon_seen, true ) && ! in_array( $paul_id, $anon_seen, true ),
		'seen=' . implode( ',', $anon_seen )
	);
	$check( 'FW-89.4 the query-loop caller reads the item with no refusal (non-vacuity)', 'Grace' === $loop_open, 'out=' . var_export( $loop_open, true ) );
	$check( 'FW-89.5 the query-loop caller honors the filter: refused item reads empty', '' === $loop_filtered, 'out=' . var_export( $loop_filtered, true ) );
}

/*
 * THE FILTER LAYER, PINNED — one tag string, both render paths.
 *
 * `replace_tags()` called directly DOES reach `generateblocks_dynamic_tag_replacement`; the
 * filter is applied inside it, between the callback and the required-bail. That is easy to
 * get backwards, and this file said the opposite until 2026-08-24 on a misread `od -c`. A
 * false does-not-prove is worse than silence: it retires an instrument nobody then rechecks.
 * Nothing failed while it was wrong, which is why it is an assertion now rather than prose.
 *
 * Both arms render the SAME string. Brackets delimit the tag so the output can be lifted out
 * of the block arm's markup by position — the subject is the trailing space
 * includes/hooks.php adds to a bare '0', and any trim() on the way would erase it.
 *
 * MUTATION-VERIFIED 2026-08-24: disabling the '0' branch in includes/hooks.php makes BOTH
 * arms report NOT FOUND rather than a bare '0' — without the pad, GB's required-bail kills
 * the whole string, brackets included. The guard is what keeps such a block on the page at
 * all, which is the point the two assertions below are standing on.
 *
 * NOT a claim that the two paths are equivalent. They are not: $block is array() here, no
 * query loop exists, and the_content filters never run. Those gaps are what the page
 * snapshots below cover. This pins the part that IS shared.
 */
$zero_wire = '[{{text key:bws_zero_probe}}]';

$zero_lift = static function ( $html ) {
	$open = strpos( (string) $html, '[' );

	if ( false === $open ) {
		return null;
	}

	$close = strpos( (string) $html, ']', $open );

	return false === $close ? null : substr( (string) $html, $open + 1, $close - $open - 1 );
};

$zero_direct = $zero_lift(
	GenerateBlocks_Register_Dynamic_Tag::replace_tags( $zero_wire, [], $instance )
);

$zero_block = $zero_lift(
	do_blocks(
		'<!-- wp:generateblocks/text {"uniqueId":"bwszeropin","tagName":"p","className":""} -->' . PHP_EOL
		. '<p class="gb-text">' . $zero_wire . '</p>' . PHP_EOL
		. '<!-- /wp:generateblocks/text -->'
	)
);

$zero_hex = static function ( $v ) {
	return null === $v ? 'NOT FOUND' : bin2hex( $v ) . ' (' . strlen( $v ) . ' bytes)';
};

$check(
	'replacement filter fires through replace_tags() — bare 0 comes back padded',
	'0 ' === $zero_direct,
	$zero_hex( $zero_direct ) . ', expected ' . bin2hex( '0 ' )
);

$check(
	'both render paths agree on the tag output, byte for byte',
	null !== $zero_direct && $zero_direct === $zero_block,
	'direct ' . $zero_hex( $zero_direct ) . ' vs block ' . $zero_hex( $zero_block )
);

/*
 * Text matrix T5.2's expectation, and the one thing that can falsify it QUIETLY.
 *
 * T5.2 renders `{{comments_count none:0}}` and expects a bare '0' — but only because this page
 * has no comments, which nothing seeds and nothing closes. One comment and the row prints a real
 * count instead, the page snapshot fails, and the diff reads exactly like the zero guard having
 * stopped covering GB's own tags. It is not detection that is missing (the snapshot catches it);
 * it is the cause, which the diff cannot show.
 *
 * So this assertion is diagnostic, not protective. Its message is the whole point of it.
 */
$zero_comments = (int) get_comments( array( 'post_id' => $page->ID, 'count' => true ) );

$check(
	'text matrix T5.2 assumes /matrix-post-meta/ has no comments',
	0 === $zero_comments,
	$zero_comments . ' comment(s) on /matrix-post-meta/. Non-zero here means T5.2 renders that '
		. 'count instead of a bare 0, so a page-snapshot diff on that row is THIS, not the zero '
		. 'guard having stopped covering GB\'s own tags.'
);

/*
 * Loop matrix QL3's expectation, and it fails the same QUIET way T5.2 does.
 *
 * QL3 renders `{{term_count}}` in a term loop and expects a bare '0' on the Workshop term — but
 * only because that term is assigned to no post, which is the whole reason it exists (blueprint
 * v16). Assign one and the row prints a real count, the page snapshot fails, and the diff reads
 * exactly like the zero guard having stopped covering tags that are not ours. Diagnostic, not
 * protective: the snapshot already detects it, and what is missing from that diff is the cause.
 *
 * The repair is by hand unless the post that gained the term is one the manifest's `post_terms`
 * lists, since that is the set a reseed rewrites.
 */
$workshop = get_term_by( 'slug', 'workshop', 'department' );

$check(
	'loop matrix QL3 assumes the Workshop department term carries no posts',
	$workshop && 0 === (int) $workshop->count,
	$workshop
		? 'Workshop holds ' . (int) $workshop->count . ' post(s). Non-zero here means QL3 renders '
			. 'that count instead of a bare 0, so a page-snapshot diff on that row is THIS, not the '
			. 'zero guard having stopped covering tags that are not ours. Unassign it; a reseed rewrites '
			. 'terms only on the posts the manifest lists.'
		: 'No `workshop` term in the `department` taxonomy. Reseed; QL3 has nothing to read without it.'
);

// ---------------------------------------------------------------------------
// GB 2.4 TRUST MODEL — what GenerateBlocks already enforces for our tags.
// ---------------------------------------------------------------------------
// THESE PINS MEASURE GENERATEBLOCKS, NOT THIS PLUGIN. GB 2.4 guards dynamic data in
// two layers: a save gate (a convenience layer that stops a restricted user
// persisting marker content) and a render-time post-source taint model, which GB's
// own class doc names as the security boundary the gate is explicitly not. Our tags
// inherit BOTH without registering anything — the gate's `applies` predicate keys on
// `{{` plus a dynamic-tag-enabled GB block rather than on tag names, and the taint
// layer enumerates the whole tag registry — which is why this plugin registers no
// save-gate rule of its own.
//
// That inheritance is a property of someone else's code. It was stated in prose in
// docs/gb-constraints.md from 1.19.0 and run against one of our tags for the first
// time here; a claim about an instrument is measured or pinned, never inferred.
//
// A FAILURE HERE USUALLY MEANS GB MOVED. Read GB's diff before reading it as a
// regression in this plugin, and do NOT change our code to make it green — on this
// surface that is how a gate gets quietly removed. docs/update-triggers.md
// §GB trust-model consumption change owns the rule.
//
// THE DEPENDENCY IS REQUIRED, NOT OPTIONAL: a missing class FAILS rather than skips.
// A skipped security pin is indistinguishable from a passing one in the summary,
// which is the whole failure mode this section exists over.
$trust_ready = class_exists( 'GenerateBlocks_Dynamic_Tag_Security' )
	&& method_exists( 'GenerateBlocks_Dynamic_Tag_Security', 'should_validate_content' )
	&& method_exists( 'GenerateBlocks_Dynamic_Tag_Security', 'save_is_restricted' )
	&& method_exists( 'GenerateBlocks_Dynamic_Tag_Security', 'render_with_content_source' );
$check(
	'GB 2.4 trust model is reachable (save gate + taint model)',
	$trust_ready,
	'GB ' . ( defined( 'GENERATEBLOCKS_VERSION' ) ? GENERATEBLOCKS_VERSION : 'version unknown' )
);

if ( $trust_ready ) {
	// P1 — the save gate's `applies` predicate SEES our tags. Asserted against the
	// seeded page's own content so the markup is real rather than hand-built to pass.
	// `false` = the content is unslashed, which is how GB's own rule calls it since 2.5.0
	// (older GB ignores the extra argument and unslashes unconditionally).
	$check(
		'P1 applies: GB scans a GB block carrying one of our tags',
		true === GenerateBlocks_Dynamic_Tag_Security::should_validate_content( $page->post_content, false )
	);

	// The two negative controls are what make P1 mean something — a predicate that
	// returned true unconditionally would satisfy the assert above on its own. They
	// also pin WHY we are covered: the BLOCK, not the tag name. If GB ever narrows
	// this to a name list, our tags leave the gate silently and the first control flips.
	$check(
		'P1 control: one of our tags OUTSIDE a GB block is not scanned',
		false === GenerateBlocks_Dynamic_Tag_Security::should_validate_content( '<p>{{phone key:main_line}}</p>', false )
	);
	$check(
		'P1 control: a GB block carrying no tag is not scanned',
		false === GenerateBlocks_Dynamic_Tag_Security::should_validate_content(
			"<!-- wp:generateblocks/text {\"tagName\":\"p\"} -->\n<p>plain</p>\n<!-- /wp:generateblocks/text -->",
			false
		)
	);

	// P2 — the whole conjunction, which P1 cannot reach. GB blocks a save only on
	// `enforced && applies && ! user_can && ! exempt`, so P1 pins one conjunct and
	// says nothing about who is stopped. post_id 0 states a NEW page: the shared
	// no-new-exposure exemption compares against a stored row, so with no stored row
	// it cannot apply and the answer turns on the user alone. (Passing the page's own
	// id and content instead would be byte-identical, exempt, and false for everyone.)
	$trust_content    = $page->post_content;
	$prev_trust_user  = get_current_user_id();
	$trust_admins     = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
	$trust_admin_id   = (int) ( $trust_admins[0] ?? 0 );
	$check( 'an administrator exists to run the trusted arm as', $trust_admin_id > 0, 'user=' . $trust_admin_id );

	wp_set_current_user( $trust_admin_id );
	$check(
		'P2 trusted: an administrator may save a new page carrying our tags',
		false === GenerateBlocks_Dynamic_Tag_Security::save_is_restricted( $trust_content, 0, 'page' )
	);

	// Arm one of untrusted, via the filter GB ships for exactly this. Using the
	// documented seam rather than a seeded role keeps the arm deterministic and
	// independent of which capabilities a role happens to carry on this install.
	$trust_deny = static function () {
		return false;
	};
	add_filter( 'generateblocks_user_can_author_dynamic_data', $trust_deny, PHP_INT_MAX );
	$check(
		'P2 untrusted (predicate filtered false): the same save is refused',
		true === GenerateBlocks_Dynamic_Tag_Security::save_is_restricted( $trust_content, 0, 'page' )
	);
	remove_filter( 'generateblocks_user_can_author_dynamic_data', $trust_deny, PHP_INT_MAX );

	// Arm two, via a REAL role. The filter arm proves the wiring; GB's own DEFAULT is
	// what an actual contributor meets, and only a real user measures it. Note this arm
	// would pass vacuously if the filter above failed to unhook, which is why the trusted
	// arm runs first and separately.
	$trust_author = get_user_by( 'login', 'fixture-author' );
	$check( 'fixture-author exists for the real-role arm', $trust_author instanceof WP_User );

	if ( $trust_author instanceof WP_User ) {
		wp_set_current_user( (int) $trust_author->ID );

		// THE ROLE'S UNTRUSTEDNESS IS ASSERTED, NOT ASSUMED. GB's default predicate is
		// `unfiltered_html || manage_options`, and on single-site WP the Editor role holds
		// unfiltered_html — so "a non-admin fixture user" is NOT automatically untrusted, and
		// this arm would silently invert into a second trusted arm if the fixture's role ever
		// changed. Asserting the two capabilities makes the arm's premise a checked property
		// rather than a coincidence of how the blueprint happens to seed users.
		$check(
			'fixture-author is untrusted by GB\'s DEFAULT (holds neither capability)',
			! current_user_can( 'unfiltered_html' ) && ! current_user_can( 'manage_options' ),
			'unfiltered_html=' . var_export( current_user_can( 'unfiltered_html' ), true )
				. ' manage_options=' . var_export( current_user_can( 'manage_options' ), true )
		);
		$check(
			'P2 untrusted (real Author role, GB default): the same save is refused',
			true === GenerateBlocks_Dynamic_Tag_Security::save_is_restricted( $trust_content, 0, 'page' )
		);

		// P2b — THE ENTRY POINT, which save_is_restricted() cannot reach. That helper answers
		// `applies && ! user_can && ! exempt`; it does NOT tell you the rule is still
		// REGISTERED with the gate, that `enforced` is true, or that the gate is wired to any
		// path WordPress actually saves through. All three could break with every assertion
		// above still green. REST is the only drivable entry point here: the classic
		// wp_insert_post_data path answers a block by calling wp_die(), which would kill this
		// script mid-run, while rest_pre_insert_{post_type} returns a WP_Error that can be read.
		//
		// A POST THIS USER OWNS, NOT A PAGE. An Author cannot edit pages at all, so a page
		// scratch is refused with `rest_cannot_edit` before the save gate is ever consulted —
		// which the second assertion below caught on the first run, and which the first
		// assertion alone would have reported as a pass. The capability has to succeed for the
		// gate to be what refuses.
		$p2b_id = wp_insert_post(
			array(
				'post_type'    => 'post',
				'post_status'  => 'draft',
				'post_title'   => 'bws-verify save-gate scratch',
				'post_content' => '',
				'post_author'  => (int) $trust_author->ID,
			)
		);
		$p2b_id = is_wp_error( $p2b_id ) ? 0 : (int) $p2b_id;
		$check( 'P2b scratch post created, owned by the untrusted user', $p2b_id > 0 );

		if ( $p2b_id > 0 ) {
			$p2b_request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $p2b_id );
			$p2b_request->set_param( 'content', $trust_content );
			$p2b_response = rest_do_request( $p2b_request );
			$p2b_error    = $p2b_response->as_error();

			$check(
				'P2b entry point: a REST save carrying our tags is refused for this user',
				$p2b_error instanceof WP_Error,
				'status=' . $p2b_response->get_status()
					. ' code=' . ( $p2b_error instanceof WP_Error ? $p2b_error->get_error_code() : 'none' )
			);

			// The refusal must be the DYNAMIC-DATA rule's, not an unrelated REST failure —
			// a bad route, a capability check, or a validation error would all produce a
			// WP_Error and satisfy the assertion above while measuring nothing.
			$check(
				'P2b and the refusal is the dynamic-data rule, not an unrelated REST error',
				$p2b_error instanceof WP_Error && 'generateblocks_restricted_dynamic_content' === $p2b_error->get_error_code(),
				'code=' . ( $p2b_error instanceof WP_Error ? $p2b_error->get_error_code() : 'none' )
			);

			wp_delete_post( $p2b_id, true );
		}

		// P2c — THE SCOPE of what the picker's first note tells an author: a user without
		// `unfiltered_html` cannot save a change to a post that has `{{` ANYWHERE and a
		// block of any ENABLED type. P1 and P2 only drive our tag inside a GB block, which
		// is always enabled, so they cannot see that enabling a CORE type widens the gate to
		// a `{{` sitting in a block that is NOT enabled. GB's `applies` ties the two
		// conditions to the post, not to each other; this pins that reading (GB 2.5.0) so a
		// future GB that ties them together fails here by name instead of leaving the note
		// overstating. A FAILURE MEANS GB MOVED, or `bws_core_blocks_allow()` stopped
		// admitting core/paragraph: read both before the note's copy.
		//
		// The tag sits in a core/verse (outside every arm's enabled set below); core/paragraph is the enabled
		// type and carries no tag at all. Tags avoid quotes and backslashes so a stored copy
		// is byte-identical to what was written.
		// Each arm REPLACES the saved set through the filter (`bws_core_blocks_enabled()` hands the
		// saved list to it), so what the testbed's own settings enable cannot move a result.
		$gate_on     = static function () {
			return array( 'core/paragraph' );
		};
		$gate_off    = static function () {
			return array();
		};
		$gate_verse  = '<!-- wp:verse -->' . "\n" . '<pre>{{text key:x}}</pre>' . "\n" . '<!-- /wp:verse -->';
		$gate_para   = '<!-- wp:paragraph -->' . "\n" . '<p>no tag</p>' . "\n" . '<!-- /wp:paragraph -->';
		$gate_a      = $gate_verse . "\n\n" . $gate_para;
		$gate_edited = $gate_a . "\n\n" . $gate_para;
		$gate_rest   = static function ( $post_id, $content ) {
			$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
			$request->set_param( 'content', $content );
			return rest_do_request( $request )->as_error();
		};
		$gate_sec    = 'GenerateBlocks_Dynamic_Tag_Security';

		// A SUCCESSFUL REST save sets the global `$post` to the saved post while it builds the
		// response, and the scratch post is deleted after. P3 below reads its ambient post from
		// that global, so left alone it would render against a deleted, author-stamped post.
		$gate_prev_post = $GLOBALS['post'] ?? null;

		// Nothing enabled but GB's own blocks: (a) holds no enabled block, so it does not apply.
		add_filter( 'bws_dynamic_tags_core_blocks', $gate_off );
		bws_core_blocks_reset_memo(); // the enabled set is read once per request
		$check(
			'P2c control: `{{` in an unenabled core/verse beside an unenabled core/paragraph does not apply',
			false === $gate_sec::should_validate_content( $gate_a, false )
				&& false === $gate_sec::save_is_restricted( $gate_a, 0, 'post' )
		);
		remove_filter( 'bws_dynamic_tags_core_blocks', $gate_off );
		bws_core_blocks_reset_memo(); // the enabled set is read once per request

		add_filter( 'bws_dynamic_tags_core_blocks', $gate_on );
		bws_core_blocks_reset_memo(); // the enabled set is read once per request

		$check(
			'P2c applies: `{{` only in an unenabled core/verse, plus an enabled core/paragraph with no tag',
			true === $gate_sec::should_validate_content( $gate_a, false )
		);
		$check(
			'P2c (a) the new-post save is refused for the real Author role',
			true === $gate_sec::save_is_restricted( $gate_a, 0, 'post' )
		);
		$check(
			'P2c control: the same `{{` with NO enabled block in the post saves',
			false === $gate_sec::should_validate_content( $gate_verse, false )
				&& false === $gate_sec::save_is_restricted( $gate_verse, 0, 'post' )
		);
		$check(
			'P2c control: an enabled core/paragraph and no `{{` saves',
			false === $gate_sec::should_validate_content( $gate_para, false )
				&& false === $gate_sec::save_is_restricted( $gate_para, 0, 'post' )
		);

		wp_set_current_user( $trust_admin_id );
		$check(
			'P2c control: a trusted user saves (a)',
			false === $gate_sec::save_is_restricted( $gate_a, 0, 'post' )
		);

		// (c) A stored post already holding (a), written by the trusted user and owned by the
		// Author. The byte-identical exemption lives in GB's REST path, not in the
		// `save_is_restricted()` helper, so it is driven through REST as P2b does: a changed
		// save is refused by the dynamic-data rule, the same bytes with the status unchanged pass.
		$gate_stored_id = wp_insert_post(
			array(
				'post_type'    => 'post',
				'post_status'  => 'draft',
				'post_title'   => 'bws-verify save-gate scope scratch',
				'post_content' => $gate_a,
				'post_author'  => (int) $trust_author->ID,
			)
		);
		$gate_stored_id = is_wp_error( $gate_stored_id ) ? 0 : (int) $gate_stored_id;
		$check( 'P2c scratch post holding (a) created by the trusted user, owned by the Author', $gate_stored_id > 0 );

		wp_set_current_user( (int) $trust_author->ID );

		if ( $gate_stored_id > 0 ) {
			$gate_changed_error = $gate_rest( $gate_stored_id, $gate_edited );
			$check(
				'P2c (d) entry point: a REST save changing the stored post is refused by the dynamic-data rule',
				$gate_changed_error instanceof WP_Error && 'generateblocks_restricted_dynamic_content' === $gate_changed_error->get_error_code(),
				'code=' . ( $gate_changed_error instanceof WP_Error ? $gate_changed_error->get_error_code() : 'none' )
			);
			$gate_same_error = $gate_rest( $gate_stored_id, $gate_a );
			$check(
				'P2c (c) a byte-identical REST re-save of the stored post by the Author passes',
				! ( $gate_same_error instanceof WP_Error ),
				'code=' . ( $gate_same_error instanceof WP_Error ? $gate_same_error->get_error_code() : 'none' )
			);

			wp_delete_post( $gate_stored_id, true );
		}

		// Filter off again: the enabled paragraph is what makes (a) apply, so the refusal above
		// must not recur. This is the control that proves the pin measures the enabled set and
		// not a gate that refuses anything carrying `{{`.
		remove_filter( 'bws_dynamic_tags_core_blocks', $gate_on );
		bws_core_blocks_reset_memo(); // the enabled set is read once per request
		add_filter( 'bws_dynamic_tags_core_blocks', $gate_off );
		bws_core_blocks_reset_memo(); // the enabled set is read once per request
		$check(
			'P2c control: with core/paragraph no longer enabled, (a) saves again',
			false === $gate_sec::save_is_restricted( $gate_a, 0, 'post' )
		);
		remove_filter( 'bws_dynamic_tags_core_blocks', $gate_off );
		bws_core_blocks_reset_memo(); // the enabled set is read once per request

		$GLOBALS['post'] = $gate_prev_post;
		if ( $gate_prev_post instanceof WP_Post ) {
			setup_postdata( $gate_prev_post );
		}
	}

	wp_set_current_user( $prev_trust_user );

	// P3 — the AUTHORITATIVE layer. A tainted source frame suppresses every registered
	// dynamic tag in the descendant render tree, ours included, at the lowest
	// replacement layer (GenerateBlocks_Register_Dynamic_Tag::replace_tags itself).
	//
	// A SCRATCH POST rather than a fixture one, for two independent reasons. GB caches
	// the taint answer per post id for the request, so a fixture post already read
	// earlier in this script would answer from a stale false and the assert would
	// measure nothing. And a stamp left behind by a killed run would silently blank
	// that page's tags for every later snapshot capture — a fixture corruption that
	// diffs clean against itself forever.
	//
	// TWO scratch posts, not one reused. The clean-frame arm below has to run against a
	// post id whose taint answer was never read, because the per-request cache would
	// otherwise hand the stamped read the `false` the clean read just cached — and the
	// suppression assert would fail for a reason that has nothing to do with suppression.
	$taint_new = static function ( $title ) {
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => $title,
				'post_content' => '',
			)
		);

		return is_wp_error( $id ) ? 0 : (int) $id;
	};

	$taint_id  = $taint_new( 'bws-verify taint scratch' );
	$clean_id  = $taint_new( 'bws-verify clean scratch' );
	$check( 'P3 scratch posts created (one to stamp, one to leave clean)', $taint_id > 0 && $clean_id > 0 );

	if ( $taint_id > 0 && $clean_id > 0 ) {
		update_post_meta(
			$taint_id,
			GenerateBlocks_Dynamic_Tag_Security::UNTRUSTED_DYNAMIC_CONTENT_META_KEY,
			array( 'user_id' => 0, 'time' => time() )
		);

		$taint_tag    = '{{phone key:main_line}}';
		$taint_render = static function ( $post_id ) use ( $taint_tag, $instance ) {
			return trim(
				(string) GenerateBlocks_Dynamic_Tag_Security::render_with_content_source(
					$post_id,
					static function () use ( $taint_tag, $instance ) {
						return GenerateBlocks_Register_Dynamic_Tag::replace_tags( $taint_tag, [], $instance );
					}
				)
			);
		};

		$taint_free  = trim( (string) GenerateBlocks_Register_Dynamic_Tag::replace_tags( $taint_tag, [], $instance ) );
		$taint_clean = $taint_render( $clean_id );
		$taint_out   = $taint_render( $taint_id );

		// TWO controls, because the suppression assert is satisfiable two ways that have
		// nothing to do with the taint model. An empty render for an unrelated reason —
		// no ambient post, an unseeded field, a renamed key — satisfies it on its own;
		// so does a frame that suppresses unconditionally, which would make the pin read
		// as a working security boundary while measuring only that frames exist. The
		// first control rules out the former, the second the latter. Only the three
		// together say the STAMP is what suppressed.
		$check(
			'P3 control: the tag renders with no source frame at all',
			'' !== $taint_free,
			'out=' . var_export( $taint_free, true )
		);
		$check(
			'P3 control: the tag still renders inside an UNTAINTED source frame',
			'' !== $taint_clean,
			'out=' . var_export( $taint_clean, true )
		);
		$check(
			'P3 suppression: the same tag renders EMPTY inside a tainted source frame',
			'' === $taint_out,
			'out=' . var_export( $taint_out, true )
		);

		wp_delete_post( $taint_id, true );
		wp_delete_post( $clean_id, true );
	}

	// P3b — OUR render of another post's blocks declares that post as the source (#151).
	// {{content}} runs do_blocks() itself, which GB gives no frame, so without the
	// declaration the embedded post's taint is never read. Unlike P3 this pin measures OUR
	// code: GB's half is P3's. Fresh scratch posts again, for P3's per-request cache
	// reason, and no host frame, so the embedded post's own stamp is the only taint in play.
	//
	// The inner tag reads the embedded post's own title, so it renders on that post alone
	// and needs no seeded field. The clean control is what rules out an empty render for an
	// unrelated reason (a draft {{content}} refused to read, an unregistered block); the
	// marker around the tag is what rules out {{content}} itself having rendered nothing.
	// PUBLISHED, unlike P3's drafts: {{content}} does not read a draft (measured, the
	// control failed on one), and the posts are deleted a few lines below.
	$embed_new = static function ( $title ) {
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_content' => "<!-- wp:generateblocks/text {\"uniqueId\":\"bwsp3b01\",\"tagName\":\"div\",\"className\":\"\"} -->\n"
					. "<div class=\"gb-text\">P3B=[{{post_title}}]</div>\n<!-- /wp:generateblocks/text -->",
			)
		);

		return is_wp_error( $id ) ? 0 : (int) $id;
	};

	$embed_taint_id = $embed_new( 'bws-verify embed taint scratch' );
	$embed_clean_id = $embed_new( 'bws-verify embed clean scratch' );
	$check( 'P3b scratch posts created (one to stamp, one to leave clean)', $embed_taint_id > 0 && $embed_clean_id > 0 );

	if ( $embed_taint_id > 0 && $embed_clean_id > 0 ) {
		update_post_meta(
			$embed_taint_id,
			GenerateBlocks_Dynamic_Tag_Security::UNTRUSTED_DYNAMIC_CONTENT_META_KEY,
			array( 'user_id' => 0, 'time' => time() )
		);

		$embed_render = static function ( $post_id ) use ( $instance ) {
			return wp_strip_all_tags( (string) GenerateBlocks_Register_Dynamic_Tag::replace_tags( "{{content id:{$post_id}}}", [], $instance ) );
		};

		$embed_clean = $embed_render( $embed_clean_id );
		$embed_taint = $embed_render( $embed_taint_id );

		$check(
			'P3b control: {{content}} of an UNSTAMPED post renders that post\'s own tag',
			false !== strpos( $embed_clean, 'P3B=[bws-verify embed clean scratch]' ),
			'out=' . var_export( trim( $embed_clean ), true )
		);
		$check(
			'P3b non-vacuity: {{content}} of the STAMPED post still renders its markup',
			false !== strpos( $embed_taint, 'P3B=[' ),
			'out=' . var_export( trim( $embed_taint ), true )
		);
		$check(
			'P3b suppression: the stamped post\'s tag renders EMPTY inside {{content}}',
			false !== strpos( $embed_taint, 'P3B=[]' ),
			'out=' . var_export( trim( $embed_taint ), true )
		);

		// The other direction: a CLEAN embed under a TAINTED host still renders empty. This
		// is GB's behavior, not ours: the host frame blanks the {{content}} tag itself
		// before our render runs, so this arm passes with or without our declaration. It
		// pins the user-facing outcome only. Both taint answers are already cached
		// correctly by the two renders above, so reusing the ids measures nothing stale.
		$embed_hosted = wp_strip_all_tags(
			(string) GenerateBlocks_Dynamic_Tag_Security::render_with_content_source(
				$embed_taint_id,
				static fn() => $embed_render( $embed_clean_id )
			)
		);
		$check(
			'P3b host: a clean post\'s tag renders EMPTY when {{content}} runs under a tainted host',
			'' === trim( $embed_hosted ) || false !== strpos( $embed_hosted, 'P3B=[]' ),
			'out=' . var_export( trim( $embed_hosted ), true )
		);

		wp_delete_post( $embed_taint_id, true );
		wp_delete_post( $embed_clean_id, true );
	}
}

/* ---------------------------------------------------------------------------
 * THE NESTED REPEATER's rows, read off the real store (blueprint v26, §F23).
 *
 * §F23's page proves the nested VALUES arrive; this reads the rows themselves. The pure
 * harness pins the same shape against a synthetic reader; what it cannot reach is the
 * custom-fields plugin's own nested read, which is the half that decides whether a row's
 * inner repeater arrives as an array of rows at all.
 * ------------------------------------------------------------------------ */
$roster_page = get_page_by_path( 'matrix-repeaters' );
$check( 'page matrix-repeaters exists', $roster_page instanceof WP_Post );

// v31: the table presentation page carries tags only, no data of its own, so a seed that ran
// before matrix-post-meta existed leaves the pinned-id error block in its place.
$table_page = get_page_by_path( 'matrix-table' );
$check( 'page matrix-table exists with its {{table}} rows (not the missing-source error block)', $table_page instanceof WP_Post && false !== strpos( $table_page->post_content, '{{table ' ) && false === strpos( $table_page->post_content, 'FIXTURE ERROR' ) );

// v43: the datetime page reads matrix-post-meta's fields by id and seeds none, so the same missing-source error block stands in for it.
$datetime_page = get_page_by_path( 'matrix-datetime' );
$check( 'page matrix-datetime exists with its {{datetime}} rows (not the missing-source error block)', $datetime_page instanceof WP_Post && false !== strpos( $datetime_page->post_content, '{{datetime ' ) && false === strpos( $datetime_page->post_content, 'FIXTURE ERROR' ) );

if ( $roster_page instanceof WP_Post && function_exists( 'bws_run_step' ) ) {
	$outer_rows = bws_run_step(
		array( 'type' => 'rows', 'field' => 'duty_roster' ),
		array( 'kind' => 'post', 'id' => $roster_page->ID )
	);
	$check( 'duty_roster seeded: two outer rows', 2 === count( $outer_rows ), 'rows=' . count( $outer_rows ) );

	$inner_rows = $outer_rows ? bws_run_step( array( 'type' => 'rows', 'field' => 'shifts' ), $outer_rows[0] ) : array();
	$check( 'nested shifts read off the first outer row: two inner rows', 2 === count( $inner_rows ), 'rows=' . count( $inner_rows ) );

	$first_inner = $inner_rows[0] ?? array();
	// The definitions the row carries (FW-204), off the real field plugin: the half the
	// pure harness stubs. §F23.7 and §F23.8 are the visible reads that ride on them.
	$shift_fields = $first_inner['fields'] ?? array();
	$check(
		'nested row carries its sub-field definitions: shift_date d/m/Y, shift_team a Taxonomy field',
		'd/m/Y' === ( $shift_fields['shift_date']['return_format'] ?? '' ) && 'taxonomy' === ( $shift_fields['shift_team']['type'] ?? '' ),
		'fields=' . implode( ',', array_keys( $shift_fields ) )
	);
	// The flexible-content half (FW-204): each row's definitions are its own layout's.
	$log_rows = bws_run_step(
		array( 'type' => 'rows', 'field' => 'duty_log' ),
		array( 'kind' => 'post', 'id' => $roster_page->ID )
	);
	$log_formats = array_map( function ( $row ) { return $row['fields']['log_date']['return_format'] ?? ''; }, $log_rows );
	$check(
		'flexible-content rows carry their own layout\'s definitions: log_date d/m/Y, then Y.m.d',
		array( 'd/m/Y', 'Y.m.d' ) === $log_formats,
		'formats=' . implode( ',', $log_formats )
	);
	// Without a stored team, F23.8's EMPTY would pass on unseeded data.
	$support = get_term_by( 'slug', 'support', 'department' );
	$check(
		'nested shift_team is seeded with the Support department',
		$support && (int) $support->term_id === (int) ( $first_inner['row']['shift_team'] ?? 0 ),
		'shift_team=' . var_export( $first_inner['row']['shift_team'] ?? null, true )
	);
	// The OUTER row's definitions, which the nested row's were taken from.
	$first_outer = $outer_rows[0] ?? array();
	$check(
		'outer row carries its sub-field definitions: shifts is a repeater',
		'repeater' === ( $first_outer['fields']['shifts']['type'] ?? '' ),
		'fields=' . implode( ',', array_keys( $first_outer['fields'] ?? array() ) )
	);

	// FW-207 (v67): a dot path walked through the REAL definitions, the half the pure harness
	// stubs. §LR7 and §LR8 are the visible loops that ride on it.
	if ( function_exists( 'bws_acf_source_field_object' ) && function_exists( 'bws_pipeline_walk_definition' ) ) {
		$page_source = array( 'kind' => 'post', 'id' => $roster_page->ID );
		$walked      = array(
			'duty_roster.1.shifts'    => bws_pipeline_walk_definition( bws_acf_source_field_object( $page_source, 'duty_roster' ), array( '1', 'shifts' ) ),
			'duty_cover.cover_shifts' => bws_pipeline_walk_definition( bws_acf_source_field_object( $page_source, 'duty_cover' ), array( 'cover_shifts' ) ),
		);
		foreach ( $walked as $path => $definition ) {
			$sub = array_column( (array) ( $definition['sub_fields'] ?? array() ), 'return_format', 'name' );
			$check(
				"dot path {$path} walks to a repeater whose date sub-field returns d/m/Y",
				'repeater' === ( $definition['type'] ?? '' ) && in_array( 'd/m/Y', $sub, true ),
				'type=' . var_export( $definition['type'] ?? null, true )
			);
		}
		$check(
			'a 0 index names nothing, whatever the definition (GB Pro loops the outer repeater for it)',
			null === bws_pipeline_walk_definition( bws_acf_source_field_object( $page_source, 'duty_roster' ), array( '0', 'shifts' ) )
		);
		$cover = get_field( 'duty_cover', $roster_page->ID );
		$check(
			'duty_cover seeded: two cover_shifts rows, each with the Support department',
			is_array( $cover['cover_shifts'] ?? null ) && 2 === count( $cover['cover_shifts'] ) && $support && (int) $support->term_id === (int) $cover['cover_shifts'][0]['cover_team'],
			'rows=' . count( (array) ( $cover['cover_shifts'] ?? array() ) )
		);
	}
}

/* ---------------------------------------------------------------------------
 * A DECLARED KIND reaches the guards (core-block kinds, FW-156).
 *
 * `core/image` is deliberately in no built-in map, so the control arm shows an unguarded
 * {{content}} keeping its block markup. A `bws_dynamic_tags_core_blocks` callback then declares
 * `core/image => inline` (and, in a second arm, `link`) and the SAME render goes through the
 * guard; removing the callback puts it back. Each arm calls the tag seam directly with a block
 * array naming the host: what is asserted is the kind lookup reaching the guards, and the
 * allowlist in front of it is GB's and the matrix's (a block outside the enabled set at `init`
 * carries no loop context, so GB would print its tags literally before any guard ran).
 * `bws_core_blocks_reset_memo()` forgets the once-per-request read between arms.
 * ------------------------------------------------------------------------ */
$dk_page = get_page_by_path( 'matrix-core-blocks' );
$dk_tag  = $dk_page ? '{{content src:post,' . $dk_page->ID . '|use:key|key:bws_block_plain}}' : '';
$dk_run  = static function () use ( $dk_tag ) {
	$dk_instance          = new stdClass();
	$dk_instance->context = array();
	$dk_block             = array( 'blockName' => 'core/image', 'innerHTML' => '' );
	return trim( (string) GenerateBlocks_Register_Dynamic_Tag::replace_tags( $dk_tag, $dk_block, $dk_instance ) );
};
$dk_declare = static function ( $kind ) {
	return static function ( $set ) use ( $kind ) {
		$set = is_array( $set ) ? $set : array();
		$set['core/image'] = $kind;
		return $set;
	};
};
$check( 'declared kind: the matrix-core-blocks page exists', $dk_page instanceof WP_Post );
if ( $dk_page && function_exists( 'bws_core_blocks_reset_memo' ) ) {
	bws_core_blocks_reset_memo();
	$dk_before = $dk_run();
	$check( 'declared kind control: undeclared core/image keeps the block markup', false !== strpos( $dk_before, '<p>' ), 'out=' . var_export( $dk_before, true ) );

	$dk_inline = $dk_declare( 'inline' );
	add_filter( 'bws_dynamic_tags_core_blocks', $dk_inline );
	bws_core_blocks_reset_memo();
	$dk_out = $dk_run();
	$check( 'declared kind: core/image => inline strips {{content}} to inline', 'Plain line one. Plain line two.' === $dk_out, 'out=' . var_export( $dk_out, true ) );
	remove_filter( 'bws_dynamic_tags_core_blocks', $dk_inline );

	$dk_link = $dk_declare( 'link' );
	add_filter( 'bws_dynamic_tags_core_blocks', $dk_link );
	bws_core_blocks_reset_memo();
	$dk_out = $dk_run();
	$check( 'declared kind: core/image => link refuses {{content}}', '' === $dk_out, 'out=' . var_export( $dk_out, true ) );
	remove_filter( 'bws_dynamic_tags_core_blocks', $dk_link );

	bws_core_blocks_reset_memo();
	$dk_after = $dk_run();
	$check( 'declared kind: with the callback removed the guard no longer applies', $dk_after === $dk_before, 'out=' . var_export( $dk_after, true ) );
	bws_core_blocks_reset_memo();
}

/* ---------------------------------------------------------------------------
 * {{image}}'s STATED FALLBACK on an empty read that reaches no core (GH #139, fold matrix
 * §F11b.3c-f).
 *
 * Here and not in the matrix alone because a fallback is a Media Library id assigned at seed
 * time: F11b.3's standing exception keeps every such row off the visible pages, so no page
 * snapshot can see this axis move. The id is looked up, never written down.
 *
 * THE REFERENCE IS THE POST CORE'S OWN EMIT (a keyed miss on this page), so each shape below is
 * asserted to land on the SAME picture the arm that always worked produces, not on a URL this
 * file derives itself.
 * ------------------------------------------------------------------------ */
$fb_render = static function ( $tag, $preview = false ) {
	$fb_instance          = new stdClass();
	$fb_instance->context = $preview ? array( 'bwsEditorPreview' => true ) : array();
	return (string) GenerateBlocks_Register_Dynamic_Tag::replace_tags( $tag, array(), $fb_instance );
};
$fb_ref = $photo_id ? $fb_render( '{{image key:feature_image_missing|fallback:' . $photo_id . '|as:url}}' ) : '';
$check( 'F11b.3 reference: a keyed miss on the post route renders the fallback URL', '' !== $fb_ref, 'photo=' . $photo_id . ' ref=' . var_export( $fb_ref, true ) );

if ( '' !== $fb_ref ) {
	$check(
		'F11b.3d assumes NO site logo is set',
		! get_theme_mod( 'custom_logo' ),
		'custom_logo=' . var_export( get_theme_mod( 'custom_logo' ), true ) . '. A logo makes F11b.3d render it, not the fallback.'
	);
	$fb_site = $fb_render( '{{image as:url|src:site|use:featured|fallback:' . $photo_id . '}}' );
	$check( 'F11b.3d a logo-less src:site renders the stated fallback', $fb_ref === $fb_site, 'out=' . var_export( $fb_site, true ) );

	$fb_badkey = $fb_render( '{{image key:bad key|fallback:' . $photo_id . '|as:url}}' );
	$check( 'F11b.3e an invalid meta key renders the stated fallback', $fb_ref === $fb_badkey, 'out=' . var_export( $fb_badkey, true ) );

	$fb_option = $fb_render( '{{image as:url|src:site|use:key|key:bws_not_allowlisted_probe|fallback:' . $photo_id . '}}' );
	$check( 'F11b.3f a site option the allowlist refuses renders the stated fallback', $fb_ref === $fb_option, 'out=' . var_export( $fb_option, true ) );

	// The empty term fan needs an ambient post with NO department terms; this page carries
	// some. The swap is restored before the next section.
	if ( $roster_page instanceof WP_Post ) {
		$check(
			'F11b.3c assumes matrix-repeaters carries no department terms',
			! has_term( '', 'department', $roster_page ),
			'terms=' . wp_json_encode( wp_get_post_terms( $roster_page->ID, 'department', array( 'fields' => 'slugs' ) ) )
		);
		$fb_prev_post    = $GLOBALS['post'] ?? null;
		$GLOBALS['post'] = $roster_page;
		setup_postdata( $roster_page );

		$fb_term_tag = '{{image srcTermIn:department|key:term_image|fallback:' . $photo_id . '|as:url}}';
		$fb_term     = $fb_render( $fb_term_tag );
		$check( 'F11b.3c an empty term fan renders the stated fallback', $fb_ref === $fb_term, 'out=' . var_export( $fb_term, true ) );

		// Editor arm: as:url has no preview label (see bws_base_image_callback()), so the
		// fallback stands in rather than leaving the src empty.
		$fb_term_preview = $fb_render( $fb_term_tag, true );
		$check( 'F11b.3c in the editor, as:url falls through to the fallback (its label is empty)', $fb_ref === $fb_term_preview, 'out=' . var_export( $fb_term_preview, true ) );

		// ...while a text mode keeps its label: the author sees the configuration.
		$fb_term_label = $fb_render( '{{image srcTermIn:department|key:term_image|fallback:' . $photo_id . '|as:alt}}', true );
		$check( 'F11b.3c in the editor, as:alt shows the preview label, not the fallback', 0 === strpos( $fb_term_label, '[' ), 'out=' . var_export( $fb_term_label, true ) );

		$GLOBALS['post'] = $fb_prev_post;
		if ( $fb_prev_post instanceof WP_Post ) {
			setup_postdata( $fb_prev_post );
		}
	}
}

/* ---------------------------------------------------------------------------
 * P4 — GB's REST user-meta restriction reaches our author image read (#143).
 *
 * Part of the GB trust-model section above, and AT THE FOOT OF THE IN-PROCESS CHECKS FOR ONE
 * REASON: GB's restriction keys on the REST_REQUEST constant, and a constant cannot be
 * undefined, so every check after this one would run as a REST request. The snapshot section
 * below only curls, which a constant in this process cannot reach.
 *
 * The rule (GenerateBlocks_Meta_Handler::should_restrict_user_meta_access()): in a REST request,
 * a user without manage_options or list_users reads ANOTHER user's meta only for a key on GB's
 * safe list. Our read inherits that only while it goes through GB's Meta_Handler, so this pins
 * the route: the core called directly, the stored id and the three viewers fixed.
 * ------------------------------------------------------------------------ */
$p4_author = get_user_by( 'login', 'fixture-author' );
$p4_other  = get_user_by( 'login', 'fixture-other-author' );
$p4_admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
$p4_admin  = (int) ( $p4_admins[0] ?? 0 );
$p4_ready  = $p4_author instanceof WP_User && $p4_other instanceof WP_User && $p4_admin > 0
	&& function_exists( 'bws_user_custom_image_core' )
	&& method_exists( 'GenerateBlocks_Meta_Handler', 'should_restrict_user_meta_access' );
$check( 'P4 preconditions: fixture-author, fixture-other-author, an administrator, and GB\'s REST user-meta gate', $p4_ready );

if ( $p4_ready ) {
	$p4_safe = method_exists( 'GenerateBlocks_Dynamic_Tag_Security', 'get_safe_user_meta_keys' )
		? (array) GenerateBlocks_Dynamic_Tag_Security::get_safe_user_meta_keys()
		: array();
	// Non-vacuity: a key on GB's safe list is readable by anyone, and the untrusted arm would
	// pass for a reason that has nothing to do with the route.
	$check( 'P4 author_photo_id is NOT on GB\'s safe user-meta list', ! in_array( 'author_photo_id', $p4_safe, true ) );

	if ( ! defined( 'REST_REQUEST' ) ) {
		define( 'REST_REQUEST', true );
	}
	$p4_expected = (string) get_user_meta( $p4_author->ID, 'author_photo_id', true );
	$p4_read     = static function ( $viewer ) use ( $p4_author ) {
		wp_set_current_user( $viewer );
		return (string) bws_user_custom_image_core( $p4_author->ID, array( 'key' => 'author_photo_id', 'as' => 'id' ), null );
	};
	$p4_prev   = get_current_user_id();
	$p4_as_adm = $p4_read( $p4_admin );
	$p4_as_own = $p4_read( (int) $p4_author->ID );
	$p4_as_oth = $p4_read( (int) $p4_other->ID );
	wp_set_current_user( $p4_prev );

	$check( 'P4 control: an administrator reads the author\'s image id in a REST request', '' !== $p4_expected && $p4_expected === $p4_as_adm, 'expected=' . $p4_expected . ' out=' . var_export( $p4_as_adm, true ) );
	$check( 'P4 control: the author reads their OWN image id in a REST request', $p4_expected === $p4_as_own, 'out=' . var_export( $p4_as_own, true ) );
	$check( 'P4 gate: another Author-role user reads NOTHING in a REST request', '' === $p4_as_oth, 'out=' . var_export( $p4_as_oth, true ) );
}

// ---------------------------------------------------------------------------
// SELF-EXCERPT RE-ENTRY (#180) — opening an Element that holds `{{content use:excerpt}}`.
// ---------------------------------------------------------------------------
// A REST edit read computes `content.rendered`, and an excerpt read on a post with NO manual
// excerpt makes WordPress generate one by rendering that post's own blocks (wp_trim_excerpt ->
// excerpt_remove_blocks -> render_block), which holds the same tag, which reads the excerpt
// again. Nothing on that path touches ContentProcessor's stack, so before the guard it ran
// until PHP died and the editor showed the critical-error page.
//
// WHAT IS COUNTED, NOT MEMORY. Measured: the loop costs about 0.15 MB per level on top of a CLI
// baseline already near 235 MB, so a memory limit is a poor instrument here (it also died at
// 768M). `get_the_excerpt` entries at priority 1 run BEFORE wp_trim_excerpt, so each level of
// the loop is exactly one count; the counter throws past 25 so a regression FAILS by name
// instead of exhausting memory and taking the whole run with it.
//
// Element 'bws-fixture-context-header' carries C-C2.7 (`use:excerpt|fallback`) and has no
// manual excerpt, which is the whole trigger.
if ( ! post_type_exists( 'gp_elements' ) ) {
	echo "\n[SKIP] self-excerpt re-entry — gp_elements not registered (GP Premium inactive)\n";
} else {
	$ex_element = get_page_by_path( 'bws-fixture-context-header', OBJECT, 'gp_elements' );
	$check( 'the context-header Element exists to read', $ex_element instanceof WP_Post );

	if ( $ex_element instanceof WP_Post ) {
		$ex_calls = 0;
		$ex_count = static function ( $excerpt ) use ( &$ex_calls ) {
			if ( ++$ex_calls > 25 ) {
				throw new RuntimeException( 'get_the_excerpt re-entered more than 25 times' );
			}
			return $excerpt;
		};
		$ex_prev_user = get_current_user_id();
		$ex_admins    = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
		wp_set_current_user( (int) ( $ex_admins[0] ?? 0 ) );

		add_filter( 'get_the_excerpt', $ex_count, 1 );
		$ex_status = 0;
		$ex_thrown = '';
		try {
			$ex_request = new WP_REST_Request( 'GET', '/wp/v2/gp_elements/' . $ex_element->ID );
			$ex_request->set_param( 'context', 'edit' );
			$ex_status = rest_do_request( $ex_request )->get_status();
		} catch ( Throwable $ex_e ) {
			$ex_thrown = $ex_e->getMessage();
		}
		remove_filter( 'get_the_excerpt', $ex_count, 1 );
		wp_set_current_user( $ex_prev_user );

		$check(
			'a REST edit read of an Element holding {{content use:excerpt}} returns, without the excerpt read re-entering past the counter\'s limit',
			'' === $ex_thrown && 200 === $ex_status,
			'status=' . $ex_status . ' excerpt_reads=' . $ex_calls . ( '' !== $ex_thrown ? ' thrown=' . $ex_thrown : '' )
		);

		// A BLOCKED READ IS AN EMPTY READ: it prints the stated fallback, and nothing without
		// one. The refusal is forced by holding the AMBIENT post's
		// own key on the stack, which is the state the nested read of a generated excerpt is in.
		// The ambient post is read back with get_the_ID(), not assumed: the REST read above
		// leaves the Element as the current post, so the page this file was run against is not it.
		// The control reads the same tag under an unrelated key, so the empty answers below
		// cannot be an excerpt that was empty anyway.
		$ex_cp   = '\\BWS\\DynamicTags\\Content\\ContentProcessor';
		$ex_read = static fn( $tag ) => $ex_cp::guard(
			'excerpt:' . get_the_ID(),
			static fn() => GenerateBlocks_Register_Dynamic_Tag::replace_tags( $tag, array(), $instance )
		);
		$ex_free = $ex_cp::guard(
			'excerpt:0',
			static fn() => GenerateBlocks_Register_Dynamic_Tag::replace_tags( '{{content use:excerpt|fallback:Blocked fallback}}', array(), $instance )
		);
		$ex_bare = $ex_read( '{{content use:excerpt}}' );
		$check( 'control: the same excerpt read under an unrelated key prints an excerpt, not the fallback', '' !== trim( (string) $ex_free ) && false === strpos( (string) $ex_free, 'Blocked fallback' ), 'out=' . var_export( substr( (string) $ex_free, 0, 120 ), true ) );
		$check( 'a refused bare {{content use:excerpt}} prints nothing', '' === trim( (string) $ex_bare ), 'out=' . var_export( substr( (string) $ex_bare, 0, 120 ), true ) );
		$ex_fallback = $ex_read( '{{content use:excerpt|fallback:Blocked fallback}}' );
		$check( 'a refused {{content use:excerpt}} with a fallback prints the fallback', '<p>Blocked fallback</p>' === trim( (string) $ex_fallback ), 'out=' . var_export( substr( (string) $ex_fallback, 0, 120 ), true ) );
	}
}

/* ---------------------------------------------------------------------------
 * POST-CONTEXT GLOBALS. bws_with_post_context() restores BWS_SETUP_POSTDATA_GLOBALS, and the
 * installed WordPress's WP_Query::setup_postdata() must write exactly those names. The pure
 * harness stubs setup_postdata() from the same list, so a global a WordPress release adds leaks
 * with every harness green and no snapshot page guaranteed to show it; reading the installed
 * method is the only place the list meets the real WordPress. What counts as a written global,
 * and what a clean run does not see, is in lib-postdata-globals.php.
 *
 * RUNS ON EVERY VERIFICATION, so a WordPress update nobody noticed (an automatic one) fails
 * here by name instead of at the next dependency bump.
 * ------------------------------------------------------------------------ */
require_once __DIR__ . '/lib-postdata-globals.php';

echo "\n--- post-context globals ---\n";

if ( ! defined( 'BWS_SETUP_POSTDATA_GLOBALS' ) ) {
	$check( 'BWS_SETUP_POSTDATA_GLOBALS is defined', false, 'content-helpers.php did not load' );
} else {
	$pd_method  = new ReflectionMethod( 'WP_Query', 'setup_postdata' );
	$pd_start   = $pd_method->getStartLine();
	$pd_source  = implode( '', array_slice( file( $pd_method->getFileName() ), $pd_start - 1, $pd_method->getEndLine() - $pd_start + 1 ) );
	$pd_written = bws_postdata_written_globals( $pd_source );
	$pd_diff    = bws_postdata_globals_diff( BWS_SETUP_POSTDATA_GLOBALS, $pd_written );

	// AN EMPTY READ MUST NOT PASS: a WordPress that moved the writes out of the method body
	// would report every restored name as stale, but only this check says why.
	$check( 'WP_Query::setup_postdata() source yields a global list', (bool) $pd_written, sprintf( '%d name(s) from %s:%d (%s)', count( $pd_written ), basename( $pd_method->getFileName() ), $pd_start, implode( ', ', $pd_written ) ) );
	$check( 'bws_with_post_context() restores every global setup_postdata() writes', ! $pd_diff['unrestored'], 'not restored: ' . implode( ', ', $pd_diff['unrestored'] ) );
	$check( 'bws_with_post_context() restores no global setup_postdata() has dropped', ! $pd_diff['stale'], 'stale: ' . implode( ', ', $pd_diff['stale'] ) );
}

/* ---------------------------------------------------------------------------
 * PAGE SNAPSHOTS + the dependency-version record.
 *
 * RUNS ON EVERY VERIFICATION, not only when something looks suspicious. A baseline
 * consulted occasionally is a baseline nobody trusts: the diff it eventually reports spans
 * every change since the last time anyone looked, which is precisely the state in which a
 * real regression is indistinguishable from accumulated drift.
 *
 * THE TWO REPORTS ARE SEPARATE ON PURPOSE, and the separation is the whole design. A
 * snapshot diff on its own cannot say WHY output moved. Printing the dependency-version
 * comparison beside it — and printing it FIRST — reframes an unexplained diff from "we broke
 * it" to "something changed under us", which is a different question with a different next
 * step. A version change is therefore a WARNING and never a failure: only a human can judge
 * whether moved output is acceptable, and the diff below is what tells them what moved. A
 * REQUIRED dependency that is not usable is the other case and FAILS the run instead of
 * skipping it -- `env-versions.php` declares which entries those are and owns the rule.
 *
 * The checks live here rather than in the pure harnesses because none of those can reach
 * this: a served page is the only place `$block` is real, a term or user query loop exists
 * at all, and the_content filters run. (An earlier version of this paragraph said the
 * replacement FILTER was the unreachable part. It is not — the pin above measures it firing
 * through both paths. `tools/test/page-snapshots.php`'s own header has the rest.)
 */
$snapshot_lib = dirname( dirname( __DIR__ ) ) . '/test/page-snapshots.php';

if ( ! is_readable( $snapshot_lib ) ) {
	// `tools/` is .distignore'd, so a released build has no such file. Never reached in a
	// dev checkout, which is the only place verify.php runs at all.
	printf( "\n[SKIP] page snapshots — %s not readable (released build?)\n", $snapshot_lib );
} else {
	require_once $snapshot_lib;

	echo "\n--- environment the baseline was captured under ---\n";

	$env = bws_page_snapshot_env_drift();

	printf( "recorded %s (%d dependencies)\n", $env['captured'], $env['checked'] );

	foreach ( $env['missing'] as $missing ) {
		if ( ! $missing['required'] ) {
			printf(
				"[WARN] %s: %s — every snapshot below was captured with it running.\n",
				$missing['label'],
				$missing['reason']
			);
			continue;
		}

		// FAILS, AND DOES NOT SKIP — worth saying because the pages below will not back it
		// up today. Measured 2026-08-24: with the query extension deactivated, all nine
		// snapshots still matched and this was the only failure. That is the argument FOR
		// the check rather than against it. The baseline was captured with the plugin
		// running, today's agreement is a coincidence nobody measured forward, and the first
		// page that does depend on it would arrive with nothing left to notice. The
		// fail-vs-warn split itself is env-versions.php's rule; this is where it is enforced.
		$check(
			sprintf( 'required dependency present: %s', $missing['label'] ),
			false,
			sprintf(
				'%s. Install and activate it, then re-run. Do NOT re-capture the baseline to make this quiet.',
				$missing['reason']
			)
		);
	}

	foreach ( $env['drift'] as $drift ) {
		printf( "[WARN] %s\n", $drift );
	}

	// THE ACTIVE SET, SECOND AND SEPARATE. It answers a different question from the version
	// lines above — what ELSE was in the room — and it is printed on its own rather than
	// folded into them, so an operator reading "ACTIVE since capture" is not left wondering
	// which dependency moved. It never fails the run: env-versions.php owns that rule.
	foreach ( $env['active_drift'] as $active_line ) {
		printf( "[WARN] %s\n", $active_line );
	}

	if ( ! $env['checked'] ) {
		// UNREADABLE RECORD, NOT A CLEAN ONE. Zero comparisons made and zero
		// disagreements found are the same value, and printing "[ok]" for the second
		// would report the strongest possible result for the weakest possible reason.
		$check( 'dependency-version record is readable and non-empty', false, 'env-versions.php checked 0 dependencies' );
	} elseif ( ! $env['drift'] && ! $env['missing'] && ! $env['active_drift'] ) {
		echo "[ok] every recorded dependency version matches what is installed, and the active plugin set is unchanged.\n";
	} elseif ( $env['drift'] || $env['active_drift'] || count( $env['missing'] ) > $env['blocking'] ) {
		// ATTRIBUTION ADVICE ONLY WHERE RE-CAPTURING IS ACTUALLY THE ANSWER. A blocking
		// absence is excluded deliberately: the failure above tells the operator to install
		// the dependency, and printing "re-capture the baseline" beside it would offer the
		// one action that makes a missing dependency permanently invisible.
		echo "      A page diff below is therefore ATTRIBUTABLE: re-read it as \"something under\n"
			. "      us moved\" before reading it as a regression. If the new output is correct,\n"
			. "      re-capture the baseline and re-record env-versions.php IN THE SAME COMMIT.\n"
			. "      A line with no page diff under it needs nothing done: say so in the commit\n"
			. "      rather than re-capturing to tidy it.\n";
	}

	echo "\n--- page snapshots ---\n";

	$snap_base  = rtrim( home_url(), '/' );
	$snap_pages = bws_page_snapshot_pages();

	// AN EMPTY PAGE SET PASSES EVERY ASSERTION BELOW, on zero pages, silently and forever.
	// The set is DERIVED from the manifest (the `content_builder` key), so a blueprint
	// rename empties it without touching a line of this file — and the report would go on
	// printing a clean run. The CLI carries the same guard for the same reason.
	$check( 'page-snapshot set is non-empty', (bool) $snap_pages, count( $snap_pages ) . ' page(s) derived from the manifest' );

	// THE DERIVED PERMALINK IS CHECKED AGAINST WORDPRESS'S OWN, because a stale derivation
	// fails SILENTLY in the worst possible direction: it captures 404 pages, which normalize
	// perfectly well and diff clean against each other forever. This is the only place the
	// rule can be checked at all — the capture path is deliberately WordPress-free.
	foreach ( bws_page_snapshot_assert_permalinks( $snap_pages, $snap_base ) as $bad_url ) {
		$check( 'page-snapshot URL derivation', false, $bad_url );
	}

	$snap = bws_page_snapshot_compare_all(
		array(
			'base_url' => $snap_base,
			'pages'    => $snap_pages,
		)
	);

	foreach ( $snap['pages'] as $snap_key => $snap_row ) {
		if ( 'same' === $snap_row['status'] ) {
			$check( "snapshot {$snap_key} ({$snap_row['path']})", true );
			continue;
		}

		$snap_detail = 'differs' === $snap_row['status']
			? count( $snap_row['diffs'] ) . ' line(s) differ'
			: $snap_row['detail'];

		$check( "snapshot {$snap_key} ({$snap_row['path']})", false, $snap_detail );

		foreach ( $snap_row['diffs'] as $snap_d ) {
			if ( null === $snap_d['baseline'] ) {
				continue;
			}

			printf( "         L%-6d - %s\n", $snap_d['line'], substr( $snap_d['baseline'], 0, 150 ) );
			printf( "         %-7s + %s\n", '', substr( $snap_d['current'], 0, 150 ) );
		}
	}
}

echo $fail ? "\nVERIFY FAILED ({$fail})\n" : "\nVERIFY PASSED\n";
exit( $fail ? 1 : 0 );
