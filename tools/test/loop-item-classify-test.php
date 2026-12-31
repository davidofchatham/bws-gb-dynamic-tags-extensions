<?php
/**
 * Standalone unit harness for QUERY-LOOP ITEM RECOGNITION — bws_classify_loop_item()
 * and the three shape readers beside it (bws_loop_item_term_id / bws_loop_item_user_id /
 * bws_loop_item_post_id),
 * plus the field read's refusal to answer a falsy id from the loop item. All in
 * includes/helpers/field-helpers.php.
 *
 * THE REAL FILE IS LOADED, NOT COPIED. field-helpers.php defines functions only, so it
 * loads inert with ABSPATH defined; a test-local copy of the recognizer is exactly the
 * drift the single-owner rule exists to prevent. Its WordPress dependencies are three
 * lookups — get_post / get_term / get_userdata — and they are STUBBED against a fixed
 * three-entity world below, because what is under test is which SHAPE resolves to which
 * kind, not what WordPress stores.
 *
 * WHAT THIS HARNESS CAN AND CANNOT SEE. It sees the classification, and what
 * bws_read_field() does with no id inside each item kind (§C8). The source gate on a loop
 * item is the traversal's, applied to the explicit id the factory passes, and is pinned in
 * traversal-pipeline-test.php. It does NOT see a rendered tag: the damage a mis-classified
 * item does is a wrong READ one layer down, which needs a real site
 * (tools/test/loop-test-matrix.md).
 * The complementary pin on the other side of the seam — a signal of each kind mapped
 * onto a source kind — is tools/test/traversal-pipeline-test.php's #123 section.
 *
 * SCOPE:
 *   §C1  the five answers plus the absence, one row per shape
 *   §C2  the duck-typed arms — the co-resident extension's user items are stdClass
 *   §C3  the post/array ASYMMETRY, pinned as a pair
 *   §C4  the term-before-user ORDER, on an item that satisfies both arms
 *   §C5  the taxonomy cross-check
 *   §C7  bws_get_loop_item_context() — returned shape, the cache, and `in_loop` derived
 *        from the classification rather than tested a second time
 *   §C8  bws_read_field() with no id reads nothing whatever the loop item is, and a
 *        CENSUS of every ungated `item_post_id` consumer in the tree
 *   §C9  the object-shaped item that NAMES A POST — the agreeing slug, the permalink
 *        veto, the arm's position last, and the permanent refusal of an empty object
 *   §C10 a site read goes through the seam's site arm, with both its gates intact, and
 *        `bws_read_field()` has no site branch
 *   §C11 core's loop templates: the innermost row is the one read (enclosing-loops.php)
 *
 * Run:  php tools/test/loop-item-classify-test.php   (exit 0 = pass, 1 = fail)
 *
 * @package BWS_Dynamic_Tags
 */

error_reporting( E_ALL & ~E_DEPRECATED );

define( 'ABSPATH', __DIR__ );

// ── The stub world ────────────────────────────────────────────────────────────
// Posts 1 and 5 exist. Term 7 is a `department`, term 1 a `category`. Users 2 and 4
// exist. Ids 1, 2 and 7 deliberately OVERLAP across the three entity types — that
// collision is the whole defect (#123), and a harness whose ids were disjoint would
// pass while proving nothing.
if ( ! class_exists( 'WP_Post' ) ) {
	class WP_Post {
		public $ID;
		public $post_name;
		public function __construct( $id, $name = '' ) { $this->ID = $id; $this->post_name = $name; }
	}
}
if ( ! class_exists( 'WP_Term' ) ) {
	class WP_Term {
		public $term_id;
		public $taxonomy;
		public function __construct( $id, $tax = 'category' ) { $this->term_id = $id; $this->taxonomy = $tax; }
	}
}
if ( ! class_exists( 'WP_User' ) ) {
	class WP_User { public $ID; public function __construct( $id ) { $this->ID = $id; } }
}

// Each post carries a `post_name`, because the object-shaped post arm compares the item's
// stated slug against it rather than merely requiring one. Post 2 exists and is slugged
// `news` BESIDE user 2 and term 1's `category` — the collision the slug+permalink pair has
// to survive.
const STUB_POSTS = array( 1 => 'post-one', 2 => 'news', 5 => 'sample-post', 6 => 'gated-post' );
const STUB_TERMS = array( 1 => 'category', 7 => 'department' );
const STUB_USERS = array( 2, 4 );

