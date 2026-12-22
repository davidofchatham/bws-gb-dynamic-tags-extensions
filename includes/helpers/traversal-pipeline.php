<?php
/**
 * Traversal pipeline engine — the L1-full data-driven step runner.
 *
 * Replaces the O(N×M) source-class explosion (RelatedPost, TermRelatedPost,
 * SecondRelatedPost, PostTermRelatedPost, …) with a pure fold over resolved
 * sources. A source factory (bws_resolve_base_source, T2) produces the base
 * resolved source; this engine steps it through data-driven steps.
 *
 * SPEC Phase 1: this file is the engine only (T1). Factory + call-site rewiring
 * land in later tasks. No load-time side effects — every WP/GB symbol touched
 * lives inside a function that runs at/after the init tag pass.
 *
 * ── Resolved source (SPEC §V2, ADR 0002) ────────────────────────────────────
 * A resolved source is a FLAT associative array: a `kind` plus kind-specific
 * keys. NO class, NO nested payload envelope. Payload varies by kind:
 *
 *   array( 'kind' => 'post',       'id'  => 123 )      // entity kind — traversable
 *   array( 'kind' => 'term',       'id'  => 34 )       // entity kind — traversable
 *   array( 'kind' => 'user',       'id'  => 7 )        // entity kind — traversable
 *   array( 'kind' => 'meta_row',   'row' => array() )  // entity kind — traversable
 *                                                      // + `fields`, its sub-field
 *                                                      // definitions by name, when the
 *                                                      // `rows` step or the enclosing
 *                                                      // loop knows them
 *                                                      // (bws_pipeline_row_fields())
 *   array( 'kind' => 'site' )                          // terminal — namespace implicit
 *   array( 'kind' => 'unresolved' )                    // terminal — refusal, see below
 *
 * Entity kinds (post/term/user/meta_row) carry an id/row and are traversable.
 * site + future query-context kinds are terminal (steps produce nothing from
 * them). An unknown/malformed kind yields an empty step result — silent-empty,
 * never a fatal (SPEC §V2).
 *
 * @package BWS_Dynamic_Tags
 * @since 1.14.0
 * @since 1.17.0 The `unresolved` refusal kind (GH #75 / #76).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The resolved-source kind meaning THE WIRE NAMED A SOURCE THIS RENDER CANNOT USE.
 *
 * A source that is ABSENT legitimately means the ambient entity — that is what a bare
 * tag resolves and what an author spells by leaving the source unset. A source that is
 * PRESENT BUT UNUSABLE is not absence, and answering it with the ambient entity invents
 * a read the wire never asked for ([I15]). This kind is how the factory says so, and it
 * is NAMED rather than left as a null the caller might read as "nothing to see here":
 * the whole defect class is a refusal that was implied by omission.
 *
 * TERMINAL, and refused by FOUR downstream consumers by construction — the engine's
 * input-kind gate, the first-post-id collapse, the kind-filtered id reads and both
 * ambient-analog gates all key off a recognised kind and this is not one. That is why
 * the composite and email/phone read paths need no case for it. Construction refusal is
 * what rotted to produce this defect class, though, so each of the four carries an
 * assertion that the refusal REACHES it (tools/test/traversal-pipeline-test.php); the
 * forthcoming context kinds will add cases to those same switches.
 *
 * A FIFTH LOOKS LIKE ONE AND IS NOT — the render cores' falsy-id guard. What that
 * costs, and where the refusal is caught instead, is bws_base_read_refused()'s
 * (base-shared.php): it is the arms' rule, not this constant's.
 *
 * @since 1.17.0
 */
const BWS_SOURCE_KIND_UNRESOLVED = 'unresolved';

/**
 * Run a resolved-source list through an ordered list of traversal steps.
 *
 * Pure fold, no side effects (SPEC §V9): each step consumes the current source
 * list and produces the next, fanning out (one source → zero or more). The
 * result is a flat list whose kind = the last step's output kind (or the input
 * kind when $steps is empty).
 *
 * Semantics (SPEC §V9):
 *   - Empty $steps            → returns $sources unchanged (passthrough).
 *   - Fan-out                 → multiple results from one step feed all later
 *                               steps; document order preserved (append order).
 *   - Short-circuit           → the FIRST step producing an empty list returns
 *                               array() immediately; later steps never run.
 *   - Per-step limit (1.17.0) → a step carrying `limit` keeps at most that many
 *                               produced sources from EACH input source (per-input,
 *                               #72; the slice runs inside the per-source loop).
 *
 * A step's `limit` is the author's PER-STEP limit (FW-56), a different quantity from
 * the terminal `limit` option: the step limit bounds how far a fan-out spreads
 * (and how much downstream work it multiplies), while the terminal one bounds the
 * VALUE list the caller renders. So the caller still slices the final source list
 * (list mode originates at the plural resolved source, CONTEXT.md §Language
 * "Singular vs fanning sources") — this engine remains composition-blind, and
 * `sep` never reaches it.
 *
 * PER-INPUT, not whole-output (`docs/design-history/per-step-limit.md`
 * §Per-input, not whole-output; fixed here by #72 after the engine shipped the
 * superseded semantic):
 * `limit(1)` on a terms step after a fanning refs step means one term from EACH
 * ref'd post, not one term overall. Three mechanics follow:
 *   - The slice applies per input source, then concatenates — whole-output would
 *     read later inputs and discard everything they produced.
 *   - Order is not symmetric: an earlier step's limit bounds what later steps can
 *     SEE; a later step's limit only bounds what survives.
 *   - The chain's ceiling is the PRODUCT of its step limits, which is why the
 *     legacy-limit migration stamps `1` on every earlier fanning step.
 *
 * `limit` is absent unless it bounds something: `0`/`-1` mean unlimited
 * (the chain compiler and the fold's own emit both normalize them away), so a
 * falsy value here is never read as "limit of zero" — a guard the numeric-0 bug class
 * makes worth stating.
 *
 * The SOURCE GATE (1.18.0, §S48): every emitted source — the initial list and each
 * step's produce — passes $gate BEFORE that position's limit slices, so a gated-out
 * source never consumes limit budget, at ANY position, and an entity failing the
 * gate cannot be a stepping stone (a chain routed through it is cut at that hop).
 * The default is the real gate (bws_is_source_usable, whose PHPDoc owns the axis); the
 * pure harness injects its own predicate instead of shimming capabilities.
 *
 * @since 1.14.0
 * @since 1.17.0 Per-step `limit` (FW-56).
 * @since 1.18.0 $gate — the injected source gate, default bws_is_source_usable.
 * @param array[] $sources Resolved sources (see file header typedef).
 * @param array[] $steps   Ordered steps; each: array( 'type' => 'refs'|'terms'|'rows',
 *                         … , 'limit' => int|null ).
 * @param callable|null $reader Optional field reader injected for testing —
 *                              signature ( array $step, array $source ): array
 *                              returning raw ref-field / term data. Defaults to
 *                              the real WP/ACF read (bws_pipeline_default_reader).
 * @param callable|null $gate   Optional source gate — signature ( array $source ): bool.
 *                              Defaults to bws_is_source_usable (exists + visible).
 * @return array[] Flat resolved-source list; array() if any step empties.
 */
