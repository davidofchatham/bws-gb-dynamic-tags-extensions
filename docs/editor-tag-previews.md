# Editor Tag Configuration Previews

**Authoritative** for the editor-time preview text shown in place of an unresolved dynamic tag while the user is configuring it. This is NOT a front-end label and NOT the rendered output — it is the placeholder string GenerateBlocks shows in the editor when a tag can't yet resolve (no relationship configured, archive template, wrong post type). Schemas for the tags themselves live in [`tag-reference.md`](tag-reference.md).

When a base tag can't resolve in the editor, the callback returns this structured preview string instead of an empty string. Built by `bws_build_preview_label( $options, $template )` in `includes/helpers/preview-helpers.php`. (The function name retains the historical `_label` suffix; the text it builds is the configuration-preview described here.)

**Scope:** `text`, `content`, `title`, `email`, `datetime`, `datetime_single`, and `datetime_range`. Image tags: only when `as:alt`, `as:caption` or `as:title` — excluded for `as:url`, `as:id` and any unrecognized mode (the first two are attribute values, so a bracket string silently breaks the element; an unrecognized mode renders as a URL). The allowed modes and their labels are `bws_image_preview_modes()`. `permalink` excluded entirely (URL context — bracket string breaks `<a href>`). The slot-based composing tags have their own builders: `try_*` (§try_ tag previews) and `{{join}}` (§join preview), both below.

Not on front end — gated by `$instance->context['bwsEditorPreview']`, injected only by the editor JS filter.

## Marker conventions

| Marker | Meaning |
|---|---|
| `[ ]` | Preview placeholder envelope (always wraps the full preview) |
| `'X'` | Literal user-supplied identifier (meta key, ref name, taxonomy slug). Straight single quotes |
| `“X”` | Display value (fallback string, formatted datetime, fixed text). Curly double quotes — attribute-safe for the `image` text modes, no collision with `<img alt="...">` |
| `( )` | Auxiliary append — reserved for `(fallback: …)` |
| `:` | Separates template label from mode/key (`Content: Excerpt`, `Image Alt Text: 'hero'`, `Try Content: 'a', 'b'`); never after a preposition |
| `,` | List item delimiter |
| ` from ` | Field-to-source binding |
| ` like ` | Datetime formatted-value preview |
| `→` | Term-step traversal arrow |
| `⚠` | Warning prefix (replaces the full preview) |

## Assembly

```
[{field part} from {context part}]   — both present
[{field part}]                        — field only
[{context part}]                      — context only (e.g. title, permalink)
[⚠ {warning}]                        — misconfigured: replaces entire preview
```

Fallback appended when set: ` (fallback: “{value}”)`. On `image` and `try_image` (which preview only under the text return modes named in the Scope line at the top) the value is an attachment, stored as `media,<ID>` or as a bare ID from before, and the preview names it the way a pinned `post,<ID>` source is named: its title, else `Media #<ID>`. A legacy URL, or any value that names no attachment, shows as typed; the preview never looks a URL up. The seam is `bws_preview_image_fallback()`.

### Empty read: label or bare fallback

The label stands in for an empty read of a configured source, so it shows both the read target and the fallback that would replace it on the front end. This is the case for a pinned post or term (`src:post,<id>`, `src:term,<id>`), a repeater row and a related post. A read that resolves shows its value, with the fallback unused. A tag that states no source (no `src`, no `srcTermIn`) and reads empty shows the bare fallback text in the editor, with no label. Measured 2026-11-17 on `{{text}}` and `{{datetime}}`, and 2026-12-11 on `{{content}}`; the other families are unmeasured. `{{image}}` in an output-attribute mode shows no label either (see the Accepted hole note below).

## Context part

Space-joined segments. The `→` separator precedes the term-step segment only.