if ( ! function_exists( 'get_post' ) ) {
	function get_post( $id = null ) {
		return isset( STUB_POSTS[ (int) $id ] ) ? new WP_Post( (int) $id, STUB_POSTS[ (int) $id ] ) : null;
	}
}
if ( ! function_exists( 'get_permalink' ) ) {
	function get_permalink( $id = 0 ) {
		$post = get_post( $id );
		return $post ? "https://example.test/{$post->post_name}/" : false;
	}
}
if ( ! function_exists( 'get_term' ) ) {
	function get_term( $id, $tax = '' ) {
		return isset( STUB_TERMS[ (int) $id ] ) ? new WP_Term( (int) $id, STUB_TERMS[ (int) $id ] ) : null;
	}
}
if ( ! function_exists( 'get_userdata' ) ) {
	function get_userdata( $id ) {
		return in_array( (int) $id, STUB_USERS, true ) ? new WP_User( (int) $id ) : false;
	}
}


// The READ side, stubbed to echo what it was asked for, so a row states WHICH entity
// answered rather than merely that something did. bws_meta_handler_read() is the real
// function from field-helpers.php and falls back to these when GB's handler is absent.
if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( $id, $key = '', $single = false ) {
		return "post{$id}:{$key}";
	}
}
if ( ! function_exists( 'get_term_meta' ) ) {
	function get_term_meta( $id, $key = '', $single = false ) {
		return "term{$id}:{$key}";
	}
}
$GLOBALS['stub_queried_object'] = null;
if ( ! function_exists( 'get_queried_object' ) ) {
	function get_queried_object() {
		return $GLOBALS['stub_queried_object'];
	}
}
// bws_read_field() asks neither of these. They exist so a row can stand on a term archive
// and show the read IGNORING it (C8.4): the field read has no term-archive branch,
// and the factory is the one place that turns an archive into a term source.
$GLOBALS['stub_is_term_archive'] = false;
if ( ! function_exists( 'bws_wp_is_term_archive' ) ) {
	function bws_wp_is_term_archive(): bool {
		return (bool) $GLOBALS['stub_is_term_archive'];
	}
}

// The site-option read behind the L2 seam's site arm, echoing its key like the meta
// stubs above. Defining the class makes bws_meta_handler_read() take it, so get_meta
// answers through the same WP-function stub it would have called. The allowlist lives in
// base-tags.php (not loaded); `secret` stands in for a key it refuses.
if ( ! class_exists( 'GenerateBlocks_Meta_Handler' ) ) {
	class GenerateBlocks_Meta_Handler {
		public static function get_option( $key, $single = true, $default = '' ) {
			return "option:{$key}";
		}
		public static function get_meta( $object_id, $key, $single_only, $wp_fn ) {
			return $wp_fn( $object_id, $key, true );
		}
	}
}
if ( ! function_exists( 'bws_site_allowlist_ok' ) ) {
	function bws_site_allowlist_ok( string $key ): bool {
		return 'secret' !== $key;
	}
}

require __DIR__ . '/../../includes/helpers/field-helpers.php';

$failures = 0;
$count    = 0;

function assert_same( string $label, $expected, $actual ): void {
	global $failures, $count;
	$count++;
	if ( $expected === $actual ) {
		echo "  ok   {$label}\n";
		return;
	}
	$failures++;
	echo "  FAIL {$label}\n";
	echo '         expected: ' . var_export( $expected, true ) . "\n";
	echo '         actual:   ' . var_export( $actual, true ) . "\n";
}

/** kind:id, so a row reads as one string instead of two asserts. */
function classify( $item, string $qt = '' ): string {
	$c = bws_classify_loop_item( $item, $qt );
	return $c['kind'] . ':' . $c['id'];
}

function inst( $item, string $qt = '' ) {
	$i          = new stdClass();
	$i->context = array( 'generateblocks/loopItem' => $item, 'generateblocks/queryType' => $qt );
	return $i;
}

echo "\n=== C1 - the five answers, plus the absence ===\n";

