<?php
/**
 * core-structures blueprint — schema.
 *
 * Fixture-defining code for the core-structures blueprint: CPT + taxonomy registration,
 * ACF field groups (incl. the collision repeaters and flex fields the
 * field-selector matrix needs), the options page, and registered meta.
 *
 * Loaded two ways:
 *  - at runtime by the mu-plugin loader stub seed.php installs (hooks init/acf)
 *  - directly by seed.php during seeding (functions called immediately)
 *
 * Data lives in manifest.php; this file is code only.
 *
 * Consumed by: tools/test/phone-test-matrix.md, tools/test/field-selector-test-matrix.md,
 * tools/test/text-test-matrix.md, tools/test/join-test-matrix.md.
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WP_CLI' ) ) {
	exit;
}

/**
 * CPT + taxonomy.
 *
 * staff      — relationship-field target (src:ref rows).
 * department — term-hop taxonomy (srcTermIn rows + ambient term archive).
 */
function bws_fixture_core_structures_register_types() {
	register_post_type(
		'staff',
		array(
			'label'        => 'Staff',
			// The PTA {{content}} analog reads this (get_the_post_type_description,
			// C12/C-C1) — without it the row renders '' and the mechanism is
			// indistinguishable from no read at all. No literal tag syntax in the
			// value (the standing fixture caution — GB parses it wherever it renders).
			'description'  => 'The staff directory. This description is the post type archive content analog on the staff archive.',
			'public'       => true,
			'show_in_rest' => true,
			'supports'     => array( 'title', 'editor', 'custom-fields', 'thumbnail' ),
			'has_archive'  => true,
		)
	);

	register_taxonomy(
		'department',
		array( 'post', 'page', 'staff' ),
		array(
			'label'        => 'Departments',
			'public'       => true,
			'show_in_rest' => true,
			'hierarchical' => true,
		)
	);

	// The blueprint's OWN access taxonomy, for the rows that hop `terms` off a ref'd post and need
	// a taxonomy other than `department` (jane and tom carry no department terms). Owned here, with
	// its terms seeded from the manifest, because the first one these rows borrowed belonged to a
	// co-resident plugin and vanished with it (FW-145). Not public: nothing queries it by URL.
	register_taxonomy(
		'access_tier',
		array( 'page', 'staff' ),
		array(
			'label'        => 'Access tiers',
			'public'       => false,
			'show_in_rest' => true,
			'hierarchical' => true,
			'rewrite'      => false,
		)
	);

	// A SECOND hierarchical taxonomy, on pages only, so a term can have a parent (FW-169, the
	// `parent` step's term arm). Not more `department` terms: every department term is counted
	// and printed on /matrix-loops/, so adding one moves that page's baseline for nothing.
	register_taxonomy(
		'kb_topic',
		array( 'page' ),
		array(
			'label'        => 'Topics',
			'public'       => true,
			'show_in_rest' => true,
			'hierarchical' => true,
		)
	);
}

/**
 * Registered (non-ACF) meta — field-selector matrix M9.
 *
 * bws_global_note — global registered post meta (M9.1).
 * bws_page_only   — subtype-registered, page only (M9.2 / B8).
 * subtitle        — global registered key COLLIDING with the ACF `subtitle`
 *                   field on post (M9.3 / B7: differing reach keeps both).
 * bws_cat_note    — subtype-registered term meta on category (M9.5).
 */
function bws_fixture_core_structures_register_meta() {
	register_post_meta( '', 'bws_global_note', array( 'type' => 'string', 'single' => true, 'show_in_rest' => true ) );
	register_post_meta( 'page', 'bws_page_only', array( 'type' => 'string', 'single' => true, 'show_in_rest' => true ) );
	register_post_meta( '', 'subtitle', array( 'type' => 'string', 'single' => true, 'show_in_rest' => true ) );
	register_term_meta( 'category', 'bws_cat_note', array( 'type' => 'string', 'single' => true, 'show_in_rest' => true ) );
}

/**
 * ACF field groups.
 *
 * Group inventory (matrix rows each serves):
 *  Staff Contact         — phone-format value fields (phone matrix PH0–PH6) + contact_email
 *                          (second home, M3.3) + related_staff relationship (PH4.4).
 *  Site Settings         — options page fields (PH4.2, src:site rows, corpus organization_* keys).
 *  Event Details         — type variety (M2.3), label-falls-back-to-key (M3.4 event_date),
 *                          case-variant key (M1.6 Event_Date), substring label (M1.5 venue_city),
 *                          registered-meta collision (M9.3 subtitle), </script> label (M8.2).
 *  Team / Product Features — the two collision repeaters (M3.1 name, M3.2 description).
 *  Page Builder          — two flex fields, each with a Hero layout + headline (M2.6).
 *  Department Details    — term meta fields on the department taxonomy (PH3.2–PH3.4, M9.5 area).
 */
