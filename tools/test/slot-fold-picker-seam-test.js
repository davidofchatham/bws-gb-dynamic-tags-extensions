/**
 * The seam where the FOLD CONTROL hands the FIELD PICKER what the chain resolved to.
 * Run: `node tools/test/slot-fold-picker-seam-test.js` (exits non-zero on failure,
 * house convention).
 *
 * WHY IT EXISTS: the two harnesses either side of this seam both pass while it is
 * broken, and did. `slot-fold-repeater-test.js` loads `slot-fold-control.js` and stubs
 * the picker (`FIELD_COMBO_STUB = {}`), so it proves a TOKEN is handed over and nothing
 * about what is done with it. `field-combo-control-test.js` loads
 * `field-combo-control.js` and hand-builds the context, so it proves a picker GIVEN that
 * token narrows and nothing about who gives it. Neither loads the other's file. Nothing
 * in the suite rendered the real fold control against the real picker, which is what an
 * author actually has on screen — and the fold's own read-picker context
 * (`fieldContext()` in `slot-fold-control.js`) had NO automated coverage of any kind:
 * one call site, reached by no test.
 *
 * WHAT IT THEREFORE ASKS is narrow on purpose: does the chain's resolved tail REACH the
 * mounted picker, spelled the way the picker reads it. It is not a second copy of the
 * narrowing rule — `field-combo-control-test.js` §F13/§F16 own that, against a much
 * larger fixture — so the envelope here is the smallest one under which a narrowing is
 * observable at all: one post type that survives, one that does not, and one record of
 * each other kind.
 *
 * TWO SEAMS, NOT ONE, because they are different functions that happened to share a
 * retired reason. `predecessorContext()` feeds a STEP's own argument picker (what the
 * step before it resolved to); `fieldContext()` feeds the SLOT'S READ picker (what the
 * whole chain resolved to). Both withheld a `refs` tail until 1.21.0.
 *
 * NO NEW EXPORTS, per #94. `SlotFoldControl` is private to its IIFE and stays that way;
 * it is reached through the `generateblocks.editor.tagSpecificControls` filter it
 * registers, which is the route the editor itself takes. The picker inside it is the
 * REAL `window.bwsFieldComboControl`, mounted by the control's own code.
 *
 * THE HOOK STUBS ARE INSTALLED BEFORE EITHER FILE LOADS. `field-combo-control.js`
 * captures `useState` / `useMemo` / `useEffect` into locals at IIFE time, so a later
 * replacement would silently exercise the first render only — and since the envelope
 * arrives through a resolved promise, that means an empty list and a suite passing on
 * nothing. `slot-fold-control.js` captures no hooks; it is a pure render.
 *
 * @package BWS_Dynamic_Tags
 */

'use strict';

const fs = require( 'fs' );
const childProcess = require( 'child_process' );
const path = require( 'path' );
const vm = require( 'vm' );

const root = path.resolve( __dirname, '../..' );

/* -------------------------------------------------------------------------
 * A minimal hook runtime (the picker's; the fold control uses none)
 * ---------------------------------------------------------------------- */

const hooks = { cells: [], idx: 0, effects: [], dirty: true };

function useState( initial ) {
	const i = hooks.idx++;
	if ( ! ( i in hooks.cells ) ) {
		hooks.cells[ i ] = typeof initial === 'function' ? initial() : initial;
	}
	return [ hooks.cells[ i ], function ( next ) {
		const value = typeof next === 'function' ? next( hooks.cells[ i ] ) : next;
		if ( value !== hooks.cells[ i ] ) {
			hooks.cells[ i ] = value;
			hooks.dirty = true;
		}
	} ];
}

// Called through, never cached — recomputing every pass exercises the same code and
// cannot go stale against a dependency list this harness would otherwise have to model.
function useMemo( fn ) { return fn(); }
function useEffect( fn ) { hooks.effects.push( fn ); }

/** Render a function component to settlement, draining the envelope's microtasks. */
async function render( Component, props ) {
	hooks.cells = [];
	hooks.dirty = true;
	let tree = null;
	let guard = 0;
	while ( hooks.dirty && guard++ < 12 ) {
		hooks.dirty = false;
		hooks.idx = 0;
		hooks.effects = [];
		tree = Component( props );
		hooks.effects.forEach( function ( fn ) { fn(); } );
		await Promise.resolve();
		await Promise.resolve();
	}
	if ( guard >= 12 ) {
		console.error( 'render did not settle in 12 passes — a setter is thrashing' );
		process.exit( 2 );
	}
	return tree;
}

/* -------------------------------------------------------------------------
 * The wp globals both files declare
 * ---------------------------------------------------------------------- */

function createElement( type, props ) {
	return { type: type, props: props || {}, children: Array.prototype.slice.call( arguments, 2 ) };
}

const registeredFilters = {};

global.window = {};
global.wp = {
	hooks: {
		// Keyed by NAMESPACE, not by hook name: both files register on
		// `tagSpecificControls` and this harness needs the fold one specifically.
		addFilter: function ( hook, ns, fn ) { registeredFilters[ ns ] = fn; },
	},
	element: {
		createElement: createElement,
		Fragment: 'Fragment',
		useState: useState,
		useEffect: useEffect,
		useMemo: useMemo,
	},
	components: {
		SelectControl: 'SelectControl',
		TextControl: 'TextControl',
		Button: 'Button',
		ComboboxControl: 'ComboboxControl',
		Flex: 'Flex',
		FlexItem: 'FlexItem',
	},
	// The picker's entity-lookup round trip. NOTHING here selects a specific entity —
	// a chain carrying a step has no root argument to resolve — so an unconditional
	// null row is the right answer and a request arriving at all would be the defect.
	apiFetch: function () { return Promise.resolve( { row: null } ); },
	i18n: {
		__: function ( s ) { return s; },
		// `%s` and the positional `%1$s` / `%2$s` forms wp.i18n.sprintf takes.
		sprintf: function ( f ) {
			const args = Array.prototype.slice.call( arguments, 1 );
			return String( f ).replace( /%(?:(\d+)\$)?s/g, function ( m, n ) { return args[ n ? n - 1 : 0 ]; } );
		},
	},
};
global.window.wp = global.wp;

