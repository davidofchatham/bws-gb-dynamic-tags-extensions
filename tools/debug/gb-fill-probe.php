<?php
/**
 * Print how this GenerateBlocks build fills dynamic tags into a link attribute and into an inner
 * block, beside what GenerateBlocks 2.6.0-alpha.1 printed. Asserts nothing: the reading is yours.
 *
 *   bin/wp.sh testbed eval-file /plugins/bws-gb-dynamic-tags-extensions/tools/debug/gb-fill-probe.php --url=https://testbed.test/department/support/
 *
 * Run it after a GenerateBlocks move (docs/update-triggers.md#dependency-version-change). A row whose
 * "got" differs from its "2.6.0-alpha.1" column is the finding, and the shared reference's
 * GenerateBlocks file owns what each row means and which claims rest on it. Run on 2.5.1 and Pro
 * 2.8.0 (2026-12-15), two rows differ from the alpha column: a shortcode as a link value (2.5.1 ran
 * it, so the href came out empty) and the Element-plus-child row (2.5.1 filled the child too). The
 * other rows matched, the obfuscated mailto href included. The reading assumes the
 * `/department/support/` context (the Support department's email is support@example.test) and the
 * core-structures fixture's core-block settings; a different page or seed changes the email and
 * Element rows only. 2.5.2 (2026-12-17) printed the same rows as 2.5.1.
 *
 * Nothing is saved: the one setting it flips (email obfuscation) is set in memory for the request.
 *
 * @package BWS_Dynamic_Tags
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$ctx = (string) ( WP_CLI::get_runner()->config['url'] ?? '' );
if ( '' !== $ctx ) {
	wp(); // --url only set $_SERVER; this makes the main query real.
}

echo 'Built against: GenerateBlocks ' . ( defined( 'GENERATEBLOCKS_VERSION' ) ? GENERATEBLOCKS_VERSION : 'not active' )
	. ', GenerateBlocks Pro ' . ( defined( 'GENERATEBLOCKS_PRO_VERSION' ) ? GENERATEBLOCKS_PRO_VERSION : 'not active' ) . "\n\n";

$prop = new ReflectionProperty( '\BWS\DynamicTags\Admin\SettingsPage', 'settings' );
$prop->setAccessible( true );
$saved_settings = $prop->getValue();
$set_obfuscation = function ( $on ) use ( $prop, $saved_settings ) {
	$settings                      = is_array( $saved_settings ) ? $saved_settings : array();
	$settings['email']['obfuscate'] = $on;
	$prop->setValue( null, $settings );
};

$show = function ( $label, $markup, $recorded ) {
	$got = trim( preg_replace( '/\s+/', ' ', do_blocks( $markup ) ) );
	echo "### $label\n  got:          $got\n  2.6.0-alpha.1: $recorded\n\n";
};

$link = function ( $href, $text = 'x' ) {
	return '<!-- wp:generateblocks/text {"tagName":"a","htmlAttributes":{"href":' . wp_json_encode( $href ) . '}} --><a class="gb-text" href="' . esc_attr( $href ) . '">' . $text . '</a><!-- /wp:generateblocks/text -->';
};

echo "== A tag in a link attribute\n\n";
$set_obfuscation( true );
$show( 'mailto with obfuscation ON', $link( 'mailto:{{email key:email|noLink}}', '{{email key:email|noLink}}' ), '<a class="gb-text" href="mailto:support@example.test">su&#112;&#112;&#111;r&#116;&#64;e&#120;a&#109;ple&#46;&#116;es&#116;</a>' );
$set_obfuscation( false );
$show( 'mailto with obfuscation OFF', $link( 'mailto:{{email key:email|noLink}}', '{{email key:email|noLink}}' ), '<a class="gb-text" href="mailto:support@example.test">support@example.test</a>' );
$show( 'ampersand and a bracket in the value', $link( '{{text src:site|fixed:https://example.com/?a=1&b=2&c[]=3}}' ), '<a class="gb-text" href="https://example.com/?a=1&#038;b=2&#038;c%5B%5D=3">x</a>' );
$show( 'a shortcode as the whole value', $link( '{{text src:site|fixed:[gallery]}}', 'sc' ), '<a class="gb-text" href="http://%5Bgallery%5D">sc</a>' );
$show( 'an entity in the value', $link( '{{text src:site|fixed:https://example.com/?a=1&amp;b=2}}' ), '<a class="gb-text" href="https://example.com/?a=1&#038;b=2">x</a>' );
$show( 'the same kind of value in body text', '<!-- wp:generateblocks/text {"tagName":"p"} --><p class="gb-text">{{text src:site|fixed:A [gallery] B}}</p><!-- /wp:generateblocks/text -->', '<p class="gb-text">A [gallery] B</p> (do_blocks() only: a later shortcode pass is outside this probe)' );

echo "== A tag in an inner block, with core/paragraph taken off GenerateBlocks' allow-list\n\n";
add_filter(
	'generateblocks_dynamic_tags_allowed_blocks',
	function ( $list ) {
		return array_values( array_diff( (array) $list, array( 'core/paragraph' ) ) );
	},
	999
);
$still_allowed = in_array( 'core/paragraph', (array) apply_filters( 'generateblocks_dynamic_tags_allowed_blocks', array( 'core/paragraph' ) ), true );
echo 'core/paragraph still allowed after the filter: ' . ( $still_allowed ? 'YES (the rows below prove nothing)' : 'no' ) . "\n\n";

$tag       = '{{text src:site|fixed:Varsity}}';
$paragraph = '<!-- wp:paragraph --><p>child ' . $tag . '</p><!-- /wp:paragraph -->';
$element   = function ( $attrs, $open_attrs, $inner ) {
	return '<!-- wp:generateblocks/element ' . $attrs . ' --><div ' . $open_attrs . 'class="gb-element">' . $inner . '</div><!-- /wp:generateblocks/element -->';
};
$show( 'tag in the child paragraph only', $element( '{"tagName":"div"}', '', $paragraph ), '<div class="gb-element"><p class="wp-block-paragraph">child {{text src:site|fixed:Varsity}}</p></div>' );
$show(
	'tag in the Element title attribute AND the child',
	$element( '{"tagName":"div","htmlAttributes":{"title":' . wp_json_encode( $tag ) . '}}', 'title="' . esc_attr( $tag ) . '" ', $paragraph ),
	'<div title="Varsity" class="gb-element"><p class="wp-block-paragraph">child {{text src:site|fixed:Varsity}}</p></div>'
);

$prop->setValue( null, $saved_settings );
