/**
 * Harness for the trigger map (tools/triggers/map.json) and its matcher (tools/triggers/match.js).
 * Run: `node tools/test/trigger-map-test.js` (exits non-zero on failure).
 *
 * WHAT IT HOLDS. The lookup command's output for a mapped and an unmapped file, that every map
 * entry still points at things that exist (its files, its symbols, its harnesses and its rules
 * link), that every docs link in CLAUDE.md §Update triggers resolves, and that every shipped file
 * is either in an entry or on the map's exempt list with a reason. Shipped means tracked by git and
 * not excluded by .distignore.
 *
 * WHAT IT DOES NOT HOLD. That an entry is complete. A trigger nobody wrote down fails nothing.
 */
'use strict';

const fs = require( 'fs' );
const path = require( 'path' );
const { execFileSync } = require( 'child_process' );

const root = path.resolve( __dirname, '../..' );
const matcher = path.join( root, 'tools/triggers/match.js' );
const { filesOf, manualSteps, shippedFiles } = require( matcher );
const { word } = require( path.join( root, 'tools/triggers/touches.js' ) );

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

let shippedText;
function shippedCode() {
	shippedText = shippedText || shippedFiles()
		.filter( ( file ) => fs.existsSync( path.join( root, file ) ) )
		.map( codeOf )
		.join( '\n' );
	return shippedText;
}

function problems( entry ) {
	const out = [];
	if ( ! entry.name ) { out.push( 'entry with no name' ); }
	if ( ! ( entry.files || [] ).length ) { out.push( 'entry with no files' ); }
	if ( entry.wholeFiles && ! entry.symbols ) { out.push( 'wholeFiles without symbols' ); }
	for ( const file of entry.wholeFiles || [] ) {
		if ( ( entry.files || [] ).includes( file ) ) { out.push( 'file listed twice: ' + file ); }
	}
	const present = filesOf( entry ).filter( ( file ) => {
		const there = fs.existsSync( path.join( root, file ) );
		if ( ! there ) { out.push( 'missing path: ' + file ); }
		return there;
	} );
	// Symbols narrow `files` only, so a whole file naming one does not keep it alive.
	const code = present.filter( ( file ) => ( entry.files || [] ).includes( file ) ).map( codeOf ).join( '\n' );
	for ( const symbol of entry.symbols || [] ) {
		if ( ! word( symbol ).test( code ) ) {
			out.push( 'missing symbol: ' + symbol );
		}
	}
	for ( const symbol of entry.anywhere || [] ) {
		if ( ! word( symbol ).test( shippedCode() ) ) { out.push( 'anywhere symbol in no shipped code: ' + symbol ); }
	}
	for ( const harness of entry.harnesses || [] ) {
		if ( ! fs.existsSync( path.join( root, 'tools/test', harness ) ) ) {
			out.push( 'missing harness: ' + harness );
		}
	}
	if ( entry.rules && ! resolves( entry.rules ) ) {
		out.push( 'rules link does not resolve: ' + entry.rules );
	}
	return out;
}

function resolves( link ) {
	const [ file, anchor ] = link.split( '#' );
	const target = path.join( root, file );
	return fs.existsSync( target ) && ( ! anchor || anchors( fs.readFileSync( target, 'utf8' ) ).has( anchor ) );
}

// ---------------------------------------------------------------------------
// Coverage
// ---------------------------------------------------------------------------

// release.yml feeds .distignore to rsync, where a slashless pattern matches a name at any depth.
// shortcut: only slashless patterns using `*` are read; TM4 fails if .distignore grows another form.
const distignore = fs.readFileSync( path.join( root, '.distignore' ), 'utf8' )
	.split( /\r?\n/ )
	.map( ( line ) => line.trim() )
	.filter( ( line ) => line && ! line.startsWith( '#' ) );

const excluded = distignore.map( ( pattern ) => new RegExp( '^' + pattern.replace( /[.+^${}()|\\]/g, '\\$&' ).replace( /\*/g, '.*' ) + '$' ) );
const isShipped = ( file ) => ! file.split( '/' ).some( ( part ) => excluded.some( ( glob ) => glob.test( part ) ) );

