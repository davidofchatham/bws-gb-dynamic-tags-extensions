/**
 * Harness for the git pre-commit hook (tools/git-hooks/pre-commit) and the Claude hook that repeats
 * its steps after a commit (.claude/hooks/trigger-map-commit.js).
 * Run: `node tools/test/pre-commit-hook-test.js` (exits non-zero on failure; needs `git`, `sh` and `php`).
 *
 * HOW. Commits in a throwaway repo holding the shipped hooks, matcher and map, with a stand-in
 * run-all.sh that passes or fails on demand.
 *
 * WHAT IT DOES NOT HOLD. That the git hook is installed in this clone, or that Claude Code puts the
 * Claude hook's output into an agent's context. That needs a real session.
 */
'use strict';

const fs = require( 'fs' );
const os = require( 'os' );
const path = require( 'path' );
const { spawnSync } = require( 'child_process' );

const root = path.resolve( __dirname, '../..' );
const repo = fs.mkdtempSync( path.join( os.tmpdir(), 'bws-pre-commit-test-' ) );

// This harness runs under the hook too, where git exports GIT_DIR and friends: inherited, they
// would point every command below at the real repository.
const env = Object.fromEntries( Object.entries( process.env ).filter( ( [ key ] ) => ! key.startsWith( 'GIT_' ) ) );

let failures = 0;
function ok( label, pass, detail ) {
	if ( ! pass ) { failures++; }
	console.log( ( pass ? '  ok   ' : '  FAIL ' ) + label + ( pass || ! detail ? '' : '\n       ' + detail ) );
}

const git = ( ...args ) => {
	const run = spawnSync( 'git', args, { cwd: repo, env, encoding: 'utf8' } );
	return { status: run.status, text: ( run.stdout || '' ) + ( run.stderr || '' ) };
};

function write( file, text ) {
	const target = path.join( repo, file );
	fs.mkdirSync( path.dirname( target ), { recursive: true } );
	fs.writeFileSync( target, text );
}

/** Stages `file` and commits it with a run-all.sh that exits `suite`. */
function commit( file, suite ) {
	write( 'tools/test/run-all.sh', '#!/bin/sh\necho "SUITE GIT_INDEX_FILE=[$GIT_INDEX_FILE]"\nexit ' + suite + '\n' );
	fs.chmodSync( path.join( repo, 'tools/test/run-all.sh' ), 0o755 );
	write( file, String( Math.random() ) );
	git( 'add', file );
	return git( 'commit', '-m', 'row' );
}

git( 'init', '-q' );
git( 'config', 'user.name', 'harness' );
git( 'config', 'user.email', 'harness@example.invalid' );
git( 'config', 'commit.gpgsign', 'false' );
// A global core.hooksPath would otherwise decide whether the copied hook runs at all.
git( 'config', 'core.hooksPath', '.git/hooks' );
for ( const file of [ 'tools/git-hooks/pre-commit', 'tools/triggers/match.js', 'tools/triggers/touches.js', 'tools/triggers/map.json', '.claude/hooks/trigger-map-commit.js' ] ) {
	write( file, fs.readFileSync( path.join( root, file ), 'utf8' ) );
}
fs.mkdirSync( path.join( repo, '.git/hooks' ), { recursive: true } );
fs.copyFileSync( path.join( repo, 'tools/git-hooks/pre-commit' ), path.join( repo, '.git/hooks/pre-commit' ) );
fs.chmodSync( path.join( repo, '.git/hooks/pre-commit' ), 0o755 );

const { triggers } = require( '../triggers/map.json' );
const entry = triggers.find( ( candidate ) => candidate.manual && ! candidate.symbols );

const failed = commit( entry.files[ 0 ], 1 );
ok( 'a failing suite blocks the commit', failed.status !== 0 && git( 'rev-parse', '--verify', 'HEAD' ).status !== 0, failed.text );
// Output trimmed to its tail must still show the block, so it is the last line and no steps follow.
ok( 'a blocked commit ends on COMMIT BLOCKED and prints no steps', /COMMIT BLOCKED[^\n]*\n?$/.test( failed.text ) && ! failed.text.includes( entry.manual ), failed.text );

const passed = commit( entry.files[ 0 ], 0 );
ok( 'a passing suite commits', passed.status === 0, passed.text );
ok( 'the staged file prints its entry and manual step', passed.text.includes( entry.name ) && passed.text.includes( entry.manual ), passed.text );
ok( 'the suite runs without git\'s own variables', passed.text.includes( 'GIT_INDEX_FILE=[]' ), passed.text );

// The Claude hook that repeats the steps after the commit, for the commit the rows above made.
const after = ( command, cwd ) => {
	const run = spawnSync( process.execPath, [ path.join( repo, '.claude/hooks/trigger-map-commit.js' ) ], {
		cwd: repo,
		env,
		input: JSON.stringify( { tool_input: { command }, cwd: cwd || repo } ),
		encoding: 'utf8',
	} );
	const out = run.stdout.trim() ? JSON.parse( run.stdout ).hookSpecificOutput : null;
	return { status: run.status, event: out && out.hookEventName, text: out ? out.additionalContext : '' };
};

