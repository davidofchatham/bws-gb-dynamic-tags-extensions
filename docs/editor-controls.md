# Editor Controls

Owner doc for the plugin's custom editor-control architecture: the `bws-*` control pattern, the
`tagSpecificControls` seam every control injects through, `setState` param authority + the
`delete`-omit idiom, the composite "two controls one key" pattern, dynamic labels / entry
filtering / reconcile-on-`src`-change, the option-group **wrapper** (`_group`/`_group_lead` +
`option-group.js`'s CSS-joined run, lead-boxes-alone, captions-belong-to-controls), the
wrapper-keying/node-lessness invariants every filter in the `tagSpecificControls` chain must
honour, and the folded-slot control's (`assets/js/slot-fold-control.js`) compaction mechanics and
registration/resolution flow.

Schemas (option names, labels, values, conditionals) stay in
[`docs/tag-reference.md`](tag-reference.md) — this doc owns *mechanism*, not the option catalog. **The
line is the OPTION KEY:** a row with a key is catalog and belongs there; a row describing a control,
or a POSITION INSIDE A VALUE (a chain step's slug, its arg, its `limit(N)` token), is mechanism and
belongs here. Stated because the first cut of this doc took the catalog with it and had to be
handed back.
GB-imposed facts stay in [`docs/gb-constraints.md`](gb-constraints.md). Load-bearing invariants
scoped to one function/class live as PHPDoc on that function/class; this doc is for invariants that
cross several files or several tag families. The field-discovery **mechanism** is NOT here — it is decoupled to
`field-selector.md` (own ship/lifecycle); its `bws-field-combo` control + REST endpoint own their
invariants via the spec issue → PHPDoc on ship. What that mechanism *emits* is a different thing:
[§Field configuration note](#field-configuration-note) is here, beside the chain-step control that
renders it.

---

## Custom editor controls registered

Registered via the `generateblocks.editor.tagSpecificControls` JS filter. Each entry maps a custom option `type` string (referenced in PHP option definitions) to a React control:

| Control type | Renders | Source file | Used by |
|---|---|---|---|
| `bws-media-picker` | `wp.media()` modal; persists `media,<ID>`, and reads a bare attachment ID or a pre-1.7.3 URL back to the same picture (the shape is `window.bwsMediaFallbackShape`; re-fetches preview URL via `wp.data` `core` `getMedia(id)`) | `assets/js/image-tag-controls.js` | `image`, `try_image` fallback |
| `bws-as-size` | Composite: return-mode `SelectControl` + a size `SelectControl` shown only under `url`. Owns the whole `as` token, folding size into its value (`as:url,medium`; nullary modes serialize bare). Size enum + pretty labels localized from PHP (`window.bwsImageSizes` ← `bws_get_image_size_options()`). Last-picked size stashed in React state so `url→alt→url` restores it (wire stays model-pure). Replaces GB's native `as` select AND `image-size` control. | `assets/js/as-size-control.js` | `as` on `image`, `try_image` |
| `bws-format-input` | TextControl that escapes `:` / `\|` on save and unescapes for display, so format strings containing colons (e.g. `g:i A` time tokens) survive GB's JS `parseTag()` round-trip. Its placeholder is the option's `placeholder`, unless the option carries a `placeholders` map keyed by the live `as` value and that map has the current value (the datetime `format`: date-only and time-only styles) | `assets/js/format-input-control.js` | `format` on `datetime_single`, `datetime_range`; `fixed` on the text and contact leaves (`bws_get_text_field_options()`, `bws_get_contact_field_options()`), so wherever those leaves are read; `subject` on `email`, `try_email` |
| `bws-slot-fold` | The slot REPEATER: owns one folded slot value whole (source chain + field read + per-slot options), parsing and emitting it only through the grammar twin `assets/js/slot-fold-grammar.js`. Explicit add/remove slot count; removal compacts, materializing carried axes first so a `same` backreference cannot silently re-point. Renders `bws-field-combo` against a synthetic context for the field pickers (the shipped control is unmodified). Every enum, label and noun arrives on the PHP option definition's `fold` sub-array from `bws_build_fold_slot_options()` — the control hand-authors no vocabulary. Recovers legacy flat keys at mount and rewrites the slot on first commit, on a container that has a flat era (`flatAxes` non-empty). | `assets/js/slot-fold-control.js` | folded slot keys `A`, `B`, … on `{{join}}` and `try_*` (v1.17.0), and `{{table}}`'s columns, which never had a flat era. Three read SHAPES, all read off the derived config rather than the container name: kind enum + picker, picker alone (a key axis with no `use` enum), or no read at all. See [§Folded slot wire](tag-reference.md#folded-slot-wire-multislot-containers) |
| `bws-src-chain` | The BASE tag's source chain: a root plus ordered fanning steps, each with an optional per-step limit. Renders the SAME step component the folded-slot control uses (`window.bwsSlotFoldRepeater.chainSteps`) — a second renderer is where a hand-authored third spelling of `terms` gets in. Every enum, label, noun and slug map arrives on the PHP option definition's `fold` sub-array from `bws_build_src_chain_option()`. Reads a legacy tag's flat `src`/`ref`/`srcTermIn` as the chain they describe (display only, so a cancelled modal leaves stored wire untouched); the first commit writes chain wire, deletes the flat siblings, and carries the limit the old spelling implied onto the STEPS (`limit(1)` on each fanning step, visible in the step's own Limit field; an author's tag-level `limit` MOVES onto the last fanning step rather than staying behind) — because chain wire defaults to unlimited and a conversion that wrote nothing would fan the tag out under the author's hands. One mapping, `bws_fold_chain_apply_legacy_limit()`, shared with both migration paths so a converted tag and a scanned one are byte-identical. Edits the SOURCE only; the base tag keeps its own `use`/`key`. | `assets/js/src-chain-control.js` | `src` on `text`, `content`, `title`, `permalink`, `image`, `email`, `phone`, `datetime_single`, `datetime_range`. `{{table}}`'s tag-level `src` (its rows are the chain's tail). NOT on `try_*` — it derives its own surface from the root enum, and a slot authors its chain inside its folded value |
| `bws-fanning-advisory` | Display-only, group-end advisory for the collapsing tags: one line at the end of the source box, shown only when the tag's chain actually fans (the grammar twin of `bws_fold_chain_fanning_steps()`). The copy arrives on the PHP option definition (`help`); the control writes nothing and its option (`srcFanNote`) is never serialized. The filter nulls it on a non-fanning chain so the group wrapper never draws an empty member. Mechanism: [`editor-controls.md` §Group-end fanning advisory](#group-end-fanning-advisory). | `assets/js/src-chain-control.js` | `srcFanNote` on `content`, `permalink`, `image` (the `takes_first_usable` templates — [§Collapsing tags](tag-reference.md#collapsing-tags-first-usable-source)) |
| `bws-table-sizing`, `bws-table-typography`, `bws-table-stripes`, `bws-table-borders`, `bws-table-style-member` | `{{table}}`'s presentation, as four composites that each commit their keys in ONE `setState`: Sizing and Width (`layout` + `width`), Typography (the six text keys at Table and Header), Stripes (`stripe`), Borders (`border`, with `borderRadius` committed in the same `setState` when the radius changes and left alone otherwise). The other keys register as `bws-table-style-member`, which the filter renders as nothing: a second control for one key is a second place to edit it. All eleven register contiguously in the `style` visual group, so the option-group wrapper joins the four composites into one box. Input mechanics (the combobox, hint row, units, placeholders, checkbox pickers, repair): [§`{{table}}` presentation controls](#table-presentation-controls). Every validator, the `head,args;head,args` reader and the cascade come from `table-style-grammar.js`, the twin of `table-helpers.php` (held by `table-style-twin-test.php`); lists arrive as `window.bwsTableVocab`, the saved stripe default as `window.bwsTableDefaults`. Exposes `window.bwsTableStyleUI`, which the column card in `slot-fold-control.js` renders (Column Width beside the header text, alignment, and Custom Column Text Styles), gated on the fold config's `styleOption`. | `assets/js/table-style-control.js` + `assets/js/table-style-grammar.js` | `layout`, `color`, `stripe` (composites); `width`, `fontSize`, `fontWeight`, `fontStyle`, `textAlign`, `textTransform` (members) on `{{table}}`; column tokens inside the folded slot keys |
| `bws-table-style-preview` | `{{table}}`'s Live Formatting Preview: a display-only lead member of the `style` box, a thumbnail of the table the tag string describes (sizing, width, alignment, typography, stripes, every column's width and text tokens, a miniature of each header's text). It decides nothing: its rules come from `bwsTableStyle.rules()`, the JS twin of `bws_table_rules()` (held by `table-style-twin-test.php`), and only rescales `width` lengths and drops `font-size` to fit a small box. Its option (`stylePreview`) has no value and is never serialized. Sticky by default: the option-group wrapper itself sticks (`:has()` on the child, because members are flat siblings in the modal column), `top:-4px` cancels the modal content's 4px padding, opaque, z-index 3 under a focused combobox's 5 so an open suggestion list paints over it. Compact (two body rows) while pinned, with the wrapper's `margin-bottom` holding its full flow height. Pinned is measured on scroll, not assumed. The Sticky switch is UI-only, kept in `localStorage` under try/catch (default on), never in the tag string. The thumbnail is `role="img"` with a label; the switch is a native checkbox named "Toggle sticky preview". | `assets/js/table-style-preview.js` | `stylePreview` on `{{table}}` |
| `bws-field-combo` | Discovery-backed field picker: a searchable `ComboboxControl` over the field envelope inlined as `window.bwsFieldEnvelope` (assembled once per editor load from the REST route `bws-dynamic-tags/v1/fields`, no runtime fetch), plus two `SelectControl` filters above it (**location** — a path tree `Post/Term/Site fields › group › container`, container fields flagged `(repeater)`/`(group)`; **type** — ACF type or "Loop fields"). Flat list, one row per `(kind, key, label)`; a key in several groups collapses and shows under each, distinct labels stay separate. Serializes the **bare key** as a plain string (option `value` is a private merge key; the `valueToKey` map strips it in `onChange`), so it is a pure render swap for the old `text` input. Free-text via a synthetic "Press Enter or select this to use custom key" option (Enter commits it only when no listed field still matches the typed text; a stored key discovery never found comes back as editable text on focus, where WP would blank it); clear via `allowReset`. Reads optional `dynamicLabel` (label tracks the active location's group/kind) and `labelPrefix` from PHP option config. Composes with the conditional-options filter (`if (!element) return element`). Offered keys are filtered through `GenerateBlocks_Dynamic_Tag_Security::DISALLOWED_KEYS` server-side (offered ⟺ resolvable). | `assets/js/field-combo-control.js` + `includes/rest/field-discovery.php` | `key` (base/content/email/phone), `ref`, `linkKey` (`labelPrefix:'URL'`), datetime `timeKey`/`startKey`/`startTimeKey`/`endKey`/`endTimeKey` (the old tags; the merged tag's `key` is `bws-datetime-reads`, which mounts this control), and their `N-` per-slot try_ equivalents. Its Type filter lists GROUPS and a control that owns several pickers can share one filter pair: [§Field picker: type groups and shared filters](#field-picker-type-groups-and-shared-filters). |
| `bws-datetime-reads` | The `key` option of `{{datetime}}`, and the read of EACH SLOT of `try_datetime` (a slot card mounts the same component, so `try_datetime` registers no tag-level `key`), as a LIST of reads (it also writes `use` when a verb is among them): one `;` entry per FIELD read (a verb read takes none), each read a field or a verb, and in each read a primary field picker plus an optional time field picker (the `+` pair) held behind Add Time Field until the read has one. Add (to `max` reads) and Remove, with the four slot-repeater concepts carried over without its machinery, each a shipped bug there once: Add writes an explicit seed (`;`, never a reveal), an absent `key` DISPLAYS as the one empty read it spells, removal compacts, and Add gates on availability. One Location filter and one Type filter serve every picker. Every label, heading and count arrives on the option definition (`bws_get_datetime_reads_option()`; a slot gets it as `readsOption` on its fold config). Mechanism: [§Datetime read control](#datetime-read-control). | `assets/js/datetime-read-control.js` (+ `assets/js/option-nodes.js`, the shared `<optgroup>` builder both the field picker and the fold control's source picker use) | `key` on `datetime`; the read inside each `try_datetime` slot (`bws-slot-fold`, fold `perSlotReads`) |

Image size selection is the `bws-as-size` composite (above) as of v1.16.0 — GB's native `image-size` support is dropped and size folds into the `as` value (see [§`as` serialization opt-out + `as`+`size` fold](tag-reference.md#as-serialization-opt-out--assize-fold-image-try_image)). (History: a `bws-img-size` ComboboxControl was tried then retired mid-1.6.0 for GB's native support; the fold now retires the GB control in turn.)

One control is composed rather than registered through the filter: `bws-entity-picker`, a chain root's argument picker. See [§First-step menu order and the entity picker](#first-step-menu-order-and-the-entity-picker).

---

## Source and field control mechanics

What the editor RENDERS for the shared option groups: which component owns a group, how its controls
behave per slot, and what a chain step's controls edit. The option **catalog** those controls
serialize — names, labels, help text, values, conditionals — is [§Shared option
groups](tag-reference.md#shared-option-groups) in `tag-reference.md`. The line between the two is the
one [§Chain step controls](#chain-step-controls) already draws: a row with an option KEY is catalog,
a row describing a control or a POSITION INSIDE A VALUE is mechanism.

### Source control — per-slot UI and serialization

In a **multislot** container (`try_*`, `{{join}}`, `{{table}}`) the same source axis lives inside the
folded slot value as a chain — `src(refs,office;terms,category)`, [§Folded slot
wire](tag-reference.md#folded-slot-wire-multislot-containers) — so the `N-`prefixed keys the catalog
lists for slot 2+ are **legacy wire** (registered through v1.16.x, still read by the renderer, never
written).

**Every chain-authoring surface picks its source from the first-step menu** — each entry, its label and what it writes, per surface, is [§First-step menu](#first-step-menu-order-and-the-entity-picker) below. What each root resolves to is [§`src` option values](tag-reference.md#src-option-values) and each step [§Source CHAINS](tag-reference.md#source-chains-1170); the editor-preview segment each one produces is [`editor-tag-previews.md`](editor-tag-previews.md).

**One flat `src` select survives: `{{call}}`.** Its source set is closed to post-yielding values (`bws_call_source_option()`), so it renders a plain select of Current Context (stripped default) and Posts in Reference/Relational Field (`ref`, which shows the `ref` field-key option), not the chain control.

**Control composition.** The composite pattern this doc's preamble names — one key, two widgets — is currently unexercised. `srcTermIn` was its instance: a combined `bws-term-hop` control (CheckboxControl + ComboboxControl) whose taxonomy slug encoded both "term step on" and which taxonomy, replacing the prior `srcTerm` + `tax` pair in v1.6.0. The control was retired in v1.21.0 (FW-67) once every chain source had absorbed the key and the two families that authored it flat were gone; the key itself is still read, and is authored today as a `terms` step inside the source chain. `sep` is alone in the source group on a `try_` tag, so it renders **unboxed** there: the attempts are that tag's source and draw their own boxes.

**The reverse composite — one control, several keys — is exercised by `{{table}}`'s presentation controls** ([§`{{table}}` presentation controls](#table-presentation-controls)). Where "two controls, one key" folds two widgets into one value, these let one control own several keys and commit them in ONE `setState`, so a stored tag never passes through a half-written state (precedent: `convertUpdate` in `src-chain-control.js`). The keys a composite writes but does not lead register as `bws-table-style-member`, which renders nothing: a second control for one key would be a second place to edit it.

**The tag-level `limit` is a LIVE READ with a RETIRED CONTROL.** No control on any chain-authoring
tag registers it (v1.17.0,
[#62](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/62)): a limit is stated
where the source is stated, and a chain states its source as steps, so the limit rides the fanning
step. It is **unregistered rather than gated on flat wire** — the mount migrator rewrites a flat tag
to a chain before the panel paints, so a flat-only predicate would be unreachable. Removing a control
never removes an option ([ADR 0004](adr/0004-serialized-tag-string-human-readable.md); GB seeds state
from the tag string, not the registry), so unmigrated flat wire and hand-edited wire keep rendering —
the key's schema is in the catalog for that reason. A flat-select family, whose source is a single
step, is where the key belongs; nothing offers it today.

**A label with no control answers to nothing.** The catalog's historical *Result Limit* was the only
documented limit label while the per-step control had none, so a draft "Limit per source" sat against
it for the whole of 1.17.0 development with nothing to disagree with it
([#95](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/95)). Hence the
strikethrough in the catalog rather than a quiet deletion, and hence the table below.

### First-step menu order and the entity picker

**The first step's menu is grouped, not a flat list.** Top to bottom: the lead entries, the step types under a native "Starting from <lead>" `<optgroup>`, a container's actions, the remaining roots (Current Context when it is not the lead, Specific Post, Specific Term, any other registered root), Site, then roots other plugins register under a native "Integrations" `<optgroup>`. `rootMenu()` in `slot-fold-control.js` decides the order and the grouping; `bws_registered_root_rows()` supplies the `integration` flag that sends a row to the last group.

| Entry | Group | Writes | Base tag (`bws-src-chain`) | `try_` attempt / `{{join}}` field | `{{table}}` column |
|---|---|---|---|---|---|
| Same as Previous Source | lead | `same` | — | `try_` slot 2+ (`{{join}}` copies instead) | — (copy-on-select instead) |
| Tag Source | lead | nothing alone (stripped); `inherit;…` when steps follow | — | every `{{join}}` slot | every column |
| Current Context | lead; in the roots run on a table | nothing at slot 1 (stripped); `current` where it is not the default | ✓ | ✓ | ✓, written `current` |
| Items in Reference/Relational Field | Starting from <lead> | `refs,<field>`, or `refs(terms),<field>` once a Taxonomy field is picked | ✓ | ✓ | ✓, written `inherit;refs,<field>` |
| Terms in Taxonomy | Starting from <lead> | `terms,<taxonomy>` | ✓ | ✓ | ✓, written `inherit;terms,<taxonomy>` |
| Rows in Repeater Field | Starting from <lead> | `rows,<field>` | ✓ | ✓ | ✓, written `inherit;rows,<field>` |
| Copy Previous Column's (or Field's) Source | action | a copy of the previous slot's chain; never `same` | — | `{{join}}` field 2+, while the previous chain is non-empty | column 2+, while the previous chain is non-empty |
| Specific Post / Specific Term | roots | `post,<ID>` / `term,<ID>`, the ID from the entity picker below | ✓ | ✓ | ✓ |
| Specific Media Item | roots | `media,<ID>`, the ID from the media-library picker below; no step can be added after it | `{{image}}` only | `try_image` attempts only | ✗ |
| Site | roots, last | `site` | ✓ | `{{join}}` ✓; a `try_` attempt only where its template sets `try_allow_site_slot` | ✓ |
| *(a registered root)* | roots, or Integrations when flagged | its key | ✓ | ✓ | ✓ |

The group heading is "Starting from Current Context" on a base tag and in `try_`, and "Starting from Tag Source" in a table column and a `{{join}}` slot. Which steps a surface offers is its fold config's `offer`. Root labels arrive on the PHP definition (`bws_base_source_option()`, `bws_registered_root_rows()`), step labels from `bws_fold_wire_vocabulary()`, and the "Starting from Tag Source" heading on the fold config; the control authors only the fallback heading "Starting from Current Context", "Integrations" and the copy action.

**The Specific Post / Specific Term selector is a capped browse list.** Each group (a taxonomy for a term, a post type for a post) lists at most 20 entries in the All view and 100 once a group is chosen, and a caution above the combobox says when entries are cut short; the Post Type / Taxonomy filter and search are how an author reaches the rest. The filter's options arrive inlined as `window.bwsEntityGroups`, so the control renders on mount without a REST call. A missing global falls back to the `groups` the browse response carries, while a present but empty one is trusted. The caps and the request contract live in `includes/rest/entity-lookup.php`, the control in `assets/js/entity-picker-control.js`.

**The picker is `bws-entity-picker`, and it is NOT a `tagSpecificControls` type.** A root's argument is not an option key; it rides inside the chain value's position 0 (`post,<ID>`). So the control registers into `window.bwsRootArgControls`, keyed by name, and the chain step renderer mounts whichever control the selected root's row names in `arg.control` (`CurrentPost` and `TaxonomyTerm` declare `bws-entity-picker`). That makes a root argument render identically on a base tag, a `try_` attempt and a `{{join}}` field, from the one place a chain's root and steps are drawn.

**The Specific Media Item root's argument control is `bws-media-picker`, registered into the same `window.bwsRootArgControls`** (by `assets/js/image-tag-controls.js`, which also owns the fallback's `tagSpecificControls` use of the name). Its value is the attachment id alone (the chain spells `media,<ID>`) and its media frame is not limited to images, because the media item read renders an audio or PDF attachment's own thumbnail. A root that offers no step is named in the fold config's `noStepRoots` (the editor reads the engine's `BWS_FOLD_NO_STEP_ROOTS`), and `offerableSteps()` offers nothing after it: kept apart from the parse-time `roots` kinds, whose entry would OFFER the steps the engine refuses.

**Under a media root the `use`/`key` group is hidden, on the base `{{image}}` and in every `try_image` slot.** The item is the read, so there is nothing to choose. On the base tag the two options carry a `show_if` on `src` (the `not_chain_root:` predicate in `editor-conditional-options.js`, which asks the ROOT of a chain value because `media,57` is chain wire and no literal compare matches it); in a slot the Field group is not drawn (`slot-fold-control.js`). **Switching TO a media root strips the stored `use` and `key`** (the source chain control's `convertUpdate()` on the base tag, `writeChain()` on a slot, which writes the slot's read as absent), so switching AWAY shows the tag's normal default (Field, empty key; on a slot, slot 1's default or the carry-over) rather than a pick the author could no longer see. Which roots count is named once, at `BWS_FOLD_FIXED_READ_ROOTS`'s PHPDoc; the editor reads it as the fold config's `fixedReadRoots`. The group is judged on the slot's OWN chain: a slot that merely carries a media source over from the previous slot (`src(same)`) still draws its Field group. That is a known edge, not a defect to chase: the render still ignores that slot's `use` and `key`, the group is merely drawn.

### Chain step controls

**These rows are POSITIONS INSIDE THE CHAIN VALUE, not option keys.** Every one of them edits part
of a single `src` (or folded slot) value — `src:refs,office,limit(1);terms,category` — so there is
no `limit` option, no `taxonomy` option and no per-step `ref` option to look for in the catalog.
The one `limit` OPTION KEY the plugin has is the tag-level one above, which is a different quantity
with a retired control.

Rendered by one component in both places a chain is authored — the base tag's `bws-src-chain`
control and a multislot container's `bws-slot-fold` slot — so a step reads identically on
`{{text}}` and inside a `{{join}}` field.

**Every string that names a SCHEMA fact arrives on the PHP option definition** — the step enum's row labels, the Relationship Field Key and Repeater Field Key pickers and the whole of the per-step limit control (its per-step labels and both help forms), all from `bws_fold_wire_vocabulary()` / `bws_base_traversal_options()` / `bws_fold_rows_picker_def()`. The control hand-authors none of those; a second copy there is how the image tag's `Return type:` / `Return image as:` labels drifted. The two strings it does author — the step picker's own "Source" label and "Taxonomy" — name the control rather than anything on the wire, so there is no definition for them to disagree with.

| Control label | Position in the chain value | Help text | Shown when |
|---|---|---|---|
| Source | the step's own **slug** — `refs` / `terms` / `rows`, or at step 1 the chain ROOT (`current`, `site`, a registered root, or `same` in a slot ≥2) | — | Every step. The visible label is suppressed on a single-step chain (the group caption already says "Source"); the label still exists for screen readers |
| Relationship Field Key | the **arg** of a `refs` step — `refs,<field>` | ACF relationship or post object field key. | Step slug is `refs`. Same definition the flat `ref` option ships, so the picker reads alike either side of the fold. Picking a field also writes the step's kind qualifier from the field's type ([below](#the-refs-steps-kind-qualifier-is-written-by-the-picker)) |
| Repeater Field Key | the **arg** of a `rows` step — `rows,<field>` | ACF repeater (or meta) field key. The tag reads each row of this repeater. | Step slug is `rows`. Its OWN definition since 1.21.0 (`bws_fold_rows_picker_def()`), not the `refs` one it borrowed while the step was hand-edited wire: a repeater name has only ever lived inside the chain value, so there is no flat option to derive it from. Opens PRE-SCOPED to repeater fields with the filter controls left visible, so a plain-meta repeater (which discovery cannot type) stays reachable |
| Taxonomy | the **arg** of a `terms` step — `terms,<taxonomy>` | — | Step slug is `terms`. Enum = public taxonomies, shipped with the definition |
| Limit Posts Read / Limit Terms Read / Limit Users Read / Limit Repeater Rows Read (per step, and *Limit Terms Read* on a `refs(terms)` step, *Limit Users Read* on a `refs(users)` step; *Limit items read* is the fallback) | the step's **`limit(N)` token** — `refs,office,limit(3)` | *How many items this step reads, in stored order. An item with an empty field keeps its place. Leave blank for all.* — or, where an earlier step fans, *How many items this step reads for each previous-step item, in stored order. An item with an empty field keeps its place. Leave blank for all.* | Every step (never a bare root: a source resolving one entity has nothing to bound). Blank = unlimited; `0` is normalized to blank and never serialized, `-1` parses the same way for hand-edited wire |

**The limit control carries two help forms, chosen by whether an earlier step actually FANS — not by
step position.** Per-step limits are per-input and multiply (`∏ limitₙ`), but where nothing
upstream fans there is exactly one input, so per-input and total coincide and the clause would ask
the author to reason about a distinction that cannot arise. A step at chain position 3 whose
predecessors are all single-valued gets the plain form; an argless fanning step upstream does not
count, because the compiler drops it. The predicate is `bws_fold_chain_fanning_steps()` — the same
one the migrator stamps by and the render seam defaults by — reached in the editor through its
shipped JS twin, never re-derived from the index.

**The limit control is also hidden on a step that does not fan** (`parent`): it resolves one source, so there is nothing to bound. The test is membership in the grammar's fanning-slug list, never a slug named in the control, and a `limit(N)` already in stored wire is neither shown nor rewritten. A step picker that follows `parent` is unscoped, as one that follows `terms` is: neither names a field.

**The limit control is SUPPRESSED on a collapsing tag** — `content` / `permalink` / `image` and their
`try_` slots, the templates whose `takes_first_usable` capability makes the render ignore every
step limit ([tag-reference.md §Collapsing tags](tag-reference.md#collapsing-tags-first-usable-source)).
Suppressed, not reworded: rewording asks the author to read an explanation of why a visible control
does nothing. The mechanism is an **explicit conditional in the shared step renderer** reading
`takesFirstUsable` off the fold config (threaded from the template record through
`bws_build_src_chain_option()` / `bws_build_fold_slot_options()`), never an omitted `limitOption`
vocabulary — an absent config still renders an unlabelled text box, and an explicit conditional
means a template gaining or losing the capability moves the control with no second list to
remember. Stored wire is untouched: a saved `limit(N)` survives the round-trip and applies again if
the tag type changes. Pinned by `control-order-test.php` §8 (which surfaces carry the flag) and
`editor-filter-chain-test.js` (that the flag removes the control).

**The label moved once shipped, too: 1.17.0's *Limit results* became *Limit items read* in 1.18.0**
(the determinism reversal, [ADR 0007](adr/0007-a-limit-counts-usable-sources.md)) — the number
counts items read, and an item whose field is empty keeps its place, so a label promising results
promised what the render no longer does. Label and help only; the option key and stored wire did
not move, so there is no row in `deprecated-tags-options.md`.

**Then the label became PER STEP, in the same release.** A step names what it produces — *Limit
Posts Read* on `refs`, *Limit Terms Read* on `terms`, *Limit Repeater Rows Read* on `rows` — and
*Limit items read* is what a step wears when it ships without one. The noun is AUTHORED on the step
record (`steps[<slug>].limitLabel`, beside the row label it already declares) rather than derived
from the step's `produces` kind: `meta_row` is the engine's word for a repeater row, and deriving
the label would put a naming decision in a map keyed on internals. Which label a step wears is the
step record's answer; the generic string is a fallback, never a composition — the control picks one
or the other exactly as it picks between the two help forms. Pinned by
`slot-options-build-test.php` (registration ships the three nouns) and
`slot-fold-repeater-test.js` (the control reads the record, and falls back when it is absent).

### The `refs` step's kind qualifier is written by the picker

An author never types the qualifier. The Source dropdown holds ONE `refs` row, labeled *Items in Reference/Relational Field*, because the step lands on posts, terms, or users depending on the qualifier and a noun in the row would be wrong for two of the three. The row's stored value is always the slug `refs`, so it is always among the dropdown's options and the select never paints a different row for a stored `refs(terms)` step. That is why no separate "Lands on" picker exists.

Picking a field in the step's picker writes the qualifier from the field's discovered type (`qualifierFor()` in `slot-fold-control.js`; the picker hands its types over as `setState`'s second argument, `field-combo-control.js`):

| Picked | Qualifier after |
|---|---|
| Taxonomy | `(terms)` |
| User | `(users)` |
| Relationship, Post Object | none (a stored one is removed) |
| A key discovery does not know (typed by hand), or a type this control writes nothing for | as it was, so plain meta holding term IDs keeps `refs(terms)` |
| A field whose merged types disagree | as it was |

Only the picked step changes: steps after it stay as stored, and the render refuses what no longer fits, under the control's rule that stored wire shows as stored and only what the author adds is filtered. The qualifier word is written only if the step's vocabulary record lists it (`steps.refs.qualifiers`), so the control never writes a word the render does not know. The base tag's source control and a slot's chain editor share this code, through the one chain editor.

The Limit label follows the qualifier: a step's record may carry `qualifierLimitLabels` (qualifier word to label), and `refs` ships `terms` as *Limit Terms Read* and `users` as *Limit Users Read*. A step stating no qualifier, or `(posts)`, wears its own *Limit Posts Read*.

**A stated kind that disagrees with the field's type says so, with the fix beside it.** A `refs` step whose field the editor can see the type of, and whose qualifier does not match it, shows a sentence under the field picker: *The field holds terms, but this step reads posts, so nothing is returned.* (a Taxonomy field with no qualifier), or *The field holds posts, but this step reads terms, so nothing is returned.* (a Relationship or Post Object field with `(terms)`). A User field takes the same two sentences with *users* for the noun, and its fix reads *Read users instead*. The sentence carries `role="alert"` (on the sentence alone, not the button), so assistive technology is meant to announce it as it appears; the role is pinned, and no screen reader has been run against it. Beside it a link-style button, *Read terms instead* or *Read posts instead*, writes the qualifier the field's type calls for (`kindMismatch()` in `slot-fold-control.js`), leaves later steps as stored, and returns focus to the step. The warning only tells: it changes nothing in the render.

What the editor can see, measured: the discovery envelope (`window.bwsFieldEnvelope`) carries every field's type, and the warning reads it through the picker's own reach rule (`reachableTypes()` in `field-combo-control.js`, beside `reachableLabel()`). So the type is seen at the top level, and inside a row once a `rows` step names the repeater (only that repeater's sub-fields answer). The warning stays silent wherever the type is not settled, which is how plain meta holding term IDs stays quiet, and so does a repeater sub-field named before any `rows` step (the chain has not reached the row). The rules live in `reachableTypes()` and `qualifierForTypes()`, and a pick writes through the same `qualifierForTypes()`, so a warning and a pick never disagree; each silence is pinned by §S2c. The server-built preview text cannot carry this check: it is built from the tag's wire alone, with no entity to ask a field's type of, and its inert-chain reasons stay the wire-decidable ones ([editor-tag-previews.md](editor-tag-previews.md)).

Pinned by `slot-fold-picker-seam-test.js` §S2c (the warning, the fix, and each silence) and §S2b (the real fold control against the real picker: the writes, the kept steps, the label, the one row), `field-combo-control-test.js` F19.7 and F19.8 (the picker's hand-off), and `slot-options-build-test.php` (the vocabulary ships the labels).

Before either shipped label, the control carried a draft label of **Limit per source** for most of
1.17.0's development and was corrected before release
([#95](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/95)) — it sat three
rows below a control labelled *Source* meaning something else, named sources while bounding results,
and stated the per-input rule everywhere except the label. **No author ever saw it, so it is not a
rename**: nothing shipped under it, no CHANGELOG entry describes it, and it has no row in
[`deprecated-tags-options.md`](deprecated-tags-options.md). Recorded here only because what let it
stand that long was the absence of this table. The option key did not move and no stored wire was
rewritten.

#### Group-end fanning advisory

On the three collapsing tags (`content` / `permalink` / `image` — the `takes_first_usable`
templates), one display-only line closes the source group whenever the tag's chain actually fans:

> *This source configuration can match more than one item. Only the first item is read.*

**"Source configuration", not "source", and "match", not "return"** (user, 2026-08-21). *Source*
alone is ambiguous once a source is a root plus steps, and it says one where the author may have
built several; *source configuration* names the whole thing without borrowing the **Source**
control's own label. *Return* is unavailable: **Return As** already labels the image `as` option
and the datetime output option, and **Return Type** a third, so on an Image tag the advisory would
sit a few controls above a box using that word for something else. The modal is load-bearing too —
the line says a chain *can* match several, never that it did ([`CONTEXT.md`
§Language](../CONTEXT.md#language) owns the rule that decides which), so *can match* is true of a
chain that resolves exactly one and a bare *matches* would not be.

It exists because the field configuration note structurally cannot carry this fact: a note is
attached to a FIELD, while fanning is a property of the CHAIN — a `terms` step has no field key for
a note to attach to, and a chain can fan with no multi-value field involved. One advisory at the
group's end covers both holes and the ordinary case alike, once per chain rather than once per
step. The wording states what the author observes and deliberately does not name the rule that
decides fanning — that axis is owned at the predicate (`bws_fold_chain_fanning_steps()`), reached
here through its grammar twin, the same one the limit-control help forms and the migrator's stamp
use.

Mechanics: option `srcFanNote`, type `bws-fanning-advisory`, registered at the end of the source
group with a row in `bws_option_visual_groups()` (an ungrouped control spliced between grouped ones
splits the box). The copy arrives on the option definition (`help`) — the control hand-authors no
vocabulary. The control writes nothing, the option is never serialized, and the filter returns
`null` on a non-fanning chain (the conditional-options pattern) so the group wrapper — which boxes
any non-null element — never draws an empty member. Pinned by `editor-filter-chain-test.js`
(conditional both ways, once-per-chain, composition with the group wrapper) and
`control-order-test.php` §1 (contiguity).

#### Field configuration note

Between the Relationship Field Key control and the step's limit control, a selected field can carry a **field
configuration note**: a statement of what ACF does and does not enforce about how many entries that
field can hold ([#96](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/96)).
It exists because three facts that change what a `refs` step returns are invisible from the tag
modal — ACF's Max Posts is not enforced on any write path (`validate_value()` has a `min` branch and
no `max` branch), bidirectional writes bypass it in both plugins, and a single-value post object can
silently hold several entries — and the ACF admin is unreachable from the contexts field discovery
exists to serve.

**It describes and never gates.** No wire changes, no save is blocked, no rendered output moves. Its
value is that the *enforced* bound is the step's own limit control sitting directly beneath it, so the
note reads as the setup for the number about to be chosen. That adjacency is left implicit; the note
carries no call to action.

**Definitions only, never a value read** — so it works identically in Patterns, Elements and
ordinary post edit screens, which is the point. Derived by `bws_field_discovery_field_note()` in
[`includes/rest/field-discovery.php`](../includes/rest/field-discovery.php) and shipped as ordered
**segments** on the field-discovery envelope, so every user-facing string stays in PHP and the
control renders what it is given.

| # | Field configuration | Note |
|---|---|---|
| 1 | Relationship, configured limit, bidirectional | *Bidirectional field with a configured limit of N. Edits to its bidirectional target field(s) on other posts, terms, or users can add more entries; the limit is enforced only when this field is edited directly, using ACF.* |
| 2 | Relationship, no configured limit, bidirectional | *Bidirectional field with no configured limit. Edits to its bidirectional target field(s) on other posts, terms, or users can add entries.* |
| 3 | Relationship, configured limit, not bidirectional | *Field with a configured limit of N. The limit is enforced only when this field is edited directly, using ACF.* |
| 4 | Post object, single-entry, ACF **native** bidirectional | *Bidirectional field configured as single-entry. Edits to its bidirectional target field(s) on other posts, terms, or users can add more entries; the limit is enforced only when this field is edited directly, using ACF.* **+ the consequence clause** |
| 5 | Post object, single-entry, **ACF Extended** bidirectional | *Bidirectional field configured as single-entry. Edits to its bidirectional target field(s) on other posts, terms, or users replace an existing entry.* |
| 6 | Post object, single-entry, not bidirectional | *Field configured as single-entry. The limit is enforced only when this field is edited directly, using ACF.* **+ the consequence clause** |

The **consequence clause**, emphasised, is: *The first stored entry will be the only result while
this field is single-entry; all entries will be results if it is reconfigured as multiple-entry.*

**On a collapsing tag the clause is dropped and the rest of the note stands.** Its prediction —
all entries becoming results — is false on a tag that renders one result, while the multi-value
fact above it stays true and useful. The envelope is tag-blind (no tag identity reaches the REST
route), so PHP MARKS the segment (`consequence => true` beside `emph`) and the note renderer drops
marked segments where the fold config carries `takesFirstUsable`. The note says nothing about
collapsing itself — that is a fact about the CHAIN, carried by the group-end fanning advisory, not
by a note attached to a field.

Everything else is silent, and **silence is information**: the presence of a note means there is
something to know.

**Derivation rules**, so a seventh case is added by rule rather than by taste:

- **Enforcement is stated positively.** "Enforced only when this field is edited directly, using
  ACF" correctly implies that imports, WP-CLI and every other programmatic write bypass it too,
  rather than resting the bypass on bidirectionality.
- **Case 5 carries no enforcement clause on purpose.** ACF Extended honours the single-value setting
  at write; ACF native does not. That asymmetry is the finding, not an omission — and it is why the
  bidirectional flavour is carried rather than flattened to a boolean, since the two describe
  opposite behaviours on the same field. Each flavour is read from its own settings — native from
  `bidirectional` + `bidirectional_target`, ACF Extended from
  `acfe_bidirectional[acfe_bidirectional_enabled]` + `[acfe_bidirectional_related]` — matching the
  gate each plugin's own reciprocal writer applies. Where **both** are enabled the native description
  applies: silent retention is the harder condition to diagnose.
- **The consequence clause rides single-entry, not bidirectionality.** Hiding-then-resurrecting
  follows from the format-time collapse; bidi is only the likeliest writer. Having granted that
  something can store extras, stopping before saying what those extras do would leave the author
  with the risk and not its shape. Relationship cases get no analogue: no collapse there, so overflow
  simply renders.
- **Options-page fields suppress the bidirectional clause.** ACF resolves valid bidirectional
  targets by object type and has no case for options, so such a field never receives a reciprocal
  write even with the setting ticked. It takes the corresponding non-bidirectional case instead: case
  1 becomes case 3, case 4 becomes case 6, and **case 2 becomes silence**, there being no
  non-bidirectional case for a relationship field with nothing else to report. The envelope is
  already keyed by resolved-source kind, so the discriminator costs nothing. Suppression is
  `site`-only — a term field is a valid bidirectional target and keeps the clause.
- **Taxonomy and user fields** are valid bidirectional targets with no limit setting, so they take
  case 2 unchanged — as does a **multiple-entry post object**, by the same rule rather than by a case
  of its own.
- **A half-configured bidirectional setting is not bidirectional.** Both plugins gate their own
  reciprocal writer on the toggle *and* the target list, so a toggle with no target never writes
  back.

**Shape: a list of segments, not a string plus a trailing emphasis field.** A trailing field would
bake in "emphasis always falls last", which is true only of the cases that have any today. `null`
where there is nothing to say; a case with no emphasis emits one segment, never an empty second one.

```
note: [
  { text: "Bidirectional field configured as single-entry. Edits to its bidirectional target field(s) …", emph: false },
  { text: "The first stored entry will be the only result while this field is single-entry; …",           emph: true  }
]
```

**Ambiguity is silence.** The wire stores a bare field key, which entries of different resolved-source kinds can share, and a note is a claim about one specific field's configuration — so the control shows a note only where every discovered entry holding that key agrees. This mirrors the field picker's own rule for an ambiguous key (show the bare key, assert nothing, unless the source settles which field it is). Agreement is on the note VALUE, so one field surfaced in several homes still shows it; only genuinely different definitions sharing a key fall silent, and an entry *without* a note disagrees with one that has it.

**Presentation.** Unlabelled, in a neutral grey panel with a left rule: distinct from the muted help
text above it and from the red validation message, and carrying no second hue. No icons — every note
opens by naming its own kind, so an icon would repeat the first two words. The note and the red
validation message cannot appear together, since the note requires a selected field and the message
fires only when none is set.

**Out of scope, deliberately.** The note does not enforce ACF's configured limit at render time,
does not pre-fill the limit control from it, and does not appear on field pickers outside chain steps.

The surface that invites the question is the [Field group](tag-reference.md#field-group)'s own `key`,
where the same picker offers the same relationship fields — and the note is right to stay away,
because **relating is a source step, not a target field**. A relationship value is a list of post ids
rather than a datum, so `{{text use:key|key:related_staff}}` renders EMPTY where `{{title
src:refs,related_staff}}` renders the related posts (verified on the testbed, `related_staff`
holding two ids). Relocating this note there would explain a limit on a read that produces nothing;
what that surface would want, if anything, is an advisory pointing at the source step.

#### Field-label action

Beneath a `{{table}}` column's field picker, a column whose field read names a known field offers that field's ACF label as the header, with one link: **Use "City" as the column header**. Built by `labelAction()` in [`assets/js/slot-fold-control.js`](../assets/js/slot-fold-control.js); the copy arrives on the fold config's `headerOption.labelApply` from `bws_build_fold_slot_options()`, so every string stays in PHP. It sits with the field because the label is the field's; the copy names the header as its destination, so it reads across the gap to the header box.

**Shown only while the header differs from the label.** The picker's selected row already names the label (`City (Text, 'venue_city')`), so no line restates it; the link is the one thing the author lacks. Once the header equals the label the link is gone, and it returns when the author edits away.

**Click-to-apply, never a placeholder.** Nothing is written until the link is clicked, and clicking writes the label as an ordinary `header` token, indistinguishable afterwards from a typed one. An unset header stays unset, so the `<thead>` gate still reads the column as headerless. There is no wire for the affordance itself.

**Uncertainty is silence**, the field configuration note's rule: a label is offered only where every envelope entry holding the key, among the fields the column's source can reach, agrees on it. So one key labelled differently in two places offers the one the column reads, and a key found only somewhere the source does not reach offers nothing. The label comes from the field picker's `reachableLabel()` (`assets/js/field-combo-control.js`), asked with the context the picker itself renders against; what counts as reachable is stated once, at `reachOf()` beside it, and the picker uses the same rule to settle which row an ambiguous key shows as selected. With no picker loaded there is no link. A `register_meta` entry has no ACF label to claim and counts as disagreeing. No field picked, an unknown key, a non-key read or no envelope on the page all render nothing. The lookup is re-derived from the column's current field and source on every render, so changing either changes the link.

---

<a id="table-presentation-controls"></a>
## `{{table}}` presentation controls

The four composites (Sizing and Width, Typography, Stripes, Borders) and the Live Formatting Preview are listed in [§Custom editor controls registered](#custom-editor-controls-registered); the keys and values are [`tag-reference.md` §Table tag](tag-reference.md#table-tag). This section is the input mechanics they share, all in `assets/js/table-style-control.js`. That file decides nothing about values: every validator, the `head,args;head,args` reader and the cascade are asked of `table-style-grammar.js`.

**Registration order is control order.** The composites register contiguously in the `style` visual group, so reordering them is a registration-order change, pinned by `control-order-test.php`. The text keys' serialization rank follows the control order too, so reordering the Typography fields is a wire change ([`tag-reference.md` §Option order](tag-reference.md#option-order)).

**Colors, widths and sizes are one combobox (`ComboField`).** WP's `ComboboxControl` refuses text that is not on its list, so a typed value is offered as a synthetic first row (`Press Enter or select this to use "…"`, the `bws-field-combo` precedent) and picking it commits; Enter and leaving the field commit typed text too, and a stored value that is not on the list comes back as editable text when the field is focused (WP blanks it). A typed value that fails its validator becomes an error row that commits nothing, so an unrecognized value never reaches the wire from the control.

**Every list opens with one hint row, and the same text is the field's description.** The hint is a disabled first option (not pickable), and is repeated as visually hidden text inside the control's `help` (the field's description), because screen readers skip a disabled row. What a screen reader announces is not measured. WP filters the options by the typed text, so the hint row disappears once the author types (measured 2026-10-16); the description stays.

**No unit flag: units are list rows, natural default first.** A typed number is offered in every allowed unit as rows, the field's natural unit first: `%` for Table Width and Column Width, `rem` for Font Size. Keywords and `var()` are typed or picked as whole values. GB's `UnitControl` is not used.

**An unset field shows what it inherits.** The Header fields show the table's value followed by `(table)`, and a column's Body and Header fields show the table's or the table header's (`(table)`, `(table header)`); with nothing to inherit, the placeholder is `Default`. Width placeholders say what the current Column Sizing does: Table Width shows `100%` under Fixed and `Theme default` otherwise, and Column Width shows `Equal share`, `Fits content` or `Theme default` for Fixed, Auto and Theme. A border style left unset shows the style it falls back to, greyed.

**None / A / B pickers are three checkboxes (`CheckRow`).** Stripes (None, Rows, Columns) and Custom Column Text Styles (None, Body, Header). None is ticked exactly when neither other box is; ticking None clears the others, and unticking it directly does nothing. Both boxes ticked is the combined mode. A hand-edited value under repair ticks nothing, not even None. The row is a `role="group"` named by its label. Column Sizing stays a three-way radio (`RadioRow`).

**A hand-edited value the renderer would drop is shown, never silently repaired.** The field shows a message and ONE repair button, which writes what the renderer already reads (the emit of the parse), so repair changes the wire and never the render. A bare `borderRadius` length is reserved for cell corners, and its Fix applies it as the Outer Radius.

**The column card's styling is the same component set.** `window.bwsTableStyleUI` exposes the fields, and `slot-fold-control.js` renders them in a column card (Column Width beside the Header text box, the alignment pair, then Custom Column Text Styles) when the fold config ships `styleOption`. It writes tokens inside the slot's folded value, not tag keys.

**Copy that refers to a control** (a label or value) is set in italics with `*…*`; `rich()` builds `<em>` nodes from the stars and keeps the text an escaped React child.

## Field picker: type groups and shared filters

**The Type filter lists GROUPS** (`window.bwsFieldTypeGroups`, from `bws_field_type_groups()`): a group is one pickable entry holding several field types, sorted with the plain types, its discovered members nested as a native `<optgroup>` whose FIRST row is the selectable "All …" (a heading cannot be selected), and selecting it keeps a field of any member type. It is offered only when a member was discovered, and a `typeDefault` that names it falls back to All otherwise.

**Two groups ship.** The date and time group holds `date_time_picker`, `date_picker`, and `time_picker`, and no untyped field. *Reference/Relational* holds `relationship`, `post_object`, `taxonomy`, and `user`, the types a `refs` step reads through; Page Link, Image, File, and Gallery are not members. The reference group is the default Type (`typeDefault`) of the `refs` step's picker and of the Relationship Field Key option, both from the one definition `bws_base_traversal_options()['ref']`, and it widens to All, which is how a reference stored as untyped or Text meta is found. A custom key typed in the combobox commits whatever the Type filter says. `bws_field_type_groups()` owns the member lists (`field-discovery-test.php` holds them), and `field-combo-control-test.js` §F18 and §F19 hold what an author sees.

**A control that owns several pickers shares one filter pair** through the `sharedFilters` prop: its state is the caller's, and the one picker told to `show` draws the pair while the rest hide theirs (the `scope: 'row'` hiding is the precedent).

## Datetime read control

`assets/js/datetime-read-control.js` owns the whole `key` value of `{{datetime}}`, and the `key` / `use` tokens of each `try_datetime` slot (see [In a `try_datetime` slot](#in-a-try_datetime-slot)). The grammar is `bws_datetime_reads()`'s (PHP owns it); the control splits a value the way that function does and otherwise leaves it alone: an operand past the second is kept through an edit of the first two, and a clear never writes an empty string (the `delete`-omit idiom).

**It writes `key` and `use`, and nothing else.** Each read has its own select, a field or a verb (`now`, `published`, `modified`), whose rows arrive on the option definition (`reads`, `bws_get_datetime_read_choices()`) and are never typed in the control. `use` is written only when a verb is among the reads, and then as the full ordered list with `key` included; with only field reads the control deletes it (the delete-omit idiom), so an all-field list never leaves one behind. The rule that makes that the right output is `bws_use_effective()`'s, and the control only produces its consequence. The tag's own `use` select is hidden in the editor (the filter hides it on any tag whose `key` is this control), since this control is now the only writer. Position is by Add and Remove only: there is no reorder control and no ordinal. A row that names `kinds` (`published` and `modified`: `post`) is offered only when the source chain resolves to one of them or to no known kind (`FieldComboControl.presetKind()`, the one place the chain's kind is asked), and the row a read already holds is always kept, so a read written for another source still shows as itself. Replacing a read's row replaces the read: a verb carries no operands, and a field starts empty.

**Each picker is the shipped field combo rendered against a synthetic context**: the tag's own state with `key` replaced by the one operand it edits, so the sibling `src` the picker narrows by still reaches it and a write funnels back into the one `key` value (the bridge `slot-fold-control.js` builds for a slot's field, for the same reason). The pickers' labels are static, because a dynamic label would name a kind under one picker and another under the next.

**One filter pair, decided here.** The control hoists the Location and Type filters' state into itself and hands every picker the same `sharedFilters`, `show` true on the first picker only. Two pairs, or one per read, would be separate places to set one view of one pool. The Type filter opens on the date group (`typeDefault`, `bws_field_type_groups()`) and widens to All, which is how a date stored as Text or plain meta is found.

**The time picker is opt-in per read.** A read with no time operand shows an "Add Time Field" link in place of the picker; a read that names one shows the picker, with "Remove Time Field" laid over the right end of its label row (the label is the combo's own, so the link is absolutely positioned against a wrapper, with a `top` offset tuned by eye in the testbed editor, not derived from the combo's metrics). The open state is local, never on the wire, and one boolean per read; a time field that came from the wire opens its picker and keeps it open, so clearing the field does not close it under the author. Remove Time Field clears the read's time operand (a hand-written third operand is kept, so `a+b+c` becomes `a++c`) and only hides the picker when it is still empty. The link follows the picker in the DOM, so its tab stop comes after the field, not at its label. Its wording differs from the read's own Remove on purpose. With two reads the headings are Start and End (`entryLabels`, by position), and the Add button reads Add End Date/Time.

**A notice names what the reads cannot show.** Two hand-written shapes are invisible in the list: a `key` entry no read takes (`use:now;key` with `key:a;b`, where `b` has no read, or `key:a;b;c`, whose `c` is past the most reads, so the control shows two) and an operand past a read's second (`a+t+x`). The first is lost on the control's next write, which writes only the reads it shows, so its notice names each field and says it will be removed; the second is kept through every edit and ignored at render, so its notice names each operand as ignored and claims no removal. Each is a warning `Notice` under the reads that cannot be dismissed, its wording a `[ one, many ]` pair on the option definition (`surplusNotice`, `extraNotice`) with the names filled in as code. This is the one warning an author sees while the tag still renders a value, since the preview label appears only on an empty read ([editor-tag-previews.md](editor-tag-previews.md#datetime-read-warnings)).

**Add stops at `max`** (`BWS_DATETIME_MAX_READS`, the most reads the normalizer takes: a third `;` entry is ignored, so the control shows no more than `max` reads either and names the rest in its notice). `node tools/test/datetime-read-control-test.js` holds the four behaviors, the operand pair, the verbs, the notices and the join with the real picker.

**The old tags carry the same control** (`datetime_single`, `datetime_range`, and their `try_` forms, whose template options take the same definition), which is how their modal shows a stored tag's reads. Their `key` definition adds `legacy` (the family), a `max` the family can use (one for a single), and the field row only, since they read no `use`; with one row the control draws no per-read select. A `legacy` control runs the mount rewrite: the old options become `key` through the function updater when the modal opens, the same rule as the Migration Tool's (`bws_datetime_legacy_reads_rewrite()` owns it, `bwsDatetimeLegacy.rewrite()` is its twin, and `datetime-migration-test.php` §D8 runs both over `tools/test/datetime-mount-corpus.json`). The old options stay registered and are hidden once rewritten, and the read control is hidden instead for an end-only range, which no rewrite touches, so such a tag opens exactly as it was. On a `try_` form `key` is a TAG-level option (never a slot axis, so `bws-slot-fold`'s own mount migrator never sees it: the registered `flatAxes` hold `src`, `ref` and `srcTermIn` only), and the two migrators touch disjoint keys, in either order (`editor-filter-chain-test.js`, `control-order-test.php`). The Migration Tool writes a `try_` tag's `key` into slot A as `key(…)` instead (`bws_datetime_legacy_key_to_slot_a()` owns it, `bwsDatetimeLegacy.slotA()` is its twin, run over the same corpus), because `try_datetime` reads per slot; the live mount does not, since the old hidden `try_` tags still read the tag-level `key`. The cancel boundary is the fold migration's: the rewrite reaches stored content only when the author confirms the tag.

### In a `try_datetime` slot

**Each slot card mounts the same component** (`window.bwsDatetimeReadControl`, looked up at render because its script loads after the repeater's) in place of the plain field picker, whenever the fold config says the slot read is a datetime list (`perSlotReads`, with the whole definition as `readsOption`). It is mounted through `createElement`, never called, so each card has its own Location and Type filters; they are editor-only and never on the wire, and the Type filter is still shared between the reads inside one card.

**The card hands it a synthetic context, as it does the field picker** (`readsContext()` in `slot-fold-control.js`): `key` and `use` are the slot's two raw read tokens, and the source preset comes from `fieldContext()`, the one place a slot's chain becomes a picker's `src`, so the Location filter narrows by the slot's own chain. What the control writes comes back as the slot's read and nothing more; `src(...)` and every other token survive (`slot-fold-picker-seam-test.js` §S6 follows the chain through the real control into the real picker; `slot-fold-repeater-test.js` holds what leaves).

**"Same as previous slot" is a first-select row at slot B and later** (`cfg.sameLabel`, which the card passes only from slot B, label from PHP). Choosing it writes `use(same)` and drops `key`, and the control then shows that select alone: no pickers and no Add. A slot 2+ with no read tokens at all carries too, so the card reads it as `same` (`carryRead()`), which is also what removal and the advisory see. The trap this closes: nothing on the wire at slot 2+ MEANS carry, so an emptied read there is written as the explicit `use(key)` (a read of nothing, which skips the slot), never as no token. Slot A with no read is read-less and writes nothing.

**Add and remove go through the repeater.** A new slot is seeded `src(same);use(same)` (`seedSlot()`), and removing a slot materializes what later slots carried from it, through the existing removal path (`removeSlotFrom()`).

## Keyboard focus after Add and Remove

**A button that removes itself hands focus on.** Add stops at a maximum, a Remove shows only while there is more than one entry, and a link swaps for the field it opens, so pressing one unmounts the button and the browser drops focus on the page body, outside the dialog. Each such press now asks `window.bwsFocusAfter` (`assets/js/focus-after.js`, a dependency of the slot repeater and the datetime read control) to put focus back once the write has rendered. The sites are the datetime read control's Add, Remove, Add Time Field, and Remove Time Field; the slot repeater's Add and Remove; and the chain editor's Add step and Remove step, which the base tag's source control shares.

**Where it lands.** After an Add, in the entry it created. After a Remove, in the entry that took the removed one's place (the one before it when the last was removed), else the Add button, else the control's first field. "In an entry" is the entry's first control that is not a Remove, so focus never lands on the button that would repeat the removal. Remove Time Field returns to the Add Time Field link. The rule, the marker convention that carries it, and why the lookup is by marker rather than by a ref are in the header of `focus-after.js`. A marked entry wrapper is `display: contents`, so the option column keeps the flat-sibling layout the option-group wrapper relies on.

**What is pinned and what is measured.** `focus-after-test.js` holds the rule and the lookup against a stub DOM, and `datetime-read-control-test.js` §D12 and the focus rows at the end of `slot-fold-repeater-test.js` hold what each button asks for and that the markers it names are on the page. None has a real DOM, so where focus really lands is measured in the testbed editor: on 2026-11-23 (WordPress 7.1.5, GenerateBlocks 2.5.1), with a real Enter on each button, every site above put focus on the control named here. The field-label action's return to the column header input, which now goes through the same helper, was not measured there, and neither was a screen reader's announcement of the new entry.

## Option grouping (visual)

GB renders every option as a flat sibling in a 15px-gap flex column (see [`gb-constraints.md`
§Option controls are flat
siblings](gb-constraints.md#option-controls-are-flat-siblings-in-a-15px-gap-flex-column)), so a
panel reads as an undifferentiated stack. The plugin boxes the controls that describe one decision
into four visual groups — **`source`** (`src`, `ref`, `srcTermIn`, `sep`), **`field`** (`use`,
`key`, and the datetime key family), **`format`** (`as`, the two checkboxes, `timeSep`, `rangeSep`, `format`,
and `{{join}}`'s `mode`/`valueSep`), and **`link`** (`linkTo`, `linkKey`, `newTab`).
`limit` is deliberately absent: no tag registers one, and the entry kept through v1.17.0 against a
family that was expected to gain it was removed when that expectation was withdrawn ([ADR
0005](adr/0005-limits-are-stated-where-the-source-is-stated.md)).

The `field` split is the one place this departs from the serialization model, which serializes the
field read *inside* the source group: "where do I read from" and "what do I read" are the two
questions an author actually asks, and the folded-slot control has boxed them separately since
v1.17.0 — so a base tag's panel and a `{{join}}` slot's panel read alike.

Owners: [`bws_option_visual_groups()`](../includes/helpers/registration-helpers.php) states the map
(option name → group + lead flag) and rides the registration pass every BWS registration already
goes through, so GB core tags' identically-named options are never touched;
[`assets/js/option-group.js`](../assets/js/option-group.js) is the sole owner of the presentation,
wrapping each grouped control at filter priority 30. A group's **lead** stays boxed when it is the
group's only visible member; every other lone member renders bare. `link` deliberately has no lead
— the box appears only once a link is configured.

**Captions belong to controls, not to groups.** The wrapper renders no caption; a control that draws
its own inside the wrapper's box is what puts one there. So the source group reads `SOURCE` /
`SOURCE PATH` on the tags whose source is the chain control, and the same box sits bare on
`term_*`, `try_*` and `{{call}}`, whose source is a plain select. Accepted for v1.17.0
and tracked on [FW-64](future-work.md): rendering the caption in the wrapper means reading the lead
control's state, because the chain caption changes with chain length.

---

## Wrapper mechanics — invisible per-tag controls

Every filter registered on `generateblocks.editor.tagSpecificControls` (the folded-slot mount
migrator, the serialization-order normalizer, `option-group.js`, and any future one) shares one
element chain, and two structural rules govern every wrapper in that chain:

**A wrapper must pass `{ key: element.key }` to its Fragment (or wrapping element).** GB keys each
control element by its option name, and every later filter in the chain anchors on
`element.key`. A keyless wrap nulls that anchor and silently switches off every filter behind it at
the same priority — invisibly, because the control still renders, it just stops being reachable by
name. Priority-20 ties break on ENQUEUE order.

**A wrapper must ALSO stay node-less, and that is a SEPARATE property from the key (#68).** The
option-group boxes ([§Option grouping (visual)](#option-grouping-visual)) join by CSS on ADJACENT
SIBLINGS, so each grouped option's `.bws-optgroup` div has to BE what GB's modal column receives.
`createElement('div', {key: element.key}, element)` satisfies the key rule exactly while nesting the
box a level down — which flattens every panel on every tag, because the CSS run can no longer see
across the extra div. What decides it is POSITION: `option-group.js` registers at priority 30 and is
the LAST filter on the hook, so a wrap below 30 lands INSIDE the box and is free, and only a wrap
ABOVE 30 can break the run.

**Which templates are at risk, and why.** `{{join}}` and the six leading-option-less `try_`
templates (`try_text`, `try_content`, `try_title`, `try_permalink`, `try_email`, `try_phone`) have a
folded slot as their FIRST option, so the serialization-order normalizer and the fold's mount
migrator contend for the SAME element at the same priority. `try_image` and `try_datetime_*` lead
with `as` instead and are not in contention. This list changes if a new template's first option is
a folded slot — check it when adding one.

Both invariants are asserted by `node tools/test/editor-filter-chain-test.js`, which loads the
shipping files against a priority-honouring `wp.hooks` stub and sweeps EVERY anchor (not just the
contested one), because a wrap that is load-bearing for nobody today is exactly the one a
reachability-only test lets rot.

---

## The `use` read wrapper

`assets/js/use-read-control.js` makes the `use` select on `{{text}}`, `{{content}}` and `{{image}}` display and write the read the RENDERER will take, not the raw `use` in state. The rule itself is owned by `bws_use_effective()`'s PHPDoc; what the author sees is that `{{content key:foo}}` opens on Meta/Option Field, that picking a field saves `key:foo` with no `use:key`, and that leaving key-mode removes the `key`.

**Wrap, don't replace.** The filter (`bws/use-read-control`, priority 10) anchors on the option named `use` whose definition carries `readTag`, and returns an invisible component keyed `use` that renders GB's own `SelectControl` element through `cloneElement`, overriding only `value` (the derived mode, `''` where that mode is the stripped-default row, since registration blanked that row's value) and `onChange`. GB's labels, options and help pass through untouched, and the element key the rest of the chain anchors on is kept ([§Wrapper mechanics](#wrapper-mechanics--invisible-per-tag-controls)).

**`readTag` is how the filter knows the tag.** GB hands a control filter the tag's options, never its name, so each field-option leaf in `base-shared.php` stamps the name of its row in the stripped-default map on its `use` definition. A `use` without one (any other tag's) is left to GB.

**Three writes, all through `setState`'s updater form, all `delete`-omit:**

- a mode PICKED writes `use` only when the field tokens would not already imply it, and deletes the field token of any other mode (`{{content key:foo}}` → Post Excerpt gives `use:excerpt`; → Post Content gives an empty wire; `{{text use:title}}` → Meta/Option Field gives no `use:key`);
- a field TOKEN CHANGED by another control (the field picker) drops a `use` the tokens now imply, which is how `{{content use:key}}` + a picked field saves `{{content key:foo}}`. It fires on a change to the tokens, so the order normalizer's rewrite does not trigger it;
- OPENING a tag runs the same normalization on stored wire: `{{content use:key|key:foo}}` → `{{content key:foo}}`, hand-typed `{{text use:key|key:foo}}` → `{{text key:foo}}`, and a stale `key` beside another mode is dropped (`{{content use:excerpt|key:foo}}` → `{{content use:excerpt}}`, likewise `{{text use:title|…}}` and `{{image use:featured|…}}`). Keyed-pending `{{content use:key}}` is left alone. Every drop is a token the render ignores or one restating the implied mode, so rendered output does not move and there is no converter entry. The write reaches stored content only when the author confirms the modal. It is licensed under the on-mount rule in [§Why the image composite does NOT migrate on mount](#why-the-image-composite-does-not-migrate-on-mount-1180): the wire is legacy because current writes never emit it, and decidable because every BWS tag registers `'supports' => array()`, so `key` stays in `extraTagParams`.

**The conditional gate reads the same derived value.** `editor-conditional-options.js` tests a condition on `use` against the effective mode whenever the tag's `use` carries `readTag`, so `show_if: { use: 'key' }` on `{{content}}`'s field key holds while key-mode is only implied. Before this, that condition and a `use` the author could not see were circular: the field key showed only once `use:key` was stored, and storing it was the redundancy.

**No JS copy of the rule's data.** The token → mode map and the per-tag stripped defaults arrive as `window.bwsUseRules`, inlined from `bws_use_read_rules()`. `node tools/test/editor-filter-chain-test.js` reads that function's output through `php` and holds the JS derive to `bws_use_effective()` case for case, then pins the display value, every write above, the wrapper's pass-through and the gate.

---

## Fold control (JS)

`assets/js/slot-fold-control.js` is the composite control that owns one folded slot value — it
parses the value on mount and rewrites it in full on every commit (the control is the editor-side
source of truth; it never patches a fragment). Three invariants govern it, each documented at the
point it is enforced in that file (its own top-of-file header, and the `seedSlot()` / `legacyKeys()`
docblocks):

- **Compaction is JS-only by construction.** It lives entirely in the control, and the renderer only ever sees wire that is already compacted. Two harnesses cover it: `node tools/test/slot-fold-repeater-test.js` compares the wire the control writes, and `php tools/test/slot-removal-test.php` runs the control's removal under `node` and checks what the surviving slots resolve to through the PHP slot walk, and that a `{{join}}` format prints what it would with the removed slot left empty.
- **The seed and the read axis are CONTAINER-DEPENDENT.** A selecting container seeds `use(same)`
  (a fallback chain reads the same field off a different source); a combining container leaves the
  read UNSET, because choosing a field IS the configuration act there. A selecting container with no
  per-slot read axis at all (`try_permalink` and its siblings) seeds no read either.
- **The control hand-authors NO vocabulary.** Every enum, label and noun arrives on the PHP option
  definition, derived from the shipped builders; re-typing one in JS re-creates the drift that
  produced four copies of the text read enum and the image tag's `Return type:` / `Return image as:`
  label mismatch. This includes the LEGACY KEY SURFACE: the delete-on-commit list and the mount
  read both go through `window.bwsSlotFoldMigrate` (`flatAxes`) rather than a hand-kept list, because
  a hand-kept list once deleted a `try_` template's TAG-level `limit` and folded a
  `try_datetime_*`'s TAG-level `key` into slot 1. `inferIntent()` is advisory text only and must
  never regrow authority over what renders or what serializes.

**A `{{table}}` slot also carries a Header text box**, the column's heading cell, written as the slot's `header(…)` token. The token is shared grammar and parses and round-trips in every container, but the control is offered only where the PHP fold config ships `headerOption` (a `<th>` means nothing in a `{{join}}` or `try_` slot). It is not part of the chain or the read, so a commit rewrites the whole slot with the header changed and nothing else; clearing it drops the token. The rendered tree is the only coverage that sees this rule (`SlotFoldControl` is exported for `slot-fold-repeater-test.js`).

**An absent chain is DISPLAYED as the root it spells**, not as an empty picker: `defaultRoot` at every ordinal, because the renderer resolves an absent source against the ambient entity and only an explicit `same` carries the previous slot's. A `SelectControl` whose value matches no row paints its first row while believing nothing is selected, making that row unpickable and hiding `+ Add step`. This is handled once, in `chainSteps()` (shared by both the base-tag source control and the fold control), and is display-only: a commit that would merely restate the displayed default is stripped back to absence, so looking at a slot never changes its wire. The one exception is a slot ≥2, where an explicit `src(current)` is kept (`stripDefaultRoot()`), since absence there was the legacy spelling of a carry-over.

---

## Fold registration & resolution

`bws_build_fold_slot_options()` (`includes/tags/base-shared.php`) is the `fold` config every container's control reads. Slot A carries it once per tag, and each later slot names slot A in `foldFrom`, so a reader holding a later slot follows that pointer or reads slot A directly. `bws_fold_slot_struct()` / `bws_fold_slot_chain_options()` (`includes/helpers/slot-fold.php`) are the render seam. Four invariants span the two:

- **Registration flips WITH the resolver, one container at a time.** Modes do not mix: a tag is
  folded iff any CAPITAL slot key is present (`A`..`Z`); `bws_slot_ordinal()` is the single owner of
  that spelling, and the legacy `N-` sibling prefixes stay DIGITS. Folded keys registered against a
  flat resolver render nothing. (Also stated at `tools/test/fold-test-matrix.md`'s Era note, which
  pins it as an assertion.)
- **Carry-forward lives ONCE, in the seam.** Before it existed, the source chain a slot carries over was
  computed four times — join's loop, `try_`'s loop, and both preview walks — and the preview copies
  had already drifted from each other.
- **A selecting container is not one thing.** The `try_per_slot_use`/`try_per_slot_key` pair
  (`TagTemplateRegistry::try_slot_axes()`) names three read shapes a `try_` template can have: enum
  + picker, picker alone, or no read at all. Each resolves an absent read differently — a change
  tested only against `try_text` misses two-thirds of the family.
- **The seam REPORTS why it skipped.** `bws_fold_slot_chain_options()`'s returned `skip` is
  `'read'` for an unconfigured slot (a normal in-progress state, stays silent) or `'chain'` for an
  inexpressible chain (flagged to the author: "slot N source not supported"). Deriving that
  distinction again in the preview would be a second copy of the skip rule.

---

## Fold migration — two paths, one rule set

The FW-56/57 fold migration has two independent triggers reading the SAME rules
(`bws_fold_from_flat()` in `slot-fold.php`), and they are complementary, not redundant:

- The **converter/scanner** (`includes/helpers/slot-fold-migrate.php`, registered as a
  `type:'option'` transform per multislot tag) reads `post_content` and block widget instances
  (`TagConverter::scan_widgets()`), so postmeta, other options, classic widgets and theme or plugin
  files are reachable ONLY on tag-modal mount — the scanner never sees them.
- The **editor mount migrator** (`assets/js/slot-fold-migrate.js`) is reachable ONLY when a tag
  string is loaded into the modal — a draft nobody opens is reachable ONLY by the scanner.

A divergence between the two does not surface as one path being flagged wrong — it surfaces as one
tag stored two different ways depending on which path found it first. That is why
`fold-migration-test.php` §M7 exists — the twin block that runs `fold-migration-driver.js` under
`node` and holds both paths to one answer on the shared `fold-migration-corpus.json` (the *grammar*
twin over `slot-fold-corpus.json` is a different harness, `slot-fold-twin-test.php`) — and why the
mount side hand-lists NOTHING: container config, including `flatAxes`, arrives on the option
definition rather than being duplicated in JS.


### Why the image composite does NOT migrate on mount (1.18.0)

The `bws-as-size` composite owns the `as` token end to end, so completing a legacy bare `as:url` to
`as:url,full` on mount looks like the same two-path shape as above, on a key the editor genuinely
can write. It was built that way and backed out. The reason is the mechanism this section is for:

**A control can only make decisions about what the filter hands it, and this one's correctness
depends on a key GB keeps private.** `tagSpecificControls` receives `{ state: extraTagParams,
setState }`; `size` is destructured into GB-private `imageSize` before `extraTagParams` exists
([`gb-constraints.md` §Reserved keys](gb-constraints.md#reserved-keys-are-destructured-into-gb-private-state-and-re-serialized-even-when-unsupported)).
So a legacy split tag (`as:url` plus a separate `size:medium`) and a plain size-less `as:url` are
THE SAME OBJECT in the editor. Completing to `url,full` is right for one and silently pins the
other's render to full. The converter distinguishes them by reading the raw tag string, and orders
its two entries so the fold runs first; a mount effect has nothing to order against.

The generalization, which outlives this control: **an invisible or on-mount write is licensed by the value being legacy, and "legacy" has to be decidable from what the filter passes.** A value is legacy when it was renamed, or when current writes no longer emit it because it is redundant (a token that restates what its absence already means, or one the render ignores); the second is what licenses the `use` read wrapper's mount write ([§The `use` read wrapper](#the-use-read-wrapper)). Where "legacy" is not decidable from filter state, the write belongs on the converter, whatever the option's ownership.

The fold control's `stripDefaultRoot` is the WRITE-time precedent for redundant-token omission: it drops a lone slot-1 root that only restates the default, so picking a source and then picking `Current Context` back does not serialize `src(current)` where the slot previously held nothing. Note on this sentence: it previously said `stripDefaultRoot` holds the neighboring rule "for the same reason" as the `as-size` back-out. The code (2026-08-06) predates that wording (2026-08-19) and was always a write-time strip, never an on-mount decision; the doc moved toward the code on the user's call (2026-09-24) under `CLAUDE.md`'s drift rule, as part of FW-142.

Standing consequence, not introduced by this: the composite writes the whole token on any change,
so touching a control on a legacy split tag writes `as:url,full` and the tag renders at full size
from that moment (a size inside `as` wins over a separate `size:` in the read seam). The `size:`
token itself survives in the string, GB re-emitting it from private state, until the converter
folds it. Running the Migration Tool first is the fix, and `tag-reference.md` §`as` serialization
opt-out says so.
