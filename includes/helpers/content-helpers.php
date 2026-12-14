<?php
/**
 * Post content rendering pipeline + related helpers.
 *
 * Houses thin procedural wrappers over `\BWS\DynamicTags\Content\ContentProcessor`
 * (recursion guard, memory check, do_blocks dispatch, inline-style extraction),
 * rich-content sanitization, relationship-field option builders, GB query-loop
 * setup phase detection, and safe-output (strips destructive output options for HTML).
 *
 * Other helpers split across:
 *  - field-helpers.php        (meta/ACF reads, loop-item context, ACF object_id)
 *  - preview-helpers.php      (editor preview labels)
 *  - link-helpers.php         (linkTo/linkKey resolution + <a> wrapping)
 *  - registration-helpers.php (wire-format / GB-registration utilities)
 *
 * @package BWS_Dynamic_Tags
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sanitize rich content with proper HTML handling.
 *
 * Script and style elements go whole, contents included: kses alone strips only the
 * tags and prints the code as text. A post body's CSS is lifted out before this runs
 * (ContentProcessor), so what reaches here is dropped, never printed.
 *
 * @since 1.0.0
 * @param string $content Content to sanitize.
 * @return string Sanitized content.
 */
if ( ! function_exists( 'bws_sanitize_rich_content' ) ) {
function bws_sanitize_rich_content( $content ) {
	// A stored zero is a value.
	if ( empty( $content ) && '0' !== $content ) {
		return '';
	}

	// `</script >` closes too. Repeat until stable, so `<scr<script></script>ipt>` cannot
	// reassemble a tag. An unclosed opener is left for kses: running it to the end could
	// eat a post body after a `<script` written inside an attribute value. A regex
	// failure (null) leaves the value to kses alone.
	$content = (string) $content;
	do {
		$before  = $content;
		$content = preg_replace( '#<(script|style)\b[^>]*>.*?</\1\b[^>]*>#is', '', $content ) ?? $before;
	} while ( $content !== $before );

	add_filter( 'wp_kses_allowed_html', array( 'GenerateBlocks_Dynamic_Tags', 'expand_allowed_html' ), 10, 2 );
	add_filter( 'wp_kses_allowed_html', 'bws_allow_media_sources', 10, 2 );
	$sanitized = wp_kses_post( $content );
	remove_filter( 'wp_kses_allowed_html', 'bws_allow_media_sources', 10 );
	remove_filter( 'wp_kses_allowed_html', array( 'GenerateBlocks_Dynamic_Tags', 'expand_allowed_html' ), 10, 2 );

	return $sanitized;
}
}

/**
 * Let `<video>` and `<audio>` keep their `<source>` and `<track>` children, which core's
 * post list drops. Hooked only for the length of bws_sanitize_rich_content().
 *
 * @since 1.27.0
 * @param array  $tags    Allowed tags.
 * @param string $context kses context.
 * @return array
 */
if ( ! function_exists( 'bws_allow_media_sources' ) ) {
function bws_allow_media_sources( $tags, $context = '' ) {
	$tags['source'] = $tags['source'] ?? array(
		'src'    => true,
		'srcset' => true,
		'sizes'  => true,
		'type'   => true,
		'media'  => true,
		'width'  => true,
		'height' => true,
	);
	$tags['track']  = $tags['track'] ?? array(
		'src'     => true,
		'kind'    => true,
		'srclang' => true,
		'label'   => true,
		'default' => true,
	);
	return $tags;
}
}

// ===============================================
// INLINE CSS QUEUE (frontend, footer-printed)
// ===============================================

/**
 * Queue a fixed block of frontend CSS to print once per request.
 *
 * A shared footer-queue for tags that emit their own presentation CSS but ship no
 * stylesheet asset. Mirrors ContentProcessor::output_queued_inline_css (which
 * queues GB block CSS extracted from {{content}}); this variant takes STATIC,
 * plugin-authored CSS keyed by a stable id. Each id prints at most once — repeated
 * calls with the same id are no-ops — so any number of tag instances on the page
 * yield a single <style id="…"> at wp_footer:5.
 *
 * The CSS is echoed verbatim (NOT escaped): callers must pass only trusted,
 * plugin-authored CSS — never user input.
 *
 * @since 1.17.0
 * @param string $id  Stable style-element id (also the dedupe key).
 * @param string $css CSS text (no <style> tags). Trusted, plugin-authored only.
 * @return void
 */
