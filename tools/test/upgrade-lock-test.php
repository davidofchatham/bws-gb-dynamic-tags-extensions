<?php
/**
 * Standalone unit harness for the expiring lock in includes/helpers/upgrade-lock.php (#188).
 *
 * Requires the real file. $wpdb is a fake that keeps one options table in an array and gives
 * the two statements the lock sends their MySQL meaning: INSERT IGNORE affects a row only when
 * the name is free, and the conditional UPDATE only when the stored expiry has passed.
 *
 * WHAT A PASS HERE DOES NOT PROVE. That MySQL makes those statements atomic between racing
 * requests (the fake is single-threaded), or that the upgrade trigger takes the lock. The second
 * is tools/fixtures/core-structures/verify-upgrade-lock.php's; the first nothing here runs.
 *
 * Run:  php tools/test/upgrade-lock-test.php   (exit 0 = pass, 1 = fail)
 *
 * @package BWS_Dynamic_Tags
 */

error_reporting( E_ALL );

define( 'ABSPATH', __DIR__ );

final class BWS_Fake_Lock_Wpdb {
	public $options = 'wp_options';
	public $rows    = array();

	public function prepare( string $sql, ...$args ): array {
		return array( $sql, $args );
	}

	public function query( array $prepared ): int {
		list( $sql, $args ) = $prepared;
		if ( 0 === strpos( $sql, 'INSERT IGNORE' ) ) {
			list( $name, $value ) = $args;
			if ( isset( $this->rows[ $name ] ) ) {
				return 0;
			}
			$this->rows[ $name ] = $value;
			return 1;
		}
		if ( 0 === strpos( $sql, 'UPDATE' ) ) {
			list( $value, $name, $now ) = $args;
			if ( ! isset( $this->rows[ $name ] ) || (int) $this->rows[ $name ] > $now ) {
				return 0;
			}
			$this->rows[ $name ] = $value;
			return 1;
		}
		throw new RuntimeException( 'unexpected SQL: ' . $sql );
	}

	public function delete( string $table, array $where ): int {
		$had = isset( $this->rows[ $where['option_name'] ] );
		unset( $this->rows[ $where['option_name'] ] );
		return $had ? 1 : 0;
	}
}

$GLOBALS['wpdb'] = new BWS_Fake_Lock_Wpdb();

require dirname( __DIR__, 2 ) . '/includes/helpers/upgrade-lock.php';

$fail = 0;
function bws_lock_check( string $id, bool $ok ): void {
	global $fail;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $id . "\n";
	if ( ! $ok ) {
		++$fail;
	}
}

$n = 'bws_test_lock';

// L1: a free lock is taken.
bws_lock_check( 'L1 free lock acquired', bws_lock_acquire( $n, 600, 1000 ) );

// L2: a held, unexpired lock is refused, and the refusal does not move its expiry.
bws_lock_check( 'L2 held lock refused', ! bws_lock_acquire( $n, 600, 1599 ) );
bws_lock_check( 'L2 expiry unchanged', '1600' === $GLOBALS['wpdb']->rows[ $n ] );

// L3: a holder that never released (a fatal) loses the lock at expiry, to exactly one taker.
bws_lock_check( 'L3 expired lock taken over', bws_lock_acquire( $n, 600, 1600 ) );
bws_lock_check( 'L3 new expiry written', '2200' === $GLOBALS['wpdb']->rows[ $n ] );
bws_lock_check( 'L3 second taker refused', ! bws_lock_acquire( $n, 600, 1600 ) );

// L4: released means free again at once.
bws_lock_release( $n );
bws_lock_check( 'L4 released lock row gone', ! isset( $GLOBALS['wpdb']->rows[ $n ] ) );
bws_lock_check( 'L4 reacquired after release', bws_lock_acquire( $n, 600, 1601 ) );

// L5: locks are per name.
bws_lock_check( 'L5 other name independent', bws_lock_acquire( 'bws_other_lock', 600, 1601 ) );

echo $fail ? "\n{$fail} FAILED\n" : "\nALL PASSED\n";
exit( $fail ? 1 : 0 );
