# CLAUDE.md

A WordPress plugin extending GenerateBlocks & GB Pro's Dynamic Tags with a concise set of tags for power users. See [README.md](README.md) and [`docs/tag-reference.md`](docs/tag-reference.md) for project overview and architecture.

## Dependencies

- WordPress (core APIs)
- GenerateBlocks plugin, required (`GenerateBlocks_Register_Dynamic_Tag`, `GenerateBlocks_Dynamic_Tags`, `GenerateBlocks_Dynamic_Tag_Callbacks`)
- GenerateBlocks Pro, required (plugin header `Requires Plugins: generateblocks-pro`), because the repeater-row reads stand in for Pro's own `loop_item` and its query loops. The Pro classes we call (`GenerateBlocks_Pro_Dynamic_Tags_ACF`, `GenerateBlocks_Pro_Pattern_Library`) and two version-gated GB core classes present only on newer GB (`GenerateBlocks_Meta_Handler`, `GenerateBlocks_Dynamic_Tag_Security`) stay `class_exists()`-guarded, so a missing class degrades instead of fataling
- Custom fields plugin (ACF or compatible — all calls guarded with `function_exists()`)

## Development

No build pipeline or linter. Edit PHP directly, test in a WordPress environment.

**Large files are read in ranges, never whole.** Several source files run 1,500–3,000 lines and are mostly PHPDoc (`base-shared.php`, `base-tags.php`, `deprecated-tags.php`, `slot-fold.php`, `field-helpers.php`, `preview-helpers.php`, among others); one full read of a pair costs a large slice of the context window. Find the function with Grep (`-n`) first, then `Read` with `offset`/`limit` around it, or pull a single function with the codebase-memory `get_code_snippet` tool. After an edit, re-read only the edited range, never the whole file.

**Asked whether a release is ready? Run `sh tools/release-ready.sh [vX.Y.Z]`,** then read each spec it lists that belongs to the release, and its folder's notes, before asking the user anything about the release.

**Two test layers — run the pure harness always, route integration through the testbed.** Pure harnesses under `tools/test/` run via `php tools/test/<name>.php`; CI runs these only when a release tag is pushed (`.github/workflows/release.yml`), so run `tools/test/run-all.sh` locally before commit. WordPress integration runs through a seeded WP site, the **testbed**, on the local wp-litespeed OpenLiteSpeed/Docker env — the two entrypoints are `bin/wp.sh testbed bws render-tag` and `bin/seed.sh testbed core-structures`. **Prefer routing integration smoke tests through it over hand-built pages or live-site probes.**

Full harness catalog (which harness is pure vs. requires-the-real-file, the three impure ones, the node-based ones): [`docs/testing.md`](docs/testing.md). Operating the testbed (the two staleness layers, seeding, the visible-row mandate, sweep cost, running page snapshots): [`docs/testbed.md`](docs/testbed.md), and reading it is not optional before an integration run.

## Documentation ownership

Single source of truth per content type. Other files link, never duplicate.

**DOC/CODE DRIFT IS SURFACED FOR A HUMAN DECISION, NEVER RESOLVED ON A DEFAULT.** Quote both sides, say what `git log` shows about when each was written, and ask which one moves. The direction is NOT derivable from the artifacts, because two opposite histories leave identical evidence:

- **the code is UNFINISHED against a recorded decision** — the doc IS the decision, the code never caught up, and the repair is to finish the code;
- **the code changed deliberately and the doc was never updated** — the decision itself moved, and only the person who moved it knows that; rewriting the code would silently undo a considered change.

A decision taken in conversation that reached a plan but no commit looks exactly like the second and is the first. Nothing in the tree distinguishes them.

**The PRESUMPTION still favors the doc** — documentation here usually precedes code, so that is the way to bet, but not a license to edit. Resolving toward the doc needs no note once decided. Resolving toward the code additionally gets a note at the site of the change explaining why it was allowed there. An exception is not precedent.

