/**
 * Harness for the fallback picker's value shape (assets/js/image-tag-controls.js, FW-197).
 * Run: `node tools/test/media-picker-shape-test.js` (exits non-zero on failure).
 *
 * WHAT IT HOLDS. `write()` produces the one authored shape `media,<ID>`, and `read()` takes all
 * three stored shapes (`media,<ID>`, a bare id, a legacy URL) back to what the control shows, so
 * an old tag opens with its image. The reader's PHP twin is `bws_media_fallback_id()`, held by
 * `media-fallback-test.php`.
 *
 * WHAT IT DOES NOT HOLD. The control rendering the picture, and the media frame itself: editor
 * only, measured in the testbed editor (text-test-matrix.md T8.29 to T8.33).
 */
'use strict';

const fs = require( 'fs' );
const path = require( 'path' );
const vm = require( 'vm' );

// No `wp` global: the file must still publish its helpers, then stop before registering.
const sandbox = { window: {} };
sandbox.window.window = sandbox.window;
vm.runInNewContext(
	fs.readFileSync( path.resolve( __dirname, '../../assets/js/image-tag-controls.js' ), 'utf8' ),
	sandbox
);
const shape = sandbox.window.bwsMediaFallbackShape;

let failures = 0;
function eq( label, expected, actual ) {
	const ok = JSON.stringify( expected ) === JSON.stringify( actual );
	if ( ! ok ) { failures++; }
	console.log( ( ok ? '  ok   ' : '  FAIL ' ) + label + ( ok ? '' : '\n       expected ' + JSON.stringify( expected ) + '\n       actual   ' + JSON.stringify( actual ) ) );
}

if ( ! shape ) { console.log( '  FAIL window.bwsMediaFallbackShape is not published' ); process.exit( 1 ); }

console.log( 'MP1 — write' );
eq( 'attachment id → media,<ID>', 'media,12', shape.write( 12 ) );
eq( 'numeric string id → media,<ID>', 'media,12', shape.write( '12' ) );

console.log( 'MP2 — read' );
eq( 'media,<ID> → id', { id: '12', url: '' }, shape.read( 'media,12' ) );
eq( 'bare id → id', { id: '12', url: '' }, shape.read( '12' ) );
eq( 'legacy URL → url', { id: '', url: 'https://x.test/a.jpg' }, shape.read( 'https://x.test/a.jpg' ) );
eq( 'absent → nothing', { id: '', url: '' }, shape.read( undefined ) );
eq( 'malformed media,abc → nothing', { id: '', url: '' }, shape.read( 'media,abc' ) );

console.log( 'MP3 — round trip' );
eq( 'read(write(id)) gives the id back', '7', shape.read( shape.write( 7 ) ).id );

console.log( 'MP4 — the media ROOT picker (FW-197)' );
// A stubbed editor: the file registers a root-argument control under the name the root row declares,
// and it writes the attachment id ALONE (the chain spells `media,<ID>`), unlike the fallback's `media,<ID>`.
const frames = [];
const ed = { window: {} };
ed.window.window = ed.window;
ed.window.wp = ed.wp = {
	hooks: { addFilter: function () {} },
	element: { createElement: function ( type, props ) { return { type: type, props: props || {}, children: Array.prototype.slice.call( arguments, 2 ) }; }, Fragment: 'F' },
	components: { Button: 'Button', BaseControl: 'BaseControl' },
	i18n: { __: function ( s ) { return s; } },
	media: function ( opts ) {
		const f = { opts: opts, handlers: {}, on: function ( ev, fn ) { f.handlers[ ev ] = fn; }, open: function () {},
			state: function () { return { get: function () { return { first: function () { return { toJSON: function () { return { id: 57 }; } }; } }; } }; } };
		frames.push( f );
		return f;
	}
};
vm.runInNewContext( fs.readFileSync( path.resolve( __dirname, '../../assets/js/image-tag-controls.js' ), 'utf8' ), ed );
const RootPicker = ( ed.window.bwsRootArgControls || {} )[ 'bws-media-picker' ];
eq( 'registered under the control name the media root declares', 'function', typeof RootPicker );

// Components are plain functions of props, so rendering is calling them down the tree.
function render( n ) {
	if ( n && 'function' === typeof n.type ) { return render( n.type( n.props ) ); }
	if ( n && n.children ) { n.children = n.children.map( render ); }
	return n;
}
function findButton( node, label ) {
	let hit = null;
	( function walk( n ) {
		if ( ! n || hit ) { return; }
		if ( Array.isArray( n ) ) { n.forEach( walk ); return; }
		if ( n.props && 'Button' === n.type && n.children.indexOf( label ) !== -1 ) { hit = n; return; }
		( n.children || [] ).forEach( walk );
	}( node ) );
	return hit;
}
let wrote;
const empty = render( ed.window.wp.element.createElement( RootPicker, { label: 'Media', value: '', onChange: function ( v ) { wrote = v; } } ) );
const select = findButton( empty, 'Select Media' );
eq( 'an empty root offers Select Media', true, !! select );
select.props.onClick();
eq( 'the frame is not limited to images (the item read renders audio and PDF thumbnails)', {}, frames[ 0 ].opts.library );
frames[ 0 ].handlers.select();
eq( 'picking writes the id alone', '57', wrote );
const filled = render( ed.window.wp.element.createElement( RootPicker, { label: 'Media', value: '57', onChange: function ( v ) { wrote = v; } } ) );
const remove = findButton( filled, 'Remove' );
remove.props.onClick();
eq( 'Remove clears the argument', '', wrote );

console.log( failures ? '\n' + failures + ' FAILED' : '\nall passed' );
process.exit( failures ? 1 : 0 );
