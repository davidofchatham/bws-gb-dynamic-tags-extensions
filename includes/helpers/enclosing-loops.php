<?php
/**
 * Enclosing loops: the GB Pro repeater loops currently rendering around this point.
 *
 * A tag inside a repeater loop's item cannot tell from the item where its row lives: which
 * repeater, which post or options page, which stored row. The loop's own settings say, so
 * this records them, with the repeater's field definition, on
 * `generateblocks_looper_render_loop_items` before the items render and drops them after
 * (the two registrations in hooks.php). The list behaves as a stack: loops nest, and the
 * innermost is always the last entry.
 *
 * ONLY THE TWO REPEATER TYPES ARE RECORDED (`post_meta`, `option`). A core `WP_Query` loop
 * renders its items BEFORE the filter runs (GenerateBlocks core, `class-looper.php`), so no
 * bracket on the filter can enclose every loop type, and this list makes no claim about
 * them. bws_loop_row_fields() owns when an entry describes a row.
 *
 * DEPENDS ON THE ITEMS RENDERING BETWEEN THOSE TWO CALLBACKS. If that stops holding, the
 * row is served from its values alone (its fields' definitions are then unknown):
 * degraded, never a wrong row.
 *
 * Per request, in memory, no WordPress state written.
 *
 * @package BWS_Dynamic_Tags
 * @since 1.26.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The GB Pro query types whose loop items are repeater rows.
 *
 * @since 1.26.0
 */
const BWS_ENCLOSING_LOOP_REPEATER_TYPES = array( 'post_meta', 'option' );

/**
 * The enclosing-loops list itself, innermost last. Pass an array to replace it (a harness
 * resets it this way); null reads it.
 *
 * @since 1.26.0
 * @param array[]|null $replace New list, or null to read.
 * @return array[] The list after the call.
 */
if ( ! function_exists( 'bws_enclosing_loops' ) ) {
function bws_enclosing_loops( ?array $replace = null ): array {
	static $loops = array();
	if ( null !== $replace ) {
		$loops = array_values( $replace );
	}
	return $loops;
}
}

/**
 * Build one loop's entry from the Query's settings (PURE).
 *
 * Parent from `meta_key_id`: empty, `0`, null or `current` means the current post at the
 * moment the loop starts, anything else its absolute integer. An `option` loop's parent is the site (ACF's `'option'`).
 *
 * @since 1.26.0
 * @param mixed $query_type      The loop's query type.
 * @param array $args            The Query's `query` attribute (`queryData['args']`).
 * @param int   $current_post_id get_the_ID() at the moment the loop starts.
 * @return array|null { type, repeater, parent_kind, parent_id, offset }, or null when the
 *                    type is not one of Pro's repeater types.
 */
if ( ! function_exists( 'bws_enclosing_loop_entry' ) ) {
function bws_enclosing_loop_entry( $query_type, array $args, int $current_post_id ): ?array {
	if ( ! is_string( $query_type ) || ! in_array( $query_type, BWS_ENCLOSING_LOOP_REPEATER_TYPES, true ) ) {
		return null;
	}

	if ( 'option' === $query_type ) {
		$parent_kind = 'site';
		$parent_id   = 0;
	} else {
		$target      = $args['meta_key_id'] ?? '';
		$is_current  = null === $target || '' === $target || 'current' === $target || 0 === absint( $target );
		$parent_kind = 'post';
		$parent_id   = $is_current ? max( 0, $current_post_id ) : absint( $target );
	}

	return array(
		'type'        => $query_type,
		'repeater'    => is_scalar( $args['meta_key'] ?? null ) ? (string) $args['meta_key'] : '',
		'parent_kind' => $parent_kind,
		'parent_id'   => $parent_id,
		'offset'      => absint( $args['offset'] ?? 0 ),
	);
}
}

/**
 * `generateblocks_looper_render_loop_items` at priority 9: record a repeater loop before
 * its items render, and look the repeater's field definition up on the loop's parent,
 * once for all its rows (`definition` on the entry, or null). Returns the output untouched.
 *
 * @since 1.26.0
 * @param string $output     The looper output so far.
 * @param mixed  $query_type The loop's query type.
 * @param mixed  $query_data The loop's data (unused).
 * @param mixed  $block      The Looper block (its context carries the Query's settings).
 * @return string The output, unchanged.
 */
