<?php
/**
 * Standalone unit harness for the {{join}} pure assembly algorithm in
 * includes/helpers/join-helpers.php:
 *   - bws_join_separator( array $values, string $sep ): string
 *   - bws_join_assemble( array $values, array $options ): string
 *   - bws_join_template( array $values, string $format ): string
 *   - bws_join_remove_empty_token( string, string, bool ): string
 *   - bws_join_strip_connective_separators( string ): string
 *
 * All pure string/array transforms — no WordPress required. join-helpers.php
 * is loaded inert (ABSPATH defined) per the house pattern; we
 * call only the pure helpers (bws_join_resolve_slot is never invoked here).
 *
 * SCOPE — the template-mode smart-literal-removal contract (Steps 1–5) plus
 * separator-mode semantics:
 *   Step 1a  unit punct (. ' ") trailing-attached sheds with the empty token
 *   Step 1b  connective (, :) collapses only between TWO connectives (left one
 *            consumed); single-sided connective survives → Step 4 repairs
 *   Step 2   bracket pairs around empty tokens removed (outward through ws)
 *   Step 3   floating separators (· • / | - – —) adjacent removed; last token
 *            looks left
 *   Step 4   ws collapse + ws-before-connective repair + leading orphan strip
 *   Step 4b  trailing orphan : , . stripped unless format ends '.'; quotes kept
 *   Step 5   single survivor strips remaining connective separators
 *   Step 0   ~…~ unit groups; `~~` escapes a literal tilde (\x01 sentinel keeps
 *            it away from the group parser so delimiter parity survives)
 *   '0' is a REAL value everywhere ('' is the only empty).
 *   All-empty tokens → '' (fallback fires at the callback layer).
 *
 * Owns the J23/J24 mid-string single-empty-part assertions (decided
 * 2026-07-17: these are pure string-transform edges — render-tag has no
 * per-field blanking, so they live here, NOT in join-test-matrix.md).
 *
 * Run:
 *   php tools/test/join-template-test.php
 *
 * Exit 0 = all pass, 1 = any failure.
 *
 * @package BWS_Dynamic_Tags
 */

error_reporting( E_ALL & ~E_DEPRECATED );

define( 'ABSPATH', __DIR__ );

require __DIR__ . '/../../includes/helpers/join-helpers.php';
// The wire tokens follow the SLOT KEY spelling (1.17.0), so the translator asks
// slot-fold.php for each ordinal rather than keeping its own alphabet.
require __DIR__ . '/../../includes/helpers/slot-fold.php';

$failures = 0;
$count    = 0;

function assert_same( $label, $expected, $actual ): void {
	global $failures, $count;
	$count++;
	if ( $expected === $actual ) {
		echo "  ok   {$label}\n";
		return;
	}
	$failures++;
	echo "  FAIL {$label}\n";
	echo '       expected: ' . json_encode( $expected ) . "\n";
	echo '       actual:   ' . json_encode( $actual ) . "\n";
}

/** Template shorthand: values array is 1-based slot => value. */
function tpl( array $values, string $format ): string {
	return bws_join_template( $values, $format );
}

echo "bws_join_separator\n";

assert_same( 'two values, default-style sep', 'Jane, Smith', bws_join_separator( array( 1 => 'Jane', 2 => 'Smith' ), ', ' ) );
assert_same( 'space sep', 'Jane Smith', bws_join_separator( array( 1 => 'Jane', 2 => 'Smith' ), ' ' ) );
assert_same( 'empty middle slot dropped, no doubled sep', 'Tom, Associate', bws_join_separator( array( 1 => 'Tom', 2 => '', 3 => 'Associate' ), ', ' ) );
assert_same( 'all empty → empty string', '', bws_join_separator( array( 1 => '', 2 => '' ), ', ' ) );
assert_same( "'0' is a REAL value (survives the filter)", '0, Captain', bws_join_separator( array( 1 => '0', 2 => 'Captain' ), ', ' ) );
assert_same( 'single value → no separator', 'Jane', bws_join_separator( array( 1 => 'Jane', 2 => '' ), ', ' ) );

