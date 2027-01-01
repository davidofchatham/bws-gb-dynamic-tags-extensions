# The fixture testbed — operating it

How to run WordPress integration checks for this plugin. The pure harnesses under `tools/test/`
can't reach anything WP-dependent (ambient context, ACF/meta reads, GB render, the editor React
controls); this is what covers that half. `CLAUDE.md` §Development owns the two-layer rule and
points here; this page owns the operation.

**Prefer routing integration smoke tests through the testbed over hand-built pages or live-site
probes.** The manual `tools/test/*-test-matrix.md` files (integration rows exercised by hand or via
`render-tag`) are noted per trigger in [`update-triggers.md`](update-triggers.md) — run them against
the testbed, never the live/cached site.

## Where the commands live

**All `bin/*.sh` commands below live in the ENV repo, not this one.** Run them from the **WSL Ubuntu
shell** in `~/wp-litespeed` — Windows Git Bash cannot reach it. Name the env, not its location.
There is no `bin/` in this plugin repo.

**A co-resident plugin's installed source** (ACF Pro, WooCommerce, GB Pro and the rest) is plain files under `~/wp-litespeed/sites/testbed/html/wp-content/plugins/` in WSL, which Read and Grep reach from Windows through `\\wsl$\Ubuntu` plus that path with `~` expanded. Read a plugin's code there, not by running a container. **WordPress core** is under the same docroot (`~/wp-litespeed/sites/testbed/html/wp-includes/`), and it is the version `env-versions.php` records; a WordPress copy elsewhere on the machine may be a different version.

**From Windows,** wrap the same call: `wsl.exe -d Ubuntu -- bash -lc 'cd ~/wp-litespeed && bin/wp.sh testbed <cmd>'`. The plugin is mounted at `/plugins/bws-gb-dynamic-tags-extensions` in the wpcli container, so an `eval-file` path starts there.

**wp-cli runs in the `wpcli` container (`bin/wp.sh` does this), never through `docker exec` into the web container** — the env's `testing-against-the-env.md` rule 5 and README §wp-cli own why. `curl` against `testbed.test` is the exception, because a page fetch IS a web request (and see its rule 4 for how to make one).

**Many renders: one wpcli container, a loop inside it** — never `bin/wp.sh` in a loop, which starts a container per call before WordPress boots. Sequential, from `~/wp-litespeed` (measured 2026-10-22):

```
docker compose run --rm --no-deps --entrypoint bash wpcli -c '
for t in "{{text key:email}}" "{{datetime_single src:site|key:org_party_datetime}}"; do
  wp --path=/var/www/vhosts/testbed/html bws render-tag "$t" --url=https://testbed.test/department/support/ --porcelain; echo
done'
```

A tag census across URLs is the env's `bin/replay-tags.sh`. A sweep that outlives a tool timeout keeps running in the background: check `docker ps` before starting another. A `request failed` or 500 during a page fetch may be the env's memory trap (README: `lsphp-memwatch`); read its log before retrying.

Write a throwaway wp-cli script to the repo's `.scratch/` and run it with `bin/wp.sh testbed eval-file /plugins/bws-gb-dynamic-tags-extensions/.scratch/<file>`, not as an inline `wp eval`: shell quoting through `wsl.exe` breaks the inline form. A script outside the repo, or one run from Git Bash, needs the env's path handling (`MSYS_NO_PATHCONV=1`, a `/mnt/...` path, or the script piped on stdin to `eval-file -`): read the Git Bash passages of its `testing-against-the-env.md`.

## Two entrypoints

### Render a tag with real ambient context

```
bin/wp.sh testbed bws render-tag '{{...}}' --url=https://testbed.test/<context>/
```

`--loop-item=<post_id>` for a synthetic query-loop item, `--preview` for the editor tag configuration preview, `--porcelain` for output-only. Runs the
real main query so `is_tax()` / queried-object / current-post are genuine. This is the cheap
what-if / discovery-row engine — use it before building a page to answer "what does this tag do on
context X". To compare a list of tags on two builds (before and after a fix), use `tools/debug/ab-render.sh <tags-file> <url> [before-ref]`: it renders the ref (default `HEAD`) and then the checkout it is run from, without switching the git state, and both arms load the checkout's `tools/fixtures/`, so only the plugin differs; a row that reads SAME on both builds means the probe proved nothing for the fix. For a whole page (a query-loop row, or a row not yet in the snapshot baseline), `tools/debug/ab-render.sh --page <url> [before-ref]` renders any testbed page URL on both builds and diffs the two under the page snapshots' normalization.

