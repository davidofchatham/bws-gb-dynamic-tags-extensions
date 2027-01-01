#!/usr/bin/env bash
# A/B render: render tags, or a whole page, on a git ref (before) and on this checkout (after).
#
#   tools/debug/ab-render.sh <tags-file> <url> [before-ref]    (before-ref defaults to HEAD)
#   tools/debug/ab-render.sh --page <url> [before-ref]
#
# Switches nothing: the ref is exported with `git archive` and mounted over the plugin in a
# throwaway wpcli container, so the git state and the served site's code are never touched.
# "after" is this checkout (a worktree works), uncommitted changes included; pass a before-ref
# when the change is already committed. Both arms share the testbed database, so a ref with a
# different plugin version may write to it on boot (upgrade routine).
# "before" runs the ref's plugin with THIS checkout's tools/fixtures/: the fixture schema loads
# from the mounted plugin, and it must describe the data the checkout seeded.
# <tags-file> holds one tag per line. All tags render in ONE wpcli container per arm.
# --page renders the URL's main query through the theme's template under WP-CLI (not a web
# request, so no page cache), normalizes both arms as the page snapshots do, and diffs them.
# Output lives in .scratch/ab-render/ (gitignored). Run from Git Bash, anywhere.
set -euo pipefail
page=
if [ "${1:-}" = --page ]; then page=1; shift; tags=; else tags=${1:-}; shift || true; fi
url=${1:-}; ref=${2:-HEAD}
{ [ -n "$page" ] || [ -f "$tags" ]; } && [ -n "$url" ] || { echo "usage: $0 <tags-file>|--page <url> [before-ref]" >&2; exit 2; }

root=$(cd "$(dirname "$0")/../.." && pwd)
out=$root/.scratch/ab-render
mkdir -p "$out"

sha=$(git -C "$root" rev-parse --short --verify "$ref^{commit}")
rm -rf "$out/before-build"
mkdir "$out/before-build"
git -C "$root" archive "$sha" | tar -x -C "$out/before-build"
rm -rf "$out/before-build/tools/fixtures"
cp -r "$root/tools/fixtures" "$out/before-build/tools/fixtures"

if [ -n "$page" ]; then
  ext=html
  # --url sets QUERY_STRING, not $_GET.
  cat > "$out/page.php" <<'INNER'
<?php
parse_str( (string) parse_url( (string) WP_CLI::get_runner()->config['url'], PHP_URL_QUERY ), $q );
$_GET     = $q;
$_REQUEST = array_merge( $_REQUEST, $q );
define( 'WP_USE_THEMES', true );
wp();
require ABSPATH . WPINC . '/template-loader.php';
INNER
  cat > "$out/run.sh" <<INNER
cd /var/www/vhosts/testbed/html
exec wp eval-file /ab/page.php --url='$url'
INNER
else
  ext=tsv
  tr -d '\r' < "$tags" | grep -v '^$' > "$out/tags.txt"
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
fi

# render <arm> <plugin dir to mount>
render() {
  MSYS_NO_PATHCONV=1 wsl.exe -d Ubuntu --exec bash -lc 'plugin=$(wslpath -a "$1") && ab=$(wslpath -a "$2") && cd ~/wp-litespeed && docker compose run --rm --no-deps -T -v "$plugin:/plugins/bws-gb-dynamic-tags-extensions:ro" -v "$ab:/ab:ro" --entrypoint bash wpcli /ab/run.sh' \
    ab-render "$(cygpath -m "$2")" "$(cygpath -m "$out")" \
    2> >(tr -d '\r' | { grep -v '^ *Container ' || true; } >&2) | tr -d '\r' > "$out/$1.$ext"
}

render before "$out/before-build"
rm -rf "$out/before-build"   # a leftover copy of the plugin pollutes searches
render after "$root"

echo "before = $ref ($sha), after = $root"
warn="means the probe proved nothing: the page or tag does not reach the changed code on this URL."

if [ -n "$page" ]; then
  # A render that died or redirected would compare equal on both arms.
  for arm in before after; do
    grep -q '</html>' "$out/$arm.html" || { echo "$arm: no full page rendered (a redirect does this; check the trailing slash), see $out/$arm.html" >&2; exit 1; }
    (cd "$root" && php -r '
      require "tools/test/page-snapshots.php";
      echo bws_page_snapshot_normalize( file_get_contents( $argv[1] ) );
    ' ".scratch/ab-render/$arm.html") > "$out/$arm.norm.html"
  done
  if grep -q '<body[^>]*error404' "$out/after.norm.html"; then echo "NOTE: this URL rendered the 404 page."; fi
  rc=0; diff -U0 "$out/before.norm.html" "$out/after.norm.html" || rc=$?
  [ "$rc" -le 1 ] || exit "$rc"
  if [ "$rc" = 0 ]; then echo "SAME"; echo "SAME on a bug fix $warn"; fi
  exit 0
fi

awk -F'\t' '
  NR == FNR { b[FNR] = $2; next }
  { s = (b[FNR] == $2) ? "SAME" : "CHANGED"
    printf "%-7s | %s\n  before: %s\n  after:  %s\n", s, $1, b[FNR], $2 }
' "$out/before.tsv" "$out/after.tsv"
echo
echo "A SAME row on a bug fix $warn"
