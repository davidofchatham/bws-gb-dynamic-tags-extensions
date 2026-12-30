/**
 * Standalone harness for the tagSpecificControls filter CHAIN — specifically, that the
 * plugin's invisible per-tag controls all still fire when they stack on ONE element.
 *
 * WHY THIS EXISTS. GB fires `generateblocks.editor.tagSpecificControls` once per option
 * and keys each control element by its option name. Two of our filters run at priority 20
 * and each anchors on `element.key`:
 *
 *   serialization-order-normalizer.js  → the tag's FIRST option
 *   slot-fold-migrate.js               → the first `bws-slot-fold` option
 *
 * Those anchors COINCIDE on real tags. Measured against live registration (1.17.0),
 * `{{join}}` and the six `try_` templates with no leading options — text, content, title,
 * permalink, email, phone — all have a folded slot as their FIRST option, so both filters
 * target the same element. When two filters wrap one element, the outer wrapper IS what
 * the next filter inspects, so a wrapper built with `createElement(Fragment, null, ...)`
 * nulls the key and every later anchor silently misses.
 *
 * That is not hypothetical: it shipped. The normalizer's keyless wrap switched mount
 * migration off for exactly those seven tags while leaving `try_image` /
 * `try_datetime_single` / `try_datetime_range` working (they lead with `as`, so the
 * anchors differ) — which is why the failure read as flaky rather than broken, and why it
 * survived review. A rule stated in two file comments is a rule two files can drift from;
 * this asserts it once, against the shipping files, for every anchor combination that
 * actually occurs.
 *
 * A SECOND, INDEPENDENT PROPERTY of the same chain (#68): the option-group boxes join by
 * CSS on ADJACENT SIBLINGS, so each grouped option's `.bws-optgroup` div has to BE what the
 * modal column receives. A key and a DOM node are independent — `createElement('div', {key:
 * element.key}, element)` satisfies the anchor rule above exactly and, from a filter behind
 * the group wrapper, nests the box a level down and silently flattens every panel. So the
 * §option grouping block asserts the rendered result too, not only that the key survived.
 * `control-order-test.php` §1 owns the registration-order half of the same invariant.
 *
 * WHAT THIS DOES NOT COVER: React batching, GB's real element tree, or whether a migration
 * produces the right VALUE (fold-migration-test.php §M7 owns that). This is reachability.
 *
 * NO as+size ENTRY, deliberately: the as+size fold has no mount migrator and cannot have
 * one. `size` is a GB-reserved key, destructured into GB-private `imageSize` state before
 * `extraTagParams` exists, so no control can read or clear it (docs/gb-constraints.md
 * §Reserved keys are destructured into GB-private state). It is Tag-Converter-only by
 * construction, not by omission.
 *
 * Run:  node tools/test/editor-filter-chain-test.js   (exit 0 = pass, 1 = fail)
 *
 * @package BWS_Dynamic_Tags
 */

'use strict';

const fs = require( 'fs' );
const path = require( 'path' );
const vm = require( 'vm' );

const root = path.resolve( __dirname, '../..' );

let pass = 0;
let fail = 0;

function check( label, ok, detail ) {
	if ( ok ) {
		pass++;
		console.log( '  ok   ' + label );
		return;
	}
	fail++;
	console.log( '  FAIL ' + label );
	if ( detail !== undefined ) {
		console.log( '       ' + detail );
	}
}

// ── A stub wp surface that models the two things the bug turned on ──────────
// 1. addFilter honours PRIORITY, ties broken by registration order (= enqueue order).
// 2. createElement(type, props, ...children) puts props.key on the element, and a null
//    props leaves key undefined — exactly what a keyless Fragment wrap does.
const filters = [];
let effects = [];
let refHook = function ( initial ) { return { current: initial }; };

global.window = {};
global.wp = {
	hooks: {
		addFilter: function ( name, ns, fn, priority ) {
			filters.push( { name: name, ns: ns, fn: fn, priority: priority === undefined ? 10 : priority, seq: filters.length } );
		}
	},
	element: {
		Fragment: 'Fragment',
		createElement: function ( type, props ) {
			const children = Array.prototype.slice.call( arguments, 2 );
			return {
				type: type,
				key: ( props && props.key !== undefined ) ? props.key : undefined,
				props: props || {},
				children: children
			};
		},
		// Effects are queued and flushed once per sweep, so a control that never renders
		// never runs its effect — which is the reachability question.
		useEffect: function ( fn ) { effects.push( fn ); },
		useState: function ( initial ) { return [ initial, function () {} ]; },
		// A fresh ref per call: nothing here re-renders one component instance, except the
		// `use` read section, which swaps in a persistent one for exactly that.
		useRef: function ( initial ) { return refHook( initial ); },
		cloneElement: function ( element, props ) {
			return Object.assign( {}, element, { props: Object.assign( {}, element.props, props ) } );
		}
	},
	i18n: { __: function ( s ) { return s; }, sprintf: function ( s, a ) { return String( s ).replace( '%s', a ); } },
	// Identity stubs — the components are never rendered here, only referenced as
	// element types. The slot-fold control and the src-chain control both bail out
	// when wp.components is absent, so omitting these silently loads nothing.
	components: { SelectControl: {}, TextControl: {}, Button: {}, ComboboxControl: {}, Flex: {}, FlexItem: {} }
};
global.window.wp = global.wp;

function load( relative ) {
	const file = path.join( root, relative );
	vm.runInThisContext( fs.readFileSync( file, 'utf8' ), { filename: file } );
}

// Enqueue order — which is what breaks the priority-20 tie, and therefore which filter
// wraps first. The grammar comes first because slot-fold-migrate.js hard-depends on it
// and the normalizer decodes slot keys through it.
load( 'assets/js/slot-fold-grammar.js' );
load( 'assets/js/serialization-order-normalizer.js' );
load( 'assets/js/slot-fold-migrate.js' );
// The option-group wrapper runs at priority 30, BEHIND both anchored filters — so it is
// the one most exposed to the keyless-wrap failure and the one whose own wrap is
// currently load-bearing for nobody. That is exactly the shape the mechanism sweep at
// the bottom exists for.
load( 'assets/js/option-group.js' );

check(
	'all three invisible controls loaded and registered at the same priority',
	3 === filters.filter( f => 20 === f.priority ).length,
	filters.map( f => f.ns + '@' + f.priority ).join( ', ' )
);

function applyFilters( element, allOptions, context ) {
	return filters
		.filter( f => 'generateblocks.editor.tagSpecificControls' === f.name )
		.sort( ( a, b ) => ( a.priority - b.priority ) || ( a.seq - b.seq ) )
		.reduce( ( el, f ) => f.fn( el, allOptions, context ), element );
}

// Identified by the `key` each component gives its own element — those strings are the
// components' own labels, not this file's invention.
const INVISIBLE = {
	'bws-order-normalizer': 'order normalizer',
	'bws-slot-fold-mount-migrator': 'fold mount migrator',
	'bws-base-src-mount-migrator': 'base src mount migrator'
};

/** Sweep every option through the chain and report which invisible controls ran. */
function renderTag( allOptions ) {
	effects = [];
	const seen = {};
	const context = { state: {}, setState: function () {} };

	Object.keys( allOptions ).forEach( function ( name ) {
		const out = applyFilters( { key: name, type: 'control' }, allOptions, context );
		( function walk( node ) {
			if ( ! node || 'object' !== typeof node ) { return; }
			if ( node.props && INVISIBLE[ node.props.key ] ) {
				seen[ node.props.key ] = ( seen[ node.props.key ] || 0 ) + 1;
			}
			( node.children || [] ).forEach( walk );
		}( out ) );
	} );

	effects.forEach( fn => fn() );
	return seen;
}

// ── The anchor combinations that actually occur (live registration, 1.17.0) ──
const FOLD = { type: 'bws-slot-fold', fold: { max: 5, combining: false, perSlotUse: true, flatAxes: [ 'src', 'ref', 'srcTermIn', 'use', 'key' ] } };
const ASSIZE = { type: 'bws-as-size' };
const PLAIN = { type: 'text' };
const CHAIN = { type: 'bws-src-chain', fold: { flatAxes: [ 'ref', 'srcTermIn' ] } };

const CASES = [
	{
		// The shipped-bug shape. try_text / try_content / try_title / try_permalink /
		// try_email / try_phone all look like this.
		label: 'try_text — first option IS the first folded slot (both filters share one anchor)',
		options: { A: FOLD, B: FOLD, fallback: PLAIN },
		expect: [ 'bws-order-normalizer', 'bws-slot-fold-mount-migrator' ]
	},
	{
		label: 'join — same shared anchor, with tag-level options trailing it',
		options: { A: FOLD, B: FOLD, mode: PLAIN, valueSep: PLAIN, format: PLAIN },
		expect: [ 'bws-order-normalizer', 'bws-slot-fold-mount-migrator' ]
	},
	{
		// The shape that kept working through the bug, which is why it read as flaky.
		label: 'try_image — leads with `as`, so the two anchors are DISTINCT elements',
		options: { as: ASSIZE, A: FOLD, B: FOLD, fallback: PLAIN },
		expect: [ 'bws-order-normalizer', 'bws-slot-fold-mount-migrator' ]
	},
	{
		// A BASE tag: the normalizer's anchor (the tag's FIRST option) and the base-src
		// migrator's anchor (the `bws-src-chain` option) are THE SAME ELEMENT. That is
		// the shipped-bug shape again, one depth down — a keyless wrap here switches the
		// other filter off silently.
		label: 'text — the chain control IS the first option, so two filters share one anchor',
		options: { src: CHAIN, use: PLAIN, key: PLAIN, limit: PLAIN, fallback: PLAIN },
		expect: [ 'bws-order-normalizer', 'bws-base-src-mount-migrator' ]
	},
	{
		// The shape where they are DISTINCT — datetime leads with `format`.
		label: 'datetime_single — leads with `format`, so the two anchors differ',
		options: { format: PLAIN, src: CHAIN, key: PLAIN, fallback: PLAIN },
		expect: [ 'bws-order-normalizer', 'bws-base-src-mount-migrator' ]
	},
	{
		label: 'image — no folded slots and no chain control, so only the normalizer fires',
		options: { src: PLAIN, use: PLAIN, key: PLAIN, as: ASSIZE, fallback: PLAIN },
		expect: [ 'bws-order-normalizer' ]
	},
	{
		label: 'a GB core tag (no bws- types) — the normalizer gate holds, nothing fires',
		options: { source: PLAIN, key: PLAIN },
		expect: []
	}
];

console.log( '\nfilter-chain reachability\n' );

