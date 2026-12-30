/**
 * Repeater harness for the folded-slot control — cardinality, seeding, and slot
 * REMOVAL WITH COMPACTION. Run: `node tools/test/slot-fold-repeater-test.js`
 * (exits non-zero on failure, house convention).
 *
 * A JS harness in a directory that was 100% PHP: deliberate, because the property
 * under test only exists in JS. Out-of-order slot removal is the one repeater
 * operation the PHP side can NEVER exercise — compaction lives entirely in the
 * control, and the renderer only ever sees wire that has ALREADY been compacted.
 * Porting the cases to PHP would test a reimplementation instead of the shipping
 * logic, which is the opposite of the point.
 *
 * THE PROPERTY: `same` is a POSITIONAL backreference ("carry over from the previous
 * slot"). Sliding a slot down re-points it at a DIFFERENT neighbour, silently
 * changing what the tag resolves to. So compaction must MATERIALIZE a carried
 * axis against the slot being removed BEFORE renumbering. Hop removal carries no
 * such hazard (a hop holds no backreference), which is why the hop pattern could
 * not simply be copied across.
 *
 * CONTAINER-PARAMETERIZED, and that is a correction rather than a nicety: the spike
 * probe asserted `src(same);use(same)` as THE seed shape, which is the SELECTING
 * seed. A combining container seeds `src(same)` with the read UNSET, because
 * choosing a field is the configuration act there. Graduating the single-container
 * assertion would have encoded a try_-only rule as a general invariant.
 *
 * Loads the SHIPPED files (grammar twin, order normalizer, control) against stubbed
 * wp globals and uses the control's own `window.bwsSlotFoldRepeater` export.
 *
 * THE FIELD PICKER IS A STUB HERE, and that bounds what the hand-off rows below prove:
 * the TOKEN leaves this control, spelled as the wire spells it, and nothing about what
 * the picker does with it. `slot-fold-picker-seam-test.js` mounts the real picker against
 * the real control and holds the join — reverting the 1.21.0 `refs` change in
 * `fieldContext()` leaves THIS file green and fails five rows there.
 *
 * @package BWS_Dynamic_Tags
 */

'use strict';

const fs = require( 'fs' );
const path = require( 'path' );
const vm = require( 'vm' );

const root = path.resolve( __dirname, '../..' );

const filters = {};
let hookCell = null;

global.window = {};
global.wp = {
	// Keeps what is registered, for the rows that drive the control's own filter.
	hooks: { addFilter: function ( hook, ns, fn ) { filters[ ns ] = fn; } },
	// Recording createElement — chainSteps is the one export whose subject is the
	// RENDERED tree (which picker exists, what it is showing, whether Add step is
	// reachable), so the stub has to keep what it was handed. Everything else in this
	// harness is pure and never calls it.
	element: {
		createElement: function ( type, props ) {
			return {
				type: type,
				props: props || {},
				children: Array.prototype.slice.call( arguments, 2 )
			};
		},
		Fragment: 'F',
		useEffect: function () {},
		// Stateless unless a row sets `hookCell`, which then holds one hook's value across
		// renders: SlotFoldControl's draft is its only useState.
		useState: function ( init ) {
			const cell = hookCell;
			if ( ! cell ) { return [ init, function () {} ]; }
			if ( ! ( 'v' in cell ) ) { cell.v = init; }
			return [ cell.v, function ( v ) { cell.v = v; } ];
		}
	},
	components: { SelectControl: {}, TextControl: {}, Button: {}, ComboboxControl: {}, Flex: {}, FlexItem: {} },
	i18n: { __: function ( s ) { return s; }, sprintf: function ( f, v ) { return f.replace( '%s', v ); } }
};
global.window.wp = global.wp;

function load( relative ) {
	const file = path.join( root, relative );
	vm.runInThisContext( fs.readFileSync( file, 'utf8' ), { filename: file } );
}

// ENQUEUE ORDER, matching the plugin's own registration — the control declares all three
// of these as script dependencies and will not mount without them, so loading them here
// is modelling the real load rather than propping the harness up. The wrapper is what
// owns the box class names; a fallback copy of them in the control is what this ordering
// replaced, and a harness that skipped the file would have kept that copy alive.
load( 'assets/js/option-group.js' );
load( 'assets/js/serialization-order-normalizer.js' );
load( 'assets/js/slot-fold-grammar.js' );
// The migrate twin owns which legacy sibling keys a container has; the control is a hard
// dependency on it (it will not mount without it), so it loads here too.
load( 'assets/js/slot-fold-migrate.js' );
load( 'assets/js/option-nodes.js' );
// Real, so the focus requests below go through the helper's own `candidates()`; it does nothing
// without a DOM, which is why this harness can click.
load( 'assets/js/focus-after.js' );
load( 'assets/js/slot-fold-control.js' );

const fold = global.window.bwsSlotFold;
const rep = global.window.bwsSlotFoldRepeater;
if ( ! fold || ! rep ) {
	console.error( 'grammar or repeater export missing — control did not load' );
	process.exit( 2 );
}

// Container configs, built through the control's own reader so a config-shape change
// cannot silently bypass the harness. Only the fields the pure repeater logic touches
// are supplied; enums/labels belong to the rendered control, not to these rules.
const SELECTING = rep.foldConfig( { fold: { container: 'try', combining: false, perSlotUse: true, min: 2, max: 5 } } );
const COMBINING = rep.foldConfig( { fold: { container: 'join', combining: true, min: 2, max: 10 } } );
// The other two SELECTING read shapes (a selecting container is not one thing):
//   KEY_ONLY  — per-slot key, no `use` enum          (try_email, try_phone)
//   CHAIN_ONLY— no per-slot read at all              (try_title, try_permalink, try_datetime_*)
// Both carry perSlotUse false, and the seed must follow: `use(same)` names an axis
// neither container has a control for.
const KEY_ONLY = rep.foldConfig( {
	fold: { container: 'try', combining: false, perSlotUse: false, min: 2, max: 5, keyOption: { label: 'Meta/Option Field' } }
} );
const CHAIN_ONLY = rep.foldConfig( { fold: { container: 'try', combining: false, perSlotUse: false, min: 2, max: 5 } } );

let fail = 0;
let total = 0;

function check( label, got, want, extra ) {
	total++;
	const ok = got === want;
	if ( ! ok ) {
		fail++;
	}
	console.log( ( ok ? 'PASS  ' : 'FAIL  ' ) + label );
	if ( extra ) {
		console.log( '        ' + extra );
	}
	if ( ! ok ) {
		console.log( '        want  : ' + want );
		console.log( '        got   : ' + got );
	}
}

/** Render a state map as `1:value | B:value` for readable failures. */
function show( state, conf ) {
	const rows = [];
	for ( let i = 1; i <= conf.max; i++ ) {
		const k = fold.slotKey( i );
		if ( state[ k ] ) {
			rows.push( k + ':' + state[ k ] );
		}
	}
	return rows.join( ' | ' ) || '(none)';
}

// ── Removal + compaction ───────────────────────────────────────────────────
// [ name, conf, beforeState, removeOrdinal, expectedAfter ]
// {{join}} as registered: a tag source and copy-on-select. A `same` with nothing rendered
// before it is cleared here (a table column's reads its row). Red without dropStranded() (the
// cleared cases), carriedFrom()'s rendered test (the skipped slot), boundExpanded() or the
// `named` arm in removeSlotFrom() (the written-out ones), and the mount migrator's `same`
// return (the flat cases).
const JOIN_SOURCED = rep.foldConfig( { fold: {
	container: 'join', combining: true, tagSource: true, defaultRoot: 'inherit',
	flatAxes: [ 'src', 'ref', 'srcTermIn', 'use', 'key', 'limit' ], retiredSrc: [ 'post_term' ], min: 2, max: 10
} } );

check( 'join does not carry by same', rep.carriesOver( 2, JOIN_SOURCED ), false );
check( 'a new join slot starts empty', fold.emitSlot( rep.seedSlot( JOIN_SOURCED ) ), 'use(key)' );
[ 1, 2 ].forEach( function ( n ) {
	check( 'join strips a lone inherit at slot ' + n, rep.stripDefaultRoot( [ rep.step( 'inherit' ) ], n, JOIN_SOURCED ).length, 0 );
	check( 'join writes a lone current at slot ' + n, rep.stripDefaultRoot( [ rep.step( 'current' ) ], n, JOIN_SOURCED ).length, 1 );
} );
const slotWire = ( n, state ) => fold.emitSlot( rep.readSlot( n, state, JOIN_SOURCED ) );
check( 'a same at slot A is cleared', slotWire( 1, { A: 'src(same);key(a)' } ), '' );
check( 'a same behind only a read-less slot is cleared', slotWire( 2, { A: 'src(refs,x)', B: 'src(same);key(b)' } ), '' );
const shown = ( n, state ) => fold.emitSlot( { chain: rep.columnChain( rep.readSlot( n, state, JOIN_SOURCED ).chain, n, state, JOIN_SOURCED ), read: null, opts: {}, extra: [] } );
check( 'a fed same shows the chain it names', shown( 2, { A: 'src(refs,x);key(a)', B: 'src(same);key(b)' } ), 'src(refs,x)' );
check( 'a fed same skips a slot that does not render', shown( 3, { A: 'src(refs,x);key(a)', B: 'src(refs,y)', C: 'src(same);key(c)' } ), 'src(refs,x)' );
check( 'a same naming the tag source shows nothing', shown( 2, { src: 'refs,office', A: 'key(a)', B: 'src(same);key(b)' } ), '' );
check( 'a written-out same still reads one item',
	fold.emitSlot( rep.boundExpanded( { chain: [ rep.step( 'refs', 'x' ) ], read: { kind: 'key', field: 'b' }, opts: {}, extra: [] }, 1, JOIN_SOURCED ) ), 'src(refs,x);limit(1);key(b)' );
check( 'removal writes no same, and a stranded one stays unread',
	show( rep.removeSlotFrom( 3, { A: 'src(refs,x)', B: 'src(same);key(b)', C: 'key(c)' }, 3, JOIN_SOURCED ), JOIN_SOURCED ), 'A:src(refs,x)' );
check( 'removing from flat join wire writes no same',
	show( rep.removeSlotFrom( 3, { key: 'a', '2-key': 'b', '3-key': 'c' }, 3, JOIN_SOURCED ), JOIN_SOURCED ), 'A:key(a) | B:key(b)' );
check( 'a survivor behind a flat relationship keeps its source and its one item',
	show( rep.removeSlotFrom( 3, { src: 'ref', ref: 'x', key: 'a', '2-key': 'b', '3-key': 'c' }, 3, JOIN_SOURCED ), JOIN_SOURCED ), 'A:src(refs,x,limit[1]);key(a) | B:src(refs,x,limit[1]);key(b)' );
check( 'a copied source survives removal unchanged',
	show( rep.removeSlotFrom( 1, { A: 'src(refs,x,limit(2));key(a)', B: 'src(refs,x,limit(2));key(b)' }, 2, JOIN_SOURCED ), JOIN_SOURCED ), 'A:src(refs,x,limit[2]);key(b)' );
check( 'removal keeps the tag source', rep.removeSlotFrom( 1, { src: 'refs,office', A: 'key(a)', B: 'key(b)' }, 2, JOIN_SOURCED ).src, 'refs,office' );
[ 'ref', 'post_term' ].forEach( function ( token ) {
	check( 'removal deletes a flat slot 1 src:' + token, 'src' in rep.removeSlotFrom( 2, { src: token, A: 'key(a)', B: 'key(b)' }, 2, JOIN_SOURCED ), false );
} );
check( 'join leaves a borrowing refs rootless', rep.columnChain( [ rep.step( 'refs' ) ], 2, {}, JOIN_SOURCED )[ 0 ].slug, 'refs' );
const baseSrc = global.window.bwsSlotFoldMigrate.baseSrcState;
const flatJoin = ( state ) => global.window.bwsSlotFoldMigrate.migrateSlots( state, { container: 'join', combining: true, tagSource: true, flatAxes: [ 'src', 'ref', 'srcTermIn', 'use', 'key', 'limit' ], max: 10 } );
check( 'join flat wire that would need a same stays flat for the Migration Tool', flatJoin( { key: 'a', '2-key': 'b' } ), null );
check( 'join flat wire stating every source still folds', flatJoin( { key: 'a', '2-src': 'site', '2-key': 'b' } ).B, 'src(site);key(b)' );
check( 'a combining tag source is never rewritten', baseSrc( { src: 'ref', ref: 'office' }, { flatAxes: [] } ), null );

const CASES = [
	[ 'plain compaction — remove middle of 4, no carry-over anywhere', SELECTING,
		{ 'A': 'key(staff_name)', 'B': 'src(refs,office);key(city)', 'C': 'src(refs,region);key(name)', 'D': 'src(post,9999);use(title)' }, 2,
		'A:key(staff_name) | B:src(refs,region);key(name) | C:src(post,9999);use(title)' ],

	[ 'MATERIALIZE src — successor carried the removed slot\'s source', SELECTING,
		{ 'A': 'key(staff_name)', 'B': 'src(refs,office);key(city)', 'C': 'src(same);key(region_name)' }, 2,
		'A:key(staff_name) | B:src(refs,office);key(region_name)' ],

	[ 'MATERIALIZE read — successor carried the removed slot\'s read', SELECTING,
		{ 'A': 'key(staff_name)', 'B': 'src(refs,office);key(city)', 'C': 'src(refs,region);use(same)' }, 2,
		'A:key(staff_name) | B:src(refs,region);key(city)' ],

	[ 'PROMOTION — an all-carry-over slot 2 promoted to position 1 drops its illegal `same`', SELECTING,
		{ 'A': 'src(refs,office);key(city)', 'B': 'src(same);use(same)' }, 1,
		'A:src(refs,office);key(city)' ],

	[ 'no successor — removing the last slot needs no materialization', SELECTING,
		{ 'A': 'key(staff_name)', 'B': 'src(refs,office);key(city)', 'C': 'src(refs,region);key(name)' }, 3,
		'A:key(staff_name) | B:src(refs,office);key(city)' ],

	[ 'multi-hop materialization — the WHOLE chain carries, not just hop 1', SELECTING,
		{ 'A': 'key(a)', 'B': 'src(refs,office;refs,region);key(city)', 'C': 'src(same);key(zip)' }, 2,
		'A:key(a) | B:src(refs,office;refs,region);key(zip)' ],

	[ 'chained carry over — only the IMMEDIATE successor referenced the removed slot', SELECTING,
		{ 'A': 'key(a)', 'B': 'src(refs,office);key(b)', 'C': 'src(same);key(c)', 'D': 'src(same);key(d)' }, 2,
		'A:key(a) | B:src(refs,office);key(c) | C:src(same);key(d)' ],

	// Remove is live on every slot once 2+ are visible. The floor still holds: one
	// value survives and the second slot renders empty.
	[ 'AT THE FLOOR — remove slot 1 of 2; survivor compacts into position 1', SELECTING,
		{ 'A': 'key(a)', 'B': 'src(refs,office);key(b)' }, 1,
		'A:src(refs,office);key(b)' ],

	[ 'AT THE FLOOR — remove slot 2 of 2; slot 1 untouched', SELECTING,
		{ 'A': 'key(a)', 'B': 'src(refs,office);key(b)' }, 2,
		'A:key(a)' ],

	// A per-slot option that is NOT an axis must survive compaction untouched. The
	// spike's struct had only chain+read, so a table column's `header` had nothing to
	// be dropped from; under the shipped grammar it does.
	[ 'compaction preserves non-axis slot options (header, type, link)', COMBINING,
		{ 'A': 'header(Name);title', 'B': 'header(City);src(refs,office);key(city)', 'C': 'header(Zip);src(same);key(zip);linkTo(permalink)' }, 2,
		'A:header(Name);title | B:header(Zip);src(refs,office);limit(1);key(zip);linkTo(permalink)' ],

	// The position-1 strip is a SEPARATE guard from materialization, and only these
	// two cases isolate it: materialization normally REPLACES the successor's `same`
	// with a real value, so a residual carry over reaches position 1 only when the
	// REMOVED slot was itself carrying over (a hand-edited slot 1). Position 1 has no
	// predecessor, so `same` there is illegal and must drop to a plain unset axis.
	[ 'POSITION-1 STRIP (src) — removed slot was itself carrying over', SELECTING,
		{ 'A': 'src(same);key(a)', 'B': 'src(same);key(b)' }, 1,
		'A:key(b)' ],

	[ 'POSITION-1 STRIP (read) — removed slot carried its read', SELECTING,
		{ 'A': 'src(refs,x);use(same)', 'B': 'src(refs,y);use(same)' }, 1,
		'A:src(refs,y)' ],

	// Combining materialization: the successor's carried SOURCE still carries, and
	// its unset read stays unset (there is no read to carry over in a combining slot).
	[ 'COMBINING — materialize src; an unset read stays unset', COMBINING,
		{ 'A': 'key(a)', 'B': 'src(refs,office);key(b)', 'C': 'src(same)' }, 2,
		'A:key(a) | B:src(refs,office);limit(1)' ],

	// FW-141 02: `fixed(…)` is a concrete read, not a `same` backreference, so compaction
	// must carry it verbatim across a renumbering — the same "plain compaction" shape as
	// the first case above, with a fixed read standing where an analog `use` did.
	[ 'FIXED READ — carried verbatim through compaction, untouched by same-materialization', SELECTING,
		{ 'A': 'key(staff_name)', 'B': 'src(refs,office);key(city)', 'C': 'src(refs,region);fixed(Team HQ)' }, 2,
		'A:key(staff_name) | B:src(refs,region);fixed(Team HQ)' ],

	// FW-141 03: a try_text attempt reading `use(same)` behind a removed fixed attempt
	// inherits the fixed read AND its text, not an empty fixed read.
	[ 'FIXED READ — `use(same)` materializes the removed attempt\'s fixed text', SELECTING,
		{ 'A': 'key(staff_name)', 'B': 'fixed(Team HQ)', 'C': 'src(refs,office);use(same)' }, 2,
		'A:key(staff_name) | B:src(refs,office);fixed(Team HQ)' ],
];

CASES.forEach( function ( c ) {
	const [ name, conf, before, n, want ] = c;
	const count = rep.slotCount( before, conf );
	const got = show( rep.removeSlotFrom( n, before, count, conf ), conf );
	check( name, got, want, 'before: ' + show( before, conf ) + '   (remove slot ' + n + ')' );
} );

