<?php
/**
 * Standalone harness for the post-context globals comparison used by
 * tools/fixtures/core-structures/verify.php: bws_postdata_written_globals() reads the
 * globals a WP_Query::setup_postdata() body writes, and bws_postdata_globals_diff() compares
 * them with BWS_SETUP_POSTDATA_GLOBALS.
 *
 * Holds: the extractor finds names on a `global` statement (one line or several) and in
 * literal `$GLOBALS['x']` writes (any subscripts, compound operators, increments), ignores
 * `$GLOBALS['x']` reads, comparisons, by-reference passes and computed keys, and
 * the diff reports a name WordPress writes that the constant lacks as `unrestored` and a
 * constant name WordPress no longer writes as `stale`.
 *
 * Does NOT hold: that the installed WordPress's real method parses to the constant's list;
 * the post-context globals section of verify.php measures that on the testbed. The bodies
 * below are written for this harness, not copied from a WordPress release.
 *
 * Requires the REAL files (no WP): the helper is plain PHP, and content-helpers.php guards
 * every function it defines.
 *
 * Run:  php tools/test/post-context-globals-test.php   (exit 0 = pass, 1 = fail)
 *
 * @package BWS_Dynamic_Tags
 */

define( 'ABSPATH', __DIR__ );

require __DIR__ . '/../../includes/helpers/content-helpers.php';
require __DIR__ . '/../fixtures/core-structures/lib-postdata-globals.php';

$failures = 0;

function check( $label, $ok, $detail = '' ) {
	global $failures;
	if ( $ok ) {
		echo "  ok   {$label}\n";
		return;
	}
	$failures++;
	echo "  FAIL {$label}" . ( '' === $detail ? '' : ": {$detail}" ) . "\n";
}

function written( $body ) {
	$names = bws_postdata_written_globals( $body );
	sort( $names );
	return $names;
}

$declared = BWS_SETUP_POSTDATA_GLOBALS;
sort( $declared );

// 1. One-line global statement, the shape WordPress uses today.
$one_line = <<<'PHP'
public function setup_postdata( $post ) {
	global $id, $authordata, $currentday, $currentmonth, $page, $pages, $multipage, $more, $numpages;
	$id = (int) $post->ID;
	return true;
}
PHP;
check( 'one-line global: every name found', $declared === written( $one_line ), var_export( written( $one_line ), true ) );
check( 'one-line global: matches the constant, no difference', array() === array_filter( bws_postdata_globals_diff( BWS_SETUP_POSTDATA_GLOBALS, bws_postdata_written_globals( $one_line ) ) ) );

// 2. A global statement split over lines, with a second statement.
$multi = <<<'PHP'
public function setup_postdata( $post ) {
	global $id,
		$authordata;
	global $more;
}
PHP;
check( 'multi-line and repeated global statements: all names found', array( 'authordata', 'id', 'more' ) === written( $multi ), var_export( written( $multi ), true ) );

// 3. A new global on the line: reported as unrestored.
$added = str_replace( '$numpages;', '$numpages, $newglobal;', $one_line );
$diff  = bws_postdata_globals_diff( BWS_SETUP_POSTDATA_GLOBALS, bws_postdata_written_globals( $added ) );
check( 'added global: unrestored names it', array( 'newglobal' ) === $diff['unrestored'], var_export( $diff, true ) );
check( 'added global: nothing stale', array() === $diff['stale'] );

// 4. A global WordPress dropped: reported as stale.
$dropped = str_replace( ', $numpages;', ';', $one_line );
$diff    = bws_postdata_globals_diff( BWS_SETUP_POSTDATA_GLOBALS, bws_postdata_written_globals( $dropped ) );
check( 'dropped global: stale names it', array( 'numpages' ) === $diff['stale'], var_export( $diff, true ) );
check( 'dropped global: nothing unrestored', array() === $diff['unrestored'] );

// 5. $GLOBALS writes count; reads and comparisons do not.
$globals_body = <<<'PHP'
public function setup_postdata( $post ) {
	$GLOBALS['assigned'] = 1;
	$GLOBALS["double"] .= 'x';
	$GLOBALS['counted']++;
	$read = $GLOBALS['read_only'];
	if ( $GLOBALS['compared'] == 1 ) {
		return false;
	}
	if ( $GLOBALS['identical'] === 1 ) {
		return false;
	}
	if ( $GLOBALS['bigger'] >= 1 ) {
		return false;
	}
}
PHP;
check( 'GLOBALS: assignments counted, reads and comparisons not', array( 'assigned', 'counted', 'double' ) === written( $globals_body ), var_export( written( $globals_body ), true ) );

// 5b. Further subscripts, compound operators and a prefix increment count. A by-reference pass
// and a computed key are not seen, and the lib's header says so.
$more_body = <<<'PHP'
public function setup_postdata( $post ) {
	$GLOBALS['pushed'][] = 1;
	$GLOBALS['keyed']['k'] = 1;
	$GLOBALS['minus'] -= 1;
	++$GLOBALS['prefixed'];
	foo( $GLOBALS['byref'] );
	$GLOBALS[ $computed ] = 1;
}
PHP;
check( 'GLOBALS: subscripts, compound ops and prefix increment counted', array( 'keyed', 'minus', 'prefixed', 'pushed' ) === written( $more_body ), var_export( written( $more_body ), true ) );
check( 'GLOBALS: by-reference pass and computed key not seen', ! in_array( 'byref', written( $more_body ), true ) && 4 === count( written( $more_body ) ) );

// 5c. `post` is restored by the function itself, so a WordPress that wrote it is not a leak.
$diff = bws_postdata_globals_diff( array( 'id' ), array( 'id', 'post' ) );
check( 'post: never unrestored', array() === $diff['unrestored'], var_export( $diff, true ) );

// 6. A body with nothing found is an empty list, never a pass by omission: the diff then names
// every constant entry as stale.
$empty = bws_postdata_written_globals( 'public function setup_postdata( $post ) { return true; }' );
check( 'no globals found: empty list', array() === $empty );
$diff = bws_postdata_globals_diff( BWS_SETUP_POSTDATA_GLOBALS, $empty );
check( 'no globals found: whole constant reads as stale', count( BWS_SETUP_POSTDATA_GLOBALS ) === count( $diff['stale'] ) );

echo $failures ? "\n{$failures} failure(s)\n" : "\nall passed\n";
exit( $failures ? 1 : 0 );
