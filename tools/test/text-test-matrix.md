# `{{text}}` Read-Seam Regression Matrix

**Standing manual regression suite** for the base text read seam (`bws_base_text_resolve_value`,
the absorb seam extracted 1.14.1) and the link-wrap gate in its shell callback
(`bws_base_text_callback`). Originated with the 1.14.1 extraction; becomes the re-run pass for
anything that touches the text value path — including `{{join}}` slots once they absorb it.

> **Re-run trigger:** any change to `bws_base_text_resolve_value()`, `bws_base_text_callback()`, `bws_wrap_with_link()` / `bws_resolve_link_url()`, or a new absorber of the seam (e.g. the `{{join}}` per-slot resolve). Rows target the wrap contract (`link_id` 0 = the callback must not wrap — either there is no entity or a list arm already wrapped its values per item; sentinel `link_id` 1 = site) and the value invariants (`'0'` preserved, list modes use text's own `sep`/`limit`).

**How to run:** rows are `render-tag` one-liners against the seeded testbed
(state: `core-structures` blueprint — `bin/seed.sh testbed core-structures`). From the
wp-litespeed env:

```bash
bin/wp.sh testbed bws render-tag '{{TAG}}' --url=https://testbed.test/CONTEXT/ --porcelain
```

Contexts used: `/matrix-post-meta/` (post arm; carries Support + Sales department terms,
`related_staff` → Jane Partner, Tom Associate — jane first) and `/department/support/` (term
archive → term-analog arm). T6 is editor-only (open a block on the testbed editor). §T11 is the one section read off a rendered page instead — `/matrix-links/`, for the reason stated there.

> Verified 2026-07-17 against the 1.14.1 extraction: T1, T3, T4, T5, T7 pass via
> `render-tag`; T6 passes via a direct callback call with a faked preview context.

---

## T1 — post arm + wrap gate

| # | Tag (on `/matrix-post-meta/`) | Expected |
|---|---|---|
| T1.1 | `{{text key:main_line}}` | `(987) 654-3210` — bare value, no anchor |
| T1.2 | `{{text key:main_line\|linkTo:permalink}}` | value wrapped: `<a href="…/matrix-post-meta/">(987) 654-3210</a>` |
| T1.3 | `{{text use:title\|linkTo:permalink\|newTab}}` | page title wrapped, `target="_blank" rel="noopener noreferrer"` present |

## T2 — site arm (sentinel link_id)

Covered by [`src-site-test-matrix.md`](src-site-test-matrix.md) SS0.1–SS0.2 / SS4.7 — re-run those
rows alongside this matrix; the sentinel `link_id = 1` ('site') path lives there. No duplicate
rows here.

## T3 — srcTermIn list mode: every value links to its own term

| # | Tag (on `/matrix-post-meta/`) | Expected |
|---|---|---|
| T3.1 | `{{text srcTermIn:department\|use:title\|limit:2}}` | `Sales, Support` — text's own `sep` default; term order = WP default (alphabetical by name) |
| T3.2 | `{{text srcTermIn:department\|use:title\|limit:2\|linkTo:permalink}}` | `Sales` and `Support` each wrapped in its OWN term-archive link, the `, ` separator outside both anchors (FW-85 per-item wrapping) |
| T3.3 | `{{text srcTermIn:department\|use:title\|limit:1\|linkTo:permalink}}` | `Sales` wrapped in the Sales term-archive link (single result → term wrap) |

## T4 — term-analog arm (bare tag on a term archive)

| # | Tag (on `/department/support/`) | Expected |
|---|---|---|
| T4.1 | `{{text key:email}}` | `support@example.test` — term ACF field via the analog arm (no visible block: render-tag) |
| T4.2 | `{{text key:email\|linkTo:permalink}}` | value wrapped in the Support term-archive link (term entity type) (no visible block: render-tag) |

### T4.3–T4.7 — the keyed `{{image}}` read on a term archive (#143)

Fixture (v30): the `sales` department term carries `fixture-photo` in three ACF image fields, one per return format (`dept_logo_array`, `dept_logo_url`, `dept_logo_id`). The term read hands back an array for the first and a scalar for the other two, so these rows tell a read that keeps both shapes from one that drops a scalar. **All five rows are visible** on the context element (outside the archive loop, so the read is the term's), on all seven context pages; they read empty on the six that have no term, and the page snapshots pin them.

| # | Tag (on `/department/sales/`) | Expected |
|---|---|---|
| T4.3 | `{{image key:dept_logo_array\|as:id}}` | the `fixture-photo` attachment id (900003, pinned by the fixture manifest) |
| T4.4 | `{{image key:dept_logo_url\|as:id}}` | same id as T4.3 |
| T4.5 | `{{image key:dept_logo_id\|as:id}}` | same id as T4.3 |
| T4.6 | `{{image key:dept_logo_id\|as:alt}}` | `Fixture photo alt text` |
| T4.7 | `{{try_image A:key(dept_logo_missing)\|B:key(dept_logo_url)\|as:id}}` | same id as T4.3: a term key MISS skips to the next attempt, and the slot reads the URL-format field |

Measured 2026-10-09 with `render-tag`'s in-process sweep and the page snapshots. Before the fix (the `includes/` of `main`), T4.3 printed the id, T4.4, T4.5 and T4.7 printed empty, and T4.6 printed the alt pad's single space.

## T5 — `'0'` preservation

Four of these six rows are **first-party GB tags**, which is why they are here: T5.2, T5.4 and
T5.5 come back with the zero intact, T5.3 comes back empty. That is what the guard produces, observed —
what it applies to is decided at `includes/hooks.php`, and this section neither states nor extends
that. Measured 2026-08-24 against GenerateBlocks 2.4.1 / GB Pro 2.7.0.

**T5.1b is the one row here whose subject is not the guard.** A zero that survives the guard has
one more hand-off to survive, the one to GB's output pipeline, and that is decided at
[`gb-output-boundary.php`](../../includes/helpers/gb-output-boundary.php). Added 2026-08-26,
measured against GB Query Enhancements 1.3.0.

| # | Tag (on `/matrix-post-meta/`) | Expected |
|---|---|---|
| T5.1 | `{{text key:bws_zero_probe}}` | renders `0` — must NOT be empty. (`render-tag` shows `0` plus the pad byte; the hooks.php `'0'`→`'0 '` falsy guard fires on both render paths, `verify.php` pins that byte for byte.) |
| T5.1b | `{{text key:bws_zero_probe\|fallback:REPLACED}}` | renders `0`, **not** `REPLACED` — the same field and the same pad byte as T5.1, with a fallback attached. A co-resident extension re-applies `fallback` whenever the output tests `empty()`, and `'0'` is empty to PHP, so this rendered `REPLACED` until the output boundary stopped publishing a consumed `fallback` to `generateblocks_dynamic_tag_output`. **What keeps it from being vacuous is [`fold-test-matrix.md`](fold-test-matrix.md) §F11b.1**, on this same page: a `fallback` that fires on a genuinely empty read. Without a row of that shape somewhere, a `fallback` that had stopped being read at all would also render `0` here. |
| T5.2 | `{{comments_count none:0}}` | renders `0` — GB **core** tag, zero intact. This page has no comments, so the `none` label prints and it is a bare `'0'`. This row is the one that blanks if the guard stops covering GB's own tags. |
| T5.3 | `{{post_meta key:bws_zero_probe}}` | **EMPTY** — same field as T5.1, read through GB's own meta tag, which comes back empty for a zero. Measured: `required:false` does not recover it either. The T5.1/T5.3 disagreement is GB's, not ours. |
| T5.4 | `{{loop_index zeroBased:1}}`, inside a 2-item `staff` query loop | `0` then `1` — **the pin.** GB Pro returns a bare `'0'` on item 1, with no author setup beyond ticking the zero-based checkbox. If the guard stops covering this tag, GB's required-bail takes the whole first item with it. |
| T5.5 | `{{loop_item key:qty}}`, inside the `team_members` repeater loop | `0` then `4` — the second GB Pro tag here, and the one that shows the guard acting per **value**: two rows of one loop, one padded and one untouched. |

A fourth tag not ours reaches the guard, `{{term_count}}` in a term loop, and its row is not here:
it needs a term query loop, so it lives with the loop-matrix rows that now exist
([`loop-test-matrix.md`](loop-test-matrix.md) §QL3, on `/matrix-loops/`). Four measured, four pinned —
the dated enumeration is at the guard's own PHPDoc.

## T6 — editor preview fallback

The shell callback's `bwsEditorPreview` branch — driveable without the editor by
faking the context flag on the instance (`wp eval` on the testbed):

```php
$inst = new stdClass(); $inst->context = array( 'bwsEditorPreview' => true );
bws_base_text_callback( array( 'key' => 'nonexistent_key_xyz' ), array( 'blockName' => 'generateblocks/text' ), $inst );
```

| # | Case | Expected |
|---|---|---|
| T6.1 | empty key, `bwsEditorPreview` on | preview label renders (bracket placeholder, e.g. `['nonexistent_key_xyz']`), NOT blank (no visible block: `wp eval` with the preview context faked) |
| T6.2 | real key, `bwsEditorPreview` on | real value, no placeholder (no visible block: `wp eval` with the preview context faked) |
| T6.3 | empty key, no preview context (front end) | empty string (no placeholder leak) (no visible block: `wp eval` with no preview context) |

## T7 — src:ref list mode (1.14.0 fix lives in the moved code)

| # | Tag (on `/matrix-post-meta/`) | Expected |
|---|---|---|
| T7.1 | `{{text src:ref\|ref:related_staff\|use:title}}` | `Jane Partner` — default limit 1, first target only |
| T7.2 | `{{text src:ref\|ref:related_staff\|use:title\|limit:5}}` | `Jane Partner, Tom Associate` — ALL targets listed |
| T7.3 | `{{text src:ref\|ref:related_staff\|use:title\|limit:5\|linkTo:permalink}}` | `Jane Partner` and `Tom Associate` each wrapped in its OWN staff permalink, separator outside both anchors (FW-85) |
| T7.4 | `{{text src:ref\|ref:related_staff\|use:title\|linkTo:permalink}}` | `Jane Partner` wrapped in Jane's staff permalink (single result → post wrap) |

---

## T8 — user-analog arm (bare tag on an author archive, 1.16.0 FW-48 seam half + 1.17.0 `try_` leg)

**render-tag-only exception** (same as T4's archive-context rule): these rows need an AUTHOR
archive as ambient context, which no fixture page's GB blocks can supply — state per `docs/testbed.md`. Context: `/author/fixture-author/`.

The exception was **re-examined and KEPT** when the `try_` rows landed (#108). A browsable Block
Element would need a new post type plus display-rule meta the seeder does not handle, and would
put this fix's only evidence on the surface subject to LiteSpeed caching and
`opcache.revalidate_freq` — both of which `render-tag` is exempt from. Worse, an Element rendered
INSIDE the archive loop resolves the loop POST, so its rows would take the post arm and read
correctly while testing a different arm than the one under test. Any future browsable surface has
to sit outside the loop, and the blueprint has to say so.

| # | Tag (on `/author/fixture-author/`) | Expected |
|---|---|---|
| T8.1 | `{{text use:title}}` | `Fixture Author` — display-name analog (no visible block: render-tag) |
| T8.2 | `{{text key:description}}` | the fixture bio — key-mode user meta read (no visible block: render-tag) |
| T8.3 | `{{text key:unseeded_key\|fallback:NOPE}}` | `NOPE` — key miss emits the fallback (term-core-shaped) (no visible block: render-tag) |
| T8.4 | `{{text use:title\|linkTo:permalink}}` | `Fixture Author` wrapped in the author-archive URL (user entity type) (no visible block: render-tag) |
| T8.5 | `{{join use:title}}` | `Fixture Author` — join slot absorbs the user arm through the seam (no visible block: render-tag) |
| T8.6 | `{{try_text use:title}}` | `Fixture Author` — the [I6] parity row; empty here through 1.16.0. It read through `try_text`'s OWN dispatcher (`try_user_fn`) from #108 until FW-136 flipped the family onto the base resolve seam, which is the same seam T8.5 rides — so the row now proves the parity by CONSTRUCTION rather than by a second arm agreeing (no visible block: render-tag) |
| T8.7 | `{{try_text key:description}}` | the fixture bio — key-mode parity, T8.2's twin. Not optional scope: the leg's renderer performs the `get_user_meta()` read, and suppressing it would take code base `{{text}}` does not have (no visible block: render-tag) |
| T8.8 | `{{try_text A:key(unseeded_key)\|B:use(title)}}` | `Fixture Author` — **attempt fallthrough**: a user key MISS must skip to the next attempt, not consume the tag. Safe because `$eval_opts` strips `fallback`/`fallback_text` before slot options are built; nothing else pins this (no visible block: render-tag) |
| T8.9 | `{{try_title}}` | `Fixture Author` — second template (no visible block: render-tag) |
| T8.10 | `{{try_content}}` | the fixture bio — third template (no visible block: render-tag) |
| T8.11 | `{{try_text use:title\|linkTo:permalink}}` | `<a href="…/author/fixture-author/">Fixture Author</a>` — user link identity survives an attempt. It was the arm table's `link:'user'` column's only evidence until FW-136 took `try_text` off the table; the table is deleted since, and this row moved onto the seam's own user analog without moving its output (no visible block: render-tag) |
| T8.12 | `{{try_permalink}}` / `{{try_image}}` / `{{try_datetime_single key:event_date}}` / `{{try_datetime_range startKey:event_date}}` | **empty — unchanged** (BARE `try_image`: a keyed one reads since #144, T8.13–T8.28 below), captured BEFORE (`main@e1bff07`) as well as after. These six families never carried a `try_user_fn`, and since FW-136 read through their base seams like the rest; `permalink` and `image` measured byte-identical across that move (ticket 10's sweep). The two DATETIME families stopped reaching it at FW-136 tickets 07 and 08, for the reason `fold-test-matrix.md` F19.4 states: their base seams answer `''` a layer earlier, and the `user` kind never claimed them anyway. Same empty, two routes. Without the before-capture the row is unfalsifiable — an empty result proves nothing on its own (no visible block: render-tag) |
| T8.12b | `{{try_datetime A:key(event_date)}}` | **empty**, the same as T8.12's two old datetime forms. A new tag, so there is no BEFORE capture; the measurement is its old twin `{{try_datetime_single key:event_date}}`, empty on the same build (2026-11-17), and the tag reads through the same merged seam. The row was written as `{{try_datetime key:event_date}}` before the read moved into the attempt (FW-193); measured 2026-11-19 in the per-slot form (84c80a1): `render-tag` on `/author/fixture-author/` prints empty, as does the old twin `{{try_datetime_single key:event_date}}` in the same run (no visible block: render-tag) |

### T8.13–T8.33 — the keyed `{{image}}` read

The user arm claims `image`: its reader's image case is `bws_user_custom_image_core()`, which reads the author's own field and emits the stated fallback itself. A user query-loop row reaches the same ambient `user` base kind (`bws_resolve_base_source`), but no fixture row measures it. Fixture: `fixture-author` carries `fixture-photo` in four user-meta keys, three ACF image fields (array, URL and ID return formats) and one plain-meta key. ACF stores the attachment ID in user meta whichever format a field returns, so the first three rows are the same stored value read three ways. The fallback rows name the `fixture-photo-alice` attachment, resolved at build time, so a hit and a fallback never print the same number.

**All sixteen rows are visible.** The context element (`generate_after_header`, outside the archive loop, so the read is the author's and not the loop post's) carries them on all seven context pages, and the page snapshots pin them. The pure branches of the core (when it reads, which exits emit the fallback) are `user-image-core-test.php`.

| # | Tag (on `/author/fixture-author/`) | Expected |
|---|---|---|
| T8.13 | `{{image key:author_photo_array\|as:id}}` | the `fixture-photo` attachment id (900003, pinned by the fixture manifest). Empty on the other six contexts |
| T8.14 | `{{image key:author_photo_url\|as:id}}` | same id as T8.13: the URL return format still stores the ID |
| T8.15 | `{{image key:author_photo_id\|as:id}}` | same id as T8.13 |
| T8.16 | `{{image key:author_photo_plain\|as:id}}` | same id as T8.13: a bare attachment ID in user meta, no ACF field behind it |
| T8.17 | `{{image key:author_photo_array\|as:alt}}` | `Fixture photo alt text` |
| T8.18 | `{{image key:author_photo_missing\|as:id}}` | empty on all seven: a miss with no stated fallback |
| T8.19 | `{{image use:featured\|as:id}}` | empty on all seven: an author has no featured image, and the avatar analog is the open design call at FW-47 |
| T8.20 | `{{try_image A:key(author_photo_id)\|as:id}}` | same id as T8.13: the slot reads through the same seam, so it agrees with the standalone tag by construction |
| T8.21 | `{{try_image A:key(author_photo_missing)\|B:key(author_photo_array)\|as:id}}` | same id as T8.13: a user key MISS skips to the next attempt |
| T8.22 | `{{image key:author_photo_missing\|as:id\|fallback:<alice id>}}` | the Alice id, on all seven: a keyed miss prints the stated fallback |
| T8.23 | `{{image use:featured\|as:id\|fallback:<alice id>}}` | the Alice id, on all seven: no featured image, the fallback alone |
| T8.24 | `{{image key:author_photo_id\|as:id\|fallback:<alice id>}}` | the `fixture-photo` id on the author archive (a hit beats the fallback); the Alice id on the other six |
| T8.25 | `{{try_image A:key(author_photo_missing)\|as:id\|fallback:<alice id>}}` | the Alice id, on all seven: the fallback prints once every attempt has missed |
| T8.26 | `{{image as:id}}` | empty on all seven: no key and no fallback |
| T8.27 | `{{image as:id\|fallback:<alice id>}}` | the Alice id, on all seven |
| T8.28 | `{{try_image A:key(author_photo_missing)\|B:key(author_photo_array)\|as:id\|fallback:<alice id>}}` | the `fixture-photo` id on the author archive: a stated fallback does not end the walk at attempt A. The Alice id on the other six |
| T8.29 | `{{image key:author_photo_missing\|as:id\|fallback:media,<alice id>}}` | the Alice id, on all seven: the new `media,<ID>` shape prints exactly what its bare-id twin T8.22 prints (FW-197). Measured 2026-12-01 on `409df11`, page and `render-tag`: 900004 on all seven. The previous build (`a0568df`) read `media,900004` as a URL lookup that finds nothing, so it printed empty (reasoned from its reader, not rendered). The legacy shapes keep printing the same id through `render-tag` (not visible rows): the bare id (T8.22), a resolvable full-size upload URL and a resolvable sized (`-150x150`) URL all print 900004, and an unresolvable URL prints empty |
| T8.30 | `{{try_image A:key(author_photo_missing)\|as:id\|fallback:media,<alice id>}}` | the Alice id, on all seven: the same shape through the `try_image` shell, equal to T8.25. Measured 2026-12-01: 900004 on all seven |
| T8.31 | `{{image as:id\|fallback:media,999999}}` | **empty** on all seven: an id that names no attachment prints nothing, never the raw `media,999999`. Measured 2026-12-01: empty on all seven (the previous build's reader reads it as a URL lookup that finds nothing, so empty there too: reasoned, not rendered; a pin, not a change) |
| T8.32 | `{{image as:id\|fallback:media,abc}}` | **empty** on all seven: a malformed `media,` value reads nothing and is not retried as a URL. Measured 2026-12-01: empty on all seven; a bare `media` and a trailing-comma `media,` print empty too (`render-tag`) |
| T8.33 | the fallback picker, in the editor, on the T8.22 block (bare id) and the T8.29 block (`media,<ID>`) | no visible block: editor (Claude in Chrome), no extra block (T8.22 and T8.29 are the blocks to open): BOTH open with the Alice picture shown in the Fallback Image control; choosing another image on the T8.22 block rewrites the tag to `fallback:media,<ID>`; Remove drops the `fallback` key entirely. MEASURED 2026-12-01 (testbed block editor in Chrome, on copies of the two blocks in a scratch draft, `fallback:900004` and `fallback:media,900004`, because the element holding the originals, `gp_elements` post 900070, ended in a WordPress critical error on its edit screen): both blocks open with the Alice picture (`fixture-photo-alice.png`) in the Fallback Image control; Change then Bob (900005) on the bare-id block rewrote the tag to `fallback:media,900005`; Remove dropped the `fallback` key. Pass |

Measured 2026-10-09: the author-archive column of every row on the testbed with `render-tag`, and all seven contexts through the page snapshots (`ctx-author` and the six others). Before the fix (measured on the `includes/` of the parent commit) T8.13–T8.21 printed empty and T8.24 printed the fallback instead of the hit, which is the shape a configured fallback gave the defect: it hid the read. T8.22, T8.23 and T8.25 printed what they print now. `{{image use:featured|key:author_photo_id}}` is empty by the explicit-`use`-wins rule and is not a row.

T8.1–T8.6 verified 2026-07-21 (build f6f8d1e). T8.6 flipped and T8.7–T8.12 added + verified 2026-08-17 (#108), all via `render-tag`; T8.12's before-values captured on a stashed tree at `main@e1bff07`. All twelve re-run 2026-09-23 on both builds of FW-136 ticket 08's flip (`datetime_range` onto its base resolve seam, the ninth and last) — byte-identical across the whole section, the datetime_range leg added to T8.12 and measured empty on both. Re-run again the same day on both builds of FW-136 ticket 10 (the arm table's deletion), byte-identical.

**Coverage note.** T8.6–T8.12 are the ONLY pins on the `try_` user route. Since FW-136 which families reach the user analog is decided inside each family's base resolve seam (`bws_base_ambient_analog()`), the same place the base tags decide it, and no pure harness reaches that: `try-slot-loop-test.php` covers the ATTEMPT WALK around the seam with a recorder in its place, and `control-order-test.php` sees registration. The same holds for the query-context route (T9 below + `fold-test-matrix.md` §F19 are its pins).

---

## T9 — query-context arm of the absorb seam (bare tag on the five entity-less contexts, 1.19.0 FW-9)

**Mostly render-tag** (T4/T8's archive-context rule) — but unlike T8 these rows DO have a visible surface: the C-element (`context-test-matrix.md`, "VISIBLE SINCE 2026-08-29") renders C-X1 (`{{text use:title}}`) and C-X2 (the `try_text` composition) on every query-context page, and the page snapshots pin them. Context here: `/staff/` (PTA); the per-context VALUES are `context-test-matrix.md`'s business — these rows pin the SEAM's dispatch, one context standing for the five.

| # | Tag (on `/staff/`) | Expected |
|---|---|---|
| T9.1 | `{{text use:title}}` | `Staff` — same value as bare `{{title}}` there (the absorb seam and the title callback must agree) (no visible block: render-tag) |
| T9.2 | `{{text key:role}}` | empty — key-mode has no entity to read on a query context (no visible block: render-tag) |
| T9.3 | `{{text key:role\|fallback:NOPE}}` | `NOPE` — the empty claim still routes through the callback's own fallback tail (no visible block: render-tag) |
| T9.4 | `{{join use:title}}` | `Staff` — a join slot absorbs the query-context arm through the seam (no visible block: render-tag) |
| T9.5 | `{{text use:title\|linkTo:permalink}}` | `Staff` **unwrapped** — a query context has no link identity (`bws_source_link_identity()` maps it to null), so `linkTo` configures nothing (no visible block: render-tag) |

Verified 2026-08-29 via `render-tag`. The `try_` half lives in `fold-test-matrix.md` §F19.

## T11 — per-item link destinations (FW-85)

**Read on the page, not through `render-tag`.** T3.2 and T7.3 above already assert the SHAPE per-item wrapping produces — an anchor per value, the separator outside them. What they cannot assert is where each anchor points: on `/matrix-post-meta/` a link to the wrong sibling renders identically to a link to the right one, because nothing there gives each entity in a list a destination of its own. `/matrix-links/` exists for that, and every row below is verified by FOLLOWING the hrefs. The fixture values are the blueprint's (`tools/fixtures/core-structures/manifest.php`, v27) and are not restated here; the page's own row labels state what each should print.

| # | Row on `/matrix-links/` | What it asserts |
|---|---|---|
| T11.1 | LK.1 — term list, `linkTo:permalink` | each term is an anchor to ITS OWN archive; three terms, three different archive URLs, the `, ` separator outside all of them |
| T11.2 | LK.1b — the same list with no `linkTo` | plain text, no anchor anywhere. The row a build that wraps regardless of the setting fails; without it every other row here passes such a build |
| T11.3 | LK.2 — post list, `linkTo:permalink` | each post is an anchor to ITS OWN permalink; three posts, three different permalinks |
| T11.4 | LK.3 — the same three posts, `linkTo:key\|linkKey:profile_url` | each value carries the URL stored on ITS OWN entity. The stored URLs are deliberately not permalinks, so this row and T11.3 print the same three names and differ only in the hrefs — which is what a key-mode read falling back to the permalink route would fail |
| T11.5 | LK.4 — the mixed list | exactly one member has no stored URL and prints as PLAIN TEXT between two anchors. One unresolvable value costs its own link and no sibling's |
| T11.6 | LK.11 to LK.17 — the stated fallback, one entity read (FW-191) | the fallback is an anchor to THE entity read: the pinned post, the pinned term, the one related post, the one `srcTermIn` term, this page (no `src`), the home page (`src:site`); LK.17 carries `target="_blank"` |
| T11.7 | LK.18 to LK.20 — the stated fallback, no sole entity (FW-191) | the fallback prints PLAIN: two posts read (LK.18), repeater rows (LK.19), a `linkTo:key` field empty on the one entity read (LK.20) |
| T11.8 | LK.21 to LK.25, LK.28, LK.29 — the DATE tags' stated fallback, one entity read (FW-191) | the fallback is an anchor to THE entity read, as T11.6: the pinned post (`{{datetime}}` and both old tags), the pinned term, the one related post, this page, the home page (`src:site`) |
| T11.9 | LK.26, LK.27, LK.30 — the date tags, no sole entity (FW-191) | PLAIN: two posts read (LK.26), repeater rows (LK.27); LK.30 reads only `now`, so it reads no source and prints the year unlinked |
| T11.10 | LK.31, LK.33, LK.35 — a `try_` fallback, every attempt read one entity (FW-191) | the fallback is an anchor to THE entity every attempt read: two fields of one pinned post (`try_text` LK.31, `try_datetime` LK.35); LK.33's first attempt resolves no entity and is ignored, so the pinned post in the second still links it |
| T11.11 | LK.32, LK.34, LK.36 — a `try_` fallback, no agreed entity (FW-191) | PLAIN: this page then the site (LK.32, LK.36); one attempt that read two staff posts (LK.34) |

Verified 2026-11-24 by curl of the page (T11.8 to T11.11 rows, blueprint v53) and `render-tag`.

The page carries two more rows, LK.5 and LK.6, which are the `try_title` twins of LK.2 and LK.4 and belong to a different change — they are [`fold-test-matrix.md`](fold-test-matrix.md) §F9b F9b.4b/F9b.4c, and what they assert is stated there.

## T12 — the fixed read (FW-141)

The `fixed` read prints the author's text once per resolved source. Visible on `/matrix-post-meta/` (section "Text T12") except T12.8, which is render-tag only: a tag string carrying literal HTML cannot sit inside a fixture text block without the block markup parsing it first. T12.11–T12.13 need their own ambient contexts and are render-tag only for the same reason as T4. Verified 2026-09-29 via `render-tag` / an in-process sweep.

| # | Tag (on `/matrix-post-meta/` unless stated) | Expected |
|---|---|---|
| T12.1 | `{{text fixed:Varsity}}` | `Varsity` |
| T12.2 | `{{text src:refs,related_staff\|fixed:Read more\|linkTo:permalink}}` | `Read more` twice, each anchor on its OWN staff permalink (jane, then tom), `, ` outside both |
| T12.3 | `{{text src:refs,related_staff\|fixed:Staff\|sep: / }}` | `Staff / Staff` |
| T12.4 | `{{text src:refs,related_staff,limit(1)\|fixed:Staff}}` | `Staff` once — the step limit applies |
| T12.5 | `{{text src:refs,no_such_rel\|fixed:Read more\|fallback:NONE}}` | `NONE` — nothing resolved, so the fixed text does not print and the fallback fires |
| T12.6 | `{{text fixed:Varsity\|case:upper}}` | `VARSITY` — GB's text transforms apply |
| T12.7 | `{{text fixed:Note\: see \| this}}` | `Note: see \| this` — GB unescapes `\:` / `\|` |
| T12.8 | `{{text fixed:<b>Bold</b> text}}` | `Bold text` — HTML stripped. no visible block: render-tag |
| T12.9 | `{{text key:main_line\|fixed:Bar}}` | `(987) 654-3210` — a stored `key`+`fixed` pair reads the key |
| T12.10 | `{{text src:site\|fixed:Varsity}}` | `Varsity` |
| T12.11 | `{{text fixed:Varsity\|linkTo:permalink}}` on `/department/support/` | `Varsity` linked to the Support term archive (term-analog arm) (no visible block: render-tag) |
| T12.12 | same on `/author/fixture-author/` | `Varsity` linked to the author archive (user arm) (no visible block: render-tag) |
| T12.13 | same on `/staff/` | `Varsity`, unlinked (query-context arm: no link identity) (no visible block: render-tag) |

## T13 — a fixed `try_text` attempt (FW-141 03)

A `try_text` attempt can be the fixed read. It takes its turn like any attempt: a field attempt with a value before it wins, an empty one falls through to it, and a fixed attempt whose own chain resolves nothing is empty and falls through too. Visible on `/matrix-post-meta/` (section "Text T13"). Verified 2026-09-29 via an in-process sweep.

| # | Tag (on `/matrix-post-meta/`) | Expected |
|---|---|---|
| T13.1 | `{{try_text A:fixed(Varsity)}}` | `Varsity` |
| T13.2 | `{{try_text A:key(main_line)\|B:fixed(Bar)}}` | `(987) 654-3210` — the field attempt has a value, so the fixed attempt never runs |
| T13.3 | `{{try_text A:key(nonexistent_field)\|B:fixed(Team)\|fallback:NONE}}` | `Team` — the empty field attempt falls through to the fixed one |
| T13.4 | `{{try_text A:src(refs,no_such_rel);fixed(Read more)\|B:fixed(Team)\|fallback:NONE}}` | `Team` — the first fixed attempt resolved no source, so it is empty and the next attempt runs |
| T13.5 | `{{try_text A:src(refs,no_such_rel);fixed(Read more)\|fallback:NONE}}` | `NONE` — every attempt empty, so the fallback fires |
| T13.6 | `{{try_text A:src(refs,related_staff);fixed(Staff)\|sep: / }}` | `Staff / Staff` — once per resolved source |
| T13.7 | `{{try_text A:src(refs,related_staff);fixed(Read more)\|linkTo:permalink}}` | `Read more` twice, each linked to its own staff page |
| T13.8 | `{{try_text A:fixed(Note\: see \| this, and; more)}}` | `Note: see \| this, and; more` — escapes and slot separators inert inside the bracket |

## T14 — a datetime-shaped `key` pasted onto `{{text}}`

`{{text}}` reads one field. A second `;` read or a `+` operand in `key` is ignored, and the editor preview warns (`preview-label-test.php`, "text read guards"). Visible on `/matrix-post-meta/` (section "Text T14"). Two different values, the main line number and the zero probe, make "first" observable in both orders. Measured 2026-11-18 via `render-tag`.

| # | Tag (on `/matrix-post-meta/`) | Expected |
|---|---|---|
| T14.1 | `{{text key:main_line;bws_zero_probe}}` | `(987) 654-3210` only |
| T14.2 | `{{text key:bws_zero_probe;main_line}}` | `0` only (plus the T5.1 pad byte) |
| T14.3 | `{{text key:main_line+bws_zero_probe}}` | `(987) 654-3210` only |
| T14.4 | `{{text key:bws_zero_probe+main_line}}` | `0` only (plus the T5.1 pad byte) |
| T14.5 | `{{text key:no_such_field;main_line\|fallback:NONE}}` | `NONE` — the first read is empty and the second does not rescue it |

## Fail triage

- **T14.x empty:** `bws_text_first_read_options()` not applied at the top of `bws_base_text_resolve_value()`, so the whole `a;b` / `a+b` string went to the read as one field name.
- **T1.2/T3.3/T4.2/T7.4 value right but unlinked:** shell wrap gate — `link_id`/`link_type` not
  threading out of `bws_base_text_resolve_value` for that arm.
- **T3.2/T7.3 one anchor around the whole joined list, or no anchor at all:** the per-item wrap
  stopped running inside the shared list fold — either the caller went back to wrapping the joined
  string, or the per-value identities stopped reaching the wrap step.
- **T11.3/T11.4 anchors present but every href the same:** each value is being wrapped against a shared identity rather than its own — the per-value capture in `bws_collect_value_list()` is feeding one entity's id to the whole list.
- **T11.5 prints three anchors:** either `staff-fixture-root` gained a `profile_url` (the fixture, not the code — the manifest's own comment says so) or an empty key read is resolving to something.
- **Site rows (src-site SS0.2) unlinked:** sentinel `link_id = 1` lost — site arm must return
  `{link_id:1, link_type:'site'}`.
- **T4.x reads a post value on the term archive:** term-analog arm bypassed — factory/ambient
  detection regression, see traversal pipeline (CONTEXT.md L1).
- **T5.1 empty:** `'0'` coerced to empty somewhere in the seam — violates the absorb invariant
  (PHPDoc on `bws_base_text_resolve_value`); check nothing re-decides emptiness before the
  hooks.php `'0'`→`'0 '` guard.
- **T7.2 shows only Jane:** src:ref list regression (the 1.14.0 fix — plural traversal
  `bws_base_post_ids_from_source` not honored).
- **T6.1 blank / T6.3 leaks a placeholder on the front end:** preview fallback moved to the shell
  in 1.14.1 — the `$is_preview` branch must fire ONLY when the resolve returned empty AND the
  context flag is set. Blank T6.1 = branch not reached; T6.3 leak = `$is_preview` true without the
  flag.
