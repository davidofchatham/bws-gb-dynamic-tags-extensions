#!/usr/bin/env bash
# Narrow a GenerateBlocks or GB Pro release diff to what this plugin reaches.
#
#   tools/debug/gb-touchpoint-diff.sh <old-plugin-dir> <new-plugin-dir>
#
# Each argument is an unpacked plugin root (the folder holding plugin.php), core or Pro, old then
# new. Reads no site and writes nothing.
#
# "What we reach" is every GenerateBlocks_* class name and generateblocks_* hook or function name
# that includes/ or assets/js/ mentions, so the list follows the code, plus three WordPress hook
# names GenerateBlocks can rewire under us (render_block, register_block_type_args, uses_context;
# edit that line when we reach another). A changed
# PHP file is printed when it DEFINES one of those names, or when its changed lines MENTION one.
# That is a pointer to read, not a verdict: a name we call can change behavior from a file that
# mentions none of them, and a clean run says nothing about wire shapes or the editor.
#
# Then the editor filters assets/js/ uses: how many built files carry each, old against new. A drop
# to 0 is a filter that left. A count that is the same says only that the name is still there.
#
# Then: docs/update-triggers.md#dependency-version-change says what to do with the answer.
set -uo pipefail
[ $# -eq 2 ] || { echo "usage: $0 <old-plugin-dir> <new-plugin-dir>" >&2; exit 2; }
old=$1
new=$2
for d in "$old" "$new"; do [ -f "$d/plugin.php" ] || [ -f "$d/init.php" ] || { echo "not a plugin root: $d" >&2; exit 2; }; done
root=$(cd "$(dirname "$0")/../.." && pwd)
php_files() { (cd "$1" && find . -name '*.php' -not -path '*/languages/*' -not -path '*/dist/*' -not -path '*/vendor/*' -not -path '*/node_modules/*' | sed 's#^\./##' | sort); }
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT

grep -rhoE '\bGenerateBlocks_[A-Za-z0-9_]+|\bgenerateblocks_[a-z0-9_]+' "$root/includes" "$root/assets/js" | sort -u > "$tmp/ours"
cp "$tmp/ours" "$tmp/ours_gb"   # only these count as DEFINED: a block's own render_block() method is not the hook
# The one list that needs upkeep: WordPress hooks GenerateBlocks can rewire under us.
printf '%s\n' render_block register_block_type_args uses_context >> "$tmp/ours"
sort -u -o "$tmp/ours" "$tmp/ours"
[ -s "$tmp/ours" ] || { echo "found no GenerateBlocks names in $root: wrong checkout?" >&2; exit 2; }

echo "--- changed PHP files that define or mention a name we reach ($(wc -l < "$tmp/ours" | tr -d ' ') names) ---"
flagged=0
others=""
while IFS= read -r rel; do
	[ -f "$new/$rel" ] || continue   # a removed file is listed below
	defines=""
	if [ -f "$old/$rel" ]; then
		diff -U0 "$old/$rel" "$new/$rel" | tr -d '\r' | grep -E '^[-+]' | grep -vE '^(---|\+\+\+)' > "$tmp/changed"
	else
		tr -d '\r' < "$new/$rel" | sed 's/^/+/' > "$tmp/changed"
	fi
	defines=$(grep -ohE '^\s*(final |abstract )?class [A-Za-z0-9_]+|function [A-Za-z0-9_]+' "$new/$rel" | awk '{print $NF}' | sort -u | grep -owFf "$tmp/ours_gb" | sort -u | tr '\n' ' ')
	mentions=$(grep -owFf "$tmp/ours" "$tmp/changed" | sort -u | tr '\n' ' ')
	if [ -n "$defines$mentions" ]; then
		flagged=$((flagged + 1))
		new_tag=""; [ -f "$old/$rel" ] || new_tag=" (new file)"
		echo "$rel$new_tag"
		[ -n "$defines" ] && echo "    defines:  $defines"
		[ -n "$mentions" ] && echo "    mentions: $mentions"
	else
		others="$others$rel"$'\n'
	fi
done < <(php_files "$new" | while IFS= read -r rel; do [ -f "$old/$rel" ] && cmp -s "$old/$rel" "$new/$rel" || echo "$rel"; done)
[ "$flagged" -gt 0 ] || echo "(none)"

echo
echo "--- changed PHP files that mention none (names only) ---"
printf '%s' "${others:-(none)
}"

echo
echo "--- PHP files only in the old plugin (removed) ---"
php_files "$old" | while IFS= read -r rel; do [ -f "$new/$rel" ] || echo "  $rel"; done

echo
echo "--- editor filters assets/js uses: built files that carry each, old -> new ---"
grep -rhoE 'generateblocks\.editor\.[A-Za-z.]+' "$root/assets/js" | sed 's/\.$//' | sort -u | while IFS= read -r f; do
	o=$(grep -rlF "$f" "$old/dist" --include='*.js' 2>/dev/null | wc -l | tr -d ' ')
	n=$(grep -rlF "$f" "$new/dist" --include='*.js' 2>/dev/null | wc -l | tr -d ' ')
	echo "  $f: $o -> $n"
done
