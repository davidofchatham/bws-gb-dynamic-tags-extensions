<?php
/**
 * Deprecated tag migration data.
 *
 * No deprecated tag is registered with GB or renders, except the four datetime tags
 * `datetime` / `try_datetime` replace (FW-81): those stay registered, hidden from the picker,
 * in base-tags.php. This file provides MigrationRegistry data, so the admin Tag Converter and
 * settings page can find and migrate old content.
 *
 * bws_deprecated_tag_notice() and bws_build_deprecation_preview_label() are
 * KEPT BY DESIGN with no callers — candidate starting points for FW-153 (an
 * editor warning on tags in a deprecation window). Do not remove them as dead code.
 *
 * @package BWS_Dynamic_Tags
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * Register deprecated dynamic tags (old names that delegate to new ones).
 *
 * @since 1.0.0
 * @invariant Body holds only the type:'tag' entries of tags that are STILL REGISTERED
 *            (hidden), today the four datetime tags (FW-81). Any other deprecated-tag family
 *            goes here ONLY if it needs live GB rendering again — otherwise its
 *            data belongs solely in bws_register_nxm_tag_migrations()
 *            and bws_register_early_deprecated_tag_migrations(). A tag kept out
 *            of the picker passes `hidden => true` to bws_gb_register_tag().
 */
function bws_register_deprecated_tags() {
	// ==========================================
	// THE FOUR TAGS `datetime` / `try_datetime` REPLACE (FW-81). Unlike the N×M entries these
	// tags are still REGISTERED (hidden from the picker, see bws_register_base_tags()) and
	// render as before, so `lifecycle` is set to `deprecated` (MigrationRegistry::register()
	// owns what it means). Hiding and declaring land together, and the lifecycle harness holds
	// them in agreement.
	// ==========================================

	foreach ( bws_datetime_legacy_tag_map() as $old_tag => $new_tag ) {
		\BWS\DynamicTags\MigrationRegistry::register( array(
			'old_tag'            => $old_tag,
			'new_tag'            => $new_tag,
			'lifecycle'          => 'deprecated',
			'transform_callback' => 'bws_migrate_datetime_legacy_tag',
		) );
	}
}
// Registration is called directly from bws_dynamic_tags_register_all() in the main plugin file.

/**
 * The four old datetime tags and the tag each becomes (FW-81): the one list the registrations
 * above and the converter's rewrite below both read.
 *
 * @since 1.26.0
 * @return array<string,string> Old tag name => replacement tag name.
 */
function bws_datetime_legacy_tag_map(): array {
	return array(
		'datetime_single'     => 'datetime',
		'datetime_range'      => 'datetime',
		'try_datetime_single' => 'try_datetime',
		'try_datetime_range'  => 'try_datetime',
	);
}

/**
 * What the Migration Tool does with one stored old datetime tag string (FW-81).
 *
 * THE ONE PLAN the run (bws_migrate_datetime_legacy_tag(), the four entries' transform) and the
 * scan report (bws_modifier_skip_reason_for_tag()) both ask, so the report cannot list a skip
 * the run does not make or the reverse. A string that is not one of the four old tags comes
 * back unchanged with no skip.
 *
 * Steps, in this order:
 * 1. The option cascade the OLD name owns runs first. It would otherwise never run: the rename
 *    below ends the string's life under the old name, and the migration run reads option entries
 *    after tag entries (TagConverter::migrate_string()), so a `source` or pre-1.6 key on an old
 *    datetime tag would be carried over unrepaired (report-run-agreement-census-test.php §C3.7, §C3.8).
 * 2. An end-only range is SKIPPED, reported (`range_without_start`) and left whole under its old
 *    name. What counts is bws_datetime_legacy_range_is_end_only()'s, not restated here.
 * 3. The six old keys become `key` through bws_datetime_legacy_reads_rewrite(), the rule the
 *    editor's mount step shares, and the tag takes the replacement's name. A `try_` tag's `key`
 *    goes into slot A as `key(…)` (bws_datetime_legacy_key_to_slot_a()), because `try_datetime`
 *    reads per slot; slots 2+ state no read and so reuse it.
 * 4. Where that rule leaves the options alone (a tag the editor's mount step already rewrote, or one
 *    whose keys cannot be rewritten), a rename on its own is made only when it moves no output.
 *    The merged tag derives its mode from the options and reads `use`, which the old tags ignore, so
 *    a range that states no read at all, a single stating a range key or a `use`, and a single
 *    holding `;` or `+` in a read (the old single read the whole string as one field) are left under
 *    their old name, unreported. (A single that states no read is renamed: it prints its fallback
 *    either way, measured on seven contexts.) Such a tag keeps rendering as it does today.
 *
 * @since 1.26.0
 * @param string $tag_string The tag string as stored in post content.
 * @return array{string:string, skip:string} The string the run writes (the input when nothing
 *         changes), and `range_without_start` when step 2 skipped it, else ''.
 */
function bws_datetime_legacy_plan( string $tag_string ): array {
	$unchanged = array( 'string' => $tag_string, 'skip' => '' );
	$reg       = 'BWS\DynamicTags\MigrationRegistry';

	if ( ! class_exists( $reg ) ) {
		return $unchanged;
	}

	[ $name ] = $reg::parse_tag_string( $tag_string );
	$new_name = bws_datetime_legacy_tag_map()[ $name ] ?? '';

	// Without the datetime rule loaded nothing is rewritten: the fail-closed direction.
	if ( '' === $new_name || ! function_exists( 'bws_datetime_legacy_reads_rewrite' ) ) {
		return $unchanged;
	}

	$range         = (bool) bws_datetime_family( $name );
	[ , $options ] = $reg::parse_tag_string( $reg::apply_option_migration( $name, $tag_string ) );

	if ( $range && bws_datetime_legacy_range_is_end_only( $options ) ) {
		return array( 'string' => $tag_string, 'skip' => 'range_without_start' );
	}

	$range_keys = array( 'startKey', 'startTimeKey', 'endKey', 'endTimeKey' );
	$plain      = static function ( $value ): bool {
		return is_scalar( $value ) && false === strpbrk( (string) $value, ';+' );
	};

	if ( isset( $options['use'] ) || ( ! $range && array_intersect_key( $options, array_flip( $range_keys ) ) ) ) {
		return $unchanged;
	}

	$try       = 0 === strpos( $new_name, 'try_' );
	$rewritten = bws_datetime_legacy_reads_rewrite( $options, $range, $try );

	if ( null === $rewritten ) {
		if ( $range ) {
			$states_read = '' !== trim( (string) ( $options['startKey'] ?? '' ) ) . trim( (string) ( $options['startTimeKey'] ?? '' ) ) . trim( (string) ( $options['key'] ?? '' ) );
			if ( ! $states_read ) {
				return $unchanged;
			}
		} elseif ( array_key_exists( 'timeKey', $options ) || ! $plain( $options['key'] ?? '' ) ) {
			return $unchanged;
		}
		$rewritten = $options;
		if ( $try ) {
			// A slot's read cannot hold an old key the rule declined (an operand holding `;` or `+`),
			// and `try_datetime` would ignore it: that tag keeps its old name.
			$rewritten = array_intersect_key( $options, array_flip( array_merge( $range_keys, array( 'timeKey' ) ) ) )
				? null
				: bws_datetime_legacy_key_to_slot_a( $options );
			if ( null === $rewritten ) {
				return $unchanged;
			}
		}
	}

	return array(
		'string' => $reg::format_tag_string( $new_name, bws_serialization_order_sort_map( $rewritten ) ),
		'skip'   => '',
	);
}

/**
 * The four old datetime entries' `transform_callback`: rename to the replacement tag and rewrite
 * the options (FW-81). The plan is bws_datetime_legacy_plan()'s; a chained rename from an older
 * name reaches this on its last hop, so the rewrite runs once.
 *
 * @since 1.26.0
 * @param string $tag_string The tag string as stored in post content.
 * @return string The rewritten string, or the input unchanged.
 */
function bws_migrate_datetime_legacy_tag( string $tag_string ): string {
	return bws_datetime_legacy_plan( $tag_string )['string'];
}

// ===============================================
// DEPRECATED TAG HELPERS
// ===============================================

/**
 * Emit a deprecation notice for a renamed tag.
 *
 * Only triggers when WP_DEBUG is enabled, using WordPress's _doing_it_wrong().
 * Available for external plugins to call from their own deprecated tag callbacks.
 *
 * @internal Uncalled by design (see the file header); also a public affordance
 *           for external plugins.
 * @since 1.0.0
 * @param string $old_tag The deprecated tag name.
 * @param string $new_tag The replacement tag name.
 * @param string $since   The plugin version when the tag was deprecated. Default '1.0.0'.
 */
function bws_deprecated_tag_notice( string $old_tag, string $new_tag, string $since = '1.0.0' ) {
	if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		_doing_it_wrong(
			sprintf( 'Dynamic tag: %s', $old_tag ),
			sprintf(
				/* translators: 1: deprecated tag name, 2: replacement tag name */
				__( 'The "%1$s" dynamic tag is deprecated. Use "%2$s" instead.', 'generateblocks' ),
				$old_tag,
				$new_tag
			),
			$since
		);
	}
}

/**
 * Build an editor preview label for a deprecated tag.
 *
 * Returns a bracket-format warning string consistent with bws_build_preview_label().
 * When a MigrationRegistry entry exists, shows the actual migrated tag string using
 * the current option values. When no migration path exists, shows the old tag name
 * with a "no replacement" notice.
 *
 * @internal Uncalled by design (see the file header).
 * @since 1.6.0
 * @param string      $old_tag          Deprecated tag name.
 * @param array       $old_options      Parsed options from the old tag (old key format).
 * @param string|null $new_tag_override When set, display this literal string as the replacement
 *                                      (used for early deprecated tags not in MigrationRegistry).
 * @return string Bracket-format preview label.
 */
function bws_build_deprecation_preview_label( string $old_tag, array $old_options, ?string $new_tag_override = null ): string {
	$old_display = '{{' . $old_tag . '}}';

	if ( null !== $new_tag_override ) {
		return '[⚠ ' . $old_display . ' deprecated — use ' . $new_tag_override . ']';
	}

	if ( ! \BWS\DynamicTags\MigrationRegistry::has_migration_path( $old_tag ) ) {
		return '[⚠ ' . $old_display . ' deprecated — no replacement]';
	}

	// GB injects tag_name into every $options array — strip it before reconstructing the tag string.
	$clean_options = array_diff_key( $old_options, array( 'tag_name' => true ) );
	$old_str = \BWS\DynamicTags\MigrationRegistry::format_tag_string( $old_tag, $clean_options );
	$new_str = \BWS\DynamicTags\MigrationRegistry::transform_tag( $old_tag, $old_str );

	return '[⚠ ' . $old_display . ' deprecated — use ' . $new_str . ']';
}


// ===============================================
// V1 DEPRECATED TAG WRAPPERS (N×M → BASE TAGS) — migration data only
// ===============================================

/**
 * Register deprecated wrappers for all N×M source × template generated tags.
 *
 * Migration data only. Each entry provides source_inject, option_renames, value_renames,
 * fixed_options, datetime_transforms, combine_options, and transform_callback for the
 * Tag Converter pipeline. No runtime callbacks or GB registration data.
 *
 * MIGRATION TARGET RULES — new_tag must be a real registered tag name:
 *
 *   Post-context old tags  → bare base tag: image, text, title, permalink,
 *                            content, datetime_single, datetime_range.
 *
 *   Term-context old tags  → term_ modifier tag: term_image, term_text,
 *                            term_title, term_content, term_permalink,
 *                            term_datetime_single, term_datetime_range.
 *
 * 'src:term' is NOT a valid src value. term_ modifier tags are a separate GB
 * tag family (gb_type='term') — they do not accept a 'src' option at all.
 * Never use new_tag:'image' + source_inject:'term'; use new_tag:'term_image'.
 *
 * @invariant Every register() call here carries ONLY migration keys (old_tag,
 *            new_tag, source_inject, option_renames, value_renames, fixed_options,
 *            datetime_transforms, combine_options, required_options, since,
 *            transform_callback, gb_link_remap) — never callback/options/title/
 *            description/supports/gb_type (GB-registration fields).
 *            transform_callback is a migration-pipeline hook
 *            (MigrationRegistry::run_transform()), not a GB renderer — keep it.
 * @invariant Never delete the second_related_post_* (15) or
 *            post_term_related_post_* (10) foreach blocks wholesale: losing
 *            them silently empties the settings page's "no migration path"
 *            list and starves the Tag Converter of ~25 entries.
 * @invariant $rel_renames (and every var merged from it) maps BOTH 'key' and
 *            'rel' → 'ref'. 'key' is the legacy pre-'rel' spelling for the same
 *            relationship field; RelatedPost::resolve_id() still fallback-accepts
 *            it. Map 'key' before 'rel' so 'rel' wins if a tag string has both.
 *
 * @since 1.6.0
 */
