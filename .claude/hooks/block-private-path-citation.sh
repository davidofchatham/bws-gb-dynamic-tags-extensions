#!/bin/bash
# CLAUDE.md §Cross-link rules: "SHIPPED CODE CITES IDS, NOT PRIVATE PATHS."
# includes/, assets/, docs/adr/, README.md and CHANGELOG.md must never gain a
# reference to a .scratch/ or .claude/ path — those are unreadable to anyone
# but the author. Blocks `git commit` if the staged diff adds one there.
INPUT=$(cat)
# One line per `git commit` in the command: its `-C` folder, or `.` for the session's.
DIRS=$(printf '%s' "$INPUT" | node -e '
let d="";process.stdin.on("data",c=>d+=c);
process.stdin.on("end",()=>{try{
const command=String(JSON.parse(d).tool_input.command||"").replace(/[\\`]\r?\n/g," ");
const commit=/\bgit((?:\s+-[cC]\s+(?:"[^"]*"|\x27[^\x27]*\x27|\S+))*)\s+commit\b/g;
for(const found of command.matchAll(commit)){
const to=/-C\s+("[^"]*"|\x27[^\x27]*\x27|\S+)/.exec(found[1]);
console.log(to?to[1].replace(/^["\x27]|["\x27]$/g,""):".");
}}catch(e){}});
')

[ -z "$DIRS" ] && exit 0

repo_of() { git -C "$1" rev-parse --path-format=absolute --git-common-dir 2>/dev/null; }
OURS=$(repo_of "${CLAUDE_PROJECT_DIR:-.}")

while IFS= read -r DIR; do
  if [ "$DIR" != . ]; then
    THEIRS=$(repo_of "$DIR")
    # A folder git cannot read (a shell variable, say) is checked as the session's.
    if [ -z "$THEIRS" ]; then DIR=.
    # `-C` into another repository: its commit is not ours to judge.
    elif [ "$THEIRS" != "$OURS" ]; then continue
    fi
  fi
  TOP=$(git -C "$DIR" rev-parse --show-toplevel 2>/dev/null) || continue
  HITS=$(git -C "$TOP" diff --cached -U0 -- includes assets docs/adr README.md CHANGELOG.md 2>/dev/null \
    | grep -E '^\+[^+]' \
    | grep -E '\.scratch/|\.claude/')

  if [ -n "$HITS" ]; then
    echo "Blocked: staged diff cites a .scratch/ or .claude/ path inside shipped code/docs (CLAUDE.md §Cross-link rules — shipped code cites IDs, not private paths)." >&2
    echo "$HITS" >&2
    exit 2
  fi
done <<EOF
$DIRS
EOF

exit 0
