<?php
/**
 * Standalone unit harness for the traversal-pipeline engine
 * (includes/helpers/traversal-pipeline.php).
 *
 * No WordPress required. bws_run_traversal / bws_run_step are a pure fold; the
 * only WP-touching code is bws_pipeline_default_reader, which the tests bypass
 * by injecting a stub $reader (SPEC §V9 — engine pure/deterministic). The pure
 * coercers bws_pipeline_ref_to_posts / bws_pipeline_terms_to_sources are driven
 * directly with shimmed WP_Post/WP_Term.
 *
 * SCOPE (SPEC §V2 shape/silent-empty, §V9 fold semantics, §V6 ref-plural core):
 *   bws_run_traversal()            fold: passthrough, fan-out, short-circuit, order
 *   bws_run_step()                 dispatch: unknown type/kind → [], input-kind gate
 *   bws_pipeline_ref_to_posts()    plural: EVERY id, no first-only collapse (§V6)
 *   bws_pipeline_terms_to_sources()WP_Term[] → term sources
 *   bws_collect_value_list()       FW-49 L3 combining fold: slice/suppress/
 *                                  render/drop/link-gate/join (CONTEXT.md I12)
 *
 * EXCLUDED — the live reader (bws_pipeline_default_reader: get_post_meta/get_field/
 * get_the_terms) and the factory (T2, its own precedence fixtures). Manual sweep
 * = T10.
 *
 * Run:  php tools/test/traversal-pipeline-test.php
 * Exit 0 = all pass, 1 = any failure.
 *
 * @package BWS_Dynamic_Tags
 */

error_reporting( E_ALL & ~E_DEPRECATED );

define( 'ABSPATH', __DIR__ );

// Minimal WP shims — the engine references WP_Post/WP_Term in the pure coercers
// and bws_extract_post_id; the live reader (get_post_meta etc.) is never called.
if ( ! class_exists( 'WP_Post' ) ) {
	class WP_Post { public $ID; public function __construct( $id ) { $this->ID = $id; } }
}
if ( ! class_exists( 'WP_Term' ) ) {
	class WP_Term { public $term_id; public function __construct( $id ) { $this->term_id = $id; } }
}
if ( ! class_exists( 'WP_User' ) ) {
	class WP_User { public $ID; public function __construct( $id ) { $this->ID = $id; } }
}

// bws_extract_post_id lives in field-helpers.php (load-safe, but pulls the whole
// file + its own WP deps). Reproduce the single dependency inline — the engine
// calls it from bws_pipeline_ref_to_posts. Keep byte-equivalent to the shipped
// helper so the test exercises real extraction behavior.
if ( ! function_exists( 'bws_extract_post_id' ) ) {
	function bws_extract_post_id( $post_data ) {
		if ( $post_data instanceof WP_Post ) { return $post_data->ID; }
		if ( is_object( $post_data ) && isset( $post_data->ID ) ) { return $post_data->ID; }
		if ( is_numeric( $post_data ) ) { return intval( $post_data ); }
		if ( is_array( $post_data ) ) {
			if ( isset( $post_data['ID'] ) ) { return $post_data['ID']; }
			if ( ! empty( $post_data ) ) { return bws_extract_post_id( reset( $post_data ) ); }
		}
		return false;
	}
}

// SOURCE-GATE STUB. The real gate lives in source-usable.php, which no harness
// requires, so this definition is the only one (plan §S20 corrected — the harness
// supplies its own predicate; the REAL gate names get_post/current_user_can and is
// integration-tested on the testbed, never here). Controllable: a source carrying
// '__gated' => true is dropped, every other source passes, so pre-gate rows are
// untouched and the gate section below drives budget/stepping-stone behaviour
// through the same default path the shipped callers take.
function bws_is_source_usable( array $source ) { return empty( $source['__gated'] ); }

// LINK-WRAP STUB, defined BEFORE the require so the real file's function_exists
// guard yields to it. The shipped wrapper lives in
// link-helpers.php and resolves its URL through get_permalink / get_term_link /
// get_post_meta, so it cannot run WP-free — and it is not what the FW-85 rows are
// about. What the fold owes it is the CALL: one per value, against that value's own
// identity, with the separator left outside. The stub makes the destination legible
// (<kind>/<id> for a permalink; $GLOBALS['stub_link_urls'] keyed '<kind>:<id>' for a
// linkTo:'key' read) and models an unresolvable URL the way the real one does — an
// empty URL returns the output UNWRAPPED, which is how a value with an empty URL
// field prints plain beside its linked siblings.
if ( ! function_exists( 'bws_wrap_with_link' ) ) {
	function bws_wrap_with_link( string $output, string $link_to, string $link_key, bool $new_tab, int $id, string $entity_type ): string {
		if ( '' === $output || 'none' === $link_to || '' === $link_to ) {
			return $output;
		}
		if ( 'permalink' === $link_to ) {
			$url = '/' . $entity_type . '/' . $id;
		} elseif ( 'key' === $link_to && '' !== $link_key ) {
			$url = (string) ( $GLOBALS['stub_link_urls'][ $entity_type . ':' . $id ] ?? '' );
		} else {
			$url = '';
		}
		if ( '' === $url ) {
			return $output;
		}
		$attrs = ' href="' . $url . '"';
		if ( $new_tab ) {
			$attrs .= ' target="_blank" rel="noopener noreferrer"';
		}
		return '<a' . $attrs . '>' . $output . '</a>';
	}
}
$GLOBALS['stub_link_urls'] = array();

require __DIR__ . '/../../includes/helpers/traversal-pipeline.php';

// sanitize_key shim — the assemble-steps helper (in field-helpers.php) uses it.
// Reproduce just that one pure function so we can test step assembly WP-free.
if ( ! function_exists( 'sanitize_key' ) ) {
	// LOWERCASE FIRST, then strip (WP's order) — the reverse deletes every capital.
	function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
}
// wp_validate_boolean shim — bws_flag_is_on() (slot-fold.php), which bws_collect_value_list()
// calls for `newTab`, delegates to it.
if ( ! function_exists( 'wp_validate_boolean' ) ) {
	// Core's body, verbatim (wp-includes/functions.php).
	function wp_validate_boolean( $value ) {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) && 'false' === strtolower( $value ) ) {
			return false;
		}
		return (bool) $value;
	}
}
// BOTH step assemblers are now REAL, not copies. Since 1.17.0 (5h) they are thin
// adapters over the chain compiler and live together in slot-fold-compile.php, which is
// pure (one sanitize_key, shimmed above) — so the file loads here and the assemble/§V13
// rows below drive the shipped code. They used to be inline copies of two functions
// buried among WP-dependent siblings in field-helpers.php / base-shared.php; the
// compiler's own cases live in tools/test/fold-chain-compile-test.php, and the rows here
// stay as the equivalence guard on the ENGINE side of the same seam.
require __DIR__ . '/../../includes/helpers/serialization-order.php';
require __DIR__ . '/../../includes/helpers/slot-fold.php';
require __DIR__ . '/../../includes/helpers/slot-fold-compile.php';

// The ambient TERM/USER gates are loaded from base-shared.php, not copied. They
// used to be inline copies "kept byte-equivalent to the shipped source", and when
// FW-63 replaced their three token tests with one chain query the copies went on
// passing against a rule the plugin no longer had — the exact drift the house
// pattern's own caveat warns about. base-shared.php defines functions only, so it
// loads inert behind the shims below.
if ( ! function_exists( '__' ) ) {
	function __( $s, $d = null ) { return $s; }
}
foreach ( array( 'add_action', 'add_filter', 'do_action', 'apply_filters' ) as $wp_fn ) {
	if ( ! function_exists( $wp_fn ) ) {
		eval( "function {$wp_fn}() { return func_num_args() > 1 ? func_get_arg(1) : null; }" );
	}
}
require __DIR__ . '/../../includes/tags/base-shared.php';

// The analog readers branch on bws_use_effective() (FW-142) — loaded REAL, same reason.
require_once __DIR__ . '/../../includes/helpers/registration-helpers.php';

// The ambient-analog SEAM (1.19.0, the twins' successor) derives link identity
// through bws_source_link_identity(), which lives in field-helpers.php — loaded
// REAL, not copied (function definitions only; inert behind the same shims).
require __DIR__ . '/../../includes/helpers/field-helpers.php';

// Value-read stubs for the seam rows. The property under test is the GATE and
// the DISPATCH — which kind claims, off which entity, with what derived
// identity — never a core's rendering: the cores are WP-bound and integration-
// tested on the testbed. Sentinel values make the dispatch legible in the
// expectations, and a mis-wired arm (term reader asked for a user, or the
// reverse) surfaces as the wrong sentinel rather than as a silent ''.
function bws_term_title_core( $term_id, $options, $instance ) { return 'TERM_TITLE_' . (int) $term_id; }
function get_the_author_meta( $field, $user_id ) { return 'USER_' . $field . '_' . (int) $user_id; }
function bws_user_custom_image_core( $user_id, $options, $instance ) { return 'USER_IMAGE_' . (int) $user_id; }
function bws_gb_tag_output( $value, $options = array(), $instance = null ) { return $value; }

// §V14 src:ref list-mode collapse — the post-kind id extraction from a fanned-out
// ref source list. Mirrors bws_base_post_ids_from_source's filter (post-kind only,
// order preserved, id>0); tested as a pure list transform so no WP reader is needed
// (the fan-out itself is covered by the V6 rows via injected readers).
function ids_post_kind_only( array $sources ): array {
	$ids = array();
	foreach ( $sources as $src ) {
		if ( is_array( $src ) && 'post' === ( $src['kind'] ?? '' ) ) {
			$id = (int) ( $src['id'] ?? 0 );
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}
	}
	return $ids;
}

// ── tiny assert harness ─────────────────────────────────────────────────────
$GLOBALS['pass'] = 0;
$GLOBALS['fail'] = 0;

function eq( $label, $expected, $actual ) {
	if ( $expected === $actual ) {
		$GLOBALS['pass']++;
		return;
	}
	$GLOBALS['fail']++;
	echo "FAIL: $label\n";
	echo '  expected: ' . json_encode( $expected ) . "\n";
	echo '  actual:   ' . json_encode( $actual ) . "\n";
}

// Convenience: a resolved source.
function post_src( $id ) { return array( 'kind' => 'post', 'id' => $id ); }
function term_src( $id ) { return array( 'kind' => 'term', 'id' => $id ); }
function user_src( $id ) { return array( 'kind' => 'user', 'id' => $id ); }

// A stub reader keyed off the step 'field'/'slug' so tests control fan-out
// without any WP call. Returns whatever the fixture maps a (kind,id) to.
function make_reader( $map ) {
	return function ( $step, $source ) use ( $map ) {
		$k = $source['kind'] . ':' . ( $source['id'] ?? '?' );
		return $map[ $k ] ?? '';
	};
}

// ── §V9 — fold semantics ─────────────────────────────────────────────────────

// Empty steps → passthrough, unchanged, order intact.
eq(
	'V9 empty steps passthrough',
	array( post_src( 1 ), post_src( 2 ) ),
	bws_run_traversal( array( post_src( 1 ), post_src( 2 ) ), array() )
);

// Single ref step, fan-out 1 → N (a relationship field with 3 targets).
$reader = make_reader( array( 'post:10' => array( 21, 22, 23 ) ) );
eq(
	'V9/V6 ref fan-out 1->N',
	array( post_src( 21 ), post_src( 22 ), post_src( 23 ) ),
	bws_run_traversal( array( post_src( 10 ) ), array( array( 'type' => 'refs', 'field' => 'rel' ) ), $reader )
);

// Fan-out preserves document order across multiple input sources.
$reader = make_reader( array( 'post:1' => array( 100, 101 ), 'post:2' => array( 200 ) ) );
eq(
	'V9 order preserved across sources',
	array( post_src( 100 ), post_src( 101 ), post_src( 200 ) ),
	bws_run_traversal( array( post_src( 1 ), post_src( 2 ) ), array( array( 'type' => 'refs', 'field' => 'rel' ) ), $reader )
);

// ── §S48 — the source gate (I19: a gated-out source never spends limit budget) ──
// The DEFAULT path runs this harness's stub gate (drops '__gated' sources); the
// explicit-$gate rows drive the injected parameter the same way shipped consumers
// could. The REAL bws_is_source_usable body is WP-bound and integration-tested only.

// The INITIAL source list is gated, not just hop produce (depth-0 reads covered).
eq(
	'S48 initial list gated (default gate)',
	array( post_src( 1 ) ),
	bws_run_traversal( array( post_src( 1 ), array( 'kind' => 'post', 'id' => 2, '__gated' => true ) ), array() )
);

// Gate runs BEFORE the per-step limit slice: with limit(1) and the first produced
// source gated out, the SECOND source takes the slot — a gated source spent none.
$reader = make_reader( array( 'post:10' => array( 21, 22, 23 ) ) );
$gate21 = function ( array $s ) { return 21 !== (int) ( $s['id'] ?? 0 ); };
eq(
	'S48 gate before limit slice — budget not consumed',
	array( post_src( 22 ) ),
	bws_run_traversal(
		array( post_src( 10 ) ),
		array( array( 'type' => 'refs', 'field' => 'rel', 'limit' => 1 ) ),
		$reader,
		$gate21
	)
);

// STEPPING-STONE CUT: a gated intermediate's subtree is unreachable — its reads
// never happen. Recording reader proves post:21 is never consulted.
$calls  = array();
$rec    = function ( $step, $source ) use ( &$calls ) {
	$k       = $source['kind'] . ':' . ( $source['id'] ?? '?' );
	$calls[] = $k;
	$map     = array( 'post:1' => array( 21, 22 ), 'post:22' => array( 31 ) );
	return $map[ $k ] ?? '';
};
eq(
	'S48 stepping stone cut — gated hop subtree unread',
	array( post_src( 31 ) ),
	bws_run_traversal(
		array( post_src( 1 ) ),
		array( array( 'type' => 'refs', 'field' => 'a' ), array( 'type' => 'refs', 'field' => 'b' ) ),
		$rec,
		$gate21
	)
);
eq( 'S48 gated intermediate never read', false, in_array( 'post:21', $calls, true ) );

// An explicit permissive $gate OVERRIDES the default — the parameter is the seam.
eq(
	'S48 injected gate overrides default',
	array( array( 'kind' => 'post', 'id' => 2, '__gated' => true ) ),
	bws_run_traversal( array( array( 'kind' => 'post', 'id' => 2, '__gated' => true ) ), array(), null, function () { return true; } )
);

// Chained steps: ref → ref.
$reader = make_reader( array( 'post:1' => array( 5 ), 'post:5' => array( 9, 8 ) ) );
eq(
	'V9 chained ref->ref',
	array( post_src( 9 ), post_src( 8 ) ),
	bws_run_traversal(
		array( post_src( 1 ) ),
		array( array( 'type' => 'refs', 'field' => 'a' ), array( 'type' => 'refs', 'field' => 'b' ) ),
		$reader
	)
);

// Short-circuit: first step empties → [], later step never consulted.
$reader = make_reader( array( 'post:1' => '' /* miss */ ) );
$touched = false;
$spy = function ( $step, $source ) use ( &$touched, $reader ) {
	if ( 'b' === ( $step['field'] ?? '' ) ) { $touched = true; }
	return $reader( $step, $source );
};
eq(
	'V9 short-circuit empties chain',
	array(),
	bws_run_traversal(
		array( post_src( 1 ) ),
		array( array( 'type' => 'refs', 'field' => 'a' ), array( 'type' => 'refs', 'field' => 'b' ) ),
		$spy
	)
);
eq( 'V9 short-circuit skips later step', false, $touched );

// ── §V2 — shape + silent-empty ───────────────────────────────────────────────

// Unknown step type → [].
eq( 'V2 unknown step type', array(), bws_run_step( array( 'type' => 'bogus' ), post_src( 1 ) ) );

// Unknown source kind → [].
eq( 'V2 unknown source kind', array(), bws_run_step( array( 'type' => 'refs', 'field' => 'x' ), array( 'kind' => 'galaxy', 'id' => 1 ) ) );

// Malformed source (no kind) → [].
eq( 'V2 malformed source no kind', array(), bws_run_step( array( 'type' => 'refs', 'field' => 'x' ), array( 'id' => 1 ) ) );

// Malformed step (no type) → [].
eq( 'V2 malformed step no type', array(), bws_run_step( array( 'field' => 'x' ), post_src( 1 ) ) );

