# Archive: FW-204, repeater rows carry their own field definitions (SHIPPED, unreleased)

> **DESIGN HISTORY — A RECORD, NOT A CURRENT-STATE SOURCE.** This file says what was decided and built when it was written, and is **not corrected** when policy or code later moves (`CLAUDE.md` §Spec lifecycle owns that rule). Cite it for PROVENANCE, never as a statement of how the code works now. For current state: the PHPDoc at the enforcing sites (`bws_pipeline_row_fields()` in `includes/helpers/traversal-pipeline.php`, `bws_loop_row_fields()` in `includes/helpers/enclosing-loops.php`, `bws_acf_source_field_object()` in `includes/helpers/field-helpers.php`), and `tools/test/fold-test-matrix.md` §F23.

**Provenance.** The build spec for FW-204, lifted whole 2026-12-04 from `.scratch/fw-204-row-field-definitions/spec.md`; [PR #186](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/186) is its published form. Its `Status:` line reads as it did before the build. Its four ticket files were not committed.

---

Status: ready-for-agent
Branch: `fw-204-row-field-definitions`
Decided: grilling 2026-12-04 (Q1–Q10 below)

## Problem

A row of a repeater held inside another repeater records nothing about the entity above its parent row, so `bws_acf_source_field_object()` has no object to ask and answers null for its sub-fields. Two reads fall back because of it:

- a `refs` step from such a row cannot tell a Taxonomy or User field from a post reference and reads the ids as posts (#184's one remaining case);
- a datetime read cannot learn the sub-field's return format and parses format-agnostically.

Flexible-content rows have the same gap by a different route: the lookup matches the sub-field under the repeater's `sub_fields`, and a flexible-content field keeps its definitions under `layouts[].sub_fields`, so every flexible-content row answers null today.

## Decisions

| # | Decision |
|---|---|
| Q1 | Definitions are handed DOWN. The `rows` step looks up its field's definition once per parent source and copies the sub-field definitions onto every row it makes. A nested `rows` step reads its field's definition off the parent row; no lookup at any depth. |
| Q2 | A row carries one new key, `fields`: the sub-field definitions keyed by name (`array_column( $sub_fields, null, 'name' )`). When there is nothing to copy (no ACF, a plain-meta repeater, a field not found), the key is left off and the lookup answers null as today. |
| Q3 | The lookup runs every time a `rows` step runs, once per parent source, whether or not anything reads a definition. ACF caches field objects; per-parent is correct because location rules can differ per post. |
| Q4 | A query loop's repeater row gets the same `fields`. The definition is looked up once when `bws_enclosing_loop_enter()` records the loop, stored on the loop entry, and handed onto each row. The lookup then has ONE meta_row arm, reading off the row. |
| Q5 | Flexible-content rows are in scope: each row takes its own layout's definitions, picked by the row's `acf_fc_layout` (so two layouts reusing a sub-field name never collide). |
| Q6 | The four provenance keys (`parent_kind`, `parent_id`, `repeater`, `index`) are REMOVED from every meta_row, and `bws_acf_parent_object_id()` is deleted. Nothing reads them once Q4 lands. They were visible to `bws_dynamic_tags_source_visible` callbacks though never documented in `plugin-integration.md`; the CHANGELOG gets a Changed line naming that filter. |
| Q7 | Nested GB Pro repeater loops (a dot-path repeater name) stay OUT of scope and keep `bws_loop_row_provenance()`'s refusal. |
| Q8 | Measurement set: see §Verification. |
| Q9 | This spec, on a branch with a PR. |
| Q10 | Q7's case gets a tracker row, FW-207, written in the commit that closes FW-204 (see §Tasks). |

## Interfaces

**The lookup (`bws_acf_source_field_object()`, `field-helpers.php`).** Signature unchanged. The meta_row arm becomes a read of `$source['fields'][ $key ]` (an array, or null). Every other arm is unchanged. The PHPDoc's NULL boundary drops "a NESTED row" and "a query loop's row with no provenance" and gains "a row with no `fields`".

**The `rows` step (`bws_run_step()`'s `case 'rows'`, `traversal-pipeline.php`).** Asks `bws_acf_source_field_object( $source, $field )` for the FIELD's definition on the PARENT source. The same function serves every parent kind: an entity or site parent is today's lookup, a row parent is the `fields` read. Nesting falls out of that; the step carries no lookup code of its own. It hands the definition (or null) to the coercer in place of the parent and repeater name.

**The coercer (`bws_pipeline_rows_to_sources()`).** Takes `( $raw, ?array $definition = null )`. Each row is `{ kind:'meta_row', row }`, plus `fields` when the definition yields any for that row. The four provenance keys go.

**One shared rule, definition + row → `fields` map.** A repeater definition gives its `sub_fields`; a flexible-content definition gives the `sub_fields` of the layout whose `name` equals the row's `acf_fc_layout`; anything else gives none. Both the coercer and the query-loop path call it, so the flexible-content arm exists once. Pure, so the pure harnesses reach it.

**The query-loop path (`enclosing-loops.php`).** `bws_enclosing_loop_enter()` (impure) looks the repeater's definition up on the loop's parent (`{kind:post,id}` or `{kind:site}`) through `bws_acf_source_field_object()` and stores it on the entry. `bws_enclosing_loop_entry()` stays pure. The guard keeps its type-match and dot-path refusals; the `loopIndex` check and the `index`/`offset` arithmetic go with the `index` key. What the guard returns becomes the row's `fields` (or null). Its name, `bws_loop_row_provenance()`, no longer says what it returns: rename it `bws_loop_row_fields()` and repoint every citation.

## Invariants

- A row's `fields` describe the field that PRODUCED the row, never the source above it. A nested row's `fields` come from its parent row's `fields[<nested repeater>]`, never from a fresh lookup.
- No `fields` key means "no definition known", and the lookup answers null for it, exactly as today's no-provenance row does. A consumer never distinguishes an absent key from an empty map.
- `bws_read_resolved_source_return_format()`'s user exclusion (FW-205) is untouched: it tests the source kind `user`, and a row under a user parent is a `meta_row`, which answers today and still does.
- The `refs` placeholder from #184 stays: a nested row's Taxonomy or User field now answers `term`/`user` and resolves to NOTHING until FW-203.

## Tasks

1. Shared definition-to-`fields` rule + coercer change + `rows` step change.
2. Lookup's meta_row arm reads `fields`; delete `bws_acf_parent_object_id()`.
3. Query-loop path: definition on the entry, guard shrunk and renamed.
4. Repoint every reader and citation of the retired keys and names: `grep -rn "parent_kind\|parent_id\|bws_acf_parent_object_id\|bws_loop_row_provenance" --include=*.php --include=*.md --include=*.js .` outside `docs/design-history/` (design history is never corrected). Known sites: `traversal-pipeline.php` file-header typedef and the coercer PHPDoc, `content-tags.php` comment, `fold-test-matrix.md` §F23's "PROVENANCE IS NOT HERE" paragraph, `verify.php`'s nested-row provenance assertion (rewrite to assert `fields`), and the CLAUDE.md trigger rows that name them (Resolved-source SHAPE, L2 read-seam, Query-loop ITEM RECOGNITION). Not every `provenance` hit is ours: the word is used elsewhere for unrelated things.
5. Fixture + matrix rows + snapshots (§Verification).
6. CHANGELOG under `## [Unreleased]`: the nested-row `refs` case folds into #184's existing entry (net delta); a Fixed line for the datetime return format on nested and flexible-content repeater rows; a Changed line for the removed meta_row keys as seen by `bws_dynamic_tags_source_visible`.
7. Close FW-204 in `docs/future-work.md` and add **FW-207 — A nested GB Pro repeater loop's row finds no field definitions**: a query-loop row whose repeater is named by a dot path gets `fields` by walking the names through the definitions, skipping row indexes. Blocked by: measuring GB Pro's dot-path syntax and recording it in the private shared reference (premium-plugin facts never go in this repo). Interacts with: FW-204, FW-194. Detail home: `bws_loop_row_fields()` PHPDoc.

## Verification

- **Pure:** `traversal-pipeline-test.php` pins the new row shape (its expectations ARE the shape) including a nested row taking its parent row's `fields` and a flexible-content row taking its own layout's; `read-resolved-source-test.php` §R6 pins a nested and a flexible-content format read on hand-built rows; `enclosing-loops-test.php` and `loop-item-classify-test.php` for the guard; `fold-chain-compile-test.php`; then `tools/test/run-all.sh`.
- **Fixture (`/matrix-repeaters/`):** add to `duty_roster` › `shifts` a Date Picker `shift_date` with return format `d/m/Y` and a Taxonomy field `shift_team`; add one flexible-content field with a layout holding a date sub-field. Blueprint bump, reseed.
- **Matrix rows (new §F23 rows, each also a visible block per `docs/testbed.md`):** nested datetime read honoring `d/m/Y`; nested `refs` through `shift_team` = EMPTY (was: wrong posts); flexible-content datetime read; one query-loop repeater row's format still honored after the guard change.
- **Before/after:** the A/B render (`c3c1333`) against `main`, so every new row's change from the previous build is measured, not asserted.
- **Same commit as the fixture change:** re-capture the page-snapshot baseline.
- Trigger rows to run in full: Resolved-source SHAPE, L2 read-seam, Query-loop ITEM RECOGNITION, ANY fold change (`fold-test-matrix.md`), New/changed fixture state.

## Out of scope

- Nested GB Pro repeater loops (FW-207).
- `refs` landing on terms and users (FW-203).
- A user source's return format (FW-205).
- Clone fields and a group inside a repeater: not examined; the shared rule gives them no `fields` unless their definition is a repeater or flexible content.
