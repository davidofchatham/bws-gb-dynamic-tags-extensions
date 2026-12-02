<?php
/**
 * core-structures blueprint — the dependency record the committed page-snapshot baseline
 * was captured under: which plugins must be there, and at which versions they were.
 *
 * Pure data, like manifest.php. Consumers: `verify.php` (compares live vs recorded on
 * every run) and anyone reading a snapshot diff who needs to know what moved.
 *
 * WHAT THIS RECORD IS FOR. `tools/test/snapshots/` is a claim about rendered output, and
 * rendered output is a joint product of our build and everything co-resident with it. On
 * its own a snapshot diff cannot distinguish "we broke it" from "GenerateBlocks changed
 * under us" — and those want opposite responses. Recording the environment turns the
 * second case into a statement the tooling can make instead of a thing the operator has to
 * remember. `verify.php` reports drift here SEPARATELY from a page diff, so an unexplained
 * diff arriving alongside a version change reads as an attribution, not an accusation.
 *
 * OUR OWN VERSION IS DELIBERATELY EXCLUDED, and that is not an oversight. The record
 * answers "what environment were these results true in"; our plugin version is what the
 * results are ABOUT. Including it would make every release bump report drift, training the
 * operator to ignore the line that exists to be read. (Spec decision D23.)
 *
 * THE TWO AXES ARE ANSWERED DIFFERENTLY, AND THIS FILE OWNS THAT RULE.
 *
 * - A VERSION CHANGE IS A WARNING. Only a human can judge whether moved output is
 *   acceptable, and the instrument that can tell them WHAT moved is the snapshot diff
 *   sitting beside this.
 * - A REQUIRED DEPENDENCY BEING UNUSABLE IS A FAILURE, and not a skip. Every baseline
 *   under `tools/test/snapshots/` was captured with the whole set running, so a comparison
 *   made without one of them is not the comparison the baseline is a claim about. What
 *   counts as unusable is `bws_page_snapshot_env_compare()`'s call, not this file's.
 *   FAILING rather than skipping is the rule the node-dependent harnesses already carry,
 *   for the same reason: a silent pass hides exactly the drift the check exists to catch.
 *
 * `required` DEFAULTS TO TRUE, so silence is the safe answer. Everything recorded here was
 * by construction PRESENT when the baseline was captured, which makes "must still be
 * there" the only defensible reading of an entry that says nothing, and a dependency added
 * to this record without a flag then fails loudly rather than joining it as an optional
 * extra nobody reads. Writing `'required' => true` on every entry anyway is for the
 * reader, not the code. ONE ENTRY IS `false`, GeneratePress AI: this record and the
 * requirement are different questions. The fixture site runs many plugins and records a few;
 * GeneratePress AI is recorded so a version move is noticed, and the checks that exercise it
 * (`tools/debug/gpai-*`) have to run with it deactivated too. The flag is what keeps that
 * from reading as a hard failure.
 *
 * TWO LISTS, TWO QUESTIONS. `plugins` is the DEPENDENCY record — a short set with versions,
 * and the two axes above are its rules. `active` is a PROVENANCE record: every plugin that
 * was running at capture, no versions, no `required` flag, and never blocking. It exists
 * because a co-resident plugin can move rendered output without being a dependency of ours,
 * and reconstructing which one did that after the fact is what the 2026-08-28 note below
 * records someone having to do. A change there is reported in BOTH directions and read as
 * attribution, exactly like a version change.
 *
 * WHEN THIS FILE MOVES. Re-record it in the SAME commit that re-captures the baseline,
 * never separately: a version bump recorded against an un-recaptured baseline silently
 * asserts that the new dependency version produces the old output, which is exactly the
 * claim nobody checked.
 *
 * @package BWS_Dynamic_Tags
 */

