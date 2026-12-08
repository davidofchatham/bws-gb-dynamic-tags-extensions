# Slot update: check that updating a tag changes no slot's resolution (FW-215, updater pass)

> **DESIGN HISTORY — A RECORD, NOT A CURRENT-STATE SOURCE.** This file says what was decided and built when it was written, and is **not corrected** when policy or code later moves (`CLAUDE.md` §Spec lifecycle and `docs/agents/issue-tracker.md` §When the work merges own that rule). Cite it for PROVENANCE, never as a statement of how the code works now. For current state: `docs/testing.md`, `tools/test/slot-update-test.php`, and `tools/test/lib-slot-compare.php`.

Status: merged 2026-12-08 as 5233831f, 2aae651d, and 0c759028 (committed to main, no PR)

Grilled 2026-12-08. Every decision below was put to the user and confirmed. Builds on the removal pass, whose spec is archived at `docs/design-history/slot-removal-harness.md` (the oracle, reference walk, and exclusion process are reused from it).

## Problem

The tag updater rewrites old flat-grammar slot tags into the folded grammar and retires a try_ tag's tag-level `limit`. Its tests check rewrite mechanics (`fold-migration-test.php` M1-M6) and 10 hand-picked `{{join}}` equivalences (`slot-fold-test.php` §P13.1); nothing generates tags and asks whether every slot still resolves the same. #205 names two known updater limits and found them by hand.

## Scope