if ( ! function_exists( 'bws_queue_inline_css' ) ) {
function bws_queue_inline_css( string $id, string $css ): void {
	static $queued = array();

	if ( '' === $id || '' === $css || isset( $queued[ $id ] ) ) {
		return;
	}
	if ( ! function_exists( 'add_action' ) ) {
		return;
	}
	$queued[ $id ] = true;

	add_action(
		'wp_footer',
		static function () use ( $id, $css ): void {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trusted plugin-authored CSS; id is a caller-supplied literal.
			echo '<style id="' . esc_attr( $id ) . '">' . $css . "</style>\n";
		},
		5
	);
}
}

// ===============================================
// RELATIONSHIP FIELD OPTIONS
// ===============================================

// bws_get_relationship_field_options() (`rel`) and bws_get_second_relationship_field_options()
// (`rel_2`) — REMOVED in 1.17.0 (#56).
//
// They were the last definitions of the `rel`/`rel_2` option vocabulary anywhere in the
// plugin, and their only callers were the two related-post sources' get_source_options().
// Those sources are now inert, so the definitions would have registered controls for a
// traversal that cannot fire. The live spelling is `ref`, defined once in
// bws_base_traversal_options() (base-shared.php) and read by the chain compiler.
//
// Deleted rather than emptied: a builder returning array() is a Middle Man that reads like
// a supported extension point. Both were guarded by function_exists(), so an external
// plugin that defines its own is unaffected.

// ===============================================
// POST CONTENT: SAFETY LAYER
// ===============================================

/**
 * Detect if we're in a GB query loop setup phase (not a real iteration).
 *
 * WordPress renders a block's inner blocks before the block's own render_callback
 * runs, so a `generateblocks/query` subtree renders once against the SURROUNDING
 * page and GB discards that output. See docs/gb-constraints.md for GB's side of it.
 * The output being discarded is not the problem; the side effects of producing it
 * are, and {{content}} has one -- it queues the surrounding page's extracted inline
 * CSS into a footer buffer that does not dedupe, once per setup render.
 *
 * THE AXIS IS `generateblocks/queryId`'S PRESENCE, AND NOTHING ELSE DISCRIMINATES.
 * GB provides the key namespaced (`providesContext` on the query block, and
 * `provides_context` on the v1 query-loop), while the looper builds each row's inner
 * block from a FRESH context that carries no queryId at all. So the key is present
 * during exactly the discarded renders and absent during every real one. Two
 * consequences worth naming, because both look like defects on a first read:
 *
 *   - `$context_post_id === get_the_ID()` is TRUE on every genuine iteration too --
 *     the looper sets postId from the row it has just made current. That comparison
 *     is safe here only because an iteration never reaches it.
 *   - `generateblocks/loopItem` can be PRESENT during a setup phase (a nested query
 *     block pre-rendering inside an outer row), so the plugin's usual loop
 *     discriminator does not answer this question.
 *
 * Both arms are load-bearing: the query block's own pre-render carries the ambient
 * page's postId, the looper's carries none.
 *
 * @since 1.1.0
 * @since 1.19.2 Reads `generateblocks/queryId`. It read a bare `queryId` from 1.1.0,
 *               which GB has never set, so the guard returned false unconditionally
 *               and had never fired (#133). Pinned by tools/test/block-context-keys-test.php.
 * @param object|null $instance Block instance.
 * @return bool True if in setup phase (should skip processing).
 */
if ( ! function_exists( 'bws_is_query_loop_setup_phase' ) ) {
function bws_is_query_loop_setup_phase( $instance ) {
	if ( ! isset( $instance->context['generateblocks/queryId'] ) ) {
		return false; // Not inside a query block's subtree.
	}

	$context_post_id = $instance->context['postId'] ?? null;

	if ( null === $context_post_id ) {
		return true; // The looper's own pre-render: query context, no post to render against.
	}

	return (int) $context_post_id === (int) get_the_ID();
}
}

/**
 * Log a debug message for post content processing.
 *
 * Gated solely by bws_benchmark_logging_enabled() (the `bws_dynamic_tags_benchmark_logging`
 * filter); WP_DEBUG alone does not enable this output.
 *
 * @since 1.1.0
 * @param string $message Message to log.
 */
