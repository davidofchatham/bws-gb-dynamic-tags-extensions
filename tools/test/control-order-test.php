<?php
/**
 * Standalone harness for CONTROL order — the order a tag's option controls stack
 * top-to-bottom in the editor panel.
 *
 * CONTROL order IS REGISTRATION order. GB renders `options` as declared and nothing
 * reorders it; the FW-52 normalizer moves the SERIALIZED key order only, inside
 * `setState`. So the registration arrays in base-tags.php / TagTemplateRegistry ARE
 * the panel, and this harness is the only thing that reads them as one. The two axes
 * stay independent (that is FW-52's whole point) — do not "fix" one by touching the
 * other.
 *
 * WHY it exists (1.17.0): option grouping draws a box around the controls that describe
 * one decision (assets/js/option-group.js), and a group draws as ONE box only where its
 * members register CONTIGUOUSLY — the CSS joins adjacent siblings and can see nothing
 * else. That turned control order from a matter of taste into a correctness property,
 * and immediately surfaced a divergence nobody had had a reason to notice: the try_
 * constructor registered its format cluster FIRST (i.e. in serialization order, on the
 * one family that renders one), put `fallback` ahead of `link`, and appended the
 * chain-level `limit`/`sep` dead last — where, being source-group options, they drew
 * their own captionless box at the foot of the panel.
 *
 * The property asserted is CONTIGUITY, not a fixed sequence: the three constructors
 * legitimately differ in where a group sits (term_ leads with format; base and try_ do
 * not), but no constructor may SPLIT a group. Contiguity is exactly what the boxes need
 * and it generalizes to a family this file does not yet enumerate.
 *
 * Contiguity is read over the FULL option sequence, ungrouped controls included (#65) —
 * the CSS run ends at any sibling, so what splits a group is a POSITION, not a group
 * name. Asking the question of the stamped options alone answered a narrower one.
 *
 * Per-tag expected sequences are asserted on top of that for the shapes whose order was
 * wrong, so a regression names itself instead of showing up as a vague box complaint.
 *
 * TWO REGISTRATION-BOUNDARY SECTIONS RIDE ALONG (§9 and §10, added 1.19.0), because what
 * they protect is this file's subject. Every tag the plugin ships now reaches GB through
 * bws_gb_register_tag(), and that boundary decays by ADDITION rather than by edit: a new
 * tag file constructing GB's registrar itself changes nothing any assertion here reads, and
 * moves no rendered page either, since a name collision is invisible until two plugins
 * meet. §9 re-reads the tree for a second door. §10 drives a collision through the boundary
 * in both directions -- the overwrite and its report (base tags and the `try_` family alike,
 * listed or hidden), and the reverse case where a later registrar takes one of our names and
 * the late re-read is the only thing that notices. A harness of their own
 * would be a second place to remember, for two sections.
 *
 * Run:  php tools/test/control-order-test.php
 * Exit 0 = pass, 1 = fail.
 *
 * @package BWS_Dynamic_Tags
 */

error_reporting( E_ALL & ~E_DEPRECATED );

define( 'ABSPATH', __DIR__ );

$root = dirname( __DIR__, 2 );
define( 'BWS_DYNAMIC_TAGS_PATH', $root . '/' );

// ---------------------------------------------------------------------------
// WP + GB stubs. Only what registration touches — this file never renders a tag.
// ---------------------------------------------------------------------------

if ( ! function_exists( '__' ) ) {
	function __( $s, $d = null ) { return $s; }
}
if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $s, $d = null ) { return $s; }
}
foreach ( array( 'add_action', 'add_filter', 'do_action', 'register_rest_route' ) as $fn ) {
	if ( ! function_exists( $fn ) ) {
		eval( "function {$fn}() { return null; }" );
	}
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $tag, $value ) { return $value; }
}
if ( ! function_exists( 'get_option' ) ) {
	// Settings reads decide which modifier families generate. Empty = every default on.
	function get_option( $name, $default = false ) { return $default; }
}
if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $k ) { return strtolower( preg_replace( '/[^a-zA-Z0-9_\-]/', '', (string) $k ) ); }
}
if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $d, $f = 0 ) { return json_encode( $d, $f ); }
}
// CAPTURING stub, not a silencing one: §10 asserts what the collision report SAYS, and the
// shipped code reports only where this function exists (registration also runs in harnesses
// where it does not). Nothing loaded below calls it during a clean registration pass.
$GLOBALS['bws_doing_it_wrong'] = array();
if ( ! function_exists( '_doing_it_wrong' ) ) {
	function _doing_it_wrong( $fn, $message, $version ) {
		$GLOBALS['bws_doing_it_wrong'][] = array( $fn, $message, $version );
	}
}

/**
 * Capturing stand-in for GB's registrar. Registration is the whole subject here, so the
 * stub keeps every tag's option array in declaration order and answers get_tags() from
 * the same store (the boundary reads it to detect a taken name).
 */
class GenerateBlocks_Register_Dynamic_Tag {
	public static array $tags = array();

	public function __construct( $args ) {
		self::$tags[ $args['tag'] ] = $args;
	}

	public static function get_tags() {
		return self::$tags;
	}
}

class GenerateBlocks_Dynamic_Tags {}
class GenerateBlocks_Dynamic_Tag_Callbacks {
	public static function output( $v, $o = array(), $i = null ) { return $v; }
}

// ---------------------------------------------------------------------------
// Load in the plugin's own order (see bws-gb-dynamic-tags-extensions.php).
// ---------------------------------------------------------------------------

require $root . '/autoload.php';

foreach ( array(
	'includes/rest/field-discovery.php',
	'includes/helpers/gb-output-boundary.php',
	'includes/helpers/gb-registration-boundary.php',
	'includes/helpers/image-helpers.php',
	'includes/helpers/traversal-pipeline.php',
	'includes/helpers/field-helpers.php',
	'includes/helpers/link-helpers.php',
	'includes/helpers/preview-helpers.php',
	'includes/helpers/content-helpers.php',
	'includes/helpers/datetime-helpers.php',
	'includes/helpers/taxonomy-helpers.php',
	'includes/helpers/join-helpers.php',
	'includes/helpers/registration-helpers.php',
	'includes/helpers/serialization-order.php',
	'includes/helpers/slot-fold.php',
	'includes/helpers/slot-fold-compile.php',
	'includes/helpers/slot-fold-migrate.php',
	'includes/tags/base-shared.php',
	'includes/tags/base-tags.php',
	'includes/tags/content-tags.php',
	'includes/tags/image-tags.php',
	'includes/tags/datetime-tags.php',
	'includes/tags/email-tags.php',
	'includes/tags/phone-tags.php',
	'includes/tags/table-tags.php',
	'includes/tags/taxonomy-tags.php',
	'includes/tags/deprecated-tags.php',
) as $rel ) {
	require_once $root . '/' . $rel;
}

bws_register_base_tags();
// {{email}} and {{phone}} register from the plugin bootstrap, not from
// bws_register_base_tags() — their MODIFIER TEMPLATES are what base registration pulls in.
// Called here so the two GB tags' own panels are read as well; without them every
// assertion naming `email`/`phone` passes vacuously against an unregistered tag.
bws_register_email_tag();
bws_register_phone_tag();
\BWS\DynamicTags\TagTemplateRegistry::generate_base_try_tags();
// The `term_` family's converter ENTRIES, which the plugin still registers (FW-129 removed
// the tags, not the migration path). No constructor follows them any more — that is the
// subject of §C3 below, and running the generator here is what gives it something to read.
bws_register_modifier_root_migrations( 'term', 'term', BWS_TERM_FAMILY_TEMPLATE_KEYS, array( 'since' => '1.20.0', 'lifecycle' => 'retired' ) );

$registered = GenerateBlocks_Register_Dynamic_Tag::get_tags();

// ---------------------------------------------------------------------------

$failures = 0;
$count    = 0;

function ok( string $label ): void {
	global $count;
	$count++;
	echo "  ok   {$label}\n";
}

function fail( string $label, $expected, $actual ): void {
	global $failures, $count;
	$count++;
	$failures++;
	echo "  FAIL {$label}\n";
	echo "       expected: " . json_encode( $expected ) . "\n";
	echo "       actual:   " . json_encode( $actual ) . "\n";
}

function assert_same( string $label, $expected, $actual ): void {
	if ( $expected === $actual ) {
		ok( $label );
		return;
	}
	fail( $label, $expected, $actual );
}

/**
 * The group each registered option landed in, in registration order.
 *
 * Reads the `_group` the registration pass STAMPED rather than re-consulting the map:
 * an option that never went through bws_prepare_registration_options() carries no stamp,
 * and that is itself worth catching — an unstamped option renders unboxed no matter
 * what the map says about its name. §1 asserts the stamp directly, since a walk over
 * stamped options cannot notice one that is missing.
 *
 * GROUPED ONLY, so it answers "what order do the boxes come in" (§2) and "which groups
 * have one member" (§4). CONTIGUITY is a question about the FULL sequence and is asked
 * through group_spans() instead.
 *
 * @param array $options Registered options, in declaration order.
 * @return array<int,array{0:string,1:string}> [ option name, group ] for grouped options only.
 */
function grouped_sequence( array $options ): array {
	$seq = array();
	foreach ( $options as $name => $def ) {
		if ( ! empty( $def['_group'] ) ) {
			$seq[] = array( (string) $name, (string) $def['_group'] );
		}
	}
	return $seq;
}

/**
 * Where each group's members sit in the FULL registration sequence.
 *
 * Positions are indexes into the tag's whole option list — ungrouped options included —
 * because that list IS the sibling order the CSS reads. A group is one box iff its
 * members occupy an unbroken span of it; anything else in between, grouped or not,
 * ends the run.
 *
 * @param array $options Registered options, in declaration order.
 * @return array<string,array{first:int,last:int,count:int,names:string[]}> Group => span.
 */
