<?php
/**
 * Removing a slot changes nothing else (FW-215).
 *
 * Generates folded-slot tags exhaustively over a small grammar, removes every slot of each
 * through the editor's shipped removeSlotFrom() (tools/test/slot-removal-driver.js), and
 * resolves each surviving slot before and after through the PHP slot walk every render path
 * shares: bws_fold_slot_struct(), then bws_fold_slot_chain_options() against one carry.
 *
 * WHAT MUST NOT MOVE, per surviving slot, matched by its ORIGINAL ordinal (old slot K+1 is new
 * slot K once slot N is gone): whether it resolves, and if so its source (`src` chain wire),
 * its read (`use`/`key`/`fixed`), and how many items it can show (sr_shown()). {{table}} leaves
 * the count out: a column takes no slot limit (bws_fold_slot_limit_default()'s docblock).
 *
 * The hand-picked removal rows in slot-fold-repeater-test.js compare the wire the control
 * emits; this compares what the wire RESOLVES to, which is what an author sees.
 *
 * Run:  php tools/test/slot-removal-test.php
 * Exit 0 = pass, 1 = fail. A missing `node` FAILS rather than skips, as in the other twins.
 *
 * @package BWS_Dynamic_Tags
 */

error_reporting( E_ALL & ~E_DEPRECATED );

define( 'ABSPATH', __DIR__ );
// The whole batch's removal results are decoded at once.
ini_set( 'memory_limit', '1024M' );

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
// `conf` carries only what the removal reads. Cardinality takes foldConfig()'s defaults: any
// ceiling at or above SR_WALK_MAX reads every generated slot.
// shortcut: try_ is modeled as one read shape (per-slot `use`); the key-only, chain-only, and
// per-slot-reads shapes are not generated. Add a family per shape when one is suspected.
const SR_FAMILIES = array(
	'try'   => array( 'combining' => false, 'parent' => false, 'bound' => true,  'conf' => array( 'container' => 'try', 'combining' => false, 'perSlotUse' => true ) ),
	'join'  => array( 'combining' => true,  'parent' => false, 'bound' => true,  'conf' => array( 'container' => 'join', 'combining' => true ) ),
	'table' => array( 'combining' => true,  'parent' => true,  'bound' => false, 'conf' => array( 'container' => 'table', 'combining' => true ) ),
);
const SR_SEED_READ = 'seed-read';
// The most slots a generated tag holds; a removal never adds one.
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

/**
 * The step vocabulary the editor's chainJoin() reads, from the constants
 * bws_fold_wire_vocabulary() ships (as slot-fold-twin-driver.php builds it). Without it the
 * JS join never trims, which the editor never does.
 */
function sr_vocab(): array {
	$vocab = array(
		'steps'   => array(),
		'settles' => BWS_FOLD_KIND_SETTLES_AT_RENDER,
		'roots'   => BWS_FOLD_PARSE_TIME_ROOT_KINDS,
	);
	foreach ( array_keys( BWS_FOLD_STEP_TYPES ) as $slug ) {
		$vocab['steps'][ $slug ] = array(
			'accepts'  => BWS_TRAVERSAL_STEP_INPUT_KINDS[ $slug ] ?? array(),
			'produces' => BWS_FOLD_STEP_KINDS[ $slug ] ?? '',
		);
	}
	return $vocab;
}

/** One slot's resolution: 'absent', [ 'skip', reason ], or [ src, use, key, fixed, shown ]. */
function sr_walk( string $family, array $state ): array {
	$f     = SR_FAMILIES[ $family ];
	$carry = bws_fold_empty_carry( SR_SEED_READ, $f['parent'] );
	$out   = array();
	for ( $n = 1; $n <= SR_WALK_MAX; $n++ ) {
		if ( 'table' === $family && '' === trim( (string) ( $state[ bws_slot_ordinal( $n ) ] ?? '' ) ) ) {
			$out[ $n ] = 'absent';
			continue;
		}
		$slot = bws_fold_slot_struct( $n, $state, $family );
		if ( null === $slot ) {
			$out[ $n ] = 'absent';
			continue;
		}
		$skip  = '';
		$ldef  = 1;
		$opts  = bws_fold_slot_chain_options( $slot, $carry, $f['combining'], $skip, $ldef );
		if ( null === $opts ) {
			// An unconfigured slot shows nothing and the preview says nothing, as for no slot.
			$out[ $n ] = 'read' === $skip ? 'absent' : array( 'skip', $skip );
			continue;
		}
		$out[ $n ] = array(
			$opts['src'],
			$opts['use'],
			$opts['key'],
			$opts['fixed'],
			$f['bound'] ? sr_shown( $carry['chain'], bws_clamp_limit( $opts['limit'] ?? null, $ldef ) ) : null,
		);
	}
	return $out;
}

/** The read part of a resolution, or null when the slot did not resolve. */
function sr_read( $resolved ): ?array {
	return ( is_array( $resolved ) && 'skip' !== $resolved[0] ) ? array_slice( $resolved, 1, 3 ) : null;
}

