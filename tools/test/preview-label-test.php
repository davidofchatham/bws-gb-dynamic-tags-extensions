<?php
/**
 * Standalone unit harness for the editor preview-label builders in
 * includes/helpers/preview-helpers.php.
 *
 * No WordPress required — the label assembly is pure string logic. The only WP
 * symbols the covered paths touch are esc_html(), get_taxonomy(), and
 * apply_filters(), all shimmed below with deterministic stubs.
 *
 * SCOPE — deterministic label assembly only:
 *   bws_try_preview_template_label()      (template-name labels)
 *   bws_try_preview_field_part()          (mode-value / quoted-key field parts)
 *   bws_try_preview_source_part()         (source segments off a slot's chain wire)
 *   bws_wrap_preview_label_with_link()    (link annotation + <a> wrap)
 *   bws_build_preview_label()             (base tags)
 *   bws_build_try_preview_label()         (try_ slot chains)
 *
 * DATETIME — the live-clock sample (wp_date()/DateTime('now')/bws_format_date_range()) is
 * not asserted, so the datetime cases mask it (`like “…”`) and pin the rest of the label:
 * prefix, mode, source, fallback and the read-grammar warnings. The sample's own
 * formatting is the datetime format harness's.
 *
 * Run:
 *   php tools/test/preview-label-test.php
 *
 * Exit 0 = all pass, 1 = any failure.
 *
 * @package BWS_Dynamic_Tags
 */

error_reporting( E_ALL & ~E_DEPRECATED );

// preview-helpers.php top-level is ABSPATH-guarded and makes no WP calls at parse,
// so a bare define + the three runtime shims below are all it needs.
define( 'ABSPATH', __DIR__ );

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
}

// apply_filters: identity passthrough, the production default behavior.
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value ) { return $value; }
}

// get_taxonomy: return a stub object whose labels->singular_name is a Title-cased
// version of the slug ('event_category' → 'Event Category'). Returns false for the
// sentinel '__unknown__' so the "tax not registered → fall back to raw slug" branch
// is exercised.
if ( ! function_exists( 'get_taxonomy' ) ) {
	function get_taxonomy( $slug ) {
		if ( '__unknown__' === $slug ) {
			return false;
		}
		$singular = ucwords( str_replace( [ '_', '-' ], ' ', (string) $slug ) );
		return (object) [ 'labels' => (object) [ 'singular_name' => $singular ] ];
	}
}

// sanitize_key: the chain read normalises a `terms` step's slug exactly as the retired
// flat assembler did. Lower-cased alphanumerics/underscore/dash, matching WP.
if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ); }
}
// wp_validate_boolean shim — bws_flag_is_on() (slot-fold.php), which the link wrap calls
// for `newTab`, delegates to it.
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

// get_term + is_wp_error: bws_build_preview_label() injects the real `get_term` as its
// entity resolver (D20, FW-39) for a PINNED `term,<ID>` root — this is the one path in
// this harness's scope that calls a live WordPress function by name rather than reading
// it through a shim, so it needs one. Deterministic: term 34 exists and is named 'News',
// every other id does not.
if ( ! function_exists( 'get_term' ) ) {
	function get_term( $id ) {
		if ( 34 === (int) $id ) {
			return (object) [ 'term_id' => 34, 'name' => 'News' ];
		}
		return null;
	}
}
if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) { return false; }
}
// bws_build_preview_label() injects `bws_get_validated_term` (taxonomy-helpers.php), not
// bare `get_term` — the plugin's one "is this term real" rule, so this file's own segment
// function has no second falsy/WP_Error check to hold. Shimmed the same shape here.
if ( ! function_exists( 'bws_get_validated_term' ) ) {
	function bws_get_validated_term( $id ) {
		if ( ! $id ) { return false; }
		$term = get_term( $id );
		return ( ! $term || is_wp_error( $term ) ) ? false : $term;
	}
}

// get_post: bws_build_preview_label() injects the real `get_post` as its entity resolver
// (D20, FW-39 ticket 03) for a PINNED `post,<ID>` root — bare, per D20's own stated
// default, since `post` has no "is this real" wrapper the way `bws_get_validated_term()`
// is for term (D13: no legacy read path to keep compatible with). Deterministic: post
// 1692 exists and is named 'Hello world!', every other id does not.
if ( ! function_exists( 'get_post' ) ) {
	function get_post( $id ) {
		if ( 1692 === (int) $id ) {
			return (object) [ 'ID' => 1692, 'post_title' => 'Hello world!', 'post_type' => 'post' ];
		}
		// Attachments (the `media` root): 77 is titled, 5 is not; 1692 above is a post, not one.
		if ( 77 === (int) $id ) {
			return (object) [ 'ID' => 77, 'post_title' => 'Team photo', 'post_type' => 'attachment' ];
		}
		if ( 5 === (int) $id ) {
			return (object) [ 'ID' => 5, 'post_title' => '', 'post_type' => 'attachment' ];
		}
		return null;
	}
}

// The image fallback preview names an attachment through the shape reader (FW-197), and
// get_the_title for its title: attachment 77 is "Team photo", every other id is untitled.
require __DIR__ . '/../../includes/helpers/image-helpers.php';
if ( ! function_exists( 'get_the_title' ) ) {
	function get_the_title( $id ) { return 77 === (int) $id ? 'Team photo' : ''; }
}
if ( ! function_exists( 'absint' ) ) {
	function absint( $v ) { return abs( (int) $v ); }
}

// The join preview walks slots through the FOLDED-SLOT seam (FW-56/57) rather than its
// own copy of join's slot walk, so the grammar owner and the canonical order it emits
// through are real dependencies here. Both are pure.
//
// The BASE preview reads its source as a CHAIN (#83) through the same compile seam every
// other consumer takes, so slot-fold-compile.php is a real dependency too: without it the
// builder's function_exists guard degrades to "no source segments at all", which would
// pass a preview with every `from …` clause silently missing.
require __DIR__ . '/../../includes/helpers/serialization-order.php';
require __DIR__ . '/../../includes/helpers/slot-fold.php';
require __DIR__ . '/../../includes/helpers/slot-fold-compile.php';
// BWS_USE_STRIPPED_DEFAULTS + bws_use_stripped_default(): what an absent per-template
// `use` means. The base and join previews read it UNGUARDED (the try_ preview takes the
// walk's config instead, TRY_CFG below), so a missing require fatals here rather
// than quietly rendering every template as having no read axis — which is what a
// function_exists guard did instead, and it cost a real assertion (the content
// default-collapse case) before the guard came out.
require __DIR__ . '/../../includes/helpers/registration-helpers.php';
// bws_join_format_substitute(): the join template preview reads its tokens through the
// grammar render reads them by.
require __DIR__ . '/../../includes/helpers/join-helpers.php';
require __DIR__ . '/../../includes/helpers/preview-helpers.php';
// THE WALK, so the gate-agreement rows drive the real attempt loop against the preview.
// bws_clamp_limit (field-helpers) and the engine's input-kinds (traversal-pipeline) are
// the walk's own dependencies, same as try-slot-loop-test.php's.
require __DIR__ . '/../../includes/helpers/field-helpers.php';
require __DIR__ . '/../../includes/helpers/traversal-pipeline.php';
require __DIR__ . '/../../includes/helpers/try-slot-loop.php';

// Each try_ template's walk config (TRY_CFG), pinned against the live descriptors by
// control-order-test.php §8c.
require __DIR__ . '/lib-try-cfg.php';
// Datetime previews (FW-81): the sample value is a live-clock format, so the cases
// below mask it and pin the label's SHAPE (prefix, mode, source, warning). The two files are
// the grammar owner (bws_datetime_reads / the normalizer) and the range formatter the sample
// calls; their WP surface is a UTC clock and two format options.
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );
if ( ! function_exists( '__' ) ) {
	function __( $s, $d = null ) { return $s; }
}
if ( ! function_exists( 'wp_timezone' ) ) {
	function wp_timezone() { return new DateTimeZone( 'UTC' ); }
}
if ( ! function_exists( 'wp_date' ) ) {
	function wp_date( $format, $timestamp = null ) {
		$dt = new DateTime( '@' . ( null === $timestamp ? time() : $timestamp ) );
		$dt->setTimezone( wp_timezone() );
		return $dt->format( $format );
	}
}
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $name, $default = false ) {
		$map = array( 'date_format' => 'F j, Y', 'time_format' => 'g:i A' );
		return $map[ $name ] ?? $default;
	}
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $s ) { return is_string( $s ) ? trim( $s ) : $s; }
}
require __DIR__ . '/../../includes/helpers/datetime-helpers.php';
require __DIR__ . '/../../includes/tags/datetime-tags.php';


/**
 * The try_ preview, called with the template's real walk config.
 *
 * @param array  $options  Tag options.
 * @param string $template Template key.
 * @return string Preview label.
 */
function try_preview( array $options, string $template ): string {
	return bws_build_try_preview_label( $options, $template, TRY_CFG[ $template ] );
}

$failures = 0;
$count    = 0;

/**
 * Assert a builder's return equals an expected string.
 *
 * @param string $label  Case label.
 * @param string $got    Actual builder return.
 * @param string $expect Expected string.
 */
function check( string $label, string $got, string $expect ): void {
	global $failures, $count;
	$count++;
	if ( $got === $expect ) {
		echo "  ok   {$label}\n";
	} else {
		$failures++;
		echo "  FAIL {$label}\n";
		echo "       expected '{$expect}'\n       got      '{$got}'\n";
	}
}

// ---------------------------------------------------------------------------
echo "template_label — per-template name (text empty; image as-suffix)\n";
check( 'text → empty',        bws_try_preview_template_label( 'text', '' ),         '' );
check( 'content',             bws_try_preview_template_label( 'content', '' ),      'Content' );
check( 'image alt',           bws_try_preview_template_label( 'image', 'alt' ),     'Image Alt Text' );
check( 'image caption',       bws_try_preview_template_label( 'image', 'caption' ), 'Image Caption' );
check( 'title',               bws_try_preview_template_label( 'title', '' ),        'Title' );
check( 'permalink',           bws_try_preview_template_label( 'permalink', '' ),    'Permalink' );

// ---------------------------------------------------------------------------
echo "\nfield_part — mode-values capitalized; user keys single-quoted\n";
check( 'text title mode',     bws_try_preview_field_part( 'text', 'title', '', '' ),    'Title' );
check( 'text key mode',       bws_try_preview_field_part( 'text', 'key', 'sku', '' ),   "'sku'" );
check( 'content excerpt',     bws_try_preview_field_part( 'content', 'excerpt', '', '' ),'Excerpt' );
check( 'content key',         bws_try_preview_field_part( 'content', 'key', 'body', '' ),"'body'" );
check( 'content default',     bws_try_preview_field_part( 'content', 'content', '', '' ),'Content' );
check( 'image featured',      bws_try_preview_field_part( 'image', 'featured', '', '' ), 'Featured' );
check( 'image key',           bws_try_preview_field_part( 'image', 'key', 'hero', '' ),  "'hero'" );
check( 'title',               bws_try_preview_field_part( 'title', '', '', '' ),         'Title' );
check( 'permalink',           bws_try_preview_field_part( 'permalink', '', '', '' ),     'Permalink' );

