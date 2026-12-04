/**
 * PreToolUse hook: puts the trigger-map entries for an edit into the editing agent's context.
 * Registered in .claude/settings.json; pinned by tools/test/trigger-hook-test.js.
 *
 * An entry without symbols fires on any edit to its files, as do an entry's `wholeFiles`. Otherwise an
 * entry with symbols fires when the edit touches one: the changed lines name it, or they sit inside
 * its declaration. A listed file with no symbol touched gets the entry's name only. Each prints once
 * per agent per session.
 *
 * PreToolUse because the file on disk is still the old one, so the edit's own input locates the
 * change. It never blocks: it always exits 0 and sets no permission decision.
 *
 * Edits made through Bash or ctx_execute are not seen here.
 */
'use strict';

const fs = require( 'fs' );
const os = require( 'os' );
const path = require( 'path' );
const crypto = require( 'crypto' );

const escape = ( text ) => text.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
const lines = ( text ) => text.split( '\n' );
const lf = ( text ) => String( text || '' ).replace( /\r\n/g, '\n' );
const indent = ( line ) => line.length - line.trimStart().length;
const word = ( name, flags ) => new RegExp( '(?<!\\w)' + escape( name ) + '(?!\\w)', flags );
const symbolName = ( namePath ) => String( namePath || '' ).replace( /\[\d+\]$/, '' ).split( '/' ).pop();

function read( file ) {
	try { return lf( fs.readFileSync( file, 'utf8' ) ); } catch ( e ) { return ''; }
}

// --- What the edit changes, as [ before, after ] pairs ----------------------

/** One pair per place `needle` (a global RegExp) matches, each with only that place replaced. */
function replacements( before, needle, replace, all ) {
	const found = [ ...before.matchAll( needle ) ];
	return found.slice( 0, all ? found.length : 1 ).map( ( match ) => [
		before,
		before.slice( 0, match.index ) + replace( match ) + before.slice( match.index + match[ 0 ].length ),
	] );
}

/** Serena's needle as a global JavaScript pattern, or null if it uses syntax only Python has. */
function compile( needle, regex ) {
	// Leading inline flags are dropped (`m` and `s` are always on) and Python's named group is respelled.
	const source = regex ? needle.replace( /^\(\?[ms]+\)/, '' ).replace( /\(\?P</g, '(?<' ) : escape( needle );
	try { return new RegExp( source, 'gms' ); } catch ( e ) { return null; }
}

/** The pairs for a needle and replacement. A needle that cannot be located is checked as bare text. */
function needlePairs( before, needle, repl, regex, all ) {
	const pattern = compile( needle, regex );
	const found = pattern && needle ? replacements( before, pattern, ( match ) => (
		regex ? repl.replace( /\$!(\d+)/g, ( whole, n ) => match[ n ] || '' ) : repl
	), all ) : [];
	return found.length ? found : [ [ '', needle + '\n' + repl ] ];
}

/** A line that declares `name`: a function, or a constant or variable holding a block. */
function declares( line, name ) {
	const n = escape( name );
	return new RegExp(
		'\\bfunction\\s*&?\\s*' + n + '(?!\\w)|(?<!\\w)' + n + '\\s*[=:]\\s*(?:async\\s+)?(?:function\\b|\\(|array\\(|\\[|\\{)'
	).test( line );
}

/** First and one-past-last line of the symbol's declaration, or null. Reads the block by indentation. */
function block( all, name ) {
	const start = all.findIndex( ( line ) => declares( line, name ) );
	if ( start < 0 ) { return null; }
	let end = start + 1;
	while ( end < all.length && ( ! all[ end ].trim() || indent( all[ end ] ) > indent( all[ start ] ) || /^\s*\)/.test( all[ end ] ) ) ) { end++; }
	if ( end < all.length && indent( all[ end ] ) === indent( all[ start ] ) && /^\s*[}\])]/.test( all[ end ] ) ) { end++; }
	return [ start, end ];
}

/** The pairs for a Serena symbol tool. */
function symbolPairs( before, tool, input ) {
	const name = symbolName( input.name_path || input.name_path_pattern );
	const body = lf( input.body );
	const all = lines( before );
	const at = name && block( all, name );
	if ( ! at ) { return [ [ '', name + '\n' + body ] ]; }
	const [ start, end ] = at;
	const splice = ( from, to, text ) => [ before, all.slice( 0, from ).concat( text, all.slice( to ) ).join( '\n' ) ];
	if ( tool === 'replace_symbol_body' ) {
		// A body at column 0 for an indented symbol is indented to match, so only real changes differ.
		const pad = all[ start ].slice( 0, indent( all[ start ] ) );
		const placed = indent( body ) ? lines( body ) : lines( body ).map( ( line ) => line && pad + line );
		return [ splice( start, end, placed ) ];
	}
	if ( tool === 'insert_before_symbol' ) { return [ splice( start, start, lines( body ) ) ]; }
	if ( tool === 'insert_after_symbol' ) { return [ splice( end, end, lines( body ) ) ]; }
	return [ splice( start, end, [] ) ];
}