- **The shared walk:** `tools/test/lib-slot-compare.php` (ticket 01). The caller defines `ABSPATH` first. `sr_show()` prints folded keys only, so the old flat tag needs its own line.
- **The whole slot update:** `bws_fold_migrate_slots( $options, bws_fold_migration_container( $name ) )` (`includes/helpers/slot-fold-migrate.php` ~L281), flat-to-folded plus `bws_fold_retire_tag_limit()` (try_ only, gated on `empty( $cfg['combining'] )`). Not the retirement in isolation: it runs over the walk the fold builds.
- **PHP only.** PHP/JS agreement of the updater is held by `fold-migration-test.php`'s twin over `fold-migration-corpus.json`.
- **Families:** `try_` and `{{join}}`. Not `{{table}}` (decided 2026-12-08, during ticket 01): it shipped folded, so no stored table tag carries flat slot keys (`bws_fold_migration_multislot_tags()`'s PHPDoc), and the pass would compare nothing real.
- **Out:** the base-tag half, `bws_fold_migrate_base_src()` (depth 0, `src:ref` / `srcTermIn` / tag `limit` on base tags). Whether base-tag render still dual-reads its old wire is unmeasured. A possible third pass, noted on the FW-215 row.

## Oracle

For every generated tag:

- **Before:** the old wire through the reference walk. Render dual-reads flat keys (`bws_fold_slot_struct()` falls back to `bws_fold_from_flat()`, era `flat`), so no conversion is needed. try_ adds its tag-level fallback, copied from `includes/helpers/try-slot-loop.php` ~L209: `bws_clamp_limit( $slot_read['limit'] ?? $options['limit'] ?? null, $limit_default )`. `sr_walk()` does not read a tag-level `limit` today; the copy is added for try_.
- **After:** `bws_fold_migrate_slots()`'s output through the same walk.
- **Compared, per slot:** source, read (`use` / `key` / `fixed`), and the `sr_shown()` count. A skip and its reason are part of the state. Slots are matched by position (updating does not reorder).

The walk copies each render site's seed, never paraphrases it, as the removal pass does.

## Generator

Exhaustive and deterministic. Old grammar only; only wire an author could have saved; no tags mixing folded and flat slots (the editor updates a whole tag on load, so a mixed tag exists only by hand edit).

- 1 to 3 slots; slot 1 unprefixed, later slots `{N}-`.
- Source: absent, `src:current`, `src:same` (slot 2 and later), `src:ref` + `ref:<field>`, `src:site`, `srcTermIn:<taxonomy>`, one retired token from `BWS_FOLD_RETIRED_SRC_TOKENS`.
- Read: absent, `use:<x>`, `key:<x>`.
- Slot limit: absent, `2`.
- try_ only: tag-level `limit` absent, `1`, `3`. What unprefixed `limit` means per family is read from `bws_fold_migrate_slots()` / `bws_fold_from_flat()`, not assumed.

Budget: measure case count and runtime first; aim for ~10 s. Over budget, cut the source alphabet first; each cut gets a `shortcut:` note.

## Exclusions

One named predicate per #205 updater limit, each printing its skip count:

1. try_: an absent slot 1, or a slot naming a retired source, is never written, so its limit can still move; a slot carrying a limit past a skipped slot can too (`bws_fold_retire_tag_limit()`'s `shortcut:` note).
2. A source fanning through two or more steps keeps the positional rule, so a tag-level limit can bound it differently after updating (#165).

Every other first-run diff is classified: reachable by an author, a GitHub issue (and an exclusion named for it until fixed); not reachable, a named exclusion recorded here; on a `parent` chain, checked against FW-114 first.

## F1 fixed cases

`tools/test/fold-test-matrix.md` §F1 states each row is two tags that must produce identical output. The pass reads §F1 at run time; for each row three walks must agree: the Legacy cell, the Folded cell, and `bws_fold_migrate_slots()`'s output for Legacy.

- A row whose Legacy cell is `—` (F1.8b, F1.8c) has no old form: skipped by rule.
- F1.9's prose cell is rewritten to a tag pair or moved to a note; no tolerance code for irregular cells (same rule as `matrix-runner`).
- F1.4 (converter drops `use(key)`) and F1.7 (converter writes the limit into the source, `src(terms,department,limit[2])`) run as ordinary rows; the run decides whether either is a defect.

## Failure output

As the removal pass: total failure count, then the first 10, each with the old tag, the updated tag, and each changed slot's before and after state. Non-zero exit.

## Built

Ticket 02: `tools/test/slot-update-test.php`. 164,605 tags, 150,964 updated, ~14 s. At the first bounds it was 606,375 tags and 50 s; the cuts are in the generator's `shortcut:` notes.

**§Generator changed (decided 2026-12-08, during ticket 02).** try_ is also generated with every slot already folded under a tag-level `limit` (fold matrix §F7b.2), never mixed with flat keys. On flat tags alone the tag-limit retirement writes only bounds that cannot show, so the planted defect passed.

**Planted defect:** `bws_fold_retire_tag_limit()` returning nothing fails 21,708 updated tags. Skipping only slots with a two-step source fails 8,736.

**Exclusions, all try_, with slot changes skipped on a passing run:**

| Exclusion | Skipped | Reachable | Record |
|---|---|---|---|
| A source fanning twice takes the tag-level limit on its steps | 13,821 | hand-edit | #205, #165 |
| A retired-source slot, never written, loses the tag-level limit | 8,435 | hand-edit | #205 |
| A `same` slot after a retired-source slot loses the tag-level limit | 1,505 | no: no `{N}-src` control offered a retired token | new; accepted limit |
| A `same` slot after a folded slot inherits the step limit the updater adds | 3,105 | hand-edit | new; accepted limit |

The two new ones are updater defects on shapes no control writes. `{{try_text B:src(refs,r2);key(a)|C:src(same);key(b)|limit:1}}`: C showed every item, and after updating shows 1, though the updater writes it `limit(0)`. Decided 2026-12-08: not fixed and not filed, since neither is a practical case.

#205's other two limits (an absent slot 1; a slot carrying a limit past a skipped slot) excused nothing, so neither has a predicate. No diff touched a `parent` chain (none is generated), so FW-114 did not apply.

Ticket 03: the §F1 pass is in the same harness (0c759028). 10 rows agree; F1.4 and F1.7 are equivalent, so no issue.

## Tasks

At merge:

- [x] `docs/testing.md` catalog row.
- [x] FW-215 row: progress; close if nothing remains but the base-tag question.
- [x] Unblock `matrix-runner/02`.
