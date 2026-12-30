# Archive: the `{{join}}` rebuild decisions, J1 to J16 and M1 to M5 (BUILT, unreleased)

> **DESIGN HISTORY: A RECORD, NOT A CURRENT-STATE SOURCE.** This file says what was decided when it was written, and is **not corrected** when policy or code later moves (`CLAUDE.md` §Spec lifecycle owns that rule). Cite it for PROVENANCE, never as a statement of how the code works now. For current state: [`docs/tag-reference.md`](../tag-reference.md), [`CONTEXT.md`](../../CONTEXT.md), the PHPDoc in `includes/helpers/slot-fold.php`, and `tools/test/join-rewrite-test.php`.

**Provenance.** The design plan, committed whole 2026-12-30 when FW-120 was built ([PR #222](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/222), merged 2026-12-30); [`join-tag-source.md`](join-tag-source.md) is the build spec made from it. "Nothing here is implemented" was true when written. What was still open moved out: the bridge parse removal at 2.0.0 (M4, M5) to FW-228, the AI hint to FW-226, typography to FW-225.

---

# Plan: `{{join}}` onto `{{table}}`'s source model (FW-120)

**Status: DESIGNED, unblocked.** First grilled 2026-09-04 and deferred behind `{{table}}`, then re-grilled 2026-10-17 to 2026-10-19: `{{join}}` adopts table's source model outright, reversing J5 and J6's `same` half. Re-checked against code 2026-10-29 and 2026-12-29, and the last open decisions were taken 2026-12-29. Per-slot typography was split out the same day to `join-typography.md` (a private live plan) (FW-225). FW-53 shipped in 1.22.0, so `src(inherit)`, the root-grammar reservation and the text-key grammar this reuses are on main.

**Read this as decisions taken, not as a statement of how anything works.** Nothing here is implemented.

---

## The problem

`{{join}}` has no tag-level source. Every slot states its own, and a slot can carry the previous resolving sibling's chain (`src(same)`), the accumulator model carried over from `try_`, where it fits because a `try_` slot is a fallback ATTEMPT. In `{{join}}` the slots are FIELDS of one thing, so the natural model is a source stated once with slots reading fields off it. `{{table}}` is built on that model; this item brings `{{join}}` onto it, and migrates shipped wire so the old parse can be deleted rather than kept forever.

## The vocabulary this rests on

| | `same` | `inherit` |
|---|---|---|
| Refers to | the previous **resolving sibling** slot | the **tag-level** source |
| Carries | the whole **CHAIN**, hops and all (#104) | the parent's **RESOLVED source** |
| Positional | yes; a backreference, breaks on reorder | no; every slot points at the same thing |

After this item, `same` exists only in `try_` and in unconverted `{{join}}` wire on its way out.

## Decisions

| # | Decision | Grounds |
|---|---|---|
| J1 | **A fanning tag-level source puts `{{join}}` in outer list mode** — one composite per resolved entity. | A fanning source is a list and the tag should render the list. |
| J2 | **The outer separator is a tag-level `sep`.** `valueSep` is unchanged and never enters a slot; per-slot lists keep text's default `', '` (ADR 0003). | `sep` is the fanning separator plugin-wide, and `{{join}}` registers no tag-level `sep`, so the name is free. |
| J3 | **Per-iteration binding.** Resolve the tag-level source → N entities → run all slots with `inherit` bound to ONE entity → assemble → join composites with `sep`. | The reading under which `{{join}}`'s tag source and `{{table}}`'s rows are the same mechanism. |
| J4 | **`try_` does NOT get a tag-level source**, and keeps `same` and the carry. | Its slots are attempts and may cross fields and sources. The shared seam is container-sensitive on the source axis. |
| ~~J5~~ | ~~`defaultRoot` stays `current`.~~ **REVERSED 2026-10-19 by J8.** | The feared silent reinterpretation only occurs when an author ADDS a tag source (J10), and then it does what they meant. |
| J6 | **`current` keeps its meaning**: the ambient page entity, never the tag source; it becomes the explicit escape, as in table. ~~`same` keeps its meaning~~ — **that half REVERSED 2026-10-19 by J9.** | User, 2026-09-04 / 2026-10-19. |
| J7 | **Resolved-source dispatch is this feature's MECHANISM, not a separable improvement.** | See the pricing below. |
| J8 | **Adopt table's source model whole** (user, 2026-10-19): `defaultRoot` is `inherit` ("Tag Source"); the default root is stripped at EVERY ordinal (`inherit` never written root-only, `current` root-only written `src(current)`); path roots always written (`src(inherit;refs,x)`). | Taking only part leaves `{{join}}` a third model; the strip is unambiguous only with the flip. Closes the 2026-09-18 strip question as "strip at every ordinal". |
| J9 | **Copy-on-select replaces `src(same)`**, as table #50/#53/#55/#56/#64: "Copy Previous <noun>'s Source" (the noun derived from the container: join's own slot noun, table's "Column"; table's currently hardcoded label at `slot-fold-control.js` moves to the same derivation, user 2026-10-29) (not on slot 1, hidden when the previous chain is empty), a new slot starts EMPTY, emptying a chain no longer writes `same` back, picking a step writes `inherit;<step>` under "Starting from Tag Source". | Reorder-safe, and the carry machinery can retire for `{{join}}`. |
| J10 | **No rewrite of shipped empty chains.** An empty chain reads the tag source; with none set that is the current entity, identical to today. Adding a tag source repoints empty slots, by intent. | No permanent parse rule for this case. |
| J11 | **"Tag Source" stays in the root menu with no tag source set**, help text saying it reads the current context then. Same as table; any change goes to both. | Hiding it would make the default root come and go with the tag-level option. |
| J12 | **The tag-level key is `src`** (user: it is the plugin-wide name). **Disambiguation by TOKEN, decided 2026-10-29 (replaces the "any flat slot key" predicate):** bare `src` is the TAG SOURCE unless its value is a flat-only token — `ref`, `same` or one of `BWS_FOLD_RETIRED_SRC_TOKENS` — in which case it is flat slot 1's, exactly as today. In the flat era a non-fanning root (`current`, `site`, a registry or callback root) therefore reads as tag source + slot 1 inheriting it, with no rewrite of `src`; `src:ref` stays slot 1's because it is a fanning STEP (limit default 1), and promoting it would trigger J1's outer list mode and change output. A tag-level source that fans is written in chain wire (`src(refs,foo)`), which the editor control does. Consequences to build: the mapper, the converter's `match_any_options`, the JS twin, `foldFromFlat`/`bws_fold_from_flat`, and the control's `write()`/slot-removal deletes must not consume a `src` that is not a flat-only token (value-conditional, so `tag_level` — a static list — cannot express it); join's tag-level chain control takes `flatAxes: []` through a new parameter on `bws_build_src_chain_option()` (hardcoded `['ref','srcTermIn']` today); the M4 migration entry first strips legacy siblings beside folded values, so a stored stray bare `src` cannot become a tag source. A harness replays a flat-wire corpus before and after. | The 2026-09 premise ("the editor mount-migrates flat to folded, so a tag source can never coexist with flat keys") was wrong: the mapper, converter and control all consume bare `src` as flat slot 1 on key presence alone, and mount migration is automatic but unordered against the first commit. Slot era is per slot, so slot 1 still reports flat with only `srcTermIn`/`use`/`key`/`limit` left. A bare `{{join src:x}}` with no read already renders nothing (null read in a combining container). |
| J13 | **The tag level gets `src` and `sep` only, no overall limit** (2026-12-29). Labels: the new `sep` is "Result Separator", as on `{{text}}`; the existing `valueSep` "Separator" is relabeled "Value Separator". Saved tags do not change. | A limit can already be written on a source step. |
| J14 | **Slots that inherit a tag source read through the text read, started from the resolved tag source**; slots in a tag with no tag source keep today's path. Inheriting slots take no `$explicit_id`, and refusal stays per slot. (2026-12-29, replaces the same day's "read through a path shared with `{{table}}`, promoting `bws_table_read_analog`", decided while building ticket 02.) | The `{{table}}` cell reader applies no flat per-slot limit and returns field values unsanitized, escaping them when it assembles the table; join prints sanitized markup. Flat tags such as `src:site` are now tag source tags, so reading them that way would change their output. |
| J15 | **A tag source that finds nothing still runs the slots once, unbound**, so fixed text and slots with their own source print (2026-12-29). | |
| J16 | **`fallback` prints once per tag**, when every composite is empty (2026-12-29). | |

## Migration: the read-time parse is a bridge, then deleted

The goal (user, 2026-10-19) is that no complicated parse is permanent, even if retirement spans releases.

- **M1 — Bridge parse keeps join's carry UNFED** (unlike table's, pre-fed with the row at `table-tags.php:217`). Unconverted wire still holds `src(same)`; a `same` with nothing before it skips today and must keep skipping until rewritten, or e.g. `{{join B:src(same);use(title)|format:%A %B}}` with slot A missing starts rendering a title. The switch changes only what an EMPTY chain means.
- **M2 — The rewrite writes every carried axis into the slot that uses it, and must not change what any tag prints**: `src(same)` → a copy of the earlier chain; an arg-less `src(refs)` → its carried ref written in; a carried ref surviving a source override → written where it is consumed; `use(same)` → the copied read; a carried result limit → written where it applies. Skipped slots and an empty slot A change what a later slot carries (#215). December's slot-removal work hit these same cases, so model the before-and-after test on `tools/test/slot-removal-test.php`.
- **M3 — A `same` with nothing before it DROPS the slot's wire.** The callback already `continue`s past a missing slot, so `$values[$n]` stays unset and `%B` / the separator behave exactly as for today's skipped slot. Carry is config-only (fed before any value is read), so the expansion is static. **In the editor** a hand-written `same` with nothing before it is CLEARED, matching the converter (2026-12-29). `{{table}}`'s control expands it to an empty chain instead, which in `{{join}}` would start printing the current entity, so `{{join}}` must not take that expansion as is.
- **M4 — Retirement order:** (1) the switch, the bridge parse, and a converter migration entry over post content and block widgets; (2) delete the parse at **2.0.0**, no date set (2026-12-29: there is no way to count old tags across installs, so the gate is a major version, not a count); (3) the upgrade notice for 2.0.0 says to run the converter first and names the stores it cannot reach (postmeta, options, theme and plugin files). Deletion does not wait on FW-128. After deletion an unconverted `same` slot must print nothing rather than a wrong value; test that for the other carried forms too.
- **M5 — After retirement the seam's carry machinery is DELETED for `{{join}}`**, kept only for `try_`.

## The pricing that collapsed the standalone read-path item

- **Retiring the `$slot_opts['limit']` write-back (#104) — NO.** It reports the wire ERA; an era fact travels regardless of dispatch.
- **Retiring the `$explicit_id` threading (CONTEXT.md I11) — NO, not on its own.** It collapses only once a single tag-level resolution exists.
- **Reuse of a repeated `src(same)` traversal — YES, and it is a cache.** Moot after M5.

**Relationship to FW-106.** FW-106 dropped its parse-once record on 2026-11-23 (it is now a shared helper for the base families' read steps), so reuse of the BINDING does not converge with it. Whether this rebuild carries and reuses the resolved source is decided here.

## Environment facts — OBSERVED 2026-10-17 on `feat/table-tag`, re-read against main 2026-10-29; line numbers below are the 10-17 ones and have drifted (up to about 45 lines in `table-tags.php` and `base-tags.php`), so find each by function name (the converter line below is out of date: it now reaches block widgets too)

- Table, tag `src` absent: rows resolve from tag options and an empty chain is the current context, one row (`table-tags.php:559-567`); an empty or `inherit` column root reads the row (`:262`, `:336`).
- Join, folded: an empty chain at ANY slot emits `src:''`, the current entity (`slot-fold.php:1634-1699`); the JS "RESET" comment means back to current, not inherit.
- Join, flat: slot 1 reads bare `src`/`ref`/`srcTermIn`/`use`/`key`/`limit` (`slot-fold.php:900-911`); absent `N-src` at slot ≥2 materializes `src(same)` (`:947-950`).
- Carry is config-only: fed before any value is read (`slot-fold.php:1679-1685`). Skip reasons: null struct, null read in combining, `same` unfed, arg-less `refs` with nothing carried, arg-less fanning step.
- Join's carry starts unfed (`base-tags.php:778`); table's starts fed (`table-tags.php:217`).
- `bws_fold_slot_chain_options()` branches only on `$combining`; table's parent behavior comes from the fed seed alone. `try_` shares the seam (`try-slot-loop.php:106`, `:119`).
- `{{join}}` registers no tag-level `src` (`base-tags.php:717-747`); its `tag_level` is empty (`slot-fold.php:307`), table's is `BWS_FOLD_FLAT_AXES` (`table-tags.php:130`).
- `TagConverter::scan()` reads `wp_posts.post_content` only (`class-tag-converter.php:75`, `85-88`).

## Build notes (2026-12-29)

- **Order:** this ships before typography (FW-225).
- **Editor control:** copy-on-select already exists for `{{table}}`. `hangsOffParent()` and `carriesOver()` in `slot-fold-control.js` are hardcoded to table, and so are the `base-shared.php` gates for the `inherit` row, `stepGroup`, and `headerOption`. See the M3 caveat before switching `{{join}}` on.
- **Previews:** the join and try walkers in `preview-helpers.php` both seed the carry.
- **Loops (J10):** since 2026-12-01 a repeater row is its own source and an empty chain in a post loop no longer reads the loop post's fields. Add test rows for `{{join}}` inside both kinds of loop.
- **Format text:** since #216 slot removal rewrites `format`. The migration renumbers no slot, so it is unaffected.

## Absorbed: the seam's three channels (FW-109, merged 2026-11-23)

`bws_fold_slot_chain_options()` answers through a return array plus two out-params, `$skip_reason` and `$limit_default`. Only the two render callers (`base-tags.php` join loop, `try-slot-loop.php`) clamp the limit and write it back into the returned slot; both previews and `bws_table_columns()` read no `limit`. Every caller passes `$combining` as a literal bool. Since this rebuild rewrites the carry rules behind the seam, carry the skip reason and the limit default on the returned slot here instead of through out-params. The rules stay; the channels concentrate. Full finding: `architecture-review-2026-08.md` §FW-109.

## Revisit when this builds: `aiSyntax` hints for `{{join}}` (FW-184, decided 2026-11-05)

**Decided 2026-12-29: no new hint in this build; tracked as FW-226.** Rereading the existing hints is still part of the build.

The GeneratePress AI hints (`includes/helpers/ai-syntax-hints.php`) cover `{{table}}` but not `{{join}}`. Today `{{join}}` registers no tag-level `src`, so its only hint seat would be slot `A`, and with `key` reads untaught (spec decision 2) it can only stitch titles and fixed text. This item adds the tag-level `src`, which makes the PLACEMENT consistent with `{{table}}` (a `src` hint plus slot hints) and nothing more: the key-free limitation stays. Without `key` reads a `{{join}}` can still only stitch titles and fixed text, so whether a hint is worth teaching at all is the same open question it was on 2026-11-05 (reopening spec decision 2 for slot reads is the other route). When it builds: decide that first, then, if hinting, give `{{join}}` a `src` hint (the `table.src` entry is the model, minus its block-level sentence and with the outer-list consequence of J1 in its place) and decide whether a slot `A` hint is still worth it. The slot-grammar example check in `tools/test/ai-syntax-hint-test.php` (real `bws_fold_parse_slot()`) already exists for it. Also reread every `{{join}}` hint against J8: `inherit` becomes the default root and `same` goes away, so any example that leans on a later slot reading the one before it goes stale.

## Not in scope

- Linking `{{join}}`'s tag-level fallback. If `{{join}}` gains linking it is per slot, and the composite fallback stays plain (FW-191, decided 2026-11-24; spec D7).
- `src(inherit)` itself and the root-grammar reservation — ship with `{{table}}`.
- The per-kind analog dispatcher — FW-53's; promoted cross-container when this item builds (the second reader).
- FW-73's widget reach — its own row; this item's retirement gates on it.
