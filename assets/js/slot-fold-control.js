/**
 * `bws-slot-fold` — the composite control that owns ONE folded slot value.
 *
 * One option key per slot, whose VALUE holds the slot's whole configuration
 * (source chain + field read + per-slot options). The control parses that value on
 * mount and REWRITES IT IN FULL on every commit (DECISION 2: the control is the
 * editor-side source of truth for the value; it never patches a fragment).
 *
 * REPEATER MODEL. Cardinality is EXPLICIT — add/remove — not a side effect of how
 * far the author has configured. Slots 1..min always render; slot N ≥ min+1 renders
 * when it HOLDS A VALUE, and the add button writes that value (the seed). So no
 * "armed but empty" state exists to lose on remount, and cardinality is derived from
 * CONTENT, which is the only thing that durably survives a remount.
 *
 * NOTHING IN HERE IS HAND-AUTHORED VOCABULARY:
 * - The GRAMMAR comes from window.bwsSlotFold (assets/js/slot-fold-grammar.js, the
 *   tested twin of the PHP owner). This control never parses or emits wire itself.
 * - Every ENUM, LABEL and NOUN arrives on the PHP option definition, derived from
 *   the shipped builders (the source twin, the read twin, the text leaf, the
 *   traversal options). Hand-porting those strings is how four copies of the read
 *   enum arose and how image's `Return type:` / `Return image as:` drifted; a
 *   control that re-types them re-creates the drift it was built to remove.
 * - The FIELD CONFIGURATION NOTE (#96) arrives the same way, on a second PHP channel:
 *   the field-discovery envelope, whose entries carry their own note SEGMENTS. This
 *   control looks a note up by field key and renders the segments it is handed; it
 *   never inspects `max`, `multiple` or a bidirectional setting, so the six cases and
 *   their derivation live in one pure PHP function rather than half here.
 *
 * `inferIntent()` is ADVISORY TEXT and never a gate. It is the residue of a cut 2×2
 * intent radio that also drove axis VISIBILITY, which tangled reveal state with slot
 * existence. It describes what a slot varies against its predecessor; it must never
 * regrow authority over what renders or what serializes.
 *
 * @package BWS_Dynamic_Tags
 * @since   1.17.0
 */
