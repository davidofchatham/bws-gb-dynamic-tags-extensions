/**
 * The matcher over the trigger map (tools/triggers/map.json). Anything that reads the map for a
 * file goes through matchFile(), so there is one answer to "which triggers does this file fire".
 *
 * Lookup: `node tools/triggers/match.js <file>`
 */
'use strict';

const path = require( 'path' );

const root = path.resolve( __dirname, '../..' );

/** Every entry naming the file. `file` is absolute or repo-relative. */
function matchFile( file ) {
	const wanted = path.relative( root, path.resolve( root, file ) ).split( path.sep ).join( '/' );
	return require( './map.json' ).triggers.filter( ( entry ) => entry.files.includes( wanted ) );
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

module.exports = { matchFile, describe };

if ( require.main === module ) {
	const file = process.argv[ 2 ];
	if ( ! file ) {
		console.error( 'Usage: node tools/triggers/match.js <file>' );
		process.exit( 2 );
	}
	const entries = matchFile( path.resolve( file ) );
	console.log( entries.length ? entries.map( describe ).join( '\n\n' ) : 'No trigger entries for ' + file );
}
