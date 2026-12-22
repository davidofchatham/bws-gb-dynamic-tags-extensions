<?php
/**
 * PHP side of the vocabulary hand-off check: print, as JSON, what the registration passes
 * ship to the editor's chain control, so a JS harness can mount the real control against the
 * REAL strings and keys instead of a hand-copied config.
 *
 * Why it exists: `slot-fold-picker-seam-test.js` used to inline a copy of
 * `bws_fold_wire_vocabulary()`. A key renamed on the PHP side (`qualifierLimitLabels`) then
 * left both the PHP harness (which reads the key it ships) and the JS harness (which reads the
 * key it copied) green while the editor read nothing. The same JSON-over-a-subprocess shape as
 * `slot-fold-twin-driver.php`.
 *
 * Not a harness: prints, never asserts. Run directly only to see what ships:
 *   php tools/test/fold-vocabulary-dump.php
 *
 * @package BWS_Dynamic_Tags
 */

error_reporting( E_ALL & ~E_DEPRECATED );

define( 'ABSPATH', __DIR__ );

if ( ! function_exists( '__' ) ) {
	function __( $s, $d = null ) { return $s; }
}
foreach ( array( 'add_action', 'add_filter', 'do_action', 'apply_filters' ) as $fn ) {
	if ( ! function_exists( $fn ) ) {
		eval( "function {$fn}() { return func_num_args() > 1 ? func_get_arg(1) : null; }" );
	}
}
// The Type filter group token field-discovery.php owns; the option builders name it.
if ( ! defined( 'BWS_FIELD_TYPE_GROUP_REFERENCE' ) ) {
	define( 'BWS_FIELD_TYPE_GROUP_REFERENCE', 'group:reference' );
}
require __DIR__ . '/../../includes/tags/base-shared.php';
// The vocabulary derives `arg`, `accepts`, `produces` and `qualifiers` from these; without
// them the builder's defined() guards ship label-only records.
require __DIR__ . '/../../includes/helpers/slot-fold.php';
require __DIR__ . '/../../includes/helpers/traversal-pipeline.php';
require __DIR__ . '/../../includes/helpers/slot-fold-compile.php';

echo json_encode(
	array(
		'vocabulary' => bws_fold_wire_vocabulary(),
		'refOption'  => bws_fold_picker_config( bws_base_traversal_options()['ref'] ),
	),
	JSON_UNESCAPED_UNICODE
);
