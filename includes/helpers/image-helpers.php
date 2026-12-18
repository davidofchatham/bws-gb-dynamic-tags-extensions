<?php
/**
 * Image processing helper functions.
 *
 * Shared functions for attachment data retrieval, meta image processing,
 * ACF icon picker support, dashicon handling, and media fallbacks.
 *
 * @package BWS_Dynamic_Tags
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registered image sizes as {value,label} option rows for the as+size composite.
 *
 * The `bws-as-size` control (assets/js/as-size-control.js) folds size INTO the
 * `as` value (`as:url,<size>`); this feeds its size dropdown, localized to JS.
 *
 * Labels come from WP's own media-modal source — apply_filters(
 * 'image_size_names_choose', ... ), which respects theme/plugin-registered custom
 * size labels (GB's native control ignored that filter and slug-munged instead).
 * Any registered-but-unlabeled size is backfilled from
 * get_intermediate_image_sizes() with title-cased slug. `full` is always present.
 *
 * @since 1.16.0
 * @return array List of array( 'value' => slug, 'label' => human ).
 */
if ( ! function_exists( 'bws_get_image_size_options' ) ) {
function bws_get_image_size_options() {
	$labels = apply_filters(
		'image_size_names_choose',
		array(
			'thumbnail'    => __( 'Thumbnail', 'generateblocks' ),
			'medium'       => __( 'Medium', 'generateblocks' ),
			'medium_large' => __( 'Medium Large', 'generateblocks' ),
			'large'        => __( 'Large', 'generateblocks' ),
			'full'         => __( 'Full Size', 'generateblocks' ),
		)
	);

	// Backfill any registered size with no label (theme/plugin sizes the filter omitted).
	foreach ( get_intermediate_image_sizes() as $slug ) {
		if ( ! isset( $labels[ $slug ] ) ) {
			$labels[ $slug ] = ucwords( str_replace( array( '-', '_' ), ' ', $slug ) );
		}
	}

	// `full` is not an intermediate size — guarantee it.
	if ( ! isset( $labels['full'] ) ) {
		$labels['full'] = __( 'Full Size', 'generateblocks' );
	}

	$options = array();
	foreach ( $labels as $value => $label ) {
		$options[] = array(
			'value' => $value,
			'label' => $label,
		);
	}

	return $options;
}
}

/**
 * Parse the folded `as` option into its return-mode and size argument.
 *
 * The as+size fold serializes size as a comma second slot on `as`'s value:
 * `as:url,medium` → url(medium). Nullary return modes (id/alt/title/caption) carry
 * no size argument. Size is consumed ONLY by the `url` mode (bws_get_attachment_data
 * touches $size in the url/default case only), so a size on a nullary mode is inert.
 *
 * Legacy fallback: pre-fold tags stored size in a separate `size:` option (GB's
 * native image-size control). When `as` carries no comma slot, the size falls back
 * to $options['size'] then 'full', so old saved tags still render at their size.
 * This fallback is the ONLY safety net for a tag the migration converter
 * (bws_migrate_image_as_size_fold() in deprecated-tags.php) never reaches — as+size
 * is Tag-Converter-ONLY by construction (see docs/gb-constraints.md §Reserved keys
 * are destructured…) — so it is not a removable shim.
 *
 * Separately, that converter's own `$nullary` list (id/alt/title/caption) is an
 * ALLOWLIST: an unrecognized `as` mode falls to the non-nullary branch and gets
 * coerced to the literal `url` mode string when folding a legacy size in, which
 * RESCUES the size (keeps it live) rather than silently dropping it.
 *
 * @since 1.16.0
 * @param array $options Tag options (reads `as` and legacy `size`).
 * @return array array( 'mode' => string, 'size' => string ) — mode defaults 'url', size 'full'.
 */
if ( ! function_exists( 'bws_parse_as_option' ) ) {
function bws_parse_as_option( $options ) {
	$raw  = $options['as'] ?? $options['return_type'] ?? 'url';
	$raw  = sanitize_text_field( (string) $raw );
	$bits = explode( ',', $raw, 2 );

	$mode = ( '' !== $bits[0] ) ? $bits[0] : 'url';
	$size = isset( $bits[1] ) && '' !== $bits[1]
		? $bits[1]
		: sanitize_text_field( $options['size'] ?? 'full' );

	return array(
		'mode' => $mode,
		'size' => $size,
	);
}
}

/**
 * Get attachment data by type.
 *
 * @since 1.0.0
 * @param int    $attachment_id Attachment ID.
 * @param string $return_type   Type of data to return (url, alt, id, caption, title).
 * @param string $size          Image size.
 * @return string Requested data.
 */