/* -------------------------------------------------------------------------
 * The fixture envelope — the smallest one a narrowing is visible in
 *
 *   `main_line`  post, scoped `staff`   — survives a `staff` narrowing
 *   `dept_lead`  post, scoped `staff`   — the relationship stepped THROUGH, allowing `staff`
 *   `headline`   post, scoped `page`    — dropped by a `staff` narrowing, kept by kind alone
 *   `blurb`      TERM                   — dropped by the kind gate, either way
 *   `org_name`   SITE, unscoped         — the scopeless record of another kind (ticket 01's case)
 * ---------------------------------------------------------------------- */

global.window.bwsFieldEnvelope = {
	post: [
		{
			group_title: 'Staff Contact',
			scope: [ 'staff' ],
			fields: [
				{ name: 'main_line', label: 'Main Line', type: 'text' },
				{ name: 'dept_lead', label: 'Dept Lead', type: 'post_object', ref_types: [ 'staff' ] },
				{ name: 'any_ref', label: 'Any Ref', type: 'post_object', ref_types: [] },
			],
		},
		{
			group_title: 'Page Builder',
			scope: [ 'page' ],
			fields: [
				{ name: 'headline', label: 'Headline', type: 'text' },
			],
		},
	],
	term: [
		{
			group_title: 'Department Details',
			scope: [ 'department' ],
			fields: [ { name: 'blurb', label: 'Blurb', type: 'textarea' } ],
		},
	],
	site: [
		{
			group_title: 'Organization',
			fields: [ { name: 'org_name', label: 'Org Name', type: 'text' } ],
		},
	],
};

// Inlined from `bws_registered_root_rows()` / `bws_fold_wire_vocabulary()` on a real
// editor page, as the picker's own harness inlines them.
global.window.bwsRootArgKinds = { term: 'term', post: 'post' };
global.window.bwsChainKinds = {
	steps: { refs: 'post', terms: 'term', rows: 'meta_row', parent: 'settles_at_render' },
	settles: 'settles_at_render',
	roots: { site: 'site', term: 'term', post: 'post' },
};

/* -------------------------------------------------------------------------
 * Load BOTH shipped files, in the plugin's own enqueue order
 * ---------------------------------------------------------------------- */

function load( relative ) {
	const file = path.join( root, relative );
	vm.runInThisContext( fs.readFileSync( file, 'utf8' ), { filename: file } );
}

load( 'assets/js/option-group.js' );
load( 'assets/js/serialization-order-normalizer.js' );
load( 'assets/js/slot-fold-grammar.js' );
load( 'assets/js/slot-fold-migrate.js' );
load( 'assets/js/option-nodes.js' );
load( 'assets/js/slot-fold-control.js' );
// The base tag's source control renders its steps through the fold control's chain editor.
load( 'assets/js/src-chain-control.js' );
// The picker last, as the enqueue does. The fold control reads
// `window.bwsFieldComboControl` at RENDER time, so this order is the real one rather
// than a load-order workaround — and if it ever became one, the fold would paint its
// plain-text fallback and every row below would fail rather than pass quietly.
load( 'assets/js/field-combo-control.js' );
// The datetime read control mounts the picker for each read; the slot card mounts it (try_datetime).
load( 'assets/js/datetime-read-control.js' );

const foldFilter = registeredFilters[ 'bws/slot-fold-control' ];
const FieldCombo = global.window.bwsFieldComboControl;
if ( ! foldFilter ) {
	console.error( 'the slot-fold control did not register its tagSpecificControls filter' );
	process.exit( 2 );
}
if ( ! FieldCombo ) {
	console.error( 'window.bwsFieldComboControl missing — the picker did not load' );
	process.exit( 2 );
}

/* -------------------------------------------------------------------------
 * The container config, shaped as bws_build_fold_slot_options() ships it
 * ---------------------------------------------------------------------- */

const SLOT_KEY = 'A';

// What the registration passes REALLY ship (`bws_fold_wire_vocabulary()` and the `refs` picker
// config), read from PHP rather than copied here: a key renamed on one side stays green in a
// copy and breaks the editor. `steps`, `settles`, `limitOption` and `refOption` below are these.
const SHIPPED = JSON.parse( childProcess.execFileSync( 'php', [ path.join( __dirname, 'fold-vocabulary-dump.php' ) ], { encoding: 'utf8' } ) );

// KEY-ONLY selecting container (the `try_email` / `try_phone` shape): no per-slot `use`
// enum, so the read picker is unconditional and the subject is the seam rather than a
// read-axis enum. `{{join}}`'s combining shape reaches the same `fieldContext()`.
const FOLD = {
	container: 'try',
	combining: false,
	perSlotUse: false,
	min: 2,
	max: 5,
	noun: 'attempt',
	srcRows: [
		{ value: 'current', label: 'Current' },
		{ value: 'refs', label: 'Posts in Reference/Relational Field' },
	],
	srcRowsWithSame: [
		{ value: 'same', label: 'Same as Previous Source' },
		{ value: 'current', label: 'Current' },
	],
	steps: SHIPPED.vocabulary.steps,
	settles: SHIPPED.vocabulary.settles,
	offer: [ 'terms', 'refs', 'rows', 'parent' ],
	roots: { site: 'site' },
	defaultRoot: 'current',
	refOption: SHIPPED.refOption,
	rowsOption: { label: 'Repeater Field Key', placeholder: 'team_members', typeDefault: 'repeater' },
	keyOption: { label: 'Meta/Option Field', dynamicLabel: true },
	limitOption: SHIPPED.vocabulary.limitOption,
	taxonomies: [ { value: 'department', label: 'Department' } ],
};

