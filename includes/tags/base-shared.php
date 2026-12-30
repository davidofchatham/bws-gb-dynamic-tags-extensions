<?php
/**
 * Shared base-tag foundation: source options, traversal sub-options, source
 * dispatch, term-ambient dispatch, and the option-remap helper.
 *
 * Cross-tag primitives every tag family (base, datetime, email, fn, phone) builds on:
 * the `src`/`ref`/`srcTermIn` option definitions, the try_ slot option builder, the
 * post-id source wrapper and the ambient-term analog read. base-tags.php holds only the
 * base tag callbacks, the src:site source and the try_ dispatch wrappers.
 *
 * Load order: required BEFORE base-tags.php and every other tag file.
 *
 * Resolution model (L1 factory → traversal steps → L2 read by kind): CONTEXT.md and
 * docs/tag-reference.md. The per-function PHPDoc below carries the load-bearing invariants.
 *
 * @package BWS_Dynamic_Tags
 * @since 1.14.1 Extracted from base-tags.php (code-move refactor; no behavior change).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ===============================================
// SOURCE OPTION + TRAVERSAL SUB-OPTIONS
// ===============================================

/**
 * Build the source dropdown option definition.
 *
 * Uses option key 'src' (not 'source') because GB's DynamicTagSelect
 * unconditionally destructures 'source' from parsed tag params before
 * spreading into extraTagParams, so any option named 'source' is silently
 * eaten and never reaches the editor controls.
 *
 * @since 1.6.0
 * @return array Single-entry array keyed 'src'.
 */
function bws_base_source_option(): array {
	return array(
		'src' => array(
			'type'           => 'select',
			'label'          => __( 'Source', 'generateblocks' ),
			'options'        => array(
				array( 'value' => 'current', 'label' => __( 'Current Context', 'generateblocks' ) ),
				array( 'value' => 'ref',     'label' => __( 'Posts in Reference/Relational Field', 'generateblocks' ) ),
				array( 'value' => 'site',    'label' => __( 'Site', 'generateblocks' ) ),
			),
			'_strip_default' => true,
		),
	);
}

/**
 * The enum rows for every registered source offered as a chain ROOT (#83).
 *
 * THE ONE APPENDER. Both authoring surfaces call it — the base tag's root enum
 * (bws_build_src_chain_option) and the folded slot's source enum
 * (bws_build_fold_slot_options) — so a root offered on a base tag is never missing from
 * a try_ attempt or a `{{join}}` field. Slots are included and UNGATED.
 *
 * NEVER attached to bws_base_source_option(): derived families build their surfaces from
 * that builder's rows, so roots there would offer a second root inside a derived
 * family's Source dropdown, widen `{{call}}`'s allowlist, and reach `{{table}}`'s flat options.
 *
 * APPENDED, never prepended: `defaultRoot` on both surfaces derives from the first row,
 * and an absent `src` means `current` on every tag.
 *
 * Label is the source's own get_source_label(); no second label method.
 *
 * A root that takes an ARGUMENT carries its declaration as `arg` (normalized by
 * bws_root_argument_row(), plus the source's context type as `kind`). Both surfaces pass
 * it to their control untouched, so a root declared through
 * `bws_dynamic_tags_chain_roots` carries one on the same terms.
 *
 * @since 1.17.0
 * @since 1.20.0 Rows carry a declared root `arg` (FW-39).
 * @since 1.26.0 `$family` filters by SourceInterface::get_offering_families() (FW-197).
 * @param string $family The asking tag family (`image`, `text`, `join`, `table`; a try_ slot asks as
 *                       its base tag). A source that narrows its offering is listed only to the
 *                       families it names; '' names none.
 * @return array[] `{ value, label }` rows, plus `arg` where the root declares one and
 *                 `integration` where another plugin registered it, in
 *                 registration order. Empty when the registry is absent (a harness
 *                 loading this file alone) or nothing has opted in.
 */
function bws_registered_root_rows( string $family = '' ): array {
	if ( ! class_exists( '\BWS\DynamicTags\SourceRegistry' ) ) {
		return array();
	}
	$rows = array();
	foreach ( \BWS\DynamicTags\SourceRegistry::get_selectable_roots() as $key => $source ) {
		$families = $source->get_offering_families();
		if ( array() !== $families && ! in_array( $family, $families, true ) ) {
			continue;
		}
		$row = array(
			'value' => (string) $key,
			'label' => $source->get_source_label(),
		);
		// Another plugin's root (class route or the filter route's CallbackRoot) is listed
		// under the menu's Integrations heading, apart from our own.
		if ( 0 !== strpos( get_class( $source ), 'BWS\\DynamicTags\\Sources\\' )
			|| $source instanceof \BWS\DynamicTags\Sources\CallbackRoot ) {
			$row['integration'] = true;
		}
		$arg = bws_root_argument_row( $source->get_root_argument() );
		if ( array() !== $arg ) {
			// The entity KIND the argument's control browses, DERIVED from the source's
			// context type, never declared beside the control: a declared kind could drift
			// from what the source resolves (a term picker on a root that answers posts).
			$arg['kind'] = $source->get_context_type();
			$row['arg']  = $arg;
		}
		$rows[] = $row;
	}
	return $rows;
}

/**
 * Normalize a source's root-argument declaration into the row shape (FW-39).
 *
 * THE ONE READER of SourceInterface::get_root_argument()'s raw return (an integrator's
 * array via the filter route), so a malformed declaration is dropped at one site.
 *
 * Missing `label` or `control` → DROPPED WHOLE, not repaired: the source's label would
 * name the root, not the argument, and there is no default control. The row then reads
 * as an argless root, which downstream already handles.
 *
 * Unrecognized `argless` → REFUSE, not dropped: a typo in the policy must not delete the
 * argument. Refuse resolves nothing until the argument is given.
 *
 * @since 1.20.0
 * @param array $decl Raw declaration.
 * @return array{label:string,control:string,argless:string} Empty when there is none.
 */
function bws_root_argument_row( array $decl ): array {
	// SCALAR-CHECKED before the cast: an array casts to 'Array' and passes as a label, and
	// an object without __toString throws, breaking the option build site-wide. Both fall
	// to the missing-key answer.
	$label   = is_scalar( $decl['label'] ?? null ) ? trim( (string) $decl['label'] ) : '';
	$control = is_scalar( $decl['control'] ?? null ) ? trim( (string) $decl['control'] ) : '';
	if ( '' === $label || '' === $control ) {
		return array();
	}
	$argless = is_scalar( $decl['argless'] ?? null ) ? (string) $decl['argless'] : '';
	if ( \BWS\DynamicTags\SourceInterface::ROOT_ARGLESS_OWNER_RESOLVES !== $argless ) {
		$argless = \BWS\DynamicTags\SourceInterface::ROOT_ARGLESS_REFUSE;
	}
	return array(
		'label'   => $label,
		'control' => $control,
		'argless' => $argless,
	);
}

/**
 * A field picker's editor-facing config, trimmed to what it actually declares.
 *
 * Both chain-config builders derive their pickers (`refOption`, `keyOption`,
 * `rowsOption`) from the shipped option definitions. Empty entries are dropped: an empty
 * `label` renders a blank label strip above the control.
 *
 * @since 1.17.0
 * @param array $def A shipped option definition (label/help/placeholder/…).
 * @return array Non-empty picker fields only.
 */
function bws_fold_picker_config( array $def ): array {
	return array_filter(
		array(
			'label'        => $def['label'] ?? '',
			'help'         => $def['help'] ?? '',
			'placeholder'  => $def['placeholder'] ?? '',
			'dynamicLabel' => ! empty( $def['dynamicLabel'] ),
			'typeDefault'  => $def['typeDefault'] ?? '',
		),
		static function ( $v ) {
			return '' !== $v && false !== $v;
		}
	);
}

/**
 * The `rows` step's ARGUMENT picker, shipped to every container that offers the step.
 *
 * The repeater-step sibling of `bws_base_traversal_options()['ref']`. Lives here, not
 * there, because the repeater name exists only inside the chain value — no flat option
 * key to hang a picker on.
 *
 * `typeDefault` pre-scopes to repeater fields but leaves the filter visible, so an author
 * can widen to a plain-meta repeater discovery cannot type (same axis as {{table}}'s `key`).
 *
 * ONE definition, both builders — never copy it.
 *
 * @since 1.21.0
 * @return array A picker definition, bws_fold_picker_config()-shaped.
 */
function bws_fold_rows_picker_def(): array {
	return array(
		'label'       => __( 'Repeater Field Key', 'generateblocks' ),
		'help'        => __( 'ACF repeater (or meta) field key. The tag reads each row of this repeater.', 'generateblocks' ),
		// GENERIC, never a real name (e.g. a fixture field): on a free-text combobox the
		// grey string reads as a value already set.
		'placeholder' => 'repeater_name',
		'typeDefault' => 'repeater',
	);
}

/**
 * The chain-config keys that are properties of the WIRE, not of a container.
 *
 * Base tag, `{{join}}` slot and `try_` attempt differ on most of a fold config, but not
 * on these, because they describe the wire itself:
 *
 *   steps      one record per WIRE slug:
 *                label      — the step's row label, declared HERE only.
 *                limitLabel — its Limit field's label, naming what the step PRODUCES
 *                             ("Limit Posts Read"); `limitOption.label` is the fallback.
 *                qualifierLimitLabels — qualifier word → the Limit label that replaces `limitLabel`
 *                             on a step stating it (`refs(terms)`: "Limit Terms Read"), where the
 *                             qualifier changes what the step produces. @since 1.28.0.
 *                arg        — the key the step's argument rides (BWS_FOLD_STEP_TYPES).
 *                             Equal `arg` across a slug switch keeps the field.
 *                accepts    — accepted resolved-source kinds, from the ENGINE's list
 *                             (BWS_TRAVERSAL_STEP_INPUT_KINDS). Display only: a stored step
 *                             always shows; absent list means "offer it".
 *                produces   — the kind the step outputs (BWS_FOLD_STEP_KINDS), when it states no qualifier.
 *                qualifiers — qualifier word → the kind it makes the step output instead
 *                             (BWS_FOLD_STEP_QUALIFIERS), present only on a slug that takes one.
 *   settles    the `produces` value that means "the kind the step was given"
 *              (`parent`), which the editor resolves off the step before it.
 *   roots      root token → parse-time kind (BWS_FOLD_PARSE_TIME_ROOT_KINDS owns the
 *              axis). A root absent there resolves at render; the editor filters nothing off it.
 *   retiredSrc retired source tokens the mount migrator must DECLINE, from the constant
 *              the converter's guard reads.
 *   limitOption the per-step LIMIT control's vocabulary (label, placeholder, both help
 *              forms). `limit[N]` is wire grammar, so container-invariant. The control
 *              picks one help, never composes them.
 *
 * @since 1.17.0
 * @return array Chain-config fragment to merge into a container's `fold` array.
 */
