#!/bin/sh
# Run every pure harness: php for *-test.php, node for *-test.js. Prints only failing
# files and a final tally; exits non-zero on any failure. Works from any cwd.
cd "$(dirname "$0")/../.." || exit 1
pass=0; fail=0
for f in tools/test/*-test.php tools/test/*-test.js; do
  case $f in *.php) run=php ;; *) run=node ;; esac
  if "$run" "$f" >/dev/null 2>&1; then pass=$((pass + 1)); else fail=$((fail + 1)); echo "FAIL $f"; fi
done
echo "$pass passed, $fail failed"
[ "$fail" -eq 0 ]