if ( ! function_exists( 'bws_content_debug' ) ) {
function bws_content_debug( $message ) {
	if ( ! bws_benchmark_logging_enabled() ) {
		return;
	}

	// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	error_log( '[BWS Content] ' . $message );
}
}

/**
 * Capture start metrics for debug timing.
 *
 * @since 1.1.0
 * @param int|string $cache_key Cache key (or legacy post_id) being processed.
 * @return array Start data array, or empty array if debug is inactive.
 */
if ( ! function_exists( 'bws_content_debug_start' ) ) {
function bws_content_debug_start( $cache_key ) {
	if ( ! bws_benchmark_logging_enabled() ) {
		return array();
	}

	return array(
		'time'      => microtime( true ),
		'memory'    => memory_get_usage( true ),
		'cache_key' => $cache_key,
	);
}
}

/**
 * Log elapsed time and memory delta since bws_content_debug_start().
 *
 * @since 1.1.0
 * @param int|string $cache_key  Cache key (or legacy post_id) that was processed.
 * @param array      $start_data Data from bws_content_debug_start().
 */
if ( ! function_exists( 'bws_content_debug_end' ) ) {
function bws_content_debug_end( $cache_key, $start_data ) {
	if ( empty( $start_data ) ) {
		return;
	}

	$duration  = round( ( microtime( true ) - $start_data['time'] ) * 1000, 2 );
	$mem_delta = memory_get_usage( true ) - $start_data['memory'];
	$sign      = $mem_delta >= 0 ? '+' : '-';
	$depth     = \BWS\DynamicTags\Content\ContentProcessor::stack_depth();

	bws_content_debug( sprintf(
		'cache_key=%s time=%sms mem_delta=%s%s stack_depth=%d',
		$cache_key,
		$duration,
		$sign,
		size_format( abs( $mem_delta ) ),
		$depth
	) );
}
}

// ===============================================
// POST CONTENT: PROCESSING PIPELINE (thin wrappers over ContentProcessor)
// ===============================================

/**
 * Render raw block content through the full pipeline.
 *
 * Generic entry — caller supplies the raw markup and a stack-identifying
 * cache_key. Use this when rendering content that isn't a post_content fetch
 * (e.g. wp_options-stored block markup under a future src:site).
 *
 * @since 1.8.0
 * @param string $raw       Raw post_content / block markup.
 * @param string $cache_key Stack-identifying key. Conventional: 'post:'.$id
 *                          for post_content, 'option:'.$key for wp_options.
 *                          Collisions defeat the recursion guard.
 * @param array  $args      Reserved for future use.
 * @return string Rendered HTML, or '' if blocked / empty.
 */
if ( ! function_exists( 'bws_render_block_content' ) ) {
function bws_render_block_content( $raw, $cache_key, $args = array() ) {
	return \BWS\DynamicTags\Content\ContentProcessor::render( (string) $raw, (string) $cache_key, $args );
}
}

if ( ! defined( 'BWS_SETUP_POSTDATA_GLOBALS' ) ) {
	/**
	 * The globals bws_with_post_context() restores besides $post, which it restores itself.
	 * The list must match what the installed WordPress's WP_Query::setup_postdata() writes:
	 * the post-context globals section of tools/fixtures/core-structures/verify.php fails on a
	 * difference in either direction, and lib-postdata-globals.php there owns what counts as
	 * a written global. The swap harness stubs setup_postdata() from this list.
	 *
	 * @since 1.27.1
	 */
	define( 'BWS_SETUP_POSTDATA_GLOBALS', array( 'id', 'authordata', 'currentday', 'currentmonth', 'page', 'pages', 'multipage', 'more', 'numpages' ) );
}

if ( ! defined( 'BWS_THE_POST_LISTENER_GLOBALS' ) ) {
	/**
	 * The globals a co-resident plugin's `the_post` listener writes that bws_with_post_context()
	 * also restores. setup_postdata() fires `the_post` and the swap's restore does not, so a
	 * listener's write would otherwise describe the swapped-in post on the page being viewed.
	 * Kept apart from BWS_SETUP_POSTDATA_GLOBALS: see its docblock for why that list holds core's names only.
	 *
	 * - product: WooCommerce's wc_setup_product_data() (#214, docs/coresident/woocommerce.md).
	 *
	 * @since 1.27.1
	 */
	define( 'BWS_THE_POST_LISTENER_GLOBALS', array( 'product' ) );
}

