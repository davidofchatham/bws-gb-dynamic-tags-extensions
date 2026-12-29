<?php
/**
 * Editor preview label helpers.
 *
 * Functions that build bracket-style preview labels shown in the block editor
 * when a tag resolves empty. Covers base, modifier, and try_ tags across all
 * templates (text, content, image, title, permalink, datetime_*).
 *
 * @package BWS_Dynamic_Tags
 * @since 1.8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wrap a preview label bracket string with link annotation and optional <a> for editor display.
 *
 * Appends "(link: permalink)" or "(link: 'key')" inside the brackets, then wraps the
 * whole string in <a href="#"> so the editor user sees both the annotation and the link
 * treatment. Only fires when linkTo is set (non-empty, non-'none'). Image templates pass
 * no linkTo so this is a no-op for them.
 *
 * @since 1.7.0
 * @param string $bracket_label Already-assembled bracket string e.g. "[Title from Term]".
 * @param array  $options       Tag options array (reads linkTo, linkKey, newTab).
 * @return string Annotated and wrapped label, or original string unchanged.
 */
if ( ! function_exists( 'bws_wrap_preview_label_with_link' ) ) {
function bws_wrap_preview_label_with_link( string $bracket_label, array $options ): string {
	if ( '' === $bracket_label ) {
		return $bracket_label;
	}
	$link_to  = $options['linkTo'] ?? 'none';
	$link_key = trim( $options['linkKey'] ?? '' );
	$new_tab  = bws_flag_is_on( $options, 'newTab' );

	if ( 'none' === $link_to || '' === $link_to ) {
		return $bracket_label;
	}

	// Build annotation suffix.
	if ( 'key' === $link_to ) {
		$annotation = '' !== $link_key ? "(link: '" . esc_html( $link_key ) . "')" : '(link: key)';
	} else {
		$annotation = '(link: ' . esc_html( $link_to ) . ')';
	}

	// Inject annotation before closing bracket.
	if ( str_ends_with( $bracket_label, ']' ) ) {
		$inner   = substr( $bracket_label, 1, -1 );
		$labeled = '[' . $inner . ' ' . $annotation . ']';
	} else {
		$labeled = $bracket_label . ' ' . $annotation;
	}

	// Wrap in <a href="#">.
	$attrs = ' href="#"';
	if ( $new_tab ) {
		$attrs .= ' target="_blank" rel="noopener noreferrer"';
	}
	return '<a' . $attrs . '>' . $labeled . '</a>';
}
}

/**
 * The preview warning for a SKIPPED slot, by the seam's reason.
 *
 * Both multislot previews (join and try_) report this, so the wording lives once. The
 * seam owns the REASON — bws_fold_slot_chain_options() reports it as `skip` and
 * the preview never re-derives the rule — but the author-facing phrasing is preview
 * vocabulary (docs/editor-tag-previews.md), and two copies of the string is the same drift
 * one layer up: the previews already diverged once on the walk itself.
 *
 * WHICH REASONS SPEAK, and why it is not "all of them":
 *   - `'step:<slug>'` → an incomplete step. Flagged, and NAMED for what is missing: the
 *     slot is skipped only because the seam refuses to flatten an unfinished hop into the
 *     un-hopped read, so silence would leave the author hunting for why a fully-sourced
 *     slot vanished. The SLUG comes from the seam — this maps it to author vocabulary and
 *     never re-derives which step was unfinished.
 *   - `'same'` → a `same` root with nothing to be the same AS (no earlier slot
 *     resolved). Flagged, and worded for what the author can DO about it: the chain is
 *     expressible, so "source not supported" would send them after the wrong thing.
 *   - `'read'`  → an unconfigured slot: a normal in-progress state. SILENT.
 *
 * It returns the DETAIL alone and never names the slot: which slots carry a detail, and
 * whether the detail survives at all, is the collapse rule's call
 * (bws_slot_warnings_text) — two slots with different problems print no detail. A phrase
 * that arrived pre-labelled would have to be taken apart again to group it.
 *
 * @since 1.17.0
 * @since 1.17.0 Takes the reason; `'step:<slug>'` and `'same'` added with the
 *               ambient-fallback skips (#74).
 * @since 1.17.0 #104: `'chain'` retired with the flatten; `'step:rows'` named.
 * @since 1.17.0 #105: returns the bare detail; the slot letter belongs to the composer.
 * @param string $reason Skip reason from the seam. Default ''.
 * @return string Detail phrase, or '' when the reason is a silent one.
 */
if ( ! function_exists( 'bws_fold_skip_warning' ) ) {
function bws_fold_skip_warning( string $reason = '' ): string {
	// Keyed by the seam's reason so a new step slug adds a ROW rather than an if-arm, and
	// so the nouns sit together with the per-slot warnings below that they must agree with
	// ("no ref" / "no taxonomy" are the same words a RESOLVED slot uses for the same gap).
	$phrases = array(
		'step:refs'    => 'no ref',
		'step:terms'   => 'no taxonomy',
		'step:rows' => 'no repeater field',
		'same'         => 'no previous source',
	);
	return $phrases[ $reason ] ?? '';
}
}

/**
 * The warning body for a multislot preview: which slots have a problem, and — when they
 * agree about it — what the problem is.
 *
 * ONE grammar for both multislot brackets (join and try_). Slots are named by LETTER,
 * which is the wire key the author reads in `A:src(…)` and the control header they
 * configured it in; `slot N` was a third spelling of the same thing and retires here.
 * No container NOUN: the bracket prefix already says `⚠ Join:` / `⚠ Try:`, so a noun
 * would be the second time one label names the container.
 *
 * THE COLLAPSE RULE — list every slot with a problem, keep the detail only while there is
 * one problem to describe:
 *   - one distinct detail  → `A, C no key`      (the fix is one act, so name it)
 *   - two or more          → `A, B, C misconfigured`
 * A bracket that spelled out disagreeing details reads as a wall on a five-slot tag, and
 * the author has to open the slots either way. It applies to EVERY slot warning, new and
 * old: splitting the rule would give one bracket two grammars.
 *
 * TAG-LEVEL warnings (join's `no format set`) append unchanged and never count toward the
 * distinct-detail test. They are not about slots disagreeing with each other, and a
 * one-press fix should not cost the author the other diagnosis.
 *
 * @since 1.17.0
 * A slot raising TWO warnings is listed ONCE — the letters are keyed by slot ordinal, so the
 * list names slots and the distinct-detail test decides whether a detail survives. Both
 * details still count as distinct, which is the right answer: one slot with two problems is
 * not a bracket that can name either of them usefully.
 *
 * @param array $slot_warnings Per-slot pairs `array( 'n' => int, 'detail' => string )`,
 *                             in any order (sorted by slot here).
 * @param array $tag_warnings  Tag-level warning strings, in the order they were raised.
 * @return string Warning body for the bracket, or '' when there is nothing to warn about.
 */
if ( ! function_exists( 'bws_slot_warnings_text' ) ) {
function bws_slot_warnings_text( array $slot_warnings, array $tag_warnings = array() ): string {
	$parts = array();

	if ( ! empty( $slot_warnings ) ) {
		// Sorted, because the two walks raise skips and per-slot gaps in separate passes —
		// a letter list out of wire order reads as a different tag.
		usort(
			$slot_warnings,
			static function ( $a, $b ) {
				return ( (int) $a['n'] ) <=> ( (int) $b['n'] );
			}
		);

		$letters = array();
		foreach ( $slot_warnings as $warning ) {
			$letters[ (int) $warning['n'] ] = bws_slot_ordinal( (int) $warning['n'] );
		}
		$details = array_unique( array_column( $slot_warnings, 'detail' ) );

		$parts[] = implode( ', ', $letters )
			. ' '
			. ( 1 === count( $details ) ? reset( $details ) : 'misconfigured' );
	}

	return implode( ', ', array_merge( $parts, $tag_warnings ) );
}
}

/**
 * One folded slot's preview summary, from what the render seam made of it.
 *
 * THE one per-slot step for every multislot container that previews its slots off
 * bws_fold_slot_chain_options(): {{join}}'s bracket and {{table}}'s skeleton cells. The
 * walk over slots stays each container's (they seed the carry differently); what a slot
 * READS AS and what is wrong with it is stated here once.
 *
 * `text` is the field part, plus ` from <source>` when the slot binds to a non-current
 * source (slots usually share the current entity, so no noise then).
 *
 * `warning` is at most one detail. A skip's reason speaks only when bws_fold_skip_warning()
 * gives it words; an INERT source reports alone, because the slot reads nothing whatever its
 * key says; otherwise a keyed read with no key, or a fixed read with no text.
 *
 * @since 1.22.0
 * @param array|null $flat       bws_fold_slot_chain_options()'s result; null when it skipped.
 * @param string     $skip       The seam's skip reason.
 * @param bool       $bare_fixed A fixed read shows its text unquoted (join's template mode,
 *                               which already wraps the whole format in “…”).
 * @param string     $rootless_root The root a rootless chain is read from; a table column's
 *                               starts at its row, so it passes `inherit`.
 * @since 1.22.0 `$rootless_root`.
 * @return array|null `{ text: ?string, warning: string }`; `text` null for a skipped slot.
 *                    Null for a slot that is silently skipped (unconfigured).
 */
if ( ! function_exists( 'bws_preview_slot_summary' ) ) {
function bws_preview_slot_summary( ?array $flat, string $skip, bool $bare_fixed = false, string $rootless_root = 'current' ): ?array {
	if ( null === $flat ) {
		$detail = bws_fold_skip_warning( $skip );
		return '' === $detail ? null : array( 'text' => null, 'warning' => $detail );
	}

	$use   = $flat['use'];   // Already canonicalized by the seam ([I3]).
	$key   = $flat['key'];
	$fixed = $flat['fixed'] ?? '';
	$text  = $bare_fixed && 'fixed' === $use
		? esc_html( $fixed )
		: bws_try_preview_field_part( 'text', $use, $key, '', $fixed );

	$inert  = array();
	$source = bws_try_preview_source_part( $flat['src'], true, $inert, $rootless_root );
	// 'Current' goes unsaid unless a rootless chain would start somewhere else.
	if ( '' !== $source && ( 'Current' !== $source || 'current' !== $rootless_root ) ) {
		$text .= ' from ' . $source;
	}

	$warning = bws_preview_inert_warning( $inert, true );
	if ( '' === $warning ) {
		if ( 'fixed' === $use ) {
			$warning = '' === (string) $fixed ? 'fixed text not entered' : '';
		} elseif ( 'title' !== $use && '' === $key ) {
			$warning = 'no key';
		}
	}
	return array( 'text' => $text, 'warning' => $warning );
}
}

