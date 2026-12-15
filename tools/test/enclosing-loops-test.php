<?php
/**
 * Pure harness: the enclosing-loops record and what a repeater row is told from it, its
 * sub-field definitions (includes/helpers/enclosing-loops.php).
 *
 * Drives the two filter callbacks with constructed Looper blocks, the way GB core calls
 * `generateblocks_looper_render_loop_items`, and asserts what a row inside would be told.
 *
 * Run: php tools/test/enclosing-loops-test.php
 */

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['stub_the_id'] = 0;
function get_the_ID() {
	return $GLOBALS['stub_the_id'];
}
function absint( $v ) {
	return abs( (int) $v );
}

// The field-object lookup, stubbed: it answers by repeater name and records each question.
$GLOBALS['stub_definitions'] = array();
$GLOBALS['stub_lookups']     = array();
function bws_acf_source_field_object( array $source, string $key ): ?array {
	$GLOBALS['stub_lookups'][] = array( $source, $key );
	return $GLOBALS['stub_definitions'][ $key ] ?? null;
}

require __DIR__ . '/../../includes/helpers/traversal-pipeline.php';
require __DIR__ . '/../../includes/helpers/enclosing-loops.php';

$failures = 0;
$count    = 0;

function assert_same( string $label, $expected, $actual ): void {
	global $failures, $count;
	$count++;
	if ( $expected === $actual ) {
		echo "  ok   {$label}\n";
		return;
	}
	$failures++;
	echo "  FAIL {$label}\n";
	echo '         expected: ' . var_export( $expected, true ) . "\n";
	echo '         actual:   ' . var_export( $actual, true ) . "\n";
}

/** A Looper block whose context carries the Query's settings, as GB core hands it. */
function looper( array $query ) {
	$b          = new stdClass();
	$b->context = array( 'generateblocks/queryData' => array( 'args' => $query ) );
	return $b;
}

/** What a row of the innermost loop is told, given its block's query type. */
function row_told( $query_type, array $row = array() ) {
	return bws_loop_row_fields( bws_innermost_enclosing_loop(), $query_type, $row );
}

// Every repeater this file names has a definition, so a refusal below is the guard's own.
$date    = array( 'name' => 'shift_date', 'type' => 'date_picker', 'return_format' => 'd/m/Y' );
$log     = array( 'name' => 'log_date', 'type' => 'date_picker', 'return_format' => 'Y.m.d' );
$team    = array( 'name' => 'shift_team', 'type' => 'taxonomy' );
$shifts  = array( 'type' => 'repeater', 'sub_fields' => array( $date ) );
$inner   = array( 'name' => 'shifts', 'type' => 'repeater', 'sub_fields' => array( $date, $team ) );
$member  = array( 'name' => 'member', 'type' => 'text' );
$flex    = array( 'type' => 'flexible_content', 'layouts' => array( array( 'name' => 'drill', 'sub_fields' => array( $log ) ) ) );
$GLOBALS['stub_definitions'] = array(
	''             => $shifts,
	'team_members' => $shifts,
	'shifts'       => $shifts,
	'duty_log'     => $flex,
	'duty_roster'  => array( 'type' => 'repeater', 'sub_fields' => array( $member, $inner ) ),
	'grp'          => array( 'type' => 'group', 'sub_fields' => array( array( 'name' => 'rep', 'type' => 'repeater', 'sub_fields' => array( $date, $team ) ), $member ) ),
	'flexgrp'      => array( 'type' => 'group', 'sub_fields' => array( array_merge( $flex, array( 'name' => 'flex' ) ) ) ),
);

echo "\n=== E1 - one post_meta loop ===\n";

