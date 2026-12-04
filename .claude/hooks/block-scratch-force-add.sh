#!/bin/bash
# CLAUDE.md §Spec lifecycle: ".scratch/ is gitignored and nothing under it is
# committed." A plain `git add .scratch/...` is already a no-op against an
# ignored path — this only catches the -f/--force bypass. All three (git add, the
# flag, the path) must sit in ONE command segment: another command's `rm -f` is not it.
INPUT=$(cat)
COMMAND=$(printf '%s' "$INPUT" | node -e '
let d="";process.stdin.on("data",c=>d+=c);
process.stdin.on("end",()=>{try{process.stdout.write(String(JSON.parse(d).tool_input.command||"").replace(/[\\`]\r?\n/g," "))}catch(e){}});
')

if printf '%s\n' "$COMMAND" | tr ';&|' '\n\n\n' \
   | grep -E '\bgit(\s+-[cC]\s+("[^"]*"|'\''[^'\'']*'\''|[^[:space:]]+))*\s+add\b' \
   | grep -E '(^|\s)(-f|--force)(\s|$)' \
   | grep -q '\.scratch'; then
  echo "Blocked: .scratch/ is gitignored and nothing under it is ever committed (CLAUDE.md §Spec lifecycle). Force-adding defeats that on purpose." >&2
  exit 2
fi

exit 0
