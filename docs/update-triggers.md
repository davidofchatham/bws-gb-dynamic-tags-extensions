# Update triggers

One section per code change that obliges a documentation update, a test run, or both.
**`CLAUDE.md` §Update triggers is the index** — it carries every trigger with the harnesses
to run, and links here for the rules that make those harnesses meaningful. A trigger appears
at full length in exactly one of the two places; this page is never a second index. Where the
index says *see detail* instead of naming a harness, there is no harness to name: the trigger's
verification is a procedure, and this page has it.

Nothing here is optional reading once its trigger fires. A harness name tells you what to
execute; the section tells you what the run does and does not prove, which is usually where
the defect is. Per `CLAUDE.md` §Documentation ownership these sections state a rule's
CONSEQUENCE and point at the enforcing site for its AXIS — where the two disagree, the
enforcing site wins.

Triggers with nothing to say beyond "update that doc" stay inline in the `CLAUDE.md` index
and have no section here.

## Field-discovery change

**Trigger (moved from the `CLAUDE.md` table row):** Field-discovery change (`includes/rest/field-discovery.php` transforms, `assets/js/field-combo-control.js`, the enqueue/inline block, a flip of any option to/from `bws-field-combo`, or either half of the root-argument narrowing — the `scope` slug on `bws_entity_lookup_term_row()` / `bws_entity_lookup_post_row()`, and the `window.bwsRootArgKinds` inline; also the Location-filter PRESET and the two inlines it rides — `window.bwsChainKinds` off `bws_fold_wire_vocabulary()`, and `predecessorContext()` in `slot-fold-control.js`, the seam a chain step hands its successor's picker through)

**Run:** `field-discovery-test.php`, `field-combo-control-test.js`, `entity-lookup-test.php`, `slot-fold-repeater-test.js`, `slot-fold-picker-seam-test.js`, `field-selector-test-matrix.md`

**Fires on:** Field-discovery change (`includes/rest/field-discovery.php` transforms, `assets/js/field-combo-control.js`, the enqueue/inline block, or a flip of any option to/from `bws-field-combo`) — and, since the root-argument narrowing landed, the two things OUTSIDE discovery that the narrowing rides: the `scope` slug on `bws_entity_lookup_term_row()` / `bws_entity_lookup_post_row()`, and the `window.bwsRootArgKinds` inline the enqueue path emits

run `php tools/test/field-discovery-test.php` (pure discovery logic) + `node tools/test/field-combo-control-test.js` (the control's display layer) + `php tools/test/entity-lookup-test.php` (the `scope` slug the narrowing matches on) + `node tools/test/slot-fold-repeater-test.js` (the fold containers' hand-off of the root argument) + `tools/test/field-selector-test-matrix.md` rows against the testbed editor (see [testbed.md](testbed.md)).

**THE NARROWING SPANS THREE FILES AND NO ONE OF THEM FAILS ALONE.** What decides that a root argument narrows, and what its scope is matched against, is stated at `rootArgFromState()`'s JSDoc and the comment beside it in `assets/js/field-combo-control.js`; what matters here is that the failure is silent. Break any of the three — drop `scope` from an entity row, drop a slug from the map, stop handing the root argument to a step's picker — and the picker silently stops narrowing rather than erroring, which reads exactly like an entity that has no fields of its own. That is why the run above reaches past discovery: the JS harness holds the match rule, `entity-lookup-test.php` holds the slug being a SLUG and not the translated group heading, and `slot-fold-repeater-test.js` holds the hand-off from both fold containers. **What none of them sees is the inline map itself** — it is emitted by the enqueue path from `bws_registered_root_rows()` and has no harness; the matrix's M12 rows are where a missing map shows up.

**THE SAME SHAPE, A SECOND TIME, FOR POST TYPES.** The `refs`-tail narrowing (1.21.0) spans the same three files and fails the same silent way: `bws_field_discovery_ref_post_types()` stamps `ref_types` on each record, `predecessorContext()` hands a `refs` predecessor over as a `src` token, and the picker reads the types back off the record the argument names. Drop the stamp, the hand-off or the read and the picker simply stops narrowing — which looks exactly like a relationship that allows every post type, and IS that for an unrestricted field, so there is no visible difference to notice. `slot-fold-picker-seam-test.js` holds the HAND-OFF itself (the only harness that mounts the real fold control against the real picker — its two neighbours each hold one side and both stay green while the join is broken, which is how `fieldContext()` came to ship a change with no coverage at all), `field-combo-control-test.js` §F16 holds the pool (its list rows read through a Location filter a `refs` tail presets to "Post fields", so the KIND half is readable only off the filter's own OPTIONS — a row asserting the list cannot see it), `field-discovery-test.php` holds the stamp, `slot-fold-repeater-test.js` holds the token LEAVING the fold control against a stubbed picker (which is the half of the hand-off it can see, and why it is not the harness named above), and matrix §M15 is where a broken envelope shows up. **Narrowing NOTHING is a legitimate answer here**, unlike the kind axis: an unrestricted relationship, and a field key discovery never saw, both leave the list at kind `post` on purpose.

**THE JS HARNESS RENDERS THE SHIPPED COMPONENT; IT DOES NOT CALL ITS PRIVATE FUNCTIONS.** The display logic is private to the file's IIFE and stays that way — #94's rule, that a control does not grow a test-shaped seam because a test wants one. It is reached through the two things the file already exposes, `window.bwsFieldComboControl` and the `tagSpecificControls` filter, by rendering against stubbed `wp.element` hooks and reading the option lists out of the returned tree. **What it therefore proves is what an author sees** — which rows appear, in what order, how each reads, what the filters do, which option is selected, and what a pick commits — and what it cannot see is the PHP transforms (`field-discovery-test.php` owns those), the REST round trip, and anything needing a real DOM, all of which stay held by the matrix.

**A HOOK STUB INSTALLED AFTER THE FILE LOADS DOES NOTHING.** The control captures `useState` / `useMemo` / `useEffect` into locals at IIFE time. A harness that stubbed them later would silently exercise the first render only — which, since the envelope arrives on a resolved promise, means an empty field list and a suite that passes on nothing. **The envelope is a SECOND vocabulary channel, not only a field list** (#96): `bws_field_discovery_field_note()` emits the field configuration note as ordered SEGMENTS on each entry, and the chain-step control renders what it is handed — so a note change also runs `node tools/test/slot-fold-repeater-test.js`, and the six cases live in [`docs/editor-controls.md` §Field configuration note](editor-controls.md#field-configuration-note). **Definitions only, never a value read** (V5) is what makes it work in a Pattern with no post in scope; an options-page field takes the NON-bidirectional wording, because ACF resolves bidirectional targets by object type and has no case for options. **A boolean cannot select the sentence** — ACF native accumulates-and-hides on a single-entry post object where ACF Extended replaces-and-discards, so the flavour is carried, and both-enabled takes the native wording

## Format-TOKEN change

**Trigger (moved from the `CLAUDE.md` table row):** Format-TOKEN change (`bws_join_format_substitute` = THE token grammar, its two callers `bws_join_wire_format` (render) and `bws_join_preview_format` (preview), the Format control's help/placeholder, or `bws_migrate_join_format_escape`)

**Run:** `join-template-test.php`, `fold-migration-test.php`, `preview-label-test.php`, `fold-test-matrix.md`

**Fires on:** Format-TOKEN change (`bws_join_format_substitute` = THE token grammar, its two callers `bws_join_wire_format` (render) and `bws_join_preview_format` (preview), the Format control's help/placeholder, or `bws_migrate_join_format_escape`)

run `php tools/test/join-template-test.php` (tokenizer, both alphabets) + `php tools/test/fold-migration-test.php` (§M8 escape) + `php tools/test/preview-label-test.php` (the preview reads both alphabets too) + `tools/test/fold-test-matrix.md` §F1.8b/c + §F14.7b/c. Token spelling (ADR 0004) and the wire-era escape-migration gate are documented on `bws_join_wire_format()` and `bws_migrate_join_format_escape()` in `includes/helpers/join-helpers.php` — read there before touching either.

## Datetime change

**Trigger (moved from the `CLAUDE.md` table row):** Datetime change (any `includes/helpers/datetime-helpers.php` fn, `bws_normalize_datetime_options` or its compat wrappers, the datetime cores/callbacks/option builders, or the datetime preview branch)

**Run:** `datetime-format-test.php`, `datetime-migration-test.php`, `datetime-test-matrix.md`

**Fires on:** Datetime change (any `includes/helpers/datetime-helpers.php` fn, `bws_normalize_datetime_options` or its compat wrappers, the datetime cores/callbacks/option builders, or the datetime preview branch)

run `php tools/test/datetime-format-test.php` (pure formatters + normalizer) + `tools/test/datetime-test-matrix.md` D-rows against the testbed (see [testbed.md](testbed.md)). **A polarity change to `showMidnight`/`showCurrentYear` also moves the MIGRATION** — the normalizer is the modern half of that equivalence, so run `php tools/test/datetime-migration-test.php` too (row below)

## Pre-1.6 DATETIME migration change

**Trigger (moved from the `CLAUDE.md` table row):** Pre-1.6 DATETIME migration change — `MigrationRegistry::apply_datetime_transforms()` / `datetime_legacy_era()`, the `datetime_era_options` on either `type:'option'` datetime entry, or the datetime rename maps in `bws_register_nxm_tag_migrations()`

**Run:** `datetime-migration-test.php`, `datetime-format-test.php`

**Fires on:** Pre-1.6 DATETIME migration change — `MigrationRegistry::apply_datetime_transforms()` / `datetime_legacy_era()`, the `datetime_era_options` on either `type:'option'` datetime entry, or the datetime rename maps in `bws_register_nxm_tag_migrations()`

run `php tools/test/datetime-migration-test.php` (equivalence through the SHIPPED normalizer, both migration doors, incl. the six MUTATION-verified guard shapes pinned by name in the file's docblock) + `php tools/test/datetime-format-test.php` (the modern half it reads through) **+ the end-to-end run on the testbed** — `wp eval-file tools/fixtures/core-structures/verify-datetime-migration.php --url=…/matrix-post-meta/`, which is the only place the converter reads REAL stored content and the rewritten wire RENDERS against a real field read. It needs no reseed (it converts its own throwaway draft) and it CANNOT assert byte-identical before/after the way the modifier→base run does: the pre-1.6 renderers were deleted in the 1.6 consolidation, so the legacy tag has nothing to render with — which is exactly why the harness mirrors that deleted `! empty()` read. The inverted-boolean injection rule and the era-evidence gate (incl. why the era list is narrower than the trigger list) are PHPDoc on `MigrationRegistry::apply_datetime_transforms()` / `datetime_legacy_era()`; the era-list derivation itself is a comment beside `$datetime_era_keys` in `deprecated-tags.php`

## Image `as`/`size` change

**Trigger (moved from the `CLAUDE.md` table row):** Image `as`/`size` change (`bws_parse_as_option`, `bws_get_image_size_options`, the `bws-as-size` control JS, either image migration (`bws_migrate_image_as_size_fold` = the `as`+`size` fold, `bws_migrate_image_as_bare_url` = the bare-`as:url` completion), or the image cores' `as`/size read)

**Run:** `as-size-fold-test.php`, `fw52-order-test-matrix.md`

**Fires on:** Image `as`/`size` change (`bws_parse_as_option`, `bws_get_image_size_options`, the `bws-as-size` control JS, either image migration — the `as`+`size` fold `bws_migrate_image_as_size_fold` or the bare-`as:url` completion `bws_migrate_image_as_bare_url` — or the image cores' `as`/size read)

run `php tools/test/as-size-fold-test.php` (**loads the real `image-helpers.php` + `deprecated-tags.php` since 1.17.0** — the two inline copies it carried are gone) + `tools/test/fw52-order-test-matrix.md` O4 rows against the testbed editor (see [testbed.md](testbed.md)).

**BOTH image migrations are Tag-Converter-ONLY by CONSTRUCTION, and no amount of editor work changes that** — the `size` fold because it must read and clear a GB-private key (`docs/gb-constraints.md` §Reserved keys are destructured…; the O4.6 row is the seeded negative, and this is the same constraint that forced `tax` → `srcTermIn`), the bare-`as:url` completion for a different reason owned by [`editor-controls.md` §Why the image composite does NOT migrate on mount](editor-controls.md). So **do not "add a mount path for as+size the way the slot fold has one"**: scoped and abandoned 2026-08-04 for the fold, and again 2026-08-19 for the completion, which is the one that looks reachable.

What a run of `as-size-fold-test.php` does and does not prove for this trigger:

- §A3/§A4 prove the two entries match a shape **iff** their callbacks move it, shape by shape. They do NOT prove the SCAN prints that — the scanner reads stored content and reports the first matching entry per tag string, which only the O4.7/O4.8 matrix rows reach.
- §A5 proves the entry ORDER and its cascade outcome. Order is decided at the registration in `bws_register_option_migrations()`, which states what it decides; if you reorder those two blocks, §A5 fails by name and O4.8 fails on the testbed.
- Nothing in the harness proves anything about the editor. There is no mount path to test, and the reason that is a finding rather than a gap is the header of the harness itself.

## Invisible per-tag editor control, or its anchor wrapper

**Trigger (moved from the `CLAUDE.md` table row):** Invisible per-tag editor control added/changed, or any change to how one WRAPS its anchor element (`serialization-order-normalizer.js`, `slot-fold-migrate.js`, or a new filter on `generateblocks.editor.tagSpecificControls`)

**Run:** `editor-filter-chain-test.js`

**Fires on:** Invisible per-tag editor control added/changed, or any change to how one WRAPS its anchor element (`serialization-order-normalizer.js`, `slot-fold-migrate.js`, or a new filter on `generateblocks.editor.tagSpecificControls`)

run `node tools/test/editor-filter-chain-test.js` (loads the shipping files against a priority-honouring `wp.hooks` stub and asserts every invisible control still FIRES). Wrapper-keying (`{ key: element.key }`), node-lessness (#68), and which templates lead with a folded slot and why that causes contention → [`docs/editor-controls.md` §Wrapper mechanics](editor-controls.md#wrapper-mechanics--invisible-per-tag-controls). Priority-20 ties break on ENQUEUE order, so the harness loads in enqueue order too. **Verify by MUTATION** (make a wrap keyless, confirm the suite fails): the mechanism check sweeps EVERY anchor, not just the contested one, because a wrap that is load-bearing for nobody today is exactly the one a reachability-only test lets rot. **So the mutation that proves the node-lessness rule is a PRIORITY change, not a `Fragment`→`div` change** — #68 named the latter and it PASSES 99/99, correctly. The check is conservative about a late `Fragment` carrying a null-rendering sibling (it fails, though React would emit no node): nothing static can tell a null-rendering component from any other, and a wrap behind the group wrapper has an unbroken place to go

## Editor preview-CONTEXT change

**Trigger (moved from the `CLAUDE.md` table row):** Editor preview-CONTEXT change — `assets/js/editor-preview-context.js`, or any new filter on `generateblocks.editor.preview.context`

**Run:** `editor-preview-context-test.js`

**Fires on:** `assets/js/editor-preview-context.js`, or any new filter registered on `generateblocks.editor.preview.context`

run `node tools/test/editor-preview-context-test.js`. It is a CENSUS, not a test of one file: every `.js` under `assets/js/` mentioning the hook is discovered by reading the tree (recursively, so a registrar in a subdirectory cannot escape it), loaded against a `wp.hooks` stub, and held to the same rules — so a second callback added later is covered by a case nobody wrote. The stub is a floor, not a guarantee: a registrar that CALLS a `wp` function the stub omits fails the run, while one that merely reads an absent property loads quietly, so extending the stub falls to whoever adds such a file.

**What it proves:** that a callback returns the SAME object for the same input context (the property GB Query Enhancements' term/user query hooks depend on — see [`coresident/gb-query-enhancements.md`](coresident/gb-query-enhancements.md#its-term-and-user-query-hooks-loop-on-a-fresh-preview-context-object)), that a CHANGED context still produces a changed object rather than a frozen first render, that the input is not mutated, and that an absent context neither throws nor destabilizes.

**What it does not prove, and cannot:** that GB still applies the filter during render, or that any consumer still treats the result as a React dependency. Both are foreign facts, version-stamped and dated where they are recorded — [`gb-constraints.md`](gb-constraints.md#the-editor-preview-context-is-filtered-during-render-and-travels-into-consumers-dependency-arrays) for GB's half, [`coresident/gb-query-enhancements.md`](coresident/gb-query-enhancements.md#its-term-and-user-query-hooks-loop-on-a-fresh-preview-context-object) for the consumer's. The harness stays right if they change, because a filter returning a new object for an unchanged input is a defect on its own terms.

**No other instrument here can see this at all.** It is a REFERENCE property: the flagged context is byte-identical either way, every rendered output agrees, and the whole symptom lives in the editor. A green page-snapshot run, a clean replay and every PHP harness say exactly nothing about it — which is why the pin is a JS harness and why the bug shipped in 1.6.0 and survived until 1.19.x.

**Verify by MUTATION:** put the plain `{ ...context, bwsEditorPreview: true }` back and confirm the suite fails (measured 2026-09-04: 4 of 13 checks, including the chain-level one). A caching fix that is not actually caching passes every other check in the file. The absent-context branch takes its own mutation — empty its shared object and the flag check fails alone (1 of 13), because stability and doing the filter's job are separate properties on that path.

## Term-archive criterion change

**Trigger (moved from the `CLAUDE.md` table row):** Term-archive CRITERION change — `bws_wp_is_term_archive()` in `taxonomy-helpers.php` (THE one place we ask whether WP queried a term archive), or a call site moving on or off it (`bws_capture_ambient_signals`'s term arm is the one asker; `bws_read_field` has no term-archive branch)

**Run:** `loop-item-classify-test.php`, `traversal-pipeline-test.php`, `text-test-matrix.md` §T4 against the testbed

**Fires on:** `bws_wp_is_term_archive()` (`includes/helpers/taxonomy-helpers.php`), or a call site moving on or off it. Its one asker is `bws_capture_ambient_signals()`'s term arm (`traversal-pipeline.php`). The field read (`bws_read_field()`) has no term-archive branch, and a term archive reaches a term read only through the factory.

**What the run proves:** `loop-item-classify-test.php` §C8.4 stands on a stubbed term archive and pins that `bws_read_field()` IGNORES it: a falsy id reads nothing. It fails if a term-archive read returns to the field read (measured 2026-10-22: written against the branch while it still existed, it went red). `traversal-pipeline-test.php` does NOT reach the predicate: it hands `bws_resolve_base_source()` pre-built signals, so `bws_capture_ambient_signals()` never runs there and its `is_tax` key is a signal name, not this function. Run it to catch a signature break, not for coverage of the criterion. `text-test-matrix.md` §T4 is the only end-to-end read of a real term archive.

**What NO run here proves — REST.** Nothing in the repo measures REST behavior on this path: §T4 runs through `bws render-tag`, which is CLI, and the pure harnesses stub the predicate outright. The criterion is believed to refuse under a REST render on its own, and that belief is DERIVED FROM CODE SHAPE, not measured.

**Why this is one owner and not two comparisons.** Two askers once held the criterion separately and drifted apart unobserved — one asked whether WP had queried an archive, the other only what the queried object happened to be. Nothing failed, because no instrument compared them. A second inline copy of the predicate is the defect, not a convenience.

## Block-CONTEXT key change

**Trigger (moved from the `CLAUDE.md` table row):** Block-CONTEXT key change — `bws_is_query_loop_setup_phase()` in `content-helpers.php` (the setup-phase guard), or ANY new read of a key off `$instance->context` in shipped PHP

**Run:** `block-context-keys-test.php`

**Fires on:** `bws_is_query_loop_setup_phase()` (`includes/helpers/content-helpers.php`), or ANY new read of a key off `$instance->context` anywhere in shipped PHP

run `php tools/test/block-context-keys-test.php`. Two halves: it drives the setup-phase guard against context shapes captured off a real GB render, and it CENSUSES the tree for every literal `->context['…']` subscript, failing on a key the file has not recorded a provenance for.

**What it proves:** that the guard answers correctly for the query block's own pre-render, the looper's pre-render, a real iteration, a nested inner query's pre-render, and a tag outside any loop — and that no shipped file reads a GB-provided key under a bare spelling.

**The census is the half that matters, and it is a census for a reason.** The defect it exists over (#133) was a guard that read `context['queryId']` where GB provides `generateblocks/queryId`. A misspelled context key is not an error in PHP: `isset()` on the wrong spelling is a legal expression whose answer is indistinguishable from a real negative, so the guard returned `false` for eighteen releases and nothing anywhere noticed. That failure decays by ADDITION — the next wrong key is in a function nobody has written yet — so a per-function test would pin one spelling and miss the class. Adding a row to `$vocabulary` is the intended response to a failure, not a way around it: the row is where the author has to say whether the key is GB's, WP's, or ours, which is what decides its spelling.

**What it does not prove, and cannot:** that GB still provides `generateblocks/queryId`, or still discards a pre-render at all. Both halves are static — fabricated context arrays and source text — so if a future GB renames the key or stops providing it, every assertion passes and the guard is dead again in the original way. That case belongs to the dependency-version trigger; re-drive the probe recorded on #133 when GB moves.

**Verify by MUTATION:** put the bare `queryId` back and confirm the suite fails (measured 2026-09-05: 6 of 11 checks — four in the guard, two in the census). Both halves must fire. A repair that added the namespaced key BESIDE the old one would leave the guard's checks green while the census still failed, which is why the census names the bare spelling specifically rather than only checking for an unrecorded one.

**The page snapshots cannot see this.** The setup render's output is discarded by GB either way, so suppressing it moves no rendered byte — a full 17-page run passed unchanged across the fix (2026-09-05). What the fix removes is invisible to that instrument: wasted `bws_process_post_content()` passes and the footer CSS they queue.

## Serialization-order change

**Trigger (moved from the `CLAUDE.md` table row):** Serialization-order change (`bws_serialization_order_sort` or its map-shaped sibling `bws_serialization_order_sort_map` in `includes/helpers/serialization-order.php`, its JS port `serialization-order-normalizer.js`, or the canonical KEY_MAP/group ranks)

**Run:** `serialization-order-test.php`, `datetime-migration-test.php`, `fw52-order-test-matrix.md`

**Fires on:** Serialization-order change (`bws_serialization_order_sort` or its map-shaped sibling `bws_serialization_order_sort_map` in `includes/helpers/serialization-order.php`, its JS port `serialization-order-normalizer.js`, or the canonical KEY_MAP/group ranks)

run `php tools/test/serialization-order-test.php` (pure sort **+ a JS-port twin block that shells to `node`** via `serialization-order-driver.js` — a missing `node` FAILS) + `php tools/test/datetime-migration-test.php` §D6 + `tools/test/fw52-order-test-matrix.md` O-rows against the testbed editor (see [testbed.md](testbed.md)). The three-readers-must-agree invariant is `CONTEXT.md` I17; the folded-slot-key ranking is `docs/tag-reference.md` §Option order; why slot keys are capitals not digits (and must stay that way) is PHPDoc on `bws_serialization_order_sort()` / `bws_serialization_order_parse_slot()` in `serialization-order.php`

## Option CONTROL order

**Trigger (moved from the `CLAUDE.md` table row):** Option CONTROL order — the ORDER options are registered in, on either constructor (`bws_register_base_tags()`, `TagTemplateRegistry::generate_base_try_tags()` = the `try_` family)

**Run:** `control-order-test.php`

**Fires on:** Option CONTROL order — the ORDER options are registered in, on either constructor (`bws_register_base_tags()`, `TagTemplateRegistry::generate_base_try_tags()` = the `try_` family)

run `php tools/test/control-order-test.php` (stubs GB, registers every tag, reads the arrays as one). Control order IS registration order, and — since 1.17.0 — a correctness property, not taste: a group boxes as one box only where its members register CONTIGUOUSLY. The rationale (why contiguity is a span over the full option list, why it also polices which options a family registers at all, why the bare-by-design list is asserted exercised) is pinned in the harness's own docblock and §1/§4/§5 comments — read there, not here

## Modifier-family registration gate or GB-type stamp

**Trigger (moved from the `CLAUDE.md` table row):** Modifier-family REGISTRATION GATE or GB-TYPE STAMP — the `is_modifier_enabled( 'try' )` gate in `generate_base_try_tags()`, the `bws_register_modifier_root_migrations()` call in the init pass and the `BWS_TERM_FAMILY_TEMPLATE_KEYS` list it passes, the `deprecated` stamp `MigrationRegistry::register()` puts on tag entries, or the `modifiers` array in `bws_dynamic_tags_activate()`'s seed

**Run:** `control-order-test.php` §C3, then the testbed for the seed arm

**Fires on:** Modifier-family REGISTRATION GATE or GB-TYPE STAMP change — the `is_modifier_enabled( 'try' )` read in `TagTemplateRegistry::generate_base_try_tags()` (which registers the family hidden when off, never skips it), the `bws_register_modifier_root_migrations()` call in the init pass and the `BWS_TERM_FAMILY_TEMPLATE_KEYS` list it passes, the `deprecated` stamp `MigrationRegistry::register()` puts on every `type:'tag'` entry, or the `modifiers` array in `bws_dynamic_tags_activate()`'s seed

run `php tools/test/control-order-test.php` (§C3 asserts that NO `term_*` tag is registered while exactly the nine shipped `term_*` tags still have a converter entry (and no `term_datetime`), stamped `deprecated` and listed under Retired — the two halves the removal's minor-not-major claim rests on; the harness writes the nine names out itself, so editing `BWS_TERM_FAMILY_TEMPLATE_KEYS` fails it by name until the literal moves too; §C6 re-runs the `try_` constructor with the setting off and back on, asserting every `try_` tag stays registered, hidden and with GB holding `visibility: false` while off, listed with `try_email`'s and `try_phone`'s tagName gate while on, and the two hidden templates' `try_` forms hidden either way), then measure the seed arm no harness can reach, on the testbed.

**What a green run does NOT prove.** §C3's entry half reads the migration registry, never a GB registration, so it says nothing about the shipped init pass's ORDER: a reordering there fails nothing here. And no harness reaches `register_activation_hook`, so the seed arm is testbed-only — activate against a site with the option row deleted and read the `try_` checkbox back (§C6 varies the setting only by reflection on `SettingsPage::$settings`, which caches on first read with no reset). The absent-key default of `true` in `is_modifier_enabled()` is the reason an untouched old install keeps the family in its picker; changing it is not a way to pass that arm. Nor does a harness see that hiding moves no rendered output: that is the page-snapshot run with `modifiers.try` off, against the baseline captured with it on.

**The gate has one member, `try_`.** An orphaned `modifiers.term` key on an existing settings row is read by nothing and is dropped the next time the page saves.

## Registration-pass change

**Trigger (moved from the `CLAUDE.md` table row):** Registration-pass change (`bws_prepare_registration_options` in `registration-helpers.php` and the two rules riding it — `bws_option_visual_groups` = which options share a visual box, `bws_drop_chain_flat_options` = which flat controls a chain source retires)

**Run:** `slot-options-build-test.php`, `control-order-test.php`, `editor-filter-chain-test.js`

**Fires on:** Registration-pass change (`bws_prepare_registration_options` in `registration-helpers.php` and the two rules riding it — `bws_option_visual_groups` = which options share a visual box, `bws_drop_chain_flat_options` = which flat controls a chain source retires)

run `php tools/test/slot-options-build-test.php` §The REGISTRATION pass + `php tools/test/control-order-test.php` (the map decides which options must be contiguous, so a map change moves what counts as a split) + `node tools/test/editor-filter-chain-test.js` (the wrapper is a filter in the chain). Both rules must reach OUR registrations ONLY, and the flat-axis drop / group-lead rules are the PHPDoc on `bws_prepare_registration_options()` / `bws_drop_chain_flat_options()` / `bws_option_visual_groups()` in `registration-helpers.php` — read there, not here. Removing an option does not remove its value (`docs/gb-constraints.md` §Reserved Option Keys + §Option controls are flat siblings)

## Base-tag name-collision boundary change

**Trigger (moved from the `CLAUDE.md` table row):** Base-tag name-COLLISION boundary change (the `try_` family takes the same path) — anything in `includes/helpers/gb-registration-boundary.php` (`bws_gb_register_tag` = the plugin's ONE registration site, `bws_gb_recheck_tag_ownership` = the late `wp_loaded` re-read that catches the reverse collision, `bws_gb_tags_we_registered`, `bws_gb_tag_name_collisions` = the per-request record every report surface reads, `bws_gb_report_tag_collision` = the notice channel + its per-tag-per-outcome dedupe, `bws_gb_collision_other_parties` = THE one place the previous/later field pairs are read as parties, `bws_gb_other_registrar_phrase`, `bws_gb_registrar_plugin_name` = the owner name derived off the registrar's file, `bws_gb_tag_registrar_file`, `bws_gb_tag_is_still_ours` = the one ownership comparison the late re-read and the marker share, `bws_gb_registration_marker` = the pure decision behind each settings-page tag row's registration marker), the `wp_loaded` hook in the plugin bootstrap, or the settings page's read of the record (`SettingsPage::get_tag_collision_status()` + the Tag Name Conflicts block it feeds) or of the marker (`SettingsPage::tag_rows_html()`)

**Run:** `control-order-test.php` (§9 tree scan + §10 driven collision, both directions), `registrar-plugin-name-test.php`

**Fires on:** Base-tag name-COLLISION boundary change — the `try_` family included, which takes the same path (FW-178) (anything in `includes/helpers/gb-registration-boundary.php` — `bws_gb_register_tag` = the plugin's one registration site, `bws_gb_recheck_tag_ownership` = the late `wp_loaded` re-read, `bws_gb_tags_we_registered`, `bws_gb_tag_name_collisions` = the per-request record every report surface reads, `bws_gb_report_tag_collision` = the notice channel and its dedupe, `bws_gb_collision_other_parties` = the one place the record's field pairs are read as parties, `bws_gb_other_registrar_phrase`, `bws_gb_registrar_plugin_name` = the owner name derived off the registrar's file, `bws_gb_tag_registrar_file`, `bws_gb_tag_is_still_ours` = the one ownership comparison the late re-read and the marker share, `bws_gb_registration_marker` = the pure decision behind each tag row's registration marker — the `wp_loaded` hook in the plugin bootstrap, or the settings page's read of the record (`SettingsPage::get_tag_collision_status()`, the Tag Name Conflicts block) or of the marker (`SettingsPage::tag_rows_html()`))

run `php tools/test/control-order-test.php` and `php tools/test/registrar-plugin-name-test.php`. §9 re-reads the tree and fails by file and line if any shipped file constructs GB's registrar itself; §10 drives a collision through the boundary in both directions and reads back the overwrite (on a probe name, and in arm F on the real `try_` constructor, listed and hidden), the record, the fired notices and their subjects, with a free-name arm and a still-ours arm so "reports on everything" cannot pass either, a re-entry arm so "collided with ourselves" cannot pass, and a dedupe arm (E2) driving both halves of the notice key on one name — the same direction twice must speak once, a change of direction on that name must still speak. The merge case arm E already built is read back through `bws_gb_collision_other_parties()`, so a surface showing one party of a three-way contest fails here rather than on the page. Mutation-checked 2026-08-26: a stray construction added to `includes/hooks.php` fails §9 by file and line; deciding ownership by presence rather than callable identity fails nine of §10's assertions; restoring `__FUNCTION__` as the notice subject fails two; dropping the outcome from the notice dedupe key fails four, and removing the dedupe altogether fails four; making the parties accessor discard the earlier party on a merged record fails two. Mutation-checked 2026-11-24 (FW-178): restoring a `try_` skip of a taken name fails twelve; dropping the boundary's re-entry guard (a name GB still holds for us is no collision) fails nine

**What a green run does NOT prove.** §10 registers SYNTHETIC names into the harness's GB stub and calls the late re-read directly, so it holds the rules without the ordering they rest on — that base registration runs at `init` priority 20, later than most extensions, and that the re-read runs on `wp_loaded`, after all of `init`. No harness sees either hook. That half is measured against the fixture site: `wp --require=<file>` loads before WordPress boots, so `WP_CLI::add_wp_hook( 'init', …, 5 )` puts a stranger's `text` tag in front of ours and `…, 99 )` puts one behind it, and the same run reads back the ownership, the record and a real `_doing_it_wrong()` via the `doing_it_wrong_run` action. Both directions measured 2026-08-26. What NEITHER instrument sees is a registrar later than `wp_loaded` — a tag registered on `template_redirect` still renders and is still not reported. That limit is stated at `bws_gb_recheck_tag_ownership()`. `control-order-test.php` §C5 drives `bws_gb_registration_marker()` over the real record and the stub registry (hidden, listed, migration-only and the collision pointer each produced). And NO harness renders the settings page: `SettingsPage::get_tag_collision_status()` and the Tag Name Conflicts markup it feeds are held by the accessor's pins plus an eyeball, not by an assertion over HTML. NOR does `control-order-test.php` reach `bws_gb_registrar_plugin_name()`: naming an owner needs `WP_PLUGIN_DIR`, a plugin folder and readable headers, none of which its stubbed world has, so every path through it returns `''` there and its assertions pass on the fallback. `registrar-plugin-name-test.php` is what holds that function — it builds a real temp tree (plugin folder, single-file plugin, must-use file, theme, core) and pins the pure half: re-absolutizing an ABSPATH-relative path, root matching, the folder-vs-single-file split, memoization, and every `''` answer. **Its `WP_PLUGIN_DIR` is deliberately spelt with a `/wp-content/../wp-content/` detour**, so the plain prefix test cannot match and only the realpath arm can answer — that is how the symlinked-plugins-directory case is pinned on a machine where making a symlink needs elevation, and an assertion in §1 fails if the spelling is ever tidied. What it does NOT pin is `get_plugins()` / `get_plugin_data()` / `wp_get_theme()` themselves, which are stubbed: what those return on a real site is measured on the fixture, where GB Query Enhancements holds `term_title` and `wp eval` reads back `GB Query Enhancements` as the owner, with the phrase `GB Query Enhancements ("Term Title", wp-content/plugins/gb-query-enhancements/includes/Dynamic_Tags.php)` (measured 2026-08-28)

## Chain-ROOT offering change

**Trigger (moved from the `CLAUDE.md` table row):** Chain-ROOT offering change (`is_selectable_root()` on the source contract, `SourceRegistry::get_selectable_roots()`, the `bws_dynamic_tags_chain_roots` filter route + `Sources\CallbackRoot`, or `bws_registered_root_rows()` = the single appender both authoring surfaces read)

**Run:** `slot-options-build-test.php`, `traversal-pipeline-test.php`, `preview-label-test.php`, `registered-roots-test-matrix.md`

**Fires on:** Chain-ROOT offering change (`is_selectable_root()` on the source contract, `SourceRegistry::get_selectable_roots()`, the `bws_dynamic_tags_chain_roots` filter route + `Sources\CallbackRoot`, or `bws_registered_root_rows()` = the single appender both authoring surfaces read)

run `php tools/test/slot-options-build-test.php` (registration output — which rows each enum contains) + `php tools/test/traversal-pipeline-test.php` (resolution, unchanged, mutation-pinned against gating on the offering flag) + `php tools/test/preview-label-test.php` (a rooted tag names its source by label) + `tools/test/registered-roots-test-matrix.md` §FR1/§FR2 against the testbed, and §FR5 in the EDITOR — the enum itself is what an author picks from and no harness renders a control. The three harnesses share one registry bootstrap, `tools/test/lib-source-registry.php`, which loads the SHIPPED classes — a per-harness stub registry would be a second answer to the question under test. The offering-is-not-resolving + offering-is-stated-not-derived invariants are `CONTEXT.md` I18; the one-appender rule is PHPDoc on `bws_registered_root_rows()`

## Field-option LEAF or slot-read change

**Trigger (moved from the `CLAUDE.md` table row):** Field-option LEAF or slot-read change (`bws_get_text_field_options` / `bws_get_content_field_options` / `bws_get_image_field_options` = the three `use`+`key` LEAVES, `bws_build_slot_read_rows` = the slot READ twin, all `base-shared.php`; or any of their consumers — the base `{{text}}`/`{{content}}`/`{{image}}` registrations, their modifier templates, the try_ slot loop, `bws_get_join_options`)

**Run:** `slot-options-build-test.php`, `use-stripped-default-test.php`

**Fires on:** Field-option leaf or slot-read change (`bws_get_text_field_options` / `bws_get_content_field_options` / `bws_get_image_field_options` = the three `use`+`key` LEAVES, `bws_build_slot_read_rows` = the slot READ twin, all `base-shared.php`; or any of their consumers — the base `{{text}}`/`{{content}}`/`{{image}}` registrations, their modifier templates, the try_ slot loop, `bws_get_join_options`)

run `php tools/test/slot-options-build-test.php` (leaf shape + twin derive, incl. the byte-exact combining case) + `php tools/test/use-stripped-default-test.php` (a leaf's FIRST value is its tag's stripped default, and the map states it). See the leaves' PHPDoc (`includes/tags/base-shared.php`) for why a consumer must never re-inline the enum.

**Reordering a leaf's `use` rows changes that tag's stripped default**, because the first value IS it. That is a wire-format change, not a UI one — every already-saved tag with no `use` token starts resolving differently. `use-stripped-default-test.php` §1 fails on it rather than letting it ship as a reorder.

## Stripped-`use`-default change

**Trigger (moved from the `CLAUDE.md` table row):** Stripped-`use`-default change — `BWS_USE_STRIPPED_DEFAULTS` / `bws_use_stripped_default()` / `bws_use_effective()` = THE read rule, a field token implying the mode (`registration-helpers.php`), the first value of any leaf's `use` enum, or a read site recovering an absent `use`; also the rule's editor twin (`use-read-control.js`, fed by `bws_use_read_rules()`)

**Run:** `use-stripped-default-test.php`, `preview-label-test.php`, `slot-fold-test.php`, `editor-filter-chain-test.js`

**Fires on:** `BWS_USE_STRIPPED_DEFAULTS`, `bws_use_stripped_default()`, `BWS_USE_IMPLIED_BY_TOKEN`, `bws_use_effective()` or `bws_use_read_rules()` (all `registration-helpers.php`); the first value of any leaf's `use` enum or its `readTag`; a read site that resolves an absent `use`; or the editor twin (`assets/js/use-read-control.js`, and the `use` arm of `editor-conditional-options.js`).

run `php tools/test/use-stripped-default-test.php`, then `php tools/test/preview-label-test.php` and `php tools/test/slot-fold-test.php` (both are driven with these values), `node tools/test/editor-filter-chain-test.js` (holds the editor twin to `bws_use_effective()` case for case), and `tools/test/fold-test-matrix.md` §F-slot rows against the testbed if a value actually moved.

**READ SITES ASK `bws_use_effective()`; THEY DO NOT RECOVER THE DEFAULT THEMSELVES** (since FW-142). Registration blanks the first enum value (`bws_prepare_registration_options`) so the saved tag never carries it. For a while a `?? 'key'` at each of some twenty read sites brought it back, and a review that proposed extracting them on the COUNT alone was declined — the count was never the defect, and still is not a reason. What retired the literals is a step a literal cannot state: `{{content key:foo}}` is now the keyed read. The rule itself is stated once, at `bws_use_effective()`'s PHPDoc. A new read site calls the helper with its tag.

**WHAT THE CENSUS PROVES, AND THE ONE THING IT CANNOT.** §2 walks every `.php` under `includes/`, strips comments through `token_get_all()` (docblocks still quote the retired shape as prose), and holds two things: no `use`-ish subscript recovered with `??` and a literal remains, so a read site added later that spells the default itself fails by name; and every helper call with a literal tag names a map row. **It checks the tag is A row, not the RIGHT row.** A content-shaped function asking the helper about `'text'` is a real bug this file passes. Per-site correctness rests on the render harnesses and the tag matrices; §1 is what makes the values themselves right, §5 the rule.

**§2 IS A ONE-PATTERN CENSUS ONLY BECAUSE SIX SITES WERE CONVERTED**, and §4 pins four of the six: a tag→default ternary, an inline tag=>default map (two sites, byte-identical, so one pattern covers both), the fold seam's `'' === $use` ternary, and a paired equality in a preview display path. The remaining shape — a `??` whose right operand is a variable — is deliberately unpinned, because it is not retired at all: it is how a site fed by the map spells itself. §4 also asserts each of its own patterns still matches a sample, since a typo'd regex that matches nothing passes forever while the shapes creep back.

**A CARRY SEED IS A FIFTH SHAPE, AND IT WAS FOUND BY MUTATION RATHER THAN BY READING.** Since the fold seam stopped writing a read default of its own, what a read-less slot resolves to *is* `bws_fold_empty_carry()`'s argument — so a literal there states a tag's stripped default while no `use` appears on the line. Seeding `{{join}}` with `'content'` left the entire suite green until §4 grew a pattern for it. The lesson generalizes past this file: when a default moves from a branch into an argument, the census keyed on the branch stops seeing it.

**The `paired-equality` pattern is DERIVED from the map, not hand-written.** The retired shape tested a template against its *own* default; a mode test pairing a tag with some *other* enum value is ordinary code, and a hand-written alternation flagged `preview-helpers.php`'s key-required block on its first run. Building the pattern from `BWS_USE_STRIPPED_DEFAULTS` means only the (tag, its-own-default) pairing matches, and a map edit moves the pattern with it.

**NO ADR, DELIBERATELY.** The registration-time strip is not settled: if the `use`/`key` controls gain the ability to strip unneeded values themselves, that half of the contract moves to them, and a decision record written against today's mechanism would then describe one that no longer exists. The rule lives on the artifact that moves with it. The first step of that shift has happened: the editor's `use` select now deletes a stale `key` (FW-142), which released `CONTEXT.md` I3's key-mode requirement; the registration-time strip itself has not moved.

## `limit` interpretation change

**Trigger (moved from the `CLAUDE.md` table row):** `limit` interpretation change (`bws_clamp_limit` in `field-helpers.php` — THE single interpreter; its four call sites are `bws_resolve_field_values`, `bws_collect_value_list`, `bws_try_run_attempts`, `bws_join_callback`)

**Run:** `limit-clamp-test.php`, `try-slot-loop-test.php`

**Fires on:** `limit` interpretation change (`bws_clamp_limit` in `field-helpers.php` — THE single interpreter; its four call sites are `bws_resolve_field_values`, `bws_collect_value_list`, `bws_try_run_attempts`, `bws_join_callback`)

run `php tools/test/limit-clamp-test.php` (pure clamp rule + the caller slice/early-break contracts) + `php tools/test/try-slot-loop-test.php` (§L4, the bound the try_ walk writes back). Never re-inline the rule at a call site — the copies are what the extraction removed. **`0` = UNLIMITED** (ADR 0005; call-site slice/early-break contract on `bws_clamp_limit()`'s PHPDoc) — a bare `0` truncates to nothing / breaks on the first item, and both read as "limit applied" in review

## Folded-slot CONTROL change

**Trigger (moved from the `CLAUDE.md` table row):** Folded-slot CONTROL change (`assets/js/slot-fold-control.js` — repeater cardinality, the container seed, removal/compaction + `same` materialization, the `inferIntent` advisory, the field-picker bridges — `stepContext` / `fieldContext`, whose hand-off to the REAL picker only `slot-fold-picker-seam-test.js` sees; and the focus hand-off after a self-removing Add or Remove, i.e. the `window.bwsFocusAfter` calls, the `data-bws-focus` markers and `assets/js/focus-after.js`, which owns where focus goes)

**Run:** `slot-fold-repeater-test.js`, `slot-fold-picker-seam-test.js`, `focus-after-test.js`

**Fires on:** Folded-slot CONTROL change (`assets/js/slot-fold-control.js` — repeater cardinality, the container seed, removal/compaction + `same` materialization, the `inferIntent` advisory, the field-picker bridges)

run `node tools/test/slot-fold-repeater-test.js`. Compaction-is-JS-only, the container-dependent seed/read axis, and the hand-authors-no-vocabulary (incl. `flatAxes`) rules are documented in the file's own header comment and the `seedSlot()`/`legacyKeys()` docblocks — see also [`docs/editor-controls.md` §Fold control (JS)](editor-controls.md#fold-control-js). **An absent chain is DISPLAYED as the root it spells** (`defaultRoot` at every ordinal, because absence renders as the ambient entity and only an explicit `same` carries) — a `SelectControl` whose value matches no row paints its FIRST row while believing nothing is selected, so the row on screen cannot be picked (selecting the displayed value fires no change event) and `+ Add step`, needing a step to append to, never appears. Display only: a commit that would merely restate slot 1's default root is stripped back to absence (`stripDefaultRoot`), so looking at a slot cannot change its wire — but a slot ≥2's `same` IS written on purpose (absence there is a RESET, not a carry-over) and must never be stripped, and its explicit `src(current)` is kept too, since absence there was the legacy spelling of a carry-over. A `{{table}}` column has no carry-over (`carriesOver()`), so its lone `inherit` default root strips at EVERY ordinal. The rendered tree is the subject, so `slot-fold-repeater-test.js` asserts it through a recording `createElement`, not through the exports. **The focus hand-off** (`window.bwsFocusAfter`, the `data-bws-focus` markers) is held in two halves: `focus-after-test.js` runs the rule and the lookup against a stub DOM, and the focus rows at the end of `slot-fold-repeater-test.js` (and `datetime-read-control-test.js` §D12) hold what each button asks for. A clean run says nothing about where a real browser puts focus or what a screen reader announces: re-measure in the testbed editor with a real Enter on each button ([`editor-controls.md` §Keyboard focus after Add and Remove](editor-controls.md#keyboard-focus-after-add-and-remove))

## Folded-slot REGISTRATION or RESOLUTION change

**Trigger (moved from the `CLAUDE.md` table row):** Folded-slot REGISTRATION or RESOLUTION change (`bws_build_fold_slot_options` in `base-shared.php` = the `fold` config every container's control reads; `bws_fold_slot_struct` / `bws_fold_slot_chain_options` in `slot-fold.php` = the render seam; or a container's slot loop — `bws_join_callback`, `generate_base_try_tags()`'s slot loop, `bws_build_join_preview_label`, `bws_build_try_preview_label`)

**Run:** `slot-options-build-test.php`, `slot-fold-test.php`, `preview-label-test.php`, `slot-fold-repeater-test.js`

**Fires on:** Folded-slot REGISTRATION or RESOLUTION change (`bws_build_fold_slot_options` in `base-shared.php` = the `fold` config every container's control reads; `bws_fold_slot_struct` / `bws_fold_slot_chain_options` in `slot-fold.php` = the render seam; or a container's slot loop — `bws_join_callback`, `generate_base_try_tags()`'s slot loop, `bws_build_join_preview_label`, `bws_build_try_preview_label`)

run `php tools/test/slot-options-build-test.php` (derived config, incl. the three READ SHAPES) + `php tools/test/slot-fold-test.php` (§P13 combining seam, §P14 selecting seam) + `php tools/test/preview-label-test.php` (both previews read through the SAME seam — that convergence is the point, so a seam change shows up there first) + `node tools/test/slot-fold-repeater-test.js` (per-shape seed + compaction). Registration-flips-with-resolver (folded iff any CAPITAL key), carry-forward-lives-once-in-the-seam, and the three selecting-container READ SHAPES are documented at [`docs/editor-controls.md` §Fold registration & resolution](editor-controls.md#fold-registration--resolution) (axis: `bws_build_fold_slot_options()` / `bws_slot_ordinal()` / the seam functions / `try_per_slot_use`/`try_per_slot_key`). **The `array_merge()` trap RETIRED with the digits** (2026-08-04) — while slot keys were all-digit PHP stored them as ints and `array_merge` renumbered them, sliding `1`..`5` to `0`..`4`; capitals are ordinary string keys. `slot-options-build-test.php` keeps the assertion, inverted, so the hazard cannot return unnoticed. **The seam's limit-default handling** (`$limit_default` out-param, #60/#61 — carries the bound with the source, container-sensitive between combining and selecting containers) is documented on `bws_fold_slot_chain_options()`'s PHPDoc; see ADR 0005 for why. The seam's `$skip_reason` out-param (why it skipped a slot) is documented on `bws_fold_slot_chain_options()`

## Fold MIGRATION change

**Trigger (moved from the `CLAUDE.md` table row):** Fold MIGRATION change — CONVERTER half (`includes/helpers/slot-fold-migrate.php`, `TagTemplateRegistry::try_slot_axes()`, or the `type:'option'` fold registrations at the end of `bws_register_option_migrations()`), MOUNT half (`assets/js/slot-fold-migrate.js`), or the per-slot axis surface both read (`bws_fold_slot_flat_axes` in `slot-fold.php`, `flatAxes` on the fold config, either `tag_level` caller) — or an option-migration ENGINE change (`MigrationRegistry::entry_matches` / `walk_option_migrations` (+ its thin wrapper `apply_option_migration`) / `find_option_migrations` / `parse_tag_string`)

**Run:** `migration-report-test.php`, `fold-migration-test.php`, `slot-options-build-test.php`, `slot-fold-repeater-test.js`, `slot-fold-test.php`, `whitespace-boundary-mutation-test.php`

**Fires on:** Fold MIGRATION change — CONVERTER half (`includes/helpers/slot-fold-migrate.php`, `TagTemplateRegistry::try_slot_axes()`, or the `type:'option'` fold registrations at the end of `bws_register_option_migrations()`), MOUNT half (`assets/js/slot-fold-migrate.js`), or the per-slot axis surface both read (`bws_fold_slot_flat_axes` in `slot-fold.php`, `flatAxes` on the fold config, either `tag_level` caller) — or an option-migration ENGINE change (`MigrationRegistry::entry_matches` / `walk_option_migrations` (+ its thin wrapper `apply_option_migration`) / `find_option_migrations` / `parse_tag_string`)

run `php tools/test/fold-migration-test.php` (cascade + derived container config + rewrite **+ the §M7 twin block, which shells to `node`** via `fold-migration-driver.js` and one shared corpus — a missing `node` FAILS) + `php tools/test/slot-options-build-test.php` (the `flatAxes` derive) + `node tools/test/slot-fold-repeater-test.js` (the control's delete list + filtered mount read) **and** `php tools/test/slot-fold-test.php` (§P13.1/§P14 equivalence — those walks drive the SHIPPED migrator, not a copy). The scanner/mount two-path design (complementary, not redundant — why a divergence surfaces as one tag stored two ways rather than one path being flagged wrong) → [`docs/editor-controls.md` §Fold migration](editor-controls.md#fold-migration--two-paths-one-rule-set). The rules are PHPDoc at their own sites, all of them reading through ADR 0005: the TAG-LEVEL axis — spelled exactly like slot 1's, never FOLDED or STRIPPED at any position, and PER-CONTAINER because `limit` is a join SLOT axis and a try_ TAG-level one → `slot-fold-migrate.php`'s header; `limit`'s split between the MATCH surface and the MAPPER surface (#60/#61) → `bws_fold_migration_match_keys()` / `bws_fold_migration_slot_keys()`; the SLOT half's limit-stamp exemption and its `0`-carrier/flat-era-1 rule → `bws_fold_chain_apply_legacy_limit()`; the no-op-must-not-halt-the-cascade fix and the as+size entry that forced it → the comment at that entry in `deprecated-tags.php`. Two properties no PHPDoc owns because they only exist across the pass: **`$has_slot` gates the delete and a DECLINED slot does not count toward it** — consuming the key on a declined slot's account leaves the tag half-treated (legacy keys still there, the bound they need already gone) and the later fix lands a `limit[1]` where the author wrote `N`; both twins share the ordering so §M7 structurally CANNOT catch that one, and §M10.9 is its pin. **The equivalence property is BLIND to the strip** — a migrator that leaves the legacy keys beside the folded value still resolves identically, because the folded value wins in the dual-read, so only the migration harness sees it

## Related-post SOURCE-CLASS or `related_post` SRC-TOKEN change

**Trigger (moved from the `CLAUDE.md` table row):** Related-post SOURCE-CLASS or `related_post` SRC-TOKEN change — `resolve_id()` on any of `RelatedPost` / `SecondRelatedPost` / `PostTermRelatedPost` / `TermRelatedPost`, `bws_migrate_related_post_src()` in `deprecated-tags.php` or its registration, or the `match_option_values` gate (`MigrationRegistry::entry_matches`, the single owner the converter's detection now shares)

**Run:** `related-post-src-migration-test.php`, `fold-migration-test.php`

**Fires on:** Related-post SOURCE-CLASS or `related_post` SRC-TOKEN change — `resolve_id()` on any of `RelatedPost` / `SecondRelatedPost` / `PostTermRelatedPost` / `TermRelatedPost`, `bws_migrate_related_post_src()` in `deprecated-tags.php` or its registration, or the `match_option_values` gate (`MigrationRegistry::entry_matches`, the single owner the converter's detection now shares)

run `php tools/test/related-post-src-migration-test.php` (rewrite + value gate + report/run agreement) + `php tools/test/fold-migration-test.php` (the cascade the entry rides). All four `resolve_id()` bodies are inert by decision (do not "restore" one) — see each class's own `resolve_id()` PHPDoc, which also covers why registration stays. `bws_migrate_related_post_src()`'s PHPDoc covers which token migrates, the `key`→`ref` copy, and the value gate. `BWS_FOLD_RETIRED_SRC_TOKENS` (`slot-fold.php`) and its PHPDoc cover why the mount path declines instead. When `ref` and `rel` are both present, `src` decides which wins — see the `rel` → `ref` row below for the full rule

## `rel` → `ref` repair change

**Trigger (moved from the `CLAUDE.md` table row):** `rel` → `ref` repair change — `bws_migrate_rel_to_ref()` (ONE callback, all three families since #57 — the base foreach, its `term_` sibling loop, the try_ loop all register it), or the `related_post`-entry tag list it defers to, all in `bws_register_option_migrations()`

**Run:** `related-post-src-migration-test.php`

**Fires on:** `rel` → `ref` repair change — `bws_migrate_rel_to_ref()` (ONE callback, all three families since #57 — the base foreach, its `term_` sibling loop, the try_ loop all register it), or the `related_post`-entry tag list it defers to, all in `bws_register_option_migrations()`

run `php tools/test/related-post-src-migration-test.php` §R4 + §R5 + §R7. Everything this row used to restate is PHPDoc on `bws_migrate_rel_to_ref()` (`includes/tags/deprecated-tags.php`): which key wins when both are present and why the slot's `src` decides rather than a ranking of the keys, why this must stay a `transform_callback` (the three things the declarative pipeline cannot do here), why a renamed `ref` MUST arrive with a matching `src:ref` — a bare one is not inert, the fold entry runs in the SAME cascade and erases the relationship in the pass meant to rescue it — and why a `related_post` slot is DEFERRED WHOLE rather than settled here (#73). Test-side: §R5 runs one `ref`+`rel` pair past all three tokens, both directions mutation-verified; §R4.5/§R4.7 pin the injected `src`; §R7 pins the clobber shapes at CASCADE level, because the defect only exists between two entries. **`term_` is derived from the registered TEMPLATES but the `term` PREFIX is hardcoded** — this runs at init:20 and an external modifier registers later (the one that existed was init:21 until its owner deleted it, 2026-09-08 — the ordering is the reason, not that one instance), so a derived prefix list would hold only `term` while promising more; an external plugin registers its own entry. `{{join}}`/`{{table}}`/`{{call}}`/`{{email}}`/`{{phone}}` are excluded: all postdate the 1.6.0 rename, so there is no wire to repair. **POPULATION UNKNOWN BY CONSTRUCTION** — nobody can enumerate what a historic buggy converter wrote; do not read these entries as evidence such wire was found

## MODIFIER → BASE migration change

**Trigger (moved from the `CLAUDE.md` table row):** MODIFIER → BASE migration change — `bws_migrate_modifier_root_chain()` / `bws_modifier_base_options()` / `bws_modifier_base_target()` / `bws_modifier_root_transform()` / the ENTRY GENERATOR `bws_register_modifier_root_migrations()` in `deprecated-tags.php`, or `TagConverter::resolve_full_chain()`; also the two rules the transform reads a family's ROOT through — `bws_modifier_root_facts()` (takes_arg / term-context, both off the source contract) and `bws_modifier_skip_reason()` + `BWS_MODIFIER_SKIP_REASONS` (the skip channel's closed reason set) + `bws_modifier_skip_report_lines()` (its wording, censused against the enum); also the scan report's two READERS of that machinery and the root they both ride — `bws_modifier_skip_reason_for_tag()`, `bws_modifier_argless_rewrite()` (the D40 exemption population), `bws_modifier_entry_root()`, or the `modifier_root` key the entry generator records for them

**Run:** `modifier-base-migration-test.php`, `fold-migration-test.php`, `registered-roots-test-matrix.md`, `context-test-matrix.md` §C-CONV

**Fires on:** MODIFIER → BASE migration change — `bws_migrate_modifier_root_chain()` / `bws_modifier_base_options()` / `bws_modifier_base_target()` / `bws_modifier_root_transform()` / the ENTRY GENERATOR `bws_register_modifier_root_migrations()` in `deprecated-tags.php`, or `TagConverter::resolve_full_chain()`; also `bws_modifier_root_facts()` and `bws_modifier_skip_reason()` + `BWS_MODIFIER_SKIP_REASONS`

run `php tools/test/modifier-base-migration-test.php` (mapping rows + target derivation + report/run agreement + the transitive chain + §V5 the generator) + `php tools/test/fold-migration-test.php` (the base-tag chain entry this hands its `limit` to, and the cascade both ride) **and, for anything that can move rewritten wire or rendered output, the end-to-end run on the testbed** — `wp eval-file tools/fixtures/core-structures/verify-migration.php --url=…/matrix-fixture-roots/`, then RESEED (it converts the corpus in place, which is what makes it repeatable). That is the only place the rewritten wire is RENDERED through the real factory; the harness sees strings. The corpus is eyeballable too — `tools/test/registered-roots-test-matrix.md` §FR3 (the six pre-conversion shapes) beside §FR4 (the base wire each must become), so the byte-identical property reads off one digit; **any §FR3 row read against an unreseeded site is reading post-conversion wire**. Every rule this row used to restate is PHPDoc at its own site: the per-shape mapping table, why this is a WHOLE-STRING transform and never a declarative rename plus an injected `src`, why `src:site` DROPS both sidecars and `src:current` maps to the ROOT, why both relationship spellings are read here (the sibling repair structurally cannot reach a tag this renames), and why the tag-level `limit` is left alone → `bws_modifier_base_options()`; rename chaining under a cycle guard, and why converter-only is safe here → `bws_migrate_modifier_root_chain()`; which tags get an entry, the supplied-never-derived prefix, never-overwrites, and the liveness MARKER (FW-38) → `bws_register_modifier_root_migrations()`, which is INTERNAL and slated for retirement (FW-150). §V1b + §V4.9 pin the both-spellings rule (mutation-verified; §V4.9 runs BOTH converter steps because the shape only strands between them); §V3.4 pins the two `limit` routes landing on identical wire

**A ROOT-DEPENDENT arm needs a context sweep, and the harnesses cannot give you one.** Since FW-39 the transform's output depends on the family's ROOT as well as on the tag — `bws_modifier_root_facts()` reads two things off the source contract, and a root that takes an argument turns its family's argless tags into ROOTLESS chains and its entity-naming ones into `src:<root>,<id>`. §V6 pins the wire that comes out; what no pure harness can see is whether the rewritten tag still renders what the stored one did, because that is a question about the ambient entity on a given page. The measurement is `context-test-matrix.md` §C-CONV: the old tag and the tag it becomes, side by side, on all seven contexts, with the visible pairs on the `ctx-*` pages. **Run it as PAIRS or not at all** — a single row cannot show a direction, and direction is the entire property. **The two arms have different answers and the section is grouped by which**: argless rows run empty→value, entity-naming rows (C-CONV10..14) run no direction at all bar the labelled dead-reference case. A term query loop is reachable only from the fixture page (`render-tag` cannot fake one at any flag combination), which is what QL1.5/QL1.6 are for.

**What the skip channel's census does and does not prove.** `fold-migration-test.php` §M13 holds three things: the function returns only listed reasons, every listed reason is reachable, and every one is driven by a case. It reads SOURCE, so it cannot tell you a reason is CORRECT — only that nothing was added without a case. Whether a shape belongs in the set is a measurement (§C-CONV's direction), never a reading of the code.

## Folded slot-value grammar change

**Trigger (moved from the `CLAUDE.md` table row):** Folded slot-value grammar change (anything in `includes/helpers/slot-fold.php` or its JS twin `assets/js/slot-fold-grammar.js` — separators, brackets, tokenizer/splitters, chain steps, read precedence, `bws_fold_from_flat`)

**Run:** `slot-fold-test.php`, `slot-fold-twin-test.php`

**Fires on:** Folded slot-value grammar change (anything in `includes/helpers/slot-fold.php` or its JS twin `assets/js/slot-fold-grammar.js` — separators, brackets, tokenizer/splitters, chain steps, read precedence, `bws_fold_from_flat`)

The JS twin was added to this trigger after the move: an edit to it alone can break PHP↔JS agreement.

run `php tools/test/slot-fold-test.php` (grammar validator + round-trip + legacy mapping) **AND `php tools/test/slot-fold-twin-test.php`** (PHP↔JS agreement; needs `node`). See the file header on `includes/helpers/slot-fold.php` for the PHP/JS ownership split (second twin pair, same rule: `slot-fold-migrate.php` ↔ `slot-fold-migrate.js`, see the fold-MIGRATION row) and the `bws_fold_from_flat()` PHPDoc for the `src:current` mapping rule. Verify by MUTATION, not by a green count — `slot-fold-test.php` states the practice and the coverage gaps it guards against beside the relevant corpora

## Step INPUT-KIND change

**Trigger (moved from the `CLAUDE.md` table row):** Step INPUT-KIND change — `BWS_TRAVERSAL_STEP_INPUT_KINDS` in `traversal-pipeline.php` (which kinds each step type accepts), or the `accepts` derive in `bws_fold_wire_vocabulary()` (`base-shared.php` — since #70 the vocabulary helper assembles the per-slug step record the editor filters by; since V9 the engine list is keyed by the wire slugs themselves — no translation step)

**Run:** `traversal-pipeline-test.php`, `slot-options-build-test.php`, `slot-fold-repeater-test.js`

**Fires on:** Step INPUT-KIND change — `BWS_TRAVERSAL_STEP_INPUT_KINDS` in `traversal-pipeline.php` (which kinds each step type accepts), or the `accepts` derive in `bws_fold_wire_vocabulary()` (`base-shared.php` — since #70 the vocabulary helper assembles the per-slug step record the editor filters by; since V9 the engine list is keyed by the wire slugs themselves — no translation step)

run `php tools/test/traversal-pipeline-test.php` (the engine still refuses what it refused) + `php tools/test/slot-options-build-test.php` (registration ships the derive, keyed by WIRE slug) + `node tools/test/slot-fold-repeater-test.js` (the control offers exactly what the engine accepts). **ONE list, two readers, and the direction matters:** the engine REFUSES by it and the editor OFFERS by it, so widening an entry is a render-path change first and an editor change second. **The editor's use is a DISPLAY filter and must stay permissive where the answer is unknown** — a step already STORED at a refused position keeps its own row (a value missing from its own options paints a different row while the control believes nothing is selected, the exact defect the fold control's seed picker had), and only `site` has a root kind knowable at parse time, so `current` filters NOTHING. Guessing an ambient kind would hide the taxonomy step on every ordinary tag. **`+ Add step` gates on the offerABLE steps, not on the registered `offer` list** — a try_ slot registers only `terms`, which `site` refuses, so the button must disappear rather than add a dead step

## Chain COMPILE change

**Trigger (moved from the `CLAUDE.md` table row):** Chain COMPILE change (`includes/helpers/slot-fold-compile.php` — the `BWS_FOLD_STEP_TYPES` slug→arg-key map (V9 narrowed it: engine types ARE the wire slugs, the map carries only which key a step's argument rides), the root-vs-hop split, the depth-0 chain read, or either assembler that now lives there: `bws_field_values_assemble_steps` / `bws_wrapper_ref_steps`) — or the engine's PER-HOP limit in `bws_run_traversal`

**Run:** `fold-chain-compile-test.php`, `traversal-pipeline-test.php`, `slot-fold-test.php`

**Fires on:** Chain COMPILE change (`includes/helpers/slot-fold-compile.php` — the `BWS_FOLD_STEP_TYPES` slug→arg-key map (V9 narrowed it: engine types ARE the wire slugs, the map carries only which key a step's argument rides), the root-vs-hop split, the depth-0 chain read, or either assembler that now lives there: `bws_field_values_assemble_steps` / `bws_wrapper_ref_steps`) — or the engine's PER-HOP limit in `bws_run_traversal`

run `php tools/test/fold-chain-compile-test.php` (compile + limit — equivalence is the load-bearing property, per its own header and §C2b/§C5/§C6) **and** `php tools/test/traversal-pipeline-test.php` (which now LOADS both assemblers instead of copying them — the copies drifted the moment the compiler landed) + `php tools/test/slot-fold-test.php` (the slot flattener still owns the flat triple). The compile rules a reader would otherwise re-derive — root-vs-step split (`CONTEXT.md` [I14]), argless-fanning-step handling, unknown-slug handling, and when a step's `limit` is emitted — are stated in `slot-fold-compile.php`'s own file header

## `try_` slot LOOP change

**Trigger (moved from the `CLAUDE.md` table row):** `try_` slot LOOP change — `bws_try_run_attempts()` in `includes/helpers/try-slot-loop.php` (attempt cardinality, the carry hand-off, the per-slot read gate, the bound written back, first-non-empty-wins), the shell around it in `TagTemplateRegistry::generate_base_try_tags()`, or a family's `resolve_fn` descriptor key

**Run:** `try-slot-loop-test.php`, `slot-fold-test.php`, `control-order-test.php`, then against the testbed `fold-test-matrix.md`, `text-test-matrix.md` §T8 and `php tools/test/page-snapshots.php`

**Fires on:** `try_` slot LOOP change — `bws_try_run_attempts()` in `includes/helpers/try-slot-loop.php` (attempt cardinality, the carry hand-off, the per-slot read gate, the bound written back, first-non-empty-wins), the shell around it in `TagTemplateRegistry::generate_base_try_tags()` (media-block guard, the one link wrap, fallback and preview label), or a family's `resolve_fn` descriptor key moving to a different function

This was two triggers until FW-136, and it is one now because one of them lost its surface rather than its reason: the `try_` slot ARM trigger watched a kind→arm table and the dispatch that read it, both deleted once the ninth `supports_try` family read through its base tag's own resolve seam. What is left of how a `try_` tag renders is this loop over those seams. Which kinds a seam refuses is the base tag's, under the Base-tag REFUSAL TEST row below.

run `php tools/test/try-slot-loop-test.php` (the walk, driven with a recorder in place of a family's resolve seam) + `php tools/test/slot-fold-test.php` + `php tools/test/control-order-test.php`, then against the testbed `tools/test/fold-test-matrix.md` (§F9b as a before/after DIFF), `text-test-matrix.md` §T8 and `php tools/test/page-snapshots.php`.

**What the pure harness does NOT prove.** It drives the walk with a recorder, so everything below the walk — which seam a family actually reads through, and what that read returns — is outside it by construction. That is the point of the split and it is also its cost: a `resolve_fn` pointed at the wrong function passes every row in that file, and renders a plausible value rather than an empty one. The page snapshots and the §F9b diff are what catch it; a single green row proves very little.

**Measure against the PREVIOUS BUILD, not against the matrices' prose.** A change that moves output on purpose moves matrix rows by design; the row's label and its `Expected` column move with it, and the page-snapshot baseline is re-captured, in the same commit.

## Base-tag REFUSAL TEST change

**Trigger (moved from the `CLAUDE.md` table row):** Base-tag REFUSAL TEST or SOURCE-READ change — `bws_base_read_source()` in `base-shared.php` (THE source read steps every base family and both `{{table}}` sites run, and their order), `bws_base_read_refused()` beside it (the three refusals, of which the UNSERVED-KIND one is the newest), `BWS_BASE_WIRE_KINDS_ALWAYS_SERVED` beside it, or the `$serves` list at any of the eight `bws_base_read_source()` call sites

**Run:** `traversal-pipeline-test.php`, then against the testbed `fold-test-matrix.md` §F9.5j–n and `php tools/test/page-snapshots.php`

**Fires on:** anything in the arms' refusal test or the source read it sits in — `bws_base_read_source()` (the steps and their order) and `bws_base_read_refused()` in `includes/tags/base-shared.php`, the `BWS_BASE_WIRE_KINDS_ALWAYS_SERVED` constant beside it, or the `$serves` list a family hands `bws_base_read_source()`, the one caller of the test (eight sites: five in `base-tags.php`, one in `datetime-tags.php`, two in `table-tags.php`).

run `php tools/test/traversal-pipeline-test.php` (the four FW-74 refusal cases at its tail — added with the refusal, and three of them fail by name under the wire-vs-base mutation below), then against the testbed `fold-test-matrix.md` §F9.5j–§F9.5n — the five refusal-plus-control pairs on `/matrix-post-meta/` — and `php tools/test/page-snapshots.php`.

**§F9c DOES NOT PIN THIS TEST'S WIRE-VS-BASE AXIS, and the shape of the code says it does.** Measured 2026-09-17 (FW-74 ticket 04b): mutate the unserved-kind predicate to read `$base['kind']` in place of `$res['kind']` and every §F9c row survives, because each is `{{text}}` or `{{try_text}}` and `{{text}}` declares `meta_row` in `$serves` — no conflation can refuse a family that serves the kind. What the mutation does move is 7 of the 21 snapshot pages, roughly 550 lines each: `ctx-404`, `ctx-author`, `ctx-date-202607`, `ctx-home-latest`, `ctx-pta-staff`, `ctx-search` and `page-matrix-loops`, where an ambient `user` or `query_context` base kind is in nobody's served set. **The fold matrix is not this test's pin, and a run of §F9c alone proves nothing about the axis.** Two things do pin it: `traversal-pipeline-test.php`'s FW-74 cases, added with the refusal precisely because the axis had nothing pure holding it (three fail by name under that mutation), and the page snapshots above.

**WHAT THE HARNESSES ASSERT IS THAT SPECIFIC KINDS REFUSE, NEVER THAT NOTHING ELSE DOES.** `traversal-pipeline-test.php`'s four FW-74 cases pin one unserved kind refusing, that same kind reading once `$serves` names it, `term` needing no naming, and the wire-vs-base direction; nothing there enumerates a call site's list. So the rows that would catch a kind named in error are §F9.5j–n going non-empty, which covers five families and no others. Widening a `$serves` list is a claim to measure on the testbed.

**`term` SITS IN THE ALWAYS-SERVED CONSTANT ON A CONDITION, AND THE CONSTANT STATES IT.** The consequence to know here: if that condition ever stops holding, the family it stops holding for reads the ambient post off a `src:terms,…` chain and nothing in the tree detects it. What the condition IS, and when to move `term` out, is `BWS_BASE_WIRE_KINDS_ALWAYS_SERVED`'s own PHPDoc (`includes/tags/base-shared.php`) and only there — do not re-derive it here.

## ANY fold change that moves rendered output or the editor slot UI

**Trigger (moved from the `CLAUDE.md` table row):** ANY fold change that can move rendered output or the editor's slot UI (i.e. any of the five fold rows above)

**Run:** `fold-test-matrix.md`

**Fires on:** ANY fold change that can move rendered output or the editor's slot UI (i.e. any of the five fold rows above)

ALSO run `tools/test/fold-test-matrix.md` against the testbed (see [testbed.md](testbed.md)). It owns what no pure harness can reach: real ACF/meta reads, the container ARMS, and the editor. Three things it pins that are easy to get wrong from code alone — **the legacy↔folded pairs CROSS on the source axis** (legacy absence = carry-over, folded absence = RESET, so folded `N:key(x)` twins legacy `N-src:current\|N-key:x`); **§F9 records four DIVERGENCES that are real and deliberately unfixed** (chain wire on a BASE tag can read a different entity, because ~10 sites read flat `srcTermIn` and ~6 compare `src` to `'ref'`/`'site'` to pick an arm — do NOT patch a row there with a guard, and if one starts passing, the arm refactor landed); and **a SKIP is indistinguishable from an empty read in rendered output**, so the skip's evidence is the pure harness plus the editor preview flag, never the front end. Rows whose expectation is EMPTY use `bws_fixture_gb_empty_row` — GB hides the whole block when a tag renders nothing, taking the row's own label with it, so a single-block row reads as MISSING FIXTURE

## SLOT SOURCE HAND-OFF change

**Trigger (moved from the `CLAUDE.md` table row):** SLOT SOURCE HAND-OFF change — `bws_fold_slot_chain_options()` in `slot-fold.php` (the seam that replaced the deleted `bws_fold_slot_flat_options()`, FW-71), the `same` merge it delegates to (`bws_fold_chain_join()` in `slot-fold-compile.php`), either container's slot loop, or the shared preview source namer extracted out of `bws_build_preview_label()`

**Run:** `slot-fold-test.php`, `slot-fold-twin-test.php`, `preview-label-test.php`, `fold-test-matrix.md`

**Fires on:** SLOT SOURCE HAND-OFF change — `bws_fold_slot_chain_options()` in `slot-fold.php` (the seam that replaced the deleted `bws_fold_slot_flat_options()`, FW-71), the `same` merge it delegates to (`bws_fold_chain_join()` in `slot-fold-compile.php`), either container's slot loop, or the shared preview source namer extracted out of `bws_build_preview_label()`

run `php tools/test/slot-fold-test.php` (§P13/§P14 equivalence — two chain-wire strings, not two triples — plus §P16.4 the `same` merge and §P18 the emit) + `php tools/test/slot-fold-twin-test.php` + `php tools/test/preview-label-test.php` (all THREE previews read one namer since FW-71 — that convergence is the point, so a namer change shows up there first) + `tools/test/fold-test-matrix.md`. **A slot's source IS a base tag's source (`CONTEXT.md` I16), so the seam EMITS CHAIN WIRE into `$slot_opts['src']` and never a flat `src`/`ref`/`srcTermIn` triple** — hand-off is WIRE, a corollary of ADR 0004 rather than a fresh choice. Three seam rules are PHPDoc on `bws_fold_slot_chain_options()`: why the emitted string DIFFERS from the stored slot value by design (so the idempotence assertion is a FIXED POINT on the re-leveled form, never a comparison against stored wire), why it SUPERSEDES the legacy source axes by returning explicit empties for `ref`/`srcTermIn`, and why the `limit`-era write-back stops being a nicety. **WHAT DECIDES HOW MUCH OF THE CARRIED CHAIN GIVES WAY IS `bws_fold_chain_join()`'s PHPDoc AND ONLY THERE**, including the two cruder shapes tried and rejected — do not re-derive them here; that axis changed three times during #104 and every site that had named one went stale. The CONSEQUENCES are what a trigger row needs: the ROOT never gives way (a root is not a step, and a slot carries over the SOURCE); unknown vocabulary at either end changes nothing ([I14]); and widening what the ENGINE accepts moves the merge with it, so an input-kind change is a `same`-merge change too. §P16.4 is the pin, and the two testing rules the #104 misreadings cost — assert the CHAIN never a scalar reduced from it, and enumerate the legacy shape space before treating a green legacy corpus as a covered one — are stated beside it

## Harvest/replay verification change

**Trigger (moved from the `CLAUDE.md` table row):** Harvest/replay verification change — `tools/harvest-replay/replay-tags.php`, `diff-replays.php`, `run-converter.php` or `replay-verdict.php` = the verdict rules extracted so a harness can reach them (this repo), or `bin/harvest-tags.sh` + `fixtures/harvest/harvest-tags.php` (the ENV repo)

**Run:** `replay-source-identity-test.php`, `replay-verdict-test.php`, `replay-vacuity-test.php`, then *see detail*

**Fires on:** Harvest/replay verification change — `tools/harvest-replay/replay-tags.php`, `diff-replays.php`, `run-converter.php` or `replay-verdict.php` (this repo), or `bin/harvest-tags.sh` + `fixtures/harvest/harvest-tags.php` (the ENV repo)

read `tools/harvest-replay/README.md` FIRST — it owns what the instrument is, why the replays' baselines differ and conflating them makes one invisible, the two-artifact seam and why it cannot be one, and the harvest-side stratification a replay result must be read against. Then the touched file's own header, which is the authority on its own mechanism; every assertion the diff makes (build identity, census digest, non-vacuity, the migration run's expected row loss) is listed in `diff-replays.php`'s header. It is a REGRESSION instrument, not a coverage one: it answers "did this break wire that EXISTS", and nothing in the wild exercises a capability that was never authorable

**TWO FLAGS LOOSEN THE GATE, AND A LOOSENED GATE FAILS SILENTLY.** (A third loosening rule, which is not a flag, is the paragraph after next.) `--removed=` reads the artifact `run-converter.php` writes and reports an A-only pair whose string the pattern-cache repair cleared as a REPAIR rather than a failure; `--dependency-replay` inverts the build-identity check, requiring the identical build that is otherwise fatal and moving the varying axis to the `env` row. Both rules live in `replay-verdict.php` — extracted from `diff-replays.php` precisely because that file is a script, so nothing could call its decisions — and both are pinned by `php tools/test/replay-verdict-test.php`. **Run that harness on any verdict change.** A green run of the differ itself proves only that it still runs, and the whole hazard of these two shapes is a rule that forgives too much and reports GATE HELD.

**A THIRD RULE LOOSENS THE GATE, AND IT IS THE ONLY ONE THAT FORGIVES A CHANGED RENDER.** `--removed=` and `--dependency-replay` both act on pairs the differ could not compare; `bws_replay_migration_exempt_row()` acts on a pair it compared and found DIFFERENT. It forgives exactly one shape — an argless `term_*` tag (the mapping's `old`, `term_`-prefixed with no `id`) whose A side rendered empty and whose B side rendered a value — and it is called under `--map` only, because with no migration in the run that shape is a plain regression. Everything else on the same wire, value→value and value→empty included, still fails. It is classified off the MAPPING's own wire and not off any marker the converter emits, so the rule reads corpora harvested before it existed. §R6 of `replay-verdict-test.php` drives every neighbouring shape that could slip past it; the call-site gate is asserted there too, against the differ's source, because the rule itself cannot see whether a mapping was supplied.

**WHAT `--removed=` DOES NOT MAKE SAFE.** A repair is forgiven and a disappearance is not, and which of the two a pair IS depends on its direction — `bws_replay_split_missing()` in `replay-verdict.php` owns that predicate and is where it is pinned. Read it before assuming the flag is symmetric: the asymmetry is load-bearing, and getting it backwards would let a migration invent rows and still report GATE HELD. Separately, the artifact and the census have to be keyed the same way, and nothing checks that they are: harvest takes its own regex as a command-line argument, so a run that overrode it produces strings the artifact can never equal. That fails SAFE — the pair stays a hard failure — and SILENTLY, which is why the artifact records the pattern it was written under and the differ prints it.

**WHAT `--dependency-replay` DOES NOT ASSERT.** Which dependency moved, and whether anything else moved with it, are the ENV repo's `attest-deps.php`'s call — it lives there because the staging that produced them does, and a second copy here would be a drift pair. This flag asks only whether the recorded environment moved at all while our build did not. A run whose artifacts carry no `env` row is UNATTESTABLE, never attested, and fails.

**AN UNRECORDED BUILD IDENTITY IS NOT A HELD-FIXED ONE, AND THAT DISTINCTION HAS FAILED OPEN ONCE.** Where an artifact recorded nothing, the loader's field reader yields a placeholder, and two placeholders compare equal — so the half of the run that is supposed to hold our build fixed passed having proved nothing, and reported GATE HELD. The rule is `bws_replay_dependency_findings()`'s, pinned at §R4 of `replay-verdict-test.php`, and the reason it lives inside that function rather than at its call site is that a caller composing a yes/no cannot express "nothing was recorded" at all. **This is the second instance of that class** — `8714324` fixed the first, where the replay fingerprinted the wrong tree and recorded nothing to begin with — so treat a third with suspicion rather than as a coincidence.

**A FOURTH RULE SITS UPSTREAM OF THE GATE, AND IT IS THE ONE THE DIFFER CANNOT CHECK.** The three above decide what a comparison forgives; `bws_replay_classify_mapping_row()` decides what enters the mapping in the first place, and a wrong answer there is invisible downstream. `run-converter.php` derives old → new from the two shipped transforms, while `migrate_post()` puts the ownership guard between the transform and the write, so the derived set is a SUPERSET of the written one by however much the guard refuses. A row naming a rewrite that never happened costs nothing where the old wire is all a URL holds — `diff-replays.php` falls back to identity pairing, silently — and reports a change nobody made on a URL that already held the new form. The driver does not mirror the guard (that would mean mirroring its two-pass structure, doubling the trip-hazard its own header warns about); it reads what the run REPORTED it refused. **The consequence that matters for reading a report:** `derivation_unverified` is the population whose resting state is ZERO, so a non-zero reading is the derivation and the converter disagreeing and nothing else — refusals are `ownership_declined`, and wire outside `wp_posts` is `unreached_by_converter`. §R7 of `replay-verdict-test.php` pins the split and both call sites.

**THE VACUITY GUARD IS THE ONE TO RUN AFTER ADDING A CHECK, AND IT IS NOT OPTIONAL.** `php tools/test/replay-vacuity-test.php` drives every attestation the differ makes to its own failure and asserts each exits 3, with positive controls first so a differ that has stopped working entirely cannot pass by failing everything. Its §V3 is a CENSUS: it scans every shipped file in `tools/harvest-replay/` for each fatal message it can emit, and fails if any was never provoked — the directory, not a named pair, so a check added in a NEW file is covered too. So **a mode, a check or a message added later is covered whether or not anyone remembers this file** — which is the whole reason it exists, after two failures of this instrument that shared a consequence and no cause. It runs the real script as a subprocess, which is safe here and is not safe for `replay-tags.php`.

**READ THE EXIT STATUS, NOT JUST ITS SIGN.** `1` is renders moved, the finding a run exists to produce; `3` is the instrument reporting it cannot answer, and nothing printed under it is a statement about rendered output. Collapsing the two reports an unswapped build or a mismatched census as *"this change moved output"* — a result nobody measured. A gate finding wins over a move, because a comparison that cannot be trusted says nothing about renders either.

## GB Pro PATTERN-CACHE reconcile change

**Trigger (moved from the `CLAUDE.md` table row):** GB Pro PATTERN-CACHE reconcile change — anything in `includes/classes/admin/class-pattern-cache.php`, the triggers that call it (`TagConverter::ajax_scan`/`ajax_migrate`, `bws_dynamic_tags_rebuild_allowlist_on_upgrade`, and `tools/harvest-replay/run-converter.php` — the harvest/replay driver, which mirrors the admin button and is not a trigger the plugin ships), the `bws_dynamic_tags_content_written` action in `migrate_post()`, or the reported line (`format_status` + `#bws-pattern-cache-status` + `setPatternCacheLine` in `admin-tag-scanner.js`)

**Run:** `pattern-cache-test.php`, `replay-verdict-test.php`

**Fires on:** GB Pro PATTERN-CACHE reconcile change — anything in `includes/classes/admin/class-pattern-cache.php`, the triggers that call it (`TagConverter::ajax_scan`/`ajax_migrate`, `bws_dynamic_tags_rebuild_allowlist_on_upgrade`, and `tools/harvest-replay/run-converter.php` — the harvest/replay driver, which mirrors the admin button and is not a trigger the plugin ships), the `bws_dynamic_tags_content_written` action in `migrate_post()`, or the reported line (`format_status` + `#bws-pattern-cache-status` + `setPatternCacheLine` in `admin-tag-scanner.js`)

run `php tools/test/pattern-cache-test.php` (pure decision logic) **and** the testbed run — `wp eval-file tools/fixtures/core-structures/verify-pattern-cache.php --user=1`. Neither seam substitutes for the other (structural reason in the class docblock); why `--user=1` is a prerequisite, why the agreement rule is a raw `===`, and the three mutation-verified properties (drop-on-write, the `tree_has_entry()` guard, zero-count recording) are pinned as comments in `class-pattern-cache.php` and beside §PC3/§PC6/§PC9 in `verify-pattern-cache.php` — read there, not here

**THE RECONCILE NOW REPORTS WHICH STRINGS IT CLEARED, and that output is consumed outside this repo's own gates.** `reconcile_site()` returns a `cleared` list beside its two counts; `run-converter.php` writes it as `removed-wire.jsonl`, and `diff-replays.php --removed=` reads it to stop a repaired row failing as a vanished one. So a change to `cleared_wire()`, to its `WIRE_PATTERN`, or to the `cleared` return shape ALSO fires the harvest/replay trigger above — run `php tools/test/replay-verdict-test.php` too. The two halves are keyed by exact tag string, and a mismatch between them fails safe and silent: every pair simply stays unexplained.

**ONLY A CALLER THAT ASKS FOR `cleared` CAN RECORD IT, AND ONE CALLER STRUCTURALLY CANNOT.** The upgrade trigger discards the return, so wire it repairs is repaired unrecorded — and it runs before `run-converter.php` ever gets to (ordering fact owned by `bws_dynamic_tags_rebuild_allowlist_on_upgrade()`'s own PHPDoc). That is why `PatternCache::upgrade_reconcile_deferred()` exists (the sole decider; harvest/replay clones only — its own PHPDoc owns the constant and why deferring it is safe). **The state it prevents is a PARTIAL artifact, not an empty one**, and the distinction is the whole reason it is a refusal rather than a warning: empty forgives nothing and is safe by construction, while partial forgives some pairs and leaves the rest reading as a render regression. Adding a caller of `reconcile_site()` that runs before `run-converter.php` reopens this — the ordering, not the call, is what does the damage. §R5 of `replay-verdict-test.php` pins the refusal; GH #117.

**`WIRE_PATTERN` AND THE ENV REPO'S HARVEST REGEX MOVE TOGETHER OR NOT AT ALL.** Change one without the other and the two sides can never be compared — silently, because no run reports it as an error. Why the two are tied, and what the constant is derived from, is stated once at `PatternCache::WIRE_PATTERN`'s own PHPDoc; check there before changing either.

## Converter OWNERSHIP-GUARD change

**Trigger (moved from the `CLAUDE.md` table row):** Converter OWNERSHIP-GUARD change — `includes/helpers/converter-ownership.php` (`bws_converter_tag_ownership` = the pure predicate every content rewrite passes, `bws_converter_rewrite_allowed` = the WordPress-side gatherer, `bws_gb_tag_held_by_other` + `bws_gb_registered_tags_now` in `gb-registration-boundary.php` = the live-registry witness the gatherer asks, `BWS_CONVERTER_OWNERSHIP_REASONS` = the closed reason enum, `BWS_GB_PASSTHROUGH_TAG_OPTIONS` = the GB-owned keys the guard treats as known vocabulary, `BWS_CONVERTER_OWNERSHIP_OPTIN_OPTION` = the per-name opt-in, `bws_converter_ownership_report_lines()` = the decline channel's wording + its `action` flag, censused against the enum, `bws_converter_known_options()` = THE recognized-key set the guard and the drop both read, `bws_converter_drop_unrecognized_options()` = the discard behind a tag entry's `drop_unrecognized_options` flag, applied in `MigrationRegistry::transform_tag()`), `TagConverter::apply_if_owned()` = the REWRITE asker, `TagConverter::classify_tag()` = the REPORT asker (the only other call site, and it writes nothing), or a rewrite loop in `TagConverter::migrate_string()` (the shared rewriter `migrate_post()` calls)

**Run:** `converter-ownership-test.php`, `migrate-string-test.php`, `drop-unrecognized-options-test.php`, then against the testbed `verify.php`'s converter-ownership block

**Fires on:** Converter OWNERSHIP-GUARD change — `includes/helpers/converter-ownership.php` (`bws_converter_tag_ownership` = the pure predicate, `bws_converter_rewrite_allowed` = the WordPress-side gatherer, `bws_gb_tag_held_by_other` + `bws_gb_registered_tags_now` in `gb-registration-boundary.php` = the live-registry witness it asks, `BWS_CONVERTER_OWNERSHIP_REASONS` = the closed reason enum, `BWS_CONVERTER_OWNERSHIP_OPTIN_OPTION` = the per-name opt-in the scan report writes, `BWS_GB_PASSTHROUGH_TAG_OPTIONS` = the GB-owned keys the guard treats as known vocabulary, `bws_converter_known_options` = THE set of recognized keys both the guard and the drop below read, `bws_converter_drop_unrecognized_options` = the discard behind a tag entry's `drop_unrecognized_options` flag, applied by `MigrationRegistry::transform_tag()`), `TagConverter::apply_if_owned()` = the ONE place that class asks the guard, or a rewrite loop in `TagConverter::migrate_string()` (the shared rewriter `migrate_post()` calls)

run `php tools/test/converter-ownership-test.php`, `php tools/test/migrate-string-test.php` (MS3 drives a flagged and an unflagged entry end to end) and `php tools/test/drop-unrecognized-options-test.php` (pins WHICH shipped entries carry the flag, so a fourth gaining it fails by name; mutation-checked 2026-11-02: unsetting it on `post_content` fails D1.1 and D2.1 to D2.3, setting it on `post_custom_text` fails D1.1 and D3.1). §O9 holds the drop helper: unrecognized keys go, recognized ones stay in order, a clean tag comes back byte-identical. §O1 drives the four states, §O2 holds the invariant from both sides (a contested name refuses whatever its options look like; unknown vocabulary never authorizes anything), §O3 the fail-closed direction, §O4 the census, §O5 the facts about the gatherer a harness can read statically, §O6 the REAL known set against wire the shipped transforms emit, §O7 that no rewrite loop bypasses the guard, §O8 the registry witness driven with a fake registry (a stranger's entry, a name still ours, a name whose callable we lost, an empty registry). Then run `verify.php`'s converter-ownership block against the testbed: with GB Query Enhancements active, stored `term_title` and `term_description` must classify as declined (`name_not_ours`), `term_text` and `term_name` must still convert, and the decline line must name the plugin. Mutation-checked 2026-10-30 for the registry witness: dropping `$held_by_other` from the predicate fails §O2.10 to §O2.14, passing a literal `false` from the gatherer fails §O5.8 and §O5.10, and ignoring "still ours" in the helper fails §O8.4. Mutation-checked 2026-09-11, eleven mutations, every one caught by name: removing the record's refusal fails 8, letting an empty known-option set wave through fails §O3.1, a reason listed with no case fails 3, a reason returned but unlisted fails 9, ignoring the opt-in fails 3, checking the migrated name rather than the stored one fails §O5.3, dropping `BWS_GB_TAG_OUTPUT_OPTIONS` from the known set fails §O5.4, dropping `limit` from the canonical key map fails §O6.1, not stripping the slot prefix fails §O5.7, adding an UNGATED third rewrite loop to `migrate_string()` (where the loops live since FW-73) fails §O7.2, and asking the guard from a second place fails §O7.3. The invariant itself ("the converter never rewrites a tag name we cannot prove we own without an explicit per-name opt-in") and the axis that decides a contested name are the PHPDoc on `bws_converter_tag_ownership()`; why the known set is the canonical key map rather than a tag's registered options is the PHPDoc on `bws_converter_known_options()`; why the guard is asked from one method rather than inline in each loop is the PHPDoc on `apply_if_owned()` — read there, not here.

**§O6 GUARDS THE OPPOSITE FAILURE, and that is why it is not more of §O1.** Every other section holds the guard to refusing; this one holds it to not refusing everything. A known set that is too narrow does not damage content, it silently stops the scanner converting anything, and the shape it takes is a key that is legal wire and registered nowhere (`limit` since 1.17.0, ADR 0004). Measured 2026-09-11 against the real registration pass: a registration-derived known set refused four of nine ordinary conversions.

**TWO WITNESSES, ONE REASON.** The collision record is blind to a retired name and the live registry is not (the axis is the PHPDoc on `bws_gb_tag_held_by_other()`); `verify.php` is the only place a REAL co-resident registry reaches the guard. Neither sees a plugin that is not active when the tool runs.

**What a green run does NOT prove.** The predicate is driven with FABRICATED facts, and §O6 reads the real vocabulary without running a conversion through it — nothing in the harness calls `bws_converter_rewrite_allowed()`, which needs GB and an options table (`verify.php` does, through `classify_tag()`). That the collision record it reads is itself correct is the base-tag name-collision boundary trigger's, held by `control-order-test.php` §9/§10 plus the fixture site. And NOTHING here renders a scan report: the wording per reason, and the opt-in control that writes the option, are the scan report's, held by an eyeball. A reason reaching that report with no wording prints nothing at all, which reads exactly like a tag that converted — §O4.4 is what makes adding one a deliberate act rather than a drive-by.

## `limit`-default / list-slice change

**Trigger (moved from the `CLAUDE.md` table row):** `limit`-default / list-slice change (`bws_clamp_limit` or any of its four call sites; also the `limit` help text, which states the `0` affordance)

**Run:** `limit-default-test-matrix.md`

**Fires on:** `limit`-default / list-slice change (`bws_clamp_limit` or any of its four call sites; also the `limit` help text, which states the `0` affordance)

run `tools/test/limit-default-test-matrix.md` against the testbed (see [testbed.md](testbed.md)). **Unset `limit` MUST stay 1 on every pre-existing tag** (ADR 0005; L1 rows), and each L1 row asserts single-value AND a single `<a>` — linking is per item (FW-85), so a silent 1→many flip multiplies the anchors while every one of them still reads fine. L3 rows pin `0`/`-1` = unlimited (ADR 0005) and the `is_numeric()` guard that keeps a typo off that path

---

## Source-gate change

**Trigger (moved from the `CLAUDE.md` table row):** Source-gate change (`bws_is_source_usable` in `source-usable.php` and the `bws_dynamic_tags_source_visible` filter inside it, or the `$gate` thread through `bws_run_traversal` — the initial list and every hop, before the limit slice); also a new caller of the L2 seam, or a change to which key checks a seam arm runs

**Run:** `traversal-pipeline-test.php`, `read-resolved-source-test.php`, `fold-test-matrix.md` §F17 + §F18, `verify.php`'s gate section, `tools/debug/seam-gate-probe.php`

**Fires on:** source-gate change (`bws_is_source_usable()` in `includes/helpers/source-usable.php` together with the `bws_dynamic_tags_source_visible` filter inside it, or the `$gate` parameter threading it through `bws_run_traversal` and applying it to the initial source list and each hop's emissions)

run `php tools/test/traversal-pipeline-test.php`, then the fold matrix's [§F17](../tools/test/fold-test-matrix.md) and [§F18](../tools/test/fold-test-matrix.md) rows and `verify.php`'s gate section against the testbed (see [testbed.md](testbed.md)).

**ONE APPLICATION SITE.** A query loop's post reaches a read as the factory's explicit id, so the traversal's gate covers it; the field read itself reads nothing on a falsy id (`loop-item-classify-test.php` §C8). The rows of §F18 are the loop route's measurement, and a gate change that moves them moves the loop route too.

**The harness cannot reach the real gate, by construction.** `bws_is_source_usable()` names WP symbols, so `traversal-pipeline-test.php` injects its own predicate — what it pins is the ENGINE's contract (a gated-out source is dropped before that hop's limit slice and spends no budget; a gated-out entity cannot be a stepping stone), never the deciding rule. A green harness after a gate-body edit proves nothing about the edit. §F17, `verify.php` and section B of `tools/debug/seam-gate-probe.php` (a private post refused for an anonymous viewer) are the only pins the body has.

**The L2 read seam applies no visibility gate, and its key checks differ by arm.** `bws_read_resolved_source_value()` reads what it is handed, so every caller must hand it a source that came out of `bws_run_traversal()`; the `@invariant` on that function states the consequence and the two sources that need no gate. The key blocklist is a different gate again: our own check runs on the term, user and post arms and is pinned by `read-resolved-source-test.php` R5.13 to R5.16 against a stub that serves the key, while the site arm has no check of its own and its blocklist is GenerateBlocks' `Meta_Handler::get_option()`. No pure harness can speak for that, so `tools/debug/seam-gate-probe.php` section A measures it against the real GB on the testbed, with a positive control per arm and for dotted paths. Run it from WSL (`bin/wp.sh testbed eval-file`; the file's header has the command). It writes and removes temp rows, it measures only the anonymous viewer, and it does not reach GB's REST-only restrictions (user-meta access, `read_post`, protected meta), which a wp-cli run never triggers.

**The `bws_dynamic_tags_source_visible` filter is part of the contract.** What a body edit must keep is the consequence integrators rely on: a filter callback can refuse a source and can never admit one the default refused. How the body guarantees that is `bws_is_source_usable()`'s PHPDoc. `verify.php` FW-89.3 fails if the filter ever sees a source the default refused; FW-89.1/.2/.2b pin a filter refusal behaving like a default one, including spending no limit slot, and FW-89.4/.5 the loop-item caller. The file carries no `function_exists()` guard on purpose; its file header says why, and adding one undoes it.

**A gate row is measured PER VIEWER, and WP-CLI's default viewer is anonymous.** `wp bws render-tag` with no `--user` runs with NO current user — the same arm a front-end curl reads, and the opposite of what the block editor shows. A run that forgets `--user` measures the visitor arm and reports it as the property; that is not hypothetical, it produced a wrong measurement during the 1.18.0 build and a `verify.php` FAIL that looked like a code regression. §F17 states its arms per row and `verify.php` renders all four off one ambient post so a hand run cannot pick one and call it the answer.

**Prove a new row FAILS before you trust it passing.** Every §F17 row reads a plausible value on a broken gate too — `Grace` is what most of them print when the gate is deleted AND when it works. Measure the row against the previous gate body (or with the fixture unseeded) and record what it printed; §F17.8 and §F17.9 carry theirs.

**The viewer-relative arm needs a viewer who FAILS it.** An editor has `edit_others_posts` and reads other people's drafts, so an editor-vs-anonymous pair measures logged-in-ness, not readability. The blueprint seeds two author-role users for exactly this, and the negative arm is half the assertion (see [§F17.6/§F17.7](../tools/test/fold-test-matrix.md)).

---

## Page-snapshot instrument or baseline change

**Trigger (moved from the `CLAUDE.md` table row):** Page-snapshot instrument or baseline change (`tools/test/page-snapshots.php`, the committed baseline under `tools/test/snapshots/`, `tools/fixtures/core-structures/env-versions.php`, or `verify.php`'s snapshot section)

**Run:** `php tools/test/page-snapshot-normalize-test.php`, then `php tools/test/page-snapshots.php` against the testbed

**Fires on:** page-snapshot instrument or baseline change — `tools/test/page-snapshots.php`, the committed baseline under `tools/test/snapshots/`, the dependency record `tools/fixtures/core-structures/env-versions.php`, or `verify.php`'s snapshot section

run `php tools/test/page-snapshot-normalize-test.php` (the pure half — normalization, diffing, deriving the page set), then `php tools/test/page-snapshots.php` against the testbed. [`testbed.md`](testbed.md#page-snapshots--the-committed-rendered-output-baseline) owns operating it, including why capture is host-side and why a reseed does not invalidate the baseline; this section owns what a run PROVES.

**A clean diff proves rendered output did not move on any fixture page, and nothing else we own can prove that.** The reason is NOT the tag-replacement filter: `wp bws render-tag` and every script under `tools/harvest-replay/` call `GenerateBlocks_Register_Dynamic_Tag::replace_tags()` directly, and that DOES reach `generateblocks_dynamic_tag_replacement`, which is applied inside it. An earlier version of this section said otherwise, on a measurement that did not reproduce; `verify.php` now pins the real behaviour by rendering one tag through both paths and comparing bytes, so it is settled by assertion rather than by prose here.

**What a direct call cannot produce is the render AROUND the tag**, and that is the real gap: `$block` arrives as `array()`, so anything keyed on real block markup or GB's block-name gate is unreachable; `--loop-item` fakes only `queryType: 'WP_Query'`, so a TERM or USER query loop cannot be produced at any flag combination; and `the_content` filters, `wptexturize` included, never run. **The loop gap is the load-bearing one** — a tag reading the wrong entity inside a term or user loop cannot be reproduced by any instrument except a served page, which is what makes a page-snapshot diff the only acceptance evidence such a fix can have.

**It is a pin over the fixture PAGES, so it proves nothing about a tag that has no visible block.** That is what makes [testbed.md](testbed.md)'s mandatory-visible-blocks rule load-bearing rather than hygiene: a matrix row that stayed `render-tag`-only sits outside the only instrument that sees the filter layer, and no run reports its absence — the diff is clean because nothing was looked at.

**It does not assert the document HEAD, and that is a deliberate hole.** Roughly a third of each captured page was WordPress's `<head>`, where every co-resident stylesheet `<link>` and generated `<style id>` lives — so activating or deactivating any unrelated plugin on the fixture site re-flowed every baseline at once, in a diff carrying no tag output. Measured 2026-08-28: one plugin toggled off produced 10 of 10 pages failing and 6,787 differing lines under the old rules, and 10 of 10 passing under the new ones. What is still captured is `<title>`, `meta name="description"` and `og:description` — the three head lines a `{{...}}` in a post excerpt renders into — plus any `bws-*` `<style>`. Everything else in the head is gone from the artifact, which the artifact says in its own text. **So a head-only regression is invisible to this instrument**, and no run reports its absence; if our output ever reaches a fourth head line, the whitelist is where that is fixed.

**The ACTIVE SET is recorded, and a change to it is a warning like a version change.** `env-versions.php` carries every plugin running at capture, not only the four it requires, because a co-resident plugin can move rendered output without being a dependency of ours. `verify.php` prints a change in both directions after the version lines. **It never fails the run** — the fixture site is shared, and forbidding an unexpected plugin is not this record's job. Note what the pairing buys: the head rule stops a toggle from moving the baseline, and this makes the toggle visible; neither does the other's job, and before both existed the 2026-08-28 reflow was attributed only by someone going to look at the box.

**It proves stability, never correctness.** Wrong output captured as a baseline diffs clean forever, which is the failure mode of every golden-file instrument. The `*-test-matrix.md` files own what a row SHOULD say; this owns whether it changed. The corollary is a capture rule: capture the baseline BEFORE the change under test, never after — a baseline taken afterwards asserts the new behaviour is the old one.

**A diff is not automatically your regression.** `verify.php` prints the dependency-version comparison first for that reason; read it before reading the hunks. Re-capture and re-record `env-versions.php` in the SAME commit (that file's header owns why), and never commit a partial capture — an unreachable page makes the script write nothing at all, leaving the baseline on disk untouched, and a write that fails partway through is reported as a MIXED set rather than a finished one.

**A fixture-page change is EXPECTED to diff, and it is the one case where re-capturing is the answer rather than a cover-up.** A new visible block group moves page output by design, so the baseline is re-captured in the same commit as the blueprint edit and the reviewer reads the diff as the new rows arriving. If it also shows a page you did not touch, that is the finding.

---

## Dependency version change

**Trigger (moved from the `CLAUDE.md` table row):** Dependency version change on the fixture site — WordPress core, GenerateBlocks, GB Pro, GB Query Enhancements, ACF Pro, WooCommerce or GeneratePress AI moving version (the set `env-versions.php` records)

**Run:** `php tools/test/page-snapshots.php`; re-capture the baseline + re-record `env-versions.php` in the SAME commit when the new output is right. For GeneratePress AI that run proves nothing about it: also `tools/debug/gpai-exposure-check.php` (active, then deactivated) and `tools/debug/gpai-mcp-roundtrip.sh`

**Fires on:** a dependency the fixture site runs on moving version — WordPress core, GenerateBlocks, GB Pro, GB Query Enhancements, ACF Pro, WooCommerce, GeneratePress AI (the set `tools/fixtures/core-structures/env-versions.php` records)

run `php tools/test/page-snapshots.php` against the testbed. If output moved and the new output is CORRECT, re-capture the baseline and re-record `env-versions.php` in the same commit; if it moved and is not correct, that is a bug against the new version and the diff is the report.

**This is the one trigger with no code change behind it.** Every other row here fires on an edit somebody made and can review. A dependency update moves rendered output with our tree byte-identical: no harness fires, no diff exists to read, and the next person to see it is a site owner. The version bump itself is therefore the trigger.

**Read the version comparison before the hunks.** `verify.php` prints it first for a reason `env-versions.php`'s header owns — that file states why the record exists, why our own version is excluded, and why a re-capture and a re-record share a commit.

**GeneratePress AI is recorded as an optional entry, and a snapshot run says nothing about it.** It is inert on the front end (28 of 28 pages match with it active), so a move in its version fails no page. The version line is the prompt to re-measure what it does with our registrations (its sanitizer, its tag list, its MCP output), which is not ours to keep true and which the pure harnesses cannot see. Two scripts under `tools/debug/` do that on the testbed; both print a report and assert nothing, so the run is only as good as the reading.

**`gpai-exposure-check.php` reads the live registry and, when GeneratePress AI is active, its tag list.** Read the "ours" count first (21 on 2026-11-05: 12 base, 9 `try_`); a different number means the script's way of finding our tags has drifted from the registry, and everything below it is suspect. Then: every tag reports `desc=ok` with "bad descriptions: none"; "aiSyntax in list" matches "registered aiSyntax" in options and bytes with 0 mismatched; the hint bytes stay under the roughly 15 KB budget; and the list total against "without aiSyntax" is what the hints add. Run it a second time with GeneratePress AI deactivated, which the script cannot do for itself: "contains aiSyntax" must then read "no". The record's `required => false` is what lets that second run happen without `verify.php` failing.

**`gpai-mcp-roundtrip.sh` is the wire half**, the same strings through the MCP Adapter's STDIO server. Both bad-description lists must be empty, and the hint count and bytes must equal the check script's.

**What a clean run does NOT prove.** That an AI client uses a hint well; no script here reads that, and it is the open question FW-184 closed on. A new fact about GeneratePress AI that a run turns up goes in the shared reference's GeneratePress AI file, dated and version-stamped, not here.

**The fixture site is the only corpus this covers.** Running the same question over the harvest corpus — real wire from real sites, our build and the wire both held fixed — is the **dependency replay**, built on both sides since 2026-08 but exercised live for GenerateBlocks only ([`harvest-replay/README.md`](../tools/harvest-replay/README.md) §The replays owns the coverage limit, FW-96). A clean snapshot run says nothing about wire shapes the fixture pages do not contain, and for a dependency the replay has never been run against, neither instrument has said anything.

## GB trust-model consumption change

**Trigger (moved from the `CLAUDE.md` table row):** GB trust-model consumption change — anything in `includes/helpers/gb-trust-boundary.php` (`bws_gb_user_can_author_dynamic_data` = THE one place we ask GB whether the current user may author dynamic data, `bws_gb_option_allowed_for_current_user` = the key-scoped second axis, `BWS_GB_TRUST_FALLBACK_READ_FROM`), a call site moving on or off it, the `verify.php` GB-trust-model section (P1 `applies` / P2 restricted save / P2c the enabled-set scope of that gate / P3 taint suppression) or its census exemptions, or the per-user gates riding the seam (`bws_site_read_option`, the datetime `'option'` branch in `bws_read_field`, the field-discovery REST `permission_callback` + envelope enqueue)

**Run:** `gb-trust-boundary-test.php`, then against the testbed `verify.php`'s GB-trust-model section

**Fires on:** anything in `includes/helpers/gb-trust-boundary.php`, a call site moving on or off it, the `verify.php` GB-trust-model section or its census exemptions, or any of the per-user gates riding the seam.

run `php tools/test/gb-trust-boundary-test.php`, then `verify.php`'s GB-trust-model section against the testbed.

**A RED PIN HERE MEANS "GB MOVED" AT LEAST AS OFTEN AS "YOU BROKE IT", AND THAT CHANGES THE FIRST THING YOU DO.** P1, P2, P2c and P3 in `verify.php` assert propositions about *GenerateBlocks*, not about this plugin: that GB's save-gate `applies` predicate scans a GB block carrying one of our tags, that a restricted user's save of it is refused, and that a tainted source frame renders it empty. Nothing we ship decides any of those. So the correct first response to a failure is to read GB's diff — and the wrong one, specifically, is to change our code until the pin goes green. On this surface that is how a gate gets removed: the pin is not measuring our behavior, so "fixing" it can only mean weakening what it asks.

**What each pin's failure actually says.** P1 red: GB narrowed `applies` — most likely to a tag-name list, which is what it looked like before 2.4.0 — and our tags have left the save gate silently. That is a finding to report upstream and a decision about whether we now want a save-gate rule of our own (we deliberately register none; `docs/gb-constraints.md` §Dynamic data is suppressed by POST SOURCE says why). P2 red with P1 green: the conjunction broke somewhere other than the predicate. P2b red with P2 green is the sharper one — the decision helper still answers "restricted" but a real REST save went through anyway, which means the rule is no longer registered with the gate, `enforced` went false, or the gate is no longer wired to the entry point WordPress saves through. P2b also carries its own control asserting the refusal is the dynamic-data rule's and not an unrelated REST error; that control earned itself on its first run, catching a `rest_cannot_edit` that would have read as a pass. P3 red: the authoritative layer stopped suppressing, which is the serious one, because it is the layer GB's own class doc names as the security boundary while calling the save gate a convenience. P2c red: either GB tied `applies` to the block holding the `{{` (so enabling a core type no longer widens the gate to the whole post), or `bws_core_blocks_allow()` stopped admitting `core/paragraph` into GB's list; read GB's diff and `bws_core_blocks_allow()` before the settings page's note about users without `unfiltered_html`, which states the scope P2c pins (`gb-constraints.md` §Dynamic data is suppressed by POST SOURCE has the measurement). P2c is the one pin here that our own code can turn red, through the enabled set. P2c's REST re-save arm passing while the changed-content arm is refused is what says the byte-identical exemption is alive; the first alone is satisfiable with the gate off. P2c's own controls include the enabled set REPLACED with nothing, which must make the refusal go away; a run with the filter enabling nothing fails the `applies`, the new-post and the REST arms by name (measured 2026-10-28).

**The controls are load-bearing and are not optional decoration.** Each pin ships with at least one arm asserting the OPPOSITE case, because every one of these assertions is satisfiable for reasons that have nothing to do with the property: an empty render satisfies P3 whether or not suppression exists, and a predicate returning true unconditionally satisfies P1. If you add a pin here, add its control in the same edit. P3's untainted-frame control needs a SECOND scratch post rather than reusing one, because GB caches the taint answer per post id per request — reuse makes the suppression arm fail for a reason unrelated to suppression.

**The census's exemption list is the interesting half, not bookkeeping.** §T5 scans `tools/` as well as shipped code, unlike its sibling `gb-output-boundary-test.php`, precisely so that the pins' direct calls to GB have to be written down as exemptions with reasons. A pin routed through our own seam stops measuring GB and starts measuring us. If you add a file that asks GB directly, the fix is a new `$exempt` row carrying the reason — never a looser pattern.

**Only the FALLBACK can go stale, and that asymmetry is why there is one recorded version and not two.** The seam's primary paths call GB's and GB Pro's own public methods, so they cannot drift from upstream by construction. The Pro < 2.7 fallback is a copy of Pro's rule, so it can; `BWS_GB_TRUST_FALLBACK_READ_FROM` records what it was copied from and §T4 pins it against the GB Pro version `env-versions.php` holds. A GB Pro bump therefore fires this trigger as well as the dependency-version one.

## Tag-entry LIFECYCLE or registration-form change

**Trigger (moved from the `CLAUDE.md` table row):** Tag-entry LIFECYCLE or registration-form change — `lifecycle` on a `type:'tag'` entry (the stamp in `MigrationRegistry::register()`, `is_entry_live()`, `get_by_type_and_liveness()`), a tag newly registered under a name a `type:'tag'` entry claims (`bws_register_deprecated_tags()` declares them, the four old datetime tags today), the `hidden` argument and record on `bws_gb_register_tag()`, or a `prefix_removed` key anywhere

**Run:** `entry-lifecycle-test.php`, `migration-order-test.php`, `control-order-test.php`

**Fires on:** `lifecycle` on a `type:'tag'` migration entry (the stamp in `MigrationRegistry::register()`, `is_entry_live()`, `get_by_type_and_liveness()`), a tag newly registered under a name a `type:'tag'` entry claims (`bws_register_deprecated_tags()` is where FW-81 will do it), the `hidden` argument and record on `bws_gb_register_tag()`, or a `prefix_removed` key in an entry or a generator call.

run `php tools/test/entry-lifecycle-test.php`, then `migration-order-test.php` and `control-order-test.php`. The harness runs the real init pass in the bootstrap's order against a capturing stub of GB's registrar (the setup `control-order-test.php` registers with, copied rather than shared), then hands the entries and the `bws_gb_tags_we_registered()` record to ONE function, `check_agreement()`. §1 is the real tree, §2 the placement pin, §3 a violating fixture per assertion through that same function.

**What the run pins.** A tag entry's `lifecycle` is `deprecated` or `retired`, `retired` when absent. A tag registered visibly has no entry, `deprecated` ones included: `deprecated` + listed is forbidden (decided 2026-10-26), so deprecating a tag means hiding it, or making it migration-only, in the same change. A `retired` entry whose tag is registered declares `hidden`. `prefix_removed` appears in no entry and no shipped call. Classification (`is_entry_live()`, `get_by_type_and_liveness()`, `register()`) does not read GB's registry class or our record of it, and the registration boundary does not read `MigrationRegistry`: the two axes are held in agreement by this run rather than by a lookup, so how a tag registers never depends on which entries happen to be registered, or when. What `lifecycle` means is owned by `MigrationRegistry::register()`'s PHPDoc.

**Three assertions are only proven by their fixtures.** Measured 2026-10-24, no tag entry shares a name with a tag we register and no entry carries `prefix_removed`, so "a listed tag has no entry", "a retired entry on a registered tag is hidden" and the `prefix_removed` checks pass on the shipped tree because there is nothing to fail on. §3 feeds each a violating fixture and requires that assertion by name. A green §1 is therefore not evidence about these until FW-81 gives them a population; §3 is. Mutation-checked 2026-10-26: a classifier rewritten to read `GenerateBlocks_Register_Dynamic_Tag::get_tags()` fails the placement pin for `is_entry_live()`, and a `prefix_removed` argument added to the bootstrap's generator call fails the real-tree assertion with `no-prefix-removed-key-in-shipped-calls` in the actual.

**What a green run does NOT prove.** The placement pin reads three named methods; a NEW classifier function is invisible to it until its name is added to the list in §2. It matches `GenerateBlocks_`, `get_tags` and `bws_gb_tags_we_registered` in code outside comments, so a registry read routed through a helper with another name passes. Nothing here renders the settings page: that the registration marker shows the record, and that the boxes hold the same population as before, are the testbed's.

## AI-syntax hint change

**Trigger (moved from the `CLAUDE.md` table row):** AI-SYNTAX HINT change (FW-184) — `includes/helpers/ai-syntax-hints.php` (the hint text, the shared `*` hints, `BWS_AI_SYNTAX_UNHINTED_TAGS`), or the GeneratePress-active add in `bws_gb_register_tag()` (`includes/helpers/gb-registration-boundary.php`); ALSO any new or removed value on a hinted option: a chain root or step (`BWS_FOLD_STEP_TYPES`, a selectable root), a `use` value, a `linkTo` target (`bws_get_link_options()`), or a tag newly registering a hinted option

**Run:** `php tools/test/ai-syntax-hint-test.php`

The hints are invisible to authors and to the editor, so no one sees one go stale. `tools/test/ai-syntax-hint-test.php` is the only thing that notices.

**A clean run proves the hints are well-formed, not that they are true.** It holds every example against the registered keys and values, the byte budget, text `sanitize_text_field()` leaves unchanged, and that no example teaches a field read. It cannot read what a hint claims a value does: a change in what `parent` means fails nothing. Render the examples through `bws render-tag` on the testbed when the wording or the behavior moves, and for a shared hint do it on each tag it lands on, since the harness only proves the option exists there.

**A REVIEWED VOCABULARY failure means re-read, not re-record.** A new or removed value on a hinted option fails that section by name. Re-read the hint against the new value, change it if it should teach the value or say in the commit why it should not, and only then update the list. Updating the list alone clears the failure and defeats the pin.

**Hint text is user-facing prose:** surface it for review before committing.

## `{{table}}` editor stylesheet change

**Trigger (moved from the `CLAUDE.md` table row):** `{{table}}` editor STYLESHEET change — the preview payload (`bws_table_editor_payload()` / `bws_table_style_source()` in `table-helpers.php`, the `style_src` key on `bws_table_columns()` records, the `data-bws-table-style` attribute and its REST gate in `bws_table_html()`) or its reader `assets/js/table-editor-style.js`

**Run:** `table-editor-payload-test.php`, `table-editor-style-test.js`, `table-style-twin-test.php`; then the `table-test-matrix.md` TE6 row in the testbed editor

**Fires on:** the preview payload (`bws_table_editor_payload()`, `bws_table_style_source()`, the `style_src` key on `bws_table_columns()` records, the attribute and its REST gate in `bws_table_html()`) or its reader `assets/js/table-editor-style.js`.

**A clean run proves the two halves agree, not that the editor shows it.** `table-editor-payload-test.php` holds the payload's content and that only a styled table in a REST request carries it. `table-editor-style-test.js` hands every `rules` case of the twin corpus to the PHP builder and requires the injected text to equal it, over a DOM stub. Neither can reach what a real canvas does: whether GB's replacement route returns the attribute past kses, whether the canvas is an iframe, and whether React re-rendering a block leaves the stylesheet in place. Those are the testbed's: `table-test-matrix.md` TE6, in the editor, as an administrator.

**The REST arm is measured through GB's own route.** Call `generateblocks/v1/dynamic-tag-replacements` in-process (`rest_do_request()`, `REST_REQUEST` defined, `bwsEditorPreview` in the context) for a tag taken from `/matrix-table/`, as the administrator and again with `unfiltered_html` removed, and read the attribute off the replacement. A `render-tag` run does not go through GB's kses, so it cannot see this defect at all.

**A payload change is a security change.** The payload is data a replacement can carry, so the script re-validates every value in it through the twin, and puts only a scope class of the PHP shape in a selector. A change that lets a payload value reach a stylesheet without that pass needs the forged-value cases in the node harness extended first, and the harness mutation-checked (loosen the check, confirm the suite fails).

## New/changed editor preview text

**Trigger (moved from the `CLAUDE.md` table row):** New/changed editor preview text (a `bws_build_preview_label` case)

**Run:** `editor-tag-previews.md` (markers/field-part/warning/example rows) + run `php tools/test/preview-label-test.php`

## Phone normalize / render / settings change

**Trigger (moved from the `CLAUDE.md` table row):** Phone normalize / render / settings change (`bws_phone_normalize_tel` + sub-helpers, `bws_base_phone_resolve_value` = the read seam `{{try_phone}}` shares since FW-136, `bws_phone_callback` = the shell over it, `bws_phone_render_one`, phone settings/preview)

**Run:** run `php tools/test/phone-normalize-test.php` (algorithm) + `tools/test/phone-test-matrix.md` rows against the testbed (`bws render-tag` / matrix pages; [docs/testbed.md](testbed.md))

## Datetime READ CONTROL change

**Trigger (moved from the `CLAUDE.md` table row):** Datetime READ CONTROL change (`assets/js/datetime-read-control.js` = the `key` list of reads, `bws_get_datetime_reads_option()` + `BWS_DATETIME_MAX_READS` = its definition, the Type filter's GROUPS: `bws_field_type_groups()` / `window.bwsFieldTypeGroups` / the group arm and the `sharedFilters` prop in `field-combo-control.js`, or `option-nodes.js` = the `<optgroup>` builder the field picker and the fold control's source picker share; or the focus hand-off after an Add, Remove, Add Time Field, or Remove Time Field press, i.e. `assets/js/focus-after.js` and the `data-bws-focus` markers)

**Run:** `datetime-read-control-test.js`, `field-combo-control-test.js`, `slot-fold-picker-seam-test.js`, `slot-fold-repeater-test.js`, `editor-filter-chain-test.js`, `field-discovery-test.php`, `control-order-test.php`, `focus-after-test.js`; the grouped Type select's render, keyboard navigation and screen-reader announcements are editor-only, measured in the testbed editor

## Text read-seam / link-wrap change

**Trigger (moved from the `CLAUDE.md` table row):** Text read-seam / link-wrap change (`bws_base_text_resolve_value`, `bws_base_text_callback`, `bws_wrap_with_link` / `bws_resolve_link_url`, or a new seam absorber e.g. `{{join}}` slots)

**Run:** `tools/test/text-test-matrix.md` rows against the testbed (`bws render-tag`; [docs/testbed.md](testbed.md))

## Join assembly / slot change

**Trigger (moved from the `CLAUDE.md` table row):** Join assembly / slot change (`bws_join_callback`, `bws_get_join_options`, or any `includes/helpers/join-helpers.php` fn)

**Run:** run `php tools/test/join-template-test.php` (pure Steps 1–5 + wire tokens) + `tools/test/join-test-matrix.md` rows against the testbed; a seam-implicating failure routes to the text matrix

## Image FALLBACK shape change

**Trigger (moved from the `CLAUDE.md` table row):** Image FALLBACK shape change — `bws_media_fallback_id()` in `image-helpers.php` (THE reader of a `fallback` value: `media,<ID>`, a bare id, a legacy URL) and `bws_fallback_is_media_shape()` beside it (THE `media…` shape test the reader, the rewrite and its skip all ask), the `bws-media-picker` write and read-back shape in `image-tag-controls.js` (`window.bwsMediaFallbackShape`), `bws_preview_image_fallback()` in `preview-helpers.php`, or the Migration Tool rewrite `bws_migrate_image_fallback_to_media()` and its skip `bws_image_fallback_skip_reason()` in `deprecated-tags.php`

**Run:** `media-fallback-test.php`, `media-picker-shape-test.js`, `media-fallback-migration-test.php`, `migration-order-test.php`, `report-run-agreement-census-test.php`, `preview-label-test.php`; then against the testbed `text-test-matrix.md` T8.29–T8.32 and `verify-migration.php` §4c

## `{{table}}` assembly / a11y change

**Trigger (moved from the `CLAUDE.md` table row):** `{{table}}` assembly / a11y change (`bws_table_assemble` in `includes/helpers/table-helpers.php`, the caption/wrapper markup, `BWS_TABLE_INLINE_CSS`, or the presentation RULE BUILDER `bws_table_rules()` / `bws_table_style_class()` / `bws_table_rules_css()` and the callback's queue-or-inline step)

**Run:** run `php tools/test/table-assemble-test.php` (pure assembly + caption-gated wrapper + rule builder, stripe counting, once-per-id hashing) + [`tools/test/table-test-matrix.md`](../tools/test/table-test-matrix.md) TB and TP rows against the testbed ([docs/testbed.md](testbed.md)); front-end curl to confirm the footer `<style>` prints once

## `{{table}}` row-production or COLUMN change

**Trigger (moved from the `CLAUDE.md` table row):** `{{table}}` row-production or COLUMN change (`bws_table_callback`'s chain read, `bws_table_serves()` = the DERIVED serves list it hands `bws_base_read_refused()`, `bws_table_columns()` / `bws_table_column_start()` / `bws_table_read_cell()` = the columns as folded slots off the row)

**Run:** run `php tools/test/table-rows-test.php`, then [`tools/test/table-test-matrix.md`](../tools/test/table-test-matrix.md) TB and TK rows (TK = one row-set per resolved kind) and `fold-test-matrix.md` §F22.6 against the testbed ([docs/testbed.md](testbed.md))

## `{{table}}` text-key VALUE change

**Trigger (moved from the `CLAUDE.md` table row):** `{{table}}` text-key VALUE change (`bws_head_args_items` = THE `head,args;head,args` tokenizer, `bws_headed_value_parse` = THE `base;header,x` reader over it, `bws_table_text_value` + the width/color/size validators, `bws_table_stripe_parse`, `bws_table_border_parse` / `bws_table_border_lines` / `bws_table_border_radius_parse`, `bws_table_text_for_cell` = the header/body cascade, all in `table-helpers.php`; or their JS twin `assets/js/table-style-grammar.js`)

**Run:** run `php tools/test/table-text-align-test.php`, `table-style-test.php` and `table-style-twin-test.php`; the key RANKS are the Serialization-order row's

## `{{table}}` presentation CONTROL change

**Trigger (moved from the `CLAUDE.md` table row):** `{{table}}` presentation CONTROL change (`assets/js/table-style-preview.js` = the Live Formatting Preview, drawn from the grammar twin's rule builder `bwsTableStyle.rules()`, so a PHP rule-builder change also reruns `table-style-twin-test.php`; `assets/js/table-style-control.js` = the four composites, the member filter, `window.bwsTableStyleUI`; the column card block in `slot-fold-control.js` behind the fold config's `styleOption`; the `style` visual group in `bws_option_visual_groups()`; `bws_get_table_style_options()`)

**Run:** `table-style-control-test.js`, `table-style-preview-test.js`, `table-style-twin-test.php`, `editor-filter-chain-test.js`, `control-order-test.php`, `slot-options-build-test.php`; sticky, the pinned/compact measurement and the list-over-preview stacking, the combobox, UnitControl-free size field and screen-reader announcements are editor-only, measured in the testbed editor

## Inline-CSS queue / content-extraction change

**Trigger (moved from the `CLAUDE.md` table row):** Inline-CSS queue / content-extraction change (`bws_queue_inline_css` in `content-helpers.php`, or the `ContentProcessor` pure transforms `extract_and_queue_inline_styles` / `strip_block_comments` / `extract_css_from_block_comments` / `strip_dynamic_tags`)

**Run:** run `php tools/test/inline-css-pipeline-test.php` (pure dedupe + extraction regexes)

## Content RE-ENTRY guard change

**Trigger (moved from the `CLAUDE.md` table row):** Content RE-ENTRY guard change — `ContentProcessor::guard()` / `can_process()` / `start()` / `end()` in `class-content-processor.php` (THE stack and the rule that refuses a key), or a read that runs under it: `bws_process_post_content()` (key `post:<id>`) and `bws_post_excerpt_core()` (key `excerpt:<id>`, through `guard()`)

**Run:** `php tools/test/inline-css-pipeline-test.php`, then against the testbed `verify.php`'s self-excerpt section (a REST edit read of the context-header Element, counted in `get_the_excerpt` entries, not memory), `content-test-matrix.md` §CT10 and `php tools/test/page-snapshots.php`; a new key kind or a new caller gets its own row there

## `{{content}}` block-level wrap change

**Trigger (moved from the `CLAUDE.md` table row):** `{{content}}` block-level wrap change — `bws_base_content_resolve_value` (the one exit the wrap sits at), `bws_markup_inline_tags` in `content-helpers.php` (THE inline/block vocabulary, which `bws_markup_has_block_level_tag` and the inline-only core-block strip both ask)

**Run:** `content-block-markup-test.php`, `content-inline-strip-test.php`, then `content-test-matrix.md` §CT9 and `php tools/test/page-snapshots.php` against the testbed

## L2 read-seam change

**Trigger (moved from the `CLAUDE.md` table row):** L2 read-seam change — `bws_read_resolved_source_value` in `field-helpers.php` (THE kind dispatch and the post/0 guard), `bws_read_resolved_source` (the string coercion over it, signature fixed since 1.14.0), `bws_read_field_preserving_arrays` (the array-preserving post read the seam and `bws_get_meta_image_data()` share), or its id-based twin `bws_meta_handler_read_preserving_arrays` (the term image getter, the `refs` step's term arm, the author image core), or the format sibling `bws_read_resolved_source_return_format` (a source's ACF return format by kind), or the field-object lookup under it, `bws_acf_source_field_object` (a repeater row answers off its `fields`; also asked by the `rows` step, by `bws_pipeline_refs_target_kind`, the `refs` step's type check, and by `bws_enclosing_loop_enter`, a query loop's repeater definition)

**Run:** `read-resolved-source-test.php` (§R6 pins the format arms), `datetime-format-test.php`, `user-image-core-test.php`, `loop-item-classify-test.php`, `traversal-pipeline-test.php` (§#184 pins the `refs` type check), then `fold-test-matrix.md` §F27 against the testbed

## Resolved-source SHAPE change

**Trigger (moved from the `CLAUDE.md` table row):** Resolved-source SHAPE change — a key added to or removed from what a step's coercer produces: `bws_pipeline_rows_to_sources` (the `fields` key a repeater row carries, built by `bws_pipeline_row_fields` and read by `bws_acf_source_field_object`), `bws_pipeline_ref_to_posts` or `bws_pipeline_terms_to_sources`, all `traversal-pipeline.php`, plus the file-header typedef that states the shape

**Run:** `traversal-pipeline-test.php` (its expectations ARE the shape — a key added, removed or reordered fails it by name), `fold-chain-compile-test.php`, `read-resolved-source-test.php` §R6 (the consumer, on hand-built rows)

## Base-tag TITLE or DESCRIPTION change

**Trigger (moved from the `CLAUDE.md` table row):** Base-tag TITLE or DESCRIPTION change — a `title` or `description` key on a base tag's registration or its template descriptor, `TagTemplateRegistry::TRY_DESCRIPTION_OPENING` (the shared opening of every generated `try_` description), the README tag overview's "Description" and "Picker name" cells, or the `Try: %s` format

**Run:** `php tools/test/tag-description-test.php` (lint + README tie; requires the real registration files and `README.md`), `control-order-test.php` (pins two `try_` titles)

## Query-loop ITEM RECOGNITION change

**Trigger (moved from the `CLAUDE.md` table row):** Query-loop ITEM RECOGNITION change — `bws_classify_loop_item` and the three shape readers beside it (`bws_loop_item_term_id` / `bws_loop_item_user_id` / `bws_loop_item_post_id`, the last with its `bws_loop_item_url_key` comparison) in `field-helpers.php`, `bws_read_field`'s no-id refusal (a falsy id reads nothing, whatever the loop item is), the shape returned by `bws_get_loop_item_context`, or step 2 of `bws_resolve_base_source` (which maps a recognized kind onto a source kind); also the ENCLOSING LOOPS a query loop's repeater row gets its `fields` from (`includes/helpers/enclosing-loops.php`: `bws_enclosing_loop_enter` / `_leave` on `generateblocks_looper_render_loop_items` at 9 and 11 in `hooks.php`, `bws_loop_row_fields` = the guard, read by `bws_capture_ambient_signals`), and `bws_base_reads_rows` (which tags a family's row arm reads)

**Run:** `enclosing-loops-test.php`, `loop-item-classify-test.php`, `traversal-pipeline-test.php`, `loop-test-matrix.md` §QL7 + §QLP + `context-test-matrix.md` §C-PROD rows against the testbed

## Collapsing-capability change

**Trigger (moved from the `CLAUDE.md` table row):** Collapsing-capability change — `takes_first_usable` on a template record, the selector (`bws_read_bounded_sources` in `field-helpers.php`) or a consumer swap, the `$ignore_limits` thread (`bws_fold_chain_to_steps` → both assemblers → `bws_base_source_ids_of_kind`), the editor suppression conditional, or the `bws-fanning-advisory` control

**Run:** `read-bounded-sources-test.php`, `fold-chain-compile-test.php`, `control-order-test.php`, `editor-filter-chain-test.js`, `fold-test-matrix.md` §F15

## OLD-DATETIME-TAG rewrite change

**Trigger (moved from the `CLAUDE.md` table row):** OLD-DATETIME-TAG rewrite change (FW-81: `datetime_single`/`datetime_range` and their `try_` forms becoming `{{datetime}}`/`try_datetime`) — `bws_datetime_legacy_reads_rewrite()` / `bws_datetime_legacy_range_is_end_only()` in `datetime-tags.php` (THE rewrite rule both paths share), `bws_datetime_legacy_tag_map()` / `bws_datetime_legacy_plan()` / `bws_migrate_datetime_legacy_tag()` in `deprecated-tags.php` (the Migration Tool's plan and run), or the mount twin `legacyRewrite` / `legacyHold` in `assets/js/datetime-read-control.js`

**Run:** `datetime-migration-test.php` (drives the JS twin over `datetime-mount-corpus.json`), `report-run-agreement-census-test.php`, `entry-lifecycle-test.php`; then against the testbed `verify-migration.php` §4b and `php tools/test/page-snapshots.php` (reseed after, it mutates the corpus)

## Option-migration ORDER change

**Trigger (moved from the `CLAUDE.md` table row):** Option-migration ORDER change — adding, removing or moving a registration in `bws_register_option_migrations()` (`deprecated-tags.php`), or a new comment there that states one entry runs before or after another

**Run:** `migration-order-test.php`; a new constraint gets a pair in it, not only a comment

## Scan-report CHANNEL change

**Trigger (moved from the `CLAUDE.md` table row):** Scan-report CHANNEL change — `TagConverter::report_channels()` (the two channels' site-wide assembly + the D40 exemption line), `TagConverter::classify_tag()` (THE per-string verdict: which channel a stored tag lands in, the skip-before-ownership ORDER, and whether it counts as work at all), `scan_content()`'s present-versus-will-change split (`option_present`), `TagConverter::ajax_ownership_optin()` = the ONLY writer of the opt-in set, either channel's wording map, or the render half (`renderChannels` / `declinedRow` / `hasMigratableWork` in `admin-tag-scanner.js`, the three section wrappers in `class-settings-page.php`)

**Run:** `migration-report-test.php` (the verdict and the rows built on it), `report-run-agreement-census-test.php` (the same rule on the shipped entries, plus a census when given one), `converter-ownership-test.php` §O4/§O7, `fold-migration-test.php` §M13, `modifier-base-migration-test.php` §V7

## Block-widget SCAN ROW or WRITE change

**Trigger (moved from the `CLAUDE.md` table row):** Block-widget SCAN ROW or WRITE change (FW-73) — `bws_block_widget_rows()` / `bws_block_widget_rows_of()` = THE enumeration of block widget instances (the core-block survey runner, the Migration Tool's scan and the widget write all read it), `bws_block_widget_placements()`, `TagConverter::scan_widgets()` = the widget rows, `TagConverter::scan_content()` = the per-string report both row kinds share, with the row's `locations` read off the located walk, the `kind` discriminator on a scan row, `TagConverter::parse_row_ids()`, `migrate_widget_option()` / `migrate_widgets()` = the widget write (one fresh read, one write, backup first), `restore_widget_option()` = THE restore rule (a restore never overwrites a widget edited since the run; the axis is its PHPDoc), `restore_widgets()` / `widget_backup_line()` / `ajax_restore_widgets()`, `WIDGET_BACKUP_OPTION`, or the widget arm of `renderResults` and the Restore block in `admin-tag-scanner.js`

**Run:** `widget-scan-test.php` (requires the real WP block parser, `$BWS_WP_CORE_DIR`), `widget-migrate-test.php`, `migrate-string-test.php`, `core-block-survey-test.php`, `converter-ownership-test.php`; then against the testbed `core-block-test-matrix.md` §CB6 (CB6.6 to CB6.12, and CB6.15 for `locations`) and `verify-migration.php` §5

## Core-block CLASSIFICATION change

**Trigger (moved from the `CLAUDE.md` table row):** Core-block CLASSIFICATION change (FW-156) — `bws_core_block_kind()` in `link-helpers.php` (THE block-name to content-kind map, with `BWS_CORE_BLOCK_KINDS` the list of kinds; `bws_core_block_is_inline_only()` / `bws_core_block_is_link()` ask it, and it asks `bws_core_blocks_declared_kinds()` for a name the map lacks), or any site that asks it: `bws_content_strip_for_host()` + `bws_markup_strip_to_inline()` (the `{{content}}` strip, in the base shell and the `try_` content-slot arm, and the link refusal at the top of both), `bws_host_unlinked_options()` (the link rewrite, at the top of seven shells), the inline-only refusal in `bws_table_callback()`, or the settings list's per-row Holds and Tag limits cells (`bws_core_blocks_picker_cells()`)

**Run:** `core-block-classification-test.php`, `content-inline-strip-test.php`, `button-host-unlinked-test.php`, `table-rows-test.php`, `core-block-picker-test.php`, `content-block-markup-test.php`; then against the testbed `core-block-test-matrix.md` and `php tools/test/page-snapshots.php`

## Core-block ENABLED SET, GB allowlist or loop-key change

**Trigger (moved from the `CLAUDE.md` table row):** Core-block ENABLED SET, GB allowlist or loop-key change (FW-156) — `bws_core_blocks_clean()` / `bws_core_blocks_enabled()` (THE enabled set and its `bws_dynamic_tags_core_blocks` filter), `bws_core_blocks_filter_result()` + `bws_core_blocks_parse_filter_result()` + `bws_core_blocks_resolved()` (the filter's one run per request, parsed into names and declared kinds, memoized; `bws_core_blocks_reset_memo()` clears it, `bws_core_blocks_declared_kinds()` reads the kinds half), `bws_core_blocks_allow()` + `bws_core_blocks_gb_native()` (the `generateblocks_dynamic_tags_allowed_blocks` hook), `bws_core_blocks_add_loop_context()` (the `init` pass), the `core_blocks` line in `sanitize_settings()`, or their registrations in `hooks.php`

**Run:** `core-block-tags-test.php`, `core-block-picker-test.php`; then against the testbed `verify.php`'s P2c (the picker's `unfiltered_html` note states the scope it pins), `core-block-test-matrix.md` and `php tools/test/page-snapshots.php` (nothing selected must stay byte-identical)

## Core-block SURVEY change

**Trigger (moved from the `CLAUDE.md` table row):** Core-block SURVEY change (FW-156) — `bws_core_blocks_survey_walk()` (the LOCATED walk, FW-73: one record per tag occurrence, carrying category, migratable flag, block type, container, ordinal and stored string) and the helpers beside it in `core-block-survey.php` (`_count` = the survey as a count over the records, `_classifier` = THE one source of `migratable`, for the K total and the Migration Tool's "Found in:" list alike: a tag the Migration Tool would rewrite, and a tag it declines carries no flag (the axis is the function's PHPDoc); `_cell`/`_merge`/`_clean` carry the per-block `migratable` count through the stored scan, `_clean`, `_run`, the AJAX reply), the row counts (`bws_core_blocks_survey_count_html()`) and the scan area's status line (`bws_core_blocks_survey_status()` = the sentence, with K summed from the listed rows' `migratable` like the two totals, `bws_core_blocks_survey_status_html()` = the sentence with the Migration Tool link, K = 0 leaving the clause out), or the Save confirmation in `assets/js/block-picker.js`

**Run:** `core-block-survey-test.php` (requires the real WP block parser, `$BWS_WP_CORE_DIR`), `located-walk-test.php` (same parser, plus the real `TagConverter`), `core-block-picker-test.php`, `core-block-picker-test.js`; the scan, the Migration Tool link's scroll (`core-block-test-matrix.md` CB6.13, CB6.14) and the Save prompt are measured in the browser on the testbed

## Release finalized

**Trigger (moved from the `CLAUDE.md` table row):** Release finalized (the CHANGELOG `## [Unreleased]` section becomes `## [x.y.z] — <date>`)

**Run:** `grep -rn 'UNRELEASED' README.md docs/ CONTEXT.md --exclude-dir=design-history` and strip every marker, except in `docs/future-work.md`'s Closed / Retired ledger, where a marker stands in for the version and is REPLACED by the chosen one; then `grep -rn -e '-unreleased)' README.md docs/ CONTEXT.md --exclude-dir=design-history` and drop the suffix from every anchor link a stripped heading marker produced; `grep -rnE '(@since|Added in) +Unreleased'` and replace each version placeholder with the chosen version; rename readme.txt's `= Unreleased =` upgrade notice to it; where docs already name the version the cycle was decided to ship as (a "next minor" written out as a number), grep `docs/` + `CONTEXT.md` for that number and correct it if the chosen version differs. All in the same commit as the version bump

## Falsy-replacement guard change

**Trigger (moved from the `CLAUDE.md` table row):** Falsy-replacement guard change — either branch of the `generateblocks_dynamic_tag_replacement` filter in `includes/hooks.php` (the bare `'0'` pad, the `as:alt` pad), or its scope

**Run:** `verify.php`'s zero-guard section (the two-arm byte pin + the T5.2 no-comments assumption), then `php tools/test/page-snapshots.php` against the testbed — the guard's visible rows are text matrix §T5, all on `/matrix-post-meta/`

## GB output-BOUNDARY change

**Trigger (moved from the `CLAUDE.md` table row):** GB output-BOUNDARY change — `BWS_GB_TAG_OUTPUT_OPTIONS` (the option keys GB's own output pipeline consumes), its recorded `BWS_GB_TAG_OUTPUT_OPTIONS_READ_FROM`, or `bws_gb_tag_output()` in `includes/helpers/gb-output-boundary.php`; also a call site moving on or off it, or a change to `bws_safe_content_output()` in `content-helpers.php` (the one caller that LAYERS its own unsets on top of the boundary)

**Run:** `gb-output-boundary-test.php`, then against the testbed `fold-test-matrix.md` §F11b (visible row F11b.3b) and `text-test-matrix.md` §T5 (visible row T5.1b, the zero-plus-fallback pin), both on `/matrix-post-meta/`