function bws_fold_wire_vocabulary(): array {
	// Authored per step: ROW LABEL and LIMIT label; the rest derives from the constants
	// below. A slug missing here is not offerable — a new engine step type reaches the
	// editor only once named here.
	//
	// The limit label names what the step PRODUCES (ADR 0007), authored rather than
	// derived from `produces`: kinds like `meta_row` are internals, not author nouns.
	$labels = array(
		// Kind-neutral: the step lands on posts, terms, or users depending on its qualifier, and the
		// third entry is the Limit label a qualifier replaces the default with.
		'refs'   => array(
			__( 'Items in Reference/Relational Field', 'generateblocks' ),
			__( 'Limit Posts Read', 'generateblocks' ),
			array(
				'terms' => __( 'Limit Terms Read', 'generateblocks' ),
				'users' => __( 'Limit Users Read', 'generateblocks' ),
			),
		),
		'terms'  => array( __( 'Terms in Taxonomy', 'generateblocks' ), __( 'Limit Terms Read', 'generateblocks' ) ),
		'rows'   => array( __( 'Rows in Repeater Field', 'generateblocks' ), __( 'Limit Repeater Rows Read', 'generateblocks' ) ),
		// Single-valued, so no Limit label (the control is hidden for it).
		'parent' => array( __( 'Parent Post/Term', 'generateblocks' ) ),
	);

	$steps = array();
	foreach ( $labels as $slug => $authored ) {
		$step = array( 'label' => $authored[0] );
		if ( isset( $authored[1] ) ) {
			$step['limitLabel'] = $authored[1];
		}
		if ( isset( $authored[2] ) ) {
			$step['qualifierLimitLabels'] = $authored[2];
		}
		if ( defined( 'BWS_FOLD_STEP_TYPES' ) && isset( BWS_FOLD_STEP_TYPES[ $slug ] ) ) {
			$step['arg'] = BWS_FOLD_STEP_TYPES[ $slug ];
		}
		if ( defined( 'BWS_TRAVERSAL_STEP_INPUT_KINDS' ) && isset( BWS_TRAVERSAL_STEP_INPUT_KINDS[ $slug ] ) ) {
			$step['accepts'] = BWS_TRAVERSAL_STEP_INPUT_KINDS[ $slug ];
		}
		if ( defined( 'BWS_FOLD_STEP_KINDS' ) && isset( BWS_FOLD_STEP_KINDS[ $slug ] ) ) {
			$step['produces'] = BWS_FOLD_STEP_KINDS[ $slug ];
		}
		if ( defined( 'BWS_FOLD_STEP_QUALIFIERS' ) && isset( BWS_FOLD_STEP_QUALIFIERS[ $slug ] ) ) {
			$step['qualifiers'] = BWS_FOLD_STEP_QUALIFIERS[ $slug ];
		}
		$steps[ $slug ] = $step;
	}

	return array(
		'steps'       => $steps,
		'settles'     => defined( 'BWS_FOLD_KIND_SETTLES_AT_RENDER' ) ? BWS_FOLD_KIND_SETTLES_AT_RENDER : '',
		'roots'       => defined( 'BWS_FOLD_PARSE_TIME_ROOT_KINDS' ) ? BWS_FOLD_PARSE_TIME_ROOT_KINDS : array(),
		// Roots no step may follow (BWS_FOLD_NO_STEP_ROOTS): the editor offers none after one.
		'noStepRoots' => defined( 'BWS_FOLD_NO_STEP_ROOTS' ) ? BWS_FOLD_NO_STEP_ROOTS : array(),
		// Roots whose item IS the read (BWS_FOLD_FIXED_READ_ROOTS): the editor hides `use`/`key` under one.
		'fixedReadRoots' => defined( 'BWS_FOLD_FIXED_READ_ROOTS' ) ? BWS_FOLD_FIXED_READ_ROOTS : array(),
		'retiredSrc'  => defined( 'BWS_FOLD_RETIRED_SRC_TOKENS' ) ? BWS_FOLD_RETIRED_SRC_TOKENS : array(),
		// The number counts ITEMS READ, not results shown (ADR 0007): an item with an
		// empty field keeps its place, so the copy must not promise output. This label is
		// only the FALLBACK; every shipped slug wears its own `limitLabel`. Wording
		// pending user prose review.
		//
		// TWO HELPS, chosen by whether an EARLIER step FANS — never by position. Per-step
		// limits are per-input and multiply; with no upstream fan-out there is one input
		// and the distinction cannot arise. The condition is bws_fold_chain_fanning_steps()
		// (the migrator's and render seam's predicate), reached in JS through its twin.
		'limitOption' => array(
			'label'       => __( 'Limit items read', 'generateblocks' ),
			// Names the VALUE (`0`), matching the tag-level `limit` help: one rule taught.
			'placeholder' => __( '0 (all)', 'generateblocks' ),
			'help'        => __( 'How many items this step reads, in stored order. An item with an empty field keeps its place. Leave blank for all.', 'generateblocks' ),
			'helpFanning' => __( 'How many items this step reads for each previous-step item, in stored order. An item with an empty field keeps its place. Leave blank for all.', 'generateblocks' ),
		),
	);
}

/**
 * A container's step OFFER — the only per-container step fact.
 *
 * Ordered slug list; everything else lives on the shared vocabulary. Filtered against
 * it because a slug with no record has no row text. ONE owner for both builders.
 *
 * @since 1.17.0
 * @param array $steps Requested wire step slugs, in offer order.
 * @param array $vocab bws_fold_wire_vocabulary() result.
 * @return string[] The offer.
 */
function bws_fold_step_offer( array $steps, array $vocab ): array {
	return array_values( array_intersect( $steps, array_keys( $vocab['steps'] ?? array() ) ) );
}

/**
 * Upgrade a base tag's `src` option to the CHAIN control (FW-56).
 *
 * A source is a root plus fanning steps; the flat spelling (`src` + `ref` + `srcTermIn`)
 * caps at one relationship step plus one taxonomy step. This control lets an author
 * write any chain.
 *
 * DERIVED, never re-typed: enum rows, step labels, taxonomy list and pickers come from
 * the builders the folded-slot control reads, so base tag and `{{join}}` slot share one
 * vocabulary.
 *
 * Edits the SOURCE only; the base tag keeps its own `use`/`key` (unlike a folded slot,
 * where source and read share one value).
 *
 * NOT applied to derived families: `bws_base_source_option()` stays a plain select
 * because `try_*` builds its surface from its rows
 * (bws_pick_src_values, bws_build_slot_src_rows).
 *
 * @since 1.17.0
 * @param array $args {
 *     @type array $source_opt A bws_base_source_option()-shaped array to upgrade.
 *                             Default bws_base_source_option().
 *     @type array $steps       WIRE step slugs offered as steps, in offer order.
 *                             Default ['refs','terms','rows','parent']. Offer only steps some
 *                             arm reads; otherwise the chain renders empty.
 *     @type bool  $takes_first_usable The template's collapsing capability (ADR 0007):
 *                             the step renderer suppresses the limit control
 *                             where it is set. Default false.
 *     @type string $family    The tag family asking, for the per-family root offering
 *                             (bws_registered_root_rows()). Default '' = none.
 *     @type string[] $flat_axes The flat keys a commit replaces. Default ['ref','srcTermIn'].
 *                             Empty where those keys belong to a slot, not to this source.
 *                             @since Unreleased.
 * }
 * @return array Single-entry array keyed 'src'.
 */
function bws_build_src_chain_option( array $args = array() ): array {
	$source_opt = $args['source_opt'] ?? bws_base_source_option();
	$steps       = $args['steps'] ?? array( 'refs', 'terms', 'rows', 'parent' );

	if ( ! isset( $source_opt['src'] ) ) {
		return $source_opt;
	}

	$base_trav = bws_base_traversal_options();
	$vocab     = bws_fold_wire_vocabulary();
	$offer     = bws_fold_step_offer( $steps, $vocab );

	$tax_rows = array( array( 'value' => '', 'label' => __( 'Select…', 'generateblocks' ) ) );
	if ( function_exists( 'get_taxonomies' ) ) {
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) {
			$tax_rows[] = array(
				'value' => $tax->name,
				'label' => $tax->labels->name ?? $tax->name,
			);
		}
	}

	// STEP 0 root rows. `ref` is a step, not a root, so it is dropped.
	$root_rows = array();
	foreach ( (array) ( $source_opt['src']['options'] ?? array() ) as $row ) {
		if ( 'ref' !== ( $row['value'] ?? '' ) ) {
			$root_rows[] = $row;
		}
	}
	// Registered roots append AFTER the built-ins (see bws_registered_root_rows()).
	$root_rows = array_merge( $root_rows, bws_registered_root_rows( (string) ( $args['family'] ?? '' ) ) );

	$source_opt['src']['type'] = 'bws-src-chain';
	$source_opt['src']['fold'] = array(
		'container'   => 'base',
		'srcRows'     => $root_rows,
		// The root an ABSENT `src` means: shown as the chain's root, stripped back out on
		// commit so the wire is unchanged.
		//
		// Derived from the ROOT rows (what the picker paints), not the unfiltered enum: a
		// value absent from the options paints an unselectable row.
		//
		// Must equal the wire's stripped default; slot-options-build-test.php asserts it.
		// A mismatch is an enum-ordering bug — fix the enum, not this line.
		'defaultRoot' => (string) ( $root_rows[0]['value'] ?? '' ),
		'offer'       => $offer,
		'taxonomies'  => $tax_rows,
		'refOption'   => bws_fold_picker_config( $base_trav['ref'] ),
		'rowsOption'  => bws_fold_picker_config( bws_fold_rows_picker_def() ),
		// The flat keys a commit REPLACES; kept beside the chain they'd store one source
		// two ways.
		'flatAxes'    => $args['flat_axes'] ?? array( 'ref', 'srcTermIn' ),
	);
	// takes_first_usable (ADR 0007): set only when true.
	if ( ! empty( $args['takes_first_usable'] ) ) {
		$source_opt['src']['fold']['takesFirstUsable'] = true;
	}
	// Container-invariant wire vocabulary.
	$source_opt['src']['fold'] = array_merge(
		$vocab,
		$source_opt['src']['fold']
	);

	return $source_opt;
}

/**
 * Keep ONLY the named source values in a src-option definition (allowlist).
 *
 * Use this ALLOWLIST for a CLOSED set that must not inherit future base
 * sources — e.g. `{{call}}` takes
 * `current`/`ref` only, since a `$post_id` function can't consume a non-post source.
 * Rows come from bws_base_source_option(), so labels stay canonical.
 *
 * Order follows $keep. A $keep value with no base row is skipped.
 *
 * @since 1.12.0
 * @param array    $source_opt A bws_base_source_option()-shaped array (key 'src').
 * @param string[] $keep       Source values to retain, in display order.
 * @return array Same shape with src options reduced + reordered to $keep.
 */
