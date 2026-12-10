/**
 * Harness for the edit-time trigger hook (.claude/hooks/trigger-map-edit.js).
 * Run: `node tools/test/trigger-hook-test.js` (exits non-zero on failure).
 *
 * HOW. Runs the hook as Claude Code does, JSON on stdin, against the shipped map. The edited files are
 * small stand-ins under `.worktrees/`, which the matcher reads as the same repo paths.
 *
 * WHAT IT DOES NOT HOLD. That Claude Code puts the hook's output into an agent's context, or that its
 * tools send the input shapes used here. Both need a real session.
 */
'use strict';

const fs = require( 'fs' );
const os = require( 'os' );
const path = require( 'path' );
const { spawnSync } = require( 'child_process' );

const root = path.resolve( __dirname, '../..' );
const hook = path.join( root, '.claude/hooks/trigger-map-edit.js' );
const tmp = fs.mkdtempSync( path.join( os.tmpdir(), 'bws-trigger-hook-test-' ) );
const tree = '.worktrees/trigger-hook-test-' + process.pid;

let failures = 0;
function ok( label, pass, detail ) {
	if ( ! pass ) { failures++; }
	console.log( ( pass ? '  ok   ' : '  FAIL ' ) + label + ( pass || detail === undefined ? '' : '\n       ' + detail ) );
}

/** Writes a stand-in file and returns its absolute path. */
function fixture( file, lines, eol ) {
	const target = path.join( root, tree, file );
	fs.mkdirSync( path.dirname( target ), { recursive: true } );
	fs.writeFileSync( target, lines.join( eol || '\n' ) );
	return target;
}

let sessions = 0;
const session = () => 'session-' + ( ++sessions );

/** One hook run. Returns the exit status and the text it put into context ('' for none). */
function run( payload, script ) {
	const result = spawnSync( process.execPath, [ script || hook ], {
		input: typeof payload === 'string' ? payload : JSON.stringify( payload ),
		encoding: 'utf8',
		env: Object.assign( {}, process.env, { TMPDIR: tmp, TMP: tmp, TEMP: tmp } ),
	} );
	const out = result.stdout.trim() ? JSON.parse( result.stdout ).hookSpecificOutput : null;
	return { status: result.status, event: out && out.hookEventName, decision: out && out.permissionDecision, text: out ? out.additionalContext : '' };
}

const call = ( tool, input, extra ) => run( Object.assign(
	{ session_id: session(), hook_event_name: 'PreToolUse', tool_name: tool, tool_input: input },
	extra
) );

const edit = ( file, from, to, extra ) => call( 'Edit', { file_path: file, old_string: from, new_string: to }, extra );

// A full entry prints its commands; a candidate prints its name alone.
const full = ( text, name, harness ) => text.includes( name ) && text.includes( harness );
const nameOnly = ( text, name, harness ) => text.includes( name ) && ! text.includes( harness );

const PREVIEW = 'Editor preview-CONTEXT change';
const PREVIEW_RUN = 'editor-preview-context-test.js';
const TERM = 'Term-archive CRITERION change';
const TERM_RUN = 'loop-item-classify-test.php';
const FORMAT = 'Format-TOKEN change';
const FORMAT_RUN = 'join-template-test.php';

const PHP = [
	'<?php',
	'function bws_other() {',
	"\treturn 'other';",
	'}',
	'',
	'if ( ! function_exists( \'bws_wp_is_term_archive\' ) ) {',
	'\tfunction bws_wp_is_term_archive(',
	'\t\t$query = null',
	'\t) {',
	'\t\t$object = get_queried_object();',
	'\t\tif ( $object ) {',
	"\t\t\t$kind = 'term';",
	'\t\t}',
	'\t\treturn $kind;',
	'\t}',
	'}',
	'',
	'function bws_caller() {',
	'\t$x = bws_wp_is_term_archive();',
	"\t$y = 'y';",
	'}',
];

