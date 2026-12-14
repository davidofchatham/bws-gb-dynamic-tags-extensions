<?php
/**
 * Loads WordPress's own block parser, for the harnesses that require this file.
 *
 * Core is $BWS_WP_CORE_DIR (run-all.sh sets it), else the copy run-all.sh cached for the version
 * the testbed records. It FAILS rather than skips when that is missing: a stand-in parser would
 * test our idea of nesting and malformed comments, not what WordPress does.
 */
$core = getenv( 'BWS_WP_CORE_DIR' );
if ( ! $core ) {
	preg_match( "/'wordpress'\s*=>\s*'([\d.]+)'/", file_get_contents( __DIR__ . '/../fixtures/core-structures/env-versions.php' ), $m );
	// USERPROFILE: PHP started outside Git Bash on Windows has no HOME.
	$core = ( getenv( 'HOME' ) ?: getenv( 'USERPROFILE' ) ) . '/.cache/bws-wp/' . ( $m[1] ?? '' ) . '/wordpress';
}
$inc = rtrim( $core, '/\\' ) . '/wp-includes';
if ( ! is_file( "$inc/class-wp-block-parser.php" ) ) {
	echo "  FAIL the real WP block parser is at {$inc}/class-wp-block-parser.php (run sh tools/test/run-all.sh once, or set BWS_WP_CORE_DIR)\n";
	exit( 1 );
}
require "$inc/class-wp-block-parser.php";
// WP 7.2's parser is built on WP_Block_Processor, which core loads separately.
if ( is_file( "$inc/class-wp-block-processor.php" ) ) {
	require_once "$inc/html-api/class-wp-html-span.php";
	require_once "$inc/class-wp-block-processor.php";
}
