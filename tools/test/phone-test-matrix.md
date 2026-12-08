# `{{phone}}` Regression Matrix

**Standing manual regression suite** for the `{{phone}}` base tag (v1.10.0) — not a one-shot plan checklist. Rows are anchored to invariants (VP1–VP-vis), so they stay valid past the SPEC's post-ship truncation.

> **Re-run trigger:** after any change to `bws_phone_normalize_tel` (or its trunk-strip / length-gate / strip-CC sub-helpers), `bws_base_phone_resolve_value` (the read seam `{{try_phone}}` shares since FW-136), `bws_phone_callback` (the shell over it), `bws_phone_render_one`, the two `phone.*` settings, or the phone preview branch.
>
> **Two layers:**
> - **Algorithm (pure, automated):** `php tools/test/phone-normalize-test.php` — 19 cases over VP-hyphen / VP3 / VP-strip / VP4 / VP-href-safe. Run first; must be green before manual rows.
> - **Integration (manual, WP):** the PH-rows below — sources, list mode, `noLink` render, fallback, preview, settings. Run on a WP test instance with **GenerateBlocks (Pro)** + **ACF**, per the runtime-debug workflow (TEST instance, never the live/cached site).

**How to run:** on the fixture testbed, seed the `core-structures` blueprint (see [`tools/fixtures/core-structures/README.md`](../fixtures/core-structures/README.md)) — the page `/matrix-post-meta/` renders every row below with the fixture keys already substituted; term-hop cases live on `/matrix-terms-mixed/` and `/matrix-terms-junk/`. Keys named in the rows are the blueprint's fixture keys (`manifest.php` is authoritative). On any other instance, substitute your own keys. Settings rows assume **Settings → Tag Extensions → Phone**.

---

## PH0 — href rebuild (model C, VP-hyphen) — global CC `1`, strip OFF

| # | Field value | Tag | Expected href / output |
|---|---|---|---|
| PH0.1 | `(987) 654-3210` | `{{phone key:main_line}}` | `<a href="tel:+1-987-654-3210">(987) 654-3210</a>` (author groups reused) |
| PH0.2 | `987.654.3210` | `{{phone key:booking_line}}` | href `tel:+1-987-654-3210` (dots → hyphens) |
| PH0.3 | `(987)654-3210` | `{{phone key:after_hours_line}}` | href `tel:+1-987-654-3210` (parens break group, no space) |
| PH0.4 | `9876543210` | `{{phone key:sms_number}}` | href `tel:+19876543210` (**bare digits → no internal hyphens**) |
| PH0.5 | `987 654 3210` | `{{phone key:intl_desk}}` | href `tel:+1-987-654-3210` (spaces → hyphens) |

## PH1 — country code 2-tier + trunk-0 (VP3)

| # | Field | Global CC | Tag | Expected |
|---|---|---|---|---|
| PH1.1 | `+1 987 654 3210` | `44` | `{{phone key:us_toll_free}}` | href `tel:+1-987-654-3210` (**in-field `+` wins**, global ignored) |
| PH1.2 | `0011 22 3333` | (empty) | `{{phone key:intl_exchange}}` | href `tel:+11-22-3333` (`00`→`+`) |
| PH1.3 | `07911 123456` | `44` | `{{phone key:uk_mobile}}` | href `tel:+44-7911-123456` (**trunk 0 stripped** on CC apply) |
| PH1.4 | `07911 123456` | (empty) | `{{phone key:uk_mobile}}` | href `tel:07911-123456` (**national, trunk 0 KEPT**, no `+`) |
| PH1.5 | `9876543210` | (empty) | `{{phone key:sms_number}}` | href `tel:9876543210` (national, no `+`) |

The `phone` picker description (mirrored from the README tag overview) makes two claims, and these rows are what hold them: link text shows the number as entered (PH0.1, PH0.4, PH3.1, PH4.1), and the default country code is added only to numbers with no international prefix (PH1.1, PH1.2, PH1.3, PH1.5). Both measured on the testbed 2026-11-04 with country code `1` via `render-tag`: `(987) 654-3210`, `9876543210`, `+1 987 654 3210`, `0011 22 3333`, `07911 123456` and `555-867-5309 x99` each print as stored inside the anchor, and only the first, second, fifth and sixth gain `+1` in the href.

## PH2 — separated-CC dedupe (VP-cc-dedupe) — global CC `1`

Author SEPARATED the CC (any non-digit: space/paren/dot/hyphen). Auto-detected, **flag-agnostic** — strip setting makes no difference. No double prefix.

