<?php
/**
 * Plugin Name: GenerateBlocks Dynamic Tag Extensions by BWS
 * Plugin URI: https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions
 * Description: Tags that work almost everywhere • Dynamic email and phone links, formatted date/time fields, multiple text fields together, even entire tables • Source path options such as parent items and ACF relationship field posts • Repeater field support • And more.
 * Version: 1.27.1
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Requires Plugins: generateblocks-pro
 * Author: David Mitchell (Bridge Web Solutions) and Claude AI
 * Text Domain: generateblocks
 * Domain Path: /languages
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package BWS_Dynamic_Tags
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugin constants.
define( 'BWS_DYNAMIC_TAGS_VERSION', '1.27.1' );
define( 'BWS_DYNAMIC_TAGS_FILE', __FILE__ );
define( 'BWS_DYNAMIC_TAGS_PATH', plugin_dir_path( __FILE__ ) );
define( 'BWS_DYNAMIC_TAGS_URL', plugin_dir_url( __FILE__ ) );

// PSR-4 Autoloader for BWS\DynamicTags namespace.
require_once BWS_DYNAMIC_TAGS_PATH . 'autoload.php';

// {{call}} function-passthrough support is loaded at TOP LEVEL (not inside the
// dependency-gated init, nor the init:20 tag pass) so the public registration API
// `bws_register_call_function()` exists as soon as the plugin file loads — before
// `init` fires. Site snippets register their functions on `init`, commonly at the
// default priority 10, which is EARLIER than the plugin's own init:20 tag pass;
// if the function were only defined in that pass, an init:10 caller would hit a
// "Call to undefined function" fatal. The file is pure function definitions with
// no load-time side effects (the GB tag is registered later, by an explicit
// bws_register_call_tag() call in the init pass), so eager loading is safe and
// cheap even when GB is absent. [1.12.0 load-order fix]
require_once BWS_DYNAMIC_TAGS_PATH . 'includes/tags/fn-tags.php';

/**
 * Wire the GitHub-based plugin update checker.
 *
 * Vendored library (Plugin Update Checker 5.7); tracks tagged GitHub releases.
 * `enableReleaseAssets()` makes PUC download the .zip attached to each release
 * rather than the source zipball, so dev files (docs/, tools/, etc.) stay out
 * of installed copies. Runs unconditionally — independent of GB dependency check.
 */
function bws_dynamic_tags_init_update_checker() {
	require_once BWS_DYNAMIC_TAGS_PATH . 'libs/plugin-update-checker/load-v5p7.php';

	$update_checker = \YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
		'https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/',
		BWS_DYNAMIC_TAGS_FILE,
		'bws-gb-dynamic-tags-extensions'
	);

	// Track GitHub Releases (not the latest commit/tag), and download the
	// attached release asset rather than the auto-generated source zip.
	$api = $update_checker->getVcsApi();
	if ( $api ) {
		$api->enableReleaseAssets( '/bws-gb-dynamic-tags-extensions-[\d.]+\.zip/', \YahnisElsts\PluginUpdateChecker\v5p7\Vcs\Api::REQUIRE_RELEASE_ASSETS );
	}
}
bws_dynamic_tags_init_update_checker();

/**
 * Check if GenerateBlocks is active and has dynamic tag support.
 *
 * @return bool
 */
function bws_dynamic_tags_check_dependencies() {
	if ( ! class_exists( 'GenerateBlocks_Register_Dynamic_Tag' ) ) {
		add_action( 'admin_notices', function () {
			echo '<div class="notice notice-error"><p>';
			echo esc_html__( 'BWS Dynamic Tag Extensions requires GenerateBlocks Pro with dynamic tag support.', 'generateblocks' );
			echo '</p></div>';
		} );
		return false;
	}
	// GB 2.0+ ships GenerateBlocks_Meta_Handler. Field-extraction helpers route through it.
	if ( ! class_exists( 'GenerateBlocks_Meta_Handler' ) ) {
		add_action( 'admin_notices', function () {
			echo '<div class="notice notice-error"><p>';
			echo esc_html__( 'BWS Dynamic Tag Extensions requires GenerateBlocks 2.0 or later (Meta_Handler API).', 'generateblocks' );
			echo '</p></div>';
		} );
		return false;
	}
	return true;
}

/**
 * Initialize the plugin.
 */