/**
 * Run a callable with the global post context switched to $post_id.
 *
 * Inner dynamic tags rendered by do_blocks() (and excerpt filters such as
 * excerpt_more) carry no block context and fall back to the global $post /
 * get_the_ID() — the AMBIENT entity, not the post being rendered. When a
 * {{content}} read hops (src:ref), that ambient fallback makes the hopped
 * post's inner tags resolve against the viewing page (#58). This is the
 * front-end analog of the editor-only id threading in CONTEXT.md I11.
 *
 * Swap-and-restore, the same mechanism a query loop applies per item. The swap
 * is skipped when $post_id already IS the ambient post: the callable would see
 * the identical context either way, so the work and the global writes are pure
 * cost.
 *
 * RESTORE IS BY VALUE, NEVER wp_reset_postdata(). That function does not mean
 * "put back what was there" — it assigns $post from $wp_query->post and sets
 * that up, so calling it where there was NO ambient post (a REST render, an
 * admin context) leaves the main query's post current instead of leaving the
 * globals empty. It would swap one leak for a quieter one.
 *
 * EVERY GLOBAL setup_postdata() WRITES is captured and restored with $post
 * (BWS_SETUP_POSTDATA_GLOBALS). Missing one leaves the target's value behind
 * on the ambient page: its author for later author output (#198), its
 * pagination on a multi-page ambient post. What a `the_post` listener writes
 * is NOT restored here, except the globals BWS_THE_POST_LISTENER_GLOBALS names
 * (WooCommerce's $product, #214).
 *
 * A global that was absent before the swap is unset again, not left as null.
 *
 * @since 1.17.0
 * @param int      $post_id Post the callable should see as current.
 * @param callable $fn      Callable run inside the swapped context.
 * @return mixed The callable's return value.
 */
if ( ! function_exists( 'bws_with_post_context' ) ) {
function bws_with_post_context( $post_id, callable $fn ) {
	$post_id = (int) $post_id;

	if ( ! $post_id || $post_id === (int) get_the_ID() ) {
		return $fn();
	}

	$target = get_post( $post_id );
	if ( ! $target ) {
		return $fn();
	}

	$names = array_merge( array( 'post' ), BWS_SETUP_POSTDATA_GLOBALS, BWS_THE_POST_LISTENER_GLOBALS );
	$prev  = array();
	foreach ( $names as $name ) {
		if ( array_key_exists( $name, $GLOBALS ) ) {
			$prev[ $name ] = $GLOBALS[ $name ];
		}
	}

	// setup_postdata() runs `the_post` listeners, so it sits inside the try: a throwing listener is still restored.
	try {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restored in the finally below.
		$GLOBALS['post'] = $target;
		setup_postdata( $target );

		return $fn();
	} finally {
		foreach ( $names as $name ) {
			if ( array_key_exists( $name, $prev ) ) {
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restoring the captured value.
				$GLOBALS[ $name ] = $prev[ $name ];
			} else {
				unset( $GLOBALS[ $name ] );
			}
		}
	}
}
}

/**
 * Process post content through the primary rendering pipeline.
 *
 * Equivalent to:
 *   ContentProcessor::render(
 *       get_post_field( 'post_content', $post_id ),
 *       'post:' . $post_id,
 *       $args
 *   )
 * run inside bws_with_post_context(), so the post's own inner tags resolve
 * against IT rather than the ambient entity when the read hopped here (#58),
 * and inside GB's content-source frame for the post, so GB's taint check sees
 * it.
 *
 * @since 1.1.0
 * @param int   $post_id Post ID.
 * @param array $args    Reserved for future use.
 * @return string Processed HTML content, or the password form for a locked post being viewed.
 */
if ( ! function_exists( 'bws_process_post_content' ) ) {
function bws_process_post_content( $post_id, $args = array() ) {
	$post_id = (int) $post_id;

	if ( ! $post_id ) {
		return '';
	}

	// The body is read raw, so core's password gate does not apply on its own. Only
	// the page being viewed offers the form: a visitor unlocks the post they opened,
	// and a loop or related read of a locked post shows nothing.
	if ( post_password_required( $post_id ) ) {
		return ( is_singular() && get_queried_object_id() === $post_id ) ? get_the_password_form( $post_id ) : '';
	}

	// Ask the guard BEFORE swapping: a blocked render returns '' without running
	// do_blocks(), so there is nothing to give a context to and the swap would be
	// global writes for a call that produces nothing. render() re-checks — this
	// only decides whether to pay for the context.
	if ( ! \BWS\DynamicTags\Content\ContentProcessor::can_process( 'post:' . $post_id ) ) {
		return '';
	}

	$raw = get_post_field( 'post_content', $post_id );

	$render = static fn() => bws_with_post_context(
		$post_id,
		static fn() => \BWS\DynamicTags\Content\ContentProcessor::render( (string) $raw, 'post:' . $post_id, $args )
	);

	// do_blocks() of stored content gets no GB source frame on its own, so the post's
	// taint would go unread and its tags resolve under the host's frame.
	return function_exists( 'bws_gb_render_with_content_source' )
		? bws_gb_render_with_content_source( $post_id, $render )
		: $render();
}
}

