# core-structures blueprint

First fixture blueprint (fixture-testbed FW-42). Seeds the state the two existing manual matrices assume:

- [`tools/test/phone-test-matrix.md`](../../test/phone-test-matrix.md)
- [`tools/test/email-test-matrix.md`](../../test/email-test-matrix.md) (added for FW-141 — the `{{email}}` fixed-read rows, §E1 on `matrix-post-meta`)
- [`tools/test/field-selector-test-matrix.md`](../../test/field-selector-test-matrix.md)
- [`tools/test/text-test-matrix.md`](../../test/text-test-matrix.md) (added 1.14.1 — read-seam rows; uses `staff-tom-associate` + `bws_zero_probe`)
- [`tools/test/join-test-matrix.md`](../../test/join-test-matrix.md) (added 1.15.0 — {{join}} assembly rows; `name_*` person parts dense on `tom-associate` / sparse on `jane-partner`, `role` + `height_*` on `matrix-post-meta`; manifest v2)
- [`tools/test/context-test-matrix.md`](../../test/context-test-matrix.md) (added 1.15.0 — context-aware base tags #19; author-archive C3/C13 via `fixture-author` user, date-archive rows via categoryless, visibility-tagged `sample-event`, `department-sales` description for C17; manifest v4)
- [`tools/test/fw52-order-test-matrix.md`](../../test/fw52-order-test-matrix.md) (added for FW-52 — EDITOR-EYEBALL serialization-order rows on `matrix-post-meta`; a seeded `fixture-photo` attachment + `feature_image` image field back the `{{image}}` reads; manifest v5, additive)
- [`tools/test/registered-roots-test-matrix.md`](../../test/registered-roots-test-matrix.md) (added 1.17.0, #87 — the FR rows below as a runnable matrix: §FR1/§FR2 render-tag, §FR5 editor-eyeball for the enum, §FR6 the converter run)
- the external-source contract rows on `matrix-fixture-roots` (added 1.17.0, #85 — two registered chain roots plus the `fixture_*` modifier corpus the migration rehearses against; see §External-source contract below; manifest v8)
- [`tools/test/fold-test-matrix.md`](../../test/fold-test-matrix.md) §F15/§F17 (added 1.18.0, ADR 0007 — the determinism rows on the existing matrix pages at v12, then the source-gate corpus on its own `matrix-gate` page at v13/v14; see §Source-gate corpus below)
- [`tools/test/loop-test-matrix.md`](../../test/loop-test-matrix.md) (added 1.19.0 — the query loop corpus on its own `matrix-loops` page: a term loop and a user loop, plus the unstaffed `department-workshop` term; see §Query-loop corpus below; manifest v16)
- [`tools/test/loop-test-matrix.md`](../../test/loop-test-matrix.md) §QLP (added FW-100 — the product corpus on its own `matrix-products` page: three WooCommerce products, the loop that once refused them and the ordinary-post-query control beside it; see §Product corpus below; manifest v21, v22)
- [`tools/test/media-root-test-matrix.md`](../../test/media-root-test-matrix.md) (added FW-197 — `{{image src:media,<ID>}}` on its own `matrix-media-root` page, over three non-image and image attachments v58 seeds, pinned ids 900006 to 900008; manifest v58)
- [`tools/test/context-test-matrix.md`](../../test/context-test-matrix.md) §C-PROD (added FW-100 — a product OUTSIDE any loop, carried in one product's own description; see §Product corpus below; manifest v22)
- [`tools/test/text-test-matrix.md`](../../test/text-test-matrix.md) §T11 (added FW-85 — the per-item link corpus on its own `matrix-links` page: the arms where each value of a fanning tag carries its own anchor; see §Per-item link corpus below; manifest v27)

Holds the SHARED schema (CPTs, taxonomies, field groups) for the plugin family; later blueprints (e.g. an integrating plugin's) compose on top and must not redefine keys listed in `manifest.php` `defines` — reuse via composition instead.

## External consumers (check before bumping `version`)

Composing blueprints declare the lowest manifest `version` they accept (`composes_on`, `min_version`). The wp-litespeed env checks it before seeding (`bin/check-manifests.sh`, run by `bin/seed-all.sh` and `bin/seed.sh`). A newer version passes, so a bump alone breaks no pin. When a change alters or removes what these read, verify they still seed + verify clean:

| Consumer | Blueprint | Pins |
|---|---|---|
| the integrating plugin | `tools/fixtures/view-structures/` | v4+ |
| meta-conductor | `tools/fixtures/mc-rules/` | v4+ |
| gb-query-filter (`query-filters`) | `tools/fixtures/query-filters/` | v1+ |

`query-filters` relies on **the `department` taxonomy only** (registered by this blueprint's mu-plugin): its taxonomy page borrows the taxonomy and never assigns a term, so it needs `department` to exist and to have at least one term with a post. Its seed errors out if either is missing.

Orchestrated seeding (order + pins + verify in one command): wp-litespeed env `bin/seed-all.sh <site>`.

## Files

| File | Role |
|---|---|
| `manifest.php` | Data contract — what the seeded site contains, keyed by stable fixture slugs. Consumers pin `version`. |
| `HISTORY.md` | What each manifest `version` added or changed, newest first. A version bump adds its entry here. |
| `env-versions.php` | The dependency versions and active plugins the committed snapshot baseline was captured under. |
| `CAPTURE-HISTORY.md` | What each capture or re-record of that file moved, newest first. A new capture or re-record adds its entry here. |
| `schema.php` | Code — CPT/taxonomy registration, ACF groups, options page, registered meta. Loaded at runtime by the mu-plugin stub `seed.php` installs. |
| `seed.php` | Idempotent applier — reads the manifest, upserts by fixture slug. `wp eval-file`-able. |
| `blocks.php` | GB block markup generator (4 shapes) — builds the matrix pages' content from tag strings. |
| `fixture-source.php` | The class-route chain-root source (#85). Required lazily from `schema.php`'s registration callback — it extends a plugin class, so a top-level declaration would fatal a site with the plugin off. |
| `verify.php` | Post-seed smoke test — renders through the real seam against `/matrix-post-meta/`, plus the source-gate rows off `matrix-gate` under FOUR viewers (v14: anonymous, administrator, the draft's owner, a different author). Not a matrix replacement. |
| `verify-migration.php` | The modifier→base migration end to end (#86) — report, run, byte-identical render. **Converts the corpus in place; reseed after.** |
| `verify-datetime-migration.php` | The pre-1.6 datetime migration end to end (#90) — report, run, and whether the injected flags move the RENDERED axes. Self-cleaning: it converts its own throwaway draft, so no reseed. |
| `verify-pattern-cache.php` | The GB Pro pattern-cache reconcile end to end (#99) — the defect reproduced, the repair, idempotence, duplicate-row convergence, and the escaping round trip through real meta storage. Self-cleaning: its destructive work happens on throwaway `wp_block` posts, so no reseed. |
| `verify-scan-memory.php` | That the converter's scan (Migration Tool, upgrade rebuild) holds post content a batch at a time (#188): every probe post reported, in title order, and peak memory that does not grow with the content scanned. Self-cleaning: it seeds and deletes its own throwaway drafts, so no reseed. |
| `verify-upgrade-lock.php` | That the upgrade rebuild runs under its lock (#188): it rebuilds and stamps when the version is stale, skips when it is already stamped or another run holds the lock, and takes over an expired lock. Self-cleaning: it puts back the version, the allowlist and the lock row, so no reseed. |
| `verify-shop-context.php` | That a bare tag on a page assigned to a post type archive reads that page (#219): `{{title}}`, `{{text use:title}}`, and `{{permalink}}` at `/shop/`, with a control that aborts when the first product could not tell a leak from the page. Needs `--url=https://<site-domain>/shop/`. Read-only, so no reseed. |
| `lib-admin-context.php` | `bws_fixture_assume_administrator()` — sets an administrator when the CLI has no current user. Required by `seed.php` and the three verify scripts that drive converter code. Carries the measurement and the rationale, including why `tools/harvest-replay/replay-tags.php` is deliberately excluded. |

## Seeding

Prereqs: a dedicated test site with GenerateBlocks (Pro), ACF Pro and GB Query Enhancements active (licensed baseline saved via the env's snapshot tool). All four are declared in `env-versions.php`, and `verify.php` FAILS by name when one is missing or deactivated ([`docs/testbed.md`](../../../docs/testbed.md) says what the query extension's presence changes and why it is on this list at all). From the wp-litespeed env:

> **Seeding runs as an ADMINISTRATOR, and that is load-bearing (#99).** `seed.php` calls `bws_fixture_assume_administrator()` before anything else, because WP-CLI runs with no current user and capability-gated listeners then do not fire. Concretely: GB Pro's pattern cache does nothing unless the current user can `edit_post`, so a capability-less seed creates the `wp_block` fixture with **no cache entry at all** and `verify-pattern-cache.php` fails in a way that reads like a code regression. Perturbation was measured before adopting this — identical row counts, byte-identical `wp_postmeta` MD5, `verify.php` clean. You do not need to pass `--user`; the helper finds one. Passing one explicitly is respected.

```bash
bin/wp.sh <site> eval-file <mounted-repo-path>/tools/fixtures/core-structures/seed.php
```

Then smoke-test:

```bash
bin/wp.sh <site> eval-file <mounted-repo-path>/tools/fixtures/core-structures/verify.php \
  --url=https://<site-domain>/matrix-post-meta/
```

The migration end-to-end run is separate because it MUTATES the corpus — it converts `/matrix-fixture-roots/` exactly as the admin Migrate button does, then a reseed puts the pre-conversion `fixture_*` wire back, which is what makes it repeatable rather than one-shot:

```bash
bin/wp.sh <site> eval-file <mounted-repo-path>/tools/fixtures/core-structures/verify-migration.php \
  --url=https://<site-domain>/matrix-fixture-roots/
bin/seed.sh <site> core-structures        # restore the corpus
```

The datetime end-to-end run needs no reseed — it builds and deletes its own draft rather than converting corpus wire, because the property it asserts is about the CONVERTER and the renderer, not about the corpus:

```bash
bin/wp.sh <site> eval-file <mounted-repo-path>/tools/fixtures/core-structures/verify-datetime-migration.php \
  --url=https://<site-domain>/matrix-post-meta/
```

It cannot assert byte-identical before/after the way `verify-migration.php` does: the pre-1.6 datetime renderers were deleted in the 1.6 consolidation, so the legacy tag has nothing left to render with. That half of the property lives in `tools/test/datetime-migration-test.php`, which mirrors the deleted read.

### Pattern cache (#99)

```bash
bin/wp.sh <site> eval-file <mounted-repo-path>/tools/fixtures/core-structures/verify-pattern-cache.php
```

No `--url` is needed: nothing here renders a tag, so there is no ambient context to be wrong about. The reconcile is deliberately context-free, which is the property that made it preferable to rebuilding the cache entry.

It needs GenerateBlocks **Pro** active and refuses to run without it, rather than reporting vacuous passes. Its destructive work happens on throwaway `wp_block` posts it creates and deletes, so the seeded `bws-fixture-legacy-wire` pattern keeps its pre-migration wire and no reseed is needed. That seeded pattern is browsable in the block editor's pattern inserter and editable at **Appearance → Patterns**: inserting it before a reconcile is the defect demo, since it seeds pre-migration wire into fresh content.

> **Cache-busting from `docker exec sh -c` needs a LITERAL token.** The env's usual `?nocache=$RANDOM` expands in bash; the container's `sh` leaves it EMPTY, so the URL is constant and LiteSpeed serves the pre-conversion page. That reads as "the migration changed nothing" when it changed everything. Use `?nocache=<something-unique>`.

Safe to re-run — upserts by slug; page content is regenerated every run. Seeding also merges a plugin-settings baseline into `bws_dynamic_tags_settings` — phone: global CC `1`, strip OFF (the phone matrix's default state); email: obfuscation OFF, so `{{email}}` output is stable between renders and a before/after sweep can compare bytes. That one is a FIXTURE default and not the product's, which ships obfuscation ON; the manifest entry owns why, and the rows that need it on turn it on and turn it back.

> **Reseed is additive — it never DELETES a key removed from the manifest.** If a fixture edit *drops* a field (e.g. the join dense↔sparse swap that moved the full `name_*` set from `jane-partner` to `tom-associate`), the removed keys stay on the old post as orphaned meta until cleared by hand (`wp post meta delete <id> <key>`, plus the ACF `_<key>` companion) or a fresh reseed on an empty DB. Verify with `wp post meta list <id>` after any field-removing change.
`seed.php` also installs `mu-plugins/bws-fixture-core-structures.php`, a loader stub whose include path is computed at seed time (nothing machine-specific committed), so the schema survives snapshot restores.

## Seeded surface (summary — manifest.php is authoritative)

- CPT `staff`, taxonomy `department` (post/page/staff).
- Matrix pages split **by source-state** (tag families accrete rows INTO each): `matrix-post-meta` (explicit reads: full field value set + src:site + src:ref), `matrix-terms-valid`, `matrix-terms-mixed` (one junk term), `matrix-terms-junk` (all junk → fallback); post `sample-event` (discovery edge cases); staff `jane-partner` (src:ref target).
- External-source corpus (#85): staff `fixture-root` (the `fixture` root's target) + staff `fixture-ref` (its relationship target, the only staff single with a department term) + page `matrix-fixture-roots` (the FR rows). See §External-source contract.
- Block pattern (`wp_block`) `bws-fixture-legacy-wire` (#99) — carries a pre-1.6 tag name so the converter always rewrites it, plus literal backslashes in both the block-comment JSON and a rendered code block so the meta layer's recursive unslash has something to damage. Browsable with no `blocks.php` row by construction.
- Table page (v31): `matrix-table` carries every `{{table}}` row of [`table-test-matrix.md`](../../test/table-test-matrix.md): TB (shape), TK (one row-set per resolved kind, the user kind inside a user query loop) and TP (presentation), over the `team_members` repeater `matrix-post-meta` owns, so an author can open a table control in the editor without that page's ~380 blocks. TB0, the one ambient `rows` control, stays on `matrix-post-meta`.
- Datetime page (v43, four rows more in v44, ten more in v45): `matrix-datetime` carries the D9 to D16 rows of [`datetime-test-matrix.md`](../../test/datetime-test-matrix.md), the merged `{{datetime}}` tag and the old tags' fixed family, over the fields `matrix-post-meta` owns (pinned by id), so it seeds no data of its own.
- Parent-step corpus (v32, [`fold-test-matrix.md`](../../test/fold-test-matrix.md) §F25): a three-level page chain `matrix-parent` > `matrix-parent-mid` > `matrix-parent-leaf`, a draft page `matrix-parent-draft` with a published page `matrix-parent-orphan` under it, a hierarchical `kb_topic` term chain (Regions > East > Coastal) and an attachment attached to the middle page. A blueprint that needs the same value-on-one, empty-on-the-other, one-relationship shape on its own post type copies the three entries into its own manifest rather than editing this one; §F25's intro says what the shape asserts. The seeder takes `post_parent` (posts, attachments) and a term `parent`.
- Query-loop corpus (v16): page `matrix-loops` (a term loop and a user loop) + the `department-workshop` term, assigned to no post. See §Query-loop corpus.
- Source-gate corpus (v13/v14): page `matrix-gate` + staff `gate-draft` (draft, owned by `fixture-author`) / `gate-private` (private) / `gate-public` / `gate-trashed` (trash), plus the `fixture-other-author` user. See §Source-gate corpus.
- Options page **Site Settings** with `organization_*` fields.
- Fixture user `fixture-author` (display name + bio) authoring `sample-event` → the author-archive context fixture (`/author/fixture-author/`, C3/C13).
- `sample-event` doubles as the date-archive fixture, kept categoryless. `department-sales` carries a description (C17).
- `access_tier` (v38): the blueprint's own taxonomy on pages and staff, with one `All Users` term on jane, tom and `matrix-post-meta`. The rows that hop `terms` off a ref'd post read it (jane and tom carry no department).
- join person-name surface: `name_*` parts (Staff Contact group) — dense on `tom-associate`, sparse (first+last) on `jane-partner`; `role` + `height_*` (incl. blank + zero probes) + a slot-1 `name_first` on `matrix-post-meta`. Both staff singles carry a `staff_join` content builder (the name J-rows as visible/editable GB blocks — full set on each, tom dense vs jane sparse); the post-arm J-rows (height/role/absorb) render in a Join section group on `matrix-post-meta`.
- Collision repeaters (Team / Product Features), two flex fields (Page Builder), registered-meta set (`bws_global_note`, `bws_page_only`, `subtitle`, `bws_cat_note`), `Break </script><b>x</b>` label probe, empty **Scratch** ACF group in the DB.
- Media: one seeded image attachment `fixture-photo` (deterministic solid-color PNG, idempotent by `_bws_fixture_slug` meta) + a `feature_image` ACF image field (return_format `id`) on `matrix-post-meta` — backs the FW-52 `{{image}}` editor rows.
- Ref-hop return formats, all THREE shapes ACF can hand back (manifest v6): `related_staff` (relationship, `id`), `related_staff_obj` (relationship, `object` → `WP_Post[]`) and `lead_staff_obj` (post_object, `object` → ONE `WP_Post`, the only shape that reaches the reader's non-array wrap). All carry the SAME targets, so the hop's output is an equivalence assertion with no new expected values (fold matrix RF1/RF2).
- Refs through a non-post field (v61, [`fold-test-matrix.md`](../../test/fold-test-matrix.md) §F27): page `matrix-refs` with the `Linked Records` group (two Taxonomy fields on `department`, two User fields, one ID and one Object format each, all pointing at `department-support` and `fixture-author`), plus two builderless pages, `refs-collision-term` and `refs-collision-user`, whose ids equal that term's and that user's. The seeder takes `import_id_of` (`term:<key>` or `user:<key>`) on a post and fails when the id is taken; `verify.php` asserts the match.

## External-source contract (#85, manifest v8)

The in-repo corpus for the registered-chain-root seam (spec [#80](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/80)), so the contract is exercised with **no second plugin installed** and the modifier migration has something reseedable to run against more than once.

| Piece | Where | What it is |
|---|---|---|
| `fixture` root | `fixture-source.php` + `schema.php` | The **class route**: a source registered on `bws_dynamic_tags_register_sources`, opted in with `is_selectable_root()`. Resolves the seeded `staff/fixture-root` post **by slug**. |
| `fixture_alt` root | `schema.php` | The **filter route**: a spec on `bws_dynamic_tags_chain_roots`, no source class. Resolves the seeded `sample-event` post by slug. |
| `fixture_*` migration entries | `schema.php` (init:21) | `bws_register_modifier_root_migrations( 'fixture', 'fixture', array( 'text' ) )` and nothing else — **no tag family is minted**. `register_modifier()` is deleted, so no modifier family is minted. Prefix and root key are the same string, which is what makes the seeded wire a faithful rehearsal of the rewrite; the converter matches stored strings and never needed the old tag registered. Seeded `fixture_*` wire therefore renders literally until it is converted, which is the post-retirement state this corpus is for. |
| Corpus rows | `blocks.php` → `/matrix-fixture-roots/` | FR1/FR2 the roots on a base tag and in a folded slot, FR3 the six migration shapes as unconverted `fixture_*` wire, FR4 each shape beside the base wire it must become. |

**Both roots resolve from seeded content, never from request state.** That is the whole reason they exist rather than the real external source being used here: that one reads request context, so a row through it cannot state its own expected value. These answer the same entity on every request, so every row has one.

**Three entities, three distinct values, on purpose.** The corpus page carries its own `role`/`main_line` and the **Support** term; the root target `fixture-root` carries different ones and **Sales** alone; its relationship target `fixture-ref` carries a third set and **Warehouse**. A rooted row that quietly fell through to the ambient entity therefore prints the wrong words rather than the right ones. (`fixture-ref` exists because the "relationship **and** taxonomy" shape needs a hop target that carries a term, and giving one to an existing staff single would have moved state other matrices read.)

Two rows behave in ways that look like faults and are not:

- **FR3.6 renders empty.** The modifier callback returns on `src:site` *before* reading either sidecar, so the shape has never rendered; its migrated form (FR4.6, sidecars dropped) does. This is the one mapping row that changes rendered output, and `verify.php` asserts the divergence so it cannot later be read as a regression.
- **No row reads `use:title`.** A modifier template's text core reads `key` and ignores `use` entirely, so `use:title` renders empty on `fixture_`, `term_` and `view_` alike. Pre-existing (issue #88); the rows read field keys so an equivalence pair cannot pass by comparing two empties.

Running the Tag Converter over the site rewrites the FR3 rows into base tags — that is what they are for. A reseed puts them back.

## Source-gate corpus (ADR 0007, manifest v13 + v14)

The fixture for the gate's two viewer-independent-and-not levels — EXISTS and VISIBLE (fold matrix [§F17](../../test/fold-test-matrix.md)). One page, `matrix-gate`, three staff singles differing in exactly one property, and three reference shapes:

| Piece | What it is |
|---|---|
| `gate_staff` | ACF relationship (return `id`) naming `Dana Draft` (draft), `Paul Private` (private), `Grace Published` — IN THAT ORDER. Anonymous readers get Grace, an administrator gets Dana, from identical wire |
| `stale_ref` | PLAIN post meta holding a genuinely deleted id ahead of Grace. Not ACF: ACF's own relationship formatter drops a dead id before the gate could see it, so an ACF-backed fixture would pass with the engine gate deleted |
| `via_draft` | Names the draft alone; the draft's `reports_to` is Grace. A chain through it is cut at the hop for a visitor and resolves for an administrator, which is what keeps the empty honest |
| `trash_ref` (v14) | PLAIN meta naming a TRASHED staff single (`Trish Trashed`) ahead of Grace. The one status where EXISTS passes and VISIBLE fails for EVERY viewer: WP maps `read_post` on trash toward `edit_post`, so a capability-only gate shows an administrator content no visitor can reach, and WP's own front end 404s a trashed permalink for both |
| `feature_image` (v14) | The seeded attachment, hopped onto AS A SOURCE. An attachment stores the internal `inherit`, so a gate testing the raw status column drops every attachment for logged-out visitors while showing it to logged-in ones. No other row can see this: plain `{{image}}` reads never enter the traversal pipeline |
| `post_author` on the draft (v14) | The draft is owned by `fixture-author`, and `fixture-other-author` (a second author-role user) is seeded beside it. Both arms are logged in and neither can read every draft, so OWNERSHIP is the only difference — the pair is what separates viewer-relative from logged-in-relative. An editor cannot serve as the negative: `edit_others_posts` reads the draft |

**THE ONLY FIXTURE HERE THAT READS DIFFERENTLY PER VIEWER**, and both readings are the assertion — a row that agreed across the two would mean the viewer-relative arm had been deleted. WP-CLI runs with no current user unless `--user` is passed, so a bare `render-tag` and a front-end curl are the anonymous arm while the block editor shows the administrator's. `verify.php` renders both arms off one ambient post rather than leaving it to whichever viewer a hand run happens to be.

The deleted id is created and force-deleted AT SEED TIME (`{DELETED_POST_ID}`): a hardcoded high number passes vacuously until the site's auto-increment reaches it, then fails. FORCE is the point of that deletion and is not interchangeable with trashing — a trashed post still EXISTS, which is the neighbouring row's fixture rather than this one's.

**`trash` is in seed.php's explicit status lookup list** for the same reason `draft` and `private` are: `WP_Query`'s `'any'` subtracts every `exclude_from_search` status, and a fixture the lookup cannot see is re-created on each reseed, with the duplicate taking the slug.

**Row labels must not contain `{{`.** A fixture label is a GB text block like any other, so a literal tag spelled inside one is parsed and rendered — F15.7's label named the text tag, resolved to nothing, and GB took the label block down with it, which reads as missing fixture.

## Query-loop corpus (manifest v16)

The fixture for tags rendered inside a query loop whose items are NOT posts — one page, `matrix-loops`, carrying a term loop and a user loop (loop matrix [§QL](../../test/loop-test-matrix.md)). They are one mechanism with two item shapes, which is why they share a page.

**It is the one page in the blueprint whose loops need a THIRD-PARTY plugin to run at all.** GB itself has no term or user query type; the co-resident query extension supplies both, which is why `env-versions.php` declares it required and `verify.php` fails rather than skips when it is absent. Without it every group here renders nothing and the page reads as broken.

| Piece | What it is |
|---|---|
| The `category` loop (QL1.1–QL1.3) | Restricted to the DEFAULT term, where the id collision is guaranteed by WordPress itself: Uncategorized is term 1 and the first post is post 1 on every install, so a bare tag of ours printed a real title from the wrong entity. Restricted by SLUG, not by id — the id is what makes the collision, but writing it into the query would pin the fixture to the number instead of to the install rule |
| The `department` loop (QL1.4) | The same leak with nothing to land on: the blueprint's own term ids (6/7/8 on the reference site) are carried by no post, so the read came back EMPTY. Kept because the two shapes looked unalike to a reader and are one defect. QL1.4b is its non-vacuity control |
| The user loop (QL2) | The two author-role users, ordered by display name — by ROLE rather than by id, since their ids are whatever the seed order produced. QL2.2 is a row with no tag: there is no explicit user source token, so QL1's middle read cannot be written, and a group with one read missing would otherwise look like a group with a broken row |
| `department-workshop` (QL3) | A department term assigned to no post, so `{{term_count}}` on it is a bare `'0'` — the fourth tag NOT OURS measured reaching the falsy-replacement guard, and the one that needed a term query loop before it could be pinned. Reachable ONLY with `hide_empty` off, which no other fixture sets, so it is invisible to every existing department row (each of those walks the terms assigned to a POST) |

**THE BARE-TAG ROWS WERE SEEDED WRONG ON PURPOSE** through blueprint v16, and the page snapshot held those leaked values, which is what made the fix's diff proof rather than assertion: exactly those cells moved and nothing else did. Since 1.19.0 they read the loop's own entity and their labels say what each should now print; the group's job is now to catch the leak coming back. **QL2.4 is the one row still expected empty** — `{{permalink}}` on a recognized user has no author analog to give, a deferred gap reached by a new route rather than a regression.

These loops carry the query extension's own `queryType` strings, which nothing under `includes/` does. Where that line sits, and why, is stated at `bws_fixture_gb_query_loop_blocks()`.

## Product corpus (manifest v21, flipped and extended in v22, FW-100)

The THIRD loop item shape, on its own `matrix-products` page ([§QLP](../../test/loop-test-matrix.md)). It was the first one recognition REFUSED — a WooCommerce product record is a plain `stdClass` with a lower-case `id`, so `bws_classify_loop_item()` answered unknown and every bare tag of ours inside the loop rendered nothing — and the empty rows were the SUBJECT rather than a broken fixture, the same staging pattern §QL used one recognition rule earlier. **1.20.0 shipped the rule and those rows flipped to the product's name and permalink** (v22), measured against the v21 baseline.

| Piece | What it is |
|---|---|
| `products` (3) | Adjustable Desk Riser, Cable Management Kit, Workshop Tool Chest — distinct names, SKUs and prices, ordered deterministically by the loop's `orderby:title ASC` rather than by the extension's `date DESC` default (the seed inserts all three in one run, so a date order is whatever that run's second granularity produced) |
| `page-matrix-products` | Seven rows in two groups. §QLP1 runs the extension's Product Query: two reads of ours that now carry values, plus two non-vacuity rows from two DIFFERENT vendors, because a loop that never ran would otherwise look identical from the page. §QLP2 (v22) runs the SAME three products through an ordinary `WP_Query`, whose items are `WP_Post` objects — the control that separates a working recognizer from a working query extension |
| `product-desk-riser`'s own page (v22) | One of the three carries a `content_builder` and a `product_note` meta, so its DESCRIPTION holds the ambient rows ([§C-PROD](../../test/context-test-matrix.md)) and `/product/adjustable-desk-riser/` becomes a snapshot page. One product and not three: the ambient route does not vary per product |

**Seeded through WooCommerce's own CRUD, not through section 4's posts loop**, and that is not a style preference: the loop queries via `wc_get_products()`, which needs a `product_type` term, a resolved `_price` and a `wc_product_meta_lookup` row that `wp_insert_post()` writes none of. A hand-built product post seeds a loop that runs zero times. Idempotent by SKU (`wc_get_product_id_by_sku`), since WooCommerce already enforces SKU uniqueness.

**Its own page rather than a fourth group on `matrix-loops`**, for two reasons that are not the obvious one: WooCommerce's chrome was already in the snapshot baseline, so a new page adds a snapshot file and moves none of the existing ones; and QL3's note records an unexplained GBQE gap that appears on a SECOND loop of the same kind on one page, which a fourth loop beside three others would be measuring alongside its own subject.

Requires WooCommerce ACTIVE. Absent, `seed.php` skips the products with a log line and the page renders an empty loop.

**Two pieces of WooCommerce state are load-bearing and invisible from the pages they serve** (both v22, both measured 2026-09-14 and both recorded in [`docs/coresident/woocommerce.md`](../../../docs/coresident/woocommerce.md)). Coming-soon mode is switched OFF in `wp_options`: it defaults on for a store whose setup wizard never ran and serves every store URL as a launch placeholder, which `/matrix-products/` cannot see because that is an ordinary page — so a product loop passes while the product's own page shows no product at all. And the related-products block is removed in `schema.php`: it orders by `RAND()` and is shuffled again on top, so the product single reordered its own related list between two consecutive captures and could never hold a baseline.

## Per-item link corpus (manifest v27, FW-85)

The fixture for a fanning tag whose every value is its own anchor (text matrix [§T11](../../test/text-test-matrix.md), and since FW-136 the `try_` twins of two of its rows — fold matrix [§F9b](../../test/fold-test-matrix.md) F9b.4b/F9b.4c, LK.5 and LK.6 on the page). One page, `matrix-links`, and the whole corpus is about DESTINATIONS: a harness can assert that three anchors came out, but only a page can say whether the second one points at the second entity.

| Piece | What it is |
|---|---|
| `link_term_host` | The term arm, reached by a HOP. The page carries no department term of its own: `/matrix-loops/` QL3.2 prints every department term's count, so an assignment made here moves that baseline — measured by making it (2026-09-21, Support 6 → 7 and Warehouse 3 → 4 while it stood). The rows hop to `/matrix-terms-mixed/` and walk the three departments it already carries. The manifest's `post_terms` note owns the numbers, including which QL3.2 movement is this one and which is not |
| `link_staff` | PLAIN meta naming three staff singles, ALL of which carry a `profile_url`. Backs both post arms: the permalink row and the URL-field row print the same three names and differ only in where they point |
| `link_staff_gap` | The same shape with `staff-fixture-root` in the MIDDLE, the one staff single with no `profile_url`. Middle and not last: a linkless value at either end also passes a build that wraps all-but-one |
| `profile_url` | An external address per entity, deliberately UNLIKE the staff permalink. A key-mode read that fell through to the permalink route would otherwise print a row that still looks right |

**Give `staff-fixture-root` a `profile_url` and LK.4 stops being a mixed list** — it becomes three anchors, silently, and the row that says an unresolvable value costs only its own link is gone. The manifest states that where the absence lives.

## Known gaps

- **§V17 tier-3b (degenerate term context)** — not seedable via a normal term archive; needs a deliberately broken one. Deferred, tracked in the fixture-testbed plan. Hardest fixture in the set.
- Complex styled/structural review surfaces are NOT generated — hand-build in the editor once, then snapshot (block-generation pin in the fixture-testbed plan).
