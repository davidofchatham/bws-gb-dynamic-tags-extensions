<?php
/**
 * Standalone unit harness for the FW-56 chain COMPILER
 * (includes/helpers/slot-fold-compile.php) and the engine's per-step limit.
 *
 * The real files are loaded, never copied — the compile is pure but for one
 * sanitize_key (shimmed below), and a test-local copy of a mapping rule is the drift
 * the compiler exists to remove. traversal-pipeline.php comes along for §C6: the
 * per-hop `limit` is applied in bws_run_traversal(), and the fold stays pure because
 * the harness injects a stub reader.
 *
 * SCOPE:
 *   §C1  bws_fold_chain_is_wire()        chain-vs-token detection (conservative)
 *   §C2  bws_fold_chain_root()           the factory token; ROOT is not a step
 *   §C2a bws_fold_chain_root_arg()       the root's argument, beside the bare slug
 *   §C3  bws_fold_chain_to_steps()       slug→type map, argless drop, unknown slug
 *   §C4  per-step `limit`                emitted only when it BOUNDS (0/-1 = unlimited)
 *   §C5  bws_fold_chain_from_options()   depth-0 chain: chain wire OR legacy triple
 *   §C6  bws_field_values_assemble_steps / bws_wrapper_ref_steps
 *   §C7  bws_run_traversal()             per-hop limit, incl. an INTERMEDIATE step
 *
 * THE LOAD-BEARING PROPERTY IS EQUIVALENCE, not the new capability. §C5/§C6 pin the
 * pre-1.17.0 assembler outputs byte-for-byte for every legacy option shape, and §C2
 * pins that a legacy `src` value reaches the factory unchanged. The compiler replaced
 * two hand-written assemblers on paths every tag renders through; a chain that hops
 * twice is worth nothing if `src:ref|ref:x` moved a millimetre.
 *
 * Run:  php tools/test/fold-chain-compile-test.php   (exit 0 = pass, 1 = fail)
 *
 * @package BWS_Dynamic_Tags
 */

error_reporting( E_ALL & ~E_DEPRECATED );

define( 'ABSPATH', __DIR__ );

// One WP call in the compiled path: the taxonomy slug of a `terms` hop, as the
// retired assembler had it. Same shim the traversal harness uses.
if ( ! function_exists( 'sanitize_key' ) ) {
	// LOWERCASE FIRST, then strip — WP's order. Stripping first deletes every capital
	// (they are not in `a-z`), so `My Tax!` came out `yax` instead of `mytax`. The same
	// inverted shim sat in traversal-pipeline-test.php, invisible because every slug
	// there was already lowercase.
	function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
}
// traversal-pipeline.php references these in its pure coercers.
if ( ! class_exists( 'WP_Post' ) ) {
	class WP_Post { public $ID; public function __construct( $id ) { $this->ID = $id; } }
}
if ( ! class_exists( 'WP_Term' ) ) {
	class WP_Term { public $term_id; public function __construct( $id ) { $this->term_id = $id; } }
}
if ( ! function_exists( 'bws_extract_post_id' ) ) {
	function bws_extract_post_id( $post_data ) {
		if ( is_numeric( $post_data ) ) { return intval( $post_data ); }
		if ( $post_data instanceof WP_Post ) { return $post_data->ID; }
		if ( is_array( $post_data ) && isset( $post_data['ID'] ) ) { return $post_data['ID']; }
		return false;
	}
}

require __DIR__ . '/../../includes/helpers/serialization-order.php';
require __DIR__ . '/../../includes/helpers/slot-fold.php';
require __DIR__ . '/../../includes/helpers/slot-fold-compile.php';
// Source-gate stub (same seam as the traversal harness; the real one is in
// source-usable.php, never required here): this file drives the COMPILER; every
// source it feeds the engine should pass.
function bws_is_source_usable( array $source ) { return empty( $source['__gated'] ); }
require __DIR__ . '/../../includes/helpers/traversal-pipeline.php';

$failures = 0;
$count    = 0;

function assert_same( $label, $expected, $actual ): void {
	global $failures, $count;
	$count++;
	if ( $expected === $actual ) {
		echo "  ok   {$label}\n";
		return;
	}
	$failures++;
	echo "  FAIL {$label}\n";
	echo "       expected: " . var_export( $expected, true ) . "\n";
	echo "       actual:   " . var_export( $actual, true ) . "\n";
}

/** Build a chain link the way bws_fold_parse_chain() would. */
function link_step( string $slug, ?string $arg = null, ?string $limit = null ): array {
	return array( 'slug' => $slug, 'arg' => $arg, 'limit' => $limit, 'extra' => array() );
}

/** Parse a chain value, failing the case rather than the run on a grammar error. */
function chain_of( string $wire ): array {
	$parsed = bws_fold_parse_chain( $wire );
	return isset( $parsed['error'] ) ? array() : $parsed;
}

echo "§C1 bws_fold_chain_is_wire — a legacy token is NEVER a chain\n";

// Detection has to be conservative in ONE direction: mistaking a token for a chain
// changes what every unmigrated tag resolves. Shipped src values are bare words.
assert_same( "'' → not wire", false, bws_fold_chain_is_wire( '' ) );
assert_same( "'current' → token", false, bws_fold_chain_is_wire( 'current' ) );
assert_same( "'site' → token", false, bws_fold_chain_is_wire( 'site' ) );
assert_same( "'ref' → token (the LEGACY spelling, singular)", false, bws_fold_chain_is_wire( 'ref' ) );
assert_same( "'ext_resource' → registry token", false, bws_fold_chain_is_wire( 'ext_resource' ) );
assert_same( "'refs' → one-hop chain (plural)", true, bws_fold_chain_is_wire( 'refs' ) );
assert_same( "'terms' → one-hop chain", true, bws_fold_chain_is_wire( 'terms' ) );
assert_same( "'rows' → one-hop chain", true, bws_fold_chain_is_wire( 'rows' ) );
assert_same( 'step separator → chain', true, bws_fold_chain_is_wire( 'refs,office' ) );
assert_same( 'hop separator → chain', true, bws_fold_chain_is_wire( 'site;terms,category' ) );
assert_same( 'bracket → chain', true, bws_fold_chain_is_wire( 'refs,office,limit(2)' ) );

echo "\n§C2 bws_fold_chain_root — the ROOT is not a step\n";

assert_same( 'empty chain → ambient', '', bws_fold_chain_root( array() ) );
assert_same( 'leading refs hop → ambient root', '', bws_fold_chain_root( chain_of( 'refs,office' ) ) );
assert_same( 'leading terms hop → ambient root', '', bws_fold_chain_root( chain_of( 'terms,category' ) ) );
assert_same( 'leading rows hop → ambient root', '', bws_fold_chain_root( chain_of( 'rows,rows' ) ) );
assert_same( 'site root', 'site', bws_fold_chain_root( chain_of( 'site' ) ) );
assert_same( 'site root before a hop', 'site', bws_fold_chain_root( chain_of( 'site;rows,rows' ) ) );
assert_same( 'explicit current root', 'current', bws_fold_chain_root( chain_of( 'current' ) ) );
// A registry source name is opaque to the compiler — it goes to the factory verbatim.
assert_same( 'registry root passes through', 'ext_resource', bws_fold_chain_root( chain_of( 'ext_resource' ) ) );
// Slot sentinels are resolved by the container BEFORE compile; the root reader must
// not interpret one (it would have to know the accumulator to do so).
assert_same( 'same sentinel is returned verbatim', 'same', bws_fold_chain_root( chain_of( 'same' ) ) );