CASES.forEach( function ( c ) {
	const seen = renderTag( c.options );
	c.expect.forEach( function ( key ) {
		check(
			c.label + ' → ' + INVISIBLE[ key ] + ' fires',
			1 === seen[ key ],
			'fired ' + ( seen[ key ] || 0 ) + ' time(s)'
		);
	} );
	Object.keys( INVISIBLE ).forEach( function ( key ) {
		if ( -1 === c.expect.indexOf( key ) ) {
			check(
				c.label + ' → ' + INVISIBLE[ key ] + ' stays out',
				undefined === seen[ key ],
				'fired ' + ( seen[ key ] || 0 ) + ' time(s)'
			);
		}
	} );
} );

// The MECHANISM, asserted directly rather than only through its symptom.
//
// Every wrapper this plugin adds must carry the wrapped element's key forward, or the next
// anchor in the chain cannot find it. Asserting it directly matters because the
// reachability cases above only catch a keyless wrap where some OTHER filter happens to
// anchor on the same element today: the fold migrator's own wrap is currently load-bearing
// for nobody, so a keyless regression there would sail through them. It stops being
// harmless the moment a third filter anchors on a folded slot — which is exactly how this
// bug arrived the first time. So: sweep EVERY anchor, not just the contested one.
console.log( '' );
const MECHANISM_OPTIONS = {
	as: ASSIZE,
	A: FOLD,
	B: FOLD,
	// Grouped, so the option-group wrapper is in the sweep rather than skipped by it.
	src: Object.assign( { _group: 'source', _group_lead: true }, CHAIN ),
	limit: { type: 'number', _group: 'source' },
	fallback: PLAIN
};
Object.keys( MECHANISM_OPTIONS ).forEach( function ( name ) {
	const wrapped = applyFilters( { key: name, type: 'control' }, MECHANISM_OPTIONS, { state: {}, setState: function () {} } );
	check(
		'`' + name + '` still carries its option key after every wrap',
		name === wrapped.key,
		'key = ' + JSON.stringify( wrapped.key )
	);
} );

// ── The list-mode reveal, across both source spellings (FW-63) ──────────────
//
// `limit` and `sep` are revealed by a show_if_any that named the two TOKENS which
// used to be the only fanning spellings (`srcTermIn` not empty, `src` = `ref`).
// Chain wire is neither, so both controls vanished the moment a source was spelled
// as a chain. That read as the right outcome while chain wire had no limit of its
// own; it is wrong now that chain wire defaults to unlimited and a migrated tag
// carries an explicit `limit:1` — a control that does not render cannot be cleared.
//
// The predicate is loaded from the shipping file and driven through the real filter
// chain, because a visibility rule is a property of the CHAIN (a filter ahead of it
// that nulls an anchor switches it off) rather than of the predicate alone.
console.log( '\nlist-mode reveal — flat and chain spellings answer alike\n' );

// Enqueue order: the conditional gate depends on the `use` read twin (FW-142).
load( 'assets/js/use-read-control.js' );
load( 'assets/js/editor-conditional-options.js' );

// `srcTermIn` is STORED WIRE with no control of its own since 1.20.0 (FW-67), so it
// is absent from the options map while a legacy tag still carries the key in state —
// which is exactly the shape the FLAT srcTermIn row below drives.
const LIST_OPTIONS = {
	src:       PLAIN,
	ref:       PLAIN,
	limit:     { type: 'number', show_if_any: { srcTermIn: 'not_empty', src: [ 'ref', 'chain_fans' ] } },
	sep:       { type: 'text', show_if_any: { srcTermIn: 'not_empty', src: [ 'ref', 'chain_fans' ] } },
	key:       PLAIN
};

function limitVisible( state ) {
	return null !== applyFilters( { key: 'limit', type: 'number' }, LIST_OPTIONS, { state: state, setState: function () {} } );
}

[
	// [ label, state, expected visible ]
	[ 'bare tag — nothing fans', {}, false ],
	[ 'src:current — nothing fans', { src: 'current' }, false ],
	[ 'src:site — nothing fans', { src: 'site' }, false ],
	[ 'FLAT src:ref', { src: 'ref', ref: 'office' }, true ],
	[ 'FLAT srcTermIn', { srcTermIn: 'department' }, true ],
	[ 'CHAIN src:refs,office', { src: 'refs,office' }, true ],
	[ 'CHAIN src:terms,department', { src: 'terms,department' }, true ],
	[ 'CHAIN src:refs,office;terms,department', { src: 'refs,office;terms,department' }, true ],
	// A bare fanning slug IS a one-hop chain, and a site ROOT that then hops fans.
	[ 'CHAIN src:refs (argless one-hop)', { src: 'refs' }, true ],
	[ 'CHAIN src:site;refs,partner', { src: 'site;refs,partner' }, true ],
	// A registry-source root is root-only: no hop, no list mode. This is the row
	// that catches a predicate widened to "anything unrecognised".
	[ 'a registry source root does NOT fan', { src: 'related_post' }, false ]
].forEach( function ( row ) {
	const shown = limitVisible( row[ 1 ] );
	check(
		'`limit` ' + ( row[ 2 ] ? 'shows' : 'hides' ) + ' — ' + row[ 0 ],
		shown === row[ 2 ],
		'state = ' + JSON.stringify( row[ 1 ] )
	);
} );

// ── `disable_if` grays a control out and keeps it in place ───────────────────
//
// A control that was visible from the start but has no effect under another setting is
// disabled, not hidden. Same condition syntax as show_if; ANY passing condition disables.
// Shapes are the registered Date/Time ones (datetime-tags.php).
console.log( '\ndisable_if — disabled, never removed\n' );
const DISABLE_OPTIONS = {
	as:              PLAIN,
	format:          PLAIN,
	timeSep:         { type: 'text', disable_if: { as: 'in:date,time', format: 'not_empty' } },
	showCurrentYear: { type: 'checkbox', disable_if: { as: 'time' } },
	showMidnight:    { type: 'checkbox', disable_if: { as: 'date' } },
	hiddenToo:       { type: 'text', show_if: { as: 'not:date' }, disable_if: { as: 'date' } }
};
function disableState( name, state ) {
	const el = applyFilters( { key: name, type: 'text', props: {} }, DISABLE_OPTIONS, { state: state, setState: function () {} } );
	return null === el ? 'hidden' : ( el.props && el.props.disabled ? 'disabled' : 'enabled' );
}
[
	// [ option, label, state, expected ]
	[ 'showCurrentYear', 'bare tag', {}, 'enabled' ],
	[ 'showCurrentYear', 'Date Only', { as: 'date' }, 'enabled' ],
	[ 'showCurrentYear', 'Time Only', { as: 'time' }, 'disabled' ],
	[ 'showMidnight', 'bare tag', {}, 'enabled' ],
	[ 'showMidnight', 'Time Only', { as: 'time' }, 'enabled' ],
	[ 'showMidnight', 'Date Only', { as: 'date' }, 'disabled' ],
	[ 'timeSep', 'bare tag', {}, 'enabled' ],
	[ 'timeSep', 'Date Only', { as: 'date' }, 'disabled' ],
	[ 'timeSep', 'Time Only', { as: 'time' }, 'disabled' ],
	[ 'timeSep', 'the second reason alone: a Format is set', { format: 'F j' }, 'disabled' ],
	[ 'timeSep', 'both reasons', { as: 'time', format: 'g:i A' }, 'disabled' ],
	[ 'hiddenToo', 'show_if hides it before disable_if is asked', { as: 'date' }, 'hidden' ],
	[ 'hiddenToo', 'neither condition applies', { as: 'time' }, 'enabled' ]
].forEach( function ( row ) {
	check( row[ 0 ] + ' (' + row[ 1 ] + ') → ' + row[ 3 ], disableState( row[ 0 ], row[ 2 ] ) === row[ 3 ], 'state = ' + JSON.stringify( row[ 2 ] ) );
} );

// Disabling never clears the key: the filter neither writes state nor reads it back out.
( function () {
	const stored  = { as: 'time', showCurrentYear: true };
	let   written = 0;
	const el = applyFilters( { key: 'showCurrentYear', type: 'checkbox', props: { checked: true } }, DISABLE_OPTIONS, { state: stored, setState: function () { written++; } } );
	check( 'a disabled control leaves its stored value alone and shows it checked',
		true === el.props.disabled && true === el.props.checked && 0 === written && true === stored.showCurrentYear,
		'disabled=' + el.props.disabled + ' checked=' + el.props.checked + ' setState calls=' + written );
}() );
check( 'a disabled control keeps its option key',
	'showMidnight' === applyFilters( { key: 'showMidnight', type: 'checkbox', props: {} }, DISABLE_OPTIONS, { state: { as: 'date' }, setState: function () {} } ).key,
	'key survives cloneElement' );

// ── The Range Separator shows once a read has an end ─────────────────────────
//
// `{{datetime}}` is a range when `key` / `use` spell two or more reads; `try_datetime` when any
// slot does. The count is bwsSlotFold.datetimeReads(), the twin of bws_datetime_reads(), so a
// verb read and an empty End entry count exactly as at render. Shapes are the registered ones.
console.log( '\nrangeSep — shows once the reads are a range\n' );
const RANGE_SEP_TAG  = { key: PLAIN, rangeSep: { type: 'text', show_if: { key: 'reads_range' } } };
const RANGE_SEP_TRY  = { A: PLAIN, rangeSep: { type: 'text', show_if: { A: 'slots_range' } } };
function rangeSepShown( options, state ) {
	return null !== applyFilters( { key: 'rangeSep', type: 'text', props: {} }, options, { state: state, setState: function () {} } );
}
[
	// [ label, state, expected ]
	[ 'no reads at all', {}, false ],
	[ 'one field read', { key: 'event_date' }, false ],
	[ 'one read with a time field', { key: 'event_date+start_time' }, false ],
	[ 'a just-added, still empty End entry', { key: 'event_date;' }, true ],
	[ 'two field reads', { key: 'start;end' }, true ],
	[ 'a field and now', { key: 'event_date', use: 'key;now' }, true ],
	[ 'a lone verb read', { use: 'published' }, false ],
	[ 'two verbs', { use: 'now;published' }, true ]
].forEach( function ( row ) {
	check( '{{datetime}} (' + row[ 0 ] + ') → ' + ( row[ 2 ] ? 'shown' : 'hidden' ), rangeSepShown( RANGE_SEP_TAG, row[ 1 ] ) === row[ 2 ], 'state = ' + JSON.stringify( row[ 1 ] ) );
} );
[
	[ 'no slots', {}, false ],
	[ 'slot A reads one field', { A: 'key(event_date)' }, false ],
	[ 'slot A reads a range', { A: 'key(start;end)' }, true ],
	[ 'only a later slot reads a range', { A: 'key(a)', B: 'key(start;end)' }, true ],
	[ 'a slot that carries the previous read', { A: 'key(a)', B: 'use(same)' }, false ],
	[ 'a slot reading a field and now', { A: 'key(event_date);use(key;now)' }, true ],
	[ 'a stale tag-level key is not a slot', { key: 'a;b', A: 'key(a)' }, false ]
].forEach( function ( row ) {
	check( '{{try_datetime}} (' + row[ 0 ] + ') → ' + ( row[ 2 ] ? 'shown' : 'hidden' ), rangeSepShown( RANGE_SEP_TRY, row[ 1 ] ) === row[ 2 ], 'state = ' + JSON.stringify( row[ 1 ] ) );
} );

