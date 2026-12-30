# Future work tracker

**Not a roadmap for future work.** No committed timeline on anything below; an item being built points at the branch / plan / unreleased CHANGELOG, which own the real build state. This is a single visible index of non-bug work, one heading block per **`FW-N` id**. Its shape follows a cross-project convention kept in the private bws-reference repo (`practices/tracker.md`); the operative rules are copied in below.

## Index

- [Item shape](#item-shape)
- [The no-status-column rule, revised](#the-no-status-column-rule-revised)
- [Trackers](#trackers)
  - [Correctness, Consistency, Architecture](#correctness-consistency-architecture)
  - [Feature follow-ups & UX](#feature-follow-ups--ux)
  - [Testing & infrastructure](#testing--infrastructure)
  - [Docs & vocabulary](#docs--vocabulary)
  - [Future possibilities](#future-possibilities)
- [Closed / Retired](#closed--retired)
- [Maintenance](#maintenance)

## Item shape

Each item is a `#### FW-N — <title>` heading followed by a fixed set of labeled lines:

- A **description** paragraph (1-3 sentences): what the item IS. Stable, rarely re-edited — not current state, not history.
- **Detail home:** where the design/rationale + implicit certainty (concept vs planned) live — a GH issue, a `.scratch/plans/*.md` file, a `docs/design-history/*.md` file, or a memory note. Never duplicated here; open the link for the full story.
- **Progress:** fact-based, present-tense, permanent-once-true statements only — "half X shipped", "measured on Y", "condition Z is met". Always present, even if just "Not started."
- **Open:** what's still undecided or unbuilt, when there's a real done/open split. Omitted when there's nothing beyond Progress worth stating separately.
- **Blocked by: / Interacts with:** unchanged in meaning from the old table columns — see below.

## The no-status-column rule, revised

The old rule banned tracking phase, commit, or percent-done in a cell, because that surface drifts — a phase name or a remaining-task count needs re-touching on every build session, and the FW-52 staleness this rule was written against is what happens when nobody does. **That reasoning still holds and still bans exactly that kind of statement.** What changes is the conclusion: a `Progress:` line is now allowed, but only for statements that are true FOREVER once true — a measurement taken, a threshold met, a half shipped. It may NOT hold a live estimate, a phase name, a percent-done figure, or a remaining-task count; those still drift, still need re-touching, and still belong in the branch / plan / unreleased CHANGELOG that owns the real build state. The crux: "half (a) shipped 1.15.0" is a fact that stays true forever — nothing about it goes stale. "Phase 2 of 3, ~60% done" is not — it goes stale the moment work continues, whether or not anyone edits the line. That distinction, not the presence of a Progress line, is what keeps this from repeating the FW-52 mistake.

- **`FW-N` ids are permanent.** Cross-refs use the id, never prose, so a reworded item never orphans a reference. A shipped/cut item's id retires to the Closed/Retired ledger and is never reused or reassigned.
- **Bugs do NOT go here** → GitHub Issues (`bug` label).
- **No detail duplication.** An item states that something exists, what gates it, what it touches, and where to read more — it does not carry the design itself. Certainty (concept vs planned) is read from the detail home, not stated here.
- **There is no In-flight section.** Lifecycle is two-valued: an item is in a tracker section, or it is in Closed / Retired. Progress carries the "someone is building this" bit by naming the branch or commit that holds the real state.
- Some homes are local/hidden (`.scratch/plans/` is gitignored, memory files sit outside the working dir). This tracker is the tracked, reviewable surface over them. Migrate detail into `docs/` opportunistically; until then the link still points home.

> **Agent pickup:** an item is startable when its `Blocked by:` line is `—` or every `row:`/`ship:`/`code:` gate it names is satisfied. A `code:` gate is re-derivable by grep, so an agent may clear it, but must state the check in Progress. **A `decision:` gate is human-resolved** — don't auto-start it, and don't resolve the decision yourself to unblock it. `Interacts with:` never blocks. An item whose Progress says a build is live is already being worked — do NOT pick it up as new work; read its Detail home for real state before touching it.

`Blocked by:` uses the same typed vocabulary as before: `row:FW-N` (another item) · `ship:X.Y.Z` (a version — satisfied once shipped) · `decision:<what>` (an open choice) · `code:<condition>` (a code state) · `—` (unblocked). A blocker states a CODE FACT, never a scheduling preference — "this cannot land until X", not "do this after X" — so a rescan may re-derive one from the code and swap it without asking what the ordering was meant to achieve. `Interacts with:` is softer coupling (reshapes / reshaped-by / ship-near) as `FW-N` ids + external `#issue` refs — never a gate.

## Trackers

### Correctness, Consistency, Architecture

#### FW-38 — The migration entry record: `lifecycle` is built, narrowing the shape remains

A tag migration entry's intent is an explicit hand-set `lifecycle` (`deprecated` | `retired`), in place of the callback-presence proxy that box placement used to lean on. What is left is narrowing the wide `MigrationRegistry::register()` entry shape (absorbed from FW-108 (c)) and the registration forms beyond `hidden`.

Detail home: `.scratch/plans/fw-38-entry-record.md`; CONTEXT.md I10 (the invariant), `MigrationRegistry::register()` PHPDoc (what the two values mean)

Progress: Part 1 built 2026-10-26, merged on its integration branch and released in 1.24.0. `lifecycle` is stamped by `register()` (Retired when absent), the `callback` and `prefix_removed` rules are gone, and the settings page's boxes are Deprecated and Retired. The planned `registered_by` field was dropped: the one integrating plugin deleted its aliases on 2026-09-08 and FW-129 withdrew the API that minted them, so it would have had one population and no consumer. `bws_gb_register_tag()` takes a `hidden` argument and records it, the seam FW-81 consumes; `bws_register_deprecated_tags()` is its declaration site, and FW-81's merge made the four old datetime tags its first entries (1.26.0). `tools/test/entry-lifecycle-test.php` holds the two axes in agreement, including that a tag with an entry is never listed (decided 2026-10-26).

Open: Part 2, narrowing the wide entry shape: one record with a validator against per-type shapes. Whether option entries get a `lifecycle` (the measured population is empty, 0 of 74 retired, and `legacy_fallback_removed` already maps to the two box names). The `stub` registration form (registered, returns a space, so stored blocks survive) and a generic forwarder for tags whose migration is a pure rename, so the old code can go at deprecation rather than at removal; FW-153 holds the same question; FW-178 (closed) settled its own case by registering the `try_` family hidden rather than as a stub. Whether a hidden or deprecated tag should drop its registered options and show only its editable tag string (a hidden tag needs none, measured 2026-10-23), which would apply to deprecated tags in general; FW-81 does not decide it and keeps the old four datetime tags' options registered (FW-81's D28). See [`visibility: false`](gb-constraints.md#visibility-false-hides-a-tag-from-the-picker-only).

Blocked by: —  •  Interacts with: FW-81 (closed; the first consumer of `deprecated` and of the `hidden` argument), FW-192, FW-175 (closed; entry registration stays eager, measured not worth deferring), FW-108 (closed; (c) moved here, and its order harness reads entries by `transform_callback`), FW-153 (the `gb_type` stamp), FW-129 (closed; deleted the API that minted external families), FW-174 (closed; the generator keeps `lifecycle`), FW-150 (the `term_*` entries carry `lifecycle: retired`)

#### FW-43 — Selecting half of the shared value fold

`bws_select_first_value()` — the first-non-empty-wins selecting half of the shared value fold, paired with the already-shipped combining half (`bws_collect_value_list()`).

Detail home: `docs/design-history/multi-step-slot-sources.md` §What FW-43 keeps; build-locality decision `docs/design-history/combine-text.md` §Build locality

Progress: Shipped 1.18.0 as `bws_read_bounded_sources()` (field-helpers.php), extracted from try_'s emit loop; both the content/permalink/image term loops and the try_ slot emit consumed it. FW-136 (1.21.0) deleted that emit, so the consumers since are the base collapsing reads alone (`bws_base_post_first_usable()`, `bws_base_term_first_usable()`, the content and image resolve seams), which a `try_` attempt now reaches through its base seam; the selector's own harness is `tools/test/read-bounded-sources-test.php`. The content callback's post-side collapse to one id is confirmed intentional (`{{content}}` is not list mode because a value carries no identity of its own — an assembly decision, not a resolver one; recorded on #118 (closed), a separate editor-surface concern). The #108 (closed) coverage gap is closed — the arm wiring it named was pinned under mutation until FW-136 deleted it, moving every `try_` attempt onto its base tag's resolve seam.

Open: Un-hardcoding the `same`-use prepend. (The second open clause, that the shared `try_` emit had no pure-harness coverage, dissolved with FW-136: the emit is deleted, and the attempt walk that replaced it is pinned by `tools/test/try-slot-loop-test.php`.)

Blocked by: —  •  Interacts with: FW-49 (closed; the combining half), FW-71 (closed), FW-136 (closed; deleted the `try_` emit that consumed this)

#### FW-47 — Author-kind permalink + image analogs

The 1.15.0 author kind shipped `title`/`content` only; `{{permalink}}`/`{{image}}` on an author archive render empty (honest gap) pending two design calls.

Detail home: `.scratch/plans/context-aware-base-tags.md` §Tag Dispatch (author rows) + `bws_base_user_analog_read` PHPDoc (the two deferred cases)

Progress: The permalink soft gate — a non-ambient user source — is MET since 1.19.0: query-loop item recognition now reads a user item as a user (#123, closed), and inside such a loop `{{permalink}}` is no longer circular (it used to resolve as the POST'S permalink instead, per loop-item-wins-over-ambient). The 1.19.0 ambient-analog collapse (`bws_base_ambient_analog`) also dropped the build cost for either analog to one reader case plus a carve-out flip in `bws_base_user_analog_read()`. **Why this item states the new fact rather than the old wait condition:** the doc/code drift here was resolved CODE-ward, and the code change WAS the decision — `3ed3ce1` deliberately made a user loop item resolve as a user, which is what satisfied the gate this item was written to wait on. Nothing was left unfinished against this row's text; `git log` answers the question the drift rule exists to ask. **Measured 2026-10-09 (testbed, ACF Pro):** on `/author/fixture-author/`, `{{image key:<field>}}` and `{{try_image A:key(<field>)}}` render EMPTY for an ACF image field in all three return formats (array, URL, ID) and for a raw attachment-ID user meta; the same fields on a term render for the array format (term gap for URL/ID: #143). `bws_base_ambient_analog()` returns null for `image` on the `user` kind, so the tag falls to the post route with no post id; filed as #144. **Fixed (#144):** the user kind claims `image` through `bws_user_custom_image_core()`; rows `text-test-matrix.md` T8.13–T8.28.

Open: image — no clean intrinsic analog (parity with the FW-34 term-image gap); the avatar (`get_avatar_url`) candidate adds external Gravatar HTTP + privacy surface and isn't "featured-image" semantics (a `use:key` ACF user-image field already covers key-mode). permalink — whether a user query loop alone is enough to ship on, or it still waits for a user source the wire can NAME (FW-48's `src:author` hop, `src:ref`→user, or FW-39's ID source). **Decided 2026-10-09: the code moves.** The parenthetical above and the `bws_base_user_analog_read()` PHPDoc stay as the intent, and the read they promise was a bug (#144, fixed): the user kind had no image arm, so the measurement in Progress was the defect rather than the claim being wrong. What is left here is only the avatar analog for `use:featured`, which `decision:image-avatar-analog` still gates.

Blocked by: `decision:image-avatar-analog`  •  Interacts with: FW-9, FW-48, FW-39 (closed), FW-101, FW-113 (closed; the `user` carve-out it tracked in `bws_base_ambient_analog()` dissolves when this widens the user arm)

#### FW-102 — Report the fallback re-application upstream to GB Query Enhancements and GB Pro

An extension re-applying a tag's `fallback` when its output looks empty re-applies one the owning tag already consumed, and tests `empty()` rather than `'' ===` so a bare `0` is replaced too — a defect not unique to this plugin. GB Pro's `loop_item` carries the identical exposure.

Detail home: `docs/design-history/query-extension-interop.md` §Owed by you

Progress: This plugin's own output boundary (1.19.0) strips the consumed options before they leave, so nothing here blocks or is blocked on the report going out. The user chose to send the report after the 1.19.0 release rather than before.

Blocked by: —  •  Interacts with: —

#### FW-110 — The base-tag preview re-derives what the render seam decides

The container previews already walk the render seam and delegate skip wording to its owner; the base-tag preview never got that treatment and still re-derives several rules the seam already answers.

Detail home: `.scratch/plans/architecture-review-2026-08.md` §FW-110

Progress: Two of six re-derivations closed in 1.19.0 (the duplicate `use`-default maps and the paired-equality default test now read `bws_use_stripped_default()`). The datetime preview duplication closed with FW-81 (`49fa462`, one `bws_preview_datetime_part()`). The `try_` preview's key-required rule now reads the walk's `bws_try_slot_needs_key()` (`3caaea2`). The join format-token grammar is one function, `bws_join_format_substitute()`, which render and preview both call.

Open: Only one item is worth doing on its own: the BASE preview's per-template key-required `elseif` chain in `bws_build_preview_label()`, which re-derives the descriptor's `no_key_uses`. Do it when a family next gains a read that needs no key. Judged not worth a change (re-checked 2026-11-23): I7's `[ alt, caption ]` literal at two sites in one file, and the preview-outranks-fallback guard (about ten one-line sites). NOT in scope: `bws_preview_source_segments()`'s inert-chain detection, a legitimate second reading bounded by design.

Blocked by: —  •  Interacts with: FW-109 (closed; merged into FW-120)

#### FW-111 — Each tag's panel is assembled by hand, and one registration door skips the options pass

No "assemble a tag's panel" module exists: the base registrations and the `try_` constructor each open-code the canonical control order, and the contiguity property lives only in `control-order-test.php`. Three slices of very different size: **Door** — one registration door applies `bws_prepare_registration_options()` instead of 13 call sites; **Constant** — the step-offer list `[ 'refs', 'terms', 'rows' ]` is stated once instead of at three call sites; **Assembler** — a module the registrations feed to produce the panel, the only slice that can change what the editor shows.

Detail home: `.scratch/plans/architecture-review-2026-08.md` §FW-111

Progress: Not started. Re-checked against the tree 2026-10-22; the detail home has the figures.

Open: Whether to take Door and Constant alone; the Assembler waits for a tag family that cannot fit the current pattern.

Blocked by: —  •  Interacts with: FW-112 (closed), FW-115

#### FW-114 — Fold-grammar PHP↔JS twin leaves `slotKeyRe` and `chainFanningSteps` uncompared

Two axes of the grammar twin (`slot-fold-twin-test.php`) still have no comparison. `slotKeyRe` is exported by the JS grammar (`grammar.slotKeyRe`, `slot-fold-grammar.js:909`) but neither twin driver emits it, so `BWS_FOLD_SLOT_KEY_RE` (`slot-fold.php:148`) and `SLOT_KEY_RE` agree by inspection only. `chainFanningSteps` (JS) and `bws_fold_chain_fanning_steps()` (PHP, `slot-fold.php:1108`) have no comparison axis at all, and the predicate chooses the limit control's two help forms and what the migrator stamps, so an editor-only divergence in the argless-step rule is invisible. The third gap this item opened with — `chainRoot` answering off a constant the twin did not compare — closed with FW-169.

Detail home: `.scratch/plans/architecture-review-2026-08.md` §FW-114

Progress: Re-checked 2026-11-24 against the tree (`slot-fold-twin-test.php` 452 passed). The `chainRoot` constant gap is closed: FW-169 (`7b2a7cf`, the `parent` step) added `STEP_SLUGS` to the JS grammar, `chainRoot` now reads it, and both twin drivers emit `stepSlugs` (PHP off `array_keys( BWS_FOLD_STEP_TYPES )`), which the grammar-surface diff compares. `BWS_FOLD_FANNING_SLUGS` is no longer redundant: it is `{refs, terms, rows}` while the step set also holds `parent`, so it answers which steps fan, not which are steps. `slotKeyRe` and `chainFanningSteps` are unchanged: still uncompared. (Earlier history: verified 2026-09-02 as latent; split 2026-09-02 from the serialization-order twin and the `show_if` DSL gap into FW-117/FW-118 — different harnesses, different fix shapes.)

Open: Fix shape — add `slotKeyRe` to both drivers' grammar blocks (PHP side strips the `/…/` delimiters from `BWS_FOLD_SLOT_KEY_RE` to match JS `.source`), and add a corpus-driven `chainFanningSteps` axis: run it per `chains` case on both sides and compare the index lists. The earlier "delete `BWS_FOLD_FANNING_SLUGS`" shape is withdrawn, since `parent` made the two sets differ by design.

Blocked by: —  •  Interacts with: FW-115 (both are "two languages agree by convention"), FW-117, FW-118 (split siblings)

#### FW-115 — bws-* control type strings are interface with no census

`bws-*` control types are declared in PHP and matched by string equality in JS, with nothing asserting every registered type has a control or every control's type is registered.

Detail home: `.scratch/plans/architecture-review-2026-08.md` §FW-115

Progress: The one in-code note naming the hazard sat on `bws-term-hop` and went with that control in FW-129 (2026-09-16); no comment states it now. The same shape has already fired one level down — the fold config's camelCase keys are written in PHP and read from a hardcoded list in `foldConfig()`, and the control's own comment records two consumers silently reverting to the non-collapsing branch while the feeding config was correct end to end.

Open: Fix shape is a tree census in the mould of `control-order-test.php` §9. Lowest confidence of the ten review candidates — it adds an instrument rather than deepening a module. The fold-config half has a cheaper shape than the control-type half and can land alone: the twin driver already exports a `grammar` surface whose PHP-only/JS-only field diff is asserted (`slot-fold-twin-test.php:88`), and the same treatment applied to `foldConfig` — PHP emitting `array_keys( $fold )`, JS emitting `Object.keys( foldConfig( cfg ) )`, set equality — closes it in ~20 lines touching no runtime code. Priced 2026-09-04 while grilling FW-121; deliberately NOT bundled into that rename, so the rename stays reviewable as a pure word swap.

Blocked by: —  •  Interacts with: FW-114, FW-111, FW-121 (closed; renamed two fold-config keys across this seam — the last such rename that could slip if the key-set axis lands first)

#### FW-123 — Report the context-identity dependency upstream to GB Query Enhancements

GBQE's term-query and user-query hooks list GB's filtered editor preview context in a `useEffect` dependency array, comparing it by identity while comparing `query` beside it by value. That makes their two query types refetch without end whenever any plugin filters `generateblocks.editor.preview.context` into a new object — ours did, from 1.6.0 until 1.19.x. Stringifying `context` the way they already stringify `query` would make them immune to every filter on that hook, ours included. The measured facts are in `docs/coresident/gb-query-enhancements.md`; the report itself is the one thing here nobody but the maintainer can send.

Detail home: `docs/coresident/gb-query-enhancements.md` §It adds query types through `generateblocks.editor.looper.query`

Progress: Not started. Our side is fixed and pinned (1.19.x, `editor-preview-context-test.js`), so nothing here blocks or is blocked on the report going out.

Blocked by: —  •  Interacts with: FW-102 (a separate defect, same recipient — the two reports can travel together but neither waits on the other)

#### FW-124 — user-kind field reads bypass `GenerateBlocks_Meta_Handler`

Post and term field reads route through `bws_meta_handler_read()`, and so inherit whatever GB's handler enforces and whatever `generateblocks_get_meta_pre_value` supplies. The user kind never fully joined them: four sites still call `get_user_meta()` (or `get_field( …, 'user_N' )`) directly. The seam's `user` case and the author image core route through the handler since 1.21.0. GB treats user meta as its most restricted class — a safe-key allowlist gated on `list_users`, plus own-record access — and none of that is in the path, nor is GB Pro's ACF filter at the two sites that make no `get_field()` attempt of their own.

Detail home: `.scratch/plans/user-kind-meta-handler.md`

Progress: Not started. Five sites enumerated and the reachable ones identified (the `{{text}}`/`{{content}}`/`{{title}}` user arm is live via `bws_base_user_analog_read()`); GB's own gating read in 2.4.1 and recorded in `docs/gb-constraints.md` §Dynamic data is suppressed by POST SOURCE.

Open: Whether the two list-shaped traversal sites want the handler at all — they read relationship/repeater shapes with `single_only=false` and already try ACF first, so the handler may be the wrong route for them even where it is right for the two scalar ones.

Blocked by: —  •  Interacts with: FW-127 (a user-kind fixture serves both). The rest of the GB security surface shipped in 1.19.2 (`docs/design-history/dynamic-data-trust-predicate.md`) and left this row untouched on purpose — but note it is the cheap half of the same thing: `GenerateBlocks_Meta_Handler` consults `user_can_author_dynamic_data()` at four sites, so routing user-kind reads through it consumes the predicate for free.

#### FW-127 — no untrusted-user fixture, so the per-user gates are measured by hand

The two per-user gates FW-125 shipped are only observable as a specific user under REST, and nothing in either test layer can drive both halves of that at once. The USER half is covered: `verify.php`'s P2 arms run as `fixture-author` and assert that user holds neither `unfiltered_html` nor `manage_options`, so the role's untrustedness is a checked property rather than a coincidence, and P2b drives a real REST save through the save gate's own entry point. What is missing is only `REST_REQUEST` — `verify.php` cannot define it without poisoning every later check in the same run, and both per-user gates read it. So the site-option gate and the field-discovery gate remain confirmed by throwaway probes recorded in their commit bodies: measurements, not regression tests.

Detail home: `docs/design-history/dynamic-data-trust-predicate.md` (D10, D16 — the decision to use the filter rather than a seeded role, and why the two leftovers are one row)

Progress: The user half landed with FW-125 (asserted capabilities on `fixture-author`, plus a `rest_do_request` arm through the save gate). What remains is a driver that can present a REST request to the two per-user gates — a second `verify.php` entry point invoked under `REST_REQUEST`, or a route of our own exercised through `rest_do_request`, since the constant cannot be defined partway through the existing run.

Open: Also the home for **telling an author why a preview blanked**. A gated read returns empty and says nothing; GB's own editor messaging is the honest place for it, so this may well close as "GB already says it" — but the two are gated on the same missing fixture, and a row per idea is over-tracking.

Blocked by: —  •  Interacts with: FW-124 (a user-kind fixture serves both; that row's reads are the other half of the same GB security surface)

#### FW-149 — `{{image}}` and `{{try_image}}` order the fallback and the configuration preview differently in the editor

When an image tag finds nothing in the editor, base `{{image}}` shows its editor tag configuration preview first and the stated fallback only where the preview is empty, while `{{try_image}}` shows the fallback first and the preview only where no fallback is stated. The two disagree for `as:alt` and `as:caption`, the only modes with a preview: a stated fallback shows the preview on the base tag and the fallback image's alt text or caption on the `try_` tag. `as:url` and `as:id` have no preview, so both families show the fallback there.

Detail home: this row

Progress: Read from the code 2026-10-09. Base order since #139 (`ba4f580`): `bws_base_image_callback()` in `base-tags.php`, preview if non-empty, else `bws_image_stated_fallback()`. `try_` order: the shell closure in `TagTemplateRegistry::generate_base_try_tags()`, fallback first for every family, then `bws_build_try_preview_label()`. The split is not image-only: base `{{text}}` in the editor returns its preview and never reaches the fallback, while `{{try_text}}` shows the fallback first, so every `try_` family is fallback-first against a preview-first base.

Open: Which order is right, and whether it is decided per family or once for both containers. Preview-first shows the author the configuration; fallback-first shows what a visitor will get. Measure the editor output for each `as` mode on both families before choosing.

Blocked by: —  •  Interacts with: FW-98 (closed; the text-shaped fallback emit now has one owner, `bws_base_stated_fallback()`, so this reorders that function and the `try_` fallback branch), FW-110 (base-tag preview derivation)

#### FW-150 — Retire the deprecated-tag migrator entries (`term_*`, N×M, pre-1.6.0)

Three families of old tags no longer register, but their converter entries were kept, so a stored string still converts whether or not the tag name resolves: the `term_*` tags (removed in 1.21.0 by FW-129; entries from `bws_register_modifier_root_migrations( 'term', 'term' )`), the N×M per-source tags, and the eight pre-1.6.0 tags (both removed in 1.14.0; entries from `bws_register_nxm_tag_migrations()` and `bws_register_early_deprecated_tag_migrations()`). Retiring the entries is what leaves stored wire with nowhere to go, so under the versioning rule proposed in FW-224 the release that retires them earns 2.0.0. The four old datetime tags are a separate family, still registered, tracked in FW-192.

Detail home: this row

Progress: Not started, and deliberately not scheduled: the entries are kept indefinitely, with no target release, and no family has been retired. They are listed in the Migration Tool's "Deprecated and retired entries" block on the settings page (each carries `lifecycle: retired`, which `MigrationRegistry::register()` also supplies when an entry states none), and `tools/test/control-order-test.php` §C3 pins that every modifier template still has a `term_*` entry. `docs/deprecated-tags-options.md` §The `term_` modifier family states the promise to authors for `term_*`. The N×M and pre-1.6.0 entries had no row until now. Read 2026-12-23, not measured: the N×M function's two `second_related_post_*` (15) and `post_term_related_post_*` (10) blocks feed the Tag Converter about 25 entries by its own PHPDoc, and its datetime rename maps are what the pre-1.6 datetime migration trigger in `docs/update-triggers.md` watches.

Open: Whether the three families retire together or one at a time, which FW-224's rule allows either way. Whether FW-192's conversion of a stored old datetime tag still reads the pre-1.6 datetime option entries held in the N×M function, which would mean those cannot retire before the four datetime entries do. Not checked.

Blocked by: —  •  Interacts with: FW-192 (the datetime family, still registered), FW-128 (a tags-in-use report would make the retirement gate checkable rather than hand-run per site), FW-38 (these entries carry `lifecycle: retired`), FW-129 (closed; the removal this row finishes), FW-174 (closed; narrowed the generator, and retiring these entries deletes it), FW-152 (retiring the entries leaves one consumer of the template list), FW-153 (the deprecation-window warning)

#### FW-152 — Rename the "modifier template" surface

`TagTemplateRegistry::register_modifier_template()`, `get_modifier_templates()`, the `$modifier_templates` store and the `supports_try` descriptor key are named for the modifier family, which no longer registers. The template list now feeds two consumers: the plugin's own `try_` tags, and the converter's migration entries for stored modifier-family tags. The names should say that.

Detail home: this row

Progress: Not started. The method's PHPDoc states that "modifier" in the name is historical, and the method is `@internal` since FW-129, so a rename moves no supported surface.

Open: The new name. It has to cover both consumers while the migration entries live, and only the `try_` one after FW-150 retires them. Whether `supports_try` is renamed with it or goes once `try_` is the only product. Design-history files cite the old names and are never corrected.

Blocked by: —  •  Interacts with: FW-150 (retiring the entries leaves one consumer, which may change the right name), FW-129 (closed; made the method internal), FW-93/FW-95 (the open vocabulary renames)

#### FW-154 — Run option migrations when a tag modal opens

The editor's mount path rewrites only some stored option shapes when an author opens a tag modal; the rest are rewritten only by the Tag Converter, which cannot reach content outside `post_content` such as block widgets. Every option migration whose keys GB does not capture should also run at mount.

Detail home: this row (decided in [`docs/design-history/datetime-tag-collapse.md`](design-history/datetime-tag-collapse.md) D15)

Progress: Not started. Read, not measured, 2026-10-12: the mount filters found are the slot fold and base-`src` migrations (`slot-fold-migrate.js`) plus the serialization-order normalizer; no mount-side handling was found for `option_renames`, the join-format escape or the datetime transforms. FW-81 carries its own datetime rewrite at mount and does not wait on this row.

Open: Measure what actually runs at mount before designing. `docs/plugin-integration.md` stated "Option migrations also run when a tag modal opens" until `0de5d10` removed it; whether that sentence or the code moves is undecided, and this row is where it gets settled. Keys GB captures into private state (`docs/gb-constraints.md` §Reserved Option Keys) stay converter-only.

Blocked by: —  •  Interacts with: FW-81 (closed; the first family to add a mount rewrite)

#### FW-168 — The slot emitter writes the label before a type token

A folded slot that carries a type token should serialize it first, ahead of `header(…)` (`A:title;header(Team);key(…)`). The emitter still writes the label first, so the decided order and the written one disagree for any slot that has both.

Detail home: `.scratch/plans/slot-type-token-leads.md`

Progress: Not started. No control writes a slot with both a type token and a label today: `{{join}}` slots carry types but no label, and v1 table columns carry a label but no type. The parser is order-free, so saved slots written label-first keep reading.

Open: Move `bws_fold_emit_slot()` in `slot-fold.php` and its JS twin together, with the `slot-fold-test.php` expectations and the page-snapshot baseline in the same commit. It must land before any control can produce a typed, labelled slot.

Blocked by: —  •  Interacts with: FW-167 (images in cells is the first table column likely to carry a type token), FW-120 (`{{join}}` slots carry type tokens today), FW-24 (slot type tokens)

#### FW-170 — Load translations for the editor scripts

The plugin's editor scripts mark their strings with `wp.i18n`'s `__()`, but no script is ever handed a translation file, so every one of those strings renders in English whatever the site language. Each enqueued script that carries translatable strings needs `wp_set_script_translations()`.

Detail home: this row

Progress: Not started. Read 2026-10-16: no `wp_set_script_translations()` or `load_plugin_textdomain()` call exists in the plugin; six files under `assets/js/` use `__()`, the media picker since `9a40433`. Not measured on a translated site.

Open: The text domain. Every string, PHP and JS, uses `'generateblocks'` (the plugin header's `Text Domain` too), so PHP strings translate only where GenerateBlocks' own language pack happens to hold an identical string, and a JS translation file keyed to our script paths would never come from GB's pack. Whether the plugin moves to its own domain (a sweep of every `__()` call plus a `.pot`) or deliberately stays on GB's is the decision this row waits on. Then which handles get the call, and where the `.json` files are generated and shipped.

Blocked by: decision:text domain  •  Interacts with: —

#### FW-188 — Serialize `src(current)` on slot 1 too

A slot 1 whose source is the current context is stored with no source (the control strips the restated default), while a slot 2 or later keeps an explicit `src(current)`, because an absent source there was the legacy flat-wire spelling of "carry the previous slot". Consider writing it on slot 1 as well, so every slot states its source.

Detail home: this row (decided 2026-11-05 to leave slot 1 stripped; no plan)

Progress: The asymmetry is the shipped behavior: `stripDefaultRoot()` in `slot-fold-control.js` strips at slot 1 only. The parser already accepts a hand-written `A:src(current)`, which the control strips back when the slot is touched.

Open: Whether uniformity is worth the churn. `bws_fold_from_flat` emits an empty chain for an absent slot-1 source, so the migrator would emit `src(current)` for every converted slot A, which moves `fold-migration-test`, the chain fixed-point assertions, the serialization-order tests and the harvest/replay baseline. A base tag's `src` default cannot be serialized at all (GB writes named defaults into the string, so the plugin strips them at registration, `gb-constraints.md` §Option Default Serialization), so folded wire would be the only place that spells the default out. A bare `{{try_title}}` stays slotless either way.

Blocked by: —  •  Interacts with: FW-184 (closed; the AI hints teach what an absent source means)

#### FW-189 — Deliver `fold` to the editor only

The options still carry one `fold` per multislot tag and per base-tag source chain, which GeneratePress AI receives whole. Nearly all of it is editor vocabulary (labels, placeholders, help). Consider delivering it through an editor-only inline script, so the AI list carries only what an AI client reads.

Detail home: this row (measured 2026-11-05; no plan)

Progress: Not started. Measured 2026-11-05 on the testbed: `fold` is 66 KB of the 102 KB of option data for our 21 tags (`tools/debug/registry-payload-bloat.php` reprints this). A one-off dump of the whole list, which that script does not produce, gave 50,007 bytes raw with `fold` removed, about 12,500 tokens at chars/4, against 115,824 bytes and about 29,000 tokens with one `fold` per tag. Gzipped the two are 6.0 KB and 9.8 KB, so the gain is AI tokens rather than editor transfer.

Open: Whether the AI needs the vocabulary. The per-tag read lists and step names would be gone, leaving `aiSyntax` hints, which are examples rather than full lists. GeneratePress AI validates nothing against it, but whether a model reads it and writes better tags because of it has not been measured. Whether a compact value list should stay on the option if it does. The cost: four JS readers (`slot-fold-control.js`, `slot-fold-migrate.js`, `src-chain-control.js`, `table-style-preview.js`), the assertions reading `fold` in `slot-options-build-test.php`, `control-order-test.php`, and `ai-syntax-hint-test.php`, and the mechanism stated in `bws_build_fold_slot_options()`'s PHPDoc and `docs/editor-controls.md`. `registration-helpers.php` reads `src`'s `flatAxes` at registration, so the config has to survive until after that pass.

Blocked by: —  •  Interacts with: FW-184 (closed; the hints that would be left), FW-186 (closed; the `foldFrom` pointer this would retire)

#### FW-192 — Unregister the four old datetime tags

`datetime_single`, `datetime_range`, `try_datetime_single` and `try_datetime_range` stay registered, hidden from the picker, so stored content keeps rendering while the Migration Tool moves it to `{{datetime}}` and `try_datetime` (the editor's mount rewrite only folds the old options into one `key`, and never renames the tag). Unregistering them ends that: a stored `{{datetime_single}}` then prints as literal braces, so it waits until no site still holds one.

Detail home: [`docs/design-history/datetime-tag-collapse.md`](design-history/datetime-tag-collapse.md) (the decision to keep them registered, and their options registered, is its D28); `bws_register_deprecated_tags()` PHPDoc for how they are declared

Progress: Not started. The four tags are declared `lifecycle: deprecated` and registered hidden since FW-81's merge ([PR #167](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/167), 1.26.0). The widget reach half of the gate is met: FW-73 shipped the block-widget rewrite in 1.24.0.

Versioning, as proposed in FW-224: unregistering the four tags is a MINOR, because the Migration Tool still converts a stored one. Deleting their migration entries afterward is the major.

Open: What tells a site owner the old names are gone from their content (the retiring-name report, FW-128). When the deprecation window opens and what the site owner sees during it. Whether the entries then move from `deprecated` to `retired` (FW-38's `lifecycle`) in the same change.

Blocked by: row:FW-128  •  Interacts with: FW-38 (`lifecycle`; the `hidden` registration argument), FW-73 (closed; the widget reach), FW-129 (closed; its 1.21.0 removal discharged the same gate by hand, per site), FW-224 (the proposed versioning rule: which release is a major)

#### FW-205 — The return format of a field on a user source

A datetime read on a user source learns the field's configured return format, the way it already does on a post, term, site, or repeater row, instead of parsing the stored value without it.

Detail home: `bws_read_resolved_source_return_format()` PHPDoc in `field-helpers.php`

Progress: The field-object lookup under the format reader answers for a user since #184; the format reader excludes the user case on purpose, because answering it changes how those datetime reads parse. Not started past that.

Blocked by: —  •  Interacts with: #184, FW-204 (closed; a repeater row's definitions)

#### FW-211 — CSS in a field that holds block editor content

ACF Extended Pro can edit a custom field with the block editor, so the field stores block markup whose blocks may carry inline `<style>`. `{{content use:key}}` and `{{text}}` drop every style block in a field value, so such a field prints its blocks unstyled. A post body's CSS moves to the footer instead, which prints it unfiltered, and a field value is less trusted than a post body.

Detail home: this row; the audit grilling (2026-12-04). The rule is at `bws_sanitize_rich_content()`'s PHPDoc in `content-helpers.php`

Progress: Not started. Not measured with ACF Extended Pro.

Open: Whether such a field's CSS reaches the page at all, and through what filter, given the footer prints it raw.

Blocked by: decision:whether CSS from a field value may reach the page  •  Interacts with: FW-212

#### FW-212 — Shortcodes inside `{{content}}` run in the source post's context

`{{content}}`, `{{content use:key}}`, and `{{text}}` print shortcodes literally, and the surrounding page runs them later (through `the_content`, or a GP Premium Block Element) in the HOST post's context, not the post the tag read. The code would run them inside the tag's own render, under the source post's context.

Detail home: this row; the audit grilling (2026-12-04), which chose the code as the side that moves

Progress: Measured on the testbed 2026-12-04: shortcodes print literally under `do_blocks()` alone and run in the host post's context under `the_content`. GB's `{{post_meta}}` behaves the same. `docs/post-content-processing-reference.md` already says `do_blocks()` resolves shortcodes; that drift is left as written until the code moves.

Open: Whether a field value's shortcodes run in the tag's render too, or only a post body's. Anyone who can write the field can already run any registered shortcode where the page runs them.

Blocked by: —  •  Interacts with: FW-211

#### FW-213 — Keyed field reads from a password-protected post

`{{content}}` hides a locked post's body, but `{{text}}`, `{{content use:key}}`, and every other keyed read still print that post's fields. WordPress passwords protect only the body, so gating a field read is a new rule, not a fix.

Detail home: this row; the audit grilling (2026-12-04). `docs/tag-reference.md` states the current consequence

Progress: Not started.

Open: Which reads a post password should gate (every keyed read, or only reads that render markup), and what a gated read prints.

Blocked by: decision:what a post password protects beyond the body  •  Interacts with: —

#### FW-227 — One source read for `{{table}}` cells and `{{join}}` slots

`{{table}}` reads each cell through its own reader, a second copy of the choice by source kind that the `{{text}}` read already makes. `{{join}}` slots under a tag source use the `{{text}}` read, and `{{table}}` cells could too.

Detail home: this row; the `bws_join_bound_sources()` PHPDoc states why `{{join}}` does not use the cell reader

Progress: Not started.

Open: Whether cell output changes. The `{{text}}` read sanitizes markup and applies GB's text options, the cell reader does neither, and `{{table}}` has shipped, so it needs a before-and-after render comparison.

Blocked by: code:`{{join}}` has released with its tag source  •  Interacts with: FW-120, FW-166 (`{{table}}` content filters), FW-167 (images in cells)

### Feature follow-ups & UX

#### FW-9 — Context-aware base tags — the deferred residue

The residue of the context-aware base-tag work after the five query-context kinds (date / search / PTA / 404 / latest-home) shipped: the deferred per-kind option surface and the datetime archive-context semantics.

Detail home: GH #19 (closed) + `.scratch/plans/context-aware-base-tags.md`

Progress: The five query-context kinds shipped 1.19.0 (term kind 1.14.0, author kind 1.15.0 — see FW-47 for its residue). The per-kind option-surface gate was dropped in the 2026-08-29 grilling and the kinds shipped on core's values.

Open: The deferred option surface (404 title/text override, search format — also FW-105's home, taxonomy-label prefix, date format, latest-home title source) and the datetime archive-context semantics (`use:archive_range` era).

Blocked by: decision:option surface scope  •  Interacts with: FW-33 (closed), FW-47, FW-105

#### FW-13 — Smart field selector v2 and beyond

Follow-on work to the shipped field-selector v1 (discovery-backed `bws-field-combo` control replacing GB's raw key/ref/linkKey/datetime-key text inputs).

Detail home: `.scratch/plans/field-selector.md` (v2, v-future, §Post-v1 follow-ups, §The KIND axis, §Offering protected or unregistered postmeta). The kind-axis build record is `docs/design-history/field-selector-kind-axis.md`, committed whole when its `.scratch/` spec died at merge ([PR #137](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/137))

Progress: v1 shipped 1.13.0 (ACF + sub-fields + options-page + term-meta + registered meta in one searchable list with two filters, offered-iff-resolvable). Pool narrowing since: a specific term or post (1.20.0, FW-39), the chain-derived Filter-1 preset (1.21.0, FW-74), and the KIND-axis pass (1.21.0). Build record and pins: the plan's §The KIND axis and `docs/design-history/field-selector-kind-axis.md`.

Open: v2 type-priority and the items gated with it (recommend-divider vs multi-select Filter 2, a dynamic label on a `refs` step's picker (that picker's type preference split out to FW-202), a custom combobox widget for reopen-highlight, the Filter-1 preset's remaining halves); v-future pick-a-post-to-scan; binding the pool to whatever kind the chain resolves to generally (a decision, needs a stand-down for a declaring root); whether PROTECTED or UNREGISTERED postmeta should be offerable, and to whom (from FW-100; FW-134 is a second population); the Location filter as structured data (startable now; folded in from the retired FW-14); and a `bws_field_key_option()` factory (v2's first step, needs v2's prop set; folded in from FW-14). Detail for each is in the plan.

Blocked by: —  •  Interacts with: FW-131 (a specific user would want the same narrowing a specific term and post got), FW-132 (a record-side read would want its own keys offered from somewhere too), FW-134 (its keys are protected postmeta, the open question above), FW-20 (its `use`/`key` strip and its `linkTo` fold re-touch the very option keys this picker edits — its own row draws the line, that item owns the wire change and this one the discovery), FW-157 (field discovery could feed a bindings picker), FW-202 (type groups, split from v2)

#### FW-15 — {{phone}} follow-ups

Display format, ext/type affix, per-country rules, a `use` enum, per-tag `cc:`, lenient passthrough, vanity/spelled display.

Detail home: `.scratch/plans/phone-tag-future.md`

Progress: Not started. The registered `phone` description, mirrored from the README tag overview's "Description" cell, says link text shows the number as entered. That holds today (measured 2026-11-04 on the testbed, matrix rows PH0 to PH4), so a display format must reword that sentence in both places; `tools/test/tag-description-test.php` holds the two equal.

Blocked by: —  •  Interacts with: FW-184 (closed; the phone description states the display rule)

#### FW-16 — {{call}} v2 ergonomics cluster

A cluster of non-breaking ergonomic additions to `{{call}}` — pretty `$meta['label']` in select/mirror, `post_id_arg` registration-repoint, a multi-arg `args:` single control, `arg:` enum-constraint, allowlist shape B/C, and a shortcode-replacement ambition.

Detail home: `docs/design-history/fn-passthrough-tag.md` §Deferred

Progress: Not started. All items are non-breaking, since v1 storage is already associative.

Blocked by: —  •  Interacts with: FW-24 (multi-arg CSV shares the same technique)

#### FW-17 — Src-dynamic use-entry labels (V10a)

Relabel a select's `options[]` by the tag's active source.

Detail home: `.scratch/plans/src-dynamic-use-labels.md` (imported from GH #33, closed as moved)

Progress: Not started.

Blocked by: —  •  Interacts with: FW-18

#### FW-18 — Per-value show_if gating for select options[]

Gate individual `options[]` entries visible/hidden by another option's value.

Detail home: `.scratch/plans/per-value-show-if.md` (imported from GH #27, closed as moved)

Progress: Not started.

Blocked by: —  •  Interacts with: FW-17

#### FW-19 — Base-tag distinguishing suffixes

A suffix such as "Text (cross-source)" to distinguish same-named base tags with different source reach.

Detail home: Under consideration

Progress: Not started.

Blocked by: —  •  Interacts with: —

#### FW-20 — Combined option controls

Includes serialization order; avoiding serializing stale or redundant options, e.g. stripping `use:key` when `key:some_field` is set and stripping `key` when `use` is not `key` (now FW-142); and folded options, e.g. `linkTo` cluster unification (the wire change, separate from FW-13's discovery work). `use:key,field` itself is decided against, both as a general serialization standard and as FW-81's folded form; FW-81's datetime collapse takes a list form instead, e.g. `use:key;now`.

Detail home: `.scratch/plans/combined-option-controls.md`

Progress: `srcTermIn` shipped in v1.6.0; it was superseded by FW-56's src-chain control, shipped in 1.17.0. The serialization-order portion (FW-52) and `{{image}}`'s folded `as:url,<size>` shipped in 1.16.0.

Open: The `linkTo` cluster. The redundant/stale `use` omission split out to FW-142 (2026-09-23), since closed.

Blocked by: —  •  Interacts with: FW-13, FW-81 (closed), FW-142 (closed)

#### FW-55 — Warn + escape UI for tag-string-unsafe chars in free-text options

The separator/format free-text options (`{{join}}`'s `valueSep`/`sep`/`format`, datetime `format`, any future glue/subvalue delimiter) let an author type a value that silently corrupts on editor reopen — a second `:` in a pair loses its tail, `{`/`}` fail the render matcher outright.

Detail home: `docs/gb-constraints.md` §Separator-safe vs unsafe characters (the constraint); `.scratch/plans/combined-option-controls.md` (controls rework home)

Progress: `bws-format-input` already escapes `\:`/`\|` for the datetime `format` case (v1.7.4+).

Open: A help-text note naming the safe set on each free-text option, and extending escape-on-save/unescape-on-display coverage to the join glue options. Authoring-UX gap, not a runtime bug — take with the controls/options rework, not standalone.

Blocked by: —  •  Interacts with: FW-20, FW-44, FW-15, FW-16

#### FW-58 — Title tag does not suppress GP's native content title

A DTE title tag inside a GP Page Hero / Page Header renders a duplicate, because GP self-suppresses only for its own literal `{{post_title}}` — a `strpos()` check against the raw stored element content that DTE's tag syntax never matches.

Detail home: `bws-generate-layout-conditions/docs/architecture.md` §Content title: complete writer survey

Progress: Two suppression levers identified: (a) hooking `generate_show_title` false at priority 20+ (no filter on the underlying decision itself, so this must land after Page Hero's own `wp`:100 write); (b) rewriting the substituted value in `generate_page_hero_post_title`. A Page Hero Block Element's own "Disable title" checkbox already performs both removals correctly, so `{{title}}` inside such a hero is clean today — this only concerns use outside one. GP's 404 (`content-404.php`) and search-results (`generate_do_search_results_title`) headings duplicate too, and `generate_show_title` reaches neither.

Open: Whether suppression should be opt-in per tag or unconditional (GLC's condition-side pairing, T15/T16, is a separate seam).

Blocked by: decision:opt-in vs unconditional suppression  •  Interacts with: FW-9 (query-context kinds shipped 1.19.0; the duplication pair arrived with them)

#### FW-86 — Whether a fanning chain deduplicates its resolved sources

Nothing on the fan path removes repeats, so two inputs sharing a target (e.g. two offices in the same region) yield that target twice — ordinary, not exotic, for shared terms like regions/brands/categories.

Detail home: `docs/design-history/deterministic-source-selection.md` §O12 (the structural argument)

Progress: Ruled out of scope for the limit work 2026-08-20 on a structural argument: dedupe across inputs destroys the provenance grouping the per-input terminal limit depends on, and the only safe form (dedupe within one input) cannot reach the motivating case.

Open: Needs a design, not a patch. Revisit when a per-input bound is shipped and someone reports the duplicate. Per-item link wrapping landed in 1.21.0 (FW-85), so a repeat now renders as two identical links where it used to render two identical strings; that is the same duplicate reading more plainly, not a second defect, and it does not change what the row waits on.

Blocked by: —  •  Interacts with: FW-85 (closed 1.21.0), ADR 0005, [I12]

#### FW-88 — Opt-in "search past empty fields" for collapsing tags

The dormant "show me the picture, whichever candidate has one" behaviour, removed from source selection by the 2026-08-21 reversal — preserved as an unused optional read-predicate parameter on `bws_read_bounded_sources()` plus a pinned pure predicate function, awaiting a possible tag-level opt-in.

Detail home: `docs/design-history/deterministic-source-selection.md` §S47

Progress: Term chains are the constituency this matters most for, since WP term order is a pass-through (alphabetical by default) rather than an author choice. To be absorbed by FW-27 (user, 2026-09-23): `if` filters before `limit`, so `if` testing the shown field for a value is exactly this search, stated per tag (the field is named: `key:image_field|if:key(image_field);hasValue`). Closes when FW-27 ships.

Open: Whether the option is useful at all (user, 2026-08-21); if so, the whole authoring surface (control, wire token, label/help, placement, an era-stamping migration for flat-era wire).

Blocked by: decision:whether the option is useful at all  •  Interacts with: FW-87 (closed), ADR 0007 (§Why the read-based axis was reversed), [I19]

#### FW-90 — The per-step limit HELP names the same noun its LABEL does

1.18.0 gave each step's limit control a label naming what that step produces, but its help text still says the generic "items" — a small seam, and closing it is not free (the control must not compose the string itself).

Detail home: `.scratch/plans/per-step-limit-help-noun-match.md` (new)

Progress: Not started.

Open: Right shape is a second authored pair per slug (`limitHelp`/`limitHelpFanning`) beside `limitLabel` in `bws_fold_wire_vocabulary()` — worth doing when something else already has that vocabulary open.

Blocked by: —  •  Interacts with: FW-88 (the same vocabulary), the deferred tag-description work

#### FW-91 — The two grey notes in the source group are visually indistinguishable

The field-configuration note (storage capability) and the group-end fanning advisory (this tag's read behaviour) render as byte-identical grey boxes, reading as one repeated element when they stack.

Detail home: `docs/editor-controls.md` §Group-end fanning advisory + §Field configuration note

Progress: Not started.

Open: A visual treatment that separates them (rule colour, icon, unboxed italic) plus a rewording pass so they complement rather than compete; a shared style constant is not the goal. Constraints: copy stays PHP-authored, the advisory must keep saying a chain *can* match several rather than that it did, and "return" is unavailable (taken by the Return As/Return Type controls).

Blocked by: —  •  Interacts with: FW-90 (the same copy pass), the deferred tag-description work

#### FW-92 — The try_ variants of the collapsing tags show no fanning advisory

1.18.0 suppressed the per-step limit control on every `takes_first_usable` tag, base and `try_` alike (inherited off the base template record), but the replacement advisory lives on the base registration only, so a `try_` slot loses the control and gets nothing in its place.

Detail home: `docs/editor-controls.md` §Group-end fanning advisory

Progress: The registration-vs-template asymmetry is the cause: a capability-gated surface reaches `try_` for free when it rides the template record, and silently skips it when it rides a registration. CHANGELOG 1.18.0 states the absence rather than hiding it.

Open: Placement — a `try_` tag has several slots each with its own chain, so the advisory is either per-slot (often repetitive) or once at the group end (mute about which slot fans).

Blocked by: —  •  Interacts with: FW-90 (the same copy pass), FW-91 (a slot-level advisory turns the two-grey-notes collision into a three-way one)

#### FW-99 — A dependency-version record a released build can read

A dependency-version record the Diagnostics section could read to tell a site owner their dependency versions differ from the ones last validated.

Detail home: `.scratch/plans/dependency-version-record.md` (new)

Progress: Not shipped — cut 2026-08-26, structurally: the only version record (`tools/fixtures/core-structures/env-versions.php`) lives under `.distignore`d `tools/`, so it cannot render for a released install. `env-versions.php` remains untouched as the fixture baseline `verify.php` reads. The Diagnostics section now has a home for this as a second subhead beside Tag Name Conflicts.

Open: Whether to carry a second version record outside `tools/` (a drift pair) or generate one at build time from `env-versions.php` (adds a build step to a plugin that deliberately has none).

Blocked by: decision:second record vs generate from env-versions.php  •  Interacts with: FW-96 (the other consumer of the same version record)

#### FW-105 — The raw search query is unreachable on a core-only site

Since 1.19.0 `{{title}}` on search results returns core's formatted heading rather than the bare query string, and no new tag route to the bare query shipped with that pass.

Detail home: `.scratch/plans/context-aware-base-tags.md` §Decisions #8 + §Option Surface

Progress: Filed so the gap is not rediscovered as a bug — the formatted heading is decided behaviour (following `wp_get_document_title()`), not an oversight. GB Pro's `{{archive_title}}` returns the bare query as a side effect where Pro is present, which is a workaround, not a reason to match it.

Open: Designated home is the deferred search-format option (FW-9's option surface) set to a bare `%s`-style placeholder; a `{{search_query}}` companion tag stays the fallback if that option surface stalls.

Blocked by: row:FW-9  •  Interacts with: FW-9 (its option surface)

#### FW-120 — `{{join}}` onto `{{table}}`'s source model

`{{join}}` has no tag-level source: every slot states its own, and a slot can carry the previous resolving SIBLING's chain (`src(same)`), the shape carried over from `try_`. `{{table}}` is built on the opposite model, where a bare column roots at the tag's own resolved source (`src(inherit)`). This item brings `{{join}}` onto that model whole and migrates shipped wire so the old parse can be deleted.

Detail home: `.scratch/plans/join-rebuild.md`

Progress: DESIGNED. First grilled 2026-09-04, re-grilled 2026-10-17 to 2026-10-19, and the last open decisions taken 2026-12-29: `{{join}}` adopts table's source model (`inherit` as the default root, copy-on-select replacing `src(same)`), with `current` still meaning the current entity and `try_` excluded. The tag level gets a source and a "Result Separator", and the existing separator is relabeled "Value Separator". Output is unchanged without a tag source. The per-slot typography half moved to FW-225 (2026-12-29).

Open: Nothing built. The migration is a bridge: a read-time parse (join's carry kept unfed) plus a converter entry over post content and block widgets that writes every carried value into the slot using it, without changing output; the parse is deleted at 2.0.0 behind an upgrade notice. The `aiSyntax` hint question moved to FW-226. Absorbed from FW-109 (2026-11-23): carry the slot seam's skip reason and limit default on the returned slot rather than through the out-params of `bws_fold_slot_chain_options()`.

Blocked by: —  •  Interacts with: FW-184 (closed; the `aiSyntax` hints, which cover `{{table}}` and wait on this for `{{join}}`), FW-53 (closed; `src(inherit)`, the text-key grammar and the analog dispatcher this promotes all ship there), FW-128 (the unreachable stores), FW-106 (closed; dropped its parse-once record 2026-11-23, so whether the resolved-source BINDING is carried and reused is this item's call), FW-71 (closed), FW-168 (`{{join}}` slots carry type tokens), FW-225 (typography, ships after this), FW-226 (the AI hint), FW-122 (copy-on-select retires `{{join}}`'s sibling carry), FW-109 (closed; merged here)

#### FW-128 — A multi-purpose content scanner: one walk, several reports

The scanner today walks `post_content` to answer ONE question — which strings a registered migration entry can rewrite — and its report is shaped entirely by that. The walk itself is general, and other questions want the same pass: **validity** (wire naming an entity, field key or relationship that no longer exists), **tags in use** (what this site actually authors, per tag and per option shape), **option VALUES against the transform that consumes them** (below), and plausibly more. This item is the generalization: a walk that classifies every BWS tag string once, with migration demoted to one report over it rather than the reason the walk exists.

Detail home: `.scratch/plans/content-scanner.md` (raised in the FW-39 grilling, 2026-09-07; moved off this row 2026-10-29)

Progress: Not started as an instrument. The retiring-name report is settled as the first build (2026-10-12). FW-156's block-picker survey already reports part of tags in use (per block type, the tag names Handled by GB and Not handled by GB, with counts), and the located walk (`bws_core_blocks_survey_walk()`, shipped with the block-widget converter) adds where each occurrence is plus a migratable flag. Consumers (validity, tags in use, retiring names, option values), the FW-129 hand gate and the M2 noise figures are in the detail home. The per-string verdict now exists (`TagConverter::classify_tag()`: convert, declined, skipped or unchanged, with the option labels that fired and the final string), detector-independent, so the scanner can read it without a second predicate (#119).

Open: Whether the scanner subsumes the migration scan or sits beside it; what the report surface is for a maintenance audience; which validity classes are decidable by inspection; and what happens to the Not handled by GB results (keep, move into tags in use, or cut; moved here from FW-73 2026-10-29, with the Not-handled-tags channel FW-73 dropped).

Blocked by: — (cleared 2026-09-14: FW-39 landed the validity class this waited on, and the option-value consumer above arrived with it)  •  Interacts with: FW-73 (closed; the reach half: it rewrites block widgets, this row reports what stays unreachable; an unregister gates on both; it built the located parsed-block walk, with each occurrence's category and migratable flag), FW-156 (closed; its block-picker survey is the part of tags in use already built), FW-192 (the old datetime tags are the first unregister to need the report), FW-129 (closed; its 1.21.0 removal discharged the gate by hand, per-site, which is the special case this row generalizes), FW-150 (retiring the `term_*` entries wants the same answer), FW-67 (closed 1.21.0), FW-13 (a field-key validity check would read the same discovery envelope), FW-155 (reports what the snippet converter declines)

#### FW-131 — Select a specific user (`user,<ID>`), plus the two questions parked beside it

The third entity kind: an author names one specific user, offered in the picker grouped by role. Designed in the FW-39 grilling and then deliberately left OUT of the shipped kind list rather than gated off, so no half-built kind ships.

Detail home: this item; [PR #134](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/134) (where the kind list was decided, and why this one was held back)

Progress: Not started, and the machinery it needs already shipped — a root declares its argument on the source contract, the picker's REST route is kind-generic, and `BWS_FOLD_PARSE_TIME_ROOT_KINDS` takes a third entry. What is missing is the kind itself: the role grouping, its own permission predicate (listing users is not listing posts), and a decision on whether `user` joins the field-discovery envelope, which today has no user kind for the narrowing to read.

Open: two residues FW-39 left that are NOT about the user kind, parked here for want of a better home — ref-step decoupling (a per-`src` ref option), and where the "specific-resource + site fallback" case belongs (a `try_` attempt via `try_allow_site_slot`, not a `try_term_` form). Split either out if it grows past a line.

Blocked by: —  •  Interacts with: FW-13 (a specific user would want the same narrowing, and the discovery envelope has no user kind), FW-9 (the per-kind option surface its residue tracks)

#### FW-132 — A loop item's RECORD-SIDE values (price, sale flag, add-to-cart URL) are unreachable

A recognized product loop item answers the `post` kind and everything downstream reads the POST. The item's own computed values — `price_html`, `regular_price`, `sale_price`, `on_sale`, `add_to_cart_url`, `average_rating` and the rest of the 26-key record — have no database column behind them and are reachable through none of our tags.

Detail home: `docs/coresident/gb-query-enhancements.md` §Its Product Query's loop item is a 26-key record naming a post (the measured record) + this row

Progress: Deliberately out of scope for FW-100 (1.20.0), which is why this row exists rather than an omission. The query extension's own product tags serve every one of these values today, so nothing is unreachable on the page — only unreachable through our vocabulary. It would be the first case of a ROW-STYLE read (read `$item[$key]`, the repeater-row arm's shape) layered over an item classified as a `post`, which is a real seam question and not a new option: the two kinds currently mean different read routes and this would be an item that wants both.

Open: Whether it should exist at all, given the other plugin's tags already serve it and `{{text}}` reading a vendor's computed key would be the vendor-vocabulary coupling FW-100 spent its whole design avoiding. If it does, whether the route is a new kind, a `row`-arm fallback on a `post`-classified item, or an opt-in option.

Blocked by: decision:should record-side reads exist at all  •  Interacts with: FW-100 (closed — the recognizer this would layer on), FW-13 (the picker would have to offer these keys from somewhere)

#### FW-143 — Flip `{{image}}`'s stripped `use` default to the `featured` analog

`{{image}}`'s `use` enum leads with `key`, so an empty `use` is a keyed read and the featured image / site logo / avatar analog is always serialized as `use:featured`. This item would lead with the analog instead, the way `{{content}}` already does. `{{text}}` stays key-mode: it is primarily a meta-field read, and its only other value is `title`.

Detail home: `includes/helpers/registration-helpers.php` `BWS_USE_STRIPPED_DEFAULTS` PHPDoc (the stated reason for key-mode) + `docs/tag-reference.md` §Source-analog resolution "Strip-default caveat"

Progress: Filed 2026-09-24 (user) out of the FW-142 grill. The stated reason image leads with `key`, that an empty wire beside a stale `key` could not be told from intended key-mode, goes away once FW-142's control drops a stale `key` when `use` leaves key-mode.

Open: The render change: bare `{{image src:site}}` goes from empty to the site logo, and every stored key-mode tag without a `key` changes meaning, so whether a flip needs a migration. Stored `use:featured` becomes redundant.

Blocked by: —  •  Interacts with: FW-142 (closed; its stale-`key` drop removed the stated reason), FW-80 (a flip would lead with the analog value FW-80 may rename to `default`), FW-141 (closed)

#### FW-148 — Collapsible slots: a card that folds to a one-line summary

Slot-style repeaters render every slot expanded, as the real modal does today. A collapsible card (the header toggles the body, a one-line summary of the values that are set shows while it is closed, several can stay open at once) would shorten a tall slot list. It could be a general affordance of the folded-slot control or specific to `{{table}}`'s Columns cards.

Detail home: the feasibility read is recorded in `docs/design-history/table-tag.md` §DECIDED 2026-10-15 (presentation); the collapsible card was prototyped in `.scratch/plans/table-tag/table-controls-prototype.html` (then `styling-group-3.html`) round 9 and cut from it in favor of expanded

Progress: Not started. Only a throwaway prototype toggle ever existed, and it is removed.

Open: Whether it generalizes (the folded-slot control behind `{{join}}` and `try_` slots gets it too) or stays table-only, and whether the closed-state summary can come from the same struct the editor preview text reads rather than a second summarizer.

Blocked by: —  •  Interacts with: FW-53 (closed; the `{{table}}` Columns cards are where it would land first), FW-158 (both add controls to the Columns cards)

#### FW-153 — Editor warning for tags in a deprecation window

A tag still registered with GenerateBlocks under its `deprecated` type (the shape the `term_*` tags had in 1.20.0) should show a warning in its editor tag configuration preview, so an author sees the tag is on its way out before it stops rendering. Tags already removed are out of scope: they do not render, so there is no preview to warn in.

Detail home: this row

Progress: Not started. In-editor deprecation warnings existed before 1.14.0, on the N×M wrapper callbacks; the `term_*` window in 1.20.0 had none, only the Deprecated picker group GB builds from that type string. `bws_build_deprecation_preview_label()` and `bws_deprecated_tag_notice()` in `deprecated-tags.php` survive from that era as candidate starting points, but they were built to REPLACE a wrapper callback's output, not to add to a live preview, so their fit is unproven. A hidden tag shows no marker in the preview or the modal; the modal reads the tag's `description`, and a stub's own callback can answer the preview ([`visibility: false`](gb-constraints.md#visibility-false-hides-a-tag-from-the-picker-only)).

Open: Whether the warning triggers on the GB `deprecated` type stamp or on FW-38's `lifecycle` field, and whether it covers every registered state (a hidden tag renders and answers in the editor, as would a `stub` if FW-38 builds that form, unlike a removed one).

Blocked by: —  •  Interacts with: FW-38 (`lifecycle` is a candidate trigger), FW-150 (retires the `term_*` entries the 1.20.0 window left)

#### FW-158 — `{{table}}` vertical alignment

A `verticalAlign` styling key for `{{table}}`, paired with `textAlign`: how cell content sits within a taller row (top, middle, bottom), at the table, header and column levels.

Detail home: `.scratch/plans/table-tag/fw-158-vertical-align.md`; no design yet

Progress: Not started. Raised by the user 2026-10-14, left out of v1 the same day. `textAlign` was named for the CSS property so `verticalAlign` can follow without a collision. The horizontal header-cell cascade it would copy or depart from is decided in that section.

Open: Whether a column's bare value reaches its header cell (the `textAlign` answer is yes, but color and font are no). What the theme default is: GeneratePress's table CSS has not been read for `vertical-align`. Whether it matters before cells can hold inline images or other tall content.

Blocked by: —  •  Interacts with: FW-148 (both add controls to the Columns cards), FW-167 (images in cells are the tall content that makes it matter)

#### FW-160 — `{{table}}` background colors

A `background` styling key for `{{table}}`: a fill color with opacity for the whole table, the header row and single columns. The contrast advisory (text color checked against what sits behind it) returns with it.

Detail home: `.scratch/plans/table-tag/fw-160-background.md`

Progress: Not started. Prototyped as "Fill" (styling prototype rounds 4 to 80, with a WCAG contrast advisory and a filled-header-beside-stripe advisory) and cut from v1 2026-10-15; the prototype's Fill code stays dormant. The name `background` was chosen 2026-10-14, with nothing reserved.

Open: Which of the prototype's Fill layouts to use (none was chosen). Whether a column background takes a header segment. Paint order against stripes (the prototype painted the header fill on the header row so stripes compose over it). Whether the contrast advisory also checks text against a stripe.

Blocked by: —  •  Interacts with: FW-162 (sticky cells need an opaque background), the shipped `border` key (FW-159, closed)

#### FW-161 — `{{table}}` cell padding

A styling key for the space inside `{{table}}` cells, the valued successor to the deferred `compact` preset.

Detail home: `.scratch/plans/table-tag/fw-161-cell-padding.md`; no design yet

Progress: Not started. `compact` was deferred in plan Settled #29 for missing prerequisites; the 2026-10-15 grill replaced presets with valued keys, so it returns as a key.

Open: The key name and value shape (one length, or the CSS shorthand), whether the header takes its own value through the `header` segment, and whether columns carry it.

Blocked by: —  •  Interacts with: the shipped `border` key (FW-159, closed; padding and borders set density together), FW-163 (`lineHeight` is the other density control), FW-167

#### FW-162 — `{{table}}` sticky header row and pinned first column

Keep the header row in view while a long table scrolls vertically, and the first column in view while a wide one scrolls horizontally.

Detail home: `.scratch/plans/table-tag/fw-162-sticky-header-pinned-column.md`

Progress: Not started. This is the "fixed columns" sense (DataTables FixedColumns, a spreadsheet freeze) that kept `fixedCols` off the layout key (plan Settled #47), so its name must not reuse `fixed`.

Open: Which element scrolls. The caption-gated region wrapper (plan Settled #21) scrolls horizontally, so a pinned column works inside it, but a sticky header sticks to the nearest scrolling ancestor, which may be the page. Sticky cells need an opaque background and their own borders.

Blocked by: —  •  Interacts with: the shipped `border` key (FW-159, closed; a sticky cell needs its border drawn on the cell), FW-160, FW-164 (a pinned first column is usually the row headers)

#### FW-163 — `{{table}}` additional typography controls

Typography keys beyond v1's six: wrapping (`whiteSpace`), font family (for example, a different family for the header), and `lineHeight`.

Detail home: `.scratch/plans/table-tag/fw-163-typography.md`

Progress: Not started. The user named wrapping and font family as the likely next additions (2026-10-15); `lineHeight` sits beside them in GB's Typography panel.

Open: Which comes first. Where font family values come from (the theme's or GB's font list, or free text) and how they are validated before reaching a stylesheet. Each joins the control order, which is the wire order.

Blocked by: —  •  Interacts with: FW-161, FW-171

#### FW-164 — `{{table}}` row headers

Let the first column render as `<th scope="row">` row headers, alongside the first row's column headers. The header cells would then also need `scope="col"`.

Detail home: `.scratch/plans/table-tag/fw-164-row-headers.md`

Progress: Not started. The plan deferred `scope="col"` and `scope="row"` as a pair until row headers exist (user, 2026-07-24). The semantics and screen reader behavior are not researched yet.

Open: The research itself (W3C WAI tables tutorial, two-header tables, how screen readers announce row headers), then the wire: a per-column flag or a tag-level setting.

Blocked by: decision:row-header semantics researched  •  Interacts with: FW-162, FW-165 (orientation changes which axis carries headers)

#### FW-165 — `{{table}}` orientation

Let a `{{table}}` take its source per column instead of per row, so each record becomes a column.

Detail home: `.scratch/plans/table-tag/fw-165-orientation.md`

Progress: Not started. The name `orientation` is reserved and kept out of any bundled key; its values and shape are undecided.

Open: The shape and values (the plan notes that `rows|columns` is ambiguous), and how it meets row headers.

Blocked by: —  •  Interacts with: FW-164

#### FW-166 — `{{table}}` content filters

Front-end controls that filter a rendered table's rows: a search box, and select, checkbox or radio filters on a column's values.

Detail home: `.scratch/plans/table-tag/fw-166-content-filters.md`

Progress: Not started. It would be the plugin's first front-end JavaScript for a tag.

Open: Progressive enhancement (the table must work with scripts off), announcing the result count to screen readers, which columns can be filtered and how an author says so, and the wire.

Blocked by: —  •  Interacts with: FW-27 (`if` filters rows on the server; this filters them in the browser)

#### FW-167 — `{{table}}` images in cells

A column that renders an image directly in its cells, with its own formatting controls (size, fit, alt text, link). The output differs completely from the `{{image}}` tag's.

Detail home: `.scratch/plans/table-tag/fw-167-images-in-cells.md`

Progress: Not started.

Open: How a column declares it (a slot type token, plan #60, leads the slot when present), which controls it needs, and the alt-text source.

Blocked by: —  •  Interacts with: FW-158 (tall content), FW-161, FW-168 (a typed column needs the type-first emitter)

#### FW-171 — Offer the site's font sizes in the `{{table}}` Font Size field

The Font Size field on the table's text styles accepts a typed `var()` but offers none, where Text Color lists the site's palette. Offering the site's font sizes would make a size picked rather than typed.

Detail home: this row

Progress: Not started; the option was weighed 2026-10-16 and deferred, with typed `var()` kept as the route. Read 2026-10-16 in Core Framework 2.0.2 (`wp/App/Gutenberg/Functions.php`): it patches only the color palette into theme.json, so the block editor's font sizes setting holds none of its sizes, which are plain CSS custom properties. The setting remains the one generic registry WordPress has, filled from theme.json or the theme's editor font sizes. Core Framework 1.5.2 was not read.

Open: Whether to read that setting alone (generic, and empty on a Core Framework site), or also scan the editor's loaded stylesheets for `:root` custom properties that look like font sizes (a name containing `text` or `font-size`, a length or `clamp()` value), which would find Core Framework's but is a heuristic that can match a non-size variable. Whichever is chosen must be measured in a real editor on a Core Framework site first. Whether `var(--wp--preset--font-size--<slug>)` resolves on the front end of a classic theme is also unmeasured. Not an integration with Core Framework, by decision.

Blocked by: —  •  Interacts with: FW-163 (the table's typography controls), FW-120 (`{{join}}` gains per-slot typography in its rebuild, so the same Font Size field)

#### FW-173 — Match GB Pro's setting-field layout on the settings screen more closely

The Tag Extensions settings screen takes GB Pro's design tokens and plain-element classes but keeps WordPress's field layout: a checkbox beside its label, and a label column left of the control. GB Pro's own settings screens stack a small-caps label, the input (with its unit inside) and the help text, and put an on/off setting's toggle at the right edge of a row with the help text under its label. Matching that would make the screen read as one of Pro's.

Detail home: this row

Progress: Not started; the gap was noted 2026-10-21 from screenshots of GB Pro's Global Max-Width field and Overlay panels toggle, after the restyle in PR #152 took the tokens and card frame but not the field layout. Not a change to any setting or stored value.

Open: Which of the three to adopt: toggle placement (right-aligned in the row), the stacked label / input / help layout for text and number fields, and the toggle switch in place of the checkbox. Whether a switch can be built from plain markup and the tokens alone, or would mean copying a Pro control, which the restyle ruled out. Which of the screen's controls are on/off settings (`try_` tags, email obfuscation, the phone strip option) and which are values (the phone country code, the table stripe color and opacity), since only the first group takes a toggle. A switch must stay a real checkbox underneath, so the label, keyboard and screen-reader behavior are unchanged.

Blocked by: —  •  Interacts with: FW-172 (screen-reader pass; a switch is a control that pass would have to cover)

#### FW-181 — Core blocks whose tags sit in more than one kind of slot

A core block kind describes the whole block, but some blocks take a tag in an attribute and in text, and the tag callback cannot tell which it is rendering for. The core-block kinds (FW-156) leave these unclassified: Image (the alt text and the address take a tag, as does the caption), Cover (its background), and Media & Text (its media). A kind that fits the caption breaks the alt text, and the reverse.

Detail home: `.scratch/plans/core-block-kinds-followups.md`

Progress: Measured 2026-11-02 for Image: the alt text escapes an inline link and a block break, the address (`src`) collapses a link to an empty string and mangles a break into the URL, and the caption behaves as inline text. Cover and Media & Text were measured only for a tag in their child blocks, not for their own background or media slots. Not started as a design.

Open: Whether the callback can learn which slot it renders for (GB passes the block and the tag, not the attribute), or whether the answer is Block Bindings (FW-157) for the attribute slots and a kind for the text slot. Which of Cover's and Media & Text's own slots take a tag at all.

Blocked by: —  •  Interacts with: FW-157 (Block Bindings is the other route to an attribute slot), FW-156 (closed; the kinds this extends)

#### FW-182 — `core/code` as plain text

`core/code` is classified `preformatted` for now, which reduces a `{{content}}` value to inline content with newlines. Code holds literal text, so the right treatment is plain text: strip every tag from the value and escape it, so markup in a value shows as typed instead of being parsed.

Detail home: `.scratch/plans/core-block-kinds-followups.md`

Progress: Not started. Measured 2026-11-02 with the kinds: a block break in a Code block comes out as `<p>` inside `<code>` unguarded, and as a newline under the preformatted kind; whether stripped text is also escaped was not measured.

Open: Whether plain text is a sixth kind or an option on `preformatted`, and whether it belongs in the filter's kinds for plugin-declared blocks (a code-like block of someone else's).

Blocked by: —  •  Interacts with: FW-181 (both change what a kind can express)

#### FW-183 — The block survey misses tags held in a block's comment attributes

The block-picker survey counts `{{…}}` strings in a block's markup. A block that keeps its text in the block comment's JSON instead (Read More's label, and probably a Navigation Link's) shows no tags in the scan and none in the Save prompt, though the tags render once the type is enabled.

Detail home: `.scratch/plans/core-block-kinds-followups.md`

Progress: Measured 2026-11-02 for Read More only (matrix note N2 in `tools/test/core-block-test-matrix.md`): the survey lists no cell for the block while the page holds four tags in it. Navigation Link is likely the same and unmeasured.

Open: Whether the survey should also read the comment attributes (all of them, or the string-valued ones), which changes what the scan counts for every block, and how the Migration Tool's located walk should treat such a tag.

Blocked by: —  •  Interacts with: FW-73 (closed; the located walk the survey shares), FW-128 (a tags-in-use report would count these too)

#### FW-187 — One tag order and one set of tag labels, across the README, the picker, and the registrations

The same twelve base tags are listed in three different orders (the README tag overview, the registration code, and the `tag-reference.md` Catalog), and their picker labels were never reviewed as a set. Choose one order and one label set, then make every surface follow it.

Detail home: this entry. No plan yet.

Progress: The README tag overview was reordered by hand on 2026-11-03, during the review of FW-184's descriptions, to title, content, permalink, text, join, table, datetime_single, datetime_range, image, email, phone, call. Nothing else moved: registration still runs text, content, title, permalink, image, datetime_single, datetime_range, join in `base-tags.php`, then table, email, phone and call from their own files, and the Catalog and the fixture matrices still group rows in the order text, content, title, permalink, image, datetime, email, phone, join, table, call. At that date the picker labels were unchanged ('Text Fields', 'Content', 'Title/Name', 'Permalink', 'Image', 'Date/Time', 'Date/Time Range', 'Join Fields', 'Table', 'Email', 'Phone', 'Call Custom Function'). Two descriptions quote a label's short name ("the Title/Name tag", "the Date/Time tag"), and `tag-description-test.php` section 5 fails if either short name changes without them.

Labels done: every picker label was rewritten on 2026-12-03 (the naming form is stated in [`tag-reference.md` §Base tag GB types](tag-reference.md#base-tag-gb-types)), and the README overview gained a "Picker name" column. The labels quoted under Progress are the replaced ones. Only the order is left.

Open: Which order is canonical. Within a group the picker keeps registration order ([`gb-constraints.md` §The tag picker list](gb-constraints.md#the-tag-picker-list)), so registration order is what an author sees.

Blocked by: —  •  Interacts with: FW-184 (closed; descriptions mirror the README cells and quote two labels)

#### FW-190 — The captioned `{{table}}` scroll region is unstyled in the editor

In the editor preview, a captioned `{{table}}`'s scroll-region wrapper is not given `overflow:auto`, so a table wider than its container gets no scroll region there. The front end prints that rule once at `wp_footer` (`BWS_TABLE_INLINE_CSS`, queued by `bws_queue_inline_css()`); a REST request prints no footer, so the preview never gets it.

Detail home: this entry; the editor stylesheet script (`assets/js/table-editor-style.js`) is the place it would land. No design yet.

Progress: Not started. Found while fixing GitHub [#162](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/162), which moved the scoped presentation rules into the editor and left this static rule where it was. Cosmetic and editor-only; the rule is one line and has no payload.

Open: Whether the editor script injects the same constant (and from where, so the rule is owned once) or the wrapper takes the rule another way. Not measured: how a wide captioned table looks in the editor today, or that the rule is absent there (read from the code, not the canvas).

Blocked by: —  •  Interacts with: #162 (the editor stylesheet script this would extend)

#### FW-198 — Attachment custom meta on the image tags

`{{image}}` and `try_image` cannot read a custom meta field stored on an attachment: their `use`/`key` group finds which image to read, and under a `media,<ID>` root (FW-197) it is hidden. Reaching attachment meta there needs a rethink of what `use` and `as` mean on the image tags.

Detail home: this row; the FW-197 grilling (2026-12-01) that split it out

Progress: Not started. `{{text src:media,<ID>|key:…}}` already reads attachment meta when written by hand, so the gap is the image tags only.

Blocked by: decision:what `use`/`as` mean on the image tags  •  Interacts with: FW-197 (closed), FW-80

#### FW-199 — A tag that reads its own generated excerpt: a distinct editor preview state

When `{{content use:excerpt}}` (or a `try_content` excerpt slot) sits inside the post whose excerpt it reads, and that post has no manual excerpt, the read can never print a meaningful value: the excerpt would be built from the tag's own output. The editor shows the tag's ordinary empty-read state, which reads as a broken or unreachable source when the source is valid. It needs its own state in the editor tag configuration preview, beside the [inert-chain warning](editor-tag-previews.md#inert-chain-warning-a-source-that-cannot-resolve) and not folded into it.

Detail home: this row; the #180 grilling (2026-12-01); the guard it builds on is `ContentProcessor::guard()` ([`post-content-processing-reference.md`](post-content-processing-reference.md#recursion-protection))

Progress: The crash is fixed and the nested read counts as empty (#180). Decided in that grilling: the trigger is the READ-TIME condition, an excerpt read that targets the post being rendered where that post has no manual excerpt, not a static scan of the stored tag. A static check would flag posts with a manual excerpt, which read fine, and would miss a `src:ref` hop back to the same post.

Open: The state's wording, and where the read-time fact reaches the preview builder, since the preview is built where resolution already ran (`bws_build_preview_label()`, owned by `docs/editor-tag-previews.md`).

Blocked by: —  •  Interacts with: the inert-chain warning in `docs/editor-tag-previews.md`

#### FW-200 — Links in control help text

A control's `help` can't carry a link: GB passes the option's `help` string straight to WP's `TextControl`, `SelectControl` or `CheckboxControl`, which print a string as plain text. The first use would be the datetime Format help linking the PHP date format reference.

Detail home: this row. The seam is `generateblocks.editor.tagSpecificControls`, which hands each option's element to our filters, and `rich()` in `assets/js/table-style-control.js` is the precedent (it already turns `*x*` in help into an element).

Progress: Not started. Read from GB 2.5.1's built `text` bundle that a help string is not interpreted, and from our own controls that `help` accepts an element. Not measured in the editor.

Open: The token syntax (`[text](url)` reads best, but `rich()` already owns `*x*`, so the two would fold into one parser). Where the parser lives (a shared `assets/js/` file with the table control switched to it). Links open in a new tab with `rel="noopener noreferrer"`, `http(s)` only, built as elements and never as HTML. Needs a test in the `editor-filter-chain-test.js` family and an `editor-controls.md` entry.

Blocked by: —  •  Interacts with: FW-55 (help-text notes on free-text options), FW-90

#### FW-202 — Field Type filter: selectable groups, and a post reference group

The field picker's Type filter shows a type group as a selectable parent row with breadcrumb children, in place of an unselectable heading. The "Reference/Relational" group (Relationship, Post Object, Taxonomy, User), preselected on the `refs` picker, is built with FW-203.

Detail home: `.scratch/plans/field-type-groups.md`; current behavior [`editor-controls.md`](editor-controls.md#field-picker-type-groups-and-shared-filters)

Progress: One group (Date & time) shipped 1.26.0 as a native `<optgroup>` with its own "All" row. Measured 2026-12-03 on Chrome 158, Windows: bold on an `<option>` paints in the dropdown and in a listbox. Not built.

Open: Bold is unchecked on macOS and Safari. The group's name ("Reference/Relational") and members were decided in the FW-203 grilling on 2026-12-18, because `refs` now reads Taxonomy and User fields too, so the plan's "Post reference" and its "no group for term or user fields" no longer hold.

Blocked by: —  •  Interacts with: FW-13 (split from its v2 type-priority work), FW-203 (closed; built the Reference/Relational group)

#### FW-208 — The entity picker sends one request per keystroke

The entity picker browses over REST as the author types, with no debounce and no cache, so typing a nine-letter word sends nine requests. Late responses are already ignored, so the cost is load only.

Detail home: this row

Progress: Not started. Found by reading the code on 2026-12-04.

Blocked by: —  •  Interacts with: FW-147 (the picker's other browse limits)

#### FW-214 — Consolidate the tag modal's warning and error looks

The tag modal draws warnings and errors several different ways, in two reds and two kinds of box, with no rule for which one a message gets.

Detail home: this row

Progress: Counted 2026-12-07: seven looks (11px red text, 12px red text with a warning sign, 12px red text in the table styling controls, gray advisory text, the amber truncated-list panel, the boxed table repair notice, and WordPress's own warning notice), found by searching for colors and notice helpers. The bracket notice on free-text slot fields, built after the count, copies the red form of the repair box, without its heading or button. Checked 2026-12-21: the three red-text slot warnings (`warnNode()`) carry no live-region role (read from the code; no screen reader was run), the draft box and the table help text use `role="status"`, and the `refs` kind warning (FW-203) uses `role="alert"`, the only alert in the editor scripts. Both warnings that carry a fix button, the table repair notice and the kind warning, look different.

Open: Which looks stay, which severity each one carries, and whether every one of them is announced to screen readers.

Blocked by: —  •  Interacts with: FW-66, FW-91, FW-153, FW-172, FW-223

#### FW-223 — The tag configuration preview cannot say what depends on a field's type

The server-built preview text is made from the tag's wire alone, with no entity to ask a field's type of, so it cannot flag a stated kind that disagrees with its field (a Taxonomy field read with no qualifier, a Relationship field read as `(terms)`). The step's control warns instead, where the discovery envelope is in reach, and the preview stays silent.

Detail home: [`editor-controls.md`](editor-controls.md#the-refs-steps-kind-qualifier-is-written-by-the-picker) (what the control warns and measures); [`design-history/fw203-refs-term-user-kinds.md`](design-history/fw203-refs-term-user-kinds.md) §Implementation Decisions: Editor (build record)

Progress: Measured 2026-12-21: the envelope carries every field's type, at the top level and inside a row once a `rows` step names the repeater. The control warning shipped with FW-203. The preview's inert-chain detection (`bws_preview_source_segments()`) is a second reading bounded by design, and FW-110 excludes it by name, so this is not part of that item.

Open: Whether the preview gains a client-side layer that reads the envelope, or the warning stays on the control only. Any other preview text that would depend on a field's type would use the same layer.

Blocked by: —  •  Interacts with: FW-203 (closed; the control warning), FW-110, FW-214

#### FW-225 — Per-slot typography on `{{join}}`

Font weight, font style, text transform, and font size on a `{{join}}` slot, borrowed from `{{table}}` and printed as an inline-styled span around a non-empty value.

Detail home: `.scratch/plans/join-typography.md`

Progress: DESIGNED (split from FW-120 2026-12-29). Measured 2026-10-29: the span survives in body text and prints as literal text in an HTML attribute.

Blocked by: —  •  Interacts with: FW-120 (ships first; its rewrite must keep these settings), FW-171 (the same Font Size field), FW-163 (the table's typography controls)

#### FW-226 — A GeneratePress AI syntax hint for `{{join}}`

`{{table}}` has `aiSyntax` hints and `{{join}}` has none. With `key` reads untaught, a join hint could only teach stitching titles and fixed text, so whether one is worth teaching is open.

Detail home: `.scratch/plans/join-rebuild.md` §Revisit when this builds

Progress: Not started. Decided 2026-12-29 to leave it out of the FW-120 build.

Open: Whether to hint at all; the other route is reopening FW-184's decision not to teach `key` reads for slots.

Blocked by: row:FW-120  •  Interacts with: FW-120 (gives `{{join}}` a tag-level `src` to hint), FW-184 (closed; the hints and their harness)

### Testing & infrastructure

#### FW-96 — Dependency replay over the harvest corpus

The third replay axis: our build and the wire both held fixed, one DEPENDENCY's version varied between the two renders (`tools/harvest-replay/README.md` §The replays).

Detail home: `tools/harvest-replay/README.md` §The replays

Progress: Both halves shipped 2026-08 — the env half (built 2026-08-24) records which dependency version was installed on each arm and asserts the two sides disagree before any diff is read; this repo's half (landed 2026-08-28), `diff-replays.php --dependency-replay`, requires identical build identity on both sides and moves the varying axis to that record. Exercised live only for GenerateBlocks so far (2.4.1 vs 2.4.0, 9962 renders per arm, CHANGED 0).

Open: GB Pro, GB Query Enhancements and ACF Pro are supported by construction but never run; the licensed add-a-version path is unexercised. Inherits the harvest-side stratification caveat — a clean diff says nothing about a context-kind stratum the sample never drew.

Blocked by: —  •  Interacts with: FW-78 (closed; the other half of the same change), FW-99 (the other consumer of a version record)

#### FW-97 — Fixture-page reorganization

The fixture pages are cut by source-state (`matrix-post-meta`, `matrix-terms-*`, `matrix-content`, `matrix-gate`, `matrix-fixture-roots`) and tag families have accreted into them since, so which page a row group lands on is now part convention, part history.

Detail home: `.scratch/plans/fixture-page-reorganization.md` (new)

Progress: Reviewed 2026-08-28 — narrower than a failed cut: most `*-test-matrix.md` files already name their pages inline, so the "which page" lookup is largely already answered. `/matrix-post-meta/` has become the catch-all (more matrices name it than any other page, and its baseline is by far the largest) — a size complaint, not a findability one. A move re-captures only the pages it touches, not every baseline, since snapshots are per-page files.

Open: Split the catch-all, or accept it — re-measure before acting. Any reorganization must land in the SAME commit as the page-snapshot re-capture, or the pages fail for a reason no diff explains.

Blocked by: —  •  Interacts with: FW-96, FW-103 (closed), FW-219 (emptying the ratchet adds fixture blocks)

#### FW-117 — Serialization-order twin proves a corpus, not the `KEY_MAP` itself

`serialization-order-test.php` diffs PHP against Node output over a hand-picked 12-case corpus; nothing structurally diffs PHP's `bws_serialization_order_key_map()` against JS's `KEY_MAP` (`serialization-order-normalizer.js:48`) directly, so a key added to one and not the other only fails if the corpus happens to exercise it.

Detail home: `.scratch/plans/architecture-review-2026-08.md` §FW-114 (split out 2026-09-02 — was bundled with the fold-grammar twin under one item; different harness, different fix shape)

Progress: Verified 2026-09-02 — confirmed no structural comparison exists anywhere in the repo (`KEY_MAP` only declared in the JS file, never read back from PHP's side for a set diff).

Open: Fix shape — assert key-set equality between the two maps directly, in addition to (not instead of) the existing corpus cases; the corpus still proves ORDER, which a key-set diff alone can't.

Blocked by: —  •  Interacts with: FW-114 (same "twin proof" family, split for independent landing)

#### FW-118 — `show_if` condition strings are a one-sided DSL with no validator

PHP option definitions author `show_if`/`show_if_any` condition strings that only a JS-only grammar (`editor-conditional-options.js`) interprets — no enum, no schema, nothing that fails if PHP writes a string the JS grammar can't parse. One incident already shipped this way (`registration-helpers.php:194-197`: a legacy `show_if src:'ref'` literal-equality check silently missed chain-wire `src` values, so a flat control kept rendering duplicated beside its chain replacement) — worked around by deleting the option (`bws_drop_chain_flat_options()`), not by making the DSL self-checking. Not filed as a GitHub issue: the one known incident is already resolved and not currently reproducible by a plugin user; what's missing is test/validator coverage, not an outstanding user-facing defect, so it tracks here per the bug-vs-coverage-gap split.

Detail home: `.scratch/plans/architecture-review-2026-08.md` §FW-114 (split out 2026-09-02, same reasoning as FW-117)

Progress: Verified 2026-09-02 — no enum, schema, or validator exists for the `show_if` grammar anywhere in PHP or JS today.

Open: Fix shape — likely a PHP-side enum/whitelist of recognized condition forms, plus a lint/test asserting every registered `show_if` string parses under the JS grammar (mirrors the FW-114/FW-117 twin-proof pattern, applied to a DSL instead of a constant list).

Blocked by: —  •  Interacts with: FW-114 (same underlying incident, `registration-helpers.php`)

#### FW-137 — No run shows the page snapshots catch a double-encoded `{{email}}`

With obfuscation on, `antispambot()` output is already entity-encoded and must not be escaped again (VE4). The page-snapshot run should fail on a double-encode, but nobody has made it fail that way.

Detail home: `.scratch/plans/email-test-home.md`

Progress: Surfaced 2026-09-22 (FW-136 ticket 02) as `{{email}}` having no test home of its own. That half is done: its rows are in `tools/test/email-test-matrix.md`, and the trigger map's "Email value change" entry routes to them. The fixture seeds obfuscation OFF (`docs/testbed.md` owns why), and all 23 snapshot pages passed with the toggle in either position, measured 2026-09-22.

Open: Provoke a deliberate double-encode against `tools/test/page-snapshots.php` and confirm the run fails. The claim rests on the normalizer's shape, not on a run. It needs obfuscation ON, so whoever runs it turns it back off.

Blocked by: —  •  Interacts with: FW-136 (closed; surfaced it)

#### FW-147 — The entity picker's browse cap, caution, loading state and title-only search have no matrix rows

The specific-post / specific-term picker caps each group's browse list (20 in the All view, 100 once a group is chosen), says so in a caution above the combobox, reads "Loading…" until the first rows land, labels its filter Post Type / Taxonomy, and searches post titles only. The pure harnesses pin each piece; no `*-test-matrix.md` row or visible fixture page shows any of it, and the cap needs a fixture group holding more than 20 entries that the seed may not have.

Detail home: CHANGELOG 1.21.0 (the Changed and Fixed entries for the picker); commits `982e7d0` and `fd130b9`

Progress: Gap noted 2026-10-02 in a code review of those two commits. The behaviors are pinned by `entity-lookup-test.php` and `entity-picker-control-test.js`; nothing is pinned at the rendered-page level.

Open: Whether the fixture needs an oversized group, then the rows in `field-selector-test-matrix.md`, generated as visible GB blocks with the reseed and snapshot re-capture the matrix rules require. Separately, whether the caution should state the cap itself ("showing the first 20"), which means the REST response carrying the limit it applied.

Blocked by: —  •  Interacts with: FW-97 (fixture reorganization; a new fixture page shares its re-capture rule), FW-145 (closed; fixture rows reading a taxonomy the testbed no longer had), FW-172 (the screen-reader pass covers its announcement surfaces)

#### FW-172 — Screen-reader pass over the plugin's editor controls

No editor control this plugin registers has been tested with a screen reader. The accessible names, descriptions and announcements are written to be correct, and some are pinned by harness, but none has been heard.

Detail home: this row

Progress: Not started. Raised 2026-10-20 at the `{{table}}` ship (FW-53), whose controls carry the most announcement work so far: the combobox hint row and its `aria-describedby` twin, the Stripes and Custom Column Text Styles checkbox pickers, the Live Formatting Preview, and the field-label advisory's click-to-apply link. The rendered `{{table}}` output (caption, labelled scroll region) is a front-end concern and is not in this row. The `{{datetime}}` read control (FW-81) adds three surfaces: the field picker's grouped Type select (native `<optgroup>`, whose group headings are not selectable), the Start and End read headings, and the notice naming a field the control will remove.

Open: Which screen readers and browsers (NVDA with Chrome and Firefox on Windows is reachable here; VoiceOver needs a Mac). Whether to start with the `{{table}}` controls or sweep every `bws-*` control type in `editor-controls.md`'s registered-controls table. Where the results are recorded so a later change can be checked against them.

Blocked by: —  •  Interacts with: FW-53 (closed; the controls that prompted it), FW-147 (the entity picker's caution and loading state are announcement surfaces too), FW-173 (a toggle switch would be a control this pass covers)

#### FW-180 — The migration diff pairs a still-stored old string with its mapped new string's render

`diff-replays.php --map` pairs an A-side tag string with the render of its mapped new string on the C side whenever that new string appears anywhere in the C census, even when the old string is still stored where the converter cannot reach (options and postmeta). The pair then compares the old string's render against a different occurrence's render, and reports a CHANGED row that is not a render change.

Detail home: this row

Progress: Measured 2026-11-02 on the Site H clone at the head of #159: 105 CHANGED rows, all one string with 3 postmeta occurrences. The old string rendered byte-identically before and after on all 105 URLs; the new string, also present from other migrated occurrences, rendered a value. The gate exits 1 on a run with no render movement, so the instrument cannot pass this clone as it stands. The pairing is `$translate` in `diff-replays.php`, which takes the mapped new string whenever its render exists on the C side; its comment above names the unmapped-fallback direction of this hazard and says it does not reach the verdict, which this run's CHANGED rows contradict for the new-string-present direction. The README already says a migration replay moves two axes, but not this third way a row can move.

Open: Whether a pair whose old string is still present on the C side should compare old against old and leave the mapped pairing to strings that actually moved. Whether that is one more rule in `replay-verdict.php` with a harness case, or a separate bucket so it stays visible. The fix gets a mutation check in `replay-verdict-test.php`, since a pairing rule that fails open reads as a clean diff.

Blocked by: —  •  Interacts with: FW-96 (the other replay variant that reads the same differ)

#### FW-206 — Fixture references resolved from the value, not from per-field name lists

`tools/fixtures/core-structures/seed.php` turns a manifest slug into an id only for field names in hardcoded lists (the post-fields loop: `'related_staff'`, `'related_staff_obj'`, `'lead_staff_obj'`, `'reports_to'`, `'gate_staff'`, `'via_draft'`; and the term pass: `$term_post_ref_fields`). A new reference field seeds its literal slug unless its name is added to a list. The proposal is value tokens such as `{post:<key>}`, `{term:<key>}` and `{user:<key>}`, resolved by the existing `$resolve_tokens` helper, so the manifest says what a value refers to and the seeder needs no list.

Detail home: this row

Progress: Not started. The term pass has grown a branch per field (`dept_partners`, `author_home_dept`, `org_home_dept` and the `credits` rows) beside a `term:<key>` token that resolves only in plain meta, so each new term-valued field still costs a branch.

Blocked by: —  •  Interacts with: FW-97 (fixture reorganization; the same fixture files)

#### FW-210 — `replay-vacuity-test.php` may be flaky

The harness failed once under `tools/test/run-all.sh`, then passed alone and in later full runs. The cause is unknown, and the failing output was not kept.

Detail home: this row

Progress: Seen once, on 2026-12-04.

Blocked by: —  •  Interacts with: —

#### FW-217 — Render datetime rows on the testbed under a real non-English locale

The testbed has no language packs, so no run renders a date tag the way a non-English site does. Seeding French and Polish core packs, and rendering datetime rows under a real `switch_to_locale()` with the site language left English, would cover the locale path end to end, repeater rows in a query loop included.

Detail home: this row

Progress: 2026-12-08: the #194 fix was measured through stand-in `$wp_locale` objects in `datetime-format-test.php` and through ACF output read with the WordPress 6.8.3 core packs loaded by hand in a throwaway container; the testbed runs WordPress 7.1.5.

Open: Whether a non-English render runs as a per-render locale switch or on its own fixture page, so English page snapshots do not move.

Blocked by: —  •  Interacts with: #194, #196

#### FW-218 — Trigger symbols by family, so a new sibling function fires its trigger

`tools/triggers/map.json` lists each trigger's symbols by exact name, so a function added beside a listed one, in the same family, fires nothing until someone adds it by hand. Letting an entry name a family (`bws_read_resolved_source*`, `bws_acf_source_*`) would make the edit hook and the pre-commit hook name the trigger for a new member too.

Detail home: this row

Progress: 2026-12-08: `bws_read_resolved_source_stored_date()` and `bws_acf_source_object_id()` landed with #194 outside the L2 read-seam entry's list; the code review caught it and both were added by hand in the same change.

Open: How `tools/triggers/match.js` and the edit hook match symbols today, and whether a family form fits both.

Blocked by: —  •  Interacts with: —

#### FW-219 — Empty the matrix coverage ratchet

`tools/test/matrix-coverage-test.php` tolerates the matrix rows with no visible block, and the fixture blocks with no row, that existed when it landed. Each leaves the list when its row gets a block or a `no visible block: <where>` phrase, or its block gets a row.

Detail home: the ratchet arrays at the bottom of `tools/test/matrix-coverage-test.php`

Progress: 2026-12-08: 150 rows and 52 blocks.

Blocked by: —  •  Interacts with: FW-97 (new blocks need a page, and `/matrix-post-meta/` is already the largest)

#### FW-221 — Page-level before and after, and a reusable query-loop probe

`tools/debug/ab-render.sh` compares tag strings on two builds, but a query-loop row needs the whole page rendered on the previous build, which is done by hand (stash the includes, recycle lsphp, fetch the page, restore). A generic probe that renders a Query loop for a given query type, `meta_key` and `meta_key_id` and prints each item's `loopItem`, the enclosing-loop entry, and what `bws_loop_row_fields()` answers would also stop each loop question rebuilding one.

Detail home: this row

Progress: Not started. The FW-207 measurement's probe was a gitignored throwaway.

Blocked by: —  •  Interacts with: FW-216 (closed; running the matrices)

#### FW-222 — A `--touched` mode for the trigger-map lookup

`node tools/triggers/match.js <file>...` prints every map entry a file can reach, including "candidate" entries where no listed symbol is touched. Over four shipped files it printed about 30 entries, so a session spent roughly 10 KB of context to read the five that fired. A mode that prints only the entries whose symbols or `any edit` paths fired, and says how many candidates it hid, would cut that.

Detail home: this row

Progress: Not started. The candidate entries are there on purpose, because a symbol list cannot see every edit that fires a trigger (`CLAUDE.md` §Update triggers), so the filter has to say what it hides.

Open: whether the hidden candidates show as a count, a flag that expands them, or nothing; and whether the edit-time hook and the commit-time printer share the filter.

Blocked by: —  •  Interacts with: —

### Docs & vocabulary

Repairs to the documentation corpus itself: prose that has outgrown its reader, pointers that no longer resolve, and vocabulary the docs use inconsistently. Split out of §Testing & infrastructure 2026-08-28 — those items had nothing in common with a fixture site beyond "not a feature and not a bug".

#### FW-75 — tag-reference.md navigability — trim rationale, index Part I, point trigger rows at sections

Trim rationale, index Part I, and point trigger rows at sections rather than at the whole ~1,300-line file, so an agent following a "see tag-reference.md" pointer reads a section instead of the whole doc.

Detail home: `.scratch/plans/tag-reference-navigability.md`

Progress: Decided 2026-08-17 not to split the file — `CLAUDE.md` §Long-lived plan files already rules length isn't the mechanism, discoverability is, and prescribes an index. Since that reading, the file has already shrunk (173.5KB→158.7KB, 1284 lines) as a side effect of unrelated `CLAUDE.md` de-bloat work. Three sections are confirmed on the wrong side of the Part I / Part II line and move regardless (§Shared option groups, §Try_ tags, §Folded slot wire).

Open: Order is trim rationale first, then index, then the three boundary moves, then roughly 40 trigger rows. Re-measure current size before scoping.

Blocked by: —  •  Interacts with: FW-53 (closed) + `docs/editor-controls.md` (created 2026-08-19, still owes §Option layout & visibility once the `use`+`key` combine ships)

#### FW-76 — Repoint the dangling in-code SPEC §V<n> citations (both spellings)

Roughly 81 in-code citations of the retired root `SPEC.md` artifact (`SPEC §V<n>` and `SPEC.md §V<n>`), across 12 source files and 3 harnesses, each needing to repoint to wherever that invariant actually lives now (a CONTEXT.md I-number, a PHPDoc, or a tag-reference.md section).

Detail home: this item + `CLAUDE.md` §Spec lifecycle

Progress: Counted 2026-08-17 (largest concentrations: `traversal-pipeline.php` 26, `base-shared.php` 15, `base-tags.php` 10, `field-helpers.php` 9, `class-tag-template-registry.php` 6, `datetime-tags.php` 5). The citations already dangled before `SPEC.md` was deleted — it was truncated to a stub after 1.14.0.

Open: Opportunistic, not a sweep — none is load-bearing, and each is cheapest to fix while already reading the function it sits in.

Blocked by: —  •  Interacts with: FW-75 (both are "a pointer that no longer resolves"; same habit, different artifact)

#### FW-82 — Whether README carries a "Recently added" section

A recurring release-time debate, filed to stop it being re-argued from scratch each version. README's scope axis is CAPABILITIES ("can it do X?"), never authoring mechanics ("how do I write X?") — a "Recently added" section would be a discovery aid for a returning reader, not a home for new features (which the existing capability structure already houses).

Detail home: this item + memory `feedback_user_facing_prose_style.md` (the scope axis it records)

Progress: Deferred again 2026-08-19 (user: not today). The do-nothing option is coherent and ships today — release-fresh copy already lives in CHANGELOG Highlights.

Open: If built, needs a retention rule (how many versions before an entry drops, what happens to one that never graduates into the capability prose) or it becomes a second changelog drifting from the first.

Blocked by: decision:recently-added vs nothing  •  Interacts with: FW-75 (the other "an artifact's readers have changed" item)

#### FW-93 — Whether "wire" becomes "tag string"

The largest remaining term of art after the 2026-08-22 vocabulary pass — 557 live sites (355 code, 202 docs).

Detail home: `.scratch/plans/vocabulary-pass.md` §OPEN 1 + §OPEN 2

Progress: "Tag string" is not a coinage — it is GB's own noun for the same artifact (`parse_tag_string()`), with 98 uses already. Against: "wire" reads well in compounds, and ADR 0004 names it in a record that is never corrected. How many of the 557 sites are compounds needing a rephrase rather than a swap is unmeasured. The arrival-route pair (§F9c, one kind reached two ways) rides whichever noun is chosen.

Blocked by: decision:which noun  •  Interacts with: FW-95, FW-152 (the modifier-template rename)

#### FW-95 — The remaining term-of-art inventory

An unstarted inventory pass over `arm`, `seam`, and `absorber` (unassessed, undefined anywhere) against `fanning`/`fan` and `fold`/`flat` (probably keep — both defined in `CONTEXT.md` §Language).

Detail home: `.scratch/plans/vocabulary-pass.md` §OPEN 4

Progress: Not started. Method: count live sites per term, check whether it's defined at an owning site, then apply the plain-English rule.

Blocked by: —  •  Interacts with: FW-93, FW-67 (closed 1.21.0 — `hop`'s last carrier was deleted there, and it was never part of this inventory), FW-152 (the modifier-template rename)

#### FW-101 — "Author" and "user" name three different relations and the docs blur them

Author (a relation to content), user (a WordPress user record), and "user" as shorthand for "the logged-in viewer" are three different things sharing two overloaded plain-English words — the third reading is the dangerous one, since a reader could take per-row copy as describing a per-visitor value.

Detail home: `.scratch/plans/vocabulary-pass.md` §OPEN 6

Progress: Raised 2026-08-28 while holding FW-47 — its soft gate being met by user query loops means these analogs are about to be described in user-facing copy for the first time, making this cheapest to fix now. README disambiguated 2026-10-21 (user decision: README only for now): the reached record is "user" throughout, "author" is kept only for author archives and GB's own author behavior, and the User column states it is never the logged-in visitor. The editor strings already avoid both words; `docs/` and `CONTEXT.md` (e.g. "author kind" for the `user` kind) are not yet done.

Open: Whether the repair is a definition pair in `CONTEXT.md` §Language, a rename, or disambiguation only where the docs currently blur them.

Blocked by: —  •  Interacts with: FW-47, FW-48, FW-93, FW-95

#### FW-122 — the slot-walk accumulator has two names for one concept, and FW-121 gives it a third neighbour

The structure threaded through a container's slot walk — the `&$carry` parameter holding `{chain,ref,use,key,limit}` — is called **`carry-forward`** at 15 comment sites and **"the carry"** at 12 more, for one thing. That is standing debt on its own. FW-121 adds a second axis to it: once the SIBLING RELATION's prose verb is "carries over", the `carry` stem names both the author-level relation and the implementation that delivers it, which is a milder instance of the one-word-two-relations defect FW-121 exists to remove.

Detail home: none yet — the fix shape is undesigned, and the naming question (what the mechanism becomes) has no candidate that survives review yet.

Progress: Censused 2026-09-04 while grilling FW-121 — 15 `carry-forward`, 12 "the carry", 0 "carry over" across `includes/`, `assets/` and the live docs. Almost every `carry-forward` names the MECHANISM ("carry-forward accumulator", "precedes the carry-forward"), not the relation, so the two senses are currently distinguished only because the relation used a different word. Rejected as part of FW-121's own commit: renaming the mechanism cannot stop at the 15 comments, because they document a parameter literally named `$carry` — it pulls `&$carry`, `$carried` and the `bws_fold_slot_chain_options()` signature with it, which is a seam-signature change that would be invisible inside that item's ~170 word swaps.

Open: Everything. Whether the mechanism renames at all, or the two spellings simply collapse onto one of themselves. No candidate survives yet — `accumulator` loses the directionality, `hand-off` collides with the repo's own "SLOT SOURCE HAND-OFF" trigger (which names the very function holding `$carry`), and `propagation` is jargon the repo uses nowhere.

Blocked by: —  •  Interacts with: FW-121 (closed; created the second axis and deliberately declined to fix it), FW-93, FW-95, FW-120 (copy-on-select retires `{{join}}`'s authored sibling carry, shrinking where the relation is written)

#### FW-224 — State when a release is a major: retiring the last migration path to stored wire

Proposed rule: a MAJOR version is warranted when stored content stops rendering and no migration reaches it. Unregistering a tag while a migration entry can still convert what is stored is a MINOR. The rule applies to every deprecated family whose stored wire only a migration entry still reaches, and the release that deletes the entries is the major, not the one that unregisters the tags.

Detail home: this row

Progress: Not started. Raised 2026-12-23 while reviewing FW-150, where the rule first appeared inside that row's text. The only stated versioning rule today is the `CHANGELOG.md` preamble: "minor releases may include breaking changes". Facts the rule rests on: wire lives in other people's databases past the point where anyone can fix it by editing our code, and an unregistered tag renders its own braces on a published page. The one precedent cuts the other way: `has_related_variant()` plus five related-variant methods were removed from `SourceInterface` and `AbstractSource`, flagged in the entry itself as a "breaking change for external sources", and shipped as a MINOR (`CHANGELOG.md` 1.5.0). Under the rule that stays a MINOR, because an external source's own code has an upgrade path. FW-129's 1.21.0 removal of the `term_*` tags was a MINOR on this reading, because the entries stayed. Families it covers: the `term_*` entries (FW-150); the N×M per-source and eight pre-1.6.0 entries (`bws_register_nxm_tag_migrations()`, `bws_register_early_deprecated_tag_migrations()`), whose tags no longer register (FW-150 tracks their retirement); the four old datetime tags (FW-192), still registered and hidden. One major can retire any number of families together. No retirement is scheduled: the entries are kept indefinitely.

Open: Whether to adopt it. Where the adopted rule is stated for release work: the `CHANGELOG.md` preamble (which then needs a qualifier on "minor releases may include breaking changes"), `docs/update-triggers.md` §Release finalized, or the shared `practices/releasing.md`. A rule for releases not yet made is a principle, so at adoption it moves out of this row to its home before the row closes.

Blocked by: decision:adopt the rule and where it is stated  •  Interacts with: FW-150 (the `term_*`, N×M and pre-1.6.0 entries), FW-192 (the four datetime tags), FW-129 (closed; the unregistering the rule calls a MINOR)

### Future possibilities

#### FW-21 — Add sources to GB core tags via JS filters

Extend GB's own core tags with additional sources through JS filters.

Detail home: `.scratch/plans/gb-tag-extension.md`

Progress: Not started.

Blocked by: —  •  Interacts with: —

#### FW-23 — Base text tag: treat '0' as empty (opt-in)

An opt-in augmenting the site-wide preserve-zero guard, absorbed by `{{join}}` slots for free.

Detail home: `tag-reference.md` §join "'0' is a real value" (context); `docs/design-history/combine-text.md` §Empty-value detection

Progress: The site-wide `'0'`-preservation guard (`includes/hooks.php`) is confirmed rewriting first-party GB output too (a zero-based loop index, GB's own comment count, a GB Pro loop item) — pinned at `text-test-matrix.md` §T5 — so this opt-in cannot be built by narrowing or conditioning that filter.

Open: Must be built in this plugin's own text read, before the replacement reaches the shared filter.

Blocked by: —  •  Interacts with: the site-wide '0' guard (`includes/hooks.php`)

#### FW-24 — Tag-in-slot composition

Slots holding whole base tags for heterogeneous join/try composition. Nested-braces syntax can never ride the wire (GB kills any `}`), so encoding must stay flat.

Detail home: memory `deferred_features.md` (north-star for #26, closed); sandbox → `docs/design-history/src-chain-encoding.md` §2026-07-29

Progress: Mostly satisfied by the approved FW-57 fold wire (2026-07-31 assessment, not a build) — the fold's slot value already carries a whole per-slot source chain plus its read, and Option R lets that read name its own processing tag on format-agnostic containers, which is heterogeneous-tag-per-slot arriving for free. The step splitter is confirmed bracket-aware, which this item's remaining scope depends on.

Open: Remaining scope is narrow — per-type OPTION tokens inside a slot (a `datetime_single` slot cannot yet carry that tag's `format`, an image slot cannot carry `as`/`size`). This item also now carries the text-family datetime reads (FW-81 decision D24): `{{text}}` and its family gained no `published`/`modified`/`now` reads and no `+` composition, a datetime-shaped `key` on a text tag reads its first field with a preview warning for what was ignored, and the `datetime` slot type token was not added (the old slot-parser reroute of `datetime` to `key` is deleted). Both wait here.

Blocked by: —  •  Interacts with: FW-25, FW-16, FW-56 (closed), FW-57 (closed), FW-168 (a typed slot needs the type-first emitter)

#### FW-25 — Multislot-only field options

Gate a `use` value to slot ≥2 only.

Detail home: memory `deferred_features.md`

Progress: Not started.

Blocked by: —  •  Interacts with: FW-24 (cheaper alternative)

#### FW-27 — `when`: a condition as a BASE-TAG OPTION

A lighter alternative to FW-26 — a `show_if`-style predicate grammar that self-gates one tag's output. `if` composes with the slot chain rather than replacing it: `try_` is functionally an if-has-value chain, so generalizing the predicate makes `if` a second, author-set condition per slot alongside the existing has-value check.

Detail home: `.scratch/plans/if-option.md` (spitball, no design); wire → `docs/design-history/src-chain-encoding.md`

Progress: Direction settled (user, 2026-08-01, reaffirmed 2026-09-23): an embedded option on base tags, not a separate tag set; FW-26 closed not planned 2026-09-23. Nothing else is final: the grammar, wire spelling and editor control are still being designed, and the detail home's grill sections hold working decisions, not settled ones.

Open: The whole design (grammar, wire, editor control), plus its prerequisites: a prototype pass on nested condition groups and the Meta Conductor proposals. See the detail home.

Blocked by: —  •  Interacts with: FW-141 (closed, merged for 1.21.0; the driving case, a boolean showing a fixed word in a `{{join}}` slot; the Fixed Text / Email / Phone Number help says the text shows "every time", which a `when` makes untrue), FW-26 (closed), FW-57 (closed), FW-56 (closed), FW-59 (closed; compare text is bracketed by the slot fold's inner-grammar rule), FW-60, FW-88 (absorbed: `when` filters before `limit`), FW-35 (forcing a datetime to mean its whole day, later), FW-43, FW-81 (closed; the subject part reuses its read form), FW-166 (`when` filters rows on the server; that row filters them in the browser), FW-195 (closed; a date-only value reaches `when` as its midnight anchor with `has_time` false, so its whole day ends at the next day's first instant), bws-reference FW-3 (closed; the shared date-and-time rules, vectors version 1, which `when`'s harness can load from a vendored copy)

#### FW-28 — Composition-of-composers

Nesting {{join}}/{{try}}. Runtime nesting is trivial (a composer callback resolves children from its own options); an `@name` reference model is not viable since GB is stateless.

Detail home: memory `deferred_features.md` (nesting tension)

Progress: Not started. Only nested RESOLUTION is solved; authoring UI is the gating cost.

Open: True-recursive vs one-level authoring model.

Blocked by: decision:authoring-UI model  •  Interacts with: FW-26 (closed), FW-29

#### FW-29 — Admin-built composite tag

A `{{custom}}` tag plus a template selector — build an over-complex tag in an admin UI, persist it server-side, and reference it via `{{custom tpl:name}}`, sidestepping the flat-options serialization wall. May be the authoring substrate for heterogeneous join/try via a `tpl:` option.

Detail home: memory `deferred_features.md` (counter-concept + substrate spitball, no design)

Progress: Not started.

Blocked by: —  •  Interacts with: FW-28 (substrate)

#### FW-30 — Block editor sidebar migration tool

A sidebar tool for migrating tags.

Detail home: memory `deferred_features.md`

Progress: Not started.

Blocked by: —  •  Interacts with: FW-31

#### FW-31 — GB ↔ BWS tag cross-converter

A converter between GB core tags and BWS dynamic tags.

Detail home: `.scratch/plans/gb-tag-cross-converter.md` (the GB → BWS tag map, read 2026-10-21; the "Alternative to (GP/GB)" column of the README coverage table summarizes it)

Progress: Not started.

Blocked by: —  •  Interacts with: FW-30, FW-155 (the Dynamic Template Tags `author`/`user` forms land on GB's tags)

#### FW-34 — Configurable default field keys per source × tag-type

Let an author configure the default field key read per source and tag type.

Detail home: `.scratch/plans/default-field-keys.md` (imported from GH #29, closed as moved)

Progress: Not started.

Blocked by: —  •  Interacts with: —

#### FW-35 — datetime_ all-day affordance — a flag field, or midnight

One option holding a single exclusive predicate — `allDay:midnight` (00:00 means all-day) or `allDay:key,<field>` (a boolean field decides) — rather than a single boolean field option, because an ordered fallback needs `false` distinguishable from `absent` and the motivating Pie Calendar field can't supply that distinction.

Detail home: `.scratch/plans/all-day-flag.md` (design + the Pie Calendar evidence, plus GH #41 imported verbatim, closed as moved)

Progress: Designed 2026-08-24. Not a position in FW-81's read fold — a boolean read is a different kind from a date read, so the two items are independent. `showMidnight` does not retire: with an authoritative flag a 00:00 on a not-all-day event is a real midnight time and should still print. Zero migration either way (`allDay` absent = today exactly).

Open: The whole item waits on FW-61's bracketed free-form value escape discipline, since the note is a bracketed free-form value and blocks the whole feature (shipping `key,<field>` alone would need a migration once `midnight` later joins). FW-59 came off the blockers when it closed 2026-09-29: the half this depends on, free-form text inside our own grammar, already ships in the slot fold.

Blocked by: row:FW-61  •  Interacts with: FW-27 (a date test in `when` ignores the tag's `allDay`, which describes the displayed field, not the tested one; forcing a tested datetime to mean its whole day arrives later as a named token inside the test, on this item), FW-3, FW-81 (closed), FW-13 (the flag field is itself a discovered field), FW-134 (`_piecal_is_allday` is the motivating field, and its two save paths are why the option holds an exclusive predicate), FW-195 (closed; forcing a datetime to its whole day becomes setting the same `has_time` flag a date-only value carries)

#### FW-44 — join per-slot inner list sep ({N}-sep)

A list-mode join slot joins its own items with text's default `', '`; this would give each slot its own inner separator.

Detail home: `docs/adr/0003-join-per-slot-limit-not-sep.md`; `docs/design-history/join-sep-rename-handoff.md`

Progress: The prerequisite blocker dissolved 2026-07-23 when the tag-level assembly `sep` was renamed to `valueSep`, removing the collision. Overlaps FW-61 (per-step `sep` on a fan-out chain) — under the FW-57 fold a list slot's items come from its chain's terminal step, so FW-61's step-scoped `sep(…)` would deliver the same affordance without a new key.

Open: Still an edge affordance; add only on evidence it's wanted, and decide together with FW-61 rather than building `{N}-sep` first.

Blocked by: —  •  Interacts with: FW-43, FW-61 (overlaps)

#### FW-45 — join dynamic slot count

Drop the fixed `BWS_JOIN_MAX_SLOTS` (10) ceiling for an add-slot editor control, and support reordering slots.

Detail home: `docs/design-history/combine-text.md` §Slot count; repeater → `docs/design-history/src-chain-encoding.md` §Slot repeater

Progress: The control question is largely answered by the FW-57 slot repeater, shipped 1.17.0 (`assets/js/slot-fold-control.js`) — register-to-ceiling, render-a-slot-iff-it-holds-a-value. Reorder specifically stays in scope here and is NOT discharged by the repeater, which builds add + remove only.

Open: Whether the ceiling stays finite or the registration itself goes dynamic; applying the repeater to flat `{N}-src`/`{N}-use`/`{N}-key` join slots if the fold doesn't land first; reorder, which is strictly harder than removal since it re-points every intervening `same` reference rather than touching one immediate successor. The repeater would also serve FW-60's add-slot need if that lands, at no new control cost.

Blocked by: `code:custom editor-control work`  •  Interacts with: FW-24, FW-57 (closed), FW-60, `docs/editor-controls.md` (owns the custom-control work this waits on)

#### FW-46 — Name-format preset over join

A canned "Full name" preset pre-filling `mode:template` plus the 7-part format and slot keys — pure config sugar, no new resolve path.

Detail home: `docs/design-history/combine-text.md` §Open/deferred (both ends recorded)

Progress: Not started. Leaned toward over a dedicated `{{name}}` tag, which is parked (name collision with term-name/post-name/repeater-subfield semantics).

Blocked by: —  •  Interacts with: FW-29 (preset-authoring substrate)

#### FW-48 — src:author — the current post's author as a user source

A new source reach to a USER source by post→author hop (`{{title src:author}}` → the post author's display name), distinct from the ambient FW-9 author kind (an author archive).

Detail home: `docs/design-history/traversal-convergence-fw49.md` (seam halves' record); readers exist (`bws_base_user_analog_read`), factory hop + seam user arm are the new code

Progress: The seam halves shipped 1.16.0 (FW-49 build) — `case 'user':` in `bws_read_resolved_source` and the resolve-value user arm, so `{{text}}`/`{{join}}` slots resolve on author archives. `try_` slots followed in 1.17.0 (#108, closed) with their own dispatcher cases. The 1.19.0 ambient-analog collapse means the remaining hop's output lands on one seam every former arm site already asks.

Open: Remaining scope is only the factory post→author hop itself, which makes `src:author` user-facing. Opens the same permalink/image analog questions FW-47 tracks — out of scope here.

Blocked by: —  •  Interacts with: FW-47, FW-39 (closed), FW-9, FW-49 (closed)

#### FW-54 — src:query — cross-tag post-query base source

A base source running a `WP_Query` from author filters (post type, tax, meta, orderby, limit) and rooting the tag on the result set — a new fanning base source at L1, parallel to current/ref/site, ignoring ambient context.

Detail home: `.scratch/plans/query-source.md`

Progress: Concept only, not fleshed. Split out of FW-53 because it is a new fanning L1 source rather than an L2 field-read.

Open: Three structural costs beyond the query-filter UI — every scalar tag consuming `src:query` needs a collapse rule, editor preview must run a live `WP_Query` (ignoring the ambient id [I11] threads), and field-discovery scope depends on a still-building filter rather than a static restriction.

Blocked by: —  •  Interacts with: FW-53 (closed), FW-13

#### FW-60 — Absorb try_ into base tags via an add-slot control (one-way fold)

Make "try another source" reachable as a control on a base tag (`{{text}}` growing slot 2) rather than a separate `try_` tag family, since switching tag type in the GB modal discards all options — the FW-57 fold ended the old hand-edit workaround that made this unnecessary before.

Detail home: `.scratch/plans/absorb-try-into-base.md` (new); constraint → `gb-constraints.md` §Switching tag type; label collision → `docs/design-history/src-chain-encoding.md` §Pass 5

Progress: No longer judged premature (user, 2026-09-22) — the open choice is whether to absorb at all, not whether it is too early, which is why the blocker reads as a bare decision now. Assessed premature (user, 2026-08-01) — recorded as a possibility, not a plan. Encoding falls out cleanly as a one-way fold (base tags serialize unprefixed until slot-scoped state appears, then fold once and stay folded), which avoids the destructive-collapse and history-dependent-wire costs a bidirectional auto-switch would carry.

Open: Whether `try_` is structurally "base + N slots" or carries real structural difference — answered on the RENDER side by FW-136 (1.21.0): the inline resolve is deleted, and a `try_` tag is its base tag's resolve seam plus `bws_try_run_attempts()`, the walk. What remains to check is the REGISTRATION side (the per-slot options and their repeater); the add-slot control (largely answered by FW-45's repeater spike); the slot-noun label ("Add fallback" rejected — collides with the shipped `fallback` option).

Blocked by: `decision:absorb try_ into base at all`  •  Interacts with: FW-57 (closed), FW-45, FW-27, FW-43, FW-24, FW-33 (closed), FW-136 (closed; standalone from this by decision, and it leaves no renderer work here — it also answers open question 1 above as a build artifact rather than a research task)

#### FW-61 — Per-step sep on a fanning chain

Split the single tag-level `sep` joiner per fanning STEP, so a two-fanning-step chain can render `A; B / C` — an ordinary bracket-kv token beside `limit`.

Detail home: `docs/design-history/src-chain-encoding.md` §SLASH candidate (per-step sep subsection); the structural block is `docs/design-history/per-step-limit.md` §Deferred UX

Progress: Deferred 2026-08-01 (user) — modelled and rendered in the preview tool (which is what let the rejected slash-`limit` candidate be judged), not adopted. Wire shape and escape behaviour are settled by that render. Overlaps FW-44 (a join slot's list comes from its chain's last step, so a per-step `sep` on that step subsumes FW-44's per-slot inner sep; FW-61 additionally reaches intermediate steps).

Open: Whether the authoring surface is worth it at all, and how it interacts with the tag-level `sep` it would not replace.

Blocked by: `code:fan-out structure preservation — bws_run_traversal flattens rather than keeping a tree a per-step sep could join`  •  Interacts with: FW-44 (overlaps), FW-56 (closed), FW-57 (closed), FW-55, FW-20, FW-53 (closed)

#### FW-62 — Move the fold control's remaining authored LABELS onto the option definition

Four strings the fold control still authors itself (`__('Source')` x3, `__('Taxonomy')`) instead of reading them derived off the PHP option definition, the standing rule everything else in the control already follows.

Detail home: `.scratch/plans/fold-control-label-migration.md` (new); migrates to `docs/editor-controls.md`, the owner doc for the bws-* control pattern

Progress: Found by code review 2026-08-04. Not urgent — a drifted label misleads an author rather than corrupting stored wire, unlike the axis-list drift this pattern also guards against.

Open: Do it with the surface that's already going to touch these strings — `bws_build_fold_slot_options()` gains label keys, the control reads them, and `slot-options-build-test.php` gains a case.

Blocked by: —  •  Interacts with: FW-20 (the combine that re-touches this control), FW-45, FW-53 (closed)

#### FW-64 — Composite field-group control (the option-group wrapper's successor)

Whether the shipped presentation-only option-group wrapper (`_group`/`_group_lead` + CSS-joined boxes) should become a real `bws-field-group` control owning `use` + the field picker, the way the folded slot's read group does.

Detail home: `.scratch/plans/composite-field-group-control.md` (new); migrates to `docs/editor-controls.md`, the owner doc for the bws-* control pattern

Progress: The wrapper was the deliberate v1, kept tracked at the user's request rather than dropped. A real composite swallows its members' elements, so `show_if` reveal stops running unless the composite evaluates it — the prerequisite is exporting `editor-conditional-options.js`'s predicate rather than re-implementing it. Accepted for v1.17.0: the wrapper renders no caption, so a group reads captioned on chain-sourced tags and bare on `term_*`/`try_*`/`{{table}}`/`{{call}}`.

Open: Whether to build the real composite at all; if so, it also needs to read lead-control state since the chain control's caption is dynamic.

Blocked by: —  •  Interacts with: FW-62 (the same control's authored labels), FW-20, FW-45, FW-13

#### FW-66 — Reusable advisory channel for disclosed behavior changes

A channel for telling authors a release CHANGED what a tag renders, distinct from telling them there is migration work to run — two surfaces (editor preview, upgrade-scan list) and two lifecycles (`standing`, self-resolving; `announcement`, dismissible and from-version gated).

Detail home: `.scratch/plans/advisory-channel.md` (imported from GH #77, closed as moved)

Progress: Not a prerequisite for anything (user, 2026-08-19) — FW-69/FW-70 shipped without it. Known callers at filing: the taxonomy carry from #74 (closed) (`standing`) and the 1.6-era converter-dropped switches (`announcement`).

Open: Entries need a `match_callback` beside declarative fields, and must contribute names to the scan's LIKE set or an advisory would be blind to its own tags. Whether the deferred pattern-cache notice rides the `announcement` lifecycle (moved here from FW-73, 2026-10-29): #99's reconcile reports through a persisted line on the settings page because the on-upgrade trigger has no interface; `announcement` fits the mechanism and already runs in the same function (`bws_dynamic_tags_rebuild_allowlist_on_upgrade()`), but a maintenance count is neither a changed output nor migration work, so riding it widens this row's remit. Decide when this row is built; the persisted line may be enough, since "0 reconciled" needs no notice.

Blocked by: —  •  Interacts with: #99 (closed; the pattern-cache reconcile whose notice is parked here)

#### FW-80 — The default rename — per-tag analogs collapse to one default value

One consistent `default` value across every tag's own analog token (`title`/`content`/`permalink`/…), instead of each tag naming its own.

Detail home: `.scratch/plans/combined-option-controls.md` §Source-analog resolution — open decisions 2 + 3; the "costs the fold nothing" assessment is `docs/design-history/src-chain-encoding.md` (2026-07-31)

Progress: Not definite (user, 2026-08-18) — filed to give it a tracked home, not to commit to it. `use:default` has zero production occurrences, so no deprecation row is due yet. The rename depends on the fold's anti-drift obligation (a slot's read enum is derived from the base tag's read definition), not the other way around, so it costs the fold nothing whenever it lands.

Open: Whether a `try_` slot ≥2 forces its analog with an explicit token; the value `featured`/`logo`/`avatar` render under (a relabelled `featured` entry vs a neutral `default`). FW-197 adds a second image read that is not `featured`: under a `media,<ID>` root the image tags read the attachment itself and take no `use` at all. The site logo's explicit `use:featured` is untouched by FW-197.

Blocked by: decision:whether analogs unify at all  •  Interacts with: FW-20, FW-13, FW-57 (closed), FW-34, FW-81 (closed), FW-143, FW-197 (closed)

#### FW-134 — Pie Calendar event meta is invisible to the field picker

Pie Calendar stores an event's dates on three underscore-protected postmeta keys that nothing registers, so no discovery source can see them and the field picker cannot offer them. Surfacing them means a hardcoded, filter-honoring injection scoped to the datetime tags.

Detail home: `.scratch/plans/pie-calendar-detection.md`

Progress: Researched 2026-06-30 against the plugin's source, corrected 2026-08-24 against 1.3.1 — the keys, the T-separated combined date+time, the commonly-empty end date, and the two save paths that disagree about seconds are all recorded. Tracked as the field selector's "v3" until 2026-09-18, when it left FW-13: the selector's work is how a DISCOVERED field is offered, and this is a pool nothing discovers. Reads already work once a key is typed — `bws_read_field` allows underscore-protected reads on the front end.

Open: Whether to inject at all, given that FW-13's protected-postmeta question is the general form of the same decision; and whether `bws_parse_combined_date_time` accepts the literal `T` separator, which is likely but unverified.

Blocked by: decision:whether protected keys are offerable at all (FW-13)  •  Interacts with: FW-13 (the general question this is one population of), FW-35 (designed off this plugin's all-day flag), FW-81 (closed; it collapsed the datetime key controls this would inject into, so the injection target moved with it)

#### FW-138 — `list:ul` / `list:ol`, a list output shape on multi-result tags

An output-shape option on tags whose source chain can return several values: when set, each value is wrapped in `<li>` inside a `<ul>` or `<ol>`; when unset, the values join with `sep` as they do now. There is no dedicated `{{list}}` tag.

Detail home: `.scratch/plans/structured-output-tags-handoff.md` §0.A

Progress: Key, values and nesting grammar decided 2026-07-27 and parked (user): the key is `list`, the default is the key being absent, `sep` stays a sibling key, and a per-level value mirrors the source chain's fan-out steps. v1 is a bare single-level `list:ul` / `list:ol`. The gate the plan named, preserved fan-out (FW-32), retired in 1.17.0. Filed 2026-09-23; the plan predates the tracker entry.

Open: The plan's render-seam paragraph names `bws_try_join_items()`, which FW-136 deleted, so where the `<li>` wrap branches has to be re-read against current code: text, title and datetime join inside `bws_collect_value_list()`, while `{{email}}` and `{{phone}}` join in their own renderers. Per-level markers and real nesting stay deferred behind v1.

Blocked by: —  •  Interacts with: FW-85 (closed; the per-item link wrap happens where the `sep` join does), FW-139, FW-53 (closed)

#### FW-139 — `{{dl}}`, a definition-list tag

A dedicated tag that emits paired `<dt>`/`<dd>` rows. It is a sibling to `{{table}}`, not a mode of it, though structurally it is a two-column table with no header.

Detail home: `.scratch/plans/structured-output-tags-handoff.md` §0.B

Progress: Split decided 2026-07-27 (user): `{{dl}}` is its own tag, not absorbed into `{{table}}`, and it takes whatever source shape `{{table}}` settles on rather than inventing its own. Filed 2026-09-23; the plan predates the tracker entry.

Open: The plan's §0-Q3 to Q5: how the two values in a row are sourced, whether it reuses `{{table}}`'s assembly, and where it sits in the tag catalog (a decision to ask, not an append).

Blocked by: —  •  Interacts with: FW-138, FW-140

#### FW-140 — Tables and definition lists through GB blocks instead of tags

The routes that leave the markup to GenerateBlocks rather than a tag: let dynamic tags replace inside `core/table` cells, widen GB's `tagName` enums so a query loop can emit table or `dl` markup (or a standalone element can be a table), and a sentinel field-name prefix that lets GB Pro's repeater looper read a source it cannot otherwise reach.

Detail home: `.scratch/plans/structured-output-tags-handoff.md` §4–§8; the GB-owned facts are in `docs/gb-constraints.md` §Replacement is gated on block NAME, §`tagName` enums and §Block appender is suppressible

Progress: Researched 2026-07-23 against GB 2.3.0 and the GB facts recorded. Nothing built and nothing browser-tested. Custom container blocks were struck. Filed 2026-09-23; the plan predates the tracker entry.

Open: The plan's §7 questions, most of them browser tests: whether the `dl` loop map survives the editor (the go/no-go for every query-loop map), whether the table map survives nested foster-parenting with the appender suppressed, whether the sentinel prefix works at all, and whether a `{{` typed into a `core/table` cell survives editor transforms. Allowing tags in `core/table` cells is one filter and independent of all of them; FW-156 shipped it (`core/table` is selectable and classified there).

Blocked by: —  •  Interacts with: FW-53 (closed; a working sentinel plus a table loop map would overlap its repeater rows), FW-139

#### FW-155 — Convert Taylor Drayson's Dynamic Template Tags to ours

Sites that used the standalone Dynamic Template Tags snippet (a `render_block` filter rendering `{{prefix.name}}` in any block) could switch to this plugin faster if the Tag Converter rewrote those tags. GB's own tags that ours can replace are FW-31; this row is the snippet only, because its grammar and its ownership question both differ.

Detail home: `.scratch/plans/snippet-tag-conversion.md` (moved out of this row 2026-10-13)

Progress: Not started. Read 2026-10-12 against both versions of the snippet (2023 and v2.0.0) and mapped onto our tags, not built. Measured on the Site H clone: 26 tags, 21 in GB blocks and 5 in one `core/table`. Decided in the FW-156 grill (2026-10-13): a tag in a core block converts only when FW-156 has that block type enabled, and is otherwise declined with an "enable this block type first" action; the converter learns block types from the same parsed-block walk as FW-156's survey.

Open: `required:false` on tags converted into core blocks; how the ownership guard recognizes a stock snippet; per-tag disclosure of output differences; unregistered `fn.X`. See the detail home §5.

Blocked by: a measurement on a second site using the snippet, if one exists  •  Interacts with: FW-73 (closed; the shared string rewriter, `TagConverter::migrate_string()`), FW-31 (the `author`/`user` forms land on GB's tags), FW-128 (the parsed-block walk; reporting what is declined)

#### FW-157 — Evaluate Block Bindings for core block attributes

WordPress's Block Bindings API lets a plugin register a source whose callback supplies a block attribute's whole value at render: core/image `id`/`url`/`alt`/`title`/`caption`, button `url`, and others. For core/image it would keep responsive images (a bound `id` restores the `wp-image-N` class), read loop context natively and preview in the editor, none of which a tag string in `src` does. It cannot fill a tag inside prose, so it is a sibling of FW-156, not a replacement.

Detail home: `.scratch/plans/core-block-tags.md`

Progress: Not started. Read 2026-10-13 against WP 7.0 core: no bindings source exists in GB 2.4.1, GB Pro 2.8.0-rc.3 or this plugin. Evaluating, not decided (user, 2026-10-13).

Open: Whether to take the route at all, decided after a throwaway testbed prototype (a `bws/image` source wired to one ACF image field, shown inside a GB loop). Then whether it also covers paragraph, heading and button, how source args map onto our option keys, and how JSON bindings sit with ADR 0004's human-readable wire.

Blocked by: the prototype  •  Interacts with: FW-13 (field discovery could feed the bindings picker)

#### FW-169 — Hierarchical chain steps: `parent`, `ancestor`, `children`, `siblings`

Four chain steps that follow WordPress's own hierarchy of posts and terms off whatever the previous step landed on: the parent, the top-level ancestor, the children, and the entities sharing a parent. A step that resolves to a list is plural, one that resolves to a single entity singular.

Detail home: this row; the step table in [`tag-reference.md` §Source CHAINS](tag-reference.md#source-chains-1170)

Progress: `parent` shipped in the first release after 1.22.0 (post and term input, editor label "Parent Post/Term", `tag-reference.md` §Source CHAINS). `ancestor`, `children` and `siblings` are To be considered and parked: no driving use case today (user, 2026-10-23). All three stay reserved as chain-root keys (`SourceRegistry::is_expressible_root_key()`), so no registered source can claim one before it ships.

Open: For the three parked steps: their input kinds (`parent` takes `post` and `term` only, the precedent). Whether `children` and `siblings` take a post-type or taxonomy narrowing argument, their default order, and the default for their unlimited fan-out. Whether `siblings` includes the item itself. Whether post `children` may cross post types (attachments are children of a post). Whether `ancestor` needs a clearer name, since a step resolving the whole ancestor list would be `ancestors`. The editor labels.

Blocked by: decision:a driving use case for any of the three  •  Interacts with: FW-53 (closed; `inherit` is the table's parent-SOURCE root, a different relation), FW-177 (adjacent posts are an ordered relation like `siblings`; one ordering and filtering grammar should serve both)

#### FW-177 — Previous / next post with an order and a filter

Chain steps (or a root) that reach the post before or after the current one. GB Pro offers previous/next post already; this one adds an order-by (date, title, menu order, a meta field) and a filter-by, for example only posts sharing a term in a given taxonomy with the current post, so a series can be walked in its own order.

Detail home: this row (user request, 2026-10-23; no plan yet)

Progress: Not started.

Open: Step or root (a step can follow `refs`/`parent`; a root reads only the ambient post). Singular names (`previous`/`next`, one each), and whether a list form is wanted. The order-by and filter-by argument grammar under ADR 0004's human-readable wire, and whether it is shared with `children`/`siblings`. Wrap-around at the ends (default: none, the chain resolves empty). Post-type scope (same type only by default). Behavior inside a query loop.

Blocked by: decision:step or root, and the order/filter grammar  •  Interacts with: FW-169 (`siblings` raises the same order/filter questions)

#### FW-185 — An admin opt-in for what the AI may read

GeneratePress AI keeps AI-authored content away from meta, ACF and custom fields by tag name, which our field-reading tags pass. An admin screen could list the fields or field groups a site owner allows AI content to use, and our hints would name only those.

Detail home: this row (user request, 2026-11-03; no plan yet)

Progress: Not started.

Open: Whether this is hints only or enforcement: GeneratePress AI has no hook on its tag list or its meta check, so enforcement has no seam. Granularity (a field, a field group, a source). Whether the policy itself changes first.

Blocked by: decision:a way to reach GeneratePress AI's developers, and its policy  •  Interacts with: FW-184 (closed; the hints this would narrow)

## Closed / Retired

Append-only ledger of closed, shipped, or cut work — both `FW-N` items deleted from the live trackers above AND pre-tracker refactors (the legacy `C#` / GitHub-`#issue` handles from the old `project_open_refactors` memory, folded in here so there is ONE closed record). IDs are **permanent** — a retired `FW-N` is never reused or reassigned. This ledger is the only record of the FW high-water mark once shipped items are deleted; **"next unused id" = (max `FW-N` here ∪ max `FW-N` in the live trackers) + 1**. One line per item: outcome + where it landed. Not a tracker (no blockers/interactions) — just the closed record + a pointer to detail. Kept as a table, not heading blocks, since a closed row carries none of the fields (Blocked by / Interacts with / Open) that shape earns; the linked detail home (mostly `docs/design-history/*.md`, itself the committed rationale-of-record) already carries the full build story, so entries here stay to a sentence or two of durable outcome.

| ID | Item | Outcome | Landed / detail home |
|---|---|---|---|
| FW-1 | Deprecated tag removal | Shipped 1.14.0 | CHANGELOG 1.14.0; `deprecated-tags.php` PHPDoc; memory `project_deprecated_tags_no_migration_path` |
| FW-2 | Datetime option-key cleanup | Shipped 1.15.0: single normalizer `bws_normalize_datetime_options()` — the ONLY parse point; mappers kept as compat wrappers for one integrating plugin, deleted 1.21.0 once it dropped the pin | CHANGELOG 1.15.0; normalizer PHPDoc (datetime-tags.php); `tools/test/datetime-format-test.php` N-group |
| FW-3 | Route datetime through the L1/L2 seam | Shipped 1.26.0. Half (a), term-ambient parity, shipped 1.15.0 and the payload half rode FW-49 in 1.16.0; the rest is the per-source reader: datetime's field value for a term, an id-carrying post, the site and a repeater row reads through `bws_read_resolved_source_value()`, and a new sibling `bws_read_resolved_source_return_format()` answers a source's ACF return format by kind, a repeater row through the four provenance keys FW-74 stamps. A row date therefore parses with its field's return format and, when the tag sets none, displays in it (the visible change: a chain row's dates print in the sub-field's format, not the site format). The datetime `'option'` branch in `bws_read_field()` is deleted (its only caller), and `bws_get_acf_return_format()` with it. Two limits stay by decision: a NESTED row parses format-agnostically (the source records no grandparent), and the entity-less post a GB Pro repeater query loop reaches keeps its `bws_read_field()` read, which is FW-194's. Fallback emission did not move (FW-191) | CHANGELOG (1.26.0); `bws_read_resolved_source_return_format()` PHPDoc (the kind arms and the null boundaries); `tools/test/read-resolved-source-test.php` §R6; `tools/test/fold-test-matrix.md` §F9.5m4; `docs/design-history/fw3-term-ambient-parity.md`; `docs/design-history/traversal-convergence-fw49.md` |
| FW-4 | `src:site` slot for the remaining `try_` tags | Shipped 1.15.0 — pure wiring: a `try_site_fn` descriptor leg, five thin closures over `bws_site_resolve_value`, single-result site link-wrap for I6/C9 parity | CHANGELOG 1.15.0; registry PHPDoc (`try_site_fn`, deleted by FW-136); `src-site-test-matrix.md` SS7 |
| FW-5 | Collapse the `try_core_fn`/`try_term_fn` fork | Retired 2026-08-15 by #103 (closed) — the four hand-written `try_` arms collapsed onto one dispatch keyed by resolved source kind, through the pure table in `includes/helpers/try-slot-arms.php` (both deleted by FW-136) | FW-71 |
| FW-6 | Datetime list mode | Shipped 1.15.0: `limit`/`sep` on both datetime tags, text/title V14 parity, `src:ref` plural fan-out | CHANGELOG 1.15.0; `tag-reference.md` §List mode; `tools/test/datetime-test-matrix.md` D4 |
| FW-7 | Collapse `bws_read_field()`'s internal term-archive resolution | Closed in 1.23.0 by deleting the branch outright, with no call site moved. Re-measured first: email and phone had left `bws_read_field()` for the read seam, and content and image already bail before a falsy-id read unless the loop item is a post or a row, so the branch's one live caller was the `src:site` datetime `'option'` sentinel, which it answered WRONGLY. That was a bug, fixed in the same change: the sentinel is now answered first, so a term archive and a post query loop no longer outrank the option the wire named. The loop half had already been decided against (#122) | CHANGELOG (1.25.0); `bws_read_field()` PHPDoc; `loop-item-classify-test.php` §C8.4 + §C10; `datetime-test-matrix.md` §D5 |
| FW-8 | Fold `bws_reliable_term_context_detection()` into the factory's ambient capture | Re-scoped to a deletion and removed in 1.23.0: the detector's one caller, `TaxonomyTerm::resolve_id()`, was unreachable once FW-39 made the `term` root's argument required, and the factory already owned the archive tier. `resolve_id()` now returns `false`. No CHANGELOG entry: internal function, unreachable path, no rendered output moved | `TaxonomyTerm::resolve_id()` PHPDoc; `docs/design-history/traversal-pipeline.md` §Post-Phase-1 convergence |
| FW-10 | `src:site` → ref | Shipped 1.17.0 — the engine's `ref` step accepts a site source; a site-rooted relationship is a CHAIN (`src:site;refs,x`), not a re-exposed control | CHANGELOG 1.17.0; `bws_run_step()` PHPDoc; GH #28 (closed) |
| FW-11 | Gate wrap-capable base tags on img/picture | Cut 2026-07-21 — inert, no code shipped. No editor-reachable GB block presents `tagName` img/picture to the picker's compare | GH #31 (closed inert); `gb-constraints.md` §visibility blind spot |
| FW-12 | Custom time format on two-ended `as:time` range | Shipped 1.15.0: per-side format via the single-ended resolver chain | CHANGELOG 1.15.0; `bws_format_time_range()` PHPDoc; matrix D3 |
| FW-14 | Field-selector post-v1 follow-ups | Retired 2026-11-19, folded into FW-13. FU-3 (a shared filter set for the stacked datetime key-control filter pairs) closed by replacement under FW-81: the `{{datetime}}` read control hoists the Location and Type filter state into itself and hands each picker `sharedFilters`, so one pair serves them all, and no cross-control channel was built. FU-1 (Location filter as structured data) and FU-2 (a `bws_field_key_option()` factory) moved to FW-13's Open | FW-13; `.scratch/plans/field-selector.md`; `assets/js/datetime-read-control.js` header |
| FW-22 | `{{join}}` tag | Shipped 1.15.0: standalone combining tag, 10 text slots, separator + template modes, %N wire tokens. Spawned FW-43/44/45/46 | CHANGELOG 1.15.0; `tag-reference.md` §join; plan archived `docs/design-history/combine-text.md` |
| FW-26 | `{{if}}` conditional tag | Closed not planned 2026-09-23 (user), no code shipped. The conditional verb settled as an embedded per-slot option on base tags rather than a separate tag set; parked in that direction's favor since 2026-08-01 | FW-27; memory `deferred_features.md` |
| FW-32 | Primary-source + ref-hop parity | Retired 1.17.0 — its limits are discharged by chain-then-step rooting, preserved (not collapsed-to-first) fan-out, and multi-`refs` chains; the one residue is FW-39's scope | CHANGELOG 1.17.0; design record `docs/design-history/ref-hop-parity.md` |
| FW-33 | `term_` deprecation path | Shipped 1.20.0 (2026-09-15, [PR #134](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/134)): all three closure conditions in one change — base-tag parity via FW-39's root argument, converter entries for the entity-naming and argless shapes, and the family re-registered through `MigrationRegistry` `type:'tag'` (stamping `gb_type='deprecated'`), plus the `term_ tags` toggle seeding off on new installs. Two live defects fixed on the way: an ID-collision read of an unrelated term, and a taxonomy setting that could not reach the current post's first matching term. REMOVAL was always outside this item — it waits at FW-129's internal half, gated on the tags-in-use report FW-128 would build. The collapsed-fan gap does not resolve for free (migration is output-neutral): a converted tag carries the flat-era number until its author deletes it | CHANGELOG 1.20.0; [PR #134](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/134); `docs/deprecated-tags-options.md`; `docs/design-history/term-family-migration-output-neutrality.md`; FW-129 (the removal that followed) |
| FW-36 | Deprecated vs Removed settings split (tags AND options) | Shipped 1.14.0 (absorbed FW-37) | CHANGELOG 1.14.0; `MigrationRegistry::is_entry_live()` PHPDoc + CONTEXT.md I10; FW-38 is the principled successor |
| FW-37 | Settings-split sub-item | Merged into FW-36 before ship | see FW-36 |
| FW-39 | ID source — specific-entity roots | Shipped 1.20.0 (2026-09-15, [PR #134](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/134)): Term and Post declaring roots, built on a general root-ARGUMENT declaration on the source contract, so an external root can name one entity too. Entity picker + its REST route, root-argument-narrowed field discovery, the preview's entity namer, on a base tag / a `join` field / a `try_` attempt alike. Ambient stayed `current` and kind-agnostic; a declaring root refuses rather than degrading to it. Carried FW-33's converter entries, the converter's ownership guard and the scanner's three-channel report. Open residue (the `user` kind and two smaller questions) went to FW-131 | CHANGELOG 1.20.0; [PR #134](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/134); CONTEXT.md §Language "Source binding" + the root-argument invariant; `docs/plugin-integration.md` §1; `docs/design-history/term-family-migration-output-neutrality.md` |
| FW-40 | `datetime_single` `use` addition | Folded into FW-81 2026-08-19 — the collapsed tag's read list IS this enum; the analog corollary carries forward as FW-81 §OPEN O7 | FW-81; `docs/design-history/datetime-tag-collapse.md` §Absorbed |
| FW-41 | Datetime key pair-combine | Overtaken by FW-81 2026-08-19 — FW-81 goes 6→1 at the same single parse site rather than 6→3 | FW-81; `docs/design-history/datetime-tag-collapse.md` §Absorbed |
| FW-42 | Fixture testbed (seeded WP site + render seam) | Shipped, retired 2026-08-28. Deliverable A landed with the `core-structures` blueprint and the `wp bws render-tag --url` seam; Deliverable B got no successor row (the visible-blocks trigger enforces the same need more strongly) | `docs/testbed.md`; `tools/fixtures/core-structures/`; `CLAUDE.md` §Development |
| FW-49 | Base text/title list collection convergence + seam return-shape (link identity) | Shipped 1.16.0: shared L3 combining fold `bws_collect_value_list()` replaces four separate list loops; per-value link identity `{kind,id}\|null` + single-result link gate | CHANGELOG 1.16.0; CONTEXT.md I12; `docs/design-history/traversal-convergence-fw49.md` |
| FW-50 | Remove the `fallback_text` active read path | Shipped 1.16.0: cores read `fallback` directly; both reverse-mappers deleted; also carried the fix for GH #51 (closed) | CHANGELOG 1.16.0; rename row `docs/deprecated-tags-options.md`; GH #51 (closed) |
| FW-51 | try_ slot 2+ silently empty without `use` | Closed by construction, 1.17.0 — FW-57's slot fold makes the broken shape unexpressible | CHANGELOG 1.17.0; closure rationale `docs/design-history/src-chain-encoding.md` §The FLAG surface |
| FW-52 | Serialization-order decoupling (reorder normalizer + registration-unwind) | Shipped 1.16.0: canonical control order + canonical serialize order via a per-tag JS normalizer; as+size composite co-shipped | CHANGELOG 1.16.0; `serialization-order-normalizer.js` PHPDoc; `.scratch/plans/combined-option-controls.md` §Grill outcomes 2 |
| FW-53 | `{{table}}` tag | Shipped in 1.22.0 (CHANGELOG 1.22.0): a `<table>` built from a source chain, one row per source the chain resolves to (its per-hop `limit(N)` is the row cap), up to 10 columns as folded slots rooted at the row (`src(inherit)`, the stripped default), keyed, analog and fixed-text reads, `header(…)` cells with a `<thead>` gate, a caption-gated accessible scroll region, and the presentation keys (`layout`, `width`, six text keys, `stripe`, `border`, `borderRadius`) on one scoped stylesheet per table. The registration gate filter it was built behind is removed, not kept as an off-switch. Open follow-ups were split into FW-158, FW-160 to FW-167; FW-120 (`{{join}}` onto this source model) is unblocked. FW-121's `CONTEXT.md` §Language entry (PARENT inheritance vs SIBLING carry) landed with it | CHANGELOG 1.22.0; `tag-reference.md`; `tools/test/table-test-matrix.md`; decision record `docs/design-history/table-tag.md` |
| FW-56 | Multi-step src-selection encoding + authoring model | Shipped 1.17.0: wire + compile (`slot-fold.php`/`slot-fold-compile.php`), then authoring + migration on every base tag (`bws-src-chain` control) | CHANGELOG 1.17.0; `docs/design-history/src-chain-encoding.md` §SETTLED index; ADR 0005 (limit semantics); `docs/tag-reference.md` §List mode |
| FW-57 | Slot-payload fold — read-step + slot repeater | Shipped 1.17.0: one folded value per slot with the read as a sibling bracket-kv token, the repeater replacing the reveal chain, both migration paths, across `{{join}}` and all nine `try_` tags. Closes FW-51 by construction | CHANGELOG 1.17.0; `docs/design-history/src-chain-encoding.md` §SETTLED index + OPEN table |
| FW-59 | Bracket free-form values on BASE tags | Closed 2026-09-29 (user), no code shipped. Of the row's two justifications, base-tag bracketing is RETIRED: brackets are inert to GB, so GB's two structural characters (colon and pipe) still need backslash-escaping inside them, which `bws-format-input` already writes, and the bracket bought only uniformity with the slot spelling. The other half, free-form text beside separators OUR sub-parser owns, is absorbed: it already ships in the slot fold (`BWS_FOLD_FREEFORM` + the balance-aware bracket scope), and later inner grammars (FW-61's `sep(…)`, FW-27's compare text, FW-35's `allDay` value) ride that rule. Decided while grilling FW-141, whose base-tag `fixed:` is written unbracketed | `docs/design-history/src-chain-encoding.md` (escape-hazard finding); `docs/gb-constraints.md` §Tag string escape syntax + §Separator-safe |
| FW-63 | Verb-agnostic arm dispatch — base callbacks branch on resolved-source KIND, not flat src/srcTermIn tokens | Closed 2026-08-05, shipped 1.17.0: ~19 render-path arm sites across five files stopped comparing flat tokens; matrix coverage confirmed the swaps rather than assuming them. Gave BASE tags kind dispatch only — slot chains waited on FW-71 | CHANGELOG 1.17.0; `bws_fold_chain_resolution()` PHPDoc; `docs/design-history/per-step-limit.md` §Arm dispatch, sized |
| FW-65 | Whether `datetime_range` wants an inner start/end split inside its field box | Dissolved into FW-81 2026-08-19, on this row's own reasoning — FW-81 collapses six key names to one, leaving nothing to subdivide | FW-81; `bws_option_visual_groups()` PHPDoc |
| FW-67 | Retire the `bws-term-hop` control-type carrier | Deleted in 1.21.0, riding FW-129's sweep, after a census answered the open question the row parked on. The carrier's two remaining homes (the `term_` family and `{{table}}`'s inert registration) both went in that sweep, and driving all 21 registered tags through their constructors and scanning the resulting option arrays returned ZERO hits for `'bws-term-hop'`, a bare `srcTermIn` row, or the string nested anywhere inside a definition. So deletion, not rename: `assets/js/term-hop-control.js` and its enqueue are gone, and the `srcTermIn` definition is out of `bws_base_traversal_options()`. The taxonomy-list divergence the row logged on 2026-09-07 (public-only carrier vs. the capability-gated entity picker) dissolves with the control rather than being reconciled. The `srcTermIn` KEY is deliberately untouched: the three processing allowances for stored wire (the chain compiler's appended `terms` step, the fold migration's conversion, the slot-fold control's deletion of a stale control) are value migration, not controls, and the six `show_if_any` reveals reading the key read tag STATE, not a sibling control | CHANGELOG 1.21.0 (no entry: no control painted it, so the user-visible delta is zero); `docs/tag-reference.md` §`srcTermIn`; `docs/editor-controls.md` §Control composition; `docs/gb-constraints.md` §two-controls-one-key; `docs/deprecated-tags-options.md`; pin at `tools/test/slot-options-build-test.php` (leaf-level absence, both spellings) |
| FW-68 | The five datetime keys under the slot fold | Retired into FW-81 2026-08-19, premise corrected — `try_datetime_*` has NO per-slot read axis at all (verified false that it folded source+key while four axes stayed flat); all six key axes are flat tag-level | FW-81; `docs/design-history/datetime-tag-collapse.md` §Reframings this produced |
| FW-69 | External sources selectable as chain ROOTS (opt-in + registration filter) | Shipped 1.17.0 (2026-08-12): `is_selectable_root()` on the source contract (default false), the `bws_dynamic_tags_chain_roots` filter route, one appender feeding both the base root enum and the slot source enum | GH #80 (closed); `docs/design-history/external-source-roots.md` |
| FW-70 | Migrate `view_*` modifier tags to `{{<base> src:view}}` | Shipped 1.17.0 (2026-08-12): `bws_migrate_modifier_root_chain()` as a WHOLE-STRING transform; registration never retires ahead of migration, so both spellings render indefinitely. External half shipped in the integrating plugin, which then DELETED the family outright on 2026-09-08, past the never-retire-ahead-of-migration rule this row states | GH #80 (closed); `docs/deprecated-tags-options.md` §Modifier prefix → base tag; `docs/design-history/external-source-roots.md` |
| FW-71 | Multi-step slot sources — a slot's SOURCE *is* a base tag's source | Shipped 1.17.0 (2026-08-15, #104 closed): `bws_fold_slot_flat_options()` deleted, replaced by chain wire in `$slot_opts['src']`. Both containers converted in the same move. Two replay-driven catches beyond the design (a legacy term-step parity gap and an inherited-hop default) were fixed before ship; the full replay obligation (build + migration + #112, closed) discharged 2026-08-18 with numbers matching prediction exactly | CHANGELOG 1.17.0; invariant `CONTEXT.md` I16; `docs/design-history/multi-step-slot-sources.md` |
| FW-72 | Pure harness for the field-selector control | Shipped, closed 2026-08-28: `tools/test/field-combo-control-test.js` — 41 assertions over the display layer, reached with no new exports, mutation-checked | `tools/test/field-combo-control-test.js`; `docs/update-triggers.md` §Field-discovery change |
| FW-73 | Converter reach: rewrite tags in block widgets | Shipped 1.24.0 (PR #157): the Migration Tool reaches block widgets (`widget_block` only). Each widget instance holding a tag the tool would convert gets its own scan row ("Block widget #N", its sidebar or Inactive); Migrate rewrites only that instance's `content`, and a per-instance before/after backup with a Restore button reverts only the instances still equal to what the tool wrote. The two rewrite loops became a pure `TagConverter::migrate_string()` shared with post content. The core-block survey was rebuilt over a located walk (one record per tag occurrence: block type, container, ordinal, stored string, category and a `migratable` flag), which puts a count of tags needing the Migration Tool on the scan status line and a block type and position on each Migration Tool result. Classic widgets and other plugins' storage stay out of reach (FW-128 reports them); the Not-handled-tags channel and the question of cutting the Not handled by GB results moved to FW-128, and the pattern-cache notice to FW-66 | CHANGELOG (1.25.0); `tag-reference.md` (Migration Tool scope); `tools/test/core-block-test-matrix.md` §CB6; `tools/test/migrate-string-test.php`, `widget-scan-test.php`, `widget-migrate-test.php`, `located-walk-test.php` |
| FW-74 | A base-tag arm that consumes a REPEATER-ROW source | Shipped 1.21.0 ([PR #137](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/137)) — every keyed base family reads a repeater row: `{{text}}`, `{{content}}`, `{{image}}`, `{{email}}`, `{{phone}}` and both `{{datetime_*}}` tags, with `{{join}}` free through the text absorb seam and a `try_row_fn` per family. Eight tickets, in the stated order. The read seam DECOMPOSED rather than gaining a sibling (`bws_read_resolved_source_value()` returns what the store holds, `bws_read_resolved_source()` is the string coercion over it with its signature unchanged, and `bws_read_field_preserving_arrays()` is the array-preserving post read the meta-image getter now shares rather than owns) — which lifted FW-7's gate as a side effect. The producer stamps four provenance keys on every row (`parent_kind`, `parent_id`, `repeater`, `index`), consumed by FW-3's return-format reader. The TEXT arm carried the item's ONE new mechanism: `ids: 'sources'` on the arm table, the first kind that is id-less AND plural, with `bws_base_sources_of_kind()` beneath it and the ids selector mapping over it. The remaining scalar families came in at two thirds the predicted size, because `{{email}}` and `{{phone}}` read through `bws_resolve_field_values()`, which dispatches nothing on kind — their base tags already worked and were MEASURED doing it before any code moved, leaving only the `try_` halves. `{{content}}`'s arm FIXED a wrong-entity leak on the way: a `rows` chain fell into the post route and printed the whole surrounding page. The IMAGE arm is the family the seam was split for, reading through the raw half so ACF's array return format survives to `bws_process_meta_image_value()`. The two DATETIME arms shipped FORMAT-AGNOSTIC by decision, with §F9.5m4 seeded to show what that cost; FW-3 closed it, and a row date now reads in its field's return format. Analogs refuse on a row by decision, so `use:title` renders empty there. `branchable` stays FALSE on the `meta_row` arm row and did not move when the chain half went live: the wire and resolved axes share the noun and need opposite answers, and the resolved one is the repeater row's loop fallthrough, a live path | CHANGELOG 1.21.0; `BWS_TRY_SLOT_ARMS`'s `meta_row` comment in `try-slot-arms.php` (the axis: wire kind vs. resolved base), deleted by FW-136; `tools/test/fold-test-matrix.md` §F9.5/§F9c/§F10.4; the `/matrix-repeaters/` fixture page + `verify.php`; `docs/design-history/repeater-row-arm.md` — the build record, committed whole when the `.scratch/` spec died at merge; [PR #137](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/137) is its published form |
| FW-77 | Reexamine the docs/future-work.md trackers themselves | Closed 2026-09-01. Taxonomy half done 2026-08-28 (FW-66 moved section, §Docs & vocabulary split out of §Testing & infrastructure, FW-42 retired). Format half shipped 2026-09-01: table rows became heading blocks with Description/Detail home/Progress/Open/Blocked by/Interacts with, `row:`-prose evicted, section/item heading levels corrected (h3/h4), and every "row" reference to a tracker entry renamed to "item". Last open question decided (user): the Closed / Retired ledger stays in this file | commits `46a73b3`, `267d9a2`, `0b6f563`, `5d0fdaf` |
| FW-78 | Migration-replay diff can't tell a repaired row from a vanished one | Closed 2026-09-15. Both halves of the differ change landed 2026-08-28 (`137f9b6`); the live reproduction the ticket asked for was driven on the Site H clone 2026-09-15 and closes it — a full four-step migration replay against a genuine pre-1.17.0 snapshot, 210 one-sided pairs, every one reported as a repair rather than a hard failure, beside 13,805 identical and 120 volatile. The run's 40 CHANGED are the `{{image}}` fallback fix released in 1.19.1 (a build-axis change, the clone's live copy sat two patch releases behind dev), not a migration finding | GH [#117](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/117) (closed); `docs/design-history/migration-replay-measurements.md`, which carries the measurement (the rule it produced: `tools/harvest-replay/README.md` §The replays) |
| FW-79 | Re-base the tag-string preview tool on shipped chain wire | Closed 2026-09-01, [PR #131](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/131): chain/folded wire now labelled and shown as current, the pre-1.17 flat sibling wire (confirmed read-only, never author-producible again) as legacy; two of three stale "no shipped form" notes retired, third's citation fixed FW-32→FW-39; FW-71/#104 `same`-merge multi-step coverage added; the long-unused Configure tab removed. Also rebuilt {{table}}'s section against table-tag.md's REOPENED D1-D4/Q1-Q8 (its never-shipped flat prototype deleted, folded model gained a D2a and a D4(a) example), beyond the row's own original scope | CHANGELOG — none (tools/ is fully `.distignore`d, never ships); `docs/design-history/tag-string-preview-rebase.md` |
| FW-81 | Collapse `datetime_single` + `datetime_range` into one tag | Merged 2026-11-19 ([PR #167](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/167)), 1.26.0. One `{{datetime}}` and `try_datetime`, whose mode is the read count, written in the folded `use` grammar with `key` carrying every field read; the read control, editor preview text and warnings, the old four tags hidden from the picker and declared `deprecated`, the mount rewrite and the Migration Tool rewrite. Absorbed FW-40/41/65/68. Left open elsewhere: unregistering the old four (FW-192) and the text-family datetime question (FW-24) | CHANGELOG (1.26.0); `docs/design-history/datetime-tag-collapse.md`; `docs/design-history/datetime-tag-collapse-spec.md`; `docs/tag-reference.md` (the `datetime` section); FW-192 |
| FW-83 | `entries` carries two senses, and one has shipped | Decided 2026-08-22: the STEP slug renamed `entries`→`rows`, freeing the word for the relationship-field copy that shipped in 1.17.0. No CHANGELOG entry (no shipped control could write the old token, so the delta is zero) | `docs/deprecated-tags-options.md` §Option name renaming; `.scratch/plans/table-tag.md` §SETTLED 2026-08-22 |
| FW-84 | `src:site` slot for the two `datetime_` try_ tags | Shipped 1.18.0 as a FIX: 1.15.0's own CHANGELOG entry claimed this and silently omitted the two datetime `try_` tags. Byte-parity with the base tag confirmed on all five probed shapes | CHANGELOG 1.18.0; `src-site-test-matrix.md` §SS8; `docs/design-history/src-site-stage-bc.md` |
| FW-85 | Per-item link wrapping for list-mode values | Shipped 1.21.0: the count-based single-result link gate is gone and every value in a list is wrapped against its OWN identity inside the shared list fold, between the per-value capture and the `sep` join, so the separator sits between anchors and a value with no identity prints plain beside its linked siblings. Base text/title (term, post and repeater-row branches) and both `datetime_` branches inherited it from the fold rather than from per-caller edits; `{{join}}` is unaffected by construction (it registers no link options), and the `try_` half was scoped out on its bounded read's return shape and is FW-135. The tracker's open question — which value receives the link once `sep` has joined several into one string — dissolved on ORDERING rather than grammar: the join never sees an unwrapped list | CHANGELOG 1.21.0; CONTEXT.md [I12] corollary; `bws_collect_value_list()` PHPDoc (the enforcing site); `docs/design-history/deterministic-source-selection.md` §S26 (the disclosure this repays); `docs/design-history/per-item-link-wrapping.md` (the build record); `tools/test/traversal-pipeline-test.php` §FW-85; `/matrix-post-meta/` rows T3.2, T7.3, L2.1, L3.6, L4.2, D4.8, D4.8b for the SHAPE, `text-test-matrix.md` §T11 on `/matrix-links/` for where each anchor points |
| FW-87 | Limits bound usable results — the remaining slices | Shipped 1.18.0, reshaped in the build: the 2026-08-21 determinism reversal redefined "usable" as a source property (resolvable × exists × visible, field population removed), retiring slice C outright and folding slice B in. Open residue went to FW-88/FW-89 | CHANGELOG 1.18.0; ADR 0007; [I19]; `docs/design-history/deterministic-source-selection.md` |
| FW-89 | The source-visibility filter hook | Shipped in 1.23.0, when the one known consumer (an integrating plugin's post-visibility predicate) asked: `bws_dynamic_tags_source_visible`, `( bool $ok, array $source )`, per source, restrict-only (it runs only after the default gate passed). The gate was renamed `bws_is_source_usable()` and moved to its own unguarded file in the same change, while its public status was still unreleased, so no plugin can redefine it to loosen it. The loosening hook and the custom-status admin option stay unshipped (S27). Interacted with FW-88, ADR 0007, [I19] | CHANGELOG (1.23.0); `bws_is_source_usable()` PHPDoc (`source-usable.php`, the enforcing site); `docs/plugin-integration.md` §3; `verify.php` FW-89.1–.5; `docs/design-history/deterministic-source-selection.md` §S22 loosened + §O8 (the decision that produced the contract) |
| FW-94 | Loop-context identifiers follow the vocabulary | Shipped 1.19.0: `bws_get_loop_row_context()`→`bws_get_loop_item_context()`, `row_post_id`→`item_post_id`, across 64 sites in one change. Acknowledged break, no shim. Old names deliberately survive in CHANGELOG, design-history, debug-probe transcripts, and this ledger's own record | CHANGELOG 1.19.0; `bws_get_loop_item_context()` PHPDoc |
| FW-98 | The stated-fallback emit is written out ten times | Closed 2026-12-22, unreleased, no CHANGELOG entry (internal, output unchanged). Seven inline copies were left by then; six now route through `bws_base_stated_fallback()` with the options array each already handed to `bws_gb_tag_output()` (id merged where it was), and the owner's PHPDoc no longer says the cores are not its callers. The seventh, the `try_` fallback branch, stays inline: it also reads the live `fallback_text` alias and wraps the result in `$link`. `bws_handle_date_time_fallback()` stays apart: it tests the fallback with `empty()` where the others compare against `''`, so routing it through the owner could move a `0` fallback (not measured) | `bws_base_stated_fallback()` PHPDoc; page snapshots unchanged (33 pages) |
| FW-100 | Product-shaped loop items are unrecognized, and WooCommerce loops render empty | Fixed in 1.20.0 (2026-09-15). The recognizer learned a FIFTH accepting shape: an object-shaped item that NAMES A POST, established by evidence the DATABASE agrees with rather than by any vendor vocabulary — an `id` plus a `slug` the post's `post_name` equals, with a `permalink` (when the item carries one) that must not contradict the post's own. A WooCommerce product item is one instance of that shape and the code never says so. The arm runs LAST, after term and user, because `id` is the weakest of the three keys; a recognized item answers the existing `post` kind, so the gate, the field reads and the traversal pipeline are untouched. Measured by the flip: `loop-test-matrix.md` §QLP1.1/1.2 went from empty to the product's name and permalink against the v21 snapshot baseline, with the two non-vacuity rows and both other loop kinds unmoved. Ambient product surfaces were MEASURED rather than assumed (§C-PROD, a new snapshot page) and needed no code, as expected but not as evidence. Two capabilities deliberately not built, each with a home: record-side reads at FW-132, pickable protected meta at FW-13 | CHANGELOG 1.20.0; `bws_classify_loop_item()` + `bws_loop_item_post_id()` PHPDoc (the axis); `tools/test/loop-item-classify-test.php` §C9; `docs/coresident/woocommerce.md`; `docs/coresident/gb-query-enhancements.md`; `tools/test/loop-test-matrix.md` §QLP; `tools/test/context-test-matrix.md` §C-PROD |
| FW-103 | Page snapshots shift when a co-resident plugin toggles | Fixed, closed 2026-08-28: the normalizer stopped capturing the document head; `env-versions.php` now records the active plugin set so a toggle is reported as a warning instead of silently absorbed | `tools/test/page-snapshots.php` rule 8; `docs/update-triggers.md` §Page-snapshot instrument |
| FW-104 | The deprecation-mode radio is dead UI | Cut 2026-11-19, 1.26.0: the Keep / Suppress / Disable radio, its stored value, seed, sanitizer and four accessors are deleted, reversing the 2026-10-12 decision to keep them. Keep is the `hidden` registration, Suppress is FW-38's `stub` form, Disable is FW-192's unregister, which must not be a per-site switch (the seeded `disable` would have unregistered the old datetime tags on most sites at upgrade). A deprecation window's state is the registered state, set per entry by `lifecycle`; the settings page keeps the with/without-migration-path split as plain headings | CHANGELOG (1.26.0); `docs/design-history/deprecation-mode-radio.md` (the decision that produced the radio's reuse plan, and the trap that argues against a site-wide mode) |
| FW-106 | Every base family copies the same source read steps, and re-parses the chain inside them | Shipped 2026-11-23, 1.26.0, internal only: `bws_base_read_source()` runs the parse, factory, settle, refusal test and ambient seam once, in one order, for the five base families, datetime and both `{{table}}` sites, and hands the parse to the factory and the ambient seam, so a bare tag parses its chain once. The datetime copy's drift (ambient seam asked before the refusal test, dead `function_exists()` guards) went with it, with no change in output. The parse-once record was dropped first; whether a resolved-source binding is carried is FW-120's | `bws_base_read_source()` PHPDoc (owns the step order); `traversal-pipeline-test.php` §FW-106; `.scratch/plans/architecture-review-2026-08.md` §FW-106 |
| FW-107 | The try_ slot resolver has no seam under it | Dissolved by FW-136 rather than fixed: the arm table and the closure that consumed it were both deleted once all nine `supports_try` families read through their base tags' own resolve seams, so the refusal the post-arm branch overwrote no longer has a table to be stated in. The stated fix shape is what shipped — per-attempt resolution lifted into a named function, `bws_try_run_attempts()`, taking the family's resolve seam as a callable rather than a string another file switches on — and `try_query_fn`'s shape asymmetry dissolved with it, since no family carries one | FW-136 (what dissolved it); `bws_try_run_attempts()` PHPDoc + `tools/test/try-slot-loop-test.php` |
| FW-108 | deprecated-tags.php: split the public API, declare the migration order | Closed 2026-10-22. (b), the migration order, shipped as `tools/test/migration-order-test.php` (`850fbd6`). (a) closed by withdrawing the public contract rather than relocating it: `bws_register_modifier_root_migrations()` is no longer supported integration surface (CHANGELOG 1.22.0), and retiring the function itself is FW-174. The lazy-registration idea the plan floated for (a) is FW-175. (c) moved to FW-38. | CHANGELOG 1.22.0 Removed; `tools/test/migration-order-test.php`; `.scratch/plans/architecture-review-2026-08.md` §FW-108 |
| FW-109 | The slot seam answers through three channels | Merged into FW-120 2026-11-23, with no work of its own left. No live defect: the three callers that skip the limit write-back (both previews, `{{table}}`'s column walk) read no `limit`. Reshaping `bws_fold_slot_chain_options()`'s interface alone would touch the most guarded seam for a tidier signature; FW-120's copy-on-select rewrites the carry rules behind it, and the interface fix is now stated in FW-120's Open. The docblock's stale "render callers pass nothing" clause was corrected on the way | FW-120; `.scratch/plans/architecture-review-2026-08.md` §FW-109 |
| FW-112 | Dead option-builder surface, kept alive by its own tests | Deleted in 9c57e5d (no CHANGELOG entry, no behavior change): `bws_slot_qualify_show_if()` and `slot-qualify-show-if-test.php` are gone, and the two slot builders became row-only helpers, `bws_build_slot_src_rows()` / `bws_build_slot_read_rows()`. Every tag's registered options are byte-identical before and after (77 tags dumped), and the stale "join's shipped registration reads it" comment went with the helper it sat on | `base-shared.php`; `slot-options-build-test.php` |
| FW-113 | Kind dispatch that duplicates the ambient-analog seam without using it | Merged into FW-3 2026-11-23, with no work of its own left. Of three sites, `make_modifier_callback()` went with FW-129; the `user` carve-out in `bws_base_ambient_analog()` is deliberate and dissolves with FW-47; the last, the datetime resolve seam's `link_type` branch, goes or stays with FW-3's field-object-formats decision and is now stated in FW-3's Open | FW-3; `.scratch/plans/architecture-review-2026-08.md` §FW-113 |
| FW-116 | `bws_base_ambient_analog()`'s empty-triple-vs-null contract was a per-tag carve-out, not a rule | Shipped 2026-11-23, 1.26.0. An ambient claim is now terminal for every tag and the caller's tail states the fallback: the image `query_context` carve-out is deleted (the image shell and the user kind's own core already state it) and `{{content}}`'s empty claim states `bws_base_stated_fallback()` instead of falling through. The structural `''`-to-`null` flip first proposed was rejected, because it hands an entity-less base to a falsy-id post read, the leak the `query_context` kind exists to stop. Measured by a before/after `render-tag` sweep (22 tags, 8 contexts, 176 cells): everything matched except `{{content use:excerpt\|fallback:X}}` on the date archive, search, latest-posts home and an empty term archive, which printed nothing before because `bws_post_excerpt_core()` emits no fallback and now prints it (CHANGELOG, Fixed). Pinned by the visible row C-C2.7 on the query-context element and `context-test-matrix.md` C-C2.7.1 to C-C2.7.8 (seven page snapshots; the no-description term archive is `render-tag` only). Page snapshots and the pure harnesses unchanged | `bws_base_ambient_analog()` PHPDoc (owns the rule); the census guard in `traversal-pipeline-test.php` (after §V7: every kind but `term` claims image, `user` through its own row) |
| FW-119 | `seed.php` attachment-metadata regeneration ignores the file's actual date | Fixed 2026-11-27 (`c21c0c4`): a reused attachment keeps its own file, so a reseed no longer points its metadata at the current month's upload folder. Measured 2026-11-30: an attachment moved to an older month stayed there through a reseed. A failed image write now stops the seed. Test fixtures only, no CHANGELOG entry | `tools/fixtures/core-structures/seed.php` |
| FW-121 | "inherit" names the sibling relation everywhere it ships, and the parent relation needs the word | Shipped 1.20.0 (2026-09-15) — renamed the SIBLING carry (three user-facing strings, four identifiers, the `'inherit'` skip-reason token, ~140 sibling-axis sites across ~15 files, ~27 live-doc sites) from `inherit` to **carries over**, freeing `inherit` for FW-53's future `src(inherit)` PARENT relation. Landed STANDALONE and FIRST, ahead of `src(inherit)`. Fixture row labels + page-snapshot baseline split into a second commit so the rename's own snapshot diff stayed empty; a code-review pass then caught and fixed five missed sites plus a broken array alignment | CHANGELOG 1.20.0; commits `d6b29ec`, `8c81529`, `4eac93b`; `.scratch/plans/table-tag.md` §H |
| FW-125 | Consume GB 2.4's dynamic-data trust model at the surfaces GB cannot reach | Shipped 1.19.2 (2026-09-10): one seam asks GenerateBlocks whether the current user may author dynamic data (`bws_gb_user_can_author_dynamic_data()`, with the key-scoped `bws_gb_option_allowed_for_current_user()` beside it), and two per-user gates ride it: a site option value no longer resolves in the editor preview for a user who cannot author dynamic data, and the field-key picker's data is no longer sent to one. The untrusted-user REST fixture both gates still lack went to FW-127. The item left the tracker in `274be94` without a ledger row; this row was added 2026-09-23 | CHANGELOG 1.19.2 §Security; `includes/helpers/gb-trust-boundary.php` PHPDoc; ADR 0008; `docs/design-history/dynamic-data-trust-predicate.md` (the build record); `verify.php`'s GB-trust-model section |
| FW-126 | Two uncalled 1.2.0 thin wrappers over `ContentProcessor` in `content-helpers.php` | Deleted by FW-151 (1.22.0) with the other uncalled content wrappers; `post-content-processing-reference.md`'s drift resolved toward the code. No CHANGELOG entry: never called, never part of the documented integration surface | FW-151; `docs/post-content-processing-reference.md` §Public API summary |
| FW-129 | Remove the context-modifier registration option entirely | Shipped in two steps. 1.21.0 unregistered the `term_*` family with its settings toggle and activation seed, and stubbed `TagTemplateRegistry::register_modifier()`; the removal gate (zero `term_*` in any scan channel, on every site under the owner's control) rests on an owner attestation, not an artifact. Release 1.22.0 (CHANGELOG 1.22.0) deleted the stub and everything only it kept alive: `make_modifier_callback()`, the `term_fn`/`post_fn` descriptor keys and the per-entity cores and dispatchers only they reached, `bws_filter_site_from_src()`, and the term-modifier branches of the editor preview. `register_modifier_template()` stays as an `@internal` method, since it mints the plugin's own `try_` tags; `plugin-integration.md` §Retired integration routes records both. The `term_*` converter entries outlive the family, and retiring them is FW-150 | CHANGELOG 1.21.0 + 1.22.0; `docs/plugin-integration.md` §1 (the replacement route); `docs/deprecated-tags-options.md` §The `term_` modifier family; `tools/test/control-order-test.php` §C3 |
| FW-130 | An ownership opt-in converted foreign wire without translating its option values | Closed in 1.20.0 (2026-09-15) — reframed in the grilling from KEY-level to VALUE-level: an option key can be one of ours while its value belongs to whoever consumes it, which is why the ownership guard's key-only `unknown_options` check passed the offending wire. Fixed with one `bws_map_gb_link_option()` call in `bws_modifier_base_options()` — a `transform_callback` bypasses `run_transform()`'s `gb_link_remap` step and so owns its own normalization, the same reason `bws_nxm_migrate_chain()` calls it too. Guard signature deliberately left keys-only; the general value-level report went to FW-128 as a third consumer. No CHANGELOG entry — the defect and its fix both fall inside the unreleased 1.20.0 window | `bws_map_gb_link_option()` PHPDoc (owns the value axis); `tools/test/modifier-base-migration-test.php` §V1.12–V1.13; residue tracked at FW-128 |
| FW-133 | Core-structures' half of the env's blueprint composition checks (env FW-27) | Done 2026-11-30: `snapshot-check.sh` for core-structures, `composes_on` declared `null` in its manifest, the consumer table completed, and a page baseline a clean seed reproduces (blueprint v54). Measured by the env: two `--isolation` runs, each from the emptied starting point, passed 29 of 29 pages in all 6 scopes. A page check on a long-lived `testbed` is not part of the acceptance, because it differs on content this blueprint does not own. The runs compare core-structures' pages only; no other blueprint in the family had a snapshot check | `tools/fixtures/core-structures/snapshot-check.sh`; `docs/testbed.md`; the env's FW-27; `docs/design-history/fixture-testbed.md` |
| FW-135 | Per-item link wrapping for `try_` slots | Dissolved by FW-136 before release rather than fixed: a `try_` attempt resolves through the base resolve seam now, so a fanning one rides `bws_collect_value_list()` and inherits the per-item wrap every base list arm already had. The emit this row was written against no longer exists, and the identity question it held open was never answered, because the reshaped bounded read a standalone fix needed was never built. Observable on the four families that register link options (`text`, `title`, `datetime_single`, `datetime_range`), each measured byte-identical to its base twin; the other five register no link options and could never be half-done on this axis. The author-facing disclosure added 2026-09-22 (the URL Meta/Option Field Key help text, `docs/tag-reference.md`'s `linkKey` row and `linkTo` prose) is retired with it and never reached a release | FW-136 (what dissolved it); CHANGELOG 1.21.0's per-item-link entry, unqualified; `bws_collect_value_list()` PHPDoc (the enforcing site); `/matrix-links/` rows LK.5–LK.10 with `tools/test/fold-test-matrix.md` §F9b.4b–F9b.4e |
| FW-136 | `try_` is a second renderer, not a configuration of the base one | Shipped 1.21.0: the ~350-line closure in `generate_base_try_tags()` is gone, and a `try_` tag is now a loop over its BASE tag's own resolve seam, first non-empty attempt wins. The walk is `bws_try_run_attempts()`, taking the family's seam as a callable, so it is harnessed without WordPress for the first time; each of the nine `supports_try` templates names its seam with a `resolve_fn` descriptor key, the one key a `try_` tag now requires. Deleted with the closure: the arm table and its harness, `bws_try_join_items()`, every `try_*_fn` descriptor key (the per-entity cores themselves stay, and the base tags still call them). Output moved only where designed to, on the four families that register link options, where a fanning attempt with `linkTo` now anchors each value against its own entity, which dissolved FW-135; the other five moved nothing, measured by a before/after render sweep per family. `try_query_fn` dissolved with no FW-9 gap owed. FW-107 dissolved with it. The release gate re-ran all 23 snapshot pages clean, and every baseline line the branch moved traces to the commit that explains it. No CHANGELOG entry of its own (a refactor inside one unreleased version, net delta zero) | `docs/design-history/try-base-renderer-merge.md` (the build record, committed whole when its last ticket passed); `bws_try_run_attempts()` PHPDoc + `tools/test/try-slot-loop-test.php`; `docs/update-triggers.md` §`try_` slot LOOP change; `/matrix-links/` rows LK.5–LK.10 |
| FW-141 | Fixed-text read, author-entered text as a tag's output | Shipped 1.21.0 (2026-09-30, [PR #142](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/142)): a `fixed` read whose value is the text the author types, `fixed:Varsity` on a base tag and `fixed(Varsity)` in a slot, joining FW-142's token→mode map as one row so no `use` is written beside it. Reach: `{{text}}`, `{{email}}`, `{{phone}}`, `{{join}}` slots and `try_text` / `try_email` / `try_phone` attempts; email and phone gained a `use` axis, and each `try_email` / `try_phone` attempt its own read, with unmigrated flat slots still rendering under their own era. Emits once per resolved source, empty when nothing resolves, finished as that family's `fallback` is. `{{table}}` stays out until its columns move to the shared read option (FW-53) | CHANGELOG 1.21.0; [PR #142](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/142); `CONTEXT.md` I2; `docs/tag-reference.md` (`fixed` rows); `docs/editor-tag-previews.md`; `docs/design-history/fixed-read.md` |
| FW-142 | Omit a redundant `use` on base tags when the field token already says the read | Shipped 1.21.0 (2026-09-25, [PR #141](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/141)): a general read rule, absent `use` plus a non-empty field token = that token's mode (one map row today, `key → key`; explicit `use` always wins), owned by one PHP helper every `use`-branching read site and the preview route through. The editor wraps GB's `use` select to show the derived mode, writes `use` only when the tokens would not imply it, deletes a mode's field token when `use` leaves it, and normalizes stored redundant wire on open, with no converter entry since old and new wire render identically. Live change on `{{content}}` only: `{{content key:bio}}` now reads the field. `{{image}}`'s default flip split out to FW-143 | CHANGELOG 1.21.0; `bws_use_effective()` PHPDoc (the axis); `tools/test/use-stripped-default-test.php`, `tools/test/editor-filter-chain-test.js`; `tools/test/content-test-matrix.md` §CT8 on `/matrix-content/`; `docs/design-history/implied-use-read.md` (the build spec, committed whole after merge) |
| FW-144 | `{{content}}` paragraph formatting differs by source | Shipped 1.24.0 (PR #155): `{{content}}` and `{{try_content}}` always print block-level markup. A non-empty value with no block-level tag is wrapped by `wpautop` at the exit of `bws_base_content_resolve_value()`; one with any block tag is left as the source gave it (measured: `wpautop` adds a `<br />` inside formatted paragraphs). The author bio arrived bare and is wrapped too. `bws_markup_has_block_level_tag()` owns the inline list FW-156's strip shares | CHANGELOG (1.25.0); `tag-reference.md` §Output shape; `tools/test/content-test-matrix.md` §CT9; `tools/test/content-block-markup-test.php` |
| FW-145 | Fixture rows read a taxonomy that belonged to a co-resident plugin | Fixed 2026-10-29 (blueprint v38): the blueprint owns an `access_tier` taxonomy and one `All Users` term on jane, tom and `matrix-post-meta`, and the rows read it. The cause, measured: the taxonomy they had read no longer existed, so a `terms` step on it returned nothing. That moved three rows in the 2026-09-29 capture and dropped fifteen more from the snapshots, because a row that renders empty is omitted from the page. The re-capture brought all eighteen back, each printing the value its own label states, and moved no existing line. The dead term stamp in `seed.php` was removed (the snapshots hold without it) | `tools/fixtures/core-structures/README.md`; `env-versions.php` history |
| FW-146 | A shared reference repo for what several of our projects re-implement or re-discover | Closed 2026-11-30 (user): the private reference repo exists and owns its own development, so its remaining tasks are tracked there, not here. No CHANGELOG entry, nothing in the plugin changed | the private bws-reference repo (its `docs/future-work.md`; the datetime rules are its FW-3) |
| FW-151 | Functions nothing in the plugin calls | Shipped in 1.22.0 (CHANGELOG 1.22.0): 22 uncalled `bws_` functions deleted, no shims, after a caller census of every known site found no external caller. Seven were documented for integrating plugins and are named in the CHANGELOG with replacements; the rest were leftovers of FW-136, 14bd054's deprecated-tag removal and the `ContentProcessor` move. `try-fixed-dispatch-test.php` went with the dispatchers it tested. Kept on purpose: `bws_fold_grammar_validate()` (test-only by design) and the two deprecation-warning helpers, now FW-153's candidate starting points. Closed FW-126 | CHANGELOG 1.22.0 §Removed; FW-153 |
| FW-156 | Render dynamic tags inside core blocks | Shipped 1.24.0 (PR #156): opt-in per block type, off until a type is enabled from the settings page (a filterable table of every registered block, saved as a flat list of block names) or through `bws_dynamic_tags_core_blocks`. An enabled type joins GB's allowlist and gets GB's loop keys added to its `uses_context` by one late `init` pass (measured to reach the block at render), so a tag inside a loop reads the row, not the page. A classified set is guarded at render by what each block holds (inline text, preformatted text, a link, other blocks, any content; a plugin can declare a kind for a block it enables): `{{table}}` prints nothing in a text-holding or link block, `{{content}}` is cut to inline text (nothing at all in a link block such as Button), and a tag that would print a link prints the bare value in a link block. The kinds' follow-ups are FW-181 to FW-183. An advisory survey counts tags per block type across post content and block widgets, with one confirmation at Save. GB's blanking of a block whose required tag is empty and its restricted-user save gate stay GB's behavior, documented beside the setting; the gate's scope is pinned as `verify.php` P2c. The editor does nothing new for a hand-typed tag (FW-154) | CHANGELOG (1.25.0); `tag-reference.md` §Tags in core blocks; `plugin-integration.md` §7; `tools/test/core-block-test-matrix.md`; decision record `docs/design-history/core-block-tags.md` |
| FW-159 | `{{table}}` borders | Shipped with FW-53 (1.22.0), folded into v1 rather than following it: `border` touches only the lines it names and `borderRadius` rounds the table's outer corners (rules: `bws_table_border_lines()` PHPDoc). Measured in Chrome 155 and Firefox 149, then 2026-10-20 in Chromium 156, Firefox 157 and WebKit 27.2 (Playwright) with no difference in any used border width and no fill painted outside a rounded corner; Apple Safari itself unmeasured; the screen-reader pass is FW-172 | `tag-reference.md`; `bws_table_border_parse()` / `bws_table_border_lines()` PHPDoc; `table-test-matrix.md` TP15-TP23; decision record `docs/design-history/table-tag.md` §REOPENED 2026-10-20 |
| FW-174 | Stop `bws_register_modifier_root_migrations()` enumerating templates | Shipped 1.26.0. The generator takes the template KEYS from its caller instead of reading the registered template list: signature `( $prefix, $root, array $keys, array $args = array() )`, the enumeration and its `_doing_it_wrong()` branch gone, the never-overwrite guard kept. The bootstrap passes the new `BWS_TERM_FAMILY_TEMPLATE_KEYS`, the nine tags the family shipped. The registered list had moved since the family was removed, in both directions: FW-81's `datetime` template minted a `term_datetime` entry for a tag that never existed (measured 2026-11-23, and it would have been listed under Retired from the next release), and retiring FW-81's hidden `datetime_single` / `datetime_range` templates would have dropped the entries that convert stored `term_datetime_single` / `_range`. `control-order-test.php` §C3 holds the constant equal to the nine names written out and asserts `term_datetime` absent. No CHANGELOG entry: the phantom entry never shipped and the function is internal. FW-150 deletes the function | `bws_register_modifier_root_migrations()` and `BWS_TERM_FAMILY_TEMPLATE_KEYS` PHPDoc; `tools/test/control-order-test.php` §C3; `tools/test/modifier-base-migration-test.php` §V5 |
| FW-175 | Register the option-migration entries only where something reads them | Closed 2026-11-23 as measured and not worth building. The whole entry-registration pass (N×M, early, option, `term`, datetime-legacy) costs 0.225 ms median (0.244 p90) and 186,104 B per request, against a 548 ms uncached home page and a 21.4 MB peak (0.8%; 256 MB `memory_limit`), measured on the testbed: time in the wpcli container over 40 reflection-reset re-registrations, memory in the lsphp worker by a shutdown re-registration over 20 uncached requests per page. Caveats: both time a re-registration, not the first one (the opcode cost of `deprecated-tags.php` is opcache's, shared, and unmeasured). The PHP readers are admin, AJAX, cron and CLI only; front end, REST and the editor's mount rewrites (JS twins) never read the entries. Lazy loading would have bought that 0.2 ms with a first-read loading path against the one registration site `migration-order-test.php` reads | this row |
| FW-176 | Delete the source-contract methods nothing reads | Removed in 1.23.0: the ten `SourceInterface` methods no code called, their `AbstractSource` defaults, and every in-tree override. No shim: an external override of a removed method is a harmless extra method, and only a call to one that is not overridden breaks. Deleting site-views' `ViewSource` overrides is that repo's own follow-up | CHANGELOG (1.23.0) Removed; `docs/plugin-integration.md` §2 |
| FW-178 | The `try_` family hides instead of unregistering | Shipped 1.26.0 ([PR #171](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/171)). With the multi-attempt setting off every `try_` tag registers hidden, so stored tags keep rendering; a `try_` tag takes a name another plugin holds and reports it, as base tags do; the `yielded` collision outcome is removed. The settings screen shows no "hidden" marker for a live `try_` tag, because only deprecated and retired rows draw one | CHANGELOG (1.26.0); `bws_gb_register_tag()` PHPDoc; `docs/tag-reference.md` §Modifier group toggles; build record `docs/design-history/try-hide-fw178.md` |
| FW-179 | Pin the `matrix-products` page against other fixture sets' products | Fixed 2026-10-29: a `pre_get_posts` hook in the fixture mu-plugin (`bws_fixture_core_structures_scope_product_loops`, `schema.php`) restricts every secondary product query on `/matrix-products/` to the manifest's own products by slug, so both loops (QLP1, QLP2) still run and are still covered and only their population is pinned. Chosen over keeping other sets off the testbed or re-capturing per change because it is the archive's own answer (`?bwsfx_scope=core`) applied where the page, not a query string, is the scope. Measured: with eight `cof-*` products present the page matched the committed baseline unchanged, 28 of 28 pages | `docs/testbed.md` §Page snapshots |
| FW-184 | Descriptions for every tag, and syntax hints for GeneratePress AI | Merged 2026-11-05 ([PR #161](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/161)), released in 1.25.0. All 21 tags (12 base, 9 `try_`) register a plain description that GeneratePress AI's sanitizer leaves unchanged and that arrives unchanged over an MCP STDIO round trip; with GeneratePress AI active, 26 options on 13 tags carry an `aiSyntax` hint (6,651 bytes of a roughly 15 KB budget), and inactive no definition carries one and the registry differs from the previous build by the 21 `description` keys alone. Left unhinted: `join` (waits on FW-120), the two `datetime` tags, `call`, `try_email`, `try_phone`. Not tracked: our own MCP tool, the next channel if the hints prove too thin in use (prototype measured, works; facts in the shared reference's GeneratePress AI file, prototype in `.scratch/archive/gpai-exposure/probes/gpai-proto-*`) | CHANGELOG (1.25.0); [PR #161](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/161); `tools/test/tag-description-test.php`, `tools/test/ai-syntax-hint-test.php`; `includes/helpers/ai-syntax-hints.php` PHPDoc; `docs/update-triggers.md` §AI-SYNTAX HINT change; the live-registry and MCP-wire re-measurement for a GeneratePress AI update: `tools/debug/gpai-exposure-check.php`, `tools/debug/gpai-mcp-roundtrip.sh`; spec and tickets archived in `.scratch/archive/gpai-exposure/` |
| FW-186 | Slots repeat their fold config; send it once per tag | Committed 2026-11-05, released in 1.25.0. Slot A carries `fold`, each later slot a `foldFrom` pointer, which took our option data from 307 KB to 102 KB and the `fold` on non-lead slots from 204 KB to 0 bytes (measured with `tools/debug/registry-payload-bloat.php`). The gain is AI tokens: gzipped, the list was already only 14.7 KB and is now 9.8 KB. A table shared across tags (estimated from sub-key sizes, not built: about 50 KB of the remaining 66 KB) was declined: `allOptions` is per-tag, so the editor would need a global, which is most of the work of FW-189 for less saving, and an AI client would need the table in the payload to follow it | CHANGELOG (1.25.0); FW-189 |
| FW-191 | Whether a stated fallback is link-wrapped depended on which code path emitted it | Shipped 1.26.0. One rule for every tag that takes `linkTo`: the stated fallback links to the entity the tag read when its reads reduce to exactly one linkable entity, and prints plain for none, repeater rows, or two or more. `try_` tags reduce over every attempt's reads together, so attempts on different sources print plain. `{{join}}`'s tag-level fallback stays plain, including under any future per-slot linking (FW-120). No toggle | CHANGELOG (1.26.0); `bws_sole_link_identity()` PHPDoc (owns the rule); CONTEXT.md [I12]; `tools/test/traversal-pipeline-test.php` §FW-85; `tools/test/try-slot-loop-test.php` §L9; `tools/test/text-test-matrix.md` §T11 (T11.6 to T11.11); build record: `docs/design-history/fallback-link-wrap-fw191.md` |
| FW-193 | Per-slot reads on `try_datetime` | Shipped 1.26.0 ([PR #168](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/168)). Each `try_datetime` slot carries its own datetime read (field reads, a `+` time join, a range, a verb) in the slot value, in place of one tag-level `key` and `use` shared by every attempt; the tag-level form never shipped | CHANGELOG (1.26.0); `docs/tag-reference.md` (`try_datetime`); `tools/test/datetime-test-matrix.md` §D12, D6.4a to D6.4k, §D13; build record [`design-history/try-datetime-per-slot.md`](design-history/try-datetime-per-slot.md) |
| FW-195 | Where a date-only value is anchored: noon, midnight, or a carried date-only flag | Shipped 1.26.0 ([PR #173](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/173)). A date-only value anchors at its day's first instant in site time, not noon, and the per-side `has_time` flag keeps that anchor off the page: `bws_datetime_side_shows_time()` is the one rule both displays read, so a range pairing a date-only side with a timed one no longer prints `12:00 PM` for the date-only side. Interacts with FW-27, FW-35 and FW-194 (which narrowed the value-shape fallback this item kept to a row with no enclosing-loop entry) | CHANGELOG (1.26.0); `bws_datetime_side_shows_time()` + `bws_parse_combined_date_time()` PHPDoc; `datetime-test-matrix.md` §D14; build record `docs/design-history/fw195-date-only-anchor.md` |
| FW-194 | A query-loop repeater row is a source the per-source reader cannot serve | Shipped 1.26.0 ([PR #174](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/174)). While GB Pro renders a `post_meta` or `option` repeater loop, the plugin records the loop's repeater, parent and offset (`includes/helpers/enclosing-loops.php`, on `generateblocks_looper_render_loop_items` at 9 and 11), and a bare tag in a row reads a `meta_row` source carrying the provenance a `rows` chain row carries, through each family's row arm (`bws_base_reads_rows()`). A loop-row date parses and prints in its field's return format. Removed: `bws_read_field()`'s repeater-row branch, datetime's value-read exception (FW-3 D5), and `bws_resolve_acf_object_id()`; `bws_loop_item_is_post_or_row()` became `bws_loop_item_is_post()`. FW-195's value-shape date-only guess remains only for a row with no enclosing-loop entry. The `src:rows` content fallback question it surfaced is FW-196 | Build record [`design-history/fw194-loop-row-source.md`](design-history/fw194-loop-row-source.md) |
| FW-196 | `{{content}}` ignores a stated fallback when a `rows` chain finds nothing | Closed 2026-12-11 (#192). `{{content}}` states the fallback on every empty read, rows included, at its resolve seam (`bws_base_content_resolve_value()`). The same change closed the `use:excerpt` fallback gap tracked under FW-199 | Changelog `[Unreleased]` |
| FW-197 | A specific image as the primary source: the `media,<ID>` root | Shipped 1.26.0 ([PR #178](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/178)). `media,<ID>` is a declaring chain root on the root-argument seam FW-39 built (`Sources\Media`): it resolves a post-kind item, refuses a non-attachment id, a bare `media` and any step after it on every tag, and the image tags read the item itself (an image attachment renders itself, a non-image one its own thumbnail, else the fallback; `use` and `key` are ignored). The source contract gained an offering-families method, so the editor offers Specific Media Item on `{{image}}` and `try_image` only, picks the item through `bws-media-picker`, hides the `use`/`key` group under it and strips the stored pair on a switch. The image fallback takes `media,<ID>` too; a bare id and a URL keep rendering forever and the Migration Tool rewrites them (an unresolvable URL is reported as skipped). Found on the way: a media-rooted `try_image` slot was skipped by the per-slot key gate. Left open: a slot reading `src(same)` over a media root still draws its Field group (a known edge), and attachment meta on the image tags is FW-198 | CHANGELOG (1.26.0); `docs/design-history/media-root.md`; `Sources\Media` PHPDoc; `media-root-test.php`, `media-fallback-test.php`, `media-fallback-migration-test.php`; `tools/test/media-root-test-matrix.md` |
| FW-201 | Literal text in a datetime format is read as date codes: a lettered Date/Time Separator, escaped text in a custom Format | Shipped 1.26.0 ([PR #183](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/183)), closing [#181](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/181) and [#182](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/182). One escape-aware reader, `bws_date_format_parts()`, sits under every datetime format helper, so a separator such as ` at ` and a Format's `\a\t` print as text on every path; text touching a part that Return As, the year rule or the midnight rule drops goes with it. The separator is escaped in memory only, so no stored value moved | CHANGELOG (1.26.0); `bws_date_format_remove_codes()` PHPDoc; `datetime-test-matrix.md` §D15; build record `docs/design-history/fw201-format-escapes.md` |
| FW-203 | `refs` through Taxonomy and User fields reaches terms and users | Closed 2026-12-22, in 1.28.0 ([PR #218](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/218)). A `refs` step states the kind it lands on in a qualifier on its name, `refs(terms),person` or `refs(users),reviewer`, and the field's definition only confirms it: a definition that agrees reads, no definition or a type that names no kind trusts the statement, and a definition naming another kind reads nothing. A step stating nothing still lands on posts, so no stored tag changed. The picker writes the qualifier, the Limit label names what the step produces, a stated kind that disagrees with a field the editor can see gets a warning with a one-click fix, and a Reference/Relational Type group opens the `refs` pickers. Users are read by `{{title}}`, `{{text}}`, `{{content}}`, and `{{image}}` only (`{{email}}` and `{{phone}}` read a user meta key). Left unmeasured: Load Terms on a term, user, or options-page field, a keyboard and screen-reader pass over the grouped Type select, and the phone-sized layout. The preview cannot flag a disagreeing kind (FW-223) | CHANGELOG `[1.28.0]`; `bws_pipeline_refs_target_kind()` PHPDoc; `docs/tag-reference.md`; `docs/editor-controls.md` §The `refs` step's kind qualifier is written by the picker; `fold-test-matrix.md` §F28 and §F29; build record `docs/design-history/fw203-refs-term-user-kinds.md` |
| FW-204 | A nested repeater row cannot find its own field definitions | Shipped 1.27.0: each repeater row carries its sub-fields' definitions as `fields`, handed down by the `rows` step and, for a query loop's repeater row, by the loop entry; Flexible Content rows take their own layout's. The four provenance keys, and `bws_acf_parent_object_id()` with them, are gone. A nested query loop is FW-207 | CHANGELOG (1.27.0); `bws_pipeline_row_fields()` PHPDoc; `fold-test-matrix.md` §F23 |
| FW-207 | A nested GB Pro repeater loop's row finds no field definitions | Closed 2026-12-15, in 1.28.0. A dot-path repeater name is walked through the field definitions when the loop is recorded, so its rows carry `fields`. Only a path GB Pro loops as written is answered (an index of 1 or more, a repeater inside a group); an index of 0 (GB Pro loops the outer repeater), an unindexed repeater, a name that is not a sub-field, a trailing index and a Flexible Content field in the path are not, and an index past the last row is not checked. Flexible Content and clone fields in a path are not planned | CHANGELOG `[1.28.0]`; `bws_pipeline_walk_definition()` and `bws_loop_row_fields()` PHPDoc; `loop-test-matrix.md` §LR7 to §LR9; `docs/design-history/fw207-dot-path-loop-definitions.md` |
| FW-209 | The release build checks neither the version nor the tests | Closed 2026-12-10, tooling only. The release workflow refuses a tag that disagrees with the plugin header, `BWS_DYNAMIC_TAGS_VERSION`, `Stable tag`, or the README version. It also refuses a release with no dated CHANGELOG section that has text under it, and it runs the full test suite before building the zip. The release body is the CHANGELOG section. A tag can be rebuilt by hand | commits `828ed01f`, `4a5f2bba`; `.github/workflows/release.yml`; `scripts/check-release.sh`; `tools/test/release-version-test.php` |
| FW-215 | Check that removing a slot changes nothing else | Closed 2026-12-08, test-only: a removal pass and an updater pass, the latter with the fold matrix's §F1 pairs as fixed cases. The removal pass filed #206, #207, and #208, fixed with #209. Left unmeasured: whether the base tags' own update (`bws_fold_migrate_base_src()`) needs a third pass | `tools/test/slot-removal-test.php`, `tools/test/slot-update-test.php`; build records: `docs/design-history/slot-removal-harness.md`, `docs/design-history/slot-update-harness.md` |
| FW-216 | Run the test matrices instead of reading them | Closed 2026-12-08, test-only: the fold matrix's Legacy/Migrated tables are held to the converter, and every matrix row needs a visible block or a stated exemption (the tolerated gaps are FW-219). A runner that renders rows stays rejected. Left unchecked: rows a 2026-12-07 run found differing on the previous release too (F10.6b, F18.1b, F18.2b, F14.2, M3.4b, and several M12 and M15 row counts) | `tools/test/matrix-coverage-test.php`, `tools/test/migrate-string-test.php`; build record: `docs/design-history/matrix-runner.md` |
| FW-220 | A coding-standards file for the review agent | Closed 2026-12-09: one root file that indexes each rule's owner, writes out the judgement checks no harness can run, and lists what a reviewer has flagged wrongly. The code-comment rule moved into it from `CLAUDE.md`; the review-shaped rules that lived only in private memory moved with it. The issue-tracker skill config does not name it, because the review skill finds the file by name | `CODING_STANDARDS.md`; the `CLAUDE.md` ownership row |
| #21 | Editor preview: resolve-then-label | Closed 2026-05-19 (commit 9f4fa96), shipped v1.6.2 | Resolve-then-label on all base/modifier/try/datetime callbacks; CHANGELOG v1.6.2 |
| #26 | Derive try_ slot option DEFS from base builders | Closed 2026-06-26 | `bws_build_slot_traversal_options`; option-DEFINITION derivation only, never the resolve loop |
| C1 (#2) | Consolidate field extraction logic | Closed 2026-05-01, shipped v1.6.0 | `bws_read_field()`/`bws_read_term_field()` in `content-helpers.php`; CHANGELOG v1.6.0 |
| C4 (#3) | Extract post-content rendering pipeline | Closed 2026-06-01, shipped v1.8.0 | `ContentProcessor`; `bws_render_block_content()`; CHANGELOG v1.8.0 + `docs/post-content-processing-reference.md` |
| Traversal pipeline Phase 1 | Ambient-context source factory + term-kind base tags | Shipped 1.14.0 | CHANGELOG 1.14.0; `docs/design-history/traversal-pipeline.md` (later phases = FW-3/4/5/7/8) |

## Maintenance

- New non-bug idea → add a `#### FW-N` heading block with the next unused id — **(highest id in the live trackers ∪ highest id in Retired IDs) + 1**; never reuse a retired id + put detail in its home (plan file / issue / memory). Don't let an item exist *only* in a hidden file with no tracker item. Avoid one GH issue per speculative enhancement.
- **Build starts** (branch + committed work) → say so in `Progress:`, naming the branch or commit that owns the real state. The item stays in its section. Do NOT record phase/commit/remaining-tasks in the item; that state stays in the branch / plan / unreleased CHANGELOG (the FW-52 staleness rule).
- Item ships (or is cut/merged) → delete its heading block once CHANGELOG records it, **and append a line to the Closed/Retired table** (id + outcome + where it landed). Its `FW-N` retires — do not reassign it. Update any surviving item that referenced it (`row:FW-N` → satisfied gate can be dropped; `Interacts with` id removed, or kept and marked `(closed; …)` when what it says about the surviving item still matters).
- Blocker clears or a new interaction surfaces → update the `Blocked by:` / `Interacts with:` line; that's the point of those lines. Certainty (concept → planned) is read from the detail home, not tracked here. **Lifecycle** is two-valued (live item → Closed / Retired); a live build is said in `Progress:`.
- **An item may carry a COUNT only when the count IS the deliverable.** An *inventory* count is a worklist the item exists to hand over — FW-76's per-file citation tallies; you re-run the grep anyway, so a stale figure costs a re-count and nothing else. An *argument* count is evidence for a claim the item is making ("40 of 74 items sit in one section, so the split has failed"), and it decays into a false statement that still reads as current — the same failure as the phase / percent-done lines the preamble bans, wearing different clothes. Strip the second kind. **Date-stamping does not rescue it:** both of the two counts FW-77 once carried were stamped, and both were read as current anyway.
