# Media root test matrix (MR-rows)

Integration rows for the `media,<ID>` chain root (FW-197): what `{{image src:media,<ID>}}` renders for an image attachment and for a non-image one, what resolves nothing, and that the root resolves on a tag that is not `{{image}}`. The pure half (resolution through the real registry, the no-steps rule, the item read with WordPress stubbed) is `php tools/test/media-root-test.php`; these rows are what only a real attachment answers.

Every row is also a **visible block** on `/matrix-media-root/` (`bws_fixture_page_content_matrix_media_root()` in the `core-structures` blueprint, manifest v58). Each label states the expected output, so the page reads against this table. Run a row through `bws render-tag` ([docs/testbed.md](../../docs/testbed.md)) or read the page; reseed first (`bin/seed.sh testbed core-structures`), since the rows read three attachments v58 added.

The attachments are the pinned ids `manifest.php` seeds: `fixture-photo` 900003 (alt "Fixture photo alt text", caption "Fixture photo caption"), `fixture-photo-alice` 900004, `fixture-photo-bob` 900005, `fixture-brochure` 900006 (a PDF), `fixture-episode` 900007 (audio, thumbnail = 900004) and `fixture-episode-bare` 900008 (audio, no thumbnail).

## MR1 — an image attachment renders itself

| Row | Tag | Expected |
|---|---|---|
| MR1.1 | `{{image src:media,900003\|as:url}}` | the `fixture-photo.png` URL, full size |
| MR1.2 | `{{image src:media,900003\|as:url,thumbnail}}` | the 150x150 file's URL |
| MR1.3 | `{{image src:media,900003\|as:id}}` | `900003` |
| MR1.4 | `{{image src:media,900003\|as:alt}}` | `Fixture photo alt text` |
| MR1.5 | `{{image src:media,900003\|as:title}}` | `Fixture Photo` |
| MR1.6 | `{{image src:media,900003\|as:caption}}` | `Fixture photo caption` |
| MR1.7 | `{{image src:media,900003\|use:key\|key:feature_image\|as:id}}` | `900003`: a hand-written `use`/`key` changes nothing |
| MR1.8 | `{{image src:media,900003\|use:featured\|as:id}}` | `900003` |
| MR1.9 | `{{image src:media,900004\|as:id}}` | `900004`: the item, not the page's own image |

## MR2 — a non-image attachment renders its own thumbnail, else the fallback