if ( ! function_exists( 'bws_run_traversal' ) ) {
function bws_run_traversal( array $sources, array $steps, $reader = null, $gate = null ) {
	if ( null === $gate ) {
		$gate = 'bws_is_source_usable';
	}
	// Gate the INITIAL list too — a root the viewer may not read is as unusable
	// as one a step produced, and gating only hops would leave depth-0 reads open.
	$sources = array_values( array_filter( $sources, $gate ) );
	foreach ( $steps as $step ) {
		// Per-step limit (FW-56), applied PER INPUT SOURCE (#72). Only a POSITIVE
		// value bounds; 0/-1/absent = unlimited. The gate runs BEFORE the slice
		// (I19): a gated-out source never spends limit budget.
		$step_limit = isset( $step['limit'] ) && is_numeric( $step['limit'] ) ? (int) $step['limit'] : 0;
		$next       = array();
		foreach ( $sources as $source ) {
			$produced = array_values( array_filter( bws_run_step( $step, $source, $reader ), $gate ) );
			if ( $step_limit > 0 ) {
				$produced = array_slice( $produced, 0, $step_limit );
			}
			array_push( $next, ...$produced );
		}
		if ( empty( $next ) ) {
			return array(); // Short-circuit: an emptied step ends the chain.
		}
		$sources = $next;
	}
	return $sources;
}
}

/**
 * Which resolved-source KINDS each step type accepts as INPUT.
 *
 * Lifted out of the three inline guards in bws_run_step() (1.17.0) so the editor can
 * derive what to OFFER from the same list the engine refuses by. A step offered off a
 * source it cannot take authors wire that silently renders nothing — a `terms` step
 * after a `site` root was the live case — and a second list in the control would be
 * the drift the derived config exists to prevent.
 *
 * Keyed by the step type, which since the V9 alignment IS the wire's slug
 * (`refs`/`terms`/`rows`) — one vocabulary, both layers. BWS_FOLD_STEP_TYPES stays
 * the seam for the one fact the slug does not carry: which key a step's argument rides.
 *
 * A kind absent from a step's list is a REFUSAL, not an omission: bws_run_step returns
 * empty rather than attempting the read. Widening one is a behaviour change on the
 * render path first and an editor change second, in that order.
 *
 * @invariant THIS TABLE IS THE WHOLE OF STEP ADMISSION, AND NOTHING ELSE DECIDES IT. A
 * DECLARING root (FW-39) is a real chain root and gets no rule of its own: the factory hands
 * back the same `{kind, id}` shape every other root does, so a step off `term,34` is
 * admitted or refused by this list reading `term` and by nothing about the argument. That is
 * what makes `term,34;refs,<rel>;terms,<tax>` legal with no engine change, and what makes
 * a `terms` step straight off a term root refused — there is no term→term edge, which is
 * this table's answer rather than a root-argument rule. A second gate anywhere, editor or render,
 * would be the drift the derive above exists to prevent; a declaring root's kind being
 * knowable from the wire is BWS_FOLD_PARSE_TIME_ROOT_KINDS' business and changes only WHEN
 * this list is consulted, never what it says.
 *
 * @since 1.17.0
 * @since 1.20.0 The root-argument clause above (FW-39) — no text here changed for it, which
 *               is the point.
 */
const BWS_TRAVERSAL_STEP_INPUT_KINDS = array(
	'refs'   => array( 'post', 'term', 'user', 'meta_row', 'site' ),
	'terms'  => array( 'post' ),
	'rows'   => array( 'post', 'term', 'user', 'meta_row', 'site' ),
	'parent' => array( 'post', 'term' ),
);

/**
 * Execute one traversal step against one resolved source.
 *
 * The step types, spelled as the wire spells them (V9 alignment, 1.17.0):
 *   - refs    : step via an ACF relationship/post_object field → post[], or term[] / user[]
 *               when the step states `(terms)` / `(users)` (a `qualifier`, @since Unreleased).
 *               Valid input kinds: post, term, user, meta_row, site (1.17.0).
 *               Does NOT collapse to the first target — returns EVERY
 *               extracted post id (SPEC §V6 plural fix; contrast the legacy
 *               bws_extract_post_id first-only collapse).
 *   - terms   : step to taxonomy terms via get_the_terms → term[]
 *               Valid input kind: post only.
 *   - rows    : step into a repeater field via get_field → meta_row[]
 *               Valid input kinds: post, term, user, meta_row, site.
 *   - parent  : step to the input's hierarchy parent → one source of the INPUT's kind
 *               (post_parent / the term's `parent`); a top-level item gives array().
 *               Valid input kinds: post, term (@since 1.23.0).
 *
 * Unknown step type, unknown/terminal source kind, or an input kind invalid for
 * the step → array() (SPEC §V2 silent-empty, never fatal).
 *
 * @since 1.14.0
 * @param array $step    array( 'type' => …, … step-specific keys … ).
 * @param array $source  One resolved source (see file header typedef).
 * @param callable|null $reader Injected field reader (test seam); null → real read.
 * @return array[] Zero or more resolved sources of the step's output kind.
 */
if ( ! function_exists( 'bws_run_step' ) ) {
function bws_run_step( array $step, array $source, $reader = null ) {
	$type = $step['type'] ?? '';
	$kind = $source['kind'] ?? '';

	if ( '' === $type || '' === $kind ) {
		return array(); // Malformed step or source.
	}

	if ( null === $reader ) {
		$reader = 'bws_pipeline_default_reader';
	}

	// ONE gate for every step type, off the map the editor also reads. Each arm below
	// keeps the note explaining WHY its list is what it is; what it no longer keeps is
	// its own copy of the list.
	if ( ! in_array( $kind, BWS_TRAVERSAL_STEP_INPUT_KINDS[ $type ] ?? array(), true ) ) {
		return array(); // Unknown step type, or an input kind this step refuses.
	}

	switch ( $type ) {
		case 'refs':
			// Valid input: entity kinds, PLUS site (1.17.0). An ACF options page holds
			// relationship fields like any other field store, and `case 'rows'` below
			// has always accepted site for exactly that reason — so refusing a
			// relationship out of the same store the engine already reads a repeater
			// from was an asymmetry in this allowlist, not a rule. It stayed
			// unreachable while `src:site` and `src:ref` were alternative values of one
			// flat option; a chain (`src:site;refs,x`) makes it authorable, and it
			// would have failed SILENTLY.

			// A step reads the kind it STATES (its qualifier, post when it has none), and the
			// field's definition only confirms it: bws_pipeline_refs_target_kind() answers a
			// kind or null, and a kind that differs from the stated one reads nothing. So a
			// Taxonomy field's term ids never reach the post coercer, and a wrong qualifier is
			// as safe as a missing one. Null (no definition, or a type that names no kind)
			// trusts the statement, which is how plain meta holding term or user ids reads.
			$stated  = bws_fold_step_produces( 'refs', $step['qualifier'] ?? null );
			$defined = bws_pipeline_refs_target_kind( $source, (string) ( $step['field'] ?? '' ) );
			if ( null !== $defined && $defined !== $stated ) {
				return array();
			}
			$raw = call_user_func( $reader, $step, $source );
			if ( 'term' === $stated ) {
				return bws_pipeline_ref_to_term_sources( $raw );
			}
			return ( 'user' === $stated ) ? bws_pipeline_ref_to_user_sources( $raw ) : bws_pipeline_ref_to_posts( $raw );

		case 'terms':
			// Valid input: post only (get_the_terms needs a post id).
			$raw = call_user_func( $reader, $step, $source );
			return bws_pipeline_terms_to_sources( $raw );

		case 'rows':
			// Hop into a repeater field → meta_row[] (one row per repeater entry).
			// Valid input: entity kinds that own a repeater (post/term/user via
			// get_field's kind-prefixed selector; meta_row for a nested repeater
			// held in a parent row). site is terminal — a site-option repeater is
			// read directly by the reader's 'option' selector, but a { kind:'site' }
			// still carries no id, so allow it: the reader switches on kind.
			// The coercer takes that field's definition on the PARENT source as well as the
			// raw value. One definition lookup per parent source, through
			// bws_acf_source_field_object() whatever its kind.
			$definition = function_exists( 'bws_acf_source_field_object' ) ? bws_acf_source_field_object( $source, (string) ( $step['field'] ?? '' ) ) : null;
			$raw        = call_user_func( $reader, $step, $source );
			return bws_pipeline_rows_to_sources( $raw, $definition );

		case 'parent':
			// The input's own hierarchy parent, in the input's own kind (a post's `post_parent`,
			// a term's `parent` in its own taxonomy). The reader answers the id; 0 = top level,
			// which is an EMPTY result and not the item itself, so the chain short-circuits.
			// The generic gate in bws_run_traversal() cuts an unviewable parent at this hop.
			$parent_id = (int) call_user_func( $reader, $step, $source );
			return $parent_id > 0 ? array( array( 'kind' => $kind, 'id' => $parent_id ) ) : array();

		default:
			return array(); // Unknown step type.
	}
}
}