function bws_pick_src_values( array $source_opt, array $keep ): array {
	if ( ! isset( $source_opt['src']['options'] ) || ! is_array( $source_opt['src']['options'] ) ) {
		return $source_opt;
	}
	$by_value = array();
	foreach ( $source_opt['src']['options'] as $opt ) {
		$by_value[ $opt['value'] ?? '' ] = $opt;
	}
	$picked = array();
	foreach ( $keep as $value ) {
		if ( isset( $by_value[ $value ] ) ) {
			$picked[] = $by_value[ $value ];
		}
	}
	$source_opt['src']['options'] = $picked;
	return $source_opt;
}

/**
 * Build traversal sub-option definitions for the source dispatch.
 *
 * `ref` — shown when src:ref; the relationship field key for the step.
 *
 * A stored `srcTermIn` is still READ (the chain compiler appends a `terms` step; the
 * fold migration converts it) but has no control. See docs/deprecated-tags-options.md.
 *
 * @since 1.6.0
 * @return array Option definitions keyed by option name.
 */
function bws_base_traversal_options(): array {
	return array(
		'ref'     => array(
			'type'        => 'bws-field-combo',
			'label'       => __( 'Relationship Field Key', 'generateblocks' ),
			'help'        => __( 'ACF relationship or post object field key.', 'generateblocks' ),
			'placeholder' => 'related_posts',
			// The SOURCE-post relationship field. What the sibling KEY picker opens on is
			// owned by `presetKind()` (assets/js/field-combo-control.js); state none of it
			// here. Its own Type filter opens on the reference group (`typeDefault`), which
			// still widens to All for a reference stored as untyped or Text meta.
			// FLAT spelling, so `src:ref` only; a site-rooted relationship is a CHAIN
			// (`src:site;refs,x`).
			'typeDefault' => BWS_FIELD_TYPE_GROUP_REFERENCE,
			'show_if'     => array( 'src' => 'ref' ),
		),
	);
}

/**
 * Text-family FIELD leaf: the `use` (read selector) + `key` (field key) pair.
 *
 * GROUP-PURE LEAF: every key belongs to the canonical SOURCE group, so the caller
 * places the pair at that group's position. Returns enum + control shape ONLY; callers
 * overlay `show_if`, label prefixes and context help. Don't bundle format/fallback keys
 * (multi-group returns are COMPOSERS).
 *
 * Consumers: base `{{text}}`, the `text` template (try_), the {{join}} slot loop, the
 * folded-slot control.
 *
 * NEVER RE-INLINE THIS ENUM AT A CONSUMER — copies drift. A container wanting a
 * DIFFERENT read enum takes a PARAMETER on the twin (bws_build_slot_read_rows()'s
 * `$allow_same`), never its own literal.
 *
 * ONE LEAF PER TAG WITH A READ AXIS (siblings below: content, image, contact). The first
 * value of each leaf's `use` enum IS the tag's stripped default, stated once in
 * BWS_USE_STRIPPED_DEFAULTS (registration-helpers.php) and pinned by
 * use-stripped-default-test.php — never move it alone.
 *
 * `readTag` names the leaf's row in that map for assets/js/use-read-control.js (GB never
 * hands a control filter the tag name). Stamped on the leaf so enum and row can't be
 * mispaired; bws_build_slot_read_rows copies rows, not this key.
 *
 * Carries the FIXED READ: a `fixed` enum row and same-labeled `fixed` input whose value
 * IS the output.
 *
 * @since 1.17.0
 * @since 1.21.0 Carries the `fixed` row and input.
 * @return array { 'use' => array, 'key' => array, 'fixed' => array } — definitions
 *               WITHOUT `show_if` (base overlays `use:not:title`; the template encodes
 *               the same fact declaratively via try_use_no_key_values).
 */
function bws_get_text_field_options(): array {
	$label = __( 'Fixed Text', 'generateblocks' );
	return array(
		'use' => array(
			'type'           => 'select',
			'label'          => __( 'Text Field', 'generateblocks' ),
			'options'        => array(
				array( 'value' => 'key',   'label' => __( 'Meta/Option Field', 'generateblocks' ) ),
				array( 'value' => 'title', 'label' => __( 'Title/Name', 'generateblocks' ) ),
				array( 'value' => 'fixed', 'label' => $label ),
			),
			'_strip_default' => true,
			'readTag'        => 'text',
		),
		'key' => array(
			'type'         => 'bws-field-combo',
			'label'        => __( 'Meta/Option Field Key', 'generateblocks' ),
			'dynamicLabel' => true,
			'help'         => __( 'ACF or meta field key.', 'generateblocks' ),
			'placeholder'  => 'field_name',
		),
		// bws-format-input escapes `:`/`|` so the text survives GB's tag-string round-trip.
		'fixed' => array(
			'type'  => 'bws-format-input',
			'label' => $label,
			'help'  => __( 'Text to show for each result found. Unlike Fallback Text, which only shows when nothing is found, this shows every time.', 'generateblocks' ),
		),
	);
}

/**
 * The content `use` + `key` field-option LEAF — bws_get_text_field_options()'s sibling.
 *
 * Same contract. `show_if` is the caller's overlay (base hides `key` unless `use:key`;
 * try_ via try_use_no_key_values).
 *
 * @since 1.19.0
 * @return array { 'use' => array, 'key' => array } — definitions WITHOUT `show_if`.
 */
function bws_get_content_field_options(): array {
	return array(
		'use' => array(
			'type'           => 'select',
			'label'          => __( 'Content Field', 'generateblocks' ),
			'options'        => array(
				array( 'value' => 'content', 'label' => __( 'Post Content/Term Description', 'generateblocks' ) ),
				array( 'value' => 'key',     'label' => __( 'Meta/Option Field', 'generateblocks' ) ),
				array( 'value' => 'excerpt', 'label' => __( 'Post Excerpt', 'generateblocks' ) ),
			),
			'_strip_default' => true,
			'readTag'        => 'content',
		),
		'key' => array(
			'type'         => 'bws-field-combo',
			'label'        => __( 'Meta/Option Field Key', 'generateblocks' ),
			'dynamicLabel' => true,
			'help'         => __( 'ACF or meta field key. A WYSIWYG or blocks field renders through the content pipeline (shortcodes and blocks execute).', 'generateblocks' ),
			'placeholder'  => 'field_name',
		),
	);
}

/**
 * The image `use` + `key` field-option LEAF — bws_get_text_field_options()'s sibling.
 *
 * Same contract. Base overlays `key` show_if (`use:not:featured`) and gates `use` on
 * `srcTermIn:empty`; try_ derives the `key` overlay from `try_use_no_key_values`.
 *
 * @since 1.19.0
 * @return array { 'use' => array, 'key' => array } — definitions WITHOUT `show_if`.
 */
function bws_get_image_field_options(): array {
	return array(
		'use' => array(
			'type'           => 'select',
			'label'          => __( 'Image Field', 'generateblocks' ),
			'options'        => array(
				array( 'value' => 'key',      'label' => __( 'Meta/Option Field', 'generateblocks' ) ),
				array( 'value' => 'featured', 'label' => __( 'Featured Image/Site Logo', 'generateblocks' ) ),
			),
			'_strip_default' => true,
			'readTag'        => 'image',
		),
		'key' => array(
			'type'         => 'bws-field-combo',
			'label'        => __( 'Meta/Option Field Key', 'generateblocks' ),
			'dynamicLabel' => true,
			'help'         => __( 'ACF or meta field key holding an image (attachment ID or URL).', 'generateblocks' ),
			'placeholder'  => 'image_field',
		),
	);
}

/**
 * The email / phone `use` + `key` + `fixed` field-option LEAF — bws_get_text_field_options()'s
 * sibling for the two contact tags.
 *
 * Key-mode (stripped default) or fixed read; only per-family words differ. `show_if` is
 * the caller's overlay: base hides `key` under fixed and `fixed` outside it.
 *
 * The `fixed` value is finished like the fallback (validated, linked, obfuscated), so
 * its help says only when it shows and what an invalid entry does.
 *
 * @since 1.21.0
 * @param string $tag 'email' or 'phone'.
 * @return array { 'use' => array, 'key' => array, 'fixed' => array } — definitions
 *               WITHOUT `show_if`.
 */
function bws_get_contact_field_options( string $tag ): array {
	$is_email = 'email' === $tag;
	$fixed    = $is_email ? __( 'Fixed Email', 'generateblocks' ) : __( 'Fixed Phone Number', 'generateblocks' );
	return array(
		'use'   => array(
			'type'           => 'select',
			'label'          => $is_email ? __( 'Email Field', 'generateblocks' ) : __( 'Phone Number Field', 'generateblocks' ),
			'options'        => array(
				array( 'value' => 'key',   'label' => __( 'Meta/Option Field', 'generateblocks' ) ),
				array( 'value' => 'fixed', 'label' => $fixed ),
			),
			'_strip_default' => true,
			'readTag'        => $tag,
		),
		'key'   => array(
			'type'         => 'bws-field-combo',
			'label'        => __( 'Meta/Option Field Key', 'generateblocks' ),
			'dynamicLabel' => true,
			'help'         => $is_email
				? __( 'ACF or meta field key holding the email address.', 'generateblocks' )
				: __( 'ACF or meta field key holding the phone number.', 'generateblocks' ),
			'placeholder'  => $is_email ? 'email_field' : 'phone_field',
		),
		'fixed' => array(
			// bws-format-input escapes `:`/`|` so the entry survives GB's tag-string round-trip.
			'type'  => 'bws-format-input',
			'label' => $fixed,
			'help'  => $is_email
				? __( 'Email address to show for each result found. Unlike Fallback Email, which only shows when the field is empty or invalid, this shows every time. Validated as an email; an invalid address shows nothing.', 'generateblocks' )
				: __( 'Phone number to show for each result found. Unlike Fallback Phone Number, which only shows when the field is empty or invalid, this shows every time. Normalized like a stored number; an invalid number shows nothing.', 'generateblocks' ),
		),
	);
}

/**
 * The READ (`use`) enum rows for one numbered slot, derived from a base read definition.
 * The read-axis twin of bws_build_slot_src_rows().
 *
 *   - rows: base `use.options` verbatim. Slot >=2 prepends the `same` (carry-over) row
 *     when $allow_same, the read-axis counterpart of "Same as Previous Source".
 *   - $allow_same is FALSE for COMBINING containers ({{join}}) only because per-slot
 *     handlers aren't built; flip to true when they ship.
 *
 * Rows only: the fold builds the slot's control itself (bws_build_fold_slot_options).
 *
 * Pure (no WP beyond __()); harnessed by slot-options-build-test.php.
 *
 * @since 1.17.0
 * @param int   $n           Slot ordinal (1-based).
 * @param array $base_read   Base `use` definition (e.g. bws_get_text_field_options()['use']).
 * @param bool  $allow_same  When true, slot >=2 gets the `same` row.
 * @return array Option rows. Empty when $base_read carries no options (nothing to select).
 */
