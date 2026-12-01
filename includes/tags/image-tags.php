<?php
/**
 * Image dynamic tag cores for GenerateBlocks.
 *
 * Shared read cores for the `image` base tag and its try_/term_ arms:
 * bws_featured_image_core() (use:featured) and bws_custom_image_core() (field key).
 * Callers resolve the entity via the L1 factory and pass the id in — these cores
 * never resolve a source themselves (SPEC §V1: no ambient get_the_ID() fallback).
 *
 * @package BWS_Dynamic_Tags
 * @since 1.0.0
 * @since 1.14.1 GB `generateblocks_dynamic_tag_id` filter removed (dead since
 *               1.14.0 deprecated-tag removal; unreachable for `image`).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BWS\DynamicTags\Admin\SettingsPage;

// ===============================================
// CORE FUNCTIONS
// ===============================================

/**
 * The tag's STATED fallback image, rendered — {{image}}'s half of the fallback emit.
 *
 * One owner for the cores' emit and for the two shells that emit it without a core
 * (bws_base_image_callback() on any empty value, the try_image shell after its attempts):
 * derive the media id and the `as`+size pair off the options, then hand them to
 * bws_handle_media_fallback(). A second copy of that derivation is how `as`/`size` drift
 * starts.
 *
 * The derivation is deliberately identical for both cores: the fallback image is a
 * property of the TAG, not of which read missed, so `use:featured` and a field key
 * land on the same picture.
 *
 * @since 1.17.0
 * @param array  $options  Tag options (fallback / id, as, size).
 * @param object $instance Block instance.
 * @return string Rendered fallback image, or '' when none is stated.
 */
function bws_image_stated_fallback( array $options, $instance ): string {
	$as = bws_parse_as_option( $options );
	return (string) bws_handle_media_fallback(
		$options['fallback'] ?? $options['id'] ?? '',
		$as['mode'],
		$as['size'],
		$options,
		$instance
	);
}

/**
 * Featured image core — shared by template-generated and legacy callbacks.
 *
 * @since 1.2.0
 * @param int|false $post_id  Resolved post ID.
 * @param array     $options  Tag options (as, size, id=fallback attachment).
 * @param object    $instance Block instance.
 * @return string
 */
function bws_featured_image_core( $post_id, $options, $instance ) {
	// as+size fold (FW-52): `as` may carry a `,<size>` arg; legacy `size:` falls back.
	$as          = bws_parse_as_option( $options );
	$return_type = $as['mode'];
	$image_size  = $as['size'];

	if ( $post_id ) {
		$featured_attachment_id = get_post_thumbnail_id( $post_id );

		if ( $featured_attachment_id ) {
			$result = bws_get_attachment_data( $featured_attachment_id, $return_type, $image_size );

			if ( ! empty( $result ) ) {
				return bws_gb_tag_output( $result, $options, $instance );
			}
		}
	}

	return bws_image_stated_fallback( $options, $instance );
}

/**
 * Custom image core — shared by template-generated and legacy callbacks.
 *
 * Accepts 'key' (template option name) with fallbacks to 'field_key' and 'meta_key' (legacy names).
 *
 * @since 1.2.0
 * @param int|false $post_id  Resolved post ID.
 * @param array     $options  Tag options (key/field_key/meta_key, as, size, id=fallback attachment).
 * @param object    $instance Block instance.
 * @return string
 */
function bws_custom_image_core( $post_id, $options, $instance ) {
	$field_key   = sanitize_text_field( $options['key'] ?? $options['field_key'] ?? $options['meta_key'] ?? '' );
	// as+size fold (FW-52): `as` may carry a `,<size>` arg; legacy `size:` falls back.
	$as          = bws_parse_as_option( $options );
	$return_type = $as['mode'];
	$image_size  = $as['size'];

	if ( empty( $field_key ) ) {
		return bws_image_stated_fallback( $options, $instance );
	}

	if ( ! bws_is_valid_meta_key( $field_key ) ) {
		return bws_gb_tag_output( '', $options, $instance );
	}

	// No id, no read, inside a query loop too (bws_read_field()).
	if ( $post_id ) {
		$result = bws_get_meta_image_data( $post_id, $field_key, $return_type, $image_size, $instance );

		if ( ! empty( $result ) ) {
			return bws_gb_tag_output( $result, $options, $instance );
		}
	}

	return bws_image_stated_fallback( $options, $instance );
}

/**
 * Media item core: what `{{image}}` renders for a `media,<ID>` root (FW-197).
 *
 * The item IS the read, so `use` and `key` are never consulted: an image attachment renders
 * itself, and a non-image attachment (audio and video can carry one) renders its own
 * thumbnail, if it has one. `as` picks the datum of whichever image that is. Any miss states
 * the fallback. The attachment is verified here as well as by the root, so a caller that
 * reaches this with a non-attachment id reads nothing.
 *
 * @since Unreleased
 * @param int    $attachment_id The attachment the root resolved.
 * @param array  $options       Tag options (as, fallback).
 * @param object $instance      Block instance.
 * @return string
 */