function bws_register_nxm_tag_migrations() {
	$since = '1.6.0';
	$reg   = 'BWS\DynamicTags\DeprecatedTagRegistry';

	// Shared migration option_renames maps (old key → new key).
	$content_renames = array( 'fallback_text' => 'fallback', 'type' => 'use' );
	$content_values  = array( 'use' => array( 'custom_field' => 'key' ) );
	$ct_renames      = array( 'fallback_text' => 'fallback' );
	$fi_renames      = array( 'return_type' => 'as', 'id' => 'fallback' );
	$ci_renames      = array( 'return_type' => 'as', 'fallback_url' => 'fallback', 'id' => 'fallback', 'field_key' => 'key' );
	$cds_renames     = array( 'date_time_field' => 'key', 'fallback_text' => 'fallback' );
	$cdr_renames     = array( 'start_field' => 'startKey', 'end_field' => 'endKey', 'separator' => 'rangeSep', 'fallback_text' => 'fallback' );
	$cdts_renames    = array( 'date_time_field' => 'key', 'time_field' => 'timeKey', 'fallback_text' => 'fallback' );
	$cdtr_renames    = bws_datetime_range_option_renames();

	// Related-source renames (see the @invariant above). Used by the related_post and
	// term_related_post entries; second_related_post/post_term_related_post use
	// rel/rel1/rel2 only (no legacy 'key' alias ever existed for those).
	$rel_renames      = array( 'key' => 'ref', 'rel' => 'ref' );
	$rel_content_renames = array_merge( $rel_renames, $content_renames );
	$rel_ct_renames      = array_merge( $rel_renames, $ct_renames );
	$rel_fi_renames      = array_merge( $rel_renames, $fi_renames );
	$rel_ci_renames      = array_merge( $rel_renames, $ci_renames );
	$rel_cds_renames     = array_merge( $rel_renames, $cds_renames );
	$rel_cdr_renames     = array_merge( $rel_renames, $cdr_renames );
	$rel_cdts_renames    = array_merge( $rel_renames, $cdts_renames );
	$rel_cdtr_renames    = array_merge( $rel_renames, $cdtr_renames );

	// try_ slot renames: src_1 dropped (post default); slots 2-5 renamed.
	// Empty-string new_key = drop the option (handled by MigrationRegistry::run_transform).
	$try_src_renames  = array(
		'src_1' => '',      'rel_1' => 'ref',
		'src_2' => '2-src', 'rel_2' => '2-ref',
		'src_3' => '3-src', 'rel_3' => '3-ref',
		'src_4' => '4-src', 'rel_4' => '4-ref',
		'src_5' => '5-src', 'rel_5' => '5-ref',
	);
	$try_src_values   = array(
		'2-src' => array( 'related' => 'ref', 'related_post' => 'ref' ),
		'3-src' => array( 'related' => 'ref', 'related_post' => 'ref' ),
		'4-src' => array( 'related' => 'ref', 'related_post' => 'ref' ),
		'5-src' => array( 'related' => 'ref', 'related_post' => 'ref' ),
	);
	$try_key_renames  = array( 'key_1' => 'key', 'key_2' => '2-key', 'key_3' => '3-key', 'key_4' => '4-key', 'key_5' => '5-key' );
	$try_ct_renames   = array_merge( $try_key_renames, $try_src_renames );
	$try_ci_renames   = array_merge( array( 'return_type' => 'as' ), $try_key_renames, $try_src_renames );
	$try_cds_renames  = array_merge( $cds_renames,  $try_src_renames );
	$try_cdr_renames  = array_merge( $cdr_renames,  $try_src_renames );
	$try_cdts_renames = array_merge( $cdts_renames, $try_src_renames );
	$try_cdtr_renames = array_merge( $cdtr_renames, $try_src_renames );

	// Shared fixed_options.
	$fi_fixed      = array( 'use' => 'featured' );
	$date_fixed    = array( 'as' => 'date' );

	// Term-extraction migration: old `tax:<slug>` → new `srcTermIn:<slug>`.
	// Term-extraction deprecated tags always carry a `tax` value, so a plain rename
	// suffices; the new key both signals the term hop and supplies the slug.
	// `taxonomy` is the older spelling of `tax`. A tag carrying both keeps `tax`'s value, so
	// `taxonomy` is listed first.
	$srcterm_renames = array( 'taxonomy' => 'srcTermIn', 'tax' => 'srcTermIn' );

	// ==========================================
	// POST SOURCE (source_inject: '')
	// ==========================================

	$reg::register( array(
		'old_tag'                   => 'post_content',
		'new_tag'                   => 'content',
		'since'                     => $since,
		'source_inject'             => '',
		'option_renames'            => $content_renames,
		'value_renames'             => $content_values,
		'drop_unrecognized_options' => true,
	) );

	$reg::register( array(
		'old_tag'        => 'post_custom_text',
		'new_tag'        => 'text',
		'since'          => $since,
		'source_inject'  => '',
		'option_renames' => $ct_renames,
	) );

	$reg::register( array(
		'old_tag'        => 'post_featured_image',
		'new_tag'        => 'image',
		'since'          => $since,
		'source_inject'  => '',
		'option_renames' => $fi_renames,
		'fixed_options'  => $fi_fixed,
	) );

	$reg::register( array(
		'old_tag'        => 'post_custom_image',
		'new_tag'        => 'image',
		'since'          => $since,
		'source_inject'  => '',
		'option_renames' => $ci_renames,
	) );

	$reg::register( array(
		'old_tag'             => 'post_custom_date_single',
		'new_tag'             => 'datetime_single',
		'since'               => $since,
		'source_inject'       => '',
		'option_renames'      => $cds_renames,
		'fixed_options'       => $date_fixed,
		'datetime_transforms' => true,
	) );

	$reg::register( array(
		'old_tag'             => 'post_custom_date_range',
		'new_tag'             => 'datetime_range',
		'since'               => $since,
		'source_inject'       => '',
		'option_renames'      => $cdr_renames,
		'fixed_options'       => $date_fixed,
		'datetime_transforms' => true,
	) );

	$reg::register( array(
		'old_tag'             => 'post_custom_datetime_single',
		'new_tag'             => 'datetime_single',
		'since'               => $since,
		'source_inject'       => '',
		'option_renames'      => $cdts_renames,
		'datetime_transforms' => true,
	) );

	$reg::register( array(
		'old_tag'             => 'post_custom_datetime_range',
		'new_tag'             => 'datetime_range',
		'since'               => $since,
		'source_inject'       => '',
		'option_renames'      => $cdtr_renames,
		'datetime_transforms' => true,
	) );

	// Post → Term extraction.
	$reg::register( array(
		'old_tag'          => 'post_term_title',
		'new_tag'          => 'title',
		'since'            => $since,
		'source_inject'    => '',
		'option_renames'   => $srcterm_renames,
		'gb_link_remap'    => true,
		'required_options' => array( 'srcTermIn' ),
	) );

	$reg::register( array(
		'old_tag'          => 'post_term_permalink',
		'new_tag'          => 'permalink',
		'since'            => $since,
		'source_inject'    => '',
		'option_renames'   => $srcterm_renames,
		'required_options' => array( 'srcTermIn' ),
	) );

	$reg::register( array(
		'old_tag'          => 'post_term_description',
		'new_tag'          => 'content',
		'since'            => $since,
		'source_inject'    => '',
		'option_renames'   => $srcterm_renames,
		'required_options' => array( 'srcTermIn' ),
	) );

	$reg::register( array(
		'old_tag'          => 'post_term_custom_text',
		'new_tag'          => 'text',
		'since'            => $since,
		'source_inject'    => '',
		'option_renames'   => array_merge( $ct_renames, $srcterm_renames ),
		'gb_link_remap'    => true,
		'required_options' => array( 'srcTermIn' ),
	) );

	$reg::register( array(
		'old_tag'          => 'post_term_custom_image',
		'new_tag'          => 'image',
		'since'            => $since,
		'source_inject'    => '',
		'option_renames'   => array_merge( $ci_renames, $srcterm_renames ),
		'required_options' => array( 'srcTermIn' ),
	) );

	// ==========================================
	// RELATED POST SOURCE (source_inject: 'ref')
	// ==========================================

	$reg::register( array(
		'old_tag'        => 'related_post_title',
		'new_tag'        => 'title',
		'since'          => $since,
		'source_inject'  => 'ref',
		'option_renames' => $rel_renames,
		'gb_link_remap'  => true,
	) );

	$reg::register( array(
		'old_tag'            => 'related_post_content',
		'new_tag'            => 'content',
		'since'              => $since,
		// target_field-aware transform: branches new_tag on target_field value.
		// Old tag used 'key' (not 'rel') for the relationship field.
		'transform_callback' => static function ( string $tag_string ): string {
			[ , $options ] = \BWS\DynamicTags\MigrationRegistry::parse_tag_string( $tag_string );

			$target_field = $options['target_field'] ?? 'post_title';
			$rel_key      = $options['key'] ?? $options['rel'] ?? '';
			$custom_field = $options['custom_field'] ?? '';

			// Map link_to/link_field/new_window → linkTo/linkKey/newTab (V10).
			$old_link_to    = $options['link_to']    ?? '';
			$old_link_field = $options['link_field']  ?? '';
			$old_new_window = array_key_exists( 'new_window', $options );
			$link_extra = array();
			if ( 'post' === $old_link_to ) {
				$link_extra['linkTo'] = 'permalink';
			} elseif ( 'custom' === $old_link_to ) {
				$link_extra['linkTo'] = 'key';
				if ( '' !== $old_link_field ) {
					$link_extra['linkKey'] = $old_link_field;
				}
			}
			if ( $old_new_window && ! empty( $link_extra ) ) {
				$link_extra['newTab'] = true;
			}

			// Drop all old-tag-specific keys that have no current-tag equivalent.
			$drop = array( 'target_field', 'custom_field', 'link_to', 'link_field', 'new_window', 'separator', 'limit', 'id', 'fallback_text', 'type', 'key', 'rel' );
			foreach ( $drop as $k ) {
				unset( $options[ $k ] );
			}

			switch ( $target_field ) {
				case 'post_content':
					$new_tag    = 'content';
					$extra      = array();
					$link_extra = array(); // content tag excluded from link wrap.
					break;
				case 'post_excerpt':
					$new_tag    = 'content';
					$extra      = array( 'use' => 'excerpt' );
					$link_extra = array(); // content tag excluded from link wrap.
					break;
				case 'custom':
					$new_tag = 'text';
					$extra   = '' !== $custom_field ? array( 'key' => $custom_field ) : array();
					break;
				default: // 'post_title' and absent (default was post_title).
					$new_tag = 'title';
					$extra   = array();
					break;
			}

			$new_options = array_merge( array( 'src' => 'ref' ), '' !== $rel_key ? array( 'ref' => $rel_key ) : array(), $link_extra, $extra, $options );

			return \BWS\DynamicTags\MigrationRegistry::format_tag_string( $new_tag, $new_options );
		},
		'drop_unrecognized_options' => true,
	) );

	$reg::register( array(
		'old_tag'        => 'related_post_permalink',
		'new_tag'        => 'permalink',
		'since'          => $since,
		'source_inject'  => 'ref',
		'option_renames' => $rel_renames,
	) );

	$reg::register( array(
		'old_tag'        => 'related_post_custom_text',
		'new_tag'        => 'text',
		'since'          => $since,
		'source_inject'  => 'ref',
		'option_renames' => $rel_ct_renames,
		'gb_link_remap'  => true,
	) );

	$reg::register( array(
		'old_tag'        => 'related_post_featured_image',
		'new_tag'        => 'image',
		'since'          => $since,
		'source_inject'  => 'ref',
		'option_renames' => $rel_fi_renames,
		'fixed_options'  => $fi_fixed,
	) );

	$reg::register( array(
		'old_tag'        => 'related_post_custom_image',
		'new_tag'        => 'image',
		'since'          => $since,
		'source_inject'  => 'ref',
		'option_renames' => $rel_ci_renames,
	) );

	$reg::register( array(
		'old_tag'             => 'related_post_custom_date_single',
		'new_tag'             => 'datetime_single',
		'since'               => $since,
		'source_inject'       => 'ref',
		'option_renames'      => $rel_cds_renames,
		'fixed_options'       => $date_fixed,
		'datetime_transforms' => true,
	) );

	$reg::register( array(
		'old_tag'             => 'related_post_custom_date_range',
		'new_tag'             => 'datetime_range',
		'since'               => $since,
		'source_inject'       => 'ref',
		'option_renames'      => $rel_cdr_renames,
		'fixed_options'       => $date_fixed,
		'datetime_transforms' => true,
	) );

	$reg::register( array(
		'old_tag'             => 'related_post_custom_datetime_single',
		'new_tag'             => 'datetime_single',
		'since'               => $since,
		'source_inject'       => 'ref',
		'option_renames'      => $rel_cdts_renames,
		'datetime_transforms' => true,
	) );

	$reg::register( array(
		'old_tag'             => 'related_post_custom_datetime_range',
		'new_tag'             => 'datetime_range',
		'since'               => $since,
		'source_inject'       => 'ref',
		'option_renames'      => $rel_cdtr_renames,
		'datetime_transforms' => true,
	) );

	// Related Post → Term extraction.
	$reg::register( array(
		'old_tag'          => 'related_post_term_title',
		'new_tag'          => 'title',
		'since'            => $since,
		'source_inject'    => 'ref',
		'option_renames'   => array_merge( $rel_renames, $srcterm_renames ),
		'required_options' => array( 'srcTermIn' ),
	) );

	$reg::register( array(
		'old_tag'          => 'related_post_term_permalink',
		'new_tag'          => 'permalink',
		'since'            => $since,
		'source_inject'    => 'ref',
		'option_renames'   => array_merge( $rel_renames, $srcterm_renames ),
		'required_options' => array( 'srcTermIn' ),
	) );

	$reg::register( array(
		'old_tag'          => 'related_post_term_description',
		'new_tag'          => 'content',
		'since'            => $since,
		'source_inject'    => 'ref',
		'option_renames'   => array_merge( $rel_renames, $srcterm_renames ),
		'required_options' => array( 'srcTermIn' ),
	) );

	$reg::register( array(
		'old_tag'          => 'related_post_term_custom_text',
		'new_tag'          => 'text',
		'since'            => $since,
		'source_inject'    => 'ref',
		'option_renames'   => array_merge( $rel_ct_renames, $srcterm_renames ),
		'required_options' => array( 'srcTermIn' ),
	) );

	$reg::register( array(
		'old_tag'          => 'related_post_term_custom_image',
		'new_tag'          => 'image',
		'since'            => $since,
		'source_inject'    => 'ref',
		'option_renames'   => array_merge( $rel_ci_renames, $srcterm_renames ),
		'required_options' => array( 'srcTermIn' ),
	) );

	// ==========================================
	// TERM RELATED POST SOURCE (source_inject: 'ref')
	// ==========================================

	$reg::register( array(
		'old_tag'        => 'term_related_post_title',
		'new_tag'        => 'term_title',
		'since'          => $since,
		'source_inject'  => 'ref',
		'option_renames' => $rel_renames,
		'gb_link_remap'  => true,
	) );

	$reg::register( array(
		'old_tag'                   => 'term_related_post_content',
		'new_tag'                   => 'term_content',
		'since'                     => $since,
		'source_inject'             => 'ref',
		'option_renames'            => $rel_content_renames,
		'value_renames'             => $content_values,
		'drop_unrecognized_options' => true,
	) );

	$reg::register( array(
		'old_tag'        => 'term_related_post_permalink',
		'new_tag'        => 'term_permalink',
		'since'          => $since,
		'source_inject'  => 'ref',
		'option_renames' => $rel_renames,
	) );

	$reg::register( array(
		'old_tag'        => 'term_related_post_custom_text',
		'new_tag'        => 'term_text',
		'since'          => $since,
		'source_inject'  => 'ref',
		'option_renames' => $rel_ct_renames,
		'gb_link_remap'  => true,
	) );

	$reg::register( array(
		'old_tag'        => 'term_related_post_featured_image',
		'new_tag'        => 'term_image',
		'since'          => $since,
		'source_inject'  => 'ref',
		'option_renames' => $rel_fi_renames,
		'fixed_options'  => $fi_fixed,
	) );

	$reg::register( array(
		'old_tag'        => 'term_related_post_custom_image',
		'new_tag'        => 'term_image',
		'since'          => $since,
		'source_inject'  => 'ref',
		'option_renames' => $rel_ci_renames,
	) );

	$reg::register( array(
		'old_tag'             => 'term_related_post_custom_date_single',
		'new_tag'             => 'term_datetime_single',
		'since'               => $since,
		'source_inject'       => 'ref',
		'option_renames'      => $rel_cds_renames,
		'fixed_options'       => $date_fixed,
		'datetime_transforms' => true,
	) );

	$reg::register( array(
		'old_tag'             => 'term_related_post_custom_date_range',
		'new_tag'             => 'term_datetime_range',
		'since'               => $since,
		'source_inject'       => 'ref',
		'option_renames'      => $rel_cdr_renames,
		'fixed_options'       => $date_fixed,
		'datetime_transforms' => true,
	) );

	$reg::register( array(
		'old_tag'             => 'term_related_post_custom_datetime_single',
		'new_tag'             => 'term_datetime_single',
		'since'               => $since,
		'source_inject'       => 'ref',
		'option_renames'      => $rel_cdts_renames,
		'datetime_transforms' => true,
	) );

	$reg::register( array(
		'old_tag'             => 'term_related_post_custom_datetime_range',
		'new_tag'             => 'term_datetime_range',
		'since'               => $since,
		'source_inject'       => 'ref',
		'option_renames'      => $rel_cdtr_renames,
		'datetime_transforms' => true,
	) );

	// Term→Rel. Post → Term extraction.
	$reg::register( array(
		'old_tag'          => 'term_related_post_term_title',
		'new_tag'          => 'term_title',
		'since'            => $since,
		'source_inject'    => 'ref',
		'option_renames'   => array_merge( $rel_renames, $srcterm_renames ),
		'required_options' => array( 'srcTermIn' ),
	) );

	$reg::register( array(
		'old_tag'          => 'term_related_post_term_permalink',
		'new_tag'          => 'term_permalink',
		'since'            => $since,
		'source_inject'    => 'ref',
		'option_renames'   => array_merge( $rel_renames, $srcterm_renames ),
		'required_options' => array( 'srcTermIn' ),
	) );

	$reg::register( array(
		'old_tag'          => 'term_related_post_term_description',
		'new_tag'          => 'term_content',
		'since'            => $since,
		'source_inject'    => 'ref',
		'option_renames'   => array_merge( $rel_renames, $srcterm_renames ),
		'required_options' => array( 'srcTermIn' ),
	) );

	$reg::register( array(
		'old_tag'          => 'term_related_post_term_custom_text',
		'new_tag'          => 'term_text',
		'since'            => $since,
		'source_inject'    => 'ref',
		'option_renames'   => array_merge( $rel_ct_renames, $srcterm_renames ),
		'required_options' => array( 'srcTermIn' ),
	) );

	$reg::register( array(
		'old_tag'          => 'term_related_post_term_custom_image',
		'new_tag'          => 'term_image',
		'since'            => $since,
		'source_inject'    => 'ref',
		'option_renames'   => array_merge( $rel_ci_renames, $srcterm_renames ),
		'required_options' => array( 'srcTermIn' ),
	) );

	// ==========================================
	// TERM CONTEXT N×M TAGS (description template + term-context custom field templates)
	// ==========================================

	$reg::register( array(
		'old_tag'  => 'term_description',
		'new_tag'  => 'term_content',
		'since'    => $since,
	) );

	$reg::register( array(
		'old_tag'        => 'term_custom_text',
		'new_tag'        => 'term_text',
		'since'          => $since,
		'option_renames' => $ct_renames,
	) );

	$reg::register( array(
		'old_tag'        => 'term_custom_image',
		'new_tag'        => 'term_image',
		'since'          => $since,
		'option_renames' => $ci_renames,
	) );

	$reg::register( array(
		'old_tag'             => 'term_custom_date_single',
		'new_tag'             => 'term_datetime_single',
		'since'               => $since,
		'option_renames'      => $cds_renames,
		'fixed_options'       => $date_fixed,
		'datetime_transforms' => true,
	) );

	$reg::register( array(
		'old_tag'             => 'term_custom_date_range',
		'new_tag'             => 'term_datetime_range',
		'since'               => $since,
		'option_renames'      => $cdr_renames,
		'fixed_options'       => $date_fixed,
		'datetime_transforms' => true,
	) );

	$reg::register( array(
		'old_tag'             => 'term_custom_datetime_single',
		'new_tag'             => 'term_datetime_single',
		'since'               => $since,
		'option_renames'      => $cdts_renames,
		'datetime_transforms' => true,
	) );

	$reg::register( array(
		'old_tag'             => 'term_custom_datetime_range',
		'new_tag'             => 'term_datetime_range',
		'since'               => $since,
		'option_renames'      => $cdtr_renames,
		'datetime_transforms' => true,
	) );

	// ==========================================
	// TRY_ DEPRECATED WRAPPERS
	// Old N×M try_ tags used src_N/key_N/rel_N slot options.
	// Migration: src_1 dropped (post default); slots 2-5 renamed to N-src/N-ref/N-key.
	// Value rename: 'related'/'related_post' → 'ref' on N-src keys.
	// ==========================================

	$reg::register( array(
		'old_tag'        => 'try_custom_text',
		'new_tag'        => 'try_text',
		'since'          => $since,
		'option_renames' => $try_ct_renames,
		'value_renames'  => $try_src_values,
	) );

	$reg::register( array(
		'old_tag'        => 'try_featured_image',
		'new_tag'        => 'try_image',
		'since'          => $since,
		'option_renames' => $try_src_renames,
		'value_renames'  => $try_src_values,
		'fixed_options'  => $fi_fixed,
	) );

	$reg::register( array(
		'old_tag'        => 'try_custom_image',
		'new_tag'        => 'try_image',
		'since'          => $since,
		'option_renames' => $try_ci_renames,
		'value_renames'  => $try_src_values,
	) );

	$reg::register( array(
		'old_tag'             => 'try_custom_date_single',
		'new_tag'             => 'try_datetime_single',
		'since'               => $since,
		'option_renames'      => $try_cds_renames,
		'value_renames'       => $try_src_values,
		'fixed_options'       => $date_fixed,
		'datetime_transforms' => true,
	) );

	$reg::register( array(
		'old_tag'             => 'try_custom_date_range',
		'new_tag'             => 'try_datetime_range',
		'since'               => $since,
		'option_renames'      => $try_cdr_renames,
		'value_renames'       => $try_src_values,
		'fixed_options'       => $date_fixed,
		'datetime_transforms' => true,
	) );

	$reg::register( array(
		'old_tag'             => 'try_custom_datetime_single',
		'new_tag'             => 'try_datetime_single',
		'since'               => $since,
		'option_renames'      => $try_cdts_renames,
		'value_renames'       => $try_src_values,
		'datetime_transforms' => true,
	) );

	$reg::register( array(
		'old_tag'             => 'try_custom_datetime_range',
		'new_tag'             => 'try_datetime_range',
		'since'               => $since,
		'option_renames'      => $try_cdtr_renames,
		'value_renames'       => $try_src_values,
		'datetime_transforms' => true,
	) );

	// ==========================================
	// SECOND RELATED POST / POST→TERM→RELATED POST — source chains.
	//
	//   second_related_post_*     (15)  →  src:refs,<rel>;refs,<rel_2>
	//   post_term_related_post_*  (10)  →  src:terms,<tax>;refs,<rel>
	//
	// Never delete a register() call just for lacking migration data (see the
	// function's @invariant). Risk is ONE-DIRECTIONAL: these tags render nothing
	// unmigrated, so migration has no working output to break.
	// ==========================================

	foreach ( array(
		'second_related_post_title',
		'second_related_post_content',
		'second_related_post_permalink',
		'second_related_post_custom_text',
		'second_related_post_featured_image',
		'second_related_post_custom_image',
		'second_related_post_custom_date_single',
		'second_related_post_custom_date_range',
		'second_related_post_custom_datetime_single',
		'second_related_post_custom_datetime_range',
		'second_related_post_term_title',
		'second_related_post_term_permalink',
		'second_related_post_term_description',
		'second_related_post_term_custom_text',
		'second_related_post_term_custom_image',
	) as $old_tag ) {
		$reg::register( array(
			'old_tag'            => $old_tag,
			'new_tag'            => bws_nxm_chain_target( $old_tag, 'second_related_post_' ),
			'since'              => $since,
			'transform_callback' => 'bws_migrate_second_related_post_chain',
			'gb_link_remap'      => true,
		) );
	}

	foreach ( array(
		'post_term_related_post_title',
		'post_term_related_post_content',
		'post_term_related_post_permalink',
		'post_term_related_post_custom_text',
		'post_term_related_post_featured_image',
		'post_term_related_post_custom_image',
		'post_term_related_post_custom_date_single',
		'post_term_related_post_custom_date_range',
		'post_term_related_post_custom_datetime_single',
		'post_term_related_post_custom_datetime_range',
	) as $old_tag ) {
		$reg::register( array(
			'old_tag'            => $old_tag,
			'new_tag'            => bws_nxm_chain_target( $old_tag, 'post_term_related_post_' ),
			'since'              => $since,
			'transform_callback' => 'bws_migrate_post_term_related_post_chain',
			'gb_link_remap'      => true,
		) );
	}
}