Fixture keys: `support_tollfree` (PH2.1/PH2.2/PH2.6), `sales_tollfree` (PH2.3), `fax_tollfree` (PH2.4), `intl_support` (PH2.5).

| # | Field | Strip setting | Expected |
|---|---|---|---|
| PH2.1 | `1-800-555-1212` | OFF | href `tel:+1-800-555-1212` (first group `1` == CC → deduped, NOT doubled) |
| PH2.2 | `1-800-555-1212` | ON | href `tel:+1-800-555-1212` (same — dedupe short-circuits strip) |
| PH2.3 | `1 (800) 555-1212` | OFF | href `tel:+1-800-555-1212` (parens+space separator, same split) |
| PH2.4 | `1.800.555.1212` | OFF | href `tel:+1-800-555-1212` (dot separator, same split) |
| PH2.5 | `12-800-5551` | OFF | href `tel:+1-12-800-5551` (first group `12` != CC `1` → no dedupe, CC prepended) |
| PH2.6 | `1-800-555-1212` | OFF, global CC **empty** | href `tel:1-800-555-1212` (no CC → nothing to dedupe; national) |

## PH2b — strip unseparated leading CC (VP-strip) — global CC `1`

FLAT digits only (no separator marks the CC). Dedupe cannot fire (structure-gated); opt-in strip is the only path. This is the ambiguous case the warning covers.

Fixture keys: `flat_tollfree` (PH2b.1/PH2b.2/PH2b.4), `flat_local` (PH2b.3).

| # | Field | Strip setting | Expected |
|---|---|---|---|
| PH2b.1 | `18005551212` (flat, leading 1) | **ON** | href `tel:+18005551212` (leading CC `1` stripped then re-applied once — single prefix) |
| PH2b.2 | `18005551212` (flat, leading 1) | OFF | href `tel:+118005551212` (double prefix — the hazard the flag guards; no separator to auto-detect) |
| PH2b.3 | `8005551212` (no leading 1) | ON | href `tel:+18005551212` (nothing to strip; CC applied once) |
| PH2b.4 | `18005551212` (flat) | ON, global CC **empty** | href `tel:18005551212` (no-op — strip needs a CC to match; national, no `+`) |

## PH3 — `noLink` + list mode + fallback (VP1, VP4)

| # | Setup | Tag | Expected |
|---|---|---|---|
| PH3.1 | field `07911 123456` | `{{phone key:uk_mobile\|noLink}}` | `07911 123456` (**plain text, stored verbatim**, no anchor) |
| PH3.2 | `/matrix-post-meta/` (terms support + sales, both valid) | `{{phone srcTermIn:department\|key:phone\|limit:5}}` | each valid number its own `<a tel:>`, joined by `, ` (`limit` defaults to **1** — without it only the first term renders) |
| PH3.3 | `/matrix-terms-mixed/` (adds warehouse, value `abc`) | as PH3.2 | junk term **skipped**; valid ones joined (strict, no plain passthrough) |
| PH3.4 | `/matrix-terms-junk/` (warehouse only) | as PH3.2 + `\|fallback:555-123-4567` | fallback number wrapped (fires only on all-empty) |
| PH3.5 | field empty, no fallback | `{{phone key:unused_line}}` | empty output on front end |
| PH3.6 | field `12345` (too short) | `{{phone key:short_code}}` | empty (length gate <7) — VP4 |

## PH4 — extension sever + sources (VP4, cross-source)

| # | Field | Tag | Expected |
|---|---|---|---|
| PH4.1 | `555-867-5309 x99` | `{{phone key:front_desk_ext}}` | href `tel:+1-555-867-5309` (**`x99` severed**, dials main); display shows the raw incl. `x99` |
| PH4.2 | option `org_phone` on options page | `{{phone src:site\|key:org_phone}}` | wp_options/ACF-options number wrapped |
| PH4.3 | post meta on current post | `{{phone src:current\|key:main_line}}` | post-meta number wrapped |
| PH4.4 | related-post field via `src:ref` (jane-partner) | `{{phone src:ref\|ref:related_staff\|key:main_line}}` | traversed-entity number(s) wrapped, list mode |

## PH5 — preview + visibility (VP-vis, preview)

| # | Check | Expected |
|---|---|---|
| PH5.1 | Editor preview, `key` empty | `[⚠ No field key set]` (no visible block: editor (Claude in Chrome)) |
| PH5.2 | Editor preview, `key:phone` set | `[Phone: 'phone']` (label-only, no sample href) (no visible block: editor (Claude in Chrome)) |
| PH5.3 | Tag picker on an `<a>` / `<button>` / `<img>` / `<picture>` element | `{{phone}}` **not offered** (visibility gate) (no visible block: editor (Claude in Chrome)) |

