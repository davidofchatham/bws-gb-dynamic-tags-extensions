#!/bin/sh
# Is the tree ready to release? Prints one line per check, then what is still open. Edits nothing.
# Usage: sh tools/release-ready.sh [vX.Y.Z]   (the tag adds the release-state check)
cd "$(dirname "$0")/.." || exit 1
fail=0

check() {
  label=$1
  shift
  if out=$("$@" 2>&1); then
    echo "PASS  $label"
  else
    echo "FAIL  $label"
    echo "$out" | tail -n 15
    fail=1
  fi
}

lint() {
  git ls-files '*.php' | {
    bad=0
    while read -r f; do
      php -l "$f" >/dev/null 2>&1 || { echo "syntax: $f"; bad=1; }
      [ "$(head -c3 "$f" | od -An -tx1 | tr -d ' \n')" != efbbbf ] || { echo "BOM: $f"; bad=1; }
    done
    return $bad
  }
}

# docs/testbed.md owns these commands. The page snapshots are part of verify.php.
testbed() {
  wsl.exe -d Ubuntu -- bash -lc 'cd ~/wp-litespeed && bin/wp.sh testbed eval-file /plugins/bws-gb-dynamic-tags-extensions/tools/fixtures/core-structures/verify.php --url=https://testbed.test/matrix-post-meta/ 2>&1' </dev/null | tr -d '\r' | {
    all=$(cat)
    echo "$all" | grep -E '^\[(FAIL|WARN)|ABORT'
    echo "$all" | grep -q '^VERIFY PASSED'
  }
}

check "test suite" sh tools/test/run-all.sh
check "PHP syntax and BOM" lint
if [ -n "$1" ]; then
  check "release state for $1" php tools/test/release-version-test.php --tag "$1"
  check "shared release check for $1" bash scripts/check-release.sh "$1" "$(mktemp)"
else
  echo "SKIP  release state (pass the tag, vX.Y.Z, after the version bump)"
fi
if command -v wsl.exe >/dev/null 2>&1; then
  check "testbed verify and page snapshots" testbed
else
  echo "SKIP  testbed (no wsl.exe)"
fi

echo
echo "Branch: $(git branch --show-current)"
echo "Uncommitted:"
git status --short | sed 's/^/  /'
echo "Not on origin/main:"
git log --oneline origin/main..HEAD | sed 's/^/  /'
echo "Open specs (read the ones for this release before asking anything about it):"
ls .scratch/*/spec.md 2>/dev/null | sed 's/^/  /'
echo "Open issues:"
if command -v gh >/dev/null 2>&1; then
  gh issue list --state open --limit 100 | sed 's/^/  /'
else
  echo "  (no gh)"
fi
exit $fail
