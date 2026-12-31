# Query-loop test matrix (QL-rows)

Integration rows for tags rendered **inside a query loop whose items are not plain post objects** — a loop over terms, a loop over users and a loop over WooCommerce products, all supplied by the co-resident query extension the blueprint declares required (`tools/fixtures/core-structures/env-versions.php`), plus (§QLP2) the ordinary `WP_Query` control that hands the looper real `WP_Post` objects. The QL rows live on `/matrix-loops/` and the §QLP rows on `/matrix-products/`, both as visible GB blocks; see [`docs/testbed.md`](../../docs/testbed.md) for reseeding and the cache bust.

Named for the PROPERTY under test rather than a tag family (precedent:
[`limit-default-test-matrix.md`](limit-default-test-matrix.md)) — the finding is about the loop,
and the same wrongness reaches `{{title}}` and `{{permalink}}` alike.

**These rows cannot be run through `bws render-tag`.** Its `--loop-item` flag fakes a post query
only, so a term or user loop is not producible at any flag combination; a real block render is
the only instrument that reaches them. Rows are grouped by loop shape. Inside a group the
three-read trio keeps its positions (bare, explicit source, the extension's own tag) — that
adjacency is what makes the failure legible — and any further rows follow in
[`tag-reference.md`](../../docs/tag-reference.md) Catalog order.

**Staging pattern = expected-fail → flip on ship** (precedent:
[`context-test-matrix.md`](context-test-matrix.md) C-rows). The bare-tag rows recorded the WRONG
output as the pinned baseline, and the page snapshot
(`tools/test/snapshots/page-matrix-loops.html`) held those leaked values on purpose, so the fix's
diff was proof rather than assertion. **Flipped 2026-08-26**, measured through a real block
render on `/matrix-loops/`; every Expected column below now states the shipped value.

**Why the bare tag WAS wrong.** The extension supplies the loop item's id through
`generateblocks_dynamic_tag_id`, and GB passes that filter no fallback type — so a term id or a
user id overrode our POST fallback and the tag read whatever post carried that number. Term ids
and post ids collide constantly. Ours was the consuming half; the filter is theirs and it cannot
discriminate.

**What replaced it.** A bare tag inside a query loop now resolves the loop ITEM's own entity,
and an item shape nothing recognizes resolves to NOTHING instead of falling through to the
surrounding page. **What decides which entity an item is, is owned by `bws_classify_loop_item()`'s
PHPDoc** (`includes/helpers/field-helpers.php`) and stated nowhere else, this file included.

**These rows do not measure that rule, and reading them as if they did is the trap.** Every QL
row below runs under a real `queryType` string, so a recognizer keyed on the vendor's string
instead of on the item would pass all of them identically. What the rows measure is that the
LOOP'S OWN ENTITY is what each tag reads, on this site, with these extensions. The rule itself is
pinned WP-free in [`loop-item-classify-test.php`](loop-item-classify-test.php) — §C1–§C5 drive
the shapes directly and never mention a query type — and the mapping from a recognized kind onto
a source kind is pinned in [`traversal-pipeline-test.php`](traversal-pipeline-test.php)'s `#123`
section.

**The refusal has no row here, and cannot have one.** Producing an unrecognized item shape needs
a query type no plugin on the reference site supplies, so there is nothing to seed. Add a row
here the day the fixture site gains a loop type whose items are neither posts, terms, users nor
repeater rows. **WooCommerce product loops are that shape already, and they are the accepted cost of
the refusal rather than a future case** — `docs/future-work.md` FW-100 carries the measured item
shape and what a fixture for it would need.

**One consequence of the recognition is NOT reachable from this page, and that is why it went unnoticed for a pass.** A term or user item makes `in_loop` true with no post behind it, and the render sites that skipped their own "no entity" bail on that flag reached a post-meta read which could not serve it; that read then fell to the field read's term-archive fallback and returned the SURROUNDING archive's meta. Reproducing it needed a non-post loop rendered on a term archive at once, and no fixture page is an archive. Measured through `do_blocks()`/`replace_tags()` on `/department/support/` instead (2026-08-26): a USER loop returned `October 5, 2030` — that department's `event_date` — from `{{datetime_single key:event_date}}`. Since #175 no render site skips that bail at all: a field read with no id reads nothing whatever the item is, pinned in `loop-item-classify-test.php` §C8.

Baselines captured 2026-08-25, flipped 2026-08-26, against GenerateBlocks 2.4.1 / GB Pro 2.7.0 /
GB Query Enhancements 1.3.0 (the set `env-versions.php` records).

**§QL4 and §QL5 are a second axis, added 2026-09-04: loops NESTED inside loops.** Every group above stands on its own, so what they measure is a loop item; those two measure what a loop item's context does to the loop inside it. They were not staged expected-fail — both directions were already correct when the rows were written, and the rows exist to keep them that way.

## QL1 — a query loop over TERMS

Two loops, because the leak had two appearances. The first is over the default `category` term,
where the collision is guaranteed by WordPress itself (Uncategorized is term 1, "Hello world!" is
post 1 on every install), so the leaked read printed a real title from the wrong entity. The
second is over the blueprint's `department` terms, whose ids no post carries — the same leak
landing on nothing. A reader saw an unrelated value in one and an empty row in the other; they
are one defect and they flipped together.

The three reads in the first group AGREED through 1.20.0-pre, and that agreement was the
assertion: a bare tag, an explicit source and the extension's own tag all named the same term. A
row disagreeing with its neighbours was the leak returning. **QL1.2 stopped agreeing in 1.20.0
(FW-39, v20) — see its own row below**, a measured and deliberate consequence of `term` becoming a
DECLARING root, not a regression of this group's own mechanism.

| # | Tag (on `/matrix-loops/`) | Expected | Status |
|---|---|---|---|
| QL1.1 | `{{title}}`, inside the `category` loop | `Uncategorized` — the loop's own term. Was `Hello world!`, the post sharing the term id | **PASS** |
| QL1.2 | `{{title src:term}}`, same loop | **EMPTY since 1.20.0** (FW-39, D8) — was `Uncategorized` through 1.20.0-pre. `term` now DECLARES a root argument, and an explicit `src:term` with none REFUSES at the factory seam before `TaxonomyTerm::resolve_id()` (the loop-aware call that used to answer this) is ever reached — the same refusal a hand-typed, argument-less ROOT gets, because the wire cannot tell the two intents apart. See CONTEXT.md I15's fifth shape and `fold-test-matrix.md` §F20.3 | **PASS** |
| QL1.3 | `{{term_archive_url}}`, same loop | `https://<site>/category/uncategorized/` — the extension's own term tag, correct throughout. Its ARCHIVE URL tag and not its title tag: we register a `term_title` of our own, so that name is a registration collision (spec D4) and which plugin answers depends on load order. This row shows a third-party read landing on the loop's term, not whose registration won | **PASS** |
| QL1.4 | `{{title}}`, inside the `department` loop | `Sales`, `Support`, `Warehouse` — the loop's own terms. Was **EMPTY**: the same leak with no post carrying the id (6/7/8 on the reference site) | **PASS** |
| QL1.4b | `{{term_archive_url}}`, same loop | The loop's own archive URLs — the non-vacuity control for QL1.4. Switched from `{{title src:term}}` in 1.20.0 (v20): that read is QL1.2's own now-empty shape and can no longer distinguish "the loop didn't run" from "the loop ran and this root refused", so the extension's independently-proven tag (QL1.3's mechanism) took over the role | **PASS** |