## PH6 — security (VP-href-safe)

| # | Field | Expected |
|---|---|---|
| PH6.1 | `+1-987"><script>654-3210` (fixture key `hacked_line`) | href is `tel:+1-987-654-3210` (digits+hyphens only; `"><script>` discarded as a separator); **no script in source**; display shows the raw string HTML-escaped as text |

## PH7 — fixed read (FW-141)

`use:fixed` shows the author's number once per resolved source, finished exactly as `fallback` is (normalized, CC, `tel:`, `noLink`). Never written on the wire: `fixed:` alone implies the read. Visible on `/matrix-post-meta/` (section "Phone PH7"). Global CC `1`, as PH0–PH6. Verified 2026-09-29 via `render-tag`.

| # | Tag | Expected |
|---|---|---|
| PH7.1 | `{{phone fixed:555-867-5309}}` | `tel:+1-555-867-5309` anchor, display `555-867-5309` |
| PH7.2 | `{{phone src:refs,related_staff\|fixed:555-867-5309}}` | the same anchor twice (one per staff post), joined by `, ` |
| PH7.3 | `{{phone src:refs,related_staff,limit(1)\|fixed:555-867-5309}}` | the anchor once: the step limit applies |
| PH7.4 | `{{phone fixed:555-867-5309\|noLink}}` | plain `555-867-5309`, no anchor |
| PH7.5 | `{{phone src:refs,no_such_rel\|fixed:555-867-5309\|fallback:555-000-1111}}` | the FALLBACK number (`tel:+1-555-000-1111`): no source resolved, so the fixed number does not print |
| PH7.6 | `{{phone fixed:abc\|fallback:555-000-1111}}` | the fallback number: an entry that will not normalize is empty |
| PH7.7 | `{{phone key:main_line\|fixed:555-867-5309}}` | `(987) 654-3210` (`tel:+1-987-654-3210`): a stored `key`+`fixed` pair reads the key |
| PH7.8 | `{{phone src:site\|fixed:555-867-5309}}` | the PH7.1 anchor: the site is a source |

## PH8 — a fixed `try_phone` attempt (FW-141 05)

A `try_phone` attempt can be the fixed read, finished as in PH7: a field attempt with a value wins, an empty or unnormalizable one falls through, and a fixed attempt that resolves no source is empty. Visible on `/matrix-post-meta/` (section "Phone PH8"). Global CC `1`. Verified 2026-09-29 via `render-tag`.

| # | Tag | Expected |
|---|---|---|
| PH8.1 | `{{try_phone A:fixed(555-867-5309)}}` | `tel:+1-555-867-5309` anchor, display `555-867-5309` |
| PH8.2 | `{{try_phone A:key(main_line)\|B:fixed(555-867-5309)\|noLink}}` | `(987) 654-3210`: the field attempt has a value, so the fixed attempt never runs |
| PH8.3 | `{{try_phone A:key(nonexistent_field)\|B:fixed(555-867-5309)\|noLink}}` | `555-867-5309`: the empty field attempt falls through |
| PH8.4 | `{{try_phone A:fixed(abc)\|B:fixed(555-867-5309)\|noLink}}` | `555-867-5309`: the entry that will not normalize is empty |
| PH8.5 | `{{try_phone A:src(refs,no_such_rel);fixed(555-867-5309)\|fallback:555-000-1111\|noLink}}` | `555-000-1111`: no source resolved, so the fallback fires |
| PH8.6 | `{{try_phone A:src(refs,related_staff);fixed(555-867-5309)\|sep: / \|noLink}}` | `555-867-5309 / 555-867-5309`: once per staff post |

---

## Fail triage

- **PH0 wrong hyphens** → `bws_phone_normalize_tel` separator-map capture (step 3) or the boundary marker-shift (steps 5–7). Bare-digit case adding a hyphen = the `$has_structure` guard on the `+CC-` boundary (step 7).
- **PH1 wrong CC / trunk** → international detection (step 1) or `bws_phone_strip_trunk_zero` (gated on CC-applied; national-fallback must keep the 0).
- **PH2 strip misfire** → the VP-strip gate (ON + CC matches global + ≥7 remain). Matches GLOBAL CC only.
- **PH3 list/fallback** → callback loop (skip-invalid) + fallback-on-empty ordering.
- **PH4 ext / source** → junk-sever (step 2) or the `bws_phone_resolve_numbers` source paths.
- **PH5 preview/vis** → `preview-helpers.php` phone branch / the `visibility` registration array.
- **PH6 leak** → VP-href-safe is structural; a leak means a non-digit survived into the value (regex assert in the pure harness should have caught it).
