<?php
/**
 * The `media,<ID>` chain root (FW-197): resolution, the no-steps rule, and the media item read.
 *
 * Three seams, each at its public function:
 *   1. bws_resolve_base_source() with `src:media,<ID>` — what the wire resolves to, through the
 *      REAL source registry and the REAL root-argument seam (a non-attachment id, a missing id
 *      and a bare `media` all refuse).
 *   2. bws_field_values_assemble_steps() / bws_wrapper_ref_steps() + bws_run_traversal() — no
 *      step may follow a media root, on either assembler, and the engine resolves nothing.
 *   3. bws_media_item_image_core() — what the image tag renders for a media root: the
 *      attachment itself for an image, its own thumbnail for a non-image, else the fallback.
 *
 * WordPress is stubbed (get_post and the attachment readers); what a real attachment renders
 * rides the testbed (image-test-matrix.md, media-root rows).
 *
 * Run: php tools/test/media-root-test.php
 */

error_reporting( E_ALL & ~E_DEPRECATED );
define( 'ABSPATH', __DIR__ );

// ── Fixture "database": id => array( post_type, title, image?, thumb?, alt?, caption? ) ──
$GLOBALS['posts'] = array(
	12 => array( 'type' => 'attachment', 'title' => 'Sunset', 'image' => true, 'alt' => 'A sunset', 'caption' => 'Golden hour' ),
	13 => array( 'type' => 'attachment', 'title' => 'Bare', 'image' => true ),
	20 => array( 'type' => 'attachment', 'title' => 'Brochure', 'image' => false ),
	21 => array( 'type' => 'attachment', 'title' => 'Podcast ep. 1', 'image' => false, 'thumb' => 12 ),
	5  => array( 'type' => 'post', 'title' => 'Hello world', 'image' => false ),
);

class WP_Post { public $ID; public $post_type; public $post_title; }
class WP_Term { public $term_id; public function __construct( $id ) { $this->term_id = $id; } }

function get_post( $id ) {
	$row = $GLOBALS['posts'][ (int) $id ] ?? null;
	if ( ! $row ) {
		return null;
	}
	$p             = new WP_Post();
	$p->ID         = (int) $id;
	$p->post_type  = $row['type'];
	$p->post_title = $row['title'];
	return $p;
}
function wp_attachment_is_image( $id ) { return ! empty( $GLOBALS['posts'][ (int) $id ]['image'] ); }
function get_post_thumbnail_id( $id ) { return $GLOBALS['posts'][ (int) $id ]['thumb'] ?? 0; }
function get_post_meta( $id, $key, $single = false ) { return $GLOBALS['posts'][ (int) $id ]['alt'] ?? ''; }
function wp_get_attachment_caption( $id ) { return $GLOBALS['posts'][ (int) $id ]['caption'] ?? false; }
function wp_get_attachment_image_src( $id, $size ) {
	return wp_attachment_is_image( $id ) ? array( "https://example.test/img-$id-$size.jpg", 10, 10 ) : false;
}
function esc_url( $u ) { return $u; }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8', false ); }
function bws_sanitize_rich_content( $s ) { return (string) $s; }
// Stubs for bws_process_meta_image_value() and the dashicon handler, which the keyed-field `title` assertions reach.
function absint( $v ) { return abs( (int) $v ); }
function sanitize_html_class( $c ) { return preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $c ); }
function sanitize_text_field( $v ) { return trim( (string) $v ); }
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
function wp_validate_boolean( $v ) { return (bool) $v; }
function __( $s, $d = null ) { return $s; }
function bws_gb_tag_output( $value, $options = array(), $instance = null ) { return $value; }
// The stated fallback's own render is not under test here: stand in with a marker so a fallback exit is visible.
function bws_handle_media_fallback( $fallback, $mode, $size, $options, $instance ) {
	return '' === (string) $fallback ? '' : 'FALLBACK(' . $fallback . ')';
}
function bws_is_source_usable( array $source ) { return true; }
// §4 reaches the ambient capture (a slot with no source of its own): no query, no loop.
function bws_capture_ambient_signals( $instance ) { return array( 'queried_kind' => null, 'queried_id' => 0, 'is_tax' => false, 'loop' => array( 'in_loop' => false, 'item_post_id' => false, 'loop_item' => null ) ); }

$pass = 0;
$fail = 0;
function eq( $label, $expected, $actual ) {
	global $pass, $fail;
	if ( $expected === $actual ) {
		$pass++;
		return;
	}
	$fail++;
	echo "FAIL: $label\n  expected: " . json_encode( $expected ) . "\n  actual:   " . json_encode( $actual ) . "\n";
}

require_once __DIR__ . '/lib-source-registry.php';
require __DIR__ . '/../../includes/helpers/traversal-pipeline.php';
require __DIR__ . '/../../includes/helpers/serialization-order.php';
require __DIR__ . '/../../includes/helpers/slot-fold.php';
require __DIR__ . '/../../includes/helpers/slot-fold-compile.php';
require __DIR__ . '/../../includes/helpers/field-helpers.php';
require __DIR__ . '/../../includes/tags/base-shared.php'; // bws_root_argument_row(), the declaration's one reader
require __DIR__ . '/../../includes/helpers/image-helpers.php';
require __DIR__ . '/../../includes/tags/image-tags.php';

