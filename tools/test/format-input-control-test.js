/**
 * bws-format-input escaping: only `:` and `|` are escaped on the wire, so a date
 * format's own backslash reaches PHP as typed. Run: node tools/test/format-input-control-test.js
 */
const assert = require( 'assert' );
const src = require( 'fs' ).readFileSync( __dirname + '/../../assets/js/format-input-control.js', 'utf8' );
const grab = ( name ) => {
	const start = src.indexOf( 'function ' + name );
	const end = src.search( new RegExp( 'function ' + name + '[\\s\\S]*?\\n\\t\\}' ) );
	assert( start >= 0 && end >= 0, name + ' not found' );
	return src.slice( start ).match( /^[\s\S]*?\n\t\}/ )[ 0 ];
};
const escape = eval( '(' + grab( 'escapeForTagString' ) + ')' );
const unescape = eval( '(' + grab( 'unescapeFromTagString' ) + ')' );

assert.strictEqual( escape( String.raw`F j \a\t g:i A` ), String.raw`F j \a\t g\:i A` );
assert.strictEqual( escape( 'Quote | Sales' ), String.raw`Quote \| Sales` );
for ( const typed of [ String.raw`F j \a\t g:i A`, String.raw`g\:i`, String.raw`a\b|c:d` ] ) {
	assert.strictEqual( unescape( escape( typed ) ), typed );
}
console.log( 'format-input-control: passed' );