/**
 * The resolved-source KIND a `refs` step's field definition says it holds ids of, or null
 * when the definition says nothing: a Taxonomy field holds terms, a User field holds users,
 * and a Relationship or Post Object field holds posts. Null covers no field object at all (no
 * custom-fields plugin, plain meta, a row whose sub-field definitions are unknown) and a field
 * of any other type, so post ids stored without a relationship field keep reading as posts,
 * and term ids stored in plain meta read as terms when the step states `(terms)`.
 *
 * The breadth is deliberate (decided 2026-12-21): a type that names no kind (Select, Text,
 * Number, Page Link) never disagrees with a stated kind. Refusing `(terms)` or `(users)` there
 * while `(posts)` and a bare step keep reading would draw a line between qualifiers the
 * unqualified step does not honor.
 *
 * @since 1.27.0
 * @since Unreleased A kind or null.
 * @param array  $source The resolved source the step reads from.
 * @param string $field  The step's field key.
 * @return string|null 'post', 'term', 'user', or null.
 */
if ( ! function_exists( 'bws_pipeline_refs_target_kind' ) ) {
function bws_pipeline_refs_target_kind( array $source, string $field ): ?string {
	$object = function_exists( 'bws_acf_source_field_object' ) ? bws_acf_source_field_object( $source, $field ) : null;
	$kinds  = array(
		'taxonomy'     => 'term',
		'user'         => 'user',
		'relationship' => 'post',
		'post_object'  => 'post',
	);
	return $kinds[ $object['type'] ?? '' ] ?? null;
}
}

/**
 * Coerce a raw ref-field read into a plural post resolved-source list.
 *
 * The SPEC §V6 plural core: every extractable post id becomes its own
 * { kind:'post', id } — NO first-only collapse. Accepts the ACF return shapes
 * bws_extract_post_id handles (WP_Post, id, assoc with 'ID', or a list of any),
 * but keeps ALL entries instead of reset()-ing to the first.
 *
 * @since 1.14.0
 * @param mixed $raw Raw ref field value (single or list of ACF post shapes).
 * @return array[] Zero or more { kind:'post', id } sources, order preserved.
 */
if ( ! function_exists( 'bws_pipeline_ref_to_posts' ) ) {
function bws_pipeline_ref_to_posts( $raw ) {
	if ( null === $raw || '' === $raw || array() === $raw ) {
		return array();
	}

	// Normalize to a list of candidate entries. Precedence (mirrors, then tightens,
	// bws_extract_post_id):
	//   - assoc row WITH 'ID'            → ONE post (an ACF row, not a list).
	//   - LIST-shaped array (no string key) → a relationship list; fan out to every entry,
	//     in stored order. Gaps in the int keys do not matter: plain meta that went
	//     through array_filter() keeps them, and it is still a list.
	//   - STRING-KEYED assoc without 'ID' → ONE field value (an ACF group/map/row),
	//     NOT a post list. Treating it as a list fabricates a bogus post from every
	//     scalar member (review #2 — e.g. ['post'=>123,'qty'=>2] → posts 123 AND 2).
	//     Pass it through as a SINGLE entry so bws_extract_post_id applies its own
	//     precedence (ID key, else first member) — matching the legacy first-only read
	//     for non-relationship shapes that reach the un-type-guarded term/user reader.
	if ( is_array( $raw ) && ! array_filter( array_keys( $raw ), 'is_string' ) ) {
		$entries = $raw; // Int-keyed list → real relationship fan-out.
	} else {
		$entries = array( $raw ); // WP_Post / id / assoc-with-ID / string-keyed value → one.
	}

	$out = array();
	foreach ( $entries as $entry ) {
		$id = bws_extract_post_id( $entry );
		if ( $id ) {
			$out[] = array( 'kind' => 'post', 'id' => (int) $id );
		}
	}
	return $out;
}
}

/**
 * Coerce a raw `refs(terms)` field read into a term resolved-source list.
 *
 * Takes what the reader hands back for a Taxonomy field, or for plain meta holding term ids,
 * in either shape: the stored ids (a list, or one bare id) and the formatted value (WP_Term
 * objects, or the array form of one). Stored order, no first-only collapse; an entry that
 * names no positive term id is skipped. The step's limit is applied by the fold, as for every
 * step.
 *
 * @since Unreleased
 * @param mixed $raw Raw field value.
 * @return array[] Zero or more { kind:'term', id } sources, order preserved.
 */
if ( ! function_exists( 'bws_pipeline_ref_to_term_sources' ) ) {
function bws_pipeline_ref_to_term_sources( $raw ) {
	return bws_pipeline_ref_to_entity_sources( $raw, 'term', 'term_id' );
}
}

/**
 * Coerce a raw `refs(users)` field read into a user resolved-source list.
 *
 * Takes what the reader hands back for a User field, or for plain meta holding user ids, in any
 * shape ACF returns: the stored ids (a list, or one bare id), `WP_User` objects, and the user
 * array, which carries an `ID`. Stored order, no first-only collapse; an entry that names no
 * positive user id is skipped. The step's limit is applied by the fold, as for every step.
 *
 * @since Unreleased
 * @param mixed $raw Raw field value.
 * @return array[] Zero or more { kind:'user', id } sources, order preserved.
 */
if ( ! function_exists( 'bws_pipeline_ref_to_user_sources' ) ) {
function bws_pipeline_ref_to_user_sources( $raw ) {
	return bws_pipeline_ref_to_entity_sources( $raw, 'user', 'ID' );
}
}

/**
 * The shared core of the term and user coercers: a raw field read into one resolved source per
 * entity it names, where an entry is a bare id, an object, or an array carrying `$id_key`.
 *
 * @since Unreleased
 * @param mixed  $raw    Raw field value.
 * @param string $kind   The resolved-source kind to produce.
 * @param string $id_key The id property or array key on an object or array entry.
 * @return array[] Zero or more { kind, id } sources, order preserved.
 */
if ( ! function_exists( 'bws_pipeline_ref_to_entity_sources' ) ) {
function bws_pipeline_ref_to_entity_sources( $raw, string $kind, string $id_key ): array {
	if ( null === $raw || '' === $raw || array() === $raw ) {
		return array();
	}
	// A list fans out; anything else (one id, one object, one entity array) is a single entry.
	$entries = ( is_array( $raw ) && ! array_filter( array_keys( $raw ), 'is_string' ) ) ? $raw : array( $raw );

	$out = array();
	foreach ( $entries as $entry ) {
		if ( is_object( $entry ) ) {
			$id = $entry->$id_key ?? 0;
		} elseif ( is_array( $entry ) ) {
			$id = $entry[ $id_key ] ?? 0;
		} else {
			$id = $entry;
		}
		if ( ( is_int( $id ) || ( is_string( $id ) && ctype_digit( $id ) ) ) && (int) $id > 0 ) {
			$out[] = array( 'kind' => $kind, 'id' => (int) $id );
		}
	}
	return $out;
}
}

/**
 * Coerce a WP_Term[] read into a term resolved-source list.
 *
 * @since 1.14.0
 * @param mixed $raw WP_Term[] (from get_the_terms) or anything else.
 * @return array[] Zero or more { kind:'term', id } sources.
 */