echo "bws_join_assemble (mode dispatch)\n";

assert_same( 'default mode = separator, default valueSep ", "', 'a, b', bws_join_assemble( array( 1 => 'a', 2 => 'b' ), array() ) );
assert_same( 'explicit valueSep carried (incl. spaces)', 'a / b', bws_join_assemble( array( 1 => 'a', 2 => 'b' ), array( 'valueSep' => ' / ' ) ) );
// FW-52 decouple: a bare source-group `sep` is NOT the assembly separator — it
// must be ignored by assemble (falls to the ', ' default), proving valueSep and
// the list-mode sep no longer collide.
assert_same( 'bare source `sep` ignored by assemble (uses valueSep default)', 'a, b', bws_join_assemble( array( 1 => 'a', 2 => 'b' ), array( 'sep' => ' / ' ) ) );
assert_same( 'template mode routes to format (wire %N tokens)', 'a (b)', bws_join_assemble( array( 1 => 'a', 2 => 'b' ), array( 'mode' => 'template', 'format' => '%1 (%2)' ) ) );
assert_same( 'template mode, no format → empty', '', bws_join_assemble( array( 1 => 'a' ), array( 'mode' => 'template' ) ) );

echo "bws_join_wire_format (wire %A / %N → canonical {N}; GB bans } in options)\n";

// CANONICAL alphabet (1.17.0): the token letter IS the slot's option key, so
// `A:key(x)|format:%A` reads as one statement.
assert_same( 'basic translation (letters)', '{1} ({2})', bws_join_wire_format( '%A (%B)' ) );
assert_same( 'all ten letter tokens', '{1}{2}{3}{4}{5}{6}{7}{8}{9}{10}', bws_join_wire_format( '%A%B%C%D%E%F%G%H%I%J' ) );
assert_same( 'letter past the container maximum stays literal', '%K {1}', bws_join_wire_format( '%K %A' ) );
assert_same( 'lowercase is not a token', '%a {1}', bws_join_wire_format( '%a %A' ) );
assert_same( '%% escapes a literal percent before a slot letter', '50%A off {2}', bws_join_wire_format( '50%%A off %B' ) );
assert_same( 'height format on the wire (letters)', "{1}'{2}\"", bws_join_wire_format( '%A\'%B"' ) );

// DIGIT FALLBACK — accepted forever, not deprecated. Both alphabets collapse to the same
// internal token at this single translation point, which is what makes the 1.17.0 move
// migration-free for authors and keeps hand-pasted pre-1.17.0 wire renderable (ADR 0004).
assert_same( 'digit fallback still translates', '{1} ({2})', bws_join_wire_format( '%1 (%2)' ) );
assert_same( 'all eight digit tokens', '{1}{2}{3}{4}{5}{6}{7}{8}', bws_join_wire_format( '%1%2%3%4%5%6%7%8' ) );
assert_same( 'two-digit token %10 wins over its %1 prefix', '{9} {10} {1}', bws_join_wire_format( '%9 %10 %1' ) );
assert_same( '%% escapes a literal percent before a digit', '50%1 off {2}', bws_join_wire_format( '50%%1 off %2' ) );
assert_same( 'the two alphabets MIX in one string (same token space)', '{1} ({2})', bws_join_wire_format( '%A (%2)' ) );

assert_same( 'lone % (no token) passes through', '100% {1}', bws_join_wire_format( '100% %A' ) );
assert_same( 'no tokens → unchanged', 'plain text', bws_join_wire_format( 'plain text' ) );
// THE LATENT REGRESSION the letters introduced, pinned so its migration cannot be
// dropped as cosmetic: this string was legal in 1.15.0 and rendered `%APR` verbatim.
// It no longer does, and only the escape migration keeps a stored one intact.
assert_same( 'a legacy literal %-before-A NOW TOKENIZES (hence the migration)', '10{1}PR paid {2}', bws_join_wire_format( '10%APR paid %B' ) );
assert_same( '…and its escaped form is what preserves the author text', '10%APR paid {2}', bws_join_wire_format( '10%%APR paid %B' ) );

