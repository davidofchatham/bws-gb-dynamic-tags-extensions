# Archive: FW-195, a date-only value anchored at midnight, with no time on a date-only range side (SHIPPED, unreleased)

> **DESIGN HISTORY — A RECORD, NOT A CURRENT-STATE SOURCE.** This file says what was decided and
> built when it was written, and is **not corrected** when policy or code later moves (`CLAUDE.md`
> §Spec lifecycle owns that rule). Cite it for PROVENANCE — what a decision was hardened against,
> what a build actually did — never as a statement of how the code works now. For current state:
> the PHPDoc at the enforcing sites (`bws_parse_combined_date_time()` for which side is date-only, `bws_datetime_side_shows_time()` for what a side shows, both in `includes/helpers/datetime-helpers.php`), and `tools/test/datetime-test-matrix.md` §D14.

**Provenance.** Lifted 2026-11-30 from the feature spec the work was built from, in [PR #173](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/173). Sanitized on lift: a local path to the private shared reference library is named by what it is. The throwaway measurement driver was deleted, not lifted; its outputs are in the matrix.

---


**Status 2026-11-30: SHIPPED, unreleased** ([PR #173](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/173), branch `fw-195-date-only-anchor`). Decided in a grilling session (user, 2026-11-30); D1–D9 below, D2 to D4 amended after review.

## Problem

`bws_parse_acf_date_value()` gives a date-only value a time of noon in all three of its attempts. The noon buffer guarded against timezone shifts that cannot happen: the parse and the display both run in site time. A parse result therefore claims a time the value never had, and anything that compares or prints it inherits that time.

The shared datetime rules in the private reference library (bws-reference FW-3, "Date-only is the whole day") say a date-only value covers `[first instant of the day, first instant of the next day)` in site time, and that the field type, never the value's shape, decides whether a value is date-only.

Read in the code 2026-11-30, not yet measured: a range mixing a date-only side with a timed side prints the date-only side's noon. `$include_time` is true when either side has a time, and `bws_build_range_format()` builds one format for both sides, so a date-only start beside a timed end on the same day reaches `bws_format_same_day_range()` as `12:00 PM – 9:00 AM`, and on different days the start shows `12:00 PM`.

## Decisions

| # | Decision |
|---|---|
| D1 | FW-195 covers the mixed-range display as well as the representation: it is the same root (the anchor printing), and the fix rides on the representation. |
| D2 | A date-only value is anchored at the day's first instant in all three parse attempts (`setTime( 0, 0, 0 )` in the first two; the direct parse re-anchors a zoned date-only input at its written day in site time). The per-side `has_time` flag on the `bws_parse_combined_date_time()` result is what keeps the anchor off the page and what consumers read. No new key. Where DST begins at midnight (e.g. `America/Santiago`) the anchor lands on 01:00, still the day's first instant, and invisible because the flag stops it printing. |
| D3 | Rule homes. WHICH side is date-only: `bws_parse_combined_date_time()`'s PHPDoc, where `has_time` is set. A DATE-ONLY SIDE NEVER PRINTS ITS TIME: one per-side predicate, `bws_datetime_side_shows_time()`, that the time path (`bws_format_time_display()`) and the range path both read; its PHPDoc owns the rule. Each display applies it in its own form: the time path drops a side with no time, and the range path passes one flag per side to `bws_format_date_range()`, whose formatters drop that side's time. (Amended 2026-11-30 after review: the decision first named a strip helper; the predicate is where the rule is decided, and the time path drops a side rather than strip a format.) The noon-justifying comments in `bws_parse_acf_date_value()` are cut, and the anchor states its reason once (the first instant of the whole day). Also repoint the two comments that name noon: the `$value_has_time_chars` comment in `bws_parse_combined_date_time()` and the verb comment in the range callback (`datetime-tags.php`, "not the parser's noon"). |
| D4 | A mixed range drops each date-only side's time, per side, with no new wording. Same day: `November 30, 2026, 9:00 AM` (what the existing `hide_midnight` "only end time" branch already prints for a start with no time). Different days: `November 28 – November 30, 2026 9:00 AM`. The reverse: `November 28 3:00 PM – November 30, 2026`. Range consolidation (same-month collapse, year omission) is otherwise unchanged, so a same-year range keeps the year on the end side only. (Amended 2026-11-30 after review: the reverse example first kept the start's year, which the consolidation rule drops.) |
| D5 | The value-shape fallback (`has_time` read off a `:` in the raw value when the ACF return format is unreachable, the FW-194 loop-row case) stays as a stopgap. It is recorded as this plugin's divergence in the shared rules file, and FW-194 closes it. |
| D6 | Testing: see Tasks 1, 3 and 4. |
| D7 | FW-27 and FW-35 get one clause each on their tracker rows; neither is built here. |
| D8 | Branch `fw-195-date-only-anchor`, then a PR. |
| D9 | A `### Fixed` CHANGELOG entry under `## [Unreleased]` only if Task 1 confirms the mixed-range bug. The noon-to-midnight move changes no output and gets no entry. |

## Tasks

1. [x] **Measure before changing code.** On the testbed, render the three mixed shapes (date-only start + timed end same day, different days, and the reverse) on the current build. Check first whether the `core-structures` fixture has a date-only and a timed field on the same day; if not, add the values (fixture-state trigger: blueprint, reseed, `verify.php`, snapshot re-capture in the same commit). Record the outputs here.
2. [x] **Anchor + flag.** `setTime( 0, 0, 0 )` in the three attempts of `bws_parse_acf_date_value()`; comment cuts and repoints per D3.
3. [x] **Per-side time strip.** The D3 helper, called from `bws_format_time_display()` and from the range path (`bws_build_range_format()` or the formatters it feeds) so each side's format drops time tokens when that side's `has_time` is false. Pure harness `datetime-format-test.php`: rewrite the noon cases; add the midnight anchor, the DST-at-midnight zone, the flag, and the D4 outputs.
4. [x] **Testbed rows.** `datetime-test-matrix.md` rows for the three D4 shapes, generated as visible blocks in `blocks.php`; reseed, curl, re-capture the page-snapshot baseline. Run `datetime-format-test.php`, `datetime-migration-test.php` and the matrix (Datetime-change trigger).
5. [x] **CHANGELOG** per D9.
6. [ ] **At merge:** lift this spec to `docs/design-history/`, write the PR body, close FW-195 in the tracker.

## Out of scope

- What `when` (FW-27) does with the whole day. This item hands it the anchor and the flag.
- An author forcing a datetime to mean its whole day (FW-35).
- Giving a query-loop repeater row a real source, which retires the D5 fallback (FW-194).

## Built

- Task 1: measured on the testbed 2026-11-30 with the change stashed; the bug is confirmed, and the before and after outputs are in `datetime-test-matrix.md` §D14. The fixture had no date-only value on a timed value's day, so blueprint v55 adds `event_day` (20300812).
- Tasks 2 and 3: `bws_parse_acf_date_value()` anchors at the first instant; the third attempt re-anchors a date-only input that names a zone in site time, which the noon block had been hiding (found in review). `bws_datetime_side_shows_time()` is the one per-side rule; the range path gets per-side flags on `bws_format_date_range()` and its two formatters. Harness: §P0, §U21/§U22, §R19 to §R24.
- Task 4: D14 rows visible on `/matrix-datetime/`; clean-seed capture moved only that page (the D10.6 label plus the D14 rows); `verify.php` passes; env versions unchanged.
- Task 5: CHANGELOG `### Fixed` entry.

Spec text vs code, found in review and resolved toward the code by the user 2026-11-30: D3 (predicate, not strip helper) and D4's reverse example (year consolidation) are amended above.
