# Plan: `src:site` unified site-data source — ARCHIVED (Stage A, shipped 1.9.0)

> **DESIGN HISTORY — A RECORD, NOT A CURRENT-STATE SOURCE.** This file says what was decided and
> built when it was written, and is **not corrected** when policy or code later moves (`CLAUDE.md`
> §Spec lifecycle owns that rule). Cite it for PROVENANCE — what a decision was hardened against,
> what a build actually did — never as a statement of how the code works now. For current state:
> `docs/tag-reference.md`, `CONTEXT.md`, or the PHPDoc at the enforcing site.
>
> Published 2026-12-09. One premium-plugin code detail (where GB Pro applies the options allowlist) was reduced to its consequence at publication; nothing else was edited.

> **ARCHIVED 2026-06-08.** Stage A shipped in 1.9.0. This is the build-time record.
> **⚠ The resolver detail below (the `bws_site_resolve_value` `use` enum — tagline/site_url/home_url/logo; the A2 empty-seed allowlist) is SUPERSEDED.** It was rewritten during build by §B5 (Model-B `use`-dispatch), §B6 (empty-use canonicalize), §B7 (no content/tagline analog), and §B2 (GB-parity allowlist seed). **Current truth = `docs/tag-reference.md` §Site Source + `CONTEXT.md` I1-I4 + the shipped code, NOT this plan body.**
> Unshipped Stage B/C (try_ slot support) lives in the active [`src-site-stage-bc.md`](../src-site-stage-bc.md).

**Target release: v1.9.0.** (1.8.0 shipped the content-pipeline refactor this plan depended on — see "Content pipeline reuse" below; that work is now done, not part of this plan.)

**Status: SHIPPED (Stage A, 1.9.0).** Historical build record — see the superseded-detail warning above.

## Context

GB Pro ships separate dynamic tags for each site-wide datum: `{{site_title}}`, `{{site_tagline}}`, `{{site_logo_url}}`, `{{site_url}}`, `{{current_year}}`, and `{{option key:X}}` for WP options. End-user pain: five+ tag names to remember, different option-key conventions, no unified `as:`/`link`/fallback story. This plugin's base tags (`text`, `permalink`, `image`, `content`, `datetime_single`, `datetime_range`) already converge those affordances behind one source-selector model (`src:current|ref|...`). Adding `src:site` extends the same convergence to site-wide data: one tag name, one mental model, `use:` enum to pick the datum. Also unlocks GB Pro `{{option}}`-style key reads on `datetime_*` (date-typed options) and `content` (HTML options) — combinations GB Pro does not expose.

## Recommended approach

New `Site` source class. Adds `'site'` as a value of the base `src` dropdown. In each base callback, early-branch when `src === 'site'` to a dedicated resolver — site has no entity ID, so the normal `bws_resolve_post_by_source()` → entity-ID → field-read path does not apply.

Disambiguation via the existing `use:` enum (already the established pattern in `bws_base_text_callback`, etc.). `use:option` exposes `key:` for arbitrary wp_options. Per-tag `use:` filtering keeps editor UI tight.

WP options reads route through `GenerateBlocks_Meta_Handler::get_option($key, true, '')` — same handler used elsewhere for meta. Inherits dot-path traversal (`key:my_settings.colors.primary`) and array/object stringification for free.

**Allowlist is OUR responsibility, not the handler's.** `Meta_Handler::get_option()` only enforces a *blocklist* (`DISALLOWED_KEYS`: passwords/activation keys); it does NOT consult `generateblocks_dynamic_tags_allowed_options`. That filter is applied upstream of the handler, not inside it — so calling the handler directly skips it. `bws_site_resolve_value` must apply the allowlist gate itself before calling the handler:

```php
$allowed = apply_filters( 'generateblocks_dynamic_tags_allowed_options', array() ); // (A2) empty seed
$parent  = explode( '.', $key )[0];
if ( ! in_array( $parent, $allowed, true ) ) { return ''; }
$raw = GenerateBlocks_Meta_Handler::get_option( $key, true, '' );
```

