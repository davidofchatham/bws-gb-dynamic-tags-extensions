<?php
/**
 * What the slot comparison harnesses share (FW-215): the slot walk, how a state prints, the
 * exclusion count, and the report. Required by a `*-test.php` that has already defined ABSPATH;
 * not a harness itself.
 *
 * @package BWS_Dynamic_Tags
 */

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
}
require __DIR__ . '/../../includes/helpers/serialization-order.php';
require __DIR__ . '/../../includes/helpers/slot-fold.php';
require __DIR__ . '/../../includes/helpers/slot-fold-compile.php';
require __DIR__ . '/../../includes/helpers/registration-helpers.php';
require __DIR__ . '/../../includes/tags/datetime-tags.php';
require __DIR__ . '/../../includes/helpers/traversal-pipeline.php';
// bws_clamp_limit: the bound as render clamps it.
require __DIR__ . '/../../includes/helpers/field-helpers.php';

// ── Families ────────────────────────────────────────────────────────────────
// How each render path seeds its walk is its own: bws_try_run_attempts(), bws_join_callback(),
// and bws_table_columns(). Two parts of that seed are copied here: whether the walk combines,
// and whether it starts off a parent ({{table}}). The seeded READ is a sentinel instead: a
// value only ever compared with itself, so any string no slot writes does.
//
// `conf` is the editor control's config, read by slot-removal-driver.js alone.
// Cardinality takes foldConfig()'s defaults: any
// ceiling at or above SR_WALK_MAX reads every generated slot.
// shortcut: try_ is modeled as one read shape (per-slot `use`); the key-only, chain-only, and
// per-slot-reads shapes are not modeled, nor its skip of a slot with no field key, so a keyless
// slot is compared as though it read. Add a family per shape when one is suspected.
const SR_FAMILIES = array(
	'try'   => array( 'combining' => false, 'parent' => false, 'bound' => true,  'conf' => array( 'container' => 'try', 'combining' => false, 'perSlotUse' => true ) ),
	'join'  => array( 'combining' => true,  'parent' => false, 'bound' => true,  'conf' => array( 'container' => 'join', 'combining' => true ) ),
	'table' => array( 'combining' => true,  'parent' => true,  'bound' => false, 'conf' => array( 'container' => 'table', 'combining' => true, 'tagSource' => true, 'unbounded' => true ) ),
);
const SR_SEED_READ = 'seed-read';
// The most slots a generated tag holds, and so how far the walk reads unless told.
const SR_WALK_MAX = 3;

/**
 * How many items a slot can show, from its clamped bound and its resolved chain: null where
 * the chain does not fan, else the bound capped by the last step's own limit. Why a bound over
 * one entity is inert, and why the last step's limit bounds the items: bws_fold_slot_limit()'s
 * docblock.
 */
function sr_shown( array $chain, int $bound ): ?int {
	if ( ! bws_fold_chain_fanning_steps( $chain ) ) {
		return null;
	}
	$last = end( $chain );
	$cap  = ( is_array( $last ) && in_array( (string) ( $last['slug'] ?? '' ), BWS_FOLD_FANNING_SLUGS, true ) )
		? bws_clamp_limit( $last['limit'] ?? null, 0 )
		: 0;
	if ( 0 === $cap ) {
		return $bound;
	}
	return 0 === $bound ? $cap : min( $cap, $bound );
}