// An exempt path ending in a slash covers the folder.
const covers = ( exempt, file ) => exempt.endsWith( '/' ) ? file.startsWith( exempt ) : file === exempt;

function coverageProblems( files, map ) {
	const out = [];
	const mapped = new Set( map.triggers.flatMap( filesOf ) );
	const exempt = map.exempt || [];
	for ( const file of files ) {
		if ( ! mapped.has( file ) && ! exempt.some( ( line ) => covers( line.path, file ) ) ) {
			out.push( 'no entry and no exempt line: ' + file );
		}
	}
	for ( const line of exempt ) {
		if ( ! ( line.reason || '' ).trim() ) { out.push( 'exempt line with no reason: ' + line.path ); }
		if ( ! files.some( ( file ) => covers( line.path, file ) ) ) { out.push( 'exempt line covers no shipped file: ' + line.path ); }
		if ( [ ...mapped ].some( ( file ) => covers( line.path, file ) ) ) { out.push( 'exempt line covers a file in an entry: ' + line.path ); }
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

const one = 'includes/tags/base-tags.php';
const several = execFileSync( process.execPath, [ matcher, one, 'LICENSE-no-such-file', one ], { cwd: root, encoding: 'utf8' } );
ok( 'several files print each entry once, and name the unmapped one',
	several === lookup( one ).trimEnd() + '\n\nNo trigger entries for LICENSE-no-such-file\n', several );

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
broken( 'missing whole file', { wholeFiles: [ 'includes/no-such.php' ] }, 'missing path: includes/no-such.php' );
broken( 'wholeFiles without symbols', { symbols: undefined, wholeFiles: [ 'autoload.php' ] }, 'wholeFiles without symbols' );
broken( 'file in both lists', { wholeFiles: good.files }, 'file listed twice: ' + good.files[ 0 ] );
broken( 'a symbol only a whole file names', { symbols: [ 'spl_autoload_register' ], wholeFiles: [ 'autoload.php' ] }, 'missing symbol: spl_autoload_register' );
broken( 'missing rules file', { rules: 'docs/no-such.md' }, 'rules link does not resolve: docs/no-such.md' );
broken( 'missing rules anchor', { rules: 'docs/update-triggers.md#no-such' }, 'rules link does not resolve: docs/update-triggers.md#no-such' );

console.log( 'TM3 — the shipped map' );
const map = require( '../triggers/map.json' );
const { triggers } = map;
ok( 'map has entries', triggers.length > 0 );
const names = triggers.map( ( entry ) => entry.name );
ok( 'entry names are unique', new Set( names ).size === names.length, names.join( ', ' ) );
for ( const entry of triggers ) {
	const found = problems( entry );
	ok( entry.name, found.length === 0, found.join( '\n       ' ) );
}

const section = fs.readFileSync( path.join( root, 'CLAUDE.md' ), 'utf8' ).split( /^## Update triggers\r?$/m )[ 1 ] || '';
const links = [ ...section.matchAll( /\]\((docs\/[^)]+)\)/g ) ].map( ( found ) => found[ 1 ] );
ok( 'CLAUDE.md §Update triggers has docs links', links.length > 0 );
const dead = links.filter( ( link ) => ! resolves( link ) );
ok( 'every one of them resolves', dead.length === 0, dead.join( '\n       ' ) );

console.log( 'TM4 — every shipped file is accounted for' );
const sample = { triggers: [ { files: [ 'a.php' ] } ], exempt: [ { path: 'libs/', reason: 'vendored' } ] };
const exempting = ( exemptPath, reason ) => ( { triggers: sample.triggers, exempt: [ { path: exemptPath, reason } ] } );
function coverage( label, files, map, expected ) {
	const found = coverageProblems( files, map );
	ok( label, JSON.stringify( found ) === JSON.stringify( expected ), JSON.stringify( found ) );
}
coverage( 'a mapped file and an exempt folder pass', [ 'a.php', 'libs/x/y.php' ], sample, [] );
coverage( 'a whole file is mapped', [ 'a.php', 'w.php', 'libs/x.php' ], { triggers: [ { files: [ 'a.php' ], wholeFiles: [ 'w.php' ] } ], exempt: sample.exempt }, [] );
coverage( 'a new file fails', [ 'a.php', 'libs/x.php', 'new.php' ], sample, [ 'no entry and no exempt line: new.php' ] );
coverage( 'an exempt line needs a reason', [ 'a.php', 'b' ], exempting( 'b', ' ' ), [ 'exempt line with no reason: b' ] );
coverage( 'a stale exempt line fails', [ 'a.php' ], sample, [ 'exempt line covers no shipped file: libs/' ] );
coverage( 'an exempt file may not also be in an entry', [ 'a.php' ], exempting( 'a.php', 'x' ), [ 'exempt line covers a file in an entry: a.php' ] );
ok( 'a .distignore name excludes at any depth', ! isShipped( 'tools/x.js' ) && ! isShipped( 'includes/docs/x.md' ) && ! isShipped( 'x.code-workspace' ) );
ok( 'other files ship', isShipped( 'includes/x.php' ) && isShipped( 'docs-x.md' ) );
ok( '.distignore holds only slashless patterns', distignore.every( ( pattern ) => ! /[\/?[]/.test( pattern ) ), distignore.join( ', ' ) );
// A staged deletion leaves the list; a file deleted but not yet staged is skipped here.
const shipped = execFileSync( 'git', [ 'ls-files', '-z' ], { cwd: root, encoding: 'utf8' } )
	.split( '\0' )
	.filter( ( file ) => file && isShipped( file ) && fs.existsSync( path.join( root, file ) ) );
ok( 'git lists shipped files', shipped.includes( 'autoload.php' ), shipped.length + ' files' );
const uncovered = coverageProblems( shipped, map );
ok( 'the shipped tree is covered', uncovered.length === 0, uncovered.join( '\n       ' ) );

console.log( 'TM5 — `anywhere` symbols at commit time' );
const os = require( 'os' );
const repo = fs.mkdtempSync( path.join( os.tmpdir(), 'bws-trigger-map-test-' ) );
const git = ( ...args ) => execFileSync( 'git', [ '-c', 'user.name=t', '-c', 'user.email=t@example.com', ...args ], { cwd: repo, stdio: 'ignore' } );
try {
	git( 'init' );
	git( 'commit', '--allow-empty', '--no-verify', '-m', 'base' );
	fs.mkdirSync( path.join( repo, 'includes' ) );
	fs.writeFileSync( path.join( repo, 'includes/new-reader.php' ), '<?php\n$n = bws_clamp_limit( 2 );\n$c = $block->context;\n' );
	git( 'add', '.' );
	const steps = manualSteps( [ path.join( root, 'includes/new-reader.php' ) ], 'HEAD', '', repo );
	ok( 'a new file calling a listed symbol fires the entry', steps.includes( '`limit` interpretation change' ), steps );
	ok( 'a symbol led by punctuation matches after a variable', steps.includes( 'Block-CONTEXT key change' ), steps );
	ok( 'an entry whose symbols are absent stays quiet', ! steps.includes( 'Term-archive' ), steps );
	// base-shared.php is listed by the LEAF entry, which has no manual step.
	fs.mkdirSync( path.join( repo, 'includes/tags' ) );
	fs.writeFileSync( path.join( repo, 'includes/tags/base-shared.php' ), '<?php\n$f = bws_get_text_field_options();\n' );
	git( 'add', '.' );
	const listed = manualSteps( [ path.join( root, 'includes/tags/base-shared.php' ) ], 'HEAD', '', repo );
	ok( 'a listed file prints a symbol hit with no manual step', listed.includes( 'Field-option LEAF' ), listed );
} finally {
	fs.rmSync( repo, { recursive: true, force: true } );
}

console.log( failures ? '\n' + failures + ' failure(s)' : '\nall passed' );
process.exit( failures ? 1 : 0 );
