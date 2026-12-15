#!/usr/bin/env bash
# Measure a dependency version bump on the testbed: recycle lsphp, run verify.php, and print only
# what a bump decision needs.
#
#   tools/debug/dependency-bump.sh
#
# Prints verify.php's "environment the baseline was captured under" section (the version and
# active-set comparison), every FAIL line, a coverage line (checks passed, page snapshots, skips and
# the P-numbered pins seen: read it, a pass that ran fewer than you expect is not the pass you want),
# and the result. The page snapshots run inside verify.php,
# so no separate snapshot run is needed; when anything fails, the host run is made for you, because
# only it prints the diff hunks. Exit 0 only when verify passed.
#
# Then: docs/update-triggers.md#dependency-version-change says what to do with the answer. Output
# unmoved means re-record env-versions.php alone; moved and correct means re-capture too.
# Read-only: seeds nothing and writes no baseline. Run from Git Bash, anywhere.
set -uo pipefail
root=$(cd "$(dirname "$0")/../.." && pwd)

env_run() { MSYS_NO_PATHCONV=1 wsl.exe -d Ubuntu --exec bash -lc "cd ~/wp-litespeed && $1" </dev/null; }

env_run 'bash ./bin/recycle-lsphp.sh' >/dev/null || { echo "recycle-lsphp.sh failed; a render check now would test stale bytecode" >&2; exit 2; }

out=$(env_run 'bin/wp.sh testbed eval-file /plugins/bws-gb-dynamic-tags-extensions/tools/fixtures/core-structures/verify.php --url=https://testbed.test/matrix-post-meta/' 2>&1)

# An empty or truncated run has neither marker below, and must not read as a pass.
printf '%s\n' "$out" | awk '/^--- environment the baseline/{p=1} /^--- page snapshots ---/{p=0} p'
printf '%s\n' "$out" | grep -E '^\[FAIL\]'
# What a pass covered, read from the output, so a clean run does not stand on the docs' word for it.
pins=$(printf '%s\n' "$out" | grep -oE '^\[PASS\] P[0-9]+[a-z]? ' | awk '{print $2}' | sort -u | tr '\n' ' ')
echo "coverage: $(printf '%s\n' "$out" | grep -c '^\[PASS\]') checks passed, $(printf '%s\n' "$out" | grep -c '^\[PASS\] snapshot ') page snapshots, $(printf '%s\n' "$out" | grep -c '^\[SKIP\]') skipped; pins seen: ${pins:-none}"
printf '%s\n' "$out" | grep -E '^VERIFY (PASSED|FAILED)' || { echo "no VERIFY result in the output: the run did not finish" >&2; printf '%s\n' "$out" | tail -5; exit 2; }

if printf '%s\n' "$out" | grep -q '^VERIFY PASSED'; then
	exit 0
fi

echo
echo "--- page snapshots, from the host (diff hunks) ---"
php "$root/tools/test/page-snapshots.php" | grep -v '^\[PASS\]'
exit 1
