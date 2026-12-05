<?php
/**
 * A one-holder lock with an expiry, kept as a row in the options table (#188).
 *
 * WordPress's own add_option() is not a lock: it inserts with ON DUPLICATE KEY UPDATE, so two
 * requests that race both succeed. These two statements are atomic in the database instead:
 * INSERT IGNORE claims a free lock, and the conditional UPDATE takes over an expired one, and
 * in either case exactly one racing request sees an affected row. The row is never read
 * through get_option(), so no object cache can hand back a stale holder.
 *
 * A holder that dies (out of memory, timeout) never releases; its lock frees itself at expiry.
 *
 * @package BWS_Dynamic_Tags
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Take the named lock for `$ttl` seconds.
 *
 * @since Unreleased
 * @param string   $name Option name the lock is stored under.
 * @param int      $ttl  Seconds until the lock expires on its own.
 * @param int|null $now  Current Unix time; null for time(). For tests.
 * @return bool Whether this caller now holds the lock.
 */
function bws_lock_acquire( string $name, int $ttl, ?int $now = null ): bool {
	global $wpdb;

	$now     = $now ?? time();
	$expires = (string) ( $now + $ttl );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	if ( 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, $expires ) ) ) {
		return true;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	return 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND CAST(option_value AS UNSIGNED) <= %d", $expires, $name, $now ) );
}

/**
 * Release the named lock.
 *
 * @since Unreleased
 * @param string $name Option name the lock is stored under.
 */
function bws_lock_release( string $name ): void {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) );
}