\BWS\DynamicTags\SourceRegistry::register_source( new \BWS\DynamicTags\Sources\CurrentPost() );
\BWS\DynamicTags\SourceRegistry::register_source( new \BWS\DynamicTags\Sources\CurrentPost() );
\BWS\DynamicTags\SourceRegistry::register_source( new \BWS\DynamicTags\Sources\Media() );

$sig  = array( 'queried_kind' => null, 'queried_id' => 0, 'is_tax' => false, 'loop' => array( 'in_loop' => false, 'item_post_id' => false, 'loop_item' => null ) );
$unresolved = array( 'kind' => BWS_SOURCE_KIND_UNRESOLVED );

// ── 1. Resolution ──────────────────────────────────────────────────────────────────────
eq( 'media,<attachment> resolves to that attachment as a post', array( 'kind' => 'post', 'id' => 12 ), bws_resolve_base_source( array( 'src' => 'media,12' ), null, $sig ) );
eq( 'a non-image attachment resolves too', array( 'kind' => 'post', 'id' => 20 ), bws_resolve_base_source( array( 'src' => 'media,20' ), null, $sig ) );
eq( 'a non-attachment id REFUSES', $unresolved, bws_resolve_base_source( array( 'src' => 'media,5' ), null, $sig ) );
eq( 'an id that does not exist REFUSES', $unresolved, bws_resolve_base_source( array( 'src' => 'media,999' ), null, $sig ) );
eq( 'a bare media REFUSES', $unresolved, bws_resolve_base_source( array( 'src' => 'media' ), null, $sig ) );
eq( 'a non-numeric argument REFUSES', $unresolved, bws_resolve_base_source( array( 'src' => 'media,abc' ), null, $sig ) );
eq( 'a media root does not fall through to the ambient post', $unresolved, bws_resolve_base_source( array( 'src' => 'media,0' ), null, $sig ) );
eq( 'src:post,<attachment> is the plain post root, unchanged', array( 'kind' => 'post', 'id' => 12 ), bws_resolve_base_source( array( 'src' => 'post,12' ), null, $sig ) );

// ── 2. No step may follow a media root ─────────────────────────────────────────────────
eq( 'media,<ID> alone compiles to no steps', array(), bws_field_values_assemble_steps( array( 'src' => 'media,12' ) ) );
foreach ( array( 'media,12;refs,office', 'media,12;terms,category', 'media,12;rows,team', 'media,12;parent' ) as $wire ) {
	$steps = bws_field_values_assemble_steps( array( 'src' => $wire ) );
	eq( "$wire: the engine resolves nothing", array(), bws_run_traversal( array( array( 'kind' => 'post', 'id' => 12 ) ), $steps, function () { return array( 7 ); } ) );
	eq( "$wire: the wrapper's ref-steps refuse too", array(), bws_run_traversal( array( array( 'kind' => 'post', 'id' => 12 ) ), bws_wrapper_ref_steps( array( 'src' => $wire ) ), function () { return array( 7 ); } ) );
}
eq( 'post,<ID>;refs keeps its step (the rule is the media root\'s alone)', array( array( 'type' => 'refs', 'field' => 'office' ) ), bws_field_values_assemble_steps( array( 'src' => 'post,12;refs,office' ) ) );

// A {{join}} field and a {{table}} column take the same refusal: both read through the one compile.
// A join slot is resolved by bws_join_resolve_slot() over the text read; a table column's options
// feed bws_field_values_assemble_steps() (bws_table_callback()). `media,12` is the positive control.
require_once __DIR__ . '/../../includes/helpers/join-helpers.php';
require_once __DIR__ . '/../../includes/helpers/table-helpers.php';
require_once __DIR__ . '/../../includes/helpers/registration-helpers.php';
require_once __DIR__ . '/../../includes/helpers/try-slot-loop.php';
require_once __DIR__ . '/../../includes/tags/base-tags.php';
require_once __DIR__ . '/../../includes/tags/table-tags.php';
function bws_post_custom_text_core( $post_id, $options, $instance ) { return 'READ:' . $post_id; }
eq( 'join slot, positive control: media,<ID> reads', 'READ:12', bws_join_resolve_slot( array( 'src' => 'media,12', 'key' => 'k' ), null ) );
eq( 'join slot: media,<ID>;refs refuses', '', bws_join_resolve_slot( array( 'src' => 'media,12;refs,office', 'key' => 'k' ), null ) );
$col_ok  = bws_table_columns( array( 'A' => 'src(media,12);key(k)' ) );
$col_bad = bws_table_columns( array( 'A' => 'src(media,12;refs,office);key(k)' ) );
eq( 'table column, positive control: media,<ID> compiles to no steps', array(), bws_field_values_assemble_steps( $col_ok[0]['opts'] ) );
eq( 'table column: media,<ID>;refs yields the engine nothing', array(), bws_run_traversal( array( array( 'kind' => 'post', 'id' => 12 ) ), bws_field_values_assemble_steps( $col_bad[0]['opts'] ), function () { return array( 7 ); } ) );

