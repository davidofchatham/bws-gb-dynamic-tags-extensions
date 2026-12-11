/**
 * The matcher over the trigger map (tools/triggers/map.json). Anything that reads the map for a
 * file goes through matchFile(), so there is one answer to "which triggers does this file fire".
 * The edit-time hook (.claude/hooks/trigger-map-edit.js) and the commit-time step list then narrow
 * those entries by symbol (touches.js).
 *
 * An entry's `wholeFiles` fire on any edit even when it has `symbols`; the symbols narrow `files`.
 * Its `anywhere` symbols also fire it from shipped code it does not list, when a changed line names
 * one. That needs the change itself, so the lookup below does not show it.
 *
 * Lookup: `node tools/triggers/match.js <file>...`
 */
'use strict';

const path = require( 'path' );
const { execFileSync } = require( 'child_process' );
const { lines, region, touches, mentions } = require( './touches.js' );

const root = path.resolve( __dirname, '../..' );
const WORKTREE = /^(?:\.worktrees|\.claude\/worktrees)\/[^/]+\//;

const fromRoot = ( file ) => path.relative( root, path.resolve( root, file ) ).split( path.sep ).join( '/' );

/** The worktree folder `file` sits in, ending in a slash, or ''. */
const worktreeOf = ( file ) => ( WORKTREE.exec( fromRoot( file ) + '/' ) || [ '' ] )[ 0 ];

/** `file` (absolute or repo-relative) as the map spells it. A worktree's copy is the same file. */
function repoPath( file ) {
	return fromRoot( file ).replace( WORKTREE, '' );
}

const triggers = () => require( './map.json' ).triggers;

/** Every file one entry names. */
const filesOf = ( entry ) => ( entry.files || [] ).concat( entry.wholeFiles || [] );

/** Every entry naming the file. */
function matchFile( file ) {
	const wanted = repoPath( file );
	return triggers().filter( ( entry ) => filesOf( entry ).includes( wanted ) );
}

// Where `anywhere` symbols are read: the PHP and JS a release ships.
const SHIPPED = /^(?:(?:includes|assets)\/.*\.(?:php|js)|[^/]+\.php)$/;

/** Every tracked file `anywhere` symbols are read in, exempt ones included. Throws if git fails. */
const shippedFiles = () => execFileSync( 'git', [ 'ls-files', '-z' ], { cwd: root, encoding: 'utf8' } )
	.split( '\0' ).filter( ( file ) => SHIPPED.test( file ) );

/** Whether a change to the file can fire anything. */
const watches = ( file ) => SHIPPED.test( repoPath( file ) ) || matchFile( file ).length > 0;

/**
 * What the changed `regions` of one file fire: `fired` and `named` (no symbol touched) from the
 * entries listing it, `reached` every entry an `anywhere` symbol fired, listed or not. Null
 * `regions` fires every listed entry.
 */
function judge( file, regions ) {
	const name = repoPath( file );
	const listed = matchFile( file );
	const reached = regions && SHIPPED.test( name ) ? triggers().filter( ( entry ) => mentions( entry, regions ) ) : [];
	const hit = ( entry ) => ! regions || touches( entry, name, regions ) || reached.includes( entry );
	return {
		fired: listed.filter( hit ),
		named: listed.filter( ( entry ) => ! hit( entry ) ),
		reached,
	};
}

/** Every file some entry names. */
function mappedFiles() {
	return [ ...new Set( triggers().flatMap( filesOf ) ) ];
}

/** One entry as printed text. */
function describe( entry ) {
	const lines = [ entry.name ];
	if ( entry.symbols ) { lines.push( '  symbols: ' + entry.symbols.join( ', ' ) ); }
	if ( entry.wholeFiles ) { lines.push( '  any edit: ' + entry.wholeFiles.join( ', ' ) ); }
	if ( entry.anywhere ) { lines.push( '  from any shipped file: ' + entry.anywhere.join( ', ' ) ); }
	for ( const harness of entry.harnesses || [] ) {
		lines.push( '  run: ' + ( harness.endsWith( '.js' ) ? 'node' : 'php' ) + ' tools/test/' + harness );
	}
	if ( entry.manual ) { lines.push( '  manual: ' + entry.manual ); }
	if ( entry.rules ) { lines.push( '  rules: ' + entry.rules ); }
	return lines.join( '\n' );
}

/**
 * The changed regions of one file between `before` and `after` ('' is the index), one per hunk,
 * or null when git cannot give them.
 */