function bws_build_slot_read_rows( int $n, array $base_read, bool $allow_same = true ): array {
	$rows = array_values( $base_read['options'] ?? array() );
	// Hardcoded `same` row: un-hardcoding it is FW-43's open residue (docs/future-work.md).
	if ( $rows && $n >= 2 && $allow_same ) {
		array_unshift(
			$rows,
			array( 'value' => 'same', 'label' => __( 'Same as Previous Field', 'generateblocks' ) )
		);
	}
	return $rows;
}

/**
 * Build the FOLDED slot option definitions for a multislot container.
 *
 * One option key per slot — `A`, `B`, … — of type `bws-slot-fold`, whose VALUE carries
 * the slot's whole configuration (grammar: includes/helpers/slot-fold.php).
 *
 * THIS IS WHERE THE CONTROL'S VOCABULARY COMES FROM. GB passes an option's whole config
 * to `generateblocks.editor.tagSpecificControls`, so `fold` carries every enum, label
 * and noun the repeater renders, all DERIVED from the shipped builders.
 * assets/js/slot-fold-control.js hand-authors none of it. Only slot A carries `fold`; a later
 * slot's `foldFrom` names the slot to read it from.
 *
 * CONTAINER SENSITIVITY, all explicit in $args:
 *   - `combining` ({{join}}, {{table}}) seeds a slot with READ UNSET (choosing a field is
 *     the configuration act); SELECTING (`try_*`) seeds `use(same)`. The renderer reads
 *     the flag again for what an absent read MEANS (bws_fold_slot_chain_options).
 *   - `allow_same_read` follows the read twin's flag: `same` appears exactly where the
 *     resolver honors it.
 *   - `steps` is a CAPABILITY list: offer only steps some arm consumes, or the chain
 *     renders nothing. A slot offers what a base tag offers ([I16]).
 *
 * @since 1.17.0
 * @since 1.21.0 $base_fixed (FW-141 02).
 * @since 1.22.0 A container whose slots hang off a tag source leads its root enum with `inherit`
 *        and ships `stepGroup`.
 * @since Unreleased `tag_source`, `unbounded` and `cells` decide this, not the container name.
 * @param array $args {
 *     @type string $container       'join' | 'table' | 'try' (required).
 *     @type string $family          The tag family asking, for the per-family root offering
 *                                   (bws_registered_root_rows()): a try_ template passes its base
 *                                   tag's key. Default '' = none.
 *     @type array  $base_read       Base read definition (e.g. bws_get_text_field_options()['use']).
 *     @type array  $base_key        Base field-key definition (…['key']).
 *     @type array  $base_fixed      Base fixed-text definition (…['fixed']). Omitted
 *                                   when the container has no fixed read, as $base_key.
 *     @type int    $max             Slot ceiling (required).
 *     @type int    $min             Slots always visible. Default 2.
 *     @type bool   $combining       True for join/table. Default true.
 *     @type bool   $same_reads_parent A `same` with nothing before it reads the parent source
 *                              instead of nothing. Default false. @since Unreleased.
 *     @type bool   $tag_source      Slots hang off a source the tag states. Default false.
 *     @type bool   $unbounded       A slot with no stated limit shows everything. Default false.
 *     @type bool   $cells           Slots render as table cells: offers header and style. Default false.
 *     @type bool   $per_slot_use    Container gives each slot its own read axis. Default true.
 *     @type bool   $flat_per_slot_use Whether the LEGACY flat wire had one (the migrators' era fact,
 *                                    TagTemplateRegistry::try_flat_era_per_slot_use()). Default = per_slot_use.
 *     @type bool   $allow_site      Keep `site` in the source enum. Default true.
 *     @type bool   $allow_same_read Offer the read `same` row at slot ≥2. Default false.
 *     @type array  $steps            WIRE step slugs offered as steps, in offer order. Default ['terms'].
 *     @type array  $tag_level       Legacy axes this container owns at TAG level, never per
 *                                   slot (e.g. a try_ template's `limit`). Ships to the
 *                                   editor as the complement, `flatAxes`.
 *     @type string $noun            Slot noun, lower case ("attempt", "field", "column"). Drives
 *                                   BOTH the Add button and the panel header ("Attempt A");
 *                                   deliberately no separate label parameter.
 *     @type bool   $takes_first_usable Collapsing capability (ADR 0007): the editor hides
 *                                   the step limit control and the field note's
 *                                   several-results clause. Default false.
 *     @type bool   $reads           The container's slot read is a datetime read LIST
 *                                   (`try_per_slot_reads`, TagTemplateRegistry). Ships as the
 *                                   `perSlotReads` flag the grammar twin is told, because nothing in a
 *                                   value says so, and as `readsOption`, the definition of the read
 *                                   control each slot card mounts. Default false.
 * }
 * @return array Option definitions keyed by SLOT ORDINAL — `A`..`bws_slot_ordinal($max)`.
 *               The key IS the wire spelling (`B:`), so nothing downstream translates.
 */
function bws_build_fold_slot_options( array $args ): array {
	$container       = (string) ( $args['container'] ?? 'join' );
	$max             = (int) ( $args['max'] ?? 5 );
	$min             = (int) ( $args['min'] ?? 2 );
	$combining       = isset( $args['combining'] ) ? (bool) $args['combining'] : bws_fold_is_combining( $container );
	$per_slot_use    = ! isset( $args['per_slot_use'] ) || (bool) $args['per_slot_use'];
	$flat_per_slot_use = isset( $args['flat_per_slot_use'] ) ? (bool) $args['flat_per_slot_use'] : $per_slot_use;
	$allow_site      = ! isset( $args['allow_site'] ) || (bool) $args['allow_site'];
	$allow_same_read = ! empty( $args['allow_same_read'] );
	$tag_source      = ! empty( $args['tag_source'] );
	$steps            = $args['steps'] ?? array( 'terms' );
	$base_read       = $args['base_read'] ?? array();
	$base_key        = $args['base_key'] ?? array();
	$base_fixed      = $args['base_fixed'] ?? array();
	$noun            = (string) ( $args['noun'] ?? '' );

	// ONE noun drives the Add button (`+ Add attempt`) and the header (`Attempt A`); the
	// header pattern is DERIVED here. `%s` is the slot ORDINAL — also its option key and
	// `%A` format token, so header, wire and format string name a slot alike.
	$label_pattern = __( 'Slot %s', 'generateblocks' );
	if ( '' !== $noun ) {
		$first         = function_exists( 'mb_substr' ) ? mb_substr( $noun, 0, 1 ) : substr( $noun, 0, 1 );
		$rest          = function_exists( 'mb_substr' ) ? mb_substr( $noun, 1 ) : substr( $noun, 1 );
		$upper         = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $first ) : strtoupper( $first );
		$label_pattern = $upper . $rest . ' %s';
	}

	$base_src  = bws_base_source_option();
	$base_trav = bws_base_traversal_options();
	$vocab     = bws_fold_wire_vocabulary();
	$offer     = bws_fold_step_offer( $steps, $vocab );

	// Source enum through the SLOT twin (shipped `site` filter and `same` row). Slot 1
	// gets the plain list, slot ≥2 adds `same`.
	//
	// `ref` is RESPELLED to the wire slug `refs` (a fanning STEP at position 0), so the
	// picker value IS the stored slug and nothing translates.
	//
	// The row takes the STEP's label, not the flat enum's: the flat `ref` source reads posts
	// only, while the step lands on whatever its qualifier states.
	$respell = static function ( array $rows ) use ( $vocab ): array {
		foreach ( $rows as &$row ) {
			if ( 'ref' === ( $row['value'] ?? '' ) ) {
				$row['value'] = 'refs';
				$row['label'] = $vocab['steps']['refs']['label'] ?? $row['label'];
			}
		}
		return $rows;
	};
	$src_rows            = $respell( bws_build_slot_src_rows( 1, $base_src, $allow_site ) );
	$src_rows_with_same  = $respell( bws_build_slot_src_rows( 2, $base_src, $allow_site ) );
	// Registered roots (see bws_registered_root_rows()); ungated by `$allow_site`.
	$registered_roots    = bws_registered_root_rows( (string) ( $args['family'] ?? '' ) );
	$src_rows            = array_merge( $src_rows, $registered_roots );
	$src_rows_with_same  = array_merge( $src_rows_with_same, $registered_roots );

	// A slot under a tag source hangs off it, so the root an absent chain means is the PARENT's
	// source. `inherit` is PREPENDED because `defaultRoot`
	// below derives from the lead row and that is what makes it the default.
	if ( $tag_source ) {
		$inherit_row        = array( 'value' => BWS_FOLD_INHERIT_ROOT, 'label' => __( 'Tag Source', 'generateblocks' ) );
		$src_rows           = array_merge( array( $inherit_row ), $src_rows );
		$src_rows_with_same = array_merge( array( $inherit_row ), $src_rows_with_same );
	}

	// Read enum through the read twin (rows only). COMBINING adds an unset row: absent
	// there means UNCONFIGURED (slot skipped). In a selecting container absent IS the
	// first row's stripped default, so no extra row.
	$read_rows           = bws_build_slot_read_rows( 1, $base_read, false );
	$read_rows_with_same = bws_build_slot_read_rows( 2, $base_read, $allow_same_read );
	if ( $combining ) {
		$unset_row           = array( 'value' => '', 'label' => __( 'Select…', 'generateblocks' ) );
		$read_rows           = array_merge( array( $unset_row ), $read_rows );
		$read_rows_with_same = array_merge( array( $unset_row ), $read_rows_with_same );
	}

	// Public taxonomies for a `terms` step, read here (not the REST store) so the enum
	// arrives with the definition.
	$tax_rows = array( array( 'value' => '', 'label' => __( 'Select…', 'generateblocks' ) ) );
	if ( function_exists( 'get_taxonomies' ) ) {
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) {
			$tax_rows[] = array(
				'value' => $tax->name,
				'label' => $tax->labels->name ?? $tax->name,
			);
		}
	}

	$fold = array(
		'container'        => $container,
		'combining'        => $combining,
		'perSlotUse'       => $per_slot_use,
		'flatPerSlotUse'   => $flat_per_slot_use,
		'min'              => $min,
		'max'              => $max,
		'noun'             => $noun,
		'srcRows'          => $src_rows,
		'srcRowsWithSame'  => $src_rows_with_same,
		// The root an absent chain means on slot 1, from the enum's lead row. Displayed,
		// never left `''`: an unmatched value paints the first row as an unselectable
		// phantom. Slot ≥2's absence is `same` (writeChainAt materializes it).
		'defaultRoot'      => (string) ( $src_rows[0]['value'] ?? '' ),
		'offer'            => $offer,
		'readRows'         => $read_rows,
		'readRowsWithSame' => $read_rows_with_same,
		'readLabel'        => $base_read['label'] ?? '',
		// Read-axis twin of `defaultRoot`; matches the render seam's
		// `bws_fold_empty_carry( $default_use )`. Combining's lead row is the unset row,
		// so this is '' there with no branch.
		'defaultRead'      => (string) ( $read_rows[0]['value'] ?? '' ),
		'taxonomies'       => $tax_rows,
		'refOption'        => bws_fold_picker_config( $base_trav['ref'] ),
		// LEGACY per-slot axes, so mount migrator and control fold/delete exactly the
		// converter's keys. Via bws_fold_slot_flat_axes (owner of the tag-level
		// subtraction); a hand-kept list deletes tag-level `limit`/`key`.
		'flatAxes'         => function_exists( 'bws_fold_slot_flat_axes' )
			? bws_fold_slot_flat_axes( (array) ( $args['tag_level'] ?? array() ) )
			: array(),
	);
	// Container-invariant wire vocabulary.
	$fold = array_merge( $vocab, $fold );
	// The heading over the steps that START from the lead root, where it is not the control's
	// own ("Starting from Current Context"): a tag source.
	if ( $tag_source ) {
		$fold['tagSource'] = true;
		$fold['stepGroup'] = __( 'Starting from Tag Source', 'generateblocks' );
	}
	// A `same` with nothing before it reads the parent (bws_fold_empty_carry()'s $has_parent).
	if ( ! empty( $args['same_reads_parent'] ) ) {
		$fold['sameReadsParent'] = true;
	}
	// SET ONLY WHEN TRUE: a slot here shows everything its source finds.
	if ( ! empty( $args['unbounded'] ) ) {
		$fold['unbounded'] = true;
	}
	// The `header` token is shared grammar, but a <th> means nothing in a {{join}} or try_
	// slot, so only a slot that renders as cells is offered the control.
	if ( ! empty( $args['cells'] ) ) {
		$fold['headerOption'] = array(
			'label'      => __( 'Header', 'generateblocks' ),
			// The field-label action beneath the field picker (slot-fold-control.js labelAction()).
			/* translators: %s: the picked field's label. */
			'labelApply' => __( 'Use "%s" as the column header', 'generateblocks' ),
			'help'       => __( 'Text for the heading cell of this column.', 'generateblocks' ),
		);
		// A column also takes `width(…)` and the six text tokens, which only a table renders.
		// The control draws the fields (assets/js/table-style-control.js); this is the flag.
		$fold['styleOption'] = true;
	}

	// OMITTED, not empty, when there's no per-slot key: JS `[]` is TRUTHY and renders an
	// unlabeled key picker.
	if ( ! empty( $base_key ) ) {
		$fold['keyOption'] = bws_fold_picker_config( $base_key );
	}
	if ( ! empty( $base_fixed ) ) {
		$fold['fixedOption'] = bws_fold_picker_config( $base_fixed );
	}
	// `rows` step picker; always shipped or the combo is unlabeled.
	$fold['rowsOption'] = bws_fold_picker_config( bws_fold_rows_picker_def() );
	// takes_first_usable (ADR 0007): SET ONLY WHEN TRUE, keeping other fold configs unchanged.
	if ( ! empty( $args['takes_first_usable'] ) ) {
		$fold['takesFirstUsable'] = true;
	}
	// A datetime read list per slot: SET ONLY WHEN TRUE, like the flag above.
	if ( ! empty( $args['reads'] ) ) {
		$fold['perSlotReads'] = true;
		// The read control each slot card mounts (assets/js/datetime-read-control.js) is the base
		// tag's own, so it is handed the base tag's own definition. The one label only a slot has
		// is the row that reuses the previous slot's reads, offered from slot B.
		if ( function_exists( 'bws_get_datetime_reads_option' ) ) {
			$fold['readsOption'] = array_merge(
				bws_get_datetime_reads_option(),
				array( 'sameLabel' => __( 'Same as Previous Slot', 'generateblocks' ) )
			);
		}
	}

	$options = array();
	for ( $n = 1; $n <= $max; $n++ ) {
		// ORDINAL in the label (not the number): wire `B:…`, header "Slot B", token `%B`.
		$ordinal                = bws_slot_ordinal( $n );
		$options[ $ordinal ] = array(
			'type'  => 'bws-slot-fold',
			/* translators: %s: slot ordinal (A, B, …) */
			'label' => sprintf( $label_pattern, $ordinal ),
		);
		// The config is identical on every slot and the registry goes whole to the editor and to
		// AI clients, so it rides once: slot A carries it, each later slot names the slot that does.
		if ( 1 === $n ) {
			$options[ $ordinal ]['fold'] = $fold;
		} else {
			$options[ $ordinal ]['foldFrom'] = bws_slot_ordinal( 1 );
		}
	}
	return $options;
}

