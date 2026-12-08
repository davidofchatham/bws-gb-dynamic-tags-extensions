<?php
/**
 * Standalone unit harness for TagConverter::migrate_string() (FW-73).
 *
 * migrate_string() is the shared rewriter: the two loops that used to sit inside
 * migrate_post() (deprecated tag renames, then option migrations, both passing the
 * ownership guard) behind a string-in, string-out seam. This drives it directly, on one
 * string holding a tag rename, an option migration and an ownership-declined tag, and
 * checks all four returned fields. The real files are loaded and only WordPress and GB are
 * stubbed. The MS sections use synthetic migration entries so a registration change elsewhere
 * cannot move them.
 *
 * §MF IS THE OPPOSITE ON PURPOSE. It reads fold-test-matrix.md and holds each Migrated cell to
 * what migrate_string() writes for the Legacy cell under the SHIPPED registrations, so it runs
 * last, after the real registration passes. A table qualifies when one header cell starts
 * with `Legacy` and one is `Migrated`.
 *
 * WHAT A PASS HERE DOES NOT PROVE. That migrate_post() routes through the function, and
 * that the post write around it is unchanged: converter-ownership-test.php §O7 holds the
 * routing, and the testbed's verify-migration.php holds the write.
 *
 * Run:  php tools/test/migrate-string-test.php   (exit 0 = pass, 1 = fail)
 *
 * @package BWS_Dynamic_Tags
 */

error_reporting( E_ALL & ~E_DEPRECATED );

define( 'ABSPATH', __DIR__ );

if ( ! function_exists( '__' ) ) {
	function __( $s, $d = null ) { return $s; }
}
if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $s, $d = null ) { return $s; }
}
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $name, $default = false ) { return $default; }
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value ) { return $value; }
}
foreach ( array( 'add_action', 'add_filter', 'do_action', 'register_rest_route' ) as $fn ) {
	if ( ! function_exists( $fn ) ) {
		eval( "function {$fn}() { return null; }" );
	}
}
if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $k ) { return strtolower( preg_replace( '/[^a-zA-Z0-9_\-]/', '', (string) $k ) ); }
}
if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $d, $f = 0 ) { return json_encode( $d, $f ); }
}

// What §MF's registration passes need of GB.
class GenerateBlocks_Register_Dynamic_Tag {
	public static array $tags = array();
	public function __construct( $args ) { self::$tags[ $args['tag'] ] = $args; }
	public static function get_tags() { return self::$tags; }
}
class GenerateBlocks_Dynamic_Tags {}
class GenerateBlocks_Dynamic_Tag_Callbacks {
	public static function output( $v, $o = array(), $i = null ) { return $v; }
}

$root = dirname( __DIR__, 2 );
define( 'BWS_DYNAMIC_TAGS_PATH', $root . '/' );
require $root . '/includes/helpers/slot-fold.php'; // bws_slot_ordinal_num(), which the key parser reads.
require $root . '/includes/helpers/serialization-order.php';
require $root . '/includes/helpers/gb-output-boundary.php';
require $root . '/includes/helpers/gb-registration-boundary.php';
require $root . '/includes/helpers/converter-ownership.php';
require $root . '/includes/classes/class-migration-registry.php';
require $root . '/includes/classes/admin/class-tag-converter.php';

// The collisions this harness declares: names another plugin took. How one is detected is
// control-order-test.php's; here it is only the fact the guard reads.
foreach ( array( 'ms_held', 'ms_held_drop' ) as $held_name ) {
	bws_gb_tag_name_collisions( array( 'tag' => $held_name, 'outcome' => 'lost', 'title' => '' ) );
}

use BWS\DynamicTags\Admin\TagConverter;
use BWS\DynamicTags\MigrationRegistry;

$failures = 0;
$count    = 0;

function assert_eq( string $label, $expected, $actual ): void {
	global $failures, $count;
	$count++;
	if ( $expected === $actual ) {
		echo "  ok   {$label}\n";
		return;
	}
	$failures++;
	echo "  FAIL {$label}\n";
	echo '       expected: ' . var_export( $expected, true ) . "\n";
	echo '       actual:   ' . var_export( $actual, true ) . "\n";
}

// A tag rename, an option migration, and a rename whose name the guard refuses.
MigrationRegistry::register( array(
	'type'               => 'tag',
	'match_tag'          => 'ms_old',
	'new_tag'            => 'ms_new',
	'transform_callback' => static fn ( string $s ): string => str_replace( '{{ms_old', '{{ms_new', $s ),
) );
MigrationRegistry::register( array(
	'type'               => 'tag',
	'match_tag'          => 'ms_held',
	'new_tag'            => 'ms_held_new',
	'transform_callback' => static fn ( string $s ): string => str_replace( '{{ms_held', '{{ms_held_new', $s ),
) );
MigrationRegistry::register( array(
	'type'               => 'option',
	'match_tag'          => 'ms_base',
	'match_options'      => array( 'legacy' ),
	'transform_callback' => static fn ( string $s ): string => str_replace( 'legacy:', 'key:', $s ),
) );