function regionsOf( name, before, after, cwd ) {
	const options = { cwd, encoding: 'utf8', maxBuffer: 32 * 1024 * 1024, stdio: [ 'ignore', 'pipe', 'ignore' ] };
	const blob = ( rev ) => {
		try { return lines( execFileSync( 'git', [ 'show', rev + ':' + name ], options ).replace( /\r\n/g, '\n' ) ); } catch ( e ) { return []; }
	};
	let diff;
	try {
		const range = after ? [ before, after ] : [ '--cached', before ];
		diff = execFileSync( 'git', [ 'diff', '-U0', '--no-renames', '--no-ext-diff', ...range, '--', ':/' + name ], options );
	} catch ( e ) {
		return null;
	}
	const a = blob( before );
	const b = blob( after );
	// A hunk header gives each side's first line and count; a count of 0 means nothing on that side.
	return [ ...diff.matchAll( /^@@ -(\d+)(?:,(\d+))? \+(\d+)(?:,(\d+))? @@/gm ) ].map( ( [ , from, count = 1, to, added = 1 ] ) =>
		region( [ [ a, from - 1, from - 1 + Number( count ) ], [ b, to - 1, to - 1 + Number( added ) ] ].filter( ( side ) => side[ 2 ] > side[ 1 ] ) )
	);
}

/**
 * The testbed and manual steps owed for the change to these files, each entry once, or ''. An entry
 * whose symbols the change does not touch is named only. A change git cannot show fires every entry.
 * An `anywhere` hit is printed with or without a manual step: nothing else reports it for an edit
 * the edit-time hook did not see.
 */
function manualSteps( files, before, after, cwd = root ) {
	const fired = new Set();
	const named = new Set();
	const reached = new Set();
	for ( const file of files ) {
		if ( ! watches( file ) ) { continue; }
		const found = judge( file, regionsOf( repoPath( file ), before, after, cwd ) );
		found.fired.filter( ( entry ) => entry.manual ).forEach( ( entry ) => fired.add( entry ) );
		found.named.filter( ( entry ) => entry.manual ).forEach( ( entry ) => named.add( entry ) );
		found.reached.forEach( ( entry ) => reached.add( entry ) );
	}
	// Harnesses are left out: the pre-commit hook runs them all.
	const step = ( entry ) => describe( { name: entry.name, manual: entry.manual, rules: entry.rules } );
	const out = [ ...fired ].map( step );
	const outside = [ ...reached ].filter( ( entry ) => ! fired.has( entry ) );
	if ( outside.length ) { out.push( 'Fired by a symbol on a changed line:', ...outside.map( step ) ); }
	const rest = [ ...named ].filter( ( entry ) => ! fired.has( entry ) && ! reached.has( entry ) ).map( ( entry ) => entry.name );
	if ( rest.length ) { out.push( 'Candidate triggers, no listed symbol touched: ' + rest.join( '; ' ) ); }
	return out.join( '\n\n' );
}

/** The files a git diff command lists, as paths the matcher takes. Throws if git fails. */
function gitFiles( args, cwd ) {
	const out = execFileSync( 'git', [ ...args, '--name-only', '--no-renames', '-z' ], { cwd, encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'ignore' ] } );
	return out.split( '\0' ).filter( Boolean ).map( ( name ) => path.join( root, name ) );
}

// WordPress reads the main file's header comment, so a comment edit there can change behavior.
const HEADER_FILE = 'bws-gb-dynamic-tags-extensions.php';

/** `php -w` of a git blob, or null when git or php cannot give it. */
function stripped( spec, cwd ) {
	const options = { cwd, maxBuffer: 32 * 1024 * 1024, stdio: [ 'pipe', 'pipe', 'ignore' ] };
	try {
		const input = execFileSync( 'git', [ 'show', spec ], options );
		return execFileSync( 'php', [ '-w' ], { ...options, input } ).toString();
	} catch ( e ) {
		return null;
	}
}

/** `files` without the PHP files whose code is the same at `before` and `after` ('' is the index). */
function codeChanged( files, before, after, cwd = root ) {
	return files.filter( ( file ) => {
		const name = repoPath( file );
		if ( ! name.endsWith( '.php' ) || name === HEADER_FILE ) { return true; }
		const old = stripped( before + ':' + name, cwd );
		return old === null || old !== stripped( after + ':' + name, cwd );
	} );
}

module.exports = { root, repoPath, worktreeOf, filesOf, matchFile, watches, judge, mappedFiles, shippedFiles, describe, manualSteps, gitFiles, codeChanged };

if ( require.main === module ) {
	const files = process.argv.slice( 2 );
	if ( ! files.length ) {
		console.error( 'Usage: node tools/triggers/match.js <file>... | --staged' );
		process.exit( 2 );
	}
	if ( files[ 0 ] === '--staged' ) {
		const steps = manualSteps( codeChanged( gitFiles( [ 'diff', '--cached' ] ), 'HEAD', '' ), 'HEAD', '' );
		if ( steps ) { console.log( 'Testbed and manual steps for the staged files (not blocking):\n\n' + steps ); }
		process.exit( 0 );
	}
	const found = files.map( ( file ) => ( { file, entries: matchFile( path.resolve( file ) ) } ) );
	const entries = [ ...new Set( found.flatMap( ( one ) => one.entries ) ) ];
	const unmapped = found.filter( ( one ) => ! one.entries.length ).map( ( one ) => 'No trigger entries for ' + one.file );
	console.log( [ ...entries.map( describe ), ...unmapped ].join( '\n\n' ) );
}