// ===============================================
// EARLY DEPRECATED TAG MIGRATIONS (pre-v1.6 tags)
// ===============================================

/**
 * The pre-1.6 range-tag option renames: every `*_field`, the two separators and the fallback.
 *
 * ONE MAP for the N×M range entries, the hand-written `post_acf_date_time_range` entry and the
 * live-tag `datetime_range` option entry, so a key cannot be renamed by one and left behind by
 * another (a left-behind key reaches the Migration Tool's ownership guard as unknown vocabulary
 * and the tag is declined).
 *
 * @since 1.24.0
 * @return array<string,string> Old option key => new option key.
 */
function bws_datetime_range_option_renames(): array {
	return array(
		'start_field'         => 'startKey',
		'start_time_field'    => 'startTimeKey',
		'end_field'           => 'endKey',
		'end_time_field'      => 'endTimeKey',
		'separator'           => 'rangeSep',
		'date_time_separator' => 'timeSep',
		'fallback_text'       => 'fallback',
	);
}

/**
 * Register MigrationRegistry entries for the eight early deprecated tags.
 *
 * Pre-1.6 tags, older than bws_register_nxm_tag_migrations(). Called from
 * bws_dynamic_tags_register_all() after it.
 *
 * @since 1.6.0
 * @invariant MigrationRegistry::get_deprecated_tag_names() returns the same set
 *            of 8 tag names before and after any future edit here; no entry
 *            carries a `callback` key (GB-registration wiring — do not re-add).
 */
function bws_register_early_deprecated_tag_migrations(): void {
	$reg   = 'BWS\DynamicTags\MigrationRegistry';
	$since = '1.0.0';

	// current_post_featured_image → image (use:featured).
	// Old options: return_type (→ as). No field key.
	$reg::register( array(
		'type'           => 'tag',
		'old_tag'        => 'current_post_featured_image',
		'new_tag'        => 'image',
		'since'          => $since,
		'source_inject'  => '',
		'option_renames' => array( 'return_type' => 'as', 'id' => 'fallback' ),
		'fixed_options'  => array( 'use' => 'featured' ),
	) );

	// current_post_meta_image → image.
	// Old options: meta_key (→ key), return_type (→ as), id (→ fallback).
	$reg::register( array(
		'type'           => 'tag',
		'old_tag'        => 'current_post_meta_image',
		'new_tag'        => 'image',
		'since'          => $since,
		'source_inject'  => '',
		'option_renames' => array( 'meta_key' => 'key', 'field_key' => 'key', 'return_type' => 'as', 'fallback_url' => 'fallback', 'id' => 'fallback' ),
	) );

	// related_post_meta_image → image (src:ref).
	// Old options: rel (→ ref, relationship field), meta_key (→ key, image field), return_type (→ as), id (→ fallback).
	// Note: 'key' in old tag was the relationship field; image field was 'meta_key'.
	$reg::register( array(
		'type'           => 'tag',
		'old_tag'        => 'related_post_meta_image',
		'new_tag'        => 'image',
		'since'          => $since,
		'source_inject'  => 'ref',
		'option_renames' => array( 'rel' => 'ref', 'key' => 'ref', 'meta_key' => 'key', 'field_key' => 'key', 'return_type' => 'as', 'fallback_url' => 'fallback', 'id' => 'fallback' ),
	) );

	// related_post_url → permalink (src:ref).
	// Old options: rel or key (→ ref, relationship field).
	$reg::register( array(
		'type'           => 'tag',
		'old_tag'        => 'related_post_url',
		'new_tag'        => 'permalink',
		'since'          => $since,
		'source_inject'  => 'ref',
		'option_renames' => array( 'rel' => 'ref', 'key' => 'ref' ),
	) );

	// post_acf_date_time_single → datetime_single.
	// Old options: date_time_field (→ key), time_field (→ timeKey), fallback_text (→ fallback), datetime booleans.
	$reg::register( array(
		'type'                => 'tag',
		'old_tag'             => 'post_acf_date_time_single',
		'new_tag'             => 'datetime_single',
		'since'               => $since,
		'source_inject'       => '',
		'option_renames'      => array( 'date_time_field' => 'key', 'time_field' => 'timeKey', 'fallback_text' => 'fallback' ),
		'datetime_transforms' => true,
	) );

	// post_acf_date_time_range → datetime_range.
	// Old options: the full range-tag option set (bws_datetime_range_option_renames()), datetime booleans.
	$reg::register( array(
		'type'                => 'tag',
		'old_tag'             => 'post_acf_date_time_range',
		'new_tag'             => 'datetime_range',
		'since'               => $since,
		'source_inject'       => '',
		'option_renames'      => bws_datetime_range_option_renames(),
		'datetime_transforms' => true,
	) );

	// term_name → term_title (standalone term modifier tag; no source inject).
	$reg::register( array(
		'type'     => 'tag',
		'old_tag'  => 'term_name',
		'new_tag'  => 'term_title',
		'since'    => $since,
	) );

	// term_field_image → term_image (standalone term modifier tag; no source inject).
	// Old options: meta_key (→ key), return_type (→ as), id (→ fallback).
	$reg::register( array(
		'type'           => 'tag',
		'old_tag'        => 'term_field_image',
		'new_tag'        => 'term_image',
		'since'          => $since,
		'option_renames' => array( 'meta_key' => 'key', 'field_key' => 'key', 'return_type' => 'as', 'fallback_url' => 'fallback', 'id' => 'fallback' ),
	) );
}

// ===============================================
// OPTION MIGRATIONS (type:'option' registry entries)
// ===============================================

/**
 * Migration transform_callback: fold a legacy separate `size:` option into `as`'s value.
 *
 * Size rides inside the `as` value as a comma second slot (`as:url,<size>`). A legacy
 * separate `size:` (bare) or `N-size:` (try_ slot) option is an orphan GB keeps
 * verbatim, diverging string from modal. This rewrites each image slot,
 * value-conditionally:
 *
 *   - url mode (or `as` absent → url default) + size present → `as:url,<size>`
 *   - nullary mode (id/alt/title/caption) + size present     → DROP size (dead at render)
 *   - already folded / no size                               → unchanged
 *
 * Handles slot 1 (bare `as`/`size`) and try_ slots 2..5 (`N-as`/`N-size`) uniformly.
 * Registered per image variant (image / term_image / try_image).
 *
 * @since 1.16.0
 * @param string $tag_string Raw tag string.
 * @return string Rewritten tag string (unchanged when nothing to fold).
 */
function bws_migrate_image_as_size_fold( string $tag_string ): string {
	$reg = 'BWS\DynamicTags\MigrationRegistry';
	[ $tag_name, $options ] = $reg::parse_tag_string( $tag_string );

	// Nullary return modes take no size argument; only `url` (and the url default) does.
	$nullary = array( 'id', 'alt', 'title', 'caption' );

	// Fold each slot: '' = bare (slot 1), '2'..'5' = try_ prefixes.
	foreach ( array( '', '2', '3', '4', '5' ) as $slot ) {
		$prefix   = ( '' === $slot ) ? '' : $slot . '-';
		$as_key   = $prefix . 'as';
		$size_key = $prefix . 'size';

		// Skip slots with no size to fold. A bare `as:url` is completed by the sibling
		// entry (bws_migrate_image_as_bare_url); the split keeps each entry matching only
		// what it moves, since the registry's gates AND.
		if ( ! array_key_exists( $size_key, $options ) ) {
			continue;
		}

		$size = trim( (string) $options[ $size_key ] );
		unset( $options[ $size_key ] );

		// Read the raw `as` value; it may already carry a folded size.
		$as_raw   = isset( $options[ $as_key ] ) ? (string) $options[ $as_key ] : 'url';
		$as_bits  = explode( ',', $as_raw, 2 );
		$mode     = ( '' !== $as_bits[0] ) ? $as_bits[0] : 'url';
		$folded   = isset( $as_bits[1] ) && '' !== $as_bits[1]; // `as` already carries a size.

		if ( in_array( $mode, $nullary, true ) ) {
			// Size was dead on a nullary return — drop it, keep the bare mode.
			$options[ $as_key ] = $mode;
		} elseif ( $folded ) {
			// Already folded — the folded value wins; the stray legacy size is stale.
			$options[ $as_key ] = $mode . ',' . $as_bits[1];
		} else {
			// url (or any non-nullary), not yet folded → fold the legacy size in.
			$options[ $as_key ] = 'url,' . ( '' !== $size ? $size : 'full' );
		}
	}

	return $reg::format_tag_string( $tag_name, $options );
}

