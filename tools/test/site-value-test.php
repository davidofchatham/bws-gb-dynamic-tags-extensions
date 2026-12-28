<?php
/**
 * Pure harness: bws_site_resolve_value()'s keyed image and GB text options (#193).
 *
 * GB's meta handler and output pipeline are stubs, so a pass proves the dispatcher's routing:
 * that an option array reaches the image processor, and which arms go through GB's output.
 * What GB and ACF really return for an option is measured on the testbed
 * (src-site-test-matrix.md §SS9).
 *
 * Reverts that turn it red: handing the keyed image arm the raw option string fails SV1's id,
 * array, and empty rows; dropping the $gb_output call on an arm fails that arm's SV2 row;
 * reading the array without bws_site_key_readable() fails SV1's disallowed-key row. The
 * "missing option", "drops an array", "unmatched URL passes", and "content drops case" rows
 * held before #193 and pin that it stays so.
 *
 * Run: php tools/test/site-value-test.php
 */

define( 'ABSPATH', __DIR__ );

$GLOBALS['bws_stub_options'] = array(
	'id_opt'    => '12',
	'array_opt' => array( 'ID' => 12, 'url' => 'https://x.test/a.jpg' ),
	'url_opt'   => 'https://cdn.test/b.jpg',
	'text_opt'  => 'plain words',
	'secret_array' => array( 'ID' => 12 ),
);

class GenerateBlocks_Meta_Handler {
	public static function get_option( $key, $single_only = true ) {
		$value = $GLOBALS['bws_stub_options'][ $key ] ?? '';
		return $single_only && is_array( $value ) ? '' : $value;
	}
}
class GenerateBlocks_Dynamic_Tag_Callbacks {
	public static function output( $output, $options, $instance ) {
		return 'upper' === ( $options['case'] ?? '' ) ? strtoupper( $output ) : $output;
	}
}
function bws_get_attachment_data( $id, $type = 'url', $size = 'full' ) {
	return "att{$id}:{$type}:{$size}";
}
function bws_get_attachment_id_from_url( $url ) { return false; }
function bws_render_block_content( $raw, $guard ) { return $raw; }
function __( $s, $d = null ) { return $s; }
function apply_filters( $h, $v ) {
	return 'generateblocks_dynamic_tags_allowed_options' === $h
		? array_diff( array_keys( $GLOBALS['bws_stub_options'] ), array( 'secret_array' ) )
		: $v;
}
function get_intermediate_image_sizes() { return array( 'thumbnail', 'medium', 'large' ); }
function get_bloginfo( $k ) { return 'My Site'; }
function home_url() { return 'https://x.test'; }
function add_filter() {}
function remove_filter() {}
function absint( $v ) { return abs( (int) $v ); }
function sanitize_text_field( $s ) { return $s; }
function esc_url( $u ) { return $u; }
function esc_url_raw( $u ) { return $u; }
function wp_kses_post( $s ) { return $s; }

$root = dirname( __DIR__, 2 );
require $root . '/includes/helpers/registration-helpers.php';
require $root . '/includes/helpers/gb-output-boundary.php';
require $root . '/includes/helpers/content-helpers.php';
require $root . '/includes/helpers/field-helpers.php';
require $root . '/includes/helpers/image-helpers.php';
require $root . '/includes/tags/base-shared.php';
require $root . '/includes/tags/base-tags.php';

$failures = 0;
function assert_eq( string $label, $expected, $actual ): void {
	global $failures;
	if ( $expected === $actual ) {
		echo "  ok   {$label}\n";
		return;
	}
	$failures++;
	echo "  FAIL {$label}\n       expected: " . var_export( $expected, true ) . "\n       actual:   " . var_export( $actual, true ) . "\n";
}
function site( string $tag, array $options ): string {
	return bws_site_resolve_value( $tag, $options, null );
}
function img( string $key, string $as = 'url' ): string {
	return site( 'image', array( 'use' => 'key', 'key' => $key, 'as' => $as ) );
}

echo "SV1 — keyed image follows the post route\n";
assert_eq( 'attachment id → URL at size', 'att12:url:large', img( 'id_opt', 'url,large' ) );
assert_eq( 'image array → URL', 'att12:url:full', img( 'array_opt' ) );
assert_eq( 'image array → alt', 'att12:alt:full', img( 'array_opt', 'alt' ) );
assert_eq( 'unmatched URL passes through as URL', 'https://cdn.test/b.jpg', img( 'url_opt' ) );
assert_eq( 'unmatched URL as id → empty', '', img( 'url_opt', 'id' ) );
assert_eq( 'plain text → empty', '', img( 'text_opt' ) );
assert_eq( 'missing option → empty', '', img( 'nope' ) );
assert_eq( 'array under a disallowed key → empty', '', img( 'secret_array' ) );
assert_eq( 'text tag still drops an array', '', site( 'text', array( 'key' => 'array_opt' ) ) );

echo "SV2 — GB text options reach every site arm\n";
$up = array( 'case' => 'upper' );
assert_eq( 'title', 'MY SITE', site( 'title', $up ) );
assert_eq( 'permalink', 'HTTPS://X.TEST', site( 'permalink', $up ) );
assert_eq( 'keyed image', 'ATT12:URL:FULL', site( 'image', $up + array( 'use' => 'key', 'key' => 'id_opt' ) ) );
assert_eq( 'keyed content drops case, as post content does', 'plain words', site( 'content', $up + array( 'use' => 'key', 'key' => 'text_opt' ) ) );
assert_eq( 'keyed text', 'PLAIN WORDS', site( 'text', $up + array( 'key' => 'text_opt' ) ) );
assert_eq( 'text use:title', 'MY SITE', site( 'text', $up + array( 'use' => 'title' ) ) );

exit( $failures ? 1 : 0 );