// A SITE-ROOTED relationship step resolves (1.17.0). An ACF options page holds
// relationship fields like any other field store, and the `rows` arm has always
// accepted site for exactly that reason — so the old refusal here was an asymmetry
// in one allowlist, not a rule. It was unreachable while `src:site` and `src:ref`
// were alternative values of one flat option; a chain makes it authorable, and it
// would have failed silently (empty chain, no warning).
eq(
	'site-rooted ref hop resolves through the options store',
	array( post_src( 91 ), post_src( 92 ) ),
	bws_run_step(
		array( 'type' => 'refs', 'field' => 'featured_partner' ),
		array( 'kind' => 'site' ),
		make_reader( array( 'site:?' => array( 91, 92 ) ) )
	)
);
// A MISS off the site store is still empty, so the chain short-circuits as ever.
eq(
	'site-rooted ref miss is still empty',
	array(),
	bws_run_step( array( 'type' => 'refs', 'field' => 'nope' ), array( 'kind' => 'site' ), make_reader( array() ) )
);

// srcTermIn valid input is post only — term input → [].
eq( 'V2 srcTermIn rejects term input', array(), bws_run_step( array( 'type' => 'terms', 'slug' => 'category' ), term_src( 3 ), make_reader( array() ) ) );

// ── §V6 — ref plural core (no first-only collapse) ───────────────────────────

// The load-bearing plural assertion: a 3-target field yields 3 sources, NOT 1.
eq(
	'V6 ref keeps ALL targets (WP_Post list)',
	array( post_src( 7 ), post_src( 8 ), post_src( 9 ) ),
	bws_pipeline_ref_to_posts( array( new WP_Post( 7 ), new WP_Post( 8 ), new WP_Post( 9 ) ) )
);

// Mixed ACF shapes in a list all extract.
eq(
	'V6 ref mixed id/object/assoc list',
	array( post_src( 4 ), post_src( 5 ), post_src( 6 ) ),
	bws_pipeline_ref_to_posts( array( 4, new WP_Post( 5 ), array( 'ID' => 6 ) ) )
);

// A single assoc row with 'ID' is ONE post, not a list (precedence vs collapse).
eq(
	'V6 single assoc row is one post',
	array( post_src( 42 ) ),
	bws_pipeline_ref_to_posts( array( 'ID' => 42 ) )
);

// Single scalar id → one post.
eq( 'V6 single scalar id', array( post_src( 3 ) ), bws_pipeline_ref_to_posts( 3 ) );

// Empty / null ref → [].
eq( 'V6 empty ref', array(), bws_pipeline_ref_to_posts( '' ) );
eq( 'V6 null ref', array(), bws_pipeline_ref_to_posts( null ) );
eq( 'V6 empty array ref', array(), bws_pipeline_ref_to_posts( array() ) );

// review #2 — a STRING-KEYED assoc WITHOUT 'ID' is ONE field value (an ACF group/
// map/row), NOT a post list. Must NOT fabricate a bogus post from every scalar
// member. bws_extract_post_id applies its own precedence (no ID key → first member).
eq(
	'#2 string-keyed assoc is NOT a post list',
	array( post_src( 123 ) ), // ['post'=>123,'qty'=>2] → single value → extract_post_id → first member 123, NOT posts 123 AND 2
	bws_pipeline_ref_to_posts( array( 'post' => 123, 'qty' => 2 ) )
);
eq(
	'#2 string-keyed assoc of non-ids → []',
	array(), // ['label'=>'x','note'=>'y'] → single value → no numeric first member → dropped
	bws_pipeline_ref_to_posts( array( 'label' => 'x', 'note' => 'y' ) )
);
// A genuine sequential relationship list still fans out (regression guard for the fix).
eq(
	'#2 sequential id list still fans out',
	array( post_src( 11 ), post_src( 22 ) ),
	bws_pipeline_ref_to_posts( array( 11, 22 ) )
);

// #202 — an int-keyed list with GAPS (plain meta after array_filter()) is still a list.
eq(
	'#202 gapped int keys fan out',
	array( post_src( 5 ), post_src( 7 ), post_src( 9 ) ),
	bws_pipeline_ref_to_posts( array( 0 => 5, 2 => 7, 3 => 9 ) )
);
eq(
	'#202 out-of-order int keys keep stored order',
	array( post_src( 7 ), post_src( 5 ) ),
	bws_pipeline_ref_to_posts( array( 2 => 7, 0 => 5 ) )
);
eq(
	'#202 one string key makes it ONE value',
	// Green before #202 too: turns red only if the list test widens to "any int key".
	array( post_src( 5 ) ), // single value → extract_post_id → first member 5, NOT posts 5 AND 7
	bws_pipeline_ref_to_posts( array( 0 => 5, 'x' => 7 ) )
);

// ── srcTermIn coercion ───────────────────────────────────────────────────────

eq(
	'srcTermIn WP_Term[] -> term sources',
	array( term_src( 11 ), term_src( 12 ) ),
	bws_pipeline_terms_to_sources( array( new WP_Term( 11 ), new WP_Term( 12 ) ) )
);
eq( 'srcTermIn non-array -> []', array(), bws_pipeline_terms_to_sources( false ) );

// End-to-end srcTermIn step through the fold with a stub reader.
$reader = make_reader( array( 'post:50' => array( new WP_Term( 60 ), new WP_Term( 61 ) ) ) );
eq(
	'srcTermIn step fan-out via fold',
	array( term_src( 60 ), term_src( 61 ) ),
	bws_run_traversal( array( post_src( 50 ) ), array( array( 'type' => 'terms', 'slug' => 'category' ) ), $reader )
);

// #44: compound [ref, srcTermIn] through the fold — ref off a TERM base yields
// related posts, then srcTermIn hops those posts to their terms. Proves the
// chain the assembler now emits actually resolves end-to-end.
$reader = make_reader( array(
	'term:3'   => array( 100, 101 ),                     // ref off term 3 -> posts 100,101
	'post:100' => array( new WP_Term( 200 ) ),           // srcTermIn off post 100 -> term 200
	'post:101' => array( new WP_Term( 201 ) ),           // srcTermIn off post 101 -> term 201
) );
eq(
	'#44 ref+srcTermIn compound via fold (term -> posts -> terms)',
	array( term_src( 200 ), term_src( 201 ) ),
	bws_run_traversal(
		array( term_src( 3 ) ),
		array(
			array( 'type' => 'refs', 'field' => 'related' ),
			array( 'type' => 'terms', 'slug' => 'category' ),
		),
		$reader
	)
);

// ── §V1/§V7 — factory precedence (injected signals, probe truth table) ───────
//
// Drives bws_resolve_base_source with injected $signals so dispatch is pure.
// Branches touching SourceRegistry (explicit registry src, current-post
// fallback) need the live path — covered by the T10 manual sweep, not here.
// These rows lock the ambient/loop/explicit-site precedence that is pure.

// Signal builders.
function sig( $overrides = array() ) {
	return array_merge(
		array(
			'queried_kind' => null,
			'queried_id'   => 0,
			'is_tax'       => false,
			'loop'         => array( 'in_loop' => false, 'item_post_id' => false, 'loop_item' => null ),
		),
		$overrides
	);
}

// V7: bare tag on a term archive → term source (queried_object=term, no loop).
eq(
	'V7 term archive -> term source',
	array( 'kind' => 'term', 'id' => 34 ),
	bws_resolve_base_source( array(), null, sig( array( 'queried_kind' => 'term', 'queried_id' => 34, 'is_tax' => true ) ) )
);

// V1: the loop ITEM WINS over ambient term (bare tag inside a query loop on an
// archive reads the ITEM, not the term — the precedence that stops the leak).
eq(
	'V1 loop item wins over ambient term',
	array( 'kind' => 'post', 'id' => 48418 ),
	bws_resolve_base_source(
		array(),
		null,
		array(
			'queried_kind' => 'term',
			'queried_id'   => 34,
			'is_tax'       => true,
			'loop'         => array( 'in_loop' => true, 'item_post_id' => 48418, 'loop_item' => null ),
		)
	)
);

// V7 explicit-wins: src:site beats an ambient term archive.
eq(
	'V7 explicit src:site beats ambient term',
	array( 'kind' => 'site' ),
	bws_resolve_base_source( array( 'src' => 'site' ), null, sig( array( 'queried_kind' => 'term', 'queried_id' => 34, 'is_tax' => true ) ) )
);

// A repeater row (in a loop, no post behind it) → meta_row.
eq(
	'flat repeater row -> meta_row',
	array( 'kind' => 'meta_row', 'row' => array( 'name' => 'x' ) ),
	bws_resolve_base_source(
		array(),
		null,
		array(
			'queried_kind' => null,
			'queried_id'   => 0,
			'is_tax'       => false,
			'loop'         => array( 'in_loop' => true, 'item_post_id' => false, 'loop_item' => array( 'name' => 'x' ) ),
		)
	)
);

// With a loop that knows the definitions, the same row carries `fields`, the key a
// `rows` step's row carries; the values still come from the row itself.
$tp_loop = static function ( $fields ) {
	return array(
		'queried_kind' => null,
		'queried_id'   => 0,
		'is_tax'       => false,
		'loop'         => array( 'in_loop' => true, 'item_post_id' => false, 'loop_item' => array( 'name' => 'x' ), 'row_fields' => $fields ),
	);
};
$tp_fields = array( 'name' => array( 'name' => 'name', 'type' => 'text' ) );
eq(
	'repeater row whose loop knows the definitions -> meta_row carrying fields',
	array( 'kind' => 'meta_row', 'row' => array( 'name' => 'x' ), 'fields' => $tp_fields ),
	bws_resolve_base_source( array(), null, $tp_loop( $tp_fields ) )
);
eq(
	'repeater row whose loop was declined (null) -> the row alone',
	array( 'kind' => 'meta_row', 'row' => array( 'name' => 'x' ) ),
	bws_resolve_base_source( array(), null, $tp_loop( null ) )
);

// ── #123 — THE LOOP'S ITEM IS THE SOURCE, WHATEVER KIND IT IS ────────────────
//
// A co-resident query extension can loop over TERMS or USERS. GB passes no
// $fallback_type to `generateblocks_dynamic_tag_id`, so such an extension cannot
// tell a post fallback from a term one and hands the item's id to a POST fallback;
// term ids and post ids collide on every install (term 1, post 1). The factory now
// takes the item's own kind from bws_get_loop_item_context() instead, which is why
// none of these rows carries a query-type string: recognition is keyed on the item's
// SHAPE, and the factory only maps the answer.
//
// Signals here are INJECTED, so what these rows pin is the mapping, not the
// recognition. What decides an item's kind is bws_classify_loop_item()'s PHPDoc, and
// the shape rules themselves are pinned in `tools/test/loop-item-classify-test.php`
// (stubbed WP lookups, no site). The rendered proof is `tools/test/loop-test-matrix.md`
// §QL on /matrix-loops/.

function loop_sig( $loop ) {
	return array(
		'queried_kind' => null,
		'queried_id'   => 0,
		'is_tax'       => false,
		'loop'         => $loop,
	);
}

eq(
	'#123 term loop item -> term source',
	array( 'kind' => 'term', 'id' => 7 ),
	bws_resolve_base_source( array(), null, loop_sig( array( 'in_loop' => true, 'item_post_id' => false, 'loop_item' => null, 'item_kind' => 'term', 'item_id' => 7 ) ) )
);

eq(
	'#123 user loop item -> user source',
	array( 'kind' => 'user', 'id' => 4 ),
	bws_resolve_base_source( array(), null, loop_sig( array( 'in_loop' => true, 'item_post_id' => false, 'loop_item' => null, 'item_kind' => 'user', 'item_id' => 4 ) ) )
);

// ── #19 / FW-9 — query-context kinds (injected signals, 1.19.0) ──────────────
//
// Five entity-LESS contexts resolve a query_context source carrying sub-kind +
// payload (ADR 0002 variable payload; no id, no fields, L2 skipped). Signals
// injected — recognition (is_404/is_search/…) is live-WP and integration-
// tested via the C-rows; these rows pin the factory's MAPPING and precedence.

foreach ( array(
	array( 'post_type_archive', array( 'post_type' => 'staff', 'label' => 'Staff' ) ),
	array( 'date', array( 'year' => 2026, 'monthnum' => 7, 'day' => 0 ) ),
	array( 'search', array( 's' => 'searchpin' ) ),
	array( '404', array() ),
	array( 'latest_home', array() ),
) as list( $qc_sub, $qc_payload ) ) {
	eq(
		"FW-9 {$qc_sub} -> query_context source",
		array( 'kind' => 'query_context', 'sub' => $qc_sub, 'payload' => $qc_payload ),
		bws_resolve_base_source( array(), null, sig( array( 'query_context' => $qc_sub, 'query_payload' => $qc_payload ) ) )
	);
	// Explicit src still wins on every one of them (author intent is step 1).
	eq(
		"FW-9 explicit src:site beats {$qc_sub}",
		array( 'kind' => 'site' ),
		bws_resolve_base_source( array( 'src' => 'site' ), null, sig( array( 'query_context' => $qc_sub, 'query_payload' => $qc_payload ) ) )
	);
	// A query-loop item still wins over the ambient context on every one of them.
	eq(
		"FW-9 loop item beats {$qc_sub}",
		array( 'kind' => 'post', 'id' => 48418 ),
		bws_resolve_base_source(
			array(),
			null,
			sig( array(
				'query_context' => $qc_sub,
				'query_payload' => $qc_payload,
				'loop'          => array( 'in_loop' => true, 'item_post_id' => 48418, 'loop_item' => null ),
			) )
		)
	);
}

// Absent payload key degrades to an empty array, never null.
eq(
	'FW-9 payload defaults to empty array',
	array( 'kind' => 'query_context', 'sub' => '404', 'payload' => array() ),
	bws_resolve_base_source( array(), null, sig( array( 'query_context' => '404' ) ) )
);

// A term loop item still LOSES to an explicit src, exactly as a post row does —
// author intent is step 1 and the loop is step 2.
eq(
	'#123 explicit src:site beats a term loop item',
	array( 'kind' => 'site' ),
	bws_resolve_base_source( array( 'src' => 'site' ), null, loop_sig( array( 'in_loop' => true, 'item_post_id' => false, 'loop_item' => null, 'item_kind' => 'term', 'item_id' => 7 ) ) )
);

// And a term loop item BEATS an ambient term archive, the same way a post row does:
// the loop is nearer than the page.
eq(
	'#123 term loop item beats the ambient term archive',
	array( 'kind' => 'term', 'id' => 7 ),
	bws_resolve_base_source(
		array(),
		null,
		array(
			'queried_kind' => 'term',
			'queried_id'   => 34,
			'is_tax'       => true,
			'loop'         => array( 'in_loop' => true, 'item_post_id' => false, 'loop_item' => null, 'item_kind' => 'term', 'item_id' => 7 ),
		)
	)
);

// THE REFUSAL, and it is the half that makes recognising two shapes cheap: the term
// and user arms already existed, any FUTURE shape has none, and falling through
// returns a plausible value from an entity the wire never named ([I15]). An
// unreadable item is NOT "no loop" — that distinction is the whole fix.
eq(
	'#123 unreadable loop item REFUSES rather than falling through',
	array( 'kind' => BWS_SOURCE_KIND_UNRESOLVED ),
	bws_resolve_base_source( array(), null, loop_sig( array( 'in_loop' => true, 'item_post_id' => false, 'loop_item' => null, 'item_kind' => 'unknown', 'item_id' => 0 ) ) )
);

// It refuses over an ambient term archive too — a fallthrough that lands on a REAL
// entity is the dangerous one, since nothing looks broken.
eq(
	'#123 an unreadable item refuses over an ambient term archive',
	array( 'kind' => BWS_SOURCE_KIND_UNRESOLVED ),
	bws_resolve_base_source(
		array(),
		null,
		array(
			'queried_kind' => 'term',
			'queried_id'   => 34,
			'is_tax'       => true,
			'loop'         => array( 'in_loop' => true, 'item_post_id' => false, 'loop_item' => null, 'item_kind' => 'unknown', 'item_id' => 0 ),
		)
	)
);

// A loop item that IS a post keeps its old answer, and the published `item_post_id`
// key is what still decides it — the post arm is read before any item_kind branch.
eq(
	'#123 a post item is unchanged, read from item_post_id',
	array( 'kind' => 'post', 'id' => 48418 ),
	bws_resolve_base_source( array(), null, loop_sig( array( 'in_loop' => true, 'item_post_id' => 48418, 'loop_item' => null, 'item_kind' => 'post', 'item_id' => 48418 ) ) )
);