## QL2 — a query loop over USERS

The same mechanism, second item shape, and the rows sit in the same three positions so the two
groups read as one finding. Two author-role fixture users, ordered by display name.

**This group has two reads where QL1 has three, and QL2.2 is a row that says so.** There is no
explicit user source TOKEN — until this fix, user entities were reachable only ambiently, on an
author archive (`context-test-matrix.md` C3) — so QL1.2's middle read still cannot be written
here. The absence was the finding: QL2.1 is what makes a user readable inside a loop at all, and
a user query loop is therefore the plugin's first NON-ambient user source.

| # | Tag (on `/matrix-loops/`) | Expected | Status |
|---|---|---|---|
| QL2.1 | `{{title}}` | `Fixture Author`, `Other Author` — the loop's own users. Was `Sample Page` for the first user and EMPTY for the second, the posts sharing the user ids | **PASS** |
| QL2.2 | *(no tag — a stated absence)* | The row prints its label and nothing else. It is prose on the page for the same reason it is a row here: a group with one read missing looks like a group with a broken row | n/a |
| QL2.3 | `{{user_display_name}}` | `Fixture Author`, `Other Author` — the extension's own user tag, correct throughout, and now the agreement control for QL2.1 | **PASS** |
| QL2.4 | `{{permalink}}` | **EMPTY**, for both users — the one row that did NOT become correct, only honest. The loop's user IS recognized; a user has no permalink of ours to give, which is a deferred author analog reached by a new route rather than a regression. Was the permalink of the post sharing the user id | **PASS** |

