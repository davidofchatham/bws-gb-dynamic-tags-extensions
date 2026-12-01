# Archive: FW-197, a specific image as the primary source: the `media,<ID>` root and the fallback in the same shape (SHIPPED, unreleased)

> **DESIGN HISTORY — A RECORD, NOT A CURRENT-STATE SOURCE.** This file says what was decided and
> built when it was written, and is **not corrected** when policy or code later moves (`CLAUDE.md`
> §Spec lifecycle owns that rule). Cite it for PROVENANCE — what a decision was hardened against,
> what a build actually did — never as a statement of how the code works now. For current state:
> the PHPDoc at the enforcing sites (`Sources\Media` for the root, `bws_media_fallback_id()` for the fallback shapes, `bws_migrate_image_fallback_to_media()` for the rewrite), [`docs/tag-reference.md`](../tag-reference.md) §`image`, and `tools/test/media-root-test-matrix.md`.

**Provenance.** Lifted 2026-12-01 from the feature spec the work was built from, on branch `feat-197-media-root`. Settled in a grilling session (user, 2026-12-01) and revised the same day. Decisions 1 to 16 below are the spec as it stood at build; what the build did differently is under **As built**. Nothing needed sanitizing on lift.

---

# Media root: a specific image as the primary source, and the fallback in the same shape

## Problem

`{{image}}` and `try_image` can name a specific image only as the fallback (`fallback:<ID>`, a bare attachment id written by `bws-media-picker`; a pre-1.7.3 URL still resolves). The primary read can only be a source's featured image, a keyed field, or the site logo. An author who wants "this image" as the primary source has no way to say it. The post picker does not offer attachments, and a hand-written `src:post,<ID>` naming one does not help: the image read's analog there is the attachment's own featured image, which an image attachment does not have.

## Decisions

### Wire and resolution

1. **`media,<ID>` is a chain root**, beside `post,<ID>` and `term,<ID>` (tag-reference §`src` option values), through the same root-argument seam (`get_root_argument()`, `bws_root_argument_row()`, `bws_factory_registry_source()`). Name: `media`.
2. **Post kind, no steps.** It resolves to `{ kind:'post', id }`. An id that is not an attachment REFUSES (resolves nothing), as does a bare `media`. **No step may follow it**: the editor offers none, and the engine refuses `media,<ID>;…` on every tag. "A media root is the item" then has no exception, which is what lets decision 12 hide the read controls. Allowing steps later is additive.
3. **The media item read** (the media root only): an image attachment renders itself, with `as` choosing url/id/alt/title/caption; a non-image attachment renders its own thumbnail (audio and video attachments can carry one) if it has one; otherwise the fallback. `src:post,<ID>` naming an attachment and `refs` to attachments keep today's behavior (the implicit read is the featured image).
4. **`use` and `key` are ignored under a media root** on the image tags: the read is fixed by decision 3, so a hand-written `use`/`key` changes nothing. Decision 13 strips them in the editor.
5. **Non-image attachments: measure.** Record on the testbed what decision 3 renders for a PDF, an audio file with a thumbnail, and one without, for each `as` mode, in tag-reference.
6. **`try_image` slots.** A slot rooted at `media` reads the item at every slot position. Its `use` is ignored like the base tag's (decision 4), so carry-over and `use(same)` do not apply to it. Pin this in `try-slot-loop-test.php` and `slot-fold-test.php` before the build relies on it (it narrows the implicit-in-slot rule, tag-reference §Design principle, for media-rooted slots).

### Fallback

7. **`fallback:media,<ID>`** is the new shape and the only one the fallback grammar accepts as authored. No `post,<ID>` or chain in the fallback; widening later is additive.
8. **Compatibility.** The reader (`bws_image_stated_fallback()` → `bws_handle_media_fallback()`) accepts a bare id and a legacy URL FOREVER, so stored content never breaks. A Migration Tool option-migration entry rewrites a bare id to `media,<ID>`, and a URL that resolves to an attachment to `media,<ID>`; an unresolvable URL is left untouched and reported as declined. The picker writes the new shape. Scope: the base `{{image}}` and `try_image`; the deprecated families migrate to base anyway.

### Offering and editor

9. **Offered on `{{image}}` and `try_image` slots only.** It RESOLVES on every tag when hand-written (offering is not resolving, tag-reference §Root enum membership), so `{{text src:media,12|key:photo_credit}}` reads attachment meta. Not offered in `{{join}}` fields or `{{table}}` columns.
10. **Mechanism: the source declares the tag families that offer it.** A new internal method on the source contract, default "all" so every existing root is unchanged; `bws_registered_root_rows()` takes the caller's family and filters. No public integrator API until asked.
11. **Root-argument control = the existing media-library picker** (`bws-media-picker`), the one the fallback uses. `bws_registered_root_rows()` derives `arg.kind` from the context type (`post`), so the control is chosen by the declared `control`, not by kind.
12. **The `use`/`key` group is hidden under a media root**, on the base tag and in `try_image` slots.
13. **Root switch reconcile** (the existing reconcile-on-source-change): switching TO `media` strips `use` and `key`; switching AWAY shows the group again with the tag's normal default (Field, empty key).
14. **Editor tag configuration preview** names the source as `post,<ID>` does: the attachment's title, else "Media #<ID>"; a missing-argument warning mirrors bare `post`'s. Row(s) in `editor-tag-previews.md`.

