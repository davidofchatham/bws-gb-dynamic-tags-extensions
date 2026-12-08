<?php
/**
 * Updating a tag changes no slot's resolution (FW-215).
 *
 * Generates old try_ and {{join}} tags exhaustively over a small grammar (flat slot keys, and for
 * try_ also folded slots under the retired tag-level `limit`), updates each with the shipped
 * bws_fold_migrate_slots(), and resolves every slot of the old tag and of the updated one through the PHP slot walk every render path shares (lib-slot-compare.php).
 *
 * WHAT MUST NOT MOVE, per slot, matched by position: whether it resolves, and if so its source,
 * its read, and how many items it can show.
 *
 * Also reads fold-test-matrix.md §F1: for each row, the Legacy tag, the Folded tag, and the
 * updater's output for the Legacy tag must walk the same. A `—` Legacy cell has no old form and
 * is skipped; any other cell that is not one tag fails. Slots only: a tag-level option
 * (`mode`, `format`, `valueSep`, `fallback`) is not compared.
 *
 * PHP only: the editor's updater is fold-migration-test.php's twin.
 * {{table}} is left out (it has no old wire), and so is a base tag's own source.
 *
 * Run:  php tools/test/slot-update-test.php
 * Exit 0 = pass, 1 = fail.
 *
 * @package BWS_Dynamic_Tags
 */

error_reporting( E_ALL & ~E_DEPRECATED );

define( 'ABSPATH', __DIR__ );

require __DIR__ . '/lib-slot-compare.php';
require __DIR__ . '/lib-try-cfg.php';
require __DIR__ . '/../../includes/helpers/slot-fold-migrate.php';
require __DIR__ . '/../../includes/classes/class-tag-template-registry.php';
require __DIR__ . '/../../includes/classes/class-migration-registry.php';

// try_text as its descriptor states it (lib-try-cfg.php), so the updater's container config is
// derived by the shipped function.
\BWS\DynamicTags\TagTemplateRegistry::register_modifier_template(
	array(
		'key'              => 'text',
		'supports_try'     => true,
		'try_per_slot_use' => TRY_CFG['text']['per_slot_use'],
		'try_per_slot_key' => TRY_CFG['text']['per_slot_key'],
	)
);

// ── Generator ───────────────────────────────────────────────────────────────
// Flat slots: wire the flat-era controls could save, plus one retired source token. `limit` is
// per slot on {{join}}; on try_ the one bare `limit` is the whole tag's.
//
// Every field argument is slot-indexed (`r1`, `k2`, …), so a value carried from the wrong slot
// shows as a different string rather than an equal one.
//
// shortcut: held to about 14 s by leaving out `src:current` (`src:site` stands for a root with
// no step, in slot 1 only), by one retired source token standing for the four and always carrying
// a term step, and by a slot 3 that only receives: no source, a step, `same`, or a retired source,
// with three reads and no limit. try_ is generated in one read shape (try_text). Widen when a
// defect class turns up that this cannot reach.
function su_slot_alphabet( string $family, int $i ): array {
	$ref     = array( 'src' => 'ref', 'ref' => "r{$i}" );
	$term    = array( 'srcTermIn' => "t{$i}" );
	$sources = array(
		array(),
		$ref,
		$term,
		// A retired token the updater declines, still fanning through its term step.
		array( 'src' => 'related_post' ) + $term,
	);
	// `use:key` with the field is how a flat try_ slot 2 states a keyed read.
	$reads  = array( array(), array( 'key' => "k{$i}" ), array( 'use' => 'key', 'key' => "k{$i}" ) );
	$limits = array( array() );
	if ( $i < 3 ) {
		array_push(
			$sources,
			$ref + $term,
			// The field picker left empty: render skips the slot, though its term step fans.
			array( 'src' => 'ref' ) + $term
		);
		array_push( $reads, array( 'use' => 'title' ), array( 'use' => 'key' ) );
		if ( 'join' === $family ) {
			$limits[] = array( 'limit' => '2' );
		}
	}
	if ( 1 === $i ) {
		$sources[] = array( 'src' => 'site' );
	} else {
		// Slot 1 has nothing to be the same as.
		$sources[] = array( 'src' => 'same' );
	}

	$prefix = 1 === $i ? '' : "{$i}-";
	$out    = array();
	foreach ( $sources as $s ) {
		foreach ( $reads as $r ) {
			foreach ( $limits as $l ) {
				$slot = array();
				foreach ( $s + $r + $l as $axis => $value ) {
					$slot[ $prefix . $axis ] = $value;
				}
				// A slot with no key at all is no slot, and the editor never stores a gap.
				if ( $slot || 1 === $i ) {
					$out[] = $slot;
				}
			}
		}
	}
	return $out;
}

