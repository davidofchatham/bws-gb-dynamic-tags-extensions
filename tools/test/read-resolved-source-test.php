<?php
/**
 * Standalone unit harness for the L2 READ SEAM — bws_read_resolved_source_value()
 * (the kind dispatch, returning what the store holds) and bws_read_resolved_source()
 * (the string coercion over it), plus the array-preserving read the post arm makes,
 * bws_read_field_preserving_arrays(). All in includes/helpers/field-helpers.php.
 *
 * THE REAL FILE IS LOADED, NOT COPIED — same posture as loop-item-classify-test.php:
 * field-helpers.php defines functions only, so it loads inert with ABSPATH defined.
 *
 * WHAT IS STUBBED, AND THE ONE THAT MATTERS. get_post_meta / get_term_meta /
 * get_user_meta are stubbed against a fixed store below. GenerateBlocks_Meta_Handler
 * is stubbed too, and it is stubbed to REPRODUCE THE QUIRK the two-pass read exists
 * for: a filter-populated scalar answers the fallback ('') when the caller asks
 * array-preserving. Without that behavior in the stub, §R3.2 would pass against a
 * single-pass read and pin nothing.
 *
 * WHAT THIS HARNESS CANNOT SEE. Whether GB's real Meta_Handler still behaves that
 * way — that is measured on the testbed against a real ACF image field, and the
 * stub is a model of a measurement, not the measurement. It sees no rendered tag
 * either; a moved render is fold-test-matrix.md's.
 *
 * SCOPE:
 *   §R1  the string seam, one row per kind — the pre-split behavior, unchanged
 *   §R2  the raw seam beside it — where the two ANSWER DIFFERENTLY, and where they do not
 *   §R3  bws_read_field_preserving_arrays() — each pass, and the family of miss it covers
 *   §R4  the post/0 guard, on both halves
 *   §R5  bws_meta_handler_read_preserving_arrays() — the id-based twin of §R3 — and the
 *        three readers on it: the term image getter, the `refs` step's term arm, and the
 *        seam's user arm crossing GB's handler
 *
 * Run:  php tools/test/read-resolved-source-test.php   (exit 0 = pass, 1 = fail)
 *
 * @package BWS_Dynamic_Tags
 */

error_reporting( E_ALL & ~E_DEPRECATED );

define( 'ABSPATH', __DIR__ );

// ── The stub store ────────────────────────────────────────────────────────────
// `gallery` is the ACF Image Array format — the value no string-typed seam can carry.
// `logo` is the URL format, and it is FILTER-POPULATED, which is the half of the
// quirk a single array-preserving read would drop.
// `partner` is a single ACF Post Object field returning Post ID: a filter-populated
// scalar the `refs` step must carry. `secret` stands in for a GB-disallowed key.
const STUB_META = array(
	'gallery' => array( 'ID' => 44, 'url' => 'https://example.test/logo.png' ),
	'logo'    => 'https://example.test/logo.png',
	'name'    => 'Ada Lovelace',
	'zero'    => '0',
	'partner' => '1777',
	'secret'  => 'never read',
);
const STUB_FILTER_POPULATED = array( 'logo', 'partner' );

$GLOBALS['meta_handler_calls'] = array();

if ( ! class_exists( 'GenerateBlocks_Dynamic_Tag_Security' ) ) {
	class GenerateBlocks_Dynamic_Tag_Security {
		const DISALLOWED_KEYS = array( 'secret' );
	}
}

if ( ! class_exists( 'GenerateBlocks_Meta_Handler' ) ) {
	class GenerateBlocks_Meta_Handler {
		public static function get_meta( $id, $key, $single_only = true, $callable = null, $fallback = '' ) {
			// Recorded so a row can say WHICH store a read crossed GB's handler for.
			$GLOBALS['meta_handler_calls'][] = array( $callable, $key, $single_only );
			$raw = STUB_META[ $key ] ?? '';

			if ( is_array( $raw ) || is_object( $raw ) ) {
				return $single_only ? $fallback : $raw;
			}
			// THE QUIRK (GB Meta_Handler::get_value): an upstream filter supplied this
			// scalar, and asking array-preserving hands back the fallback instead of it.
			if ( ! $single_only && in_array( $key, STUB_FILTER_POPULATED, true ) ) {
				return $fallback;
			}
			return $raw;
		}
	}
}

