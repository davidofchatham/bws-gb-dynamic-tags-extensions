<?php
/**
 * Pure harness: every `*-test-matrix.md` row has a visible fixture block or states
 * why not, and every fixture block has a row.
 *
 * ROWS are the first cell of each table data row that STARTS with an id; such a cell
 * must hold exactly that one id. In a table headed `#` or `Row`, every first cell
 * must be one, so a row cannot slip out by being unnamed. Ids are unique across all
 * matrices.
 *
 * BLOCKS are read from `tools/fixtures/core-structures/blocks.php` as source text: a
 * string that starts with an id (`A1`, or `A1/A2`) and stands where a label does,
 * which is an argument of a row or loop helper, an array key, or the first element of
 * an array (the table a builder loop reads).
 *
 * A row is covered when a block id equals it, is it plus one trailing letter, or is
 * its parent (row = block + `.N`). A block whose id is itself a row covers only that
 * row.
 *
 * EXEMPTIONS: `no visible block: <where it is checked>` in a row, or as a line of its
 * own among a matrix's first ten lines (exempts the whole file).
 *
 * THE RATCHET at the bottom of this file lists the gaps tolerated when the check
 * landed. It only shrinks: a gap missing from it fails, and so does an entry that is
 * no longer a gap.
 *
 * WHAT A PASS DOES NOT PROVE: that a block's tag or label matches its row. Only the
 * ids are compared.
 *
 * Run:  php tools/test/matrix-coverage-test.php   (exit 0 = pass, 1 = fail)
 *
 * @package BWS_Dynamic_Tags
 */

error_reporting( E_ALL );

/** The id a string starts with, or null. `CT-A` is an id; `FALLBACK-LINK` and `PASS` are not. */
function mc_leading_id( $s ) {
	if ( ! preg_match( '/^[A-Z]+(?:-[A-Z]+)?(?:\d+[a-z]?)?(?:\.[A-Z]?\d+(?:[a-z]\d*)?)*(?![A-Za-z0-9])/', $s, $m ) ) {
		return null;
	}
	return preg_match( '/\d|-[A-Z]$/', $m[0] ) ? $m[0] : null;
}

/**
 * One matrix file's rows.
 *
 * @return array{ rows: array<int, array{0: string, 1: int, 2: bool}>, errors: string[] } Each row is [ id, line, exempt ].
 */
function mc_parse_matrix( $text ) {
	$lines  = preg_split( '/\r?\n/', $text );
	$rows   = array();
	$errors = array();
	$phrase = 'no visible block:';

	$file_exempt = (bool) preg_grep( '/^' . $phrase . '\s*\S/', array_slice( $lines, 0, 10 ) );
	$row_table   = false;
	$in_table    = false;

	foreach ( $lines as $i => $line ) {
		if ( '' === $line || '|' !== $line[0] ) {
			$in_table = false;
			continue;
		}
		$cell = trim( preg_split( '/(?<!\\\\)\|/', $line )[1], " \t*`" );
		if ( ! $in_table ) { // Header row.
			$in_table  = true;
			$row_table = '#' === $cell || 'Row' === $cell;
			continue;
		}
		if ( preg_match( '/^\|[\s:|-]+$/', $line ) ) {
			continue;
		}
		$id = mc_leading_id( $cell );
		if ( $id !== $cell ) {
			if ( null !== $id || $row_table ) {
				$errors[] = ( $i + 1 ) . ": id cell is not exactly one id: `$cell`";
			}
			continue;
		}
		$exempt = false;
		$at     = strpos( $line, $phrase );
		if ( false !== $at ) {
			$exempt = '' !== trim( explode( '|', substr( $line, $at + strlen( $phrase ) ) )[0], " \t*`.:" );
			if ( ! $exempt ) {
				$errors[] = ( $i + 1 ) . ": `$phrase` states no place";
			}
		}
		$rows[] = array( $id, $i + 1, $exempt || $file_exempt );
	}

	return array( 'rows' => $rows, 'errors' => $errors );
}

/**
 * Block ids in a PHP source, as [ id => true ].
 *
 * @param string $source PHP source text.
 * @param array  $braced Filled with each `bws_fixture_gb_row`-style label that holds `{{`: GenerateBlocks parses it as a tag and the whole row renders empty.
 */