**A RULE'S AXIS IS OWNED ONCE; ITS CONSEQUENCE MAY BE RESTATED ANYWHERE.** The axis is *what decides* — the predicate, the comparison, the derivation. The consequence is what an author or a reader observes. Any doc, PHPDoc or comment may state the consequence; only the enforcing site may name the axis, and a non-owner that names one is the defect, whether or not it currently agrees. That is grep-detectable, which is the point. Live instance: `docs/update-triggers.md` §SLOT SOURCE HAND-OFF change and `bws_fold_chain_join()`'s own PHPDoc — the axis lives at the PHPDoc only, derived after the `same` merge's rule changed axis three times and every site that had named one went stale while every site that had named only the consequence stayed true.

**ONE NARROW EXEMPTION — A HARNESS MAY NAME AN AXIS IT MECHANICALLY PINS.** Where an assertion
beside the comment checks the statement, drift fails the suite by name and the prose cannot rot
unobserved; a test that cannot say what it tests is worse than one that repeats the owner. The
exemption is per-CLAUSE, not per-file, and the test is "does something below this sentence break if
it goes wrong" — so an UNPINNED clause in an otherwise-pinned block still takes a pointer (see
`slot-fold-test.php` §P16.4, whose DERIVATION SOURCE clause is pinned by nothing and points at
`bws_fold_chain_join()`'s PHPDoc instead). A stale comment never fails a suite; that is the whole
reason the exemption is this narrow, and why it is not a general licence for test files.

**A CLAIM ABOUT WHAT AN INSTRUMENT DOES IS MEASURED OR PINNED, NEVER INFERRED.** Prose describing
how an instrument behaves rests on a run, or on an assertion that holds the behavior. The code's
shape is not evidence for it, and neither is the code's own output: **a runtime message is an
instruction to the operator, not a description of the script.** The two rules above govern WHO may
state a rule and WHERE a pinned one may be repeated; this one governs what a sentence rests on, and
it is the rule the drift rule cannot reach — drift fires once two sides disagree, and a claim
nobody measured reads as agreement until someone checks. Where an instrument's doc and its code
already disagree, resolve it as drift; this clause is about not writing the sentence that way.

