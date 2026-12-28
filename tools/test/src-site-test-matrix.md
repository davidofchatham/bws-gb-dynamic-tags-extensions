# `src:site` Regression Matrix

**Standing manual regression suite** for the `src:site` unified site source and the Model B `use`-dispatch — not a one-shot plan checklist. Originated with v1.9.0 Stage A (§B5/§B6); kept as the re-run pass for any change to the site source. Run on a WP test instance with **GenerateBlocks (Pro)** + **ACF**, per the runtime-debug workflow (instrument + pull to a TEST instance, never probe the live/cached site).

> **Re-run trigger:** after any change to `bws_site_resolve_value`, the allowlist, the link resolver, or the `use`/`key` editor controls. Rows are anchored to invariants (§B4–B7/C10), not plan tasks, so they stay valid past the SPEC's post-ship truncation — the fail-triage below explains each failure mode independently.
>
> **Volatile section:** **SS3 (label strings)** tracks the *current* label decisions (T19–T21 + the "Key"-suffix pass). Labels are the churniest surface — re-verify / rewrite SS3's expected-label column after any label or UX pass. Everything else (SS0–SS2, SS4–SS5) tests behavior and is durable.

**How to run:** paste each tag into a GenerateBlocks block, view the rendered front end. `[SUB ...]` = substitute a real key on your instance.

**No-ACF keys** (always in the GB-parity allowlist seed): `blogname`, `blogdescription`, `siteurl`, `home`, `time_format`, `user_count`.
**ACF options-page fields** auto-allow on registration (e.g. `organization_founded`, `organization_name`, `organization_social.facebook` on the reference instance).

---

## SS0 — §B6 strip-default regression (the all-tokens tag)