echo "MS1 — one string, every field\n";

$in  = 'A {{ms_old use:x}} B {{ms_base legacy:v}} C {{ms_held use:y}} D';
$out = TagConverter::migrate_string( $in );

$keys = array_keys( $out );
sort( $keys );
assert_eq( 'MS1.1 returns exactly the four fields', array( 'content', 'declined', 'option_count', 'tag_count' ), $keys );
assert_eq( 'MS1.2 content: rename and option migration applied, declined tag left byte-identical',
	'A {{ms_new use:x}} B {{ms_base key:v}} C {{ms_held use:y}} D', $out['content'] );
assert_eq( 'MS1.3 tag_count counts the accepted rename only', 1, $out['tag_count'] );
assert_eq( 'MS1.4 option_count counts the option migration', 1, $out['option_count'] );
assert_eq( 'MS1.5 declined: tag name to ownership reason, one entry', array( 'ms_held' => 'name_not_ours' ), $out['declined'] );

echo "\nMS2 — nothing to do\n";

$none = TagConverter::migrate_string( 'plain {{unrelated}} text' );
assert_eq( 'MS2.1 untouched content, zero counts, nothing declined',
	array( 'content' => 'plain {{unrelated}} text', 'tag_count' => 0, 'option_count' => 0, 'declined' => array() ), $none );

echo "\nMS3 — drop_unrecognized_options: the entry opts out of the unknown-options refusal\n";

// `css_handling` is in nobody's vocabulary; `key` is. Same input, three entries: flagged
// (declarative pipeline), flagged (transform_callback, which overrides that pipeline whole),
// and unflagged. A flagged entry on a name another plugin holds (`ms_held_drop`) must still refuse.
MigrationRegistry::register( array(
	'type'                      => 'tag',
	'match_tag'                 => 'ms_drop',
	'new_tag'                   => 'ms_drop_new',
	'drop_unrecognized_options' => true,
) );
MigrationRegistry::register( array(
	'type'                      => 'tag',
	'match_tag'                 => 'ms_drop_cb',
	'new_tag'                   => 'ms_drop_cb_new',
	'drop_unrecognized_options' => true,
	'transform_callback'        => static fn ( string $s ): string => str_replace( '{{ms_drop_cb', '{{ms_drop_cb_new', $s ),
) );
MigrationRegistry::register( array(
	'type'               => 'tag',
	'match_tag'          => 'ms_keep',
	'new_tag'            => 'ms_keep_new',
) );
MigrationRegistry::register( array(
	'type'                      => 'tag',
	'match_tag'                 => 'ms_held_drop',
	'new_tag'                   => 'ms_held_drop_new',
	'drop_unrecognized_options' => true,
) );

$drop = TagConverter::migrate_string( '{{ms_drop key:v|css_handling:strip}} {{ms_drop_cb key:v|css_handling:strip}}' );
assert_eq( 'MS3.1 flagged entries convert and lose the unrecognized key, declarative and callback alike',
	'{{ms_drop_new key:v}} {{ms_drop_cb_new key:v}}', $drop['content'] );
assert_eq( 'MS3.2 …and nothing is declined', array(), $drop['declined'] );

$keep = TagConverter::migrate_string( '{{ms_keep key:v|css_handling:strip}}' );
assert_eq( 'MS3.3 an unflagged entry is untouched: the same input is still refused as unknown_options',
	array( 'content' => '{{ms_keep key:v|css_handling:strip}}', 'declined' => array( 'ms_keep' => 'unknown_options' ) ),
	array( 'content' => $keep['content'], 'declined' => $keep['declined'] ) );

$held = TagConverter::migrate_string( '{{ms_held_drop key:v|css_handling:strip}}' );
assert_eq( 'MS3.4 a flagged entry on a contested name still refuses: the flag touches keys, not ownership',
	array( '{{ms_held_drop key:v|css_handling:strip}}', array( 'ms_held_drop' => 'name_not_ours' ) ),
	array( $held['content'], $held['declined'] ) );

