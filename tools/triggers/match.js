/**
 * The matcher over the trigger map (tools/triggers/map.json). Anything that reads the map for a
 * file goes through matchFile(), so there is one answer to "which triggers does this file fire".
 * The edit-time hook (.claude/hooks/trigger-map-edit.js) then narrows those entries by symbol.
 *
 * An entry's `wholeFiles` fire on any edit even when it has `symbols`; the symbols narrow `files`.
 *
 * Lookup: `node tools/triggers/match.js <file>`
 */
'use strict';

const path = require( 'path' );
const { execFileSync } = require( 'child_process' );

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

/** Every file some entry names. */
function mappedFiles() {
	return [ ...new Set( triggers().flatMap( filesOf ) ) ];
}

/** One entry as printed text. */
function describe( entry ) {
	const lines = [ entry.name ];
	if ( entry.symbols ) { lines.push( '  symbols: ' + entry.symbols.join( ', ' ) ); }
	if ( entry.wholeFiles ) { lines.push( '  any edit: ' + entry.wholeFiles.join( ', ' ) ); }
	for ( const harness of entry.harnesses || [] ) {
		lines.push( '  run: ' + ( harness.endsWith( '.js' ) ? 'node' : 'php' ) + ' tools/test/' + harness );
	}
	if ( entry.manual ) { lines.push( '  manual: ' + entry.manual ); }
	if ( entry.rules ) { lines.push( '  rules: ' + entry.rules ); }
	return lines.join( '\n' );
}

/** The testbed and manual steps owed for these files, each entry once, or ''. */
function manualSteps( files ) {
	const entries = [ ...new Set( files.flatMap( matchFile ) ) ].filter( ( entry ) => entry.manual );
	// Harnesses are left out: the pre-commit hook runs them all.
	return entries.map( ( entry ) => describe( { name: entry.name, manual: entry.manual, rules: entry.rules } ) ).join( '\n\n' );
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

module.exports = { root, repoPath, worktreeOf, filesOf, matchFile, mappedFiles, describe, manualSteps, gitFiles, codeChanged };

if ( require.main === module ) {
	const file = process.argv[ 2 ];
	if ( ! file ) {
		console.error( 'Usage: node tools/triggers/match.js <file> | --staged' );
		process.exit( 2 );
	}
	if ( file === '--staged' ) {
		const steps = manualSteps( codeChanged( gitFiles( [ 'diff', '--cached' ] ), 'HEAD', '' ) );
		if ( steps ) { console.log( 'Testbed and manual steps for the staged files (not blocking):\n\n' + steps ); }
		process.exit( 0 );
	}
	const entries = matchFile( path.resolve( file ) );
	console.log( entries.length ? entries.map( describe ).join( '\n\n' ) : 'No trigger entries for ' + file );
}