if ( ! function_exists( 'bws_get_attachment_data' ) ) {
function bws_get_attachment_data( $attachment_id, $return_type = 'url', $size = 'full' ) {
	$attachment = get_post( $attachment_id );

	if ( ! $attachment || 'attachment' !== $attachment->post_type ) {
		return '';
	}

	switch ( $return_type ) {
		case 'id':
			return (string) $attachment_id;

		// Alt and title usually land in an attribute; a caption may carry links.
		case 'alt':
			return esc_attr( (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) );

		case 'caption':
			return bws_sanitize_rich_content( (string) wp_get_attachment_caption( $attachment_id ) );

		case 'title':
			return esc_attr( (string) $attachment->post_title );

		case 'url':
		default:
			$image_data = wp_get_attachment_image_src( $attachment_id, $size );

			if ( ! $image_data || ! isset( $image_data[0] ) ) {
				return '';
			}

			return esc_url( $image_data[0] );
	}
}
}

/**
 * Get image data from meta field.
 *
 * @since 1.0.0
 * @param int    $post_id     Post ID.
 * @param string $meta_key    Meta key.
 * @param string $return_type Type of data to return.
 * @param string $size        Image size.
 * @param object $instance    Block instance.
 * @return string Requested data.
 */
if ( ! function_exists( 'bws_get_meta_image_data' ) ) {
function bws_get_meta_image_data( $post_id, $meta_key, $return_type = 'url', $size = 'full', $instance = null ) {
	// No id, no read, inside a query loop too (bws_read_field()).
	if ( ! $post_id || ! get_post( $post_id ) ) {
		return '';
	}

	// Every image-meta return format ACF and other providers use — the array ones
	// included. bws_read_field_preserving_arrays() owns how that read is made.
	$meta_value = bws_read_field_preserving_arrays( $meta_key, $instance, $post_id );

	if ( ! $meta_value ) {
		return '';
	}

	return bws_process_meta_image_value( $meta_value, $return_type, $size );
}
}

/**
 * Whether an image value has the shape of a URL: it names its own scheme (`https://...`), or is a
 * relative URL with a path (`/path`, `//host/path`). Plain text, a bare `/`, a value with no
 * scheme (`example.com/x.jpg`), and a `mailto:` link are not.
 *
 * Checked BEFORE esc_url_raw(), which puts http:// on any value with no colon, so plain text such
 * as `hello` would otherwise read as `http://hello`.
 *
 * @since Unreleased
 * @param mixed $url Candidate value.
 * @return bool
 */
if ( ! function_exists( 'bws_has_url_shape' ) ) {
function bws_has_url_shape( $url ) {
	return is_string( $url ) && (bool) preg_match( '#^([a-z][a-z0-9+.\-]*://|//[^/]+/.|/[^/\s?\#])#i', $url );
}
}

/**
 * Whether an image value is a URL: the shape of bws_has_url_shape(), and one FILTER_VALIDATE_URL
 * accepts. Non-ASCII characters are included, and so is a space (a stored URL may hold either).
 *
 * FILTER_VALIDATE_URL accepts ASCII only and wants a scheme and host, so it checks a stand-in.
 * Callers look up and print the original value: the media library stores it unencoded.
 *
 * @since Unreleased Accepts non-ASCII URLs (#200), relative URLs, and refuses plain text (#217).
 * @param mixed $url Candidate value.
 * @return bool
 */
if ( ! function_exists( 'bws_is_url_value' ) ) {
function bws_is_url_value( $url ) {
	if ( ! bws_has_url_shape( $url ) ) {
		return false;
	}

	$stand_in = str_replace( ' ', '%20', preg_replace( '/[^\x00-\x7F]+/', 'x', $url ) );

	// A relative URL has no scheme or host of its own: borrow them for the check.
	if ( 0 === strpos( $stand_in, '//' ) ) {
		$stand_in = 'http:' . $stand_in;
	} elseif ( '/' === $stand_in[0] ) {
		$stand_in = 'http://x' . $stand_in;
	}

	return (bool) filter_var( $stand_in, FILTER_VALIDATE_URL );
}
}

/**
 * Process meta value to extract image data.
 *
 * Handles diverse ACF/meta image formats: arrays (ACF image, icon picker),
 * numeric IDs, string URLs, and dashicons.
 *
 * @since 1.0.0
 * @param mixed  $meta_value  Meta value.
 * @param string $return_type Type of data to return.
 * @param string $size        Image size.
 * @return string Requested data.
 */