/**
 * Build a structured editor preview label for the {{join}} combining tag.
 *
 * join is the standalone COMBINING tag (see join-helpers.php): it absorbs up to
 * BWS_JOIN_MAX_SLOTS base `text` reads as slots and assembles ALL non-empty
 * values into one string (separator or template mode). At editor time the fields
 * rarely exist on the editing context, so — like every other base tag — the
 * callback shows this configuration preview instead of an empty block.
 *
 * Mirrors the base/try_ marker conventions (docs/editor-tag-previews.md):
 *   [Join {field list}]                       — separator mode, default sep
 *   [Join {field list} (sep: “X”)]            — separator mode, custom sep
 *   [Join “'first' ('last')”]                 — template mode: format quoted with
 *                                               %N substituted by slot field
 *                                               parts (+ inline ` from {src}`
 *                                               on non-current slots); unbound
 *                                               %N stays literal
 *   [⚠ Join: {warnings}]                      — misconfigured slot(s) / no format
 * Trailing ` (fallback: “X”)` appended when `fallback` is set.
 *
 * Slot walk goes through the SAME seam bws_join_callback() renders through
 * (bws_fold_slot_struct + bws_fold_slot_chain_options), so it reads folded and legacy
 * wire alike and cannot drift from the renderer. It used to hold its own transcription
 * of the skip rule and the carry-forward, which is exactly the copy that made "the
 * preview matches the callback" a claim rather than a property. No link-wrap (join
 * composes raw values).
 *
 * @since 1.15.0
 * @since 1.17.0 Reads through the folded-slot seam (FW-56/57) instead of its own copy
 *               of join's slot walk.
 * @param array $options Parsed tag options (folded slot keys `A`,`B`,… or the legacy
 *                       flat per-slot keys; tag-level mode/valueSep/format/fallback).
 * @return string Bracket preview label, or '' when nothing is configured.
 */
if ( ! function_exists( 'bws_build_join_preview_label' ) ) {
function bws_build_join_preview_label( array $options ): string {
	$max      = defined( 'BWS_JOIN_MAX_SLOTS' ) ? BWS_JOIN_MAX_SLOTS : 10;
	$mode     = $options['mode'] ?? '';
	$format   = $options['format'] ?? '';
	$sep      = $options['valueSep'] ?? '';
	$fallback = $options['fallback'] ?? '';

	// Walk slots 1..max through the render seam. A slot the seam skips (unconfigured,
	// or a chain the flat read cannot express) contributes nothing here either.
	$parts         = array();
	$slot_warnings = array();
	$tag_warnings  = array();
	// Same seed as bws_join_callback: the slots read through the text leaf.
	$carry         = bws_fold_empty_carry( bws_use_stripped_default( 'text' ) );
	// Under a tag source a rootless slot starts there, so only `current` is named.
	$carry['tag_source'] = function_exists( 'bws_fold_tag_source' ) && '' !== bws_fold_tag_source( $options );
	$rootless            = $carry['tag_source'] ? BWS_FOLD_INHERIT_ROOT : 'current';
	for ( $n = 1; $n <= $max; $n++ ) {
		$slot = function_exists( 'bws_fold_slot_struct' ) ? bws_fold_slot_struct( $n, $options, 'join' ) : null;
		if ( null === $slot ) {
			continue;
		}
		$flat = bws_fold_slot_chain_options( $slot, $carry, true );
		$skip = $flat['skip'];
		// Template mode already wraps the whole format in “…”, so a fixed slot's own
		// quotes would nest; its text reads as the literal it is.
		$summary = bws_preview_slot_summary( '' === $skip ? $flat : null, $skip, 'template' === $mode, $rootless );
		if ( null === $summary ) {
			continue;
		}
		if ( '' !== $summary['warning'] ) {
			$slot_warnings[] = array( 'n' => $n, 'detail' => $summary['warning'] );
		}
		if ( null !== $summary['text'] ) {
			$parts[ $n ] = $summary['text'];
		}
	}

	// Template mode with no format is unresolvable — warn (matches the callback
	// returning '' for template+empty-format).
	if ( 'template' === $mode && '' === $format ) {
		$tag_warnings[] = 'no format set';
	}

	// Nothing configured at all → no preview (GB shows its own placeholder).
	if ( empty( $parts ) && empty( $slot_warnings ) && empty( $tag_warnings ) ) {
		return '';
	}

	$warning_text = bws_slot_warnings_text( $slot_warnings, $tag_warnings );
	if ( '' !== $warning_text ) {
		$inner = '⚠ Join: ' . $warning_text;
		if ( '' !== $fallback ) {
			$inner .= ' (fallback: “' . $fallback . '”)';
		}
		return bws_wrap_preview_label_with_link( '[' . $inner . ']', $options );
	}

	if ( 'template' === $mode ) {
		// Format string shown with %N tokens substituted by their slot's field
		// part (source annotation inline) — the author reads structure and
		// bindings in one string. Unbound %N stays literal (visible mistake,
		// matches render). ~…~ group delimiters shown as typed.
		$inner = 'Join “' . bws_join_preview_format( $format, $parts ) . '”';
	} else {
		$inner = 'Join ' . implode( ', ', $parts );
		// Custom separator noted; the default ', ' is unremarkable, so omit it.
		if ( '' !== $sep ) {
			$inner .= ' (sep: “' . $sep . '”)';
		}
	}

	if ( '' !== $fallback ) {
		$inner .= ' (fallback: “' . $fallback . '”)';
	}
	return bws_wrap_preview_label_with_link( '[' . $inner . ']', $options );
}
}

/**
 * Substitute wire tokens in a join format string with per-slot display parts, for the
 * template-mode preview label.
 *
 * The tokens are read by bws_join_format_substitute(), the grammar render reads them by,
 * so the preview cannot understand a different alphabet from the one render does. A token
 * with no configured slot stays literal, so the misconfiguration is visible.
 *
 * `%%` shows as `%`, as render prints it (decided in #49). `~…~` groups still show raw: they
 * cannot be resolved without slot values, and a static `%%` can.
 *
 * @since 1.15.0
 * @since 1.17.0 Reads `%A` alongside `%1`.
 * @since 1.26.0 Drops the `$max` parameter: the caller only builds parts for slots in range.
 * @since 1.26.0 `%%` shows as `%`; a part containing a token is no longer re-read as one.
 * @param string $format Author-written wire format.
 * @param array  $parts  Slot-number-keyed display parts (field + optional src).
 * @return string Display format.
 */
if ( ! function_exists( 'bws_join_preview_format' ) ) {
function bws_join_preview_format( string $format, array $parts ): string {
	return bws_join_format_substitute( $format, $parts );
}
}

/**
 * An image tag's `fallback` as the preview shows it (FW-197).
 *
 * The stored value is an attachment reference (`media,<ID>`, or a bare id from before), so the
 * preview names the attachment, as a pinned `post,<ID>` source is named: its title, else
 * "Media #<ID>". A legacy URL, or anything that is no reference, stays as typed.
 *
 * @since 1.26.0
 * @param mixed $fallback The stored `fallback` value.
 * @return string Display text, unescaped like every other fallback the label prints.
 */
if ( ! function_exists( 'bws_preview_image_fallback' ) ) {
function bws_preview_image_fallback( $fallback ): string {
	$id = function_exists( 'bws_media_fallback_id' ) ? bws_media_fallback_id( $fallback, false ) : 0;
	if ( ! $id ) {
		return (string) $fallback;
	}
	$title = function_exists( 'get_the_title' ) ? get_the_title( $id ) : '';
	return '' !== $title ? $title : 'Media #' . $id;
}
}

/**
 * Build a structured editor preview label for a try_ tag's slot fallback chain.
 *
 * Walks slots 1-5, applies carry-forward (slot ≥2 empty fields resolve `same` against the prior slot's
 * canonical value), then renders a comma-separated summary keyed off the template's
 * field-part shape. Image excluded for output-attribute modes (url/id) where the
 * bracket string would break HTML attributes.
 *
 * @since 1.6.0
 * @since 1.21.0 `$loop_cfg` (FW-141 03b) — the per-slot read and no-key facts are the walk's.
 * @param array  $options       Parsed tag options (slot fields prefixed N- for N≥2).
 * @param string $base_template Template key ('text', 'content', 'image', 'title', 'permalink', 'datetime_single', 'datetime_range').
 * @param array  $loop_cfg      The family's attempt-walk config, the SAME array the try_
 *                              callback hands bws_try_run_attempts().
 * @return string Bracket preview label, or '' when template excluded or no slots configured.
 */
