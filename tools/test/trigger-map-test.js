/**
 * Harness for the trigger map (tools/triggers/map.json) and its matcher (tools/triggers/match.js).
 * Run: `node tools/test/trigger-map-test.js` (exits non-zero on failure).
 *
 * WHAT IT HOLDS. The lookup command's output for a mapped and an unmapped file, and that every map
 * entry still points at things that exist: its files, its symbols, its harnesses and its rules link.
 *
 * WHAT IT DOES NOT HOLD. That an entry is complete. A trigger nobody wrote down fails nothing.
 */
'use strict';

const fs = require( 'fs' );
const path = require( 'path' );
const { execFileSync } = require( 'child_process' );

const root = path.resolve( __dirname, '../..' );
const matcher = path.join( root, 'tools/triggers/match.js' );

let failures = 0;
function ok( label, pass, detail ) {
	if ( ! pass ) { failures++; }
	console.log( ( pass ? '  ok   ' : '  FAIL ' ) + label + ( pass || ! detail ? '' : '\n       ' + detail ) );
}

function lookup( file, cwd ) {
	return execFileSync( process.execPath, [ matcher, file ], { cwd: cwd || root, encoding: 'utf8' } );
}

// ---------------------------------------------------------------------------
// Map integrity
// ---------------------------------------------------------------------------

// GitHub's heading anchor: lowercase, drop punctuation, each space to a hyphen, repeats numbered.
function anchors( markdown ) {
	const seen = new Map();
	const out = new Set();
	let fenced = false;
	for ( const line of markdown.split( /\r?\n/ ) ) {
		if ( line.startsWith( '```' ) ) { fenced = ! fenced; }
		const heading = ! fenced && /^#{1,6} +(.*?) *$/.exec( line );
		if ( ! heading ) { continue; }
		const slug = heading[ 1 ].toLowerCase().replace( /[^\p{L}\p{N}\p{M}_ -]/gu, '' ).replace( / /g, '-' );
		const n = seen.get( slug ) || 0;
		seen.set( slug, n + 1 );
		out.add( n ? slug + '-' + n : slug );
	}
	return out;
}

// Full-line comments are dropped, so a docblock still naming a removed symbol does not keep it alive.
// shortcut: a trailing comment or a string still counts; parse the file if that ever hides a rename.
function codeOf( file ) {
	return fs.readFileSync( path.join( root, file ), 'utf8' )
		.split( /\r?\n/ )
		.filter( ( line ) => ! /^\s*(\/\/|\/\*|\*|#)/.test( line ) )
		.join( '\n' );
}

function problems( entry ) {
	const out = [];
	if ( ! entry.name ) { out.push( 'entry with no name' ); }
	if ( ! ( entry.files || [] ).length ) { out.push( 'entry with no files' ); }
	const present = ( entry.files || [] ).filter( ( file ) => {
		const there = fs.existsSync( path.join( root, file ) );
		if ( ! there ) { out.push( 'missing path: ' + file ); }
		return there;
	} );
	const code = present.map( codeOf ).join( '\n' );
	for ( const symbol of entry.symbols || [] ) {
		const escaped = symbol.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
		if ( ! new RegExp( '(?<![\\w])' + escaped + '(?![\\w])' ).test( code ) ) {
			out.push( 'missing symbol: ' + symbol );
		}
	}
	for ( const harness of entry.harnesses || [] ) {
		if ( ! fs.existsSync( path.join( root, 'tools/test', harness ) ) ) {
			out.push( 'missing harness: ' + harness );
		}
	}
	if ( entry.rules ) {
		const [ file, anchor ] = entry.rules.split( '#' );
		const target = path.join( root, file );
		if ( ! fs.existsSync( target ) || ( anchor && ! anchors( fs.readFileSync( target, 'utf8' ) ).has( anchor ) ) ) {
			out.push( 'rules link does not resolve: ' + entry.rules );
		}
	}
	return out;
}

// ---------------------------------------------------------------------------

console.log( 'TM1 — lookup command' );
const hit = lookup( 'includes/helpers/taxonomy-helpers.php' );
ok( 'mapped file prints its entry', hit.includes( 'Term-archive CRITERION change' ), hit );
ok( 'entry prints its harness as a command', hit.includes( 'php tools/test/loop-item-classify-test.php' ), hit );
ok( 'entry prints its manual step', hit.includes( '§T4 against the testbed' ), hit );
ok( 'entry prints its rules link', hit.includes( 'docs/update-triggers.md#term-archive-criterion-change' ), hit );
const js = lookup( 'assets/js/editor-preview-context.js' );
ok( 'a .js harness runs under node', js.includes( 'node tools/test/editor-preview-context-test.js' ), js );
const abs = lookup( path.join( root, 'includes', 'helpers', 'taxonomy-helpers.php' ) );
ok( 'absolute path matches the same entry', abs.includes( 'Term-archive CRITERION change' ), abs );
const sub = lookup( 'helpers/taxonomy-helpers.php', path.join( root, 'includes' ) );
ok( 'path relative to another directory matches', sub.includes( 'Term-archive CRITERION change' ), sub );
const none = lookup( 'LICENSE-no-such-file' );
ok( 'unmapped file says so', none.trim() === 'No trigger entries for LICENSE-no-such-file', none );

console.log( 'TM2 — a broken entry is reported' );
const good = {
	name: 'sample',
	files: [ 'includes/helpers/taxonomy-helpers.php' ],
	symbols: [ 'bws_wp_is_term_archive' ],
	harnesses: [ 'loop-item-classify-test.php' ],
	rules: 'docs/update-triggers.md#term-archive-criterion-change',
};
function broken( label, change, expected ) {
	const found = problems( Object.assign( {}, good, change ) );
	ok( label, found.length === 1 && found[ 0 ] === expected, JSON.stringify( found ) );
}
ok( 'the sample entry is clean', problems( good ).length === 0, JSON.stringify( problems( good ) ) );
broken( 'missing path', { files: good.files.concat( 'includes/no-such.php' ) }, 'missing path: includes/no-such.php' );
broken( 'missing symbol', { symbols: [ 'bws_wp_is_term' ] }, 'missing symbol: bws_wp_is_term' );
broken( 'missing harness', { harnesses: [ 'no-such-test.php' ] }, 'missing harness: no-such-test.php' );
broken( 'missing rules file', { rules: 'docs/no-such.md' }, 'rules link does not resolve: docs/no-such.md' );
broken( 'missing rules anchor', { rules: 'docs/update-triggers.md#no-such' }, 'rules link does not resolve: docs/update-triggers.md#no-such' );

console.log( 'TM3 — the shipped map' );
const { triggers } = require( '../triggers/map.json' );
ok( 'map has entries', triggers.length > 0 );
const names = triggers.map( ( entry ) => entry.name );
ok( 'entry names are unique', new Set( names ).size === names.length, names.join( ', ' ) );
for ( const entry of triggers ) {
	const found = problems( entry );
	ok( entry.name, found.length === 0, found.join( '\n       ' ) );
}

console.log( failures ? '\n' + failures + ' failure(s)' : '\nall passed' );
process.exit( failures ? 1 : 0 );