// An escaped pipe belongs to its value, as GB's parse_options() reads it.
$pipe = \BWS\DynamicTags\MigrationRegistry::parse_tag_string( '{{email key:email|subject:Quote \\| Sales|noLink}}' );
assert_eq( 'MS-pipe: `\|` does not split the value',
	array( 'email', array( 'key' => 'email', 'subject' => 'Quote \\| Sales', 'noLink' => true ) ),
	$pipe );

echo "\nMF — fold matrix: each Migrated cell is what the converter writes\n";

// The plugin's own load order, then the registration passes as bws_dynamic_tags_register_all()
// runs them: stub-only templates gave wrong try_ output.
require $root . '/autoload.php';
foreach ( array(
	'rest/field-discovery',
	'helpers/image-helpers',
	'helpers/traversal-pipeline',
	'helpers/field-helpers',
	'helpers/link-helpers',
	'helpers/preview-helpers',
	'helpers/content-helpers',
	'helpers/datetime-helpers',
	'helpers/taxonomy-helpers',
	'helpers/join-helpers',
	'helpers/registration-helpers',
	'helpers/slot-fold-compile',
	'helpers/slot-fold-migrate',
	'tags/base-shared',
	'tags/base-tags',
	'tags/content-tags',
	'tags/image-tags',
	'tags/datetime-tags',
	'tags/email-tags',
	'tags/phone-tags',
	'tags/table-tags',
	'tags/fn-tags',
	'tags/taxonomy-tags',
	'tags/deprecated-tags',
) as $rel ) {
	require_once "{$root}/includes/{$rel}.php";
}

bws_register_base_tags();
bws_register_email_tag();
bws_register_phone_tag();
bws_register_table_tag();
bws_register_call_tag();
\BWS\DynamicTags\TagTemplateRegistry::generate_base_try_tags();
bws_register_nxm_tag_migrations();
bws_register_early_deprecated_tag_migrations();
bws_register_option_migrations();
bws_register_modifier_root_migrations( 'term', 'term', BWS_TERM_FAMILY_TEMPLATE_KEYS, array( 'since' => '1.20.0', 'lifecycle' => 'retired' ) );
bws_register_deprecated_tags();

$columns = null; // [ Legacy, Migrated ] cell indexes inside a qualifying table.
$in_table = false;
$rows    = 0;
$lines = file( __DIR__ . '/fold-test-matrix.md', FILE_IGNORE_NEW_LINES );
foreach ( $lines as $n => $line ) {
	$line = ltrim( $line );
	if ( ! str_starts_with( $line, '|' ) ) {
		$in_table = false;
		continue;
	}
	// `\|` is a pipe inside a cell, not a cell edge.
	$cells = array_map(
		static fn ( string $c ): string => str_replace( '\\|', '|', trim( $c ) ),
		preg_split( '/(?<!\\\\)\|/', trim( rtrim( $line ), '|' ) )
	);
	if ( ! $in_table ) { // header line
		$in_table = true;
		$legacy   = array_key_first( preg_grep( '/^Legacy\b/', $cells ) );
		$migrated = array_search( 'Migrated', $cells, true );
		$columns  = null !== $legacy && false !== $migrated ? array( $legacy, $migrated ) : null;
		// A blank line inside a table would turn its next row into a header and drop the rest.
		if ( ! str_starts_with( ltrim( $lines[ $n + 1 ] ?? '' ), '|-' ) ) {
			assert_eq( 'MF line ' . ( $n + 1 ) . ' starts a table with a separator under it', '|---|', $lines[ $n + 1 ] ?? '' );
		}
		continue;
	}
	if ( null === $columns || preg_match( '/^:?-+:?$/', $cells[0] ) ) {
		continue;
	}
	$rows++;
	$pair = array();
	foreach ( $columns as $i ) {
		// Exactly one backticked tag, or the cell cannot be compared.
		$pair[] = preg_match( '/^`(\{\{(?:(?!\{\{|\}\})[^`])*\}\})`$/', $cells[ $i ] ?? '', $m ) ? $m[1] : null;
	}
	if ( in_array( null, $pair, true ) ) {
		assert_eq( "MF {$cells[0]} Legacy and Migrated each hold exactly one backticked tag", 'one backticked tag each', "{$cells[ $columns[0] ]}  /  {$cells[ $columns[1] ]}" );
		continue;
	}
	assert_eq( "MF {$cells[0]}", $pair[1], TagConverter::migrate_string( $pair[0] )['content'] );
}
// A renamed header would otherwise pass by comparing nothing.
assert_eq( "MF the matrix yielded its rows (at least 15; {$rows} read)", true, $rows >= 15 );

echo "\n";
if ( $failures ) {
	echo "FAILED: {$failures}/{$count}\n";
	exit( 1 );
}
echo "PASSED: {$count}/{$count}\n";
exit( 0 );