/**
 * Migration transform_callback: complete a bare `as:url` into the canonical `as:url,full`.
 *
 * The `as` token is the plugin's one documented serialization opt-out: written in FULL,
 * default size included, so the return mode is legible in a copied tag string
 * (docs/tag-reference.md §`as` serialization opt-out). A bare `as:url` renders
 * identically but is not canonical, and the composite control cannot complete it (a
 * `SelectControl` fires no change when the author picks the size already shown).
 *
 * **RENDER EQUIVALENCE IS NOT THE TEST HERE** — the opt-out exists so the mode is visible
 * in the string, so a rewrite that changes no output is exactly what it is for.
 *
 * CONVERTER-ONLY, for a different reason than the fold: the decision cannot be made
 * correctly from what the editor is handed (docs/editor-controls.md §Why the image
 * composite does NOT migrate on mount).
 *
 * ORDER AGAINST THE FOLD ENTRY is decided at the registration. Only a TAG-LEVEL `size`
 * puts the two in contention, and the fold wins it; a per-slot `N-size` does not (the fold
 * rewrites `N-as`, never the tag-level `as`), so the result carries `as:url,full` beside
 * `2-as:url,medium` (tools/test/as-size-fold-test.php §A5).
 *
 * TAG-LEVEL `as` ONLY. A per-slot `N-as` is dead wire (the tag-level token governs every
 * attempt), so completing one would carry it forward looking live.
 *
 * AN ABSENT `as` IS DECLINED, though equally non-canonical: `entry_matches()` has no
 * absent-key predicate, and every available key-presence gate over-matches every image
 * tag. New tags get the token from GB's tag-select seed; older ones render identically.
 *
 * @since 1.18.0
 * @param string $tag_string Raw tag string.
 * @return string Rewritten tag string (unchanged when the token is already canonical).
 */
function bws_migrate_image_as_bare_url( string $tag_string ): string {
	$reg = 'BWS\DynamicTags\MigrationRegistry';
	[ $tag_name, $options ] = $reg::parse_tag_string( $tag_string );

	if ( ! array_key_exists( 'as', $options ) ) {
		return $tag_string;
	}

	$raw  = trim( (string) $options['as'] );
	$bits = explode( ',', $raw, 2 );
	$mode = trim( $bits[0] );
	$size = isset( $bits[1] ) ? trim( $bits[1] ) : '';

	// THE PREDICATE BELOW IS THE ENTRY'S `match_option_values` LIST, SPELLED AS CODE:
	// `url` and `url,` exactly. An empty mode does NOT default to `url` here, though
	// bws_parse_as_option() does at render — a migration may only write what its entry
	// reported (report = run).
	if ( 'url' !== $mode || '' !== $size ) {
		return $tag_string;
	}

	$options['as'] = 'url,full';

	return $reg::format_tag_string( $tag_name, $options );
}

/**
 * Migration transform_callback: rewrite an image tag's `fallback` to the picker's `media,<ID>`.
 *
 * Moves the two older shapes, a bare attachment id (written since 1.7.3) and a URL (before
 * that), to the one the picker writes now. bws_media_fallback_id() is the one reader of all
 * three shapes, so what this rewrites is exactly what the renderer would resolve: the output
 * is the same image, spelled the new way. A value that names no attachment is left whole
 * (bws_image_fallback_skip_reason() reports the URL case). The reader accepts the old shapes
 * forever, so a tag this never touches still renders.
 *
 * TAG-LEVEL `fallback` ONLY: the try_ attempt walk strips it, so there is no per-slot one.
 * A bare id is rewritten without checking the attachment exists (no query, and a missing one
 * renders nothing either way).
 *
 * @since 1.26.0
 * @param string $tag_string Raw tag string.
 * @return string Rewritten tag string (unchanged when nothing resolves).
 */
function bws_migrate_image_fallback_to_media( string $tag_string ): string {
	$reg = 'BWS\DynamicTags\MigrationRegistry';
	[ $tag_name, $options ] = $reg::parse_tag_string( $tag_string );

	$raw = isset( $options['fallback'] ) ? trim( (string) $options['fallback'] ) : '';

	// Already the new shape, or a malformed one: bws_media_fallback_id() reads `media…` as a
	// whole and never falls through to the URL lookup, so neither is ours to touch.
	if ( '' === $raw || bws_fallback_is_media_shape( $raw ) ) {
		return $tag_string;
	}

	$id = bws_media_fallback_id( $raw );
	if ( ! $id ) {
		return $tag_string;
	}

	$options['fallback'] = 'media,' . $id;

	return $reg::format_tag_string( $tag_name, $options );
}

/**
 * Why this image tag's `fallback` is NOT migrated: a URL that names no attachment, or ''.
 *
 * The one shape bws_migrate_image_fallback_to_media() cannot express. It is a skip and not a
 * decline: the tag is unchanged, renders what it renders today, and nothing for the author to
 * confirm (the ownership channel's job). TagConverter::classify_tag() asks this only for a tag
 * the entries would otherwise leave whole, so a tag with another migration pending is
 * reported as that conversion and the run, which rewrites it, agrees.
 *
 * "A URL" here is any value that is not a number and not `media…`: the same split the rewrite
 * makes, resolved by the same reader.
 *
 * @since 1.26.0
 * @param string $tag_string The tag string as stored in post content.
 * @return string 'unresolvable_fallback_url' (a member of BWS_MODIFIER_SKIP_REASONS), or ''.
 */
function bws_image_fallback_skip_reason( string $tag_string ): string {
	[ $tag_name, $options ] = \BWS\DynamicTags\MigrationRegistry::parse_tag_string( $tag_string );

	if ( ! in_array( $tag_name, array( 'image', 'try_image' ), true ) || ! isset( $options['fallback'] ) ) {
		return '';
	}

	$raw = trim( (string) $options['fallback'] );
	if ( '' === $raw || is_numeric( $raw ) || bws_fallback_is_media_shape( $raw ) ) {
		return '';
	}

	return bws_media_fallback_id( $raw ) ? '' : 'unresolvable_fallback_url';
}

/**
 * The N×M suffix → current base/modifier tag map, and the target for one old tag.
 *
 * Derived from the `<family>_<suffix>` suffix rather than listed per tag: the families
 * differ ONLY in the chain their transform builds, never in which tag renders it.
 *
 * The `*_term_*` suffixes on `second_related_post_*` land on `term_` modifier tags:
 * their last hop was post→term, which the modifier prefix is exactly for. The plain
 * suffixes land on base tags, whose source is now the chain.
 *
 * @since 1.17.0
 * @param string $old_tag Full deprecated tag name.
 * @param string $prefix  The family prefix to strip.
 * @return string Current tag name ('' when the suffix is unknown — the caller then
 *                registers an entry with no target rather than a wrong rewrite).
 */
function bws_nxm_chain_target( string $old_tag, string $prefix ): string {
	$map = array(
		'title'                    => 'title',
		'content'                  => 'content',
		'permalink'                => 'permalink',
		'custom_text'              => 'text',
		'featured_image'           => 'image',
		'custom_image'             => 'image',
		'custom_date_single'       => 'datetime_single',
		'custom_date_range'        => 'datetime_range',
		'custom_datetime_single'   => 'datetime_single',
		'custom_datetime_range'    => 'datetime_range',
		// The last hop is post→term, which is what the modifier prefix names.
		'term_title'               => 'term_title',
		'term_permalink'           => 'term_permalink',
		'term_description'         => 'term_content',
		'term_custom_text'         => 'term_text',
		'term_custom_image'        => 'term_image',
	);
	$suffix = ( 0 === strpos( $old_tag, $prefix ) ) ? substr( $old_tag, strlen( $prefix ) ) : '';
	return $map[ $suffix ] ?? '';
}

/**
 * Build a depth-0 chain from an ordered list of [slug, arg] steps.
 *
 * Returns an empty array when any step lacks its argument — a chain with a hole
 * resolves to nothing, so writing one would make a broken tag permanently broken. The
 * caller emits through the grammar, never by concatenating, so a migrated tag is
 * spelled exactly like an authored one.
 *
 * @since 1.17.0
 * @param array $steps List of array( slug, arg ).
 * @return array Chain in the grammar's shape, or empty when incomplete.
 */
function bws_nxm_chain_steps( array $steps ): array {
	$chain = array();
	foreach ( $steps as $step ) {
		$arg = trim( (string) ( $step[1] ?? '' ) );
		if ( '' === $arg ) {
			return array();
		}
		$chain[] = array( 'slug' => (string) $step[0], 'arg' => $arg, 'limit' => null, 'extra' => array() );
	}
	return $chain;
}

/**
 * `second_related_post_*` → a chain of TWO relationship steps.
 *
 * The old tag hopped `rel` then `rel_2`, collapsing to the first post at each hop.
 * Chain wire defaults to unlimited fan-out, so the limit is carried onto BOTH steps
 * (see bws_nxm_migrate_chain()).
 *
 * Both relationship keys must be present. Without `rel_2` there is no second hop to
 * state, and inventing a one-hop chain would silently make the tag read the FIRST
 * relationship's target as though that were the author's intent.
 *
 * @since 1.17.0
 * @param string $tag_string Raw tag string.
 * @return string Rewritten tag string, or the original.
 */
function bws_migrate_second_related_post_chain( string $tag_string ): string {
	return bws_nxm_migrate_chain( $tag_string, 'second_related_post_', static function ( array $options ): array {
		return array(
			array( 'refs', $options['rel'] ?? '' ),
			array( 'refs', $options['rel_2'] ?? $options['rel2'] ?? '' ),
		);
	}, array( 'rel', 'rel_2', 'rel2' ) );
}

/**
 * `post_term_related_post_*` → a `terms` step followed by a `refs` step.
 *
 * The old tag took the FIRST term in `tax` and read a relationship field on it; the
 * limit reaches both steps as in the sibling above. `taxonomy` is read as well as
 * `tax`: stored wire can hold either spelling.
 *
 * @since 1.17.0
 * @param string $tag_string Raw tag string.
 * @return string Rewritten tag string, or the original.
 */
function bws_migrate_post_term_related_post_chain( string $tag_string ): string {
	return bws_nxm_migrate_chain( $tag_string, 'post_term_related_post_', static function ( array $options ): array {
		return array(
			array( 'terms', $options['tax'] ?? $options['taxonomy'] ?? '' ),
			array( 'refs', $options['rel'] ?? '' ),
		);
	}, array( 'tax', 'taxonomy', 'rel' ) );
}

/**
 * Shared body for the two N×M chain transforms: rename the tag, build the chain, carry
 * the old limit onto its steps, strip the option keys it consumed.
 *
 * IT RENAMES THE TAG ITSELF, and must: MigrationRegistry::transform_tag() returns a
 * `transform_callback`'s result verbatim, so the declarative `new_tag` rename never
 * runs for an entry that has one. The target comes from bws_nxm_chain_target(), the
 * same function the registration uses — one owner, so the entry the converter REPORTS
 * and the tag it WRITES cannot name two different things.
 *
 * The GB link options are remapped here for the same reason (`gb_link_remap` is a
 * declarative key `run_transform()` applies, and it is likewise skipped).
 *
 * @since 1.17.0
 * @param string   $tag_string Raw tag string.
 * @param string   $prefix     The family prefix, for the target lookup.
 * @param callable $steps_fn   fn( array $options ): array — ordered [slug, arg] pairs.
 * @param string[] $consumed   Option keys the chain absorbs.
 * @return string Rewritten tag string, or the original.
 */
function bws_nxm_migrate_chain( string $tag_string, string $prefix, callable $steps_fn, array $consumed ): string {
	$reg = 'BWS\DynamicTags\MigrationRegistry';
	if ( ! class_exists( $reg ) ) {
		return $tag_string;
	}
	list( $tag_name, $options ) = $reg::parse_tag_string( $tag_string );

	$new_tag = bws_nxm_chain_target( $tag_name, $prefix );
	if ( '' === $new_tag ) {
		return $tag_string;
	}

	$chain = bws_nxm_chain_steps( (array) call_user_func( $steps_fn, $options ) );
	if ( ! $chain || ! function_exists( 'bws_fold_emit_chain' ) ) {
		return $tag_string;
	}

	// Both families are TWO fanning steps, so the limit has to reach both: per-step limits
	// multiply, and `1` on the last alone gives one target per parent.
	$bound = bws_fold_chain_apply_legacy_limit( $chain, $options['limit'] ?? null, true );

	// Enclosing level 0 — a base tag's `src:` IS the wrapper.
	$wire = bws_fold_emit_chain( $bound['chain'], 0 );
	if ( '' === $wire ) {
		return $tag_string;
	}

	if ( function_exists( 'bws_map_gb_link_option' ) ) {
		$options = bws_map_gb_link_option( $options );
	}
	$options['src'] = $wire;
	foreach ( $consumed as $key ) {
		unset( $options[ $key ] );
	}
	if ( $bound['consumed'] ) {
		unset( $options['limit'] );
	}

	if ( function_exists( 'bws_serialization_order_sort_map' ) ) {
		$options = bws_serialization_order_sort_map( $options );
	}

	return $reg::format_tag_string( $new_tag, $options );
}

/**
 * Rewrites a `src:related_post` (tag-level or a legacy flat `N-src`) to `src:ref`,
 * carrying the relationship field forward.
 *
 * ONLY `related_post` migrates here. Of the four retired related-post source classes
 * (see RelatedPost::resolve_id() for why they are inert), it is the only one whose token
 * ever reached wire as a `src` VALUE — the other three (`second_related_post`,
 * `post_term_related_post`, `term_related_post`) were TAG NAMES, handled by the
 * modifier→base migration instead. `related` is deliberately excluded: it never resolved,
 * so rewriting it would invent a hop that never existed.
 *
 * Per slot (bare = tag level / slot 1, `N-` = legacy flat slot ≥2):
 *   - `src:related_post`              → `src:ref`
 *   - `rel:<field>` present           → MOVED to `ref:<field>`, overwriting any inert `ref`
 *   - no `rel`, `key:<field>` present → COPIED to `ref:<field>`, `key` KEPT
 *   - neither present                 → any existing `ref` is LEFT ALONE
 *
 * `key` is COPIED to `ref`, never moved: the retired class read `key` as its fallback
 * relationship field, and the field-read downstream consumes the SAME key off the same
 * unmutated options array — moving it would resolve the hop and then read nothing.
 *
 * VALUE-gated, and must stay so: this matches a legacy VALUE in the live `src` key
 * (MigrationRegistry::entry_matches() / match_option_values), never the key's mere
 * presence — a key gate would report a migration on nearly every post and run none.
 *
 * Registration order matters: this entry runs AFTER the try_ slot-key renames (which
 * produce `N-src`) and BEFORE the fold entry (which consumes the rewritten `src:ref`).
 *
 * @since 1.17.0
 * @param string $tag_string Raw tag string.
 * @return string Rewritten tag string, or the original when no `src:related_post` is found.
 */
