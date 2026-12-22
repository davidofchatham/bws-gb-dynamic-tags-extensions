<?php
/**
 * PHP side of the grammar-twin check: run tools/test/slot-fold-corpus.json through
 * includes/helpers/slot-fold.php and print a CANONICAL JSON result document.
 *
 * Paired with tools/test/slot-fold-twin-driver.js, which does the same through
 * assets/js/slot-fold-grammar.js. tools/test/slot-fold-twin-test.php runs both and
 * diffs the documents; a difference is a twin divergence, i.e. author-facing wire
 * that the editor writes and the renderer reads differently.
 *
 * "Canonical" matters: PHP maps and JS objects do not agree on key order or on how
 * an empty map encodes (`[]` vs `{}`), so every struct is flattened to ORDERED
 * ARRAYS with map keys sorted. Nothing about the comparison may depend on a
 * language's own serialization choices.
 *
 * Not a harness — prints, never asserts. Run directly only when debugging a diff:
 *   php tools/test/slot-fold-twin-driver.php
 *
 * @package BWS_Dynamic_Tags
 */

error_reporting( E_ALL & ~E_DEPRECATED );

define( 'ABSPATH', __DIR__ );

// One WP call in the compiled path (sanitize_key on a taxonomy slug). LOWERCASE
// FIRST, then strip — WP's order; the inverse deletes every capital.
if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
}
require __DIR__ . '/../../includes/helpers/serialization-order.php';
require __DIR__ . '/../../includes/helpers/slot-fold.php';
require __DIR__ . '/../../includes/helpers/slot-fold-compile.php';
// bws_datetime_reads, which the slot parser asks under a case's `reads` flag.
require __DIR__ . '/../../includes/helpers/registration-helpers.php';
require __DIR__ . '/../../includes/tags/datetime-tags.php';
// The resolution reads the engine's input-kind list for a kind-preserving step (FW-169).
require __DIR__ . '/../../includes/helpers/traversal-pipeline.php';

/** Flatten a chain step list to ordered arrays. */
function twin_canon_chain( $steps ) {
	if ( isset( $steps['error'] ) ) {
		return array( 'error', $steps['error'] );
	}
	$out = array();
	foreach ( $steps as $step ) {
		$out[] = array(
			$step['slug'],
			$step['arg'] ?? null,
			$step['limit'] ?? null,
			array_values( $step['extra'] ?? array() ),
			$step['qualifier'] ?? null,
		);
	}
	return $out;
}

/** Flatten a slot struct: fixed field order, map keys sorted, no assoc arrays. */
function twin_canon_slot( $slot ) {
	if ( null === $slot ) {
		return null;
	}
	if ( isset( $slot['error'] ) ) {
		return array( 'error', $slot['error'] );
	}
	$read = $slot['read'] ?? null;
	if ( null !== $read && 'datetime' === $read['kind'] ) {
		$read = array( 'datetime', $read['key'], $read['use'], array_map( 'array_values', $read['reads'] ) );
	} elseif ( null !== $read ) {
		$read = array( $read['kind'], $read['slug'] ?? ( $read['field'] ?? ( $read['text'] ?? '' ) ) );
	}
	$opts = $slot['opts'] ?? array();
	ksort( $opts );
	$opt_pairs = array();
	foreach ( $opts as $name => $val ) {
		$opt_pairs[] = array( $name, true === $val ? true : (string) $val );
	}
	return array(
		'header' => $slot['header'] ?? null,
		'type'  => $slot['type'] ?? null,
		'chain' => twin_canon_chain( $slot['chain'] ?? array() ),
		'read'  => $read,
		'opts'  => $opt_pairs,
		'extra' => array_values( $slot['extra'] ?? array() ),
	);
}

$corpus = json_decode( file_get_contents( __DIR__ . '/slot-fold-corpus.json' ), true );

$doc = array(
	'grammar' => array(
		'optSep'       => BWS_FOLD_OPT_SEP,
		'optClass'     => BWS_FOLD_OPT_CLASS,
		'stepSep'       => BWS_FOLD_STEP_SEP,
		'stepClass'     => BWS_FOLD_STEP_CLASS,
		'partSep'      => BWS_FOLD_PART_SEP,
		'partClass'    => BWS_FOLD_PART_CLASS,
		'brPairs'      => array_map( null, array_keys( BWS_FOLD_BR_PAIRS ), array_values( BWS_FOLD_BR_PAIRS ) ),
		'reserved'     => BWS_FOLD_RESERVED,
		'types'        => BWS_FOLD_TYPES,
		'flags'        => BWS_FOLD_FLAGS,
		'freeform'     => BWS_FOLD_FREEFORM,
		'fanningSlugs' => BWS_FOLD_FANNING_SLUGS,
		'stepSlugs'    => array_keys( BWS_FOLD_STEP_TYPES ),
		'stepQualifiers' => array_map( 'array_keys', BWS_FOLD_STEP_QUALIFIERS ),		'brackets'     => array( bws_fold_bracket_pair( 1 ), bws_fold_bracket_pair( 2 ), bws_fold_bracket_pair( 3 ) ),
	),
	'slots'   => array(),
	'chains'  => array(),
	'emits'   => array(),
	'legacy'  => array(),
);