assert_same( 'C1.1 null is NO ITEM, not an unreadable one', ':0', classify( null ) );
assert_same( 'C1.2 false is NO ITEM', ':0', classify( false ) );
assert_same( 'C1.3 empty string is NO ITEM', ':0', classify( '' ) );
assert_same( 'C1.4 WP_Post naming a live post', 'post:5', classify( new WP_Post( 5 ) ) );
assert_same( 'C1.5 bare int', 'post:5', classify( 5 ) );
assert_same( 'C1.6 numeric string', 'post:5', classify( '5' ) );
assert_same( 'C1.7 array with ID, under post_meta', 'post:5', classify( array( 'ID' => 5 ), 'post_meta' ) );
assert_same( 'C1.8 the SAME array under any other query type is a ROW - the pre-existing narrowing', 'row:0', classify( array( 'ID' => 5 ), 'WP_Query' ) );
assert_same( 'C1.9 array with no ID is a repeater ROW', 'row:0', classify( array( 'name' => 'Ada', 'qty' => 0 ) ) );
assert_same( 'C1.10 empty array is still a ROW, not an absence', 'row:0', classify( array() ) );
assert_same( 'C1.11 WP_Term', 'term:7', classify( new WP_Term( 7, 'department' ) ) );
assert_same( 'C1.12 WP_User', 'user:2', classify( new WP_User( 2 ) ) );
assert_same( 'C1.13 an object nothing recognizes is UNKNOWN, never a row and never an absence', 'unknown:0', classify( (object) array( 'id' => 3, 'name' => 'A Product' ) ) );
assert_same( 'C1.14 a bool that is not false is UNKNOWN', 'unknown:0', classify( true ) );
assert_same( 'C1.15 a non-numeric string is UNKNOWN', 'unknown:0', classify( 'sales' ) );

echo "\n=== C2 - the duck-typed arms (the item shapes measured on the reference site) ===\n";

// The co-resident extension's USER items are plain stdClass records, NOT WP_User. An
// instanceof-only recognizer leaves every user loop leaking, which is why these rows
// are the load-bearing ones rather than C1.11/C1.12.
$std_user = (object) array(
	'ID'            => 2,
	'user_login'    => 'fixture-author',
	'user_nicename' => 'fixture-author',
	'user_email'    => 'author@example.test',
	'display_name'  => 'Fixture Author',
);
assert_same( 'C2.1 stdClass user record', 'user:2', classify( $std_user ) );
assert_same( 'C2.2 stdClass term record', 'term:7', classify( (object) array( 'term_id' => 7, 'taxonomy' => 'department' ) ) );
assert_same( 'C2.3 user_login ALONE is enough beside ID', 'user:2', classify( (object) array( 'ID' => 2, 'user_login' => 'x' ) ) );
assert_same( 'C2.4 user_email ALONE is enough beside ID', 'user:2', classify( (object) array( 'ID' => 2, 'user_email' => 'x@y.test' ) ) );
assert_same( 'C2.5 ID with NO user marker is UNKNOWN - the weak marker on its own is the collision', 'unknown:0', classify( (object) array( 'ID' => 2 ) ) );
assert_same( 'C2.6 term_id with NO taxonomy is UNKNOWN - same rule, term side', 'unknown:0', classify( (object) array( 'term_id' => 7 ) ) );
assert_same( 'C2.7 a user-shaped record naming a user that is gone', 'unknown:0', classify( (object) array( 'ID' => 99, 'user_login' => 'ghost' ) ) );
assert_same( 'C2.8 a term-shaped record naming a term that is gone', 'unknown:0', classify( (object) array( 'term_id' => 99, 'taxonomy' => 'department' ) ) );

echo "\n=== C3 - the ASYMMETRY: a post that is not there refuses; an array does not ===\n";

// PINNED AS A PAIR, deliberately. Each half reads as arbitrary alone and the two
// together are the rule: a WP_Post/numeric item has SAID what it is and then failed to
// be it, so there is nothing left to read; an array is a repeater row whether or not a
// post id can be prised out of it, so failing to find one takes nothing away. The axis
// is bws_classify_loop_item()'s PHPDoc; these rows hold it.
assert_same( 'C3.1 WP_Post naming a post that is gone -> UNKNOWN (the caller must refuse)', 'unknown:0', classify( new WP_Post( 999 ) ) );
assert_same( 'C3.2 numeric id naming a post that is gone -> UNKNOWN', 'unknown:0', classify( 999 ) );
assert_same( 'C3.3 array whose ID names a post that is gone -> ROW (unchanged meaning)', 'row:0', classify( array( 'ID' => 999 ), 'post_meta' ) );
assert_same( 'C3.4 CONTROL: the same array with a live ID is a POST', 'post:5', classify( array( 'ID' => 5 ), 'post_meta' ) );

echo "\n=== C4 - ORDER: term is asked before user, and an item satisfying BOTH proves it ===\n";

// "Disjoint by construction" is a claim about objects other people build. This one
// satisfies both arms. Swapping the two arms in bws_classify_loop_item() flips this row
// to `user:2` — which is what makes the order behaviour rather than layout.
$hybrid = (object) array(
	'term_id'    => 7,
	'taxonomy'   => 'department',
	'ID'         => 2,
	'user_login' => 'fixture-author',
);
assert_same( 'C4.1 an item answering BOTH arms resolves TERM - the stronger marker pair wins', 'term:7', classify( $hybrid ) );