for ( const command of [ 'git commit -m x', 'rtk git add a && rtk git commit -m x', 'git -C . commit -F -', 'git -c core.autocrlf=false commit -m x', 'if ($?) { git commit -m x }' ] ) {
	const told = after( command );
	ok( 'after `' + command + '` the steps go into context', told.event === 'PostToolUse' && told.text.includes( entry.manual ), JSON.stringify( told ) );
}
for ( const command of [ 'git status', 'git log --grep="git commit"' ] ) {
	const quiet = after( command );
	ok( 'after `' + command + '` nothing is said', quiet.status === 0 && quiet.text === '', JSON.stringify( quiet ) );
}
const outside = after( 'git commit -m x', os.tmpdir() );
ok( 'outside a repository it stays quiet and exits 0', outside.status === 0 && outside.text === '', JSON.stringify( outside ) );

const unmapped = commit( 'LICENSE-no-such-file', 0 );
ok( 'after an unmapped commit nothing is said', after( 'git commit -m x' ).text === '' );

// A merge commit lists what it brought in over its first parent.
git( 'checkout', '-q', '-b', 'side' );
commit( entry.files[ 0 ], 0 );
git( 'checkout', '-q', '-' );
commit( 'LICENSE-another-file', 0 );
git( 'merge', '-q', '--no-ff', '--no-commit', 'side' );
const merged = git( 'commit', '-m', 'merge' );
ok( 'after a merge commit the steps go into context', merged.status === 0 && after( 'git commit -m merge' ).text.includes( entry.manual ), merged.text );
ok( 'an unmapped file prints no steps', unmapped.status === 0 && ! unmapped.text.includes( 'manual:' ), unmapped.text );

// A PHP file whose only edit is comments owes no step.
const phpEntry = triggers.find( ( candidate ) => candidate.manual && ! candidate.symbols && candidate.files.some( ( file ) => file.startsWith( 'includes/' ) && file.endsWith( '.php' ) ) );
const phpFile = phpEntry.files.find( ( file ) => file.startsWith( 'includes/' ) && file.endsWith( '.php' ) );
const commitPhp = ( text ) => {
	write( phpFile, text );
	git( 'add', phpFile );
	return git( 'commit', '-m', 'php' );
};
commitPhp( '<?php\n/** @since 9.9.8 */\n$a = 1;\n' );
const comments = commitPhp( '<?php\n/** @since 9.9.9 */\n$a = 1;\n' );
ok( 'a comment-only PHP edit prints no steps', comments.status === 0 && ! comments.text.includes( 'manual:' ), comments.text );
ok( 'nor does the Claude hook repeat any', after( 'git commit -m php' ).text === '' );
const code = commitPhp( '<?php\n/** @since 9.9.9 */\n$a = 2;\n' );
ok( 'a PHP code edit prints its step', code.text.includes( phpEntry.manual ), code.text );
ok( 'and the Claude hook repeats it', after( 'git commit -m php' ).text.includes( phpEntry.manual ) );

// An entry with symbols prints its step only when the change touches one; otherwise its name.
const narrow = triggers.find( ( candidate ) => candidate.manual && candidate.symbols && candidate.files[ 0 ].endsWith( '.php' ) );
const narrowFile = narrow.files[ 0 ];
const body = ( symbolValue, otherValue ) => '<?php\nfunction ' + narrow.symbols[ 0 ] + '() {\n\treturn ' + symbolValue + ';\n}\n\n$unrelated = ' + otherValue + ';\n';
const commitNarrow = ( text ) => {
	write( narrowFile, text );
	git( 'add', narrowFile );
	return git( 'commit', '-m', 'narrow' );
};
const described = ( text ) => text.includes( narrow.name + '\n  manual:' );
commitNarrow( body( 1, 1 ) );
const outsideSymbol = commitNarrow( body( 1, 2 ) );
ok( 'a change outside an entry\'s symbols only names it', ! described( outsideSymbol.text ) && outsideSymbol.text.includes( 'Candidate triggers' ) && outsideSymbol.text.includes( narrow.name ), outsideSymbol.text );
const insideSymbol = commitNarrow( body( 2, 2 ) );
ok( 'a change inside a symbol prints the step', described( insideSymbol.text ), insideSymbol.text );
ok( 'and the Claude hook narrows the same way', described( after( 'git commit -m narrow' ).text ) );

// The suite reads the working tree, so a tracked change the commit leaves behind is named.
ok( 'a commit of everything warns of nothing left out', ! commit( 'LICENSE-whole', 0 ).text.includes( 'Left out of this commit' ) );
write( 'LICENSE-whole', 'changed, not staged' );
const partial = commit( 'LICENSE-part', 0 );
ok( 'a commit that leaves a tracked change behind names it, and still commits', partial.status === 0 && /Left out of this commit[^\n]*\n\s*LICENSE-whole/.test( partial.text ), partial.text );
git( 'checkout', '--', 'LICENSE-whole' );

const head = git( 'rev-parse', 'HEAD' ).text;
write( 'LICENSE-control-char', 'a' + String.fromCharCode( 8 ) + 'b\n' );
git( 'add', 'LICENSE-control-char' );
const control = git( 'commit', '-m', 'control' );
ok( 'a control character in an added line blocks the commit', control.status !== 0 && control.text.includes( 'LICENSE-control-char' ) && git( 'rev-parse', 'HEAD' ).text === head, control.text );

fs.rmSync( repo, { recursive: true, force: true } );
console.log( failures ? '\n' + failures + ' failure(s)' : '\nall passed' );
process.exit( failures ? 1 : 0 );