## QL3 — a preserved zero in a term loop (not the leak)

Rides this page because it needs a term query loop and nothing else in the blueprint has one. It
is deliberately not in the leak groups: a reader should not have to decide whether a zero is the
leak.

`{{term_count}}` on an empty term returns a bare `'0'` and reaches the falsy-replacement guard in
[`includes/hooks.php`](../../includes/hooks.php) — the fourth tag not ours measured doing so,
and the last of the four to be pinned. What that guard applies to is decided at the guard; this
section neither states nor extends it.

The loop runs with `hide_empty` OFF, which is what reaches the unstaffed `Workshop` term at all,
and the staffed departments loop with it as the non-vacuity control. A zero beside real counts is
the guard working; a column of nothing is a loop that did not run.

| # | Tag (on `/matrix-loops/`) | Expected | Status |
|---|---|---|---|
| QL3.1 | `{{title src:term}}` | **EMPTY since 1.20.0** (FW-39, D8) — was `Sales`, `Support`, `Warehouse`, `Workshop` (the identity for the count beside each) through 1.20.0-pre. Same cause as QL1.2: `term` now declares a root argument, so this argument-less `src:term` REFUSES at the factory seam. Left unfixed rather than given QL1.4b's `{{term_archive_url}}` fix: TRIED, and it does not carry over because this is the SECOND `department`-taxonomy term loop on the page and GBQE's own tag needs a `taxonomy` key its loop item does not carry here — a discovered, unexplained GBQE gap on a second same-taxonomy loop, not a D8 consequence. The row is split (label/tag) so it stays visible with nothing after the colon, rather than vanishing whole; QL3.2's own counts remain the non-vacuity control, though a tied count (6, 6) can no longer say which department it belongs to | **PASS** |
| QL3.2 | `{{term_count}}` | real counts for the three staffed departments (the blueprint's own posts only: Sales 5, Support 5, Warehouse 3, because the fixture rewrites the count on this page), then `0` for `Workshop`, which is assigned to no post. The zero survives GB's block-kill only because of the guard; without it the whole row disappears | **PASS** |

## QL4 — a POST query nested inside a TERM query loop

The factory's precedence is already pinned without a site: `traversal-pipeline-test.php`'s `V1 loop item wins over ambient term` drives the same branch with injected signals. What that harness cannot reach is what WordPress and GB actually PUT in `$instance->context` when loops nest — block context is inherited, and the co-resident extension plants `termId` plus a post-shaped `postId` on every term item ([`coresident/gb-query-enhancements.md`](../../docs/coresident/gb-query-enhancements.md#it-resolves-current-in-nested-queries-and-plants-postid)). These rows are that composition, and only a real block render produces it.

The inner query selects on the extension's `current` token in a `tax_query` clause, which the extension substitutes from the outer row's `termId`. That substitution rides `generateblocks_query_wp_query_args`, which GB skips entirely under `inheritQuery` — neither block here sets that attribute, and one gaining it would empty these rows rather than fail them ([`gb-constraints.md`](../../docs/gb-constraints.md#inheritquery-replaces-the-blocks-own-query-and-takes-every-query-args-filter-with-it)).

**The corpus is the #85 contrast pair, and the CROSSING is the assertion.** Fixture Root Entity carries Sales alone, Fixture Ref Target carries Warehouse alone, so no expected value on this page repeats. A nested read that resolved its container therefore prints THE SAME VALUE TWICE, which is visible; a corpus of equal values would pass whichever entity the inner loop resolved. `manifest.php`'s `post_terms` carries the note saying so.

| # | Tag (on `/matrix-loops/`) | Expected | Status |
|---|---|---|---|
| QL4.1 | `{{title}}`, in the OUTER term item beside the nested query | `Sales`, `Warehouse` — the outer loop ran, and nesting did not move its own reads | **PASS** |
| QL4.2 | `{{title}}`, inside the INNER post loop | `Fixture Root Entity` under Sales, `Fixture Ref Target` under Warehouse — the inner loop's own item. The outer department name here would be the inherited-context leak | **PASS** |

## QL5 — a TERM query nested inside a POST query loop

Not QL4 inverted for symmetry's sake: the threat is a different one. The outer post loop has called `the_post()`, so `get_the_ID()` inside the inner term loop returns a REAL, PLAUSIBLE post. QL4's container is a term, which no post-shaped fallback can answer with — so a regression there prints something obviously wrong, while a regression here prints a staff name where a department belongs and looks like working output. That is the [I15] shape, and it is why both directions are pinned rather than one.

The inner query selects with the extension's `current` token in `object_ids`, resolved from `postId` context — the mirror of QL4's `tax_query` substitution, and the only other place the token is exercised by any fixture.

The outer loop is restricted by `post_name`, not by id: the ids are whatever the seed produced, the names are the blueprint's. Same rule as QL1.1's slug restriction and for the same reason.

| # | Tag (on `/matrix-loops/`) | Expected | Status |
|---|---|---|---|
| QL5.1 | `{{title}}`, in the OUTER post item beside the nested query | `Fixture Ref Target`, `Fixture Root Entity` — the non-vacuity control, and why the inner values below are crossed against QL4's rather than repeated | **PASS** |
| QL5.2 | `{{title}}`, inside the INNER term loop | `Warehouse` under Fixture Ref Target, `Sales` under Fixture Root Entity — the inner loop's own term. The outer staff name here would be the live `get_the_ID()` fallback winning | **PASS** |

## QL6 — a SPELLED source inside a POST query loop

A tag that names its own source must not be answered by the loop item. The rows are the visible halves of [`datetime-test-matrix.md`](datetime-test-matrix.md) §D5.8 and §D5.9, which own the expectations. QL6.2 is on `/matrix-repeaters/`, the one page with a repeater loop to itself.

| # | Tag | Expected | Status |
|---|---|---|---|
| QL6.1 | `{{datetime_single src:site\|key:org_party_datetime}}`, in a staff post loop on `/matrix-loops/` | see §D5.8 | **PASS** |
| QL6.2 | the same tag, in a `duty_roster` repeater loop on `/matrix-repeaters/` | see §D5.9 | **PASS** |

## QL7 — a source chain that reaches NOTHING inside a POST query loop (#175)

A chain the wire spells and that finds nothing prints the fallback, or nothing, and never the looped post's own field ([I15]). The loop is over Jane Partner and Tom Associate. Tom reports to Jane and Jane reports to no one, so `refs,reports_to` is empty on Jane's row, and a leak prints Jane's own number there, which is the same text Tom's row correctly shows. Tom carries the only staff `feature_image`, and the second-degree chain `refs,reports_to;refs,reports_to` is empty on both rows, so a leaked image is Tom's own photo on his row.

Before the fix (measured 2026-12-01 through `render-tag --loop-item=` on Tom): `{{content}}` and `try_content` printed the item's own `main_line`, a stated fallback did not print, and `{{image}}` and `try_image` printed the item's own photo URL. `{{text}}` and the datetime tags printed nothing; they are not where the leak was.

| # | Tag (on `/matrix-loops/`; `M` = `src:refs,reports_to\|use:key\|key:main_line`, `I` = `src:refs,reports_to;refs,reports_to\|use:key\|key:feature_image\|as:url`) | Expected | Status |
|---|---|---|---|
| QL7.1 | `{{title}}` | `Jane Partner`, then `Tom Associate`: the control | **PASS** |
| QL7.2 | `{{content M}}` | EMPTY under Jane, `(555) 200-3000` under Tom. Before: `(555) 200-3000` under both | **PASS** |
| QL7.3 | `{{content M\|fallback:(no manager)}}` | `(no manager)` under Jane, `(555) 200-3000` under Tom | **PASS** |
| QL7.4 | `{{image I}}` | EMPTY on both. Before: Tom's photo URL under Tom | **PASS** |
| QL7.5 | `{{try_content M}}` | as QL7.2 | **PASS** |
| QL7.6 | `{{try_image I}}` | as QL7.4 | **PASS** |
| QL7.7 | `{{text M}}` | EMPTY under Jane, `(555) 200-3000` under Tom: the control that never leaked | **PASS** |

## QLP — a query loop over WooCommerce PRODUCTS: the object-shaped item that names a post (FW-100)

The third item shape. It was the first one recognition REFUSED — every group above ended with our tag reading the loop's own entity and this one ended with it reading nothing, because a product record satisfied no arm of the recognizer — and the rows were seeded against that refusal ON PURPOSE, the same staging pattern the QL groups used one recognition rule earlier. **1.20.0 shipped the rule and QLP1.1/QLP1.2 flipped from empty to the product's name and permalink** (measured 2026-09-14 against the v21 snapshot baseline). That flip is what the change was measured by; what decides whether an item is recognized is owned by `bws_classify_loop_item()`'s PHPDoc and is not restated here.

**This group lives on `/matrix-products/`, not on `/matrix-loops/`.** WooCommerce's chrome was already in the snapshot baseline when these rows landed, so a new page added a snapshot file and moved none of the existing ones; and QL3's own note records an unexplained GBQE gap that appears on a SECOND loop of the same kind on one page, which a fourth loop beside three others would have been measuring alongside its own subject. `manifest.php`'s `page-matrix-products` entry carries both reasons.

**The item shape, MEASURED end to end 2026-09-14** (a real `WooCommerce_Query` loop on `/matrix-products/`, read through `gb_query_enhancements_wc_loop_item_context` — not off the extension's source, which is all any earlier record rested on). The item is a plain `stdClass` carrying 26 keys: `id`, `name`, `slug`, `type`, `permalink`, `price_html`, `regular_price`, `sale_price`, `sku`, `stock_status`, `stock_quantity`, `average_rating`, `review_count`, `image_id`, `gallery_image_ids`, `add_to_cart_url`, `add_to_cart_text`, `short_description`, `on_sale`, `featured`, `weight`, `length`, `width`, `height`, `categories`, `tags`. The keys the shipped rule reads are three of those — `id`, `slug` and `permalink` — and it reads none of them as WooCommerce's or the extension's: [`docs/coresident/gb-query-enhancements.md`](../../docs/coresident/gb-query-enhancements.md) owns the measured record, and the rule that consumes it owns its own axis.

**These rows do not measure the recognition rule, and reading them as if they did is the QL trap restated.** The loop runs under the extension's real `queryType` string (`WooCommerce`), so a recognizer keyed on that string instead of on the item's shape would pass every row below and look correct. What the rows measure is the user-visible consequence; the pure pins in [`loop-item-classify-test.php`](loop-item-classify-test.php) §C9 are what hold the rule itself, and they run with neither WordPress nor WooCommerce present.

**Two non-vacuity rows, from two different vendors**, kept after the flip rather than retired with it: QLP1.3 proves the query returned products and QLP1.4 proves the loop iterated over them, which is still what separates "our rows went empty" from "the loop stopped running" — now the regression direction rather than the expectation.

| # | Tag (on `/matrix-products/`) | Expected | Status |
|---|---|---|---|
| QLP1.1 | `{{title}}` | `Adjustable Desk Riser`, `Cable Management Kit`, `Workshop Tool Chest` (matching QLP1.3's order) — the row the page exists for. EMPTY here is the FW-100 regression returning: it was empty through 1.19.x, and the flip against that baseline is what 1.20.0 was measured by | **PASS (flipped 1.20.0)** |
| QLP1.2 | `{{permalink}}` | `/product/adjustable-desk-riser/`, `/product/cable-management-kit/`, `/product/workshop-tool-chest/` — the same read on a URL. Kept beside QLP1.1 because it separates a product from the USER shape: QL2.4 is empty PERMANENTLY (a user has no permalink of ours to give), while a product IS a post and has one | **PASS (flipped 1.20.0)** |
| QLP1.3 | `{{product_sku}}` | `BWSFX-DR-01`, `BWSFX-CM-02`, `BWSFX-TC-03` — the extension's own product tag, and the identity for the two rows above. This row present with QLP1.1 absent is the refusal back; this row absent too is a loop that never ran | **PASS** |
| QLP1.4 | `{{loop_index}}` | `1`, `2`, `3` — GB's own loop index. Not redundant with QLP1.3: that one proves the query returned products, this proves the looper's inner block rendered per item | **PASS** |

**QLP2 is the SAME three products through an ordinary post query**, and it is the control QLP1 cannot be for itself. Its items are `WP_Post` objects, a shape recognized since 1.19.0 and untouched by this work, so these rows rendered before QLP1's did and must keep rendering after. Reading QLP1 alone cannot separate a working recognizer from a working query extension; the pair can. It is also user story 11 stated as a measurement — the choice of query type is not a hidden capability switch.

| # | Tag (on `/matrix-products/`) | Expected | Status |
|---|---|---|---|
| QLP2.1 | `{{title}}` under `WP_Query` + `post_type=product` | the same three names in the same order as QLP1.1. A DISAGREEMENT between the two groups is the finding: a recognizer answering one route and not the other | **PASS (1.20.0)** |
| QLP2.2 | `{{permalink}}` | the same three permalinks as QLP1.2 | **PASS (1.20.0)** |
| QLP2.3 | `{{loop_index}}` | `1`, `2`, `3`. The extension's own product tag is deliberately NOT repeated here — this is not its query, and a row of its that went empty would say nothing about either side | **PASS (1.20.0)** |

**A product OUTSIDE a loop is not here.** Those rows are ambient rather than loop-shaped and live in [`context-test-matrix.md`](context-test-matrix.md) §C-PROD, on the product's own page.

## CW — a row of core's Terms Query or Query Loop (#223, #224)

Core passes a row as `termId`/`taxonomy` or `postId`, not as a loop item, so these loops are read by their own route. **What decides which row a tag reads is owned by `bws_core_loop_row()`'s PHPDoc** (`includes/helpers/enclosing-loops.php`), and the rule is pinned WP-free in [`loop-item-classify-test.php`](loop-item-classify-test.php) §C11. The rule was also run with GB Query Enhancements deactivated (2026-12-31): `/matrix-core-loops/` and all seven context pages matched their baselines. Before the fix, rows printing the archive's heading were measured on term, author, search, post type archive, date, and home pages too. The editor was looked at the same day: Terms Query rows preview the edited post or the surrounding loop's post, and Query Loop rows preview their own. CW1 to CW4 are on `/matrix-core-loops/`; CW5 to CW7 are on the query-context element, so each prints on all seven context pages. Every row prints `{{title}}` unless it says otherwise. "Without the fix" was measured 2026-12-31 by rendering the same pages with `includes/` stashed.

| # | Row | Expected | Without the fix |
|---|---|---|---|
| CW1.1 | Terms Query row, Sales then Support | the row's department | the page title |
| CW1.2 | `{{permalink}}` | the row's department URL | the page URL |
| CW1.3 | `{{content fallback:No description}}` | the Sales description; `No description` on Support | empty |
| CW1.4 | `{{text src:terms,department\|use:title\|fallback:none here}}` | `none here` | `none here` |
| CW1.5 | in a nested container | the row's department | the page title |
| CW1.6 | in an enabled core Paragraph (no visible block: it is that Paragraph, on `/matrix-core-loops/`) | the row's department | the page title |
| CW2.1 | Query Loop inside Terms Query | the lead post | the lead post |
| CW2.2 | after that loop ends | `Sales` | the page title |
| CW2.3 | Terms Query inside Query Loop | `Sales` | the lead post |
| CW2.4 | after that loop ends | the lead post | the lead post |
| CW3.1 | GB loop inside Terms Query | the lead post | the lead post |
| CW3.2 | after that loop ends | `Sales` | the page title |
| CW3.3 | Terms Query inside GB loop | `Sales` | the lead post |
| CW3.4 | after that loop ends | the lead post | the lead post |
| CW3.5 | GB loop inside Query Loop | the post meta matrix page | the same |
| CW3.6 | after that loop ends | the lead post | the same |
| CW3.7 | Query Loop inside GB loop | the lead post | the same |
| CW3.8 | after that loop ends | the post meta matrix page | the same |
| CW4.1 | Query Loop listing the page being viewed, inside a Terms Query | the page title | the page title |
| CW4.2 | WooCommerce product loop inside a Terms Query | the product title | the same |
| CW5 | Query Loop row on a context page | the lead post | the context's own heading (measured on the 404) |
| CW6 | `{{post_title}}` there, the control | the lead post | the lead post |
| CW7 | Terms Query row on a context page | `Support` | the context's own heading (measured on the 404) |

The rows that already passed without the fix are there to catch the fix claiming too much.

## LR — a GB Pro REPEATER loop: the row is a source with field definitions (FW-194)

A tag in a GB Pro `post_meta` or `option` query loop cannot tell from the item where its row lives. The plugin records the loop's repeater, parent and field definition while its items render (`includes/helpers/enclosing-loops.php`), and a bare tag in a row reads a `meta_row` source carrying the same `fields` a `src:rows,…` chain row carries. What that buys is visible on DATE sub-fields: the field's return format reaches the parse and the display, so a `d/m/Y` value is read as day-first and shown as itself. Before, the format was unknown, a day-first value of day 12 or less parsed month-first, and the date printed in the default format.

**This group lives on `/matrix-loop-rows/`**, with its own two `team_members` rows (values distinct from `/matrix-post-meta/`'s, so a loop resolving the wrong parent prints the other page's dates) and the options-page repeater `org_holidays`. Each item renders several rows; the Expected column lists what each loop item prints, in order. The "before" outputs were MEASURED 2026-12-01 by rendering the same page with the pre-FW-194 code (GB 2.5.1, Pro 2.8.0, ACF Pro 6.8.11, GB Query Enhancements 1.5.0-beta.1).

**Not visible here:** a paged loop past page 1 (a page renders page 1; page 2 was measured through `do_blocks()` while building), and a row with NO enclosing-loop entry (GB Pro's editor preview fallback, another plugin's looper, a dot path the walk refuses, see LR9), which keeps the value-shape date guess. `enclosing-loops-test.php` §E6 and `traversal-pipeline-test.php` pin that such a row carries neither; `datetime-format-test.php` §Q pins how a row with no format then parses.

| # | Tag (on `/matrix-loop-rows/`) | Expected | Status |
|---|---|---|---|
| LR1.1 | `{{text key:name}}` in a loop over this page's `team_members` | `Carmen Diaz`, then `Dev Patel` — the control | **PASS** |
| LR1.2 | `{{datetime_single key:review_dmy}}` (d/m/Y) | `05/03/2031`, then `23/11/2031`. Before: `May 3, 2031`, then `November 23, 2031` | **PASS** |
| LR1.3 | `{{datetime_single key:contract_start}}` (Y-m-d) | `2031-03-05`, then `2031-11-23`. Before: `March 5, 2031`, then `November 23, 2031` | **PASS** |
| LR1.4 | `{{datetime_range startKey:contract_start\|endKey:contract_end}}` | `2031-03-05–2033-03-04`, then `2031-11-23–2033-11-22` | **PASS** |
| LR1.5 | `{{text use:fixed\|fixed:On duty}}` | `On duty` on each row. Before: nothing (the post route bailed for want of an id) | **PASS** |
| LR1.6 | `{{content use:key\|key:description\|fallback:(no description)}}` | `Field engineer`, then `(no description)` — a bare loop-row content read keeps its fallback | **PASS** |
| LR1.7 | `{{text src:refs,lead_ref\|use:title\|fallback:(no lead)}}` | `Jane Partner`, then `(no lead)` | **PASS** |
| LR1.8 | `{{content src:refs,lead_ref\|use:key\|key:role\|fallback:(no lead)}}` | `(no lead)` on both rows. Before: row 2 printed its OWN role, `Training` — a chain that stepped out of the row and found nothing answered from the row ([I15]) | **PASS** |
| LR1.9 | `{{datetime_single key:next_call}}` (a date-time sub-field, `d/m/Y g:i a`) | `05/03/2031 2:30 pm`, then `23/11/2031 9:15 am`: the date and time in the field's format | **PASS** |
| LR2.1 | `{{text key:name}}` in a loop whose `meta_key_id` names `/matrix-post-meta/` | `Alice Adams`, then `Bob Brown` | **PASS** |
| LR2.2 | `{{datetime_single key:review_dmy}}` in the same loop | `04/03/2030`, then `22/11/2030`; the format is looked up on THAT post, not the page. Before: `April 3, 2030` | **PASS** |
| LR3.1 | `{{text key:name}}`, `offset: 1` | `Dev Patel` alone | **PASS** |
| LR3.2 | `{{datetime_single key:review_dmy}}` in the same loop | `23/11/2031`: an offset loop's row keeps its sub-field's format | **PASS** |
| LR3.3 | `{{text key:name}}`, one row per page, `offset: 1`, page 1 | `Dev Patel` | **PASS** |
| LR3.4 | `{{datetime_single key:review_dmy}}` in the same loop | `23/11/2031` | **PASS** |
| LR4.1 | `{{text key:holiday_name}}` in an `option` loop over `org_holidays` | `Spring Holiday`, then `Founders Day` | **PASS** |
| LR4.2 | `{{datetime_single key:holiday_date}}` in the same loop | `07/03/2031`, then `15/07/2031`. Before: `July 3, 2031` for row 1 | **PASS** |
| LR4.3 | the same with `offset: 1` | `Founders Day 15/07/2031` | **PASS** |
| LR5.1 | `{{text use:title}}` in a GBQE term loop (Sales, Support) | `Sales`, then `Support` | **PASS** |
| LR5.2 | this page's repeater loop NESTED in that term loop | under each term, `Carmen Diaz 05/03/2031` then `Dev Patel 23/11/2031` — the parent is the page's post | **PASS** |
| LR5.3 | `{{text use:title}}` in a post loop over this page and `/matrix-post-meta/` | `Matrix: Loop Rows`, then that page's title | **PASS** |
| LR5.4 | a repeater loop NESTED in that post loop | each page's own rows: `Carmen Diaz 05/03/2031`, `Dev Patel 23/11/2031`, then `Alice Adams 04/03/2030`, `Bob Brown 22/11/2030` — the parent is each item's post | **PASS** |
| LR6.1 | `{{datetime key:log_date}}` in a loop over `/matrix-repeaters/`'s `duty_log`, a Flexible Content field | `04/03/2030`, then `2030.05.06`: each row reads the return format of its own layout (FW-204). Before: `April 3, 2030`, and nothing for row 2 | **PASS** |
| LR7.1 | `{{text key:shift_day}}` in a loop whose `meta_key` is the dot path `duty_roster.1.shifts` on `/matrix-repeaters/`, by id | `Tuesday`, then `Friday`: GB Pro loops row 1's inner repeater, the control | **PASS** |
| LR7.2 | `{{datetime key:shift_date}}` in the same loop | `05/03/2030`, then `08/03/2030`: the sub-field's `d/m/Y` reaches the read through the walked definition (FW-207). Before: `May 3, 2030`, then `August 3, 2030` | **PASS** |
| LR7.3 | `{{text src:refs,shift_team\|use:title\|fallback:(no team)}}` in the same loop | `(no team)` on both rows: the walked definition says Taxonomy, so the `refs` step refuses it. Before: `Wrong Post: shares the Support department id` on both | **PASS** |
| LR8.1 | `{{text key:cover_day}}` in a loop over the dot path `duty_cover.cover_shifts`, a repeater inside a Group field | `Wednesday`, then `Saturday` | **PASS** |
| LR8.2 | `{{datetime key:cover_date}}` in the same loop | `06/03/2030`, then `09/03/2030`. Before: `June 3, 2030`, then `September 3, 2030` | **PASS** |
| LR8.3 | `{{text src:refs,cover_team\|use:title\|fallback:(no team)}}` in the same loop | `(no team)` on both rows. Before: `Wrong Post: shares the Support department id` on both | **PASS** |
| LR9.1 | `{{text key:member}}` in a loop whose path has a `0` index, `duty_roster.0.shifts` | `Priya Raman`, then `Luis Ortega`: GB Pro loops the OUTER rows for an index of 0, and the walk refuses a `0`, so the plugin attaches no definitions to them (`enclosing-loops-test.php` §E8). The same on both builds | **PASS** |
| LR9.2 | `{{text key:member}}` in a loop whose index is past the last row, `duty_roster.99.shifts` | `Priya Raman`, then `Luis Ortega`: the outer rows again. The same on both builds. The walk does not check that an index is in range, so these rows carry the inner repeater's definitions (`enclosing-loops-test.php` does not pin this); a read of a key the outer rows lack finds none | **PASS** |