echo "Step 1a — unit punct (. ' \") trailing-attached sheds with empty token\n";

assert_same( 'mid-string period sheds: {1}. {2}, {1} empty', 'Smith', tpl( array( 1 => '', 2 => 'Smith' ), '{1}. {2}' ) );
assert_same( 'height: dangling \" sheds with empty inches', "5'", tpl( array( 1 => '5', 2 => '' ), '{1}\'{2}"' ) );
assert_same( 'height: dangling \' sheds with empty feet', '11"', tpl( array( 1 => '', 2 => '11' ), '{1}\'{2}"' ) );
assert_same( 'height: both empty → empty string', '', tpl( array( 1 => '', 2 => '' ), '{1}\'{2}"' ) );
assert_same( "height: '0' inches renders 5'0\" (absorbed '0' rule)", '5\'0"', tpl( array( 1 => '5', 2 => '0' ), '{1}\'{2}"' ) );
assert_same( 'middle-initial period sheds when initial empty', 'Jane Smith', tpl( array( 1 => 'Jane', 2 => '', 3 => 'Smith' ), '{1} {2}. {3}' ) );

echo "Step 1b — connective (, :) collapse\n";

assert_same( '{1}, {2} — {1} empty → {2} (comma orphaned at start, stripped)', 'Smith', tpl( array( 1 => '', 2 => 'Smith' ), '{1}, {2}' ) );
assert_same( '{1}, {2} — {2} empty → {1} (comma orphaned at end, stripped)', 'Smith', tpl( array( 1 => 'Smith', 2 => '' ), '{1}, {2}' ) );
assert_same( '{1}, {2}, {3} — middle empty keeps ONE comma (Gap-2 fix)', 'Jane, Smith', tpl( array( 1 => 'Jane', 2 => '', 3 => 'Smith' ), '{1}, {2}, {3}' ) );
assert_same( '{1}: {2} — {1} empty → {2}', 'Smith', tpl( array( 1 => '', 2 => 'Smith' ), '{1}: {2}' ) );
assert_same( '{1}: {2} — {2} empty → {1}', 'Smith', tpl( array( 1 => 'Smith', 2 => '' ), '{1}: {2}' ) );
assert_same( 'single-sided comma survives as separator: {1} {2}, {3} — {2} empty', 'Smith, PhD', tpl( array( 1 => 'Smith', 2 => '', 3 => 'PhD' ), '{1} {2}, {3}' ) );
assert_same( 'two adjacent empties cascade: {1}, {2}, {3} — {1},{2} empty', 'Smith', tpl( array( 1 => '', 2 => '', 3 => 'Smith' ), '{1}, {2}, {3}' ) );

echo "Step 2 — bracket pairs around empty tokens\n";

assert_same( '{1} ({2}) — {2} empty → brackets removed', 'Tom', tpl( array( 1 => 'Tom', 2 => '' ), '{1} ({2})' ) );
assert_same( '{1} ({2}.) — {2} empty → punct + brackets removed', 'Tom', tpl( array( 1 => 'Tom', 2 => '' ), '{1} ({2}.)' ) );
assert_same( '{1} ({2}.) — {1} empty → bracket KEPT around survivor', '(Tom.)', tpl( array( 1 => '', 2 => 'Tom' ), '{1} ({2}.)' ) );
assert_same( 'square brackets removed around empty token', 'Tom', tpl( array( 1 => 'Tom', 2 => '' ), '{1} [{2}]' ) );
assert_same( 'both tokens empty in bracketed format → empty', '', tpl( array( 1 => '', 2 => '' ), '{1} ({2})' ) );

echo "Step 3 — floating separators adjacent to empty tokens\n";