function bws_fixture_core_structures_register_acf() {
	if ( ! function_exists( 'acf_add_local_field_group' ) ) {
		return;
	}

	if ( function_exists( 'acf_add_options_page' ) ) {
		acf_add_options_page(
			array(
				'page_title' => 'Site Settings',
				'menu_title' => 'Site Settings',
				'menu_slug'  => 'site-settings',
				'capability' => 'manage_options',
			)
		);
	}

	$text = function ( $name, $label, $extra = array() ) {
		return array_merge(
			array(
				'key'   => 'field_bwsfx_' . strtolower( $name ),
				'name'  => $name,
				'label' => $label,
				'type'  => 'text',
			),
			$extra
		);
	};

	// --- Staff Contact (page + staff) — phone matrix value set. ---
	acf_add_local_field_group(
		array(
			'key'      => 'group_bwsfx_staff_contact',
			'title'    => 'Staff Contact',
			'fields'   => array(
				$text( 'main_line', 'Main Line' ),
				$text( 'booking_line', 'Booking Line' ),
				$text( 'after_hours_line', 'After Hours Line' ),
				$text( 'sms_number', 'SMS Number' ),
				$text( 'intl_desk', 'International Desk' ),
				$text( 'us_toll_free', 'US Toll-Free' ),
				$text( 'intl_exchange', 'International Exchange' ),
				$text( 'uk_mobile', 'UK Mobile' ),
				$text( 'support_tollfree', 'Support Toll-Free' ),
				$text( 'sales_tollfree', 'Sales Toll-Free' ),
				$text( 'fax_tollfree', 'Fax Toll-Free' ),
				$text( 'intl_support', 'International Support' ),
				$text( 'flat_tollfree', 'Flat Toll-Free' ),
				$text( 'flat_local', 'Flat Local' ),
				$text( 'front_desk_ext', 'Front Desk (ext)' ),
				$text( 'unused_line', 'Unused Line' ),
				$text( 'short_code', 'Short Code' ),
				$text( 'hacked_line', 'Hacked Line' ),
				// --- join matrix (J-rows) — person-name parts (dense on tom,
				// sparse on jane), role, and height unit-suffix fields. ---
				$text( 'name_honorific', 'Honorific' ),
				$text( 'name_first', 'First Name' ),
				$text( 'name_middle_initial', 'Middle Initial' ),
				$text( 'name_last', 'Last Name' ),
				$text( 'name_generation', 'Generation' ),
				$text( 'name_credential', 'Credential' ),
				$text( 'name_service', 'Service/Status' ),
				$text( 'role', 'Role' ),
				$text( 'height_ft', 'Height (ft)' ),
				$text( 'height_in', 'Height (in)' ),
				$text( 'height_in_blank', 'Height (in, blank)' ),
				$text( 'height_in_zero', 'Height (in, zero)' ),
				array(
					'key'   => 'field_bwsfx_staff_contact_email',
					'name'  => 'contact_email',
					'label' => 'Contact Email',
					'type'  => 'email',
				),
				array(
					'key'           => 'field_bwsfx_related_staff',
					'name'          => 'related_staff',
					'label'         => 'Related Staff',
					'type'          => 'relationship',
					'post_type'     => array( 'staff' ),
					'return_format' => 'id',
				),
				// --- ref-hop RETURN-FORMAT coverage (1.17.0) ---------------------
				// bws_get_related_posts_data type-guards relationship|post_object and
				// bws_pipeline_ref_to_posts / bws_extract_post_id handle WP_Post as
				// well as ids, but every fixture field above returns an ID — so the
				// object arms were pure-harness-only, asserted against a test shim's
				// GUESS at what ACF hands back. These two fields carry the same
				// targets in the other format, which makes the ref hop's output an
				// EQUIVALENCE assertion (matrix rows RF1/RF2) with no new expected
				// values to maintain.
				array(
					'key'           => 'field_bwsfx_related_staff_obj',
					'name'          => 'related_staff_obj',
					// The `_obj` twins are distinguished by their KEYS, which every picker
					// row already prints — not by a hand-written parenthetical. Spelling
					// a field's configuration into its label is what the derived type
					// annotation replaced, and a fixture is the last place that should
					// model a habit the picker just stopped needing.
					'label'         => 'Related Staff',
					'type'          => 'relationship',
					'post_type'     => array( 'staff' ),
					'return_format' => 'object',
				),
				// post_object + object is the ONLY fixture shape that (a) exercises
				// the post_object half of the type guard and (b) returns ONE WP_Post
				// rather than a list, which is what reaches the non-array wrap in
				// bws_get_related_posts_data. Singular by construction, so it is also
				// the cheap probe for a fan-out gate keyed on cardinality.
				array(
					'key'           => 'field_bwsfx_lead_staff_obj',
					'name'          => 'lead_staff_obj',
					'label'         => 'Lead Staff',
					'type'          => 'post_object',
					'post_type'     => array( 'staff' ),
					'return_format' => 'object',
				),
				// --- SECOND-DEGREE relationship (1.17.0, #55) --------------------
				// The field that makes a TWO-RELATIONSHIP chain expressible in the
				// fixture: `src:refs,related_staff;refs,reports_to`. Distinct from
				// the first step's field ON PURPOSE — a chain that hops the same
				// field twice passes even if the second step re-reads the first
				// step's, so it cannot tell composition from repetition.
				//
				// This group is located on page AND staff, so `related_staff` was
				// already reachable on a staff post; what was missing was any
				// SECOND relationship to hop to. Every relationship value in the
				// blueprint sat on `matrix-post-meta`, which left the spec's own
				// headline case ("the office of the staff member this event
				// references") unexercised by every harness and matrix.
				array(
					'key'           => 'field_bwsfx_reports_to',
					'name'          => 'reports_to',
					'label'         => 'Reports To',
					'type'          => 'relationship',
					'post_type'     => array( 'staff' ),
					'return_format' => 'id',
				),
				// --- FIELD CONFIGURATION NOTE corpus (1.17.0, #96) ---------------
				// The one shape the blueprint could not otherwise show: a
				// BIDIRECTIONAL relationship field with a CONFIGURED LIMIT, which is
				// note case 1 — the only case naming both a limit and a reciprocal
				// writer. The note is derived from DEFINITIONS ONLY, so this field
				// needs no seeded value; it exists to be picked in a `refs` step's
				// field picker and read (fold matrix F14.16).
				//
				// SELF-TARGETING is a legitimate ACF configuration (a symmetric
				// relationship) and is what keeps this to one field instead of a pair
				// whose only purpose is to be pointed at.
				//
				// The other cases already have fixtures: `lead_staff_obj` above is a
				// single-entry post object with no bidirectional setting (case 6, the
				// emphasised one), and `related_staff` is a plain relationship with
				// neither setting, which must stay SILENT.
				//
				// LABELLED AS A REAL FIELD WOULD BE, not for what it configures. The
				// picker row is the wrong place to state a configuration: the note IS
				// that statement, and a label spelling it out both pre-empts the thing
				// under test and reads like nothing an author's own site would contain.
				array(
					'key'                  => 'field_bwsfx_partner_staff',
					'name'                 => 'partner_staff',
					'label'                => 'Partner Staff',
					'type'                 => 'relationship',
					'post_type'            => array( 'staff' ),
					'return_format'        => 'id',
					'max'                  => 3,
					'bidirectional'        => 1,
					'bidirectional_target' => array( 'field_bwsfx_partner_staff' ),
				),
				// --- SOURCE GATE corpus (1.18.0, ADR 0007) ----------------------
				// Two relationship fields whose TARGETS are the fixture, not the
				// field: `gate_staff` leads with a DRAFT and a PRIVATE staff post
				// before a published one, so a viewer-relative gate changes which
				// entity a collapsing tag reads without changing the wire
				// (fold matrix §F17.1/§F17.2). `via_draft` points at that draft
				// ALONE, so a chain hopping through it is cut at the hop even
				// though the hop's own target is published (§F17.4).
				//
				// return_format `id` DELIBERATELY, and MEASURED (2026-08-21) rather
				// than assumed — the first version of this comment had the reason
				// wrong. `id` never queries at all (format_value returns the raw
				// ids), so every stored id reaches the gate. `object` calls
				// acf_get_posts(), i.e. get_posts( post_status => 'any' ), which
				// does NOT hide drafts or private posts from anyone (measured: both
				// come back for uid=0) — 'any' subtracts only the statuses flagged
				// exclude_from_search. What it DOES drop before the gate could see
				// it is a TRASHED target and a dead id (nothing matches post__in).
				// So the draft/private rows would survive an `object` field, and the
				// TRASH and STALE rows would not: both are seeded as PLAIN meta
				// (`trash_ref`, `stale_ref`) so they reach the reader's raw
				// get_post_meta fallback with the id intact (§F17.3, §F17.8).
				array(
					'key'           => 'field_bwsfx_gate_staff',
					'name'          => 'gate_staff',
					'label'         => 'Gate Staff',
					'type'          => 'relationship',
					'post_type'     => array( 'staff' ),
					'return_format' => 'id',
				),
				array(
					'key'           => 'field_bwsfx_via_draft',
					'name'          => 'via_draft',
					'label'         => 'Via Draft',
					'type'          => 'relationship',
					'post_type'     => array( 'staff' ),
					'return_format' => 'id',
				),
				// FW-52 image editor rows — an ACF image field returning the
				// attachment ID, so {{image use:key|key:feature_image}} resolves a
				// real attachment for the as:url/alt/id/caption editor eyeball.
				array(
					'key'           => 'field_bwsfx_feature_image',
					'name'          => 'feature_image',
					'label'         => 'Feature Image',
					'type'          => 'image',
					'return_format' => 'id',
				),
			),
			'location' => array(
				array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'page' ) ),
				array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'staff' ) ),
			),
		)
	);

	// --- Site Settings (options page) — organization_* keys match the block corpus. ---
	acf_add_local_field_group(
		array(
			'key'      => 'group_bwsfx_site_settings',
			'title'    => 'Organization',
			'fields'   => array(
				$text( 'org_phone', 'Phone' ),
				$text( 'organization_phone_display', 'Phone (display)' ),
				array(
					'key'   => 'field_bwsfx_organization_email',
					'name'  => 'organization_email',
					'label' => 'Email',
					'type'  => 'email',
				),
				array(
					'key'   => 'field_bwsfx_organization_address',
					'name'  => 'organization_address',
					'label' => 'Address',
					'type'  => 'textarea',
				),
				array(
					'key'            => 'field_bwsfx_organization_founded',
					'name'           => 'organization_founded',
					'label'          => 'Founded',
					'type'           => 'date_picker',
					'return_format'  => 'Ymd',
					'display_format' => 'F j, Y',
				),
				array(
					// datetime matrix D5 — src:site datetime read.
					'key'            => 'field_bwsfx_org_party_datetime',
					'name'           => 'org_party_datetime',
					'label'          => 'Company Party',
					'type'           => 'date_time_picker',
					'return_format'  => 'F j, Y g:i A',
					'display_format' => 'F j, Y g:i A',
				),
				// v68 (FW-203, §F28) — a Taxonomy field HELD ON THE OPTIONS PAGE, in Object format.
				array(
					'key'           => 'field_bwsfx_org_home_dept',
					'name'          => 'org_home_dept',
					'label'         => 'Home Department',
					'type'          => 'taxonomy',
					'taxonomy'      => 'department',
					'field_type'    => 'select',
					'save_terms'    => 0,
					'load_terms'    => 0,
					'return_format' => 'object',
				),
				// v70 (#193, src-site matrix §SS9): an options image in each ACF return format.
				array(
					'key'           => 'field_bwsfx_org_logo_array',
					'name'          => 'org_logo_array',
					'label'         => 'Logo (array)',
					'type'          => 'image',
					'return_format' => 'array',
				),
				array(
					'key'           => 'field_bwsfx_org_logo_url',
					'name'          => 'org_logo_url',
					'label'         => 'Logo (URL)',
					'type'          => 'image',
					'return_format' => 'url',
				),
				array(
					'key'           => 'field_bwsfx_org_logo_id',
					'name'          => 'org_logo_id',
					'label'         => 'Logo (ID)',
					'type'          => 'image',
					'return_format' => 'id',
				),
				array(
					// FW-194: an OPTIONS-PAGE repeater, the one GB Pro `option` query loop
					// type reads (loop-test-matrix.md §LR). d/m/Y so a row parsed without
					// its format is visible: 07/03/2031 is 7 March, and the format-agnostic
					// parse reads it as July 3.
					'key'        => 'field_bwsfx_org_holidays',
					'name'       => 'org_holidays',
					'label'      => 'Holidays',
					'type'       => 'repeater',
					'sub_fields' => array(
						array(
							'key'   => 'field_bwsfx_org_holiday_name',
							'name'  => 'holiday_name',
							'label' => 'Holiday',
							'type'  => 'text',
						),
						array(
							'key'            => 'field_bwsfx_org_holiday_date',
							'name'           => 'holiday_date',
							'label'          => 'Date',
							'type'           => 'date_picker',
							'return_format'  => 'd/m/Y',
							'display_format' => 'd/m/Y',
						),
					),
				),
				array(
					'key'        => 'field_bwsfx_organization_social',
					'name'       => 'organization_social',
					'label'      => 'Social Links',
					'type'       => 'group',
					'sub_fields' => array(
						array(
							'key'   => 'field_bwsfx_org_social_facebook',
							'name'  => 'facebook',
							'label' => 'Facebook',
							'type'  => 'url',
						),
					),
				),
			),
			'location' => array(
				array( array( 'param' => 'options_page', 'operator' => '==', 'value' => 'site-settings' ) ),
			),
		)
	);

	// --- Event Details (post) — discovery edge cases. ---
	acf_add_local_field_group(
		array(
			'key'      => 'group_bwsfx_event_details',
			'title'    => 'Event Details',
			'fields'   => array(
				array(
					// M3.4: label falls back to key — label IS the key.
					'key'            => 'field_bwsfx_event_date',
					'name'           => 'event_date',
					'label'          => 'event_date',
					'type'           => 'date_picker',
					'return_format'  => 'Ymd',
				),
				array(
					// M1.6: case-variant key.
					'key'   => 'field_bwsfx_event_date_cased',
					'name'  => 'Event_Date',
					'label' => 'Event Date',
					'type'  => 'text',
				),
				// M1.5: custom key `city` is a substring of this label's rendered row.
				$text( 'venue_city', 'City' ),
				// M9.3: collides with the globally registered `subtitle` meta key.
				$text( 'subtitle', 'Subtitle' ),
				array(
					'key'   => 'field_bwsfx_event_contact_email',
					'name'  => 'contact_email',
					'label' => 'Contact Email',
					'type'  => 'email',
				),
				// M8.2: label must not be able to close the inline <script> (B5 JSON_HEX_TAG).
				$text( 'escape_probe', 'Break </script><b>x</b>' ),
			),
			'location' => array(
				array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'post' ) ),
			),
		)
	);

	// --- Team (post + page) — collision repeater #1. ---
	acf_add_local_field_group(
		array(
			'key'      => 'group_bwsfx_team',
			'title'    => 'Team',
			'fields'   => array(
				array(
					'key'        => 'field_bwsfx_team_members',
					'name'       => 'team_members',
					'label'      => 'Team Members',
					'type'       => 'repeater',
					'sub_fields' => array(
						array(
							'key'   => 'field_bwsfx_team_name',
							'name'  => 'name',
							'label' => 'Name',
							'type'  => 'text',
						),
						array(
							'key'   => 'field_bwsfx_team_description',
							'name'  => 'description',
							'label' => 'Description',
							'type'  => 'text',
						),
						array(
							'key'   => 'field_bwsfx_team_role',
							'name'  => 'role',
							'label' => 'Role',
							'type'  => 'text',
						),
						// {{table}} use:title column target — a relationship sub-field per
						// row. Stored as a post ID (seed resolves the manifest slug → ID);
						// the table's ref-title column hops it row→post and reads the title.
						array(
							'key'           => 'field_bwsfx_team_lead_ref',
							'name'          => 'lead_ref',
							'label'         => 'Lead (related post)',
							'type'          => 'relationship',
							'return_format' => 'id',
						),
						// Text, not number, so the seeded '0' arrives as the STRING '0' —
						// which is what the zero guard is about (text matrix T5.5, the
						// second GB Pro tag reaching it). Row 1 holds it; row 2 holds a
						// non-zero so the loop shows the guard is per-value, not per-row.
						// No {{table}} column names this key, so the TB rows are unmoved.
						array(
							'key'   => 'field_bwsfx_team_qty',
							'name'  => 'qty',
							'label' => 'Quantity',
							'type'  => 'text',
						),
						// The COMPOSING tags' row targets (FW-74 ticket 04). {{email}} and
						// {{phone}} validate what they read, so a row sub-field they can
						// accept is the only way to tell "the arm read the row" from "the
						// arm read something the finisher then dropped" — every existing
						// sub-field is prose and would be dropped either way.
						array(
							'key'   => 'field_bwsfx_team_email',
							'name'  => 'email',
							'label' => 'Email',
							'type'  => 'text',
						),
						array(
							'key'   => 'field_bwsfx_team_phone',
							'name'  => 'phone',
							'label' => 'Phone',
							'type'  => 'text',
						),
						// The IMAGE row targets (FW-74 ticket 05). THREE fields for ONE
						// picture, because the RETURN FORMAT is the axis under test: ACF
						// formats a sub-field on the way out of get_field(), so the same
						// attachment reaches the row read as an array, an int or a URL
						// string depending on which of these was asked. The `array` one is
						// the shape the string read seam drops and the raw seam exists for;
						// a fixture carrying one format would pass while the read that
						// needed the split stayed broken.
						array(
							'key'           => 'field_bwsfx_team_photo',
							'name'          => 'photo',
							'label'         => 'Photo',
							'type'          => 'image',
							'return_format' => 'array',
						),
						array(
							'key'           => 'field_bwsfx_team_photo_id',
							'name'          => 'photo_id',
							'label'         => 'Photo (ID)',
							'type'          => 'image',
							'return_format' => 'id',
						),
						array(
							'key'           => 'field_bwsfx_team_photo_url',
							'name'          => 'photo_url',
							'label'         => 'Photo (URL)',
							'type'          => 'image',
							'return_format' => 'url',
						),
						// The DATETIME row targets (FW-74 ticket 06). A pair, because
						// {{datetime_range}} is a separate family with its own refusal
						// call site and a single date field could not exercise it.
						array(
							'key'            => 'field_bwsfx_team_contract_start',
							'name'           => 'contract_start',
							'label'          => 'Contract Start',
							'type'           => 'date_picker',
							'return_format'  => 'Y-m-d',
							'display_format' => 'F j, Y',
						),
						array(
							'key'            => 'field_bwsfx_team_contract_end',
							'name'           => 'contract_end',
							'label'          => 'Contract End',
							'type'           => 'date_picker',
							'return_format'  => 'Y-m-d',
							'display_format' => 'F j, Y',
						),
						// THE RETURN-FORMAT PROBE, seeded on purpose. A row date
						// parses and displays in its sub-field's return format, here
						// `d/m/Y`. The two rows' values are chosen so ONE is ambiguous
						// to a format-agnostic parse (which tries `m/d/Y` before
						// `d/m/Y`) and the other is not: row 1 would read as the wrong
						// month without the format, row 2 reads correctly either way.
						// Matrix §F9.5m4 states the expected output.
						array(
							'key'            => 'field_bwsfx_team_review_dmy',
							'name'           => 'review_dmy',
							'label'          => 'Next Review (d/m/Y)',
							'type'           => 'date_picker',
							'return_format'  => 'd/m/Y',
							'display_format' => 'd/m/Y',
						),
						// The TIMED row target (loop-test-matrix.md §LR1.9): day-first, so
						// a parse without the format reads row 1's date as the wrong month.
						array(
							'key'            => 'field_bwsfx_team_next_call',
							'name'           => 'next_call',
							'label'          => 'Next Call (d/m/Y g:i a)',
							'type'           => 'date_time_picker',
							'return_format'  => 'd/m/Y g:i a',
							'display_format' => 'd/m/Y g:i a',
						),
					),
				),
			),
			'location' => array(
				array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'post' ) ),
				array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'page' ) ),
			),
		)
	);

	// --- Duty Roster (page) — the NESTED repeater (FW-74 ticket 08, fold matrix §F23).
	//
	// ITS OWN GROUP RATHER THAN A SUB-REPEATER ON `team_members`, for two reasons that
	// are both about not moving existing rows. A repeater sub-field becomes a {{table}}
	// COLUMN (the TB rows collect columns off the row's keys), so nesting one inside
	// `team_members` would rewrite the table rows' output; and the whole F9c/TB corpus
	// reads that repeater on /matrix-post-meta/, where the nested case would arrive as a
	// change to the page every other family is measured on. Here it arrives as new state
	// on a new page, and nothing already seeded moves.
	//
	// The values are four shifts across two members, DISTINCT and INTERLEAVED (Monday,
	// Thursday under the first member; Tuesday, Friday under the second), so the fan-out
	// order is readable off the rendered string rather than asserted: an inner read that
	// grouped wrongly, or that only reached the first parent row, would print a different
	// sequence rather than the same one.
	acf_add_local_field_group(
		array(
			'key'      => 'group_bwsfx_roster',
			'title'    => 'Duty Roster',
			'fields'   => array(
				// v63 (FW-204, §F23.9): two layouts reuse `log_date` with different return
				// formats, so a row reading the other layout's definition prints another string.
				array(
					'key'     => 'field_bwsfx_duty_log',
					'name'    => 'duty_log',
					'label'   => 'Duty Log',
					'type'    => 'flexible_content',
					'layouts' => array(
						'layout_bwsfx_duty_log_inspection' => array(
							'key'        => 'layout_bwsfx_duty_log_inspection',
							'name'       => 'inspection',
							'label'      => 'Inspection',
							'sub_fields' => array(
								array(
									'key'            => 'field_bwsfx_duty_log_inspection_date',
									'name'           => 'log_date',
									'label'          => 'Date',
									'type'           => 'date_picker',
									'display_format' => 'd/m/Y',
									'return_format'  => 'd/m/Y',
								),
							),
						),
						'layout_bwsfx_duty_log_drill'      => array(
							'key'        => 'layout_bwsfx_duty_log_drill',
							'name'       => 'drill',
							'label'      => 'Drill',
							'sub_fields' => array(
								array(
									'key'            => 'field_bwsfx_duty_log_drill_date',
									'name'           => 'log_date',
									'label'          => 'Date',
									'type'           => 'date_picker',
									'display_format' => 'Y.m.d',
									'return_format'  => 'Y.m.d',
								),
							),
						),
					),
				),
				array(
					'key'        => 'field_bwsfx_duty_roster',
					'name'       => 'duty_roster',
					'label'      => 'Duty Roster',
					'type'       => 'repeater',
					'sub_fields' => array(
						array(
							'key'   => 'field_bwsfx_roster_member',
							'name'  => 'member',
							'label' => 'Member',
							'type'  => 'text',
						),
						// THE NESTED REPEATER. A row reached through this one has a ROW
						// for a parent, which is the only shape in the blueprint that
						// does; every other repeater here hangs off a post.
						array(
							'key'        => 'field_bwsfx_roster_shifts',
							'name'       => 'shifts',
							'label'      => 'Shifts',
							'type'       => 'repeater',
							'sub_fields' => array(
								array(
									'key'   => 'field_bwsfx_roster_shift_day',
									'name'  => 'shift_day',
									'label' => 'Day',
									'type'  => 'text',
								),
								// A SECOND inner sub-field, so a row read that returned
								// the row rather than the named cell still prints
								// something and would read as a pass on one key alone.
								array(
									'key'   => 'field_bwsfx_roster_shift_hours',
									'name'  => 'shift_hours',
									'label' => 'Hours',
									'type'  => 'text',
								),
								// v62 (FW-204, §F23.7/F23.8): two sub-fields whose DEFINITION decides the read,
								// a day-first return format and a Taxonomy field a `refs` step refuses.
								array(
									'key'            => 'field_bwsfx_roster_shift_date',
									'name'           => 'shift_date',
									'label'          => 'Date',
									'type'           => 'date_picker',
									'display_format' => 'd/m/Y',
									'return_format'  => 'd/m/Y',
								),
								array(
									'key'           => 'field_bwsfx_roster_shift_team',
									'name'          => 'shift_team',
									'label'         => 'Team',
									'type'          => 'taxonomy',
									'taxonomy'      => 'department',
									'field_type'    => 'select',
									'save_terms'    => 0,
									'load_terms'    => 0,
									'return_format' => 'id',
								),
							),
						),
					),
				),
				// v67 (FW-207, §LR8): a repeater INSIDE A GROUP, the other shape a dot-path
				// query loop reaches (`duty_cover.cover_shifts`). Its sub-fields carry names no
				// other field here uses, so a read that took the wrong definitions would not
				// find a same-named one.
				array(
					'key'        => 'field_bwsfx_duty_cover',
					'name'       => 'duty_cover',
					'label'      => 'Duty Cover',
					'type'       => 'group',
					'layout'     => 'block',
					'sub_fields' => array(
						array(
							'key'        => 'field_bwsfx_cover_shifts',
							'name'       => 'cover_shifts',
							'label'      => 'Cover Shifts',
							'type'       => 'repeater',
							'sub_fields' => array(
								array(
									'key'   => 'field_bwsfx_cover_day',
									'name'  => 'cover_day',
									'label' => 'Day',
									'type'  => 'text',
								),
								array(
									'key'            => 'field_bwsfx_cover_date',
									'name'           => 'cover_date',
									'label'          => 'Date',
									'type'           => 'date_picker',
									'display_format' => 'd/m/Y',
									'return_format'  => 'd/m/Y',
								),
								array(
									'key'           => 'field_bwsfx_cover_team',
									'name'          => 'cover_team',
									'label'         => 'Team',
									'type'          => 'taxonomy',
									'taxonomy'      => 'department',
									'field_type'    => 'select',
									'save_terms'    => 0,
									'load_terms'    => 0,
									'return_format' => 'id',
								),
							),
						),
					),
				),
			),
			'location' => array(
				array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'page' ) ),
			),
		)
	);

	// --- Product Features (post + page) — collision repeater #2.
	// M3.1: `name` here is "Feature Name" (different label → two rows).
	// M3.2: `description` here is "Description" again (same label → one merged row).
	acf_add_local_field_group(
		array(
			'key'      => 'group_bwsfx_features',
			'title'    => 'Product Features',
			'fields'   => array(
				array(
					'key'        => 'field_bwsfx_feature_list',
					'name'       => 'feature_list',
					'label'      => 'Features',
					'type'       => 'repeater',
					'sub_fields' => array(
						array(
							'key'   => 'field_bwsfx_feature_name',
							'name'  => 'name',
							'label' => 'Feature Name',
							'type'  => 'text',
						),
						array(
							'key'   => 'field_bwsfx_feature_description',
							'name'  => 'description',
							'label' => 'Description',
							'type'  => 'text',
						),
					),
				),
			),
			'location' => array(
				array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'post' ) ),
				array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'page' ) ),
			),
		)
	);

	// --- Page Builder (page) — M2.6 flex breadcrumb: two flex fields, each with
	// a Hero layout containing `headline`; paths must stay distinct
	// (… › Blocks › Hero vs … › Sidebar › Hero).
	acf_add_local_field_group(
		array(
			'key'      => 'group_bwsfx_page_builder',
			'title'    => 'Page Builder',
			'fields'   => array(
				array(
					'key'     => 'field_bwsfx_blocks',
					'name'    => 'blocks',
					'label'   => 'Blocks',
					'type'    => 'flexible_content',
					'layouts' => array(
						'layout_bwsfx_blocks_hero' => array(
							'key'        => 'layout_bwsfx_blocks_hero',
							'name'       => 'hero',
							'label'      => 'Hero',
							'sub_fields' => array(
								array(
									'key'   => 'field_bwsfx_blocks_hero_headline',
									'name'  => 'headline',
									'label' => 'Headline',
									'type'  => 'text',
								),
								array(
									'key'   => 'field_bwsfx_blocks_hero_subheading',
									'name'  => 'subheading',
									'label' => 'Subheading',
									'type'  => 'text',
								),
							),
						),
						'layout_bwsfx_blocks_cta'  => array(
							'key'        => 'layout_bwsfx_blocks_cta',
							'name'       => 'cta',
							'label'      => 'Call to Action',
							'sub_fields' => array(
								array(
									'key'   => 'field_bwsfx_blocks_cta_button',
									'name'  => 'button_text',
									'label' => 'Button Text',
									'type'  => 'text',
								),
							),
						),
					),
				),
				array(
					'key'     => 'field_bwsfx_sidebar',
					'name'    => 'sidebar',
					'label'   => 'Sidebar',
					'type'    => 'flexible_content',
					'layouts' => array(
						'layout_bwsfx_sidebar_hero' => array(
							'key'        => 'layout_bwsfx_sidebar_hero',
							'name'       => 'hero',
							'label'      => 'Hero',
							'sub_fields' => array(
								array(
									'key'   => 'field_bwsfx_sidebar_hero_headline',
									'name'  => 'headline',
									'label' => 'Headline',
									'type'  => 'text',
								),
							),
						),
					),
				),
			),
			'location' => array(
				array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'page' ) ),
			),
		)
	);

	// --- Event Schedule (page + staff) — datetime matrix value fields (D-rows,
	// tools/test/datetime-test-matrix.md). Fixed 2030 values keep expectations
	// stable; the current-year case uses the {CURRENT_YEAR} seed token. ---
	acf_add_local_field_group(
		array(
			'key'      => 'group_bwsfx_event_schedule',
			'title'    => 'Event Schedule',
			'fields'   => array(
				array(
					'key'            => 'field_bwsfx_event_datetime',
					'name'           => 'event_datetime',
					'label'          => 'Event Date-Time',
					'type'           => 'date_time_picker',
					'return_format'  => 'F j, Y g:i A',
					'display_format' => 'F j, Y g:i A',
				),
				array(
					'key'            => 'field_bwsfx_event_end_datetime',
					'name'           => 'event_end_datetime',
					'label'          => 'Event End Date-Time',
					'type'           => 'date_time_picker',
					'return_format'  => 'F j, Y g:i A',
					'display_format' => 'F j, Y g:i A',
				),
				array(
					// Lowercase-meridiem return format — case probe for the auto chain.
					'key'            => 'field_bwsfx_event_time',
					'name'           => 'event_time',
					'label'          => 'Event Time',
					'type'           => 'time_picker',
					'return_format'  => 'g:i a',
					'display_format' => 'g:i a',
				),
				array(
					'key'            => 'field_bwsfx_event_end_time',
					'name'           => 'event_end_time',
					'label'          => 'Event End Time',
					'type'           => 'time_picker',
					'return_format'  => 'g:i a',
					'display_format' => 'g:i a',
				),
				array(
					'key'            => 'field_bwsfx_event_start_date',
					'name'           => 'event_start_date',
					'label'          => 'Event Start Date',
					'type'           => 'date_picker',
					'return_format'  => 'F j, Y',
					'display_format' => 'F j, Y',
				),
				array(
					'key'            => 'field_bwsfx_event_end_date',
					'name'           => 'event_end_date',
					'label'          => 'Event End Date',
					'type'           => 'date_picker',
					'return_format'  => 'F j, Y',
					'display_format' => 'F j, Y',
				),
				array(
					// Value seeded at midnight — showMidnight / smart-time rows.
					'key'            => 'field_bwsfx_event_midnight',
					'name'           => 'event_midnight',
					'label'          => 'Event (midnight)',
					'type'           => 'date_time_picker',
					'return_format'  => 'F j, Y g:i A',
					'display_format' => 'F j, Y g:i A',
				),
				array(
					// END of the all-day encoding: 23:59 paired with event_midnight as
					// the start (#126). Same-day pair — D8 rows.
					'key'            => 'field_bwsfx_event_allday_end',
					'name'           => 'event_allday_end',
					'label'          => 'Event All-Day End (same day)',
					'type'           => 'date_time_picker',
					'return_format'  => 'F j, Y g:i A',
					'display_format' => 'F j, Y g:i A',
				),
				array(
					// Same encoding, two days later — the MULTI-DAY half of #126, which
					// bws_format_multi_day_range() handles on a separate code path.
					'key'            => 'field_bwsfx_event_allday_end_multi',
					'name'           => 'event_allday_end_multi',
					'label'          => 'Event All-Day End (multi-day)',
					'type'           => 'date_time_picker',
					'return_format'  => 'F j, Y g:i A',
					'display_format' => 'F j, Y g:i A',
				),
				array(
					// Value seeded in the CURRENT year — showCurrentYear rows.
					'key'            => 'field_bwsfx_event_thisyear',
					'name'           => 'event_thisyear',
					'label'          => 'Event (this year)',
					'type'           => 'date_picker',
					'return_format'  => 'F j, Y',
					'display_format' => 'F j, Y',
				),
				array(
					// Non-default return_format — the parse chain dispatches on it (D0.11).
					'key'            => 'field_bwsfx_event_date_dmy',
					'name'           => 'event_date_dmy',
					'label'          => 'Event Date (d/m/Y)',
					'type'           => 'date_picker',
					'return_format'  => 'd/m/Y',
					'display_format' => 'd/m/Y',
				),
				array(
					// Date-only, on event_datetime's day: a date-only side beside a timed
					// side of the same day (D14, FW-195).
					'key'            => 'field_bwsfx_event_day',
					'name'           => 'event_day',
					'label'          => 'Event Day',
					'type'           => 'date_picker',
					'return_format'  => 'F j, Y',
					'display_format' => 'F j, Y',
				),
				array(
					// Timestamp return format: a whole date and time in one code (D16, #213).
					'key'            => 'field_bwsfx_event_timestamp',
					'name'           => 'event_timestamp',
					'label'          => 'Event Timestamp',
					'type'           => 'date_time_picker',
					'return_format'  => 'U',
					'display_format' => 'F j, Y g:i A',
				),
			),
			'location' => array(
				array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'page' ) ),
				array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'staff' ) ),
			),
		)
	);

	// --- Author Details (user meta) — the author-archive image read (#144). ---
	//
	// THE THREE RETURN FORMATS, one field each, because the format is a property of the
	// FIELD, not of the stored value: ACF writes the attachment ID to user meta whichever
	// format it returns, so a plain `get_user_meta()` hands back the same ID for all three.
	// The trio pins that every format renders, whichever shape the read hands back.
	// `author_photo_plain` is the non-ACF shape (a bare attachment ID in user meta with no
	// field definition) and is seeded by seed.php, not declared here.
	acf_add_local_field_group(
		array(
			'key'      => 'group_bwsfx_author',
			'title'    => 'Author Details',
			'fields'   => array(
				array(
					'key'           => 'field_bwsfx_author_photo_array',
					'name'          => 'author_photo_array',
					'label'         => 'Author Photo (array)',
					'type'          => 'image',
					'return_format' => 'array',
				),
				array(
					'key'           => 'field_bwsfx_author_photo_url',
					'name'          => 'author_photo_url',
					'label'         => 'Author Photo (URL)',
					'type'          => 'image',
					'return_format' => 'url',
				),
				array(
					'key'           => 'field_bwsfx_author_photo_id',
					'name'          => 'author_photo_id',
					'label'         => 'Author Photo (ID)',
					'type'          => 'image',
					'return_format' => 'id',
				),
				// v68 (FW-203, §F28) — a Taxonomy field HELD ON A USER, in Object format.
				array(
					'key'           => 'field_bwsfx_author_home_dept',
					'name'          => 'author_home_dept',
					'label'         => 'Home Department',
					'type'          => 'taxonomy',
					'taxonomy'      => 'department',
					'field_type'    => 'select',
					'save_terms'    => 0,
					'load_terms'    => 0,
					'return_format' => 'object',
				),
			),
			'location' => array(
				array( array( 'param' => 'user_form', 'operator' => '==', 'value' => 'all' ) ),
			),
		)
	);

	// --- Linked Records (pages) — a `refs` step through a field whose ids are NOT posts
	// (#184, fold matrix §F27). A Taxonomy field stores term ids and a User field stores
	// user ids; read as post ids, each lands on whatever post shares the number. seed.php
	// creates exactly such a post for each (`import_id_of` in the manifest), so a leak
	// prints a title instead of nothing. Two return formats per type, because the format
	// changes the stored SHAPE (a list of ids, a bare id string) and the Object format is
	// what hands back a WP_User, which carries an `ID`.
	acf_add_local_field_group(
		array(
			'key'      => 'group_bwsfx_linked_records',
			'title'    => 'Linked Records',
			'fields'   => array(
				array(
					'key'           => 'field_bwsfx_departments_served',
					'name'          => 'departments_served',
					'label'         => 'Departments Served',
					'type'          => 'taxonomy',
					'taxonomy'      => 'department',
					'field_type'    => 'multi_select',
					'save_terms'    => 0,
					'load_terms'    => 0,
					'return_format' => 'id',
				),
				array(
					'key'           => 'field_bwsfx_home_department',
					'name'          => 'home_department',
					'label'         => 'Home Department',
					'type'          => 'taxonomy',
					'taxonomy'      => 'department',
					'field_type'    => 'select',
					'save_terms'    => 0,
					'load_terms'    => 0,
					'return_format' => 'object',
				),
				array(
					'key'           => 'field_bwsfx_account_manager',
					'name'          => 'account_manager',
					'label'         => 'Account Manager',
					'type'          => 'user',
					'multiple'      => 0,
					'return_format' => 'id',
				),
				array(
					'key'           => 'field_bwsfx_account_manager_obj',
					'name'          => 'account_manager_obj',
					'label'         => 'Account Manager',
					'type'          => 'user',
					'multiple'      => 0,
					'return_format' => 'object',
				),
				// v69 (FW-203, §F29): the User field in its third return format, the ACF user
				// array, and a multiple one stored Other Author first.
				array(
					'key'           => 'field_bwsfx_account_manager_arr',
					'name'          => 'account_manager_arr',
					'label'         => 'Account Manager',
					'type'          => 'user',
					'multiple'      => 0,
					'return_format' => 'array',
				),
				array(
					'key'           => 'field_bwsfx_reviewers',
					'name'          => 'reviewers',
					'label'         => 'Reviewers',
					'type'          => 'user',
					'multiple'      => 1,
					'return_format' => 'id',
				),
					// v68 (FW-203, fold matrix §F28): a Credits repeater whose rows each hold a
					// Taxonomy sub-field, the reported case. One sub-field per return format,
					// because a row reads through the formatted value (an Object field hands
					// back a WP_Term where an ID field hands back the id).
					array(
						'key'        => 'field_bwsfx_credits',
						'name'       => 'credits',
						'label'      => 'Credits',
						'type'       => 'repeater',
						'sub_fields' => array(
							array(
								'key'   => 'field_bwsfx_credit_role',
								'name'  => 'credit_role',
								'label' => 'Role',
								'type'  => 'text',
							),
							array(
								'key'           => 'field_bwsfx_credit_dept',
								'name'          => 'credit_dept',
								'label'         => 'Department',
								'type'          => 'taxonomy',
								'taxonomy'      => 'department',
								'field_type'    => 'select',
								'save_terms'    => 0,
								'load_terms'    => 0,
								'return_format' => 'id',
							),
							array(
								'key'           => 'field_bwsfx_credit_dept_obj',
								'name'          => 'credit_dept_obj',
								'label'         => 'Department',
								'type'          => 'taxonomy',
								'taxonomy'      => 'department',
								'field_type'    => 'select',
								'save_terms'    => 0,
								'load_terms'    => 0,
								'return_format' => 'object',
							),
							// v69 (FW-203, §F29): a User sub-field, the reviewer of each credit.
							array(
								'key'           => 'field_bwsfx_credit_reviewer',
								'name'          => 'credit_reviewer',
								'label'         => 'Reviewer',
								'type'          => 'user',
								'multiple'      => 0,
								'return_format' => 'id',
							),
						),
					),
			),
			'location' => array(
				array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'page' ) ),
			),
		)
	);

	// --- Department Details (term meta on department) — term-hop value fields. ---
	acf_add_local_field_group(
		array(
			'key'      => 'group_bwsfx_department',
			'title'    => 'Department Details',
			'fields'   => array(
				$text( 'phone', 'Phone' ),
				array(
					'key'   => 'field_bwsfx_department_email',
					'name'  => 'email',
					'label' => 'Email',
					'type'  => 'email',
				),
				// content matrix CT4 / fold F9a.4 — the term-hop {{content use:key}}
				// read. Sparse on warehouse so the first-non-empty walk is visible.
				$text( 'blurb', 'Department Blurb' ),
				// First-usable matrix (§F15) — seeded ONLY on warehouse, the LAST
				// department term alphabetically, so a three-term walk meets two
				// empty reads before the value. The collapsing-tag headline shape.
				$text( 'charter', 'Department Charter' ),
				array(
					// datetime matrix D4 — srcTermIn list rows (valid on support/sales,
					// junk on warehouse per the manifest).
					'key'            => 'field_bwsfx_dept_event_date',
					'name'           => 'event_date',
					'label'          => 'Department Event Date',
					'type'           => 'date_picker',
					'return_format'  => 'F j, Y',
					'display_format' => 'F j, Y',
				),
				array(
					// FW-39 §F20 — a relationship step running OFF A PINNED TERM ROOT
					// (`term,<sales-id>;refs,dept_lead`). Every other term-hop field
					// above answers a chain STARTING from a post (`refs,...;terms,
					// department`); this is the one field in the blueprint that makes
					// the REVERSE hop (term → post) expressible off a term that is
					// itself a chain ROOT rather than a step's landing spot. Its
					// scalar-storage twin is `dept_liaison` below.
					'key'           => 'field_bwsfx_dept_lead',
					'name'          => 'dept_lead',
					'label'         => 'Department Lead',
					'type'          => 'relationship',
					'post_type'     => array( 'staff' ),
					'max'           => 1,
					'return_format' => 'id',
				),
				array(
					// v30 (#143) — the SCALAR-storage term → post reference: a single
					// `post_object` returning Post ID stores a bare id, which an
					// array-preserving term read alone drops (docs/gb-constraints.md
					// §GenerateBlocks_Meta_Handler::get_value() drops a SCALAR once
					// single_only is false). fold-test-matrix.md §F20 reads it.
					'key'           => 'field_bwsfx_dept_liaison',
					'name'          => 'dept_liaison',
					'label'         => 'Department Liaison',
					'type'          => 'post_object',
					'post_type'     => array( 'staff' ),
					'multiple'      => 0,
					'return_format' => 'id',
				),
				// v30 (#143) — the term image read, one field per ACF return format.
				// The format is a property of the FIELD; all three hold the same
				// attachment, so the rows reading them can differ only by the read.
				array(
					'key'           => 'field_bwsfx_dept_logo_array',
					'name'          => 'dept_logo_array',
					'label'         => 'Department Logo (array)',
					'type'          => 'image',
					'return_format' => 'array',
				),
				array(
					'key'           => 'field_bwsfx_dept_logo_url',
					'name'          => 'dept_logo_url',
					'label'         => 'Department Logo (URL)',
					'type'          => 'image',
					'return_format' => 'url',
				),
				array(
					'key'           => 'field_bwsfx_dept_logo_id',
					'name'          => 'dept_logo_id',
					'label'         => 'Department Logo (ID)',
					'type'          => 'image',
					'return_format' => 'id',
				),
				// v68 (FW-203, §F28) — a Taxonomy field HELD ON A TERM: the departments a
				// department partners with, so `term,<sales-id>;refs(terms),dept_partners`
				// lands on terms off a term root.
				array(
					'key'           => 'field_bwsfx_dept_partners',
					'name'          => 'dept_partners',
					'label'         => 'Partner Departments',
					'type'          => 'taxonomy',
					'taxonomy'      => 'department',
					'field_type'    => 'multi_select',
					'save_terms'    => 0,
					'load_terms'    => 0,
					'return_format' => 'id',
				),
			),
			'location' => array(
				array( array( 'param' => 'taxonomy', 'operator' => '==', 'value' => 'department' ) ),
			),
		)
	);
}

