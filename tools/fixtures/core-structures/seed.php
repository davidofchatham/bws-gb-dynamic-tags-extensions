<?php
/**
 * core-structures blueprint — seed applier.
 *
 * Idempotent: reads manifest.php, upserts by fixture slug. Safe to re-run;
 * page content is regenerated from blocks.php every run.
 *
 * Run (from the wp-litespeed env; path shown is the container mount):
 *   bin/wp.sh <site> eval-file <mounted-repo>/tools/fixtures/core-structures/seed.php
 *
 * First job: installs a mu-plugin loader stub whose include path is computed
 * from THIS file's location at seed time (nothing environment-specific is
 * committed) — so schema survives snapshot restore and stays git-editable.
 *
 * Requires ACF (Pro) active for field groups + values; degrades to plain
 * post meta writes for scalar fields if ACF is absent.
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	echo "Run via wp-cli eval-file.\n";
	exit( 1 );
}

define( 'BWS_FIXTURE_SEEDING', true );

require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/blocks.php';

$manifest = require __DIR__ . '/manifest.php';
$log      = function ( $msg ) {
	WP_CLI::log( '[core-structures] ' . $msg );
};

// ---------------------------------------------------------------------------
// 0. Administrator context (#99).
// ---------------------------------------------------------------------------
// Capability-gated listeners (GB Pro's pattern cache among them) do not fire without one,
// so a capability-less seed produces fixture state that silently differs from the shipped
// path. Rationale, measurements and the deliberate exclusion of replay-tags.php all live in
// the helper, beside the rule, rather than in three copies here.
require_once __DIR__ . '/lib-admin-context.php';
bws_fixture_assume_administrator( $log );

// ---------------------------------------------------------------------------
// 1. Mu-plugin loader stub (path computed at seed time, not committed).
// ---------------------------------------------------------------------------
$mu_dir = defined( 'WPMU_PLUGIN_DIR' ) ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins';
if ( ! is_dir( $mu_dir ) ) {
	mkdir( $mu_dir, 0755, true );
}
$schema_path = __DIR__ . '/schema.php';
$stub        = "<?php\n// Auto-installed by core-structures seed.php — includes the blueprint schema off the plugin mount.\n"
	. "if ( file_exists( '" . addslashes( $schema_path ) . "' ) ) {\n"
	. "\trequire_once '" . addslashes( $schema_path ) . "';\n"
	. "}\n";
file_put_contents( $mu_dir . '/bws-fixture-core-structures.php', $stub );
$log( 'mu-plugin loader stub installed → ' . $mu_dir . '/bws-fixture-core-structures.php' );

// ---------------------------------------------------------------------------
// 2. Register schema NOW (init/acf hooks already fired in this CLI run).
// ---------------------------------------------------------------------------
bws_fixture_core_structures_register_types();
bws_fixture_core_structures_register_meta();
bws_fixture_core_structures_register_acf();
$have_acf = function_exists( 'update_field' );
$log( 'schema registered (ACF ' . ( $have_acf ? 'present' : 'ABSENT — scalar fallback' ) . ')' );

// Field name → ACF field key (per write context; see schema.php).
$field_keys = array(
	'post'   => array(
		'main_line'        => 'field_bwsfx_main_line',
		'booking_line'     => 'field_bwsfx_booking_line',
		'after_hours_line' => 'field_bwsfx_after_hours_line',
		'sms_number'       => 'field_bwsfx_sms_number',
		'intl_desk'        => 'field_bwsfx_intl_desk',
		'us_toll_free'     => 'field_bwsfx_us_toll_free',
		'intl_exchange'    => 'field_bwsfx_intl_exchange',
		'uk_mobile'        => 'field_bwsfx_uk_mobile',
		'support_tollfree' => 'field_bwsfx_support_tollfree',
		'sales_tollfree'   => 'field_bwsfx_sales_tollfree',
		'fax_tollfree'     => 'field_bwsfx_fax_tollfree',
		'intl_support'     => 'field_bwsfx_intl_support',
		'flat_tollfree'    => 'field_bwsfx_flat_tollfree',
		'flat_local'       => 'field_bwsfx_flat_local',
		'front_desk_ext'   => 'field_bwsfx_front_desk_ext',
		'unused_line'      => 'field_bwsfx_unused_line',
		'short_code'       => 'field_bwsfx_short_code',
		'hacked_line'      => 'field_bwsfx_hacked_line',
		'related_staff'    => 'field_bwsfx_related_staff',
		// Same targets in ACF's OTHER return format — the ref hop's object arms
		// (matrix RF1/RF2). lead_staff_obj is post_object, hence singular.
		'related_staff_obj' => 'field_bwsfx_related_staff_obj',
		'lead_staff_obj'    => 'field_bwsfx_lead_staff_obj',
		// The SECOND-DEGREE link (#55) — staff→staff, so a chain can hop twice.
		'reports_to'        => 'field_bwsfx_reports_to',
		// SOURCE GATE corpus (v13, ADR 0007) — see schema.php for why both return ids.
		'gate_staff'        => 'field_bwsfx_gate_staff',
		'via_draft'         => 'field_bwsfx_via_draft',
		// join matrix (manifest v2) — person-name / role / height fields.
		'name_honorific'      => 'field_bwsfx_name_honorific',
		'name_first'          => 'field_bwsfx_name_first',
		'name_middle_initial' => 'field_bwsfx_name_middle_initial',
		'name_last'           => 'field_bwsfx_name_last',
		'name_generation'     => 'field_bwsfx_name_generation',
		'name_credential'     => 'field_bwsfx_name_credential',
		'name_service'        => 'field_bwsfx_name_service',
		'role'                => 'field_bwsfx_role',
		'height_ft'           => 'field_bwsfx_height_ft',
		'height_in'           => 'field_bwsfx_height_in',
		'height_in_blank'     => 'field_bwsfx_height_in_blank',
		'height_in_zero'      => 'field_bwsfx_height_in_zero',
		'event_date'       => 'field_bwsfx_event_date',
		'Event_Date'       => 'field_bwsfx_event_date_cased',
		// datetime matrix (manifest v3) — Event Schedule group (page + staff).
		'event_datetime'     => 'field_bwsfx_event_datetime',
		'event_end_datetime' => 'field_bwsfx_event_end_datetime',
		'event_time'         => 'field_bwsfx_event_time',
		'event_end_time'     => 'field_bwsfx_event_end_time',
		'event_start_date'   => 'field_bwsfx_event_start_date',
		'event_end_date'     => 'field_bwsfx_event_end_date',
		'event_midnight'     => 'field_bwsfx_event_midnight',
		'event_thisyear'     => 'field_bwsfx_event_thisyear',
		'event_date_dmy'     => 'field_bwsfx_event_date_dmy',
		'event_day'          => 'field_bwsfx_event_day',
		'event_timestamp'    => 'field_bwsfx_event_timestamp',
		'venue_city'       => 'field_bwsfx_venue_city',
		'subtitle'         => 'field_bwsfx_subtitle',
		'escape_probe'     => 'field_bwsfx_escape_probe',
		'team_members'     => 'field_bwsfx_team_members',
		// The NESTED repeater (manifest v26). Only the OUTER field is keyed here:
		// update_field() writes a nested repeater from the same array-of-rows the
		// manifest spells, reading the inner field's key off the parent's sub_fields.
		'duty_roster'      => 'field_bwsfx_duty_roster',
		'duty_log'         => 'field_bwsfx_duty_log',
		'duty_cover'       => 'field_bwsfx_duty_cover', // v67: a repeater inside a group (§LR8).
		'feature_list'     => 'field_bwsfx_feature_list',
		// FW-52 image editor rows.
		'feature_image'    => 'field_bwsfx_feature_image',
		// Linked Records (v61, #184): term and user ids, resolved from fixture keys below.
		'departments_served'  => 'field_bwsfx_departments_served',
		'home_department'     => 'field_bwsfx_home_department',
		'account_manager'     => 'field_bwsfx_account_manager',
		'account_manager_obj' => 'field_bwsfx_account_manager_obj',
		'credits'             => 'field_bwsfx_credits', // v68 (§F28): a repeater of Taxonomy sub-fields.
		'account_manager_arr' => 'field_bwsfx_account_manager_arr', // v69 (§F29): a User field, ACF user array format.
		'reviewers'           => 'field_bwsfx_reviewers',           // v69 (§F29): a multiple User field.
	),
	'option' => array(
		'org_phone'                  => 'field_bwsfx_org_phone',
		'organization_phone_display' => 'field_bwsfx_organization_phone_display',
		'organization_email'         => 'field_bwsfx_organization_email',
		'organization_address'       => 'field_bwsfx_organization_address',
		'organization_founded'       => 'field_bwsfx_organization_founded',
		'organization_social'        => 'field_bwsfx_organization_social',
		'org_party_datetime'         => 'field_bwsfx_org_party_datetime',
		'org_holidays'               => 'field_bwsfx_org_holidays', // v56 option repeater (§LR).
		'org_home_dept'              => 'field_bwsfx_org_home_dept', // v68 Taxonomy field on the options page (§F28).
		'org_logo_array'             => 'field_bwsfx_org_logo_array', // v70 option image corpus (#193).
		'org_logo_url'               => 'field_bwsfx_org_logo_url',
		'org_logo_id'                => 'field_bwsfx_org_logo_id',
	),
	'term'   => array(
		'phone'      => 'field_bwsfx_phone',
		'email'      => 'field_bwsfx_department_email',
		'event_date' => 'field_bwsfx_dept_event_date',
		'charter'    => 'field_bwsfx_charter',   // v12 first-usable corpus (§F15).
		'dept_lead'  => 'field_bwsfx_dept_lead', // v20 pinned-root chain step (§F20).
		'dept_liaison'    => 'field_bwsfx_dept_liaison',    // v30 scalar term ref (#143).
		'dept_logo_array' => 'field_bwsfx_dept_logo_array', // v30 term image corpus (#143).
		'dept_logo_url'   => 'field_bwsfx_dept_logo_url',
		'dept_logo_id'    => 'field_bwsfx_dept_logo_id',
		'dept_partners'   => 'field_bwsfx_dept_partners',    // v68 Taxonomy field on a term (§F28).
	),
	'user'   => array(
		'author_photo_array' => 'field_bwsfx_author_photo_array', // v29 author image corpus (#144).
		'author_photo_url'   => 'field_bwsfx_author_photo_url',
		'author_photo_id'    => 'field_bwsfx_author_photo_id',
		'author_home_dept'   => 'field_bwsfx_author_home_dept', // v68 Taxonomy field on a user (§F28).
	),
);

// Manifest value tokens. {CURRENT_YEAR} → the seed-time year (keeps the
// showCurrentYear fixture in the current year on every reseed; manifest stays
// pure data). Applied to every string field value below.
$resolve_tokens = function ( $value ) {
	if ( is_string( $value ) && false !== strpos( $value, '{CURRENT_YEAR}' ) ) {
		return str_replace( '{CURRENT_YEAR}', wp_date( 'Y' ), $value );
	}
	return $value;
};
// contact_email has two homes (M3.3) — pick by post type at write time.
$contact_email_keys = array(
	'staff' => 'field_bwsfx_staff_contact_email',
	'page'  => 'field_bwsfx_staff_contact_email',
	'post'  => 'field_bwsfx_event_contact_email',
);

// ---------------------------------------------------------------------------
// 3. Terms.
// ---------------------------------------------------------------------------
$term_ids = array();
foreach ( $manifest['terms'] as $slug => $def ) {
	$term_args = array( 'slug' => $def['slug'] );
	// `parent` is a fixture term key, resolved from this loop's own earlier iterations, so the
	// manifest lists a parent before its children. Absent = top level (WP's default).
	if ( isset( $def['parent'], $term_ids[ $def['parent'] ] ) ) {
		$term_args['parent'] = $term_ids[ $def['parent'] ];
	} elseif ( isset( $def['parent'] ) ) {
		WP_CLI::warning( "term {$slug}: parent '{$def['parent']}' is not seeded yet (list a parent before its children); seeding at top level" );
	}
	if ( isset( $def['description'] ) ) {
		$term_args['description'] = $def['description'];
	}
	$existing = get_term_by( 'slug', $def['slug'], $def['taxonomy'] );
	if ( $existing ) {
		$term_ids[ $slug ] = (int) $existing->term_id;
		// Upsert description on re-seed (wp_insert_term only sets it on create).
		if ( isset( $def['description'] ) ) {
			wp_update_term( (int) $existing->term_id, $def['taxonomy'], array( 'description' => $def['description'] ) );
		}
		if ( isset( $term_args['parent'] ) ) {
			wp_update_term( (int) $existing->term_id, $def['taxonomy'], array( 'parent' => $term_args['parent'] ) );
		}
	} else {
		$res = wp_insert_term( $def['name'], $def['taxonomy'], $term_args );
		if ( is_wp_error( $res ) ) {
			WP_CLI::warning( "term {$slug}: " . $res->get_error_message() );
			continue;
		}
		$term_ids[ $slug ] = (int) $res['term_id'];
	}
}
$log( 'terms: ' . count( $term_ids ) . ' upserted' );

// ---------------------------------------------------------------------------
// 3b. Users (author-archive context fixture — C3/C13).
// ---------------------------------------------------------------------------
$user_ids = array();
foreach ( ( $manifest['users'] ?? array() ) as $slug => $def ) {
	// `description` is OPTIONAL and is OMITTED when the manifest does not carry one, rather
	// than passed as an empty string. Only `author-fixture` declares a bio (it is the payload
	// the author-archive {{content}} analog reads); `author-other` exists to be a logged-in
	// non-owner and declares none. Passing the key through unset read it as null and WROTE
	// that, so every reseed cleared whatever was there — the opposite of the additive posture
	// this seeder documents, and it emitted an undefined-key warning on the way.
	$user_args = array(
		'display_name' => $def['display_name'],
		'user_email'   => $def['user_email'],
		'role'         => $def['role'],
	);

	if ( isset( $def['description'] ) ) {
		$user_args['description'] = $def['description'];
	}

	$existing = get_user_by( 'login', $def['user_login'] );
	if ( $existing ) {
		$user_args['ID'] = (int) $existing->ID;
		$uid             = (int) $existing->ID;
		wp_update_user( $user_args );
	} else {
		$user_args['user_login']    = $def['user_login'];
		$user_args['user_nicename'] = $def['user_nicename'];
		$user_args['user_pass']     = wp_generate_password( 24 );
		$uid                        = wp_insert_user( $user_args );
	}
	if ( ! is_wp_error( $uid ) ) {
		$user_ids[ $slug ] = (int) $uid;
	}
}
$log( 'users: ' . count( $user_ids ) . ' upserted' );

foreach ( $manifest['term_fields'] as $slug => $fields ) {
	if ( ! isset( $term_ids[ $slug ] ) ) {
		continue;
	}
	$tid = $term_ids[ $slug ];
	foreach ( $fields as $name => $value ) {
		$value = $resolve_tokens( $value );
		// A Taxonomy field's fixture term keys → their seeded term ids (v68, §F28).
		if ( 'dept_partners' === $name ) {
			$value = array_map( function ( $ref ) use ( $term_ids ) { return $term_ids[ $ref ] ?? 0; }, (array) $value );
		}
		if ( $have_acf && isset( $field_keys['term'][ $name ] ) ) {
			update_field( $field_keys['term'][ $name ], $value, 'term_' . $tid );
		} else {
			update_term_meta( $tid, $name, $value );
		}
	}
}
$log( 'term fields applied' );

// ---------------------------------------------------------------------------
// 3b. Media attachments (FW-52 image editor rows).
//
// Generates a small deterministic PNG in the uploads dir and registers it as an
// attachment. Idempotent: an existing attachment carrying the same
// `_bws_fixture_slug` meta is reused (its metadata refreshed), so reseeding never
// piles up duplicates. Needs wp_generate_attachment_metadata (admin media stack).
//
// EACH ATTACHMENT HAS A PINNED ID (manifest `id`): `as:id` rows print it as page text and
// assert WHICH attachment came back, so the page snapshots cannot mask it.
// ---------------------------------------------------------------------------
$attachment_ids = array();
if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
	require_once ABSPATH . 'wp-admin/includes/image.php';
}
foreach ( ( $manifest['attachments'] ?? array() ) as $slug => $def ) {
	// Reuse by fixture-slug meta.
	$existing = get_posts( array(
		'post_type'   => 'attachment',
		'post_status' => 'any',
		'numberposts' => 1,
		'meta_key'    => '_bws_fixture_slug',
		'meta_value'  => $slug,
		'fields'      => 'ids',
	) );

	// An attachment seeded under another id is replaced. Deleted BEFORE the PNG is written,
	// because the delete removes the file and the new one can take the same path.
	$pinned_id = (int) $def['id'];
	if ( $existing && (int) $existing[0] !== $pinned_id ) {
		wp_delete_attachment( $existing[0], true );
		$existing = array();
	}

	// A DB seeded before v58 auto-numbered its posts into this pinned id. A holder this manifest
	// owns (a fixture post by type and name, or one carrying the slug meta) is deleted here and
	// re-created by section 4; any other holder is left for the guard below to stop on.
	$holder = get_post( $pinned_id );
	if ( $holder && 'attachment' !== $holder->post_type ) {
		$owned = (bool) get_post_meta( $pinned_id, '_bws_fixture_slug', true );
		foreach ( $manifest['posts'] as $post_def ) {
			$owned = $owned || ( $post_def['post_type'] === $holder->post_type && $post_def['post_name'] === $holder->post_name );
		}
		if ( $owned ) {
			wp_delete_post( $pinned_id, true );
		}
	}

	// Build a deterministic solid-color PNG (GD) or fall back to a 1x1 PNG.
	$hex   = ltrim( (string) ( $def['color'] ?? '4a90d9' ), '#' );
	$r     = hexdec( substr( $hex, 0, 2 ) );
	$g     = hexdec( substr( $hex, 2, 2 ) );
	$b     = hexdec( substr( $hex, 4, 2 ) );
	$png   = '';
	if ( ! empty( $def['mime'] ) ) {
		// A NON-IMAGE attachment (v58, FW-197): a few bytes under its own mime type. No image
		// metadata is generated for it below, so what it renders is only what its own
		// `thumbnail` gives.
		$png = (string) ( $def['bytes'] ?? 'fixture' );
	} elseif ( function_exists( 'imagecreatetruecolor' ) ) {
		$img = imagecreatetruecolor( 320, 200 );
		imagefill( $img, 0, 0, imagecolorallocate( $img, $r, $g, $b ) );
		ob_start();
		imagepng( $img );
		$png = ob_get_clean();
		imagedestroy( $img );
	} else {
		// Minimal 1x1 opaque PNG (base64). Size variants won't generate, but the
		// attachment + as:url/alt/id/caption reads still work.
		$png = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+M8AAAMBAQDJ/pLvAAAAAElFTkSuQmCC' );
	}

	// A reused attachment keeps its own file: today's uploads folder would point the metadata
	// at a second file while `_wp_attached_file` keeps the first month's.
	$filepath = $existing ? (string) get_attached_file( $existing[0] ) : '';
	if ( '' === $filepath ) {
		$uploads  = wp_upload_dir();
		$filename = sanitize_file_name( $def['filename'] ?? ( $slug . '.png' ) );
		$filepath = trailingslashit( $uploads['path'] ) . $filename;
	}
	wp_mkdir_p( dirname( $filepath ) );
	// Unchecked, a failed write still seeds to exit 0 with the image's metadata broken.
	if ( false === file_put_contents( $filepath, $png ) ) {
		WP_CLI::error( "attachment {$slug}: cannot write {$filepath}" );
	}

	$attach_args = array(
		'post_mime_type' => $def['mime'] ?? 'image/png',
		'post_title'     => $def['title'] ?? $slug,
		'post_excerpt'   => $def['caption'] ?? '', // caption.
		'post_status'    => 'inherit',
	);
	if ( $existing ) {
		$attach_args['ID'] = $existing[0];
		$att_id            = (int) wp_update_post( $attach_args );
	} else {
		$attach_args['import_id'] = $pinned_id;
		$att_id                   = (int) wp_insert_attachment( $attach_args, $filepath );
	}

	// WordPress silently assigns another id when the requested one is taken.
	if ( $att_id !== $pinned_id ) {
		WP_CLI::error( "attachment {$slug}: wanted id {$pinned_id}, got {$att_id}" );
	}

	update_post_meta( $att_id, '_bws_fixture_slug', $slug );
	update_post_meta( $att_id, '_wp_attachment_image_alt', $def['alt'] ?? '' );
	if ( empty( $def['mime'] ) ) {
		wp_update_attachment_metadata( $att_id, wp_generate_attachment_metadata( $att_id, $filepath ) );
	}

	$attachment_ids[ $slug ] = $att_id;
}
// A non-image attachment's own thumbnail (v58, FW-197), a slug of another attachment: audio and
// video attachments carry theirs as `_thumbnail_id`.
foreach ( ( $manifest['attachments'] ?? array() ) as $slug => $def ) {
	if ( ! empty( $def['thumbnail'] ) && isset( $attachment_ids[ $def['thumbnail'] ] ) ) {
		update_post_meta( $attachment_ids[ $slug ], '_thumbnail_id', $attachment_ids[ $def['thumbnail'] ] );
	}
}
$log( 'attachments: ' . count( $attachment_ids ) . ' upserted' );

// ---------------------------------------------------------------------------
// 3c. User fields (author image corpus, #144).
//
// After the attachments because the values ARE attachment ids. A name with an ACF key is
// written through update_field() so ACF stores the field reference beside the value, as a
// real profile edit would; any other name is plain user meta (the non-ACF shape).
// ---------------------------------------------------------------------------
foreach ( ( $manifest['user_fields'] ?? array() ) as $user_slug => $fields ) {
	if ( ! isset( $user_ids[ $user_slug ] ) ) {
		continue;
	}
	$uid = $user_ids[ $user_slug ];
	foreach ( $fields as $name => $value ) {
		$value = $attachment_ids[ $value ] ?? $value;
		if ( 'author_home_dept' === $name ) { // v68 (§F28): a Taxonomy field, so a term key.
			$value = $term_ids[ $value ] ?? 0;
		}
		if ( $have_acf && isset( $field_keys['user'][ $name ] ) ) {
			update_field( $field_keys['user'][ $name ], $value, 'user_' . $uid );
		} else {
			update_user_meta( $uid, $name, $value );
		}
	}
}
$log( 'user fields applied' );

// ---------------------------------------------------------------------------
// 4. Posts (content regenerated from blocks.php each run).
// ---------------------------------------------------------------------------
// EVERY POST AND PRODUCT IS DATED, by its manifest position where the manifest pins nothing.
// Dated at insert, whether two share a second depends on seed speed, so list order differs
// between two clean seeds. The generated dates stay before July 2026, behind the pinned leads
// of the date archive and the latest-posts home.
$fixture_position = 0;
$fixture_date     = function ( $position ) {
	return gmdate( 'Y-m-d H:i:s', gmmktime( 9, 0, 0, 1, 1, 2026 ) + $position * HOUR_IN_SECONDS );
};

$post_ids = array();
foreach ( $manifest['posts'] as $slug => $def ) {
	$existing = get_posts(
		array(
			'name'        => $def['post_name'],
			'post_type'   => $def['post_type'],
			// EXPLICIT status list, not 'any': WP_Query's 'any' subtracts every status
			// flagged exclude_from_search, which is where the gate corpus's draft lives.
			// A miss here is not an error — it silently seeds a SECOND post each run,
			// and the duplicate takes the slug the rows read by.
			// `trash` is in the list for the same reason (v14, §F17.8): a trashed
			// fixture the lookup cannot see is re-created on every reseed, and the
			// duplicate takes the slug while the original keeps the row's id.
			'post_status' => array( 'publish', 'draft', 'private', 'pending', 'future', 'trash' ),
			'numberposts' => 1,
		)
	);
	$args = array(
		'post_type'    => $def['post_type'],
		'post_name'    => $def['post_name'],
		'post_title'   => $def['post_title'],
		// Absent = publish, which every fixture but the gate corpus (v13) wants.
		// The gate rows need posts differing ONLY in readability, so a post's status
		// is fixture DATA there rather than a constant here.
		'post_status'  => isset( $def['post_status'] ) ? $def['post_status'] : 'publish',
	);
	if ( isset( $def['post_excerpt'] ) ) {
		$args['post_excerpt'] = $def['post_excerpt'];
	}
	if ( isset( $def['post_author'], $user_ids[ $def['post_author'] ] ) ) {
		$args['post_author'] = $user_ids[ $def['post_author'] ];
	}
	// `post_parent` is a fixture post key resolved from an EARLIER manifest entry (the parent
	// is listed first). Passed on the update path too, so a re-seed converges.
	if ( isset( $def['post_parent'], $post_ids[ $def['post_parent'] ] ) ) {
		$args['post_parent'] = $post_ids[ $def['post_parent'] ];
	} elseif ( isset( $def['post_parent'] ) ) {
		WP_CLI::warning( "post {$slug}: post_parent '{$def['post_parent']}' is not seeded yet (list a parent before its children); seeding at top level" );
	}
	// A manifest `post_date` is fixture DATA: the date archive (context-test-matrix C1/C11)
	// lives at whatever /YYYY/MM/ its post falls in. Passed on the UPDATE path too, so an
	// existing site converges (wp_update_post preserves a date nobody passes, and ignores one
	// on a draft without `edit_date`).
	$date                  = $def['post_date'] ?? $fixture_date( $fixture_position );
	$args['post_date']     = $date;
	$args['post_date_gmt'] = get_gmt_from_date( $date );
	$args['edit_date']     = true;
	++$fixture_position;
	// `import_id_of` (v61): this post's id must EQUAL a fixture term's or user's id. Without
	// the match the rows that read it pass whether or not the code under test is right.
	$wanted_id = 0;
	if ( isset( $def['import_id_of'] ) ) {
		list( $of_kind, $of_key ) = explode( ':', $def['import_id_of'], 2 );
		$of_ids                   = ( 'term' === $of_kind ) ? $term_ids : $user_ids;
		$wanted_id                = (int) ( $of_ids[ $of_key ] ?? 0 );
		if ( $wanted_id <= 0 ) {
			WP_CLI::error( "post {$slug}: import_id_of '{$def['import_id_of']}' names nothing seeded" );
		}
		$args['import_id'] = $wanted_id;
	}
	if ( $existing ) {
		$args['ID']         = $existing[0]->ID;
		$post_ids[ $slug ]  = (int) wp_update_post( $args );
	} else {
		$post_ids[ $slug ] = (int) wp_insert_post( $args );
	}
	// WordPress silently assigns another id when the requested one is taken.
	if ( $wanted_id && $post_ids[ $slug ] !== $wanted_id ) {
		WP_CLI::error( "post {$slug}: wanted id {$wanted_id} ({$def['import_id_of']}), got {$post_ids[ $slug ]}" );
	}
}
$log( 'posts: ' . count( $post_ids ) . ' upserted' );

// Content is written only now that EVERY post exists: a builder resolves ids by slug, its
// own page's included, and skips the rows whose target it cannot find.
foreach ( $manifest['posts'] as $slug => $def ) {
	$content = isset( $def['content_builder'] ) ? bws_fixture_build_page_content( $def['content_builder'] ) : '';
	// wp_update_post() unslashes, so an unslashed backslash (the `\:` / `\|` escape a
	// `fixed` row carries, text matrix §T12.7) would be eaten on the way in.
	wp_update_post( array( 'ID' => $post_ids[ $slug ], 'post_content' => wp_slash( $content ) ) );
}

// An attachment's `post_parent` (the post it is attached to) is a POST key, and attachments seed
// before posts exist, so it is applied here.
foreach ( ( $manifest['attachments'] ?? array() ) as $slug => $def ) {
	if ( isset( $def['post_parent'], $attachment_ids[ $slug ], $post_ids[ $def['post_parent'] ] ) ) {
		wp_update_post( array( 'ID' => $attachment_ids[ $slug ], 'post_parent' => $post_ids[ $def['post_parent'] ] ) );
	}
}

// A post's featured image (v42) is an attachment slug, applied here for the same reason as the
// attachment parents above: attachments seed first, but this needs the post id. Converges on a re-seed.
foreach ( $manifest['posts'] as $slug => $def ) {
	if ( isset( $def['thumbnail'], $post_ids[ $slug ], $attachment_ids[ $def['thumbnail'] ] ) ) {
		set_post_thumbnail( $post_ids[ $slug ], $attachment_ids[ $def['thumbnail'] ] );
	}
}

foreach ( $manifest['post_terms'] as $slug => $terms ) {
	if ( ! isset( $post_ids[ $slug ] ) ) {
		continue;
	}
	// Grouped by each term's OWN taxonomy. `department` is always present, so a post listing
	// no department still has that taxonomy cleared, as it was before a second one existed.
	$by_tax = array( 'department' => array() );
	foreach ( $terms as $t ) {
		if ( isset( $term_ids[ $t ] ) ) {
			$by_tax[ $manifest['terms'][ $t ]['taxonomy'] ][] = $term_ids[ $t ];
		}
	}
	foreach ( $by_tax as $taxonomy => $ids ) {
		wp_set_object_terms( $post_ids[ $slug ], $ids, $taxonomy );
	}
}
$log( 'post→term assignments applied' );

// sample-event doubles as the date-archive context fixture (context-test-matrix C-rows), and
// home-lead leads the latest-posts home: both are kept categoryless so a default
// 'uncategorized' assignment does not change what they render. (They once also carried a
// visibility term from a co-resident plugin's taxonomy, for that plugin's anonymous query
// filter; that taxonomy is gone and the snapshots hold without it.)
foreach ( array( 'post-sample-event', 'post-home-lead' ) as $ctx_slug ) {
	if ( ! isset( $post_ids[ $ctx_slug ] ) ) {
		continue;
	}
	wp_set_object_terms( $post_ids[ $ctx_slug ], array(), 'category' );
	$log( $ctx_slug . ': context categories cleared' );
}

// ---------------------------------------------------------------------------
// 4b. Block patterns (wp_block) — the GB Pro pattern-cache fixture (#99).
// ---------------------------------------------------------------------------
// Seeded through wp_insert_post/wp_update_post ON PURPOSE, so GenerateBlocks Pro's
// after_save listener fires and builds a REAL cache entry. A hand-written entry was
// considered and rejected: it would encode our belief about GB Pro's array shape (add a
// field on their side and the fixture never carries it, the read-modify-write mangles or
// drops it, and nothing notices), and it would make the integration seam's headline
// assertion near-vacuous — "every non-content field byte-identical" only bites when those
// fields hold real bytes. A stub preview survives a slash-stripping bug that a real
// multi-kilobyte escaped preview exposes instantly.
//
// CONTENT MUST BE SLASHED GOING IN. wp_insert_post() expects slashed data and unslashes it
// internally, so the literal backslashes this fixture carries deliberately (see
// bws_fixture_pattern_content_legacy_wire()) would be eaten on the way to the database.
// The assertion below catches that directly rather than trusting the convention.
//
// Skips cleanly when the pattern post type is unavailable.
$pattern_ids = array();
if ( ! empty( $manifest['patterns'] ) && post_type_exists( 'wp_block' ) ) {
	foreach ( $manifest['patterns'] as $slug => $def ) {
		$content  = bws_fixture_build_page_content( $def['content_builder'] );
		$existing = get_posts(
			array(
				'name'        => $def['post_name'],
				'post_type'   => 'wp_block',
				'post_status' => 'any',
				'numberposts' => 1,
			)
		);
		$args = array(
			'post_type'    => 'wp_block',
			'post_name'    => $def['post_name'],
			'post_title'   => $def['post_title'],
			'post_status'  => 'publish',
			'post_content' => wp_slash( $content ),
		);
		if ( $existing ) {
			$args['ID']            = $existing[0]->ID;
			$pattern_ids[ $slug ]  = (int) wp_update_post( $args );
		} else {
			$pattern_ids[ $slug ] = (int) wp_insert_post( $args );
		}

		$stored = get_post( $pattern_ids[ $slug ] );
		if ( ! $stored || $stored->post_content !== $content ) {
			$log( 'WARNING: pattern ' . $slug . ' did not round-trip byte-identically (slashing?)' );
		}

		$tree = get_post_meta( $pattern_ids[ $slug ], 'generateblocks_patterns_tree', true );
		if ( empty( $tree ) ) {
			// Either GB Pro is inactive (fine — the fixture is inert) or the administrator
			// context above did not land (not fine, and silent otherwise).
			$log( 'note: pattern ' . $slug . ' has no GB Pro cache entry (GB Pro inactive, or no edit_post capability)' );
		}
	}
	$log( 'patterns: ' . count( $pattern_ids ) . ' upserted' );
} elseif ( ! empty( $manifest['patterns'] ) ) {
	$log( 'patterns: SKIPPED — wp_block post type not registered' );
}

// ---------------------------------------------------------------------------
// 4c. GP Elements — the visible surface for non-singular contexts.
// ---------------------------------------------------------------------------
// The C-rows need a bare {{title}} / {{content}} rendered through a REAL front-end request
// on a query context, and page content cannot reach them: every one of those contexts has a
// non-singular main query. A GP block element hooked at generate_after_header is the only
// surface that does.
//
// SCOPED, NOT SITE-WIDE. The display conditions come from the manifest and deliberately omit
// `general:singular`, so the ten singular page-snapshot baselines do not move to measure six
// context ones. Getting that wrong is not subtle — it re-captures every page in the set.
//
// Skips cleanly when GP Premium's element post type is absent, exactly as the pattern
// section skips without wp_block: the fixture is inert rather than broken, and says so.
$element_ids = array();
if ( ! empty( $manifest['elements'] ) && post_type_exists( 'gp_elements' ) ) {
	foreach ( $manifest['elements'] as $slug => $def ) {
		$content  = bws_fixture_build_page_content( $def['content_builder'] );
		$existing = get_posts(
			array(
				'name'        => $def['post_name'],
				'post_type'   => 'gp_elements',
				'post_status' => 'any',
				'numberposts' => 1,
			)
		);
		$args = array(
			'post_type'    => 'gp_elements',
			'post_name'    => $def['post_name'],
			'post_title'   => $def['post_title'],
			'post_status'  => 'publish',
			'post_content' => wp_slash( $content ),
		);
		if ( $existing ) {
			$args['ID']          = $existing[0]->ID;
			$element_ids[ $slug ] = (int) wp_update_post( $args );
		} else {
			$element_ids[ $slug ] = (int) wp_insert_post( $args );
		}

		$eid = $element_ids[ $slug ];

		// The meta keys GP Premium reads (elements/class-block.php, class-hooks.php). A
		// block element whose type is `hook` keeps the hook named here rather than having
		// one forced on it by the type switch, which is what site-header and page-hero do.
		update_post_meta( $eid, '_generate_element_type', $def['element_type'] );
		update_post_meta( $eid, '_generate_block_type', $def['block_type'] );
		update_post_meta( $eid, '_generate_hook', $def['hook'] );

		// GP stores conditions as a list of rule/object pairs and serializes them itself.
		// `object` is '0' for every `general:` rule — it carries an id only where the rule
		// names a specific post or term.
		$conditions = array();
		foreach ( (array) $def['conditions'] as $rule ) {
			$conditions[] = array(
				'rule'   => $rule,
				'object' => '0',
			);
		}
		update_post_meta( $eid, '_generate_element_display_conditions', $conditions );
	}
	$log( 'elements: ' . count( $element_ids ) . ' upserted' );
} elseif ( ! empty( $manifest['elements'] ) ) {
	$log( 'elements: SKIPPED — gp_elements post type not registered (GP Premium inactive)' );
}

// ---------------------------------------------------------------------------
// 4d. WooCommerce products — the PRODUCT corpus (v21, extended v22, FW-100).
// ---------------------------------------------------------------------------
// Seeded through WooCommerce's OWN CRUD rather than through section 4's posts loop,
// and that is not a style preference. `/matrix-products/` queries through
// wc_get_products(), which reads the `wc_product_meta_lookup` table and requires a
// `product_type` term and a resolved `_price`; wp_insert_post() writes none of the
// three. A hand-built product post therefore seeds a loop that runs zero times, and
// the page reads as a broken fixture instead of as the refusal it exists to show.
//
// Looked up by SKU, not by post_name: WooCommerce already enforces SKU uniqueness, so
// wc_get_product_id_by_sku() is the idempotency check the platform gives us. Section 4
// needs its explicit status list for the same job; here there is nothing to get wrong.
//
// Skips cleanly when WooCommerce is absent, exactly as the pattern and element sections
// skip — the fixture is inert rather than broken, and says so.
$product_ids = array();
if ( ! empty( $manifest['products'] ) && class_exists( 'WC_Product_Simple' ) ) {
	foreach ( $manifest['products'] as $slug => $def ) {
		$existing = (int) wc_get_product_id_by_sku( $def['sku'] );
		$product  = $existing ? wc_get_product( $existing ) : null;
		if ( ! $product instanceof WC_Product ) {
			$product = new WC_Product_Simple();
		}

		// A product carrying a `content_builder` gets the built blocks APPENDED to its
		// prose description rather than replacing it (v22): the prose is what makes the
		// page read as a product to a human eyeballing it, and the blocks are the
		// ambient-surface rows. WooCommerce renders the description through `the_content`
		// on the single-product template, so this is the product's own body.
		$description = $def['description'];
		if ( ! empty( $def['content_builder'] ) ) {
			$description .= "\n\n" . bws_fixture_build_page_content( $def['content_builder'] );
		}

		$product->set_name( $def['name'] );
		$product->set_slug( $def['slug'] );
		$product->set_sku( $def['sku'] );
		$product->set_description( $description );
		$product->set_regular_price( $def['regular_price'] );
		$product->set_price( $def['regular_price'] );
		$product->set_status( 'publish' );
		$product->set_date_created( $fixture_date( $fixture_position++ ) );
		// Both are query PREDICATES, not display settings: wc_get_products() applies the
		// catalog visibility taxonomy, and a product left at the CRUD default would be
		// filtered out of the very loop it is seeded for.
		$product->set_catalog_visibility( 'visible' );
		$product->set_stock_status( 'instock' );
		if ( ! empty( $def['image'] ) && isset( $attachment_ids[ $def['image'] ] ) ) {
			$product->set_image_id( $attachment_ids[ $def['image'] ] );
		}

		$product_ids[ $slug ] = (int) $product->save();

		// Written AFTER save(), because an unsaved product has no id to hang meta on.
		// update_post_meta and not a CRUD setter: the point of §C-PROD.3 is that a
		// product custom field is ordinary postmeta.
		foreach ( (array) ( isset( $def['meta'] ) ? $def['meta'] : array() ) as $meta_key => $meta_value ) {
			update_post_meta( $product_ids[ $slug ], $meta_key, $meta_value );
		}
	}
	$log( 'products: ' . count( $product_ids ) . ' upserted' );
} elseif ( ! empty( $manifest['products'] ) ) {
	$log( 'products: SKIPPED — WooCommerce inactive (the /matrix-products/ loop will render nothing)' );
}

// ---------------------------------------------------------------------------
// 5. Post fields (ACF) + plain post meta.
// ---------------------------------------------------------------------------
foreach ( $manifest['post_fields'] as $slug => $fields ) {
	if ( ! isset( $post_ids[ $slug ] ) ) {
		continue;
	}
	$pid   = $post_ids[ $slug ];
	$ptype = get_post_type( $pid );
	foreach ( $fields as $name => $value ) {
		$value = $resolve_tokens( $value );
		// Resolve fixture-slug references (relationship / post_object fields) to
		// post IDs. The field NAMES are a list rather than a chain of `if`s: ACF
		// stores the id whatever the field's return_format is, so every such field
		// resolves identically here and the format only shows up on the READ.
		// A single-slug value (post_object) resolves to a scalar id, not a list.
		if ( in_array( $name, array( 'related_staff', 'related_staff_obj', 'lead_staff_obj', 'reports_to', 'gate_staff', 'via_draft' ), true ) ) {
			$slug_to_id = function ( $ref ) use ( $post_ids ) {
				return isset( $post_ids[ $ref ] ) ? $post_ids[ $ref ] : 0;
			};
			$value      = is_array( $value )
				? array_values( array_filter( array_map( $slug_to_id, $value ) ) )
				: $slug_to_id( $value );
		}
		// Linked Records (v61): fixture term and user keys → their seeded ids.
		if ( in_array( $name, array( 'departments_served', 'home_department' ), true ) ) {
			$value = is_array( $value )
				? array_map( function ( $ref ) use ( $term_ids ) { return $term_ids[ $ref ] ?? 0; }, $value )
				: ( $term_ids[ $value ] ?? 0 );
		}
		if ( in_array( $name, array( 'account_manager', 'account_manager_obj', 'account_manager_arr' ), true ) ) {
			$value = $user_ids[ $value ] ?? 0;
		}
		if ( 'reviewers' === $name ) { // v69 (§F29): a multiple User field, user keys in stored order.
			$value = array_map( function ( $ref ) use ( $user_ids ) { return $user_ids[ $ref ] ?? 0; }, (array) $value );
		}
		// Resolve an image-field fixture slug → the seeded attachment ID.
		if ( 'feature_image' === $name && is_string( $value ) && isset( $attachment_ids[ $value ] ) ) {
			$value = $attachment_ids[ $value ];
		}
		// Resolve the {{table}} repeater's per-row relationship sub-field (lead_ref)
		// fixture slug → post ID. The generic related_staff resolver above is
		// top-level-only; the repeater's rows are one level down, so map each row's
		// lead_ref slug here. Empty/unknown slugs → '' (proves the empty-cell path).
		// The same one level down for the row PHOTO sub-fields (FW-74 ticket 05):
		// an image field stores the attachment id whatever its return_format is, so
		// all three resolve through one map and the format only shows up on the READ.
		if ( 'team_members' === $name && is_array( $value ) ) {
			$value = array_map( function ( $row ) use ( $post_ids, $attachment_ids ) {
				if ( is_array( $row ) && isset( $row['lead_ref'] ) && is_string( $row['lead_ref'] ) ) {
					$row['lead_ref'] = isset( $post_ids[ $row['lead_ref'] ] ) ? $post_ids[ $row['lead_ref'] ] : '';
				}
				foreach ( array( 'photo', 'photo_id', 'photo_url' ) as $photo_key ) {
					if ( is_array( $row ) && isset( $row[ $photo_key ] ) && is_string( $row[ $photo_key ] ) ) {
						$row[ $photo_key ] = isset( $attachment_ids[ $row[ $photo_key ] ] ) ? $attachment_ids[ $row[ $photo_key ] ] : '';
					}
				}
				return $row;
			}, $value );
		}
		// `credits` > `credit_dept`, `credit_dept_obj` (v68, §F28): a term key one level down;
		// `credit_reviewer` (v69, §F29) is a user key.
		if ( 'credits' === $name && is_array( $value ) ) {
			foreach ( $value as &$credit_row ) {
				foreach ( array( 'credit_dept', 'credit_dept_obj' ) as $credit_key ) {
					$credit_row[ $credit_key ] = $term_ids[ $credit_row[ $credit_key ] ] ?? 0;
				}
				$credit_row['credit_reviewer'] = $user_ids[ $credit_row['credit_reviewer'] ] ?? 0;
			}
			unset( $credit_row );
		}
		// `duty_roster` > `shifts` > `shift_team` (v62): a term key two levels down.
		if ( 'duty_roster' === $name && is_array( $value ) ) {
			foreach ( $value as &$member_row ) {
				foreach ( $member_row['shifts'] as &$shift_row ) {
					$shift_row['shift_team'] = $term_ids[ $shift_row['shift_team'] ] ?? 0;
				}
				unset( $shift_row );
			}
			unset( $member_row );
		}
		// `duty_cover` > `cover_shifts` > `cover_team` (v67): a term key inside a group.
		if ( 'duty_cover' === $name && is_array( $value ) ) {
			foreach ( $value['cover_shifts'] as &$cover_row ) {
				$cover_row['cover_team'] = $term_ids[ $cover_row['cover_team'] ] ?? 0;
			}
			unset( $cover_row );
		}
		if ( 'contact_email' === $name ) {
			$key = isset( $contact_email_keys[ $ptype ] ) ? $contact_email_keys[ $ptype ] : null;
		} else {
			$key = isset( $field_keys['post'][ $name ] ) ? $field_keys['post'][ $name ] : null;
		}
		if ( $have_acf && $key ) {
			update_field( $key, $value, $pid );
		} elseif ( ! is_array( $value ) ) {
			update_post_meta( $pid, $name, $value );
		}
	}
}
// The gate corpus's EXISTENCE fixture (v13, §F17.3): a genuinely deleted post id.
// Created and force-deleted here rather than hardcoded — a made-up high number passes
// vacuously today and starts failing the day the site's auto-increment reaches it.
// Resolved into plain meta below as the {DELETED_POST_ID} token.
$deleted_post_id = 0;
if ( ! empty( $manifest['post_meta'] ) ) {
	$throwaway = wp_insert_post(
		array(
			'post_type'   => 'staff',
			'post_title'  => 'BWS Fixture Throwaway (deleted at seed time)',
			'post_status' => 'draft',
		)
	);
	if ( $throwaway && ! is_wp_error( $throwaway ) ) {
		$deleted_post_id = (int) $throwaway;
		wp_delete_post( $deleted_post_id, true ); // Force — a trashed post still EXISTS.
		if ( get_post( $deleted_post_id ) ) {
			$log( 'WARNING: throwaway post ' . $deleted_post_id . ' survived deletion — §F17.3 would assert nothing' );
		}
	}
}

foreach ( $manifest['post_meta'] as $slug => $meta ) {
	if ( ! isset( $post_ids[ $slug ] ) ) {
		continue;
	}
	foreach ( $meta as $name => $value ) {
		// Plain meta carries the gate corpus's raw ref list, so it needs the same
		// slug→id resolution the ACF loop above does, plus the deleted-id token.
		if ( is_array( $value ) ) {
			$value = array_values(
				array_filter(
					array_map(
						function ( $entry ) use ( $post_ids, $deleted_post_id, $term_ids, $user_ids ) {
							if ( '{DELETED_POST_ID}' === $entry ) {
								return $deleted_post_id;
							}
							// `term:<fixture term key>` → that term's id (v68, §F28: plain meta holding term ids).
							if ( is_string( $entry ) && 0 === strpos( $entry, 'term:' ) ) {
								return $term_ids[ substr( $entry, 5 ) ] ?? 0;
							}
							// `user:<fixture user key>` → that user's id (v69, §F29: plain meta holding user ids).
							if ( is_string( $entry ) && 0 === strpos( $entry, 'user:' ) ) {
								return $user_ids[ substr( $entry, 5 ) ] ?? 0;
							}
							return isset( $post_ids[ $entry ] ) ? $post_ids[ $entry ] : $entry;
						},
						$value
					)
				)
			);
		}
		update_post_meta( $post_ids[ $slug ], $name, $value );
	}
}
$log( 'post fields + plain meta applied' );

// A pinned `post_modified` (v47) is written LAST and straight to the row. wp_update_post stamps
// every upsert with now, and wp_insert_post takes no modified date on an update, so nothing earlier
// in this file could hold it; nothing after this line may save the post again.
global $wpdb;
foreach ( $manifest['posts'] as $slug => $def ) {
	if ( isset( $def['post_modified'], $post_ids[ $slug ] ) ) {
		$wpdb->update(
			$wpdb->posts,
			array(
				'post_modified'     => $def['post_modified'],
				'post_modified_gmt' => get_gmt_from_date( $def['post_modified'] ),
			),
			array( 'ID' => $post_ids[ $slug ] )
		);
		clean_post_cache( $post_ids[ $slug ] );
	}
}

// A term-meta field that RESOLVES A POST-SLUG REFERENCE ('dept_lead', §F20) has to wait
// until POSTS exist (section 4, above) — `term_fields` runs in section 3, before any post
// is created, so `$post_ids` there is always empty for this key. A second, narrow pass
// here (rather than moving the whole term_fields loop after posts) keeps every OTHER term
// field seeded in its original, long-stable position; only the one key that needs a post
// id gets a second write.
// The v30 term image fields (#143) ride the same pass: their values are ATTACHMENT slugs,
// resolved through $attachment_ids rather than $post_ids.
$term_post_ref_fields   = array( 'dept_lead', 'dept_liaison' );
$term_attachment_fields = array( 'dept_logo_array', 'dept_logo_url', 'dept_logo_id' );
foreach ( $manifest['term_fields'] as $slug => $fields ) {
	if ( ! isset( $term_ids[ $slug ] ) ) {
		continue;
	}
	$tid = $term_ids[ $slug ];
	foreach ( $fields as $name => $value ) {
		if ( in_array( $name, $term_attachment_fields, true ) ) {
			$value = $attachment_ids[ $value ] ?? 0;
		} elseif ( ! in_array( $name, $term_post_ref_fields, true ) ) {
			continue;
		} else {
			// ARRAY-shaped (relationship, §F20) — map each slug through $post_ids, same
			// resolver the post_fields loop uses for `related_staff` and friends; a
			// scalar (post_object, v30) resolves the one slug.
			$value = is_array( $value )
				? array_values( array_filter( array_map( function ( $ref ) use ( $post_ids ) {
					return isset( $post_ids[ $ref ] ) ? $post_ids[ $ref ] : 0;
				}, $value ) ) )
				: ( isset( $post_ids[ $value ] ) ? $post_ids[ $value ] : 0 );
		}
		if ( $have_acf && isset( $field_keys['term'][ $name ] ) ) {
			update_field( $field_keys['term'][ $name ], $value, 'term_' . $tid );
		} else {
			update_term_meta( $tid, $name, $value );
		}
	}
}
$log( 'term post-reference + attachment fields applied' );

// ---------------------------------------------------------------------------
// 6. Plain wp_options (recursive merge — only the manifest's keys change).
// ---------------------------------------------------------------------------
if ( ! empty( $manifest['wp_options'] ) ) {
	foreach ( $manifest['wp_options'] as $opt => $value ) {
		$existing = get_option( $opt, array() );
		if ( is_array( $value ) && is_array( $existing ) ) {
			$value = array_replace_recursive( $existing, $value );
		}
		update_option( $opt, $value );
	}
	$log( 'wp_options merged' );
}

// ---------------------------------------------------------------------------
// 7. Options-page fields.
// ---------------------------------------------------------------------------
foreach ( $manifest['option_fields'] as $name => $value ) {
	$value = $resolve_tokens( $value );
	if ( 'org_home_dept' === $name ) { // v68 (§F28): a Taxonomy field, so a term key.
		$value = $term_ids[ $value ] ?? 0;
	}
	if ( 0 === strpos( $name, 'org_logo_' ) ) { // v70 (#193): image fields, so an attachment key.
		$value = $attachment_ids[ $value ] ?? 0;
	}
	if ( $have_acf && isset( $field_keys['option'][ $name ] ) ) {
		update_field( $field_keys['option'][ $name ], $value, 'option' );
	} elseif ( ! is_array( $value ) ) {
		update_option( 'options_' . $name, $value );
	}
}
$log( 'options applied' );

// ---------------------------------------------------------------------------
// 8. Scratch ACF group in the DB (free experimentation target).
// ---------------------------------------------------------------------------
if ( function_exists( 'acf_import_field_group' ) && function_exists( 'acf_get_field_group' ) ) {
	if ( ! acf_get_field_group( 'group_bws_scratch' ) ) {
		acf_import_field_group(
			array(
				'key'      => 'group_bws_scratch',
				'title'    => 'Scratch',
				'fields'   => array(),
				'location' => array(
					array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'post' ) ),
				),
				'active'   => true,
			)
		);
		$log( 'Scratch ACF group created in DB' );
	} else {
		$log( 'Scratch ACF group already present' );
	}
}

// ---------------------------------------------------------------------------
// 9. Rewrites (new CPT/tax need fresh rules for archive URLs).
// ---------------------------------------------------------------------------
flush_rewrite_rules();
$log( 'rewrite rules flushed' );

$log( 'DONE — blueprint ' . $manifest['blueprint'] . ' v' . $manifest['version'] );