// ---------------------------------------------------------------------------
echo "\nsource_part — ref quoting, named-current gate, tax hop arrow\n";
// The door takes DEPTH-0 CHAIN WIRE since #104 — what bws_fold_slot_chain_options() emits.
// Every row below states the wire the seam produces for the flat triple it replaced, and
// the expected TEXT is unchanged, which is the property: the hand-off changed shape and the
// author-facing naming did not.
check( 'ambient unnamed → empty',  bws_try_preview_source_part( '', false ), '' );
check( 'ambient named',            bws_try_preview_source_part( '', true ),  'Current' );
check( 'explicit current named',   bws_try_preview_source_part( 'current', true ),  'Current' );
check( 'ref quoted',               bws_try_preview_source_part( 'refs,rel_post', false ), "Ref 'rel_post'" );
check( 'ref + tax hop',            bws_try_preview_source_part( 'refs,rel_post;terms,event_category', false ), "Ref 'rel_post' → Event Category Term" );
check( 'tax hop, current named',   bws_try_preview_source_part( 'terms,event_category', true ),      'Current → Event Category Term' );
check( 'unknown tax → raw slug',   bws_try_preview_source_part( 'refs,r;terms,__unknown__', false ),           "Ref 'r' → __unknown__ Term" );
// The AMBIENT ROOT is restored only where the flat door named it: NEVER in front of a
// leading relationship step, because the entity a `refs` hop starts from is not the source
// the segment describes. `src:ref` was never `current` in the retired triple either.
check( 'a leading ref hop is NOT anchored to Current', bws_try_preview_source_part( 'refs,rel_post', true ), "Ref 'rel_post'" );
// MULTI-STEP, the capability this door exists to describe: one segment per hop, in wire
// order. Inexpressible in the retired triple, so no row could state it.
check( 'two ref hops name both, in order', bws_try_preview_source_part( 'refs,a;refs,b', false ), "Ref 'a' Ref 'b'" );
// Red with the segment's `ucfirst( $ref_kinds[ $at ] )` removed (run 2026-12-21). The `posts` row below
// pins the parser's normalization of a stated `posts` (ticket 01), not this segment code.
check( 'a ref hop that lands on terms says so', bws_try_preview_source_part( 'refs(terms),person', false ), "Ref Terms 'person'" );
check( 'a ref hop that lands on users says so', bws_try_preview_source_part( 'refs(users),reviewer', false ), "Ref Users 'reviewer'" );
check( 'a ref hop stated as posts is named as the default', bws_try_preview_source_part( 'refs(posts),rel_post', false ), "Ref 'rel_post'" );
check( 'a bound rides the wire and is not named', bws_try_preview_source_part( 'refs,a,limit(2);terms,event_category', false ), "Ref 'a' → Event Category Term" );

// ---------------------------------------------------------------------------
// The SHARED namer all three previews read (#102). The cases above run through it by the
// flat-triple door; these state the PARAMETERS directly, because that is where a container
// that wants different text has to express the difference. A call site that grew its own
// literal instead is exactly what this section is here to make fail.
echo "\nsource_segments — the one namer: per-container switches + missing report\n";
$chain_ref  = bws_fold_chain_from_options( [ 'src' => 'ref', 'ref' => 'rel' ] );
$chain_term = bws_fold_chain_from_options( [ 'srcTermIn' => 'event_category' ] );
$chain_site = bws_fold_chain_from_options( [ 'src' => 'site' ] );

check(
	'segments are ordered, not joined',
	implode( '|', bws_preview_source_segments( $chain_ref ) ),
	"Ref 'rel'"
);
// The arrow means "hopped FROM"; a term step that opens the whole label has nothing to
// point back at.
check(
	'term step alone → no arrow',
	implode( ' ', bws_preview_source_segments( $chain_term ) ),
	'Event Category Term'
);
// The namer's `site` switch: on names the root, off names nothing (the table's unavailable-root text turns it off; the slot door does not, #79).
check( 'site root named',        implode( ' ', bws_preview_source_segments( $chain_site ) ),                    'Site' );
check( 'site off → no segment',  implode( ' ', bws_preview_source_segments( $chain_site, [ 'site' => false ] ) ), '' );
// (`roots` is exercised against the real registry in the #83 section below, where one is
// bootstrapped.)
// An argless fanning step is REPORTED, never rendered: the engine answers empty for it, so
// the chain short-circuits. The words are the caller's ('No ref key set' / 'B no ref'),
// so the namer reports the SLUG.
$missing = [];
check(
	'argless refs → reported, not rendered',
	implode( ' ', bws_preview_source_segments( bws_fold_chain_from_options( [ 'src' => 'ref' ] ), [], $missing ) ),
	''
);
check( '…and the slug is the report', implode( ',', array_keys( $missing ) ), 'refs' );
$missing = [];
bws_preview_source_segments( bws_fold_parse_chain( 'refs;terms' ), [], $missing );
check( 'both fanning steps report', implode( ',', array_keys( $missing ) ), 'refs,terms' );
// The ambient entity is named from the TOKEN that spells it, never from a merely absent
// root: a chain LEADING with a step has no root token either, and naming that would anchor
// the hop it makes. This is the one shape the flat door could not produce and chain wire can.
check(
	'a chain leading with a step is not anchored to Current',
	implode( ' ', bws_preview_source_segments( bws_fold_parse_chain( 'refs,rel' ), [ 'named_current' => true ] ) ),
	"Ref 'rel'"
);
// TWO slot shapes read differently for the convergence, in OPPOSITE directions, and both
// are the preview following what renders rather than describing it independently:
//
//   - a FLAT `src:site` + `srcTermIn` previews only `Site` (no term step; #102, #79).
//     bws_fold_chain_from_options() refuses to append the legacy term step to a site root,
//     every arm has always let the site read win, and §F9b.5 closed the last container
//     where it did not.
//   - the same pair spelled as CHAIN WIRE (`site;terms,x` — what bws_fold_from_flat() maps
//     that legacy pair to, so it is also what a migrated slot holds) previews the term step
//     (#104), because the chain SAYS the term step and the identically-spelled base tag
//     resolves it too (to empty: a term step needs a post input). Wire means what it says
//     (ADR 0004), and a slot's source is a base tag's source ([I16]).
//
// Hand-edit-only wire either way (`srcTermIn` registers `show_if src: not:site`).
check(
	'slot chain site;terms names the term step, as it is resolved',
	bws_try_preview_source_part( 'site;terms,event_category', true ),
	'Site → Event Category Term'
);
// The slot door names a flat site source, with no term step beside it (#79).
check( 'slot door names a site source', bws_try_preview_source_part( 'site', true ), 'Site' );

// ---------------------------------------------------------------------------
echo "\nwrap_link — annotation injection + <a> wrap, gated on linkTo\n";
check( 'empty in → empty out',  bws_wrap_preview_label_with_link( '', [ 'linkTo' => 'permalink' ] ), '' );
check( 'linkTo none → no wrap', bws_wrap_preview_label_with_link( '[Title]', [ 'linkTo' => 'none' ] ), '[Title]' );
check( 'linkTo missing → no wrap', bws_wrap_preview_label_with_link( '[Title]', [] ), '[Title]' );
check(
	'linkTo permalink',
	bws_wrap_preview_label_with_link( '[Title]', [ 'linkTo' => 'permalink' ] ),
	'<a href="#">[Title (link: permalink)]</a>'
);
check(
	'linkTo key w/ key',
	bws_wrap_preview_label_with_link( '[Title]', [ 'linkTo' => 'key', 'linkKey' => 'url_meta' ] ),
	'<a href="#">[Title (link: \'url_meta\')]</a>'
);
check(
	'linkTo key no key',
	bws_wrap_preview_label_with_link( '[Title]', [ 'linkTo' => 'key' ] ),
	'<a href="#">[Title (link: key)]</a>'
);
check(
	'newTab adds target/rel',
	bws_wrap_preview_label_with_link( '[Title]', [ 'linkTo' => 'permalink', 'newTab' => true ] ),
	'<a href="#" target="_blank" rel="noopener noreferrer">[Title (link: permalink)]</a>'
);

// ---------------------------------------------------------------------------
echo "\nbuild_preview_label — base tags (non-datetime)\n";
// Text base, current source, key set → bare quoted key, no 'from' segment.
check(
	'text current key',
	bws_build_preview_label( [ 'key' => 'sku' ], 'text' ),
	"['sku']"
);
// Text title mode, no key needed.
check(
	'text title mode',
	bws_build_preview_label( [ 'use' => 'title' ], 'text' ),
	'[Title]'
);
// Text fixed read (FW-141): the author's text in curly quotes, no missing-key warning.
check(
	'text fixed read',
	bws_build_preview_label( [ 'fixed' => 'Varsity' ], 'text' ),
	'[“Varsity”]'
);
check(
	'text fixed read over a source',
	bws_build_preview_label( [ 'src' => 'ref', 'ref' => 'rel', 'fixed' => 'Read more' ], 'text' ),
	"[“Read more” from Ref 'rel']"
);
check(
	'text fixed read with no text yet → warns',
	bws_build_preview_label( [ 'use' => 'fixed' ], 'text' ),
	'[⚠ Fixed text not entered]'
);
check(
	'text fixed read, no text, plus a missing ref → both clauses',
	bws_build_preview_label( [ 'src' => 'ref', 'use' => 'fixed' ], 'text' ),
	'[⚠ No ref key set; fixed text not entered]'
);
// Email / phone fixed read (FW-141 04): the typed value after the tag label, and its own
// warning clause when nothing is typed. A keyed read with no key still warns as before.
check( 'email fixed read', bws_build_preview_label( [ 'fixed' => 'info@example.com' ], 'email' ), '[Email: “info@example.com”]' );
check( 'phone fixed read', bws_build_preview_label( [ 'fixed' => '555-0100' ], 'phone' ), '[Phone: “555-0100”]' );
check( 'email fixed read over a source', bws_build_preview_label( [ 'src' => 'ref', 'ref' => 'rel', 'fixed' => 'a@b.co' ], 'email' ), "[Email: “a@b.co” from Ref 'rel']" );
check( 'email fixed read with no text yet → warns', bws_build_preview_label( [ 'use' => 'fixed' ], 'email' ), '[⚠ Fixed email not entered]' );
check( 'phone fixed read with no number yet → warns', bws_build_preview_label( [ 'use' => 'fixed' ], 'phone' ), '[⚠ Fixed phone number not entered]' );
check( 'email keyed read with no key still warns', bws_build_preview_label( [], 'email' ), '[⚠ No field key set]' );
check( 'phone fixed read carries the fallback', bws_build_preview_label( [ 'fixed' => '555-0100', 'fallback' => '555-0000' ], 'phone' ), '[Phone: “555-0100” (fallback: “555-0000”)]' );
// Content default (use defaults to 'content') → bare 'Content'.
check(
	'content default',
	bws_build_preview_label( [], 'content' ),
	'[Content]'
);
// Content key mode.
check(
	'content key mode',
	bws_build_preview_label( [ 'use' => 'key', 'key' => 'body' ], 'content' ),
	"[Content: 'body']"
);
// FW-142: a key alone IMPLIES the keyed read — same preview as the explicit use:key.
check(
	'content key mode, implied by key alone',
	bws_build_preview_label( [ 'key' => 'body' ], 'content' ),
	"[Content: 'body']"
);
// An explicit use wins over a stale key; an empty use counts as absent.
check(
	'content explicit use:excerpt ignores a stale key',
	bws_build_preview_label( [ 'use' => 'excerpt', 'key' => 'body' ], 'content' ),
	bws_build_preview_label( [ 'use' => 'excerpt' ], 'content' )
);
check(
	"content use '' + key reads as implied key mode",
	bws_build_preview_label( [ 'use' => '', 'key' => 'body' ], 'content' ),
	"[Content: 'body']"
);
// Ref source appends quoted ref as context.
check(
	'text ref source',
	bws_build_preview_label( [ 'src' => 'ref', 'ref' => 'rel', 'key' => 'sku' ], 'text' ),
	"['sku' from Ref 'rel']"
);
// Base text src:site is VALID — no warning, normal label.
check(
	'text src:site (base) → from Site, no warning',
	bws_build_preview_label( [ 'src' => 'site', 'use' => 'key', 'key' => 'blogdescription' ], 'text' ),
	"['blogdescription' from Site]"
);
// Cross-source base with srcTermIn, no other context → tax segment WITHOUT arrow
// (the '→' prefix is added only when the hop follows another segment; standalone
// current-post→term drops it — see bws_build_preview_label line ~599).
check(
	'text srcTermIn hop (standalone, no arrow)',
	bws_build_preview_label( [ 'key' => 'sku', 'srcTermIn' => 'event_category' ], 'text' ),
	"['sku' from Event Category Term]"
);
// With a ref segment ahead of it, the hop DOES take the arrow.
check(
	'text ref + srcTermIn hop (arrow)',
	bws_build_preview_label( [ 'src' => 'ref', 'ref' => 'rel', 'key' => 'sku', 'srcTermIn' => 'event_category' ], 'text' ),
	"['sku' from Ref 'rel' → Event Category Term]"
);
// The same tag written as CHAIN WIRE previews identically — the whole reason the preview
// reads its source through the compile seam rather than comparing the raw token (#83).
// A chain's root sits INSIDE the value, so a token compare could not have found it.
check(
	'…and its chain-wire twin previews identically',
	bws_build_preview_label( [ 'src' => 'refs,rel;terms,event_category', 'key' => 'sku' ], 'text' ),
	"['sku' from Ref 'rel' → Event Category Term]"
);
// A chain hopping TWICE names both hops. The flat spelling could not express this, so
// there is no legacy twin to compare against — the point is that the preview describes
// the wire rather than the one step the old shape could hold.
check(
	'text: a two-hop chain names both hops',
	bws_build_preview_label( [ 'src' => 'refs,staff;refs,office', 'key' => 'phone' ], 'text' ),
	"['phone' from Ref 'staff' Ref 'office']"
);
// An ARGLESS step renders nothing at all (the engine short-circuits), so the preview
// reports the missing thing rather than describing a source that cannot resolve.
check(
	'text: an argless chain term step warns, like its flat sibling',
	bws_build_preview_label( [ 'src' => 'terms', 'key' => 'sku' ], 'text' ),
	'[⚠ No taxonomy set]'
);
// Email/phone key-required warning.
check(
	'email no key → warn',
	bws_build_preview_label( [], 'email' ),
	'[⚠ No field key set]'
);
check(
	'email w/ key',
	bws_build_preview_label( [ 'key' => 'work_email' ], 'email' ),
	"[Email: 'work_email']"
);
check(
	'phone w/ key',
	bws_build_preview_label( [ 'key' => 'mobile' ], 'phone' ),
	"[Phone: 'mobile']"
);
// Base email src:site → 'from Site' context segment (#37 preview parity).
check(
	'email src:site (base) → from Site',
	bws_build_preview_label( [ 'src' => 'site', 'key' => 'org_email' ], 'email' ),
	"[Email: 'org_email' from Site]"
);