### (Re)seed fixture state

```
bin/seed.sh testbed core-structures
```

Seeding does not verify. To verify the seeded state (ends in `VERIFY PASSED`, and compares the page snapshots too):

```
bin/wp.sh testbed eval-file /plugins/bws-gb-dynamic-tags-extensions/tools/fixtures/core-structures/verify.php --url=https://testbed.test/matrix-post-meta/
```

After a fixture change, `sh tools/debug/testbed-cycle.sh` (from Git Bash) seeds, recycles the web workers, and verifies in one run; add `--capture` to rewrite the snapshot baseline before the verify, under the capture rules in [§Page snapshots](#page-snapshots--the-committed-rendered-output-baseline).

Idempotent. The `core-structures` **blueprint** (`tools/fixtures/core-structures/`) seeds the state
the `*-test-matrix.md` files assume — matrix pages are split by source-state (`matrix-post-meta`,
`matrix-terms-valid|mixed|junk`); tag families accrete rows into them. A page that splits on
something else says so in its own builder docblock — `matrix-loops`, whose axis is the loop
context a row renders inside.

**A row that reads inside a GB Pro query loop belongs to `loop-test-matrix.md` §LR on `/matrix-loop-rows/`**, reading other pages' fields by id, not to the family page of the field it reads.

**Before proposing a new page, list the existing ones:** `grep -n "content_builder" tools/fixtures/core-structures/manifest.php`. Several tag families already have a page of their own (`matrix-datetime`, `matrix-table`, `matrix-links` among them), and new rows for that family land there.

**Group rows by tag in [`tag-reference.md`](tag-reference.md) Catalog order** (the §Base tag GB types
table sequence: text→content→title→permalink→image→datetime_single→datetime_range→email→phone→join→
table→call), NOT arrival order. Applies to `*-test-matrix.md` sections AND the visible `blocks.php`
row groups — forward-going: new rows slot into Catalog position; existing files reorder
opportunistically when touched.

**A new tag's Catalog placement is a DECISION — ASK for it if not already specified, never default to append-at-end.** E.g. `{{table}}` sits after `{{join}}`, not after the `call` outlier.

See `tools/fixtures/core-structures/README.md`. The design record that produced this testbed: [`design-history/fixture-testbed.md`](design-history/fixture-testbed.md).

## Sweeping a tag set across contexts — one WP boot per CONTEXT, never one per cell

A before/after sweep (render every tag string in a set against every context in a set, on two builds, and diff) is the measurement a refactor that should move nothing is held to. Do NOT build one out of `wp bws render-tag` calls, one per cell: a fresh `wp` invocation reboots WordPress and reloads the plugin over the 9p `PLUGINS_ROOT` mount, about 3 seconds a call, so a 73-tag × 14-context sweep spends about 50 minutes per arm on bootstrap alone, and both arms are needed. Slowness here is bootstrap COUNT, not machine load.

Boot once per CONTEXT instead and render the whole tag list in-process, through the same seam the command wraps; the same 1022-cell sweep runs in 30 seconds. The whole driver:

```php
// wp eval-file sweep-tags.php <tags.json> --url=https://testbed.test/<context>/
$tags = json_decode( file_get_contents( $args[0] ), true );
$ctx  = (string) ( WP_CLI::get_runner()->config['url'] ?? '' );
if ( '' !== $ctx ) {
	// --url sets QUERY_STRING, not $_GET: without this a ?s= URL renders as the home page.
	// A plugin that froze $_GET at plugins_loaded never sees it (limit stated in tools/harvest-replay/replay-tags.php).
	$query = (string) parse_url( $ctx, PHP_URL_QUERY );
	if ( '' !== $query ) {
		parse_str( $query, $parsed );
		$_GET     = $parsed;
		$_REQUEST = array_merge( $_REQUEST, $parsed );
	}
	wp();   // --url only set $_SERVER; this is what makes the main query genuine.
}
$instance          = new stdClass();
$instance->context = array();   // add 'bwsEditorPreview' => true for the preview arm.
$path = '' === $ctx ? '(none)' : ( wp_parse_url( $ctx, PHP_URL_PATH ) ?: '/' );
foreach ( $tags as $tag ) {
	$out = (string) GenerateBlocks_Register_Dynamic_Tag::replace_tags( $tag, array(), $instance );
	echo $path . "\t" . $tag . "\t" . str_replace( array( "\n", "\r" ), ' ', $out ) . "\n";
}
```

Driven by a shell loop over the context list, one `wp eval-file … --url=<ctx>` per context, inside one wpcli container (§Where the commands live). It is small enough to rewrite per sweep and lives in `.scratch/` with the tag list; the sweeps themselves are throwaway, not instruments.

**Contexts stay in SEPARATE processes, and that is the load-bearing half.** Re-running `wp()` over a live `$wp_query` inside one boot is where per-request memoization leaks one context's ambient answers into the next, and a sweep that lies is worse than a slow one. The saving is already 34× without it.

**Do NOT `trim()` a cell.** Cross-validated 2026-09-23 against the per-cell version on one build: the two agree on every cell except trailing whitespace, which the trimming version was discarding — and an `as:alt` read returns a single space from the `generateblocks_dynamic_tag_replacement` alt pad, so trimming turned 80 genuinely rendered cells into apparent empties in that run.

**Read the non-empty cell count before trusting a zero diff.** A sweep whose cells are nearly all empty proves nearly nothing, and most fixture state is narrow: the image surface, for instance, is `feature_image` on three posts plus the `team_members` row photos, with no featured images, no term images and no site logo seeded at all (which is what `fold-test-matrix.md` F9a.7/F9a.8 record as vacuous). A tag set harvested from the matrices will mostly miss it.

## Two layers of staleness sit between an edit and what you read

### The page cache

**Front-end pages are LiteSpeed-cached, so cache-bust when eyeballing after a reseed** — otherwise new fixture rows read as MISSING when they seeded fine. The bust command, its shell traps and when `litespeed-purge` works instead are owned by the env repo `README.md` §"Page cache".

### The bytecode cache — quieter, and it invalidates whole experiments

The container's opcache can serve a front-end request pre-edit bytecode for about two minutes after a source edit while the disk bytes are already correct — no cache-bust and no file check can see it (env README §"Caching that fails green" owns the mechanism).

That makes front-end MUTATION testing silently vacuous: two mutations that blank a whole fixture section both read as "no change". Run `bash ./bin/recycle-lsphp.sh || exit 1` from `~/wp-litespeed` between arms, instead of restarting the whole container or waiting the window out. **Never inline `killall` or `pkill` in a script here** — the env's `testing-against-the-env.md` rule 3 owns why.

WP-CLI is exempt (`opcache.enable_cli = Off`), so `render-tag` sweeps need none of this.

### Not staleness, but it fails a sweep the same way — `{{email}}` obfuscation

`antispambot()` decides per CHARACTER, via `mt_rand()`, whether to emit a numeric entity, so with obfuscation ON every `{{email}}` output differs from ITSELF between two renders of the same build. A before/after comparison then reports diffs that are one address under two coin-flips, and reports them as confidently as a real regression. **The fixture seeds it OFF for that reason** — `tools/fixtures/core-structures/manifest.php`'s `bws_dynamic_tags_settings` entry owns the decision and the measurement; the plugin itself still ships obfuscation ON, so this is a fixture default and not the product's. If a sweep starts showing entity-encoded addresses, someone turned it on and did not turn it back. Page snapshots are immune either way (the normalizer decodes ASCII numeric references once), so this bites `render-tag` work only.

## Checking the editor: open a stored tag's panel with Claude in Chrome

An `editor (Claude in Chrome)` row is reachable. The testbed is an ordinary page at `https://testbed.test/wp-admin` and the browser is already signed in, or signs in with the account in `testing-against-the-env.md` in the wp-litespeed environment's docs (read it there; this repo does not repeat it). Measured 2026-12-19 on `refs-term-user-kinds/04`, in about 15 calls.

The Claude in Chrome window size varies by session; the measured run had a phone-sized one (439 by 789), where the block toolbar scrolls sideways and the panel opens as a bottom sheet. Read `window.innerWidth` first, take a screenshot before every click and use its coordinates (never coordinates from an earlier run), and expect a different layout on a wider window.

1. Open the fixture page: `https://testbed.test/wp-admin/post.php?post=<ID>&action=edit` (`Matrix: Refs` is 900024; the Pages list gives the rest).
2. Find the block holding the tag with `javascript_tool`: `wp.data.select('core/block-editor').getBlocks()`, walk `innerBlocks`, and match the tag text in `attributes.content`. Select it with `wp.data.dispatch('core/block-editor').selectBlock(<clientId>)`.
3. In the block toolbar press **Edit** (not Preview), put the caret inside the tag text, and press the database icon. The Dynamic Tags panel lists the block's stored tags; click one to open its controls.
4. Pick a value in a control, then read the tag it would write from the panel's "Dynamic tag to insert" textarea (`javascript_tool`, `aria-label` match). Control labels read the same way, from `label` elements. This is how a control's write is checked without inserting anything.
5. Close the panel with the X, never **Insert dynamic tag** or **Save**, and confirm `wp.data.select('core/editor').isEditedPostDirty()` is `false`. Close the tab.

`javascript_tool` refuses a result that contains a URL with a query string (`[BLOCKED: Cookie/query string data]`), so return ids and text, not `href`s.

## MANDATORY when adding matrix rows — also make them VISIBLE

Every new `*-test-matrix.md` row group MUST additionally be generated as browsable/editable GB blocks
on the testbed pages, via the blueprint's `blocks.php` (`bws_fixture_gb_section` + `_row` under the
right `content_builder`; add a NEW builder + dispatcher entry + `content_builder` on the fixture when
the rows resolve on a post type with no page content yet — e.g. join's `staff_join` on the staff
singles).

