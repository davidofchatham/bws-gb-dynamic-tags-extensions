# Archive: the 2026-12-04 audit security fixes, remaining gaps (SHIPPED 1.27.0)

> **DESIGN HISTORY — A RECORD, NOT A CURRENT-STATE SOURCE.** This file says what was decided and built when it was written, and is **not corrected** when policy or code later moves (`CLAUDE.md` §Spec lifecycle owns that rule). Cite it for PROVENANCE — what a decision was hardened against, what a build actually did — never as a statement of how the code works now. For current state: the PHPDoc at the enforcing sites, [`docs/tag-reference.md`](../tag-reference.md), and `CHANGELOG.md` §1.27.0.

**Provenance.** Lifted 2026-12-05 from the spec the remaining gaps were built from, on branch `fix/audit-2026-12-04`. On lift, the status line was updated and the paragraph keeping the file private until release was removed; nothing else needed sanitizing. `handoff.md`, named below, was not committed.

---

# Release 1.27.0: audit security fixes, remaining gaps

Status: built (6cba83f), live editor checks done; released in 1.27.0 (2026-12-05)

## Problem

Branch `fix/audit-2026-12-04` (not pushed) fixes the audit's security findings. The release waits on gaps found in those fixes. State of the branch, fixes already built, test results, and the unfiled finding list: `handoff.md` in this directory. Its "PAUSED" section is superseded by this spec.

## Facts measured (testbed unless said)

- Field filtering (`{{content use:key}}`, `{{text}}`): iframe kept; `<script>` and `<style>` tags stripped but their contents print as text; `<form>`, `<input>`, `<select>` stripped; `svg` removed; `<source>` stripped from `video`.
- Post bodies (code reading): `ContentProcessor::render` extracts `<style>` and queues its CSS for the footer, then filters. Script contents print as text. `render_fallback` (low memory) retrieves CSS from block comment attributes only.
- The extraction regex in `extract_and_queue_inline_styles` accepts only `</style>`. Run in plain PHP, `<style></style ><script>alert(1)</script></style>` captures the script as CSS, which the footer prints raw. Not checked in a real page render.
- Shortcodes: our code never runs them. `{{content}}`, `{{content use:key}}`, `{{text}}`, and GB's `{{post_meta}}` print them literally under `do_blocks` alone, and they run when the page goes through `the_content`, in the HOST post's context. GP Premium Block Elements run `do_shortcode`; Hook Elements only with "Execute Shortcodes" on.
- `mailto:` injection: `me?bcc=spy%40evil.test&x=@example.com` passes `is_email()` and `bws_email_render_one()` renders it as `href="mailto:me?bcc=spy%40evil.test&amp;x=@example.com?subject=Hi"`.

## Build, on `fix/audit-2026-12-04`

1. `bws_sanitize_rich_content` deletes `<script>` and `<style>` elements with their contents before kses (closing tags such as `</script >` included), and allows `source` and `track`. Forms and SVG stay stripped. CSS in a field value is dropped, not extracted: the footer prints extracted CSS unfiltered, and field values are less trusted than post bodies.
2. The style extractor also matches `</style >`. `render_fallback` extracts literal `<style>` elements before filtering.
3. `{{content}}` prints `get_the_password_form()` when the protected post is the page being viewed (proposed test: `is_singular()` and the queried object ID is that post). Loops and related reads stay empty or show the fallback. Confirm the form survives output filtering. The gap itself was not reproduced with a real GP content template.
4. `mailto:` links percent-encode the part before `@`, including when obfuscated.
5. Docs: CHANGELOG `[Unreleased]`; `docs/tag-reference.md` (a post password protects only the post body through these tags); `readme.txt` upgrade notice under `= Unreleased =` (text below). If item 3 changes what the notice should say, show the user.
6. Three `docs/future-work.md` rows: CSS in ACF Extended Pro block editor custom fields (item 1 drops it); running shortcodes inside `{{content}}`'s render, in the source post's context (see Decisions); gating keyed field reads from password-protected posts.
7. Tests for items 1 to 4, then `tools/test/run-all.sh`, testbed render checks, page snapshots, and live editor checks (browser, testbed) of the Format box and the converter error row. Run `node tools/triggers/match.js` on each touched file.
8. Commit on the branch, update `handoff.md`, make a git bundle of `main..fix/audit-2026-12-04`. Do not push. Never merge into `main` before the release step.

## Upgrade notice text (approved)

> ⚠ Security release. Script and style blocks, forms, and SVG stored in fields no longer print. {{content}} hides password-protected posts until unlocked. A rows or refs step from the site reads only allowed options. Developers: repeater rows passed to bws_dynamic_tags_source_visible lose four keys.

## Decisions

- Shortcodes in field values keep running when the surrounding page runs them, matching GB's `{{post_meta}}`. Accepted risk: anyone who can write the field can run any registered shortcode.
- Shortcode doc drift (`docs/post-content-processing-reference.md` says `do_blocks()` resolves shortcodes; both lines date to `ead6478`, 2026-05-18): the CODE moves, after this release, as a future-work row. The doc stays wrong until then. Do not edit it in this release.
- Keyed field reads from password-protected posts ship ungated. WordPress passwords do not protect meta, and gating needs its own design.
- The other audit findings (#188 to #203, FW-208 to FW-210) wait for a later release, including the two rated high (converter loads all post content on upgrade; `(` breaks a table column slot).

## Release, after the build

Version 1.27.0, shipping all of CHANGELOG `[Unreleased]` and the 5 local `main` commits ahead of `origin`. No pull request. Merge to `main` locally and tag, then ask the user before pushing `main` and the tag together.