if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( $id, $key = '', $single = false ) {
		return STUB_META[ $key ] ?? '';
	}
}
if ( ! function_exists( 'get_term_meta' ) ) {
	function get_term_meta( $id, $key = '', $single = false ) {
		return STUB_META[ $key ] ?? '';
	}
}
if ( ! function_exists( 'get_user_meta' ) ) {
	function get_user_meta( $id, $key = '', $single = false ) {
		return STUB_META[ $key ] ?? '';
	}
}
if ( ! function_exists( 'get_post' ) ) {
	function get_post( $id = null ) {
		return null;
	}
}
if ( ! function_exists( 'get_term' ) ) {
	function get_term( $id, $tax = '' ) {
		return null;
	}
}
if ( ! function_exists( 'get_userdata' ) ) {
	function get_userdata( $id ) {
		return false;
	}
}
if ( ! function_exists( 'get_queried_object' ) ) {
	function get_queried_object() {
		return null;
	}
}
// Stubbed by definition, as traversal-pipeline-test.php and loop-item-classify-test.php
// each declare in their own preamble: the real one (source-usable.php, never required
// here) is WP-bound and nothing here is a loop.
function bws_is_source_usable( array $source ) {
	return true;
}
if ( ! function_exists( 'bws_wp_is_term_archive' ) ) {
	function bws_wp_is_term_archive(): bool {
		return false;
	}
}

// Stands in for the shared image processor: what it was handed, so a row can tell a
// read that reached it from one that dropped the value first.
if ( ! function_exists( 'bws_process_meta_image_value' ) ) {
	function bws_process_meta_image_value( $meta_value, $return_type = 'url', $size = 'full' ) {
		return 'IMG(' . json_encode( $meta_value ) . ')';
	}
}

require __DIR__ . '/../../includes/helpers/field-helpers.php';
require __DIR__ . '/../../includes/helpers/taxonomy-helpers.php';
require __DIR__ . '/../../includes/helpers/traversal-pipeline.php';

$failures = 0;
$count    = 0;

function assert_same( string $label, $expected, $actual ): void {
	global $failures, $count;
	$count++;
	if ( $expected === $actual ) {
		echo "  ok   {$label}\n";
		return;
	}
	$failures++;
	echo "  FAIL {$label}\n";
	echo '         expected: ' . var_export( $expected, true ) . "\n";
	echo '         actual:   ' . var_export( $actual, true ) . "\n";
}

/** One value read through the string seam. */
function str_read( array $source, string $key ): string {
	return bws_read_resolved_source( $source, $key, null );
}

/** The same read through the raw seam. */
function raw_read( array $source, string $key ) {
	return bws_read_resolved_source_value( $source, $key, null );
}

const POST_SRC = array( 'kind' => 'post', 'id' => 5 );
const TERM_SRC = array( 'kind' => 'term', 'id' => 7 );
const USER_SRC = array( 'kind' => 'user', 'id' => 2 );
const ROW_SRC  = array(
	'kind' => 'meta_row',
	'row'  => array(
		'name'    => 'Ada Lovelace',
		'gallery' => array( 'ID' => 44, 'url' => 'https://example.test/logo.png' ),
		'zero'    => '0',
	),
);

echo "\n=== R1 - the string seam, one row per kind (the pre-split behavior) ===\n";

assert_same( 'R1.1 post', 'Ada Lovelace', str_read( POST_SRC, 'name' ) );
assert_same( 'R1.2 term', 'Ada Lovelace', str_read( TERM_SRC, 'name' ) );
assert_same( 'R1.3 user', 'Ada Lovelace', str_read( USER_SRC, 'name' ) );
assert_same( 'R1.4 meta_row', 'Ada Lovelace', str_read( ROW_SRC, 'name' ) );
assert_same( 'R1.5 an unknown kind reads nothing', '', str_read( array( 'kind' => 'nonsense' ), 'name' ) );
assert_same( 'R1.6 a missing key is a miss, not a notice', '', str_read( POST_SRC, 'absent' ) );
assert_same( 'R1.7 a missing ROW key likewise', '', str_read( ROW_SRC, 'absent' ) );