if ( ! function_exists( 'bws_pipeline_terms_to_sources' ) ) {
function bws_pipeline_terms_to_sources( $raw ) {
	if ( ! is_array( $raw ) ) {
		return array();
	}
	$out = array();
	foreach ( $raw as $term ) {
		if ( $term instanceof WP_Term ) {
			$out[] = array( 'kind' => 'term', 'id' => (int) $term->term_id );
		} elseif ( is_array( $term ) && isset( $term['term_id'] ) ) {
			$out[] = array( 'kind' => 'term', 'id' => (int) $term['term_id'] );
		}
	}
	return $out;
}
}

/**
 * The sub-field definitions a ROW carries as its `fields`, keyed by name: THE rule for
 * what a field definition says about one row it produced (PURE). A repeater definition
 * gives its `sub_fields`; a flexible-content definition gives the `sub_fields` of the
 * layout whose `name` is the row's `acf_fc_layout`; anything else gives none.
 *
 * The map describes the field that PRODUCED the row, never the source above it, which is
 * why a nested `rows` step finds its own definition on the parent row alone.
 *
 * @since 1.27.0
 * @param array|null $definition The producing field's definition, or null.
 * @param array      $row        The row.
 * @return array Definitions by sub-field name; empty when there are none to copy.
 */
if ( ! function_exists( 'bws_pipeline_row_fields' ) ) {
function bws_pipeline_row_fields( ?array $definition, array $row ): array {
	$type = $definition['type'] ?? '';
	if ( 'flexible_content' === $type ) {
		$layouts    = array_column( (array) ( $definition['layouts'] ?? array() ), null, 'name' );
		$definition = $layouts[ $row['acf_fc_layout'] ?? '' ] ?? null;
	} elseif ( 'repeater' !== $type ) {
		return array();
	}
	return array_column( (array) ( $definition['sub_fields'] ?? array() ), null, 'name' );
}
}

/**
 * The definition a dot path's remaining segments name, walked down from its first field's
 * definition, or null when the path cannot be proven to name a repeater (PURE).
 *
 * Answers only for a path it can prove names the repeater the loop reads: a name, an index
 * of 1 or more after a repeater, then a name read off that row or off a group. Any other
 * segment (a 0, a zero-padded, negative or empty one, an unindexed repeater, a missing name)
 * and any flexible-content field answer null. An index past the last row is the one path this
 * cannot rule out, because it takes the data. The measurements behind the grammar are in the
 * shared reference's GenerateBlocks notes (loop-test-matrix.md §LR9 shows them rendered).
 *
 * @since Unreleased
 * @param array|null $definition The first segment's field definition, or null.
 * @param string[]   $segments   The path after its first segment, each trimmed.
 * @return array|null The definition of the repeater the path ends on, or null.
 */
if ( ! function_exists( 'bws_pipeline_walk_definition' ) ) {
function bws_pipeline_walk_definition( ?array $definition, array $segments ): ?array {
	$indexed = false; // The previous segment was a row index, so a name is due.
	foreach ( $segments as $segment ) {
		$type = $definition['type'] ?? '';
		if ( 'repeater' === $type && ! $indexed ) {
			if ( 1 !== preg_match( '/^[1-9][0-9]*$/D', $segment ) ) {
				return null;
			}
			$indexed = true;
			continue;
		}
		if ( ! in_array( $type, array( 'repeater', 'group' ), true ) ) {
			return null;
		}
		$next = array_column( (array) ( $definition['sub_fields'] ?? array() ), null, 'name' )[ $segment ] ?? null;
		if ( ! is_array( $next ) ) {
			return null;
		}
		$definition = $next;
		$indexed    = false;
	}
	return ( ! $indexed && 'repeater' === ( $definition['type'] ?? '' ) ) ? $definition : null;
}
}

/**
 * Coerce a raw repeater-field read into a meta_row resolved-source list.
 *
 * The `rows` step core (structural twin of bws_pipeline_terms_to_sources): a
 * repeater field is an array-of-rows, each row an assoc array of sub-field
 * values. Every array row becomes one { kind:'meta_row', row, … } — preserving
 * document order (append order), NO first-only collapse. A column step then
 * reads sub-fields off each meta_row via the existing meta_row reader arm
 * (bws_pipeline_default_reader case 'meta_row') or steps a ref sub-field to a
 * post (case 'refs' accepts meta_row).
 *
 * Non-array input (miss, scalar, null) → array() (V2 silent-empty, short-circuits
 * the fold). Non-array row entries are skipped (a malformed repeater row is not a
 * meta_row); a row that is an empty array is a legitimate blank row and is kept so
 * cell-level blanks read as empty, not as a dropped row.
 *
 * A row gets its `fields` here (bws_pipeline_row_fields()), and no key when there are none.
 * The AMBIENT meta_row (a query loop's repeater row, bws_resolve_base_source step 2d)
 * never passes through here: the loop positions it, and bws_loop_row_fields() answers its
 * `fields`.
 *
 * @since 1.17.0
 * @since 1.27.0 The `fields` key.
 * @param mixed      $raw        Raw repeater value (array-of-rows) or anything else.
 * @param array|null $definition The repeater field's definition on its parent, or null.
 * @return array[] Zero or more { kind:'meta_row', row[, fields] } sources, order preserved.
 */
if ( ! function_exists( 'bws_pipeline_rows_to_sources' ) ) {
function bws_pipeline_rows_to_sources( $raw, ?array $definition = null ) {
	if ( ! is_array( $raw ) || array() === $raw ) {
		return array();
	}
	$out = array();
	foreach ( $raw as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$source = array( 'kind' => 'meta_row', 'row' => $row );
		$fields = bws_pipeline_row_fields( $definition, $row );
		if ( $fields ) {
			$source['fields'] = $fields;
		}
		$out[] = $source;
	}
	return $out;
}
}

/**
 * Source factory — resolve the ambient/explicit BASE resolved source (L1 entry).
 *
 * The single point that interprets "where does this tag read from" before any
 * traversal step runs. Precedence (SPEC §V1, probe-verified 2026-07-06):
 *
 *   1. EXPLICIT src token wins over ambient (SPEC §V7 "explicit always wins").
 *      src:site → { kind:'site' }; src:ref/registry sources → post via the
 *      registry / ref step (delegated by the caller — factory returns the
 *      current-context base they step FROM, unless the token names a distinct
 *      named/registry source).
 *   2. loop_ctx.in_loop → THE LOOP'S OWN ITEM, whatever kind it is (loop wins over
 *      ambient — a bare tag inside a query loop reads the ITEM, not the archive):
 *      a post → { kind:'post' }, a term → { kind:'term' }, a user → { kind:'user' },
 *      a repeater row → { kind:'meta_row' }, and an item whose shape is not one of
 *      those → REFUSES (BWS_SOURCE_KIND_UNRESOLVED). What each item IS is decided by
 *      bws_classify_loop_item(); this step only maps its answer onto a source kind.
 *   3. ambient queried-object is a TERM (is_tax/category/tag) → { kind:'term' }
 *      (SPEC §V7 term ambient — the first #19 kind); a USER (author archive) →
 *      { kind:'user' }; a PAGE on a post type archive (a WooCommerce shop page) →
 *      { kind:'post' } with that page's id (#219).
 *   3d. an entity-less query context (date, post type archive, search, 404,
 *      latest-posts home) → { kind:'query_context' }; a degenerate term or post type
 *      archive context → empty.
 *   4. else current post via SourceRegistry 'post' → { kind:'post', id } (or a
 *      registry-delegated external source, SPEC §V5).
 *
 * `$post` / get_the_ID() is NEVER consulted for AMBIENT (SPEC §V1): it carries
 * the main query's first row on every results-bearing non-singular context
 * (term archive, search) — a plausible-but-wrong entity. Only loop_ctx (step 2)
 * or an explicit id option feeds a post source.
 *
 * Signals are INJECTED for testability: pass $signals to unit-test precedence
 * with the probe truth table; $signals=null captures live via
 * bws_capture_ambient_signals() (the sole is_tax/get_queried_object/loop read).
 *
 * @since 1.14.0
 * @since 1.26.0 The `$root` parameter.
 * @param array  $options  Tag options (src, id, srcTermIn, …).
 * @param object $instance GB tag instance (for loop context + registry resolve).
 * @param array|null $signals Ambient signals (see bws_capture_ambient_signals);
 *                            null → live capture.
 * @param string|null $root The chain's root token, when the caller already parsed it
 *                          (a bws_fold_chain_resolution() `root`); null → parse $options.
 * @return array One base resolved source (see file header typedef).
 */
