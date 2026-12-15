# Archive: FW-207, a dot-path repeater loop's row finds its field definitions (SHIPPED, unreleased)

> **DESIGN HISTORY — A RECORD, NOT A CURRENT-STATE SOURCE.** This file says what was decided and built when it was written, and is **not corrected** when policy or code later moves (`CLAUDE.md` §Spec lifecycle owns that rule). Cite it for PROVENANCE, never as a statement of how the code works now. For current state: the PHPDoc at the enforcing sites (`bws_pipeline_walk_definition()` in `includes/helpers/traversal-pipeline.php`, `bws_enclosing_loop_enter()` and `bws_loop_row_fields()` in `includes/helpers/enclosing-loops.php`), and `tools/test/loop-test-matrix.md` §LR7 to §LR9.

**Provenance.** The decisions of a grilling held 2026-12-15, built the same day straight on `main` with no spec file. The measurements of GB Pro's dot-path reading are in the private shared reference (`plugins/generateblocks.md`); this file states only what the plugin does with them.

## Problem

A query loop whose repeater is named by a dot path (`duty_roster.1.shifts`) recorded no field definitions for its rows. A `refs` step from such a row read a Taxonomy sub-field's term id as a post id, and a datetime read could not learn the return format. FW-204 left the case out because GB Pro's dot-path syntax had not been measured.

## What the measurement changed

The tracker row assumed a path names its field by walking names and skipping row indexes. The measurement (in the private shared reference) showed that several shapes the path appears to name make the loop read a different field, so a blind walk would have attached the inner repeater's definitions to the outer rows. The walk therefore answers only for the shapes it can prove, and `loop-test-matrix.md` §LR9 shows two of the others rendered.

## Decisions

| # | Decision |
|---|---|
| Q1 | Supported shapes: a repeater inside a repeater row at an index of 1 or more, a repeater inside a group, and the same on an `option` loop. |
| Q2 | The walk is strict. It answers only for a path it can prove names the field GB Pro loops, and everything else answers null, so the row is served from its values alone as before. It does not read the data to check an index is in range. |
| Q3 | The walk is a pure function beside `bws_pipeline_row_fields()`. `bws_enclosing_loop_enter()` looks up the first segment on the loop's parent and walks the rest; `bws_loop_row_fields()` drops its dot refusal. |
| Q4 | Straight to `main`, no spec file. |
| Q5 | An index of 0 is refused, not mirrored. A mirror would attach wrong definitions the day GenerateBlocks fixes it. |
| Q6 | A Flexible Content field in a path stays out: the layout of row N is not in the path. No new tracker row. |
| Q7 | Fixture: one Group field `duty_cover` holding the repeater `cover_shifts` on `matrix-repeaters` (blueprint v67), and rows `loop-test-matrix.md` §LR7 to §LR9 on `/matrix-loop-rows/`, which is where the other query-loop rows live, rather than in `fold-test-matrix.md` §F23. |
| Q8 | The measurement is recorded in the private shared reference only, and not reported upstream. |

## Out of scope

- Flexible Content and clone fields in a path.
- Binding an inner loop to the current outer row, which GB Pro does not offer.
- Checking that an index is in range (LR9.2 states the consequence).