// A per-slot-READ container (the `{{text}}`/`{{join}}` shape, FW-141 02): `perSlotUse`
// puts a read-kind enum ahead of the field picker, and `fixed` is one of its rows. The
// KEY-ONLY `FOLD` above has no enum at all — the field picker is unconditional there —
// so `fixed` can only be exercised against a second config.
const FOLD_TEXT = Object.assign( {}, FOLD, {
	perSlotUse: true,
	readLabel: 'Text Field',
	keyOption: { label: 'Meta/Option Field', dynamicLabel: true },
	fixedOption: { label: 'Fixed Text', help: 'Text to show for each result found.', placeholder: '' },
	readRows: [
		{ value: 'key', label: 'Meta/Option Field' },
		{ value: 'fixed', label: 'Fixed Text' },
	],
	readRowsWithSame: [
		{ value: 'same', label: 'Same as Previous Field' },
		{ value: 'key', label: 'Meta/Option Field' },
		{ value: 'fixed', label: 'Fixed Text' },
	],
} );

// A `{{table}}` column: combining, rooted at `inherit` (its row), no flat era. Its chain
// continues the TAG's `src`, so the tag-level state is what its pickers are owed.
const FOLD_TABLE = Object.assign( {}, FOLD_TEXT, {
	container: 'table',
	combining: true,
	tagSource: true,
	unbounded: true,
	noun: 'column',
	defaultRoot: 'inherit',
	flatAxes: [],
	srcRows: [ { value: 'inherit', label: 'Tag Source' } ].concat( FOLD.srcRows ),
	srcRowsWithSame: [ { value: 'inherit', label: 'Tag Source' } ].concat( FOLD.srcRows ),
} );

/** Mount the fold control for one slot, through its own registered filter. */
function mountSlot( slotValue, foldConf, tagState, onSet ) {
	const element = foldFilter(
		{ key: SLOT_KEY },
		{ [ SLOT_KEY ]: { type: 'bws-slot-fold', label: 'Attempt', fold: foldConf || FOLD } },
		{ state: Object.assign( {}, tagState, { [ SLOT_KEY ]: slotValue } ), setState: onSet || function () {} }
	);
	if ( ! element || 'function' !== typeof element.type ) {
		console.error( 'the fold filter did not return a mounted control for ' + slotValue );
		process.exit( 2 );
	}
	// SlotFoldControl holds no state of its own, so one call is the whole render.
	return element.type( element.props );
}

/* -------------------------------------------------------------------------
 * Reading the rendered trees
 * ---------------------------------------------------------------------- */

function walk( node, out ) {
	out = out || [];
	if ( ! node || typeof node !== 'object' ) { return out; }
	if ( Array.isArray( node ) ) {
		node.forEach( function ( n ) { walk( n, out ); } );
		return out;
	}
	if ( node.type ) { out.push( node ); }
	( node.children || [] ).forEach( function ( c ) { walk( c, out ); } );
	return out;
}

/**
 * Every REAL field picker the fold control mounted, in render order.
 *
 * Identity is the component itself, not a type string: the point of this harness is that
 * the thing mounted IS `window.bwsFieldComboControl` and not a stand-in, so matching on
 * anything looser would pass against the stub the other harness installs.
 */
function pickersIn( tree ) {
	return walk( tree ).filter( function ( n ) { return n.type === FieldCombo; } );
}

/**
 * The SLOT'S READ picker — always last, after one argument picker per arg-taking step.
 *
 * Read by position rather than by a marker prop, because position is what the control
 * itself guarantees: the chain editor emits its steps in order and the read box follows
 * the whole box. A marker would be a seam added for the test (#94). `S2.0` pins the
 * count this indexing rests on, so a step gaining or losing a picker fails by name there
 * rather than silently moving what every row below reads.
 */
function readPickerIn( tree ) {
	const all = pickersIn( tree );
	return all[ all.length - 1 ];
}

/** The option labels a mounted picker actually shows, rendering it for real. */
async function listOf( picker ) {
	const tree = await render( FieldCombo, picker.props );
	const combo = walk( tree ).filter( function ( n ) { return n.type === 'ComboboxControl'; } )[ 0 ];
	return ( combo.props.options || [] ).map( function ( o ) { return o.label; } );
}

/** The Location filter's own options — the narrowed POOL, before the kind preset hides anything. */
async function poolRootsOf( picker ) {
	const tree = await render( FieldCombo, picker.props );
	const select = walk( tree ).filter( function ( n ) { return n.type === 'SelectControl'; } )[ 0 ];
	const roots = {};
	( select.props.options || [] ).forEach( function ( o ) {
		roots[ String( o.value ).split( ' › ' )[ 0 ] ] = 1;
	} );
	return Object.keys( roots ).sort();
}

/* -------------------------------------------------------------------------
 * Assertions
 * ---------------------------------------------------------------------- */

let total = 0;
let fail = 0;

function check( name, got, want ) {
	total++;
	const a = JSON.stringify( got );
	const b = JSON.stringify( want );
	if ( a === b ) {
		console.log( 'PASS  ' + name );
		return;
	}
	fail++;
	console.log( 'FAIL  ' + name );
	console.log( '        want  : ' + b );
	console.log( '        got   : ' + a );
}