// Folded slots matter only under try_'s retired tag-level `limit`: the shape whose slots are
// already folded and only the key is left (fold-test-matrix.md §F7b.2). Never mixed with flat
// keys.
//
// shortcut: no `use(same)`, and slot 3 only receives. Widen as above.
function su_folded_alphabet( int $i ): array {
	$sources = array( '', "src(refs,r{$i})", "src(terms,t{$i})", "src(refs,r{$i};terms,t{$i})" );
	if ( $i < 3 ) {
		array_push(
			$sources,
			"src(refs,r{$i},limit[2])",
			'src(site)',
			// An unfinished step: render skips the slot, though its term step fans.
			"src(refs;terms,t{$i})"
		);
	}
	if ( $i > 1 ) {
		array_push( $sources, 'src(same)', 'src(same);limit(2)', "src(same;terms,t{$i})" );
	}
	$out = array();
	foreach ( $sources as $s ) {
		foreach ( array( '', 'use(title)', "key(k{$i})" ) as $r ) {
			$wire = implode( ';', array_filter( array( $s, $r ), 'strlen' ) );
			if ( '' !== $wire ) {
				$out[] = array( bws_slot_ordinal( $i ) => $wire );
			} elseif ( 1 === $i ) {
				$out[] = array();
			}
		}
	}
	return $out;
}

/** Every tag of 1–3 slots, times the tag-level limits try_ can carry. */
function su_tags( string $family ): iterable {
	$tag_limits = 'try' === $family ? array( array(), array( 'limit' => '1' ), array( 'limit' => '3' ) ) : array( array() );
	$alphabets  = array( array( su_slot_alphabet( $family, 1 ), su_slot_alphabet( $family, 2 ), su_slot_alphabet( $family, 3 ) ) );
	if ( 'try' === $family ) {
		$alphabets[] = array( su_folded_alphabet( 1 ), su_folded_alphabet( 2 ), su_folded_alphabet( 3 ) );
	}
	foreach ( $alphabets as list( $a, $b, $c ) ) {
		foreach ( $tag_limits as $t ) {
			foreach ( $a as $s1 ) {
				yield $s1 + $t;
				foreach ( $b as $s2 ) {
					yield $s1 + $s2 + $t;
					foreach ( $c as $s3 ) {
						yield $s1 + $s2 + $s3 + $t;
					}
				}
			}
		}
	}
}

/** A tag's options as `{{name k:v|k:v}}`, old keys and folded ones alike. */
function su_show( string $name, array $options ): string {
	$pairs = array();
	foreach ( $options as $k => $v ) {
		$pairs[] = "{$k}:{$v}";
	}
	return '{{' . $name . ' ' . implode( '|', $pairs ) . '}}';
}

