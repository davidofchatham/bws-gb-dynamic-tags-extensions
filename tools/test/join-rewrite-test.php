<?php
/**
 * The Migration Tool rewrite of old {{join}} wire changes no tag's output (FW-120).
 *
 * Generates old tags over the slot-removal grammar, converts each with the two shipped
 * transform callbacks in their registration order (migration-order-test.php pins the order),
 * and resolves every slot before and after through the slot walk bws_join_line() shares:
 * whether it resolves, and if so its source, read, and how many items it can show. The
 * converted wire must also hold no carried form, and a second pass must change nothing.
 *
 * Run:  php tools/test/join-rewrite-test.php
 *
 * @package BWS_Dynamic_Tags
 */

error_reporting( E_ALL & ~E_DEPRECATED );
define( 'ABSPATH', __DIR__ );

require __DIR__ . '/lib-slot-compare.php';
require __DIR__ . '/../../includes/helpers/join-helpers.php';
require __DIR__ . '/../../includes/classes/class-migration-registry.php';
require __DIR__ . '/../../includes/helpers/slot-fold-migrate.php';

use BWS\DynamicTags\MigrationRegistry;

function jr_convert( string $tag ): string {
	return bws_migrate_join_carry( bws_migrate_src_chain_slots( $tag ) );
}

function jr_options( string $tag ): array {
	return MigrationRegistry::parse_tag_string( $tag )[1];
}

$failures = array();
$checked  = 0;

// ── Generated tags ──────────────────────────────────────────────────────────
// Slot A also gets the carried forms with nothing before them, which the removal grammar leaves
// out because the editor never writes them.
$tags = sr_tags();
foreach ( array( 'src(same);key(k1)', 'use(same)', 'src(same;refs,s1);key(k1)', 'src(refs);use(same)' ) as $w1 ) {
	foreach ( sr_slot_alphabet( 2 ) as $w2 ) {
		$tags[] = array( 'A' => $w1, 'B' => $w2 );
	}
}
// A carried step limit of 0 (all), which the shared alphabet leaves out.
foreach ( array( 'src(refs,r1,limit[0])', 'src(terms,t1,limit[0])' ) as $w1 ) {
	foreach ( sr_slot_alphabet( 2 ) as $w2 ) {
		$tags[] = array( 'A' => "{$w1};key(k1)", 'B' => $w2 );
	}
}
// A tag source, fanning and not, over every two-slot tag.
foreach ( sr_slot_alphabet( 1 ) as $w1 ) {
	foreach ( sr_slot_alphabet( 2 ) as $w2 ) {
		$tags[] = array( 'src' => 'refs,office', 'A' => $w1, 'B' => $w2 );
		$tags[] = array( 'src' => 'site', 'A' => $w1, 'B' => $w2 );
	}
}
// Flat wire, with a bare `src` on both sides of the tag-source value test.
foreach ( array( '', 'ref', 'same', 'site', 'current' ) as $src ) {
	foreach ( array( '', 'ref:r1', 'srcTermIn:t1', 'limit:2', 'key:k1' ) as $one ) {
		foreach ( array( 'key:k1', 'use:title' ) as $read ) {
			foreach ( array( '2-key:k2', '2-use:same', '2-src:same|2-key:k2', '2-src:ref|2-key:k2', '2-srcTermIn:t2|2-use:same' ) as $two ) {
				$tags[] = jr_options( '{{join ' . implode( '|', array_filter( array( $src ? "src:{$src}" : '', $one, $read, $two ) ) ) . '}}' );
			}
		}
	}
}

foreach ( $tags as $state ) {
	$old = MigrationRegistry::format_tag_string( 'join', $state );
	$new = jr_convert( $old );
	$now = jr_options( $new );
	$checked++;

	// The walk seeds a sentinel where render seeds the text read's default, which the rewrite
	// writes out, so compare them as the same read.
	$before = array_map(
		static function ( $r ) {
			if ( is_array( $r ) && SR_SEED_READ === ( $r[1] ?? null ) ) {
				$r[1] = bws_use_stripped_default( 'text' );
			}
			return $r;
		},
		sr_walk( 'join', $state )
	);
	$after  = sr_walk( 'join', $now );
	$changed = array();
	foreach ( $before as $n => $was ) {
		$a = null === sr_read( $was ) ? null : $was;
		$b = null === sr_read( $after[ $n ] ) ? null : $after[ $n ];
		if ( $a !== $b ) {
			$changed[] = array( $n, $was, $after[ $n ] );
		}
	}
	// A carried form left in a slot that renders is one the 2.0.0 parse would not read.
	foreach ( $after as $n => $resolved ) {
		$wire = (string) ( $now[ bws_slot_ordinal( $n ) ] ?? '' );
		if ( null !== sr_read( $resolved ) && preg_match( '/\bsame\b|refs\)|refs;|refs,limit/', $wire ) ) {
			$changed[] = array( $n, 'carried form left', $wire );
		}
	}
	if ( jr_convert( $new ) !== $new ) {
		$changed[] = array( 0, 'second pass', jr_convert( $new ) );
	}
	if ( $changed ) {
		$failures[] = array( $old, $new, $changed );
	}
}

// ── Literal wire ────────────────────────────────────────────────────────────
foreach ( array(
	'every carried form is written out'            => array(
		'{{join A:src(refs,r1);key(k1)|B:src(same);use(same)|C:src(refs);key(k3)}}',
		'{{join A:src(refs,r1);key(k1)|B:src(refs,r1);limit(1);key(k1)|C:src(refs,r1);limit(1);key(k3)}}',
	),
	'a `same` with nothing before it drops'        => array(
		'{{join A:src(same);key(k1)|B:key(k2)}}',
		'{{join B:key(k2)}}',
	),
	'unrecognized tokens stay'                     => array(
		'{{join A:src(refs,r1);key(k1)|B:src(same);key(k2);wat;huh(1)}}',
		'{{join A:src(refs,r1);key(k1)|B:src(refs,r1);limit(1);key(k2);wat;huh(1)}}',
	),
	// Red without bws_fold_migrate_join_carry()'s return on a flat slot, which drops B.
	'a slot left in the old form stops the carry rewrite' => array(
		'{{join src:related_post|ref:x|key:a|2-key:b}}',
		'{{join src:related_post|ref:x|key:a|B:src(same);key(b)}}',
	),
	'a bare src beside other stray siblings goes'  => array(
		'{{join src:site|key:zz|A:key(k1)}}',
		'{{join A:key(k1)}}',
	),
	'a tag source with no stray sibling stays'     => array(
		'{{join src:site|A:key(k1)}}',
		'{{join src:site|A:key(k1)}}',
	),
	'a chain tag source beside stray siblings stays' => array(
		'{{join src:refs,office|key:zz|A:key(k1)}}',
		'{{join src:refs,office|A:key(k1)}}',
	),
) as $label => list( $old, $want ) ) {
	$checked++;
	$got = jr_convert( $old );
	if ( $got !== $want ) {
		$failures[] = array( "{$label}: {$old}", $got, array( array( 0, $want, $got ) ) );
	}
}

sr_report(
	array(),
	'tags',
	"{$checked} tags checked",
	$failures,
	'the {{join}} rewrite changes no slot and leaves no carried form',
	'tags rewritten wrong'
);