// ── A tag rooted at a REGISTERED SOURCE (#83) ────────────────────────────────────────
//
// This is the WHOLE editor experience for such a tag, not a nicety: a source that resolves
// from request context cannot resolve in the editor, so the tag previews rather than
// renders every time, so the label comes off the registry.
require_once __DIR__ . '/lib-source-registry.php';
\BWS\DynamicTags\SourceRegistry::register_source( new BWS_Test_Offered_Source() );
\BWS\DynamicTags\SourceRegistry::register_source( new BWS_Test_Unoffered_Source() );

check(
	'text rooted at a registered source → named by its REGISTERED LABEL, not its token',
	bws_build_preview_label( [ 'src' => 'testroot', 'use' => 'key', 'key' => 'sku' ], 'text' ),
	"['sku' from Test Root]"
);
// The `roots` switch on the shared namer (#102): a SLOT turns it off, because a slot's
// source cannot be a registered root yet (FW-71) and naming one would print a segment for
// wire no slot can hold. Asserted here rather than beside the other switches because it is
// the only one that needs a registry.
check(
	'roots on → the registered label is a segment',
	implode( ' ', bws_preview_source_segments( bws_fold_chain_from_options( [ 'src' => 'testroot' ] ) ) ),
	'Test Root'
);
check(
	'roots off → no segment (the slot walks\' setting)',
	implode( ' ', bws_preview_source_segments( bws_fold_chain_from_options( [ 'src' => 'testroot' ] ), [ 'roots' => false ] ) ),
	''
);
// …and the SLOT door the two multislot walks actually call is what sets it, so a slot rooted
// at a registered source stays silent rather than growing a segment its container cannot
// resolve.
check(
	'…and the slot door sets it that way',
	bws_try_preview_source_part( 'testroot', true ),
	''
);
// A rooted CHAIN names the root and then its steps, in wire order.
check(
	'…and a rooted chain names the root, then each step',
	bws_build_preview_label( [ 'src' => 'testroot;refs,office', 'use' => 'key', 'key' => 'phone' ], 'text' ),
	"['phone' from Test Root Ref 'office']"
);
// OFFERED is irrelevant to the preview: the tag is STORED, so the preview describes what
// it says. A source an integrator stopped offering still renders, so it must still read.
check(
	'a source that never opted in still previews by label (offering ≠ describing)',
	bws_build_preview_label( [ 'src' => 'quietsource', 'key' => 'org_email' ], 'email' ),
	"[Email: 'org_email' from Quiet Source]"
);
// An UNREGISTERED token is FLAGGED (#105). It used to add no segment and nothing else, so
// `{{text src:nosuchsource|key:sku}}` previewed exactly like a bare `{{text key:sku}}` and
// rendered empty — the likeliest hand-authored fault, and wholly invisible.
check(
	'an unregistered token is flagged, not silently unnamed',
	bws_build_preview_label( [ 'src' => 'nosuchsource', 'use' => 'key', 'key' => 'sku' ], 'text' ),
	"[⚠ Unknown source 'nosuchsource']"
);
// `term` LEFT THE "internal registry key" ROW in 1.20.0 (FW-39 ticket 02), and `post`
// leaves it too in ticket 03: both are still the internal spelling of the ambient entity
// when BARE, but both now ALSO declare a pinning argument, and a bare `term`/`post` is
// that declaration UNFILLED — D8 says a half-configured pin must look broken, not silent.
// See the "pinned entity roots" section below for those rows. The "internal key" list this
// file used to check here (bare tokens that name nothing and never flag) is EMPTY now —
// every internal registry key that could be pinned has been, so this file has nothing
// left to check under that heading, only that both remain registered so neither section's
// assertions are vacuous.
\BWS\DynamicTags\SourceRegistry::init();
check(
	'`post` is registered, so the "pinned entity roots" section below is not vacuous',
	null !== \BWS\DynamicTags\SourceRegistry::get_source( 'post' ),
	true
);
check(
	'…and `term` too',
	null !== \BWS\DynamicTags\SourceRegistry::get_source( 'term' ),
	true
);
// The four RETIRED traversal-substitute tokens get their OWN sentence, not "unknown": they
// ARE registered (the registry keeps its dead by policy), so "unknown" would be false — and
// this is the one warning here with a NAMED REPAIR, since the converter rewrites the token.
foreach ( [ 'related_post', 'second_related_post', 'post_term_related_post', 'term_related_post' ] as $retired_key ) {
	check(
		"a RETIRED registry key names its repair: `{$retired_key}`",
		bws_build_preview_label( [ 'src' => $retired_key, 'use' => 'key', 'key' => 'sku' ], 'text' ),
		"[⚠ Source '{$retired_key}' is no longer supported — run the Tag Converter]"
	);
	check(
		"…and it IS registered, so 'unknown' would have been a false statement: `{$retired_key}`",
		null !== \BWS\DynamicTags\SourceRegistry::get_source( $retired_key ),
		true
	);
}
// A registered but UNOFFERED root still renders, so it must not flag — offering is not
// resolving, and gating this on is_selectable_root() is the named trap. (`quietsource`
// above is that source; this pins the NEGATIVE explicitly, since a passing happy-path row
// would read the same either way.)
check(
	'a registered-but-unoffered root does NOT flag',
	bws_build_preview_label( [ 'src' => 'quietsource', 'use' => 'key', 'key' => 'sku' ], 'text' ),
	"['sku' from Quiet Source]"
);
// {{call}} INERT config-describing preview (VC-inert) — never executes the fn.
check(
	'call no fn → warn',
	bws_build_preview_label( [], 'call' ),
	'[⚠ No function set]'
);
check(
	'call w/ fn',
	bws_build_preview_label( [ 'fn' => 'bws_get_game_result' ], 'call' ),
	'[Function: bws_get_game_result]'
);
check(
	'call w/ fn + arg',
	bws_build_preview_label( [ 'fn' => 'get_game_date_for_display', 'arg' => 'short' ], 'call' ),
	'[Function: get_game_date_for_display (short)]'
);
check(
	'call w/ fn from ref source',
	bws_build_preview_label( [ 'src' => 'ref', 'ref' => 'games', 'fn' => 'bws_get_game_result' ], 'call' ),
	"[Function: bws_get_game_result from Ref 'games']"
);
// Missing-required warnings (text needs key unless title mode).
check(
	'text no key → warn',
	bws_build_preview_label( [], 'text' ),
	'[⚠ No meta key set]'
);
// ref source missing ref + missing key → two-item warning.
check(
	'two missing → "or"',
	bws_build_preview_label( [ 'src' => 'ref' ], 'text' ),
	'[⚠ No ref key or meta key set]'
);
// Fallback annotation appended inside brackets.
check(
	'fallback annotation',
	bws_build_preview_label( [ 'key' => 'sku', 'fallback' => 'N/A' ], 'text' ),
	"['sku' (fallback: “N/A”)]"
);
// Image non-attribute mode (no as) → excluded, empty string.
check(
	'image no-as → excluded',
	bws_build_preview_label( [ 'key' => 'hero' ], 'image' ),
	''
);
// Image alt mode → label.
check(
	'image alt featured',
	bws_build_preview_label( [ 'use' => 'featured', 'as' => 'alt' ], 'image' ),
	'[Image Alt Text: Featured]'
);
// Image title mode: text like alt/caption, so it previews. url, id and any unrecognized mode
// (which renders as a URL) stay excluded.
check( 'image title featured',      bws_build_preview_label( [ 'use' => 'featured', 'as' => 'title' ], 'image' ),       '[Image Title: Featured]' );
check( 'image title keyed',         bws_build_preview_label( [ 'key' => 'hero', 'as' => 'title' ], 'image' ),           "[Image Title: 'hero']" );
check( 'image title + size arg',    bws_build_preview_label( [ 'use' => 'featured', 'as' => 'title,medium' ], 'image' ), '[Image Title: Featured]' );
check( 'image title media root',    bws_build_preview_label( [ 'src' => 'media,77', 'as' => 'title' ], 'image' ),       '[Image Title from Media: Team photo]' );
check( 'image title try_image',     try_preview( [ 'A' => 'use(featured)', 'as' => 'title' ], 'image' ),                '[Try Image Title: Featured]' );
check( 'try_image title keyed',     try_preview( [ 'A' => "key(hero)", 'as' => 'title' ], 'image' ),                    "[Try Image Title: 'hero']" );
check( 'try_image title media root', try_preview( [ 'A' => 'src(media,77)', 'as' => 'title' ], 'image' ),              '[Try Image Title]' );
check( 'image as:url excluded',    bws_build_preview_label( [ 'use' => 'featured', 'as' => 'url' ], 'image' ),         '' );
check( 'image as:id excluded',      bws_build_preview_label( [ 'use' => 'featured', 'as' => 'id' ], 'image' ),          '' );
check( 'image unknown mode excluded', bws_build_preview_label( [ 'use' => 'featured', 'as' => 'titel' ], 'image' ),     '' );
check( 'try_image unknown mode excluded', try_preview( [ 'A' => 'use(featured)', 'as' => 'titel' ], 'image' ),          '' );
check( 'image title template label', bws_try_preview_template_label( 'image', 'title' ), 'Image Title' );
// Image fallback (FW-197): both stored shapes name the attachment, title else "Media #<ID>";
// a legacy URL stays as typed (no lookup in the preview).
check( 'image fallback media,<ID> → title',   bws_build_preview_label( [ 'use' => 'featured', 'as' => 'alt', 'fallback' => 'media,77' ], 'image' ), '[Image Alt Text: Featured (fallback: “Team photo”)]' );
check( 'image fallback bare id → title',      bws_build_preview_label( [ 'use' => 'featured', 'as' => 'alt', 'fallback' => '77' ], 'image' ),       '[Image Alt Text: Featured (fallback: “Team photo”)]' );
check( 'image fallback untitled → Media #ID', bws_build_preview_label( [ 'use' => 'featured', 'as' => 'alt', 'fallback' => 'media,5' ], 'image' ),  '[Image Alt Text: Featured (fallback: “Media #5”)]' );
check( 'image fallback URL stays raw',        bws_build_preview_label( [ 'use' => 'featured', 'as' => 'alt', 'fallback' => 'https://x.test/a.jpg' ], 'image' ), '[Image Alt Text: Featured (fallback: “https://x.test/a.jpg”)]' );
check( 'text fallback "77" is NOT an attachment', bws_build_preview_label( [ 'key' => 'sku', 'fallback' => '77' ], 'text' ), "['sku' (fallback: “77”)]" );
check( 'try_image fallback media,<ID> → title', try_preview( [ 'A' => 'use(featured)', 'as' => 'alt', 'fallback' => 'media,77' ], 'image' ), '[Try Image Alt Text: Featured (fallback: “Team photo”)]' );
// Link wrap composes over the assembled label.
check(
	'text + link wrap',
	bws_build_preview_label( [ 'key' => 'sku', 'linkTo' => 'permalink' ], 'text' ),
	"<a href=\"#\">['sku' (link: permalink)]</a>"
);

