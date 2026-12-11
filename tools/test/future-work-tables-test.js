/**
 * Every table row in docs/future-work.md has as many cells as its header.
 * GitHub splits on every unescaped pipe, inside a code span too, so this does the same.
 * Run: node tools/test/future-work-tables-test.js
 */
'use strict';

const fs = require( 'fs' );
const path = require( 'path' );

const file = path.resolve( __dirname, '../../docs/future-work.md' );
let columns = 0;
let fenced = false;
let rows = 0;
const bad = [];

fs.readFileSync( file, 'utf8' ).split( /\r?\n/ ).forEach( ( line, i ) => {
	if ( line.trimStart().startsWith( '```' ) ) { fenced = ! fenced; }
	if ( fenced || ! line.startsWith( '|' ) ) { columns = 0; return; }
	const cells = line.trim().replace( /^\||(?<!\\)\|$/g, '' ).split( /(?<!\\)\|/ ).length;
	rows++;
	columns = columns || cells;
	if ( cells !== columns ) { bad.push( `docs/future-work.md:${ i + 1 }: ${ cells } cells, header has ${ columns }` ); }
} );

if ( ! rows ) { bad.push( 'docs/future-work.md: no table rows found' ); }
bad.forEach( ( message ) => console.log( 'FAIL ' + message ) );
console.log( `${ rows } rows, ${ bad.length } failures` );
process.exit( bad.length ? 1 : 0 );
