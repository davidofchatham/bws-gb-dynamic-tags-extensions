<?php
/**
 * Testbed check that the upgrade rebuild runs under its lock (#188).
 *
 * Drives bws_dynamic_tags_rebuild_allowlist_on_upgrade() against the real options table in
 * four states, and reads every result straight from the database, never through get_option():
 *
 *   UL1 version cleared, lock free     -> rebuilds, stamps the version, leaves no lock.
 *   UL2 version already stamped        -> skips the rebuild, leaves no lock.
 *   UL3 lock held and unexpired        -> skips the rebuild, version stays unstamped, lock untouched.
 *   UL4 lock held but expired          -> takes it over, rebuilds, stamps, leaves no lock.
 *
 * "Rebuilt" is read off the allowlist option, which the rebuild writes and this file deletes
 * first. A rebuild also reconciles the pattern cache, exactly as any upgrade on this site does.
 *
 * WHAT A PASS DOES NOT PROVE. That two requests racing for the lock get one winner: each case
 * here is one request. tools/test/upgrade-lock-test.php covers the lock's logic, and MySQL's
 * INSERT IGNORE and conditional UPDATE are what make it atomic.
 *
 * Self-cleaning: the version, the allowlist and the lock row are put back on the way out,
 * fatal included, so no reseed.
 *
 * Run (after seed.php):
 *   bin/wp.sh <site> eval-file <mounted-repo>/tools/fixtures/core-structures/verify-upgrade-lock.php
 *
 * From Windows (wp-cli stays in the wpcli container; docs/testbed.md says why):
 *   wsl.exe -d Ubuntu -- bash -lc 'cd ~/wp-litespeed && bin/wp.sh testbed eval-file \
 *     /plugins/bws-gb-dynamic-tags-extensions/tools/fixtures/core-structures/verify-upgrade-lock.php'
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

use BWS\DynamicTags\Admin\TagConverter;

global $wpdb;

$lock      = 'bws_dynamic_tags_upgrade_lock';
$version   = 'bws_dynamic_tags_installed_version';
$allowlist = TagConverter::ALLOWLIST_OPTION_NAME;

// One option's stored value, or null when the row is absent.
$raw = static function ( string $name ) use ( $wpdb ) {
	return $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
};
// Deleted behind WordPress's back, so every options cache goes too: update_option() compares
// against the cached value and writes nothing when they match.
$drop = static function ( string $name ) use ( $wpdb ) {
	$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) );
	wp_cache_delete( $name, 'options' );
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( 'notoptions', 'options' );
};

$saved   = array();
$restore = static function () use ( &$saved, $wpdb, $drop ) {
	foreach ( $saved as $name => $row ) {
		$drop( $name );
		if ( null !== $row ) {
			$wpdb->insert( $wpdb->options, $row );
		}
	}
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( 'notoptions', 'options' );
};
foreach ( array( $lock, $version, $allowlist ) as $name ) {
	$saved[ $name ] = $wpdb->get_row( $wpdb->prepare( "SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name = %s", $name ), ARRAY_A );
}
register_shutdown_function( $restore );

$pass  = 0;
$fail  = 0;
$check = static function ( string $label, bool $ok, string $detail ) use ( &$pass, &$fail ) {
	WP_CLI::log( ( $ok ? '  ok   ' : '  FAIL ' ) . $label . ' — ' . $detail );
	$ok ? ++$pass : ++$fail;
};
$state = static function () use ( $raw, $lock, $version, $allowlist ) {
	return sprintf( 'version %s, rebuilt %s, lock %s', var_export( $raw( $version ), true ), null === $raw( $allowlist ) ? 'no' : 'yes', var_export( $raw( $lock ), true ) );
};

// UL1
$drop( $lock );
$drop( $version );
$drop( $allowlist );
bws_dynamic_tags_rebuild_allowlist_on_upgrade();
$check( 'UL1 version cleared: rebuilds, stamps, releases', BWS_DYNAMIC_TAGS_VERSION === $raw( $version ) && null !== $raw( $allowlist ) && null === $raw( $lock ), $state() );

// UL2
$drop( $allowlist );
bws_dynamic_tags_rebuild_allowlist_on_upgrade();
$check( 'UL2 version stamped: skips, releases', null === $raw( $allowlist ) && null === $raw( $lock ), $state() );

// UL3
update_option( $version, 'bws-verify-stale', false );
bws_lock_acquire( $lock, 600 );
$held = $raw( $lock );
bws_dynamic_tags_rebuild_allowlist_on_upgrade();
$check( 'UL3 lock held: skips, version unstamped, lock untouched', 'bws-verify-stale' === $raw( $version ) && null === $raw( $allowlist ) && $held === $raw( $lock ), $state() );

// UL4
$wpdb->update( $wpdb->options, array( 'option_value' => (string) ( time() - 1 ) ), array( 'option_name' => $lock ) );
bws_dynamic_tags_rebuild_allowlist_on_upgrade();
$check( 'UL4 lock expired: takes over, rebuilds, stamps, releases', BWS_DYNAMIC_TAGS_VERSION === $raw( $version ) && null !== $raw( $allowlist ) && null === $raw( $lock ), $state() );

$restore();

if ( $fail ) {
	WP_CLI::error( sprintf( 'FAILED — %d of %d', $fail, $pass + $fail ) );
}
WP_CLI::success( sprintf( 'PASSED — %d checks', $pass ) );