/**
 * A seeded post's id, looked up by slug — the resolution BOTH fixture roots share (#85).
 *
 * MEMOISES ONLY A HIT. A miss is deliberately re-looked-up on the next call, because the
 * one process where a miss is expected is the seeding run itself: schema.php loads from
 * the mu-plugin before seed.php creates the posts, so a cached `false` would leave the
 * root permanently unresolvable for the rest of that process and present as a silent
 * fall-through to the ambient entity — indistinguishable, in a rendered row, from the
 * root resolving wrongly.
 *
 * @param string $slug      Post slug.
 * @param string $post_type Post type.
 * @return int|false
 */
function bws_fixture_seeded_post_id( $slug, $post_type ) {
	static $cache = array();
	$ck = $post_type . ':' . $slug;
	if ( isset( $cache[ $ck ] ) ) {
		return $cache[ $ck ];
	}
	$post = get_page_by_path( $slug, OBJECT, $post_type );
	if ( ! $post instanceof WP_Post ) {
		// A CHILD page is not found by its bare slug (get_page_by_path wants the full
		// hierarchical path), and the parent-chain fixtures are children. Same explicit
		// status list the seeder's own lookup uses, for the same reason.
		$found = get_posts( array(
			'name'        => $slug,
			'post_type'   => $post_type,
			'post_status' => array( 'publish', 'draft', 'private', 'pending', 'future' ),
			'numberposts' => 1,
		) );
		$post  = $found ? $found[0] : null;
	}
	if ( ! $post instanceof WP_Post ) {
		return false;
	}
	$cache[ $ck ] = (int) $post->ID;
	return $cache[ $ck ];
}