**Seed = empty (decision A2).** Discoverable site data (title/tagline/url/logo) is reached via the `use:` enum below, NOT raw keys — so the `use:option` path needs no convenience defaults. It is a pure escape hatch: a site dev must opt each key in via the filter. This deliberately diverges from GB Pro `{{option key:blogname}}` (which renders, because raw keys are Pro's only mechanism). Migrators from `{{option}}` who type `use:option|key:blogname` get empty — steer them to `use:title`. GB Pro is a hard dependency, so the filter name is guaranteed present even though we re-`apply_filters` it ourselves.

**Recorded as [ADR 0001](../../docs/adr/0001-site-option-read-allowlist.md)** — the empty-seed allowlist, the "OUR resolver gates, not the handler" trap, and the three gated read paths (`use:option`, site `linkTo:key`, datetime `get_field(…,'option')`). On implementation: add an `@invariant` PHPDoc on `bws_site_resolve_value` pointing at the ADR, and migrate the ADR's enforcement note to wherever the gate physically lives.

## Per-tag `use:` enum

| Base tag | `use:` values | Notes |
|---|---|---|
| `text` | `tagline`, `title`, `option` | site title + tagline via `get_bloginfo`; `option`+`key:` for string options |
| `permalink` | `site_url`, `home_url`, `option` | `site_url()` vs `home_url()` distinction preserved |
| `image` | `logo`, `option` | logo via `get_theme_mod('custom_logo')` attachment ID, flows through existing `as:url|id|alt|title|caption|width|height|src` switch; `option` for image-ID-storing options |
| `content` | `option` only | HTML/block option values. Routes through `bws_render_block_content($raw, 'option:'.$key)` (shipped 1.8.0) — NOT `wp_kses_post`-only like GB Pro `{{option}}` — so block-markup option values (e.g. ACF Extended block-editor field on options page) render via `do_blocks()` + recursion guard + inline-style extraction + internal sanitize. See "Content pipeline reuse" below. |
| `datetime_single` | *(no `use` enum)* | datetime tags have NO `use` option — `key:` is the direct field-key control already (datetime-tags.php:368). `src:site` reads it as an **ACF options-page field** via `get_field($key,'option')`, NOT `get_option`. See §Datetime site path. |
| `datetime_range` | *(no `use` enum)* | same; `key`/`end` start/end ACF options-page date fields. |

**Primary driver:** ACF options-page date fields (a live need). Datetime-site routes through ACF (`get_field(...,'option')`) to recover the field's return-format — generic `get_option` would lose it. This is acceptable ACF coupling because datetime tags are *already* ACF-bound everywhere (every datetime read goes through `bws_get_acf_return_format`); it adds no NEW lock-in. Non-datetime site values (title/option-string/block) stay ACF-free.

Out of scope: favicon (deferred), `current_year` (GB Pro `{{current_year}}` still works; reconsider if a `number` tag ships).

## Option schema for `src:site`

| Option | Type | `show_if` | Purpose |
|---|---|---|---|
| `use` | select (per-tag enum above) | `src:site` | Which site datum |
| `key` | text | `src:site, use:option` | wp_options key (supports dot-path) |

No `meta`/`single_only` control: `get_option()` is called with `$single_only = true` (matching GB Pro). Array-root reads (`key:my_array` with no subkey) return empty; useful reads are always a scalar leaf via dot-path (`key:my_array.subkey`). Whole-array stringification deferred — add an explicit, honestly-named option later if a real case appears.

Suppress (via `show_if: src:not:site`) for site src: `ref`, `srcTermIn`, traversal options.

## Link wrapping for `src:site` (text, title, datetime_* only)

Link options (`linkTo`/`linkKey`/`newTab`) are injected only on link-eligible templates (`supports_link_wrap`: text, title, datetime_single, datetime_range — content/permalink/image excluded). `src:site` is a first-class peer here, NOT suppressed.

**Decision L3 — extend the `linkTo` value set with a new `site` token** (one shared option; no separate key, no JS label-swap):

| `linkTo` value | Label | Applies to | Resolves to |
|---|---|---|---|
| `none` | No Link | all | — |
| `permalink` | Permalink | post / term (/ user) | entity URL (existing) |
| `site` | Site Home URL | `src:site` | `home_url()` (front-facing home, NOT `site_url()`) |
| `key` | URL Meta Field | all incl. site | post/term meta; for site → `get_option($linkKey)` **through the A2 allowlist** (same gate as `use:option` — option reads are option reads regardless of which control triggers them) |

**Implementation:** add a `'site'` `$entity_type` branch to `bws_resolve_link_url` (link-helpers.php:37):
- `linkTo:site` → `home_url()` (ignores `$id`).
- `linkTo:key` + `entity_type:site` → allowlist-gate `$link_key`, then `get_option($link_key)`.
Site callbacks pass `$link_type = 'site'` and a sentinel `$link_id = 1` so the existing `if ( ! $id )` guard (line 38) doesn't short-circuit (site has no real ID; the `site`/option branches don't use it).