// V1: NO ambient term + no loop → falls through to current-post path. With no
// SourceRegistry loaded in this harness, current-post id resolves 0 → post/0.
// Confirms $post is never consulted for ambient (there is none here) and the
// fallthrough shape is a post source.
eq(
	'V1 no ambient -> current post fallthrough shape',
	array( 'kind' => 'post', 'id' => 0 ),
	bws_resolve_base_source( array(), null, sig() )
);

// DECISION 1 — OUR REGISTRY NOT LOADING IS A FACT ABOUT THE PLUGIN, NOT A FACT ABOUT
// THE WIRE. bws_factory_registry_source() declines three ways and only two of them
// refuse (#75/#76); this is the third, and it must keep falling through to ambient.
// Refusing here would answer a question about the author's tag with a fact about our
// load state, and its blast radius is unbounded — every tag carrying any source token
// on the entire site.
//
// ASSERTED HERE ON PURPOSE: this is the only point in the run where the registry
// genuinely is absent, since the registry section at the foot of the file requires it
// in. The row below pins that precondition, because without it this assertion would go
// quietly vacuous the day someone hoists the require — and a vacuous pass on THIS row
// reads as "the load-fallthrough is safe" while proving nothing.
eq(
	'V1 registry unavailable -> falls through to ambient, never a refusal',
	array( 'kind' => 'post', 'id' => 0 ),
	bws_resolve_base_source( array( 'src' => 'nosuchsource' ), null, sig() )
);
eq(
	'…and the registry really is absent at this point (else the row above is vacuous)',
	false,
	class_exists( '\BWS\DynamicTags\SourceRegistry' )
);

// V1 leak-guard (search/404 shape): queried_kind null + no loop. The probe
// showed $post leaks the main query's first row on search/404 — the factory
// must NOT consult it. Injected signals carry NO queried entity and NO loop,
// so dispatch reaches the current-post path (post/0 here) — never a stale post.
// (No 'search'/'404' kind yet; those contexts fall through, SPEC §C4.)
eq(
	'V1 search/404 no-entity does NOT read stale post',
	array( 'kind' => 'post', 'id' => 0 ),
	bws_resolve_base_source( array(), null, sig( array( 'queried_kind' => null, 'queried_id' => 0 ) ) )
);

// V11: src:ref on a term archive bases on the AMBIENT TERM (ref is a step; the
// term is the ambient resolved source, ref hops its field term→post). This
// FIXES today's leak (GB get_id('post')=get_the_ID()=stale first-loop post on
// an archive). Ambient-term-as-ref-base = V7 applied to ref, not the deferred
// pin-a-specific-primary parity gap.
eq(
	'V11 src:ref on term archive bases on ambient term',
	array( 'kind' => 'term', 'id' => 34 ),
	bws_resolve_base_source(
		array( 'src' => 'ref', 'ref' => 'related' ),
		null,
		sig( array( 'queried_kind' => 'term', 'queried_id' => 34, 'is_tax' => true ) )
	)
);

// ── §V17 — degenerate term context → empty, never the leaked post ────────────
//
// Conditional tags claim a taxonomy archive but no WP_Term resolved
// (term_context_unresolved). A bare tag must short-circuit to empty, NOT fall
// through to the current/leaked post.

// V17: bare tag, term_context_unresolved → array() (empty), NOT post/0.
eq(
	'V17 unresolved term context -> empty',
	array(),
	bws_resolve_base_source( array(), null, sig( array( 'term_context_unresolved' => true ) ) )
);

// V17: explicit src:site still wins over the flag (flag check is AFTER explicit).
eq(
	'V17 explicit src:site beats unresolved-term flag',
	array( 'kind' => 'site' ),
	bws_resolve_base_source( array( 'src' => 'site' ), null, sig( array( 'term_context_unresolved' => true ) ) )
);

// V17: a loop item still wins over the flag (loop precedes the flag check).
eq(
	'V17 loop item beats unresolved-term flag',
	array( 'kind' => 'post', 'id' => 555 ),
	bws_resolve_base_source(
		array(),
		null,
		array(
			'queried_kind'            => null,
			'queried_id'              => 0,
			'is_tax'                  => false,
			'term_context_unresolved' => true,
			'loop'                    => array( 'in_loop' => true, 'item_post_id' => 555, 'loop_item' => null ),
		)
	)
);

// V17: a RESOLVED term (normal archive) is unaffected — still returns the term.
eq(
	'V17 resolved term unaffected',
	array( 'kind' => 'term', 'id' => 34 ),
	bws_resolve_base_source( array(), null, sig( array( 'queried_kind' => 'term', 'queried_id' => 34, 'is_tax' => true ) ) )
);

// ── #219 — post type archive whose queried object is a PAGE ─────────────────
//
// A page assigned to a post type archive (the WooCommerce shop page) leaves the page as
// the queried object. The capture reports it as queried_kind 'post'; the factory must
// answer with THAT page, not fall through to step 4's current-post read, which on an
// archive is the main query's first row. Recognition (is_post_type_archive() plus the
// queried object's class) is live WP, measured on the testbed's Shop page.
//
// REVERT THAT TURNS THIS ROW RED: delete step 3c2 in bws_resolve_base_source(); the row
// then reads post/0 (the current-post step), as it did before the fix.

eq(
	'#219 page queried on a post type archive -> that page, not the first row',
	array( 'kind' => 'post', 'id' => 5 ),
	bws_resolve_base_source( array(), null, sig( array( 'queried_kind' => 'post', 'queried_id' => 5 ) ) )
);

// A post type archive whose queried object is neither a post type nor a post claims an
// archive and names no entity, the same degenerate shape as an unresolved term context:
// empty, never the first row. REVERT THAT TURNS IT RED: delete step 3b2 in
// bws_resolve_base_source(); the row then reads post/0. Only this step is asserted here;
// the capture side that sets the flag is not run live, since no real archive is known
// whose queried object is neither a post type nor a post.
eq(
	'#219 unresolved post type archive -> empty',
	array(),
	bws_resolve_base_source( array(), null, sig( array( 'post_type_archive_unresolved' => true ) ) )
);

// ── T4 seam step assembly (pure options → steps) ─────────────────────────────

// srcTermIn → single term-hop step, terminal (no ref appended).
eq(
	'assemble srcTermIn -> term-hop step',
	array( array( 'type' => 'terms', 'slug' => 'category' ) ),
	bws_field_values_assemble_steps( array( 'srcTermIn' => 'category' ) )
);

// src:ref + ref key → ref step (V6 plural fan-out happens at run time).
eq(
	'assemble src:ref -> ref step',
	array( array( 'type' => 'refs', 'field' => 'related' ) ),
	bws_field_values_assemble_steps( array( 'src' => 'ref', 'ref' => 'related' ) )
);

// #44: src:ref + srcTermIn COMPOUND, emitting [ref, srcTermIn] in that order.
// ref hops source -> related posts, then srcTermIn hops those posts -> terms.
// Order is load-bearing: srcTermIn needs the post kind ref produces.
eq(
	'assemble src:ref + srcTermIn -> [ref, srcTermIn] (compound, #44)',
	array(
		array( 'type' => 'refs', 'field' => 'x' ),
		array( 'type' => 'terms', 'slug' => 'post_tag' ),
	),
	bws_field_values_assemble_steps( array( 'srcTermIn' => 'post_tag', 'src' => 'ref', 'ref' => 'x' ) )
);

// Bare / current / site → NO steps (base source read directly).
eq( 'assemble bare -> no steps', array(), bws_field_values_assemble_steps( array() ) );
eq( 'assemble src:current -> no steps', array(), bws_field_values_assemble_steps( array( 'src' => 'current' ) ) );
eq( 'assemble src:site -> no steps', array(), bws_field_values_assemble_steps( array( 'src' => 'site' ) ) );

// src:ref WITHOUT a ref key → an ARGUMENT-LESS step, never no step (#74). The engine
// answers '' for a field-less refs read, so the chain short-circuits and the tag renders
// nothing. Dropping the step left the chain with no steps at all, which resolves the
// AMBIENT entity — the tag read the post you were standing on.
eq( 'assemble src:ref no key -> argument-less step', array( array( 'type' => 'refs' ) ), bws_field_values_assemble_steps( array( 'src' => 'ref' ) ) );

// ── §V4 — wrapper collapse (bws_first_post_id_from_sources) ──────────────────
//
// The back-compat contract of bws_resolve_post_by_source(): first POST id | false.
// Non-post base (term ambient, meta_row, site) → false, never leak a term/row id
// as a post id. Wrapper callers stay collapse-to-first (plural = SEAM only, §V6).

// First source is a post → its id.
eq( 'V4 first post id', 123, bws_first_post_id_from_sources( array( post_src( 123 ), post_src( 456 ) ) ) );

// Ref-plural collapsed to FIRST for wrapper callers (§V4 vs §V6 seam plural).
eq( 'V4 plural collapses to first', 21, bws_first_post_id_from_sources( array( post_src( 21 ), post_src( 22 ), post_src( 23 ) ) ) );

// Term ambient base (archive) → false, NOT the term id (post-only callers).
eq( 'V4 term base -> false', false, bws_first_post_id_from_sources( array( term_src( 34 ) ) ) );

// meta_row base (src:current on a repeater row) → false (matches old wrapper).
eq( 'V4 meta_row base -> false', false, bws_first_post_id_from_sources( array( array( 'kind' => 'meta_row', 'row' => array( 'x' => 1 ) ) ) ) );

// site base → false.
eq( 'V4 site base -> false', false, bws_first_post_id_from_sources( array( array( 'kind' => 'site' ) ) ) );

// Empty source list (short-circuited traversal / unresolvable) → false.
eq( 'V4 empty sources -> false', false, bws_first_post_id_from_sources( array() ) );

// A post source with id 0 → false (not a usable post id).
eq( 'V4 post id 0 -> false', false, bws_first_post_id_from_sources( array( post_src( 0 ) ) ) );

// ── §V13 — wrapper ref-only step set (B2 fix) ────────────────────────────────
//
// The wrapper NEVER assembles a srcTermIn step (that would hop post->term and
// collapse to false, empty-ing the caller's own srcTermIn branch — B2). Only a
// src:ref hop is a wrapper step. Contrast the seam's assemble-steps, which DOES
// emit srcTermIn (tested above under T4).

// src:ref + key → ref step (same as seam here).
eq( 'V13 wrapper src:ref -> ref step', array( array( 'type' => 'refs', 'field' => 'related' ) ), bws_wrapper_ref_steps( array( 'src' => 'ref', 'ref' => 'related' ) ) );

// srcTermIn set → NO step (wrapper excludes it; caller owns the term hop). The
// load-bearing B2 assertion: seam would emit a srcTermIn step here, wrapper must not.
eq( 'V13 wrapper srcTermIn -> NO step', array(), bws_wrapper_ref_steps( array( 'srcTermIn' => 'category' ) ) );

// srcTermIn + stray src:ref → still no step from the wrapper? src:ref present →
// wrapper emits ITS ref step; srcTermIn is simply ignored by the wrapper (caller
// owns it). Confirms the wrapper only ever cares about ref.
eq( 'V13 wrapper ref beside srcTermIn -> ref step only', array( array( 'type' => 'refs', 'field' => 'x' ) ), bws_wrapper_ref_steps( array( 'src' => 'ref', 'ref' => 'x', 'srcTermIn' => 'category' ) ) );

// Bare / current / site → no wrapper step.
eq( 'V13 wrapper bare -> no step', array(), bws_wrapper_ref_steps( array() ) );
eq( 'V13 wrapper src:current -> no step', array(), bws_wrapper_ref_steps( array( 'src' => 'current' ) ) );
eq( 'V13 wrapper src:site -> no step', array(), bws_wrapper_ref_steps( array( 'src' => 'site' ) ) );
eq( 'V13 wrapper src:ref no key -> argument-less step', array( array( 'type' => 'refs' ) ), bws_wrapper_ref_steps( array( 'src' => 'ref' ) ) );

// ── §V7 — the ambient-analog seam (bws_base_ambient_analog) ───────────────────
//
// One seam replaced the per-kind ambient arm blocks AND the ambient-id twins
// (1.19.0). It claims ONLY for a bare base tag whose chain is root-only
// (render_time) and whose resolved base is an ambient entity kind; every other
// spelling returns NULL and the caller's own post/term/list path runs. These
// rows carry the twins' whole truth table forward — a 0 became null, an id
// became the claim triple with the value from the stubbed reader path and the
// identity DERIVED through bws_source_link_identity().

function seam_title( $base, $options ) { return bws_base_ambient_analog( 'title', $base, $options, null ); }

// Bare tag + term base → the term claim (analog path).
eq(
	'V7 term base bare -> term claim',
	array( 'value' => 'TERM_TITLE_34', 'link_id' => 34, 'link_type' => 'term' ),
	seam_title( term_src( 34 ), array() )
);
eq(
	'V7 term base src:current -> term claim',
	array( 'value' => 'TERM_TITLE_34', 'link_id' => 34, 'link_type' => 'term' ),
	seam_title( term_src( 34 ), array( 'src' => 'current' ) )
);

// Post base → null (post path).
eq( 'V7 post base -> null', null, seam_title( post_src( 10 ), array() ) );

// V11: src:ref on a term base → null (post path runs the term->post ref hop, NOT
// the term's own analog). The load-bearing V11 guard.
eq( 'V11 src:ref on term base -> null (ref hop owns it)', null, seam_title( term_src( 34 ), array( 'src' => 'ref', 'ref' => 'related' ) ) );

// Explicit srcTermIn → null (post->term branch owns it; incoherent from a term base).
eq( 'V7 srcTermIn set -> null', null, seam_title( term_src( 34 ), array( 'srcTermIn' => 'category' ) ) );

// src:site → null (own gate).
eq( 'V7 src:site -> null', null, seam_title( term_src( 34 ), array( 'src' => 'site' ) ) );

// meta_row base → null (only entity kinds claim).
eq( 'V7 meta_row base -> null', null, seam_title( array( 'kind' => 'meta_row', 'row' => array() ), array() ) );

// Entity kind with id 0 → null identity → null (the caller's post path runs,
// exactly as the twins' 0 sent it there).
eq( 'V7 term base id 0 -> null', null, seam_title( term_src( 0 ), array() ) );

// FW-63: the gate asks ONE question — is the chain root-only and rooted at the
// ambient entity — so the CHAIN spelling of each source above answers identically.
// These are the rows that would have caught the arm bug: before the refactor the
// gate saw no `srcTermIn` and no `src:ref` token, fired, and read the ambient
// term's analog on a tag whose source states a hop.
eq( 'FW-63 chain terms hop on term base -> null', null, seam_title( term_src( 34 ), array( 'src' => 'terms,category' ) ) );
eq( 'FW-63 chain refs hop on term base -> null', null, seam_title( term_src( 34 ), array( 'src' => 'refs,related' ) ) );
eq( 'FW-63 chain rows hop on term base -> null', null, seam_title( term_src( 34 ), array( 'src' => 'rows,rows' ) ) );
// A REGISTRY-source root is root-only, so it still reaches the kind switch —
// exactly as the old "src is not site/ref" test let it through.
eq(
	'FW-63 registry root still reaches the kind switch',
	array( 'value' => 'TERM_TITLE_34', 'link_id' => 34, 'link_type' => 'term' ),
	seam_title( term_src( 34 ), array( 'src' => 'related_post' ) )
);
// And on a user base, so the arms cannot drift apart.
eq( 'FW-63 chain hop on user base -> null', null, seam_title( user_src( 7 ), array( 'src' => 'refs,related' ) ) );

// ── #19 author kind — the seam's user arm ─────────────────────────────────────
//
// Symmetric with the term arm: claims ONLY for a bare base tag on an author
// archive (user base, root-only chain). Otherwise null.

eq(
	'author user base bare -> user claim',
	array( 'value' => 'USER_display_name_7', 'link_id' => 7, 'link_type' => 'user' ),
	seam_title( user_src( 7 ), array() )
);
eq(
	'author user base src:current -> user claim',
	array( 'value' => 'USER_display_name_7', 'link_id' => 7, 'link_type' => 'user' ),
	seam_title( user_src( 7 ), array( 'src' => 'current' ) )
);

// Same guards as the term arm: src:ref / src:site / srcTermIn keep their own
// meaning → null (post path / site gate / post->term branch owns the render).
eq( 'author src:ref on user base -> null', null, seam_title( user_src( 7 ), array( 'src' => 'ref', 'ref' => 'related' ) ) );
eq( 'author src:site -> null', null, seam_title( user_src( 7 ), array( 'src' => 'site' ) ) );
eq( 'author srcTermIn set -> null', null, seam_title( user_src( 7 ), array( 'srcTermIn' => 'category' ) ) );

