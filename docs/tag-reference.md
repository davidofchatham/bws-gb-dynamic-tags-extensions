# BWS Dynamic Tags — Tag & Option Reference

**Authoritative living reference** for template keys, source keys, option names, and which dynamic tag variants exist. Also owns this plugin's response to GB constraints (default-strip strategy, custom editor controls). Update this file whenever sources, templates, options, or controls are added, removed, renamed, or change default-enabled status. Other docs cross-reference here rather than maintaining parallel tables.

See [`CLAUDE.md` §Documentation ownership](../CLAUDE.md#documentation-ownership) for the full doc ownership policy and update triggers.

**How this doc is organized.** Three parts, each a different reader-mode:

- **[Part I — Concepts](#part-i--concepts)** — read once. The vocabulary and design models that make the catalog legible: output shapes, the source model & `src` values & analog resolution, the site source, modifier prefixes, list mode, the default-strip/serialization strategy, default-enabled logic, the falsy-replacement pads, custom editor controls, the option layout & visibility model.
- **[Part II — Catalog](#part-ii--catalog)** — browse daily. A per-tag section for every base tag (`text`/`content`/`title`/`permalink`/`image`/`datetime_*`/`email`/`phone`) — prose + that tag's own options + its control order — plus the try_ tags. The options common to most tags are defined once in [§Shared option groups](#shared-option-groups); each per-tag section lists only what's tag-specific and links there.
- **[Part III — Trackers](#part-iii--trackers)** — read on change. Potential future templates; how to keep this document current.

---

# Part I — Concepts

*Read once. The model behind the catalog — vocabulary, source resolution, serialization. The Part II tables assume these.*

## Output shape — terminology

Four output shapes, deliberately distinguished (the word "scalar" is retired — it conflated "one result" with "one value"):

| Term | Shape | Plain meaning | Example |
|---|---|---|---|
| **single-result** | one result → one string | one result (the result may itself be a composite string); NOT list mode | `{{email}}` one address; `{{permalink}}` one URL |
| **composite string** | many fields → one string | different pieces combined into one piece | `datetime_range` → `Jan 1 – Jan 5`; phone+ext → `555-1234 ext. 200` |
| **list mode** | one field → many values → one joined string | many of the same thing, glued with `sep` | every email across a term's posts → `a@x, b@x` |
| **query loop** | many entities → repeated markup | a row/card per entity, each with its own fields | staff directory (photo+name+phone block per person) — mostly GB's, **but no longer exclusively** (see below) |

**The fourth shape is no longer GB-only, deliberately.** `{{table}}` produces repeated markup from ONE tag — a row per resolved source — which the row above once called "NOT a dynamic tag". Two reasons for crossing that border, and the second is the durable one:

1. **GB's query loop cannot build the markup.** Its `looper`/`loop-item` `tagName` enums omit every table tag, so a query loop can build `ul`/`ol` but not `table` or `dl` — [`gb-constraints.md` §tagName enums](gb-constraints.md#tagname-enums-editor-restricted-render-permissive) owns that fact and the sweep behind it.
2. **GB's query loop cannot reach this plugin's sources** without query-loop hacking. A source path — a root plus `refs`/`terms`/`rows` steps — is not a `WP_Query`, and nothing in GB consumes one.

A **single-result** output can be a **composite string** (`datetime_range` is both: one result, built from start+end fields). These are independent axes — composite-vs-not describes *how the one string is built*; list-mode-vs-not describes *how many strings are joined*. `try_` is transparent to both (see [CONTEXT.md](../CONTEXT.md) I6); query loop is out of dynamic-tag scope entirely.

### `{{content}}` always prints block-level markup

Whatever source produced the value, `{{content}}` (and `{{try_content}}`) prints block-level markup, so one block container suits every source. A non-empty value that carries no block-level tag (a term description, an excerpt, a plain-text `use:key` field, the stated fallback) is run through `wpautop`, so blank-line-separated text becomes paragraphs and inline tags survive. A value that already carries any block-level tag is left exactly as the source gave it, because `wpautop` over formatted markup can insert line breaks into it (measured). An empty value stays empty. The wrap is `bws_content_wrap_block()`, applied at the exit of `bws_base_content_resolve_value()` and to the fallback `{{try_content}}` states; which tags count as inline is owned by `bws_markup_has_block_level_tag()` in `content-helpers.php`. Rows: [`content-test-matrix.md`](../tools/test/content-test-matrix.md) §CT9.

---

## Sources (v1.6.0+ architecture)

Source resolution is split between **`src` option values** (traversal within a base tag) and **source classes** (PHP entity resolvers behind it).

### `src` option values

Traversal selector on every base tag. Serializes as `src:<value>` in the tag string. **This table lists ROOTS only** — where a chain starts. What can follow a root is a step, listed in [§Source CHAINS](#source-chains-1170); the flat-era `src:ref` is not a root either, it is the `refs` step's legacy spelling (described there). This table is the **authoritative definition of what each root resolves to**; the per-slot UI/serialization mechanics (slot-2+ `same`/`current` distinction, editor-preview segment, labels) live in [§Source control](editor-controls.md#source-control--per-slot-ui-and-serialization).

| Root | Resolves to | Status |
|---|---|---|
| `current` / unset | **The current context** — whatever the tag is rendering for: a query-loop item of any recognized kind (post, term, user, repeater row; an unrecognized item resolves nothing; [core's loops](#cores-terms-query-and-query-loop) count), else the queried term on a term archive, the queried user on an author archive, the page assigned to a post type archive (a WooCommerce shop page), the [query context](#context-coverage--the-query-context-kinds-1190) on a date, search, 404, post-type archive or latest-posts home, else the current post. The precedence is owned by `bws_resolve_base_source()`'s PHPDoc. Usually the stripped default, so it is not written: a base tag and every `{{join}}`/`try_` slot leave `src` unset, and a slot with no `src` reads the current context again rather than the previous slot's source (only `src(same)` carries that). It is written where it is not the default: in a `{{table}}` column, whose default root is `inherit`. | Implemented |
| `site` | Site-wide data (no entity) — an implicit-mode tag resolves the site analog, `key` reads an option. See [§Site Source](#site-source-srcsite). | Implemented (v1.9.0, Stage A) |
| `term,<ID>` | **Specific term root** (1.20.0, FW-39). Roots the chain at ONE specific term, whatever the page is about. `<ID>` is required — a bare `term` resolves nothing (see below). Steps run off it like any other root (`term,34;refs,rel` is legal; `terms` is refused — no term→term edge). | Implemented |
| `post,<ID>` | **Specific post root** (1.20.0, FW-39). Roots the chain at ONE specific post, whatever the page is about. `<ID>` is required — a bare `post` resolves nothing (see below); it would be `current` under another name. Authoring-only: unlike `term`, `post` has no legacy modifier family to stay compatible with (no `post_*` tags exist), so there is no converter/migration half. | Implemented |
| `media,<ID>` | **Media item root**. Roots the chain at ONE attachment. `<ID>` is required and must name an attachment: a bare `media`, a non-attachment id and a missing id all resolve nothing. **No step may follow it**: `media,<ID>;…` resolves nothing on every tag (the compile refuses it, `BWS_FOLD_NO_STEP_ROOTS`). It resolves wherever it is written, on any tag: `{{text src:media,12\|key:photo_credit}}` reads the attachment's meta like any post's. `{{image}}` and `try_image` read the item itself, see [§`image`](#image). | Implemented. **Offered in the editor on `{{image}}` and `try_image` slots only** (see [Root enum membership](#root-enum-membership-1170-83)): not in `{{text}}`, `{{join}}` fields or `{{table}}` columns, though a hand-written one resolves there |
| *(a registered source key)* | Whatever that source's `resolve_id()` returns — post or term per its context type. Resolves whether or not the source is OFFERED (below). | Implemented |

See [§Source control](editor-controls.md#source-control--per-slot-ui-and-serialization) for label/UI details and the per-slot serialization mechanics; the option keys themselves are [§Source group](#source-group).

README §Build source paths to access related data › Starting points carries a simplified copy of this table (offered roots only, editor labels); a row changed here is changed there in the same edit.

#### Root enum membership (1.17.0, [#83](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/83))

What an author can CHOOSE as a root is a shorter list than what RESOLVES as one, and the two are deliberately not the same rule.

- **Offering is stated, never inferred.** A registered source appears in the root enum iff `is_selectable_root()` returns true (default false) — that claim is the only gate, and a source's context type does not decide the question. The precondition for opting in is that the source **resolves its own id from ambient context**. Through 1.19.x a second, settings gate stood beside it (`is_source_enabled()`, which answered the `term_` modifier toggle for every term-context source); 1.20.0 removed it when that toggle became the deprecated `term_` tag family's own switch, which seeds OFF on a new install — a fresh site must still be able to author the `term` root the entity-selection feature above is built on.
- **Opt-in rather than derived, permanently.** The registry accumulates non-offerable entries by policy and never sheds them (a `register_source()` call is never deleted for lacking resolve logic), so the four retired traversal-substitute sources are registered right now and must stay out — none resolves its own id from ambient context in a way an author could usefully name. A registry that keeps its dead is the wrong shape to derive an authoring enum from. **`term` and `post` are the exceptions, and each changed rather than broke this rule** (1.20.0, FW-39, tickets 02/03): a bare `term`/`post` root is still exactly what a bare base tag does and stays unofferable, but each now also offers a ROOT ARGUMENT (`term,<ID>`, `post,<ID>`), and the root row it offers carries that argument's declaration (`arg: { label, control, argless, kind }`, from `SourceInterface::get_root_argument()`). An argless root of either kind REFUSES at the factory seam rather than degrading to the ambient entity — see the root-argument seam's own PHPDoc (`bws_factory_registry_source()`, `includes/helpers/traversal-pipeline.php`) for the full rule, which this doc does not restate per the axis-ownership convention.
- **Offering can be narrowed per tag family.** A source may also declare which tag families offer it (`SourceInterface::get_offering_families()`; the default, an empty list, is every family, so each root above is unchanged). `media` declares `image`, so its row appears in `{{image}}`'s root enum and in a `try_image` slot's, and nowhere else. The asking family reaches `bws_registered_root_rows()` from the three builders. No step is offered after a media root either: the engine refuses one, and the editor reads the same list (`noStepRoots` on the fold config).
- **Offering is not resolving.** The flag governs the dropdown alone; the factory's registry delegation is untouched, so wire naming any registered source resolves either way. Load-bearing rather than incidental: wire is hand-editable by decision (ADR 0004), and an integrator flipping the flag off must not blank stored content. Pinned by mutation in `tools/test/traversal-pipeline-test.php`.
- **One appender, two surfaces.** `bws_registered_root_rows()` feeds both the base tag's root enum and the folded slot's source enum, so a root cannot be offered on `{{text}}` and be silently absent from a `{{join}}` field or a `try_` attempt. Rows APPEND after the built-ins, keeping `current` as the row an absent `src` stands for. Slots are ungated.
- **Never on the shared base builder.** `bws_base_source_option()` does not grow these rows — the derived families (`try_*`, `{{call}}`) build their own surfaces from its rows, so a leak there would offer a root inside its own Source dropdown and widen `{{call}}`'s deliberate allowlist.
- **Registered roots offered through the `bws_dynamic_tags_chain_roots` filter route declare no parse-time kind.** `BWS_FOLD_PARSE_TIME_ROOT_KINDS` is scoped to sources this repo ships (`site`, `term`, `post`); a chain rooted at an integrator's registered source resolves to the kind the factory determines at render, and the editor's step-offer filter stays permissive there.
- **A root key must be writable as a `src` token.** The filter route refuses a key that is a chain step slug (`refs`/`terms`/`rows`, read from `BWS_FOLD_STEP_TYPES` rather than re-typed), the slot carry-over sentinel `same`, or one carrying a grammar character — each would parse back as something other than a root, offering a row that cannot resolve. The class route cannot hit this; its keys are class-authored.

Two registration routes, one registry — a source class overriding the flag, or a declarative spec through the `bws_dynamic_tags_chain_roots` filter (adapted into a `Sources\CallbackRoot` and registered normally, at registry init rather than at enum-build time). See [`docs/plugin-integration.md` §1](plugin-integration.md#1-offering-your-source-as-a-chain-root).

#### Source CHAINS (1.17.0)

A source is a **chain**: a ROOT plus zero or more ordered steps. The table above is the root vocabulary; a step continues from wherever the previous one landed.

| Step slug | Follows | Resolves to | Status |
|---|---|---|---|
| `refs,<field>` | a relationship / post-object field | `post` | Implemented |
| `terms,<taxonomy>` | the entity's terms in that taxonomy | `term` | Implemented |
| `rows,<field>` | a repeater field's rows | `meta_row` | Implemented |
| `parent` | the WP parent post / parent term | same kind, one | Implemented |
| `ancestor` | the WP top-level ancestor | same kind, one | To be considered (FW-169) |
| `children` | the WP child posts / child terms | same kind, list | To be considered (FW-169) |
| `siblings` | the WP posts / terms sharing a parent | same kind, list | To be considered (FW-169) |

A step that resolves to a list is spelled plural, one that resolves to a single entity singular. None of the four hierarchical names can be a root key (`SourceRegistry::is_expressible_root_key()`): `parent` because it is a step, the other three because they are reserved before any of them is built.

`parent` takes no argument and does not fan, so it has no limit. A post's parent is its `post_parent` in any post type (an attachment's is the post it is attached to); a term's parent stays in the term's own taxonomy. A top-level post or term has no parent, so the chain resolves nothing and the tag renders empty (its fallback fires); it never falls back to the item itself. A parent the visitor may not see is cut by the source gate like any other hop. Off a site, user or repeater row it resolves nothing (`BWS_TRAVERSAL_STEP_INPUT_KINDS`). Off the current context the chain cannot say at parse time whether it lands on a post or a term (a singular page gives the parent post, a term archive the parent term), so it gets its own kind answer, distinct from a root-only chain's; which answer is `bws_fold_chain_resolution()`'s, see [CONTEXT.md §Kind determination](../CONTEXT.md).

README §Build source paths to access related data › Steps carries a simplified copy of this table (implemented steps only, editor labels, what each step can follow); a row changed here, or a change to `BWS_TRAVERSAL_STEP_INPUT_KINDS`, is changed there in the same edit.

Chain wire lives in the same `src` option, `;`-separated, each step `slug[,arg][,limit(N)]` — `src:refs,office;terms,category`. The flat spelling (`src:ref` + `ref:` + `srcTermIn:`) is READ FOREVER and maps to the same chain, so nothing stored has to change; a tag is chain-spelled only once an author converts it or the Tag Converter rewrites it.

- **A `refs` step may state the kind it lands on, in a qualifier in the brackets on its name:** `refs(terms),person` lands on terms, `refs(users),reviewer` on users, and `refs(posts),x` is the default spelled out (read, never written). Inside a slot the brackets alternate by depth like every other bracketed value, so `src(refs[terms],person)`. The parsed step carries it in its own `qualifier` key beside `limit`, present only when set. Any other word, or a qualifier on a slug other than `refs`, is unknown vocabulary and takes the unknown-step path below. A step's produced kind is a function of its slug and its qualifier alone (`bws_fold_step_produces()`, over `BWS_FOLD_STEP_KINDS` and `BWS_FOLD_STEP_QUALIFIERS`), so it stays knowable from the tag string. Which input kinds a step accepts does not change, and a `terms` step after `refs(terms)` is still refused.
- **The engine reads the kind the step states, and the field's definition only confirms it** (`bws_run_step`, `refs` arm, with `bws_pipeline_refs_target_kind()` answering the definition's kind or null). A definition that agrees reads. No definition (plain meta, no custom-fields plugin, a row whose definition cannot be found, a field of a type that names no kind, such as Select, Text, or Number, so `refs(terms)`, `refs(users)`, `refs(posts)`, and a bare `refs` each read there) trusts the statement and reads. A definition that disagrees reads nothing. So a Taxonomy field with no qualifier, `refs(terms)` over a Relationship field, and `refs(posts)` over a Taxonomy field each render empty, and `refs(terms)` over plain meta holding term ids reads them. There is no render-time fallback to the field's kind: the render takes the kind from the same string the editor does. The term coercer (`bws_pipeline_ref_to_term_sources()`) takes term ids and `WP_Term` objects in either shape the reader hands back, the stored ids or the formatted value, keeps stored order, and leaves the step's limit to the fold. A chain that lands on terms is read by the families that already serve a term kind, so `{{title}}`, `{{text}}` with a key, `{{join}}`, and `{{table}}` need no read of their own. The user coercer (`bws_pipeline_ref_to_user_sources()`) works the same way for `refs(users)`: it takes user ids, `WP_User` objects, and ACF's user array (keyed `ID`), keeps stored order, and leaves the limit to the fold, and a User field with no qualifier, `refs(users)` over a Relationship or Taxonomy field, and `refs(terms)` or `refs(posts)` over a User field each render empty, while `refs(users)` over plain meta holding user ids reads them. A chain that lands on users is served by the four base families that have a user read: `{{title}}` (display name), `{{content}}` (biographical info), `{{text}}` (display name with `use:title`, or a user meta key), and `{{image}}` (the user's own image field), each through its resolve seam, so `{{join}}` and `try_` slots follow. The families with no user read (`{{permalink}}`, `{{datetime_single}}`, `{{datetime_range}}`) list no `user` in their `$serves`, so `bws_base_read_refused()` refuses the kind and they render empty. `{{email}}` and `{{phone}}` are the exceptions: they read through the shared field read, which has no user refusal, so over a users chain they read a user meta key, and `key:user_email` prints the address. "User" means the reached record, never the author of a post and never the logged-in viewer.
- **The root is not a step.** A chain's first segment is either an entity root the source FACTORY consumes (`site`, `current`, a registry source) or already a step off the ambient entity.
- **A step `limit` is PER-INPUT** — at most N results from EACH incoming result, so limiting a `terms` step to one yields one term per referenced post rather than one term overall. Product semantics across a chain. Unlimited by default, for every step type. Distinct from the tag-level `limit`, which bounds the resolved-source list ONCE, before the read — see [§List mode](#list-mode-limit--sep). Its control is labelled for what the step produces (**Limit Posts Read**, **Limit Terms Read**, **Limit Repeater Rows Read**), and it is a position in this value rather than an option key — [§Chain step controls](editor-controls.md#chain-step-controls).
- **What a chain RESOLVES TO is the render path's dispatch axis** (`bws_fold_src_resolution()`: the resolved-source kind, plus whether it fans; the kinds are `bws_fold_chain_resolution()`'s). Pure and static, from the wire alone — the editor's pickers and the list-mode reveal both scope themselves before anything resolves. Every base arm asks that one question instead of comparing `src` to `'ref'`/`'site'` or reading `srcTermIn`, which is what makes the two spellings take the same arm.
- **A source that is present but unusable makes the tag render NOTHING, and a stated fallback fires.** An unregistered root token, a registered source that resolves nothing in this context, and an unknown step slug all take this path; a base tag renders empty, a `try_` attempt is skipped, a `{{join}}` field is dropped. An **absent** source is not this case and still means the ambient entity. The rule and what decides it are [I15]'s (`CONTEXT.md`); the author-facing consequence for an integrator is in [`plugin-integration.md`](plugin-integration.md#what-a-non-resolving-source-renders).
- **`rows` is offered on a base tag since 1.21.0, and it RENDERS.** `{{text}}`, `{{content}}`, `{{image}}`, `{{email}}`, `{{phone}}` and both `{{datetime_*}}` families read a `meta_row` chain — one named sub-field per row — and every container that absorbs the text read (`{{join}}` slots, `try_` attempts) came with it. `{{title}}` and `{{permalink}}` REFUSE a `rows` chain and render nothing — their stated fallback where the family has one, the editor preview label where it has that. **Until 1.21.0 they did not render empty, they printed the SURROUNDING PAGE**: the page's own title, address, image field or date, because a `rows` chain resolves no post and the post tail read the ambient entity. Neither will ever gain a row arm — their spellings are all analogs, and a row is not an entity. **The row read takes each family's OWN cardinality**, not a rule of its own: `{{text}}`/`{{email}}`/`{{phone}}`/`{{datetime_*}}` fan across the rows with the tag's `limit` and `sep` applying, while `{{content}}` and `{{image}}` collapse to the first row, because both are `takes_first_usable` (ADR 0007) and register neither key. An ANALOG refuses on a row (`use:title`, `{{content}}`'s `use:content`/`use:excerpt` and `{{image}}`'s `use:featured` all render nothing): a row is not an entity, and the hop those spellings imply is already sayable — `src:rows,team_members;refs,lead_ref|use:title`. **The image read is the one that needed the raw read seam**, because an image sub-field's stored shape follows its own field's return format — an array under ACF's default — and the string seam every other row arm reads through drops arrays; `bws_read_resolved_source_value()` is the half that does not. **A row date's auto format is its field's return format.** A date sub-field on a `rows` chain parses with the sub-field's own custom-fields return format and, when the tag sets no format, displays in it, exactly as the same field does on a page. It holds for a row of a post, term, site, or user, for a row of a repeater nested inside another repeater, and for a Flexible Content row, which takes the format its own layout gives the sub-field. What `{{table}}` owns is ASSEMBLY — a row across many columns — not the read. **The step joined every chain-step offer in 1.21.0** — base tags, `{{join}}` fields and `try_` attempts alike, the three lists being asserted equal — once every keyed arm read a row; it was held back only while nothing consumed one, because a step no arm reads authors a chain that renders empty.
- **A bare tag standing in a GB Pro repeater query loop's row reads that row the way a `rows` chain does**, through the same row read, with the same per-family cardinality and refusals. The row gets its sub-field definitions through the loop's own settings while GB Pro renders it, so a date sub-field parses and prints in its field's return format, as it does off a `rows` chain, in a loop over a Flexible Content field too; a dot-path repeater name (`duty_roster.1.shifts`, a repeater inside a Group field such as `duty_cover.cover_shifts`) gets them by walking the path through the field definitions, where an index of 1 or more picks a row; a row whose loop cannot be identified (GB Pro's editor preview, another plugin's looper) or whose path the walk cannot prove names the repeater (an index of 0, an unindexed repeater, a Flexible Content field in the path) still prints its values, with the date's format unknown. What decides which tags read the row is `bws_base_reads_rows()`'s PHPDoc; when a loop's definitions reach the row is `bws_loop_row_fields()`'s.
- **The derived families keep the flat select.** `try_*` builds its own surfaces from the root enum's rows (`{{table}}`'s tag-level source is the chain control, like a base tag's); a slot authors its chain inside its folded value instead (see [§Folded slot wire](#folded-slot-wire-multislot-containers)).

### Source-analog resolution

**Serving a new wire kind.** List the kind in the family's `$serves` argument to `bws_base_read_source()` (eight call sites, recorded in `tools/test/served-kinds-census-test.php`, which fails until a new list is recorded), then add an arm for it in the family's resolve or read seam (`bws_base_<family>_resolve_value`, or `bws_base_content_read_value`). Which testbed rows to run is [`update-triggers.md`](update-triggers.md#base-tag-refusal-test-change)'s.

**Design principle.** Each base tag at its **implicit mode** (no explicit `use`/`key` — the stripped per-template default, recovered on read through `bws_use_effective()`) resolves to the **best intrinsic analog datum for the active source — where one exists**. A tag should "just work" per context; named `use:`/`key` are **explicit-mode** overrides and escape hatches, not the primary path.

*Mode terminology:* a `use`/`key` selection is **explicit** (written in the string), **implicit** (absent but recoverable — the stripped default, or a mode implied by a present `key`/`ref`; a selection IS in effect even though the selector's default isn't serialized), or **unset** (no choice and nothing to recover, e.g. no `src` → current entity). "Implicit" ≠ "unset": the panel always shows a default selection. Implicit mode resolves the analog only at **base / slot 1** — inside a try_ slot, the same wire-absence means *carry-over* (the implicit-in-slot collision), not analog.

| Base tag | post | term | user (author archive) | query context (archive / search / 404 / home) | site |
|---|---|---|---|---|---|
| `title` | post title | term name | author display name | the context's canonical heading (see below) | site name |
| `content` | post content | term description | author biographical info (`description`) | post type description (PTA); 404 text borrow; else empty | *(none — site has no long-form body datum; the tagline is short, and has no `content`-tag path — see note)* |
| `permalink` | post URL | term URL | *(not yet author-aware — deferred)* | *(none — empty)* | site home URL |
| `image` | featured image | *(none — terms have no native image; key required)* | *(none intrinsic — a `key` reads the author's own field; the avatar is deferred, FW-47)* | *(none — empty)* | site logo *(via explicit `use:featured` — see note)* |
| `text` | *(keyed — no intrinsic analog; key required in all contexts)* | | | | |
| `datetime` / `datetime_single` / `datetime_range` | *(field-keyed — no intrinsic analog; key/field required in all contexts, except a verb read: `use:published` / `use:modified` is a post's own date and `use:now` the current time)* | | | | |

The **user** column resolves on an author archive only (ambient `WP_User`, #19 author kind). What each tag returns there is [§Coverage by ambient context](#coverage-by-ambient-context)'s; the `permalink` and featured-image author analogs are deferred. An explicit source (`src:site`/`src:ref`/`srcTermIn`) or a query-loop item overrides the author ambient, exactly as with the term column. `linkTo:permalink` on the author `title` links the author's archive URL.

#### Context coverage — the query-context kinds (1.19.0)

The **query context** column resolves on the five entity-less main-query contexts (#19 / FW-9, 1.19.0): a date archive, a post-type archive, search results, a 404, and the latest-posts home (no assigned front page — an assigned front or posts page is a page entity and takes the post column, and so does a page assigned to a post type archive, such as a WooCommerce shop page, #219). The resolved source carries the context itself, not an entity; there is no field to read, so key-mode reads and `linkTo` resolve empty/unwrapped there.

**`{{title}}` follows WP core** — each value is the branch core's own `wp_get_document_title()` takes for that context, unprefixed, produced by the same core primitive (so its core filter applies):

| Context | `{{title}}` | Core primitive |
|---|---|---|
| Post type archive | the type's archive label (`Staff`) | `post_type_archive_title()` |
| Date archive | the span — day (`get_the_date()`), month (`July 2026`), or year (`2026`) | `get_the_date()` + core's archive formats |
| Search results | core's formatted heading (`Search Results for “…”`) | core msgid + `get_search_query()` |
| 404 | the site's own `generate_404_title` callback where GeneratePress is active, then GP's default; core's `Page not found` msgid without GP | `apply_filters( 'generate_404_title', … )` |
| Latest-posts home | the site name | `get_bloginfo( 'name' )` |

Where core and GB Pro's `{{archive_title}}` disagree (search: Pro returns the bare query; latest-home: Pro returns the literal `Blog`), **we follow core** — `wp_get_document_title()` backs both values. Date and 404 are not divergences; Pro has no branch for either.

**Stored values are sanitized.** A custom field, term field, user field, repeater sub-field, or site option printed by `{{text}}` or `{{content}}` is filtered to the HTML GenerateBlocks allows in post content, so disallowed markup is removed. Script and style blocks go with their contents, forms and SVG are removed, and video and audio keep their `<source>` and `<track>` children. CSS stored in a field is dropped, not moved to the footer as a post body's CSS is. Image alt and title are escaped; an image caption keeps its allowed markup. A value placed inside an HTML attribute by hand is not escaped for that position. `{{content}}` prints no body for a password-protected post the visitor has not unlocked: when that post is the page being viewed it prints the password form, and anywhere else it prints nothing (the fallback shows instead). A post password protects only the post body through these tags; keyed field reads from such a post are not gated.

**`{{content}}`** resolves the post type description on a PTA (core's `get_the_post_type_description` filter applies, `wpautop` included) and the `generate_404_text` borrow on a GP 404. **`{{text use:title}}`** reads the same heading as `{{title}}` (the absorb seam, so `{{join}}` slots inherit it). What every tag returns on each of these contexts is [§Coverage by ambient context](#coverage-by-ambient-context)'s. The search/404/latest-home override options are deferred (`docs/future-work.md`), and on a core-only site the **raw search query** is currently unreachable — the deferred search-format option is its designated home.

Where a source has **no** intrinsic analog for a tag (term image, site content-body), the implicit-mode tag resolves empty and a `key`/field is required — the gap is honest, not papered over. (Site has no long-form content datum: its "Tagline" is a short string — WordPress itself frames it "In a few words…" — so it is *not* forced into the `content` slot. It also gets no dedicated `text` value, because it fails *both* sides of the gate — no unique affordance over GB's native `{{site_tagline}}`, and no strong cross-source analog (see the [qualifying test](#qualifying-test-for-new-use-values) below).) A *corollary*: a named `use:` value that would duplicate a datum already reachable elsewhere must not exist (e.g. no `use:home_url` when `permalink src:site` already = home URL). This keeps one canonical path per datum.

**Strip-default caveat.** The analog is reached by the tag's *stripped-default* `use` value, which is its **first enum value** — and that first value is **key-mode** for `text` and `image` (so their analog is NOT the empty-wire default). An empty `use` therefore resolves to key-mode for text/image (read a `key`), to `content` for `content` (which, under `src:site`, has no analog → empty). The site **logo** is the explicit `use:featured` value, *not* the implicit-mode `{{image src:site}}` (which is key-mode → empty without a key). Key-mode was first kept as the default for a reason that no longer holds: a `key` left behind when `use` moved to an analog could not be told from intended key-mode. The editor now deletes that `key` when `use` leaves key-mode ([`editor-controls.md` §The `use` read wrapper](editor-controls.md#the-use-read-wrapper)). `text` stays key-mode because it is primarily a meta-field read; flipping `image` to lead with `featured` is tracked as FW-143 ([`future-work.md`](future-work.md)).

This principle governs `src:site` below and should guide every future source or step (the hierarchical steps, external sources) and any new base tag.

#### Coverage by ambient context

What each tag reads where it has no `src`, no query-loop item and no `id`, measured on the testbed 2026-10-09 (`wp bws render-tag --url=…`; the published/modified and current date/time rows 2026-12-03). A cell names the datum the tag returns there; a dash means the tag renders empty (never `$post`'s value, and a stated `fallback` still fires). This is the consequence of the dispatch above, which stays the owner of how a context is told apart ([`CONTEXT.md` I9](../CONTEXT.md)). An explicit source or a query-loop item overrides every column.

README §Use the same tags almost anywhere carries a simplified table built from this one (columns by source kind, the five query-context columns merged, no notes), plus a Site column from [§Site Source](#site-source-srcsite) and a Repeater row column from the `rows` note in [§Source CHAINS](#source-chains-1170); a cell changed in any of the three is changed there in the same edit.

| Tag and field read | Singular | Term archive | Author archive | Date archive | Post type archive | Search | 404 | Latest-posts home |
|---|---|---|---|---|---|---|---|---|
| `title`, or `text use:title` | post title | term name | display name | date span (`July 2026`) | archive label (`Staff`) | `Search Results for “…”` | GP 404 title, else GP default (core `Page not found` without GP) | site name |
| `content` | post content | term description | user bio | — | type description | — | GP 404 text (— without GP) | — |
| `text`, `content`, `image`, `email`, and `phone` with `key:[field key]` | post meta | term meta | user meta | — | — | — | — | — |
| `image use:featured` | featured image | — | — | — | — | — | — | — |
| `datetime`, `datetime_single`, `datetime_range` | post meta | term meta | — | — | — | — | — | — |
| `datetime use:published` or `use:modified` | post date | — | — | — | — | — | — | — |
| `datetime use:now` | current date/time | current date/time | current date/time | current date/time | current date/time | current date/time | current date/time | current date/time |
| `permalink` | post URL | term URL | — | — | — | — | — | — |

- **Every `try_` variant matches its base tag** in every cell; a `{{join}}` slot follows the `text` rows (`use:title` gives the heading, a `key` gives the meta field), and so does a `{{table}}` column, which renders its row with the cell empty where the read is empty. The `{{table}}` cells are measured on search, 404, author and term archives ([TK6–TK9](../tools/test/table-test-matrix.md)); the date archive, post type archive and latest-posts home cells follow from the same read and were not run.
- **The `use:published`, `use:modified`, and `use:now` verbs read the same outside these columns**: with `src:site`, on a repeater row (a repeater query loop item or a `rows` step) and in a term or user query loop, a post date renders empty and the current date/time still prints. The loop cases were measured by rendering the loop blocks, since `render-tag` cannot fake them.
- **"Singular"** includes an assigned front page or posts page, which is a page entity and takes the post column. **"Latest-posts home"** is the front page with no page assigned.
- **A "meta field" read** is whatever the context's own field store holds: post meta, term meta (ACF `term_<id>`), or user meta. The five query-context kinds, which carry no entity (date, post type archive, search, 404, latest-posts home) have no store, so a keyed read is empty there.
- **The term and author image reads answer for every ACF image return format** (Image Array, Image URL, Image ID), and the author read also for a plain user meta holding an attachment ID. The avatar analog for `use:featured` on an author is the separate, still-open design call on [FW-47](future-work.md).
- **Search is measured for the heading and the empty analogs** (`title`, `content`, `permalink`, and a stated `fallback` on `content` and both datetime tags). Its keyed-field cells follow from the context carrying no entity and were not read individually. `render-tag` reaches search only since the query string began populating `$_GET` (`tools/cli/class-render-tag-command.php`).
- **`content` with `use:key`** follows the `text` meta-field row; it was not measured separately.

#### Qualifying test for new `use:` values

Before adding a named `use:` value (or a per-source analog) for a new field target, it must clear this gate. A value that fails it is *noise* — it grows the enum, the label surface, and the per-source dispatch table without earning its place. Until **cross-token filtering** lands (the JS seam that shows only source-valid `use` entries — V10b/[#27](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/27)), every value hangs on the base tag in *every* source, so the cost is real.

**A new `use:` value qualifies if it satisfies *either* of two independent tests — reject only when it fails BOTH:**

1. **Uniqueness** — it offers an affordance no existing path gives: a datum unreachable elsewhere (e.g. an excerpt of a *related* post via `src:ref` — no native GB path), or a transform/traversal that adds value (the datetime format chain).
2. **Strong cross-source analog** — it fills the *same conceptual slot* as the tag's analogs in other sources, so the implicit-mode tag "just works" per context (`{{title}}` → post title / term name / site name; `{{content}}` → post content / term description). An analog can qualify **even if the datum is also reachable via `key` or a GB-native tag** — the value is the *consistent mental model*, not a path the user lacked. This is the design principle at the top of this section, restated as a gate.

| New value | Unique? | Strong analog? | Verdict |
|---|---|---|---|
| `content` `use:excerpt` (`src:ref`) | **Yes** — related-post excerpt has no native GB path | — | **keep** |
| `datetime_*` site field | **Yes** — format chain (custom → ACF return-format → site default) | — | **keep** |
| `title` site → site name | No — GB `{{site_title}}` exists | **Yes** — the title/name slot across post/term/site | **keep** |
| `text` `use:tagline` (site) | **No** — GB `{{site_tagline}}` covers it, nothing to format | **No** — site has no title/content-shaped slot the tagline fills; it's a one-off datum, not a cross-source parallel | **rejected** (fails both tests) |
| `src:site` / `srcTermIn` on `{{call}}` | **No** — neither yields a post id, and a `$post_id`-contract function cannot consume a wp_options namespace or a term set | **No** — `{{call}}` exists to bind a POST for a post-shaped function; a non-post source fills no post-binding slot | **rejected** — `{{call}}` offers `src:current` + `src:ref` ONLY (both post-yielding). Same I4 gate applied at the **source** level rather than the `use:`-value level. Post-context-only is a stated design non-goal, not a gap to close. See [§Call tag](#call-tag). |

The tagline is the cautionary case because it fails **both** tests: the datum is reachable (GB native, or `key:blogdescription`), there is no traversal/format value-add, *and* it is not a strong analog — site has no conceptual slot it parallels (unlike `title`'s name-slot or `content`'s body-slot). A datum that is "just there" for one source, with no cross-source shape, is not an analog.

The one place tagline *might* earn its keep is as **feedstock for a multi-slot tag** (`try_text` and future multi-slot tags inherit the base `text` enum). That is a weak reason — it overloads the base tag as a feeder rather than the multi-slot tag drawing from a per-source capability set. The right fix is to **decouple the multi-slot feed from the base tag's own enum** ([#26](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/26) + the cross-token work) so we stop hanging values on `text` just to pipe them into `try_text`. Until that exists, a value that *only* clears the gate as multi-slot feedstock is **deferred, not added** — re-evaluate it when the decouple ships.

### Site Source (`src:site`)

**v1.9.0, Stage A.** `src:site` resolves site-wide data behind the existing base tags — one source and one mental model instead of GB Pro's separate `{{site_title}}`/`{{site_tagline}}`/`{{site_logo_url}}`/`{{site_url}}`/`{{option}}` tags. Site has no entity ID, so each base callback **early-gates** on `src:site` (short-circuiting before `bws_resolve_post_by_source`) into `bws_site_resolve_value()` (non-datetime tags) or the datetime `_core('option', …)` path. No `Site` source class and no registry registration exist in Stage A — `site` is a dropdown value + early-gate resolver only.

**`src:site` is uniform with every other source: `use` is the analog-vs-option lever (Model B), not key-presence.** `use:key` reads a wp_options value; named `use` values resolve their datum; the empty wire is the tag's **stripped first-enum value** (key-mode for text/image, `content` for content — see the [strip-default caveat](#source-analog-resolution)). `src:site` selects the wp_options namespace the way `src:current` selects post meta; there is no `use:option` value (option is reached by `use:key`). The existing per-tag `use` values dispatch under site (image `use:featured` → logo, text `use:title` → name). **New** `use` values must clear the [qualifying test](#qualifying-test-for-new-use-values) — be either uniquely useful or a strong cross-source analog. Barred when they are neither: e.g. no `use:logo` (logo already = image `use:featured`) or `use:home_url` (already = permalink) — duplicate data, not analogs; and no `use:tagline` (GB's `{{site_tagline}}` covers it, nothing to format, AND it fills no cross-source slot). `content` has **no** site analog — its default resolves empty (tagline is short, not body text, and has no `content`-tag path).

| Base tag | empty-wire default under `src:site` | explicit `use` values |
|---|---|---|
| `text` | `key` (stripped default) → read wp_options key `X` (`{{text src:site\|key:X}}`); empty key → '' | `use:title` → site name; `use:key` (explicit) → same option read |
| `title` | site name (`get_bloginfo('name')`) | *(no `use`/`key` enum — always name)* |
| `permalink` | site home URL (`home_url()`) | *(no `use`/`key` — ALWAYS `home_url()`; permalink names the site's own URL, never an option read. For a URL stored in an option use `{{text src:site\|key:X}}`.)* |
| `image` | `key` (stripped default) → wp_options key `X` holding an attachment ID, image URL, or ACF image array, read as a post image field is (`as` and size); **implicit mode / no key → '' (NOT the logo)** | `use:featured` (explicit) → site logo (`get_theme_mod('custom_logo')`, full `as:`/`size:`); `use:key` → same option read |
| `content` | `content` (stripped default) → **'' (no site content analog)** — site has no long-form body; the tagline is short and has no `content`-tag path (use GB `{{site_tagline}}`) | `use:key` → wp_options value `X` through the content pipeline (`bws_render_block_content`, keyed `'option:X'`; block/HTML markup executes); `use:excerpt` → empty (no site excerpt) |
| `datetime` / `datetime_single` / `datetime_range` | *(n/a — always field-keyed)* | `key`/`end` read ACF options-page date fields, recovering the ACF return format |

**GB text options.** `case`, `trunc`, and the rest apply to site reads. The exception is keyed `content`, which takes only the subset post content takes (`bws_safe_content_output()`).

> **Site tagline (= blogdescription).** WordPress's "Tagline" (Settings → General) is the same value as the API's `get_bloginfo('description')` / the `blogdescription` option. It is a **short** string (WP's own help: "In a few words, explain what this site is about"), so it is *not* a content analog — `{{content src:site}}` (no key) resolves empty. It also has **no dedicated `use:` value** — it fails both sides of the [qualifying test](#qualifying-test-for-new-use-values) — GB's native `{{site_tagline}}` already exposes it (nothing unique to format or traverse), and it is not a strong cross-source analog (site has no slot it parallels). Reach it via `{{site_tagline}}` or, if you need the wp_options path, `{{text src:site\|key:blogdescription}}`.
>
> **`site_url()` is not exposed.** Bare permalink resolves `home_url()` (the front-facing site address); `site_url()` (the WP-install address, differs only when WP lives in a subdirectory) has no tag path — add one if a real need appears.

**`key` control** (wp_options / ACF-options key; dot-path supported for wp_options arrays via `Meta_Handler::get_option` — e.g. `key:my_settings.colors.primary`): shown when the tag is in key-mode (`use:key` on text/image/content); on datetime it is the always-visible direct field key (meta or option). **`permalink` is the exception — it has no `use` enum and no `key` control under `src:site`** (it names the site's own URL, not a field): implicit mode = `home_url()`, no option read.

**Suppressed for site:** `srcTermIn` (no entity to step to terms from); `ref` — but only in the FLAT spelling, where a tag holds one `src` and `site` and `ref` are alternative values of it. A site-rooted relationship is a CHAIN (`src:site;refs,x`), which the engine has read since 1.17.0 and the source-chain control authors: an options page holds relationship fields like any other field store.

**Link wrapping** (text/title/datetime_* only): `linkTo:permalink` → `home_url()` under `src:site` (the site permalink-analog — no separate `linkTo:site`); `linkTo:key` → option-stored URL (allowlist-gated).

**Allowlist (option reads).** Every option read — site option key-mode, site `linkTo:key`, and the datetime site read — passes through the `generateblocks_dynamic_tags_allowed_options` filter, **seeded to GB Pro parity**: the six WP defaults (`siteurl`, `blogname`, `blogdescription`, `home`, `time_format`, `user_count`) plus every registered ACF options-page field (registration is the opt-in — ACF option fields read with no manual filter). A `rows` or `refs` step from `src:site` passes the same two gates on the option it names. The gate is ours, not the handler's. See [`docs/adr/0001-site-option-read-allowlist.md`](adr/0001-site-option-read-allowlist.md) and [`docs/plugin-integration.md`](plugin-integration.md) for the filter usage.

**Per-user REST gate (option reads), 1.19.2.** A second, independent gate sits beside the allowlist above and applies at the same three reads. Under a **REST request**, for a user who can `edit_posts` but may not author dynamic data, an option read resolves to the tag's configured fallback instead of the value — unless the key is one GB Pro would still disclose to that user, which in practice means the six WP defaults stay readable and registered ACF options-page fields do not. Front-end rendering is untouched, anonymous REST is untouched, and which keys are readable at all does not change. The two axes are independent: the allowlist asks *which keys*, this asks *which user*, and being stricter than GB Pro on the first buys nothing against the second. Mirrors GB Pro 2.7's own conditional, including its scope. See [`docs/adr/0008-site-option-per-user-rest-gate.md`](adr/0008-site-option-per-user-rest-gate.md).

**Coexistence with GB Pro.** GB Pro's site tags still work; `src:site` is additive. Common site data is best fetched via the named `use:` values (`use:title`, etc.) — no key, no allowlist. A migrator's `{{text src:site|key:blogname}}` also resolves (`blogname` is in the parity seed).

### Modifier prefixes

**No modifier prefix is registered any more.** A modifier family wrapped base tag templates in a context-shifting prefix, duplicated the base tags, and had to be taught every capability separately, which the [chain root](#root-enum-membership-1170-83) makes unnecessary. The `term_` family, the last one, was removed in v1.21.0, and `TagTemplateRegistry::register_modifier()`, the registration route, was deleted in v1.22.0. [`deprecated-tags-options.md` §The `term_` modifier family](deprecated-tags-options.md#the-term_-modifier-family-removed-in-v1210) owns what the family was; an external source is offered as a chain root instead ([`plugin-integration.md` §1](plugin-integration.md#1-offering-your-source-as-a-chain-root)).

| Prefix | GB type | Modifier label | Starting context | Registered by |
|---|---|---|---|---|
| (no prefix — base) | `'cross-source'` | — | Current entity (post in post loop, term on term archive) | Built-in |
| `try_` | `'multi-attempt'` | — | Per-slot — see [§Try_ tags](#try_-tags) | Built-in |

**A modifier family is the pre-chain way of spelling one option value (1.17.0).** Once its source is offered as a [chain root](#root-enum-membership-1170-83), `{{view_text key:x}}` and `{{text src:view|key:x}}` are the same read, and the second gets every capability added to base tags. The Tag Converter rewrites the first into the second for the one prefix that has entries. The mapping table and its rules live in [`deprecated-tags-options.md` §Modifier prefix → base tag](deprecated-tags-options.md#modifier-prefix--base-tag-with-a-registered-root-1170); the registration call is no longer supported integration surface ([`plugin-integration.md` §Retired integration routes](plugin-integration.md#retired-integration-routes)). `term_` is the one in-repo family that took this route, and its entries outlived its tags — they still ship (see the forward-ref above).

### Source classes

PHP entity resolvers used by base tag callbacks. Not surfaced directly in tag names.

| Source class | Context | Use |
|---|---|---|
| `CurrentPost` | post | the resolved starting entity in post context (`src:''` / `src:current`) |
| `TaxonomyTerm` | term | the `term` chain root's target: `term,<ID>` resolves to that term. It has no ambient answer; the term a term archive is about comes from the factory's own ambient capture, not this class (it was the `term_` family's base until FW-129 removed the family in v1.21.0) |
| `Media` | post | the `media` chain root's target: `media,<ID>` resolves to that attachment, as a post. No ambient answer |
| *(external source class)* | post or term | External source, registered via `SourceRegistry::register_source()` |

**A source resolves a STARTING entity; it never traverses.** Since 1.14.0 the relationship hop (`src:ref`) and the term hop (`srcTermIn`) are generic traversal STEPS the engine runs off whatever entity the factory resolved (`bws_resolve_base_source()` → `bws_run_traversal()`, `includes/helpers/traversal-pipeline.php`; the L1/L2/L3 read model is in [`CONTEXT.md`](../CONTEXT.md)).

The four related-post classes — `RelatedPost`, `SecondRelatedPost`, `PostTermRelatedPost`, `TermRelatedPost` — are **registered but INERT as of 1.17.0** ([#56](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/56)). Their `resolve_id()` traversed a relationship field named by `rel` (or legacy `key`), a vocabulary no other reader honours: the chain compiler builds its `refs` step from `ref` alone. They return `false`, so the factory falls through to the ambient entity. Registration is kept (entries carry the source key and context type, and both admin surfaces read the registry). Stored wire naming `src:related_post` is rewritten to `src:ref` + `ref` — see the value row in [`deprecated-tags-options.md`](deprecated-tags-options.md#option-name-renaming-tracker).

---

## List mode (`limit` + `sep`)

Selected templates support outputting multiple results as a delimited list. When more than one result renders, they are joined with `sep` (default: `, `).

`limit` bounds the **usable resolved-source list**, once, before the read — the last step's output after the source gate. It never bounds values: the read is one value per usable source with empties dropped from the OUTPUT afterwards, so `limit:3` can print two. Because the test is a property of the SOURCE and never of the read, selection is deterministic: adjacent tags on the same source path read the same entities, and `limit:1` means the first stored entry, only.

**`usable`** — what a limit is decided to COUNT ([ADR 0007](adr/0007-a-limit-counts-usable-sources.md)): a source that passes the gate — **resolvable × exists × visible** ([`CONTEXT.md` §Language](../CONTEXT.md#language) owns the three level terms; [I19](../CONTEXT.md#i19--a-limit-bounds-usable-sources) the invariant). A source failing the gate never consumes limit budget; an empty read of a usable source consumes its slot and outputs nothing. Field population is deliberately no part of the test (the 2026-08-21 reversal — ADR 0007 §Why the read-based axis was reversed).

**The source gate** applies at EVERY chain position, per step, before that step's limit, and what an author observes is this: an author previewing their own draft resolves it, a visitor does not resolve drafts or private posts, and trashed content resolves for nobody. An entity failing the gate cannot be a stepping stone — the chain is cut at that hop even toward public targets. The deciding rule (which kinds are tested, and against what) is owned at the gate itself, `bws_is_source_usable()`'s PHPDoc in `includes/helpers/source-usable.php`. **Caching note:** the visible test is viewer-relative, so a full-page cache serves whichever viewer primed the page; a cache that does not vary on login state will show every visitor the logged-out render, which is the safe direction, but a cache primed by a logged-in view can persist privileged output. An integrating plugin that narrows *visible* through the filter ([plugin-integration.md §3](plugin-integration.md#narrowing-who-may-see-an-entity)) adds whatever its rule depends on to that list, so a cache must vary on that too. This is guidance for debugging a cache, not a plugin setting.

_Avoid_: `usable` in USER-FACING copy (help text, labels, notices, README). The author-facing word is **results**-family, and the shipped 1.17.0 Upgrade Notice's "unusable sources output nothing" now carries the SAME resolution-level sense — one sense everywhere, kept out of author surfaces all the same because it is model vocabulary.

**`limit` is interpreted in ONE place — `bws_clamp_limit( $raw, int $default )` (field-helpers.php).** Four call sites route through it: the seam (`bws_resolve_field_values`), the shared list fold (`bws_collect_value_list`), the try_ attempt walk (`bws_try_run_attempts`, which writes the resolved number back for the base seam to slice with), and the join slot loop (`bws_join_callback`). The rule, as of 1.17.0:

| Value | Effective limit |
|---|---|
| unset / `''` | **the default for the tag's source SPELLING** — see below (not serialized when unset) |
| non-numeric (`abc`) | **the spelling's default**, exactly as unset — the `is_numeric()` gate. `(int)'abc'` is `0`, so without it a typo would read as *unlimited* on flat wire, where the default is 1 |
| `0` | **UNLIMITED** — no slice |
| `-1`, any negative | UNLIMITED. Parsed tolerantly (GB's *Posts Per Page* uses `-1`); `0` is what the plugin emits, matching WP's own Query Loop, which blocks `-1` and documents `0` |
| `1`, `5`, `999` | that value; there is no ceiling |

The number controls carry **no `min`** deliberately: a control that fights a hand-typed `-1` works against [ADR 0004](adr/0004-serialized-tag-string-human-readable.md), and the parse already tolerates it.

**The unset default is selected by the source SPELLING** (`bws_limit_default()`, 1.17.0). Flat wire — `src:ref`, `srcTermIn`, a bare tag — bounds its list at **1**, as it always has. Chain wire (`src:refs,x`) is **unlimited (`0`)**.

That one rule is the whole compatibility mechanism for [source chains](#source-chains-1170), and it is chosen because it works on wire **no migration can reach**: a draft nobody opens, a block widget the content scanner never sees, a tag stored inside an ACF field. An unmigrated tag gets its default from its own spelling, wherever it lives.

Two costs, both deliberate. The same conceptual source is bounded differently by spelling — an [ADR 0004](adr/0004-serialized-tag-string-human-readable.md) readability cost, paid to avoid touching a stored row, and confined to a spelling no panel can author any more. And linking is PER ITEM, so the two spellings print a different NUMBER of anchors as well as a different number of values; that is why the regression matrix carries rows per SPELLING, not only per `limit` value.

**The flat SPELLING is closed; the flat READ is not deprecated.** Two statements that sit next to each other and say different things. An author can no longer write flat `src:ref` / `srcTermIn` from any panel — the chain control absorbed those siblings — but every stored instance is read forever, and so is an explicit tag-level `limit:N`. Neither has a deprecation path in 1.x: the population is unenumerable (a draft nobody opens, a block widget the scanner never sees, a tag inside an ACF field), so removing either read would be a permanent silent output change on tags nobody can find. Revisiting that is a major-version decision. See [ADR 0005](adr/0005-limits-are-stated-where-the-source-is-stated.md).

The `default` parameter is **required**. A site that omitted it would silently render legacy behaviour on chain wire — wrong output that looks normal in review — so omission is an `ArgumentCountError`, the same posture the cross-language twin harnesses take on a missing `node`.

**A SLOT'S OWN SPELLING DECIDES ITS OWN DEFAULT** (1.17.0, #60), on `{{join}}` and every `try_` template, exactly as a base tag's does. `{{try_text A:src(terms,department);use(title)}}` returns every term, matching `{{text src:terms,department|use:title}}`; the flat `{{try_text srcTermIn:department|use:title}}` still returns one.

Getting there needed a seam change, because the question was not answerable where it used to be asked. Through 1.16.x a container's slot loop resolved against the FLAT triple the since-deleted `bws_fold_slot_flat_options()` returned, and flattening is what ERASED the spelling — `bws_limit_default()` read off that triple saw a legacy token on every slot and answered 1 whatever the slot was spelled as. So the seam **reports the era it erased**, through a `$limit_default` out-param beside its existing `$skip_reason` one, and the loop uses that rather than inferring. The out-param outlived the flatten deliberately: `bws_fold_slot_chain_options()` now emits chain wire on every slot, including one recovered from legacy flat keys, so a loop re-deriving the default from `src` would answer *unlimited* where the slot has always bounded at 1.

Two qualifications, each of which is a real case rather than a hedge:

- **Only where the slot's OWN chain fans.** A slot spelling `src(same)`, or an argless `src(refs)`, fans solely by CARRYING OVER an earlier slot's source. Giving it the chain default would make a migrated `{{join A:src(refs,office,limit[1])…|B:src(same)…}}` return every related post at B where the flat wire it replaced returned one. The predicate (`bws_fold_chain_fanning_steps()`) is shared with the migrator's stamp, so a slot can never take a default the migration declined to state.
- **A SELECTING container's slot carries the BOUND along with the source** (1.17.0, #61). `src(same)` names the same source and a limit is one of a source's parameters, so `bws_fold_slot_chain_options()` carries the quantity the earlier slot resolved. That is what let `try_`'s tag-level `limit` be retired without moving output. `{{join}}`/`{{table}}` are the deliberate contrast: they own `limit` PER SLOT (`{N}-limit`), so an absent one there is a slot saying "I state none" and must take the default — carrying it would move shipped `{{join}}` output.

Migration states what the old spelling implied, so no stored tag changes output — the slot half writes through the same `bws_fold_chain_apply_legacy_limit()` the base half does (`{{join srcTermIn:department|use:title}}` → `{{join A:src(terms,department,limit[1]);use(title)}}`). One case is NOT redundant with the chain default and must keep its carrier: an explicit `limit:0`. The same mapper renders UNMIGRATED flat wire, which takes the flat era's 1, so dropping the token would re-bound a tag its author deliberately unbounded. Rows: [`tools/test/fold-test-matrix.md`](../tools/test/fold-test-matrix.md) §F7a and §F7b.

An EXPLICIT value beats the spelling-selected default in both directions. That is ordinary option precedence and needs no extra rule.

**A tag-level `limit` is legacy by POSITION, not by spelling** (v1.17.0, [#62](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/62)). Wire that is ALREADY a chain used to be skipped whole — there is no spelling to respell — which left the one shape where a bound is invisible: `{{text src:terms,department|use:title|limit:1}}` renders one term while the step's own Limit field reads unlimited and no control can reach the key. Both migration paths now absorb such a number onto the step it bounds and delete the key. **NUMERIC ONLY on that branch**, which is the whole difference from the flat one: the flat branch materializes the flat era's default of 1 when the key is absent or unreadable, because the spelling it leaves behind meant 1, where chain wire is not changing era and has no default to carry — materializing one would bound a tag that renders unlimited today. A stand-down (non-numeric, a chain that states its own step limits, a chain that does not fan) is a NO-OP rather than an identical rewrite, so a tag nobody can improve is not re-serialized every time it is opened.

**Migration does not write one, though** — A LIMIT IS STATED WHERE THE SOURCE IS STATED ([ADR 0005](adr/0005-limits-are-stated-where-the-source-is-stated.md)), so a rewritten tag carries its limit on the STEPS (`src:refs,x,limit(1)`) and no tag-level `limit` at all. One table, both depths — a base tag's `src` and a folded slot's chain go through the same owner:

| legacy `limit` | what migration writes |
|---|---|
| absent, or non-numeric | `limit(1)` on EVERY fanning step; the tag-level key is untouched (a non-numeric value is left as the author typed it) |
| explicit `N > 0` | `N` on the LAST fanning step, `1` on every earlier one; the tag-level key is DELETED. In a SELECTING container `limit` is TAG-level (`try_slot_axes`) and is each attempt's own default rather than a bound across attempts, so the key is retired with the rest (#61) WITHOUT MOVING ANY SLOT'S BOUND: a fanning slot that read the number takes it on its own last fanning step as above (a slot already folded included), and any other slot whose bound would move, states the bound it read as a slot-level `limit(N)`. Rule: `bws_fold_retire_tag_limit()` |
| explicit `0` / `-1` | no STEP limit — unlimited is what chain wire already means — and **at depth 0 the KEY is deleted too** ([#62](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/62)). It survived until the tag-level control retired, when it stopped being a value an author could see and clear and became a token on chain wire nothing in the editor can reach; deleting it is faithful because the chain spelling already selects unlimited. Only the EXPLICIT value goes — an absent or non-numeric one is not the author's token to delete — and only where the chain fans, since a stated per-step limit stands the whole mapping down. In a SELECTING container the key is retired anyway (#61): a slot recovered from LEGACY keys keeps an explicit `limit[0]` carrier, because that same mapper renders unmigrated flat wire; an already-folded slot needs none, since its chain already defaults to unlimited |

Positional, not `terms`-specific: `refs` takes the `N` when `refs` is the last fanning step. The earlier steps are not decoration — per-step limits are per-input and MULTIPLY, so `N` on the last step alone would yield `N` per parent rather than the `N` total the flat spelling meant. An argless fanning step gets nothing — it resolves to nothing at all, so there is no spread to bound — and a chain that already carries a step limit is left entirely alone. See [`bws_fold_chain_apply_legacy_limit()`](../includes/helpers/slot-fold.php) — one mapping, shared by the converter, the editor mount migrator and the author-conversion commit.

**Known migration-fidelity gap: two fanning steps, explicit `limit:N > 1`.** The `1`-on-earlier/`N`-on-last mapping is exact for a chain with one fanning step at any depth, and for the absent/non-numeric case at any depth. It is NOT exact when the legacy source fanned through TWO steps (e.g. a relationship hop followed by a terms hop) — the old flat code sliced the first `N` of a parent-major FLATTENED walk (all of parent 1's results, then parent 2's, …), which can spill across parents when parent 1 has fewer than `N` children. Per-step limits are per-input and multiply rather than accumulate across parents, so no assignment of step numbers reproduces that spill — `1` on the earlier step visits only the first parent, so a migrated tag can render FEWER items than the flat tag did whenever that parent alone has fewer than `N`. The same mapping, and the same gap, applies wherever a tag-level `limit` meets a chain with two fanning steps: a base tag whose `src` is already `;` chain wire, and a selecting container's folded slot (`{{try_*}}`) that reads the tag-level number. The deprecated `second_related_post_` and `post_term_related_post_` families are outside the gap: each old tag took only the first result at its earlier hop, which is what `1` there reproduces. Confirmed **zero live instances** across the two sites surveyed for the 1.17.0 migration (`docs/design-history/per-step-limit.md` §Site survey); left as a known incompleteness rather than a mechanism, since no fixture exists to design one against.

**Behavior change in 1.17.0.** Before, `0` and negatives were silently clamped to 1 by a `max( 1, … )` at each call site. A saved `limit:0` therefore rendered one result; from 1.17.0 it fans out. That was a clamp discarding a written value, not a designed semantic — an author wanting one result leaves `limit` unset or types `1` — so the change honors the wire rather than freezing the clamp. Regression rows: [`tools/test/limit-default-test-matrix.md`](../tools/test/limit-default-test-matrix.md).

| Template | List mode | What is iterated |
|---|---|---|
| `text` | ✅ | Terms (when `srcTermIn`) or related posts (when `src:ref`) |
| `title` | ✅ | Same as above |
| `content` | ❌ | Long-form prose (single-result) |
| `permalink` | ❌ | Single-result URL |
| `image` | ❌ | Single-result media |
| `datetime` | ✅ | Terms (when `srcTermIn`) or related posts (when `src:ref`) — a single read formats each date individually, a range read formats each **whole range** as one result; `sep` joins results, `rangeSep` stays the intra-range start–end separator |
| `datetime_single` | ✅ | Terms (when `srcTermIn`) or related posts (when `src:ref`) — each date formatted individually, joined by `sep` (see note) |
| `datetime_range` | ✅ | Same — each **whole formatted range** is one result; `sep` joins ranges, `rangeSep` stays the intra-range start–end separator (see note) |
| `email` | ✅ | Terms (when `srcTermIn`) or related posts (when `src:ref`) — each valid address wrapped individually, joined by `sep` |
| `phone` | ✅ | Terms (when `srcTermIn`) or related posts (when `src:ref`) — each valid number wrapped individually, joined by `sep` |

A chain step fans the same way wherever it sits: the rule above is the step's, not the tag's.

**List collection is ONE fold (FW-49, 1.16.0):** every list-mode branch — text/title srcTermIn + src:ref, `datetime_single`/`datetime_range` per-term / per-ref-target (shipped with [#30](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/30) via a datetime-local fold, converged 1.16.0) — collects through `bws_collect_value_list()` (field-helpers.php): empty items are skipped, the list is sliced to `limit` and joined with `sep`, the `fallback` is suppressed per item and fires once on all-empty output, and link-wrap applies PER ITEM (FW-85) — each collected value carries a link identity (`{kind,id}` or none; CONTEXT.md I12) and is wrapped against its own before the join, so the separator sits between the anchors and a value with no identity prints plain beside its linked siblings. Two separators on the range tag: `sep` between whole ranges, `rangeSep` between each start and end.

### Collapsing tags (first-usable source)

`{{content}}`, `{{permalink}}` and `{{image}}` have no list mode — there is nowhere for a second result to go. Each declares the **`takes_first_usable`** template capability ([`class-tag-template-registry.php`](../includes/classes/class-tag-template-registry.php) descriptor docblock owns the axis; [ADR 0007](adr/0007-a-limit-counts-usable-sources.md) the decision): the tag reads the FIRST usable source its chain resolves — identically whether the chain resolves to terms or to posts — and outputs that read, **even when the read is empty**. It does not search past an empty field to a later source; which entity is read never depends on which field the tag asks for, so adjacent tags on the same path agree. (For terms, "first" is WP's own ordering — author/plugin term ordering respected, alphabetical by default — passed through, never overridden.) `try_content`, `try_permalink` and `try_image` inherit it from their base templates, per attempt: a slot whose first usable source reads empty loses its attempt and the chain falls to the next one.

Consequences, each stated once here:

- **Every `limit` on the chain is inert, at every position** — stamped by migration or typed by hand, step-level or the tag-level key. A bound on how many results to show is meaningless where only one can be shown, so the number is ignored rather than narrowing. Enforced where the chain compiles to steps (`bws_fold_chain_to_steps()` `$ignore_limits`), so both step assemblers behave identically and neither the engine nor any callback carries a special case.
- **Stored wire is untouched.** A saved `limit` stays exactly as authored and starts applying again if the tag type changes. The tag-level `limit` read is control-retired, not deprecated ([ADR 0005](adr/0005-limits-are-stated-where-the-source-is-stated.md)) — ignored here, never removed.
- **The editor offers no Limit results control on these tags** (base chain and `try_` slots both), and the field configuration note stops predicting several results there — [`editor-controls.md` §Chain step controls](editor-controls.md#chain-step-controls).
- **`{{table}}` declares the capability explicitly false** (its registration in `table-tags.php` says why silence would be wrong there).

Selection runs through `bws_read_bounded_sources()` (field-helpers.php) at n = 1 with no read predicate — the same selector the `try_` emit loop donated — so the rule exists once and the next tag that needs it inherits it. The selector's optional read-predicate parameter is a DORMANT seam for a possible future opt-in ("search past empty fields"), called by nothing shipped; the tracker row in [`docs/future-work.md`](future-work.md) owns that deferral.

---

## Default-enabled logic

In v1.6.0 the per-source×template matrix was removed from the admin settings page. Default-enabled state is now controlled at two levels:

**Modifier group toggles** — `try_` has an on/off toggle in the admin settings page; disabling the group removes all its tags from the GB editor picker. They stay registered, hidden, so tags already stored keep rendering. It defaults to enabled, and a settings row that never mentioned the group reads it as enabled, which is what leaves an existing install rendering what it always rendered — the activation seed is the only place a new install is told apart from an untouched old one. `term_` had the second toggle until the family was removed in v1.21.0, and its history is in [`deprecated-tags-options.md` §The `term_` modifier family](deprecated-tags-options.md#the-term_-modifier-family-removed-in-v1210). An externally registered modifier group would not be surfaced in the toggle UI; none exists (the route is deprecated, see FW-129).

**Deprecated wrapper tags** — No setting governs whether a deprecated tag registers. Every deprecated tag but four has had its GB registration and runtime callbacks removed entirely. The four are `datetime_single`, `datetime_range`, `try_datetime_single` and `try_datetime_range`: they stay registered, hidden from the picker, so stored content keeps rendering until the Migration Tool moves it to `{{datetime}}` and `try_datetime` (unregistering them is FW-192). The editor's mount rewrite only folds a stored tag's six old datetime options into one `key`: it never renames the tag, and on the two old `try_` tags it leaves that `key` tag-level instead of moving it into slot A, because those templates still read a tag-level `key`. Migration data (`MigrationRegistry` entries) and the admin Tag Converter / settings-page list stay intact for detection and migration of old content. The settings page lists the tags still in a deprecation window under Deprecated Tags, grouped by whether the Migration Tool can convert them. A tag's state in a deprecation window is its registered state (hidden, or not registered), not a site-owner setting.

**Base tags** (`text`, `image`, `content`, `title`, `permalink`, `datetime`, `email`, `phone`) are always registered with no admin toggle. `datetime_single` and `datetime_range` were base tags until `datetime` replaced them; they are now deprecated and hidden, as above.

---

## Default serialization strategy

Context: GB serializes named option defaults verbatim into the saved tag string (see [`gb-constraints.md` §Option Default Serialization](gb-constraints.md#option-default-serialization)). Empty-string values are dropped. Our goal is **clean, readable saved tags** — defaults should not bloat the tag string unless the default carries semantic value.

**Our rule:** For options where the default carries no information a reader needs, the default must not appear in the serialized tag. For options where the default *does* carry information (e.g. distinguishes a real choice from "unset"), keep it serialized.

**Mechanism — canonical tokens + registration-boundary strip:**

Option definitions declare semantic tokens (`current`, `key`, `content`, etc.) as their first value so the source files read naturally. `bws_prepare_registration_options()` (in [`registration-helpers.php`](../includes/helpers/registration-helpers.php); named `bws_strip_default_select_values()` before v1.17.0) runs at registration time and flips the first option's `value` to `''` for any option we want stripped from the saved tag string. GB drops `''` values from serialization, and a read recovers the canonical value: a `use` through `bws_use_effective()`, which no read site replaces with its own `?? '<canonical>'`, and an absent `src` reads the current context.

Result:
- Source code reads `'value' => 'current'` (intent is obvious).
- Saved tags omit the default (clean wire format).
- A `use` read sees the canonical token through `bws_use_effective()`, so no read site special-cases `null` or the empty string.

Canonical defaults applied on read:

| Option | Templates | Canonical default | Why stripped |
|---|---|---|---|
| `src` | all base + modifier + try_ slot 1 | `'current'` | Default is "current entity" — no value to surface |
| `use` | `text`, `image` | `'key'` | Default is ACF/meta field — only `key` value matters |
| `use` | `content` | `'content'` | Default is post content / term description |

The `use` rows restate what `BWS_USE_STRIPPED_DEFAULTS` ([`registration-helpers.php`](../includes/helpers/registration-helpers.php)) states; that constant is the owner, and a tag absent from it has no `use` enum and therefore no default. Tags with no read axis (`title`, `permalink`, `datetime_*`, `call`) register no `use` and appear in neither. A `use` default applies only when no field token implies the mode — see the `use` field-selector values, [§Shared option groups](#shared-option-groups).

**Required for try_ slot 2+:** carrying the previous slot's source must be distinguishable from the default. A slot with no `src` reads the current context, as slot 1 does, and `src(same)` is the one token that carries the previous slot's source ([§Folded slot wire](#folded-slot-wire-multislot-containers)).

**Boolean presence-flag convention:** Boolean options designed so unset = false / default behavior, present (as bare key) = true / non-default. Fits GB's boolean serialization (true → bare key, false → dropped) and the no-serialize-defaults rule simultaneously. Examples: `showCurrentYear`, `showMidnight`. `srcTermIn` was a third until its control was retired in v1.21.0 (the checkbox half of a combined control). A hand-written `key:false` or `key:0` reads as off, the same as leaving the key out; any other value reads as on. Every read goes through `bws_flag_is_on()` (`includes/helpers/slot-fold.php`), whose PHPDoc owns the rule, and the editor's show_if `empty` / `not_empty` checks agree with it.

### `as` serialization opt-out + `as`+`size` fold (`image`, `try_image`)

For image tags, the `as` option is **always serialized** — `{{image as:url,full|...}}` even when unmodified. Not stripped at registration. Justification: `as` controls the output mode (image src vs. alt text vs. caption vs. ID). Surfacing it in the saved tag makes the return mode immediately visible when copying a tag instance between fields, so a user can change `as:url` → `as:alt` in one edit instead of inspecting the option panel.

**The mechanism is `'default' => 'url,full'`, and it is the whole mechanism.** Not stripping is necessary but not sufficient: GB writes an untouched option to the wire only if it was seeded, and it seeds from non-empty `default`s at tag-**select** time ([`gb-constraints.md` §Option Serialization Order](gb-constraints.md#option-serialization-order) — `updateDynamicTag`). v1.16.0's fold dropped the `default` on the theory that the composite would write `url,full` on mount; it writes on change only, so `{{image}}` carried no `as` at all until v1.17.0 restored it. Mount-**seeding** would have been the wrong repair — a tag with no `as` at all was never legacy wire, so writing one on open would mean opening a tag's panel edits it (the rule the folded-slot control's `stripDefaultRoot` exists to hold). GB does not validate a `default` against the option rows, so the folded `url,full` seeds even though it is not one of them. Pre-existing tags with **no** `as` keep it absent and render identically via the read seam below.

**A pre-existing bare `as:url` is a different case, and it IS completed (v1.18.0) — by the Tag Converter.** An `as` that is present but partial is legacy wire: the token exists and does not say what the rule above says it must say. `bws_migrate_image_as_bare_url()` rewrites it to `as:url,full`. It leaves an absent `as`, an already-sized `url` and every nullary mode alone. **Render equivalence is not the test** — a bare `as:url` renders exactly as `as:url,full` does, and the opt-out exists for legibility in a copied tag string, not for output; a rewrite that changes no output is what an always-serialize rule is for.

**And it is Tag-Converter-ONLY.** The fold is unreachable in the editor because it must read and clear `size`; the completion touches only `as`, so it looks reachable and is not. A mount effect was built and backed out; the mechanism is owned by [`editor-controls.md` §Why the image composite does NOT migrate on mount](editor-controls.md). What makes the converter safe is ORDER: its fold entry is registered first, so a tag carrying both a legacy `size:` and a bare `as:url` is folded to `as:url,<authored size>` and never reaches the completion.

One consequence to know when editing a pre-1.16.0 image tag: the composite writes the whole `as` token on any change, so touching a control on a legacy split tag writes `as:url,full`, and from that moment the tag renders at full size — a size carried inside `as` wins over a separate `size:` in the read seam above. The `size:medium` token itself survives in the string (GB re-emits it from private state) until the converter folds it, by which time it is genuinely stale. **Run the Migration Tool before opening such tags.** A tag in a block widget is reached by the Migration Tool like one in a post, so run it there too.

**`as` is a parameterized return-type selector; size folds into its value (as+size fold, v1.16.0).** Most return modes are nullary (`id`/`alt`/`title`/`caption` — no argument); `url` is unary — it takes a **size** argument (size changes *which* url). So size rides inside the `as` value as a comma second slot rather than a separate `size:` option:

```
as:url,<size>    // url(size) — always serialized, default full included: as:url,full
as:<mode>        // nullary return (id/alt/title/caption) — bare mode, NO size arg
```

- **Wire schema:** `as:<mode>[,<size>]`. Size sub-slot present **iff** mode is `url`. Size enum = registered sizes (see `bws_get_image_size_options()`), default `full`, never stripped (rides the `as` opt-out). No interior `,,` possible — a nullary mode has no arg slot.
- **GB `image-size` support DROPPED.** Image tags no longer register `'image-size'`; the `bws-as-size` composite control (`assets/js/as-size-control.js`) renders the mode dropdown + a size dropdown (shown only under `url`) and owns the whole `as` token. GB's native size control is retired — the composite ships pretty size labels GB never had (respects the `image_size_names_choose` filter).
- **Read seam:** cores parse `as` via `bws_parse_as_option()` (`includes/helpers/image-helpers.php`), which splits `mode,size` and falls back to a separate `size:` then `full`, so a tag still holding the flat `size:` key renders at its size.
- **`size` fold migration — Tag Converter ONLY:** `bws_migrate_image_as_size_fold()` (a `transform_callback` migration, `includes/tags/deprecated-tags.php`) folds a legacy `size:` (bare or per-slot `N-size:`) into `as` value-conditionally — into `url,<size>` for url, dropped for a nullary mode (size was dead there). It runs **through the Tag Converter, which rewrites the raw tag string before GB parses it**. It does **NOT** run on editor-open, and no control-side fold can replace it: `size` is GB-reserved, so GB destructures it into its own private `imageSize` state and re-serializes it even though the tag no longer registers `image-size` support — unreachable from `extraTagParams` (see [`gb-constraints.md` §Reserved keys are destructured into GB-private state](gb-constraints.md#reserved-keys-are-destructured-into-gb-private-state-and-re-serialized-even-when-unsupported)). Opening such a tag in the editor therefore leaves its `size:` token in place (reordered, not folded); the read seam above keeps it rendering correctly meanwhile. Its entry matches on the **`size` key only** — matching `as` too (through v1.17.0) reported every image tag for work the callback declines, a list no author action could clear.
- **Bare-`as:url` completion — Tag Converter ONLY too:** `bws_migrate_image_as_bare_url()`, gated on an `as` value of exactly `url` (or the hand-edited `url,`). No mount path, and the paragraph above says why the one that looks reachable is not. Registered **after** the `size` fold, and the order decides the outcome: a tag carrying both a legacy `size:` and a bare `as:url` matches both entries, and the cascade takes the first that changes, so the fold wins and keeps the authored size. Reversed, this entry would write `url,full` first and the fold would then read an `as` that already carries a size and drop the legacy `size:` as stale. Pinned by `tools/test/as-size-fold-test.php` §A4-A5. A legacy per-slot `N-as` is left alone: post-fold the tag-level token governs every attempt, so completing one would carry dead wire forward looking live.

All other image options follow the standard rule. `as` is the documented exception.

---

## Response to GB's dynamic-data trust model

GB 2.4 guards dynamic data with a save gate and a render-time post-source taint model, and GB Pro 2.7 gates its own REST-time option and ACF exposure on one trust predicate (the GB facts, and which layer GB itself calls authoritative: [`gb-constraints.md` §Dynamic data is suppressed by POST SOURCE](gb-constraints.md#dynamic-data-is-suppressed-by-post-source-not-by-tag-name-gb-240)). The plugin's response has four parts.

**No save-gate rule of our own.** GB's `dynamic_data` rule already applies to our tags — its predicate keys on `{{` plus a dynamic-tag-enabled GB block, never on tag names — so a rule of ours would be a second rule over identical content. Because a registrant's absence is undetectable by construction, what stands in for the rule is a pin rather than a comment: `verify.php`'s P1 pair asserts both that a GB block carrying one of our tags IS scanned and that one of our tags outside a GB block is NOT, so "we are covered by GB's predicate" breaks loudly if GB ever narrows it to a name list.

**Site option reads take a per-user gate.** Under REST, an `edit_posts` user who may not author dynamic data reads the tag's fallback instead of the value, for keys GB Pro would also withhold. Stated with the source it governs, in [§Site Source (`src:site`)](#site-source-srcsite) above.

**Field discovery is not sent to a user who cannot use it.** The field-key envelope is inlined on editor load and served by a REST route; both now require the same predicate. This is not a value gate — the envelope carries field definitions and never values, which is already where GB Pro 2.7 landed. It is a reachability one: GB gives a user who fails the predicate no tag builder, and our editor controls mount only inside that builder, so the envelope reaches somebody with no way to use it. An untrusted editor load gets an empty envelope rather than none, because the control treats a missing one as "inline failed" and falls back to fetching the now-gated route.

**`{{content}}` declares the post it shows as GB's content source.** The tag renders the other post's blocks itself, which GB does not see as that post's content, so the post's own untrusted mark would otherwise go unread and its tags would resolve. With the declaration, a post GB marked untrusted shows its tags empty when embedded, as it does when viewed directly. A tainted host page still blanks a clean embed, because GB blanks the `{{content}}` tag itself there, before the embed renders. `src:site` content has no post to declare. `verify.php`'s P3b measures the embedded post's own mark, which is our declaration, and also confirms the tainted-host outcome, which is GB's ([#151](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/151)).

## Tags in core blocks

GenerateBlocks replaces dynamic tags only inside its own allowlisted blocks, so a tag typed into any other block prints literally ([`gb-constraints.md` §Replacement is gated on block NAME](gb-constraints.md#replacement-is-gated-on-block-name--and-the-gate-is-filterable)). The `core_blocks` setting opts other block types in.

**The setting.** `core_blocks` inside `bws_dynamic_tags_settings`: a flat list of block names (`core/paragraph`), edited in the "Enable Tags in Other Blocks" section of the Tag Extensions settings page, above Deprecated Tags and the Migration Tool. Empty is off, and it is empty on install and upgrade (former snippet users included), so with nothing enabled every page renders as before. Enabling is per block type, never per block instance. The saved list is not checked against the registered blocks and is never pruned, so a deactivated plugin's enabled block survives a save and comes back with the plugin.

**The enabled set.** The saved list passed through the `bws_dynamic_tags_core_blocks` filter ([`plugin-integration.md` §7](plugin-integration.md#7-enabling-tags-in-a-block-type)). Everything below reads that one set. The settings page shows a block the filter adds as enabled and locked ("Turned on by code on this site"), and shows a saved block whose type is no longer registered under "Not active on this site now".

**What GenerateBlocks sees.** Only block types that are registered and already carry the loop context are added to GenerateBlocks' allowlist; a saved name with no registered type waits, and a block type registered after the loop-context pass (`init`, priority 99) prints its tags literally rather than reading the page. GenerateBlocks' and GB Pro's own blocks (GenerateBlocks decides where its blocks take tags), other blocks GenerateBlocks already allowlists by itself, and blocks that hide themselves from the inserter (child blocks like List Item stay), are left off the list unless already enabled. Inner blocks are not included: GenerateBlocks looks only at a block's own markup, so a tag in a core block inside a GenerateBlocks container is filled in only when that core block's type is enabled too. A block registered only in editor JavaScript is not listed.

#### Core's Terms Query and Query Loop

On the front end, a tag in a row of core's Terms Query reads the row's term, and a tag in a row of core's Query Loop reads the row's post, whether the tag sits in a GenerateBlocks block or an enabled core block, at any depth. Where core's loops nest with each other or with GenerateBlocks' loops, the innermost one is read. A row whose term or post cannot be confirmed prints nothing, or the `fallback`, never the page's value.

In the block editor, a preview in a Query Loop row shows that row's post, and a preview in a Terms Query row does not show the term: it reads the post being edited, or the post of the surrounding loop. WooCommerce's Featured Category block is not a loop and is not read this way (FW-229 in [`future-work.md`](future-work.md)).

**Loop context.** An enabled block type receives GenerateBlocks' loop context, so a tag in it inside a query loop or a repeater reads the loop item, not the page ([`gb-constraints.md`](gb-constraints.md#a-late-write-to-a-block-types-uses_context-reaches-the-block-at-render-gb-250-wp-713)).

**GenerateBlocks' own rules still apply, and the setting does not work around them.** A tag that resolves empty hides the whole block (unless the tag has `required:false`). A user who may not post unfiltered HTML cannot save changes to a post that has `{{` anywhere in its content together with a block of any enabled type, because the allowlist GenerateBlocks checks on save is the same list; the check is post-wide, so enabling Paragraph reaches nearly every post that holds a tag ([`gb-constraints.md`](gb-constraints.md#dynamic-data-is-suppressed-by-post-source-not-by-tag-name-gb-240)). The settings page says both beside the list, with a third note on *Required to render*, below.

### The settings list

Above the list sit a heading, a one-paragraph intro and three notes in order: a warning about the save limit above, a warning that disabling a block type that holds tags GenerateBlocks handles makes the raw tag strings show on the front end, and an advisory that a tag with no value removes its whole block unless *Required to render* is turned off. A warning carries an amber dot and the hidden text "Warning:", the advisory a blue dot and "Note:", so meaning is never color alone.

**The scan area** comes first: a status line ("Found in the blocks below as of …: N tags handled by GenerateBlocks and M tags it does not handle", singular at 1, or "No scan has been run yet."; after a scan that found tags the Migration Tool would update, the sentence continues "; K need updating with the Migration Tool" ("1 needs updating" at 1) before its full stop, that clause a link to the Migration Tool section, and left out when K is 0; K counts only occurrences in the blocks the list shows, summed over the same rows as the two counts, so the Migration Tool's own site-wide list can hold more), a description of what a scan covers, and the scan button. The totals are over the blocks the list shows, so GenerateBlocks' own blocks, which the list hides, are not in them. The button is the primary one until a scan has been run.

**The filters** sit under it. **Show** is one strip of four values, each with a count: "Enabled or with tags" (the default), "Enabled", "With tags" and "All blocks". The counts are site-wide, and "Enabled" is live, so ticking a row moves it. **Category** (block categories, plus "Not active on this site now") narrows within Show. **Search** ignores Show and respects Category. A row ticked or unticked in this visit stays in view until reload. "Showing N of M blocks." says how much is listed, **Reset filters** appears whenever Show, Category or search is off its default, and "Unsaved changes" appears while the ticked set differs from the saved one. With no scan stored, Show offers only "Enabled" (the default) and "All blocks", and the count cells show a dash read as "Not scanned", never 0.

**The table** is one table with a group per category and the columns Block, Holds, Tag limits, Handled by GB and Not handled by GB. The Block cell holds the checkbox, the block's title and name, and its notes (its variations, "Saved earlier. Kept so it works again if its plugin comes back.", "Turned on by code on this site."). Block, Holds and the two count columns sort, within each category; Tag limits does not. **Holds** says what the block holds: "Inline text" (Paragraph, Heading, List Item, Table, Pullquote, Details), "Preformatted text" (Verse, Preformatted, Code), "Link text" (Button, File, Navigation Link, Read More), "No text of its own" (Group, Cover, Media & Text, Quote, Buttons, List, Columns and Column, which hold other blocks), "Any content" (Custom HTML) or "Not tested" for a block the plugin has not classified. A block whose plugin declared its kind through the filter shows the cell for that kind. **Tag limits** says only what this plugin changes in that block, in the terms of [Guards by host block](#guards-by-host-block) below, or "–" for nothing; it is independent of "Not tested". A count that has tags opens to the names behind it (see [Content survey](#content-survey)). A disclosure under the filters, "Key to the counts, symbols and limits", closed by default, explains the counts, "No text of its own" and each limit.

### Guards by host block

Some core blocks hold text only. Where one does, a few tags adjust to it, and a block the plugin has not classified is left alone, with "Not tested" in its Holds cell and "–" for its tag limits. Which blocks are classified, and which kind each is, is decided at `bws_core_block_kind()` (`link-helpers.php`), which also takes the kind a plugin declared for a block it enabled through the filter ([`plugin-integration.md` §7](plugin-integration.md#7-enabling-tags-in-a-block-type)); the table states what an author sees. Image is among the blocks left unclassified, because its tags sit in attributes (alt text, the address) as well as its caption, and a guard cannot tell which.

| Host block | `{{table}}` | `{{content}}` and `{{try_content}}` | A tag that would print a link (`linkTo`, `{{email}}`, `{{phone}}`) |
|---|---|---|---|
| Paragraph, Heading, List Item, Pullquote, Details (its summary) | Prints nothing, so GenerateBlocks hides the block | Reduced to inline content (below) | Unchanged |
| Table | Prints nothing, so GenerateBlocks hides the table | Reduced to inline content | Unchanged |
| Verse, Preformatted, Code | Prints nothing, so GenerateBlocks hides the block | Reduced to inline content, with a break between blocks kept as a newline | Unchanged |
| Button, File, Navigation Link, Read More | Prints nothing, so GenerateBlocks hides the block | Prints nothing, so GenerateBlocks hides the block | Prints the bare value (address, number or text) in the block's text and in its `href`, never empty. For a mail or phone link, type `mailto:` or `tel:` before the tag in the block's link yourself; GenerateBlocks adds `http://` to a link with no scheme ([`gb-constraints.md`](gb-constraints.md#generateblocks-runs-esc_url-over-a-url-attribute-after-replacement-gb-250-wp-713)) |
| Group, Cover, Media & Text, Quote, Buttons, List, Columns, Column | Unconstrained; the row says to put tags in the child block | Unconstrained | Unchanged |
| Custom HTML | Unconstrained | Unconstrained | Unchanged |
| Any other block | Unconstrained | Unconstrained | Unchanged |

**A container block does nothing for the blocks inside it.** Enabling Group, Cover, Media & Text, Quote, Buttons, List, Columns or Column does not enable the blocks they hold, so a tag in a child prints as typed until the child's own type is enabled (measured 2026-11-02 for Group, Cover, Media & Text, Quote, Buttons and List, [`core-block-test-matrix.md`](../tools/test/core-block-test-matrix.md)). A container's own attributes do take tags (a Group's anchor id, for one). Its checkbox is as usable as any other. Inside a `core/navigation` block, Navigation Link is reached by the allowlist and the loop context like any other enabled block; its URL takes no tag (WordPress blanks the URL before replacement) and its label does. A Classic block's content is not reachable by any setting: the block editor saves it without block delimiters, so it parses as no block at all and its tags print as typed (matrix note N4).

`{{call}}` is unconstrained in every block. The link column applies to `{{text}}`, `{{title}}`, the date and time tags, `{{email}}`, `{{phone}}` and their `try_` forms.

**Reduced to inline content is lossy by design.** Bold, italics, links and the other inline tags stay. Any other tag goes and its text stays, images and figures go whole, and a break between blocks becomes one space (one newline, in Verse, Preformatted and Code), trimmed at both ends, with no `<br>`. A value that was already one inline run comes out unchanged. The inline tags are the ones that decide whether `{{content}}` wraps a bare value in paragraphs (see [§`{{content}}` always prints block-level markup](#content-always-prints-block-level-markup)), so the two cannot disagree.

### Content survey

The section's "Scan content for tags" button walks the blocks of every post of every type (drafts included, revisions and trash left out, which takes in reusable blocks, templates, template parts and GB Pro patterns) and the block widgets, and counts tag-like `{{…}}` strings per block type: tags registered with GenerateBlocks (Handled by GB), which start printing a value once the type is enabled, and other tags (Not handled by GB), which GenerateBlocks never fills in (a snippet or other code may). Each row shows its two counts; a count that has tags is a closed disclosure that opens to the tags behind it (`tag (n)`, most-found first, then by name; where each tag sits is not reported), and a count of zero, a dash, or a count with no tags is plain. A rescan redraws the cells and closes any opened list. The "With tags" filter lists the rows that hold any. Saving a newly enabled block that holds handled tags asks once first. The scan is advisory, never a gate, and Text and HTML widgets are not covered because they never pass through block rendering. A tag held in a block's comment attributes instead of its markup (Read More's label, a Navigation Link's label) is not counted, so such a block shows no tags in the scan though its tags render once the type is enabled (measured 2026-11-02, matrix note N2; tracked as FW-183). The result is stored under the `bws_dynamic_tags_core_block_survey` option, apart from the settings.

**Tests.** Pure harnesses are named in the trigger map entries for the classification, the enabled set and the survey; the rendered half is [`core-block-test-matrix.md`](../tools/test/core-block-test-matrix.md), visible on the testbed's `/matrix-core-blocks/` page.

## Falsy replacement: the `'0'` and empty-`alt` pads

GB kills the containing block when a tag's replacement is falsy, and PHP counts `'0'` as falsy beside `''` (the GB fact, plus what `required:false` does and does not recover: [`gb-constraints.md` §Built-in tag parameters](gb-constraints.md#built-in-tag-parameters)). The plugin answers on the `generateblocks_dynamic_tag_replacement` filter: a bare `'0'` comes back `'0 '`, and an empty replacement on a tag carrying `as:alt` comes back `' '`. Both pads collapse in rendered HTML, so an author sees `0` and an empty alt attribute.

**That response is not scoped to our own tags.** What an author sees padded is any tag on the page, GenerateBlocks' own and GB Pro's included — four tags that are not ours are pinned reaching it ([`text-test-matrix.md` §T5](../tools/test/text-test-matrix.md) and [`loop-test-matrix.md` §QL3](../tools/test/loop-test-matrix.md)). Which replacements it covers, why that scope is deliberate, and the dated enumeration of what was measured are stated at the filter itself ([`includes/hooks.php`](../includes/hooks.php)) and nowhere else.

Two consequences worth carrying: the pad is a real byte, so a zero routed into a URL or attribute value arrives with a trailing space (body-content tags are unaffected, which is what makes the pad safe for them); and the filter runs after the callback returns, so it cannot recover a value a callback already discarded.

---

## Tag name collisions

GB's registrar is last-write-wins on a tag name, with no duplicate check and no notice (the GB fact: [`gb-constraints.md` §Duplicate tag names](gb-constraints.md#duplicate-tag-names-last-write-wins-silently)). Every tag this plugin registers goes through one function, `bws_gb_register_tag()`, and every one answers a name another plugin registered first the same way: registered OVER, and the collision reported. That covers the base tags, `{{join}}`, the tags registered in their own files (`{{email}}`, `{{phone}}`, `{{table}}`, `{{call}}`) and the `try_*` family, listed or hidden. Re-registering a name we already hold is not a collision.

A collision is detected twice, because it can go two ways and the DEVELOPER remedies differ:

| Detected | When | Recorded outcome |
|---|---|---|
| Something already held one of our names when our pass reached it | `bws_gb_register_tag()`, during registration | `kept` — we own the name, the other tag of that name does not render |
| Something takes one of our names after our pass | `bws_gb_recheck_tag_ownership()`, once on `wp_loaded` | `lost` — every block already using our tag now renders through their callback |

The report goes two ways for each: `_doing_it_wrong()` with a subject naming the situation and the tag, and a per-request record `bws_gb_tag_name_collisions()` hands back for any surface that wants to show it. The shipped surface for that record is the settings page's **Tag Name Conflicts** subsection, under Diagnostics: `kept` reads as *this plugin's tag is active*, and `lost` as *another plugin's tag is active*. The subsection names the tag, the state, the OTHER PLUGIN (derived from the registrar's file, not the other tag's label) and that file. What decides that a tag is still ours, when a report is repeated and when it is not, and which collision no detection can see are stated at [`gb-registration-boundary.php`](../includes/helpers/gb-registration-boundary.php) and nowhere else.

---

## Custom editor controls registered

Moved to [`editor-controls.md` §Custom editor controls registered](editor-controls.md#custom-editor-controls-registered): which `bws-*` control type renders each option, and how. The option rows below name a control `type`; that table is where the type is described.

---

## Option layout & visibility

The cross-tag model for **how options are ordered in the editor panel** and **how show/hide conditions are expressed**. Each per-tag section in Part II gives its own ordered list; this section is the shared schema those lists follow.

**Four groups (descriptive names; the legacy `Group 1/2/3` placeholders are retired):**
- **`source` — per-slot**: source selector → source secondary options (`ref`, `srcTermIn`, `sep`) → field options (`use`, `key`). Within-source order is `src → ref → srcTermIn → limit → sep → use → key` — `sep` precedes the field options because list length is a property of whether the **source** can return multiple results, not of the field read. Repeated for each try_ slot. **`limit` appears in the SERIALIZATION order only, and holds no control on either axis** — since v1.17.0 no tag registers one ([ADR 0005](adr/0005-limits-are-stated-where-the-source-is-stated.md): a limit is stated on the step it bounds), but stored wire still carries the key and the normalizer still has to rank it, so it keeps rank 3 in `serialization-order.php` and no row in the visual-group map.
- **`format` — global formatting**: `as`, format options, separators. Not per-slot; applies to the assembled result.
- **`link` — link-wrap**: `linkTo` + dependent `linkKey` + `newTab` (or, on email/phone, the own-anchor `subject → noLink` set). A contiguous, role-defined cluster; treated as its own group so ordering can move it as a block.
- **`fallback` — global fallback**: `fallback`. Once, after all slots.

**Two canonical orders (see [§Option order](#option-order) for the full model):**
- **Control order** (panel top-to-bottom) = `source → format → link → fallback`.
- **Serialization order** (tag string left-to-right) = `format → source → link → fallback`.

The per-tag control lists in Part II are stated in **control order**. Show/hide conditions are noted inline in each per-tag list; all other options are always visible.

### Option order

**Two orders, defined against two references.** The **control order** — how controls stack top-to-bottom in the editor panel — is independent of the **serialization order** — how options appear left-to-right in the saved tag string. GB drives both from the same `extraTagParams` object, and the plugin decouples them with a per-tag reorder normalizer (built v1.16.0 — FW-52). The GB fact that makes this possible (GB's own `post_date` renders format above link yet serializes link before format) lives in [`gb-constraints.md` §Serialization order is independent of control order](gb-constraints.md#serialization-order-is-independent-of-control-render-order--gb-itself-proves-it). This section defines the canonical orders both axes aim at.

**Which GB-native controls the plugin actually uses — NONE, since v1.21.0.** (It was ONE until then: the `term_` family's native term source, retired with the family — see below.) GB gates every native control on a registered `supports` value (`tagSupports(tagData, X)`, `DynamicTagSelect.jsx:193`, `:269-274`): a control renders (and its reserved key serializes) ONLY when the tag registers support `X`. GB reserves the key names `source`, `id`, `key`, `link`, `size`, `dateFormat`, `required`, `tax` — but reserving a name and *using* the machinery are different. The plugin's tags register **empty `supports` arrays** (`base-tags.php:69,131,177,211,290,303,320`) except `image` = `['image-size']` (`:234`, itself retired by the v1.16.0 `as`+`size` fold below); and it does not register any source into GB's `sourcesInOptions` filter (default `[]`, so GB never serializes `source:`/`id:` for our tags either). So:

| GB-native mechanism | Gated by | Plugin uses it? | What the plugin uses instead |
|---|---|---|---|
| Source selector, `source:` / `id:` serialize | `'source'` support / `sourcesInOptions` | **No** | custom `src` control |
| Meta key control, `key:` serialize | `'meta'` support | **No** | custom `key` option |
| Link controls, `link:` serialize | `'link'` support | **No** | custom `linkTo` / `linkKey` / `newTab` |
| Taxonomy control, `tax:` serialize | `'taxonomy'` support | **No** | a `terms` step inside the source chain (the custom `srcTermIn` control it replaced was retired in v1.21.0) |
| Date Format control, `dateFormat:` serialize | `'date'` support | **No** | custom `as:date\|time\|both` + format tokens |
| Image Size control, `size:` serialize | `'image-size'` support | **No** (as of v1.16.0) | custom `bws-as-size` (`size` folded into `as`) |

Verified 2026-07-22 (`base-tags.php` supports arrays + `DynamicTagSelect.jsx:269-274`, `:513`, `:695-817`; no plugin reference to `sourcesInOptions`). **As of v1.16.0 the plugin uses NO GB-native reserved control at all** — the last one, Image Size, was retired by the `as`+`size` fold (below). **Every option this plugin uses is a CUSTOM option** → all within the reorder normalizer's reach. The reorder governs 100% of the custom-option surface (source/field/link/format/fallback). Everything below is the canonical order for those custom options.

**`size` folded into `as` (v1.16.0).** The `as`+`size` composite (`bws-as-size`) removed `'image-size'` from image's supports arrays and folded size into the custom `as:url,medium` value — so `size` is now a custom option and no GB-native reserved control remains anywhere. See [§`as` serialization opt-out + `as`+`size` fold](#as-serialization-opt-out--assize-fold-image-try_image).

**The last GB-native source went with the `term_` family (v1.21.0).** Those tags registered under GB type `'term'`, which triggered GB's native term source + taxonomy machinery (`'term' === dynamicTagType` paths serialize `id:`/`tax:` and render the native term/taxonomy pickers without a `supports` entry), so on `term_*` specifically source was partly GB-native. It was recorded here as the lone remaining GB-native usage and as temporary; FW-129 ended it. **The plugin now uses NO GB-native controls at all.**

**Control order — author custom controls at GB's single injection point.** Since the plugin registers almost no GB-native supports (table above), all the plugin's own controls inject together at GB's single `tagSpecificControls` slot (`DynamicTagSelect.jsx:819`). So the control order is essentially the plugin's to define wholesale — GB contributes only the tag selector (top) and the Required checkbox + Insert button (bottom). **Canonical control order: `source → format → link → fallback`** — the author picks *what to read* (source/field) before *how to display it* (format), then link, then fallback. Format renders early in the panel, matching GB's own `post_date` (Date Format renders ABOVE Link To). Note this is the INVERSE of the serialization order below, where format leads and link precedes it.

**Control order IS registration order, and since v1.17.0 it is a correctness property.** GB renders `options` as declared; nothing reorders them (the FW-52 normalizer moves the *serialized* key order only, inside `setState`). So the registration arrays in [`base-tags.php`](../includes/tags/base-tags.php) and the two constructors in [`class-tag-template-registry.php`](../includes/classes/class-tag-template-registry.php) *are* the panel. [Option grouping](editor-controls.md#option-grouping-visual) draws a box around the controls that describe one decision, and a group boxes as ONE box only where its members register **contiguously** — the CSS joins adjacent siblings and can see nothing else. A group registered in two pieces draws two boxes for one decision; a member stranded away from its group draws a box of its own with nothing to name it. Both are pinned by [`tools/test/control-order-test.php`](../tools/test/control-order-test.php), which asserts contiguity across every registered tag.

A constructor may legitimately place a group differently from another — the `term_` constructor led with its format cluster where base and `try_*` do not — but none may split one. Until v1.17.0 the `try_` constructor did: it registered format FIRST (i.e. in *serialization* order, on the one family that renders a format cluster), put `fallback` ahead of `link`, and appended the chain-level `limit`/`sep` last of all, where — being source-group options — they drew a captionless box at the foot of the panel. `term_*` carried the `fallback`-before-`link` half of the same bug. Both fixed in v1.17.0; the harness is what keeps them fixed, and it reads two constructors now that FW-129 has removed the third.

<a id="option-grouping-visual"></a>
**Option grouping (visual)** — moved to [`docs/editor-controls.md` §Option grouping (visual)](editor-controls.md#option-grouping-visual): the four visual groups, their owners (`bws_option_visual_groups()`, `option-group.js`), the lead-boxes-alone rule, and captions-belong-to-controls.

**Serialization order — `format` group leads, among custom options only.** The canonical serialized order for the custom options is (corrected 2026-07-23 — link moved after source, see below):

1. **`format`** group — `as` (image: the folded `as:url,<size>` — see [§`as` serialization opt-out + `as`+`size` fold](#as-serialization-opt-out--assize-fold-image-try_image)), format/separator tokens (serialize-early so the return mode is visible up front when copying a tag).
2. **`source`** group, **per slot, contiguous** — for slot *N*: `N-src`, `N-ref`, `N-srcTermIn`, `N-limit`, `N-sep`, `N-use`, `N-key`, then the datetime field keys (`N-timeKey`, `N-startKey`, `N-startTimeKey`, `N-endKey`, `N-endTimeKey`) — canonical within-slot order (`limit`/`sep` precede the field keys: list length is a source property). Each slot's keys stay adjacent; slots ascend `1-…`, `2-…`, … Global (non-`N-`) source keys sort as slot 0. A **folded slot key** (`A`, `B`, … — [§Folded slot wire](#folded-slot-wire-multislot-containers)) ranks here too, at its own slot and ahead of every named source key: the folded value IS the slot's whole source-and-read, so it holds the position `src` would. Tag-level source keys are slot 0, so they still precede it.
3. **`link`** group — the `linkTo`/`linkKey`/`newTab` cluster (custom — NOT GB's reserved `link`) OR, on email/phone, the own-anchor set `subject → noLink`. A role-based group (link-affecting controls, whichever mechanism); one set per tag. Placed **after source** because link is source-relative (`linkTo:post/term` links the resolved entity; `linkKey` reads a field off it) — matching GB's own `post_meta`/`post_date` `source → field → link` serialize chain.
4. **`fallback`** group — `fallback`, last.

**Format-front is a deliberate departure from GB.** GB's own `post_date` serializes format LAST (link before `dateFormat`); we invert to format-FIRST for manual-edit copy-visibility. Everything else (`source → field → link`) mirrors GB's chain. (The `post_date` render≠serialize proof is a pure GB fact — see [`gb-constraints.md`](gb-constraints.md#serialization-order-is-independent-of-control-render-order--gb-itself-proves-it).)

`{{table}}`'s presentation keys (`layout`, `width`, the six text keys `color`, `fontSize`, `fontWeight`, `fontStyle`, `textAlign`, `textTransform`, then `stripe`, `border` and `borderRadius`) sort in the `source` group behind the read keys, both at tag level and as column tokens, so a tag reads `src`, then `layout`, `width`, the text keys, `stripe`, `border`, `borderRadius`, then the columns. The text keys follow the control order, which is not final: reordering the controls is a wire change. Their schema: [§Table tag](#table-tag).

(No exceptions as of v1.16.0: image's former GB-native `size:` was folded into custom `as` by the `as`+`size` fold, so every option in the list above is a custom option the normalizer controls.)

**Serialization order ≠ control order is intentional** (GB itself does this — see [`gb-constraints.md`](gb-constraints.md#serialization-order-is-independent-of-control-render-order--gb-itself-proves-it)). Our control order is `source → format → link → fallback` (format-early in the panel); our serialization order lifts `format` to front (`format → source → link → fallback`). The two are reconciled by a per-tag JS normalizer ([`serialization-order-normalizer.js`](../assets/js/serialization-order-normalizer.js), canonical map mirrored PHP-side in [`serialization-order.php`](../includes/helpers/serialization-order.php)) that rebuilds `extraTagParams` in the canonical serialization order inside `setState` (transform = lift `format` to front + keep each `N-` slot contiguous), gated per-tag-name via `tagSpecificControls`. Built v1.16.0 (FW-52); design rationale + build constraints (Strategy-1 `N-`-prefix block detection, registration-standardization unwind, two-writer coexistence) in [`.scratch/plans/combined-option-controls.md` §Phase 3+ + §Grill outcomes 2](../.scratch/plans/combined-option-controls.md).

**`show_if` condition types** (implemented in `assets/js/editor-conditional-options.js`):
- `'not_empty'` — passes when option has any value
- `'empty'` — passes when option is unset/blank
- `'not:value'` — passes when option does not equal `value`
- `'value'` (literal string) — passes when option equals that exact string
- `'in:v1,v2,...'` — passes when option equals any listed value *(new)*
- `'not_in:v1,v2,...'` — passes when option equals none of the listed values *(new)*

Multiple conditions in one `show_if` map are AND'd. Array-of-conditions per key is not implemented.

**`disable_if`** takes the same condition types and grays the control out instead of removing it. It is for a control that is visible from the start but has no effect under another setting (the Date/Time Separator and the two datetime checkboxes under Return As), where hiding it would make a control the author just saw disappear. A `disable_if` map lists reasons, so ANY passing condition disables, the opposite polarity of `show_if`. A control `show_if` hides is not also disabled. The stored value stays in the tag string while the control is disabled.

## Folded slot wire (multislot containers)

**One option key per slot** (FW-56/57, v1.17.0). A multislot container registers keys `A`, `B`, … — each of type `bws-slot-fold` — and the whole slot lives in that key's **value**: its source chain, its field read, and its per-slot options. This replaces the six flat keys per slot (`{N}-src`/`ref`/`srcTermIn`/`use`/`key`/`limit`, slot 1 bare) the same containers registered through v1.16.x.

**Shipped in:** `{{join}}` and `try_*` (v1.17.0). `{{table}}`'s columns are folded slots too, and were from the start: no table column was ever stored flat.

```
{{join A:key(name_first)|B:src(same);key(name_last)}}
{{join mode:template|format:%A (%B)|A:src(refs,office,limit[2]);key(name)|B:src(same);use(title)}}
```

**The key IS the slot ordinal, spelled `A`…`Z`** (`AA` at 27, spreadsheet-style). One owner, `bws_slot_ordinal()` / `bws_slot_ordinal_num()` in the grammar file, because the same answer is needed by two registrations, both migration paths, the editor control, both order parsers, the panel labels and `{{join}}`'s format tokens. Three consequences:

- **No maximum in the grammar.** The pattern is `^[A-Z]+$`, not `^[A-Z]$` — the slot count is a CONTAINER property (`{{join}}` 10, `try_*` 5), and a single-letter pattern could reject wire its own encoder produced.
- **Nothing may compare these keys as strings.** `AA` sorts after `Z` numerically and before it lexically; both order parsers DECODE to an int.
- **Collision-free by construction.** Every option key in the plugin and every GB reserved key is lowercase or lowercase-initial camelCase, so an all-caps key can only be a slot.

The **legacy `N-` sibling prefixes stay digits** (`2-src`, `2-key`). That wire was already written with digits; re-spelling its reader would orphan every pre-1.17.0 tag. Only the folded key moved.

**Grammar** (owner: [`includes/helpers/slot-fold.php`](../includes/helpers/slot-fold.php); JS twin `assets/js/slot-fold-grammar.js`):

| Construct | Separator / bracket | Notes |
|---|---|---|
| tokens in a slot value | `;` | `,` also accepted on parse, never emitted |
| steps in a chain | `;` | inside `src(…)` |
| slug / arg / limit within a step | `,` | `refs,office,limit[2]`; a `refs` kind qualifier rides the slug's own brackets, `refs[terms],person,limit[2]` |
| value brackets | `()` at level 1, `[]` at level 2 | **alternation by depth**, never a fixed char: `limit(3)` on a base tag's own `src:`, `limit[3]` inside a slot's `src(…)`. Free text with an unmatched bracket is stored in whichever pair keeps it intact (`header[Price (]`, `fixed[1)]`); either pair reads back. Rule: `bws_fold_freeform_pair()` |
| `+` `/` | — | **RESERVED**, unspent: never separators, ordinary content inside a value |

`}` never appears (GB's tag parser rejects it anywhere in a tag's options — [`gb-constraints.md`](gb-constraints.md)), which is why the wire is brace-free and the format control's tokens are `%A`…`%J` (following the slot keys; `%1`…`%10` is still read and always will be — both alphabets collapse to one internal token, so nothing downstream can tell them apart).

**Step slugs are wire vocabulary, and the engine's step types follow them:** `refs` (relationship), `terms` (taxonomy), `rows` (repeater rows), plus `same` (carry-over) and the base `src` values (`current`, `site`, …). One map holds the correspondence (`BWS_FOLD_STEP_TYPES`), so the layers *can* diverge; the values are deliberately identical so a reader has no translation to hold. A `refs` step's qualifier (`refs(terms)`) is not a slug: it is the one slot a step's produced kind varies in, owned by `BWS_FOLD_STEP_QUALIFIERS` and shipped to the editor beside `produces` as `qualifiers`.

**A chain is a ROOT plus N STEPS**, and which one the leading token is is decidable from the slug alone — root slugs singular, step slugs plural. The plural spelling is a **category marker, never a count claim**: a **fanning** step *may* resolve many and routinely resolves one (a relationship field limited to 1, a single-term taxonomy). See [`CONTEXT.md`](../CONTEXT.md) I14.

**Read axis is resolved by NAME, never by token order:** an explicit `use` names the read, except `use(key)` and `use(fixed)`, which mean "field not chosen yet" and "text not entered yet" and give way to the `key(…)` or `fixed(…)` token beside them. The flat wire reads the same way (`{{content key:foo}}` is the keyed read), so no tag changes meaning under the fold. With a field chosen the canonical spelling of a keyed read is the bare `key(x)` — `use(key)` is emitted only for the **field-pending** state (keyed read, no field yet), which the editor needs a wire spelling for because the control re-parses the value it just wrote to drive the read select. `fixed(x)` follows the same pattern: `use(fixed)` is the text-pending state, and the canonical spelling once text is entered is the bare `fixed(x)` (FW-141 02, `{{join}}` only so far — see [§Field group](#field-group)).

**Container sensitivity is on the READ axis, and only on what ABSENCE means.** An explicit `use(same)` carries over everywhere. An absent read is **unconfigured** in a combining container (`{{join}}`, `{{table}}` — the slot is skipped, and skipped *before* it can feed the carry-forward) and **carry-over** in a selecting one (`try_*`). Source absence is container-sensitive in one container only: a `{{table}}` column hangs off its ROW, so its empty chain is the row (the default root `inherit`, the parent's resolved source, stripped at every column), `src(same)` at column A carries that row instead of skipping, and a chain that steps writes its root (`src(inherit;refs,x)`). Everywhere else `src(same)` carries over and an empty chain resolves against the ambient entity.

**`src(same)` carries over the whole SOURCE, taxonomy step included** ([#74](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/74)). A term step is part of what a source IS, unlike `limit`, which is a *parameter of* a source and stays container-sensitive (above). Uniform across both containers and both wire eras — there is no era gate, so a legacy tag and its folded twin carry over identically. Two qualifications: a carried hop is a DEFAULT, so a slot that states its own `terms` step REPLACES it rather than colliding with it; and the hop travels with the source, so a slot stating its own root does not acquire it. Invariant: [`CONTEXT.md` I15](../CONTEXT.md).

**An INCOMPLETE step skips the slot.** A step with no argument is authorable only under the fold (flat wire could not state a step without its argument), and flattening it would be silently wrong: an empty argument is how *no step* is spelled, so the slot would read the un-stepped entity and return a plausible wrong value. The slot is skipped instead, with its own skip reason naming which step is unfinished, so the editor preview can say what is missing ([`editor-tag-previews.md`](editor-tag-previews.md)). One asymmetry: an argless `refs` step is COMPLETE when the carry supplies its field, and incomplete only when nothing was ever carried; an argless `terms` step has no such carry-over.

**A `same` root with nothing to be the same AS skips too.** An absent source means the ambient entity at every slot, and `src(same)` is the only way to carry one, so it needs a source to carry. Where every earlier slot skipped, the carry holds nothing and the slot says nothing rather than resolving against the ambient entity ([`CONTEXT.md` I15](../CONTEXT.md)).

**`limit` folds onto the step it bounds** (a chain can fan more than once, so a slot-level limit has no single meaning); a flat limit with no fanning step stays a slot-level token. A **step `limit` is PER-INPUT** — at most N resolved sources per input source — which is a different quantity from the **tag-level `limit`**, bounding the resolved-source list once before the read. `0` = unlimited, as everywhere else ([§List mode](#list-mode-limit--sep)).

**Both FORMS render.** Slot configuration is read per slot: folded value present ⇒ parsed; absent ⇒ recovered from the flat keys through the same mapping the migrator and the editor use. So a half-migrated tag (folded slot 2 between flat slots 1 and 3) resolves as its author last saw it, threading **one** carry-forward accumulator. The editor rewrites a slot to folded form the first time it is touched.

**Serialization: a folded key ranks as its slot's source** — after the `format` group, after any TAG-level (slot 0) source key, before `link`/`fallback`, slots ascending. So [§Option order](#option-order) needs no qualification: `format` leads on every tag, folded or not.

**Why that is worth stating.** Until 2026-08-04 the slot keys were all DIGITS, and digits are not an ordinary key: an all-digit key is a JS array-index property, which ECMAScript enumerates before every string key regardless of insertion order, and GB serializes with `Object.entries( extraTagParams )`. Neither `bws_serialization_order_sort()` nor its JS port could move them by rebuilding the object, so both had to STATE that forced order — which cost `format`-first on `{{join}}`/`try_*` and tag-level-first on `{{table}}`. Capitals are ordinary string keys, so ordering came back to the sort. The spelling is otherwise a wash (a digit prefix reads marginally better than a letter, the `%A` format tokens read better than `%1`), and the ordering is what decided it.

**The slot count is explicit.** The `bws-slot-fold` repeater adds and removes slots, and removal compacts (closing the hole would re-point what later slots carry, so what they carried from the removed slot is materialized on them first). Nothing is inferred from how far configuration got, which is why the old combining reveal predicates are gone.

**A SLOT'S SOURCE IS HANDED ON AS CHAIN WIRE**, in the same option key a base tag states its source in, and that is the whole of why a slot's source is not a weaker thing than a base tag's ([`CONTEXT.md` I16](../CONTEXT.md)). Through 1.16.x the seam re-spelled every slot as a flat `src`/`ref`/`srcTermIn` triple, which holds ONE `refs` step and ONE `terms` step — so a second step on either axis, or a repeater `rows` step, was SKIPPED rather than resolved, because resolving the expressible PREFIX would silently read a different source than the wire states. The re-spelling was deleted in 1.17.0 ([#104](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/104)); the slot's registered step OFFER is the base tag's, and every slot's chain resolves whole.

Three things ride on that and are easy to get wrong from the code alone:

- **The emitted string differs from the stored slot value by design.** Brackets alternate by depth, and a slot's chain sits one level in, so emitting it at depth 0 turns `limit[3]` into `limit(3)`. Re-leveling only ever goes shallower, so it cannot run out of pairs.
- **The seam SUPERSEDES the legacy source axes**, returning explicit empties for `ref`/`srcTermIn`. A surviving tag-level `srcTermIn` would otherwise grow a term step onto EVERY slot's chain, since that is exactly what the chain reader does with one.
- **A `same` source carries over the prior slot's WHOLE chain**, hops included, and part of that carried chain can give way to a step this slot states of its own. What decides how much is owned by `bws_fold_chain_join()` (slot-fold-compile.php) and stated nowhere else — see [`CONTEXT.md` I15](../CONTEXT.md).

**FIVE SKIPS REMAIN**, and they need different author-facing answers, so the seam reports which one it was rather than each preview re-deriving it: an unconfigured combining slot stays silent (a normal in-progress state), while an unfinished step (`no ref` / `no taxonomy` / `no repeater field`) and a `same` with nothing to carry over (`no previous source`) are flagged in the editor tag configuration preview ([`editor-tag-previews.md`](editor-tag-previews.md)). Rendered output cannot tell a skip from an empty read, because both print nothing. A separate INERT-chain warning covers a source that resolves nowhere (1.17.0, [#105](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/105)): [`editor-tag-previews.md` §Inert-chain warning](editor-tag-previews.md).

Harnesses: `php tools/test/slot-fold-test.php` (grammar + legacy mapping + render seam), `php tools/test/slot-fold-twin-test.php` (PHP↔JS agreement; needs `node`), `node tools/test/slot-fold-repeater-test.js` (repeater/compaction). Integration + editor rows: [`tools/test/fold-test-matrix.md`](../tools/test/fold-test-matrix.md).

---

# Part II — Catalog

*Browse. The exhaustive flat tables — every tag, every option, the daily interface. The concepts in Part I explain the vocabulary used here. `email` and `phone` are first-class **base tags** (cross-source, registered unconditionally like `text`), not modifiers — they get their own sections here only because their link mechanics differ from the `linkTo` family.*

## Base tag GB types

In the source-agnostic architecture, each template has one GB tag registration. Base tags use `'cross-source'`; try_ tags use `'multi-attempt'`. Both are hyphenated English compounds, valid as GB type strings, and GB shows each as the tag picker's group heading with its first letter capitalized.

**Tag title** (`title`) is shown in the GB tag picker and is the last-resort editor fallback when a tag can't resolve and no preview label is available. The [picker list shows and searches nothing else](gb-constraints.md#the-tag-picker-list). A tag that reads leads with what it returns, a tag that acts leads with a verb, and a tag with sources to name lists the main ones in parentheses; the part before " (" is the tag's short name, which the README tag overview's "Picker name" column shows and a description naming another tag quotes. A `try_` title is "Try: " followed by its base tag's title. Each base tag also registers a `description`, which GB shows under the picker once the tag is selected; it mirrors the "Description" cell of the [README tag overview](../README.md#our-tags) and `tools/test/tag-description-test.php` holds the two equal. A `try_` tag's description is generated: the shared `TagTemplateRegistry::TRY_DESCRIPTION_OPENING` followed by its base tag's description. A description is always registered. The `aiSyntax` hints are a separate channel, a string on the option each describes, added by `bws_gb_register_tag()` only when GeneratePress AI is active, because GB sends every tag definition to every editor load and the text is for the AI alone; with it inactive no registered definition carries one, and `tools/test/ai-syntax-hint-test.php` holds every example in a hint against the registered keys and values. The hints leave out on purpose: any `key`, `use:meta` or `use:option` field read (a choice not to teach one, not a block), `{{call}}` (it returns arbitrary function output), the two `datetime` tags and their `try_` forms (every read of them is a field key), `try_email` and `try_phone` (a typed address in the first attempt always wins), and `{{join}}` (its hint waits on the join rebuild).

| Template key | Tag title | GB type | Link wrap | Notes |
|---|---|---|---|---|
| `text` | `'Text (meta/option fields, titles/names, fixed input)'` | `'cross-source'` | ✅ | |
| `content` | `'Content (posts/terms, excerpts, meta/option fields, bios)'` | `'cross-source'` | ❌ | Long-form; may already contain links |
| `title` | `'Title/Name (posts, terms, users, archives, site)'` | `'cross-source'` | ✅ | Zero options aside from link; shares pipeline with `text use:title`. |
| `permalink` | `'Permalink (posts, terms, site)'` | `'cross-source'` | ❌ | Output is already a URL |
| `image` | `'Image (meta/option fields, featured image, site logo, media)'` | `'cross-source'` | ❌ | URL output nonsensical to wrap; image linking deferred |
| `datetime` | `'Format Date/Time (meta/option fields, post dates, current time)'` | `'cross-source'` | ✅ | One tag for a single value and a range: one read prints a single value, two print a range (the rule: the MODE clause of `bws_normalize_datetime_options()`'s PHPDoc). See [§`datetime`](#datetime). |
| `datetime_single` | `'Date/Time'` | `'cross-source'` | ✅ | Deprecated, hidden from the picker. See [§`datetime_single` and `datetime_range`](#datetime_single-and-datetime_range-deprecated). |
| `datetime_range` | `'Date/Time Range'` | `'cross-source'` | ✅ | Deprecated, hidden from the picker. See [§`datetime_single` and `datetime_range`](#datetime_single-and-datetime_range-deprecated). |
| `email` | `'Link Email Address (meta/option fields, fixed input)'` | `'cross-source'` | `mailto:` (own anchor, not `linkTo`) | Default-ON mailto wrap toggled by `noLink`; `visibility`-gated off `a`/`button`/`img`/`picture`. See [§Email tag](#email-tag). |
| `phone` | `'Link Phone Number (meta/option fields, fixed input)'` | `'cross-source'` | `tel:` (own anchor, not `linkTo`) | Default-ON tel wrap toggled by `noLink`; href rebuilt from stored value (author separators preserved); 2-tier country code; `visibility`-gated off `a`/`button`/`img`/`picture`. See [§Phone tag](#phone-tag). |
| `join` | `'Join Text (meta/option fields, titles/names, fixed input)'` | `'cross-source'` | ❌ | **Structural outlier — not a base tag.** Standalone COMBINING tag: absorbs up to 10 base `text` reads as slots and assembles all non-empty values (separator or template mode). No read of its own; no per-slot link-wrap. See [§join](#join). |
| `table` | `'Build Table (repeater rows, related posts, terms)'` | `'cross-source'` | ❌ | **Structural outlier — not a base tag.** Builds a whole `<table>`: one row per resolved source of its chain, one column per folded slot (up to 10). Output is HTML for a text-as-div host, never a `<p>`/`<span>`. See [§Table tag](#table-tag). |
| `call` | `'Call a Custom PHP Function'` | `'post'` | ❌ | **Structural outlier — not a base tag.** Binds the loop-correct post (L1 only), then delegates to an allowlisted site PHP function; output is the function's return string, verbatim + unescaped. Type `'post'` (NOT `'cross-source'`) — no term/site/media/taxonomy features; `src` offers Current + Ref only. Ships with an empty allowlist. See [§Call tag](#call-tag). |

**The `term_` modifier family is REMOVED as of v1.21.0** (FW-129) and registers no tag on any install. Its tags, its option surface, what a `{{term_*}}` string still stored in content does now that nothing registers the name, and the site-dependent question of whose tag a given `term_*` name ever was: [`deprecated-tags-options.md` §The `term_` modifier family](deprecated-tags-options.md#the-term_-modifier-family-removed-in-v1210). The replacement is a base tag with its source set to a term, and the Migration Tool writes it.

**try_ modifier** produces `try_text`, `try_image`, etc. with GB type `'multi-attempt'`. Up to 5 slots, one folded option key each; the slot count is explicit (add/remove), not revealed by configuration progress.

See [§Default serialization strategy](#default-serialization-strategy) for the registration-boundary mechanism that controls which option defaults survive into the saved tag string (and the intentional `as` opt-out for `image`).

---

## Try_ tags

`try_` tags are **entity-agnostic fallback chains**. A single tag tries up to 5 slots in sequence and returns the first non-empty result. The user configures which traversal each slot uses at the tag instance level — there is no source prefix in the tag name.

### Per-slot configuration

**One option key per slot** (v1.17.0) — `A`…`E`, folded values on the shared multislot wire. Grammar, era handling, carry-forward and serialization: [§Folded slot wire](#folded-slot-wire-multislot-containers). What is specific to `try_`:

```
{{try_text A:key(sku)|B:src(refs,rel_post);key(alt_sku)}}
{{try_title A:|B:src(refs,rel_post)|C:src(site)}}
```

Each slot holds a **source chain** and — depending on the template — a **field read**:

1. **Source chain** — `src(…)`, or absent. Absent = the ambient entity, in every slot: a slot 2+ with no `src` reads the current context again ([`fold-test-matrix.md`](../tools/test/fold-test-matrix.md) F6.1), and only `src(same)` carries the previous resolving slot's source. The `terms` step is offered as a chain step (`src(refs,rel;terms,category)`); it names **this** slot's entity and never carries forward.
<!-- Doc/code drift resolved toward the code, decided 2026-11-05: this item, the `src` row, the stripped-default note, the `same`-with-nothing-to-carry paragraph and CONTEXT.md I15 said a slot 2+ with no `src` carries the previous slot's source. The code and F6.1 (2026-08-04) have always reset it to the current context; measured on the testbed. The editor control now displays it that way too. -->

2. **Field read** — four shapes, set by the template's `try_per_slot_use` / `try_per_slot_key` pair and its `try_per_slot_reads` flag, and the control renders whichever the registration describes:

| Shape | Templates | Slot read UI | Absent read means |
|---|---|---|---|
| `use` enum + key picker | `try_text`, `try_content`, `try_image` | mode select, plus the field picker when the mode needs a key | carry-over (materialized as `use(same)`) |
| key picker alone | `try_email`, `try_phone` | field picker only — no mode axis exists | carry-over (an empty picker IS the carry-over) |
| datetime read list | `try_datetime` | the whole datetime read, written in the slot value as `key(…)` and `use(…)` (the spelling of `{{datetime}}`'s `key` and `use`); each slot card mounts `{{datetime}}`'s read control, plus a "Same as Previous Slot" choice from slot B ([editor-controls.md](editor-controls.md#in-a-try_datetime-slot)) | carry-over of the previous resolving slot's whole read; slot A with no read prints nothing |
| none | `try_title`, `try_permalink`, `try_datetime_single`, `try_datetime_range` | nothing — the read is a **tag-level** option | n/a |

**`try_datetime` carries the whole read in each slot.** `{{try_datetime A:src(refs,related_posts);key(start_date;end_date)|B:src(parent);use(published)}}`: slot A reads a range, slot B the parent's published date. A slot with no read, or `use(same)`, reuses the previous resolving slot's whole read, so "same fields, different source" needs no repeating. A slot that states any read part (`key(…)` or `use(…)`) states its own complete read and borrows nothing, so `use(key;now)` with no `key(…)` is an empty read. Each slot's mode (single or range) comes from its own reads, and the winning slot's value is formatted by the tag-level `as`, `rangeSep`, `format`, `timeSep`, `showCurrentYear` and `showMidnight`, link wrap and `fallback`. `key` and `use` are not options of `try_datetime`, so one written at tag level is ignored, and a bare `{{try_datetime}}` or one with only a tag-level `key` prints nothing. `+` is accepted inside a `try_datetime` slot's `key(…)` and nowhere else in the slot grammar ([ADR 0006](adr/0006-a-separator-is-accepted-only-where-it-is-allocated.md)); the matrix is [`datetime-test-matrix.md`](../tools/test/datetime-test-matrix.md) D12.

**Slot 1 is never absent.** Every axis unset there is the default attempt — ambient source, template's default read — which is what a bare `{{try_title}}` renders. Slots 2+ are absent when they hold nothing, and are skipped.

A slot still needs a key to produce output where its read mode requires one; a keyless slot in a key-needing mode is skipped, not an error.

**The slot count is explicit** (add/remove in the repeater), replacing the progressive-disclosure cascade that revealed slot N+1 once slot N was configured. `sep` on list-mode templates is likewise unconditional now: a list axis lives inside a slot value, and `show_if` compares whole option values, so no honest reveal predicate exists. (It used to be the `limit`/`sep` pair; the tag-level `limit` control retired in v1.17.0 — [#62](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/62).)

### Available try_ tags

| Tag name | Based on template | Per-slot field key? | Per-slot `use`? | Notes |
|---|---|---|---|---|
| `try_content` | `content` | **Yes** | **Yes** | Each slot: Content/Description, Excerpt, or ACF/Custom Field (with per-slot key when `use:key`). Slot `src:site` allowed (1.15.0): `use:key` → option rich-render; content/excerpt analogs resolve empty under site (no site content analog) |
| `try_title` | `title` | No | No | Slot `src:site` allowed (1.15.0): site name; single-result link-wrap uses the site sentinel (home URL) |
| `try_permalink` | `permalink` | No | No | Slot `src:site` allowed (1.15.0): home URL |
| `try_text` | `text` | **Yes** | **Yes** | Each slot: Title/Name or ACF/Custom Field (with per-slot key when `use:key`). Slot `src:site` allowed (1.15.0): `use:title` → site name, `use:key` → option value |
| `try_image` | `image` | **Yes** | **Yes** | Each slot: Featured Image or ACF/Custom Field (with per-slot key when `use:key`). Slot `src:site` allowed (1.15.0): `use:featured` → site logo, `use:key` → option attachment |
| `try_datetime` | `datetime` | **Yes** (a datetime read list) | **Yes** (a verb list) | Each slot carries its own whole read as `key(…)` / `use(…)`, and reads exactly as `{{datetime}}` does with it (a single, a range, a `+` join or a verb); no `key`/`use` at tag level; formatting, link wrap and fallback stay tag-level |
| `try_datetime_single` | `datetime_single` | No | No | Shared `key` across slots; hidden from the picker, still renders |
| `try_datetime_range` | `datetime_range` | No | No | Shared `startKey`/`endKey` across slots; hidden from the picker, still renders |
| `try_email` | `email` | **Yes** | No | Per-slot read: `key` (the stripped default) or the fixed read (FW-141 05). Each slot resolves an email field or a typed address → finished mailto/plain string, exactly as `{{email}}`. A legacy flat `N-key` is a key read, at render and on migration (its flat wire never had `use`). Slot `src:site` allowed (canonical contact fallback). `subject`/`noLink` chain-level |
| `try_phone` | `phone` | **Yes** | No | Per-slot read: `key` (the stripped default) or the fixed read (FW-141 05). Each slot resolves a phone field or a typed number → finished tel/plain string, as `{{phone}}`. A legacy flat `N-key` is a key read, at render and on migration. Slot `src:site` allowed. `noLink` chain-level |

---

## Shared option groups

Options common to most base tags, defined **once** here: names, labels, help text, values and conditionals. Each per-tag section below lists only its tag-specific options and links back to these groups. The control ORDER they slot into is [§Option layout & visibility](#option-layout--visibility). What the editor RENDERS for them — which component owns a group, the per-slot UI, the chain step positions, the field configuration note — is [`docs/editor-controls.md` §Source and field control mechanics](editor-controls.md#source-and-field-control-mechanics).

Option / required-option rules for deprecated N×M wrappers (e.g. `related_post_*`, `term_related_post_*`, `custom_text`, `custom_image`, `term_custom_*`) live in [`docs/deprecated-tags-options.md`](deprecated-tags-options.md), not here.

### Source group

The source selector and its conditional sub-options. Present on every base tag. In a **multislot** container (`try_*`, `{{join}}`, `{{table}}`) the source axis lives inside the folded slot value as a chain instead ([§Folded slot wire](#folded-slot-wire-multislot-containers)), so the `N-`prefixed keys below are **legacy wire** — registered through v1.16.x, still read by the renderer, never written.

| Option name | Option label | Context | Notes |
|---|---|---|---|
| `src` | Source | Base / Slot 1 | `source` avoided — GB unconditionally strips it from extraTagParams before our controls can read it |
| `N-src` | [N]: Source | Slot 2+ *(legacy wire)* | Pre-1.17.0 multislot spelling; the folded chain replaces it |

For what each `src` VALUE resolves to, see [§`src` option values](#src-option-values). For its per-slot labels and serialization mechanics, see [§Source control — per-slot UI and serialization](editor-controls.md#source-control--per-slot-ui-and-serialization).

**Source secondary, conditional options:**

| Option name | Option label | Help text | Shown when | Notes |
|---|---|---|---|---|
| `ref` | Relationship Field Key | ACF relationship or post object field key. | `src` = `ref` | ACF relationship/relational field key for the traversal step. **Required** when `src:ref` selected. |
| `srcTermIn` | ~~Get from taxonomy term?~~ *(HISTORICAL label — no control registers it)* | Field is in a taxonomy term on this source. | **No control on any tag** since v1.21.0 (FW-67) — every chain source had absorbed it, and the two families that authored it flat (`term_*`, `{{table}}`) are gone. The key is still READ wherever it is written, so unmigrated and hand-edited wire keeps rendering. | VALUE is a taxonomy slug encoding both facts: empty/unset = no term step, slug = term step on, in that taxonomy. On a read, the chain compiler appends a `terms` step for a stored slug to a chain that has none of its own, and the fold migration converts it. Authored today as a `terms` step inside the source chain — [§Source control](editor-controls.md#source-control--per-slot-ui-and-serialization). |
| `limit` | ~~Result Limit~~ *(HISTORICAL label — no control registers it)* | Maximum number of results to return. Default: 1 on flat wire, unlimited on a source chain. Enter 0 for no limit. | **No control on any tag** as of v1.17.0 ([#62](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/62)) — the key is still READ wherever it is written, so unmigrated and hand-edited wire keeps rendering. Why the control was retired rather than gated: [§Source control](editor-controls.md#source-control--per-slot-ui-and-serialization) | Placeholder `1`; not serialized when unset; **`0` (or a hand-typed `-1`) = UNLIMITED** since 1.17.0, non-numeric reads as unset — see [§List mode](#list-mode-limit--sep). Bounds the WHOLE list; a chain's per-step limits are a different quantity (per-input) and live in the source value, not in an option key — [§Chain step controls](editor-controls.md#chain-step-controls). |
| `sep` | Result Separator | Separator between results (defaults to “, “). | `srcTermIn` set, or `src` = `ref` or a fanning chain (`chain_fans`) — unlike `limit` it DOES ask `chain_fans`, because it joins printed output whatever the source spelling; unconditional on a `try_` container, where the list axis sits inside a slot value that `show_if` cannot inspect; `{{join}}`'s asks `chain_fans` of its tag source | `text`, `title`, `email`, `phone`, `datetime_single`, `datetime_range` and the `try_` list templates (`try_text`, `try_title`, `try_email`, `try_phone`), `join` |

### Field group

The field-type selector (`use`) + field key (`key`). Present on `text`, `image`, `content`. `title`/`permalink` have no field options (their datum is the analog); `email`/`phone` have no `use` enum (key-required, no analog); `datetime_*` use direct field keys (see their section). In a **multislot** container the read axis lives inside the folded slot value (`use(title)` / `key(sku)` / `use(same)`), so the `N-`prefixed keys below are **legacy wire**.

| Option name | Option label | Context | Notes |
|---|---|---|---|
| `use` | [Text/Image/Content] Field | Base / Slot 1 | |
| `N-use` | [N]: [Text/Image/Content] Field | Slot 2+ *(legacy wire)* | Pre-1.17.0 multislot spelling |

**`use` field-selector values (where applicable):**

| Applicable tags | Option name | Option label | Conditionals | Notes |
|---|---|---|---|---|
| `text`, `image`, `content` | `same` *(prepended, slot 2+)* | Same as Previous Field | Hides additional fields | Slot 2+ only, not in template. Folded spelling `use(same)` — written explicitly there, where the flat wire left it absent |
| `text`, `image`, `content`, `email`, `phone` | `key` | Meta/Option Field | Shows/enables field key | — |
| `text` | `title` | Title/Name | Disables field key | Term name if source is term; site name if `src:site` |
| `text` | `fixed` | Fixed Text | Disables field key; shows `fixed` | Reads nothing: prints the `fixed` text once per resolved source (list mode repeats it, `sep` and step limits apply). Empty when the source resolves nothing, so the fallback fires. Base `{{text}}` (FW-141 01), `{{join}}` slots (FW-141 02) and `try_text` attempts (FW-141 03), the last two folded as `fixed(…)` ([§Folded slot wire](#folded-slot-wire-multislot-containers)). On `try_text` an empty fixed attempt falls through to the next attempt like any empty read |
| `email` | `fixed` | Fixed Email | Disables field key; shows `fixed` | The fixed read on `{{email}}` (FW-141 04): the typed address, once per resolved source, finished as the tag's fallback is. `try_email` attempts take it as a slot `fixed(…)` (FW-141 05) |
| `phone` | `fixed` | Fixed Phone Number | Disables field key; shows `fixed` | The fixed read on `{{phone}}` (FW-141 04): the typed number, once per resolved source, finished as the tag's fallback is. `try_phone` attempts take it as a slot `fixed(…)` (FW-141 05) |
| `content` | `content` | Post Content/Term Description | Disables field key | Term description if source is term; **empty if `src:site`** (no site content analog) |
| `content` | `excerpt` | Post Excerpt | Disables field key | Empty under `src:site` (no site excerpt) |
| `image` | `featured` | Featured Image/Site Logo | Disables field key | Site logo (`custom_logo` theme mod) if `src:site` |

**A `key` with no `use` is the keyed read** on every tag with a read axis: `{{content key:foo}}` reads the `foo` field, exactly as `{{content use:key|key:foo}}` does. An explicit `use` naming another mode wins, and a `key` left beside it is ignored (`{{content use:excerpt|key:foo}}` renders the excerpt). An empty `use:` or `key:` counts as absent. Enforced in `bws_use_effective()` ([`registration-helpers.php`](../includes/helpers/registration-helpers.php)).

**A `fixed` with no `use` is the fixed read** the same way: `{{text fixed:Varsity}}` prints `Varsity`, and no `use` is written beside it. The editor never writes `key` and `fixed` together; a stored or hand-typed pair reads the `key`, and the editor drops the `fixed` when the tag is next opened. The same holds on `{{email}}` and `{{phone}}` (`{{email fixed:info@example.com}}`).

**`fixed` text** (`{{text}}`):

| Option name | Option type | Option label | Conditionals | Notes |
|---|---|---|---|---|
| `fixed` | `bws-format-input` | Fixed Text | `use:fixed` | The text to print. `:` and `\|` are escaped by the control (`\:` / `\|`). HTML is stripped; GB's text options (`trunc`, `case`, …) apply. Known limits, as for `format`: no `{`/`}`, no literal `\:` / `\|` |

**`key` field key:**

| Applicable tags | Option name | Option label | Context | Notes |
|---|---|---|---|---|
| `text`, `image`, `content` | `key` | Meta/Option Field Key | Base / Slot 1 | Aligns with and substitutes for GB native `key` option name generated by `supports => ['meta']`, to avoid issues with GB's filtering and set our own order. Reads post/term meta normally, or a wp_options / ACF-options value under `src:site` (the field-type prefix tracks source scope — V10). **Required** when `use:key` (or the stripped key-mode default for text/image). |
| `text`, `image`, `content` | `N-key` | [N]: Meta/Option Field Key | Slot 2+ *(legacy wire)* | Pre-1.17.0 multislot spelling; a folded slot spells it `key(sku)` |

See the [datetime options table](#datetime-options-and-control-order) for the datetime-context label and keys.

### Link wrap group

Available on `text`, `title`, `datetime_single`, `datetime_range` (base and `try_` variants). Excluded: `content`, `permalink`, `image`. (`email`/`phone` have their own `mailto:`/`tel:` link mechanism — `noLink` — NOT the `linkTo` family; see their sections.) The `link` group renders after `format` in control order, after `source` in serialization order.

| Option name | Option label | Notes |
|---|---|---|
| `linkTo` | Link To | Link-destination selector. Values enumerated below. First value `none` is the canonical token, stripped at registration per default-strip strategy. |
| `linkKey` | URL Meta/Option Field Key | Meta or option field key whose value is the URL (post/term meta, or a wp_options / ACF-options key under `src:site`). Shown when `linkTo:key`. If empty, link wrap skipped (never blocks tag output). For `try_` tags, this field is read from the entity that produced the winning slot's output — no per-slot `linkKey` — and a winning slot that fans reads it from each value's own entity, the way a base tag in list mode does. |
| `newTab` | Open in new tab | Boolean presence-flag. Shown when `linkTo` not empty. Emits `target=”_blank” rel=”noopener noreferrer”` on the anchor. |

**`linkTo` values:**

| Value | Label | Resolves to |
|---|---|---|
| `none` *(unset)* | No Link | No wrap. Canonical default, stripped at registration. |
| `permalink` | Permalink | Entity permalink (`get_permalink` / `get_term_link`); under `src:site` → `home_url()` (the site permalink-analog — there is no separate `linkTo:site`). |
| `key` | URL Meta/Option Field | URL read from the meta/option field named in `linkKey` (allowlist-gated under `src:site`). |

Link wrap is applied **after fallback resolves**. **One fallback link rule.** On every tag that takes `linkTo`, the stated fallback is linked when the tag read exactly one linkable entity: a pinned post or term, a related post or `srcTermIn` that reads one entity, no `src`, or `src:site`. It prints plain when the tag read nothing, only repeater rows, or two or more entities; a `linkTo:key` field that is empty on the entity also leaves it plain. A date/time tag that reads only `now` reads no entity, so it never links. On a `try_` tag the entities counted are every attempt's together: attempts that read different fields of one entity link the fallback to it, attempts on different sources leave it plain, an attempt that read no entity does not count, and one that read two or more makes it plain. On a base tag it is the entity the chain lands on, and in list mode each value is wrapped against its own identity (§List mode). On `try_` tags, the single `linkTo`/`linkKey`/`newTab` applies to the winning slot's entity (post or term), and per value where that slot fans.

**`email`/`phone` are the exception — their link is NOT a `linkTo` option.** They do not participate in the `linkTo`/`linkKey`/`newTab` family above (those wrap an *entity URL*). Their only link is the `mailto:`/`tel:` for the address/number itself, **default-ON** and toggled by the inverted `noLink` bare key (absent = wrap, present = plain text). Note the **opposite polarity**: `linkTo` defaults to *no* wrap, whereas `noLink` defaults to *wrapped* — because the email's/phone's own address is the only sensible link. The anchor is built directly (no class/target), not via `bws_wrap_with_link`. `newTab` does not apply to `mailto:` (opening a mail client does not navigate). See [§Email tag](#email-tag) / [§Phone tag](#phone-tag).

### Fallback group

The `fallback` option (the `fallback` group — global, last in both control and serialization order).

| Applicable tags | Option type | Notes |
|---|---|---|
| `text`, `content`, `title`, `datetime_single`, `datetime_range` | Text field | |
| `image` | Media library selector → `media,<ID>` (see `custom-image-controls.md`) | The stored value is `media,<ID>`, the one shape the picker writes and the only one authored by hand. A bare attachment ID (what the picker wrote through 1.21) and a URL (before 1.7.3) still render, forever, and the picker opens an old tag with its image shown. A `media,` value that is not `media,<digits>` reads nothing and is not retried as a URL. The `post,<ID>` form and a chain are not accepted in the fallback. A `media,<ID>` fallback naming a non-image attachment reads that attachment itself and never its thumbnail (the thumbnail read belongs to the media ROOT only): `as:id` prints the attachment's own id, and a mode that needs image data prints nothing for a file with none (measured 2026-12-01 on the audio fixtures: `as:id` the audio's own id; `as:url`, `as:title` and `as:caption` empty; `as:alt` the single-space alt pad). The reader is `bws_media_fallback_id()`'s PHPDoc. The editor preview names the attachment, its title else `Media #<ID>`. The Migration Tool rewrites a bare ID, and a URL that resolves to a media-library file, to `media,<ID>` on `{{image}}` and `{{try_image}}` (`bws_migrate_image_fallback_to_media()`); a URL that names no attachment is left whole and listed in the scan as skipped, since the tag is unchanged. |
| `email` | Text field → a fallback **email address** | Validated with `is_email()` + wrapped like a real address (not arbitrary text). Fires only when no valid address resolves. |
| `phone` | Text field → a fallback **phone number** | Normalized + wrapped like a real number (length-gated, not arbitrary text). Fires only when no valid number resolves. |
| `permalink` | TBD — can be text field initially | Add page/post selector? |

---

## `text`

Reads a text field (ACF/meta) or the source's **title/name** analog (`use:title`). Cross-source, link-wrappable, list-mode capable. GB type `'cross-source'`; picker title `'Text (meta/option fields, titles/names, fixed input)'`.

**Tag-specific options:** none beyond the shared groups — `text` is the canonical user of [Source](#source-group) + [Field](#field-group) + [Link wrap](#link-wrap-group) + [Fallback](#fallback-group). `use` values: `key` (default, key-mode — **`key` required**), `title` (the analog) or `fixed` (the author's text — **`fixed` required**).

**`key` names one field.** A datetime-shaped value pasted onto `{{text}}` degrades instead of rendering nothing: `key:a;b` (two reads) prints the first field's value only, `key:a+b` (a field joined to another) prints the first operand only, and the editor preview warns about what was ignored ([editor-tag-previews.md](editor-tag-previews.md#text-read-warnings)). Ranges are `{{datetime}}`'s and composing two fields is `{{join}}`'s.

**Control order** (`source → link → fallback` — no `format` group on `text`):
- **`source`:** `[source options]` → `use` (`key` (unset default in single-slot tags); `title`; `fixed`) → `key` (shown when `use` unset [in single-slot tags] or `use:key`) → `fixed` (shown when `use:fixed`)
- **`link`:** `linkTo` → `linkKey` (shown when `linkTo:key`) → `newTab` (shown when `linkTo` not empty)
- **`fallback`:** `fallback`

---

## `content`

Long-form prose: post content / term description (the analog), an excerpt, or a keyed field. Single-result (not list-mode); **not** link-wrappable (may already contain links). GB type `'cross-source'`; picker title `'Content (posts/terms, excerpts, meta/option fields, bios)'`.

**Tag-specific options:** `use` values are `content` (default analog — post content / term description; **empty under `src:site`**), `excerpt` (post excerpt; empty under `src:site`), or `key` (**`key` required**). Uses [Source](#source-group) + [Field](#field-group) + [Fallback](#fallback-group); no [Link wrap](#link-wrap-group).

**Control order:** `[source options]` → `use` (`content` (unset default in single-slot tags); `excerpt`; `key`) → `key` (shown when `use:key`) → `fallback`

---

## `title`

The source's title/name analog — post title / term name / site name. Zero options aside from link-wrap; shares its pipeline with `text use:title`. Cross-source, link-wrappable, list-mode capable. GB type `'cross-source'`; picker title `'Title/Name (posts, terms, users, archives, site)'`.

**Tag-specific options:** none — no [Field group](#field-group) (the datum is always the analog, no `use`/`key`). Uses [Source](#source-group) + [Link wrap](#link-wrap-group) + [Fallback](#fallback-group).

**Control order** (`source → link → fallback` — no `format` group on `title`):
- **`source`:** `[source options]`
- **`link`:** `linkTo` → `linkKey` (shown when `linkTo:key`) → `newTab` (shown when `linkTo` not empty)
- **`fallback`:** `fallback`

---

## `permalink`

The source's URL analog — post URL / term URL / site `home_url()`. Output is already a URL, so it is **not** link-wrappable and has no field options. Single-result. GB type `'cross-source'`; picker title `'Permalink (posts, terms, site)'`.

**Tag-specific options:** none — no [Field group](#field-group), no [Link wrap group](#link-wrap-group). Uses [Source](#source-group) + [Fallback](#fallback-group) (fallback is TBD — see [Fallback group](#fallback-group)).

**Control order:** `[source options]` → `fallback`

---

## `image`

A media field: the source's **featured image / site logo** analog (`use:featured`) or a keyed image field. Returns a URL, alt text, caption, or attachment ID per `as`. URL output is nonsensical to wrap, so **no** link-wrap; image-linking deferred. Single-result. GB type `'cross-source'`; picker title `'Image (meta/option fields, featured image, site logo, media)'`.

**The media item read.** Under a `media,<ID>` root the item IS the read: `use` and `key` are ignored (a hand-written one changes nothing; the editor hides the group, on the tag and in each slot, and strips the stored pair when the root switches to media: see [`editor-controls.md`](editor-controls.md)), and `as` picks the datum of the image the item stands for. An image attachment is that image. A non-image attachment (audio and video can carry a thumbnail) renders its own thumbnail, `as` reading the thumbnail's datum. An item with no image, or a mode with nothing to say (`as:alt` on an image with no alt text), shows the stated fallback. `as:title` is the image's media title, as it is on every other image read. `src:post,<attachment ID>` and `refs` to attachments keep the featured-image read. Measured on the testbed 2026-12-01 ([`media-root-test-matrix.md`](../tools/test/media-root-test-matrix.md) §MR2): audio with a thumbnail renders that thumbnail (`as:id` its id, `as:url`, `as:alt`, `as:title` and `as:caption` its datum), and audio without one and a PDF render nothing of their own, so the stated fallback shows (with none stated, `as:id` and `as:url` print empty and `as:alt` prints the single-space alt pad). With a stated fallback, a PDF or thumbnail-less audio reads the fallback's caption for `as:caption` and the fallback's title for `as:title`; with none, both print empty. A PDF's generated page previews live in attachment metadata, not `_thumbnail_id`, and the fixture PDF is a stub with none, so a real PDF with generated previews was not measured. In a `try_image` slot the same holds at every position: a slot rooted at `media` reads the item whatever `use` it states, carries or borrows with `use(same)`, and the per-slot key gate does not skip it for want of a key. It states no carry-over of its own, so the slots around it carry over as before (this narrows the implicit-in-slot rule above for media-rooted slots; rows MR5 in [`media-root-test-matrix.md`](../tools/test/media-root-test-matrix.md)).

**Tag-specific options:**

Control order `source → format → fallback` (no `link` group on `image`; `format` = the folded `as`+`size` composite). As of v1.16.0 the `bws-as-size` composite renders the return-mode dropdown and (under `url` only) a size dropdown as one control in the format group — GB's native image-size control is gone, so the whole format group is now under the plugin's control ordering.

| # | Group | Option label | Option name | Notes |
|---|---|---|---|---|
| 1 | source | | `[source options]` | [Source group](#source-group); no `sep` for image (and no tag-level `limit` control on any of them since v1.17.0) |
| 2 | source | | `use` | `key` (unset default in single-slot tags); `featured` — `featured` disabled for term-context entities unless `src` = `ref`; under `src:site` `use:featured` = logo |
| 3 | source | | `key` | shown when `use` unset [in single-slot tags] or `use:key` — **`key` required** in key-mode |
| 4 | format | Return As | `as` | folded return-mode + size (`bws-as-size` composite): `url,<size>` / `id` / `alt` / `title` / `caption`. Size sub-slot shown/serialized only under `url`. **Always serialized** (see [§`as` serialization opt-out + `as`+`size` fold](#as-serialization-opt-out--assize-fold-image-try_image)) |
| — | format | Image Size | *(sub-slot of `as`)* | Rendered by the same composite under Return As when it is `url`; folds into the `as` value (`as:url,medium`). Not a separate option key as of v1.16.0. |
| 6 | fallback | | `[fallback option]` | media picker → `media,<ID>` (a bare image ID or a URL still reads); see [Fallback group](#fallback-group) + `custom-image-controls.md` |

---

## `datetime`

One tag for a single date and time and for a range, registered at `datetime_single`'s place in the base-tag order (FW-81). Link-wrappable, per item in [list mode](#list-mode-limit--sep). GB type `'cross-source'`. Its picker title is `'Format Date/Time (meta/option fields, post dates, current time)'`. The old four tags (`datetime_single`, `datetime_range` and their `try_` forms) are deprecated: hidden from the picker with GB's `visibility => false`, still registered and rendering, and a `type:'tag'` migration entry stamped `deprecated` names `datetime` or `try_datetime` as each one's replacement. The old pair stays documented in [§`datetime_single` and `datetime_range`](#datetime_single-and-datetime_range-deprecated), and the options of all three tags are in one table, [§Datetime options and control order](#datetime-options-and-control-order).

**The mode is never stated.** The `key` option holds the reads: a `;` separates reads, so one entry is a single value and two are a range, and a `+` joins at most two operands inside one entry, a primary field (date, datetime or time) and an optional time field. A third operand is ignored. An empty entry is still a read, an empty one, so `key:a;` is a range with no end. A time-only entry in the end position inherits the start's date. No `key`, or a blank one, is a read-less tag and shows its fallback.

| Wire | Reads |
|---|---|
| `key:event_datetime` | single |
| `key:event_date+start_time` | single, a date field and a time field |
| `key:event_date+start_time;end_time` | range, a time-only end taking the start's date |
| `key:start_dt;end_dt` | range, two datetimes |
| `use:published` | single, the post's published date |
| `use:modified` | single, the post's modified date |
| `use:now` | single, the current date and time |
| `use:key;now\|key:event_date+start_time` | range, from a field until now |
| `use:now;key\|key:end_date` | range, from now until a field |

The old six field options (`key`, `timeKey`, `startKey`, `startTimeKey`, `endKey`, `endTimeKey`) are not registered on this tag. `bws_normalize_datetime_options()` is still the only place any of them, or `key`, is parsed, so the old tags and the merged tag hand the cores the same fields for the same reads; passing `null` for its `$range` argument is what lets the merged tag's mode come from the reads. Its other options are the old tags' union, in the order [the table](#datetime-options-and-control-order) gives. `rangeSep` is hidden until a read has an end, and on `try_datetime` until any slot's read does; a stored `rangeSep` is kept while hidden. The editor predicates are `reads_range` and `slots_range` in `editor-conditional-options.js`, pinned by `editor-filter-chain-test.js`. `key` is the read control (`bws-datetime-reads`, [mechanism](editor-controls.md#datetime-read-control)); `use` is written by that same control, one entry per read, and its own select is hidden in the editor.

**`use` adds the verbs `now`, `published` and `modified`** (FW-81). With no verb, `use` is absent and `key` alone holds every read. With a verb, `use` is the full ordered list, `key` included, because position is what tells `use:key;now` (from a field until now) from `use:now;key` (from now until a field): each `key` in it takes the next `;` entry of `key:`, and a verb takes none. A `use` made only of `key` (`key;key`, `key`) is the stripped default and reads exactly as no `use` at all. A verb read is a moment with no field behind it: `now` is the current date and time, and `published` and `modified` are a post's own dates, shown as dates with no time of day. A verb takes the time display of the field beside it, so `now` against a date-only field stays a date. `published` and `modified` read only from a post source; on a term, the site, or a repeater row they are an empty read and take the fallback, and `now` reads on any source. An absent `use` reads no verb, so a keyless tag still shows its fallback.

A `use` and `key:` that disagree degrade without breaking the page. A `key` in `use` with no entry left is an empty read, which reads nothing as a start and prints the start alone as an end (as `key:a;` does). A surplus `key:` entry is ignored, and a name in `use` that is neither `key` nor a verb is dropped. The two old tags have no `use` and ignore one. The editor preview warns about a missing or a surplus entry when the tag reads empty, as [`editor-tag-previews.md`](editor-tag-previews.md#datetime-read-warnings) lists, and the read control names a surplus entry or an ignored third field in the tag's settings whatever the tag reads ([mechanism](editor-controls.md#datetime-read-control)).

**The time half of a read is one display, for all three tags.** A read prints as a time when `as:time` is set or its start has no date (a time-only field), through one function that both cores call, so a single value and a one-ended range print the same bytes. It never prints a time the value does not have (a date-only field has none to show), midnight follows `showMidnight`, a custom `format` is honored on a time-only field, and no label text ("Start time:" and the like) is ever printed; a range with no start reads nothing and takes the fallback. What decides the style of the time is stated once, at `bws_resolve_time_only_format()`, and each case is pinned by [`datetime-test-matrix.md`](../tools/test/datetime-test-matrix.md) D10.

**Source and fields.** Under `src:site` the field keys read ACF options-page date fields. On a taxonomy archive a bare tag reads the ambient **term's** date field (1.15.0, FW-3a — same current-entity rule as text/title; previously post-only, honest-empty there). Uses [Source](#source-group) + `sep` + [Link wrap](#link-wrap-group) + [Fallback](#fallback-group).

### Datetime options and control order

Numbers are the panel position per tag, and `—` marks an option the tag does not register. The three tags differ in their field options: `datetime` has the one `key` read control, and the old pair also registers the field options of [§`datetime_single` and `datetime_range`](#datetime_single-and-datetime_range-deprecated).

<!-- Option labels in this table match the code, which is what the editor shows. Drift between them was resolved toward the code on the maintainer's decision, 2026-12-02. -->

| Group | Option label | Option name | `datetime` | `datetime_single` | `datetime_range` | Values/Notes |
|---|---|---|---|---|---|---|
| source | | `[source options]` | 1 | 1 | 1 | `src` / `srcTermIn` / `ref` |
| source | Result Separator | `sep` | 2 | 2 | 2 | between results, default `, `; on `datetime` and `datetime_range` it joins **whole ranges** (`rangeSep` stays intra-range) |
| source | (hidden in the editor) | `use` | 3 | — | — | the verbs `now`, `published`, `modified`; written by the `key` read control, one entry per read. The old pair has no `use` and ignores one |
| source | Date/Time Field Key | `key` | 4 | 3 | 3 | the read control (`bws-datetime-reads`). On `datetime` it holds every read. On the old pair it is the same control in the place the plain field picker held, with the tag's family fixed (`datetime_single` reads one field, `datetime_range` a range); the old field options in the rows below stay registered beside it, because GenerateBlocks hands them to the modal from the stored tag, and the control's mount rewrite turns them into `key` (rule: `bws_datetime_legacy_reads_rewrite()`) |
| source | Time Field Key (optional) | `timeKey` | — | 4 | — | separate time field |
| source | Start Date/Time Field Key | `startKey` | — | — | 4 | |
| source | Start Time Field Key (optional) | `startTimeKey` | — | — | 5 | |
| source | End Date/Time Field Key | `endKey` | — | — | 6 | |
| source | End Time Field Key (optional) | `endTimeKey` | — | — | 7 | |
| format | Return As | `as` | 5 | 5 | 8 | Date and Time (the empty value, nothing stored); `date`; `time`; the default shows whichever parts the field holds (its help says so), and the empty Format field's placeholder shows the style for the chosen value |
| format | Show current year | `showCurrentYear` | 6 | 6 | 9 | checkbox, false by default; grayed out when Return As is Time Only |
| format | Show time at midnight | `showMidnight` | 7 | 7 | 10 | checkbox, false by default; grayed out when Return As is Date Only |
| format | Date/Time Separator | `timeSep` | 8 | 8 | 11 | grayed out (disabled, not hidden) when Return As is Date Only or Time Only; on `datetime_single` also while `format` is set. Joins the date to the time of a same-day range and of a read from separate fields. Printed as typed: letters are never read as date codes, and a backslash prints as a backslash |
| format | Range Separator | `rangeSep` | 9 | — | 12 | separator between start and end values within one result. always shown on `datetime_range`; on `datetime` and `try_datetime` it is hidden (not grayed) until a read has an end, because it is visible at default options only once something else is added |
| format | Format | `format` | 10 | 9 | 13 | PHP format string; empty = auto, which is the field's own return format, except that a field returning a Unix timestamp or a full ISO 8601 or RFC 2822 date-time string displays in the site's WordPress date and time settings. To print a letter as text, put a backslash before it: `\a\t` prints "at", and it survives Return As, the year and the midnight rules (text touching a dropped part goes with it) |
| link | Link To | `linkTo` | 11 | 10 | 14 | `permalink`; `key`; unset = no link |
| link | URL Meta/Option Field Key | `linkKey` | 12 | 11 | 15 | shown when `linkTo:key` |
| link | Open in new tab | `newTab` | 13 | 12 | 16 | checkbox; shown when `linkTo` not empty |
| fallback | | `[fallback option]` | 14 | 13 | 17 | |

**Design rationale:** Canonical control order `source → format → link → fallback`. Source selector + list-mode `sep` + per-slot field keys (`src`/`srcTermIn`/`ref` → `sep` → `key`/`startKey`/…) lead — the author picks *what to read* first. `sep` precedes the field keys (list length is a source property, not a field one). **No tag-level `limit` control** since v1.17.0 ([#62](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/62)) — these tags author their source as a chain, so a limit rides the fanning step; a stored `limit` is still read (see [§List mode](#list-mode-limit--sep)). Global formatting follows (`as`, then the two toggles `showCurrentYear` and `showMidnight` that act on what Return As selects, then the two separators `timeSep` and `rangeSep`, then `format` last, the style string the controls above act on). Link cluster, then `fallback`, close. **NB the serialization order differs** (`format → source → link → fallback` — format lifts to front for copy-visibility); the reorder normalizer reconciles the two (built v1.16.0, FW-52).

## `datetime_single` and `datetime_range` (deprecated)

Deprecated in favor of [`datetime`](#datetime) (FW-81): hidden from the picker, still registered and rendering, and still what a stored `{{datetime_single}}` or `{{datetime_range}}` reads through. The pair stays here for those stored tags, and the Migration Tool rewrites them (the lifecycle is stated under `datetime`). Their options are in [the shared table](#datetime-options-and-control-order).

Format a date/datetime/time field (`datetime_single`) or a start–end **composite string** (`datetime_range`). List mode on `srcTermIn` / `src:ref` (shipped with [#30](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/30) — see [§List mode](#list-mode-limit--sep)). Link-wrappable, per item in list mode. GB types `'cross-source'`; registered titles `'Date/Time'` / `'Date/Time Range'`.

**Required:** `datetime_single` needs `key`; `datetime_range` needs `startKey` (`endKey` optional). Options: [the shared table](#datetime-options-and-control-order), columns for these two tags.

---

## Email tag

`{{email}}` (1.9.0) outputs a stored email address, by default wrapped in a `mailto:` link. It is a first-class base tag — registered unconditionally, cross-source like `text` — living in `includes/tags/email-tags.php`.

**Source / field read.** The address is read from a meta/option field via the shared source-resolution pipeline (`bws_resolve_field_values`, the L1/L2 seam email/phone both consume — unified in 1.11.0), so it works in every source: `src:site` → wp_options / ACF-options (allowlist-gated via `bws_site_read_option`, dot-path supported); `src:current`/unset → post/term meta; `src:ref` / `srcTermIn` → traversed-entity meta (list mode). Email has no intrinsic analog, so its `use` enum offers only the keyed read (`key`, the default; `key` is required there, in every source) and the **fixed read** (`fixed`, FW-141): an address the author types, shown once per resolved source and finished exactly as the fallback is. (A future `use:author` / `use:admin` enum is additive and gated by the [qualifying test](#qualifying-test-for-new-use-values).)

**`mailto:` wrap (default-ON) + `noLink`.** The address is wrapped in `<a href="mailto:…">` UNLESS the `noLink` bare key is present (`noLink` = plain text). This is an **inverted bare-key boolean**: absence = wrap, present = off. Modeled this way because GB's serializer drops `false`, so "default-on, serialize-when-off" is only reachable via an inverted-name presence flag (same pattern as `showCurrentYear` / `showMidnight`). The anchor is built directly (minimal, no class/target) — it does NOT use the `linkTo` / `bws_wrap_with_link` entity-link machinery (those are for entity URLs; email's link is the address itself). WP emits no standard class on mailto anchors — target them via `a[href^="mailto:"]` in CSS.

**`subject` — two-layer encoding.** Optional `subject` for the `mailto:?subject=` query, entered via the `bws-format-input` control. Two distinct encoding layers with different owners: (1) the control escapes `:` / `|` so the value survives GB's `parseTag`; GB's server-side `parse_options()` then **unescapes** before the callback. (2) the callback `rawurlencode()`s the (already-clean) subject into the query — its only render step. The callback does NOT unescape (GB already did). `subject` is hidden when `noLink` is set (no query to carry it).

**Obfuscation (anti-harvest).** Addresses are run through `antispambot()` on BOTH display text and the `mailto:` href local-part, controlled by the global **Settings → Tag Extensions → Email → "Obfuscate email addresses"** toggle (default ON; WP-parity — disable for a clean `mailto:` href, e.g. analytics). `antispambot()` output is already entity-encoded and is emitted raw (never re-`esc_html`'d, which would double-encode).

**Validation + fallback.** The resolved value is validated with `is_email()` on the raw string — only a valid address is ever wrapped. Invalid (incl. empty) → the `fallback` option, which is itself a **fallback email address** (validated, wrapped like a real address — like `{{image}}`'s fallback = attachment ID, not text). In list mode, only `is_email()`-valid addresses are kept and wrapped individually; the fallback fires ONLY when zero valid addresses resolve (whole-result-empty), and if it too is invalid the tag returns empty.

**`visibility` gate.** `{{email}}` registers with native GB `visibility` `tagName NOT_IN ['a','button','img','picture']` — mirroring GB core's own `term_list`. The default-ON `<a>` wrap makes the tag invalid inside anchor/button (nested interactive markup) or img/picture (text in a void/replaced element), so it is hidden in the selector on those elements. This is the plugin's first native `visibility` use (see [`gb-constraints.md` §visibility](gb-constraints.md)). Wrap-capable text/title/datetime tags get an `img`/`picture`-only gate later ([#31](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/31)). `try_email`/`try_phone` ([#32](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/32)) thread this same `visibility` gate (and a runtime media-block backstop, since a media block's empty `tagName` slips the native gate — see [`gb-constraints.md` §visibility](gb-constraints.md)).

**Options:**

| Option | Type / control | Label | Shown when | Notes |
|---|---|---|---|---|
| `src` | `bws-src-chain` | Source | always | The source CHAIN: a root (`current` / `site` / a registry source) plus ordered fanning steps, each with its own optional limit. Absorbs the flat `ref` / `srcTermIn` controls, which are no longer registered (v1.17.0) though a stored value still reads and shows as a step. |
| `sep` | text | Result Separator | `srcTermIn` set, `src:ref`, or a fanning chain | List-mode join; default `, `. |
| `use` | select | Email Field | always | Stripped default `key` (Meta/Option Field); `fixed` (Fixed Email) shows `fixed` and hides `key`. |
| `key` | `bws-field-combo` | Meta/Option Field Key | not `use:fixed` | **Required** — email field key. wp_options / ACF-options (dot-path) under `src:site`; post/term meta otherwise. |
| `fixed` | `bws-format-input` | Fixed Email | `use:fixed` | The address to show, once per resolved source. Validated, obfuscated, `mailto:`-wrapped with `subject` exactly as a stored address (and as `fallback`); an invalid entry is empty, so `fallback` fires. Also empty when the source resolves nothing. |
| `subject` | `bws-format-input` | Subject | `noLink` empty | Optional `mailto:?subject=`; escaped editor-side, `rawurlencode`d at render (see two-layer encoding above). |
| `noLink` | checkbox (bare key) | Disable email link (plain text) | always | Inverted presence flag: absent = mailto wrap (default), present = plain text. |
| `fallback` | text | Fallback Email | always | A fallback **email address** (validated, wrapped). Fires only when no valid address resolves. |

No tag-level `limit` control since v1.17.0 ([#62](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/62)): the source is a chain, so a limit rides the fanning step that it bounds. A stored `limit` still bounds the list — see [§List mode](#list-mode-limit--sep).

Plus the global **Settings → Tag Extensions → Email → "Obfuscate email addresses"** toggle (default ON) — not a per-tag option; gates `antispambot()` for all `{{email}}` output.

**Wire-format examples:**

```
{{email src:site|key:org_email}}                      → <a href="mailto:VALUE">VALUE</a>   (default wrap)
{{email src:site|key:org_email|noLink}}               → VALUE                                (plain)
{{email src:site|key:org_email|subject:Hello there}}  → <a href="mailto:VALUE?subject=Hello%20there">VALUE</a>
{{email key:contact_email}}                           → post/term meta email, wrapped
{{email fixed:info@example.com}}                      → <a href="mailto:info@example.com">info@example.com</a>   (fixed read, once per resolved source)
```

---

## Phone tag

`{{phone}}` (1.10.0) outputs a stored phone number, by default wrapped in a `tel:` link. It is a first-class base tag — registered unconditionally, cross-source like `text`/`email` — living in `includes/tags/phone-tags.php`.

**Source / field read.** The number is read from a meta/option field via the shared source-resolution pipeline (`bws_resolve_field_values`, the L1/L2 seam email/phone both consume — formerly a per-tag clone, unified in 1.11.0), so it works in every source: `src:site` → wp_options / ACF-options; `src:current`/unset → post/term meta; `src:ref` / `srcTermIn` → traversed-entity meta (list mode). Phone has no intrinsic analog, so its `use` enum offers only the keyed read (`key`, the default; `key` is required there, in every source) and the **fixed read** (`fixed`, FW-141): a number the author types, shown once per resolved source and finished exactly as the fallback is.

**`tel:` href rebuild — author separators preserved (model C).** Unlike `email` (href = address verbatim), the `tel:` href is rebuilt from the stored value into a canonical dial value by `bws_phone_normalize_tel()`. The key rule: **hyphens in the href appear ONLY where the author wrote a separator.** `(987) 654-3210` → `tel:+1-987-654-3210`; bare `9876543210` → `tel:+19876543210` (no fabricated grouping — segmentation is unknowable from raw digits without locale rules, so it is never guessed). No libphonenumber dependency. The **display** text stays the stored value verbatim (`esc_html`); display and href may differ. (Display-side reformatting is a planned follow-up.)

**Country code — 2-tier.** Resolution, first match wins: (1) an **in-field international prefix** (`+…` or `00…`, the latter rewritten to `+`) wins and is used as-is; (2) otherwise the global **Settings → Tag Extensions → Phone → "Default country code"** (digits only, empty default) is prepended. With no country code and no in-field prefix, a **national `tel:`** link (no `+`) is emitted (single-country sites still dial). A leading national **trunk `0`** is stripped when a country code is applied (UK `07911…` → `+44-7911…`); the national-fallback case keeps the `0`. *Per-tag `cc:` is intentionally out of scope* — see [§Phone deferred](#phone-deferred).

**Strip-leading-CC (optional, global, default OFF).** **Settings → Tag Extensions → Phone → "Strip a leading country code matching the default"** guards numbers stored *with* a country code but *without* a `+` (e.g. US `1-800-555-1212` with default country code `1`) from a doubled prefix. It strips a single leading run **only when it exactly matches the configured global country code** and ≥7 digits remain. Matches the global code only (the reason per-tag `cc:` is deferred: an arbitrary per-tag country has no equivalent safety proof).

**`tel:` wrap (default-ON) + `noLink`.** Wrapped in `<a href="tel:…">` UNLESS the `noLink` bare key is present — same **inverted bare-key boolean** as `email`. The anchor is built directly (minimal, no class/target), NOT via the `linkTo` / `bws_wrap_with_link` entity-link machinery.

**Validation + fallback.** Validity is a loose **length gate**: the final assembled digit count (country code + national, post-strip) must be **7–15** (E.164 max 15). A number that fails is **skipped** (strict — never rendered as plain text; lenient passthrough is a [deferred](#phone-deferred) option). In list mode each valid number is wrapped individually and joined by `sep`; the `fallback` (itself a **fallback phone number**, normalized the same way) fires only when zero valid numbers resolve, then returns empty if it too is invalid. Inline extension junk (`x99` / `ext 99`) is severed and ignored (the raw stored value is preserved for a [future extension feature](#phone-deferred)).

**Security (`VP-href-safe`).** The `tel:` href is digits + boundary hyphens **by construction** — groups are digit-runs only and every non-digit is a discarded separator, so no raw field text reaches the href (`esc_attr` is defense-in-depth). The display side carries raw field text, defended by `esc_html`.

**`visibility` gate.** Registers with native GB `visibility` `tagName NOT_IN ['a','button','img','picture']`, mirroring `email` and GB core `term_list` — the default-ON `<a>` wrap is invalid inside anchor/button or img/picture.

**Options:**

| Option | Type / control | Label | Shown when | Notes |
|---|---|---|---|---|
| `src` | `bws-src-chain` | Source | always | The source CHAIN: a root (`current` / `site` / a registry source) plus ordered fanning steps, each with its own optional limit. Absorbs the flat `ref` / `srcTermIn` controls, which are no longer registered (v1.17.0) though a stored value still reads and shows as a step. |
| `sep` | text | Result Separator | `srcTermIn` set, `src:ref`, or a fanning chain | List-mode join; default `, `. |
| `use` | select | Phone Number Field | always | Stripped default `key` (Meta/Option Field); `fixed` (Fixed Phone Number) shows `fixed` and hides `key`. |
| `key` | `bws-field-combo` | Meta/Option Field Key | not `use:fixed` | **Required** — phone field key. wp_options / ACF-options (dot-path) under `src:site`; post/term meta otherwise. |
| `fixed` | `bws-format-input` | Fixed Phone Number | `use:fixed` | The number to show, once per resolved source. Normalized, given the country code and `tel:`-wrapped exactly as a stored number (and as `fallback`); an entry that will not normalize is empty, so `fallback` fires. Also empty when the source resolves nothing. |
| `noLink` | checkbox (bare key) | Disable phone link (plain text) | always | Inverted presence flag: absent = tel wrap (default), present = plain text. |
| `fallback` | text | Fallback Phone Number | always | A fallback **phone number** (normalized, wrapped). Fires only when no valid number resolves. |

No tag-level `limit` control since v1.17.0 ([#62](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/62)): the source is a chain, so a limit rides the fanning step that it bounds. A stored `limit` still bounds the list — see [§List mode](#list-mode-limit--sep).

Plus two global **Settings → Tag Extensions → Phone** options (not per-tag): **Default country code** (digits, empty default) and **Strip a leading country code matching the default** (default OFF).

**Wire-format examples:**

```
{{phone src:site|key:org_phone}}   field "(987) 654-3210"  → <a href="tel:+1-987-654-3210">(987) 654-3210</a>  (CC 1, author groups)
{{phone key:mobile}}               field "07911 123456"     → <a href="tel:+44-7911-123456">07911 123456</a>     (CC 44, trunk 0 stripped)
{{phone key:mobile|noLink}}        field "07911 123456"     → 07911 123456                                        (plain)
{{phone key:phone}}                field "9876543210" no CC → <a href="tel:9876543210">9876543210</a>             (national, no hyphens)
{{phone key:us}}    field "1-800-555-1212" CC 1, strip ON   → <a href="tel:+1-800-555-1212">1-800-555-1212</a>    (leading CC stripped)
{{phone fixed:555-867-5309}}                          CC 1 → <a href="tel:+1-555-867-5309">555-867-5309</a>           (fixed read, once per resolved source)
```

**Tests.** Normalization (`bws_phone_normalize_tel` + sub-helpers) is pinned by a standalone, WP-free harness: `php tools/test/phone-normalize-test.php` (run on any change to normalize/trunk-strip/length-gate/strip-CC). End-to-end source/list/render/settings coverage is the standing manual matrix [`tools/test/phone-test-matrix.md`](../tools/test/phone-test-matrix.md), which carries its own re-run trigger. The email tag's fixed-read rows are [`tools/test/email-test-matrix.md`](../tools/test/email-test-matrix.md).

---

## Call tag

`{{call}}` (1.12.0) runs an allowlisted, site-defined PHP function and outputs its return string. It is **NOT a base tag** — it is a structural outlier living in `includes/tags/fn-tags.php` (GB type `'post'`, not `'cross-source'`). It exists for display values too conditional for base tags to assemble (a function that branches on a term name, formats a score, looks up an indicator from a table). Rather than rig a fragile multi-tag composition, `{{call}}` hands the work to one PHP function.

**A fourth structural position.** Beyond base / modifier / join-absorber, `{{call}}` reuses **L1 post-resolution ONLY** — it binds the loop-correct post entity via `bws_resolve_post_by_source`, then **delegates to an opaque PHP function**. There is no L2 resolve-field, no L2b fetch, no L3 assemble; no resolved field, no field value. The output is opaque to the read pipeline: a single string, no list mode, no composite, no analog. It sits outside the try_ transparency / list-mode destination model.

**Post-context-only — a stated design non-goal, not a gap.** The source menu offers **Current Context** + **Posts in Reference/Relational Field** ONLY; both resolve to a post id, exactly what a `$post_id`-contract function consumes. `src:site` (a wp_options namespace) and `srcTermIn` (terms) are deliberately **not offered** — neither is a post id, a `$post_id` function cannot consume them, and they add no post-binding affordance (the [qualifying test](#qualifying-test-for-new-use-values) applied at the source level). A future reader must not "fix" this by adding term/site sources: the post binding is the entire purpose. The GB type is `'post'` precisely because `{{call}}` has none of the term/site/media/taxonomy editor features `'cross-source'` implies.

**Known limit — repeater rows.** `bws_resolve_post_by_source` resolves a post id. A query loop standing on a POST (relationship / post-object) resolves and is the driver. A repeater row has no post behind it, so `src:current` returns false; there is no post to bind, and the `$post_id` function contract cannot consume a bag of row fields. Passing current-repeater-row fields into a function needs a different fn contract + a new src mode — a separate, deferred design, not a bug.

**Allowlist — code, not the database.** The source of truth is the `bws_fn_passthrough_functions` filter (default empty). Register either way: the raw filter (power users / bulk), or the `bws_register_call_function( 'my_fn', $meta = [] )` helper (runs the gate at registration and fails fast via `_doing_it_wrong`). Storage is associative from v1 (`[ 'my_fn' => [] ]`); bare-string filter entries are normalized to that shape on read; re-registering a name overwrites its meta (last-write-wins, so a richer v2 meta update sticks). `$meta` is stored but unused in v1 (pretty labels / `post_id_arg` are future). The trust boundary is **file/code access only** — no DB-write widening — so `{{call}}` grants editors no capability a developer didn't already hold in PHP. It is a routing convenience, not privilege escalation.

**Register on `init` (any priority).** `bws_register_call_function()` is defined at plugin load (a top-level `require`, before `init`), so an `init` callback can call it at any priority without a "Call to undefined function" fatal — including the default priority 10, which is earlier than the plugin's own init:20 tag pass. The editor `fn:` dropdown is built from the allowlist during that init:20 pass (GB snapshots a tag's option list at registration), so a function registered on init *before* :20 (default 10 included) appears in the dropdown; one registered at a *later* hook still **resolves at render** (the callback re-reads the live allowlist) but won't appear in the dropdown until the next pass. The read-only admin mirror reads the live allowlist and so always shows a late-registered function, making it the escape hatch for an "it runs but isn't pickable" case.

**Security gate — security-only, NOT a contract check.** Every candidate clears two checks at registration AND defensively at resolve: (1) `function_exists`; (2) `ReflectionFunction::isInternal() === false` — the hard gate, which blocks every PHP builtin (`system` / `exec` / `unlink` / eval-likes), reducing the surface to site-defined functions.

**What "built-in" means here (`isInternal`).** `isInternal()` is true ONLY for functions compiled into the PHP runtime itself or a loaded C extension (the standard library: `strlen`, `array_map`, `system`, `file_get_contents`, …). It is **false for all userland PHP** — functions defined in `.php` source at runtime. So **WordPress core functions (`get_the_title`, `get_post_meta`, `wp_kses`, …), plugin/theme functions, and your own `{{call}}` functions all PASS the gate** — they are userland, not built-ins. The gate's sole job is to keep a raw C-level primitive (a shell/eval/filesystem call) off the allowlist; it does not, and is not meant to, judge WordPress or site code. (Allowlisting `get_the_title` directly would pass the gate but is pointless — `{{title}}` already covers it; the gate is a safety floor, not a usefulness filter.)

There is **no machine contract check**: site functions are untyped, so reflection cannot tell `my_result($post_id)` from `my_format($date_format)`. **post_id-first is a developer convention** upheld when allowlisting (the same act as vouching the function is safe to call), never machine-verified; a mis-signatured function mis-receives the post id, which is the file-access developer's responsibility.

**Argument.** post_id is **always position 0** (hardcoded). The optional single **Argument** is passed as position 1 only when non-empty (sanitized with `sanitize_text_field`); left empty, the function's own default fires (e.g. `$format = 'full'`). This collapses behavior variants (`full` / `short`) into argument values instead of separate named functions. (A multi-arg control is future; tag-level repointing of the post-id position is a future registration-level seam, never a tag option.)

**Output — verbatim, unescaped.** The function MUST return a string, surfaced raw. The **function owns its own escaping** — real functions return trusted display HTML (`<span>`, `&nbsp;`, `—`); the allowlist (developer-vetted) is the trust boundary, and double-escaping would break every real use.

**Failure taxonomy — 3 buckets.** **Bucket A** (function not allowlisted / `function_exists` false / fails `isInternal`) → fallback, plus an editor ⚠ warning (config/safety drift). **Bucket B** (post unresolvable / non-string-or-empty return) → fallback, silent (legitimate data-absence). **Throw/fatal** → caught (`\Throwable`), **always** logged to `error_log` (never debug-gated — a function fataling is a real error every time), output is the fallback, and **the exception message never reaches the page** (no leaking internals or paths). The catch exists because of the opacity — no base tag try/catches a field read, but `{{call}}` runs arbitrary site code.

**Editor preview — intentionally inert.** `{{call}}` is the **exception** to the plugin's normal value-preview behavior: most tags resolve a real value in the editor, but `{{call}}` deliberately does **NOT** execute the function to preview. This is a safety refusal — allowlisted functions are vetted for `isInternal`-safety, not purity/idempotency, so running them on every editor keystroke is unacceptable; and the loop-correct post id does not exist at editor time, so a run would mislead anyway. The preview is config-describing only (`Function: my_fn (arg) from Ref '…'`), with an empty-function warning. See [`editor-tag-previews.md`](editor-tag-previews.md).

**Distribution.** Pure developer tool: the plugin ships the tag, resolver wiring, security gate, failure handling, editor select, admin mirror, and the `bws_register_call_function` helper, but an **empty** allowlist and **no built-in functions** — it produces nothing until the site supplies both the function and an allowlist entry. The editor `fn:` select and a **read-only allowlist mirror** (Settings → Tag Extensions → Call a Custom PHP Function — function name + exists/passes-gate status) are the allowlist's two consumers.

**Options:**

| Option | Type / control | Label | Shown when | Notes |
|---|---|---|---|---|
| `src` | select | Source | always | `current` / `ref` ONLY (no `site`/`srcTermIn`); default `current` (stripped). Bespoke 2-value menu (`bws_call_source_option`). |
| `ref` | `bws-field-combo` | Relationship Field Key | `src:ref` | The related post the function runs on. |
| `fn` | select | Function | always | Allowlisted function name; options populated in PHP from the allowlist (`bws_call_fn_select_options`). Default empty (stripped). |
| `arg` | text | Argument | always | Optional single argument (position 1); sanitized; absent → the function's own default. |
| `fallback` | text | Fallback | always | Text output when the function is unavailable, returns nothing, or errors. |

**Wire-format examples:**

```
{{call fn:bws_get_game_result}}                                  → function output (current post)
{{call src:ref|ref:games|fn:bws_get_game_result}}                → output for the related "games" post
{{call fn:get_game_date_for_display|arg:short}}                  → output with arg "short" (else the fn default)
{{call fn:bws_get_game_result|fallback:—}}                       → "—" if unavailable / empty / errors
```

**Tests.** The pure helpers (allowlist read+normalize, security gate, argument builder) are pinned by a standalone, WP-free harness: `php tools/test/call-tag-test.php`. The GB-bound register/callback paths and the editor preview are exercised manually in a WordPress environment.

<a id="phone-deferred"></a>
**Deferred (not in 1.10.0):** display-side number formatting; an extension field (`ext`/`extKey` + separator) outside the link; a number-type label ("cell"/"office"); per-country trunk/length rules; per-tag `cc:` override (strip-flag safety); lenient passthrough of unparseable numbers as plain text. Tracked in the project deferred-features backlog.

---

## `join`

**Standalone COMBINING tag (1.15.0)** — the counterpart to `try_`'s *selecting*. Where a `try_` chain returns the FIRST non-empty slot, `{{join}}` visits EVERY slot (collect-all, never short-circuits), keeps all non-empty values, and assembles them into one output string. It is neither a base tag nor a modifier: it resolves no read of its own — each slot **absorbs** a full base `text` read via the extracted seam (`bws_base_text_resolve_value`, 1.14.1), so every current and future text behavior (the `'0'`-is-a-real-value rule, the site arm, term/ref list modes, query-loop item context, term-analog arm) works inside a join slot by construction. One GB tag (`'Join Text (meta/option fields, titles/names, fixed input)'`, type `'cross-source'`), no prefix fan-out, no per-source variants.

**Slots.** Up to **10** (`BWS_JOIN_MAX_SLOTS`), on the **folded slot wire** (v1.17.0 — one option key per slot, [§Folded slot wire](#folded-slot-wire-multislot-containers)). Per slot: a source chain (base `src` values with **site allowed** — the `try_text` site-slot gap is not repeated — plus a `terms` taxonomy step), the field read (text's key/title/fixed enum — `fixed` since FW-141 02, [§Field group](#field-group) — **no "Same as Previous Field" row** because per-slot handlers are not built yet — a hand-written `use(same)` still resolves), and a per-step `limit` (list-mode bound so a term/ref slot reads >1 target; no control surface yet, but migrated and hand-written values round-trip). Slot ≥2 offers `src(same)` — weave several fields off one entity (see J16b in the matrix for real ref carry-forward). A list-mode slot joins its own items with text's default inner `', '` — no per-slot inner separator in v1 ([ADR 0003](adr/0003-join-per-slot-limit-not-sep.md): the v1 decision was to thread the slot limit only). NB the wire-collision that ADR 0003 cited (a slot-1 bare `sep` clashing with the tag-level assembly `sep`) dissolved twice over — first when the assembly key was renamed to `valueSep` (1.16.0, FW-52), then under the fold, where a slot's options live inside its own value. Still deferred.

**Tag source.** A bare `src` on the tag is the TAG SOURCE, written as a base tag's `src` is (`{{join src:post,12;refs,office|A:key(city)|B:key(phone)}}`). A slot with no source of its own reads from it, and `inherit` is that default spelled out (`A:src(inherit;refs,x);key(y)` steps on from it). `current` still reads the ambient entity. With no tag source, an empty slot source reads what it always did.

- **Old flat slot 1 sources are not tag sources:** `src:ref`, `src:same`, and the retired source tokens stay slot 1's. So flat wire such as `src:site|key:x` reads as tag source `site` with slot 1 inheriting it, and prints as before.
- **A tag source that finds nothing** prints nothing from the inheriting slots, never the ambient entity ([`CONTEXT.md` I15](../CONTEXT.md)). Fixed text and slots with their own source still print, and `fallback` fires when everything is empty.
- **A tag source that finds several** composes one line per result: every slot runs with the inheriting ones bound to that result, and `sep` (Result Separator, default `', '`) joins the lines. An empty line adds no separator, and `fallback` prints once, when every line is empty. A source step's own limit bounds the lines; there is no tag-level `limit`. A list inside one slot keeps the default `', '`.
- **The editor-injected `id`** goes to the tag source, not to the inheriting slots ([`CONTEXT.md` I11](../CONTEXT.md)).
- **In the editor** the tag source is the base tags' source control, and a slot's source menu leads with "Tag Source" whether or not one is set. As in `{{table}}`, a new slot starts with no source, a later one offers "Copy Previous Field's Source" (a copy, so it stays put when slots move), and emptying a source writes nothing back. The editor never writes `same`: a stored one is shown as the source it names and written that way on the slot's next edit, one with nothing before it is cleared along with its read, and flat wire that would need one is left flat for the Migration Tool. The control owns no flat key, so a flat slot 1's `ref`, `srcTermIn`, and `limit` are left alone.

**Slot count (v1.17.0).** Explicit add/remove in the slot repeater; removal compacts. Through 1.16.x the count was inferred from configuration and slot N ≥ 3 revealed when the previous slot had a `key` or a non-default `use` (the combining-shaped reveal — never its `src`, which is default-empty in combining); those predicates are gone with the flat keys they tested. Legacy wire still renders unchanged, and touching a slot rewrites it to folded form. Removing a slot also rewrites `format`, in either Assembly Mode: each token follows its slot, and the removed slot's token moves to the first letter no slot holds, where it renders as an empty value. `%A - %B (%C)` becomes `%A - %C (%B)` when B is removed. The next slot added takes that letter.

**Tag-level options.**

| Option | Type | Notes |
|---|---|---|
| `mode` | select | `''` = Separator (default, stripped) / `template`. **Format group** (serialization). |
| `sep` | text | **Result Separator**: between the lines a tag source that finds several composes, default `', '`. Shown when the tag source is a fanning chain. **Source group** (serialization). |
| `valueSep` | text | **Value Separator**: the assembly separator between non-empty slot values, default `', '`. Shown in separator mode. Values are not trimmed — `valueSep: ` is a literal space. **Format group** (serialization). Renamed from `sep` (1.16.0, FW-52) to free the key name for the list-mode source-group `sep` — a slot-value joiner is a format concern, not a source one. |
| `format` | text | Template-mode format string with **`%A`…`%J` positional tokens** (the slot keys) and optional **`~…~` unit groups**. `%1`…`%10` also read. Shown in template mode. **Format group** (serialization). |
| `fallback` | text | Renders when ALL slots resolve empty; absent → `''` (GB hides the block). **Fallback group.** |

`mode`/`valueSep`/`format` are join's **format group** — they sort serialize-early per the canonical serialization order (see [§Option order](#option-order)). They are NOT the source-group `sep`, which joins repeated results (on `{{join}}`, its composed lines).

**Wire token syntax `%A` (GB constraint response).** GB's tag matcher rejects `}` anywhere in a tag's options (captured as `[^}]+` — kills the whole tag match, no escape; [`gb-constraints.md` §Tag-string-unsafe values](gb-constraints.md#tag-string-unsafe-values)), so brace tokens `{A}` can never ride the wire. Authors write `%A`…`%J`; `%%` escapes a literal percent directly before a slot letter. Internally `bws_join_wire_format()` translates to the canonical `{N}` form the pure algorithm uses.

**Tokens follow the slot KEY spelling (1.17.0)**, so `{{join A:key(x)|format:%A}}` reads as one statement rather than two. `%1`…`%10` is **still read and always will be** — both alphabets collapse to the same internal token at that one translation point, so nothing downstream can tell which the author typed, and hand-pasted pre-1.17.0 wire keeps working ([ADR 0004](adr/): the wire is hand-editable and paste-portable). Stored digit tokens are deliberately NOT re-spelled, except in a format that removing a slot rewrites anyway.

What DID have to migrate is the **literal**: before 1.17.0 a `%` not followed by a slot DIGIT passed through untouched, so `Up 10%APR, paid %1` was legal stored wire whose meaning changes the moment letters tokenize. `bws_migrate_join_format_escape()` escapes it to `%%`, gated on wire ERA (a folded slot key cannot predate the letters) because literal-or-token is undecidable from the format string alone — and a wrong guess would destroy an intended token.

**Template mode — smart literal removal.** Punctuation attached to EMPTY tokens is removed with them (ordered steps; full contract + edge cases pinned by `php tools/test/join-template-test.php`). The steps read and edit only the format's literal text: slot values print exactly as resolved, including their own punctuation, whitespace, and token-like text.

0. **`~…~` unit groups (1.15.0)** — wrap a token and its unit text in tildes so they live or die together: `~%E lbs.~` sheds whole (including adjacent separators, Step 3 rules) when `%E` is empty; with any token inside non-empty the delimiters unwrap invisibly and the contents run Steps 1–5 normally. Covers what Steps 1–3 can't: space-separated literal words belonging to a token (`%E lbs.` with empty `%E` keeps `lbs.` — bind it: `~%E lbs.~`). `~~` = literal tilde; a lone unpaired `~` and a token-less group render literally. `~` rides the GB wire unescaped (verified: both GB parsers pass it through raw).
1. **Attached punctuation** — unit punct (`.` `'` `"`) trailing-attached sheds with the empty token (`%A'%B"` with empty inches → `5'`); connective punct (`,` `:`) collapses only when the empty token sits BETWEEN two connectives (`%D %E, %F` with empty generation keeps ONE comma: `Smith, PhD`), else survives as the neighbors' separator.
2. **Bracket pairs** around an empty token removed (`%A (%B)` → `Jane`); kept around a survivor.
3. **Floating separators** (`·` `•` `/` `|` `-` `–` `—`) adjacent to an empty token removed (look right; the token written last in the format looks left, whichever slot it names).
4. **Whitespace collapse** + edge-orphan cleanup; a trailing `.` survives only when the format intentionally ends with one. Trailing quote marks never stripped (a surviving `5'` is intent).
5. **Single survivor** sheds remaining connective separators; literal text stays (`Mr. %A · %B` → `Mr. Smith`).

**Unit marks and `wptexturize`.** WordPress's `wptexturize` converts straight `'`/`"` to curly quotes (`5'11"` → `5’11”`). It is **not** a global output filter: core registers it on `the_content`, `the_title`, and `the_excerpt` (priority 10) only. Whether join's output hits it therefore depends on **which render path the block sits in**, not on the tag:

| Render path | `the_content` runs? | `format:%A'%B"` renders |
|---|---|---|
| Page/post body — static block **or** a GB query loop inside it | yes — the whole rendered body is filtered | `5’11”` (texturized) |
| GP Element, hooked layout, block template | no — content is rendered via `do_blocks()` without the filter | `5'11"` (straight) |

**Being inside a query loop does not matter.** `do_blocks` runs on `the_content` at priority 9 and `wptexturize` at 10, so blocks render *first* and texturize then sweeps the whole resulting string, loop-generated output included. A loop iteration is built by a direct `WP_Block::render()` in `GenerateBlocks_Block_Looper::render_wp_query()` (which applies the `render_block` filter, never `the_content`), but it is already inline in the output before `wptexturize` runs — so it is texturized exactly like a static block. Verified: J11/J11c both render `5’11”` on a normal page.

What actually decides it is whether *anything* in the chain applies `the_content`. A GP Element renders its blocks and echoes them on a hook, so no content filter ever touches the string. GenerateBlocks never calls `the_content` or `wptexturize` itself (verified: zero references in the plugin), so it neither adds nor suppresses this. The consequence is that one format string renders two different ways depending on whether the same block lives in page content or in an Element.

For height/dimension formats use the **prime marks** `′` (U+2032, feet) and `″` (U+2033, inches): `format:%A′%B″` renders `5′11″` identically in **both** paths (they are not quote characters, so `wptexturize` leaves them alone), and they are the typographically correct glyphs. That consistency is the main reason to prefer them, beyond avoiding the curling. Numeric entities `&#39;`/`&#34;` in the format also survive both paths (rendering literal straight marks) if straight quotes are required.

Hooking `wptexturize` onto the callback's return to force uniform behavior is **not** done: the callback cannot tell which path it is in (so page content would double-texturize), it would diverge from every other GB dynamic tag in the same Element, and `wptexturize` also rewrites `--`, `...`, and `(c)`, which mangles field values like part numbers and codes.

**`'0'` is a real value.** "Empty" is exactly `''` everywhere; a stored `0` renders (`5'0"`), by absorb — join never re-decides emptiness. Suppressing a zero needs the author to store `''`, or the tracked base-text zero-as-empty opt-in (absorbed by join when it lands).

**No link-wrap.** Output composes raw slot values — link identities from the seam are ignored (no per-slot anchors, no nested/broken markup). If wrap ever arrives it is once at the join layer, single-value output only (tracked).

**Editor preview.** In the editor a join resolves its slots against the post being edited — GB's preview REST route injects `id:<postId>`, and the callback threads that id into each post-based slot (only `src:site` slots skip it), so a join reading the edited post's own fields shows the real assembled value just like `{{text}}`/`{{phone}}`. When the slots still resolve empty (fields absent, misconfigured slot), it shows a configuration preview (target fields + assembly mode) instead of an empty block, built by `bws_build_join_preview_label()`. Shape + examples: [`editor-tag-previews.md` §join](editor-tag-previews.md#join-preview).

```
{{join A:key(name_first)|B:src(same);key(name_last)}}                    → Jane, Smith
{{join valueSep: |A:key(name_first)|B:src(same);key(name_last)}}         → Jane Smith
{{join mode:template|format:%A (%B)|A:key(name_first)|B:src(same);key(nickname)}} → Jane (Nick) / Jane when empty
{{join mode:template|format:%A′%B″|A:key(height_ft)|B:src(same);key(height_in)}}  → 5′11″ / 5′ / 5′0″ (prime marks — texturize-safe)
{{join mode:template|format:%A / ~%B lbs.~|A:key(position)|B:src(same);key(weight)}} → Center / 185 lbs. / Center when weight empty
{{join valueSep: / |A:use(title)|B:src(same);key(role)}}                 → Page Title / Captain
{{join A:key(fname)|B:src(site);key(organization_email)}}                → Jane, info@example.test
```

Pre-1.17.0 wire (`{{join key:name_first|2-key:name_last}}`) still renders — see [§Folded slot wire](#folded-slot-wire-multislot-containers) "Both eras render".

**Tests.** Pure algorithm: `php tools/test/join-template-test.php` (Steps 0–5, wire-token translation, `'0'`, full-name dense/sparse collapse). Integration: standing matrix [`tools/test/join-test-matrix.md`](../tools/test/join-test-matrix.md) against the seeded testbed (assembly modes, absorb-visible behavior: site arm, per-slot `limit`, carry-forward, `'0'`).

---

<a id="table-tag"></a>
## Table tag

`{{table}}` builds an HTML table from a source chain: one row per source the chain resolves to, one column per folded slot. **Structural outlier, not a base tag**, like `{{join}}` and `{{call}}`: registered unconditionally by `bws_register_table_tag()` in `includes/tags/table-tags.php` (GB type `'cross-source'`, title `'Table'`, no GB `supports`), with the pure assembly in `includes/helpers/table-helpers.php`. It is the one tag in the plugin that produces the **query loop** output shape ([§Output shape](#output-shape--terminology) says why it crosses that border).

**Host.** The output is a complete `<table>`, so it belongs in a text-as-div host (the `{{content}}` precedent); inside a `<p>` or `<span>` it is invalid markup, which the tag's modal description warns about. The finished HTML still goes through the GB output boundary (`bws_gb_tag_output()`).

**Rows are the chain's tail.** The tag-level `src` is a source chain, authored with the same control and root menu as a base tag's (`bws-src-chain`). Whatever the whole compiled chain resolves to is the row set, one row per resolved source, whatever its kind (`post`, `term`, `user`, `site`, `meta_row`, `query_context`). There is no kind allowlist, no minimum and no skip-if-all-empty: row count is the chain's cardinality.

| Chain ends on | Rows |
|---|---|
| nothing (the current context) | one row |
| `rows,<repeater>` | one per repeater row |
| `refs,<field>` | one per related post |
| `terms,<taxonomy>` | one per term |
| a root naming one entity (`site`, `post,<id>`, a registered root) | one row |

**The row cap is the chain's own per-hop `limit(N)`.** `{{table}}` registers no row-count option. It declares `takes_first_usable` explicitly false at registration, so a first-usable reading can never collapse it to one row ([§Collapsing tags](#collapsing-tags-first-usable-source)).

**A root this render cannot use produces no table, not an empty one.** The callback asks `bws_base_read_refused()` with a serves list DERIVED by `bws_table_serves()` from the wire vocabulary (every root kind and every kind a step produces), never hand-listed, so a kind that joins the vocabulary is a valid row the day it joins. On the front end, a refused root, no rows or no columns render nothing; the editor shows a table or a placeholder instead ([`editor-tag-previews.md` §`{{table}}` preview](editor-tag-previews.md#table-preview)).

**Columns are folded slots** `A`…`J`, at most `BWS_TABLE_MAX_COLS` (10; that constant's docblock says why there is a ceiling at all, and why this one). Registered by `bws_build_fold_slot_options()` (container `table`) over the shared text read leaf; [§Folded slot wire](#folded-slot-wire-multislot-containers) owns the grammar. `{{table}}` shipped folded, so no column has a flat era and no `{N}-*` key is ever read. Per column:

- **Source: an empty chain is the ROW.** The default root is `inherit` (shown as "Tag Source" in the editor) and is stripped at every column, so a column that reads the row writes no `src` at all. A chain that steps from the row writes its root: `src(inherit;refs,lead_ref)`. Any other root is an escape that reads something else on every row: `src(site)`, `src(current)` (`current` is never a column's default, so it is always written). Offered steps: `refs`, `terms`, `rows`. A column root that is refused empties that column, not the table. The carry is seeded with the row, so a hand-written `src(same)` on column A carries the row.
- **Read: keyed, analog or fixed**, the text leaf's three. A keyed read (`key(x)`) goes through the L2 read seam and works on every row kind. An analog read (`use(title)`) dispatches on the resolved kind through `bws_table_read_analog()`: post, term, user, site, and a `query_context` row's canonical heading. A `meta_row` has no analog (a repeater row is not an entity), so `use(title)` on repeater rows is an empty cell, never the ambient entity's title. A fixed read (`fixed(text)`) reads nothing and so applies on every row kind, `meta_row` included, shown wherever the column's own source resolves (`bws_fixed_text_read()` owns that rule). A column that resolves several sources on one row joins their values with `, `.
- **Header: `header(text)`**, the column's heading cell. The token is shared grammar (it parses and round-trips in any container) but only `{{table}}` authors it. It is trimmed, and whitespace alone is no header. A `<thead>` is emitted only when at least one column has a header (`bws_table_has_header()`, which the stripe and header-line rules read too, so markup and CSS agree). A column with a header and no usable read is kept with every cell empty (a spacer or annotation column); a column with neither is dropped.
- **A skipped column never feeds the carry**, whatever its chain says, as in `{{join}}`.

**Caption and scroll region.** `caption` (optional) emits a `<caption>` and wraps the table in `<div role="region" tabindex="0" aria-labelledby="…">`, which it names; one footer rule (`BWS_TABLE_INLINE_CSS`) gives exactly that attribute triple `overflow:auto` and a focus outline, so the CSS only ever applies to a correctly labelled region. No caption means no wrapper, because a focusable region without a name would itself fail WCAG 4.1.2. Header cells carry no `scope` yet; `scope="col"` and `scope="row"` ship together with row headers (FW-164). `bws_table_assemble()`'s PHPDoc owns the markup rules.

**Render order** (`bws_table_callback()`): read the columns; resolve the tag's base source and apply the refusal test; run the whole compiled chain to get the rows; for each column, compute once where its chain starts (the row, or its own root) and its steps; read every cell, row by row; build the presentation rules and assemble the table (`bws_table_html()`); hand the HTML to the GB output boundary.

### Presentation

**Keys.** Tag level: `layout` (`auto` or `fixed`; absent leaves the theme's layout; `layout:fixed` with no `width` renders `width:100%`), `width`, the six text keys `color`, `fontSize`, `fontWeight`, `fontStyle`, `textAlign`, `textTransform`, then `stripe`, `border` and `borderRadius`. Column tokens: `width(…)` and the same six text keys. Their serialization order is [§Option order](#option-order)'s.

**Text keys.** A text key's value is `base;header,x`: the bare segment is the whole table at tag level and the body cells in a column, and `header,x` overrides it for header cells. A column's bare `textAlign` also covers its header cell; its color and font keys do not. A column value is emitted only where it differs from what the table already gives. `textAlign` takes `left`, `center`, `right` (no `justify`).

**Values.** `width` is `auto`, a number with `px|em|rem|%|ch|vw`, or `var(--x)` with an optional fallback; colors are a strict allowlist (hex, `rgb()`, `rgba()`, `hsl()`, `hsla()`, `var()`, color names, `currentColor`, plus the CSS globals on text `color` only); `calc()` is never recognized. A value that fails its allowlist is dropped and flagged (the editor shows it with a repair button), never emitted; an unbalanced bracket drops the whole key.

**Stripes.** `stripe:rows,odd,#eee,40%;cols` targets `rows` and `cols`, takes its args typed by value in any order (a parity, a color, an `N%` opacity), and a bare target means `even`. The header row counts as row 1: `even` shades body rows 1, 3, …, `odd` the header row and body rows 2, 4, …; a table with no `<thead>` counts from its first row. Column stripes run through the header cell. A color that carries its own alpha ignores the opacity; otherwise the stripe is `color-mix(in srgb, C N%, transparent)`. A stripe that writes neither color nor opacity uses the default, wrapped in `var(--bws-dte-table-stripe, …)` so a theme can still override it. The default is `currentColor` at 5%, set under **Settings → Tag Extensions → Table** ("Default stripe color", "Default stripe opacity"), saved through the same validators; an invalid saved value falls back to the built-in pair. Stripes paint as `background-image` gradients, so row and column stripes compound where they cross.

**Borders.** `border:2px,solid,#ccc;rows,dotted` is a head-less base (a width, a style, a color and an optional `N%` opacity, typed by value in any order) with per-line overrides: `outer`, `header`, `rows` and `cols` take a width and a style only, and a line without its own follows the base. A base with a width or a style draws all four lines; a base that is only a color recolors the theme's lines and draws nothing new; a bare head under no base sets nothing, so the theme's line stays. A drawn line with no width or style anywhere is `1px solid`. A base style of `none` draws no lines, and a line named under it is drawn again (`border:none;rows,2px`). A line the key does not name is never touched. `borderRadius:outer,8px` rounds the table's corners; a bare length is reserved for cell corners, not built, and is dropped and flagged.

**Where each rule is decided:** the PHPDoc of `bws_table_rules()`, `bws_table_text_for_cell()`, `bws_table_stripe_parse()`, `bws_table_border_parse()`, `bws_table_border_lines()` and `bws_head_args_items()` in `includes/helpers/table-helpers.php`. Their JS twins are in `assets/js/table-style-grammar.js`. Editor mechanism: [`editor-controls.md`](editor-controls.md#custom-editor-controls-registered).

**One CSS vehicle, the scoped stylesheet**, because of kses. `wp_kses_post` on an inline `style` drops the whole attribute for `table-layout` and for every function-valued color (`rgb()`, `rgba()`, `hsl()`, `hsla()`, `color-mix()`), measured on WP 7.1.2, 2026-10-07. So nothing emitted carries an inline `style` or a `<colgroup>`, and nothing sets `display` on a table part (that strips table semantics from screen readers). Every rule goes into one stylesheet under the class `bws-dte-table-<hash>`, hashed from the built rules, so identical tables share one `<style>` and a table with no styling gets no class. One rule builder serves the front end, the editor's real table and its placeholder. The front end queues it at `wp_footer` (`bws_queue_inline_css()`). The editor preview is a REST request with no footer, and GB 2.5.1 runs kses over every viewer's preview replacement, users with `unfiltered_html` included (before it they skipped the pass), which drops a `<style>` tag and leaves its CSS as text. So the preview replacement carries no CSS: a styled table carries its raw style tokens in one `data-bws-table-style` attribute, which kses keeps, and `assets/js/table-editor-style.js` builds the stylesheet from them with the grammar twin, once per scope class, in the document the table lives in. What the payload holds is stated at `bws_table_editor_payload()`. Measured 2026-11-16, testbed, GB 2.5.1: the canvas is an iframe, and the real REST route returns the payload for an administrator and for the same user with `unfiltered_html` removed.

**Theme behavior these keys answer to:**

- **Layout differs by theme.** Twenty Sixteen sets `table-layout:fixed`, so `layout:auto` is written rather than stripped, and absence means the theme's own.
- **Fixed layout is inert without a table width**, so `layout:fixed` brings `width:100%`. GeneratePress 3.6.1 already sets `table{width:100%}`; `width` is how an author narrows a full-width theme table.
- **GeneratePress 3.6.1 draws a border on every cell** in the separate border model (the table draws top and left, every cell right and bottom). So `border` is never additive over the theme and never a reset of it: it sets longhand properties only, so the theme's style and color survive where nothing is set, and a named line owns BOTH edges of its boundary (set on one side, the facing side zeroed), because a neighbor's theme edge left standing still draws the line. In a collapse-model theme the outer line is the perimeter cells' edges, not the table's border, and is zeroed there too.
- **`border` never changes the table's border model; `borderRadius` does.** A radius does not apply to a collapsed table, so `borderRadius` sets `border-collapse:separate;border-spacing:0` and clears the cell edges a collapse theme would then draw twice (in GeneratePress this changes nothing). The corners are clipped with `clip-path` on the row groups, not `overflow`, which in Chrome clips the caption too.

**Options:**

| Option | Type / control | Label | Notes |
|---|---|---|---|
| `src` | `bws-src-chain` | Source | The chain whose tail is the row set. |
| `caption` | text | Caption | Optional. Emits `<caption>` and the labelled scroll region. |
| `stylePreview` | `bws-table-style-preview` | Live Formatting Preview | Display-only; no value, never serialized. |
| `layout` | `bws-table-sizing` | Column Sizing | Composite, writes `layout` + `width`. |
| `width` | `bws-table-style-member` | Table Width | Written by the Sizing composite. |
| `color` | `bws-table-typography` | Text Color | Composite, writes the six text keys at Table and Header. |
| `fontSize`, `fontWeight`, `fontStyle`, `textAlign`, `textTransform` | `bws-table-style-member` | Font Size, Font Weight, Font Style, Text Alignment, Text Transform | Written by the Typography composite. |
| `stripe` | `bws-table-stripes` | Stripes | Composite. |
| `border` | `bws-table-borders` | Borders | Composite, writes `border` + `borderRadius`. |
| `borderRadius` | `bws-table-style-member` | Radius | Written by the Borders composite. |
| `A`…`J` | `bws-slot-fold` | Column A … | One folded slot per column: source chain, read, `header(…)`, `width(…)`, text tokens. |

Every presentation key sits in the `style` visual group, so the composites draw as one box. Without the editor script each key is a plain GB text control, which is still valid wire.

**Wire-format examples:**

```
{{table src:rows,team_members|A:header(Name);key(name)|B:header(Role);key(role)}}            → a row per repeater row
{{table src:post,12;refs,related_staff,limit(5)|A:header(Staff);use(title)}}                  → up to 5 related posts
{{table src:rows,team_members|A:header(Name);key(name)|B:header(Lead);src(inherit;refs,lead_ref);use(title)}}
                                                                                              → column B hops off each row
{{table src:post,12;terms,department|A:header(Dept);use(title)|B:header(Site);src(site);use(title)}}
                                                                                              → a row per term; B reads the site on every row
{{table caption:Our Team|layout:fixed|stripe:rows|A:header(Name);key(name);width(40%)}}       → captioned region, fixed layout, striped
{{table border:1px,#888;header,3px|borderRadius:outer,8px|A:header(Name);key(name)}}          → 1px gray lines, 3px under the header, rounded corners
```

**Tests.** Pure harnesses: `table-assemble-test.php` (markup, caption-gated wrapper, rule builder, stripe counting, scope hashing), `table-rows-test.php` (row production, columns), `table-text-align-test.php`, `table-style-test.php`, `table-style-twin-test.php` (PHP↔JS agreement). Editor: `table-style-control-test.js`, `table-style-preview-test.js`. Integration and visible rows: [`tools/test/table-test-matrix.md`](../tools/test/table-test-matrix.md) against the testbed's `matrix-table` page.

---

## Email/phone modifier tags — `try_` (1.11.0)

`email` and `phone` are registered as modifier templates, so the shared machinery generates the `try_` variants for both — full parity with the standalone tags. It generated `term_email` / `term_phone` the same way until FW-129 removed that family in v1.21.0; both are described in [`deprecated-tags-options.md` §The `term_` modifier family](deprecated-tags-options.md#the-term_-modifier-family-removed-in-v1210).

**`try_email` / `try_phone`** — fallback chains (up to 5 slots, first non-empty wins). Each slot resolves an email/phone field **exactly as the standalone tag would** and returns the finished `mailto:`/`tel:` (or plain) string; the chain surfaces the first slot that produces output. Per [I6 transparency](../CONTEXT.md), all composition (link-wrap, obfuscation, `tel:` rebuild, list-join) happens inside the slot's own resolve — the chain only picks the winning slot and joins its list.

- **Per-slot field key**, no per-slot `use` (single key-mode — no `use` enum, mirroring the base tags).
- **`src:site` slot is allowed** (re-allowed past the generic [#26 slot-src filter](#src-option-values)) — site is the canonical contact-fallback slot (personal address → site-wide address). The slot resolver has a `src:site` arm that reads the option (not current-post meta). datetime/text/image try_ slots still filter `site` (their site arm is deferred).
- **`subject`/`noLink`** (email) and **`noLink`** (phone) are chain-level options (inputs to each slot's own compose).
- **List mode** (`limit`/`sep`) — a slot in list mode (a `terms` step, or `src:ref`) joins its finished per-item strings, same as the base tag's list mode.
- **`visibility`** — the same `tagName NOT_IN ['a','button','img','picture']` gate plus a **runtime media-block backstop**: a media block's empty `tagName` slips the native gate, so the `try_` callback returns `''` inside a media block rather than corrupting the `<img src>` with a `mailto:`/`tel:` anchor. (The tag still *appears* in the media source picker — same documented limitation as the base tags.)

For a site-option read use the base tag (`{{email src:site}}`) or a `try_email`/`try_phone` site slot. The `term_` source dropdown deliberately omitted `site` on the same reasoning, and the verdict that settled it is the source-level row in [§Qualifying test](#qualifying-test-for-new-use-values) ([#37](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/37)).

---

# Part III — Trackers

*Read on change. Cross-doc pointers, future templates under consideration, and how to keep this document current.*

## Editor tag configuration previews

The editor-time preview text shown in place of an unresolved tag while configuring it (markers, assembly, context/field parts, warnings, datetime + try_ shapes, examples) has its own authoritative doc: **[`editor-tag-previews.md`](editor-tag-previews.md)**. Built by `bws_build_preview_label()` in `includes/helpers/preview-helpers.php`.

---

## Pattern cache reconcile

GB Pro keeps a cached copy of each block pattern's content, and the inserter serves that copy. The GB Pro facts behind this section are in the private shared reference (`generateblocks.md`). Owner: `\BWS\DynamicTags\Admin\PatternCache` (`includes/classes/admin/class-pattern-cache.php`), whose PHPDoc carries the invariants. Shipped 1.17.0 (#99).

**The problem.** `TagConverter::migrate_post()` writes migrated content straight to the posts table, which fires no hooks, so GB Pro's cached copy of a pattern's content is never told and the inserter goes on serving pre-migration wire. Measured on two production clones: a full converter run left 30 of 31 rewritten tag strings alive in that cache. Nothing renders wrong, and the second scan reports nothing left to do because it reads post content only.

**The response.** Rewrite **only** the cached content field, leaving preview, scripts, styles, categories, global style selectors and form references exactly as found. Rebuilding the entry was rejected on measurement: a rebuild outside a real editor save can degrade the preview and empty the scripts and styles derived from it. The content field is the one whose correct value is known exactly and independently — it *is* the post's content — so the rewrite is deterministic and idempotent, which a rebuild is not.

| Rule | Detail |
|---|---|
| **Agreement is a raw byte compare** | `$entry['pattern'] === $post->post_content`, no slash normalisation. GB Pro's stored value is byte-identical to `post_content`, so `===` is exact. An escaping-only difference is a **divergence that repairs once and agrees thereafter** — normalising would declare a genuinely over-slashed entry "agreeing" and leave it permanently unrepairable while the reconcile reports zero. |
| **Content-agnostic, not migration-triggered** | It does not gate on "a migration fired for this post in this run". That is what makes it repair as well as prevention: a post migrated by an earlier run has correct content, a stale cache, and nothing left to trigger on. |
| **Matched by identifier, never by position** | The live shape is a one-entry list, so a positional implementation passes every ordinary case and corrupts the unexpected one. |
| **An unrecognised shape is left alone** | Every shape the matcher does not recognise resolves to "no write". The reconcile can never make a bad cache worse. |
| **The escaping defence is `wp_slash()` on write** | `update_post_meta()` unslashes recursively through arrays, so a read-modify-write would strip one level from every string in the entry on every pass. |
| **Duplicate meta rows converge** | `update_post_meta()` has no previous-value constraint, so it writes every row holding the key. An accepted side effect, not a goal; de-duplication is out of scope. |
| **No capability check inside the class** | Gated at the callers, as `TagConverter::rebuild_allowlist()` is. A self-gate fails silently under `wp_doing_cron()`, disabling the one trigger that repairs already-converted sites. |
| **Multisite** | Current site only, inheriting the plugin's posture (no `is_multisite`/`switch_to_blog` anywhere). |
| **Trashed and auto-draft patterns are skipped** | So "every pattern" means every one actually in the library. A trashed pattern is not offered by the inserter and cannot seed stale wire; it self-heals on the next run after restore, because the reconcile is content-agnostic. The scanner excludes the same two statuses, so the two operate on one population. |
| **The first meta row decides** | `get_post_meta( …, true )` returns the first row, so that is what every reader of this cache gets, GB Pro's REST layer included. Where row 0 is an unrecognised shape and a later row holds a well-formed entry, the pattern is skipped whole rather than repairing a copy nobody reads. |

**Triggers.** Three, all running the same reconcile: the final step of a migrate run (beside the existing allowlist rebuild), the on-upgrade pass in `bws_dynamic_tags_rebuild_allowlist_on_upgrade()`, and "Scan All Content".

**Reporting.** A persisted summary in option `bws_dynamic_tags_pattern_cache_status`, shape `{ checked, reconciled, time, trigger, version }`, written on **every** run including zero-count ones — writing only on non-zero would make absence ambiguous again, which is this defect in miniature. Two numbers rather than one because a bare reconciled-count cannot distinguish "nothing needed fixing" from "nothing was checked". `trigger` and `version` are untranslated slugs, stored but never rendered: the upgrade trigger fires once per version change and cannot be replayed, so they are the only retroactive evidence that it ran. Rendered by `PatternCache::format_status()` as a persistent status line in the Migration Tool box ("As of <time>: 1 block pattern, all current." or "As of <time>: 5 of 37 block patterns updated."); the box's scope note says the cache is reconciled on every scan and migration, so the line carries no lead-in of its own. The formatter's output is the only part the two AJAX handlers replace, so an un-reloaded page shows the run that just ran.

**Scope, stated to the user.** The Migration Tool section names its boundary (post content, block widgets, and the block pattern cache; not custom field values or other plugins' caches). The tool also reaches block widgets (the `widget_block` option); other widget options and other plugins' storage stay out of reach. Scan Content lists each block widget instance that holds a migratable tag, beside the post rows, as "Block widget #N" with its sidebar or "Inactive" (inactive instances included): `TagConverter::scan_widgets()` builds the rows from `bws_block_widget_rows()`, the enumeration the core-block survey shares, and `rebuild_allowlist_from_scan()` takes them unchanged, so a tag only a widget still uses stays listed on the settings page. A widget row migrates by its id `widget:N` (the migrate request takes it beside integer post ids) through the same `migrate_string()` rewriter and ownership guard as post content. Only each instance's `content` changes, every other key (`_multiwidget` included) is kept, and a request does one fresh read and one `update_option` of `widget_block`. Options have no revisions, so before that write a run that changed anything stores `{instance => {before, after}}` plus the date of the latest write in the non-autoloaded option `bws_widget_block_backup`, adding to what earlier runs stored, so migrating widgets one at a time never loses an earlier original; what a widget migrated a second time keeps is `TagConverter::merge_widget_backup()`'s rule. The "Restore block widgets" button shows only while that option exists; restore reverts an instance only while its content still equals `after`, skips one edited since or gone since and names each skipped instance. Restored and gone instances leave the backup; one edited since stays in it, and the restore result shows its original content, as text, for copying. The backup is deleted once it is empty, or by the "Delete widget backup" button, which asks for confirmation in the page first. A migrated tag in a widget reads the same source it would in a post, so a post-scoped tag can render empty there, because a widget has no current post. No action fires beyond WordPress's own `update_option_widget_block`: `bws_dynamic_tags_content_written` stays post-only. Block widget reach is tracker row FW-73; reporting a retiring tag name found in custom fields or options is FW-128.

**Integration surface.** `bws_dynamic_tags_content_written` — see [`plugin-integration.md` §5](plugin-integration.md#5-reacting-to-a-direct-content-write).

---

## Potential future templates

These template types require their own option sets and formatting logic that `combine_text` cannot replicate. Each would add a row to all applicable source matrices. The naming pattern follows `datetime_single` / `datetime_range` — no special prefix; the template key is the type name.

| Template key | Description | Link support | Status |
|---|---|---|---|
| `number` | Format a raw numeric field: decimal places, thousands separator, currency symbol + position, optional prefix/suffix | No | To be considered |
| `phone` | Output a stored phone number; rebuild a `tel:` href from messy input (author separators preserved); 2-tier country code | `tel:` | **Implemented (1.10.0)** — see [Phone tag](#phone-tag) |
| `email` | Output a stored email address; can wrap output in a `mailto:` link | `mailto:` | **Implemented (1.9.0)** — see [Email tag](#email-tag) |

Image tags are excluded: multiple return formats are already built into image tag mechanics.

---

## Updating this document

Living reference. Update immediately when any of the following change:

- A new `src` value or source class is added/removed
- A new base or modifier template is added/removed
- A default-enabled status changes
- A required option is added/removed/renamed
- List mode support changes for a template
- A try_ tag is added or its slot behavior changes
- An option rename moves from "Under consideration" to "Approved" or "Implemented"
- A custom editor control is added/retired
- The default-strip strategy changes (canonical defaults, opt-outs)

**When adding a new `src` value:** add a row to §Sources `src` option values (Part I) and the §Source group value table (Part II); document the traversal in §Source classes if a new resolver class is needed; update the §Source group secondary-options labels; note the new required sub-option in the affected per-tag section(s) if it brings one.

**When adding a new template:** add a row to §Base tag GB types (including the Link wrap, Tag title, and Term modifier title columns); **add a per-tag section** (prose + tag-specific options + control order, linking the §Shared option groups it uses) — note required options + list-mode support there; if `supports_try`, add a row to §Available try_ tags; if it introduces a new shared option, add it to the relevant §Shared option group; **add its editor preview-text rows (field part, warning, example) to [`editor-tag-previews.md`](editor-tag-previews.md)** — preview text is no longer owned here.

**Deprecated wrappers:** never edit this doc for N×M deprecated wrappers — those go in [`docs/deprecated-tags-options.md`](deprecated-tags-options.md).

**In-progress / under-consideration renames** stay in this doc (in the relevant catalog section) until completed; on completion they move to [`docs/deprecated-tags-options.md`](deprecated-tags-options.md). Only **completed** renames live there.

For ownership boundaries against other docs, see [`CLAUDE.md` §Documentation ownership](../CLAUDE.md#documentation-ownership).