assert_same( '{1} · {2} — {2} empty (last → look left)', 'Jane', tpl( array( 1 => 'Jane', 2 => '' ), '{1} · {2}' ) );
assert_same( '{1} · {2} — {1} empty (look right)', 'Associate', tpl( array( 1 => '', 2 => 'Associate' ), '{1} · {2}' ) );
assert_same( '{1} · {2} – {3} — {2} empty → look right', 'a · c', tpl( array( 1 => 'a', 2 => '', 3 => 'c' ), '{1} · {2} – {3}' ) );
assert_same( '{1} · {2} – {3} — {3} empty → last, look left', 'a · b', tpl( array( 1 => 'a', 2 => 'b', 3 => '' ), '{1} · {2} – {3}' ) );
assert_same( '{1} · {2} · {3} — {1},{3} empty → {2}', 'b', tpl( array( 1 => '', 2 => 'b', 3 => '' ), '{1} · {2} · {3}' ) );
assert_same( 'pipe separator: {1} | {2} — {1} empty', 'b', tpl( array( 1 => '', 2 => 'b' ), '{1} | {2}' ) );
assert_same( 'slash separator: {1} / {2} — {2} empty', 'a', tpl( array( 1 => 'a', 2 => '' ), '{1} / {2}' ) );
assert_same( 'em dash: {1} — {2} — {2} empty', 'a', tpl( array( 1 => 'a', 2 => '' ), '{1} — {2}' ) );

// The last token is the one WRITTEN last, whatever its slot. Red when bws_join_template()
// takes the highest slot in the format instead.
assert_same( 'highest slot written first looks right: {3} / {1} / {2} — {3} empty', 'a / b', tpl( array( 1 => 'a', 2 => 'b', 3 => '' ), '{3} / {1} / {2}' ) );
assert_same( 'lowest slot written last looks left: {2} · {3} · {1} — {1} empty', 'b · c', tpl( array( 1 => '', 2 => 'b', 3 => 'c' ), '{2} · {3} · {1}' ) );
assert_same( 'repeated last token: only its final occurrence looks left', 'b · c', tpl( array( 1 => '', 2 => 'b', 3 => 'c' ), '{1} / {2} · {3} / {1}' ) );

echo "Step 4/4b — whitespace + trailing orphan punctuation\n";

assert_same( 'trailing colon stripped: {1}: {2} — {2} empty', 'Author', tpl( array( 1 => 'Author', 2 => '' ), '{1}: {2}' ) );
assert_same( 'format ending "." keeps sentence terminator', 'Smith.', tpl( array( 1 => '', 2 => '', 3 => 'Smith' ), '{1} {2}, {3}.' ) );
assert_same( '{1}. {2}, {3} — {1},{3} empty → {2} (period+comma both gone)', 'Smith', tpl( array( 1 => '', 2 => 'Smith', 3 => '' ), '{1}. {2}, {3}' ) );
assert_same( "trailing quote NEVER stripped (surviving 5')", "5'", tpl( array( 1 => '5', 2 => '' ), '{1}\'{2}"' ) );

echo "Step 5 — single survivor strips connective separators\n";

assert_same( 'literal text kept beside survivor: Mr. {1} · {2} — {2} empty', 'Mr. Smith', tpl( array( 1 => 'Smith', 2 => '' ), 'Mr. {1} · {2}' ) );
assert_same( 'survivor keeps its brackets: {1} · ({2}.) — {1} empty', '(Tom.)', tpl( array( 1 => '', 2 => 'Tom' ), '{1} · ({2}.)' ) );
assert_same( 'hyphen inside a word untouched', 'e-mail', tpl( array( 1 => 'e-mail', 2 => '' ), '{1} · {2}' ) );

echo "Full-name stress case — {1} {2} {3}. {4} {5}, {6}, {7}\n";

$name_format = '{1} {2} {3}. {4} {5}, {6}, {7}';
// Tokens mirror the testbed fixtures (dense = Tom, sparse = Jane) so the matrix's
// "see harness" pointer stays truthful; the algorithm itself is name-agnostic.
$dense       = array( 1 => 'Dr.', 2 => 'Tom', 3 => 'M', 4 => 'Smith', 5 => 'Jr.', 6 => 'PhD', 7 => 'USN (Ret.)' );

