<?php
/**
 * Standalone harness for the image `fallback` → `media,<ID>` migration (FW-197, ticket 06).
 *
 * Loads the REAL files and the REAL registration pass. Owns what the entry DOES:
 *
 *   F1 REWRITE — bws_migrate_image_fallback_to_media(): a bare id and a URL that resolves to an
 *                attachment become `media,<ID>`; `media,<ID>` is left whole; a URL that names no
 *                attachment, a malformed `media,` value and an empty value are left whole.
 *   F2 SKIP    — bws_image_fallback_skip_reason(): the one shape the entry cannot express (a URL
 *                that resolves to no attachment) is named, and nothing the entry rewrites is.
 *   F3 ENTRY   — the shipped registration, driven through the engine: image and try_image carry
 *                it, a legacy `fallback_url` is renamed first and then rewritten in one run, and
 *                a tag with nothing to move is untouched.
 *
 * The report/run agreement on these strings is report-run-agreement-census-test.php §C4; the
 * skip reason's wording and census is fold-migration-test.php §M13; the entry's place in the
 * registration order is migration-order-test.php §O2.
 *
 * Run:  php tools/test/media-fallback-migration-test.php   (exit 0 = pass, 1 = fail)
 *
 * @package BWS_Dynamic_Tags
 */

error_reporting( E_ALL & ~E_DEPRECATED );

define( 'ABSPATH', __DIR__ );

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $s ) { return is_string( $s ) ? trim( $s ) : $s; }
}
if ( ! function_exists( '__' ) ) {
	function __( $s, $d = null ) { return $s; }
}
if ( ! function_exists( '_x' ) ) {
	function _x( $s, $c = '', $d = null ) { return $s; }
}
if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $s ) { return $s; }
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value ) { return $value; }
}
if ( ! function_exists( 'get_intermediate_image_sizes' ) ) {
	function get_intermediate_image_sizes() { return array( 'thumbnail', 'medium', 'large' ); }
}
if ( ! function_exists( 'add_action' ) ) {
	function add_action() {}
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter() {}
}
// The media library, as the URL lookup sees it: one site, one attachment.
if ( ! function_exists( 'home_url' ) ) {
	function home_url() { return 'https://site.test'; }
}
if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
}
if ( ! function_exists( 'absint' ) ) {
	function absint( $n ) { return abs( (int) $n ); }
}
if ( ! function_exists( 'attachment_url_to_postid' ) ) {
	function attachment_url_to_postid( $url ) {
		return 'https://site.test/wp-content/uploads/hero.jpg' === $url ? 42 : 0;
	}
}

require __DIR__ . '/../../includes/helpers/image-helpers.php';
require __DIR__ . '/../../includes/helpers/serialization-order.php';
require __DIR__ . '/../../includes/helpers/slot-fold.php';
require __DIR__ . '/../../includes/classes/class-migration-registry.php';
require __DIR__ . '/../../includes/classes/class-tag-template-registry.php';
require __DIR__ . '/../../includes/tags/deprecated-tags.php';

use BWS\DynamicTags\MigrationRegistry;
use BWS\DynamicTags\TagTemplateRegistry;

$failures = 0;
$count    = 0;

function assert_eq( string $label, $expected, $actual ): void {
	global $failures, $count;
	$count++;
	if ( $expected === $actual ) {
		echo "  ok   {$label}\n";
		return;
	}
	$failures++;
	echo "  FAIL {$label}\n";
	echo "       expected: " . var_export( $expected, true ) . "\n";
	echo "       actual:   " . var_export( $actual, true ) . "\n";
}

$live = 'https://site.test/wp-content/uploads/hero.jpg';
$dead = 'https://site.test/wp-content/uploads/gone.jpg';

// ===========================================================================
echo "F1 — bws_migrate_image_fallback_to_media\n";

assert_eq( 'a bare id becomes media,<ID>',
	'{{image fallback:media,55}}', bws_migrate_image_fallback_to_media( '{{image fallback:55}}' ) );
assert_eq( 'a URL that resolves to an attachment becomes media,<ID>',
	'{{image fallback:media,42}}', bws_migrate_image_fallback_to_media( "{{image fallback:{$live}}}" ) );