function bws_migrate_related_post_src( string $tag_string ): string {
	$reg = 'BWS\DynamicTags\MigrationRegistry';
	[ $tag_name, $options ] = $reg::parse_tag_string( $tag_string );

	$touched = false;

	foreach ( array_keys( $options ) as $key ) {
		// Bare `src` (tag level / slot 1) or a legacy flat slot `N-src`. Folded slot keys
		// are CAPITALS by construction (bws_slot_ordinal), so this cannot catch one.
		if ( ! preg_match( '/^(\d+-)?src$/', (string) $key, $m ) ) {
			continue;
		}
		if ( 'related_post' !== trim( (string) $options[ $key ] ) ) {
			continue;
		}

		$touched = true;
		$prefix  = $m[1] ?? '';
		$ref_key = $prefix . 'ref';
		$rel_key = $prefix . 'rel';
		$fld_key = $prefix . 'key';

		$options[ $key ] = 'ref';

		// `rel` leaves whatever happens — it is dead vocabulary under every src token.
		$rel = isset( $options[ $rel_key ] ) ? trim( (string) $options[ $rel_key ] ) : '';
		unset( $options[ $rel_key ] );

		// Under `related_post` the class read `rel`, then `key`, never `ref` — so `rel`
		// OVERWRITES a stale `ref` rather than losing to it.
		if ( '' !== $rel ) {
			$options[ $ref_key ] = $rel;
			continue;
		}

		$fld = isset( $options[ $fld_key ] ) ? trim( (string) $options[ $fld_key ] ) : '';
		if ( '' !== $fld ) {
			$options[ $ref_key ] = $fld; // COPY — see docblock.
		}

		// Neither present: any `ref` already on the tag stays (see docblock).
	}

	// No-op returns the input VERBATIM, never re-serialized, or every post the converter
	// touches shows a spurious diff (apply_option_migration() leans on this).
	if ( ! $touched ) {
		return $tag_string;
	}

	// A migrated tag must come out in canonical key order, or the first person to open it
	// sees the editor rewrite the string for no reason they can point at.
	if ( function_exists( 'bws_serialization_order_sort_map' ) ) {
		$options = bws_serialization_order_sort_map( $options );
	}

	return $reg::format_tag_string( $tag_name, $options );
}

/**
 * The BASE tag a modifier tag migrates to — its template key, validated (#84).
 *
 * A modifier tag is `<prefix>_<template key>` by construction (the registration route, now
 * deleted, built it that way), and every template key IS a base tag name, so the target is the suffix. It is still looked
 * UP rather than merely stripped: a prefix match on an unrelated tag
 * (`view_something_else` from another plugin) would otherwise be renamed to a tag that
 * does not exist. Derived from the registered templates, never a hand-kept list.
 *
 * @since 1.17.0
 * @param string $tag_name Stored tag name.
 * @param string $prefix   Modifier prefix, with or without its trailing underscore.
 * @return string Base tag name, or '' when this tag is not that prefix's modifier.
 */
function bws_modifier_base_target( string $tag_name, string $prefix ): string {
	$prefix = rtrim( trim( $prefix ), '_' );
	if ( '' === $prefix || 0 !== strpos( $tag_name, $prefix . '_' ) ) {
		return '';
	}

	$suffix = substr( $tag_name, strlen( $prefix ) + 1 );
	if ( '' === $suffix || ! class_exists( 'BWS\DynamicTags\TagTemplateRegistry' ) ) {
		return '';
	}

	foreach ( \BWS\DynamicTags\TagTemplateRegistry::get_modifier_templates() as $tpl ) {
		if ( ( $tpl['key'] ?? '' ) === $suffix ) {
			return $suffix;
		}
	}

	return '';
}

/**
 * The two facts about a modifier family's ROOT that decide how its tags convert.
 *
 * Both are read off the SOURCE CONTRACT rather than passed per family, so a new root
 * needs no entry, no flag and no rule here.
 *
 *   takes_arg     The root declares an argument AND refuses without one. Such a root is
 *                 only half a source on its own, so a tag that never filled it in was never
 *                 reading that root — it was reading ambient context.
 *   term_context  The root resolves a TERM. This is what makes `tax` mean something: the
 *                 key names a taxonomy to pick the term FROM, and nothing outside a term
 *                 read has ever consulted it.
 *
 * Both answer FALSE when the registry is absent, so a converter that cannot see the
 * registry never invents a rewrite (and the pure harness runs).
 *
 * @since 1.20.0
 * @param string $root Registered source key the modifier rooted at.
 * @return array{takes_arg:bool,term_context:bool}
 */
function bws_modifier_root_facts( string $root ): array {
	$facts = array(
		'takes_arg'    => false,
		'term_context' => false,
	);

	$root = trim( $root );
	if ( '' === $root || ! class_exists( 'BWS\DynamicTags\SourceRegistry' ) ) {
		return $facts;
	}

	$source = \BWS\DynamicTags\SourceRegistry::get_source( $root );
	if ( ! $source ) {
		return $facts;
	}

	$facts['term_context'] = 'term' === $source->get_context_type();

	// THROUGH THE NORMALIZER, not off the raw declaration. bws_root_argument_row() owns
	// what a malformed declaration means — a missing control drops the argument whole, an
	// unrecognized policy lands on REFUSE — and a second reading of the same array here
	// would be a second answer to "does this root take an argument".
	if ( function_exists( 'bws_root_argument_row' ) ) {
		$arg                = bws_root_argument_row( $source->get_root_argument() );
		$facts['takes_arg'] = array() !== $arg
			&& \BWS\DynamicTags\SourceInterface::ROOT_ARGLESS_REFUSE === ( $arg['argless'] ?? '' );
	}

	return $facts;
}

/**
 * The SKIP reasons a modifier → base conversion can decline for — closed set. Also the old
 * datetime tags' end-only range and the image fallback URL that names no attachment.
 *
 * Kept as data so the scan report and its census read one list. Separate from the
 * OWNERSHIP decline reasons on purpose: a decline has an author action and gates the
 * rewrite, a skip has neither.
 *
 * @since 1.20.0
 * @var string[]
 */
const BWS_MODIFIER_SKIP_REASONS = array(
	'tax_without_id',
	'bare_arg_root',
	'unusable_id',
	'range_without_start',
	'unresolvable_fallback_url',
);

/**
 * Why this modifier tag is NOT converted.
 *
 * PURE, and a REASON rather than a bool, because the scan report names which shape it met
 * (a skip is informational: the tag is unchanged and still renders). '' = nothing met.
 *
 * A SKIP IS NEVER A PARTIAL REWRITE. Every member below would rewrite to wire that renders
 * something DIFFERENT — value→empty in each case, measured for the first two — the
 * direction the migration's one exemption does not cover. A tag that keeps its name and
 * loses a key reads as converted and renders as neither.
 *
 * The set is CLOSED and censused by tools/test/fold-migration-test.php.
 *
 * @since 1.20.0
 * @param array  $options Modifier tag options (GB-parsed).
 * @param string $root    Registered source key the modifier rooted at.
 * @return string One of BWS_MODIFIER_SKIP_REASONS, or '' when the tag converts.
 */
function bws_modifier_skip_reason( array $options, string $root ): string {
	$facts = bws_modifier_root_facts( $root );
	$src   = trim( (string) ( $options['src'] ?? $options['source'] ?? '' ) );
	$id    = trim( (string) ( $options['id'] ?? '' ) );

	// `tax` WITH NO `id` — the taxonomy is a hint for picking a term, not a step. Measured
	// on the testbed: on a term archive the stored tag ignores `tax` and reads the archive
	// term, while the only chain that spells a taxonomy (`terms,X`) needs a POST input and
	// renders empty there. The faithful rewrite would be a `try_` family swap.
	if ( $facts['term_context'] && '' === $id ) {
		$tax = trim( (string) ( $options['tax'] ?? $options['taxonomy'] ?? '' ) );
		if ( '' !== $tax ) {
			return 'tax_without_id';
		}
	}

	// THE ROOT'S OWN TOKEN, HAND-TYPED AND ARGUMENT-LESS. A modifier tag carrying it renders
	// the ambient entity (its dispatch falls through to the base source) while the same
	// token on a base tag REFUSES by declaration. Value→empty.
	if ( $facts['takes_arg'] && '' === $id && $src === $root ) {
		return 'bare_arg_root';
	}

	// AN `id` THE ROOT ARGUMENT CANNOT CARRY. The modifier family's own resolver runs a
	// stated `id` through `absint()`, so `34.9` reads term 34 and `abc` reads nothing and
	// falls through to the ambient term; a root argument is verified as AUTHORED and
	// resolves neither (bws_strict_digit_id — the one validator both declaring roots share).
	// Emitting `term,34.9` would re-point the tag or empty it, and an `id` carrying `,` or
	// `;` would emit a second step out of a root argument. Without the validator loaded,
	// do nothing (as bws_modifier_root_facts() does without the registry).
	if ( $facts['takes_arg'] && '' !== $id
		&& ( ! function_exists( 'bws_strict_digit_id' ) || ! bws_strict_digit_id( $id ) ) ) {
		return 'unusable_id';
	}

	return '';
}

/**
 * One report line per skip reason — the SKIP channel's whole vocabulary.
 *
 * Keyed by reason so the census is `array_keys()` against BWS_MODIFIER_SKIP_REASONS: a
 * reason added without a line fails `fold-migration-test.php` §M13 rather than printing
 * nothing, which reads exactly like a tag that converted.
 *
 * EVERY LINE ENDS BY SAYING THE TAG STILL WORKS — the difference in kind from a decline.
 * A line that merely named the shape would read as damage. §M13.5 holds the phrase.
 *
 * SEPARATE FROM THE OWNERSHIP LINES (bws_converter_ownership_report_lines()): merging
 * them would put a second gate beside the opt-in and train click-through on the one gate
 * that can damage content.
 *
 * `%1$s` is the tag name. The count of stored strings is not in the sentence: the report
 * states it beside the posts it was found in, where a plural can agree with it.
 *
 * @since 1.20.0
 * @return array<string, string> Reason → wording.
 */
function bws_modifier_skip_report_lines(): array {
	return array(
		/* translators: %1$s: tag name. */
		'tax_without_id'    => __( '%1$s names a taxonomy but no specific term, and a tag that states a taxonomy reads it differently. These tags are unchanged and still render what they render today.', 'generateblocks' ),
		/* translators: %1$s: tag name. */
		'bare_arg_root'     => __( '%1$s names a source that needs a specific term or post, with none given. These tags are unchanged and still render what they render today.', 'generateblocks' ),
		/* translators: %1$s: tag name. */
		'unusable_id'       => __( '%1$s names a term or post that is not a plain ID number, which the replacement tag cannot carry. These tags are unchanged and still render what they render today.', 'generateblocks' ),
		/* translators: %1$s: tag name. */
		'range_without_start' => __( '%1$s names an end but no start, so it prints only its fallback today, and the replacement tag would read it differently. Add a start by hand to convert it. These tags are unchanged and still render what they render today.', 'generateblocks' ),
		/* translators: %1$s: tag name. */
		'unresolvable_fallback_url' => __( '%1$s names its fallback image by a web address that matches no file in this site\'s media library, so it cannot be converted. Pick the image again to replace it. These tags are unchanged and still render what they render today.', 'generateblocks' ),
	);
}

/**
 * The skip reason for one STORED tag string, or '' when it converts.
 *
 * The scan report's way in: reads bws_modifier_skip_reason()'s inputs off a tag string,
 * so the report and the converter ask the same predicate.
 *
 * THE ROOT COMES OFF THE MIGRATION ENTRY (`modifier_root`, recorded as data because the
 * generator's closure is opaque). An entry without one is not a modifier→base rewrite.
 *
 * ALSO THE OLD DATETIME TAGS' SKIP (FW-81): an end-only range is skipped by their entries, and
 * bws_datetime_legacy_plan() decides it for the run and for this report alike.
 *
 * @since 1.20.0
 * @param string $tag_string The tag string as stored in post content.
 * @return string One of BWS_MODIFIER_SKIP_REASONS, or '' when nothing is skipped.
 */
function bws_modifier_skip_reason_for_tag( string $tag_string ): string {
	if ( 'range_without_start' === bws_datetime_legacy_plan( $tag_string )['skip'] ) {
		return 'range_without_start';
	}

	$root = bws_modifier_entry_root( $tag_string );
	if ( '' === $root ) {
		return '';
	}

	[ , $options ] = \BWS\DynamicTags\MigrationRegistry::parse_tag_string( $tag_string );

	return bws_modifier_skip_reason( $options, $root );
}

/**
 * Whether rewriting this stored tag is the migration's ONE output-neutrality exemption (D40).
 *
 * The population is a modifier tag whose family roots at a DECLARING root and which names
 * no entity: the tag read the ambient entity, the rewrite makes it a bare base tag, and where
 * the ambient entity is not of the family's kind the base tag reads something the stored tag
 * could not — the capability difference the exemption was granted against, recorded in
 * docs/design-history/term-family-kind-lock.md. Empty→value, disclosed as a LINE in the scan
 * report beside the conversion preview, never as a second confirmation gate.
 *
 * FAMILY-AGNOSTIC, derived from the root's own declaration rather than the `term_`
 * prefix. The exemption's axis is stated once, in the decision that produced it
 * (docs/design-history/term-family-migration-output-neutrality.md); this answers only
 * whether one tag string is in it.
 *
 * @since 1.20.0
 * @param string $tag_string The tag string as stored in post content.
 * @return bool True when the rewrite is the exempt empty→value case.
 */
function bws_modifier_argless_rewrite( string $tag_string ): bool {
	$root = bws_modifier_entry_root( $tag_string );
	if ( '' === $root || ! bws_modifier_root_facts( $root )['takes_arg'] ) {
		return false;
	}

	[ , $options ] = \BWS\DynamicTags\MigrationRegistry::parse_tag_string( $tag_string );

	return '' === trim( (string) ( $options['id'] ?? '' ) );
}

/**
 * The root a generated modifier→base entry rewrites this tag's family to, or ''.
 *
 * Shared by the two readers above so the registry walk exists once.
 *
 * @since 1.20.0
 * @internal
 * @param string $tag_string The tag string as stored in post content.
 * @return string Registered source key, or '' when no generated entry answers for the name.
 */
function bws_modifier_entry_root( string $tag_string ): string {
	$reg = 'BWS\DynamicTags\MigrationRegistry';
	if ( ! class_exists( $reg ) ) {
		return '';
	}

	[ $tag_name ] = $reg::parse_tag_string( $tag_string );

	foreach ( $reg::get_by_type( 'tag' ) as $entry ) {
		if ( ( $entry['match_tag'] ?? '' ) === $tag_name ) {
			return (string) ( $entry['modifier_root'] ?? '' );
		}
	}

	return '';
}

