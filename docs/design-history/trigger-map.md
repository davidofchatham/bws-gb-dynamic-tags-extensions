# Archive: Trigger map: update triggers that fire on their own (SHIPPED, unreleased)

> **DESIGN HISTORY — A RECORD, NOT A CURRENT-STATE SOURCE.** This file says what was decided and built when it was written, and is **not corrected** when policy or code later moves (`CLAUDE.md` §Spec lifecycle owns that rule). Cite it for PROVENANCE, never as a statement of how the code works now. For current state: `CLAUDE.md` §Update triggers, `tools/triggers/map.json`, the docblocks of `tools/triggers/match.js`, `.claude/hooks/trigger-map-edit.js`, and `.claude/hooks/trigger-map-commit.js`, and `docs/update-triggers.md`.

**Provenance.** The build spec for the trigger map, lifted whole 2026-12-04 from `.scratch/trigger-map/spec.md`, followed by what was settled during and after the build. Its `Status:` line reads as it did before the build. Its nine ticket files were not committed.

---

Status: ready-for-agent, after `fw-204-row-field-definitions` lands on `main`
Branch: its own branch off `main`, with a PR
Decided: grilling 2026-12-04 (Q1 to Q14, then the final summary), from item 4 of the 2026-12-04 retro handoff

## Problem

`CLAUDE.md` §Update triggers is a table an agent has to read and match by eye against the change it is making. It is not reliable, and it grows with every feature.

Measured 2026-12-04 at `a3468a3`:

- `CLAUDE.md` is 66,729 bytes, and §Update triggers is 45,379 of them. Between `441000c` (2026-08-20) and `a3468a3` the table went from 44 rows to 80, the average row from 344 to 561 bytes, and rows over 500 bytes with no rules section from 0 to 18.
- All 210 `bws_`/`BWS_` symbols named in the Trigger column exist in the code.
- 20 of the 85 shipped files match no row by file name, `bws_` function or constant, or class name: `assets/css/settings-page.css`, `assets/js/as-size-control.js`, `assets/js/editor-conditional-options.js`, `assets/js/entity-picker-control.js`, `assets/js/format-input-control.js`, `assets/js/option-group.js`, `assets/js/slot-fold-grammar.js`, `assets/js/src-chain-control.js`, `autoload.php`, `includes/classes/class-abstract-source.php`, `includes/classes/class-deprecated-tag-registry.php`, `includes/classes/class-source-interface.php`, `includes/classes/sources/class-current-post.php`, `includes/classes/sources/class-media.php`, `includes/classes/sources/class-taxonomy-term.php`, `includes/helpers/diagnostics.php`, `includes/tags/email-tags.php`, `includes/tags/fn-tags.php`, `includes/tags/image-tags.php`, `includes/tags/taxonomy-tags.php`. Whether each needs an entry was not checked.
- `.claude/hooks/commit-update-triggers-reminder.sh` writes to stderr and exits 0. The hooks documentation says "Claude never sees stderr from a hook that exits 0", and the 11 firings recorded in this project's transcripts carry the text in stderr with empty injected content.
- All four project hooks match only the `Bash` tool.
- `.git/hooks/pre-push` (copied from `tools/git-hooks/pre-push`) already runs `tools/test/run-all.sh`. The global `core.hooksPath` `pre-commit` chains to the repo's `.git/hooks/pre-commit`.

## Goal

Triggers fire reliably without anyone reading a table. A smaller `CLAUDE.md` is a side effect. No byte target.

## Decisions

