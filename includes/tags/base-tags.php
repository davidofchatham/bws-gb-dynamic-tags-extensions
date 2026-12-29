<?php
/**
 * Base (source-agnostic) dynamic tag registrations.
 *
 * Registers one GB tag per content template. The read target (source + key) is
 * selected at render time via the `src`/`ref`/`srcTermIn` options, not at
 * registration time.
 *
 * Registered tags: text, content, title, permalink, image, datetime, datetime_single, datetime_range
 *
 * Resolution (traversal pipeline, NOT source classes):
 *   L1 base source — `bws_resolve_base_source()` (traversal-pipeline.php): a known-shape
 *     query-loop item → ambient term → current post, or explicit `src:site` / registry
 *     source. An item of any OTHER shape ENDS the precedence: the read is refused (that
 *     function's step 2e owns why). `$post` / get_the_ID() is NEVER an ambient fallback.
 *   L1 steps — the compiled chain, run through `bws_run_traversal()`.
 *   L2 read — by resolved-source KIND (post → post cores / bws_read_field, term → term
 *     cores / bws_read_term_field, site → option read).
 *
 * The N×M source classes (RelatedPost etc.) resolve only the deprecated tag wrappers.
 *
 * Term-ambient: a bare base tag on a term archive reads the TERM analog via
 * bws_base_term_analog_read().
 *
 * @package BWS_Dynamic_Tags
 * @since 1.6.0
 * @since 1.14.0 Resolution moved to the traversal pipeline.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BWS\DynamicTags\SourceRegistry;
use BWS\DynamicTags\TagTemplateRegistry;

/**
 * Register all base dynamic tags.
 *
 * @since 1.6.0
 */
