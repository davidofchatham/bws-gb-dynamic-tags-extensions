<?php
/**
 * Standalone CENSUS of which wire kinds each family serves: every call to
 * bws_base_read_source() in shipped PHP, with the `$serves` list it hands the refusal
 * test (bws_base_read_refused(), includes/tags/base-shared.php).
 *
 * WHY IT EXISTS. traversal-pipeline-test.php pins that SPECIFIC kinds refuse; nothing
 * pinned that no OTHER family names one. A family's served set is a literal array at
 * its call site, so widening it (or adding a family) is a one-line edit that moves no
 * harness, and only a testbed row going non-empty would show it
 * (docs/update-triggers.md §Base-tag REFUSAL TEST change). This file reads the source
 * text and requires every call site to be one it has recorded, so the next kind or
 * family fails here by name and its author has to say what it serves.
 *
 * WHAT IT DOES NOT PROVE. It reads the declared lists, not what a family renders. A
 * tag that reaches a kind WITHOUT naming it in `$serves` is invisible here: `{{email}}`
 * and `{{phone}}` read user meta over a users chain through the shared field read, which
 * has no user refusal, and have no call site of their own (decided 2026-12-21,
 * docs/design-history/fw203-refs-term-user-kinds.md). Those are measured on the testbed,
 * not here.
 *
 * Run:  php tools/test/served-kinds-census-test.php   (exit 0 = pass, 1 = fail)
 *
 * @package BWS_Dynamic_Tags
 */

$root = dirname( __DIR__, 2 );

// THE RECORDED CALL SITES: file, the ambient-tag argument, the `$serves` argument, and
// why. `user` is named by the four families with a user read only (CONTEXT.md; fold
// matrix §F29.13 and §F29.14 are the testbed rows for the two that must stay empty).
$recorded = array(
	array( 'includes/tags/base-tags.php', 'text', 'array(meta_row,user)', '{{text}}: a meta_row read and a user read.' ),
	array( 'includes/tags/base-tags.php', 'content', 'array(meta_row,user)', '{{content}}: a meta_row read and a user read.' ),
	array( 'includes/tags/base-tags.php', 'title', 'array(user)', '{{title}}: a user read; a rows chain is refused.' ),
	array( 'includes/tags/base-tags.php', 'permalink', 'array()', '{{permalink}}: serves no extra kind; refuses rows and users.' ),
	array( 'includes/tags/base-tags.php', 'image', 'array(meta_row,user)', '{{image}}: a meta_row read and a user read.' ),
	array( 'includes/tags/datetime-tags.php', 'bws_datetime_family_tag($is_range)', 'array(meta_row)', 'both {{datetime_*}} families: a meta_row read, no user read.' ),
	array( 'includes/tags/base-tags.php', 'null', 'bws_table_serves()', '{{join}} resolves its tag source to any kind, as {{table}} does its rows.' ),
	array( 'includes/tags/table-tags.php', 'null', 'bws_table_serves()', '{{table}} builds its list from the wire vocabulary (render site).' ),
	array( 'includes/tags/table-tags.php', 'null', 'bws_table_serves()', '{{table}} builds its list from the wire vocabulary (columns site).' ),
);

$failures = 0;
$count    = 0;

function assert_same( $label, $expected, $actual ): void {
	global $failures, $count;
	$count++;
	if ( $expected === $actual ) {
		echo "  ok   {$label}\n";
		return;
	}
	$failures++;
	echo "  FAIL {$label}\n";
	echo '       expected: ' . var_export( $expected, true ) . "\n";
	echo '       actual:   ' . var_export( $actual, true ) . "\n";
}

// SCOPE IS DEFAULT-IN, as block-context-keys-test.php: every .php file is scanned unless
// its directory is excluded, so a new shipped directory is covered without anyone
// remembering this file.
$skip_dirs = array( '.git', '.scratch', '.claude', 'deprecated-files', 'docs', 'libs', 'node_modules', 'tools' );

$found   = array();
$opaque  = array();
$compact = static fn( string $s ): string => preg_replace( '~[\s\'"]+~', '', $s );
$it      = new RecursiveIteratorIterator(
	new RecursiveCallbackFilterIterator(
		new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ),
		static fn( $current ) => ! ( $current->isDir() && in_array( $current->getFilename(), $skip_dirs, true ) )
	)
);

foreach ( $it as $file ) {
	if ( ! $file->isFile() || 'php' !== strtolower( $file->getExtension() ) ) {
		continue;
	}
	$rel  = strtr( substr( $file->getPathname(), strlen( $root ) + 1 ), DIRECTORY_SEPARATOR, '/' );
	$text = (string) file_get_contents( $file->getPathname() );

	// A call WITH arguments. `bws_base_read_source()` in prose and the `function` line
	// (whose first parameter is typed) do not match.
	$calls = preg_match_all( '~(?<!function )bws_base_read_source\(\s*[^)\s]~', $text );
	// The shape this census can read: ( $options, $instance, <serves>, <ambient> ...
	$parsed = preg_match_all(
		'~bws_base_read_source\(\s*\$\w+\s*,\s*\$instance\s*,\s*(array\([^)]*\)|\w+\(\))\s*,\s*([^,()]+(?:\([^)]*\))?)~',
		$text,
		$m,
		PREG_SET_ORDER
	);
	foreach ( $m as $hit ) {
		$found[] = array( $rel, $compact( $hit[2] ), $compact( $hit[1] ) );
	}
	if ( $calls !== $parsed ) {
		$opaque[] = "{$rel}: {$calls} call(s), {$parsed} readable";
	}
}

echo "§A — every bws_base_read_source() call has the readable shape\n";
assert_same( 'no call site is unreadable by this census', array(), $opaque );

echo "§B — the call sites and their served kinds are the recorded ones\n";
$sig = static fn( array $r ): string => $r[0] . ' | ' . $r[1] . ' | ' . $r[2];

$want = array_map( static fn( $r ) => $sig( $r ), $recorded );
$have = array_map( $sig, $found );
sort( $want );
sort( $have );

assert_same( 'no call site is unrecorded (a new family, or a widened or narrowed served list)', array(), array_values( array_diff( $have, $want ) ) );
assert_same( 'no recorded call site has gone missing', array(), array_values( array_diff( $want, $have ) ) );
assert_same( 'the same number of call sites', count( $want ), count( $have ) );

echo "§C — `user` is named by exactly the four families with a user read\n";
$user_families = array();
foreach ( $found as $f ) {
	if ( false !== strpos( $f[2], 'user' ) ) {
		$user_families[] = $f[1];
	}
}
sort( $user_families );
assert_same( 'text, content, title, image', array( 'content', 'image', 'text', 'title' ), $user_families );

echo "\n{$count} assertions, {$failures} failure(s)\n";
exit( $failures ? 1 : 0 );