if ( ! function_exists( 'bws_build_try_preview_label' ) ) {
function bws_build_try_preview_label( array $options, string $base_template, array $loop_cfg ): string {
	// Image `as` may carry a folded `,<size>` arg (as+size fold, FW-52) — read the
	// bare return MODE for the exclusion test. Datetime/other `as` has no size fold.
	$as       = ( 'image' === $base_template && function_exists( 'bws_parse_as_option' ) )
		? bws_parse_as_option( $options )['mode']
		: ( $options['as'] ?? '' );
	$fallback = $options['fallback'] ?? $options['fallback_text'] ?? '';
	if ( 'image' === $base_template ) {
		$fallback = bws_preview_image_fallback( $fallback );
	}

	// Image previews only for the text modes (see bws_image_preview_modes()).
	if ( 'image' === $base_template && ! isset( bws_image_preview_modes()[ $as ] ) ) {
		return '';
	}

	// Permalink excluded — URL context, bracket string breaks <a href>.
	if ( 'permalink' === $base_template ) {
		return '';
	}

	// The family's facts come from the walk's own config, never re-derived here: which
	// templates read per slot, the carry seed, and which reads need no key are the walk's
	// to state, and a preview that answered them itself would describe a different tag.
	$use_default  = (string) ( $loop_cfg['default_use'] ?? '' );
	$per_slot_use = ! empty( $loop_cfg['per_slot_use'] );

	// Walk slots 1-5 through the SAME render seam the callback resolves with
	// (bws_fold_slot_struct + bws_fold_slot_chain_options), so this preview reads folded
	// and legacy wire alike and cannot drift from what will actually render. The walk
	// this replaced was a private copy of the era rules, the skip rule and the
	// carry-forward — the third such copy, and the one most likely to go stale, since
	// nothing renders when it is wrong.
	$slots = [];
	// Slots the seam cannot express. Kept separate from $slots so a tag whose ONLY
	// slot is inexpressible reports the real reason instead of "no slots configured".
	$slot_warnings = [];
	$carry         = bws_fold_empty_carry( $use_default );
	for ( $n = 1; $n <= 5; $n++ ) {
		$slot = function_exists( 'bws_fold_slot_struct' )
			? bws_fold_slot_struct( $n, $options, 'try', $per_slot_use, $loop_cfg['flat_per_slot_use'] ?? null, ! empty( $loop_cfg['per_slot_reads'] ) )
			: null;
		if ( null === $slot ) {
			continue;
		}
		$flat = bws_fold_slot_chain_options( $slot, $carry, false );
		$skip = $flat['skip'];
		if ( '' !== $skip ) {
			// 'read' cannot happen here (an absent read CARRIES OVER in a selecting
			// container); every other reason speaks — bws_fold_skip_warning() owns which
			// and in what words, so a new reason is added there and not tested here.
			$detail = bws_fold_skip_warning( $skip );
			if ( '' !== $detail ) {
				$slot_warnings[] = array( 'n' => $n, 'detail' => $detail );
			}
			continue;
		}

		// The source part is built HERE rather than in the display pass below, because its
		// inert report has to reach the warnings — and asking for it twice would parse the
		// slot's chain twice (see the door's out-param).
		$inert = array();
		$slots[] = [
			'n'     => $n,
			// The slot's WHOLE source, as the depth-0 chain wire the seam emits (#104).
			'src'   => $flat['src'],
			'key'   => $flat['key'],
			'use'   => $flat['use'],
			'fixed' => $flat['fixed'] ?? '',
			// Whether the slot STATES a read of its own, as against reusing the previous one:
			// a read-list slot's warnings belong to the slot that states it.
			'own'   => 'datetime' === ( $slot['read']['kind'] ?? '' ),
			'part'  => bws_try_preview_source_part( $flat['src'], true, $inert ),
			'inert' => bws_preview_inert_warning( $inert, true ),
		];
	}

	if ( empty( $slots ) ) {
		$warning_text = bws_slot_warnings_text( $slot_warnings );
		$inner        = '⚠ Try: ' . ( '' === $warning_text ? 'no slots configured' : $warning_text );
		if ( $fallback ) {
			$inner .= ' (fallback: “' . $fallback . '”)';
		}
		return bws_wrap_preview_label_with_link( '[' . $inner . ']', $options );
	}

	// Collect per-slot warnings, onto the skip flags the walk above already raised — same
	// list, since both are one slot's problem and the collapse rule groups across them.
	// The `src:ref` with no ref key warning that stood here belongs to the seam now
	// (`step:refs`, already raised as a skip), and always did in substance: an unfinished
	// relationship step never reaches this point.
	foreach ( $slots as $slot ) {
		// An INERT source reports ALONE (see the combining walk) — the slot reads nothing
		// whatever its key says.
		if ( '' !== $slot['inert'] ) {
			$slot_warnings[] = array( 'n' => $slot['n'], 'detail' => $slot['inert'] );
			continue;
		}

		// The walk's own gate: a slot it would skip for want of a key warns here. Asked
		// FIRST, so a `fixed` a family does not serve warns about the key the walk wants.
		// The slot's source rides in too: a media-rooted slot reads the item, not a key.
		if ( bws_try_slot_needs_key( $loop_cfg, $slot['use'], $slot['src'] ) ) {
			if ( '' === $slot['key'] ) {
				$slot_warnings[] = array( 'n' => $slot['n'], 'detail' => 'no key' );
			}
		} elseif ( 'fixed' === $slot['use'] && '' === (string) $slot['fixed'] ) {
			// The fixed read (FW-141) has no key to name; only its own text can be missing.
			$slot_warnings[] = array( 'n' => $slot['n'], 'detail' => 'fixed ' . bws_fixed_noun( $base_template ) . ' not entered' );
		}
	}

	$warning_text = bws_slot_warnings_text( $slot_warnings );
	if ( '' !== $warning_text ) {
		$inner = '⚠ Try: ' . $warning_text;
		if ( $fallback ) {
			$inner .= ' (fallback: “' . $fallback . '”)';
		}
		return bws_wrap_preview_label_with_link( '[' . $inner . ']', $options );
	}

	// Compute uniformity across slots.
	$field_parts  = [];
	$source_parts = [];
	foreach ( $slots as $slot ) {
		$field_parts[]  = bws_try_preview_field_part( $base_template, $slot['use'], $slot['key'], $as, $slot['fixed'] );
		$source_parts[] = $slot['part'];
	}
	$uniform_field  = 1 === count( array_unique( $field_parts ) );
	$uniform_source = 1 === count( array_unique( $source_parts ) );

	// Datetime templates: base shape + source list.
	if ( bws_preview_is_datetime( $base_template ) ) {
		$part_options = $options;
		if ( ! empty( $loop_cfg['per_slot_reads'] ) ) {
			// Every slot reads for itself: a fault is its slot's, named by its letter, and the shape
			// is slot A's read; a slot A that states none, or that is not in the walk, leaves the
			// read-less shape whatever a later slot reads.
			// The tag-level key and use are no read of any slot, so neither feeds either.
			$read_faults = array();
			foreach ( $slots as $slot ) {
				if ( ! $slot['own'] ) {
					continue;
				}
				bws_datetime_reads( array( 'key' => $slot['key'], 'use' => $slot['use'] ), true, $faults );
				$fault_text = bws_datetime_fault_text( $faults );
				if ( '' !== $fault_text ) {
					$read_faults[] = bws_slot_ordinal( $slot['n'] ) . ': ' . $fault_text;
				}
			}
			if ( $read_faults ) {
				return bws_preview_warning_label( implode( '; ', $read_faults ), $options, '⚠ Try: ', (string) $fallback );
			}
			$part_options = array_diff_key( $options, array_fill_keys( BWS_TRY_TAG_LEVEL_READ_KEYS, null ) );
			foreach ( $slots as $slot ) {
				if ( 1 === $slot['n'] && $slot['own'] ) {
					$part_options['key'] = $slot['key'];
					$part_options['use'] = $slot['use'];
				}
			}
		}
		$datetime_part = bws_preview_datetime_part( $part_options, bws_datetime_family( $base_template ) );
		if ( $uniform_source ) {
			// Single slot or all sources match — drop source list, keep base form.
			$inner = 'Try ' . $datetime_part;
			$src_segment = $source_parts[0];
			if ( '' !== $src_segment && 'Current' !== $src_segment ) {
				$inner .= ' from ' . $src_segment;
			}
		} else {
			$inner = 'Try ' . $datetime_part . ' from ' . implode( ', ', $source_parts );
		}
		if ( $fallback ) {
			$inner .= ' (fallback: “' . $fallback . '”)';
		}
		return bws_wrap_preview_label_with_link( '[' . $inner . ']', $options );
	}

	// Template-name prefix per matrix:
	//   text → no template label (default).
	//   content/image → label always (with as-suffix for image).
	//   title/permalink → template name only (no slot variance possible).
	$template_label = bws_try_preview_template_label( $base_template, $as );

	// Title/permalink: single value per slot, always uniform → just `[Try Title]`/`[Try Permalink]`.
	if ( in_array( $base_template, [ 'title', 'permalink' ], true ) ) {
		$inner = 'Try ' . $template_label;
		// Source list when sources vary.
		if ( ! $uniform_source ) {
			$inner .= ' from ' . implode( ', ', $source_parts );
		} else {
			$src_segment = $source_parts[0];
			if ( '' !== $src_segment && 'Current' !== $src_segment ) {
				$inner .= ' from ' . $src_segment;
			}
		}
		if ( $fallback ) {
			$inner .= ' (fallback: “' . $fallback . '”)';
		}
		return bws_wrap_preview_label_with_link( '[' . $inner . ']', $options );
	}

	// Default-mode collapse: single slot at template default → bare label.
	// Applies to content/image only (text has no label to collapse to).
	if ( 1 === count( $slots ) && '' !== $template_label ) {
		$slot = $slots[0];
		// At the template's stripped default, and — where that default is key-mode —
		// with no key chosen, since a keyed read is a configuration, not the default.
		$is_template_default = '' !== $use_default && $use_default === $slot['use']
			&& ( 'key' !== $use_default || '' === $slot['key'] );
		// (Image default would never hit this — empty key triggers warning above.)
		if ( $is_template_default ) {
			$inner = 'Try ' . $template_label;
			$src_segment = $source_parts[0];
			if ( '' !== $src_segment && 'Current' !== $src_segment ) {
				$inner .= ' from ' . $src_segment;
			}
			if ( $fallback ) {
				$inner .= ' (fallback: “' . $fallback . '”)';
			}
			return bws_wrap_preview_label_with_link( '[' . $inner . ']', $options );
		}
	}

	// Render based on uniformity.
	if ( $uniform_field && $uniform_source ) {
		// Single distinct slot effective. Rare past slot 1.
		$inner = 'Try';
		if ( '' !== $template_label ) {
			$inner .= ' ' . $template_label . ': ' . $field_parts[0];
		} else {
			$inner .= ' ' . $field_parts[0];
		}
		$src_segment = $source_parts[0];
		if ( '' !== $src_segment && 'Current' !== $src_segment ) {
			$inner .= ' from ' . $src_segment;
		}
	} elseif ( $uniform_field ) {
		// Same field, varying sources. Render `from <list>`.
		$inner = 'Try';
		if ( '' !== $template_label ) {
			$inner .= ' ' . $template_label . ': ' . $field_parts[0];
		} else {
			$inner .= ' ' . $field_parts[0];
		}
		$inner .= ' from ' . implode( ', ', $source_parts );
	} elseif ( $uniform_source ) {
		// Same source, varying fields. Render field list.
		$inner = 'Try';
		if ( '' !== $template_label ) {
			$inner .= ' ' . $template_label . ': ' . implode( ', ', $field_parts );
		} else {
			$inner .= ' ' . implode( ', ', $field_parts );
		}
		$src_segment = $source_parts[0];
		if ( '' !== $src_segment && 'Current' !== $src_segment ) {
			$inner .= ' from ' . $src_segment;
		}
	} else {
		// Mixed: per-slot enumeration, each slot = field + ' from ' + source.
		$slot_summaries = [];
		foreach ( $slots as $i => $slot ) {
			$slot_summary = $field_parts[ $i ];
			$src_segment  = $source_parts[ $i ];
			if ( '' !== $src_segment ) {
				$slot_summary .= ' from ' . $src_segment;
			}
			$slot_summaries[] = $slot_summary;
		}
		$inner = 'Try';
		if ( '' !== $template_label ) {
			$inner .= ' ' . $template_label . ': ' . implode( ', ', $slot_summaries );
		} else {
			$inner .= ' ' . implode( ', ', $slot_summaries );
		}
	}

	if ( $fallback ) {
		$inner .= ' (fallback: “' . $fallback . '”)';
	}
	return bws_wrap_preview_label_with_link( '[' . $inner . ']', $options );
}
}