function bws_register_base_tags(): void {
	if ( ! class_exists( 'GenerateBlocks_Register_Dynamic_Tag' ) ) {
		return;
	}

	static $registered = false;
	if ( $registered ) {
		return;
	}
	$registered = true;

	// Base tags author their source as a CHAIN (see bws_build_src_chain_option()).
	$source_opt     = bws_build_src_chain_option();
	// Same control with the collapsing capability (ADR 0007), for content/permalink/image:
	// the editor hides the per-step limit their render ignores.
	$source_opt_fu  = bws_build_src_chain_option( array( 'takes_first_usable' => true ) );
	// {{image}} alone offers the media root (SourceInterface::get_offering_families()).
	$source_opt_img = bws_build_src_chain_option( array( 'takes_first_usable' => true, 'family' => 'image' ) );
	// FANNING ADVISORY for the collapsing tags, at the end of the source group. The
	// control (src-chain-control.js) owns when it shows; the COPY lives here. Not on the
	// field note: fanning is the CHAIN's property, not a field's. Never serialized.
	$fan_advisory = array(
		'srcFanNote' => array(
			'type' => 'bws-fanning-advisory',
			'help' => __( 'This source configuration can match more than one item. Only the first item is read.', 'generateblocks' ),
		),
	);
	$traversal_opts = bws_base_traversal_options();
	// One field-option LEAF per tag with a read axis; consumers compose, never redefine.
	$text_field     = bws_get_text_field_options();
	$content_field  = bws_get_content_field_options();
	$image_field    = bws_get_image_field_options();

	// =========================================================
	// text — ACF/meta field or entity title; supports_list
	// =========================================================

	bws_gb_register_tag( array(
		'title'       => __( 'Text (meta/option fields, titles/names, fixed input)', 'generateblocks' ),
		'tag'         => 'text',
		'type'        => 'cross-source',
		'supports'    => array(),
		// The picker text mirrors the README tag overview's "Description" cell (tag-description-test.php pins it).
		'description' => __( 'Get text from a meta or option field, fixed text, or any title or name the Title/Name tag can return.', 'generateblocks' ),
		// Canonical CONTROL order: source → format → link → fallback (no format group).
		// Within source: src → ref → srcTermIn → sep → use → key (sep first: list length
		// is a source property). A stored `limit` ranks before sep (serialization-order.php).
		'options'     => bws_prepare_registration_options( array_merge(
			$source_opt,
			$traversal_opts,
			array(
				// NO TAG-LEVEL `limit` CONTROL: a limit is stated where the source is, so
				// each chain step carries its own. A tag-level one would slice the flattened
				// walk at positions set by fan-out widths the author can't see. Unregistered
				// outright (the mount migrator chains flat wire before the panel paints).
				//
				// The VALUE is still read (`bws_clamp_limit`): unmigrated flat wire and
				// hand-edited wire still render it — removing a control never removes an
				// option (ADR 0004).
				//
				// `sep` STAYS (with `chain_fans`): it joins printed output, whatever the
				// source spelling.
				'sep'      => array(
					'type'        => 'text',
					'label'       => __( 'Result Separator', 'generateblocks' ),
					'help'        => __( 'Text to place between results. Default is a comma and a space.', 'generateblocks' ),
					'placeholder' => ', ',
					'show_if_any' => array( 'srcTermIn' => 'not_empty', 'src' => array( 'ref', 'chain_fans' ) ),
				),
				// use/key/fixed from the text FIELD LEAF; show_if is the caller's overlay.
				'use'      => $text_field['use'],
				'key'      => array_merge(
					$text_field['key'],
					array(
						// Hidden for title and fixed. Under src:site, key-mode reads a
						// wp_options key (tagline: GB {{site_tagline}} or key:blogdescription).
						'show_if' => array( 'use' => 'not_in:title,fixed' ),
					)
				),
				'fixed'    => array_merge(
					$text_field['fixed'],
					array( 'show_if' => array( 'use' => 'fixed' ) )
				),
			),
			function_exists( 'bws_get_link_options' ) ? bws_get_link_options() : array(),
			array(
				'fallback' => array(
					'type'  => 'text',
					'label' => __( 'Fallback Text', 'generateblocks' ),
					'help'  => __( 'Text to display if the field is empty or not found.', 'generateblocks' ),
				),
			)
		) ),
		'return'      => 'bws_base_text_callback',
	) );

	// =========================================================
	// content — post content, excerpt, or WYSIWYG field
	// =========================================================

	bws_gb_register_tag( array(
		'title'       => __( 'Content (posts/terms, excerpts, meta/option fields, bios)', 'generateblocks' ),
		'tag'         => 'content',
		'type'        => 'cross-source',
		'supports'    => array(),
		// Like {{table}}, the output is block-level markup, so the host element must be a block
		// container. The description spells angle brackets out (tag-description-test.php owns why).
		'description' => __( 'Get post content or excerpt, term description, a rich-text meta field, user bio, post type description, or GeneratePress\'s 404 text. Always prints block-level markup, so put it in a div or other block container.', 'generateblocks' ),
		'options'     => bws_prepare_registration_options( array_merge(
			$source_opt_fu,
			$traversal_opts,
			$fan_advisory,
			array(
				// use/key from the content FIELD LEAF; show_if is the caller's overlay.
				'use'      => $content_field['use'],
				'key'      => array_merge(
					$content_field['key'],
					array(
						// Under src:site, use:key reads a wp_options value (rich render);
						// default use:content → '' (site has no content analog).
						'show_if' => array(
							'use' => 'key',
						),
					)
				),
				'fallback' => array(
					'type'  => 'text',
					'label' => __( 'Fallback Text', 'generateblocks' ),
					'help'  => __( 'Text to display if content is empty or not found.', 'generateblocks' ),
				),
			)
		) ),
		'return'      => 'bws_base_content_callback',
	) );

	// =========================================================
	// title — entity title/name; source traversal + srcTerm
	// =========================================================

	bws_gb_register_tag( array(
		'title'       => __( 'Title/Name (posts, terms, users, archives, site)', 'generateblocks' ),
		'tag'         => 'title',
		'type'        => 'cross-source',
		'supports'    => array(),
		'description' => __( 'Get a post title, term name, user name, archive label, search or 404 heading, or the site name.', 'generateblocks' ),
		'options'     => bws_prepare_registration_options( array_merge(
			$source_opt,
			$traversal_opts,
			array(
				// NO TAG-LEVEL `limit` control — see {{text}} above.
				'sep' => array(
					'type'        => 'text',
					'label'       => __( 'Separator', 'generateblocks' ),
					'help'        => __( 'Text to place between results. Default is a comma and a space.', 'generateblocks' ),
					'placeholder' => ', ',
					'show_if_any' => array( 'srcTermIn' => 'not_empty', 'src' => array( 'ref', 'chain_fans' ) ),
				),
			),
			function_exists( 'bws_get_link_options' ) ? bws_get_link_options() : array()
		) ),
		'return'      => 'bws_base_title_callback',
	) );

	// =========================================================
	// permalink — post/entity URL; source traversal + srcTerm
	// =========================================================

	bws_gb_register_tag( array(
		'title'       => __( 'Permalink (posts, terms, site)', 'generateblocks' ),
		'tag'         => 'permalink',
		'type'        => 'cross-source',
		'supports'    => array(),
		'description' => __( 'Get the link to a post or term, or to the site.', 'generateblocks' ),
		// No `key`: permalink is the entity's own URL. {{permalink src:site}} → home_url();
		// URL-valued options via {{text src:site|key:...}}.
		'options'     => bws_prepare_registration_options( array_merge(
			$source_opt_fu,
			$traversal_opts,
			$fan_advisory
		) ),
		'return'      => 'bws_base_permalink_callback',
	) );

	// =========================================================
	// image — custom field or featured image.
	// `as` = folded return-mode + size (bws-as-size), always serialized; GB's native
	// image-size support is DROPPED (docs/tag-reference.md §`as` serialization opt-out).
	// `fallback`: image-tag-controls.js. `use` hidden under srcTerm (no featured image).
	// =========================================================

	bws_gb_register_tag( array(
		'title'       => __( 'Image (meta/option fields, featured image, site logo, media)', 'generateblocks' ),
		'tag'         => 'image',
		'type'        => 'cross-source',
		'supports'    => array(),
		'description' => __( 'Get an image from a meta or option field, the post featured image, the site logo, or a media library item you pick, with full return options (URL, alt text, etc.) and a fallback image picker.', 'generateblocks' ),
		// Canonical CONTROL order: source → format → link(none) → fallback. `as` is FORMAT:
		// control-LATE, serialize-EARLY (the normalizer lifts it to the front).
		'options'     => bws_prepare_registration_options( array_merge(
			$source_opt_img,
			$traversal_opts,
			$fan_advisory,
			array(
				// use/key from the image FIELD LEAF; both show_if are the caller's overlay.
				'use'      => array_merge(
					$image_field['use'],
					array( 'show_if' => array(
						'srcTermIn' => 'empty',
						// Hidden under a root whose item IS the read (a media item).
						'src'       => 'not_chain_root:' . implode( ',', BWS_FOLD_FIXED_READ_ROOTS ),
					) )
				),
				'key'      => array_merge(
					$image_field['key'],
					array(
						// Hidden for use:featured (under src:site → site logo), and under a fixed-read root.
						'show_if' => array(
							'use' => 'not:featured',
							'src' => 'not_chain_root:' . implode( ',', BWS_FOLD_FIXED_READ_ROOTS ),
						),
					)
				),
				// `default` IS the always-serialize mechanism — never drop it: GB seeds
				// extraTagParams from non-empty defaults at tag-SELECT time
				// (DynamicTagSelect.jsx `updateDynamicTag`); the composite writes on CHANGE
				// only, and writing on mount would make opening a tag edit it. GB doesn't
				// validate defaults against the rows, so `url,full` seeds fine.
				'as'       => array(
					'type'    => 'bws-as-size',
					'label'   => __( 'Return As', 'generateblocks' ),
					'default' => 'url,full',
					'options' => array(
						array( 'value' => 'url',     'label' => __( 'URL', 'generateblocks' ) ),
						array( 'value' => 'id',      'label' => __( 'ID', 'generateblocks' ) ),
						array( 'value' => 'title',   'label' => __( 'Image Title', 'generateblocks' ) ),
						array( 'value' => 'alt',     'label' => __( 'Alt Text', 'generateblocks' ) ),
						array( 'value' => 'caption', 'label' => __( 'Caption', 'generateblocks' ) ),
					),
				),
				'fallback' => array(
					'type'  => 'bws-media-picker',
					'label' => __( 'Fallback Image', 'generateblocks' ),
				),
			)
		) ),
		'return'      => 'bws_base_image_callback',
	) );

	// =========================================================
	// datetime — one tag for a single date/time and a range (FW-81); the mode is derived
	// from `key` (see bws_normalize_datetime_options()). Registered at datetime_single's
	// slot in the order, ahead of the two old tags it replaces.
	// =========================================================

	bws_gb_register_tag( array(
		'title'       => __( 'Format Date/Time (meta/option fields, post dates, current time)', 'generateblocks' ),
		'tag'         => 'datetime',
		'type'        => 'cross-source',
		'supports'    => array(),
		'description' => __( 'Format a date and time, or a start and end range, from custom fields, a post\'s published or modified date, or the current time. By default it hides midnight times and the current year.', 'generateblocks' ),
		'options'     => bws_prepare_registration_options( bws_get_base_datetime_options() ),
		'return'      => 'bws_base_datetime_callback',
	) );

	// =========================================================
	// datetime_single — single date/time field(s) with mode switch. Hidden from the picker
	// (FW-81), still registered so stored content renders; the type:'tag' entry that declares
	// it deprecated is in bws_register_deprecated_tags().
	// =========================================================

	bws_gb_register_tag( array(
		'title'       => __( 'Date/Time', 'generateblocks' ),
		'tag'         => 'datetime_single',
		'type'        => 'cross-source',
		'hidden'      => true,
		'supports'    => array(),
		'description' => __( 'Format a date and time from a combined field or from separate date and time fields. By default it hides midnight times and the current year. Sources with several results can show a list of dates.', 'generateblocks' ),
		'options'     => bws_prepare_registration_options( bws_get_base_datetime_single_options() ),
		'return'      => 'bws_base_datetime_single_callback',
	) );

	// =========================================================
	// datetime_range — start/end date/time range with mode switch
	// =========================================================

	bws_gb_register_tag( array(
		'title'       => __( 'Date/Time Range', 'generateblocks' ),
		'tag'         => 'datetime_range',
		'type'        => 'cross-source',
		'hidden'      => true,
		'supports'    => array(),
		'description' => __( 'Format a date and time range from separate start and end fields, like the Date/Time tag does. In a list of ranges, the result separator goes between whole ranges and the range separator between each start and end.', 'generateblocks' ),
		'options'     => bws_prepare_registration_options( bws_get_base_datetime_range_options() ),
		'return'      => 'bws_base_datetime_range_callback',
	) );

	// =========================================================
	// join — standalone COMBINING tag. Up to BWS_JOIN_MAX_SLOTS `text` reads as slots,
	// non-empty values assembled into ONE string (separator or template mode).
	// =========================================================

	bws_gb_register_tag( array(
		'title'       => __( 'Join Text (meta/option fields, titles/names, fixed input)', 'generateblocks' ),
		'tag'         => 'join',
		'type'        => 'cross-source',
		'supports'    => array(),
		'description' => __( 'Combine up to 10 text fields (meta or option, fixed text, and title or name) into one string, by separator or format template.', 'generateblocks' ),
		'options'     => bws_prepare_registration_options( bws_get_join_options() ),
		'return'      => 'bws_join_callback',
	) );

	// =========================================================
	// Register the base template descriptors.
	//
	// Stored in TagTemplateRegistry::$modifier_templates; consumed by
	// generate_base_try_tags() and (via get_modifier_templates()) the converter's
	// per-template migration entries.
	//
	// 'leading_options' — Group 1 options (as, size, format, etc.) prepended before slots in try_ tags.
	// 'options'         — template-specific options; for try_ tags, keys matching leading_options are
	//                     stripped so they don't appear twice; remaining keys become Group 3 trailing.
	// 'resolve_fn'      — the base tag's own resolve seam; every try_ attempt reads
	//                     through it, inheriting whatever the base read gains.
	// =========================================================

	TagTemplateRegistry::register_modifier_template( array(
		'key'                   => 'text',
		'title'                 => __( 'Text (meta/option fields, titles/names, fixed input)', 'generateblocks' ),
		'supports_link_wrap'    => true,
		'options'               => array_merge(
			// Same LEAF as base {{text}}. No LITERAL `show_if`: try_ derives it from
			// try_use_no_key_values below.
			$text_field,
			array(
				'fallback' => array(
					'type'  => 'text',
					'label' => __( 'Fallback Text', 'generateblocks' ),
					'help'  => __( 'Text to display if the field is empty or not found.', 'generateblocks' ),
				),
			)
		),
		'resolve_fn'            => 'bws_base_text_resolve_value',
		'try_allow_site_slot'   => true,
		'supports_try'          => true,
		'try_per_slot_key'      => true,
		'try_per_slot_use'      => true,
		'try_use_no_key_values' => array( 'title', 'fixed' ),
		'try_list_options'      => true,
		'is_image'              => false,
	) );

	TagTemplateRegistry::register_modifier_template( array(
		'key'                   => 'content',
		'title'                 => __( 'Content (posts/terms, excerpts, meta/option fields, bios)', 'generateblocks' ),
		'options'               => array_merge(
			// Same LEAF as base {{content}}; no LITERAL `show_if` (as text).
			$content_field,
			array(
				'fallback' => array(
					'type'  => 'text',
					'label' => __( 'Fallback Text', 'generateblocks' ),
					'help'  => __( 'Text to display if content is empty.', 'generateblocks' ),
				),
			)
		),
		'resolve_fn'            => 'bws_base_content_resolve_value',
		'try_allow_site_slot'   => true,
		'supports_try'          => true,
		'try_per_slot_key'      => true,
		'try_per_slot_use'      => true,
		'try_use_no_key_values' => array( 'content', 'excerpt' ),
		'is_image'              => false,
		'takes_first_usable'    => true,
	) );

	TagTemplateRegistry::register_modifier_template( array(
		'key'                => 'title',
		'title'              => __( 'Title/Name (posts, terms, users, archives, site)', 'generateblocks' ),
		'supports_link_wrap' => true,
		'options'            => array(),
		'resolve_fn'   => 'bws_base_title_resolve_value',
		'try_allow_site_slot' => true,
		'supports_try' => true,
		'try_list_options' => true,
		'is_image'     => false,
	) );

	TagTemplateRegistry::register_modifier_template( array(
		'key'          => 'permalink',
		'title'        => __( 'Permalink (posts, terms, site)', 'generateblocks' ),
		'options'      => array(),
		'resolve_fn'   => 'bws_base_permalink_resolve_value',
		'try_allow_site_slot' => true,
		'supports_try' => true,
		'is_image'     => false,
		'takes_first_usable' => true,
	) );

	// image: generate_base_try_tags(): 'leading_options' (as, size) → slots → trailing from 'options' minus leading/per-slot keys.
	// 'use' kept in 'options' so generate_base_try_tags() reads its options for per-slot use selectors.
	TagTemplateRegistry::register_modifier_template( array(
		'key'                   => 'image',
		'title'                 => __( 'Image (meta/option fields, featured image, site logo, media)', 'generateblocks' ),
		'leading_options'       => array(
			// `default` is load-bearing — see the base {{image}} registration.
			'as' => array(
				'type'    => 'bws-as-size',
				'label'   => __( 'Return As', 'generateblocks' ),
				'default' => 'url,full',
				'options' => array(
					array( 'value' => 'url',     'label' => __( 'URL', 'generateblocks' ) ),
					array( 'value' => 'id',      'label' => __( 'ID', 'generateblocks' ) ),
					array( 'value' => 'title',   'label' => __( 'Image Title', 'generateblocks' ) ),
					array( 'value' => 'alt',     'label' => __( 'Alt Text', 'generateblocks' ) ),
					array( 'value' => 'caption', 'label' => __( 'Caption', 'generateblocks' ) ),
				),
			),
		),
		'options'               => array(
			'as'       => array(
				'type'    => 'bws-as-size',
				'label'   => __( 'Return As', 'generateblocks' ),
				'default' => 'url,full',
				'options' => array(
					array( 'value' => 'url',     'label' => __( 'URL', 'generateblocks' ) ),
					array( 'value' => 'id',      'label' => __( 'ID', 'generateblocks' ) ),
					array( 'value' => 'title',   'label' => __( 'Image Title', 'generateblocks' ) ),
					array( 'value' => 'alt',     'label' => __( 'Alt Text', 'generateblocks' ) ),
					array( 'value' => 'caption', 'label' => __( 'Caption', 'generateblocks' ) ),
				),
			),
			// Same LEAF as base {{image}}; no literal `show_if` (as text).
			'use'      => $image_field['use'],
			'key'      => $image_field['key'],
			'fallback' => array(
				'type'  => 'bws-media-picker',
				'label' => __( 'Fallback Image', 'generateblocks' ),
			),
		),
		'resolve_fn'            => 'bws_base_image_resolve_value',
		'try_allow_site_slot'   => true,
		'supports_try'          => true,
		'try_per_slot_key'      => true,
		'try_per_slot_use'      => true,
		'try_use_no_key_values' => array( 'featured' ),
		'is_image'              => true,
		'takes_first_usable'    => true,
	) );

	// try_datetime (FW-81, FW-193): the merged tag's template. Its resolve seam is the base tag's,
	// with the mode derived from the options (`null`), so an attempt reads as `{{datetime}}` does.
	// `try_per_slot_reads`: every slot carries its own whole read (`key(...)` / `use(...)`), so the
	// template registers no tag-level `key` or `use` (bws_get_datetime_template_options()).
	TagTemplateRegistry::register_modifier_template( array(
		'key'                => 'datetime',
		'title'              => __( 'Format Date/Time (meta/option fields, post dates, current time)', 'generateblocks' ),
		'supports_link_wrap' => true,
		'leading_options'    => bws_get_datetime_range_leading_options( bws_datetime_range_sep_reveal_slots() ),
		'options'            => bws_get_datetime_template_options(),
		'resolve_fn'         => static fn( array $opts, $inst ): array => bws_base_datetime_resolve_value( $opts, $inst, null ),
		'try_allow_site_slot' => true,
		'try_per_slot_reads' => true,
		'supports_try'       => true,
		'is_image'           => false,
	) );

	TagTemplateRegistry::register_modifier_template( array(
		'key'                => 'datetime_single',
		'hidden'             => true,
		'title'              => __( 'Date/Time', 'generateblocks' ),
		'supports_link_wrap' => true,
		'leading_options'    => function_exists( 'bws_get_datetime_single_leading_options' )
			? bws_get_datetime_single_leading_options()
			: array(),
		'options'         => function_exists( 'bws_get_datetime_single_template_options' )
			? bws_get_datetime_single_template_options()
			: array(),
		'resolve_fn'   => static fn( array $opts, $inst ): array => bws_base_datetime_resolve_value( $opts, $inst, false ),
		'try_allow_site_slot' => true,
		'supports_try' => true,
		'is_image'     => false,
	) );

	TagTemplateRegistry::register_modifier_template( array(
		'key'                => 'datetime_range',
		'hidden'             => true,
		'title'              => __( 'Date/Time Range', 'generateblocks' ),
		'supports_link_wrap' => true,
		'leading_options'    => function_exists( 'bws_get_datetime_range_leading_options' )
			? bws_get_datetime_range_leading_options()
			: array(),
		'options'         => function_exists( 'bws_get_datetime_range_template_options' )
			? bws_get_datetime_range_template_options()
			: array(),
		'resolve_fn'   => static fn( array $opts, $inst ): array => bws_base_datetime_resolve_value( $opts, $inst, true ),
		'try_allow_site_slot' => true,
		'supports_try' => true,
		'is_image'     => false,
	) );

	// Email/phone TEMPLATES register before try_ generation so try_email/try_phone come
	// from the shared machinery. Standalone {{email}}/{{phone}} register separately.
	if ( function_exists( 'bws_register_email_template' ) ) {
		bws_register_email_template();
	}
	if ( function_exists( 'bws_register_phone_template' ) ) {
		bws_register_phone_template();
	}

}