// ── Exclusions: one named predicate per known limit ─────────────────────────
// Asked of one changed slot, never of a whole tag, and each holds the change to the one its
// limit produces: any other number, source, or read still fails.
$count_only = static function ( $was, $now ): bool {
	return is_array( $was ) && is_array( $now ) && 5 === count( $was ) && 5 === count( $now )
		&& array_slice( $was, 0, 4 ) === array_slice( $now, 0, 4 );
};
// Whether slot $n of the old tag names a retired source token.
$retired = static function ( array $old, int $n ): bool {
	return in_array( $old[ ( 1 === $n ? '' : "{$n}-" ) . 'src' ] ?? '', BWS_FOLD_RETIRED_SRC_TOKENS, true );
};
$same_root = static function ( array $old, int $n ): bool {
	$slot = bws_fold_slot_struct( $n, $old, 'try' );
	return 'same' === ( $slot['chain'][0]['slug'] ?? '' );
};
// The slot a `same` slot $n takes its source from: the nearest earlier one that resolves and
// states a source or a step of its own. 0 where there is none.
$donor = static function ( array $old, int $n, array $before ) use ( $same_root ): int {
	for ( $m = $n - 1; $m >= 1; $m-- ) {
		$own = ! $same_root( $old, $m ) || count( bws_fold_slot_struct( $m, $old, 'try' )['chain'] ) > 1;
		if ( is_array( $before[ $m ] ) && 'skip' !== $before[ $m ][0] && $own ) {
			return $m;
		}
	}
	return 0;
};
$exclusions = array(
	// PR #205: the updater puts the number on the last list step and 1 on each earlier one, which
	// the tag-level number never bounded.
	'try_: a source fanning twice takes the tag-level limit on its steps' => static function ( string $family, array $old, int $n, array $before, array $after ) use ( $same_root ): bool {
		$was = $before[ $n ];
		$now = $after[ $n ];
		if ( 'try' !== $family || ! isset( $old['limit'], $was[4], $now[4] ) || array_slice( $was, 1, 3 ) !== array_slice( $now, 1, 3 ) ) {
			return false;
		}
		$limit = (int) $old['limit'];
		$had   = explode( ';', $was[0] );
		$has   = explode( ';', $now[0] );
		if ( preg_replace( '/,limit\(\d+\)/', '', $was[0] ) !== preg_replace( '/,limit\(\d+\)/', '', $now[0] )
			|| preg_match_all( '/(^|;)(refs|terms),/', $now[0] ) < 2 ) {
			return false;
		}
		foreach ( array_slice( $has, 0, -1 ) as $i => $step ) {
			if ( ! preg_match( "/,limit\\((1|{$limit})\\)$/", $step ) && ( $step !== $had[ $i ] || false === strpos( $step, ',limit(' ) ) ) {
				return false;
			}
		}
		return $limit === $now[4] || ( $same_root( $old, $n ) && $was[4] === $now[4] && $now[4] < $limit );
	},
	// PR #205: the updater never writes such a slot, so it falls to the flat default of 1.
	'try_: a retired-source slot, never written, loses the tag-level limit' => static function ( string $family, array $old, int $n, array $before, array $after, array $new ) use ( $count_only, $retired ): bool {
		return 'try' === $family && isset( $old['limit'] ) && ! isset( $new[ bws_slot_ordinal( $n ) ] )
			&& $count_only( $before[ $n ], $after[ $n ] ) && $retired( $old, $n )
			&& (int) $old['limit'] === $before[ $n ][4] && 1 === $after[ $n ][4];
	},
	// See bws_fold_retire_tag_limit(). No `{N}-src` control ever offered a retired token.
	'try_: a `same` slot after a retired-source slot loses the tag-level limit' => static function ( string $family, array $old, int $n, array $before, array $after ) use ( $count_only, $retired, $same_root, $donor ): bool {
		return 'try' === $family && isset( $old['limit'] ) && $count_only( $before[ $n ], $after[ $n ] )
			&& $same_root( $old, $n ) && $retired( $old, $donor( $old, $n, $before ) ?: $n )
			&& (int) $old['limit'] === $before[ $n ][4] && 1 === $after[ $n ][4];
	},
	// `same` carries the donor's new step limit, so the slot's own `limit()` cannot widen it
	// again. No control writes a tag-level `limit` beside folded slots, so the shape is hand-edited.
	'try_: a `same` slot after a folded slot inherits the step limit the updater adds' => static function ( string $family, array $old, int $n, array $before, array $after, array $new ) use ( $count_only, $same_root, $donor ): bool {
		if ( 'try' !== $family || ! isset( $old['limit'] ) || ! $count_only( $before[ $n ], $after[ $n ] ) || ! $same_root( $old, $n ) ) {
			return false;
		}
		$key = bws_slot_ordinal( $donor( $old, $n, $before ) ?: $n );
		return isset( $old[ $key ], $new[ $key ] ) && false === strpos( $old[ $key ], ',limit[' ) && false !== strpos( $new[ $key ], ',limit[' )
			&& (int) $old['limit'] === $after[ $n ][4] && $before[ $n ][4] !== $after[ $n ][4];
	},
);

// ── Fixed cases: fold-test-matrix.md §F1 ────────────────────────────────────
/** A matrix that cannot be read as written fails the run at once. */
function su_bad_matrix( string $why ): void {
	echo "FAIL  fold-test-matrix.md §F1 {$why}\n";
	exit( 1 );
}