/**
 * Image `as` modes that preview, mapped to the suffix after "Image".
 *
 * An allowlist, deliberately: these modes print text. `url`/`id` land in an attribute
 * where a bracketed label silently breaks the element, and any unrecognized mode
 * renders as a URL, so it must not preview either. The keys are the allowlist and the
 * values are the labels, so a mode cannot be permitted without being named.
 *
 * @since 1.26.0
 * @return array<string,string>
 */
if ( ! function_exists( 'bws_image_preview_modes' ) ) {
function bws_image_preview_modes(): array {
	return [
		'alt'     => ' Alt Text',
		'caption' => ' Caption',
		'title'   => ' Title',
	];
}
}

/**
 * Template-name label for try_ preview labels.
 *
 * Returns '' for text (text is the default; no template label needed). Returns
 * 'Content', 'Image Alt Text'/'Image Caption'/'Image Title', 'Title', 'Permalink'
 * for the other templates.
 *
 * @since 1.6.0
 */
if ( ! function_exists( 'bws_try_preview_template_label' ) ) {
function bws_try_preview_template_label( string $base_template, string $as ): string {
	switch ( $base_template ) {
		case 'text':
			return '';
		case 'content':
			return 'Content';
		case 'image':
			return 'Image' . ( bws_image_preview_modes()[ $as ] ?? '' );
		case 'title':
			return 'Title';
		case 'permalink':
			return 'Permalink';
		case 'email':
			return 'Email';
		case 'phone':
			return 'Phone';
	}
	return '';
}
}

/**
 * What a family's fixed read asks the author to type, for the "not entered" warnings.
 *
 * @since 1.21.0
 * @param string $base_template Template key.
 * @return string 'text' / 'email' / 'phone number', or '' for a family with no fixed read.
 */
if ( ! function_exists( 'bws_fixed_noun' ) ) {
function bws_fixed_noun( string $base_template ): string {
	return array( 'text' => 'text', 'email' => 'email', 'phone' => 'phone number' )[ $base_template ] ?? '';
}
}

/**
 * Build a try_ preview slot's field-part.
 *
 * Mode-value keywords (Title, Excerpt, Content, Featured) capitalized.
 * User-supplied identifiers wrapped in straight single quotes.
 *
 * @since 1.6.0
 * @since 1.21.0 $fixed (FW-141 02) — the fixed-text read's own preview string.
 * @param string $fixed The fixed text, when $use is 'fixed'; ignored otherwise.
 */
if ( ! function_exists( 'bws_try_preview_field_part' ) ) {
function bws_try_preview_field_part( string $base_template, string $use, string $key, string $as, string $fixed = '' ): string {
	switch ( $base_template ) {
		case 'text':
			if ( 'fixed' === $use ) {
				return '“' . esc_html( $fixed ) . '”';
			}
			return 'title' === $use ? 'Title' : "'" . $key . "'";
		case 'content':
			if ( 'excerpt' === $use ) {
				return 'Excerpt';
			}
			if ( 'key' === $use ) {
				return "'" . $key . "'";
			}
			return 'Content';
		case 'image':
			return 'featured' === $use ? 'Featured' : "'" . $key . "'";
		case 'title':
			return 'Title';
		case 'permalink':
			return 'Permalink';
		case 'email':
		case 'phone':
			return 'fixed' === $use ? '“' . esc_html( $fixed ) . '”' : "'" . $key . "'";
	}
	return '';
}
}

/**
 * A taxonomy's singular label for preview text, falling back to its raw slug.
 *
 * ONE owner for a lookup that had grown three copies — the try_ slot's source part, the
 * base tag's term segment, and (since the chain read) one segment per `terms`
 * step. All three want the same answer, and the fallback is the load-bearing half: an
 * unregistered taxonomy must still name itself rather than printing an empty segment.
 *
 * @since 1.17.0
 * @param string $tax Taxonomy slug.
 * @return string Singular label, or the slug when the taxonomy is not registered.
 */
if ( ! function_exists( 'bws_preview_tax_label' ) ) {
function bws_preview_tax_label( string $tax ): string {
	$tax_obj = get_taxonomy( $tax );
	return $tax_obj ? $tax_obj->labels->singular_name : $tax;
}
}

/**
 * The marker a preview appends to a root argument that names no reachable entity. THE ONE
 * SPELLING: the namer writes it and every surface that reads it back (the `{{table}}`
 * skeleton note) matches this, never its own copy of the words.
 */
if ( ! defined( 'BWS_PREVIEW_ENTITY_UNAVAILABLE' ) ) {
	define( 'BWS_PREVIEW_ENTITY_UNAVAILABLE', '(not available)' );
}

/**
 * The `entity_resolvers` every caller with a real WordPress passes to
 * bws_preview_source_segments(), keyed by root token.
 *
 * `term` takes `bws_get_validated_term()` (taxonomy-helpers.php), not bare `get_term`: the
 * plugin's one "is this term real" rule, already the answer every other term-existence read in
 * this codebase takes, rather than a second falsy/WP_Error check owned only by the preview.
 * `post` has no equivalent helper to route through (D13: no legacy read path to keep
 * compatible with, unlike term's), so it takes bare `get_post`, D20's own stated default;
 * bws_preview_root_entity_segment() already treats a null return as unavailable without a
 * WP_Error check to make.
 *
 * @since 1.23.0
 * @return array<string,string>
 */
if ( ! function_exists( 'bws_preview_entity_resolvers' ) ) {
function bws_preview_entity_resolvers(): array {
	return array(
		'term' => 'bws_get_validated_term',
		'post' => 'get_post',
		'media' => 'bws_preview_media_entity',
	);
}
}

/**
 * A `media,<ID>` root's argument as the preview names it (FW-197): the attachment's title, else
 * "Media #<ID>", so the segment reads "Media: Team photo" or "Media #5". An id that is no
 * attachment resolves nothing (the root refuses it too), so it reads as unavailable.
 *
 * @since 1.26.0
 * @param int $id The root's argument.
 * @return object|null An entity bws_preview_root_entity_segment() can name, or null.
 */
if ( ! function_exists( 'bws_preview_media_entity' ) ) {
function bws_preview_media_entity( int $id ) {
	$post = function_exists( 'get_post' ) ? get_post( $id ) : null;
	if ( ! $post || 'attachment' !== ( $post->post_type ?? '' ) ) {
		return null;
	}
	$title = trim( (string) ( $post->post_title ?? '' ) );
	return '' !== $title ? $post : (object) array( 'segment' => 'Media #' . $id );
}
}

/**
 * The author-facing segment for one root's ARGUMENT — "Term: News" (D20, FW-39).
 *
 * THREE distinct answers, and they are three different questions:
 *   - the argument resolves to a named entity  → "<Label>: <Name>" ("Term: News")
 *   - the argument resolves to NOTHING         → "<root> <arg> (not available)" — a deleted
 *     term, so the author can find and repoint the tag rather than read a silent blank.
 *   - the argument cannot be READ AT ALL (not numeric, or the resolver hands back
 *     something with no name) → the root and argument as typed ("term abc"), because
 *     naming nothing is a worse answer than showing what was typed.
 *
 * BOTH FALLBACKS ARE SPACE-SEPARATED, NOT the wire's `term,34` — see the assignment. The
 * preview is prose, not a tag, and nothing parses it back.
 *
 * THE RESOLVER IS INJECTED, never called directly by name — see
 * bws_preview_source_segments()'s `entity_resolvers` param. That is what lets
 * tools/test/preview-label-test.php hold this behaviour with a fake resolver instead of
 * asserting against a live WordPress term, and what lets bws_build_preview_label() (the
 * one caller with a real WordPress to ask) supply `get_term` without this file gaining a
 * WP dependency it does not otherwise have.
 *
 * A missing resolver (null, the default when the caller supplies none) answers the
 * fallback-to-token case unconditionally — the same answer an unreadable argument gets —
 * because a kind with no resolver is a kind this function cannot name, and guessing would
 * be worse than the token.
 *
 * @since 1.20.0
 * @param string        $root     The declaring root's token ('term').
 * @param string        $arg      The root's argument, verbatim.
 * @param string        $label    What the argument means to an author ("Term").
 * @param callable|null $resolver fn( int $id ): object|null|WP_Error — the entity, or a
 *                                falsy/error value when there is none. Untyped return
 *                                deliberately: `get_term()` returns WP_Term|WP_Error|null,
 *                                and the caller's own default may differ.
 * @return string
 */
if ( ! function_exists( 'bws_preview_root_entity_segment' ) ) {
function bws_preview_root_entity_segment( string $root, string $arg, string $label, $resolver = null ): string {
	// SPACE, NOT THE WIRE'S COMMA. `term,34` is the serialized form; this string is prose an
	// author reads in a preview, and the comma there reads as punctuation inside a sentence
	// rather than as the separator it is on the wire. The preview never round-trips back
	// into a tag, so nothing parses this and the two spellings cannot come to disagree —
	// bws_fold_emit_chain() remains the only thing that writes the comma form.
	$token = $root . ' ' . $arg;

	if ( ! is_numeric( $arg ) || null === $resolver ) {
		return $token;
	}

	$entity = call_user_func( $resolver, (int) $arg );
	if ( ! $entity || ( function_exists( 'is_wp_error' ) && is_wp_error( $entity ) ) ) {
		return $token . ' ' . BWS_PREVIEW_ENTITY_UNAVAILABLE;
	}

	// `name` is WP_Term's; a future kind (post) reads `post_title` instead — this
	// function stays generic by trying both rather than branching on $root, so a third
	// kind with either property needs no change here.
	// An entity may name itself WHOLE (an untitled attachment: "Media #5", not "Media: #5").
	if ( is_object( $entity ) && isset( $entity->segment ) ) {
		return (string) $entity->segment;
	}
	$name = '';
	if ( is_object( $entity ) ) {
		$name = (string) ( $entity->name ?? $entity->post_title ?? '' );
	} elseif ( is_array( $entity ) ) {
		$name = (string) ( $entity['name'] ?? $entity['post_title'] ?? '' );
	}

	return '' === $name ? $token : ( $label . ': ' . $name );
}
}

