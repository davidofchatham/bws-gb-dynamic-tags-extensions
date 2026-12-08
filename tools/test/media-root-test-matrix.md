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
| MR2.8 | `{{image src:media,900007\|as:title}}` | `Alice Photo`: the thumbnail's title (measured 2026-12-01) |
| MR2.9 | `{{image src:media,900007\|as:caption}}` | `Alice photo caption`: the thumbnail's caption (measured; a stated fallback changes nothing for `as:title` or `as:caption`) |
| MR2.10 | `{{image src:media,900006\|as:title}}` / `as:caption` | empty for both: the PDF has no thumbnail and none is stated (measured) |
| MR2.11 | `{{image src:media,900006\|as:caption\|fallback:900005}}` | `Bob photo caption` (measured): the fallback's caption |
| MR2.12 | `{{image src:media,900006\|as:title\|fallback:900005}}` | `Bob Photo` (measured 2026-12-01): the fallback attachment's title |
| MR2.13 | `{{image src:media,900008\|as:title}}` / `as:caption` | empty for both without a fallback; with `fallback:900005`, `as:caption` is `Bob photo caption` and `as:title` is `Bob Photo` (measured, same as the PDF) |

**Measured result** (testbed, 2026-12-01, build `409df11`; also recorded in [tag-reference §`image`](../../docs/tag-reference.md#image)): every row above printed its expected value, on the page and through `render-tag`. The PDF (`fixture-brochure`, 900006) renders nothing of its own: with no stated fallback `as:id` and `as:url` print empty and `as:alt` prints the single-space alt pad, and with `fallback:900005` every mode reads the fallback (`as:id` 900005, `as:url` the Bob URL, `as:alt` and `as:caption` Bob's). Audio with a thumbnail (900007) reads the thumbnail; audio without one (900008) reads the fallback, or prints empty with none. A PDF's generated page previews live in attachment metadata, not `_thumbnail_id`, and the fixture file is a stub with none, so a real PDF with generated previews was NOT measured. `as:title` and `as:caption` were measured through `render-tag` and then on the page (rows MR2.8 to MR2.13 are visible blocks; they are the measurement behind spec decision 5): the thumbnail's own datum when there is one, else the fallback's caption for `as:caption` and its title for `as:title`.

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

Not covered here: the fallback's own shape (`fallback:media,<ID>`), which has its own ticket and rows. The editor is MRE below.

## MR6 — `as:title` is the attachment title on every image read

`as:title` prints the attachment's media title on a keyed field, a featured image, a site logo and a stated fallback, all through the one shared attachment reader. The featured-image and site-logo reads have no fixture (no featured image and no logo are seeded), so they are pinned by `php tools/test/media-root-test.php` through the shared reader, not by a row here.

| Row | Tag | Expected |
|---|---|---|
| MR6.1 | `{{image src:post,<matrix-post-meta id>\|use:key\|key:feature_image\|as:title}}` | `Fixture Photo` (measured 2026-12-01 on `/matrix-media-root/`) |
| MR6.2 | the same with `\|fallback:900005` | `Fixture Photo` (measured): the field has a value, so the fallback stays out |
| MR6.3 | `{{image src:post,<matrix-post-meta id>\|use:key\|key:no_such_field\|as:title\|fallback:900005}}` | `Bob Photo` (measured): the fallback's title |

## MRE — the editor offering (EDITOR rows: no harness renders a control)

Measured in the testbed editor, on a page whose blocks carry the tags below. The pure half is `slot-options-build-test.php` (which families get the row), `slot-fold-repeater-test.js` (no step after the root, the control mounted by name), `media-picker-shape-test.js` (the picker's write) and `preview-label-test.php` (the label).

| Row | Do | Expected |
|---|---|---|
| MRE1 | open the Source menu on `{{image}}` | a **Specific Media Item** row is offered (no visible block: editor (Claude in Chrome)) |
| MRE2 | open it on `{{text}}`, `{{content}}`, `{{title}}`, a `{{join}}` field and a `{{table}}` column | no Specific Media Item row (no visible block: editor (Claude in Chrome)) |
| MRE3 | open a `try_image` attempt's Source menu; then `try_text`'s | Specific Media Item on the first, not the second (no visible block: editor (Claude in Chrome)) |
| MRE4 | pick Specific Media Item on `{{image}}` | a Select Media button, a "will be skipped until one is selected" warning, no Add step (no visible block: editor (Claude in Chrome)) |
| MRE5 | press Select Media, pick the PDF (`fixture-brochure`) and then an image | the library offers every attachment type; the tag reads `src:media,<ID>`; the picture or the attachment's name shows with Change and Remove (no visible block: editor (Claude in Chrome)) |
| MRE6 | with a media root filled, look for Add step | none (no visible block: editor (Claude in Chrome)) |
| MRE7 | the editor preview of `{{image src:media,900003\|as:alt}}`, then `src:media,900006`, then an unknown id | `Image Alt Text from Media: Fixture Photo`; the PDF's title likewise; `media <id> (not available)` (no visible block: editor (Claude in Chrome)) |
| MRE8 | a `try_image` attempt rooted at a media item with `use` left at Field and no key | no "no key" warning on the preview (no visible block: editor (Claude in Chrome)) |
| MRE9 | `bws render-tag` each example in the `image` `src` AI-syntax hint (`src:media,57` against a real attachment id) | renders the attachment, as the hint says. MEASURED 2026-12-01 (clean seed, `/matrix-post-meta/`): `src:media,900003` renders the attachment for `as:id` (900003), `as:alt` (Fixture photo alt text), `as:title` (Fixture Photo) and the url; `src:media,900006|fallback:media,900004` (the PDF) prints the fallback id 900004; `src:media,900007` (audio with a thumbnail) prints the thumbnail id 900004, `src:media,900008` (none) prints nothing. The hint's other examples (`parent`, `post,42`, `terms,category`, `refs`, `rows`) are generic shapes the fixture holds no image behind, so they render empty here (no visible block: render-tag) |
| MRE10 | on `{{image}}` set the Image Field to Field with key `hero`, then pick Specific Media Item as the source | the Image Field select and the field key are no longer drawn; the tag reads `src:media,...` with no `use` or `key` (no visible block: editor (Claude in Chrome)) |
| MRE11 | from MRE10, switch the source back to Current Context | the Image Field select and key come back at the tag's normal default (Field, empty key), not at `hero` (no visible block: editor (Claude in Chrome)) |
| MRE12 | a `try_image` attempt set to Field `hero`, then switch its source to Specific Media Item; then switch it back | while on Specific Media Item the attempt draws no Field group and its wire holds only `src(media,...)`; back on Current Context the Field group returns at the attempt's default (slot 1: Field, empty key; a later attempt: Same as Previous) (no visible block: editor (Claude in Chrome)) |
| MRE13 | a `try_image` attempt 2 with source Same as Previous Source, attempt 1 rooted at Specific Media Item | KNOWN EDGE (accepted 2026-12-01, stated in `editor-controls.md`; editor half measured 2026-12-01, confirmed): attempt 2 still draws its Field group (the control judges the attempt's own chain, not the carried one), while the render ignores its `use`/`key` (no visible block: editor (Claude in Chrome)) |

**Measured result, MRE1 to MRE8 and MRE10 to MRE13** (testbed block editor in Chrome, 2026-12-01, build `581e231`, on a scratch draft page holding the tags and trashed afterward; each tag opened in the Dynamic Tags modal, the native selects set by script, the Select Media library and Change/Remove clicked): MRE1 pass: the Source select lists Media Item. MRE2 pass: no Media Item on `{{text}}`, `{{content}}`, `{{title}}`, either source in a `{{join}}` or any of the three sources in a `{{table}}`. MRE3 pass: both attempt Sources of `try_image` offer it, neither of `try_text`. MRE4 pass: a Select Media button, the red "This tag will be skipped until one is selected." line, no Add step. MRE5 pass: the library lists the five images, the PDF and both audio files with no type filter; the PDF writes `src:media,900006` and shows its title `Fixture Brochure` with Change and Remove; an image writes `src:media,900003` and shows the picture. MRE6 pass: with a media item filled the modal's buttons are Change and Remove, no Add step. MRE7 pass on the label wording, one correction to the row: the block canvas shows the resolved value whenever one exists (the plugin's normal preview behavior), so `src:media,900003|as:alt` shows `Fixture photo alt text`, not a label; where nothing resolves the label shows, `[Image Alt Text from Media: Fixture Brochure]` for the PDF and `[Image Alt Text from media 999999 (not available)]` for the unknown id. MRE8 pass: `{{try_image A:src(media,900006)|as:alt}}` previews `[Try Image Alt Text]`, no key warning. MRE10 pass: with Field and key `hero` set (`{{image key:hero}}`), picking Media Item drops the Image Field select and the key input and the tag reads `{{image src:media}}` (then `src:media,<ID>` once an item is chosen), no `use` or `key`. MRE11 pass: switching back gives `{{image}}` with the Image Field select at Meta/Option Field and an empty key input, not `hero`. MRE12 pass: slot 1 `A:key(hero)` on Media Item reads `A:src(media)` with no Field group; back on Current Context the tag is `{{try_image}}` and the Field group returns at its default (the Meta/Option field, empty key); a later attempt switched to Media Item draws no Field group and returns at Same as Previous. MRE13 pass (the known edge, confirmed): with attempt 1 on Media Item, attempt 2 at Same as Previous Source (`A:src(media)|B:src(same);use(same)`) still draws its Image Field select, showing Same as Previous. No JavaScript errors from the plugin were seen; the console held only React warnings.