/** Whether slot $n takes anything from the slot before it: a `same` root or read, or, in try_, no read. */
function sr_says_same( string $family, array $state, int $n ): bool {
	$slot = bws_fold_slot_struct( $n, $state, $family );
	if ( null === $slot || '' === ( $state[ bws_slot_ordinal( $n ) ] ?? '' ) ) {
		return false;
	}
	$root = $slot['chain'][0]['slug'] ?? '';
	$read = $slot['read'];
	return 'same' === $root || ( null !== $read && 'same' === $read['kind'] ) || ( 'try' === $family && null === $read );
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

// ── Generator ───────────────────────────────────────────────────────────────
// Every argument is slot-indexed (`r1`, `k2`, …), so a value carried from the wrong slot
// shows as a different string rather than an equal one.
//
// An empty slot is left out: the editor never stores a gap, and removal drops one.
//
// shortcut: the alphabet is a hand-chosen subset of root × 0–2 steps × step limit × slot
// limit × read, whose full product is ~10^9 tags; it leaves out step limit `0`, a second
// explicit read (`use(x)`), and `parent` after a step. Widen it when a defect class turns up
// that it cannot reach.
function sr_slot_alphabet( int $i ): array {
	$sources = array(
		'',
		"src(post,{$i}000)",
		'src(same)',
		'src(same);limit(2)',
		"src(refs,r{$i})",
		"src(refs,r{$i},limit[1])",
		"src(refs,r{$i});limit(2)",
		"src(terms,t{$i})",
		'src(parent)',
		"src(same;refs,s{$i})",
		"src(same;terms,t{$i},limit[1])",
		"src(refs,r{$i};terms,t{$i},limit[1])",
	);
	$reads = array( '', 'use(same)', "key(k{$i})" );
	$out   = array();
	foreach ( $sources as $s ) {
		foreach ( $reads as $r ) {
			$wire = implode( ';', array_filter( array( $s, $r ), 'strlen' ) );
			// Slot 1 has nothing to be the same as, and the editor never writes `same` there.
			if ( '' !== $wire && ( 1 !== $i || false === strpos( $wire, 'same' ) ) ) {
				$out[] = $wire;
			}
		}
	}
	return $out;
}

/** Every tag of 1–3 slots over the alphabet. */
function sr_tags(): array {
	$a    = array( 1 => sr_slot_alphabet( 1 ), 2 => sr_slot_alphabet( 2 ), 3 => sr_slot_alphabet( 3 ) );
	$tags = array();
	foreach ( $a[1] as $w1 ) {
		$tags[] = array( 'A' => $w1 );
		foreach ( $a[2] as $w2 ) {
			$tags[] = array( 'A' => $w1, 'B' => $w2 );
			foreach ( $a[3] as $w3 ) {
				$tags[] = array( 'A' => $w1, 'B' => $w2, 'C' => $w3 );
			}
		}
	}
	return $tags;
}

// ── Exclusions: one named predicate per known limit or open bug ─────────────
//
// The first is a known limit PR #205 lists. Its other removal limits are out of reach: the
// generator writes only wire the editor can read, and unsaved field text is not in the state.
// An open bug's predicate goes when its fix lands, and the run must then pass without it.
$exclusions = array(
	// The successor takes a source with two or more list steps and the last states its own
	// limit: a step limit is per input, so the carried bound cannot be written.
	'successor fans twice, last step limited' => static function ( string $family, array $state, int $n ): bool {
		$removed   = bws_fold_slot_struct( $n, $state, $family );
		$successor = bws_fold_slot_struct( $n + 1, $state, $family );
		if ( null === $removed || null === $successor || empty( $successor['chain'] ) || 'same' !== $successor['chain'][0]['slug'] ) {
			return false;
		}
		$own    = array_slice( $successor['chain'], 1 );
		$joined = array_merge( bws_fold_chain_join( $removed['chain'], $own ), $own );
		$last   = end( $joined );
		return count( bws_fold_chain_fanning_steps( $joined ) ) >= 2 && is_array( $last ) && '' !== (string) ( $last['limit'] ?? '' );
	},
	// OPEN BUG #206. Removal materializes `same` against the removed slot even where the PHP walk
	// skipped it, so a later `same` that pointed past it now points at it. A skip at the
	// successor moves the same reference one slot further on.
	'same past a skipped slot at the removal (#206)' => static function ( string $family, array $state, int $n, array $before ): bool {
		foreach ( array( $n, $n + 1 ) as $k ) {
			// A slot the tag holds that the walk did not resolve.
			if ( '' === ( $state[ bws_slot_ordinal( $k ) ] ?? '' ) || null !== sr_read( $before[ $k ] ?? null ) ) {
				continue;
			}
			for ( $later = $k + 1; $later <= SR_WALK_MAX; $later++ ) {
				if ( sr_says_same( $family, $state, $later ) ) {
					return true;
				}
			}
		}
		return false;
	},
	// OPEN BUG #207. In try_ an absent read carries the previous slot's over, but removal treats
	// it as no read: it neither materializes the successor's absent read nor hands on the
	// removed slot's carried one to a successor's `use(same)`.
	'try_ absent read at the removal (#207)' => static function ( string $family, array $state, int $n, array $before ): bool {
		$removed   = bws_fold_slot_struct( $n, $state, $family );
		$successor = bws_fold_slot_struct( $n + 1, $state, $family );
		if ( 'try' !== $family || null === $successor ) {
			return false;
		}
		// A `use(same)` successor takes the absent read as empty, which can empty the slot.
		if ( null !== $successor['read'] ) {
			return 'same' === $successor['read']['kind'] && null !== $removed && null === $removed['read'];
		}
		// An absent successor read moves where the removed slot's read differs from the one the
		// successor falls back to, and a bare `src(same)` successor can be left with no wire at all.
		$bare = 1 === count( $successor['chain'] ) && 'same' === $successor['chain'][0]['slug'];
		return $bare || sr_read( $before[ $n ] ?? null ) !== ( 1 === $n ? array( SR_SEED_READ, '', '' ) : sr_read( $before[ $n - 1 ] ?? null ) );
	},
	// OPEN BUG #208. In try_ a removed `src(same)` slot's own bound is not written onto a `src(same)`
	// successor, so the successor takes the earlier slot's bound instead.
	'try_ same behind same (#208)' => static function ( string $family, array $state, int $n ): bool {
		$removed   = bws_fold_slot_struct( $n, $state, $family );
		$successor = bws_fold_slot_struct( $n + 1, $state, $family );
		foreach ( array( $removed, $successor ) as $slot ) {
			if ( null === $slot || empty( $slot['chain'] ) || 'same' !== $slot['chain'][0]['slug'] ) {
				return false;
			}
		}
		return 'try' === $family && '' !== (string) ( $removed['opts']['limit'] ?? '' );
	},
);

// ── Run ─────────────────────────────────────────────────────────────────────
$t0     = microtime( true );
$base   = sr_tags();
$cases  = array();
foreach ( array_keys( SR_FAMILIES ) as $family ) {
	foreach ( $base as $state ) {
		$cases[] = array( $family, $state );
	}
}
$confs = array();
foreach ( SR_FAMILIES as $family => $f ) {
	$confs[ $family ] = $f['conf'] + sr_vocab();
}

$file = tempnam( sys_get_temp_dir(), 'bws-sr' );
file_put_contents( $file, json_encode( array( 'confs' => $confs, 'tags' => $cases ) ) );
$raw = (string) shell_exec( 'node ' . escapeshellarg( __DIR__ . '/slot-removal-driver.js' ) . ' ' . escapeshellarg( $file ) . ' 2>&1' );
unlink( $file );
$after = json_decode( $raw, true );
$t_js  = microtime( true );

if ( ! is_array( $after ) || count( $after ) !== count( $cases ) ) {
	echo "FAIL  the JS driver ran and answered every tag (node on PATH, removeSlotFrom exported)\n";
	echo '      ' . substr( trim( $raw ), 0, 400 ) . "\n";
	exit( 1 );
}

$skipped  = array_fill_keys( array_keys( $exclusions ), 0 );
$failures = array();
$checked  = 0;
foreach ( $cases as $i => list( $family, $state ) ) {
	$before = sr_walk( $family, $state );
	foreach ( $after[ $i ] as $idx => $new_state ) {
		$n = $idx + 1;
		foreach ( $exclusions as $name => $applies ) {
			if ( $applies( $family, $state, $n, $before ) ) {
				$skipped[ $name ]++;
				continue 2;
			}
		}
		$checked++;
		$now     = sr_walk( $family, (array) $new_state );
		$changed = array();
		for ( $old = 1; $old <= SR_WALK_MAX; $old++ ) {
			// Only slots the tag holds: try_ resolves an implicit empty slot 1 that is no slot.
			if ( $old === $n || '' === ( $state[ bws_slot_ordinal( $old ) ] ?? '' ) ) {
				continue;
			}
			$new = $old < $n ? $old : $old - 1;
			if ( $before[ $old ] !== $now[ $new ] ) {
				$changed[] = array( $old, $before[ $old ], $now[ $new ] );
			}
		}
		if ( $changed ) {
			$failures[] = array( $family, $state, $n, (array) $new_state, $changed );
		}
	}
}
$t_php = microtime( true );

foreach ( $skipped as $name => $count ) {
	echo "SKIP  {$count} removals: {$name}\n";
}
printf( "      %d tags, %d removals checked (js %.1fs, php %.1fs)\n", count( $cases ), $checked, $t_js - $t0, $t_php - $t_js );

if ( ! $failures ) {
	echo "PASS  removing a slot changes no other slot's source, read, or bound\n";
	exit( 0 );
}

echo 'FAIL  ' . count( $failures ) . " removals changed another slot\n";
foreach ( array_slice( $failures, 0, 10 ) as list( $family, $state, $n, $new_state, $changed ) ) {
	echo "\n  {$family}: " . sr_show( $state ) . "   (remove slot {$n})\n";
	echo '    after: ' . sr_show( $new_state ) . "\n";
	foreach ( $changed as list( $old, $was, $now ) ) {
		echo "    slot {$old}: " . json_encode( $was ) . ' -> ' . json_encode( $now ) . "\n";
	}
}
exit( 1 );