bws_enclosing_loops( array() );
$GLOBALS['stub_the_id'] = 42;
assert_same( 'E1.1 enter returns the output untouched', 'OUT', bws_enclosing_loop_enter( 'OUT', 'post_meta', array(), looper( array( 'meta_key' => 'team_members', 'meta_key_id' => '' ) ) ) );
assert_same( 'E1.2 empty meta_key_id is the current post at the moment the loop starts', 42, bws_innermost_enclosing_loop()['parent']['id'] );
$GLOBALS['stub_the_id'] = 99;
assert_same( 'E1.3 the parent is fixed at enter, not re-read afterwards', 42, bws_innermost_enclosing_loop()['parent']['id'] );
assert_same( 'E1.4 leave returns the output untouched', 'OUT', bws_enclosing_loop_leave( 'OUT', 'post_meta' ) );
assert_same( 'E1.5 after leave, nothing encloses', null, bws_innermost_enclosing_loop() );
assert_same( 'E1.6 a row with no enclosing loop is told nothing', null, row_told( 'post_meta' ) );

echo "\n=== E2 - meta_key_id resolution ===\n";

$GLOBALS['stub_the_id'] = 7;
foreach ( array( 'current' => 'current', 'null' => null, '0' => '0', 'int 0' => 0 ) as $label => $target ) {
	$e = bws_enclosing_loop_entry( 'post_meta', array( 'meta_key' => 'r', 'meta_key_id' => $target ), 7 );
	assert_same( "E2 {$label} means the current post", 7, $e['parent']['id'] );
}
assert_same( 'E2 a missing key means the current post', 7, bws_enclosing_loop_entry( 'post_meta', array( 'meta_key' => 'r' ), 7 )['parent']['id'] );
assert_same( 'E2 a numeric string names that post', 900036, bws_enclosing_loop_entry( 'post_meta', array( 'meta_key' => 'r', 'meta_key_id' => '900036' ), 7 )['parent']['id'] );
assert_same( 'E2 no current post records 0', 0, bws_enclosing_loop_entry( 'post_meta', array( 'meta_key' => 'r' ), 0 )['parent']['id'] );

echo "\n=== E3 - option loops ===\n";

assert_same(
	'E3.1 an option loop lives on the site; the entry records nothing about row positions',
	array( 'type' => 'option', 'repeater' => 'site_rows', 'parent' => array( 'kind' => 'site', 'id' => 0 ) ),
	bws_enclosing_loop_entry( 'option', array( 'meta_key' => 'site_rows', 'offset' => '1' ), 7 )
);

echo "\n=== E4 - nesting: the innermost is the last entry, and leave restores the outer ===\n";

bws_enclosing_loops( array() );
$GLOBALS['stub_the_id'] = 10;
bws_enclosing_loop_enter( '', 'post_meta', null, looper( array( 'meta_key' => 'outer' ) ) );
bws_enclosing_loop_enter( '', 'option', null, looper( array( 'meta_key' => 'inner' ) ) );
assert_same( 'E4.1 inside both, the inner loop answers', 'inner', bws_innermost_enclosing_loop()['repeater'] );
bws_enclosing_loop_leave( '', 'option' );
assert_same( 'E4.2 after the inner leaves, the outer answers again', 'outer', bws_innermost_enclosing_loop()['repeater'] );
bws_enclosing_loop_leave( '', 'post_meta' );
assert_same( 'E4.3 balanced', array(), bws_enclosing_loops() );

echo "\n=== E5 - other loop types record nothing and remove nothing ===\n";

bws_enclosing_loops( array() );
bws_enclosing_loop_enter( '', 'post_meta', null, looper( array( 'meta_key' => 'outer' ) ) );
foreach ( array( 'WP_Query', 'WP_Term_Query', 'WP_User_Query', 'WooCommerce', null, '' ) as $t ) {
	$label = var_export( $t, true );
	bws_enclosing_loop_enter( '', $t, null, looper( array( 'meta_key' => 'x' ) ) );
	assert_same( "E5 enter {$label} records nothing", 1, count( bws_enclosing_loops() ) );
	bws_enclosing_loop_leave( '', $t );
	assert_same( "E5 leave {$label} leaves the outer entry in place", 1, count( bws_enclosing_loops() ) );
}
bws_enclosing_loop_leave( '', 'post_meta' );
assert_same( 'E5 a block with no query settings records a nameless entry', '', bws_enclosing_loop_entry( 'post_meta', array(), 1 )['repeater'] );

echo "\n=== E6 - the guard ===\n";