/**
 * A modifier tag's options → a BASE tag's options, sourced by an equivalent chain.
 *
 * PURE — options in, options out; null when no chain can be stated. The rewrite is a
 * WHOLE-STRING transform, never a declarative rename plus an injected `src`: on a
 * modifier tag the ROOT came from the TAG, while the base-tag chain builder reads `ref`
 * only when the source token IS the relationship token — so injecting `src:<root>` would
 * leave `ref` unread and SILENTLY ERASE THE HOP.
 *
 * Mapping, one row per stored shape:
 *
 *   no `src`            → root alone (`{{view_text key:x}}` → `{{text src:view|key:x}}`)
 *   `src:current`       → root alone. On a MODIFIER tag "current" named ITS entity, not
 *                         the ambient one, so the root is the faithful reading and
 *                         carrying the token through would re-point the tag at the post.
 *   `src:ref` + `ref:f` → root, then a fanning `refs,f` step
 *   `srcTermIn:t`       → root, then a `terms,t` step — EXCEPT off a term-context root,
 *                         where the step is inert and the key is dropped with it (below).
 *   both                → root, `refs`, `terms` — wire order is the #44 order (a term
 *                         step needs a post input), which the modifier callback also had.
 *   `src:site`          → the SITE root, with `ref` and `srcTermIn` DROPPED DELIBERATELY.
 *
 * The site row is not tidying. The modifier callback returns on `site` BEFORE reading
 * either sidecar, so neither has ever run; a `refs` step now accepts site input, so a
 * surviving key would compound into a hop that has never once executed.
 *
 * An ORPHAN `src:ref` (no relationship field) keeps its step, spelled bare — the
 * spelling bws_fold_chain_from_options() writes for flat base wire — rather than
 * inventing a step. (The modifier callback resolved entity id 0 there; neither editor
 * ever produced that shape.)
 *
 * **THE RELATIONSHIP KEY IS READ IN BOTH SPELLINGS, AND THAT IS NOT OPTIONAL HERE.** The
 * sibling repair (bws_migrate_rel_to_ref) cannot reach a tag this transform renames: the
 * converter runs every TAG rename (step 3) before any OPTION entry (step 4). Left unread,
 * `rel` would leave the cascade as a FLAT `ref` beside chain wire, which no reader
 * consults. The rule is the sibling's, unchanged, so one tag is never stored two ways: an
 * existing `ref` WINS, an absent one TAKES the `rel`, and a repaired key with no source
 * stated brings `src:ref` with it (a relationship key with no source is evidence of a hop
 * whose token the same bug dropped).
 *
 * Under every NON-fanning token both spellings are inert and are consumed with the
 * source axis: `src:current` named the root, so a key beside it never hopped, and
 * carrying one into a step would invent a read rather than preserve one.
 *
 * THE TAG-LEVEL `limit` IS LEFT ALONE. The base-tag chain entry
 * (bws_migrate_base_src_chain) absorbs it onto the last fanning step in the converter's
 * later pass over the renamed tag — one implementation of that rule, not two.
 *
 * **A ROOT THAT TAKES AN ARGUMENT CHANGES EVERY ROW OF THAT TABLE** (bws_modifier_root_facts).
 * With no entity named, the tag was reading AMBIENT context, and the bare root token would
 * refuse at the factory seam. So the root step is DROPPED and the chain leads with its
 * first step — or the tag carries no `src` at all, the grammar's spelling of an ambient
 * root. The `site` row is unaffected.
 *
 * A tag NAMING AN ENTITY (an `id` beside a declaring root) states the root WITH its
 * argument — `src:<root>,<id>` — and the `id` key goes with it: the root is stated exactly
 * when the tag actually read it. `tax` goes too, off a term-context root only; see the
 * unset site. NEITHER HALF IS `term`-SPECIFIC: `id` is GB's key on every modifier family.
 *
 * NOT OUTPUT-NEUTRAL, by decision. A kind-locked family rewritten into a kind-agnostic one
 * surfaces as empty→value off a term page (docs/design-history/term-family-kind-lock.md;
 * FW-39 owns the direction bound, the measurement and the disclosure).
 *
 * THE NAMED-ENTITY ARM DIVERGES THE OTHER WAY for a DELETED entity: the modifier resolver
 * fails the dead id and falls through to the AMBIENT term, while the converted wire renders
 * empty. Measured on the testbed — `{{term_text id:999999|use:title}}` renders `Sales` on
 * `/department/sales/` and empty on six other contexts; `{{text src:term,999999|use:title}}`
 * renders empty on all seven. Value→empty, deliberately: a dead reference reads as broken
 * (`(not available)` in the editor) rather than silently borrowing the page's term. **No decision
 * id yet.** Rows: `context-test-matrix.md` §C-CONV13/14.
 *
 * @since 1.17.0
 * @param array  $options Modifier tag options (GB-parsed).
 * @param string $root    Registered source key the modifier rooted at (e.g. 'view').
 * @return array|null Rewritten options, or null when no root was given, or when the shape
 *                    is one bws_modifier_skip_reason() names.
 */
function bws_modifier_base_options( array $options, string $root ) {
	$root = trim( $root );
	if ( '' === $root || ! function_exists( 'bws_fold_emit_chain' ) ) {
		return null;
	}

	if ( '' !== bws_modifier_skip_reason( $options, $root ) ) {
		return null;
	}

	$facts = bws_modifier_root_facts( $root );

	// A declaring root states itself only with its `id` argument; argless, it states
	// nothing (ambient) — see docblock.
	$id = trim( (string) ( $options['id'] ?? '' ) );

	$src = trim( (string) ( $options['src'] ?? $options['source'] ?? '' ) );
	$ref = trim( (string) ( $options['ref'] ?? '' ) );
	$rel = trim( (string) ( $options['rel'] ?? '' ) );
	$tax = trim( (string) ( $options['srcTermIn'] ?? '' ) );

	// The dead `rel` spelling, settled by the sibling repair's rule — see docblock. Both
	// keys are consumed below with the rest of the source axis.
	if ( '' !== $rel && 'site' !== $src ) {
		if ( '' === $ref ) {
			$ref = $rel;
			if ( '' === $src ) {
				$src = 'ref';
			}
		}
	}

	// NOT bws_nxm_chain_steps(): that builder empties the chain on any argless step (a
	// hole), while here an argless root or orphan `refs` is a legal shape.
	$step = static function ( string $slug, ?string $arg = null ): array {
		return array( 'slug' => $slug, 'arg' => $arg, 'limit' => null, 'extra' => array() );
	};

	if ( 'site' === $src ) {
		// Both sidecars are inert under this token and are dropped with it — see docblock.
		$chain = array( $step( 'site' ) );
	} else {
		// The argument is the `id` AS AUTHORED — bws_fold_chain_root_arg() keeps a root
		// argument opaque; only the declaring source knows what it means.
		if ( $facts['takes_arg'] ) {
			$chain = '' !== $id ? array( $step( $root, $id ) ) : array();
		} else {
			$chain = array( $step( $root ) );
		}
		if ( 'ref' === $src ) {
			$chain[] = $step( 'refs', '' !== $ref ? $ref : null );
		}
		// A TERM-CONTEXT ROOT NEVER TAKES THE LEGACY TERM STEP WITHOUT THE REF HOP. The step
		// needs a POST input, which this family supplied only through `ref` (srcTermIn was
		// read only when `'term' !== $base_kind`), so elsewhere the stored tag ignored the
		// taxonomy. Measured on the testbed: `{{term_text srcTermIn:department|key:phone}}`
		// on a term archive rendered the term's value, `terms,department` there renders
		// empty. Dropping the inert key keeps the ambient shape it already rendered.
		// `term_context`, not `takes_arg`, because the stored tag's behavior split on it.
		if ( '' !== $tax && ! ( $facts['term_context'] && 'ref' !== $src ) ) {
			$chain[] = $step( 'terms', $tax );
		}
	}

	// An EMPTY chain is the ambient root, and it is spelled by carrying no `src` at all —
	// not by `src:current`, which names a source of its own. Only an argless declaring root
	// reaches it; every other family always has its root step.
	$wire = $chain ? bws_fold_emit_chain( $chain, 0 ) : '';
	if ( $chain && '' === $wire ) {
		return null;
	}

	$out = $options;
	unset( $out['source'], $out['ref'], $out['rel'], $out['srcTermIn'] );

	// THE ROOT ARGUMENT MOVED INTO THE CHAIN, so its keys go with it — but only where it was
	// READ. Under `src:site` the argument was never consulted, so `id` stays as it was.
	//
	// `tax` IS DROPPED HERE, AND ONLY HERE (D31). A term id is globally unique, so an
	// entity-naming tag's taxonomy adds nothing. With NO `id` the key is not redundant, and
	// that shape is skipped whole (`tax_without_id`). Off a post-context declaring root `tax`
	// was never an entity hint, so the dead key rides through.
	if ( $facts['takes_arg'] && '' !== $id && 'site' !== $src ) {
		unset( $out['id'] );
		if ( $facts['term_context'] ) {
			unset( $out['tax'], $out['taxonomy'] );
		}
	}

	if ( '' === $wire ) {
		unset( $out['src'] );
	} else {
		$out['src'] = $wire;
	}

	// THE `link` KEY IS TRANSLATED HERE BECAUSE NOTHING ELSE ON THIS PATH WILL: a
	// `transform_callback` overrides run_transform()'s declarative pipeline whole, so
	// `gb_link_remap` never fires (as in bws_nxm_migrate_chain()). Left out, the author's
	// link silently disappears on a base tag that reads linkTo/linkKey. Measured on a
	// client-site clone. Our own `term_` family wrote linkTo/linkKey/newTab; this wire comes
	// from a same-named foreign tag, reachable only once the ownership guard is lifted.
	if ( function_exists( 'bws_map_gb_link_option' ) ) {
		$out = bws_map_gb_link_option( $out );
	}

	return function_exists( 'bws_serialization_order_sort_map' )
		? bws_serialization_order_sort_map( $out )
		: $out;
}

/**
 * Migration transform_callback body: rewrite one modifier tag into its base tag.
 *
 * Shared by every prefix — the owning plugin binds its own prefix and root through
 * bws_modifier_root_transform().
 *
 * IT RENAMES THE TAG ITSELF, and must: MigrationRegistry::transform_tag() returns a
 * `transform_callback`'s result verbatim, so an entry that has one never reaches the
 * declarative `new_tag` rename.
 *
 * CONVERTER-ONLY, AND THAT IS SAFE HERE — do not "fix" the missing mount path. The editor
 * mount path rewrites a tag's OPTIONS, never its NAME, so with one writer there is no
 * two-way divergence to prevent (assets/js/slot-fold-migrate.js).
 *
 * Rename chaining is the converter's: TagConverter::resolve_full_chain() follows each
 * rewrite under a cycle guard, so an older prefix whose entry targets this one reaches the
 * base tag in a single run.
 *
 * @since 1.17.0
 * @param string $tag_string Raw tag string.
 * @param string $prefix     Modifier prefix (e.g. 'view').
 * @param string $root       Registered source key the modifier rooted at (e.g. 'view').
 * @return string Rewritten tag string, or the original.
 */
function bws_migrate_modifier_root_chain( string $tag_string, string $prefix, string $root ): string {
	$reg = 'BWS\DynamicTags\MigrationRegistry';
	if ( ! class_exists( $reg ) ) {
		return $tag_string;
	}

	list( $tag_name, $options ) = $reg::parse_tag_string( $tag_string );

	$new_tag = bws_modifier_base_target( $tag_name, $prefix );
	if ( '' === $new_tag ) {
		return $tag_string;
	}

	$migrated = bws_modifier_base_options( $options, $root );
	if ( null === $migrated ) {
		return $tag_string;
	}

	return $reg::format_tag_string( $new_tag, $migrated );
}

/**
 * Bind a prefix + root to the shared modifier → base transform.
 *
 * A `transform_callback` receives only the tag string, so the per-family facts are bound
 * here — as a closure, so registering a family's entries needs no per-family function.
 *
 * @since 1.17.0
 * @param string $prefix Modifier prefix (e.g. 'view').
 * @param string $root   Registered source key to root the migrated tag at.
 * @return callable fn( string $tag_string ): string
 */
function bws_modifier_root_transform( string $prefix, string $root ): callable {
	return static function ( string $tag_string ) use ( $prefix, $root ): string {
		return bws_migrate_modifier_root_chain( $tag_string, $prefix, $root );
	};
}

/**
 * The template keys the `term_` family shipped tags for: the nine `term_*` GB tags of 1.20.0.
 *
 * A FROZEN list, because the family can no longer grow. It is not the registered template
 * list, which has moved since in both directions (a template added later, like `datetime`,
 * would mint an entry for a tag that never existed; one removed would drop a real one).
 * `datetime_single` and `datetime_range` are the two datetime tags the family had.
 *
 * @since 1.26.0
 */
const BWS_TERM_FAMILY_TEMPLATE_KEYS = array(
	'text',
	'content',
	'title',
	'permalink',
	'image',
	'datetime_single',
	'datetime_range',
	'email',
	'phone',
);

/**
 * Generate one migration entry per LISTED TEMPLATE KEY, for a retired prefix.
 *
 * Rewrites a retired prefix's stored tags into base tags rooted at a registered source. One
 * call, one list of keys.
 *
 * **INTERNAL, and slated for retirement (FW-150).** Not supported integration surface: the
 * one production caller is the plugin bootstrap's `term` registration, which outlives its
 * tags until FW-150, and which deletes this function.
 *
 * **THE KEYS ARE THE CALLER'S LIST, NEVER THE REGISTRY'S.** The family is gone, so the set
 * of its tags is fixed history; reading the registered template list would follow every
 * template added or removed since (see BWS_TERM_FAMILY_TEMPLATE_KEYS).
 *
 * **THE PREFIX IS SUPPLIED, NEVER DERIVED** (as bws_migrate_rel_to_ref's `term` hardcode):
 * a derived prefix list could only ever name the in-repo family.
 *
 * **IT NEVER OVERWRITES AN EXISTING ENTRY.** A tag name that already HAS an
 * entry is skipped whole, so a hand-written entry for one template survives. The test is
 * entry PRESENCE, not has_migration_path() — see the guard.
 *
 * `new_tag` is the base tag the shared transform renames to; transform_tag() returns the
 * callback's result verbatim, so the two cannot name different tags (the harness pins
 * report/run agreement).
 *
 * NOT set: `source_inject`. It would only sharpen the settings page's target display, but
 * a rename plus an injected root token is exactly the shape bws_modifier_base_options()
 * refuses, and as decoration it invites "simplifying" the callback away into silent hop
 * erasure.
 *
 * REACH: the converter scans the POSTS table only (non-revision, non-trash), which does
 * include reusable blocks, template parts and theme-element post types. Tags stored in the
 * OPTIONS table — block widgets — are out of its reach, and since no modifier family is
 * registered they render their own braces with no repair from the admin screen.
 *
 * @since 1.17.0
 * @param string $prefix Modifier prefix, with or without its trailing underscore (e.g. 'view').
 * @param string $root   Registered source key to root migrated tags at (e.g. 'view').
 * @param string[] $keys Template keys to generate entries for (e.g. array( 'text' )); each
 *                       entry's `new_tag` is its key. Empty generates nothing.
 * @param array  $args {
 *     Optional. Per-family entry fields.
 *
 *     @type string   $since     Version the prefix was deprecated in. Shown in admin.
 *     @type string   $lifecycle Each entry's `lifecycle` (see MigrationRegistry::register()).
 *                               Default 'retired': no modifier family is registered.
 *                               'deprecated' for an owner still registering its prefixed
 *                               tags by hand.
 * }
 * @return string[] The modifier tag names entries were generated for, in key order.
 */
function bws_register_modifier_root_migrations( string $prefix, string $root, array $keys, array $args = array() ): array {
	$prefix = rtrim( trim( $prefix ), '_' );
	$root   = trim( $root );
	$reg    = 'BWS\DynamicTags\MigrationRegistry';

	if ( '' === $prefix || '' === $root || ! class_exists( $reg ) ) {
		return array();
	}

	// PRESENCE, not has_migration_path(). Both registry finders stop at the FIRST entry
	// matching a tag name, and a registry-only entry (no `new_tag`) answers FALSE to
	// has_migration_path() — a second entry behind it would be silently DEAD.
	$taken = array();
	foreach ( $reg::get_by_type( 'tag' ) as $entry ) {
		$name = (string) ( $entry['match_tag'] ?? '' );
		if ( '' !== $name ) {
			$taken[ $name ] = true;
		}
	}

	$generated = array();

	foreach ( $keys as $key ) {
		$key = trim( (string) $key );
		if ( '' === $key ) {
			continue;
		}

		$old_tag = $prefix . '_' . $key;
		if ( isset( $taken[ $old_tag ] ) ) {
			continue;
		}

		$reg::register( array(
			'type'               => 'tag',
			'match_tag'          => $old_tag,
			'new_tag'            => $key,
			'transform_callback' => bws_modifier_root_transform( $prefix, $root ),
			// THE ROOT, RECORDED AS DATA BESIDE THE CALLBACK THAT CLOSES OVER IT, so the
			// scan report can ask the transform's questions without running it.
			// bws_modifier_entry_root() is the single reader; this the single writer.
			'modifier_root'      => $root,
			'since'              => (string) ( $args['since'] ?? '' ),
			'lifecycle'          => (string) ( $args['lifecycle'] ?? 'retired' ),
		) );

		$taken[ $old_tag ] = true; // a repeated key must not stack a dead second entry.
		$generated[]       = $old_tag;
	}

	return $generated;
}

