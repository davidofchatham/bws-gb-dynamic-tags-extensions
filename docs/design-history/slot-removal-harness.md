# Slot removal: check that removing a slot changes nothing else (FW-215)

> **DESIGN HISTORY — A RECORD, NOT A CURRENT-STATE SOURCE.** This file says what was decided and built when it was written, and is **not corrected** when policy or code later moves (`CLAUDE.md` §Spec lifecycle and `docs/agents/issue-tracker.md` §When the work merges own that rule). Cite it for PROVENANCE, never as a statement of how the code works now. For current state: `docs/testing.md`, `tools/test/slot-removal-test.php`, and `tools/test/lib-slot-compare.php`.

Status: merged 2026-12-07 as 76be04f1 (fast-forward, no PR)

## Problem

The slot-removal tests in `tools/test/slot-fold-repeater-test.js` each pin one hand-picked tag (about 42 cases) and compare the emitted wire. None asks the PHP what a slot resolves to, so a case nobody picked ships unnoticed. #205 found three removal defects one at a time, by review and by hand in the testbed (a carried limit, a `{{join}}` default, a step limit).

## Scope

- v1: slot removal in the editor (`removeSlotFrom()` in `assets/js/slot-fold-control.js`).
- Later, same comparison: the tag updater's retirement of a tag-level `limit` (`bws_fold_retire_tag_limit()` in `includes/helpers/slot-fold-migrate.php`). Not in this piece.

## Oracle

For every generated tag and every slot N in it: resolve the tag before and after removing N. Each surviving slot must keep its:

- source (the `src` chain wire `bws_fold_slot_chain_options()` returns),
- read (`use` / `key` / `fixed`),
- item bound: the effective count after `bws_clamp_limit()`, not the `{own, default, carry}` parts. Skipped for `{{table}}`: a column ignores slot limits by design.

A skip (null result plus its skip reason) is part of the compared state.

Surviving slots are matched by original identity: old slot K+1 is new slot K for K ≥ N. No page render.

## Reference walk

The shared walk every render path uses: `bws_fold_empty_carry()`, then `bws_fold_slot_chain_options()` per slot (the bound is resolved inside it). Each family seeds it as its render path does (checked 2026-12-07):

| Family | Carry seed | `$combining` | Render site |
|---|---|---|---|
| `try_` | `bws_fold_empty_carry( $cfg['default_use'] )` | `false` | `includes/helpers/try-slot-loop.php` `bws_try_run_attempts()` |
| `{{join}}` | `bws_fold_empty_carry( bws_use_stripped_default( 'text' ) )` | `true` | `includes/tags/base-tags.php` `bws_join_callback()` |
| `{{table}}` | as `{{join}}`, plus second argument `true` | `true` | `includes/tags/table-tags.php` `bws_table_columns()` |

The harness copies the seed, never paraphrases it; if a render site changes its seed, the harness must follow.

## Bridge

Same pattern as `slot-fold-twin-test.php` and `fold-migration-test.php`:

- `tools/test/slot-removal-test.php` generates the tags, resolves "before", writes the tag list to a tempfile, and runs `node tools/test/slot-removal-driver.js <file>` via `shell_exec`.
- The driver loads the shipped JS with `vm.runInThisContext` and `window`/`wp` stubs, in enqueue order, as `slot-fold-repeater-test.js` does, then calls `window.bwsSlotFoldRepeater.removeSlotFrom()` for each (tag, N) and prints the resulting states as JSON.
- PHP resolves "after" and compares. A missing node is a FAIL, as in the other twins.
- Named `*-test.php`, so `tools/test/run-all.sh` runs it.

## Generator

Exhaustive and deterministic over a bounded grammar. Chain era only; the flat (`{N}-src`) era is out for v1.

- 1 to 3 slots; remove each in turn.
- Root: `current`, `post`, `same`.
- Steps: 0, 1, or 2, each `refs`, `terms`, or `parent`.
- Step limit: absent, `1`, `0`.
- Slot limit: absent, `2`.
- Read: absent, `same`, `use(x)`, `key(x)`.
- Out: type tokens, freeform options, flags. None move source, read, or bound.

Budget: one node run, under about 10 s. Measure the case count and runtime first; if over budget, trim the step alphabet first.

## Exclusions