// ===============================================
// CALLBACKS
// ===============================================

/**
 * Resolve the `text` base tag's VALUE — the full read path minus link-wrap
 * and preview fallback.
 *
 * Resolves entity via `source`, applies srcTerm step when set, then
 * dispatches to the appropriate core function based on `use`:
 *
 * srcTerm + use unset   → bws_term_custom_text_core() (per-term; limit/sep applied)
 * srcTerm + use:title   → bws_term_title_core()        (per-term; limit/sep applied)
 * post    + use unset   → bws_post_custom_text_core()
 * post    + use:title   → bws_post_title_core()
 * rows    + use unset   → bws_row_custom_text_core()  (per-row; limit/sep applied)
 * rows    + use:title   → '' (analogs refuse on a row — it is not an entity)
 * any     + use:fixed   → bws_fixed_text_read() once per resolved source (FW-141)
 *
 * Every arm forks `use` through the try_ dispatchers (bws_try_text_*_dispatch): one
 * owner per source kind.
 *
 * ABSORB INVARIANT: the value stays byte-equivalent to {{text}} before link-wrap —
 * src:site arm, list modes (sep/limit), '0' preserved (hooks.php maps it downstream;
 * no emptiness re-decision here). Other tags absorb the text read here, so any text
 * read change lands here, never in a caller's copy.
 *
 * @since 1.14.1 Extracted from bws_base_text_callback().
 * @since 1.16.0 List branches ride bws_collect_value_list.
 * @since 1.21.0 The `meta_row` list branch.
 * @since 1.26.0 `key` narrowed to its first read, bws_text_first_read_options().
 *
 * @param array $options  Tag options.
 * @param mixed $instance GB tag instance.
 * @return array{value:string, link_id:int, link_type:string, read_identities?:array} link_id
 *                        0 = the caller must not link-wrap the VALUE: either there is no
 *                        entity, or a list arm already wrapped per item. An empty value
 *                        also carries `read_identities` (bws_with_read_identities()).
 */
function bws_base_text_resolve_value( array $options, $instance, ?array $bound = null ): array {
	// A datetime-shaped `key` reads its first field only (bws_text_first_read_options()).
	$options = bws_text_first_read_options( $options );

	// L1 — the source read steps, once (bws_base_read_source() owns their order).
	$read = bws_base_read_source( $options, $instance, array( 'meta_row', 'user' ), 'text', null, null, $bound );
	$res  = $read['res'];
	$base = $read['base'];

	// Site read — no entity; site value with sentinel link identity (id 1, 'site' type).
	if ( 'site' === $res['kind'] ) {
		return bws_with_read_identities( array(
			'value'     => bws_site_resolve_value( 'text', $options, $instance ),
			'link_id'   => 1,
			'link_type' => 'site',
		) );
	}

	// REFUSED — read nothing. The empty triple IS the empty path (the callback then runs
	// preview label or fallback). Covers {{join}} slots too: the field drops out of the
	// composite rather than taking the current entry's value.
	if ( $read['refused'] ) {
		return bws_with_read_identities( array( 'value' => '', 'link_id' => 0, 'link_type' => 'post' ) );
	}

	// Ambient dispatch (term/author/query-context archive); its triple IS this arm's return shape.
	if ( null !== $read['ambient'] ) {
		return bws_with_read_identities( $read['ambient'] );
	}
	// The singular collapse is deferred into the singular arm: list branches run their
	// own traversal, and computing it here would run the chain twice.
	$link_id   = 0;
	$link_type = 'post';
	$read_set  = null;

	// List branches ride bws_collect_value_list (slice/drop/per-item link wrap/join), so
	// they leave link_id 0 — already wrapped. Per-item reads get 'fallback' unset: it
	// fires ONCE in the callback on all-empty output, never per item (else an empty item
	// injects linked fallback text into the list). Same contract as datetime and try_.
	// The singular arm keeps full $options (cores emit their own fallback).
	if ( 'term' === $res['kind'] ) {
		$collected = bws_collect_value_list(
			bws_base_term_ids_from_source( $base, $options ),
			static function ( $tid, array $item_opts ) use ( $instance ) {
				return array(
					'value' => bws_try_text_term_dispatch( (int) $tid, $item_opts, $instance ),
					'link'  => array( 'kind' => 'term', 'id' => (int) $tid ),
				);
			},
			$options
		);
		$value    = $collected['value'];
		$read_set = $collected['read_identities'];
	} elseif ( 'user' === $res['kind'] ) {
		// A chain that lands on users (`refs(users),…`): the user analog per user, listed.
		$collected = bws_base_user_collect_list( 'text', $base, $options, $instance );
		$value     = $collected['value'];
		$read_set  = $collected['read_identities'];
	} elseif ( 'post' === $res['kind'] ) {
		// Post LIST mode: EVERY fanned-out target. Honors `sep` and any stored `limit`.
		$post_ids  = bws_base_post_ids_from_source( $base, $options );
		$collected = bws_collect_value_list(
			$post_ids,
			static function ( $pid, array $item_opts ) use ( $instance ) {
				return array(
					'value' => bws_try_text_post_dispatch( $pid, $item_opts, $instance ),
					'link'  => array( 'kind' => 'post', 'id' => (int) $pid ),
				);
			},
			$options
		);
		$value    = $collected['value'];
		$read_set = $collected['read_identities'];
	} elseif ( bws_base_reads_rows( $res, $base ) ) {
		// REPEATER-ROW LIST: reads SOURCES, not ids (a row has no id). Both the rows a
		// chain asks for and the query loop's row a bare tag stands in;
		// bws_base_reads_rows() owns which tags come here.
		//
		// bws_try_text_row_dispatch() owns the `use` fork, including the analog refusal
		// (`use:title` on a row → ''). No link identity for a row (CONTEXT.md I12).
		$collected = bws_collect_value_list(
			bws_base_sources_of_kind( $base, $options, 'meta_row' ),
			static fn( $row_source, array $item_opts ) => bws_try_text_row_dispatch( $row_source, $item_opts, $instance ),
			$options
		);
		$value    = $collected['value'];
		$read_set = $collected['read_identities'];
		// A custom-field read only: the analog and a keyless read state nothing here.
		if ( bws_base_row_states_fallback( $value, $res )
			&& 'key' === bws_use_effective( 'text', $options )
			&& '' !== (string) ( $options['key'] ?? '' )
		) {
			$value = bws_base_stated_fallback( $options, $instance );
		}
	} else {
		$post_id   = bws_base_post_id_from_source( $base, $options );
		$value     = bws_try_text_post_dispatch( $post_id, $options, $instance );
		$link_id   = (int) $post_id;
		$link_type = 'post';
	}

	return bws_with_read_identities(
		array(
			'value'     => $value,
			'link_id'   => $link_id,
			'link_type' => $link_type,
		),
		$read_set
	);
}