echo "\n§C2a bws_fold_chain_root_arg — the argument travels BESIDE the bare slug (FW-39)\n";

// The pair, on the same chain: the slug the factory looks up, and the argument the
// declaring source's control owns. Reading `term,34` whole as the factory's src token was
// the rejected alternative, and this pair is what makes it unnecessary — every
// registry-name lookup stays a comparison rather than becoming a parse.
assert_same( 'pinned term root → bare slug', 'term', bws_fold_chain_root( chain_of( 'term,34' ) ) );
assert_same( '...and the argument beside it', '34', bws_fold_chain_root_arg( chain_of( 'term,34' ) ) );
assert_same( 'pinned post root → bare slug', 'post', bws_fold_chain_root( chain_of( 'post,1692' ) ) );
assert_same( '...and the argument beside it', '1692', bws_fold_chain_root_arg( chain_of( 'post,1692' ) ) );
// OPAQUE — not every root argument is an ID. A Staff Roster root wants a department slug, and
// anything here that assumed numeric would be wrong the first time one shipped.
assert_same( 'a NON-NUMERIC argument passes through verbatim', 'engineering', bws_fold_chain_root_arg( chain_of( 'roster,engineering' ) ) );
assert_same( '...and its root is still the bare slug', 'roster', bws_fold_chain_root( chain_of( 'roster,engineering' ) ) );
// The argument survives a chain that goes on to hop — a pinning root is a REAL root.
assert_same( 'argument survives a following hop', '34', bws_fold_chain_root_arg( chain_of( 'term,34;refs,office' ) ) );
// ARGLESS answers '' — and so does every chain with no root at all. One answer on purpose:
// what an argless root MEANS is the declaring source's to state (ROOT_ARGLESS_REFUSE or
// _OWNER_RESOLVES), and this function reads the wire rather than deciding policy on it.
assert_same( 'argless root → no argument', '', bws_fold_chain_root_arg( chain_of( 'site' ) ) );
assert_same( 'legacy current root → no argument', '', bws_fold_chain_root_arg( chain_of( 'current' ) ) );
assert_same( 'empty chain → no argument', '', bws_fold_chain_root_arg( array() ) );
// A LEADING HOP's own argument is not the root's. The hop applies to the ambient entity, so
// there is no root to argue about; returning 'office' here would hand the factory a pin
// nobody authored.
assert_same( 'leading refs hop → its arg is NOT a root argument', '', bws_fold_chain_root_arg( chain_of( 'refs,office' ) ) );
assert_same( 'leading terms hop likewise', '', bws_fold_chain_root_arg( chain_of( 'terms,category' ) ) );
// A pinned root's `limit` is a NAMED token, so it never reads as the argument.
assert_same( 'a limit beside the pin does not become the argument', '34', bws_fold_chain_root_arg( chain_of( 'term,34,limit(2)' ) ) );

// ── D3: A PINNED ROOT IS A REAL ROOT — hops COMPILE off it (FW-39 ticket 04) ──
//
// The pair above says the root and its argument are read apart. These say the rest of the
// chain is then compiled exactly as it is off any other root: the root is CONSUMED by the
// factory and never becomes a step, and the pin never leaks into one. That is the whole
// content of "pinning belongs on base tags rather than a separate tag family" — a second
// compile path for pinned chains is what this asserts does not exist.
assert_same(
	'D3: two hops compile off a pinned term root — the root is consumed, not stepped',
	array(
		array( 'type' => 'refs', 'field' => 'dept_lead' ),
		array( 'type' => 'terms', 'slug' => 'access_tier' ),
	),
	bws_fold_chain_to_steps( chain_of( 'term,34;refs,dept_lead;terms,access_tier' ) )
);
assert_same(
	'...and the same chain through the base arms assembler, unchanged',
	array(
		array( 'type' => 'refs', 'field' => 'dept_lead' ),
		array( 'type' => 'terms', 'slug' => 'access_tier' ),
	),
	bws_field_values_assemble_steps( array( 'src' => 'term,34;refs,dept_lead;terms,access_tier' ) )
);
assert_same(
	'D3: a `rows` hop compiles off a pinned POST root the same way',
	array( array( 'type' => 'rows', 'field' => 'team_members' ) ),
	bws_field_values_assemble_steps( array( 'src' => 'post,1692;rows,team_members' ) )
);
// The REFUSED step still COMPILES: this compiler emits it like any other. A compiler that
// dropped it here would make the refusal look like a grammar error and hide that the wire
// says something that is declined elsewhere (§F22.5 is the rendered row).
//
// WHAT decides admission, and WHEN, is NOT this file's to state — the axis lives at
// BWS_TRAVERSAL_STEP_INPUT_KINDS (traversal-pipeline.php), and nothing below this line
// would break if that sentence went stale, so it takes a pointer rather than a restatement
// (docs/doc-rules.md, the per-CLAUSE harness exemption). The step's actual
// refusal is driven in traversal-pipeline-test.php's own D3 rows.
assert_same(
	'D3: a `terms` hop off a pinned TERM root still COMPILES — this file owns only that half',
	array( array( 'type' => 'terms', 'slug' => 'department' ) ),
	bws_fold_chain_to_steps( chain_of( 'term,34;terms,department' ) )
);
// What the EDITOR reads to offer steps off the pin, with no render having occurred: the
// chain's resolution. Root-only answers the pin's own kind (BWS_FOLD_PARSE_TIME_ROOT_KINDS),
// and a hopped chain answers the last step's, exactly as off any other root.
assert_same(
	'D3: a root-only pinned chain resolves to the pinned KIND at PARSE time (no render)',
	array( 'root' => 'term', 'kind' => 'term', 'fans' => false ),
	bws_fold_chain_resolution( chain_of( 'term,34' ) )
);
assert_same(
	'...and the pinned POST root likewise',
	array( 'root' => 'post', 'kind' => 'post', 'fans' => false ),
	bws_fold_chain_resolution( chain_of( 'post,1692' ) )
);
assert_same(
	'...and once it hops, the LAST STEP owns the kind — a pin starts a chain, it does not answer it',
	array( 'root' => 'term', 'kind' => 'post', 'fans' => true ),
	bws_fold_chain_resolution( chain_of( 'term,34;refs,dept_lead' ) )
);

echo "\n§C2b bws_fold_src_root_token — the token every UNMIGRATED tag still hands the factory\n";

// Identity for every legacy shape whose `src` names a ROOT…
$legacy_roots = array(
	array(),
	array( 'src' => '' ),
	array( 'src' => 'current' ),
	array( 'src' => 'site' ),
	array( 'srcTermIn' => 'category' ),
	array( 'source' => 'site' ),
	array( 'src' => 'ext_resource' ),
);
foreach ( $legacy_roots as $i => $opts ) {
	$was = $opts['src'] ?? $opts['source'] ?? '';
	assert_same(
		"legacy shape #{$i} root === the old raw read (" . var_export( $was, true ) . ')',
		$was,
		bws_fold_src_root_token( $opts )
	);
}
// …and ONE deliberate difference: `ref` is a HOP, not a root, so the root reads ''.
// Inert at the factory by construction — its dispatch already excluded `ref` from the
// registry lookup (`'' !== $src && 'ref' !== $src`) precisely because a ref hop bases on
// the ambient entity. §C2c asserts that equivalence against the real factory rather than
// leaving it as an argument.
assert_same( "src:ref roots at '' — the hop is a STEP", '', bws_fold_src_root_token( array( 'src' => 'ref', 'ref' => 'office' ) ) );
assert_same( "src:ref with no field also roots at ''", '', bws_fold_src_root_token( array( 'src' => 'ref' ) ) );
assert_same(
	'chain wire root is the ROOT, not the whole value',
	'site',
	bws_fold_src_root_token( array( 'src' => 'site;rows,rows' ) )
);
assert_same(
	'chain leading with a hop roots at ambient',
	'',
	bws_fold_src_root_token( array( 'src' => 'refs,office;terms,category' ) )
);