// The tie-break only decides when both arms would ANSWER. Break the term half and the
// same object falls to the user arm, so C4.1 measures precedence and not merely that
// the term arm runs at all.
$hybrid_bad_term          = clone $hybrid;
$hybrid_bad_term->term_id = 999;
assert_same( 'C4.2 with the term half unresolvable the same item answers USER', 'user:2', classify( $hybrid_bad_term ) );

echo "\n=== C5 - the taxonomy cross-check ===\n";

assert_same( 'C5.1 CONTROL: term 7 declared as its real taxonomy', 'term:7', classify( (object) array( 'term_id' => 7, 'taxonomy' => 'department' ) ) );
assert_same( 'C5.2 a STALE/FOREIGN pairing - term 7 declared as a category - is refused', 'unknown:0', classify( (object) array( 'term_id' => 7, 'taxonomy' => 'category' ) ) );
assert_same( 'C5.3 the mismatch does not fall through to the term it names', 0, bws_loop_item_term_id( (object) array( 'term_id' => 7, 'taxonomy' => 'category' ) ) );
assert_same( 'C5.4 a WP_Term is taken on its class - WordPress built it, so its pair agrees by construction', 7, bws_loop_item_term_id( new WP_Term( 7, 'department' ) ) );

echo "\n=== C7 - bws_get_loop_item_context(): shape, cache, and in_loop ===\n";

$ctx_none = bws_get_loop_item_context( inst( null ) );
assert_same( 'C7.1 no item -> in_loop false', false, $ctx_none['in_loop'] );
assert_same( 'C7.2 no item -> item_kind empty', '', $ctx_none['item_kind'] );
assert_same( 'C7.3 no item -> item_post_id false', false, $ctx_none['item_post_id'] );

$ctx_post = bws_get_loop_item_context( inst( new WP_Post( 5 ) ) );
assert_same( 'C7.4 post item -> item_post_id carries it', 5, $ctx_post['item_post_id'] );
assert_same( 'C7.5 post item -> item_kind/item_id agree with it', 'post:5', $ctx_post['item_kind'] . ':' . $ctx_post['item_id'] );

$ctx_term = bws_get_loop_item_context( inst( new WP_Term( 7, 'department' ) ) );
assert_same( 'C7.6 term item -> in_loop true', true, $ctx_term['in_loop'] );
assert_same( 'C7.7 term item -> item_post_id STAYS FALSE (it holds a post and only a post)', false, $ctx_term['item_post_id'] );
assert_same( 'C7.8 term item -> item_kind/item_id carry the entity', 'term:7', $ctx_term['item_kind'] . ':' . $ctx_term['item_id'] );

$ctx_unknown = bws_get_loop_item_context( inst( (object) array( 'id' => 3, 'name' => 'A Product' ) ) );
assert_same( 'C7.9 UNKNOWN is in a loop - "item unreadable" is NOT "no loop"', true, $ctx_unknown['in_loop'] );
assert_same( 'C7.10 UNKNOWN reports its kind so the caller can refuse', 'unknown', $ctx_unknown['item_kind'] );

// The cache is READ, not merely written: poison it and the poisoned answer comes back.
$cached = inst( new WP_Post( 5 ) );
bws_get_loop_item_context( $cached );
assert_same(
	'C7.11 the classification is cached on the context',
	'post:5',
	$cached->context['bws/loopItemEntity']['kind'] . ':' . $cached->context['bws/loopItemEntity']['id']
);
assert_same( 'C7.12 the legacy post-id cache key is written beside it', 5, $cached->context['bws/loopItemPostId'] );
$cached->context['bws/loopItemEntity'] = array( 'kind' => 'term', 'id' => 7 );
$reread                                = bws_get_loop_item_context( $cached );
assert_same( 'C7.13 a second call READS the cache rather than re-classifying', 'term:7', $reread['item_kind'] . ':' . $reread['item_id'] );

// NOTHING is cached when there is no loop — a context with no item keeps the keys it
// arrived with, so a non-loop render is not given loop bookkeeping it never asked for.
$no_loop = inst( null );
bws_get_loop_item_context( $no_loop );
assert_same(
	'C7.14 no item -> no cache keys written',
	false,
	isset( $no_loop->context['bws/loopItemEntity'] ) || isset( $no_loop->context['bws/loopItemPostId'] )
);

echo "\n=== C8 - bws_read_field() with no id reads nothing, whatever the loop item is ===\n";

// The loop post reaches a read through the source factory (step 2), which hands it on as
// an EXPLICIT id; the traversal applies the source gate there. A falsy id here is a chain
// that reached nothing, so no loop item, archive or row may answer it ([I15]).