/**
 * The source (`src`) enum rows for one numbered slot, derived from the base source
 * definition. Pure (no WP beyond __()); harnessed by slot-options-build-test.php.
 *
 *   - `site` is filtered out by DEFAULT; $allow_site re-allows it (email/phone, where
 *     site is the canonical contact fallback).
 *   - Slot >=2 prepends `same`.
 *
 * Rows only: the fold builds the slot's control itself (bws_build_fold_slot_options),
 * which also respells `ref` to its wire slug.
 *
 * @since 1.11.0
 * @param int   $n          Slot ordinal (1-based).
 * @param array $base_src   bws_base_source_option() result.
 * @param bool  $allow_site When true, keep `site` in the src list (per-template
 *                          opt-in, gated on the resolver site arm). Default false.
 * @return array Option rows.
 */
function bws_build_slot_src_rows( int $n, array $base_src, bool $allow_site = false ): array {
	$rows = array_values( $base_src['src']['options'] ?? array() );
	if ( ! $allow_site ) {
		$rows = array_values( array_filter(
			$rows,
			static function ( $o ) {
				return 'site' !== ( $o['value'] ?? '' );
			}
		) );
	}
	if ( $n >= 2 ) {
		array_unshift(
			$rows,
			array( 'value' => 'same', 'label' => __( 'Same as Previous Source', 'generateblocks' ) )
		);
	}
	return $rows;
}

// ===============================================
// SOURCE DISPATCH
// ===============================================

/**
 * Resolve the target post ID from the `src` option.
 *
 * THIN WRAPPER over the source factory + traversal engine for POST-SEMANTIC callers
 * (datetime, {{call}}/fn, try_ slots) that want a single POST id | false. The
 * value-list seam (bws_resolve_field_values) does not use it.
 *
 * bws_resolve_base_source (L1: loop → ambient term → current post) + REF-ONLY steps
 * (bws_wrapper_ref_steps) through bws_run_traversal, collapsed to the FIRST post id.
 * A non-post base (term ambient, meta_row) yields false, never a term/row id as a post id.
 *
 * REF-ONLY: NEVER assembles a `srcTermIn` step. Using bws_field_values_assemble_steps()
 * here would end the chain on a term and collapse to false.
 *
 * @since 1.6.0
 * @since 1.14.0 Rewired to the source factory + traversal engine; ref-only steps.
 * @param array  $options  Tag options from GenerateBlocks.
 * @param object $instance Block instance.
 * @return int|false Resolved post ID, or false if unresolvable.
 */
function bws_resolve_post_by_source( array $options, $instance ) {
	if ( ! function_exists( 'bws_resolve_base_source' )
		|| ! function_exists( 'bws_run_traversal' )
		|| ! function_exists( 'bws_first_post_id_from_sources' ) ) {
		return false;
	}

	$base    = bws_resolve_base_source( $options, $instance );
	$steps   = bws_wrapper_ref_steps( $options );
	$sources = bws_run_traversal( array( $base ), $steps );

	return bws_first_post_id_from_sources( $sources );
}

// ===============================================
// TERM-AMBIENT DISPATCH
// ===============================================

/**
 * Read a base tag's source: THE STEPS EVERY BASE FAMILY RUNS, once, in one order.
 *
 * Every base resolve seam (text, content, title, permalink, image, datetime) and both
 * {{table}} sites call this, then branch on the record; none runs the steps by hand.
 * THE STEP ORDER IS OWNED HERE:
 *
 * 1. Parse the chain (bws_base_src_resolution()), unless the caller passes $res.
 * 2. The factory (bws_resolve_base_source()), handed the parse's root. A `site` resolution
 *    skips it: the base is `{kind:site}`, which is the factory's own answer, without the
 *    ambient-signal capture. Families return their site read before reading `refused`.
 * 3. bws_base_settle_kind(), then bws_base_read_refused() against $serves.
 * 4. bws_base_ambient_analog(), handed the UNSETTLED kind — only when not refused and
 *    $ambient_tag is given. A refused read never asks it, so `ambient` is null there.
 *
 * NO function_exists() GUARD: traversal-pipeline.php and slot-fold-compile.php load before
 * this file, and a guard would hide a refusal (see bws_base_read_refused()).
 *
 * @since 1.26.0
 * @param array       $options     Tag options.
 * @param object|null $instance    GB tag instance.
 * @param array       $serves      Wire kinds this family serves beyond the always-served
 *                                 set (bws_base_read_refused()'s $serves).
 * @param string|null $ambient_tag The tag the ambient seam answers for; null → not asked.
 * @param array|null  $res         A resolution the caller already parsed; null → parse.
 * @param array|null  $signals     Injected ambient signals (the factory's); null → live.
 * @return array{res:array, base:array, refused:bool, ambient:?array} `res` is settled.
 */
function bws_base_read_source( array $options, $instance, array $serves, ?string $ambient_tag, ?array $res = null, $signals = null, ?array $bound = null ): array {
	$res       = $res ?? bws_base_src_resolution( $options );
	$wire_kind = (string) $res['kind'];
	// A bound source is the start already resolved: the chain's steps run from it.
	$base      = $bound ?? ( 'site' === $wire_kind
		? array( 'kind' => 'site' )
		: bws_resolve_base_source( $options, $instance, $signals, (string) $res['root'] ) );
	$res       = bws_base_settle_kind( $res, $base );
	// A bound site with no steps is a site read, which settling does not name.
	if ( null !== $bound && 'site' === ( $bound['kind'] ?? '' ) && 'render_time' === $wire_kind ) {
		$res['kind'] = 'site';
	}
	$refused   = bws_base_read_refused( $res, $base, $serves );
	$ambient   = ( $refused || null === $ambient_tag )
		? null
		: bws_base_ambient_analog( $ambient_tag, $base, $options, $instance, $wire_kind );

	return array(
		'res'     => $res,
		'base'    => $base,
		'refused' => $refused,
		'ambient' => $ambient,
	);
}