| Condition | Segment |
|---|---|
| `src:site` (base tags + try_ slots) | `Site` (yields `… from Site`). It COMBINES with a `refs` step since 1.17.0 — an options store holds relationship fields like any other field store, and the engine's `rows` step had always accepted a site source for exactly that reason, so the old refusal was an asymmetry in one allowlist rather than a rule. It still does not combine with `terms`, for a different and permanent reason: a `terms` step names *the terms attached to this entity*, and a site is not an object terms attach to. A taxonomy field on an options page would be a field READ that yields terms, not a `terms` step. Since 1.15.0 every try_ tag offers a site slot (FW-4), previously only try_email/try_phone. |
| `src:ref` + `ref:X` set | `Ref 'X'` |
| a `refs` step stating a kind (`refs(terms),X`, `refs(users),X`, FW-203) | `Ref Terms 'X'` or `Ref Users 'X'`. The qualifier word, capitalized, is the noun. A step stating nothing, or `(posts)`, stays `Ref 'X'`. **Names what the step states, never whether the field agrees**: the preview has no entity to ask a field's type of (it is built from the tag's wire alone), so a stated kind that disagrees with its field is warned about on the step's control instead ([editor-controls.md §The `refs` step's kind qualifier](editor-controls.md#the-refs-steps-kind-qualifier-is-written-by-the-picker)) |
| `src:ref` + `ref` unset | *(triggers warning — see below)* |
| a `rows,<field>` step with its repeater field set (1.21.0, FW-74) | `Rows '<field>'` — one segment per step, exactly as a relationship step. NO hop arrow: a repeater is a field on the entity the chain is already standing on, and the arrow marks the post→term hop. Silent before 1.21.0, when the step was on no offer and there was nothing an author could have picked to read back |
| a `rows` step with no repeater field | *(triggers warning — see below)* |
| a `parent` step (FW-169) | `Parent` — one segment per step, no argument and no hop arrow (it keeps the kind it was given, and the arrow marks the post→term hop). **The one POSITIONAL segment:** it lands right after the segment of the step it follows (`refs,rel;parent` reads `Ref 'rel' Parent`), and one that leads the chain comes first (`parent;refs,rel` reads `Parent Ref 'rel'`), where the three kinds above are grouped. It has no argument to miss, so it never warns. A slot whose chain is a bare `parent` is anchored like any rootless step chain (`from Current Parent`) |
| `srcTermIn:X` set | `→ {taxonomy singular label} Term` (live `get_taxonomy()->labels->singular_name`; fallback: `{tax} Term`) |
| `srcTermIn` set with empty value (legacy `srcTerm` without `tax`) | *(triggers warning — see below)* |
| `src` names a REGISTERED SOURCE as the chain's root (1.17.0, [#83]) | That source's `get_source_label()` — e.g. `External Post`, yielding `… from External Post`. **Author terms, never the token.** Independent of whether the source is currently OFFERED in the dropdown: the tag is stored, so the preview describes what it says. An UNREGISTERED token adds no segment and, since 1.17.0 ([#105]), raises the inert-chain warning instead — it resolves to nothing, and previewing it as a bare tag hid the likeliest hand-authored fault there is. **The keys the ROOT ENUM refuses are refused here too**, though they ARE registered sources and a bare lookup would name every one: `post`/`term` are internal spellings of the ambient entity — BARE, neither reaches this row at all, since both are also declaring roots (1.20.0, FW-39) and the inert-chain warning above already fires for them; the four retired traversal-substitute tokens are excluded for a different reason, being what the `related_post` migration exists to remove from wire. This is the whole editor experience for such a tag — a source resolving from request state cannot resolve in the editor, and the prefix-keyed modifier map is keyed on TAG NAME so it can never fire for a base tag (a closed one-entry list since 1.21.0, and nothing mints the prefix it holds — **[WITHDRAWN FAMILY]**, and the clause holds all the harder for it) |
| `src:media,<ID>` (`{{image}}`; a `try_image` slot names no root, as no slot does) | The attachment's title, by the same namer as `post,<ID>`: `Media: Team photo`, or `Media #5` when it has no title. An id that is no attachment reads `media 1692 (not available)`, as a missing one does. The image label then names neither a `use` nor a key (`Image Alt Text from Media: Team photo`), because the media item read ignores both, and it never warns "No meta key set". |
| `src` names a SPECIFIC entity root — `term,<ID>` or `post,<ID>` (1.20.0, FW-39) | The selected entity's own name, not the root's label — `Term: News`, `Post: Hello world!` — read through an INJECTED resolver (`get_term`/`get_post` in production) so the pure harness holds this behaviour with a fake one. A deleted entity reads `term 34 (not available)` / `post 1692 (not available)`; a non-numeric argument (hand-wire only) falls back to the bare token. See [`docs/tag-reference.md`](tag-reference.md#src-option-values) for the wire and [`CONTEXT.md`](../CONTEXT.md) for the root-argument model. |
| `src` unset, no `terms` step | *(omit — no `from` clause)* |

**The source is read as a CHAIN, not as a token** (1.17.0, [#83]). `src` may hold a bare legacy
token or chain wire (`view;refs,office`), and a chain's root sits *inside* the value, so a raw
token compare structurally could not find it. `bws_build_preview_label()` reads through
`bws_fold_chain_from_options()` — the single reading the factory, the render arms and the
list-mode reveal all take — so the preview cannot come to disagree with what renders. Three
consequences:

- A legacy flat option set and its chain-wire twin preview **identically**
  (`src:ref|ref:rel|srcTermIn:cat` ≡ `src:refs,rel;terms,cat`).
- A chain that hops more than once emits **one segment per step**: `['phone' from Ref 'staff' Ref 'office']`. The flat spelling could hold only one of each, so there is no legacy twin for this shape. **Stored order holds WITHIN a step kind, and the kinds are GROUPED rather than interleaved** — the namer runs `refs`, then `rows`, then `terms`, so `rows,team_members;refs,lead_ref` reads `Ref 'lead_ref' Rows 'team_members'`. Inherited from the flat era, where a tag held at most one of each and the question could not arise; pinned in `preview-label-test.php` so the grouping is a known shape rather than a surprise. Undoing it is one walk over the steps emitting as it goes, which moves the `terms` arrow rule and every pinned mixed chain with it.
- An **argless** step warns rather than being described. `src:terms` with no taxonomy renders
  nothing (the engine short-circuits), so it reports `⚠ No taxonomy set` — the same answer its
  flat sibling gives.

**One namer builds these segments for all three previews** (1.17.0, [#102]). `bws_preview_source_segments()` takes the chain and returns the ordered segments; the base builder, the join slot walk and the try_ slot walk all read it (the slot walks through `bws_try_preview_source_part()`, the SLOT door onto it, which took a flat triple until the slot seam hands over chain wire — FW-71). A source is one concept, so a vocabulary change lands in one place rather than reaching the three previews at three different times.

**A container wanting different text takes a PARAMETER, never its own literal** — the `$allow_same` precedent on the slot read builder. Two switches reach the previews, each a real difference above rather than a preference (a third, `site`, exists for the table's unavailable-root text; no preview of a tag's slots turns it off, because a site slot is a source like any other and a slot that named nothing for it read as an unconfigured one, #79):

| Switch | Off for | Why |
|---|---|---|
| `named_current` | base tags (on for slots) | A slot's source appears in a LIST and needs a visible anchor (`Current, Ref 'rel'`); a base tag's bare source is exactly what "no `from` clause" means |
| `roots` | slots | A slot's source cannot BE a registered root yet (FW-71), so naming one would print a segment for wire no slot can hold |

**The switches gate NAMING, never CHECKING.** The inert-chain detection below runs above all three, `roots` included — the slot door turns that one off, so a check placed under it would silently stop flagging on every slot.

A **missing** step argument is REPORTED, not rendered: the namer hands back the step's slug and each caller words it (`⚠ No ref key set` on a base tag, `B no ref` in a slot).

**One slot shape reads differently for the convergence**, deliberately: a slot with `src:site` AND a `srcTermIn` previewed `→ <Tax> Term` before 1.17.0 and previews only `Site` now. Reading through the shared chain means the preview inherits what the render arms do with that pair — the site read wins and the term step is dropped — so the old text described a hop that has never happened. The pair is hand-edit-only (`srcTermIn` registers `show_if src: not:site`), and a preview that disagrees with what renders is worth less than the segment that does not.

## Field part

Template-specific. Missing required input triggers a warning instead of the field part.

**Convention** (consistent across base + try_ previews):
- Template label leads when the template has multiple modes that need disambiguation (`Content`, `Image Alt Text`, `Image Caption`, `Image Title`).
- Mode-value or quoted user identifier follows after a colon (`: Excerpt`, `: 'body_text'`, `: Featured`).
- Default-mode collapse: when the only configured mode is the template default, drop the colon segment (e.g. `[Content]` for `use:content`).
- `text` has no template label — bare key (`'X'`) or `Title` is unambiguous on its own.
- Mode-value keywords capitalized: `Title`, `Excerpt`, `Content`, `Featured`. User identifiers wrapped in straight single quotes.

| Template | Condition | Field part |
|---|---|---|
| `text` | `key:X` set | `'X'` |
| `text` | `use:title` | `Title` |
| `text` | `fixed:X` set (the fixed read, FW-141) | `“X”` — the author's text is a display value, so curly quotes. No meta key needed |
| `text` | `use:fixed` + `fixed` unset | *(missing — triggers warning: `Fixed text not entered`)* |
| `text` | `key` unset + `use` unset | *(missing — triggers warning)* |
| `content` | `use` unset (default) | `Content` |
| `content` | `use:excerpt` | `Content: Excerpt` |
| `content` | `use:key` + `key:X` | `Content: 'X'` |
| `content` | `use:key` + `key` unset | *(missing — triggers warning)* |
| `image` (`as:alt`) | `use:featured` | `Image Alt Text: Featured` |
| `image` (`as:alt`) | `key:X` set | `Image Alt Text: 'X'` |
| `image` (`as:caption`) | `use:featured` | `Image Caption: Featured` |
| `image` (`as:caption`) | `key:X` set | `Image Caption: 'X'` |
| `image` (`as:title`) | `use:featured` | `Image Title: Featured` |
| `image` (`as:title`) | `key:X` set | `Image Title: 'X'` |
| `title` | — | `Title` (always) |
| `email` | `key:X` set | `Email: 'X'` |
| `email` | `key` unset | *(missing — triggers warning: `field key`)* |
| `email` / `phone` | `fixed:X` set (the fixed read, FW-141) | `Email: “X”` / `Phone: “X”` — the tag label stays (unlike `text`, which has none), the typed value follows in curly quotes. No field key needed |
| `email` / `phone` | `use:fixed` + `fixed` unset | *(missing — triggers warning: `Fixed email not entered` / `Fixed phone number not entered`)* |
| `phone` | `key:X` set | `Phone: 'X'` |
| `datetime`, `datetime_` | — | *(see datetime section below)* |

## Warnings

Warnings replace the **entire** preview. Collect all missing required items; join with `, `; last two items use ` or `. Fallback append still applies after the warning.

| Missing items | Warning |
|---|---|
| `ref` only | `⚠ No ref key set` |
| `key` only | `⚠ No meta key set` |
| `tax` only | `⚠ No taxonomy set` |
| `field key` only (`email`) | `⚠ No field key set` |
| `fixed` text only (`text`, `email`, `phone` fixed read) | `⚠ Fixed text not entered` (`Fixed email not entered`, `Fixed phone number not entered`) — its own clause, not a `No … set` item; beside other missing items it appends: `⚠ No ref key set; fixed text not entered` |
| `ref` + `key` | `⚠ No ref key or meta key set` |
| `ref` + `tax` | `⚠ No ref key or taxonomy set` |
| `tax` + `key` | `⚠ No taxonomy or meta key set` |
| `ref` + `tax` + `key` | `⚠ No ref key, taxonomy, or meta key set` |
| `rows` step with no repeater field | `⚠ No repeater field set` (1.17.0) |

### Inert-chain warning (a source that cannot resolve)

Distinct from the missing-input warnings above: the source is not missing an input — it names vocabulary that resolves to **nothing anywhere**, so the tag renders empty whatever else is set. Added in 1.17.0 ([#105](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/105)); base tags had no signal for this at all before, because an unnamed root emits no segment and `{{text src:currnet|key:x}}` previewed exactly like a bare `{{text key:x}}`. [ADR 0004](adr/0004-serialized-tag-string-human-readable.md) makes that wire hand-authorable, which is exactly how an author produces it.

Checked **before** the missing-input pass, which it replaces: listing the other gaps beside an inert source sends the author to the wrong repair first. Fallback still appends. Wording owner: `bws_preview_inert_warning()`; detection: `bws_preview_source_segments()`'s `$inert` out-param.

| Condition | Base warning | Slot fragment |
|---|---|---|
| Unknown step slug, any position (first one named) | `⚠ Unknown source step 'bogus'` | `B unknown source step 'bogus'` |
| Unregistered root token | `⚠ Unknown source 'currnet'` | `B unknown source 'currnet'` |
| Retired source token (`BWS_FOLD_RETIRED_SRC_TOKENS`) | `⚠ Source 'related_post' is no longer supported — run the Tag Converter` | `B source no longer supported — run the Tag Converter` |
| A DECLARING root with no argument (1.20.0, FW-39) — e.g. bare `src:term`, `src:post` or `src:media`, hand-wire only | `⚠ Term: nothing selected` / `⚠ Post: nothing selected` / `⚠ Media: nothing selected` | `B nothing selected` |

A root outranks a step behind it: the factory consumes the root first, so a chain with both
fails there, and naming the step would send the author past the fault. On a slot the inert
warning reports **alone**, as a skipped slot's reason does — the slot reads nothing whatever its
key says.

**All three are decidable from the WIRE alone, with no per-template knowledge**, and that bound
is what the list is built to. Three things therefore **never** flag:

- **An ambient root.** What the ambient entity is on a given request is not knowable at parse time, so
  guessing would cry wolf on every ordinary tag.
- **A registered but UNOFFERED root.** Offering is not resolving; a source an integrator stopped
  offering still renders. (Gating this on `is_selectable_root()` is the named trap, pinned by
  mutation in the harness.)
- **A well-formed source no arm consumes YET** — a `rows` step with its repeater field set, on a family whose arm has not landed. Unimplemented is not inert: `{{table}}` wants a repeater row as its read context, and on a fanning tag it concatenates like any other step. Flagging it would encode a per-template fact with a shelf life, and that shelf life has now expired once — `{{text}}` consumes a `rows` step since 1.21.0 (FW-74), and no sentence here had to move. The step is NAMED since the same release (the `rows,<field>` segment row above), which is a separate fact: what changed is that the step is offerable, so an author has something to read back.

The internal tokens `current`, `site` and `ref` never flag — they resolve. `post` and `term` are internal tokens too, but BOTH are also declaring roots (1.20.0, FW-39): a *bare* `post`/`term` is that argument left unfilled, and the row above (`A DECLARING root with no argument`) is what fires for it — not this silence.

**A fourth silence, which is a PRECEDENCE not a rule about sources:** on a COMBINING container a
slot that states a source and no read is UNCONFIGURED, and the seam skips it before anything looks
at its chain — so `{{join A:src(bogus,x)}}` says nothing at all. That is the in-progress silence
holding, and the same slot warns the moment a read is stated. A SELECTING container has no such
state (an absent read carries over), so `try_text` flags it immediately.

**Detection sits OUTSIDE every display switch**, including `roots`. That switch means "do not
*name* a registered root", not "do not *check* one", and the slot door turns it off — a check
placed under it would silently stop flagging on every slot.

**A second, larger hole is not this warning's to fix.** The preview is built ONLY where resolution
came back empty, and an unresolvable source on a base `{{text}}` does **not** resolve empty today —
it falls through to the ambient entity and reads it (measured 2026-08-15: `{{text src:currnet|use:key|key:name_first}}`
renders the current post's `name_first`, and so do the retired-token and unknown-step spellings;
`{{phone}}` on the same chain correctly renders nothing). So on those tags the author sees a
plausible wrong value and no warning at all. Those are two [I15] leaks at two layers, and they are different reads — an unidentifiable source
token reads the AMBIENT entity ([#75](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/75)), while an unknown step slug is silently DROPPED and the
chain's PREFIX is read ([#109](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/109)); this warning is correct about the wire and appears wherever the tag previews at all,
which is every tag whose read is genuinely empty. `fold-test-matrix.md` §F14.18–22 keys its rows on
a field nothing carries for exactly this reason.

**Accepted hole:** `{{image}}` in an output-attribute mode (`as:url` / `as:id`) carries no
warning, because the preview text *is* the attribute value and a bracket string breaks the
element. Pre-existing and unchanged — image already misses `No meta key set` the same way. Only
an editor-side control notice could reach it, which is a different mechanism.

## Datetime preview

Datetime tags compute a live preview from the current time rather than a static label. The `as` option controls label prefix and range-end offset. The preview value is formatted using the same formatter and options (`format`, `timeSep`, `rangeSep`, etc.) the tag uses at render time.

| `as` | Single prefix | Range prefix | Range end offset |
|---|---|---|---|
| unset | `Date-Time` | `Date-Time Range` | +1 hour |
| `date` | `Date` | `Date Range` | +1 day |
| `time` | `Time` | `Time Range` | +1 hour |

```
[{prefix} like “{formatted value}” from {context part}]
[{prefix} like “{formatted value}”]   — no context
```

**`{{datetime}}` and `try_datetime`.** The same shape, with the single or range prefix matching what the tag will print. The preview names no field and no verb, so `key:event_date`, `use:published` and `use:now` all read `Date-Time like “…”`, and `key:a;b` and `use:key;now|key:a` both read `Date-Time Range like “…”`. A tag with no read at all is not a fault: it still previews, because a bare datetime tag reads the ambient date. The two old tags keep their fixed single or range prefix. `try_datetime` builds the same part behind `Try`, and a source that varies across its slots lists them as every other `try_` datetime does. Each of its slots states its own read, and the single or range prefix is slot A's: a slot with no read of its own reuses the previous slot's, so it previews as the read it reuses, and a slot A with no read previews as a tag with no read. A later slot that reads a range under a single slot A still previews as single.

### Datetime read warnings

A configuration the tag forgives at render raises a warning instead of the sample, for `{{datetime}}` and `try_datetime` only (`⚠ Try: …` on the latter). Like the other warnings it replaces the whole preview, the fallback still appends, and several clauses join with `; `. On `try_datetime` each slot is checked on its own and its clauses open with the slot's letter (`⚠ Try: B: 2 field reads but only 1 field key set`); two slots that warn join with `; ` too (`⚠ Try: A: …; B: …`). A slot that reuses the previous slot's read raises none of its own, because the slot that states the read already has. The preview exists only when every attempt read empty, so a chain whose other attempt resolves shows its value and no warning. Each describes what the author set and what the tag did with it. The deciding rules and the wording live with the code (`bws_datetime_reads()` and `bws_datetime_fault_text()`).

| What the author set | Warning |
|---|---|
| A third field joined with `+` (`key:a+b+c`) | `⚠ Only a date and a time can be joined with +, so extra parts are ignored` |
| A field read with no field key at all (`use:now;key` and no `key`), or a `key` entry left empty (`key:a;`) | `⚠ No field key set for read 2` (`for reads 1, 2` for more than one) |
| More field reads than field keys, some set (`use:key;key;now` with `key:a`) | `⚠ 2 field reads but only 1 field key set` |
| More field keys than field reads (`use:now;key` with `key:a;b`) | `⚠ 1 field read but 2 field keys set, so extra keys are ignored` |

Like every label here it is built only when the tag reads empty, so a configuration that still resolves to a value (an ignored third field, or surplus keys) shows its value and no warning here; the read control's own notice names those two in the tag's settings instead ([editor-controls.md](editor-controls.md#datetime-read-control)). A name in `use` that is neither `key` nor a verb is dropped without a warning.

### Text read warnings

A `{{text}}` whose `key` carries more than one field reads the first and warns about the rest, the same way a datetime tag warns about what it forgave: the warning replaces the whole preview, the fallback still appends, and two clauses join with `; `. The deciding rule and the wording live with the code (`bws_text_first_read_options()` and `bws_text_fault_text()`).

| What the author set | Warning |
|---|---|
| A second read (`key:a;b`) | `⚠ Only one field can be read here, so the extra reads are ignored` |
| A field joined with `+` (`key:a+b`) | `⚠ Fields cannot be joined with + here, so the extra part is ignored` |

Like every label here it is built only when the tag reads empty, so a `key` whose first field has a value shows that value and no warning. A `title` or `fixed` read has no `key` to guard. An empty first read (`key:;b`) is the ordinary `⚠ No meta key set`.

## Examples

| Tag | Preview |
|---|---|
| `{{text key:body_text}}` | `['body_text']` |
| `{{text src:ref\|ref:rel_post\|key:body_text}}` | `['body_text' from Ref 'rel_post']` |
| `{{text use:title}}` | `[Title]` |
| `{{text src:ref\|ref:rel_post\|use:title}}` | `[Title from Ref 'rel_post']` |
| `{{text fixed:Varsity}}` | `[“Varsity”]` |
| `{{text src:ref\|ref:rel\|fixed:Read more}}` | `[“Read more” from Ref 'rel']` |
| `{{text srcTermIn:category\|key:body_text}}` | `['body_text' from Category Term]` |
| `{{text src:ref\|ref:rel_post\|srcTermIn:category\|key:body_text}}` | `['body_text' from Ref 'rel_post' → Category Term]` |
| `{{text src:refs,rel_post;terms,category\|key:body_text}}` | `['body_text' from Ref 'rel_post' → Category Term]` *(the chain-wire twin of the row above — identical by construction)* |
| `{{text src:refs,staff;refs,office\|key:phone}}` | `['phone' from Ref 'staff' Ref 'office']` *(one segment per step; inexpressible in the flat spelling)* |
| `{{text src:refs(terms),person\|key:name}}` | `['name' from Ref Terms 'person']` *(a hop that lands on terms)* |
| `{{text src:external\|key:sku}}` | `['sku' from External Post]` *(a registered source as the root, named by its own label)* |
| `{{text src:external;refs,office\|key:phone}}` | `['phone' from External Post Ref 'office']` |
| `{{text}}` | `[⚠ No meta key set]` |
| `{{text src:terms\|key:sku}}` | `[⚠ No taxonomy set]` |
| `{{text srcTermIn\|key:body_text}}` | `[⚠ No taxonomy set]` |
| `{{text src:ref\|srcTermIn\|key:body_text}}` | `[⚠ No ref key or taxonomy set]` |
| `{{title src:ref\|ref:rel_post}}` | `[Title from Ref 'rel_post']` |
| `{{content}}` | `[Content]` |
| `{{content use:excerpt}}` | `[Content: Excerpt]` |
| `{{content use:key\|key:body_text}}` | `[Content: 'body_text']` |
| `{{content use:key\|key:body_text\|src:ref\|ref:rel_post}}` | `[Content: 'body_text' from Ref 'rel_post']` |
| `{{image as:alt\|key:hero}}` | `[Image Alt Text: 'hero']` |
| `{{image as:caption\|use:featured}}` | `[Image Caption: Featured]` |
| `{{image as:title\|key:hero}}` | `[Image Title: 'hero']` |
| `{{image as:url\|key:hero}}` | *(no preview — excluded)* |
| `{{email key:contact_email}}` | `[Email: 'contact_email']` |
| `{{email src:site\|key:org_email}}` | `[Email: 'org_email' from Site]` |
| `{{email}}` | `[⚠ No field key set]` |
| `{{email fixed:info@example.com}}` | `[Email: “info@example.com”]` |
| `{{phone fixed:555-867-5309}}` | `[Phone: “555-867-5309”]` |
| `{{email use:fixed}}` | `[⚠ Fixed email not entered]` |
| `{{datetime key:event_date}}` | `[Date-Time like “November 18, 2026 1:44 PM”]` |
| `{{datetime key:start_dt;end_dt\|as:date}}` | `[Date Range like “November 18–19”]` |
| `{{datetime use:key;now\|key:event_date}}` | `[Date-Time Range like “November 18, 1:44–2:44 PM”]` |
| `{{datetime use:published}}` | `[Date-Time like “November 18, 2026 1:44 PM”]` |
| `{{datetime key:event_date+start_time+end_time}}` | `[⚠ Only a date and a time can be joined with +, so extra parts are ignored]` |
| `{{datetime use:now;key}}` | `[⚠ No field key set for read 2]` |
| `{{datetime use:key;key;now\|key:a}}` | `[⚠ 2 field reads but only 1 field key set]` |
| `{{try_datetime A:key(a;b)}}` | `[Try Date-Time Range like “November 18, 1:44–2:44 PM”]` |
| `{{try_datetime A:key(a)\|B:key(a;b)}}` | `[Try Date-Time like “November 18, 2026 1:44 PM”]` (slot A's read decides) |
| `{{try_datetime A:key(a;b)\|B:src(parent)}}` | `[Try Date-Time Range like “November 18, 1:44–2:44 PM” from Current, Current Parent]` (slot B reuses A's read) |
| `{{try_datetime A:key(x)\|B:use(key;key;now);key(a)}}` | `[⚠ Try: B: 2 field reads but only 1 field key set]` |
| `{{datetime_single as:date}}` | `[Date like “April 24, 2026”]` |
| `{{datetime_single as:time\|src:ref\|ref:event_date}}` | `[Time like “2:20 PM” from Ref 'event_date']` |
| `{{datetime_range as:date\|src:ref\|ref:event}}` | `[Date Range like “April 24 – April 25” from Ref 'event']` |
| `{{text src:ref\|ref:rel_post\|key:body_text\|fallback:Untitled}}` | `['body_text' from Ref 'rel_post' (fallback: “Untitled”)]` |
| `{{image use:featured\|as:alt\|fallback:media,77}}` | `[Image Alt Text: Featured (fallback: “Team photo”)]` (the attachment's title; `Media #77` when untitled; a bare `fallback:77` previews the same) |

## try_ tag previews

`bws_build_try_preview_label()` walks slots 1-5, applies carry-forward (slot ≥2 empty fields resolve `same` against the prior slot's canonical value), then detects uniformity across two dimensions (field-part, source-part) and renders one of four shapes.

**Conventions** (consistent with base previews):
- Template-name labels: `text` has no label (default). `content`/`image`/`email`/`phone` always include label. `image` appends the mode's label per `as` (`bws_image_preview_modes()`). `title`/`permalink` use bare template name. `email`/`phone` use bare `Email` / `Phone`.
- Mode-value keywords capitalized: `Title`, `Excerpt`, `Content`, `Featured`.
- User-supplied identifiers wrapped in straight single quotes: `'meta_key'`, `'rel_post'`.
- `from` precedes source segments. `Current` rendered explicitly only when source list contains a varying mix that needs the anchor. The anchor stays the bare word `Current` even though the Source dropdown's row reads "Current Context" (1.20.0); why the two surfaces take different words is stated at the emit site, `bws_preview_source_segments()` in [`preview-helpers.php`](../includes/helpers/preview-helpers.php).
- Datetime templates render base shape (`<Date|Time|Date-Time> like "X"`) then optional source list. `try_datetime` takes the prefix from slot A's read and raises the [datetime read warnings](#datetime-read-warnings) per slot, as `⚠ Try: <slot letter>: …`.
- Single slot at template default for `content`/`image` collapses to bare `[Try Content]` / `[Try Image Alt Text]`.
- Image excluded for `as:url` / `as:id` (bracket string would break HTML attribute). Permalink excluded entirely (URL context).

| Slot pattern | Preview shape (text) | Preview shape (content/image) |
|---|---|---|
| Single slot, template default (no override) | n/a (text needs key) | `[Try Content]` (content `use:content` default) |
| Uniform field, uniform source | `[Try 'body_text']` | `[Try Content: 'body_text']` |
| Uniform field, varying sources | `[Try 'body_text' from Current, Ref 'rel_post']` | `[Try Content: 'body_text' from Current, Ref 'rel_post']` |
| Uniform source, varying fields | `[Try 'a', 'b', 'c']` | `[Try Content: Excerpt, 'body_text', 'summary']` |
| Mixed (both vary) | `[Try 'a' from Current, Title from Ref 'rel']` | `[Try Image Alt Text: 'hero', Featured from Ref 'rel']` |
| Datetime varying sources | n/a | `[Try Date like "April 24, 2026" from Current, Ref 'event_date']` |
| `try_title` (always) | n/a | `[Try Title]` (with optional ` from <source list>`) |
| `try_email` / `try_phone` configured | n/a | `[Try Email: 'contact_email']` / `[Try Phone: 'tel']`; a fixed attempt reads `[Try Email: “info@example.com”]`, and one with nothing typed warns `⚠ Try: A fixed email not entered` / `fixed phone number not entered` |
| `try_email` / `try_phone` empty key | n/a | `[⚠ Try: A no key]` (a key read needs one; `fixed` is the only no-key read) |
| Fixed-text attempt (FW-141 03) | `[Try “Varsity”]`; beside a field attempt `[Try 'nickname', “Team”]` — the author's text in curly quotes, as on `{{text}}` and a join slot | n/a |
| `try_image` attempt rooted at a media item, whatever its `use` and key | `[Try Image Alt Text]`; no `no key`, because the media item read needs none | n/a |
| Fixed-text attempt, no text entered (`use(fixed)`) | `[⚠ Try: A fixed text not entered]` — no key is asked for | n/a |
| All slots empty | `[⚠ Try: no slots configured]` | same |
| Per-slot warnings | `[⚠ Try: A, C misconfigured]` | same |
| Slot with an incomplete step | `[⚠ Try: B no taxonomy]` / `[⚠ Try: B no ref]` / `[⚠ Try: B no repeater field]` (1.17.0 — a step with no argument; the seam skips it rather than reading the un-stepped entity, and names which step is unfinished). When it is the ONLY slot, the reason replaces `no slots configured`, which would otherwise be actively misleading | same |
| Slot carrying over with nothing to carry over | `[⚠ Try: B no previous source]` (1.17.0 — a `same` root where no earlier slot resolved) | same |
| Image `as:url` / `as:id` | *(no preview — excluded)* | — |
| `try_permalink` | *(no preview — excluded)* | — |

Trailing `(fallback: "X")` appended whenever `fallback` option is set, matching base preview behavior.

A slot warns `⚠ <L> no key` when its read needs a field key and has none, which is exactly when the rendered tag skips it as unconfigured ([#24](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/24)). So `try_email` / `try_phone` ([#32](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/32), 1.11.0), which always read a key, warn on every empty-key slot, while `content` at its default read never asks for one.

## join preview

`{{join}}` is the standalone COMBINING tag (up to `BWS_JOIN_MAX_SLOTS` text slots, all non-empty values assembled into one string). Unlike `try_` (a fallback chain — first non-empty wins), join combines **every** slot, so its preview lists all configured slot fields rather than describing a chain. Built by `bws_build_join_preview_label()`.

**Slot walk** matches `bws_join_callback()`: a slot is "real" iff it has a `key` OR a non-default `use`; `src`/`ref` carry forward (`same`/'' takes the prior resolved source), `key`/`use` never do. Each real slot contributes a quoted key (`'name_first'`), `Title`, or — for a fixed-text slot (FW-141 02) — the author's own text in curly quotes (`“Team”`, same convention as the base tag's fixed preview); a non-current source is appended per-slot (` from Ref 'rel'`; under a tag source a slot with no source of its own is unmarked and `current` reads ` from Current`) whenever the slot's own chain names one, even for `fixed` — the source part is read off the slot's wire independently of the field part, and a fixed slot's own chain, though unread at render, still displays (the author configured it, and the preview shows configuration, not what the render seam ignores).

**Assembly annotation.** The `Join` prefix leads. Then:

| Mode | Shape |
|---|---|
| Separator, default `', '` | `[Join {field list}]` (default separator unremarkable — not shown) |
| Separator, custom separator | `[Join {field list} (sep: “X”)]` (read from the `valueSep` wire key, renamed from `sep` in 1.16.0/FW-52; the annotation label word is a build-session decision — see the join-sep-rename handoff) |
| Template (`format` set) | `[Join “{substituted format}”]` — the format quoted with each `%N` replaced by its slot's field part (source annotation inline: `'full_name' from Ref 'student'`); an unbound `%N` stays literal, so the author sees the leftover (render reads it as an empty value and prints nothing for it); `%%` shows as `%`, as render prints it; `~…~` group delimiters shown as typed |

**Warnings** replace the field list, prefixed `⚠ Join:`, joined with `, `:

| Condition | Warning fragment |
|---|---|
| `src:ref` slot, no `ref` | `<L> no ref` |
| key-mode slot, no `key` | `<L> no key` |
| `fixed`-mode slot, no text entered | `<L> fixed text not entered` (FW-141 02 — the fixed read's own twin of "no key"; a slot has no key to name so only its text can be missing) |
| Template mode, no `format` | `no format set` |
| Slot with an INCOMPLETE `terms` step (no taxonomy) | `<L> no taxonomy` (1.17.0) |
| Slot with an INCOMPLETE `refs` step (no relationship field, and nothing carried over to take one from) | `<L> no ref` (1.17.0) |
| Slot with an INCOMPLETE `rows` step (no repeater field) | `<L> no repeater field` (1.17.0) |
| Slot whose source is `same` with no earlier slot resolved | `<L> no previous source` (1.17.0) |

### Slots are named by LETTER, and details collapse when slots disagree

`<L>` above is the slot's **letter** — `A`, `B`, `C`, … — on BOTH multislot brackets. **`slot N` retired in 1.17.0** ([#105](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/105)): the letter is the wire key the author reads in `A:src(…)` and the header the control configured the slot under, so a number was a third spelling of one thing. No container NOUN either (`Field A` / `Attempt B` as the control headers say) — the bracket prefix already says `⚠ Join:` / `⚠ Try:`, and a noun would be the second time one label names the container. `{{table}}`'s placeholder note takes the same letters-only form ([§`{{table}}` preview](#table-preview)).

The **collapse rule** — list every slot with a problem, keep the detail only while there is ONE
problem to describe. Owner: `bws_slot_warnings_text()`.

| Shape | Preview |
|---|---|
| One slot | `[⚠ Try: B no taxonomy]` |
| Several slots, one distinct issue | `[⚠ Join: A, C no key]` |
| Several slots, two or more distinct issues | `[⚠ Try: A, B, C misconfigured]` |
| Tag-level warning beside slot warnings | `[⚠ Join: A, C no key, no format set]` |

Detail survives only while there is one act to name; spelling out disagreeing details reads as a
wall on a five-slot tag, and the author opens the slots either way. Letters are listed in WIRE
order, not the order the walk raised them (skips come from the walk pass, per-slot gaps from a
second pass over the resolved slots).

**Tag-level warnings** (join's `no format set`) append unchanged and never count toward the
distinct-detail test. The rule is about slots disagreeing with each other, and a one-press fix
should not cost the author the other diagnosis.

The rule applies to EVERY slot warning, old and new. Splitting it would give one bracket two
grammars.

**`slot N source not supported` was RETIRED in 1.17.0** ([#104](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/104)),
and it is worth knowing why rather than merely that. It flagged a slot whose source chain had no
flat spelling — a SECOND step on one axis (`src(refs,a;refs,b)`), or a repeater `rows` step —
because the render seam re-spelled every slot as a flat `src`/`ref`/`srcTermIn` triple and refused
what it could not hold. The seam hands the whole chain on now, so such a slot RESOLVES and its
source is named the way any other slot's is, one segment per step. The wording is gone from the
plugin: an author who saw it before 1.17.0 and comes back to the same tag now sees the source
described instead.

What that did NOT retire is the general shape of the signal. A skipped slot and a slot that resolves
to nothing both print nothing, so the preview stays the only place an author can see which happened —
which is why the four reasons below still speak. FIVE skip reasons remain — four survived the seam
change and `no repeater field` arrived with it — but only FOUR of the five SPEAK, so a count has to
say WHICH: a "four" is stale where it counts REASONS and right where it counts what the preview
PRINTS. Each comes from `bws_fold_slot_chain_options()`'s returned `skip`, never from a
second copy of the skip rule in the preview. An UNCONFIGURED slot (no read yet, combining container)
is the silent fifth: that is a normal in-progress state, and flagging it would fire on every
half-built join.

**`<L> no taxonomy`**, **`<L> no ref`** and **`<L> no repeater field`** name an INCOMPLETE step, and are separate from
"unsupported" because they name what is MISSING rather than what cannot be expressed. Such a step is
expressible — it just is not finished — and the seam skips it deliberately: an empty argument is how
"no step" is spelled, so flattening it would make the slot read the UN-STEPPED entity and return a
plausible WRONG value rather than nothing. The slot's own control warns in parallel ("This
*&lt;noun&gt;* will be skipped unless a field/taxonomy is set"), so the two surfaces agree on the
promise.

One asymmetry between the two, and it is the reason the seam reports the step's SLUG rather than a
bare `step`: an argless `refs` step is COMPLETE when the carry supplies its field (`3-src:ref` with
no `3-ref` steps through an earlier slot's relationship), so it is flagged only when nothing was ever
carried. An argless `terms` step has no such carry-over and is always unfinished. Deriving which
noun to print from the slot's chain would be a second copy of the skip rule, which is what routing
both previews through the seam exists to prevent.

**`<L> no previous source`** covers a `same` root with nothing to be the same AS — every earlier
slot skipped, so there is no carried source. Kept apart from the incomplete-step reasons because
what is missing is not in THIS slot: the author-facing answer is finish an earlier slot, not finish
this one. Reachable in a COMBINING container, where an unconfigured read skips a slot
without feeding the carry.

A SKIPPED slot reports its skip reason ALONE — the per-slot warnings above (`no key`, `no ref` for a
resolved slot) are not also emitted for it. The slot will not read anything, so its field key is not
what the author should go and fix.

Nothing configured at all → **no preview** (empty string; GB shows its own placeholder). Trailing `(fallback: “X”)` appended whenever `fallback` is set.

| Tag config | Preview |
|---|---|
| `{{join key:name_first\|2-key:name_last}}` | `[Join 'name_first', 'name_last']` |
| `{{join key:name_first\|2-key:name_last\|valueSep: }}` | `[Join 'name_first', 'name_last' (sep: “ ”)]` |
| `{{join use:title\|2-key:role}}` | `[Join Title, 'role']` |
| `{{join mode:template\|format:%1 (%2)\|key:name_first\|2-key:name_last}}` | `[Join “'name_first' ('name_last')”]` |
| `{{join mode:template\|format:%1 / %2\|src:ref\|ref:student\|key:full_name\|2-src:current\|2-key:role}}` | `[Join “'full_name' from Ref 'student' / 'role'”]` |
| `{{join key:name_first\|2-src:ref\|2-ref:rel_post\|2-key:role}}` | `[Join 'name_first', 'role' from Ref 'rel_post']` |
| `{{join mode:template\|key:name_first}}` | `[⚠ Join: no format set]` |
| `{{join src:ref\|key:name_first}}` | `[⚠ Join: A no ref]` |
| `{{join key:name_first\|2-key:name_last\|fallback:—}}` | `[Join 'name_first', 'name_last' (fallback: “—”)]` |

The rows above are **legacy flat wire** (`2-key`), which is why their format tokens are `%1`. The same tags in FOLDED form preview identically — both preview builders walk the same seam the renderer does, and the seam dual-reads eras:

| Tag config (folded) | Preview |
|---|---|
| `{{join A:key(name_first)\|B:key(name_last)}}` | `[Join 'name_first', 'name_last']` |
| `{{join mode:template\|format:%A (%B)\|A:key(name_first)\|B:key(name_last)}}` | `[Join “'name_first' ('name_last')”]` |
| `{{join mode:template\|format:%1 (%2)\|A:key(name_first)\|B:key(name_last)}}` | same — the DIGIT token spelling is read forever, on folded wire too |
| `{{join mode:template\|format:%A %%B %K\|A:key(name_first)}}` | `[Join “'name_first' %B %K”]` — `%%` shows as `%`, and a letter past the container's slot maximum is not a token |
| `{{join A:fixed(Varsity)}}` | `[Join “Varsity”]` — a fixed-text slot alone (FW-141 02); curly-quoted like the base tag's own fixed preview, and no key to name |
| `{{join A:key(name_first)\|B:fixed(Team)}}` | `[Join 'name_first', “Team”]` — fixed beside a keyed field slot |
| `{{join A:use(fixed)}}` | `[⚠ Join: A fixed text not entered]` — `use(fixed)` with no text yet is the field-pending state, warned same as an empty key |
| `{{join mode:template\|format:%A (%B)\|A:fixed(Varsity)\|B:key(name_last)}}` | `[Join “Varsity ('name_last')”]` — template mode substitutes a fixed-text slot's text bare, since the format is already wrapped in quotes |

<a id="table-preview"></a>
## `{{table}}` preview

`{{table}}` has **no bracketed label**: nothing in `bws_build_preview_label()` handles it. The editor shows a real table or a placeholder table, built in PHP by `bws_table_callback()` when the request carries `bwsEditorPreview`. JS cannot make the choice, because GB's replacement route returns one string per tag and nothing in `assets/js` reads it; the only script that touches the result, `assets/js/table-editor-style.js`, styles the table already in the canvas from its `data-bws-table-style` attribute and decides nothing.

| State | Editor shows |
|---|---|
| The source chain yields rows | The real table, exactly as the front end renders it, empty cells included |
| The chain resolves but yields no rows | The real table with an empty body (the header row, when there is one) |
| The tag's root is refused, or no column is configured | The placeholder (`bws_table_skeleton()`) |

The front end never shows the placeholder: there, the last two states render nothing, and a placeholder would show visitors invented content.

**The placeholder has the real table's shape and styling, never invented data.** A header row only when the real table's `<thead>` gate would emit one, then three body rows (`BWS_TABLE_SKELETON_ROWS`). Every body cell holds its column's configuration summary. It goes through the same rule builder, scope class and style attribute as the real table, so sizing, stripes, typography and borders show on it. Every configured string is escaped.

**Two marks say it is a placeholder, because either alone misleads.** The table sits in `<div role="group" aria-label="Placeholder: …" style="border:1px dashed currentColor;padding:.5em">`: the dashed outline and the accessible name mark it, but do not say why. The cell text reads as configuration, but alone reads as data. A note line above the table says why: `⚠ Table: <warnings>`.

| Case | Accessible name | Note | Cells |
|---|---|---|---|
| No column configured | `Placeholder: no table columns set` | `⚠ Table: no columns set` | one column reading `No columns` |
| Root refused | `Placeholder: table source not available in the editor` | `⚠ Table: ` + the root's inert-chain warning when the source namer has one (`Unknown source 'bogus'`, `Term: nothing selected`), or the base tag preview's `(not available)` wording for a root argument naming an entity that does not exist (`post 999999 (not available)`), otherwise `source not available in the editor` | each column's summary |

Column problems join the note through `bws_slot_warnings_text()`, the same collapse rule and letters as `{{join}}` ([§Slots are named by LETTER](#slots-are-named-by-letter-and-details-collapse-when-slots-disagree)): `⚠ Table: A no ref, source not available in the editor`. A column dropped for having neither a usable read nor a header still warns there, though it draws no cell.

**One per-column summarizer, shared with `{{join}}`.** `bws_preview_slot_summary()` (`preview-helpers.php`) turns what the render seam made of one slot into `{ text, warning }`, so the join bracket and the placeholder's cells cannot describe a slot two ways. Each container keeps its own walk over its slots, because they seed the carry differently. Cell text follows the join field list: `'name'` for a keyed read, `Title` for an analog, `“Row”` for a fixed read, plus a source part such as ` from Ref 'office'` (or ` from Current`) when the column binds to a source of its own. A column's chain with no root starts at its row, so a hand-written `src(rows,team)` previews as `from Rows 'team'`, never `from Current Rows 'team'`. A column the seam skipped has an empty cell and its warning in the note. Pinned by `preview-label-test.php` (the summary cases, driven with a table column's carry).

| Column | Placeholder cell |
|---|---|
| `A:header(Name);key(name)` | `'name'` |
| `B:header(Fixed);fixed(Row)` | `“Row”` |
| `C:header(Page);use(title)` | `Title` |
| `D:header(Lead);src(inherit;refs);key(city)` | empty; the note gains `D no ref` |

**An author without `unfiltered_html` or `manage_options` sees only GB's fallback, the tag title "Build Table (repeater rows, related posts, terms)".** GB blanks such a user's replacement and skips the tag before our callback or the `generateblocks_dynamic_tag_replacement` filter runs (enforced in GB's `GenerateBlocks_Dynamic_Tags`, not here; [`gb-constraints.md`](gb-constraints.md#dynamic-data-is-suppressed-by-post-source-not-by-tag-name-gb-240) owns GB's trust model). Every user who sees a replacement gets the real table or the placeholder through GB's kses pass (since GB 2.5.1; before it, users with `unfiltered_html` skipped it), which keeps the placeholder's role, accessible name, dashed outline, note and scope class (measured 2026-10-16, a trusted user without `unfiltered_html`) but drops a `<style>` tag, so a styled table carries its rules as a `data-bws-table-style` attribute, which kses keeps, and the editor builds the stylesheet from it (measured 2026-11-16, testbed, GB 2.5.1: the REST replacement for an administrator, with and without `unfiltered_html`, has the attribute and no `<style>`).

The placeholder strings are not translated, as no preview label is. A pinned post or term that does not exist (`src:post,999999`) gets the base tag preview's `(not available)` wording in the note (`⚠ Table: post 999999 (not available)`), through `bws_table_unavailable_root_entity()`, which asks the same namer.

## `{{call}}` preview — intentionally inert (does NOT execute the function)

`{{call}}` (1.12.0) is the **deliberate exception** to the plugin's normal value-preview behavior. Most tags resolve a real value in the editor preview (outside template context). `{{call}}` does **NOT** — it never runs the allowlisted function to build its preview. This is a **safety refusal**, not an oversight:

1. Allowlisted functions are vetted for `isInternal`-safety, **not** purity / idempotency — running them on every editor load / keystroke is unacceptable (a function may write, send mail, hit an API).
2. The loop-correct post id does not exist at editor time, so a run would resolve against the wrong (or no) post and mislead anyway.

So the preview is **config-describing only**, built by the `call` branch in `bws_build_preview_label`:

| Tag config | Preview |
|---|---|
| `{{call fn:my_fn}}` | `[Function: my_fn]` |
| `{{call fn:my_fn\|arg:short}}` | `[Function: my_fn (short)]` |
| `{{call src:ref\|ref:games\|fn:my_fn}}` | `[Function: my_fn from Ref 'games']` |
| `{{call}}` (no `fn`) | `[⚠ No function set]` |

`(arg)` is appended when `arg` is set; the `from <source>` segment reuses the shared context-part machinery (`Current` / `Ref '…'`). A missing `fn` is the bucket-A drift warning ([tag-reference.md §Call tag] failure taxonomy). The live allowlist-membership warning is client-side (the allowlist is JS-available); this PHP path catches the empty-`fn` case. **A contributor must not "fix" this to match other tags by executing the function — the inert behavior is intentional.**

## Tests

Label assembly is pinned by a standalone harness — **no WordPress, no PHPUnit**:

```
php tools/test/preview-label-test.php
```

**Run it after any change to `preview-helpers.php` or to a label shape in this doc.** It asserts `bws_build_preview_label`, `bws_build_try_preview_label`, `bws_build_join_preview_label`, and the sub-builders against the marker/assembly rules above. Datetime labels are pinned with the live-clock sample masked (`like “…”`): prefix, mode, source, fallback and warnings are asserted, the sample value is the datetime format harness's.

Behaviors the harness locks in (correct-by-design, easy to regress):

- **`→` step arrow is positional** — emitted only when the term-step segment *follows* another (`Ref 'x'`, `Rows 'x'` or a named root). Standalone current-post→term drops it: `['sku' from Event Category Term]`, not `… from → …`.
- **Slot ≥2 key-only override is discarded** — an empty `use` on slot N≥2 wipes that slot's `key` (the `use:same` UI hides the key field). A key override only registers when its `N-use` is also sent.
- **`text` try "no slots configured" is unreachable** — slot 1 is always default-filled, so a misconfigured slot-1 trips the missing-key warning first.
