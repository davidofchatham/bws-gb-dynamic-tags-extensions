#!/bin/sh
# Run every pure harness: php for *-test.php, node for *-test.js. Prints each failing file's
# output, then the failing names and a final tally; exits non-zero on any failure. Works from any cwd.
cd "$(dirname "$0")/../.." || exit 1

# Harnesses that load WordPress core get the version the testbed records, downloaded once per
# version, so this machine and CI test the same code. A set BWS_WP_CORE_DIR wins.
if [ -z "$BWS_WP_CORE_DIR" ]; then
  wp=$(sed -n "s/.*'wordpress' *=> *'\([0-9.]*\)'.*/\1/p" tools/fixtures/core-structures/env-versions.php)
  [ -n "$wp" ] || { echo "FAIL no WordPress version in env-versions.php"; exit 1; }
  cache=$HOME/.cache/bws-wp/$wp
  if [ ! -d "$cache" ]; then
    echo "Downloading WordPress $wp to $cache" >&2
    # Unpacked beside the cache and renamed, so an interrupted download leaves no half a cache.
    tmp=$cache.tmp.$$
    { mkdir -p "$tmp" && curl -sSfL -o "$tmp/wp.tgz" "https://wordpress.org/wordpress-$wp.tar.gz" &&
      tar -xzf "$tmp/wp.tgz" -C "$tmp" && rm "$tmp/wp.tgz" && mv "$tmp" "$cache"; } ||
      { rm -rf "$tmp"; echo "FAIL could not get WordPress $wp (offline? set BWS_WP_CORE_DIR)"; exit 1; }
  fi
  export BWS_WP_CORE_DIR="$cache/wordpress"
fi
pass=0; fail=0; failed=
for f in tools/test/*-test.php tools/test/*-test.js; do
  case $f in *.php) run=php ;; *) run=node ;; esac
  if out=$("$run" "$f" 2>&1); then
    pass=$((pass + 1))
  else
    fail=$((fail + 1)); failed="$failed $f"
    echo "--- $f"
    printf '%s\n' "$out" | grep -vE '^ *(ok|PASS) ' | tail -n 30
  fi
done
# Names last, so a caller that keeps only the tail still sees every one.
for f in $failed; do echo "FAIL $f"; done
echo "$pass passed, $fail failed"
[ "$fail" -eq 0 ]