// '0' RENDERS. The coercion drops '' and nothing else, so the one scalar PHP calls
// falsy survives both halves - the same guard includes/hooks.php pads at the GB seam.
assert_same( 'R1.8 a zero string is a VALUE at the string seam', '0', str_read( POST_SRC, 'zero' ) );
assert_same( 'R1.9 and at the raw seam', '0', raw_read( ROW_SRC, 'zero' ) );

echo "\n=== R2 - the raw seam beside it ===\n";

// THE SPLIT'S WHOLE POINT, on the kind that reaches it without a store: an image
// sub-field inside a repeater row is an array, and a string-typed seam drops it
// before any caller sees it (FW-74).
assert_same(
	'R2.1 a ROW array value survives the raw seam',
	array( 'ID' => 44, 'url' => 'https://example.test/logo.png' ),
	raw_read( ROW_SRC, 'gallery' )
);
assert_same( 'R2.2 and the string seam answers empty for that same source, as it always has', '', str_read( ROW_SRC, 'gallery' ) );

// The post arm reads through the two-pass, so an ACF Image Array on a POST is
// reachable too - the half ticket 05 reads an image on a chained post source through.
assert_same(
	'R2.3 a POST array value survives the raw seam',
	array( 'ID' => 44, 'url' => 'https://example.test/logo.png' ),
	raw_read( POST_SRC, 'gallery' )
);
assert_same( 'R2.4 and the string seam still answers empty for it', '', str_read( POST_SRC, 'gallery' ) );

// WHERE THEY AGREE. Every scalar read answers identically through either half -
// which is what says the split moved no caller.
assert_same( 'R2.5 a scalar is the same value through either half (post)', 'Ada Lovelace', raw_read( POST_SRC, 'name' ) );
assert_same( 'R2.6 a filter-populated scalar too (post)', 'https://example.test/logo.png', raw_read( POST_SRC, 'logo' ) );
assert_same( 'R2.7 and through the string half', 'https://example.test/logo.png', str_read( POST_SRC, 'logo' ) );

echo "\n=== R3 - the array-preserving read, and why the passes are in that order ===\n";

assert_same(
	'R3.1 pass 2 is what carries an array back',
	array( 'ID' => 44, 'url' => 'https://example.test/logo.png' ),
	bws_read_field_preserving_arrays( 'gallery', null, 5 )
);

// `logo` is filter-populated, so the array-preserving pass answers '' for it and the
// OTHER pass is what returns the URL. THE ORDER IS NOT WHAT THIS PINS, and the
// distinction was measured: swapping the two passes leaves every row here green,
// because no value answers non-empty through both. What R3.2 and R3.1 pin together
// is that the fallthrough covers BOTH families of miss, in whichever order it asks.
assert_same( 'R3.2 a filter-populated scalar comes back from pass 1, not pass 2', 'https://example.test/logo.png', bws_read_field_preserving_arrays( 'logo', null, 5 ) );
assert_same( 'R3.3 the array-preserving pass ALONE would drop it (the quirk, stated as a row)', '', bws_read_field( 'logo', null, 5, false ) );
assert_same( 'R3.4 a plain scalar is unaffected either way', 'Ada Lovelace', bws_read_field_preserving_arrays( 'name', null, 5 ) );
assert_same( 'R3.5 a miss stays a miss after both passes', '', bws_read_field_preserving_arrays( 'absent', null, 5 ) );

echo "\n=== R4 - the post/0 guard (SPEC §V18) ===\n";

