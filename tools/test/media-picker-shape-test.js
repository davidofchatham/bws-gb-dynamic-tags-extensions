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

console.log( failures ? '\n' + failures + ' FAILED' : '\nall passed' );
process.exit( failures ? 1 : 0 );