// Hiding never clears the key: the filter neither writes state nor reads it back out, so a
// Range Separator set before the End Date/Time was removed is still in the tag.
( function () {
	[ [ RANGE_SEP_TAG, { key: 'event_date', rangeSep: ' to ' } ], [ RANGE_SEP_TRY, { A: 'key(event_date)', rangeSep: ' to ' } ] ].forEach( function ( pair, i ) {
		const stored  = pair[ 1 ];
		let   written = 0;
		const el = applyFilters( { key: 'rangeSep', type: 'text', props: {} }, pair[ 0 ], { state: stored, setState: function () { written++; } } );
		check( 'a hidden rangeSep leaves its stored value alone (' + ( i ? 'try_datetime' : '{{datetime}}' ) + ')',
			null === el && 0 === written && ' to ' === stored.rangeSep,
			'element=' + JSON.stringify( el ) + ' setState calls=' + written + ' stored=' + JSON.stringify( stored.rangeSep ) );
	} );
}() );

// ── A media root hides the `use`/`key` group (FW-197, spec 12) ──────────────
//
// The root's item IS the read, so `use` and `key` have nothing to do. The rule asks
// the ROOT of `src`, which a literal compare cannot: `media,57` is chain wire. Shapes
// are the registered `{{image}}` ones (base-tags.php).
console.log( '\nmedia root — use/key hidden under it\n' );
const MEDIA_HIDE = 'not_chain_root:media';
const IMAGE_OPTIONS = {
	src: PLAIN,
	use: { type: 'select', show_if: { srcTermIn: 'empty', src: MEDIA_HIDE } },
	key: { type: 'text', show_if: { use: 'not:featured', src: MEDIA_HIDE } }
};
function imageVisible( name, state ) {
	return null !== applyFilters( { key: name, type: 'text' }, IMAGE_OPTIONS, { state: state, setState: function () {} } );
}
[
	[ 'bare tag', {}, true ],
	[ 'src:current', { src: 'current' }, true ],
	[ 'src:site', { src: 'site' }, true ],
	[ 'src:post,12', { src: 'post,12' }, true ],
	[ 'src:post,12;refs,x (a media-looking arg is not the root)', { src: 'post,12;refs,media' }, true ],
	[ 'src:media,57', { src: 'media,57' }, false ],
	[ 'src:media (picked, no item yet: bare token)', { src: 'media' }, false ],
	[ 'src:media,57 beats a stale use:key', { src: 'media,57', use: 'key', key: 'x' }, false ]
].forEach( function ( row ) {
	check( 'use ' + ( row[ 2 ] ? 'shows' : 'hides' ) + ' — ' + row[ 0 ], imageVisible( 'use', row[ 1 ] ) === row[ 2 ], 'state = ' + JSON.stringify( row[ 1 ] ) );
	check( 'key ' + ( row[ 2 ] ? 'shows' : 'hides' ) + ' — ' + row[ 0 ], imageVisible( 'key', row[ 1 ] ) === row[ 2 ], 'state = ' + JSON.stringify( row[ 1 ] ) );
} );
check( 'a chain that LEADS with a step has no root, so not_chain_root passes it',
	null !== applyFilters( { key: 'x', type: 'text' }, { src: PLAIN, x: { type: 'text', show_if: { src: MEDIA_HIDE } } }, { state: { src: 'refs,media' }, setState: function () {} } ),
	'refs,media' );

// An ARRAY condition entry is a full condition, not only a literal — which is what
// lets one key carry `[ 'ref', 'chain_fans' ]` at all, since show_if_any is keyed BY
// OPTION and two rules about `src` cannot be two entries. The literal half must keep
// behaving exactly as it did.
check(
	'array conditions still match a plain literal (back-compat)',
	null !== applyFilters(
		{ key: 'sep', type: 'text' },
		{ sep: { type: 'text', show_if_any: { src: [ 'ref', 'site' ] } } },
		{ state: { src: 'site' }, setState: function () {} }
	),
	'literal entry inside an array condition'
);

// A presence flag spelled OFF by hand reads as empty, as it renders (#92): `noLink:false`
// links, so the email Subject it hides must show. Flag keys only — a text option
// holding '0' is a value, and stays non-empty.
console.log( '\npresence-flag OFF spellings read as empty\n' );
const FLAG_OPTIONS = {
	noLink:  PLAIN,
	subject: { type: 'text', show_if: { noLink: 'empty' } },
	sep:     { type: 'text', show_if: { key: 'not_empty' } },
	key:     PLAIN
};
function shows( key, state ) {
	return null !== applyFilters( { key: key, type: 'text' }, FLAG_OPTIONS, { state: state, setState: function () {} } );
}
[
	[ 'noLink absent → Subject shows', 'subject', {}, true ],
	[ 'noLink bare (true) → Subject hides', 'subject', { noLink: true }, false ],
	[ "noLink:'1' → Subject hides", 'subject', { noLink: '1' }, false ],
	[ "noLink:'false' → Subject shows", 'subject', { noLink: 'false' }, true ],
	[ "noLink:'FALSE' → Subject shows", 'subject', { noLink: 'FALSE' }, true ],
	[ "noLink:'0' → Subject shows", 'subject', { noLink: '0' }, true ],
	[ "text key:'0' is NOT a flag → stays non-empty", 'sep', { key: '0' }, true ],
	[ "text key:'false' is NOT a flag → stays non-empty", 'sep', { key: 'false' }, true ]
].forEach( function ( row ) {
	check( row[ 0 ], shows( row[ 1 ], row[ 2 ] ) === row[ 3 ], 'state = ' + JSON.stringify( row[ 2 ] ) );
} );

// ── The base-tag source chain: reading legacy keys, and what a conversion writes ──
//
// TWIN ASSERTIONS. chainFromOptions() is the JS half of bws_fold_chain_from_options(),
// and the renderer reads that rule from PHP while this control writes wire against
// it — so a divergence does not fail loudly, it stores a source the renderer reads
// differently. The rows below mirror §C8 of fold-chain-compile-test.php one for one.
console.log( '\nbase-tag source chain — legacy reading + conversion\n' );

load( 'assets/js/option-nodes.js' );
load( 'assets/js/slot-fold-control.js' );
load( 'assets/js/src-chain-control.js' );

const srcChain = global.window.bwsSrcChain;
check( 'the src-chain control loaded', !! srcChain );

/** Compact a parsed chain to `slug:arg` pairs, for readable expectations. */
function shape( chain ) {
	return chain.map( s => s.slug + ( s.arg ? ':' + s.arg : '' ) ).join( ';' );
}

[
	[ 'bare tag', {}, '' ],
	[ 'src:current', { src: 'current' }, 'current' ],
	[ 'src:site', { src: 'site' }, 'site' ],
	[ 'FLAT src:ref + ref', { src: 'ref', ref: 'office' }, 'refs:office' ],
	[ 'FLAT srcTermIn alone', { srcTermIn: 'department' }, 'terms:department' ],
	[ 'FLAT ref + srcTermIn compound, in that order', { src: 'ref', ref: 'office', srcTermIn: 'department' }, 'refs:office;terms:department' ],
	// An orphan `src:ref` is already dead at render; the incomplete step preserves
	// that rather than inventing a source out of the author's mistake.
	[ 'orphan src:ref (no field) still contributes a step', { src: 'ref' }, 'refs' ],
	// A SITE root never takes the legacy term hop — the pair is hand-edit only and
	// every arm has always let the site read win.
	[ 'src:site + srcTermIn keeps the site read', { src: 'site', srcTermIn: 'department' }, 'site' ],
	[ 'CHAIN wire parses as itself', { src: 'refs,office;terms,department' }, 'refs:office;terms:department' ],
	// Malformed chain wire falls back to the legacy reading (the raw value as a root
	// token), which resolves the ambient entity — never a fabricated hop.
	[ 'malformed chain wire falls back to a root token', { src: 'refs,office;;[' }, 'refs,office;;[' ]
].forEach( function ( row ) {
	check(
		'chainFromOptions — ' + row[ 0 ],
		shape( srcChain.chainFromOptions( row[ 1 ] ) ) === row[ 2 ],
		'got ' + JSON.stringify( shape( srcChain.chainFromOptions( row[ 1 ] ) ) ) + ', want ' + JSON.stringify( row[ 2 ] )
	);
} );

// ── The conversion ──────────────────────────────────────────────────────────
//
// Asserted at the pure function that MAKES the decision, because it is not
// observable in anything this control renders: the author sees a number appear in
// the `limit` field, and a test watching that field would be asserting the limit
// control's behaviour rather than this one's.
const AXES = [ 'ref', 'srcTermIn' ];
const st = srcChain.step;

function convert( state, chain ) {
	return srcChain.convertUpdate( state, 'src', chain, AXES );
}

// {{join}}'s tag source owns no flat key: slot 1's limit, key, and ref stay.
// Red without `owns` in convertUpdate().
const kept = srcChain.convertUpdate( { limit: '3', key: 'x', ref: 'y' }, 'src', [ st( 'refs', 'office' ) ], [], 'current' );
if ( '3' !== kept.limit || 'x' !== kept.key || 'y' !== kept.ref || 'refs,office' !== kept.src ) {
	console.error( 'FAIL a tag source with no flat axes touched slot 1 keys', kept );
	process.exit( 1 );
}

