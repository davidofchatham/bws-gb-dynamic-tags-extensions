<?php
/**
 * core-structures blueprint — manifest (the data contract).
 *
 * Pure data: what the seeded site contains, keyed by stable fixture slugs.
 * Consumers (matrices, future Playwright, composing blueprints) pin against
 * these slugs + `version`. Bump `version` on any breaking key change.
 *
 * Manifest owns DATA; matrices own ASSERTIONS. Row refs in comments are
 * provenance pointers, not expectations.
 *
 * Schema (field groups / CPT / registered meta) lives in schema.php;
 * the applier lives in seed.php.
 */

return array(
	'blueprint' => 'core-structures',
	'version'   => 71, // A version bump adds its entry to HISTORY.md, beside this file.

	// The root of the blueprint family: it composes on nothing, and says so. A family
	// blueprint with no `composes_on` at all fails the env's manifest check.
	'composes_on' => null,

	// Keys this blueprint DEFINES (collision rule: later blueprints must not
	// redefine these — compose + reuse instead).
	'defines'   => array(
		'post_types' => array( 'staff' ),
		'taxonomies' => array( 'department', 'kb_topic', 'access_tier' ),
		'acf_groups' => array(
			'group_bwsfx_staff_contact',
			'group_bwsfx_site_settings',
			'group_bwsfx_event_details',
			'group_bwsfx_event_schedule',
			'group_bwsfx_team',
			'group_bwsfx_roster',
			'group_bwsfx_features',
			'group_bwsfx_page_builder',
			'group_bwsfx_department',
			'group_bwsfx_author',
			'group_bwsfx_linked_records',
		),
		'registered_meta' => array( 'bws_global_note', 'bws_page_only', 'subtitle', 'bws_cat_note' ),
		'users'           => array( 'fixture-author' ),
	),

	// Structures this blueprint seeds into and another plugin owns (category => key => owner),
	// for the env's manifest check. List only what that plugin REGISTERS: a listed meta key
	// has to exist in the registered-meta list, which the other `_generate_*` keys seed.php
	// writes do not. WordPress core structures have no owner and stay out.
	'uses'      => array(
		'post_types'      => array(
			'product'     => 'plugin:woocommerce',
			'gp_elements' => 'plugin:gp-premium',
		),
		'registered_meta' => array(
			'_generate_block_type' => 'plugin:gp-premium',
			'_generate_hook'       => 'plugin:gp-premium',
		),
	),

	// Fixture users. author-fixture is the author-archive context fixture
	// (context-test-matrix C3/C13): display_name + description (bio) meta give
	// the {{title}}/{{content}} author analogs a real payload, and it authors a
	// visible post so /author/fixture-author/ is non-empty.
	'users' => array(
		'author-fixture' => array(
			'user_login'   => 'fixture-author',
			'user_nicename' => 'fixture-author',
			'display_name' => 'Fixture Author',
			'user_email'   => 'author@example.test',
			'role'         => 'author',
			'description'  => 'Fixture Author writes the sample posts that back the author-archive context rows. This bio is the user description meta the {{content}} author analog reads.',
		),
		// The gate corpus's NEGATIVE viewer (v14, §F17.7). It owns nothing and
		// appears on no archive; its whole job is to be a logged-in user who still
		// cannot read another author's draft. The role is what makes it work: the
		// existing bwsut-editor has `edit_others_posts` and therefore READS the
		// draft, so using an editor here would measure the opposite fact and pass.
		'author-other'   => array(
			'user_login'    => 'fixture-other-author',
			'user_nicename' => 'fixture-other-author',
			'display_name'  => 'Other Author',
			'user_email'    => 'other-author@example.test',
			'role'          => 'author',
		),
	),

	// User meta per fixture user slug (#144). Values are ATTACHMENT slugs, resolved to the
	// seeded attachment id at write time. A name with an ACF key in seed.php's `user` map is
	// written through update_field(); any other name is plain user meta (the non-ACF shape).
	'user_fields' => array(
		'author-fixture' => array(
			'author_photo_array' => 'fixture-photo',
			'author_photo_url'   => 'fixture-photo',
			'author_photo_id'    => 'fixture-photo',
			'author_photo_plain' => 'fixture-photo',
			'author_home_dept'   => 'department-support', // v68 (§F28): a Taxonomy field on a user.
			'author_job_title'   => 'Staff Writer',       // v69 (§F29): plain user meta, the `text` key read over a users chain.
		),
		'author-other'   => array(
			'author_job_title' => 'Copy Editor', // v69 (§F29): a second user, so a list's stored order is visible.
		),
	),

	// Seeded media attachments, keyed by stable fixture slug. seed.php generates a
	// tiny solid-color PNG in the uploads dir and registers it as an attachment
	// (idempotent — re-uses an existing attachment with the same _bws_fixture_slug
	// meta). Used as the target for image-field reads (FW-52 {{image}} editor rows).
	'attachments' => array(
		// ATTACHED to a page (v32, FW-169): `post_parent` is a fixture POST key, applied after
		// posts exist. `parent` on an attachment is the post it is attached to, not a folder.
		'kb-diagram' => array(
			'id'          => 900001, // pinned; seed.php section 3b owns why.
			'title'       => 'Parent Step Diagram',
			'alt'         => 'Parent step diagram alt text',
			'color'       => '6aa84f',
			'filename'    => 'parent-step-diagram.png',
			'post_parent' => 'page-matrix-parent-mid',
		),
		// The desk riser's product image. Without one WooCommerce serves its own lazily generated
		// placeholder attachment, whose URL moves whenever anything regenerates its image sizes
		// (measured 2026-11-16: `woocommerce-placeholder.webp` became `-600x600.webp` with no
		// WooCommerce version change). Only this ONE product carries it, as only its single page
		// is snapshotted.
		'product-desk-riser-photo' => array(
			'id'       => 900002,
			'title'    => 'Desk Riser Photo',
			'alt'      => 'Adjustable desk riser photo alt text',
			'color'    => 'c27c0e',
			'filename' => 'desk-riser-photo.png',
		),
		'fixture-photo' => array(
			'id'       => 900003,
			'title'    => 'Fixture Photo',
			'alt'      => 'Fixture photo alt text',
			'caption'  => 'Fixture photo caption',
			'color'    => '4a90d9', // solid fill (hex, no #) so the generated PNG is deterministic.
			'filename' => 'fixture-photo.png',
		),
		// The REPEATER-ROW photos (v24, FW-74 ticket 05). Two more attachments rather
		// than reuse, and both facts a row read asserts depend on it: the page's own
		// `feature_image` is `fixture-photo` above, so a row pointing at it could not be
		// told from the surrounding-page leak the row arm replaced; and the two rows
		// differ from each other, so "the collapsing read takes the FIRST row" is
		// readable off the output instead of being indistinguishable from "takes the
		// last". Distinct colors so the generated PNGs differ too.
		'fixture-photo-alice' => array(
			'id'       => 900004,
			'title'    => 'Alice Photo',
			'alt'      => 'Alice photo alt text',
			'caption'  => 'Alice photo caption',
			'color'    => 'd94a4a',
			'filename' => 'fixture-photo-alice.png',
		),
		'fixture-photo-bob'   => array(
			'id'       => 900005,
			'title'    => 'Bob Photo',
			'alt'      => 'Bob photo alt text',
			'caption'  => 'Bob photo caption',
			'color'    => '4ad97a',
			'filename' => 'fixture-photo-bob.png',
		),
		// NON-IMAGE attachments (v58, FW-197, media-root-test-matrix.md): what `{{image src:media,<ID>}}`
		// renders for an item that is not itself an image. `mime` makes the seeder write `bytes` as
		// the file and skip image metadata; `thumbnail` names another attachment's slug, set as the
		// item's own `_thumbnail_id`. The episode borrows Alice's photo, a distinct one from the
		// page's own, so the row says WHICH image came back.
		'fixture-brochure'     => array(
			'id'       => 900006,
			'title'    => 'Fixture Brochure',
			'mime'     => 'application/pdf',
			'bytes'    => "%PDF-1.4
%%EOF
",
			'filename' => 'fixture-brochure.pdf',
		),
		'fixture-episode'      => array(
			'id'        => 900007,
			'title'     => 'Fixture Episode',
			'mime'      => 'audio/mpeg',
			'filename'  => 'fixture-episode.mp3',
			'thumbnail' => 'fixture-photo-alice',
		),
		'fixture-episode-bare' => array(
			'id'       => 900008,
			'title'    => 'Fixture Episode Bare',
			'mime'     => 'audio/mpeg',
			'filename' => 'fixture-episode-bare.mp3',
		),
	),

	// WooCommerce PRODUCTS (v21, FW-100), keyed by stable fixture slug. Seeded
	// through WooCommerce's own CRUD rather than the `posts` loop above: a product
	// that `wc_get_products()` will return needs a `product_type` term, a
	// `_price`/`_regular_price` pair and a `wc_product_meta_lookup` row, and
	// wp_insert_post() writes none of them. The product loop fixture queries through
	// wc_get_products(), so a hand-built post would seed an empty loop and the page
	// would read as broken rather than as the refusal it exists to show.
	//
	// Looked up by SKU on reseed (wc_get_product_id_by_sku), not by post_name: a SKU is
	// the identifier a product already has to carry, and WooCommerce enforces its
	// uniqueness for us.
	//
	// Three, and their TITLES ORDER DETERMINISTICALLY under the loop's `orderby:title
	// ASC` — Adjustable Desk Riser, Cable Management Kit, Workshop Tool Chest. Prices
	// and SKUs are distinct per product for the same reason every other corpus here
	// carries distinct values: a row that leaked its neighbour would otherwise print a
	// plausible value.
	//
	// ONE of the three carries a `content_builder` and a `meta` map (v22): its
	// description becomes the AMBIENT product surface, a single-product page carrying
	// our tags outside any loop (context matrix §C-PROD). One and not three, because the
	// ambient route does not vary per product and two more would be two more snapshot
	// files pinning the same answer. The builder key is also what puts the product into
	// the page-snapshot set at all — `page-snapshots.php` selects on it, exactly as it
	// does for `posts`.
	'products' => array(
		'product-desk-riser' => array(
			'name'            => 'Adjustable Desk Riser',
			'slug'            => 'adjustable-desk-riser',
			'sku'             => 'BWSFX-DR-01',
			'regular_price'   => '149.00',
			'description'     => 'Sit-stand converter for a standard office desk.',
			'content_builder' => 'product_single',
			'image'           => 'product-desk-riser-photo', // an `attachments` key.
			// PLAIN postmeta, not ACF: what §C-PROD.3 measures is that a product custom
			// field is ordinary postmeta read by the ordinary route, and an ACF field
			// group scoped to products would put ACF's own resolution in front of it.
			'meta'            => array(
				'product_note' => 'Ships flat-packed in two cartons.',
			),
		),
		'product-cable-kit' => array(
			'name'          => 'Cable Management Kit',
			'slug'          => 'cable-management-kit',
			'sku'           => 'BWSFX-CM-02',
			'regular_price' => '24.50',
			'description'   => 'Trays, clips and sleeves for one desk.',
		),
		'product-tool-chest' => array(
			'name'          => 'Workshop Tool Chest',
			'slug'          => 'workshop-tool-chest',
			'sku'           => 'BWSFX-TC-03',
			'regular_price' => '389.00',
			'description'   => 'Five-drawer rolling chest for the workshop floor.',
		),
	),

	'terms' => array(
		'department-support'   => array(
			'taxonomy' => 'department',
			'name'     => 'Support',
			'slug'     => 'support',
		),
		'department-sales'     => array(
			'taxonomy'    => 'department',
			'name'        => 'Sales',
			'slug'        => 'sales',
			// Term description — makes the shipped term-kind {{content}} analog
			// (context-test-matrix C17) assert a value instead of vacuous-pass.
			'description' => 'The Sales department term. This description is the term-kind {{content}} analog on a /department/sales/ archive.',
		),
		'department-warehouse' => array(
			'taxonomy' => 'department',
			'name'     => 'Warehouse',
			'slug'     => 'warehouse',
		),
		// The UNSTAFFED department (v16). Assigned to no post, ever — that is the
		// whole fixture: `{{term_count}}` on it returns a bare '0', the fourth
		// tag NOT ours measured reaching the falsy-replacement guard
		// (includes/hooks.php) and the one that needed a term query loop before it
		// could be pinned (loop matrix §QL3).
		//
		// Invisible to every other row by construction: each existing department
		// read walks the terms ASSIGNED TO A POST (`srcTermIn:department`,
		// `src:terms,department`), and nothing enumerates the taxonomy. A term loop
		// reaches it only with `hide_empty` off, which no other fixture sets.
		'department-workshop'  => array(
			'taxonomy'    => 'department',
			'name'        => 'Workshop',
			'slug'        => 'workshop',
			'description' => 'The Workshop department term. Deliberately carries no posts, so its term count is zero.',
		),
		// v33 (FW-144): a description in the shape that used to print as one run of text —
		// blank-line paragraphs with inline markup, no block tag. Assigned to no post.
		'department-annex'     => array(
			'taxonomy'    => 'department',
			'name'        => 'Annex',
			'slug'        => 'annex',
			'description' => "The Annex handles overflow orders.\n\nIt shares the <strong>Warehouse</strong> dock and is open on weekdays.",
		),

		// v38 (FW-145): the one term of the blueprint's own `access_tier` taxonomy. The name is the
		// string the rows' expected output has always printed.
		'access-all' => array(
			'taxonomy' => 'access_tier',
			'name'     => 'All Users',
			'slug'     => 'all-users',
		),

		// The hierarchical-term chain (v32, FW-169). `parent` is a fixture term key, listed
		// before its children. A taxonomy of its own, assigned to pages only.
		'kb-topic-regions' => array(
			'taxonomy' => 'kb_topic',
			'name'     => 'Regions',
			'slug'     => 'regions',
		),
		'kb-topic-east' => array(
			'taxonomy' => 'kb_topic',
			'name'     => 'East',
			'slug'     => 'east',
			'parent'   => 'kb-topic-regions',
		),
		'kb-topic-coastal' => array(
			'taxonomy' => 'kb_topic',
			'name'     => 'Coastal',
			'slug'     => 'coastal',
			'parent'   => 'kb-topic-east',
		),
	),

	// Keyed by term fixture slug above.
	'term_fields' => array(
		'department-support'   => array(
			'phone'      => '(987) 111-2222',   // PH3.2 valid
			'email'      => 'support@example.test',
			'event_date' => '20301005',         // datetime D4 valid
			// blurb deliberately ABSENT. It was seeded that way to make a term walk
			// visibly SKIP an empty term; the 2026-08-21 determinism reversal (ADR
			// 0007) removed the skip, and the absence now pins ORDER instead: WP
			// hands terms back by NAME, so Sales leads and carries the blurb, and a
			// read in ASSIGNMENT order (Support first) would print nothing (CT5,
			// fold F9a.4). Support and Sales must keep their present blurb state or
			// both rows pass whatever the order is.
		),
		'department-sales'     => array(
			'phone'      => '(987) 333-4444',   // PH3.2 valid
			'email'      => 'sales@example.test',
			'blurb'      => 'Sales handles quotes, renewals and the annual customer roadshow.',
			'event_date' => '20301112',         // datetime D4 valid
			// v20 (FW-39, §F20) — the ONE term-meta field resolving a POST-slug
			// reference, so `term,<sales-id>;refs,dept_lead` is expressible: a
			// relationship step running OFF a PINNED term root, not the other
			// direction every other term-hop field in this group carries. An ARRAY
			// (`relationship`, max 1), not a bare slug — see the field's own comment
			// in schema.php for why `post_object`'s scalar storage silently reads
			// empty through this term-side reader. Resolved to the real post id in
			// seed.php's post-reference pass (posts do not exist yet when
			// term_fields normally seeds).
			'dept_lead'  => array( 'staff-tom-associate' ),
			// v30 (#143) — the scalar twin of dept_lead: a single post_object
			// returning Post ID, pointing at a DIFFERENT staff post so the two
			// rows read apart. Resolved in the same post-reference pass.
			'dept_liaison'    => 'staff-jane-partner',
			// v30 (#143) — the term image read, one field per ACF return format,
			// all the seeded fixture photo. Attachment slugs, resolved in the
			// same late pass (attachments seed after term_fields).
			'dept_logo_array' => 'fixture-photo',
			'dept_logo_url'   => 'fixture-photo',
			'dept_logo_id'    => 'fixture-photo',
			// v68 (FW-203, §F28) — a Taxonomy field HELD ON A TERM, two other departments in
			// stored order (Support, then Warehouse), so a `refs(terms)` step off the Sales
			// pin lists two terms and the order is visible.
			'dept_partners'   => array( 'department-support', 'department-warehouse' ),
		),
		'department-warehouse' => array(
			'phone'      => 'abc',              // PH3.3 junk — skipped in list mode
			'email'      => 'warehouse@example.test',
			// v12 first-usable (§F15): warehouse is the LAST department term
			// alphabetically, and it is the ONLY term carrying `charter` — so on
			// /matrix-terms-mixed/ (Sales, Support, Warehouse) a collapsing tag
			// meets two empty reads before this value. Support and Sales must NOT
			// gain one, or the walk stops early and the rows pass vacuously.
			'charter'    => 'Warehouse charter: same-day dispatch for stocked items.',
			// datetime D4 "junk" = EMPTY, not a junk string: ACF formats a junk
			// stored value in a date field to TODAY's date before the tag sees it
			// (upstream of the parse chain), so a junk string is untestable as a
			// skip case. Empty is the real-world skippable state.
			'event_date' => '',
		),
	),

	'posts' => array(
		// Relationship target for src:ref rows (PH4.4).
		'staff-jane-partner' => array(
			'post_type'       => 'staff',
			'post_name'       => 'jane-partner',
			'post_title'      => 'Jane Partner',
			'content_builder' => 'staff_join', // join NAME rows (sparse data → collapsed output) — join-test-matrix.md
		),

		// Second relationship target — src:ref LIST mode rows need >1 related
		// post to distinguish all-results from first-only (text matrix T7).
		'staff-tom-associate' => array(
			'post_type'       => 'staff',
			'post_name'       => 'tom-associate',
			'post_title'      => 'Tom Associate',
			'content_builder' => 'staff_join', // same rows, dense data → full-name output (J21 stress)
		),

		// Matrix pages split BY SOURCE-STATE, not by tag family — every tag
		// family adds its rows to the page whose carried state it needs.

		// Explicit reads off the current post: full field value set, src:site,
		// src:ref relationship. Also carries VALID department terms (PH3.2).
		'page-matrix-post-meta' => array(
			'post_type'       => 'page',
			'post_name'       => 'matrix-post-meta',
			'post_title'      => 'Matrix: Post Meta',
			// PINNED (v47) so the `published` and `modified` reads (datetime D11) have a date a row can
			// state. Past years on purpose: this year's date prints without its year, and the pin would
			// then read differently from one January to the next. A page, so no archive carries it.
			'post_date'       => '2025-03-03 09:15:00',
			'post_modified'   => '2025-04-04 18:30:00',
			'content_builder' => 'matrix_post_meta',
		),

		// Content-family page (content-test-matrix.md). Split off because a hopped
		// {{content}} renders another entity's whole block set inline: on a shared
		// page two entities' values land on one screen and neither is legible.
		'page-matrix-content' => array(
			'post_type'       => 'page',
			'post_name'       => 'matrix-content',
			'post_title'      => 'Matrix: Content',
			'post_excerpt'    => 'A hand-written excerpt.', // v33: CT9.3 reads it
			'content_builder' => 'matrix_content',
		),

		// Term-hop, all assigned terms valid.
		'page-matrix-terms-valid' => array(
			'post_type'       => 'page',
			'post_name'       => 'matrix-terms-valid',
			'post_title'      => 'Matrix: Terms (all valid)',
			'content_builder' => 'matrix_term_hop',
		),

		// Term-hop, one junk term among valid (PH3.3 junk-skip).
		'page-matrix-terms-mixed' => array(
			'post_type'       => 'page',
			'post_name'       => 'matrix-terms-mixed',
			'post_title'      => 'Matrix: Terms (mixed junk)',
			'content_builder' => 'matrix_term_hop',
		),

		// Term-hop, ONLY junk terms → fallback fires (PH3.4).
		'page-matrix-terms-junk' => array(
			'post_type'       => 'page',
			'post_name'       => 'matrix-terms-junk',
			'post_title'      => 'Matrix: Terms (all junk)',
			'content_builder' => 'matrix_term_hop',
		),

		// The CLASS-ROUTE root's target (#85). `BWS_Fixture_Root_Source::resolve_id()`
		// looks this up by slug, so the root answers the same entity on every request —
		// which is what makes a fixture row assertable where the real external source
		// (request-state dependent) cannot be.
		'staff-fixture-root' => array(
			'post_type'  => 'staff',
			'post_name'  => 'fixture-root',
			'post_title' => 'Fixture Root Entity',
		),

		// The root's RELATIONSHIP target (#85). It exists because the "both sidecars"
		// migration shape needs a hop target that CARRIES A TERM, and neither existing
		// staff single does — giving one a department would have changed fixture state
		// every other matrix reads. Its term (Warehouse) is the third distinct value in
		// the page → root → hop-target chain, so a taxonomy step landing on the wrong
		// entity names the wrong department instead of the right one.
		'staff-fixture-ref' => array(
			'post_type'  => 'staff',
			'post_name'  => 'fixture-ref',
			'post_title' => 'Fixture Ref Target',
		),

		// The external-source corpus page (#85): base-tag root rows, folded-slot rows,
		// and the fixture_* modifier tags in the six shapes the migration maps. Its own
		// ambient values are matrix-post-meta's, so every row here contrasts a rooted
		// read against the unrooted one beside it.
		'page-matrix-fixture-roots' => array(
			'post_type'       => 'page',
			'post_name'       => 'matrix-fixture-roots',
			'post_title'      => 'Matrix: Fixture Roots',
			'content_builder' => 'matrix_fixture_roots',
		),

		// --- SOURCE GATE corpus (v13, ADR 0007) ------------------------------
		// Three staff singles that differ in ONE property — whether an anonymous
		// visitor may read them. Everything else about them is deliberately alike,
		// because the rows assert WHICH entity was read: same field key, same
		// position in one relationship value, distinct first names.
		//
		// A DRAFT and a PRIVATE post rather than one of each kind of unreadable:
		// they fail the gate through different halves of `is_post_status_viewable`
		// and a fixture with only one of them passes with the other's arm deleted.
		// AUTHORED BY A NON-ADMIN (v14): the viewer-relative arm is "who is asking",
		// and seed.php runs as an administrator, so a draft it authors itself can
		// only ever be read by users who can read EVERY draft. Owned by
		// author-fixture, §F17.6 measures the author previewing their own draft and
		// §F17.7 measures a different author failing to.
		'staff-gate-draft'   => array(
			'post_type'   => 'staff',
			'post_name'   => 'gate-draft',
			'post_title'  => 'Dana Draft',
			'post_status' => 'draft',
			'post_author' => 'author-fixture',
		),
		'staff-gate-private' => array(
			'post_type'   => 'staff',
			'post_name'   => 'gate-private',
			'post_title'  => 'Paul Private',
			'post_status' => 'private',
		),
		'staff-gate-public'  => array(
			'post_type'  => 'staff',
			'post_name'  => 'gate-public',
			'post_title' => 'Grace Published',
		),

		// TRASHED (v14, §F17.8). The one status where EXISTS passes and VISIBLE
		// fails for every viewer including an administrator, whose `read_post` WP
		// maps toward `edit_post` and answers true — so a gate that honoured the
		// capability alone would render it to editors and to nobody else. Distinct
		// from the {DELETED_POST_ID} throwaway, which is force-deleted precisely
		// BECAUSE a trashed post still exists; this row needs the surviving one.
		'staff-gate-trashed' => array(
			'post_type'   => 'staff',
			'post_name'   => 'gate-trashed',
			'post_title'  => 'Trish Trashed',
			'post_status' => 'trash',
		),

		// The gate corpus page (§F17). Its own values are NOT read by any gate row —
		// every row here hops — so an ambient leak prints nothing rather than
		// something plausible, and the rows that expect empty stay meaningful.
		'page-matrix-gate' => array(
			'post_type'       => 'page',
			'post_name'       => 'matrix-gate',
			'post_title'      => 'Matrix: Source Gate',
			'content_builder' => 'matrix_gate',
		),

		// REFS THROUGH A NON-POST FIELD (v61, #184, fold matrix §F27). The page carries the
		// Linked Records fields; the two collision pages exist only to share an id with the
		// term and the user those fields point at. `import_id_of` names that entity as
		// `term:<manifest term key>` or `user:<manifest user key>`, and seed.php fails when
		// the id is already taken. No builder on either, so neither is a snapshot page.
		'page-matrix-refs' => array(
			'post_type'       => 'page',
			'post_name'       => 'matrix-refs',
			'post_title'      => 'Matrix: Refs',
			'content_builder' => 'matrix_refs',
		),
		'page-refs-collision-term' => array(
			'post_type'    => 'page',
			'post_name'    => 'refs-collision-term',
			'post_title'   => 'Wrong Post: shares the Support department id',
			'import_id_of' => 'term:department-support',
		),
		'page-refs-collision-user' => array(
			'post_type'    => 'page',
			'post_name'    => 'refs-collision-user',
			'post_title'   => 'Wrong Post: shares the Fixture Author user id',
			'import_id_of' => 'user:author-fixture',
		),

		// The PARENT-STEP corpus (v32, FW-169, fold matrix §F25). A page chain, top > middle >
		// leaf, parents listed first. Each level carries rows only where the rows are about
		// that level: the leaf holds the "this page has a parent" rows, the top holds the
		// "no parent" (empty) rows, and the middle only has a body and a main_line to be read.
		'page-matrix-parent' => array(
			'post_type'       => 'page',
			'post_name'       => 'matrix-parent',
			'post_title'      => 'Matrix: Parent (top)',
			'content_builder' => 'matrix_parent_top',
		),
		'page-matrix-parent-mid' => array(
			'post_type'       => 'page',
			'post_name'       => 'matrix-parent-mid',
			'post_title'      => 'Matrix: Parent (middle)',
			'post_parent'     => 'page-matrix-parent',
			'content_builder' => 'matrix_parent_mid',
		),
		// The GATE rows: a DRAFT page, and a published page whose parent it is. Neither
		// carries a builder, so neither is a snapshot page; the leaf's rows pin the orphan by id.
		// Listed BEFORE the leaf because a page's content is built the moment it is inserted, and
		// the leaf's rows resolve the orphan's id at build time.
		'page-matrix-parent-draft' => array(
			'post_type'   => 'page',
			'post_name'   => 'matrix-parent-draft',
			'post_title'  => 'Matrix: Parent (draft)',
			'post_status' => 'draft',
		),
		'page-matrix-parent-orphan' => array(
			'post_type'   => 'page',
			'post_name'   => 'matrix-parent-orphan',
			'post_title'  => 'Matrix: Parent (under a draft)',
			'post_parent' => 'page-matrix-parent-draft',
		),
		'page-matrix-parent-leaf' => array(
			'post_type'       => 'page',
			'post_name'       => 'matrix-parent-leaf',
			'post_title'      => 'Matrix: Parent (leaf)',
			'post_parent'     => 'page-matrix-parent-mid',
			'content_builder' => 'matrix_parent_leaf',
		),

		// The FEATURED-IMAGE pair (v42). `thumbnail` is an attachment slug, applied after posts exist.
		// The child holds no featured image of its own, so a read on it is empty and a read through
		// `src(parent)` is the parent's. Builder-less, so neither is a snapshot page.
		'page-matrix-featured' => array(
			'post_type'  => 'page',
			'post_name'  => 'matrix-featured',
			'post_title' => 'Matrix: Featured (parent)',
			'thumbnail'  => 'fixture-photo',
		),
		'page-matrix-featured-child' => array(
			'post_type'   => 'page',
			'post_name'   => 'matrix-featured-child',
			'post_title'  => 'Matrix: Featured (child)',
			'post_parent' => 'page-matrix-featured',
		),

		// The QUERY LOOP corpus page (v16, §QL). The only fixture page whose loops
		// iterate something that is NOT a post — terms and users, supplied by the
		// co-resident query extension env-versions.php declares required.
		//
		// Its bare-tag rows were seeded WRONG on purpose through blueprint v16, so
		// the fix's snapshot diff was proof rather than assertion; since 1.19.0 they
		// read the loop's own entity and guard against the leak returning.
		// See bws_fixture_page_content_matrix_loops() for what each group shows.
		'page-matrix-loops' => array(
			'post_type'       => 'page',
			'post_name'       => 'matrix-loops',
			'post_title'      => 'Matrix: Query Loops',
			'content_builder' => 'matrix_loops',
		),

		// The PRODUCT LOOP corpus page (v21, FW-100, §QLP). A THIRD loop item shape, and
		// the first one we refused: a WooCommerce product record satisfied no arm of
		// bws_classify_loop_item(), so every bare tag of ours inside this loop rendered
		// nothing, and that refusal was the page's subject rather than a defect in the
		// fixture. 1.20.0 taught the recognizer the object-shaped item that names a post
		// and the two rows flipped (v22); the page now also carries §QLP2, the same three
		// products through an ordinary WP_Query, whose items were recognized all along.
		//
		// ITS OWN PAGE RATHER THAN A FOURTH GROUP ON matrix-loops, for two reasons that
		// are not the obvious one. WooCommerce's chrome is already in the snapshot
		// baseline (2026-09-14), so a new page ADDS a snapshot file and moves none of the
		// existing ones — the whole diff of this fixture is one new file. And QL3's own
		// note records an unexplained GBQE gap that appears on a SECOND loop of the same
		// kind on one page; a product loop landing beside three existing ones would be
		// measuring that alongside its own subject.
		'page-matrix-products' => array(
			'post_type'       => 'page',
			'post_name'       => 'matrix-products',
			'post_title'      => 'Matrix: Product Loops',
			'content_builder' => 'matrix_products',
		),

		// PINNED ENTITY ROOTS corpus (v20, FW-39, §F20): a `term,<ID>` pin renders the
		// same on any page, so its own values are deliberately DIFFERENT from every
		// ambient value this page (or any other) could produce -- a pin whose target
		// happened to match this page's own field would pass whether it resolved or
		// not. See bws_fixture_page_content_matrix_pinned_roots().
		'page-matrix-pinned-roots' => array(
			'post_type'       => 'page',
			'post_name'       => 'matrix-pinned-roots',
			'post_title'      => 'Matrix: Pinned Entity Roots',
			'content_builder' => 'matrix_pinned_roots',
		),

		// NESTED REPEATER corpus (v26, FW-74 ticket 08, §F23): a repeater whose rows
		// each carry a repeater. Its own page, and the page carries nothing else — the
		// rows here are read through a TWO-STEP chain, so a page already carrying every
		// other family's state would make "the second step ran" and "something on the
		// page answered" hard to tell apart. It is also the page an author can open in
		// the editor to drive the chain-step control against a real nested field
		// without loading /matrix-post-meta/'s whole corpus.
		'page-matrix-repeaters' => array(
			'post_type'       => 'page',
			'post_name'       => 'matrix-repeaters',
			'post_title'      => 'Matrix: Nested Repeaters',
			'content_builder' => 'matrix_repeaters',
		),

		// MEDIA ROOT page (v58, FW-197, media-root-test-matrix.md): `{{image src:media,<ID>}}`
		// against the attachments above, so it seeds no data of its own. Its own page: a new
		// concern, and matrix-post-meta is saturated. Additive; no existing row names it.
		'page-matrix-media-root' => array(
			'post_type'       => 'page',
			'post_name'       => 'matrix-media-root',
			'post_title'      => 'Matrix: Media Root',
			'content_builder' => 'matrix_media_root',
		),

		// SELF-EXCERPT page (v59, #180, content-test-matrix.md CT10): a page whose OWN content
		// holds `use:excerpt` reads, with NO manual excerpt, because that is the one state in
		// which WordPress generates the excerpt by rendering the page's blocks and the tag
		// re-enters itself. Its own page for that reason (matrix-content carries a manual
		// excerpt, CT9.3) and because the generated excerpt is built from the page's whole text,
		// so a short page keeps the expected strings short. Seeds no data. Additive.
		'page-matrix-self-excerpt' => array(
			'post_type'       => 'page',
			'post_name'       => 'matrix-self-excerpt',
			'post_title'      => 'Matrix: Self Excerpt',
			'content_builder' => 'matrix_self_excerpt',
		),

		// TABLE PRESENTATION page (v31): `{{table}}` rows over the `team_members` repeater
		// matrix-post-meta owns, so the page seeds no data of its own. Its own page because
		// matrix-post-meta is ~380 blocks and opening it to drive a table control is slow;
		// the six TB rows stay there until ticket 11. Additive; no existing row names it.
		'page-matrix-table' => array(
			'post_type'       => 'page',
			'post_name'       => 'matrix-table',
			'post_title'      => 'Matrix: Table',
			'content_builder' => 'matrix_table',
		),

		// DATETIME page (v43, FW-81, datetime-test-matrix.md D9): rows for the merged
		// `{{datetime}}` tag, split by family rather than source-state because matrix-post-meta is
		// saturated. Reads matrix-post-meta's fields by id and seeds no data. Additive.
		// See bws_fixture_page_content_matrix_datetime().
		'page-matrix-datetime' => array(
			'post_type'       => 'page',
			'post_name'       => 'matrix-datetime',
			'post_title'      => 'Matrix: Date/Time',
			'content_builder' => 'matrix_datetime',
		),

		// PER-ITEM LINK corpus (v27, FW-85 ticket 03, text matrix §T11): a fanning tag
		// with Link To set, whose every value is its own anchor to its own entity. Its
		// own page, and the page's whole job is that the DESTINATIONS differ per entity
		// — two department terms, three staff singles, three stored profile URLs, no
		// two alike — because an anchor pointing at the wrong sibling renders exactly
		// like one pointing at the right one when the targets agree.
		// See bws_fixture_page_content_matrix_links().
		'page-matrix-links' => array(
			'post_type'       => 'page',
			'post_name'       => 'matrix-links',
			'post_title'      => 'Matrix: Per-Item Links',
			'content_builder' => 'matrix_links',
		),

		// CORE-BLOCK TAGS page (v34, FW-156, core-block-test-matrix.md). Its own page: the rows
		// are about WHICH BLOCK a tag sits in, an axis no existing page splits on, and
		// matrix-post-meta is saturated. The page holds the core blocks the settings
		// baseline selects beside two it does not, so the unselected arm is visible next to
		// the selected one. See bws_fixture_page_content_matrix_core_blocks().
		'page-matrix-core-blocks' => array(
			'post_type'       => 'page',
			'post_name'       => 'matrix-core-blocks',
			'post_title'      => 'Matrix: Core Blocks',
			'content_builder' => 'matrix_core_blocks',
		),

		// Rows inside core's Terms Query and Query Loop, nested with each other and with
		// GenerateBlocks loops (loop-test-matrix.md §CW, #223, #224). `bwsfxcoreloopself`
		// in its own loop attribute is how CW4 finds this page.
		'page-matrix-core-loops' => array(
			'post_type'       => 'page',
			'post_name'       => 'matrix-core-loops',
			'post_title'      => 'Matrix: Core Loops',
			'content_builder' => 'matrix_core_loops',
		),

		// Editor-side discovery post: Event Details + repeater values live here.
		// ALSO the date-archive context fixture (context-test-matrix C-rows):
		// seed keeps it categoryless + visibility-tagged so the archive has results
		// under whatever anonymous query filter a co-resident plugin applies (see seed.php).
		'post-sample-event' => array(
			'post_type'   => 'post',
			'post_name'   => 'sample-event',
			'post_title'  => 'Sample Event',
			// PINNED, and it is the only post here that pins one (v17). This post's
			// date IS the date archive's URL, so without it the archive lives
			// somewhere different on every site seeded from scratch and the C1/C11
			// rows 404 — silently, because a 404 normalizes clean and diffs clean
			// forever. The value matches what the existing testbed already holds, so
			// pinning it moved nothing there; what it fixes is REPRODUCIBILITY, on a
			// rebuilt container or a second machine. Reseeding never moved it either
			// way: wp_update_post preserves a date nobody passes, so this only ever
			// bit a fresh insert, which is exactly why it went unnoticed.
			'post_date'   => '2026-07-22 09:00:00', // leads July: the other July posts are same-second ties (another plugin's), and the date archive's one visible post must be deterministic — so it is ours
			// OPT-IN, and it is not implied by pinning a date. Every post carrying a
			// date would otherwise contribute an archive row, and the second pinned
			// post (`post-home-lead`) sits in a month full of other plugins' fixtures
			// — so its archive baseline would be their content, moving whenever they
			// reseed. This post's month holds theirs too, but it is the one whose
			// archive a C-row actually names.
			'date_archive' => true,
			// Authored by the fixture user so /author/fixture-author/ has a
			// visible post (author-archive context fixture, C3/C13).
			'post_author' => 'author-fixture',
		),

		// OWNS THE LATEST-POSTS HOME, which nothing in this blueprint did. `{{content}}`
		// there reads whatever post the main query puts first, and on this shared fixture
		// site that was another plugin's post carrying zero bytes — so the C-row would
		// have pinned "empty" and proved nothing, then flipped the moment anyone reseeded.
		// The date leads every post on the site as measured 2026-08-29 and is pinned for
		// the same reason sample-event's is: dated-at-insert means a fresh site puts it
		// somewhere else. It does NOT opt into a date-archive row (see sample-event).
		'post-home-lead' => array(
			'post_type'       => 'post',
			'post_name'       => 'home-lead',
			'post_title'      => 'Home Lead Post',
			'post_date'       => '2026-08-25 09:00:00',
			'content_builder' => 'home_lead',
		),

		// LOOP-ROW SOURCES (v56, FW-194, loop-test-matrix.md §LR): GB Pro repeater query
		// loops whose rows read date sub-fields, in every shape the enclosing-loops record
		// handles. Its own page because matrix-post-meta is saturated, and its own
		// `team_members` rows (values distinct from matrix-post-meta's) so a loop that read
		// the wrong post prints the other page's dates rather than the same ones.
		'page-matrix-loop-rows' => array(
			'post_type'       => 'page',
			'post_name'       => 'matrix-loop-rows',
			'post_title'      => 'Matrix: Loop Rows',
			'content_builder' => 'matrix_loop_rows',
		),
	),

	// CONTEXT PAGES — URLs that exist because of a REQUEST SHAPE rather than because of a
	// post. Nothing in `posts` implies them and there is no permalink to derive or check
	// them against, so they are declared. They live HERE and not in page-snapshots.php on
	// purpose: that file's header rejects a hand-kept URL list as "a second source of truth
	// over the blueprint" (spec D24), and the objection is to the SCRIPT holding fixture
	// facts, not to the facts being written down. A search term only matches because of what
	// this blueprint seeds, and a 404 path is only a 404 because nothing here claims it —
	// both are blueprint data.
	//
	// NOT here: the post-type archive and the date archive. Both are DERIVED from `posts`
	// (see bws_page_snapshot_pages), so a new CPT gets its archive snapshot by existing and
	// the date archive tracks the post that creates it.
	//
	// `body_class` is what makes a declared URL safe. There is no permalink to compare
	// against, so the row instead states the class its page must carry and the instrument
	// fails the row when it is absent — which is what stops a degraded archive being
	// captured as a clean 404 and diffing clean forever after.
	'context_pages' => array(
		'ctx-404'         => array(
			'path'          => '/no-such-page-xyz/',
			'body_class'    => 'error404',
			// The only row that is not HTTP 200. Without this the row cannot be
			// captured at all — the whole run refuses to write, not just this page.
			// Why is bws_page_snapshot_fetch()'s to say, not this file's.
			'expect_status' => 404,
		),
		'ctx-search'      => array(
			// `searchpin` lives in ONE post's body (`post-home-lead`) and nowhere
			// else, deliberately: a term many fixtures match returns a set of
			// same-second posts whose relevance ties MySQL breaks differently per
			// query plan, so the page was serving different result lists to the host
			// and the container and the snapshot could never hold. If the token
			// vanishes the page becomes search-no-results and the body_class assert
			// says so.
			'path'       => '/?s=searchpin',
			'body_class' => 'search-results',
		),
		'ctx-home-latest' => array(
			// Latest-posts home: the testbed assigns no static front page, and the
			// `home` class is what proves it still does not. Assign one and this row
			// fails rather than quietly snapshotting a singular page.
			// `?bwsfx_scope=core` is schema.php's narrowing of the main query to this blueprint's
			// own posts: the home lists every post on the shared site, so another fixture set's
			// newest post displaced the lead post (measured 2026-11-02).
			'path'       => '/?bwsfx_scope=core',
			'body_class' => 'home',
		),
		'ctx-author'      => array(
			// The author kind shipped in 1.15.0 and had no rendered-output row. It is
			// the CONTROL for the query-context rows: an ambient kind that already
			// resolves correctly, captured the same way.
			'path'       => '/author/fixture-author/',
			'body_class' => 'author',
		),
		'ctx-term'        => array(
			// The one context where an ambient read has a TERM to find, which is what makes
			// it the only page here that can tell an ambient read apart from a stated term
			// source at all — everywhere else the two differ in kind, not just in value
			// (context-test-matrix.md §C-TERM/CT).
			//
			// `tax-department` and not `archive`: WHICH KIND of archive this is, is the
			// whole reason the page is in the set, so the row has to fail if it degrades
			// into some other archive rather than pass on the generic class they all share.
			// Scoped like the home above: other sets assign their posts to our department terms.
			'path'       => '/department/sales/?bwsfx_scope=core',
			'body_class' => 'tax-department',
		),
	),

	// GP ELEMENTS — the visible surface for contexts that cannot carry page content.
	//
	// Every other row group in this blueprint lives in page content. That route is closed
	// for the C-rows: all five query contexts need a NON-SINGULAR main query, where page
	// content does not exist, and the matrix has carried that exception since those rows
	// were written. This is the surface it named as the eventual answer.
	//
	// SHAPE IS COPIED FROM A WORKING ELEMENT, not derived from GP's source: a block element
	// whose block type is `hook` renders its content at the named hook with no page-hero
	// wrapper. Conditions are GP's own rule vocabulary (`class-conditions.php`), and the
	// set below is chosen to EXCLUDE `general:singular` — the ten singular snapshot
	// baselines must not move to measure six context ones.
	'elements' => array(
		'element-context-header' => array(
			'post_name'       => 'bws-fixture-context-header',
			'post_title'      => 'BWS Fixture: query-context rows',
			'content_builder' => 'context_header',
			'element_type'    => 'block',
			'block_type'      => 'hook',
			'hook'            => 'generate_after_header',
			'conditions'      => array( 'general:blog', 'general:archive', 'general:search', 'general:404' ),
		),
	),

	// Block patterns (wp_block posts). SEPARATE from 'posts' because the seeding is
	// different in kind, not just in post_type: a pattern is only useful here once
	// GenerateBlocks Pro's after_save listener has built its cache entry, and that listener
	// is capability-gated — so seed.php's administrator context (step 0) is what makes this
	// section produce anything at all. Measured: with no current user a seeded wp_block gets
	// NO generateblocks_patterns_tree row whatever.
	//
	// The blueprint's own division still holds: markup lives in blocks.php, this is data.
	'patterns' => array(
		// #99's fixture. It exists to be DIVERGED: the wire is a pre-1.6 tag name, so the
		// converter rewrites it, and GB Pro's cached copy — written once at save and never
		// rebuilt on read — then holds the pre-migration string while post_content holds the
		// new one. That divergence is the whole defect, and this is where it is reachable.
		//
		// BROWSABLE BY CONSTRUCTION, which is why it needs no blocks.php page row: a
		// wp_block shows up in the block editor's pattern inserter and is editable at
		// Appearance → Patterns. Inserting it before a reconcile is the defect demo (it
		// seeds pre-migration wire into fresh content); inserting it after is the fix.
		'pattern-legacy-wire' => array(
			'post_name'       => 'bws-fixture-legacy-wire',
			'post_title'      => 'BWS Fixture: Legacy Wire',
			'content_builder' => 'pattern_legacy_wire',
		),
	),

	// Post → department term assignment (fixture slugs).
	'post_terms' => array(
		'page-matrix-post-meta'   => array( 'department-support', 'department-sales', 'access-all' ),
		'page-matrix-content'     => array( 'department-support', 'department-sales' ),
		'page-matrix-terms-valid' => array( 'department-support', 'department-sales' ),
		'page-matrix-terms-mixed' => array( 'department-support', 'department-sales', 'department-warehouse' ),
		'page-matrix-terms-junk'  => array( 'department-warehouse' ),
		// The leaf carries the DEEPEST kb_topic term only (v32): its `terms` hop lands on
		// Coastal, whose parent is East, whose parent is Regions.
		'page-matrix-parent-leaf' => array( 'kb-topic-coastal' ),
		// NOTE (v27): `page-matrix-links` deliberately appears in NO row here. Its term
		// arm hops to /matrix-terms-mixed/ and reads THAT page's departments instead,
		// through the `link_term_host` meta below. Assigning terms to it directly was
		// tried first and moved a baseline it has nothing to say about: /matrix-loops/
		// QL3.2 prints the count of EVERY department term, so any assignment made here
		// shows up there. Measured by making it, 2026-09-21: Support went 6 → 7 and
		// Warehouse 3 → 4 while the assignment stood, and Warehouse returned to 3 when
		// it was withdrawn. (The two QL3.2 counts this blueprint's baseline DOES record
		// moving — Sales and Support, both to 7 — are a different fact with the same
		// symptom: their cached counts were stale at capture. That belongs to the
		// commit that re-captured them, not here.) Sales is doubly unavailable — it is
		// ctx-term's archive, listing one post under posts_per_page = 1 — and Workshop
		// must stay assigned to no post at all.
		// #85 contrast pair: the corpus page carries SUPPORT, the root target carries
		// SALES alone. A taxonomy-step row through the root must therefore name Sales,
		// and the ambient row beside it Support — identical term sets would make both
		// rows pass with the step resolving the wrong entity.
		'page-matrix-fixture-roots' => array( 'department-support' ),
		// v38: the staff the `terms` hop rows land on (F10, F8.10, F9.6, L4.11, F22) read
		// `access_tier`. Neither carries a department, so nothing else about them moves.
		'staff-jane-partner'        => array( 'access-all' ),
		'staff-tom-associate'       => array( 'access-all' ),
		'staff-fixture-root'        => array( 'department-sales' ),
		'staff-fixture-ref'         => array( 'department-warehouse' ),
		// SECOND CONSUMER, ADDED AFTER #85: the loop matrix's nested-loop groups
		// (QL4/QL5 on /matrix-loops/) walk these same two links in OPPOSITE
		// directions — term → staff and staff → term — and it is the CROSSING that
		// detects a leak: every expected value on that page is distinct, so a nested
		// read resolving its container prints the same value twice. Giving either
		// staff a second department, or giving both the same one, makes such a read
		// print something that still looks right. If #85 ever needs this pair changed,
		// re-derive those rows in the same edit rather than after.
	),

	// ACF field values per post fixture slug (applied via update_field).
	'post_fields' => array(
		'staff-jane-partner' => array(
			'main_line'     => '(555) 200-3000',
			'contact_email' => 'jane@example.test',
			// join matrix — SPARSE person (first+last only; honorific / middle /
			// generation / credential / service stay unseeded → '' reads, J22).
			// A generation suffix is implausible on this name, so the DENSE
			// full-name stress fixture lives on Tom (male) instead; Jane is the
			// sparse-collapse case. related_staff/main_line/contact_email rows
			// (J16b, PH4.4) are untouched — they read phone/email, not name_*.
			'name_first' => 'Jane',
			'name_last'  => 'Johnson',
			// datetime matrix — src:ref list rows (D4/D5): distinct per-staff
			// datetime pair; jane is the FIRST related_staff target (limit:1 pins her).
			'event_datetime'     => '2030-05-01 10:00:00',
			'event_end_datetime' => '2030-05-03 15:00:00',
		),

		'staff-tom-associate' => array(
			'main_line'     => '(555) 200-4000',
			'contact_email' => 'tom@example.test',
			// SECOND-DEGREE relationship (#55): the only staff→staff link in the
			// blueprint, and the whole point of it is that `src:refs,related_staff;
			// refs,reports_to` from matrix-post-meta has somewhere to land. An
			// associate reporting to a partner is the plausible direction; Jane is
			// deliberately left with NO `reports_to`, so the second step is sparse
			// and the chain also pins that an empty second degree DROPS rather than
			// erroring (fold matrix F8.7).
			'reports_to'    => array( 'staff-jane-partner' ),
			// v12 first-usable (§F15): Tom carries the ONLY staff feature_image, and
			// Jane (the FIRST related_staff target) deliberately none — the post-route
			// {{image}} first-usable case. The slug resolves to the seeded attachment.
			'feature_image' => 'fixture-photo',
			// join matrix — DENSE full personal name (J21 stress fixture). Male
			// name carries a plausible generation suffix.
			'name_honorific'      => 'Dr.',
			'name_first'          => 'Tom',
			'name_middle_initial' => 'M',
			'name_last'           => 'Smith',
			'name_generation'     => 'Jr.',
			'name_credential'     => 'PhD',
			'name_service'        => 'USN (Ret.)',
			// datetime matrix — second src:ref target (list rows show both dates).
			'event_datetime'     => '2030-06-01 11:00:00',
			'event_end_datetime' => '2030-06-05 12:00:00',
		),

		// v32 (FW-169): the MIDDLE page holds the value and the LEAF holds none (why: fold matrix
		// §F25). The TOP page carries an image too, so a top-level image row that leaked its own
		// page would print it instead of an empty cell identical to the correct answer.
		'page-matrix-parent-mid' => array(
			'main_line'     => '(555) 310-2200',
			'feature_image' => 'fixture-photo',
		),
		'page-matrix-parent' => array(
			'feature_image' => 'fixture-photo',
		),

		'page-matrix-post-meta' => array(
			// PH0 — href rebuild, global CC 1, strip OFF
			'main_line'        => '(987) 654-3210',            // PH0.1
			'booking_line'     => '987.654.3210',              // PH0.2
			'after_hours_line' => '(987)654-3210',             // PH0.3
			'sms_number'       => '9876543210',                // PH0.4, PH1.5
			'intl_desk'        => '987 654 3210',              // PH0.5
			// PH1 — CC 2-tier + trunk-0
			'us_toll_free'     => '+1 987 654 3210',           // PH1.1
			'intl_exchange'    => '0011 22 3333',              // PH1.2
			'uk_mobile'        => '07911 123456',              // PH1.3, PH1.4, PH3.1
			// PH2 — separated-CC dedupe
			'support_tollfree' => '1-800-555-1212',            // PH2.1, PH2.2, PH2.6
			'sales_tollfree'   => '1 (800) 555-1212',          // PH2.3
			'fax_tollfree'     => '1.800.555.1212',            // PH2.4
			'intl_support'     => '12-800-5551',               // PH2.5
			// PH2b — flat leading CC
			'flat_tollfree'    => '18005551212',               // PH2b.1, PH2b.2, PH2b.4
			'flat_local'       => '8005551212',                // PH2b.3
			// PH3/PH4/PH6 — edge values
			'front_desk_ext'   => '555-867-5309 x99',          // PH4.1
			'unused_line'      => '',                          // PH3.5 empty
			'short_code'       => '12345',                     // PH3.6 length gate
			'hacked_line'      => '+1-987"><script>654-3210',  // PH6.1
			'related_staff'    => array( 'staff-jane-partner', 'staff-tom-associate' ), // PH4.4 + text T7 list mode (slugs resolved to IDs at seed; jane FIRST — limit:1 rows pin her)
			// SAME targets, SAME order, ACF's other return_format (RF1) — the hop's
			// output must be byte-identical to related_staff's, which is the whole
			// assertion. lead_staff_obj (RF2) is post_object, so it is singular and
			// pins jane alone.
			'related_staff_obj' => array( 'staff-jane-partner', 'staff-tom-associate' ),
			'lead_staff_obj'    => 'staff-jane-partner',
			// join matrix — post-arm context rows. name_first is a deliberate
			// slot-1 value for the ref/site-hop rows (J17/J18) — distinct entity
			// from the staff name_first; the OTHER name_* parts stay unseeded on
			// this page (J13's name_generation slot reads empty here).
			'role'            => 'Captain',                    // J4, J15
			'name_first'      => 'Jane',                       // J17, J18
			'height_ft'       => '5',                          // J11-J14
			'height_in'       => '11',                         // J11
			'height_in_blank' => '',                           // J12/J13 dangling-quote drop
			'height_in_zero'  => '0',                          // J14 absorbed-'0' renders
			// datetime matrix (D-rows) — Event Schedule group. Fixed 2030 values;
			// {CURRENT_YEAR} resolves to the seed-time year (showCurrentYear rows).
			'event_datetime'     => '2030-08-12 09:00:00',     // D0/D1/D2/D3
			'event_end_datetime' => '2030-08-12 17:00:00',     // D2/D3 (cross-meridiem pair)
			'event_time'         => '09:00:00',                // D0.8, D2.6/D3.3 (same-meridiem pair)
			'event_end_time'     => '11:30:00',                // D2.6/D3.3
			'event_start_date'   => '20300801',                // D0.1, D2.1 (same-month range)
			'event_end_date'     => '20300809',                // D2.1
			'event_midnight'     => '2030-08-12 00:00:00',     // D0.6/D0.7, D2.4/D3.4, D8 (all-day START)
			// The all-day encoding's END, both spans (#126). Paired with
			// event_midnight, these are the ranges that used to leak an 11:59 PM.
			'event_allday_end'       => '2030-08-12 23:59:00', // D8 same-day
			'event_allday_end_multi' => '2030-08-14 23:59:00', // D8 multi-day
			'event_thisyear'     => '{CURRENT_YEAR}0410',      // D0.4/D0.5
			'event_date_dmy'     => '20300815',                // D0.11 non-default return_format; D14 date-only end
			'event_day'          => '20300812',                // D14 date-only, event_datetime's day
			'event_timestamp'    => '2030-08-12 18:00:00',     // D16 Timestamp (U) return format, a 6 PM time
			// FW-52 image editor rows — attachment ID target for {{image}} (as:url /
			// as:alt / as:id / as:caption). Seed resolves the fixture slug → the
			// seeded attachment's ID (like related_staff slug→ID resolution).
			'feature_image'      => 'fixture-photo',
			// {{table}} matrix (1.17.0) — team_members repeater on the PAGE so a bare
			// {{table}} reads its own current-post. name/description/role feed TB1/TB2
			// scalar columns; lead_ref is a relationship sub-field (staff slug → ID at
			// seed) feeding TB3's use:title ref-hop column. Row 2 leaves lead_ref blank
			// to prove the ref-title column degrades to '' on a missing relationship.
			// `qty` is the zero-guard sub-field (text matrix T5.5): row 1 holds the string
			// '0', row 2 a non-zero, so one loop shows the guard acting per VALUE. No
			// {{table}} column and no F9c row names it.
			// `email`/`phone` are the composing tags' row targets (v23): both tags
			// VALIDATE what they read, so a prose sub-field renders empty whether the
			// row arm ran or not. Distinct per row, so the list seam's slice and `sep`
			// are readable off the output. No {{table}} column names either.
			// `photo`/`photo_id`/`photo_url` are the IMAGE row targets (v24): ONE picture
			// per row through three ACF return formats, because the format is what
			// decides the stored shape the read has to survive — an array, an int and a
			// URL string off the same attachment. Row 1 and row 2 point at DIFFERENT
			// attachments, and neither is the page's own `feature_image` above.
			// `contract_start`/`contract_end`/`review_dmy` are the DATETIME row targets
			// (v25). The pair feeds {{datetime_range}}, which is a separate family with a
			// separate refusal call site; `review_dmy` is the RETURN-FORMAT probe, and
			// its two values are chosen against a format-agnostic parse: `04/03/2030`
			// is ambiguous under it (reads as the wrong month) and `22/11/2030` is not.
			// schema.php's field comment owns that reasoning.
			// Stored as ACF stores a date (Ymd); the return format shows up on the READ.
			'team_members'       => array(
				array( 'name' => 'Alice Adams', 'description' => 'Founding partner', 'role' => 'Engineering', 'lead_ref' => 'staff-jane-partner', 'qty' => '0', 'email' => 'alice@example.test', 'phone' => '(617) 555-0142', 'photo' => 'fixture-photo-alice', 'photo_id' => 'fixture-photo-alice', 'photo_url' => 'fixture-photo-alice', 'contract_start' => '20290304', 'contract_end' => '20310303', 'review_dmy' => '20300304' ),
				array( 'name' => 'Bob Brown',   'description' => 'Support lead',     'role' => 'Operations',  'lead_ref' => '', 'qty' => '4', 'email' => 'bob@example.test', 'phone' => '(617) 555-0187', 'photo' => 'fixture-photo-bob', 'photo_id' => 'fixture-photo-bob', 'photo_url' => 'fixture-photo-bob', 'contract_start' => '20300610', 'contract_end' => '20320609', 'review_dmy' => '20301122' ),
			),
		),

		// LOOP-ROW SOURCES (v56, §LR). Two rows, every date distinct from matrix-post-meta's.
		// `review_dmy` is d/m/Y with day <= 12 on row 1 (05/03/2031 is 5 March; the
		// format-agnostic parse reads May 3) and day > 12 on row 2. Row 2 has no
		// description and no lead_ref, for the fallback and chain-out rows.
		'page-matrix-loop-rows' => array(
			'team_members' => array(
				array( 'name' => 'Carmen Diaz', 'description' => 'Field engineer', 'role' => 'Field', 'lead_ref' => 'staff-jane-partner', 'contract_start' => '20310305', 'contract_end' => '20330304', 'review_dmy' => '20310305', 'next_call' => '2031-03-05 14:30:00' ),
				array( 'name' => 'Dev Patel',   'description' => '',               'role' => 'Training', 'lead_ref' => '', 'contract_start' => '20311123', 'contract_end' => '20331122', 'review_dmy' => '20311123', 'next_call' => '2031-11-23 09:15:00' ),
			),
		),

		// NESTED repeater (v26, §F23). The one place in the blueprint where a row's
		// parent is another ROW rather than a post. Four shifts across two members,
		// INTERLEAVED by day (Mon/Thu under the first, Tue/Fri under the second): the
		// rendered order is therefore Monday, Thursday, Tuesday, Friday, and a read
		// that reached only the first parent row, or that flattened the two parents
		// together, prints a different sequence rather than the same one. Hours are
		// spelled without a dash or a prime mark — front-end pages run wptexturize.
		// `shift_date` (v62) keeps every day of the month at 12 or under, so a read that
		// ignored the d/m/Y return format would swap day and month and still print a date.
		// `shift_team` is the Support department, whose id a collision page shares (v61).
		'page-matrix-repeaters' => array(
			// A repeater inside a group (v67, §LR8): days of month 12 or under, as `shift_date`;
			// the first row's day is ahead of the second's in the week, not in the alphabet.
			'duty_cover'  => array(
				'cover_shifts' => array(
					array( 'cover_day' => 'Wednesday', 'cover_date' => '20300306', 'cover_team' => 'department-support' ),
					array( 'cover_day' => 'Saturday',  'cover_date' => '20300309', 'cover_team' => 'department-support' ),
				),
			),
			// Flexible content (v63, §F23.9): day of month 12 or under, as `shift_date`.
			'duty_log'    => array(
				array( 'acf_fc_layout' => 'inspection', 'log_date' => '20300304' ),
				array( 'acf_fc_layout' => 'drill', 'log_date' => '20300506' ),
			),
			'duty_roster' => array(
				array(
					'member' => 'Priya Raman',
					'shifts' => array(
						array( 'shift_day' => 'Monday',   'shift_hours' => '8am to 4pm',  'shift_date' => '20300304', 'shift_team' => 'department-support' ),
						array( 'shift_day' => 'Thursday', 'shift_hours' => '10am to 6pm', 'shift_date' => '20300307', 'shift_team' => 'department-support' ),
					),
				),
				array(
					'member' => 'Luis Ortega',
					'shifts' => array(
						array( 'shift_day' => 'Tuesday', 'shift_hours' => '7am to 3pm',  'shift_date' => '20300305', 'shift_team' => 'department-support' ),
						array( 'shift_day' => 'Friday',  'shift_hours' => '12pm to 8pm', 'shift_date' => '20300308', 'shift_team' => 'department-support' ),
					),
				),
			),
		),

		// content matrix (CT rows). Deliberately DISTINCT values from the staff
		// singles': the property under test is which entity a hopped {{content}}
		// lands on, and identical values on both sides would make a wrong entity
		// unreadable. name_first/name_last feed jane's join rows when they render
		// from HER content — if those rows show these values the hop leaked (#58).
		'page-matrix-content' => array(
			'main_line'      => '(321) 555-0100',   // CT6 ambient contrast
			'related_staff'  => array( 'staff-jane-partner', 'staff-tom-associate' ), // CT1-CT4 hop target (jane FIRST)
			'name_first'     => 'Pagefirst',
			'name_last'      => 'Pagelast',
		),

		// #85 — the class-route root's target. Every value here is deliberately UNLIKE
		// the corpus page's below, and `related_staff` leads with TOM where every other
		// fixture's leads with Jane: a limit:1 hop through this root that came back
		// "Jane Partner" resolved the ambient post, not the root.
		'staff-fixture-root' => array(
			'main_line'     => '(555) 700-1000',
			'role'          => 'Fixture Root Role',
			'contact_email' => 'root@example.test',
			// Leads with the fixture ref target — the only hop target carrying a term,
			// so the "relationship then taxonomy" shape resolves without a limit.
			'related_staff' => array( 'staff-fixture-ref', 'staff-tom-associate' ),
		),

		'staff-fixture-ref' => array(
			'main_line' => '(555) 700-2000',
			'role'      => 'Fixture Ref Role',
		),

		// #85 — the corpus page's OWN values: the ambient contrast every rooted row on
		// the page is read against.
		'page-matrix-fixture-roots' => array(
			'main_line'     => '(444) 000-1111',
			'role'          => 'Ambient Page Role',
			'related_staff' => array( 'staff-jane-partner' ),
		),

		// --- SOURCE GATE corpus (v13) ----------------------------------------
		// Distinct first names, one field key. A row's expected value NAMES the
		// entity that was read, so a gate that let the wrong one through prints the
		// wrong word instead of an empty string.
		'staff-gate-draft'   => array(
			'name_first' => 'Dana',
			// The draft's own hop target — published, and reachable ONLY through the
			// draft. §F17.4's empty is therefore about the stepping stone, not about
			// the destination, and §F17.5 (same tag, administrator) proves it.
			'reports_to' => array( 'staff-gate-public' ),
		),
		'staff-gate-private' => array(
			'name_first' => 'Paul',
		),
		'staff-gate-public'  => array(
			'name_first' => 'Grace',
		),
		'staff-gate-trashed' => array(
			'name_first' => 'Trish',
		),

		// #184 (§F27). Every non-post field names the same term and user the collision pages
		// share an id with; `related_staff` is the control, a real relationship on the page.
		'page-matrix-refs' => array(
			'departments_served'  => array( 'department-support' ),
			'home_department'     => 'department-support',
			'account_manager'     => 'author-fixture',
			'account_manager_obj' => 'author-fixture',
			'related_staff'       => array( 'staff-jane-partner' ),
			// v68 (FW-203, §F28): the reported case. Each Credits row holds a Taxonomy
			// sub-field, once per return format, and the two rows name DIFFERENT departments
			// so a read that returned the first row's term twice cannot pass.
			'credits'             => array(
				array( 'credit_role' => 'Director', 'credit_dept' => 'department-support', 'credit_dept_obj' => 'department-sales', 'credit_reviewer' => 'author-fixture' ),
				array( 'credit_role' => 'Producer', 'credit_dept' => 'department-sales',   'credit_dept_obj' => 'department-support', 'credit_reviewer' => 'author-other' ),
			),
			// v69 (FW-203, §F29): the User field in its third return format (the ACF user array)
			// and a multiple one, stored Other Author first so a read that sorted by id fails.
			'account_manager_arr' => 'author-fixture',
			'reviewers'           => array( 'author-other', 'author-fixture' ),
		),

		'page-matrix-gate' => array(
			// Draft first, private second, published third — the ORDER is the
			// fixture. A gate that ignored status reads Dana for everyone; one
			// that dropped the viewer-relative arm reads Grace for everyone.
			'gate_staff' => array( 'staff-gate-draft', 'staff-gate-private', 'staff-gate-public' ),
			'via_draft'  => array( 'staff-gate-draft' ),
			// The ATTACHMENT arm (v14, §F17.9). An attachment stores post_status
			// `inherit`, which is an INTERNAL status: a gate that tests the raw
			// column reads "not publicly viewable", falls to the capability, and
			// drops every attachment for logged-out visitors. Shipped nowhere, but
			// live for a whole branch, and invisible to every other row because
			// plain {{image}} reads never enter the traversal pipeline. This row
			// hops onto the attachment AS A SOURCE, which is the only way to see it.
			'feature_image' => 'fixture-photo',
		),

		// CORE-BLOCK TAGS page (v34). The page's OWN values are the contrast every loop row
		// is read against: `role` is Director on the page and Design / Platform on the two
		// rows, and `main_line` is the page's number against the two staff singles' own, so
		// a core block that read the page instead of the loop item prints a different word
		// rather than the right one. Plain values: the email and phone rows need a
		// deliverable-looking address and a number the phone normalizer accepts.
		'page-matrix-core-blocks' => array(
			'role'          => 'Director',
			'main_line'     => '(919) 555-0134',
			'sms_number'    => '+19195550134',
			'contact_email' => 'blocks@example.test',
			'team_members'  => array(
				array( 'name' => 'Carla Diaz', 'description' => 'Design lead', 'role' => 'Design' ),
				array( 'name' => 'Dev Patel', 'description' => 'Platform engineer', 'role' => 'Platform' ),
			),
		),

		'post-sample-event' => array(
			'event_date'    => '20260901',
			'Event_Date'    => 'September 2026',
			'venue_city'    => 'Chatham',
			'subtitle'      => 'A fixture event',
			'contact_email' => 'events@example.test',
			'escape_probe'  => 'escape probe value',
			'team_members'  => array(
				array( 'name' => 'Alice Adams', 'description' => 'Lead', 'role' => 'Engineering' ),
				array( 'name' => 'Bob Brown', 'description' => 'Support', 'role' => 'Operations' ),
			),
			'feature_list'  => array(
				array( 'name' => 'Fast setup', 'description' => 'Lead' ),
			),
		),
	),

	// Plain post meta (update_post_meta, NOT ACF) — registered-meta rows M9.
	'post_meta' => array(
		// v68 (FW-203, §F28): PLAIN meta holding term ids, with no field definition, so a stated
		// `refs(terms)` has nothing to confirm it and is trusted. `term:` resolves to the term's id.
		'page-matrix-refs' => array(
			'plain_dept_ids' => array( 'term:department-support', 'term:department-sales' ),
			// v69 (FW-203, §F29): PLAIN meta holding user ids, no field definition behind it, so a
			// stated `refs(users)` is trusted. `user:` resolves to the user's id.
			'plain_user_ids' => array( 'user:author-other', 'user:author-fixture' ),
		),
		'post-sample-event' => array(
			'bws_global_note' => 'global note value',
			'subtitle'        => 'registered subtitle value', // overwritten by ACF value above where both apply
		),
		// The EXISTENCE half of the gate corpus (v13, §F17.3). PLAIN meta on purpose:
		// this is the one gate shape ACF cannot carry, because ACF's own relationship
		// formatter drops an id whose post is gone — so an ACF-backed fixture would
		// pass with the engine gate deleted. Plain meta reaches the reader's raw
		// get_post_meta fallback with the dead id intact.
		//
		// {DELETED_POST_ID} resolves at seed time by creating a post and force-deleting
		// it, so the id is genuinely dead rather than merely high (a hardcoded number
		// starts failing the day the site grows past it, and passes vacuously until then).
		'page-matrix-gate' => array(
			'stale_ref' => array( '{DELETED_POST_ID}', 'staff-gate-public' ),
			// The TRASHED arm (v14, §F17.8), plain meta for the same reason as
			// stale_ref: ACF's relationship formatter runs its own query, and what
			// it drops before the gate sees it is exactly what the row measures.
			// Trashed first, published second: the assertion is that the trashed
			// source is dropped for BOTH viewers and spends no limit budget, so a
			// `limit:1` still reaches Grace.
			'trash_ref' => array( 'staff-gate-trashed', 'staff-gate-public' ),
		),
		// v34 (FW-156): the three {{content}} values the core-block strip rows read. The plain
		// and formatted pair mirror matrix-content's CT9.4 / CT9.5 under the same keys; the
		// third carries inline tags (bold, italic, a link), the ones the strip keeps in a
		// paragraph; in a button the same value prints nothing.
		'page-matrix-core-blocks' => array(
			'bws_block_plain'     => "Plain line one.\n\nPlain line two.",
			'bws_block_formatted' => "<p>Formatted one,\nwith a soft line break.</p>\n<p>Formatted two.</p>",
			'bws_block_inline'    => 'Open <strong>weekdays</strong> and <em>holidays</em>, see <a href="https://example.test/hours/">our hours</a>.',
		),
		// v33 (FW-144): CT9.4 / CT9.5 — the same {{content}} read, one value bare and one already formatted.
		'page-matrix-content' => array(
			'bws_block_plain'     => "Plain line one.\n\nPlain line two.",
			'bws_block_formatted' => "<p>Formatted one,\nwith a soft line break.</p>\n<p>Formatted two.</p>",
		),
		'page-matrix-post-meta' => array(
			'bws_page_only'  => 'page-only note value',
			'bws_zero_probe' => '0', // text matrix T5 — '0' is a REAL value, must render
			'plain_meta_date' => '2030-06-15', // datetime D0.10 — plain-meta (non-ACF) read path
		),

		// --- PARENT-STEP corpus (v32, FW-169) --------------------------------
		// A relationship from the leaf to the MIDDLE page, as plain meta (the §F17.3 / v27
		// precedent: the `refs` step reads a raw id list, and an ACF relationship scoped to
		// pages would be schema added for nothing). Same target as `post_parent`; see §F25.
		'page-matrix-parent-leaf' => array(
			'related_page' => array( 'page-matrix-parent-mid' ),
		),

		// --- PER-ITEM LINK corpus (v27, FW-85 ticket 03, §T11) ---------------
		// PLAIN meta and not ACF, for the reason `stale_ref` above is: these lists
		// need no formatter, an ACF relationship field scoped to pages would have to
		// be added to the schema for nothing, and the `refs` step already reads a raw
		// id list (§F17.3 is the precedent). Slugs resolve to ids at seed time.
		'page-matrix-links' => array(
			// THE TERM ARM'S HOST. This page carries no department term of its own —
			// `post_terms` says why — so the term rows hop here first and walk the
			// THREE departments /matrix-terms-mixed/ already carries. The hop costs
			// one step and moves nothing; a direct assignment moved another page.
			'link_term_host'  => array( 'page-matrix-terms-mixed' ),
			// ALL THREE CARRY A profile_url, so the URL-field arm prints three anchors
			// with three different hrefs — the shape "each value links to its own
			// entity" is only readable when no two entities agree on a destination.
			'link_staff'     => array( 'staff-jane-partner', 'staff-tom-associate', 'staff-fixture-ref' ),
			// THE GAP LIST: fixture-root is in the MIDDLE and carries no profile_url,
			// so this list prints anchor, plain text, anchor. The middle position is
			// the fixture — a linkless value at either END also passes an implementation
			// that wraps all-but-one, and this one does not.
			'link_staff_gap' => array( 'staff-jane-partner', 'staff-fixture-root', 'staff-tom-associate' ),
		),

		// The per-entity URL field the key-mode rows read (v27). DELIBERATELY NOT a
		// permalink: a key-mode read that quietly fell back to the permalink route
		// would print the row's own correct-looking anchors, and these hrefs are the
		// only thing that tells the two routes apart on the page. staff-fixture-root
		// is the one target with NO entry here, and that absence IS the mixed-list
		// fixture — give it one and §T11's linkless value silently becomes an anchor.
		'staff-jane-partner'  => array( 'profile_url' => 'https://example.test/profiles/jane-partner/' ),
		'staff-tom-associate' => array( 'profile_url' => 'https://example.test/profiles/tom-associate/' ),
		'staff-fixture-ref'   => array( 'profile_url' => 'https://example.test/profiles/fixture-ref/' ),
	),

	// Plain wp_options, MERGED recursively into any existing value (plugin
	// settings baseline — matrix default state: global CC 1, strip OFF; rows
	// that need other states toggle in the UI per the matrix).
	'wp_options' => array(
		// ONE POST PER LISTING, and it is a determinism decision, not a display one.
		// Every listing context (home, date archive, PTA, search) orders by date and
		// this shared site is full of same-second fixture posts — other plugins' as
		// well as ours — whose relevance/date ties MySQL breaks differently per query
		// plan. verify.php caught the host and the container disagreeing about the
		// SAME page. A one-post list renders no tie anywhere, which fixes the class
		// rather than the instances; the leak evidence the context rows exist for is
		// the FIRST post, which each context now pins deterministically.
		'posts_per_page' => 1,
		// WooCommerce's COMING-SOON mode, off (v22). It defaults to ON for a store with
		// no completed setup wizard, and what it does is serve every store URL — the
		// product single included — as a launch placeholder to anyone not logged in.
		// That is invisible from `/matrix-products/`, which is an ordinary page and
		// renders normally, so a product loop can pass while the product's OWN page
		// shows no product at all; §C-PROD measured exactly that before this line
		// existed. Both keys are set: `woocommerce_coming_soon` is the switch, and
		// `woocommerce_store_pages_only` decides whether it covers the store or the
		// whole site, so leaving the second at its default would make this line's
		// meaning depend on a value nobody wrote down.
		'woocommerce_coming_soon'      => 'no',
		'woocommerce_store_pages_only' => 'yes',
		'bws_dynamic_tags_settings' => array(
			// CORE BLOCKS selected (v34, FW-156; the text-holding kinds added in v39): the
			// block types the plugin classifies and the testbed enables. The product ships this
			// EMPTY (off); this is the testbed's state, and core-block-test-matrix.md's rows
			// are written against it. `core/image` is deliberately NOT here (unclassified): the
			// page's unselected arm.
			// `core/freeform` is not here either: editor-made Classic content parses with no block
			// name, so no setting reaches it.
			'core_blocks' => array(
				'core/paragraph',
				'core/heading',
				'core/list-item',
				'core/table',
				'core/button',
				'core/verse',
				'core/preformatted',
				'core/code',
				'core/pullquote',
				'core/details',
				'core/file',
				'core/read-more',
				'core/group',
				'core/html',
				'core/navigation-link',
			),
			'phone' => array(
				'country_code'     => '1',
				'strip_leading_cc' => false,
			),
			// EMAIL OBFUSCATION OFF — a FIXTURE default, not the product's. The plugin
			// ships it ON (bws_email_obfuscation_enabled() returns true when unset) and
			// that is unchanged; this line only decides what the testbed renders, and it
			// is here because antispambot() picks per CHARACTER, via mt_rand(), whether
			// each one becomes a numeric entity. So with it on, every {{email}} output
			// differs from ITSELF between two renders of the same build — which makes a
			// before/after render-tag comparison measure nothing at all, silently, while
			// looking like a real diff. Measured 2026-09-22 (FW-136 ticket 02): the first
			// parity sweep of the email flip reported 83 differing cells, every one of
			// them the same address under a different coin-flip.
			//
			// The page-snapshot baseline does NOT depend on this either way — the
			// normalizer decodes ASCII numeric references once, so the two encodings
			// converge (page-snapshot-normalize-test.php §P9) and OFF is simply the
			// degenerate case. Measured the same day: all 23 pages pass unchanged with
			// the toggle in either position, which is what makes flipping it free.
			//
			// Rows that need it ON turn it on and turn it back — email-test-matrix.md
			// §EM6.9 is the one that exists, and it now reads in that direction.
			'email' => array(
				'obfuscate' => false,
			),
		),
		// A BLOCK WIDGET holding a tag (v34, FW-156): the survey's block-widget arm
		// (core-block-test-matrix.md §CB6). In no sidebar, so nothing renders it and no page
		// moves; it exists so a scan can be asked "does it reach widget_block at all". Since v36
		// (FW-73) it also holds a deprecated tag name and an unregistered one beside the
		// registered pair, so the Migration Tool's scan has a migratable widget to list as
		// "Block widget #9001 / Inactive". Since v37 it also holds a registered tag with a legacy
		// option (`fallback_text`, renamed `fallback`), which reads a site-level value, so a migrate
		// has a real before/after render to compare. The key
		// is high so it never collides with an id WordPress hands out (they count up from 2),
		// and `_multiwidget` is what WordPress writes beside every widget option.
		'widget_block' => array(
			9001           => array(
				'content' => "<!-- wp:paragraph -->\n<p>Questions? Call {{phone key:main_line}} or write {{email key:contact_email}}.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p>Next event: {{post_custom_datetime_single date_time_field:event_midnight}}. Ask {{bws_fixture_unregistered key:role}}.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p>Team: {{text src:site|fixed:Varsity|fallback_text:none}}.</p>\n<!-- /wp:paragraph -->",
			),
			'_multiwidget' => 1,
		),
	),

	// Options-page ACF fields (update_field with 'option').
	'option_fields' => array(
		'org_phone'                  => '(987) 555-0000',      // PH4.2
		'organization_phone_display' => '(800) 555-9999',
		'organization_email'         => 'info@example.test',
		'organization_address'       => "123 Fixture Lane\nChatham, NC 27517",
		'organization_founded'       => '20200115',
		'org_party_datetime'         => '2030-09-20 18:00:00', // datetime D5 src:site
		'org_home_dept'              => 'department-sales',    // v68 (§F28): a Taxonomy field on the options page.
		'org_logo_array'             => 'fixture-photo',       // v70 (#193): one attachment, three return formats.
		'org_logo_url'               => 'fixture-photo',
		'org_logo_id'                => 'fixture-photo',
		'org_conference_start'       => '2030-09-20 09:00:00', // SS8 site datetime_range pair
		'org_conference_end'         => '2030-09-22 17:00:00', // SS8 site datetime_range pair

		'organization_social'        => array( 'facebook' => 'https://facebook.example.test/org' ),
		// v56 (§LR): the GB Pro `option` loop's repeater. Stored Ymd, returned d/m/Y.
		'org_holidays'               => array(
			array( 'holiday_name' => 'Spring Holiday', 'holiday_date' => '20310307' ),
			array( 'holiday_name' => 'Founders Day',   'holiday_date' => '20310715' ),
		),
	),
);