function bws_media_item_image_core( $attachment_id, $options, $instance ) {
	$as   = bws_parse_as_option( $options );
	$item = get_post( $attachment_id );

	if ( $item && 'attachment' === $item->post_type ) {
		$image_id = wp_attachment_is_image( $item->ID ) ? (int) $item->ID : (int) get_post_thumbnail_id( $item->ID );
		$image    = $image_id ? get_post( $image_id ) : null;

		if ( $image && 'attachment' === $image->post_type ) {
			// bws_get_attachment_data() has no `title` mode (it falls to the URL), so the title is read here.
			$result = 'title' === $as['mode']
				? (string) $image->post_title
				: bws_get_attachment_data( $image->ID, $as['mode'], $as['size'] );

			if ( ! empty( $result ) ) {
				return bws_gb_tag_output( $result, $options, $instance );
			}
		}
	}

	return bws_image_stated_fallback( $options, $instance );
}

/**
 * Repeater-ROW custom image core — the `meta_row` sibling of bws_custom_image_core() (FW-74).
 *
 * Takes the whole RESOLVED SOURCE rather than an entity id, for the reason
 * bws_row_custom_text_core() states: a repeater row has no id, it carries its own `row`
 * array. Its text twin is the shape to read this against.
 *
 * THE READ IS THE RAW SEAM, AND THAT IS THE WHOLE POINT OF THIS CORE. An image sub-field
 * arrives formatted by its own ACF return_format — an ARRAY for the default `array`
 * format, an int for `id`, a URL string for `url` — and bws_read_resolved_source()'s
 * string coercion drops the array outright. So this one asks
 * bws_read_resolved_source_value() and hands whatever comes back to
 * bws_process_meta_image_value(), which is already a pure processor over `mixed` and is
 * the SAME function the post route reaches through bws_get_meta_image_data(). One
 * return-format vocabulary, two source kinds.
 *
 * NO FALLBACK IS EMITTED HERE, unlike bws_custom_image_core(). A row is not an entity, so
 * there is no id to merge into $options for the fallback's own render, and the tag's
 * stated fallback is a property of the TAG rather than of which row missed — the base shell
 * emits it ONCE on an empty result (bws_base_image_callback()), which is what keeps a `rows`
 * chain's fallback behavior identical to the post route's.
 * Under try_ the question does not arise: the attempt walk strips `fallback` from the
 * options it evaluates with and the try_ shell emits it itself.
 *
 * @since 1.21.0
 * @param array  $source   Resolved source of kind `meta_row`.
 * @param array  $options  Tag options. 'key' is the sub-field name; `as` carries mode+size.
 * @param object $instance Block instance.
 * @return string
 */
function bws_row_custom_image_core( array $source, $options, $instance ) {
	$field_key = sanitize_text_field( $options['key'] ?? $options['field_key'] ?? $options['meta_key'] ?? '' );

	if ( '' === $field_key || ! bws_is_valid_meta_key( $field_key ) ) {
		return '';
	}

	$raw = bws_read_resolved_source_value( $source, $field_key, $instance );

	if ( ! $raw ) {
		return '';
	}

	// as+size fold (FW-52): `as` may carry a `,<size>` arg; legacy `size:` falls back.
	$as     = bws_parse_as_option( $options );
	$result = bws_process_meta_image_value( $raw, $as['mode'], $as['size'] );

	return '' === $result ? '' : bws_gb_tag_output( $result, $options, $instance );
}

/**
 * User custom image core — the `user` sibling of bws_term_custom_image_core().
 *
 * Reached through bws_base_user_analog_read( 'image' ), which the ambient seam
 * (bws_base_ambient_analog()) claims for the author archive. Same core under a
 * `{{try_image}}` slot, because the try_ family reads through the base resolve seam.
 *
 * THE READ IS bws_meta_handler_read_preserving_arrays(), the one the term image getter shares:
 * through GB's Meta_Handler (so GB's REST user-meta restriction applies), and scalar or array,
 * so every ACF image return format arrives. bws_process_meta_image_value() — the processor the
 * post, term and row routes share — turns it into `as`'s output.
 *
 * NO KEY, OR `use:featured`, READS NOTHING and emits the stated fallback alone: an author has
 * no featured image (the avatar analog is the open design call at FW-47). A keyed miss emits
 * the same fallback, as the post and term cores do.
 *
 * @since 1.21.0
 * @param int    $user_id  Resolved user ID.
 * @param array  $options  Tag options (key/field_key, as, fallback/id).
 * @param object $instance Block instance.
 * @return string
 */
function bws_user_custom_image_core( $user_id, $options, $instance ) {
	$field_key = sanitize_text_field( $options['key'] ?? $options['field_key'] ?? '' );

	if ( (int) $user_id > 0 && '' !== $field_key && 'featured' !== bws_use_effective( 'image', $options ) && bws_is_valid_meta_key( $field_key ) ) {
		$raw = bws_meta_handler_read_preserving_arrays( (int) $user_id, $field_key, 'get_user_meta' );
		if ( $raw ) {
			// as+size fold (FW-52): `as` may carry a `,<size>` arg; legacy `size:` falls back.
			$as     = bws_parse_as_option( $options );
			$result = bws_process_meta_image_value( $raw, $as['mode'], $as['size'] );
			if ( '' !== $result ) {
				return bws_gb_tag_output( $result, $options, $instance );
			}
		}
	}

	return bws_image_stated_fallback( $options, $instance );
}