// ---------------------------------------------------------------------------
echo "\npinned entity roots — D20 namer (FW-39)\n";

// A PIN that resolves names the ENTITY, not the root's own label — the whole point of
// D20: every other rooted tag previews "from <Source Label>", and a pinned one that did
// the same would read "from Term" for every term on the site regardless of which.
check(
	'pinned term resolves → "Term: <name>"',
	bws_build_preview_label( [ 'src' => 'term,34', 'key' => 'sku' ], 'text' ),
	"['sku' from Term: News]"
);
// A DELETED term's pin is MARKED, not silently blank — the failure an author can see
// least, since a missing pin and an empty field both render nothing.
check(
	'pinned term, deleted → "(not available)"',
	bws_build_preview_label( [ 'src' => 'term,999', 'key' => 'sku' ], 'text' ),
	"['sku' from term 999 (not available)]"
);
// A NON-NUMERIC argument falls back to the wire TOKEN — D10 dropped the designed
// slug-recovery affordance, so this is not reinterpreted as anything else.
check(
	'pinned term, non-numeric argument → falls back to the token',
	bws_build_preview_label( [ 'src' => 'term,abc', 'key' => 'sku' ], 'text' ),
	"['sku' from term abc]"
);
// Steps run OFF a pinned root exactly as they do off any other (D3) — a term step behind
// a term root is nonsensical (no term→term edge) but a relationship step is legal, and
// the preview names both the pin and the hop.
check(
	'a chain runs off a pinned root — the pin names itself, the hop follows',
	bws_build_preview_label( [ 'src' => 'term,34;refs,rel', 'key' => 'sku' ], 'text' ),
	"['sku' from Term: News Ref 'rel']"
);
// A BARE `term` root (no argument) REFUSES at render (D2/D8) — the factory does not
// degrade to the ambient term — and the preview says so rather than staying silent.
// Only hand-edited wire can produce this (nothing in the UI offers bare `term`), but
// [I15] applies to hand-edited wire exactly as it applies to anything else: a
// half-configured pin must look broken, not look right with the wrong values.
check(
	'bare `src:term` (hand-edited only) is flagged INERT — "nothing selected", not silent',
	bws_build_preview_label( [ 'src' => 'term', 'key' => 'sku' ], 'text' ),
	'[⚠ Term: nothing selected]'
);

// The SECOND pinning root (FW-39 ticket 03) — same rules, different kind, D20's own point:
// the entity_resolvers dispatch is what lets a second kind reuse this whole mechanism
// unchanged.
check(
	'pinned post resolves → "Post: <title>"',
	bws_build_preview_label( [ 'src' => 'post,1692', 'key' => 'sku' ], 'text' ),
	"['sku' from Post: Hello world!]"
);
check(
	'pinned post, deleted → "(not available)"',
	bws_build_preview_label( [ 'src' => 'post,999', 'key' => 'sku' ], 'text' ),
	"['sku' from post 999 (not available)]"
);
check(
	'pinned post, non-numeric argument → falls back to the token',
	bws_build_preview_label( [ 'src' => 'post,abc', 'key' => 'sku' ], 'text' ),
	"['sku' from post abc]"
);
check(
	'a chain runs off a pinned post root exactly as off a pinned term root (D3)',
	bws_build_preview_label( [ 'src' => 'post,1692;refs,rel', 'key' => 'sku' ], 'text' ),
	"['sku' from Post: Hello world! Ref 'rel']"
);
check(
	'bare `src:post` (hand-edited only) is flagged INERT — "nothing selected", not silent',
	bws_build_preview_label( [ 'src' => 'post', 'key' => 'sku' ], 'text' ),
	'[⚠ Post: nothing selected]'
);

// The `media` root (FW-197): named as `post,<ID>` is, by the attachment's title; an untitled one
// reads "Media #<ID>". An id that is no attachment resolves nothing, so it reads unavailable.
check( 'media root, titled → "Media: <title>"', bws_build_preview_label( [ 'src' => 'media,77', 'as' => 'alt' ], 'image' ), '[Image Alt Text from Media: Team photo]' );
check( 'media root, untitled → "Media #<ID>"', bws_build_preview_label( [ 'src' => 'media,5', 'as' => 'alt' ], 'image' ), '[Image Alt Text from Media #5]' );
check( 'media root naming a POST → "(not available)"', bws_build_preview_label( [ 'src' => 'media,1692', 'as' => 'alt' ], 'image' ), '[Image Alt Text from media 1692 (not available)]' );
check( 'media root, no such id → "(not available)"', bws_build_preview_label( [ 'src' => 'media,999', 'as' => 'alt' ], 'image' ), '[Image Alt Text from media 999 (not available)]' );
check( 'bare `src:media` is flagged INERT, as bare `post` is', bws_build_preview_label( [ 'src' => 'media', 'as' => 'alt' ], 'image' ), '[⚠ Media: nothing selected]' );
check( 'a try_image slot rooted at media previews with no warning (a slot names no root)', try_preview( [ 'A' => 'src(media,77)', 'as' => 'alt' ], 'image' ), '[Try Image Alt Text]' );
check( 'a media slot carrying `use:key` and no key is NOT warned "no key" (the walk reads the item, not a key)', try_preview( [ 'A' => 'src(media,77);use(key)', 'as' => 'alt' ], 'image' ), '[Try Image Alt Text]' );

// The pure namer, directly, with an INJECTED fake resolver (D20) — the reason the
// production caller supplies `get_term` rather than this function calling it by name.
check(
	'segment: named entity',
	bws_preview_root_entity_segment( 'term', '34', 'Term', static function ( $id ) {
		return 34 === $id ? (object) [ 'name' => 'News' ] : null;
	} ),
	'Term: News'
);
check(
	'segment: missing entity',
	bws_preview_root_entity_segment( 'term', '99', 'Term', static function () { return null; } ),
	'term 99 (not available)'
);
check(
	'segment: no resolver supplied → falls back to the token',
	bws_preview_root_entity_segment( 'term', '34', 'Term', null ),
	'term 34'
);
check(
	'segment: a POST entity is named off `post_title`, not `name` — the SAME namer, no per-kind branch',
	bws_preview_root_entity_segment( 'post', '1692', 'Post', static function ( $id ) {
		return 1692 === $id ? (object) [ 'post_title' => 'Hello world!' ] : null;
	} ),
	'Post: Hello world!'
);
check(
	'segment: an entity with no name falls back to the token, not a blank label',
	bws_preview_root_entity_segment( 'term', '34', 'Term', static function () { return (object) []; } ),
	'term 34'
);

// ---------------------------------------------------------------------------
echo "\nbuild_try_preview_label — slot chains (non-datetime)\n";
// Empty options on text: A is always processed (default-filled), so for text
// the "no slots configured" branch is unreachable — slot 1 with no key (and use!=title)
// trips the missing-key warning first. This asserts that actual fired warning.
check(
	'text empty → A no key warn',
	try_preview( [], 'text' ),
	'[⚠ Try: A no key]'
);
// Single text slot, key set → bare field part (text has no template label).
check(
	'single text slot',
	try_preview( [ 'key' => 'sku' ], 'text' ),
	"[Try 'sku']"
);
// Two slots, same field, varying source → 'from <list>'.
check(
	'2 slots vary source',
	try_preview(
		[ 'key' => 'sku', '2-src' => 'ref', '2-ref' => 'rel' ],
		'text'
	),
	"[Try 'sku' from Current, Ref 'rel']"
);
// Two slots, same source, varying field → field list. NOTE: slot ≥2 with an empty
// `use` discards its `key` (use=same hides the key field), so a key-only override is
// wiped and the slot collapses. The override must carry an explicit `2-use` to count.
check(
	'2 slots vary field',
	try_preview(
		[ 'key' => 'sku', '2-use' => 'key', '2-key' => 'alt_sku' ],
		'text'
	),
	"[Try 'sku', 'alt_sku']"
);
// Carry-forward: B omits key (use=same hides key), carries over slot 1.
// Only a source override on slot 2 → uniform field, varying source.
check(
	'carry-forward field',
	try_preview(
		[ 'key' => 'sku', '2-src' => 'ref', '2-ref' => 'rel' ],
		'text'
	),
	"[Try 'sku' from Current, Ref 'rel']"
);
// Content single slot at template default → collapses to bare label.
check(
	'content default collapse',
	try_preview( [], 'content' ),
	'[Try Content]'
);
// Title single → always-uniform bare label.
check(
	'try title',
	try_preview( [ 'key' => 'x' ], 'title' ),
	'[Try Title]'
);
// Permalink excluded (URL context).
check(
	'try permalink → excluded',
	try_preview( [], 'permalink' ),
	''
);
// Mixed: slot1 text key, slot2 ref + DIFFERENT key (with explicit 2-use so the key
// survives the use=same discard) → field AND source both vary → per-slot enumeration.
check(
	'mixed enumeration',
	try_preview(
		[ 'key' => 'sku', '2-src' => 'ref', '2-ref' => 'rel', '2-use' => 'key', '2-key' => 'alt' ],
		'text'
	),
	"[Try 'sku' from Current, 'alt' from Ref 'rel']"
);
// Slot ref with no ref key → warning. Since #74 the slot is SKIPPED rather than resolved
// with an empty ref, so the skip warning is the whole message: the per-slot "no key" check
// never runs, and complaining about the key of a slot that will not read anything would
// send the author after the wrong thing.
check(
	'slot ref no ref → warn',
	try_preview(
		[ 'src' => 'ref' ],
		'text'
	),
	'[⚠ Try: A no ref]'
);
// Fallback annotation on try.
check(
	'try fallback',
	try_preview( [ 'key' => 'sku', 'fallback' => 'N/A' ], 'text' ),
	"[Try 'sku' (fallback: “N/A”)]"
);

// --- email / phone try_ cases (#32 Phase 8 / #24: always key-mode, no no-key values) ---
// Empty key → warn (default key-mode, no native default field → unconfigured).
check(
	'try email empty key → warn',
	try_preview( [], 'email' ),
	'[⚠ Try: A no key]'
);
check(
	'try phone empty key → warn',
	try_preview( [], 'phone' ),
	'[⚠ Try: A no key]'
);
// Configured single slot → Try Email/Phone: 'key'.
check(
	'try email configured',
	try_preview( [ 'key' => 'contact_email' ], 'email' ),
	"[Try Email: 'contact_email']"
);
check(
	'try phone configured',
	try_preview( [ 'key' => 'tel' ], 'phone' ),
	"[Try Phone: 'tel']"
);
// Site slot resolves a key (site re-allowed for email/phone). A slot NAMES its site the way
// it names a `Ref`, even when it is the only slot (#79): the site store is a source, not an
// absence of one, and a nameless site slot read as an unconfigured one.
check(
	'try email site slot',
	try_preview( [ 'src' => 'site', 'key' => 'admin_email' ], 'email' ),
	"[Try Email: 'admin_email' from Site]"
);
// …and in a list of varying sources the site slot is told apart from its neighbours, which
// is what a nameless one could not do (#79): beside an ambient slot, and beside a ref slot
// it used to read as sharing the ref's source.
check(
	'try mixed: ambient slot then site slot',
	try_preview( [ 'A' => 'key(sku)', 'B' => 'src(site);key(blogdescription)' ], 'text' ),
	"[Try 'sku' from Current, 'blogdescription' from Site]"
);
check(
	'try mixed: site slot then ref slot',
	try_preview( [ 'A' => 'src(site);key(x)', 'B' => 'src(refs,rel);key(y)' ], 'text' ),
	"[Try 'x' from Site, 'y' from Ref 'rel']"
);
// Same field, varying source: the list form joined an EMPTY part for the site slot, which
// printed a dangling `from ,`.
check(
	'try same field: site slot then term step',
	try_preview( [ 'A' => 'src(site);key(blogname)', 'B' => 'src(terms,category)' ], 'text' ),
	"[Try 'blogname' from Site, Current → Category Term]"
);

