<?php
/**
 * The tag string preview page shows real wire: every {{join}} and {{table}} line it labels Current
 * or Legacy parses, with the shipped slot parser, as slots that read something and carry nothing
 * a slot does not support. An unbuilt spelling belongs on a Preview line.
 *
 * Does not prove the line renders, or that its option order is the editor's.
 *
 * Run: php tools/test/preview-wire-test.php
 */

define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../../includes/helpers/serialization-order.php';
require __DIR__ . '/../../includes/helpers/slot-fold.php';

// Parsed by name, so the parser keeps them; a join slot or table column does not act on them.
const UNBUILT_OPTS = array( 'linkTo', 'linkKey', 'newTab', 'fallback', 'as', 'format', 'timeKey', 'startKey', 'startTimeKey', 'endKey', 'endTimeKey' );

$lines = json_decode( (string) shell_exec( 'node ' . escapeshellarg( __DIR__ . '/preview-wire-dump.js' ) ), true );
$bad   = array();
$slots = 0;

foreach ( (array) $lines as $line ) {
	preg_match( '/^\{\{(join|table)\s*(.*)\}\}$/s', $line['str'], $m );
	$first = true;
	foreach ( explode( '|', $m[2] ) as $option ) {
		if ( ! preg_match( '/^([A-Z]+):(.*)$/s', $option, $s ) ) {
			continue;
		}
		$slot = bws_fold_parse_slot( $s[2], $m[1] );
		++$slots;
		$why = array();
		if ( isset( $slot['error'] ) ) {
			$why[] = 'does not parse';
		} else {
			// A table column with a header and no read is shipped: its cells are empty.
			if ( null === $slot['read'] && ! ( 'table' === $m[1] && null !== $slot['header'] ) ) {
				$why[] = 'no read';
			}
			if ( null !== $slot['type'] ) {
				$why[] = 'type token ' . $slot['type'];
			}
			if ( $slot['extra'] ) {
				$why[] = 'unknown token ' . implode( ' ', $slot['extra'] );
			}
			if ( array_intersect( array_keys( $slot['opts'] ), UNBUILT_OPTS ) ) {
				$why[] = 'unbuilt option';
			}
			if ( $first && ( 'same' === ( $slot['chain'][0]['slug'] ?? '' ) || 'same' === ( $slot['read']['kind'] ?? '' ) ) ) {
				$why[] = 'first slot says same';
			}
		}
		if ( $why ) {
			$bad[] = "{$line['at']}, slot {$s[1]}: " . implode( ', ', $why ) . "\n    {$line['str']}";
		}
		$first = false;
	}
}

// A dump that found nothing would pass the loop above.
if ( $slots < 50 ) {
	$bad[] = "only {$slots} slots found: the dump script no longer reaches the page's scenarios";
}

echo $bad ? 'FAIL ' . implode( "\nFAIL ", $bad ) . "\n" : "PASS {$slots} preview slots are shipped wire\n";
exit( $bad ? 1 : 0 );