echo "\n§C2c bws_resolve_base_source — the factory resolves legacy and chain wire ALIKE\n";

// The factory is drivable WP-free: signals are injected, and its registry/current-post
// helpers guard on class_exists (absent here → they fall through). This is the assertion
// the token-identity rows above cannot make — that the ONE token difference changes
// nothing about which base source comes out.
$signals_term = array(
	'queried_kind'            => 'term',
	'queried_id'              => 34,
	'is_tax'                  => true,
	'term_context_unresolved' => false,
	'loop'                    => array( 'in_loop' => false, 'item_post_id' => false, 'loop_item' => null ),
);
$signals_loop = array(
	'queried_kind'            => null,
	'queried_id'              => 0,
	'is_tax'                  => false,
	'term_context_unresolved' => false,
	'loop'                    => array( 'in_loop' => true, 'item_post_id' => 77, 'loop_item' => null ),
);
$pairs = array(
	'src:ref vs a refs chain, term archive'  => array(
		array( 'src' => 'ref', 'ref' => 'office' ),
		array( 'src' => 'refs,office' ),
		$signals_term,
		array( 'kind' => 'term', 'id' => 34 ),
	),
	'src:ref vs a refs chain, in a query loop' => array(
		array( 'src' => 'ref', 'ref' => 'office' ),
		array( 'src' => 'refs,office' ),
		$signals_loop,
		array( 'kind' => 'post', 'id' => 77 ),
	),
	'srcTermIn vs a terms chain'             => array(
		array( 'srcTermIn' => 'category' ),
		array( 'src' => 'terms,category' ),
		$signals_term,
		array( 'kind' => 'term', 'id' => 34 ),
	),
	'src:site vs a site-rooted chain'        => array(
		array( 'src' => 'site' ),
		array( 'src' => 'site;rows,rows' ),
		$signals_term,
		array( 'kind' => 'site' ),
	),
);
foreach ( $pairs as $why => $pair ) {
	list( $legacy, $chain_opts, $signals, $expected ) = $pair;
	assert_same( "factory, legacy wire ({$why})", $expected, bws_resolve_base_source( $legacy, null, $signals ) );
	assert_same( "factory, chain wire ({$why})", $expected, bws_resolve_base_source( $chain_opts, null, $signals ) );
}

echo "\n§C3 bws_fold_chain_to_steps — slug→type, argless drop, unknown slug\n";

assert_same( 'empty chain → no steps', array(), bws_fold_chain_to_steps( array() ) );
assert_same(
	'refs → ref/field',
	array( array( 'type' => 'refs', 'field' => 'office' ) ),
	bws_fold_chain_to_steps( chain_of( 'refs,office' ) )
);
assert_same(
	'terms → srcTermIn/slug',
	array( array( 'type' => 'terms', 'slug' => 'category' ) ),
	bws_fold_chain_to_steps( chain_of( 'terms,category' ) )
);
assert_same(
	'rows → rows/field (the repeater step, author-facing since 1.17.0)',
	array( array( 'type' => 'rows', 'field' => 'staff_rows' ) ),
	bws_fold_chain_to_steps( chain_of( 'rows,staff_rows' ) )
);
assert_same(
	'root is dropped, hops are kept in WIRE order',
	array(
		array( 'type' => 'refs', 'field' => 'office' ),
		array( 'type' => 'terms', 'slug' => 'category' ),
	),
	bws_fold_chain_to_steps( chain_of( 'current;refs,office;terms,category' ) )
);
assert_same(
	'TWO ref hops — the chain the flat assemblers could not express',
	array(
		array( 'type' => 'refs', 'field' => 'related_staff' ),
		array( 'type' => 'refs', 'field' => 'office' ),
	),
	bws_fold_chain_to_steps( chain_of( 'refs,related_staff;refs,office' ) )
);
assert_same(
	'terms slug is sanitized (as the retired assembler did)',
	array( array( 'type' => 'terms', 'slug' => 'mytax' ) ),
	bws_fold_chain_to_steps( chain_of( 'terms,My Tax!' ) )
);
// Argless fanning step: the step is KEPT, argument-less, so the engine answers empty and
// the chain short-circuits. It must NOT be dropped (#74): dropping it leaves the chain
// rootless, and a rootless chain resolves the AMBIENT entity — so a tag whose wire says
// "follow a relationship" would read the post you are standing on, which is a plausible
// value from the wrong entity rather than an obvious empty one.
//
// This INVERTS the pre-1.17.0 reading, which preserved the ambient read as byte-identical
// to legacy `src:ref` with no `ref`. The population is measured-empty and 1.17.0's own slot
// control already promises the opposite ("This attempt will be skipped unless a field is
// set"), so the code now does what the UI says.
assert_same( 'argless refs → argument-less step, never dropped', array( array( 'type' => 'refs' ) ), bws_fold_chain_to_steps( chain_of( 'refs' ) ) );
assert_same( 'argless terms → argument-less step, never dropped', array( array( 'type' => 'terms' ) ), bws_fold_chain_to_steps( chain_of( 'terms' ) ) );
assert_same( 'argless rows → argument-less step, never dropped', array( array( 'type' => 'rows' ) ), bws_fold_chain_to_steps( chain_of( 'rows' ) ) );
assert_same(
	'a slug that sanitizes to nothing is argless too (unusable arg, same answer)',
	array( array( 'type' => 'terms' ) ),
	bws_fold_chain_to_steps( chain_of( 'terms,!!!' ) )
);
// The property the retention exists FOR: empty, not ambient. Asserted through the engine
// rather than inferred from the step shape, because "the reader returns '' for a field-less
// refs step" is the load-bearing half and lives in another file.
assert_same(
	'the engine yields nothing for an argless refs step (so the chain empties)',
	array(),
	bws_run_traversal( array( array( 'kind' => 'post', 'id' => 1 ) ), bws_fold_chain_to_steps( chain_of( 'refs' ) ) )
);
// Unknown vocabulary at a HOP position compiles to an unknown engine type, which the
// engine answers with an empty list — the chain short-circuits and the tag renders
// nothing. Dropping the step would read a DIFFERENT source than the wire states.
assert_same(
	'unknown hop slug → unknown engine type (short-circuits, never dropped)',
	array( array( 'type' => 'authors' ) ),
	bws_fold_chain_to_steps( chain_of( 'current;authors' ) )
);
assert_same(
	'a ROOT slug in a HOP position is unknown vocabulary there',
	array(
		array( 'type' => 'refs', 'field' => 'office' ),
		array( 'type' => 'site' ),
	),
	bws_fold_chain_to_steps( chain_of( 'refs,office;site' ) )
);
assert_same(
	'the engine yields nothing for an unknown type (so the chain empties)',
	array(),
	bws_run_traversal( array( array( 'kind' => 'post', 'id' => 1 ) ), array( array( 'type' => 'authors' ) ) )
);

echo "\n§C4 per-step limit — emitted ONLY when it bounds the step\n";