**L3a — static value list (this release).** The conditional-options JS gates whole controls by `element.key`, NOT individual select `options[]` entries (confirmed `editor-conditional-options.js:91`). So the `linkTo` dropdown shows all four values in every context. Leakage is harmless both ways:
- `site` on a post/term tag → links to home (sane, if unusual).
- `permalink` on a site tag → no entity ID → `''` → no wrap (graceful, existing guard).

**L3b — per-value `show_if` gating (deferred, not scheduled).** Teaching the conditional JS to filter a select's `options[]` array would hide `permalink` on site / `site` off-site, and would generalize to future source-specific link targets (author URL, etc.). Deferred until a real use case (or confirmed absence of "site link on non-site element") decides whether to build it. File as a follow-up issue; do NOT block v1.9.0 on it.

## New files

**None in Stage A (decision S2).** `src:site` does NOT need a `Site` source class. `bws_resolve_post_by_source` matches `src` by literal string (`'ref'`→related_post, else current — base-tags.php:629/657); there is no generic "look up `src` as a registered source" path, and the base-callback early gate short-circuits on `$options['src']==='site'` **before** `bws_resolve_post_by_source` is reached. So `'site'` works as a `bws_base_source_option()` dropdown value + early-gate string alone.

**Why NOT register a class now (the deciding factor):** `get_all_sources()` has exactly one consumer — `get_effective_sources()` (registry:94), the **try_ slot source map**. Registering `class-site.php` would auto-insert site into that map (the loop iterates *all* registered sources), surfacing it as a try_ slot source **before** the Stage C dispatch arm exists → the `resolve_id()`→`post_fn(0)` footgun the guard-rail forbids. So the class's existence is itself gated to the try_ stage.

- **`class-site.php` → deferred to Stage B/C.** Introduced *together with* the `get_effective_sources()` handling + the `'site'` slot dispatch arm, so site enters the try_ map exactly when it can resolve there. Will carry `get_source_key()='site'`, `get_source_label()='Site'`, `get_context_type()='post'` (CT-1 rationale below), `needs_relationship_field()=false`, and a `resolve_id()` that the Stage C slot arm bypasses (arm calls `bws_site_resolve_value` / datetime `_core('option')` directly, never `resolve_id`).

**CT-1 rationale (for the deferred class):** context type is consumed at registration/UI time, not render; consumers fork only on `'term'` vs non-term (`is_source_enabled` registry:72; `$base_is_term_context` template-registry:124; slot dispatch :275-304). Site is non-term → `'post'`. A dedicated `'site'` context type (CT-2) buys nothing now and risks a future `switch($context)` assuming post/term — rejected as premature.