// {{join}}'s format names slots by letter, so removal rewrites its tokens (#216). What the
// result renders is slot-removal-test.php's; these hold the text the author sees. Red without
// the moveFormatTokens() call, except three that expect no change and hold its limits: the last
// slot (red if the removed token is deleted), try_ (red without the container test), and a tag
// with no format (red without the `upd.format` test).
const ABC = { 'A': 'key(a)', 'B': 'key(b)', 'C': 'key(c)' };
[
	[ 'a middle slot: its token takes the first unused letter', COMBINING, ABC, 2, '%A - %B (%C)', '%A - %C (%B)' ],
	[ 'the last slot: its token stays, now unused', COMBINING, ABC, 3, '%A - %B (%C)', '%A - %B (%C)' ],
	[ 'a letter no slot holds stays put', COMBINING, ABC, 1, '%A %B %E', '%C %A %E' ],
	[ 'an empty slot A keeps its letter', COMBINING, { 'B': 'key(b)', 'C': 'key(c)' }, 2, '%A %B %C', '%A %C %B' ],
	[ 'number tokens become letters, so `%20` cannot turn into slot 10', COMBINING, ABC, 1, '%20 %3 %10', '%A0 %B %J' ],
	[ '`%%` escapes and letters past the maximum are text', COMBINING, ABC, 2, '50%%B %%%B %K %C', '50%%B %%%C %K %B' ],
	[ 'a try_ tag\'s format is a date format, never tokens', SELECTING, ABC, 2, '%A %B', '%A %B' ],
].forEach( function ( c ) {
	const before = Object.assign( { format: c[ 4 ] }, c[ 2 ] );
	check( 'removal, format, ' + c[ 0 ], rep.removeSlotFrom( c[ 3 ], before, rep.slotCount( before, c[ 1 ] ), c[ 1 ] ).format, c[ 5 ],
		'before: ' + c[ 4 ] + '   (remove slot ' + c[ 3 ] + ')' );
} );
check( 'removal, format, a tag without one gains none',
	String( 'format' in rep.removeSlotFrom( 2, ABC, 3, COMBINING ) ), 'false' );
// Add writes the ordinal after the last slot, so the slot it adds takes the removed one's token.
check( 'removal, format, the next slot added takes the removed slot\'s token',
	'%' + fold.slotKey( rep.slotCount( rep.removeSlotFrom( 2, ABC, 3, COMBINING ), COMBINING ) + 1 ),
	rep.removeSlotFrom( 2, Object.assign( { format: '%B' }, ABC ), 3, COMBINING ).format );

// A `same` successor keeps the bound it read, which the spelled-out chain would not.
[
	[ 'selecting: the carried limit travels with the source', SELECTING,
		{ 'A': 'src(refs,office);key(a);limit(3)', 'B': 'src(same);key(b)' },
		'A:src(refs,office);limit(3);key(b)' ],
	[ 'combining: a bare `same` read one value, and still does', COMBINING,
		{ 'A': 'src(refs,office);key(a)', 'B': 'src(same);key(b)' },
		'A:src(refs,office);limit(1);key(b)' ],
	[ 'a step limit travels on its step, so nothing is added', SELECTING,
		{ 'A': 'src(refs,office,limit[2]);key(a)', 'B': 'src(same);key(b)' },
		'A:src(refs,office,limit[2]);key(b)' ],
	[ 'combining: a step limit is lowered to the one value read', COMBINING,
		{ 'A': 'src(refs,office,limit[2]);key(a)', 'B': 'src(same);key(b)' },
		'A:src(refs,office,limit[1]);key(b)' ],
	[ 'selecting: a smaller own limit lowers the step', SELECTING,
		{ 'A': 'src(refs,office,limit[2]);key(a)', 'B': 'src(same);key(b);limit(1)' },
		'A:src(refs,office,limit[1]);limit(1);key(b)' ],
	[ 'selecting: a larger own limit leaves the step cap alone', SELECTING,
		{ 'A': 'src(refs,office,limit[2]);key(a)', 'B': 'src(same);key(b);limit(5)' },
		'A:src(refs,office,limit[2]);limit(5);key(b)' ],
	[ 'a single source takes no limit', SELECTING,
		{ 'A': 'src(post,9999);key(a)', 'B': 'src(same);key(b)' },
		'A:src(post,9999);key(b)' ],
].forEach( function ( c ) {
	const got = show( rep.removeSlotFrom( 1, c[ 2 ], rep.slotCount( c[ 2 ], c[ 1 ] ), c[ 1 ] ), c[ 1 ] );
	check( 'removal limit, ' + c[ 0 ], got, c[ 3 ], 'before: ' + show( c[ 2 ], c[ 1 ] ) );
} );
check(
	'removal limit, a removed `same` hands its own limit to a `same` successor',
	show( rep.removeSlotFrom( 2, { 'A': 'src(refs,office);key(a)', 'B': 'src(same);key(b);limit(2)', 'C': 'src(same);key(c)' }, 3, SELECTING ), SELECTING ),
	'A:src(refs,office);key(a) | B:src(same);limit(2);key(c)'
);
check(
	'removal, a later argless `refs` takes the field the removed slot lent it',
	show( rep.removeSlotFrom( 2, { 'A': 'src(refs,r1);key(a)', 'B': 'src(refs,r2);key(b)', 'C': 'src(refs);key(c)' }, 3, SELECTING ), SELECTING ),
	'A:src(refs,r1);key(a) | B:src(refs,r2);key(c)'
);
check(
	'removal, combining: the lent field keeps the one value the argless step read',
	show( rep.removeSlotFrom( 2, { 'A': 'src(refs,r1);key(a)', 'B': 'src(refs,r2);key(b)', 'C': 'src(refs);key(c)' }, 3, COMBINING ), COMBINING ),
	'A:src(refs,r1);key(a) | B:src(refs,r2);limit(1);key(c)'
);

// A slot render skips hands nothing on, so the `same` behind it reads past it.
[
	[ 'a skipped removed slot rewrites nothing', 2,
		{ 'A': 'key(a)', 'B': 'src(post,2000)', 'C': 'src(same);key(c)' },
		'A:key(a) | B:src(same);key(c)' ],
	[ 'skipped slots after the removal are rewritten up to the first that renders', 2,
		{ 'A': 'key(a)', 'B': 'src(post,2000);key(b)', 'C': 'src(same)', 'D': 'src(same);key(d)' },
		'A:key(a) | B:src(post,2000) | C:src(post,2000);key(d)' ],
	[ 'a skipped slot 1 still hands its source to a `same` that lands there', 1,
		{ 'A': 'src(post,2000)', 'B': 'src(same);key(b)' },
		'A:src(post,2000);key(b)' ],
].forEach( function ( c ) {
	const got = show( rep.removeSlotFrom( c[ 1 ], c[ 2 ], rep.slotCount( c[ 2 ], COMBINING ), COMBINING ), COMBINING );
	check( 'removal, ' + c[ 0 ], got, c[ 3 ], 'before: ' + show( c[ 2 ], COMBINING ) );
} );

[
	[ 'a skipped slot 1 hands its source to the `same` slot only, never further', SELECTING, 1,
		{ 'A': 'src(refs);key(k1)', 'B': 'src(same)', 'C': 'src(post,3)' },
		'A:src(refs);key(k1) | B:src(post,3)' ],
	// try_ renders an unwired slot A, so a `same` behind it renders too. Slot A itself keeps its
	// place (#211): it is the first attempt, written or not.
	[ 'a try_ `same` behind an unwired slot A renders, so it hands on its read', SELECTING, 2,
		{ 'B': 'src(same);key(k2)', 'C': 'use(same)' },
		'B:key(k2)' ],
	[ 'a try_ unwired slot A keeps its place when B is removed', SELECTING, 2,
		{ 'B': 'key(k2)', 'C': 'key(k3)' },
		'B:key(k3)' ],
	[ 'a try_ unwired slot A keeps its place when C is removed', SELECTING, 3,
		{ 'B': 'key(k2)', 'C': 'key(k3)' },
		'B:key(k2)' ],
	[ 'a try_ `src(same)` landing at B still names the unwired slot A', SELECTING, 2,
		{ 'B': 'src(same);key(k2)', 'C': 'src(same);use(same)' },
		'B:src(same);key(k2)' ],
	[ 'a try_ `use(same)` landing at B still names the unwired slot A', SELECTING, 2,
		{ 'B': 'src(post,2000)', 'C': 'use(same)' },
		'B:use(same)' ],
	[ 'removing an unwired try_ slot A closes up', SELECTING, 1,
		{ 'B': 'key(k2)', 'C': 'key(k3)' },
		'A:key(k2) | B:key(k3)' ],
	// Nothing is left to land at position 1 in a combining container either (#215): an unwired
	// slot A there renders nothing, but a `same` behind it still names it.
	[ 'combining: an unwired slot A keeps its place when B is removed', COMBINING, 2,
		{ 'B': 'key(k2)', 'C': 'key(k3)' },
		'B:key(k3)' ],
	[ 'combining: a `use(same)` behind an unwired slot A keeps reading it', COMBINING, 2,
		{ 'B': 'use(same)', 'C': 'use(same)' },
		'B:use(same)' ],
	[ 'combining: a `same` behind an unwired slot A stays skipped', COMBINING, 2,
		{ 'B': 'src(post,2000)', 'C': 'src(same);key(k3)' },
		'B:src(same);key(k3)' ],
	[ 'removing an unwired try_ slot A hands a `same` behind a skipped slot the current post', SELECTING, 1,
		{ 'B': 'src(refs)', 'C': 'src(same)' },
		'A:src(refs) | B:src(current)' ],
	[ 'combining: a limited argless `refs` step is lowered to the one value read', COMBINING, 2,
		{ 'A': 'src(refs,r1);key(k1)', 'B': 'src(refs,limit[2]);key(k2)', 'C': 'src(same);use(same)' },
		'A:src(refs,r1);key(k1) | B:src(refs,limit[1]);key(k2)' ],
].forEach( function ( c ) {
	const got = show( rep.removeSlotFrom( c[ 2 ], c[ 3 ], rep.slotCount( c[ 3 ], c[ 1 ] ), c[ 1 ] ), c[ 1 ] );
	check( 'removal, ' + c[ 0 ], got, c[ 4 ], 'before: ' + show( c[ 3 ], c[ 1 ] ) );
} );

// ── Seed shape — CONTAINER-DEPENDENT ───────────────────────────────────────
check( 'SELECTING seed = src(same);use(same)', fold.emitSlot( rep.seedSlot( SELECTING ) ), 'src(same);use(same)' );
check( 'COMBINING seed = src(same) with the read UNSET', fold.emitSlot( rep.seedSlot( COMBINING ) ), 'src(same)' );
// Not a third container, a third READ SHAPE: selecting with no `use` axis. An absent
// read already carries over in a selecting container, so the sentinel would only add a
// token naming an axis with no control — and the renderer resolves both the same way.
check( 'KEY-ONLY seed omits the read sentinel', fold.emitSlot( rep.seedSlot( KEY_ONLY ) ), 'src(same)' );
check( 'CHAIN-ONLY seed omits the read sentinel', fold.emitSlot( rep.seedSlot( CHAIN_ONLY ) ), 'src(same)' );

// Compaction is read-shape blind — it materializes whatever axes the wire holds. A
// key-only successor carrying over its key must still carry it across a removal.
check(
	'KEY-ONLY compaction materializes a carried key',
	show( rep.removeSlotFrom( 2, { 'A': 'key(a)', 'B': 'src(refs,office);key(b)', 'C': 'src(same)' }, 3, KEY_ONLY ), KEY_ONLY ),
	'A:key(a) | B:src(refs,office);key(b)'
);
check(
	'SELECTING compaction keeps `use(same)` behind a removed attempt that states no read',
	show( rep.removeSlotFrom( 2, { 'A': 'key(a)', 'B': 'src(post,2000)', 'C': 'use(same)' }, 3, SELECTING ), SELECTING ),
	'A:key(a) | B:use(same)'
);
check(
	'CHAIN-ONLY compaction materializes the chain with no read to carry',
	show( rep.removeSlotFrom( 2, { 'A': 'src(post,9999)', 'B': 'src(refs,office)', 'C': 'src(same)' }, 3, CHAIN_ONLY ), CHAIN_ONLY ),
	'A:src(post,9999) | B:src(refs,office)'
);

// ── Cardinality — content-derived, in EITHER wire era ──────────────────────
check( 'cardinality floors at the container minimum', rep.slotCount( {}, SELECTING ), 2 );
check( 'cardinality counts the highest folded value', rep.slotCount( { 'A': 'key(a)', 'D': 'src(same);use(same)' }, SELECTING ), 4 );
check( 'cardinality counts an UNMIGRATED legacy slot', rep.slotCount( { 'key': 'a', '3-src': 'ref', '3-ref': 'office' }, SELECTING ), 3 );
check( 'cardinality never exceeds the ceiling scan', rep.slotCount( { 'E': 'key(a)' }, SELECTING ), 5 );
// A template whose flat wire predates its per-slot `use` (try_email / try_phone, FW-141 05)
// reads a legacy `3-key` as the key read it was; the live rule would discard it. The era
// fact is its own config key, defaulting to the live shape.
const PRE_USE_ERA = rep.foldConfig( { fold: { container: 'try', combining: false, perSlotUse: true, flatPerSlotUse: false, min: 2, max: 5 } } );
check( 'flatPerSlotUse defaults to the live perSlotUse', [ SELECTING.flatPerSlotUse, CHAIN_ONLY.flatPerSlotUse ].join(), 'true,false' );
check( 'cardinality counts a legacy slot >=2 key where the flat wire had no `use`', rep.slotCount( { 'key': 'a', '3-key': 'b' }, PRE_USE_ERA ), 3 );
check( 'the same legacy slot is not counted where the flat wire had `use` (FW-51 discard)', rep.slotCount( { 'key': 'a', '3-key': 'b' }, SELECTING ), 2 );

// ── Mount default for an UNCONFIGURED slot — position-aware ────────────────
// Reimplements the control's fallback rule (it lives inside the mounted component
// and cannot be called headlessly), so this pins the RULE: slot 1 unconfigured is
// empty/current; slot ≥2 unconfigured is the container's seed. A blanket empty
// struct on slot 2 is the silent-RESET shape (resolves against ambient context
// instead of carrying over), which the renderer treats as malformed.
function mountDefault( ordinal, conf ) {
	const slot = ordinal >= 2
		? rep.seedSlot( conf )
		: { header: null, type: null, chain: [], read: null, opts: {}, extra: [] };
	return fold.emitSlot( slot ) || '(empty — current, no read)';
}
check( 'unconfigured slot 1 mounts empty (current)', mountDefault( 1, SELECTING ), '(empty — current, no read)' );
check( 'unconfigured slot 2 mounts as the selecting seed', mountDefault( 2, SELECTING ), 'src(same);use(same)' );
check( 'unconfigured slot 2 mounts as the combining seed', mountDefault( 2, COMBINING ), 'src(same)' );

// ── Hop removal (the control's writeChainAt delete branch) ─────────────────
// Also a rule-mirror rather than an import, for the same reason. Worth pinning
// because the inline "Remove step" button made the 1-step case reachable at all:
// the old enum row was suppressed at that length, so emptying a chain by hop
// removal could not previously happen.
function removeHop( chainStr, idx, ordinal ) {
	const parsed = fold.parseSlot( 'src(' + chainStr + ')', 'try' );
	const next = parsed.chain.slice();
	next.splice( idx, 1 );
	if ( ordinal >= 2 && ! next.length ) {
		next.push( { slug: 'same', arg: null, limit: null, extra: [] } );
	}
	parsed.chain = next;
	return fold.emitSlot( parsed ) || '(empty chain — slot 1 falls to current)';
}
const HOP_CASES = [
	[ 'remove hop 1 of 2 keeps hop 2', 'refs,office;refs,region', 0, 1, 'src(refs,region)' ],
	[ 'remove hop 2 of 2 keeps hop 1', 'refs,office;refs,region', 1, 1, 'src(refs,office)' ],
	[ 'remove middle hop of 3', 'post,9999;refs,a;refs,b', 1, 1, 'src(post,9999;refs,b)' ],
	[ 'empty a 1-step chain on slot 1 — legitimately unset (current)', 'refs,office', 0, 1, '(empty chain — slot 1 falls to current)' ],
	[ 'empty a 1-step chain on slot ≥2 — MUST fall back to explicit carry over', 'refs,office', 0, 2, 'src(same)' ],
	[ 'hop removal preserves a per-step limit on the survivor', 'refs,a;terms,category,limit[3]', 0, 1, 'src(terms,category,limit[3])' ],
];
HOP_CASES.forEach( function ( c ) {
	check( 'hop: ' + c[ 0 ], removeHop( c[ 1 ], c[ 2 ], c[ 3 ] ), c[ 4 ],
		c[ 1 ] + '  remove idx ' + c[ 2 ] + ' (slot ' + c[ 3 ] + ')' );
} );

// ── Advisory is DESCRIPTIVE — it must never gate ───────────────────────────
// inferIntent is the residue of a cut intent radio that also drove axis visibility.
// These rows pin that it is a pure read of the wire: every cell, plus the
// all-carry-over case that must report "unset" rather than a variation.
const INTENT = [
	[ 'src(refs,office);use(same)', 'context' ],
	[ 'src(same);key(x)', 'field' ],
	[ 'src(refs,office);key(x)', 'both' ],
	[ 'src(same);use(same)', '' ],
	[ '', '' ],
];
INTENT.forEach( function ( c ) {
	const parsed = fold.parseSlot( c[ 0 ], 'try' );
	check( 'advisory cell for "' + ( c[ 0 ] || '(empty)' ) + '"', rep.inferIntent( parsed ), c[ 1 ] );
} );

// ── Touch-migration surface: the legacy sibling keys a commit clears ───────
// `srcTermIn` and `limit` were absent from the spike's list, and leaving either
// behind produces a MIXED wire — the shape a half-applied migration makes, which
// the renderer must flag rather than merge.
//
// The surface is CONTAINER-DERIVED (`flatAxes`, from PHP), and the reason is a bug
// this harness now pins: on a try_ template a bare `limit` is the TAG-level limit for
// every slot, and on the read-less shapes a bare `use`/`key` is a TAG-level option
// too. A control that listed the six axes itself deleted them on first touch, and
// the mapper folded them into slot 1 as that slot's own read.
const cleared = rep.legacyKeys( 2, COMBINING ).sort().join( ',' );
check( 'legacy sibling keys cover all six when nothing is tag-level', cleared, '2-key,2-limit,2-ref,2-src,2-srcTermIn,2-use' );
const slot1Cleared = rep.legacyKeys( 1, COMBINING ).sort().join( ',' );
check( 'slot 1 legacy keys are UNPREFIXED', slot1Cleared, 'key,limit,ref,src,srcTermIn,use' );

