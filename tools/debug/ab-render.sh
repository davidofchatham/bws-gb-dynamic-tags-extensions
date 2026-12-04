#!/usr/bin/env bash
# A/B render: render a list of tags on two builds YOU switch between; never touches git state.
#
#   tools/debug/ab-render.sh before <tags-file> <url>
#   (switch the build, e.g. stash the fix)
#   tools/debug/ab-render.sh after  <tags-file> <url>
#
# <tags-file> holds one tag per line. All tags render in ONE wpcli container per arm.
# Output lives in .scratch/ab-render/ (gitignored). Run from anywhere.
set -eu
arm=${1:-}; tags=${2:-}; url=${3:-}
case $arm in before|after) ;; *) echo "usage: $0 before|after <tags-file> <url>" >&2; exit 2 ;; esac
[ -f "$tags" ] && [ -n "$url" ] || { echo "usage: $0 before|after <tags-file> <url>" >&2; exit 2; }

root=$(cd "$(dirname "$0")/../.." && pwd)
out=$root/.scratch/ab-render
mkdir -p "$out"

if [ "$arm" = before ]; then
  tr -d '\r' < "$tags" | grep -v '^$' > "$out/tags.txt"
fi
[ -f "$out/tags.txt" ] || { echo "run 'before' first" >&2; exit 2; }

cat > "$out/run.sh" <<INNER
while IFS= read -r t; do
  r=\$(wp --path=/var/www/vhosts/testbed/html bws render-tag "\$t" --url=$url --porcelain 2>/dev/null || true)
  r=\${r//\$'\r'/}
  printf '%s\t%s\n' "\$t" "\${r//\$'\n'/\\n}"
done < /plugins/bws-gb-dynamic-tags-extensions/.scratch/ab-render/tags.txt
INNER

MSYS_NO_PATHCONV=1 wsl.exe -d Ubuntu -- bash -lc 'cd ~/wp-litespeed && docker compose run --rm --no-deps -T --entrypoint bash wpcli /plugins/bws-gb-dynamic-tags-extensions/.scratch/ab-render/run.sh' \
  2> >(tr -d '\r' | { grep -v '^ *Container ' || true; } >&2) | tr -d '\r' > "$out/$arm.tsv"

if [ "$arm" = before ]; then
  echo "before: $(wc -l < "$out/before.tsv") tags rendered. Now switch the build, e.g.:"
  echo "  git stash push -- <paths of the fix>      (restore later with: git stash pop)"
  echo "then run: $0 after $tags $url"
  exit 0
fi

[ -f "$out/before.tsv" ] || { echo "no before.tsv: run 'before' first" >&2; exit 2; }
awk -F'\t' '
  NR == FNR { b[FNR] = $2; t[FNR] = $1; n = FNR; next }
  { a = $2; s = (b[FNR] == a) ? "SAME" : "CHANGED"
    printf "%-7s | %s\n  before: %s\n  after:  %s\n", s, t[FNR], b[FNR], a }
' "$out/before.tsv" "$out/after.tsv"
echo
echo "A SAME row on a bug fix means the probe proved nothing: the tag does not reach the fixed code on this URL."