function group_spans( array $options ): array {
	$spans = array();
	$i     = 0;
	foreach ( $options as $name => $def ) {
		$group = ! empty( $def['_group'] ) ? (string) $def['_group'] : '';
		if ( '' !== $group ) {
			if ( ! isset( $spans[ $group ] ) ) {
				$spans[ $group ] = array( 'first' => $i, 'last' => $i, 'count' => 0, 'names' => array() );
			}
			$spans[ $group ]['last']    = $i;
			$spans[ $group ]['names'][] = (string) $name;
			$spans[ $group ]['count']++;
		}
		$i++;
	}
	return $spans;
}

// ===========================================================================
echo "\n§1 Every group's members register CONTIGUOUSLY\n";
// ===========================================================================
// The invariant the boxes stand on. A group that appears, stops, and appears again
// draws TWO boxes for one decision — which is what the author reads as a stray
// control, and is undiagnosable from the CSS end.
//
// A SPAN, not a run of stamps (#65). The break the CSS sees is any sibling between two
// members, and an UNGROUPED option is the most direct way to put one there — a splice
// between `srcTermIn` and `sep` splits the source box on every term_ tag. The earlier
// walk filtered to stamped options first, so the intruder was gone before the check and
// the survivors still read as contiguous; the mutation passed 122/122. Stating the
// property as "the members occupy one unbroken span of the FULL option list" covers both
// intruders at once and needs no exception for an ungrouped option OUTSIDE a group's
// span (a `try_` template's bare `sep`, a lone `linkTo`), which is nobody's break.

foreach ( $registered as $tag => $args ) {
	$options = $args['options'] ?? array();
	$names   = array_keys( $options );
	$broken  = array();

	foreach ( group_spans( $options ) as $group => $span ) {
		if ( $span['last'] - $span['first'] + 1 === $span['count'] ) {
			continue;
		}
		// Name what intervened rather than where the group resumes: the intruder is the
		// thing to move, and it is the half a failure cannot infer from the group name.
		$intruders = array();
		for ( $i = $span['first']; $i <= $span['last']; $i++ ) {
			if ( ! in_array( $names[ $i ], $span['names'], true ) ) {
				$intruders[] = $names[ $i ];
			}
		}
		$broken[] = $group . ' split by ' . implode( ', ', $intruders );
	}

	assert_same( "{{{$tag}}} — no group is split", array(), $broken );
}

// A mapped option that never went through bws_prepare_registration_options() carries no
// stamp. It renders UNBOXED whatever the map says about its name, and it is invisible to
// every group walk in this file — so it splits a run without being counted as a member of
// anything. The span check above catches it only where it happens to land inside another
// group, which is why the stamp is asserted on its own.
$mapped = array_keys( bws_option_visual_groups() );

foreach ( $registered as $tag => $args ) {
	$unstamped = array();
	foreach ( $args['options'] ?? array() as $name => $def ) {
		if ( in_array( (string) $name, $mapped, true ) && empty( $def['_group'] ) ) {
			$unstamped[] = (string) $name;
		}
	}
	assert_same( "{{{$tag}}} — every mapped option carries its stamp", array(), $unstamped );
}

// ===========================================================================
echo "\n§2 try_ registers in canonical control order\n";
// ===========================================================================
// source → format → link → fallback, with the attempts standing in for the source and
// the tag-level field reads inside it (same as every base tag: limit/sep and the field
// keys precede format). `fallback` is ungrouped, so it is asserted by position below
// rather than by group.

$try_groups = array();
foreach ( $registered as $tag => $args ) {
	if ( 0 !== strpos( $tag, 'try_' ) ) {
		continue;
	}
	$order = array();
	foreach ( grouped_sequence( $args['options'] ?? array() ) as $pair ) {
		if ( end( $order ) !== $pair[1] ) {
			$order[] = $pair[1];
		}
	}
	$try_groups[ $tag ] = $order;
}

assert_same(
	'try_ tags were generated',
	true,
	count( $try_groups ) > 0
);

foreach ( $try_groups as $tag => $order ) {
	// The canonical sequence with the groups this tag does not carry removed — a
	// subsequence check, so `try_permalink` (no link, no format) passes on the same rule
	// as `try_datetime_range` (all four).
	$canonical = array_values( array_intersect( array( 'source', 'field', 'format', 'link' ), $order ) );
	assert_same( "{{{$tag}}} — group sequence", $canonical, $order );
}

// FW-141 04: the contact tags' field group reads use → key → fixed, ahead of the own-anchor pair.
assert_same( '{{email}} — field group order', array( 'use', 'key', 'fixed', 'subject', 'noLink', 'fallback' ), array_values( array_intersect( array_keys( $registered['email']['options'] ?? array() ), array( 'use', 'key', 'fixed', 'subject', 'noLink', 'fallback' ) ) ) );
assert_same( '{{phone}} — field group order', array( 'use', 'key', 'fixed', 'noLink', 'fallback' ), array_values( array_intersect( array_keys( $registered['phone']['options'] ?? array() ), array( 'use', 'key', 'fixed', 'noLink', 'fallback' ) ) ) );

// The two that were actually wrong, pinned by exact option list so a regression names
// the option rather than the group.
assert_same(
	'{{try_text}} — full option order',
	array( 'A', 'B', 'C', 'D', 'E', 'sep', 'linkTo', 'linkKey', 'newTab', 'fallback' ),
	array_keys( $registered['try_text']['options'] ?? array() )
);
// The fixed read (FW-141 03) is a PER-ATTEMPT read on try_text: an enum row and a text
// input inside each slot, never a tag-level `fixed` (the exact list above has none).
$try_text_fold = $registered['try_text']['options']['A']['fold'] ?? array();
assert_same(
	'{{try_text}} — attempt reads offer the fixed row',
	true,
	in_array( 'fixed', array_column( $try_text_fold['readRows'] ?? array(), 'value' ), true )
);
assert_same( '{{try_text}} — attempt fixed input "Fixed Text"', 'Fixed Text', $try_text_fold['fixedOption']['label'] ?? null );

assert_same(
	'{{try_datetime_range}} — full option order',
	array(
		'A', 'B', 'C', 'D', 'E',
		'key', 'startKey', 'startTimeKey', 'endKey', 'endTimeKey',
		// The two checkboxes register showCurrentYear FIRST. tag-reference.md §datetime
		// listed them the other way round from 1.16.0 until this harness read the
		// registration.
		//
		// The doc was corrected to the CODE here, which INVERTS the standing rule —
		// tag-reference.md is authoritative and drift normally resolves by changing the
		// code to match it. Allowed as a one-off (user, 2026-08-06) because the doc row
		// stated no preference and neither order is better, so the shipped one is what
		// authors already see. Not precedent: the next drift moves the code.
		'as', 'showCurrentYear', 'showMidnight', 'timeSep', 'rangeSep', 'format',
		'linkTo', 'linkKey', 'newTab',
		'fallback',
	),
	array_keys( $registered['try_datetime_range']['options'] ?? array() )
);

// try_datetime (FW-81, FW-193): the attempts, the format run, link, fallback. NO tag-level
// `use`/`key` (each slot carries its own read) and no `sep`: the old try_ datetime templates
// registered none.
assert_same(
	'{{try_datetime}} — full option order',
	array(
		'A', 'B', 'C', 'D', 'E',
		'as', 'showCurrentYear', 'showMidnight', 'timeSep', 'rangeSep', 'format',
		'linkTo', 'linkKey', 'newTab',
		'fallback',
	),
	array_keys( $registered['try_datetime']['options'] ?? array() )
);

// The merged datetime tag (FW-81): ONE `key` read option in the field group, then the
// format run, link, fallback. The six old field options are NOT registered on it.
assert_same(
	'{{datetime}} — full option order',
	array(
		'src', 'sep', 'use', 'key',
		'as', 'showCurrentYear', 'showMidnight', 'timeSep', 'rangeSep', 'format',
		'linkTo', 'linkKey', 'newTab',
		'fallback',
	),
	array_keys( $registered['datetime']['options'] ?? array() )
);

// The Range Separator is revealed by the reads, on the two tags whose mode is a choice: with one
// read it has nothing to separate. The two old range tags are always ranges and carry no rule.
assert_same( '{{datetime}} — rangeSep shows once the reads are a range', array( 'key' => 'reads_range' ), $registered['datetime']['options']['rangeSep']['show_if'] ?? null );
assert_same( '{{try_datetime}} — rangeSep shows once a slot\'s reads are a range', array( 'A' => 'slots_range' ), $registered['try_datetime']['options']['rangeSep']['show_if'] ?? null );
foreach ( array( 'datetime_range', 'try_datetime_range' ) as $always_range ) {
	assert_same( "{{{$always_range}}} — registers rangeSep", true, isset( $registered[ $always_range ]['options']['rangeSep'] ) );
	assert_same( "{{{$always_range}}} — rangeSep is never gated", null, $registered[ $always_range ]['options']['rangeSep']['show_if'] ?? null );
}

// ===========================================================================
echo "\n§3 fallback is last wherever it is registered\n";
// ===========================================================================
// Ungrouped and global, on every constructor. It sat AHEAD of the link cluster on try_
// until 1.17.0 because the trailing merge carried it, which is the same edit that put
// limit/sep at the bottom — one cause, two symptoms.

foreach ( $registered as $tag => $args ) {
	$keys = array_keys( $args['options'] ?? array() );
	if ( ! in_array( 'fallback', $keys, true ) ) {
		continue;
	}
	assert_same( "{{{$tag}}} — fallback registers last", 'fallback', end( $keys ) );
}

