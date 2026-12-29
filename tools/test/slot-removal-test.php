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
 * slot K once slot N is gone; an empty slot A keeps its place unless it is the one removed): whether it resolves, and if so its source (`src` chain wire),
 * its read (`use`/`key`/`fixed`), and how many items it can show (sr_shown()). {{table}} leaves
 * the count out: a column takes no slot limit (bws_fold_slot_limit_default()'s docblock).
 *
 * A {{join}} tag's `format` must also print what it would with the removed slot left empty.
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
// bws_join_assemble: what a rewritten `format` prints.
require __DIR__ . '/../../includes/helpers/join-helpers.php';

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

// ── Generator ───────────────────────────────────────────────────────────────
// Every argument is slot-indexed (`r1`, `k2`, …), so a value carried from the wrong slot
// shows as a different string rather than an equal one.
//
// An empty slot is left out, except slot A: try_ renders an unwired slot A as an attempt, and
// removal keeps it (#211). Every family gets those tags, and removal keeps the gap in all.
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
// None now. The removal limits PR #205 lists are out of reach: the generator writes only
// wire the editor can read, and unsaved field text is not in the state. A known limit or
// open bug that the generator does reach gets a predicate here, and it goes when its fix
// lands: a predicate that skips nothing that fails fails the run (sr_report()).
$exclusions = array();

// A skipped slot 1 (an empty slot A included) is removed and a carry-over lands in its place with nothing to name: a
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

// {{join}}'s `format` names slots by letter, so removal rewrites it (#216). Each format is
// tried on tags of 2 to 4 slots and on one with slot A empty. The formats hold what a rewrite
// can get wrong: order, a repeated token, a letter no slot holds, escapes, number tokens, and
// `~…~` groups. Slots are plain reads here: removeSlotFrom() moves tokens by slot position
// alone, and what a slot carries is the grammar above.
const SR_FORMATS = array(
	'%A - %B (%C) / %D',
	'%D / %C, %A · %B',
	'%A, %B: %A - %C',
	'%1 / %2 - %3, %4',
	'%B0 %20 · %A',
	'50%%B %A - %%%C %K',
	'~%A lbs.~ / ~%B in~ - %C',
	'Mr. %A. (%B) %G',
);
$format_from = count( $cases );
foreach ( SR_FORMATS as $format ) {
	foreach ( array( array( 1, 2 ), array( 1, 2, 3 ), array( 1, 2, 3, 4 ), array( 2, 3 ) ) as $held ) {
		$state = array( 'format' => $format );
		foreach ( $held as $s ) {
			$state[ bws_slot_ordinal( $s ) ] = "key(k{$s})";
		}
		$cases[] = array( 'join', $state );
	}
}

$confs = array();
foreach ( SR_FAMILIES as $family => $f ) {
	$confs[ $family ] = $f['conf'] + sr_vocab();
}
// Which letters are tokens follows the container's slot maximum.
$confs['join']['max'] = BWS_JOIN_MAX_SLOTS;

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

// Removing a slot renders the format as leaving that slot empty would, whichever of the other
// slots hold a value. A slot's value is its own key, so one printed at the wrong token shows.
// Red without the moveFormatTokens() call, with number tokens kept as numbers, or with
// bws_join_template() taking the highest slot as the last token.
foreach ( array_slice( $cases, $format_from, null, true ) as $i => list( , $state ) ) {
	$held = array_filter( array_map( 'bws_slot_ordinal_num', array_map( 'strval', array_keys( $state ) ) ) );
	foreach ( $after[ $i ] as $idx => $new_state ) {
		$n = $idx + 1;
		for ( $mask = 0; $mask < 2 ** count( $held ); $mask++ ) {
			$checked++;
			$old_values = array();
			$new_values = array();
			foreach ( array_values( $held ) as $bit => $old ) {
				$value = ( $old !== $n && ( $mask >> $bit & 1 ) ) ? "k{$old}" : '';
				$old_values[ $old ] = $value;
				if ( $old !== $n ) {
					$new_values[ $old < $n ? $old : $old - 1 ] = $value;
				}
			}
			$mode = array( 'mode' => 'template' );
			$want = bws_join_assemble( $old_values, $mode + $state );
			$got  = bws_join_assemble( $new_values, $mode + $new_state );
			if ( $want !== $got ) {
				$failures[] = array( "join: format:{$state['format']} | " . sr_show( $state ) . "   (remove slot {$n})", "format:{$new_state['format']} | " . sr_show( $new_state ), array( array( 'format', $want, $got ) ) );
			}
		}
	}
}

foreach ( array_slice( $cases, 0, $format_from ) as $i => list( $family, $state ) ) {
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
		for ( $old = 1; $old <= SR_WALK_MAX; $old++ ) {
			// Only slots the tag holds: try_ resolves an implicit empty slot 1 that is no slot.
			if ( $old === $n || '' === ( $state[ bws_slot_ordinal( $old ) ] ?? '' ) ) {
				continue;
			}
			$new = $old < $n ? $old : $old - 1;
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
	"removing a slot changes no other slot's source, read, or bound, and no format's output",
	'removals changed another slot',
	null,
	$failing
);