assert_same( 'J21 dense: every part rendered', 'Dr. Tom M. Smith Jr., PhD, USN (Ret.)', tpl( $dense, $name_format ) );
assert_same(
	'J22 sparse (first+last only): full collapse',
	'Jane Johnson',
	tpl( array( 1 => '', 2 => 'Jane', 3 => '', 4 => 'Johnson', 5 => '', 6 => '', 7 => '' ), $name_format )
);
assert_same(
	'J23 empty generation ({5}): surrounding ", " collapses cleanly',
	'Dr. Tom M. Smith, PhD, USN (Ret.)',
	tpl( array_replace( $dense, array( 5 => '' ) ), $name_format )
);
assert_same(
	'J24 empty credential ({6}): sheds ONE comma, not both (Gap-2 core)',
	'Dr. Tom M. Smith Jr., USN (Ret.)',
	tpl( array_replace( $dense, array( 6 => '' ) ), $name_format )
);
assert_same(
	'empty honorific ({1}): leading part drops cleanly',
	'Tom M. Smith Jr., PhD, USN (Ret.)',
	tpl( array_replace( $dense, array( 1 => '' ) ), $name_format )
);
assert_same(
	'empty middle initial ({3}): its "." sheds',
	'Dr. Tom Smith Jr., PhD, USN (Ret.)',
	tpl( array_replace( $dense, array( 3 => '' ) ), $name_format )
);
assert_same(
	'empty service ({7}): trailing comma stripped',
	'Dr. Tom M. Smith Jr., PhD',
	tpl( array_replace( $dense, array( 7 => '' ) ), $name_format )
);
assert_same(
	'only last name survives: all separators gone',
	'Smith',
	tpl( array( 1 => '', 2 => '', 3 => '', 4 => 'Smith', 5 => '', 6 => '', 7 => '' ), $name_format )
);

echo "Step 0 — ~…~ unit groups\n";

$stat_format = '{1} / {2} / ~{3}′{4}″~ / ~{5} lbs.~';

assert_same(
	'trailing group empty → group + its separator shed',
	'Center / 6′11″',
	tpl( array( 1 => '', 2 => 'Center', 3 => '6', 4 => '11', 5 => '' ), $stat_format )
);
assert_same(
	'all slots present → groups unwrap invisibly',
	'Aleks / Center / 6′11″ / 185 lbs.',
	tpl( array( 1 => 'Aleks', 2 => 'Center', 3 => '6', 4 => '11', 5 => '185' ), $stat_format )
);
assert_same(
	'group with one non-empty token survives (contents run Steps 1–5)',
	"Center / 6'",
	tpl( array( 1 => '', 2 => 'Center', 3 => '6', 4 => '', 5 => '' ), "{1} / {2} / ~{3}'{4}\"~ / ~{5} lbs.~" )
);
assert_same(
	'mid-string empty group sheds like an empty token (separator rules)',
	'Jane MD',
	tpl( array( 1 => 'Jane', 2 => '', 3 => 'MD' ), '{1} ~({2})~ - {3}' )
);
assert_same(
	'all groups + tokens empty → empty string (markers count as present)',
	'',
	tpl( array( 1 => '', 2 => '' ), 'Stats: ~{1} ft~ ~{2} lbs~' )
);
assert_same(
	'token-less group unwraps verbatim',
	'a lbs b',
	tpl( array( 1 => 'a', 2 => 'b' ), '{1} ~lbs~ {2}' )
);
assert_same(
	'lone unpaired tilde stays literal',
	'a ~ b',
	tpl( array( 1 => 'a', 2 => 'b' ), '{1} ~ {2}' )
);
assert_same(
	'odd tilde count: last delimiter literal, first pair still groups',
	'a ~5',
	tpl( array( 1 => 'a', 2 => '' ), '{1} ~x {2}~ ~5' )
);
assert_same(
	'~~ escapes a literal tilde',
	'a ~ b',
	tpl( array( 1 => 'a', 2 => 'b' ), '{1} ~~ {2}' )
);