assert_eq( 'the other options ride through',
	'{{image as:url,full|fallback:media,55|key:hero}}',
	bws_migrate_image_fallback_to_media( '{{image as:url,full|fallback:55|key:hero}}' ) );
assert_eq( 'media,<ID> is left whole',
	'{{image fallback:media,55}}', bws_migrate_image_fallback_to_media( '{{image fallback:media,55}}' ) );
assert_eq( 'a URL that resolves to no attachment is left whole',
	"{{image fallback:{$dead}}}", bws_migrate_image_fallback_to_media( "{{image fallback:{$dead}}}" ) );
assert_eq( 'a malformed media, value is left whole',
	'{{image fallback:media,abc}}', bws_migrate_image_fallback_to_media( '{{image fallback:media,abc}}' ) );
assert_eq( 'a zero id is left whole',
	'{{image fallback:0}}', bws_migrate_image_fallback_to_media( '{{image fallback:0}}' ) );
assert_eq( 'an absent fallback is left whole',
	'{{image key:hero}}', bws_migrate_image_fallback_to_media( '{{image key:hero}}' ) );
assert_eq( 'try_image takes it the same way',
	'{{try_image fallback:media,7}}', bws_migrate_image_fallback_to_media( '{{try_image fallback:7}}' ) );

// ===========================================================================
echo "\nF2 — bws_image_fallback_skip_reason\n";

assert_eq( 'a URL that resolves to no attachment is the one skip',
	'unresolvable_fallback_url', bws_image_fallback_skip_reason( "{{image fallback:{$dead}}}" ) );
assert_eq( '... on try_image too',
	'unresolvable_fallback_url', bws_image_fallback_skip_reason( "{{try_image fallback:{$dead}}}" ) );
assert_eq( 'a resolvable URL is not skipped (the entry rewrites it)',
	'', bws_image_fallback_skip_reason( "{{image fallback:{$live}}}" ) );
assert_eq( 'a bare id is not skipped',
	'', bws_image_fallback_skip_reason( '{{image fallback:55}}' ) );
assert_eq( 'media,<ID> is not skipped',
	'', bws_image_fallback_skip_reason( '{{image fallback:media,55}}' ) );
assert_eq( 'a malformed media, value is not skipped (it is not an address)',
	'', bws_image_fallback_skip_reason( '{{image fallback:media,abc}}' ) );
assert_eq( 'no fallback is not skipped',
	'', bws_image_fallback_skip_reason( '{{image key:hero}}' ) );
assert_eq( 'another tag is not asked',
	'', bws_image_fallback_skip_reason( "{{text fallback:{$dead}}}" ) );

// ===========================================================================
echo "\nF3 — the shipped entry, through the engine\n";

TagTemplateRegistry::register_modifier_template( array( 'key' => 'image', 'supports_try' => true ) );
bws_register_option_migrations();

$run = static fn( string $s ): string => MigrationRegistry::apply_option_migration( preg_match( '/^\{\{(\w+)/', $s, $m ) ? $m[1] : '', $s );

assert_eq( 'image: a bare id is rewritten',
	'{{image fallback:media,55}}', $run( '{{image fallback:55}}' ) );
assert_eq( 'image: a resolvable URL is rewritten',
	'{{image fallback:media,42}}', $run( "{{image fallback:{$live}}}" ) );
assert_eq( 'try_image: a bare id is rewritten',
	'{{try_image fallback:media,55}}', $run( '{{try_image fallback:55}}' ) );
assert_eq( 'an unresolvable URL is left whole',
	"{{image fallback:{$dead}}}", $run( "{{image fallback:{$dead}}}" ) );
assert_eq( 'a legacy fallback_url is renamed, then rewritten, in one run',
	'{{image fallback:media,42}}', $run( "{{image fallback_url:{$live}}}" ) );
assert_eq( 'media,<ID> is a fixed point',
	'{{image fallback:media,55}}', $run( '{{image fallback:media,55}}' ) );
assert_eq( 'a tag with no fallback is untouched',
	'{{image key:hero}}', $run( '{{image key:hero}}' ) );

echo "\n";
if ( $failures ) {
	echo "FAILED: {$failures}/{$count}\n";
	exit( 1 );
}
echo "PASSED: {$count}/{$count}\n";
exit( 0 );