// An old {{join}}'s `src:ref` or `src:same` is slot 1's, in the key the tag source takes,
// so slot 1 is written out before the pick overwrites it.
// Red without that rewrite in convertUpdate().
const pick = ( state ) => srcChain.convertUpdate( state, 'src', [ st( 'refs', 'author' ) ], [], 'current' );
[
	[ { src: 'ref', ref: 'office', key: 'name', '2-key': 'phone' },
		{ src: 'refs,author', A: 'src(current;refs,office,limit[1]);key(name)', '2-key': 'phone' } ],
	// Prints nothing today, so it goes rather than start reading the new source.
	[ { src: 'same', key: 'name', '2-key': 'phone' }, { src: 'refs,author', '2-key': 'phone' } ],
	// A folded slot A wins; the flat keys beside it were already dead.
	[ { src: 'ref', ref: 'office', A: 'key(city)' }, { src: 'refs,author', A: 'key(city)' } ]
].forEach( function ( row ) {
	const got = pick( row[ 0 ] );
	const flat = ( o ) => JSON.stringify( Object.keys( o ).sort().map( ( k ) => [ k, o[ k ] ] ) );
	if ( flat( got ) !== flat( row[ 1 ] ) ) {
		console.error( 'FAIL picking a tag source over flat slot 1', row[ 0 ], got );
		process.exit( 1 );
	}
} );

// THE DEFAULT ROOT round-trip. `src` is _strip_default, so absence IS `current` — the
// control shows that root (otherwise its step select displays "Current Context" while
// holding nothing, which is what made picking it fire no change event and left Add step
// with no step to append to) and convertUpdate writes it back as absence. Both halves
// are asserted, because either alone is a different bug: display without the strip puts
// `src:current` on every tag an author opens, and the strip without the display leaves
// the seed picker exactly as it was.
let rooted = srcChain.convertUpdate( { key: 'name' }, 'src', [ st( 'current' ) ], AXES, 'current' );
check( 'a lone default root is stored as ABSENCE', undefined === rooted.src, JSON.stringify( rooted.src ) );
check( 'stripping the root leaves the rest of the tag alone', 'name' === rooted.key );
// The step carries the implied limit, which is the conversion rule below — the root is
// what this row is about, so it asserts the whole value rather than pretending the two
// are separable.
rooted = srcChain.convertUpdate( {}, 'src', [ st( 'current' ), st( 'terms', 'department' ) ], AXES, 'current' );
check( 'a default root with a step behind it is written in full', 'current;terms,department,limit(1)' === rooted.src, JSON.stringify( rooted.src ) );
rooted = srcChain.convertUpdate( {}, 'src', [ st( 'site' ) ], AXES, 'current' );
check( 'a NON-default root is written', 'site' === rooted.src, JSON.stringify( rooted.src ) );

// A switch TO a fixed-read root (media) strips `use` and `key`; every other root leaves them,
// and a switch AWAY leaves them absent, which is the tag's normal default (FW-197, spec 13).
const FIXED = [ 'media' ];
const picked = { src: 'current', use: 'key', key: 'hero', as: 'url,full' };
rooted = srcChain.convertUpdate( picked, 'src', [ st( 'media', '57' ) ], AXES, 'current', FIXED );
check( 'switching TO media strips use and key', JSON.stringify( [ 'use' in rooted, 'key' in rooted ] ), '[false,false]' );
check( '...keeps the rest of the tag and writes the root', [ rooted.src, rooted.as ].join( '|' ), 'media,57|url,full' );
rooted = srcChain.convertUpdate( picked, 'src', [ st( 'media', null ) ], AXES, 'current', FIXED );
check( 'a root picked before its item is chosen strips too', JSON.stringify( [ 'use' in rooted, 'key' in rooted, rooted.src ] ), '[false,false,"media"]' );
rooted = srcChain.convertUpdate( picked, 'src', [ st( 'post', '12' ) ], AXES, 'current', FIXED );
check( 'any other root leaves use and key alone', [ rooted.use, rooted.key ].join( '|' ), 'key|hero' );
rooted = srcChain.convertUpdate( { src: 'media,57' }, 'src', [ st( 'current' ) ], AXES, 'current', FIXED );
check( 'switching AWAY from media writes no use or key (the normal default)', JSON.stringify( [ 'use' in rooted, 'key' in rooted, 'src' in rooted ] ), '[false,false,false]' );
rooted = srcChain.convertUpdate( picked, 'src', [ st( 'media', '57' ) ], AXES, 'current' );
check( 'a config naming no fixed-read root strips nothing', [ rooted.use, rooted.key ].join( '|' ), 'key|hero' );
// The other half of the round trip: what the control SHOWS for a stored value. Kept
// separate from chainFromOptions(), which is the twin of the PHP reader and must stay
// byte-faithful to it — the default root is a display decision, not a wire one.
[
	[ 'bare tag shows the default root', {}, 'current' ],
	[ 'an explicit root is shown as itself', { src: 'site' }, 'site' ],
	[ 'chain wire is shown as parsed', { src: 'refs,office' }, 'refs:office' ],
	// A legacy term step with no `src` is NOT bare: it already has a chain, so the
	// default root must not be prepended in front of it.
	[ 'a legacy step suppresses the default root', { srcTermIn: 'department' }, 'terms:department' ]
].forEach( function ( row ) {
	check(
		'displayChain — ' + row[ 0 ],
		shape( srcChain.displayChain( row[ 1 ], 'current' ) ) === row[ 2 ],
		'got ' + JSON.stringify( shape( srcChain.displayChain( row[ 1 ], 'current' ) ) ) + ', want ' + JSON.stringify( row[ 2 ] )
	);
} );
check(
	'with no default root registered, display is the faithful reading',
	'' === shape( srcChain.displayChain( {}, '' ) )
);

let out = convert( { src: 'ref', ref: 'office', key: 'name' }, [ st( 'refs', 'office' ) ] );
check( 'conversion deletes the flat siblings it absorbed', undefined === out.ref, JSON.stringify( out.ref ) );
check( 'conversion leaves unrelated options alone', 'name' === out.key );
// THE LOAD-BEARING ROW. Chain wire defaults to unlimited, so a conversion that
// wrote nothing would fan the tag out under the author's hands -- extra values, and the
// extra anchors that come with them, since linking is per item (FW-85). The limit goes ON THE STEP, in the
// row the author is looking at, and no tag-level `limit` is written at all: a `1` beside
// `Posts in Reference/Relational Field: office` says which quantity it bounds.
check( 'conversion writes chain wire, limited on the step', 'refs,office,limit(1)' === out.src, JSON.stringify( out.src ) );
check( 'conversion writes NO tag-level limit', undefined === out.limit, JSON.stringify( out.limit ) );

// An author-stated limit MOVES rather than staying behind: one limit, one place. Leaving
// it at tag level beside a step limit would store one bound in two spellings that mean
// different quantities (whole-list versus per-input).
out = convert( { src: 'ref', ref: 'office', limit: '3' }, [ st( 'refs', 'office' ) ] );
check( 'an author-stated limit moves onto the step', 'refs,office,limit(3)' === out.src, JSON.stringify( out.src ) );
check( 'and does not stay at tag level', undefined === out.limit, JSON.stringify( out.limit ) );

// TWO fanning steps is the shape the mapping exists for, and the third writer has to
// land it exactly where the other two do (`fold-migration-test.php` §M9.3/§M9.5,
// `related-post-src-migration-test.php` §R6). The earlier step is not decoration:
// per-step limits are per-input and multiply, so `3` on the last one alone would give
// three per office rather than the three total the flat spelling meant.
out = convert(
	{ src: 'ref', ref: 'office', srcTermIn: 'department' },
	[ st( 'refs', 'office' ), st( 'terms', 'department' ) ]
);
check( 'an implied limit reaches BOTH fanning steps', 'refs,office,limit(1);terms,department,limit(1)' === out.src, JSON.stringify( out.src ) );
check( 'and the flat term key goes with it', undefined === out.srcTermIn, JSON.stringify( out.srcTermIn ) );

out = convert(
	{ src: 'ref', ref: 'office', srcTermIn: 'department', limit: '3' },
	[ st( 'refs', 'office' ), st( 'terms', 'department' ) ]
);
check( 'an author-stated limit rides the LAST fanning step', 'refs,office,limit(1);terms,department,limit(3)' === out.src, JSON.stringify( out.src ) );
check( 'the tag-level key is consumed, not duplicated', undefined === out.limit, JSON.stringify( out.limit ) );

// A step the author limited in the SAME commit is a stated per-step intent; materializing
// a default on top of it would overwrite a decision with a guess.
out = convert( { src: 'ref', ref: 'office' }, [ st( 'refs', 'office', '2' ) ] );
check( 'a step the author already limited is left alone', 'refs,office,limit(2)' === out.src, JSON.stringify( out.src ) );

out = convert( { src: 'current' }, [ st( 'current' ) ] );
check( 'a root-only chain gets NO limit — there is nothing to bound', undefined === out.limit, JSON.stringify( out.limit ) );

// Re-committing an ALREADY-chain tag is not a conversion, so it must not re-inject
// a limit the author has since cleared.
out = convert( { src: 'refs,office', limit: '' }, [ st( 'refs', 'office' ), st( 'terms', 'department' ) ] );
check( 'editing a chain tag does not re-inject the limit', '' === out.limit, JSON.stringify( out.limit ) );
check( 'the appended hop is written', 'refs,office;terms,department' === out.src, JSON.stringify( out.src ) );

out = convert( { src: 'ref', ref: 'office' }, [] );
check( 'clearing the chain DELETES the key (delete-omit)', undefined === out.src, JSON.stringify( out.src ) );

// A per-step limit round-trips at enclosing level 0 — the base tag's `src:` IS the
// wrapper, so the limit prints one level inside it and comes out in PARENS, matching
// the hand-authored `{{phone src:refs,related_staff,limit(1)}}` the fold matrix
// already pins. A slot's `src(...)` passes 1 and gets brackets; recomputing depth
// locally is what both shipped bugs on this axis did.
out = convert( { src: 'refs,office' }, [ st( 'refs', 'office', 2 ) ] );
check( 'a per-step limit emits at the base tag\'s depth', 'refs,office,limit(2)' === out.src, JSON.stringify( out.src ) );

check(
	'the control mounts for a `bws-src-chain` option',
	null !== applyFilters(
		{ key: 'src', type: 'control' },
		{ src: { type: 'bws-src-chain', fold: { srcRows: [], offer: [], steps: {}, taxonomies: [], flatAxes: AXES } } },
		{ state: { src: 'current' }, setState: function () {} }
	),
	'element returned'
);

// ── Visual grouping (option-group.js) ───────────────────────────────────────
//
// The wrapper is presentation, so most of it is not assertable here. Three things are,
// and all three have bitten: it must not wrap what the conditional gate HID (a box with
// nothing in it), it must not wrap an option the tag did not register (the map is keyed
// by name, and GB core tags have a `key` and a `source` too — which is why the marker
// rides on the option DEFINITION rather than on a name list in JS), and the generated
// CSS must carry a join rule per group (the attribute selector cannot say "same value as
// my sibling", so a missing group name silently means no joining, i.e. N stacked boxes).
console.log( '\noption grouping\n' );