// A {kind:post,id:0} means the factory found NO current post. Neither half may hand
// that to bws_read_field(), which would treat the 0 as not-explicit and re-run its own
// inference against a context the factory rejected.
assert_same( 'R4.1 the raw seam refuses post 0', '', raw_read( array( 'kind' => 'post', 'id' => 0 ), 'name' ) );
assert_same( 'R4.2 the string seam refuses it too', '', str_read( array( 'kind' => 'post', 'id' => 0 ), 'name' ) );
assert_same( 'R4.3 a post source with no id at all is the same answer', '', raw_read( array( 'kind' => 'post' ), 'name' ) );
assert_same( 'R4.4 and the user arm guards its own id the same way', '', raw_read( array( 'kind' => 'user', 'id' => 0 ), 'name' ) );

echo "\n=== R5 - the id-based array-preserving read, and the three readers on it (#143) ===\n";

// The post twin's rule, for an entity read by id: either pass alone drops one family.
assert_same(
	'R5.1 a term array comes back',
	array( 'ID' => 44, 'url' => 'https://example.test/logo.png' ),
	bws_meta_handler_read_preserving_arrays( 7, 'gallery', 'get_term_meta' )
);
assert_same( 'R5.2 a filter-populated term scalar comes back', 'https://example.test/logo.png', bws_meta_handler_read_preserving_arrays( 7, 'logo', 'get_term_meta' ) );
assert_same( 'R5.3 the array-preserving term read ALONE drops it (the #143 quirk, as a row)', '', bws_read_term_field( 'logo', 7, false ) );
assert_same( 'R5.4 a miss stays a miss', '', bws_meta_handler_read_preserving_arrays( 7, 'absent', 'get_term_meta' ) );

$GLOBALS['meta_handler_calls'] = array();
assert_same( 'R5.5 a disallowed key is refused', null, bws_meta_handler_read_preserving_arrays( 7, 'secret', 'get_term_meta' ) );
assert_same( 'R5.6 and never reaches the store', array(), $GLOBALS['meta_handler_calls'] );

// The readers. The term image getter hands the processor what the field holds, scalar or array.
assert_same( 'R5.7 term image getter: URL-return field reaches the processor', 'IMG("https:\/\/example.test\/logo.png")', bws_get_term_field_image_data( 7, 'logo' ) );
assert_same( 'R5.8 term image getter: Array-return field still does', 'IMG(' . json_encode( STUB_META['gallery'] ) . ')', bws_get_term_field_image_data( 7, 'gallery' ) );

// The `refs` step's term arm: a single Post Object field returning Post ID is a scalar.
$ref = array( 'type' => 'refs', 'field' => 'partner' );
assert_same( 'R5.9 refs step on a term: a Post ID scalar comes back', '1777', bws_pipeline_default_reader( $ref, TERM_SRC ) );
assert_same(
	'R5.10 refs step on a term: an array still does',
	STUB_META['gallery'],
	bws_pipeline_default_reader( array( 'type' => 'refs', 'field' => 'gallery' ), TERM_SRC )
);

// The seam's user arm crosses GB's handler (and so GB's REST user-meta gate), asking single-only.
$GLOBALS['meta_handler_calls'] = array();
assert_same( 'R5.11 user arm still reads the value', 'Ada Lovelace', raw_read( USER_SRC, 'name' ) );
assert_same( 'R5.12 through Meta_Handler, single-only, against user meta', array( array( 'get_user_meta', 'name', true ) ), $GLOBALS['meta_handler_calls'] );

// OUR key gate on the three id-bearing arms. The stub Meta_Handler SERVES `secret` (it
// models no blocklist), so a refusal here is this plugin's own check and nothing else's.
// The site arm is deliberately absent: it has the allowlist and the per-user gate but no
// blocklist of its own, so the blocklist there is GB's Meta_Handler::get_option(), which a
// stub cannot speak for; tools/debug/seam-gate-probe.php measures it against the real GB
// on the testbed.
$GLOBALS['meta_handler_calls'] = array();
assert_same( 'R5.13 term arm refuses a disallowed key', '', str_read( TERM_SRC, 'secret' ) );
assert_same( 'R5.14 user arm refuses it', '', str_read( USER_SRC, 'secret' ) );
assert_same( 'R5.15 post arm refuses it', '', str_read( POST_SRC, 'secret' ) );
assert_same( 'R5.16 and none of the three reached the store', array(), $GLOBALS['meta_handler_calls'] );