**Stage A build note:** confirm nothing in the preview-label or GB-registration path calls `SourceRegistry::get_source('site')` and chokes on null. The early gate should pre-empt every such lookup; the editor preview path is the likely edge to check.

## try_ tag support for `src:site` — staged (parity intent, not exclusion)

**Design intent:** try_ tags absorb the base tag's option set and iterate it across 5 slots (prepending "Same as Previous Source" for slots 2+). So `site` is a *legitimate* try_ slot source — NOT to be excluded. It is simply not yet wired, for two reasons discovered while scoping this feature:

**Discovered drift:** try_ slot source options are **hand-duplicated**, not derived from base builders. The slot dropdown is a local `$base_source_options` (`class-tag-template-registry.php:369`, hardcoded `current`/`ref`), separate from `bws_base_source_option()`. Companion per-slot options (`ref`/`srcTermIn`/`key`/`use`) are likewise rebuilt inline in the slot loop (`:416+`). Adding `site` to base alone therefore does NOT surface it in slots. This violates the stated parity intent.

**Staging:**

| Stage | Scope | Release | Tracking |
|---|---|---|---|
| **A** | Base-tag `src:site` (text/permalink/image/content/datetime; DT-1; L3a links). THIS PLAN. | v1.9.0 | — |
| **B** | Refactor: derive try_ slot options from base option builders (kill `$base_source_options` duplication; slot-qualify `show_if`; preserve `same`/carry-forward). Prerequisite for ANY base source appearing in slots. | v1.9.x, own PR | **Issue #26** (filed; `enhancement`+`refactor`) |
| **C** | `'site'` slot dispatch arm (template-registry:275 fork) + datetime `option`-object-id sub-fork + `'site'` link-entity. Rides on B. | After A ships (gives a public shipped `src:site` to reference) | hold; file post-A |

**GUARD-RAIL until C lands:** site must NOT be selectable as a try_ slot `src` (it isn't, because B hasn't added it to the slot list). If site were added to the slot dropdown WITHOUT the Stage C dispatch arm, a site slot would fall into the template-registry:275 else-branch → `resolve_id()` (sentinel `0`) → `post_fn(0)` → wrong/empty output. B and C must therefore land together (B makes site appear in slots; C makes it resolve). Do not add `site` to slot options ahead of the dispatch arm.

## Modified files

- ~~`class-source-registry.php`~~ — **no registration in Stage A** (S2: no `Site` class). Registering would pull site into `get_effective_sources()` prematurely (see §New files). Deferred to Stage B/C.

- [includes/tags/base-tags.php](includes/tags/base-tags.php):
  - `bws_base_source_option()` (~line 557) — add `{ value: 'site', label: 'Site' }`.
  - `bws_base_text_callback`, `bws_base_content_callback`, `bws_base_permalink_callback`, `bws_base_image_callback` (lines 725, 797, 898, 932) — add early gate `if ('site' === ($options['src'] ?? '')) return bws_site_resolve_value($tag_name, $options, $instance);` before existing entity-resolve dispatch.
  - Datetime callbacks are SEPARATE functions: `bws_base_datetime_single_callback` (datetime-tags.php:988) and `bws_base_datetime_range_callback`. They do NOT route through `bws_site_resolve_value` (no `use`/`get_option` path) — instead, when `src===site`, call `bws_datetime_single_core('option', bws_base_map_datetime_options($options), $instance)` (and range equivalent). The `'option'` object-id drives the ACF-options read per §Datetime site path (requires the DT-1 `bws_read_field` branch). Then apply the same `bws_wrap_with_link(..., 1, 'site')` tail.
  - New helper `bws_site_resolve_value($tag, $options, $instance)` — used by text/permalink/image/content ONLY (not datetime) — switch on `use`:
    - `tagline` → `get_bloginfo('description')`
    - `title` → `get_bloginfo('name')`
    - `site_url` → `site_url()`
    - `home_url` → `home_url()`
    - `logo` → `(int) get_theme_mod('custom_logo')` attachment ID → `bws_get_attachment_data( $logo_id, $options['as'] ?? 'url', $options['size'] ?? 'full' )` (image-tags.php:80 — the shared ID→output seam both image `_core` fns funnel through; `as:url|id|alt|title|caption|width|height|src` + `size:` all work for free). Empty/no logo → `''` (or route through `bws_handle_media_fallback` for `fallback:` parity — see Q on fallback).
    - `option` → mirror Pro's allowlist gate (empty seed, A2 — see §Context), then `GenerateBlocks_Meta_Handler::get_option($key, true, '')`. Handler does dot-path + array-to-string coercion + blocklist (NOT allowlist — that's our gate). For the `content` callback, pass the raw value through `bws_render_block_content($raw, 'option:'.$key)` instead — that pipeline already runs `do_blocks` + `bws_sanitize_rich_content` (kses-equivalent) internally, so NO separate `wp_kses_post` wrap. (Text/permalink/datetime callbacks use the scalar string directly.)
  - Per-tag `use:` enum builders — add the values per the matrix above with `show_if: src:site` on each site-only entry. Add the `key` option gated by `{ src:site, use:option }` to text/permalink/image/content callbacks' option arrays. (Datetime tags already have a `key` option — just unhide/relabel it for `src:site`; no `use:option` gate there.)