1. **Map.** `tools/triggers/map.json` holds one entry per trigger: a short name, files, optional symbols, harness names, a one-line testbed or manual step, and a rules link. Longer prose moves to `docs/update-triggers.md`.
2. **Edit-time hook.** It puts matching entries into the agent's context through `hookSpecificOutput.additionalContext`, once per entry per agent per session. It covers `Edit`, `Write`, and the Serena edit tools.
3. **Narrowing.** An entry with symbols fires only when the edit touches one of them, or the function that encloses the change. An entry with files only fires on any edit to them. When an edit hits a shared file but no listed symbol, the hook prints only the candidate entry names.
4. **Git `pre-commit`.** `tools/git-hooks/pre-commit` runs `run-all.sh`, blocks on failure, and prints the testbed and manual steps for the staged files without blocking on them. It is installed by copy, like `pre-push`. `pre-push` stays.
5. **Claude hooks.** `commit-update-triggers-reminder.sh` is deleted. The three blocking hooks also match `PowerShell`.
6. **Map harness.** A harness under `tools/test/` fails on a missing path, symbol, harness, or rules link, and on a shipped file that is neither in an entry nor on an exempt list with a reason.
7. **Unmatched files.** Each of the 20 is reviewed during the build. It gets an entry if a harness or testbed check covers it, and otherwise an exempt line with a reason.
8. **`CLAUDE.md`.** §Update triggers keeps a short paragraph and a table of the triggers no file edit can detect. The map becomes the trigger index in the other rules: "never delete a trigger row whose trigger exists" covers map entries, and so does "full length in exactly one of the two". The §Documentation ownership row for update-trigger rules changes to match. §Documentation ownership is otherwise untouched.
9. **Lookup command.** `node tools/triggers/match.js <file>` prints the entries for a file. The `CLAUDE.md` paragraph tells agents to run it while planning or reviewing. The hooks and this command share one matcher.
10. **Move first, trim later.** Row prose moves verbatim. No rewording in this change.

## Done when

- All 80 triggers present at `a3468a3` (plus any added before the build starts) are accounted for in the map or in `CLAUDE.md`, and every harness name a row carried is in that trigger's entry or rules section.
- The edit-time hook is shown to reach both the main agent and a subagent.
- A failing harness blocks a commit.
- The `pre-commit` output survives the `rtk` command rewrite.
- The map harness passes under `run-all.sh`.
- The size drop of `CLAUDE.md` is reported.

## Unverified, check first

- The `additionalContext` JSON shape is quoted from the hooks documentation for `PostToolUse`. The `PreToolUse` form was not confirmed. Prove the chosen event on a real hook before building on it.
- Whether `rtk` strips git hook output from `git commit`.
- Edits made by scripts (`Bash`, `ctx_execute`) bypass the edit-time hook. Only the `pre-commit` output catches them.

## Out of scope

- Trimming or rewriting trigger prose.
- Reshaping §Documentation ownership.

## Settled during and after the build

Hook event, measured 2026-12-04 on Claude Code 2.1.318: `hookSpecificOutput.additionalContext` from both `PreToolUse` and `PostToolUse` reached the main agent and a subagent. `rtk` 0.48.0 prints only `ok <sha>` for a successful `git commit` and drops the hook output, so a `PostToolUse` hook repeats the steps to the agent.

Decided in the closing grilling, 2026-12-04:

- The Dependency version row keeps its trigger text in both `CLAUDE.md` and its rules section, and "New source class", "New option rename", and "New GB constraint" stay in both `CLAUDE.md` and the map, because each can happen with no listed edit.
- The map harness also checks the docs links in `CLAUDE.md` §Update triggers.
- The trimming that decision 10 deferred was done on this branch for the 21 sections that carried two differing trigger paragraphs.
- Each of the 20 "(shared files)" companion entries merged into its partner, which lists the former whole-file set as `wholeFiles`.
- Both blocking hooks that match a git command now match it with `-C` or `-c` in between.

Limits accepted with no tracker row:

- The commit hook does not follow a `cd` inside the command, and a successful command whose commit made nothing repeats the previous commit's steps.
- `pre-commit` runs the suite against the working tree, not the staged content.
- The edit hook ignores the include and exclude globs of `replace_in_files`, so it can over-fire, and a `Write` with two distant changes also checks the lines between them.
- `Write` and six of the Serena tools were never run live against the real edit hook; the harness drives their input shapes.
