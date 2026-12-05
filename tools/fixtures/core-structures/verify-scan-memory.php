<?php
/**
 * Testbed check that TagConverter::scan()'s memory does not grow with post content (#188).
 *
 * Seeds throwaway draft posts of a probe post type, each about 29 KB and holding one
 * deprecated tag, scans with N and then 2N of them, and checks three things: every probe post
 * is reported, in title order, and the peak memory the second N added is a small fraction of
 * the content it added. A scan that holds every matching post's content at once (and the
 * object-cache copy its row building loads) adds about twice that content; measured on the
 * testbed at 2,000 posts, 136 MB before the fix and 23.6 MB after, with identical rows.
 *
 * WHAT A PASS DOES NOT PROVE. The rows a scan returns still grow with the matching posts (a
 * few KB each, by design); this bounds only the content. Nor does it time the scan.
 *
 * Self-cleaning: the probe posts are deleted on the way out, fatal included, so no reseed.
 *
 * Run (after seed.php):
 *   bin/wp.sh <site> eval-file <mounted-repo>/tools/fixtures/core-structures/verify-scan-memory.php
 *
 * From Windows (wp-cli stays in the wpcli container; docs/testbed.md says why):
 *   wsl.exe -d Ubuntu -- bash -lc 'cd ~/wp-litespeed && bin/wp.sh testbed eval-file \
 *     /plugins/bws-gb-dynamic-tags-extensions/tools/fixtures/core-structures/verify-scan-memory.php'
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

use BWS\DynamicTags\Admin\TagConverter;
use BWS\DynamicTags\MigrationRegistry;

global $wpdb;

$probe_type = 'bws_scan_mem_probe';
$per_step   = 1000;

$cleanup = static function () use ( $wpdb, $probe_type ) {
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->posts} WHERE post_type = %s", $probe_type ) );
};
register_shutdown_function( $cleanup );
$cleanup();

$names = MigrationRegistry::get_deprecated_tag_names();
if ( empty( $names ) ) {
	WP_CLI::error( 'No deprecated tag names are registered, so there is nothing for scan() to find.' );
}
$body = '<!-- wp:paragraph --><p>{{' . $names[0] . '}}</p><!-- /wp:paragraph -->'
	. str_repeat( '<!-- wp:paragraph --><p>' . str_repeat( 'lorem ipsum ', 20 ) . '</p><!-- /wp:paragraph -->', 100 );

$seed = static function ( int $from, int $count ) use ( $wpdb, $probe_type, $body ) {
	for ( $i = $from; $i < $from + $count; $i++ ) {
		$wpdb->insert( $wpdb->posts, array(
			'post_title'            => sprintf( 'scan probe %05d', $i ),
			'post_type'             => $probe_type,
			'post_status'           => 'draft',
			'post_content'          => $body,
			'post_date'             => '2020-01-01 00:00:00',
			'post_date_gmt'         => '2020-01-01 00:00:00',
			'post_modified'         => '2020-01-01 00:00:00',
			'post_modified_gmt'     => '2020-01-01 00:00:00',
			'post_excerpt'          => '',
			'to_ping'               => '',
			'pinged'                => '',
			'post_content_filtered' => '',
		) );
	}
};

// One scan's peak above where it started, and the probe rows it reported.
$measure = static function () use ( $probe_type ) {
	memory_reset_peak_usage();
	$base  = memory_get_usage();
	$rows  = TagConverter::scan();
	$peak  = memory_get_peak_usage() - $base;
	$probe = array_values( array_filter( $rows, static function ( $r ) use ( $probe_type ) {
		return $probe_type === ( $r['post_type'] ?? '' );
	} ) );
	return array( $peak, $probe );
};

$fail  = 0;
$check = static function ( string $label, bool $ok, string $detail ) use ( &$fail ) {
	WP_CLI::log( ( $ok ? '  ok   ' : '  FAIL ' ) . $label . ' — ' . $detail );
	if ( ! $ok ) {
		++$fail;
	}
};

$seed( 0, $per_step );
list( $peak_1, $rows_1 ) = $measure();
$seed( $per_step, $per_step );
list( $peak_2, $rows_2 ) = $measure();

$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s ORDER BY post_title ASC", $probe_type ) );

$check( 'SM1 every probe post is reported', count( $rows_1 ) === $per_step && count( $rows_2 ) === 2 * $per_step, count( $rows_1 ) . ' then ' . count( $rows_2 ) );
$check( 'SM2 in title order', array_map( 'intval', $ids ) === array_column( $rows_2, 'post_id' ), 'post_id sequence against an ORDER BY post_title read' );

$added_content = $per_step * strlen( $body );
$added_peak    = $peak_2 - $peak_1;
$check(
	'SM3 the second ' . $per_step . ' posts add under a quarter of their content to the peak',
	$added_peak < $added_content / 4,
	sprintf( 'peak %.1f MB then %.1f MB, +%.1f MB for %.1f MB of content', $peak_1 / 1048576, $peak_2 / 1048576, $added_peak / 1048576, $added_content / 1048576 )
);

$cleanup();

if ( $fail ) {
	WP_CLI::error( "FAILED — {$fail} check(s)" );
}
WP_CLI::success( 'PASSED — 3 checks' );
