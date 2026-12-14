<?php
/**
 * The version the plugin states, and the state a tagged tree must be in.
 *
 * Run: `php tools/test/release-version-test.php` (the plugin header, the constant, readme.txt's
 * `Stable tag` and the newest dated CHANGELOG section agree).
 * `--tag vX.Y.Z` adds the checks for a tree about to be released under that tag; the release
 * workflow runs it, and it fails on any tree with unreleased work.
 */
$root = dirname( __DIR__, 2 );
$read = function ( $path ) use ( $root ) {
	return str_replace( "\r\n", "\n", file_get_contents( "$root/$path" ) );
};
$fail = 0;
$ok   = function ( $label, $pass, $detail = '' ) use ( &$fail ) {
	echo ( $pass ? '  ok   ' : '  FAIL ' ) . $label . ( $pass || '' === $detail ? '' : ": $detail" ) . "\n";
	$fail += $pass ? 0 : 1;
};
$first = function ( $pattern, $text ) {
	return preg_match( $pattern, $text, $m ) ? $m[1] : '';
};

$main      = $read( 'bws-gb-dynamic-tags-extensions.php' );
$readme    = $read( 'readme.txt' );
$changelog = $read( 'CHANGELOG.md' );
$version   = $first( '/^ \* Version:\s*(\S+)/m', $main );

$ok( 'the plugin header states a version', '' !== $version );
foreach ( array(
	'BWS_DYNAMIC_TAGS_VERSION'      => $first( "/define\(\s*'BWS_DYNAMIC_TAGS_VERSION',\s*'([^']+)'/", $main ),
	'readme.txt Stable tag'         => $first( '/^Stable tag:\s*(\S+)/m', $readme ),
	'newest dated CHANGELOG section' => $first( '/^## \[(\d+\.\d+\.\d+)\]/m', $changelog ),
) as $label => $found ) {
	$ok( "$label matches the header ($version)", $found === $version, "found '$found'" );
}

$at = array_search( '--tag', $argv, true );
if ( false !== $at ) {
	$tag = $argv[ $at + 1 ] ?? '';
	$ok( 'the tag names the header version', $tag === "v$version", "tag '$tag'" );

	$quoted = preg_quote( $version, '/' );
	$ok( 'the CHANGELOG section for this version has notes', '' !== trim( $first( "/^## \[$quoted\][^\n]*\n(.*?)(?=^## |\z)/ms", $changelog ) ) );
	$ok( 'CHANGELOG has an empty [Unreleased] heading', 1 === preg_match( '/^## \[Unreleased\][^\n]*\n\s*(?=^## |\z)/m', $changelog ) );
	$ok( 'readme.txt has no Unreleased upgrade notice', false === strpos( $readme, '= Unreleased =' ) );

	$tested   = $first( '/^Tested up to:\s*(\S+)/m', $readme );
	$recorded = $first( "/'wordpress'\s*=>\s*'(\d+\.\d+)/", $read( 'tools/fixtures/core-structures/env-versions.php' ) );
	$ok( 'readme.txt Tested up to matches the testbed record', '' !== $recorded && $tested === $recorded, "readme '$tested', record '$recorded'" );

	$files = array( 'bws-gb-dynamic-tags-extensions.php', 'autoload.php', 'README.md', 'CONTEXT.md' );
	foreach ( array( 'includes', 'assets', 'docs', 'tools' ) as $dir ) {
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( "$root/$dir", FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			if ( preg_match( '/\.(php|js|md|html)$/', $file->getFilename() ) ) {
				$files[] = str_replace( DIRECTORY_SEPARATOR, '/', substr( $file->getPathname(), strlen( $root ) + 1 ) );
			}
		}
	}
	$left = array();
	foreach ( $files as $path ) {
		// These describe the markers, so they spell them.
		if ( 0 === strpos( $path, 'docs/design-history/' ) || 'docs/update-triggers.md' === $path || 'tools/test/release-version-test.php' === $path ) {
			continue;
		}
		if ( preg_match( '/(@since|Added in) +Unreleased|\*\*\[UNRELEASED|-unreleased\)/', $read( $path ) ) ) {
			$left[] = $path;
		}
	}
	$ok( 'no unreleased marker or version placeholder is left', ! $left, implode( ', ', $left ) );
}

echo $fail ? "\nFAILED: $fail\n" : "\nPASSED\n";
exit( $fail ? 1 : 0 );