function bws_dynamic_tags_init() {
	if ( ! bws_dynamic_tags_check_dependencies() ) {
		return;
	}

	// GB constraint workaround filters.
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/hooks.php';

	// Load helper functions.
	// The three GB BOUNDARIES first — one per GB entry point we cross. Output: the allowlist
	// of options GB's output pipeline consumes, which every tag file's render path ends in.
	// Registration: the single wrapper over GB's tag registrar, which every tag file's
	// registration goes through, including the two template constructors. Trust: the single
	// place we ask GB whether the current user may author dynamic data, which the site
	// option reads and the field-discovery surfaces gate on.
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/helpers/gb-output-boundary.php';
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/helpers/gb-registration-boundary.php';
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/helpers/gb-trust-boundary.php';
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/helpers/core-block-tags.php';
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/helpers/core-block-picker.php';
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/helpers/core-block-survey.php';
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/helpers/diagnostics.php';
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/helpers/upgrade-lock.php';
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/helpers/image-helpers.php';
	// Traversal pipeline engine + source factory (L1-full) — must load before the
	// seam (field-helpers) and modifier registry that call bws_resolve_base_source /
	// bws_run_traversal. No load-time side effects (all WP touched inside functions).
	// The GB Pro repeater loops rendering around a tag; read by the factory's
	// ambient-signal capture below, so it loads first.
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/helpers/enclosing-loops.php';
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/helpers/traversal-pipeline.php';
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/helpers/source-usable.php';
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/helpers/field-helpers.php';
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/helpers/link-helpers.php';
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/helpers/preview-helpers.php';
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/helpers/content-helpers.php';
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/helpers/datetime-helpers.php';
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/helpers/taxonomy-helpers.php';
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/helpers/join-helpers.php';
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/helpers/table-helpers.php';
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/helpers/registration-helpers.php';
	// FW-52 canonical serialization-order model (pure; PHP mirror of the editor-JS
	// normalizer's ordering algorithm — the harness-tested spec of the ordering contract).
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/helpers/serialization-order.php';
	// Folded slot-value grammar (FW-56/57) — THE single PHP owner of the wire.
	// Loads AFTER serialization-order.php: its emitter ranks tokens through
	// bws_serialization_order_sort() rather than carrying its own copy of KEY_MAP.
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/helpers/slot-fold.php';
	// Chain COMPILER (FW-56) — the wire's source chain → traversal engine steps, plus
	// the two step assemblers that used to live in field-helpers.php / base-shared.php.
	// Grouped with the grammar it compiles rather than with the engine it feeds; every
	// call is at render time, so its position relative to either is immaterial.
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/helpers/slot-fold-compile.php';
	// The `try_` ATTEMPT WALK (FW-136) — the selecting fold, lifted out of the tag
	// constructor's closure so it is one named function over a resolve callable rather
	// than a second renderer. Loads after the grammar and the compiler it drives the
	// per-attempt source through; read at render only.
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/helpers/try-slot-loop.php';
	// Fold MIGRATOR (legacy flat slot keys → folded values). Consumed by the
	// type:'option' migration entries in deprecated-tags.php; loads after the grammar
	// it adapts and after serialization-order.php (it canonicalizes emitted key order).
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/helpers/slot-fold-migrate.php';
	// The converter's OWNERSHIP GUARD (FW-39) — the predicate every content rewrite passes.
	// Pure but for one gatherer; loads with the helpers rather than with the admin classes
	// because nothing about it is admin-only and the harness needs it reachable on its own.
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/helpers/converter-ownership.php';

	// Field-discovery REST service (backs the bws-field-combo editor control).
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/rest/field-discovery.php';
	add_action( 'rest_api_init', 'bws_register_field_discovery_route' );

	// Entity-lookup REST service (backs the bws-entity-picker control, FW-39). Shares
	// field-discovery's namespace const, so it must load after the require above.
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/rest/entity-lookup.php';
	add_action( 'rest_api_init', 'bws_register_entity_lookup_route' );

	// Dev/testing CLI commands (never part of shipped runtime). Registered on
	// cli_init so it lands after tags register at init:20.
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		add_action( 'cli_init', 'bws_dynamic_tags_register_cli' );
	}

	// Initialize source registry (registers built-in sources and fires hook for external sources).
	\BWS\DynamicTags\SourceRegistry::init();

	// Initialize admin settings page.
	if ( is_admin() ) {
		\BWS\DynamicTags\Admin\SettingsPage::init();
	}

	// Register dynamic tags.
	add_action( 'init', 'bws_dynamic_tags_register_all', 20 );

	// The other half of the registration boundary: one late re-read of GB's registry,
	// recording any of our tag names something took over AFTER the pass above. Priority 20
	// wins every collision it can SEE; this is the arm for the one it cannot. `wp_loaded`
	// is the last hook every request type fires and the first that is after all of `init` —
	// the reasoning, and what it still cannot see, are at bws_gb_recheck_tag_ownership().
	add_action( 'wp_loaded', 'bws_gb_recheck_tag_ownership', PHP_INT_MAX );

	// Rebuild the deprecated/retired scan allowlist once per version change (a fresh
	// install has no stored version either, so it falls through this same check on its
	// first request). Priority 25 — after tag registration (20) so MigrationRegistry is
	// fully populated before scan().
	if ( get_option( 'bws_dynamic_tags_installed_version' ) !== BWS_DYNAMIC_TAGS_VERSION ) {
		add_action( 'init', 'bws_dynamic_tags_rebuild_allowlist_on_upgrade', 25 );
	}
}

/**
 * Register dev/testing WP-CLI commands.
 *
 * Loaded only under WP-CLI (guarded at the add_action site). The command files
 * self-guard on WP_CLI and register nothing shipped.
 */
function bws_dynamic_tags_register_cli() {
	// tools/ is excluded from distribution builds (.distignore), so the file is
	// absent in released packages — an unguarded require fatals WP-CLI bootstrap.
	$cli_cmd = BWS_DYNAMIC_TAGS_PATH . 'tools/cli/class-render-tag-command.php';
	if ( ! file_exists( $cli_cmd ) ) {
		return;
	}

	require_once $cli_cmd;
	WP_CLI::add_command( 'bws render-tag', 'BWS_Render_Tag_Command' );
}

