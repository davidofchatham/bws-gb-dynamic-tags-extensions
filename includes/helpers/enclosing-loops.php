<?php
/**
 * Enclosing loops: the loops currently rendering around this point that a tag cannot
 * identify from its block context alone. GB Pro repeater loops, described next, and
 * core's Terms Query and Query Loop row templates (the last section of this file).
 *
 * A tag inside a repeater loop's item cannot tell from the item where its row lives: which
 * repeater, which post or options page. The loop's own settings say, so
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
 * @return array|null { type, repeater, parent }, `parent` a resolved source, or null when
 *                    the type is not one of Pro's repeater types.
 */
if ( ! function_exists( 'bws_enclosing_loop_entry' ) ) {
function bws_enclosing_loop_entry( $query_type, array $args, int $current_post_id ): ?array {
	if ( ! is_string( $query_type ) || ! in_array( $query_type, BWS_ENCLOSING_LOOP_REPEATER_TYPES, true ) ) {
		return null;
	}

	if ( 'option' === $query_type ) {
		$parent = array( 'kind' => 'site', 'id' => 0 );
	} else {
		$target     = $args['meta_key_id'] ?? '';
		$is_current = null === $target || '' === $target || 'current' === $target || 0 === absint( $target );
		$parent     = array( 'kind' => 'post', 'id' => $is_current ? max( 0, $current_post_id ) : absint( $target ) );
	}

	return array(
		'type'     => $query_type,
		'repeater' => is_scalar( $args['meta_key'] ?? null ) ? (string) $args['meta_key'] : '',
		'parent'   => $parent,
	);
}
}

/**
 * `generateblocks_looper_render_loop_items` at priority 9: record a repeater loop before
 * its items render, and look the repeater's field definition up on the loop's parent,
 * once for all its rows (`definition` on the entry, or null). A dot-path name looks its
 * first segment up and walks the rest through the definitions
 * (bws_pipeline_walk_definition()). Returns the output untouched.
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
		$entry['definition'] = null;
		if ( function_exists( 'bws_acf_source_field_object' ) ) {
			$segments = array_map( 'trim', explode( '.', $entry['repeater'] ) );
			$first    = bws_acf_source_field_object( $entry['parent'], array_shift( $segments ) );

			$entry['definition'] = $segments ? bws_pipeline_walk_definition( $first, $segments ) : $first;
		}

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
 * The sub-field definitions a query loop's repeater row gets from its enclosing loop, or
 * null when they cannot be known (PURE).
 *
 * THE GUARD. An entry describes the row only when all of these hold, and otherwise the
 * answer is null and the row is served from its values alone:
 *
 *  - the entry's type EQUALS the block's own `generateblocks/queryType`. A different
 *    type means the entry is not this row's loop: a row of another plugin's loop nested
 *    inside a repeater, or an entry left behind by a render that threw before priority 11;
 *  - the type is one of the recorded repeater types;
 *  - the repeater name is non-empty. A dot path was walked through the definitions when the
 *    entry was recorded (bws_pipeline_walk_definition()), and its `definition` is null
 *    unless the walk can prove the path names the repeater (an index past the last row is
 *    the one case it cannot rule out).
 *
 * @since 1.26.0
 * @since 1.27.0 Answers the row's `fields`.
 * @since 1.28.0 A dot-path repeater name answers when it can be walked.
 * @param array|null $entry      bws_innermost_enclosing_loop().
 * @param mixed      $query_type The block's `generateblocks/queryType`.
 * @param array      $row        The row, which picks its own definitions out of the
 *                               repeater's (bws_pipeline_row_fields()).
 * @return array|null Definitions by sub-field name, or null.
 */
