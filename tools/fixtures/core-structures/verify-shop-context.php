<?php
/**
 * Testbed check that a bare tag on a page assigned to a post type archive reads that page (#219).
 *
 * The testbed's WooCommerce Shop page is that shape: WordPress marks the request a post type
 * archive while the queried object is the page. The pure harnesses inject the ambient signals,
 * so they cannot see bws_capture_ambient_signals() decide; this script boots the real main
 * query at /shop/ and renders through the real seam.
 *
 * It aborts, and does not pass, when its control cannot tell the answers apart: the main
 * query's first row (what a bare tag read before the fix) must be a product whose title is not
 * the page's, or every assertion below would agree with a leak.
 *
 * REVERT THAT TURNS IT RED: remove the `$qo instanceof WP_Post` branch of
 * bws_capture_ambient_signals() and the factory step that reads it (the whole of #219's code
 * change). Measured: `{{title}}` and `{{text use:title}}` then print the first product, and
 * `{{permalink}}` its URL, all three assertions failing.
 *
 * WHAT A PASS DOES NOT PROVE. The branch that refuses a queried object which is neither a post
 * type nor a post is not reached: no real archive of that shape is known.
 *
 * Needs --url, because the main query must be the shop's. Reads only; no reseed.
 * Run (the Shop page is in the testbed base, so no seed is needed):
 *   bin/wp.sh <site> eval-file <mounted-repo>/tools/fixtures/core-structures/verify-shop-context.php \
 *     --url=https://<site-domain>/shop/
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

$fail  = 0;
$check = function ( $label, $ok, $detail = '' ) use ( &$fail ) {
	printf( "[%s] %s%s\n", $ok ? 'PASS' : 'FAIL', $label, '' !== $detail ? " — {$detail}" : '' );
	if ( ! $ok ) {
		$fail++;
	}
};

wp(); // real main query from --url

$shop_id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0;
$qo      = get_queried_object();
$first   = $GLOBALS['post'] ?? null;

// Context gate, so a missing --url or a site with no shop page does not read as a code failure.
if ( $shop_id <= 0 || ! $qo instanceof WP_Post || (int) $qo->ID !== $shop_id || ! is_post_type_archive() ) {
	printf(
		"ABORT — not the shop page as a post type archive (shop page id: %s, queried object: %s, post type archive: %s).\n"
		. "Run with --url=https://<site-domain>/shop/ on a site whose WooCommerce shop page is a page.\n",
		var_export( $shop_id, true ),
		is_object( $qo ) ? get_class( $qo ) . ( isset( $qo->ID ) ? ' #' . $qo->ID : '' ) : var_export( $qo, true ),
		var_export( is_post_type_archive(), true )
	);
	exit( 2 );
}

// Control: the first row of the main query is a product with another title, so a leak reads differently.
if ( ! $first instanceof WP_Post || (int) $first->ID === $shop_id || get_the_title( $first ) === get_the_title( $shop_id ) ) {
	printf(
		"ABORT — the control cannot tell a leak from the page (first row: %s). The testbed needs at least one published product.\n",
		$first instanceof WP_Post ? '#' . $first->ID . ' ' . get_the_title( $first ) : var_export( $first, true )
	);
	exit( 2 );
}
$check( 'control: the first row of the main query is another post than the shop page', true, '#' . $first->ID . ' ' . get_the_title( $first ) );

$instance          = new stdClass();
$instance->context = array();
$page_title        = get_the_title( $shop_id );

foreach ( array(
	'{{title}}'          => $page_title,
	'{{text use:title}}' => $page_title,
	'{{permalink}}'      => get_permalink( $shop_id ),
) as $tag => $expected ) {
	$out = (string) GenerateBlocks_Register_Dynamic_Tag::replace_tags( $tag, array(), $instance );
	$check( "{$tag} on /shop/ reads the shop page", $out === $expected, 'out=' . var_export( $out, true ) . ' expected=' . var_export( $expected, true ) );
}

echo $fail ? "\nVERIFY FAILED ({$fail})\n" : "\nVERIFY PASSED\n";
exit( $fail ? 1 : 0 );