/**
 * The author-facing SEGMENTS naming a source, from the chain that describes it.
 *
 * ONE namer behind all three previews (base, join, try_). It used to be assembled inline
 * in bws_build_preview_label() while the two slot walks shared a smaller flat-triple copy
 * in bws_try_preview_source_part() — and a source is one concept, so a vocabulary change
 * had to be typed in two places and land in the previews at two different times. The slot
 * walks had already drifted from each other once before the fold seam absorbed them; this
 * is the same drift one level up, and this function is where it stops.
 *
 * A container wanting different text takes a PARAMETER, never its own literal — the
 * `$allow_same` precedent on the slot read builder. Which container turns which switch off,
 * and why each difference is real rather than a preference, is the switch table in
 * docs/editor-tag-previews.md §Context part (owner doc, not restated here).
 *
 * MISSING ARGUMENTS are REPORTED, not rendered. An argless fanning step is not decoration:
 * the engine answers empty for it, so the chain short-circuits and the tag renders nothing.
 * Which words that gets is the caller's (a base tag says "No ref key set", a slot says
 * "B no ref"), so this reports the SLUG and never the sentence.
 *
 * @since 1.17.0
 * @param array $chain   Parsed chain (bws_fold_parse_chain shape).
 * @param array $params  Per-container switches, every one defaulting to the base tag's
 *                       reading: `named_current` (name the ambient entity 'Current'),
 *                       `roots` (name a registered root in author terms), `site` ('Site'
 *                       for a site root).
 * AN INERT CHAIN IS REPORTED TOO, and the bound on WHICH inertness is the whole design.
 * Only what is decidable from the wire alone, with NO per-template knowledge:
 *   - an unknown STEP slug, at any position (BWS_FOLD_STEP_TYPES owns that definition)
 *   - an unregistered ROOT token
 *   - a RETIRED source token (BWS_FOLD_RETIRED_SRC_TOKENS), which has a NAMED REPAIR
 *   - a DECLARING ROOT with NO ARGUMENT (D8, FW-39) — decidable from the wire the same way
 *     the others are: the root is registered and declares an argument, and `$root_arg`
 *     is simply empty. Exempt when the declaration states ROOT_ARGLESS_OWNER_RESOLVES —
 *     that root is not unfinished, it answers a bare token by its own stated rule.
 * An AMBIENT root never flags: what the ambient entity is on a given request is not knowable at parse time,
 * unknowable ([I9]), so guessing would cry wolf on every ordinary tag. A registered but
 * UNOFFERED root never flags either — offering is not resolving, and a source an integrator
 * stopped offering still renders (gating this on `is_selectable_root()` is the named trap).
 * A well-formed source no arm consumes YET is not inert and is not flagged: that is an
 * unimplemented arm, a per-template fact with a shelf life (FW-74).
 *
 * DETECTION SITS OUTSIDE EVERY DISPLAY SWITCH, deliberately. `roots => false` means "do not
 * NAME a registered root", not "do not CHECK one" — the slot door sets it, so a check under
 * that switch would silently stop flagging on every slot.
 *
 * @param array $missing Out-param: slugs of fanning steps with no argument, as
 *                       `array( 'refs' => true, 'terms' => true, 'rows' => true )`.
 * @param array $inert   Out-param: what makes this chain resolve to nothing, as at most one
 *                       of `retired`/`root`/`step`/`no_arg` keyed to the offending token.
 *                       Worded by bws_preview_inert_warning(), never here.
 * @since 1.20.0 `entity_resolvers` param + ROOT-ARGUMENT naming, and the `no_arg` inert
 *               reason (D8/D20, FW-39).
 * @return string[] Ordered segments (root name, one per relationship step, site, one per
 *                  term step). Space-join them for a source part.
 */
if ( ! function_exists( 'bws_preview_source_segments' ) ) {
function bws_preview_source_segments( array $chain, array $params = array(), array &$missing = array(), array &$inert = array() ): array {
	// Merged rather than read switch-by-switch, so every read is one idiom: a default-TRUE
	// switch read as `! isset( … ) || …` beside a default-FALSE one read as `! empty( … )`
	// is two rules a reader has to keep apart, and picking the wrong one silently inverts a
	// switch that no existing case exercises.
	$params = array_merge(
		array(
			'named_current'    => false,
			'roots'            => true,
			'site'             => true,
			// INJECTED (D20), never called directly, so the pure preview harness holds
			// this behaviour rather than restating it as prose. Keyed by root token;
			// `term` defaults to `get_term` at the call site that owns WordPress (see
			// bws_build_preview_label()), so this file stays loadable with no WP present.
			'entity_resolvers' => array(),
		),
		$params
	);
	$named_current     = ! empty( $params['named_current'] );
	$name_roots        = ! empty( $params['roots'] );
	$name_site         = ! empty( $params['site'] );
	$entity_resolvers  = is_array( $params['entity_resolvers'] ) ? $params['entity_resolvers'] : array();

	$missing  = array();
	$inert    = array();
	$segments = array();

	$root     = function_exists( 'bws_fold_chain_root' ) ? bws_fold_chain_root( $chain ) : '';
	$root_arg = function_exists( 'bws_fold_chain_root_arg' ) ? bws_fold_chain_root_arg( $chain ) : '';
	$steps    = array_values( $chain );
	if ( '' !== $root && ! empty( $steps ) ) {
		// Position 0 is the ROOT, which the factory consumes — never a step.
		array_shift( $steps );
	}

	// ── INERT? ──────────────────────────────────────────────────────────────────────
	//
	// Above every display switch, and before the segments, because a chain that resolves
	// to nothing is one answer whatever the caller was going to say about it.
	// `inherit` (a table column's row) is a reserved root the registry never holds, so it is
	// known here by name rather than by lookup.
	$internal_roots = array( 'current', 'site', 'ref', 'post', 'term', defined( 'BWS_FOLD_INHERIT_ROOT' ) ? BWS_FOLD_INHERIT_ROOT : 'inherit' );
	$retired_roots = defined( 'BWS_FOLD_RETIRED_SRC_TOKENS' ) ? BWS_FOLD_RETIRED_SRC_TOKENS : array();
	if ( '' !== $root && ! in_array( $root, $internal_roots, true ) ) {
		if ( in_array( $root, $retired_roots, true ) ) {
			// REGISTERED (the registry keeps its dead by policy) but inert by decision
			// (#56), so "unknown" would be a false statement — and unlike every other
			// warning here this one has a NAMED REPAIR the author can go and run.
			$inert['retired'] = $root;
		} elseif ( class_exists( '\BWS\DynamicTags\SourceRegistry' ) && ! \BWS\DynamicTags\SourceRegistry::get_source( $root ) ) {
			// UNREGISTERED. The likeliest hand-authored fault (ADR 0004 makes the wire
			// reachable) and the one that was wholly invisible: an unnamed root emits no
			// segment, so a typo'd source previewed exactly like a bare tag.
			//
			// OFFERED is not asked and must not be: a source an integrator stopped
			// offering still resolves, so gating on is_selectable_root() would flag a tag
			// that renders perfectly well.
			$inert['root'] = $root;
		}
	}
	// A ROOT THAT DECLARES AN ARGUMENT AND WAS GIVEN NONE (D8, FW-39) is DECIDABLE FROM THE WIRE
	// ALONE — the argument is either there or it is not — which is exactly this
	// function's own bar for flagging (see the header note on what may and may not be
	// detected here). `term` is normally excluded from this walk via $internal_roots
	// (a bare `term` root is the internal spelling of the ambient read, and a bare tag
	// carries no root token at all to check against), so it is read directly rather
	// than through that list: [I15] at the root layer says a half-configured root must
	// look broken, and an internal-root exemption written for the ambient case must not
	// accidentally also hide the one wire shape that IS a configuration mistake.
	//
	// OWNER-RESOLVES ROOTS ARE EXEMPT: an argless root that ANSWERS one by its own rule
	// (SourceInterface::ROOT_ARGLESS_OWNER_RESOLVES) is not unfinished, it is doing
	// exactly what its declaration says an absent argument means.
	//
	// NOT bws_root_argument_row() (base-shared.php) — TRIED, and reverted: it would add
	// a cross-file dependency this pure preview file does not otherwise have, on a
	// function the OTHER authoring surface owns, for a normalization this narrow inline
	// check already gets right. The two guards below and the naming branch further down
	// read the same declaration independently on purpose — see the header note on why a
	// second falsy/WP_Error-shaped check stays inline rather than centralized here.
	if ( '' === $root_arg && '' !== $root && class_exists( '\BWS\DynamicTags\SourceRegistry' ) ) {
		$arg_source = \BWS\DynamicTags\SourceRegistry::get_source( $root );
		if ( $arg_source ) {
			$arg_decl = $arg_source->get_root_argument();
			$has_arg_control = is_scalar( $arg_decl['label'] ?? null ) && '' !== trim( (string) $arg_decl['label'] )
				&& is_scalar( $arg_decl['control'] ?? null ) && '' !== trim( (string) $arg_decl['control'] );
			$owner_resolves = is_scalar( $arg_decl['argless'] ?? null )
				&& \BWS\DynamicTags\SourceInterface::ROOT_ARGLESS_OWNER_RESOLVES === (string) $arg_decl['argless'];
			if ( $has_arg_control && ! $owner_resolves ) {
				$inert['no_arg'] = $root;
			}
		}
	}

	// Each fanning step's argument, keyed by its position in `$steps`, and whether any of
	// them is MISSING one.
	$ref_args  = array();
	$ref_kinds = array();
	$term_args = array();
	$row_args  = array();
	// `parent` is positional where the three kinds below are grouped: it names the hop OFF
	// whatever precedes it. Counted against the step it follows (-1 = it leads), so its
	// segment lands right after that step's own rather than in a group of its own kind.
	$parents_after = array();
	$last_step     = -1;
	foreach ( $steps as $i => $step ) {
		$slug = (string) ( $step['slug'] ?? '' );
		$arg  = trim( (string) ( $step['arg'] ?? '' ) );
		if ( 'parent' === $slug ) {
			$parents_after[ $last_step ] = ( $parents_after[ $last_step ] ?? 0 ) + 1;
			continue;
		}
		$last_step = $i;

		// An UNKNOWN step slug short-circuits the chain at the engine ([I14]), and the
		// resolution query cannot see it: `kind` reports the chain's TAIL, so
		// `src(bogus,x;refs,y)` answers `post` while nothing resolves. Only the walk sees
		// it, and BWS_FOLD_STEP_TYPES owns what counts as known ("a slug absent from this
		// map at a step position is unknown vocabulary, not a root"). FIRST one named —
		// the chain stops there, so the rest is not yet the author's problem.
		if ( defined( 'BWS_FOLD_STEP_TYPES' ) && ! array_key_exists( $slug, BWS_FOLD_STEP_TYPES ) && ! isset( $inert['step'] ) ) {
			$inert['step'] = $slug;
		}

		if ( 'refs' === $slug ) {
			if ( '' === $arg ) {
				$missing['refs'] = true;
			} else {
				$ref_args[ $i ] = $arg;
				// The kind the step states (`refs(terms),x`), so its segment can say what it lands on.
				if ( ! empty( $step['qualifier'] ) ) {
					$ref_kinds[ $i ] = (string) $step['qualifier'];
				}
			}
		} elseif ( 'terms' === $slug ) {
			if ( '' === $arg ) {
				$missing['terms'] = true;
			} else {
				$term_args[ $i ] = $arg;
			}
		} elseif ( 'rows' === $slug ) {
			if ( '' === $arg ) {
				$missing['rows'] = true;
			} else {
				$row_args[ $i ] = $arg;
			}
		}
	}

	// The AMBIENT entity, named only when the caller asks — a base tag's bare source is
	// exactly what "no from clause" means. It takes the TOKEN that spells it and not merely
	// an absent root: a chain LEADING with a step has no root token either, and naming that
	// would ANCHOR the hop it makes ("Current Ref 'x'"), when the entity a relationship step
	// starts from is not the source the segment describes.
	//
	// THE WORD stays bare `Current` while the Source dropdown's row reads "Current
	// Context" (1.20.0). What decides it is the NEIGHBOURS the string is read against, not
	// which surface it appears on: this segment sits inline in a `from` list beside its
	// siblings ("from Current, Ref 'rel_post'"), where the qualifier buys no clarity and
	// costs width on every slot carrying one; a menu row is read against the other rows of
	// its own dropdown, where "Current" alone read as "the current post". Different
	// neighbours, different word. Reviewed as a deliberate divergence, and pinned by
	// preview-label-test.php's `ambient named` case; do not "fix" it into agreement.
	if ( $named_current && 'current' === $root ) {
		$segments[] = 'Current';
	}

	// A ROOT WITH AN ARGUMENT (D20, FW-39) names the ENTITY, not the root's own label — "Term: News",
	// never "Term" for every tag regardless of which entity was selected. The argument's LABEL
	// is read off the same declaration the picker itself is authored against
	// (`SourceInterface::get_root_argument()`), never a second hand-typed map — a map
	// keyed only on 'term' would silently stop applying the moment a second declaring root
	// (`post`, D13) ships with its own label, and nothing would say so. `term` stays in
	// $internal_roots below for a BARE `src:term`: with no argument, `$root_arg`
	// is '', so this NAMING branch is skipped — but skipped is not silent. The INERT
	// check above (the `no_arg` reason) already flagged that exact shape, per D8: a
	// bare `term` root refuses at render, and the preview says so rather than reading
	// like a healthy bare tag.
	$root_arg_label = '';
	if ( '' !== $root_arg && class_exists( '\BWS\DynamicTags\SourceRegistry' ) ) {
		$arg_source = \BWS\DynamicTags\SourceRegistry::get_source( $root );
		$decl       = $arg_source ? $arg_source->get_root_argument() : array();
		$root_arg_label = is_scalar( $decl['label'] ?? null ) ? trim( (string) $decl['label'] ) : '';
	}
	if ( $name_roots && '' !== $root_arg_label ) {
		$segments[] = bws_preview_root_entity_segment(
			$root,
			$root_arg,
			$root_arg_label,
			$entity_resolvers[ $root ] ?? null
		);
	} elseif ( $name_roots && '' !== $root && class_exists( '\BWS\DynamicTags\SourceRegistry' ) ) {
		// A REGISTERED SOURCE as the chain's root names itself in AUTHOR TERMS (#83) — the
		// label the source registered, never the serialization token, which is the
		// standing rule for user-facing text. This is the whole editor experience for a
		// tag rooted at a source that needs request context: it cannot resolve in the
		// editor, so it previews rather than renders.
		//
		// OFFERED or not is irrelevant: the tag is stored, so the preview describes what
		// it says, and a source an integrator stopped offering still renders. Reading the
		// label off the registry (rather than a copy) is what keeps the preview naming a
		// source the same way the dropdown that authored it did.
		//
		// The keys the ROOT ENUM refuses are refused HERE TOO, and for the same reasons,
		// or the preview would name in author terms exactly what the authoring surface is
		// written to keep out of an author's vocabulary: `post`/`term` are the INTERNAL
		// spellings of the ambient entity, and BOTH are now also DECLARING roots (FW-39) —
		// a bare one never reaches the `if` just below at all, because the `no_arg` inert
		// check above already flagged it and $segments already holds a warning, not a plain
		// label. This branch's exclusion still matters for what it prevents: a bare
		// `post`/`term` naming itself here on top of that warning would repeat the same fact
		// twice in two different tones. The four retired traversal-substitute tokens are
		// excluded for a different reason — they are what the `related_post` migration
		// exists to REMOVE from wire, and naming one here would dress a token on its way out
		// as a configured source.
		$internal = array_merge( $internal_roots, $retired_roots );
		if ( ! in_array( $root, $internal, true ) ) {
			$root_source = \BWS\DynamicTags\SourceRegistry::get_source( $root );
			if ( $root_source ) {
				$segments[] = $root_source->get_source_label();
			}
		}
	}

	// The segment(s) a `parent` step adds after step `$after`, as a list.
	$parent_segments = static function ( int $after ) use ( $parents_after ): array {
		return array_fill( 0, $parents_after[ $after ] ?? 0, 'Parent' );
	};

	// A `parent` that LEADS acts on the entity the chain starts from, so it comes first.
	$segments = array_merge( $segments, $parent_segments( -1 ) );

	// One segment per relationship step, in wire order — a chain may hop more than once.
	foreach ( $ref_args as $at => $ref_arg ) {
		// A step that lands on terms says so (`Ref Terms 'person'`); the qualifier word is the noun.
		$segments[] = 'Ref ' . ( isset( $ref_kinds[ $at ] ) ? ucfirst( $ref_kinds[ $at ] ) . ' ' : '' ) . "'" . $ref_arg . "'";
		$segments   = array_merge( $segments, $parent_segments( $at ) );
	}

	// One segment per repeater step, in the order the steps were stored. It NAMES the step
	// since 1.21.0, because the step is on the offer since 1.21.0 — an author who can pick it
	// in the editor has to be able to read back what they picked. It takes the
	// quoted-argument shape `refs` takes rather than the arrowed shape `terms` takes: a
	// repeater is a field on the entity the chain is already standing on, which is what the
	// arrow's absence says.
	//
	// GROUPED BY KIND, not interleaved — the three loops run refs, then rows, then terms,
	// so a chain that alternates kinds reads its segments regrouped. Inherited from the flat
	// era, where a tag held at most one of each and the question could not arise; `rows`
	// joins the existing shape rather than introducing it. Fixing it means one pass over
	// `$steps` emitting as it goes, which moves `terms`' arrow rule and every pinned mixed
	// chain with it — a change of its own, not a rider on the offer.
	foreach ( $row_args as $at => $row_arg ) {
		$segments[] = "Rows '" . $row_arg . "'";
		$segments   = array_merge( $segments, $parent_segments( $at ) );
	}

	// A site root has no entity to hop from, so it never combines with the steps around it.
	if ( $name_site && 'site' === $root ) {
		$segments[] = 'Site';
	}

	// One segment per term step, same as the relationship steps above — the chain may drop
	// into a taxonomy more than once, and rendering only the first would describe a
	// different source than the wire states.
	foreach ( $term_args as $at => $term_arg ) {
		// '→' arrow only when this hop segment follows another. When it opens the label
		// (current post → term, nothing else said), drop the arrow.
		$prefix     = ! empty( $segments ) ? '→ ' : '';
		$segments[] = $prefix . bws_preview_tax_label( $term_arg ) . ' Term';
		$segments   = array_merge( $segments, $parent_segments( $at ) );
	}

	return $segments;
}
}