// ===========================================================================
echo "\n§4 A group's LEAD is present wherever the group is\n";
// ===========================================================================
// A lone non-lead member renders BARE (the opt-out in option-group.js), so a group that
// registers without its lead and without a second member shows no box at all. `link` is
// the deliberate exception: it has no lead, by design — the box appears only once a link
// is configured, which is the one group that is genuinely optional.

$leads = array();
foreach ( bws_option_visual_groups() as $name => $spec ) {
	if ( $spec['lead'] ) {
		$leads[ $spec['group'] ][] = $name;
	}
}

// DELIBERATE bare controls: tag + group pairs where the lone member is meant to render
// with no box. The four `try_` list templates are the whole list, and they became bare
// in 1.17.0 when the tag-level `limit` retired (#62) and left `sep` alone in the source
// group. There is no box to want: a try_ tag's SOURCE is its attempts, and a folded slot
// key is ungrouped on purpose (it draws its own boxes inside one value), so a border
// around the separator would caption nothing. Contrast the base tags, where `sep` shares
// the source box with the chain control that leads it.
//
// Asserted as EXERCISED below, so a stale entry fails instead of quietly widening the
// rule the rest of this section enforces.
$bare_by_design = array(
	'try_text'  => array( 'source' ),
	'try_title' => array( 'source' ),
	'try_email' => array( 'source' ),
	'try_phone' => array( 'source' ),
);
$exercised      = array();

foreach ( $registered as $tag => $args ) {
	$options = $args['options'] ?? array();
	$members = array();
	foreach ( grouped_sequence( $options ) as $pair ) {
		$members[ $pair[1] ][] = $pair[0];
	}
	foreach ( $members as $group => $names ) {
		if ( 'link' === $group || count( $names ) > 1 ) {
			continue;
		}
		if ( in_array( $group, $bare_by_design[ $tag ] ?? array(), true ) ) {
			$exercised[ $tag ][] = $group;
			continue;
		}
		$has_lead = (bool) array_intersect( $names, $leads[ $group ] ?? array() );
		assert_same( "{{{$tag}}} — lone `{$group}` member is a lead", true, $has_lead );
	}
}

// Compared SORTED, both levels: the exception list is a set, and registration order is a
// different property with its own sections above. An `===` on the raw arrays passes only
// while the try_ constructor happens to emit these four in the literal's order, so a
// Catalog reorder would fail this on a question it is not asking.
ksort( $bare_by_design );
ksort( $exercised );
foreach ( $exercised as &$exercised_groups ) {
	sort( $exercised_groups );
}
unset( $exercised_groups );
foreach ( $bare_by_design as &$expected_groups ) {
	sort( $expected_groups );
}
unset( $expected_groups );

assert_same( 'every bare-by-design exception is exercised', $bare_by_design, $exercised );

// ===========================================================================
echo "\n§5 The tag-level `limit` is UNREGISTERED wherever the source is a chain\n";
// ===========================================================================
// This section is also where the file owns which options a family registers AT ALL,
// not just their order. That matters because an absent control is invisible in
// rendered output — no matrix row can catch a regression here, only this harness can.
//
// A LIMIT IS STATED WHERE THE SOURCE IS STATED (#62). A chain-authoring tag states its
// source as steps, so its limits live on the steps and the tag-level control retires —
// with one fanning step it is the same knob as that step's own limit, and with two it
// slices the flattened walk at a position set by fan-out widths the author cannot see.
// `try_` retires it for the same reason: its attempts author chains too.
//
// UNREGISTERED, not gated: the mount migrator rewrites flat wire to a chain before the
// panel paints, so a predicate naming the flat tokens would be effectively unreachable.
//
// Removing the OPTION does not remove the VALUE — GB seeds `extraTagParams` from the
// parsed tag string, not from the registry, so a stored `limit` still round-trips and
// still renders (bws_clamp_limit reads it untouched). That is what keeps unmigrated flat
// wire and hand-edited wire meaning what they say (ADR 0004).
//
// `sep` STAYS on every one of them: it joins the final printed list, so it has no "which
// step" question to answer and is genuinely tag-level.

// SWEPT, not listed. The set is decided by the CONTROL a tag authors its source with —
// a chain (`bws-src-chain`) or folded attempts (`bws-slot-fold`) — which is the property
// the rule is actually about, so a NEW tag joins the sweep by registering a chain source
// and a tag family that keeps the flat select (`term_*`, `{{call}}`) stays out of it
// without being named. A hand list would have passed a `limit` re-added to `{{content}}`,
// `{{permalink}}` or `{{image}}` while the docs claim no tag registers one.
$chain_authoring = array();
foreach ( $registered as $tag => $args ) {
	$options = $args['options'] ?? array();
	$folded  = false;
	foreach ( $options as $opt ) {
		if ( 'bws-slot-fold' === ( $opt['type'] ?? '' ) ) {
			$folded = true;
			break;
		}
	}
	if ( 'bws-src-chain' === ( $options['src']['type'] ?? '' ) || $folded ) {
		$chain_authoring[] = $tag;
	}
}

// The sweep is only worth its name if it actually reaches the families the ticket names,
// so the floor is asserted rather than assumed: an empty or half-loaded registry would
// otherwise sail through every "does not register" check below.
foreach ( array( 'text', 'title', 'email', 'phone', 'datetime', 'datetime_single', 'datetime_range', 'try_text' ) as $named ) {
	assert_same( "{{{$named}}} — is in the swept set", true, in_array( $named, $chain_authoring, true ) );
}

foreach ( $chain_authoring as $tag ) {
	$keys = array_keys( $registered[ $tag ]['options'] ?? array() );
	assert_same( "{{{$tag}}} — registers no tag-level `limit`", false, in_array( 'limit', $keys, true ) );
}

// `sep` was SPLIT from the pair, not dropped with it — asserted separately because the two
// halves fail differently and a copy-paste removal of both should name itself. The base
// six are the ticket's own list; the `try_` half is DERIVED from the template flag that
// decides it (`try_list_options`), so this file holds no third copy of that set.
$sep_expected = array( 'text', 'title', 'email', 'phone', 'datetime', 'datetime_single', 'datetime_range' );
foreach ( \BWS\DynamicTags\TagTemplateRegistry::get_modifier_templates() as $tpl ) {
	if ( ! empty( $tpl['supports_try'] ) && ! empty( $tpl['try_list_options'] ) ) {
		$sep_expected[] = 'try_' . $tpl['key'];
	}
}

// {{join}} joins one composed line per tag-source result.
$sep_expected[] = 'join';
foreach ( $chain_authoring as $tag ) {
	$keys = array_keys( $registered[ $tag ]['options'] ?? array() );
	assert_same(
		"{{{$tag}}} — `sep` registration unchanged",
		in_array( $tag, $sep_expected, true ),
		in_array( 'sep', $keys, true )
	);
}

// ===========================================================================
echo "\n§6 The always-serialized `as` still carries the default that serializes it\n";
// ===========================================================================
// Not an ordering property, but this harness is the only one that sees every constructor,
// and each one registers a `bws-as-size` `as` (base {{image}}, and the image modifier
// template's leading + trailing sets, which try_image is built from — term_image was the
// third until FW-129 unregistered the family in 1.21.0, hence the count of two below).
// GB writes an untouched option only if it SEEDED it, and it seeds from non-empty
// `default`s at tag-select time — so on this option the default is not a convenience, it
// is the whole always-serialize mechanism (docs/tag-reference.md §`as` serialization
// opt-out). v1.16.0's fold dropped it believing the composite wrote on mount; it writes
// on change, so every {{image}} authored under 1.16.0 has no `as` at all. Nothing failed:
// the read seam defaults to url/full, so the tags render right and only the wire is
// silent — which is exactly why it wants an assertion rather than an eyeball.

$seen_as_size = 0;
foreach ( $registered as $tag => $args ) {
	foreach ( $args['options'] ?? array() as $name => $opt ) {
		if ( 'bws-as-size' !== ( $opt['type'] ?? '' ) ) {
			continue;
		}
		++$seen_as_size;
		assert_same( "{{{$tag}}} — `{$name}` seeds its default", 'url,full', $opt['default'] ?? null );
	}
}
assert_same( 'every image family member registered an as+size control', true, $seen_as_size >= 2 );

echo "\n§7 A slot's STEP OFFER is the base tag's (#104)\n";

// A slot's SOURCE *is* a base tag's source (CONTEXT.md I16), so what a slot may STEP with
// is what a base tag may step with. This is a REGISTRATION fact and no other harness sees
// it: bws_build_fold_slot_options() is asserted directly elsewhere against whatever
// `steps` it is handed, so a container that kept the narrow list would pass there while
// shipping an editor that cannot author a chain the renderer now resolves.
//
// It read `['terms']` on both containers while the flatten stood — a slot re-spelled as a
// flat triple held ONE relationship step, which was already a SOURCE row, so a second one
// had no spelling and offering it would have authored wire that skipped. The seam hands
// the whole chain on now (#104) and the arms dispatch on what it resolves to (#103).
//
// `rows` JOINED every offer in 1.21.0, base and slot alike. It was held out while no arm
// assembled a repeater row — offering it would have authored a chain that renders
// nothing — and FW-74 armed every keyed template, which is what let the offer land.
$base_offer = null;
foreach ( $registered as $tag => $args ) {
	foreach ( $args['options'] ?? array() as $name => $opt ) {
		if ( 'src' === $name && isset( $opt['fold']['offer'] ) ) {
			$base_offer = $opt['fold']['offer'];
			break 2;
		}
	}
}
assert_same( 'a base tag offers refs then terms then rows then parent', array( 'refs', 'terms', 'rows', 'parent' ), $base_offer );

