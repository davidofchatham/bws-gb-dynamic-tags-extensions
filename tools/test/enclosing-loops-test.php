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
$shifts  = array( 'type' => 'repeater', 'sub_fields' => array( $date ) );
$GLOBALS['stub_definitions'] = array(
	''              => $shifts,
	'team_members'  => $shifts,
	'shifts'        => $shifts,
	'outer.0.inner' => $shifts,
	'duty_log'      => array( 'type' => 'flexible_content', 'layouts' => array( array( 'name' => 'drill', 'sub_fields' => array( $log ) ) ) ),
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

bws_enclosing_loop_enter( '', 'post_meta', null, looper( array( 'meta_key' => 'outer.0.inner' ) ) );
assert_same( 'E6.5 a dot-path repeater name is told nothing', null, row_told( 'post_meta' ) );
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

echo "\n{$count} assertions, {$failures} failures\n";
exit( $failures ? 1 : 0 );