/**
 * Whether a base family reads this tag through its repeater-ROW arm.
 *
 * THE ROW ARM'S DISPATCH AXIS, owned here; the arms ask this and name no axis of their own.
 * True in two cases: the WIRE asks for rows (`src:rows,…`), or a bare tag (wire
 * `render_time`, a root-only chain) stands in a query loop's repeater row (the factory's
 * `meta_row` base, step 2d). Any other wire with a row base is a chain stepping OUT of the
 * row (`src:refs,lead_ref`), which the wire's own arm runs: dispatching on the base kind
 * alone would send it to the row arm and lose the step (fold-test-matrix.md §F9c).
 *
 * @since 1.26.0
 * @param array $res  The settled resolution (bws_base_read_source()'s `res`).
 * @param array $base The factory's base (bws_base_read_source()'s `base`).
 * @return bool True when the row arm reads this tag.
 */
function bws_base_reads_rows( array $res, array $base ): bool {
	$wire = (string) ( $res['kind'] ?? '' );
	return 'meta_row' === $wire || ( 'render_time' === $wire && 'meta_row' === ( $base['kind'] ?? '' ) );
}

/**
 * Whether a row arm that read nothing states the fallback into its own value.
 *
 * True for a bare tag in a query loop's row only: its fallback is part of the value, so
 * the editor preview shows it too. An empty `rows` chain is left to its shell.
 *
 * @since 1.26.0
 * @param string $value The row arm's value.
 * @param array  $res   The settled resolution (bws_base_read_source()'s `res`).
 * @return bool True when the arm states the fallback.
 */
function bws_base_row_states_fallback( string $value, array $res ): bool {
	return '' === $value && 'render_time' === ( $res['kind'] ?? '' );
}

/**
 * What this tag's source chain RESOLVES TO — the base callbacks' dispatch axis.
 *
 * Shim over bws_fold_src_resolution(). Every base arm asks this instead of comparing
 * `$options['src']` or reading `srcTermIn`, so chain- and flat-spelled sources take the
 * SAME arm.
 *
 * NO FALLBACK, deliberately: slot-fold-compile.php loads before any tag registers, and
 * a compiler-absent branch would be an unexercised copy of the dispatch.
 *
 * @since 1.17.0
 * @param array $options Tag options.
 * @return array{root:string, kind:string, fans:bool} See bws_fold_chain_resolution().
 */
function bws_base_src_resolution( array $options ): array {
	return bws_fold_src_resolution( $options );
}

/**
 * The wire kinds EVERY base family serves, whatever arms it has.
 *
 * `post` is every family's tail; `render_time` is the ambient root whose kind the wire
 * can't know. Refusing either would refuse the bare tag.
 *
 * `term` IS HERE ON A CONDITION: every caller of bws_base_read_refused() is a
 * `cross-source` family (text, content, title, permalink, image, datetime_single,
 * datetime_range), which means the post/term pair by definition (CONTEXT.md I1).
 * **The day a non-cross-source family (e.g. a post-only one like {{call}}) calls
 * bws_base_read_refused(), move `term` out of here and into that family's $serves**,
 * or it reads the ambient post off a `src:terms,…` chain.
 *
 * @since 1.21.0
 */
const BWS_BASE_WIRE_KINDS_ALWAYS_SERVED = array( 'post', 'render_time', 'term' );

/**
 * Whether a base arm must REFUSE this tag rather than read anything (GH #75/#76/#109).
 *
 * THE ARMS' REFUSAL TEST — one call per arm, the only place a base callback compares a
 * refusal. What each refusal MEANS is owned elsewhere (bws_fold_chain_resolution() for
 * the chain kind, BWS_SOURCE_KIND_UNRESOLVED for the factory's).
 *
 * THREE DISJOINT REFUSALS, ONE TEST: the root named a source this render can't use; a
 * later step named unrecognized vocabulary (a root is not a step — [I14]); the chain
 * resolves to a kind this FAMILY has no arm for. All three: the read does not happen.
 *
 * THE UNSERVED-KIND REFUSAL'S AXIS IS HERE: a wire kind is refused unless it is in
 * BWS_BASE_WIRE_KINDS_ALWAYS_SERVED or the call site's $serves. Default-refuse,
 * opt-in-to-serve, so a new wire kind (or a family dropping a branch) renders empty
 * instead of leaking. Serve-by-default leaked: `{{title src:rows,team_members}}`
 * printed the page's own title. `site` is deliberately absent: the base families return
 * their site read before reading this answer, and {{table}} lists `site` in its own $serves.
 *
 * NOT at bws_base_post_id_from_source() / bws_base_post_first_usable(): those step off
 * the factory's base, so a chain whose own steps were dropped still lands on the base's
 * post there.
 *
 * Each arm: no read, its own empty path, stated fallback fires. Refusing ≠ reading
 * nothing — [I15] ("an ambient read must be SPELLED, never reached by fallback"). The
 * arms' catch-all does the SINGULAR read off that base, the ambient entity — a plausible
 * value from an entity the wire never named, worse than empty.
 *
 * So the test runs AFTER THE FACTORY, above the cores. The cores themselves read nothing
 * on a falsy id, inside a query loop too (bws_read_field()); they cannot tell a
 * refusal from a chain that reached nothing, and need not.
 *
 * NO defined()/function_exists() GUARD, here or at any call site: traversal-pipeline.php
 * loads first, and a guard would make the refusal vanish silently, returning the wrong
 * entity's value. A fatal is the honest answer (same posture as
 * bws_post_excerpt_core()'s unguarded context swap).
 *
 * @since 1.17.0
 * @since 1.21.0 The unserved-kind refusal and its $serves list.
 * @param array $res    A bws_base_src_resolution() result (the CHAIN's answer).
 * @param array $base   A bws_resolve_base_source() result (the FACTORY's).
 * @param array $serves Wire kinds this family branches beyond the always-served set —
 *                      `meta_row` at the two families with a row arm, today's only use.
 * @return bool True when no arm may read this tag.
 */
function bws_base_read_refused( array $res, array $base, array $serves = array() ): bool {
	if ( '' === ( $res['kind'] ?? '' ) ) {
		return true;
	}
	if ( BWS_SOURCE_KIND_UNRESOLVED === ( $base['kind'] ?? '' ) ) {
		return true;
	}
	return ! in_array( (string) $res['kind'], array_merge( BWS_BASE_WIRE_KINDS_ALWAYS_SERVED, $serves ), true );
}

/**
 * Settle a chain's kind that only render can name — applied right after the factory (bws_base_read_source()).
 *
 * A chain stepped off an ambient root by a kind-preserving step (`current;parent`) reports
 * BWS_FOLD_KIND_SETTLES_AT_RENDER: stepped, so not `render_time` (whose ambient shortcut would
 * silently drop the step, GH #109), yet post-or-term depends on the request. The factory has
 * already decided that, so the marker becomes the factory's kind when every family serves it
 * (BWS_BASE_WIRE_KINDS_ALWAYS_SERVED), and any other base becomes `''`, which
 * bws_base_read_refused() refuses. Every other kind is returned untouched. Applied BEFORE the
 * refusal test; an arm that forgets it still refuses, because the marker is in no served list.
 *
 * @since 1.23.0
 * @param array $res  A bws_base_src_resolution() result.
 * @param array $base A bws_resolve_base_source() result.
 * @return array The same resolution, its `kind` settled.
 */
function bws_base_settle_kind( array $res, array $base ): array {
	if ( BWS_FOLD_KIND_SETTLES_AT_RENDER === ( $res['kind'] ?? '' ) ) {
		$base_kind   = (string) ( $base['kind'] ?? '' );
		$res['kind'] = in_array( $base_kind, BWS_BASE_WIRE_KINDS_ALWAYS_SERVED, true ) ? $base_kind : '';
	}
	return $res;
}

/**
 * The tag's STATED fallback, rendered — or '' when the author stated none.
 *
 * One owner for the text-shaped fallback emit; never re-inline at a call site. A caller that
 * holds a resolved id (a core's empty-read fallback) merges it into $options first, exactly as
 * it would for bws_gb_tag_output(). {{image}}: bws_image_stated_fallback; {{datetime_*}}:
 * bws_handle_date_time_fallback().
 *
 * @since 1.17.0
 * @param array  $options  Tag options.
 * @param object $instance GB tag instance.
 * @return string The rendered fallback, or ''.
 */
function bws_base_stated_fallback( array $options, $instance ): string {
	$fallback = sanitize_text_field( $options['fallback'] ?? '' );
	return '' !== $fallback
		? (string) bws_gb_tag_output( $fallback, $options, $instance )
		: '';
}

/**
 * The FIXED read: the author's `fixed` text, finished as a text read — or ''.
 *
 * Reads nothing. Text arms call it only once they hold a resolved source, so it shows
 * once per source and an unresolved source still renders empty (fallback fires).
 * Sanitized like bws_base_stated_fallback(), then GB's text transforms apply.
 *
 * @since 1.21.0
 * @param array  $options  Tag options.
 * @param object $instance GB tag instance.
 * @return string The rendered text, or ''.
 */
function bws_fixed_text_read( array $options, $instance ): string {
	$text = sanitize_text_field( $options['fixed'] ?? '' );
	return '' !== $text
		? (string) bws_gb_tag_output( $text, $options, $instance )
		: '';
}

/**
 * Collapse a base source to the callback's POST id via ref-only steps.
 *
 * bws_resolve_post_by_source() for an already-resolved base, so the callback pays one
 * factory call. NEVER srcTermIn (the callback's $tax branch owns it).
 *
 * @since 1.14.0
 * @param array $base    Base resolved source.
 * @param array $options Tag options.
 * @return int|false First post id, or false.
 */
function bws_base_post_id_from_source( array $base, array $options ) {
	if ( ! function_exists( 'bws_run_traversal' ) || ! function_exists( 'bws_first_post_id_from_sources' ) ) {
		return bws_first_post_id_from_sources( array( $base ) );
	}
	$sources = bws_run_traversal( array( $base ), bws_wrapper_ref_steps( $options ) );
	return bws_first_post_id_from_sources( $sources );
}