$slot_offers = array();
foreach ( $registered as $tag => $args ) {
	foreach ( $args['options'] ?? array() as $name => $opt ) {
		if ( 'bws-slot-fold' !== ( $opt['type'] ?? '' ) ) {
			continue;
		}
		$slot_offers[ $tag ] = $opt['fold']['offer'] ?? null;
		break;
	}
}
assert_same( 'every multislot container registers a slot offer', true, count( $slot_offers ) >= 10 );
foreach ( $slot_offers as $tag => $offer ) {
	assert_same( "{{{$tag}}} — slot offer equals the base tag's", $base_offer, $offer );
}

echo "\n§8 takes_first_usable agrees across all three constructors (ADR 0007)\n";

// The failure this pins: a Limit results control suppressed on a tag whose render
// still applies the limit, or the reverse. The capability has ONE source — the
// template record — and two editor surfaces derive from it (the base chain option's
// fold config; every try_ slot's fold config). This is the one harness that sees all
// three registration constructors at once, so the agreement is asserted here.

$tags = GenerateBlocks_Register_Dynamic_Tag::get_tags();

// The record itself: exactly the three collapsing templates declare it.
$declared = array();
foreach ( \BWS\DynamicTags\TagTemplateRegistry::get_modifier_templates() as $tpl ) {
	if ( ! empty( $tpl['takes_first_usable'] ) ) {
		$declared[] = $tpl['key'];
	}
}
sort( $declared );
assert_same( 'the record: exactly content/image/permalink declare the capability', array( 'content', 'image', 'permalink' ), $declared );

// Base surface: the chain option's fold flag ⇔ the record, on every base tag that
// registers the chain control.
foreach ( $tags as $tag => $args ) {
	$src = $args['options']['src'] ?? null;
	if ( ! is_array( $src ) || 'bws-src-chain' !== ( $src['type'] ?? '' ) ) {
		continue;
	}
	$expect = in_array( $tag, array( 'content', 'permalink', 'image' ), true );
	assert_same(
		"{{{$tag}}} — chain option fold takesFirstUsable matches the record",
		$expect,
		! empty( $src['fold']['takesFirstUsable'] )
	);
}

// try_ surface: every slot option's fold flag ⇔ the record, per template.
foreach ( $tags as $tag => $args ) {
	if ( 0 !== strpos( $tag, 'try_' ) ) {
		continue;
	}
	$expect = in_array( $tag, array( 'try_content', 'try_permalink', 'try_image' ), true );
	foreach ( $args['options'] as $key => $opt ) {
		if ( 'bws-slot-fold' !== ( $opt['type'] ?? '' ) ) {
			continue;
		}
		assert_same(
			"{{{$tag}}} slot {$key} — fold takesFirstUsable matches the record",
			$expect,
			// A later slot's config is the one its `foldFrom` names.
			! empty( ( $opt['fold'] ?? $args['options'][ $opt['foldFrom'] ?? '' ]['fold'] ?? array() )['takesFirstUsable'] )
		);
	}
}

// No `term_` tag exists any more, so none carries a surface to suppress — asserted so a
// future `term_` chain control cannot pick the capability up by accident without a row
// here changing.
foreach ( $tags as $tag => $args ) {
	if ( 0 !== strpos( $tag, 'term_' ) ) {
		continue;
	}
	foreach ( $args['options'] as $key => $opt ) {
		assert_same(
			"{{{$tag}}} {$key} — no fold carries takesFirstUsable on the flat-select family",
			false,
			! empty( $opt['fold']['takesFirstUsable'] )
		);
	}
}

// ---------------------------------------------------------------------------

echo "\n§8b A `use` ENUM, `try_per_slot_use` AND A MAP ROW ARE ONE FACT\n";

// Three surfaces answer "does this template have a read axis", and they answer it for
// three different consumers: the template's own `use` enum (what registration builds a
// per-slot read selector from), `try_per_slot_use` (what the RENDER loop branches on), and
// membership of BWS_USE_STRIPPED_DEFAULTS (what an absent `use` reads as). They agree
// today, and nothing structural makes them: the constant is edited for registration
// reasons. This is the only place all three are in scope at once, which is why it lives
// here rather than beside the constant.
foreach ( \BWS\DynamicTags\TagTemplateRegistry::get_modifier_templates() as $tpl ) {
	$key      = $tpl['key'];
	$has_enum = isset( $tpl['options']['use']['options'][0]['value'] );
	$psu      = ! empty( $tpl['try_per_slot_use'] );
	$mapped   = '' !== bws_use_stripped_default( $key );

	// `datetime` is the one template whose slots carry a datetime read LIST (`try_per_slot_reads`),
	// so it registers no `use` enum of its own: the slot's `use(...)` token is read by the
	// datetime grammar. Its BWS_USE_STRIPPED_DEFAULTS row belongs to the BASE tag, and the
	// readTag loop below pins that stamp.
	$psr = ! empty( $tpl['try_per_slot_reads'] );
	assert_same( "{$key} — a `use` enum iff try_per_slot_use", $has_enum, $psu );
	assert_same( "{$key} — a template `use` enum iff a BWS_USE_STRIPPED_DEFAULTS row (or per-slot reads)", $has_enum || $psr, $mapped );
	assert_same( "{$key} — per-slot reads and a per-slot `use` enum never both", false, $psr && $psu );

	if ( $has_enum ) {
		assert_same(
			"{$key} — the map states this template's OWN first enum value",
			(string) $tpl['options']['use']['options'][0]['value'],
			bws_use_stripped_default( $key )
		);
	}
}

// ---------------------------------------------------------------------------

// The row's own owner is the BASE tag: a registered base tag carries a `use` enum stamped
// with its `readTag` iff the map has a row for it, and the stamp names that row.
foreach ( $tags as $tag => $args ) {
	if ( 0 === strpos( $tag, 'term_' ) || 0 === strpos( $tag, 'try_' ) ) {
		continue;
	}
	$stamp = $args['options']['use']['readTag'] ?? '';
	assert_same( "{{{$tag}}} — a base `use` enum with a readTag iff a BWS_USE_STRIPPED_DEFAULTS row", '' !== bws_use_stripped_default( $tag ), '' !== $stamp );
	if ( '' !== $stamp ) {
		assert_same( "{{{$tag}}} — the readTag names its own row", $tag, $stamp );
	}
}

// ---------------------------------------------------------------------------

echo "\n§8c THE PREVIEW HARNESS'S WALK CONFIG IS THE DESCRIPTORS'\n";

// preview-label-test.php drives the try_ preview with a written-out copy of each family's
// walk config (it cannot load the descriptors). Pinned here, both directions: every
// try_ template has a row equal to try_loop_cfg() of its live descriptor, and no row
// names a template that is not one.
require_once __DIR__ . '/lib-try-cfg.php';
$try_keys = array();
foreach ( \BWS\DynamicTags\TagTemplateRegistry::get_modifier_templates() as $tpl ) {
	if ( empty( $tpl['supports_try'] ) ) {
		continue;
	}
	$try_keys[] = $tpl['key'];
	assert_same(
		"{$tpl['key']} — lib-try-cfg.php row = try_loop_cfg()",
		\BWS\DynamicTags\TagTemplateRegistry::try_loop_cfg( $tpl ),
		TRY_CFG[ $tpl['key'] ] ?? null
	);
}
assert_same( 'lib-try-cfg.php names no template beyond the try_ set', array(), array_values( array_diff( array_keys( TRY_CFG ), $try_keys ) ) );

// ---------------------------------------------------------------------------

echo "\n§9 NOTHING the plugin ships registers a tag except through the boundary\n";

// §1-§8 hold what registration PRODUCES. This one holds that there is still one door.
// A `new GenerateBlocks_Register_Dynamic_Tag` anywhere else is a tag whose name collision
// nobody would ever hear about, and no assertion above can see it: the option array such a
// site registers is as correct as any other.
//
// IT READS THE TREE RATHER THAN COUNTING. A count would pass a change that routed one site
// and un-routed another, and could only report that a number moved. This one names the
// file, the line and the code. Same shape, and the same reasoning, as §B6 of
// gb-output-boundary-test.php, which does this for the OUTPUT boundary.
//
// THE AXIS IS CONSTRUCTION, not mention. `class_exists( 'GenerateBlocks_Register_Dynamic_Tag' )`
// is a dependency check and `::get_tags()` is a read; both are legitimate anywhere and
// neither registers a tag. What may happen at one site only is `new`.
//
// COMMENTS COUNT, DELIBERATELY - the pattern cannot tell a call from prose, and writing out
// the construction belongs to the boundary file, which is where the reason to write it
// lives. Elsewhere it is either a call or a sentence that outlived one.
//
// SCOPE IS DEFAULT-IN: every .php file in the repo except the directories below.

$skip_dirs = array(
	'.git',
	'.scratch',
	'.claude',
	'deprecated-files',
	'docs',          // prose and design history; records what WAS true, by design.
	'libs',          // vendored third party (PUC); not ours to route.
	'node_modules',
	'tools',         // not shipped, and a harness legitimately STUBS GB's class -
	                 // this very file defines one.
);

/** Files that may name GB's registrar, with the reason. */
$exempt = array(
	// The boundary itself: the one site that is supposed to register, and the one PHPDoc
	// that explains why the others must not.
	'includes/helpers/gb-registration-boundary.php',
);

