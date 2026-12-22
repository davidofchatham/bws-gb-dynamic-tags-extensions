# Context-detection test matrix (C-rows)

Integration rows for **context-aware base-tag resolution** —
`.scratch/plans/context-aware-base-tags.md` (#19). Bare `{{title}}` /
`{{content}}` per WP context, rendered through the testbed
(`bin/wp.sh testbed bws render-tag '{{...}}' --url=...` — see `docs/testbed.md`). Fixture state: `core-structures` blueprint; the date-archive
rows additionally assume `sample-event` is categoryless + visibility-tagged
(enforced by `seed.php` — an integrating plugin's anonymous query filter otherwise
empties the date archive to a 404).

**Staging pattern = FW-3 D7 (expected-fail → flip on ship).** Term kind SHIPPED 1.14.0, author kind 1.15.0, and the five QUERY-CONTEXT kinds (date / PTA / search / 404 / latest-home) SHIPPED 1.19.0 — every row below is flipped to its dispatch value and re-measured (2026-08-29, render-tag + front end). The pre-1.19.0 leak baselines each row used to pin are kept in the "Leaked (pre-1.19.0)" column as the regression direction: a row showing its leak value again means the factory's query-context branch stopped firing.

**`render-tag --url` carries a `?s=` query string** (since 2026-10-09). Before that it resolved `/?s=searchpin` to latest-home, not search: WP-CLI sets `QUERY_STRING` but not `$_GET`, which `WP::parse_request()` reads. The command now fills `$_GET` from the URL before `wp()`. Re-measured that day via `render-tag --porcelain` on `/?s=searchpin`: C4 `Search Results for &#8220;searchpin&#8221;`, C14 empty, C-C2.4 `No description available`, C-DT1/C-DT2.4 `TBA`. The C-element pins only C4's and C14's `{{title}}` and `{{content}}` on the front end (C-T1, C-C1); the fallback rows are `render-tag` rows. A plugin that freezes `$_GET` at `plugins_loaded` will not see the query string under `render-tag` (the coverage limit `tools/harvest-replay/replay-tags.php` states); core search and these tags read it lazily.

**VISIBLE SINCE 2026-08-29, and the exception is retired.** All C-rows need a non-singular main query (archive / search / 404 / home), where page content cannot exist — so these rows could not be `blocks.php` rows and were `render-tag`-only. The surface this note called eventual is now built: a GP block element (`elements` in the blueprint manifest, content in `bws_fixture_element_content_context_header()`) hooked at `generate_after_header` and scoped by GP's display conditions to blog + archive + search + 404. It carries C-T1 (`{{title}}`) and C-C1 (`{{content}}`), and the query-context page snapshots pin what they render. Scoped deliberately AWAY from `general:singular`, so the element never appears on the ten singular snapshot pages.

**Prefer the front end over `render-tag` for these rows.** The two disagree, and it is not academic: on `/`, `render-tag` reported `BWSUT Target Post` while a real request rendered `Home Lead Post`. What `render-tag` cannot reach is stated once, by the instrument that covers the gap — [`tools/test/page-snapshots.php`](page-snapshots.php)'s own header — and that is the path a leak surfaces through.

Baselines captured 2026-07-18, **re-measured on the front end 2026-08-29** when the element made these rows visible; four had moved. `$post`-leak rows reconfirm probe finding #1 (`tools/debug/bws-ctx-probe-matrix.md`): the first main-query row leaks into `$post` on every results-bearing non-singular context.

**A leaked value is not a stable expectation, and same-second ties made it worse than unstable.** This is a shared testbed, so which post leaks depends on what else is seeded — and because most fixtures here are seeded same-second, the date/relevance ties broke DIFFERENTLY per query plan: verify.php caught the host and the container disagreeing about the same page. Three moves pinned the leaders (2026-08-29): `posts_per_page = 1` (blueprint wp_options — no listing renders a tie anywhere), `sample-event` re-dated to lead July, and the search term changed to a token exactly one post matches. `/`, `/2026/07/` and `/?s=searchpin` now leak posts this blueprint owns; `/staff/` still leads with another plugin's post (`Grace Published`), so C2's literal string stays dated. When a kind ships, the expectation becomes a value the context itself determines and stops depending on the corpus at all.

## C-rows — bare `{{title}}`

| # | Context | URL | Expect (shipped dispatch) | Leaked (pre-1.19.0) | Status |
|---|---|---|---|---|---|
| C1 | Date archive (month) | `/2026/07/` | `July 2026` (core's month-archive format `F Y`; a day archive takes `get_the_date()`, a year archive `Y`) | `Sample Event` — first-row `$post` leak | **PASS (1.19.0)** |
| C2 | Post type archive | `/staff/` | PTA label `Staff` (unprefixed `post_type_archive_title`) | `Grace Published` | **PASS (1.19.0)** |
| C3 | Author archive | `/author/fixture-author/` | `Fixture Author` (display name) | — | **PASS (1.15.0)** |
| C4 | Search (results) | `/?s=searchpin` | `Search Results for &#8220;searchpin&#8221;` (core msgid; entities render curly on the page, `wptexturize` does not double-transform — eyeballed on the front end 2026-08-29). URL history: changed from `?s=matrix` 2026-08-29 so the term matches exactly one post this blueprint owns | `Home Lead Post` — first-hit leak (was the sharpest silent-wrong case) | **PASS (1.19.0)** |
| C5 | 404 (override arm) | `/no-such-page-xyz/` | `Fixture 404 Title (filter)` — the site's own `generate_404_title` callback wins (the blueprint registers one for exactly this row; §C5 below has the arm pairing) | empty (benign) | **PASS (1.19.0)** |
| C6 | Latest-posts home | `/` (testbed: `show_on_front:posts`, nothing assigned) | `BWS Testbed` (site name, `get_bloginfo('name')`) | `Home Lead Post` — first-row leak | **PASS (1.19.0)** |
| C7 | Term archive (control) | `/department/sales/` | `Sales` (term name) | — | **PASS (1.14.0)** |

## C-rows — bare `{{content}}`

| # | Context | URL | Expect (shipped dispatch) | Leaked (pre-1.19.0) | Status |
|---|---|---|---|---|---|
| C11 | Date archive | `/2026/07/` | empty | empty (coincidentally) | **PASS (1.19.0)** |
| C12 | Post type archive | `/staff/` | the staff type's description, `<p>`-wrapped (core's own `wpautop` on the `get_the_post_type_description` filter): `The staff directory. This description is the post type archive content analog on the staff archive.` — the blueprint gives the CPT a description for exactly this row, else the read is indistinguishable from no read | a leading post's **full rendered GB page content** — worst leak in the set | **PASS (1.19.0)** |
| C13 | Author archive | `/author/fixture-author/` | author bio (`description` user meta) | — | **PASS (1.15.0)** |
| C14 | Search | `/?s=searchpin` | empty | leaked first hit's body | **PASS (1.19.0)** |
| C15 | Latest-posts home | `/` | empty — the one deliberate break: anyone who built a featured-post home on this leak loses it (named in the CHANGELOG) | the leaked first post's **whole rendered body** | **PASS (1.19.0)** |
| C16 | 404 (default arm) | `/no-such-page-xyz/` | GP's own default through the borrow: `It looks like nothing was found at this location. Maybe try searching?` (no fixture callback on `generate_404_text` — §C5 below). Without GP: empty | empty | **PASS (1.19.0)** |
| C17 | Term archive (control) | `/department/sales/` | Sales term description | — | **PASS (1.15.0 fixture)** |

## C-rows — content/datetime WITH a configured `fallback` (regression fix, 1.19.1)

`bws_base_ambient_analog()`'s `query_context` case claimed `content`/`datetime_single`/`datetime_range` unconditionally on all five query-context kinds, and its reader has no analog for most (tag, kind) pairs — so a configured `fallback` never got a chance to run, and the tag rendered bare empty instead. Fixed by having each tag's tail state the fallback on an empty claim (`{{image}}` and `{{content}}` since FW-116; `{{content}}` and datetime originally fell through to a core's own self-contained emit). `{{image}}`'s twin of this fix is C-I1 below — render-tag-only, since its fallback needs a seeded Media Library id these two don't. Author archive is not a regression for content OR datetime: content's `user`-kind claim already answers with the real bio (C13, unaffected); datetime is not claimed by the `user` kind at all (only what the author reader answers is, per `bws_base_ambient_analog()`'s PHPDoc carve-out), so it was already reaching the post route's self-contained fallback before this fix.

| # | Context | URL | Before (empty, the bug) | After (this session) | Why |
|---|---|---|---|---|---|
| C-C2.1 | Date archive | `/2026/07/` | empty | `No description available` | no content analog on this sub-kind |
| C-C2.2 | Post type archive | `/staff/` | *(not a regression)* | the staff type's description (C12, unchanged) | a real, non-empty analog — the fallback never gets a turn |
| C-C2.3 | Author archive | `/author/fixture-author/` | *(not a regression)* | the author bio (C13, unchanged) | real analog, same reasoning |
| C-C2.4 | Search | `/?s=searchpin` | empty | `No description available` | no analog |
| C-C2.5 | Latest-posts home | `/` | empty | `No description available` | no analog |
| C-C2.6 | 404 | `/no-such-page-xyz/` | *(not a regression)* | GP's default borrow text (C16, unchanged) | a real analog on this GP testbed |
| C-C2.7.1 | Date archive | `/2026/07/` | empty | `No excerpt available` | An excerpt read with a fallback: no excerpt analog on this sub-kind. Pinned by the visible row C-C2.7 (FW-116); before it, the excerpt route reached a core that emits no fallback |
| C-C2.7.2 | Post type archive | `/staff/` | *(not a regression)* | the staff type's description | a real analog, the fallback never gets a turn |
| C-C2.7.3 | Author archive | `/author/fixture-author/` | *(not a regression)* | the author bio | real analog |
| C-C2.7.4 | Search | `/?s=searchpin` | empty | `No excerpt available` | no analog |
| C-C2.7.5 | Latest-posts home | `/` | empty | `No excerpt available` | no analog |
| C-C2.7.6 | 404 | `/no-such-page-xyz/` | *(not a regression)* | GP's default borrow text | a real analog on this GP testbed |
| C-C2.7.7 | Term archive with a description | `/department/sales/` | *(not a regression)* | the Sales term description | a real analog |
| C-C2.7.8 | Term archive with no description | `/department/support/` | empty | `No excerpt available` | the term analog answers `''`, so the claim is empty and the tail states the fallback. **no visible block: render-tag**: no snapshot page sits on this archive, and the visible row (C-C2.7) shows whichever term the page is |
| C-DT1.1 | Date archive | `/2026/07/` | empty | `TBA` | datetime has no analog on ANY query-context sub-kind |
| C-DT2.1 | Date archive | `/2026/07/` | empty | `TBA` | datetime has no analog on ANY query-context sub-kind |
| C-DT1.2 | Post type archive | `/staff/` | empty | `TBA` | same |
| C-DT2.2 | Post type archive | `/staff/` | empty | `TBA` | same |
| C-DT1.3 | Author archive | `/author/fixture-author/` | `TBA` (already correct) | `TBA` | not claimed by the `user` kind at all — always reached the post route |
| C-DT2.3 | Author archive | `/author/fixture-author/` | `TBA` (already correct) | `TBA` | not claimed by the `user` kind at all — always reached the post route |
| C-DT1.4 | Search | `/?s=searchpin` | empty | `TBA` | no analog |
| C-DT2.4 | Search | `/?s=searchpin` | empty | `TBA` | no analog |
| C-DT1.5 | Latest-posts home | `/` | empty | `TBA` | no analog |
| C-DT2.5 | Latest-posts home | `/` | empty | `TBA` | no analog |
| C-DT1.6 | 404 | `/no-such-page-xyz/` | empty | `TBA` | no analog (datetime has no 404 borrow, unlike content) |
| C-DT2.6 | 404 | `/no-such-page-xyz/` | empty | `TBA` | no analog (datetime has no 404 borrow, unlike content) |
| C-I1 | Date archive | `/2026/07/` | empty | the fallback IMAGE renders | **no visible block: render-tag** — `fallback` is a Media Library id assigned at seed time, so no static string in `blocks.php` can name it, same reasoning as F11b.3. Pass the seeded `fixture-photo` attachment's id (`wp post list --post_type=attachment`); repeat against `/staff/`, `/?s=searchpin`, `/`, `/no-such-page-xyz/` — image has no analog on any of the five, so all five were broken and all five are fixed the same way |

## C-PROD rows — a product OUTSIDE any loop (FW-100, 1.20.0)

**Why these exist at all, since they pass and always did.** FW-100's fix was about a product INSIDE a loop; the ambient single-product surface was expected to need no code, because nothing in the read path was believed to treat one post type differently from another (what the source gate actually decides on is `bws_is_source_usable()`'s own PHPDoc, and is not restated here). That is an expectation derived from the code's SHAPE, which this repo does not accept as evidence for a claim about behavior — so the belief was replaced with a measurement, and these are it. They are also the rows that would catch a future post-type narrowing added for some other reason.

**Where they live.** On the product's OWN page (`/product/adjustable-desk-riser/`), inside its description, which WooCommerce renders through `the_content`. A single product carries them and the other two do not: the ambient route does not vary per product, and two more would be two more snapshot files pinning the same answer. `{{content}}` is deliberately absent from the set — it would read the very field these blocks live in.

**These rows also settle what a product custom field IS.** C-PROD.3 reads plain postmeta by key off a product, which is the ordinary field route with nothing product-shaped in it. What that does NOT cover is the field PICKER, which does not offer protected or unregistered postmeta — a boundary tracked at FW-13, not a defect in this row.

| # | Tag (on `/product/adjustable-desk-riser/`) | Expected | Status |
|---|---|---|---|
| C-PROD.1 | `{{title}}` | `Adjustable Desk Riser` — the ambient single route, no loop item present | **PASS (measured 2026-09-14)** |
| C-PROD.2 | `{{permalink}}` | `https://testbed.test/product/adjustable-desk-riser/` | **PASS (measured 2026-09-14)** |
| C-PROD.3 | `{{text key:product_note}}` | `Ships flat-packed in two cartons.` — a product custom field is ordinary postmeta, read by the ordinary route | **PASS (measured 2026-09-14)** |

**The shop archive has rows of its own, because it is not an entity-less post type archive (#219).** A shop page assigned in WooCommerce settings is a page that WordPress treats as a post type archive, so its queried object is the page, not the post type, and a bare tag reads that page. The rows below measure it on the testbed's Shop page, which is that shape, and `tools/fixtures/core-structures/verify-shop-context.php` asserts all three. The product-category archive rides the term-archive rows above (C7/C17) and is not measured separately. The residual risk is WooCommerce's archive templating, whether a block renders on a Woo-templated archive at all, which is a theme question and not a question about our resolution.

| # | Tag (on `/shop/`) | Expected | Status |
|---|---|---|---|
| C-PROD.4 | `{{title}}` | `Shop`, the assigned page. Leaked before the fix: `Adjustable Desk Riser`, the first product | **PASS (measured 2026-12-22)**; **no visible block: render-tag**, because a bare tag needing an archive as ambient context has no block host |
| C-PROD.5 | `{{permalink}}` | `https://testbed.test/shop/`. Leaked before the fix: the first product's URL | **PASS (measured 2026-12-22)**; **no visible block: render-tag**, as C-PROD.4 |
| C-PROD.6 | `{{text use:title}}` | `Shop`. Leaked before the fix: `Adjustable Desk Riser` | **PASS (measured 2026-12-22)**; **no visible block: render-tag**, as C-PROD.4 |

**One piece of fixture state is load-bearing for this group and invisible from it:** WooCommerce's coming-soon mode is off in the blueprint's `wp_options`. It defaults ON for a store whose setup wizard never ran, and it serves every store URL as a launch placeholder to logged-out visitors — which `/matrix-products/` cannot see, because that is an ordinary page. A product loop can therefore pass while the product's own page shows no product at all, which is exactly what happened here before the option was written down.

## C-TERM / CT rows — a term SOURCE versus a term CONTEXT

**What this section used to be, and what outlived it.** An argless `{{term_*}}` tag resolved through `TaxonomyTerm::resolve_id()`, which handed back `get_queried_object_id()` without checking what kind of thing WP had queried; post, term and user ids share one number space, so wherever the queried object's id collided with a real term the tag rendered that term's data as though it were the answer. 1.20.0 gated that arm on the queried object's type and these rows were the measurement. 1.21.0 removed the arm along with the family that was its only caller (FW-129), so the guard is not a thing any row can measure any more — `TaxonomyTerm::resolve_id()`'s PHPDoc states what the resolution does now. What the rows rode on and what they still pin is the distinction underneath: **a term SOURCE and a term CONTEXT are different things, and only the second moves with the page.**

**Rewritten against base spellings 2026-09-16 (FW-129), and the section shrank, which is the honest outcome rather than a trim.** The old rows came in pairs because the guard's correct answer was "empty" on six of seven contexts, and a set of all-empty rows cannot tell a working guard from a tag that stopped resolving anywhere — so every ambient row needed a named-term twin that had to keep rendering. In base spellings the ambient arm is never empty: `{{text use:title}}` renders whatever the context is about, which is C1–C7 above. The non-vacuity problem the pairs existed for does not arise, and with it gone most of the old rows turned out to be spellings already carried by visible rows elsewhere, so they point rather than duplicate.

| # | Context / page | URL | Ambient — `{{text use:title}}` | Stated — `{{text src:term,<support>\|use:title}}` | Surface (visible row) |
|---|---|---|---|---|---|
| C-TERM1.1 | Term archive (the arm the contrast needs) | `/department/sales/` | `Sales` — the queried term, and the only context where the two columns read the same KIND of thing | `Support` — a different term on the one page that is about a term | C-element, `ctx-term`: C-X1 / C-CONV11 |
| C-TERM1.2 | Author archive | `/author/fixture-author/` | the context's own subject (C3) | `Support` | C-element, `ctx-author`: C-X1 / C-CONV11 |
| C-TERM1.3 | Post type archive | `/staff/` | the context's own subject (C2) | `Support` | C-element, `ctx-pta-staff` |
| C-TERM1.4 | Date archive | `/2026/07/` | the context's own subject (C1) | `Support` | C-element, `ctx-date-202607` |
| C-TERM1.5 | Search | `/?s=searchpin` | the context's own subject (C4) | `Support` | C-element, `ctx-search` |
| C-TERM1.6 | 404 | `/no-such-page-xyz/` | the context's own subject (C5) | `Support` | C-element, `ctx-404` |
| C-TERM1.7 | Latest-posts home | `/` | the context's own subject (C6) | `Support` | C-element, `ctx-home-latest` |
| CT-A | Singular page | `/matrix-pinned-roots/` | `Matrix: Pinned Entity Roots` — this page, never a term | — | **F20.2**, `page-matrix-pinned-roots` |
| CT-B | Singular page | `/matrix-pinned-roots/` | — | `Sales` (this page pins Sales, not Support) — unmoved by a singular context | **F20.1**, `page-matrix-pinned-roots` |
| CT-C | Singular page | `/matrix-post-meta/` | — | `(987) 333-4444` — `{{text src:terms,department,limit(1)\|key:phone}}`, the first term OF this post rather than a term the page is about | **CT-C**, `page-matrix-post-meta` |
| QL1.6 | Term query loop | `/matrix-loops/` | the loop's term name | — | **QL1.6**, `page-matrix-loops`, inside QL1's loop |

**The stated column is one tag, and it is deliberately not the term any of these pages is about.** `<support>` is resolved at build time (`bws_fixture_seeded_term_id`), and `/department/sales/` is the term archive, so on the one context where an ambient read has a term to find, the two columns disagree. A row stated at Sales would pass on the term archive whether the source resolved or not.

**Three rows moved off `/matrix-post-meta/` rather than being rewritten there.** CT-A and CT-B were an ambient read and a named-term read on a singular page, and `/matrix-pinned-roots/` already carries both in base spellings as F20.2 and F20.1 — a third copy would pin nothing new. CT-C stayed because it is the one that needs the page's own fixture state: a `terms` step reads the terms of the current post, and the pinned-roots page carries none. It is also the tier the old ambient read starved — `tax` meant "the first term of the current post in this taxonomy" and the unchecked ambient read answered before that tier could run, so the option described a behavior it could not deliver.

**QL1.5 is gone and QL1.6 inherits its whole job.** QL1.5 was the `term_` family reading the loop's term through `TaxonomyTerm::resolve_id()`; its base spelling was already sitting under it as QL1.6, through `bws_resolve_base_source()`'s loop-item classification. A query loop is the one context `render-tag` cannot fake at any flag combination — the loop hands its row's term down through GB's `generateblocks_dynamic_tag_id` filter, not through the queried object — so this page is the only thing standing under that path, with QL1.1's bare `{{title}}` as the other route to the same term.

**`/department/sales/` stays among the context pages** (`ctx-term`). It asserts `body_class` `tax-department` rather than the generic `archive`: the term archive is the only context where an ambient read and a stated term source can be told apart at all, so the row must fail if the page degrades into a different kind of archive.

**C-CONV11 is load-bearing for the stated column.** §C-TERM names it as its surface, so if §C-CONV is ever retired the row has to be kept or re-homed rather than deleted with the section.

## §C-CONV — a `term_*` tag beside the base tag it converts to (FW-39)

The C-TERM rows above measure the resolution itself, in the spelling that survived. These measure a tag against its REPLACEMENT: the migration rewrites a `term_*` tag into a base tag, and what has to be shown is not that either side is right but which way every difference between them runs. A single row cannot show a direction, so every row here is half of a pair and is useless read alone.

**The two arms have different answers, and the rows are grouped by which.** On the ARGLESS arm every difference runs empty→value, never value→anything-else. On the ENTITY-NAMING arm (C-CONV10..14, ticket 08) there is no difference at all — a tag that named its own term still names it — with ONE labelled exception: a named term that has been deleted, which runs value→empty because the old family falls through to the ambient term where the new wire refuses.

The ARGLESS rewrite is not output-neutral, which is why this section exists at all: a `term_*` tag addresses a term and nothing else, a base tag addresses whatever the page is about (the capability difference recorded in [`docs/design-history/term-family-kind-lock.md`](../../docs/design-history/term-family-kind-lock.md)), and off a term page the first renders nothing where the second renders the page. Whether a migration may do that is FW-39's decision, recorded with the ship; this table is the measurement it rests on. The entity-naming rewrite is a different question — an `id` was never an ambient read, so that difference does not reach it — and C-CONV10/11 are what says the answer is "no change at all".

Measured 2026-09-10 via `bws render-tag --porcelain` on all seven contexts; the entity-naming rows (C-CONV10..14) 2026-09-11 the same way. Search was the one context `render-tag` could not reach at that date (header note); it can now, but these rows were not re-measured on it.

**The EDITOR half of C-CONV13/14, measured the same day** via `bws render-tag --preview --porcelain`, because a row that renders nothing has to be distinguishable from a row that is broken and only the editor does that: `{{text src:term,999999|use:title}}` previews as `[Title from term 999999 (not available)]`, while the live `{{text src:term,<support>|use:title}}` previews as its resolved value (`Support`) and claims no bracket at all. `preview-label-test.php` owns the namer's own rules; this records that the wire the MIGRATION emits is wire that namer reads.

| # | Arm | Before (`term_*`) | After (base) | Term archive `/department/sales/` | The other six |
|---|---|---|---|---|---|
| C-CONV1 | bare title read | `{{term_text use:title}}` | `{{text use:title}}` | `Sales` / `Sales` — EQUAL | empty / this context's own heading — **empty→value** |
| C-CONV2 | bare collapsing template | `{{term_content}}` | `{{content}}` | the Sales term description, both sides | empty / the PTA description, author bio or 404 borrow — **empty→value**; on date and latest-home both are empty |
| C-CONV3 | the after half of C-CONV2 | | | read with C-CONV2 | read with C-CONV2 |
| C-CONV15 | chain-only collapsing template | `{{term_permalink}}` | `{{permalink}}` | the term archive URL, both sides | empty / the singular page's own URL — **empty→value**; empty on both everywhere else. no visible block: render-tag, no fixture pair (its value is a URL that moves with every reseed) |
| C-CONV4 | CHAINED, argless | `{{term_text src:ref\|ref:dept_lead\|use:title}}` | `{{text src:refs,dept_lead,limit(1)\|use:title}}` | `Tom Associate`, both sides | empty on both sides, every context — **IDENTICAL in both directions** |
| C-CONV5 | the after half of C-CONV4 | | | read with C-CONV4 | read with C-CONV4 |
| C-CONV16 | chained, two steps | `{{term_text src:ref\|ref:dept_lead\|srcTermIn:access_tier\|use:title}}` | `{{text src:refs,dept_lead;terms,access_tier,limit(1)\|use:title}}` | `All Users`, both sides | no visible block: render-tag; the visible pair is C-CONV4 and C-CONV5, whose one step is the shape a stored tag actually has |
| C-CONV6 | SKIPPED: `tax`, no `id` | `{{term_text tax:department\|key:phone}}` | *(not converted)* | `(987) 333-4444` / empty — **value→empty**, which is why it is skipped | empty on both sides on all six; `(987) 333-4444` on both on the singular `/matrix-post-meta/`, which is where the two agree and is not a context page |
| C-CONV7 | the after half of C-CONV6 | | | read with C-CONV6 | read with C-CONV6 |
| C-CONV8 | converts: INERT `srcTermIn` | `{{term_text srcTermIn:department\|key:phone}}` | `{{text key:phone}}` | `(987) 333-4444` on both sides — **EQUAL**, the key is dropped with the source axis it belonged to | empty on both sides on all six. On the singular `/matrix-post-meta/` both are empty too, which is the row's second half: the step the converter used to fold in renders `(987) 333-4444, (987) 111-2222` there, a value the stored tag has never produced on any context |
| C-CONV9 | the after half of C-CONV8 | | | read with C-CONV8 | read with C-CONV8 |
| C-CONV17 | SKIPPED: bare `src:term` | `{{term_text src:term\|use:title}}` | *(not converted)* | `Sales` / empty — **value→empty**. The base tag REFUSES an argless declaring root (D8), the `term_*` family falls through to its own ambient read | empty on both |
| C-CONV18 | converts: `src:site` | `{{term_text src:site\|use:title}}` | `{{text src:site\|use:title}}` | empty / `BWS Testbed` — **empty→value**, so it converts through the shared mapping like every other family's | same, every context |
| C-CONV10 | NAMES A TERM (FW-39 ticket 08) | `{{term_text id:<support>\|use:title}}` | `{{text src:term,<support>\|use:title}}` | `Support`, both sides — **EQUAL** | `Support` on both sides on all six. The selected term is deliberately NOT the archive's own term: a row naming Sales would pass whether the selection resolved or not |
| C-CONV11 | the after half of C-CONV10 | | | read with C-CONV10 | read with C-CONV10 |
| C-CONV12 | …the same term id carrying `tax` | `{{term_text id:<support>\|tax:department\|use:title}}` | C-CONV11, `tax` GONE | `Support` — **EQUAL** | `Support` everywhere. A term id is globally unique, so the key adds nothing to an entity-naming read and is dropped; with no `id` beside it the same key is C-CONV6, skipped whole |
| C-CONV13 | DEAD reference | `{{term_text id:999999\|use:title}}` | `{{text src:term,999999\|use:title}}` | `Sales` / empty — **value→empty** | empty on both sides on all six. The ONE entity-naming pair that is not output-neutral: the old family falls through to the ambient term and shows whichever term the page is about, and the converted tag renders nothing. Decided, not overlooked — a broken reference reads as broken (`(not available)` in the editor) instead of silently borrowing the page's term |
| C-CONV14 | the after half of C-CONV13 | | | read with C-CONV13 | read with C-CONV13 |

**The `src:site` row is the one D33 predicted would be unconvertible, and the measurement refuted it.** A modifier tag returned EMPTY under `src:site` by an explicit guard (the deleted modifier callback, #37) — for every family, not just this one — so the arm is empty→value, inside the exemption, and skipping it here would be a rule that applies to one family for no reason the code states. The shared mapping has made exactly this rewrite since 1.17.0 (`modifier-base-migration-test.php` §V1.6).

**QL1.6 is the convert-side twin of QL1.5, and it is a fixture row because it cannot be anything else.** A term query loop hands its row's term down through GB's `generateblocks_dynamic_tag_id` filter, and `render-tag` cannot fake a term loop at any flag combination — so the two routes to one term (QL1.5 through `TaxonomyTerm::resolve_id()`, QL1.6 through `bws_resolve_base_source()`'s loop-item classification) were comparable on the page and nowhere else. That is the same gap QL1.5 itself was added to fill, one guard over. **QL1.5's visible row was deleted with the family in 1.21.0**; it had rendered the loop row's term name on both sides (`{{term_text use:title}}` and `{{text use:title}}`, `/matrix-loops/`), and this sentence is the record of it. QL1.6 is on the page alone now, against QL1.1's bare `{{title}}` as the second route (§C-TERM/CT).

**Vacuity, and how it was ruled out.** An earlier sweep compared `{{term_text use:name}}` on both sides; `name` is not a registered `use` value (`bws_get_text_field_options()` offers `key` and `title`, whose LABEL reads "Title/Name"), so both sides rendered empty on every context and the table proved nothing. Every row above renders a value on at least one side.

## Author-kind detail

Author kind shipped 1.15.0 with `{{title}}`/`{{content}}` (the plan's author-archive dispatch rows); `{{text}}` followed in 1.16.0 and a keyed `{{image}}` read of the author's own field in 1.21.0. The permalink and datetime author analogs are future work (FW-47) — deliberately unhandled, render empty not wrong. The PTA query-context kind this section used to point at as "next" shipped 1.19.0 (C2/C12 above). The keyed image rows are `text-test-matrix.md` T8.13–T8.28, and all of them ride this context element on the author archive.

**Query-context detail (1.19.0):** title/content/text (`use:title`) carry analogs; permalink/image/datetime and the other `try_` families render EMPTY on the five contexts, never a leaked entity — verified 2026-08-29 (`{{try_datetime_single 1-key:event_date}}` on `/staff/` → empty, the six-template fallthrough). A `try_text` slot and the equivalent `{{text}}` agree (I6): `{{try_text 1-key:nosuchfield|2-use:title}}` on `/staff/` → `Staff`, the key-first/canonical-title-second composition.

Precedence verified on the author archive: `linkTo:permalink` wraps the author
URL (`get_author_posts_url`); `src:site` still wins (author does not hijack);
the `--loop-item` post wins over author ambient. Same guard spine as the term kind.

## Fixture gaps / notes

- **Posts-page state (P4a)** untestable in parallel with C6 — mutually
  exclusive site options. Toggle around the run if needed:
  `wp option set show_on_front page` + `page_for_posts <id>`, restore after.
- Payload shapes per context: captured 2026-07-18 via
  `tools/debug/ctx-capture.php` — results distilled into
  `context-aware-base-tags.md` §Detection signals; raw runs in
  `tools/debug/bws-ctx-probe-matrix.md` (P6/P7).


## The `{{content}}` leak — declared dead 2026-08-29 and corrected the same day

**First measurement said the leak was gone; it was masked, twice over, and the correction is the useful record here.** With the element rendering a bare `{{content}}` on real requests, output was empty on all five query contexts, `render-tag` agreed, and the finding was written up as "not a leak to fix but an analog to add", with 1.18.0's source gate (`e55602e`, ADR 0007) as the suspected cause. An A/B on the integrating plugin (deactivate, measure, reactivate — title as the sensitivity control) exonerated it, and then the actual mechanism fell out:

1. **Every post leading any archive carried a 0-byte body.** `Grace Published`, `VPost: Open (all-users)`, `BWSUT Target Post` — other plugins' fixtures, all empty, all sorting ahead of the July corpus. C12's July baseline leaked `Tom Associate` (6,861 bytes) because *he* led `/staff/` then. The leak reads whatever `$post` carries; when that post has no body, the leak renders nothing and looks fixed.
2. **The one content-bearing post this blueprint added was masking itself.** `post-home-lead`'s body text named the content tag in braces; GB parsed it as a real dynamic tag, the self-reference resolved empty, and GB hid the whole block — so the post built to be non-empty rendered an empty body everywhere, its own singular page included.

With the fixture sentence reworded, the decisive test ran: latest-home `{{title}}` → `Home Lead Post`, latest-home `{{content}}` → **its full rendered body**, on `render-tag` and on the real page alike. **The leak is alive, `e55602e` is exonerated, and no code change ever occurred** — C12's mechanism was right all along; only the leaked post moved.

**C12 itself is still not directly reproducible today** — `/staff/` currently leads with a 0-byte post — but the mechanism it records is proven by C15, which pins the same leak on a post this blueprint owns. That is the durable lesson: **a leak row must lead with a post the blueprint controls, or its baseline records the sort order of other people's fixtures.**

Two standing cautions this episode adds:

- **A "leak fixed" reading needs a content-bearing leader before it is believed.** Empty output from a leak site is compatible with "fixed", "masked by an empty leader", and "masked by a self-hiding fixture" — and this pass hit all three readings in one afternoon.
- **No literal tag syntax in fixture body text.** GB parses it wherever it renders, and a self-referencing tag hides the block that carries it.

## C5 — the 404 borrow's two arms, split across the two filters

The 404 borrow's precedence is: site's own callback → GP's own default msgid → core's msgid (title) / empty (content), gated on `GENERATE_VERSION`. A borrow with nothing registered on the filter is indistinguishable from no borrow at all, so the blueprint proves each arm on a DIFFERENT filter (landed 1.19.0, in the same change as the borrow — the arm pairing the pre-ship version of this section demanded). NB the "exception is retired" note at the top of this file is about the C-rows' own visibility (the C-element); T9/F19's render-tag-only rows in the text/fold matrices still ride T4/T8's archive-context exception, which stands.

- **Override arm** — `schema.php` registers `bws_fixture_core_structures_404_title` on `generate_404_title` returning `Fixture 404 Title (filter)`; C5 asserts it.
- **Default arm** — `generate_404_text` deliberately has NO fixture callback, so C16 asserts GP's own default seed coming through the borrow.

The no-GP fallbacks (core's `Page not found` / empty) are unreachable on this GP testbed and stay pinned by the pure harness row in `traversal-pipeline-test.php` (the 404 seam row runs without `GENERATE_VERSION`).
