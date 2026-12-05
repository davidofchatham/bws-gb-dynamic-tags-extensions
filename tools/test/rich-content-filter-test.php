<?php
/**
 * Standalone harness for what field values and post bodies may print:
 *
 *   A. bws_sanitize_rich_content() drops <script> and <style> elements whole (contents
 *      included) before kses, and hooks bws_allow_media_sources() for the kses call only.
 *   B. ContentProcessor: `</style >` closes an extracted style, and the low-memory
 *      fallback extracts literal <style> elements before filtering.
 *   C. bws_process_post_content(): a password-protected post gives the password form only
 *      when it is the page being viewed.
 *   D. bws_email_render_one(): the mailto: local part is percent-encoded.
 *
 * Requires the REAL files (no WP). kses itself is stubbed to identity, so this pins the
 * work done around it; what kses keeps is checked on the testbed.
 *
 * Run:  php tools/test/rich-content-filter-test.php   (exit 0 = pass, 1 = fail)
 *
 * @package BWS_Dynamic_Tags
 */

define( 'ABSPATH', __DIR__ );

$GLOBALS['__filters'] = array();
$GLOBALS['__actions'] = array();
$GLOBALS['__seen']    = array();

function add_filter( $hook, $cb, $prio = 10, $args = 1 ) {
	$GLOBALS['__filters'][] = $cb;
	return true;
}
function remove_filter( $hook, $cb, $prio = 10 ) {
	$GLOBALS['__filters'] = array_values( array_filter( $GLOBALS['__filters'], static fn( $f ) => $f !== $cb ) );
	return true;
}
function add_action( $hook, $cb, $prio = 10, $args = 1 ) {
	$GLOBALS['__actions'][] = $cb;
	return true;
}
function wp_kses_post( $content ) {
	$GLOBALS['__seen'] = $GLOBALS['__filters'];
	return $content;
}
function wpautop( $s ) { return $s; }
function bws_content_debug( $m ) {}
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function antispambot( $s ) { return '[' . $s . ']'; }

$GLOBALS['__locked']    = true;
$GLOBALS['__singular']  = true;
$GLOBALS['__queried']   = 7;
function post_password_required( $id ) { return $GLOBALS['__locked']; }
function is_singular() { return $GLOBALS['__singular']; }
function get_queried_object_id() { return $GLOBALS['__queried']; }
function get_the_password_form( $id ) { return '<form>pw ' . $id . '</form>'; }

require __DIR__ . '/../../includes/helpers/link-helpers.php';
require __DIR__ . '/../../includes/helpers/content-helpers.php';
require __DIR__ . '/../../includes/classes/content/class-content-processor.php';
require __DIR__ . '/../../includes/tags/email-tags.php';

use BWS\DynamicTags\Content\ContentProcessor;

$failures = 0;
$count    = 0;
function check( string $label, $expected, $actual ): void {
	global $failures, $count;
	$count++;
	if ( $expected === $actual ) {
		echo "  ok   {$label}\n";
		return;
	}
	$failures++;
	echo "  FAIL {$label}\n       expected: " . var_export( $expected, true ) . "\n       actual:   " . var_export( $actual, true ) . "\n";
}

echo "A. script and style elements\n";
$cases = array(
	array( 'script dropped with contents', '<p>a</p><script>alert(1)</script><p>b</p>', '<p>a</p><p>b</p>' ),
	array( 'style dropped with contents', '<style>.x{color:red}</style><p>b</p>', '<p>b</p>' ),
	array( 'attributes and case', '<SCRIPT type="text/javascript">x()</SCRIPT>b', 'b' ),
	array( 'closing tag with a space', '<script>x()</script >b', 'b' ),
	array( 'unclosed opener left for kses', 'a<script>x()', 'a<script>x()' ),
	array( 'split tag cannot reassemble', '<scr<script>x</script>ipt>alert(1)</script>b', 'b' ),
	array( 'two elements, text between kept', '<script>1</script>mid<style>2</style>end', 'midend' ),
	array( 'scripts tag is not script', '<scripts>keep</scripts>', '<scripts>keep</scripts>' ),
	array( 'zero kept', '0', '0' ),
	array( 'empty', '', '' ),
);
foreach ( $cases as [ $label, $in, $want ] ) {
	check( "A {$label}", $want, bws_sanitize_rich_content( $in ) );
}
check( 'A media filter hooked during kses', true, in_array( 'bws_allow_media_sources', $GLOBALS['__seen'], true ) );
check( 'A filters removed after', array(), $GLOBALS['__filters'] );
$tags = bws_allow_media_sources( array( 'video' => array() ) );
check( 'A source allowed with src and type', array( true, true ), array( $tags['source']['src'], $tags['source']['type'] ) );
check( 'A track allowed with srclang', true, $tags['track']['srclang'] );
check( 'A an existing source rule wins', array( 'src' => true ), bws_allow_media_sources( array( 'source' => array( 'src' => true ) ) )['source'] );

echo "\nB. style extraction\n";
$out = ContentProcessor::extract_and_queue_inline_styles( '<style>.a{}</style ><script>alert(1)</script></style>' );
ob_start();
ContentProcessor::output_queued_inline_css();
$footer = ob_get_clean();
check( 'B `</style >` closes: footer holds only the css', '<style id="bws-dynamic-content-inline-css">.a{}</style>' . "\n", $footer );
check( 'B the rest stays in content for the filter', '<script>alert(1)</script></style>', $out );

$out = ContentProcessor::render_fallback( '<!-- wp:x {"css":".b{}"} --><style>.c{}</style><p>t</p><script>s()</script><!-- /wp:x -->' );
ob_start();
ContentProcessor::output_queued_inline_css();
$footer = ob_get_clean();
check( 'B fallback: literal style queued after comment css', '<style id="bws-dynamic-content-inline-css">.c{}.b{}</style>' . "\n", $footer );
check( 'B fallback: content keeps neither style nor script', '<p>t</p>', $out );

echo "\nC. password form\n";
check( 'C viewed locked post gives the form', '<form>pw 7</form>', bws_process_post_content( 7 ) );
check( 'C another locked post gives nothing', '', bws_process_post_content( 8 ) );
$GLOBALS['__singular'] = false;
check( 'C not singular gives nothing', '', bws_process_post_content( 7 ) );
check( 'C no id gives nothing', '', bws_process_post_content( 0 ) );

echo "\nD. mailto local part\n";
check( 'D plain address unchanged', '<a href="mailto:me@example.com">me@example.com</a>', bws_email_render_one( 'me@example.com', '', true, false ) );
check(
	'D query characters encoded',
	'<a href="mailto:me%3Fbcc%3Dspy%2540evil.test%26x%3D@example.com?subject=Hi">me?bcc=spy%40evil.test&amp;x=@example.com</a>',
	bws_email_render_one( 'me?bcc=spy%40evil.test&x=@example.com', 'Hi', true, false )
);
check( 'D obfuscated href is encoded first', '<a href="mailto:[a%26b@x.test]">[a&b@x.test]</a>', bws_email_render_one( 'a&b@x.test', '', true, true ) );
check( 'D plain text untouched', 'a&amp;b@x.test', bws_email_render_one( 'a&b@x.test', '', false, false ) );

echo "\n";
if ( $failures > 0 ) {
	echo "FAILED {$failures}/{$count}\n";
	exit( 1 );
}
echo "PASSED {$count}/{$count}\n";
exit( 0 );