const TRY_TEXT = rep.foldConfig( {
	fold: {
		container: 'try', combining: false, perSlotUse: true, min: 2, max: 5,
		flatAxes: [ 'src', 'ref', 'srcTermIn', 'use', 'key' ]
	}
} );
check(
	'a try_ template\'s TAG-level limit is not a slot key',
	rep.legacyKeys( 1, TRY_TEXT ).join( ',' ),
	'src,ref,srcTermIn,use,key'
);

const TRY_DATETIME = rep.foldConfig( {
	fold: {
		container: 'try', combining: false, perSlotUse: false, min: 2, max: 5,
		flatAxes: [ 'src', 'ref', 'srcTermIn' ]
	}
} );
check(
	'a read-less template\'s TAG-level key/use/limit are not slot keys',
	rep.legacyKeys( 1, TRY_DATETIME ).join( ',' ),
	'src,ref,srcTermIn'
);
// The read consequence, which is the half a delete-list alone would not fix: slot 1 of
// a read-less try_ tag carrying a TAG-level `key` must mount as a chain-only slot, NOT
// with that key folded in as its read.
check(
	'a tag-level key does not become slot 1\'s read',
	fold.emitSlot( rep.readSlot( 1, { key: 'event_date', src: 'site' }, TRY_DATETIME ) ),
	'src(site)'
);
check(
	'the same wire on a per-slot-read container DOES fold the key',
	fold.emitSlot( rep.readSlot( 1, { key: 'event_date', src: 'site' }, TRY_TEXT ) ),
	'src(site);key(event_date)'
);

// ── stepArg — which ARG a step slug consumes, off the vocabulary record ──────
//
// Covered because its predecessor was NOT: `argKind` returned a hand-typed
// `'taxonomy'` (a third spelling of a slug the config already names twice) until
// 1.17.0, and stubbing it to return '' left the whole suite green — the rendered step
// controls it drives are React code no harness reaches. These cases are the mutation
// guard: every answer must come off `steps[slug].arg` (the compiler seam's own value,
// shipped on the record), so a step added on the PHP side needs no edit here, and a
// re-typed local string fails.
// The `steps` record here mirrors what bws_fold_wire_vocabulary() ships. It is INPUT,
// not an expectation: the cases assert that every answer is derived from whatever
// record arrives, never that the record holds these pairs.
const HOPS = rep.foldConfig( {
	fold: {
		container: 'join', combining: true, min: 2, max: 10,
		steps: {
			refs: { label: 'Posts in Reference/Relational Field', arg: 'field' },
			terms: { label: 'Terms in Taxonomy', arg: 'slug' },
			rows: { label: 'Rows in Repeater Field', arg: 'field' }
		}
	}
} );
check( 'stepArg: refs consumes a field', rep.stepArg( HOPS, 'refs' ), 'field' );
check( 'stepArg: terms consumes a taxonomy slug', rep.stepArg( HOPS, 'terms' ), 'slug' );
// refs and rows CONSUME THE SAME ARG — that equality is what lets a slug switch
// between them keep the field (asserted on the rendered picker below).
check( 'stepArg: rows consumes a field too', rep.stepArg( HOPS, 'rows' ), 'field' );
// A ROOT slug and an unknown one both take no arg, and the '' is load-bearing: it
// gates the Add-step row.
check( 'stepArg: an entity root takes no arg', rep.stepArg( HOPS, 'current' ), '' );
check( 'stepArg: an unknown slug takes no arg', rep.stepArg( HOPS, 'sideways' ), '' );
// The retired engine spellings are NOT wire slugs and have no record — a caller
// passing one mixed the vocabularies, and it must not answer a kind.
check( 'stepArg: a retired engine spelling is not a wire slug', rep.stepArg( HOPS, 'srcTermIn' ), '' );
// Derived means DEPENDENT: with no vocabulary on the option definition, no step takes
// an arg and every step renders bare. Same posture as `flatAxes` in the migrate twin —
// an absent record is a REGISTRATION bug, not a shape to tolerate — and asserted so
// the dependency is visible rather than discovered in the editor.
const NO_MAP = rep.foldConfig( { fold: { container: 'join', combining: true, min: 2, max: 10 } } );
check( 'stepArg: an absent vocabulary yields no arg at all (registration bug)', rep.stepArg( NO_MAP, 'refs' ), '' );

// ── An absent chain DISPLAYS the root it spells ─────────────────────────────
// A SelectControl whose value matches no row paints its FIRST row while believing
// nothing is selected, so the row on screen cannot be picked (selecting the displayed
// value fires no change) and, with no step in hand, `+ Add step` never appears. That
// shipped twice — once on the base-tag control, once here — which is why the display
// rule now lives in chainSteps, where both callers reach it.
//
// The assertions are on the RENDERED tree because that is where the bug was: the value
// and the enum were each individually correct.

// The RAW fold literal, kept as its own const — CHAIN_CONF below is what
// rep.foldConfig() RETURNS (its fields live at the TOP LEVEL: `.offer`, `.steps`,
// `.roots`, never `.fold`), so a fixture wanting "the same config with one row
// overridden" has to re-derive from THIS literal, never from `CHAIN_CONF.fold`
// (undefined — the bug PIN_CONF shipped with once, caught by #1's own review: it
// silently dropped `offer`/`steps`/`roots`, which is why an unfilled pinned root's
// "Add step" gap did not fail here the first time this section was written).
const CHAIN_FOLD = {
	container: 'try',
	combining: false,
	perSlotUse: true,
	min: 2,
	max: 5,
	// The slot twin's `ref` row respelled to the wire slug, exactly as
	// bws_build_fold_slot_options() ships it since #70 — the picker's value IS the
	// stored step's slug, so no translation stands between the row and the wire.
	srcRows: [
		{ value: 'current', label: 'Current' },
		{ value: 'refs', label: 'Posts in Reference/Relational Field' }
	],
	srcRowsWithSame: [
		{ value: 'same', label: 'Same as Previous Source' },
		{ value: 'current', label: 'Current' }
	],
	// Shaped exactly as bws_fold_wire_vocabulary() ships it: one record per WIRE
	// slug — label declared once, `arg` from the compiler seam, `accepts` from the
	// engine's own refusal list, `produces` the step's output kind — plus the per-
	// container ordered OFFER and the parse-time root kinds (BWS_FOLD_PARSE_TIME_ROOT_KINDS
	// owns which roots have one; this fixture declares only `site`, and PIN_CONF below
	// declares the two pinning roots).
	steps: {
		refs: { label: 'Posts in Reference/Relational Field', arg: 'field', accepts: [ 'post', 'term', 'user', 'meta_row', 'site' ], produces: 'post' },
		terms: { label: 'Terms in Taxonomy', arg: 'slug', accepts: [ 'post' ], produces: 'term' },
		rows: { label: 'Rows in Repeater Field', arg: 'field', accepts: [ 'post', 'term', 'user', 'meta_row', 'site' ], produces: 'meta_row' }
	},
	offer: [ 'terms', 'refs', 'rows' ],
	roots: { site: 'site' },
	// The `rows` step's ARG picker, shipped since 1.21.0 wherever the step is offered
	// (bws_fold_rows_picker_def). Without it the control paints a field combo with no
	// label at all, which is the failure the offer made reachable.
	rowsOption: { label: 'Repeater Field Key', placeholder: 'team_members', typeDefault: 'repeater' },
	defaultRoot: 'current',
	// Shaped exactly as bws_fold_wire_vocabulary() ships it (#95). Supplied as DATA
	// because that is the property: the control authors none of these strings, and the
	// only thing it decides is WHICH help a given step gets.
	limitOption: {
		label: 'Limit results',
		placeholder: '0 (all)',
		help: 'Maximum number of results. Leave blank for all.',
		helpFanning: 'Maximum number of results for each previous-step result. Leave blank for all.'
	}
};
const CHAIN_CONF = rep.foldConfig( { fold: CHAIN_FOLD } );

// ── Removal keeps what it cannot read, and joins a `same` that steps on ──
// Run against CHAIN_CONF because the join trims by the step kinds it carries.
[
	[ 'UNREADABLE survivor after the removed slot is kept verbatim, renumbered',
		{ 'A': 'key(a)', 'B': 'src(refs,office);key(b)', 'C': 'key(x' }, 2,
		'A:key(a) | B:key(x' ],
	[ 'UNREADABLE survivor before the removed slot is kept verbatim',
		{ 'A': 'key(x', 'B': 'key(b)', 'C': 'key(c)' }, 3,
		'A:key(x | B:key(b)' ],
	[ '`same` followed by a step takes the removed slot\'s chain in front of its own steps',
		{ 'A': 'key(a)', 'B': 'src(refs,office);key(b)', 'C': 'src(same;terms,department);key(c)' }, 2,
		'A:key(a) | B:src(refs,office;terms,department);key(c)' ],
	[ 'the carried tail gives way where the own step cannot run off it (terms after terms)',
		{ 'A': 'key(a)', 'B': 'src(refs,office;terms,region);key(b)', 'C': 'src(same;terms,department);key(c)' }, 2,
		'A:key(a) | B:src(refs,office;terms,department);key(c)' ],
	[ 'a removed chain that itself starts with `same` keeps it: its predecessor is the new one',
		{ 'A': 'src(refs,office);key(a)', 'B': 'src(same;refs,boss);key(b)', 'C': 'src(same;terms,dept);key(c)' }, 2,
		'A:src(refs,office);key(a) | B:src(same;refs,boss;terms,dept);key(c)' ],
	[ 'an UNREADABLE removed slot has no chain to join, so the successor keeps its `same` as written',
		{ 'A': 'key(a)', 'B': 'src(refs,office;key(b)', 'C': 'src(same;terms,department);key(c)' }, 2,
		'A:key(a) | B:src(same;terms,department);key(c)' ]
].forEach( function ( c ) {
	const got = show( rep.removeSlotFrom( c[ 2 ], c[ 1 ], rep.slotCount( c[ 1 ], CHAIN_CONF ), CHAIN_CONF ), CHAIN_CONF );
	check( 'removal, ' + c[ 0 ], got, c[ 3 ], 'before: ' + show( c[ 1 ], CHAIN_CONF ) + '   (remove slot ' + c[ 2 ] + ')' );
} );

/**
 * A picker's rows, whichever way it was handed them: `options`, or <optgroup>/<option>
 * children (each row then carries its optgroup's label as `group`).
 */
function rowsOf( props ) {
	if ( ! props.children ) {
		return props.options || [];
	}
	const out = [];
	( function walk( n, group ) {
		if ( ! n ) { return; }
		if ( Array.isArray( n ) ) { n.forEach( function ( c ) { walk( c, group ); } ); return; }
		if ( 'optgroup' === n.type ) { walk( n.children, n.props.label ); return; }
		if ( 'option' === n.type ) {
			out.push( Object.assign( { value: n.props.value, label: n.children[ 0 ] }, group ? { group: group } : {} ) );
		}
	}( props.children, null ) );
	return out;
}

/**
 * The STEP pickers in a rendered tree, in order.
 *
 * Keyed `src`, which is what distinguishes them from a step's ARG picker — a `terms`
 * step renders a taxonomy SelectControl right beside its own, so a type-only walk
 * returns the arg picker as the last select and quietly answers questions about the
 * wrong control.
 */
function selectsIn( nodes ) {
	const out = [];
	( function walk( n ) {
		if ( ! n ) { return; }
		if ( Array.isArray( n ) ) { n.forEach( walk ); return; }
		if ( n.type === global.wp.components.SelectControl && n.props && 'src' === n.props.key ) {
			out.push( n.props );
		}
		( n.children || [] ).forEach( walk );
	}( nodes ) );
	return out;
}

/** Whether the tree holds the append-a-step button. */
function hasAddStep( nodes ) {
	let found = false;
	( function walk( n ) {
		if ( ! n || found ) { return; }
		if ( Array.isArray( n ) ) { n.forEach( walk ); return; }
		if ( n.props && 'addstep' === n.props.key ) { found = true; return; }
		( n.children || [] ).forEach( walk );
	}( nodes ) );
	return found;
}

function renderChain( chain, sameOnEmpty ) {
	return rep.chainSteps( {
		conf: CHAIN_CONF,
		chain: chain,
		onChange: function () {},
		sameOnEmpty: !! sameOnEmpty,
		slotNoun: 'attempt',
		stepContext: function () { return { state: {}, setState: function () {} }; }
	} );
}

const empty1 = renderChain( [], false );
const sel1   = selectsIn( empty1 );
check( 'slot 1, no chain: exactly one source picker', sel1.length, 1 );
check( 'slot 1, no chain: it SHOWS the root absence spells', sel1[ 0 ] && sel1[ 0 ].value, 'current' );
// The doubled caption the user reported: the box is already captioned "Source", so the
// lone picker inside it must not print the word again. Only the step picker suppresses
// it; the seed picker this replaced did not, which is why the pair appeared together.
check( 'slot 1, no chain: the visible label is suppressed', sel1[ 0 ] && sel1[ 0 ].hideLabelFromVision, true );
check( 'slot 1, no chain: the label still EXISTS for screen readers', sel1[ 0 ] && sel1[ 0 ].label, 'Source' );
check( 'slot 1, no chain: Add step is reachable', hasAddStep( empty1 ), true );

const empty2 = renderChain( [], true );
const sel2   = selectsIn( empty2 );
// An ABSENT source resets to the current context at every ordinal; only an explicit `same`
// carries (fold matrix F6.1). The row on screen has to say what the renderer does.
check( 'slot ≥2, no chain: shows `current`, which is what absence renders as, not the carry-over', sel2[ 0 ] && sel2[ 0 ].value, 'current' );
check( 'slot ≥2, no chain: Add step is reachable, as it is off any real source', hasAddStep( empty2 ), true );
// Display only. Rendering an absent chain must not write one: looking at a slot cannot change its wire.
let writes2 = 0;
rep.chainSteps( {
	conf: CHAIN_CONF,
	chain: [],
	onChange: function () { writes2++; },
	sameOnEmpty: true,
	slotNoun: 'attempt',
	stepContext: function () { return { state: {}, setState: function () {} }; }
} );
check( 'slot ≥2, no chain: rendering writes nothing', writes2, 0 );
// An EXPLICIT carry-over is still a carry-over: it shows `same`, and a carry-over is not a chain
// to continue, since appending would state a step off a source this slot has not chosen.
const explicitSame2 = renderChain( [ { slug: 'same', arg: null, limit: null } ], true );
check( 'slot ≥2, explicit same: shows the CARRY-OVER row', selectsIn( explicitSame2 )[ 0 ] && selectsIn( explicitSame2 )[ 0 ].value, 'same' );
check( 'slot ≥2, explicit same: Add step is NOT offered off a carry-over', hasAddStep( explicitSame2 ), false );

// A real chain is untouched by the display rule. The picker's value is the stored
// step's OWN slug — nothing translates between the wire and the row any more.
const real = renderChain( [ { slug: 'refs', arg: 'office', limit: null } ], false );
check( 'a configured chain still shows its own root', selectsIn( real )[ 0 ].value, 'refs' );

// ── Slug switch: the ARG follows the vocabulary's `arg`, not the slug ────────
// Switching between two steps that CONSUME THE SAME ARG keeps the field (refs and
// rows both consume a field); a different arg kind drops it. The retired compare
// used engine spellings, under which refs ↔ rows compared unequal and silently
// dropped the field — unreachable then only because no container offered both.
// `limit` rides along either way: it bounds the step, not the arg.
let committed = null;
const switchable = rep.chainSteps( {
	conf: CHAIN_CONF,
	chain: [ { slug: 'refs', arg: 'office', limit: 3, extra: [] } ],
	onChange: function ( next ) { committed = next; },
	sameOnEmpty: false,
	slotNoun: 'attempt',
	stepContext: function () { return { state: {}, setState: function () {} }; }
} );
const switchPicker = selectsIn( switchable )[ 0 ];
switchPicker.onChange( 'rows' );
check( 'same arg kind: the field survives the slug switch', committed[ 0 ].arg, 'office' );
check( '...on the new slug', committed[ 0 ].slug, 'rows' );
check( '...with the limit riding along', committed[ 0 ].limit, 3 );
switchPicker.onChange( 'terms' );
check( 'different arg kind: the field is dropped', committed[ 0 ].arg, null );
check( '...and the limit still rides', committed[ 0 ].limit, 3 );

// ── A STORED slug absent from the vocabulary keeps its own row ───────────────
// Absence from `steps` means "offer it", never "refuse it": a SelectControl whose
// value is missing from its own options paints a different row while believing
// nothing is selected — the unselectable-row defect, arrived at from a hand-edited
// slug this time. The row is appended; the offer is NOT narrowed.
const unknownStored = renderChain( [ { slug: 'sideways', arg: null, limit: null } ], false );
const unknownPicker = selectsIn( unknownStored )[ 0 ];
check( 'a stored unknown slug paints its own value', unknownPicker.value, 'sideways' );
check(
	'...its own row is in its own list',
	rowsOf( unknownPicker ).some( function ( r ) { return 'sideways' === r.value; } ),
	true
);
check(
	'...and every offered step is still offered',
	rowsOf( unknownPicker ).some( function ( r ) { return 'terms' === r.value; } ),
	true
);

// ── A step is offered only where the ENGINE would accept it ─────────────────
// Offering a step off a source it refuses authors wire that renders nothing and says
// so nowhere. The allowlist is the engine's own, reaching the control through the
// option definition — never a second list here.

/** Option values of the LAST picker in a rendered chain (the one a step would follow). */
function lastPickerValues( nodes ) {
	const sels = selectsIn( nodes );
	return rowsOf( sels[ sels.length - 1 ] ).map( function ( r ) { return r.value; } );
}

const afterSite = renderChain( [ { slug: 'site', arg: null, limit: null }, { slug: 'refs', arg: 'partner', limit: null } ], false );
check(
	'a `terms` step after a SITE root is not offered (the engine accepts a post input only)',
	lastPickerValues( afterSite ).indexOf( 'terms' ),
	-1
);
check(
	'a `refs` step after a SITE root IS offered (an options page holds relationship fields)',
	lastPickerValues( afterSite ).indexOf( 'refs' ) !== -1,
	true
);

