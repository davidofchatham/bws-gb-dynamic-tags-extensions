# core-structures version history

One entry per `version` of [`manifest.php`](manifest.php), newest first. A version bump adds its entry here, not in the manifest. Entries v62 to v3 were moved verbatim from the manifest's comments, which held no v2 entry.

## v71

ROWS OF CORE'S LOOPS (#223, #224) - a new page, `matrix-core-loops` (§CW1 to §CW4), and three rows CW5 to CW7 on the query-context element. Additive; the new page's snapshot is new, and the seven context snapshots move.

## v70

SITE IMAGE OPTIONS (#193) - the `Organization` options page gains `org_logo_array`, `org_logo_url`, and `org_logo_id`, one attachment in each ACF return format, and `matrix-post-meta` gains section SS9 (`src-site-test-matrix.md`).

## v69

A `refs` STEP THAT LANDS ON USERS (FW-203) - `matrix-refs` gains the User field in its array format (`account_manager_arr`), a multiple User field stored Other Author first (`reviewers`), a User sub-field in each Credits row (`credit_reviewer`), and plain meta holding two user ids (`plain_user_ids`), with section F29 (nineteen rows). Both fixture users gain plain user meta `author_job_title`. The seed gains a `user:<key>` token for plain meta. Additive; that page's snapshot moves, no other page's.

## v68

A `refs` STEP THAT LANDS ON TERMS (FW-203) - `matrix-refs` gains a `Credits` repeater (a Taxonomy sub-field per return format, two rows naming different departments), a Taxonomy field on the Sales term (`dept_partners`), on the options page (`org_home_dept`) and on `fixture-author` (`author_home_dept`), and plain meta holding two term ids (`plain_dept_ids`), with section F28 (thirteen rows). The seed gains a `term:<key>` token for plain meta. Additive; that page's snapshot moves, no other page's.

## v67

DOT-PATH QUERY LOOPS (FW-207) - the `Duty Roster` group gains `duty_cover`, a Group field holding the repeater `cover_shifts` (a text, a d/m/Y Date Picker and a Taxonomy sub-field), seeded on page-matrix-repeaters, and `matrix-loop-rows` gains sections LR7 to LR9: GB Pro repeater loops whose `meta_key` is a dot path. Additive; the loop page's snapshot moves, no other page's.

## v66

THE STATED FALLBACK ON EVERY EMPTY `{{content}}` READ (#192) - `matrix-content` gains section CT11 (ten rows). No data change. That page's snapshot moves, and so does `matrix-self-excerpt`, whose CT10 rows now print their fallback inside the generated excerpt.

## v65

WHOLE DATE-TIME RETURN FORMAT (#213) AND A LEADING AM/PM (#212) - the `Event Schedule` group gains `event_timestamp` (Date Time Picker, return format `U`), seeded on page-matrix-post-meta, and `matrix-datetime` gains section D16 (three rows). Additive; the datetime page's snapshot moves, no other page's.

## v64

FLEXIBLE-CONTENT QUERY LOOP (FW-204) - `matrix-loop-rows` gains LR6.1, a GB Pro repeater loop over `matrix-repeaters`' `duty_log` Flexible Content field. No data change; that page's snapshot moves, no other page's.

## v63

FLEXIBLE-CONTENT ROW DEFINITIONS (FW-204) - the `Duty Roster` group gains a `duty_log` Flexible Content field with layouts `inspection` and `drill`, each a `log_date` Date Picker under its own return format (d/m/Y, Y.m.d), seeded on page-matrix-repeaters, with row F23.9. Additive; that page's snapshot moves, no other page's.

## v62

NESTED-ROW DEFINITIONS (FW-204) - `duty_roster` > `shifts` gains `shift_date` (Date Picker, return format d/m/Y) and `shift_team` (Taxonomy on `department`), seeded on page-matrix-repeaters, with rows F23.7 and F23.8. Additive; that page's snapshot moves, no other page's.

## v61

REFS THROUGH A NON-POST FIELD (#184) - a new `Linked Records` ACF group on pages (two Taxonomy fields on `department`, two User fields, one ID and one Object format each), a new `matrix-refs` page (builder `matrix_refs`, fold-test-matrix.md §F27) carrying them, all pointing at `department-support` and `author-fixture`, and two builderless COLLISION pages whose ids are forced to that term's id and that user's id through a new per-post manifest key, `import_id_of` (seed.php fails the seed when the id is taken). Without them a `refs` step that reads term or user ids as post ids finds no post and prints nothing, which is also the right answer. Additive; no existing row names any of it.

## v60

LITERAL TEXT IN A FORMAT (FW-201) - D15 on the datetime page, twelve rows: a Date/Time Separator with letters on a single read, both kinds of range and Return As, and a custom Format with escaped words, as written and under Return As; two guard rows. Reads matrix-post-meta's fields by id, no data of its own; the datetime page's snapshot moves, no other page's.

## v59

SELF-EXCERPT (#180) - a new `matrix-self-excerpt` page (builder `matrix_self_excerpt`, content-test-matrix.md CT10) whose own content holds `use:excerpt` reads and carries no manual excerpt. Additive; no existing row names it.

## v58

MEDIA ROOT (FW-197) - three more attachments, the first NON-IMAGE ones (a PDF, an audio file with a thumbnail, an audio file without; ids 900006 to 900008, new manifest keys `mime`, `bytes` and `thumbnail` on an attachment), and a new `matrix-media-root` page (builder `matrix_media_root`, media-root-test-matrix.md) reading `src:media,<ID>`. Additive; no existing row names any of them.

## v57

a TIMED `team_members` sub-field `next_call` on the matrix-loop-rows rows (§LR1.9).

## v56

LOOP-ROW SOURCES (FW-194) - a new `matrix-loop-rows` page (builder `matrix_loop_rows`, loop-test-matrix.md §LR) carrying its own two `team_members` rows, and an options-page repeater `org_holidays` (new field in the site-settings group, two rows). Its rows are GB Pro repeater query loops in every shape the enclosing-loops record handles: on this page, on matrix-post-meta by id, an `option` loop, an offset, one row per page, nested in a GBQE term loop and in a post loop, each reading date sub-fields whose return format now reaches the read. Additive; no existing row names the page or the field, and matrix-post-meta's F9c.8 label moves with its output.

## v55

DATE-ONLY BESIDE A TIMED SIDE (FW-195) - a new date-only `event_day` field on page-matrix-post-meta, on event_datetime's day, and D14 on the datetime page: ranges pairing a date-only side with a timed one, same day and different days, in both orders. Additive; the datetime page's snapshot moves, and D10.6's label.

## v54

REPRODUCIBLE SEED (env FW-27) - each attachment gets a pinned `id` (900001 to 900005), and seed.php dates every post and product the manifest leaves undated by its manifest position, and writes post content only after every post exists (a first seed had skipped the rows naming a later post). No row is added or removed; list order, publish dates and the ids `as:id` rows print move.

## v53

try_ FALLBACK LINK rows (FW-191 ticket 04) - LK.31 to LK.36 on matrix-links, `try_text` and `try_datetime` whose every attempt reads a field no entity carries, so each prints its stated fallback: linked when every attempt read the same one entity (two fields of one post, a slot that resolved nothing beside a pinned post), plain for this page then the site, and for a slot that read two staff posts. Additive; reads only state v27 already seeds.

## v52

DATETIME FALLBACK LINK rows (FW-191 ticket 03) - LK.21 to LK.30 on matrix-links, `{{datetime}}` and the two old date tags reading a `missing_dt_field` no entity carries, so each prints its stated fallback: linked when the read reached one entity (pinned post, pinned term, one related post, no src, src:site), plain for a fan of two, repeater rows and a now-only read; D9.66's label moves from unlinked to linked. Additive; reads only state v27 already seeds.

## v51

FALLBACK LINK rows (FW-191 ticket 02) - LK.11 to LK.20 on matrix-links, `{{text}}` reading a `nickname` no entity carries, so each prints its stated fallback: linked when the read reached one entity (pinned post, pinned term, one related post, one srcTermIn term, no src, src:site, newTab), plain for a fan of two, repeater rows and an empty URL field. Additive; reads only state v27 already seeds.

## v50

DATETIME try_ per-slot reads (FW-193) - D12 rewritten per slot (the read rides each attempt as key(...) / use(...), a slot with no read reuses the previous one) plus D12.13 to D12.24, and F5.8 / F5.9 in the per-slot form.

## v49

DATETIME read-control notices (FW-81) — D6.5 on the datetime page, four rows to open in the editor: a key entry no read takes, a third `+` field, a key entry past the most reads, and a clean range beside them.

## v48

DATETIME try_ (FW-81) — D12 on the datetime page, twelve rows of `try_datetime` (the first attempt that reads wins, a range, a `+` join, a verb, the fallback once, the link following the winner, and the two old try_ forms as twins), and F5.8/F5.9 on matrix-post-meta, the twins of F5.4/F5.5. Additive; those two pages' snapshots move, no other page's.

## v47

DATETIME verbs (FW-81) — D11, the `use` read list: `published`, `modified` and `now` alone, mixed with a field in each order, on a term and the site (where a post verb prints the fallback), and the mismatch and old-tag cases. `page-matrix-post-meta` PINS its published and modified dates (new `post_modified` manifest key; the seed writes it last, because every reseed's wp_update_post would otherwise move it to now), the only way a visible row can state a post date. The page's own snapshot moves, and so does matrix-datetime's.

## v46

DATETIME page, one time display (FW-81, #164) — D10, fifty-two rows in sixteen cases, each case rendered through the old single tag, the old range tag and the merged tag, so a case that splits by tag is the defect; plus the expectation labels of the rows whose output the unification changed (D8.4, D8.6, D9.14, D9.15, D9.21, D9.30, D9.32) and D9.54/D9.56, which now tell the range family apart by reading BOTH entries of a `key:a;b` instead of by the meridiem case. Additive rows; the page's snapshot moves, and so does matrix-post-meta's.

## v45

DATETIME page, ten rows more (GH #163) — D9.58 to D9.67, a pinned post and a pinned term each given a `fallback` and an empty read (plus two value-wins controls, a `linkTo` row and a no-fallback row), so the stated fallback is pinned on a visible block. Additive; the page's snapshot moves, no other page's.

## v44

DATETIME page, four rows more (FW-81) — D9.54 to D9.57, an old datetime tag and its `try_` twin each given the key spelling of the OTHER family, so the fixed family is pinned on a visible block. Additive; the page's snapshot moves, no other page's.

## v43

DATETIME page (FW-81) — `page-matrix-datetime`, a new `matrix_datetime` builder carrying the merged `{{datetime}}` rows (datetime-test-matrix.md D9), each pinned to matrix-post-meta's fields by id, so no data of its own. Additive; no existing row names it and no existing page moves.

## v42

FEATURED-IMAGE pair (try_ hint ticket 06) — `page-matrix-featured` carries the seeded `fixture-photo` as its featured image (new `thumbnail` manifest key, an attachment slug) and `page-matrix-featured-child` is its child with none, so `use(featured)` has a value to read on a page, on its parent, and nowhere (the child alone). Before this no seeded post had a featured image, so every `use(featured)` row could only render empty and a bare-versus-stated `use` could not be told apart for `try_image`. Neither page carries a builder, so neither is a snapshot page. Additive; no existing row names either.

## v41

CORE-BLOCK KINDS, `core/freeform` leaves the built-in map and the settings baseline's `core_blocks` — the editor never saves a Classic block with `<!-- wp:freeform -->` delimiters (measured in the block editor 2026-11-02), so editor-made Classic content parses with no block name and no setting reaches it. `matrix-core-blocks` loses CB7.29, CB7.32 and CB7.35 (the delimited form); CB7.36 and CB7.37 (undelimited, printed literally) stay as the control (core-block-test-matrix.md N4). The page's snapshot moves, no other page's.

## v40

CORE-BLOCK KINDS, container / unrestricted / navigation-link / freeform — the settings baseline `core_blocks` gains `core/group`, `core/html`, `core/navigation-link` and `core/freeform`, and `matrix-core-blocks` gains CB7.24 onward (a group around a not-enabled core/image and around an enabled paragraph, core/html, navigation-link inside core/navigation, the Classic block in both stored forms). No new entity; the page's snapshot moves, no other page's (core-block-test-matrix.md CB7).

## v39

CORE-BLOCK KINDS, text-holding blocks — the settings baseline `core_blocks` gains `core/verse`, `core/preformatted`, `core/code`, `core/pullquote`, `core/details`, `core/file` and `core/read-more`, and `matrix-core-blocks` gains CB7 (the text, content and table tags in each, the link wrap in file and read-more); the unselected controls CB1.6, CB1.7 and the CB6.4 survey row move from verse/preformatted to `core/image` (the tag in its caption). No new entity; the page's snapshot moves, no other page's (core-block-test-matrix.md CB7).

## v38

the blueprint's OWN `access_tier` taxonomy and its one `All Users` term, on jane, tom and `matrix-post-meta` (FW-145). The rows that hop `terms` off a ref'd post had read a taxonomy owned by a co-resident plugin, which the plugin then replaced; the rows now read this one, under a name of their own, and every `portal_visibility` in a row or matrix became `access_tier`. No rendered value is meant to move except the rows that went empty when the old taxonomy vanished.

## v37

the seeded `widget_block` instance 9001 gains a third paragraph, `Team: {{text src:site|fixed:Varsity|fallback_text:none}}`, a REGISTERED tag carrying a legacy option (migratable by the Migration Tool, and it reads a site-level value, so it renders "Varsity" in a widget before and after a migrate), and `matrix-core-blocks` gains CB6.16, the same string in a selected core paragraph (core-block-test-matrix.md CB6; grill 2026-10-29). Additive; the page's snapshot moves by that one row.

## v36

the seeded `widget_block` instance 9001 gains a second paragraph holding a deprecated tag (`post_custom_datetime_single`) and an unregistered one (`bws_fixture_unregistered`), and `matrix-core-blocks` gains CB6.6 and CB6.7, the same two strings in a selected core paragraph (FW-73 ticket 02; core-block-test-matrix.md CB6). Additive; the page's snapshot moves by those two rows.

## v35

`sms_number` +19195550134 on `page-matrix-core-blocks` (the digits-only stored form a `tel:` link in a core button can use; core-block-test-matrix.md CB4.9). Additive.

## v34

CORE-BLOCK TAGS corpus (FW-156) — a new `matrix-core-blocks` page (blocks.php 'matrix_core_blocks'), the visible half of core-block-test-matrix.md, plus the state its rows read: `role` / `main_line` / `contact_email` and a two-row `team_members` on the page itself (row roles differ from the page's, so a loop row that read the page prints the wrong word), three plain-meta {{content}} values (a two-line bare one, a formatted one, one carrying inline tags), and an unassigned `widget_block` row (the survey's block-widget arm; no sidebar holds it, so nothing renders it). The settings baseline now selects five core block types in `core_blocks` (paragraph, heading, list item, table, button). Every other fixture page holds no tag in any of them (measured by building each builder's content and scanning its core blocks; the one hit is the `wp_block` pattern, which no page renders), so no existing snapshot should move. Additive.

## v33

BLOCK-LEVEL {{content}} corpus (FW-144) — `department-annex` (a term whose description is two paragraphs with inline markup, assigned to no post), a manual `post_excerpt` on `page-matrix-content` (seed.php now passes it), and two plain-meta values on that page, one bare and one already formatted, so every {{content}} read path that arrives unwrapped has a row (matrix-content CT9). Additive; the new term joins the term loops that run with hide_empty off.

## v32

PARENT-STEP corpus (FW-169) — a three-level page chain (`matrix-parent` > `-mid` > `-leaf`), a hierarchical-term chain in a NEW `kb_topic` taxonomy (Regions > East > Coastal; schema.php says why it is not `department`), an attachment attached to the middle page, a published page under a DRAFT page (the gate row), and the plain-meta relationship `related_page` on the leaf pointing at the middle page. The leaf's `main_line` is EMPTY and the middle page's is set; fold matrix §F25 owns what that buys. Seeder gains `post_parent` (posts, attachments) and term `parent`, and `post_terms` now follows each term's own taxonomy. Additive; no existing row names any of it, and `main_line` on the new pages is the only existing field key written.

## v31

TABLE PRESENTATION page — `matrix-table` (blocks.php 'matrix_table'), `{{table}}` presentation rows over the repeater matrix-post-meta owns; additive, no seeded data.

## v30

TERM SCALAR READ corpus (#143) — on the `sales` department term, three ACF image fields (`dept_logo_array`/`_url`/`_id`, one per return format, all the seeded `fixture-photo`) and a single `post_object` returning Post ID (`dept_liaison` → staff-jane-partner), the scalar twin of the relationship `dept_lead`. A term read that asks array-preserving alone drops the URL, the ID and the bare post id, so these are the rows that tell the two-pass read from it. Visible on the term-archive context element and on /matrix-pinned-roots/ (§F20). Additive; no existing row names any of the four keys.

## v29

AUTHOR IMAGE corpus (#144) — an ACF `Author Details` group on users (`author_photo_array`/`_url`/`_id`, one per ACF image return format) plus a plain-meta `author_photo_plain`, all on `fixture-author` pointing at the seeded `fixture-photo`; and the visible C-rows that read them on the author archive. ACF stores the attachment ID in user meta whichever format a field returns, so the trio buys a pin on "the stored value, not the formatted one" rather than three different shapes. Additive; no existing row names any of the four keys.

## v28

EMAIL OBFUSCATION seeded OFF (FW-137) — one key in the `bws_dynamic_tags_settings` baseline, sitting beside the phone pair that was already there. `antispambot()` flips a coin per CHARACTER, so an obfuscated `{{email}}` differs from ITSELF between two renders of one build, and a before/after `render-tag` sweep reports one address under two encodings as confidently as a regression — measured during FW-136 ticket 02, where the first parity sweep returned 83 such phantom cells. Seeds NO new entity and moves NO baseline: all 23 snapshot pages pass with the toggle in either position, because the snapshot normalizer decodes ASCII numeric references once (page-snapshot-normalize-test.php §P9) and OFF is the degenerate encoding. A FIXTURE default only — the plugin still ships obfuscation ON. The rows whose expectation text named the encoding (src-site §EM6.1/§EM6.9, fold §F7c.5/§F9.5f) are reworded in the same commit, and §R6.9 reverses direction: it is now the row that turns the toggle ON and back.

## v27

PER-ITEM LINK corpus (FW-85 ticket 03) — a new `matrix-links` page (blocks.php 'matrix_links') plus the state its rows read: three plain-meta reference lists on the page (`link_term_host`, `link_staff`, `link_staff_gap`) and a `profile_url` plain meta on three staff singles, with `staff-fixture-root` deliberately carrying none. Per-item link wrapping shipped with no rendered page at all: the harness pins the markup, but "each value is an anchor to its OWN entity" is a claim about hrefs, and a link pointing at the wrong sibling reads identically to a correct one unless every entity in the list has a DISTINCT destination — which is what this corpus buys and what no existing page could supply. Its own page rather than more rows on matrix-post-meta, because that page already carries ~380 blocks and every family's rows, and this concern needs the term, post-permalink and URL-field arms side by side. `profile_url` deliberately is NOT a permalink, so a key-mode read that fell back to the permalink route prints a different href rather than the same one. The page is assigned NO department term and its term arm hops to /matrix-terms-mixed/ instead: every department term's count is printed on /matrix-loops/ (QL3.2), so a direct assignment moves a baseline this change has nothing to do with — measured, not assumed. Additive; no existing row names any of the three reference lists, `profile_url` or the new page, and no existing row's VALUE is produced by anything this version seeds (the two QL3.2 term counts the baseline re-records moved because their cached counts were stale, which the commit states).

## v26

NESTED REPEATER corpus (FW-74 ticket 08) — the `duty_roster` repeater whose rows each carry a `shifts` repeater, on a NEW `matrix-repeaters` page (blocks.php 'matrix_repeaters'), the visible half of fold-test-matrix.md §F23. The engine has admitted `meta_row` as a `rows` input since 1.17.0 and the arm has read rows since 1.21.0, but NO blueprint post carried a repeater inside a repeater, so the nested case was reachable only as a MISS: F9c.4 states a nested source and passes by finding nothing, which reads the same whether the nested read works or is broken. Its own page rather than more rows on matrix-post-meta, because that page already carries ~380 blocks and every family's rows, and a nested repeater needs its own field group anyway (a sub-repeater on `team_members` would become a {{table}} column and move the TB rows). Four shifts across two members, interleaved, so the fan-out ORDER is readable off the rendered string. Additive; no existing row names `duty_roster`, `shifts` or the new page.

## v25

DATETIME row targets (FW-74 ticket 06) — `contract_start`/`contract_end`/`review_dmy` sub-fields on the matrix-post-meta `team_members` rows. A PAIR, because `{{datetime_range}}` is a separate family with its own refusal call site and one date field cannot exercise it. `review_dmy` is the RETURN-FORMAT probe: its two values are chosen so row 1 is ambiguous to a format-agnostic parse and row 2 is not — the format's effect is READABLE off the page instead of asserted. Additive; no {{table}} column, no F9c row and no loop row names any of the three.

## v24

IMAGE row targets (FW-74 ticket 05) — `photo`/`photo_id`/`photo_url` sub-fields on the matrix-post-meta `team_members` rows, plus the two attachments they point at. ONE picture per row through ACF's three image return formats, because the format decides the stored shape and the array one is the shape the string read seam drops — a single-format fixture would pass while the read that matters stayed broken. Row 1 and row 2 carry DIFFERENT attachments and neither is the page's own `feature_image`, so 'the read is the ROW's' and 'the collapsing read takes the FIRST row' are both readable off the output rather than asserted. Additive; no {{table}} column, no F9c row and no loop row names any of the three keys.

## v23

COMPOSING-TAG row targets (FW-74 ticket 04) — `email` and `phone` sub-fields on the matrix-post-meta `team_members` rows, distinct per row. {{email}} and {{phone}} VALIDATE what they read and drop what fails, so every existing sub-field on that repeater is prose that renders empty whether the row arm ran or not: there was no fixture that could tell a working arm from a dropped value, which is the one thing these rows buy. Distinct values per row so the list seam's slice and `sep` are readable off the output rather than asserted. Additive; no {{table}} column, no F9c row and no loop row names either key.

## v22

AMBIENT PRODUCT surface + the ordinary-post-query control (FW-100, 1.20.0). Two additions, both product-side: `product-desk-riser` gains a `content_builder` ('product_single') and a `meta` map (`product_note`), so ONE of the three products carries our tags in its own description and becomes a NEW snapshot page at /product/adjustable-desk-riser/ (context matrix §C-PROD); and `matrix_products` gains a QLP2 group running the SAME three products through an ordinary WP_Query narrowed to post_type=product. The ambient rows exist because "no post-type gate exists in the read path, so a product single needs no code" was an expectation derived from the code's shape and this repo does not take that as evidence. QLP2 exists because QLP1 alone cannot separate a working recognizer from a working query extension. Also in this version and NOT a blueprint change: QLP1.1/QLP1.2 flip from empty to the product name and permalink, because 1.20.0's recognizer accepts an object-shaped item that names a post — the flip against the v21 baseline is the measurement. `page-snapshots.php` now selects products by `content_builder` the way it already selects posts, so the two builderless products stay out of the set. Additive; no existing row names `product_note` or either new page.

## v21

PRODUCT LOOP corpus (FW-100) — a `products` section seeded through WooCommerce's own CRUD (wc_get_products() will not return a hand-built post) plus the `page-matrix-products` page (blocks.php 'matrix_products'), the visible half of loop-test-matrix.md §QLP. The THIRD loop item shape and the first one we refuse: a product record is a bare stdClass with a lower-case `id`, so bws_classify_loop_item() answers unknown and every bare tag of ours inside the loop renders empty. The rows are seeded against that refusal ON PURPOSE — same method as v16's leaked bare rows, one recognition rule later: the baseline records the empty so whatever ships for FW-100 has a before to diff against rather than an assertion. Additive; the page is new and no existing row names a product. Requires WooCommerce ACTIVE (env-versions.php already declares it required); absent, the product section SKIPS with a log line and the page renders an empty loop.

## v20

PINNED-ROOT chain step (FW-39, §F20) — 'dept_lead' term-meta field on department-sales (post_object -> staff-tom-associate), the ONE term field resolving a POST-slug reference rather than the other way every other term-hop field in this group runs. Makes `term,<sales-id>;refs,dept_lead` expressible: a relationship step off a PINNED term root, resolved in seed.php's dedicated post-reference pass (posts do not exist yet when term_fields normally seeds, in section 3). Also adds the 'page-matrix-pinned-roots' page (blocks.php 'matrix_pinned_roots'), the visible-block half of fold-test-matrix.md §F20. Additive; no existing row names 'dept_lead' or the new page.

## v19

ALL-DAY RANGE END fields — `event_allday_end` (same-day) and `event_allday_end_multi` (multi-day), both 23:59, both paired with the existing `event_midnight` as the start. They exist because the all-day encoding 00:00-23:59 rendered a stray end time (#126) and NOTHING in the blueprint could spell it: every seeded end was either a real time or 00:00, so the end-of-day sentinel had no fixture and the defect was invisible to every matrix row. Two fields, not one, because same-day and multi-day are different code paths (bws_format_time_range vs bws_format_multi_day_range) and the multi-day half carried the same bug while the issue said it did not. Additive: no existing row names either key.

## v18

THE CONTEXT ELEMENT + the home-lead post. `elements` seeds a GP block element (block type `hook`, at generate_after_header) carrying a bare {{title}} and {{content}} row, scoped by GP's own display conditions to blog + archive + search + 404 and deliberately NOT to singular — the query contexts cannot carry page content, so an element is the only visible surface they have, and excluding singular keeps ten baselines still while six move. `post-home-lead` owns the latest-posts home: {{content}} there reads the main query's first post, which was another plugin's zero-byte fixture, so the row pinned empty and proved nothing. Date-archive rows now require an explicit `date_archive` opt-in rather than following any pinned date, or the second pinned post would add an archive baseline made of other plugins' content.

## v17

CONTEXT PAGES + a pinned date. `context_pages` declares the four URLs that exist because of a request shape rather than a post (404, search, latest-posts home, author archive) so the page-snapshot instrument can reach them; each states the body class its page must carry, because there is no permalink to check a declared URL against and a degraded archive normalizes into a clean-forever 404. Separately `post-sample-event` gains `post_date`, the first pinned date in the blueprint: that post's date IS the date archive's URL, so a site seeded from scratch put the archive somewhere the C1/C11 rows do not look. Reseeding never moved it (wp_update_post preserves a date nobody passes), which is why a fixture that only worked on one machine's July seeding went unnoticed. Both additive; absent `post_date` still means seeded-at-insert.

## v16

QUERY LOOP corpus — the `matrix-loops` page (term loop + user loop, loop matrix §QL) plus `department-workshop`, a department term assigned to no post. The page is the first fixture whose loops iterate something other than posts, which is the whole point: a term or user loop is where a co-resident query extension feeds the loop item's id to `generateblocks_dynamic_tag_id`, and a bare tag of ours consumes it as a POST id (term 1 = post 1 on every install). The bare rows were therefore seeded WRONG, and their FIRST snapshot baseline recorded the leaked values so the fix's diff would be proof rather than assertion; item-shape recognition landed in 1.19.0 and they now read the loop's own entity. CORRECTED IN PLACE rather than in a new entry: `version` was deliberately not bumped for that fix (no data-contract change, and external blueprints pin the number), so there is no v17 line to carry the correction and a present-tense claim about seeded-wrong rows would otherwise stand as current. The term is additive and reachable by nothing else: every existing department read walks the terms ASSIGNED TO A POST, and a term query loop meets an unassigned term only with `hide_empty` off. It exists so `{{term_count}}` can be pinned at zero — the fourth tag NOT OURS measured reaching the falsy-replacement guard, and the one no page could carry before this one.

## v15

ZERO-GUARD loop sub-field — `qty` on the matrix-post-meta `team_members` rows ('0' then '4'), plus its schema sub-field. Makes {{loop_item key:qty}} expressible inside the existing repeater loop, which is the SECOND GB Pro tag reaching the '0' guard (text matrix T5.5). Additive: no {{table}} column and no F9c row names the key, so every existing row on that repeater is unmoved.

## v14

SOURCE GATE corpus, second pass (1.18.0) — the three shapes v13 could not reach, each one a case where the gate's answer is NOT "is the status in a list". TRASHED (`staff-gate-trashed`, reached through the plain-meta `trash_ref`): the only status where EXISTS passes and VISIBLE fails for EVERY viewer, administrators included — WP maps `read_post` on trash toward `edit_post`, so a capability-only gate renders it to editors and to nobody else, and WP's own front end renders it to no one at all. ATTACHMENT (`feature_image` on the gate page, hopped onto as a SOURCE): an attachment stores `inherit`, an INTERNAL status, so a gate testing the raw column drops every attachment for logged-out visitors while showing it to logged-in ones; invisible to every other row because plain {{image}} reads never enter the traversal pipeline. OWN DRAFT (`post_author` on `staff-gate-draft`, plus the `author-other` user): seed.php runs as an administrator, so a draft it authors itself can only be read by someone who can read every draft — the owner arm and the different-author arm are what separate viewer-relative from logged-in-relative, and the existing editor cannot serve as the negative because `edit_others_posts` reads the draft. Additive; `trash` joins the seed's explicit status lookup list, or a trashed fixture is re-created on every reseed.

## v13

SOURCE GATE corpus (1.18.0, ADR 0007) — three staff singles that differ ONLY in readability (`staff-gate-draft` draft, `staff-gate-private` private, `staff-gate-public` published) plus the `matrix-gate` page that references them, in that order, through `gate_staff`. The gate is viewer-RELATIVE, so the same tag on one page is two assertions: anonymous reads the published target, an administrator reads the draft (fold matrix §F17.1/§F17.2). `via_draft` points at the draft alone, so a chain THROUGH it is cut at the hop (§F17.4) while the draft's own `reports_to` proves the hop target is reachable when the viewer may read it (§F17.5). The third shape is EXISTENCE, not visibility: `stale_ref` is PLAIN meta (no ACF field — ACF's formatter drops a deleted post before the gate could see it) holding a genuinely deleted id ahead of a live one, seeded by creating a post and force-deleting it (§F17.3). Additive; post_status is a new per-post manifest key, absent = publish.

## v12

FIRST-USABLE corpus (slice A, ADR 0007) — `charter` term field seeded on department-warehouse ALONE (the last term alphabetically, so the §F15 term walk meets two empty reads first) + `feature_image` on staff-tom-associate (Jane, the first related_staff target, deliberately has none — the post-route {{image}} first-usable case). Additive.

## v11

11: SCOPE-BOUND fixture root (1.17.0, #112) — `fixture_scoped`, a filter-route root that resolves on `/matrix-fixture-roots/` and answers FALSE everywhere else. Schema-only; no seeded state of its own (it reuses the class route's target). It is the #76 category-2 shape, and it is the only one of the three fixture roots that ever refuses: a registered source, correctly written, off its scope. That is the shape the census found in real wire — the other two always resolve, so before this the rendered refusal could only be reached by an UNREGISTERED token, which is a different decline. It must resolve on its own page too, or "refuses off its scope" reads identically to "is broken".

## v10

BLOCK PATTERN fixture (1.17.0, #99) — the `patterns` section plus seed.php's ADMINISTRATOR context, which is what makes it non-empty: GB Pro's cache listener is capability-gated, and a capability-less seed produces a wp_block with no `generateblocks_patterns_tree` row at all. The pattern carries a pre-1.6 tag name (so the converter always rewrites it, creating the divergence the reconcile repairs) and literal backslashes in both the block-comment JSON and the rendered code block (so the meta layer's recursive unslash has something to damage — a corpus without one passes the escaping assertion while testing nothing). Browsable with no blocks.php row by construction: a wp_block is in the pattern inserter and editable at Appearance → Patterns.

## v9

FIELD CONFIGURATION NOTE corpus (1.17.0, #96) — `partner_staff` on the page+staff group: a bidirectional relationship field with a configured limit of 3, self-targeting (a legitimate symmetric relationship, and one field instead of a pair). LABELLED "Partner Staff", as a real field would be — the picker row is the wrong place to state a configuration, since the note IS that statement. SCHEMA-ONLY BY CONSTRUCTION — the note is derived from field DEFINITIONS, never a value read, so there is nothing to seed and nothing for verify.php to assert; it exists to be picked in a `refs` step's field picker and read (fold matrix F14.16). The other cases already have fixtures: `lead_staff_obj` is a single-entry post object with no bidirectional setting (case 6), and `related_staff` must stay silent.

## v8

EXTERNAL-SOURCE contract corpus (1.17.0, #85) — the `fixture-root` staff post (the class-route root's target: its own main_line/role, `related_staff` leading with TOM where matrix-post-meta's leads with Jane, and the SALES department term alone where the matrix pages carry Support first) plus the `matrix-fixture-roots` page carrying the base-root rows, the folded-slot rows and the `fixture_*` MODIFIER corpus in the six shapes #84's transform maps. Every value on the target is deliberately distinct from the ambient page's: a root whose reads matched the current post would pass whether it resolved or not. The SOURCE is registered in schema.php, and so were the modifier family and its migration entries; FW-129 withdrew register_modifier(), so only the ENTRIES are registered now and the FR3 wire renders literally until converted (corrected in place, v16 precedent: no data-contract change, so no version bump, and a present-tense claim about a registration that no longer happens would otherwise stand as current); the filter-route root (`fixture_alt`) resolves the existing `sample-event` post and needs no new state.

## v7

SECOND-DEGREE relationship (1.17.0, #55) — `reports_to` (staff→staff) on staff-tom-associate, the only staff→staff link in the blueprint. Makes `src:refs,related_staff;refs,reports_to` expressible, which is the spec's OWN headline case ("the office of the staff member this event references") and was unexercised by every harness and matrix: every relationship value sat on matrix-post-meta, so no second hop had anywhere to land. Distinct field per step on purpose — hopping one field twice cannot distinguish composition from repetition. Jane deliberately has none, so the second step is sparse (F8.7/F8.8).

## v6

ref-hop RETURN-FORMAT coverage (1.17.0) — `related_staff_obj` (relationship, return_format object) + `lead_staff_obj` (post_object, object, singular) on matrix-post-meta, both carrying the SAME targets as `related_staff` so the hop is an equivalence assertion (fold matrix RF1/RF2).

## v5

FW-52 serialization-order editor fixtures — a seeded image attachment (`attachments`) + `feature_image` ACF image field on matrix-post-meta (backs the standalone {{image}} editor rows); the fw52-order section is editor-eyeball only.

## v4

author-archive context fixture (#19 author kind) — users section (author-fixture: display_name + bio, authors sample-event), department-sales term description, sample-event categoryless + visibility-tagged for the date archive.

## v3

datetime matrix fields — Event Schedule group (page+staff), dept event_date term field, org_party_datetime option, plain_meta_date. {CURRENT_YEAR} value token resolved at seed time.