/**
 * Callback for the `text` base tag.
 *
 * Shell over bws_base_text_resolve_value(): link-wrap singular results (list arms
 * wrap per item, link_id 0), then on empty output the preview label (editor) or the
 * fallback (front end), linked when the read reached one entity (bws_sole_link_identity()).
 *
 * The fallback fires HERE, once, on all-empty output. Singular cores also emit it,
 * so this path fires for them only when the core produced nothing — inert either way.
 *
 * Preview label outranks the fallback in the editor (author sees the configuration).
 * Matches {{join}} and datetime.
 *
 * @since 1.6.0
 * @since 1.14.1 Value resolution extracted to bws_base_text_resolve_value().
 * @since 1.16.0 All-empty fallback path.
 * @since 1.26.0 The fallback links to the sole entity read (FW-191).
 */
function bws_base_text_callback( $options, $block, $instance ): string {
	$options    = bws_host_unlinked_options( $options, $block );
	$is_preview = ! empty( $instance->context['bwsEditorPreview'] );

	$resolved  = bws_base_text_resolve_value( $options, $instance );
	$value     = $resolved['value'];
	$link_id   = (int) $resolved['link_id'];
	$link_type = (string) $resolved['link_type'];

	if ( '' === $value ) {
		if ( $is_preview && function_exists( 'bws_build_preview_label' ) ) {
			return bws_build_preview_label( $options, 'text' );
		}
		// All-empty: the stated fallback, linked to the sole entity the read reached, or
		// plain when there is none (bws_sole_link_identity() owns the rule).
		$value     = bws_base_stated_fallback( $options, $instance );
		$sole      = bws_sole_link_identity( $resolved['read_identities'] ?? array() );
		$link_id   = $sole ? $sole['id'] : 0;
		$link_type = $sole ? $sole['kind'] : 'post';
		if ( '' === $value ) {
			return '';
		}
	}

	if ( $link_id && function_exists( 'bws_wrap_with_link' ) ) {
		$value = bws_wrap_with_link(
			$value,
			$options['linkTo'] ?? 'none',
			$options['linkKey'] ?? '',
			bws_flag_is_on( $options, 'newTab' ),
			$link_id,
			$link_type
		);
	}
	return $value;
}

/**
 * Build the {{join}} option definitions: one FOLDED key per slot (`A`, `B`, …)
 * followed by the tag-level assembly options.
 *
 * Slot definitions come from bws_build_fold_slot_options(); join supplies the
 * container facts. Cardinality is EXPLICIT (repeater add/remove). Legacy flat wire
 * still renders (the callback dual-reads it); the editor folds a slot on first touch.
 *
 * Per-slot `limit` lives on the step it bounds, inside the slot value.
 *
 * No per-slot inner `sep` (ADR 0003): a list-mode slot joins with text's default ', '.
 * Deferred scope, not blocked.
 *
 * @since 1.15.0
 * @since 1.17.0 Folded slot keys replace the flat per-slot keys.
 * @return array Option definitions keyed by option name.
 */
function bws_get_join_options(): array {
	$text_field = function_exists( 'bws_get_text_field_options' )
		? bws_get_text_field_options()
		: array( 'use' => array(), 'key' => array(), 'fixed' => array() );

	// `container`/`combining`/`per_slot_use`/`max`/`tag_level` come from
	// bws_join_fold_container(), which the MIGRATOR also reads — never re-type them here.
	// Everything below is registration-only.
	$options = function_exists( 'bws_build_fold_slot_options' ) && function_exists( 'bws_join_fold_container' )
		? bws_build_fold_slot_options(
			array_merge( bws_join_fold_container(), array(
				'min'             => 2,
				'base_read'       => $text_field['use'],
				'base_key'        => $text_field['key'],
				'base_fixed'      => $text_field['fixed'] ?? array(),
				'allow_site'      => true,
				// No `same` read row until per-slot handlers ship (a hand-written
				// `use(same)` still renders) — see bws_build_slot_read_rows().
				'allow_same_read' => false,
				// A slot's source is a base tag's source ([I16]): same offer, asserted
				// equal by control-order-test.php §7.
				'steps'            => array( 'refs', 'terms', 'rows', 'parent' ),
				// "+ Add field" and header "Field A".
				'noun'            => __( 'field', 'generateblocks' ),
				// Slots start from the tag's source.
				'tag_source'      => true,
				'keeps_same'      => true,
			) )
		)
		: array();

	// The tag's source, first. `flat_axes` is empty because a bare `ref` or `srcTermIn` on
	// {{join}} is flat slot 1's (bws_fold_tag_source()).
	$result_sep = array(
		'sep' => array(
			'type'        => 'text',
			'label'       => __( 'Result Separator', 'generateblocks' ),
			'help'        => __( 'Text to place between results. Default is a comma and a space.', 'generateblocks' ),
			'placeholder' => ', ',
			'show_if'     => array( 'src' => 'chain_fans' ),
		),
	);
	$options = array_merge( bws_build_src_chain_option( array( 'flat_axes' => array() ) ), $result_sep, $options );

	// Tag-level assembly options.
	$options['mode'] = array(
		'type'           => 'select',
		'label'          => __( 'Assembly Mode', 'generateblocks' ),
		'options'        => array(
			array( 'value' => '',         'label' => __( 'Separator', 'generateblocks' ) ),
			array( 'value' => 'template', 'label' => __( 'Template', 'generateblocks' ) ),
		),
		'_strip_default' => true,
	);
	$options['valueSep'] = array(
		'type'        => 'text',
		'label'       => __( 'Value Separator', 'generateblocks' ),
		'help'        => __( 'Text placed between non-empty values. Default is a comma and a space.', 'generateblocks' ),
		'placeholder' => ', ',
		'show_if'     => array( 'mode' => 'not:template' ),
	);
	// %A (not {A}): GB's tag parser rejects `}` in options (docs/gb-constraints.md).
	// bws_join_wire_format() translates. The letter IS the slot's option key. Help
	// documents only letters; `%1` still resolves but one alphabet avoids mixing.
	$options['format'] = array(
		'type'        => 'text',
		'label'       => __( 'Format', 'generateblocks' ),
		'help'        => __( 'Format string using %A, %B … as positional tokens, matching the slot letters. Wrap a token and its unit text in tildes (~%E lbs.~) so they disappear together when the field is empty. Use %% for a literal percent sign before a slot letter, ~~ for a literal tilde.', 'generateblocks' ),
		'placeholder' => '%A (%B)',
		'show_if'     => array( 'mode' => 'template' ),
	);
	$options['fallback'] = array(
		'type'  => 'text',
		'label' => __( 'Fallback Text', 'generateblocks' ),
		'help'  => __( 'Text to display when all fields are empty.', 'generateblocks' ),
	);

	return $options;
}

/**
 * One composed {{join}} line — the COLLECT-ALL slot loop.
 *
 * Visits every slot (never short-circuits), resolves each through the text read
 * (bws_join_resolve_slot → bws_base_text_resolve_value; no per-slot link-wrap), then
 * assembles via separator or template mode.
 *
 * WIRE ERAS are decided per SLOT via the FOLD seam (bws_fold_slot_struct +
 * bws_fold_slot_chain_options): a folded slot can sit between legacy ones, and all feed
 * the ONE carry-forward accumulator.
 *
 * Carry-forward lives in the seam: source resolves `same` ('' / `same` = prior
 * source); the read never does unless `use(same)`; a read-less slot is skipped BEFORE
 * feeding the accumulator; a carried `ref` survives a non-ref source override.
 *
 * Never re-decides emptiness: empty is exactly ''; a stored '0' renders.
 *
 * @since 1.15.0
 * @since 1.17.0 Slots read through the folded-slot seam, dual-reading legacy wire.
 * @since Unreleased Split from bws_join_callback(), which calls it once per result.
 * @param array      $options  Tag options.
 * @param object     $instance GB tag instance.
 * @param array|null $bound    The source inheriting slots read; null when the tag states none.
 * @return string The assembled line ('' when nothing survives).
 */