/**
 * Migration transform_callback: `rel` → `ref`, with the matching `src:ref` — per slot on a
 * try_ tag, bare keys on a base or term_ tag (#56, extended to all three families by #57).
 *
 * The declarative pipeline cannot express this, and the reason is worth stating because
 * the obvious spelling looks correct and destroys data:
 *
 *   1. `option_renames` assigns UNCONDITIONALLY, so on a tag carrying both spellings the
 *      inert `rel` overwrites a LIVE `ref`.
 *   2. `option_renames` matches an EXACT key, so `2-rel` needs its own pair — fine.
 *   3. `source_inject` writes the TAG-level `src`, which on a try_ tag is slot 1's. A
 *      `3-rel` must set `3-src`, not `src`.
 *
 * GETTING THE WINNER BACKWARDS DOES NOT ERROR — it silently and permanently migrates a
 * tag to hop somewhere it never hopped. A declarative rename cannot make the winner
 * conditional on `src`, so reverting to one reintroduces point 1's clobber.
 *
 * **A renamed `ref` MUST arrive with `src:ref`; a bare one is not inert.** The fold entry
 * runs in the SAME cascade, and a legacy `ref` with no `src:ref` maps to no step — so the
 * fold folds the slot without it and strips the legacy keys, ERASING the relationship. A
 * slot that named a relationship must leave here spelling `N-src:ref|N-ref:<field>`.
 *
 * **WHEN BOTH SPELLINGS ARE PRESENT, THE SLOT'S `src` DECIDES — not a ranking of the keys.**
 * Each spelling is live under exactly one source token and inert under the other, so the
 * winner changes with the token (see bws_migrate_related_post_src() for the same rule
 * stated from the other side):
 *
 *   `N-src:ref`           the compiler reads `ref`; `rel` is inert  → `ref` WINS
 *   `N-src:related_post`  the retired class read `rel`; `ref` inert → DEFERRED, see below
 *   `N-src` absent        NEITHER was read — the slot hopped nowhere. No faithful answer
 *                         exists, so this is a repair: `ref` if set, else `rel`, and
 *                         `src:ref` is injected on the premise a slot naming a
 *                         relationship descends from a relationship hop.
 *
 * A `related_post` slot is DEFERRED WHOLE — skipped byte-identical, `rel` left in place —
 * because bws_migrate_related_post_src(), the sole owner of that token, ranks `rel` above
 * `key` and needs both intact. Settling the slot here would send the later entry to its
 * key-COPY branch, overwriting the settled `ref` with the field key (#73). The deferred
 * slot always has a downstream owner: the related_post entry registers for every family
 * this one does. (The mount path declines the same way: BWS_FOLD_RETIRED_SRC_TOKENS.)
 *
 * An explicit `src` is never overwritten — only an absent one is filled.
 *
 * @since 1.17.0
 * @param string $tag_string Raw tag string.
 * @return string Rewritten tag string (unchanged when no slot carries a `rel`).
 */
function bws_migrate_rel_to_ref( string $tag_string ): string {
	$reg = 'BWS\DynamicTags\MigrationRegistry';
	[ $tag_name, $options ] = $reg::parse_tag_string( $tag_string );

	$touched = false;

	// Slot 1 is bare; 2..5 mirror what generate_base_try_tags() registers.
	foreach ( array( '', '2-', '3-', '4-', '5-' ) as $prefix ) {
		$rel_key = $prefix . 'rel';
		if ( ! isset( $options[ $rel_key ] ) ) {
			continue;
		}

		// A present-but-EMPTY `rel:` names nothing to move, but the dead key is still
		// consumed — leaving it would have the converter report this migration forever
		// while changing nothing (the report/run agreement §R3 pins).
		$rel = trim( (string) $options[ $rel_key ] );
		if ( '' === $rel ) {
			$touched = true;
			unset( $options[ $rel_key ] );
			continue;
		}

		$ref_key = $prefix . 'ref';
		$src_key = $prefix . 'src';
		$src     = trim( (string) ( $options[ $src_key ] ?? '' ) );
		$has_ref = '' !== trim( (string) ( $options[ $ref_key ] ?? '' ) );

		// DEFER-WHOLE — see docblock; bws_migrate_related_post_src() consumes it later.
		if ( 'related_post' === $src ) {
			continue;
		}

		$touched = true;
		unset( $options[ $rel_key ] );

		// Under every remaining token the `rel` was never read, so an existing `ref`
		// wins and the `rel` is dropped; only an absent `ref` takes it (repair).
		if ( ! $has_ref ) {
			$options[ $ref_key ] = $rel;
		}

		if ( '' === $src ) {
			$options[ $src_key ] = 'ref';
		}
	}

	if ( ! $touched ) {
		return $tag_string;
	}

	if ( function_exists( 'bws_serialization_order_sort_map' ) ) {
		$options = bws_serialization_order_sort_map( $options );
	}

	return $reg::format_tag_string( $tag_name, $options );
}

/**
 * Register option-key migration entries for base tags with deprecated option names.
 *
 * These entries fix posts that were partially migrated by a buggy converter run that
 * renamed the tag but left old option keys in place (e.g. `rel` instead of `ref`).
 * Unlike type:'tag' entries, these match on a live base tag name + presence of specific
 * option keys. The tag name is unchanged; only options are transformed.
 *
 * Called from bws_dynamic_tags_register_all() after bws_register_nxm_tag_migrations().
 *
 * The comments beside the blocks below state which entries must register before which.
 * tools/test/migration-order-test.php fails by pair when one of them is broken.
 *
 * @since 1.6.0
 */