if ( ! function_exists( 'bws_resolve_base_source' ) ) {
function bws_resolve_base_source( array $options, $instance, $signals = null, ?string $root = null ) {
	if ( null === $signals ) {
		$signals = bws_capture_ambient_signals( $instance );
	}

	// The factory reads a src TOKEN. Since 1.17.0 (FW-56) the option may hold a chain
	// instead (`src:refs,office;terms,category`), whose ROOT is the token and whose steps
	// belong to the step engine — so route through the compiler's root reader, which
	// returns a legacy token unchanged (asserted in fold-chain-compile-test.php) and ''
	// for a chain that leads with a step off the ambient entity. A caller that already
	// parsed the chain passes that parse's `root` instead.
	if ( null !== $root ) {
		$src = $root;
	} else {
		$src = function_exists( 'bws_fold_src_root_token' )
			? bws_fold_src_root_token( $options )
			: ( $options['src'] ?? $options['source'] ?? '' );
	}
	if ( 'current' === $src ) {
		$src = '';
	}

	// 1. Explicit src:site → terminal site source, ambient irrelevant.
	if ( 'site' === $src ) {
		return array( 'kind' => 'site' );
	}

	// 1b. Explicit non-current src (ref / registry source) — the factory returns
	// the CURRENT-CONTEXT base the caller steps FROM. ref itself is a STEP (added
	// by the assembler), not a base kind; so an explicit ref still bases on the
	// ambient/current entity below. A registry source that resolves its OWN id
	// independently is honored here.
	if ( '' !== $src && 'ref' !== $src ) {
		$delegated = bws_factory_registry_source( $src, $options, $instance );
		if ( null !== $delegated ) {
			return $delegated;
		}
	}

	// 2. The loop's own item wins over ambient (a bare tag in a query loop reads the
	//    ITEM). One branch per kind bws_get_loop_item_context() can report, in the
	//    order the item shapes were learned; the ORDER carries no rule, since the
	//    kinds are disjoint. `item_post_id` is read first and separately because it is
	//    the published key: it holds the post arm and nothing else.
	$loop = $signals['loop'] ?? array( 'in_loop' => false, 'item_post_id' => false );
	if ( ! empty( $loop['in_loop'] ) ) {
		if ( ! empty( $loop['item_post_id'] ) ) {
			return array( 'kind' => 'post', 'id' => (int) $loop['item_post_id'] );
		}

		$item_kind = (string) ( $loop['item_kind'] ?? '' );
		$item_id   = (int) ( $loop['item_id'] ?? 0 );

		// 2b. A TERM item — an extension looping over terms. The arms need nothing:
		//     bws_base_ambient_analog() gates on the WIRE kind plus this kind, never
		//     on the term-archive criterion, so a term reached through a loop takes the same analog read
		//     as a term reached through an archive (FW-63 pre-paid for it).
		if ( 'term' === $item_kind && $item_id ) {
			return array( 'kind' => 'term', 'id' => $item_id );
		}

		// 2c. A USER item — the same, through bws_base_ambient_analog(). This is also
		//     the first NON-AMBIENT user source the plugin has: the analogs FW-47 defers
		//     (permalink, image) render EMPTY here rather than a wrong post, which is
		//     that gap reached by a new route and not a new one.
		if ( 'user' === $item_kind && $item_id ) {
			return array( 'kind' => 'user', 'id' => $item_id );
		}

		// 2d. A repeater row (in a loop, no entity behind it) → meta_row, with the `fields`
		//     the enclosing GB Pro loop knows (bws_loop_row_fields() owns when), the same
		//     shape a `rows` step produces; without them, the row alone (its values still
		//     read, its fields' formats unknown).
		if ( is_array( $loop['loop_item'] ?? null ) ) {
			$row = array( 'kind' => 'meta_row', 'row' => $loop['loop_item'] );
			if ( ! empty( $loop['row_fields'] ) ) {
				$row['fields'] = $loop['row_fields'];
			}
			return $row;
		}

		// 2e. IN A LOOP, ITEM UNREADABLE — REFUSE ([I15]). Falling through to steps 3/4
		//     would answer with the surrounding page's entity, or with whatever
		//     `generateblocks_dynamic_tag_id` was handed for an entity we did not
		//     recognise; GB passes that filter no fallback TYPE, so a co-resident
		//     extension cannot tell a post fallback from a term one and a term id
		//     arrives where a post id was wanted (#123). A plausible value from the
		//     wrong entity is strictly worse than an empty one, because nothing looks
		//     broken. This branch is the whole reason recognising two shapes was cheap:
		//     the next shape has no arm, and it must not borrow somebody else's.
		if ( 'unknown' === $item_kind ) {
			return array( 'kind' => BWS_SOURCE_KIND_UNRESOLVED );
		}
	}

	// 3. Ambient term archive → term source (SPEC §V7/§V11). queried_kind captured
	//    from get_queried_object, NOT $post. Applies to src:ref too: the term is
	//    the ambient resolved source, so a ref step steps its relationship field
	//    FROM the term (ref I/O table: term → post[]). This FIXES today's leak —
	//    GB get_id($options,'post') = get_the_ID() = the stale first-loop post on
	//    an archive (probe 48418), so today src:ref reads a relationship field off
	//    an arbitrary leaked post. Ambient-term-as-base is V7 applied to ref, NOT
	//    the deferred parity gap (that is NAMING a specific NON-ambient primary).
	//    Singular pages: queried_kind null → falls through → post base (unchanged).
	if ( 'term' === ( $signals['queried_kind'] ?? '' ) && ! empty( $signals['queried_id'] ) ) {
		return array( 'kind' => 'term', 'id' => (int) $signals['queried_id'] );
	}

	// 3c. Ambient author archive → user source (#19 author kind, 1.15.0). Symmetric
	//     with the term branch: get_queried_object() is a WP_User (probe P7), never
	//     $post — the author archive's $post leaks the first authored row. Entity
	//     kind: carries an id, user-field reads via 'user_' . $id. Explicit src /
	//     loop already returned above; only a bare tag on an author archive reaches
	//     here. src:ref keeps its meaning (falls through — no user relationship step yet).
	if ( 'user' === ( $signals['queried_kind'] ?? '' ) && ! empty( $signals['queried_id'] ) ) {
		return array( 'kind' => 'user', 'id' => (int) $signals['queried_id'] );
	}

	// 3c2. Ambient PAGE on a post type archive (a page assigned to the archive, such as a
	//      WooCommerce shop page). The queried object is a real post, so it is the
	//      entity; $post on that archive is the main query's first row.
	if ( 'post' === ( $signals['queried_kind'] ?? '' ) && ! empty( $signals['queried_id'] ) ) {
		return array( 'kind' => 'post', 'id' => (int) $signals['queried_id'] );
	}

	// 3d. Ambient QUERY CONTEXT (#19 / FW-9, 1.19.0): date archive, post-type
	//     archive, search results, 404, latest-posts home. An entity-LESS resolved
	//     source (ADR 0002 variable payload): it carries the sub-kind + query
	//     payload and has NO field to read — L2 is skipped, and the context IS
	//     the value (bws_base_query_context_analog_read). Explicit src, loop
	//     items and explicit ids all returned above, so only a bare tag on one
	//     of these contexts reaches this; static front/posts pages have an
	//     assigned page as queried_object and never signal a query context
	//     (probe-verified, plan §Detection signals). This branch is what stops
	//     the $post leak: the main query's first row no longer reaches step 4's
	//     current-post read on a results-bearing non-singular context.
	if ( '' !== (string) ( $signals['query_context'] ?? '' ) ) {
		return array(
			'kind'    => 'query_context',
			'sub'     => (string) $signals['query_context'],
			'payload' => is_array( $signals['query_payload'] ?? null ) ? $signals['query_payload'] : array(),
		);
	}

	// 3b. Degenerate term context (SPEC §V17): the conditional tags claimed a
	//     taxonomy archive but no WP_Term resolved. A bare tag here must NOT leak
	//     the main query's first post — short-circuit to empty (V2 shape). This is
	//     AFTER explicit src / query-loop items (they returned above), so only the bare
	//     ambient read on a broken term context reaches this.
	if ( ! empty( $signals['term_context_unresolved'] ) ) {
		return array();
	}

	// 3b2. The same for a post type archive that names no entity (see
	//      bws_capture_ambient_signals()): empty, never the main query's first row.
	if ( ! empty( $signals['post_type_archive_unresolved'] ) ) {
		return array();
	}

	// 4. Current post via registry (delegates to external sources too, §V5).
	$post_id = bws_factory_current_post_id( $options, $instance );
	return array( 'kind' => 'post', 'id' => (int) $post_id );
}
}