return array(
	// The date the baseline under `tools/test/snapshots/` was captured. Prose only —
	// nothing compares it; it is here so a reader can place the record in time.
	//
	// 2026-12-02: a FIXTURE MOVE and a DEPENDENCY MOVE, re-captured. Blueprint v60 adds D15 (FW-201) to
	// `/matrix-datetime/`, the only page that moved, by added lines only. GB Query Enhancements
	// 1.5.0-beta.1 -> 1.5.0-beta.2 and ACF Pro 6.8.11 -> 6.8.12 moved NO line on any other page. Active set
	// unchanged.
	//
	// 2026-11-27: a FIXTURE and INSTRUMENT MOVE, re-captured from a clean seed (`fw27-empty-base` plus the full
	// family; docs/testbed.md). Blueprint v54 pins dates and attachment ids, and the normalizer stops asserting
	// site-specific ids, upload months, the offer expiry date and the theme's navigation, so all 29 pages moved. The
	// `layout-states` blueprint left the family (its marker block on `ctx-term` is gone); GP Premium's Menu Plus and
	// Blog modules are off. No row was lost: every page's block count matches the previous baseline. No dependency
	// version or active plugin changed.
	//
	// 2026-11-24 (latest): a FIXTURE MOVE, re-captured. Blueprint v53 adds LK.31 to LK.36 to `/matrix-links/`, the
	// only page that moved; no existing row moved, since no other `try_` fallback row sets `linkTo`. No dependency or
	// active plugin changed.
	//
	// 2026-11-24 (later): a FIXTURE MOVE, re-captured. Blueprint v52 adds LK.21 to LK.30 to `/matrix-links/` and
	// relabels D9.66 on `/matrix-datetime/`, whose fallback now links: the only two pages that moved. No dependency
	// or active plugin changed.
	//
	// 2026-11-24: a FIXTURE MOVE, re-captured. Blueprint v51 adds LK.11 to LK.20 to `/matrix-links/`,
	// the only page that moved; no dependency or active plugin changed.
	//
	// 2026-11-23: a DEPENDENCY MOVE, re-recorded with NO baseline change. GB Query Enhancements
	// 1.4.0 -> 1.5.0-beta.1, WooCommerce 11.3.0 -> 11.3.1 and WordPress 7.1.4 -> 7.1.5 moved NO
	// line on any of the 29 pages, so `tools/test/snapshots/` is byte-identical and only this
	// record changed. Active set unchanged.
	//
	// 2026-11-19: a FIXTURE MOVE, re-captured. Blueprint v49 adds the four D6.5 rows to
	// `/matrix-datetime/`, the only page that moved; no dependency or active plugin changed.
	//
	// 2026-11-16: a DEPENDENCY MOVE, re-captured. GenerateBlocks 2.5.0 -> 2.5.1 moved NO line: no
	// rendered tag differs on any of the 28 pages. The only lines that moved are page chrome:
	// WooCommerce 11.2.1 -> 11.3.0 (`<script id="wc-no-js">` gained its id) and Perfmatters 2.7.0,
	// newly active, which appears to re-wrap the inline GeneratePress menu scripts. Both
	// attributions are read off the diff and the verify warnings, not isolated by reverting either.
	// Perfmatters is now part of every baseline's chrome and joins the active set.
	//
	// 2026-11-05: RE-RECORDED, NOT RE-CAPTURED, a departure from the rule in the header made on
	// purpose. GeneratePress AI 1.0.0 joined the dependency record as an optional entry; it and the
	// MCP Adapter joined the active set (both were active on the fixture site and warned on every
	// verify run); ACF Pro moved 6.8.10 -> 6.8.11. A re-capture would write the same files: 28 of 28
	// pages matched the baseline with all of it in place. `captured` below is still the capture's date.
	//
	// 2026-11-02: THE BASELINE STOPPED DEPENDING ON OTHER FIXTURE SETS' POSTS. The Recent Posts widget
	// (a core/latest-posts block in a widget_block, on every page), the latest-posts home, the Sales
	// term archive and the previous/next link under `post-home-lead` all listed whatever the shared
	// site held, so another set's newer posts failed 28 of 28 pages with the tree untouched. Each is
	// now narrowed to the manifest's own posts (docs/testbed.md). Two lists moved for a reason beyond
	// that: `ctx-term` now leads with `fixture-root` (a staff post in Sales since v8) where the
	// 2026-10-26 baseline had four pages without it. The cause is a strong inference, not a
	// measurement: the one known integrating plugin applied one post type's gate to every row of a
	// shared-taxonomy archive, which hid `fixture-root` from the Sales archive; it was fixed on that
	// plugin's side on 2026-10-29. A direct counterfactual did not reproduce it, which is why this
	// stays an inference. `ctx-home-latest` lists two posts, not twelve. `page-matrix-loops` QL3.2 prints a stored term count that includes other sets' posts; it is
	// scoped the same day by rewriting the count to the manifest's own (docs/testbed.md). WordPress 7.1.3 -> 7.1.4 moved in the same window and is
	// attributable for no line. Active set unchanged.
	//
	// 2026-10-29: blueprint v38 (FW-145). The blueprint now owns an `access_tier` taxonomy and one
	// `All Users` term on jane, tom and `matrix-post-meta`, replacing a taxonomy a co-resident
	// plugin owned and then replaced. Only two pages moved: `page-matrix-post-meta` and
	// `page-matrix-pinned-roots` each gained rows that had rendered empty, and so been dropped
	// from the page, since the 2026-09-29 capture (18 rows in all, every one now printing the
	// value its own label states; F10.2 went from `Captain` back to its stated value). No existing
	// line changed. Dependency versions unchanged; the active set gained three co-resident
	// plugins (the order-forms plugin and the two Ninja Tables plugins), which moved no page.
	//
	// 2026-10-26: a NEW PAGE, `page-matrix-core-blocks` (FW-156, core-block-test-matrix.md), and the
	// testbed settings baseline now selects five core block types. Pure addition: all 27 existing
	// pages passed byte-identical with the five selected, before the new page was captured, which is
	// the measurement that selecting them moves nothing that holds no tag in a core block.
	// Same day, second capture: three more CB4 rows on that page (a scheme typed before the tag in a
	// button link) and a `sms_number` on it; only that page moved.
	// Dependency versions and the active set unchanged (re-read from the site's plugin list).
	//
	// 2026-10-22: QL6.1 added to `page-matrix-loops` (a `src:site` datetime in a staff post
	// loop, the option date on both items); nothing else moved, including after the
	// term-archive read left `bws_read_field()`, measured against the old baseline before
	// the reseed. A second capture the same day added QL6.2 to `page-matrix-repeaters` (the
	// same tag in the `duty_roster` repeater loop, the option date on both rows); nothing
	// else moved. Dependency versions and the active set unchanged.
	//
	// 2026-10-21: a DEPENDENCY MOVE. GenerateBlocks 2.4.1 -> 2.5.0, GB Pro 2.7.1 -> 2.8.0 and
	// WooCommerce 11.2.0 -> 11.2.1 moved NO line. The three lines that moved are Slim SEO 4.11.4
	// (unversioned here, active-set only): the `slim-seo-schema` JSON-LD `@id`s on `ctx-404`,
	// `ctx-date-202607` and `ctx-search` gained a trailing slash, its changelog's "schema @id
	// URL consistency" fix. Active set unchanged.
	//
	// 2026-10-16: {{table}} analog columns (`use:title`) render. TB3's Lead column moved from
	// empty to `Jane Partner` / empty; nothing else moved. Dependency versions and the active
	// set unchanged.
	//
	// 2026-10-15: {{table}} columns became folded slots. The TB/F22.6 rows were re-spelled and
	// rendered unchanged, except TB3's Lead column: an analog (`use:title`) column renders empty
	// until the analog dispatcher lands, and the row label says so. Dependency versions and the
	// active set unchanged.
	//
	// 2026-10-09: a DEPENDENCY MOVE, on top of the author-image rows (#144, one commit earlier,
	// whose seven `ctx-*` baselines were re-captured under the 2026-09-29 record). WooCommerce
	// 11.1.2 -> 11.2.0 moved ONE line on `product-desk-riser`: the currency symbol <span> gained
	// `dir="auto"`. WordPress 7.1.2 -> 7.1.3 moved in the same window and is attributable for no
	// line: the pre-capture run showed only that one. Active set unchanged.
	//
	// 2026-09-29 (FW-141): a new join section (J29-J37) on `page-matrix-post-meta`, plus
	// catch-up for rows deleted from the blueprint by earlier commits without a re-capture
	// (`page-matrix-post-meta`, `page-matrix-pinned-roots`). `active` now names
	// the integrating plugin under its new slug, read off the live plugin list.
	// Three F10 rows changed value; the cause is measured in FW-145.
	//
	// The PREVIOUS capture (2026-09-25) is a DEPENDENCY MOVE. GB Query Enhancements
	// 1.3.0 -> 1.4.0 moved three lines on `page-matrix-products`: each Product Query loop
	// item's `<li>` now carries WooCommerce's `woocommerce/products` Interactivity context
	// and `data-wp-interactive` (`WooCommerce_Query::add_products_interactivity_context()`),
	// wrapper only, every rendered tag byte-identical. WordPress 7.1 -> 7.1.2 and
	// WooCommerce 11.1.0 -> 11.1.2 moved in the same window and are attributable for no
	// line: the pre-capture run showed only those three. Active set unchanged.
	//
	// The PREVIOUS capture is FW-142's §CT8 (1.21.0): six rows added to `page-matrix-content`
	// (a `key` alone implies the keyed read; an explicit `use` beside a stale `key` wins).
	// Pure additions — no existing row moved. `ctx-term` moved by one line only because the
	// Sales archive lists that page's excerpt, which now names the new section heading.
	// Dependency versions and the active set unchanged.
	//
	// The one before that is the §C-TERM/CT REWRITE (FW-129, 1.21.0) — the ticket the
	// capture before it said was coming. Six dead `term_*` rows left the blueprint and
	// one base-spelled row replaced them: C-TERM1/C-TERM2 off the context element (their
	// base spellings were already there as C-X1 and C-CONV11), CT-A/CT-B off
	// `page-matrix-post-meta` (already on `page-matrix-pinned-roots` as F20.2/F20.1), QL1.5
	// off `page-matrix-loops` (its convert-side twin QL1.6 was already under it), and CT-C
	// rewritten in place as `{{text src:terms,department,limit(1)|key:phone}}`, which is the
	// only genuinely new row. Nine pages moved: the seven `ctx-*`, `page-matrix-post-meta`
	// and `page-matrix-loops`. Most of the line count is packing — a removed row displaces
	// everything below it and the rest of the document reports as changed.
	//
	// The `term_*` rows THAT REMAIN are §C-CONV's before-halves, and they stay deliberately:
	// a row rendering its own braces is what unconverted stored wire looks like after the
	// removal, which is the versioning axis's whole premise rather than a row gone stale.
	//
	// The PREVIOUS capture (same date) is the removal itself, where those braces first
	// appeared. ACF Pro moved 6.8.9 -> 6.8.10 there and is recorded below; it is NOT
	// attributable for any line, because the pre-change run passed against the 6.8.9-era
	// baseline with 6.8.10 already installed.
	//
	// The 2026-09-14 capture is WooCommerce joining the fixture site (chrome only, no
	// rendered tag moved); the 2026-09-03 one is where the head-deletion rule arrived — a
	// reader hitting an ~800-line deletion further back in `git log` is looking at that.
	'captured' => '2026-12-02',

	// WordPress core, as `get_bloginfo( 'version' )` reports it. A change is a WARNING like a
	// plugin version change, never a failure. First recorded 2026-09-25, read off the site
	// with a 7.1.2 update pending and the 2026-09-24 baseline not re-captured, so it is the
	// version that baseline was running under unless core moved that one day. The evidence for
	// readme.txt's `Tested up to`: page-snapshot-normalize-test.php fails if that line names a
	// newer major.minor than the one recorded here. 7.1.2 from the 2026-09-25 capture, 7.1.3 from 2026-10-09, 7.1.4 from 2026-11-02, 7.1.5 since 2026-11-23.
	'wordpress' => '7.1.5',

	// EVERY PLUGIN THAT WAS RUNNING, not only the four this record requires. The version
	// list below answers "were the dependencies the same"; this answers "what else was in
	// the room", which is the question a moved baseline actually raises. `bws_page_snapshot_
	// env_compare()` reports a change here in BOTH directions and never blocks on it — the
	// two-axis rule above is about REQUIRED dependencies, and an unexpected co-resident
	// plugin is a thing to attribute, not a thing to forbid on a shared fixture site.
	//
	// THIS PLUGIN IS IN THE LIST. Our VERSION is excluded from the record on purpose (see
	// above); our presence is not the same claim, and omitting it would make the list a
	// curated set that the live comparison then reports as newly active on every run.
	//
	// Re-record it with the baseline, from:
	//   wp plugin list --status=active --field=file
	'active'   => array(
		'acf-extended/acf-extended.php',
		'acf-quickedit-fields/index.php',
		'admin-site-enhancements-pro/admin-site-enhancements.php',
		'advanced-custom-fields-pro/acf.php',
		'block-visibility/block-visibility.php',
		'bws-block-visibility-acf-datetime-extension/bws-block-visibility-acf-datetime-extension.php',
		'bws-catalog-order-forms/bws-catalog-order-forms.php',
		'bws-gb-dynamic-tags-extensions/bws-gb-dynamic-tags-extensions.php',
		'bws-generate-layout-conditions/bws-generate-layout-conditions.php',
		'bws-pdf-viewer/bws-pdf-viewer.php',
		'bws-user-based-terms/bws-user-based-terms.php',
		'gb-query-enhancements/gb-query-enhancements.php',
		'gb-query-filter/gb-query-filter.php',
		'generateblocks-pro/plugin.php',
		'generateblocks/plugin.php',
		'generatepress-ai/generatepress-ai.php',
		'gp-premium/gp-premium.php',
		'litespeed-cache/litespeed-cache.php',
		'mcp-adapter/mcp-adapter.php',
		'meta-box-lite/meta-box-lite.php',
		'meta-conductor/meta-conductor.php',
		'ninja-tables-pro/ninja-tables-pro.php',
		'ninja-tables/ninja-tables.php',
		'perfmatters/perfmatters.php',
		'redirection/redirection.php',
		'site-views/site-views.php',
		'slim-seo/slim-seo.php',
		'woocommerce/woocommerce.php',
		'wpcodebox2-keyed/wpcodebox2.php',
		'ws-form-pro/ws-form.php',
	),

	// Keyed by plugin FILE (the `plugin_basename()` form), because that is the key
	// `get_plugins()` returns and the only identifier that survives a display-name
	// change. `label` is for the human reading a drift line.
	'plugins'  => array(
		'generateblocks/plugin.php' => array(
			'label'    => 'GenerateBlocks',
			'version'  => '2.5.1',
			'required' => true,
		),
		'generateblocks-pro/plugin.php' => array(
			'label'    => 'GenerateBlocks Pro',
			'version'  => '2.8.0',
			'required' => true,
		),
		// Recorded for a reason no fixture row shows: it supplies no row's content, it
		// is a co-resident extension filtering every tag render. docs/testbed.md says
		// what its presence changes.
		'gb-query-enhancements/gb-query-enhancements.php' => array(
			'label'    => 'GB Query Enhancements',
			'version'  => '1.5.0-beta.2',
			'required' => true,
		),
		'advanced-custom-fields-pro/acf.php' => array(
			'label'    => 'ACF Pro',
			'version'  => '6.8.12',
			'required' => true,
		),
		// Recorded for the same reason as GB Query Enhancements above: it supplies no fixture
		// row's content, but it was running at capture and its chrome is in every baseline.
		// `required` is TRUE because deactivating it invalidates all 19 pages — one line
		// naming WooCommerce is a better failure than 19 page diffs with no stated cause.
		'woocommerce/woocommerce.php' => array(
			'label'    => 'WooCommerce',
			'version'  => '11.3.1',
			'required' => true,
		),
		// OPTIONAL. Inert on the front end (28 of 28 pages match with it active), so no baseline
		// depends on it; it is here because what it does with our registrations is measured by
		// `tools/debug/gpai-exposure-check.php` and moves with its version. Deactivating it is
		// part of that check, so it must not fail the run.
		'generatepress-ai/generatepress-ai.php' => array(
			'label'    => 'GeneratePress AI',
			'version'  => '1.0.0',
			'required' => false,
		),
	),
);