/**
 * TERM twin of bws_fixture_seeded_post_id() (FW-39, §F20).
 *
 * A `term,<ID>` PIN is authored by ID, not by slug (D9) — the wire has no other way to
 * spell it — so the visible §F20 block needs the SEEDED term's real numeric id at build
 * time, not the fixture slug this file otherwise keys everything by. `get_term_by()`
 * rather than a hand-kept id: term ids are assigned by WP at creation and a fresh
 * install's `sales` term is not guaranteed to be any particular number.
 *
 * @param string $slug     Term slug (WP's, not the fixture manifest key).
 * @param string $taxonomy Taxonomy.
 * @return int|false
 */
function bws_fixture_seeded_term_id( $slug, $taxonomy ) {
	static $cache = array();
	$ck = $taxonomy . ':' . $slug;
	if ( isset( $cache[ $ck ] ) ) {
		return $cache[ $ck ];
	}
	$term = get_term_by( 'slug', $slug, $taxonomy );
	if ( ! $term ) {
		return false;
	}
	$cache[ $ck ] = (int) $term->term_id;
	return $cache[ $ck ];
}

/**
 * A seeded attachment's id, looked up by its fixture slug (`_bws_fixture_slug` meta).
 *
 * For a row that must NAME an attachment in its tag (a `fallback` is a Media Library id), which
 * no static string in blocks.php can do. Attachments are seeded before page and element content
 * is built, so the lookup resolves at build time; a miss returns 0, which renders no fallback on
 * either side of a pair and reads as "reseed" rather than as a broken row.
 *
 * @param string $slug Attachment fixture slug.
 * @return int
 */