// The \x01 sentinel exists so an escaped `~~` never reaches the group parser and
// corrupts delimiter parity. The plain '{1} ~~ {2}' case above cannot prove that:
// with no real group present, str_contains($format, '~') is false after
// sentineling and bws_join_apply_groups() never runs. These four pair a literal
// `~~` WITH a real ~…~ group, so the parser does run and parity is under test.
assert_same(
	'literal ~~ before a bare token, group on the left (parity holds)',
	'5 in ~ 11',
	tpl( array( 1 => '5', 2 => '11' ), '~{1} in~ ~~ {2}' )
);
assert_same(
	'literal ~~ between two real groups (parity holds)',
	'5 in ~ 11 cm',
	tpl( array( 1 => '5', 2 => '11' ), '~{1} in~ ~~ ~{2} cm~' )
);
assert_same(
	'literal ~~ before a real group, bare token on the left',
	'5 ~ 11 in',
	tpl( array( 1 => '5', 2 => '11' ), '{1} ~~ ~{2} in~' )
);
assert_same(
	'empty group sheds beside a literal ~~ (escaped tilde survives)',
	'5 ft ~',
	tpl( array( 1 => '5', 2 => '' ), '~{1} ft~ ~~ ~{2} in~' )
);
assert_same(
	'empty group last, earlier empty token: both shed, look-left on group',
	'Smith',
	tpl( array( 1 => '', 2 => 'Smith', 3 => '' ), '{1} - {2} ~/ {3} lbs~' )
);
assert_same(
	"group with '0' value is non-empty (real value)",
	'0 lbs.',
	tpl( array( 1 => '0' ), '~{1} lbs.~' )
);

echo "Values are opaque to cleanup (#195)\n";

assert_same( "value's trailing period kept beside an empty token", 'Acme Inc.', tpl( array( 1 => 'Acme Inc.', 2 => '' ), '{1} {2}' ) );
assert_same( "value's inner comma and trailing period kept", 'Washington, D.C.', tpl( array( 1 => 'Washington, D.C.', 2 => '' ), '{1} {2}' ) );
assert_same( "value's floating separator kept (single survivor)", '9 am - 5 pm', tpl( array( 1 => '9 am - 5 pm', 2 => '' ), '{1} {2}' ) );
assert_same( "value's inner whitespace not collapsed", 'a  b', tpl( array( 1 => 'a  b', 2 => '' ), '{1} {2}' ) );
assert_same( "value's trailing comma kept; literal separator still sheds", 'Smith,', tpl( array( 1 => 'Smith,', 2 => '' ), '{1} · {2}' ) );
assert_same( 'token-like text inside a value is never treated as a token', 'x {3} y z', tpl( array( 1 => 'x {3} y', 2 => 'z', 3 => '' ), '{1} {2} {3}' ) );

echo "All-empty / degenerate formats\n";

assert_same( 'all tokens empty → empty string (fallback fires upstream)', '', tpl( array( 1 => '', 2 => '' ), '{1} ({2})' ) );
assert_same( 'all tokens empty with literals → still empty (no residue)', '', tpl( array( 1 => '' ), 'Mr. {1}' ) );
assert_same( 'format with NO tokens returned verbatim', 'literal only', tpl( array( 1 => 'x' ), 'literal only' ) );
assert_same( 'token beyond configured slots treated as empty', 'a', tpl( array( 1 => 'a' ), '{1} {8}' ) );
assert_same( "template '0' value is non-empty (no all-empty short-circuit)", '0', tpl( array( 1 => '0' ), '{1}' ) );

if ( $failures ) {
	echo "\n{$failures} of {$count} assertions FAILED\n";
	exit( 1 );
}
echo "\nAll {$count} assertions passed.\n";
exit( 0 );
