# `{{join}}` Assembly + Absorb Regression Matrix

**Standing manual regression suite** for the `{{join}}` standalone combining tag: the
collect-all slot loop (`bws_join_callback`), the absorb seam per slot
(`bws_join_resolve_slot` → `bws_base_text_resolve_value`), and both assembly modes
(`bws_join_assemble` — separator / template with smart literal removal).

> **Re-run trigger:** any change to `bws_join_callback()` / `bws_get_join_options()`
> (base-tags.php), the pure assembly helpers (`includes/helpers/join-helpers.php`), or the
> absorbed text read seam (then ALSO re-run `text-test-matrix.md` — a join-row failure that
> implicates the seam itself routes to THAT matrix's fail-triage, not new join rows).
> The pure Step 1–5 punctuation algorithm is owned by `php tools/test/join-template-test.php`
> (run it first — it is the cheap gate); rows here assert only what needs real WP state.

**How to run:** rows are `render-tag` one-liners against the seeded testbed
(state: `core-structures` blueprint **v6** — `bin/seed.sh testbed core-structures`). From the
wp-litespeed env:

```bash
bin/wp.sh testbed bws render-tag '{{TAG}}' --url=https://testbed.test/CONTEXT/ --porcelain
```

Contexts used:
- `/staff/tom-associate/` — DENSE person (`name_*` all populated) — full-name + separator rows
- `/staff/jane-partner/` — SPARSE person (only `name_first`/`name_last`; other `name_*` `''`)
- `/matrix-post-meta/` — post arm (height/role/absorb rows; carries Support+Sales terms,
  `related_staff` → Jane Partner first, site options page reachable regardless of context)

**Also browsable + editable.** The seed builds these rows as visible GB blocks on the pages
(`blocks.php`: `staff_join` builder → both staff singles [full row set on each; tom dense vs
jane sparse IS the collapse demonstration]; a Join section group on `matrix-post-meta`). Open a
page on the front end to eyeball every row, or open it in the editor to interact with the join
controls (this is also where J20 reveal is checked). The `--porcelain` expected values below are
the RAW join output; the front-end page additionally runs WP content filters (see the height
`wptexturize` note under §Unit suffix).

**Wire note:** template-mode tokens are `%1`…`%10` on the wire — GB's tag parser rejects `}`
anywhere inside a tag's options (`find_matches` captures options as `[^}]+`,
`docs/gb-constraints.md`), so brace tokens `{N}` exist only INTERNALLY (translated by
`bws_join_wire_format`). `%%` escapes a literal percent before a digit.