bws_enclosing_loops( array() );
bws_enclosing_loop_enter( '', 'post_meta', null, looper( array( 'meta_key' => 'team_members' ) ) );
assert_same( 'E6.1 a matching entry hands its fields on', array( 'shift_date' => $date ), row_told( 'post_meta' ) );
assert_same( 'E6.2 a row whose queryType differs from the entry (another loop nested inside) is told nothing', null, row_told( 'WP_Query' ) );
assert_same( 'E6.3 a type mismatch between the two repeater types is told nothing', null, row_told( 'option' ) );
assert_same( 'E6.4 a row with no queryType is told nothing', null, row_told( null ) );
bws_enclosing_loop_leave( '', 'post_meta' );

bws_enclosing_loop_enter( '', 'post_meta', null, looper( array( 'meta_key' => 'duty_roster.0.shifts' ) ) );
assert_same( 'E6.5 a dot path with a 0 segment is told nothing', null, row_told( 'post_meta' ) );
bws_enclosing_loop_leave( '', 'post_meta' );

bws_enclosing_loop_enter( '', 'post_meta', null, looper( array() ) );
assert_same( 'E6.6 a nameless repeater is told nothing', null, row_told( 'post_meta' ) );
bws_enclosing_loop_leave( '', 'post_meta' );

assert_same( 'E6.7 a non-repeater entry handed in directly is told nothing', null, bws_loop_row_fields( array( 'type' => 'WP_Query', 'repeater' => 'x', 'definition' => $shifts ), 'WP_Query', array() ) );

echo "\n=== E7 - the repeater's definition: looked up once per loop, handed onto each row ===\n";

$GLOBALS['stub_the_id'] = 42;
bws_enclosing_loops( array() );
$GLOBALS['stub_lookups'] = array();
bws_enclosing_loop_enter( '', 'post_meta', null, looper( array( 'meta_key' => 'shifts' ) ) );
row_told( 'post_meta' );
row_told( 'post_meta' );
assert_same( 'E7.1 one lookup per loop, on the loop\'s parent, however many rows ask', array( array( array( 'kind' => 'post', 'id' => 42 ), 'shifts' ) ), $GLOBALS['stub_lookups'] );
bws_enclosing_loop_leave( '', 'post_meta' );

$GLOBALS['stub_lookups'] = array();
bws_enclosing_loop_enter( '', 'option', null, looper( array( 'meta_key' => 'shifts' ) ) );
assert_same( 'E7.2 an option loop asks the site', array( 'kind' => 'site', 'id' => 0 ), $GLOBALS['stub_lookups'][0][0] );
bws_enclosing_loop_leave( '', 'option' );

bws_enclosing_loop_enter( '', 'post_meta', null, looper( array( 'meta_key' => 'duty_log' ) ) );
assert_same( 'E7.3 a Flexible Content row takes its own layout\'s fields', array( 'log_date' => $log ), row_told( 'post_meta', array( 'acf_fc_layout' => 'drill' ) ) );
bws_enclosing_loop_leave( '', 'post_meta' );

bws_enclosing_loop_enter( '', 'post_meta', null, looper( array( 'meta_key' => 'unknown_field' ) ) );
assert_same( 'E7.4 no definition is told nothing', null, row_told( 'post_meta' ) );
bws_enclosing_loop_leave( '', 'post_meta' );

assert_same( 'E7.5 the entry builder looks nothing up', false, array_key_exists( 'definition', bws_enclosing_loop_entry( 'post_meta', array( 'meta_key' => 'shifts' ), 42 ) ) );

echo "\n=== E8 - a dot-path repeater name: walked through the definitions ===\n";

// The walk answers only for a path it can prove names the field Pro's loop reads (outer.N.inner
// with N >= 1, or a repeater inside a group); every other path is told nothing. The cases
// below that Pro loops as a DIFFERENT field are measured on matrix-loop-rows §LR9.
$inner_fields = array( 'shift_date' => $date, 'shift_team' => $team );
$GLOBALS['stub_the_id'] = 42;
foreach ( array(
	'E8.1 a repeater in a repeater row' => 'duty_roster.1.shifts',
	'E8.2 any positive index'           => 'duty_roster.12.shifts',
	'E8.3 spaces around segments'       => ' duty_roster . 1 . shifts ',
	'E8.3b a newline around a segment'  => "duty_roster.1\n.shifts",
) as $label => $path ) {
	bws_enclosing_loops( array() );
	bws_enclosing_loop_enter( '', 'post_meta', null, looper( array( 'meta_key' => $path ) ) );
	assert_same( $label, $inner_fields, row_told( 'post_meta' ) );
	bws_enclosing_loop_leave( '', 'post_meta' );
}