/**
 * The author-facing words for an INERT chain, from the namer's report.
 *
 * ONE wording owner for every surface, base and slot alike — the report is a fact about the
 * wire and the sentence is preview vocabulary (docs/editor-tag-previews.md).
 *
 * A RETIRED token gets its own sentence rather than "unknown", and the difference is not
 * pedantry: it is registered, so "unknown" is false, and it is the one condition here with a
 * NAMED REPAIR — the Tag Converter rewrites it. Every other warning can only say what is
 * wrong.
 *
 * The slot form drops the leading capital and the possessive noun, because the letter and the
 * bracket prefix already supply both (`⚠ Join: B unknown source 'currnet'`).
 *
 * A DECLARING root with NO ARGUMENT (D8, FW-39) is worded plainly rather than as "unknown" or
 * "unsupported" — it IS a known, registered, offered root; nothing has been selected for it yet,
 * which is a different fact from every other reason a chain resolves to nothing here.
 *
 * @since 1.17.0
 * @since 1.20.0 The `no_arg` reason (D8, FW-39).
 * @param array $inert Report from bws_preview_source_segments()'s out-param.
 * @param bool  $slot  True for the multislot phrasing (detail alone, no leading capital).
 * @return string Warning text, or '' when the chain is not inert.
 */
if ( ! function_exists( 'bws_preview_inert_warning' ) ) {
function bws_preview_inert_warning( array $inert, bool $slot = false ): string {
	if ( isset( $inert['retired'] ) ) {
		return $slot
			? 'source no longer supported — run the Tag Converter'
			: 'Source \'' . $inert['retired'] . '\' is no longer supported — run the Tag Converter';
	}
	// ROOT before STEP: the factory consumes the root first, so a chain with both fails
	// there, and sending the author to the step would be sending them past the fault.
	if ( isset( $inert['root'] ) ) {
		return ( $slot ? 'unknown source \'' : 'Unknown source \'' ) . $inert['root'] . '\'';
	}
	if ( isset( $inert['step'] ) ) {
		return ( $slot ? 'unknown source step \'' : 'Unknown source step \'' ) . $inert['step'] . '\'';
	}
	if ( isset( $inert['no_arg'] ) ) {
		// D8's editor-side mirror: this root REFUSES with no argument (it does not
		// degrade to the ambient entity), so the preview says so rather than staying
		// silent — the failure an author is least able to see, per [I15].
		return $slot ? 'nothing selected' : ucfirst( $inert['no_arg'] ) . ': nothing selected';
	}
	return '';
}
}