// ── the user carve-out (build-ticket 03 deviation, measured 2026-08-29) ───────
//
// The user arm claims exactly the tags bws_base_user_analog_read() answers
// (title/content/text/image). {{image}} is claimed because the reader's image case is
// bws_user_custom_image_core(), which emits the stated Media Library fallback itself, so
// the claim cannot drop it the way a bare '' would. {{permalink}} is byte-equal either way
// and stays out on the claim-what-you-answer rule; the arm widens when FW-47 gives the
// reader that analog — at which point that row is the one to flip.
eq(
	'user x image -> claimed (its own core emits the stated fallback)',
	array( 'value' => 'USER_IMAGE_7', 'link_id' => 7, 'link_type' => 'user' ),
	bws_base_ambient_analog( 'image', user_src( 7 ), array(), null )
);
eq( 'user x permalink -> null (claim-what-you-answer)', null, bws_base_ambient_analog( 'permalink', user_src( 7 ), array(), null ) );

// ── #19 / FW-9 — the seam's query-context arm ─────────────────────────────────
//
// Claimed for EVERY tag, `image` included (why: bws_base_ambient_analog()'s PHPDoc). The
// reader answers '' for a tag with no analog (empty, not wrong). Rows use the 404
// sub-kind: without GENERATE_VERSION its title is core's msgid through the __() shim, so
// no further WP surface is touched (the other sub-kinds call live primitives and are
// pinned by the C-rows on the testbed).
$qc_404 = array( 'kind' => 'query_context', 'sub' => '404', 'payload' => array() );
eq(
	'FW-9 query context claims title (404 -> core msgid, no-wrap identity)',
	array( 'value' => 'Page not found', 'link_id' => 0, 'link_type' => 'post' ),
	bws_base_ambient_analog( 'title', $qc_404, array(), null )
);
eq(
	'FW-9 query context claims an analog-less tag with an EMPTY value (permalink stays claimed)',
	array( 'value' => '', 'link_id' => 0, 'link_type' => 'post' ),
	bws_base_ambient_analog( 'permalink', $qc_404, array(), null )
);
eq(
	'FW-9 query context claims image with an EMPTY value (the shell states the fallback)',
	array( 'value' => '', 'link_id' => 0, 'link_type' => 'post' ),
	bws_base_ambient_analog( 'image', $qc_404, array(), null )
);
eq(
	'FW-9 text use:title reads the title analog (the try_ composition)',
	array( 'value' => 'Page not found', 'link_id' => 0, 'link_type' => 'post' ),
	bws_base_ambient_analog( 'text', $qc_404, array( 'use' => 'title' ), null )
);
eq(
	'FW-9 text key-mode has no entity to read',
	array( 'value' => '', 'link_id' => 0, 'link_type' => 'post' ),
	bws_base_ambient_analog( 'text', $qc_404, array(), null )
);
// The FW-63 gate binds this arm too: a chain that states a hop is not ambient.
eq( 'FW-9 chain hop on a query-context base -> null', null, bws_base_ambient_analog( 'title', $qc_404, array( 'src' => 'refs,related' ), null ) );

// ── census guard — no ambient KIND this seam switches on returns null for `image` ──
//
// A claim is terminal and the shell states the fallback, so a kind that answered an
// image read with `null` would fall through to the post route and a falsy-id core read.
// The guard reads the seam's OWN switch cases off disk, so a kind added later fails
// until it gets a row here.
// \R (not \n): base-shared.php is CRLF, and a literal \n here silently matches
// nothing rather than failing loud — measured, not assumed, per the file's own
// rule on what a runtime claim may rest on.
$ambient_source = file_get_contents( __DIR__ . '/../../includes/tags/base-shared.php' );
preg_match( '/^function bws_base_ambient_analog\(.*?\{\R(.*?)\R\}\R/ms', $ambient_source, $fn_match );
preg_match_all( "/case '([a-z_]+)':/", $fn_match[1] ?? '', $case_match );
$ambient_kinds = $case_match[1] ?? array();

eq(
	'census: bws_base_ambient_analog() switches on exactly these kinds',
	array( 'term', 'user', 'query_context' ),
	$ambient_kinds
);

// `term` is skipped: {{image}}'s term case never reaches this seam's real-analog branch
// (base-tags.php routes term-kind image reads through bws_term_custom_image_core), so
// there is no seam-level claim to pin. `user` is pinned above ('user x image -> claimed').
foreach ( array_diff( $ambient_kinds, array( 'term', 'user' ) ) as $kind ) {
	$base = 'query_context' === $kind
		? array( 'kind' => 'query_context', 'sub' => 'date', 'payload' => array() )
		: array( 'kind' => $kind, 'id' => 7 );
	eq(
		"census: '{$kind}' kind claims image (never null)",
		true,
		null !== bws_base_ambient_analog( 'image', $base, array(), null )
	);
}

// ── §V5 — modifier ref hop off a base source (T7 pipeline assembly) ───────────
//
// The modifier callback (term_/view_) resolves a BASE source via base_source_key
// then hops src:ref through the generic ref step — replacing the retired
// TermRelatedPost and its external twin, the old traversal classes. Shape assertion: a term
// base hops term->post[] and collapses to first (single-valued modifier link).

// term base + ref step → post[]; first post id (mirrors term_ modifier src:ref).
$reader = make_reader( array( 'term:34' => array( 91, 92 ) ) );
$stepped = bws_run_traversal( array( term_src( 34 ) ), array( array( 'type' => 'refs', 'field' => 'related' ) ), $reader );
eq( 'V5 term modifier ref hop -> post[]', array( post_src( 91 ), post_src( 92 ) ), $stepped );
eq( 'V5 term modifier ref collapses to first', 91, bws_first_post_id_from_sources( $stepped ) );

// post base + ref step → post[] (an external modifier src:ref: its post -> rel).
$reader = make_reader( array( 'post:70' => 88 ) );
$stepped = bws_run_traversal( array( post_src( 70 ) ), array( array( 'type' => 'refs', 'field' => 'rel' ) ), $reader );
eq( 'V5 post modifier ref hop -> first post', 88, bws_first_post_id_from_sources( $stepped ) );

// No ref target → empty hop → false (modifier renders empty, not a leak).
$reader = make_reader( array() );
$stepped = bws_run_traversal( array( term_src( 34 ) ), array( array( 'type' => 'refs', 'field' => 'related' ) ), $reader );
eq( 'V5 modifier ref miss -> false', false, bws_first_post_id_from_sources( $stepped ) );

// ── §V14 — base text/title src:ref LIST mode (B3 fix) ────────────────────────
//
// text/title offer limit/sep for src:ref, so the src:ref post branch must read the
// FULL fanned-out ref post set (not collapse-to-first). The fan-out is the same V6
// engine path; the callback keeps ALL post-kind ids, in order, for slice+join.

// A 2-target ref field (the B3 repro: 2 posts in benefit_vendor) yields BOTH ids,
// in document order — NOT just the first.
$reader = make_reader( array( 'post:5' => array( 61, 62 ) ) );
$stepped = bws_run_traversal( array( post_src( 5 ) ), array( array( 'type' => 'refs', 'field' => 'benefit_vendor' ) ), $reader );
eq( 'V14 src:ref keeps BOTH targets (B3 repro)', array( 61, 62 ), ids_post_kind_only( $stepped ) );

// Order preserved across a 3-target field.
$reader = make_reader( array( 'post:1' => array( 30, 31, 32 ) ) );
$stepped = bws_run_traversal( array( post_src( 1 ) ), array( array( 'type' => 'refs', 'field' => 'r' ) ), $reader );
eq( 'V14 src:ref order preserved', array( 30, 31, 32 ), ids_post_kind_only( $stepped ) );

// Post-kind filter: non-post kinds are dropped (defensive — ref yields posts, but
// the extractor must never surface a term/site id as a post id).
eq(
	'V14 post-kind filter drops non-post',
	array( 7, 9 ),
	ids_post_kind_only( array( post_src( 7 ), term_src( 8 ), post_src( 9 ), array( 'kind' => 'site' ) ) )
);

// id 0 dropped.
eq( 'V14 drops id 0', array( 4 ), ids_post_kind_only( array( post_src( 0 ), post_src( 4 ) ) ) );

// Empty ref → empty list (slot renders nothing, not a stray first).
eq( 'V14 empty ref -> empty list', array(), ids_post_kind_only( array() ) );

// ── FW-49 — bws_collect_value_list (shared L3 combining fold) ────────────────
//
// Pure fold (field-helpers.php): slice→suppress→render→drop→link-gate→join.
// REAL, not a copy — the file is already required above for
// bws_source_link_identity, and the fold's own helpers (bws_clamp_limit,
// bws_limit_default) are pure and come with it. The rows below therefore drive
// the shipped function.
//
// There WAS an inline copy here, and the require made it unreachable the moment
// it landed: its function_exists guard never fired again, so the copy could and
// did drift — its own `max( 1, (int) $limit )` in place of the shared clamp, a
// slice with no unlimited arm — while its comment claimed byte-equivalence and
// the section went on passing against the shipped rule. Deleted rather than
// repaired (FW-85 ticket 01); the same lesson already cost this file its two
// assemble-step copies. The limit rows below are what a re-introduced copy
// fails on by name.

// Render stub: items are ['v' => value, 'l' => link|null]; '' value = skip source.
$cv_render = function ( $item, array $item_opts ) {
	return array( 'value' => $item['v'], 'link' => $item['l'] ?? null );
};
$cv = function ( ...$items ) use ( $cv_render ) {
	return function ( array $options ) use ( $items, $cv_render ) {
		return bws_collect_value_list( $items, $cv_render, $options );
	};
};

// Two values join with default sep. No Link To set → no markup at all: the fold's
// default, and the {{join}} slot's case (a slot carries no link options, so the wrap
// step finds nothing to do — by construction, not by a guard).
$r = $cv( array( 'v' => 'A', 'l' => array( 'kind' => 'post', 'id' => 1 ) ),
          array( 'v' => 'B', 'l' => array( 'kind' => 'post', 'id' => 2 ) ) )( array( 'limit' => 5 ) );
eq( 'CV join default sep', 'A, B', $r['value'] );
eq( 'CV no linkTo -> no markup', false, str_contains( $r['value'], '<a' ) );
eq( 'CV per-value links survive multi', array( 'kind' => 'post', 'id' => 2 ), $r['values'][1]['link'] );
eq( 'CV count', 2, $r['count'] );
eq( 'CV return has no top-level link key', false, array_key_exists( 'link', $r ) );

// Empty renders drop; the survivor is the whole value (GH #51 shape).
$r = $cv( array( 'v' => '' ), array( 'v' => 'B', 'l' => array( 'kind' => 'post', 'id' => 4 ) ) )( array( 'limit' => 5 ) );
eq( 'CV empty dropped from value', 'B', $r['value'] );
eq( 'CV empty dropped from count', 1, $r['count'] );
eq( 'CV survivor keeps its identity', array( 'kind' => 'post', 'id' => 4 ), $r['values'][0]['link'] );

// Value with NO link identity (meta_row-shaped) is normal: collects, carries null,
// never a sentinel (I12).
$r = $cv( array( 'v' => 'raw' ) )( array() );
eq( 'CV linkless value collects', 'raw', $r['value'] );
eq( 'CV linkless entry -> link null not sentinel', null, $r['values'][0]['link'] );

// limit slices BEFORE render (default 1); sep honored.
$r = $cv( array( 'v' => 'A' ), array( 'v' => 'B' ), array( 'v' => 'C' ) )( array( 'limit' => 2, 'sep' => ' | ' ) );
eq( 'CV limit slice + custom sep', 'A | B', $r['value'] );
$r = $cv( array( 'v' => 'A' ), array( 'v' => 'B' ) )( array() );
eq( 'CV default limit 1', 'A', $r['value'] );

// What a WRITTEN limit means is bws_clamp_limit's (its own cases are
// limit-clamp-test.php); what the fold owes it is routing every slice through
// it. `0` and `-1` are unlimited, a fractional value truncates, non-numeric
// falls to the default — the four rows an inline `max( 1, (int) $limit )` gets
// wrong on the first two.
$cv3 = $cv( array( 'v' => 'A' ), array( 'v' => 'B' ), array( 'v' => 'C' ) );
eq( 'CV limit 0 = unlimited', 'A, B, C', $cv3( array( 'limit' => 0 ) )['value'] );
eq( 'CV limit -1 = unlimited', 'A, B, C', $cv3( array( 'limit' => -1 ) )['value'] );
eq( 'CV limit 2.7 truncates', 'A, B', $cv3( array( 'limit' => '2.7' ) )['value'] );
eq( 'CV limit non-numeric = default', 'A', $cv3( array( 'limit' => 'abc' ) )['value'] );

// The DEFAULT the clamp gets is bws_limit_default's, read off the `src`
// SPELLING — chain wire unlimited, flat wire 1. A stated limit still wins.
eq( 'CV chain-wire default unlimited', 'A, B, C', $cv3( array( 'src' => 'refs,office' ) )['value'] );
eq( 'CV chain-wire stated limit wins', 'A, B', $cv3( array( 'src' => 'refs,office', 'limit' => 2 ) )['value'] );

// Fallback suppression: $render must NOT see 'fallback' (GH #51 — fires once in
// the caller on all-empty, never per item).
$seen_fallback = 'unset-sentinel';
bws_collect_value_list(
	array( 'x' ),
	function ( $item, array $item_opts ) use ( &$seen_fallback ) {
		$seen_fallback = array_key_exists( 'fallback', $item_opts );
		return 'v';
	},
	array( 'fallback' => 'NOPE', 'limit' => 1 )
);
eq( 'CV fallback suppressed from item opts', false, $seen_fallback );

// All-empty → empty value, count 0 (caller's fallback territory).
$r = $cv( array( 'v' => '' ), array( 'v' => '' ) )( array( 'limit' => 5, 'fallback' => 'NOPE' ) );
eq( 'CV all-empty value', '', $r['value'] );
eq( 'CV all-empty count', 0, $r['count'] );

// Plain string return accepted as linkless value.
$r = bws_collect_value_list( array( 'a' ), function ( $i, $o ) { return 'plain'; }, array() );
eq( 'CV string return = linkless value', 'plain', $r['value'] );
eq( 'CV string return link null', null, $r['values'][0]['link'] );

// Malformed link (non-array) coerces to null, not a crash.
$r = bws_collect_value_list( array( 'a' ), function ( $i, $o ) { return array( 'value' => 'x', 'link' => 5 ); }, array() );
eq( 'CV non-array link -> null', null, $r['values'][0]['link'] );

// ── FW-85 — per-item link wrap (what replaced the single-result count gate) ───
//
// Link To now means what an author setting it already believes: every value the tag
// prints is its own link to its own entity. The wrap happens INSIDE the fold, between
// per-value capture and the join, so the separator joins already-wrapped strings and
// every list arm — term, post, repeater row, both datetime branches — inherits it
// with no change of its own. bws_wrap_with_link is stubbed at the top of this file.

$link3 = $cv(
	array( 'v' => 'Alpha', 'l' => array( 'kind' => 'term', 'id' => 11 ) ),
	array( 'v' => 'Beta',  'l' => array( 'kind' => 'term', 'id' => 22 ) ),
	array( 'v' => 'Gamma', 'l' => array( 'kind' => 'term', 'id' => 33 ) )
);
$r = $link3( array( 'limit' => 5, 'linkTo' => 'permalink' ) );
eq(
	'FW85 three values -> three anchors, each its own href',
	'<a href="/term/11">Alpha</a>, <a href="/term/22">Beta</a>, <a href="/term/33">Gamma</a>',
	$r['value']
);
// The separator sits OUTSIDE the anchors: no sep character inside an href, and none
// between an anchor's opening tag and its text.
eq( 'FW85 separator outside the anchors', 0, preg_match( '/href="[^"]*,|<a[^>]*>[^<]*,/', $r['value'] ) );
eq( 'FW85 per-value entries stay RAW', array( 'Alpha', 'Beta', 'Gamma' ), array_column( $r['values'], 'value' ) );

// A value that addresses nothing prints plain BESIDE its linked siblings — the list
// does not lose its links over one member with no identity.
$r = $cv(
	array( 'v' => 'Alpha', 'l' => array( 'kind' => 'post', 'id' => 1 ) ),
	array( 'v' => 'Row' ),
	array( 'v' => 'Gamma', 'l' => array( 'kind' => 'post', 'id' => 3 ) )
)( array( 'limit' => 5, 'linkTo' => 'permalink' ) );
eq(
	'FW85 null identity plain beside linked siblings',
	'<a href="/post/1">Alpha</a>, Row, <a href="/post/3">Gamma</a>',
	$r['value']
);