try {
	const js = fixture( 'assets/js/editor-preview-context.js', [ 'const a = 1;', 'const b = 2;' ] );
	const php = fixture( 'includes/helpers/taxonomy-helpers.php', PHP );

	console.log( 'TH1 — an edit receives its entry, once per agent per session' );
	const first = edit( js, 'const a = 1;', 'const a = 3;', { session_id: 'one' } );
	ok( 'exits 0', first.status === 0, first.status );
	ok( 'answers as PreToolUse', first.event === 'PreToolUse', first.event );
	ok( 'sets no permission decision', first.decision === undefined, first.decision );
	ok( 'files-only entry fires', full( first.text, PREVIEW, PREVIEW_RUN ), first.text );
	ok( 'second edit by the same agent prints nothing', edit( js, 'const b = 2;', 'const b = 4;', { session_id: 'one' } ).text === '' );
	const sub = edit( js, 'const a = 1;', 'const a = 3;', { session_id: 'one', agent_id: 'a1' } );
	ok( 'a subagent gets it too', full( sub.text, PREVIEW, PREVIEW_RUN ), sub.text );
	ok( 'that subagent gets it once', edit( js, 'const a = 1;', 'const a = 5;', { session_id: 'one', agent_id: 'a1' } ).text === '' );
	const unmapped = edit( fixture( 'no-such-file.md', [ 'x' ] ), 'x', 'y' );
	ok( 'unmapped file prints nothing', unmapped.text === '' && unmapped.status === 0, unmapped.text );

	console.log( 'TH2 — narrowing by symbol' );
	const touched = edit( php, '\t$x = bws_wp_is_term_archive();', '\t$x = false;' ).text;
	ok( 'a changed line naming the symbol fires', full( touched, TERM, TERM_RUN ), touched );
	const inside = edit( php, "\t\t\t$kind = 'term';", "\t\t\t$kind = 'tax';" ).text;
	ok( 'a change inside the symbol, under a nested block and a wrapped signature, fires', full( inside, TERM, TERM_RUN ), inside );
	const added = edit( php, "\t$y = 'y';", "\t$y = 'y';\n\tbws_wp_is_term_archive();" ).text;
	ok( 'an added call fires', full( added, TERM, TERM_RUN ), added );
	const anchor = edit( php, "\t$x = bws_wp_is_term_archive();\n\t$y = 'y';", "\t$x = bws_wp_is_term_archive();\n\t$y = 'z';" ).text;
	ok( 'a symbol only in unchanged context does not fire', nameOnly( anchor, TERM, TERM_RUN ), anchor );
	const away = edit( php, "\treturn 'other';", "\treturn 'x';", { session_id: 'two' } ).text;
	ok( 'a shared file with no listed symbol prints the candidate name only', nameOnly( away, TERM, TERM_RUN ), away );
	ok( 'the candidate name prints once', edit( php, "\treturn 'other';", "\treturn 'z';", { session_id: 'two' } ).text === '' );
	const later = edit( php, '\t$x = bws_wp_is_term_archive();', '\t$x = 1;', { session_id: 'two' } ).text;
	ok( 'the full entry still prints after the name', full( later, TERM, TERM_RUN ), later );
	ok( 'no candidate name after the full entry', edit( php, "\treturn 'other';", "\treturn 'q';", { session_id: 'two' } ).text === '' );
	const every = call( 'Edit', { file_path: php, old_string: "'", new_string: '"', replace_all: true } ).text;
	ok( 'replace_all looks at every occurrence', full( every, TERM, TERM_RUN ), every );

	const DISCOVERY = 'Field-discovery change';
	const DISCOVERY_RUN = 'field-discovery-test.php';
	const whole = edit( fixture( 'includes/rest/field-discovery.php', [ '<?php', '$a = 1;' ] ), '$a = 1;', '$a = 2;' ).text;
	ok( 'a whole file of a narrowing entry fires on any edit', full( whole, DISCOVERY, DISCOVERY_RUN ), whole );
	const link = fixture( 'includes/helpers/link-helpers.php', [ '<?php', '$a = 1;' ] );
	const narrowed = edit( link, '$a = 1;', '$a = 2;' ).text;
	ok( 'its other files still narrow by symbol', nameOnly( narrowed, DISCOVERY, DISCOVERY_RUN ), narrowed );

	console.log( 'TH3 — Write' );
	const rewritten = PHP.join( '\n' ).replace( "$kind = 'term';", "$kind = 'tax';" );
	const wrote = call( 'Write', { file_path: php, content: rewritten } ).text;
	ok( 'a rewrite changing the symbol body fires', full( wrote, TERM, TERM_RUN ), wrote );
	const elsewhere = call( 'Write', { file_path: php, content: PHP.join( '\n' ).replace( "'other'", "'x'" ) } ).text;
	ok( 'a rewrite changing another function prints the name only', nameOnly( elsewhere, TERM, TERM_RUN ), elsewhere );
	const fresh = call( 'Write', { file_path: path.join( root, tree, 'includes/helpers/join-helpers.php' ), content: '<?php\nfunction bws_join_wire_format() {}\n' } ).text;
	ok( 'a new file naming a symbol fires', full( fresh, FORMAT, FORMAT_RUN ), fresh );

	console.log( 'TH4 — CRLF on disk, LF in the edit' );
	const crlf = fixture( 'includes/helpers/taxonomy-helpers.php', PHP, '\r\n' );
	const windows = edit( crlf, "\t\t\t$kind = 'term';\n\t\t}", "\t\t\t$kind = 'tax';\n\t\t}" ).text;
	ok( 'the change is still located', full( windows, TERM, TERM_RUN ), windows );

	console.log( 'TH5 — Serena edit tools' );
	fixture( 'includes/helpers/taxonomy-helpers.php', PHP );
	const relative = tree + '/includes/helpers/taxonomy-helpers.php';
	const serena = ( tool, input ) => call( 'mcp__serena__' + tool, Object.assign( { relative_path: relative }, input ) ).text;
	const body = serena( 'replace_symbol_body', { name_path: 'bws_wp_is_term_archive', body: 'function bws_wp_is_term_archive() {}' } );
	ok( 'replacing a listed symbol fires', full( body, TERM, TERM_RUN ), body );
	const dropped = serena( 'replace_symbol_body', { name_path: 'bws_caller', body: "function bws_caller() {\n\t$y = 'y';\n}" } );
	ok( 'a new body that drops a call fires', full( dropped, TERM, TERM_RUN ), dropped );
	const other = serena( 'replace_symbol_body', { name_path: 'bws_other', body: "function bws_other() {\n\treturn 'x';\n}" } );
	ok( 'replacing another symbol prints the name only', nameOnly( other, TERM, TERM_RUN ), other );
	const after = serena( 'insert_after_symbol', { name_path: 'bws_other', body: 'function bws_new() {}' } );
	ok( 'inserting beside another symbol prints the name only', nameOnly( after, TERM, TERM_RUN ), after );
	const before = serena( 'insert_before_symbol', { name_path: 'bws_other', body: 'bws_wp_is_term_archive();' } );
	ok( 'inserting a call fires', full( before, TERM, TERM_RUN ), before );
	const deleted = serena( 'safe_delete_symbol', { name_path_pattern: 'bws_caller' } );
	ok( 'deleting a symbol that holds a call fires', full( deleted, TERM, TERM_RUN ), deleted );
	const regex = serena( 'replace_content', { mode: 'regex', needle: "\\$kind = '(term)';", repl: "$kind = '$!1s';" } );
	ok( 'a regex replacement inside the symbol fires', full( regex, TERM, TERM_RUN ), regex );
	const literal = serena( 'replace_content', { mode: 'literal', needle: "return 'other';", repl: "return 'x';" } );
	ok( 'a literal replacement elsewhere prints the name only', nameOnly( literal, TERM, TERM_RUN ), literal );
	const flagged = serena( 'replace_content', { mode: 'regex', needle: "(?s)\\$kind = .(?P<k>term).;", repl: "$kind = 'tax';" } );
	ok( 'Python inline flags and named groups still locate the change', full( flagged, TERM, TERM_RUN ), flagged );
	const python = serena( 'replace_content', { mode: 'regex', needle: '(?#note)x', repl: 'bws_wp_is_term_archive' } );
	ok( 'a needle only Python can read still checks its text', full( python, TERM, TERM_RUN ), python );
	// The two repo-wide tools read the shipped files the map names. Nothing is written.
	const renamed = call( 'mcp__serena__rename_symbol', { relative_path: 'includes/helpers/taxonomy-helpers.php', name_path: 'bws_wp_is_term_archive', new_name: 'bws_x' } ).text;
	ok( 'renaming a listed symbol fires', full( renamed, TERM, TERM_RUN ), renamed );
	const sweep = { mode: 'literal', needle: 'bws_wp_is_term_archive', repl: 'bws_x' };
	const swept = call( 'mcp__serena__replace_in_files', sweep ).text;
	ok( 'a multi-file replacement fires', full( swept, TERM, TERM_RUN ), swept );
	const scoped = call( 'mcp__serena__replace_in_files', Object.assign( { relative_path: 'assets' }, sweep ) ).text;
	ok( 'it stays inside relative_path', ! scoped.includes( TERM ), scoped );
	const unreadable = call( 'mcp__serena__replace_in_files', { mode: 'regex', needle: '(?#note)x', repl: 'y' } ).text;
	ok( 'a multi-file needle it cannot read is reported', unreadable.includes( 'failed' ), unreadable );
	fixture( 'includes/helpers/traversal-pipeline.php', [ '<?php', '$only_here = 1;' ] );
	const treed = call( 'mcp__serena__replace_in_files', { mode: 'literal', needle: '$only_here', repl: '$x', relative_path: tree + '/includes' } ).text;
	ok( 'a multi-file replacement inside a worktree reads the worktree', nameOnly( treed, TERM, TERM_RUN ), treed );
	ok( 'a dry run prints nothing', call( 'mcp__serena__replace_in_files', Object.assign( { dry_run: true }, sweep ) ).text === '' );

	console.log( 'TH6 — never blocks' );
	const garbage = run( 'not json' );
	ok( 'unreadable input exits 0 and says so', garbage.status === 0 && garbage.text.includes( 'failed' ), JSON.stringify( garbage ) );
	const gone = edit( path.join( root, tree, 'includes/helpers/preview-helpers.php' ), 'a', 'b' );
	ok( 'a file that cannot be read exits 0', gone.status === 0, gone.status );
	const copy = path.join( tmp, 'repo' );
	for ( const file of [ '.claude/hooks/trigger-map-edit.js', 'tools/triggers/match.js', 'tools/triggers/touches.js' ] ) {
		fs.mkdirSync( path.dirname( path.join( copy, file ) ), { recursive: true } );
		fs.copyFileSync( path.join( root, file ), path.join( copy, file ) );
	}
	fs.writeFileSync( path.join( copy, 'tools/triggers/map.json' ), '{ broken' );
	const broken = run(
		{ session_id: session(), tool_name: 'Edit', tool_input: { file_path: path.join( copy, 'a.js' ), old_string: 'a', new_string: 'b' } },
		path.join( copy, '.claude/hooks/trigger-map-edit.js' )
	);
	ok( 'an unreadable map exits 0 and says so', broken.status === 0 && broken.text.includes( 'failed' ), JSON.stringify( broken ) );

	console.log( 'TH7 — registration' );
	const registered = require( '../../.claude/settings.json' ).hooks.PreToolUse
		.filter( ( group ) => group.hooks.some( ( h ) => h.command.includes( 'trigger-map-edit.js' ) ) );
	ok( 'registered once', registered.length === 1, registered.length );
	const matches = ( tool ) => registered.length === 1 && new RegExp( '^(?:' + registered[ 0 ].matcher + ')$' ).test( tool );
	const tools = [ 'Edit', 'Write' ].concat( [ 'replace_content', 'replace_in_files', 'replace_symbol_body', 'insert_after_symbol', 'insert_before_symbol', 'rename_symbol', 'safe_delete_symbol' ].map( ( t ) => 'mcp__serena__' + t ) );
	ok( 'covers Edit, Write and the Serena edit tools', tools.every( matches ), tools.filter( ( t ) => ! matches( t ) ).join( ', ' ) );
	ok( 'leaves reads alone', ! matches( 'Read' ) && ! matches( 'mcp__serena__find_symbol' ) );

	console.log( 'TH — `anywhere` symbols from a file the entry does not list' );
	const newReader = call( 'Write', { file_path: path.join( root, tree, 'includes/new-reader.php' ), content: '<?php\n$x = bws_wp_is_term_archive();\n' } );
	ok( 'a new shipped file fires the entry', full( newReader.text, TERM, TERM_RUN ), newReader.text );
	const devTool = call( 'Write', { file_path: path.join( root, tree, 'tools/new-tool.php' ), content: '<?php\n$x = bws_wp_is_term_archive();\n' } );
	ok( 'an unshipped file does not', devTool.text === '', devTool.text );
	fixture( 'includes/helpers/diagnostics.php', [ '<?php', '$x = 1;' ] );
	const bulk = call( 'mcp__serena__replace_in_files', { relative_path: tree + '/includes/helpers/diagnostics.php', needle: '$x = 1;', repl: '$x = bws_wp_is_term_archive();', mode: 'literal' } );
	ok( 'replace_in_files fires from a file no entry lists', full( bulk.text, TERM, TERM_RUN ), bulk.text );
} finally {
	fs.rmSync( path.join( root, tree ), { recursive: true, force: true } );
	try { fs.rmdirSync( path.join( root, '.worktrees' ) ); } catch ( e ) { /* other worktrees live there */ }
	fs.rmSync( tmp, { recursive: true, force: true } );
}

console.log( failures ? '\n' + failures + ' failure(s)' : '\nall passed' );
process.exit( failures ? 1 : 0 );
