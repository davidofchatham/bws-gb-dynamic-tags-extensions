# Archive: `{{join}}` gets a tag source, FW-120 (SHIPPED, unreleased)

> **DESIGN HISTORY: A RECORD, NOT A CURRENT-STATE SOURCE.** This file says what was decided when it was written, and is **not corrected** when policy or code later moves (`CLAUDE.md` §Spec lifecycle owns that rule). Cite it for PROVENANCE, never as a statement of how the code works now. For current state: [`docs/tag-reference.md`](../tag-reference.md), [`CONTEXT.md`](../../CONTEXT.md), the PHPDoc in `includes/helpers/slot-fold.php`, and `tools/test/join-rewrite-test.php`.

**Provenance.** The build spec, lifted whole 2026-12-30 from `.scratch/join-tag-source/spec.md`; [PR #222](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/222), merged 2026-12-30, is its published form and records where the build narrowed it (the stray bare `src` rule). Its `Status:` line reads as it did before the build. The build tickets were not committed.

---

# Spec: `{{join}}` gets a tag source (FW-120)

Status: ready-for-agent

Decisions and their grounds are in [`join-rebuild.md`](join-rebuild.md) (ids J1 to J16 and M1 to M5 below are its). Vocabulary is `CONTEXT.md`'s and `docs/tag-reference.md`'s.

## Problem Statement

A `{{join}}` tag assembles several fields into one line, and those fields usually belong to one thing. There is no place to say what that thing is: every slot states its own source, and a later slot can only point back at the slot before it ("same"). That has two costs. An author repeats or chains sources, and reordering or removing a slot silently changes what "same" points at. And a `{{join}}` cannot print one composed line for each of several related entities, which `{{table}}` can already do with a row for each.

## Solution

`{{join}}` adopts `{{table}}`'s source model. The tag states a source once; slots read fields off it by default. When that source finds several entities, the tag prints one composed line for each, separated by a "Result Separator". "Same as previous" is replaced by copying the previous slot's source at the moment the author picks it. Existing tags print exactly what they print now, the Migration Tool rewrites them into the new form, and the old reading is removed in a later major version.

## User Stories

1. As an author, I want to set a source once on a `{{join}}` tag, so that every slot reads from it without repeating it.
2. As an author, I want a new slot to inherit the tag source by default, so that the common case needs no source choice.
3. As an author, I want a `{{join}}` over a relationship with several posts to print one composed line per post, so that I can list related entities with several fields each.
4. As an author, I want to set the text between those lines ("Result Separator") separately from the text between values inside a line ("Value Separator"), so that each level reads correctly.
5. As an author, I want a source step's own limit to bound how many lines print, so that I do not need a second limit control.
6. As an author, I want a slot to be able to read the current entity explicitly while the tag has a source, so that one line can mix both.
7. As an author, I want a slot with its own source to keep it when the tag source changes, so that only inheriting slots move.
8. As an author, I want "Tag Source" offered in a slot's source menu even before the tag has a source, with help saying it reads the current context then, so that the menu does not change shape under me.
9. As an author, I want "Copy Previous Slot's Source" (worded with the tag's own slot noun) on every slot after the first when the previous slot states a source, so that I can reuse a source without retyping it.
10. As an author, I want a copied source to stay put when I reorder or remove slots, so that a slot never changes meaning by moving.
11. As an author, I want emptying a slot's source to leave it empty, so that nothing is written back that I did not choose.
12. As an author, I want a new slot to start empty, so that nothing is configured for me.
13. As an author, I want my fallback to print once for the whole tag, only when every line is empty, so that a list is not padded with repeated fallbacks.
14. As an author, I want fixed text and slots with their own source to still print when the tag source finds nothing, so that the line is not lost because one relationship is unset.
15. As an author, I want an inheriting slot to print nothing when the tag source finds nothing, so that the current page's value is never shown as if it were the related entity's.
16. As an author, I want a `{{join}}` inside a query loop or repeater loop to keep reading the loop item, so that loop layouts keep working.
17. As an author, I want the editor preview to show the tag source's real data, so that I can check the tag without publishing.
18. As a site owner, I want every existing `{{join}}` tag to print what it printed before the update, so that updating is safe.
19. As a site owner, I want the Migration Tool to rewrite old `{{join}}` tags in post content and block widgets, so that I do not edit them by hand.
20. As a site owner, I want a hand-written "same" with nothing before it to keep printing nothing after migration and in the editor, so that a hidden slot does not appear.
21. As an author with a hand-typed tag that has a bare source word from the old form (a relationship step or "same"), I want it still read as slot 1's, so that old hand-written tags do not change.
22. As an author who types tags by hand, I want the new form to stay readable and editable, so that I can write it without the editor.
23. As a developer integrating sources, I want a registered or callback source to work as the tag source as it does elsewhere, so that my source needs no extra work.

## Implementation Decisions

**Model**

- The tag level gains a source (`src`) and a separator between results (`sep`). No tag-level limit (J13). The existing `valueSep` is unchanged, never enters a slot, and its label becomes "Value Separator"; `sep`'s label is "Result Separator" (J13). Per-slot lists keep the default comma and space.
- A tag source that resolves to several entities puts the tag in outer list mode: resolve the tag source, run all slots bound to one entity, assemble, repeat, and join the composed results with `sep` (J1 to J3).
- The default slot root becomes `inherit` ("Tag Source"). The default root is stripped at every slot when it is the whole chain; `current` alone is always written; a root that leads a longer path is always written (J8).
- `current` keeps its meaning: the ambient entity, never the tag source (J6). With no tag source, `inherit` reads what an empty chain reads today (J10).
- `try_` tags get no tag source and keep `same` and the carry (J4).

**Telling a tag source from a legacy flat slot 1 source (J12)**

- A bare `src` is the tag source unless its value is one only the flat form used: `ref`, `same`, or a retired source token. Those stay slot 1's.
- Everything that consumes a bare `src` as slot 1 today must apply this value test: the render-time mapper and its JS twin, the converter's match, and the editor control's writes and removal deletes. A static list of tag-level axes cannot express it.
- The tag-level chain control consumes no flat axis, so it takes that list as a parameter.
- A tag source that fans is written in chain form (a `refs` step), which the editor does.

**Reading (J14 to J16)**

- Slots that inherit a tag source read through the `{{text}}` read, started from the resolved tag source, so per-slot limits, sanitizing, and analog reads behave as they do with no tag source. They do not share `{{table}}`'s cell reader (J14). Slots in a tag with no tag source keep today's path.
- An inheriting slot does not take the editor-injected `id`; the tag source resolution does. This narrows `CONTEXT.md` I11 ("thread the `id` into every post-based sub-read"), whose text must say so. Slots that do not inherit still take it.
- A tag source that resolves to nothing still runs the slots once. Inheriting slots then print nothing and never fall back to the ambient entity (`CONTEXT.md` I15). Refusal stays per slot.
- `fallback` prints once per tag, when every composed result is empty. It stays plain, with no link.
- The slot seam returns the skip reason and the limit default on the slot rather than through out-parameters (absorbed from FW-109). The rules do not change.

**Editor (J9, J11, M3)**

- `{{join}}` uses `{{table}}`'s copy-on-select: not on slot 1, hidden when the previous chain is empty, a new slot starts empty, emptying a chain writes nothing back, and picking a step writes it under "Starting from Tag Source". The copy label takes its noun from the container, for `{{join}}` and `{{table}}` both.
- A stranded `same` in `{{join}}` is cleared. `{{table}}`'s expansion of it to an empty chain must not be reused unchanged, because in `{{join}}` that would start printing the current entity.
- The places that decide this behavior by naming the table container must decide it by what the container does.
- The preview walkers follow the same rules as render.

**Migration (M1 to M5)**

- A bridge parse keeps unconverted wire reading as before, with the join carry unfed so a stranded `same` still skips.
- A converter entry rewrites post content and block widgets, writing every carried value into the slot that uses it: the chain, a borrowed relationship field, a repeated read, and a result limit. Skipped slots and an empty slot A change what a later slot carries. A `same` with nothing before it drops that slot's wire. The entry first strips legacy siblings beside folded values, so a stored stray bare `src` cannot become a tag source.
- The rewrite changes no tag's output.
- The bridge parse is deleted at 2.0.0 (a later piece of work). The join carry machinery goes with it; `try_` keeps it.

## Testing Decisions

A good test here compares what a tag resolves or prints, never how it got there. The three seams are all existing ones, confirmed 2026-12-29.

- **Rewrite check (pure, runs on commit).** Generate many old `{{join}}` tags, convert each with the shipped converter entry, and compare what every slot resolves to before and after: resolves or not, source, read, and how many items it can show. Include stranded `same`, skipped slots, an empty slot A, carried limits, and flat-wire `src` values on both sides of the J12 test. Prior art: the slot-removal and slot-update tests, and the migration tests.
- **Testbed (rendered output, run by hand).** New join matrix rows with visible blocks, and page snapshots: a fanning tag source, an empty tag source, the single fallback, `current` beside `inherit`, both kinds of loop, and unchanged output with no tag source. Prior art: the join and table matrices.
- **Editor control (node, runs on commit).** Drive the shipped slot control: copy-on-select, label noun, a new slot starting empty, clearing a stranded `same`, and leaving a legacy slot 1 `src` alone. Prior art: the repeater, picker seam, and removal drivers.

Reading from a tag source is proven only on the testbed, by decision: no stub-based reader harness.

Run `node tools/triggers/match.js` over the files being changed and follow each entry that applies.

## Out of Scope

- Per-slot typography (FW-225).
- Deleting the bridge parse, the carry machinery, and the 2.0.0 upgrade notice.
- A tag source on `try_` tags.
- A tag-level limit.
- Linking the tag-level fallback.
- Scanning stores the converter does not reach (postmeta, options, theme and plugin files).

## Further Notes

- **No new `{{join}}` GeneratePress AI syntax hint in this work** (decided 2026-12-29; FW-226). Still reread every existing `{{join}}` hint: `inherit` becomes the default and `same` goes away, so an example that leans on a later slot reading the one before is stale.
- Docs that move with this: `tag-reference.md`, `deprecated-tags-options.md`, README (marked unreleased), and CHANGELOG under Unreleased.