function bws_fixture_seeded_attachment_id( $slug ) {
	$found = get_posts(
		array(
			'post_type'   => 'attachment',
			'post_status' => 'any',
			'numberposts' => 1,
			'meta_key'    => '_bws_fixture_slug',
			'meta_value'  => $slug,
			'fields'      => 'ids',
		)
	);
	return (int) ( $found[0] ?? 0 );
}

/**
 * The fixture chain-root SOURCE (class route) — registration callback (#85).
 *
 * Lazy require: BWS_Fixture_Root_Source extends a plugin class, so declaring it at file
 * load would fatal a site with the plugin deactivated. Inside this callback the parent is
 * guaranteed — the action only fires from SourceRegistry::init().
 */
function bws_fixture_core_structures_register_source() {
	if ( ! class_exists( 'BWS\DynamicTags\SourceRegistry' ) || ! class_exists( 'BWS\DynamicTags\AbstractSource' ) ) {
		return;
	}
	require_once __DIR__ . '/fixture-source.php';
	\BWS\DynamicTags\SourceRegistry::register_source( new BWS_Fixture_Root_Source() );
}

/**
 * The fixture chain-root declared through the FILTER route (#85).
 *
 * The cheap case the filter exists for: an entity and nothing else, no source class. Its
 * target is the seeded `sample-event` post — a DIFFERENT entity from the class route's,
 * so a row reading through the wrong one shows the wrong value rather than the same one.
 *
 * Resolves by slug like its sibling: deterministic, never request state.
 *
 * @param array $roots Declared root specs, keyed by source key.
 * @return array
 */
