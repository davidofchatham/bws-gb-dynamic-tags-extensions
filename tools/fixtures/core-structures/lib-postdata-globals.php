<?php
/**
 * core-structures blueprint — what WP_Query::setup_postdata() writes, read from its source.
 *
 * The enforcing site for the post-context swap's global list: BWS_SETUP_POSTDATA_GLOBALS
 * (includes/helpers/content-helpers.php) must name exactly the globals the installed
 * WordPress's setup_postdata() writes. A name WordPress writes that the list lacks leaks the
 * target post's value onto the ambient page; a name the list has that WordPress no longer
 * writes is stale. Both fail the post-context globals section of verify.php.
 *
 * A global is a name on a `global` statement in the method body, or a literal
 * `$GLOBALS['name']` (with any further subscripts) that the body assigns, compound-assigns,
 * increments, or decrements. A computed `$GLOBALS[ $x ]` key, a by-reference pass, and a
 * write through a called function are not seen.
 *
 * `post` is never reported as unrestored: bws_with_post_context() always restores it.
 *
 * Plain PHP, no WordPress: tools/test/post-context-globals-test.php runs it against written
 * method bodies, and verify.php feeds it the installed method's real source.
 *
 * @package BWS_Dynamic_Tags
 */

/**
 * The global names a method body writes.
 *
 * @param string $method_source Source of the method, from its signature to its closing brace.
 * @return string[] Names without the `$`, in source order, each once.
 */
function bws_postdata_written_globals( $method_source ) {
	$tokens = array_values(
		array_filter(
			token_get_all( '<?php ' . $method_source ),
			static function ( $t ) {
				return ! is_array( $t ) || ! in_array( $t[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true );
			}
		)
	);
	$assign = array(
		'=', T_PLUS_EQUAL, T_MINUS_EQUAL, T_MUL_EQUAL, T_DIV_EQUAL, T_CONCAT_EQUAL, T_MOD_EQUAL, T_POW_EQUAL,
		T_AND_EQUAL, T_OR_EQUAL, T_XOR_EQUAL, T_SL_EQUAL, T_SR_EQUAL, T_COALESCE_EQUAL, T_INC, T_DEC,
	);
	$names  = array();
	$count  = count( $tokens );

	for ( $i = 0; $i < $count; $i++ ) {
		$t = $tokens[ $i ];

		if ( is_array( $t ) && T_GLOBAL === $t[0] ) {
			for ( $j = $i + 1; $j < $count && ';' !== $tokens[ $j ]; $j++ ) {
				if ( is_array( $tokens[ $j ] ) && T_VARIABLE === $tokens[ $j ][0] ) {
					$names[] = ltrim( $tokens[ $j ][1], '$' );
				}
			}
			continue;
		}

		// $GLOBALS [ 'name' ], then any further [ ... ] subscripts, then an assignment-like
		// operator (or an increment or decrement just before it).
		if (
			is_array( $t ) && T_VARIABLE === $t[0] && '$GLOBALS' === $t[1]
			&& $i + 3 < $count
			&& '[' === $tokens[ $i + 1 ]
			&& is_array( $tokens[ $i + 2 ] ) && T_CONSTANT_ENCAPSED_STRING === $tokens[ $i + 2 ][0]
			&& ']' === $tokens[ $i + 3 ]
		) {
			$k = $i + 4;
			while ( $k < $count && '[' === $tokens[ $k ] ) {
				for ( $depth = 0; $k < $count; $k++ ) {
					if ( '[' === $tokens[ $k ] ) {
						++$depth;
					} elseif ( ']' === $tokens[ $k ] && 0 === --$depth ) {
						++$k;
						break;
					}
				}
			}
			$before = $i > 0 ? $tokens[ $i - 1 ] : null;
			$next   = $k < $count ? $tokens[ $k ] : null;
			$op     = is_array( $next ) ? $next[0] : $next;
			if ( in_array( $op, $assign, true ) || ( is_array( $before ) && in_array( $before[0], array( T_INC, T_DEC ), true ) ) ) {
				$names[] = trim( $tokens[ $i + 2 ][1], '\'"' );
			}
		}
	}

	return array_values( array_unique( $names ) );
}

/**
 * Compare the restored list with what the method writes.
 *
 * @param string[] $declared Names the swap restores (BWS_SETUP_POSTDATA_GLOBALS).
 * @param string[] $written  Names the method writes (bws_postdata_written_globals()).
 * @return array{unrestored: string[], stale: string[]} `unrestored`: written but not restored. `stale`: restored but not written.
 */
function bws_postdata_globals_diff( array $declared, array $written ) {
	return array(
		'unrestored' => array_values( array_diff( $written, $declared, array( 'post' ) ) ),
		'stale'      => array_values( array_diff( $declared, $written ) ),
	);
}