// A step already STORED at a refused position stays in its OWN list, filter or not: a
// value missing from its own options paints a different row while believing nothing is
// selected — the seed-picker defect, arrived at from the other direction. Only what the
// author may ADD is filtered.
const storedDead = renderChain( [ { slug: 'site', arg: null, limit: null }, { slug: 'terms', arg: 'department', limit: null } ], false );
check( 'a stored-but-refused step still shows its own value', selectsIn( storedDead )[ 1 ].value, 'terms' );
check(
	'...and its own row is in its own list',
	lastPickerValues( storedDead ).indexOf( 'terms' ) !== -1,
	true
);

// Add step is gated on the OFFER, not on the registered list: with every registered
// step refused, an Add could only produce a dead step.
const siteOnly = renderChain( [ { slug: 'site', arg: null, limit: null } ], false );
check( 'Add step is still offered off site (refs applies)', hasAddStep( siteOnly ), true );

// ── The `rows` step's ARG picker (1.21.0, FW-74 ticket 07) ──────────────────
// The offer made this reachable: before it, `rows` was hand-edited wire and nothing
// rendered its argument control, so a missing `rowsOption` cost nothing. Now the control
// paints a field combo per stored `rows` step, and an absent config paints it with no
// label — which is why the picker definition ships from ONE owner beside the offer.

/** The ARG controls in a rendered tree, in step order (keyed `arg`, unlike `limit`). */
function argsIn( nodes ) {
	const out = [];
	( function walk( n, inArg ) {
		if ( ! n ) { return; }
		if ( Array.isArray( n ) ) { n.forEach( function ( c ) { walk( c, inArg ); } ); return; }
		const here = inArg || ( n.props && 'arg' === n.props.key );
		if ( here && ( n.type === global.wp.components.TextControl || n.type === global.wp.components.ComboboxControl ) ) {
			out.push( n.props );
			return;
		}
		( n.children || [] ).forEach( function ( c ) { walk( c, here ); } );
	}( nodes, false ) );
	return out;
}

const rowsStep = argsIn( renderChain( [ { slug: 'rows', arg: 'team_members', limit: null } ], false ) );
// The TextControl FALLBACK is what renders here (no field-combo global in this fixture),
// so the LABEL is the half both branches share and the half asserted. The `typeDefault`
// preset rides the combo branch only, and is pinned on the shipped config instead
// (slot-options-build-test.php) — asserting it here would pin the fallback, not the seam.
check( 'a `rows` step renders its argument picker with the shipped label', rowsStep[ 0 ] && rowsStep[ 0 ].label, 'Repeater Field Key' );

// A NESTED repeater is legal wire (`rows` accepts `meta_row`), so the second one is
// offered off the first. The engine's list is what says so; nothing here restates it.
const afterRows = renderChain( [ { slug: 'rows', arg: 'team_members', limit: null }, { slug: 'refs', arg: 'lead_ref', limit: null } ], false );
check(
	'a `rows` step IS offered after a `rows` step (a nested repeater)',
	lastPickerValues( afterRows ).indexOf( 'rows' ) !== -1,
	true
);

const TERMS_ONLY = rep.foldConfig( { fold: Object.assign( {}, {
	container: 'try',
	combining: false,
	perSlotUse: true,
	srcRows: [ { value: 'current', label: 'Current' }, { value: 'site', label: 'Site' } ],
	srcRowsWithSame: [],
	steps: {
		refs: { label: 'Posts in Reference/Relational Field', arg: 'field', produces: 'post' },
		terms: { label: 'Terms in Taxonomy', arg: 'slug', accepts: [ 'post' ], produces: 'term' },
		rows: { label: 'Rows in Repeater Field', arg: 'field', produces: 'meta_row' }
	},
	offer: [ 'terms' ],
	roots: { site: 'site' },
	defaultRoot: 'current'
} ) } );
const siteTermsOnly = rep.chainSteps( {
	conf: TERMS_ONLY,
	chain: [ { slug: 'site', arg: null, limit: null } ],
	onChange: function () {},
	sameOnEmpty: false,
	slotNoun: 'attempt',
	stepContext: function () { return { state: {}, setState: function () {} }; }
} );
check( 'Add step is withheld when every registered step is refused', hasAddStep( siteTermsOnly ), false );

// An ambient root has no parse-time kind, so nothing is filtered — the editor must not
// guess whether `current` is a post or a term.
const fromCurrent = renderChain( [ { slug: 'current', arg: null, limit: null } ], false );
check( 'an ambient root filters nothing', lastPickerValues( fromCurrent ).indexOf( 'terms' ) !== -1, true );

// A term cannot step to terms again; it can step to a relationship.
const afterTerms = renderChain( [ { slug: 'terms', arg: 'department', limit: null }, { slug: 'refs', arg: 'lead', limit: null } ], false );
check( 'a second `terms` step off a term is not offered', lastPickerValues( afterTerms ).indexOf( 'terms' ), -1 );

// ── The per-step LIMIT control: label, and which help it gets (#95) ─────────
// Asserted on the RENDERED tree, and on the TEXT rather than on a predicate. The rule
// that decides the help already exists once, as the PHP fanning predicate and its
// grammar twin; a test that reached for a boolean would license a second copy here,
// which is precisely what the strings-on-the-definition rule exists to prevent.

/** The per-step limit controls in a rendered tree, in step order. */
function limitsIn( nodes ) {
	const out = [];
	( function walk( n, inLimit ) {
		if ( ! n ) { return; }
		if ( Array.isArray( n ) ) { n.forEach( function ( c ) { walk( c, inLimit ); } ); return; }
		const here = inLimit || ( n.props && 'limit' === n.props.key );
		if ( here && n.type === global.wp.components.TextControl ) {
			out.push( n.props );
			return;
		}
		( n.children || [] ).forEach( function ( c ) { walk( c, here ); } );
	}( nodes, false ) );
	return out;
}

const oneStep = limitsIn( renderChain( [ { slug: 'refs', arg: 'office', limit: null } ], false ) );
check( 'the step limit control is labelled for what it BOUNDS', oneStep[ 0 ] && oneStep[ 0 ].label, 'Limit results' );
check( 'the placeholder names the value that means unlimited', oneStep[ 0 ] && oneStep[ 0 ].placeholder, '0 (all)' );
// Nothing upstream fans — the step IS the first thing that fans, so per-input and total
// coincide and the clause would describe a distinction that cannot arise.
check(
	'nothing fanning upstream: the plain help',
	oneStep[ 0 ] && oneStep[ 0 ].help,
	'Maximum number of results. Leave blank for all.'
);

// A step BELOW a fanning one: the total is a product, not a ceiling, and the help says so.
const belowFanning = limitsIn( renderChain( [
	{ slug: 'refs', arg: 'office', limit: null },
	{ slug: 'terms', arg: 'department', limit: null }
], false ) );
check(
	'a fanning step above: the per-input help',
	belowFanning[ 1 ] && belowFanning[ 1 ].help,
	'Maximum number of results for each previous-step result. Leave blank for all.'
);
check(
	'...and the fanning step itself still takes the plain form',
	belowFanning[ 0 ] && belowFanning[ 0 ].help,
	'Maximum number of results. Leave blank for all.'
);

// POSITION IS NOT THE CONDITION. A step at chain position 3 whose predecessors resolve
// one entity each still has one input, so it takes the plain form — an index-based rule
// would have it stating a per-input product that cannot happen. (A ROOT renders no limit
// control at all, so the `site` step contributes nothing to this list; the `terms` step
// is chain position 3 and list index 1.)
const deepSingle = limitsIn( renderChain( [
	{ slug: 'site', arg: null, limit: null },
	{ slug: 'refs', arg: null, limit: null },
	{ slug: 'terms', arg: 'department', limit: null }
], false ) );
check( 'a ROOT renders no limit control, so only the two steps do', deepSingle.length, 2 );
check(
	'chain position 3 with single-valued predecessors: still the plain help',
	deepSingle[ 1 ] && deepSingle[ 1 ].help,
	'Maximum number of results. Leave blank for all.'
);
// The argless `refs` above it is why: the compiler DROPS it (a field-less step would
// short-circuit to empty), so the chain does not fan on its own account. The same
// predicate the migrator stamps by, reached through its grammar twin — not re-derived.
check(
	'...because an ARGLESS fanning step upstream does not count',
	deepSingle[ 0 ] && deepSingle[ 0 ].help,
	'Maximum number of results. Leave blank for all.'
);

// The rows above assert the SHIPPED text, which is what an author reads — but they would
// pass just as well against a control that hard-coded it. So one config of sentinels,
// which only a control that renders what it is GIVEN can satisfy. This is the half of
// the property the shipped strings cannot state, and it is the half that rots: the
// registration harness owns whether the definition ships the right words.
const SENTINEL = rep.foldConfig( { fold: Object.assign( {}, CHAIN_CONF, {
	limitOption: { label: 'L-SENT', placeholder: 'P-SENT', help: 'H-PLAIN', helpFanning: 'H-FAN' }
} ) } );
function sentinelLimits( chain ) {
	return limitsIn( rep.chainSteps( {
		conf: SENTINEL,
		chain: chain,
		onChange: function () {},
		sameOnEmpty: false,
		slotNoun: 'attempt',
		stepContext: function () { return { state: {}, setState: function () {} }; }
	} ) );
}
const sent = sentinelLimits( [
	{ slug: 'refs', arg: 'office', limit: null },
	{ slug: 'terms', arg: 'department', limit: null }
] );
check( 'the label is the definition\'s, not the control\'s', sent[ 0 ] && sent[ 0 ].label, 'L-SENT' );
check( 'the placeholder is the definition\'s', sent[ 0 ] && sent[ 0 ].placeholder, 'P-SENT' );
check( 'the plain help is the definition\'s', sent[ 0 ] && sent[ 0 ].help, 'H-PLAIN' );
check( 'the fanning help is the definition\'s', sent[ 1 ] && sent[ 1 ].help, 'H-FAN' );

// PER-STEP limit labels (1.18.0): a step that names what it PRODUCES wears its own label
// and the generic one is the fallback. Sentinels again, and the two rows are one property
// — a control that always read the step record would leave a limitLabel-less slug
// unlabelled, and one that never did would show the generic string on every step.
const PERKIND = rep.foldConfig( { fold: Object.assign( {}, CHAIN_CONF, {
	limitOption: { label: 'L-GENERIC', placeholder: 'P', help: 'H', helpFanning: 'HF' },
	steps: Object.assign( {}, CHAIN_CONF.steps, {
		refs: Object.assign( {}, CHAIN_CONF.steps.refs, { limitLabel: 'L-REFS' } )
	} )
} ) } );
const perKind = limitsIn( rep.chainSteps( {
	conf: PERKIND,
	chain: [
		{ slug: 'refs', arg: 'office', limit: null },
		{ slug: 'terms', arg: 'department', limit: null }
	],
	onChange: function () {},
	sameOnEmpty: false,
	slotNoun: 'attempt',
	stepContext: function () { return { state: {}, setState: function () {} }; }
} ) );
check( 'a step with its own limitLabel wears it', perKind[ 0 ] && perKind[ 0 ].label, 'L-REFS' );
check( '...and a step without one falls back to the generic label', perKind[ 1 ] && perKind[ 1 ].label, 'L-GENERIC' );

// Derived means DEPENDENT — same posture as `stepArg` above and as `flatAxes` in the
// migrate twin: with no `limitOption` on the definition the control renders an unlabelled,
// help-less field rather than inventing words. Asserted so the dependency is VISIBLE here
// instead of discovered in the editor; `slot-options-build-test.php` is what pins that
// registration actually ships it.
const NO_LIMIT_CFG = limitsIn( rep.chainSteps( {
	conf: rep.foldConfig( { fold: Object.assign( {}, CHAIN_CONF, { limitOption: null } ) } ),
	chain: [ { slug: 'refs', arg: 'office', limit: null } ],
	onChange: function () {},
	sameOnEmpty: false,
	slotNoun: 'attempt',
	stepContext: function () { return { state: {}, setState: function () {} }; }
} ) );
check( 'no limitOption: the field still renders (registration bug, not a crash)', NO_LIMIT_CFG.length, 1 );
check( '...with no invented label', NO_LIMIT_CFG[ 0 ] && NO_LIMIT_CFG[ 0 ].label, undefined );
check( '...and no invented help', NO_LIMIT_CFG[ 0 ] && NO_LIMIT_CFG[ 0 ].help, undefined );

// ── The FIELD CONFIGURATION NOTE (#96) ──────────────────────────────────────
//
// A statement about the field the author just picked, rendered between the field key
// control and Limit results. Every string in it is authored in PHP and arrives on the
// field-discovery envelope, so these rows supply SENTINEL segments: rows asserting the
// six real sentences would pass just as well against a control that hard-coded them,
// and the derivation harness (`field-discovery-test.php`) is what owns the wording.
//
// The subject is the RENDERED TREE, for the same reason the limit rows above are: the
// note has no other observer, and its whole contract is what an author sees.

/** The note panel node in a rendered tree, or null. */
function noteIn( nodes ) {
	let found = null;
	( function walk( n ) {
		if ( ! n || found ) { return; }
		if ( Array.isArray( n ) ) { n.forEach( walk ); return; }
		if ( n.props && 'fieldnote' === n.props.key ) { found = n; return; }
		( n.children || [] ).forEach( walk );
	}( nodes ) );
	return found;
}

/** The note as `text` / `*text` (starred = emphasised), joined — readable failures. */
function noteText( nodes ) {
	const node = noteIn( nodes );
	if ( ! node ) { return '(no note)'; }
	const out = [];
	( function walk( n ) {
		if ( ! n || 'string' === typeof n ) { return; }
		if ( Array.isArray( n ) ) { n.forEach( walk ); return; }
		if ( 'span' === n.type ) {
			out.push( ( n.props.style && n.props.style.fontWeight ? '*' : '' ) + n.children[ 0 ] );
			return;
		}
		( n.children || [] ).forEach( walk );
	}( node ) );
	return out.join( ' | ' );
}

/** Ordered child keys of the first rendered step — where the note SITS. */
function stepKidKeys( nodes ) {
	const kids = ( ( nodes[ 0 ] || {} ).children || [] )[ 0 ] || [];
	return kids.map( function ( k ) { return ( k && k.props ) ? k.props.key : null; } ).join( ',' );
}

/** One post-kind envelope group holding the given field entries. */
function envWith( fields ) {
	return { post: [ { group_title: 'G', kind: 'post', scope: [], source: 'acf', fields: fields } ] };
}

/** Render with an envelope in scope, then take it back out. */
function withEnvelope( env, fn ) {
	global.window.bwsFieldEnvelope = env;
	try {
		return fn();
	} finally {
		delete global.window.bwsFieldEnvelope;
	}
}

const TWO_SEGMENTS = [
	{ text: 'N-LEAD', emph: false },
	{ text: 'N-EMPH', emph: true }
];
const refsStep = [ { slug: 'refs', arg: 'partners', limit: null } ];

check(
	'the note renders the segments it is GIVEN, in order',
	withEnvelope( envWith( [ { name: 'partners', label: 'Partners', type: 'relationship', note: TWO_SEGMENTS } ] ),
		function () { return noteText( renderChain( refsStep, false ) ); } ),
	'N-LEAD | *N-EMPH'
);
// Emphasis is a property of the SEGMENT, not of its position: the marked one is
// weighted and the other is not, which is the reason the shape is a list rather than a
// string plus a trailing emphasis field.
check(
	'a single unemphasised segment renders unweighted',
	withEnvelope( envWith( [ { name: 'partners', type: 'relationship', note: [ { text: 'N-ONLY', emph: false } ] } ] ),
		function () { return noteText( renderChain( refsStep, false ) ); } ),
	'N-ONLY'
);
check(
	'a field with nothing to say renders NO note',
	withEnvelope( envWith( [ { name: 'partners', type: 'relationship', note: null } ] ),
		function () { return noteText( renderChain( refsStep, false ) ); } ),
	'(no note)'
);
check(
	'a field key matching nothing discovered renders no note',
	withEnvelope( envWith( [ { name: 'other_field', type: 'relationship', note: TWO_SEGMENTS } ] ),
		function () { return noteText( renderChain( refsStep, false ) ); } ),
	'(no note)'
);
// No discovery on the page at all is silence, not a fallback: with no definitions in
// hand there is nothing to say.
check( 'no envelope at all renders no note', noteText( renderChain( refsStep, false ) ), '(no note)' );
// Clearing the field takes the note with it — the note describes what is SELECTED, and
// an argless step shows the "will be skipped" warning instead.
check(
	'clearing the field removes the note',
	withEnvelope( envWith( [ { name: 'partners', type: 'relationship', note: TWO_SEGMENTS } ] ),
		function () { return noteText( renderChain( [ { slug: 'refs', arg: null, limit: null } ], false ) ); } ),
	'(no note)'
);
// A `terms` step's arg is a TAXONOMY slug, not a field key. Looking a note up for it
// would describe a field the step never reads.
check(
	'a taxonomy step never carries a field note',
	withEnvelope( envWith( [ { name: 'department', type: 'relationship', note: TWO_SEGMENTS } ] ),
		function () { return noteText( renderChain( [ { slug: 'terms', arg: 'department', limit: null } ], false ) ); } ),
	'(no note)'
);

// AMBIGUITY IS SILENCE. The wire stores a BARE key, which entries of different kinds
// can share, and a note is a claim about ONE field's configuration — so a note shows
// only where every entry holding that key agrees. This mirrors the field picker's own
// rule for an ambiguous key ("show the bare key, assert nothing").
check(
	'two entries with DIFFERENT notes fall silent',
	withEnvelope(
		{
			post: [ { fields: [ { name: 'partners', note: TWO_SEGMENTS } ] } ],
			term: [ { fields: [ { name: 'partners', note: [ { text: 'N-OTHER', emph: false } ] } ] } ]
		},
		function () { return noteText( renderChain( refsStep, false ) ); }
	),
	'(no note)'
);
// One entry WITH a note and one without is a disagreement too — skipping the note-less
// entry would assert the noteworthy field's configuration for both.
check(
	'a noted entry and an unnoted one fall silent',
	withEnvelope(
		{
			post: [ { fields: [ { name: 'partners', note: TWO_SEGMENTS } ] } ],
			term: [ { fields: [ { name: 'partners', note: null } ] } ]
		},
		function () { return noteText( renderChain( refsStep, false ) ); }
	),
	'(no note)'
);
check(
	'two entries that AGREE still show it (the same field in two homes)',
	withEnvelope(
		{
			post: [
				{ fields: [ { name: 'partners', note: TWO_SEGMENTS } ] },
				{ fields: [ { name: 'partners', note: [ { text: 'N-LEAD', emph: false }, { text: 'N-EMPH', emph: true } ] } ] }
			]
		},
		function () { return noteText( renderChain( refsStep, false ) ); }
	),
	'N-LEAD | *N-EMPH'
);