> Verified 2026-07-17 against the initial 1.15.0 build: J1–J19, J21, J22 all pass via
> `render-tag`; J20 is editor-only. J23/J24 (single-empty-middle-part collapse) live in the
> pure harness by decision — `render-tag` has no per-field blanking.
> Re-verified 2026-07-18 after the dense↔sparse fixture swap (DENSE now `tom-associate`,
> SPARSE now `jane-partner`; `name_last` = Smith/Johnson) and the editor-preview add
> (JP1–JP6 via the new `--preview` flag): J1/J1b/J2/J5/J7/J21/J22 + all JP rows pass.
> **Corrected 2026-08-04 (1.17.0):** five rows still spelled the fallback option `fallback_text`,
> renamed to `fallback` in 1.16.0 (FW-50 — a clean rename with NO migration entry, because join's
> registration was one release old and the option unused). They rendered EMPTY where they claimed
> `—`, verified on the testbed. The editor PREVIEW still tolerates the dead key
> (`preview-helpers.php` reads `fallback ?? fallback_text`), so a hand-authored `fallback_text`
> previews a fallback the renderer will not apply — noted, not changed here (FW-50's lane).
>
> **The folded spelling of every row in this file lives in
> [`fold-test-matrix.md`](fold-test-matrix.md) §F1**, as legacy/folded PAIRS. Join is fully folded as
> of 1.17.0 (`bws_get_join_options()` registers `A`…`J`, not `{N}-src`/`-use`/`-key`), so a JOIN
> change now needs both files.

---

## Separator mode

| # | Tag | Context | Expected |
|---|---|---|---|
| J1 | `{{join key:name_first\|2-key:name_last}}` | tom | `Tom, Smith` (default sep `, `) |
| J1b | `{{join key:name_first\|2-key:name_last\|valueSep: }}` | tom | `Tom Smith` (space valueSep — option values are not trimmed) |
| J2 | `{{join key:name_first\|2-key:name_generation\|3-key:name_last}}` | jane | `Jane, Johnson` — empty middle slot dropped, no doubled sep |
| J3 | `{{join key:name_generation\|2-key:name_credential\|fallback:—}}` | jane | `—` — all slots empty → fallback |
| J3b | `{{join key:name_generation\|2-key:name_credential}}` | jane | `` (empty — no fallback → GB hides the block) |
| J4 | `{{join key:height_in_zero\|2-key:role}}` | `/matrix-post-meta/` | `0, Captain` — `'0'` is a REAL value (survives the empty-filter) |

## Template mode — brackets / separators

| # | Tag | Context | Expected |
|---|---|---|---|
| J5 | `{{join mode:template\|format:%1 (%2)\|key:name_first\|2-key:name_last}}` | tom | `Tom (Smith)` |
| J6 | `{{join mode:template\|format:%1 (%2)\|key:name_first\|2-key:name_generation}}` | jane | `Jane` — bracket group removed (`%2` empty) |
| J7 | `{{join mode:template\|format:%1 · %2\|key:name_generation\|2-key:name_last}}` | jane | `Johnson` — floating separator removed (`%1` empty) |
| J8 | `{{join mode:template\|format:%1 (%2.)\|key:name_first\|2-key:name_generation}}` | jane | `Jane` — punct + brackets removed with empty `%2` |
| J9 | `{{join mode:template\|format:%1 (%2.)\|key:name_generation\|2-key:name_first}}` | jane | `(Jane.)` — bracket KEPT around surviving token |
| J10 | `{{join mode:template\|format:%1 (%2)\|key:name_generation\|2-key:name_credential\|fallback:—}}` | jane | `—` — all tokens empty → fallback |

## Full-name assembly — the primary stress case

Same tag string on both contexts. Format (7 slots): `%1 %2 %3. %4 %5, %6, %7`
(honorific / first / middle-initial / last / generation / credential / service):

```
{{join mode:template|format:%1 %2 %3. %4 %5, %6, %7|key:name_honorific|2-key:name_first|3-key:name_middle_initial|4-key:name_last|5-key:name_generation|6-key:name_credential|7-key:name_service}}
```

| # | Context | Expected |
|---|---|---|
| J21 | tom (DENSE) | `Dr. Tom M. Smith Jr., PhD, USN (Ret.)` — every part rendered, literal `.`/`,` kept |
| J22 | jane (SPARSE) | `Jane Johnson` — mid-initial `.` shed, commas around empty credential/service collapsed, no orphan `, ,`, no trailing punctuation |
| J23 | pure harness | `Dr. Tom M. Smith, PhD, USN (Ret.)` — empty `{5}` only (see harness) (no visible block: `join-template-test.php`) |
| J24 | pure harness | `Dr. Tom M. Smith Jr., USN (Ret.)` — empty `{6}` sheds ONE comma (Gap-2 core; see harness) (no visible block: `join-template-test.php`) |

> **J23/J24 → pure harness (decided 2026-07-17).** One empty middle part against an
> otherwise-dense name is a 100% pure string transform; `render-tag` has no per-field blanking
> knob and gets no fidelity the harness lacks. `tools/test/join-template-test.php` owns them.
> Revisit only if synthetic blanking becomes a recurring cross-tag need (then a general
> `--blank=<key>` render-tag feature, not a join hack).

## Unit suffix — height (`/matrix-post-meta/`)

> **`render-tag` vs the rendered page — and WHICH render path.** These rows are the RAW join
> output (`--porcelain`, no WordPress content filters). `wptexturize` turns straight `'`/`"` into
> curly quotes (`5’11”`), but it is registered on `the_content`/`the_title`/`the_excerpt` ONLY, so
> what matters is whether the render path runs `the_content` at all:
>
> - **Page/post body** (what these matrix pages use) — static block OR a query loop inside it →
>   `the_content` runs → `5’11”`.
> - **GP Element / hooked layout / block template** → blocks render via `do_blocks()` with no
>   content filter → straight `5'11"` survives.
>
> **Loop-vs-static is NOT the axis.** `do_blocks` runs on `the_content` at priority 9 and
> `wptexturize` at 10, so loop output is already inline when texturize sweeps the string. J11c/J11d
> below are the negative control pinning this: J11c must equal J11.
>
> GB itself never calls `the_content` or `wptexturize` (zero references in the plugin). Mechanism +
> the rejected "just hook wptexturize" option: [`tag-reference.md` §Unit marks](../../docs/tag-reference.md).
>
> **Author workaround (verified J11b): use the PRIME marks.** Write the format with `′` (prime,
> U+2032 = feet) and `″` (double prime, U+2033 = inches) instead of straight quotes:
> `format:%1′%2″` → `5′11″` in BOTH paths (they are not quote characters) — and they are the
> typographically correct feet/inches glyphs anyway. J11 (straight quotes) shows the texturized
> `5’11”` **in page content**; J11b (primes) shows the clean `5′11″` everywhere. Prefer primes for
> any unit string — the cross-path consistency is the real win.
> (Numeric entities `&#39;`/`&#34;` in the format also survive both paths, rendering literal
> straight quotes, if straight marks are a hard requirement.)
>
> **Coverage gap:** no fixture exercises the GP Element path (the one that actually skips
> texturize) — a page fixture cannot reach it. That arm is verified by live observation on
> `<site>.test` (a schedule Element) plus the hook-registration check, not by a matrix row.
> Closing it needs an Element fixture, which the blueprint does not currently seed.

| # | Tag | Expected |
|---|---|---|
| J11 | `{{join mode:template\|format:%1'%2"\|key:height_ft\|2-key:height_in}}` | `5'11"` (raw); page content texturizes to `5’11”`; a GP Element would keep `5'11"` — see note above |
| J11b | `{{join mode:template\|format:%1′%2″\|key:height_ft\|2-key:height_in}}` | `5′11″` — prime marks, identical in every render path (the recommended height idiom) |
| J11c | same as J11, inside a query-loop item | `5’11”` — **negative control: must EQUAL J11.** Loop-generated rows are still texturized (do_blocks@9 < wptexturize@10) |
| J11d | same as J11b, inside a query-loop item | `5′11″` — primes unaffected by placement |
| J12 | `{{join mode:template\|format:%1'%2"\|key:height_ft\|2-key:height_in_blank}}` | `5'` — dangling `"` shed (Step 1) |
| J13 | `{{join mode:template\|format:%1'%2"\|key:name_generation\|2-key:height_in_blank\|fallback:—}}` | `—` — both quote marks shed, all empty → fallback (`name_generation` unseeded on this page) |
| J14 | `{{join mode:template\|format:%1'%2"\|key:height_ft\|2-key:height_in_zero}}` | `5'0"` — absorbed `'0'` renders; `5'` needs author `''` or the future base-text zero-empty opt-in |

## `~…~` unit groups (Step 0, 1.15.0 — `/matrix-post-meta/`)

A `~…~` group binds literal unit text to its token(s): all tokens inside empty → the whole
group sheds (plus adjacent separators, Step 3 rules); any token non-empty → the delimiters
unwrap and the contents run Steps 1–5 normally. `~~` = literal tilde; a lone unpaired `~`
stays literal. Pure engine pinned by `join-template-test.php` §Step 0; these rows exercise
the wire round-trip (`~` rides GB's tag string unescaped — verified against GB 2.2.1 +
2.3.0-beta.2 parsers, `docs/gb-constraints.md` §Tag string escape syntax).

| # | Tag | Expected |
|---|---|---|
| J25 | `{{join mode:template\|format:%1 ~(%2)~\|key:name_first\|2-key:role}}` | `Jane (Captain)` — both present: group delimiters unwrap invisibly |
| J26 | `{{join mode:template\|format:%1′ / ~%2 in~\|key:height_ft\|2-key:height_in_blank}}` | `5′` — empty group sheds whole (unit word `in` AND the `/` separator; contrast J12 where a space-separated unit would survive) |
| J27 | `{{join mode:template\|format:~%1 ft~ / ~%2 in~\|key:name_generation\|2-key:height_in_blank\|fallback:—}}` | `—` — all groups empty → fallback (`name_generation` unseeded on this page) |
| J28 | `{{join mode:template\|format:%1 ~~ %2\|key:height_ft\|2-key:height_in}}` | `5 ~ 11` — `~~` renders a literal tilde |
| J28b | `{{join mode:template\|format:~%1 in~ ~~ ~%2 cm~\|key:height_ft\|2-key:height_in}}` | `5 in ~ 11 cm` — literal `~~` BETWEEN two real groups: the escape is sentineled away from the group parser, so delimiter parity is unaffected (J28 alone can't prove this — with no real group present the parser never runs) |
| J28c | `{{join mode:template\|format:~%1 ft~ ~~ ~%2 in~\|key:height_ft\|2-key:height_in_blank}}` | `5 ft ~` — empty group sheds beside a literal `~~`; output ends in a bare trailing tilde (eyeball on the page, not `--porcelain`) |

## Per-slot src / use / site / list (absorb — `/matrix-post-meta/`)

| # | Tag | Expected |
|---|---|---|
| J15 | `{{join use:title\|2-use:key\|2-key:role\|valueSep: / }}` | `Matrix: Post Meta / Captain` — slot 1 = page title, slot 2 = meta field |
| J16 | `{{join key:main_line\|2-src:same\|2-key:booking_line}}` | `(987) 654-3210, 987.654.3210` — `src:same` is a no-op when slot 1 is ambient |
| J16b | `{{join src:ref\|ref:related_staff\|use:key\|key:main_line\|2-src:same\|2-key:contact_email}}` | `(555) 200-3000, jane@example.test` — REAL carry-forward: slot 2 re-reads the SAME ref target (jane, first), different key. Shared machinery with future try_ carry-forward rows. |
| J17 | `{{join key:name_first\|2-src:ref\|2-ref:related_staff\|2-use:title}}` | `Jane, Jane Partner` — slot 2 hops the relationship (text ref parity, first target) |
| J18 | `{{join key:name_first\|2-src:site\|2-key:organization_email}}` | `Jane, info@example.test` — site arm present (try_text gap NOT repeated) |
| J19 | `{{join srcTermIn:department\|use:title\|limit:2}}` | `Sales, Support` — per-slot `limit` threaded; term list joined by text's default inner sep `', '` (ADR 0003), independent of join's `valueSep` |

## Fixed-text slots (FW-141 02 — `/matrix-post-meta/`)

`fixed(…)` is a slot read option: the author's own text, not read off any source. See
[`fold-test-matrix.md` §F24](fold-test-matrix.md#f24--fixed-text-read-on-a-join-slot-fw-141-ticket-02)
for the fuller writeup; these rows are the same cases, kept here because they are a
`bws_get_join_options()` surface and this file's re-run trigger covers that function.

| # | Tag | Expected |
|---|---|---|
| J29 | `{{join A:fixed(Varsity)}}` | `Varsity` — a fixed slot alone |
| J30 | `{{join A:key(name_first)\|B:fixed(Team)}}` | `Jane, Team` — fixed beside a field slot |
| J31 | `{{join A:fixed(Team)\|B:key(nonexistent_field)}}` | `Team` — the field slot drops empty; fixed is unaffected |
| J32 | `{{join A:fixed(Varsity, Inc\: The Best\|Team)}}` | `Varsity, Inc: The Best\|Team` — `,` inert, `:` and `\|` escaped |
| J33 | `{{join A:src(refs,missing_rel);fixed(Team)}}` | EMPTY — the fixed text itself never comes up empty, but the slot still needs a resolved source; `missing_rel` resolves nothing, so the read refuses before the fixed text is reached (F24.5) |
| J34 | `{{join A:src(refs,related_staff);fixed(Team)}}` | `Team, Team` — list mode: the fixed text prints once per resolved source (the related-staff field holds two), joined by the separator |
| J35 | `{{join A:src(refs,related_staff,limit[1]);fixed(Team)\|B:key(name_first)}}` | `Team, Jane` — the step `limit[1]` bounds the fixed slot to one copy; the field slot reads once as usual |
| J36 | `{{join A:src(refs,missing_rel);fixed(Team)\|fallback:NONE}}` | `NONE` — no source resolved, the only slot drops, and the tag's fallback fires |
| J37 | `{{join A:src(refs,missing_rel);fixed(Team)\|B:fixed(Other)}}` | `Other` — the sourceless fixed slot drops, its neighbor is unaffected |

## Tag source (FW-120, both staff singles)

A bare `src` states the TAG source. `{ID}` is the post id of `Matrix: Post Meta`, which the visible rows look up.

| # | Tag | Expected |
|---|---|---|
| J38 | `{{join src:post,{ID}\|A:key(main_line)\|B:key(booking_line)}}` | `(987) 654-3210, 987.654.3210`: a hand-typed tag source is read by every slot with no source of its own |
| J39 | `{{join src:post,{ID};refs,related_staff\|A:key(name_first)\|B:src(current);key(name_first)}}` | `jane: Jane, Jane, Tom, Jane / tom: Jane, Tom, Tom, Tom`: `current` reads the ambient entity beside an inheriting slot, on every line |
| J40 | `{{join src:post,{ID}\|A:src(inherit;refs,related_staff,limit[1]);key(name_first)\|B:key(main_line)}}` | `Jane, (987) 654-3210`: a slot steps on from the tag source |
| J41 | `{{join src:post,{ID};refs,missing_rel\|A:key(name_first)\|B:fixed(Team)\|C:src(current);key(name_first)}}` | `jane: Team, Jane / tom: Team, Tom`: a tag source that finds nothing: the inheriting field slot is empty, fixed text and an own-source slot print |
| J42 | `{{join src:post,{ID};refs,missing_rel\|A:key(name_first)\|B:use(title)\|fallback:NONE}}` | `NONE`: never the ambient entity (I15); the fallback fires when all is empty |
| J43 | `{{join src:site\|key:organization_email\|2-src:current\|2-key:name_first}}` | `jane: info@example.test, Jane / tom: info@example.test, Tom`: flat wire: a bare `src:site` is the tag source and slot 1 inherits it, output unchanged |
| J44 | `{{join src:current\|key:name_first\|2-key:name_last}}` | `jane: Jane, Johnson / tom: Tom, Smith`: flat wire: `src:current` as tag source, output unchanged |

## A tag source that finds several (FW-120)

J45 to J50 are on both staff singles. J51 to J53 are on `/matrix-loop-rows/`, one line per loop item.

| # | Tag | Expected |
|---|---|---|
| J45 | `{{join src:post,{ID};refs,related_staff\|valueSep: \|sep: / \|A:key(name_first)\|B:key(name_last)}}` | `Jane Johnson / Tom Smith`: one composed line per result, `sep` between, `valueSep` inside |
| J46 | `{{join src:post,{ID};refs,related_staff\|A:key(name_first)}}` | `Jane, Tom`: the default `sep` |
| J47 | `{{join src:post,{ID};refs,related_staff,limit(1)\|A:key(name_first)}}` | `Jane`: the source step's limit bounds the lines |
| J48 | `{{join src:post,{ID};refs,related_staff\|sep: / \|A:key(name_generation)}}` | `Jr.`: an empty line adds no separator |
| J49 | `{{join src:post,{ID};refs,related_staff\|A:key(missing_field)\|fallback:NONE}}` | `NONE`, once |
| J50 | `{{join src:post,{ID};refs,related_staff\|mode:template\|format:%A (%B)\|sep: / \|A:key(name_first)\|B:key(name_last)}}` | `Jane (Johnson) / Tom (Smith)` |
| J51 | `{{join A:key(name)\|B:fixed(Team)}}` | `Carmen Diaz, Team`, `Dev Patel, Team`: a repeater loop reads the row |
| J52 | `{{join src:refs,lead_ref\|A:use(title)\|fallback:(no lead)}}` | `Jane Partner`, `(no lead)`: a tag source steps out of the row |
| J53 | `{{join A:key(name_first)\|B:key(name_last)}}` | `Jane, Johnson`, `Tom, Smith`: a post loop reads the loop post |

## Reveal (editor-only — open a join block on the testbed editor)

| # | Case | Expected |
|---|---|---|
| J20 | slot 2 has neither `key` nor non-default `use` | slot 3 controls hidden (reveal keys on `2-key not_empty` OR `2-use not_empty`, NOT `2-src`) (no visible block: editor (Claude in Chrome)) |

## Editor configuration preview (`bws_build_join_preview_label`)

In the editor a `{{join}}` **resolves its slots against the post being edited** — GB's
preview REST route injects `id:<postId>` into the tag string, and the callback threads that
id into each post-based slot (`bws_join_callback`, the `$explicit_id` note; only `src:site`
slots skip it, being entity-blind). So a join whose fields live on the edited post shows the
real assembled value, exactly like `{{phone}}`/`{{text}}`. The bracket **preview label** below
is the fallback shown only when the slots still resolve empty (fields absent on that post, a
misconfigured slot, etc.). Owned + example-tabled in
[`docs/editor-tag-previews.md` §join](../../docs/editor-tag-previews.md#join-preview); shape is
pinned string-exact by `php tools/test/preview-label-test.php`. Reproduce on the testbed with the
`render-tag` **`--preview`** flag (seeds `bwsEditorPreview`), no `--url` needed:

```bash
bin/wp.sh testbed bws render-tag '{{TAG}}' --preview --porcelain
```

| # | Tag | Expected preview |
|---|---|---|
| JP1 | `{{join key:name_first\|2-key:name_last}}` | `[Join 'name_first', 'name_last']` (no visible block: editor (Claude in Chrome)) |
| JP2 | `{{join key:name_first\|2-key:name_last\|valueSep: }}` | `[Join 'name_first', 'name_last' (sep: “ ”)]` (no visible block: editor (Claude in Chrome)) |
| JP3 | `{{join mode:template\|format:%1 (%2)\|key:name_first\|2-key:name_last}}` | `[Join “'name_first' ('name_last')”]` — `%N` substituted by slot field parts (1.15.0) (no visible block: editor (Claude in Chrome)) |
| JP3b | `{{join mode:template\|format:%1 / %2\|src:ref\|ref:related_staff\|key:name_first\|2-src:current\|2-key:role}}` | `[Join “'name_first' from Ref 'related_staff' / 'role'”]` — non-current source inline on its slot (no visible block: editor (Claude in Chrome)) |
| JP4 | `{{join mode:template\|key:name_first}}` | `[⚠ Join: no format set]` (no visible block: editor (Claude in Chrome)) |
| JP5 | `{{join src:ref\|key:name_first}}` | `[⚠ Join: A no ref]` (no visible block: editor (Claude in Chrome)) |
| JP6 | `{{join key:name_first\|2-key:name_last\|fallback:—}}` | `[Join 'name_first', 'name_last' (fallback: “—”)]` — preview shows the config + annotated fallback; the front end returns the literal `—` (no visible block: editor (Claude in Chrome)) |
| JP7 | `{{join A:fixed(Varsity)}}` | `[Join “Varsity”]` — a fixed slot alone, curly-quoted like the base tag's own fixed preview (FW-141 01) (no visible block: editor (Claude in Chrome)) |
| JP8 | `{{join A:key(name_first)\|B:fixed(Team)}}` | `[Join 'name_first', “Team”]` — fixed beside a keyed field slot (no visible block: editor (Claude in Chrome)) |
| JP9 | `{{join A:use(fixed)}}` | `[⚠ Join: A fixed text not entered]` — `use(fixed)` with no text yet is the warned state, not an error (no visible block: editor (Claude in Chrome)) |
| JP10 | `{{join mode:template\|format:%A (%B)\|A:fixed(Varsity)\|B:key(name_last)}}` | `[Join “Varsity (\'name_last\')”]` — template mode substitutes a fixed-text slot's text bare, since the format is already wrapped in quotes (no visible block: editor (Claude in Chrome)) |

## Fail triage

Fill in per failure; seam-implicating failures route to `text-test-matrix.md` §Fail triage.

| Symptom | Likely cause |
|---|---|
| Right value but missing arm behavior (J15/J18/J19) | absorb seam not threading the src:site / list arm — check `bws_join_resolve_slot` still delegates to `bws_base_text_resolve_value` |
| Shows `5'` (J14) | join re-decided `'0'` emptiness — VIOLATES absorb; hunt for a truthiness check on slot values |
| Keeps `"` (J12) | Step-1 unit-quote shed regressed (`bws_join_remove_empty_token`) — run the pure harness |
| Shows one term (J19) | per-slot `limit` no longer threaded into `$slot_opts` |
| Template rows render the raw tag string | `}`/brace leaked into the wire format — GB kills the tag match (`[^}]+`); check `%N` translation + help text |
| Second value from ambient page (J16b) | `$last_ref` cleared on carry-forward — see the callback PHPDoc (deliberately NOT cleared) |