bws_enclosing_loops( array() );
bws_enclosing_loop_enter( '', 'post_meta', null, looper( array( 'meta_key' => 'grp.rep' ) ) );
assert_same( 'E8.4 a repeater in a group, no index', $inner_fields, row_told( 'post_meta' ) );
bws_enclosing_loop_leave( '', 'post_meta' );

$GLOBALS['stub_lookups'] = array();
bws_enclosing_loop_enter( '', 'post_meta', null, looper( array( 'meta_key' => 'duty_roster.1.shifts' ) ) );
assert_same( 'E8.5 one lookup, for the first segment on the loop\'s parent; the rest is walked', array( array( array( 'kind' => 'post', 'id' => 42 ), 'duty_roster' ) ), $GLOBALS['stub_lookups'] );
assert_same( 'E8.6 the entry keeps the path as written', 'duty_roster.1.shifts', bws_innermost_enclosing_loop()['repeater'] );
bws_enclosing_loop_leave( '', 'post_meta' );

$GLOBALS['stub_lookups'] = array();
bws_enclosing_loop_enter( '', 'option', null, looper( array( 'meta_key' => 'duty_roster.1.shifts' ) ) );
assert_same( 'E8.7 an option loop walks the same way, asking the site', array( 'kind' => 'site', 'id' => 0 ), $GLOBALS['stub_lookups'][0][0] );
assert_same( 'E8.8 and its rows are told the inner fields', $inner_fields, row_told( 'option' ) );
bws_enclosing_loop_leave( '', 'option' );

foreach ( array(
	'E8.9 a 0 index (Pro loops the outer rows)'        => 'duty_roster.0.shifts',
	'E8.10 a zero-padded index'                         => 'duty_roster.01.shifts',
	'E8.11 a negative index'                            => 'duty_roster.-1.shifts',
	'E8.12 an empty segment'                            => 'duty_roster..shifts',
	'E8.13 a trailing dot'                              => 'duty_roster.1.shifts.',
	'E8.14 no index on a repeater'                      => 'duty_roster.shifts',
	'E8.15 a name that is not a sub-field'              => 'duty_roster.1.nope',
	'E8.16 a path that ends on an index'                => 'duty_roster.1',
	'E8.17 a trailing index after the repeater'         => 'duty_roster.1.shifts.1',
	'E8.18 a path that ends on a non-repeater'          => 'duty_roster.1.member',
	'E8.19 an index straight after a group'             => 'grp.1.rep',
	'E8.20 a name that is not in the group'             => 'grp.nope',
	'E8.21 a flexible-content field in the path'        => 'flexgrp.flex',
	'E8.22 an unknown first field'                      => 'unknown.1.shifts',
	'E8.23 a name that is not in a group\'s repeater row' => 'grp.rep.1.nope',
) as $label => $path ) {
	bws_enclosing_loops( array() );
	bws_enclosing_loop_enter( '', 'post_meta', null, looper( array( 'meta_key' => $path ) ) );
	assert_same( "{$label} is told nothing", null, row_told( 'post_meta' ) );
	bws_enclosing_loop_leave( '', 'post_meta' );
}

bws_enclosing_loops( array() );
bws_enclosing_loop_enter( '', 'post_meta', null, looper( array( 'meta_key' => ' shifts ' ) ) );
assert_same( 'E8.24 a plain name is trimmed too, as GB trims the first segment of any key', array( 'shift_date' => $date ), row_told( 'post_meta' ) );
bws_enclosing_loop_leave( '', 'post_meta' );

echo "\n{$count} assertions, {$failures} failures\n";
exit( $failures ? 1 : 0 );
