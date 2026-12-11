#!/usr/bin/env bash
# One round after a fixture change: seed core-structures, recycle lsphp, verify.
#
#   tools/debug/testbed-cycle.sh [--capture]
#
# --capture rewrites the page-snapshot baseline between the seed and the verify, then lists the
# baseline files git sees as changed. docs/testbed.md says when a capture on the long-lived
# testbed is allowed. The testbed mounts the main checkout, so a worktree's edits are not measured.
# Run from Git Bash, anywhere.
set -euo pipefail
capture=${1:-}
[ -z "$capture" ] || [ "$capture" = --capture ] || { echo "usage: $0 [--capture]" >&2; exit 2; }
root=$(cd "$(dirname "$0")/../.." && pwd)

env_run() { MSYS_NO_PATHCONV=1 wsl.exe -d Ubuntu --exec bash -lc "cd ~/wp-litespeed && $1" </dev/null; }

env_run 'bin/seed.sh testbed core-structures && bash ./bin/recycle-lsphp.sh'
if [ -n "$capture" ]; then
	php "$root/tools/test/page-snapshots.php" --capture
	git -C "$root" status --short -- tools/test/snapshots
fi
env_run 'bin/wp.sh testbed eval-file /plugins/bws-gb-dynamic-tags-extensions/tools/fixtures/core-structures/verify.php --url=https://testbed.test/matrix-post-meta/'