$scan = static function ( string $dir ) use ( $skip_dirs ): array {
	$hits = array();
	$it   = new RecursiveIteratorIterator(
		new RecursiveCallbackFilterIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
			static function ( $current ) use ( $skip_dirs ) {
				return ! ( $current->isDir() && in_array( $current->getFilename(), $skip_dirs, true ) );
			}
		)
	);
	foreach ( $it as $file ) {
		if ( ! $file->isFile() || 'php' !== strtolower( $file->getExtension() ) ) {
			continue;
		}
		$rel   = strtr( substr( $file->getPathname(), strlen( $dir ) + 1 ), DIRECTORY_SEPARATOR, '/' );
		$lines = preg_split( '~\R~', (string) file_get_contents( $file->getPathname() ) );
		foreach ( $lines as $n => $line ) {
			if ( preg_match( '~new\s+\\\\?GenerateBlocks_Register_Dynamic_Tag~', $line ) ) {
				$hits[] = array( $rel, $n + 1, trim( $line ) );
			}
		}
	}
	return $hits;
};

$stray = array_values( array_filter(
	$scan( $root ),
	static function ( array $hit ) use ( $exempt ) {
		return ! in_array( $hit[0], $exempt, true );
	}
) );

$one_door = 'no shipped file outside the boundary constructs GB' . "'" . 's registrar';
if ( $stray ) {
	fail(
		$one_door,
		array(),
		array_map( static function ( $h ) { return "{$h[0]}:{$h[1]} {$h[2]}"; }, $stray )
	);
} else {
	ok( $one_door );
}

// ---------------------------------------------------------------------------

echo "\n§10 Which way a name collision went, in BOTH directions\n";

// The rule the boundary exists for, DRIVEN rather than read: we OVERWRITE a taken name and
// say so. Arm A drives it on a probe name, F on the real `try_` constructor.
//
// AND THE REVERSE COLLISION, which matters most and is the one no registration-time check
// can see. Something registering our name after our pass has no effect any assertion above
// would notice: GB holds one entry per name, the overwrite is a plain assignment, and our
// registration function returned long ago. The late re-read is what turns that into a
// record, and a status surface that could not tell the two apart would print ALL CLEAR on
// the one site that is genuinely broken.
//
// SYNTHETIC NAMES, not ours: the subject is the RULE, and asserting it on {{text}} would
// mean registering a stranger's {{text}} into the same stub §1-§8 read.

// --- A. we register OVER a taken name ---------------------------------------

$GLOBALS['bws_doing_it_wrong'] = array();

new GenerateBlocks_Register_Dynamic_Tag( array(
	'tag'    => 'bws_collision_probe',
	'title'  => 'Someone Else',
	'type'   => 'post',
	'return' => static function () { return 'theirs'; },
) );

bws_gb_register_tag( array(
	'tag'      => 'bws_collision_probe',
	'title'    => 'Ours',
	'type'     => 'post',
	'supports' => array(),
	'options'  => array(),
	'return'   => static function () { return 'ours'; },
) );

$after = GenerateBlocks_Register_Dynamic_Tag::get_tags()['bws_collision_probe'] ?? array();
assert_same( 'the taken name now holds OUR registration', 'Ours', $after['title'] ?? null );

$collisions = bws_gb_tag_name_collisions();
assert_same( 'the collision is recorded, keyed by tag name', true, isset( $collisions['bws_collision_probe'] ) );
assert_same(
	'the record says WE kept the name',
	'kept',
	$collisions['bws_collision_probe']['outcome'] ?? null
);
assert_same(
	'the record names who held it first',
	'Someone Else',
	$collisions['bws_collision_probe']['previous_title'] ?? null
);
assert_same(
	'the record locates the earlier registrar by file',
	true,
	(bool) preg_match( '~control-order-test\.php$~', (string) ( $collisions['bws_collision_probe']['previous_source'] ?? '' ) )
);

// The REPORT, not just the record. The settings-page row reads the record; a developer with
// WP_DEBUG on reads this, and it has to name the tag to be worth firing.
assert_same( 'exactly one notice fired for one collision', 1, count( $GLOBALS['bws_doing_it_wrong'] ) );
$notice = $GLOBALS['bws_doing_it_wrong'][0] ?? array( '', '', '' );

// WordPress prints the first argument as "Function %s was called incorrectly", so what goes
// there decides whether the first line of a debug log names the SITUATION or accuses our own
// code of an event it only observed. Both halves are pinned: it says what happened, and it
// names no function of ours.
assert_same( 'the notice subject names the collision', "BWS GB dynamic tag 'bws_collision_probe' collision", $notice[0] );
assert_same( 'the notice subject accuses no function of ours', false, false !== strpos( (string) $notice[0], 'bws_gb_' ) );
assert_same( 'the notice names the tag', true, false !== strpos( (string) $notice[1], 'bws_collision_probe' ) );
assert_same( 'the notice names who held it first', true, false !== strpos( (string) $notice[1], 'Someone Else' ) );

// --- B. a free name is not a collision --------------------------------------

// Without this arm every assertion above still passes if the boundary reports on EVERY
// registration.
$GLOBALS['bws_doing_it_wrong'] = array();
bws_gb_register_tag( array(
	'tag'      => 'bws_collision_probe_free',
	'title'    => 'Ours Alone',
	'type'     => 'post',
	'supports' => array(),
	'options'  => array(),
	'return'   => static function () { return 'ours'; },
) );
assert_same(
	'a free name registers',
	'Ours Alone',
	GenerateBlocks_Register_Dynamic_Tag::get_tags()['bws_collision_probe_free']['title'] ?? null
);
assert_same( 'a free name fires no notice', 0, count( $GLOBALS['bws_doing_it_wrong'] ) );
assert_same( 'a free name records no collision', false, isset( bws_gb_tag_name_collisions()['bws_collision_probe_free'] ) );

// --- C. RETIRED ------------------------------------------------------------
//
// It pointed at the template constructor's yield, which is gone: a taken `try_` name is
// overwritten like any other (arm F). The lettering below is unchanged on purpose.

// --- C2. RETIRED ------------------------------------------------------------
//
// It censused each template's term_fn/post_fn against its try_ dispatch twin, the #88
// guard. Both the descriptor keys and the constructor that read them are deleted, so there
// is nothing left to pin.

// --- C3. the `term_` family is GONE from the picker, its entries are NOT ------
//
// FW-129, 1.21.0. The two halves are asserted together because the whole claim that this
// removal is a MINOR rests on them being separable: an author's stored `{{term_text}}`
// stops resolving to a tag (half one) and stays migratable by the Migration Tool (half
// two). Either half alone passes while the release is wrong in the way that matters.
//
// The bootstrap above runs `bws_register_modifier_root_migrations()` and no constructor
// after it, which is the shipped init pass's shape since the removal — so a constructor
// call restored anywhere reachable from `bws_register_base_tags()` fails the first loop.
//
// WHAT WENT WITH THE FAMILY, and is not pinned anywhere else: the `key` control's derived
// `show_if` (built from try_use_no_key_values) had the `term_*` tags as its only live
// readers. It is not reasserted against `try_`,
// which spends the same descriptor key on its folded-slot config rather than on a flat
// `key` control.
$live_tags = \GenerateBlocks_Register_Dynamic_Tag::get_tags();
$live_term = array_values( array_filter(
	array_keys( $live_tags ),
	static function ( $tag ) { return 0 === strpos( (string) $tag, 'term_' ); }
) );
assert_same( 'no term_ tag is registered with GB any more', array(), $live_term );

// The surviving half. PINS THE ROUTE, NOT JUST THE VALUE — the expectation is read back
// out of the registry entry rather than written as the literal 'deprecated'. The entries
// are generated off the key list the bootstrap passes, so the set below is what says
// the generator never depended on the family being minted. [FW-39 D25/D26]
$term_entry_types = array();
foreach ( \BWS\DynamicTags\MigrationRegistry::get_by_type( 'tag' ) as $entry ) {
	$name = (string) ( $entry['match_tag'] ?? '' );
	if ( 0 === strpos( $name, 'term_' ) ) {
		$term_entry_types[ $name ] = $entry['gb_type'] ?? null;
	}
}
// THE NINE SHIPPED NAMES, WRITTEN OUT. Read from nowhere: a constant compared with itself, or
// with the registered template list, could drift together. `term_datetime` is the one the
// registered list would mint (FW-81 registered a `datetime` template) and no tag ever had.
$shipped_term_tags = array(
	'term_text', 'term_content', 'term_title', 'term_permalink', 'term_image',
	'term_datetime_single', 'term_datetime_range', 'term_email', 'term_phone',
);
assert_same(
	'BWS_TERM_FAMILY_TEMPLATE_KEYS is the nine shipped term_ tags',
	$shipped_term_tags,
	array_map( static function ( $key ) { return 'term_' . $key; }, BWS_TERM_FAMILY_TEMPLATE_KEYS )
);
$registered_template_keys = array_map(
	static function ( $tpl ) { return (string) ( $tpl['key'] ?? '' ); },
	\BWS\DynamicTags\TagTemplateRegistry::get_modifier_templates()
);
assert_same( 'precondition: the registered template list holds `datetime`, so the absence below is not vacuous', true, in_array( 'datetime', $registered_template_keys, true ) );
$entry_names    = array_keys( $term_entry_types );
$expected_names = $shipped_term_tags;
sort( $entry_names );
sort( $expected_names );
assert_same( 'exactly the nine shipped term_ tags have a converter entry after the family is unregistered', $expected_names, $entry_names );
assert_same( 'no term_datetime entry (no such tag ever shipped)', false, isset( $term_entry_types['term_datetime'] ) );
// The one literal, read at the OWNER: MigrationRegistry::register() force-stamps this on
// every type:'tag' entry. Without it the assertion could pass against a set of nulls.
assert_same(
	'the migration registry stamps its tag entries deprecated',
	array( 'deprecated' ),
	array_values( array_unique( $term_entry_types ) )
);
// The settings page's Retired box: the family is unregistered, so no entry may read live.
// The bootstrap above is a COPY of the shipped call, so the shipped file is checked too.
$term_live = array();
foreach ( \BWS\DynamicTags\MigrationRegistry::get_by_type( 'tag' ) as $entry ) {
	if ( 0 === strpos( (string) ( $entry['match_tag'] ?? '' ), 'term_' ) && \BWS\DynamicTags\MigrationRegistry::is_entry_live( $entry ) ) {
		$term_live[] = $entry['match_tag'];
	}
}
assert_same( 'no term_ entry reads live (settings page lists them under Retired)', array(), $term_live );
assert_same(
	'the shipped term_ migrations call passes lifecycle retired',
	1,
	preg_match(
		"~bws_register_modifier_root_migrations\(\s*'term',\s*'term',\s*BWS_TERM_FAMILY_TEMPLATE_KEYS,\s*array\([^)]*'lifecycle'\s*=>\s*'retired'~",
		(string) file_get_contents( $root . '/bws-gb-dynamic-tags-extensions.php' )
	)
);

