=== GenerateBlocks Dynamic Tag Extensions by BWS ===
Contributors: david-mitchell
Requires at least: 6.5
Tested up to: 7.0
Requires PHP: 8.1
Stable tag: 1.26.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Tags reimagined. See README.md for overview and CHANGELOG.md for version history. Requires GB Pro.

== Upgrade Notice ==

= Unreleased =
⚠ Security release. Script and style blocks, forms, and SVG stored in fields no longer print. {{content}} hides password-protected posts until unlocked. A rows or refs step from the site reads only allowed options. Developers: repeater rows passed to bws_dynamic_tags_source_visible lose four keys.

= 1.26.0 =
⚠ For developers: bws_loop_item_is_post_or_row() is removed, so custom code that calls it now causes a fatal error. bws_read_field() with no post ID now returns null inside a query loop. Sites with no custom integration code are unaffected.

= 1.23.0 =
⚠ For developers: ten unused methods are removed from SourceInterface and AbstractSource. Custom code that calls one on a source that does not override it now causes a fatal error; delete the call. The changelog lists them. Sites with no custom integration code are unaffected.

= 1.22.0 =
⚠ For developers: custom code that still calls TagTemplateRegistry::register_modifier() now causes a fatal error. It has registered nothing since 1.21.0; offer your source as a chain root instead. Sites with no custom integration code are unaffected.

= 1.21.0 =
⚠ The {{term_}} tags are removed: any still in your content prints as literal text. Run the Migration Tool before or right after updating. Also: {{content}} with only a field key now reads that field, and a tag printing several values now links each one.

= 1.20.0 =
⚠ {{term_}} tags are deprecated and will be removed soon. Two fixes in the meantime: On a post, if no term was selected, they now return nothing instead of sometimes reading an unrelated term with the same ID as the post; with a taxonomy set, they now reach the current post's first matching term.

= 1.19.0 =
Tags on archives, search, 404 and blog home now show that page’s own heading, not an unrelated post’s; same fix in term and user query loops. ⚠ 1) bws_get_loop_row_context() renamed, no shim; search custom code first. 2) WooCommerce product loops and blog-home {{content}} now render nothing.

= 1.18.0 =
⚠ Two changes and a fix. Taxonomy-sourced Content, Permalink and Image tags show the first term only now, not the first with a filled field. Drafts and private posts resolve only for users allowed to see them; trashed posts never. The Migration Tool stops re-listing image tags it cannot convert.

= 1.17.0 =
⚠ Ran the Migration Tool before? Check for loss of new-tab settings on link-wrapped tags and show-year/show-midnight settings on pre-1.6 datetime tags. New: multi-step source paths; result limit of 0 or -1 means no limit; unusable sources output nothing, not from the current context; and more.

= 1.16.0 =
⚠ {{join}} options Fallback Text and Separator have been revised from 1.15.0 and require manual reconfiguration in the editor if already used. Image tags now fold size into the Return option string; rendering is unchanged, but run the Migration Tool to avoid mixed options after future edits.

= 1.15.1 =
⚠ Fixes a bug in 1.15.0 that breaks WP-CLI. If you run 1.15.0, every wp command on that site stops early and does nothing, including wp search-replace during a domain move. Update before running WP-CLI again. Sites that never use WP-CLI are unaffected.

= 1.14.0 =
⚠ Old deprecated tags are no longer registered as of v1.14.0. After upgrading, any instances in content will return the unprocessed tag strings on the frontend. Scan and migrate with the Migration Tool (Settings > Tag Extensions) before updating.