// PLACEMENT: beneath the field key control, above Limit results — so it reads as the
// setup for the number the author is about to choose. The adjacency is the note's whole
// value, and it is a property of ORDER, which no text assertion can see.
check(
	'the note sits between the field control and the limit control',
	withEnvelope( envWith( [ { name: 'partners', type: 'relationship', note: TWO_SEGMENTS } ] ),
		function () { return stepKidKeys( renderChain( refsStep, false ) ); } ),
	'src,arg,fieldnote,limit'
);

// IT GATES NOTHING. Everything else about the step renders and behaves identically with
// a note present — the limit control, its help, the append affordance, and what a slug
// switch commits.
const noted = withEnvelope( envWith( [ { name: 'partners', type: 'relationship', note: TWO_SEGMENTS } ] ), function () {
	let out = null;
	const nodes = rep.chainSteps( {
		conf: CHAIN_CONF,
		chain: [ { slug: 'refs', arg: 'partners', limit: 3, extra: [] } ],
		onChange: function ( next ) { out = next; },
		sameOnEmpty: false,
		slotNoun: 'attempt',
		stepContext: function () { return { state: {}, setState: function () {} }; }
	} );
	selectsIn( nodes )[ 0 ].onChange( 'rows' );
	return { nodes: nodes, committed: out };
} );
check( 'with a note present, the limit control still renders', limitsIn( noted.nodes ).length, 1 );
check( '...with its own value untouched', limitsIn( noted.nodes )[ 0 ].value, '3' );
check( '...and its own help', limitsIn( noted.nodes )[ 0 ].help, 'Maximum number of results. Leave blank for all.' );
check( '...Add step is still reachable', hasAddStep( noted.nodes ), true );
check( '...and a slug switch commits exactly what it would without one', noted.committed[ 0 ].slug, 'rows' );
check( '...carrying the same field', noted.committed[ 0 ].arg, 'partners' );
check( '...and the same limit', noted.committed[ 0 ].limit, 3 );

// =========================================================================
// A PINNED ROOT's argument control (FW-39, D5/D6/D11) — mounted at position 0,
// off the SAME `srcRows` row the root's own SelectControl reads. `slot-fold-control.js`
// is the ONE place a chain's root and its steps both render, so this is the seam that
// makes "the same picker on a base tag, a {{join}} field and a try_ attempt" (D11, D15)
// true by construction rather than by three copies staying in sync.
// =========================================================================
console.log( '\npinned root argument (FW-39)' );

const PIN_CONF = rep.foldConfig( { fold: Object.assign( {}, CHAIN_FOLD, {
	// Both pinning roots declare a PARSE-TIME kind, which is the whole mechanism behind
	// "the editor offers steps off a pinned root with no render having occurred" (ticket
	// 04): the offer is a function of `roots` + `steps`, both shipped in the config, so
	// nothing below queries anything.
	roots: { site: 'site', term: 'term', post: 'post' },
	srcRows: [
		{ value: 'current', label: 'Current' },
		{ value: 'refs', label: 'Posts in Reference/Relational Field' },
		{ value: 'term', label: 'Term', arg: { label: 'Term', control: 'bws-entity-picker', argless: 'refuse', kind: 'term' } },
		{ value: 'post', label: 'Post', arg: { label: 'Post', control: 'bws-entity-picker', argless: 'refuse', kind: 'post' } }
	],
	srcRowsWithSame: [
		{ value: 'same', label: 'Same as Previous Source' },
		{ value: 'current', label: 'Current' },
		{ value: 'term', label: 'Term', arg: { label: 'Term', control: 'bws-entity-picker', argless: 'refuse', kind: 'term' } }
	]
} ) } );

function renderPinChain( chain, EntityPicker, sameOnEmpty, stepContext ) {
	// KEYED ON THE CONTROL NAME (`bws-entity-picker`), matching how the control looks
	// itself up in the shipped code — `window.bwsRootArgControls[ rootArg.control ]`,
	// never a bare global whose mere presence would mount the wrong picker for a root
	// declaring a different control name.
	const prior = global.window.bwsRootArgControls;
	if ( EntityPicker ) {
		global.window.bwsRootArgControls = { 'bws-entity-picker': EntityPicker };
	} else {
		delete global.window.bwsRootArgControls;
	}
	try {
		return rep.chainSteps( {
			conf: PIN_CONF,
			chain: chain,
			onChange: function () {},
			sameOnEmpty: !! sameOnEmpty,
			slotNoun: 'attempt',
			stepContext: stepContext || function () { return { state: {}, setState: function () {} }; }
		} );
	} finally {
		if ( prior === undefined ) {
			delete global.window.bwsRootArgControls;
		} else {
			global.window.bwsRootArgControls = prior;
		}
	}
}

/** The mounted entity-picker element in a rendered chain, or null. */
function pickerIn( nodes, PickerType ) {
	let found = null;
	( function walk( n ) {
		if ( ! n || found ) { return; }
		if ( Array.isArray( n ) ) { n.forEach( walk ); return; }
		if ( n.type === PickerType ) { found = n; return; }
		( n.children || [] ).forEach( walk );
	}( nodes ) );
	return found;
}

const ENTITY_PICKER_STUB = {};
const pinNoArg = renderPinChain( [ { slug: 'term', arg: null, limit: null } ], ENTITY_PICKER_STUB );
const pinPicker = pickerIn( pinNoArg, ENTITY_PICKER_STUB );

check( 'the root row\'s declared control mounts at position 0', !! pinPicker, true );
check( 'it is handed the DERIVED kind off the row\'s own `arg.kind`', pinPicker && pinPicker.props.kind, 'term' );
check( 'and the row\'s own label, verbatim', pinPicker && pinPicker.props.label, 'Term' );
function hasKey( nodes, key ) {
	let found = false;
	( function walk( n ) {
		if ( ! n || found ) { return; }
		if ( Array.isArray( n ) ) { n.forEach( walk ); return; }
		if ( n.props && key === n.props.key ) { found = true; return; }
		( n.children || [] ).forEach( walk );
	}( nodes ) );
	return found;
}
check( 'an EMPTY pin is warned — it will be skipped, not silently ambient (D8)', hasKey( pinNoArg, 'rootargwarn' ), true );
// D8's editor-side mirror: an UNFILLED pin must not ALSO offer "Add step" beside that
// warning. `stepArg()` answers '' for any slug outside the step vocabulary — which a
// root slug always is, roots and steps being disjoint namespaces — so without a
// root-aware completeness test this button would appear on a chain the factory
// unconditionally refuses (traversal-pipeline.php's argless-root decline).
check( '...and "Add step" does NOT appear beside it — the chain is not buildable yet', hasKey( pinNoArg, 'addstep' ), false );

const pinWithArg = renderPinChain( [ { slug: 'term', arg: '34', limit: null } ], ENTITY_PICKER_STUB );
check( 'a FILLED pin carries its stored value through to the control', pickerIn( pinWithArg, ENTITY_PICKER_STUB ).props.value, '34' );
// ...and NOW "Add step" is offered — a pinning root that IS filled is a complete,
// buildable chain, exactly as a `refs`/`rows` step with its field set already is.
check( '...and a FILLED pin DOES offer "Add step" — the chain is complete', hasKey( pinWithArg, 'addstep' ), true );
check( '...and carries no "will be skipped" warning', hasKey( pinWithArg, 'rootargwarn' ), false );

// A root's kind change must REMOUNT the picker (#177): the picker seeds its filter groups
// on mount only, so a reused instance would keep the first kind's groups and selection.
const pinPostPicker = pickerIn( renderPinChain( [ { slug: 'post', arg: null, limit: null } ], ENTITY_PICKER_STUB ), ENTITY_PICKER_STUB );
check( 'a term root and a post root mount the picker under DIFFERENT keys (kind change remounts)', pinPicker.props.key !== pinPostPicker.props.key, true );
check( '...and the same kind keeps one key across renders (typing never remounts)', pickerIn( pinWithArg, ENTITY_PICKER_STUB ).props.key, pinPicker.props.key );

// No entity-picker component loaded (a partial deploy, or a harness that never stubs
// it) DEGRADES to a plain text input rather than rendering nothing — the same
// FieldCombo-or-TextControl fallback pattern the refs/rows arg control already takes.
const pinFallback = renderPinChain( [ { slug: 'term', arg: '34', limit: null } ], null );
check(
	'with no entity-picker component available, the control falls back to plain text',
	!! pickerIn( pinFallback, global.wp.components.TextControl ),
	true
);

// A NON-PINNING root (no `arg` on its row) renders no root-argument control at all —
// this branch must not fire for `current`/`refs`, or every ordinary chain would sprout
// an entity picker nobody asked for.
const noPin = renderPinChain( [ { slug: 'current' } ], ENTITY_PICKER_STUB );
check( 'an ordinary (non-pinning) root mounts no entity-picker control', !! pickerIn( noPin, ENTITY_PICKER_STUB ), false );

// A pinned root behind a `same` carry (slot ≥2, `sameOnEmpty: true`) is offered on the
// SAME terms — position 0's row lookup reads BOTH `srcRows` and `srcRowsWithSame`
// (rootArgOf checks both pools), so a slot ≥2 picking `term` gets the identical control
// slot 1 does.
const pinSlot2 = renderPinChain( [ { slug: 'term', arg: '5', limit: null } ], ENTITY_PICKER_STUB, true );
check( 'slot ≥2 offers the same pinned-root control (D11 — base and slot ship together)', !! pickerIn( pinSlot2, ENTITY_PICKER_STUB ), true );

// FIRST-STEP MENU ORDER: ambient lead, its steps in a native "Starting from Current Context"
// optgroup, our own roots, `site`, then integration roots in an "Integrations" optgroup —
// and a slot's `refs` root row folds into the `refs` step row rather than showing twice.
const ORDER_CONF = rep.foldConfig( { fold: Object.assign( {}, CHAIN_FOLD, {
	defaultRoot: 'current',
	srcRows: [
		{ value: 'current', label: 'Current' },
		{ value: 'refs', label: 'Posts in Reference/Relational Field' },
		{ value: 'site', label: 'Site' },
		{ value: 'post', label: 'Specific Post' },
		{ value: 'term', label: 'Specific Term' },
		{ value: 'ext', label: 'External Root', integration: true }
	],
	srcRowsWithSame: [ { value: 'same', label: 'Same Previous Source' }, { value: 'current', label: 'Current' }, { value: 'site', label: 'Site' } ]
} ) } );
function firstMenuRows( sameOnEmpty ) {
	const sels = selectsIn( rep.chainSteps( {
		conf: ORDER_CONF,
		chain: [ { slug: sameOnEmpty ? 'same' : 'current', arg: null, limit: null } ],
		onChange: function () {},
		sameOnEmpty: sameOnEmpty,
		slotNoun: 'attempt',
		stepContext: function () { return { state: {}, setState: function () {} }; }
	} ) );
	return rowsOf( sels[ 0 ] );
}
function firstMenu( sameOnEmpty ) {
	return firstMenuRows( sameOnEmpty ).map( function ( r ) { return r.value; } );
}
const ORDER_ROWS = firstMenuRows( false );
const groupOf = function ( v ) { const r = ORDER_ROWS.find( function ( x ) { return v === x.value; } ); return r && r.group; };
check( 'first-step menu: Current, steps, own roots, Site, integration roots', firstMenu( false ).join( ',' ), [ 'current' ].concat( ORDER_CONF.offer, [ 'post', 'term', 'site', 'ext' ] ).join( ',' ) );
check( 'steps sit in the "Starting from Current Context" optgroup', ORDER_CONF.offer.map( groupOf ).join( ',' ), ORDER_CONF.offer.map( function () { return 'Starting from Current Context'; } ).join( ',' ) );
check( 'integration roots sit in the "Integrations" optgroup', groupOf( 'ext' ), 'Integrations' );
check( 'Current Context and our own roots are ungrouped, labels untouched', [ 'current', 'post', 'term', 'site' ].map( groupOf ).filter( Boolean ).length + ':' + ORDER_ROWS.find( function ( r ) { return 'post' === r.value; } ).label, '0:Specific Post' );
check( 'slot ≥2 menu: `same` and Current lead, Site last, no Integrations group without integrations', firstMenu( true ).join( ',' ), [ 'same', 'current' ].concat( ORDER_CONF.offer, [ 'site' ] ).join( ',' ) );

// ── TABLE'S ROOT MENU AND DEFAULT ROOT ────────────────────────────
//
// A column hangs off its row, so its lead root is `inherit` ("Tag Source"), the steps that
// start from it sit under "Starting from Tag Source", and a LONE `inherit` strips to an
// empty chain at EVERY ordinal (join strips at slot 1 only — a slot >=2's `same` is written
// on purpose). Everything table does differently is keyed on the container, so join's menu
// above is the pin that it moved nothing.
const TABLE_ROOTS = [
	{ value: 'inherit', label: 'Tag Source' },
	{ value: 'current', label: 'Current Context' },
	{ value: 'refs', label: 'Posts in Reference/Relational Field' },
	{ value: 'site', label: 'Site' },
	{ value: 'post', label: 'Specific Post' },
	{ value: 'ext', label: 'External Root', integration: true }
];
const TABLE_CONF = rep.foldConfig( { fold: Object.assign( {}, CHAIN_FOLD, {
	container: 'table', tagSource: true, sameReadsParent: true, unbounded: true,
	combining: true,
	min: 1,
	max: 10,
	defaultRoot: 'inherit',
	stepGroup: 'Starting from Tag Source',
	srcRows: TABLE_ROOTS,
	srcRowsWithSame: TABLE_ROOTS
} ) } );
const tableRows = rowsOf( selectsIn( rep.chainSteps( {
	conf: TABLE_CONF,
	chain: [ { slug: 'inherit', arg: null, limit: null } ],
	onChange: function () {},
	sameOnEmpty: rep.carriesOver( 3, TABLE_CONF ),
	slotNoun: 'column',
	stepContext: function () { return { state: {}, setState: function () {} }; }
} ) )[ 0 ] );
const tableGroup = function ( v ) { const r = tableRows.find( function ( x ) { return v === x.value; } ); return r && r.group; };
check( 'table menu: Tag Source, steps, own roots, Site, integration roots', tableRows.map( function ( r ) { return r.value; } ).join( ',' ), [ 'inherit' ].concat( TABLE_CONF.offer, [ 'current', 'post', 'site', 'ext' ] ).join( ',' ) );
check( 'table menu: the lead is labeled "Tag Source" and ungrouped', ( tableRows[ 0 ] || {} ).label + ':' + String( tableGroup( 'inherit' ) ), 'Tag Source:undefined' );
check( 'table menu: steps sit under "Starting from Tag Source"', TABLE_CONF.offer.map( tableGroup ).join( ',' ), TABLE_CONF.offer.map( function () { return 'Starting from Tag Source'; } ).join( ',' ) );
check( 'join menu keeps "Starting from Current Context" (no stepGroup override shipped)', ORDER_CONF.stepGroup, '' );

check( 'carry-over: join slot 2 carries', rep.carriesOver( 2, COMBINING ), true );
check( 'carry-over: join slot 1 does not', rep.carriesOver( 1, COMBINING ), false );
check( 'carry-over: a table column NEVER does (copy-on-select, not `same`)', [ 1, 2, 5 ].map( function ( n ) { return rep.carriesOver( n, TABLE_CONF ); } ).join(), 'false,false,false' );

const inhStep = function ( slug, arg, limit ) { return { slug: slug, arg: arg || null, limit: limit || null, extra: [] }; };
const stripped = function ( chain, n, conf ) { return fold.emitChain ? fold.emitChain( rep.stripDefaultRoot( chain, n, conf ), 1 ) : JSON.stringify( rep.stripDefaultRoot( chain, n, conf ) ); };
check( 'strip: a lone `inherit` goes at column 1', stripped( [ inhStep( 'inherit' ) ], 1, TABLE_CONF ), '' );
check( 'strip: ...and at column 3 (every ordinal)', stripped( [ inhStep( 'inherit' ) ], 3, TABLE_CONF ), '' );
check( 'strip: `inherit` with a step after it is a PATH root and is kept', stripped( [ inhStep( 'inherit' ), inhStep( 'refs', 'x' ) ], 3, TABLE_CONF ), 'inherit;refs,x' );
check( 'strip: `current` is not the default, kept (written `src(current)`)', stripped( [ inhStep( 'current' ) ], 2, TABLE_CONF ), 'current' );
check( 'strip: a limit on the lone root is a statement, kept', stripped( [ inhStep( 'inherit', null, '3' ) ], 2, TABLE_CONF ), 'inherit,limit[3]' );
check( 'strip (join, unchanged): the default goes at slot 1', stripped( [ inhStep( 'current' ) ], 1, ORDER_CONF ), '' );
check( 'strip (join, unchanged): a slot >=2 keeps its explicit root', stripped( [ inhStep( 'current' ) ], 2, ORDER_CONF ), 'current' );

// A stored `src(same)` at position 1 compacts to the EMPTY chain — for table that is the row.
check(
	'table compaction: `src(same)` that lands at column 1 comes back as the empty chain',
	show( rep.removeSlotFrom( 1, { 'A': 'key(a)', 'B': 'src(same);key(b)' }, 2, TABLE_CONF ), TABLE_CONF ),
	'A:key(b)'
);
check(
	'table compaction: a PATH root carried through `same` materializes whole',
	show( rep.removeSlotFrom( 2, { 'A': 'key(a)', 'B': 'src(inherit;refs,x);key(b)', 'C': 'src(same);key(c)' }, 3, TABLE_CONF ), TABLE_CONF ),
	'A:key(a) | B:src(inherit;refs,x);key(c)'
);

// ── STEPS OFF A PINNED ROOT (FW-39 ticket 04, D3) ────────────────────────────
//
// A pinned root is a REAL chain root, so the step offer off it is the engine's own
// admission list and nothing else — the same derive that already narrows the offer off
// `site`. What makes the PIN different from `current` is only that its kind is known at
// PARSE time (`conf.roots`), so this whole section runs with no render, no query and no
// resolver: the offer is computed from the shipped config alone. That is the acceptance
// criterion, stated as the way these rows are able to exist.
/** Option values of the LAST picker in a rendered pinned chain — the step-slug offer. */
function pinLastValues( nodes ) {
	const sels = selectsIn( nodes );
	return ( sels[ sels.length - 1 ].options || [] ).map( function ( r ) { return r.value; } );
}