function bws_join_line( array $options, $instance, ?array $bound ): string {
	$values = array(); // 1-based; $values[$n] = finished slot string or ''.
	// The accumulator's source axis is a CHAIN, not a token — `src(same)` carries over the
	// prior slot's whole chain. The READ seeds the text leaf's stripped default, so a
	// slot stating no read resolves as a bare {{text}}.
	$carry  = bws_fold_empty_carry( bws_use_stripped_default( 'text' ) );

	// Tag-level explicit post id: GB's editor preview REST route injects `id:<postId>`
	// (get_the_ID() is false there). It lives at the JOIN level, so it must be threaded
	// into every post-based slot or they render empty in the editor. Inert on the front
	// end ('' there). CONTEXT.md I11.
	// An INHERITING slot takes no id: the tag source resolution does.
	$explicit_id = $options['id'] ?? '';
	$carry['tag_source'] = null !== $bound;

	for ( $n = 1; $n <= BWS_JOIN_MAX_SLOTS; $n++ ) {
		// Slot configuration, whichever wire era holds it. Null = nothing configured
		// here (or unparsable folded wire) — the slot contributes nothing.
		$slot = function_exists( 'bws_fold_slot_struct' )
			? bws_fold_slot_struct( $n, (array) $options, 'join' )
			: null;
		if ( null === $slot ) {
			continue;
		}

		// Resolve to the absorb seam's option set, threading the ONE accumulator. Source
		// arrives as DEPTH-0 CHAIN WIRE in `src` (CONTEXT.md I16), `ref`/`srcTermIn`
		// emptied so nothing tag-level leaks in. A `skip` = unconfigured or unfinished step:
		// renders nothing, feeds nothing. `valueSep` is NEVER passed through (ADR 0003).
		$slot_opts = bws_fold_slot_chain_options( $slot, $carry, true );
		if ( '' !== $slot_opts['skip'] ) {
			continue;
		}

		// A SLOT'S OWN SOURCE SPELLING DECIDES ITS LIMIT DEFAULT: chain wire → all, flat
		// → 1. `src` is chain wire even for a recovered flat slot, so the seam reports the
		// era and the resolved number is written back. Load-bearing — do not "simplify".
		$slot_opts['limit'] = (string) bws_clamp_limit( $slot_opts['limit'] ?? null, $slot_opts['limit_default'] );

		// `inherit` is the default root: it reads as no root at all, tag source or none.
		$root     = bws_base_src_resolution( $slot_opts )['root'];
		$inherits = '' === $root || BWS_FOLD_INHERIT_ROOT === $root;
		if ( BWS_FOLD_INHERIT_ROOT === $root ) {
			$slot_opts['src'] = (string) preg_replace( '/^' . BWS_FOLD_INHERIT_ROOT . '(;|$)/', '', (string) $slot_opts['src'] );
		}

		if ( $inherits && null !== $bound ) {
			// Fixed text with no steps of its own reads nothing, so it prints whatever
			// the tag source found.
			$values[ $n ] = 'fixed' === $slot_opts['use'] && '' === $slot_opts['src']
				? bws_fixed_text_read( $slot_opts, $instance )
				: bws_join_resolve_slot( $slot_opts, $instance, $bound );
			continue;
		}

		// Thread the injected id into every slot except entity-blind site reads. Test the
		// RESOLVED KIND, never the `src` token: chain wire can step off the site root ([I11]).
		if ( '' !== $explicit_id && 'site' !== bws_base_src_resolution( $slot_opts )['kind'] ) {
			$slot_opts['id'] = $explicit_id;
		}

		$values[ $n ] = bws_join_resolve_slot( $slot_opts, $instance );
	}

	return bws_join_assemble( $values, (array) $options );
}

/**
 * Callback for the {{join}} tag.
 *
 * A tag source that finds several composes one line each (bws_join_line()) and joins them
 * with `sep`; an empty line adds no separator. Fallback is stated once, when every line is
 * empty; with none stated the result is '' so GB hides the block.
 *
 * @since 1.15.0
 * @since Unreleased One line per tag-source result.
 */
function bws_join_callback( $options, $block, $instance ): string {
	$lines = array();
	foreach ( bws_join_bound_sources( (array) $options, $instance ) ?? array( null ) as $bound ) {
		$lines[] = bws_join_line( (array) $options, $instance, $bound );
	}
	$sep       = isset( $options['sep'] ) && '' !== $options['sep'] ? $options['sep'] : ', ';
	$assembled = bws_join_separator( $lines, $sep );

	if ( '' === $assembled ) {
		// Editor: configuration preview outranks the fallback (as every base tag).
		$is_preview = ! empty( $instance->context['bwsEditorPreview'] );
		if ( $is_preview && function_exists( 'bws_build_join_preview_label' ) ) {
			return bws_build_join_preview_label( (array) $options );
		}
		return bws_base_stated_fallback( (array) $options, $instance );
	}
	return bws_gb_tag_output( $assembled, $options, $instance );
}

/**
 * The sources {{join}}'s inheriting slots read, one per composed line, off the tag source.
 *
 * A tag source that finds nothing answers one source of the unresolved kind, so an inheriting
 * slot reads nothing and never the ambient entity (CONTEXT.md I15).
 *
 * The slot then reads through the text leaf, NOT {{table}}'s cell reader, which applies no
 * flat per-slot limit and leaves escaping to the table assembler.
 *
 * @since Unreleased
 * @param array  $options  Tag options.
 * @param object $instance GB tag instance.
 * @return array[]|null Resolved sources, never empty; null when the tag states no source.
 */
function bws_join_bound_sources( array $options, $instance ): ?array {
	$src = bws_fold_tag_source( $options );
	if ( '' === $src ) {
		return null;
	}
	// `src` and `id` only: `ref`, `srcTermIn`, and `limit` beside it are flat slot 1's.
	$tag = array( 'src' => $src );
	if ( ! empty( $options['id'] ) && 'site' !== bws_base_src_resolution( $tag )['kind'] ) {
		$tag['id'] = $options['id'];
	}
	$read    = bws_base_read_source( $tag, $instance, bws_table_serves(), null );
	$sources = $read['refused'] ? array() : bws_run_traversal( array( $read['base'] ), bws_field_values_assemble_steps( $tag ) );
	$sources = array_values( array_filter( $sources, 'is_array' ) );
	return $sources ? $sources : array( array( 'kind' => BWS_SOURCE_KIND_UNRESOLVED ) );
}

/**
 * Resolve the `content` base tag's VALUE — the full read path minus the preview label.
 *
 * Resolves entity via `source`, applies srcTerm step when set, then
 * dispatches based on `use`:
 *
 * srcTerm + use unset   → bws_term_description_core() (first non-empty term)
 * srcTerm + use:key     → bws_term_custom_text_core()  (term WYSIWYG field)
 * post    + use unset   → bws_post_content_core()
 * post    + use:excerpt → bws_post_excerpt_core()
 * post    + use:key     → bws_post_content_core() with type:custom_field
 * rows    + use:key     → bws_row_custom_text_core()  (FIRST row; collapsing)
 * rows    + use unset   → '' (analogs refuse on a row — it is not an entity)
 * rows    + use:excerpt → '' (same)
 *
 * The READ half of bws_base_content_resolve_value(), which states the fallback on an
 * empty value and adds the block-level wrap, so no arm here states one.
 *
 * Reads no `limit`: the one-result rule (`takes_first_usable`, ADR 0007) is enforced
 * above this function.
 *
 * No list mode, no link identity (`link_id` constant 0; rich markup isn't wrapped). The
 * triple is uniform across families so the attempt walk branches on nothing.
 *
 * @since 1.6.0
 * @since 1.21.0 The `meta_row` branch.
 * @since 1.21.0 Extracted from bws_base_content_callback().
 *
 * @param array $options  Tag options, without `fallback`.
 * @param mixed $instance GB tag instance.
 * @return array{value:string, link_id:int, link_type:string}
 */
function bws_base_content_read_value( array $options, $instance ): array {
	$use  = bws_use_effective( 'content', $options );
	$read = bws_base_read_source( $options, $instance, array( 'meta_row', 'user' ), 'content' );
	$res  = $read['res'];
	$base = $read['base'];
	// Local copy — the use:key arm sets $opts['type'] below.
	$opts = $options;
	$out  = array(
		'value'     => '',
		'link_id'   => 0,
		'link_type' => 'post',
	);

	// Site read — content option markup via shared pipeline (handled in resolver). No link wrap.
	if ( 'site' === $res['kind'] ) {
		$out['value'] = bws_site_resolve_value( 'content', $options, $instance );
		return $out;
	}

	// REFUSED — read nothing.
	if ( $read['refused'] ) {
		return $out;
	}

	// Ambient dispatch. The claim is terminal, empty or not.
	$ambient = $read['ambient'];
	if ( null !== $ambient ) {
		$out['value'] = $ambient['value']; // content is not link-wrapped (parity with post path below).
		return $out;
	}
	if ( bws_base_reads_rows( $res, $base ) ) {
		// REPEATER-ROW READ, collapsing: FIRST row of the unbounded fan. Which tags come
		// here is bws_base_reads_rows()'s answer.
		//
		// Without this branch a `rows` chain falls to the post route and reads the current
		// post. A row has no content/excerpt, so analogs REFUSE and only use:key reads
		// (bws_try_content_row_dispatch owns the fork).
		$found        = bws_read_bounded_sources(
			bws_base_sources_of_kind( $base, $options, 'meta_row', true ),
			static fn( $row_source ) => bws_try_content_row_dispatch( $row_source, $opts, $instance ),
			1
		);
		$out['value'] = $found ? (string) $found[0] : '';
		return $out;
	}

	if ( 'term' === $res['kind'] ) {
		// takes_first_usable (ADR 0007): first read of the unbounded fan.
		$out['value'] = bws_base_term_first_usable(
			$base,
			$options,
			static fn( $tid ) => 'key' === $use
				? bws_term_custom_text_core( (int) $tid, $opts, $instance )
				: bws_term_description_core( (int) $tid, $opts, $instance )
		);
		return $out;
	}

	if ( 'user' === $res['kind'] ) {
		// takes_first_usable (ADR 0007): the first user's biographical info.
		$out['value'] = bws_base_user_first_usable( 'content', $base, $options, $instance );
		return $out;
	}

	// POST route: same selector, whole compiled chain (not the wrapper's ref-only run).
	$out['value'] = bws_base_post_first_usable( $base, $options, static function ( $post_id ) use ( $use, $opts, $instance ) {
		if ( 'excerpt' === $use ) {
			return bws_post_excerpt_core( $post_id, $opts, $instance );
		}
		if ( 'key' === $use ) {
			$key_opts         = $opts;
			$key_opts['type'] = 'custom_field';
			return bws_post_content_core( $post_id, $key_opts, $instance );
		}
		return bws_post_content_core( $post_id, $opts, $instance );
	} );
	return $out;
}

