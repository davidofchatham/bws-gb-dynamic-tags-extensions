/**
 * Harness for the git pre-push hook (tools/git-hooks/pre-push).
 * Run: `node tools/test/pre-push-hook-test.js` (exits non-zero on failure; needs `git`, `sh`, `tar` and `php`).
 *
 * HOW. Pushes from a throwaway repo to a throwaway bare remote, with the shipped hook and release
 * check, a minimal plugin tree, and a stand-in run-all.sh that passes or fails on demand.
 *
 * WHAT IT DOES NOT HOLD. That the hook is installed in this clone, or that a given git client runs it.
 */
'use strict';

const fs = require( 'fs' );
const os = require( 'os' );
const path = require( 'path' );
const { spawnSync } = require( 'child_process' );

const root = path.resolve( __dirname, '../..' );
const base = fs.mkdtempSync( path.join( os.tmpdir(), 'bws-pre-push-test-' ) );
const repo = path.join( base, 'repo' );
fs.mkdirSync( repo );

// Under a git hook GIT_DIR and friends are exported, and would point at the real repository.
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
const suite = ( code ) => {
	write( 'tools/test/run-all.sh', '#!/bin/sh\necho SUITE-RAN\nexit ' + code + '\n' );
	fs.chmodSync( path.join( repo, 'tools/test/run-all.sh' ), 0o755 );
};

git( 'init', '-q' );
git( 'config', 'user.name', 'harness' );
git( 'config', 'user.email', 'harness@example.invalid' );
git( 'config', 'commit.gpgsign', 'false' );
git( 'config', 'tag.gpgsign', 'false' );
git( 'config', 'core.autocrlf', 'false' );
git( 'config', 'core.hooksPath', '.git/hooks' );
spawnSync( 'git', [ 'init', '-q', '--bare', path.join( base, 'remote.git' ) ], { env } );
git( 'remote', 'add', 'origin', path.join( base, 'remote.git' ) );

write( 'bws-gb-dynamic-tags-extensions.php', "<?php\n/**\n * Version: 2.0.0\n */\ndefine( 'BWS_DYNAMIC_TAGS_VERSION', '2.0.0' );\n" );
write( 'readme.txt', 'Tested up to: 7.1\nStable tag: 2.0.0\n' );
write( 'CHANGELOG.md', '## [Unreleased]\n\n## [2.0.0]\n\n- A change.\n' );
write( 'tools/fixtures/core-structures/env-versions.php', "<?php return array( 'wordpress' => '7.1.5' );\n" );
for ( const file of [ 'autoload.php', 'README.md', 'CONTEXT.md', 'includes/a.php', 'assets/a.js', 'docs/a.md' ] ) { write( file, '' ); }
for ( const file of [ 'tools/git-hooks/pre-push', 'tools/test/release-version-test.php' ] ) {
	write( file, fs.readFileSync( path.join( root, file ), 'utf8' ).replace( /\r\n/g, '\n' ) );
}
fs.mkdirSync( path.join( repo, '.git/hooks' ), { recursive: true } );
fs.copyFileSync( path.join( repo, 'tools/git-hooks/pre-push' ), path.join( repo, '.git/hooks/pre-push' ) );
fs.chmodSync( path.join( repo, '.git/hooks/pre-push' ), 0o755 );
suite( 0 );
git( 'add', '-A' );
git( 'commit', '-q', '-m', 'release' );

const branch = git( 'push', 'origin', 'HEAD:refs/heads/main' );
ok( 'a branch push runs the suite and no release check', branch.status === 0 && branch.text.includes( 'SUITE-RAN' ) && ! branch.text.includes( 'Release check' ), branch.text );

git( 'tag', '-a', 'v2.0.0', '-m', 'v2.0.0' );
write( 'includes/a.php', '<?php /** @since ' + 'Unreleased */\n' );
const good = git( 'push', 'origin', 'v2.0.0' );
ok( 'a releasable tag pushes, whatever the working tree holds', good.status === 0 && good.text.includes( 'Release check for v2.0.0' ), good.text );

git( 'tag', '-a', 'v2.0.1', '-m', 'v2.0.1' );
const bad = git( 'push', 'origin', 'v2.0.1' );
ok( 'a tag that disagrees with the version is refused', bad.status !== 0 && git( 'ls-remote', 'origin', 'refs/tags/v2.0.1' ).text.trim() === '', bad.text );

const gone = git( 'push', 'origin', ':refs/tags/v2.0.0' );
ok( 'deleting a tag is not checked', gone.status === 0 && ! gone.text.includes( 'Release check' ), gone.text );

suite( 1 );
const red = git( 'push', 'origin', 'HEAD:refs/heads/other' );
ok( 'a failing suite refuses the push', red.status !== 0, red.text );

fs.rmSync( base, { recursive: true, force: true } );
console.log( failures ? '\n' + failures + ' failure(s)' : '\nall passed' );
process.exit( failures ? 1 : 0 );