// ── 3. The media item read ─────────────────────────────────────────────────────────────
function item( $id, array $options ) { return bws_media_item_image_core( $id, $options, null ); }

eq( 'image: as:url (default size)', 'https://example.test/img-12-full.jpg', item( 12, array() ) );
eq( 'image: as:url,medium', 'https://example.test/img-12-medium.jpg', item( 12, array( 'as' => 'url,medium' ) ) );
eq( 'image: as:id', '12', item( 12, array( 'as' => 'id' ) ) );
eq( 'image: as:alt', 'A sunset', item( 12, array( 'as' => 'alt' ) ) );
eq( 'image: as:title', 'Sunset', item( 12, array( 'as' => 'title' ) ) );
eq( 'image: as:caption', 'Golden hour', item( 12, array( 'as' => 'caption' ) ) );
eq( 'image: a mode with nothing to say states the fallback', 'FALLBACK(55)', item( 13, array( 'as' => 'alt', 'fallback' => 55 ) ) );
// The shared reader owns the `title` mode (#179): featured image, keyed field and fallback all read through it.
eq( 'shared reader: as:title is the attachment title, not the URL', 'Sunset', bws_get_attachment_data( 12, 'title' ) );
eq( 'shared reader: as:title on an image with no alt or caption', 'Bare', bws_get_attachment_data( 13, 'title' ) );
eq( 'shared reader: as:title on a non-attachment reads nothing', '', bws_get_attachment_data( 5, 'title' ) );
eq( 'keyed field holding an attachment id: as:title', 'Sunset', bws_process_meta_image_value( 12, 'title' ) );
eq( 'keyed field holding an ACF image array: as:title', 'Sunset', bws_process_meta_image_value( array( 'ID' => 12 ), 'title' ) );
eq( 'keyed field holding a dashicon: as:title stays empty', '', bws_process_meta_image_value( 'dashicons-star-filled', 'title' ) );
eq( 'use and key are ignored under a media root', 'https://example.test/img-12-full.jpg', item( 12, array( 'use' => 'key', 'key' => 'photo' ) ) );
eq( 'use:featured is ignored too', 'https://example.test/img-12-full.jpg', item( 12, array( 'use' => 'featured' ) ) );
eq( 'non-image with a thumbnail renders the thumbnail (url)', 'https://example.test/img-12-full.jpg', item( 21, array() ) );
eq( 'non-image with a thumbnail renders the thumbnail (id)', '12', item( 21, array( 'as' => 'id' ) ) );
eq( 'non-image without a thumbnail states the fallback', 'FALLBACK(55)', item( 20, array( 'fallback' => 55 ) ) );
eq( 'non-image without a thumbnail, no fallback, is empty', '', item( 20, array() ) );
eq( 'a non-attachment id never reads, states the fallback', 'FALLBACK(55)', item( 5, array( 'fallback' => 55 ) ) );

// ── 4. try_image slots: the REAL walk over the REAL image resolve seam (decision 6) ─────
// A media-rooted slot reads the item at every position; its `use`/`key` (stated, carried or
// `use(same)`) are never consulted. The gate half is try-slot-loop-test.php §L10.
require_once __DIR__ . '/../../includes/helpers/try-slot-loop.php';
require_once __DIR__ . '/../../includes/helpers/registration-helpers.php';
require_once __DIR__ . '/../../includes/tags/base-tags.php';

const CFG_IMAGE = array( 'per_slot_key' => true, 'per_slot_use' => true, 'no_key_uses' => array( 'featured' ), 'default_use' => 'key', 'collapse' => true );
function try_image( array $slots ): string {
	$opts = array();
	foreach ( array_values( $slots ) as $i => $wire ) {
		$opts[ array( 'A', 'B', 'C', 'D', 'E' )[ $i ] ] = $wire;
	}
	return bws_try_run_attempts( $opts, null, CFG_IMAGE, 'bws_base_image_resolve_value' )['value'];
}
$item12 = 'https://example.test/img-12-full.jpg';

eq( 'slot 1 media, no read stated', $item12, try_image( array( 'src(media,12)' ) ) );
eq( 'slot 2 media after a refusing slot 1, no read stated', $item12, try_image( array( 'src(media,999)', 'src(media,12)' ) ) );
eq( 'slot 2 media with use(same)', $item12, try_image( array( 'src(media,999)', 'src(media,12);use(same)' ) ) );
eq( 'slot 2 media with use(key), no key', $item12, try_image( array( 'src(media,999)', 'src(media,12);use(key)' ) ) );
eq( 'slot 2 media with use(featured)', $item12, try_image( array( 'src(media,999)', 'src(media,12);use(featured)' ) ) );
eq( 'slot 3 media after a keyed slot 1: the carried key is not consulted', $item12, try_image( array( 'key(photo)', 'src(media,999)', 'src(media,12)' ) ) );

echo "media-root: $pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