/**
 * Rebuild the scan allowlist once after a version change, then record the new version.
 *
 * TagConverter::scan() walks all site content (a wpdb LIKE query plus per-post
 * regex), so it must never run inline on a frontend page load. This is gated to
 * admin, cron, and WP-CLI requests only: a frontend request that trips the version
 * check simply skips (leaving the version unbumped) so the hook re-arms cheaply on
 * later requests until an admin/cron/CLI request does the real rebuild. The stored
 * version is bumped only after the rebuild succeeds, so a request that errors
 * mid-rebuild retries later instead of silently skipping the allowlist for the
 * rest of that version's life.
 *
 * ONE REBUILD AT A TIME, AND A FAILED ONE BACKS OFF (#188). The lock keeps concurrent admin
 * requests (heartbeat among them) from each starting a full scan, and a run that dies holds
 * it until it expires, so a rebuild that cannot finish retries once per expiry rather than on
 * every admin request. A request that finds the lock held skips, exactly as a frontend one does,
 * and so does one that takes it after another run already stamped the version.
 *
 * ALSO RECONCILES THE GENERATEBLOCKS PRO PATTERN CACHE (#99), and this is the trigger that
 * matters most: a site converted by an EARLIER run has correct post content and a stale
 * cache, so there is no migration left for it to trigger on and scan() — which reads post
 * content only — cannot see it. This pass reaches it without anyone visiting a settings
 * screen. The admin/cron/CLI gate above is also what stands in for a capability check;
 * PatternCache deliberately carries none of its own (see its class docblock).
 *
 * THE RECONCILE CALL ABOVE IS DEFERRABLE. `PatternCache::upgrade_reconcile_deferred()` is
 * the sole decider (its own PHPDoc owns the constant and why deferring costs no fidelity);
 * this call site is one of its two consumers and adds nothing to that rule.
 *
 * WHY DEFERRING IS EVER NEEDED: `reconcile_site()` hands the CLEARED tag strings to its
 * caller and records only counts (its own docblock owns why), and THIS caller cannot use
 * them — so wire repaired here is repaired unrecorded. `tools/harvest-replay/run-converter.php`
 * is the caller that writes them down, and this call runs strictly earlier: `init` 25 fires
 * before the body of any `wp eval-file`. Skipping the call here leaves the same end state
 * for the repair — content-agnostic and site-wide, one call after the migration loop instead
 * of one before it too — while letting that later call see the population intact. GH #117
 * (FW-78).
 *
 * @since 1.14.0
 * @since 1.17.0 Pattern-cache reconcile (#99).
 * @since 1.19.0 Deferrable via PatternCache::upgrade_reconcile_deferred() (#117).
 * @since 1.27.1 One run at a time, under a lock that expires (#188).
 */
function bws_dynamic_tags_rebuild_allowlist_on_upgrade() {
	$is_cli = defined( 'WP_CLI' ) && WP_CLI;
	if ( ! is_admin() && ! wp_doing_cron() && ! $is_cli ) {
		return;
	}
	// shortcut: a rebuild longer than the 10-minute TTL can overlap a second one; raise the TTL if scans get that slow.
	if ( ! bws_lock_acquire( 'bws_dynamic_tags_upgrade_lock', 10 * MINUTE_IN_SECONDS ) ) {
		return;
	}
	// The version this request loaded at boot may predate a run that finished since; read it fresh.
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	if ( BWS_DYNAMIC_TAGS_VERSION === $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'bws_dynamic_tags_installed_version' ) ) ) {
		bws_lock_release( 'bws_dynamic_tags_upgrade_lock' );
		return;
	}
	\BWS\DynamicTags\Admin\TagConverter::rebuild_allowlist();
	if ( ! \BWS\DynamicTags\Admin\PatternCache::upgrade_reconcile_deferred() ) {
		\BWS\DynamicTags\Admin\PatternCache::reconcile_site( 'upgrade' );
	}
	update_option( 'bws_dynamic_tags_installed_version', BWS_DYNAMIC_TAGS_VERSION );
	bws_lock_release( 'bws_dynamic_tags_upgrade_lock' );
}

/**
 * Register all dynamic tags (respecting admin settings).
 *
 * Tag files are required here; their registration functions are called directly
 * rather than via add_action('init') to avoid re-hooking inside an init callback.
 */