// A repeater-row list — every value linkless — renders plain text, unchanged.
eq(
	'FW85 all-linkless list stays plain',
	'r1, r2',
	$cv( array( 'v' => 'r1' ), array( 'v' => 'r2' ) )( array( 'limit' => 5, 'linkTo' => 'permalink' ) )['value']
);

// ONE value renders exactly what the count gate produced: the caller wrapped the whole
// string, which for a single value IS the item.
eq(
	'FW85 single value, permalink, byte-identical to the gate',
	'<a href="/post/7">Solo</a>',
	$cv( array( 'v' => 'Solo', 'l' => array( 'kind' => 'post', 'id' => 7 ) ) )( array( 'linkTo' => 'permalink' ) )['value']
);

// URL Meta/Option Field is read from EACH value's own entity, not from the first.
// Distinct URLs per entity, so a wrong-target link shows up as the wrong href rather
// than being inferred; the entity with no stored URL prints plain.
$GLOBALS['stub_link_urls'] = array(
	'post:1' => 'https://one.example',
	'post:3' => 'https://three.example',
);
$r = $cv(
	array( 'v' => 'Alpha', 'l' => array( 'kind' => 'post', 'id' => 1 ) ),
	array( 'v' => 'Beta',  'l' => array( 'kind' => 'post', 'id' => 2 ) ),
	array( 'v' => 'Gamma', 'l' => array( 'kind' => 'post', 'id' => 3 ) )
)( array( 'limit' => 5, 'linkTo' => 'key', 'linkKey' => 'profile_url' ) );
eq(
	'FW85 key mode: each entity own URL, the empty one plain',
	'<a href="https://one.example">Alpha</a>, Beta, <a href="https://three.example">Gamma</a>',
	$r['value']
);
eq(
	'FW85 single value, key mode, byte-identical to the gate',
	'<a href="https://one.example">Solo</a>',
	$cv( array( 'v' => 'Solo', 'l' => array( 'kind' => 'post', 'id' => 1 ) ) )( array( 'linkTo' => 'key', 'linkKey' => 'profile_url' ) )['value']
);
$GLOBALS['stub_link_urls'] = array();

// newTab applies to EVERY link in the list, not to whichever value won a gate.
$r = $link3( array( 'limit' => 2, 'linkTo' => 'permalink', 'newTab' => true ) );
eq( 'FW85 newTab on every anchor', 2, substr_count( $r['value'], 'target="_blank"' ) );

// linkTo:'none' and an absent linkTo are the same no-markup case (the canonical value
// is stripped at registration, so absence is what ships).
eq( 'FW85 linkTo none -> no markup', 'Alpha, Beta', $link3( array( 'limit' => 2, 'linkTo' => 'none' ) )['value'] );

// ── FW-191 — the identities a list READ, and the sole one a fallback addresses ─
//
// The fold reports the identity of every target it rendered after the limit slice,
// value or not; bws_sole_link_identity() reduces that set to its one member or to
// none.

$r = $cv( array( 'v' => '', 'l' => array( 'kind' => 'post', 'id' => 9 ) ) )( array( 'linkTo' => 'permalink' ) );
eq( 'FW191 all-empty list of one reports its identity', array( array( 'kind' => 'post', 'id' => 9 ) ), $r['read_identities'] );
eq( 'FW191 …and it is the sole identity', array( 'kind' => 'post', 'id' => 9 ), bws_sole_link_identity( $r['read_identities'] ) );
eq( 'FW191 …while the value stays empty', '', $r['value'] );

$r = $cv(
	array( 'v' => '', 'l' => array( 'kind' => 'post', 'id' => 1 ) ),
	array( 'v' => '', 'l' => array( 'kind' => 'post', 'id' => 2 ) )
)( array( 'limit' => 0 ) );
eq( 'FW191 all-empty list of two reports both', 2, count( $r['read_identities'] ) );
eq( 'FW191 …and reduces to none', null, bws_sole_link_identity( $r['read_identities'] ) );

// The limit slice bounds what was READ: an unread third target contributes nothing.
$r = $link3( array( 'limit' => 1 ) );
eq( 'FW191 read set is post-slice', array( array( 'kind' => 'term', 'id' => 11 ) ), $r['read_identities'] );

// Rows and query contexts carry no identity under I12, so they contribute nothing.
$r = $cv( array( 'v' => 'r1' ), array( 'v' => '' ) )( array( 'limit' => 5 ) );
eq( 'FW191 row list reports no identity', array(), $r['read_identities'] );
eq( 'FW191 …and reduces to none', null, bws_sole_link_identity( $r['read_identities'] ) );

// The same entity read twice is one entity.
$dup = array( array( 'kind' => 'term', 'id' => 4 ), array( 'kind' => 'term', 'id' => 4 ) );
eq( 'FW191 same entity twice -> that entity', array( 'kind' => 'term', 'id' => 4 ), bws_sole_link_identity( $dup ) );
eq( 'FW191 same id, different kind -> none', null, bws_sole_link_identity( array( array( 'kind' => 'post', 'id' => 4 ), array( 'kind' => 'term', 'id' => 4 ) ) ) );
eq( 'FW191 empty set -> none', null, bws_sole_link_identity( array() ) );
eq( 'FW191 site sentinel is linkable', array( 'kind' => 'site', 'id' => 1 ), bws_sole_link_identity( array( array( 'kind' => 'site', 'id' => 1 ) ) ) );

// NOT FW-85's DELETED GATE. The identity count decides only where a FALLBACK links;
// values still wrap per item whatever it is. Two read, one sole identity or none:
// both values keep their own anchors.
$r = $cv(
	array( 'v' => 'A', 'l' => array( 'kind' => 'post', 'id' => 1 ) ),
	array( 'v' => 'B', 'l' => array( 'kind' => 'post', 'id' => 2 ) )
)( array( 'limit' => 0, 'linkTo' => 'permalink' ) );
eq( 'FW191 identity count is not the value gate: values still wrap per item', '<a href="/post/1">A</a>, <a href="/post/2">B</a>', $r['value'] );
eq( 'FW191 …though the read set has no sole identity', null, bws_sole_link_identity( $r['read_identities'] ) );

// A resolver's EMPTY return reports what it read: a list arm's fold set, else the
// singular/site/ambient triple's own identity, else nothing. A value leaves it untouched.
$triple = static fn( string $v, int $id, string $kind = 'post' ): array => array( 'value' => $v, 'link_id' => $id, 'link_type' => $kind );
eq( 'FW191 resolver value -> return unchanged', $triple( 'X', 9 ), bws_with_read_identities( $triple( 'X', 9 ) ) );
eq( 'FW191 resolver value -> list set ignored', $triple( 'X', 0 ), bws_with_read_identities( $triple( 'X', 0 ), array( array( 'kind' => 'post', 'id' => 1 ) ) ) );
eq( 'FW191 empty singular -> its entity', array( array( 'kind' => 'post', 'id' => 9 ) ), bws_with_read_identities( $triple( '', 9 ) )['read_identities'] );
eq( 'FW191 empty site -> the sentinel', array( array( 'kind' => 'site', 'id' => 1 ) ), bws_with_read_identities( $triple( '', 1, 'site' ) )['read_identities'] );
eq( 'FW191 empty, no entity -> none', array(), bws_with_read_identities( $triple( '', 0 ) )['read_identities'] );
$two = array( array( 'kind' => 'term', 'id' => 3 ), array( 'kind' => 'term', 'id' => 5 ) );
eq( 'FW191 empty list arm -> the fold set', $two, bws_with_read_identities( $triple( '', 0 ), $two )['read_identities'] );
eq( 'FW191 empty list arm, nothing read -> none', array(), bws_with_read_identities( $triple( '', 0 ), array() )['read_identities'] );

// ── FW-49 — bws_source_link_identity (resolved source → link identity) ───────
//
// Pure mapper (field-helpers.php): {kind,id} for post|term|user (id>0), site
// sentinel id 1 (matches existing site link-wrap call sites), null otherwise
// (I12: no sentinel for "no link identity"). House pattern: inline copy.

if ( ! function_exists( 'bws_source_link_identity' ) ) {
	function bws_source_link_identity( array $source ): ?array {
		$kind = $source['kind'] ?? '';

		switch ( $kind ) {
			case 'post':
			case 'term':
			case 'user':
				$id = (int) ( $source['id'] ?? 0 );
				return $id > 0 ? array( 'kind' => $kind, 'id' => $id ) : null;

			case 'site':
				return array( 'kind' => 'site', 'id' => 1 );
		}

		return null;
	}
}

eq( 'LI post', array( 'kind' => 'post', 'id' => 7 ), bws_source_link_identity( post_src( 7 ) ) );
eq( 'LI term', array( 'kind' => 'term', 'id' => 3 ), bws_source_link_identity( term_src( 3 ) ) );
eq( 'LI user', array( 'kind' => 'user', 'id' => 2 ), bws_source_link_identity( user_src( 2 ) ) );
eq( 'LI site sentinel 1', array( 'kind' => 'site', 'id' => 1 ), bws_source_link_identity( array( 'kind' => 'site' ) ) );
eq( 'LI post id 0 -> null', null, bws_source_link_identity( post_src( 0 ) ) );
eq( 'LI meta_row -> null', null, bws_source_link_identity( array( 'kind' => 'meta_row', 'row' => array() ) ) );
eq( 'LI unknown kind -> null', null, bws_source_link_identity( array( 'kind' => 'date' ) ) );
eq( 'LI empty source -> null', null, bws_source_link_identity( array() ) );

// ── 1.17.0 — `rows` step: repeater → meta_row[] ({{table}} feedstock) ─────────
//
// Structural twin of srcTermIn. bws_pipeline_rows_to_sources is the pure coercer;
// bws_run_step case 'rows' gates the input kind then coerces. The live reader
// (get_field) is bypassed via a stub — the reader arm's get_field/get_*_meta path
// is manual-swept, same as ref/srcTermIn.

// meta_row convenience + a reader that returns a fixture repeater for the `rows`
// step and a sub-field value for a following ref step off the produced meta_row.
//
function row_src( $row ) { return array( 'kind' => 'meta_row', 'row' => $row ); }

// --- coercer (bws_pipeline_rows_to_sources) ---------------------------------
eq(
	'rows coercer: array-of-rows -> meta_row[]',
	array( row_src( array( 'a' => 1 ) ), row_src( array( 'a' => 2 ) ) ),
	bws_pipeline_rows_to_sources( array( array( 'a' => 1 ), array( 'a' => 2 ) ) )
);
eq( 'rows coercer: non-array -> []', array(), bws_pipeline_rows_to_sources( 'nope' ) );
eq( 'rows coercer: empty array -> []', array(), bws_pipeline_rows_to_sources( array() ) );
eq( 'rows coercer: null -> []', array(), bws_pipeline_rows_to_sources( null ) );
eq(
	'rows coercer: skips non-array rows, keeps blank row',
	array( row_src( array( 'a' => 1 ) ), row_src( array() ) ),
	bws_pipeline_rows_to_sources( array( array( 'a' => 1 ), 'scalar', array() ) )
);
eq(
	'rows coercer: order preserved',
	array(
		row_src( array( 'n' => 'x' ) ),
		row_src( array( 'n' => 'y' ) ),
		row_src( array( 'n' => 'z' ) ),
	),
	bws_pipeline_rows_to_sources( array( array( 'n' => 'x' ), array( 'n' => 'y' ), array( 'n' => 'z' ) ) )
);

// --- step input-kind gate (bws_run_step case 'rows') ------------------------
// A stub reader that returns a 2-row repeater regardless of source (gate is what
// we test here, not the read).
$rows_reader = function ( $step, $source ) {
	return array( array( 'c' => 'p' ), array( 'c' => 'q' ) );
};
foreach ( array( 'post' => post_src( 5 ), 'term' => term_src( 5 ), 'user' => user_src( 5 ), 'meta_row' => row_src( array( 'r' => array() ) ), 'site' => array( 'kind' => 'site' ) ) as $kname => $src ) {
	eq(
		"rows step accepts {$kname} input",
		array( row_src( array( 'c' => 'p' ) ), row_src( array( 'c' => 'q' ) ) ),
		bws_run_step( array( 'type' => 'rows', 'field' => 'rep' ), $src, $rows_reader )
	);
}
eq(
	'rows step rejects unknown kind -> []',
	array(),
	bws_run_step( array( 'type' => 'rows', 'field' => 'rep' ), array( 'kind' => 'date' ), $rows_reader )
);

// --- fold: rows then bare column read (meta_row reader arm) ------------------
// rows fans a post to 3 meta_rows; the meta_row source then reads a scalar column.
$rows_then = function ( $step, $source ) {
	if ( 'rows' === $step['type'] ) {
		return array(
			array( 'name' => 'Ann', 'role' => 'Lead' ),
			array( 'name' => 'Bo',  'role' => 'Dev' ),
			array( 'name' => 'Cy',  'role' => '' ),
		);
	}
	// ref off a meta_row -> the sub-field's post id list (column-as-ref case).
	if ( 'refs' === $step['type'] && 'meta_row' === $source['kind'] ) {
		$v = $source['row'][ $step['field'] ] ?? '';
		return '' === $v ? '' : array( $v );
	}
	return '';
};
$rows_out = bws_run_traversal( array( post_src( 9 ) ), array( array( 'type' => 'rows', 'field' => 'team' ) ), $rows_then );
eq(
	'rows fold: post -> 3 meta_rows',
	array(
		row_src( array( 'name' => 'Ann', 'role' => 'Lead' ) ),
		row_src( array( 'name' => 'Bo',  'role' => 'Dev' ) ),
		row_src( array( 'name' => 'Cy',  'role' => '' ) ),
	),
	$rows_out
);
// Bare column read off each produced meta_row (the {{table}} cell read) — the
// default reader's meta_row arm returns $row[field].
eq( 'rows cell: meta_row scalar column via reader', 'Ann', bws_pipeline_default_reader( array( 'type' => 'refs', 'field' => 'name' ), $rows_out[0] ) );
eq( 'rows cell: meta_row scalar column', 'Ann', $rows_out[0]['row']['name'] );
eq( 'rows cell: blank column empty', '', $rows_out[2]['row']['role'] );

// --- column-as-ref mini-traversal off a produced meta_row -------------------
// A repeater row holds a relationship sub-field 'lead' → post; a ref step off the
// meta_row hops it to a post (limit-1 collapse done tag-side; here verify fan).
$mr = row_src( array( 'lead' => 77 ) );
eq(
	'rows column ref: meta_row -> post',
	array( post_src( 77 ) ),
	bws_run_step( array( 'type' => 'refs', 'field' => 'lead' ), $mr, $rows_then )
);
$mr_blank = row_src( array( 'lead' => '' ) );
eq(
	'rows column ref: blank sub-field -> []',
	array(),
	bws_run_step( array( 'type' => 'refs', 'field' => 'lead' ), $mr_blank, $rows_then )
);

// --- short-circuit: empty repeater ends the fold ----------------------------
$empty_rows = function ( $step, $source ) { return array(); };
eq(
	'rows fold: empty repeater short-circuits',
	array(),
	bws_run_traversal( array( post_src( 1 ) ), array( array( 'type' => 'rows', 'field' => 'team' ) ), $empty_rows )
);

// ── Registry delegation — OFFERING IS NOT RESOLVING (#83) ────────────────────
//
// The factory delegates any src token that is not the ambient/relationship/site spelling
// to the registry and resolves through the source's own id. #83 added an opt-in that
// governs the DROPDOWN; these rows pin that it governs nothing else.
//
// The load-bearing case is the SECOND one. A reader meeting a boolean called "selectable
// root" is invited to gate resolution on it, and doing so would blank every stored tag
// naming a source an integrator later stopped offering — on wire that is hand-editable by
// decision (ADR 0004) and that a migration writes the moment it runs. Verified by
// MUTATION: gate bws_factory_registry_source() on is_selectable_root() and this section
// fails.
require_once __DIR__ . '/lib-source-registry.php';
// The factory reads its token through the chain compiler, so a rooted CHAIN reaches the
// same delegation a bare token does. Without these the guard degrades to the raw option
// read and the chain rows would silently assert the legacy path.
require_once __DIR__ . '/../../includes/helpers/slot-fold.php';
require_once __DIR__ . '/../../includes/helpers/slot-fold-compile.php';