| Content type | Owner | Notes |
|---|---|---|
| User-facing tag overview / quickstart | `README.md` | Repo-visitor framing; don't replicate technical schemas. Prose describing work that is merged but not yet in a tagged release carries an `**[UNRELEASED]**` marker (heading suffix for a whole new section, paragraph prefix for a new paragraph, inline `**[UNRELEASED: <what>]**` for a clause inside existing prose), stripped when the release is tagged — see [`docs/update-triggers.md`](docs/update-triggers.md#release-finalized). The table's "Description" column is also the pinned source of each base tag's registered picker `description` (a Returns edit, a description edit or a renamed tag title reruns `tools/test/tag-description-test.php`, which also ties the "Picker name" column to each registered title's short name) |
| Current architecture (templates, sources, options, GB types, render order) | `docs/tag-reference.md` | Authoritative |
| Cross-cutting vocabulary (output-shape terms: single-result, composite string, list mode, query loop; etc.) | Owning schema doc (e.g. `docs/tag-reference.md` §Output shape) | Defined ONCE beside the schema it describes — NO standalone glossary (avoids schema/glossary drift). `CONTEXT.md` invariants *use* terms, never define them. |
| Cross-cutting LIVE invariants / design models (source-analog, `use`-dispatch Model B, strip-default, qualifying gate, label-scope) | `CONTEXT.md` | Principles that span many callbacks + bind now. Links schemas in `tag-reference.md`, rationale in `docs/design-history/` once the plan is finished (a live plan until then). NOT schemas/state-tables/narrative. Post-ship migration target — see §Spec lifecycle. |
| Editor-time tag configuration preview text (markers, assembly, warnings, per-template + try_ shapes, examples) | `docs/editor-tag-previews.md` | Authoritative; `tag-reference.md` keeps a one-line forward-ref. Built by `bws_build_preview_label()` in `preview-helpers.php`. |
| Plugin's response to GB constraints (default-strip strategy, etc.) | `docs/tag-reference.md` | Lives alongside the architecture it shapes; editor-JS control *mechanism* owned by `docs/editor-controls.md` |
| GB-imposed constraints | `docs/gb-constraints.md` | Pure GB facts; our responses go in `tag-reference.md` |
| What a CO-RESIDENT plugin's own code does where it meets ours (hooks it registers, names it claims, what it does with a value we hand it) | `docs/coresident/<plugin>.md` | **One file per plugin** (`gb-query-enhancements.md` and `woocommerce.md` today; ACF when something is measured worth keeping). **A premium plugin's facts (GB Pro) are the exception: they live in the private shared reference library, never in this public repo, and shipped code states only the consequence.** Not GB itself — pure GB facts stay in `gb-constraints.md`, which links across. Every claim dated and version-stamped, because none of it is ours to keep true. States the foreign fact and names where OUR response is enforced; never states the response's axis |
| External-plugin integration API | `docs/plugin-integration.md` | Code-level guide; link `tag-reference.md` for schemas |
| Custom editor-control architecture (`bws-*` control pattern, `tagSpecificControls` seam, `setState` param authority + `delete`-omit idiom, composite "two controls one key", dynamic labels / entry filter / reconcile-on-src-change, **the option-group WRAPPER** = `_group`/`_group_lead` + `option-group.js`'s CSS-joined run, lead-boxes-alone, captions-belong-to-controls; **the `use` read wrapper** = `use-read-control.js`) | `docs/editor-controls.md` | GB facts in `gb-constraints.md`; load-bearing invariants → PHPDoc on the control classes. **The split against `tag-reference.md` is by OPTION KEY:** a row with a key is catalog (name, label, help, values, conditionals) and stays there; a row describing a control, or a POSITION INSIDE A VALUE (a chain step's slug/arg/`limit(N)`), is mechanism and lives here. **The field-discovery MECHANISM is not here** — decoupled to `field-selector.md` (own ship/lifecycle); its `bws-field-combo` control + REST endpoint own their invariants via the spec issue → PHPDoc on ship. The field configuration NOTE that mechanism emits is here, beside the chain-step control that renders it. |
| Historical N×M tag names + **completed** rename trackers | `docs/deprecated-tags-options.md` | Migration reference only — no current-state info. In-progress / under-consideration renames stay in `tag-reference.md` until completed, then move here. |
| Post-content pipeline (helpers + history) | `docs/post-content-processing-reference.md` | Implementation + standalone-era history |
| Harvest/replay verification instrument (what it is, how a run is driven, what a clean diff proves) | `tools/harvest-replay/README.md` | Read FIRST when touching any of the three scripts. `docs/update-triggers.md` states the rules a run rides on; the CHANGELOG-facing outcome is not its business. `bin/harvest-tags.sh` + the harvest fixture live in the ENV repo. |
| Update-trigger RULES (what a harness run does and does not prove, per trigger) | `docs/update-triggers.md` | One section per trigger. **`tools/triggers/map.json` is the INDEX** — trigger + files + harnesses to run + link; a trigger is at full length in exactly one of the two, never both. `CLAUDE.md` §Update triggers holds only what no file edit fires. A trigger with nothing to say past "update that doc" has no section here. |
| Full test-harness catalog (which is pure vs. requires-the-real-file, the three impure ones, the node-based ones) | `docs/testing.md` | `CLAUDE.md` §Development keeps the one-paragraph summary and the two-layer rule, points here for the catalog |
| Operating the fixture testbed (entrypoints, the two staleness layers, seeding, visible-row mandate, the one-boot-per-CONTEXT sweep rule, running page snapshots) | `docs/testbed.md` | `CLAUDE.md` §Development owns the two-LAYER rule and points here; this owns the operation. `bin/*.sh` live in the ENV repo, and so does env-generic operation (page-cache bust, purge): the env `README.md` owns it, this links. Blueprint specifics stay in `tools/fixtures/core-structures/README.md`. |
| Shipped versions | `CHANGELOG.md` | Append-only. [Keep a Changelog 1.1.0](https://keepachangelog.com/en/1.1.0/): merged-but-untagged entries go under `## [Unreleased]`, which names no version; the number is chosen at release, when the section becomes `## [x.y.z] — <date>` and a fresh empty `## [Unreleased]` goes above it. Until then, code written in the cycle says `@since Unreleased`, and a readme.txt upgrade notice sits under `= Unreleased =` |
| Non-bug future-work TRACKER (visible index: item + blockers + interactions + pointer to detail home) | `docs/future-work.md` | Tracked/reviewable surface over hidden detail homes. Indexes, never duplicates detail. Columns: **Blocked by** (hard prereq), **Interacts with** (soft coupling), **Detail home** (design + implicit certainty). No status column — certainty is read from the detail home. **Bugs → GitHub Issues only, never here.** Avoid one GH issue per speculative enhancement. When unsure where work belongs, ASK. |
| SPEC for one in-flight piece of work (problem, interfaces, invariants, tasks, scope) | `.scratch/<feature-slug>/spec.md` | Gitignored while in flight; at merge it lifts into `docs/design-history/` and the PR body is written too (rule: `docs/agents/issue-tracker.md` §When the work merges). Bugs are GitHub Issues and never a spec file. Split + conventions: `docs/agents/issue-tracker.md`. Lifecycle + post-ship migration: §Spec lifecycle. |
| Spec-lifecycle RULES (post-ship migration, plan-commits-when-finished / retirement mechanics, §SETTLED index practice, bug-filing criteria) | `docs/spec-lifecycle.md` | `CLAUDE.md` §Spec lifecycle keeps the one-paragraph summary, points here for the rules |
| Cross-link RULES (README-paraphrase limits, MEMORY.md one-liners, ADR-unverifiable-evidence rationale, detail-home exemption, bare-`#N` rule, design-history dangling-path exemption) | `docs/cross-link-rules.md` | `CLAUDE.md` §Cross-link rules keeps the summary + the hook pointer, points here for the rules |
| Pending-plan / enhancement DETAIL (homes the tracker points at) | `.scratch/plans/*.md`, or `memory/` (cross-cutting concepts); not GitHub issues (`docs/agents/issue-tracker.md`) | Not under `docs/` (except when migrated). Every item also gets a `docs/future-work.md` tracker row — don't leave work tracked only in a hidden file. |
| Rationale of record for a SHIPPED or RETIRED decision ("design history") | `docs/design-history/*.md` | Committed, historical, and **never corrected** — §Spec lifecycle owns that rule; the per-file banner restates it. An archived plan MOVES here the first time a committed file cites it (see §Cross-link rules); the rest stay private under `.scratch/plans/archive/`. **Cite one with a provenance verb** — "hardened against", "build record", "the decision that produced" — never "see X for how this works". That phrasing is the whole line between a record and a false current-state source, and it is the only one of these guards a diff can catch. |
| Claude session prefs / cross-session pointers | `memory/MEMORY.md` (external — Claude Code's per-project config dir, not in this repo) | Pointer index; don't duplicate doc content |
| Claude in-repo behavior + this policy | `CLAUDE.md` | Dependencies, dev workflow, and the §Update triggers no file edit fires (last section); all schema and all trigger RULES deferred to `docs/` |
| Agent-skill config (issue tracker, triage labels, domain doc layout) | `docs/agents/*.md` | Consumed by Pocock engineering skills; set via `/setup-matt-pocock-skills` |

### Code comments

**A comment states the CURRENT rule and its reason, once, as short as it stays true.** Keep every invariant, every "never X, because Y" guard, and anything a doc points at (a "see `fn()`'s PHPDoc" citation makes that docblock load-bearing). Cut what only explains how the code got here — what it replaced, what a draft did, which release fixed what — because `git log -S` finds it; the CLAUDE.md budget test applies (would the sentence be true had the instance never happened?). Cite FW/ADR/`#N` ids only where they point to live work or a decision, never as provenance. An id may close a `@since` line or label a test that guards against a regression, as a lookup key after one clause of what changed; the story behind it stays in the commit and the CHANGELOG. One reason gets stated once; other sites point to it.

**A comment that states a rule another site owns may MOVE to the owner** (the axis rule above), leaving a pointer — relocation, never duplication. Trim when already editing a file; whole-file passes only when asked, verified by an unchanged `php -w` strip plus the file's harnesses.

### Line wrapping

**Markdown prose is NOT hard-wrapped — one paragraph, one line.** Table rows, list items and code blocks keep their own lines. No exceptions by destination: a repo doc and a GitHub issue body take the same treatment. Commit messages are the one surface that stays wrapped (not Markdown, never reflowed, `git log` does not soft-wrap). What the rule costs on a POSTED surface is in `docs/agents/issue-tracker.md`.

**Going forward only.** Unwrap a file's prose when you are already editing it; a whole-repo sweep only when asked.

### This file's own budget

**CLAUDE.md carries RULES; the commit body carries the INSTANCE that produced them.** Test: would the
sentence still be true if the instance never happened? If the sentence IS the instance, it belongs in
the commit message — permanent, dated by construction, and found by `git log -S'<phrase>' -- CLAUDE.md`
exactly when someone asks why a rule is here. This file has been exempting itself from a rule it
states one level up (§Spec lifecycle: the CHANGELOG carries the delta, the commit body the cause).
An instance that IS a rule's boundary is not an example, and stays.

**NO SIZE CEILING, DELIBERATELY.** Most of this file is INDEX — ownership rows and trigger rows — and
an index grows with the repo by design: new owner doc, new row. A byte target points a trimmer at that
majority, where deleting a row removes no obligation, only its discoverability. Two clauses instead of
a number:

- **Never delete an ownership row whose doc still owns something, or a trigger row or map entry whose trigger still exists.** The safe operation is to move a row's DETAIL into the doc it links and leave the row short.
- **Only the PROSE has a budget, because only the prose accretes.** Watch it with
  `git log --stat -- CLAUDE.md`; nothing authorizes a cut on size alone. Evidence too big for a commit
  body goes to `docs/design-history/`, exempt from tidying by construction.

### Cross-link rules

Reference by link + section anchor, never copy; a doc no longer authoritative for a topic gets a
forward-reference, not stale text; moving a plan repoints every citation to it in the same edit.
Shipped code cites IDs, not private `.scratch/`/`.claude/` paths — mechanically enforced by
[`.claude/hooks/block-private-path-citation.sh`](.claude/hooks/block-private-path-citation.sh) for
`includes/`, `assets/`, `docs/adr/`, `README.md` and `CHANGELOG.md`; that hook is now the axis for
the exact scope, this section states the consequence.

Full rules (README-paraphrase limits, MEMORY.md one-liners, the ADR-unverifiable-evidence rationale,
the detail-home exemption, the bare-`#N`-means-GitHub-issue rule the hook can't check, the
design-history dangling-path exemption): [`docs/cross-link-rules.md`](docs/cross-link-rules.md).

## Spec lifecycle

**A SPEC IS A LOCAL FILE — `.scratch/<feature-slug>/spec.md`.** It owns the problem statement, the
interfaces, the invariants, the tasks and the scope for one in-flight piece of work. One per piece
of work, not per release. The PR body is where the decided spec becomes public, and a finished spec
lifts into `docs/design-history/` — `.scratch/` is gitignored and a file there reaches the repo
only by that lift. Bugs stay GitHub Issues; `docs/agents/issue-tracker.md`
owns the split and the ticket conventions.

**The root `SPEC.md` artifact is RETIRED.** Do not create one. In-code citations of the form
`SPEC §V<n>` (or `SPEC.md §V<n>`) predate the retirement and dangle — repoint them to a real home
when you touch one; none is load-bearing.

Post-ship migration rules (where a finished plan's load-bearing invariants land), the
plan-commits-when-finished / retirement-split mechanics, the §SETTLED index practice for long-lived
plans, and the bug-filing criteria (deferred fix, external waiter, unpinned regression, second
instance of a defect class — never a same-session fix) are all in
[`docs/spec-lifecycle.md`](docs/spec-lifecycle.md).

## Agent skills

### Issue tracker

Hybrid: specs + build tickets are local markdown under `.scratch/<feature-slug>/` (gitignored, never committed — the PR body publishes); bugs and any record that must outlive the change are GitHub Issues for `davidofchatham/bws-gb-dynamic-tags-extensions` (`gh` CLI). See `docs/agents/issue-tracker.md`.

### Triage labels

Canonical default label strings, carried as GitHub labels on the GitHub half and as a `Status:` line on the local half. See `docs/agents/triage-labels.md`.

### Domain docs

Single-context — `CONTEXT.md` + `docs/adr/` at the repo root. See `docs/agents/domain.md`.

## Update triggers

**[`tools/triggers/map.json`](tools/triggers/map.json) is the trigger index.** While planning or reviewing a change, run `node tools/triggers/match.js <file>` for each file in play. Run what each entry that applies names, then read its linked **rules** section in [`docs/update-triggers.md`](docs/update-triggers.md) — that is where what the run does and does not prove is stated, and it is not optional reading. The edit-time hook reads the same map, but an edit made by a script does not reach it; at commit, the `pre-commit` hook (installed by copy from `tools/git-hooks/`) prints only the testbed and manual steps for the staged files, so an entry with no such step is not named there, an entry whose symbols the change does not touch is named without its step, and a PHP file whose only change is comments names none. The tables below hold what the map cannot fire.

| Trigger | Run | Rules |
|---|---|---|
| New source class / template / option key | `tag-reference.md` first; CHANGELOG entry | — |
| New option rename | `deprecated-tags-options.md` tracker + `tag-reference.md` if it affects current names | — |
| Tag / source / option / default renamed | All four: `tag-reference.md` (current state), `deprecated-tags-options.md` (rename row), CHANGELOG, any code references | — |
| New external-plugin API affordance | `plugin-integration.md`; CHANGELOG entry | — |
| New GB constraint discovered | `gb-constraints.md`; if it forces a design change, note the response in `tag-reference.md` | — |
| User-visible feature ships | `README.md` overview update, marked `**[UNRELEASED]**` (see §Documentation ownership, README row) + CHANGELOG | — |
| Decision recorded in a plan file that carries a §SETTLED index (closed OR reopened) | add/flip its row in that plan's §SETTLED index **in the same edit**; rows are pointers, never content. See [`docs/spec-lifecycle.md`](docs/spec-lifecycle.md) §Long-lived plan files | — |
| Dependency version change on the fixture site — WordPress core, GenerateBlocks, GB Pro, GB Query Enhancements, ACF Pro, WooCommerce or GeneratePress AI moving version (the set `env-versions.php` records) | *see rules* | [rules](docs/update-triggers.md#dependency-version-change) |

A mapped trigger can also fire where its entry does not see it, mostly in a file it does not list. Then run what the named entry says:

| Map entry | Also fires on | Rules |
|---|---|---|
| Field-discovery change | a flip of any option to/from `bws-field-combo` | [rules](docs/update-triggers.md#field-discovery-change) |
| Text read-seam / link-wrap change | a new seam absorber (e.g. `{{join}}` slots) | [rules](docs/update-triggers.md#text-read-seam--link-wrap-change) |
| Invisible per-tag editor control or its anchor wrapper | a control added in a new JS file, or a new filter on `generateblocks.editor.tagSpecificControls` | [rules](docs/update-triggers.md#invisible-per-tag-editor-control-or-its-anchor-wrapper) |
| Editor preview-CONTEXT change | any new filter on `generateblocks.editor.preview.context` | [rules](docs/update-triggers.md#editor-preview-context-change) |
| L2 read-seam change; Source-gate change | a new caller of the L2 seam | [L2](docs/update-triggers.md#l2-read-seam-change), [gate](docs/update-triggers.md#source-gate-change) |
| Chain-ROOT offering change | a new source class implementing `is_selectable_root()` | [rules](docs/update-triggers.md#chain-root-offering-change) |
| Field-option LEAF or slot-read change | a new consumer | [rules](docs/update-triggers.md#field-option-leaf-or-slot-read-change) |
| Stripped-`use`-default change | a new read site recovering an absent `use`, or a new leaf | [rules](docs/update-triggers.md#stripped-use-default-change) |
| `limit` interpretation change; `limit`-default / list-slice change | a new `bws_clamp_limit` call site | [interpretation](docs/update-triggers.md#limit-interpretation-change), [default](docs/update-triggers.md#limit-default--list-slice-change) |
| Folded-slot REGISTRATION or RESOLUTION change; SLOT SOURCE HAND-OFF change | a new container | [registration](docs/update-triggers.md#folded-slot-registration-or-resolution-change), [hand-off](docs/update-triggers.md#slot-source-hand-off-change) |
| `try_` slot LOOP change | a new family's `resolve_fn` | [rules](docs/update-triggers.md#try_-slot-loop-change) |
| Base-tag REFUSAL TEST or SOURCE-READ change | a new `bws_base_read_source()` call site | [rules](docs/update-triggers.md#base-tag-refusal-test-change) |
| Collapsing-capability change | a new consumer or template record | [rules](docs/update-triggers.md#collapsing-capability-change) |
| Term-archive CRITERION change | a call site moving on or off `bws_wp_is_term_archive()` | [rules](docs/update-triggers.md#term-archive-criterion-change) |
| Block-CONTEXT key change | ANY new read of a key off `$instance->context` in shipped PHP, including under another variable name in a listed file | [rules](docs/update-triggers.md#block-context-key-change) |
| Base-tag TITLE or DESCRIPTION change | a base tag registered in a new file | [rules](docs/update-triggers.md#base-tag-title-or-description-change) |
| New `*-test-matrix.md` rows for a tag family; Page-snapshot instrument or baseline change | a new matrix file or snapshot file | [snapshot](docs/update-triggers.md#page-snapshot-instrument-or-baseline-change) |
| Fold MIGRATION change | a new `flatAxes` or `tag_level` reader | [rules](docs/update-triggers.md#fold-migration-change) |
| Tag-entry LIFECYCLE or registration-form change | a `prefix_removed` key anywhere, or a tag newly registered under a name a `type:'tag'` entry claims | [rules](docs/update-triggers.md#tag-entry-lifecycle-or-registration-form-change) |
| Base-tag name-COLLISION boundary change | a raw GB tag registration in a new file | [rules](docs/update-triggers.md#base-tag-name-collision-boundary-change) |
| Harvest/replay verification change | `bin/harvest-tags.sh` or `fixtures/harvest/harvest-tags.php` (both in the ENV repo) | [rules](docs/update-triggers.md#harvestreplay-verification-change) |
| GB trust-model consumption change; GB output-BOUNDARY change | a call site added | [trust](docs/update-triggers.md#gb-trust-model-consumption-change), [output](docs/update-triggers.md#gb-output-boundary-change) |
| Core-block CLASSIFICATION change | a new site that asks `bws_core_block_kind()` | [rules](docs/update-triggers.md#core-block-classification-change) |
| AI-SYNTAX HINT change | a tag newly registering a hinted option, or a change to the contact or datetime `use` leaves | [rules](docs/update-triggers.md#ai-syntax-hint-change) |