if ( ! function_exists( 'bws_loop_row_fields' ) ) {
function bws_loop_row_fields( ?array $entry, $query_type, array $row ): ?array {
	if ( null === $entry || ! is_string( $query_type ) || ( $entry['type'] ?? null ) !== $query_type ) {
		return null;
	}
	if ( ! in_array( $query_type, BWS_ENCLOSING_LOOP_REPEATER_TYPES, true ) ) {
		return null;
	}
	$repeater = (string) ( $entry['repeater'] ?? '' );
	if ( '' === $repeater ) {
		return null;
	}
	$fields = bws_pipeline_row_fields( $entry['definition'] ?? null, $row );
	return $fields ? $fields : null;
}
}

/**
 * Core's row templates, and the kind of entity each one's rows are.
 *
 * Each passes its row to the blocks inside as bare block context (`termId`/`taxonomy`,
 * or `postId`), and a row nested in another template's row holds both, so only which
 * template is rendering says which one is the row.
 *
 * @since Unreleased
 */
const BWS_CORE_LOOP_TEMPLATES = array(
	'core/term-template' => 'term',
	'core/post-template' => 'post',
);

/**
 * The core row templates rendering now, innermost last. Same access shape as
 * bws_enclosing_loops().
 *
 * @since Unreleased
 * @param array[]|null $replace New list, or null to read.
 * @return array[] Entries { kind, post_at_start }, the latter get_the_ID() when it started.
 */
if ( ! function_exists( 'bws_core_loops' ) ) {
function bws_core_loops( ?array $replace = null ): array {
	static $loops = array();
	if ( null !== $replace ) {
		$loops = array_values( $replace );
	}
	return $loops;
}
}

/**
 * `register_block_type_args`: wrap a core row template's render callback so the template
 * is on the record for exactly as long as its rows render, a throw included.
 *
 * @since Unreleased
 * @param array  $args Block type arguments.
 * @param string $name Block name.
 * @return array
 */
if ( ! function_exists( 'bws_core_loop_template_args' ) ) {
function bws_core_loop_template_args( $args, $name = '' ) {
	$kind     = is_string( $name ) ? ( BWS_CORE_LOOP_TEMPLATES[ $name ] ?? null ) : null;
	$callback = $args['render_callback'] ?? null;
	if ( null === $kind || ! is_callable( $callback ) ) {
		return $args;
	}
	$args['render_callback'] = static function ( ...$params ) use ( $callback, $kind ) {
		$before = bws_core_loops();
		bws_core_loops( array_merge( $before, array( array( 'kind' => $kind, 'post_at_start' => (int) get_the_ID() ) ) ) );
		try {
			return $callback( ...$params );
		} finally {
			bws_core_loops( $before );
		}
	};
	return $args;
}
}

/**
 * The row entity of the innermost core template, read off a block's context, or null
 * when no core template is rendering.
 *
 * A row entity the database does not confirm is `unknown`, so the caller refuses
 * ([I15]). Inside a term row, a context post that is not the one current when the
 * template started was set up by another loop inside the row (another plugin's product
 * loop, say), so that post is the row.
 *
 * shortcut: such a loop's row for the very post that was current at the start reads the
 * term, because the context cannot tell it from the outer post. Recording that plugin's
 * template too would close it.
 *
 * @since Unreleased
 * @param array $context Block context.
 * @return array{kind:string,id:int}|null kind is 'term'|'post'|'unknown'.
 */
if ( ! function_exists( 'bws_core_loop_row' ) ) {
function bws_core_loop_row( array $context ): ?array {
	$loops = bws_core_loops();
	$loop  = end( $loops );
	if ( ! $loop ) {
		return null;
	}

	$post_id = (int) ( $context['postId'] ?? 0 );
	$kind    = $loop['kind'];
	if ( 'term' === $kind && $post_id && $post_id !== $loop['post_at_start'] ) {
		$kind = 'post';
	}

	if ( 'term' === $kind ) {
		$id = bws_loop_item_term_id(
			(object) array(
				'term_id'  => $context['termId'] ?? null,
				'taxonomy' => $context['taxonomy'] ?? null,
			)
		);
	} else {
		$id = $post_id && get_post( $post_id ) ? $post_id : 0;
	}

	return array( 'kind' => $id ? $kind : 'unknown', 'id' => $id );
}
}