if ( ! function_exists( 'bws_process_meta_image_value' ) ) {
function bws_process_meta_image_value( $meta_value, $return_type = 'url', $size = 'full' ) {
	$attachment_id = null;

	if ( is_array( $meta_value ) ) {
		// ACF Icon Picker format.
		if ( isset( $meta_value['type'] ) && isset( $meta_value['value'] ) ) {
			return bws_process_acf_icon_picker( $meta_value, $return_type, $size );
		}
		// ACF Image field.
		elseif ( isset( $meta_value['ID'] ) && is_numeric( $meta_value['ID'] ) ) {
			$attachment_id = absint( $meta_value['ID'] );
		} elseif ( isset( $meta_value['id'] ) && is_numeric( $meta_value['id'] ) ) {
			$attachment_id = absint( $meta_value['id'] );
		} elseif ( isset( $meta_value['url'] ) && is_string( $meta_value['url'] ) ) {
			$attachment_id = bws_get_attachment_id_from_url( $meta_value['url'] );

			if ( ! $attachment_id && 'url' === $return_type && bws_is_url_value( $meta_value['url'] ) ) {
				return esc_url( $meta_value['url'] );
			}
		}
	} elseif ( is_numeric( $meta_value ) ) {
		$attachment_id = absint( $meta_value );
	} elseif ( is_string( $meta_value ) ) {
		$meta_value = trim( $meta_value );

		if ( strpos( $meta_value, 'dashicons-' ) === 0 ) {
			return bws_handle_dashicon_value( $meta_value, $return_type );
		}

		// esc_url_raw() can put http:// on plain text, so the shape is decided before it runs.
		$may_be_url = bws_has_url_shape( $meta_value );
		$meta_value = esc_url_raw( $meta_value );

		if ( $may_be_url && bws_is_url_value( $meta_value ) ) {
			$attachment_id = bws_get_attachment_id_from_url( $meta_value );

			if ( ! $attachment_id && 'url' === $return_type ) {
				return esc_url( $meta_value );
			}
		}
	}

	if ( ! $attachment_id ) {
		return '';
	}

	return bws_get_attachment_data( $attachment_id, $return_type, $size );
}
}

/**
 * Process ACF Icon Picker field data.
 *
 * @since 1.0.0
 * @param array  $icon_data   Icon picker data.
 * @param string $return_type Type of data to return.
 * @param string $size        Image size.
 * @return string Requested data.
 */
if ( ! function_exists( 'bws_process_acf_icon_picker' ) ) {
function bws_process_acf_icon_picker( $icon_data, $return_type = 'url', $size = 'full' ) {
	$icon_type  = $icon_data['type'] ?? '';
	$icon_value = $icon_data['value'] ?? '';

	switch ( $icon_type ) {
		case 'media_library':
		case 'url':
			$url = '';

			if ( is_array( $icon_value ) ) {
				if ( isset( $icon_value['url'] ) ) {
					$url = $icon_value['url'];
				} elseif ( isset( $icon_value['ID'] ) ) {
					return bws_get_attachment_data( absint( $icon_value['ID'] ), $return_type, $size );
				} elseif ( isset( $icon_value['id'] ) ) {
					return bws_get_attachment_data( absint( $icon_value['id'] ), $return_type, $size );
				}
			} elseif ( is_string( $icon_value ) ) {
				$url = $icon_value;
			}

			if ( bws_is_url_value( $url ) ) {
				$attachment_id = bws_get_attachment_id_from_url( $url );

				if ( $attachment_id ) {
					return bws_get_attachment_data( $attachment_id, $return_type, $size );
				} elseif ( 'url' === $return_type ) {
					return esc_url( $url );
				}
			}
			break;

		case 'dashicons':
			if ( is_string( $icon_value ) ) {
				return bws_handle_dashicon_value( $icon_value, $return_type );
			}
			break;
	}

	return '';
}
}

/**
 * Handle dashicon values.
 *
 * @since 1.0.0
 * @param string $dashicon_class Dashicon class.
 * @param string $return_type    Type of data to return.
 * @return string Requested data.
 */
if ( ! function_exists( 'bws_handle_dashicon_value' ) ) {
function bws_handle_dashicon_value( $dashicon_class, $return_type = 'url' ) {
	$dashicon_class = sanitize_html_class( $dashicon_class );

	switch ( $return_type ) {
		case 'alt':
			$alt_text = str_replace( array( 'dashicons-', '-' ), array( '', ' ' ), $dashicon_class );
			return ucwords( trim( $alt_text ) );

		case 'caption':
			$caption = str_replace( array( 'dashicons-', '-' ), array( 'Dashicon: ', ' ' ), $dashicon_class );
			return ucwords( trim( $caption ) );

		case 'url':
		case 'id':
		default:
			return '';
	}
}
}