The user browses these on the actual site — front end to eyeball, editor to interact with controls /
check reveal rows. Do NOT leave rows as `render-tag`-only. Reseed + curl the front end (with the
`?nocache=` bust above — a cached page hides brand-new rows) to confirm before commit.

A row that cannot have a visible block states `no visible block: <where it is checked>` in the row. A whole matrix states it once, on its own line near the top. The usual places are `editor (Claude in Chrome)`, `render-tag`, and `admin screen`; any place may be named. Examples of rows that cannot: a bare tag needing a term ARCHIVE as ambient context (text T4), synthetic per-field blanking with no fixture (join J23/J24), a tag string carrying literal HTML, which the fixture text block's own markup would parse before the tag ever sees it (text T12.8), and a row that exercises an admin screen only (the Migration Tool, a settings page).

`tools/test/matrix-coverage-test.php` fails a row that has neither a block nor the phrase, and a block with no row. Its header states how a block id matches a row id, and holds the list of gaps tolerated when it landed. It also fails a `bws_fixture_gb_row`, `_empty_row` or `_block_host_row` label that holds `{{`: GenerateBlocks parses it as a tag and the whole row renders empty, label included.

Adding rows or fields to a tab-indented fixture file (`blocks.php`, `seed.php`, `manifest.php`)? `node tools/debug/insert-after.js <file> <anchor> <offset> <textfile>` inserts after one uniquely matching line and keeps the file's line endings, so the Edit tool's exact-indent match is not needed.