const afterPinnedTerm = renderPinChain(
	[ { slug: 'term', arg: '34', limit: null }, { slug: 'refs', arg: 'dept_lead', limit: null } ],
	ENTITY_PICKER_STUB
);
check(
	'a `refs` step IS offered off a pinned TERM root (refs accepts a term input)',
	pinLastValues( afterPinnedTerm ).indexOf( 'refs' ) !== -1,
	true
);
// `rows` IS offered off the pin, and it is the same rule answering: the engine accepts a
// term input for `rows`, so the pin's kind admits it exactly as it admits `refs`. Until
// 1.21.0 it was absent here for a CONTAINER reason instead — no arm assembled a repeater
// row, so `rows` was on no offer at all — and that absence was never a kind refusal. Both
// halves stay asserted so the row below is read as the kind rule it is.
check( '`rows` IS offered off the pin — the offer carries it since 1.21.0', pinLastValues( afterPinnedTerm ).indexOf( 'rows' ) !== -1, true );
check(
	'...and that is a KIND answer — the engine accepts a term input for `rows`',
	CHAIN_FOLD.steps.rows.accepts.indexOf( 'term' ) !== -1,
	true
);
check(
	'a `terms` step is NOT offered off a pinned TERM root — there is no term→term edge',
	pinLastValues( afterPinnedTerm ).indexOf( 'terms' ),
	-1
);

// The POST pin is the contrast that makes the row above a KIND rule rather than a rule
// about pinned roots: the SAME step the term pin refuses is offered off the post pin.
const afterPinnedPost = renderPinChain(
	[ { slug: 'post', arg: '1692', limit: null }, { slug: 'refs', arg: 'partner_staff', limit: null } ],
	ENTITY_PICKER_STUB
);
check(
	'a `terms` step IS offered off a pinned POST root',
	pinLastValues( afterPinnedPost ).indexOf( 'terms' ) !== -1,
	true
);

// A SECOND step is offered on what the FIRST step produced, not on the pin — `refs`
// produces a post, so `terms` becomes offerable one hop after the pin refused it. This is
// the `term,34;refs,<rel>;terms,<tax>` chain, offered a step at a time.
// (`rows` is the HELD slug at that position on purpose — a held `terms` would be included
// as `keep` whatever the filter said, and the row would pass while asserting nothing.)
const afterPinThenRefs = renderPinChain(
	[
		{ slug: 'term', arg: '34', limit: null },
		{ slug: 'refs', arg: 'dept_lead', limit: null },
		{ slug: 'rows', arg: 'team_members', limit: null }
	],
	ENTITY_PICKER_STUB
);
check(
	'...and `terms` IS offered after a `refs` hop off that same pin (the D3 headline chain)',
	pinLastValues( afterPinThenRefs ).indexOf( 'terms' ) !== -1,
	true
);

// Stored-but-refused paints its own row here as everywhere: a hand-authored
// `term,34;terms,department` is shown as authored and resolves to nothing at render
// (fold-test-matrix.md §F22.5), never repainted as a different step.
const pinStoredDead = renderPinChain(
	[ { slug: 'term', arg: '34', limit: null }, { slug: 'terms', arg: 'department', limit: null } ],
	ENTITY_PICKER_STUB
);
check( 'a hand-authored refused step off a pin still shows its own value', selectsIn( pinStoredDead )[ 1 ].value, 'terms' );
check(
	'...and its own row is in its own list',
	pinLastValues( pinStoredDead ).indexOf( 'terms' ) !== -1,
	true
);

// ── THE PIN REACHES THE STEP'S FIELD PICKER (FW-39 ticket 05, D22) ──────────
//
// The picker narrows its own list; what this control owes it is the pin, spelled the way
// the base tag's `src` spells it, so ONE narrowing rule serves the base tag and both fold
// containers rather than three. The picker is stubbed here because the subject is the
// hand-off, not the narrowing — `field-combo-control-test.js` §F13 holds the other side.
//
// POSITION 1 ONLY. The entity a step's field is read off is whatever the chain resolved
// to just before it, and only at position 1 is that the root; handing the pin further
// down would narrow a list against an entity two hops away from the field being picked.
const FIELD_COMBO_STUB = {};

function renderPinChainWithPicker( chain ) {
	const prior = global.window.bwsFieldComboControl;
	global.window.bwsFieldComboControl = FIELD_COMBO_STUB;
	try {
		// The container's own synthetic context, as `chainSteps`' two real callers build
		// it: the step's field key, which the pin hand-off must CARRY rather than replace.
		return renderPinChain( chain, ENTITY_PICKER_STUB, false, function ( stepObj ) {
			return { state: { key: stepObj.arg || '' }, setState: function () {} };
		} );
	} finally {
		if ( prior === undefined ) {
			delete global.window.bwsFieldComboControl;
		} else {
			global.window.bwsFieldComboControl = prior;
		}
	}
}

/** Every mounted field-picker element in a rendered chain, in order. */
function fieldPickersIn( nodes ) {
	const found = [];
	( function walk( n ) {
		if ( ! n ) { return; }
		if ( Array.isArray( n ) ) { n.forEach( walk ); return; }
		if ( n.type === FIELD_COMBO_STUB ) { found.push( n ); }
		( n.children || [] ).forEach( walk );
	}( nodes ) );
	return found;
}

const pinnedRefsArg = fieldPickersIn( renderPinChainWithPicker( [
	{ slug: 'term', arg: '34', limit: null },
	{ slug: 'refs', arg: 'dept_lead', limit: null }
] ) );
check(
	'a step at position 1 gets the pin as a `src` token, spelled as the wire spells it',
	pinnedRefsArg.length === 1 && pinnedRefsArg[ 0 ].props.context.state.src,
	'term,34'
);
// The caller's own synthetic context is CARRIED, not replaced — the field key the picker
// round-trips lives there, and a hand-off that dropped it would blank the stored field.
check(
	"...alongside the field key the caller's own context already carried",
	pinnedRefsArg[ 0 ].props.context.state.key,
	'dept_lead'
);

// A `refs` STEP is handed over too, since 1.21.0. Its argument names the field stepped
// THROUGH rather than what it lands on — still true — but the FIELD's own config declares
// the post types it reaches, and discovery stamps them, so the name is enough for the
// picker to narrow past kind `post`. What the successor does with the token is
// field-combo-control's; what is asserted here is that the token arrives, spelled as the
// wire spells it.
const deepStepArg = fieldPickersIn( renderPinChainWithPicker( [
	{ slug: 'term', arg: '34', limit: null },
	{ slug: 'refs', arg: 'dept_lead', limit: null },
	{ slug: 'rows', arg: 'team_members', limit: null }
] ) );
check(
	'a step after a `refs` hop gets that relationship field as a `src` token',
	deepStepArg.length === 2 && deepStepArg[ 1 ].props.context.state.src,
	'refs,dept_lead'
);
// The ROOT's pin does not leak past the hop — the entity a step's field is read off is
// whatever the chain resolved to just BEFORE it, which at position 2 is the hop and not
// the root. Same rule the `rows` rows below assert, asked where it used to be the reason
// nothing was handed over at all.
check(
	'...and the root pin two positions back is NOT what it gets',
	deepStepArg[ 1 ].props.context.state.src === 'term,34',
	false
);

// An ARGLESS `refs` names no field, so it hands over nothing — the same test the root and
// `rows` arms apply, asked at the third naming position.
const arglessRefs = fieldPickersIn( renderPinChainWithPicker( [
	{ slug: 'refs' },
	{ slug: 'refs', arg: 'lead_ref', limit: null }
] ) );
check(
	'an ARGLESS `refs` step hands over nothing — it names no field to narrow against',
	arglessRefs[ arglessRefs.length - 1 ].props.context.state.src,
	undefined
);

// A `terms` step is the one that still names nothing: its argument is a taxonomy and what
// it produces is a term, which is the KIND axis the Location preset already answers. This
// is the contrast row that keeps the rule readable as "what the predecessor SAYS" rather
// than "every step with an argument".
const afterTermsArg = fieldPickersIn( renderPinChainWithPicker( [
	{ slug: 'terms', arg: 'department', limit: null },
	{ slug: 'refs', arg: 'lead_ref', limit: null }
] ) );
check(
	'a step after a `terms` step gets nothing — a taxonomy names a kind, not an entity',
	afterTermsArg[ afterTermsArg.length - 1 ].props.context.state.src,
	undefined
);

// A `rows` STEP names what it resolved to — the property the root, `rows` and `refs` share
// and `terms` lacks. So its successor is handed it at ANY position: the rule is what the
// predecessor SAYS, never how far along it sits, and the rows above are the contrast that
// makes that readable — same position, different predecessor, different answer.
const afterRowsArg = fieldPickersIn( renderPinChainWithPicker( [
	{ slug: 'rows', arg: 'duty_roster', limit: null },
	{ slug: 'rows', arg: 'shifts', limit: null }
] ) );
check(
	'a step after a `rows` step gets that repeater as a `src` token',
	afterRowsArg.length === 2 && afterRowsArg[ 1 ].props.context.state.src,
	'rows,duty_roster'
);
check(
	"...carrying the successor's own field key, as the root hand-off does",
	afterRowsArg[ 1 ].props.context.state.key,
	'shifts'
);
check(
	'...and the `rows` step at position 0 gets nothing — it HAS no predecessor',
	afterRowsArg[ 0 ].props.context.state.src,
	undefined
);

// Position 3, behind two hops that name nothing, still gets its IMMEDIATE predecessor.
const deepAfterRows = fieldPickersIn( renderPinChainWithPicker( [
	{ slug: 'term', arg: '34', limit: null },
	{ slug: 'refs', arg: 'dept_lead', limit: null },
	{ slug: 'rows', arg: 'team_members', limit: null },
	{ slug: 'refs', arg: 'lead_ref', limit: null }
] ) );
check(
	'a step deep in a chain reads its immediate predecessor, not the root',
	deepAfterRows[ deepAfterRows.length - 1 ].props.context.state.src,
	'rows,team_members'
);

// An ARGLESS `rows` names no repeater, so it hands over nothing — the same test the root
// arm applies, asked at the other naming position.
const arglessRows = fieldPickersIn( renderPinChainWithPicker( [
	{ slug: 'rows' },
	{ slug: 'refs', arg: 'lead_ref', limit: null }
] ) );
check(
	'an ARGLESS `rows` step hands over nothing — it names no repeater to narrow against',
	arglessRows[ arglessRows.length - 1 ].props.context.state.src,
	undefined
);

const unpinnedStepArg = fieldPickersIn( renderPinChainWithPicker( [
	{ slug: 'current' },
	{ slug: 'refs', arg: 'dept_lead', limit: null }
] ) );
check(
	'an ARGLESS root hands over no pin — `current` has no entity to narrow against',
	unpinnedStepArg[ 0 ].props.context.state.src,
	undefined
);

// ── TABLE COLUMNS: hang off the tag's source ─────────────────────────────────────────
//
// A column's chain continues the TAG's: its first-position steps and its pickers read off the
// container chain's tail. Its wire is stated root-first (`inherit;<step>`), a hand-written
// `src(same)` expands, and the carry-over is a COPY entry rather than `same`.
const TCOL = rep.foldConfig( { fold: Object.assign( {}, CHAIN_FOLD, {
	container: 'table', tagSource: true, sameReadsParent: true, unbounded: true, combining: true, min: 2, max: 10, defaultRoot: 'inherit',
	stepGroup: 'Starting from Tag Source', flatAxes: [],
	// `post` DECLARES its argument here, so a pinned parent root can be the predecessor.
	srcRows: TABLE_ROOTS.map( function ( r ) { return 'post' === r.value ? Object.assign( {}, r, { arg: { kind: 'post', label: 'Post' } } ) : r; } ),
	srcRowsWithSame: []
} ) } );
const emitCol = function ( chain ) { return fold.emitChain( chain, 1 ); };
const parsedCol = function ( wire ) { return wire ? fold.parseChain( wire ) : []; };

check( 'seed: a new column stores a pending keyed read and an EMPTY chain', fold.emitSlot( rep.seedSlot( TCOL ) ), 'use(key)' );
check( 'a fixed column with no text typed serializes the pending spelling', fold.emitSlot( { header: null, type: null, chain: [], read: { kind: 'fixed', text: '' }, opts: {}, extra: [] } ), 'use(fixed)' );
check( 'seed (join, unchanged): `src(same)`', fold.emitSlot( rep.seedSlot( COMBINING ) ), 'src(same)' );

check( 'canonical: a step-first chain gains `inherit;`', emitCol( rep.columnChain( parsedCol( 'refs,x' ), 2, {}, TCOL ) ), 'inherit;refs,x' );
check( 'canonical: a lone `inherit` strips', emitCol( rep.columnChain( parsedCol( 'inherit' ), 2, {}, TCOL ) ), '' );
check( 'canonical: `current` root is kept', emitCol( rep.columnChain( parsedCol( 'current;refs,x' ), 2, {}, TCOL ) ), 'current;refs,x' );
check( 'canonical: `src(same)` at column 1 is the row', emitCol( rep.columnChain( parsedCol( 'same' ), 1, {}, TCOL ) ), '' );
check(
	'canonical: `src(same)` expands to the previous column\'s chain, resolving back through `same`',
	emitCol( rep.columnChain( parsedCol( 'same' ), 3, { A: 'src(current;refs,x);key(a)', B: 'src(same);key(b)' }, TCOL ) ),
	'current;refs,x'
);
check(
	'canonical: steps after `same` follow the expansion',
	emitCol( rep.columnChain( parsedCol( 'same;terms,category' ), 2, { A: 'src(refs,x);key(a)' }, TCOL ) ),
	'inherit;refs,x;terms,category'
);
check( 'no flat era: a table column recovers nothing from flat keys', rep.readSlot( 1, { src: 'rows,team', key: 'name' }, TCOL ), null );
check( 'no flat era: and owns no legacy key to delete', rep.legacyKeys( 1, TCOL ).join(), '' );

function renderColumn( chain, parentChain, copyChain, onChange ) {
	const prior = global.window.bwsFieldComboControl;
	global.window.bwsFieldComboControl = FIELD_COMBO_STUB;
	try {
		return rep.chainSteps( {
			conf: TCOL,
			chain: chain,
			onChange: onChange || function () {},
			sameOnEmpty: false,
			slotNoun: 'column',
			parentChain: parentChain,
			copyChain: copyChain,
			stepContext: function ( stepObj ) { return { state: { key: stepObj.arg || '' }, setState: function () {} }; }
		} );
	} finally {
		if ( prior === undefined ) { delete global.window.bwsFieldComboControl; } else { global.window.bwsFieldComboControl = prior; }
	}
}
const colMenu = function ( nodes ) { return rowsOf( selectsIn( nodes )[ 0 ] ).map( function ( r ) { return r.value; } ); };

const copyFrom = parsedCol( 'inherit;refs,lead' );
// Red if the label is typed out again instead of taking the noun.
[ 'column', 'field' ].forEach( function ( noun ) {
	const menu = rowsOf( selectsIn( rep.chainSteps( { conf: TCOL, chain: [], onChange: function () {}, slotNoun: noun, copyChain: copyFrom } ) )[ 0 ] );
	check(
		'copy entry: worded with the slot noun (' + noun + ')',
		menu.filter( function ( r ) { return '(copy)' === r.value; } )[ 0 ].label,
		'column' === noun ? 'Copy Previous Column\'s Source' : 'Copy Previous Field\'s Source'
	);
} );
check(
	'copy entry: right after the steps, ahead of the other roots',
	colMenu( renderColumn( [], [], copyFrom ) ).join( ',' ),
	[ 'inherit' ].concat( TCOL.offer, [ '(copy)', 'current', 'post', 'site', 'ext' ] ).join( ',' )
);
check( 'copy entry: absent when the previous chain is empty', colMenu( renderColumn( [], [], [] ) ).indexOf( '(copy)' ), -1 );
check( 'copy entry: absent with no previous column', colMenu( renderColumn( [], [], null ) ).indexOf( '(copy)' ), -1 );
let copied = null;
selectsIn( renderColumn( parsedCol( 'current' ), [], copyFrom, function ( c ) { copied = c; } ) )[ 0 ].onChange( '(copy)' );
check( 'copy entry: selecting it writes a COPY of the previous chain', emitCol( copied ), 'inherit;refs,lead' );
check( '...a copy, not the same object', copied !== copyFrom && copied[ 1 ] !== copyFrom[ 1 ], true );

check(
	'first-position steps run off the parent tail (a `rows` tail is a meta_row: no `terms`)',
	colMenu( renderColumn( [], parsedCol( 'rows,team_members' ), null ) ).indexOf( 'terms' ),
	-1
);
check(
	'...and every step is offered off a render-time parent',
	colMenu( renderColumn( [], [], null ) ).indexOf( 'terms' ) !== -1,
	true
);
const colPickers = fieldPickersIn( renderColumn( parsedCol( 'inherit;refs,lead_ref' ), parsedCol( 'rows,team_members' ), null ) );
check( 'a step after `inherit` reads the parent tail as its predecessor', colPickers[ 0 ] && colPickers[ 0 ].props.context.state.src, 'rows,team_members' );
const colRootPickers = fieldPickersIn( renderColumn( parsedCol( 'inherit;refs,lead_ref' ), parsedCol( 'post,34' ), null ) );
check( '...a declaring parent ROOT counts as that predecessor', colRootPickers[ 0 ] && colRootPickers[ 0 ].props.context.state.src, 'post,34' );

const readCtx = function ( chainWire, parentWire ) {
	const slot = { header: null, type: null, chain: parsedCol( chainWire ), read: { kind: 'key', field: 'name' }, opts: {}, extra: [] };
	return rep.fieldContext( slot, function () {}, parentWire === null ? void 0 : parsedCol( parentWire ) ).state.src;
};
check( 'read picker: a bare column opens on the tag chain\'s tail', readCtx( '', 'rows,team_members' ), 'rows,team_members' );
check( 'read picker: unnarrowed when the tail is render-time', readCtx( '', '' ), undefined );
check( 'read picker: a column\'s own hop wins', readCtx( 'inherit;refs,lead_ref', 'rows,team_members' ), 'refs,lead_ref' );
check( 'read picker (join, unchanged): no parent, no tail', readCtx( '', null ), undefined );

