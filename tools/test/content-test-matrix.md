# `{{content}}` Entity + Arm Regression Matrix

**Standing manual regression suite** for the `{{content}}` base tag: which ENTITY each arm
lands on, and — the reason this file exists — whether a hopped read's INNER dynamic tags
resolve against the entity that was hopped to or against the ambient page
([#58](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/58)).

> **Re-run trigger:** any change to `bws_base_content_callback()` (base-tags.php), the content
> cores (`bws_post_content_core` / `bws_post_excerpt_core`, content-tags.php), the rendering
> pipeline (`bws_process_post_content`, `ContentProcessor::render`, `ContentProcessor::guard`), or the context swap
> `bws_with_post_context()` (content-helpers.php). The pipeline's pure transforms are owned by
> `php tools/test/inline-css-pipeline-test.php` (run it first — it is the cheap gate); rows here
> assert only what needs real WP state.

**How to run:** rows are `render-tag` one-liners against the seeded testbed
(state: `core-structures` blueprint — `bin/seed.sh testbed core-structures`). From the
wp-litespeed env:

```bash
bin/wp.sh testbed bws render-tag '{{TAG}}' --url=https://testbed.test/matrix-content/ --porcelain
```

Context used: `/matrix-content/` — carries `related_staff` (Jane Partner FIRST, then Tom
Associate), Support+Sales department terms, and field values deliberately DISTINCT from the
staff singles' (`main_line` `(321) 555-0100`, `name_first` `Pagefirst`, `name_last` `Pagelast`).
That contrast is the whole instrument: jane's own content renders her join rows off HER
`name_*`, so a row reading `Pagefirst, Pagelast` means the hop leaked back to the ambient page.

**Also browsable.** The seed builds these rows as visible GB blocks on `/matrix-content/`
(`blocks.php`: `matrix_content` builder). Eyeball the front end with a cache bust —
`curl -sk "https://testbed.test/matrix-content/?nocache=$(date +%s%N)"` (generated in the outer
shell; the bust and its traps are owned by the env `README.md` §"Page cache").

**Why its own page.** A hopped `{{content}}` renders another entity's whole block set inline.
On a shared matrix page two entities' values land on one screen and neither is legible, so the
content family gets a page whose only job is the entity contrast.

**No bare `{{content}}` row, by design.** It would recurse into the page being rendered;
`ContentProcessor`'s stack guard answers `''`. That guard is the recursion tests' subject, not
this matrix's — a row here would assert the guard, not the entity.

---

## §CT1–CT3 — a hopped read lands on the TARGET entity

The defect these pin is the bad-shaped one: before the context swap every row rendered
PLAUSIBLE content (jane's block structure) carrying the WRONG values (the ambient page's), so
nothing on screen looked broken. Read the VALUES, never the structure.

| # | Tag | Expected |
|---|---|---|
| CT1 | `{{content src:ref\|ref:related_staff}}` | Jane's blocks. Her `J1` row reads **`Jane, Johnson`** — her own `name_first`/`name_last`. `Pagefirst, Pagelast` there is #58 back |
| CT2 | `{{content src:refs,related_staff}}` | Byte-identical to CT1 — the chain spelling reaches the same arm |
| CT3 | `{{content src:ref\|ref:related_staff\|use:excerpt}}` | Jane's content trimmed, HER values, and the read-more anchor points at `https://testbed.test/staff/jane-partner/`. The link is a separate property from the text: `excerpt_more` reads the global post, so it broke and fixed with the swap |

> **The link half of CT3 is not decoration.** An excerpt whose text is right and whose
> read-more sends the reader to the wrong post is the same class of failure as the values —
> plausible, silent. Check the `href`, not just the prose.

## §CT4–CT5 — the field-read arms

Neither arm renders blocks, so neither can drift on entity the way CT1–CT3 did. They are here
so the callback's arms are covered in one place rather than scattered across family matrices.

| # | Tag | Expected |
|---|---|---|
| CT4 | `{{content src:ref\|ref:related_staff\|use:key\|key:main_line}}` | `(555) 200-3000` — jane's line, not the page's `(321) 555-0100` |
| CT5 | `{{content srcTermIn:department\|use:key\|key:blurb}}` | `Sales handles quotes, renewals and the annual customer roadshow.` — the first usable SOURCE is Sales (WP returns terms by name), and Sales is the one carrying a blurb. Support carries none, so a read in ASSIGNMENT order would render empty: since the 2026-08-21 determinism reversal (ADR 0007) this row pins the ORDER, not a skip — a collapsing tag reads the first usable source and renders its empty field as empty |

## §CT6 — the ambient contrast

| # | Tag | Expected |
|---|---|---|
| CT6 | `{{text key:main_line}}` | `(321) 555-0100` — the page's own value |

> CT6 is what makes CT1 non-vacuous. If the context swap ever leaked outward (restore missed,
> exception path), an ambient read would start returning jane's values and CT6 is the row that
> says so. Keep it beside the hop rows, not on another page.

## §CT8 — a field token implies the read (FW-142)

An absent `use` beside a field token reads through that token's mode, so `key` alone is the keyed read; an explicit `use` still wins over a stale `key` beside it. Only `content` moves: its stripped default is the analog, so before FW-142 CT8.1 rendered jane's whole content. Visible on `/matrix-content/` (CT8 section).

| # | Tag | Expected |
|---|---|---|
| CT8.1 | `{{content src:ref\|ref:related_staff\|key:main_line}}` | `(555) 200-3000`, jane's line. Her whole content here is the pre-FW-142 read |
| CT8.2 | `{{content src:ref\|ref:related_staff\|use:key\|key:main_line}}` | Byte-identical to CT8.1 (and CT4): the old redundant wire keeps rendering |
| CT8.3 | `{{content src:ref\|ref:related_staff\|use:excerpt\|key:main_line}}` | Byte-identical to CT3: the explicit `use` wins, the stale `key` is ignored |
| CT8.4 | `{{text src:ref\|ref:related_staff\|use:title\|key:main_line}}` | `Jane Partner`: explicit wins on `{{text}}` too |
| CT8.5 | `{{image src:post,<tom>\|use:featured\|key:feature_image\|as:id}}` | Empty (no featured image seeded), where `{{image src:post,<tom>\|key:feature_image\|as:id}}` reads the attachment id. Pinned at Tom, the one staff single carrying `feature_image`; `<tom>` is his seeded post id |

## §CT9 — always block-level (FW-144)

`{{content}}` always prints block-level markup: a non-empty value with no block-level tag is wrapped in paragraphs (`wpautop`), a value with any block-level tag is left exactly as the source gave it. The wrap sits at the exit of `bws_base_content_resolve_value()`, so every row above that prints a bare value (CT3, CT4, CT5, CT8.1–CT8.3) now prints it inside `<p>`; the strings quoted there are the text inside. What counts as block-level is `bws_markup_has_block_level_tag()`, harnessed by `php tools/test/content-block-markup-test.php`.

Fixture (blueprint v33): the `department-annex` term (two-paragraph description with `<strong>`), a manual excerpt on this page, and `bws_block_plain` / `bws_block_formatted` post meta on this page. Visible on `/matrix-content/` (CT9 section); ids are resolved at build time, so the tag strings below carry `<annex>` / `<this page>`.

| # | Tag | Expected |
|---|---|---|
| CT9.1 | `{{content src:term,<annex>}}` | `<p>The Annex handles overflow orders.</p>` newline `<p>It shares the <strong>Warehouse</strong> dock and is open on weekdays.</p>`; the unwrapped build printed one run of text |
| CT9.2 | `{{try_content src:term,<annex>}}` | Byte-identical to CT9.1: the `try_` family resolves through the same seam |
| CT9.3 | `{{content src:post,<this page>\|use:excerpt}}` | `<p>A hand-written excerpt.</p>` |
| CT9.4 | `{{content use:key\|key:bws_block_plain}}` | `<p>Plain line one.</p>` newline `<p>Plain line two.</p>` |
| CT9.5 | `{{content use:key\|key:bws_block_formatted}}` | Exactly as stored, `<p>Formatted one,` newline `with a soft line break.</p>` newline `<p>Formatted two.</p>`. **No `<br />` inserted**: measured 2026-10-26, `wpautop` over this value adds one, which is why a value carrying a block tag is skipped rather than passed through it |
| CT9.6 | `{{content use:key\|key:bws_missing_key\|fallback:Nothing stored.}}` | `<p>Nothing stored.</p>`: the stated fallback is part of the seam's value |
| CT9.7 | `{{content use:key\|key:bws_missing_key}}` | Empty, never an empty paragraph |

**Render-tag only (ambient context, measured 2026-10-26 before and after):**

| # | Context | Tag | Before | After |
|---|---|---|---|---|
| CT7.1 | `/department/sales/` | `{{content}}`, `{{try_content}}` | the description, bare | the description in `<p>` (no visible block: render-tag) |
| CT7.2 | `/author/fixture-author/` | `{{content}}` | the bio, bare | the bio in `<p>` (no visible block: render-tag) |
| CT7.3 | `/staff/` (post type archive) | `{{content}}` | `<p>…</p>` | unchanged (no visible block: render-tag) |
| CT7.4 | any | `{{content src:site\|use:key\|key:organization_address}}` | `<p>…<br />…</p>` | unchanged (no visible block: render-tag) |
| CT7.5 | any | `{{content src:ref\|ref:related_staff}}` (post content) | blocks | unchanged (no visible block: render-tag) |

The author bio arrived bare before this change, contrary to the FW-144 spec's reading of the code; it is wrapped now by the same rule.

## §CT11 — the stated fallback fires on every empty read ([#192](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/192))

Before the fix, CT11.1–CT11.8 printed nothing (measured 2026-12-11 with `tools/debug/ab-render.sh`). Visible on `/matrix-content/` (CT11 section); ids are resolved at build time, so the tag strings below carry `<support>` (the Support term) and `<bare>` (`matrix-parent-orphan`, a page with no content, excerpt, or terms).

| # | Tag | Expected |
|---|---|---|
| CT11.1 | `{{content src:site\|fallback:None stated.}}` | `<p>None stated.</p>` |
| CT11.2 | `{{content src:site\|use:key\|key:bws_missing_key\|fallback:None stated.}}` | `<p>None stated.</p>` |
| CT11.3 | `{{content src:term,<support>\|fallback:None stated.}}` | `<p>None stated.</p>` |
| CT11.4 | `{{content src:term,<support>\|use:key\|fallback:None stated.}}` | `<p>None stated.</p>` |
| CT11.5 | `{{content src:post,<bare>;terms,department\|fallback:None stated.}}` | `<p>None stated.</p>` |
| CT11.6 | `{{content src:post,<bare>;terms,department\|use:key\|key:blurb\|fallback:None stated.}}` | `<p>None stated.</p>` |
| CT11.7 | `{{content src:rows,bws_missing_rows\|use:key\|key:shift_day\|fallback:None stated.}}` | `<p>None stated.</p>` |
| CT11.8 | `{{content src:post,<bare>\|use:excerpt\|fallback:None stated.}}` | `<p>None stated.</p>` |
| CT11.9 | `{{content src:term,<support>}}` | Empty |
| CT11.10 | `{{try_content A:src(site)\|B:src(term,<support>)\|fallback:None stated.}}` | `<p>None stated.</p>`: the `try_` shell wraps its own fallback; it printed the text bare before |

**The editor preview** (no visible block: in-process `replace_tags()` with `bwsEditorPreview`, measured 2026-12-11): a tag that states a source (CT11.1, CT11.3, CT11.7, CT11.8, and a flat `srcTermIn:`) shows the configuration label with `(fallback: “None stated.”)`; a tag with no source shows `<p>None stated.</p>`. In query-loop repeater rows on `/matrix-loop-rows/` (blocks rendered with the preview flag, measured 2026-12-11), the bare LR1.6 row shows its fallback and the `src:ref` LR1.8 row shows the label.

## §CT10 — a page reading its own generated excerpt ([#180](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/180))

A post with NO manual excerpt gets one generated by rendering its own blocks, so a `use:excerpt` read inside that post's own content re-enters itself. Before the guard (`ContentProcessor::guard()`, key `excerpt:<id>`, called by `bws_post_excerpt_core()`) that ran until PHP died, which is what opened an Element holding the tag as WordPress's critical-error page in the editor: the REST edit read computes `content.rendered`. Bare `{{content}}` never looped, because its read already runs under the `post:<id>` guard.

Fixture (blueprint v59): the `matrix-self-excerpt` page, whose own content holds the three rows below and carries no manual excerpt (the manual-excerpt control is CT9.3 on `/matrix-content/`, which reads its own excerpt without looping). Visible on `/matrix-self-excerpt/`. Measured 2026-12-11: the generated excerpt is the page's heading and the CT10.2 block, because the inner read there is blocked, prints its fallback, and so keeps the block (a block whose tag is empty is dropped). Every row below prints that same excerpt.

| # | Tag | Expected |
|---|---|---|
| CT10.1 | `{{content use:excerpt}}` | The generated excerpt in `<p>`: the heading, the CT10.2 row label, and `No excerpt available`. With the guard off the page answers HTTP 500, measured 2026-12-01 |
| CT10.2 | `{{content use:excerpt\|fallback:No excerpt available}}` | The same: the outer read has a value; `No excerpt available` inside it comes from the blocked inner read |
| CT10.3 | `{{try_content A:use(excerpt)}}` | The same: a `try_` slot reaches the same excerpt core, so one guard covers both |

**The editor read is pinned in `verify.php`, not by a row.** A REST edit read of the context-header Element (it holds `{{content use:excerpt\|fallback:...}}`, C-C2.7, and has no manual excerpt) must return 200 with a bounded number of `get_the_excerpt` entries. Measured 2026-12-01: unguarded, the count passed 25 and the run was stopped; guarded, 8 and HTTP 200. Memory was a poor instrument for this (about 0.15 MB per level, on a CLI baseline near 235 MB), which is why the pin counts entries.

**A refused read is an empty read** (#192): under `ContentProcessor::guard()` holding the ambient post's own `excerpt:<id>` key, `{{content use:excerpt}}` prints nothing and `{{content use:excerpt\|fallback:...}}` prints the fallback (both pinned in `verify.php`). The editor preview state for a self-reading excerpt is tracked in FW-199 (`docs/future-work.md`).

**The guard shares the stack and the depth cap with `post:<id>`.** An excerpt read taken while the stack already holds three keys (`bws_content_max_recursion_depth`, default 3) is refused and reads as empty. Excerpt reads were uncapped before. Not exercised by a row: it needs three nested content renders.

**Not covered, measured as fine:** a page or Element with a manual excerpt reads it once and prints it (200, one excerpt read); a bare `{{content}}` inside an Element or a page does not loop.

**Retired syntax is not a row.** `{{try_content 1-use:excerpt}}` is the flat slot form retired in 1.17: the container ignores `1-use:`, so slot 1 reads content and no excerpt read happens. A REST edit read of that string printed an empty string where a direct call printed body text; that difference is unexplained and was not pursued.