async function main() {
	/* =====================================================================
	 * §S1 — the SLOT'S READ picker, fed by `fieldContext()`
	 *
	 * The read applies to whatever the chain resolved to LAST, so the tail is what this
	 * picker is owed. `refs` was withheld here until 1.21.0 on the ground that the post
	 * a `refs` step lands on has an unknown type — true of the editor, and an answer to
	 * a question the picker was not asking, since `refs` produces `post` unconditionally
	 * and the FIELD names the types it reaches.
	 *
	 * This is the only automated coverage `fieldContext()` has.
	 * ================================================================== */

	const refsTree = mountSlot( 'src(refs,dept_lead);key(main_line)' );
	const readOnRefs = readPickerIn( refsTree );
	check(
		'S1.0 the slot mounts the REAL picker — one per arg-taking step, then one for the read',
		pickersIn( refsTree ).length,
		2
	);
	check(
		'S1.1 a `refs` tail reaches the read picker as a `src` token, spelled as the wire spells it',
		readOnRefs.props.context.state.src,
		'refs,dept_lead'
	);
	// The token arriving is not the property; the picker ACTING on it is. `dept_lead`
	// allows `staff`, so the `page`-scoped `headline` goes and the `staff`-scoped rows stay.
	check(
		'S1.2 ...and the list it shows is narrowed by that field\'s allowed post types',
		await listOf( readOnRefs ),
		[
			"Any Ref (Post Object, 'any_ref')",
			"Dept Lead (Post Object, 'dept_lead')",
			"Main Line (Text, 'main_line')",
		]
	);
	// The slot's OWN stored field has to survive the hand-off. A context that replaced
	// the caller's state rather than extending it would blank the author's field on mount.
	check(
		'S1.3 ...while the slot\'s own stored field key is carried, not replaced',
		readOnRefs.props.context.state.key,
		'main_line'
	);

	// An UNRESTRICTED relationship narrows no further by type, and still binds the kind:
	// `refs` lands on a post whatever it steps through. `headline` returns, `blurb` and
	// `org_name` do not.
	const readOnAny = readPickerIn( mountSlot( 'src(refs,any_ref);key(main_line)' ) );
	check(
		'S1.4 an UNRESTRICTED tail keeps every post type through the seam',
		await listOf( readOnAny ),
		[
			"Any Ref (Post Object, 'any_ref')",
			"Dept Lead (Post Object, 'dept_lead')",
			"Headline (Text, 'headline')",
			"Main Line (Text, 'main_line')",
		]
	);
	check(
		'S1.5 ...and still binds the POOL to kind `post` — no term or site root survives',
		await poolRootsOf( readOnAny ),
		[ 'Post fields', '__all_locations' ]
	);

	// The CONTRAST that makes the rows above readable as "the tail reached it": a chain
	// with no tail to speak of hands nothing over, and the whole envelope is offered.
	const readOnCurrent = readPickerIn( mountSlot( 'src(current);key(main_line)' ) );
	check(
		'S1.6 a `current` tail hands over nothing, and the pool keeps all three kinds',
		await poolRootsOf( readOnCurrent ),
		[ 'Post fields', 'Site fields', 'Term fields', '__all_locations' ]
	);

	// A `parent` tail keeps the kind it was given and names no field, so the terminal alone
	// says nothing: the seam hands the picker the WHOLE chain, and the picker reads the kind
	// through the step. The post-type narrowing is `refs`-tail only, so it does not apply
	// (the parent's type is not the relationship field's).
	const readOnParent = readPickerIn( mountSlot( 'src(refs,dept_lead;parent);key(main_line)' ) );
	check(
		'S1.6b a `parent` tail reaches the read picker as the chain it settles through',
		readOnParent.props.context.state.src,
		'refs,dept_lead;parent'
	);
	check(
		'S1.6c ...so the list opens on Post fields, and does not inherit the relationship field\'s post-type narrowing',
		await listOf( readOnParent ),
		await listOf( readOnAny )
	);
	check(
		'S1.6d a `parent` off a term chain opens on TERM fields',
		await listOf( readPickerIn( mountSlot( 'src(current;terms,department;parent);key(blurb)' ) ) ),
		[ "Blurb (Text Area, 'blurb')" ]
	);

	// A `terms` tail resolves to a TERM, so the post-type narrowing must not reach it and
	// the kind preset answers instead. The contrast is with S1.2, not with S1.6: something
	// IS handed over here, and it is the other axis.
	const readOnTerms = readPickerIn( mountSlot( 'src(current;terms,department);key(blurb)' ) );
	check(
		'S1.7 a `terms` tail opens on TERM fields, untouched by the post-type axis',
		await listOf( readOnTerms ),
		[ "Blurb (Text Area, 'blurb')" ]
	);

	/* =====================================================================
	 * §S2 — a STEP's ARGUMENT picker, fed by `predecessorContext()`
	 *
	 * The entity a step's field is read off is whatever the chain resolved to just
	 * BEFORE it, so a step at position 1 is owed position 0's answer. The repeater
	 * harness pins the TOKEN leaving the fold control against a stubbed picker; what is
	 * added here is that the real picker receives it and narrows.
	 * ================================================================== */

	const twoStep = pickersIn( mountSlot( 'src(refs,dept_lead;refs,any_ref);key(main_line)' ) );
	check(
		'S2.0 a two-step chain mounts three real pickers — one per step argument, one for the read',
		twoStep.length,
		3
	);
	check(
		'S2.1 the SECOND step\'s argument picker is handed its predecessor, not the root',
		twoStep[ 1 ].props.context.state.src,
		'refs,dept_lead'
	);
	check(
		'S2.2 ...and narrows on it, so the step after a `staff` relationship picks from `staff` fields',
		await listOf( twoStep[ 1 ] ),
		[
			"Any Ref (Post Object, 'any_ref')",
			"Dept Lead (Post Object, 'dept_lead')",
			"Main Line (Text, 'main_line')",
		]
	);
	check(
		'S2.3 the FIRST step has no predecessor, so its own picker is handed nothing',
		twoStep[ 0 ].props.context.state.src,
		undefined
	);
	check(
		'S2.4 ...and is therefore unnarrowed — the pool keeps all three kinds',
		await poolRootsOf( twoStep[ 0 ] ),
		[ 'Post fields', 'Site fields', 'Term fields', '__all_locations' ]
	);
	// The READ picker of the same slot reads the TAIL, which is the second step and not
	// the first. One slot, two seams, two different answers — the row that would catch
	// either seam being wired to the other.
	check(
		'S2.5 the read picker of the same slot reads the TAIL, not the step the second picker read',
		twoStep[ 2 ].props.context.state.src,
		'refs,any_ref'
	);

	check(
		'S2.6 a `refs` step\'s picker is handed the fold config\'s `typeDefault`, so it opens on that Type group',
		[ twoStep[ 0 ].props.typeDefault, twoStep[ 1 ].props.typeDefault ],
		[ 'group:reference', 'group:reference' ]
	);

	/* =====================================================================
	 * §S2b — picking a field WRITES the `refs` step's kind qualifier (FW-203)
	 *
	 * The picker hands the picked field's discovered types over beside the key, and the
	 * step control turns them into the qualifier: Taxonomy states `terms`, Relationship and
	 * Post Object state none, and a key discovery has no type for leaves it as it was. The
	 * author never types it. Driven through the REAL picker, so the hand-off from option row
	 * to qualifier is the one an author gets. `Person` is added for this section only: every
	 * list above is asserted against the envelope without it.
	 * ================================================================== */

	global.window.bwsFieldEnvelope.post[ 0 ].fields.push( { name: 'person', label: 'Person', type: 'taxonomy' }, { name: 'reviewer', label: 'Reviewer', type: 'user' } );
	/** Pick a field in the first step's REAL picker; answer what the slot then holds. */
	async function pickIn( slotValue, label ) {
		const writes = [];
		const picker = pickersIn( mountSlot( slotValue, FOLD, {}, function ( upd ) { writes.push( upd[ SLOT_KEY ] ); } ) )[ 0 ];
		const list = walk( await render( FieldCombo, picker.props ) ).filter( function ( n ) { return n.type === 'ComboboxControl'; } )[ 0 ];
		list.props.onChange( list.props.options.filter( function ( o ) { return 0 === o.label.indexOf( label + ' (' ); } )[ 0 ].value );
		return writes;
	}

	check( 'S2b.1 picking a Taxonomy field writes `(terms)`', await pickIn( 'src(refs,dept_lead);key(main_line)', 'Person' ), [ 'src(refs[terms],person);key(main_line)' ] );
	check( 'S2b.2 picking a Relationship or Post Object field after it removes it', await pickIn( 'src(refs[terms],person);key(main_line)', 'Dept Lead' ), [ 'src(refs,dept_lead);key(main_line)' ] );
	check( 'S2b.1b picking a User field writes `(users)`, and a Taxonomy or Relationship field after it rewrites it', [
		await pickIn( 'src(refs,dept_lead);key(main_line)', 'Reviewer' ),
		await pickIn( 'src(refs[users],reviewer);key(main_line)', 'Person' ),
		await pickIn( 'src(refs[users],reviewer);key(main_line)', 'Dept Lead' ),
	], [ [ 'src(refs[users],reviewer);key(main_line)' ], [ 'src(refs[terms],person);key(main_line)' ], [ 'src(refs,dept_lead);key(main_line)' ] ] );
	check( 'S2b.3 steps after a changed kind are kept as stored, not removed or rewritten', await pickIn( 'src(refs,dept_lead;terms,department);key(blurb)', 'Person' ), [ 'src(refs[terms],person;terms,department);key(blurb)' ] );

	// A key discovery does not know says nothing about the kind, so the qualifier stays: this is
	// the plain-meta case, where the author states `terms` for ids stored with no field definition.
	const keptWrites = [];
	pickersIn( mountSlot( 'src(refs[terms],plain_ids);key(main_line)', FOLD, {}, function ( upd ) { keptWrites.push( upd[ SLOT_KEY ] ); } ) )[ 0 ].props.context.setState( { key: 'other_plain_ids' } );
	// The BASE tag's source control hands the same pick through its own context bridge, at depth 0.
	const baseWrites = [];
	const baseEl = registeredFilters[ 'bws/src-chain-control' ](
		{ key: 'src' },
		{ src: { type: 'bws-src-chain', fold: Object.assign( {}, FOLD, { flatAxes: [ 'ref', 'srcTermIn' ] } ) } },
		{ state: { src: 'refs,dept_lead' }, setState: function ( upd ) { baseWrites.push( upd.src ); } }
	);
	pickersIn( baseEl.type( baseEl.props ) )[ 0 ].props.context.setState( { key: 'person' }, { types: [ 'taxonomy' ] } );
	check( 'S2b.3b the base tag\'s source control writes it too, in the depth-0 spelling', baseWrites, [ 'refs(terms),person' ] );

	check( 'S2b.4 a typed key discovery does not know leaves the qualifier untouched', keptWrites, [ 'src(refs[terms],other_plain_ids);key(main_line)' ] );

	// A type the picker reports that this control writes nothing for (a Select) is the same case.
	const selectWrites = [];
	pickersIn( mountSlot( 'src(refs[terms],person);key(main_line)', FOLD, {}, function ( upd ) { selectWrites.push( upd[ SLOT_KEY ] ); } ) )[ 0 ].props.context.setState( { key: 'staff_role' }, { types: [ 'select' ] } );
	check( 'S2b.5 a field of a type the control writes nothing for leaves the qualifier untouched', selectWrites, [ 'src(refs[terms],staff_role);key(main_line)' ] );

	const limitLabelOf = function ( slotValue ) {
		return walk( mountSlot( slotValue, FOLD ) ).filter( function ( n ) { return n.type === 'TextControl' && 'number' === n.props.type; } ).map( function ( n ) { return n.props.label; } );
	};
	check( 'S2b.6 the Limit label reads "Limit Terms Read" on a terms step', limitLabelOf( 'src(refs[terms],person);key(main_line)' ), [ 'Limit Terms Read' ] );
	check( 'S2b.6b ...and "Limit Users Read" on a users step', limitLabelOf( 'src(refs[users],reviewer);key(main_line)' ), [ 'Limit Users Read' ] );
	check( 'S2b.7 ...and "Limit Posts Read" on a posts step, stated or not', [ limitLabelOf( 'src(refs,dept_lead);key(main_line)' ), limitLabelOf( 'src(refs[posts],dept_lead);key(main_line)' ) ], [ [ 'Limit Posts Read' ], [ 'Limit Posts Read' ] ] );
	check(
		'S2b.8 the Source dropdown holds ONE `refs` row, kind-neutral, and its stored value is present for a terms step',
		walk( mountSlot( 'src(refs[terms],person);key(main_line)', FOLD ) ).filter( function ( n ) { return n.type === 'SelectControl' && 'Source' === n.props.label; } ).map( function ( n ) {
			return { value: n.props.value, rows: walk( n.props.children ).filter( function ( o ) { return 'refs' === ( o.props && o.props.value ); } ).length };
		} )[ 0 ],
		{ value: 'refs', rows: 1 }
	);

	/* =====================================================================
	 * §S2c — a step whose stated kind disagrees with its field's type says so, and offers the fix
	 *
	 * Where the editor can see the type: top level, and a row reached through a `rows` step (the
	 * picker's reach rule). The render refuses either mismatch whether or not this warns, so
	 * every row below is about WHERE the warning is silent as much as where it speaks.
	 *
	 * Reverts that turn each row red (each run 2026-12-21, one at a time):
	 *   kindMismatch() never answering ........... S2c.1, .2, .6, .8, .9, .10, .13
	 *   the `want === have` agree guard removed .. S2c.3
	 *   the types-disagree guard removed ......... S2c.7, .11
	 *   untyped entries dropped from the types ... S2c.11
	 *   reachableTypes() ignoring the reach rule . S2c.8
	 *   the repeater-only guard removed .......... S2c.12
	 *   no types answering "none" instead of "silent" ... S2c.4 (and S2b.4)
	 *   a Text field written as "no qualifier" ... S2c.5
	 *   `role="alert"` dropped from the sentence . S2c.1, .2, .6, .8, .10, .13
	 * S2c.13 does not pin the noun's translation: the harness's `__` is the identity, so a missing
	 * `users` noun reads the same. S2c.9 and S2c.7's second case were not run against a revert of their own.
	 * ================================================================== */

	global.window.bwsFocusAfter = { after: function () {}, byId: function () {} };
	global.window.bwsFieldEnvelope.post.push( {
		group_title: 'Credits',
		scope: [ 'staff' ],
		fields: [
			{ name: 'credit_person', label: 'Credit Person', type: 'taxonomy', repeater_key: 'credits' },
			{ name: 'credit_note', label: 'Credit Note', type: 'text', repeater_key: 'credits' },
			// One key, two types: the editor cannot say which the step reaches.
			{ name: 'either', label: 'Either', type: 'taxonomy' },
			{ name: 'either', label: 'Either', type: 'relationship', repeater_key: 'credits' },
			// An entry with no type of its own (a `register_meta` entry), alone and beside a typed one.
			{ name: 'bare_meta', label: 'Bare Meta' },
			{ name: 'mixed_meta', label: 'Mixed Meta', type: 'taxonomy' },
			{ name: 'mixed_meta', label: 'Mixed Meta' },
		],
	} );
	/** The warning sentence and the fix a slot shows, and the slot value the fix writes. */
	function kindWarningOf( slotValue ) {
		const writes = [];
		const tree = mountSlot( slotValue, FOLD, {}, function ( upd ) { writes.push( upd[ SLOT_KEY ] ); } );
		const text = walk( tree ).filter( function ( n ) { return 'p' === n.type && 'alert' === n.props.role; } ).map( function ( n ) { return n.children.join( '' ); } );
		const fix = walk( tree ).filter( function ( n ) { return n.type === 'Button' && /^Read .+ instead$/.test( n.children.join( '' ) ); } );
		const label = fix.map( function ( n ) { return n.children.join( '' ); } );
		if ( fix.length ) { fix[ 0 ].props.onClick(); }
		return { text: text, label: label, wrote: writes };
	}

	check(
		'S2c.1 a Taxonomy field with no qualifier warns, and the one-click fix writes `(terms)`',
		kindWarningOf( 'src(refs,person);key(main_line)' ),
		{
			text: [ 'The field holds terms, but this step reads posts, so nothing is returned.' ],
			label: [ 'Read terms instead' ],
			wrote: [ 'src(refs[terms],person);key(main_line)' ],
		}
	);
	check(
		'S2c.2 a Relationship field with `(terms)` warns, and the fix removes it',
		kindWarningOf( 'src(refs[terms],dept_lead);key(main_line)' ),
		{
			text: [ 'The field holds posts, but this step reads terms, so nothing is returned.' ],
			label: [ 'Read posts instead' ],
			wrote: [ 'src(refs,dept_lead);key(main_line)' ],
		}
	);
	check(
		'S2c.3 a step whose kind agrees with its field says nothing',
		[ 'src(refs[terms],person);key(main_line)', 'src(refs,dept_lead);key(main_line)', 'src(refs[posts],dept_lead);key(main_line)' ].map( function ( v ) { return kindWarningOf( v ).text; } ),
		[ [], [], [] ]
	);
	check(
		'S2c.4 a key discovery does not know says nothing, so plain meta holding term ids stays quiet',
		kindWarningOf( 'src(refs[terms],plain_ids);key(main_line)' ).text,
		[]
	);
	check(
		'S2c.5 a field of a type with no kind (Text) says nothing',
		kindWarningOf( 'src(refs[terms],main_line);key(main_line)' ).text,
		[]
	);
	check(
		'S2c.6 inside a row, after a `rows` step, the sub-field\'s type is seen',
		kindWarningOf( 'src(rows,credits;refs,credit_person);key(credit_note)' ),
		{
			text: [ 'The field holds terms, but this step reads posts, so nothing is returned.' ],
			label: [ 'Read terms instead' ],
			wrote: [ 'src(rows,credits;refs[terms],credit_person);key(credit_note)' ],
		}
	);
	check(
		'S2c.7 a key found under two types says nothing, at the top level and in a row alike',
		[ 'src(refs,either);key(main_line)', 'src(refs[terms],either);key(main_line)' ].map( function ( v ) { return kindWarningOf( v ).text; } ),
		[ [], [] ]
	);
	check(
		'S2c.8 the same key read through the repeater that holds it, where it has one type, speaks',
		kindWarningOf( 'src(rows,credits;refs[terms],either);key(credit_note)' ).text,
		[ 'The field holds posts, but this step reads terms, so nothing is returned.' ]
	);
	check(
		'S2c.9 the warning leaves later steps as stored',
		kindWarningOf( 'src(refs,person;terms,department);key(blurb)' ).wrote,
		[ 'src(refs[terms],person;terms,department);key(blurb)' ]
	);
	const baseKind = registeredFilters[ 'bws/src-chain-control' ](
		{ key: 'src' },
		{ src: { type: 'bws-src-chain', fold: Object.assign( {}, FOLD, { flatAxes: [ 'ref', 'srcTermIn' ] } ) } },
		{ state: { src: 'refs,person' }, setState: function () {} }
	);
	check(
		'S2c.10 the base tag\'s source control warns the same way',
		walk( baseKind.type( baseKind.props ) ).filter( function ( n ) { return 'p' === n.type && 'alert' === n.props.role; } ).length,
		1
	);
	check(
		'S2c.11 an entry with no type, alone or beside a typed one, says nothing',
		[ 'src(refs,bare_meta);key(main_line)', 'src(refs[terms],bare_meta);key(main_line)', 'src(refs,mixed_meta);key(main_line)' ].map( function ( v ) { return kindWarningOf( v ).text; } ),
		[ [], [], [] ]
	);
	check(
		'S2c.12 a repeater sub-field named with no `rows` step before it says nothing (the chain has not reached the row)',
		kindWarningOf( 'src(refs,credit_person);key(main_line)' ).text,
		[]
	);
	check(
		'S2c.13 a stored `users` qualifier through a Relationship field warns with a translated noun, not the raw word',
		kindWarningOf( 'src(refs[users],dept_lead);key(main_line)' ).text,
		[ 'The field holds posts, but this step reads users, so nothing is returned.' ]
	);
	check(
		'S2c.14 a User field with no qualifier warns, and the fix writes `(users)`; a wrong `(terms)` on it warns too',
		[ kindWarningOf( 'src(refs,reviewer);key(main_line)' ), kindWarningOf( 'src(refs[terms],reviewer);key(main_line)' ).text ],
		[
			{
				text: [ 'The field holds users, but this step reads posts, so nothing is returned.' ],
				label: [ 'Read users instead' ],
				wrote: [ 'src(refs[users],reviewer);key(main_line)' ],
			},
			[ 'The field holds users, but this step reads terms, so nothing is returned.' ],
		]
	);
	global.window.bwsFieldEnvelope.post.pop();
	global.window.bwsFieldEnvelope.post[ 0 ].fields.splice( -2, 2 );

	/* =====================================================================
	 * §S3 — the FIXED read (FW-141 02) stands the text input where the read
	 * picker sits, so a `fixed(…)` slot must mount ONE FEWER real picker than
	 * the same chain read with `key(…)` — the read seam is never reached at all.
	 * ================================================================== */

	const keyedRead = pickersIn( mountSlot( 'src(refs,dept_lead);key(main_line)', FOLD_TEXT ) );
	check(
		'S3.0 a per-slot-read container\'s `key` slot mounts one picker per arg-taking step, plus the read picker',
		keyedRead.length,
		2
	);

	const fixedRead = pickersIn( mountSlot( 'src(refs,dept_lead);fixed(Team HQ)', FOLD_TEXT ) );
	check(
		'S3.1 the same chain read as `fixed(…)` mounts one fewer real picker — the read seam is never reached',
		fixedRead.length,
		1
	);
	check(
		'S3.2 ...and the one picker that DOES mount is still the step argument, not the read',
		fixedRead[ 0 ].props.context.state.src,
		undefined
	);

	/* =====================================================================
	 * §S4 — a `{{table}}` COLUMN reads off the TAG chain's tail
	 *
	 * A column that adds no step of its own hangs off its row, so its read picker is owed
	 * what the tag-level `src` resolved to — the same narrowing S1.2 shows for a slot's own
	 * `refs` tail, reached one level up.
	 * ================================================================== */

	const column = readPickerIn( mountSlot( 'key(main_line)', FOLD_TABLE, { src: 'refs,dept_lead' } ) );
	check(
		"S4.1 a bare table column's read picker gets the TAG chain's tail as its `src` token",
		column.props.context.state.src,
		'refs,dept_lead'
	);
	check(
		"S4.2 ...and narrows on it exactly as a slot's own `refs` tail does (S1.2)",
		await listOf( column ),
		[
			"Any Ref (Post Object, 'any_ref')",
			"Dept Lead (Post Object, 'dept_lead')",
			"Main Line (Text, 'main_line')",
		]
	);
	check(
		'S4.3 a column under a render-time tag source gets no token (unnarrowed)',
		readPickerIn( mountSlot( 'key(main_line)', FOLD_TABLE, {} ) ).props.context.state.src,
		undefined
	);

	/* =====================================================================
	 * §S5 — the field-label action asks the REAL picker, with the column's context
	 *
	 * `slot-fold-repeater-test.js` drives labelAction() against a stub; this is the one
	 * place the column's context reaches the real reachableLabel(). `name` is ambiguous by
	 * key alone (two labels), and only the tag source's `rows` tail settles it. The
	 * envelope is swapped for this row only: the action reads it at render.
	 * ================================================================== */

	const priorEnv = global.window.bwsFieldEnvelope;
	global.window.bwsFieldEnvelope = { post: [ { group_title: 'Team', fields: [
		{ name: 'name', label: 'Feature Name', type: 'text', repeater_key: '' },
		{ name: 'name', label: 'Name', type: 'text', repeater_key: 'team_members' },
	] } ] };
	const FOLD_TABLE_HDR = Object.assign( {}, FOLD_TABLE, { headerOption: { label: 'Header', labelApply: 'Use "%s" as the column header' } } );
	const labelLinkOf = function ( tagState ) {
		const link = walk( mountSlot( 'key(name)', FOLD_TABLE_HDR, tagState ) ).filter( function ( n ) { return n.props && 'labelapply' === n.props.key; } )[ 0 ];
		return link ? link.children[ 0 ] : null;
	};
	try {
		check( 'S5.1 a column on the tag source\'s `rows` tail is offered that container\'s label', labelLinkOf( { src: 'rows,team_members' } ), 'Use "Name" as the column header' );
		check( 'S5.2 ...and nothing where the source does not settle the ambiguous key', labelLinkOf( {} ), null );
	} finally {
		global.window.bwsFieldEnvelope = priorEnv;
	}

	/* =====================================================================
	 * §S6 — a try_datetime slot's READ CONTROL, fed by the same seam
	 *
	 * A per-slot datetime read mounts the base tag's own read control in the slot card, and
	 * that control mounts the REAL field picker for each read. The slot repeater harness holds
	 * the context leaving the card against a stub; this is the one place the slot's chain is
	 * followed through the real read control into the real picker's Location filter.
	 * ================================================================== */

	const DatetimeReads = global.window.bwsDatetimeReadControl;
	check( 'S6.0 the read control loaded and is the component the slot card mounts', typeof DatetimeReads, 'function' );

	const FOLD_DT = Object.assign( {}, FOLD, {
		perSlotReads: true,
		readsOption: {
			label: 'Date/Time Field Key',
			readLabel: 'Date/Time Read',
			sameLabel: 'Same as Previous Slot',
			placeholder: 'event_date',
			reads: [ { value: 'key', label: 'Date/Time Field' }, { value: 'now', label: 'Current Date/Time' } ],
			entryLabels: [ 'Start Date/Time', 'End Date/Time' ],
			addLabel: 'Add End Date/Time',
			timeAddLabel: 'Add Time Field',
			timeRemoveLabel: 'Remove Time Field',
			removeLabel: 'Remove',
			max: 2,
		},
	} );
	delete FOLD_DT.keyOption;

	/** The read control the slot card mounted, rendered to settlement, as { tree, node }. */
	async function readControlOf( slotKey, state ) {
		const element = foldFilter(
			{ key: slotKey },
			{ A: { type: 'bws-slot-fold', label: 'Attempt A', fold: FOLD_DT }, B: { type: 'bws-slot-fold', foldFrom: 'A' } },
			{ state: state, setState: function () {} }
		);
		const slotTree = element.type( element.props );
		const node = walk( slotTree ).filter( function ( n ) { return n.type === DatetimeReads; } )[ 0 ];
		return { node: node, tree: node ? await render( DatetimeReads, node.props ) : null };
	}

	const dtRefs = await readControlOf( 'A', { A: 'src(refs,dept_lead);key(main_line)', B: 'use(same)' } );
	const dtPickers = pickersIn( dtRefs.tree );
	check( 'S6.1 the slot mounts the real read control, which mounts the real picker', dtPickers.length, 1 );
	check( 'S6.2 the slot\'s chain tail reaches the picker as its `src` token', dtPickers[ 0 ].props.context.state.src, 'refs,dept_lead' );
	check( 'S6.3 ...and the picker narrows on it, as the slot\'s own picker does (S1.2)', await listOf( dtPickers[ 0 ] ), await listOf( readOnRefs ) );
	check( 'S6.4 ...while the slot\'s stored field is shown in it', dtPickers[ 0 ].props.context.state.key, 'main_line' );
	check( 'S6.5 a `current` chain narrows nothing: the pool keeps all three kinds',
		await poolRootsOf( pickersIn( ( await readControlOf( 'A', { A: 'src(current);key(main_line)', B: 'use(same)' } ) ).tree )[ 0 ] ),
		[ 'Post fields', 'Site fields', 'Term fields', '__all_locations' ] );

	// Slot B, carrying: the control is the "Same as previous slot" select alone, no picker.
	const dtSame = await readControlOf( 'B', { A: 'key(main_line)', B: 'use(same)' } );
	const dtSelects = walk( dtSame.tree ).filter( function ( n ) { return n.type === 'SelectControl'; } );
	check( 'S6.6 a carrying slot B shows the "same" row selected and no field picker',
		[ dtSelects.map( function ( s ) { return s.props.value; } ), pickersIn( dtSame.tree ).length ], [ [ 'same' ], 0 ] );
	check( 'S6.7 ...and slot A\'s first select has no such row',
		( await readControlOf( 'A', { A: 'key(main_line)', B: 'use(same)' } ) ).node.props.cfg.sameLabel, '' );

	console.log( '' );
	if ( fail ) {
		console.log( 'SLOT FOLD PICKER SEAM TEST FAILED (' + fail + ' of ' + total + ')' );
		process.exit( 1 );
	}
	console.log( 'SLOT FOLD PICKER SEAM TEST PASSED (' + total + ' assertions)' );
}

main().catch( function ( e ) {
	console.error( e && e.stack ? e.stack : e );
	process.exit( 2 );
} );