NB the visible rows are a bug surface `render-tag` cannot reach, and `wptexturize` is only part
of it. A front-end request renders each tag inside a real block, on a real query, through
`the_content` — `$block` is empty under `render-tag`, term and user loops cannot be faked at any
flag combination, and `--porcelain` skips the content filters entirely. (Straight quotes do turn
curly there, so keep using prime marks `′`/`″` for units.) The page snapshots below are what pin
that path; [`update-triggers.md`](update-triggers.md#page-snapshot-instrument-or-baseline-change)
owns what a clean run of them does and does not prove.

## Page snapshots — the committed rendered-output baseline

`tools/test/page-snapshots.php` curls every fixture page, normalizes away per-render churn, and
diffs the result against a baseline committed under `tools/test/snapshots/`. It is the only
instrument here that renders a tag the way a visitor gets it (above), so it is what a change that
could move rendered output is measured against.

```
php tools/test/page-snapshots.php              # compare against the baseline (exit 1 on diff)
php tools/test/page-snapshots.php --capture    # write/refresh the baseline
php tools/test/page-snapshots.php --base-url=https://other.test
```

**Run it from the host, from the repo root** — the repo is bind-mounted read-only into the
container, so a capture under `wp eval-file` can write nothing. Comparison only reads, so
`verify.php` runs it in-container as part of every verification — you do not have to remember to.

**CAPTURE FROM A CLEAN SEED, never from a long-lived `testbed`.** From the env repo, restore the emptied starting point and seed the whole family, then capture from this repo:

```
bin/snapshot.sh --site testbed --restore clean-base
bin/seed-all.sh testbed --continue-on-failure   # the old baseline fails core-structures' verify; that is the one expected failure
php tools/test/page-snapshots.php --capture     # from this repo
```

A site that has accumulated other content can differ from that baseline where this blueprint does not own the output: recent comments, an unscoped date archive, WooCommerce's default product category. `clean-base` exists only in this machine's `sites/testbed/snapshots/` and the env owns it. If it is missing or needs a change, ask the env; don't re-make it yourself (env README, *The testbed base*).

**One exception: capturing on the existing `testbed` is allowed when both hold.** The capture writes only the pages your change is expected to move (every other page prints `[same] ... (left as is)`), and `git diff` on the baseline shows only the rows you added or changed. Anything else written or changed means a clean seed. This proves your rows match; it does not prove the baseline reproduces from a clean seed, which the env's isolation run does (the env's `testing-against-the-env.md` §"The isolation run" owns the command and what it covers).