const GROUPED = {
	src:      { type: 'bws-src-chain', fold: { srcRows: [], offer: [], steps: {}, taxonomies: [], flatAxes: [] }, _group: 'source', _group_lead: true },
	limit:    { type: 'number', _group: 'source', show_if_any: { src: [ 'ref', 'chain_fans' ] } },
	use:      { type: 'select', _group: 'field', _group_lead: true },
	// A lead too, and the reason is `{{email}}`/`{{phone}}`/`{{table}}`: the field key is
	// their whole read, with no `use` enum in front of it, so a lone-member opt-out would
	// leave the simplest reads as the only ones with no field group.
	key:      { type: 'bws-field-combo', _group: 'field', _group_lead: true },
	fallback: { type: 'text' }
};

function wrapped( name, state ) {
	return applyFilters( { key: name, type: 'control' }, GROUPED, { state: state || {}, setState: function () {} } );
}

const srcOut = wrapped( 'src' );
check( 'a grouped option is wrapped in a group member', 'div' === srcOut.type, JSON.stringify( srcOut.type ) );
check( 'the member names its group', 'source' === srcOut.props[ 'data-bws-group' ], JSON.stringify( srcOut.props[ 'data-bws-group' ] ) );
check( 'the LEAD member is marked (it stays boxed when alone)', /bws-optgroup--lead/.test( srcOut.props.className ), srcOut.props.className );
// The field key leads its own group — the `{{email}}`/`{{phone}}` shape, where it is the
// only member and the group must still show.
check( 'a lone field key leads its group', /bws-optgroup--lead/.test( wrapped( 'key', { src: 'refs,x' } ).props.className ), wrapped( 'key' ).props.className );
check( 'a non-lead member is not marked', ! /--lead/.test( wrapped( 'limit', { src: 'refs,office' } ).props.className ), wrapped( 'limit', { src: 'refs,office' } ).props.className );
check( 'an ungrouped option is left alone', 'control' === wrapped( 'fallback' ).type );

// `limit` is hidden until the source fans. The gate runs at 10 and returns null; a
// wrapper that boxed it anyway would draw an empty bordered strip on every base tag.
check( 'a HIDDEN option is not wrapped', null === wrapped( 'limit' ), JSON.stringify( wrapped( 'limit' ) ) );
check( 'the same option IS wrapped once revealed', 'div' === wrapped( 'limit', { src: 'refs,office' } ).type );

// An option the tag never registered: no definition, so no marker, so no box —
// the reason grouping is stamped at registration instead of matched by name in JS.
check(
	'an unregistered option name is never wrapped',
	'control' === applyFilters( { key: 'key', type: 'control' }, { source: PLAIN, key: undefined }, { state: {}, setState: function () {} } ).type
);

const css = global.window.bwsOptionGroup.buildCss( [ 'source', 'field' ] );
[ 'source', 'field' ].forEach( function ( name ) {
	const sel = '.bws-optgroup[data-bws-group="' + name + '"]';
	check( '`' + name + '` gets a continuation rule', css.indexOf( sel + '+' + sel ) !== -1 );
	check( '`' + name + '` gets a lone-member opt-out', css.indexOf( ':not(.bws-optgroup--lead)' ) !== -1 );
} );

// ── The box's OTHER half: what the modal COLUMN receives as its child (#68) ──
//
// The joining rules are `sel+sel` and `sel:has(+sel)` — ADJACENT SIBLINGS. GB renders one
// filter return per option as a flat child of the modal column, so a run reads as one box
// only while each member's `.bws-optgroup` div IS that child. §1 of control-order-test.php
// owns the registration-order half (members must register contiguously); this is the
// rendering half, and neither is sufficient alone — contiguous registration draws nothing
// if a later filter nests the member div a level down or emits a second node beside it.
//
// Asserted on the RENDERED result rather than on filter priorities, because a node in the
// wrong place breaks the run however it got there. One wrap shape is FREE and must not
// fail here: anything below priority 30, which lands INSIDE the box — the group wrapper is
// last, so it is outermost, and a div nested within it is invisible to the sibling
// selectors. What breaks the run is a wrap ABOVE 30, which is why the mutation that proves
// this assertion is a PRIORITY change and not only a `Fragment`→`div` one (header note).
//
// CONSERVATIVE, deliberately: a late `Fragment` carrying a null-rendering sibling emits no
// node in React but counts as one here, because nothing static can tell a component that
// renders null from one that does not. It fails, and that is the intended reading — the
// group wrapper running last is the property, and a wrap behind it has an unbroken place
// to go.
//
// MUTATIONS RUN (serialization-order-normalizer.js, 2026-08-07). Only the third is the
// defect; the first is the one #68 named, and it is not:
//   1. `Fragment` → `'div'`, priority 20  → PASSED 99/99. The wrap lands INSIDE the box.
//   2. `Fragment` kept, priority 20 → 40  → FAILED (2 nodes + the tripwire), the
//      conservative case above.
//   3. `Fragment` → `'div'`, priority 40  → FAILED on `src` — the box is no longer the
//      column's child, which is the shape that would ship.
console.log( '' );

/** Flatten Fragments away — the nodes GB's flex column would actually receive. */
function renderedNodes( node ) {
	if ( ! node || 'object' !== typeof node ) {
		return [];
	}
	if ( wp.element.Fragment === node.type ) {
		return ( node.children || [] ).reduce( function ( acc, child ) {
			return acc.concat( renderedNodes( child ) );
		}, [] );
	}
	return [ node ];
}

function isMemberBox( node ) {
	return !! node && 'div' === node.type &&
		/(^|\s)bws-optgroup(\s|$)/.test( String( node.props.className || '' ) );
}

[
	// `src` is the contested one: it is the tag's FIRST option, so the priority-20
	// normalizer wraps it before the group wrapper ever sees it, and it is a
	// `bws-src-chain`, so the base-src mount migrator anchors on that same element.
	// (No grouped option carries the FOLD migrator's wrap: it anchors on the first
	// `bws-slot-fold` option and slot keys are not in the group map.)
	[ 'src', {} ],
	[ 'use', {} ],
	[ 'key', {} ],
	// Revealed, so the conditional gate at 10 passes it through instead of nulling it.
	[ 'limit', { src: 'refs,office' } ]
].forEach( function ( row ) {
	const nodes = renderedNodes( wrapped( row[ 0 ], row[ 1 ] ) );
	check(
		'`' + row[ 0 ] + '` reaches the column as exactly one node',
		1 === nodes.length,
		nodes.length + ' node(s): ' + nodes.map( n => 'function' === typeof n.type ? ( n.type.name || 'component' ) : String( n.type ) ).join( ', ' )
	);
	check(
		'`' + row[ 0 ] + '` — and that node IS the member box',
		isMemberBox( nodes[ 0 ] ),
		JSON.stringify( nodes[ 0 ] ? { type: nodes[ 0 ].type, className: nodes[ 0 ].props.className } : null )
	);
} );

// The same rule stated where a NEW filter trips it. The rows above catch a late element
// wrap for the option shapes this file fixtures; a filter that wraps only shapes it does
// not fixture would slip past them, and every such wrap has to run after 30 to do damage.
const groupReg = filters.filter( f => 'bws/option-group' === f.ns )[ 0 ];
check(
	'the group wrapper is still the LAST filter on the hook',
	!! groupReg && filters
		.filter( f => 'generateblocks.editor.tagSpecificControls' === f.name && f !== groupReg )
		.every( f => f.priority < groupReg.priority ),
	filters.filter( f => 'generateblocks.editor.tagSpecificControls' === f.name )
		.map( f => f.ns + '@' + f.priority ).join( ', ' )
);

// ── takes_first_usable suppresses the Limit results control (ADR 0007) ──────
//
// ONE renderer serves both surfaces — the base tag's chain control and every folded
// slot render steps through bwsSlotFoldRepeater.chainSteps — so the suppression is
// asserted once, against the shared component, on both values of the capability.
// The PHP half (which tags carry the flag on which surface) is control-order-test.php
// §8; this half is that the flag, once on the config, actually removes the control.
console.log( '\ntakes_first_usable — Limit results suppression (ADR 0007)\n' );

const repeaterX = global.window.bwsSlotFoldRepeater;

/** Depth-first: does the element tree contain a control labelled `label`? */
function treeHasLabel( nodes, label ) {
	return ( Array.isArray( nodes ) ? nodes : [ nodes ] ).some( function walk( n ) {
		if ( ! n || 'object' !== typeof n ) {
			return false;
		}
		if ( n.props && n.props.label === label ) {
			return true;
		}
		const kids = ( n.children || [] ).concat( n.props && n.props.children ? [ n.props.children ] : [] );
		return kids.some( function ( k ) {
			return Array.isArray( k ) ? k.some( walk ) : walk( k );
		} );
	} );
}

// The label a `terms` step actually wears since 1.18.0. NOT the generic
// `limitOption.label`: that is the FALLBACK for a slug shipped without a
// limitLabel, and asserting against it made both suppression rows below pass
// while rendering the per-kind label, which is the shape a stale sentinel always
// takes — the string moved, the assertion kept checking the old one, and absence
// is what a suppression row is looking for anyway.
const LIMIT_LABEL = 'Limit Terms Read';
// THROUGH foldConfig, never a hand-built object. foldConfig() returns a FRESH
// object with a named key list, so a config key it does not carry is invisible to
// every consumer regardless of what PHP sent — and a harness that skips it asserts
// a shape the product never passes. takesFirstUsable was dropped there for the
// whole of its first release, suppressing nothing, with these rows green.
function stepsConf( extra ) {
	return repeaterX.foldConfig( { fold: Object.assign( {
		steps: {
			refs:  { label: 'Posts in Reference/Relational Field', arg: 'field', produces: 'post' },
			terms: { label: 'Terms in Taxonomy', limitLabel: LIMIT_LABEL, arg: 'slug', produces: 'term' }
		},
		roots: { site: 'site' },
		retiredSrc: [],
		offer: [ 'refs', 'terms' ],
		taxonomies: [ { value: '', label: 'Select…' }, { value: 'category', label: 'Categories' } ],
		refOption: { label: 'Field' },
		defaultRoot: 'current',
		srcRows: [ { value: 'current', label: 'Current' }, { value: 'refs', label: 'Ref' }, { value: 'terms', label: 'Terms' } ],
		limitOption: { label: 'Limit items read', placeholder: '0 (all)', help: 'Maximum number of results. Leave blank for all.', helpFanning: 'per input' }
	}, extra || {} ) } );
}