assert_same(
	'limit(2) rides the step',
	array( array( 'type' => 'refs', 'field' => 'office', 'limit' => 2 ) ),
	bws_fold_chain_to_steps( chain_of( 'refs,office,limit(2)' ) )
);
assert_same(
	'limit[2] — the same construct one level in (slot depth)',
	array( array( 'type' => 'refs', 'field' => 'office', 'limit' => 2 ) ),
	bws_fold_chain_to_steps( chain_of( 'refs,office,limit[2]' ) )
);
// 0 = unlimited and the engine spells that as an ABSENT key. Emitting `limit => 0`
// would work today but hands every reader a falsy value to mis-guard, and it breaks
// the byte-equality with the flat assemblers' output that §C5/§C6 rest on.
assert_same(
	'limit(0) = unlimited → no limit key at all',
	array( array( 'type' => 'refs', 'field' => 'office' ) ),
	bws_fold_chain_to_steps( chain_of( 'refs,office,limit(0)' ) )
);
assert_same(
	'limit(-1) parses to 0 → no limit key',
	array( array( 'type' => 'refs', 'field' => 'office' ) ),
	bws_fold_chain_to_steps( chain_of( 'refs,office,limit(-1)' ) )
);
assert_same(
	'a non-numeric limit never reaches compile (grammar error → empty chain)',
	array(),
	bws_fold_chain_to_steps( chain_of( 'refs,office,limit(lots)' ) )
);
// Struct-level guard: a hand-built chain (the migrator's, the control's) may carry a
// limit the grammar never validated.
assert_same(
	"struct limit '3' bounds as an int",
	array( array( 'type' => 'refs', 'field' => 'o', 'limit' => 3 ) ),
	bws_fold_chain_to_steps( array( link_step( 'refs', 'o', '3' ) ) )
);
assert_same(
	'struct limit garbage is ignored, not read as 0',
	array( array( 'type' => 'refs', 'field' => 'o' ) ),
	bws_fold_chain_to_steps( array( link_step( 'refs', 'o', 'abc' ) ) )
);
assert_same(
	'limit on an UNKNOWN hop still rides it',
	array( array( 'type' => 'authors', 'limit' => 2 ) ),
	bws_fold_chain_to_steps( array( link_step( 'current' ), link_step( 'authors', null, '2' ) ) )
);

echo "\n§C5 bws_fold_chain_from_options — depth-0: chain wire OR the legacy triple\n";

assert_same( 'bare options → empty chain', array(), bws_fold_chain_from_options( array() ) );
assert_same(
	'legacy src:ref + ref → refs step',
	array( link_step( 'refs', 'office' ) ),
	bws_fold_chain_from_options( array( 'src' => 'ref', 'ref' => 'office' ) )
);
assert_same(
	'legacy srcTermIn alone → terms step, ambient root',
	array( link_step( 'terms', 'category' ) ),
	bws_fold_chain_from_options( array( 'srcTermIn' => 'category' ) )
);
assert_same(
	'legacy src:ref + srcTermIn COMPOUND in #44 order',
	array( link_step( 'refs', 'x' ), link_step( 'terms', 'category' ) ),
	bws_fold_chain_from_options( array( 'src' => 'ref', 'ref' => 'x', 'srcTermIn' => 'category' ) )
);
assert_same(
	'legacy src:site → a ROOT step, no hop',
	array( link_step( 'site' ) ),
	bws_fold_chain_from_options( array( 'src' => 'site' ) )
);
assert_same(
	'chain wire is read as itself',
	chain_of( 'refs,office;terms,category' ),
	bws_fold_chain_from_options( array( 'src' => 'refs,office;terms,category' ) )
);
// A legacy `srcTermIn` beside chain wire is a hand-edit. It is a separate option KEY
// describing a hop, so dropping it would lose a configured hop; appending it keeps
// #44's order. When the chain already states a term hop, the chain wins.
assert_same(
	'srcTermIn beside chain wire APPENDS (no term hop in the chain)',
	array_merge( chain_of( 'refs,office' ), array( link_step( 'terms', 'category' ) ) ),
	bws_fold_chain_from_options( array( 'src' => 'refs,office', 'srcTermIn' => 'category' ) )
);
assert_same(
	'srcTermIn beside a chain that ALREADY hops terms → chain wins, no duplicate',
	chain_of( 'refs,office;terms,post_tag' ),
	bws_fold_chain_from_options( array( 'src' => 'refs,office;terms,post_tag', 'srcTermIn' => 'category' ) )
);
// Malformed wire must not fatal and must not fabricate a hop: it falls back to the
// legacy reading, i.e. the raw value as a root token (which resolves the ambient
// entity, since no registry source is named that).
assert_same(
	'unbalanced bracket → legacy reading (root token), never a fatal',
	array( link_step( 'refs,office(' ) ),
	bws_fold_chain_from_options( array( 'src' => 'refs,office(' ) )
);
assert_same(
	'`source` is honored as the legacy alias',
	array( link_step( 'site' ) ),
	bws_fold_chain_from_options( array( 'source' => 'site' ) )
);

echo "\n§C6 the two retired assemblers — EQUIVALENCE with their pre-1.17.0 output\n";

// These expectations are copied from the assertions that guarded the hand-written
// assemblers (traversal-pipeline-test.php §V13 / assemble rows), which is the point:
// the compiler is a refactor for every wire that exists today.
assert_same( 'assemble bare → no steps', array(), bws_field_values_assemble_steps( array() ) );
assert_same( 'assemble src:current → no steps', array(), bws_field_values_assemble_steps( array( 'src' => 'current' ) ) );
assert_same( 'assemble src:site → no steps', array(), bws_field_values_assemble_steps( array( 'src' => 'site' ) ) );
// The ONE row where the compiler deliberately DIVERGES from the retired assembler (#74).
// The assembler emitted no step, leaving the tag on the ambient entity; an orphan `src:ref`
// now keeps its argument-less step and reads empty. Everything else in this section is
// still byte-identical, which is what keeps the refactor invisible to real wire.
assert_same( 'assemble src:ref no field → argument-less step (was: no steps)', array( array( 'type' => 'refs' ) ), bws_field_values_assemble_steps( array( 'src' => 'ref' ) ) );
assert_same(
	'assemble srcTermIn → [srcTermIn]',
	array( array( 'type' => 'terms', 'slug' => 'category' ) ),
	bws_field_values_assemble_steps( array( 'srcTermIn' => 'category' ) )
);
assert_same(
	'assemble src:ref → [ref]',
	array( array( 'type' => 'refs', 'field' => 'related' ) ),
	bws_field_values_assemble_steps( array( 'src' => 'ref', 'ref' => 'related' ) )
);
assert_same(
	'assemble #44 compound → [ref, srcTermIn] in that order',
	array(
		array( 'type' => 'refs', 'field' => 'x' ),
		array( 'type' => 'terms', 'slug' => 'post_tag' ),
	),
	bws_field_values_assemble_steps( array( 'srcTermIn' => 'post_tag', 'src' => 'ref', 'ref' => 'x' ) )
);
// NEW capability, same entry point: a depth-0 chain compiles in full.
assert_same(
	'assemble a depth-0 CHAIN → every hop',
	array(
		array( 'type' => 'refs', 'field' => 'a' ),
		array( 'type' => 'refs', 'field' => 'b' ),
		array( 'type' => 'terms', 'slug' => 'category' ),
	),
	bws_field_values_assemble_steps( array( 'src' => 'refs,a;refs,b;terms,category' ) )
);

echo "\n§C6b bws_wrapper_ref_steps — the LEADING RUN of ref steps (§V13, B2)\n";