assert_same( 'C8.1 a loop POST with no id reads nothing (the factory passes it as an explicit id)', null, bws_read_field( 'name', inst( new WP_Post( 5 ) ), false ) );

$GLOBALS['stub_queried_object']  = new WP_Term( 7, 'department' );
$GLOBALS['stub_is_term_archive'] = true;
assert_same( 'C8.3 a loop post with no id reads nothing on a term archive', null, bws_read_field( 'name', inst( new WP_Post( 5 ) ), false ) );
assert_same( 'C8.4 NO TERM-ARCHIVE READ - no loop and no id on an archive reads nothing', null, bws_read_field( 'name', inst( null ), false ) );
$GLOBALS['stub_is_term_archive'] = false;
$GLOBALS['stub_queried_object']  = null;

assert_same( 'C8.5 a repeater ROW with no id reads nothing (the row is the factory\'s, not an inference here)', null, bws_read_field( 'name', inst( array( 'name' => 'Ada' ) ), false ) );

// An explicit id is NOT gated here: it arrives from a caller that resolved it through
// bws_run_traversal, which applied the gate.
assert_same( 'C8.6 an explicit post id is read, and the loop item is ignored', 'post5:name', bws_read_field( 'name', inst( new WP_Post( 6 ) ), 5 ) );

// ── C8.7 the CENSUS ───────────────────────────────────────────────────────────
// `item_post_id` is the UNGATED identity, and a consumer that reads it and then reads
// meta off it without gating is how #122 was made. Prose cannot fail a suite, so the
// consumer set is measured rather than stated in a comment.
//
// DEFAULT-IN, following gb-output-boundary-test.php §B6: every .php in the repo is
// scanned unless its directory is skipped, so a new consumer ANYWHERE fails this row by
// name. Scoping the scan to includes/ was the first spelling and it was already blind —
// tools/debug/bws-ctx-probe.php reads the key today and went unseen.
//
// A WRITE IS NOT A CONSUMER. bws_get_loop_item_context() assigns the key it publishes;
// counting that would make the owner look like a client of itself, and it was miscounted
// exactly that way before this comment existed.
//
// The two that may hold one, and why each is allowed:
//   traversal-pipeline.php 2 — bws_resolve_base_source(), the factory route, gated one
//                              layer down by bws_run_traversal.
//   bws-ctx-probe.php      1 — a debug probe that REPORTS the identity and never reads a
//                              field off it. The ungated identity is what it wants.
// A THIRD ENTRY, or a rising count in either, is a site to go and look at: gated, or a
// reporter like the probe, or the defect.
$census_skip   = array( 'vendor', 'node_modules', 'libs', '.git' );
$census_exempt = array( 'tools/test/loop-item-classify-test.php' );   // reads the key to ASSERT its contract.
$census_root   = dirname( __DIR__, 2 );
$census        = array();
$census_files  = 0;
$census_walk   = new RecursiveIteratorIterator(
	new RecursiveCallbackFilterIterator(
		new RecursiveDirectoryIterator( $census_root, FilesystemIterator::SKIP_DOTS ),
		static function ( $current ) use ( $census_skip ) {
			return ! ( $current->isDir() && in_array( $current->getFilename(), $census_skip, true ) );
		}
	)
);
foreach ( $census_walk as $file ) {
	if ( ! $file->isFile() || 'php' !== strtolower( $file->getExtension() ) ) {
		continue;
	}
	$census_files++;
	$rel = strtr( substr( $file->getPathname(), strlen( $census_root ) + 1 ), DIRECTORY_SEPARATOR, '/' );
	if ( in_array( $rel, $census_exempt, true ) ) {
		continue;
	}
	foreach ( preg_split( '~\R~', (string) file_get_contents( $file->getPathname() ) ) as $line ) {
		$trimmed = ltrim( $line );
		if ( '' === $trimmed || '*' === $trimmed[0] || 0 === strpos( $trimmed, '//' ) || 0 === strpos( $trimmed, '/*' ) ) {
			continue;   // a docblock or comment mention is not a consumer.
		}
		// BOTH quote styles. The repo writes single throughout, so a double-quoted
		// subscript is exactly the shape that would slip past a census nobody thought
		// to widen — and the point of a census is to catch what nobody thought of.
		if ( ! preg_match( '/\[\s*["\']item_post_id["\']\s*\]/', $line ) ) {
			continue;
		}
		if ( preg_match( '/\[\s*["\']item_post_id["\']\s*\]\s*=[^=]/', $line ) ) {
			continue;   // the owner PUBLISHING the key, not a client reading it.
		}
		$census[ basename( $rel ) ] = ( $census[ basename( $rel ) ] ?? 0 ) + 1;
	}
}
ksort( $census );