// ── The header control: table slots only, writing the slot's `header` token ──────────
const keyedNodes = function ( node, key, out ) {
	out = out || [];
	if ( Array.isArray( node ) ) { node.forEach( function ( n ) { keyedNodes( n, key, out ); } ); return out; }
	if ( node && 'object' === typeof node ) {
		if ( node.props && node.props.key === key ) { out.push( node ); }
		keyedNodes( node.children, key, out );
		if ( node.props ) { keyedNodes( node.props.children, key, out ); }
	}
	return out;
};
const HDR_OPT = { label: 'Header', help: 'Text for this column\'s heading cell.' };
const HDR_CONF = rep.foldConfig( { fold: Object.assign( {}, CHAIN_FOLD, {
	container: 'table', tagSource: true, sameReadsParent: true, unbounded: true, combining: true, min: 2, max: 10, defaultRoot: 'inherit', flatAxes: [],
	srcRows: TABLE_ROOTS, srcRowsWithSame: [], headerOption: HDR_OPT
} ) } );
const renderPanel = function ( conf, state, setState ) {
	const prior = global.window.bwsFieldComboControl;
	global.window.bwsFieldComboControl = FIELD_COMBO_STUB;
	try {
		return rep.SlotFoldControl( { optionKey: 'A', label: 'Column A', conf: conf, context: { state: state, setState: setState || function () {} } } );
	} finally {
		if ( prior === undefined ) { delete global.window.bwsFieldComboControl; } else { global.window.bwsFieldComboControl = prior; }
	}
};
const hdrState = { A: 'header(Name);key(name)', B: 'key(x)' };
const hdrGroup = keyedNodes( renderPanel( HDR_CONF, hdrState ), 'headergroup' );
check( 'header control: a table slot offers it', hdrGroup.length, 1 );
const hdrInput = keyedNodes( hdrGroup, 'header' )[ 0 ];
check( 'header control: shows the slot\'s header', hdrInput && hdrInput.props.value, 'Name' );
// A free-text field's help is [ status span, help span ]; the status span holds the draft notice.
const helpPart = function ( panel, i ) {
	return keyedNodes( panel, 'header' )[ 0 ].props.help.children[ i ];
};
check( 'header control: help arrives from the shipped config', hdrInput && hdrInput.props.help.children[ 1 ].children[ 0 ], HDR_OPT.help );
let wrote = null;
const hdrWrite = keyedNodes( renderPanel( HDR_CONF, hdrState, function ( s ) { wrote = s; } ), 'header' )[ 0 ];
hdrWrite.props.onChange( 'City' );
check( 'header control: typing writes the token and keeps the rest of the slot', wrote && wrote.A, 'header(City);key(name)' );
hdrWrite.props.onChange( '' );
check( 'header control: clearing drops the token entirely', wrote && wrote.A, 'key(name)' );
// Text whose brackets pair up in neither pair cannot be stored: the field holds it as a
// draft with a notice and writes nothing, and the next text that can be stored clears both.
hookCell = {};
wrote = null;
const hdrDraftRender = function () {
	return renderPanel( HDR_CONF, hdrState, function ( s ) { wrote = s; } );
};
keyedNodes( hdrDraftRender(), 'header' )[ 0 ].props.onChange( 'Price ( [' );
const hdrHeld = hdrDraftRender();
check( 'header draft: unstorable text writes nothing', wrote, null );
check( 'header draft: the field keeps showing what was typed', keyedNodes( hdrHeld, 'header' )[ 0 ].props.value, 'Price ( [' );
check( 'header draft: a notice says it is not saved', helpPart( hdrHeld, 0 ).children[ 0 ] !== '', true );
check( 'header draft: the notice sits in a status region', helpPart( hdrHeld, 0 ).props.role, 'status' );
check( 'header draft: the input is marked invalid', keyedNodes( hdrHeld, 'header' )[ 0 ].props[ 'aria-invalid' ], true );
check( 'header draft: the help stays for screen readers only', helpPart( hdrHeld, 1 ).props.className, 'screen-reader-text' );
// Another control's write to the same slot keeps the draft, over the value it wrote.
const limitControl = function ( node ) {
	if ( Array.isArray( node ) ) { return node.reduce( function ( hit, n ) { return hit || limitControl( n ); }, null ); }
	if ( ! node || 'object' !== typeof node ) { return null; }
	return node.props && 'Limit results' === node.props.label ? node : limitControl( node.children );
};
const heldCell = hookCell;
hookCell = {};
const hdrListState = { A: 'header(Name);src(refs,office);key(name)', B: 'key(x)' };
let hdrNext = null;
const hdrList = function ( state ) {
	return renderPanel( HDR_CONF, state, function ( s ) { hdrNext = s; } );
};
keyedNodes( hdrList( hdrListState ), 'header' )[ 0 ].props.onChange( 'Price ( [' );
limitControl( hdrList( hdrListState ) ).props.onChange( '2' );
check( 'header draft: another control still writes the slot', hdrNext && hdrNext.A, 'header(Name);src(inherit;refs,office,limit[2]);key(name)' );
check( 'header draft: and the draft stays over the new value', keyedNodes( hdrList( hdrNext ), 'header' )[ 0 ].props.value, 'Price ( [' );
hookCell = heldCell;
// The component is reused by option key, so a held draft must not outlive the stored value
// it was typed against (a removal slides the next slot's value into this key).
const hdrMoved = renderPanel( HDR_CONF, { A: 'header(City);key(city)', B: 'key(x)' } );
check( 'header draft: a changed stored value drops the draft', keyedNodes( hdrMoved, 'header' )[ 0 ].props.value, 'City' );
check( 'header draft: and shows no notice', helpPart( hdrMoved, 0 ).children[ 0 ], '' );
keyedNodes( hdrHeld, 'header' )[ 0 ].props.onChange( 'Price (' );
const hdrSaved = hdrDraftRender();
check( 'header draft: storable text writes in the pair that keeps it', wrote && wrote.A, 'header[Price (];key(name)' );
check( 'header draft: and the notice goes', helpPart( hdrSaved, 0 ).children[ 0 ], '' );
check( 'header draft: and the help shows again', helpPart( hdrSaved, 1 ).props.className, void 0 );
hookCell = null;
check( 'header control: absent on a {{join}} slot', keyedNodes( renderPanel( COMBINING, { A: 'key(name)', B: 'key(x)' } ), 'headergroup' ).length, 0 );

// ── The field-label action: offers the picked field's label as the column header ─────
// One link, shown only while the header differs from the label (the picker's row already
// names it). WHICH label is the picker's reach rule (field-combo-control-test.js §F6 owns
// it); here a stub answers from a map and records the context it was asked with, which
// is the action's whole hand-off.
const LBL_OPT = Object.assign( {}, HDR_OPT, { labelApply: 'USE[%s]' } );
const LBL_CONF = rep.foldConfig( { fold: Object.assign( {}, HDR_CONF, { container: 'table', tagSource: true, sameReadsParent: true, unbounded: true, headerOption: LBL_OPT, flatAxes: [],
	readRows: [ { value: 'key', label: 'Field' } ], keyOption: { label: 'Field Key' } } ) } );
let lblAsked = null;
const lblRender = function ( labels, state, setState ) {
	FIELD_COMBO_STUB.reachableLabel = labels ? function ( env, ctxState, optionKey, field ) {
		lblAsked = { src: ctxState.src, optionKey: optionKey, field: field };
		return Object.prototype.hasOwnProperty.call( labels, field ) ? labels[ field ] : null;
	} : void 0;
	try {
		return renderPanel( LBL_CONF, state, setState );
	} finally {
		delete FIELD_COMBO_STUB.reachableLabel;
	}
};
const lblLink = function ( labels, state, setState ) {
	return keyedNodes( lblRender( labels, state, setState ), 'labelapply' )[ 0 ] || null;
};
const CITY = { city: 'City' };

let lblWrote = null;
const cityLink = lblLink( CITY, { A: 'key(city)', B: 'key(x)' }, function ( s ) { lblWrote = s; } );
check( 'label action: an unset header offers the label, in the shipped copy', cityLink && cityLink.children[ 0 ], 'USE[City]' );
check( 'label action: rendering writes nothing (not a placeholder, the header stays unset)', lblWrote, null );
cityLink.props.onClick();
check( 'label action: clicking writes the label as an ordinary header token', lblWrote && lblWrote.A, 'header(City);key(city)' );
check( 'label action: the header field carries the id the action returns focus to',
	( keyedNodes( lblRender( CITY, { A: 'key(city)', B: 'key(x)' } ), 'header' ).filter( function ( n ) { return n.props && n.props.id; } )[ 0 ] || { props: {} } ).props.id, 'bws-colheader-A' );
check( 'label action: absent while the header equals the label', lblLink( CITY, { A: 'header(City);key(city)', B: 'key(x)' } ), null );
check( '...and back when the author edits away', !! lblLink( CITY, { A: 'header(Town);key(city)', B: 'key(x)' } ), true );
check( 'label action: no restating line is drawn', keyedNodes( lblRender( CITY, { A: 'key(city)', B: 'key(x)' } ), 'labelnote' ).length, 0 );
check( 'label action: sits with the field picker, not in the header box', ( function () {
	const tree = lblRender( CITY, { A: 'key(city)', B: 'key(x)' } );
	return keyedNodes( keyedNodes( tree, 'readgroup' ), 'labelapply' ).length + '/' + keyedNodes( keyedNodes( tree, 'headergroup' ), 'labelapply' ).length;
}() ), '1/0' );
lblLink( CITY, { src: 'rows,team_members', A: 'key(city)', B: 'key(x)' } );
check( 'label action: asks with the picker own synthetic context (the inherited tail)', JSON.stringify( lblAsked ), JSON.stringify( { src: 'rows,team_members', optionKey: 'key', field: 'city' } ) );
lblLink( CITY, { src: 'rows,team_members', A: 'src(inherit;refs,lead);key(zip)', B: 'key(x)' } );
check( '...re-derived off the column own chain and field', JSON.stringify( lblAsked ), JSON.stringify( { src: 'refs,lead', optionKey: 'key', field: 'zip' } ) );
let oddWrote = null;
lblLink( { odd: 'A, b; (c)' }, { A: 'key(odd)', B: 'key(x)' }, function ( s ) { oddWrote = s; } ).props.onClick();
check( 'label action: a label holding wire punctuation round-trips through apply',
	oddWrote && ( rep.readSlot( 1, oddWrote, HDR_CONF ) || {} ).header, 'A, b; (c)' );
check( 'label action: absent when the rule returns no label', lblLink( CITY, { A: 'key(nope)', B: 'key(x)' } ), null );
check( 'label action: absent with no field picked', lblLink( CITY, { A: 'header(H)', B: 'key(x)' } ), null );
check( 'label action: absent with no picker (never a second copy of the rule)', lblLink( null, { A: 'key(city)', B: 'key(x)' } ), null );

// ── The fixed read's text box takes its label and help from the shipped config ──────
const FIXED_OPT = { label: 'Fixed Text', help: 'Text to show for each result found.', placeholder: '' };
const FIXED_CONF = rep.foldConfig( { fold: { container: 'join', combining: true, min: 2, max: 10, readRows: [ { value: 'fixed', label: 'Fixed' } ], fixedOption: FIXED_OPT } } );
check( 'fixed control: foldConfig carries fixedOption through', FIXED_CONF.fixedOption && FIXED_CONF.fixedOption.label, 'Fixed Text' );
const fixedBox = keyedNodes( renderPanel( FIXED_CONF, { A: 'fixed(Team)', B: 'key(x)' } ), 'readArg' )[ 0 ];
check( 'fixed control: the rendered text box shows that label', fixedBox && fixedBox.children[ 0 ].props.label, 'Fixed Text' );

// ── `parent` (FW-169): offered, argless, kind-preserving, never fanning ─────
//
// The step record is shaped as bws_fold_wire_vocabulary() ships it: `produces` is the
// `settles` marker, so the control must read the kind through the step rather than treat
// the marker as a kind of its own.
const MARKER = 'settles_at_render';
const PARENT_CONF = rep.foldConfig( { fold: Object.assign( {}, CHAIN_FOLD, {
	steps: Object.assign( {}, CHAIN_FOLD.steps, {
		parent: { label: 'Parent Post/Term', arg: '', accepts: [ 'post', 'term' ], produces: MARKER }
	} ),
	settles: MARKER,
	offer: [ 'terms', 'refs', 'rows', 'parent' ]
} ) } );
function renderParent( chain ) {
	return rep.chainSteps( {
		conf: PARENT_CONF,
		chain: chain,
		onChange: function () {},
		sameOnEmpty: false,
		slotNoun: 'attempt',
		stepContext: function () { return { state: {}, setState: function () {} }; }
	} );
}
const parentRow = rowsOf( selectsIn( renderParent( [] ) )[ 0 ] ).filter( function ( r ) { return 'parent' === r.value; } )[ 0 ];
check( 'parent: offered at position 0, in the existing Current Context group', parentRow && parentRow.group, 'Starting from Current Context' );
check( 'parent: labeled from the vocabulary', parentRow && parentRow.label, 'Parent Post/Term' );

const afterRefsParent = renderParent( [ { slug: 'refs', arg: 'office', limit: null }, { slug: 'parent', arg: null, limit: null } ] );
check( 'parent: a later step of the same offer is a plain row (no group)', rowsOf( selectsIn( afterRefsParent )[ 1 ] ).filter( function ( r ) { return r.group; } ).length, 0 );
check( 'parent: carries no Limit control, while the fanning step before it keeps its own', limitsIn( afterRefsParent ).length, 1 );
check( 'parent: renders no argument control (no field or taxonomy picker)', argsIn( afterRefsParent ).length, 1 );
check( 'parent: a complete step, so Add step is reachable', hasAddStep( afterRefsParent ), true );

// A limit stored on the step is not shown, and is not lost: the grammar carries it both ways.
const storedLimit = fold.parseChain( 'parent,limit(3)' );
check( 'parent: a stored limit(N) parses onto the step', String( storedLimit[ 0 ].limit ), '3' );
check( 'parent: ...and re-emits unchanged', fold.emitChain( storedLimit, 0 ), 'parent,limit(3)' );
check( 'parent: ...with no Limit control drawn for it', limitsIn( renderParent( storedLimit ) ).length, 0 );

// The kind it hands on is the kind it was given (BWS_FOLD_KIND_SETTLES_AT_RENDER): a
// `terms` step takes a post, so it is offered after posts-then-parent and refused after
// terms-then-parent. Read as its own kind, both would be refused.
check( 'parent: after a post it still hands a post on (terms is offered)',
	lastPickerValues( renderParent( [ { slug: 'refs', arg: 'office', limit: null }, { slug: 'parent', arg: null, limit: null } ] ) ).indexOf( 'terms' ) !== -1, true );
check( 'parent: after a term it still hands a term on (terms is refused)',
	lastPickerValues( renderParent( [ { slug: 'terms', arg: 'department', limit: null }, { slug: 'parent', arg: null, limit: null } ] ) ).indexOf( 'terms' ), -1 );
check( 'parent: off an ambient root nothing is guessed (terms is offered)',
	lastPickerValues( renderParent( [ { slug: 'parent', arg: null, limit: null } ] ) ).indexOf( 'terms' ) !== -1, true );
check( 'parent: it is refused off a site root, as the engine refuses it',
	lastPickerValues( renderParent( [ { slug: 'site', arg: null, limit: null }, { slug: 'refs', arg: 'partner', limit: null } ] ) ).indexOf( 'parent' ), -1 );

// The slot's READ picker is handed the whole chain when the terminal keeps its input's kind,
// because the terminal alone names nothing; any other terminal is untouched.
function readSrc( wire ) {
	const slot = { chain: fold.parseChain( wire ), read: null };
	return rep.fieldContext( slot, function () {}, void 0, PARENT_CONF ).state.src;
}
check( 'parent: the read picker sees the chain it settles through', readSrc( 'refs,office;parent' ), 'refs,office;parent' );
check( 'parent: ...and a non-preserving terminal is still just its own token', readSrc( 'refs,office' ), 'refs,office' );

// Only slot A carries the fold config; a later slot reads it through `foldFrom`. Driven through
// the registered filter, because that call site is the seam a later slot depends on.
function confOf( key, options ) {
	return filters[ 'bws/slot-fold-control' ]( { key: key }, options, {} ).props.conf;
}
const LEAD = { type: 'bws-slot-fold', fold: { container: 'table', noun: 'column', max: 10 } };
const FOLLOWER = { type: 'bws-slot-fold', foldFrom: 'A' };
check( 'foldFrom: slot A reads its own config', confOf( 'A', { A: LEAD, B: FOLLOWER } ).noun, 'column' );
const FOLLOWED = confOf( 'B', { A: LEAD, B: FOLLOWER } );
check( 'foldFrom: slot B reads slot A\'s config', [ FOLLOWED.noun, FOLLOWED.container, FOLLOWED.max ].join(), 'column,table,10' );
check( 'foldFrom: a pointer to nothing stays renderable on the inert defaults', confOf( 'B', { B: FOLLOWER } ).container, 'join' );
check( 'foldFrom: no config and no pointer stays renderable too', confOf( 'B', { B: { type: 'bws-slot-fold' } } ).container, 'join' );

// ── Per-slot datetime reads (try_datetime, fold `perSlotReads`) ─────────────────────
// Each slot card mounts the base tag's datetime read control (a stub here: it is mounted
// through createElement, never called, so its per-slot hooks are real in the editor). The
// stub's `props.context` IS the hand-off under test: the control sees a synthetic
// {state, setState} presenting the slot's chain preset and its `key`/`use`, and everything
// it writes comes back as the slot's read tokens, with the rest of the slot left alone.
// What the REAL control does with that context is slot-fold-picker-seam-test.js's.
const READS_STUB = function DatetimeReadControlStub() {};
const SAME_LABEL = 'Same as Previous Slot';
const READS_OPT = {
	label: 'Date/Time Field Key',
	readLabel: 'Date/Time Read',
	sameLabel: SAME_LABEL,
	reads: [ { value: 'key', label: 'Date/Time Field' }, { value: 'now', label: 'Current Date/Time' } ],
	max: 2
};
const READS = rep.foldConfig( { fold: Object.assign( {}, CHAIN_FOLD, { perSlotUse: false, perSlotReads: true, readsOption: READS_OPT } ) } );

function renderSlotReads( slotKey, state, setState ) {
	const prior = global.window.bwsDatetimeReadControl;
	global.window.bwsDatetimeReadControl = READS_STUB;
	try {
		return rep.SlotFoldControl( { optionKey: slotKey, label: 'Attempt ' + slotKey, conf: READS, context: { state: state, setState: setState || function () {} } } );
	} finally {
		if ( prior === undefined ) { delete global.window.bwsDatetimeReadControl; } else { global.window.bwsDatetimeReadControl = prior; }
	}
}
function readsNode( slotKey, state, setState ) {
	return keyedNodes( renderSlotReads( slotKey, state, setState ), 'reads' )[ 0 ] || null;
}
/** Commit through the slot's read control, returning the whole state it wrote. */
function commitReads( slotKey, state, upd ) {
	let wrote = null;
	readsNode( slotKey, state, function ( s ) { wrote = s; } ).props.context.setState( upd );
	return wrote;
}