/**
 * Collapse a resolved-source list to a single first-POST id (SPEC §V4 wrapper rule).
 *
 * The back-compat contract of bws_resolve_post_by_source(): callers want a POST
 * id | false, nothing else. Take the first resolved source and return its id ONLY
 * when its kind is 'post'. A non-post base (term ambient on an archive, meta_row
 * for a repeater row, site) yields false — those callers are post-semantic
 * ({{call}}/datetime treat the result as a
 * post id / link_type:'post'), so a term/row id must NEVER leak out as a "post id".
 *
 * This deliberately keeps wrapper callers collapse-to-first: plural (SPEC §V6)
 * reaches SEAM consumers only; the wrapper stays single-valued (SPEC §V4/§C4).
 *
 * @since 1.14.0
 * @param array[] $sources Resolved-source list (post/term/meta_row/site …).
 * @return int|false First post id, or false when no post-kind source leads.
 */
if ( ! function_exists( 'bws_first_post_id_from_sources' ) ) {
function bws_first_post_id_from_sources( array $sources ) {
	$first = reset( $sources );
	if ( ! is_array( $first ) || 'post' !== ( $first['kind'] ?? '' ) ) {
		return false;
	}
	$id = (int) ( $first['id'] ?? 0 );
	return $id > 0 ? $id : false;
}
}

/**
 * Capture live ambient signals for the factory. The SOLE place the factory
 * reads is_tax/get_queried_object/loop context — isolated so the dispatch in
 * bws_resolve_base_source() stays pure + unit-testable (SPEC §V1/§V7).
 *
 * queried_kind derives from get_queried_object()'s CLASS (never $post) — the
 * probe-verified stable ambient signal: WP_Term → 'term', WP_User → 'user'.
 *
 * term_context_unresolved (SPEC §V17): the conditional tags claim a taxonomy
 * archive but get_queried_object() is NOT a WP_Term (deleted term, malformed query,
 * pre_get_posts manipulation). The factory uses this to short-circuit a bare tag to
 * EMPTY rather than leak the main query's first post.
 *
 * post_type_archive_unresolved (#219): `is_post_type_archive()` is true but the queried
 * object is neither a WP_Post_Type (the entity-less archive) nor a WP_Post (a page
 * assigned to the archive, reported as queried_kind 'post'). The factory answers empty.
 *
 * @since 1.14.0
 * @since Unreleased A post type archive whose queried object is a page reads that page
 *                   (queried_kind 'post'); any other queried object sets
 *                   `post_type_archive_unresolved` (#219).
 * @param object $instance GB tag instance (loop context).
 * @return array { queried_kind:'term'|'post'|'user'|null, queried_id:int,
 *                 is_tax:bool, term_context_unresolved:bool,
 *                 post_type_archive_unresolved:bool,
 *                 query_context:''|'404'|'search'|'date'|'post_type_archive'|'latest_home',
 *                 query_payload:array, loop:array } `loop` is bws_get_loop_item_context()'s
 *                 answer, plus `row_fields` (array|null) when the item is a repeater row.
 */
if ( ! function_exists( 'bws_capture_ambient_signals' ) ) {
function bws_capture_ambient_signals( $instance ) {
	$queried_kind                 = null;
	$queried_id                   = 0;
	$term_context_unresolved      = false;
	$post_type_archive_unresolved = false;
	$query_context                = '';
	$query_payload                = array();

	// Term archive detection — bws_wp_is_term_archive() owns the criterion; see its
	// PHPDoc for why a bare queried-object check is not it.
	if ( bws_wp_is_term_archive() ) {
		$qo = get_queried_object();
		if ( $qo instanceof WP_Term ) {
			$queried_kind = 'term';
			$queried_id   = (int) $qo->term_id;
		} else {
			// Claimed a taxonomy archive but no WP_Term resolved — the degenerate
			// case (SPEC §V17). Flag it so the factory short-circuits to empty
			// instead of falling through to the leaked current post.
			$term_context_unresolved = true;
		}
	} elseif ( function_exists( 'is_author' ) && is_author() ) {
		// Author archive (#19 author kind, 1.15.0) — get_queried_object() is a
		// WP_User (probe P7). Zero-result author archives don't leak $post, so no
		// degenerate guard needed here (unlike term). queried_id feeds user-field
		// reads via 'user_' . $id.
		$qo = get_queried_object();
		if ( $qo instanceof WP_User ) {
			$queried_kind = 'user';
			$queried_id   = (int) $qo->ID;
		}
	} elseif ( function_exists( 'is_404' ) ) {
		// Query-context detection (#19 / FW-9, 1.19.0) — the five entity-LESS
		// contexts, each by its probe-verified signal (plan §Detection signals,
		// P6/P7). Order: 404 excludes everything; search before the archives
		// (WP's own document-title precedence — a search never claims an
		// archive); date and PTA are disjoint; latest-home last, the ONLY
		// no-canonical-entity case (home && front && queried_object null — a
		// static front page or posts page has an assigned page as
		// queried_object, never enters this chain's null cases, and resolves
		// the page entity through the post path).
		if ( is_404() ) {
			$query_context = '404';
		} elseif ( is_search() ) {
			// queried_object null while $post is populated — the sharpest leak.
			$query_context = 'search';
			$query_payload = array( 's' => (string) get_query_var( 's' ) );
		} elseif ( is_date() ) {
			$query_context = 'date';
			$query_payload = array(
				'year'     => (int) get_query_var( 'year' ),
				'monthnum' => (int) get_query_var( 'monthnum' ),
				'day'      => (int) get_query_var( 'day' ),
			);
		} elseif ( is_post_type_archive() ) {
			$qo = get_queried_object();
			if ( $qo instanceof WP_Post_Type ) {
				$query_context = 'post_type_archive';
				$query_payload = array(
					'post_type' => (string) $qo->name,
					'label'     => (string) $qo->label,
				);
			} elseif ( $qo instanceof WP_Post ) {
				// A page assigned to the archive (a WooCommerce shop page): the page is
				// the entity.
				$queried_kind = 'post';
				$queried_id   = (int) $qo->ID;
			} else {
				// Claims an archive, names no entity: flagged so the factory answers
				// empty and not with $post, the main query's first row.
				$post_type_archive_unresolved = true;
			}
		} elseif ( is_home() && is_front_page() && null === get_queried_object() ) {
			$query_context = 'latest_home';
		}
	}

	$loop = function_exists( 'bws_get_loop_item_context' )
		? bws_get_loop_item_context( $instance )
		: array( 'in_loop' => false, 'item_post_id' => false, 'loop_item' => null, 'item_kind' => '', 'item_id' => 0 );

	// A repeater row: the definitions the enclosing GB Pro loop knows for it (step 2d).
	// `in_loop` already proved $instance->context is an array.
	if ( ! empty( $loop['in_loop'] ) && is_array( $loop['loop_item'] ?? null ) && function_exists( 'bws_loop_row_fields' ) ) {
		$loop['row_fields'] = bws_loop_row_fields(
			bws_innermost_enclosing_loop(),
			$instance->context['generateblocks/queryType'] ?? null,
			$loop['loop_item']
		);
	}

	return array(
		'queried_kind'                 => $queried_kind,
		'queried_id'                   => $queried_id,
		'is_tax'                       => in_array( $queried_kind, array( 'term', 'user' ), true ),
		'term_context_unresolved'      => $term_context_unresolved,
		'post_type_archive_unresolved' => $post_type_archive_unresolved,
		'query_context'                => $query_context,
		'query_payload'                => $query_payload,
		'loop'                         => $loop,
	);
}
}