/**
 * Output helper that strips options unsafe for rich HTML content.
 *
 * GB's output pipeline applies text filters (truncation, case conversion,
 * wpautop, link-wrapping) designed for simple text values. These are
 * destructive on full rendered HTML. This helper removes them, then hands the
 * value to bws_gb_tag_output() — which still reaches GB's pipeline, so the
 * generateblocks_dynamic_tag_output hook stays available to third parties.
 *
 * TWO SEAMS THAT COMPOSE RATHER THAN STACK. This function owns CONTENT SAFETY:
 * which of GB's transforms would corrupt rich HTML. WHICH OPTIONS REACH GB AT
 * ALL is not decided here — that rule, and why it is an allowlist, live on
 * BWS_GB_TAG_OUTPUT_OPTIONS. The consequence for a reader of this function:
 * nothing below unsets `fallback`, because the boundary already drops it for
 * every tag, and a second unset here would be the same rule in two places.
 *
 * ORDER IS IMMATERIAL, which is worth stating because the two sets INTERSECT:
 * all four keys below are also keys GB consumes. Unsetting then intersecting
 * gives the same array as intersecting then unsetting — a set identity that holds
 * for ANY two sets, so the composition is order-free by construction rather than
 * by what either set happens to contain today.
 *
 * WHAT THE COMPOSITION CURRENTLY LEAVES is a smaller claim, and it is checked
 * rather than taken on trust: a content tag hands GB at most `replace`, `trim`
 * and `id`. That residue is derived from two sets, only one of which this
 * function owns, so a GB release adding a transform would falsify it in silence.
 * §B3 of tools/test/gb-output-boundary-test.php runs THIS function and asserts
 * the residue, which is where such a release breaks instead.
 *
 * @since 1.1.0
 * @since 1.19.0 Ends in bws_gb_tag_output() instead of calling GB directly.
 * @param string $content  Processed HTML content.
 * @param array  $options  Tag options.
 * @param object $instance Block instance.
 * @return string
 */
if ( ! function_exists( 'bws_safe_content_output' ) ) {
function bws_safe_content_output( $content, $options, $instance ) {
	$safe_options = $options;
	unset( $safe_options['trunc'] );   // substr() would break mid-tag.
	unset( $safe_options['case'] );    // strtolower() breaks HTML/CSS.
	unset( $safe_options['wpautop'] ); // Pipeline already ran wpautop.
	unset( $safe_options['link'] );    // Wrapping HTML in <a> is invalid HTML.
	return bws_gb_tag_output( $content, $safe_options, $instance );
}
}

/**
 * The tags that count as inline: THE vocabulary, for both questions asked of it.
 *
 * bws_markup_has_block_level_tag() asks "is anything outside this list present", and
 * bws_markup_strip_to_inline() asks "keep what is on this list". A closed list, so an
 * unknown or custom tag counts as block-level. `img` is inline because wpautop wraps a
 * bare one in a paragraph.
 *
 * @since 1.24.0
 * @return string[] Lowercase tag names.
 */
if ( ! function_exists( 'bws_markup_inline_tags' ) ) {
function bws_markup_inline_tags(): array {
	return array(
		'strong', 'em', 'b', 'i', 'span', 'code', 'sub', 'sup', 'mark', 'small',
		'del', 'ins', 'cite', 'q', 'abbr', 'br', 'a', 'img',
	);
}
}

/**
 * A `{{content}}` value as it prints: block-level markup.
 *
 * A non-empty value carrying no block-level tag is run through wpautop, one that carries
 * any is left as the source gave it (bws_markup_has_block_level_tag() owns the rule).
 *
 * @since 1.27.1
 * @param string $value The value, possibly ''.
 * @return string The value, '' kept as ''.
 */