check( 'reads: foldConfig carries perSlotReads and the whole reads definition', [ READS.perSlotReads, READS.readsOption && READS.readsOption.label ].join(), 'true,Date/Time Field Key' );
check( 'reads: the slot read is mounted as the datetime read control, once', keyedNodes( renderSlotReads( 'A', { A: 'key(a)', B: 'use(same)' } ), 'reads' ).length, 1 );
check( 'reads: ...and it is the control, not a function call (per-slot hooks)', ( readsNode( 'A', { A: 'key(a)', B: 'use(same)' } ) || {} ).type === READS_STUB, true );
check( 'reads: no field picker or kind select beside it', keyedNodes( renderSlotReads( 'A', { A: 'key(a)', B: 'use(same)' } ), 'read' ).length, 0 );
check( 'reads: "Same as previous slot" is offered at slot 2+ ...', readsNode( 'B', { A: 'key(a)', B: 'use(same)' } ).props.cfg.sameLabel, SAME_LABEL );
check( '...and never at slot A', !! readsNode( 'A', { A: 'key(a)', B: 'use(same)' } ).props.cfg.sameLabel, false );

// What the control is shown.
const ctxOf = function ( slotKey, state ) { return readsNode( slotKey, state ).props.context.state; };
check( 'reads: the control sees the slot\'s key and use', JSON.stringify( [ ctxOf( 'A', { A: 'key(a;b);use(key;now)', B: 'use(same)' } ).key, ctxOf( 'A', { A: 'key(a;b);use(key;now)', B: 'use(same)' } ).use ] ), JSON.stringify( [ 'a;b', 'key;now' ] ) );
check( 'reads: a slot 2+ with no read tokens shows as carrying (use same)', ctxOf( 'B', { A: 'key(a)', B: 'src(refs,office)' } ).use, 'same' );
check( 'reads: ...and so does one not on the wire at all', ctxOf( 'B', { A: 'key(a)' } ).use, 'same' );
check( 'reads: slot A with no read tokens shows as no read', JSON.stringify( [ ctxOf( 'A', { A: 'src(refs,office)', B: 'use(same)' } ).key, ctxOf( 'A', { A: 'src(refs,office)', B: 'use(same)' } ).use ] ), JSON.stringify( [ undefined, undefined ] ) );
check( 'reads: the slot\'s chain reaches the control as its source preset', ctxOf( 'A', { A: 'src(refs,office);key(a)', B: 'use(same)' } ).src, 'refs,office' );

// What it writes back: only the slot's read tokens.
check( 'reads: editing the field rewrites only the read tokens (src and others survive)',
	commitReads( 'A', { A: 'src(refs,office);key(a);linkTo(permalink)', B: 'use(same)' }, { src: 'refs,office', key: 'b' } ).A, 'src(refs,office);key(b);linkTo(permalink)' );
check( 'reads: a verb read writes the whole use list beside key',
	JSON.stringify( ( function () { const r = fold.parseSlot( commitReads( 'A', { A: 'src(refs,office);key(a)', B: 'use(same)' }, { key: 'b', use: 'key;now' } ).A, 'try', true ).read; return [ r.key, r.use ]; }() ) ),
	JSON.stringify( [ 'b', 'key;now' ] ) );
check( 'reads: the other slots are untouched by one slot\'s edit', commitReads( 'A', { A: 'key(a)', B: 'src(refs,x);key(z)' }, { key: 'b' } ).B, 'src(refs,x);key(z)' );
check( 'reads: choosing "Same as previous slot" writes use(same) and keeps the source', commitReads( 'B', { A: 'key(a)', B: 'src(refs,x);key(z)' }, { use: 'same' } ).B, 'src(refs,x);use(same)' );
check( 'reads: an emptied read at slot 2+ is use(key), never nothing (nothing = carry)', commitReads( 'B', { A: 'key(a)', B: 'src(refs,x);key(z)' }, {} ).B, 'src(refs,x);use(key)' );
check( 'reads: an emptied read at slot A writes no read token', commitReads( 'A', { A: 'src(refs,x);key(z)', B: 'use(same)' }, {} ).A, 'src(refs,x)' );
check( 'reads: an emptied slot A with nothing else deletes its key', 'A' in commitReads( 'A', { A: 'key(z)', B: 'use(same)' }, {} ), false );

// Add and remove.
check( 'reads: a new slot is seeded src(same);use(same)', fold.emitSlot( rep.seedSlot( READS ) ), 'src(same);use(same)' );
const REMOVE_READS = [
	[ 'removing A when B states no read: B takes A\'s explicit read', { A: 'key(a)', B: 'src(refs,x)' }, 1, 'A:src(refs,x);key(a)' ],
	[ 'removing A when B says use(same): B takes A\'s explicit read', { A: 'key(a;b)', B: 'src(refs,x);use(same)' }, 1, 'A:src(refs,x);key(a;b)' ],
	[ 'removing A: a verb read is carried whole (key and use)', { A: 'key(a);use(key;now)', B: 'use(same)' }, 1, 'A:use(key;now);key(a)' ],
	[ 'removing A when B has its own read: B keeps it', { A: 'key(a)', B: 'key(b)' }, 1, 'A:key(b)' ],
	[ 'removing B when C carried: C takes B\'s explicit read', { A: 'key(a)', B: 'key(b)', C: 'use(same)' }, 2, 'A:key(a) | B:key(b)' ],
	[ 'removing A when A had no read and B carried: B stays read-less', { A: 'src(refs,y)', B: 'src(refs,x)' }, 1, 'A:src(refs,x)' ]
];
REMOVE_READS.forEach( function ( c ) {
	check( 'reads: ' + c[ 0 ], show( rep.removeSlotFrom( c[ 2 ], c[ 1 ], rep.slotCount( c[ 1 ], READS ), READS ), READS ), c[ 3 ] );
} );

// The advisory counts a datetime slot as having a read axis.
const advisoryOf = function ( slotKey, state ) {
	const adv = keyedNodes( renderSlotReads( slotKey, state ), 'adv' )[ 0 ];
	return adv ? adv.children[ 0 ] : null;
};
check( 'reads: the advisory names the read axis (not the source-only wording)', advisoryOf( 'B', { A: 'key(a)', B: 'src(same);use(same)' } ), 'Both the source and the field carry over until you change one of them.' );
check( 'reads: a carried read with a new source reads as "Varies: source"', advisoryOf( 'B', { A: 'key(a)', B: 'src(refs,x)' } ), 'Varies: source (field carries over)' );

// ── Focus after a button that removes itself ──────────────────────────────────
// Add, Remove, Add step and Remove step each unmount the button pressed; the control asks
// window.bwsFocusAfter to put focus back. WHERE it lands in a browser is measured in the
// testbed editor (docs/editor-controls.md); this pins what each button asks for, and that
// the markers the asks name are on the page.
const focusAsked = [];
const realFocusRequest = global.window.bwsFocusAfter.request;
global.window.bwsFocusAfter.request = function ( scope, names ) { focusAsked.push( [ scope, names ].join( ' ' ) ); };
const lastFocusAsk = function () { return focusAsked[ focusAsked.length - 1 ]; };
const renderSlotKey = function ( conf, key, state, setState ) {
	const prior = global.window.bwsFieldComboControl;
	global.window.bwsFieldComboControl = FIELD_COMBO_STUB;
	try {
		return rep.SlotFoldControl( { optionKey: key, label: 'Slot ' + key, conf: conf, context: { state: state, setState: setState || function () {} } } );
	} finally {
		if ( prior === undefined ) { delete global.window.bwsFieldComboControl; } else { global.window.bwsFieldComboControl = prior; }
	}
};
const THREE = { A: 'key(a)', B: 'key(b)', C: 'key(c)' };

keyedNodes( renderSlotKey( COMBINING, 'C', THREE ), 'addslot' )[ 0 ].props.onClick();
check( 'focus: Add slot at three asks for the fourth', lastFocusAsk(), 'slot entry-3,first' );
keyedNodes( renderSlotKey( COMBINING, 'A', THREE ), 'rm' )[ 0 ].props.onClick();
check( 'focus: Remove on slot A of three asks for the slot that took its place', lastFocusAsk(), 'slot entry-0,add,first' );
keyedNodes( renderSlotKey( COMBINING, 'C', THREE ), 'rm' )[ 0 ].props.onClick();
check( 'focus: Remove on the LAST slot asks for the one before it', lastFocusAsk(), 'slot entry-1,add,first' );
keyedNodes( renderSlotKey( COMBINING, 'B', { A: 'key(a)', B: 'key(b)' } ), 'rm' )[ 0 ].props.onClick();
check( 'focus: Remove at the floor of two asks for slot B, which stays', lastFocusAsk(), 'slot entry-1,add,first' );

const slotRoot = renderSlotKey( COMBINING, 'B', THREE );
check( 'focus: a slot is marked as an entry by its own position', slotRoot.props[ 'data-bws-focus' ], 'slot:entry-1' );
check( 'focus: the slot wrapper is display: contents, so marking it leaves the flat layout of the option column as it was', slotRoot.props.style.display, 'contents' );
check( 'focus: Add carries its own marker', keyedNodes( renderSlotKey( COMBINING, 'C', THREE ), 'addslot' )[ 0 ].props[ 'data-bws-focus' ], 'slot:add' );
check( 'focus: slot Remove is skipped when focus looks for a first control', keyedNodes( slotRoot, 'rm' )[ 0 ].props[ 'data-bws-skip-focus' ], true );

const twoStep = function () {
	return rep.chainSteps( { conf: CHAIN_CONF, chain: [ rep.step( 'refs', 'lead' ), rep.step( 'terms', 'category' ) ], onChange: function () {},
		sameOnEmpty: false, slotNoun: 'attempt', focusScope: 'chain-A', stepContext: function () { return { state: {}, setState: function () {} }; } } );
};
keyedNodes( twoStep(), 'rm' )[ 0 ].props.onClick();
check( 'focus: Remove step on the first of two asks for the survivor', lastFocusAsk(), 'chain-A entry-0,add,first' );
keyedNodes( twoStep(), 'rm' )[ 1 ].props.onClick();
check( 'focus: Remove step on the second of two asks for the first', lastFocusAsk(), 'chain-A entry-0,add,first' );
const focusOneStep = rep.chainSteps( { conf: CHAIN_CONF, chain: [ rep.step( 'refs', 'lead' ) ], onChange: function () {}, sameOnEmpty: false, slotNoun: 'attempt',
	focusScope: 'chain-A', stepContext: function () { return { state: {}, setState: function () {} }; } } );
keyedNodes( focusOneStep, 'addstep' )[ 0 ].children[ 0 ].props.onClick();
check( 'focus: Add step asks for the step it created', lastFocusAsk(), 'chain-A entry-1,first' );
check( 'focus: each step is marked as an entry', keyedNodes( twoStep(), 'step-1' )[ 0 ].props[ 'data-bws-focus' ], 'chain-A:entry-1' );
check( 'focus: step Remove is skipped when focus looks for a first control', keyedNodes( twoStep(), 'rm' )[ 0 ].props[ 'data-bws-skip-focus' ], true );

global.window.bwsFocusAfter.request = realFocusRequest;

// =========================================================================
// MEDIA ROOT (FW-197): a no-step root with the media-library picker as its argument
// =========================================================================
// The root declares `bws-media-picker` and ships in `noStepRoots`; the control looks the
// picker up by that NAME (window.bwsRootArgControls) and offers no step after it, filled
// or not. `media` is deliberately absent from `roots` (the parse-time kinds): a kind there
// would offer the steps the engine refuses, so the suppression is its own vocabulary key.
console.log( '\nmedia root (FW-197)' );

const MEDIA_ARG = { label: 'Media', control: 'bws-media-picker', argless: 'refuse', kind: 'post' };
const MEDIA_CONF = rep.foldConfig( { fold: Object.assign( {}, CHAIN_FOLD, {
	roots: { site: 'site', term: 'term', post: 'post' },
	noStepRoots: [ 'media' ],
	srcRows: [
		{ value: 'current', label: 'Current' },
		{ value: 'post', label: 'Post', arg: { label: 'Post', control: 'bws-entity-picker', argless: 'refuse', kind: 'post' } },
		{ value: 'media', label: 'Specific Media Item', arg: MEDIA_ARG }
	]
} ) } );
const MEDIA_PICKER_STUB = {};
function renderMedia( chain ) {
	const prior = global.window.bwsRootArgControls;
	global.window.bwsRootArgControls = { 'bws-media-picker': MEDIA_PICKER_STUB };
	try {
		return rep.chainSteps( {
			conf: MEDIA_CONF, chain: chain, onChange: function () {}, sameOnEmpty: false, slotNoun: 'attempt',
			stepContext: function () { return { state: {}, setState: function () {} }; }
		} );
	} finally {
		if ( prior === undefined ) { delete global.window.bwsRootArgControls; } else { global.window.bwsRootArgControls = prior; }
	}
}
check( 'foldConfig carries the no-step roots', JSON.stringify( MEDIA_CONF.noStepRoots ), '["media"]' );
check( 'foldConfig defaults it to none', JSON.stringify( rep.foldConfig( { fold: CHAIN_FOLD } ).noStepRoots ), '[]' );

const mediaEmpty = renderMedia( [ rep.step( 'media', null ) ] );
const mediaPicker = pickerIn( mediaEmpty, MEDIA_PICKER_STUB );
check( 'the media root mounts the control it DECLARES (the media-library picker)', !! mediaPicker, true );
check( '...handed the row\'s own label', mediaPicker && mediaPicker.props.label, 'Media' );
check( 'an empty media root is warned', hasKey( mediaEmpty, 'rootargwarn' ), true );
check( '...and offers no Add step', hasKey( mediaEmpty, 'addstep' ), false );

const mediaFilled = renderMedia( [ rep.step( 'media', '57' ) ] );
check( 'a filled media root carries its attachment id to the picker', pickerIn( mediaFilled, MEDIA_PICKER_STUB ).props.value, '57' );
check( '...is not warned', hasKey( mediaFilled, 'rootargwarn' ), false );
check( '...and STILL offers no Add step: no step may follow a media root', hasKey( mediaFilled, 'addstep' ), false );
// Contrast: the same config's `post` root, filled, still offers Add step (the suppression is the media root's alone).
const postFilled = renderMedia( [ rep.step( 'post', '12' ) ] );
check( 'a filled post root on the same config still offers Add step', hasKey( postFilled, 'addstep' ), true );

// ── A media root hides the slot's Field group and strips its read (FW-197, spec 12/13) ──
// The item IS the read, so a `try_image` slot rooted at media offers no Field select and no
// field picker; switching TO media drops the slot's read, switching away leaves it absent
// (slot 1's default field, a later slot's carry-over).
console.log( '\nmedia root: slot Field group' );
const TRY_IMAGE_CONF = rep.foldConfig( { fold: Object.assign( {}, MEDIA_CONF_FOLD(), {
	readRows: [ { value: 'key', label: 'Field' }, { value: 'featured', label: 'Featured Image' } ],
	readRowsWithSame: [ { value: 'same', label: 'Same as Previous' }, { value: 'key', label: 'Field' }, { value: 'featured', label: 'Featured Image' } ],
	readLabel: 'Image Field',
	defaultRead: 'key',
	keyOption: { label: 'Field Key' },
	fixedReadRoots: [ 'media' ]
} ) } );
function MEDIA_CONF_FOLD() {
	return Object.assign( {}, CHAIN_FOLD, {
		roots: { site: 'site' },
		noStepRoots: [ 'media' ],
		srcRows: [
			{ value: 'current', label: 'Current' },
			{ value: 'media', label: 'Specific Media Item', arg: MEDIA_ARG }
		]
	} );
}
check( 'foldConfig carries the fixed-read roots', JSON.stringify( TRY_IMAGE_CONF.fixedReadRoots ), '["media"]' );
check( '...and defaults them to none', JSON.stringify( rep.foldConfig( { fold: CHAIN_FOLD } ).fixedReadRoots ), '[]' );
global.window.bwsRootArgControls = { 'bws-media-picker': MEDIA_PICKER_STUB };
const readGroups = function ( state, key ) { return keyedNodes( renderSlotKey( TRY_IMAGE_CONF, key || 'A', state ), 'readgroup' ).length; };
check( 'a non-media slot shows the Field group', readGroups( { A: 'src(current);key(hero)', B: 'src(same)' } ), 1 );
check( 'a media-rooted slot 1 hides it', readGroups( { A: 'src(media,57)', B: 'src(same)' } ), 0 );
check( '...and a media-rooted slot 2 hides it', readGroups( { A: 'key(hero)', B: 'src(media,57)' }, 'B' ), 0 );
check( '...an empty media root too (picked, no item yet)', readGroups( { A: 'src(media)', B: 'src(same)' } ), 0 );
check( 'a slot 2 that is NOT media keeps it beside a media slot 1', readGroups( { A: 'src(media,57)', B: 'src(current)' }, 'B' ), 1 );
let mediaWrote = null;
const toMedia = function ( state, key ) {
	const tree = renderSlotKey( TRY_IMAGE_CONF, key || 'A', state, function ( s ) { mediaWrote = s; } );
	selectsIn( tree )[ 0 ].onChange( 'media' );
	return mediaWrote;
};
check( 'switching a slot TO media strips its read', toMedia( { A: 'src(current);key(hero)', B: 'src(same)' } ).A, 'src(media)' );
check( '...the other slots are untouched', toMedia( { A: 'src(current);key(hero)', B: 'src(same)' } ).B, 'src(same)' );
check( '...a slot 2 too', toMedia( { A: 'key(a)', B: 'src(current);key(hero)' }, 'B' ).B, 'src(media)' );
let awayWrote = null;
selectsIn( renderSlotKey( TRY_IMAGE_CONF, 'A', { A: 'src(media,57)', B: 'src(same)' }, function ( s ) { awayWrote = s; } ) )[ 0 ].onChange( 'current' );
check( 'switching AWAY from media writes no read (the container\'s normal default)', awayWrote && awayWrote.A, void 0 );
delete global.window.bwsRootArgControls;

console.log( '\n' + ( total - fail ) + '/' + total + ' passed' );
process.exit( fail ? 1 : 0 );
