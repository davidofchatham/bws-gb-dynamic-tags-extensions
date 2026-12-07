/**
 * JS side of the slot-removal harness: remove every slot of every generated tag through the
 * control's SHIPPED removeSlotFrom() and print what each removal leaves.
 *
 * Paired with tools/test/slot-removal-test.php, which generates the tags, writes them to the
 * file named on the command line, and resolves the results through the PHP slot walk.
 *
 * Loads the shipped files as slot-fold-repeater-test.js does (same stubs, enqueue order),
 * so the removal under test is the one the editor runs, never a port.
 *
 * Input:  { confs: { <family>: <fold config> }, tags: [ [ family, { A: wire, ... } ], ... ] }
 * Output: [ [ { A: wire, ... } per removed slot 1..count ], ... ] in tag order.
 *
 * Not a harness: prints, never asserts.
 *
 * @package BWS_Dynamic_Tags
 */

'use strict';

const fs = require( 'fs' );
const path = require( 'path' );
const vm = require( 'vm' );

const root = path.resolve( __dirname, '../..' );

global.window = {};
global.wp = {
	hooks: { addFilter: function () {} },
	element: {
		createElement: function () { return null; },
		Fragment: 'F',
		useEffect: function () {},
		useState: function ( init ) { return [ init, function () {} ]; }
	},
	components: { SelectControl: {}, TextControl: {}, Button: {}, ComboboxControl: {}, Flex: {}, FlexItem: {} },
	i18n: { __: function ( s ) { return s; }, sprintf: function ( f, v ) { return f.replace( '%s', v ); } }
};
global.window.wp = global.wp;

function load( relative ) {
	const file = path.join( root, relative );
	vm.runInThisContext( fs.readFileSync( file, 'utf8' ), { filename: file } );
}

// Enqueue order, as slot-fold-repeater-test.js loads it.
load( 'assets/js/option-group.js' );
load( 'assets/js/serialization-order-normalizer.js' );
load( 'assets/js/slot-fold-grammar.js' );
load( 'assets/js/slot-fold-migrate.js' );
load( 'assets/js/option-nodes.js' );
load( 'assets/js/focus-after.js' );
load( 'assets/js/slot-fold-control.js' );

const rep = global.window.bwsSlotFoldRepeater;
if ( ! rep || 'function' !== typeof rep.removeSlotFrom ) {
	console.error( 'window.bwsSlotFoldRepeater.removeSlotFrom missing: control did not load' );
	process.exit( 2 );
}

const input = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) );
const confs = {};
Object.keys( input.confs ).forEach( function ( family ) {
	confs[ family ] = rep.foldConfig( { fold: input.confs[ family ] } );
} );

const out = input.tags.map( function ( t ) {
	const conf = confs[ t[ 0 ] ];
	const state = t[ 1 ];
	const count = rep.slotCount( state, conf );
	const after = [];
	for ( let n = 1; n <= count; n++ ) {
		after.push( rep.removeSlotFrom( n, state, count, conf ) );
	}
	return after;
} );

process.stdout.write( JSON.stringify( out ) );