function renderSteps( conf ) {
	return repeaterX.chainSteps( {
		conf: conf,
		chain: [ repeaterX.step( 'current' ), repeaterX.step( 'terms', 'category', 2 ) ],
		onChange: function () {},
		sameOnEmpty: false,
		slotNoun: 'tag',
		stepContext: function () {
			return { state: {}, setState: function () {} };
		}
	} );
}

check(
	'a non-collapsing config renders the Limit results control on a fanning step',
	treeHasLabel( renderSteps( stepsConf() ), LIMIT_LABEL )
);
check(
	'takesFirstUsable on the SAME config suppresses it — an explicit conditional, not a vocabulary omission',
	! treeHasLabel( renderSteps( stepsConf( { takesFirstUsable: true } ) ), LIMIT_LABEL )
);
// Everything else about the step survives suppression: the taxonomy picker is the
// nearest sibling and must not go with it.
check(
	'the step\'s other controls survive the suppression',
	treeHasLabel( renderSteps( stepsConf( { takesFirstUsable: true } ) ), 'Taxonomy' )
);

// ── The field note's CONSEQUENCE clause, the flag's second consumer ──────────
//
// takesFirstUsable is read in exactly two places, and nothing pinned this one:
// F14.16 is an eyeball row, and it verified the note's CASES, not the collapsing
// drop. So when the flag stopped arriving, the limit control and this clause both
// reverted silently and the only signal was a screenshot. Two consumers, one flag,
// one normalizer — the second one gets a pin.
//
// Segments arrive on window.bwsFieldEnvelope (the field-discovery envelope), so the
// stub below is the smallest shape fieldNote() will match: one kind, one group, one
// field, whose note carries a plain segment and a `consequence` one.
global.window.bwsFieldEnvelope = {
	post: [ {
		fields: [ {
			name: 'partner_staff',
			note: [
				{ text: 'Bidirectional field with a configured limit of 3.' },
				{ text: 'All entries will be results.', consequence: true }
			]
		} ]
	} ]
};

/** Depth-first: does the tree contain this text anywhere? */
function treeHasText( nodes, text ) {
	return ( Array.isArray( nodes ) ? nodes : [ nodes ] ).some( function walk( n ) {
		if ( 'string' === typeof n ) {
			return -1 !== n.indexOf( text );
		}
		if ( ! n || 'object' !== typeof n ) {
			return false;
		}
		const kids = ( n.children || [] ).concat( n.props && n.props.children ? [ n.props.children ] : [] );
		return kids.some( function ( k ) {
			return Array.isArray( k ) ? k.some( walk ) : walk( k );
		} );
	} );
}

function renderRefsStep( extra ) {
	return repeaterX.chainSteps( {
		conf: stepsConf( extra ),
		chain: [ repeaterX.step( 'current' ), repeaterX.step( 'refs', 'partner_staff', null ) ],
		onChange: function () {},
		sameOnEmpty: false,
		slotNoun: 'tag',
		stepContext: function () {
			return { state: {}, setState: function () {} };
		}
	} );
}

console.log( '\ntakes_first_usable — the field note consequence clause (ADR 0007)\n' );

check(
	'a non-collapsing tag keeps the note consequence clause',
	treeHasText( renderRefsStep(), 'All entries will be results.' )
);
check(
	'a collapsing tag drops the consequence clause and KEEPS the multi-value fact',
	! treeHasText( renderRefsStep( { takesFirstUsable: true } ), 'All entries will be results.' )
		&& treeHasText( renderRefsStep( { takesFirstUsable: true } ), 'Bidirectional field with a configured limit of 3.' )
);

// ── The group-end fanning advisory (bws-fanning-advisory, ADR 0007 pass two) ──
//
// The advisory COMPOSES with the other per-tag controls rather than assuming an
// order: its filter replaces the option's element (key preserved) and nulls it on a
// non-fanning chain, so the group wrapper behind it boxes a real advisory and skips
// an absent one — an element that merely RENDERED null would still leave an empty
// member extending the source box.
console.log( '\ngroup-end fanning advisory (ADR 0007 pass two)\n' );

const advisoryFilter = filters.filter( f => 'bws/fanning-advisory' === f.ns )[ 0 ];
check( 'the advisory filter is registered', !! advisoryFilter );
check(
	'…ahead of the group wrapper, so its null is respected',
	!! advisoryFilter && !! groupReg && advisoryFilter.priority < groupReg.priority,
	advisoryFilter && advisoryFilter.priority
);

const ADV_OPTS = {
	srcFanNote: { type: 'bws-fanning-advisory', help: 'more than one item', _group: 'source' }
};
function advise( state ) {
	return applyFilters( { key: 'srcFanNote', type: 'control' }, ADV_OPTS, { state: state, setState: function () {} } );
}

check( 'a NON-fanning chain shows nothing — no element, no empty group member', null === advise( {} ) );
check( 'a bare root shows nothing', null === advise( { src: 'current' } ) );
// The condition is that the CHAIN fans — not that a field is multi-value, and with no
// field key involved anywhere on the terms shape.
const advFan = advise( { src: 'refs,office' } );
check( 'a fanning chain shows the advisory, boxed into the source group', isMemberBox( advFan ), JSON.stringify( advFan && advFan.type ) );
check( 'a taxonomy-step chain shows it too (no field key involved)', isMemberBox( advise( { src: 'terms,category' } ) ) );
check( 'legacy flat wire counts as its chain (src:ref + ref)', isMemberBox( advise( { src: 'ref', ref: 'office' } ) ) );
// An argless fanning step fans only by carry-over and resolves nothing here.
check( 'an ARGLESS fanning step does not trigger it', null === advise( { src: 'refs' } ) );

// The advisory renders ONCE per chain, however many steps fan.
const advTree = advise( { src: 'refs,office;terms,region' } );
function countAdvisories( n ) {
	if ( ! n || 'object' !== typeof n ) {
		return 0;
	}
	let c = /bws-fanning-advisory/.test( String( ( n.props && n.props.className ) || '' ) ) ? 1 : 0;
	const kids = ( n.children || [] ).concat( ( n.props && n.props.children ) ? [ n.props.children ] : [] );
	kids.forEach( function ( k ) {
		( Array.isArray( k ) ? k : [ k ] ).forEach( function ( kk ) {
			c += countAdvisories( kk );
		} );
	} );
	// The advisory component itself defers rendering; resolve it for the walk.
	if ( 'function' === typeof n.type ) {
		c += countAdvisories( n.type( n.props ) );
	}
	return c;
}
check( 'a chain fanning at TWO steps shows the advisory once', 1 === countAdvisories( advTree ), String( countAdvisories( advTree ) ) );

// ── The `use` read rule's editor twin (FW-142) ──────────────────────────────
//
// TWIN ASSERTIONS against the PHP owner, not a hand-kept expectation list: the rules are
// read from bws_use_read_rules() — the same function that builds the editor inline — and
// every case is answered by bws_use_effective() itself. A divergence would store wire the
// renderer reads differently from what the select displayed.
console.log( '\n`use` read rule — the editor twin (FW-142)\n' );

const USE_CASES = [];
[ 'text', 'content', 'image', 'email', 'phone', 'datetime', 'title', 'permalink' ].forEach( function ( tag ) {
	[
		{},
		{ key: 'foo' },
		{ use: 'key', key: 'foo' },
		{ use: 'title', key: 'foo' },
		{ use: 'excerpt', key: 'foo' },
		{ use: 'featured', key: 'foo' },
		{ use: '', key: 'foo' },
		{ use: '' },
		{ key: '' },
		{ use: 'key' },
		// FW-141 — the fixed read.
		{ fixed: 'Varsity' },
		{ key: 'foo', fixed: 'Bar' },
		{ use: 'title', fixed: 'Bar' },
		{ fixed: '' },
		{ use: 'fixed' },
		// FW-81 — an ordered read list: all-default collapses, anything else stays whole.
		{ use: 'key;key' },
		{ use: 'key;key', key: 'foo' },
		{ use: 'key ; key', key: 'foo' },
		{ use: 'key;now', key: 'foo' },
		{ use: 'now;key', key: 'foo' }
	].forEach( function ( state ) {
		USE_CASES.push( [ tag, state ] );
	} );
} );

const phpUse = JSON.parse( require( 'child_process' ).execFileSync( 'php', [
	'-r',
	"define('ABSPATH', 1); if (!function_exists('__')) { function __($s, $d = null) { return $s; } }" +
	" require '" + path.join( root, 'includes/helpers/registration-helpers.php' ).replace( /\\/g, '/' ) + "';" +
	' $c = json_decode(stream_get_contents(STDIN), true); $a = array();' +
	' foreach ($c as $x) { $a[] = bws_use_effective($x[0], (array) $x[1]); }' +
	" echo json_encode(array('rules' => bws_use_read_rules(), 'answers' => $a));"
], { input: JSON.stringify( USE_CASES ) } ).toString() );

global.window.bwsUseRules = phpUse.rules;
const useRead = global.window.bwsUseRead;

check( 'the read twin loaded', !! useRead );
check(
	'the inline carries the map and the six stripped defaults (non-vacuity)',
	'key' === phpUse.rules.implied.key && 6 === Object.keys( phpUse.rules.defaults ).length,
	JSON.stringify( phpUse.rules )
);

const twinMiss = USE_CASES.filter( function ( c, i ) {
	return useRead.effective( c[ 0 ], c[ 1 ] ) !== phpUse.answers[ i ];
} ).map( function ( c ) {
	return c[ 0 ] + ' ' + JSON.stringify( c[ 1 ] );
} );
check( 'effective() agrees with bws_use_effective() on all ' + USE_CASES.length + ' cases', 0 === twinMiss.length, twinMiss.join( '; ' ) );

// DISPLAY: the select names the stripped-default row with '' (registration blanked it).
[
	[ 'content', { key: 'foo' }, 'key', 'an implied key-mode shows Meta/Option Field' ],
	[ 'content', {}, '', 'a bare {{content}} shows the Post Content row' ],
	[ 'text', { key: 'foo' }, '', 'text key-mode IS its default row' ],
	[ 'text', { use: 'title', key: 'foo' }, 'title', 'an explicit mode shows as itself' ],
	[ 'image', { key: 'foo' }, '', 'image key-mode IS its default row' ]
].forEach( function ( row ) {
	check( 'display — ' + row[ 3 ], row[ 2 ] === useRead.displayValue( row[ 0 ], row[ 1 ] ), JSON.stringify( useRead.displayValue( row[ 0 ], row[ 1 ] ) ) );
} );