/** One slot's resolution: 'absent', [ 'skip', reason ], or [ src, use, key, fixed, shown ]. */
function sr_walk( string $family, array $state, int $max = SR_WALK_MAX ): array {
	$f     = SR_FAMILIES[ $family ];
	$carry = bws_fold_empty_carry( SR_SEED_READ, $f['parent'] );
	$out   = array();
	// try_'s fallback to its old tag-level `limit`, copied from bws_try_run_attempts().
	$tag_limit = $f['combining'] ? null : ( $state['limit'] ?? null );
	for ( $n = 1; $n <= $max; $n++ ) {
		if ( 'table' === $family && '' === trim( (string) ( $state[ bws_slot_ordinal( $n ) ] ?? '' ) ) ) {
			$out[ $n ] = 'absent';
			continue;
		}
		$slot = bws_fold_slot_struct( $n, $state, $family );
		if ( null === $slot ) {
			$out[ $n ] = 'absent';
			continue;
		}
		$opts  = bws_fold_slot_chain_options( $slot, $carry, $f['combining'] );
		$skip  = $opts['skip'];
		if ( '' !== $skip ) {
			// An unconfigured slot shows nothing and the preview says nothing, as for no slot.
			$out[ $n ] = 'read' === $skip ? 'absent' : array( 'skip', $skip );
			continue;
		}
		// bws_resolve_base_source() reads a `current` root as no source, so off a parent-less
		// walk the two name the same thing. A parent walk ({{table}}) keeps the difference.
		$src = ( ! $f['parent'] && 'current' === $opts['src'] ) ? '' : $opts['src'];
		$out[ $n ] = array(
			// The last step's limit is compared as part of the count shown, where there is one:
			// removal may lower it to the number the slot already showed.
			$f['bound'] ? preg_replace( '/,limit\(\d+\)$/', '', $src ) : $src,
			$opts['use'],
			$opts['key'],
			$opts['fixed'],
			$f['bound'] ? sr_shown( $carry['chain'], bws_clamp_limit( $opts['limit'] ?? $tag_limit, $opts['limit_default'] ) ) : null,
		);
	}
	return $out;
}

/** The read part of a resolution, or null when the slot did not resolve. */
function sr_read( $resolved ): ?array {
	return ( is_array( $resolved ) && 'skip' !== $resolved[0] ) ? array_slice( $resolved, 1, 3 ) : null;
}

/** Render a state as `A:wire | B:wire`. */
function sr_show( array $state ): string {
	$rows = array();
	for ( $n = 1; $n <= SR_WALK_MAX; $n++ ) {
		$k = bws_slot_ordinal( $n );
		if ( isset( $state[ $k ] ) && '' !== $state[ $k ] ) {
			$rows[] = $k . ':' . $state[ $k ];
		}
	}
	return $rows ? implode( ' | ', $rows ) : '(none)';
}

/** The name of the first predicate that excludes this case, counted in $skipped; null when none does. */
function sr_excluded( array $exclusions, array &$skipped, ...$case ): ?string {
	foreach ( $exclusions as $name => $applies ) {
		if ( $applies( ...$case ) ) {
			$skipped[ $name ]++;
			return $name;
		}
	}
	return null;
}

/**
 * Print the skip counts, the tally, then PASS or the first 10 failures, and exit.
 * A failure is [ case line, state-after line, list of [ slot, was, now ] ]. $total is how many
 * cases failed, where the caller kept only the ones to print.
 *
 * $failing counts, per predicate, the skipped cases that would have failed; null when the caller
 * asks a predicate only about a case that already failed, so every skip counts. A predicate that
 * skips nothing that fails FAILS the run: its bug is fixed or its limit is gone, so it goes.
 */
function sr_report( array $skipped, string $noun, string $tally, array $failures, string $pass, string $fail, ?int $total = null, ?array $failing = null ): void {
	$failing = $failing ?? $skipped;
	$stale   = array();
	foreach ( $skipped as $name => $count ) {
		$would = $failing[ $name ] ?? 0;
		echo "SKIP  {$count} {$noun}: {$name}" . ( $would !== $count ? " ({$would} would fail)" : '' ) . "\n";
		if ( ! $would ) {
			$stale[] = $name;
		}
	}
	echo "      {$tally}\n";

	foreach ( $stale as $name ) {
		echo "FAIL  skips nothing that fails, so remove it: {$name}\n";
	}
	if ( $stale ) {
		exit( 1 );
	}

	if ( ! $failures ) {
		echo "PASS  {$pass}\n";
		exit( 0 );
	}

	echo 'FAIL  ' . ( $total ?? count( $failures ) ) . " {$fail}\n";
	foreach ( array_slice( $failures, 0, 10 ) as list( $case, $after, $changed ) ) {
		echo "\n  {$case}\n";
		echo "    after: {$after}\n";
		foreach ( $changed as list( $slot, $was, $now ) ) {
			echo "    slot {$slot}: " . json_encode( $was ) . ' -> ' . json_encode( $now ) . "\n";
		}
	}
	exit( 1 );
}