| # | Tag | Expected |
|---|---|---|
| SS0.1 | `{{text src:site\|key:blogname}}` | site name (blogname) |
| SS0.2 | `{{text src:site\|key:blogname\|linkTo:key\|linkKey:home}}` | blogname text, linked to home URL |
| SS0.3 | `{{image as:url\|src:site\|use:featured}}` | site logo URL |
| SS0.4 | `{{image as:url\|src:site}}` | **empty** (key-mode, no key — NOT the logo). *Editor-preview note: shows bare "Image", no `[⚠ No meta key set]`. Not a bug — `as:url`/non-alt-caption image modes suppress the bracket label (`preview-helpers.php:533` returns `''`) because a bracket string would corrupt an `<img>` attribute. The warning branch (`:549`) is therefore unreached. Surfacing an editor-only warning needs render-context awareness the preview helper lacks (it can't tell which GB element it feeds) → deferred to control/image-option work.* |
| SS0.5 | `{{text src:site}}` | **empty** (no key) |

## SS1 — `use`-dispatch (content / text / image / title / permalink)

| # | Tag | Expected |
|---|---|---|
| SS1.1 | `{{content src:site}}` | **empty** (no site content analog — §B7) |
| SS1.2 | `{{content src:site\|use:content}}` | **empty** (same as SS1.1) |
| SS1.3 | `{{content src:site\|use:excerpt}}` | **empty** (no site excerpt) |
| SS1.4 | `{{content src:site\|use:key\|key:[SUB block/WYSIWYG option]}}` | option value, rich-rendered (blocks/shortcodes execute) |
| SS1.5 | `{{text src:site\|use:title}}` | site name |
| SS1.6 | `{{text src:site\|use:key\|key:blogdescription}}` | tagline text (key path — NO `use:tagline` value exists, §B7/C10) |
| SS1.7 | `{{title src:site}}` | site name |
| SS1.8 | `{{permalink src:site}}` | home URL |
| SS1.9 | `{{image as:id\|src:site\|use:key\|key:[SUB attachment-id option]}}` | attachment ID from option |

## SS2 — editor controls (open the block, watch field visibility)

| # | Action | Expected |
|---|---|---|
| SS2.1 | Any site tag, set src → Site | `ref` + `srcTermIn` (+ taxonomy) HIDDEN (no visible block: editor (Claude in Chrome)) |
| SS2.2 | content, src:site, use = Content | key field HIDDEN (no visible block: editor (Claude in Chrome)) |
| SS2.3 | content, src:site, use = Meta/Option Field | key field SHOWN (no visible block: editor (Claude in Chrome)) |
| SS2.4 | image, src:site, use = Featured Image/Site Logo | key field HIDDEN (no visible block: editor (Claude in Chrome)) |
| SS2.5 | image, src:site, use = Meta/Option Field | key field SHOWN (no visible block: editor (Claude in Chrome)) |
| SS2.6 | text/title, src:site | `limit` / `sep` HIDDEN (no multi-result step) (no visible block: editor (Claude in Chrome)) |
| SS2.7 | Save SS1.1–SS1.9, reopen | values persist, no GB strip/mangle (no visible block: editor (Claude in Chrome)) |

## SS3 — label rendering (editor)

| # | Control | Expected label |
|---|---|---|
| SS3.1 | text/image/content `use:key` value | "Meta/Option Field" (no visible block: editor (Claude in Chrome)) |
| SS3.2 | text/image/content key field | "Meta/Option Field" (no visible block: editor (Claude in Chrome)) |
| SS3.3 | image analog `use` value | "Featured Image/Site Logo" (no visible block: editor (Claude in Chrome)) |
| SS3.4 | content analog `use` value | "Post Content/Term Description" (no visible block: editor (Claude in Chrome)) |
| SS3.4b | text `use` enum (site) | only "Meta/Option Field" + "Title/Name" — **no "Site Tagline"** (§B7/C10) (no visible block: editor (Claude in Chrome)) |
| SS3.5 | linkTo dropdown value | "URL Meta/Option Field" (no visible block: editor (Claude in Chrome)) |
| SS3.6 | linkKey field | "URL Meta/Option Field" (no visible block: editor (Claude in Chrome)) |
| SS3.7 | `try_text`/`try_content`/`try_image` slot 2 | "2: Source", "2: Meta/Option Field", "2: Text Field", "2: Get from taxonomy term?" (no visible block: editor (Claude in Chrome)) |
| SS3.8 | tag titles | "Title/Name (posts, terms, users, archives, site)", "Format Date/Time (meta/option fields, post dates, current time)" (tight slash) (no visible block: editor (Claude in Chrome)) |
| SS3.9 | datetime field labels | "Date/Time Field", "Start Date/Time Field", "End Date/Time Field" (no visible block: editor (Claude in Chrome)) |

## SS4 — no-regression (post / term / try_)

Place on a single post, then a term archive.

| # | Context | Tag | Expected |
|---|---|---|---|
| SS4.1 | post | `{{image as:url\|use:featured}}` | post featured image URL |
| SS4.2 | post | `{{text use:key\|key:[SUB post meta]}}` | post meta value |
| SS4.3 | post | `{{text use:title}}` | post title |
| SS4.4 | post | `{{content use:content}}` | post content |
| SS4.5 | term | `{{term_text use:title}}` | term name |
| SS4.6 | post | `{{try_text key:[SUB post meta]\|2-use:title}}` | slot 1 meta, else slot 2 title (carry-forward intact). NB `2-use:` is REQUIRED — a slot 2+ given only `2-key:` renders empty (looks like broken fallthrough, isn't; `2-src:same` does not rescue it) |
| SS4.7 | post | `{{text src:site\|use:key\|key:[SUB ACF group subfield, e.g. organization_social.facebook]\|linkTo:key\|linkKey:[same key]}}` | value AND link both resolve (§B4 — dot-path + ACF filter via shared reader) |

## SS5 — datetime site

> **Standing datetime coverage now lives in [`datetime-test-matrix.md`](datetime-test-matrix.md)** (D5 runs the `src:site` single/format rows against seeded fixture keys — `organization_founded`, `org_party_datetime`). The rows below stay as the site-source view (SS5.3 range-site and SS5.4 site-link have no D-row twin); run them with your own substituted keys.

| # | Tag | Expected |
|---|---|---|
| SS5.1 | `{{datetime_single src:site\|key:[SUB ACF date option]}}` | formatted date, ACF return_format honored |
| SS5.2 | `{{datetime_single src:site\|key:[SUB]\|format_type:custom\|custom_format:Y-m-d}}` | custom format overrides ACF return format |
| SS5.3 | `{{datetime_range src:site\|key:[SUB start]\|end:[SUB end]}}` | start–end range |
| SS5.4 | `{{datetime_single src:site\|key:[SUB]\|linkTo:key\|linkKey:home}}` | date linked to home URL |

---

## Keys to substitute

| Needs | Rows |
|---|---|
| a block/WYSIWYG option (e.g. ACF Extended block-editor field on an options page) | SS1.4 |
| a wp_options / ACF-options value holding an attachment ID | SS1.9 |
| a post meta key | SS4.2, SS4.6 |
| an ACF options-page **group subfield** (dot-path, e.g. `organization_social.facebook`) | SS4.7 |
| ACF options-page **date** fields (e.g. `organization_founded`) | SS5.x |

Plain WP options (`blogname`, `blogdescription`, `home`) need no ACF.

## SS6 — `{{email}}` base tag

Moved to [`email-test-matrix.md`](email-test-matrix.md) §EM6.

## SS7 — `src:site` slots on the remaining `try_` tags (FW-4, 1.15.0)

The five post-core try_ templates (`try_text`/`try_title`/`try_content`/`try_image`/`try_permalink`) dispatched their site slots through a `try_site_fn` descriptor leg (thin closures over `bws_site_resolve_value`); `try_email`/`try_phone` kept their seam route ($cf(0,…) fallback, byte-identical). Single-result site output on link-wrap templates wraps with the site sentinel (`('site', 1)` → home URL) for I6/C9 slot-transparency parity with base `{{title src:site}}`. Since FW-136 (1.21.0) every `try_` attempt, site slots included, reads through its base tag's own resolve seam and the descriptor legs are deleted; the expectations below did not move.

Visible rows: `matrix-post-meta` page, section "Site SS7 - try_ site slots" (SS7.1–SS7.7, SS7.10).
Exceptions (stated per `docs/testbed.md`): SS7.8 needs a `[SUB]` WYSIWYG option, SS7.9's positive case
needs a site logo, SS7.12 a `[SUB]` email option — none seeded by `core-structures`; SS7.11 is
editor-only (open any SS7 block, check the slot src dropdowns).

| # | Tag | Expected |
|---|---|---|
| SS7.1 | `{{try_title src:site}}` | site name |
| SS7.2 | `{{try_permalink src:site}}` | home URL |
| SS7.3 | `{{try_text src:site\|use:title}}` | site name (text site analog via slot) |
| SS7.4 | `{{try_text src:site\|use:key\|key:blogname}}` | site name (option key read) |
| SS7.5 | `{{try_text key:[SUB empty/nonexistent post meta]\|2-src:site\|2-use:key\|2-key:blogname}}` | slot 1 empty → slot 2 site value (chain falls through to site) |
| SS7.6 | `{{try_title src:site\|linkTo:permalink}}` | site name linked to home URL (site sentinel wrap) |
| SS7.7 | `{{try_content src:site}}` | **empty** (no site content analog — §B7 rides through the slot) |
| SS7.8 | `{{try_content src:site\|use:key\|key:[SUB block/WYSIWYG option]}}` | option value, rich-rendered (no visible block: render-tag) |
| SS7.9 | `{{try_image as:url\|src:site\|use:featured}}` | site logo URL (empty if no logo set — set one to verify positive) (no visible block: render-tag) |
| SS7.10 | `{{try_image as:url\|src:site}}` | **empty** (key-mode default, no key — NOT the logo; SS0.4 parity) |
| SS7.11 | Editor: `try_title`/`try_permalink`/`try_text`/`try_content`/`try_image` slot src dropdowns | "Site" offered in every slot (1 and 2+) (no visible block: editor (Claude in Chrome)) |
| SS7.12 | `{{try_email src:site\|key:[SUB org_email]}}` re-run ([`email-test-matrix.md`](email-test-matrix.md) EM6.1 form via try_) | unchanged — mailto self-wrap, no site-sentinel wrap (fallback leg byte-identical) (no visible block: render-tag) |

## SS8 — `src:site` slots on the two `datetime_` try_ tags (FW-84)

`datetime_single` and `datetime_range` were the last families without a site slot: FW-4 wired five `try_site_fn` closures and left these two out with no reason recorded. They then carried their own closures, which pass the `'option'` object-id to `bws_datetime_single_core` / `bws_datetime_range_core` — the same DT-1 fork the BASE tag's site branch takes — rather than closing over `bws_site_resolve_value()`, which is tag-dispatched and has no datetime arm. Those closures went with FW-136, as SS7's did: the base seam takes the same fork.

**Datetime field keys are TAG-LEVEL, not per-slot** (the per-slot fold is deferred — FW-81). So a
fallthrough row varies only the SOURCE, and the winning slot reads the one tag-level key from
whichever store it names. `2-key:` does not exist here and rows that spell it render empty.

**The property under test is byte-parity with the base tag**, single-result site output wrapping with
the `('site', 1)` sentinel exactly as `{{datetime_single src:site}}` does.

**MEASURED 2026-08-21** on the 1.18.0 build, `/matrix-post-meta/` — SS8.1 through SS8.7 all render as
stated, including SS8.4's site-sentinel link wrap and the SS8.5/SS8.6 fallthrough pair. SS8.8 is
editor-only and is not covered by this stamp.

Visible rows: `matrix-post-meta` page, section "Site SS8 - datetime try_ site slots" (SS8.1–SS8.7).
`org_conference_start` / `org_conference_end` are seeded by `core-structures` for SS8.3/SS8.7 — the two
pre-existing site date keys are a founding date and a party datetime, which pair into a nonsense
ten-year span.

| # | Tag | Expected |
|---|---|---|
| SS8.1 | `{{try_datetime_single src:site\|key:org_party_datetime}}` | `September 20, 2030 6:00 PM` |
| SS8.2 | `{{try_datetime_single src:site\|key:organization_founded\|format:F j, Y}}` | `January 15, 2020` (custom format over the ACF return format) |
| SS8.3 | `{{try_datetime_range src:site\|startKey:org_conference_start\|endKey:org_conference_end}}` | `September 20 9:00 am–September 22, 2030 5:00 pm` (same-month collapse; the seeded pair carries times, so the range prints them) |
| SS8.4 | `{{try_datetime_single src:site\|key:org_party_datetime\|linkTo:key\|linkKey:home}}` | the date linked to the home URL (site sentinel wrap) |
| SS8.5 | `{{try_datetime_single key:org_party_datetime\|2-src:site}}` | `September 20, 2030 6:00 PM` — slot 1 misses on this page, the site slot wins on the SAME tag-level key |
| SS8.6 | `{{try_datetime_single key:event_datetime\|2-src:site}}` | `August 12, 2030 9:00 AM` — slot 1 hits, the site slot is never reached |
| SS8.7 | `{{try_datetime_range startKey:org_conference_start\|endKey:org_conference_end\|2-src:site}}` | `September 20 9:00 am–September 22, 2030 5:00 pm` — range falls through to the site slot |
| SS8.8 | Editor: `try_datetime_single` / `try_datetime_range` slot src dropdowns | "Site" offered in every slot (1 and 2+). **no visible block: editor (Claude in Chrome)** — open any SS8 block |

## SS9 — keyed image options and GB text options (#193)

An options image in each ACF return format follows the post route. Visible on `/matrix-post-meta/`. Reverting the keyed image arm turns SS9.1 to SS9.6 red (SS9.4 held before), and dropping the `$gb_output` calls turns SS9.7 and SS9.8 red.

| # | Tag | Expected |
|---|---|---|
| SS9.1 | `{{image as:url\|src:site\|key:org_logo_array}}` | the photo URL |
| SS9.2 | `{{image as:alt\|src:site\|key:org_logo_array}}` | Fixture photo alt text |
| SS9.3 | `{{image as:url,thumbnail\|src:site\|key:org_logo_id}}` | the 150x150 photo URL |
| SS9.4 | `{{image as:url\|src:site\|key:org_logo_url}}` | the photo URL |
| SS9.5 | `{{image as:id\|src:site\|key:org_logo_url}}` | 900003 |
| SS9.6 | `{{image as:url\|src:site\|key:blogname\|fallback:media,900001}}` | the diagram URL, since a site name is not an image |
| SS9.7 | `{{title src:site\|case:upper}}` | the site name in capitals |
| SS9.8 | `{{try_text src:site\|use:title\|case:upper}}` | the site name in capitals |

## Fail triage

- **Empty where a value is expected:** is the key in the GB-parity seed, or a registered ACF options-page field? (`tools/debug/bws-site-datetime-probe.php` logs allowlist parity for a given key.)
- **Wrong post on a link** (e.g. `get_permalink(1)`): V-link `entity_type==='site'` guard not reached before the post/term read.
- **Value resolves but link is empty on an ACF group subfield:** §B4 — both reads must route through `bws_site_read_option` (one reader).
- **Stale label in editor:** JS cache — hard-reload the editor.
- **`use` value selected but ignored** (e.g. excerpt/featured no effect): §B5 — resolver dispatching on key-presence instead of `use`.
- **`{{…|key:X}}` ignored when no explicit `use`:** §B6 — empty `use` not canonicalized to the stripped first-enum value.
- **`{{content src:site}}` returns the tagline (not empty):** §B7 — content has no site analog; the content default must resolve empty. (Tagline has no tag path — GB native `{{site_tagline}}` or `key:blogdescription`.)
- **SS7 site slot empty where base `src:site` works:** a `try_` attempt reads through its base tag's resolve seam (FW-136), so the family's `resolve_fn` is not naming that seam.
- **SS7 link-wrap missing on single-result site slot (link template):** the wrap is gated `$sf && $slnk && count===1` in the registry site arm — check `supports_link_wrap` on the descriptor and that the site leg (not the fallback) dispatched.