/**
 * The resolved SOURCES a base tag's chain produces, filtered to one KIND.
 *
 * The plural read behind every list arm. Runs the WHOLE compiled chain (not the
 * wrapper's ref-only run): the arm already knows what it resolves to, so a `terms` step
 * after `refs` must not be dropped (fold matrix §F9.3).
 *
 * Document order (engine appends, never sorts). Caller slices to `limit`, joins with `sep`.
 *
 * `$ignore_limits`: the collapsing-tag read (ADR 0007) — unbounded fan, every step
 * limit stripped.
 *
 * SOURCES, NOT IDS: a repeater row has a `row` array and no id, so the row arm reads
 * here; entity arms use bws_base_source_ids_of_kind().
 *
 * @since 1.21.0 Split out of bws_base_source_ids_of_kind(), which maps over it.
 * @param array  $base          Base resolved source.
 * @param array  $options       Tag options.
 * @param string $kind          Resolved-source kind to keep ('post'|'term'|'meta_row'|…).
 * @param bool   $ignore_limits Compile the chain with every step limit stripped.
 * @return array[] Resolved sources in document order (may be empty).
 */
function bws_base_sources_of_kind( array $base, array $options, string $kind, bool $ignore_limits = false ): array {
	if ( ! function_exists( 'bws_run_traversal' ) || ! function_exists( 'bws_field_values_assemble_steps' ) ) {
		return array();
	}
	$sources = bws_run_traversal( array( $base ), bws_field_values_assemble_steps( $options, $ignore_limits ) );
	$kept    = array();
	foreach ( $sources as $src ) {
		if ( is_array( $src ) && $kind === ( $src['kind'] ?? '' ) ) {
			$kept[] = $src;
		}
	}
	return $kept;
}

/**
 * Ids of the resolved sources a base tag's chain produces, filtered to one KIND.
 *
 * bws_base_sources_of_kind() mapped to ids, `id <= 0` dropped.
 *
 * @since 1.14.0
 * @since 1.17.0 Compiles the whole chain and takes a $kind; was ref-only steps.
 * @since 1.18.0 $ignore_limits threaded to the compile (collapsing tags).
 * @since 1.21.0 A map over bws_base_sources_of_kind().
 * @param array  $base          Base resolved source.
 * @param array  $options       Tag options.
 * @param string $kind          Resolved-source kind to keep ('post'|'term'|…).
 * @param bool   $ignore_limits Compile the chain with every step limit stripped.
 * @return int[] Entity ids in document order (may be empty).
 */
function bws_base_source_ids_of_kind( array $base, array $options, string $kind, bool $ignore_limits = false ): array {
	$ids = array();
	foreach ( bws_base_sources_of_kind( $base, $options, $kind, $ignore_limits ) as $src ) {
		$id = (int) ( $src['id'] ?? 0 );
		if ( $id > 0 ) {
			$ids[] = $id;
		}
	}
	return $ids;
}

/**
 * Collapse a base source to the FULL post-id LIST — every fanned-out target, for list mode.
 *
 * @since 1.14.0
 * @since 1.18.0 $ignore_limits (collapsing tags — the whole fan, no step limits).
 * @param array $base          Base resolved source.
 * @param array $options       Tag options.
 * @param bool  $ignore_limits Compile the chain with every step limit stripped.
 * @return int[] Post ids in document order (may be empty).
 */
function bws_base_post_ids_from_source( array $base, array $options, bool $ignore_limits = false ): array {
	return bws_base_source_ids_of_kind( $base, $options, 'post', $ignore_limits );
}

/**
 * The TERM ids a base tag's chain resolves to — the term arm's read.
 *
 * Through the engine, so flat `srcTermIn` and chain `terms,<tax>` read the same terms.
 *
 * A relationship step BEFORE the term step FANS (no first-post collapse):
 * `src:ref|ref:x|srcTermIn:y|limit:3` yields terms from every ref'd post. Deliberate;
 * pinned by fold-test-matrix.md §F9.6.
 *
 * @since 1.17.0
 * @since 1.18.0 $ignore_limits (collapsing tags — the whole fan, no step limits).
 * @param array $base          Base resolved source.
 * @param array $options       Tag options.
 * @param bool  $ignore_limits Compile the chain with every step limit stripped.
 * @return int[] Term ids in document order (may be empty).
 */
function bws_base_term_ids_from_source( array $base, array $options, bool $ignore_limits = false ): array {
	return bws_base_source_ids_of_kind( $base, $options, 'term', $ignore_limits );
}

/**
 * The FIRST usable post's read, off a base tag's whole chain (ADR 0007, [I19]).
 *
 * The collapsing callbacks' POST route: the unbounded fan arrives gated
 * (bws_is_source_usable owns the criterion); bws_read_bounded_sources() at n = 1 reads the
 * FIRST source only, even if empty. Does NOT search past an empty field — selection is
 * field-independent (ADR 0007). An EMPTY fan still calls the reader once, with a falsy
 * id: the post cores read nothing on one, inside a query loop too, and state the tag's
 * fallback from there when they are handed one.
 *
 * @since 1.18.0
 * @param array    $base    Base resolved source.
 * @param array    $options Tag options.
 * @param callable $read    fn( int|false $post_id ): string — one candidate's read.
 * @return string First usable read, or ''.
 */
function bws_base_post_first_usable( array $base, array $options, callable $read ): string {
	$ids   = bws_base_post_ids_from_source( $base, $options, true );
	$found = $ids
		? bws_read_bounded_sources( $ids, $read, 1 )
		: bws_read_bounded_sources( array( bws_base_post_id_from_source( $base, $options ) ), $read, 1 );
	return $found ? (string) $found[0] : '';
}

/**
 * The FIRST usable term's read — the term-route twin. Reads the first gated term
 * only (WP's own term ordering, passed through); no search past an empty field.
 *
 * @since 1.18.0
 * @param array    $base    Base resolved source.
 * @param array    $options Tag options.
 * @param callable $read    fn( int $term_id ): string — one candidate's read.
 * @return string First usable read, or ''.
 */
function bws_base_term_first_usable( array $base, array $options, callable $read ): string {
	$found = bws_read_bounded_sources( bws_base_term_ids_from_source( $base, $options, true ), $read, 1 );
	return $found ? (string) $found[0] : '';
}

/**
 * The USER ids a base tag's chain resolves to — the user arm's read, the twin of
 * bws_base_term_ids_from_source().
 *
 * @since 1.28.0
 * @param array $base          Base resolved source.
 * @param array $options       Tag options.
 * @param bool  $ignore_limits Compile the chain with every step limit stripped.
 * @return int[] User ids in document order (may be empty).
 */
function bws_base_user_ids_from_source( array $base, array $options, bool $ignore_limits = false ): array {
	return bws_base_source_ids_of_kind( $base, $options, 'user', $ignore_limits );
}

/**
 * A list tag's USER arm: every user the chain lands on, read through the user analog and
 * collected (limit, sep, per-item link) the way the term arm collects.
 *
 * A family that has no user read (`permalink` and the datetime tags) never reaches an arm for
 * this kind: it does not list `user` in its $serves, so bws_base_read_refused() refuses first.
 *
 * @since 1.28.0
 * @param string $tag      `title` or `text`.
 * @param array  $base     Base resolved source.
 * @param array  $options  Tag options.
 * @param object $instance GB tag instance.
 * @return array bws_collect_value_list()'s result.
 */
function bws_base_user_collect_list( string $tag, array $base, array $options, $instance ): array {
	return bws_collect_value_list(
		bws_base_user_ids_from_source( $base, $options ),
		static function ( $uid, array $item_opts ) use ( $tag, $instance ) {
			return array(
				'value' => bws_base_user_analog_read( $tag, (int) $uid, $item_opts, $instance ),
				'link'  => array( 'kind' => 'user', 'id' => (int) $uid ),
			);
		},
		$options
	);
}

/**
 * The FIRST usable user's read — the user-route twin of bws_base_term_first_usable(), for the
 * collapsing tags (`content`, `image`). Reads the first gated user only; no search past an
 * empty field.
 *
 * @since 1.28.0
 * @param string $tag      `content` or `image`.
 * @param array  $base     Base resolved source.
 * @param array  $options  Tag options.
 * @param object $instance GB tag instance.
 * @return string First usable read, or ''.
 */
function bws_base_user_first_usable( string $tag, array $base, array $options, $instance ): string {
	$found = bws_read_bounded_sources(
		bws_base_user_ids_from_source( $base, $options, true ),
		static fn( $uid ) => bws_base_user_analog_read( $tag, (int) $uid, $options, $instance ),
		1
	);
	return $found ? (string) $found[0] : '';
}

/**
 * Read a base tag's TERM analog on a term archive (CONTEXT.md I1).
 *
 * Each base tag at its DEFAULT `use` yields the term's intrinsic analog; `use:key` (and
 * text's key-default) reads term meta. Same term cores as the explicit term-step branch.
 *
 *   title   → term name           (bws_term_title_core)
 *   text    → use:title ? name : keyed term field  (title vs custom_text core)
 *   content → use:key  ? keyed term field : term description
 *   permalink → term URL          (bws_term_permalink_core)
 *   image   → HONEST GAP (#29): no intrinsic term image analog. A key reads a
 *             term image field; with no key + no fallback → empty. A configured
 *             Media Library fallback still applies (bws_term_custom_image_core owns
 *             the no-key→fallback path), keeping standalone == try_image slot.
 *
 * @since 1.14.0
 * @param string $tag     One of text|content|title|permalink|image.
 * @param int    $term_id Ambient term id.
 * @param array  $options Tag options (use, key, fallback, …).
 * @param object $instance GB instance.
 * @return string Rendered analog value ('' on miss/gap).
 */
function bws_base_term_analog_read( string $tag, int $term_id, array $options, $instance ): string {
	if ( ! $term_id ) {
		return '';
	}
	switch ( $tag ) {
		case 'title':
			return bws_term_title_core( $term_id, $options, $instance );

		case 'text':
			return bws_try_text_term_dispatch( $term_id, $options, $instance );

		case 'content':
			$use = bws_use_effective( 'content', $options );
			return 'key' === $use
				? bws_term_custom_text_core( $term_id, $options, $instance )
				: bws_term_description_core( $term_id, $options, $instance );

		case 'permalink':
			return bws_term_permalink_core( $term_id, $options, $instance );

		case 'image':
			// No term image analog (#29). Called unconditionally: the core handles empty
			// key → bws_handle_media_fallback, so no key + fallback still yields the
			// fallback. Same core as a try_image slot.
			return bws_term_custom_image_core( $term_id, $options, $instance );
	}

	return '';
}

// ===============================================
// USER-AMBIENT DISPATCH
// ===============================================