| Row | Tag | Expected |
|---|---|---|
| MR2.1 | `{{image src:media,900007\|as:id}}` | `900004` (the episode's thumbnail) |
| MR2.2 | `{{image src:media,900007\|as:url}}` | the `fixture-photo-alice.png` URL |
| MR2.3 | `{{image src:media,900007\|as:alt}}` | `Alice photo alt text` |
| MR2.4 | `{{image src:media,900008\|as:id\|fallback:900005}}` | `900005`: no thumbnail, so the fallback |
| MR2.5 | `{{image src:media,900006\|as:id\|fallback:900005}}` | `900005` (measured, spec decision 5): the PDF carries no `_thumbnail_id`, so the fallback shows |
| MR2.6 | `{{image src:media,900006\|as:url\|fallback:900005}}` | the `fixture-photo-bob.png` URL (measured) |
| MR2.7 | `{{image src:media,900006\|as:alt\|fallback:900005}}` | `Bob photo alt text` (measured) |

**Measured result** (testbed, 2026-12-01, build `409df11`; also recorded in [tag-reference §`image`](../../docs/tag-reference.md#image)): every row above printed its expected value, on the page and through `render-tag`. The PDF (`fixture-brochure`, 900006) renders nothing of its own: with no stated fallback `as:id` and `as:url` print empty and `as:alt` prints the single-space alt pad, and with `fallback:900005` every mode reads the fallback (`as:id` 900005, `as:url` the Bob URL, `as:alt` and `as:caption` Bob's). Audio with a thumbnail (900007) reads the thumbnail; audio without one (900008) reads the fallback, or prints empty with none. A PDF's generated page previews live in attachment metadata, not `_thumbnail_id`, and the fixture file is a stub with none, so a real PDF with generated previews was NOT measured. One aside, `as:title` on a media root that misses reads the fallback attachment through the fallback reader, which has no title mode, so it prints the fallback's URL (the known `as:title` drift, FW-197 build notes), not the title.

## MR3 — what resolves nothing states the fallback (`900005`)

| Row | Tag | Expected |
|---|---|---|
| MR3.1 | `{{image src:media,<this page's id>\|as:id\|fallback:900005}}` | `900005`: a page is not an attachment |
| MR3.2 | `{{image src:media,999999\|as:id\|fallback:900005}}` | `900005` |
| MR3.3 | `{{image src:media\|as:id\|fallback:900005}}` | `900005`: a bare `media` never becomes the ambient post |
| MR3.4 | `{{image src:media,900003;parent\|as:id\|fallback:900005}}` | `900005`: no step may follow a media root |
| MR3.5 | `{{image src:media,900003;refs,feature_image\|as:id\|fallback:900005}}` | `900005` |
| MR3.6 | `{{image src:media,900003;terms,department\|as:id\|fallback:900005}}` | `900005` |

## MR4 — the other reads keep their meaning; the root resolves on any tag

| Row | Tag | Expected |
|---|---|---|
| MR4.1 | `{{image src:post,900003\|use:featured\|as:id}}` | **EMPTY**: `src:post,<attachment>` keeps the featured-image read, and an attachment has none |
| MR4.2 | `{{text src:media,900003\|use:title}}` | `Fixture Photo` |
| MR4.3 | `{{text src:media,900003;parent\|use:title}}` | **EMPTY**: the no-steps rule holds on every tag |
| MR4.4 | `{{permalink src:media,900003}}` | the attachment page, ending `/fixture-photo/` |

All rows were measured against the build that carries the root; the previous build (`a0568df`) has no `media` source, so its `src:media,<ID>` is an unknown source and was not measured (reasoned from the code only).

## MR5 — `try_image` slots read the item at every position

A slot rooted at `media` reads the media item whatever `use` it states, carries or borrows (`use(same)`); the per-slot key gate does not skip it. The pure half is `try-slot-loop-test.php` §L10, `slot-fold-test.php` §P23 and `media-root-test.php` §4. `fold-test-matrix.md` §F26 points here.

| Row | Tag | Expected |
|---|---|---|
| MR5.1 | `{{try_image A:src(media,900003)\|as:id}}` | `900003` |
| MR5.2 | `{{try_image A:src(media,999999)\|B:src(media,900004)\|as:id}}` | `900004` |
| MR5.3 | `{{try_image A:src(media,999999)\|B:src(media,900004);use(same)\|as:id}}` | `900004` |
| MR5.4 | `{{try_image A:src(media,999999)\|B:src(media,900004);use(key)\|as:id}}` | `900004`: no key, and the slot is not skipped |
| MR5.5 | `{{try_image A:src(media,999999)\|B:src(media,900004);use(featured)\|as:id}}` | `900004` |
| MR5.6 | `{{try_image A:key(no_such_field)\|B:src(media,999999)\|C:src(media,900004)\|as:id}}` | `900004`: the key slot A carried is not consulted |
| MR5.7 | `{{try_image A:src(media,900003)\|B:src(media,900004)\|as:id}}` | `900003`: first usable wins |
| MR5.8 | `{{try_image A:src(media,999999)\|B:src(media,999998)\|as:id\|fallback:900005}}` | `900005`, the stated fallback |

**Measured result** (testbed, 2026-12-01, build `7306f23`): all eight rows printed their expected value, through `render-tag` on `/matrix-media-root/` and on `/matrix-post-meta/` (the same eight in both, so the ambient post changes nothing) and as the visible blocks on `/matrix-media-root/`, fetched cache-busted after an lsphp recycle. MR5.4 and MR5.6 are the rows the per-slot key gate used to skip; the red-before-fix half is the harness pin `try-slot-loop-test.php` §L10, and the testbed was not run against the pre-fix build.

Not covered here: the editor (the root is not offered yet), the fallback's own shape (`fallback:media,<ID>`), which has its own ticket and rows.