function bws_fixture_core_structures_chain_roots( $roots ) {
	$roots['fixture_alt'] = array(
		'label'   => 'Fixture Root (filter)',
		'context' => 'post',
		'resolve' => static function ( $options, $instance ) {
			return bws_fixture_seeded_post_id( 'sample-event', 'post' );
		},
	);

	// A SCOPE-BOUND root — the #76 category-2 fixture, and the only one of the three
	// that ever answers nothing. It resolves on `/matrix-fixture-roots/` and refuses
	// everywhere else, which is the measured real-wire shape: a View-scoped source on a
	// page outside its View. The refusal is what the fold matrix §F11 rows read.
	//
	// SCOPED BY QUERIED OBJECT, not by request state, so a `render-tag --url=` sweep and
	// a browsed page agree — the same rule its two siblings follow and for the same
	// reason. It must resolve SOMEWHERE, or "refuses off its scope" is indistinguishable
	// from "is broken", and the positive row is what tells them apart.
	$roots['fixture_scoped'] = array(
		'label'   => 'Fixture Root (scoped)',
		'context' => 'post',
		'resolve' => static function ( $options, $instance ) {
			$queried = function_exists( 'get_queried_object' ) ? get_queried_object() : null;
			if ( ! ( $queried instanceof WP_Post ) || 'matrix-fixture-roots' !== $queried->post_name ) {
				return false;
			}
			// The target slug is the class route's, taken from it rather than retyped —
			// two roots pointing at "the same" entity by two literals is how a fixture
			// starts asserting an equivalence it no longer has. Required here because
			// this filter can fire before the source-registration callback has.
			require_once __DIR__ . '/fixture-source.php';
			return bws_fixture_seeded_post_id( BWS_Fixture_Root_Source::TARGET_SLUG, 'staff' );
		},
	);
	return $roots;
}