/**
 * Resolve an explicit registry source (src token) to a resolved source.
 *
 * Post-yielding sources return { kind:'post', id }; a registry source is honored only
 * when it resolves its own id (SPEC §V5 — externally registered sources route
 * through here).
 *
 * ── THREE DECLINES, TWO OF THEM TERMINAL (GH #75 / #76) ─────────────────────────────
 *
 * This function declines in three distinct situations, and they are three different
 * QUESTIONS rather than three shapes of one:
 *
 *   0. A DECLARING ROOT WAS GIVEN NO ARGUMENT. REFUSES (FW-39; see below).
 *   1. OUR REGISTRY DID NOT LOAD.  Stays a NULL — the caller falls through to ambient.
 *      The principle, and it is the whole reason this one is different: *our registry
 *      did not load is a fact about the PLUGIN, not a fact about the wire.* Refusing
 *      here would answer a question about the author's tag with a fact about our load
 *      state, and the blast radius is unbounded — every tag carrying any source token
 *      on the entire site. (Unreachable at render in practice: the registry
 *      initialises during bootstrap and tag registration happens later, so a failure
 *      here means no tag registered at all. Kept degrading rather than blanking.)
 *   2. THE WIRE NAMED AN UNREGISTERED SOURCE.  REFUSES.
 *   3. THE SOURCE RAN AND FOUND NOTHING.       REFUSES.
 *
 * The last two return BWS_SOURCE_KIND_UNRESOLVED, UNCONDITIONALLY — there is no
 * per-source opt-out, and no source-contract predicate. One was built and dismantled:
 * it was motivated by a belief that `current` resolves through this factory and would
 * blank on term and author archives, which is false — `current` is normalised to
 * absence before the factory is consulted and never arrives. Every source that
 * actually reaches here names a specific entity kind, so the predicate had ZERO
 * holders. Recorded because re-deriving it costs the same afternoon twice.
 *
 * The refusal needs no change at the delegation site: a non-null return is already
 * terminal there, so the sentinel stops the fallthrough by arriving.
 *
 * ── THE ROOT-ARGUMENT SEAM (FW-39) ──────────────────────────────────────────────────
 *
 * @invariant AN ARGLESS ROOT NEVER DEGRADES TO THE AMBIENT ENTITY. A root that declares
 * an argument and was given none either REFUSES or resolves by a rule its owner states
 * (SourceInterface::ROOT_ARGLESS_REFUSE / _OWNER_RESOLVES) — it never falls through to
 * whatever the page happens to be about. This is [I15] at the root layer, and its axis is
 * here: a half-configured root must look broken rather than look right with the wrong
 * values, because a plausible wrong answer is the failure an author cannot see.
 *
 * THE POLICY LIVES HERE AND NOT IN THE SOURCE, and it did not move when its reason
 * expired. Through 1.20.0 the reason was a second caller: the `term_*` modifier family
 * reached TaxonomyTerm::resolve_id() on every request and had to keep reading the ambient
 * term, so putting the refusal in the source would have blanked every stored `{{term_*}}`
 * tag on the site. That family is gone (1.21.0, FW-129). The policy stays here because it
 * is about wire that NAMES a root, which is a different question from what a source
 * resolves for a tag that names none — the source has no way to tell the two apart, and
 * the next root to declare an argument gets the rule without writing it.
 *
 * AN ARGUMENT THAT NAMES NOTHING IS ALSO TERMINAL. resolve_root_argument() returning false does
 * not fall back to resolve_id(): `term,34` after term 34 is deleted renders blank, it does
 * not silently become the term the visitor is looking at.
 *
 * @since 1.14.0
 * @since 1.17.0 Declines 2 and 3 refuse instead of falling through to ambient.
 * @since 1.20.0 Decline 0 — a declared root argument that was not given (FW-39).
 * @param string $src      The src token.
 * @param array  $options  Tag options.
 * @param object $instance GB instance.
 * @return array|null Resolved source (possibly the refusal kind), or null ONLY when
 *                    the registry itself is unavailable.
 */
if ( ! function_exists( 'bws_factory_registry_source' ) ) {
function bws_factory_registry_source( $src, array $options, $instance ) {
	if ( ! class_exists( '\BWS\DynamicTags\SourceRegistry' ) ) {
		return null;
	}
	$source = \BWS\DynamicTags\SourceRegistry::get_source( $src );
	if ( ! $source ) {
		return array( 'kind' => BWS_SOURCE_KIND_UNRESOLVED );
	}

	// The DECLARATION is read through the same normalizer both authoring surfaces read it
	// through, so a malformed one resolves exactly as it is offered: as an argless root.
	$decl = function_exists( 'bws_root_argument_row' )
		? bws_root_argument_row( $source->get_root_argument() )
		: array();
	$id   = null;
	if ( array() !== $decl ) {
		$arg = function_exists( 'bws_fold_src_root_arg' ) ? bws_fold_src_root_arg( $options ) : '';
		if ( '' === $arg ) {
			// Argless. REFUSE unless the owner said it answers one itself, in which case
			// resolve_id() runs below — the owner's rule, not the ambient fallthrough.
			if ( \BWS\DynamicTags\SourceInterface::ROOT_ARGLESS_OWNER_RESOLVES !== ( $decl['argless'] ?? '' ) ) {
				return array( 'kind' => BWS_SOURCE_KIND_UNRESOLVED );
			}
		} else {
			// Argument given. Terminal either way: one naming nothing is not a licence to read
			// the ambient entity.
			$id = $source->resolve_root_argument( $arg, $options, $instance );
			if ( ! $id ) {
				return array( 'kind' => BWS_SOURCE_KIND_UNRESOLVED );
			}
		}
	}

	if ( null === $id ) {
		$id = $source->resolve_id( $options, $instance );
	}
	if ( ! $id ) {
		return array( 'kind' => BWS_SOURCE_KIND_UNRESOLVED );
	}
	// Term-context sources yield a term; everything else yields a post.
	$kind = ( 'term' === $source->get_context_type() ) ? 'term' : 'post';
	return array( 'kind' => $kind, 'id' => (int) $id );
}
}