( function () {
	'use strict';

	if ( ! window.wp || ! wp.hooks || ! wp.element || ! wp.components ) {
		return;
	}
	if ( ! wp.components.SelectControl || ! wp.components.Button ) {
		return;
	}
	// Hard dependencies. The grammar twin owns reading and writing the wire; the migrate
	// twin owns which legacy sibling keys this container has (so a commit does not delete
	// a TAG-level option that happens to share a slot axis's name). A partial fallback for
	// either would emit something the renderer does not parse, or strip wire that is still
	// load-bearing — both worse than not mounting. The option-group wrapper owns the class
	// names the boxes here are painted with, for the same reason: a fallback copy of them
	// is a second declaration of the box, which is the drift this control's boxes exist
	// downstream of.
	if ( ! window.bwsSlotFold || ! window.bwsSlotFoldMigrate || ! window.bwsOptionGroup ) {
		return;
	}

	var el            = wp.element.createElement;
	var Fragment      = wp.element.Fragment;
	var useState      = wp.element.useState;
	var SelectControl = wp.components.SelectControl;
	var TextControl   = wp.components.TextControl;
	var Button        = wp.components.Button;
	var __            = wp.i18n ? wp.i18n.__ : function ( s ) { return s; };
	var fold          = window.bwsSlotFold;
	var migrate       = window.bwsSlotFoldMigrate;

	// ── Layout ───────────────────────────────────────────────────────────────
	// The box marks a GROUP (the whole source chain / the whole field picker), not an
	// individual step: boxing each step made a multi-step chain read as N peer objects
	// rather than one path, and stacked three borders deep once the field filters
	// landed. Nesting reads by WEIGHT instead — slot rule 2px > step rule 1px.
	// No marginBottom anywhere: the modal content column already applies a 15px
	// row-gap, so a margin of our own double-spaces against it.
	//
	// The box ITSELF is not declared here. `bws-group` is owned by option-group.js,
	// which draws the same box around a BASE tag's separately-rendered controls — and a
	// slot's box and a base tag's box being two declarations is exactly how the base-tag
	// chain control came to ship an untinted variant with a differently-placed caption.
	var STEP_RULE = { borderTop: '1px solid #ddd', marginTop: '10px', paddingTop: '10px' };
	var CLS = window.bwsOptionGroup.CLS;
	// Stock control labels sit tight against whatever precedes them, so a label
	// following another control reads as belonging to it. Space the OWNER — we do not
	// control the stock components' internal markup.
	var STACKED = { marginTop: '14px' };

	// No stylesheet of its own any more. Both rules this file used to inject — the tinted
	// box showing through a ComboboxControl's suggestions container, and that control's
	// label sitting flush against the filters above it — are properties of being INSIDE A
	// BOX, not of being inside a slot, and base tags have boxes now. They live with the
	// box, in option-group.js. The `bws-slot-fold` class stays on the picker wrappers as
	// a hook for anything genuinely slot-specific.

	// ── Config (all of it PHP-derived; see the header) ───────────────────────

	/**
	 * Read the fold config off the option definition, with inert defaults. An
	 * unregistered noun is a REGISTRATION bug, so the fallbacks here exist to keep a
	 * misregistered tag renderable, not to supply vocabulary.
	 */
	function foldConfig( cfg ) {
		var c = ( cfg && cfg.fold ) || {};
		return {
			container: c.container || 'join',
			combining: !! c.combining,
			perSlotUse: false !== c.perSlotUse,
			// The container's slot read is a datetime read LIST (PHP: `try_per_slot_reads`, set
			// only when true). The grammar twin is told, never left to infer it from a value, and
			// it must be carried here: this return is a named key list, not a merge.
			perSlotReads: !! c.perSlotReads,
			// That list's whole definition (bws_get_datetime_reads_option() plus `sameLabel`),
			// shipped for the datetime read control each slot card mounts. Named here for the
			// same reason as the flag above.
			readsOption: c.readsOption || null,
			// The era the legacy flat wire was authored in (defaults to the live shape).
			flatPerSlotUse: fold.flatEraPerSlotUse( c ),
			min: c.min || 2,
			max: c.max || 5,
			noun: c.noun || '',
			// Slots hang off a source the TAG states, and start from it.
			tagSource: !! c.tagSource,
			// Under a tag source a later slot copies a sibling's chain, never carries it.
			copies: !! c.tagSource,
			// A `same` with nothing before it reads the parent (a table's row). Without this it
			// reads nothing, so the control clears it.
			sameReadsParent: !! c.sameReadsParent,
			// Retired `src` tokens, which are never a tag source.
			retiredSrc: c.retiredSrc,
			// A slot with no stated limit shows everything, so none is ever written for it.
			unbounded: !! c.unbounded,
			srcRows: c.srcRows || [],
			srcRowsWithSame: c.srcRowsWithSame || [],
			// The root an absent source spells. On a base tag that is the tag's ambient
			// entity; on a SLOT it is `current`, at every ordinal: the renderer resolves an
			// absent source against the ambient entity, and only an explicit `same` carries
			// the previous slot's. Both are derived from the row their own enum leads with,
			// so neither can disagree with the list the author picks from. See
			// bws_build_src_chain_option() / bws_build_fold_slot_options().
			defaultRoot: c.defaultRoot || '',
			// The read-axis twin of defaultRoot: what slot 1's read spells when absent.
			// See bws_build_fold_slot_options().
			defaultRead: c.defaultRead || '',
			// The full step vocabulary, one record per WIRE slug (#70): label, which arg
			// key the step consumes, the kinds it accepts (the ENGINE's own refusal
			// list) and the kind it produces. See bws_fold_wire_vocabulary(). Absent
			// facts stay permissive — this feeds a DISPLAY filter, never a gate.
			steps: c.steps || {},
			// The `produces` value that means "the kind this step was given" (`parent`), so
			// kindIn() reads the kind through it. '' = no such step.
			settles: c.settles || '',
			// The per-container OFFER: an ordered slug list, the only per-container
			// step fact. Labels come off `steps`, never typed beside the offer.
			offer: c.offer || [],
			// Root token → parse-time resolved kind (only `site` has one).
			roots: c.roots || {},
			// Roots no step may follow (the engine refuses one): the editor offers none after them.
			// A separate list from `roots`, whose kind would OFFER steps. See bws_fold_wire_vocabulary().
			noStepRoots: c.noStepRoots || [],
			// Roots whose item IS the read: the slot's Field group is hidden under one, and a
			// switch to one strips the slot's read. See BWS_FOLD_FIXED_READ_ROOTS.
			fixedReadRoots: c.fixedReadRoots || [],
			// The heading over the first-step steps, when a container's lead root is not
			// the ambient entity (table: "Starting from Tag Source"). '' = rootMenu's own.
			stepGroup: c.stepGroup || '',
			// The per-step limit control's whole vocabulary — label, placeholder and
			// BOTH help forms (#95). Container-invariant, because a step's `limit[N]`
			// belongs to the wire's step grammar, and shipped for the same reason every
			// other string here is: a control that re-types one re-creates the drift the
			// derived config exists to remove. See bws_fold_wire_vocabulary().
			limitOption: c.limitOption || {},
			readRows: c.readRows || [],
			readRowsWithSame: c.readRowsWithSame || [],
			readLabel: c.readLabel || '',
			taxonomies: c.taxonomies || [],
			refOption: c.refOption || null,
			keyOption: c.keyOption || null,
			fixedOption: c.fixedOption || null,
			rowsOption: c.rowsOption || null,
			// The column heading control's label and help, shipped on a {{table}} slot only
			// (bws_build_fold_slot_options); null elsewhere, which is what hides the control.
			headerOption: c.headerOption || null,
			// True on a {{table}} slot only: the column card also draws Column Width and the
			// column text styles (assets/js/table-style-control.js owns the fields).
			styleOption: !! c.styleOption,
			// The LEGACY per-slot axes, PHP-derived (bws_fold_slot_flat_axes) — this
			// control never lists them. A hand-kept list deleted a try_ template's
			// TAG-level `limit` and a try_datetime_single's TAG-level `key` on first
			// touch, because both are spelled exactly like slot 1's axes.
			// An EMPTY list is a statement (no per-slot legacy axes: {{table}} shipped
			// folded); only an absent one falls back (slot-fold-migrate.js slotAxes()).
			flatAxes: c.flatAxes,
			// The template's COLLAPSING capability (ADR 0007), PHP-set only when true
			// (bws_build_src_chain_option / bws_build_fold_slot_options). It must be
			// carried through this normalizer explicitly: the return below is a fresh
			// object with a named key list, not a merge, so a key absent HERE is absent
			// from every consumer no matter what PHP sent. Two of them read it — the
			// per-step limit suppression and the field note's consequence clause — and
			// both silently reverted to the non-collapsing branch while the config that
			// feeds them was correct end to end.
			takesFirstUsable: !! c.takesFirstUsable
		};
	}

	/** The step record a wire slug names, or null — known-ness IS presence in `steps`. */
	function stepDef( conf, slug ) {
		return ( conf.steps && conf.steps[ slug ] ) || null;
	}

	/**
	 * The ARG a step consumes — the compiler seam's own value (`field` / `slug`),
	 * arriving on the vocabulary record, never typed here. Comparing two slugs' answers
	 * is what decides whether a slug switch keeps the field: two steps that both
	 * consume a FIELD keep it across the switch. (The retired comparison used engine
	 * spellings, under which `refs` ↔ `rows` compared unequal and dropped the field
	 * — unreachable only because no container offered both.)
	 *
	 * '' means the slug takes no arg — a root, an unknown slug, or a registration that
	 * shipped no vocabulary — which is what gates the Add-step row.
	 */
	function stepArg( conf, slug ) {
		var def = stepDef( conf, slug );
		return ( def && def.arg ) || '';
	}

	// A discovered field type → the `refs` qualifier its pick writes. `null` is "none": a
	// Relationship or Post Object field holds posts, the default, so any qualifier goes. A
	// type absent here (an untyped key, Select) says nothing, and the qualifier stays as it was.
	// The words themselves come from the vocabulary, so a word the render does not know is
	// never written.
	var QUALIFIER_BY_FIELD_TYPE = { taxonomy: 'terms', user: 'users', relationship: null, post_object: null };

	/**
	 * The qualifier a `refs` step carries after a pick: what the picked field's types agree on,
	 * else `current`. A field whose merged types disagree (one key, two homes, two types)
	 * answers nothing, because writing either would assert a kind the other contradicts.
	 *
	 * @param {Object}      conf    Derived fold config.
	 * @param {Object|void} picked  { types: [...] } from the picker, absent for a typed key.
	 * @param {string|void} current The qualifier the step holds now.
	 * @return {string|null|void} The qualifier to write (`null` removes it).
	 */
	function qualifierFor( conf, picked, current ) {
		var said = qualifierForTypes( conf, ( picked && picked.types ) || [] );
		return ( undefined === said ) ? current : said;
	}

	/**
	 * What a set of field types says the `refs` qualifier should be: `null` (none), a word, or
	 * `undefined` when the types say nothing (no types, an unlisted type, an untyped entry among
	 * them, or types that disagree). The one rule behind a pick's write and the kind warning.
	 */
	function qualifierForTypes( conf, types ) {
		if ( ! types.length ) {
			return undefined;
		}
		var words = ( stepDef( conf, 'refs' ) || {} ).qualifiers || {};
		var answers = types.map( function ( t ) {
			return Object.prototype.hasOwnProperty.call( QUALIFIER_BY_FIELD_TYPE, t ) ? QUALIFIER_BY_FIELD_TYPE[ t ] : undefined;
		} );
		var first = answers[ 0 ];
		if ( undefined === first || answers.some( function ( a ) { return a !== first; } ) ) {
			return undefined;
		}
		return ( null === first || words[ first ] ) ? first : undefined;
	}

	/**
	 * Select rows for the per-container OFFER, labelled from the one vocabulary. A slug
	 * with no record keeps its slug as its label — display-permissive, matching the
	 * stored-slug rule below.
	 */
	function offerRows( conf ) {
		return ( conf.offer || [] ).map( function ( slug ) {
			var def = stepDef( conf, slug );
			return { value: slug, label: ( def && def.label ) || slug };
		} );
	}

	/**
	 * The first step's menu ORDER: the ambient lead (`same`, the default root), the steps
	 * that start from it grouped as "Starting from Current Context", then our own roots, `site`,
	 * and last any integration roots grouped as "Integrations".
	 *
	 * A grouped row carries its group's label as `group`; optionNodes() turns runs of
	 * them into native <optgroup>s (window.bwsOptionNodes). A value already offered keeps its first row, so a
	 * slot's `refs` (a root row there, respelled from flat `ref`) and the `refs` step
	 * show once.
	 *
	 * @param {Array}  roots       The surface's root rows (`integration` flags another plugin's).
	 * @param {Array}  steps       The step rows offered at position 0.
	 * @param {string} defaultRoot The root an absent source means.
	 * @param {string} stepGroup   The steps' optgroup heading ('' = "Starting from Current Context").
	 * @param {Array}  actions     Rows that are actions rather than roots (a table column's
	 *                             copy entry), placed right after the steps.
	 * @return {Array} Rows, ordered and de-duplicated.
	 */
	function rootMenu( roots, steps, defaultRoot, stepGroup, actions ) {
		function isLead( r ) {
			return 'same' === r.value || ( !! defaultRoot && defaultRoot === r.value );
		}
		function inGroup( label ) {
			return function ( r ) { return Object.assign( {}, r, { group: label } ); };
		}
		var seen = {};
		return roots.filter( isLead )
			.concat( steps.map( inGroup( stepGroup || __( 'Starting from Current Context', 'generateblocks' ) ) ) )
			.concat( actions || [] )
			.concat( roots.filter( function ( r ) { return ! isLead( r ) && ! r.integration && 'site' !== r.value; } ) )
			.concat( roots.filter( function ( r ) { return 'site' === r.value; } ) )
			.concat( roots.filter( function ( r ) { return r.integration; } ).map( inGroup( __( 'Integrations', 'generateblocks' ) ) ) )
			.filter( function ( r ) {
				if ( seen[ r.value ] ) {
					return false;
				}
				seen[ r.value ] = true;
				return true;
			} );
	}

	/**
	 * The ROOT ARGUMENT declaration for one root slug, or null (FW-39, D5/D6).
	 *
	 * Read off the SAME `srcRows`/`srcRowsWithSame` rows the root's own SelectControl
	 * offers from — `bws_registered_root_rows()`'s one appender is what both authoring
	 * surfaces already read their root enum through, so a root offered with a picker on
	 * a base tag is offered with the same picker in a `{{join}}` field and a `try_`
	 * attempt (D11, D15) with no second lookup here.
	 *
	 * @param {Object} conf The fold config.
	 * @param {string} slug A root slug (position-0 only; a step slug never matches).
	 * @return {Object|null} `{ label, control, argless, kind }`, or null when this slug
	 *                       takes no argument.
	 */
	function rootArgOf( conf, slug ) {
		var pools = [ conf.srcRows || [], conf.srcRowsWithSame || [] ];
		for ( var p = 0; p < pools.length; p++ ) {
			for ( var i = 0; i < pools[ p ].length; i++ ) {
				if ( pools[ p ][ i ].value === slug && pools[ p ][ i ].arg ) {
					return pools[ p ][ i ].arg;
				}
			}
		}
		return null;
	}

	// ── Incomplete-step / incomplete-read warnings ──────────────────────────
	//
	// One shape, one voice, one place: "This <noun> will be skipped unless …". The
	// NOUN is the container's registered one (attempt / field / column), so the warning
	// names what the author sees on the panel header and the Add button rather than a
	// third word for the same thing.
	//
	// THE PROMISE IS THE SEAM'S, NOT THIS CONTROL'S. "Will be skipped" is true because
	// bws_fold_slot_chain_options() skips an incomplete slot — including, since the
	// `'step'` reason landed, a `terms` step with no taxonomy. Before that it flattened
	// such a step to an empty `srcTermIn`, which is how "no term step" is spelled, so the
	// slot silently read the UN-HOPPED entity and handed the author a plausible wrong
	// value. If that skip is ever relaxed, this wording is a lie that reads as
	// reassurance, and it must move with it.

	/** `sprintf` if wp.i18n has it, else naive %s substitution. */
	function fmt( pattern, arg ) {
		return ( wp.i18n && wp.i18n.sprintf )
			? wp.i18n.sprintf( pattern, arg )
			: pattern.replace( '%s', arg );
	}

	/** `sprintf` with two positional args (`%1$s`, `%2$s`), same fallback. */
	function fmtN( pattern, a, b ) {
		return ( wp.i18n && wp.i18n.sprintf )
			? wp.i18n.sprintf( pattern, a, b )
			: pattern.replace( '%1$s', a ).replace( '%2$s', b );
	}

	/** A qualifier word as a translated noun for the kind warning; an unlisted word shows as is. */
	function kindNoun( word ) {
		var nouns = {
			posts: __( 'posts', 'generateblocks' ),
			terms: __( 'terms', 'generateblocks' ),
			users: __( 'users', 'generateblocks' )
		};
		return nouns[ word ] || word;
	}

	function warnNode( keyName, text, role ) {
		return el( 'p', {
			key: keyName,
			role: role || null,
			style: { fontSize: '11px', color: '#a00', margin: '4px 0 0' }
		}, text );
	}

	/**
	 * Whether a `refs` step's stated kind disagrees with its field's type, where the editor can see
	 * that type, and what the one-click fix writes. Null when it agrees or the type cannot be seen:
	 * no picker, no discovery envelope, nothing discovered under the key, an untyped entry, a type
	 * the control writes nothing for, or types that disagree. Silence is the safe answer, because
	 * the render refuses a mismatch either way and a wrong warning would send the author after a
	 * fault that is not there. The types are the picker's own reach rule (a row after a `rows`
	 * step reads that repeater's sub-fields), so the warning and a pick can never disagree.
	 *
	 * @param {Object} conf       Derived fold config.
	 * @param {Object} stepObj    The `refs` step.
	 * @param {Object} pickerState The state the step's own picker is handed (source token included).
	 * @return {Object|null} `{ holds, reads, qualifier }` (nouns, and the qualifier to write), or null.
	 */
	function kindMismatch( conf, stepObj, pickerState ) {
		var picker = window.bwsFieldComboControl;
		if ( ! stepObj.arg || ! picker || ! picker.reachableTypes ) {
			return null;
		}
		var want = qualifierForTypes( conf, picker.reachableTypes( window.bwsFieldEnvelope, pickerState, 'key', stepObj.arg ) );
		var have = stepObj.qualifier || null;
		if ( undefined === want || want === have ) {
			return null;
		}
		// The qualifier word is the noun (`terms`); no word is posts, the default.
		return { holds: want || 'posts', reads: have || 'posts', qualifier: want };
	}

	var DRAFT_BOX = {
		display: 'block',
		padding: '8px 12px',
		background: '#fff',
		borderLeft: '4px solid #cc1818',
		boxShadow: '0 0 0 1px #e0e0e0',
		color: '#cc1818'
	};

	// ── Field configuration note (#96) ──────────────────────────────────────
	//
	// A statement about the FIELD the author just picked, not about the control: what
	// ACF does and does not enforce about how many entries that field can hold. It sits
	// between the field key control and the limit control, so it reads as the setup for the
	// number about to be chosen — an adjacency left implicit, since the note carries no
	// call to action.
	//
	// DESCRIBES, NEVER GATES. No wire moves, no save is blocked, no rendered output
	// changes; a note is added to the tree and nothing else is conditioned on it.
	//
	// Neutral grey panel with a left rule, unlabelled and with no icon: distinct from
	// the muted help text above it and from the red validation message below, and
	// carrying no second hue, because it is neither advice nor an error. No icon
	// because every note opens by naming its own kind, so one would repeat the first
	// two words. The note and the red message cannot appear together anyway — the note
	// requires a selected field, the message fires only when none is set.
	var NOTE_PANEL = {
		fontSize: '11px',
		lineHeight: 1.5,
		margin: '6px 0 0',
		padding: '8px 10px',
		background: '#f0f0f0',
		borderLeft: '3px solid #c3c4c7',
		color: '#1e1e1e'
	};
	var NOTE_EMPH = { fontWeight: 600 };

	/**
	 * The note SEGMENTS for a field key, or null.
	 *
	 * Read off the field-discovery envelope the server inlines for the editor
	 * (`window.bwsFieldEnvelope`, includes/rest/field-discovery.php) — the same PHP
	 * channel the picker's own rows come from, so the note and the row an author picked
	 * it from can never describe different fields.
	 *
	 * AMBIGUITY IS SILENCE, matching how the field picker treats a key that maps to more
	 * than one discovered field its source does not settle ("show the bare key, assert
	 * nothing").
	 * The wire stores a BARE key, which two entries of different kinds can share — a
	 * post `partners` and a term `partners` — and a note is a claim about one specific
	 * field's configuration. So a note shows only where every entry holding that key
	 * agrees; disagreement, including one entry with a note and one without, yields
	 * nothing rather than a plausible claim about the wrong field.
	 *
	 * An absent envelope (no discovery on this page) is likewise silence, not a
	 * fallback: with no definitions in hand there is nothing to say.
	 *
	 * Its own walk over the envelope, not field-combo-control.js's `envelopeToRecords()`:
	 * the picker MERGES same-key entries into one offerable row, while a note must notice
	 * that two of them DISAGREE.
	 */
	function fieldNote( fieldKey ) {
		var env = window.bwsFieldEnvelope;
		if ( ! fieldKey || ! env || 'object' !== typeof env ) {
			return null;
		}
		var seen = [];
		var found = null;
		Object.keys( env ).forEach( function ( kind ) {
			( env[ kind ] || [] ).forEach( function ( group ) {
				( ( group && group.fields ) || [] ).forEach( function ( f ) {
					if ( ! f || f.name !== fieldKey ) {
						return;
					}
					var note = ( f.note && f.note.length ) ? f.note : null;
					// '-' is the signature of "this entry has no note", which must
					// DISAGREE with a note rather than being skipped over.
					var sig = note ? JSON.stringify( note ) : '-';
					if ( seen.indexOf( sig ) === -1 ) {
						seen.push( sig );
						if ( note && ! found ) {
							found = note;
						}
					}
				} );
			} );
		} );
		return ( 1 === seen.length && found ) ? found : null;
	}

	/**
	 * Render note segments in order, weighting the ones marked `emph`.
	 *
	 * A LIST of segments rather than a string plus a trailing emphasis field: a trailing
	 * field would bake in "emphasis always falls last", which is true only of the cases
	 * that have any today. Position is carried by the structure, so a second emphasised
	 * fragment, or one mid-note, needs no shape change here or in PHP.
	 */
	function noteNode( segments, dropConsequence ) {
		var kids = [];
		( segments || [] ).forEach( function ( seg, i ) {
			if ( ! seg || ! seg.text ) {
				return;
			}
			// On a collapsing tag (takesFirstUsable) the note keeps its multi-value
			// FACT and loses its CONSEQUENCE clause — the segment PHP marks
			// `consequence` — because "all entries will be results" is false on a tag
			// that renders one. The note says nothing about collapsing itself: that is
			// the chain's axis, not a field's (the group-end advisory carries it).
			if ( dropConsequence && seg.consequence ) {
				return;
			}
			if ( kids.length ) {
				kids.push( ' ' );
			}
			kids.push( el( 'span', {
				key: 'seg' + i,
				style: seg.emph ? NOTE_EMPH : null
			}, seg.text ) );
		} );
		return kids.length ? el( 'div', { key: 'fieldnote', style: NOTE_PANEL }, kids ) : null;
	}

	/**
	 * The FIELD-LABEL ACTION beneath a table column's field picker: one link offering the
	 * picked field's label as the column header, shown only while the header differs from
	 * it. The picker's selected row already names the label, so a line restating it would
	 * be redundant; what the author lacks is the one-click way to use it. Placed with the
	 * field because the label is the field's; the copy names the header as its destination.
	 * Click-to-apply, never a placeholder: it writes nothing until clicked, so an unset
	 * header stays unset and the `<thead>` gate reads the column as headerless. Copy is
	 * PHP's (`headerOption.labelApply`).
	 *
	 * Clicking unmounts the link (the header now matches), so focus moves to the header
	 * field it just filled rather than falling back to the document body.
	 *
	 * WHICH LABEL is the picker's to say (field-combo-control.js `reachableLabel()`, the
	 * reach rule's owner), asked of the same synthetic context the picker renders against,
	 * so the action and the picker's selected row settle an ambiguous key by one rule. No
	 * picker, no action: silence, never a second copy of the rule.
	 */
	function labelAction( conf, slot, write, parentChain, headerId ) {
		var opt = conf.headerOption || {};
		var read = slot.read;
		var picker = window.bwsFieldComboControl;
		var label = ( opt.labelApply && read && 'key' === read.kind && picker && picker.reachableLabel )
			? picker.reachableLabel( window.bwsFieldEnvelope, fieldContext( slot, function () {}, parentChain, conf ).state, 'key', read.field )
			: null;
		if ( ! label || label === slot.header ) {
			return null;
		}
		return el( Button, {
			key: 'labelapply',
			variant: 'link',
			style: { marginTop: '6px' },
			onClick: function () {
				write( Object.assign( {}, slot, { header: label } ) );
				window.bwsFocusAfter.byId( headerId );
			}
		}, fmt( opt.labelApply, label ) );
	}

	// ── Slot structs ────────────────────────────────────────────────────────

	/** An empty slot struct in the grammar's shape. */
	function emptySlot() {
		return { header: null, type: null, chain: [], read: null, opts: {}, extra: [] };
	}

	function step( slug, arg, limit, qualifier ) {
		var out = { slug: slug, arg: ( void 0 === arg ? null : arg ), limit: ( void 0 === limit ? null : limit ), extra: [] };
		if ( qualifier ) {
			out.qualifier = qualifier;
		}
		return out;
	}

	/**
	 * The SEED a newly added slot is created with — CONTAINER-DEPENDENT, and that is
	 * the whole point of the parameter.
	 *
	 * Both containers seed `src(same)`: reading a different field off the same source
	 * is the common case in combining and the point of carry-forward in selecting.
	 * The READ axis diverges. A SELECTING slot seeds `use(same)` (same field, different
	 * source = a fallback chain). A COMBINING slot seeds the read UNSET, because
	 * choosing a field IS the configuration act there — seeding `same` would create a
	 * slot that assembles the identical datum twice. The spike used one seed for both
	 * because it only ever ran one container.
	 *
	 * A selecting container with NO per-slot read axis (`try_permalink` and friends,
	 * whose read is a tag-level option) seeds no read either: the sentinel would name
	 * an axis the tag does not have, and no control would render it.
	 */
	function seedSlot( conf ) {
		var slot = emptySlot();
		// A TABLE column starts at its row, so its chain is empty — and an empty slot writes
		// nothing, which would add no column. The pending keyed read is what it stores.
		if ( conf.copies ) {
			slot.read = { kind: 'key', field: '' };
			return slot;
		}
		slot.chain = [ step( 'same' ) ];
		// A slot whose read is a datetime read list carries a `use` axis of its own, whatever
		// `perSlotUse` says: `use(same)` is how a later slot reuses the previous one's reads.
		slot.read = ( conf.combining || ! ( conf.perSlotUse || conf.perSlotReads ) ) ? null : { kind: 'same' };
		return slot;
	}

	/**
	 * A slot as the control and the removal path read it. Under per-slot datetime reads a
	 * slot 2+ that states no read IS carrying the previous slot's whole read (the renderer's
	 * rule), so it is read as `same`: one spelling of one meaning, which removal then
	 * materializes, the advisory then counts, and the read control then shows as the
	 * "Same as previous slot" row. Slot A with no read is read-less and stays null.
	 */
	function carryRead( slot, ordinal, conf ) {
		if ( slot && conf.perSlotReads && ! slot.read && carriesOver( ordinal, conf ) ) {
			slot.read = { kind: 'same' };
		}
		return slot;
	}

	/** The root that means "the parent's resolved source" (BWS_FOLD_INHERIT_ROOT). */
	var INHERIT = 'inherit';

	/** The copy entry's menu value. An action, never written; no root token can spell it. */
	var COPY_PREVIOUS = '(copy)';

	/**
	 * Whether slot n may carry the previous slot's source (`same`): its first menu offers
	 * `same`, a new slot is seeded with it, and emptying the chain writes it back. An ABSENT
	 * source is not `same`; it resolves to the container's default root. A slot under a tag
	 * source copies instead (`conf.copies`): a chain, never a pointer at a sibling.
	 */
	function carriesOver( ordinal, conf ) {
		return ordinal >= 2 && ! conf.copies;
	}

	/** A chain with a leading `same` written out as what it names, its own steps after it. */
	function namedChain( chain, n, state, conf ) {
		if ( ! chain.length || 'same' !== chain[ 0 ].slug ) {
			return chain.slice();
		}
		var from = carriedFrom( n, state, conf );
		var own = chain.slice( 1 );
		var carried = from ? namedChain( from.slot.chain, from.n, state, conf ) : [];
		return fold.chainJoin( carried, own, conf ).concat( own );
	}

	/**
	 * A chain read the way a slot under a tag source is: stated in full, root first.
	 *
	 * A `src(same)` is EXPANDED (namedChain()) into the chain of the last earlier slot that
	 * renders (empty where none does, which a {{table}} reads as the row and {{join}} never
	 * reaches, see dropStranded()). A chain that LEADS with a step gains its `inherit` root, except a
	 * borrowing `refs` outside a table. A lone default root then strips.
	 * The control displays this and writes it on the next edit, so hand-written wire
	 * canonicalizes without anyone opening it on purpose.
	 *
	 * @param {Array}  chain Parsed chain.
	 * @param {number} n     The slot's ordinal.
	 * @param {Object} state Whole option map (earlier slots are read off it).
	 * @param {Object} conf  Fold config.
	 * @return {Array} Canonical chain.
	 */
	function columnChain( chain, n, state, conf ) {
		var out = conf.copies ? namedChain( chain, n, state, conf ) : chain.slice();
		// A hand-written argless `refs` borrows an earlier slot's field only while it LEADS
		// (bws_fold_slot_chain_options()), so where nothing reads the parent it takes no root.
		var borrows = ! conf.sameReadsParent && out.length && 'refs' === out[ 0 ].slug && ! out[ 0 ].arg;
		if ( out.length && stepDef( conf, out[ 0 ].slug ) && ! borrows ) {
			out = [ step( INHERIT ) ].concat( out );
		}
		return stripDefaultRoot( out, n, conf );
	}

	/**
	 * The chain a position's PREDECESSOR is read off: the parent's chain stands in for an
	 * `inherit` root (and for an empty chain, which means the parent where there is one).
	 * Without a parent the chain is its own lineage.
	 */
	function lineageOf( chain, parentChain ) {
		if ( ! parentChain ) {
			return chain;
		}
		if ( ! chain.length ) {
			return parentChain;
		}
		return INHERIT === chain[ 0 ].slug ? parentChain.concat( chain.slice( 1 ) ) : chain;
	}

	/** The tag-level source chain a slot hangs off, parsed off state. */
	function parentChainOf( state, conf ) {
		var src = fold.tagSource( state, conf.retiredSrc );
		var parsed = src ? fold.parseChain( src ) : [];
		return Array.isArray( parsed ) ? parsed : [];
	}

	/**
	 * Drop a lone root that only RESTATES what an absent chain already spells.
	 *
	 * Reachable now that the default root is displayed: picking another source and
	 * picking `Current Context` back would otherwise serialize `src(current)` where the slot
	 * previously held nothing, so merely LOOKING at a slot could change its wire.
	 *
	 * Where a slot carries over (carriesOver) only slot 1 strips: a slot >=2's `same` is
	 * written on purpose — absence there is a RESET rather than a carry-over, so an explicit
	 * carry-over has to be stated (see writeChainAt). Stripping it would silently convert one
	 * into the other. Under a tag source no slot carries over, so every ordinal strips.
	 */
	function stripDefaultRoot( chain, ordinal, conf ) {
		if ( carriesOver( ordinal, conf ) || 1 !== chain.length || ! conf.defaultRoot ) {
			return chain;
		}
		var only = chain[ 0 ];
		return ( only.slug === conf.defaultRoot && ! only.arg && ! only.limit ) ? [] : chain;
	}

	/**
	 * Legacy sibling keys for slot n — dropped on ANY commit (touch-migration).
	 *
	 * Container-derived, never listed here: only the axes this container owns PER SLOT
	 * are the slot's to delete. On a try_ template `limit` (and on the read-less shapes
	 * `use`/`key`) is a TAG-level option spelled exactly like slot 1's axis, so a
	 * hand-kept list deleted the option the resolver reads.
	 */
	function legacyKeys( n, conf, state ) {
		var keys = migrate.legacyKeys( conf || {}, n );
		// A combining tag's bare `src` may be the TAG's source, which no slot owns.
		if ( 1 === n && conf && conf.combining && state && '' !== fold.tagSource( state, conf.retiredSrc ) ) {
			return keys.filter( function ( key ) {
				return 'src' !== key;
			} );
		}
		return keys;
	}

	/**
	 * Read slot n as a struct whichever wire era it is stored in.
	 *
	 * The legacy read goes through the FILTERED state for the same reason the delete list
	 * is derived: an unfiltered map hands a tag-level `key` to the mapper, which folds it
	 * into slot 1 as that slot's read.
	 */
	function readSlot( n, state, conf ) {
		var raw = state[ fold.slotKey( n ) ] || '';
		if ( raw ) {
			var parsed = fold.parseSlot( raw, conf.container, conf.perSlotReads );
			return parsed.error ? null : dropStranded( carryRead( parsed, n, conf ), n, state, conf );
		}
		var rec = fold.foldFromFlat( n, migrate.mapperState( state, conf ), conf.combining, conf.flatPerSlotUse, conf.retiredSrc );
		return ( rec && rec.slot ) ? dropStranded( rec.slot, n, state, conf ) : null;
	}

	/** The last slot before n that renders, which a `same` on slot n names; null when none. */
	function carriedFrom( n, state, conf ) {
		var slots = [];
		for ( var p = 1; p < n; p++ ) {
			slots[ p ] = readSlot( p, state, conf );
		}
		var rendered = renderedSlots( slots, state, conf );
		for ( var q = n - 1; q > 0; q-- ) {
			if ( rendered[ q ] ) {
				return { slot: slots[ q ], n: q };
			}
		}
		return null;
	}

	/**
	 * A copying slot's `same` with nothing to name renders nothing, so it loses its source
	 * AND its read: an emptied source alone would start reading the tag source.
	 */
	function dropStranded( slot, n, state, conf ) {
		var root = slot.chain[ 0 ];
		if ( conf.copies && ! conf.sameReadsParent && root && 'same' === root.slug && ! carriedFrom( n, state, conf ) ) {
			slot.chain = [];
			slot.read = null;
		}
		return slot;
	}

	/**
	 * Highest slot ordinal holding a value, floored at the container's minimum.
	 * Counts a slot present in EITHER era, so an unmigrated tag mounts with its true
	 * slot count.
	 */
	function slotCount( state, conf ) {
		var legacy = migrate.mapperState( state, conf );
		var highest = 0;
		for ( var i = 1; i <= conf.max; i++ ) {
			if ( state[ fold.slotKey( i ) ] ) {
				highest = i;
			} else if ( fold.foldFromFlat( i, legacy, conf.combining, conf.flatPerSlotUse, conf.retiredSrc ) ) {
				highest = i;
			}
		}
		return Math.max( conf.min, highest );
	}

	/** Slot n's struct stamped with the wire era render reads it in, for slotLimit(). */
	function inEra( slot, n, state ) {
		return Object.assign( {}, slot, { era: state[ fold.slotKey( n ) ] ? 'chain' : 'flat' } );
	}

	/** The relationship field a chain leaves for a later argless `refs`; '' when it states none. */
	function statedRef( chain ) {
		return chain.reduce( function ( ref, s ) {
			return ( 'refs' === s.slug && s.arg ) ? s.arg : ref;
		}, '' );
	}

	/**
	 * Write onto a slot behind the removal the limit it read before, where it would now
	 * read another. Only a list can be bounded: a number on a single source would be inert.
	 * A chain still starting with `same` or an argless `refs` may be a list, so it takes one
	 * too. An unbounded container never needs one written.
	 */
	function keepBound( slot, bound, carry, conf ) {
		var moved = Object.assign( {}, slot, { era: 'chain' } );
		var reads = fold.slotLimit( moved, carry, conf.combining ).carry;
		var root = slot.chain[ 0 ];
		var mayList = 0 === fold.slotLimitDefault( moved ) || ( root && ( 'same' === root.slug || ( 'refs' === root.slug && ! root.arg ) ) );
		if ( conf.unbounded || ! mayList || reads === bound ) {
			return;
		}
		// By slug, as slotLimit() reads a step limit: an argless `refs` borrows a field and fans.
		var fans = function ( s ) {
			return -1 !== fold.grammar.fanningSlugs.indexOf( s.slug );
		};
		var last = slot.chain.length - 1;
		var lastStep = slot.chain[ last ];
		if ( ! lastStep || ! fans( lastStep ) || void 0 === lastStep.limit || null === lastStep.limit || '' === lastStep.limit ) {
			slot.opts = Object.assign( {}, slot.opts, { limit: bound } );
		} else if ( 1 === slot.chain.filter( fans ).length && Number( bound ) > 0 && ( Number( reads ) <= 0 || Number( bound ) < Number( reads ) ) ) {
			// The last step's limit beats a slot-level one, so lower the step itself,
			// and only lower it: it already caps what a larger number would allow.
			// shortcut: with two or more list steps the bound cannot be written (a step
			// limit is per input), so the slot may show more; needs a wire that can.
			slot.chain[ last ] = Object.assign( {}, lastStep, { limit: bound } );
		}
	}

	/**
	 * A stored `same` written out as the chain it names can read more items than it did. `bound`
	 * is what the stored slot read, so editing its field leaves the count alone.
	 */
	function boundExpanded( next, bound, conf ) {
		var out = Object.assign( {}, next, { chain: next.chain.slice() } );
		keepBound( out, bound, null, conf );
		return out;
	}

	/**
	 * Which slots render, by ordinal: only these hand anything to a later slot. Twin of the
	 * skip rules in bws_fold_slot_chain_options(), held to them by slot-removal-test.php.
	 */
	function renderedSlots( slots, state, conf ) {
		var out = [];
		// Whether a `same` has anything to name yet: a slot under a tag source has that, and a try_
		// tag renders a slot A that holds nothing.
		var fed = conf.sameReadsParent || ( ! conf.combining && ! slots[ 1 ] && ! state[ fold.slotKey( 1 ) ] );
		var ref = '';
		slots.forEach( function ( slot, i ) {
			if ( ! slot || ( conf.combining && ! slot.read ) ) {
				return;
			}
			var own = ref;
			out[ i ] = slot.chain.every( function ( s, at ) {
				if ( 0 === at && 'same' === s.slug ) {
					return fed;
				}
				if ( 0 === at && 'refs' === s.slug && ! s.arg ) {
					return '' !== ref;
				}
				if ( ! s.arg ) {
					return -1 === fold.grammar.fanningSlugs.indexOf( s.slug );
				}
				if ( 'refs' === s.slug ) {
					own = s.arg;
				}
				return true;
			} );
			if ( out[ i ] ) {
				fed = true;
				ref = own;
			}
		} );
		return out;
	}

	/**
	 * Re-letter a {{join}} format's tokens after a removal. Reads them as
	 * bws_join_format_substitute() does (its twin, held to it by slot-removal-test.php): one
	 * pass, longest token first, `%%` skipped whole.
	 *
	 * The removed slot's token is kept, on a letter no slot holds: render reads that as an
	 * empty value and sheds its punctuation, so nothing here needs those rules, and none of
	 * the author's text is deleted. The next slot added takes that letter.
	 *
	 * Always written as letters: a number token moved in place can run into a digit typed
	 * after it (`%20`, slot 2 then "0", would become slot 10).
	 *
	 * @param {string} format The stored format.
	 * @param {Object} places Old ordinal → new; an ordinal it does not name stays.
	 * @param {number} max    The container's slot maximum, which bounds what is a token.
	 */
	function moveFormatTokens( format, places, max ) {
		var tokens = {};
		for ( var t = 1; t <= max; t++ ) {
			tokens[ '%' + t ] = tokens[ '%' + fold.slotKey( t ) ] = '%' + fold.slotKey( places[ t ] || t );
		}
		var longestFirst = Object.keys( tokens ).sort( function ( a, b ) {
			return b.length - a.length;
		} );
		return format.replace( new RegExp( '%%|' + longestFirst.join( '|' ), 'g' ), function ( m ) {
			return tokens[ m ] || m;
		} );
	}

	/**
	 * Remove slot n and CLOSE THE HOLE — out-of-order removal must not leave a gap.
	 *
	 * THE HAZARD compaction introduces: `same`, an absent read, and an argless `refs` are
	 * POSITIONAL backreferences, so sliding a slot down re-points them at a DIFFERENT
	 * neighbor, silently changing meaning. So what a survivor carried from the removed slot
	 * is MATERIALIZED on it BEFORE any renumbering. Removing a slot render skips rewrites
	 * nothing, and otherwise the rewrite runs through any skipped slots behind the removed one
	 * to the first that renders.
	 *
	 * Position 1 cannot hold a carry-over (no predecessor), so a bare `same` or `use(same)`
	 * still there after the slide is dropped to a plain unset axis.
	 *
	 * An empty slot A keeps its place when a later slot goes, in every container, and the
	 * survivors renumber from B. Closing it up would land a `same` or `use(same)` at position 1,
	 * and what that names is lost: try_ renders A as the first attempt (the current post, the
	 * default field), and in {{join}} and {{table}} a `use(same)` behind it reads the seeded
	 * default, while in {{join}} a `same` source stays skipped until a slot feeds it. Nothing is written for A. Removing the empty A itself, in try_, is
	 * removing that first attempt: the carry-overs behind it take the current post like any
	 * removed slot's (#215).
	 *
	 * One whole-object setState, so no intermediate gap state is ever committed. Every
	 * legacy sibling key across the block is cleared too: a compaction rewrites all
	 * slots densely, which also completes the touch-migration.
	 */
	function removeSlotFrom( n, state, count, conf ) {
		var slots = [];
		for ( var p = 1; p <= count; p++ ) {
			slots[ p ] = readSlot( p, state, conf );
		}
		var rendered = renderedSlots( slots, state, conf );

		// Each slot's limit as it reads now, before anything moves.
		var bounds = [];
		var carry = null;
		for ( var b = 1; b <= count; b++ ) {
			if ( slots[ b ] ) {
				bounds[ b ] = fold.slotLimit( inEra( slots[ b ], b, state ), carry, conf.combining ).carry;
				carry = rendered[ b ] ? bounds[ b ] : carry;
			}
		}

		// {{join}} never gets a `same` written back, so one still stored (recovered flat wire,
		// mostly) is written out as what it names now, before anything moves.
		var named = [];
		for ( var s0 = 1; s0 <= count; s0++ ) {
			if ( conf.copies && ! conf.sameReadsParent && slots[ s0 ] && slots[ s0 ].chain[ 0 ] && 'same' === slots[ s0 ].chain[ 0 ].slug ) {
				slots[ s0 ].chain = namedChain( slots[ s0 ].chain, s0, state, conf );
				named[ s0 ] = true;
			}
		}

		// An empty slot A is no slot on the wire, yet try_ renders it as the first attempt: the
		// current post, the default read. Removing it hands that to the carry-overs behind it like
		// any removed slot (#215).
		var emptyA = ! slots[ 1 ] && ! state[ fold.slotKey( 1 ) ];
		var removesFirstTry = 1 === n && emptyA && ! conf.combining;
		var removed = slots[ n ];
		if ( removesFirstTry ) {
			removed = { chain: [], read: null };
			rendered[ 1 ] = true;
		}
		// A `same` landing at position 1 has nothing left to name, so it takes the removed
		// slot's source even where that slot did not render. A tag source is something to name.
		var next = slots[ n + 1 ];
		var stranded = 1 === n && ! conf.copies && next && next.chain.length && 'same' === next.chain[ 0 ].slug;

		// An absent read carries over in a selecting container, so it counts as `same`.
		var carries = function ( read ) {
			return read ? 'same' === read.kind : ! conf.combining;
		};

		for ( var q = n + 1; removed && ( rendered[ n ] || stranded ) && q <= count; q++ ) {
			var slot = slots[ q ];
			if ( ! slot ) {
				continue;
			}
			var root = slot.chain[ 0 ];
			if ( root && 'same' === root.slug ) {
				// `same;terms,x` runs its own steps off the carried chain, joined the way render
				// joins them (chainJoin). A removed chain starting with `same` keeps it: the slot
				// it pointed at is the new predecessor.
				var own = slot.chain.slice( 1 );
				slot.chain = fold.chainJoin( removed.chain, own, conf ).concat( own );
			}
			// Where the removed slot carried its read too, this one already reads past it.
			if ( carries( slot.read ) && ! carries( removed.read ) ) {
				slot.read = removed.read ? JSON.parse( JSON.stringify( removed.read ) ) : null;
			}
			// A slot with no wire is no slot, so say one of its two meanings aloud: the carried
			// read where the removed slot spelled it, else the root the empty chain means.
			// An empty slot A removed in try_ leaves its successor at position 1, where no wire is
			// the same first attempt.
			if ( ! fold.emitSlot( slot ) && ! ( 2 === q && removesFirstTry ) ) {
				if ( ! conf.combining && removed.read ) {
					slot.read = { kind: 'same' };
				} else {
					slot.chain = [ step( conf.defaultRoot || 'current' ) ];
				}
			}
			if ( rendered[ q ] || ! rendered[ n ] ) {
				break;
			}
		}

		// An argless `refs` borrows the last stated field, so the removed one is written onto
		// each borrower, up to the first slot that renders and states a field. Slots between
		// that state none pass it through.
		var lent = rendered[ n ] ? statedRef( removed.chain ) : '';
		for ( var l = n + 1; lent && l <= count; l++ ) {
			var chain = slots[ l ] ? slots[ l ].chain : [];
			if ( chain.length && 'refs' === chain[ 0 ].slug && ! chain[ 0 ].arg ) {
				slots[ l ].chain = chain = [ Object.assign( {}, chain[ 0 ], { arg: lent } ) ].concat( chain.slice( 1 ) );
			}
			if ( rendered[ l ] && statedRef( chain ) ) {
				break;
			}
		}

		var after = null;
		for ( var r = 1; r <= count; r++ ) {
			if ( r === n || ! slots[ r ] ) {
				continue;
			}
			if ( r > n || named[ r ] ) {
				keepBound( slots[ r ], bounds[ r ], after, conf );
			}
			var stamped = r > n || named[ r ] ? Object.assign( {}, slots[ r ], { era: 'chain' } ) : inEra( slots[ r ], r, state );
			var reads = fold.slotLimit( stamped, after, conf.combining ).carry;
			after = rendered[ r ] ? reads : after;
		}

		// A slot this control cannot read survives as its raw text, moved but untouched: the
		// author's hand-edited value is theirs to fix, never this control's to discard.
		// An unwired slot A stays in place when a later slot goes, in every container (null
		// holds the position and is never emitted).
		var survivors = 1 < n && emptyA ? [ null ] : [];
		// Old ordinal → new, for a {{join}} format's tokens. A slot that goes, or an empty one
		// closed up, takes an ordinal after the survivors, the removed slot's first.
		var places = {};
		var gone = [ n ];
		for ( var i = 1; i <= count; i++ ) {
			if ( i === n ) {
				continue;
			}
			var s = slots[ i ];
			var rawValue = state[ fold.slotKey( i ) ] || '';
			if ( s ) {
				survivors.push( s );
			} else if ( rawValue ) {
				survivors.push( String( rawValue ) );
			} else if ( 1 !== i ) {
				gone.push( i );
				continue;
			}
			places[ i ] = survivors.length;
		}
		gone.forEach( function ( g, idx ) {
			places[ g ] = survivors.length + idx + 1;
		} );
		if ( survivors[ 0 ] && 'string' !== typeof survivors[ 0 ] ) {
			var first = survivors[ 0 ];
			if ( 1 === first.chain.length && 'same' === first.chain[ 0 ].slug ) {
				first.chain = [];
			}
			if ( first.read && 'same' === first.read.kind ) {
				first.read = null;
			}
		}

		var upd = Object.assign( {}, state );
		for ( var k = 1; k <= conf.max; k++ ) {
			delete upd[ fold.slotKey( k ) ];
			legacyKeys( k, conf, state ).forEach( function ( lk ) {
				delete upd[ lk ];
			} );
		}
		survivors.forEach( function ( s, idx ) {
			var v = ! s || 'string' === typeof s ? s : fold.emitSlot( s );
			if ( v ) {
				upd[ fold.slotKey( idx + 1 ) ] = v;
			}
		} );
		// Whatever the Assembly Mode, since a format is stored while Separator hides it. Only
		// {{join}}: a try_ tag's `format` is a date format.
		if ( 'join' === conf.container && upd.format ) {
			upd.format = moveFormatTokens( String( upd.format ), places, conf.max );
		}
		return upd;
	}

	/**
	 * ADVISORY ONLY — never a gate. Describes what this slot varies against its
	 * predecessor, by pure read of the wire. The all-carry-over state is called out
	 * because it resolves identically to the previous slot, so it is always a
	 * "not configured yet" state rather than a resting one.
	 */
	function inferIntent( slot ) {
		if ( ! slot || ( ! slot.chain.length && ! slot.read ) ) {
			return '';
		}
		var srcSame = 1 === slot.chain.length && 'same' === slot.chain[ 0 ].slug;
		var readSame = !! ( slot.read && 'same' === slot.read.kind );
		if ( srcSame && readSame ) { return ''; }
		if ( readSame ) { return 'context'; }
		if ( srcSame ) { return 'field'; }
		return 'both';
	}

	// ── Field-picker bridges ────────────────────────────────────────────────
	//
	// The shipped `bws-field-combo` mounts per OPTION KEY and commits `upd[key]`.
	// Under the fold there IS no `{N}-key` option: the field lives inside the slot
	// value's `key(...)` token, owned by THIS control. Two controls cannot own one
	// key, so the picker is rendered directly against a SYNTHETIC context that
	// presents folded state in the shape it expects and funnels writes back into the
	// folded value. The shipped control is unmodified — if a bridge needed it
	// modified, the fold would have broken it, and that is a finding, not a patch.

	/**
	 * Context for a step's reference/repeater field argument.
	 *
	 * Twin: the base tag's own `stepContext` in src-chain-control.js. Both must hand the picker's
	 * `picked` argument on to `commitArg`, or the qualifier is never written.
	 */
	function stepContext( stepObj, commitArg ) {
		return {
			state: { key: stepObj.arg || '' },
			setState: function ( upd, picked ) {
				commitArg( ( upd && 'undefined' !== typeof upd.key ) ? upd.key : '', picked );
			}
		};
	}

	/**
	 * Context for the slot's READ field.
	 *
	 * The interesting translation is the picker's location PRESET. Legacy read the
	 * sibling `src` token; under the fold the source is a CHAIN, so the preset derives
	 * from the chain's TERMINAL step — the step whose output the read applies to.
	 * That is FW-56's stated editor-UX floor (the terminal step's output kind must be
	 * computable from the wire at parse time), exercised here for real.
	 *
	 * `refs` IS handed over, since 1.21.0. It was withheld on the ground that the step
	 * target's post type is not known at parse time — true, and about a different axis
	 * than the one the picker was refused. What the picker does with `refs,<field>` is
	 * `presetKind()`'s and the refs-tail narrowing's, both in field-combo-control.js:
	 * `refs` produces `post` unconditionally, and the FIELD's own config names the post
	 * types it reaches. Withholding the token meant the fold answered differently from
	 * the base tag on identical wire, for no reason an author could see.
	 *
	 * A ROOT WITH AN ARGUMENT hands that over as well, spelled the way the base tag's own
	 * `src` spells it (`term,34`) — the picker's root-argument narrowing (FW-39 D22) reads
	 * the sibling `src` through the chain grammar, so a folded slot presenting only the
	 * bare slug would narrow on the base tag and not under the fold, for no reason an
	 * author could see. It stays a one-step wire because that is what the terminal IS
	 * here — the read applies to what the chain last resolved to, and every step above
	 * has already been consumed getting there.
	 *
	 * A TABLE column's chain continues the tag's (lineageOf), so a column that adds no step
	 * of its own reads off the container chain's TAIL, and is unnarrowed when that tail is
	 * render-time.
	 */
	function fieldContext( slot, commitField, parentChain, conf ) {
		var lineage = lineageOf( slot.chain, parentChain );
		var terminal = lineage.length ? lineage[ lineage.length - 1 ] : null;
		var synth = {};
		if ( terminal ) {
			if ( 'site' === terminal.slug ) {
				synth.src = 'site';
			} else if ( 'terms' === terminal.slug ) {
				synth.srcTermIn = terminal.arg || '1';
			} else if ( conf && conf.settles && ( stepDef( conf, terminal.slug ) || {} ).produces === conf.settles ) {
				// A kind-preserving terminal (`parent`) says nothing alone: what it resolved
				// to is whatever the steps before it did. Hand over the whole chain and let the
				// picker read the kind through it (presetKind()).
				synth.src = fold.emitChain( lineage, 0 );
			} else if ( 'same' !== terminal.slug ) {
				synth.src = terminal.slug + ( terminal.qualifier ? '(' + terminal.qualifier + ')' : '' ) + ( terminal.arg ? ',' + terminal.arg : '' );
			}
		}
		var read = slot.read;
		synth.key = ( read && 'key' === read.kind ) ? ( read.field || '' ) : '';
		return {
			state: synth,
			setState: function ( upd ) {
				commitField( ( upd && 'undefined' !== typeof upd.key ) ? upd.key : '' );
			}
		};
	}

	/**
	 * Context for the slot's datetime READ LIST (`perSlotReads`): the base tag's own read
	 * control mounts in the slot card against this, as the field picker mounts against
	 * fieldContext().
	 *
	 * The control reads `key` / `use` off the state it is handed and writes them back whole, so
	 * the slot's read struct is presented as exactly those two raw tokens and nothing else; its
	 * source preset (the Location filter's narrowing) comes from fieldContext(), the one place a
	 * slot's chain becomes a picker's `src`. A slot 2+ that carries presents `use: same`.
	 *
	 * What it writes becomes the slot's read and nothing more (commitRead). An EMPTY read at slot
	 * 2+ is written as the explicit `use(key)`: nothing at all is the carry, and an author who
	 * picked "Date/Time Field" and has not chosen the field yet has not asked to carry.
	 */
	function readsContext( slot, ordinal, commitRead, parentChain, conf ) {
		var ctx = fieldContext( slot, function () {}, parentChain, conf );
		var read = slot.read;
		delete ctx.state.key;
		if ( read && 'same' === read.kind ) {
			ctx.state.use = 'same';
		} else if ( read && 'datetime' === read.kind ) {
			if ( read.key ) { ctx.state.key = read.key; }
			if ( read.use ) { ctx.state.use = read.use; }
		}
		ctx.setState = function ( upd ) {
			var key = ( upd && upd.key ) ? String( upd.key ) : '';
			var use = ( upd && upd.use ) ? String( upd.use ) : '';
			if ( 'same' === use ) {
				commitRead( { kind: 'same' } );
			} else if ( ! key && ! use ) {
				commitRead( carriesOver( ordinal, conf ) ? { kind: 'datetime', key: '', use: 'key', reads: [] } : null );
			} else {
				commitRead( { kind: 'datetime', key: key, use: use, reads: [] } );
			}
		};
		return ctx;
	}

	// ── The control ─────────────────────────────────────────────────────────

	/**
	 * The CHAIN EDITOR — one box holding every step of a source chain.
	 *
	 * Extracted from SlotFoldControl so the base-tag source control edits chains
	 * through the same component rather than a second copy of it. A copy would be
	 * the drift the derived config exists to prevent: the enums, labels, nouns and
	 * step vocabulary all arrive on the PHP option definition, and a second renderer is
	 * where a hand-authored third spelling of `terms` gets in.
	 *
	 * The wire supports an ordered chain, so this must edit EVERY step: a single-step
	 * version silently TRUNCATED steps 2+ whenever the author touched step 1.
	 *
	 * @param {Object}   props.conf           Derived fold/chain config (foldConfig shape).
	 * @param {Array}    props.chain          Parsed chain (grammar shape).
	 * @param {Function} props.onChange       fn( nextChain ) — the ONLY way out.
	 * @param {boolean}  props.sameOnEmpty Emptying the chain falls back to an
	 *                                        explicit `same` rather than to absence.
	 *                                        True for a slot ≥2 (losing a carry-over to
	 *                                        a step deletion is a silent meaning
	 *                                        change); false where empty legitimately
	 *                                        means the ambient entity. It governs what
	 *                                        a commit WRITES, never what an already
	 *                                        absent chain DISPLAYS (the default root).
	 * @param {string}   props.slotNoun       The container's registered unit noun.
	 * @param {Object}   props.stepContext     fn( step, commit ) — field-picker bridge.
	 * @param {Array}    props.parentChain     The chain an `inherit` root continues (a table
	 *                                        column's: the tag's source). Absent = no parent.
	 * @param {Array}    props.copyChain       The previous slot's chain, offered as "Copy
	 *                                        Previous <noun>'s Source" while non-empty.
	 * @return {Array} Step nodes, ready to place inside the caller's group box.
	 */
	function chainSteps( props ) {
		var conf = props.conf;
		var slotNoun = props.slotNoun;
		var FieldCombo = window.bwsFieldComboControl;
		var stepContext = props.stepContext;
		var chain = ( props.chain || [] ).slice();
		// Names this chain's focus markers; two chains in one dialog never answer each other (focus-after.js).
		var focusScope = props.focusScope || 'chain';

		// DISPLAY the root that absence spells, rather than rendering an empty picker.
		// A SelectControl whose value is `''` matches no row, so the browser paints the
		// first one ("Same as Previous Source" on slot ≥2, which is NOT what an absent
		// source means there) while the control believes nothing is selected. The row on
		// screen then cannot be chosen (selecting the displayed value fires no change
		// event), and with no step
		// in hand there is nothing for `+ Add step` to append to, so it never appears.
		// Same defect the base-tag control carried, same fix; it lives HERE now so both
		// callers get it from one place.
		//
		// What absence spells is the same at every ordinal: the renderer resolves a bare
		// empty chain against the ambient entity, a RESET and not a carry-over (only an
		// explicit `same` carries). So a slot ≥2 shows the default root too. Legacy flat
		// wire read an absent source there as `same`; migration writes that out as an
		// explicit `src(same)`, so absence never means carry-over on folded wire.
		//
		// Display only: the phantom step is never written. A commit that would restate
		// slot 1's default root is stripped back to absence at the caller, so the wire
		// is byte-identical to what an untouched slot already serializes.
		if ( ! chain.length ) {
			var implied = conf.defaultRoot || '';
			if ( implied ) {
				chain = [ step( implied ) ];
			}
		}

		var isSameChain = 1 === chain.length && 'same' === chain[ 0 ].slug;

		// A table column continues its PARENT's chain, so what precedes position `idx` here
		// is position `idx + offset` there. Without a parent the offset is 0.
		var lineage = lineageOf( chain, props.parentChain );
		var offset = lineage.length - chain.length;

		/** Rewrite the chain with one index replaced (null step = delete it). */
		function writeChainAt( idx, newStep ) {
			var next = chain.slice();
			if ( null === newStep ) {
				next.splice( idx, 1 );
			} else {
				next[ idx ] = newStep;
			}
			// Emptying the chain on slot ≥2 falls back to an EXPLICIT carry-over, never to
			// absence: the renderer resolves a bare empty chain against the ambient
			// entity (a RESET, not a carry-over — legacy absence migrates to an explicit
			// `src(same)`, so absence means what it says), and losing a carry-over to a
			// step deletion would be a silent meaning change.
			// Slot 1 has no predecessor, so empty there is legitimately `current`.
			if ( props.sameOnEmpty && ! next.length ) {
				next = [ step( 'same' ) ];
			}
			props.onChange( next );
		}

		/**
		 * Hand a step's field picker what the PRECEDING position says about the entity its
		 * own argument is read off, when that position says anything (FW-39 D22, FW-74).
		 *
		 * The entity a step's field is read off is whatever the chain resolved to just
		 * BEFORE it. So the question is always the predecessor's, and the only thing that
		 * varies is whether the predecessor NAMES what it resolved to. Two do:
		 *
		 * - a DECLARING ROOT at position 0, which names one entity of a known kind. Tested
		 *   with `rootArgOf()` rather than a slug list — a root declares its own argument,
		 *   so an integrator's declaring root narrows here without this file knowing its
		 *   name. Position 1 only, because only there is the predecessor the root itself.
		 * - a `rows` STEP at any position, which names the repeater whose rows follow. Its
		 *   sub-fields are discoverable from that name alone, so its successor's picker can
		 *   open on them.
		 * - a `refs` STEP at any position, which names the relationship field stepped
		 *   THROUGH. The post it lands on has a type nothing HERE knows at parse time — but
		 *   the field declares its allowed post types in its own config, and discovery
		 *   stamps them (`bws_field_discovery_ref_post_types()`), so the picker narrows off
		 *   the name the same way it does for a repeater. Discoverable from the name alone
		 *   is the property all three share; what varies is which question it answers.
		 *
		 * `terms` names neither: its argument is a taxonomy, and what it produces is a term
		 * — the KIND axis, which the Location preset already answers. That is the asymmetry,
		 * and it is why this is not simply "hand over the previous step".
		 *
		 * The picker does its own recognizing from the `src` token — this only makes sure
		 * the token is there and spelled as the wire spells it, which is what keeps ONE
		 * narrowing rule serving the base tag and both fold containers.
		 *
		 * @param {Object} ctx The synthetic context the caller built.
		 * @param {number} idx This step's position in the chain.
		 * @return {Object} The same context, or one carrying the predecessor's `src` token.
		 */
		function predecessorContext( ctx, idx ) {
			var at = idx + offset;
			var prev = ( at > 0 ) ? lineage[ at - 1 ] : null;
			if ( ! prev || ! prev.arg ) {
				return ctx;
			}
			var names = ( 1 === at && rootArgOf( conf, prev.slug ) ) ||
				'rows' === prev.slug || 'refs' === prev.slug;
			if ( ! names ) {
				return ctx;
			}
			return {
				state: Object.assign( {}, ctx.state, { src: prev.slug + ( prev.qualifier ? '(' + prev.qualifier + ')' : '' ) + ',' + prev.arg } ),
				setState: ctx.setState
			};
		}

		/**
		 * What the chain has resolved to by position `idx` — the kind a step there
		 * would be handed.
		 *
		 * bws_fold_chain_resolution()'s kind, through its twin chainKind(). A kind only
		 * render can name (a bare tag is a post on a single, a term on a term archive)
		 * answers '' and every step is offered: the editor must not guess an ambient kind.
		 */
		function kindAt( idx ) {
			// A step picked at a table column's FIRST position is written `inherit;<step>`, so
			// it runs off the parent's tail whatever root the column holds now.
			if ( 0 === idx && props.parentChain ) {
				return kindIn( props.parentChain, props.parentChain.length );
			}
			return kindIn( lineage, idx + offset );
		}

		function kindIn( seq, at ) {
			var kind = fold.chainKind( seq.slice( 0, at ), conf );
			// A kind only render can name filters nothing, the same as an unrecognized one.
			return ( 'render_time' === kind || ( conf.settles && conf.settles === kind ) ) ? '' : kind;
		}

		/**
		 * Steps offerable at `idx`, given what the chain resolves to just before it.
		 *
		 * Offering a step the engine refuses authors wire that renders nothing and says
		 * so nowhere — a `terms` step after a `site` root was the reported case, and it
		 * was offered off every root. The allowlist is the engine's own
		 * (BWS_TRAVERSAL_STEP_INPUT_KINDS, reaching here through the option definition),
		 * never a second list.
		 *
		 * `keep` is the slug the step at `idx` ALREADY holds. It is always included,
		 * whatever the filter says: a SelectControl whose value is missing from its own
		 * options paints a different row while believing nothing is selected, which is
		 * the defect this control just fixed at the other end. Stored wire is shown as
		 * stored; only what the author may ADD is filtered.
		 */
		function offerableSteps( idx, keep ) {
			var kind = kindAt( idx );
			var rows = offerRows( conf );
			// Nothing follows a no-step root, but a step already stored there is still shown as stored.
			if ( idx + offset > 0 && lineage[ 0 ] && -1 !== conf.noStepRoots.indexOf( lineage[ 0 ].slug ) ) {
				return rows.filter( function ( row ) { return !! keep && row.value === keep; } );
			}
			if ( ! kind ) {
				return rows;
			}
			return rows.filter( function ( row ) {
				if ( keep && row.value === keep ) {
					return true;
				}
				var def = stepDef( conf, row.value );
				var allowed = def && def.accepts;
				return ! allowed || allowed.indexOf( kind ) !== -1;
			} );
		}

		/**
		 * Rows for a step by POSITION: only the first step may start a source.
		 *
		 * A STORED slug always gets its own row, whatever the offer says — absence from
		 * `steps` means "offer it", never "refuse it". A SelectControl whose value is
		 * missing from its own options paints a different row while believing nothing
		 * is selected, which is the unselectable-row defect this control fixed twice.
		 */
		function rowsAt( idx ) {
			var held = chain[ idx ] ? chain[ idx ].slug : '';
			var rows;
			if ( idx > 0 ) {
				rows = offerableSteps( idx, held );
			} else {
				var roots = props.sameOnEmpty ? conf.srcRowsWithSame : conf.srcRows;
				// Copy-on-select: offered only while there IS a different chain to copy.
				var actions = ( props.copyChain && props.copyChain.length )
					/* translators: %s: the container's slot noun, capitalized, e.g. "Column". */
					? [ { value: COPY_PREVIOUS, label: __( 'Copy Previous %s\'s Source', 'generateblocks' )
						.replace( '%s', slotNoun.charAt( 0 ).toUpperCase() + slotNoun.slice( 1 ) ) } ]
					: [];
				rows = rootMenu( roots, offerableSteps( 0, held ), conf.defaultRoot, conf.stepGroup, actions );
			}
			if ( held && ! rows.some( function ( r ) { return r.value === held; } ) ) {
				var def = stepDef( conf, held );
				rows = rows.concat( [ { value: held, label: ( def && def.label ) || held } ] );
			}
			return rows;
		}

		var stepNodes = [];
		chain.forEach( function ( stepObj, i ) {
			var stepKids = [];

			// Step header (ordinal + inline remove) only for real multi-step chains: a
			// lone step needs no ordinal, and a `same` chain is a carry-over marker rather
			// than a step. Its collision with the slot-level Remove is resolved by
			// PLACEMENT — slot remove sits above the box, step remove inside it. COLOR
			// stays semantic: both removes red, both adds blue.
			if ( ! isSameChain && chain.length > 1 ) {
				stepKids.push( el( 'div', {
					key: 'sh',
					style: {
						display: 'flex', alignItems: 'center', justifyContent: 'space-between',
						gap: '8px', marginBottom: '4px'
					}
				}, [
					el( 'span', {
						key: 'n',
						style: { fontSize: '11px', textTransform: 'uppercase', letterSpacing: '0.4px', opacity: 0.65 }
					}, __( 'Step', 'generateblocks' ) + ' ' + ( i + 1 ) ),
					el( Button, {
						key: 'rm',
						variant: 'tertiary',
						size: 'small',
						isDestructive: true,
						'data-bws-skip-focus': true,
						style: { marginRight: '-6px' },
						onClick: function () {
							writeChainAt( i, null );
							window.bwsFocusAfter.after( focusScope, 'remove', i, chain.length - 1 );
						}
					}, __( 'Remove step', 'generateblocks' ) )
				] ) );
			}

			var menu = rowsAt( i );
			var grouped = menu.some( function ( r ) { return r.group; } );
			stepKids.push( el( SelectControl, {
				key: 'src',
				// The label is ALWAYS present (an unlabelled control is unusable to a
				// screen reader); on a single-step chain the group caption says the same
				// word, so only the VISIBLE copy is suppressed.
				label: __( 'Source', 'generateblocks' ),
				hideLabelFromVision: chain.length <= 1,
				help: INHERIT === stepObj.slug
					? __( 'Reads the tag source, or the current context when no tag source is set.', 'generateblocks' )
					: void 0,
				value: stepObj.slug,
				// Grouped rows render as <optgroup> children, which SelectControl takes in
				// place of `options`.
				options: grouped ? undefined : menu,
				children: grouped ? window.bwsOptionNodes( menu ) : undefined,
				onChange: function ( v ) {
					if ( ! v ) {
						writeChainAt( i, null );
						return;
					}
					// A COPY, never a reference: reselecting is the reset.
					if ( COPY_PREVIOUS === v ) {
						props.onChange( JSON.parse( JSON.stringify( props.copyChain ) ) );
						return;
					}
					// Keep the arg only when the new slug consumes the SAME arg (the
					// vocabulary record's `arg`, so `refs` ↔ `rows` keep the field);
					// keep `limit` always (it bounds the step, not the arg).
					var keepArg = stepArg( conf, v ) && stepArg( conf, v ) === stepArg( conf, stepObj.slug );
					// The qualifier names what THIS slug lands on, so it survives only a reselect of it.
					writeChainAt( i, step( v, keepArg ? stepObj.arg : null, stepObj.limit, v === stepObj.slug ? stepObj.qualifier : null ) );
				},
				__nextHasNoMarginBottom: true
			} ) );

			// A DECLARING ROOT's argument (FW-39) — position 0 only, and answered from the
			// SAME row the root's own SelectControl reads, never a second declaration.
			// Checked BEFORE the step vocabulary below: a root slug is never `known`
			// there (BWS_FOLD_STEP_TYPES has no root in it), so without this branch a
			// declaring root would render its SelectControl and nothing to fill it with —
			// exactly the "declared argument, no control" shape D5/D6 exist to prevent.
			var rootArg = ( 0 === i ) ? rootArgOf( conf, stepObj.slug ) : null;
			if ( rootArg ) {
				var commitRootArg = function ( v ) {
					writeChainAt( i, step( stepObj.slug, v || null, stepObj.limit ) );
				};
				// KEYED ON THE DECLARED CONTROL NAME, not on which script happens to be
				// loaded — a future root declaring a DIFFERENT control (an integrator's
				// own picker, or a later `bws-post-picker`) must never silently mount
				// this one just because it is present, and a root naming a control that
				// never loaded must fall back to plain text rather than guess.
				var EntityPicker = ( window.bwsRootArgControls || {} )[ rootArg.control || '' ] || null;
				stepKids.push( el( 'div', { key: 'rootarg', style: STACKED },
					EntityPicker
						? el( EntityPicker, {
							// A kind change REMOUNTS the picker: it seeds its filter groups on mount only.
							key:   'kind-' + ( rootArg.kind || '' ),
							kind:  rootArg.kind || '',
							label: rootArg.label,
							value: stepObj.arg || '',
							onChange: commitRootArg
						} )
						: el( TextControl, {
							label: rootArg.label,
							value: stepObj.arg || '',
							help: __( 'Entity picker unavailable — enter an id.', 'generateblocks' ),
							onChange: commitRootArg,
							__nextHasNoMarginBottom: true
						} )
				) );
				if ( ! stepObj.arg ) {
					// D2/D8: an argless declaring root REFUSES — it does not fall back to
					// the ambient entity. Same voice as every other incomplete-step
					// warning in this file ("will be skipped"), because that is exactly
					// what happens: the factory refuses it and the whole chain reads empty.
					stepKids.push( warnNode( 'rootargwarn', fmt(
						/* translators: %s: the container's slot noun (attempt, field, column). */
						__( 'This %s will be skipped until one is selected.', 'generateblocks' ),
						slotNoun
					) ) );
				}
			}

			// Which arg control a step renders is the SLUG's to answer; whether it is a
			// step at all is presence in the vocabulary. Two questions the retired
			// argKind() answered with one engine-spelled string.
			//
			// No `! rootArg &&` guard needed here: a root token can never collide with a
			// step slug (`SourceRegistry::is_expressible_root_key()` refuses `refs` /
			// `terms` / `rows` / `same` at REGISTRATION), so `stepDef()` is already
			// falsy for any slug `rootArgOf()` matched.
			var known = !! stepDef( conf, stepObj.slug );
			if ( known && ( 'refs' === stepObj.slug || 'rows' === stepObj.slug ) ) {
				var argCfg = ( 'rows' === stepObj.slug ? conf.rowsOption : conf.refOption ) || {};
				// `picked` is what the picker knew of the chosen field. A `refs` step lands on what
				// its field holds, so the picked type writes the qualifier here, and the author never
				// types it. Steps after this one are not touched: they stay as stored and the render
				// refuses what no longer fits.
				var commitArg = function ( v, picked ) {
					writeChainAt( i, step( stepObj.slug, v || null, stepObj.limit, 'refs' === stepObj.slug ? qualifierFor( conf, picked, stepObj.qualifier ) : stepObj.qualifier ) );
				};
				stepKids.push( el( 'div', { key: 'arg', style: STACKED, className: 'bws-slot-fold' },
					FieldCombo
						? el( FieldCombo, {
							optionKey: 'key',
							label: argCfg.label,
							help: argCfg.help,
							placeholder: argCfg.placeholder,
							typeDefault: argCfg.typeDefault,
							context: predecessorContext( stepContext( stepObj, commitArg ), i )
						} )
						: el( TextControl, {
							label: argCfg.label,
							value: stepObj.arg || '',
							placeholder: argCfg.placeholder,
							help: __( 'Field discovery unavailable — free text only.', 'generateblocks' ),
							onChange: commitArg,
							__nextHasNoMarginBottom: true
						} )
				) );
				if ( ! stepObj.arg ) {
					// A step with no field has nothing to step THROUGH: it serializes as a
					// bare slug and resolves to nothing. Say so where it is fixable —
					// `canAppend` blocks BUILDING past an incomplete step but nothing stops
					// one being serialized.
					stepKids.push( warnNode( 'argwarn', fmt(
						/* translators: %s: the container's slot noun (attempt, field, column). */
						__( 'This %s will be skipped unless a field is set.', 'generateblocks' ),
						slotNoun
					) ) );
				} else {
					// The field configuration note (#96) — beneath the field key control,
					// above the limit control. Mutually exclusive with the warning above by
					// construction: the note needs a selected field, the warning fires
					// only when there is none. A field with nothing noteworthy (and an
					// `rows` step's repeater field, which has no such settings at all)
					// yields null, so the presence of a note carries information.
					var note = noteNode( fieldNote( stepObj.arg ), !! conf.takesFirstUsable );
					if ( note ) {
						stepKids.push( note );
					}
					var kindFix = 'refs' === stepObj.slug ? kindMismatch( conf, stepObj, predecessorContext( stepContext( stepObj, commitArg ), i ).state ) : null;
					if ( kindFix ) {
						stepKids.push( el( 'div', { key: 'kindwarn' },
							// role=alert on the sentence alone, so a screen reader announces it when it
							// appears and does not read the fix button as part of the alert.
							warnNode( 'kindwarn-text', fmtN(
								/* translators: 1: what the field holds (terms, users, or posts), 2: what the step reads (terms, users, or posts). */
								__( 'The field holds %1$s, but this step reads %2$s, so nothing is returned.', 'generateblocks' ),
								kindNoun( kindFix.holds ),
								kindNoun( kindFix.reads )
							), 'alert' ),
							el( Button, {
								variant: 'link',
								style: { marginTop: '4px' },
								onClick: function () {
									writeChainAt( i, step( stepObj.slug, stepObj.arg, stepObj.limit, kindFix.qualifier ) );
									window.bwsFocusAfter.after( focusScope, 'add', i );
								}
							/* translators: %s: terms, users, or posts. */
							}, fmt( __( 'Read %s instead', 'generateblocks' ), kindNoun( kindFix.holds ) ) )
						) );
					}
				}
			} else if ( known && 'terms' === stepObj.slug ) {
				stepKids.push( el( 'div', { key: 'arg', style: STACKED },
					el( SelectControl, {
						label: __( 'Taxonomy', 'generateblocks' ),
						value: stepObj.arg || '',
						options: conf.taxonomies,
						onChange: function ( v ) {
							writeChainAt( i, step( 'terms', v || null, stepObj.limit ) );
						},
						__nextHasNoMarginBottom: true
					} )
				) );
				if ( ! stepObj.arg ) {
					stepKids.push( warnNode( 'argwarn', fmt(
						/* translators: %s: the container's slot noun (attempt, field, column). */
						__( 'This %s will be skipped unless a taxonomy is set.', 'generateblocks' ),
						slotNoun
					) ) );
				}
			}

			// ── Per-step limit ──────────────────────────────────────────────
			// On every FANNING step, and only those: a step that resolves one source
			// has nothing to bound. Scoped to the STEP — the tag-level `limit` is a
			// different quantity (per-input versus whole-list) and one field would
			// misstate both. Its control retired with the flat spelling it belongs to
			// (#62); the value is still read wherever it is written.
			//
			// Empty means unlimited, and `0` is never serialized. The engine already
			// agrees by construction: it treats `>0` as a bound and anything else as
			// none, so absent and `0` are one behaviour under two spellings, and
			// writing both would put a distinction on the wire that means nothing.
			// `-1` is the older spelling of unlimited and normalizes away identically;
			// it stays parseable for hand-edited wire.
			//
			// EVERY STRING HERE ARRIVES ON THE OPTION DEFINITION (#95), including the
			// choice between the two help forms — the control picks, it never composes.
			// The per-input clause appears only once an EARLIER step actually fans:
			// with one input, per-input and total coincide, so the clause would ask the
			// author to reason about a distinction that cannot arise there. The
			// predicate is the grammar twin's, which is the renderer's own
			// (bws_fold_chain_fanning_steps) — deriving it from the step INDEX here
			// would be a second rule, and it would be wrong on a chain whose earlier
			// steps are single-valued.
			//
			// SUPPRESSED, not reworded, on a collapsing tag (takesFirstUsable — the
			// template capability on the fold config, ADR 0007): its render ignores
			// every step limit, so there is nothing for the control to bound, and a
			// visible control that does nothing asks the author to read an explanation
			// instead. An EXPLICIT conditional rather than an omitted limitOption
			// vocabulary: an absent config still RENDERS (an unlabelled text box), so
			// omission is not a suppression mechanism — and a template gaining or
			// losing the capability moves the control with no second list to remember.
			// Stored wire is untouched either way; a saved limit(N) survives the
			// round-trip (the grammar preserves tokens the panel does not show).
			//
			// Likewise hidden on a step that does not FAN (`parent` resolves one source, so
			// there is nothing to bound): asked of the grammar's own fanning list, never a
			// slug named here, so the next single-valued step needs no edit.
			if ( known && ! conf.takesFirstUsable && -1 !== fold.grammar.fanningSlugs.indexOf( stepObj.slug ) ) {
				var limitCfg = conf.limitOption || {};
				// The step names its own bound where it can ("Limit Posts Read"), because
				// what the number counts is what the step PRODUCES and only the step knows
				// that noun. Both strings arrive on the config; the generic one is the
				// fallback for a slug shipped without a limitLabel, never a composition.
				// A qualifier changes what the step PRODUCES, so it may carry its own noun.
				var limitDef = stepDef( conf, stepObj.slug ) || {};
				var limitLabel = ( stepObj.qualifier && ( limitDef.qualifierLimitLabels || {} )[ stepObj.qualifier ] ) || limitDef.limitLabel || limitCfg.label;
				var upstreamFans = fold.chainFanningSteps( chain ).some( function ( j ) {
					return j < i;
				} );
				stepKids.push( el( 'div', { key: 'limit', style: STACKED },
					el( TextControl, {
						type: 'number',
						label: limitLabel,
						value: ( stepObj.limit === null || stepObj.limit === undefined ) ? '' : String( stepObj.limit ),
						placeholder: limitCfg.placeholder,
						help: upstreamFans ? limitCfg.helpFanning : limitCfg.help,
						onChange: function ( v ) {
							var n = parseInt( v, 10 );
							writeChainAt( i, step( stepObj.slug, stepObj.arg, ( isNaN( n ) || n <= 0 ) ? null : n, stepObj.qualifier ) );
						},
						__nextHasNoMarginBottom: true
					} )
				) );
			}

			stepNodes.push( el( 'div', {
				key: 'step-' + i,
				'data-bws-focus': focusScope + ':entry-' + i,
				style: i > 0 ? STEP_RULE : null
			}, stepKids ) );
		} );

		// No seed picker: an absent chain is DISPLAYED as the root it spells (above), so
		// the ordinary step picker renders and the author sees a selection that is real.
		// The seed picker that used to stand here is what painted an unselectable row
		// and doubled the group's own caption — it labelled itself "Source" inside a box
		// already captioned "Source", because only the step picker suppresses the
		// visible label on a single-step chain.
		//
		// The one case it still leaves bare is a config with NO defaultRoot on slot 1,
		// which cannot happen from a shipped registration (the field derives from the
		// enum's own first row) and would mean the enum itself is empty.

		// Append-a-step: only off a real (non-carry-over) chain, and only once the last
		// step is complete, so a half-built step is never serialized. Lives INSIDE the
		// source box because it appends to THIS chain — unlike Add slot, which sits at
		// the slot's outer edge.
		// The offer is what decides, not the registered list: on a `site` root the only
		// step a try_ slot registers (`terms`) is one the engine refuses, so there is
		// nothing to add and the button must not appear. Reading the raw offer here
		// instead would offer an Add that can only produce a dead step.
		var last = chain.length ? chain[ chain.length - 1 ] : null;
		var nextSteps = offerableSteps( chain.length, '' );
		// A DECLARING ROOT at the last position (only possible at chain.length 1 — a root
		// is never anywhere but position 0) is complete ONLY when its argument is filled
		// (FW-39, D8's editor-side mirror). `stepArg()` answers '' for ANY slug absent
		// from the step vocabulary, and a root slug is never IN it (roots and steps are
		// disjoint namespaces) — so without this branch a declaring root reads as
		// "complete" the instant it is selected, by the same test an UNKNOWN step slug
		// trivially passes, and Add step appears beside the "will be skipped" warning
		// for a chain the factory will unconditionally refuse.
		var lastRootArg = ( 1 === chain.length && last ) ? rootArgOf( conf, last.slug ) : null;
		var lastComplete = lastRootArg ? !! ( last && last.arg ) : ( ! last || ! stepArg( conf, last.slug ) || last.arg );
		var canAppend = ! isSameChain && last && lastComplete && nextSteps.length;
		if ( canAppend ) {
			stepNodes.push( el( 'div', { key: 'addstep', style: { marginTop: '8px' } },
				el( Button, {
					variant: 'tertiary',
					size: 'small',
					onClick: function () {
						props.onChange( chain.concat( [ step( nextSteps[ 0 ].value ) ] ) );
						window.bwsFocusAfter.after( focusScope, 'add', chain.length );
					}
				}, '+ ' + __( 'Add step', 'generateblocks' ) )
			) );
		}

		return stepNodes;
	}

	/**
	 * Whether a free-text edit survives the wire: `next` emits, parses back, and the edited
	 * text (`pick`) reads back unchanged. Text balancing in neither bracket pair fails
	 * (bws_fold_freeform_pair()), and so does text that closes its bracket early and lands
	 * in a neighboring token, which a parse-only check would pass.
	 */
	function textSurvives( next, pick, conf ) {
		var v = fold.emitSlot( next );
		if ( ! v ) {
			return true;
		}
		var back = fold.parseSlot( v, conf.container, conf.perSlotReads );
		return ! back.error && ( pick( back ) || '' ) === ( pick( next ) || '' );
	}

	function SlotFoldControl( props ) {
		// Free text that cannot be stored yet is held here, per field, instead of
		// being written: writing it would replace the slot with a value that does not parse.
		var draftState = useState( {} );
		var drafts = draftState[ 0 ];
		var setDrafts = draftState[ 1 ];
		var ctx = props.context;
		var state = ctx.state || {};
		var setState = ctx.setState;
		var key = props.optionKey;
		// The column header input's id: the field-label action returns focus to it (labelAction()).
		var headerId = 'bws-colheader-' + key;
		// The option key IS the slot's wire spelling, so its ordinal is a DECODE, not a
		// parseInt: `AA` is slot 27, which parseInt reads as NaN.
		var ordinal = fold.slotOrdinal( key );
		var conf = props.conf;
		// The word every warning below names the unit with. Registered per container
		// (see the fold config); the fallback is inert vocabulary for a misregistered
		// tag, not a default worth relying on.
		var slotNoun = conf.noun || __( 'slot', 'generateblocks' );
		var raw = state[ key ] || '';
		var FieldCombo = window.bwsFieldComboControl;

		// MOUNT-RECONCILE: a folded value absent → recover from the legacy separate
		// keys through the SHARED mapping. Display-only until the author commits, so
		// the modal-confirm boundary keeps stored wire untouched on cancel.
		var slot = null;
		var recovered = false;
		var parseError = '';
		if ( raw ) {
			var parsed = fold.parseSlot( raw, conf.container, conf.perSlotReads );
			if ( parsed.error ) {
				parseError = parsed.error;
			} else {
				slot = dropStranded( carryRead( parsed, ordinal, conf ), ordinal, state, conf );
			}
		} else {
			var rec = fold.foldFromFlat( ordinal, migrate.mapperState( state, conf ), conf.combining, conf.flatPerSlotUse, conf.retiredSrc );
			if ( rec && rec.slot ) {
				slot = dropStranded( rec.slot, ordinal, state, conf );
				recovered = true;
			}
		}

		// UNCONFIGURED-SLOT DEFAULT is position-aware. A blanket empty struct gave the
		// floor-visible slot 2 an empty chain, which is the silent-RESET shape (it
		// resolves against ambient context instead of carrying over) — the renderer treats
		// it as malformed. So slot ≥2 mounts as the same all-carry-over state the add
		// button seeds, and an untouched slot 2 reads identically however it arrived.
		// Slot 1 keeps the empty default: with no predecessor, `current` genuinely IS
		// its unset state.
		slot = slot || ( carriesOver( ordinal, conf ) ? seedSlot( conf ) : emptySlot() );

		// A slot under a tag source hangs off its chain, and its own chain is shown as
		// written on the next edit (columnChain).
		var parentChain = conf.tagSource ? parentChainOf( state, conf ) : void 0;
		var copyChain = null;
		var storedBound = null;
		var shownChain;
		if ( parentChain ) {
			if ( conf.copies && slot.chain[ 0 ] && 'same' === slot.chain[ 0 ].slug ) {
				storedBound = fold.slotLimit( inEra( slot, ordinal, state ), null, conf.combining ).carry;
			}
			slot.chain = shownChain = columnChain( slot.chain, ordinal, state, conf );
			var prevSlot = ordinal > 1 ? readSlot( ordinal - 1, state, conf ) : null;
			copyChain = conf.copies && prevSlot ? columnChain( prevSlot.chain, ordinal - 1, state, conf ) : null;
		}

		var count = slotCount( state, conf );
		var isLast = ordinal === count;

		// Slots past the live count do not render: PHP registers keys up to the
		// ceiling, but only the first `count` are part of THIS tag.
		if ( ordinal > count ) {
			return null;
		}

		/**
		 * Commit a whole slot struct. `''` DELETES the key (the delete-omit idiom —
		 * an absent key is what makes the slot genuinely not present), and any commit
		 * also drops this slot's legacy sibling keys, which is the touch-migration.
		 */
		function write( next, saved ) {
			var upd = Object.assign( {}, state );
			// Not where the author just picked a source: that chain is what they asked for.
			var v = fold.emitSlot( null !== storedBound && next.chain === shownChain ? boundExpanded( next, storedBound, conf ) : next );
			if ( v ) {
				upd[ key ] = v;
			} else {
				delete upd[ key ];
			}
			legacyKeys( ordinal, conf, state ).forEach( function ( lk ) {
				delete upd[ lk ];
			} );
			setState( upd );

			// A held draft survives this control's own write to anything else in the slot: it
			// moves onto the new value. One whose field was saved or replaced is dropped.
			if ( Object.keys( drafts ).length ) {
				var kept = {};
				Object.keys( drafts ).forEach( function ( field ) {
					if ( field !== saved && hasDraft( field ) && storedText( field, next ) === storedText( field, slot ) ) {
						kept[ field ] = { text: drafts[ field ].text, base: v };
					}
				} );
				setDrafts( kept );
			}
		}

		/** What a slot struct stores for a free-text field; '' where it stores none. */
		function storedText( field, s ) {
			if ( 'header' === field ) {
				return ( s && s.header ) || '';
			}
			return ( s && s.read && 'fixed' === s.read.kind && s.read.text ) || '';
		}

		/**
		 * Commit a free-text edit, or hold it as a draft when it cannot be stored. `text` is
		 * what the field shows; `pick` reads that text back out of a slot struct.
		 */
		function writeText( field, text, next, pick ) {
			if ( textSurvives( next, pick, conf ) ) {
				write( next, field );
				return;
			}
			var held = Object.assign( {}, drafts );
			held[ field ] = { text: text, base: raw };
			setDrafts( held );
		}

		/**
		 * The field's value while a draft is held, else the stored one. A draft holds only
		 * over the stored value it was typed against, or one write() moved it onto: this
		 * component is reused by option key, so after a removal or an outside change it would
		 * otherwise show (and on the next edit store) one slot's typing over another's text.
		 */
		function hasDraft( field ) {
			return Object.prototype.hasOwnProperty.call( drafts, field ) && drafts[ field ].base === raw;
		}
		function draftOf( field, stored ) {
			return hasDraft( field ) ? drafts[ field ].text : stored;
		}
		/**
		 * The help and validity props of a free-text field. While a draft is held the notice
		 * takes the help line's place, inside the node the input's aria-describedby names.
		 * The status span stays mounted while empty, so that filling it is announced, and
		 * the help text stays readable to screen readers.
		 */
		function draftProps( field, help ) {
			var held = hasDraft( field );
			return {
				'aria-invalid': held ? true : void 0,
				help: el( Fragment, null,
					el( 'span', { key: 'draft', role: 'status', style: held ? DRAFT_BOX : void 0 },
						held ? __( 'Unmatched round ( ) and square [ ] brackets can\'t be saved together. Fix either kind.', 'generateblocks' ) : '' ),
					el( 'span', { key: 'help', className: held ? 'screen-reader-text' : void 0 }, help )
				)
			};
		}

		/** Whether a chain's ROOT is one whose item IS the read (conf.fixedReadRoots). */
		function fixedRead( chain ) {
			return !! ( chain && chain[ 0 ] ) && -1 !== conf.fixedReadRoots.indexOf( fold.chainRoot( chain ) );
		}

		/** Write the chain, preserving every other axis of the slot. */
		function writeChain( chain ) {
			var next = Object.assign( {}, slot );
			// A table column writes its path root: a step picked first lands as `inherit;<step>`.
			next.chain = parentChain ? columnChain( chain, ordinal, state, conf ) : stripDefaultRoot( chain, ordinal, conf );
			// A root whose item IS the read leaves the slot's read with nothing to do: strip it,
			// so switching away shows the container's normal default (FW-197).
			if ( fixedRead( chain ) ) {
				next.read = null;
			}
			write( next );
		}

		/** Write the read, preserving every other axis of the slot. */
		function writeRead( read ) {
			var next = Object.assign( {}, slot );
			next.read = read;
			write( next );
		}

		function addSlot() {
			if ( count >= conf.max ) {
				return;
			}
			var upd = Object.assign( {}, state );
			upd[ fold.slotKey( count + 1 ) ] = fold.emitSlot( seedSlot( conf ) );
			setState( upd );
			window.bwsFocusAfter.after( 'slot', 'add', count );
		}

		var children = [];

		if ( parseError ) {
			// Hand-edited wire this control cannot represent. Say so rather than
			// silently resetting the slot, which would discard the author's text.
			children.push( el( 'p', { key: 'err', style: { color: '#a00', fontSize: '12px', margin: '0 0 4px' } },
				'⚠ ' + parseError ) );
		}
		if ( recovered ) {
			children.push( el( 'p', { key: 'rec', style: { opacity: 0.7, fontSize: '12px', margin: '0 0 4px' } },
				__( 'Recovered from older options — saving updates this slot and removes them.', 'generateblocks' ) ) );
		}

		// ── Slot header ─────────────────────────────────────────────────────
		// Remove is offered on EVERY slot whenever 2+ are visible, including out of
		// order: compaction closes the hole, so there is no "last one only"
		// restriction. The floor still holds — removing while exactly two are present
		// compacts the survivor down and leaves two visible.
		// Size follows hierarchy: slot-level actions at default size, chain-level
		// actions small, so slot Remove matches Add and both outrank step Remove.
		var headerKids = [
			el( 'div', {
				key: 'row',
				style: { display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: '8px' }
			}, [
				el( 'strong', {
					key: 'ttl',
					style: { fontSize: '12px', textTransform: 'uppercase', letterSpacing: '0.4px' }
				}, props.label || ( conf.noun ? conf.noun + ' ' + key : key ) ),
				count > 1
					? el( Button, {
						key: 'rm',
						variant: 'tertiary',
						isDestructive: true,
						// Trim the stock horizontal padding so the label aligns flush
						// with the group boxes below.
						'data-bws-skip-focus': true,
						style: { marginRight: '-8px' },
						onClick: function () {
							var next = removeSlotFrom( ordinal, state, count, conf );
							setState( next );
							window.bwsFocusAfter.after( 'slot', 'remove', ordinal - 1, slotCount( next, conf ) );
						}
					}, __( 'Remove', 'generateblocks' ) )
					: null
			] )
		];

		if ( carriesOver( ordinal, conf ) ) {
			// A container with NO per-slot read axis has ONE axis to vary, so the two-axis
			// vocabulary would name a field the slot cannot configure. `readRows`/
			// `keyOption` absent is the same test the read group makes — every shape is
			// read off the derived config, never off the container name.
			var intent   = inferIntent( slot );
			var hasRead  = !! ( conf.readRows.length || conf.keyOption || conf.perSlotReads );
			var advisory;
			if ( ! hasRead ) {
				advisory = 'both' === intent
					? __( 'Varies: source', 'generateblocks' )
					: __( 'The previous source carries over until you change it.', 'generateblocks' );
			} else {
				advisory = {
					context: __( 'Varies: source (field carries over)', 'generateblocks' ),
					field: __( 'Varies: field (source carries over)', 'generateblocks' ),
					both: __( 'Varies: source and field', 'generateblocks' )
				}[ intent ];
			}
			if ( ! advisory ) {
				advisory = conf.combining
					? __( 'The previous source carries over. Pick a field for this slot.', 'generateblocks' )
					: __( 'Both the source and the field carry over until you change one of them.', 'generateblocks' );
			}
			// Nested INSIDE the header container: the modal column's row-gap applies
			// between children, so a standalone advisory sits a full gap from the title
			// it describes.
			headerKids.push( el( 'p', {
				key: 'adv',
				style: { fontSize: '11px', opacity: 0.7, margin: '4px 0 0' }
			}, advisory ) );
		}
		children.push( el( 'div', { key: 'hdr' }, headerKids ) );

		// ── Source group ────────────────────────────────────────────────────
		// ONE box for the whole chain, with steps separated inside it by a lighter
		// rule. The wire supports an ordered chain, so the control must edit EVERY
		// step: a single-step version silently TRUNCATED steps 2+ whenever the author
		// touched step 1.
		var chain = slot.chain.slice();
		var stepNodes = chainSteps( {
			conf: conf,
			chain: chain,
			onChange: writeChain,
			sameOnEmpty: carriesOver( ordinal, conf ),
			slotNoun: slotNoun,
			stepContext: stepContext,
			parentChain: parentChain,
			copyChain: copyChain,
			focusScope: 'chain-' + key
		} );

		children.push( el( 'div', { key: 'srcgroup', className: CLS.group }, [
			el( 'span', { key: 'caption', className: CLS.caption },
				chain.length > 1 ? __( 'Source path', 'generateblocks' ) : __( 'Source', 'generateblocks' ) )
		].concat( stepNodes ) ) );

		// ── Field group ─────────────────────────────────────────────────────
		// The read-kind select plus (when the kind is `key`) the whole field picker are
		// ONE decision about what to read, so they share one box and take no internal
		// rule — unlike the source group, where each step is a separate step.
		//
		// THREE read shapes, all read off the derived config rather than the container
		// name: a KIND enum plus picker (readRows non-empty — text/content/image/join),
		// a picker ALONE (`keyOnly`: a per-slot key with no `use` enum — try_email /
		// try_phone, whose only read is "that field"), and NOTHING (neither — the read
		// is a tag-level option, as on try_permalink). In keyOnly there is no row to
		// select `same` with, so an EMPTY field is the carry-over: it writes an absent
		// read, which a selecting container already resolves by carry-forward.
		var read = slot.read;
		var keyOnly = ! conf.readRows.length && !! conf.keyOption;
		if ( ( conf.readRows.length || keyOnly ) && ! fixedRead( chain ) ) {
			// Mirrors chainSteps' `implied` (line ~610): an absent read spells slot 1's
			// stripped default in a selecting container, `same` on a later slot, and
			// stays blank in a combining container (whose own unset row already sits at
			// defaultRead[0] there). Without this, the picker AND the key-field group
			// both read the unconfigured slot as "nothing selected" — disagreeing with
			// the render seam, which resolves the same absence to the template's default
			// `use` (bws_fold_empty_carry) — until the author touches the control once.
			var impliedRead = ordinal >= 2 ? ( conf.combining ? '' : 'same' ) : ( conf.defaultRead || '' );
			var readVal = read ? '' : impliedRead;
			if ( read && 'key' === read.kind ) { readVal = 'key'; }
			if ( read && 'fixed' === read.kind ) { readVal = 'fixed'; }
			if ( read && 'analog' === read.kind ) { readVal = read.slug; }
			if ( read && 'same' === read.kind ) { readVal = 'same'; }

			var readNodes = keyOnly ? [] : [ el( SelectControl, {
				key: 'read',
				// The caption carries the group name; this select picks the KIND. Its
				// label is the base read definition's own noun ("Text Field", …),
				// arriving with the enum rather than hand-authored beside it.
				label: conf.readLabel || __( 'Field', 'generateblocks' ),
				hideLabelFromVision: true,
				value: readVal,
				options: ( ordinal >= 2 && conf.readRowsWithSame.length ) ? conf.readRowsWithSame : conf.readRows,
				onChange: function ( v ) {
					if ( 'same' === v ) {
						writeRead( { kind: 'same' } );
					} else if ( 'key' === v ) {
						writeRead( { kind: 'key', field: ( read && read.field ) || '' } );
					} else if ( 'fixed' === v ) {
						writeRead( { kind: 'fixed', text: ( read && read.text ) || '' } );
					} else if ( v ) {
						writeRead( { kind: 'analog', slug: v } );
					} else {
						writeRead( null );
					}
				},
				__nextHasNoMarginBottom: true
			} ) ];

			if ( keyOnly || 'key' === readVal ) {
				var keyCfg = conf.keyOption || {};
				var commitField = keyOnly
					// Clearing the field is how a keyOnly slot says "carry over" — there is
					// no enum row to say it with. An empty `key()` would instead be an
					// explicit read of nothing, which skips the slot.
					? function ( field ) {
						writeRead( field ? { kind: 'key', field: field } : null );
					}
					: function ( field ) {
						writeRead( { kind: 'key', field: field } );
					};
				readNodes.push( el( 'div', { key: 'readArg', style: STACKED, className: 'bws-slot-fold' },
					FieldCombo
						? el( FieldCombo, {
							optionKey: 'key',
							label: keyCfg.label,
							help: keyCfg.help,
							placeholder: keyCfg.placeholder,
							dynamicLabel: keyCfg.dynamicLabel,
							context: fieldContext( slot, commitField, parentChain, conf )
						} )
						: el( TextControl, {
							label: keyCfg.label,
							value: ( read && read.field ) || '',
							placeholder: keyCfg.placeholder,
							help: __( 'Field discovery unavailable — free text only.', 'generateblocks' ),
							onChange: commitField,
							__nextHasNoMarginBottom: true
						} )
				) );

				// A keyed read with no field reads nothing — the read-axis twin of the
				// step's dead-step warning, in the same words for the same reason. Only
				// where the kind was CHOSEN: in keyOnly an empty field IS the carry-over
				// (no enum row exists to say it with), so it is a resting state, not a
				// hole.
				if ( ! keyOnly && read && ! read.field ) {
					readNodes.push( warnNode( 'readwarn', fmt(
						/* translators: %s: the container's slot noun (attempt, field, column). */
						__( 'This %s will be skipped unless a field is set.', 'generateblocks' ),
						slotNoun
					) ) );
				}

				var labelLink = labelAction( conf, slot, write, parentChain, headerId );
				if ( labelLink ) {
					readNodes.push( labelLink );
				}
			}

			if ( 'fixed' === readVal ) {
				var fixedCfg = conf.fixedOption || {};
				readNodes.push( el( 'div', { key: 'readArg', style: STACKED, className: 'bws-slot-fold' },
					el( TextControl, Object.assign( {
						label: fixedCfg.label,
						placeholder: fixedCfg.placeholder,
						value: draftOf( 'fixed', ( read && read.text ) || '' ),
						onChange: function ( v ) {
							var next = Object.assign( {}, slot, { read: { kind: 'fixed', text: v } } );
							writeText( 'fixed', v, next, function ( s ) {
								return s.read && s.read.text;
							} );
						},
						__nextHasNoMarginBottom: true
					}, draftProps( 'fixed', fixedCfg.help ) ) )
				) );
			}

			// keyOnly has no read definition to take a noun from, so the caption comes
			// off the KEY definition instead — still derived, never authored here.
			var readCaption = conf.readLabel
				|| ( conf.keyOption && conf.keyOption.label )
				|| __( 'Field', 'generateblocks' );
			children.push( el( 'div', { key: 'readgroup', className: CLS.group }, [
				el( 'span', { key: 'caption', className: CLS.caption }, readCaption )
			].concat( readNodes ) ) );
		}

		// ── Datetime read list (`perSlotReads`) ─────────────────────────────
		// The slot's read is the base tag's own datetime read control: reads, Add End Date/Time,
		// Location and Type filters. Mounted through createElement, never called, so each slot
		// keeps its own filter state (the filters are editor-only and never on the wire). It is
		// looked up here, not at load, because it is enqueued after this file. From slot B the
		// control also offers "Same as previous slot".
		var DatetimeReads = window.bwsDatetimeReadControl;
		if ( conf.perSlotReads && conf.readsOption && DatetimeReads ) {
			children.push( el( 'div', { key: 'readgroup', className: CLS.group }, [
				el( 'span', { key: 'caption', className: CLS.caption }, conf.readsOption.readLabel || __( 'Field', 'generateblocks' ) ),
				el( DatetimeReads, {
					key: 'reads',
					cfg: Object.assign( {}, conf.readsOption, { sameLabel: carriesOver( ordinal, conf ) ? conf.readsOption.sameLabel : '' } ),
					context: readsContext( slot, ordinal, writeRead, parentChain, conf )
				} )
			] ) );
		}

		// ── Header group (table only) ───────────────────────────────────────
		// Last, after Source and Field: what the column READS comes before how it is dressed.
		// The column's heading cell is a plain string that rides the slot as its `header`
		// token. Offered only where the PHP config ships `headerOption`, so {{join}} and
		// `try_` slots, which have no heading cell, never see it. Not part of the chain
		// or the read, so it is written beside them with the rest of the slot preserved.
		// With the table styling UI, the header, width, alignment and text styles are ONE
		// box with no caption, the shape the tag-level styling box has; without it (a
		// container that ships a header but no styling) the header stays a captioned box.
		if ( conf.headerOption ) {
			var UI = conf.styleOption ? window.bwsTableStyleUI : null;
			var headerField = el( TextControl, Object.assign( {
				key: 'header',
				id: headerId,
				label: UI ? __( 'Column Header', 'generateblocks' ) : conf.headerOption.label,
				hideLabelFromVision: true,
				value: draftOf( 'header', slot.header || '' ),
				onChange: function ( v ) {
					var next = Object.assign( {}, slot );
					next.header = v ? v : null;
					writeText( 'header', v, next, function ( s ) {
						return s.header;
					} );
				},
				__nextHasNoMarginBottom: true
			}, draftProps( 'header', conf.headerOption.help ) ) );
			if ( UI ) {
				children.push( el( 'div', { key: 'headergroup', className: CLS.group + ' bws-ts bws-ts-sect' }, [
					el( 'div', { key: 'hdrrow', className: 'bws-ts-pair bws-ts-hdrrow' }, [
						el( UI.Field, { key: 'header', level: 'l', label: __( 'Column Header', 'generateblocks' ) }, headerField ),
						el( UI.ColumnWidthField, { key: 'width', slot: slot, tagState: state, write: write } )
					] ),
					el( UI.ColumnStyle, { key: 'colstyle', slot: slot, tagState: state, write: write, slotKey: key } )
				] ) );
			} else {
				children.push( el( 'div', { key: 'headergroup', className: CLS.group }, [
					el( 'span', { key: 'caption', className: CLS.caption }, conf.headerOption.label ),
					headerField
				] ) );
			}
		}

		// The slot rule separates one slot from the NEXT, so it renders between slots and
		// nowhere else. It closes the slot rather than opening it (a leading rule made
		// slot 1 open with a divider under the tag description, reading as header chrome
		// and unlike every single-slot tag, where nothing precedes the first control) —
		// but "closes" is about placement, not about appearing after the last one.
		//
		// It used to also render on the final slot whenever an Add was coming, on the
		// reasoning that it separated Add from the slot it would extend. It does not:
		// Add belongs to the whole repeater rather than to the slot above it, so a rule
		// there divides a thing from its own control.
		//
		// NO MARGIN, for the reason stated at the top of this file: this control returns
		// a Fragment, so the rule is a direct flex item of the modal's 15px-gap column
		// and is already spaced on both sides. It shipped with `margin: 8px 0`, which
		// bought 23px a side — the one place in the control that broke the file's own
		// no-margin rule. Spacing stays symmetric whichever way it is set: an asymmetric
		// rule reads as attached to the side it sits closer to, which is a claim about
		// grouping this rule is not making. Any residual unevenness is optical (a box
		// edge above, uppercase text below) and is not fixed by biasing the margin.
		//
		// Heaviest rule in the control (2px) so the nesting reads by weight.
		if ( ! isLast ) {
			children.push( el( 'div', {
				key: 'rule',
				style: { borderTop: '2px solid #bbb' }
			} ) );
		}

		// ADD lives on the LAST slot only — one add affordance per tag, at the bottom
		// of the stack. `secondary` at DEFAULT size follows the one in-repo precedent
		// for a primary action inside a tag modal (the media picker): this is the
		// repeater's primary affordance and the only way to grow the tag.
		if ( isLast && count < conf.max ) {
			/* translators: %s: the container's slot noun, e.g. "attempt", "field", "column". */
			var addLabel = conf.noun
				? ( wp.i18n && wp.i18n.sprintf
					? wp.i18n.sprintf( __( 'Add %s', 'generateblocks' ), conf.noun )
					: 'Add ' + conf.noun )
				: __( 'Add', 'generateblocks' );
			children.push( el( Button, {
				key: 'addslot',
				variant: 'secondary',
				'data-bws-focus': 'slot:add',
				onClick: addSlot
			}, '+ ' + addLabel ) );
		}

		// The slot is marked as an entry by its position, so a Remove or Add in another slot's instance
		// can hand focus to this one (focus-after.js).
		return el( 'div', { 'data-bws-focus': 'slot:entry-' + ( ordinal - 1 ), style: { display: 'contents' } }, children );
	}

	wp.hooks.addFilter(
		'generateblocks.editor.tagSpecificControls',
		'bws/slot-fold-control',
		function ( element, allOptions, context ) {
			// Compose: if a prior filter hid this control, keep it hidden regardless of
			// registration order.
			if ( ! element || ! allOptions || ! context ) {
				return element;
			}
			var cfg = allOptions[ element.key ];
			if ( ! cfg || 'bws-slot-fold' !== cfg.type ) {
				return element;
			}
			// Only slot A carries the config; a later slot's `foldFrom` names where it is.
			var lead = allOptions[ cfg.foldFrom ];
			return el( SlotFoldControl, {
				key: element.key,
				optionKey: element.key,
				label: cfg.label,
				conf: foldConfig( cfg.fold ? cfg : lead ),
				context: context
			} );
		}
	);

	// Exported for the harness that pins the pure repeater logic (cardinality,
	// seeding, compaction + `same` materialization) — the part the PHP side
	// structurally cannot reach, because compaction lives entirely in the control and
	// the renderer only ever sees ALREADY-compacted wire.
	window.bwsSlotFoldRepeater = {
		seedSlot: seedSlot,
		slotCount: slotCount,
		readSlot: readSlot,
		removeSlotFrom: removeSlotFrom,
		boundExpanded: boundExpanded,
		legacyKeys: legacyKeys,
		inferIntent: inferIntent,
		carriesOver: carriesOver,
		stripDefaultRoot: stripDefaultRoot,
		columnChain: columnChain,
		lineageOf: lineageOf,
		fieldContext: fieldContext,
		foldConfig: foldConfig,
		stepArg: stepArg,
		// The chain editor, so the base-tag source control renders the SAME steps.
		chainSteps: chainSteps,
		step: step,
		// The whole slot panel, for the one rule only its rendered tree shows: which
		// controls a container is offered.
		SlotFoldControl: SlotFoldControl
	};
}() );