// FW-81: an ordered read list is not a mode. Its `key` token is the list's operands, so the
// mount normalize must NOT drop it as stale; an all-default list is redundant and goes.
const listState = { use: 'key;now', key: 'event_date' };
check( 'mount normalize leaves an ordered read list and its key alone', listState === useRead.normalize( 'datetime', listState ), JSON.stringify( useRead.normalize( 'datetime', listState ) ) );
check( 'mount normalize drops an all-default list, keeping the key', JSON.stringify( { key: 'event_date' } ) === JSON.stringify( useRead.normalize( 'datetime', { use: 'key;key', key: 'event_date' } ) ), JSON.stringify( useRead.normalize( 'datetime', { use: 'key;key', key: 'event_date' } ) ) );

// WRITE: picking a mode. Every row asserts the WHOLE next state, so a stale token written
// as '' instead of deleted fails by name.
[
	[ 'content', { key: 'foo' }, 'excerpt', { use: 'excerpt' }, 'content → Post Excerpt deletes the key' ],
	[ 'content', { key: 'foo' }, '', {}, 'content → Post Content (the default row) deletes the key, writes no use' ],
	[ 'content', {}, 'key', { use: 'key' }, 'content → Meta/Option Field with no key yet writes use:key (keyed, pending)' ],
	[ 'content', { use: 'excerpt' }, 'key', { use: 'key' }, 'content excerpt → Meta/Option Field' ],
	[ 'text', { key: 'foo' }, 'title', { use: 'title' }, 'text → Title/Name deletes the key' ],
	[ 'text', { use: 'title' }, '', {}, 'text → Meta/Option Field writes no use:key (short form unchanged)' ],
	[ 'image', { key: 'foo' }, 'featured', { use: 'featured' }, 'image → Featured Image deletes the key' ],
	[ 'image', { use: 'featured' }, '', {}, 'image → Meta/Option Field writes no use:key (short form unchanged)' ],
	[ 'content', { src: 'site', key: 'foo', fallback: 'x' }, 'excerpt', { src: 'site', fallback: 'x', use: 'excerpt' }, 'unrelated options survive a pick' ],
	// FW-141 — the fixed read: its text is deleted when another read is picked, and a key
	// is deleted when it is picked.
	[ 'text', { fixed: 'Varsity' }, 'title', { use: 'title' }, 'text fixed → Title/Name deletes fixed' ],
	[ 'text', { fixed: 'Varsity' }, '', {}, 'text fixed → Meta/Option Field deletes fixed, writes no use' ],
	[ 'text', { key: 'foo' }, 'fixed', { use: 'fixed' }, 'text → Fixed Text deletes the key (fixed, pending)' ],
	// FW-141 04 — email and phone take the same rows.
	[ 'email', { key: 'foo' }, 'fixed', { use: 'fixed' }, 'email → Fixed Email deletes the key (fixed, pending)' ],
	[ 'email', { fixed: 'a@b.co' }, '', {}, 'email fixed → Meta/Option Field deletes fixed, writes no use' ],
	[ 'phone', { key: 'foo' }, 'fixed', { use: 'fixed' }, 'phone → Fixed Phone Number deletes the key (fixed, pending)' ],
	[ 'phone', { fixed: '555-0100' }, '', {}, 'phone fixed → Meta/Option Field deletes fixed, writes no use' ]
].forEach( function ( row ) {
	const next = useRead.pick( row[ 0 ], row[ 1 ], row[ 2 ] );
	check( 'pick — ' + row[ 4 ], JSON.stringify( row[ 3 ] ) === JSON.stringify( next ), JSON.stringify( next ) );
} );

// WRITE: a field token changed by the picker. normalize() is what the effect runs.
[
	[ 'content', { use: 'key', key: 'foo' }, { key: 'foo' }, 'a field picked on use:key drops the now-redundant use' ],
	[ 'content', { use: 'key' }, { use: 'key' }, 'keyed-pending stays (the key was cleared, not the mode)' ],
	[ 'text', { key: 'foo' }, { key: 'foo' }, 'nothing to drop returns the state as is' ],
	// FW-141 — key and fixed never coexist: a stored pair keeps the read it resolves.
	[ 'text', { key: 'foo', fixed: 'Bar' }, { key: 'foo' }, 'a stored key+fixed pair normalizes to the key (map order)' ],
	[ 'text', { use: 'fixed', fixed: 'Varsity' }, { fixed: 'Varsity' }, 'text typed on use:fixed drops the now-redundant use' ],
	[ 'text', { key: '', fixed: 'Varsity' }, { key: '', fixed: 'Varsity' }, 'an empty token is not a pair' ],
	[ 'email', { key: 'foo', fixed: 'a@b.co' }, { key: 'foo' }, 'email: a stored key+fixed pair normalizes to the key' ],
	[ 'phone', { key: 'foo', fixed: '555-0100' }, { key: 'foo' }, 'phone: a stored key+fixed pair normalizes to the key' ]
].forEach( function ( row ) {
	const next = useRead.normalize( row[ 0 ], row[ 1 ] );
	check( 'normalize — ' + row[ 3 ], JSON.stringify( row[ 2 ] ) === JSON.stringify( next ), JSON.stringify( next ) );
} );
const same = { key: 'foo' };
check( 'a no-op normalize returns the SAME object (the updater bails on identity)', same === useRead.normalize( 'content', same ) );

// THE WRAPPER, through the real chain. `use` keeps its key, the clone carries the derived
// value, and its onChange writes through pick().
const CONTENT_OPTS = {
	// A leading option, so the order normalizer's first-option anchor is not `use`.
	src: { type: 'text' },
	use: { type: 'select', readTag: 'content' },
	key: { type: 'bws-field-combo', show_if: { use: 'key' } }
};
const TEXT_OPTS = {
	src: { type: 'text' },
	use: { type: 'select', readTag: 'text' },
	key: { type: 'bws-field-combo', show_if: { use: 'not:title' } }
};
const SELECT = { key: 'use', type: 'SelectControl', props: { value: '', options: [] } };

function renderUse( opts, state, setState ) {
	const out = applyFilters( SELECT, opts, { state: state, setState: setState || function () {} } );
	return { out: out, select: out && 'function' === typeof out.type ? out.type( out.props ) : null };
}

let r = renderUse( CONTENT_OPTS, { key: 'foo' } );
check( 'the wrapped `use` keeps its option key', 'use' === r.out.key, JSON.stringify( r.out.key ) );
check( 'the wrapper hands GB\'s own select through (wrap, not replace)', r.select && 'SelectControl' === r.select.type );
check( 'the select shows the derived value for {{content key:foo}}', r.select && 'key' === r.select.props.value, r.select && r.select.props.value );

let written = null;
r = renderUse( CONTENT_OPTS, { key: 'foo' }, function ( u ) { written = u( { key: 'foo' } ); } );
r.select.props.onChange( 'excerpt' );
check( 'the select\'s onChange writes through the rule (stale key deleted)', JSON.stringify( { use: 'excerpt' } ) === JSON.stringify( written ), JSON.stringify( written ) );

check(
	'a `use` with no readTag is left to GB',
	SELECT === applyFilters( SELECT, { use: { type: 'select' } }, { state: {}, setState: function () {} } )
);

// THE EFFECT: runs on mount (stored redundant wire normalizes, 03) and on a field-token
// change (the picker). Each call records the updater's answer against the state it saw;
// an answer that IS that state is the updater bailing, i.e. nothing written.
const IMAGE_OPTS = {
	src: { type: 'text' },
	use: { type: 'select', readTag: 'image' },
	key: { type: 'bws-field-combo', show_if: { use: 'not:featured' } }
};
const OPTS_BY_TAG = { content: CONTENT_OPTS, text: TEXT_OPTS, image: IMAGE_OPTS };

let calls = [];
function mountUse( tag, state ) {
	effects = [];
	renderUse( OPTS_BY_TAG[ tag ], state, function ( u ) {
		const next = u( state );
		if ( next !== state ) {
			calls.push( next );
		}
	} );
	effects.forEach( fn => fn() );
}
[
	[ 'content', { use: 'key', key: 'foo' }, { key: 'foo' }, '{{content use:key|key:foo}} → {{content key:foo}}' ],
	[ 'content', { use: 'excerpt', key: 'foo' }, { use: 'excerpt' }, 'content: a stale key beside use:excerpt is dropped' ],
	[ 'text', { use: 'title', key: 'foo' }, { use: 'title' }, 'text: a stale key beside use:title is dropped' ],
	[ 'image', { use: 'featured', key: 'foo' }, { use: 'featured' }, 'image: a stale key beside use:featured is dropped' ],
	[ 'text', { use: 'key', key: 'foo' }, { key: 'foo' }, 'hand-typed {{text use:key|key:foo}} → {{text key:foo}}' ],
	[ 'content', { src: 'site', use: 'key', key: 'foo', fallback: 'x' }, { src: 'site', key: 'foo', fallback: 'x' }, 'unrelated options survive the mount write' ]
].forEach( function ( row ) {
	calls = [];
	mountUse( row[ 0 ], row[ 1 ] );
	check(
		'mount — ' + row[ 3 ],
		1 === calls.length && JSON.stringify( row[ 2 ] ) === JSON.stringify( calls[ 0 ] ),
		JSON.stringify( calls )
	);
} );
[
	[ 'content', { use: 'key' }, 'keyed-pending {{content use:key}} is left unchanged' ],
	[ 'content', { key: 'foo' }, 'the short form is left unchanged' ],
	[ 'content', {}, 'a bare {{content}} is left unchanged' ]
].forEach( function ( row ) {
	calls = [];
	mountUse( row[ 0 ], row[ 1 ] );
	check( 'mount — ' + row[ 2 ], 0 === calls.length, JSON.stringify( calls ) );
} );

calls = [];
mountUse( 'content', { use: 'key' } );
mountUse( 'content', { use: 'key', key: 'foo' } );
check(
	'picking a field on {{content use:key}} saves {{content key:foo}}',
	1 === calls.length && JSON.stringify( { key: 'foo' } ) === JSON.stringify( calls[ 0 ] ),
	JSON.stringify( calls )
);

// CONDITIONS on `use` see the effective mode, so the field key survives an implied read.
function keyShown( opts, state ) {
	return null !== applyFilters( { key: 'key', type: 'control' }, opts, { state: state, setState: function () {} } );
}
[
	[ CONTENT_OPTS, { key: 'foo' }, true, 'content: key control visible while key-mode is implied' ],
	[ CONTENT_OPTS, { use: 'key' }, true, 'content: visible on explicit use:key' ],
	[ CONTENT_OPTS, {}, false, 'content: hidden on the Post Content default' ],
	[ CONTENT_OPTS, { use: 'excerpt', key: 'foo' }, false, 'content: hidden when an explicit mode beats a stale key' ],
	[ TEXT_OPTS, {}, true, 'text: visible on the key-mode default' ],
	[ TEXT_OPTS, { use: 'title' }, false, 'text: hidden on Title/Name' ]
].forEach( function ( row ) {
	check( 'condition — ' + row[ 3 ], row[ 2 ] === keyShown( row[ 0 ], row[ 1 ] ) );
} );