// --- C4. the `hidden` seam on the registration boundary ---------------------

// `hidden => true` is the declaration; a bare `visibility => false` is not (email, phone and
// the try_ templates already pass visibility as a context-gate array). The boundary hands GB
// `visibility => false` with no `hidden` key, and the record carries the flag either way.
$seam_base = array(
	'title'    => 'Seam probe',
	'type'     => 'post',
	'supports' => array(),
	'options'  => array(),
	'return'   => static function () { return 'x'; },
);
bws_gb_register_tag( $seam_base + array( 'tag' => 'seam_hidden', 'hidden' => true ) );
bws_gb_register_tag( $seam_base + array( 'tag' => 'seam_listed' ) );
bws_gb_register_tag( $seam_base + array( 'tag' => 'seam_gated', 'visibility' => array( 'context' => 'x' ) ) );
$seam_gb  = GenerateBlocks_Register_Dynamic_Tag::get_tags();
$seam_rec = bws_gb_tags_we_registered();
assert_same( 'hidden => true hands GB visibility false', false, $seam_gb['seam_hidden']['visibility'] ?? null );
assert_same( 'and strips the hidden key from the args GB stores', false, array_key_exists( 'hidden', $seam_gb['seam_hidden'] ) );
assert_same( 'the record carries hidden true', true, $seam_rec['seam_hidden']['hidden'] ?? null );
assert_same( 'a call without it records hidden false', false, $seam_rec['seam_listed']['hidden'] ?? null );
assert_same( 'and passes no visibility of its own', false, array_key_exists( 'visibility', $seam_gb['seam_listed'] ) );
assert_same(
	'a context-gate visibility array is not the declaration: kept as given, recorded not hidden',
	array( array( 'context' => 'x' ), false ),
	array( $seam_gb['seam_gated']['visibility'] ?? null, $seam_rec['seam_gated']['hidden'] ?? null )
);
assert_same(
	'the record keeps tag, title and return beside hidden',
	array( 'seam_hidden', 'Seam probe', true ),
	array( $seam_rec['seam_hidden']['tag'] ?? null, $seam_rec['seam_hidden']['title'] ?? null, isset( $seam_rec['seam_hidden']['return'] ) )
);

// --- C5. the settings-page marker over that record --------------------------

// bws_gb_registration_marker() is the pure decision the Deprecated/Retired rows print. It is
// driven here by the real record and GB's real (stub) registry, so the three states a row can
// show and the collision pointer are each produced, not read off the code.
$mk_gb = GenerateBlocks_Register_Dynamic_Tag::get_tags();
assert_same(
	'a name we registered hidden and still hold reads hidden',
	'hidden',
	bws_gb_registration_marker( $seam_rec['seam_hidden'] ?? null, $mk_gb['seam_hidden'] ?? null )
);
assert_same(
	'a name we registered listed and still hold reads listed',
	'listed',
	bws_gb_registration_marker( $seam_rec['seam_listed'] ?? null, $mk_gb['seam_listed'] ?? null )
);
assert_same(
	'a name we never registered reads migration-only, whatever GB holds under it',
	array( 'migration-only', 'migration-only' ),
	array(
		bws_gb_registration_marker( null, null ),
		bws_gb_registration_marker( null, array( 'return' => 'someone_elses' ) ),
	)
);
assert_same(
	'a name we registered that GB now holds under another callable points at the conflicts block',
	'other-registrar',
	bws_gb_registration_marker( $seam_rec['seam_hidden'] ?? null, array( 'return' => static function () { return 'theirs'; } ) )
);
assert_same(
	'a name we registered that GB no longer holds at all counts as lost too',
	'other-registrar',
	bws_gb_registration_marker( $seam_rec['seam_listed'] ?? null, null )
);

// --- C6. the multi-attempt setting HIDES the `try_` family, never unregisters it ----
//
// Unchecked, the family leaves the picker and keeps rendering: GB replaces only a registered
// tag, so an unregistered `try_` prints its stored string as literal braces. Driven through
// the real setting read (SettingsPage's cached option), on the real constructor.
$try_names = array_values( array_filter(
	array_keys( $registered ),
	static function ( $t ) { return 0 === strpos( (string) $t, 'try_' ); }
) );
$try_hidden_of = static function () use ( $try_names ) {
	$rec = bws_gb_tags_we_registered();
	return array_values( array_filter( $try_names, static function ( $t ) use ( $rec ) { return ! empty( $rec[ $t ]['hidden'] ); } ) );
};
assert_same( 'precondition: the bootstrap pass registered try_ tags', true, count( $try_names ) > 5 );
assert_same(
	'setting on: only the try_ forms of the hidden templates are hidden',
	array( 'try_datetime_single', 'try_datetime_range' ),
	$try_hidden_of()
);
assert_same(
	'setting on: try_email and try_phone carry their base tag\'s tagName gate',
	array( $registered['email']['visibility'] ?? 'none', $registered['phone']['visibility'] ?? 'none' ),
	array( $registered['try_email']['visibility'] ?? null, $registered['try_phone']['visibility'] ?? null )
);

$settings_prop = new ReflectionProperty( \BWS\DynamicTags\Admin\SettingsPage::class, 'settings' );
$settings_prop->setAccessible( true );
$settings_prop->setValue( null, array( 'modifiers' => array( 'try' => false ) ) );
$GLOBALS['bws_doing_it_wrong'] = array();
\BWS\DynamicTags\TagTemplateRegistry::generate_base_try_tags();
$off_gb = GenerateBlocks_Register_Dynamic_Tag::get_tags();

assert_same( 'setting off: every try_ tag is still registered, so stored tags render', $try_names, array_values( array_intersect( $try_names, array_keys( $off_gb ) ) ) );
assert_same( 'setting off: every try_ tag is hidden', $try_names, $try_hidden_of() );
assert_same(
	'setting off: GB holds visibility false on every try_ tag, replacing the tagName gate',
	array(),
	array_values( array_filter( $try_names, static function ( $t ) use ( $off_gb ) { return false !== ( $off_gb[ $t ]['visibility'] ?? null ); } ) )
);
assert_same( 'registering our own names again is not a collision', 0, count( $GLOBALS['bws_doing_it_wrong'] ) );

$settings_prop->setValue( null, null );
\BWS\DynamicTags\TagTemplateRegistry::generate_base_try_tags();
assert_same(
	'setting back on: listed again, the hidden templates still hidden',
	array( 'try_datetime_single', 'try_datetime_range' ),
	$try_hidden_of()
);
assert_same(
	'and try_email\'s gate is back',
	$registered['try_email']['visibility'] ?? 'none',
	GenerateBlocks_Register_Dynamic_Tag::get_tags()['try_email']['visibility'] ?? null
);

// --- D. the late re-read is quiet while every name is still ours ------------

// The negative arm for the reverse direction, run over the whole real registration rather
// than over a probe: every tag §1-§8 read, each still holding the callable we handed GB.
$GLOBALS['bws_doing_it_wrong'] = array();
bws_gb_recheck_tag_ownership();
assert_same( 'the late re-read fires nothing while every name is still ours', 0, count( $GLOBALS['bws_doing_it_wrong'] ) );
assert_same(
	'and records nothing lost',
	0,
	count( array_filter(
		bws_gb_tag_name_collisions(),
		static function ( $c ) { return 'lost' === ( $c['outcome'] ?? '' ); }
	) )
);

// --- E. we LOSE a name to a later registrar ---------------------------------

bws_gb_register_tag( array(
	'tag'      => 'bws_takeover_probe',
	'title'    => 'Ours To Lose',
	'type'     => 'post',
	'supports' => array(),
	'options'  => array(),
	'return'   => static function () { return 'ours'; },
) );

$GLOBALS['bws_doing_it_wrong'] = array();

// Two names taken over at once: one we had registered cleanly, and one we had already
// registered OVER somebody. The second is what makes the merge rule observable — the record
// has to end up saying we lost it without losing who held it before us.
new GenerateBlocks_Register_Dynamic_Tag( array(
	'tag'    => 'bws_takeover_probe',
	'title'  => 'Late Stranger',
	'type'   => 'post',
	'return' => static function () { return 'theirs'; },
) );
new GenerateBlocks_Register_Dynamic_Tag( array(
	'tag'    => 'bws_collision_probe',
	'title'  => 'Third Plugin',
	'type'   => 'post',
	'return' => static function () { return 'theirs too'; },
) );

// THE EVENT ITSELF IS SILENT. That is the whole reason the late re-read exists, and it is
// worth one assertion: nothing is reported at the moment our tag stops being ours.
assert_same( 'nothing is reported at the moment a name is taken over', 0, count( $GLOBALS['bws_doing_it_wrong'] ) );