/** [ { file, pairs } ] for one tool call. */
function changes( toolName, input, matcher ) {
	const tool = toolName.replace( /^mcp__serena__/, '' );
	const resolve = ( file ) => path.resolve( matcher.root, file );
	const mapped = ( file ) => matcher.matchFile( file ).length > 0;

	if ( tool === 'replace_in_files' || tool === 'rename_symbol' ) {
		if ( input.dry_run ) { return []; }
		const rename = tool === 'rename_symbol';
		const regex = input.mode === 'regex';
		if ( ! rename && ! compile( lf( input.needle ), regex ) ) { throw new Error( 'needle is not a JavaScript pattern' ); }
		const given = input.relative_path || '';
		const tree = given ? matcher.worktreeOf( given ) : '';
		const scope = rename || ! given ? '' : matcher.repoPath( given );
		const named = rename && given ? [ matcher.repoPath( given ) ] : [];
		// shortcut: include/exclude globs and occurrence ids are ignored, so this can over-fire.
		return [ ...new Set( matcher.mappedFiles().concat( named ) ) ]
			.filter( ( file ) => ! scope || file === scope || file.startsWith( scope + '/' ) )
			.map( ( file ) => {
				const target = resolve( tree + file );
				const before = read( target );
				const found = rename
					? replacements( before, word( symbolName( input.name_path ), 'g' ), () => String( input.new_name ), true )
					: needlePairs( before, lf( input.needle ), lf( input.repl ), regex, true ).filter( ( pair ) => pair[ 0 ] );
				return { file: target, pairs: found };
			} )
			.filter( ( change ) => change.pairs.length );
	}

	const target = input.file_path || input.relative_path;
	if ( ! target || ! mapped( resolve( target ) ) ) { return []; }
	const file = resolve( target );
	const before = read( file );
	let pairs;
	if ( tool === 'Write' ) {
		pairs = [ [ before, lf( input.content ) ] ];
	} else if ( tool === 'Edit' ) {
		pairs = needlePairs( before, lf( input.old_string ), lf( input.new_string ), false, input.replace_all );
	} else if ( tool === 'replace_content' ) {
		pairs = needlePairs( before, lf( input.needle ), lf( input.repl ), input.mode === 'regex', input.allow_multiple_occurrences );
	} else {
		pairs = symbolPairs( before, tool, input );
	}
	return [ { file, pairs } ];
}

// --- What a change touches --------------------------------------------------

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

/** The changed lines of a pair and the lines enclosing them. */
function difference( [ before, after ] ) {
	const a = lines( before );
	const b = lines( after );
	let head = 0;
	while ( head < a.length && head < b.length && a[ head ] === b[ head ] ) { head++; }
	let tail = 0;
	while ( tail < a.length - head && tail < b.length - head && a[ a.length - 1 - tail ] === b[ b.length - 1 - tail ] ) { tail++; }
	// shortcut: one hunk, so a Write with two distant changes also checks everything between them.
	const changed = [];
	const around = new Set();
	for ( const side of [ a, b ] ) {
		for ( let i = head; i < side.length - tail; i++ ) {
			changed.push( side[ i ] );
			if ( side[ i ].trim() ) { openers( side, i ).forEach( ( line ) => around.add( line ) ); }
		}
	}
	return { text: changed.join( '\n' ), around: [ ...around ] };
}

function touches( entry, file, differences ) {
	if ( ! entry.symbols || ( entry.wholeFiles || [] ).includes( file ) ) { return true; }
	return entry.symbols.some( ( symbol ) => differences.some( ( { text, around } ) =>
		word( symbol ).test( text ) || around.some( ( line ) => declares( line, symbol ) )
	) );
}

// --- Once per agent per session ----------------------------------------------

const state = path.join( os.tmpdir(), 'bws-trigger-hook' );
const marker = ( payload, entry, kind ) => path.join( state, crypto.createHash( 'sha1' )
	.update( JSON.stringify( [ payload.session_id, payload.agent_id || '', entry.name, kind ] ) ).digest( 'hex' ) );

/** True the first time. `wx` keeps parallel edits from both winning; unwritable state prints again. */
function claim( file ) {
	try {
		fs.mkdirSync( state, { recursive: true } );
		fs.writeFileSync( file, '', { flag: 'wx' } );
	} catch ( e ) {
		return e.code !== 'EEXIST';
	}
	return true;
}

// ---------------------------------------------------------------------------

function context( payload ) {
	const matcher = require( '../../tools/triggers/match.js' );
	const fired = new Map();
	const candidates = new Map();
	for ( const { file, pairs } of changes( payload.tool_name, payload.tool_input, matcher ) ) {
		const differences = pairs.map( difference );
		const repo = matcher.repoPath( file );
		for ( const entry of matcher.matchFile( file ) ) {
			( touches( entry, repo, differences ) ? fired : candidates ).set( entry.name, { entry, file: repo } );
		}
	}
	const out = [];
	for ( const { entry, file } of fired.values() ) {
		if ( claim( marker( payload, entry, 'full' ) ) ) { out.push( 'Update trigger for ' + file + ':\n' + matcher.describe( entry ) ); }
	}
	const names = [ ...candidates.values() ]
		.filter( ( { entry } ) => ! fired.has( entry.name ) && ! fs.existsSync( marker( payload, entry, 'full' ) ) )
		.filter( ( { entry } ) => claim( marker( payload, entry, 'name' ) ) )
		.map( ( { entry, file } ) => entry.name + ' (' + file + ')' );
	if ( names.length ) {
		out.push( 'Candidate triggers, no listed symbol touched (`node tools/triggers/match.js <file>` shows them): ' + names.join( '; ' ) );
	}
	return out.join( '\n\n' );
}

let text = '';
try {
	text = context( JSON.parse( fs.readFileSync( 0, 'utf8' ) ) );
} catch ( error ) {
	text = 'Trigger map hook failed, so no triggers were checked for this edit (`node tools/triggers/match.js <file>`): ' + error.message;
}
if ( text ) {
	process.stdout.write( JSON.stringify( { hookSpecificOutput: { hookEventName: 'PreToolUse', additionalContext: text } } ) );
}
