# Archive: FW-203, a `refs` step reaches terms and users through Taxonomy and User fields (SHIPPED, unreleased)

> **DESIGN HISTORY — A RECORD, NOT A CURRENT-STATE SOURCE.** This file says what was decided and built when it was written, and is **not corrected** when policy or code later moves (`CLAUDE.md` §Spec lifecycle owns that rule). Cite it for PROVENANCE, never as a statement of how the code works now. For current state: the PHPDoc at the enforcing sites (`bws_pipeline_refs_target_kind()` and the `refs` arm of `bws_run_step()` in `includes/helpers/traversal-pipeline.php`, `BWS_FOLD_STEP_QUALIFIERS` in `includes/helpers/slot-fold.php`, `bws_fold_step_produces()` in `includes/helpers/slot-fold-compile.php`, `kindMismatch()` in `assets/js/slot-fold-control.js`), [`docs/tag-reference.md`](../tag-reference.md), [`docs/editor-controls.md`](../editor-controls.md#the-refs-steps-kind-qualifier-is-written-by-the-picker), and `tools/test/fold-test-matrix.md` §F28 and §F29.

**Provenance.** The build spec for FW-203, lifted whole 2026-12-22 from `.scratch/refs-term-user-kinds/spec.md`; [PR #218](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/218) is its published form. Its `Status:` line reads as it did before the build. It was built in seven tickets, terms first (grammar and kind resolution, terms rendering, the Reference/Relational Type group, the editor writing the qualifier, the editor warning with a fix), then users (rendering, the editor). The tickets were not committed. Where the build departed from the spec, the spec was amended in place before this lift: the field definition's type naming no kind (Select, Text, Number) trusts the stated kind (2026-12-21), `{{email}}` and `{{phone}}` read a user meta key over a users chain (2026-12-21), and the kind warning sits on the step's control, not in the tag configuration preview, which is FW-223 (2026-12-21). The older plan the grilling started from, which held the two shapes first considered, stayed private.

---

# FW-203: `refs` reaches terms and users through Taxonomy and User fields

Status: ready-for-agent

Settled in a grilling session on 2026-12-18. The older plan, `.scratch/plans/refs-term-user-kinds.md`, held two open shapes; this spec records the one chosen and why. The seams in §Testing Decisions were confirmed on 2026-12-18.

## Problem Statement

An author building a tag inside a repeater row, for example a Credits row with a Person Taxonomy field, wants the title of the term that field holds. The only way to hop from a row to a field's stored value is a `refs` step, and since #184 a `refs` step through a Taxonomy or User field resolves to nothing, by design: the stored ids are term or user ids, and reading them as post ids printed whatever post happened to share the number.

The editor makes this worse. On a `refs` step, the field picker lists every field in scope, so Person (Taxonomy) appears beside Role (Select) under the label "Posts in Reference/Relational Field". Nothing says Person is a dead end, and Role could never work. The author picks Person, sees an empty tag, and has no way to tell why.

## Solution

A `refs` step can land on terms or users as well as posts. The step states what it lands on in a kind qualifier written beside the step name, so the tag string stays readable and hand-editable: `refs(terms),person` lands on the terms the Person field holds, and `refs(users),reviewer` lands on users. A step with no qualifier lands on posts, as it always has, so no stored tag changes.

In the editor nothing extra is asked of the author. Picking a Taxonomy or User field writes the qualifier. Picking a Relationship or Post Object field writes none. The field picker opens on a new "Reference/Relational" Type group (Relationship, Post Object, Taxonomy, User), so Role no longer appears. The step's Limit label names what the step now produces.

Once a step lands on a term, every existing term read works on it: a `{{title}}` over the chain prints the term's name, `{{text}}` can read term meta, and `{{join}}` and `{{table}}` fan over the terms. Users are read by the four base tags that already have a user read.

## User Stories

1. As a site builder, I want to hop from a repeater row through its Taxonomy field to the term, so that I can print the term's title in each row.
2. As a site builder, I want to pick a Taxonomy field in the `refs` step's picker and have it work, so that I do not need to know which kind of thing the field holds.
3. As a site builder, I want to hop from a row through its User field to the user, so that I can print the person's display name.
4. As a site builder, I want the field picker on a `refs` step to open on reference fields only, so that I am not offered a Select or Text field that can never work.
5. As a site builder, I want to switch the picker to "All field types" when my reference is stored in an untyped field, so that nothing is hidden from me.
6. As a site builder, I want the picker's Type filter to offer a "Reference/Relational" group, so that I can return to the useful set after browsing everything.
7. As a site builder, I want the step's Limit label to say "Limit Terms Read" when the step lands on terms, so that the label matches what I am limiting.
8. As a site builder, I want the step's label not to claim "Posts" when it lands on terms, so that the control does not mislead me.
9. As a site builder, I want switching a step's field from a Taxonomy field to a Relationship field to remove the terms qualifier, so that the step does not keep a kind that no longer fits.
10. As a site builder, I want switching from a Relationship field to a Taxonomy field to add the qualifier, so that I never have to type it.
11. As a site builder, I want steps after a changed kind to stay as I stored them, so that changing one field does not silently delete the rest of my chain.
12. As a site builder, I want a step that no longer fits to say why in the editor, so that I can see the problem instead of an empty tag.
13. As a site builder, I want that warning to offer the fix where the editor knows the field's type, so that I can repair the tag in one click.
14. As a site builder, I want a `refs` step through a Taxonomy field that lacks the qualifier to render empty rather than print a wrong post, so that a mistake never shows another record's content.
15. As a site builder, I want the same step to render empty when the qualifier says terms but the field is a Relationship field, so that a wrong qualifier is also safe.
16. As a site builder, I want `{{title}}` over `refs(terms),person` to print the term's name, so that the common case needs nothing else.
17. As a site builder, I want `{{text}}` with a key over a term chain to read that term's meta field, so that I can print a term's custom field.
18. As a site builder, I want `{{join}}` over a terms chain to join the terms, so that a multi-term field prints as a list.
19. As a site builder, I want `{{table}}` over a terms chain to give one row per term, so that I can tabulate the terms in a field.
20. As a site builder, I want `{{image}}` over a users chain to read the user's own image field, so that I can show a person's photo.
21. As a site builder, I want `{{content}}` over a users chain to print the user's biographical info, so that I can show a bio.
22. As a site builder, I want `{{permalink}}` and the datetime tags to render empty over a users chain rather than guess, so that nothing wrong appears while those reads are undefined.
23. As a site builder, I want a Taxonomy field held on a post, a term, a user, an options page, or a repeater row to work the same way, so that where the field lives does not matter.
24. As a site builder, I want a top-level Taxonomy field with Save Terms off to work through `refs(terms)`, so that I am not forced to turn on term relationships just to read it.
25. As a site builder, I want both ID and Object return formats to work, so that the field's return setting does not decide whether my tag works.
26. As a site builder, I want existing `refs` tags to render exactly as before, so that nothing I built breaks.
27. As a hand-editor of tag strings, I want the kind visible in the string, so that I can tell from `refs(terms),person` what comes out without looking up the field.
28. As a hand-editor, I want `refs(posts),x` to be accepted as the default spelled out, so that an explicit tag is not an error.
29. As a hand-editor, I want an unknown qualifier value, or a qualifier on a step other than `refs`, to be refused with the existing unknown-step warning, so that a typo is never silently ignored.
30. As a hand-editor, I want the qualifier to work inside a slot, where brackets alternate by depth, so that `{{join}}` and `try_` slots can use it.
31. As a hand-editor, I want to state `refs(terms)` for plain meta that holds term ids and have it read, so that I am not blocked when no field definition exists.
32. As a hand-editor, I want a stated qualifier to be trusted when no definition exists or the definition's type names no kind, and refused when the definition names a different kind, so that a stale tag fails safe after a field is reconfigured.
33. As a site owner, I want a field that is later changed to another type to make the step render empty, so that reconfiguring a field never prints the wrong record.
34. As an owner of a site running an older version of the plugin, I want a tag string with the qualifier to fail visibly and safely, so that moving a tag between installs never misreads it.
35. As an integrator, I want the chain kind to stay knowable from the tag string alone, so that my own tooling can scope pickers without a render.
36. As a developer, I want the editor and the render to agree on a step's kind from the same string, so that the editor never offers steps the render refuses.
37. As a developer, I want the kind to be decided in one place, so that a new step kind never needs a second list.
38. As a developer, I want the PHP and JavaScript parsers to agree on the qualifier, so that a tag round-trips through the editor unchanged.
39. As a maintainer, I want terms shipped and committed before users, so that each commit is reviewable and the first already solves the reported case.
40. As a maintainer, I want the acceptance criteria stated as measurements against the previous build, so that "done" is checked rather than argued.
41. As a screen reader user, I want the qualifier's visible label and the new warning to be announced, so that the new states are not sighted-only.

## Implementation Decisions

**Shape chosen: the kind is a qualifier on `refs`.** The three shapes considered, and why this one:

- The field's type decides the kind, with no wire change. Rejected. The base tags choose their read path from the chain's kind at parse time, before any step runs. A `refs` step inside a row would only have a kind after earlier steps ran, because the field definition lives on the row source. The editor, which reads only the tag string, would then disagree with the render. A stored step would also change meaning silently if its field were reconfigured, and the string would stop saying what comes out.
- Extend `terms` to read a Taxonomy field. Rejected. Its argument would mean a taxonomy on a post and a field elsewhere, with a collision when a field key equals a taxonomy slug, and it gives users nothing.
- A new step type, or renaming `refs` to a destination noun. Rejected. A new slug is wire vocabulary the author did not want, and a bare `posts` or `users` slug reads like the planned structural steps (children, siblings) and the planned post-to-author hop. The recorded design for the step family named `refs` and `terms` as relationship categories and anticipated `terms` widening, which this does not touch.

**Wire grammar.**

- The qualifier is written in the value brackets attached to the step name: `refs(terms),field` at depth 0, re-leveled by depth inside a slot like every other bracketed value.
- Accepted values: `terms`, `users`, and `posts`. `posts` is read and never written, because it is the default.
- Any other value, or a qualifier on a slug other than `refs`, is unknown vocabulary, refused through the existing unknown-step path and its inert warning.
- The step's data carries the qualifier as its own field beside `limit`, in both the PHP and JavaScript parsers and in emit. The two stay twins, held together by the existing twin test.
- An install that predates this change reads `refs(terms)` as an unknown step and renders empty with an "Unknown source" warning. This is the reason for choosing brackets on the name over a named token beside `limit`, which an old install would silently ignore.

**Kind resolution stays pure and parse-time.**

- The kind a step produces is a function of its slug and its qualifier. `refs` with no qualifier or `(posts)` produces post, `(terms)` produces term, `(users)` produces user.
- Every consumer of the step-to-kind map takes the qualifier into account: the chain's resolved kind, the carry-over trim when a slot inherits a source, the leading run of post-producing steps used by callbacks that need a post, the vocabulary handed to the editor, and the editor's own kind readers.
- Which input kinds a step accepts does not change. `refs` already accepts post, term, user, row, and site, so a term or user that came from a `refs` step can be followed by exactly the steps the existing map admits. `terms` still accepts a post only, so a `terms` step after `refs(terms)` is refused at render, and in the editor stays as stored.
- The Limit label follows the qualifier and names what the step produces.

**Engine.**

- The `refs` step uses the stated kind to choose its coercer. A field definition, when one is available for the step's source, is used only to confirm. Three outcomes: definition agrees, read; no definition (plain meta, no custom-fields plugin, a row whose definition cannot be found) or a definition whose type names no kind (Select, Text, Number; SETTLED 2026-12-21), trust the stated kind and read; definition names a different kind, return nothing.
- The qualifier-less default remains post, so a Taxonomy or User field with no qualifier still returns nothing, as since #184. There is no render-time fallback to the definition's kind: the render must read the kind from the same string the editor does.
- The term coercer takes term ids and `WP_Term` objects. The user coercer takes user ids, `WP_User` objects, and ACF's user array shape. Both return a list in stored order and apply the step's limit like every other step.
- Whether a Taxonomy field follows ACF's formatted value or its stored ids, and how Load Terms and Save Terms affect that for a top-level field, is measured on the testbed at build time and recorded. The expected design is to use whatever the existing field reader returns and accept both shapes.
- A chain that lands on terms is read by the families that already serve a term kind. A chain that lands on users is served by title, content, text, and image only, where a user read exists. The other base families treat the user kind as unserved and render empty. `{{permalink}}` and the datetime families gain no user read here. `{{email}}` and `{{phone}}` are named exceptions (decided 2026-12-21): they read through the shared field read, which has no user refusal, so over a users chain they read a user meta key (`key:user_email` prints the address), the same data GenerateBlocks' own user meta tag exposes to the same authors. `{{table}}` renders empty over a users chain, measured.

**Editor.**

- The Source dropdown keeps one `refs` row, with a kind-neutral label. The proposed wording is "Items in Reference/Relational Field"; it is new user-facing prose and is surfaced for review before it ships.
- The field picker writes the qualifier from the picked field's discovered type: a Taxonomy field sets `(terms)`, a User field sets `(users)`, a Relationship or Post Object field removes any qualifier, and a free-text key that discovery does not know leaves the qualifier as it was.
- Steps after a changed kind stay as stored. The render refuses what no longer fits, and the inert warning says so, per the control's existing rule that stored wire shows as stored and only what the author adds is filtered.
- If a derived label for the selected row cannot be shown without hitting the dropdown's "value missing from its options" defect, the fallback is an explicit "Lands on" picker on the step. The only trigger for the fallback is that defect.
- A stated kind that disagrees with, or is missing for, a field whose type the editor can see gets a warning with a one-click fix, shown under the `refs` step's field picker (`kindMismatch()` in `slot-fold-control.js`), not in the tag configuration preview. SETTLED 2026-12-21 (ticket 05): the server-built preview is made from the tag's wire alone and has no entity to ask a field's type of, while the step's control holds the discovery envelope. The measurement: the envelope carries every field's type at the top level, and inside a row once a `rows` step names the repeater. Where the type is not seen (an unknown key, an untyped entry, entries that disagree), no warning is shown and the render's refusal still applies. A preview that could flag it too is FW-223.
- The preview text for a terms or users hop is new user-facing prose and is surfaced for review.

**Field picker group (the part of FW-202 that folds in).**

- Field discovery gains a second Type group, "Reference/Relational", with Relationship, Post Object, Taxonomy, and User as members. Page Link, Image, File, and Gallery are not claimed.
- It is the default Type on the `refs` step's picker and on the Relationship Field Key option, through the preset the control already supports, and it works inside the existing grouped-select form that Date and time uses.
- The rest of FW-202 stays under FW-202: selectable parent rows shown as breadcrumbs, bold parent rows, and the rework of the Date and time group's presentation.

**Build order.** Two commits under FW-203, built and committed one at a time: terms first (qualifier grammar, kind map, engine, term coercer, editor, picker group, preview), users second (user coercer, the user kind served by four families, labels, rows). The qualifier grammar and the kind map change once.

**No migration.** No stored tag uses the qualifier, and no stored tag changes meaning.

**Wording governed elsewhere.** "User" means the reached record, never "author" or the logged-in viewer, per the README's resolution of FW-101. Any new label or help text follows the project's text style.

## Testing Decisions

A good test asserts external behavior: the string in, the rendered output or the editor's observable state out. It does not assert which function ran or how the kind map is stored.

**Seams, confirmed.** One primary seam, plus two that already exist and are the right place for the invariants they own.

1. **Rendered output of a tag string over seeded fixtures, through the testbed's render-tag entrypoint.** This is the highest seam: wire in, text out. It carries every acceptance item below, because the behavior spans parsing, kind resolution, the engine, the coercers, and the base families.
2. **The existing pure harness for chain compile and kind resolution, and the PHP/JS twin test.** The parse-time, pure kind is the invariant this design rests on, and the two parsers must agree. These already exist and need new cases for the qualifier, not a new seam.
3. **The existing editor harnesses for the field picker and the step control.** They cover the qualifier-writing rules, the Type preset, and the Limit label. They already run without WordPress.

Field discovery's group list is covered by its existing harness.

**Acceptance, each measured on the testbed against the build before this change, per the project's rule that a criterion names a behavior to measure.**

1. In the refs fixture page's matrix, the four Taxonomy and User fields (ID and Object formats) printed nothing after #184. After: Taxonomy fields print their terms' titles, User fields print display names, and the Relationship control still reads its post.
2. `rows,credits` then `refs(terms),person` off a repeater row prints each term title.
3. A Taxonomy field with no qualifier renders empty.
4. `(terms)` on a Relationship field renders empty.
5. `(terms)` on plain meta holding term ids reads them. `(posts)` on a Taxonomy field renders empty.
6. A stored `refs,x` post step renders identically, and the editor serializes it unchanged.
7. Terms and users each have visible rows in the fixture, per the visible-rows rule, with labels that state the expected output.
8. A tag string with the qualifier, loaded by the previous build's parser, renders empty with the unknown-step warning (a one-time check, not a permanent test).

**Prior art.** The fold matrix and its harness hold the chain cases; the traversal-pipeline harness holds per-step engine cases; the field-discovery and field-combo harnesses hold group and picker behavior; the page-snapshot instrument holds running page baselines. New matrix rows follow the saturation and page-split guidance in `docs/testbed.md`.

## Out of Scope

- Renaming `refs`, adding `posts` or `users` step slugs, or changing `terms` to read a field.
- Claiming Page Link, Image, File, or Gallery fields for `refs`.
- A user read for `{{permalink}}` and the datetime tags (FW-47, FW-9).
- The post-to-author hop `src:author` (FW-48).
- FW-202's selectable parent rows, bold parents, and macOS and Safari checks.
- Auto-adding the qualifier to a stored tag when the editor opens it.
- Settling a step's kind at render from the field definition.
- A multi-select Type filter.
- Any change to the `terms` step's input kinds or argument meaning.

## Further Notes

- **Doc and tracker follow-ups.** The FW-203 and FW-202 rows in `docs/future-work.md`, the older plan, and the FW-202 plan all state the pre-decision position (an open shape, a blocked name, "no step reads Taxonomy or User fields"). They are updated alongside this spec. At ship, the owners to update are `docs/tag-reference.md`, `docs/editor-controls.md`, `docs/editor-tag-previews.md`, `docs/update-triggers.md` where a trigger's symbols change, the README, and the CHANGELOG. Run `node tools/triggers/match.js` over the files in play at build.
- **Unverified at spec time, all build-time checks.** How `extra` and bracketed step tokens round-trip through the slot re-leveler. Whether the `refs` picker's option definition has a place for the Type preset. ACF's returned shapes for Taxonomy and User sub-fields in a row, and Load Terms behavior. Whether the Source dropdown can show a derived label. Whether the preview can see a field's type inside a row.
- **Existing code to read first.** The #184 decision point that maps a field's type to a kind is where the engine change lands. The bracketed-token parsing and the re-leveling rule in the chain grammar owns the qualifier. The wire vocabulary that feeds the editor's kind maps owns the label and kind data.
- **Recorded rationale.** The design record for the chain encoding already anticipated `terms` widening and named the step family as relationship categories. It never considered a destination-named `posts` slug, so this spec rejects that option on its own grounds above.