function bws_dynamic_tags_register_all() {
	// Shared base-tag foundation (source/traversal options, source dispatch,
	// term-ambient read, option remap) — required FIRST so base-tags.php and the
	// other tag families can call its builders/wrappers. See includes/tags/base-shared.php.
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/tags/base-shared.php';
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/tags/base-tags.php';
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/tags/content-tags.php';
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/tags/image-tags.php';
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/tags/datetime-tags.php'; // merged: includes date-only templates
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/tags/email-tags.php';
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/tags/phone-tags.php';
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/tags/table-tags.php';
	// fn-tags.php is already loaded in bws_dynamic_tags_init() (plugins_loaded) so
	// bws_register_call_function() is available to early init callers; only the GB
	// tag registration (bws_register_call_tag) happens here in the init pass.
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/tags/taxonomy-tags.php';
	require_once BWS_DYNAMIC_TAGS_PATH . 'includes/tags/deprecated-tags.php';

	// Register base (source-agnostic) tags: text, content, title, permalink, image, datetime_single, datetime_range.
	bws_register_base_tags();

	// Register the email base tag (unconditional; first-class base tag).
	bws_register_email_tag();

	// Register the phone base tag (unconditional; first-class base tag).
	bws_register_phone_tag();

	// Register the {{table}} structured-output tag (unconditional).
	bws_register_table_tag();

	// Register the {{call}} function-passthrough tag (unconditional; ships with
	// an EMPTY allowlist — produces nothing until the site allowlists a function).
	bws_register_call_tag();

	// Generate try_ fallback-chain tags from modifier templates.
	\BWS\DynamicTags\TagTemplateRegistry::generate_base_try_tags();

	// Populate DeprecatedTagRegistry with N×M wrappers (must run before bws_register_deprecated_tags).
	bws_register_nxm_tag_migrations();

	// Register migration entries for the eight pre-v1.6 hardcoded deprecated tags.
	bws_register_early_deprecated_tag_migrations();

	// Register option-key migrations for base tags with deprecated option names.
	bws_register_option_migrations();

	// The `term_` family's modifier → base entries (FW-39). Through the generator, with no
	// per-family rule: the shared transform reads the root's own contract, and `term`
	// declares a required argument, so an argless tag converts to a bare base tag rather
	// than to a root that would refuse.
	//
	// AFTER bws_register_option_migrations(), and the order is load-bearing in one
	// direction only: the generator skips any tag name a `type:'tag'` entry already claims,
	// so a hand-written `term_*` entry registered earlier keeps governing its own tag. The
	// converter's own cascade (renames first, then every option entry) is what carries a
	// migrated tag on into the base-tag chain entry, not this position.
	//
	// THE ENTRIES OUTLIVE THE TAGS. The family's GB registrations went in 1.21.0 (FW-129)
	// and these did not: a `term_*` string already stored in someone's content converts
	// through here whether or not the tag name still resolves, and it renders its own
	// braces until it does. They are kept until a major release retires them (FW-150).
	// `lifecycle => retired` files them under Retired on the settings page, since no `term_*`
	// tag is registered.
	bws_register_modifier_root_migrations( 'term', 'term', BWS_TERM_FAMILY_TEMPLATE_KEYS, array( 'since' => '1.20.0', 'lifecycle' => 'retired' ) );

	// Deprecated wrappers registered last (old tag names pointing to new core functions).
	bws_register_deprecated_tags();
}

/**
 * Enqueue block editor assets.
 *
 * Loads conditional option visibility JS when the block editor is active.
 * Only runs when GenerateBlocks is available.
 *
 * @since 1.4.0
 */
