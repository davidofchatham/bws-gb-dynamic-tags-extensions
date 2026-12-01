<?php
/**
 * Pure harness: the image `fallback` value reader (FW-197, spec decisions 7 and 8).
 *
 * `bws_media_fallback_id()` + `bws_handle_media_fallback()` in includes/helpers/image-helpers.php
 * accept the new authored shape `media,<ID>`, and a bare attachment id and a legacy URL forever.
 * Every collaborator below is a recording stub, so a pass proves the reader's own routing, not
 * WordPress's attachment lookup (that half is measured on the testbed, text-test-matrix.md T8.29 to T8.33).
 *
 * Run: php tools/test/media-fallback-test.php
 */

define( 'ABSPATH', __DIR__ );

// Recording stubs, defined before the require so image-helpers' guarded definitions yield.
$GLOBALS['bws_stub_calls'] = array();
function bws_get_attachment_data( $id, $type = 'url', $size = 'full' ) {
	$GLOBALS['bws_stub_calls'][] = 'data';
	return 999 === (int) $id ? '' : "att{$id}:{$type}:{$size}";
}
function bws_get_attachment_id_from_url( $url ) {
	$GLOBALS['bws_stub_calls'][] = 'url';
	return array( 'https://x.test/a.jpg' => 41 )[ $url ] ?? false;
}
function bws_gb_tag_output( $result, $options, $instance ) {
	return $result;
}
function absint( $v ) { return abs( (int) $v ); }
function sanitize_text_field( $s ) { return $s; }
function __( $s, $d = null ) { return $s; }
function apply_filters( $h, $v ) { return $v; }
function get_intermediate_image_sizes() { return array( 'thumbnail', 'medium', 'large' ); }

require __DIR__ . '/../../includes/helpers/image-helpers.php';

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
function render( $fallback ): string {
	$GLOBALS['bws_stub_calls'] = array();
	return (string) bws_handle_media_fallback( $fallback, 'url', 'medium', array(), null );
}

echo "MF1 — bws_media_fallback_id (the shape reader)\n";
assert_eq( 'media,<ID> → id', 12, bws_media_fallback_id( 'media,12' ) );
assert_eq( 'bare id string → id', 12, bws_media_fallback_id( '12' ) );
assert_eq( 'bare id int → id', 12, bws_media_fallback_id( 12 ) );
assert_eq( 'legacy URL resolves through the URL lookup', 41, bws_media_fallback_id( 'https://x.test/a.jpg' ) );
assert_eq( 'unresolvable URL → 0', 0, bws_media_fallback_id( 'https://x.test/none.jpg' ) );
assert_eq( 'media,0 → 0', 0, bws_media_fallback_id( 'media,0' ) );
assert_eq( 'bare media → 0', 0, bws_media_fallback_id( 'media' ) );
assert_eq( 'media,abc → 0', 0, bws_media_fallback_id( 'media,abc' ) );
assert_eq( 'media,12,x (a step, refused) → 0', 0, bws_media_fallback_id( 'media,12,x' ) );
assert_eq( 'post,12 (not accepted as authored) → 0', 0, bws_media_fallback_id( 'post,12' ) );
assert_eq( 'empty → 0', 0, bws_media_fallback_id( '' ) );

echo "MF2 — bws_handle_media_fallback renders every accepted shape\n";
assert_eq( 'media,12 renders attachment 12', 'att12:url:medium', render( 'media,12' ) );
assert_eq( 'bare 12 renders the same', 'att12:url:medium', render( '12' ) );
assert_eq( 'legacy URL renders the resolved attachment', 'att41:url:medium', render( 'https://x.test/a.jpg' ) );
assert_eq( 'media,<ID> never touches the URL lookup', array( 'data' ), ( render( 'media,12' ) ? $GLOBALS['bws_stub_calls'] : null ) );
assert_eq( 'attachment with no data renders empty', '', render( 'media,999' ) );
assert_eq( 'malformed media,abc renders empty and skips the URL lookup', array(), ( render( 'media,abc' ) === '' ? $GLOBALS['bws_stub_calls'] : null ) );

echo $failures ? "\n{$failures} FAILED\n" : "\nall passed\n";
exit( $failures ? 1 : 0 );