/**
 * Build a multislot preview slot's source-part, from the slot's own CHAIN WIRE.
 *
 * The SLOT door onto bws_preview_source_segments(). Both multislot walks reach the shared
 * namer through it, so the per-container switch it sets (`roots`) is stated once; the segments
 * themselves, and every noun in them, belong to the namer (#102). The site store is NAMED
 * (`Site`) like any other source: it is a source, and a slot that printed nothing for it read
 * as an unconfigured one (#79).
 *
 * It takes DEPTH-0 CHAIN WIRE since #104 — exactly what bws_fold_slot_chain_options() emits
 * into `src` — and reads it the one way every other consumer reads a source
 * (bws_fold_chain_from_options), so a slot with two hops previews two segments where the
 * retired flat triple could only ever describe one.
 *
 * THE AMBIENT ROOT IS RESTORED HERE, and the narrowness is the point. A slot whose source
 * is the ambient entity emits the EMPTY chain, where the flat door was handed the token
 * `current` and named it. Restoring it keeps that text — but never in front of a leading
 * RELATIONSHIP step, because the entity a `refs` hop starts from is not the source the
 * segment describes (the namer says so in its own comment, and the flat door never named it
 * either: `src` was `ref` there, not `current`).
 *
 * ONE shape reads differently since #102, deliberately: `src:site` WITH a `srcTermIn` used
 * to preview `→ <Tax> Term` and now previews only `Site`. Reading through the shared chain
 * means the preview inherits what the ARMS do with that pair — the site read wins and the
 * term step is dropped — so the old text described a hop that has never happened. The pair
 * is hand-edit-only (`srcTermIn` registers `show_if src: not:site`), and a preview that
 * disagrees with what renders is worth less than the segment that does not.
 *
 * @since 1.6.0
 * @since Unreleased Names a site source (`Site`); it previewed nothing before (#79).
 * @since 1.17.0 Names through bws_preview_source_segments() instead of its own copy.
 * @since 1.17.0 #104: takes the slot's depth-0 chain wire; the flat triple is gone.
 * @param string $src_wire  The slot's resolved source as depth-0 chain wire ('' = ambient).
 * @param bool   $named_current When true, returns 'Current' for an ambient source
 *                          (used when source-part appears in a list and needs
 *                          a visible anchor). Default false (returns '').
 * @param array  $inert    Out-param: the namer's inert-chain report for THIS slot, passed
 *                         through rather than asked for separately. A second parse would
 *                         read a DIFFERENT chain than the one being named — this door
 *                         splices a synthetic `current` root for a rootless non-`refs`
 *                         chain, so a leading unknown slug is a root in one reading and a
 *                         step in the other. One parse, one answer.
 * @param string $rootless_root The root a rootless chain is read from. A table column's bare chain
 *                         starts at its row, so it passes `inherit`; everything else is `current`.
 * @since 1.22.0 `$rootless_root`.
 * @return string Source segment (e.g. "Current", "Ref 'rel_post'", "Ref 'rel_post' → Category Term").
 */
if ( ! function_exists( 'bws_try_preview_source_part' ) ) {
function bws_try_preview_source_part( string $src_wire, bool $named_current = false, array &$inert = array(), string $rootless_root = 'current' ): string {
	$chain = function_exists( 'bws_fold_chain_from_options' )
		? bws_fold_chain_from_options( array( 'src' => $src_wire ) )
		: array();

	$head  = reset( $chain );
	$first = is_array( $head ) ? (string) ( $head['slug'] ?? '' ) : '';
	if ( '' === bws_fold_chain_root( $chain ) && 'refs' !== $first ) {
		// Built through the same reading everything else uses rather than hand-assembled
		// here: the step struct's shape belongs to slot-fold.php, the PHP owner of the wire,
		// and one more inline copy of it is how a grammar change comes to miss a site.
		$chain = array_merge(
			function_exists( 'bws_fold_chain_from_options' ) ? bws_fold_chain_from_options( array( 'src' => $rootless_root ) ) : array(),
			$chain
		);
	}

	$missing = array();
	$inert   = array();
	return implode(
		' ',
		bws_preview_source_segments(
			$chain,
			array(
				'named_current' => $named_current,
				'roots'         => false,
			),
			$missing,
			$inert
		)
	);
}
}

/**
 * Whether a template key names a datetime tag: the merged `datetime` or either old one.
 *
 * @since 1.26.0
 */
if ( ! function_exists( 'bws_preview_is_datetime' ) ) {
function bws_preview_is_datetime( string $template ): bool {
	return 'datetime' === $template || str_starts_with( $template, 'datetime_' );
}
}

/**
 * The whole warning label for a merged datetime tag whose reads are inconsistent, or '' when
 * there is none to give (consistent, or an old tag, which has no read grammar to misuse).
 * The base tag's: `try_datetime` reads per slot and builds its own in bws_build_try_preview_label().
 *
 * @since 1.26.0
 * @param string $lead     The label's opening, `⚠ `.
 * @param string $fallback The tag's fallback text, appended when set.
 */
if ( ! function_exists( 'bws_preview_datetime_warning' ) ) {
function bws_preview_datetime_warning( array $options, string $template, string $lead, string $fallback ): string {
	if ( 'datetime' !== $template ) {
		return '';
	}
	bws_datetime_reads( $options, true, $faults );
	$warning = bws_datetime_fault_text( $faults );
	return '' === $warning ? '' : bws_preview_warning_label( $warning, $options, $lead, $fallback );
}
}

/**
 * A warning as the whole preview label: the lead, the warning, the tag's fallback when set,
 * bracketed and link-wrapped like every other label.
 *
 * @since 1.26.0
 * @param string $warning  Warning text without its lead.
 * @param array  $options  Parsed tag options, for the link wrap.
 * @param string $lead     The label's opening: `⚠ ` on a base tag, `⚠ Try: ` on try_datetime.
 * @param string $fallback The tag's fallback text.
 */
if ( ! function_exists( 'bws_preview_warning_label' ) ) {
function bws_preview_warning_label( string $warning, array $options, string $lead, string $fallback ): string {
	$inner = $lead . $warning;
	if ( $fallback ) {
		$inner .= ' (fallback: “' . $fallback . '”)';
	}
	return bws_wrap_preview_label_with_link( '[' . $inner . ']', $options );
}
}

/**
 * Warning clauses as one sentence: joined with `; `, every clause after the first lower-cased.
 * The one joiner the datetime and text warnings share.
 *
 * @since 1.26.0
 * @param string[] $parts Clauses, each written as if it opened the sentence.
 * @return string
 */
if ( ! function_exists( 'bws_preview_join_clauses' ) ) {
function bws_preview_join_clauses( array $parts ): string {
	return implode( '; ', array_map( static fn( $part, $i ) => $i ? lcfirst( $part ) : $part, $parts, array_keys( $parts ) ) );
}
}

/**
 * The sentence for the inconsistencies bws_datetime_reads() forgave, or '' for none.
 *
 * Wording owner for the datetime warnings; the faults themselves, and what counts as one,
 * are that function's. Clauses join through bws_preview_join_clauses().
 *
 * @since 1.26.0
 * @param array $faults The `$faults` out-param of bws_datetime_reads().
 * @return string Warning text without the `⚠` prefix.
 */
if ( ! function_exists( 'bws_datetime_fault_text' ) ) {
function bws_datetime_fault_text( array $faults ): string {
	$plural = static fn( int $n, string $noun ): string => $n . ' ' . $noun . ( 1 === $n ? '' : 's' );
	$parts  = array();
	foreach ( $faults as $fault ) {
		switch ( $fault['kind'] ) {
			case 'extra':
				$parts[] = 'Only a date and a time can be joined with +, so extra parts are ignored';
				break;
			case 'bare':
				$parts[] = 'No field key set for read' . ( count( $fault['reads'] ) > 1 ? 's ' : ' ' ) . implode( ', ', $fault['reads'] );
				break;
			case 'missing':
				$parts[] = $plural( $fault['reads'], 'field read' ) . ' but only ' . $plural( $fault['keys'], 'field key' ) . ' set';
				break;
			case 'surplus':
				$parts[] = $plural( $fault['reads'], 'field read' ) . ' but ' . $plural( $fault['keys'], 'field key' ) . ' set, so extra keys are ignored';
				break;
		}
	}
	return bws_preview_join_clauses( $parts );
}
}

/**
 * The sentence for what a text tag ignored of its `key`, or '' for none.
 *
 * Wording owner for the text read warnings; what counts as a fault is
 * bws_text_first_read_options()'s. Clauses join through bws_preview_join_clauses().
 *
 * @since 1.26.0
 * @param array $faults The `$faults` out-param of bws_text_first_read_options().
 * @return string Warning text without the `⚠` prefix.
 */
if ( ! function_exists( 'bws_text_fault_text' ) ) {
function bws_text_fault_text( array $faults ): string {
	$parts = array();
	foreach ( $faults as $fault ) {
		if ( 'reads' === $fault ) {
			$parts[] = 'Only one field can be read here, so the extra reads are ignored';
		} elseif ( 'operand' === $fault ) {
			$parts[] = 'Fields cannot be joined with + here, so the extra part is ignored';
		}
	}
	return bws_preview_join_clauses( $parts );
}
}

/**
 * Build the datetime portion of a datetime preview label (e.g. "Date like \"Apr 24\"").
 *
 * THE one datetime preview: the base tags' label and the try_ label both build it here.
 * `$range` follows bws_normalize_datetime_options(): true and false are an old tag's fixed
 * family, null is the merged tag, whose mode the reads decide.
 *
 * @since 1.6.0
 * @since 1.26.0 Takes the family as `$range` (null = merged) and serves the base label too.
 * @param array     $options Parsed tag options.
 * @param bool|null $range   The family, as bws_normalize_datetime_options().
 */
if ( ! function_exists( 'bws_preview_datetime_part' ) ) {
function bws_preview_datetime_part( array $options, ?bool $range ): string {
	$normalized = bws_normalize_datetime_options( $options, $range );
	$is_range   = $normalized['is_range'];
	$as         = $options['as'] ?? '';

	switch ( $as ) {
		case 'date':
			$prefix    = $is_range ? 'Date Range' : 'Date';
			$offset    = DAY_IN_SECONDS;
			$wp_format = get_option( 'date_format', 'F j, Y' );
			break;
		case 'time':
			$prefix    = $is_range ? 'Time Range' : 'Time';
			$offset    = HOUR_IN_SECONDS;
			$wp_format = get_option( 'time_format', 'g:i A' );
			break;
		default:
			$prefix    = $is_range ? 'Date-Time Range' : 'Date-Time';
			$offset    = HOUR_IN_SECONDS;
			$wp_format = get_option( 'date_format', 'F j, Y' ) . ' ' . get_option( 'time_format', 'g:i A' );
	}

	$custom_format = $options['format'] ?? $options['custom_format'] ?? '';
	if ( $custom_format ) {
		$wp_format = $custom_format;
	}

	$tz  = wp_timezone();
	$now = new DateTime( 'now', $tz );

	if ( $is_range ) {
		$end = clone $now;
		$end->modify( '+' . $offset . ' seconds' );
		// One parse point (FW-2): the shared normalizer maps rangeSep/showCurrentYear/
		// showMidnight to the canonical keys bws_format_date_range() reads.
		$formatted = bws_format_date_range( $now, $end, $wp_format, $normalized );
	} else {
		$formatted = wp_date( $wp_format, $now->getTimestamp() );
	}

	return $prefix . ' like “' . $formatted . '”';
}
}

/**
 * Build a structured preview label for a tag that returned empty in the editor.
 *
 * Schema: docs/editor-tag-previews.md (authoritative).
 * Called only when $instance->context['bwsEditorPreview'] is set and
 * resolution produced an empty value.
 *
 * @since 1.6.0
 * @param array  $options  Parsed tag options.
 * @param string $template Tag name (e.g. 'text', 'datetime_single').
 * @return string Bracket preview label, or '' when template is excluded.
 */