function bws_dynamic_tags_enqueue_editor_assets() {
	if ( ! class_exists( 'GenerateBlocks_Register_Dynamic_Tag' ) ) {
		return;
	}
	// The `use` select on {{text}}/{{content}}/{{image}}, displayed and written by the read
	// rule (FW-142). Fed by the rule's own data from PHP (bws_use_read_rules()), so the
	// token → mode map and the per-tag stripped defaults are never re-typed in JS.
	wp_enqueue_script(
		'bws-dynamic-tags-use-read-control',
		BWS_DYNAMIC_TAGS_URL . 'assets/js/use-read-control.js',
		array( 'wp-hooks', 'wp-element' ),
		BWS_DYNAMIC_TAGS_VERSION,
		true
	);
	if ( function_exists( 'bws_use_read_rules' ) ) {
		wp_add_inline_script(
			'bws-dynamic-tags-use-read-control',
			'window.bwsUseRules = ' . wp_json_encode( bws_use_read_rules() ) . ';',
			'before'
		);
	}
	// Depends on the fold GRAMMAR for one condition: `chain_fans` asks whether a
	// `src` value states a chain that hops, which needs the chain parser. The
	// predicate reads window.bwsSlotFold at call time (the filter runs long after
	// every script has loaded), so the dependency is stated for the reader's sake
	// rather than to fix an order — but an undeclared dependency is how the next
	// person removes the wrong enqueue.
	//
	// And on the `use` READ RULE's JS twin (use-read-control.js, enqueued below) for a
	// second: a condition on `use` is tested against the effective mode (FW-142).
	wp_enqueue_script(
		'bws-dynamic-tags-conditional-options',
		BWS_DYNAMIC_TAGS_URL . 'assets/js/editor-conditional-options.js',
		array( 'wp-hooks', 'bws-dynamic-tags-slot-fold-grammar', 'bws-dynamic-tags-use-read-control' ),
		BWS_DYNAMIC_TAGS_VERSION,
		true
	);
	// VISUAL GROUPING for the separately-rendered option controls (source / field /
	// link). Loads before every control that draws a box, because they take the class
	// names off it — one declaration of what a group box looks like, whether it is drawn
	// around a folded slot's axes or around a base tag's own controls.
	wp_enqueue_script(
		'bws-dynamic-tags-option-group',
		BWS_DYNAMIC_TAGS_URL . 'assets/js/option-group.js',
		array( 'wp-hooks', 'wp-element' ),
		BWS_DYNAMIC_TAGS_VERSION,
		true
	);
	wp_enqueue_script(
		'bws-dynamic-tags-image-controls',
		BWS_DYNAMIC_TAGS_URL . 'assets/js/image-tag-controls.js',
		array( 'wp-hooks', 'wp-element', 'wp-components', 'wp-i18n' ),
		BWS_DYNAMIC_TAGS_VERSION,
		true
	);
	// as+size composite (FW-52): folds the image return-mode + size into one `as` token,
	// replacing GB's native `as` select AND image-size control. Size enum + pretty labels
	// are localized from PHP (respects the image_size_names_choose filter GB ignored).
	wp_enqueue_script(
		'bws-dynamic-tags-as-size-control',
		BWS_DYNAMIC_TAGS_URL . 'assets/js/as-size-control.js',
		array( 'wp-hooks', 'wp-element', 'wp-components', 'wp-i18n' ),
		BWS_DYNAMIC_TAGS_VERSION,
		true
	);
	if ( function_exists( 'bws_get_image_size_options' ) ) {
		wp_add_inline_script(
			'bws-dynamic-tags-as-size-control',
			'window.bwsImageSizes = ' . wp_json_encode( bws_get_image_size_options() ) . ';',
			'before'
		);
	}
	// FW-52 serialization-order normalizer: rebuilds extraTagParams in canonical
	// serialization order (format → source → link → fallback) so the saved tag string
	// stays readable regardless of the order the author touched the controls.
	//
	// The normalizer and the fold grammar depend on each OTHER, and only one direction
	// needs a load-order guarantee. The normalizer decodes folded slot KEYS through
	// window.bwsSlotFold.slotOrdinal, and it runs on every setState — an absent decoder
	// there would rank every slot as slot 0, i.e. silently wrong. So the grammar loads
	// FIRST. The reverse (the grammar ranking its tokens through window.bwsReorderKeys)
	// happens only when a slot is EMITTED, long after both files are up, and degrades
	// visibly to insertion order.
	wp_enqueue_script(
		'bws-dynamic-tags-order-normalizer',
		BWS_DYNAMIC_TAGS_URL . 'assets/js/serialization-order-normalizer.js',
		array( 'wp-hooks', 'wp-element', 'bws-dynamic-tags-slot-fold-grammar' ),
		BWS_DYNAMIC_TAGS_VERSION,
		true
	);
	wp_enqueue_script(
		'bws-dynamic-tags-format-input-control',
		BWS_DYNAMIC_TAGS_URL . 'assets/js/format-input-control.js',
		array( 'wp-hooks', 'wp-element', 'wp-components' ),
		BWS_DYNAMIC_TAGS_VERSION,
		true
	);
	wp_enqueue_script(
		'bws-dynamic-tags-editor-preview',
		BWS_DYNAMIC_TAGS_URL . 'assets/js/editor-preview-context.js',
		array( 'wp-hooks' ),
		BWS_DYNAMIC_TAGS_VERSION,
		true
	);
	// Grouped select children (<optgroup>), shared by the field picker's Type filter and the
	// fold control's source picker.
	wp_enqueue_script(
		'bws-dynamic-tags-option-nodes',
		BWS_DYNAMIC_TAGS_URL . 'assets/js/option-nodes.js',
		array( 'wp-element' ),
		BWS_DYNAMIC_TAGS_VERSION,
		true
	);
	wp_enqueue_script(
		'bws-dynamic-tags-field-combo-control',
		BWS_DYNAMIC_TAGS_URL . 'assets/js/field-combo-control.js',
		// No wp-data: the control reads the inlined window.bwsFieldEnvelope + sibling
		// src tokens, never the data store (no getCurrentPostType prefill in v1).
		array( 'wp-hooks', 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n', 'bws-dynamic-tags-option-nodes' ),
		BWS_DYNAMIC_TAGS_VERSION,
		true
	);
	// The Type filter's groups ("Date & time" holds the three date types). Inlined for the
	// same reason the envelope is, and read by every field picker, not only datetime's.
	if ( function_exists( 'bws_field_type_groups' ) ) {
		wp_add_inline_script(
			'bws-dynamic-tags-field-combo-control',
			'window.bwsFieldTypeGroups = ' . wp_json_encode( bws_field_type_groups() ) . ';',
			'before'
		);
	}
	// Inline the field envelope directly into the editor page as a JS global. This
	// sidesteps any runtime REST call for /fields entirely — the control reads
	// window.bwsFieldEnvelope synchronously, so it never queues behind GB's
	// dynamic-tag-replacement swarm (which was the 30-40s head-of-line block). The
	// assembly is ~13ms and runs once per editor load, so the list stays current.
	// Guarded by function_exists so it no-ops if the discovery include is absent.
	//
	// A USER WHO MAY NOT AUTHOR DYNAMIC DATA GETS AN EMPTY ENVELOPE, NOT A MISSING ONE.
	// GB gates its own dynamic-data UI on the same predicate, and such a user cannot reach
	// the tag builder our controls mount inside — so the field taxonomy buys them nothing
	// and is not shipped (the REST route carries the same gate; its PHPDoc has the
	// measurement). It has to be PRESENT and empty rather than omitted, because the
	// control treats an absent global as "inline failed" and falls back to a live fetch of
	// that now-gated route — a guaranteed 403 on every editor load. `{}` is a shape the
	// control already handles and the field-selector matrix already pins (M8.1, the
	// JSON-encode-failure emission).
	if ( function_exists( 'bws_field_discovery_get_envelope_json' ) ) {
		$bws_envelope_json = ( ! function_exists( 'bws_gb_user_can_author_dynamic_data' ) || bws_gb_user_can_author_dynamic_data() )
			? bws_field_discovery_get_envelope_json()
			: '{}';

		wp_add_inline_script(
			'bws-dynamic-tags-field-combo-control',
			'window.bwsFieldEnvelope = ' . $bws_envelope_json . ';',
			'before'
		);
	}
	// WHICH ROOT SLUGS NAME AN ENTITY, and of what kind (FW-39 D22) — the field picker
	// narrows its list to the selected entity's taxonomy or post type, and to do that it has
	// to recognize `term,34` in the sibling `src` as a root argument rather than as any other
	// two-part root token. Derived from bws_registered_root_rows(), the one appender both
	// authoring surfaces already read their root enum through, so a root contributed via
	// `bws_dynamic_tags_chain_roots` narrows on the same terms as ours and an argless root
	// is simply absent from the map. `(object)` so an empty map emits `{}` rather than the
	// array literal `[]`, which reads as no map at all on the JS side.
	if ( function_exists( 'bws_registered_root_rows' ) ) {
		$bws_root_arg_kinds = array();
		foreach ( bws_registered_root_rows() as $bws_root_row ) {
			if ( ! empty( $bws_root_row['arg']['kind'] ) ) {
				$bws_root_arg_kinds[ (string) $bws_root_row['value'] ] = (string) $bws_root_row['arg']['kind'];
			}
		}
		wp_add_inline_script(
			'bws-dynamic-tags-field-combo-control',
			'window.bwsRootArgKinds = ' . wp_json_encode( (object) $bws_root_arg_kinds ) . ';',
			'before'
		);
	}
	// WHAT KIND A CHAIN RESOLVES TO — the field picker presets its Location filter from the
	// kind the read will be off, and that is `bws_fold_chain_resolution()`'s question: the
	// tail STEP's produced kind, or the ROOT's where that answers at parse time.
	//
	// SHIPPED, NOT RE-SPELLED. Both maps are already assembled by bws_fold_wire_vocabulary()
	// and already reach the chain EDITOR through the fold config, where `kindAt()` asks the
	// same question one position earlier. The picker mounts standalone on a base tag's `key`
	// and has no fold config to read, so it gets the same two maps as a global rather than a
	// copy of `BWS_FOLD_STEP_KINDS` / `BWS_FOLD_PARSE_TIME_ROOT_KINDS` written out in JS.
	// `settles` names the step kind that means "the kind the step was given" (`parent`), so
	// the picker looks through such a step to the one before it.
	//
	// SEPARATE FROM `bwsRootArgKinds` above, which answers a different question — which roots
	// TAKE an argument, derived from the root ROWS so an integrator's root is included. This
	// one answers what kind a token resolves to and covers argless roots (`site`) too.
	if ( function_exists( 'bws_fold_wire_vocabulary' ) ) {
		$bws_vocab       = bws_fold_wire_vocabulary();
		$bws_step_kinds  = array();
		$bws_step_quals  = array();
		foreach ( (array) ( $bws_vocab['steps'] ?? array() ) as $bws_slug => $bws_step ) {
			if ( ! empty( $bws_step['produces'] ) ) {
				$bws_step_kinds[ (string) $bws_slug ] = (string) $bws_step['produces'];
			}
			if ( ! empty( $bws_step['qualifiers'] ) ) {
				$bws_step_quals[ (string) $bws_slug ] = (array) $bws_step['qualifiers'];
			}
		}
		wp_add_inline_script(
			'bws-dynamic-tags-field-combo-control',
			'window.bwsChainKinds = ' . wp_json_encode(
				array(
					'steps'      => (object) $bws_step_kinds,
					'qualifiers' => (object) $bws_step_quals,
					'settles'    => (string) ( $bws_vocab['settles'] ?? '' ),
					'roots'      => (object) ( $bws_vocab['roots'] ?? array() ),
				)
			) . ';',
			'before'
		);
	}
	// The entity picker (FW-39) — backs a chain root's ARGUMENT, not an option
	// key, so it is exposed for composition rather than self-registering (see the
	// file header). Loads before the slot-fold CONTROL, which mounts it at a chain's
	// position 0 the same way it already mounts the field-combo control mid-chain.
	wp_enqueue_script(
		'bws-dynamic-tags-entity-picker-control',
		BWS_DYNAMIC_TAGS_URL . 'assets/js/entity-picker-control.js',
		array( 'wp-hooks', 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n' ),
		BWS_DYNAMIC_TAGS_VERSION,
		true
	);
	// The picker's GROUP filter options (taxonomies / post types), inlined for the same
	// reason the field envelope is: no REST call to queue behind the tag previews. Same
	// trust-seam rule — a user who may not author dynamic data gets `{}`, present rather
	// than omitted, so the picker does not mistake it for a failed inline.
	if ( function_exists( 'bws_entity_lookup_groups_by_kind' ) ) {
		$bws_entity_groups = ( ! function_exists( 'bws_gb_user_can_author_dynamic_data' ) || bws_gb_user_can_author_dynamic_data() )
			? bws_entity_lookup_groups_by_kind()
			: array();
		wp_add_inline_script(
			'bws-dynamic-tags-entity-picker-control',
			'window.bwsEntityGroups = ' . wp_json_encode( (object) $bws_entity_groups ) . ';',
			'before'
		);
	}
	// Folded slot wire (FW-56/57). The GRAMMAR is the tested twin of
	// includes/helpers/slot-fold.php and carries no decisions of its own; the CONTROL
	// is the repeater that owns one folded slot value. The control must load after the
	// field-combo control (the repeater renders it for field pickers) — hence the
	// explicit script handles in its dependency list, not just the wp-* ones. The
	// grammar deliberately depends on NOTHING of ours: the order normalizer depends on
	// IT (see that enqueue for which way round the mutual dependency has to load).
	wp_enqueue_script(
		'bws-dynamic-tags-slot-fold-grammar',
		BWS_DYNAMIC_TAGS_URL . 'assets/js/slot-fold-grammar.js',
		array(),
		BWS_DYNAMIC_TAGS_VERSION,
		true
	);
	// The MOUNT migration path (FW-56/57, build step 5f): the twin of the converter's
	// pure migrate layer, plus the invisible control that applies it on tag-modal mount.
	// It reaches what the scanner cannot — a block widget's tag lives in the
	// `widget_block` option, not in post content. Loads BEFORE the control, which is a
	// hard dependency on it for the per-container legacy key surface.
	wp_enqueue_script(
		'bws-dynamic-tags-slot-fold-migrate',
		BWS_DYNAMIC_TAGS_URL . 'assets/js/slot-fold-migrate.js',
		array( 'wp-hooks', 'wp-element', 'bws-dynamic-tags-slot-fold-grammar' ),
		BWS_DYNAMIC_TAGS_VERSION,
		true
	);
	// {{table}} presentation (ticket table-tag/07). The GRAMMAR is the tested twin of the PHP
	// validators in table-helpers.php and takes every list off `window.bwsTableVocab`, so the two
	// languages cannot carry different lists. The CONTROLS load before the slot-fold control
	// because its column card renders the same fields (window.bwsTableStyleUI).
	wp_enqueue_script(
		'bws-dynamic-tags-table-style-grammar',
		BWS_DYNAMIC_TAGS_URL . 'assets/js/table-style-grammar.js',
		array( 'bws-dynamic-tags-slot-fold-grammar' ),
		BWS_DYNAMIC_TAGS_VERSION,
		true
	);
	if ( function_exists( 'bws_table_style_vocabulary' ) ) {
		wp_add_inline_script(
			'bws-dynamic-tags-table-style-grammar',
			'window.bwsTableVocab = ' . wp_json_encode( bws_table_style_vocabulary() ) . ';',
			'before'
		);
	}
	wp_enqueue_script(
		'bws-dynamic-tags-table-style-control',
		BWS_DYNAMIC_TAGS_URL . 'assets/js/table-style-control.js',
		array( 'wp-hooks', 'wp-element', 'wp-components', 'wp-i18n', 'wp-data', 'bws-dynamic-tags-table-style-grammar', 'bws-dynamic-tags-option-group' ),
		BWS_DYNAMIC_TAGS_VERSION,
		true
	);
	// The saved stripe default, for the editor's placeholders (the pattern of window.bwsImageSizes).
	if ( class_exists( '\BWS\DynamicTags\Admin\SettingsPage' ) ) {
		$bws_stripe_defaults = \BWS\DynamicTags\Admin\SettingsPage::get_table_stripe_defaults();
		wp_add_inline_script(
			'bws-dynamic-tags-table-style-control',
			'window.bwsTableDefaults = ' . wp_json_encode(
				array(
					'stripeColor'   => $bws_stripe_defaults['color'],
					'stripeOpacity' => $bws_stripe_defaults['opacity'],
				)
			) . ';',
			'before'
		);
	}
	// The Live Formatting Preview: a display-only member of the style box.
	// It draws from the grammar twin's rule builder and reads the stripe defaults the control
	// script inlines, hence both dependencies.
	wp_enqueue_script(
		'bws-dynamic-tags-table-style-preview',
		BWS_DYNAMIC_TAGS_URL . 'assets/js/table-style-preview.js',
		array( 'wp-hooks', 'wp-element', 'wp-i18n', 'bws-dynamic-tags-slot-fold-grammar', 'bws-dynamic-tags-table-style-grammar', 'bws-dynamic-tags-table-style-control' ),
		BWS_DYNAMIC_TAGS_VERSION,
		true
	);
	// The canvas's styled tables: the preview replacement cannot carry their CSS (GB's kses drops a
	// <style> tag), so this builds each stylesheet from the table's payload with the grammar twin.
	wp_enqueue_script(
		'bws-dynamic-tags-table-editor-style',
		BWS_DYNAMIC_TAGS_URL . 'assets/js/table-editor-style.js',
		array( 'bws-dynamic-tags-table-style-grammar' ),
		BWS_DYNAMIC_TAGS_VERSION,
		true
	);
	// Puts keyboard focus back after an Add or Remove button removes itself. Both repeater
	// controls below ask it, so it loads first.
	wp_enqueue_script(
		'bws-dynamic-tags-focus-after',
		BWS_DYNAMIC_TAGS_URL . 'assets/js/focus-after.js',
		array(),
		BWS_DYNAMIC_TAGS_VERSION,
		true
	);
	wp_enqueue_script(
		'bws-dynamic-tags-slot-fold-control',
		BWS_DYNAMIC_TAGS_URL . 'assets/js/slot-fold-control.js',
		array(
			'wp-hooks',
			'wp-element',
			'wp-components',
			'wp-i18n',
			'bws-dynamic-tags-slot-fold-grammar',
			'bws-dynamic-tags-slot-fold-migrate',
			'bws-dynamic-tags-field-combo-control',
			'bws-dynamic-tags-option-nodes',
			'bws-dynamic-tags-entity-picker-control',
			'bws-dynamic-tags-option-group',
			'bws-dynamic-tags-table-style-control',
			'bws-dynamic-tags-focus-after',
		),
		BWS_DYNAMIC_TAGS_VERSION,
		true
	);
	// The `key` option of {{datetime}} and the read inside each {{try_datetime}} slot card: the list
	// of reads, with one Location filter and one Type filter shared by every field picker it renders
	// (FW-81). Loads after the field picker, which it mounts; the slot-fold control, enqueued before
	// it, looks the component up at render time.
	wp_enqueue_script(
		'bws-dynamic-tags-datetime-read-control',
		BWS_DYNAMIC_TAGS_URL . 'assets/js/datetime-read-control.js',
		array( 'wp-hooks', 'wp-element', 'wp-components', 'wp-i18n', 'bws-dynamic-tags-field-combo-control', 'bws-dynamic-tags-focus-after' ),
		BWS_DYNAMIC_TAGS_VERSION,
		true
	);
	// The BASE tag's source chain (FW-56). Loads after the slot-fold CONTROL because
	// it renders that control's extracted step editor (window.bwsSlotFoldRepeater) —
	// one component for both surfaces, so the base tag and a {{join}} slot cannot
	// come to offer two vocabularies for one chain.
	wp_enqueue_script(
		'bws-dynamic-tags-src-chain-control',
		BWS_DYNAMIC_TAGS_URL . 'assets/js/src-chain-control.js',
		array(
			'wp-hooks',
			'wp-element',
			'wp-components',
			'wp-i18n',
			'bws-dynamic-tags-slot-fold-grammar',
			'bws-dynamic-tags-slot-fold-control',
			'bws-dynamic-tags-option-group',
		),
		BWS_DYNAMIC_TAGS_VERSION,
		true
	);
}
add_action( 'enqueue_block_editor_assets', 'bws_dynamic_tags_enqueue_editor_assets' );

// Initialize on plugins_loaded to ensure GenerateBlocks is available.
add_action( 'plugins_loaded', 'bws_dynamic_tags_init', 20 );

/**
 * Seed default settings on fresh activation.
 *
 * An existing install (option row already present) is left untouched to avoid
 * silently breaking live content.
 *
 * THE SEED ROW IS THE ONLY PLACE A FRESH INSTALL CAN BE TOLD FROM AN OLD ONE. Every
 * accessor reading these keys treats an absent key as ON, which is what keeps an install
 * that never opened the settings page rendering what it always rendered — and it is
 * therefore blind to which kind of install it is looking at. A key seeded here says "this
 * site started life after the default changed", and nothing else can. Do not add a second
 * discriminator elsewhere.
 *
 * @since 1.6.1
 * @since 1.20.0 `modifiers.term` seeds false — the term_ family is deprecated.
 * @since 1.21.0 `modifiers.term` dropped — the term_ family is removed (FW-129).
 * @since 1.26.0 The `deprecated` group modes are no longer seeded.
 */
function bws_dynamic_tags_activate() {
	if ( null !== get_option( 'bws_dynamic_tags_settings', null ) ) {
		return;
	}
	add_option( 'bws_dynamic_tags_settings', array(
		'modifiers'  => array(
			'try' => true,
		),
		'email'      => array(
			'obfuscate' => true,
		),
	) );
}
register_activation_hook( __FILE__, 'bws_dynamic_tags_activate' );

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'bws_dynamic_tags_action_links' );

function bws_dynamic_tags_action_links( array $links ): array {
	$settings_link = sprintf(
		'<a href="%s">%s</a>',
		admin_url( 'admin.php?page=bws-dynamic-tags' ),
		__( 'Settings', 'generateblocks' )
	);
	array_unshift( $links, $settings_link );
	return $links;
}
