# Matrix checks: hold matrix rows to the converter and to the fixture pages (FW-216)

> **DESIGN HISTORY — A RECORD, NOT A CURRENT-STATE SOURCE.** This file says what was decided and built when it was written, and is **not corrected** when policy or code later moves (`CLAUDE.md` §Spec lifecycle and `docs/agents/issue-tracker.md` §When the work merges own that rule). Cite it for PROVENANCE, never as a statement of how the code works now. For current state: `docs/testing.md`, `docs/testbed.md`, `tools/test/matrix-coverage-test.php`, and `tools/test/migrate-string-test.php`.

Status: merged 2026-12-08 as ea3a5c27, 0c2535de, 4cbe4696, bcdc9d77, and 3c18fb24 (committed to main, no PR)

Grilled 2026-12-08. Every decision below was put to the user and confirmed.

## Problem

Matrix expectations in `tools/test/*-test-matrix.md` are checked by hand, so a row goes stale with nothing failing. Two kinds of staleness a machine can catch without reading prose:

- A Migrated cell in the fold matrix that no longer equals what the tag updater writes.
- A matrix row with no visible fixture block, so no page snapshot ever renders it, and nothing says where else it is checked.

## Scope

Two pure harnesses, both run by `tools/test/run-all.sh`:

1. **Fold half:** the fold matrix's Legacy/Migrated tables against `TagConverter::migrate_string()`.
2. **Coverage check:** every matrix row has a visible fixture block or a stated exemption, and every block has a row.

Out:

- **No row runner.** A runner that renders rows and compares them to the Expected cell stays rejected, per D24 (`docs/design-history/query-extension-interop.md:177`, and the `tools/test/page-snapshots.php` header). Measured 2026-12-08: prose Expected cells outnumber exact literals in every matrix (fold: 271 of 351 rows prose, 20 exact). Rows with blocks are held by page snapshots; exempt rows are run by hand where their reason says.
- **§F1 Legacy/Folded pairs.** §F1 defines each row as two tags that must produce identical output ([fold-test-matrix.md §F1](../../tools/test/fold-test-matrix.md)); the Folded cell is a hand-written equivalent, not converter output (6 of 12 differ from it as text, e.g. the converter's explicit `src(same)`). Equal output is checked by FW-215's resolution comparison, which takes the F1 pairs as fixed cases. That belongs to `docs/design-history/slot-update-harness.md`.
- **F1.4 and F1.7** (the converter drops `use(key)`; it writes the limit into the source as `src(terms,department,limit[2])` where the cell has `limit(2)`): fixed cases in the same FW-215 pass, which decides whether either is a defect.

## Order

FW-215's updater pass first (merged 2026-12-08), then the fold half: an updater fix changes converter output and would otherwise force a recapture. The coverage check depends on neither.

## Fold half

- A new section in `tools/test/migrate-string-test.php`, reusing its bootstrap (`__`, `get_option`, `apply_filters` stubbed). Measured 2026-12-08: correct `try_` results need the real registrations loaded (`bws_register_base_tags()` and the other registrars, with a stub `GenerateBlocks_Register_Dynamic_Tag`); stub-only templates gave wrong output.
- Reads the fold matrix at run time. A table qualifies when its header has a `Legacy` column and a `Migrated` column (today §F7a and §F7b, 15 rows).
- Each row: `migrate_string( Legacy )` must equal the Migrated cell exactly. `\|` inside backticks is an escaped pipe.
- A Migrated cell must hold exactly one backticked tag, or the harness fails on it. No tolerance code for irregular cells.
- Measured baseline 2026-12-08: 14 of 15 match; F7b.5's Migrated cell is prose.

## Coverage check

### Inputs

- Row ids: the first cell of every data row in every `tools/test/*-test-matrix.md`.
- Block ids: the leading id of each label passed to `bws_fixture_gb_row()` / `bws_fixture_gb_empty_row()` (and the label-building helpers) in `tools/fixtures/core-structures/blocks.php`, read as source text. The D10 labels are built from `$time_cases` as `id . chr(97+i)` (blocks.php ~L2842); the harness must read them as built, not skip them.

### Rules

- **One id per cell.** An id cell holds exactly one id. A range (`LR2.1–2.2`, `CB7.17 to CB7.23`) or prose (`J14 shows …`) fails.
- **Ids unique across all matrices.** A duplicate fails, in another file or the same one.
- **A row is covered** when a block id (a block id that is itself a row id covers only that row; added 2026-12-08 after review):
  1. equals the row id; or
  2. is the row id plus one trailing letter (block `D10.1a` covers row `D10.1`); or
  3. or the row id is it plus `.N` (block `C-C2` covers rows `C-C2.1` to `C-C2.6`). The condition above keeps a section label that is a row from covering its sub-rows.
- **Exemption, per row:** the phrase `no visible block: <where it is checked>` anywhere in the row. The reason names where the row is run, from a list the docs keep and the harness does not enforce: `editor (Claude in Chrome)`, `render-tag`, `admin screen`. An empty reason fails.
- **Exemption, per file:** the same phrase on one line near the top (`no visible block: editor-only matrix`) exempts every row. Applies to `field-selector-test-matrix.md` and `fw52-order-test-matrix.md`.
- **Orphan blocks fail:** a block id that covers no row.
- **Ratchet:** a PHP array in the harness lists the gaps tolerated at landing (uncovered rows, orphan blocks). A gap missing from the array fails; an array entry that is no longer a gap also fails, so the list only shrinks.

### Measured baseline (2026-12-08, heuristic scan)

- 1,451 id rows (1,382 distinct). About 1,017 have a block, 434 have none; 101 of those are `field-selector`, 5 `fw52-order`. About 21 of the 434 already state why, in 11 different phrasings (`admin-only`, `RENDER-TAG ONLY`, `stated exception`, `no fixture`, …).
- 49 ids repeat across matrices (R0.1–R0.5, R1.1 and others across call, phone, src-site, email); R1.4, R1.9, R4.2, R4.6, R4.7 repeat inside src-site; C-DT1 and QL1.6 inside context.
- 12 id cells hold ranges or prose.
- 121 block ids match no row: 69 are a row id plus a letter (covered by rule 2), 52 are orphans (LK.0–LK.36, D6.5.1–4, N6, LR5.1, LR5.3, C-T1, C-C1, C-C2.7, C-X1/X2, …).

### Landing changes (same change as the harness)

- Rename the duplicate ids, with their blocks and every citation (`docs/update-triggers.md`, harness comments, other matrices).
- Rewrite the 12 irregular id cells (a range becomes one row per id; prose moves to the next cell).
- Rewrite the existing exemption phrasings to `no visible block: <where>`.
- Add the file-level line to the two editor-only matrices.
- **`docs/update-triggers.md` trim:** a section names a row only if that row is exempt, or a snapshot diff alone would not tell the reader whether the new output is right. Sections keep naming their matrix section.
- `docs/testbed.md` (§ the visible-row mandate, ~L135-149) states the exemption phrase and the list of places, replacing the prose convention.

## Tasks

See `issues/`. Plus, at landing of the coverage check:

- [x] A new `docs/future-work.md` row that owns emptying the ratchet; its progress line counts the gaps down.
- [x] `docs/testing.md` catalog rows for both harnesses.
- [x] FW-216 row: progress, and close at merge.