/**
 * Resolve the `content` base tag's VALUE — the full read path minus the preview label.
 *
 * THE FAMILY'S RESOLVE SEAM: `{{try_content}}` attempts run through it too
 * (`resolve_fn`); the shells on both sides own what the seam leaves out.
 *
 * THE STATED FALLBACK IS EMITTED HERE, for every arm's empty read. The arms get the
 * options without `fallback`, so no core states it first. In the editor preview a tag
 * that states a source stays empty (the shell labels it); a tag with no source shows
 * the fallback.
 *
 * `{{content}}` ALWAYS PRINTS BLOCK-LEVEL MARKUP. Every arm's value (site, ambient,
 * rows, term, post) and the fallback leave through this one exit, wrapped by
 * bws_content_wrap_block(). The wrap needs no knowledge of the source, so a new source
 * kind gets it without a change here.
 *
 * @since 1.21.0
 * @since 1.24.0 Wraps a bare value in paragraphs.
 * @since 1.27.1 States the fallback on every empty read (#192).
 *
 * @param array $options  Tag options.
 * @param mixed $instance GB tag instance.
 * @return array{value:string, link_id:int, link_type:string}
 */
function bws_base_content_resolve_value( array $options, $instance ): array {
	$out = bws_base_content_read_value( array_diff_key( $options, array( 'fallback' => null ) ), $instance );
	if ( '' === $out['value']
		&& ( empty( $instance->context['bwsEditorPreview'] ) || ! bws_fold_chain_from_options( $options ) )
	) {
		$out['value'] = bws_base_stated_fallback( $options, $instance );
	}
	$out['value'] = bws_content_wrap_block( $out['value'] );
	return $out;
}

/**
 * Callback for the `content` base tag.
 *
 * Shell over bws_base_content_resolve_value(): resolve the value, then on empty output the
 * editor preview label. No link wrap — this family registers no link options. The stated
 * fallback is already in the seam's value.
 *
 * @since 1.6.0
 * @since 1.21.0 Value resolution extracted to bws_base_content_resolve_value().
 */
function bws_base_content_callback( $options, $block, $instance ): string {
	// A link host holds link text, never content: nothing, so GB blanks the block (FW-156).
	if ( bws_core_block_is_link( $block ) ) {
		return '';
	}
	$is_preview = ! empty( $instance->context['bwsEditorPreview'] );

	$value = bws_base_content_resolve_value( (array) $options, $instance )['value'];
	if ( '' !== $value ) {
		// An inline-only core host takes the value reduced to inline content (FW-156).
		return bws_content_strip_for_host( $value, $block );
	}

	return $is_preview && function_exists( 'bws_build_preview_label' ) ? bws_build_preview_label( $options, 'content' ) : '';
}

/**
 * Resolve the `title` base tag's VALUE — the full read path minus link-wrap and
 * the preview label.
 *
 * Resolves entity via `source`, applies srcTerm step when set.
 * srcTerm iterates terms with limit/sep applied.
 *
 * THE FAMILY'S RESOLVE SEAM: `{{try_title}}` attempts run through it too (`resolve_fn`).
 *
 * Link wrap: list arms wrap per item (bws_collect_value_list) and report `link_id` 0; a
 * singular read reports its entity and the shell wraps once.
 *
 * @since 1.6.0
 * @since 1.16.0 List branches ride bws_collect_value_list.
 * @since 1.21.0 Extracted from bws_base_title_callback().
 *
 * @param array $options  Tag options.
 * @param mixed $instance GB tag instance.
 * @return array{value:string, link_id:int, link_type:string, read_identities?:array} link_id
 *                        0 = the caller must not link-wrap the VALUE: either there is no
 *                        entity, or a list arm already wrapped per item. An empty value
 *                        also carries `read_identities` (bws_with_read_identities()), as
 *                        every resolve seam does; {{title}} itself states no fallback.
 */
function bws_base_title_resolve_value( array $options, $instance ): array {
	$read = bws_base_read_source( $options, $instance, array( 'user' ), 'title' );
	$res  = $read['res'];
	$base = $read['base'];

	// Site read — title base tag has no `use`; resolver returns site name. Sentinel
	// link identity (id 1, 'site' type), the same pair the text seam reports.
	if ( 'site' === $res['kind'] ) {
		return bws_with_read_identities( array(
			'value'     => bws_site_resolve_value( 'title', $options, $instance ),
			'link_id'   => 1,
			'link_type' => 'site',
		) );
	}

	// REFUSED (GH #75/#76/#109) — read nothing. The empty triple IS this arm's own empty
	// path: {{title}} registers no `fallback` option, so the shell's whole empty path is
	// the preview label and a refusal takes it exactly as a read that found nothing does.
	if ( $read['refused'] ) {
		return bws_with_read_identities( array( 'value' => '', 'link_id' => 0, 'link_type' => 'post' ) );
	}

	// Ambient dispatch; the seam's triple IS this arm's return shape (term and user both
	// link-wrap on the derived identity).
	if ( null !== $read['ambient'] ) {
		return bws_with_read_identities( $read['ambient'] );
	}
	// Singular collapse deferred into the singular arm (list branches traverse themselves).
	$link_id   = 0;
	$link_type = 'post';
	$read_set  = null;

	// List branches ride bws_collect_value_list. Fallback suppression is inert here
	// (title cores never read 'fallback').
	if ( 'term' === $res['kind'] ) {
		$collected = bws_collect_value_list(
			bws_base_term_ids_from_source( $base, $options ),
			static function ( $tid, array $item_opts ) use ( $instance ) {
				return array(
					'value' => bws_term_title_core( (int) $tid, $item_opts, $instance ),
					'link'  => array( 'kind' => 'term', 'id' => (int) $tid ),
				);
			},
			$options
		);
		$value    = $collected['value'];
		$read_set = $collected['read_identities'];
	} elseif ( 'user' === $res['kind'] ) {
		// A chain that lands on users (`refs(users),…`): each user's display name, listed.
		$collected = bws_base_user_collect_list( 'title', $base, $options, $instance );
		$value     = $collected['value'];
		$read_set  = $collected['read_identities'];
	} elseif ( 'post' === $res['kind'] ) {
		// Post LIST mode: EVERY fanned-out target, honoring limit/sep.
		$post_ids  = bws_base_post_ids_from_source( $base, $options );
		$collected = bws_collect_value_list(
			$post_ids,
			static function ( $pid, array $item_opts ) use ( $instance ) {
				return array(
					'value' => bws_post_title_core( $pid, $item_opts, $instance ),
					'link'  => array( 'kind' => 'post', 'id' => (int) $pid ),
				);
			},
			$options
		);
		$value    = $collected['value'];
		$read_set = $collected['read_identities'];
	} else {
		$post_id   = bws_base_post_id_from_source( $base, $options );
		$value     = bws_post_title_core( $post_id, $options, $instance );
		$link_id   = (int) $post_id;
		$link_type = 'post';
	}

	return bws_with_read_identities(
		array(
			'value'     => $value,
			'link_id'   => $link_id,
			'link_type' => $link_type,
		),
		$read_set
	);
}

/**
 * Callback for the `title` base tag.
 *
 * Shell over bws_base_title_resolve_value(): link-wrap singular results, then on empty
 * output the editor preview label.
 *
 * NO STATED FALLBACK HERE — {{title}} registers no `fallback` option, so the empty path
 * is the label or nothing at all.
 *
 * @since 1.6.0
 * @since 1.21.0 Value resolution extracted to bws_base_title_resolve_value().
 */
function bws_base_title_callback( $options, $block, $instance ): string {
	$options    = bws_host_unlinked_options( $options, $block );
	$is_preview = ! empty( $instance->context['bwsEditorPreview'] );

	$resolved = bws_base_title_resolve_value( (array) $options, $instance );
	$value    = $resolved['value'];

	if ( '' !== $value ) {
		if ( $resolved['link_id'] && function_exists( 'bws_wrap_with_link' ) ) {
			$value = bws_wrap_with_link(
				$value,
				$options['linkTo'] ?? 'none',
				$options['linkKey'] ?? '',
				bws_flag_is_on( $options, 'newTab' ),
				$resolved['link_id'],
				$resolved['link_type']
			);
		}
		return $value;
	}

	return $is_preview && function_exists( 'bws_build_preview_label' ) ? bws_build_preview_label( $options, 'title' ) : '';
}

/**
 * Resolve the `permalink` base tag's VALUE.
 *
 * Resolves entity via `source`, applies srcTerm step when set.
 * srcTerm returns first non-empty term URL.
 *
 * THE FAMILY'S RESOLVE SEAM: `{{try_permalink}}` attempts run through it too
 * (`resolve_fn`). Reads no `limit` (`takes_first_usable`, ADR 0007, enforced above).
 *
 * No link identity (`link_id` constant 0): the value IS a URL.
 *
 * @since 1.21.0 Extracted from bws_base_permalink_callback().
 *
 * @param array $options  Tag options.
 * @param mixed $instance GB tag instance.
 * @return array{value:string, link_id:int, link_type:string}
 */
