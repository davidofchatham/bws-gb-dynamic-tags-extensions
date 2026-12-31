# CONTEXT — the source-resolution model: vocabulary and invariants

**What this is:** the small set of design principles that span many tags/callbacks and are **currently binding**, but belong to no single class (so they can't live as one `@invariant` PHPDoc). An agent should read this first — it's the "constitution" the per-doc schemas assume. It also defines the model's vocabulary, once, in §Language: the terms the invariants are written in.

**What this is NOT:**
- Not schemas or current-state tables → [`docs/tag-reference.md`](docs/tag-reference.md).
- Not GB API facts → [`docs/gb-constraints.md`](docs/gb-constraints.md).
- Not single-class invariants → `@invariant` PHPDoc on the enforcing method.
- Not design *narrative / how-we-got-here* → `docs/design-history/` once the plan is finished, the live plan until then (linked per principle below).
- Not output-shape vocabulary (single-result, composite string, list mode, query loop) → defined beside its schema in [`docs/tag-reference.md`](docs/tag-reference.md) §Output shape.
- Not shipped history → [`CHANGELOG.md`](CHANGELOG.md).

**Rule:** a line that could live in `tag-reference.md` (a schema, a label, a current-state row) goes there and is *linked* from here — never duplicated. This doc holds only invariants, the model behind them, and that model's vocabulary.

**Reading posture — contradictions are refactorable.** Where current code contradicts a model or invariant below, that is a **tracked refactor candidate**, NOT a documented exception to enshrine. Don't bend the model to fit the code, and don't carve a special case to "explain" the contradiction — name it as a refactor and point the fix at the model. (Worked instances: datetime's `'option'`-in-post_id param-overload and `ref`'s single-target collapse were both flagged refactorable rather than canonical, and both were fixed in the code; the §Language "Resolved source" note keeps the rule. The N×M source-class explosion and the resolve-clones are the same "model not yet shared" smell, not facts to preserve.)

## Contents

- [Vocabulary](#vocabulary)
  - [Tag structural vocabulary](#tag-structural-vocabulary)
  - [Language](#language)
- [Invariants](#invariants)
  - [I1 — Source-analog resolution (the base-tag mental model)](#i1--source-analog-resolution-the-base-tag-mental-model)
  - [I2 — `use` dispatches analog-vs-option, UNIFORMLY across all sources (Model B)](#i2--use-dispatches-analog-vs-option-uniformly-across-all-sources-model-b)
  - [I3 — Empty `use` is the stripped default, not a third state](#i3--empty-use-is-the-stripped-default-not-a-third-state)
  - [I4 — Qualifying gate for a NEW `use:` value (two-sided)](#i4--qualifying-gate-for-a-new-use-value-two-sided)
  - [I5 — Label scope tracks source scope](#i5--label-scope-tracks-source-scope)
  - [I6 — try_ is a transparent fallback wrapper over single-string slot outputs](#i6--try_-is-a-transparent-fallback-wrapper-over-single-string-slot-outputs)
  - [I7 — List mode gated by output DESTINATION (where the value lands), not output structure](#i7--list-mode-gated-by-output-destination-where-the-value-lands-not-output-structure)
  - [I8 — Field discovery projects L1's resolved-source KIND to editor time; never the runtime id, never the current post](#i8--field-discovery-projects-l1s-resolved-source-kind-to-editor-time-never-the-runtime-id-never-the-current-post)
  - [I9 — L1 ambient resolution: the factory picks the base source by CONTEXT, never by `$post`](#i9--l1-ambient-resolution-the-factory-picks-the-base-source-by-context-never-by-post)
  - [I10 — A tag entry's lifecycle is a HAND-SET fact, never derived from registration state](#i10--a-tag-entrys-lifecycle-is-a-hand-set-fact-never-derived-from-registration-state)
  - [I11 — A composing tag must thread the editor-injected `id` into every post-based sub-read](#i11--a-composing-tag-must-thread-the-editor-injected-id-into-every-post-based-sub-read)
  - [I12 — Link-wrappability is a property of the VALUE, not of the source kind](#i12--link-wrappability-is-a-property-of-the-value-not-of-the-source-kind)
  - [I13 — Wire ERA is decided PER SLOT, never per tag](#i13--wire-era-is-decided-per-slot-never-per-tag)
  - [I14 — A source chain's ROOT is not a step](#i14--a-source-chains-root-is-not-a-step)
  - [I15 — An ambient read must be SPELLED, never reached by fallback](#i15--an-ambient-read-must-be-spelled-never-reached-by-fallback)
  - [I16 — A slot's SOURCE *is* a base tag's source; the fold is storage, not a second model](#i16--a-slots-source-is-a-base-tags-source-the-fold-is-storage-not-a-second-model)
  - [I17 — A tag's serialized option order has THREE readers, and they must agree](#i17--a-tags-serialized-option-order-has-three-readers-and-they-must-agree)
  - [I18 — Offering a source is not resolving it](#i18--offering-a-source-is-not-resolving-it)
  - [I19 — A limit bounds USABLE sources](#i19--a-limit-bounds-usable-sources)
  - [I21 — A public registration API is DEFINED before the hook its callers run on](#i21--a-public-registration-api-is-defined-before-the-hook-its-callers-run-on)
  - [Retired invariants](#retired-invariants)
- [Pointers](#pointers)

## Vocabulary

The terms the invariants below are written in, defined once. Output-shape terms are not here; see the header.

### Tag structural vocabulary

How a tag is *constructed*, independent of what it DOES with reads (rooting/selecting/combining behavior is a separate, not-yet-canonical axis — don't coin a genus until a second instance earns it).

**base tag**:
An atomic tag that resolves ONE read target of its own (`text`, `title`, `image`, `email`, `phone`, `datetime_*`). The read-pipeline atom. `email`/`phone` are first-class base tags despite their own link mechanics ([tag-reference.md §Email/phone]).

**modifier** (originally, and canonically, the **prefix** sense):
A **prefix** that fans ONE base tag out into a variant — `{{text}}` → `try_text`, and until 1.21.0 `term_text` (minted by `register_modifier()`, deleted in 1.22.0; `try_` is the remaining modifier-template product). "modifier" names the **prefix/fan-out registration topology**, NOT a behavior. The adjective says what the prefix does to its single wrapped base tag: **context modifier** (`term_`, now removed — re-anchored the entity/source; [I4] "rooting") vs **functional modifier** (`try_` — alters the composition function over slots). Both fan out; both wrap.

**Not a modifier ≠ a base tag.** A standalone tag that **absorbs multiple base tags as slots and assembles** their reads (`join`) is neither: not a prefix/fan-out (no `join_*`), and not an atom (resolves no read of its own — it composes base-tag reads). It occupies a THIRD structural position. ("**absorb**" is the house verb — base-tag *enhancements flow through automatically* to the slots: when `text` gains a feature, join's text slots absorb it. The behavioral-inheritance property, distinct from the moment-in-time structural containment.) A genus noun for the structural position is **deliberately deferred** — `join` is the only instance today; a standalone `{{try}}` collapse would be the second that earns the abstraction. Until then: describe it ("standalone, absorbs base tags, assembles"), don't name a genus.

**A FOURTH position — opaque delegation (`{{call}}`).** A standalone tag that reuses **L1 post-resolution ONLY** (binds the loop-correct post entity) then **delegates to an opaque PHP function** — no L2 resolve-field, no L2b fetch, no L3 assemble; no resolved field, no field value, output is whatever PHP returns ([tag-reference.md §Call tag]). It is neither an atom (resolves no read of its own — it binds a post, then a function reads), nor an absorber (`join` — composes *base-tag* reads; `{{call}}` composes nothing, the function is opaque), nor a prefix/fan-out. It sits OUTSIDE [I6]/[I7] (no list mode, no composite, no analog — single string). It is **deliberately post-context-only, NOT source-agnostic** — the inverse of the [I1]/[I4] "just works across post/term/site" base-tag spirit: it offers `src:current`/`src:ref` only (both post-yielding), filtering `src:site`/`srcTermIn` at the source level ([I4] applied to sources, not `use:` values). Genus still **deferred** (describe-don't-name): the position is now distinct from base/modifier/absorber, but one instance does not earn an abstraction.

**Editor grouping ≠ structural class.** A consuming tag may share the base-tag GROUP in the GB picker for UX (precedent: `email`/`phone` sectioned with base tags for presentation, [tag-reference.md §base tags]) without BEING a base tag. Presentation grouping never implies structural identity.

### Language

Terms for the **source-resolution model** (the L1/L2/L3 read pipeline shared by text/email/phone/datetime/join/try_). The shared L1/L2 seam is `bws_resolve_field_values` (field-helpers.php), reached by `email`/`phone` through `bws_contact_read_raw()`. The other base tags share L1 through `bws_base_read_source()` and are not on that seam; datetime stays off it pending a format-aware read arm. The staging decision is recorded in `docs/design-history/try-email-phone-and-slot-derivation.md`.

**Read target** (casual shorthand: **target**):
The **declared read intent** of a tag — its (source + key) specification. `{src:ref|key:email}` is one read target. Either part may be **explicit** (written token) or **implicit** (stripped default / recovered: source unset → current/context-default; both unset on `{{title}}` → analog). The resolved *intent*, NOT the literal token string. (Implicit/explicit/unset axis: handoff source-analog mode terminology. **#19 = read targets with an implicit source resolved by WP context.**) "target" alone always means read target — NOT resolved source. _Avoid_: "entity", `{kind,id}`.

**Source binding** (two orthogonal axes describing WHERE a source's read-entity comes from — classifies every `src` flavor, drives the [I4] qualifying gate at the source level):

*Axis 1 — invocation (is a source serialized?):*
- **implicit** — no `src` token; the tag infers its entity from WP context. The bare queried tag ONLY (`{{title}}` on a singular/term archive, #19).
- **explicit** — a source is serialized (author-selected). EVERY other flavor, incl. `src:current` (same OUTCOME as implicit — reads the queried item — but explicit once written, e.g. a serialized try_ slot 2+). "selected" is an informal synonym for explicit (the author selected a Source); it is NOT a pole name — all three axis-2 flavors below are "selected" in this loose sense.

*Axis 2 — entity provenance (who supplies the read-entity — the meaningful split among explicit sources; the implicit tag's hidden provenance is always `detected`):*
- **detected** — an ambient signal supplies the entity, so it varies per render: WP query object / query-loop item (`src:current`, term-archive), a related-post step (`src:ref`), or the active Site View / user session (`src:view`). `src:view` is detected-yet-explicit — detection is NOT the same axis as implicit/explicit.
- **global** — no per-entity read; a site-wide datum (`src:site`). A Site View may ALSO act site-wide, but `src:view` stays **detected** because a signal (the active view) selects it; `src:site` consults nothing.
- **ID** — the author identifies ONE specific entity and its id is serialized into the token (probable `src:<type>,<ID>` shape, **not final**). The **ID source** — the only flavor carrying a serialized entity id. This is the "specific resource" concept the qualifying gate points at (FW-39 ID source, FW-33 `term_` deprecation). Names the mechanism (serialized id) = the provenance (author supplies it).

Grid: `implicit`→bare queried (detected). `explicit`→ detected (`current`/`term`/`ref`/`view`) | global (`site`) | ID (`src:<type>,<ID>`). Prefer **global** over "fixed" for `site` — "fixed" also fits ID sources (fixed-per-render), so it under-discriminates. _Avoid_: "contextual"/"context source" as the NAME of this axis-2 pole — say **detected** (the pole spans query, a `refs` step, AND session/view; "context" in the doc means specifically the #19 *query*-context, a subset, so naming the whole pole "contextual" blurs it with that subset). "context modifier"/"context-aware"/"context kind" elsewhere are unaffected. Also avoid "entityless" for `global` (collides with unresolvable-read / post/0 empty).

**Author register for an ID source — SELECT a SPECIFIC entity; "pin" is retired here.** The verb an author performs is **select** (they select a term from a picker); the adjective naming the flavor is **specific** ("a specific term", "a specific source"); **fixed** is allowed as a plain-English gloss ("the same term on every page") but never as the flavor's NAME, because it fits `global` equally and so discriminates nothing — which is the same reason the Grid above rejects it for `site`, read from the other end. "Selected" stays barred as the flavor's NAME by the axis-1 rule above; verb yes, name no. The canonical model name is unchanged: **ID source**. _Avoid_ across the whole entity sense: "pin", "pinned", "pinning", "unpinned", "repin" — **`pin` is reserved to its OTHER meaning, an assertion that holds a behavior so it cannot drift** (`docs/doc-rules.md`'s axis-ownership doctrine, "pinned by `<harness>`", "a harness may name an axis it mechanically PINS"), and the two senses were living in the same files. INTERNAL identifiers for the mechanism take the stem already shipped as public API rather than a new coinage — **`root_arg`** and **`argless`** (`SourceInterface::get_root_argument()`, `ROOT_ARGLESS_OWNER_RESOLVES`, the `arg` key on a `bws_dynamic_tags_chain_roots` spec): "a pinning root" is **a root that takes an argument**. The author register and the identifier stem are deliberately different words for the same thing — author terms never name the wire ([`docs/editor-tag-previews.md`](docs/editor-tag-previews.md) owns the author-facing strings).

**Current context**:
The entity a tag is rendered FOR — the queried object or the query-loop item it stands on, supplied **ambient**ly. Every **detected** source path STARTS here (a **global** or **ID** root does not — it consults no context), and a path with no steps also ENDS here: an unserialized `src`, and `src:current`, resolve to the current context unchanged, so on those tags it is also the **resolved source**. The author-facing label is "Current Context". _Avoid_: "location" (collides with field discovery's Location filter), "final source" (say **resolved source**).

**Ambient**:
Supplied by the RENDER's own context rather than by the wire — the queried object on a
singular page, term archive or author archive, or the item a query loop is standing on. An
ambient read is legitimate ([I15] says when), and "ambient" never means "whatever is left
over": it names one specific supplier.

**Query-loop item**:
The one entity a query loop hands a block for the iteration it is rendering inside: GB's `generateblocks/loopItem`, or, on the front end, the row of core's Terms Query (a term) or Query Loop (a post).
Four shapes are recognized: a **post** — any query type, so a plain post loop and a
relationship loop look the same to us — a **term**, a **user**, or a **repeater row**, a bag of fields
with no entity identity of its own (kind `meta_row`). The term and user items measured so far came
from a co-resident query extension; GB core's own loops yielded posts. A shape
that fits none of the four is a fifth state and is **not** "no loop": we are in a loop holding an item we cannot read,
and it refuses rather than resolving the surrounding page ([I15]). Which shape an item IS, is decided
by `bws_classify_loop_item()` (field-helpers.php) for GB's item and by `bws_core_loop_row()`
(enclosing-loops.php) for a core row, and by nothing else. Where loops nest, the
innermost item is the one that counts, whichever plugin made the loop. "Query loop"
itself is the output shape defined in [`tag-reference.md`](docs/tag-reference.md) §Output shape.

Say **query-loop item** where the umbrella is the subject — defining it, or mapping iterations to what
they hold. Once the loop is the subject, name the shape alone: *a post*, *a term*, *a user*, *a
repeater row*. Never "post item" or "repeater-row item".

_Avoid_: "mode 2a" / "mode 2b" (numbered against a Mode 1 that no longer exists, and defined in no
committed file); "row" for the post shape, which is not
row-shaped; "loop row" for either.

**A query-loop item is GIVEN; a fan is DERIVED** — and that is the whole distinction between the two
iterations live in one render. The item is a ROOT: GB chose it, and a source path starts there. A
**fan** is what our own path produces from a root (`refs`/`terms`/`rows` steps), and what it yields are
**sources**, never "items". So: **"loop" alone always means a query loop, GB's or core's**; our iteration over a fan
is never called one, whichever shape the item has.

**Kind determination** (a third axis, alongside the two source-binding axes above, and
independent of both): *when is the kind a chain resolves to knowable?* Four answers, and
they must stay four — collapsing render-time and unrecognized into one "unknown" is what GH #109 cost, and collapsing settles-at-render into render-time costs the same way.

- **parse-time** — the wire names the kind. Reading the parsed chain is enough; no render needed.
- **render-time** — the wire cannot say, so the factory answers when the tag runs. Covers BOTH an ambient root and a registered source answering for itself, which is why the name says *when* rather than *how*. Spelled `render_time` in code.
- **settles-at-render** — the chain STEPS, and whether it lands on a post or a term is known only once the factory answers (`parent` off the current context). Not render-time: a reader that takes the render-time shortcut reads the root and drops the step. Spelled `settles_at_render` in code.
- **unrecognized** — the wire names step vocabulary we do not have. Not "known later": there is nothing to know, and the chain short-circuits to empty. Spelled `''`.

Which answer a given chain gets is `bws_fold_chain_resolution()`'s to decide and is stated
there. Note the layering: this axis says what kind SHOULD arrive, while resolvable / exists /
visible below says whether anything DID — a render-time chain makes no promise that the
factory finds something, and an unresolvable source is not an unrecognized one.

_Avoid_: "static"/"dynamic" for the first two poles ("dynamic" is this plugin's own name, and
"static analysis" is a term of art this vocabulary deliberately does without); "base" for the
render-time pole, a former spelling — it reads as "the base tag" on the two
surfaces where that is false, a root-only chain in a `try_` or `{{join}}` slot.

**Resolved source**:
L1's output executing a target — the **bound *where*** a read happens, key not yet applied. post/term carry an id (meta-read needs one); **site** carries the `wp_options` namespace; future ones (#19 date/search, possible external Site-Views option-set source) carry their own payload. id is a post/term implementation detail, not universal. **Payload may legitimately vary by read mechanism within one kind:** a site field value is read through `bws_site_read_option()` (GB's options handler), while a step off a site source reads ACF `get_field( key, 'option' )` in `bws_pipeline_default_reader()` — same `site` kind, different read path. Frame-B variable payload (ADR 0002). **Distinguish legitimate payload-variance from a contradiction-to-refactor:** a resolved-source payload smuggled through an argument meant for something else (a literal `'option'` passed through a post-id parameter, say) contradicts this model and is REFACTORABLE, not canonical; so is any read that collapses a fanning source to one target → fix the code, don't model around it.

**Resolvable / exists / visible** (properties of a resolved source — three of the four levels a candidate passes on its way to output; the fourth, *a non-empty read*, deliberately gets no noun because the phrase is already precise):
- **resolvable** — L1 emitted a bound: the source layer produced a `ResolvedSource` for it. Says nothing about what the bound names — a relationship field holding the id of a deleted post is resolvable; the bound exists, it names nothing.
- **exists** — the bound names a LIVE entity. VIEWER-INDEPENDENT, which is the whole reason it is its own level: existence is checkable with no viewer in hand and permission is not, so the two are enforceable atomically at the engine gate (split out of *visible*, 2026-08-21). A trashed post EXISTS; what it fails is *visible*. Which entity kinds are tested, and how, is the gate's own rule — `bws_is_source_usable()`'s PHPDoc (`includes/helpers/source-usable.php`) owns it.
- **visible** — the existing entity is one **the current viewer may read**. VIEWER-RELATIVE, deliberately, not a fixed status allowlist: the same author previewing their own draft must resolve it, which only works if the test is relative to who is asking. Enforced with [I19] at the engine's gate predicate, whose PHPDoc owns the deciding rule (decision record [ADR 0007](docs/adr/0007-a-limit-counts-usable-sources.md)); the gate applies at EVERY step, so an entity failing it cannot be a stepping stone — a chain routed through it is cut at that hop. An integrating plugin may narrow *visible* further through a filter, never widen it ([plugin-integration.md §3](docs/plugin-integration.md#narrowing-who-may-see-an-entity)).

What a LIMIT counts against these levels is `usable`, which is a property of the limit schema, not of a source — defined once beside that schema ([tag-reference.md §List mode](docs/tag-reference.md#list-mode-limit--sep)), never here.

**Resolved field**:
L2a's output — **WHICH field to read**, determined by (resolved-source TYPE × implicit/explicit key options). Author-perspective: the field worked out before the fetch. Where the **analog** lives — `use:default` on a term resolves the field to "term name"; **I2 Model-B `use`-dispatch operates here** (use × source-type → field/analog). _Avoid_: confusing with field value (the datum).

**Field value**:
L2b's output — the **fetched datum** off the resolved field. The raw value before L3 assembly.

**Singular vs fanning sources**:
A resolved source is **`ResolvedSource[]`** — a list, usually length 1. A root (`current`, `site`) is **singular**: exactly one, always. A **fanning** step (`refs` — ACF relationship/post-object array; `terms` — taxonomy term set; `rows` — repeater rows) **may** resolve many. List mode originates here — *a fanning source, read once per source* — NOT a read-time loop.

**`fanning` is a STATIC property, read off the wire: capacity, not outcome.** A fanning step routinely resolves exactly one (a relationship field limited to 1, a single-term taxonomy, a one-row repeater), and that is not a different kind of source. The runtime count is a **length**, and needs no adjective. This split is what FW-63's dispatch depends on — I8 forbids a live probe, so "does it fan" must be answerable from the wire alone.

(The engine's fanning step never collapses to its first source. The tag-level `limit` default of 1 is selected by the source SPELLING — flat wire keeps it, chain wire does not; see `bws_limit_default`. **A SLOT's default is selected the same way, by the SLOT's own spelling**, which cost a seam change: the flatten collapses a slot's chain to a flat triple before any container arm resolves a limit, so the spelling is gone by the time the question is asked and the seam has to report the era it erased. Only where the slot's own chain FANS, though — a slot spelling `src(same)`, or an argless `refs`, fans by CARRYING OVER a source another slot already bounded, and a limit does not carry forward.)

_Avoid_: "target cardinality" (the property is the SOURCE's, and §Read target reserves "target" for read target); "plural source" as a claim about a given render (says outcome where only capacity is known); "multi-valued" (a step produces resolved *sources*, not **field values**).

**Inherit vs carry over** (two relations between a slot and another source; one word each, never swapped):
- **inherit** is the PARENT relation: a slot reads from the source its CONTAINER resolved to. A `{{table}}` column inherits its row; an empty column chain means exactly that, and a chain that steps from the row is written `src(inherit;…)` (the editor's "Tag Source"). Per row, so one column resolves once for every row.
- **carry over** is the SIBLING relation: a slot takes what the PREVIOUS slot used. `src(same)` / `use(same)` in a `{{join}}` slot or a `try_` attempt. `{{table}}` offers no `same`; its "Copy Previous Column's Source" writes a copy of the previous chain instead.

_Avoid_: "inherit" for the sibling relation (its former name); "same" for the parent relation. Schema: [`tag-reference.md` §Table tag](docs/tag-reference.md#table-tag) and [§Folded slot wire](docs/tag-reference.md#folded-slot-wire-multislot-containers).

**Inert chain**:
A source chain that resolves to **nothing on every tag, for a reason readable off the wire alone**: an unknown step slug (the engine short-circuits, [I14]), an unregistered root token, or a retired source token. Decidable at parse time with no per-template knowledge, which is what makes it sayable in an editor preview — see [`editor-tag-previews.md` §Inert-chain warning](docs/editor-tag-previews.md).

Three neighbours it is NOT, each of which renders empty too:
- **Unfinished** — a fanning step with no argument (`src:terms` with no taxonomy). Expressible and half-written; the author's next act is to finish it, not to replace it.
- **Unconfigured** — no read stated yet. A normal in-progress state.
- **Unimplemented** — well-formed wire no arm consumes *yet* (a `rows` step on `{{image}}` or `{{datetime_single}}`, FW-74's remaining families — `{{text}}`, `{{content}}`, `{{email}}` and `{{phone}}`, and with them every slot that absorbs the text read, consume one since 1.21.0). **Unimplemented is not inert**, and conflating them is the mistake this term exists to prevent: it encodes a per-template fact with a shelf life, and the tag becomes correct without anyone touching the sentence that called it broken. The example moving under this definition, and the definition not needing a word changed, is that shelf life arriving.

_Avoid_: "unsupported source" (it named a limit of the *storage*, not of the source); "invalid" (reserved for the `src:site`-on-a-modifier combo, which is invalid *for that tag* and resolves fine on the base one).

**Output destination** (list-mode divider — see I7):
WHERE a tag's produced value lands, gating list-joinability. **Text-flow value** (text/email/phone/datetime) → joinable. **Attribute slot** (image URL → GB `<img src>`; tag returns string, GB injects) → singular. **Body/document** (content) → not `sep`-joinable. _Avoid_: "inline/block structure", "query-loop boundary", "entity-count" (wrong-axis — superseded). Image proves destination ≠ structure: a plain URL string excluded by its attribute destination, not by being "block".

**L1 / L2 / L3** (layers executing a read target):
- **L1 — resolve source:** source options → `ResolvedSource[]`. The *where*; no key. Recovers implicit/unset source (→ #19 context resolution).
- **L2a — resolve field:** (resolved-source type × key options) → **resolved field** (which field/analog). I2 Model-B dispatch.
- **L2b — fetch value:** (resolved source, resolved field) → **field value**. Dispatches post/term → meta, site → option. Once per (source × field). Current code: `bws_read_field` / `bws_read_term_field` / `bws_site_read_option`; email/phone wrap L1+L2 as the shared `bws_resolve_field_values` (the seam — handles src:site, srcTermIn list mode, single post/term).
- **L3 — assemble:** per-tag compose over sources × fields (implode/`sep`, datetime range, join template, mailto/tel wrap), landing in an output destination. Per-tag; L1/L2 shared.

A tag reads **K fields × T sources** and assembles: text=1×1 (or 1×N via a fanning source), datetime/phone-ext=2×1, join=N×1, email-via-srcTermIn=1×N.

## Invariants

Numbered for citation. A number is never reissued; see §Retired invariants. A new or renamed invariant also updates its line in §Contents.

### I1 — Source-analog resolution (the base-tag mental model)

Each base tag, when it resolves to its DEFAULT `use` token, yields the best intrinsic **analog** datum for the active source, where one exists:

| Tag | post | term | site |
|---|---|---|---|
| `title` | post title | term name | site name |
| `content` | post content | term description | — (no body datum) |
| `permalink` | post URL | term URL | `home_url()` |
| `image` | featured | — (gap, #29) | logo (via explicit `use:featured`) |
| `text` | keyed by nature in ALL contexts (default = key, key required) |

Where a source has no intrinsic analog (term image, site content-body), the default resolves to empty + key required — an **honest gap**, not a fabricated value.

**Scope:** base-tag callbacks + try_ **slot 1** only (the strip-default-first-value position). Try_ slot ≥2 empty wire = "same as previous slot" (carry-forward), NOT analog re-derivation.

Schema/per-tag detail: `tag-reference.md` §Source-analog resolution. Build record: [`docs/design-history/src-site-unified-source.md`](docs/design-history/src-site-unified-source.md).

### I2 — `use` dispatches analog-vs-option, UNIFORMLY across all sources (Model B)

`use` is the analog-vs-option selector — the same lever in every source, including `src:site`. `use:key` (or the stripped key-mode default) → field/option read; a named analog `use` value → that source's analog datum. The lever is the `use` VALUE, never key-presence. `src:site` selects the wp_options namespace the way `src:current` selects post meta — it does not branch independently of `use`.

- `fixed` is the one `use` value that reads nothing: it returns the author's typed text once per resolved source, and the editor never writes it beside `key` (a hand-edited pair reads as `key` until the editor normalizes it).
- NO `use:option` value exists anywhere — option IS a key-read reached by `use:key`, namespaced by `src`.
- Each base tag's `use` default is its own (text/image → `key`; content → `content`; permalink/title → none). "`use` unset" does NOT universally mean key-mode.

Enforced at: `bws_site_resolve_value` PHPDoc (base-tags.php). Detail: `tag-reference.md` §Field options.

### I3 — Empty `use` is the stripped default, not a third state

A `use`-dispatcher MUST canonicalize an empty wire `use` to the tag's FIRST enum value before dispatching — every read site does so through `bws_use_effective()`. Dispatching on the literal `''` silently drops the option read for tags whose default IS key-mode. Which value a tag's enum leads with is no longer bound here: key-mode was required wherever key-mode and a named analog share one enum only while a stale `key` could not be auto-unset, and the editor now deletes it when `use` leaves key-mode (FW-142). The one open flip is FW-143 (`image`).

**The per-tag VALUE has one owner, and a read site never restates it.** Registration blanks the first enum value so the wire never carries it; a read site recovers it only through `bws_use_effective()`, and a literal `?? '<value>'` at a read site fails the census in `use-stripped-default-test.php`. What the convention never covered is where the value is *stated* — that is `BWS_USE_STRIPPED_DEFAULTS`. **Absence from it is a statement:** a tag with no `use` enum (`title`, `permalink`, datetime) has no read axis, so its default is `''` and nothing may assert one for it.

<!-- Drift resolved toward the code 2026-12-09, on the maintainer's decision: the old text called ~20 `?? '<value>'` reads the convention, but FW-142 had already moved every one to `bws_use_effective()` and the census in `use-stripped-default-test.php` holds that. -->

Enforced at: `BWS_USE_STRIPPED_DEFAULTS` PHPDoc (`registration-helpers.php`) — the obligation, the value, and the key-mode constraint. `bws_site_resolve_value`'s PHPDoc carries the B6 regression that produced the rule, as a worked instance. Pinned by `tools/test/use-stripped-default-test.php` (map ⟷ leaves, plus a census of every read site). Convention detail: `tag-reference.md` §Default serialization strategy.

### I4 — Qualifying gate for a NEW `use:` value (two-sided)

A new named `use:` value (or per-source analog) MUST satisfy AT LEAST ONE of two tests; reject ONLY if it fails BOTH:

1. **Uniqueness** — offers an affordance no existing path gives: a datum unreachable elsewhere, OR a transform/traversal that adds value.
2. **Strong cross-source analog** — fills the SAME conceptual slot as the tag's analogs in other sources (so the bare tag "just works" per context), even if the datum is also reachable via `key`/GB-native.

A value failing both (datum already reachable AND no transform AND no cross-source slot) is proliferation → reject. "Feeds a multi-slot tag" is NOT sufficient (decouple via #26). This is a **decision-time process gate**, not a runtime invariant.

**Applies at the SOURCE level too, not just `use` values.** Offering a *source* on a tag is the same gate: a source qualifies on a tag iff it's either uniquely useful there or fills a cross-source slot the tag's purpose implies. `src:site` on `{{call}}` fails both — it yields no post id for a `$post_id`-contract function, and it fills no post-binding slot → `{{call}}` offers `current` and `ref` only. **A fallback across two sources is not a source.** "Read this entity's field, else fall back to the site field" is a **`try_` tag's attempts** (attempt 1 reads the entity, attempt 2 reads site; attempts keep a site slot via `try_allow_site_slot`), never a second source offered on a single-slot tag. A separate future affordance — falling back to *one specific entity* rather than the global site — is what the **ID source** (`src:<type>,<ID>`; §Language "Source binding", FW-39) would add as its own slot flavor; that is a distinct flavor from the global site rung, not what the site rung is.

Worked examples + verdicts: `tag-reference.md` §Qualifying test (incl. the source-level `{{call}}` row). Drove cutting `text use:tagline` (the site Tagline has a tag-less path — GB native `{{site_tagline}}` or `key:blogdescription`).

### I5 — Label scope tracks source scope

Adding a source type that routes through an EXISTING shared control (the `use:key` field-key path, the `key` control) widens what that control covers → its LABEL must be reconsidered. A stale label that omits a now-valid source is a defect. Every new-source addition includes a label-review pass over shared `use`/`key` controls.

(Future: src-dynamic per-entry labels — #33 / V10a; entry filtering — #27 / V10b. Both share the `cloneElement(options)` JS seam.)

### I6 — try_ is a transparent fallback wrapper over single-string slot outputs

A `try_` tag resolves its **attempts** in order and surfaces the first non-empty one; it does not compose, decompose, or transform that result. (_Avoid_: "try_ chain" — **chain** names a source chain, and an attempt HOLDS one, so the two nest. _Avoid_: "fallback" for the mechanism — `fallback` is a live option key.) A slot resolves **identically to the same underlying tag used standalone** with the same options — full parity. Whatever the slot's own resolve produces is what try_ surfaces.

- **Output unit is one finished string per slot.** Value-count- and field-count-agnostic: one field (`{{email}}` one address), many fields composited (`datetime_range` → `start–end`), or one field enumerated to many values list-joined (`text` + `sep`) — all legal slot outputs. ALL composition (link-wrap, extension append, range formatting, list-join) happens INSIDE the slot's own resolve/core, NOT in try_ machinery.
- **try_ machinery does exactly two things:** pick the first non-empty slot, and (when that slot is itself in list mode) `implode($sep)` its already-finished per-item strings. No per-item transform hook — slot items arrive fully composed (`try_item_fn` was considered and cut; composition-in-resolve is the rule).
- **Scope boundary = the list-mode divider (I7), NOT value-count or entity-count.** try_ list-joins a slot's items iff each item is inline-level (I7). Block-level output (staff card, `<img>` figure, `{{content}}`) ∉ list mode → not joined. The old "repeated markup over N entities / query-loop" framing was wrong-axis: a staff card is excluded because it is **block**, not because it is N entities. I7 subsumes the query-loop case.

Consequence: a `try_` tag that truncates a list its base tag would join is a **parity defect** (try_ must be transparent to the slot's own list mode). Enforced at: `generate_base_try_tags()` slot resolver PHPDoc. Schema (list mode / composite per tag): `tag-reference.md` §List mode, §datetime. Narrative: `docs/design-history/try-email-phone-and-slot-derivation.md`.

### I7 — List mode gated by output DESTINATION (where the value lands), not output structure

Whether a tag's output participates in **list mode** (a fanning source, read once per source, items joined with `sep`) is gated by **where the produced value is consumed**, NOT by whether the source fans, key count, or inline/block structure. Three destinations:

- **Text-flow value → list-joinable.** text, email address, phone number, datetime — produce a value that lands in free text flow. N such values join with `sep` into one string. ✓ list mode.
- **Attribute slot → singular.** `{{image}}` returns a **URL string** (or attachment id) that GB injects into an `<img src>` / attribute — the tag never emits `<img>` itself (base-tags.php:1027 returns a string). An attribute holds ONE value; `url1, url2` breaks it. Plural target collapses to first. ∉ list mode — because of the **destination**, not because the output is "block".
- **Body/document → not `sep`-joinable.** `{{content}}` returns post-body markup. Joining two documents with `, ` is incoherent (they are bodies, not values). ∉ list mode — its own exclusion reason, distinct from attribute.

**Key correction:** an earlier framing said "inline-level joinable / block-level not." Wrong — `{{image}}` is a plain URL string (not block markup), yet is excluded because its **destination is an attribute slot**. The gate is destination, not structure. (Superseded framings: entity-count "query-loop" boundary; inline/block structure.)

Single divider for list-joinability everywhere (base list mode + try_ I6 + read-target model): **does the value land in text flow (joinable) or a single-value slot / document (not)?** Narrative: `docs/design-history/try-email-phone-and-slot-derivation.md`. Schema: `tag-reference.md` §List mode.

### I8 — Field discovery projects L1's resolved-source KIND to editor time; never the runtime id, never the current post

The `bws-field-combo` field selector (shipped 1.13.0) is **editor-time discovery**, orthogonal to the runtime L1/L2/L3 read. Its scoping axis is the resolved-source **KIND** (post/term/site) — the ONE half of L1 that is knowable at editor time, projected from the sibling `src`/`srcTermIn` tokens by a **static map** (`presetKind`), with **no L1 call and no runtime id** (id is a runtime-only L1 output). So the selector's location filter presets ONLY from safe source tokens (`srcTermIn`→term, `src:site`→site; `src:ref`→unscoped, since the post type a `refs` step lands on is not statically known); it **NEVER assumes the editor's current post is the read target** — that assumption is exactly the GB-native selector's blind spot (it reads the container post's meta in Patterns/Elements/templates) that this feature exists to escape.

Two corollaries bind:
- **Offered ⟺ resolvable.** The endpoint offers only keys the runtime resolver would accept (one shared `bws_field_key_disallowed()` gate; `_`-protected allowed, `DISALLOWED_KEYS` refused) — a discovery/runtime contract, so an offered key never silent-empties.
- **Bare key is the only serialized identity.** The control serializes the plain key exactly as the old text input did (pure render swap); a key can map to many fields (same key, different labels), so on reopen an ambiguous key shows RAW and asserts no specific field, unless the slot's source settles which one it is (the fields that source can reach agree on one). Discovery labels are display-only, never part of the wire format.

Load-bearing detail lives as PHPDoc on the enforcers: `field-combo-control.js` (kind projection, merge-by-`(kind,key,label)`, ambiguous-key display) + `field-discovery.php` (`scopes_equal` keep-both, per-subtype registered meta, the DISALLOWED gate). Schema: `tag-reference.md` §Custom control types. Rationale + follow-ups: `.scratch/plans/field-selector.md`.

### I9 — L1 ambient resolution: the factory picks the base source by CONTEXT, never by `$post`

The traversal pipeline (shipped 1.14.0) resolves *where a bare tag reads from* through a single **source factory** (`bws_resolve_base_source`), by a fixed precedence — the load-bearing rule the whole context-aware feature rests on:

1. **Explicit `src`** (site / registry source / `ref` as a step off the base) — author intent always wins.
2. **Query-loop item** (`bws_get_loop_item_context`) — a bare tag inside a query loop reads the ITEM the loop is standing on (a post, a term, a user or a repeater row), not the archive; an item matching none of those shapes is refused rather than read, so nothing from an entity the wire never named reaches the page ([I15]). Which shape an item is, is `bws_classify_loop_item()`'s to decide and is stated there.
3. **Ambient queried object** — `get_queried_object()` is a `WP_Term` → the **term** (the #19 term-archive kind, shipped 1.14.0); a `WP_User` → the **user** (the #19 author-archive kind, shipped 1.15.0); on a post type archive, a `WP_Post` (a page assigned to the archive, such as a WooCommerce shop page) → that **post** (#219), and any other queried object there is refused, which only `traversal-pipeline-test.php` asserts (no live archive of that shape is known).
4. **Current post** — else the singular post.

**`$post` / `get_the_ID()` is NEVER an ambient fallback.** Probe-proven: `$post` carries the main query's FIRST row on every results-bearing non-singular context (term archive, search, empty-search), so a `$post` fallback renders a plausible-but-wrong entity exactly where context-awareness matters. Only a post-shaped loop item (rule 2) or an explicit id feeds a post source. This is why the factory reads `get_queried_object()` (hook- and loop-stable), not `$post`.

Two guards keep the leak dead at the edges:
- **A claimed-taxonomy-context with no resolvable term yields EMPTY, never the leaked post.** When `is_tax`/`is_category`/`is_tag` fire but `get_queried_object()` is not a `WP_Term` (deleted term, malformed query), the factory short-circuits to empty rather than falling to the current post.
- **A `{kind:post, id:0}` reads EMPTY at the seam** — a post/0 means "no post found"; the read never falls through to `bws_read_field`'s own inference (which would re-derive a rejected context).

**Term as a first-class read source** (I1 applied by context): on a term archive a bare base tag reads the term's analog — `title`→name, `content`→description, `permalink`→term URL, `text key:`→term meta; `image` has no intrinsic term analog (#29 gap) but a configured fallback still applies. A `try_` slot resolves **identically** to the same base tag standalone (I6 transparency), because both run the same term cores.

**User as a read source** (I1 applied by context; author kind, 1.15.0): on an author archive a bare base tag reads the user's analog — `title`→display name, `content`→biographical info (the `description` user meta), `text`→display name under `use:title`, else the author's user meta field (1.16.0). A `try_` slot resolves identically (I6), on the same three tags, since 1.17.0; `permalink`/`image`/datetime author analogs are deferred (they render empty, not wrong). The user kind is an ENTITY kind (carries an id; field reads via `'user_' . $id`) but reuses no post/term reader — its two analogs read `get_the_author_meta()` directly (`bws_base_user_analog_read`). Link-wrap resolves the author-archive URL (`get_author_posts_url`, the user permalink-analog in `bws_resolve_link_url`). Unlike the term kind there is NO degenerate guard — a zero-result author archive still resolves the `WP_User` and does not leak `$post`.

**Query context as a read source** (I1 applied by context; five entity-less kinds, 1.19.0): on a date archive, a post-type archive (except one whose queried object is an assigned page, which reads that page), search results, a 404 or the latest-posts home a bare base tag reads the context's own analog — `title`→core's document-title branch for that context (archive label, date span, search heading, the GP 404 borrow, site name), `content`→the post type description on a PTA and the GP 404 text borrow, `text use:title`→the same heading as `title`; `image` has no query-context analog either, but — like the term column above — is claimed with an empty value and states a configured Media Library fallback rather than rendering empty; everything else renders empty, never `$post`'s value. The resolved source carries sub-kind + payload and no id (PTA's `queried_object` is a `WP_Post_Type` with `queried_id` 0 — captured 2026-07-18), so link identity is null (I12). A `try_` slot resolves identically (I6) on the same three tags; the other six families render empty. Explicit sources and query-loop items win, as in the term and user columns. The per-kind option surface (search format, 404 override, home title-source) stays deferred on FW-9. Detail: `tag-reference.md` §Context coverage; decisions of record in `.scratch/plans/context-aware-base-tags.md`; rows `tools/test/context-test-matrix.md`. *[This paragraph replaced a "still Phase 2 … falls through to `$post`" clause on 2026-08-29: the kinds shipped first (`2188c96`, PR #129) and that change's doc sweep missed this file, so the doc moved to describe what shipped rather than the code being wound back — the decision itself had moved, in the grilling session the plan records.]*

**AMBIENT IS `current`, AND IT IS KIND-AGNOSTIC; AN ENTITY-KIND ROOT THEREFORE TAKES AN ARGUMENT** (1.20.0, FW-39). Everything above is what ONE root means: `current`, which is also what an absent `src` stands for, and which answers with whichever kind the four rules land on — post, term, user or query context. No second root can mean "whatever the page is about", because that meaning is already taken and is already kind-free. So a root named for an entity KIND has only one question left to answer, WHICH ONE, and it answers it from an argument the author supplies (`term,34`, `post,1692`); a bare `term` or `post` root names no entity and resolves nothing rather than collapsing back into `current` under another spelling. This is why the two are not alternative ways to say the same thing and why neither replaced the other when both shipped. The argument's own grammar, the argless policy and the offering rule are schema: [`tag-reference.md` §Root enum membership](docs/tag-reference.md#root-enum-membership-1170-83). What an argless declaring root DOES is [I15] at the root layer, owned at the factory seam; what the steps off a root with an argument may do is the engine's step-input table's, owned there.

**Source reads are ACF-or-compatible, not ACF-mandatory.** A `src:ref` post step tries the ACF relationship reader (type-validated, returns an array) first, then falls back to a raw meta read, so non-ACF handlers (Pods/Carbon/core) storing a post id in plain meta still resolve — honoring the plugin's ACF-or-compatible contract.

Single-class detail is PHPDoc on the enforcers: `bws_resolve_base_source` / `bws_capture_ambient_signals` (precedence + degenerate-term guard), `bws_run_traversal` (resolved-source typedef, pure fold), `bws_read_resolved_source_value` (kind dispatch + post/0 guard; `bws_read_resolved_source` is the string coercion over it), `bws_pipeline_default_reader` (ACF-compatible ref), `bws_base_ambient_analog` (the one ambient gate, every kind — the term/user twins retired 1.19.0), `bws_base_term_analog_read` (term analog + image fallback), `bws_base_user_analog_read` (author analogs), `bws_base_query_context_analog_read` (query-context analogs, core-following). Schema: `tag-reference.md` §Source-analog resolution, §List mode. Rationale + probe: `docs/design-history/traversal-pipeline.md`.

### I10 — A tag entry's lifecycle is a HAND-SET fact, never derived from registration state

The settings page files a deprecated entry under **Deprecated** or **Retired** by a hand-set fact per entry, **never derived** from GB runtime state (`get_tags()`) — deriving it would make box placement depend on load-order timing and let a settings toggle silently reclassify entries. `MigrationRegistry::register()`'s PHPDoc owns what the values mean; this invariant states the consequences. Two axes, both hand-set:

- **Tags** — the entry's `lifecycle`: `deprecated` or `retired`, `retired` when absent. Nothing about the tag's registration, a `callback`, or an owner's say-so enters the decision.
- **Options** — Retired once `legacy_fallback_removed` is set, i.e. when the runtime's legacy-key fallback (`$options['old_key'] ?? $options['new_key']`) is deleted from the reading code. Absent = Deprecated.

**Intent and registration form are separate axes.** Whether a tag is listed, hidden or migration-only is declared where the tag registers (`bws_gb_register_tag()`'s `hidden` argument), not on its entry, and neither is derived from the other. A tag that still registers while it has an entry is hidden, never listed; the registration path never looks an entry up, so the agreement is held by `tools/test/entry-lifecycle-test.php` (rules: `docs/update-triggers.md` §Tag-entry LIFECYCLE or registration-form change).

A settings-page row may DISPLAY the tag's current registration (hidden, listed, migration only, or held by another registrar), read from this plugin's own registration record. **That display is never an input to classification**, scan-aware hiding or the allowlist; the same harness pins that the classifiers do not reference GB's registry.

Enforced at: `MigrationRegistry::register()` PHPDoc (`lifecycle`, `legacy_fallback_removed`: the axis) and `MigrationRegistry::is_entry_live()` PHPDoc (the classifier). Integrator guidance: `docs/plugin-integration.md` §4 (Migrating your own old tag names).

### I11 — A composing tag must thread the editor-injected `id` into every post-based sub-read

GB's editor **preview REST route** resolves the edited post by appending `id:<postId>` to the tag string — because `GenerateBlocks_Dynamic_Tags::get_id()`'s post fallback is `get_the_ID()`, which is **`false` in the REST context** (no main query runs). A single-read tag (`text`, `phone`, …) receives that `id` in its OWN options and resolves. But a **composing tag** — one that builds a fresh option set per sub-read (`join`'s per-slot `$slot_opts`, and any future multi-slot absorber) — **drops the tag-level `id`** unless it explicitly copies it down, so its current/ref sub-reads resolve against a nonexistent post → empty-in-editor (the tag then shows only its configuration-preview label, never the real data the sibling `{{text}}` shows).

**Rule:** a composing tag MUST thread its tag-level `id` into every **post-based** sub-read it delegates. `src:ref` sub-reads carry it too (the current post is where the `refs` step starts). Two sub-reads skip it: an **entity-blind** source (`src:site` reads a `wp_options` datum, never a post, so passing `id` there is meaningless), and a slot that **inherits a tag source**, which starts from the source already resolved. The tag source resolution is what takes the `id` then.

**Front-end safety by construction:** GB injects `id` ONLY on the editor REST route. On the front end the tag-level `id` is empty → nothing is threaded → the loop-item / ambient context (I9) resolves each sub-read, and [[feedback_loop_context_override]]'s "explicit `$post_id` wins over loop inference" is not disturbed (no explicit id exists to win). So this is an editor-only correction.

This is the composing-tag corollary to I9 (L1 ambient resolution) and I6 (a slot resolves identically to the same tag standalone — which fails silently in the editor if the id isn't propagated). Enforced at: `bws_join_callback` `$explicit_id` PHPDoc (base-tags.php). Schema/behavior: `tag-reference.md` §join (editor preview) + `tools/test/join-test-matrix.md` §Editor preview.

**Front-end analog — a RENDERED entity's inner tags.** The same "a sub-read with no id falls back to ambient" mechanism bites on the front end wherever we render another entity's block markup: `{{content}}`'s inner dynamic tags go through `do_blocks()` carrying no block context, so they read the global `$post`. On a hopped read that is the viewing page, not the post being rendered — the hopped post's structure filled with the ambient page's values. The correction is the same shape (make the target reachable to the sub-read) with a different mechanism: swap the global post for the duration, `bws_with_post_context()`. Enforced at: that function's PHPDoc; mechanism: [`post-content-processing-reference.md` §Post-context swap](docs/post-content-processing-reference.md#post-context-swap-1170); coverage: `tools/test/content-test-matrix.md`.

### I12 — Link-wrappability is a property of the VALUE, not of the source kind

A collected value carries a **link identity** — the `(kind, id)` pair `bws_resolve_link_url` consumes (`post|term|user|site`) — or it carries **none**. "None" is `null`, never a sentinel id. A value with no link identity is not "an entity whose id happens to be 0"; it is a datum that is not addressable.

**Why this is not ADR 0002's rejected `{kind,id}`:** that decision governs L1's **resolved source** (the bound *where* a read happens — payload varies by read mechanism). This is an L3 **collected value** and its consumer, `bws_resolve_link_url`, is genuinely a typed four-kind switch. The two live at different layers with different consumers, so a typed link identity here does not re-import the shape ADR 0002 rejected there — provided the no-identity case stays `null`. The moment it becomes `id => 0`, every unaddressable kind starts special-casing at every consumer, which is exactly what ADR 0002 predicted.

Kinds with no link identity are **normal, not exceptional**: `meta_row` (a repeater row is not an entity — it has no URL) today; the [I9]/#19 query-context kinds (date archive, PTA, search, 404, latest-home) since 1.19.0, refused by name in `bws_source_link_identity()` — the tracker called them "entity-less ... no field to read", and that is what they are. A new source kind's link obligation is therefore ONE question: does it address something? If not, `null`, and no consumer changes.

**Corollary — a list links PER ITEM, and each anchor spans exactly one entity.** Every collected value is wrapped against its OWN identity, and the `sep` join runs over the already-wrapped parts, so a separator never falls inside an anchor and a value with no identity prints plain beside its linked siblings rather than costing the list its links. That is what the per-value identities are for: linkability is carried by the value, so nothing about how many values survived decides whether any of them can be linked. The **per-item fallback stays suppressed** (GH #51) — the fallback fires once, in the caller, on all-empty output, never per item, because a fallback emitted per item would pollute the list with a string that is not a value. **The stated fallback addresses the sole identity the tag read, when there is one:** it stands in for that one entity's missing value, so it links to it, and otherwise prints plain. Values still link per item. Owner of the rule: `bws_sole_link_identity()` PHPDoc (field-helpers.php).

Enforced at: `bws_collect_value_list()` PHPDoc (field-helpers.php). Consumer contract: `bws_resolve_link_url` (link-helpers.php). Rationale + build record: `docs/design-history/traversal-convergence-fw49.md` §Design (FW-49 is built there, not in `traversal-pipeline.md`, which is Phase 1's own archived design doc). Related: [ADR 0002](docs/adr/0002-resolved-source-variable-payload.md), [I7] (list mode), [I9] (ambient kinds).

### I13 — Wire ERA is decided PER SLOT, never per tag

A multislot tag's slots are stored either in the **folded** form (one option key per slot, spelled as a capital ordinal) or in the **flat** form (six keys per slot). **Form purity is a property of a MIGRATED tag, not of the reader.** A half-applied migration, a hand-edit, or a block widget the converter never scanned can leave slot 2 folded between flat slots 1 and 3 — so a reader that picked one form for the whole tag would silently drop half of it.

**Rule:** decide the form per slot. Folded value present ⇒ parse it; absent ⇒ recover that slot from its flat keys. Both paths feed the same caller-held carry-forward accumulator, which is what makes a mixed-form tag resolve as its author last saw it. Two corollaries that are easy to get backwards:

- **Malformed folded wire resolves to NOTHING, not to the flat sibling.** The folded value is the author's intent; rendering a stale flat key instead is a wrong answer dressed as a working one.
- **A folded value WINS over surviving flat siblings** rather than merging with them — merging invents a configuration neither side wrote. This is also why the migration's equivalence property is blind to whether the flat keys were stripped.

(`flat`/`folded` name STRUCTURE, and are the right words here — the flat form is still what every unmigrated tag holds. Reserve **legacy** for LIFECYCLE: a spelling we read but no longer write. _Avoid_: "unfolded", "non-folded", "pre-fold".)

The same rule is why the two migration paths are complementary rather than redundant: the converter reaches stored `post_content` a scanner can walk, and tag-modal mount reaches everything it cannot. Neither is a fallback for the other, and both must write the same tag the same way.

Spans: the render seam, both previews, both migrators, the editor control, and their JS twins — four files in two languages, which is why it is here and not in one PHPDoc. Enforced at: `bws_fold_slot_struct()` PHPDoc (slot-fold.php). Schema: [`tag-reference.md` §Folded slot wire](docs/tag-reference.md#folded-slot-wire-multislot-containers). Rationale + build record: `docs/design-history/src-chain-encoding.md`. Related: [I6] (a slot resolves as the same tag standalone), [I11].

### I14 — A source chain's ROOT is not a step

A folded slot's source is an ordered CHAIN: a **root** plus N **steps**. Its first token is either an **entity root** (`current`, `site`, a registry source) or already a **fanning step** (`refs`, `terms`, `rows`), and which one it is is decidable **from the slug alone** — root slugs are singular, step slugs plural. **The plural spelling is a CATEGORY marker, never a count claim:** a fanning step *may* resolve many, and routinely resolves one (a relationship field limited to 1, a single-term taxonomy, a one-row repeater). The root binds *where* traversal starts, which is the factory's job ([I9] ambient resolution); the steps are what the engine folds.

**Rule:** compile a chain by consuming the root into the source factory and the remaining steps into the engine. Do not model the root as a step-zero, and do not let a step stand in for it. Three consequences worth stating because each has a wrong-looking-right alternative:

- **An argless fanning step KEEPS its step and loses only its argument.** A field-less step short-circuits to empty, which is the wire's own meaning. Dropping it leaves the chain with no steps, and a chain with no steps resolves the AMBIENT entity — so a tag saying "follow a relationship" read the entry it sat on. Through 1.16.x it was dropped, matching the flat shape it comes from; [I15] is why that inverted.
- **An unknown step slug compiles to an unknown engine TYPE, never to nothing.** The engine answers empty and the chain short-circuits, which is the wire's own meaning. Dropping the step would read a *different* source than the wire states.
- **A step `limit` and the tag-level `limit` are different quantities.** The first bounds one fanning step's spread, **per input source**; the second bounds the resolved-source list once, before the read. Neither bounds values — the read is 1:1. A step carries a limit only when it actually bounds the step, since absent is how the engine spells no limit. Only the first is stated by an author: no tag has registered a tag-level `limit` since v1.17.0, and the key survives as a read for stored wire. Schema + the full value table: [`tag-reference.md` §List mode](docs/tag-reference.md#list-mode-limit--sep); the decision: [ADR 0005](docs/adr/0005-limits-are-stated-where-the-source-is-stated.md).

**Partly contradicted, and tracked as a refactor rather than an exception** (per the reading posture above). The BASE half is fixed: FW-63 (1.17.0) made every base arm dispatch by the chain's **resolved-source KIND** rather than by flat `src`/`srcTermIn` tokens. Note that kind is a property of the CHAIN, not of its last step: a root-only chain (`src:site`) has one and has no steps at all.

The SLOT half closed in 1.17.0, and **not by the mechanism this paragraph used to predict.** A slot's chain was collapsed back to a flat triple before any container arm saw it, so a chain with no flat spelling was skipped rather than run — and the fix was not more kind dispatch in the containers. `{{join}}`'s slot read already dispatched by kind one layer down, and the base reader already accepted a chain-spelled `src`; what had to change was that the seam stopped re-spelling ([#104](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/104), [I16]). `try_`'s four arms were the one genuine dispatch rewrite ([#103](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/103)).

Enforced at: `bws_fold_chain_root()` / `bws_fold_chain_to_steps()` PHPDoc (slot-fold-compile.php). Vocabulary: [`deprecated-tags-options.md` §Folded slot wire](docs/deprecated-tags-options.md). Measured divergences: `tools/test/fold-test-matrix.md` §F9. Related: [I9] (the factory picks the base source by context), FW-39.

### I15 — An ambient read must be SPELLED, never reached by fallback

The ambient entity is what a bare tag resolves, so "ambient" is a legitimate answer — but only where the wire *says* so. An **absent** source spells it, at every ordinal, and `defaultRoot` makes it the displayed default. Only an explicit `same` carries the previous slot's source, and a slot ≥2 may state `src:current` to be explicit (`stripDefaultRoot` leaves it there). What the rule forbids is below: a source the wire NAMES but cannot resolve.

**Rule:** a slot that cannot resolve the source its wire names says NOTHING. It never degrades to the ambient entity. The failure mode this forbids is specific and worth naming: an ambient fallback returns a *plausible value from the wrong entity*, which is strictly worse than empty because nothing looks broken — and in a selecting container an ambient read that succeeds *stops the fallback chain*, so later attempts never run.

Four shapes it decides, each of which used to fall back:

- **A step with no argument** (`src:ref` with no `ref`, a `terms` step with no taxonomy) is unfinished, not "no step". On a slot it skips, naming which step is unfinished so the preview can say what is missing; on a base tag the argument-less step reaches the engine and empties the chain. The one asymmetry: an argless `refs` on a slot is COMPLETE when the carry supplies its field ([I13]'s carry), and skips only when nothing ever did.
- **`src(same)` with nothing ever carried** — every preceding slot skipped, so the accumulator still holds its initialiser, which spells ambient. Reachable in a combining container, where an unconfigured read skips a slot without feeding the carry.
- **A `src` token the factory cannot identify** — unregistered, or a registered source whose `resolve_id()` finds nothing (an inert one, or a scope-bound one off its scope). Both refuse, unconditionally and with no per-source opt-out; the source factory answers a NAMED refusal kind rather than a null the caller would read as "no source stated" ([#75](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/75), [#76](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/76)). **Not every way the factory declines is a refusal** — which ones are, and why the odd one out is not, is `bws_factory_registry_source()`'s.
- **A STEP whose slug is unknown vocabulary**, at any non-leading position. Refuses too, and it is a DIFFERENT read from the one above rather than the same leak twice — disjoint by POSITION, since an unknown slug at position 0 is a ROOT and goes to the shape above, because a root is not a step ([I14]). What made it a leak: the base arms fell to a catch-all singular read with no case for the `''` kind such a chain resolves to, so the unknown step was silently DROPPED and the chain's PREFIX was read, collapsed to its first result ([#109](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/109)).
- **A DECLARING root's argument is absent, or resolves to nothing** (1.20.0, FW-39 — `term,<ID>`). Applied at the ROOT layer rather than a new invariant: a root that declares an argument and was given none REFUSES (or answers by a rule its OWNER states — `SourceInterface::ROOT_ARGLESS_OWNER_RESOLVES`, for a root that ships argless today and gains an argument later) — it never falls through to `resolve_id()`'s ambient read. Equally terminal when the argument names something that no longer exists: `term,34` after term 34 is deleted refuses, it does not become the term the visitor is looking at. The axis lives at the factory/root seam, not at the resolving source: the root policy is enforced before `TaxonomyTerm::resolve_id()` is ever reached, and the `term_*` modifier family — which calls that method forever, and does not pass through the seam — keeps reading the ambient term. **This sentence formerly said `resolve_id()` was UNTOUCHED, and it no longer is** (1.20.0): its ambient arm now gates on the queried object's TYPE, which is a different axis from this one — a wrong-entity bug in the legacy ambient read, surfaced by the fixture testbed, not a root-layer refusal. The doc was edited to match the shipped code by decision on 2026-09-10, the direction that normally needs a note and gets one here: the invariant was always about WHICH SEAM enforces the root policy, and naming a file as untouched over-stated it into a claim about that file's whole future, which the root layer never needed and could not keep.

**A LOOP ITEM WE CANNOT READ IS THIS SAME FAILURE REACHED FROM OUTSIDE THE WIRE, AND SINCE 1.19.0 IT REFUSES TOO.** Not a fifth wire shape — the wire is not involved. GB hands the block whatever the loop is iterating, a co-resident query extension can make that a term, a user or a record nobody here has met, and an item we did not recognize used to read as *not in a loop*, so nothing resolved the item's own entity. What then reached the page was not the surrounding entity either: our post source calls GB's `get_id()` itself, a co-resident hook on `generateblocks_dynamic_tag_id` overrode the id it returned with the loop's TERM id, and we consumed that as a post id — so a `{{title}}` in a term loop **on a page** rendered post 1's title (`Hello world!`, measured 2026-08-26). What lands is a plausible value from an entity the wire never named, which is the failure this invariant is about, with the wire saying nothing wrong at all and nothing looking broken. Recognized items now resolve their own entity and an unrecognized one says nothing. WHICH shape an item IS, is decided by `bws_classify_loop_item()` and by nothing else — the shapes may be listed anywhere, and are; the predicate that assigns one lives only there.

**THE INVARIANT IS LIVE, AND BEING IN A LOOP IS NOT ITSELF A LICENSE TO SKIP A "NO ENTITY" BAIL.** The loop's own entity reaches a read through the source factory, which hands it on as an explicit id; a field read handed no id reads nothing, whatever the loop item is (`bws_read_field()`). A chain that reaches nothing inside a post loop therefore prints its fallback, not the loop post's field ([#175](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/175)). A wrong value does not suppress a configured fallback; it PRE-EMPTS it, which is the same sentence as the bold rule above from the other end.

**Where the two are caught, and why it is not the obvious place.** Both are refused ABOVE the render cores, at the arm, because the arms' singular read steps off the factory's base and would land on the ambient entity. The cores also read nothing on a falsy id, but that stops only a chain that reached nothing, not one whose steps were dropped. `bws_base_read_refused()` owns what that costs and why the guard therefore sits where it does. (Until #175 this paragraph said the cores must keep reading the loop item with no id, for repeater rows; FW-194 gave a loop row its own source, which retired that reason.)

**Corollary — a carried source carries what it IS, not merely its root.** `src(same)` names the same *source*, so its steps travel with it: a leading `terms` step leaves the root unset by design, and a slot spelling `same` that took only the root landed on the ambient entity. Contrast `limit`, which is a *parameter of* a source and is container-sensitive for that reason. **HALF OF IT IS STRUCTURAL since [#104](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/104)** — the carry holds a chain, and a chain holds its own hops, so the `$tax_inherit` scalar that carried the hop is gone. The DISPLACE half is not structural and is still a rule: part of the carried chain can GIVE WAY to a step this slot states of its own, and the ROOT never does, because a slot carries over the SOURCE. It is a rule about what `same` means — a slot sentinel the container resolves before compiling — not about the chain grammar, so a base tag's `terms,a;terms,b` still hops twice.

**WHAT DECIDES HOW MUCH GIVES WAY IS OWNED BY `bws_fold_chain_join()` AND IS STATED NOWHERE ELSE, THIS INVARIANT INCLUDED.** It changed axis three times during #104, each reading correct on every legacy shape and wrong on a different hand-written one, and every site that had named an axis went stale while every site naming only the consequence stayed true — which is where the ownership rule in `docs/doc-rules.md` came from. The three readings and what each cost are in `docs/design-history/multi-step-slot-sources.md` §Corrections.

Enforced at: `bws_fold_slot_chain_options()` PHPDoc (slot-fold.php), `bws_fold_chain_to_steps()` and **`bws_fold_chain_join()`** (slot-fold-compile.php — the corollary's displace half, and the owner of what decides it); for the last two shapes, **`bws_factory_registry_source()`** (traversal-pipeline.php — which of its three declines refuse, and since 1.20.0 the root-argument seam that governs the fifth shape), `BWS_SOURCE_KIND_UNRESOLVED` (the refusal kind itself), and **`bws_base_read_refused()`** (base-shared.php — the arms' one test, which a `try_` attempt reaches through its base resolve seam since FW-136). For the loop-item route, **`bws_classify_loop_item()`** (field-helpers.php — what an item is) and **`bws_read_field()`** (no id, no read). Tests: `tools/test/slot-fold-test.php` §P16, `tools/test/fold-chain-compile-test.php` §C3/§C6, `tools/test/traversal-pipeline-test.php` (the two terminal refusals, the load-fallthrough staying non-terminal, the refusal reaching each consumer, its `#123` section for the loop item, and its D3/D8 section for the root-argument seam), `tools/test/loop-item-classify-test.php` (the five answers and the refusal). Rendered: `tools/test/fold-test-matrix.md` §F11, `tools/test/loop-test-matrix.md` (the loop-item route). Rationale: [#74](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/74), [#112](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/112). Related: [I13] (wire era is per slot), [I14] (root is not a step; the fourth shape above is its unknown-step case), [I16] (the corollary becomes structural once the carry holds a chain).

### I16 — A slot's SOURCE *is* a base tag's source; the fold is storage, not a second model

A slot and a base tag do not have two kinds of source that resemble each other. They have **one** — one wire language, one parser, one resolution path. What differs is STORAGE: a slot folds its source into a single option value nested one level down, a base tag holds it in a bare `src` option. That is [I13]'s axis (`flat`/`folded` name STRUCTURE), not a second model.

**Rule:** a container hands a slot's resolved source on **as chain wire**, in the same option key a base tag uses. It never re-spells the chain into a flat `src`/`ref`/`srcTermIn` triple. A triple cannot express a chain that steps twice, so re-spelling is what made a slot's source a weaker thing than a base tag's — the limiter was never the offer list.

Four consequences, each with a wrong-looking-right alternative:

- **Wire, not a parsed structure, and the reason is not aesthetics.** `src` is already read by several things that are not the chain parser (the factory's root read, the `limit`-era selection, the preview namer). A parsed chain in a side key must be taught to every one of them — a second way to state a source, which is the two-writer divergence the twin migrators exist to prevent. Corollary of [ADR 0004](docs/adr/0004-serialized-tag-string-human-readable.md), not an independent trade-off.
- **Re-leveling only ever goes shallower, which is why it is safe.** Bracket alternation is by depth with two pairs (`()` level 1, `[]` level 2); a slot's chain sits one level in, so emitting it at depth 0 converts `[`→`(` and can never run out of pairs. The emitted string therefore DIFFERS from the stored slot value by design — an idempotence check must be a fixed point on the re-leveled form, never a comparison against stored wire.
- **The seam SUPERSEDES the legacy source axes.** Its output carries explicit empties for `ref`/`srcTermIn`, because the chain reader appends a `terms` step for any surviving `srcTermIn` — so a tag-level leftover would grow a step on every slot's chain. Left to each container this is one caller carrying a rule for another's sake: a combining container builds its slot options from the seam alone, a selecting one merges them over the tag's.
- **A carried source carries its steps for free.** With a chain-shaped carry, [I15]'s corollary stops needing a special case: `src(same)` copies a chain, and a chain holds its own hops.

**The identity is SOURCE-only, and the read is NOT part of it — decided, twice.** Read-as-chain-terminal was superseded 2026-07-31 (the read is a sibling token, `src(chain);use(x)`); folding the read on base tags was locked out 2026-07-28 as all cost and no payoff. A slot's read and a base tag's read are the same two axes (`use`/`key`) stored two ways, exactly as the source is. Do not read this invariant as licence to revisit either.

**SHIPPED 1.17.0** ([#104](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/104)). Two things it moved that a reader will meet before they meet this invariant: a slot's registered step OFFER is now the base tag's (`refs` + `terms`, `rows` on neither, because no arm assembles a repeater row), and the `limit`-era write-back in both container loops became load-bearing — `src` is chain wire on every slot, including one recovered from legacy flat keys, so a container re-deriving the default from it answers *unlimited* where the slot has always bounded at 1.

Enforced at: `bws_fold_slot_chain_options()` PHPDoc (slot-fold.php), which replaced `bws_fold_slot_flat_options()`. Tests: `tools/test/slot-fold-test.php` §P18 (the emit fixed point, the chain-shaped carry, the named leak, the per-step bounds) and §P13.5, whose four inexpressible-chain SKIPS inverted to resolves; `tools/test/control-order-test.php` §7 (the offer). Measured divergences: `tools/test/fold-test-matrix.md` §F9d. Schema: [`tag-reference.md` §Folded slot wire](docs/tag-reference.md#folded-slot-wire-multislot-containers). Rationale + the rejected alternatives: `docs/design-history/multi-step-slot-sources.md`. Related: [I13] (storage is the other axis), [I14] (root is not a step; its slot half resolves here), [I15] (the inherit corollary becomes structural), [ADR 0004].

### I17 — A tag's serialized option order has THREE readers, and they must agree

A tag's option keys are canonically ordered by one ranking (`format` → per-slot `source` → `link` → `fallback`), but three independent code paths each apply it: the **editor normalizer** (`serialization-order-normalizer.js`, sorts on every `setState`), the **fold grammar** (`slot-fold-grammar.js`, ranks folded-slot tokens at emit), and the **converter** (`MigrationRegistry::run_transform()` step 8, canonicalizes migrated wire). A `transform_callback` entry is exempt by construction — it overrides the pipeline and owns its own output order (as+size, related_post, modifier→base).

**Rule:** the three must never diverge. If they did, a migrated tag's key order would disagree with what the editor writes on save, and opening a migrated tag would show a spurious whole-tag diff the first time an author touches it — reading as "the migration changed something else too" even though nothing about the tag's meaning moved.

Enforced at: `bws_serialization_order_sort()` / `bws_serialization_order_sort_map()` PHPDoc (`includes/helpers/serialization-order.php` — the single PHP owner both the fold grammar and the converter's step 8 call through) + its JS port `assets/js/serialization-order-normalizer.js`. Tests: `tools/test/serialization-order-test.php` (pure sort + a JS-port twin block, `node`-required) + `tools/test/datetime-migration-test.php` §D6 (ties the migration harness's literal key-order expectations back to this ranking, so a `KEY_MAP` change fails there by name). Schema: [`tag-reference.md` §Option order](docs/tag-reference.md#option-order).

### I18 — Offering a source is not resolving it

A source's opt-in to the chain-**root** enum (`is_selectable_root()`, #83) governs ONLY the authoring-surface dropdown — which rows an editor control renders. It must never gate resolution. Stored wire naming a source is hand-editable by decision ([ADR 0004](docs/adr/0004-serialized-tag-string-human-readable.md)), and an integrator can stop offering a root after tags already name it (FW-70's migration writes such wire the moment it runs) — gating resolution on the flag would blank every one of those tags. `bws_factory_registry_source()` resolves ANY registered source unconditionally, whether or not it opted into the root enum; the flag is read nowhere in the resolution path.

**Corollary — offering is STATED, never derived, and stays that way permanently.** The registry keeps its dead by policy: `register_source()` is never deleted for lacking resolve logic, so four retired traversal-substitute classes remain registered right now. None of them promote to the root enum, because `bws_registered_root_rows()` is the ONE appender both authoring surfaces — the base tag's root enum and the folded slot's source enum — take their rows from: "offered here, absent there" cannot happen, and a dead-by-policy registration cannot leak into either dropdown just by existing. **`term` and `post` both left this list in 1.20.0 (FW-39, tickets 02/03)** without breaking the rule they illustrate: a bare `term`/`post` root is still unofferable (it is exactly what a bare base tag already does — [I15]'s ambient reading), but each now separately offers a ROOT ARGUMENT (`term,<ID>`, `post,<ID>`), stated on the source contract (`SourceInterface::get_root_argument()`) rather than inferred, per this invariant's own opening sentence.

Enforced at: `bws_registered_root_rows()` PHPDoc (`includes/tags/base-shared.php` — the one-appender rule) + `bws_factory_registry_source()` PHPDoc (`includes/helpers/traversal-pipeline.php` — the unconditional resolve). Pinned BY MUTATION: gating `bws_factory_registry_source()` on `is_selectable_root()` fails `tools/test/traversal-pipeline-test.php`'s registry-delegation section by name. Tests: `tools/test/slot-options-build-test.php` (registration output — which rows each enum contains), `tools/test/traversal-pipeline-test.php` (resolution, unaffected by offering), `tools/test/registered-roots-test-matrix.md` §FR1/§FR2/§FR5. Related: [I14] (a chain's root), [I15] (an unidentifiable `src` refuses, one of `bws_factory_registry_source()`'s three declines).

### I19 — A limit bounds USABLE sources

A `limit` — a step's, or the tag-level key — bounds **usable** sources: candidates that pass the source gate ([resolvable] × [exists] × [visible], §Language). A source failing the gate never spends budget; an EMPTY READ of a usable source spends its slot and outputs nothing. Field population is no part of the test, so selection is FIELD-INDEPENDENT: adjacent tags on the same source path always read the same entity, and `limit(1)` on a refs step means the first stored reference, only. Every step's limit is the same kind of bound, applied per input by the engine after the gate; the tag-level key is the one GLOBAL slice (a preserved holdover — ADR 0005). The gate's deciding rule is owned at its enforcing site, the traversal engine's gate predicate PHPDoc (traversal-pipeline.php); this invariant states its consequence. `usable` and the limit schema it governs are owned at [`tag-reference.md` §List mode](docs/tag-reference.md#list-mode-limit--sep).

The collapsing tags (`content` / `permalink` / `image`) ignore every limit at every position and read the FIRST usable source, outputting its read even when empty ([tag-reference.md §Collapsing tags](docs/tag-reference.md#collapsing-tags-first-usable-source)). The first-POPULATED search this branch briefly carried was reversed for determinism and survives only as a dormant opt-in seam — decision history in ADR 0007's "Why the read-based axis was reversed".

Decision record: [ADR 0007](docs/adr/0007-a-limit-counts-usable-sources.md) — what a limit COUNTS, companion to [ADR 0005](docs/adr/0005-limits-are-stated-where-the-source-is-stated.md), which owns WHERE a limit is stated.

### I21 — A public registration API is DEFINED before the hook its callers run on

**A public developer registration API must be DEFINED before the hook on which callers invoke it.** A `bws_register_*()` function that site code calls (snippets, theme `functions.php`) has to exist by the time those callers run. Site code conventionally registers on `init` at the default priority 10; the plugin's own tag pass runs at `init:20` (later). So the file *defining* the API must load at **plugin top level** (before `init`), NOT inside the deferred init pass that *uses* it — otherwise an `init:10` caller hits a "Call to undefined function" fatal. Only the function DEFINITIONS load early; the GB tag REGISTRATION that consumes them still runs in the init pass. The early-loaded file must therefore have **no load-time side effects** (the WP/GB symbols it references are touched only inside functions that run at/after the init pass, never at `require`).

Generalizes to any future registration API. Enforced at: the top-level `require` in `bws-gb-dynamic-tags-extensions.php` + its PHPDoc. Schema/usage: [tag-reference.md §Call tag] (register-on-init note).

### Retired invariants

**A retired number is never reissued.** Records elsewhere cite invariants by number, and those citations are not repointed (`docs/cross-link-rules.md` — a design-history record naming a dead path is the record working). Reusing a number would silently redirect them at an unrelated rule, so the next invariant is I22.

- **I20 — `term_*` is kind-LOCKED; a base tag is kind-AGNOSTIC.** Live 1.20.0–1.21.0. Retired with the family it compared against (FW-129); it said so itself. The text, and what the retirement did and did not change, are in [`docs/design-history/term-family-kind-lock.md`](docs/design-history/term-family-kind-lock.md). The capability difference it records still governs the migration entries, which outlive the family.

## Pointers

- **PHPDoc invariants in code** (single-class): `bws_site_allowlist_ok` (allowlist), `bws_site_read_option` (single-reader), `bws_resolve_link_url` (site link = permalink-analog), `bws_parse_combined_date_time` (datetime value read by source kind), the email callback + settings accessor (VE1-VE4).
- **Field discovery (1.13.0, I8):** `includes/rest/field-discovery.php` (offered⟺resolvable gate, `scopes_equal` keep-both dedupe, per-subtype registered meta, `<script>`-safe JSON encode) + `assets/js/field-combo-control.js` (editor-time kind projection, `(kind,key,label)` merge, flat filters, ambiguous-key raw display). Schema: `tag-reference.md` §Custom control types. Design/follow-ups: `.scratch/plans/field-selector.md`.
- **Architecture decision records:** [`docs/adr/`](docs/adr/).