- [docs/tag-reference.md](docs/tag-reference.md) — add §Site Source subsection under §Sources; document the matrix, `use` enum, dot-path support via `Meta_Handler::get_option`, allowlist behavior (reuses `generateblocks_dynamic_tags_allowed_options`), coexistence note vs GB Pro tags.

- [docs/plugin-integration.md](docs/plugin-integration.md) — note `generateblocks_dynamic_tags_allowed_options` filter as the integration hook for exposing custom option keys.

- [CHANGELOG.md](CHANGELOG.md) — entry under `1.9.0`: "Added: `src:site` source for unified site-wide data + WP options across `text`, `permalink`, `image`, `content`, `datetime_single`, `datetime_range` tags. `content + use:option` renders block-stored option values via the `bws_render_block_content` entry shipped in 1.8.0." (No refactor line — the pipeline decomposition already shipped in 1.8.0; do not re-describe it.)

## Content pipeline reuse for `{{content src:site|use:option|key:X}}`

**Prerequisite shipped in 1.8.0 — this is now a call site, not a refactor.**

Site options can hold three flavors:
1. Plain string (`get_option('blogdescription')`) — render as-is.
2. Rich HTML (CKEditor-stored option, WYSIWYG ACF field on options page) — `wpautop` + sanitize.
3. **Block markup** (ACF Extended block-editor field on ACF options page, or any plugin storing serialized blocks in wp_options) — needs `do_blocks()` to execute, plus recursion guard + memory check + inline-style extraction.

All three are handled by the generic entry shipped in v1.8.0:

```php
// includes/helpers/content-helpers.php:318  (delegates to ContentProcessor::render)
bws_render_block_content( string $raw, string $cache_key, array $args = [] ): string
```

`render()` already runs `do_blocks` → `wpautop` → inline-style extract/queue → `bws_sanitize_rich_content` (kses-equivalent), behind the recursion guard + memory-check + fallback path. The stack already keys on a caller-supplied string; `'option:'.$key` is the documented convention (PHPDoc at `content-helpers.php:311`, `class-content-processor.php` docblock).

So `bws_site_resolve_value` for `content + use:option` does:

```php
$raw = GenerateBlocks_Meta_Handler::get_option( $key, true, '' );
return bws_render_block_content( $raw, 'option:' . $key );  // no extra wp_kses_post
```

No pipeline changes. The `option → same option` recursion case (verification 12b) is covered by the existing guard once the `'option:'.$key` cache key is supplied — the key collision IS the guard hit, by design.

This consumes the partial decomposition of issue #3 that 1.8.0 landed; it does **not** close #3 (memory threshold filterable but global-state/altitude concerns remain). CHANGELOG v1.9.0 entry references that 1.8.0 work rather than re-describing it.

