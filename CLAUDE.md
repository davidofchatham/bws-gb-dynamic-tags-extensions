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

**Writing a doc, PHPDoc, or comment that states a rule or describes an instrument? Read [`docs/doc-rules.md`](docs/doc-rules.md) first.** Name a rule's axis (what decides) only at the enforcing site; its consequence may be restated anywhere. A claim about what an instrument does is measured or pinned, never inferred.

| Content type | Owner | Notes |
|---|---|---|
| User-facing tag overview / quickstart | `README.md` | No technical schemas. Unreleased prose carries a marker ([format](docs/update-triggers.md#release-finalized)); the tag table's "Description" and "Picker name" columns are test-pinned ([rules](docs/update-triggers.md#base-tag-title-or-description-change)) |
| Current architecture (templates, sources, options, GB types, render order) | `docs/tag-reference.md` | Authoritative |
| Cross-cutting vocabulary (output-shape terms: single-result, list mode, etc.) | Owning schema doc (e.g. `docs/tag-reference.md` §Output shape) | Defined once beside the schema it describes; no standalone glossary. Model vocabulary is the next row |
| Cross-cutting LIVE invariants and design models, **and the model's own vocabulary** | `CONTEXT.md` | Principles that span many callbacks and bind now. Not schemas, state tables, or narrative |
| Editor-time tag configuration preview text | `docs/editor-tag-previews.md` | Authoritative; `tag-reference.md` keeps a one-line forward-ref |
| Plugin's response to GB constraints (default-strip strategy, etc.) | `docs/tag-reference.md` | Editor-JS control *mechanism* is `docs/editor-controls.md` |
| GB-imposed constraints | `docs/gb-constraints.md` | Pure GB facts; our responses go in `tag-reference.md` |
| What a CO-RESIDENT plugin's own code does where it meets ours | `docs/coresident/<plugin>.md` | One file per plugin, every claim dated and version-stamped. **A premium plugin's facts (GB Pro) live in the private shared reference library, never in this public repo; shipped code states only the consequence** |
| External-plugin integration API | `docs/plugin-integration.md` | Code-level guide |
| Custom editor-control architecture (`bws-*` controls, option-group wrapper, `use` read wrapper) | `docs/editor-controls.md` | Split against `tag-reference.md` is by option key (the doc's intro states it) |
| Historical N×M tag names + **completed** rename trackers | `docs/deprecated-tags-options.md` | Migration reference only; a rename in progress stays in `tag-reference.md` until completed |
| Post-content pipeline (helpers + history) | `docs/post-content-processing-reference.md` | Implementation + standalone-era history |
| Harvest/replay verification instrument | `tools/harvest-replay/README.md` | Read FIRST when touching any of the three scripts |
| Update-trigger RULES | `docs/update-triggers.md` | `tools/triggers/map.json` is the INDEX; a trigger is at full length in exactly one of the two |
| Test-harness catalog | `docs/testing.md` | |
| Operating the fixture testbed | `docs/testbed.md` | Env-generic operation (cache bust, purge) belongs to the env repo's `README.md` |
| Shipped versions | `CHANGELOG.md` | Append-only, [Keep a Changelog 1.1.0](https://keepachangelog.com/en/1.1.0/). Until release: entries under `## [Unreleased]`, code says `@since Unreleased`, a readme.txt upgrade notice sits under `= Unreleased =` |
| Non-bug future-work TRACKER | `docs/future-work.md` | **Bugs go to GitHub Issues, never here.** When unsure where work belongs, ASK |
| SPEC for one in-flight piece of work | `.scratch/<feature-slug>/spec.md` | Gitignored while in flight. See §Spec lifecycle |
| Spec-lifecycle RULES | `docs/spec-lifecycle.md` | |
| Cross-link RULES | `docs/cross-link-rules.md` | |
| Doc-writing RULES (axis, harness exemption, instrument claims) | `docs/doc-rules.md` | |
| Pending-plan / enhancement DETAIL | `.scratch/plans/*.md`, or `memory/` | Not GitHub issues. Every item also gets a `docs/future-work.md` row |
| Rationale of record for a SHIPPED or RETIRED decision | `docs/design-history/*.md` | Never corrected. Cite one with a provenance verb ("build record", "hardened against"), never "see X for how this works" |
| Claude session prefs / cross-session pointers | `memory/MEMORY.md` (external — Claude Code's per-project config dir, not in this repo) | Pointer index |
| Claude in-repo behavior + this policy | `CLAUDE.md` | Dev workflow and the triggers no file edit fires |
| Code standards | `CODING_STANDARDS.md` | Index of rule owners, plus the judgment checks no harness runs |
| Agent-skill config (issue tracker, triage labels, domain doc layout) | `docs/agents/*.md` | Consumed by Pocock engineering skills |

### Code standards

Before writing or reviewing code, read [`CODING_STANDARDS.md`](CODING_STANDARDS.md). It owns the code-comment rule and the review-time judgment checks, and points at every other rule.

**Its §Text style binds all prose, docs and GitHub bodies included, not only code.**
### This file's own budget

**CLAUDE.md carries RULES; the commit body carries the INSTANCE that produced them.** Test: would the sentence still be true if the instance never happened? An instance that IS a rule's boundary stays. Evidence too big for a commit body goes to `docs/design-history/`.

**There is no size limit, so never delete a rule just to save space. Moving a rule's detail into a linked doc is always allowed.** Never delete an ownership row whose doc still owns something, or a trigger row or map entry whose trigger still exists.

### Cross-link rules

Reference by link and section anchor, never copy. Moving a plan repoints every citation to it in the same edit. Shipped code cites IDs, not private `.scratch/` or `.claude/` paths. Full rules: [`docs/cross-link-rules.md`](docs/cross-link-rules.md).

## Spec lifecycle

**A spec is a local file, `.scratch/<feature-slug>/spec.md`.** Bugs are GitHub Issues. The root `SPEC.md` artifact is retired: do not create one. Full rules (merge disposition, post-ship migration, §SETTLED index, bug-filing criteria): [`docs/spec-lifecycle.md`](docs/spec-lifecycle.md).

## Agent skills

### Issue tracker

Hybrid: specs + build tickets are local markdown under `.scratch/<feature-slug>/` (gitignored, never committed — the PR body publishes); bugs and any record that must outlive the change are GitHub Issues for `davidofchatham/bws-gb-dynamic-tags-extensions` (`gh` CLI). Read `docs/agents/issue-tracker.md` before any `gh` call: it holds the read and list commands.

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
| User-visible feature ships | `README.md` overview update, marked `**[UNRELEASED]**` ([marker format](docs/update-triggers.md#release-finalized)) + CHANGELOG | — |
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