bws_gb_recheck_tag_ownership();

$lost = bws_gb_tag_name_collisions()['bws_takeover_probe'] ?? array();
assert_same( 'the late re-read records the name as lost', 'lost', $lost['outcome'] ?? null );
assert_same( 'the record names who holds it now', 'Late Stranger', $lost['later_title'] ?? null );
assert_same(
	'the record locates the later registrar by file',
	true,
	(bool) preg_match( '~control-order-test\.php$~', (string) ( $lost['later_source'] ?? '' ) )
);

// The merge: a name we had kept and then lost reads as LOST, and still names the registrar
// we took it from. Dropping either half would misdescribe a three-way contest.
$merged = bws_gb_tag_name_collisions()['bws_collision_probe'] ?? array();
assert_same( 'a kept name that is later taken over reads as lost', 'lost', $merged['outcome'] ?? null );
assert_same( 'and still names who held it before us', 'Someone Else', $merged['previous_title'] ?? null );
assert_same( 'while naming who holds it now', 'Third Plugin', $merged['later_title'] ?? null );

// THE READER-FACING HALF OF THE MERGE. The record keeping both pairs is worth nothing if
// every surface picks one, which is what both of them did until 2026-08-26 -- the report
// sentences chose by outcome and the settings block chose again, in its own copy of the
// mapping. bws_gb_collision_other_parties() is now the only place that choice is made, and
// it hands back BOTH parties, so a three-way contest can read as one: who held the name
// before us, and who holds it now.
$merged_parties = bws_gb_collision_other_parties( $merged );
assert_same( 'a merged record names the party who held the name BEFORE us', 'Someone Else', $merged_parties['before']['title'] ?? null );
assert_same( 'and the party who holds it now', 'Third Plugin', $merged_parties['after']['title'] ?? null );
assert_same( 'with the takeover as the subject its outcome is about', 'after', $merged_parties['subject'] ?? null );
assert_same(
	'and it locates the earlier holder by file too, not only the current one',
	true,
	(bool) preg_match( '~control-order-test\.php$~', (string) ( $merged_parties['before']['source'] ?? '' ) )
);

// The negative arm, and the one that makes the pair mean anything: a name we lost WITHOUT
// ever having taken it from anybody has no earlier party and must not invent one. Presence
// of the field pair separates the two, not whether it happens to be empty.
$plain_parties = bws_gb_collision_other_parties( bws_gb_tag_name_collisions()['bws_takeover_probe'] ?? array() );
assert_same( 'a plain takeover names nobody before us', null, array_key_exists( 'before', $plain_parties ) ? $plain_parties['before'] : 'absent' );
assert_same( 'and still names who took it', 'Late Stranger', $plain_parties['after']['title'] ?? null );

assert_same( 'exactly two notices fired, for the two lost names', 2, count( $GLOBALS['bws_doing_it_wrong'] ) );

$subjects = array_map( static function ( $n ) { return (string) $n[0]; }, $GLOBALS['bws_doing_it_wrong'] );
sort( $subjects );
assert_same(
	'each losing notice names the situation and its tag',
	array( "BWS GB dynamic tag 'bws_collision_probe' taken over", "BWS GB dynamic tag 'bws_takeover_probe' taken over" ),
	$subjects
);

// The two directions must not read alike. A reader who cannot tell them apart cannot act:
// on a collision we won, the other plugin's author is the person to tell; on one we lost,
// our own tag has stopped rendering on pages already using it.
assert_same(
	'a losing subject is not a winning subject',
	false,
	in_array( "BWS GB dynamic tag 'bws_takeover_probe' collision", $subjects, true )
);

$lost_notice = '';
foreach ( $GLOBALS['bws_doing_it_wrong'] as $n ) {
	if ( false !== strpos( (string) $n[0], 'bws_takeover_probe' ) ) {
		$lost_notice = (string) $n[1];
	}
}
assert_same( 'the losing message names who took the name', true, false !== strpos( $lost_notice, 'Late Stranger' ) );
assert_same( 'the losing message says the blocks already using the tag are affected', true, false !== strpos( $lost_notice, 'already using this tag' ) );
assert_same( 'the losing message does not claim we registered over anyone', false, false !== strpos( $lost_notice, 'has registered over it' ) );

// --- E2. the report speaks ONCE per direction, not once per call ------------

// The record has been deduped by tag since it was built; the NOTICE channel was not, and a
// duplicate is noise in the one channel a developer reads. This drives both halves of the
// key on ONE name: re-registering over the same taken name says the same true sentence a
// second time and must not, while a change of DIRECTION on that same name is a different
// event and must still speak. A key of tag alone would pass the first half and swallow the
// second, which is the takeover -- the direction that matters most.
$dedupe_probe = 'bws_dedupe_probe';
$GLOBALS['bws_doing_it_wrong'] = array();

new GenerateBlocks_Register_Dynamic_Tag( array(
	'tag'    => $dedupe_probe,
	'title'  => 'First Holder',
	'type'   => 'post',
	'return' => static function () { return 'theirs'; },
) );

$dedupe_args = array(
	'tag'      => $dedupe_probe,
	'title'    => 'Ours',
	'type'     => 'post',
	'supports' => array(),
	'options'  => array(),
	'return'   => static function () { return 'ours'; },
);

bws_gb_register_tag( $dedupe_args );
bws_gb_register_tag( $dedupe_args );
assert_same( 'registering over the same taken name twice reports once', 1, count( $GLOBALS['bws_doing_it_wrong'] ) );
assert_same( 'and the record still names the stranger, not us', 'First Holder', bws_gb_tag_name_collisions()[ $dedupe_probe ]['previous_title'] ?? null );

new GenerateBlocks_Register_Dynamic_Tag( array(
	'tag'    => $dedupe_probe,
	'title'  => 'Later Holder',
	'type'   => 'post',
	'return' => static function () { return 'theirs too'; },
) );

// Every other name we registered is either still ours or has already been reported lost, so
// this re-read can only speak about the one name whose direction just changed.
bws_gb_recheck_tag_ownership();
assert_same( 'but a change of direction on that same name still speaks', 2, count( $GLOBALS['bws_doing_it_wrong'] ) );
assert_same(
	'and it is the takeover that spoke second',
	"BWS GB dynamic tag '{$dedupe_probe}' taken over",
	$GLOBALS['bws_doing_it_wrong'][1][0] ?? null
);

// --- F. a taken `try_` name is OVERWRITTEN and reported, like a base tag's ----
//
// Driven on the real constructor against a real `try_` name a stranger has taken. It runs
// LAST on purpose: taking a real try_ name away from us is exactly what arms D and E would
// otherwise have read as a loss of ours.
//
// The stranger's tag loses the name, because yielding would send every stored block naming
// it through the stranger's callback with nothing on the site saying so. Listed or hidden
// makes no difference: hidden exists to keep stored content rendering.
//
// IT ALSO MEASURES THE RE-ENTRY GUARD, which is why re-running the whole constructor is the
// right shape rather than a probe family. Every other try_ name is still ours from §1's pass,
// so a boundary that only asked "is this name taken" would report nine collisions with
// ourselves. Silence on those nine is the assertion; one notice for the one genuinely taken
// is the other half.

$GLOBALS['bws_doing_it_wrong'] = array();

new GenerateBlocks_Register_Dynamic_Tag( array(
	'tag'    => 'try_text',
	'title'  => 'Stranger Fallback',
	'type'   => 'post',
	'return' => static function () { return 'theirs'; },
) );

\BWS\DynamicTags\TagTemplateRegistry::generate_base_try_tags();

assert_same(
	'the try_ constructor TAKES a name already taken',
	'Try: Text (meta/option fields, titles/names, fixed input)',
	GenerateBlocks_Register_Dynamic_Tag::get_tags()['try_text']['title'] ?? null
);
assert_same( 'exactly one notice fired, for the one name a stranger held', 1, count( $GLOBALS['bws_doing_it_wrong'] ) );
assert_same(
	'and it is the base-tag collision notice, on the try_ name',
	"BWS GB dynamic tag 'try_text' collision",
	$GLOBALS['bws_doing_it_wrong'][0][0] ?? null
);
assert_same( 'the notice names who held it first', true, false !== strpos( (string) ( $GLOBALS['bws_doing_it_wrong'][0][1] ?? '' ), 'Stranger Fallback' ) );

$try_kept = bws_gb_tag_name_collisions()['try_text'] ?? array();
assert_same( 'the record says WE kept the name', 'kept', $try_kept['outcome'] ?? null );
assert_same( 'the record names who held it first', 'Stranger Fallback', $try_kept['previous_title'] ?? null );
assert_same(
	'the record locates the holder by file',
	true,
	(bool) preg_match( '~control-order-test\.php$~', (string) ( $try_kept['previous_source'] ?? '' ) )
);
assert_same( 'and carries our title', 'Try: Text (meta/option fields, titles/names, fixed input)', $try_kept['title'] ?? null );

// The guard, stated as the thing it prevents: re-entering the constructor must not report a
// collision with a name we already hold.
assert_same(
	'no other try_ name records a collision',
	array(),
	array_values( array_filter(
		array_keys( bws_gb_tag_name_collisions() ),
		static function ( $t ) { return 'try_text' !== $t && 0 === strpos( (string) $t, 'try_' ); }
	) )
);

// And the re-entry once the name is ours again: the constructor runs a third time, finds
// try_text holding our own callable, and says nothing further.
\BWS\DynamicTags\TagTemplateRegistry::generate_base_try_tags();
assert_same( 'a re-entered constructor reports nothing more', 1, count( $GLOBALS['bws_doing_it_wrong'] ) );