/** The options of a table cell holding exactly one `{{join …}}` tag. */
function su_cell( string $row, string $cell ): array {
	if ( ! preg_match( '/^`(\{\{join (?:(?!\}\}|`).)+\}\})`$/', $cell, $m ) ) {
		su_bad_matrix( "{$row}: not one {{join}} tag: {$cell}" );
	}
	// `\|` is the table's escape for the tag's own pipe.
	return \BWS\DynamicTags\MigrationRegistry::parse_tag_string( str_replace( '\|', '|', $m[1] ) )[1];
}

/** The §F1 rows as [ id, Legacy cell, Folded cell ]. Every table row but the header is one. */
function su_f1_rows(): array {
	preg_match( '/^## §F1 .*?(?=^## |\z)/ms', file_get_contents( __DIR__ . '/fold-test-matrix.md' ), $section );
	$rows = array();
	foreach ( preg_grep( '/^\s*\|(?!-| # )/', explode( "\n", $section[0] ?? '' ) ) as $line ) {
		// Cells split on a bare `|`.
		$cells = array_map( 'trim', preg_split( '/(?<!\\\\)\|/', trim( $line ) ) );
		if ( count( $cells ) < 4 || ! preg_match( '/^F1\.\w+$/', $cells[1] ) ) {
			su_bad_matrix( "row not read: {$line}" );
		}
		$rows[] = array_slice( $cells, 1, 3 );
	}
	return $rows;
}

/** The slots that differ between two walks, as sr_report() takes them. */
function su_changed( array $before, array $after ): array {
	$changed = array();
	foreach ( $before as $n => $was ) {
		if ( $was !== $after[ $n ] ) {
			$changed[] = array( $n, $was, $after[ $n ] );
		}
	}
	return $changed;
}

// ── Run ─────────────────────────────────────────────────────────────────────
$t0       = microtime( true );
$skipped  = array_fill_keys( array_keys( $exclusions ), 0 );
$failures = array();
$failed    = 0;
$tags     = 0;
$updated  = 0;
$compared = 0;
$join     = bws_fold_migration_container( 'join' );
$max      = (int) $join['max'];
foreach ( su_f1_rows() as list( $row, $legacy_cell, $folded_cell ) ) {
	$folded = su_cell( $row, $folded_cell );
	if ( '—' === $legacy_cell ) {
		continue;
	}
	$compared++;
	$old = su_cell( $row, $legacy_cell );
	$new = bws_fold_migrate_slots( $old, $join );
	if ( null === $new ) {
		su_bad_matrix( "{$row}: the Legacy tag has nothing to update" );
	}
	$before = sr_walk( 'join', $old, $max );
	foreach ( array( 'Folded cell' => $folded, 'updated' => $new ) as $which => $other ) {
		$changed = su_changed( $before, sr_walk( 'join', $other, $max ) );
		if ( $changed ) {
			$failed++;
			$failures[] = array( "§F1 {$row} " . su_show( 'join', $old ) . ' updated to ' . su_show( 'join', $new ), "{$which} " . su_show( 'join', $other ), $changed );
		}
	}
}
if ( ! $compared ) {
	su_bad_matrix( 'compared no rows' );
}
foreach ( array( 'try' => 'try_text', 'join' => 'join' ) as $family => $name ) {
	$cfg = bws_fold_migration_container( $name );
	foreach ( su_tags( $family ) as $old ) {
		$tags++;
		$new = bws_fold_migrate_slots( $old, $cfg );
		if ( null === $new ) {
			continue;
		}
		$updated++;
		$before  = sr_walk( $family, $old );
		$after   = sr_walk( $family, $new );
		$changed = array();
		foreach ( su_changed( $before, $after ) as $change ) {
			if ( ! sr_excluded( $exclusions, $skipped, $family, $old, $change[0], $before, $after, $new ) ) {
				$changed[] = $change;
			}
		}
		if ( $changed ) {
			$failed++;
			// Only the printed cases are kept: a broken updater fails hundreds of thousands.
			if ( count( $failures ) < 10 ) {
				$failures[] = array( su_show( $name, $old ), su_show( $name, $new ), $changed );
			}
		}
	}
}

sr_report(
	$skipped,
	'slot changes',
	sprintf( '%d tags, %d updated, %d §F1 rows (%.1fs)', $tags, $updated, $compared, microtime( true ) - $t0 ),
	$failures,
	"updating a tag changes no slot's source, read, or bound",
	'comparisons changed a slot',
	$failed
);