## Datetime site path — ACF options-page date fields (PRIMARY use case)

**Route through the ACF field pipeline with object-id `'option'`, NOT `get_option()`.** A date stored as an ACF options-page field retains its `return_format`, recoverable via `get_field_object($key, 'option')`. Generic `get_option($key)` returns the raw stored string with no format metadata → unparseable. So datetime-site is an *ACF-options read*, not a wp_options read.

**The chain is already wired EXCEPT one gap.** Verified against current code:
- `bws_resolve_acf_object_id($instance, 'option')` returns `'option'` — honors explicit string `$post_id` (field-helpers.php:314-315) AND `queryType==='option'` (327-328). ✓
- `bws_parse_combined_date_time('option', ...)`: `$numeric_id = false` (non-numeric), `$acf_object_id = 'option'` → format lookup `bws_get_acf_return_format($key,'option')` → `get_field_object($key,'option')` works. ✓
- `bws_parse_acf_date_value($val, $key, 'option')` → `get_field_object($key,'option')['return_format']` → `createFromFormat` (datetime-helpers.php:424-429). ✓
- Format-output seam (`bws_build_single_format` + `bws_format_single_date_time`) operates on a `DateTime`, source-agnostic. ✓
- **GAP: the VALUE read.** `bws_read_field($key, $instance, 'option', true)` has no `'option'` branch — `is_int`/`is_numeric`/loop/term-archive all miss → `return null` (field-helpers.php:230). The loop-row TYPE_OPTION case never hit this because row values come from the row array (line 209-210), not a `get_field(...,'option')` call. So site-datetime is the first caller that needs an actual `get_field(key,'option')` *value* fetch.

**Decision DT-1 — add an `'option'` value-read branch to `bws_read_field`.** Before the `return null` tail:
```php
if ( 'option' === $post_id && function_exists( 'get_field' ) ) {
    // allowlist-gate $key (same A2 filter as use:option), then:
    return get_field( $key, 'option' );
}
```
Minimal, guarded on a sentinel that currently dead-ends at `null` → zero behavior change for existing callers (text/image/datetime-post all pass int/loop ids). Threads through cleanly: `bws_datetime_single_core('option', $mapped, $instance)` then Just Works — value-read and format-lookup both resolve `'option'` consistently. Rejected DT-2 (dedicated site read bypassing `bws_read_field`) — would duplicate `*_core` orchestration (time-field combination, time-only, range consolidation), divergence risk.

**Allowlist applies here too.** `get_field($key,'option')` reads an ACF options value = same disclosure surface as `get_option`. Gate `$key` through the same A2 `generateblocks_dynamic_tags_allowed_options` filter before the read. Consistent boundary across all three option-read paths (`use:option`, site `linkTo:key`, datetime site). NOTE: ACF field keys are flat (no dot-path), so gate the whole `$key`.

**Site datetime gate (in `bws_base_datetime_single_callback` / `_range_callback`):**
```php
if ( 'site' === ( $options['src'] ?? '' ) ) {
    $mapped = bws_base_map_datetime_options( $options );        // key → date_time_field
    $value  = bws_datetime_single_core( 'option', $mapped, $instance );
    // link-wrap with entity_type 'site', then return (see §Link wrapping)
}
```
`format_type:auto` ("use ACF return format") now MEANINGFUL — the ACF options field has one. No forced-custom fallback needed. `bws_handle_date_time_fallback` (the `fallback` text) works unchanged.

