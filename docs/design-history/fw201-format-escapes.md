# Archive: FW-201, literal text in a datetime format is never read as date codes (SHIPPED, unreleased)

> **DESIGN HISTORY — A RECORD, NOT A CURRENT-STATE SOURCE.** This file says what was decided and
> built when it was written, and is **not corrected** when policy or code later moves (`CLAUDE.md`
> §Spec lifecycle owns that rule). Cite it for PROVENANCE — what a decision was hardened against,
> what a build actually did — never as a statement of how the code works now. For current state:
> the PHPDoc at the enforcing sites (`bws_date_format_parts()` for the format reader, `bws_date_format_remove_codes()` for what text leaves with a removed code, `bws_date_format_escape_text()` for the separator), [`docs/tag-reference.md`](../tag-reference.md) §`datetime`, and `tools/test/datetime-test-matrix.md` §D15.

Status: shipped, unreleased: merged as [PR #183](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/pull/183) (79642c3, a187f77).

Tracker: FW-201, now in the Closed / Retired ledger of `docs/future-work.md`. Bugs: [#181](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/181) (the Date/Time Separator) and [#182](https://github.com/davidofchatham/bws-gb-dynamic-tags-extensions/issues/182) (the custom Format, Q6). The PR closes both.

## Problem Statement

An author who puts words into a datetime's output gets garbage back. Two ways in, one cause:

- **The Date/Time Separator.** When the date and the time come from separate fields, a separator with letters in it prints as date codes: ` at ` gives `August 1, 2030 am31 9:00 am`, ` on ` gives `August 1, 2030 20308 9:00 am`. Only separators made of symbols, commas and spaces are safe.
- **A custom Format with escaped text.** PHP's own escape (`\a\t` prints "at") works on a plain read, but breaks as soon as the plugin reshapes the format: `F j \a\t g:i A` with Return As Date Only prints `August 12  t`, and `l \t\h\e jS \o\f F, g:i A` with Date Only prints `Monday t e 12th of August`.

The hand-escaping workaround offered in #181 fixes a single read and nothing else.

Measured on the testbed 2026-12-02 with `render-tag` on `/matrix-post-meta/`:

| Tag | Prints |
|---|---|
| `{{datetime key:event_start_date+event_time\|timeSep: at }}` | `August 1, 2030 am31 9:00 am` |
| `{{datetime key:event_start_date+event_time;+event_end_time\|timeSep: at }}` | `August 1, 2030 31 at 9:00–11:30 am` |
| `{{datetime key:event_start_date+event_time;event_end_date+event_end_time\|timeSep: at }}` | `August 1 am31 9:00 am–August 9, 2030 am31 11:30 am` |
| `{{datetime key:event_start_date+event_time\|timeSep: at \|as:date}}` | `August 1, 2030 31` |
| `{{datetime key:event_start_date+event_time\|timeSep: on }}` | `August 1, 2030 20308 9:00 am` |
| `{{datetime key:event_datetime\|format:F j \a\t g:i A}}` | `August 12 at 9:00 AM` (correct) |
| `{{datetime key:event_datetime\|format:F j \a\t g:i A\|as:date}}` | `August 12  t` |
| `{{datetime key:event_datetime\|format:l \t\h\e jS \o\f F, g:i A\|as:date}}` | `Monday t e 12th of August` |
| `{{datetime key:event_datetime;event_end_datetime\|timeSep: at }}` | `August 12, 2030 at 9:00 AM–5:00 PM` (correct: plain concatenation) |

**Cause.** `bws_parse_combined_date_time()` builds the combined format as date format, separator, time format, so the separator's letters become codes. Separately, every helper in `bws_format_utils()` (`has_time`, `has_date`, `remove_time`, `remove_date`, `remove_year`, `extract_time`, `extract_day`) searches the raw format with regexes that do not know a backslash makes the next character literal, so escaped text is counted as tokens and sliced apart.

## Solution

Separators and escaped text print as written on every datetime path: a single read, a same-day range, a multi-day range, Date Only, Time Only, with or without the current year, with or without the midnight time. ` at ` prints "at". `\a\t` in a Format prints "at", and when Date Only drops the time, the "at" that introduced it goes too. The Format help tells authors how to escape a letter. Stored tag strings do not change.

## User Stories

1. As an author, I want ` at ` as my Date/Time Separator to print "at", so that I can write "August 1, 2030 at 9:00 am".
2. As an author, I want any word as a separator (` on `, ` from `, ` starting `), so that I am not limited to symbols.
3. As an author, I want a lettered separator to work on a same-day range from separate fields, so that "August 1, 2030 at 9:00–11:30 am" prints whole.
4. As an author, I want a lettered separator to work on a multi-day range from separate fields, so that both sides read "August 1 at 9:00 am".
5. As an author, I want Return As Date Only to drop the separator along with the time, so that "August 1, 2030" has nothing dangling after it.
6. As an author, I want Return As Time Only to print only the time, so that a separator never leaks into a time-only read.
7. As an author, I want the default `, ` separator to keep printing exactly as it does today, so that existing pages do not move.
8. As an author, I want a separator containing a backslash to print the backslash, so that the separator field means exactly what I typed.
9. As an author, I want `\a\t` in a custom Format to print "at" on every path, not only a plain single read, so that escaping is reliable.
10. As an author, I want a custom Format's escaped word before the time to disappear when Date Only drops the time, so that `F j \a\t g:i A` as Date Only prints "August 12".
11. As an author, I want a custom Format's escaped words around the date to disappear when Time Only drops the date, so that `l \t\h\e jS \o\f F, g:i A` as Time Only prints "9:00 AM".
12. As an author, I want escaped text between two kept tokens to stay, so that `l \t\h\e jS \o\f F` prints "Monday the 12th of August".
13. As an author, I want omitting the current year to leave my escaped text intact, so that a year removal never turns a literal letter into a code.
14. As an author, I want hiding the midnight time to leave my escaped text intact, so that a midnight read does not print stray characters.
15. As an author, I want an escaped letter that looks like a time code (`\a`, `\g`, `\i`) not to make the plugin think my format has a time, so that the time is not added or kept by mistake.
16. As an author, I want an escaped letter that looks like a date code not to make the plugin think my format has a date, so that a time-only format is not given a date.
17. As an author, I want the Format help to tell me how to print a letter as text, so that I can discover escaping without knowing PHP.
18. As an author who already worked around #181 with `\a\t` in the separator, I want to know the separator is now plain text, so that I can remove the backslashes; the release notes say so.
19. As a site owner, I want no migration and no change to stored blocks, so that the fix is safe to install.
20. As a developer, I want one tokenizer under all seven format helpers, so that the escape rule is stated once and every helper agrees on what a token is.

## Implementation Decisions

- **Q1 Scope.** FW-201 fixes both symptoms. They share one root cause, the escape-blind helpers.
- **Q2 The separator is plain text.** A backslash in it prints as a backslash. No migration: the only known use of a backslash there is the half-working workaround in #181.
- **Q3 Delivery.** A branch and a PR.
- **Q4 Mechanism: escape-aware helpers.** One small tokenizer turns a PHP date format into a sequence of tokens and literals, honoring `\x` as a literal `x`. All seven helpers in `bws_format_utils()` read the format through it, instead of each running its own regexes on the raw string. The helpers keep their signatures (format string in, format string or bool out), and the strings they return stay valid PHP formats, escapes included, so every caller and every final `wp_date()` call is unchanged.
- **The separator is escaped in memory, never on the wire.** Where `bws_parse_combined_date_time()` joins the date format, the separator and the time format, each letter of the separator, and any backslash, gets a backslash in front. Characters that are not format codes (`,`, `@`, `–`, multibyte text) pass through untouched. The stored tag string is never rewritten. A Format is the author's own PHP syntax, so its escapes are theirs and nothing is added to it.
- **The same-day range's separator strip is deleted.** `bws_format_same_day_range()` today strips the separator off the end of the date part with a regex built from it. Under the Q5 rule `remove_time` takes the separator with the time, so that code goes. The same-day path's own concatenation (date part, separator, time range) is unchanged and was already correct.
- **Q5 Literal attachment rule.** When a helper removes tokens (the time, the date, or the year), the literal run (escaped letters, punctuation and spaces) between a removed token and its nearest kept token goes with the removed token. A literal run between two kept tokens stays. This replaces `remove_time`'s trailing-comma and trailing-en-dash cleanups and `remove_year`'s comma and leading-separator cases. Known consequence, accepted: a Format that opens with literal text before the date (`\O\n l, g:i A`) loses that text under Time Only.
- **`has_time` / `has_date` ignore escaped letters.** An escaped `a` is not a meridiem, an escaped `j` is not a day.
- **`extract_time` / `extract_day` read tokens.** They return the time token run (with the literals between those tokens) or the day token, never an escaped letter.
- **Q9 Format help.** New text: "PHP date format string. To print a letter as text, put a backslash before it: `\a\t` prints "at". Leave blank to use the ACF field format or WordPress defaults." The same sentence goes in the `format` row of `docs/tag-reference.md` (the owner of option rows). The Date/Time Separator help is unchanged.
- **CHANGELOG.** Two `Fixed` lines under `## [Unreleased]`: lettered Date/Time Separators, and escaped text in a custom Format. The separator line says a backslash in the separator now prints as itself.
- **Q8 Records.** This spec is the detail home. The FW-201 row in `docs/future-work.md` is retitled to cover both symptoms and becomes a pointer here; its claim that keeping the formats apart would rework the editor tag configuration preview goes (the preview never reads the separator). At merge this spec lifts into `docs/design-history/`.
- **Q6 Issue.** Filed as #182 (2026-12-02), linked to #181, pointing at FW-201.

## Testing Decisions

- **A good test checks printed output for an input an author can write**, not the shape of an intermediate format string or a helper's internals. The tokenizer and the seven helpers are covered through what the display functions print.
- **Seam 1: the pure harness `datetime-format-test.php`**, at the display entry points it already drives: `bws_build_single_format()` / `bws_build_range_format()` into `bws_format_single_date_time()`, `bws_format_date_range()` and `bws_format_time_display()`. New cases feed a parse result whose format carries escaped text (both a custom Format and a separator escaped the way the build site will escape it) and assert the output for a single read, a same-day range, a multi-day range, Date Only, Time Only, current-year omission, and the midnight rule. Plus guards that nothing moves: the default `, ` separator, an unescaped Format, and the existing sections (U and the rest) passing unchanged. Prior art: section U's `$u_dt` / `$u_time_only` parse-result builders.
- **Seam 2: testbed rows, a new D15 section in `datetime-test-matrix.md`**, every row a visible block on `/matrix-datetime/` reading `/matrix-post-meta/`'s fields by id, with a "Before FW-201" column holding the measured output above. Rows: ` at ` on a single read, a same-day range, a multi-day range, Date Only and Time Only; ` on ` on a single read; `F j \a\t g:i A` as written and Date Only; `l \t\h\e jS \o\f F, g:i A` Date Only and Time Only; and two unchanged guards, the default `, ` separator and the same-day range from two combined fields. These rows are the only coverage of the in-memory separator escape, which sits inside a function that reads ACF fields. Prior art: D14's layout and blueprint pattern.
- **No third seam.** The date-plus-separator-plus-time join is not extracted into its own pure function; the D15 rows cover that one line.
- **Same commit as the D15 blocks:** bump the blueprint, reseed (`bin/seed.sh testbed core-structures`), re-run `verify.php`, and re-capture the page-snapshot baseline, per the CLAUDE.md triggers for new matrix rows and new fixture state.
- **Update-trigger runs** (CLAUDE.md, Datetime change): `datetime-format-test.php`, `datetime-migration-test.php`, the datetime matrix. `preview-label-test.php` is not expected to move; run it to confirm.

## Out of Scope

- A separator or Format containing `:` or `|`. That is a wire-escaping limit of the tag string, already documented, and unrelated to format codes.
- Showing the separator in the editor tag configuration preview, which does not render it today.
- Any change to how the Date/Time Separator is stored, or a migration of stored values.
- Making the date and the time formats travel apart through the pipeline (the row's second option). Not needed once the helpers honor escapes.
- A marker-character approach (the row's first option).
- Escape handling in other tags' format-like options (`{{join}}` format tokens own their own grammar).

## Further Notes

- The multi-day measurement drops the year on the start side (`August 1 am31…–August 9, 2030…`) by design: a same-year range omits the start's year. After the fix, expect `August 1 at 9:00 am–August 9, 2030 at 11:30 am`.
- A lettered separator in a same-day range read from two combined datetime fields already prints correctly, because that path concatenates; it stays a guard row.
- The fixture's WordPress `time_format` is `g:i a`, which matters for expected lowercase meridiems in the D15 rows.

## Built

- `79642c3`: `bws_date_format_parts()` (the format reader), `bws_date_format_has_code()`, `bws_date_format_remove_codes()` (owns the attachment rule), `bws_date_format_escape_text()`, `BWS_DATE_FORMAT_CODES`; the seven `bws_format_utils()` helpers, the shared-meridiem drop in `bws_format_time_range()` and the same-month collapse check in `bws_format_multi_day_range()` ride them; the same-day separator strip is deleted. Harness §L (L1 to L17, plus L14a to L14c).
- `a187f77`: D15 visible rows, blueprint v60, baseline re-captured (only `/matrix-datetime/` moved, by added lines), GB Query Enhancements 1.5.0-beta.2 and ACF Pro 6.8.12 re-recorded.
- Refinements made while building: Q5 gained the joiner clause (the run after a removed stretch between two kept codes stays, so dropping the year from `F j, Y g:i A` keeps `F j g:i A`); a shared meridiem now drops from the start side together with the text after it (`9:00–11:30 am ET`); `extract_time` returns the time codes only, so a timezone code stays with the date part as before.