if ( ! function_exists( 'bws_content_wrap_block' ) ) {
function bws_content_wrap_block( string $value ): string {
	if ( '' === $value || bws_markup_has_block_level_tag( $value ) ) {
		return $value;
	}
	return trim( wpautop( $value ) );
}
}

/**
 * Does a markup string carry any tag that is not inline?
 *
 * The `{{content}}` block-level wrap asks it (bws_base_content_resolve_value()); the
 * inline-only core-block strip asks the same vocabulary (bws_markup_inline_tags()), so the
 * two cannot disagree. Comments and doctypes are not tags.
 *
 * @since 1.24.0
 *
 * @param string $markup Value to inspect.
 * @return bool True when any tag outside the inline list is present.
 */
if ( ! function_exists( 'bws_markup_has_block_level_tag' ) ) {
function bws_markup_has_block_level_tag( string $markup ): bool {
	// A name only counts when the tag ends there (`<john@x.com>` is text); comments go first.
	$markup = preg_replace( '/<!--.*?-->/s', '', $markup );
	if ( ! preg_match_all( '/<\/?([a-z][a-z0-9-]*)(?=[\s\/>])/i', $markup, $m ) ) {
		return false;
	}
	return (bool) array_diff( array_map( 'strtolower', $m[1] ), bws_markup_inline_tags() );
}
}

/**
 * Reduce markup to inline content: inline tags stay, every other tag goes and its text stays.
 *
 * Images and figures are dropped whole. A run of block tags (open or close) collapses, with
 * the whitespace around it, to ONE `$join`, never a `<br>`; the result is trimmed. Text between
 * tags is otherwise untouched, so a bare run comes out as it went in, and a `<br>` in the
 * input survives. `img` is on the inline list but cannot live in an inline-only host, so it is
 * dropped here as well.
 *
 * Two joins, one function: a space (the default) for the inline and link kinds, a newline for
 * the preformatted kind, where a space would print two blocks on one line.
 * bws_content_strip_for_host() picks by the host's kind; which blocks are which is
 * bws_core_block_kind()'s.
 *
 * @since 1.24.0
 *
 * @param string $markup Value to reduce.
 * @param string $join   What one run of block tags becomes.
 * @return string
 */
if ( ! function_exists( 'bws_markup_strip_to_inline' ) ) {
function bws_markup_strip_to_inline( string $markup, string $join = ' ' ): string {
	$inline = bws_markup_inline_tags();
	$gap    = "\x01";
	$out    = preg_replace( array( '/<!--.*?-->/s', '/<figure(?=[\s\/>]).*?<\/figure\s*>/is' ), '', $markup );
	$out    = preg_replace_callback(
		'/<\/?([a-z][a-z0-9-]*)(?=[\s\/>])[^>]*>/i',
		static function ( $m ) use ( $inline, $gap ) {
			$name = strtolower( $m[1] );
			if ( 'img' === $name ) {
				return '';
			}
			return in_array( $name, $inline, true ) ? $m[0] : $gap;
		},
		$out
	);
	$out = preg_replace_callback( '/\s*' . $gap . '[\s' . $gap . ']*/', static fn() => $join, $out );
	return trim( $out );
}
}

/**
 * The final `{{content}}` value as the host block can hold it.
 *
 * Called from the two callback shells that have `$block` (bws_base_content_callback() and the
 * `try_` content-slot arm), never from the resolve seam. An inline-only core block gets the
 * value reduced to inline content, lossy by design (block breaks become a space, or a newline
 * in a preformatted host); any other host gets it back untouched.
 * A link host never reaches here: both shells refuse it first (nothing, so GB blanks the block).
 *
 * @since 1.24.0
 *
 * @param string $value Final value.
 * @param mixed  $block GB block array passed to the tag callback (arg 2).
 * @return string
 */
if ( ! function_exists( 'bws_content_strip_for_host' ) ) {
function bws_content_strip_for_host( string $value, $block ): string {
	if ( '' === $value || ! function_exists( 'bws_core_block_is_inline_only' ) || ! bws_core_block_is_inline_only( $block ) ) {
		return $value;
	}
	return bws_markup_strip_to_inline( $value, BWS_CORE_BLOCK_KIND_PREFORMATTED === bws_core_block_kind( $block ) ? "\n" : ' ' );
}
}