\BWS\DynamicTags\SourceRegistry::register_source( new BWS_Test_Offered_Source() );
\BWS\DynamicTags\SourceRegistry::register_source( new BWS_Test_Unoffered_Source() );
\BWS\DynamicTags\SourceRegistry::register_source( new BWS_Test_Term_Root_Source() );

eq(
	'registry: an OFFERED root resolves through the factory delegation',
	array( 'kind' => 'post', 'id' => 4242 ),
	bws_resolve_base_source( array( 'src' => 'testroot' ), null, sig() )
);
eq(
	'registry: a source that never opted in resolves IDENTICALLY (offering ≠ resolving)',
	array( 'kind' => 'post', 'id' => 777 ),
	bws_resolve_base_source( array( 'src' => 'quietsource' ), null, sig() )
);
eq(
	'registry: a term-context root yields a TERM resolved source',
	array( 'kind' => 'term', 'id' => 99 ),
	bws_resolve_base_source( array( 'src' => 'testtermroot' ), null, sig() )
);

// A FILTER-DECLARED root resolves through the same delegation as a class-route one —
// which is the whole reason the filter registers a source rather than adding an enum row:
// a row added at enum-build time would exist for the editor and not for the renderer, and
// the token would fall through to the ambient entity. Registered here directly (the
// adaptation itself is covered in slot-options-build-test.php, where the filter fires);
// what this asserts is that the ADAPTER resolves, including its term-context arm.
\BWS\DynamicTags\SourceRegistry::register_source( new \BWS\DynamicTags\Sources\CallbackRoot(
	'filterroot',
	'Filter Root',
	'post',
	static function ( $options, $instance ) { return 5150; }
) );
\BWS\DynamicTags\SourceRegistry::register_source( new \BWS\DynamicTags\Sources\CallbackRoot(
	'filtertermroot',
	'Filter Term Root',
	'term',
	static function ( $options, $instance ) { return 31; }
) );
eq(
	'registry: a FILTER-declared root resolves through the same factory delegation',
	array( 'kind' => 'post', 'id' => 5150 ),
	bws_resolve_base_source( array( 'src' => 'filterroot' ), null, sig() )
);
eq(
	'…and its term-context arm yields a term',
	array( 'kind' => 'term', 'id' => 31 ),
	bws_resolve_base_source( array( 'src' => 'filtertermroot' ), null, sig() )
);

// The term_ toggle reaches NEITHER offering nor resolution. Until 1.20.0 it reached
// offering (a term-context root was hidden from the dropdown with the family switched
// off); that gate is gone — `slot-options-build-test.php` pins the offering half. This
// pins the half that was never gated: what a tag already names goes on resolving.
\BWS\DynamicTags\Admin\SettingsPage::$modifiers_enabled = false;
eq(
	'registry: a term root resolves with the term_ family switched off',
	array( 'kind' => 'term', 'id' => 99 ),
	bws_resolve_base_source( array( 'src' => 'testtermroot' ), null, sig() )
);
\BWS\DynamicTags\Admin\SettingsPage::$modifiers_enabled = true;

// A root is the chain's FIRST segment, so a rooted chain reaches the same delegation and
// its steps stay the engine's. This is what "registered roots declare no parse-time kind"
// buys: the factory answers at render, and the compiler's parse-time map is untouched.
eq(
	'registry: a rooted CHAIN delegates on its root token',
	array( 'kind' => 'post', 'id' => 4242 ),
	bws_resolve_base_source( array( 'src' => 'testroot;refs,office' ), null, sig() )
);
eq(
	'...and the rest of that chain compiles to steps, not to source tokens',
	array( array( 'type' => 'refs', 'field' => 'office' ) ),
	bws_field_values_assemble_steps( array( 'src' => 'testroot;refs,office' ) )
);

// ── THE ROOT-ARGUMENT SEAM (D3/D8, FW-39) ─────────────────────────────────────
//
// D3: a PINNED root is a REAL chain root — hops run off it exactly as off any other, and
// step ADMISSION is BWS_TRAVERSAL_STEP_INPUT_KINDS' answer and nothing else. Live
// resolution against WordPress (get_term, the tax round-trip) rides testbed matrix rows
// per this ticket's Testing Decisions; what a pure harness owns is that the PIN reaches
// the factory and that the engine admits/refuses steps by KIND, unaffected by whether
// that kind came from a pin or from ambient context.
\BWS\DynamicTags\SourceRegistry::register_source( new BWS_Test_Pinned_Term_Source() );
\BWS\DynamicTags\SourceRegistry::register_source( new BWS_Test_Owner_Resolves_Root_Source() );

eq(
	'D3: a pinned root resolves through resolve_root_argument(), not resolve_id()',
	array( 'kind' => 'term', 'id' => 68 ),
	bws_resolve_base_source( array( 'src' => 'pinnedterm,34' ), null, sig() )
);
eq(
	'D3: a `refs` step is admitted off a pinned root (term kind accepts it)',
	array( post_src( 5 ) ),
	bws_run_traversal(
		array( array( 'kind' => 'term', 'id' => 68 ) ),
		array( array( 'type' => 'refs', 'field' => 'lead' ) ),
		function ( $step, $source ) { return array( 5 ); }
	)
);
eq(
	'D3: a `terms` step is REFUSED off a pinned root — no term→term edge',
	array(),
	bws_run_traversal(
		array( array( 'kind' => 'term', 'id' => 68 ) ),
		array( array( 'type' => 'terms', 'slug' => 'category' ) ),
		function ( $step, $source ) { return array(); }
	)
);

// The THIRD step type, and the other side of the refusal (ticket 04). `rows` accepts every
// entity kind, so it runs off either pin; `terms` accepts a POST input, so the SAME step
// the term pin refuses is admitted off the post pin. The pair is what makes the refusal a
// KIND rule rather than a rule about pinned roots — a "pinned roots are terminal" shortcut
// would pass the row above and fail both of these.
eq(
	'D3: a `rows` step is admitted off a pinned TERM root (rows accepts every entity kind)',
	array( row_src( array( 'name' => 'Alice' ) ) ),
	bws_run_traversal(
		array( array( 'kind' => 'term', 'id' => 68 ) ),
		array( array( 'type' => 'rows', 'field' => 'team_members' ) ),
		function ( $step, $source ) { return array( array( 'name' => 'Alice' ) ); }
	)
);
eq(
	'D3: a `terms` step IS admitted off a pinned POST root — the refusal above is the KIND, not the pin',
	array( array( 'kind' => 'term', 'id' => 7 ) ),
	bws_run_traversal(
		array( array( 'kind' => 'post', 'id' => 1692 ) ),
		array( array( 'type' => 'terms', 'slug' => 'department' ) ),
		function ( $step, $source ) { return array( new WP_Term( 7 ) ); }
	)
);
// The D3 headline shape end to end through the engine: term → post → term, two hops off a
// pin, each admitted on the kind the previous one produced. Pure here (the reader is
// injected); the live values ride fold-test-matrix.md §F22.
eq(
	'D3: `term,<id>;refs,<rel>;terms,<tax>` runs both hops off the pin',
	array( array( 'kind' => 'term', 'id' => 9 ) ),
	bws_run_traversal(
		array( array( 'kind' => 'term', 'id' => 68 ) ),
		array(
			array( 'type' => 'refs', 'field' => 'dept_lead' ),
			array( 'type' => 'terms', 'slug' => 'access_tier' ),
		),
		function ( $step, $source ) {
			return 'refs' === ( $step['type'] ?? '' ) ? array( 5 ) : array( new WP_Term( 9 ) );
		}
	)
);

// D8: an ARGLESS declaring root REFUSES at the factory seam — it never falls back to
// resolve_id()'s ambient read, which is [I15] applied at the root layer. Verified by
// MUTATION: an accidental `?? $source->resolve_id(...)` on the argless branch would pass
// every OTHER row in this file (no ambient signal names 'pinnedterm') and only this row
// would catch it.
eq(
	'D8: an argless declaring root refuses — it does not degrade to resolve_id(), EVEN WHEN resolve_id() would have answered something (the fixture always returns 555)',
	array( 'kind' => BWS_SOURCE_KIND_UNRESOLVED ),
	bws_resolve_base_source( array( 'src' => 'pinnedterm' ), null, sig() )
);
// The QL1.2 discovery, pinned directly: an explicit, argless `src:term` used to reach
// resolve_id() and correctly answer whatever the AMBIENT/LOOP context was — this row
// proves the refusal fires even with a live ambient TERM signal present, not merely when
// there is nothing there to find. See fold-test-matrix.md §F20's own note and
// loop-test-matrix.md §QL1 (the fixture row this measurement changed).
eq(
	'D8: the refusal holds even with an ambient TERM signal present — the QL1.2 regression, pinned',
	array( 'kind' => BWS_SOURCE_KIND_UNRESOLVED ),
	bws_resolve_base_source(
		array( 'src' => 'pinnedterm' ),
		null,
		sig( array( 'queried_kind' => 'term', 'queried_id' => 34, 'is_tax' => true ) )
	)
);
// A pin naming NOTHING resolvable is equally terminal — resolve_root_argument() returning
// false does not fall back to resolve_id() either.
eq(
	'D8: a pin resolve_root_argument() refuses on refuses too (non-numeric argument)',
	array( 'kind' => BWS_SOURCE_KIND_UNRESOLVED ),
	bws_resolve_base_source( array( 'src' => 'pinnedterm,abc' ), null, sig() )
);
// The OWNER-RESOLVES policy is the one case an argless token is NOT refused — it runs
// resolve_id() by the owner's own rule, never the ambient fallthrough (that fixture
// resolves a fixed post id regardless of ambient signals, proving nothing here leaked in).
eq(
	'D8: OWNER_RESOLVES is the one argless policy that reaches resolve_id()',
	array( 'kind' => 'post', 'id' => 11 ),
	bws_resolve_base_source( array( 'src' => 'ownerroot' ), null, sig() )
);

// ── A PRESENT-BUT-UNUSABLE SOURCE REFUSES (#75 / #76) ────────────────────────
//
// An ABSENT source legitimately means the ambient entity — that is what a bare tag
// resolves and what an author spells by leaving the source unset. A source that is
// PRESENT BUT UNUSABLE is not absence, and answering it with the ambient entity invents
// a read the wire never asked for ([I15]): the tag renders a real, plausible value taken
// from the entry the visitor is already looking at, which is strictly worse than an empty
// one because an empty one gets reported.
//
// Both shapes refuse UNCONDITIONALLY. There is no per-source opt-out and no
// source-contract predicate — one was designed and dismantled, because `current` is
// normalised to absence before the factory is consulted and so the predicate had zero
// holders. See bws_factory_registry_source()'s own docblock.
//
// VERIFY BY MUTATION: restore either `return null` and this section fails. The rows are
// split by shape rather than merged, so the mutation names which refusal broke.
\BWS\DynamicTags\SourceRegistry::register_source( new BWS_Test_Absent_Source() );

$refusal = array( 'kind' => BWS_SOURCE_KIND_UNRESOLVED );

eq(
	'registry: an UNREGISTERED token refuses — it does not become the ambient entity',
	$refusal,
	bws_resolve_base_source( array( 'src' => 'nosuchsource' ), null, sig() )
);
eq(
	'registry: a registered source that RESOLVES NOTHING here refuses too',
	$refusal,
	bws_resolve_base_source( array( 'src' => 'absentroot' ), null, sig() )
);
// The measured population: this shape on a page that HAS an ambient entity to leak. The
// two rows above run on the empty ambient signal, where a fallthrough and a refusal look
// alike in the id but not in the kind; this one is where the old behaviour handed back a
// real entity, so it is the row that would have shown the defect to a reader.
eq(
	'…and refuses on a term archive rather than reading the term the visitor is on',
	$refusal,
	bws_resolve_base_source(
		array( 'src' => 'absentroot' ),
		null,
		sig( array( 'queried_kind' => 'term', 'queried_id' => 34, 'is_tax' => true ) )
	)
);
// A refusal must not be reachable by ABSENCE, or the fix would blank every bare tag.
eq(
	'…while an ABSENT source still means the ambient entity, untouched',
	array( 'kind' => 'term', 'id' => 34 ),
	bws_resolve_base_source( array(), null, sig( array( 'queried_kind' => 'term', 'queried_id' => 34, 'is_tax' => true ) ) )
);

// ── The refusal REACHES its consumers (construction refusal, asserted) ───────
//
// Five consumers already refuse an unrecognised kind by construction, which is why the
// composite and email/phone read paths need no case for it. Construction refusal is
// exactly what rotted to produce this whole defect class, though — every leak fixed here
// was one that stopped holding when something downstream grew a catch-all — and the
// forthcoming context kinds will add cases to these same switches. So each row states a
// behaviour of the CONSUMER, not the absence of a switch case.
eq(
	'consumer 1/5: the engine\'s input-kind gate produces nothing from a refusal',
	array(),
	bws_run_traversal( array( $refusal ), array( array( 'type' => 'refs', 'field' => 'x' ) ), $reader )
);
eq(
	'consumer 2/5: the first-post-id collapse yields false, not an id',
	false,
	bws_first_post_id_from_sources( array( $refusal ) )
);
eq(
	'consumer 3/5: the wrapper collapse hands the singular arms no id at all',
	false,
	bws_base_post_id_from_source( $refusal, array() )
);
eq(
	'consumer 4/5: the kind-filtered id reads return nothing, both kinds',
	array( array(), array() ),
	array(
		bws_base_source_ids_of_kind( $refusal, array(), 'post' ),
		bws_base_source_ids_of_kind( $refusal, array(), 'term' ),
	)
);
eq(
	'consumer 5/5: the ambient-analog seam declines a refusal',
	null,
	bws_base_ambient_analog( 'title', $refusal, array(), null )
);

// ── THE SOURCES/IDS SPLIT (FW-74) ────────────────────────────────────────────
//
// bws_base_source_ids_of_kind() is a MAP over bws_base_sources_of_kind() since 1.21.0,
// and the pair below is what says the map is lossy in exactly one direction. A chainless
// base is the whole run here — no steps, so the traversal is the gate plus a passthrough,
// which is all that is needed to state the relationship.
//
// A REPEATER ROW IS WHY THE SPLIT EXISTS: it carries its values and its definitions and
// never an id, so the ids selector drops it entirely while the sources selector hands it
// back whole. An arm reading ids can therefore not reach a row at all, which is the hole
// the text arm's `meta_row` branch fills.
$row_src = row_src( array( 'name' => 'Alice Adams' ) ) + array( 'fields' => array( 'name' => array( 'name' => 'name' ) ) );
eq(
	'FW-74: the sources selector returns the row WHOLE, `fields` included',
	array( $row_src ),
	bws_base_sources_of_kind( $row_src, array(), 'meta_row' )
);
eq(
	'FW-74: …while the ids selector drops it, having no id to keep',
	array(),
	bws_base_source_ids_of_kind( $row_src, array(), 'meta_row' )
);
// And on a kind that HAS ids the two agree, which is the half that must not have moved:
// every entity arm still calls the ids selector and must be byte-identical to before.
eq(
	'FW-74: on an entity kind the ids are the sources\' ids, same order',
	array( array( post_src( 11 ) ), array( 11 ) ),
	array(
		bws_base_sources_of_kind( post_src( 11 ), array(), 'post' ),
		bws_base_source_ids_of_kind( post_src( 11 ), array(), 'post' ),
	)
);
eq(
	'FW-74: …and a kind the chain did not produce is empty on both',
	array( array(), array() ),
	array(
		bws_base_sources_of_kind( post_src( 11 ), array(), 'term' ),
		bws_base_source_ids_of_kind( post_src( 11 ), array(), 'term' ),
	)
);