echo "\n=== R6 - the return-format reader beside the value read (FW-3) ===\n";

// The reader answers (source, key) -> the ACF return format or null, and a row without
// `fields` answers off the PARENT repeater's field object, sub-field matched by name. The stub is a
// model of get_field_object(): keyed "selector@object", it records every lookup so a row
// can say how many the reader made and against which object. Whether real ACF returns
// `sub_fields` and `return_format` in that shape is measured on the testbed (the fixture's
// fold-test-matrix.md §F9.5m4 row), not here.
$GLOBALS['acf_field_objects'] = array(
	'start_date@5'        => array( 'return_format' => 'm/d/Y' ),
	'start_date@term_7'   => array( 'return_format' => 'd/m/Y' ),
	'start_date@option'   => array( 'return_format' => 'Y-m-d' ),
	'start_date@9'        => array( 'return_format' => 'F j, Y' ),
	'plain@5'             => array( 'type' => 'text' ),
	'team@5'              => array( 'sub_fields' => array(
		array( 'name' => 'label', 'return_format' => '' ),
		array( 'name' => 'review', 'return_format' => 'd/m/Y' ),
	) ),
	'team@term_7'         => array( 'sub_fields' => array( array( 'name' => 'review', 'return_format' => 'Y-m-d' ) ) ),
	'team@option'         => array( 'sub_fields' => array( array( 'name' => 'review', 'return_format' => 'm-d-Y' ) ) ),
	'team@user_2'         => array( 'sub_fields' => array( array( 'name' => 'review', 'return_format' => 'j M Y' ) ) ),
);
$GLOBALS['acf_lookups'] = array();
if ( ! function_exists( 'get_field_object' ) ) {
	function get_field_object( $selector, $object_id = false, $format_value = true, $load_value = true ) {
		$GLOBALS['acf_lookups'][] = $selector . '@' . $object_id;
		return $GLOBALS['acf_field_objects'][ $selector . '@' . $object_id ] ?? false;
	}
}

function fmt_read( array $source, string $key ) {
	return bws_read_resolved_source_return_format( $source, $key );
}
function row_src( string $parent_kind, int $parent_id, string $repeater = 'team' ): array {
	return array(
		'kind' => 'meta_row', 'row' => array( 'review' => '04/03/2030' ),
		'parent_kind' => $parent_kind, 'parent_id' => $parent_id, 'repeater' => $repeater, 'index' => 0,
	);
}

assert_same( 'R6.1 post with an id', 'm/d/Y', fmt_read( POST_SRC, 'start_date' ) );
assert_same( 'R6.2 term, off its taxonomy-prefixed id', 'd/m/Y', fmt_read( array( 'kind' => 'term', 'id' => 7, 'taxonomy' => 'term' ), 'start_date' ) );
assert_same( 'R6.3 site', 'Y-m-d', fmt_read( array( 'kind' => 'site' ), 'start_date' ) );
assert_same( 'R6.4 a field with no return format answers null', null, fmt_read( POST_SRC, 'plain' ) );
assert_same( 'R6.5 a field ACF does not know answers null', null, fmt_read( POST_SRC, 'absent' ) );
assert_same( 'R6.6 an empty key answers null', null, fmt_read( POST_SRC, '' ) );

// An id-less post has no object to ask, even inside a repeater loop whose context names a
// postId: that is the PAGE's post, whatever post the loop reads (a query loop's row arrives
// as a meta_row with provenance, R6.8 on).
$loop_inst = (object) array( 'context' => array( 'generateblocks/queryType' => 'post_meta', 'postId' => 9 ) );
assert_same( 'R6.7 id-less post: no lookup, the loop context\'s postId is not consulted', null, fmt_read( array( 'kind' => 'post', 'id' => 0 ), 'start_date', $loop_inst ) );