### Out of scope

15. `src:site`'s explicit `use:featured` for the logo is unchanged (FW-80 carries the note).
16. **Attachment custom meta on the image tags.** Reaching it needs a rethink of `use`/`as`; it gets its own tracker row. FW-197 closes at merge.

## Touches (expected; confirm while building)

- Source class for `media` + registration; root-argument declaration; the no-steps refusal in the chain compile/engine.
- Source contract: offering-families method; `bws_registered_root_rows()` + its two callers (`bws_build_src_chain_option`, `bws_build_fold_slot_options`).
- Image read: the media item read for a media root (`base-tags.php`, `image-tags.php`).
- Fallback reader: `bws_image_stated_fallback()`, `bws_handle_media_fallback()`; `bws-media-picker` write shape (`image-tag-controls.js`).
- Migration: an option-migration entry in `bws_register_option_migrations()` (`deprecated-tags.php`).
- `try_` slot loop: the slot read for decision 6.
- Editor: hiding the `use`/`key` group on the base tag (conditional options) and per slot (`slot-fold-control.js`), the root-arg control wiring, reconcile on src change, no step picker after a media root.
- Preview: the shared preview source namer (`preview-helpers.php`).
- AI-syntax hints: a new root value is a hinted-option change (`ai-syntax-hints.php`).

## Update triggers this will hit (CLAUDE.md §Update triggers)

Chain-ROOT offering change · Chain COMPILE change (no-steps refusal) · Field-option LEAF or slot-read change · `try_` slot LOOP change · Folded-slot CONTROL change · Fold MIGRATION change (option-migration engine) · Option-migration ORDER change · New/changed editor preview text · AI-SYNTAX HINT change · New source class / option value (tag-reference first; CHANGELOG) · New matrix rows → visible testbed blocks + page-snapshot baseline · User-visible feature ships (README `[UNRELEASED]` + CHANGELOG).

## Docs to update at build

- `docs/tag-reference.md`: root table row for `media,<ID>` (no steps); the media item read; `image` options (group hidden under media, fallback shape); measured non-image result.
- `docs/editor-controls.md`: the hidden group and the reconcile.
- `docs/editor-tag-previews.md`: source naming + warning rows.
- `docs/deprecated-tags-options.md`: fallback value-shape rename row.
- README overview (`[UNRELEASED]`), CHANGELOG `## [Unreleased]`.

## Process

Branch `feat-197-media-root` + PR. Tickets under `issues/` beside this file. At merge this spec lifts into `docs/design-history/` and the PR body is written (`docs/agents/issue-tracker.md` §When the work merges); FW-197 moves to Closed / Retired.

Found while grilling, separate from this work: #177 (the entity picker's filter keeps the first kind's groups after a root-kind switch).


## As built

What the build and the integration pass changed or added against the decisions above. The decisions stay as written.

- **Decision 8 says an unresolvable URL is "reported as declined"; it ships as skipped.** The Migration Tool's declined channel is the ownership guard, which carries an opt-in action. A fallback URL that names no attachment is informational, so it is listed in the scan's skipped channel (reason `unresolvable_fallback_url`) and the tag is left whole. Decided by the user 2026-12-01.
- **Decision 3's `as:title` read.** The media item read handles `as:title` itself, because `bws_get_attachment_data()` has no title mode and falls to the URL. That gap in the shared function is tracked as #179 and not fixed here.
- **A non-image attachment named as a fallback.** `fallback:media,<ID>` naming a non-image attachment reads that attachment itself and never its thumbnail; the thumbnail read belongs to the media root (decision 3). Decided by the user 2026-12-01.
- **Decision 6 found a real defect.** The per-slot key gate in the `try_` slot loop skipped a media-rooted slot that carried `use:key` and no key, before the item read ran. `bws_try_slot_needs_key()` now takes the slot's source and exempts a media root.
- **Decisions 12 and 13 judge a slot on its own chain.** A `try_image` slot that reads `src(same)` over a media root still draws its Field group, while the render ignores that slot's `use` and `key`. Accepted as a known edge by the user 2026-12-01.
- **Decision 14's wording stands.** The preview names the item `Media: <title>` or `Media #<ID>`, and a bare-id fallback previews the same way.
- **Decision 5, measured.** On the testbed: an image attachment renders itself for every `as` mode; audio with a thumbnail renders that thumbnail; audio without one and a stub PDF render nothing of their own, so the stated fallback shows. A real PDF with generated page previews was not measured.
- **The editor rows were measured 2026-12-01** in the testbed block editor, after the integration pass (which had no administrator login): MRE1 to MRE8, MRE10 to MRE13 and the fallback picker row T8.33 all pass, with one correction to MRE7's wording (the canvas shows the resolved value, the label only where nothing resolves). The results are in `tools/test/media-root-test-matrix.md` §MRE and `text-test-matrix.md` T8.33. The `gp_elements` post that holds the T8.22 and T8.29 blocks hit a WordPress critical error on its edit screen, so T8.33 was run on copies of the two blocks.