function mc_block_ids( $source, &$braced = array() ) {
	$tokens = array_values(
		array_filter(
			token_get_all( $source ),
			static function ( $t ) {
				return ! is_array( $t ) || ! in_array( $t[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true );
			}
		)
	);
	// `$row` is the core-blocks page's own label closure. A new helper that takes a label goes here.
	$helpers = array( 'bws_fixture_gb_row', 'bws_fixture_gb_empty_row', 'bws_fixture_gb_block_host_row', 'bws_fixture_gb_text_block', 'bws_fixture_gb_query_loop', 'bws_fixture_gb_post_meta_loop', '$row' );
	$ids     = array();
	foreach ( $tokens as $i => $t ) {
		if ( ! is_array( $t ) ) {
			continue;
		}
		if ( T_CONSTANT_ENCAPSED_STRING === $t[0] ) {
			$s      = substr( $t[1], 1, -1 );
			$before = $i - 1;
		} elseif ( T_ENCAPSED_AND_WHITESPACE === $t[0] && '"' === $tokens[ $i - 1 ] ) {
			$s      = $t[1]; // The head of an interpolated "…{$x}…".
			$before = $i - 2;
		} else {
			continue;
		}
		// The call or `array(` this string sits directly in.
		for ( $open = $before, $depth = 0; $open > 0; $open-- ) {
			if ( ')' === $tokens[ $open ] || ']' === $tokens[ $open ] ) {
				++$depth;
			} elseif ( ( '(' === $tokens[ $open ] || '[' === $tokens[ $open ] ) && 0 === $depth-- ) {
				break;
			}
		}
		$callee = $open > 0 && is_array( $tokens[ $open - 1 ] ) ? $tokens[ $open - 1 ][1] : '';
		$is_key = is_array( $tokens[ $i + 1 ] ?? null ) && T_DOUBLE_ARROW === $tokens[ $i + 1 ][0];
		$heads  = 'array' === $callee && $open === $before;
		if ( ! $is_key && ! $heads && ! in_array( $callee, $helpers, true ) ) {
			continue;
		}
		// Only these helpers take the label apart from the tag. In a loop helper the one string is both, so its `{{` is meant.
			if ( in_array( $callee, array( 'bws_fixture_gb_row', 'bws_fixture_gb_empty_row', 'bws_fixture_gb_block_host_row' ), true ) && null !== mc_leading_id( $s ) && false !== strpos( $s, '{{' ) ) {
				$braced[] = $s;
			}
			while ( null !== ( $id = mc_leading_id( $s ) ) ) {
			$ids[ $id ] = true;
			$s          = substr( $s, strlen( $id ) );
			if ( '' === $s || '/' !== $s[0] ) {
				break;
			}
			$s = substr( $s, 1 );
		}
	}
	return $ids;
}

/** Whether block id $block covers row id $row, given every row id as [ id => true ]. */
function mc_covers( $block, $row, array $row_ids ) {
	if ( $block === $row ) {
		return true;
	}
	if ( isset( $row_ids[ $block ] ) ) {
		return false;
	}
	if ( 0 === strpos( $block, $row ) ) {
		return 1 === preg_match( '/^[a-z]$/', substr( $block, strlen( $row ) ) );
	}
	return 0 === strpos( $row, $block . '.' )
		&& 1 === preg_match( '/^\d+[a-z]?$/', substr( $row, strlen( $block ) + 1 ) );
}

// Self-check of the rules, so a pass below cannot come from a rule that matches everything.
$ids  = array( 'A1' => true, 'A2.1' => true, 'B.1' => true, 'A3' => true, 'A3b' => true );
$self = array(
	'equal covers'               => mc_covers( 'A1', 'A1', $ids ),
	'trailing letter covers'     => mc_covers( 'A1a', 'A1', $ids ),
	'two letters do not'         => ! mc_covers( 'A1ab', 'A1', $ids ),
	'a lettered row not'         => ! mc_covers( 'A3b', 'A3', $ids ),
	'a longer number does not'   => ! mc_covers( 'A10', 'A1', $ids ),
	'parent covers'              => mc_covers( 'A2', 'A2.1', $ids ),
	'a parent that is a row not' => ! mc_covers( 'A1', 'A1.1', $ids ),
	'a grandparent does not'     => ! mc_covers( 'A2', 'A2.1.1', $ids ),
	'ids read'                   => array( 'CT-A', 'PH2b.1', 'D9.T1', 'F9.5l2' ) === array_map( 'mc_leading_id', array( 'CT-A x', 'PH2b.1', 'D9.T1 expect', 'F9.5l2' ) ),
	'non-ids refused'            => array( null, null, null ) === array_map( 'mc_leading_id', array( 'FALLBACK-LINK x', 'PASS', 'F j, Y' ) ),
	'blocks read'                => array( 'A1', 'A2', 'B3', 'C4', 'D5', 'H9' ) === array_keys( mc_block_ids( "<?php bws_fixture_gb_section( 'S1 - t', array( bws_fixture_gb_row( 'A1/A2 x', '{{t}}' ), \$row( \"B3 {\$v}\", 'z' ), array( 'C4', 'F7' ), \$f( array( 'k' => 'G8', 'D5 x' => 'y' ) ), bws_fixture_gb_post_meta_loop( g( 1 ), 'H9 x', 's' ) ) );" ) ),
	'bare phrase is an error'    => 1 === count( mc_parse_matrix( "| # | x |\n|---|---|\n| A1 | no visible block: |" )['errors'] ),
	'row with no id is an error' => 1 === count( mc_parse_matrix( "| # | x |\n|---|---|\n| — | y |" )['errors'] ),
	'range is an error'          => 1 === count( mc_parse_matrix( "| K | x |\n|---|---|\n| A1–A2 | y |" )['errors'] ),
		'braced label is found'      => ( function () {
			mc_block_ids( "<?php bws_fixture_gb_row( 'A1 shows {{text}}', '{{text}}' ); bws_fixture_gb_row( 'A2 plain', '{{text}}' );", $found );
			return array( 'A1 shows {{text}}' ) === $found;
		} )(),
);

$failures = array_keys( array_diff_key( $self, array_filter( $self ) ) );

$rows  = array(); // [ id => [ where, exempt ] ].
$files = glob( __DIR__ . '/*-test-matrix.md' );
foreach ( $files as $file ) {
	$name   = basename( $file );
	$parsed = mc_parse_matrix( file_get_contents( $file ) );
	foreach ( $parsed['errors'] as $error ) {
		$failures[] = "$name:$error";
	}
	foreach ( $parsed['rows'] as list( $id, $line, $exempt ) ) {
		if ( isset( $rows[ $id ] ) ) {
			$failures[] = "$name:$line: duplicate id `$id`, first at {$rows[ $id ][0]}";
			continue;
		}
		$rows[ $id ] = array( "$name:$line", $exempt );
	}
}

$braced = array();
$blocks = mc_block_ids( file_get_contents( __DIR__ . '/../fixtures/core-structures/blocks.php' ), $braced );
foreach ( $braced as $label ) {
	$failures[] = "blocks.php: label `$label` holds `{{`, so GenerateBlocks parses it as a tag and the row renders empty";
}
$used = array();
$bare   = array();
foreach ( $rows as $id => list( $where, $exempt ) ) {
	$covered = false;
	foreach ( $blocks as $block => $unused ) {
		if ( mc_covers( $block, $id, $rows ) ) {
			$covered        = true;
			$used[ $block ] = true;
		}
	}
	if ( ! $covered && ! $exempt ) {
		$bare[ $id ] = $where;
	}
}
$orphans = array_keys( array_diff_key( $blocks, $used ) );

list( $tolerated_rows, $tolerated_blocks ) = array( mc_ratchet_rows(), mc_ratchet_blocks() );

foreach ( array_diff( array_keys( $bare ), $tolerated_rows ) as $id ) {
	$failures[] = "{$bare[$id]}: row `$id` has no visible block and no `no visible block: <where>`";
}
foreach ( array_diff( $orphans, $tolerated_blocks ) as $id ) {
	$failures[] = "blocks.php: block `$id` covers no matrix row";
}
foreach ( array_diff( $tolerated_rows, array_keys( $bare ) ) as $id ) {
	$failures[] = "ratchet: `$id` is no longer an uncovered row, delete the entry";
}
foreach ( array_diff( $tolerated_blocks, $orphans ) as $id ) {
	$failures[] = "ratchet: `$id` is no longer an orphan block, delete the entry";
}

foreach ( $failures as $failure ) {
	echo "FAIL $failure\n";
}
printf(
	"%s: %d rows in %d matrices, %d block ids, ratchet %d rows + %d blocks, %d failures\n",
	$failures ? 'FAILED' : 'PASSED',
	count( $rows ),
	count( $files ),
	count( $blocks ),
	count( $tolerated_rows ),
	count( $tolerated_blocks ),
	count( $failures )
);
exit( $failures ? 1 : 0 );

function mc_ratchet_rows() {
	return array(
		// call
		'CL0.1', 'CL0.2', 'CL0.3', 'CL0.4', 'CL0.5', 'CL0.6', 'CL1.1', 'CL1.2', 'CL1.3', 'CL1.4', 'CL1.5',
		'CL2.1', 'CL2.2', 'CL2.3', 'CL3.1', 'CL3.2', 'CL3.3', 'CL3.4', 'CL4.1', 'CL4.2', 'CL4.3', 'CL4.4',
		'CL4.5', 'CL5.1', 'CL5.2', 'CL5.3', 'CL5.4', 'CL6.1', 'CL6.2', 'CL6.3', 'CL6.4',
		// context
		'C1', 'C2', 'C3', 'C4', 'C5', 'C6', 'C7', 'C11', 'C12', 'C13', 'C14', 'C15', 'C16', 'C17',
		'C-TERM1.1', 'C-TERM1.2', 'C-TERM1.3', 'C-TERM1.4', 'C-TERM1.5', 'C-TERM1.6', 'C-TERM1.7', 'CT-A',
		'CT-B', 'C-CONV17', 'C-CONV18',
		// datetime
		'D4.4b', 'D6.5',
		// email
		'EM6.1', 'EM6.2', 'EM6.3', 'EM6.4', 'EM6.5', 'EM6.6', 'EM6.7', 'EM6.8', 'EM6.9', 'EM6.10',
		// fold
		'F3.3', 'F3.5', 'F3.7', 'F4.1', 'F4.1b', 'F4.3', 'F5.4', 'F6.5', 'F7.1b', 'F7.2b', 'F7.3',
		'F7a.6', 'F8.1', 'F8b.4', 'F8b.5', 'F9a.1', 'F9a.2', 'F9a.4', 'F9a.5', 'F9a.6', 'F9a.7', 'F9a.8',
		'F9a.9', 'F9a.10', 'F9a.11', 'F9a.12', 'F9a.13', 'F9a.14', 'F9b.4b', 'F9b.4c', 'F9b.4d', 'F9b.4e',
		'F11a.5', 'F11c.4', 'F13.4', 'F18.1b', 'F18.2b', 'F18.1c', 'F24.1', 'F24.2', 'F24.3', 'F24.4',
		'F24.5',
		// limit-default
		'L4a.4',
		// phone
		'PH3.3', 'PH3.4',
		// src-site
		'SS0.1', 'SS0.2', 'SS0.3', 'SS0.4', 'SS0.5', 'SS1.1', 'SS1.2', 'SS1.3', 'SS1.4', 'SS1.5', 'SS1.6',
		'SS1.7', 'SS1.8', 'SS1.9', 'SS4.1', 'SS4.2', 'SS4.3', 'SS4.4', 'SS4.5', 'SS4.6', 'SS4.7', 'SS5.1',
		'SS5.2', 'SS5.3', 'SS5.4',
		// text
		'T11.1', 'T11.2', 'T11.3', 'T11.4', 'T11.5', 'T11.6', 'T11.7', 'T11.8', 'T11.9', 'T11.10',
		'T11.11',
	);
}

function mc_ratchet_blocks() {
	return array(
		'N6', 'TE1', 'TE2', 'TE3', 'TE4', 'TE5', 'D6.5.1', 'D6.5.2', 'D6.5.3', 'D6.5.4', 'LK.0', 'LK.1',
		'LK.1b', 'LK.2', 'LK.3', 'LK.4', 'LK.5', 'LK.6', 'LK.7', 'LK.8', 'LK.9', 'LK.10', 'LK.11',
		'LK.12', 'LK.13', 'LK.14', 'LK.15', 'LK.16', 'LK.17', 'LK.18', 'LK.19', 'LK.20', 'LK.21', 'LK.22',
		'LK.23', 'LK.24', 'LK.25', 'LK.26', 'LK.27', 'LK.28', 'LK.29', 'LK.30', 'LK.31', 'LK.32', 'LK.33',
		'LK.34', 'LK.35', 'LK.36', 'C-T1', 'C-C1', 'C-X1', 'C-X2',
	);
}