// --- gate agreement (FW-141 03b): the preview warns "no key" exactly where the walk ---
// skips. One keyless slot per read, driven through BOTH the real walk (resolver always
// answers, so a null walk = the gate skipped it) and the preview; the expected verdict
// is stated too, so a walk that broke the same way as the preview still fails. Per-slot read, key-only
// and no-read shapes, each with the template's real config.
$gate_rows = array(
	array( 'text',    array( 'A' => 'use(key)' ), 'skip' ),
	array( 'text',    array( 'A' => 'use(title)' ), 'read' ),
	array( 'content', array( 'A' => 'use(key)' ), 'skip' ),
	array( 'content', array( 'A' => 'use(excerpt)' ), 'read' ),
	array( 'image',   array( 'A' => 'use(featured)', 'as' => 'alt' ), 'read' ),
	// `fixed` hand-typed where the family does not serve it: the walk wants a key.
	array( 'content', array( 'A' => 'use(fixed)' ), 'skip' ),
	array( 'image',   array( 'A' => 'use(fixed)', 'as' => 'alt' ), 'skip' ),
	array( 'email',   array(), 'skip' ),
	array( 'title',   array(), 'read' ),
);
foreach ( $gate_rows as [ $tpl, $opts, $expect ] ) {
	$walked = bws_try_run_attempts( $opts, null, TRY_CFG[ $tpl ], static function () {
		return array( 'value' => 'v', 'link_id' => 0, 'link_type' => 'post' );
	} );
	$warned = str_contains( try_preview( $opts, $tpl ), 'no key' );
	check(
		"gate agreement: {$tpl} " . ( $opts['A'] ?? '(bare)' ),
		'preview ' . ( $warned ? 'skip' : 'read' ) . ', walk ' . ( '' === $walked['value'] ? 'skip' : 'read' ),
		"preview {$expect}, walk {$expect}"
	);
}

// ---------------------------------------------------------------------------
echo "\nbuild_join_preview_label — {{join}} combining tag\n";
// Separator mode, two key slots, default sep → bare field list, no sep note.
check(
	'sep mode two keys',
	bws_build_join_preview_label( [ 'key' => 'name_first', '2-key' => 'name_last' ] ),
	"[Join 'name_first', 'name_last']"
);
// Custom separator noted (assembly separator = valueSep, renamed from sep in FW-52).
check(
	'sep mode custom valueSep',
	bws_build_join_preview_label( [ 'key' => 'name_first', '2-key' => 'name_last', 'valueSep' => ' ' ] ),
	"[Join 'name_first', 'name_last' (sep: “ ”)]"
);
// Title mode slot needs no key.
check(
	'title slot needs no key',
	bws_build_join_preview_label( [ 'use' => 'title', '2-key' => 'role' ] ),
	"[Join Title, 'role']"
);
// Template mode: format quoted with %N substituted by slot field parts.
check(
	'template mode substitutes tokens',
	bws_build_join_preview_label( [ 'mode' => 'template', 'format' => '%1 (%2)', 'key' => 'name_first', '2-key' => 'name_last' ] ),
	"[Join “'name_first' ('name_last')”]"
);
// Non-current source rides inline on its slot's part.
check(
	'template mode inline ref source',
	bws_build_join_preview_label( [ 'mode' => 'template', 'format' => '%1 / %2', 'src' => 'ref', 'ref' => 'student', 'key' => 'full_name', '2-src' => 'current', '2-key' => 'role' ] ),
	"[Join “'full_name' from Ref 'student' / 'role'”]"
);
// Unbound %N stays literal (visible mistake); %% shows as %; ~ groups raw.
check(
	'template mode unbound token literal, %% shown as %, ~ groups raw',
	bws_build_join_preview_label( [ 'mode' => 'template', 'format' => '%1 ~%7 lbs.~ 100%%2', 'key' => 'height', '2-key' => 'pct' ] ),
	"[Join “'height' ~%7 lbs.~ 100%2”]"
);
// Two-digit token: %10 must not be eaten by %1's substitution.
check(
	'template mode %10 before %1',
	bws_build_join_preview_label( [ 'mode' => 'template', 'format' => '%1 %10', 'key' => 'a', '10-key' => 'j' ] ),
	"[Join “'a' 'j'”]"
);
// Template mode, no format → warning.
check(
	'template mode no format warns',
	bws_build_join_preview_label( [ 'mode' => 'template', 'key' => 'name_first' ] ),
	'[⚠ Join: no format set]'
);
// Slot missing key (key-mode) → warning.
check(
	'slot no key warns',
	bws_build_join_preview_label( [ 'key' => 'name_first', '2-use' => 'key' ] ),
	'[⚠ Join: B no key]'
);
// src:ref slot with no ref → warning.
check(
	'slot no ref warns',
	bws_build_join_preview_label( [ 'src' => 'ref', 'key' => 'name_first' ] ),
	'[⚠ Join: A no ref]'
);
// Under a tag source a rootless slot is unmarked, and `current` is named.
check(
	'join tag source: only current is named',
	bws_build_join_preview_label( [ 'src' => 'refs,rel_post', 'A' => 'key(a)', 'B' => 'src(current);key(b)' ] ),
	"[Join 'a', 'b' from Current]"
);
check(
	'join tag source: a step starts from it',
	bws_build_join_preview_label( [ 'src' => 'refs,rel_post', 'A' => 'src(terms,category);key(a)' ] ),
	"[Join 'a' from Category Term]"
);
// Non-current source appended per-slot.
check(
	'ref source appended',
	bws_build_join_preview_label( [ 'key' => 'name_first', '2-src' => 'ref', '2-ref' => 'rel_post', '2-key' => 'role' ] ),
	"[Join 'name_first', 'role' from Ref 'rel_post']"
);
// Fallback text appended.
check(
	'fallback appended',
	bws_build_join_preview_label( [ 'key' => 'name_first', '2-key' => 'name_last', 'fallback' => 'N/A' ] ),
	"[Join 'name_first', 'name_last' (fallback: “N/A”)]"
);
// Nothing configured → no preview.
check(
	'empty → no preview',
	bws_build_join_preview_label( [] ),
	''
);

// --- FOLDED wire (FW-56/57): same previews, one option key per slot -------------
// Each case is the folded twin of a legacy case above, asserted at the SAME expected
// string: the preview reads both eras through the render seam, so an author's label
// must not change when a tag migrates.
check(
	'folded: two slots, separator mode',
	bws_build_join_preview_label( [ 'A' => 'key(name_first)', 'B' => 'src(same);key(name_last)' ] ),
	"[Join 'name_first', 'name_last']"
);
check(
	'folded: analog read + keyed read',
	bws_build_join_preview_label( [ 'A' => 'use(title)', 'B' => 'src(same);key(role)' ] ),
	'[Join Title, ' . "'role']"
);
check(
	'folded: ref source appended',
	bws_build_join_preview_label( [ 'A' => 'key(name_first)', 'B' => 'src(refs,rel_post);key(role)' ] ),
	"[Join 'name_first', 'role' from Ref 'rel_post']"
);
// CANONICAL token alphabet (1.17.0): the token letter IS the slot key, so a folded tag
// reads as one statement. The preview substitutes through the same dual read the
// renderer uses — a preview that knew only one alphabet would show an author their own
// format string with half its tokens unsubstituted.
check(
	'folded: template mode substitutes LETTER tokens',
	bws_build_join_preview_label( [ 'mode' => 'template', 'format' => '%A (%B)', 'A' => 'key(name_first)', 'B' => 'src(same);key(name_last)' ] ),
	"[Join “'name_first' ('name_last')”]"
);
check(
	'folded: the DIGIT token fallback previews identically',
	bws_build_join_preview_label( [ 'mode' => 'template', 'format' => '%1 (%2)', 'A' => 'key(name_first)', 'B' => 'src(same);key(name_last)' ] ),
	"[Join “'name_first' ('name_last')”]"
);
// `%%` shows as `%`, and a `%` before a letter past the container maximum is not a token.
check(
	'folded: an escaped % and an out-of-range letter both stay literal',
	bws_build_join_preview_label( [ 'mode' => 'template', 'format' => '%A %%B %K', 'A' => 'key(name_first)' ] ),
	"[Join “'name_first' %B %K”]"
);
// A slot's display part is never re-read as a token (#49): a field key such as `pct%1`
// comes out as typed, in either alphabet, whatever slot order the tokens sit in.
check(
	'folded: a part containing a digit token is not re-substituted',
	bws_build_join_preview_label( [ 'mode' => 'template', 'format' => '%1 / %2', 'A' => 'key(height)', 'B' => 'key(pct%1)' ] ),
	"[Join “'height' / 'pct%1'”]"
);
check(
	'folded: a part containing a letter token is not re-substituted',
	bws_build_join_preview_label( [ 'mode' => 'template', 'format' => '%B', 'A' => 'key(height)', 'B' => 'key(pct%A)' ] ),
	"[Join “'pct%A'”]"
);
// `%%` is consumed before a token that follows it, and inside a part it is just text.
check(
	'folded: %%%1 is a percent then slot 1; a part holding %% is left alone',
	bws_build_join_preview_label( [ 'mode' => 'template', 'format' => '%%%1 %%1 %2', 'A' => 'key(height)', 'B' => 'key(x%%y)' ] ),
	"[Join “%'height' %1 'x%%y'”]"
);
check(
	'folded: an argless ref hop still warns',
	bws_build_join_preview_label( [ 'A' => 'src(refs);key(name_first)' ] ),
	'[⚠ Join: A no ref]'
);
// A read-less combining slot is UNCONFIGURED, so it is skipped rather than warned
// about — the repeater shows it with an empty field select, which says more than a
// warning could. The legacy `2-use:key` twin above warns because that wire states a
// keyed read with no key.
check(
	'folded: read-less slot 2 is skipped, not warned',
	bws_build_join_preview_label( [ 'A' => 'key(name_first)', 'B' => 'src(site)' ] ),
	"[Join 'name_first']"
);
// MIXED era (half-applied migration): folded slot 2 between legacy slots 1 and 3, with
// slot 3 carrying over slot 2's folded source through the shared accumulator.
check(
	'folded: mixed-era wire previews with one carry-forward',
	bws_build_join_preview_label( [ 'key' => 'a', 'B' => 'src(refs,rel_post);key(b)', '3-key' => 'c' ] ),
	"[Join 'a', 'b' from Ref 'rel_post', 'c' from Ref 'rel_post']"
);
// Fixed-text read (FW-141 02): the author's own text, curly-quoted like the base tag's
// preview (bws_build_preview_label) — one convention, both consumers.
check(
	'folded: a fixed-text slot alone',
	bws_build_join_preview_label( [ 'A' => 'fixed(Varsity)' ] ),
	'[Join “Varsity”]'
);
check(
	'folded: a fixed-text slot beside a keyed field slot',
	bws_build_join_preview_label( [ 'A' => 'key(name_first)', 'B' => 'fixed(Team)' ] ),
	"[Join 'name_first', “Team”]"
);
// `use(fixed)` with no text entered yet — the read-axis twin of a keyed read with no
// key, worded for what is actually missing (there is no field to pick).
check(
	'folded: use(fixed) with no text entered warns',
	bws_build_join_preview_label( [ 'A' => 'use(fixed)' ] ),
	'[⚠ Join: A fixed text not entered]'
);
// Template mode substitutes the fixed slot's text bare: the format is already wrapped in “…”.
check(
	'folded: template mode substitutes a fixed-text slot',
	bws_build_join_preview_label( [ 'mode' => 'template', 'format' => '%A (%B)', 'A' => 'fixed(Varsity)', 'B' => 'key(name_last)' ] ),
	'[Join “Varsity (\'name_last\')”]'
);