/**
 * Get attachment ID from URL.
 *
 * @since 1.0.0
 * @param string $url Image URL.
 * @return int|false Attachment ID or false.
 */
if ( ! function_exists( 'bws_get_attachment_id_from_url' ) ) {
function bws_get_attachment_id_from_url( $url ) {
	if ( ! bws_is_url_value( $url ) ) {
		return false;
	}

	// A relative URL is looked up as the site's own (attachment_url_to_postid() needs an absolute one).
	$home = wp_parse_url( home_url() );
	if ( 0 === strpos( $url, '//' ) ) {
		$url = $home['scheme'] . ':' . $url;
	} elseif ( '/' === $url[0] ) {
		$url = $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . $url;
	}

	// Security: same domain only.
	$site_url       = wp_parse_url( home_url(), PHP_URL_HOST );
	$image_url_host = wp_parse_url( $url, PHP_URL_HOST );

	if ( $site_url !== $image_url_host ) {
		return false;
	}

	// As written first. The media library stores a filename unencoded, so a percent-encoded URL
	// is tried decoded too (only when it has a `%`, which costs a query only then).
	$candidates = array( $url );
	if ( false !== strpos( $url, '%' ) ) {
		$candidates[] = rawurldecode( $url );
	}

	foreach ( $candidates as $candidate ) {
		// Try WordPress core function.
		$attachment_id = attachment_url_to_postid( $candidate );

		if ( $attachment_id ) {
			return $attachment_id;
		}

		// Try without size suffix.
		$url_without_size = preg_replace( '/-\d+x\d+(?=\.(jpg|jpeg|png|gif|webp|svg)$)/i', '', $candidate );

		if ( $url_without_size !== $candidate ) {
			$attachment_id = attachment_url_to_postid( $url_without_size );

			if ( $attachment_id ) {
				return $attachment_id;
			}
		}
	}

	return false;
}
}

/**
 * Whether a `fallback` value is in the `media…` shape, well formed or not: THE one test of that
 * shape, so the reader, the migration and its skip report cannot disagree about it.
 *
 * @since 1.26.0
 * @param mixed $fallback The stored `fallback` value.
 * @return bool
 */
if ( ! function_exists( 'bws_fallback_is_media_shape' ) ) {
function bws_fallback_is_media_shape( $fallback ): bool {
	return is_string( $fallback ) && 0 === strpos( $fallback, 'media' );
}
}

/**
 * Read a `fallback` value into an attachment id.
 *
 * THE reader for the three shapes the option can hold: `media,<ID>` (what the picker writes,
 * the only shape authored now), a bare attachment id (written 1.7.3 to now), and a URL
 * (pre-1.7.3). The last two are read forever so stored content never breaks. A `media,` value
 * that is not `media,<digits>` is malformed and reads nothing; it never falls through to the
 * URL lookup.
 *
 * @since 1.26.0
 * @param mixed $fallback     The stored `fallback` value.
 * @param bool  $resolve_urls False skips the URL lookup (a database query), for a caller that
 *                            only names the attachment, such as the editor preview.
 * @return int Attachment id, or 0 when the value names none.
 */
if ( ! function_exists( 'bws_media_fallback_id' ) ) {
function bws_media_fallback_id( $fallback, $resolve_urls = true ) {
	if ( bws_fallback_is_media_shape( $fallback ) ) {
		return preg_match( '/^media,(\d+)$/', $fallback, $m ) ? absint( $m[1] ) : 0;
	}
	if ( is_numeric( $fallback ) ) {
		return absint( $fallback );
	}
	return ( $fallback && $resolve_urls ) ? (int) bws_get_attachment_id_from_url( $fallback ) : 0;
}
}

/**
 * Handle media fallback from the media selector UI.
 *
 * @since 1.0.0
 * @param mixed  $fallback Fallback value: `media,<ID>`, a bare attachment ID, or a URL (see bws_media_fallback_id()).
 * @param string $return_type       Type of data to return.
 * @param string $image_size        Image size.
 * @param array  $options           Tag options.
 * @param object $instance          Block instance.
 * @return string
 */
if ( ! function_exists( 'bws_handle_media_fallback' ) ) {
function bws_handle_media_fallback( $fallback, $return_type, $image_size, $options, $instance ) {
	if ( $fallback ) {
		$id = bws_media_fallback_id( $fallback );

		if ( $id ) {
			$result = bws_get_attachment_data( $id, $return_type, $image_size );

			if ( ! empty( $result ) ) {
				return bws_gb_tag_output( $result, $options, $instance );
			}
		}
	}

	return bws_gb_tag_output( '', $options, $instance );
}
}
