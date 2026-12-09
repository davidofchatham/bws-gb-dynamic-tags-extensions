<?php
/**
 * Standalone harness for bws_with_post_context() (content-helpers.php) — the post-context
 * swap behind a hopped {{content}} or excerpt read (#58, #198).
 *
 * Holds: after the callable returns or throws, $post and every global setup_postdata()
 * writes are back to their ambient values; inside it, the target post is current; the
 * skip paths (no id, target already ambient, missing post) write nothing.
 *
 * Does NOT hold: the stub below writes the globals WP 7.1.5's WP_Query::setup_postdata()
 * declares. A global a later WP adds is invisible here, and so is anything a `the_post`
 * listener writes (the stub fires no action).
 *
 * Requires the REAL file (no WP): every function in it is function_exists-guarded.
 *
 * Run:  php tools/test/post-context-swap-test.php   (exit 0 = pass, 1 = fail)
 *
 * @package BWS_Dynamic_Tags
 */

define( 'ABSPATH', __DIR__ );

$posts = array(
	10 => (object) array( 'ID' => 10, 'post_author' => 'A' ),
	20 => (object) array( 'ID' => 20, 'post_author' => 'B' ),
);
$setup_calls = 0;

function get_post( $id ) {
	return $GLOBALS['posts'][ (int) $id ] ?? null;
}

function get_the_ID() {
	return isset( $GLOBALS['post']->ID ) ? $GLOBALS['post']->ID : false;
}

// Writes what WP 7.1.5's WP_Query::setup_postdata() writes, with values only the target yields.
function setup_postdata( $p ) {
	$GLOBALS['setup_calls']++;
	$GLOBALS['id']           = $p->ID;
	$GLOBALS['authordata']   = 'author-' . $p->post_author;
	$GLOBALS['currentday']   = 'day-' . $p->ID;
	$GLOBALS['currentmonth'] = 'month-' . $p->ID;
	$GLOBALS['page']         = 1;
	$GLOBALS['pages']        = array( 'target-page' );
	$GLOBALS['multipage']    = 0;
	$GLOBALS['more']         = 0;
	$GLOBALS['numpages']     = 1;
	return true;
}

require __DIR__ . '/../../includes/helpers/link-helpers.php';
require __DIR__ . '/../../includes/helpers/content-helpers.php';

$names = array( 'post', 'id', 'authordata', 'currentday', 'currentmonth', 'page', 'pages', 'multipage', 'more', 'numpages' );

// A multi-page ambient post by author A, as a theme loop would leave it.
$ambient = array(
	'post'         => $posts[10],
	'id'           => 10,
	'authordata'   => 'author-A',
	'currentday'   => '09.12.26',
	'currentmonth' => '12',
	'page'         => 2,
	'pages'        => array( 'ambient-1', 'ambient-2' ),
	'multipage'    => 1,
	'more'         => 1,
	'numpages'     => 2,
);

function set_globals( array $values ) {
	foreach ( $values as $name => $value ) {
		$GLOBALS[ $name ] = $value;
	}
}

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

function check_restored( $label, array $expected ) {
	foreach ( $GLOBALS['names'] as $name ) {
		$actual = $GLOBALS[ $name ] ?? null;
		check( "{$label}: \${$name} restored", $actual === $expected[ $name ], 'got ' . var_export( $actual, true ) );
	}
}

// 1. Normal return: the callable sees the target; every global comes back.
set_globals( $ambient );
$seen   = null;
$result = bws_with_post_context( 20, static function () use ( &$seen ) {
	$seen = array( $GLOBALS['post']->ID, $GLOBALS['authordata'], $GLOBALS['id'] );
	return 'value';
} );
check( 'return: callable sees the target post and its author', array( 20, 'author-B', 20 ) === $seen, var_export( $seen, true ) );
check( 'return: callable value passes through', 'value' === $result );
check_restored( 'return', $ambient );

// 2. The callable throws: the finally still restores everything.
set_globals( $ambient );
$thrown = false;
try {
	bws_with_post_context( 20, static function () {
		throw new RuntimeException( 'boom' );
	} );
} catch ( RuntimeException $e ) {
	$thrown = true;
}
check( 'throw: exception propagates', $thrown );
check_restored( 'throw', $ambient );

// 3. No ambient post (a REST or admin render): the globals go back to empty, not to the target.
foreach ( $names as $name ) {
	unset( $GLOBALS[ $name ] );
}
bws_with_post_context( 20, static fn() => null );
check_restored( 'no ambient', array_fill_keys( $names, null ) );

// 4. Skip paths: no setup_postdata() call, no global writes.
foreach ( array( 'target is ambient' => 10, 'no id' => 0, 'missing post' => 99 ) as $label => $target ) {
	set_globals( $ambient );
	$setup_calls = 0;
	bws_with_post_context( $target, static fn() => null );
	check( "skip ({$label}): setup_postdata not called", 0 === $setup_calls, "{$setup_calls} calls" );
	check_restored( "skip ({$label})", $ambient );
}

echo $failures ? "\n{$failures} failure(s)\n" : "\nall passed\n";
exit( $failures ? 1 : 0 );