// ---------------------------------------------------------------------------
echo "\nbuild_try_preview_label — FOLDED wire (FW-56/57)\n";
// The selecting twin of the block above. Same expected strings as the legacy cases
// earlier in this file: the try_ preview now walks the SAME seam the callback resolves
// with, so a label must not change when a tag migrates. It also carries over the seam's
// container rules, which is what the last three cases pin.
check(
	'folded: single text slot',
	try_preview( [ 'A' => 'key(sku)' ], 'text' ),
	"[Try 'sku']"
);
check(
	'folded: two slots vary source',
	try_preview( [ 'A' => 'key(sku)', 'B' => 'src(refs,rel)' ], 'text' ),
	"[Try 'sku' from Current, Ref 'rel']"
);
check(
	'folded: two slots vary field',
	try_preview( [ 'A' => 'key(sku)', 'B' => 'src(same);key(alt_sku)' ], 'text' ),
	"[Try 'sku', 'alt_sku']"
);
check(
	'folded: bare tag still warns on the missing slot-1 key',
	try_preview( [], 'text' ),
	'[⚠ Try: A no key]'
);
// Fixed-text attempt (FW-141 03): curly-quoted like join's fixed slot and the base tag.
check(
	'folded: a fixed-text attempt alone',
	try_preview( [ 'A' => 'fixed(Varsity)' ], 'text' ),
	'[Try “Varsity”]'
);
check(
	'folded: a field attempt then a fixed-text attempt',
	try_preview( [ 'A' => 'key(nickname)', 'B' => 'fixed(Team)' ], 'text' ),
	"[Try 'nickname', “Team”]"
);
check(
	'folded: use(fixed) with no text entered warns, and asks for no key',
	try_preview( [ 'A' => 'use(fixed)' ], 'text' ),
	'[⚠ Try: A fixed text not entered]'
);
// Fixed attempt on email / phone (FW-141 05): same shape, family noun in the warning.
check(
	'folded: a fixed-email attempt after a field attempt',
	try_preview( [ 'A' => 'key(contact_email)', 'B' => 'fixed(info@example.com)' ], 'email' ),
	"[Try Email: 'contact_email', “info@example.com”]"
);
check(
	'folded: a fixed-phone attempt with no number entered warns',
	try_preview( [ 'A' => 'use(fixed)' ], 'phone' ),
	'[⚠ Try: A fixed phone number not entered]'
);
// A read-less slot CARRIES OVER in a selecting container (the mirror of join's skip), so
// slot 2 previews with slot 1's field rather than vanishing — here with its own term
// hop, which does NOT carry forward. Asserted at the legacy twin's exact string
// (`2-srcTermIn:category` with no read of its own).
check(
	'folded: read-less slot 2 carries over the field, keeps its own term hop',
	try_preview( [ 'A' => 'key(sku)', 'B' => 'src(terms,category)' ], 'text' ),
	"[Try 'sku' from Current, Current → Category Term]"
);
check(
	'…and its legacy twin previews identically',
	try_preview( [ 'key' => 'sku', '2-srcTermIn' => 'category' ], 'text' ),
	"[Try 'sku' from Current, Current → Category Term]"
);
// A container with no per-slot read axis: slots are source chains, and the label is
// the template's own.
check(
	'folded: chain-only container (title) previews its sources',
	try_preview( [ 'A' => '', 'B' => 'src(refs,rel)' ], 'title' ),
	"[Try Title from Current, Ref 'rel']"
);
// MIXED era: folded slot 2 between legacy slots 1 and 3, one accumulator.
check(
	'folded: mixed-era try_ wire previews with one carry-forward',
	try_preview( [ 'key' => 'a', 'B' => 'src(refs,rel);key(b)', '3-use' => 'key', '3-key' => 'c' ], 'text' ),
	"[Try 'a' from Current, 'b' from Ref 'rel', 'c' from Ref 'rel']"
);

// ── The inexpressible-chain flag, INVERTED (#104) ────────────────────────────
// These four rows asserted a WARNING through 1.16.x: a slot whose chain had no flat
// spelling was skipped by the seam, and the preview had to say so or it read as "this tag
// has one slot fewer than the author configured". The flatten is gone, so there is no flat
// spelling left to fail at and the refusal dissolved with it — these are now the acceptance
// signal for FW-71, and they assert the slots RESOLVE and are NAMED.
//
// FIVE reasons remain (the four that survived, plus `step:rows` which arrived with the emit
// change), and FOUR of them fire with their own wording immediately below — `read`, an
// unconfigured combining slot, is silent by design because it is a resting state. Deleting the
// refusal wholesale would have removed correct refusals along with the dissolved one.
check(
	'join: ref+term chain previews normally (the row that always resolved)',
	bws_build_join_preview_label( [ 'A' => 'src(refs,rel;terms,dept);use(title)', 'B' => 'key(role)' ] ),
	"[Join Title from Ref 'rel' → Dept Term, 'role']"
);
check(
	'join: a SECOND ref hop RESOLVES and names both steps',
	bws_build_join_preview_label( [ 'A' => 'src(refs,a;refs,b);use(title)', 'B' => 'key(role)' ] ),
	"[Join Title from Ref 'a' Ref 'b', 'role']"
);
check(
	'join: a `rows` step resolves at the seam, and NAMES the repeater it steps into',
	bws_build_join_preview_label( [ 'A' => 'src(rows,team_members);key(name)' ] ),
	"[Join 'name' from Current Rows 'team_members']"
);
check(
	'try_: a second ref hop resolves on a selecting container too',
	try_preview( [ 'A' => 'key(sku)', 'B' => 'src(refs,a;refs,b);key(x)' ], 'text' ),
	"[Try 'sku' from Current, 'x' from Ref 'a' Ref 'b']"
);
check(
	'try_: a lone `rows` slot is a slot, not "no slots configured"',
	try_preview( [ 'A' => 'src(rows,team_members);key(name)' ], 'text' ),
	"[Try 'name' from Current Rows 'team_members']"
);
// A `same` root with nothing to be the same AS gets its OWN wording (#74). Reusing
// "source not supported" would send the author after the wrong thing: the chain IS
// expressible, and what is missing is an earlier slot that resolves. Reachable in a
// COMBINING container, where an unconfigured read skips slot A without feeding the carry.
check(
	'join: `same` with nothing carried says what to fix, not "unsupported"',
	bws_build_join_preview_label( [ 'A' => 'src(site)', 'B' => 'src(same);key(x)' ] ),
	'[⚠ Join: B no previous source]'
);
check(
	'…and an argless `refs` names the RIGHT missing thing, not the term hop\'s noun',
	bws_build_join_preview_label( [ 'A' => 'src(refs);key(x)' ] ),
	'[⚠ Join: A no ref]'
);
// An INCOMPLETE step is flagged too, but NAMED for what is missing rather than as an
// unsupported source: the seam can express a term hop, this one just has no taxonomy
// yet, and it skips rather than reading the un-hopped entity. Silence here would leave
// the author hunting for why a fully-sourced slot vanished.
check(
	'join: a `terms` hop with no taxonomy is flagged as MISSING, not unsupported',
	bws_build_join_preview_label( [ 'A' => 'src(terms);key(role)', 'B' => 'key(name)' ] ),
	"[⚠ Join: A no taxonomy]"
);
check(
	'try_: same, on a selecting container',
	try_preview( [ 'A' => 'key(sku)', 'B' => 'src(terms);key(x)' ], 'text' ),
	'[⚠ Try: B no taxonomy]'
);
// A join slot that READS from the site names it (#79), by the same door as the try_ walk.
check(
	'join: a site slot with a key names Site',
	bws_build_join_preview_label( [ 'A' => 'key(a)', 'B' => 'src(site);key(b)' ] ),
	"[Join 'a', 'b' from Site]"
);
// An UNCONFIGURED combining slot stays SILENT — it is a normal in-progress state,
// and flagging it would fire on every half-built join.
check(
	'join: an unconfigured slot is silent (no read = in progress, not broken)',
	bws_build_join_preview_label( [ 'A' => 'key(a)', 'B' => 'src(site)' ] ),
	"[Join 'a']"
);

// ── Slot warning GRAMMAR: letters, and the collapse rule (#105) ──────────────────────
//
// Slots are named by LETTER on both containers — the wire key the author reads in
// `A:src(…)` and the header the control configured it under. `slot N` was a third
// spelling of one thing and retires here; every warning expectation above is its pin.
//
// The COLLAPSE rule: list every slot with a problem, keep the detail only while there is
// ONE problem to describe. A bracket that spelled out disagreeing details reads as a wall
// on a five-slot tag, and the author opens the slots either way.
// MUTATIONS pinned here, each confirmed failing when this landed — a green count over
// a grammar this small proves very little on its own:
//   - print `$n` instead of bws_slot_ordinal( $n )     → 16 fail (numbers return)
//   - drop the distinct-detail branch (always print it) → 2 fail (detail on disagreeing slots)
echo "\nslot warning grammar — letters + collapse (#105)\n";

check(
	'join: two slots, one distinct issue → letters listed, detail kept',
	bws_build_join_preview_label( [ 'A' => 'use(key)', 'B' => 'key(ok)', 'C' => 'use(key)' ] ),
	'[⚠ Join: A, C no key]'
);
// TWO distinct issues collapse to the letters alone. Details survive only while there is
// one act to name; dropping this branch is a pinned mutation.
check(
	'try_: two slots, distinct issues → letters and no detail',
	try_preview( [ 'A' => 'use(key)', 'B' => 'src(terms);key(x)' ], 'text' ),
	'[⚠ Try: A, B misconfigured]'
);
// …and that same case pins the SORT. The two walks raise skips (walk pass) and per-slot
// gaps (second pass) into one list, so B's warning is raised BEFORE A's — a letter list in
// raise order would read as a different tag.
check(
	'join: skips and per-slot gaps sort into wire order, not raise order',
	bws_build_join_preview_label( [ 'A' => 'use(key)', 'B' => 'src(terms);key(x)' ] ),
	'[⚠ Join: A, B misconfigured]'
);
// TAG-LEVEL warnings append unchanged and never count toward the distinct test: the rule
// is about slots disagreeing with each other, and a one-press fix should not cost the
// author the other diagnosis.
check(
	'join: a tag-level warning appends and does not trigger the collapse',
	bws_build_join_preview_label(
		[ 'mode' => 'template', 'A' => 'use(key)', 'B' => 'key(ok)', 'C' => 'use(key)' ]
	),
	'[⚠ Join: A, C no key, no format set]'
);
check(
	'join: a tag-level warning alone keeps its own words',
	bws_build_join_preview_label( [ 'mode' => 'template', 'A' => 'key(a)' ] ),
	'[⚠ Join: no format set]'
);


// ── INERT CHAINS are flagged, on base tags as well as slots (#105) ───────────────────
//
// Deleting the flatten deleted the only author-facing signal that a chain resolves to
// nothing, and base tags never had one at all. Four conditions, all decidable from the
// WIRE with no per-template knowledge — an unknown step slug, an unregistered root, a
// retired token, and an argless `rows` step. What is NOT here is as load-bearing: an
// ambient root (not knowable at parse time), an unoffered root (offering ≠ resolving), and a
// well-formed source no arm consumes YET (unimplemented ≠ inert — that is FW-74).
//
// MUTATIONS pinned here, each confirmed failing when this landed:
//   - blind the step walk, i.e. flag on bws_fold_chain_resolution()'s `kind` alone → 3 fail;
//     `kind` reports the chain's TAIL, so a short-circuit upstream still reads 'post'
//   - move the root check inside the `roots` display switch → 4 fail (every SLOT row)
//   - gate the root check on is_selectable_root()          → 2 fail (the unoffered root)
echo "\ninert chains — base and slot (#105)\n";