assert_same( 'wrapper bare → no step', array(), bws_wrapper_ref_steps( array() ) );
assert_same( 'wrapper src:current → no step', array(), bws_wrapper_ref_steps( array( 'src' => 'current' ) ) );
assert_same( 'wrapper src:site → no step', array(), bws_wrapper_ref_steps( array( 'src' => 'site' ) ) );
// Same #74 inversion as §C6: an orphan `src:ref` keeps its argument-less step, so the
// wrapper read empties instead of falling back to the ambient entity.
assert_same( 'wrapper src:ref no field → argument-less step (was: no step)', array( array( 'type' => 'refs' ) ), bws_wrapper_ref_steps( array( 'src' => 'ref' ) ) );
assert_same(
	'wrapper src:ref → ref step',
	array( array( 'type' => 'refs', 'field' => 'related' ) ),
	bws_wrapper_ref_steps( array( 'src' => 'ref', 'ref' => 'related' ) )
);
// §V13/B2: the term hop is the CALLERS' job on the returned post id. Routing it
// through here would collapse the wrapper to false and empty those callers.
assert_same( 'wrapper srcTermIn → NO step', array(), bws_wrapper_ref_steps( array( 'srcTermIn' => 'category' ) ) );
assert_same(
	'wrapper ref beside srcTermIn → ref step only',
	array( array( 'type' => 'refs', 'field' => 'x' ) ),
	bws_wrapper_ref_steps( array( 'src' => 'ref', 'ref' => 'x', 'srcTermIn' => 'category' ) )
);
assert_same(
	'wrapper hops a MULTI-ref chain (new in 1.17.0)',
	array(
		array( 'type' => 'refs', 'field' => 'a' ),
		array( 'type' => 'refs', 'field' => 'b' ),
	),
	bws_wrapper_ref_steps( array( 'src' => 'refs,a;refs,b' ) )
);
// STOPS at the first non-ref hop rather than filtering: a ref step AFTER a dropped
// term hop would run against the wrong entity, which is the truncated-prefix hazard.
assert_same(
	'wrapper STOPS at a term hop, it does not filter past it',
	array( array( 'type' => 'refs', 'field' => 'a' ) ),
	bws_wrapper_ref_steps( array( 'src' => 'refs,a;terms,category;refs,b' ) )
);
assert_same(
	'wrapper stops at a rows hop too (a meta_row is not a post)',
	array(),
	bws_wrapper_ref_steps( array( 'src' => 'rows,rows;refs,a' ) )
);
assert_same(
	'wrapper carries a per-hop limit',
	array( array( 'type' => 'refs', 'field' => 'a', 'limit' => 2 ) ),
	bws_wrapper_ref_steps( array( 'src' => 'refs,a,limit(2)' ) )
);

echo "\n§C7 bws_run_traversal — the per-hop limit\n";

$post = static function ( int $id ): array {
	return array( 'kind' => 'post', 'id' => $id );
};
// Stub reader: 'a' fans one post into three, 'b' fans each into one derived id.
$reader = static function ( array $step, array $source ) {
	$field = $step['field'] ?? '';
	$id    = (int) ( $source['id'] ?? 0 );
	if ( 'a' === $field ) {
		return array( $id * 10 + 1, $id * 10 + 2, $id * 10 + 3 );
	}
	if ( 'b' === $field ) {
		return array( $id * 100 );
	}
	return array();
};

assert_same(
	'no limit → full fan-out',
	array( $post( 11 ), $post( 12 ), $post( 13 ) ),
	bws_run_traversal( array( $post( 1 ) ), array( array( 'type' => 'refs', 'field' => 'a' ) ), $reader )
);
assert_same(
	'limit 2 slices the step OUTPUT',
	array( $post( 11 ), $post( 12 ) ),
	bws_run_traversal( array( $post( 1 ) ), array( array( 'type' => 'refs', 'field' => 'a', 'limit' => 2 ) ), $reader )
);
assert_same(
	'a limit larger than the fan-out is inert',
	array( $post( 11 ), $post( 12 ), $post( 13 ) ),
	bws_run_traversal( array( $post( 1 ) ), array( array( 'type' => 'refs', 'field' => 'a', 'limit' => 9 ) ), $reader )
);
// The falsy-zero class, on the engine side this time.
assert_same(
	'limit 0 = UNLIMITED, never "bound at zero"',
	array( $post( 11 ), $post( 12 ), $post( 13 ) ),
	bws_run_traversal( array( $post( 1 ) ), array( array( 'type' => 'refs', 'field' => 'a', 'limit' => 0 ) ), $reader )
);
assert_same(
	'a non-numeric limit is ignored (not read as 0)',
	array( $post( 11 ), $post( 12 ), $post( 13 ) ),
	bws_run_traversal( array( $post( 1 ) ), array( array( 'type' => 'refs', 'field' => 'a', 'limit' => 'lots' ) ), $reader )
);
// An INTERMEDIATE limit is the reason the quantity exists: it bounds how much work the
// rest of the chain multiplies, not just the visible row count.
assert_same(
	'an INTERMEDIATE limit bounds downstream fan-out',
	array( $post( 1100 ) ),
	bws_run_traversal(
		array( $post( 1 ) ),
		array(
			array( 'type' => 'refs', 'field' => 'a', 'limit' => 1 ),
			array( 'type' => 'refs', 'field' => 'b' ),
		),
		$reader
	)
);
assert_same(
	'without the intermediate limit the same chain yields three',
	array( $post( 1100 ), $post( 1200 ), $post( 1300 ) ),
	bws_run_traversal(
		array( $post( 1 ) ),
		array(
			array( 'type' => 'refs', 'field' => 'a' ),
			array( 'type' => 'refs', 'field' => 'b' ),
		),
		$reader
	)
);
// The limit is PER-INPUT, not whole-output (#72; docs/design-history/per-step-limit.md
// §Per-input, not whole-output): at most N produced sources from EACH incoming source. This case
// distinguishes the two semantics — whole-output would return [11] and discard
// post 2's read entirely.
assert_same(
	'the limit is per input source, not on the step\'s whole output',
	array( $post( 11 ), $post( 21 ) ),
	bws_run_traversal(
		array( $post( 1 ), $post( 2 ) ),
		array( array( 'type' => 'refs', 'field' => 'a', 'limit' => 1 ) ),
		$reader
	)
);
// Order asymmetry: an earlier limit bounds what later steps can SEE; a later one
// only bounds what survives. Same limit multiset {2,1}, same product ceiling (2),
// DIFFERENT surviving sets — which is what makes limit placement authorial.
assert_same(
	'limit(2) then limit(1): one grandchild from each of two children',
	array( $post( 111 ), $post( 121 ) ),
	bws_run_traversal(
		array( $post( 1 ) ),
		array(
			array( 'type' => 'refs', 'field' => 'a', 'limit' => 2 ),
			array( 'type' => 'refs', 'field' => 'a', 'limit' => 1 ),
		),
		$reader
	)
);
assert_same(
	'limit(1) then limit(2): two grandchildren from one child',
	array( $post( 111 ), $post( 112 ) ),
	bws_run_traversal(
		array( $post( 1 ) ),
		array(
			array( 'type' => 'refs', 'field' => 'a', 'limit' => 1 ),
			array( 'type' => 'refs', 'field' => 'a', 'limit' => 2 ),
		),
		$reader
	)
);

// ─────────────────────────────────────────────────────────────────────────────
// §C8 — bws_fold_src_resolution(): the arm-dispatch axis (FW-63)
//
// THE HIGHEST SEAM AVAILABLE. Arm dispatch reduces to this one question, so the
// ~19 render-path call sites need no individual tests — they need this to be right
// and the fold integration matrix to confirm the wiring. Every case below states
// the FLAT spelling and the CHAIN spelling of the same source and asserts they
// answer identically; that identity is the whole deliverable.
// ─────────────────────────────────────────────────────────────────────────────
echo "\n§C8 — resolved-source kind + fan, from the wire alone\n";

