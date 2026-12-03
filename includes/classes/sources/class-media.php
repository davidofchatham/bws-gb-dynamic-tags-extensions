<?php
/**
 * Media source - `media,<ID>` resolves to one attachment (FW-197).
 *
 * @package BWS_Dynamic_Tags
 * @since Unreleased
 */

namespace BWS\DynamicTags\Sources;

use BWS\DynamicTags\AbstractSource;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A DECLARING chain root whose argument is an attachment id, and whose resolution is a
 * post-kind source (an attachment IS a post). It resolves wherever it is hand-written, on
 * every tag; whether the editor offers it is is_selectable_root()'s separate question.
 *
 * NO STEP MAY FOLLOW IT. The compile refuses `media,<ID>;…` (BWS_FOLD_NO_STEP_ROOTS), so
 * "a media root is the item" has no exception. Only {{image}} reads the item itself (the
 * media item read, bws_media_item_image_core()); every other tag reads it as the post it is.
 */
class Media extends AbstractSource {

	public function get_source_key(): string {
		return 'media';
	}

	public function get_source_label(): string {
		return __( 'Specific Media Item', 'generateblocks' );
	}

	/**
	 * Offered in the editor (FW-197), in the tag families get_offering_families() names. The
	 * argument is an attachment id and the media-library picker is the control that fills it.
	 *
	 * @since Unreleased
	 * @return bool
	 */
	public function is_selectable_root(): bool {
		return true;
	}

	/**
	 * Only the image family reads a media item as itself; every other tag would offer a root
	 * that reads the attachment as a post, which the hand-written wire still does.
	 *
	 * @since Unreleased
	 * @return string[]
	 */
	public function get_offering_families(): array {
		return array( 'image' );
	}

	/**
	 * No ambient meaning: bare `media` is refused at the factory seam (ROOT_ARGLESS_REFUSE)
	 * before this runs, and nothing else asks.
	 *
	 * @since Unreleased
	 * @param array  $options  Tag options.
	 * @param object $instance Block instance.
	 * @return false
	 */
	public function resolve_id( array $options, $instance ) {
		return false;
	}

	/**
	 * `media,<ID>` — the argument, and it is required.
	 *
	 * @since Unreleased
	 * @return array
	 */
	public function get_root_argument(): array {
		return array(
			'label'   => __( 'Media', 'generateblocks' ),
			'control' => 'bws-media-picker',
			'argless' => \BWS\DynamicTags\SourceInterface::ROOT_ARGLESS_REFUSE,
		);
	}

	/**
	 * Resolve `media,<ID>` to that attachment, or to nothing.
	 *
	 * VERIFIED against the post store: an id that is not an attachment (a page, a deleted
	 * item) resolves nothing and is terminal, so it never becomes the ambient post.
	 * Digit validation is bws_strict_digit_id()'s (field-helpers.php), as for `post,<ID>`.
	 *
	 * @since Unreleased
	 * @param string $arg      Attachment id as authored.
	 * @param array  $options  Tag options.
	 * @param object $instance Block instance.
	 * @return int|false
	 */
	public function resolve_root_argument( string $arg, array $options, $instance ) {
		if ( ! function_exists( 'bws_strict_digit_id' ) || ! bws_strict_digit_id( $arg ) ) {
			return false;
		}
		$post = get_post( (int) $arg );
		return ( $post && 'attachment' === $post->post_type ) ? (int) $post->ID : false;
	}
}