// ── {{table}}'s presentation composites ─────────────────────────────────────────────
//
// Three composites own nine option keys. They sit INSIDE the option-group box (priority 30),
// so the contract is the keyed one: a composite keeps its option key through every wrap, and a
// member nulls BEFORE the wrapper (a wrapped null would draw an empty box in the run).
console.log( "{{table}} presentation composites" );

global.window.bwsTableVocab = {};
load( 'assets/js/table-style-grammar.js' );
load( 'assets/js/table-style-control.js' );

const STYLE = { _group: 'style' };
const TABLE_STYLE_OPTIONS = {
	layout: Object.assign( { type: 'bws-table-sizing', _group_lead: true }, STYLE ),
	width: Object.assign( { type: 'bws-table-style-member' }, STYLE ),
	color: Object.assign( { type: 'bws-table-typography' }, STYLE ),
	fontSize: Object.assign( { type: 'bws-table-style-member' }, STYLE ),
	stripe: Object.assign( { type: 'bws-table-stripes' }, STYLE )
};
Object.keys( TABLE_STYLE_OPTIONS ).forEach( function ( name ) {
	const wrapped = applyFilters( { key: name, type: 'control' }, TABLE_STYLE_OPTIONS, { state: {}, setState: function () {} } );
	if ( 'bws-table-style-member' === TABLE_STYLE_OPTIONS[ name ].type ) {
		check( '`' + name + '` (a member) renders nothing, grouped or not', null === wrapped, JSON.stringify( wrapped ) );
		return;
	}
	check( '`' + name + '` (a composite) still carries its option key inside the group box', name === wrapped.key, 'key = ' + JSON.stringify( wrapped.key ) );
} );

// ── An OLD datetime tag's `try_` form: the read control beside the fold ─────────────────
//
// `try_datetime_single` / `try_datetime_range` carry the old tags' `key` read control
// (`legacy` names the family) AND the attempts' fold. Two mount migrators then sit on one
// modal, so each must leave the other's keys alone. The fold's axes are the registered
// `flatAxes` (src, ref, srcTermIn: `key` is tag-level on a datetime template, so it is never a
// slot axis; control-order-test.php pins that registration).
console.log( 'try_datetime_* — the read control and the fold mount migrator' );

global.window.bwsChainKinds = { steps: {}, settles: '', roots: {} };
load( 'assets/js/datetime-read-control.js' );

const TRY_DT_FOLD = { type: 'bws-slot-fold', fold: { max: 5, combining: false, perSlotUse: false, flatAxes: [ 'src', 'ref', 'srcTermIn' ] } };
const DT_KEY_DEF = { type: 'bws-datetime-reads', legacy: 'range', max: 2, reads: [ { value: 'key', label: 'Date/Time Field' } ] };
const TRY_DT_RANGE = {
	A: TRY_DT_FOLD, B: TRY_DT_FOLD,
	key: DT_KEY_DEF,
	startKey: { type: 'bws-field-combo' }, startTimeKey: { type: 'bws-field-combo' },
	endKey: { type: 'bws-field-combo' }, endTimeKey: { type: 'bws-field-combo' },
	as: { type: 'select' }, fallback: PLAIN
};

/** The state an updater leaves, from the migrator element a `key` option carries (or null). */
function datetimeMountResult( options, state ) {
	effects = [];
	const wrapped = applyFilters( { key: 'key', type: 'control' }, options, { state: state, setState: function () {} } );
	const migrator = ( wrapped && wrapped.children || [] ).filter( function ( c ) { return c && c.props && c.props.setState; } )[ 0 ];
	if ( ! migrator ) { return null; }
	let updater = null;
	migrator.type( Object.assign( {}, migrator.props, { setState: function ( fn ) { updater = fn; } } ) );
	effects.forEach( function ( fn ) { fn(); } );
	return updater ? updater( state ) : null;
}

const sortedJson = function ( o ) { return JSON.stringify( Object.keys( o ).sort().map( function ( k ) { return [ k, o[ k ] ]; } ) ); };
const oldTryRange = { A: 'src(post)', B: 'src(site)', startKey: 's', endKey: 'e', endTimeKey: 'et', as: 'date', fallback: 'TBA' };
const migrate = global.window.bwsSlotFoldMigrate;

check( 'try_datetime_range: the fold migrator touches none of the datetime keys',
	null === migrate.migrateSlots( oldTryRange, TRY_DT_FOLD.fold ), JSON.stringify( migrate.migrateSlots( oldTryRange, TRY_DT_FOLD.fold ) ) );
const rewrittenTry = global.window.bwsDatetimeLegacy.rewrite( oldTryRange, 'range' );
check( 'try_datetime_range: the datetime rewrite changes only the datetime keys, never an attempt or another option',
	JSON.stringify( [ rewrittenTry.A, rewrittenTry.B, rewrittenTry.as, rewrittenTry.fallback, rewrittenTry.key, 'startKey' in rewrittenTry, 'endTimeKey' in rewrittenTry ] ) === JSON.stringify( [ 'src(post)', 'src(site)', 'date', 'TBA', 's;e+et', false, false ] ),
	JSON.stringify( rewrittenTry ) );
// A legacy flat slot (`src`) rides the same modal: the fold takes it, the datetime rewrite
// takes its own keys, and either order lands on the same wire.
const flatTry = { src: 'post,5', startKey: 's', endKey: 'e', fallback: 'TBA' };
const foldFirst = ( function () { const f = migrate.migrateSlots( flatTry, TRY_DT_FOLD.fold ); return f && global.window.bwsDatetimeLegacy.rewrite( f, 'range' ); }() );
const dtFirst = ( function () { const d = global.window.bwsDatetimeLegacy.rewrite( flatTry, 'range' ); return d && migrate.migrateSlots( d, TRY_DT_FOLD.fold ); }() );
check( 'try_datetime_range: fold then datetime and datetime then fold land on the same wire (non-vacuous: both changed it)',
	!! foldFirst && !! dtFirst && undefined !== foldFirst.A && sortedJson( foldFirst ) === sortedJson( dtFirst ),
	JSON.stringify( [ foldFirst, dtFirst ] ) );

// Through the real filter chain: the `key` option mounts the datetime migrator, the old
// options are hidden, and the first attempt still carries the fold's own two invisible controls.
const dtMount = datetimeMountResult( TRY_DT_RANGE, oldTryRange );
check( 'try_datetime_range: the datetime mount migrator rewrites the stored old range',
	!! dtMount && 's;e+et' === dtMount.key && 'src(post)' === dtMount.A && ! ( 'startKey' in dtMount ), JSON.stringify( dtMount ) );
check( 'try_datetime_range: ...and is the fixed point (a second pass returns the same object)',
	null === global.window.bwsDatetimeLegacy.rewrite( dtMount, 'range' ), 'rewrote its own output' );
const tryDtSeen = renderTag( TRY_DT_RANGE );
check( 'try_datetime_range: the attempts keep the order normalizer and the fold mount migrator',
	1 === tryDtSeen[ 'bws-order-normalizer' ] && 1 === tryDtSeen[ 'bws-slot-fold-mount-migrator' ], JSON.stringify( tryDtSeen ) );
const dtOld = [ 'startKey', 'startTimeKey', 'endKey', 'endTimeKey' ].map( function ( n ) { return applyFilters( { key: n, type: 'control' }, TRY_DT_RANGE, { state: { key: 's;e' }, setState: function () {} } ); } );
check( 'try_datetime_range: once rewritten the four old controls are hidden', dtOld.every( function ( e ) { return null === e; } ), JSON.stringify( dtOld ) );
const dtHeld = [ 'startKey', 'endKey' ].map( function ( n ) { return applyFilters( { key: n, type: 'control' }, TRY_DT_RANGE, { state: { endKey: 'e' }, setState: function () {} } ); } );
check( 'try_datetime_range: an end-only old range keeps its old controls, with no read control',
	dtHeld.every( function ( e ) { return e && e.key; } ) && null === applyFilters( { key: 'key', type: 'control' }, TRY_DT_RANGE, { state: { endKey: 'e' }, setState: function () {} } ), JSON.stringify( dtHeld ) );

// The single form: `timeKey` is its only other old option, and `sep` is not registered on a
// try_ datetime tag. The same two migrators, the same disjoint keys.
const TRY_DT_SINGLE = {
	A: TRY_DT_FOLD, B: TRY_DT_FOLD,
	key: Object.assign( {}, DT_KEY_DEF, { legacy: 'single', max: 1 } ),
	timeKey: { type: 'bws-field-combo' },
	as: { type: 'select' }, fallback: PLAIN
};
const oldTrySingle = { A: 'src(post)', key: 'a', timeKey: 't', fallback: 'TBA' };
const singleMount = datetimeMountResult( TRY_DT_SINGLE, oldTrySingle );
check( 'try_datetime_single: the mount migrator folds key and timeKey into one read and leaves the attempt and fallback',
	!! singleMount && 'a+t' === singleMount.key && 'src(post)' === singleMount.A && 'TBA' === singleMount.fallback && ! ( 'timeKey' in singleMount ), JSON.stringify( singleMount ) );
check( 'try_datetime_single: the fold migrator leaves the tag-level key alone', null === migrate.migrateSlots( oldTrySingle, TRY_DT_FOLD.fold ), JSON.stringify( migrate.migrateSlots( oldTrySingle, TRY_DT_FOLD.fold ) ) );
check( 'try_datetime_single: once rewritten the old time control is hidden', null === applyFilters( { key: 'timeKey', type: 'control' }, TRY_DT_SINGLE, { state: { key: 'a+t' }, setState: function () {} } ) );
const tryDtSingleSeen = renderTag( TRY_DT_SINGLE );
check( 'try_datetime_single: the attempts keep the order normalizer and the fold mount migrator',
	1 === tryDtSingleSeen[ 'bws-order-normalizer' ] && 1 === tryDtSingleSeen[ 'bws-slot-fold-mount-migrator' ], JSON.stringify( tryDtSingleSeen ) );
console.log( '' );
if ( fail ) {
	console.log( 'FAILED: ' + fail + '/' + ( pass + fail ) );
	process.exit( 1 );
}
console.log( 'PASSED: ' + pass + '/' + pass );
process.exit( 0 );