function bws_register_option_migrations(): void {
	$reg = 'BWS\DynamicTags\MigrationRegistry';

	// A base tag carrying 'rel' was converted by the buggy pre-fix converter. A
	// transform_callback, never a declarative option_renames pair — see bws_migrate_rel_to_ref().
	$rel_fix = array(
		'transform_callback' => 'bws_migrate_rel_to_ref',
	);

	foreach ( array( 'text', 'content', 'title', 'permalink', 'image', 'datetime_single', 'datetime_range' ) as $base_tag ) {
		$reg::register( array_merge( $rel_fix, array(
			'type'          => 'option',
			'match_tag'     => $base_tag,
			'match_options' => array( 'rel' ),
			'new_tag'       => $base_tag,
			'label'         => sprintf(
				/* translators: %s: base tag name */
				__( '{{%s}}: rel → source:ref|ref (broken converter output)', 'generateblocks' ),
				$base_tag
			),
		) ) );
	}

	// image, term_image, try_image existed in v1.5.x with type:'media' — GB stored the
	// attachment ID in the 'id' option. Rename to 'fallback' (v1.6.0 option name).
	$id_to_fallback = array(
		'option_renames' => array( 'id' => 'fallback' ),
	);

	foreach ( array( 'image', 'term_image', 'try_image' ) as $tag ) {
		$reg::register( array_merge( $id_to_fallback, array(
			'type'          => 'option',
			'match_tag'     => $tag,
			'match_options' => array( 'id' ),
			'new_tag'       => $tag,
			'label'         => sprintf(
				/* translators: %s: tag name */
				__( '{{%s}}: id → fallback (v1.5 media picker → v1.6 custom picker)', 'generateblocks' ),
				$tag
			),
		) ) );
	}

	// 'source' → 'src'. GB unconditionally destructures 'source' from parsed tag params
	// before spreading into extraTagParams, so an option named 'source' is silently eaten.
	$source_to_src = array(
		'option_renames' => array( 'source' => 'src' ),
	);

	foreach ( array( 'text', 'content', 'title', 'permalink', 'image', 'datetime_single', 'datetime_range' ) as $base_tag ) {
		$reg::register( array_merge( $source_to_src, array(
			'type'          => 'option',
			'match_tag'     => $base_tag,
			'match_options' => array( 'source' ),
			'new_tag'       => $base_tag,
			'label'         => sprintf(
				/* translators: %s: base tag name */
				__( '{{%s}}: source → src (GB reserved key conflict fix)', 'generateblocks' ),
				$base_tag
			),
		) ) );
	}

	// srcTerm + tax → srcTermIn (combined). GB-reserved 'tax' is silently dropped on cross-source
	// base tags; `srcTerm` boolean was a separate gate. Both retired in favor of single `srcTermIn`
	// (slug presence = enabled). Matched when `tax` is present (the data carrier); `srcTerm` alone
	// is a no-op and not worth flagging.
	$srcterm_combine = array(
		'combine_options' => array(
			'srcTermIn' => array(
				'when_present' => 'srcTerm',
				'value_from'   => 'tax',
			),
		),
	);

	foreach ( array( 'text', 'content', 'title', 'permalink', 'image', 'datetime_single', 'datetime_range' ) as $base_tag ) {
		$reg::register( array_merge( $srcterm_combine, array(
			'type'          => 'option',
			'match_tag'     => $base_tag,
			'match_options' => array( 'tax' ),
			'new_tag'       => $base_tag,
			'label'         => sprintf(
				/* translators: %s: base tag name */
				__( '{{%s}}: srcTerm + tax → srcTermIn (GB reserved key fix)', 'generateblocks' ),
				$base_tag
			),
		) ) );
	}

	// Live datetime tags carrying old (pre-v1.6) option keys. Tag name was renamed by a
	// prior migration pass but datetime field/separator/format/boolean keys were left in
	// the old form. Same rename maps and datetime_transforms used for type:'tag' entries.
	$cdts_renames = array( 'date_time_field' => 'key', 'time_field' => 'timeKey', 'fallback_text' => 'fallback' );
	$cdtr_renames = bws_datetime_range_option_renames();

	// Old key set (any one of these means the tag predates the rename and the datetime
	// transforms (format_type, date_only, time_only, smart_time, omit_current_year) need
	// to run too.
	$datetime_single_old_keys = array(
		'date_time_field', 'time_field', 'fallback_text',
		'format_type', 'custom_format', 'date_only', 'time_only',
		'smart_time', 'omit_current_year',
	);
	$datetime_range_old_keys = array(
		'start_field', 'start_time_field', 'end_field', 'end_time_field',
		'separator', 'date_time_separator', 'fallback_text',
		'format_type', 'custom_format', 'date_only', 'time_only',
		'smart_time', 'omit_current_year',
	);

	// ERA evidence — a NARROWER list than the trigger above, and the two must stay
	// separate. The datetime transforms inject `showMidnight`/`showCurrentYear` on the
	// ABSENCE of the old inverted booleans (MigrationRegistry::apply_datetime_transforms),
	// so they need to know the tag is genuinely pre-1.6 wire. Every key here is spelled
	// only by pre-1.6 datetime wire (`separator` included; the modern one is `rangeSep`).
	//
	// `fallback_text` is NOT era evidence: it is renamed on every base tag, so a modern tag
	// can carry it. It still triggers the entry but must not license the injection, which
	// would flip that tag's year and midnight rendering.
	//
	// DERIVED from the two trigger lists, never retyped, so a new trigger key is era
	// evidence unless named below.
	$datetime_era_keys = array_values(
		array_diff(
			array_unique( array_merge( $datetime_single_old_keys, $datetime_range_old_keys ) ),
			array( 'fallback_text' )
		)
	);

	$reg::register( array(
		'type'                 => 'option',
		'match_tag'            => 'datetime_single',
		'match_any_options'    => $datetime_single_old_keys,
		'datetime_era_options' => $datetime_era_keys,
		'new_tag'              => 'datetime_single',
		'option_renames'       => $cdts_renames,
		'datetime_transforms'  => true,
		'label'                => __( '{{datetime_single}}: legacy field/format keys → v1.6 names', 'generateblocks' ),
	) );

	$reg::register( array(
		'type'                 => 'option',
		'match_tag'            => 'datetime_range',
		'match_any_options'    => $datetime_range_old_keys,
		'datetime_era_options' => $datetime_era_keys,
		'new_tag'              => 'datetime_range',
		'option_renames'       => $cdtr_renames,
		'datetime_transforms'  => true,
		'label'                => __( '{{datetime_range}}: legacy field/format keys → v1.6 names', 'generateblocks' ),
	) );

	// fallback_text → fallback on every base tag (universal rename). Single-key gate;
	// safe to register as a narrow entry alongside other base-tag entries because the
	// apply_option_migration loop cascades.
	foreach ( array( 'text', 'content', 'title', 'permalink', 'image' ) as $base_tag ) {
		$reg::register( array(
			'type'           => 'option',
			'match_tag'      => $base_tag,
			'match_options'  => array( 'fallback_text' ),
			'new_tag'        => $base_tag,
			'option_renames' => array( 'fallback_text' => 'fallback' ),
			'label'          => sprintf(
				/* translators: %s: base tag name */
				__( '{{%s}}: fallback_text → fallback', 'generateblocks' ),
				$base_tag
			),
		) );
	}

	// via / from → src on base tags (spellings older than `source`).
	foreach ( array( 'text', 'content', 'title', 'permalink', 'image', 'datetime_single', 'datetime_range' ) as $base_tag ) {
		$reg::register( array(
			'type'              => 'option',
			'match_tag'         => $base_tag,
			'match_any_options' => array( 'via', 'from' ),
			'new_tag'           => $base_tag,
			'option_renames'    => array( 'via' => 'src', 'from' => 'src' ),
			'label'             => sprintf(
				/* translators: %s: base tag name */
				__( '{{%s}}: via/from → src', 'generateblocks' ),
				$base_tag
			),
		) );
	}

	// content tag: legacy `type:custom_field` → `use:key`, as the post_content type:'tag'
	// entry does, for live `content` tags that kept the old option keys.
	$reg::register( array(
		'type'           => 'option',
		'match_tag'      => 'content',
		'match_options'  => array( 'type' ),
		'new_tag'        => 'content',
		'option_renames' => array( 'type' => 'use' ),
		'value_renames'  => array( 'use' => array( 'custom_field' => 'key' ) ),
		'label'          => __( '{{content}}: type → use (value custom_field → key)', 'generateblocks' ),
	) );

	// image / term_image / try_image: pre-v1.6 keys beyond `id` (already handled above).
	// `return_type` → `as`, `fallback_url` → `fallback`, `field_key` → `key`.
	$image_renames    = array( 'return_type' => 'as', 'fallback_url' => 'fallback', 'field_key' => 'key' );
	$image_match_any  = array( 'return_type', 'fallback_url', 'field_key' );
	foreach ( array( 'image', 'term_image', 'try_image' ) as $tag ) {
		$reg::register( array(
			'type'              => 'option',
			'match_tag'         => $tag,
			'match_any_options' => $image_match_any,
			'new_tag'           => $tag,
			'option_renames'    => $image_renames,
			'label'             => sprintf(
				/* translators: %s: tag name */
				__( '{{%s}}: return_type/fallback_url/field_key → as/fallback/key', 'generateblocks' ),
				$tag
			),
		) );
	}

	// image / term_image / try_image: as+size FOLD — a value-conditional rewrite
	// combine_options/option_renames cannot express. Rules: bws_migrate_image_as_size_fold().
	foreach ( array( 'image', 'term_image', 'try_image' ) as $tag ) {
		$reg::register( array(
			'type'               => 'option',
			'match_tag'          => $tag,
			// A `size` KEY IS THE ONLY THING THIS ENTRY CAN ACT ON, so it is the only
			// thing it matches on. Matching `as` would report every image tag for work
			// the callback never does, forever (MigrationRegistry::entry_matches() on why
			// `src` is not matched by key). A bare `as:url` is the SIBLING entry's below;
			// an ABSENT `as` is seeded by GB at tag-select (docs/tag-reference.md §`as`
			// serialization opt-out).
			'match_any_options'  => array( 'size', '2-size', '3-size', '4-size', '5-size' ),
			'new_tag'            => $tag,
			'transform_callback' => 'bws_migrate_image_as_size_fold',
			'label'              => sprintf(
				/* translators: %s: tag name */
				__( '{{%s}}: fold size into as (as:url,size)', 'generateblocks' ),
				$tag
			),
		) );
	}

	// image / term_image / try_image: complete a bare `as:url`.
	// REGISTERED AFTER THE FOLD, and the order is load-bearing. A tag carrying both a
	// legacy `size:` and a bare `as:url` matches BOTH entries (apply_option_migration()
	// applies, and TagConverter::scan() reports, in registration order). Fold first yields
	// `as:url,<authored size>`. Reversed, this entry writes `url,full` and the fold drops
	// the legacy `size:` as stale — silently downgrading the image. Pinned by
	// tools/test/as-size-fold-test.php §A5 and the O4.8 matrix row.
	//
	// Gated on the `as` VALUE, never its key: `as` is on every image tag. `url,` (empty
	// arg) is a hand-edited spelling of the same partial token.
	foreach ( array( 'image', 'term_image', 'try_image' ) as $tag ) {
		$reg::register( array(
			'type'                => 'option',
			'match_tag'           => $tag,
			'match_option_values' => array( 'as' => array( 'url', 'url,' ) ),
			'new_tag'             => $tag,
			'transform_callback'  => 'bws_migrate_image_as_bare_url',
			'label'               => sprintf(
				/* translators: %s: tag name */
				__( '{{%s}}: add the default size to as (as:url,full)', 'generateblocks' ),
				$tag
			),
		) );
	}

	// image / try_image: `fallback` → the picker's `media,<ID>` (FW-197). Rules and the one
	// shape left alone: bws_migrate_image_fallback_to_media(), bws_image_fallback_skip_reason().
	// Keyed on the `fallback` KEY because the stored value is an open set (any id, any URL), which
	// `match_option_values` cannot list; a match is not a promise of change, and the scan reports
	// only what classify_tag() says the run rewrites. REGISTERED AFTER the `fallback_url`
	// rename above, so a pre-1.6 URL is renamed and rewritten in one run (migration-order-test.php §O2).
	// `term_image` is not listed: it reaches `image` through the modifier → base migration, and
	// this entry then runs on the result.
	foreach ( array( 'image', 'try_image' ) as $tag ) {
		$reg::register( array(
			'type'               => 'option',
			'match_tag'          => $tag,
			'match_any_options'  => array( 'fallback' ),
			'new_tag'            => $tag,
			'transform_callback' => 'bws_migrate_image_fallback_to_media',
			'label'              => sprintf(
				/* translators: %s: tag name */
				__( '{{%s}}: fallback image → media,<ID>', 'generateblocks' ),
				$tag
			),
		) );
	}

	// try_* slot-key renames: src_1 dropped (default), src_2..5 → 2-src..5-src,
	// rel_N → N-ref, key_N → N-key (slot 1 → bare `key`). Matches any slot key.
	$try_slot_renames = array(
		'src_1' => '',      'rel_1' => 'ref',  'key_1' => 'key',
		'src_2' => '2-src', 'rel_2' => '2-ref', 'key_2' => '2-key',
		'src_3' => '3-src', 'rel_3' => '3-ref', 'key_3' => '3-key',
		'src_4' => '4-src', 'rel_4' => '4-ref', 'key_4' => '4-key',
		'src_5' => '5-src', 'rel_5' => '5-ref', 'key_5' => '5-key',
	);
	$try_slot_values  = array(
		'2-src' => array( 'related' => 'ref', 'related_post' => 'ref' ),
		'3-src' => array( 'related' => 'ref', 'related_post' => 'ref' ),
		'4-src' => array( 'related' => 'ref', 'related_post' => 'ref' ),
		'5-src' => array( 'related' => 'ref', 'related_post' => 'ref' ),
	);
	$try_slot_match   = array_keys( $try_slot_renames );

	foreach ( array( 'try_text', 'try_content', 'try_title', 'try_permalink', 'try_image', 'try_datetime_single', 'try_datetime_range' ) as $tag ) {
		$reg::register( array(
			'type'              => 'option',
			'match_tag'         => $tag,
			'match_any_options' => $try_slot_match,
			'new_tag'           => $tag,
			'option_renames'    => $try_slot_renames,
			'value_renames'     => $try_slot_values,
			'label'             => sprintf(
				/* translators: %s: tag name */
				__( '{{%s}}: legacy slot keys (src_N/rel_N/key_N) → v1.6 slot syntax', 'generateblocks' ),
				$tag
			),
		) );
	}

	// ── `rel` → `ref` on the MODIFIER and try_ families ──
	//
	// Same premise as the base-tag $rel_fix above: a `rel` present AT ALL means a converter
	// run renamed the tag but left the pre-1.6.0 option spelling. `rel` is a registered
	// option on NO current tag, so there is no live meaning to collide with.
	//
	// POPULATION UNKNOWN BY CONSTRUCTION — insurance against a shape, not a fix for a
	// counted set. Do not read its existence as evidence such wire was found.
	//
	// BEFORE the fold entry: `rel` is NOT in BWS_FOLD_FLAT_AXES, so a `2-rel` that
	// survives into a folded tag is orphaned permanently.

	// Modifier (term_) tags, derived from the registered templates.
	//
	// `term` is HARDCODED, a real limit: this runs at init:20 and an external modifier
	// registers later, so a derived prefix list would hold only `term` while promising
	// more. An external plugin registers its own entry — the registry is public API.
	if ( class_exists( 'BWS\DynamicTags\TagTemplateRegistry' ) ) {
		foreach ( \BWS\DynamicTags\TagTemplateRegistry::get_modifier_templates() as $tpl ) {
			if ( empty( $tpl['key'] ) ) {
				continue;
			}
			$modifier_tag = 'term_' . $tpl['key'];
			$reg::register( array_merge( $rel_fix, array(
				'type'          => 'option',
				'match_tag'     => $modifier_tag,
				'match_options' => array( 'rel' ),
				'new_tag'       => $modifier_tag,
				'label'         => sprintf(
					/* translators: %s: tag name */
					__( '{{%s}}: rel → source:ref|ref (broken converter output)', 'generateblocks' ),
					$modifier_tag
				),
			) ) );
		}
	}

	// try_ tags. Same callback; the per-slot keys are why it loops prefixes — see
	// bws_migrate_rel_to_ref().
	$try_rel_keys = array( 'rel' );
	for ( $slot = 2; $slot <= 5; $slot++ ) {
		$try_rel_keys[] = $slot . '-rel';
	}

	if ( function_exists( 'bws_fold_migration_multislot_tags' ) ) {
		foreach ( bws_fold_migration_multislot_tags() as $tag ) {
			if ( 0 !== strpos( $tag, 'try_' ) ) {
				continue; // {{join}} postdates the rename by nine releases — no exposure.
			}
			$reg::register( array(
				'type'               => 'option',
				'match_tag'          => $tag,
				'match_any_options'  => $try_rel_keys,
				'new_tag'            => $tag,
				'transform_callback' => 'bws_migrate_rel_to_ref',
				'label'              => sprintf(
					/* translators: %s: tag name */
					__( '{{%s}}: slot rel → ref (broken converter output)', 'generateblocks' ),
					$tag
				),
			) );
		}
	}

	// ── the `related_post` SOURCE TOKEN → `src:ref` + `ref` ──
	//
	// BEFORE the fold entry (which consumes flat `N-src` and would hide the token), and
	// after the try_ slot-key renames above (which produce `N-src` from `src_N`).
	// VALUE-GATED — see bws_migrate_related_post_src(). `related` is deliberately NOT
	// here: it never resolved, so rewriting it to a hop would CHANGE rendered output.
	$related_post_src_keys = array( 'src' );
	for ( $slot = 2; $slot <= 10; $slot++ ) {
		$related_post_src_keys[] = $slot . '-src';
	}
	$related_post_src_values = array_fill_keys( $related_post_src_keys, array( 'related_post' ) );

	// try_ only among the containers: `{{join}}` and `{{table}}` postdate the token, so an
	// entry for them could never match.
	$related_post_src_tags = array(
		'text', 'content', 'title', 'permalink', 'image',
		'datetime_single', 'datetime_range', 'email', 'phone',
	);
	if ( function_exists( 'bws_fold_migration_multislot_tags' ) ) {
		foreach ( bws_fold_migration_multislot_tags() as $multislot_tag ) {
			if ( 0 === strpos( $multislot_tag, 'try_' ) ) {
				$related_post_src_tags[] = $multislot_tag;
			}
		}
	}

	// term_ too: the `rel` repair DEFERS a `src:related_post` slot whole, so every family it
	// registers for needs this entry downstream, or the deferred `rel` is orphaned forever.
	// Same hardcoded-`term` limit as the `rel` repair.
	if ( class_exists( 'BWS\DynamicTags\TagTemplateRegistry' ) ) {
		foreach ( \BWS\DynamicTags\TagTemplateRegistry::get_modifier_templates() as $tpl ) {
			if ( ! empty( $tpl['key'] ) ) {
				$related_post_src_tags[] = 'term_' . $tpl['key'];
			}
		}
	}

	foreach ( array_unique( $related_post_src_tags ) as $tag ) {
		$reg::register( array(
			'type'                => 'option',
			'match_tag'           => $tag,
			'match_option_values' => $related_post_src_values,
			'new_tag'             => $tag,
			'transform_callback'  => 'bws_migrate_related_post_src',
			'label'               => sprintf(
				/* translators: %s: tag name */
				__( '{{%s}}: src:related_post → src:ref (relationship key moves to ref)', 'generateblocks' ),
				$tag
			),
		) );
	}

	// ── a BASE tag's flat source triple → depth-0 CHAIN wire ──
	//
	// AFTER every entry that PRODUCES a flat `src:ref` — the `rel` → `ref` repairs and
	// the `related_post` token rewrite — because this consumes one; earlier, those would
	// re-introduce a flat key beside the chain value.
	//
	// Matches on the KEYS: `src:ref` and `srcTermIn` are the two spellings that fan, plus
	// `limit`.
	//
	// `limit` IS ON THIS LIST AND MUST STAY. A tag-level limit is legacy by POSITION, so the
	// transform also absorbs one on wire that is ALREADY a chain — which carries neither
	// `ref` nor `srcTermIn`. Without `limit` here the converter never reaches it while the
	// mount path does: one tag stored two ways. The slot half carries the same rule
	// (bws_fold_migration_match_keys()).
	//
	// COST, accepted: a non-numeric `limit`, or a chain already stating step limits, is
	// reported here and then declined by the transform. Harmless to the RUN (a no-op entry
	// does not halt the cascade); only what the converter ADVERTISES. `match_option_values`
	// cannot express "numeric, on a chain that fans without stated limits".
	if ( function_exists( 'bws_fold_migration_base_tags' ) ) {
		foreach ( bws_fold_migration_base_tags() as $base_tag ) {
			$reg::register( array(
				'type'               => 'option',
				'match_tag'          => $base_tag,
				'match_any_options'  => array( 'ref', 'srcTermIn', 'limit' ),
				'new_tag'            => $base_tag,
				'transform_callback' => 'bws_migrate_base_src_chain',
				'label'              => sprintf(
					/* translators: %s: tag name */
					__( '{{%s}}: flat source (src/ref/srcTermIn) → source chain', 'generateblocks' ),
					$base_tag
				),
			) );
		}
	}

	// ── {{join}} format tokens: escape a `%` the slot LETTERS made significant ──
	//
	// BEFORE the fold entry, and that order is load-bearing. `%1` resolves identically to
	// `%A`; what has to move is a LITERAL `%` before A–J (`Up 10%APR, paid %1`), whose
	// meaning changes once letters tokenize. Literal-or-token is undecidable from the
	// format string, so the transform gates on WIRE ERA: no folded slot key means
	// pre-letters wire. The fold entry ADDS folded keys, so after it this never fires.
	if ( function_exists( 'bws_migrate_join_format_escape' ) ) {
		$reg::register( array(
			'type'               => 'option',
			'match_tag'          => 'join',
			'match_any_options'  => array( 'format' ),
			'new_tag'            => 'join',
			'transform_callback' => 'bws_migrate_join_format_escape',
			'label'              => __( '{{join}}: escape a literal % before a slot letter in the format string', 'generateblocks' ),
		) );
	}

	// ── legacy flat slot keys → folded `{N}:` slot values ──
	//
	// LAST, deliberately ({{join}}'s carry rewrite below is the one entry
	// after it). Every entry above rewrites keys the fold then consumes
	// (`src_2` → `2-src` → `2:src(...)`), and apply_option_migration applies matching
	// entries in registration order. A no-op entry must NOT halt the cascade: this entry
	// matches on `src`/`key`, so on an image tag the as+size entry (a no-op once folded)
	// would otherwise end the cascade before the fold ran.
	//
	// One registration per multislot tag, container parameters DERIVED
	// (bws_fold_migration_container); the base-tag depth-0 half registers above. Slot
	// grammar + rules: includes/helpers/slot-fold-migrate.php. The match surface is NOT
	// the mapper's surface — see bws_fold_migration_match_keys().
	if ( function_exists( 'bws_fold_migration_multislot_tags' ) ) {
		foreach ( bws_fold_migration_multislot_tags() as $tag ) {
			$cfg = bws_fold_migration_container( $tag );
			if ( null === $cfg ) {
				continue;
			}
			$reg::register( array(
				'type'               => 'option',
				'match_tag'          => $tag,
				'match_any_options'  => bws_fold_migration_match_keys( $cfg ),
				'new_tag'            => $tag,
				'transform_callback' => 'bws_migrate_src_chain_slots',
				'label'              => sprintf(
					/* translators: %s: tag name */
					__( '{{%s}}: flat slot options → folded slot values', 'generateblocks' ),
					$tag
				),
			) );
		}
	}

	// ── {{join}}: write carried values into the slots that use them ──
	//
	// AFTER the fold entry: it reads folded slots only, and the fold entry is what makes them.
	$join_cfg = function_exists( 'bws_migrate_join_carry' ) ? bws_fold_migration_container( 'join' ) : null;
	if ( null !== $join_cfg ) {
		$join_slot_keys = array_map( 'bws_slot_ordinal', range( 1, $join_cfg['max'] ) );
		$reg::register( array(
			'type'               => 'option',
			'match_tag'          => 'join',
			'match_any_options'  => $join_slot_keys,
			'new_tag'            => 'join',
			'transform_callback' => 'bws_migrate_join_carry',
			'label'              => __( '{{join}}: write "same as previous" into each slot', 'generateblocks' ),
		) );
	}
}