// NON-VACUITY FIRST. A scan that reached nothing, or a pattern that stopped matching,
// reports a clean tree — the one failure mode a "found exactly these" assertion cannot
// tell apart from success.
assert_same( 'C8.7a NON-VACUITY - the scan reached the plugin source', true, $census_files > 20 );
assert_same( 'C8.7b NON-VACUITY - the pattern still matches real code (the factory is found)', true, isset( $census['traversal-pipeline.php'] ) );
foreach ( $census_exempt as $census_path ) {
	// An exemption for a file that no longer exists is a hole nobody can see: the reason
	// it was excused is gone and the row would excuse whatever next takes that path.
	assert_same( "C8.7c the exemption `{$census_path}` still names a real file", true, is_file( $census_root . '/' . $census_path ) );
}
assert_same(
	'C8.7 CENSUS - every file that READS item_post_id, tree-wide; a third is one nobody has reviewed',
	'bws-ctx-probe.php=1, traversal-pipeline.php=2',
	implode( ', ', array_map( static fn( $f, $n ) => "{$f}={$n}", array_keys( $census ), $census ) )
);

echo "\n=== C9 - the object-shaped item that NAMES A POST (FW-100) ===\n";

// The arm recognizes a SHAPE, never a vendor: an object carrying an `id` and a `slug`
// the named post's `post_name` AGREES with, with a `permalink` (when present) that does
// not contradict the post's own. A WooCommerce product item is one instance of that
// shape and no row below says so — every record here is hand-built, and the rows would
// read the same if the producer that motivated them never existed.
//
// WHAT EACH REFUSAL IS FOR. C9.2 holds the rule at "agreeing" rather than "carrying" on
// the slug side: without C9.4 the arm would be `id` + any slug, which is the bare-integer
// hole restated with a decoration. C9.5/C9.6 are the collision the permalink veto exists
// for — a post and a term may share both a number and a slug, and only the URL separates
// them. The axis is bws_classify_loop_item()'s PHPDoc; these rows hold it.

assert_same( 'C9.1 id + AGREEING slug -> POST, carrying the id the item named', 'post:5', classify( (object) array( 'id' => 5, 'slug' => 'sample-post' ) ) );
assert_same( 'C9.2 id with NO slug -> UNKNOWN (a lone id names nothing)', 'unknown:0', classify( (object) array( 'id' => 5 ) ) );
assert_same( 'C9.3 id naming a post that is not there -> UNKNOWN', 'unknown:0', classify( (object) array( 'id' => 999, 'slug' => 'sample-post' ) ) );
assert_same( 'C9.4 id + DISAGREEING slug -> UNKNOWN (the load-bearing one: agreeing, not merely present)', 'unknown:0', classify( (object) array( 'id' => 5, 'slug' => 'some-other-post' ) ) );
assert_same( 'C9.5 CONTROL: an agreeing permalink is no obstacle', 'post:5', classify( (object) array( 'id' => 5, 'slug' => 'sample-post', 'permalink' => 'https://example.test/sample-post/' ) ) );
assert_same( 'C9.6 a CONTRADICTING permalink vetoes an otherwise agreeing pair', 'unknown:0', classify( (object) array( 'id' => 5, 'slug' => 'sample-post', 'permalink' => 'https://example.test/category/sample-post/' ) ) );
assert_same( 'C9.7 scheme and trailing slash are normalized away, so neither is a false veto', 'post:5', classify( (object) array( 'id' => 5, 'slug' => 'sample-post', 'permalink' => 'http://example.test/sample-post' ) ) );

// ABSENCE IS NOT CONTRADICTION. A producer that does not compute URLs is not thereby
// suspect; requiring the key would narrow the arm back onto one vendor's record shape by
// accident, which is the alternative this was chosen over.
assert_same( 'C9.8 an EMPTY permalink is an absence, not a contradiction', 'post:5', classify( (object) array( 'id' => 5, 'slug' => 'sample-post', 'permalink' => '' ) ) );

// ORDER. The arm runs LAST because its evidence is the weakest of the three: `id` is a
// key whose name states nothing, where `term_id` states its own kind. Swapping it ahead
// of either existing arm flips these two rows, which is what makes the position
// behavior rather than layout.
$user_and_post = (object) array( 'ID' => 2, 'user_login' => 'fixture-author', 'id' => 2, 'slug' => 'news' );
assert_same( 'C9.9 a record satisfying the USER arm AND this one still answers USER', 'user:2', classify( $user_and_post ) );
$term_and_post = (object) array( 'term_id' => 7, 'taxonomy' => 'department', 'id' => 5, 'slug' => 'sample-post' );
assert_same( 'C9.10 a record satisfying the TERM arm AND this one still answers TERM', 'term:7', classify( $term_and_post ) );