// ── THE SIXTH CONSUMER IS NOT A CONSTRUCTION REFUSAL, AND ASSUMING IT WAS IS THE
//    MISTAKE THIS ROW EXISTS TO STOP ───────────────────────────────────────────
//
// "The singular cores' falsy-id guard refuses by construction" covers only a chain that
// reached nothing. A chain refused for an unknown STEP need not arrive as a falsy id: the
// arms' singular read steps off the factory's base, the ambient entity, so a core could be
// handed a real id and read the wrong entity.
//
// That is why the refusal is caught ABOVE the core, by bws_base_read_refused(); the axis
// is that function's PHPDoc.
eq(
	'the arms refuse a factory refusal BEFORE any core sees it',
	true,
	bws_base_read_refused( array( 'kind' => 'render_time', 'fans' => false ), $refusal )
);
eq(
	'…and refuse an unknown chain step the same way, for the same reason',
	true,
	bws_base_read_refused( array( 'kind' => '', 'fans' => true ), array( 'kind' => 'post', 'id' => 7 ) )
);
eq(
	'…while a resolvable source on a resolvable chain is NOT refused',
	false,
	bws_base_read_refused( array( 'kind' => 'render_time', 'fans' => false ), array( 'kind' => 'post', 'id' => 7 ) )
);
// The path the guard must not delete: an absent source in a repeater row
// resolves a meta_row, and that is a legitimate read rather than a refusal.
eq(
	'…and a flat repeater row is a READ, not a refusal',
	false,
	bws_base_read_refused( array( 'kind' => 'render_time', 'fans' => false ), array( 'kind' => 'meta_row', 'row' => array( 'name' => 'x' ) ) )
);

// ── THE UNSERVED-KIND REFUSAL (FW-74 ticket 04b) ────────────────────────────
//
// A wire kind no family arm serves must refuse ABOVE the core, for the reason the
// block above states: a falsy id does not stop the read. Before this refusal existed,
// {{title}}/{{permalink}}/{{image}}/{{datetime_*}} on a `rows` chain reached the post
// tail, resolved nothing, and printed the SURROUNDING PAGE.
//
// THE FOUR BELOW PIN THE WIRE-VS-BASE AXIS MECHANICALLY, which is why this comment may
// name it: the last one fails if the predicate is switched to read $base['kind'], and
// the page snapshots are the only other thing that catches that (fold-test-matrix.md
// §F9c does NOT — every row there is {{text}}, which SERVES meta_row).
eq(
	'FW-74: an unserved wire kind refuses (a rows chain on a family with no row arm)',
	true,
	bws_base_read_refused( array( 'kind' => 'meta_row', 'fans' => true ), array( 'kind' => 'post', 'id' => 7 ) )
);
eq(
	'FW-74: …and the SAME wire kind is read once the call site names it in $serves',
	false,
	bws_base_read_refused( array( 'kind' => 'meta_row', 'fans' => true ), array( 'kind' => 'post', 'id' => 7 ), array( 'meta_row' ) )
);
eq(
	'FW-74: `term` is always served, so no call site has to name it',
	false,
	bws_base_read_refused( array( 'kind' => 'term', 'fans' => true ), array( 'kind' => 'post', 'id' => 7 ) )
);
eq(
	'FW-74: a BASE of the unserved kind is NOT refused — the wire decides, not the factory',
	false,
	bws_base_read_refused( array( 'kind' => 'post', 'fans' => true ), array( 'kind' => 'meta_row', 'row' => array( 'name' => 'x' ) ) )
);

// ── FW-169: the `parent` step ────────────────────────────────────────────────
// The reader answers the parent's id (0 = none); the engine owns admission, the coercion and
// the generic gate. Keyed by (kind:id) like make_reader().
$parent_reader = make_reader( array( 'post:102' => 101, 'post:101' => 100, 'post:100' => 0, 'term:15' => 14, 'term:14' => 13, 'term:13' => 0, 'post:2102' => 22 ) );
$parent_step   = array( 'type' => 'parent' );

eq( 'FW-169: parent of a post is its parent post', array( post_src( 101 ) ), bws_run_traversal( array( post_src( 102 ) ), array( $parent_step ), $parent_reader ) );
eq( 'FW-169: parent of a term is its parent term', array( term_src( 14 ) ), bws_run_traversal( array( term_src( 15 ) ), array( $parent_step ), $parent_reader ) );
eq( 'FW-169: an attachment gives the post it is attached to', array( post_src( 22 ) ), bws_run_traversal( array( post_src( 2102 ) ), array( $parent_step ), $parent_reader ) );
eq( 'FW-169: a top-level post gives an EMPTY chain, not itself', array(), bws_run_traversal( array( post_src( 100 ) ), array( $parent_step ), $parent_reader ) );
eq( 'FW-169: a top-level term gives an EMPTY chain, not itself', array(), bws_run_traversal( array( term_src( 13 ) ), array( $parent_step ), $parent_reader ) );
eq( 'FW-169: parent;parent walks two levels', array( post_src( 100 ) ), bws_run_traversal( array( post_src( 102 ) ), array( $parent_step, $parent_step ), $parent_reader ) );
eq(
	'FW-169: parent after a refs hop steps off the ref\'d post',
	array( post_src( 101 ) ),
	bws_run_traversal( array( post_src( 7 ) ), array( array( 'type' => 'refs', 'field' => 'rel' ), $parent_step ), make_reader( array( 'post:7' => array( 102 ), 'post:102' => 101 ) ) )
);
foreach ( array( array( 'kind' => 'site' ), user_src( 3 ), row_src( array( 'a' => 1 ) ) ) as $refused ) {
	eq( 'FW-169: parent REFUSES a ' . $refused['kind'] . ' input', array(), bws_run_step( $parent_step, $refused, function () { return 99; } ) );
}
eq(
	'FW-169: an unviewable parent is cut by the generic gate at the hop',
	array(),
	bws_run_traversal( array( post_src( 102 ) ), array( $parent_step ), $parent_reader, function ( array $s ) { return 101 !== ( $s['id'] ?? 0 ); } )
);
eq(
	'FW-169: a parent step carries a per-step limit like any other (harmless on one result)',
	array( post_src( 101 ) ),
	bws_run_traversal( array( post_src( 102 ) ), array( array( 'type' => 'parent', 'limit' => 1 ) ), $parent_reader )
);
eq( 'FW-169: parent admits exactly post and term', array( 'post', 'term' ), BWS_TRAVERSAL_STEP_INPUT_KINDS['parent'] ?? null );

// settle-at-render: the marker kind becomes the FACTORY's post/term, anything else refuses.
$marked = array( 'root' => '', 'kind' => BWS_FOLD_KIND_SETTLES_AT_RENDER, 'fans' => true );
eq( 'FW-169: a marker settles to post off a post base', 'post', bws_base_settle_kind( $marked, post_src( 5 ) )['kind'] );
eq( 'FW-169: …to term off a term base', 'term', bws_base_settle_kind( $marked, term_src( 5 ) )['kind'] );
eq( 'FW-169: …to a REFUSAL off a user base', '', bws_base_settle_kind( $marked, user_src( 5 ) )['kind'] );
eq( 'FW-169: …to a REFUSAL off a repeater-row base', '', bws_base_settle_kind( $marked, row_src( array() ) )['kind'] );
eq( 'FW-169: …to a REFUSAL off an unresolved base', '', bws_base_settle_kind( $marked, array( 'kind' => BWS_SOURCE_KIND_UNRESOLVED ) )['kind'] );
eq( 'FW-169: a non-marker kind is returned untouched', array( 'root' => '', 'kind' => 'term', 'fans' => true ), bws_base_settle_kind( array( 'root' => '', 'kind' => 'term', 'fans' => true ), post_src( 5 ) ) );
eq( 'FW-169: an UNSETTLED marker is refused (default-refuse safety net)', true, bws_base_read_refused( $marked, post_src( 5 ) ) );
eq( 'FW-169: …and a settled one is read', false, bws_base_read_refused( bws_base_settle_kind( $marked, post_src( 5 ) ), post_src( 5 ) ) );
eq( 'FW-169: the ambient shortcut is NOT taken for a marker chain', null, bws_base_ambient_analog( 'title', term_src( 3 ), array( 'src' => 'current;parent' ), null ) );

// ── FW-106 — bws_base_read_source(): the source read steps, run once ─────────
//
// Every base family and both {{table}} sites read their source through this one
// helper; the step order is its PHPDoc's. Signals are injected (the factory's own
// seam), so these rows pin the helper's sequencing, not ambient recognition.

$term_archive = sig( array( 'queried_kind' => 'term', 'queried_id' => 34, 'is_tax' => true ) );

$read = bws_base_read_source( array(), null, array(), 'title', null, $term_archive );
eq( 'FW-106: the record carries exactly res, base, refused, ambient', array( 'ambient', 'base', 'refused', 'res' ), ( static function ( $k ) { sort( $k ); return $k; } )( array_keys( $read ) ) );
eq( 'FW-106: bare tag on a term archive -> term base', term_src( 34 ), $read['base'] );
eq( 'FW-106: …not refused', false, $read['refused'] );
eq( 'FW-106: …and the ambient seam claims it', array( 'value' => 'TERM_TITLE_34', 'link_id' => 34, 'link_type' => 'term' ), $read['ambient'] );

eq(
	'FW-106: a null ambient tag never asks the ambient seam',
	null,
	bws_base_read_source( array(), null, array(), null, null, $term_archive )['ambient']
);

// A site read takes no factory call: with null signals, the factory would capture
// them from the WordPress request, which this harness does not have.
$site = bws_base_read_source( array( 'src' => 'site' ), null, array(), 'title' );
eq( 'FW-106: a site read -> the site base, without the factory', array( 'kind' => 'site' ), $site['base'] );
eq( 'FW-106: …its resolution kind is site (families branch on it first)', 'site', $site['res']['kind'] );
eq( 'FW-106: …and the ambient seam is not asked', null, $site['ambient'] );

$unresolved = bws_base_read_source( array(), null, array(), 'title', null, loop_sig( array( 'in_loop' => true, 'item_post_id' => false, 'item_kind' => 'unknown', 'loop_item' => null ) ) );
eq( 'FW-106: an unresolved base is refused', true, $unresolved['refused'] );
eq( 'FW-106: …and a refused read carries no ambient answer', null, $unresolved['ambient'] );

eq(
	'FW-106: the resolution is settled before the refusal test',
	'term',
	bws_base_read_source( array( 'src' => 'current;parent' ), null, array(), 'title', null, $term_archive )['res']['kind']
);

// A caller that already parsed passes its resolution in, and the helper uses it.
$given = array( 'root' => '', 'kind' => 'meta_row', 'fans' => true );
eq( 'FW-106: a passed resolution is used (meta_row unserved -> refused)', true, bws_base_read_source( array(), null, array(), 'title', $given, $term_archive )['refused'] );
eq( 'FW-106: …and served when the family serves it', false, bws_base_read_source( array(), null, array( 'meta_row' ), 'title', $given, $term_archive )['refused'] );

// The two parses the helper hands down: the factory's root, the ambient seam's wire kind.
eq( 'FW-106: the factory reads a passed root over the options', array( 'kind' => 'site' ), bws_resolve_base_source( array(), null, $term_archive, 'site' ) );
eq( 'FW-106: the ambient seam reads a passed wire kind over the options', null, bws_base_ambient_analog( 'title', term_src( 34 ), array(), null, 'term' ) );

// ── #184 — a `refs` step through a field whose type names a non-post kind ───────
// ACF's field-object lookup, stubbed: $GLOBALS['stub_field_objects'] keyed
// '<object id>|<selector>'. Empty everywhere above, so every earlier refs row reads
// "no field object" and keeps its post read. Declared at top level, so PHP defines it
// before the first test runs; the empty map is what keeps those rows unchanged.
$GLOBALS['stub_field_objects'] = array();
function get_field_object( $selector, $post_id = false, $format_value = true, $load_value = true ) {
	$GLOBALS['stub_field_lookups'][] = $post_id . '|' . $selector;
	return $GLOBALS['stub_field_objects'][ $post_id . '|' . $selector ] ?? false;
}

// The raw values ACF stores for each field type, read as a post would be: the leak
// is that every one of them becomes post 1.
$refs_raw = array(
	'taxonomy_ids'    => array( 1 ),
	'taxonomy_object' => '1',
	'user_id'         => '1',
	'user_object'     => (object) array( 'ID' => 1 ), // WP_User carries an ID.
);
$refs_types = array(
	'taxonomy_ids'    => 'taxonomy',
	'taxonomy_object' => 'taxonomy',
	'user_id'         => 'user',
	'user_object'     => 'user',
);
$refs_reader = function ( $step, $source ) use ( $refs_raw ) {
	return $refs_raw[ $step['field'] ] ?? array( 1 );
};

// Every source kind a `refs` step accepts, with the ACF object id it is addressed by.
// The row's field object is found through its parent repeater's sub-fields.
$refs_sources = array(
	'post'     => array( post_src( 10 ), 10 ),
	'term'     => array( array( 'kind' => 'term', 'id' => 20, 'taxonomy' => 'category' ), 'category_20' ),
	'user'     => array( user_src( 30 ), 'user_30' ),
	'site'     => array( array( 'kind' => 'site' ), 'option' ),
	'meta_row' => array( row_src( array() ), '' ),
);

foreach ( $refs_sources as $kind => list( $src, $object_id ) ) {
	$GLOBALS['stub_field_objects'] = array();
	$sub_fields                    = array();
	foreach ( $refs_types as $field => $type ) {
		if ( 'meta_row' === $kind ) {
			$sub_fields[] = array( 'name' => $field, 'type' => $type );
		} else {
			$GLOBALS['stub_field_objects'][ $object_id . '|' . $field ] = array( 'type' => $type );
		}
	}
	if ( 'meta_row' === $kind ) {
		$src['fields'] = array_column( $sub_fields, null, 'name' );
	}
	foreach ( $refs_types as $field => $type ) {
		eq(
			"#184: refs from a {$kind} through a {$type} field ({$field}) reaches no post",
			array(),
			bws_run_step( array( 'type' => 'refs', 'field' => $field ), $src, $refs_reader )
		);
	}
}

// Controls: what still reads as posts.
$GLOBALS['stub_field_objects'] = array(
	'10|rel'   => array( 'type' => 'relationship' ),
	'10|po'    => array( 'type' => 'post_object' ),
	'10|num'   => array( 'type' => 'number' ),
);
foreach ( array( 'rel' => 'a Relationship field', 'po' => 'a Post Object field', 'num' => 'another field type', 'plain' => 'plain meta with no field object' ) as $field => $what ) {
	eq(
		"#184: refs from a post through {$what} still reaches the post",
		array( array( 'kind' => 'post', 'id' => 1 ) ),
		bws_run_step( array( 'type' => 'refs', 'field' => $field ), post_src( 10 ), $refs_reader )
	);
}
// A nested row with no `fields` has no field object to ask: post.
$GLOBALS['stub_field_objects'] = array();
eq(
	'#184: refs from a nested row with no `fields` keeps its post read',
	array( array( 'kind' => 'post', 'id' => 1 ) ),
	bws_run_step( array( 'type' => 'refs', 'field' => 'taxonomy_ids' ), row_src( array() ), $refs_reader )
);
$GLOBALS['stub_field_objects'] = array();

// ── FW-203 (refs-term-user-kinds/02) — a `refs(terms)` step lands on terms ─────────────
// The stated kind picks the coercer and the field's definition only confirms it. The reader
// is the stub above, so each row names the raw shape ACF hands back: stored ids, a bare id,
// WP_Term objects, and the array form of one term.
$term_step = array( 'type' => 'refs', 'qualifier' => 'terms' );
$term_src  = static function ( $ids ) {
	return array_map( static function ( $id ) { return array( 'kind' => 'term', 'id' => $id ); }, $ids );
};
$term_shapes = array(
	'a list of ids'           => array( array( 4, 5 ), array( 4, 5 ) ),
	'a list of string ids'    => array( array( '4', '5' ), array( 4, 5 ) ),
	'one bare id'             => array( '4', array( 4 ) ),
	'one int id'              => array( 4, array( 4 ) ),
	'a list of WP_Term'       => array( array( new WP_Term( 4 ), new WP_Term( 5 ) ), array( 4, 5 ) ),
	'one WP_Term'             => array( new WP_Term( 4 ), array( 4 ) ),
	'the array form of terms' => array( array( array( 'term_id' => 4 ), array( 'term_id' => '5' ) ), array( 4, 5 ) ),
	'a one-term assoc array'  => array( array( 'term_id' => 4, 'name' => 'Support' ), array( 4 ) ),
	'stored order, not sorted' => array( array( 5, 4 ), array( 5, 4 ) ),
	'a zero, an empty and junk entry skipped' => array( array( 0, '', 'x', '4.5', -3, 4 ), array( 4 ) ),
	'an empty string'         => array( '', array() ),
	'an empty list'           => array( array(), array() ),
	'null'                    => array( null, array() ),
);
foreach ( $term_shapes as $what => list( $raw, $ids ) ) {
	eq( "FW-203: the term coercer takes {$what}", $term_src( $ids ), bws_pipeline_ref_to_term_sources( $raw ) );
}

