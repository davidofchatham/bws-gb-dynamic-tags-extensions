<?php
/**
 * Standalone harness for bws_with_post_context() (content-helpers.php) — the post-context
 * swap behind a hopped {{content}} or excerpt read (#58, #198).
 *
 * Holds: after the callable or a `the_post` listener returns or throws, $post, every global
 * setup_postdata() writes, and every global BWS_THE_POST_LISTENER_GLOBALS names are back to
 * their ambient values, a global absent before the swap is absent after it, and one that
 * held null holds null again; inside it, the target
 * post is current; the skip paths (no id, target already ambient, missing post) write
 * nothing. Both rows of #214 hold: a product read from an ordinary page leaves $product
 * unset, and a non-product read from a product page leaves the page's product.
 *
 * Does NOT hold: the stub below writes exactly the globals BWS_SETUP_POSTDATA_GLOBALS
 * names, so a global WordPress adds that the constant lacks is invisible here; the
 * post-context globals section of tools/fixtures/core-structures/verify.php compares the
 * constant with the installed WordPress. The stub stands in for WooCommerce's listener by
 * hand (unset $product, set it again for a product), so what the real listener writes is
 * not measured here, and no other listener is modelled.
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
	20 => (object) array( 'ID' => 20, 'post_author' => 'B', 'is_product' => true ),
	30 => (object) array( 'ID' => 30, 'post_author' => 'C' ),
	40 => (object) array( 'ID' => 40, 'post_author' => 'D', 'is_product' => true, 'listener_throws' => true ),
);
$setup_calls = 0;

function get_post( $id ) {
	return $GLOBALS['posts'][ (int) $id ] ?? null;
}

function get_the_ID() {
	return isset( $GLOBALS['post']->ID ) ? $GLOBALS['post']->ID : false;
}

// Writes every global in BWS_SETUP_POSTDATA_GLOBALS, with a value only the target yields,
// then does what WooCommerce's `the_post` listener does: unset $product, set it for a product.
function setup_postdata( $p ) {
	$GLOBALS['setup_calls']++;
	foreach ( BWS_SETUP_POSTDATA_GLOBALS as $name ) {
		$GLOBALS[ $name ] = "{$name}-of-{$p->ID}";
	}
	unset( $GLOBALS['product'] );
	if ( ! empty( $p->is_product ) ) {
		$GLOBALS['product'] = "product-of-{$p->ID}";
	}
	if ( ! empty( $p->listener_throws ) ) {
		throw new RuntimeException( 'listener' );
	}
	return true;
}

require __DIR__ . '/../../includes/helpers/link-helpers.php';
require __DIR__ . '/../../includes/helpers/content-helpers.php';

$names = array_merge( array( 'post' ), BWS_SETUP_POSTDATA_GLOBALS, BWS_THE_POST_LISTENER_GLOBALS );

// An ambient product page as a theme loop would leave it: every global holds a value the target never yields.
$ambient = array( 'post' => $posts[10] );
foreach ( array_merge( BWS_SETUP_POSTDATA_GLOBALS, BWS_THE_POST_LISTENER_GLOBALS ) as $name ) {
	$ambient[ $name ] = "{$name}-of-ambient";
}

// An ordinary page: the same, with no $product at all.
$ordinary = $ambient;
unset( $ordinary['product'] );

// Sets the named globals and unsets every other captured name.
function set_globals( array $values ) {
	foreach ( $GLOBALS['names'] as $name ) {
		unset( $GLOBALS[ $name ] );
	}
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

// A name missing from $expected must be absent from $GLOBALS, not merely null.
function check_restored( $label, array $expected ) {
	foreach ( $GLOBALS['names'] as $name ) {
		if ( ! array_key_exists( $name, $expected ) ) {
			check( "{$label}: \${$name} still absent", ! array_key_exists( $name, $GLOBALS ), 'got ' . var_export( $GLOBALS[ $name ] ?? null, true ) );
			continue;
		}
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
check( 'return: callable sees the target post and its author', array( 20, 'authordata-of-20', 'id-of-20' ) === $seen, var_export( $seen, true ) );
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

// 3. No ambient post (a REST or admin render): the globals go back to absent, not to the target.
set_globals( array() );
bws_with_post_context( 20, static fn() => null );
check_restored( 'no ambient', array() );

// 4. #214 row 1: an ordinary page reads a product; $product does not stay behind.
set_globals( $ordinary );
$seen = 'unread';
bws_with_post_context( 20, static function () use ( &$seen ) {
	$seen = $GLOBALS['product'] ?? null;
} );
check( '#214 ordinary page: callable sees the target product', 'product-of-20' === $seen, var_export( $seen, true ) );
check_restored( '#214 ordinary page', $ordinary );

// 5. #214 row 2: a product page reads a post that is not a product; the page's product comes back.
set_globals( $ambient );
$seen = 'unread';
bws_with_post_context( 30, static function () use ( &$seen ) {
	$seen = array_key_exists( 'product', $GLOBALS );
} );
check( '#214 product page: callable sees no product', false === $seen, var_export( $seen, true ) );
check_restored( '#214 product page', $ambient );

// 6. A `the_post` listener throws after writing: the swap's globals still come back.
set_globals( $ordinary );
$thrown = false;
try {
	bws_with_post_context( 40, static fn() => null );
} catch ( RuntimeException $e ) {
	$thrown = true;
}
check( 'listener throws: exception propagates', $thrown );
check_restored( 'listener throws', $ordinary );

// 7. A global that held null holds null again, not unset.
$with_null            = $ordinary;
$with_null['product'] = null;
set_globals( $with_null );
bws_with_post_context( 20, static fn() => null );
check( 'null global: still set', array_key_exists( 'product', $GLOBALS ) );
check_restored( 'null global', $with_null );

// 8. Skip paths: no setup_postdata() call, no global writes.
foreach ( array( 'target is ambient' => 10, 'no id' => 0, 'missing post' => 99 ) as $label => $target ) {
	set_globals( $ambient );
	$setup_calls = 0;
	bws_with_post_context( $target, static fn() => null );
	check( "skip ({$label}): setup_postdata not called", 0 === $setup_calls, "{$setup_calls} calls" );
	check_restored( "skip ({$label})", $ambient );
}

echo $failures ? "\n{$failures} failure(s)\n" : "\nall passed\n";
exit( $failures ? 1 : 0 );