if ( ! function_exists( 'bws_enclosing_loop_enter' ) ) {
function bws_enclosing_loop_enter( $output, $query_type = null, $query_data = null, $block = null ) {
	$args  = is_object( $block ) && isset( $block->context['generateblocks/queryData']['args'] ) && is_array( $block->context['generateblocks/queryData']['args'] )
		? $block->context['generateblocks/queryData']['args']
		: array();
	$entry = bws_enclosing_loop_entry( $query_type, $args, function_exists( 'get_the_ID' ) ? (int) get_the_ID() : 0 );
	if ( null !== $entry ) {
		$entry['definition'] = function_exists( 'bws_acf_source_field_object' )
			? bws_acf_source_field_object( array( 'kind' => $entry['parent_kind'], 'id' => $entry['parent_id'] ), $entry['repeater'] )
			: null;

		$loops   = bws_enclosing_loops();
		$loops[] = $entry;
		bws_enclosing_loops( $loops );
	}
	return $output;
}
}

/**
 * `generateblocks_looper_render_loop_items` at priority 11: drop the entry priority 9
 * recorded. It pops only for a type that was recorded, so a loop that recorded nothing
 * removes nothing. Returns the output untouched.
 *
 * @since 1.26.0
 * @param string $output     The looper output.
 * @param mixed  $query_type The loop's query type.
 * @return string The output, unchanged.
 */
if ( ! function_exists( 'bws_enclosing_loop_leave' ) ) {
function bws_enclosing_loop_leave( $output, $query_type = null ) {
	if ( is_string( $query_type ) && in_array( $query_type, BWS_ENCLOSING_LOOP_REPEATER_TYPES, true ) ) {
		$loops = bws_enclosing_loops();
		array_pop( $loops );
		bws_enclosing_loops( $loops );
	}
	return $output;
}
}

/**
 * The innermost enclosing repeater loop, or null when none is rendering.
 *
 * @since 1.26.0
 * @return array|null An entry (bws_enclosing_loop_entry()'s shape plus `definition`), or null.
 */
if ( ! function_exists( 'bws_innermost_enclosing_loop' ) ) {
function bws_innermost_enclosing_loop(): ?array {
	$loops = bws_enclosing_loops();
	$last  = end( $loops );
	return is_array( $last ) ? $last : null;
}
}

/**
 * What a query loop's repeater row is told by its enclosing loop (where it lives, and its
 * sub-field definitions), or null when that cannot be known (PURE).
 *
 * THE GUARD. An entry describes the row only when all of these hold, and otherwise the
 * answer is null and the row is served from its values alone:
 *
 *  - the entry's type EQUALS the block's own `generateblocks/queryType`. A different
 *    type means the entry is not this row's loop: a row of another plugin's loop nested
 *    inside a repeater, or an entry left behind by a render that threw before priority 11;
 *  - the type is one of the recorded repeater types;
 *  - the repeater name is non-empty and has no `.` (a dot path names a nested repeater by
 *    a fixed row, which the definition lookup cannot walk);
 *  - `loopIndex` is a positive integer.
 *
 * `index` is the row's position in the STORED repeater: the 1-based `loopIndex` less one,
 * plus the query's `offset`.
 *
 * @since 1.26.0
 * @since Unreleased The `fields` key (FW-204).
 * @param array|null $entry      bws_innermost_enclosing_loop().
 * @param mixed      $query_type The block's `generateblocks/queryType`.
 * @param mixed      $loop_index The block's `generateblocks/loopIndex`.
 * @param array      $row        The row, which picks its own definitions out of the
 *                               repeater's (bws_pipeline_row_fields()).
 * @return array|null { parent_kind, parent_id, repeater, index[, fields] } (the keys a
 *                    chain row carries, bws_pipeline_rows_to_sources()), or null.
 */
if ( ! function_exists( 'bws_loop_row_fields' ) ) {
function bws_loop_row_fields( ?array $entry, $query_type, $loop_index, array $row ): ?array {
	if ( null === $entry || ! is_string( $query_type ) || ( $entry['type'] ?? null ) !== $query_type ) {
		return null;
	}
	if ( ! in_array( $query_type, BWS_ENCLOSING_LOOP_REPEATER_TYPES, true ) ) {
		return null;
	}
	$repeater = (string) ( $entry['repeater'] ?? '' );
	if ( '' === $repeater || false !== strpos( $repeater, '.' ) ) {
		return null;
	}
	if ( ! is_numeric( $loop_index ) || (int) $loop_index < 1 ) {
		return null;
	}
	$keys   = array(
		'parent_kind' => (string) $entry['parent_kind'],
		'parent_id'   => (int) $entry['parent_id'],
		'repeater'    => $repeater,
		'index'       => (int) $loop_index - 1 + (int) ( $entry['offset'] ?? 0 ),
	);
	$fields = bws_pipeline_row_fields( $entry['definition'] ?? null, $row );
	if ( $fields ) {
		$keys['fields'] = $fields;
	}
	return $keys;
}
}