// THE PERMANENT REFUSAL. Every other empty outcome in this family is the regression
// being fixed; this one must stay empty forever. It is a statement about the
// recognizer's MINIMUM INPUT, not about any producer's branch — the motivating instance
// (the co-resident extension's no-items render, which hands over an empty object beside
// a zero post id) is why it was written down and is not what it tests. It is also the
// shape that catches a later widening toward reading bare context `postId`: on the
// product ITEM path that key holds the real product id and such a widening would pass
// unnoticed, while here it holds zero.
assert_same( 'C9.11 an object carrying NO properties at all -> UNKNOWN, permanently', 'unknown:0', classify( new stdClass() ) );

// A foreign record may hold anything under a key we read, and the two keys answer that
// DIFFERENTLY on purpose. A malformed SLUG is a failed claim — the item said what it is
// and the claim is unreadable, so there is nothing left to agree with. A malformed
// PERMALINK is a claim never made: the veto exists to catch a permalink that CONTRADICTS,
// and a value that cannot be compared contradicts nothing. Both rows pin the asymmetry
// rather than each half alone, because either one read by itself looks arbitrary.
assert_same( 'C9.11b a non-string slug is refused, not cast', 'unknown:0', classify( (object) array( 'id' => 5, 'slug' => array( 'sample-post' ) ) ) );
assert_same( 'C9.11c a non-string permalink is an ABSENCE, not a contradiction - it vetoes nothing', 'post:5', classify( (object) array( 'id' => 5, 'slug' => 'sample-post', 'permalink' => array( 'x' ) ) ) );

// The shape reader answers directly too, the way §C5.3 pins the term side: a caller
// asking it can rely on 0 meaning "not this shape", not on the classifier's wrapping.
assert_same( 'C9.12 the reader itself answers 0 on a disagreeing slug', 0, bws_loop_item_post_id( (object) array( 'id' => 5, 'slug' => 'some-other-post' ) ) );
assert_same( 'C9.13 the reader itself answers the id on an agreeing one', 5, bws_loop_item_post_id( (object) array( 'id' => 5, 'slug' => 'sample-post' ) ) );

// A recognized product item is a post like any other: with no id, the field read
// answers nothing from it (§C8); the factory hands its id on explicitly.
assert_same( 'C9.15 a recognized object-shaped post item with no id reads nothing', null, bws_read_field( 'name', inst( (object) array( 'id' => 5, 'slug' => 'sample-post' ) ), false ) );

echo "\n=== C10 - a site read is the seam's site arm; bws_read_field() has no site branch ===\n";

// A site datetime reads its value through bws_read_resolved_source() (the seam's site arm
// = bws_site_read_option()), so no ambient entity is ever consulted for it. The 'option'
// sentinel is not a post id, so bws_read_field() reads nothing for it (C10.5).
$site = array( 'kind' => 'site' );
assert_same( 'C10.1 no loop - the site option is read through the seam', 'option:founded', bws_read_resolved_source( $site, 'founded', inst( null ) ) );
assert_same( 'C10.2 inside a post loop - still the option, not the loop post', 'option:founded', bws_read_resolved_source( $site, 'founded', inst( new WP_Post( 5 ) ) ) );
assert_same( 'C10.3 inside a repeater row - still the option, not the row', 'option:founded', bws_read_resolved_source( $site, 'founded', inst( array( 'founded' => 'row value' ) ) ) );
assert_same( 'C10.4 the allowlist refuses', '', bws_read_resolved_source( $site, 'secret', inst( new WP_Post( 5 ) ) ) );
assert_same( 'C10.5 bws_read_field() has no site branch - the sentinel is not served', null, bws_read_field( 'founded', inst( null ), 'option' ) );

// The per-user REST gate, the second of the site read's two gates. bws_site_option_withheld_from_user()
// is the real function; it reads REST_REQUEST, which cannot be undefined again, so this row
// runs LAST. `withheld` is the key the stubbed GB answer refuses for this user.
define( 'REST_REQUEST', true );
if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $cap ) {
		return true;
	}
}
if ( ! function_exists( 'bws_gb_option_allowed_for_current_user' ) ) {
	function bws_gb_option_allowed_for_current_user( string $key ): bool {
		return 'withheld' !== $key;
	}
}
assert_same( 'C10.6 the per-user REST gate withholds', '', bws_read_resolved_source( $site, 'withheld', inst( new WP_Post( 5 ) ) ) );
assert_same( 'C10.6b CONTROL - the same REST render reads a key the user may see', 'option:founded', bws_read_resolved_source( $site, 'founded', inst( new WP_Post( 5 ) ) ) );

