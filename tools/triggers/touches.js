/**
 * Whether a change touches a trigger entry's symbols: the changed lines name one, or they sit
 * inside its declaration. Shared by the edit-time hook and the commit-time step list.
 */
'use strict';

const escape = ( text ) => text.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
const lines = ( text ) => text.split( '\n' );
const indent = ( line ) => line.length - line.trimStart().length;
// Bounded only at an end that is a word character: `->context` follows a variable name.
const word = ( name, flags ) => new RegExp(
	( /^\w/.test( name ) ? '(?<!\\w)' : '' ) + escape( name ) + ( /\w$/.test( name ) ? '(?!\\w)' : '' ),
	flags
);

/** A line that declares `name`: a function, or a constant or variable holding a block. */
function declares( line, name ) {
	const n = escape( name );
	return new RegExp(
		'\\bfunction\\s*&?\\s*' + n + '(?!\\w)|(?<!\\w)' + n + '\\s*[=:]\\s*(?:async\\s+)?(?:function\\b|\\(|array\\(|\\[|\\{)'
	).test( line );
}

/** The lines opening each block around line `i`, read by indentation. */
function openers( all, i ) {
	const found = [];
	let level = indent( all[ i ] );
	// shortcut: unindented heredoc or string content inside a function hides it; parse if that bites.
	for ( let j = i - 1; j >= 0 && level > 0; j-- ) {
		const line = all[ j ];
		if ( ! line.trim() || /^\s*(\)|\{|\/\/|\/\*|\*)/.test( line ) ) { continue; }
		if ( indent( line ) < level ) {
			level = indent( line );
			found.push( line );
		}
	}
	return found;
}

/** The changed lines of one hunk and the lines enclosing them. `sides` is [ [ lines, from, to ] ]. */
function region( sides ) {
	const changed = [];
	const around = new Set();
	for ( const [ all, from, to ] of sides ) {
		for ( let i = from; i < Math.min( to, all.length ); i++ ) {
			changed.push( all[ i ] );
			if ( all[ i ].trim() ) { openers( all, i ).forEach( ( line ) => around.add( line ) ); }
		}
	}
	return { text: changed.join( '\n' ), around: [ ...around ] };
}

/** Whether `entry` fires for `file` (repo-relative) given the regions that changed in it. */
function touches( entry, file, regions ) {
	if ( ! entry.symbols || ( entry.wholeFiles || [] ).includes( file ) ) { return true; }
	return entry.symbols.some( ( symbol ) => regions.some( ( { text, around } ) =>
		word( symbol ).test( text ) || around.some( ( line ) => declares( line, symbol ) )
	) );
}

/** Whether a changed line names one of `entry`'s `anywhere` symbols. */
function mentions( entry, regions ) {
	return ( entry.anywhere || [] ).some( ( symbol ) => regions.some( ( { text } ) => word( symbol ).test( text ) ) );
}

module.exports = { escape, lines, indent, word, declares, region, touches, mentions };