One named predicate per known #205 limit that applies to removal; each prints its skip count:

1. The successor takes a source with two or more list steps and the last states its own limit (can show more values than before).
2. The removed slot is one the editor cannot read (the successor's **Same as Previous Source** stays as written).

The other #205 limits are out of the generator's reach: unsaved field text is not state, and the two updater limits belong to the later updater pass.

## Known source of false diffs

`removeSlotFrom()` replays `slotLimit` over every slot `readSlot` can parse; the PHP walk skips a slot with a `$skip_reason` before feeding the carry (same gap as `bws_fold_retire_tag_limit()`'s `shortcut:` note). Not pre-excluded. On the first run, each diff it causes is classified:

- reachable by an author in the editor: a GitHub issue;
- not reachable: a third named exclusion, recorded here.

`parent` is where the PHP and JS fanning sets differ by design (FW-114). A diff on a `parent` chain is checked against FW-114 before it is called a removal bug.

## Failure output

Total failure count, then the first 10: the original tag, the removed slot, the tag after removal, and each changed slot with its before and after state. Non-zero exit.

## Tasks

- [x] Measure generator size and runtime at the bounds above.
- [x] Driver: vm-load, stubs, `removeSlotFrom()` over the batch, JSON out.
- [x] Test: generator, three family walks, compare, exclusions with counts, failure output.
- [x] First run: classify every diff (issue / exclusion / FW-114).
- [x] `docs/testing.md` catalog row for the new harness.
- [x] FW-215 row: progress, and the updater pass as remaining work.

## Built

`tools/test/slot-removal-test.php` + `tools/test/slot-removal-driver.js`. 56,745 tags (3 families × 18,915), 127,648 removals checked, ~11 s (JS ~1.5 s, PHP ~9.5 s). `run-all.sh`: 89 passed, 0 failed. A planted defect (successor chain not materialized) fails 11,929 removals.

Changed from the design above, each measured:

- **Generator cut hard.** The agreed bounds' product is ~10^9 tags. The alphabet is now 12 sources (root, 0–2 steps, step and slot limits folded in) × 3 reads (absent, `use(same)`, `key`), 35 per slot. Left out: step limit `0`, `use(x)` as a second explicit read, and `parent` after a step. A `shortcut:` note in the file names the limit.
- **try_ is one read shape.** Per-slot `use` only; key-only, chain-only, and per-slot-reads (`{{datetime}}`) try_ templates are not generated (`shortcut:` in the file).
- **The seeded read is a sentinel** (`seed-read`), not a copy of each render path's seed: the value is only compared with itself. Combining and `has_parent` are copied.
- **An unconfigured slot (skip reason `read`) counts as absent.** Both show nothing and the preview flags neither.
- **The second #205 exclusion (removed slot the editor cannot read) has no predicate:** the generator writes only readable wire.
- **No empty slots, no `same` in slot 1.** The editor never stores a gap and never writes `same` at position 1; generating them produced ~110k false diffs.
- **Only slots the tag holds are compared.** try_ resolves an implicit empty slot 1.
- **The JS join needs the step vocabulary.** Without `steps`/`settles`/`roots` in the conf, `chainJoin()` never trims; the test builds it from the same constants as `slot-fold-twin-driver.php`.
- **The count is what can show, not the clamped bound.** `sr_shown()`: null when the resolved chain does not fan (a bound over one entity is inert), else the bound capped by the resolved last step's own limit (ADR 0007). Comparing the raw clamp flagged ~500 removals that show the same items.

First-run classification. No diff traced to the FW-114 fanning-set difference. Every reachable one is a GitHub issue, and an exclusion named for it until fixed:

| Exclusion | Removals skipped | Record |
|---|---|---|
| successor fans twice, last step limited | 6,723 | #205 known limit |
| same past a skipped slot at the removal | 23,312 | #206 |
| try_ absent read at the removal | 10,572 | #207 (also: `slot-fold-repeater-test.js` "KEY-ONLY compaction materializes a carried key" pins the current output; its label and expectation disagree) |
| try_ same behind same | 360 | #208 |

Predicates narrowed after review: #206 needs a later slot that takes from the one before it; #207 needs the read to move or a bare `src(same)` successor; #208 needs the removed slot to state a limit. Each is dropped with its fix, and the run must then pass without it.