// UNKNOWN STEP. The chain short-circuits at the engine ([I14]).
check(
	'base: an unknown step slug is flagged',
	bws_build_preview_label( [ 'src' => 'refs,rel;bogus,x', 'use' => 'key', 'key' => 'name' ], 'text' ),
	"[⚠ Unknown source step 'bogus']"
);
// refs-term-user-kinds/01: an unknown kind qualifier is unknown vocabulary, so it takes this same
// warning. Reverting the whitelist read in bws_fold_parse_chain() would parse `refs(bogus)` as a
// `refs` step and turn this red.
check(
	'base: an unknown refs qualifier is flagged as an unknown step',
	bws_build_preview_label( [ 'src' => 'refs,rel;refs(bogus),x', 'use' => 'key', 'key' => 'name' ], 'text' ),
	"[⚠ Unknown source step 'refs(bogus)']"
);
// The MIDDLE-step row is the one the `kind` query cannot answer: the chain's TAIL is a
// `refs` step, so bws_fold_chain_resolution() reports kind `post` while nothing resolves.
check(
	'base: an unknown step MID-chain is flagged (the tail still reports a kind)',
	bws_build_preview_label( [ 'src' => 'testroot;bogus,x;refs,y', 'use' => 'key', 'key' => 'name' ], 'text' ),
	"[⚠ Unknown source step 'bogus']"
);
check(
	'…and the tail DOES still report a kind, so the row above is not vacuous',
	bws_fold_chain_resolution( bws_fold_parse_chain( 'testroot;bogus,x;refs,y' ) )['kind'],
	'post'
);
// ROOT before STEP when a chain has both: the factory consumes the root first, so naming
// the step would send the author past the fault.
check(
	'base: an unknown ROOT outranks an unknown step behind it',
	bws_build_preview_label( [ 'src' => 'currnet;bogus,x', 'use' => 'key', 'key' => 'name' ], 'text' ),
	"[⚠ Unknown source 'currnet']"
);
// ARGLESS `rows` joins the MISSING list rather than the inert one — an unfinished step
// is unfinished under any future arm, so it speaks now even though the arm is FW-74.
check(
	'base: an argless `rows` step reports a missing repeater field',
	bws_build_preview_label( [ 'src' => 'rows', 'use' => 'key', 'key' => 'name' ], 'text' ),
	'[⚠ No repeater field set]'
);
check(
	'…and it joins the other missing items in one sentence',
	bws_build_preview_label( [ 'src' => 'rows', 'use' => 'key' ], 'text' ),
	'[⚠ No repeater field or meta key set]'
);
// A COMPLETE `rows` step is NOT flagged — and since 1.21.0 it is NAMED. The step is on
// the chain-step offer now, so an author picks it in the editor and has to be able to
// read back what they picked; before the offer there was nothing to read back and no
// wording to write. The segment takes `refs`' quoted-argument shape and not `terms`'
// arrow: a repeater is a field on the entity the chain already stands on.
check(
	'base: a COMPLETE `rows` step names the repeater it steps into',
	bws_build_preview_label( [ 'src' => 'rows,team_members', 'use' => 'key', 'key' => 'name' ], 'text' ),
	"['name' from Rows 'team_members']"
);
// A repeater step BEHIND a relationship hop names both, one segment each. The namer groups
// by step KIND rather than walking the chain once, so the reverse wire regroups to the same
// reading — asserted here so the grouping is a known shape and not a surprise the first time
// someone authors the reverse.
check(
	'base: a `rows` step behind a `refs` hop names both',
	bws_build_preview_label( [ 'src' => 'refs,rel_post;rows,team_members', 'use' => 'key', 'key' => 'name' ], 'text' ),
	"['name' from Ref 'rel_post' Rows 'team_members']"
);
check(
	'...and the REVERSE wire regroups to the same reading (segments are grouped by kind)',
	bws_build_preview_label( [ 'src' => 'rows,team_members;refs,lead_ref', 'use' => 'key', 'key' => 'name' ], 'text' ),
	"['name' from Ref 'lead_ref' Rows 'team_members']"
);
// The term step's ARROW is positional — ANY preceding segment turns it on, and a repeater
// segment is now one of the things that can precede. Hand-wire only (the engine refuses a
// `terms` step off a `meta_row`), which is exactly why the preview has to describe it:
// ADR 0004 makes the shape reachable and the namer describes what the wire says.
check(
	'base: a `Rows` segment turns the term step\'s arrow on, like any other preceding segment',
	bws_build_preview_label( [ 'src' => 'rows,team_members;terms,category', 'use' => 'key', 'key' => 'name' ], 'text' ),
	"['name' from Rows 'team_members' → Category Term]"
);
// `parent` (FW-169) is the one POSITIONAL segment: it names the hop off whatever precedes it,
// so unlike the grouped kinds above it stays right after the step it follows. It is single-
// valued and keeps its input's kind, so it takes no argument and no arrow.
check(
	'base: `parent` after a relationship hop reads after that hop',
	bws_build_preview_label( [ 'src' => 'refs,rel_post;parent', 'use' => 'key', 'key' => 'name' ], 'text' ),
	"['name' from Ref 'rel_post' Parent]"
);
check(
	'base: `parent` off the ambient entity is the whole source part',
	bws_build_preview_label( [ 'src' => 'parent', 'use' => 'key', 'key' => 'name' ], 'text' ),
	"['name' from Parent]"
);
check(
	'base: a `parent` that LEADS comes before the steps it feeds, not grouped after them',
	bws_build_preview_label( [ 'src' => 'parent;refs,rel_post', 'use' => 'key', 'key' => 'name' ], 'text' ),
	"['name' from Parent Ref 'rel_post']"
);
check(
	'base: `parent` after a term step follows the term segment',
	bws_build_preview_label( [ 'src' => 'terms,category;parent', 'use' => 'key', 'key' => 'name' ], 'text' ),
	"['name' from Category Term Parent]"
);
check(
	'base: `parent` before a term step keeps the arrow rule (a segment precedes the term)',
	bws_build_preview_label( [ 'src' => 'parent;terms,category', 'use' => 'key', 'key' => 'name' ], 'text' ),
	"['name' from Parent → Category Term]"
);
check(
	'base: `parent;parent` names both hops',
	bws_build_preview_label( [ 'src' => 'parent;parent', 'use' => 'key', 'key' => 'name' ], 'text' ),
	"['name' from Parent Parent]"
);
check(
	'base: `parent` is not unfinished (no argument is the whole step): no warning',
	false !== strpos( bws_build_preview_label( [ 'src' => 'parent', 'use' => 'key', 'key' => 'name' ], 'text' ), '⚠' ),
	false
);
check(
	'join: a slot whose chain is a bare `parent` is anchored at the ambient entity',
	bws_build_join_preview_label( [ 'A' => 'src(parent);key(name)' ] ),
	"[Join 'name' from Current Parent]"
);
// NEGATIVES — the internal spellings of the ambient entity and of a relationship hop all
// resolve, so none of them flags.
check( 'negative: bare tag',   bws_build_preview_label( [ 'use' => 'key', 'key' => 'sku' ], 'text' ), "['sku']" );
check( 'negative: src:current', bws_build_preview_label( [ 'src' => 'current', 'use' => 'key', 'key' => 'sku' ], 'text' ), "['sku']" );
check( 'negative: src:site',    bws_build_preview_label( [ 'src' => 'site', 'use' => 'key', 'key' => 'sku' ], 'text' ), "['sku' from Site]" );
check( 'negative: src:ref',     bws_build_preview_label( [ 'src' => 'ref', 'ref' => 'rel', 'use' => 'key', 'key' => 'sku' ], 'text' ), "['sku' from Ref 'rel']" );

// SLOTS take the same four conditions, in the slot phrasing — the letter and the bracket
// prefix already supply the capital and the noun.
check(
	'join: an unknown root on a slot',
	bws_build_join_preview_label( [ 'A' => 'src(bogus,x);key(name)', 'B' => 'key(role)' ] ),
	"[⚠ Join: A unknown source 'bogus']"
);
check(
	'join: an unknown step on a slot',
	bws_build_join_preview_label( [ 'A' => 'src(refs,rel;bogus,x);key(name)' ] ),
	"[⚠ Join: A unknown source step 'bogus']"
);
check(
	'try_: a retired token on a slot names its repair',
	try_preview( [ 'A' => 'src(related_post);use(key);key(name)' ], 'text' ),
	'[⚠ Try: A source no longer supported — run the Tag Converter]'
);
// An inert source reports ALONE — the slot reads nothing whatever its key says, so `no
// key` beside it would send the author to the wrong field. (Without this the two details
// would disagree and the whole thing would collapse to `A misconfigured`.)
// (Shown on a SELECTING container: a combining slot with a source and no read is
// UNCONFIGURED and stays silent by decision, so join cannot reach the shape at all.)
check(
	'try_: an inert slot reports its source, not its missing key',
	try_preview( [ 'A' => 'src(bogus,x);use(key)' ], 'text' ),
	"[⚠ Try: A unknown source 'bogus']"
);
// Two slots, two DIFFERENT unknown tokens → distinct details → the collapse rule fires.
check(
	'try_: two inert slots with different tokens collapse',
	try_preview(
		[ 'A' => 'src(bogus,x);use(key);key(name)', 'B' => 'src(currnet);use(key);key(role)' ],
		'text'
	),
	'[⚠ Try: A, B misconfigured]'
);

// ── bws_preview_slot_summary(): the ONE per-slot step join's bracket and table's skeleton
// cells share. Driven through the seam with a table column's carry (row as parent), so the
// second consumer's own seeding is what the pins see.
function slot_summary( string $wire, bool $bare_fixed = false, string $rootless = BWS_FOLD_INHERIT_ROOT ): string {
	$carry = bws_fold_empty_carry( bws_use_stripped_default( 'text' ), true );
	$flat  = bws_fold_slot_chain_options( bws_fold_slot_struct( 1, [ 'A' => $wire ], 'table' ), $carry, true );
	$skip  = $flat['skip'];
	$flat  = '' === $skip ? $flat : null;
	return json_encode( bws_preview_slot_summary( $flat, $skip, $bare_fixed, $rootless ), JSON_UNESCAPED_UNICODE );
}
check( 'summary: keyed read', slot_summary( 'key(price)' ), '{"text":"\'price\'","warning":""}' );
check( 'summary: fixed read is quoted', slot_summary( 'fixed(Team)' ), '{"text":"“Team”","warning":""}' );
check( 'summary: bare fixed read', slot_summary( 'fixed(Team)', true ), '{"text":"Team","warning":""}' );
check( 'summary: non-current source appended', slot_summary( 'src(refs,office);key(city)' ), '{"text":"\'city\' from Ref \'office\'","warning":""}' );
check( 'summary: unfinished step warns, no text', slot_summary( 'src(refs);key(city)' ), '{"text":null,"warning":"no ref"}' );
check( 'summary: inert source reports alone', slot_summary( 'src(bogus,x);key(city)' ), '{"text":"\'city\'","warning":"unknown source \'bogus\'"}' );
// `inherit` is the column's own row, the control's written root for a stepped column: a known
// root, so it names like the step-first spelling it canonicalizes from, never "unknown source".
check( 'summary: inherit root reads as the row', slot_summary( 'src(inherit;refs,office);key(city)' ), slot_summary( 'src(refs,office);key(city)' ) );
check( 'summary: inherit root before rows', slot_summary( 'src(inherit;rows,team);key(name)' ), '{"text":"\'name\' from Rows \'team\'","warning":""}' );
// A hand-written step-first column starts at the row too, so it names like its `inherit;` spelling
// and never "Current". The `refs` pair above cannot pin this: a leading refs hop is never anchored.
check( 'summary: step-first rows reads as the row', slot_summary( 'src(rows,team);key(name)' ), slot_summary( 'src(inherit;rows,team);key(name)' ) );
check( 'summary: step-first terms reads as the row', slot_summary( 'src(terms,category);key(name)' ), slot_summary( 'src(inherit;terms,category);key(name)' ) );
check( 'summary: join default (current) names a rootless step chain Current', slot_summary( 'src(rows,team);key(name)', false, 'current' ), '{"text":"\'name\' from Current Rows \'team\'","warning":""}' );
check( 'summary: explicit current still names Current', slot_summary( 'src(current;rows,team);key(name)' ), '{"text":"\'name\' from Current Rows \'team\'","warning":""}' );