$res = static function ( array $options ): string {
	$r = bws_fold_src_resolution( $options );
	return $r['kind'] . '/' . ( $r['fans'] ? 'fans' : 'one' ) . '/' . $r['root'];
};

// Root-only chains. The case the previous framing could not express: a chain with
// NO steps still has a kind.
assert_same( 'bare tag → render_time kind, no fan', 'render_time/one/', $res( array() ) );
assert_same( 'src:current → render_time kind (root token kept)', 'render_time/one/current', $res( array( 'src' => 'current' ) ) );
assert_same( 'src:site → site kind, no fan', 'site/one/site', $res( array( 'src' => 'site' ) ) );
assert_same(
	'a registry source root reads as render_time — the factory decides its kind',
	'render_time/one/related_post',
	$res( array( 'src' => 'related_post' ) )
);

// Flat vs chain, per arm.
assert_same( 'FLAT  src:ref + ref → post, fans', 'post/fans/', $res( array( 'src' => 'ref', 'ref' => 'office' ) ) );
assert_same( 'CHAIN src:refs,office → post, fans', 'post/fans/', $res( array( 'src' => 'refs,office' ) ) );
assert_same( 'FLAT  srcTermIn → term, fans', 'term/fans/', $res( array( 'srcTermIn' => 'department' ) ) );
assert_same( 'CHAIN src:terms,department → term, fans', 'term/fans/', $res( array( 'src' => 'terms,department' ) ) );
assert_same(
	'FLAT  src:ref + ref + srcTermIn → term (the LAST step decides)',
	'term/fans/',
	$res( array( 'src' => 'ref', 'ref' => 'office', 'srcTermIn' => 'department' ) )
);
assert_same(
	'CHAIN refs;terms → term, same answer',
	'term/fans/',
	$res( array( 'src' => 'refs,office;terms,department' ) )
);
assert_same( 'CHAIN src:rows,rows → meta_row', 'meta_row/fans/', $res( array( 'src' => 'rows,team' ) ) );
assert_same(
	'CHAIN site;rows,rows → meta_row, ROOTED at site',
	'meta_row/fans/site',
	$res( array( 'src' => 'site;rows,team' ) )
);

// An ARGLESS fanning step is a step on the WIRE, and since #74 it is a step in the
// COMPILED list too — argument-less, so the engine empties the chain rather than leaving
// it rootless on the ambient entity. Resolution still reads the PARSED chain, but no
// longer because the two disagree here: it reads it because position 0 is a root the
// compiler hands to the factory, so the compiled list cannot answer what the root is.
assert_same(
	'src:ref with NO ref field → still post kind',
	'post/fans/',
	$res( array( 'src' => 'ref' ) )
);
assert_same( 'and the compiler now KEEPS the step, argument-less', array( array( 'type' => 'refs' ) ), bws_field_values_assemble_steps( array( 'src' => 'ref' ) ) );

// Unknown vocabulary is honestly unknown, never guessed back to the root — the
// engine answers empty for an unknown type, so the chain short-circuits.
assert_same( 'unknown last slug → kind unknown, still fans', '/fans/', $res( array( 'src' => 'refs,a;bogus,b' ) ) );

// A SITE root never takes the legacy term hop: `srcTermIn` is registered
// `show_if src: not:site`, so the pair is hand-edit-only, and every arm has always
// let the site read win. Folding it in would flip a stored tag to empty.
assert_same(
	'src:site + srcTermIn → still the SITE read, hop not folded in',
	'site/one/site',
	$res( array( 'src' => 'site', 'srcTermIn' => 'department' ) )
);
assert_same(
	'and no term step is compiled for it either',
	array(),
	bws_field_values_assemble_steps( array( 'src' => 'site', 'srcTermIn' => 'department' ) )
);

echo "\n§C8 \$ignore_limits — the collapsing-tag compile (takes_first_usable, ADR 0007)\n";

// A collapsing tag compiles its chain with EVERY step limit stripped — intermediate
// and last alike — and is otherwise byte-identical: same steps, same order, same
// args. Covered on BOTH assemblers, because both are its render paths.
assert_same(
	'assemble + ignore_limits: limits stripped at EVERY position, steps otherwise identical',
	array(
		array( 'type' => 'refs', 'field' => 'offices' ),
		array( 'type' => 'terms', 'slug' => 'category' ),
	),
	bws_field_values_assemble_steps( array( 'src' => 'refs,offices,limit(1);terms,category,limit(2)' ), true )
);
assert_same(
	'the same wire WITHOUT the flag keeps its limits — one param, no other difference',
	array(
		array( 'type' => 'refs', 'field' => 'offices', 'limit' => 1 ),
		array( 'type' => 'terms', 'slug' => 'category', 'limit' => 2 ),
	),
	bws_field_values_assemble_steps( array( 'src' => 'refs,offices,limit(1);terms,category,limit(2)' ) )
);
// The migration-stamped shape that regressed in 1.17.0: flat wire converted to
// `terms,category limit[1]`. Under the flag the stamp compiles away and the tag
// searches every term again.
assert_same(
	'the 1.17.0 stamped limit(1) compiles away under the flag',
	array( array( 'type' => 'terms', 'slug' => 'category' ) ),
	bws_field_values_assemble_steps( array( 'src' => 'terms,category,limit(1)' ), true )
);
assert_same(
	'wrapper + ignore_limits: the leading ref run sheds its limits too',
	array(
		array( 'type' => 'refs', 'field' => 'a' ),
		array( 'type' => 'refs', 'field' => 'b' ),
	),
	bws_wrapper_ref_steps( array( 'src' => 'refs,a,limit(2);refs,b,limit(1)' ), true )
);
// A hand-typed limit and a stamped one are ONE rule: both stripped. (The wire itself
// is untouched — this is a compile-time read, and nothing here re-serializes.)
assert_same(
	'legacy flat wire under the flag: same steps as flat wire ever had (flat never carried step limits)',
	array( array( 'type' => 'refs', 'field' => 'related' ) ),
	bws_field_values_assemble_steps( array( 'src' => 'ref', 'ref' => 'related' ), true )
);

// ─────────────────────────────────────────────────────────────────────────────
// §C9 — the `inherit` root
//
// `inherit` is the parent's RESOLVED source: a root the compiler hands back to the
// container, exactly as it does `current`, so the steps after it run off whatever the
// container supplies. These rows pin that it stays a root to the compiler.
// ─────────────────────────────────────────────────────────────────────────────
echo "\n§C9 — the `inherit` root\n";

$inh_chain = static function ( string $wire ): array {
	return bws_fold_parse_chain( $wire );
};

assert_same( 'src(inherit) round-trips as well-formed wire', 'inherit', bws_fold_emit_chain( $inh_chain( 'inherit' ), 0 ) );
assert_same( 'src(inherit;refs,x) round-trips', 'inherit;refs,x', bws_fold_emit_chain( $inh_chain( 'inherit;refs,x' ), 0 ) );
assert_same( 'a root-only inherit compiles to NO steps (the root is the container\'s)', array(), bws_fold_chain_to_steps( $inh_chain( 'inherit' ) ) );
assert_same( 'inherit is read as a ROOT, with no argument', 'inherit', bws_fold_chain_root( $inh_chain( 'inherit;refs,x' ) ) );
assert_same(
	'the steps after an inherit root compile as the chain\'s own',
	array( array( 'type' => 'refs', 'field' => 'x' ) ),
	bws_fold_chain_to_steps( $inh_chain( 'inherit;refs,x' ) )
);

