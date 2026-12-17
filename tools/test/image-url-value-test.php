<?php
/**
 * Pure harness: which image values count as a URL (#200), through the three readers in
 * includes/helpers/image-helpers.php that ask: a string meta value, an ACF icon picker URL, and
 * the URL-to-attachment lookup.
 *
 * The WordPress calls are stubbed. esc_url_raw() is modeled only as far as these cases need: it
 * adds http:// to a value with no scheme, encodes spaces, and keeps non-ASCII bytes.
 *
 * Reverts that turn pins red: a bare FILTER_VALIDATE_URL in bws_is_url_value() fails U1; dropping
 * the own-scheme rule of the string read fails every U2 row but "sentence". That row stays green
 * under both: it measures FILTER_VALIDATE_URL itself.
 *
 * Run: php tools/test/image-url-value-test.php
 */

define( 'ABSPATH', __DIR__ );

// One library attachment (id 7), stored under a non-ASCII filename.
const BWS_STUB_URL = 'https://x.test/uploads/Zürich.jpg';

function esc_url_raw( $u ) {
	$u = str_replace( ' ', '%20', $u );
	return false === strpos( $u, ':' ) && 0 !== strpos( $u, '/' ) ? 'http://' . $u : $u;
}
function esc_url( $u ) { return $u; }
function home_url() { return 'https://x.test'; }
function wp_parse_url( $u, $part = -1 ) { return parse_url( $u, $part ); }
function attachment_url_to_postid( $u ) { return BWS_STUB_URL === $u ? 7 : 0; }
function get_post( $id ) { return (object) array( 'post_type' => 'attachment', 'post_title' => 'Lake' ); }
function wp_get_attachment_image_src( $id, $size ) { return array( BWS_STUB_URL ); }
function esc_attr( $s ) { return $s; }
function absint( $v ) { return abs( (int) $v ); }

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

echo "U1: non-ASCII URLs are read\n";
foreach ( array(
	'accented filename on another site' => 'https://example.com/uploads/Zürich.jpg',
	'non-Latin filename'                => 'https://example.com/фото.jpg',
	'international domain name'         => 'https://bücher.de/x.jpg',
	'dotless ASCII host, accented path' => 'http://localhost/Zürich.jpg',
) as $label => $url ) {
	assert_eq( "{$label} prints unchanged", $url, bws_process_meta_image_value( $url ) );
}
assert_eq( 'local accented URL finds its attachment', '7', bws_process_meta_image_value( BWS_STUB_URL, 'id' ) );
assert_eq( 'its sized copy finds the same attachment', '7', bws_process_meta_image_value( 'https://x.test/uploads/Zürich-300x200.jpg', 'id' ) );
assert_eq( 'icon picker URL', 'Lake', bws_process_meta_image_value( array( 'type' => 'url', 'value' => BWS_STUB_URL ), 'title' ) );
assert_eq( 'URL fallback finds the attachment', 7, bws_media_fallback_id( BWS_STUB_URL ) );

echo "U2: text that is not a URL still reads nothing\n";
foreach ( array(
	'sentence'                       => 'No photo yet',
	'single accented word'           => 'Zürich',
	'dash as a placeholder'          => '—',
	'sentence in a spaceless script' => '写真はまだありません',
	'placeholder with a slash'       => 'n/a — später',
	'placeholder with a mark'        => 'none?später',
	'accented path with no scheme'   => 'example.com/Zürich.jpg',
) as $label => $text ) {
	assert_eq( $label, '', bws_process_meta_image_value( $text ) );
}

echo $failures ? "\n{$failures} FAILED\n" : "\nall passed\n";
exit( $failures ? 1 : 0 );