// ---------------------------------------------------------------------------
echo "\ndatetime preview — {{datetime}}, the old pair, try_datetime (value masked)\n";
// The sample is the live clock formatted, so mask it; what is pinned is everything around it.
function dt_mask( string $label ): string {
	return preg_replace( '/like “[^”]*”/u', 'like “…”', $label );
}
function dt_label( array $o, string $tpl = 'datetime' ): string {
	return dt_mask( bws_build_preview_label( $o, $tpl ) );
}
// Single, range, and the mode the reads decide (nothing states it).
check( 'dt single',                   dt_label( [ 'key' => 'event_date' ] ),                      '[Date-Time like “…”]' );
check( 'dt single as:date',           dt_label( [ 'key' => 'event_date', 'as' => 'date' ] ),     '[Date like “…”]' );
check( 'dt single + joined time',     dt_label( [ 'key' => 'event_date+start_time' ] ),          '[Date-Time like “…”]' );
check( 'dt range: two entries',       dt_label( [ 'key' => 'a;b' ] ),                            '[Date-Time Range like “…”]' );
check( 'dt range as:time',            dt_label( [ 'key' => 'a+t;t2', 'as' => 'time' ] ),         '[Time Range like “…”]' );
check( 'dt range as:date',            dt_label( [ 'key' => 'a;b', 'as' => 'date' ] ),            '[Date Range like “…”]' );
// A verb beside a key: the list is the ordered reads, and its length is the mode.
check( 'dt verb + key = range',       dt_label( [ 'use' => 'key;now', 'key' => 'a' ] ),          '[Date-Time Range like “…”]' );
check( 'dt key after verb = range',   dt_label( [ 'use' => 'now;key', 'key' => 'a' ] ),          '[Date-Time Range like “…”]' );
// `use` alone: one verb read is a single.
check( 'dt use alone is single',      dt_label( [ 'use' => 'published' ] ),                      '[Date-Time like “…”]' );
check( 'dt now alone is single',      dt_label( [ 'use' => 'now' ] ),                            '[Date-Time like “…”]' );
// A read-less tag is not a fault: a bare datetime tag still reads the ambient date.
check( 'dt no reads, no warning',     dt_label( [] ),                                            '[Date-Time like “…”]' );
// Source and fallback ride the same assembly as every other tag.
check( 'dt source',                   dt_label( [ 'key' => 'a', 'src' => 'site' ] ),             '[Date-Time like “…” from Site]' );
check( 'dt fallback',                 dt_label( [ 'key' => 'a', 'fallback' => 'TBA' ] ),         '[Date-Time like “…” (fallback: “TBA”)]' );
// The old pair keeps their fixed family, whatever their options say.
check( 'dt old single',               dt_label( [ 'as' => 'date' ], 'datetime_single' ),         '[Date like “…”]' );
check( 'dt old range',                dt_label( [ 'as' => 'date' ], 'datetime_range' ),          '[Date Range like “…”]' );
check( 'dt old single ignores +',     dt_label( [ 'key' => 'a+b+c' ], 'datetime_single' ),       '[Date-Time like “…”]' );

// Warnings replace the whole preview, like the missing-input ones.
check( 'dt warn: extra operand',      dt_label( [ 'key' => 'a+b+c' ] ),                          '[⚠ Only a date and a time can be joined with +, so extra parts are ignored]' );
check( 'dt warn: missing entry',      dt_label( [ 'use' => 'key;key;now', 'key' => 'a' ] ),      '[⚠ 2 field reads but only 1 field key set]' );
check( 'dt warn: surplus entry',      dt_label( [ 'use' => 'now;key', 'key' => 'a;b' ] ),        '[⚠ 1 field read but 2 field keys set, so extra keys are ignored]' );
check( 'dt warn: bare key, no entry', dt_label( [ 'use' => 'now;key' ] ),                        '[⚠ No field key set for read 2]' );
check( 'dt warn: bare key, entry empty', dt_label( [ 'key' => 'a;' ] ),                          '[⚠ No field key set for read 2]' );
check( 'dt warn: two bare reads',     dt_label( [ 'use' => 'key;key;now' ] ),                    '[⚠ No field key set for reads 1, 2]' );
check( 'dt warn: clauses join',       dt_label( [ 'key' => 'a+b+c;' ] ),                         '[⚠ Only a date and a time can be joined with +, so extra parts are ignored; no field key set for read 2]' );
check( 'dt warn: fallback appends',   dt_label( [ 'key' => 'a+b+c', 'fallback' => 'TBA' ] ),     '[⚠ Only a date and a time can be joined with +, so extra parts are ignored (fallback: “TBA”)]' );
// A matched count is not a fault, in either direction of the verb order.
check( 'dt no warn: counts match',    dt_label( [ 'use' => 'key;now', 'key' => 'a' ] ),          '[Date-Time Range like “…”]' );

// try_datetime: every slot states its own read, so the part is slot A's and a warning names its slot.
function try_dt( array $o ): string {
	return dt_mask( try_preview( $o, 'datetime' ) );
}
// Mode: slot A's read, whatever a later slot reads.
check( 'try dt single',               try_dt( [ 'A' => 'key(a)' ] ),                               '[Try Date-Time like “…”]' );
check( 'try dt range',                try_dt( [ 'A' => 'key(a;b)' ] ),                             '[Try Date-Time Range like “…”]' );
check( 'try dt verb + key',           try_dt( [ 'A' => 'use(now;key);key(a)' ] ),                  '[Try Date-Time Range like “…”]' );
check( 'try dt A single, B range',    try_dt( [ 'A' => 'key(a)', 'B' => 'key(a;b)' ] ),            '[Try Date-Time like “…”]' );
check( 'try dt A range, B single',    try_dt( [ 'A' => 'key(a;b)', 'B' => 'key(a)' ] ),            '[Try Date-Time Range like “…”]' );
// A slot with no read reuses the one before it, so the mode is the read it reuses.
check( 'try dt B carries A: range',   try_dt( [ 'A' => 'key(a;b)', 'B' => 'src(parent)' ] ),       '[Try Date-Time Range like “…” from Current, Current Parent]' );
check( 'try dt B use(same): range',   try_dt( [ 'A' => 'key(a;b)', 'B' => 'use(same);src(parent)' ] ), '[Try Date-Time Range like “…” from Current, Current Parent]' );
// Slot A with no read has nothing to carry: the read-less shape, whatever B reads.
check( 'try dt A read-less',          try_dt( [ 'A' => 'src(parent)', 'B' => 'key(a;b)' ] ),       '[Try Date-Time like “…” from Current Parent, Current]' );
// Slot A absent altogether: the same, whatever the first slot that DOES resolve reads.
check( 'try dt A absent, B range',     try_dt( [ 'B' => 'key(a;b)' ] ),                              '[Try Date-Time like “…”]' );
// The tag-level read is not a read of any slot.
check( 'try dt ignores tag-level key', try_dt( [ 'key' => 'a;b', 'A' => 'key(a)' ] ),              '[Try Date-Time like “…”]' );

// Warnings: per slot, prefixed with its letter, joined with `; `, the tag's fallback appended.
check( 'try dt warn: extra operand',  try_dt( [ 'A' => 'key(a+b+c)' ] ),                           '[⚠ Try: A: Only a date and a time can be joined with +, so extra parts are ignored]' );
check( 'try dt warn: missing, slot B', try_dt( [ 'A' => 'key(x)', 'B' => 'use(key;key;now);key(a)' ] ), '[⚠ Try: B: 2 field reads but only 1 field key set]' );
check( 'try dt warn: surplus',        try_dt( [ 'A' => 'use(now;key);key(a;b)' ] ),                '[⚠ Try: A: 1 field read but 2 field keys set, so extra keys are ignored]' );
check( 'try dt warn: bare key',       try_dt( [ 'A' => 'key(x)', 'B' => 'use(now;key)' ] ),        '[⚠ Try: B: No field key set for read 2]' );
check( 'try dt warn: clauses join in a slot', try_dt( [ 'A' => 'key(a+b+c;)' ] ),                  '[⚠ Try: A: Only a date and a time can be joined with +, so extra parts are ignored; no field key set for read 2]' );
check( 'try dt warn: two slots join', try_dt( [ 'A' => 'key(a+b+c)', 'B' => 'use(now;key)' ] ),     '[⚠ Try: A: Only a date and a time can be joined with +, so extra parts are ignored; B: No field key set for read 2]' );
check( 'try dt warn: two slots, same clause', try_dt( [ 'A' => 'use(key;now)', 'B' => 'use(key;now)' ] ), '[⚠ Try: A: No field key set for read 1; B: No field key set for read 1]' );
check( 'try dt warn: a carrier does not repeat', try_dt( [ 'A' => 'key(a+b+c)', 'B' => 'src(parent)' ] ), '[⚠ Try: A: Only a date and a time can be joined with +, so extra parts are ignored]' );
check( 'try dt warn: use(same) does not repeat', try_dt( [ 'A' => 'key(a+b+c)', 'B' => 'use(same);src(parent)' ] ), '[⚠ Try: A: Only a date and a time can be joined with +, so extra parts are ignored]' );
// The label is built only when every attempt reads empty (try-slot-loop-test.php §L8.7 pins that a
// warning slot with a resolving attempt behind it renders the value), so a chain that resolves
// never reaches these.
check( 'try dt warn: fallback appends', try_dt( [ 'A' => 'key(a+b+c)', 'fallback' => 'TBA' ] ),    '[⚠ Try: A: Only a date and a time can be joined with +, so extra parts are ignored (fallback: “TBA”)]' );
check( 'try dt warn: ignores tag-level key', try_dt( [ 'key' => 'a+b+c', 'A' => 'key(a)' ] ),      '[Try Date-Time like “…”]' );
// One datetime preview builder: the old try_-only one is gone.
check( 'dt: the duplicate builder is gone', function_exists( 'bws_try_preview_datetime_part' ) ? 'present' : 'gone', 'gone' );

// ---------------------------------------------------------------------------
echo "\ntext read guards — a datetime-shaped `key` pasted onto {{text}}\n";
// The first read's first operand is what renders, so the label names that field; the rest is
// a warning that replaces the whole preview (like the datetime ones), with the fallback appended.
function tx_read( string $key ): string {
	$o = bws_text_first_read_options( [ 'key' => $key, 'use' => 'key' ], $faults );
	return $o['key'] . '|' . implode( ',', $faults );
}
check( 'tx read: a plain key is untouched',        tx_read( 'a' ),            'a|' );
check( 'tx read: two reads keep the first',        tx_read( 'a;b' ),          'a|reads' );
check( 'tx read: a joined operand is dropped',     tx_read( 'a+b' ),          'a|operand' );
check( 'tx read: both',                            tx_read( 'a+b;c' ),        'a|reads,operand' );
check( 'tx read: spaces trim',                     tx_read( ' a + b ' ),      'a|operand' );
check( 'tx read: an empty first read stays empty', tx_read( ';b' ),           '|reads' );
check( 'tx read: no key at all',                   json_encode( bws_text_first_read_options( [ 'use' => 'title' ], $f ) ) . '|' . count( $f ), '{"use":"title"}|0' );
check( 'tx read: other options pass through',      bws_text_first_read_options( [ 'key' => 'a;b', 'src' => 'site' ] )['src'], 'site' );

check( 'tx label: plain key is the same label',    bws_build_preview_label( [ 'key' => 'a' ], 'text' ),     "['a']" );
check( 'tx label: two reads warn',                 bws_build_preview_label( [ 'key' => 'a;b' ], 'text' ),   '[⚠ Only one field can be read here, so the extra reads are ignored]' );
check( 'tx label: a joined operand warns',         bws_build_preview_label( [ 'key' => 'a+b' ], 'text' ),   '[⚠ Fields cannot be joined with + here, so the extra part is ignored]' );
check( 'tx label: both clauses join',              bws_build_preview_label( [ 'key' => 'a+b;c' ], 'text' ), '[⚠ Only one field can be read here, so the extra reads are ignored; fields cannot be joined with + here, so the extra part is ignored]' );
check( 'tx label: fallback appends',               bws_build_preview_label( [ 'key' => 'a;b', 'fallback' => 'TBA' ], 'text' ), '[⚠ Only one field can be read here, so the extra reads are ignored (fallback: “TBA”)]' );
check( 'tx label: an empty first read is a missing key', bws_build_preview_label( [ 'key' => ';b' ], 'text' ), '[⚠ No meta key set]' );
check( 'tx label: title read has no key to guard',  bws_build_preview_label( [ 'key' => 'a;b', 'use' => 'title' ], 'text' ), '[Title]' );
check( 'tx label: only {{text}} is guarded',       dt_mask( bws_build_preview_label( [ 'key' => 'a;b' ], 'datetime' ) ), '[Date-Time Range like “…”]' );
echo "\n" . ( $failures ? "FAILED {$failures}/{$count}\n" : "PASSED {$count}/{$count}\n" );
exit( $failures ? 1 : 0 );