// Every source kind a `refs` step accepts, through a Taxonomy field's definition: both
// return formats read, and the unqualified step still reads nothing.
foreach ( $refs_sources as $kind => list( $src, $object_id ) ) {
	$GLOBALS['stub_field_objects'] = array();
	if ( 'meta_row' === $kind ) {
		$src['fields'] = array( 'dept' => array( 'name' => 'dept', 'type' => 'taxonomy' ) );
	} else {
		$GLOBALS['stub_field_objects'][ $object_id . '|dept' ] = array( 'type' => 'taxonomy' );
	}
	foreach ( array( 'ID format' => array( 4, 5 ), 'Object format' => new WP_Term( 4 ) ) as $format => $raw ) {
		$reader = function () use ( $raw ) { return $raw; };
		eq(
			"FW-203: refs(terms) from a {$kind} through a Taxonomy field, {$format}, reads the terms",
			$term_src( is_array( $raw ) ? $raw : array( 4 ) ),
			bws_run_step( $term_step + array( 'field' => 'dept' ), $src, $reader )
		);
	}
	eq(
		"FW-203: …and the same step with no qualifier from a {$kind} reads nothing",
		array(),
		bws_run_step( array( 'type' => 'refs', 'field' => 'dept' ), $src, function () { return array( 4, 5 ); } )
	);
}

// The definition confirms: a field that holds another kind refuses the stated one, and the
// refusal is the same whichever way the two disagree.
$GLOBALS['stub_field_objects'] = array(
	'10|rel'  => array( 'type' => 'relationship' ),
	'10|po'   => array( 'type' => 'post_object' ),
	'10|usr'  => array( 'type' => 'user' ),
	'10|tax'  => array( 'type' => 'taxonomy' ),
	'10|num'  => array( 'type' => 'number' ),
);
$ids_reader = function () { return array( 4, 5 ); };
foreach ( array( 'rel' => 'a Relationship field', 'po' => 'a Post Object field', 'usr' => 'a User field' ) as $field => $what ) {
	eq( "FW-203: refs(terms) through {$what} reads nothing", array(), bws_run_step( $term_step + array( 'field' => $field ), post_src( 10 ), $ids_reader ) );
}
eq( 'FW-203: no definition at all trusts the stated kind (plain meta holding term ids)', $term_src( array( 4, 5 ) ), bws_run_step( $term_step + array( 'field' => 'plain' ), post_src( 10 ), $ids_reader ) );
eq( 'FW-203: a field type that names no kind trusts the stated kind', $term_src( array( 4, 5 ) ), bws_run_step( $term_step + array( 'field' => 'num' ), post_src( 10 ), $ids_reader ) );
eq( 'FW-203: a row with no `fields` trusts the stated kind', $term_src( array( 4, 5 ) ), bws_run_step( $term_step + array( 'field' => 'dept' ), row_src( array() ), $ids_reader ) );
eq( 'FW-203: refs(posts) as an engine step is the post read', array( array( 'kind' => 'post', 'id' => 4 ), array( 'kind' => 'post', 'id' => 5 ) ), bws_run_step( array( 'type' => 'refs', 'qualifier' => 'posts', 'field' => 'plain' ), post_src( 10 ), $ids_reader ) );
eq( 'FW-203: refs(posts) through a Taxonomy field reads nothing', array(), bws_run_step( array( 'type' => 'refs', 'qualifier' => 'posts', 'field' => 'tax' ), post_src( 10 ), $ids_reader ) );

// ── FW-203 (refs-term-user-kinds/06) — a `refs(users)` step lands on users ─────────────
// Same rule as terms: the stated kind picks the coercer, the definition only confirms. The raw
// shapes are what ACF hands back for a User field (measured on the testbed): the stored ids
// (bare or a list of strings), WP_User objects, and the user array, which carries an `ID`.
$user_step = array( 'type' => 'refs', 'qualifier' => 'users' );
$user_src  = static function ( $ids ) {
	return array_map( static function ( $id ) { return array( 'kind' => 'user', 'id' => $id ); }, $ids );
};
$user_shapes = array(
	'a list of string ids'     => array( array( '22', '21' ), array( 22, 21 ) ),
	'one bare id'              => array( '21', array( 21 ) ),
	'one int id'               => array( 21, array( 21 ) ),
	'a list of WP_User'        => array( array( new WP_User( 22 ), new WP_User( 21 ) ), array( 22, 21 ) ),
	'one WP_User'              => array( new WP_User( 21 ), array( 21 ) ),
	'one user array'           => array( array( 'ID' => 21, 'display_name' => 'Fixture Author', 'user_avatar' => '<img>' ), array( 21 ) ),
	'a list of user arrays'    => array( array( array( 'ID' => '22' ), array( 'ID' => 21 ) ), array( 22, 21 ) ),
	'a term array is no user'  => array( array( 'term_id' => 4 ), array() ),
	'a zero, an empty and junk entry skipped' => array( array( 0, '', 'x', '4.5', -3, 21 ), array( 21 ) ),
	'an empty string'          => array( '', array() ),
	'an empty list'            => array( array(), array() ),
	'null'                     => array( null, array() ),
);
foreach ( $user_shapes as $what => list( $raw, $ids ) ) {
	eq( "FW-203: the user coercer takes {$what}", $user_src( $ids ), bws_pipeline_ref_to_user_sources( $raw ) );
}
foreach ( $refs_sources as $kind => list( $src, $object_id ) ) {
	$GLOBALS['stub_field_objects'] = array();
	if ( 'meta_row' === $kind ) {
		$src['fields'] = array( 'mgr' => array( 'name' => 'mgr', 'type' => 'user' ) );
	} else {
		$GLOBALS['stub_field_objects'][ $object_id . '|mgr' ] = array( 'type' => 'user' );
	}
	foreach ( array( 'ID format' => '21', 'Object format' => new WP_User( 21 ), 'Array format' => array( 'ID' => 21 ) ) as $format => $raw ) {
		$reader = function () use ( $raw ) { return $raw; };
		eq(
			"FW-203: refs(users) from a {$kind} through a User field, {$format}, reads the user",
			$user_src( array( 21 ) ),
			bws_run_step( $user_step + array( 'field' => 'mgr' ), $src, $reader )
		);
	}
	eq(
		"FW-203: …and the same step with no qualifier from a {$kind} reads nothing",
		array(),
		bws_run_step( array( 'type' => 'refs', 'field' => 'mgr' ), $src, function () { return '21'; } )
	);
}
$GLOBALS['stub_field_objects'] = array(
	'10|rel' => array( 'type' => 'relationship' ),
	'10|po'  => array( 'type' => 'post_object' ),
	'10|tax' => array( 'type' => 'taxonomy' ),
	'10|num' => array( 'type' => 'number' ),
);
foreach ( array( 'rel' => 'a Relationship field', 'po' => 'a Post Object field', 'tax' => 'a Taxonomy field' ) as $field => $what ) {
	eq( "FW-203: refs(users) through {$what} reads nothing", array(), bws_run_step( $user_step + array( 'field' => $field ), post_src( 10 ), $ids_reader ) );
}
$GLOBALS['stub_field_objects']['10|mgr'] = array( 'type' => 'user' );
eq( 'FW-203: refs(terms) through a User field reads nothing', array(), bws_run_step( $term_step + array( 'field' => 'mgr' ), post_src( 10 ), $ids_reader ) );
eq( 'FW-203: refs(posts) through a User field reads nothing', array(), bws_run_step( array( 'type' => 'refs', 'qualifier' => 'posts', 'field' => 'mgr' ), post_src( 10 ), $ids_reader ) );
eq( 'FW-203: no definition at all trusts a stated users kind (plain meta holding user ids)', $user_src( array( 4, 5 ) ), bws_run_step( $user_step + array( 'field' => 'plain' ), post_src( 10 ), $ids_reader ) );
eq( 'FW-203: a field type that names no kind trusts a stated users kind', $user_src( array( 4, 5 ) ), bws_run_step( $user_step + array( 'field' => 'num' ), post_src( 10 ), $ids_reader ) );

// Decided 2026-12-21: a defined field of a type that names no kind (Select, Text, Number) never
// disagrees with a stated kind, so every statement reads, and an unqualified step reads posts as
// it did before #184. Refusing `(terms)` or `(users)` there would leave `(posts)` and no
// qualifier as the only trusted forms over the same field, with no principled line between them.
// Reverting `bws_pipeline_refs_target_kind()` to answer a kind (or a sentinel) for every other type
// turns these red.
$post_src_ids = array( array( 'kind' => 'post', 'id' => 4 ), array( 'kind' => 'post', 'id' => 5 ) );
foreach ( array( 'select' => 'a Select field', 'text' => 'a Text field', 'num' => 'a Number field' ) as $type => $what ) {
	$GLOBALS['stub_field_objects'][ '10|k_' . $type ] = array( 'type' => $type );
	$field = 'k_' . $type;
	eq( "FW-203: refs(terms) through {$what} reads the stated terms", $term_src( array( 4, 5 ) ), bws_run_step( $term_step + array( 'field' => $field ), post_src( 10 ), $ids_reader ) );
	eq( "FW-203: refs(users) through {$what} reads the stated users", $user_src( array( 4, 5 ) ), bws_run_step( $user_step + array( 'field' => $field ), post_src( 10 ), $ids_reader ) );
	eq( "FW-203: refs(posts) through {$what} reads posts", $post_src_ids, bws_run_step( array( 'type' => 'refs', 'qualifier' => 'posts', 'field' => $field ), post_src( 10 ), $ids_reader ) );
	eq( "FW-203: an unqualified refs through {$what} reads posts, as before #184", $post_src_ids, bws_run_step( array( 'type' => 'refs', 'field' => $field ), post_src( 10 ), $ids_reader ) );
}
eq(
	'FW-203: a limit on a refs(users) step keeps the first users in stored order',
	$user_src( array( 5, 4 ) ),
	bws_run_traversal( array( post_src( 10 ) ), array( $user_step + array( 'field' => 'plain', 'limit' => 2 ) ), function () { return array( 5, 4, 6 ); } )
);
// A user source off refs(users) is refused by a step whose input map does not admit a user.
eq(
	'FW-203: a `terms` step after refs(users) is refused (terms takes a post)',
	array(),
	bws_run_traversal( array( post_src( 10 ) ), array( $user_step + array( 'field' => 'plain' ), array( 'type' => 'terms', 'slug' => 'department' ) ), function () { return array( 4 ); } )
);

// The fold applies the step's limit to what the term coercer returns.
$GLOBALS['stub_field_objects'] = array();
eq(
	'FW-203: a limit on a refs(terms) step keeps the first terms in stored order',
	$term_src( array( 5, 4 ) ),
	bws_run_traversal( array( post_src( 10 ) ), array( $term_step + array( 'field' => 'plain', 'limit' => 2 ) ), function () { return array( 5, 4, 6 ); } )
);
// A term source off refs(terms) is read by the steps the input map admits, and refused by the rest.
eq(
	'FW-203: a `terms` step after refs(terms) is refused (terms takes a post)',
	array(),
	bws_run_traversal( array( post_src( 10 ) ), array( $term_step + array( 'field' => 'plain' ), array( 'type' => 'terms', 'slug' => 'department' ) ), function () { return array( 4 ); } )
);
$GLOBALS['stub_field_objects'] = array();

// ── FW-204 — a repeater row carries its sub-fields' definitions ──────────────
// The `rows` step asks for its field's definition on the PARENT source and hands the
// sub-field definitions onto every row, name-keyed.
$shift_date = array( 'name' => 'shift_date', 'type' => 'date_picker', 'return_format' => 'd/m/Y' );
$shift_team = array( 'name' => 'shift_team', 'type' => 'taxonomy' );
$shifts_def = array( 'name' => 'shifts', 'type' => 'repeater', 'sub_fields' => array( $shift_date, $shift_team ) );
$roster_def = array( 'name' => 'roster', 'type' => 'repeater', 'sub_fields' => array( $shifts_def ) );
$shift_map  = array( 'shift_date' => $shift_date, 'shift_team' => $shift_team );

eq(
	'FW-204 coercer: a repeater definition -> `fields` keyed by name',
	array( row_src( array( 'a' => 1 ) ) + array( 'fields' => $shift_map ) ),
	bws_pipeline_rows_to_sources( array( array( 'a' => 1 ) ), $shifts_def )
);
foreach ( array(
	'no definition'                    => null,
	'a definition that is no repeater' => array( 'type' => 'group', 'sub_fields' => array( $shift_date ) ),
	'a repeater with no sub-fields'    => array( 'type' => 'repeater', 'sub_fields' => array() ),
) as $what => $definition ) {
	eq(
		"FW-204 coercer: {$what} -> no `fields` key",
		array( row_src( array() ) ),
		bws_pipeline_rows_to_sources( array( array() ), $definition )
	);
}

// Nested: two `rows` steps off two posts. One lookup per parent POST, none for a row.
$GLOBALS['stub_field_objects'] = array( '50|roster' => $roster_def, '51|roster' => $roster_def );
$GLOBALS['stub_field_lookups'] = array();
$nested_reader                 = function ( $step, $source ) {
	return 'roster' === $step['field']
		? array( array( 'shifts' => array( array( 'shift_date' => 'x' ) ) ) )
		: $source['row'][ $step['field'] ];
};
$nested_rows                   = bws_run_traversal(
	array( post_src( 50 ), post_src( 51 ) ),
	array( array( 'type' => 'rows', 'field' => 'roster' ), array( 'type' => 'rows', 'field' => 'shifts' ) ),
	$nested_reader
);
eq( 'FW-204: a nested row takes its parent row\'s `fields`', array( $shift_map, $shift_map ), array_column( $nested_rows, 'fields' ) );
eq( 'FW-204: the definition is looked up once per parent post, never for a parent row', array( '50|roster', '51|roster' ), $GLOBALS['stub_field_lookups'] );
eq(
	'FW-204: refs from a nested row through a Taxonomy sub-field reaches no post',
	array(),
	bws_run_step( array( 'type' => 'refs', 'field' => 'shift_team' ), $nested_rows[0], $refs_reader )
);
$GLOBALS['stub_field_objects'] = array();

// A flexible-content row takes ITS OWN layout's sub-fields, picked by `acf_fc_layout`.
$inspected = array( 'name' => 'log_date', 'type' => 'date_picker', 'return_format' => 'd/m/Y' );
$drilled   = array( 'name' => 'log_date', 'type' => 'date_picker', 'return_format' => 'm/d/Y' );
$log_def   = array(
	'name'    => 'duty_log',
	'type'    => 'flexible_content',
	'layouts' => array(
		'layout_a' => array( 'name' => 'inspection', 'sub_fields' => array( $inspected ) ),
		'layout_b' => array( 'name' => 'drill', 'sub_fields' => array( $drilled ) ),
	),
);
eq(
	'FW-204: two layouts sharing a sub-field name each give their own row its definition',
	array( array( 'log_date' => $inspected ), array( 'log_date' => $drilled ) ),
	array_column( bws_pipeline_rows_to_sources( array( array( 'acf_fc_layout' => 'inspection' ), array( 'acf_fc_layout' => 'drill' ) ), $log_def ), 'fields' )
);
foreach ( array(
	'a row whose layout is unknown' => array( 'acf_fc_layout' => 'gone' ),
	'a row naming no layout'        => array(),
) as $what => $log_row ) {
	eq(
		"FW-204 coercer: {$what} -> no `fields` key",
		array( row_src( $log_row ) ),
		bws_pipeline_rows_to_sources( array( $log_row ), $log_def )
	);
}

// ── The options store behind a site `rows` / `refs` step is allowlist-gated ──
if ( ! function_exists( 'bws_site_allowlist_ok' ) ) {
	function bws_site_allowlist_ok( string $key ): bool { return 'open_key' === $key; }
}
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $name, $default = false ) { return array( array( 'v' => $name ) ); }
}
foreach ( array( 'rows', 'refs' ) as $step_type ) {
	eq( "site {$step_type}: a key off the allowlist reads nothing", array(), (array) ( bws_pipeline_default_reader( array( 'type' => $step_type, 'field' => 'secret_key' ), array( 'kind' => 'site' ) ) ?: array() ) );
	eq( "site {$step_type}: an allowlisted key still reads", true, ! empty( bws_pipeline_default_reader( array( 'type' => $step_type, 'field' => 'open_key' ), array( 'kind' => 'site' ) ) ) );
}

// ── report ───────────────────────────────────────────────────────────────────
echo "\n";
echo 'traversal-pipeline: ' . $GLOBALS['pass'] . ' passed, ' . $GLOBALS['fail'] . " failed\n";
exit( $GLOBALS['fail'] > 0 ? 1 : 0 );