/**
 * The fixture family's MIGRATION entries — `fixture_text` → `{{text src:fixture|…}}` (#86).
 *
 * ENTRIES ONLY. No `fixture_*` tag family is minted, because the converter matches STORED
 * STRINGS and never needed the old tag registered (the constructor that minted modifier
 * families, `register_modifier()`, is deleted). That is what makes this the rehearsal worth
 * having — it is the POST-removal world, the one that has to keep working once a prefix
 * owner retires a family.
 *
 * The prefix and its root key are the SAME string, exactly as the real external family's
 * were: `{{fixture_text key:role}}` must become `{{text src:fixture|key:role}}`. The
 * pre-conversion wire is hand-seeded into blocks.php (the FR3 rows) and a reseed puts it
 * back, so verify-migration.php is repeatable rather than one-shot.
 *
 * KNOWN COST of the entries-only shape, accepted at FW-129's grilling: seeded `fixture_*`
 * wire renders LITERALLY, so the pre/post byte-identity comparison is gone. What the
 * corpus still measures is the converter's own three properties (report, run, reach) plus
 * the migrated wire rendering — see verify-migration.php.
 *
 * Registers at init:21, one call. Only `text` is listed, the one shape the seeded pages
 * store. See the generator's docblock.
 */
function bws_fixture_core_structures_register_migrations() {
	if ( function_exists( 'bws_register_modifier_root_migrations' ) ) {
		bws_register_modifier_root_migrations( 'fixture', 'fixture', array( 'text' ), array( 'since' => '1.17.0', 'lifecycle' => 'retired' ) );
	}
}

/**
 * A recognizable string on GP's `generate_404_title` filter, so the C5 row can
 * assert the 404 BORROW's override path (#19 / FW-9). A borrow with nothing
 * registered on the filter is indistinguishable from no borrow at all — both
 * return the default — so a green default row proves nothing about the
 * mechanism; this callback is what makes the override arm measurable. The
 * DEFAULT arm is measured on the text filter, which deliberately has NO
 * fixture callback (context-test-matrix.md C5/C16 own the pairing).
 *
 * @param string $title GP's default 404 title.
 * @return string
 */
function bws_fixture_core_structures_404_title( $title ) {
	return 'Fixture 404 Title (filter)';
}

/**
 * Slugs of the manifest's own posts, optionally of one post type.
 *
 * @param string $type Post type, or '' for every type.
 * @return string[] Slugs; a never-matching placeholder when there are none, so a query narrowed by
 *                  the result matches nothing rather than falling back to everything.
 */
function bws_fixture_core_structures_manifest_slugs( $type = '' ) {
	$manifest = require __DIR__ . '/manifest.php';
	$names    = array();
	foreach ( ( $manifest['posts'] ?? array() ) as $def ) {
		if ( ( '' === $type || ( $def['post_type'] ?? '' ) === $type ) && ! empty( $def['post_name'] ) ) {
			$names[] = $def['post_name'];
		}
	}
	return $names ? $names : array( '__bwsfx_none__' );
}

/**
 * Narrow a main-query LISTING (post-type archive, latest-posts home, taxonomy archive) to the
 * posts this blueprint seeded, when the request asks.
 *
 * Such a page lists every post the visitor may see, so a post another fixture set adds moves the
 * first article and the page count of its snapshot while nothing of ours changed. `?bwsfx_scope=core`
 * restricts the main query to the manifest's own posts by slug: of the archive's type, of type
 * `post` on the home, of any type on a taxonomy archive (other sets assign their posts to our
 * terms). Removed from the query rather than normalized out of the snapshot, as the WooCommerce
 * related-products block is: the list stays rendered and stays covered, and only the population is
 * pinned. Fixture site only; the plugin never ships this.
 *
 * @param WP_Query $query Query under construction.
 */
function bws_fixture_core_structures_scope_archive( $query ) {
	if ( is_admin() || ! $query->is_main_query() ) {
		return;
	}
	if ( ! isset( $_GET['bwsfx_scope'] ) || 'core' !== $_GET['bwsfx_scope'] ) { // phpcs:ignore WordPress.Security.NonceVerification
		return;
	}
	if ( $query->is_post_type_archive() ) {
		$type = $query->get( 'post_type' );
		if ( ! is_string( $type ) || '' === $type ) {
			return;
		}
	} elseif ( $query->is_home() ) {
		$type = 'post';
	} elseif ( $query->is_tax() ) {
		$type = '';
	} else {
		return;
	}
	$query->set( 'post_name__in', bws_fixture_core_structures_manifest_slugs( $type ) );
}

/**
 * Narrow the Latest Posts block (the sidebar "Recent Posts" widget) to the blueprint's own posts.
 *
 * The widget sits on every page and lists the newest posts of the whole site, so another fixture
 * set's posts moved all of the snapshots at once. It is a core/latest-posts BLOCK inside a
 * widget_block instance, not a classic widget, so `widget_posts_args` never runs; the block
 * queries through get_posts() with filters on. The page is not the scope here, the WIDGET is:
 * this pair is hooked only while a block widget's content renders (the window opened and closed
 * by the two functions below), and the narrowing only for the duration of a Latest Posts block
 * inside it. A Latest Posts block in a page's own content, another blueprint's included, lists
 * the whole site as it would without us; no other secondary query is touched.
 *
 * The widget is site chrome, so it is narrowed on EVERY page of the site while this mu-plugin
 * loads, other blueprints' pages included; that keeps the list stable there too, and is intended.
 * Fixture site only; the plugin never ships this.
 *
 * @param array $pre   Pre-render short-circuit (passed through).
 * @param array $block Parsed block.
 * @return mixed
 */
function bws_fixture_core_structures_recent_posts_begin( $pre, $block ) {
	if ( 'core/latest-posts' === ( $block['blockName'] ?? '' ) ) {
		add_action( 'pre_get_posts', 'bws_fixture_core_structures_scope_recent_posts' );
	}
	return $pre;
}

/**
 * Unhook the Latest Posts narrowing once the block has rendered.
 *
 * @param string $content Rendered block.
 * @param array  $block   Parsed block.
 * @return string
 */
