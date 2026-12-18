<?php
/**
 * Pure harness: which image values count as a URL (#200, #217), through the readers in
 * includes/helpers/image-helpers.php that ask: a string meta value, an array `url` key, an ACF
 * icon picker URL, and the URL-to-attachment lookup.
 *
 * The WordPress calls are stubbed. esc_url_raw() is modeled only as far as these cases need: it
 * adds http:// to a value with no colon or leading slash, encodes spaces, and keeps non-ASCII
 * bytes. attachment_url_to_postid() matches one unencoded URL exactly, as the media library does.
 *
 * Reverts that turn pins red, each run when it was added:
 * - a bare FILTER_VALIDATE_URL in bws_is_url_value() fails U1;
 * - a bws_has_url_shape() that accepts any string fails 14 U2 rows (the shape of plain text);
 * - one that drops the relative forms fails 9 U3 and U4 rows, and a root-relative rule of `/[^/]`
 *   fails "slash then text", "slash then query", and "slash then fragment";
 * - a bws_get_attachment_id_from_url() that does not make a relative URL absolute fails U3 (one
 *   revert for `//`, one for `/`), and one with no decoded retry fails U4;
 * - no bws_is_url_value() guard on the array `url` key fails "array url holding plain text";
 * - dropping the space encoding from bws_is_url_value()'s stand-in fails "array url holding a URL
 *   with a space" (the string path gets its spaces from esc_url_raw(), so only the array and icon
 *   picker routes need it).
 * The U2 row "sentence" stays green under all of them: it measures FILTER_VALIDATE_URL itself.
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
function attachment_url_to_postid( $u ) { global $lookups; $lookups[] = $u; return BWS_STUB_URL === $u ? 7 : 0; }
$lookups = array();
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
	'one ASCII word'                 => 'hello',
	'ASCII placeholder with a slash' => 'n/a - later',
	'ASCII host and path, no scheme' => 'example.com/x.jpg',
	'mail link'                      => 'mailto:a@b.com',
	'phone link'                     => 'tel:5551234',
	'bare slash'                     => '/',
	'bare double slash'              => '//',
	'host with no path'              => '//example.com',
	'file name only'                 => 'x.jpg',
	'folder-relative path'           => 'uploads/x.jpg',
	'dot-relative path'              => './x.jpg',
	'slash then text'                => '/ later',
	'slash then query'               => '/?x',
	'slash then fragment'            => '/#x',
) as $label => $text ) {
	assert_eq( $label, '', bws_process_meta_image_value( $text ) );
}
assert_eq( 'array url holding plain text', '', bws_process_meta_image_value( array( 'url' => 'hello' ) ) );
assert_eq( 'array url holding a URL with a space', 'https://example.com/my photo.jpg', bws_process_meta_image_value( array( 'url' => 'https://example.com/my photo.jpg' ) ) );

echo "U3: relative URLs are read\n";
assert_eq( 'root-relative URL finds its attachment', '7', bws_process_meta_image_value( '/uploads/Zürich.jpg', 'id' ) );
assert_eq( 'protocol-relative URL on this site finds its attachment', '7', bws_process_meta_image_value( '//x.test/uploads/Zürich.jpg', 'id' ) );
assert_eq( 'protocol-relative URL on another site prints as written', '//example.com/x.jpg', bws_process_meta_image_value( '//example.com/x.jpg' ) );
assert_eq( 'root-relative URL with no attachment prints as written', '/wp-content/themes/x/logo.svg', bws_process_meta_image_value( '/wp-content/themes/x/logo.svg' ) );
assert_eq( 'root-relative URL with a space prints encoded', '/uploads/my%20photo.jpg', bws_process_meta_image_value( '/uploads/my photo.jpg' ) );
assert_eq( 'array url, root-relative', '7', bws_process_meta_image_value( array( 'url' => '/uploads/Zürich.jpg' ), 'id' ) );
assert_eq( 'icon picker, root-relative', 'Lake', bws_process_meta_image_value( array( 'type' => 'url', 'value' => '/uploads/Zürich.jpg' ), 'title' ) );
assert_eq( 'URL fallback, root-relative', 7, bws_media_fallback_id( '/uploads/Zürich.jpg' ) );

echo "U4: percent-encoded URLs find their attachment\n";
const BWS_STUB_ENCODED = 'https://x.test/uploads/Z%C3%BCrich.jpg';
assert_eq( 'encoded URL finds its attachment', '7', bws_process_meta_image_value( BWS_STUB_ENCODED, 'id' ) );
assert_eq( 'encoded URL with a size suffix finds it', '7', bws_process_meta_image_value( 'https://x.test/uploads/Z%C3%BCrich-300x200.jpg', 'id' ) );
assert_eq( 'encoded root-relative URL finds it', '7', bws_process_meta_image_value( '/uploads/Z%C3%BCrich.jpg', 'id' ) );
assert_eq( 'encoded URL, array url', '7', bws_process_meta_image_value( array( 'url' => BWS_STUB_ENCODED ), 'id' ) );
assert_eq( 'encoded URL, URL fallback', 7, bws_media_fallback_id( BWS_STUB_ENCODED ) );
assert_eq( 'encoded URL with no attachment prints as written', 'https://x.test/uploads/Nope%C3%BC.jpg', bws_process_meta_image_value( 'https://x.test/uploads/Nope%C3%BC.jpg' ) );
$lookups = array();
bws_process_meta_image_value( BWS_STUB_URL, 'id' );
assert_eq( 'a URL with no percent sign makes one lookup', 1, count( $lookups ) );

echo $failures ? "\n{$failures} FAILED\n" : "\nall passed\n";
exit( $failures ? 1 : 0 );
