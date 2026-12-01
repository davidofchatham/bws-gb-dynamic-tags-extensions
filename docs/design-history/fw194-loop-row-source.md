# Archive: FW-194, a query-loop repeater row becomes a source the per-source reader serves (SHIPPED, unreleased)

> **DESIGN HISTORY — A RECORD, NOT A CURRENT-STATE SOURCE.** This file says what was decided and built when it was written, and is **not corrected** when policy or code later moves (`CLAUDE.md` §Spec lifecycle owns that rule). Cite it for PROVENANCE, never as a statement of how the code works now. For current state: the PHPDoc at the enforcing sites (`bws_loop_row_provenance()` in `includes/helpers/enclosing-loops.php`, `bws_base_reads_rows()` and `bws_base_row_states_fallback()` in `includes/tags/base-shared.php`), and `tools/test/loop-test-matrix.md` §LR.

**Provenance.** Lifted 2026-12-01 from the feature spec the work was built from, in [PR #174](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/174). **An extract:** statements about how GB Pro works internally are removed or reduced to what our code depends on (those facts are held in the private shared reference library), as are private commit ids and pointers to working files that were not lifted.

---

**Status 2026-12-01: SHIPPED, unreleased** ([PR #174](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/174), branch `fw-194-loop-row-source`, merged as 538decc).

Blocked by: none (the testbed probe in Task order step 1 gates the code, inside this spec)

Decided in a grilling on 2026-12-01. Tracker row: FW-194 in `docs/future-work.md`. Continues FW-3 (design history `fw3-datetime-seam.md` D5, D7, D11) and narrows FW-195's D5.

## Problem Statement

An author places a base tag (a date, a text, an image, or a content tag) inside a GB Pro query loop over an ACF repeater, and the tag reads a sub-field of the row the loop is on. The value renders, but nothing about the sub-field's settings is known: our code never learns which repeater the row belongs to, which post or options page holds it, or which row it is. So:

- A date sub-field parses without its return format. A non-ISO format (`d/m/Y`, `F j, Y`) can parse wrong or not at all (issue #22's failure mode), and whether a date is date-only or has a time is guessed from a `:` in the raw value (FW-195's stopgap).
- Where the format is guessed today, the guess of the parent post is wrong whenever the loop targets a post other than the page's own, because the guess takes the page's `postId` from block context.
- The read takes a separate route from every other source. A loop row reaches each family's "treat it as a post" fallback with post id 0, and only `bws_read_field()`'s loop inference finds the row. Datetime carries a recorded exception for it (FW-3 D5), and five call sites depend on that inference.

## Solution

When GB Pro renders a repeater loop, we record which repeater, which parent object, and which offset the loop is reading, and a tag inside the loop turns its row into a full repeater-row source: the row's values plus where the row lives. That is the shape a chain row (`src:rows,<repeater>`) already has, so the existing per-source reader serves the value, and the existing format reader finds the sub-field's return format. A loop-row date then parses and displays in its field's return format, exactly as a chain-row date does, in every base family.

Where the location cannot be known (GB Pro's editor preview fallback, another plugin's looper, a dot-path repeater name, or a change in how the loop renders), the row is still served from its values, as today, and only the format falls back to the value-shape guess.

## User Stories

1. As a site author, I want a date sub-field read inside a GB Pro repeater loop to parse in its ACF return format, so that a `d/m/Y` date renders as the right day.
2. As a site author, I want a date-only repeater sub-field to render without a time, decided by its return format and not by the shape of the stored value, so that a midnight-anchored date never shows "12:00 am".
3. As a site author, I want a timed repeater sub-field to render its time, decided by its return format, so that the display follows the field's settings.
4. As a site author, I want a loop over a repeater on another post (the Query's "meta key id" set to that post) to read the sub-field's format from that post's field group, so that the loop's target and the format lookup agree.
5. As a site author, I want a loop over an options-page repeater to read the sub-field's format from the options page, so that site-wide repeaters render like post repeaters.
6. As a site author, I want a repeater loop with an offset to address the right row, so that the format lookup and the value describe the same row.
7. As a site author, I want a paged repeater loop to address the right row on every page, so that page 2 does not read page 1's rows.
8. As a site author, I want a repeater loop nested inside a GBQE term loop to read the page's own post's repeater exactly as GB Pro does, so that our tag agrees with GB Pro's own output.
9. As a site author, I want a repeater loop nested inside a post loop to behave the same way, so that nesting never changes which row a tag reads.
10. As a site author using GBQE 1.5.0-beta's nested-query pagination, I want a paged nested repeater to address the row GB Pro rendered, so that the scoped page key does not desynchronize the row index.
11. As a site author, I want text, content, and image tags inside a repeater loop to keep rendering exactly what they render today, so that this change moves no output except where a format was being guessed.
12. As a site author, I want an image sub-field in a repeater loop to resolve its return format (id, URL, or array) through the same reader as a chain row, so that loop rows and chain rows behave alike.
13. As a site author, I want a tag inside GB Pro's editor preview fallback (an empty loop item) to render as it does today, so that the editor does not regress.
14. As a site author, I want a row from a loop that is not one of GB Pro's repeater loops (another plugin's looper) to keep rendering its values, so that an unknown loop never blanks a tag.
15. As a site author, I want a dot-path repeater name (`outer.0.inner`) to keep rendering its values with the format guessed as today, so that an unsupported shape degrades and does not break.
16. As a site author with GBQE active, I want GBQE's term, user, and product loops to be unaffected, so that their items keep resolving as entities.
17. As a site author, I want a tag inside a GBQE term or user loop never to read a term or user id as an ACF post id, so that no wrong-entity value appears.
18. As a site author, I want a tag inside a repeater loop to read nothing from the surrounding page when it cannot read the row, so that a plausible wrong value never renders.
19. As a developer maintaining this plugin, I want every base family to read a loop row through the per-source reader, so that the row's read has one owner.
20. As a developer, I want `bws_read_field()`'s repeater-row branch gone, so that there is no second, inference-based route to a row.
21. As a developer, I want datetime's recorded value-read exception (FW-3 D5) gone, so that the datetime read is the reader alone.
22. As a developer, I want the loop guesses in `bws_resolve_acf_object_id()` gone, so that no field read takes its post from bare `postId` in block context.
23. As a developer, I want the value-shape date-only guess confined to a row with no recorded loop, so that FW-195's stopgap narrows to the cases that cannot be served.
24. As a developer, I want the recorded loop checked against the block's own `generateblocks/queryType` before use, so that a stale entry (a render that threw before our cleanup ran) or an outer loop's entry is never applied to the wrong row.
25. As a developer, I want the render-order dependency of our two filter callbacks stated where they are registered, so that a future change is diagnosable.
26. As a developer, I want the enclosing-loops record covered by a pure harness, so that nesting, cleanup, and the guard are pinned without WordPress.
27. As a developer, I want the GB Pro and GBQE facts this relies on measured on the testbed and recorded in the private shared reference library, so that the public repo states only the consequence.
28. As a developer, I want visible testbed rows for every probe case, so that a regression shows on the front end and in the page snapshots.
29. As a developer, I want the CLAUDE.md update trigger for query-loop item recognition to name the enclosing-loops record and its hook, so that the next change to it runs the right harnesses.
30. As a developer, I want an integrating plugin's chain rows and loop rows to carry one shape, so that a consumer reading `parent_kind`, `parent_id`, `repeater`, and `index` does not care how the row was reached.

## Implementation Decisions

### Facts first

- Before any code, a testbed probe measures what the code relies on, across a loop on the page's own post, a loop targeting another post, an options-page loop, a loop with an offset, a repeater loop inside a term loop and inside a post loop, and a paged nested repeater. It records the GB, GB Pro, GBQE, and ACF versions it ran against.
- Facts about GB Pro go in the shared reference's `generateblocks-pro.md`, and facts about GBQE in its `gb-query-enhancements.md`. This repo states only the consequence, in `docs/coresident/gb-query-enhancements.md`, `docs/gb-constraints.md` (when a fact is GB's own), and at the enforcing site.
- **Probe DONE 2026-12-01** (testbed GB 2.5.1, Pro 2.8.0, ACF 6.8.11, GBQE 1.5.0-beta.1). Every case confirmed the source read, and the results are in the shared reference. One finding is GB's own and went into `docs/gb-constraints.md`: a core `WP_Query` loop renders its items BEFORE the looper filter (core `class-looper.php:68-81`), so callbacks at 9 and 11 bracket nothing for that type.

### Enclosing loops (new module)

- A small helper module records the query loops currently rendering around this point. Interface: `bws_enclosing_loop_enter()` and `bws_enclosing_loop_leave()` (the two filter callbacks) and `bws_innermost_enclosing_loop()` (the reader). Storage is a per-request `static` list, innermost last, which behaves as a stack. "Frame" and "stack" are not used in names, since GBQE uses "frame" for its own pagination record.
- Registered on `generateblocks_looper_render_loop_items`: enter at priority 9, leave at priority 11. Both return the filter's value unchanged. The registration carries a comment stating that the loop items must render between the two, and that otherwise no usable entry exists and the no-entry fallback applies.
- An entry is recorded only for the two repeater types (`post_meta`, `option`) (re-decided 2026-12-01 after the probe, Q9′). A core `WP_Query` loop renders its items before the filter runs, so a bracket cannot enclose every loop type, and recording every loop would claim a guarantee the code cannot keep. The guard below is what keeps an outer repeater's entry off another loop's row; the PHPDoc names the core-loop gap and points at the guard. Leave pops only when it pushed (same type test at both priorities). For `post_meta` the entry holds the type, the repeater name (`meta_key`), the parent kind `post` and parent id (from `meta_key_id`: empty, `0`, null, or `current` means `get_the_ID()` at enter time, otherwise the absolute integer), and the query's `offset`. For `option` it holds the type, the repeater name, the parent kind `site` with parent id 0, and `offset`.
- An entry is usable only when all three hold: its type equals the block's own `generateblocks/queryType`, the type is `post_meta` or `option`, and the repeater name contains no `.`.

### Resolver (step 2d)

- `bws_resolve_base_source()`'s repeater-row case (the "loop item is a repeater row" branch) reads the innermost enclosing loop. With a usable entry it returns `{kind: 'meta_row', row, parent_kind, parent_id, repeater, index}`, where `row` is `loopItem` and `index` is `loopIndex - 1 + offset`. This is the shape `bws_pipeline_rows_to_sources()` already produces for a chain row. Without one it returns `{kind: 'meta_row', row}` as today.
- The value comes from `row` as the loop hands it over, never from a fresh read through the provenance. The provenance exists for the format lookup.
- The PHPDoc sentence "the ambient meta_row carries no provenance" on `bws_pipeline_rows_to_sources()` changes to state that the ambient row carries it when the enclosing loop is known.

### Reads move to the source

- Every base family reads an ambient loop row through the per-source reader (`bws_read_resolved_source()` and its value and format siblings), not through a post fall-through with id 0. Each family's routing branches on what the resolved source is, so an ambient `meta_row` base reaches the reader even though the wire kind is "current".
- The five sites that reach `bws_read_field()`'s loop inference today move to the source: datetime's value-read exception, `bws_read_field_preserving_arrays()` (through the seam's post arm), the image getter (`bws_get_meta_image_data()`, called with no post id inside a loop item), and the two direct reads in the content tags. Then `bws_read_field()`'s repeater-row branch is deleted, and `bws_loop_item_is_post_or_row()` narrows to "post" (its six callers' `$read_may_serve` gate follows; the function is renamed if "or row" no longer describes it). A site that cannot move keeps the branch, with a comment naming that site, and the rest go.
- Datetime's value-read closure becomes the reader alone (FW-3 D5 closes). The value-shape date-only guess remains only for a `meta_row` with no provenance, and its comment says so (FW-195 D5 narrows).
- `bws_resolve_acf_object_id()` loses its loop cases (`option` maps to `'option'`, `post_meta` maps to context `postId`). It keeps the explicit-id case and is inlined into its caller if that caller is its last one. After this, no field read takes its post from bare `postId` in block context; the query-loop setup-phase guard in `content-helpers.php` still reads it, for a comparison only.

### Output decisions taken while building (2026-12-01)

- Q15: a bare `{{text use:fixed}}` in a loop row prints its fixed text (the row arm's answer, as for a chain row); before, the post route printed nothing for want of an id.
- Q16 (a): a bare `{{content use:key}}` in a loop row keeps stating its fallback on a miss (the row arm adds it for wire `render_time` only), so no output moves. The pre-existing silence of an empty `src:rows` content read is filed as FW-196.
- By design, and the one snapshot diff: a loop-row date now DISPLAYS in its field's return format, as a chain row already does (F9c.8 moves from `March 4, 2029` to `2029-03-04`).
- Found in the read-route map: a chain that steps out of a loop row and finds nothing (`src:refs,lead_ref`, empty ref) used to answer with the row's own key through `bws_read_field()`'s deleted branch; it now reads nothing and the fallback fires.

### Docs

- CLAUDE.md's "Query-loop ITEM RECOGNITION change" trigger row names the enclosing-loops helpers and the looper-filter registration.
- `docs/tag-reference.md` states the consequence (a loop-row date reads its field's return format) wherever the loop-row read is described. CHANGELOG `## [Unreleased]` gets a Fixed entry. Code says `@since Unreleased`.
- Shared reference `semantics/datetime.md` (uncommitted row waiting on this work): its bws-gb-dynamic-tags-extensions row ("when a field's return format is unreachable (a query-loop repeater row)", Field type decides, value-shape stopgap) narrows at merge to a repeater row with no enclosing-loop entry (GB Pro's editor preview fallback, another plugin's looper, a dot-path repeater name), with a loop row that has one now deciding by the field's return format like any other source. Restamp it as read in the merged code.
- `docs/future-work.md`: FW-194 moves to the closed ledger. FW-195's interaction note narrows to "a row with no enclosing-loop entry".

## Testing Decisions

- A good test drives a public entry point with a constructed input and asserts the output: the source a resolver returns, the value and format a reader returns, or the rendered string. It never asserts which internal helper ran. The one exception is an assertion that fails by name if the deleted repeater-row branch returns to `bws_read_field()`; the five former callers are not enumerated.
- Seams (all existing except one):
  - **Enclosing loops (new):** enter and leave driven with constructed `$block` contexts. Asserts nesting (the innermost is last), that leave restores the outer entry, that a non-repeater type (including a null type, the first render pass) pushes nothing and its leave pops nothing, `meta_key_id` resolution (`current`, empty, an id), the option parent, and the type-mismatch guard.
  - **`bws_resolve_base_source()` with injected signals** (existing, in `traversal-pipeline-test.php`): step 2d with and without a usable entry, the index formula with offset 0 and greater than 0, and a dot-path repeater name giving no provenance.
  - **`bws_get_loop_item_context()` and the item recognition** (existing, `loop-item-classify-test.php`): the narrowed `bws_loop_item_is_post_or_row()` answer.
  - **`bws_read_resolved_source_return_format()`** (existing, `read-resolved-source-test.php` §R6): an ambient row with provenance answers its sub-field's format; one without answers none.
  - **Datetime** (existing, `datetime-format-test.php`): a loop-row date with a reachable format parses by it; without, the value-shape guess holds.
- Testbed: a new matrix page (`matrix-post-meta` is full), with one visible GB block row per probe case, except paging past page 1: a page renders page 1, so a paged row would show nothing about page 2, and the index arithmetic is pinned in `enclosing-loops-test.php` instead. Each row holds date sub-fields (date-only and timed) with a non-ISO return format and a label stating the expected output. Then reseed, curl the front end, and re-capture the page-snapshot baseline in the same commit. The matrix rows go in `loop-test-matrix.md`.
- Harnesses to run before commit: `traversal-pipeline-test.php`, `loop-item-classify-test.php`, `read-resolved-source-test.php`, `datetime-format-test.php`, `slot-fold-test.php`, `block-context-keys-test.php` (new reads of `generateblocks/queryType` and `generateblocks/loopIndex` off `$instance->context`), then `page-snapshots.php` against the testbed.

## Out of Scope

- Dot-path nested repeaters (`outer.0.inner` as the Query's meta key). They get the no-provenance fallback. If that proves to matter, it gets its own FW row.
- A real nested-repeater binding (an inner repeater loop reading the outer row's sub-repeater).
- Re-reading row values through the provenance. The value stays the loop's own row.
- GBQE's entity loops (term, user, product, post). Nothing changes for them; they are not recorded as enclosing loops (Q9′).
- Retiring the value-shape date-only guess entirely. It stays for rows with no enclosing-loop entry.

## Further Notes

- Branch and PR, not a direct commit: multi-file, touches every base family's routing, and moves rendered output by design.
- If the probe contradicts the source read, stop and re-grill the affected decision before coding.

## Built

On branch `fw-194-loop-row-source`, PR #174.

- `includes/helpers/enclosing-loops.php` (new): `bws_enclosing_loops()`, `bws_enclosing_loop_entry()`, `bws_enclosing_loop_enter()` / `_leave()` (registered in `hooks.php` at 9 and 11), `bws_innermost_enclosing_loop()`, `bws_loop_row_provenance()` (the guard). Required before `traversal-pipeline.php`.
- `bws_capture_ambient_signals()` adds `loop.row_provenance`; step 2d merges it. Context reads are spelled `$instance->context[...]` so `block-context-keys-test.php` sees them (vocabulary gained `loopIndex`, `queryData`).
- `bws_base_reads_rows()` (base-shared.php) is the row arms' axis; text, content, image and datetime branch on it. Content's row arm states the fallback for wire `render_time` only (Q16 a).
- Deleted: `bws_read_field()`'s row branch, datetime's D5 closure, `bws_resolve_acf_object_id()` (format reader's post arm returns null for id <= 0). Renamed `bws_loop_item_is_post_or_row()` to `bws_loop_item_is_post()` (posts only) across code, tests, matrices, CLAUDE.md, CONTEXT.md.
- Tests: new `enclosing-loops-test.php` (39); `traversal-pipeline-test.php` (+2), `loop-item-classify-test.php` C6.3/C8.5, `read-resolved-source-test.php` R6.7, `block-context-keys-test.php` vocabulary. Every pure PHP harness passes.
- Fixture v56: page `matrix-loop-rows` (builder `matrix_loop_rows`, own `team_members` rows), options repeater `org_holidays`; `loop-test-matrix.md` §LR (LR1 to LR5, every row PASS, "before" values measured against the pre-change code by stashing it); F9c.8 label and `fold-test-matrix.md` §F9c updated. Clean reseed (fw27-empty-base + seed-all), baseline re-captured: only matrix-post-meta (F9c.8) and the new page moved; `verify.php` passes; env versions and active plugin set unchanged, so `env-versions.php` needs no re-record.
- Docs: `gb-constraints.md` (WP_Query renders before the looper filter), `tag-reference.md` (UNRELEASED bullet under `rows`), `coresident/gb-query-enhancements.md` (`postId` read note), CHANGELOG Fixed x3, `future-work.md` (FW-194 to the ledger, FW-196 filed), CLAUDE.md trigger row.
- Shared reference: the measured GB Pro and GBQE facts, and the narrowed `semantics/datetime.md` row.

### After review (2026-12-01)

- The row arms had moved the editor preview: a bare tag missing in a loop row with a stated fallback showed the configuration label where it had shown the fallback. The text, content, image, and datetime row arms now state it (`bws_base_row_states_fallback()`), which replaces the content-only form of Q16 (a) above. 68 preview and front-end cells measured on the testbed matched `main`.
- GB Pro internals trimmed from shipped comments, stale comments corrected, and the unused `$instance` parameter of `bws_read_resolved_source_return_format()` removed.
- `datetime-format-test.php` §Q added (a row's parse with and without a reachable format). Fixture v57 added a timed sub-field row (LR1.9); the baseline was re-captured from a clean seed.
- Found and not fixed here, because it predates the branch: #175, a source chain that reaches nothing inside a post loop reads the loop post's own field.