assert_same( 'R6.8 row of a post: the repeater\'s sub-field, matched by name', 'd/m/Y', fmt_read( row_src( 'post', 5 ), 'review' ) );
assert_same( 'R6.9 row of a term', 'Y-m-d', fmt_read( row_src( 'term', 7 ), 'review' ) );
assert_same( 'R6.10 row of the site', 'm-d-Y', fmt_read( row_src( 'site', 0 ), 'review' ) );
assert_same( 'R6.11 row of a user', 'j M Y', fmt_read( row_src( 'user', 2 ), 'review' ) );
assert_same( 'R6.12 a sub-field with an empty return format answers null', null, fmt_read( row_src( 'post', 5 ), 'label' ) );
assert_same( 'R6.13 a sub-field the repeater lacks answers null', null, fmt_read( row_src( 'post', 5 ), 'absent' ) );

// THE BOUNDARIES: each answers null, and the date then parses format-agnostically.
assert_same( 'R6.14 a NESTED row with no `fields` answers null', null, fmt_read( row_src( 'meta_row', 0 ), 'review' ) );
assert_same( 'R6.15 an ambient row (no provenance) answers null', null, fmt_read( array( 'kind' => 'meta_row', 'row' => array( 'review' => 'x' ) ), 'review' ) );
assert_same( 'R6.16 a user source answers null (datetime does not serve user)', null, fmt_read( USER_SRC, 'start_date' ) );
assert_same( 'R6.17 an unknown kind answers null', null, fmt_read( array( 'kind' => 'nonsense' ), 'start_date' ) );

// ONE field-object lookup per field, and none at all where the answer is a boundary.
$GLOBALS['acf_lookups'] = array();
fmt_read( POST_SRC, 'start_date' );
assert_same( 'R6.18 one lookup for a page-level field', array( 'start_date@5' ), $GLOBALS['acf_lookups'] );
$GLOBALS['acf_lookups'] = array();
fmt_read( row_src( 'post', 5 ), 'review' );
assert_same( 'R6.19 one lookup for a row sub-field, off the parent repeater', array( 'team@5' ), $GLOBALS['acf_lookups'] );
$GLOBALS['acf_lookups'] = array();
fmt_read( row_src( 'meta_row', 0 ), 'review' );
assert_same( 'R6.20 no lookup for a nested row', array(), $GLOBALS['acf_lookups'] );

// A row carrying `fields` (FW-204) answers off the row: nested or not, with no lookup,
// and the provenance keys beside it are not consulted.
$fields_row = row_src( 'meta_row', 0 ) + array( 'fields' => array( 'review' => array( 'name' => 'review', 'return_format' => 'd/m/Y' ) ) );
$GLOBALS['acf_lookups'] = array();
assert_same( 'R6.21 a NESTED row reads its sub-field\'s format off `fields`', 'd/m/Y', fmt_read( $fields_row, 'review' ) );
assert_same( 'R6.22 a sub-field `fields` lacks answers null', null, fmt_read( row_src( 'post', 5 ) + array( 'fields' => array( 'other' => array( 'name' => 'other' ) ) ), 'review' ) );
assert_same( 'R6.23 neither made a lookup', array(), $GLOBALS['acf_lookups'] );

$flex_def = array( 'type' => 'flexible_content', 'layouts' => array( array( 'name' => 'drill', 'sub_fields' => array( array( 'name' => 'review', 'return_format' => 'm/d/Y' ) ) ) ) );
$flex_row = bws_pipeline_rows_to_sources( array( array( 'acf_fc_layout' => 'drill' ) ), POST_SRC, 'log', $flex_def )[0];
assert_same( 'R6.24 a FLEXIBLE-CONTENT row reads the sub-field format of its layout', 'm/d/Y', fmt_read( $flex_row, 'review' ) );

echo "\n";
echo $failures
	? "FAILED - {$failures} of {$count} assertions\n"
	: "PASSED - {$count} assertions\n";
exit( $failures ? 1 : 0 );