function bws_base_permalink_resolve_value( array $options, $instance ): array {
	$read = bws_base_read_source( $options, $instance, array(), 'permalink' );
	$res  = $read['res'];
	$base = $read['base'];
	$out  = array(
		'value'     => '',
		'link_id'   => 0,
		'link_type' => 'post',
	);

	// Site read — site_url/home_url/option via resolver. No link wrap (permalink not link-eligible).
	if ( 'site' === $res['kind'] ) {
		$out['value'] = bws_site_resolve_value( 'permalink', $options, $instance );
		return $out;
	}

	// REFUSED — read nothing. No fallback and no preview label (a bracketed placeholder
	// would break the href), so '' is the whole empty path.
	if ( $read['refused'] ) {
		return $out;
	}

	// Ambient dispatch; no tail, so the seam's value is the whole return.
	if ( null !== $read['ambient'] ) {
		$out['value'] = $read['ambient']['value'];
		return $out;
	}

	if ( 'term' === $res['kind'] ) {
		// takes_first_usable (ADR 0007): search the WHOLE fan — every step limit is
		// stripped at compile — and output the first usable term URL.
		$out['value'] = bws_base_term_first_usable(
			$base,
			$options,
			static fn( $tid ) => bws_term_permalink_core( (int) $tid, $options, $instance )
		);
		return $out;
	}

	// POST route: first read off the whole fan (ADR 0007).
	$out['value'] = bws_base_post_first_usable(
		$base,
		$options,
		static fn( $post_id ) => bws_post_permalink_core( $post_id, $options, $instance )
	);
	return $out;
}

/**
 * Callback for the `permalink` base tag.
 *
 * Shell over bws_base_permalink_resolve_value(); no fallback, no preview label (see the
 * seam's refusal note), so the seam's value is the whole return.
 *
 * @since 1.6.0
 * @since 1.21.0 Value resolution extracted to bws_base_permalink_resolve_value().
 * @param array  $options  Tag options.
 * @param object $block    Block instance (unused).
 * @param object $instance GB tag instance.
 * @return string
 */
function bws_base_permalink_callback( $options, $block, $instance ): string {
	return bws_base_permalink_resolve_value( (array) $options, $instance )['value'];
}

/**
 * Resolve the `image` base tag's VALUE — the full read path minus the preview label.
 *
 * Resolves entity via `source`, applies srcTerm step when set, then
 * dispatches based on `use`:
 *
 * ambient author       → bws_user_custom_image_core() (via the ambient seam)
 * srcTerm              → bws_term_custom_image_core() (first usable term)
 * post + use unset     → bws_custom_image_core()
 * post + use:featured  → bws_featured_image_core()
 * media,<ID> root      → bws_media_item_image_core() (`use` and `key` unconsulted)
 *
 * `use:featured` is hidden in the editor when srcTerm is set (terms have no
 * featured image), so that branch is unreachable in normal usage.
 *
 * THE FAMILY'S RESOLVE SEAM: `{{try_image}}` attempts run through it too
 * (`resolve_fn`). Reads no `limit` (`takes_first_usable`, ADR 0007, enforced above).
 *
 * THE CORES' STATED FALLBACK STAYS IN THE VALUE: the post, term and user cores emit it
 * (bws_image_stated_fallback) on a miss, so under try_ a fallback image would be a NON-EMPTY
 * read that never yields to the next attempt — which is why the attempt walk strips
 * `fallback` before it calls here. Every other empty arm (refusal, `meta_row`, an empty term
 * fan, a site read) returns '' and bws_base_image_callback() emits the fallback once.
 *
 * No list mode, no link identity (`link_id` constant 0).
 *
 * @since 1.21.0 Extracted from bws_base_image_callback().
 *
 * @param array $options  Tag options.
 * @param mixed $instance GB tag instance.
 * @return array{value:string, link_id:int, link_type:string}
 */
function bws_base_image_resolve_value( array $options, $instance ): array {
	$use  = bws_use_effective( 'image', $options );
	$read = bws_base_read_source( $options, $instance, array( 'meta_row', 'user' ), 'image' );
	$res  = $read['res'];
	$base = $read['base'];
	$out  = array(
		'value'     => '',
		'link_id'   => 0,
		'link_type' => 'post',
	);

	// Site read — logo/option via resolver (logo already routed through the boundary).
	if ( 'site' === $res['kind'] ) {
		$out['value'] = bws_site_resolve_value( 'image', $options, $instance );
		return $out;
	}

	// REFUSED — read nothing; no core may be reached. The shell emits the fallback.
	if ( $read['refused'] ) {
		return $out;
	}

	// Ambient dispatch. The claim is terminal; an empty value reaches the shell, which states
	// the fallback on any empty value.
	if ( null !== $read['ambient'] ) {
		$out['value'] = $read['ambient']['value'];
		return $out;
	}
	if ( bws_base_reads_rows( $res, $base ) ) {
		// REPEATER-ROW READ, collapsing: FIRST row of the unbounded fan (as {{content}}).
		// Which tags come here is bws_base_reads_rows()'s answer.
		//
		// RAW seam read: an ACF image sub-field is an ARRAY, which the string seam drops.
		// The analog (`featured`) refuses on a row.
		//
		// The row core emits no fallback (a row has no id to merge); a miss is stated below
		// or by the shell (bws_base_row_states_fallback()).
		$found = bws_read_bounded_sources(
			bws_base_sources_of_kind( $base, $options, 'meta_row', true ),
			static fn( $row_source ) => bws_try_image_row_dispatch( $row_source, $options, $instance ),
			1
		);
		$out['value'] = $found ? (string) $found[0] : '';
		if ( bws_base_row_states_fallback( $out['value'], $res ) ) {
			$out['value'] = bws_image_stated_fallback( $options, $instance );
		}
		return $out;
	}

	if ( 'term' === $res['kind'] ) {
		// takes_first_usable (ADR 0007): search the WHOLE fan — every step limit is
		// stripped at compile — and output the first usable term image. The cores
		// keep their per-read stated-fallback semantics untouched: a stated fallback
		// image is a non-empty read, exactly as it was for this loop's predecessor.
		$out['value'] = bws_base_term_first_usable(
			$base,
			$options,
			static fn( $tid ) => bws_term_custom_image_core( (int) $tid, $options, $instance )
		);
		return $out;
	}

	if ( 'user' === $res['kind'] ) {
		// takes_first_usable (ADR 0007): the first user's own image field (a key), else
		// the stated fallback alone, as on an author archive.
		$out['value'] = bws_base_user_first_usable( 'image', $base, $options, $instance );
		return $out;
	}

	// POST route: first usable image off the whole fan — same rule as the term
	// route (ADR 0007).
	$out['value'] = bws_base_post_first_usable(
		$base,
		$options,
		static function ( $post_id ) use ( $use, $res, $options, $instance ) {
			// A media root IS the image: the item read, `use` and `key` unconsulted.
			if ( 'media' === $res['root'] ) {
				return bws_media_item_image_core( $post_id, $options, $instance );
			}
			return 'featured' === $use
				? bws_featured_image_core( $post_id, $options, $instance )
				: bws_custom_image_core( $post_id, $options, $instance );
		}
	);
	return $out;
}

/**
 * Callback for the `image` base tag.
 *
 * Shell over bws_base_image_resolve_value(): resolve the value, then on empty output the
 * editor preview label, else the stated fallback. No link wrap — this family registers no
 * link options.
 *
 * The fallback fires HERE on any empty value, as in bws_base_text_callback(): the fallback is
 * the last resort whether or not the source reached an entity. The cores also emit it, so
 * this fires for the arms that reach none (see the seam's PHPDoc).
 *
 * @since 1.6.0
 * @since 1.21.0 Value resolution extracted to bws_base_image_resolve_value().
 */
function bws_base_image_callback( $options, $block, $instance ): string {
	$options = (array) $options;

	$value = bws_base_image_resolve_value( $options, $instance )['value'];
	if ( '' !== $value ) {
		return $value;
	}

	// UNLIKE TEXT, AN EMPTY LABEL FALLS THROUGH: bws_build_preview_label() returns '' for
	// as:url and as:id (a bracket string breaks the attribute it lands in), and there the
	// fallback image is the better editor output than an empty src.
	if ( ! empty( $instance->context['bwsEditorPreview'] ) && function_exists( 'bws_build_preview_label' ) ) {
		$label = bws_build_preview_label( $options, 'image' );
		if ( '' !== $label ) {
			return $label;
		}
	}

	return bws_image_stated_fallback( $options, $instance );
}

// ===============================================
// SITE SOURCE (src:site) — Stage A
// ===============================================

/**
 * Allowlist gate for site option reads.
 *
 * @invariant Every site option read (site option key-mode, site linkTo:key,
 * the datetime site read) MUST pass through this gate before the read.
 * GenerateBlocks_Meta_Handler does NOT enforce the allowlist (blocklist only);
 * calling it directly skips the gate, so gating is OUR responsibility, never the
 * handler's. The seed MIRRORS GB Pro's `get_option` callback exactly
 * (read in 2.6.0-beta.2): 6 WP defaults PLUS every registered ACF
 * options-page field (registration IS the opt-in — ACF option fields auto-allow,
 * no manual filter needed), then the shared filter. Do NOT revert to an empty
 * seed — that blocks ACF option fields and diverges from GB Pro.
 * See docs/adr/0001-site-option-read-allowlist.md.
 *
 * Dot-path keys (wp_options arrays): gate the FIRST segment (the actual option
 * name). Flat keys (ACF field keys): the whole $key is the first segment.
 *
 * @since 1.9.0
 * @param string $key Option key (may contain dot-path for wp_options).
 * @return bool True if the option's root key is allowed.
 */
function bws_site_allowlist_ok( string $key ): bool {
	if ( '' === $key ) {
		return false;
	}

	// GB Pro's default wp_options allowlist (class-register.php).
	$seed = array(
		'siteurl',
		'blogname',
		'blogdescription',
		'home',
		'time_format',
		'user_count',
	);

	// GB Pro auto-allows every registered ACF options-page field — registration
	// is the opt-in. Mirror that so ACF option fields read without a manual filter.
	if ( class_exists( 'GenerateBlocks_Pro_Dynamic_Tags_ACF' )
		&& method_exists( 'GenerateBlocks_Pro_Dynamic_Tags_ACF', 'get_instance' )
	) {
		$acf = GenerateBlocks_Pro_Dynamic_Tags_ACF::get_instance();
		if ( $acf && method_exists( $acf, 'get_acf_option_fields' ) ) {
			$seed = array_merge( $seed, array_keys( (array) $acf->get_acf_option_fields() ) );
		}
	}

	$allowed = apply_filters( 'generateblocks_dynamic_tags_allowed_options', $seed );
	$parent  = explode( '.', $key )[0];
	return in_array( $parent, $allowed, true );
}

