/**
 * The matcher over the trigger map (tools/triggers/map.json). Anything that reads the map for a
 * file goes through matchFile(), so there is one answer to "which triggers does this file fire".
 * The edit-time hook (.claude/hooks/trigger-map-edit.js) then narrows those entries by symbol.
 *
 * Lookup: `node tools/triggers/match.js <file>`
 */
'use strict';

const path = require( 'path' );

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

/** Every entry naming the file. */
function matchFile( file ) {
	const wanted = repoPath( file );
	return triggers().filter( ( entry ) => entry.files.includes( wanted ) );
}

/** Every file some entry names. */
function mappedFiles() {
	return [ ...new Set( triggers().flatMap( ( entry ) => entry.files ) ) ];
}

/** One entry as printed text. */
function describe( entry ) {
	const lines = [ entry.name ];
	if ( entry.symbols ) { lines.push( '  symbols: ' + entry.symbols.join( ', ' ) ); }
	for ( const harness of entry.harnesses || [] ) {
		lines.push( '  run: ' + ( harness.endsWith( '.js' ) ? 'node' : 'php' ) + ' tools/test/' + harness );
	}
	if ( entry.manual ) { lines.push( '  manual: ' + entry.manual ); }
	if ( entry.rules ) { lines.push( '  rules: ' + entry.rules ); }
	return lines.join( '\n' );
}

module.exports = { root, repoPath, worktreeOf, matchFile, mappedFiles, describe };

if ( require.main === module ) {
	const file = process.argv[ 2 ];
	if ( ! file ) {
		console.error( 'Usage: node tools/triggers/match.js <file>' );
		process.exit( 2 );
	}
	const entries = matchFile( path.resolve( file ) );
	console.log( entries.length ? entries.map( describe ).join( '\n\n' ) : 'No trigger entries for ' + file );
}