**Output-format fallback chain is already correct — DO NOT bypass it.** `bws_build_single_format` / `bws_build_range_format` (datetime-helpers.php:507, 561) resolve output format by precedence: (1) tag `custom_format` if `format_type:custom` → (2) ACF `combined_format` (the field's return format) → (3) **site `get_option('date_format')` / `get_option('time_format')`** (lines 520-525, 538-544). So the rule "where no field format is retrievable and none supplied in the tag, use the site format" is ALREADY satisfied — for an ACF options field tier (2) fires; for a plain wp_option date string with no ACF field behind it, tier (2) is empty → tier (3) site format. This is a SECOND reason DT-1 (reuse `bws_datetime_single_core` → calls the real format builder) beats DT-2 (duplicated formatting would have to re-implement this chain and could regress it).

**INVARIANT (→ SPEC §V / PHPDoc candidate):** datetime-site output formatting MUST flow through `bws_build_single_format` / `bws_build_range_format`; site-format fallback is their tier-3 behavior and must not be re-implemented independently.

**Open verification (build-time):** confirm `get_field($key,'option')` returns the stored value for a real ACF options-page date field on the test instance, and that `get_field_object($key,'option')` returns `return_format` outside any loop/admin context. Per memory `feedback_runtime_debug_workflow`, instrument + pull to test instance — do not probe live.

## Dispatch flow: `{{text src:site|use:tagline}}`

1. GB parses → `bws_base_text_callback(['src'=>'site','use'=>'tagline'], $block, $instance)`.
2. Early gate: `'site' === $options['src']` → calls `bws_site_resolve_value('text', $options, $instance)`.
3. Switch on `use:tagline` → `get_bloginfo('description')`.
4. `bws_site_resolve_value` mirrors the **specific return tail of the gated callback** — there is no single shared wrap. For text: apply `bws_wrap_with_link($value, $linkTo, $linkKey, $newTab, 1, 'site')` (sentinel id, `'site'` type) then return raw `$value` (text path has no GB `::output()` / `fallback` — consistent with existing text tags). For image: return through `GenerateBlocks_Dynamic_Tag_Callbacks::output()` / `bws_handle_media_fallback` to keep `fallback:` parity. Preview-label fallback (`bws_build_preview_label`) applies on empty in editor as today.

For `{{text src:site|use:option|key:my_settings.colors.primary}}`:
1. Same early gate.
2. Switch on `use:option` → `GenerateBlocks_Meta_Handler::get_option('my_settings.colors.primary', true, '')`.
3. Our gate checks first segment (`my_settings`) against the (empty-by-default) allowlist filter; if allowed, handler does `get_option('my_settings')`, traverses `colors.primary`, coerces scalar to string; else return ''.
4. Return through the same per-callback tail as above (text → link-wrap + raw; image → `::output()`).

## Verification

1. `{{text src:site|use:tagline}}` → renders site tagline.
2. `{{text src:site|use:title}}` → renders site title (matches `get_bloginfo('name')`).
3. `{{text src:site|use:option|key:blogname}}` → **empty** by default (empty allowlist seed, A2). Deliberate divergence from GB Pro `{{option key:blogname}}`; site title is reached via `use:title` instead. (Renders only if a dev adds `blogname` to the filter.)
4. `{{text src:site|use:option|key:any_unfiltered_key}}` → empty string (our allowlist gate; empty seed blocks everything until opted in).
5. Add `add_filter('generateblocks_dynamic_tags_allowed_options', fn($a) => array_merge($a, ['my_setting']));` to functions.php → `{{text src:site|use:option|key:my_setting}}` renders.
6. `{{text src:site|use:option|key:my_array.subkey}}` with a serialized array option → renders nested scalar.
7. `{{permalink src:site|use:site_url}}` → `site_url()` output.
8. `{{permalink src:site|use:home_url}}` → `home_url()` output (distinct from site_url when WP install is in subdirectory).
9. `{{image src:site|use:logo|as:url}}` → custom-logo URL.
10. `{{image src:site|use:logo|as:id}}` → custom-logo attachment ID.
11. `{{image src:site|use:logo|as:alt}}` → logo alt text.
12. `{{content src:site|use:option|key:some_html_option}}` (plain HTML option) → renders sanitized HTML.
12a. `{{content src:site|use:option|key:acfe_block_field_on_options_page}}` → block markup executes via `do_blocks` (verify inner GB block renders, not raw `<!-- wp:... -->` text).
12b. Recursion test: option value contains `{{content src:site|use:option|key:same_key}}` → guard fires on the `'option:same_key'` cache-key collision (`ContentProcessor::can_process`), returns empty (not infinite loop). Distinct keys still bounded by `bws_content_max_recursion_depth` (default 3, filterable as of 1.8.0).
13. `{{datetime_single src:site|key:acf_options_event_date}}` (ACF date field on an ACF options page) → renders, formatted via the field's ACF return format (`get_field_object(key,'option')`). NO `use:option` — `key` is direct. Requires DT-1 branch in `bws_read_field`.
13a. Same with `format_type:custom|custom_format:Y-m-d` → custom format wins (tier 1).
13b. `{{datetime_single src:site|key:plain_wp_option_date}}` where the key is a bare wp_option date string (no ACF field) → parses via `bws_parse_acf_date_value` common-format fallback, formats via **site `date_format`** (tier 3, no ACF format to retrieve, none in tag). Confirms the site-format-fallback requirement.
13c. `{{datetime_range src:site|key:start_opt|end:end_opt}}` (ACF options-page date fields) → range renders with consolidation.
13d. `{{datetime_single src:site|key:not_allowlisted_option}}` → empty (A2 allowlist gate applies to the `get_field(...,'option')` read too).
14. Editor modal: switch `src` to Site → confirm `ref`/`srcTermIn` hide; `use` enum shows only site-applicable values (text/permalink/image/content); datetime shows `key` directly (no `use`); `key` appears only on `use:option` for the `use`-enum tags.
15. Save → reopen modal → all options round-trip without GB silently dropping `key` (registration-strip behavior already handled in plugin).
16. ~~Settings-page tag matrix~~ — N/A. The per-source tag matrix was dropped in 1.6.0; the settings page is now modifier toggles only. `get_ui_group()` is vestigial (consumed nowhere). No matrix verification needed.

## Critical files (Stage A)

- [includes/tags/base-tags.php](includes/tags/base-tags.php) — `bws_base_source_option()` (add `site` value) + text/content/permalink/image callback early gates + new `bws_site_resolve_value`
- [includes/tags/datetime-tags.php](includes/tags/datetime-tags.php#L988) — `bws_base_datetime_single_callback` / `_range_callback` site early gate calling `_core('option', bws_base_map_datetime_options(...))`; reuses CURRENT bridge (no new deprecated-option coupling)
- [includes/helpers/field-helpers.php](includes/helpers/field-helpers.php#L186) — **DT-1**: add `'option'` value-read branch to `bws_read_field` (`get_field($key,'option')`, allowlist-gated) before the `return null` tail
- [includes/helpers/link-helpers.php](includes/helpers/link-helpers.php#L37) — **L3**: add `'site'` entity-type branch to `bws_resolve_link_url` (`site`→`home_url()`; `key`→allowlist-gated `get_option`); add `site` value to `linkTo` dropdown (`bws_get_link_options`)
- [includes/helpers/content-helpers.php](includes/helpers/content-helpers.php#L318) — `bws_render_block_content` entry (call site only; shipped 1.8.0, no changes)
- *(No source classes touched in Stage A — `class-site.php` + registry registration are Stage B/C, decision S2.)*
- [includes/classes/content/class-content-processor.php](includes/classes/content/class-content-processor.php#L161) — `ContentProcessor::render` (reference; the pipeline behind the entry — do not modify)
- [docs/tag-reference.md](docs/tag-reference.md) — §Sources schema owner
- [docs/gb-constraints.md](docs/gb-constraints.md) — confirm no new constraint introduced (none expected; `use`/`key`/`linkTo` already used elsewhere)
- [docs/post-content-processing-reference.md](docs/post-content-processing-reference.md) — cache_key contract already documented (1.8.0); confirm `'option:'.$key` convention covers the site call site, no new content needed