/**
 * Resolve a site-wide value for src:site (non-datetime tags only).
 *
 * Used by the text/title/permalink/image/content callbacks' early gate. Site
 * has no entity ID, so this bypasses bws_resolve_post_by_source() entirely.
 * Datetime tags do NOT route here — a site-kind source is handed to the datetime
 * cores, which read it through the L2 seam (see bws_base_datetime_resolve_value()).
 *
 * Dispatch by `use`, UNIFORM with every other source (Model B): the `use` VALUE is the
 * analog-vs-option lever, `use:key` a wp_options read. There is NO `use:option` value.
 *
 * Do NOT branch the analog on `'' === $key` (B5: it made `use` dead under site).
 *
 * GB's text options (`case`, `trunc`, …) are applied HERE: no site arm has a caller that
 * applies them. `use:fixed` is the one arm that does not, bws_fixed_text_read() doing it.
 *
 * @invariant Site option reads (the use:key branch) MUST pass
 * bws_site_allowlist_ok() before GenerateBlocks_Meta_Handler::get_option() (via
 * the canonical bws_site_read_option reader). The allowlist is GB-parity-seeded
 * (NOT empty) — see bws_site_allowlist_ok and
 * docs/adr/0001-site-option-read-allowlist.md.
 *
 * THE B6 REGRESSION HAPPENED HERE (worked instance; the rule is owned by
 * BWS_USE_STRIPPED_DEFAULTS in registration-helpers.php). This dispatcher branched on
 * the literal empty string, silently dropping the option read for every tag whose
 * stripped default IS key-mode: an unset `use` is the FIRST enum value, never a third
 * "no use" state. So `use` is canonicalized before any branch. title/permalink have no
 * `use` enum and canonicalize to ''.
 *
 * Per-tag site dispatch (default = the tag's stripped first enum value):
 *   - title     → site name (get_bloginfo('name'))       [tag has no use enum]
 *   - text      → DEFAULT 'key' → option (key:X); use:title → name; empty key → ''
 *   - content   → no site content analog (B7): DEFAULT 'content' and use:excerpt → ''
 *                 (tagline: GB native {{site_tagline}}). use:key → option (rich render).
 *   - permalink → ALWAYS home_url(); `key` ignored
 *   - image     → DEFAULT 'key' → option attachment-id (no key → ''); site LOGO is the
 *                 EXPLICIT use:featured (respects as/size). Logo-as-default is FW-143.
 *
 * @since 1.9.0
 * @param string $tag      Base tag name: text|title|permalink|image|content.
 * @param array  $options  Tag options.
 * @param object $instance Block instance.
 * @return string Resolved value, or '' on miss / disallowed.
 */
function bws_site_resolve_value( string $tag, array $options, $instance ): string {
	$key = (string) ( $options['key'] ?? '' );

	// Canonicalize `use` before any branch (B6; see PHPDoc).
	$use = bws_use_effective( $tag, $options );

	// GB's text options. The guard keeps a GB-less install returning the bare value.
	$gb_output = static function ( string $value ) use ( $options, $instance ): string {
		return '' !== $value && class_exists( 'GenerateBlocks_Dynamic_Tag_Callbacks' )
			? (string) bws_gb_tag_output( $value, $options, $instance )
			: $value;
	};

	// title base tag (no `use` enum) and text use:title → site name.
	if ( 'title' === $tag || 'title' === $use ) {
		return $gb_output( (string) get_bloginfo( 'name' ) );
	}

	// text use:fixed → the author's text. Text only: other tags ignore a hand-typed one.
	if ( 'text' === $tag && 'fixed' === $use ) {
		return bws_fixed_text_read( $options, $instance );
	}

	// permalink = the entity's own URL, never an option read; `key` ignored.
	if ( 'permalink' === $tag ) {
		return $gb_output( (string) home_url() );
	}

	// use:key → wp_options read via the shared gated reader (allowlist + dot-path + ACF).
	if ( 'key' === $use ) {
		// image: the option holds an id, URL, or ACF image array, read as a post field is.
		if ( 'image' === $tag ) {
			$as = bws_parse_as_option( $options );
			return $gb_output( (string) bws_process_meta_image_value( bws_site_read_option_preserving_arrays( $key ), $as['mode'], $as['size'] ) );
		}
		$raw = bws_site_read_option( $key );
		// content: route block/HTML option markup through the shared content
		// pipeline (do_blocks + sanitize + recursion guard), keyed 'option:KEY'.
		if ( 'content' === $tag && function_exists( 'bws_render_block_content' ) ) {
			$content = bws_render_block_content( $raw, 'option:' . $key );
			// The content variant of the GB output call, as post content uses.
			return '' !== $content && class_exists( 'GenerateBlocks_Dynamic_Tag_Callbacks' )
				? (string) bws_safe_content_output( $content, $options, $instance )
				: $content;
		}
		// text prints the value as markup.
		return 'text' === $tag ? $gb_output( bws_sanitize_rich_content( $raw ) ) : $raw;
	}

	// Analog `use` tokens: the intrinsic site analog per tag.
	switch ( $tag ) {
		case 'content':
			// No site content analog (B7; see PHPDoc).
			return '';

		case 'image':
			// use:featured (default) → site logo (post→featured parallel).
			$logo_id = (int) get_theme_mod( 'custom_logo' );
			if ( ! $logo_id || ! function_exists( 'bws_get_attachment_data' ) ) {
				return '';
			}
			// `as` may carry a `,<size>` arg; legacy `size:` falls back.
			$as     = function_exists( 'bws_parse_as_option' )
				? bws_parse_as_option( $options )
				: array( 'mode' => $options['as'] ?? 'url', 'size' => $options['size'] ?? 'full' );
			$result = bws_get_attachment_data(
				$logo_id,
				$as['mode'],
				$as['size']
			);
			if ( empty( $result ) ) {
				return '';
			}
			// GB output boundary for parity with the image tag. The guard keeps a
			// GB-less install returning the bare value rather than fataling.
			return class_exists( 'GenerateBlocks_Dynamic_Tag_Callbacks' )
				? (string) bws_gb_tag_output( $result, $options, $instance )
				: (string) $result;

		// text: keyed by nature — empty/bare `use` has no analog default → ''.
		default:
			return '';
	}
}

// ===============================================
// TRY DISPATCH WRAPPERS
// ===============================================

/**
 * Try-tag post-slot dispatch for `text` template.
 *
 * Reads $options['use'] to route between title-mode and custom-field-mode.
 *
 * @since 1.6.0
 */
function bws_try_text_post_dispatch( $post_id, $options, $instance ) {
	$use = bws_use_effective( 'text', $options );
	if ( 'title' === $use ) {
		return bws_post_title_core( $post_id, $options, $instance );
	}
	if ( 'fixed' === $use ) {
		return $post_id ? bws_fixed_text_read( $options, $instance ) : '';
	}
	return bws_post_custom_text_core( $post_id, $options, $instance );
}

/**
 * Try-tag repeater-ROW-slot dispatch for `text` template.
 *
 * A row is not an entity, so `use:title` REFUSES (empty). Spell the hop instead:
 * `rows,team_members;refs,lead_ref` then `use:title`.
 *
 * Takes the resolved SOURCE, not an id (a row has none).
 *
 * @since 1.21.0
 */
function bws_try_text_row_dispatch( $source, $options, $instance ) {
	$use = bws_use_effective( 'text', $options );
	if ( 'title' === $use ) {
		return '';
	}
	if ( 'fixed' === $use ) {
		return bws_fixed_text_read( $options, $instance );
	}
	return bws_row_custom_text_core( (array) $source, $options, $instance );
}

/**
 * Try-tag srcTermIn-slot dispatch for `text` template.
 *
 * @since 1.6.0
 */
function bws_try_text_term_dispatch( $term_id, $options, $instance ) {
	$use = bws_use_effective( 'text', $options );
	if ( 'title' === $use ) {
		return bws_term_title_core( $term_id, $options, $instance );
	}
	if ( 'fixed' === $use ) {
		return $term_id ? bws_fixed_text_read( $options, $instance ) : '';
	}
	return bws_term_custom_text_core( $term_id, $options, $instance );
}

/**
 * Try-tag repeater-ROW-slot dispatch for `content` template.
 *
 * Both analogs REFUSE (a row has no content/excerpt); only use:key reads. Via
 * bws_row_custom_text_core(): {{content|use:key}} and {{text|use:key}} read a key by
 * one rule, differing only in empty-read fallback, which a row read doesn't emit.
 *
 * Takes the resolved SOURCE, not an id (a row has none).
 *
 * @since 1.21.0
 */
function bws_try_content_row_dispatch( $source, $options, $instance ) {
	if ( 'key' !== bws_use_effective( 'content', $options ) ) {
		return '';
	}
	return bws_row_custom_text_core( (array) $source, $options, $instance );
}

/**
 * Try-tag repeater-ROW-slot dispatch for `image` template.
 *
 * `featured` REFUSES (a row has no featured image; reading one would print the
 * surrounding post's). Spell the hop: `rows,team_members;refs,lead_ref` + `use:featured`.
 *
 * Takes the resolved SOURCE, not an id. Also called by the BASE arm, so both read alike.
 *
 * @since 1.21.0
 */
function bws_try_image_row_dispatch( $source, $options, $instance ) {
	if ( 'featured' === bws_use_effective( 'image', $options ) ) {
		return '';
	}
	return bws_row_custom_image_core( (array) $source, $options, $instance );
}