if ( ! function_exists( 'bws_build_preview_label' ) ) {
function bws_build_preview_label( array $options, string $template ): string {
	// ── The tag's SOURCE, read as a CHAIN ───────────────────────────────────────────
	//
	// ONE read for both wire eras (#83). `src` may hold a bare legacy token (`ref`,
	// `site`, a registry source name) or chain wire (`view;refs,office`), and the preview
	// has to name the same source either way — which a raw token compare structurally
	// cannot do, because a chain's ROOT sits inside the value rather than being the whole
	// of it. bws_fold_chain_from_options() is the single reading every other consumer
	// takes (the factory, the arms, the list-mode reveal), so the preview cannot come to
	// disagree with what actually renders. For every legacy flat option set it yields the
	// same root and the same steps the old token compare found, which is why no shipped
	// preview text moves — pinned in tools/test/preview-label-test.php.
	$chain = function_exists( 'bws_fold_chain_from_options' )
		? bws_fold_chain_from_options( $options )
		: array();

	// Build the context part (space-joined segments) up front, because its MISSING report
	// is what the warning label below is built from — a source that names a relationship
	// but no field renders nothing, so the preview says so rather than describing it.
	//
	// The SOURCE is named through one namer all three previews share (see
	// bws_preview_source_segments) so a vocabulary change lands in one place.
	$src_missing  = array();
	$src_inert    = array();
	$ctx_segments = bws_preview_source_segments(
		$chain,
		array(
			// A caller with a real WordPress to ask (D20); the pure tests supply their own fake.
			'entity_resolvers' => bws_preview_entity_resolvers(),
		),
		$src_missing,
		$src_inert
	);
	$context_part = implode( ' ', $ctx_segments );

	// A text tag reads one field, so the label names the field that renders; what the read
	// ignored is warned about below (bws_text_first_read_options()).
	$text_faults = array();
	if ( 'text' === $template ) {
		$options = bws_text_first_read_options( $options, $text_faults );
	}
	$key = $options['key'] ?? '';
	$use = bws_use_effective( $template, $options );
	// The media ITEM read (bws_base_image_resolve_value() owns it) ignores `use` and `key`, so the
	// image label names neither and warns about no key.
	$media_item = 'image' === $template && function_exists( 'bws_fold_chain_root' ) && in_array( bws_fold_chain_root( $chain ), BWS_FOLD_FIXED_READ_ROOTS, true );
	// Image `as` may carry a folded `,<size>` arg (as+size fold, FW-52) — read the
	// bare return MODE for the exclusion test. Datetime/other `as` has no size fold.
	$as       = ( 'image' === $template && function_exists( 'bws_parse_as_option' ) )
		? bws_parse_as_option( $options )['mode']
		: ( $options['as'] ?? '' );
	$fallback = $options['fallback'] ?? '';
	if ( 'image' === $template ) {
		$fallback = bws_preview_image_fallback( $fallback );
	}

	// Image previews only for the text modes (see bws_image_preview_modes()).
	if ( 'image' === $template && ! isset( bws_image_preview_modes()[ $as ] ) ) {
		return '';
	}

	// An INERT chain SHORT-CIRCUITS the label (#105). It renders empty whatever else is
	// set, so listing the other gaps beside it would send the author to the wrong repair
	// first — and a base tag had NO signal for this at all before now: an unnamed root
	// emits no segment, so `{{text src:currnet|key:x}}` previewed exactly like a bare
	// `{{text key:x}}` and rendered nothing. ADR 0004 makes that wire reachable by hand,
	// which is precisely how an author produces it.
	//
	// Placed BEFORE the missing-list, which it replaces.
	$inert_warning = bws_preview_inert_warning( $src_inert );
	if ( '' !== $inert_warning ) {
		$inner = '⚠ ' . $inert_warning;
		if ( $fallback ) {
			$inner .= ' (fallback: “' . $fallback . '”)';
		}
		return bws_wrap_preview_label_with_link( '[' . $inner . ']', $options );
	}

	// Collect missing required items for warning label.
	$missing = [];
	if ( ! empty( $src_missing['refs'] ) ) {
		$missing[] = 'ref key';
	}
	if ( ! empty( $src_missing['terms'] ) ) {
		$missing[] = 'taxonomy';
	}
	if ( ! empty( $src_missing['rows'] ) ) {
		$missing[] = 'repeater field';
	}
	// The fixed read (FW-141) reads no field; only its own text can be missing. Worded as
	// its own clause (user, 2026-09-29), not a "No … set" list item: it is typed, not picked.
	// $fixed_noun names what was to be typed, per family.
	$fixed_missing = false;
	$fixed_noun    = bws_fixed_noun( $template );
	if ( '' !== $fixed_noun && 'fixed' === $use ) {
		$fixed_missing = '' === (string) ( $options['fixed'] ?? '' );
	} elseif ( 'text' === $template && '' === $key && 'title' !== $use ) {
		$missing[] = 'meta key';
	} elseif ( 'content' === $template && 'key' === $use && '' === $key ) {
		$missing[] = 'meta key';
	} elseif ( 'image' === $template && ! $media_item && 'featured' !== $use && '' === $key ) {
		$missing[] = 'meta key';
	} elseif ( 'email' === $template && '' === $key ) {
		$missing[] = 'field key'; // Email key-required in every source (no analog), unless fixed.
	} elseif ( 'phone' === $template && '' === $key ) {
		$missing[] = 'field key'; // Phone key-required in every source (no analog), unless fixed.
	} elseif ( 'call' === $template && '' === ( $options['fn'] ?? '' ) ) {
		// {{call}} INERT preview (VC-inert) — never executes the function; describes
		// config only. A missing fn is the bucket-A drift case (VC-fail) surfaced as
		// a warning here. The live allowlist-membership warning is client-side (the
		// allowlist is JS-available); this PHP path catches the empty-fn case.
		$missing[] = 'function';
	}

	if ( ! empty( $missing ) || $fixed_missing ) {
		$count = count( $missing );
		if ( 0 === $count ) {
			$warning = 'Fixed ' . $fixed_noun . ' not entered';
		} elseif ( 1 === $count ) {
			$warning = 'No ' . $missing[0] . ' set';
		} elseif ( 2 === $count ) {
			$warning = 'No ' . $missing[0] . ' or ' . $missing[1] . ' set';
		} else {
			$last    = array_pop( $missing );
			$warning = 'No ' . implode( ', ', $missing ) . ', or ' . $last . ' set';
		}
		if ( $count && $fixed_missing ) {
			$warning .= '; fixed ' . $fixed_noun . ' not entered';
		}
		$inner = '⚠ ' . $warning;
		if ( $fallback ) {
			$inner .= ' (fallback: “' . $fallback . '”)';
		}
		return bws_wrap_preview_label_with_link( '[' . $inner . ']', $options );
	}

	// A keyed text read that ignored part of its `key`: the warning replaces the label, like the
	// datetime read warnings below. A title or fixed read has no `key` to guard.
	if ( $text_faults && 'key' === $use ) {
		$inner = '⚠ ' . bws_text_fault_text( $text_faults );
		if ( $fallback ) {
			$inner .= ' (fallback: “' . $fallback . '”)';
		}
		return bws_wrap_preview_label_with_link( '[' . $inner . ']', $options );
	}

	// Datetime templates: live preview using current time. THE merged tag also warns about the
	// inconsistencies its read grammar forgave (bws_datetime_reads()); the old tags have no
	// such grammar to be inconsistent in.
	if ( bws_preview_is_datetime( $template ) ) {
		$warning_label = bws_preview_datetime_warning( $options, $template, '⚠ ', (string) $fallback );
		if ( '' !== $warning_label ) {
			return $warning_label;
		}

		$inner = bws_preview_datetime_part( $options, bws_datetime_family( $template ) );
		if ( $context_part ) {
			$inner .= ' from ' . $context_part;
		}
		if ( $fallback ) {
			$inner .= ' (fallback: “' . $fallback . '”)';
		}
		return bws_wrap_preview_label_with_link( '[' . $inner . ']', $options );
	}

	// Build field part (template-specific).
	// Convention: template label (Content, Image Alt Text, etc.) leads; mode-value
	// or quoted user identifier follows after a colon when both are present.
	// Marker convention: 'X' = literal user-supplied identifier (straight single quotes).
	$field_part = '';
	switch ( $template ) {
		case 'text':
			// Text has no template label by default. Title mode uses bare 'Title'; the
			// fixed read shows the author's text itself, in curly quotes (FW-141).
			if ( 'fixed' === $use ) {
				$field_part = '“' . esc_html( $options['fixed'] ?? '' ) . '”';
			} else {
				$field_part = 'title' === $use ? 'Title' : "'" . $key . "'";
			}
			break;
		case 'content':
			if ( 'excerpt' === $use ) {
				$field_part = 'Content: Excerpt';
			} elseif ( 'key' === $use ) {
				$field_part = "Content: '" . $key . "'";
			} else {
				$field_part = 'Content';
			}
			break;
		case 'image':
			$suffix     = bws_image_preview_modes()[ $as ] ?? '';
			$field_part = $media_item
				? 'Image' . $suffix
				: ( 'featured' === $use
				? 'Image' . $suffix . ': Featured'
				: 'Image' . $suffix . ": '" . $key . "'" );
			break;
		case 'title':
			$field_part = 'Title';
			break;
		case 'email':
		case 'phone':
			$label = 'email' === $template ? 'Email' : 'Phone';
			if ( 'fixed' === $use ) {
				$field_part = $label . ': “' . esc_html( $options['fixed'] ?? '' ) . '”';
			} else {
				$field_part = '' !== $key ? $label . ": '" . $key . "'" : $label;
			}
			break;
		case 'call':
			// INERT config-describing label (VC-inert): the function name, plus the
			// single arg in parentheses when set. Never the function's actual output.
			$fn_name    = $options['fn'] ?? '';
			$arg_val    = $options['arg'] ?? '';
			$field_part = 'Function: ' . $fn_name;
			if ( '' !== $arg_val ) {
				$field_part .= ' (' . $arg_val . ')';
			}
			break;
	}

	// Assemble final label.
	if ( $field_part && $context_part ) {
		$inner = $field_part . ' from ' . $context_part;
	} elseif ( $field_part ) {
		$inner = $field_part;
	} elseif ( $context_part ) {
		$inner = $context_part;
	} else {
		return '';
	}

	if ( $fallback ) {
		$inner .= ' (fallback: “' . $fallback . '”)';
	}
	return bws_wrap_preview_label_with_link( '[' . $inner . ']', $options );
}
}