/**
 * Current-post id via the 'post' registry source (unchanged resolution path;
 * SPEC §V4 wrapper compat leans on this). Returns 0 when unresolvable.
 *
 * @since 1.14.0
 * @param array  $options  Tag options.
 * @param object $instance GB instance.
 * @return int
 */
if ( ! function_exists( 'bws_factory_current_post_id' ) ) {
function bws_factory_current_post_id( array $options, $instance ) {
	if ( ! class_exists( '\BWS\DynamicTags\SourceRegistry' ) ) {
		return 0;
	}
	$source = \BWS\DynamicTags\SourceRegistry::get_source( 'post' );
	if ( ! $source ) {
		return 0;
	}
	$id = $source->resolve_id( $options, $instance );
	return $id ? (int) $id : 0;
}
}

/**
 * Default field reader — the real WP/ACF read behind refs/terms/rows steps.
 *
 * Isolated so bws_run_traversal/bws_run_step stay pure and unit-testable: the
 * test harness injects a stub reader, keeping the fold WP-free (SPEC §V9).
 * The ACF id-prefix logic ('term_' . $id, 'user_' . $id) that used to live in
 * source classes moves here — step execution owns it, not a source class.
 *
 * @invariant POST-kind `ref` is ACF-COMPATIBLE, not ACF-mandatory (SPEC §V16):
 * try bws_get_related_posts_data (ACF, type-guarded relationship|post_object,
 * plural) FIRST, then fall back to a raw get_post_meta read so non-ACF sites and
 * plain-meta-post-id fields (Pods/Carbon/core) still resolve src:ref. The raw
 * shape is coerced by bws_pipeline_ref_to_posts (string-keyed-assoc guard, #2).
 *
 * @since 1.14.0
 * @param array $step   The step ( 'type', 'field'/'slug' ).
 * @param array $source The resolved source being stepped from.
 * @return mixed Raw field value (refs), WP_Term[] (terms) or the parent's int id (parent,
 *               0 = none); '' / array() on miss.
 */
if ( ! function_exists( 'bws_pipeline_default_reader' ) ) {
function bws_pipeline_default_reader( array $step, array $source ) {
	$type = $step['type'] ?? '';
	$kind = $source['kind'] ?? '';

	if ( 'parent' === $type ) {
		// An attachment's `post_parent` is the post it is attached to. get_term() is asked
		// without a taxonomy: the id alone names the term and its `parent` is already in
		// the term's own taxonomy.
		$entity_id = (int) ( $source['id'] ?? 0 );
		if ( 'post' === $kind ) {
			return (int) wp_get_post_parent_id( $entity_id );
		}
		if ( 'term' === $kind ) {
			$term = get_term( $entity_id );
			return ( $term instanceof WP_Term ) ? (int) $term->parent : 0;
		}
		return 0;
	}

	if ( 'terms' === $type ) {
		$slug = $step['slug'] ?? '';
		if ( 'post' !== $kind || '' === $slug ) {
			return array();
		}
		$terms = get_the_terms( (int) ( $source['id'] ?? 0 ), $slug );
		return ( is_wp_error( $terms ) || empty( $terms ) ) ? array() : array_values( $terms );
	}

	if ( 'rows' === $type ) {
		// Read a repeater field off the source entity → array-of-rows. The ACF
		// kind→selector prefixes live here (same idiom the ref arm uses): post is
		// a bare id, term/user carry ACF's 'term_'/'user_' prefix, site reads the
		// 'option' store. get_field returns the repeater as an array-of-row-arrays
		// (the meta_row shape) — chosen over have_rows(), whose stateful global
		// cursor would break the pure fold. Non-ACF fallback: get_*_meta returns
		// the serialized repeater array for post/term/user; the coercer skips any
		// non-array rows. meta_row source: a nested repeater held in a parent row.
		$field = $step['field'] ?? '';
		if ( '' === $field ) {
			return array();
		}
		$has_get_field = function_exists( 'get_field' );
		switch ( $kind ) {
			case 'post':
				$post_row_id = (int) ( $source['id'] ?? 0 );
				if ( $has_get_field ) {
					$rows = get_field( $field, $post_row_id );
					if ( ! empty( $rows ) ) {
						return $rows;
					}
				}
				return get_post_meta( $post_row_id, $field, true );
			case 'term':
				$term_row_id = (int) ( $source['id'] ?? 0 );
				if ( $has_get_field ) {
					$rows = get_field( $field, 'term_' . $term_row_id );
					if ( ! empty( $rows ) ) {
						return $rows;
					}
				}
				return get_term_meta( $term_row_id, $field, true );
			case 'user':
				$user_row_id = (int) ( $source['id'] ?? 0 );
				if ( $has_get_field ) {
					$rows = get_field( $field, 'user_' . $user_row_id );
					if ( ! empty( $rows ) ) {
						return $rows;
					}
				}
				return get_user_meta( $user_row_id, $field, true );
			case 'site':
				if ( ! function_exists( 'bws_site_key_readable' ) || ! bws_site_key_readable( $field ) ) {
					return array();
				}
				return $has_get_field ? get_field( $field, 'option' ) : get_option( $field );
			case 'meta_row':
				$row = $source['row'] ?? array();
				return ( is_array( $row ) && isset( $row[ $field ] ) ) ? $row[ $field ] : array();
		}
		return array();
	}

	if ( 'refs' === $type ) {
		$field = $step['field'] ?? '';
		if ( '' === $field ) {
			return '';
		}
		switch ( $kind ) {
			case 'post':
				// ACF-COMPATIBLE, not ACF-mandatory (SPEC §V16). Try the canonical ACF
				// relationship reader FIRST: type-guarded to relationship|post_object,
				// returns the PLURAL array (feeds the §V6 coercer). On empty — ACF
				// absent, the field is not an ACF relationship, or a non-ACF handler
				// (Pods/Carbon/core) stored the id(s) in plain meta — FALL BACK to a raw
				// get_post_meta() on the source post, which asks nothing about field
				// type. bws_pipeline_ref_to_posts then coerces whatever shape the raw
				// meta holds (id / list of ids), with its string-keyed-assoc guard
				// preventing per-scalar fabrication (review #2).
				$post_ref_id = (int) ( $source['id'] ?? 0 );
				if ( function_exists( 'bws_get_related_posts_data' ) ) {
					$acf = bws_get_related_posts_data( $post_ref_id, $field );
					if ( ! empty( $acf ) ) {
						return $acf;
					}
				}
				return get_post_meta( $post_ref_id, $field, true );
			case 'term':
				// Scalar or array: a Relationship field holds a list, a single
				// Post Object field returning Post ID a scalar.
				return function_exists( 'bws_meta_handler_read_preserving_arrays' )
					? bws_meta_handler_read_preserving_arrays( (int) ( $source['id'] ?? 0 ), $field, 'get_term_meta' )
					: ( function_exists( 'get_field' )
						? get_field( $field, 'term_' . (int) ( $source['id'] ?? 0 ) )
						: get_term_meta( (int) ( $source['id'] ?? 0 ), $field, true ) );
			case 'user':
				return function_exists( 'get_field' )
					? get_field( $field, 'user_' . (int) ( $source['id'] ?? 0 ) )
					: get_user_meta( (int) ( $source['id'] ?? 0 ), $field, true );
			case 'site':
				// The options store, via the SAME 'option' selector the `rows` arm
				// uses — a globally configured "featured partner" reads the way a
				// per-post one does. Non-ACF fallback mirrors the other kinds'.
				if ( ! function_exists( 'bws_site_key_readable' ) || ! bws_site_key_readable( $field ) ) {
					return '';
				}
				return function_exists( 'get_field' ) ? get_field( $field, 'option' ) : get_option( $field );
			case 'meta_row':
				$row = $source['row'] ?? array();
				return is_array( $row ) ? ( $row[ $field ] ?? '' ) : '';
		}
	}

	return '';
}
}
