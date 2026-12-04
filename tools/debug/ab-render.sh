#!/usr/bin/env bash
# A/B render: render a list of tags on a git ref (before) and on this checkout (after).
#
#   tools/debug/ab-render.sh <tags-file> <url> [before-ref]    (before-ref defaults to HEAD)
#
# Switches nothing: the ref is exported with `git archive` and mounted over the plugin in a
# throwaway wpcli container, so the git state and the served site's code are never touched.
# "after" is this checkout (a worktree works), uncommitted changes included; pass a before-ref
# when the change is already committed. Both arms share the testbed database, so a ref with a
# different plugin version may write to it on boot (upgrade routine).
# "before" runs the ref's plugin with THIS checkout's tools/fixtures/: the fixture schema loads
# from the mounted plugin, and it must describe the data the checkout seeded.
# <tags-file> holds one tag per line. All tags render in ONE wpcli container per arm.
# Output lives in .scratch/ab-render/ (gitignored). Run from Git Bash, anywhere.
set -euo pipefail
tags=${1:-}; url=${2:-}; ref=${3:-HEAD}
[ -f "$tags" ] && [ -n "$url" ] || { echo "usage: $0 <tags-file> <url> [before-ref]" >&2; exit 2; }

root=$(cd "$(dirname "$0")/../.." && pwd)
out=$root/.scratch/ab-render
mkdir -p "$out"
tr -d '\r' < "$tags" | grep -v '^$' > "$out/tags.txt"

sha=$(git -C "$root" rev-parse --short --verify "$ref^{commit}")
rm -rf "$out/before-build"
mkdir "$out/before-build"
git -C "$root" archive "$sha" | tar -x -C "$out/before-build"
rm -rf "$out/before-build/tools/fixtures"
cp -r "$root/tools/fixtures" "$out/before-build/tools/fixtures"

# The first wp call runs unmuted, so a build that cannot boot fails the run instead of
# rendering every tag empty.
cat > "$out/run.sh" <<INNER
set -e
cd /var/www/vhosts/testbed/html
wp eval ';' --url='$url' >/dev/null
while IFS= read -r t; do
  r=\$(wp bws render-tag "\$t" --url='$url' --porcelain 2>/dev/null </dev/null || true)
  r=\${r//\$'\r'/}
  printf '%s\t%s\n' "\$t" "\${r//\$'\n'/\\\\n}"
done < /ab/tags.txt
INNER

# render <arm> <plugin dir to mount>
render() {
  MSYS_NO_PATHCONV=1 wsl.exe -d Ubuntu --exec bash -lc 'plugin=$(wslpath -a "$1") && ab=$(wslpath -a "$2") && cd ~/wp-litespeed && docker compose run --rm --no-deps -T -v "$plugin:/plugins/bws-gb-dynamic-tags-extensions:ro" -v "$ab:/ab:ro" --entrypoint bash wpcli /ab/run.sh' \
    ab-render "$(cygpath -m "$2")" "$(cygpath -m "$out")" \
    2> >(tr -d '\r' | { grep -v '^ *Container ' || true; } >&2) | tr -d '\r' > "$out/$1.tsv"
}

render before "$out/before-build"
rm -rf "$out/before-build"   # a leftover copy of the plugin pollutes searches
render after "$root"

echo "before = $ref ($sha), after = $root"
awk -F'\t' '
  NR == FNR { b[FNR] = $2; next }
  { s = (b[FNR] == $2) ? "SAME" : "CHANGED"
    printf "%-7s | %s\n  before: %s\n  after:  %s\n", s, $1, b[FNR], $2 }
' "$out/before.tsv" "$out/after.tsv"
echo
echo "A SAME row on a bug fix means the probe proved nothing: the tag does not reach the fixed code on this URL."