**NOT ASSERTED, because it differs between two sites holding the same fixtures:** post, term, author and menu-item ids in classes, WooCommerce attributes and quoted tag strings; the upload month in image URLs; WooCommerce's offer expiry date; the theme footer's copyright year; the theme's navigation and its body classes. A changed post or term id therefore does not show in a diff by itself. Attachment ids ARE asserted, and the manifest pins them. `bws_page_snapshot_normalize()` owns the rules.

**The page set comes from the blueprint manifest**, not from a list kept in the script: every
`posts` entry carrying a `content_builder` is snapshotted, so a new fixture page enters the set
by existing. Nothing to register.

**Every list on a fixture page that shows the site's posts, terms or products is scoped to the manifest, so another fixture set's content does not move a baseline.** The fixture site is shared, and an unscoped listing shows whatever any set seeded. The `bws_fixture_core_structures_scope_*` hooks and the Recent Posts begin/end pair in `schema.php` do the scoping, and their docblocks own each mechanism and why: main-query listings (post-type archive, latest-posts home, taxonomy archive) take `?bwsfx_scope=core`, which the manifest paths carry; secondary queries are scoped by the page itself. A new listing on a fixture page needs its scope added there, or the next unrelated fixture set moves the baseline.

**Cache-busting is built in** (the §page cache rule above applies to this instrument too, and it
generates its own bust value per request — do not wrap it in one). A reseed does not invalidate
the baseline either: `post_modified` and its siblings are normalized out, so `bin/seed.sh` and
`--capture` are independent operations.

**The environment the baseline was captured under is recorded** in
`tools/fixtures/core-structures/env-versions.php` — GenerateBlocks, GB Pro, GB Query Enhancements
and ACF Pro, plus the WordPress core version, with our own version deliberately excluded (that file's header has why, and owns which
entries must be present). `verify.php` prints the comparison ahead of the page results, under `--- environment the baseline was captured under ---`; `sh tools/debug/dependency-bump.sh` prints just that section, the failures and a coverage line. A version drift line is a
**WARNING**: it exists to tell you a diff below is attributable to a dependency rather than to your
change. A dependency the record requires and the site cannot use **FAILS the run, naming it**,
instead of skipping, so deactivating one is enough to stop a verification.

**Every plugin that was ACTIVE at capture is recorded too**, in the same file's `active` list — not only the four required above. Re-record it from `wp plugin list --status=active --field=file` whenever you re-capture. A plugin activated or deactivated since capture prints as a **WARNING** in both directions and never fails the run: the fixture site is shared, so an unexpected co-resident plugin is something to attribute a diff to, not something to forbid. A warning with no page diff under it needs nothing done — say so in the commit rather than re-capturing to make it quiet.

**A plugin toggle no longer moves the baseline:** the document head is not captured (bar `<title>`, the two description metas and any `bws-*` `<style>`), so you can activate and deactivate unrelated plugins on the fixture site without invalidating it, and the warning line above is how you find out it happened. `docs/update-triggers.md` owns what that costs.

**All four must be ACTIVE on the fixture site, GB Query Enhancements included.** It supplies no fixture row's content; it is a co-resident extension that filters our tag rendering itself, from three PHP hooks that run on every tag render — [`coresident/gb-query-enhancements.md`](coresident/gb-query-enhancements.md#its-php-hooks-on-tag-rendering-and-what-each-means-for-us) enumerates them and owns that half. Every baseline below was therefore captured with them in the chain, and the defect that made that visible is GitHub [#123](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/123).

What makes the declaration load-bearing is that **nothing else in the tree notices if it goes**: measured 2026-08-24, with it deactivated all nine snapshot pages still matched the baseline and the dependency check was the only failure.

**Re-capture and re-record in the SAME commit** — `env-versions.php`'s header owns why. A capture
with any page unreachable **writes nothing at all**: every fetch completes before the first write,
so the baseline on disk is left untouched and the run exits non-zero. The one case that escapes
that guard is a write failing partway through, which does leave a mixed set on disk — the run says
so explicitly and asks you to re-run rather than commit.

`php tools/test/page-snapshot-normalize-test.php` covers the pure half (normalization, diffing,
deriving the page set) with no site and no network.