// The same rule when the setting hides the family: a hidden try_ tag takes the name too.
$GLOBALS['bws_doing_it_wrong'] = array();
new GenerateBlocks_Register_Dynamic_Tag( array(
	'tag'    => 'try_title',
	'title'  => 'Stranger Title',
	'type'   => 'post',
	'return' => static function () { return 'theirs'; },
) );
$settings_prop->setValue( null, array( 'modifiers' => array( 'try' => false ) ) );
\BWS\DynamicTags\TagTemplateRegistry::generate_base_try_tags();
$settings_prop->setValue( null, null );
assert_same(
	'a HIDDEN try_ tag takes a taken name too, and reports it',
	array( 'Try: Title/Name (posts, terms, users, archives, site)', 'kept', 1 ),
	array(
		GenerateBlocks_Register_Dynamic_Tag::get_tags()['try_title']['title'] ?? null,
		bws_gb_tag_name_collisions()['try_title']['outcome'] ?? null,
		count( $GLOBALS['bws_doing_it_wrong'] ),
	)
);

// ---------------------------------------------------------------------------

// The merged datetime tag's key is the read control's option, and try_datetime carries the very
// same definition (FW-81): a second spelling would be two controls for one wire. Its Type filter
// opens on a group the page really inlines, or the control would preset a filter listing nothing.
$dt_key = bws_get_base_datetime_options()['key'];
assert_same( 'datetime: key is the read control', 'bws-datetime-reads', $dt_key['type'] );
assert_same( 'try_datetime: registers no tag-level `key` or `use` (each slot carries its read)', array(), array_values( array_intersect( array( 'key', 'use' ), array_keys( bws_get_datetime_template_options() ) ) ) );
// The definition rides slot A fold config (what each slot card mounts): the base tag own, but for the one label only a slot has.
assert_same( 'try_datetime: slot A fold ships the base tag read control definition, plus the slot-only same label', array( $dt_key, true ), array( array_diff_key( $registered['try_datetime']['options']['A']['fold']['readsOption'] ?? array(), array( 'sameLabel' => 0 ) ), ! empty( $registered['try_datetime']['options']['A']['fold']['readsOption']['sameLabel'] ) ) );
assert_same( 'try_per_slot_reads is set by try_datetime and by no other template', true, array( 'datetime' ) === array_column( array_filter( \BWS\DynamicTags\TagTemplateRegistry::get_modifier_templates(), static fn( $t ) => ! empty( $t['try_per_slot_reads'] ) ), 'key' ) );
assert_same( 'datetime: the control stops offering Add at the most reads the normalizer takes', BWS_DATETIME_MAX_READS, $dt_key['max'] );
assert_same( 'datetime: a non-empty heading for every read the control offers', true, count( array_filter( $dt_key['entryLabels'], 'strlen' ) ) >= BWS_DATETIME_MAX_READS );
// The notices name what the reads cannot show (datetime-read-control-test.js §D10): each is a
// [ one, many ] pair the control fills with the field names at its one `%s`.
// The wording is the approved text, held here so an edit to the PHP fails by name (the JS
// harness reads its own copy and cannot see this definition).
assert_same( 'datetime: surplusNotice is the approved wording', array(
	'Field %s has no read to use it and will be removed on your next change here.',
	'Fields %s have no read to use them and will be removed on your next change here.',
), $dt_key['surplusNotice'] ?? null );
assert_same( 'datetime: extraNotice is the approved wording', array(
	'A read combines one date and one time field only, so %s is ignored.',
	'A read combines one date and one time field only, so %s are ignored.',
), $dt_key['extraNotice'] ?? null );
// The per-read select offers what the `use` enum lists and nothing else, field row first, and only
// the post dates are limited to a kind (the verb result reads no other source's dates).
$dt_use = bws_get_base_datetime_options()['use'];
assert_same( 'datetime: the read control offers exactly the values `use` lists, in order', array_column( $dt_use['options'], 'value' ), array_column( $dt_key['reads'], 'value' ) );
assert_same( 'datetime: the first read row is the stripped default `use` (a field read)', bws_use_stripped_default( 'datetime' ), $dt_key['reads'][0]['value'] );
assert_same( 'datetime: only published and modified are limited to a source kind, and only to post', array( 'published' => array( 'post' ), 'modified' => array( 'post' ) ), array_column( array_filter( $dt_key['reads'], function ( $r ) { return isset( $r['kinds'] ); } ), 'kinds', 'value' ) );
assert_same( 'datetime: its Type filter opens on a group that exists', true, in_array( $dt_key['typeDefault'], array_column( bws_field_type_groups(), 'value' ), true ) );
assert_same( 'datetime: the old field options are not registered on the merged tag', array(), array_values( array_intersect( array( 'timeKey', 'startKey', 'startTimeKey', 'endKey', 'endTimeKey' ), array_keys( bws_get_base_datetime_options() ) ) ) );

// The OLD tags carry the same control on `key` so their modal shows the reads the mount
// rewrite produced, and keep their old options registered beside it. They read no `use`, so the
// control offers the field row only, and a read count the family can use.
foreach ( array(
	'datetime_single' => array( 'single', 1, bws_get_base_datetime_single_options(), array( 'timeKey' ) ),
	'datetime_range'  => array( 'range', BWS_DATETIME_MAX_READS, bws_get_base_datetime_range_options(), array( 'startKey', 'startTimeKey', 'endKey', 'endTimeKey' ) ),
) as $old_tag => list( $family, $max, $old_opts, $old_names ) ) {
	assert_same( "{$old_tag}: key is the read control, naming its family", array( 'bws-datetime-reads', $family, $max ), array( $old_opts['key']['type'], $old_opts['key']['legacy'], $old_opts['key']['max'] ) );
	assert_same( "{$old_tag}: the control offers the field row only (the old tags read no use)", array( 'key' ), array_column( $old_opts['key']['reads'], 'value' ) );
	assert_same( "{$old_tag}: the old field options stay registered", array(), array_values( array_diff( $old_names, array_keys( $old_opts ) ) ) );
	assert_same( "{$old_tag}: no use option", false, isset( $old_opts['use'] ) );
}
assert_same( 'the merged tag\'s key names no legacy family', false, isset( $dt_key['legacy'] ) );

// The `try_` forms of the old tags carry the very same definition as their base tag (the rewrite
// is one rule, so two spellings of the control would be two answers), keep the old options
// registered beside it, and leave `key` a TAG-level option: never a slot axis the fold migrator
// would move into attempt A.
foreach ( array(
	'try_datetime_single' => array( 'single', array( 'timeKey' ) ),
	'try_datetime_range'  => array( 'range', array( 'startKey', 'startTimeKey', 'endKey', 'endTimeKey' ) ),
) as $try_tag => list( $family, $old_names ) ) {
	$try_opts = $registered[ $try_tag ]['options'] ?? array();
	// The registration pass stamps its own `_group` markers on the stored option; the definition is the rest.
	assert_same( "{$try_tag}: key is the old tag's read control, same definition", bws_get_datetime_legacy_reads_option( $family ), array_filter( $try_opts['key'] ?? array(), function ( $k ) { return 0 !== strpos( $k, '_' ); }, ARRAY_FILTER_USE_KEY ) );
	assert_same( "{$try_tag}: the old field options stay registered", array(), array_values( array_diff( $old_names, array_keys( $try_opts ) ) ) );
	assert_same( "{$try_tag}: no use option", false, isset( $try_opts['use'] ) );
	// What the editor's fold mount migrator may fold: none of the datetime keys, `key` included.
	$flat_axes = $try_opts['A']['fold']['flatAxes'] ?? null;
	assert_same( "{$try_tag}: the fold's flat axes name no datetime key", array(), is_array( $flat_axes ) ? array_values( array_intersect( $flat_axes, array_merge( array( 'key', 'timeKey' ), $old_names ) ) ) : array( '(no flatAxes)' ) );
}
foreach ( array( 'datetime_single', 'datetime_range' ) as $tpl_key ) {
	$tpl = \BWS\DynamicTags\TagTemplateRegistry::get_modifier_templates()[ $tpl_key ] ?? array();
	assert_same( "{$tpl_key}: `key` is tag-level on its try_ form (no per-slot read axis)", array(), \BWS\DynamicTags\TagTemplateRegistry::try_slot_axes( $tpl )['slot_read'] );
}

// A media root fixes the read, so the base `{{image}}` hides `use` and `key` under one (FW-197,
// spec 12). The condition is evaluated by editor-conditional-options.js (`not_chain_root:`);
// this pins that the registration SAYS it, built off the one list of such roots.
$img_opts = $registered['image']['options'] ?? array();
$hide_media = 'not_chain_root:' . implode( ',', BWS_FOLD_FIXED_READ_ROOTS );
assert_same( '`image`: use is hidden under a fixed-read root', $hide_media, $img_opts['use']['show_if']['src'] ?? null );
assert_same( '`image`: key is hidden under a fixed-read root', $hide_media, $img_opts['key']['show_if']['src'] ?? null );
assert_same( '`image`: use keeps its srcTermIn condition', 'empty', $img_opts['use']['show_if']['srcTermIn'] ?? null );
assert_same( '`image`: key keeps its featured condition', 'not:featured', $img_opts['key']['show_if']['use'] ?? null );
assert_same( '`text`: no fixed-read root is offered, so use carries no such condition', false, isset( $registered['text']['options']['use']['show_if']['src'] ) );

// ---------------------------------------------------------------------------

echo "\n";
if ( $failures ) {
	echo "FAILED: {$failures} of {$count}\n";
	exit( 1 );
}
echo "PASSED: {$count}/{$count}\n";
exit( 0 );
