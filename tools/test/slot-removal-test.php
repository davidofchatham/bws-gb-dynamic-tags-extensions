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
 * slot K once slot N is gone, one lower again where an empty slot A closes up): whether it resolves, and if so its source (`src` chain wire),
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

require __DIR__ . '/lib-slot-compare.php';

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

// ── Generator ───────────────────────────────────────────────────────────────
// Every argument is slot-indexed (`r1`, `k2`, …), so a value carried from the wrong slot
// shows as a different string rather than an equal one.
//
// An empty slot is left out, except slot A: try_ renders an unwired slot A as an attempt, and
// removal keeps it (#211). Every family gets those tags; only try_ has to keep the gap.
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
		'src(refs)',
		'src(refs,limit[2])',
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

/** Every tag of 1–3 slots over the alphabet, and every tag of slots B–C with slot A empty. */
function sr_tags(): array {
	$a    = array( 1 => sr_slot_alphabet( 1 ), 2 => sr_slot_alphabet( 2 ), 3 => sr_slot_alphabet( 3 ) );
	$tags = array();
	foreach ( $a[2] as $w2 ) {
		$tags[] = array( 'B' => $w2 );
		foreach ( $a[3] as $w3 ) {
			$tags[] = array( 'B' => $w2, 'C' => $w3 );
		}
	}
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
// An open bug's predicate goes when its fix lands: a predicate that skips nothing that fails
// fails the run (sr_report()).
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
	// Open bug #215: with slot A empty, a carry-over loses what A meant. Either it lands at
	// position 1 (A itself removed in try_, any removal in {{join}} and {{table}}), or, in try_,
	// it reached A through slot B, which renders nothing, and A is removed.
	'empty slot A, carry-over behind it (#215)' => static function ( string $family, array $state, int $n, array $before ): bool {
		if ( '' !== ( $state['A'] ?? '' ) || ( 'try' === $family && 1 < $n ) ) {
			return false;
		}
		$first = 2 === $n ? 3 : 2;
		$slot  = bws_fold_slot_struct( $first, $state, $family );
		if ( '' !== ( $state[ bws_slot_ordinal( $first ) ] ?? '' ) && null !== $slot
			&& ( 'same' === ( $slot['chain'][0]['slug'] ?? '' ) || 'same' === ( $slot['read']['kind'] ?? '' ) ) ) {
			return true;
		}
		return 'try' === $family && is_array( $before[2] ?? null ) && 'skip' === ( $before[2][0] ?? '' ) && sr_says_same( $family, $state, 3 );
	},
);

// A skipped slot 1 is removed and a carry-over lands in its place with nothing to name: a
// `same` source takes the removed slot's, and `use(same)` becomes no read. That slot may then
// show something else, and where it starts or stops rendering, so may a later slot that carries
// over from it. A {{table}} column has its row for the source. Every other slot is compared.
function sr_stranded( string $family, array $state, int $n, array $before, array $now, int $old ): bool {
	$successor = bws_fold_slot_struct( 2, $state, $family );
	if ( 1 !== $n || null !== sr_read( $before[1] ?? null ) || null === $successor ) {
		return false;
	}
	$source = 'table' !== $family && ! empty( $successor['chain'] ) && 'same' === $successor['chain'][0]['slug'];
	if ( ! $source && 'same' !== ( $successor['read']['kind'] ?? '' ) ) {
		return false;
	}
	if ( 2 === $old ) {
		return true;
	}
	$later = bws_fold_slot_struct( $old, $state, $family );
	$read  = $later['read']['kind'] ?? '';
	$root  = $later['chain'][0] ?? array();
	$carries = 'same' === ( $root['slug'] ?? '' ) || ( 'refs' === ( $root['slug'] ?? '' ) && '' === (string) ( $root['arg'] ?? '' ) )
		|| 'same' === $read || ( 'try' === $family && '' === $read );
	return $carries && ( null === sr_read( $before[2] ?? null ) ) !== ( null === sr_read( $now[1] ?? null ) );
}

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
$failing  = $skipped;
$failures = array();
$checked  = 0;
foreach ( $cases as $i => list( $family, $state ) ) {
	$before = sr_walk( $family, $state );
	foreach ( $after[ $i ] as $idx => $new_state ) {
		$n = $idx + 1;
		// A skipped removal is still compared, so sr_report() can say how many would fail.
		$skip = sr_excluded( $exclusions, $skipped, $family, $state, $n, $before );
		if ( null === $skip ) {
			$checked++;
		}
		$now     = sr_walk( $family, (array) $new_state );
		$changed = array();
		// An empty slot A closes up too, except in try_ when a later slot goes (#211).
		$closes_a = '' === ( $state['A'] ?? '' ) && 1 < $n && 'try' !== $family;
		for ( $old = 1; $old <= SR_WALK_MAX; $old++ ) {
			// Only slots the tag holds: try_ resolves an implicit empty slot 1 that is no slot.
			if ( $old === $n || '' === ( $state[ bws_slot_ordinal( $old ) ] ?? '' ) ) {
				continue;
			}
			$new = ( $old < $n ? $old : $old - 1 ) - ( $closes_a ? 1 : 0 );
			if ( $before[ $old ] !== $now[ $new ] && ! sr_stranded( $family, $state, $n, $before, $now, $old ) ) {
				$changed[] = array( $old, $before[ $old ], $now[ $new ] );
			}
		}
		if ( null !== $skip ) {
			$failing[ $skip ] += $changed ? 1 : 0;
		} elseif ( $changed ) {
			$failures[] = array( "{$family}: " . sr_show( $state ) . "   (remove slot {$n})", sr_show( (array) $new_state ), $changed );
		}
	}
}
$t_php = microtime( true );

sr_report(
	$skipped,
	'removals',
	sprintf( '%d tags, %d removals checked (js %.1fs, php %.1fs)', count( $cases ), $checked, $t_js - $t0, $t_php - $t_js ),
	$failures,
	"removing a slot changes no other slot's source, read, or bound",
	'removals changed another slot',
	null,
	$failing
);