// ── C11: core's Terms Query and Query Loop rows (#223, #224) ──────────────────────────
// Core passes a row's entity as `termId`/`taxonomy` or `postId`, not as a loop item. A
// nested row holds BOTH, so which template is rendering decides, and the wrapper around
// each template's render callback is what records it.
//
// WHAT TURNS THESE RED. Removing the bws_core_loop_row() call from
// bws_get_loop_item_context(): C11.1-4, .6-8, and .11. C11.5, .9, and .10 guard against
// claiming too much (row before loop item, context keys with no template, any block
// wrapped). C11.12: dropping the wrapper's `finally`.
echo "\n=== C11 - core loop templates: the innermost row is the one read ===\n";

$GLOBALS['stub_the_id'] = 2;
if ( ! function_exists( 'get_the_ID' ) ) {
	function get_the_ID() {
		return $GLOBALS['stub_the_id'];
	}
}
require_once dirname( __DIR__, 2 ) . '/includes/helpers/enclosing-loops.php';

/** Render `$context` inside the given core templates (outermost first); 'kind:id', or 'no loop'. */
function in_templates( array $names, array $context ): string {
	$instance          = new stdClass();
	$instance->context = $context;
	$render            = static function () use ( $instance ) {
		$c = bws_get_loop_item_context( $instance );
		return $c['in_loop'] ? $c['item_kind'] . ':' . $c['item_id'] : 'no loop';
	};
	foreach ( array_reverse( $names ) as $name ) {
		$args   = bws_core_loop_template_args( array( 'render_callback' => $render ), $name );
		$render = $args['render_callback'];
	}
	return (string) $render( array(), '', null );
}

$term_row = array( 'termId' => 7, 'taxonomy' => 'department' );
$both     = $term_row + array( 'postId' => 2 );   // 2 = the outer post row's id (get_the_ID()).

assert_same( 'C11.1 a term row reads the row term', 'term:7', in_templates( array( 'core/term-template' ), $term_row ) );
assert_same( 'C11.2 a post row reads the row post', 'post:5', in_templates( array( 'core/post-template' ), array( 'postId' => 5 ) ) );
assert_same( 'C11.3 post loop > terms query: the term', 'term:7', in_templates( array( 'core/post-template', 'core/term-template' ), $both ) );
assert_same( 'C11.4 terms query > post loop: the post, same context keys', 'post:2', in_templates( array( 'core/term-template', 'core/post-template' ), $both ) );
assert_same( 'C11.5 a GB loop item still comes first', 'post:5', in_templates( array( 'core/term-template' ), $term_row + array( 'generateblocks/loopItem' => 5 ) ) );
assert_same( 'C11.6 a term under the wrong taxonomy is unreadable, never the page', 'unknown:0', in_templates( array( 'core/term-template' ), array( 'termId' => 7, 'taxonomy' => 'category' ) ) );
assert_same( 'C11.7 a term row with no termId is unreadable', 'unknown:0', in_templates( array( 'core/term-template' ), array() ) );
assert_same( 'C11.8 a post row naming a post that is gone is unreadable', 'unknown:0', in_templates( array( 'core/post-template' ), array( 'postId' => 999 ) ) );
assert_same( 'C11.9 outside a template the same keys are no loop (Featured Category, a page\'s postId)', 'no loop', in_templates( array(), $both ) );
assert_same( 'C11.10 another block is not a loop template', 'no loop', in_templates( array( 'core/group' ), $term_row ) );
assert_same( 'C11.11 another plugin\'s post loop inside a term row reads its post, not the term', 'post:5', in_templates( array( 'core/term-template' ), $term_row + array( 'postId' => 5 ) ) );

$boom = bws_core_loop_template_args(
	array( 'render_callback' => static function () { throw new RuntimeException( 'x' ); } ),
	'core/term-template'
);
try {
	$boom['render_callback']( array(), '', null );
} catch ( RuntimeException $e ) {
	$boom = null;
}
assert_same( 'C11.12 a template that throws still leaves the record', 'no loop', in_templates( array(), $term_row ) );

echo "\n";
echo $failures
	? "FAILED - {$failures} of {$count} assertions\n"
	: "PASSED - {$count} assertions\n";
exit( $failures ? 1 : 0 );