foreach ( $corpus['slots'] as $case ) {
	$parsed = bws_fold_parse_slot( $case['wire'], $case['container'], ! empty( $case['reads'] ) );
	// The slot's limit in both eras, before any slot fed and behind one that carries `4`.
	$limits = null;
	if ( ! isset( $parsed['error'] ) ) {
		$limits = array();
		foreach ( array( 'chain', 'flat' ) as $era ) {
			foreach ( array( null, '4' ) as $carry ) {
				$limits[] = array_values( bws_fold_slot_limit( array( 'era' => $era ) + $parsed, $carry, 'try' !== $case['container'] ) );
			}
		}
	}
	$doc['slots'][] = array(
		'parse'  => twin_canon_slot( $parsed ),
		'emit'   => isset( $parsed['error'] ) ? null : bws_fold_emit_slot( $parsed ),
		'limits' => $limits,
	);
}

foreach ( $corpus['chains'] as $case ) {
	$parsed = bws_fold_parse_chain( $case['chain'] );
	$doc['chains'][] = array(
		'parse' => twin_canon_chain( $parsed ),
		'emit'  => isset( $parsed['error'] ) ? null : bws_fold_emit_chain( $parsed, (int) $case['enclosingLevel'] ),
	);
}

// Emit-from-STRUCT: the only path that can hold a NUMERIC value (parse normalizes
// everything to strings), which is where a truthiness guard on `limit` drops a
// pinned 0 = unlimited.
foreach ( $corpus['emitStructs'] as $case ) {
	$wire           = bws_fold_emit_slot( $case['slot'], (int) $case['level'] );
	$doc['emits'][] = array(
		'emit'    => $wire,
		'reparse' => twin_canon_slot( bws_fold_parse_slot( $wire, 'table' ) ),
	);
}

foreach ( $corpus['legacy'] as $case ) {
	$rec = bws_fold_from_flat(
		(int) $case['n'],
		$case['options'],
		(bool) $case['combining'],
		(bool) $case['perSlotUse']
	);
	$doc['legacy'][] = array(
		'slot' => null === $rec ? null : twin_canon_slot( $rec['slot'] ),
		'emit' => null === $rec ? null : bws_fold_emit_slot( $rec['slot'] ),
	);
}

// Depth-0 OPTION SETS. The JS half reads the same rules off the grammar, because the
// base-tag chain control has to write wire the renderer reads identically -- and the
// legacy flat triple plus the site-root guard are only visible from an option MAP.
foreach ( $corpus['srcOptions'] as $case ) {
	$chain = bws_fold_chain_from_options( $case['options'] );
	$res   = bws_fold_chain_resolution( $chain );
	$doc['srcOptions'][] = array(
		'isWire' => bws_fold_chain_is_wire( trim( (string) ( $case['options']['src'] ?? $case['options']['source'] ?? '' ) ) ),
		'chain'  => twin_canon_chain( $chain ),
		'root'   => $res['root'],
		'rootArg' => bws_fold_chain_root_arg( $chain ),
		'fans'   => $res['fans'],
		'kind'   => $res['kind'],
	);
}

// The step vocabulary, from the same constants bws_fold_wire_vocabulary() ships to the
// editor. The twin test hands it to the JS driver, which has no other copy.
$doc['vocab'] = array(
	'steps'   => array(),
	'settles' => BWS_FOLD_KIND_SETTLES_AT_RENDER,
	'roots'   => BWS_FOLD_PARSE_TIME_ROOT_KINDS,
);
foreach ( array_keys( BWS_FOLD_STEP_TYPES ) as $slug ) {
	$doc['vocab']['steps'][ $slug ] = array(
		'accepts'  => BWS_TRAVERSAL_STEP_INPUT_KINDS[ $slug ] ?? array(),
		'produces' => BWS_FOLD_STEP_KINDS[ $slug ] ?? '',
	);
	if ( isset( BWS_FOLD_STEP_QUALIFIERS[ $slug ] ) ) {
		$doc['vocab']['steps'][ $slug ]['qualifiers'] = BWS_FOLD_STEP_QUALIFIERS[ $slug ];
	}
}

// Chain JOIN: what the editor writes when it materializes a `same` that steps on.
foreach ( $corpus['joins'] as $case ) {
	$carried = '' === $case['carried'] ? array() : bws_fold_parse_chain( $case['carried'] );
	$own     = '' === $case['own'] ? array() : bws_fold_parse_chain( $case['own'] );
	$doc['joins'][] = array(
		'kind' => bws_fold_chain_resolution( $carried )['kind'],
		'join' => twin_canon_chain( bws_fold_chain_join( $carried, $own ) ),
	);
}

echo wp_json_encode_compat( $doc ), "\n";

/** json_encode with stable, readable output (no WP available here). */
function wp_json_encode_compat( $data ) {
	return json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
}
