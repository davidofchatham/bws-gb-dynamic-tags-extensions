# `{{email}}` Regression Matrix

Standing manual regression suite for the `{{email}}` base tag. Rows anchor invariants VE1–VE4 (mailto wrap, subject, visibility, validate-before-obfuscate).

**Re-run trigger:** a change to `bws_base_email_resolve_value`, `bws_email_finish_values`, `bws_email_render_one`, `bws_email_obfuscation_enabled`, `bws_resolve_fixed_values` or `bws_email_callback`.

**How to run:** on the fixture testbed, seeded from the `core-structures` blueprint (see [`tools/fixtures/core-structures/README.md`](../fixtures/core-structures/README.md)) — page `/matrix-post-meta/` renders the E1 rows (section "Email E1"); the EM6 rows take substituted keys and are not on it. The fixture seeds email obfuscation OFF (see [`docs/testbed.md`](../../docs/testbed.md), the `{{email}}` obfuscation note), so addresses read plainly. E1 verified 2026-09-29 via `render-tag`.

## EM6 — `{{email}}` base tag (1.9.0)

Needs an email-valued field: an ACF options-page email field for `src:site` (e.g. `org_email`), and a post/term meta email field for the cross-source rows. `[SUB ...]` = substitute a real key.

| # | Tag | Expected |
|---|---|---|
| EM6.1 | `{{email src:site\|key:[SUB org_email]}}` | `<a href="mailto:VALUE">VALUE</a>`, clean — the fixture seeds obfuscation OFF (manifest entry owns why). Entity-encoded instead when the toggle is on, which is EM6.9 |
| EM6.2 | `{{email src:site\|key:[SUB org_email]\|noLink}}` | plain address, no anchor |
| EM6.3 | `{{email src:site\|key:[SUB org_email]\|subject:Hello there}}` | anchor with `?subject=Hello%20there` in href |
| EM6.4 | `{{email src:site\|key:[SUB org_email]\|subject:Quote\: 20\% off}}` | href subject = `Quote%3A%2020%25%20off` (escaped editor-side, rawurlencoded at render) |
| EM6.5 | `{{email key:[SUB contact_email]}}` (no src) | post/term meta email, wrapped |
| EM6.6 | `{{email src:site\|key:[SUB org_email]\|fallback:dept@example.com}}` with the primary field EMPTY | `dept@example.com`, wrapped (fallback fires) |
| EM6.7 | `{{email src:site\|key:[SUB a non-email text option]}}` | **empty** (invalid → no fallback set → empty) |
| EM6.8 | `{{email src:site}}` (no key) | **empty**; editor preview `[⚠ No field key set]` |
| EM6.9 | Global **Email → Obfuscate** ON, re-run EM6.1, then turn it back OFF | `antispambot` entities in both the href and the display text, and NOT double-encoded (VE4 — its output is terminal-escaped and never re-`esc_html`'d). The direction reversed when the fixture default moved to OFF; this is the only row that wants it on, and leaving it on makes every `{{email}}` sweep compare randomized bytes |
| EM6.10 | Try to insert `{{email}}` on a Button / Image / link (`<a>`) element | tag **hidden** in the GB dynamic-tag selector (visibility gate) |

## E1 — the fixed read (FW-141)

`use:fixed` shows the author's address once per resolved source, finished exactly as `fallback` is (validated, obfuscated per setting, `mailto:` with `subject`, `noLink`). Never written on the wire: `fixed:` alone implies the read.

| # | Tag | Expected |
|---|---|---|
| E1.1 | `{{email fixed:info@example.com}}` | `mailto:info@example.com` anchor, display `info@example.com` |
| E1.2 | `{{email fixed:info@example.com\|subject:Hello there}}` | `mailto:info@example.com?subject=Hello%20there` |
| E1.3 | `{{email fixed:info@example.com\|noLink}}` | plain `info@example.com`, no anchor |
| E1.4 | `{{email src:refs,related_staff\|fixed:info@example.com\|noLink\|sep: / }}` | `info@example.com / info@example.com` (one per staff post) |
| E1.5 | `{{email src:refs,no_such_rel\|fixed:info@example.com\|fallback:sales@example.test\|noLink}}` | `sales@example.test`: no source resolved, so the fixed address does not print and the fallback fires |
| E1.6 | `{{email fixed:not-an-email\|fallback:sales@example.test\|noLink}}` | `sales@example.test`: an invalid entry is empty |
| E1.7 | `{{email fixed:not-an-email}}` | empty (invalid, no fallback) |
| E1.8 | `{{email src:ref\|ref:related_staff\|key:contact_email\|fixed:info@example.com\|noLink}}` | `jane@example.test`: a stored `key`+`fixed` pair reads the key |
| E1.9 | `{{email src:site\|fixed:info@example.com\|noLink}}` | `info@example.com`: the site is a source |

## E2 — a fixed `try_email` attempt (FW-141 05)

A `try_email` attempt can be the fixed read, finished as in E1. It takes its turn like any attempt: a field attempt with a value before it wins, an empty or invalid one falls through, and a fixed attempt whose own chain resolves nothing is empty too. Visible on `/matrix-post-meta/` (section "Email E2"). Verified 2026-09-29 via `render-tag`.

| # | Tag | Expected |
|---|---|---|
| E2.1 | `{{try_email A:fixed(info@example.com)\|noLink}}` | `info@example.com` |
| E2.2 | `{{try_email A:src(refs,related_staff);key(contact_email)\|B:fixed(info@example.com)\|noLink}}` | `jane@example.test, tom@example.test`: the field attempt has a value, so the fixed attempt never runs |
| E2.3 | `{{try_email A:key(nonexistent_field)\|B:fixed(info@example.com)\|noLink}}` | `info@example.com`: the empty field attempt falls through |
| E2.4 | `{{try_email A:fixed(not-an-email)\|B:fixed(info@example.com)\|noLink}}` | `info@example.com`: an invalid entry is empty, so the next attempt runs |
| E2.5 | `{{try_email A:src(refs,no_such_rel);fixed(info@example.com)\|fallback:sales@example.test\|noLink}}` | `sales@example.test`: no source resolved, every attempt empty, so the fallback fires |
| E2.6 | `{{try_email A:fixed(info@example.com)\|subject:Hello}}` | `mailto:info@example.com?subject=Hello` |
| E2.7 | `{{try_email A:src(refs,related_staff);fixed(info@example.com)\|sep: / \|noLink}}` | `info@example.com / info@example.com`: once per staff post |

## Fail triage

- **`{{email}}` display shows `&#x…;` entities as literal text:** antispambot output was double-escaped (`esc_html` on top of `antispambot`) — VE4: emit antispambot output raw.
- **`{{email …|subject:}}` href subject corrupted / truncated:** VE2 — subject must be `rawurlencode`d once at render, NOT unescaped in PHP (GB's `parse_options` already unescaped `\:`/`\|`).
- **`{{email}}` wraps a non-email value / outputs `mailto:garbage`:** VE4 — `is_email()` must validate the RAW value before any wrap; invalid → fallback → empty.
