/**
 * Runs the .scratch force-add hook (.claude/hooks/block-scratch-force-add.sh) on command
 * strings. The hook blocks only when `git add`, the force flag and a .scratch path sit in
 * ONE command segment.
 *
 * Run:  node tools/test/scratch-add-hook-test.js   (exit 0 = pass, 1 = fail; needs `bash`)
 */
'use strict';

const { spawnSync } = require('child_process');
const path = require('path');

const BLOCK = 2;
const ALLOW = 0;
const rows = [
	['force add of a .scratch path', 'git add -f .scratch/x.md', BLOCK],
	['long flag, flag after the path', 'git add .scratch/x.md --force', BLOCK],
	['in a later segment', 'cd repo && git add -f .scratch/x.md', BLOCK],
	['across a line continuation', 'git add -f \\\n  .scratch/x.md', BLOCK],
	['plain add of a .scratch path', 'git add .scratch/x.md', ALLOW],
	['-f belongs to rm', 'rm -f .git/idx; git add tools/fixtures; cat .scratch/x.md', ALLOW],
	['.scratch belongs to another line', 'git add -f build/x\ncat .scratch/x.md', ALLOW],
	['-f belongs to the command after &&', 'git add .scratch/x.md && rm -f y', ALLOW],
	['force add elsewhere, piped to a .scratch log', 'git add -f build/x | tee .scratch/log', ALLOW],
];

// The hook parses its input with node, so a `bash` without it (WSL's, first on a plain
// Windows PATH) allows everything.
if (spawnSync('bash', ['-c', 'command -v node']).status !== 0) {
	console.log('FAILED - the `bash` on PATH has no `node`; run from Git Bash');
	process.exit(1);
}

let failures = 0;
for (const [label, command, expected] of rows) {
	const run = spawnSync('bash', ['.claude/hooks/block-scratch-force-add.sh'], {
		cwd: path.join(__dirname, '..', '..'),
		input: JSON.stringify({ tool_input: { command } }),
		encoding: 'utf8',
	});
	const ok = run.status === expected;
	if (!ok) failures++;
	console.log(`  ${ok ? 'ok  ' : 'FAIL'} ${label} (exit ${run.status}, expected ${expected})`);
}
console.log(failures ? `FAILED - ${failures} of ${rows.length}` : `PASSED - ${rows.length}`);
process.exit(failures ? 1 : 0);