// bws_fold_chain_resolution(): the PARENT's kind is the container's to supply.
$kind_of = static function ( string $wire, ?string $parent = null ): string {
	$r = bws_fold_chain_resolution( bws_fold_parse_chain( $wire ), $parent );
	return $r['kind'] . '/' . ( $r['fans'] ? 'fans' : 'one' ) . '/' . $r['root'];
};
assert_same( 'no parent named: inherit is render_time, like any root the factory resolves', 'render_time/one/inherit', $kind_of( 'inherit' ) );
assert_same( 'root-only inherit answers the PARENT\'S kind: post', 'post/one/inherit', $kind_of( 'inherit', 'post' ) );
assert_same( '...meta_row', 'meta_row/one/inherit', $kind_of( 'inherit', 'meta_row' ) );
assert_same( '...and render_time when the parent itself is unknown until render', 'render_time/one/inherit', $kind_of( 'inherit', 'render_time' ) );
assert_same( 'an EMPTY chain under a parent is the parent too (the stripped default)', 'meta_row/one/', $kind_of( '', 'meta_row' ) );
assert_same( 'steps decide the kind whatever the parent is', 'post/fans/inherit', $kind_of( 'inherit;refs,x', 'term' ) );
assert_same( 'a root that is NOT inherit never takes the parent\'s kind', 'site/one/site', $kind_of( 'site', 'post' ) );
assert_same( '...nor does `current`', 'render_time/one/current', $kind_of( 'current', 'post' ) );

// The root survives the carry-over trim: a root has no BWS_FOLD_STEP_KINDS entry, so the
// trim loop stops on it (bws_fold_chain_join never trims a root).
assert_same(
	'inherit root survives a carry-over whose tail must give way',
	$inh_chain( 'inherit;refs,x' ),
	bws_fold_chain_join( $inh_chain( 'inherit;refs,x;terms,t' ), $inh_chain( 'terms,u' ) )
);
assert_same(
	'a bare inherit root is kept whole when the next slot hops off it',
	$inh_chain( 'inherit' ),
	bws_fold_chain_join( $inh_chain( 'inherit' ), $inh_chain( 'refs,x' ) )
);

// The hop runs off the parent's resolved source, not off the ambient one.
$parent_row = array( 'kind' => 'post', 'id' => 7 );
assert_same(
	'src(inherit;refs,a) runs its hop off the PARENT source',
	array( $post( 71 ), $post( 72 ), $post( 73 ) ),
	bws_run_traversal( array( $parent_row ), bws_field_values_assemble_steps( array( 'src' => 'inherit;refs,a' ) ), $reader )
);
assert_same(
	'a lone inherit resolves to the parent source itself',
	array( $parent_row ),
	bws_run_traversal( array( $parent_row ), bws_field_values_assemble_steps( array( 'src' => 'inherit' ) ), $reader )
);

echo "\n§C10 FW-169 — the argless, kind-preserving `parent` step\n";

$settle = BWS_FOLD_KIND_SETTLES_AT_RENDER;
assert_same( '`parent` is a step type with NO argument key', '', BWS_FOLD_STEP_TYPES['parent'] ?? null );
assert_same( '`parent` reports the settle marker as its output kind', $settle, BWS_FOLD_STEP_KINDS['parent'] ?? null );
assert_same( 'a leading `parent` is a STEP, so the chain roots at the ambient entity', '', bws_fold_chain_root( chain_of( 'parent' ) ) );
assert_same( '`src:parent` is chain wire', true, bws_fold_chain_is_wire( 'parent' ) );
assert_same(
	'compile: an argless step is {type} only, with no empty arg key',
	array( array( 'type' => 'parent' ) ),
	bws_fold_chain_to_steps( chain_of( 'parent' ) )
);
assert_same(
	'compile: current;parent drops the root and keeps the step',
	array( array( 'type' => 'parent' ) ),
	bws_fold_chain_to_steps( chain_of( 'current;parent' ) )
);
assert_same(
	'compile: a stored limit(N) on parent still rides the step',
	array( array( 'type' => 'refs', 'field' => 'x' ), array( 'type' => 'parent', 'limit' => 2 ) ),
	bws_fold_chain_to_steps( chain_of( 'refs,x;parent,limit(2)' ) )
);

$res = static function ( string $wire, ?string $parent_kind = null ): string {
	$r = bws_fold_chain_resolution( chain_of( $wire ), $parent_kind );
	return $r['kind'] . '/' . ( $r['fans'] ? 'fans' : 'one' );
};
assert_same( 'ambient root: `current;parent` settles at render', "{$settle}/fans", $res( 'current;parent' ) );
assert_same( 'ambient root: a leading `parent` settles at render', "{$settle}/fans", $res( 'parent' ) );
assert_same( 'ambient root: parent;parent still settles at render', "{$settle}/fans", $res( 'parent;parent' ) );
assert_same( 'known input: refs,x;parent is post at parse time', 'post/fans', $res( 'refs,x;parent' ) );
assert_same( 'known input: terms,x;parent is term at parse time', 'term/fans', $res( 'refs,a;terms,x;parent' ) );
assert_same( 'known input: a declaring post root', 'post/fans', $res( 'post,12;parent' ) );
assert_same( 'known input: a declaring term root', 'term/fans', $res( 'term,34;parent' ) );
assert_same( 'a step after an ambient parent decides the kind again', 'post/fans', $res( 'current;parent;refs,x' ) );
assert_same( 'refused input: site;parent is unrecognized so the arms refuse', '/fans', $res( 'site;parent' ) );
assert_same( 'refused input: rows,x;parent is unrecognized so the arms refuse', '/fans', $res( 'rows,x;parent' ) );
assert_same( 'a container parent kind seeds a leading parent: post', 'post/fans', $res( 'parent', 'post' ) );
assert_same( 'unchanged: refs,x alone is still post', 'post/fans', $res( 'refs,x' ) );
assert_same( 'unchanged: an unknown trailing step is still unrecognized', '/fans', $res( 'refs,x;nope' ) );

// The carry-over join reads the marker as "same kind as its input", never as a kind of its own.
$join = static function ( string $carried, string $own ): string {
	return bws_fold_emit_chain( bws_fold_chain_join( chain_of( $carried ), chain_of( $own ) ), 0 );
};
assert_same( 'join: a carried parent off a known post keeps, so a refs step can follow', 'refs,x;parent', $join( 'refs,x;parent', 'refs,y' ) );
assert_same( 'join: a carried parent off a known term gives way to a terms step', 'refs,x', $join( 'refs,x;terms,t;parent', 'terms,u' ) );
assert_same( 'join: a carried parent off an ambient root is NOT trimmed (kind unknown until render)', 'current;parent', $join( 'current;parent', 'terms,u' ) );
assert_same( 'join: an own parent step runs off a carried post chain untouched', 'refs,x', $join( 'refs,x', 'parent' ) );
assert_same( 'join: an own parent step runs off a carried term chain untouched', 'refs,x;terms,t', $join( 'refs,x;terms,t', 'parent' ) );

// The wrapper carries a parent hop in its leading post-producing run (the empty-fan leak).
assert_same(
	'wrapper: parent is part of the leading run',
	array( array( 'type' => 'parent' ) ),
	bws_wrapper_ref_steps( array( 'src' => 'current;parent' ) )
);
assert_same(
	'wrapper: refs then parent, then the run stops at terms',
	array( array( 'type' => 'refs', 'field' => 'x' ), array( 'type' => 'parent' ) ),
	bws_wrapper_ref_steps( array( 'src' => 'refs,x;parent;terms,t' ) )
);

