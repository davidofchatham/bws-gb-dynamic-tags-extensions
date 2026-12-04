/**
 * Runs the three blocking Claude hooks under .claude/hooks/ on command strings, in the Bash and the
 * PowerShell spellings, and checks that .claude/settings.json sends both tools to them.
 *
 * Run:  node tools/test/blocking-hooks-test.js   (exit 0 = pass, 1 = fail; needs `git` and `bash` or `sh`)
 *
 * WHAT IT DOES NOT HOLD. That Claude Code runs a hook for either tool. That needs a real session.
 */
'use strict';

const { spawnSync } = require('child_process');
const fs = require('fs');
const os = require('os');
const path = require('path');

const root = path.join(__dirname, '..', '..');
const BLOCK = 2;
const ALLOW = 0;
const FORCE = 'block-scratch-force-add.sh';
const SPEC = 'block-spec-md.sh';
const CITE = 'block-private-path-citation.sh';

const rows = [
	[FORCE, 'force add of a .scratch path', 'git add -f .scratch/x.md', BLOCK],
	[FORCE, 'long flag, flag after the path', 'git add .scratch/x.md --force', BLOCK],
	[FORCE, 'in a later segment', 'cd repo && git add -f .scratch/x.md', BLOCK],
	[FORCE, 'across a line continuation', 'git add -f \\\n  .scratch/x.md', BLOCK],
	[FORCE, 'plain add of a .scratch path', 'git add .scratch/x.md', ALLOW],
	[FORCE, '-f belongs to rm', 'rm -f .git/idx; git add tools/fixtures; cat .scratch/x.md', ALLOW],
	[FORCE, '.scratch belongs to another line', 'git add -f build/x\ncat .scratch/x.md', ALLOW],
	[FORCE, '-f belongs to the command after &&', 'git add .scratch/x.md && rm -f y', ALLOW],
	[FORCE, 'force add elsewhere, piped to a .scratch log', 'git add -f build/x | tee .scratch/log', ALLOW],
	[FORCE, 'add run with -C', 'git -C repo add -f .scratch/x.md', BLOCK],
	[FORCE, 'add run with a quoted -C and -c', 'git -c core.autocrlf=false -C "a b" add -f .scratch/x.md', BLOCK],
	[FORCE, 'plain add run with -C', 'git -C repo add .scratch/x.md', ALLOW],
	[FORCE, 'PowerShell backslash path', 'git add -f .scratch\\x.md', BLOCK],
	[FORCE, 'across a PowerShell line continuation', 'git add -f `\n  .scratch/x.md', BLOCK],
	[SPEC, 'redirect into root SPEC.md', 'echo x > SPEC.md', BLOCK],
	[SPEC, 'Set-Content', 'Set-Content SPEC.md x', BLOCK],
	[SPEC, 'Out-File, any case', "'x' | out-file -FilePath SPEC.md", BLOCK],
	[SPEC, 'Copy-Item', 'Copy-Item a.md SPEC.md', BLOCK],
	[SPEC, 'the ni alias', 'ni SPEC.md', BLOCK],
	[SPEC, 'reading SPEC.md', 'Get-Content SPEC.md', ALLOW],
	[SPEC, 'grep -ni is not the ni alias', 'grep -ni foo SPEC.md', ALLOW],
	[SPEC, 'a spec under .scratch', 'Set-Content .scratch/x/spec.md x', ALLOW],
];

// The hooks parse their input with node, so a shell without it (WSL's `bash`) allows
// everything. `sh` is the fallback: GitHub Desktop's git ships no `bash`.
const shell = ['bash', 'sh'].find((s) => spawnSync(s, ['-c', 'command -v node']).status === 0);
if (!shell) {
	console.log('FAILED - no `bash` or `sh` on PATH can find `node`; run from Git Bash');
	process.exit(1);
}

let failures = 0;
let total = 0;
function check(label, got, expected) {
	total++;
	const ok = got === expected;
	if (!ok) failures++;
	console.log(`  ${ok ? 'ok  ' : 'FAIL'} ${label} (${got}, expected ${expected})`);
}

// The citation hook reads the staged diff of the repo it runs in, so it gets a throwaway one.
// Inherited GIT_* variables (this harness runs under pre-commit) would point it back at the real one,
// and so would CLAUDE_PROJECT_DIR (it runs under Claude Code too).
const env = Object.fromEntries(Object.entries(process.env).filter(([key]) => !key.startsWith('GIT_') && key !== 'CLAUDE_PROJECT_DIR'));
const repo = fs.mkdtempSync(path.join(os.tmpdir(), 'bws-blocking-hooks-test-'));
const git = (...args) => spawnSync('git', args, { cwd: repo, env });

const run = (hook, command, cwd) => spawnSync(shell, [path.join(root, '.claude/hooks', hook).split(path.sep).join('/')], {
	cwd: cwd || root,
	env,
	input: JSON.stringify({ tool_input: { command } }),
	encoding: 'utf8',
}).status;

for (const [hook, label, command, expected] of rows) check(`${hook}: ${label}`, run(hook, command), expected);

git('init', '-q');
fs.writeFileSync(path.join(repo, 'README.md'), 'See .scratch/x.md\n');
git('add', 'README.md');
check(`${CITE}: staged private path, git commit`, run(CITE, 'git commit -m x', repo), BLOCK);
check(`${CITE}: PowerShell chain`, run(CITE, 'Set-Location .; if ($?) { git commit -m x }', repo), BLOCK);
check(`${CITE}: another command`, run(CITE, 'git status', repo), ALLOW);
const there = repo.split(path.sep).join('/');
fs.mkdirSync(path.join(repo, 'sub'));
check(`${CITE}: git -C, quoted`, run(CITE, `git -C "${there}" commit -m x`, repo), BLOCK);
check(`${CITE}: git -C into a subfolder`, run(CITE, 'git -C sub commit -m x', repo), BLOCK);
check(`${CITE}: git -c before commit`, run(CITE, 'git -c user.name=x commit -m x', repo), BLOCK);
check(`${CITE}: second commit in a chain`, run(CITE, 'git -C no-such commit -m x; git status', repo), BLOCK);
check(`${CITE}: git -C into another repository`, run(CITE, `git -C "${there}" commit -m x`, root), ALLOW);
fs.rmSync(repo, { recursive: true, force: true });

const settings = require('../../.claude/settings.json');
for (const hook of [FORCE, SPEC, CITE]) {
	const group = settings.hooks.PreToolUse.find((g) => g.hooks.some((h) => h.command.endsWith(hook)));
	for (const tool of ['Bash', 'PowerShell']) {
		check(`${hook}: settings send it ${tool}`, Boolean(group) && new RegExp(`^(?:${group.matcher})$`).test(tool), true);
	}
}

console.log(failures ? `FAILED - ${failures} of ${total}` : `PASSED - ${total}`);
process.exit(failures ? 1 : 0);