function bws_fixture_core_structures_recent_posts_end( $content, $block ) {
	if ( 'core/latest-posts' === ( $block['blockName'] ?? '' ) ) {
		remove_action( 'pre_get_posts', 'bws_fixture_core_structures_scope_recent_posts' );
	}
	return $content;
}

/**
 * Open the block-widget window: hook the Latest Posts pair just before core's `do_blocks` (9) runs
 * on a block widget's content.
 *
 * @param string $content Widget content (passed through).
 * @return string
 */
function bws_fixture_core_structures_widget_open( $content ) {
	add_filter( 'pre_render_block', 'bws_fixture_core_structures_recent_posts_begin', 10, 2 );
	add_filter( 'render_block', 'bws_fixture_core_structures_recent_posts_end', 10, 2 );
	return $content;
}

/**
 * Close the block-widget window once `do_blocks` has rendered the widget's content.
 *
 * @param string $content Rendered widget content.
 * @return string
 */
function bws_fixture_core_structures_widget_close( $content ) {
	remove_filter( 'pre_render_block', 'bws_fixture_core_structures_recent_posts_begin', 10 );
	remove_filter( 'render_block', 'bws_fixture_core_structures_recent_posts_end', 10 );
	return $content;
}

/**
 * The narrowing itself, live only between the begin/end pair above.
 *
 * @param WP_Query $query Query under construction.
 */
function bws_fixture_core_structures_scope_recent_posts( $query ) {
	$query->set( 'post_name__in', bws_fixture_core_structures_manifest_slugs( 'post' ) );
}

/**
 * Narrow previous/next post navigation on the blueprint's own post singles to its own posts.
 *
 * The link under `post-home-lead` names the neighboring post of the whole site, so another fixture
 * set's post moved the page. The page is the scope (no query string), as on /matrix-products/:
 * the narrowing applies only while the current single is one of the manifest's `post` entries.
 * Wired to both `get_previous_post_where` and `get_next_post_where`. Fixture site only; the
 * plugin never ships this.
 *
 * @param string $where Adjacent-post WHERE clause under construction.
 * @return string
 */
function bws_fixture_core_structures_scope_adjacent_post( $where ) {
	global $wpdb;
	$current = is_singular( 'post' ) ? get_queried_object() : null;
	$names   = bws_fixture_core_structures_manifest_slugs( 'post' );
	if ( ! $current || ! in_array( $current->post_name, $names, true ) ) {
		return $where;
	}
	return $where . ' AND p.post_name IN (' . implode( ',', array_map( array( $wpdb, 'prepare' ), array_fill( 0, count( $names ), '%s' ), $names ) ) . ')';
}

/**
 * Narrow the product loops on /matrix-products/ to the products this blueprint seeded.
 *
 * Same reason as the archive above (the site is shared, so another fixture set's products enter
 * the loop and move the page off its snapshot), but a loop is a SECONDARY query on an ordinary
 * page, so there is no query string to ask with: the page itself is the scope. Both loops on it
 * (the extension's Product Query, which runs wc_get_products() over WP_Query, and the plain
 * WP_Query beside it) pass through here. Matched by slug against the manifest's `products`.
 * Fixture site only; the plugin never ships this.
 *
 * @param WP_Query $query Query under construction.
 */
function bws_fixture_core_structures_scope_product_loops( $query ) {
	if ( is_admin() || $query->is_main_query() || ! is_page( 'matrix-products' ) ) {
		return;
	}
	if ( ! in_array( 'product', (array) $query->get( 'post_type' ), true ) ) {
		return;
	}
	$manifest = require __DIR__ . '/manifest.php';
	$names    = array();
	foreach ( ( $manifest['products'] ?? array() ) as $def ) {
		if ( ! empty( $def['slug'] ) ) {
			$names[] = $def['slug'];
		}
	}
	$query->set( 'post_name__in', $names ? $names : array( '__bwsfx_none__' ) );
}

/**
 * Report the blueprint's own post count on each term of /matrix-loops/'s term loops.
 *
 * `{{term_count}}` (QL3.2) prints the `count` GB Query Enhancements copies off the WP_Term, which
 * is the stored term count: it includes every post any fixture set assigned to the term, so a
 * post another set adds to Sales moved the page. No query filter reaches a count WordPress keeps
 * on the term, so the term objects GB Query Enhancements hands its Term Query loop are rewritten
 * instead (its `gb_query_enhancements_term_query_data` filter; core's `get_terms` filter runs in
 * get_terms(), which that plugin does not call): `count` becomes the number of the manifest's
 * published posts (by slug, in the taxonomy's own post types) holding the term, which is what the
 * stored count would read with no other set present. Live only on that page. Fixture site only;
 * the plugin never ships this.
 *
 * @param array $query_data The Term Query loop's data (`data` holds the WP_Term objects).
 * @return array
 */
function bws_fixture_core_structures_scope_term_counts( $query_data ) {
	if ( is_admin() || ! is_page( 'matrix-loops' ) || ! is_array( $query_data['data'] ?? null ) ) {
		return $query_data;
	}
	$terms = $query_data['data'];
	foreach ( $terms as $i => $term ) {
		if ( ! $term instanceof WP_Term || ! taxonomy_exists( $term->taxonomy ) ) {
			continue;
		}
		$own = new WP_Query(
			array(
				'post_type'      => get_taxonomy( $term->taxonomy )->object_type,
				'post_status'    => 'publish',
				'post_name__in'  => bws_fixture_core_structures_manifest_slugs(),
				'tax_query'      => array(
					array(
						'taxonomy'         => $term->taxonomy,
						'terms'            => $term->term_id,
						'include_children' => false,
					),
				),
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'no_found_rows'  => true,
			)
		);
		$term        = clone $term;
		$term->count = count( $own->posts );
		$terms[ $i ] = $term;
	}
	$query_data['data'] = $terms;
	return $query_data;
}

// Runtime path (mu-plugin loader stub): hook normally.
if ( function_exists( 'add_action' ) && ! defined( 'BWS_FIXTURE_SEEDING' ) ) {
	add_action( 'pre_get_posts', 'bws_fixture_core_structures_scope_archive' );
	add_action( 'pre_get_posts', 'bws_fixture_core_structures_scope_product_loops' );
	add_filter( 'gb_query_enhancements_term_query_data', 'bws_fixture_core_structures_scope_term_counts' );
	add_filter( 'get_previous_post_where', 'bws_fixture_core_structures_scope_adjacent_post' );
	add_filter( 'get_next_post_where', 'bws_fixture_core_structures_scope_adjacent_post' );
	add_filter( 'widget_block_content', 'bws_fixture_core_structures_widget_open', 8 );
	add_filter( 'widget_block_content', 'bws_fixture_core_structures_widget_close', 10 );
	add_action( 'init', 'bws_fixture_core_structures_register_types', 5 );
	add_action( 'init', 'bws_fixture_core_structures_register_meta', 5 );
	add_action( 'acf/init', 'bws_fixture_core_structures_register_acf', 5 );

	// The external-source contract's in-repo corpus (#85). Both routes plus the migration
	// entries the converter rehearses against; the seeded rows live on
	// /matrix-fixture-roots/ (blocks.php) and the entities they read in manifest.php.
	//
	// Registered from the mu-plugin at FILE LOAD, which is what puts the listener in
	// place before the source registry fires at plugins_loaded:20.
	add_action( 'bws_dynamic_tags_register_sources', 'bws_fixture_core_structures_register_source' );
	add_filter( 'bws_dynamic_tags_chain_roots', 'bws_fixture_core_structures_chain_roots' );
	add_action( 'init', 'bws_fixture_core_structures_register_migrations', 21 );

	// The 404-borrow override arm (C5). Title only — the text filter stays bare so
	// C16 measures the default arm of the same borrow.
	add_filter( 'generate_404_title', 'bws_fixture_core_structures_404_title' );

	// WooCommerce's RELATED PRODUCTS block, off on the fixture site (v22). It is
	// nondeterministic by design — the data store orders by RAND() and WooCommerce
	// shuffles the result again — so the §C-PROD product single reordered its own
	// related list between two consecutive captures and could never hold a baseline.
	// REMOVED rather than normalized away, because a normalization rule would be
	// teaching the instrument to stop looking at a REGION, where this is one block of
	// another vendor's chrome that has nothing to do with the rows on the page. The
	// product loops that ARE the subject (QLP1/QLP2, /matrix-products/) run their own
	// queries and are untouched by this.
	//
	// ON `init`, NOT AT FILE LOAD, and the difference is the whole behavior: an
	// mu-plugin runs before WooCommerce has added the action, so a bare remove_action()
	// here removes nothing and does it silently. That spelling shipped first and passed
	// one snapshot run by coincidence, the related list having happened to come back in
	// the captured order.
	add_action( 'init', 'bws_fixture_core_structures_woo_chrome', 5 );
}

/**
 * Fixture-site WooCommerce chrome adjustments. See the registration site for why.
 */
function bws_fixture_core_structures_woo_chrome() {
	remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_related_products', 20 );
}