/**
 * Read a base tag's USER analog on an author archive (CONTEXT.md I1).
 *
 *   title   → display name          (get_the_author_meta('display_name'))
 *   content → biographical info      (get_the_author_meta('description'))
 *   text    → use:title = display name; key-mode = user meta field
 *   image   → key-mode = the user's own image field (bws_user_custom_image_core); no key or
 *             use:featured = the stated fallback alone
 *
 * Values route through bws_gb_tag_output() so GB's per-tag transforms apply.
 *
 * Any other tag → '' (empty, not wrong). Deferred author analogs (FW-47):
 *   - permalink: get_author_posts_url() exists (link-wrap uses it), but a bare
 *     {{permalink}} is circular on the author's own archive. Non-circular uses need a
 *     NON-ambient user source.
 *   - image: no clean intrinsic analog (parity with the #29 term-image gap); the avatar adds
 *     a Gravatar HTTP + privacy surface. use:key user-image reads work.
 *   - datetime: folds in with FW-9's remaining datetime context work.
 *
 * @since 1.15.0
 * @since 1.16.0 text case.
 * @since 1.21.0 image case.
 * @param string $tag      One of title|content|text|image (others → '').
 * @param int    $user_id  Ambient user id.
 * @param array  $options  Tag options.
 * @param object $instance GB instance.
 * @return string Rendered analog value ('' on miss/gap/unsupported tag).
 */
function bws_base_user_analog_read( string $tag, int $user_id, array $options, $instance ): string {
	if ( ! $user_id ) {
		return '';
	}
	switch ( $tag ) {
		case 'title':
			$name = get_the_author_meta( 'display_name', $user_id );
			if ( ! is_string( $name ) || '' === $name ) {
				return '';
			}
			return bws_gb_tag_output( $name, $options, $instance );

		case 'image':
			// No intrinsic author image (FW-47 holds the avatar call): a key reads the
			// user's own field, anything else is the stated fallback alone.
			return bws_user_custom_image_core( $user_id, $options, $instance );

		case 'text':
			// Mirrors the term text dispatch; key-mode shaped like
			// bws_term_custom_text_core (fallback on miss, '0' preserved).
			$use = bws_use_effective( 'text', $options );
			if ( 'title' === $use ) {
				return bws_base_user_analog_read( 'title', $user_id, $options, $instance );
			}
			if ( 'fixed' === $use ) {
				return bws_fixed_text_read( $options, $instance );
			}
			$key = sanitize_text_field( $options['key'] ?? '' );
			if ( '' === $key || ( function_exists( 'bws_field_key_disallowed' ) && bws_field_key_disallowed( $key ) ) ) {
				return '';
			}
			$raw   = get_user_meta( $user_id, $key, true );
			$value = ( is_scalar( $raw ) && '' !== (string) $raw ) ? bws_sanitize_rich_content( (string) $raw ) : '';
			if ( '' === $value ) {
				return bws_base_stated_fallback( $options, $instance );
			}
			return bws_gb_tag_output( $value, $options, $instance );

		case 'content':
			$bio = get_the_author_meta( 'description', $user_id );
			if ( ! is_string( $bio ) || '' === $bio ) {
				return '';
			}
			return bws_gb_tag_output(
				bws_sanitize_rich_content( $bio ),
				$options,
				$instance
			);
	}

	return '';
}

// ===============================================
// QUERY-CONTEXT DISPATCH
// ===============================================

/**
 * Read a base tag's QUERY-CONTEXT analog (CONTEXT.md I1).
 *
 * Third analog reader; unhandled tag → '' (empty, not wrong). Takes $base, NOT an id:
 * a query-context source is sub-kind + payload with no id (ADR 0002).
 *
 *   title   → the context's canonical heading (per sub-kind below)
 *   text    → use:title reads the title analog (the try_ composition: key-mode
 *             attempt first, canonical title second); key-mode has no entity → ''
 *   content → post_type_archive: post type description; 404: the GP borrow; the rest ''
 *
 * WE FOLLOW WP CORE: each title is wp_get_document_title()'s branch for the context,
 * via the same PRIMITIVES (not that function: it appends site name + page number, and
 * `document_title_parts` runs wp_head listeners). Primitives give authors core's
 * filters for free. 404/search use core msgids with the explicit 'default' domain.
 * Unprefixed, like the term kind (`Sales`, not `Department: Sales`).
 *
 * THE 404 BORROW: GP's `generate_404_title` / `generate_404_text` → GP default →
 * core msgid (title) / '' (content). Gated on GENERATE_VERSION because a non-GP theme
 * could reuse the hook name. GP allows HTML there, hence bws_gb_tag_output().
 *
 * @since 1.19.0
 * @param string $tag      One of text|content|title (others → '').
 * @param array  $base     Query-context resolved source ({kind, sub, payload}).
 * @param array  $options  Tag options.
 * @param object $instance GB tag instance.
 * @return string Rendered analog value ('' on miss/gap/unsupported tag).
 */
function bws_base_query_context_analog_read( string $tag, array $base, array $options, $instance ): string {
	$sub     = (string) ( $base['sub'] ?? '' );
	$payload = is_array( $base['payload'] ?? null ) ? $base['payload'] : array();

	switch ( $tag ) {
		case 'title':
			$value = '';
			switch ( $sub ) {
				case 'post_type_archive':
					// Unprefixed core primitive; fires the `post_type_archive_title` filter.
					$value = (string) post_type_archive_title( '', false );
					break;

				case 'date':
					// Core's day/month/year branch; get_the_date reads the main query's
					// first row, whose date IS the archive's span.
					if ( ! empty( $payload['day'] ) ) {
						$value = (string) get_the_date();
					} elseif ( ! empty( $payload['monthnum'] ) ) {
						$value = (string) get_the_date( _x( 'F Y', 'monthly archives date format', 'default' ) );
					} else {
						$value = (string) get_the_date( _x( 'Y', 'yearly archives date format', 'default' ) );
					}
					break;

				case 'search':
					$value = sprintf( __( 'Search Results for &#8220;%s&#8221;', 'default' ), get_search_query() );
					break;

				case '404':
					$value = defined( 'GENERATE_VERSION' )
						? (string) apply_filters( 'generate_404_title', __( 'Oops! That page can&rsquo;t be found.', 'generatepress' ) )
						: __( 'Page not found', 'default' );
					break;

				case 'latest_home':
					$value = (string) get_bloginfo( 'name', 'display' );
					break;
			}
			return '' !== $value ? bws_gb_tag_output( $value, $options, $instance ) : '';

		case 'text':
			// use:title → title analog; fixed needs no entity; key-mode has none → ''.
			$use = bws_use_effective( 'text', $options );
			if ( 'title' === $use ) {
				return bws_base_query_context_analog_read( 'title', $base, $options, $instance );
			}
			if ( 'fixed' === $use ) {
				return bws_fixed_text_read( $options, $instance );
			}
			return '';

		case 'content':
			// Only `key` branches away (no entity → ''); every other `use` takes the analog.
			if ( 'key' === bws_use_effective( 'content', $options ) ) {
				return '';
			}
			$value = '';
			if ( 'post_type_archive' === $sub ) {
				$value = (string) get_the_post_type_description();
			} elseif ( '404' === $sub && defined( 'GENERATE_VERSION' ) ) {
				$value = (string) apply_filters( 'generate_404_text', __( 'It looks like nothing was found at this location. Maybe try searching?', 'generatepress' ) );
			}
			if ( '' === $value ) {
				return '';
			}
			return bws_gb_tag_output( bws_sanitize_rich_content( $value ), $options, $instance );
	}

	return '';
}

// ===============================================
// AMBIENT-ANALOG SEAM
// ===============================================

/**
 * The ONE place a base callback asks "does an ambient kind answer this tag".
 *
 * Gates ONCE on the chain resolving to `render_time`, then dispatches on the base
 * source's kind to the analog readers above. Every `try_` attempt passes through here too.
 *
 * Only the per-KIND block lives here. Link-wrap, preview-label emission and the empty
 * path are per-TAG in each callback's tail: a non-null triple runs that tail, null falls
 * through to the post/term/list path.
 *
 * Unhandled (tag, kind) pairs render '' through the seam, and a non-null triple is TERMINAL:
 * a falsy value never falls through to the post route, because the caller's tail states
 * the fallback. The one limit on a claim is the user kind, claimed only for what
 * bws_base_user_analog_read() answers, so {{permalink}} and the datetime tags stay out until
 * they get an analog (FW-47, FW-9).
 *
 * Link identity is DERIVED from bws_source_link_identity() (CONTEXT.md I12); null on an
 * entity kind (id 0) returns null → caller's post path.
 *
 * @since 1.19.0
 * @since 1.26.0 The `$wire_kind` parameter.
 * @param string      $tag       One of text|content|title|permalink|image.
 * @param array       $base      Base resolved source from bws_resolve_base_source().
 * @param array       $options   Tag options.
 * @param object      $instance  GB tag instance.
 * @param string|null $wire_kind The chain's UNSETTLED resolution kind, when the caller
 *                               already parsed it; null → parse $options.
 * @return array{value:string, link_id:int, link_type:string}|null Triple when an
 *                        ambient arm applies (value may be ''), null to fall through.
 */
function bws_base_ambient_analog( string $tag, array $base, array $options, $instance, ?string $wire_kind = null ): ?array {
	// Applies only to a ROOT-ONLY chain rooted at the ambient entity. Other kinds own
	// their render: 'term' (explicit term step), 'site' (own gate), 'post' (src:ref on a
	// term archive steps term→post and reads the POST — don't short-circuit to the term).
	// A registry-source root still reads 'render_time'. Explicit sources (loop item,
	// src:current, id) win inside the factory, so they never land an ambient kind here.
	if ( 'render_time' !== ( $wire_kind ?? bws_base_src_resolution( $options )['kind'] ) ) {
		return null;
	}

	switch ( $base['kind'] ?? '' ) {
		case 'term':
			$identity = bws_source_link_identity( $base );
			if ( null === $identity ) {
				return null;
			}
			return array(
				'value'     => bws_base_term_analog_read( $tag, $identity['id'], $options, $instance ),
				'link_id'   => $identity['id'],
				'link_type' => $identity['kind'],
			);

		case 'user':
			// Only what the reader answers — see the PHPDoc above.
			if ( ! in_array( $tag, array( 'title', 'content', 'text', 'image' ), true ) ) {
				return null;
			}
			$identity = bws_source_link_identity( $base );
			if ( null === $identity ) {
				return null;
			}
			return array(
				'value'     => bws_base_user_analog_read( $tag, $identity['id'], $options, $instance ),
				'link_id'   => $identity['id'],
				'link_type' => $identity['kind'],
			);

		case 'query_context':
			// Entity-LESS kind: claimed for EVERY tag — the post route has no entity to read
			// for a query-context base, and the context itself is the value. Identity still
			// derived: the owner returns null for this kind → the no-wrap pair.
			$identity = bws_source_link_identity( $base );
			return array(
				'value'     => bws_base_query_context_analog_read( $tag, $base, $options, $instance ),
				'link_id'   => $identity ? $identity['id'] : 0,
				'link_type' => $identity ? $identity['kind'] : 'post',
			);
	}

	return null;
}