echo "\n§C11 refs-term-user-kinds/01 — the kind qualifier on a `refs` step\n";

// Reverts that turn this section red: dropping the qualifier read in bws_fold_parse_chain()
// fails the parse and kind rows; reverting bws_fold_step_produces() to a bare
// BWS_FOLD_STEP_KINDS read fails the kind, join and wrapper rows; removing the qualifier
// from the compiled step, or the refusal in bws_run_step(), fails the compile and engine rows.
$q = static function ( string $wire ): array {
	$p = bws_fold_parse_chain( $wire );
	return $p[0];
};
assert_same( 'parse: refs(terms),f holds the qualifier beside the arg', array( 'refs', 'f', 'terms' ), array( $q( 'refs(terms),f' )['slug'], $q( 'refs(terms),f' )['arg'], $q( 'refs(terms),f' )['qualifier'] ) );
assert_same( 'parse: refs(users),f holds users', 'users', $q( 'refs(users),f' )['qualifier'] );
assert_same( 'parse: refs(posts),f is the default spelled out, so it holds none', false, array_key_exists( 'qualifier', $q( 'refs(posts),f' ) ) );
assert_same( 'parse: the brackets alternate by depth, so refs[terms] reads the same', 'terms', $q( 'refs[terms],f' )['qualifier'] );
assert_same( 'parse: an unqualified step holds no qualifier key', false, array_key_exists( 'qualifier', $q( 'refs,f' ) ) );
assert_same( 'parse: an unknown word is unknown vocabulary, the whole token stays the slug', 'refs(bogus)', $q( 'refs(bogus),f' )['slug'] );
assert_same( 'parse: a qualifier on any slug but refs is unknown vocabulary', 'terms(terms)', $q( 'terms(terms),f' )['slug'] );

assert_same( 'emit: depth 0 spells refs(terms),f', 'refs(terms),f', bws_fold_emit_chain( bws_fold_parse_chain( 'refs(terms),f' ), 0 ) );
assert_same( 'emit: inside a slot spells refs[terms],f', 'refs[terms],f', bws_fold_emit_chain( bws_fold_parse_chain( 'refs(terms),f' ), 1 ) );
assert_same( 'emit: refs(posts) is read and never written', 'refs,f', bws_fold_emit_chain( bws_fold_parse_chain( 'refs(posts),f' ), 0 ) );
assert_same( 'emit: the qualifier precedes limit', 'refs(users),f,limit(3)', bws_fold_emit_chain( bws_fold_parse_chain( 'refs(users),f,limit(3)' ), 0 ) );
assert_same( 'emit: an unqualified step is byte-identical to before', 'refs,f,limit(3)', bws_fold_emit_chain( bws_fold_parse_chain( 'refs,f,limit(3)' ), 0 ) );

assert_same( 'produces: refs with no qualifier is post', 'post', bws_fold_step_produces( 'refs' ) );
assert_same( 'produces: refs(terms) is term', 'term', bws_fold_step_produces( 'refs', 'terms' ) );
assert_same( 'produces: refs(users) is user', 'user', bws_fold_step_produces( 'refs', 'users' ) );
assert_same( 'accepts: no terms step may follow a refs(terms) step, because `terms` accepts a post only', false, in_array( bws_fold_step_produces( 'refs', 'terms' ), BWS_TRAVERSAL_STEP_INPUT_KINDS['terms'], true ) );
assert_same( 'produces: a qualifier the slug does not take falls back to the slug\'s own kind', 'term', bws_fold_step_produces( 'terms', 'users' ) );

$kind_q = static function ( string $wire ): string {
	return bws_fold_chain_resolution( bws_fold_parse_chain( $wire ) )['kind'];
};
assert_same( 'kind: refs(terms) ends on term', 'term', $kind_q( 'refs(terms),person' ) );
assert_same( 'kind: refs(users) ends on user', 'user', $kind_q( 'refs(users),reviewer' ) );
assert_same( 'kind: refs(posts) ends on post', 'post', $kind_q( 'refs(posts),x' ) );
assert_same( 'kind: after rows the last step decides', 'term', $kind_q( 'rows,credits;refs(terms),person' ) );
assert_same( 'kind: a later unqualified refs lands on post again', 'post', $kind_q( 'refs(terms),p;refs,x' ) );
assert_same( 'kind: parent keeps the term kind', 'term', $kind_q( 'refs(terms),p;parent' ) );
assert_same( 'kind: parent refuses a user input', '', $kind_q( 'refs(users),r;parent' ) );
assert_same( 'kind: an unknown qualifier is unrecognized vocabulary, as a bogus step is', '', $kind_q( 'refs,a;refs(bogus),x' ) );
assert_same( 'kind: ...and a leading one is an unknown root token, exactly as `bogus,x` is', 'refs(bogus)', bws_fold_chain_root( chain_of( 'refs(bogus),x' ) ) );
assert_same( 'kind: a stored refs,x is unchanged', 'post', $kind_q( 'refs,x' ) );

assert_same( 'join: a carried term tail gives way to an own terms step', '', $join( 'refs(terms),p', 'terms,d' ) );
assert_same( 'join: a carried term tail is kept for an own refs step', 'refs,o;refs(terms),p', $join( 'refs,o;refs(terms),p', 'refs,h' ) );
assert_same( 'join: the carried qualifier is trimmed away with its step', 'refs,o', $join( 'refs,o;refs(users),r', 'terms,d' ) );

assert_same(
	'compile: the qualifier rides the engine step',
	array( array( 'type' => 'refs', 'field' => 'p', 'qualifier' => 'terms', 'limit' => 2 ) ),
	bws_fold_chain_to_steps( chain_of( 'refs(terms),p,limit(2)' ) )
);
assert_same( 'compile: an unqualified step is byte-identical to before', array( array( 'type' => 'refs', 'field' => 'p' ) ), bws_fold_chain_to_steps( chain_of( 'refs,p' ) ) );
assert_same( 'wrapper: a refs(terms) step does not lead a run of post-producing steps', array(), bws_wrapper_ref_steps( array( 'src' => 'refs(terms),x' ) ) );
assert_same(
	'wrapper: the run stops at a refs(users) step',
	array( array( 'type' => 'refs', 'field' => 'a' ) ),
	bws_wrapper_ref_steps( array( 'src' => 'refs,a;refs(users),x' ) )
);
assert_same(
	'engine: a refs(terms) step lands on terms, never read as posts (refs-term-user-kinds/02)',
	array(
		array( 'kind' => 'term', 'id' => 71 ),
		array( 'kind' => 'term', 'id' => 72 ),
		array( 'kind' => 'term', 'id' => 73 ),
	),
	bws_run_traversal( array( array( 'kind' => 'post', 'id' => 7 ) ), bws_field_values_assemble_steps( array( 'src' => 'refs(terms),a' ) ), $reader )
);
assert_same(
	'engine: a refs(users) step lands on users, never read as posts (refs-term-user-kinds/06)',
	array(
		array( 'kind' => 'user', 'id' => 71 ),
		array( 'kind' => 'user', 'id' => 72 ),
		array( 'kind' => 'user', 'id' => 73 ),
	),
	bws_run_traversal( array( array( 'kind' => 'post', 'id' => 7 ) ), bws_field_values_assemble_steps( array( 'src' => 'refs(users),a' ) ), $reader )
);

echo "\n";
if ( $failures ) {
	echo "FAILED: {$failures}/{$count}\n";
	exit( 1 );
}
echo "PASSED: {$count}/{$count}\n";
exit( 0 );
