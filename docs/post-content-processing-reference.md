# Post Content Processing in WordPress Dynamic Tags
## Technical Reference & Lessons Learned

**Context:** BWS Dynamic Tags for GenerateBlocks

> **Historical note.** Earlier sections of this document (now at the bottom under [§Pre-Plugin-Integration History](#pre-plugin-integration-history)) record findings from standalone-script versions before this code was packaged as a plugin. The internal version numbers there (`v1.1.0`–`v1.2.3`) refer to those standalone scripts, **not** the plugin's release versions. Content-rendering inside dynamic tags has been the single most difficult area of the codebase to get right; the history block is kept as a record of approaches tried.
>
> The sections above the history block describe the **current** (plugin v1.8.0) implementation.

---

## Executive Summary

Rendering a post's content from inside a dynamic tag is harder than it looks: nested block rendering, GB query loop setup phases, and cross-post CSS inlining all conspire against a naive `do_blocks()` call. The plugin uses a single primary pipeline with one automatic fallback path for low-memory conditions, plus a recursion-protection stack to cut cycles. This document captures the current shape of that pipeline and the constraints driving it.

---

## Table of Contents

1. [Pipeline overview](#pipeline-overview)
2. [Primary pipeline](#primary-pipeline)
3. [Post-context swap (1.17.0)](#post-context-swap-1170)
4. [Fallback pipeline](#fallback-pipeline)
5. [Recursion protection](#recursion-protection)
6. [Memory check](#memory-check)
7. [Query loop setup phase detection](#query-loop-setup-phase-detection)
8. [Cross-post inline CSS handling](#cross-post-inline-css-handling)
9. [Safe output (post-pipeline)](#safe-output-post-pipeline)
10. [Debug logging](#debug-logging)
11. [Public API summary](#public-api-summary)
12. [Pre-plugin-integration history](#pre-plugin-integration-history)

---

## Pipeline overview

All `content`-template callbacks (base `content`, `term_content` modifier, `try_content` slots, deprecated wrappers that resolve to content) funnel through one helper, which delegates to `\BWS\DynamicTags\Content\ContentProcessor::render()`:

```
bws_process_post_content( $post_id )
   └── get_post_field( 'post_content', $post_id )
   └── ContentProcessor::render( $raw, 'post:' . $post_id )
         ├── recursion guard: cache_key already on stack? → return ''
         ├── depth >= bws_content_max_recursion_depth (3)? → return ''
         ├── memory below bws_content_memory_threshold (0.80)? → render_fallback()
         └── primary path:
               stack push 'post:'.$post_id
               do_blocks()
               wpautop()
               extract_and_queue_inline_styles()
               bws_sanitize_rich_content()
               stack pop
```

The class also exposes a generic `bws_render_block_content( $raw, $cache_key, $args )` entry — use it when rendering raw block markup that isn't a `post_content` fetch (e.g. wp_options-stored markup under a future `src:site`). Cache key prefix convention: `'post:' . $post_id` for post entities, `'option:' . $key` for wp_options entities. The differentiator is `src` (post vs wp_options), not `use`.

Callback sites wrap the helper with two safeties before calling it:

```php
function bws_content_callback( $options, $block, $instance ) {
    // ... resolve $post_id via source ...
    if ( ! $post_id ) {
        return '';
    }

    // Skip during GB query loop setup phase (postId not yet in context).
    if ( bws_is_query_loop_setup_phase( $instance ) ) {
        return '';
    }

    $content = bws_process_post_content( $post_id );
    if ( empty( $content ) ) {
        return '';
    }

    // Strips trunc/case/wpautop/link before GB's output().
    return bws_safe_content_output( $content, $options, $instance );
}
```

There is **no** "processing mode" tag option. Earlier versions exposed Basic/Limited/Full modes; those were removed when the plugin consolidated on a single primary pipeline with automatic fallback.

---

## Primary pipeline

`ContentProcessor::render( string $raw, string $cache_key, array $args = array() ): string`

Located in `includes/classes/content/class-content-processor.php`. Steps in order:

1. **Recursion guard** — `ContentProcessor::can_process( $cache_key )` returns `false` when the key is already on the stack or stack depth ≥ `bws_content_max_recursion_depth` (default 3). Returns `''` if blocked.
2. **Memory check** — `ContentProcessor::has_sufficient_memory()` (usage / limit < `bws_content_memory_threshold`, default 0.80). On failure: delegate to fallback path and return.
3. **Stack push** — `ContentProcessor::start( $cache_key )`.
4. **Empty raw bail** — if `$raw === ''`, pop and return `''`.
5. **`do_blocks()`** — runs GB and other block renderers. Resolves nested dynamic tags and shortcodes via the standard `render_block` filter chain.
6. **`wpautop()`** — paragraph wrapping. Runs *after* `do_blocks()` so block-emitted HTML is intact when paragraph rules apply.
7. **Inline-style extraction** — `extract_and_queue_inline_styles()` pulls any `<style>` elements GB inlined inside content (see [§Cross-post inline CSS handling](#cross-post-inline-css-handling)) and queues them for `wp_footer`.
8. **Sanitize** — `bws_sanitize_rich_content()` runs `wp_kses_post()` with GB's expanded allowed HTML filter temporarily added.
9. **Stack pop** — `ContentProcessor::end( $cache_key )`.

Returns the rendered HTML, or `''` on early exit.

`bws_process_post_content( $post_id )` is a thin wrapper: fetches `post_content` and calls `render()` with `'post:' . $post_id` as the cache key, inside the post-context swap below, and that inside GB's content-source frame for the post (`bws_gb_render_with_content_source()`), so a post GB marked untrusted renders its tags empty here as it does when viewed directly ([#151](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/151)). The procedural API in `content-helpers.php` is preserved for back-compat.

---

## Post-context swap (1.17.0)

`bws_with_post_context( int $post_id, callable $fn )` — `includes/helpers/content-helpers.php`.

Step 5 above (`do_blocks()`) renders the post's own blocks, and the dynamic tags inside them carry no block context. They fall back to the global `$post` / `get_the_ID()` — the **ambient** entity, whichever page the outer tag is rendering on. When the outer read HOPPED (`{{content src:ref|ref:related_staff}}`), that fallback made the target post's inner tags resolve against the viewing page: the hopped post's block STRUCTURE filled with the ambient page's VALUES ([#58](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/58)).

The wrapper swaps the global `$post` to the post being rendered, calls `setup_postdata()`, runs the callable, and restores in a `finally` — the same mechanism a query loop applies per item. Two call sites:

- `bws_process_post_content()` — around `ContentProcessor::render()`, so inner tags resolve against the rendered post.
- `bws_post_excerpt_core()` — around `get_the_excerpt()`, because excerpt generation and its filters read the global post too. The visible symptom there was a read-more link pointing at the ambient page rather than the excerpted post.

Properties worth keeping in mind when touching it:

- **The swap is skipped when the target IS the ambient post.** The callable would see the identical context either way, so the work and the global writes are pure cost. A bare `{{content}}` takes exactly the path it always did.
- **Restore is unconditional** (`finally`) and **by value** — never `wp_reset_postdata()`. That function does not mean "put back what was there": it assigns `$post` from `$wp_query->post` and sets that up, so calling it where there was no ambient post (a REST render, an admin context) leaves the main query's post current instead of leaving the globals empty. Every global `setup_postdata()` writes is captured and restored along with `$post`; the list is in the function's PHPDoc. What a `the_post` listener writes is not restored, except the globals `BWS_THE_POST_LISTENER_GLOBALS` names (WooCommerce's `$product`).
- **A swap that leaked outward** would make ordinary ambient reads return the hopped post's values, which is what `content-test-matrix.md` §CT6 exists to catch.
- **The guard is asked before the swap.** `bws_process_post_content()` calls `ContentProcessor::can_process()` (a pure check — it does not push) and returns `''` early, so a blocked render never pays for a context it will not use. `render()` re-checks; the early call only decides whether to swap.

The recursion guard is otherwise unaffected: it keys on `'post:' . $id`, and the swap changes which post is current, not which key is pushed.

**`bws_render_block_content()` is deliberately NOT wrapped.** It takes raw markup and a `cache_key`, not a post id — its whole point is rendering markup that is not a post's `post_content` (options-stored block markup under `src:site`, for instance), and there is no entity for a context swap to name. A caller that does have a post id and wants the post's own context should call `bws_process_post_content()`, or wrap its own call in `bws_with_post_context()`.

---

## Fallback pipeline

`ContentProcessor::render_fallback( string $raw, array $args = array() ): string`

Used automatically when memory is below threshold at the entry to `render()`. `do_blocks()` is too expensive to run safely, so dynamic tags inside the content go **unresolved** and we approximate styling from raw block JSON instead. Steps:

1. `extract_css_from_block_comments()` — parses `<!-- wp:... { ... } -->` JSON attributes for any `"css"` property and concatenates them.
2. `strip_block_comments()` — removes the `<!-- wp:... -->` and `<!-- /wp:... -->` delimiters, leaving inner HTML.
3. `strip_dynamic_tags()` — removes any unresolved `{{tag ...}}` placeholders (they would render as literal text without `do_blocks()`).
4. `wpautop()`, then `extract_and_queue_inline_styles()` lifts any literal `<style>` element out as the primary pipeline does, then `bws_sanitize_rich_content()`.
5. Queues the extracted CSS via `ContentProcessor::queue_inline_css()` if any was found.

Trade-off: layout is approximate (no block-level rendering), dynamic content inside the post is dropped, but the page still renders rather than crashing on OOM. Step 1 also reads only the `css` attribute, so legacy 1.x blocks (which build CSS from `get_css_data()`) yield none, and the `generateblocks_block_css` filter is not applied ([`gb-constraints.md`](gb-constraints.md#once-the-head-has-printed-gb-inlines-a-blocks-css-once-per-uniqueid)).

Fallback does **not** push the recursion stack — `do_blocks()` is not invoked, so there is no nested rendering to guard.

---

## Recursion protection

The recursion guard is a static stack on `ContentProcessor`. Stack entries are `cache_key` strings (e.g. `'post:42'`).

```php
public static function can_process( string $cache_key ): bool {
    $max = (int) apply_filters( 'bws_content_max_recursion_depth', 3 );
    return ! in_array( $cache_key, self::$stack, true ) && count( self::$stack ) < $max;
}
```

Rules:
- **Block** when the key is already on the stack (circular reference: A → B → A).
- **Block** when the stack is already at the depth limit (`bws_content_max_recursion_depth`, default 3).
- **Allow** in all other cases — including a query loop where each iteration displays its own content (each iteration pushes and pops cleanly).

**Cache key contract.** Callers MUST pick stable, unique keys per logical entity. Collisions defeat the guard. Convention:
- `'post:' . $post_id` for post-content renders.
- `'option:' . $key` for wp_options renders (reserved for v1.9.0 `src:site`).
- `'excerpt:' . $post_id` for an excerpt read, taken through `ContentProcessor::guard( $cache_key, $fn, $blocked )`. An excerpt read can re-enter its own tag without passing through `render()`: a post with no manual excerpt gets one generated by rendering its own blocks, and a `{{content use:excerpt}}` among them reads the excerpt again ([#180](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/180)). `guard()` runs the read under the key, and a refused read returns `''`, which is an empty read. The key is separate from `post:<id>` because the two are different work: a post with a manual excerpt generates nothing, so its own `{{content use:excerpt}}` reads that excerpt without looping, and sharing a key would blank it while the post's content renders. `bws_post_excerpt_core()` is where an excerpt read takes it.

The differentiator is `src`, not `use`: a tag with `src:site` reads from wp_options instead of post meta, regardless of `use` value.

The stack lives for the duration of one request. `ContentProcessor::start()` appends; `end()` removes by value via `array_search` + `array_splice` (not LIFO pop — guards against unbalanced pairings during exception unwinding).

**Internal change in v1.8.0:** the previous `$GLOBALS['bws_content_processing_stack']` was removed. State now lives entirely on the class.

**What the stack does NOT do:** it does not block a post from rendering its own content at the top level. The original "self-reference" check (returning false when `get_the_ID() === $post_id`) was flawed — `setup_postdata()` shifts `get_the_ID()` underneath you, blocking valid query-loop usage. The stack alone is sufficient.

---

## Memory check

`ContentProcessor::has_sufficient_memory(): bool` returns `true` when current usage is below `bws_content_memory_threshold` (default 0.80) of `memory_limit`:

```php
public static function has_sufficient_memory(): bool {
    $limit_str = ini_get( 'memory_limit' );
    if ( '-1' === $limit_str ) {
        return true;
    }
    $limit = wp_convert_hr_to_bytes( $limit_str );
    if ( $limit <= 0 ) {
        return true;
    }
    $threshold = (float) apply_filters( 'bws_content_memory_threshold', 0.80 );
    return ( memory_get_usage( true ) / $limit ) < $threshold;
}
```

`-1` (no limit) and indeterminate limits both pass as "sufficient". Only a positive numeric limit triggers the gate.

Called once at the top of `render()`. There is no per-step recheck — once primary is chosen, it runs to completion. To force the fallback path (e.g. for testing): `add_filter( 'bws_content_memory_threshold', fn() => 0.0 )`.

---

## Query loop setup phase detection

WordPress renders a block's inner blocks before that block's own `render_callback` runs, so a `generateblocks/query` subtree renders once against the **surrounding page** and GB discards the result. `bws_is_query_loop_setup_phase( $instance ): bool` reports that render, and `bws_post_content_core()` returns `''` on it rather than processing the ambient page.

The discarded output costs nothing; the work of producing it does. A `{{content}}` in the setup phase runs the full `bws_process_post_content()` pipeline over the surrounding page and queues whatever inline CSS it extracts into the footer buffer below, which concatenates without dedupe. Measured on GB 2.4.1: a two-row loop on a page carrying one `<style>` queued that CSS twice while contributing zero bytes of visible output (#133).

**What decides it is stated once, in the function's own PHPDoc** (`includes/helpers/content-helpers.php`) — including why the post-id comparison is safe and why the loop-item key cannot answer the question. Don't restate the predicate here; two copies of it is how the original defect survived from 1.1.0 to 1.19.1 unnoticed.

The number of setup renders is **not fixed**: a single loop produces two, and nesting multiplies (a loop inside a loop produced eight across eighteen renders). GB's side of this is `docs/gb-constraints.md` §The query block renders its inner blocks once before it iterates. Pinned by `tools/test/block-context-keys-test.php`.

---

## Cross-post inline CSS handling

When `do_blocks()` runs against a post **other** than the current page's post — e.g., a related-post `content` tag — GB cannot add block CSS to the head (which has already printed), so it inlines a `<style>` element directly before each block's HTML. When GB does this, and why `generateblocks_do_inline_styles` must not be set around `do_blocks()` here: [`gb-constraints.md`](gb-constraints.md#once-the-head-has-printed-gb-inlines-a-blocks-css-once-per-uniqueid).

`wp_kses_post()` then strips the `<style>` tags but leaves the raw CSS text behind, which renders as visible page content. Helpers (all live on `ContentProcessor`; procedural wrappers preserved):

- `ContentProcessor::extract_and_queue_inline_styles( string $content ): string` — regex-extracts `<style>...</style>` blocks from the content string, concatenates their bodies, and hands them to `queue_inline_css()`. Returns content with the `<style>` elements removed.
- `ContentProcessor::queue_inline_css( string $css )` — appends to an internal buffer and (on first call per request) hooks `output_queued_inline_css` to `wp_footer` priority 5.
- `ContentProcessor::output_queued_inline_css()` — emits the accumulated CSS as one `<style id="bws-dynamic-content-inline-css">` element in the footer, then clears the buffer.

Net effect: cross-post rendered content keeps its block styling, but the CSS moves to one consolidated `<style>` element after the page body — out of the content stream where `wp_kses_post()` was eating it.

---

## Safe output (post-pipeline)

GB's `GenerateBlocks_Dynamic_Tag_Callbacks::output()` applies value-shaping options (`trunc`, `case`, `wpautop`, `link`) that are safe for short text but destructive on rich HTML:

- `trunc` — `substr()` cuts mid-tag, breaking HTML.
- `case` — `strtolower()` corrupts HTML attribute syntax and CSS within `<style>` (if any survived sanitize).
- `wpautop` — pipeline already ran it once; second pass shifts whitespace inside block markup.
- `link` — wrapping rendered HTML inside `<a>` produces invalid markup.

`bws_safe_content_output()` strips these four keys from the options array, then hands the value to `bws_gb_tag_output()` — which still reaches GB's pipeline, so the `generateblocks_dynamic_tag_output` filter hook stays available to third parties:

```php
function bws_safe_content_output( $content, $options, $instance ) {
    $safe_options = $options;
    unset( $safe_options['trunc'], $safe_options['case'], $safe_options['wpautop'], $safe_options['link'] );
    return bws_gb_tag_output( $content, $safe_options, $instance );
}
```

The two seams compose rather than stack: this helper decides what would corrupt rich HTML, and `bws_gb_tag_output()` decides what reaches GB at all. Its PHPDoc in `includes/helpers/content-helpers.php` states why the order of the two is immaterial.

Always use this helper for content-template callbacks. Other text-template callbacks (`text`, `title`, etc.) go straight to `bws_gb_tag_output()` without the unsets, since their values are short scalars where GB's standard options are appropriate.

---

## Debug logging

`bws_content_debug( string $message )` is **gated solely** by the `bws_dynamic_tags_benchmark_logging` filter (`bws_benchmark_logging_enabled()`, default off; see [plugin-integration.md §6](plugin-integration.md#6-diagnostic-filters)). `WP_DEBUG` does not activate it.

When enabled, output goes to `error_log()` prefixed `[BWS Content]`.

Benchmark helpers:
- `bws_content_debug_start( $cache_key ): array` — captures `microtime(true)` + `memory_get_usage(true)`; returns empty array when logging disabled.
- `bws_content_debug_end( $cache_key, array $start_data )` — logs `cache_key=K time=Xms mem_delta=±Y stack_depth=D`. Stack depth read from `ContentProcessor::stack_depth()`. No-op when `$start_data` is empty.

`bws_process_post_content()` calls these around the primary pipeline body so per-post timing/memory is logged for benchmarking. Recursion-blocked, OOM-fallback, and empty-content paths are logged via plain `bws_content_debug()` calls.

---

## Public API summary

Procedural API in `includes/helpers/content-helpers.php` (guarded with `function_exists()` for safe re-loads). Most are thin wrappers over `ContentProcessor` (`includes/classes/content/class-content-processor.php`).

| Function | Returns | Purpose |
|---|---|---|
| `bws_render_block_content( $raw, $cache_key, $args = [] )` | `string` | **(new, v1.8.0)** Generic render entry. Use when content isn't a `post_content` fetch (e.g. wp_options under future `src:site`). Stack keys on `$cache_key`. |
| `bws_process_post_content( $post_id, $args = [] )` | `string` | Primary entry for post-content. Fetches raw and calls `ContentProcessor::render( $raw, 'post:'.$post_id, $args )` inside `bws_with_post_context()`, inside GB's content-source frame for the post. Auto-fallback on low memory. |
| `bws_with_post_context( $post_id, $fn )` | `mixed` | **(new, v1.17.0)** Runs `$fn` with the global `$post` swapped to `$post_id`, restored in a `finally`. Skipped when the target is already ambient. See [§Post-context swap](#post-context-swap-1170). |
| `bws_is_query_loop_setup_phase( $instance )` | `bool` | Detect parent-page-context calls during GB query loop setup. |
| `bws_safe_content_output( $content, $options, $instance )` | `string` | Final output stage; strips destructive GB options before `output()`. |
| `bws_queue_inline_css( $id, $css )` | `void` | **(v1.17.0)** Queue STATIC, plugin-authored CSS keyed by a stable id; each id prints at most once, in its own `<style id="…">` at `wp_footer:5`. A DIFFERENT sink from the content queue, where `ContentProcessor` collects every `<style>` harvested from processed post content and prints it, concatenated without dedupe, into one `<style id="bws-dynamic-content-inline-css">` at `wp_footer:5`. The content queue has no procedural wrapper; the class drives it itself. |
| `bws_sanitize_rich_content( $content )` | `string` | `wp_kses_post` with GB's expanded allowed HTML temporarily filtered. |
| `bws_content_debug( $message )` | `void` | Gated by benchmark-logging admin toggle. |
| `bws_content_debug_start( $cache_key )` | `array` | Capture timing/memory baseline. |
| `bws_content_debug_end( $cache_key, $start )` | `void` | Log delta. Stack depth read from `ContentProcessor::stack_depth()`. |

### Filters (new in v1.8.0)

| Filter | Default | Purpose |
|---|---|---|
| `bws_content_memory_threshold` | `0.80` | Memory fraction (0.0–1.0) below which the primary path runs. |
| `bws_content_max_recursion_depth` | `3` | Maximum stack depth before further pushes are blocked. |

### Class-level static methods

`\BWS\DynamicTags\Content\ContentProcessor` exposes `render`, `render_fallback`, `can_process`, `start`, `end`, `has_sufficient_memory`, `stack_depth`, `queue_inline_css`, `output_queued_inline_css`, `extract_and_queue_inline_styles`, `strip_block_comments`, `extract_css_from_block_comments`, `strip_dynamic_tags`. Procedural wrappers above mirror the equivalents.

---

## Pre-plugin-integration history

> **Caveat.** Everything below this point describes the **standalone-script** era (versions internally numbered v1.1.0–v1.2.3) before the code was packaged as a plugin. Several mechanisms documented here — three-tier Basic/Limited/Full modes, Query Monitor auto-downgrade, the `processing_level` tag option, the self-reference recursion check — were **removed** when consolidating the pipeline. Kept as record of approaches tried and discoveries that still inform the current design.

### Core technical discoveries (still applicable)

#### 1. Block instance is an object, not an array

GenerateBlocks passes `$instance` as a `WP_Block` object:

```php
// WRONG - Fatal error
$post_id = $instance['context']['postId'];

// CORRECT
$post_id = $instance->context['postId'];
```

#### 2. The `do_blocks()` double-processing problem

Calling `do_blocks()` on content already being rendered by a parent block context triggers duplicate tag evaluations and apparent recursion. The stack guard plus the query-loop-setup-phase check together cover this — there is no longer a separate "limited mode" that skips `do_blocks()`.

#### 3. Query loop renders multiple times

WP query loops render their template 3+ times: setup phases (parent context) + actual iterations (loop item context). Setup phases must be detected and skipped — see [§Query loop setup phase detection](#query-loop-setup-phase-detection) above for the current implementation.

#### 4. `WP_Block` context shape

```
WP_Block {
    name: string              // e.g., 'generateblocks/text'
    parsed_block: array       // Raw block data
    context: array {
        // GB namespaces every key it provides. A bare spelling of one of these is
        // not an error -- isset() just answers false forever. See #133.
        'generateblocks/queryId'   : string|null  // present ONLY in a query block's
                                                  // discarded pre-render; the looper
                                                  // drops it for real iterations
        'generateblocks/queryType' : string|null  // 'WP_Query', 'post_meta', ...
        'generateblocks/loopItem'  : mixed|null   // set per iteration by the looper
        'postId'                   : int|null     // WP core key, bare by convention
    }
    inner_blocks: array
}
```

### Removed mechanisms

**Three-tier processing modes** (Basic / Limited / Full) — gone. The single primary pipeline now does what "Limited" did (skip the full `the_content` filter chain, run `do_blocks` + `wpautop` only). The fallback pipeline replaced "Basic". "Full" (running the entire `the_content` filter stack) was dropped: it triggered OOM too often and the filters that mattered for rendering were already covered by `do_blocks`.

**Query Monitor auto-downgrade** — gone. QM detection added noise without preventing the issues it was meant to mitigate; once shortcode processing moved inside `do_blocks` via standard filters, the QM-specific edge case stopped mattering.

**`processing_level` tag option** — gone. There is no per-tag mode selector now; all callers go through `bws_process_post_content()`.

**Shortcode processing toggle** — gone. Shortcodes inside block content are handled by `do_blocks()` via the `render_block` filter chain, which is the WordPress-standard path. The standalone version had its own `do_shortcode()` call gated by an option; that was removed.

**Self-reference recursion check** (`get_the_ID() === $post_id` while stack non-empty) — gone. `setup_postdata()` reassigns `get_the_ID()` mid-loop, causing this check to false-positive on legitimate query-loop usage. The stack-membership check alone is sufficient and correct.

### Standalone-era version log

`v1.2.3` — Query loop setup-phase detection added. Replaced ad-hoc context comparisons with a single helper.

`v1.2.2` — Removed flawed self-reference recursion check. Stack-only guard.

`v1.2.1` — Fixed `$instance` array vs object access errors.

`v1.2.0` — Three-tier processing modes (Basic/Limited/Full), Query Monitor detection, memory thresholding for mode selection. **Removed** during plugin integration; superseded by single-pipeline-plus-fallback.

`v1.1.0` — Initial standalone implementation. Basic/Limited/Full modes, stack recursion protection, length truncation.

### Pitfalls that still bite

- **`$instance` is an object.** Property access (`->`) not array access (`[]`).
- **Don't call `do_blocks()` outside the stack guard.** Call via `bws_process_post_content()` (or `bws_render_block_content()`), which gates internally.
- **Don't skip the query-loop-setup check.** Callers that resolve `$post_id` from `$instance->context['postId']` get wrong content during setup phases without it.
- **Don't pipe content through GB's `output()` directly.** Use `bws_safe_content_output()` — `trunc`/`case`/`wpautop`/`link` corrupt rich HTML.
- **Cross-post `do_blocks` inlines `<style>`.** `wp_kses_post` strips the tags but leaves CSS visible. The pipeline's `ContentProcessor::extract_and_queue_inline_styles()` step handles this, so render through `bws_process_post_content()` / `bws_render_block_content()` rather than calling `do_blocks()` yourself.
- **A raw `do_blocks()` of a post's stored content gets no GB source frame.** GB's taint check then never sees that post, and its tags resolve under the host page's frame. `bws_process_post_content()` declares the post; a new renderer of a post's content goes through it, or through `bws_gb_render_with_content_source()`.
