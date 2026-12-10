#!/usr/bin/env bash
#
# Refuse a tag whose tree is not ready to release, and write its release notes.
# Copied from the maintainer's private shared reference, which owns it and the
# release rules behind it: change it there, then copy it again.
#
# Usage, from the repo root with the tag checked out:
#   bash scripts/check-release.sh v1.2.0 <notes-file>
# Exit: 0 releasable, 1 refused (every failure is listed), 2 usage or setup error.

set -uo pipefail

tag=${1:-}
notes=${2:-}
if [[ ! $tag =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ ]] || [ -z "$notes" ]; then
	echo "usage: check-release.sh vX.Y.Z <notes-file>" >&2
	exit 2
fi
version=${tag#v}
main=$(grep -lE '^[[:space:]*]*Plugin Name:' ./*.php 2>/dev/null | head -n1)
[ -n "$main" ] || { echo "::error::No root PHP file with a 'Plugin Name:' header." >&2; exit 2; }

failed=0
fail() { echo "::error::$1"; failed=1; }
# same <place> <found>
same() { [ "$2" = "$version" ] || fail "$1 says '$2', tag says '$version'."; }
# first <sed-expression> <file>
first() { tr -d '\r' < "$2" | sed -nE "$1" | head -n1; }

same "$main header Version" "$(first 's/^[[:space:]*]*Version:[[:space:]]*([^[:space:]]+).*/\1/p' "$main")"

# Every *_VERSION constant the main file defines is read as the plugin's own.
while IFS= read -r found; do
	[ -z "$found" ] || same "$main version constant" "$found"
done <<< "$(tr -d '\r' < "$main" | sed -nE "s/.*define\([[:space:]]*['\"][A-Z0-9_]*_VERSION['\"][[:space:]]*,[[:space:]]*['\"]([^'\"]*)['\"].*/\1/p")"

if [ -f readme.txt ]; then
	same "readme.txt Stable tag" "$(first 's/^Stable tag:[[:space:]]*([^[:space:]]+).*/\1/p' readme.txt)"
	# A Changelog section here replaces the release notes in "View details".
	! grep -qiE '^==[[:space:]]*Changelog[[:space:]]*==' readme.txt \
		|| fail "readme.txt has a '== Changelog ==' section; CHANGELOG.md is the only changelog."
fi
if [ -f package.json ]; then
	found=$(first 's/^[[:space:]]*"version":[[:space:]]*"([^"]*)".*/\1/p' package.json)
	[ -z "$found" ] || same "package.json version" "$found"
fi
if [ -f README.md ]; then
	found=$(first 's/^\*\*Version:\*\*[[:space:]]*([^[:space:]]+).*/\1/p' README.md)
	[ -z "$found" ] || same "README.md version" "$found"
fi

if [ -f CHANGELOG.md ]; then
	tr -d '\r' < CHANGELOG.md \
		| awk -v h="## [$version] - " '
			index($0, h) == 1 && substr($0, length(h) + 1) ~ /^[0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9]/ { f = 1; next }
			f && /^## / { exit }
			f && !/^\[[^]]+\]:/' > "$notes"
	# Section names alone are not notes.
	grep -qvE '^[[:space:]]*(###.*)?$' "$notes" \
		|| fail "CHANGELOG.md has no '## [$version] - YYYY-MM-DD' section with text under it."
else
	fail "No CHANGELOG.md."
fi

left=$(git grep -nE '@since[[:space:]]+Unreleased' -- '*.php' ':!libs' ':!vendor' ':!tests' ':!tools' ':!scripts')
case $? in
	0) fail "Replace each '@since Unreleased' with $version:"; printf '%s\n' "$left" ;;
	1) ;;
	*) echo "::error::git grep failed." >&2; exit 2 ;;
esac

[ "$failed" -eq 0 ] && echo "$tag is releasable."
exit "$failed"
