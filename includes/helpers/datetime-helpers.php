<?php
/**
 * BWS Date/Time Helper Functions
 *
 * Utility and helper functions for date/time parsing, formatting, and ACF integration.
 * Extracted from date-time-tags.php to support modular architecture.
 *
 * Includes:
 * - Format utilities (has_time, has_date, clean_format, extract_time, remove_time, etc.)
 * - ACF field value and return format retrieval
 * - Combined date/time parsing from separate or combined fields
 * - Intelligent date value parsing with timezone handling
 * - Single and range format string building
 * - Single date/time formatting with smart options
 * - Date range formatting with redundancy removal
 * - Same-day and multi-day range formatting
 * - Time range formatting with AM/PM consolidation
 * - Fallback handling for missing date/time values
 *
 * @package BWS_Dynamic_Tags
 * @since 3.1.3
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ===============================================
// CORE UTILITIES
// ===============================================

/**
 * Every letter PHP's date() reads as a format code.
 *
 * @since 1.26.0
 */
if ( ! defined( 'BWS_DATE_FORMAT_CODES' ) ) {
    define( 'BWS_DATE_FORMAT_CODES', 'dDjlNSwzWFmMntLoXxYyaABgGhHisuveIOPpTZcrU' );
}

/**
 * A PHP date format split into its parts: each format code on its own, and the literal
 * text between codes as one run. THE one reader of a format's grammar; every format
 * helper asks it, so a backslash-escaped letter (`\a\t` prints "at") is text everywhere.
 *
 * Each part is `array( 'code' => bool, 'raw' => string )`, where `raw` is the part as it
 * stands in the format, escapes included, so joining every `raw` gives the format back.
 *
 * @since 1.26.0
 * @param string $format A PHP date format.
 * @return array[] The parts, in order.
 */
if ( ! function_exists( 'bws_date_format_parts' ) ) {
function bws_date_format_parts( $format ) {
    $codes = BWS_DATE_FORMAT_CODES;
    $parts = array();
    $len   = strlen( (string) $format );

    for ( $i = 0; $i < $len; $i++ ) {
        $c = $format[ $i ];
        if ( '\\' === $c ) {
            $c .= $i + 1 < $len ? $format[ ++$i ] : '';
        } elseif ( false !== strpos( $codes, $c ) ) {
            $parts[] = array( 'code' => true, 'raw' => $c );
            continue;
        }
        $last = count( $parts ) - 1;
        if ( $last >= 0 && ! $parts[ $last ]['code'] ) {
            $parts[ $last ]['raw'] .= $c;
        } else {
            $parts[] = array( 'code' => false, 'raw' => $c );
        }
    }

    return $parts;
}
}

/**
 * Plain text made safe to place inside a PHP date format: every letter and backslash
 * escaped, so it prints as typed. The inverse of what bws_date_format_parts() reads as text.
 *
 * @since 1.26.0
 * @param string $text Plain text, e.g. a Date/Time Separator.
 * @return string
 */
if ( ! function_exists( 'bws_date_format_escape_text' ) ) {
function bws_date_format_escape_text( $text ) {
    return preg_replace( '/[A-Za-z\\\\]/', '\\\\$0', (string) $text );
}
}

/**
 * Whether a PHP date format uses any of the given codes. An escaped letter is text, never a code.
 *
 * @since 1.26.0
 * @param string $format A PHP date format.
 * @param string $codes  The codes to look for, e.g. `'Aa'`.
 * @return bool
 */
if ( ! function_exists( 'bws_date_format_has_code' ) ) {
function bws_date_format_has_code( $format, $codes ) {
    foreach ( bws_date_format_parts( $format ) as $part ) {
        if ( $part['code'] && false !== strpos( $codes, $part['raw'] ) ) {
            return true;
        }
    }
    return false;
}
}

/**
 * A PHP date format with the given codes removed, and the literal text that belonged to them.
 *
 * THE rule for what goes with a removed code: a literal run touching a removed code goes,
 * unless it is the run right after a removed stretch that sits between two kept codes,
 * which stays as the joiner. So `F j, Y g:i A` without its time is `F j, Y`, without its
 * year is `F j g:i A`, and the separator in `F j, Y \a\t g:i A` leaves with the time. A run
 * between two kept codes always stays, and so does a format with no codes to remove.
 *
 * @since 1.26.0
 * @param string $format A PHP date format.
 * @param string $codes  The codes to remove, e.g. `'Yy'`.
 * @return string The format, trimmed of outer whitespace.
 */
if ( ! function_exists( 'bws_date_format_remove_codes' ) ) {
function bws_date_format_remove_codes( $format, $codes ) {
    $parts = bws_date_format_parts( $format );
    $n     = count( $parts );
    $kept  = static function ( $k ) use ( $parts, $codes ) {
        return false === strpos( $codes, $parts[ $k ]['raw'] );
    };

    $out = '';
    foreach ( $parts as $k => $part ) {
        if ( $part['code'] ) {
            $out .= $kept( $k ) ? $part['raw'] : '';
            continue;
        }
        // Runs and codes alternate, so a run's neighbours are codes or nothing.
        $prev_kept = $k > 0 ? $kept( $k - 1 ) : null;
        $next_kept = $k < $n - 1 ? $kept( $k + 1 ) : null;

        $keep = false !== $prev_kept && false !== $next_kept;
        if ( false === $prev_kept && true === $next_kept ) {
            // The run after a removed stretch: the joiner when a kept code comes before it.
            for ( $j = $k - 1; $j >= 0; $j-- ) {
                if ( $parts[ $j ]['code'] && $kept( $j ) ) {
                    $keep = true;
                    break;
                }
            }
        }
        $out .= $keep ? $part['raw'] : '';
    }

    return trim( $out );
}
}

/**
 * Format utilities collection. Every helper reads the format through
 * bws_date_format_parts(), so escaped text is never taken for a code.
 *
 * @since 3.0.0
 * @since 1.26.0 Escape-aware: the helpers ask bws_date_format_parts().
 * @since Unreleased `U`, `c` and `r` count as date and time codes (#213).
 * @return array Collection of utility functions
 */
if ( ! function_exists( 'bws_format_utils' ) ) {
function bws_format_utils() {
    static $utils = null;

    if ( null === $utils ) {
        // `U`, `c` and `r` each write a whole date and time: they count as both, and since
        // neither half can be cut out of one, removing a date or a time leaves them in place.
        $whole_codes      = 'Ucr';
        $time_part_codes  = 'GHghisuAa';
        $date_part_codes  = 'dDjlNSwzWFmMnYyLo';
        $time_codes       = $time_part_codes . $whole_codes;
        $date_codes       = $date_part_codes . $whole_codes;

        $utils = [
            'has_time' => function( $format ) use ( $time_codes ) {
                return bws_date_format_has_code( $format, $time_codes );
            },
            'has_date' => function( $format ) use ( $date_codes ) {
                return bws_date_format_has_code( $format, $date_codes );
            },
            'clean_format' => function( $format ) {
                return trim( preg_replace( '/\s+/', ' ', $format ) );
            },
            // The format's time codes and the text between them, or 'g:i A' when it has none.
            'extract_time' => function( $format ) use ( $time_codes ) {
                $other_codes = str_replace( str_split( $time_codes ), '', BWS_DATE_FORMAT_CODES );
                return bws_date_format_has_code( $format, $time_codes )
                    ? bws_date_format_remove_codes( $format, $other_codes )
                    : 'g:i A';
            },
            'remove_time' => function( $format ) use ( $time_part_codes ) {
                return bws_date_format_remove_codes( $format, $time_part_codes );
            },
            'remove_year' => function( $format ) {
                return bws_date_format_remove_codes( $format, 'Yy' );
            },
            'remove_date' => function( $format ) use ( $date_part_codes ) {
                return bws_date_format_remove_codes( $format, $date_part_codes );
            },
            // The format's day code, or 'j' when it has none.
            'extract_day' => function( $format ) {
                foreach ( bws_date_format_parts( $format ) as $part ) {
                    if ( $part['code'] && false !== strpos( 'dDjlNS', $part['raw'] ) ) {
                        return $part['raw'];
                    }
                }
                return 'j';
            },
        ];
    }

    return $utils;
}
}

// ===============================================
// ACF FIELD HELPERS
// ===============================================

/**
 * Detect time-only values from raw string when ACF return_format is unavailable.
 *
 * Used as a fallback for `$date_is_time_only` detection in `bws_parse_combined_date_time()`
 * when `bws_read_resolved_source_return_format()` answers null — e.g. flat
 * ACF repeater rows under GB Pro TYPE_OPTION / TYPE_POST_META loops, where ACF
 * subfield metadata isn't reachable via the resolved object_id. Without this,
 * `DateTime::createFromFormat('H:i:s', '14:30:00')` produces a DateTime at TODAY's
 * date + parsed time, and the time-only-inheritance branch is skipped because the
 * format-derived flag is false. (Issue #22 follow-up, bugfix v1.7.2.)
 *
 * Matches common ACF time-only storage shapes: `14:30:00`, `14:30`, `2:30 PM`,
 * `02:30 pm`. Rejects anything containing date separators (`-`, `/`) or alpha
 * month tokens.
 *
 * @since 1.7.2
 * @param mixed $value Raw ACF-stored value.
 * @return bool True when value parses as time-only.
 */
if ( ! function_exists( 'bws_value_looks_time_only' ) ) {
function bws_value_looks_time_only( $value ) {
    if ( ! is_string( $value ) || '' === $value ) {
        return false;
    }
    $trimmed = trim( $value );
    return (bool) preg_match( '/^\d{1,2}:\d{2}(:\d{2})?(\s*[ap]m)?$/i', $trimmed );
}
}

// ===============================================
// DATE/TIME PARSING FUNCTIONS
// ===============================================

/**
 * Parse combined date/time from separate or combined fields.
 *
 * INVARIANT: a field's return format is read once per field by
 * `bws_read_resolved_source_return_format()`, which owns the object id the field's
 * config is read from, a repeater row's included. This function derives no object id
 * of its own, and `bws_parse_acf_date_value()` takes the format it is given.
 *
 * @invariant The VALUE read is a SEPARATE step from the field's format read: the value
 * is read off the resolved source by kind (the read closure below), the format by the
 * reader beside it. A site source's value goes through the one gated site-option
 * reader, and the `'option'` sentinel exists only on the format side.
 *
 * @invariant `has_time` is THE date-only decision for a side (FW-195): false means the
 * value is its whole day, and `date` holds that day's first instant, an anchor and not a
 * time. It is decided by the field's return format (does it name a time), or, when a
 * separate time field is read, true. Only where the format is unreachable does the
 * value's shape decide (the stopgap below). bws_datetime_side_shows_time() is the one
 * reader the displays share.
 *
 * @invariant Kind dispatch (FW-3a): the read target is the factory's resolved-source payload,
 * built by the callers (bws_datetime_term_source() / bws_datetime_post_source() and the site
 * payload). All branching below is on `kind` — never reintroduce string-shape sniffing of the
 * first arg.
 *
 * @since 3.0.0
 * @since 1.15.0 First arg accepts a resolved-source payload (FW-3a).
 * @since 1.26.0 The first arg is only ever the payload.
 * @since 1.21.0 `meta_row` VALUE leg (FW-74) — a repeater row reads its sub-field
 *               through the L2 seam.
 * @since 1.26.0 A repeater row's sub-field format is read too (FW-3), so a row
 *               date parses and displays in its field's return format.
 * @since Unreleased A Timestamp, ISO or RFC return format is not handed on for display (#213).
 * @param array $target Resolved source (the factory's payload shape)
 * @param string $date_field Primary date/datetime/time field key
 * @param string $time_field Optional time field key
 * @param string $context 'start', 'end', or 'datetime'
 * @param DateTime|null $inherit_date Date to inherit for time-only fields
 * @param array $options Tag options for date_time_separator
 * @return array Combined result with 'date', 'has_time', 'time_only', 'formats'
 */
if ( ! function_exists( 'bws_parse_combined_date_time' ) ) {
function bws_parse_combined_date_time( $target, $date_field, $time_field, $context, $inherit_date = null, $options = [], $instance = null ) {
    $result = [
        'date'      => null,
        'has_time'  => false,
        'time_only' => null,
        'formats'   => [
            'date_format' => null,
            'time_format' => null,
            'combined_format' => null,
        ],
    ];

    // ONE value read for both of this parse's fields: the L2 seam's string half
    // (bws_read_resolved_source()) for term, id-carrying post, site and repeater-row
    // sources — a date field is a scalar, so the seam's own coercion is the read
    // datetime wants, and the kind dispatch (and the site option gates) live there once.
    // The site arm is the one gated option reader, not a flat get_field() on the options
    // page: a deliberate FW-3 decision, which is why docs/tag-reference.md states the
    // site read by its consequence only.
    //
    // A query loop's repeater row arrives as a meta_row source like any other row (the
    // factory's step 2d), so there is no exception here.
    //
    // THE VALUE HALF ONLY; the format is the reader beside it (the invariant in this
    // function's docblock). An answer of null (a value and no format) leaves the parse
    // format-agnostic.
    $read_value = static function ( $field ) use ( $target, $instance ) {
        return $field ? bws_read_resolved_source( $target, $field, $instance ) : null;
    };

    // The PARSE prefers a field's stored value: the seam's value is formatted in the
    // site's language, the stored one is not. Called only with a value the seam answered
    // (bws_read_resolved_source_stored_date()'s PHPDoc has why that matters). A stored
    // time the return format does not show is dropped: a date-only side holds its day's
    // first instant (the `has_time` invariant above).
    $parse = static function ( $field, $value, $format, $on = null ) use ( $target ) {
        $stored = bws_read_resolved_source_stored_date( $target, (string) $field );
        if ( ! $stored ) {
            return bws_parse_acf_date_value( $value, $format, $on );
        }
        $date = bws_parse_acf_date_value( $stored['value'], $stored['format'], $on );
        if ( $date && $format && ! bws_format_utils()['has_time']( $format ) ) {
            $date->setTime( 0, 0, 0 );
        }
        return $date;
    };

    // Get primary field value and format
    $date_value  = $read_value( $date_field );
    $date_format = bws_read_resolved_source_return_format( $target, (string) $date_field );

    // Get time field value and format
    $time_value  = $read_value( $time_field );
    $time_format = bws_read_resolved_source_return_format( $target, (string) $time_field );

    $utils = bws_format_utils();

    // Parse primary field
    $date_obj = null;
    if ( $date_value ) {
        $date_obj = $parse( $date_field, $date_value, $date_format );
    }

    // Determine field types. Primary signal: ACF return_format. Fallback when it is
    // unreachable (e.g. a query loop's repeater row whose enclosing loop is unknown, see
    // bws_loop_row_fields()): inspect the raw value string for
    // time-only shape and the parsed DateTime for a non-midnight time portion. Without
    // this fallback, time-only end fields lose start-date inheritance and render with
    // today's date (issue #22 follow-up).
    $date_is_time_only = $date_format
        ? ( ! $utils['has_date']( $date_format ) && $utils['has_time']( $date_format ) )
        : bws_value_looks_time_only( $date_value );
    // Detect time presence in fallback mode by scanning raw value for a time
    // separator (`:`). Date-only strings ("2026-05-25") lack it; full datetimes
    // ("2026-05-25 14:00:00") and time-only strings ("14:30:00") have it. The parsed
    // DateTime cannot tell: a date-only value holds its day's first instant there.
    // A stopgap against the field-type rule, kept only for a source whose format is
    // unreachable (the cases above).
    $value_has_time_chars = is_string( $date_value ) && false !== strpos( $date_value, ':' );
    $date_has_time = $date_format
        ? $utils['has_time']( $date_format )
        : ( $date_is_time_only || $value_has_time_chars );

    // A return format written in one whole date-time code (Timestamp `U`, ISO `c`, RFC `r`)
    // says how the value is stored, not how a person reads it. It parses the value and
    // decides the time above, but is never handed on as a display format, so the display
    // takes the WordPress date and time settings instead. The same holds for a time field.
    $for_display = static function ( $format ) {
        return $format && bws_date_format_has_code( $format, 'Ucr' ) ? null : $format;
    };
    $display_format      = $for_display( $date_format );
    $time_display_format = $for_display( $time_format );

    // Parse time field, on the date it belongs to
    $end_date = 'end' === $context ? $inherit_date : null;
    $time_obj = null;
    if ( $time_value ) {
        $time_obj = $parse( $time_field, $time_value, $time_format, $date_obj ?: $end_date );
    }

    // Handle time-only primary field
    if ( $date_is_time_only && $date_obj ) {
        if ( $end_date ) {
            // Inherit date from start for time-only end field
            $result['date'] = $parse( $date_field, $date_value, $date_format, $end_date );
            $result['has_time'] = true;
            $result['formats']['combined_format'] = $date_format;
        } else {
            // Time-only without date to inherit
            $result['time_only'] = $date_obj;
            $result['formats']['time_format'] = $date_format;
        }

        return $result;
    }

    // Handle combined datetime or date-only field
    if ( $date_obj ) {
        $result['date'] = $date_obj;
        $result['has_time'] = $date_has_time;
        $result['formats']['date_format'] = $display_format;

        // Override/add time from separate field if provided
        if ( $time_obj ) {
            $result['date']     = $time_obj;
            $result['has_time'] = true;
            $result['formats']['time_format'] = $time_display_format;

            // Build combined format with configurable separator (only when using separate fields).
            // The separator is plain text, escaped here in memory only; the stored option is never touched.
            $date_only_format = $utils['remove_time']( $display_format ?: 'F j, Y' );
            $time_only_format = $time_display_format ?: 'g:i A';
            $date_time_separator = ! empty( $options['date_time_separator'] ) ? $options['date_time_separator'] : ', ';
            $result['formats']['combined_format'] = $date_only_format . bws_date_format_escape_text( $date_time_separator ) . $time_only_format;
        } else {
            // Use the original format as-is (already contains proper date/time formatting)
            $result['formats']['combined_format'] = $display_format;
        }
    }
    // Handle time-only field without date field (end time case)
    elseif ( $time_obj && $inherit_date && $context === 'end' ) {
        // The end time, already on the start's date
        $result['date'] = $time_obj;
        $result['has_time'] = true;
        $result['formats']['time_format'] = $time_display_format;
        $result['formats']['combined_format'] = $time_display_format ?: 'g:i A';
    }
    // A time field given with no primary field and no date to inherit is a time-only read
    // (a start given only as `startTimeKey`, or an end after a time-only start), the same
    // result a time-only primary field produces above.
    elseif ( $time_obj && ! $date_field ) {
        $result['time_only'] = $time_obj;
        $result['formats']['time_format'] = $time_display_format;
    }

    return $result;
}
}

/**
 * The parse result for a VERB read (`now`, `published`, `modified`): the same shape
 * bws_parse_combined_date_time() returns, with no field behind it.
 *
 * `now` is a moment with a time. `published` and `modified` are the post's own dates and
 * read only from a post source with an entity; any other source (a term, the site, a row,
 * nothing) leaves `date` null, the empty read that takes the fallback. A post date is shown
 * as a date, with no time.
 *
 * @since 1.26.0
 * @param string $verb   `now`, `published` or `modified`.
 * @param array  $source Resolved source (the factory's payload shape).
 * @return array Parse result; `date` is null when there is nothing to read.
 */
if ( ! function_exists( 'bws_datetime_verb_result' ) ) {
function bws_datetime_verb_result( $verb, $source ) {
    $result = [
        'date'      => null,
        'has_time'  => false,
        'time_only' => null,
        'formats'   => [ 'date_format' => null, 'time_format' => null, 'combined_format' => null ],
    ];

    if ( 'now' === $verb ) {
        $result['date']     = new DateTime( 'now', wp_timezone() );
        $result['has_time'] = true;
    } elseif ( 'post' === ( $source['kind'] ?? '' ) && ! empty( $source['id'] ) ) {
        $when = get_post_datetime( (int) $source['id'], 'published' === $verb ? 'date' : 'modified' );
        if ( $when ) {
            $result['date'] = DateTime::createFromImmutable( $when );
        }
    }

    return $result;
}
}

/**
 * A formatted date with its month, weekday and am/pm words put back into English, for a
 * parse with the format that produced it.
 *
 * WordPress formats dates in the site's language (`date_i18n()`, which ACF's formatted
 * values go through), and PHP parses English words only. The words come from the loaded
 * `$wp_locale`: full and short month names, the declined (genitive) month names, full and
 * short weekday names, and am/pm. Matching ignores case and takes whole words only.
 *
 * NOT RESTORED: the ORDER. Where a locale declines months, WordPress also moves the day
 * ahead of the month for a format with `F j`, so the value no longer matches its format
 * and the parse that follows fails; the tag shows its fallback.
 *
 * @since Unreleased
 * @param string $value Formatted date.
 * @return string The value with its words in English; unchanged when no locale is loaded.
 */
if ( ! function_exists( 'bws_date_words_to_english' ) ) {
function bws_date_words_to_english( string $value ): string {
    global $wp_locale;
    static $cache = null;

    if ( ! is_object( $wp_locale ) || empty( $wp_locale->month ) || '' === $value ) {
        return $value;
    }

    // One map per locale object; switch_to_locale() loads a new one. The cache holds the
    // object itself, so it is compared by identity and never mistaken for a later one.
    if ( null === $cache || $cache['locale'] !== $wp_locale ) {
        $lower = function_exists( 'mb_strtolower' ) ? 'mb_strtolower' : 'strtolower';
        $words = array();
        $add   = static function ( $local, string $english ) use ( &$words, $lower ) {
            $local = $lower( (string) $local );
            if ( '' !== $local && $local !== $lower( $english ) && ! isset( $words[ $local ] ) ) {
                $words[ $local ] = $english;
            }
        };
        for ( $m = 1; $m <= 12; $m++ ) {
            $mm      = sprintf( '%02d', $m );
            $name    = $wp_locale->month[ $mm ] ?? '';
            $english = gmdate( 'F', gmmktime( 0, 0, 0, $m, 1, 2000 ) );
            $add( $name, $english );
            $add( $wp_locale->month_genitive[ $mm ] ?? '', $english );
            $add( $wp_locale->month_abbrev[ $name ] ?? '', $english );
        }
        for ( $d = 0; $d < 7; $d++ ) {
            $name    = $wp_locale->weekday[ $d ] ?? '';
            $english = gmdate( 'l', gmmktime( 0, 0, 0, 1, 2 + $d, 2000 ) ); // 2000-01-02 was a Sunday.
            $add( $name, $english );
            $add( $wp_locale->weekday_abbrev[ $name ] ?? '', $english );
        }
        foreach ( (array) ( $wp_locale->meridiem ?? array() ) as $english => $local ) {
            $add( $local, (string) $english );
        }

        // Longest first, so a word is never taken for a shorter one it begins with.
        $keys = array_keys( $words );
        usort( $keys, static function ( $a, $b ) { return strlen( $b ) - strlen( $a ); } );
        $quoted = array_map( static function ( $w ) { return preg_quote( $w, '/' ); }, $keys );

        $cache = array(
            'locale'  => $wp_locale,
            'lower'   => $lower,
            'words'   => $words,
            'pattern' => $keys ? '/(?<![\pL\pN])(?:' . implode( '|', $quoted ) . ')(?![\pL\pN])/iu' : null,
        );
    }

    if ( null === $cache['pattern'] ) {
        return $value;
    }
    $translated = preg_replace_callback(
        $cache['pattern'],
        static function ( $match ) use ( $cache ) {
            return $cache['words'][ ( $cache['lower'] )( $match[0] ) ] ?? $match[0];
        },
        $value
    );
    return is_string( $translated ) ? $translated : $value;
}
}

/**
 * Parse ACF date value with intelligent format detection and timezone handling
 *
 * CRITICAL TIMEZONE HANDLING:
 * ACF date fields store plain strings like "2025-01-16" without timezone info.
 * When creating DateTime objects, PHP needs a timezone context to interpret these strings.
 *
 * THE PROBLEM WITHOUT TIMEZONE HANDLING:
 * - PHP defaults to server timezone (often UTC) when parsing date strings
 * - DateTime("2025-01-16") becomes "2025-01-16 00:00:00 UTC"
 * - getTimestamp() converts to Unix timestamp (seconds since epoch in UTC)
 * - wp_date() then converts that UTC timestamp to WP timezone (e.g., EST = UTC-5)
 * - Result: "2025-01-16 00:00:00 UTC" displays as "2025-01-15 19:00:00 EST"
 * - You get WRONG DATES (off by one day, especially noticeable late at night)
 *
 * THE SOLUTION:
 * Pass wp_timezone() when creating DateTime objects so dates are parsed in WP timezone:
 * "2025-01-16" means "2025-01-16 in my site's timezone", not "2025-01-16 UTC".
 *
 * Every returned DateTime is in site time, a value that names its own offset or zone
 * included: the displays compare days, years, midnight and am/pm on it directly.
 *
 * A date-only value is its whole day, and the parse anchors it at the day's first
 * instant in site time (01:00 where daylight saving begins at midnight). The anchor is
 * not a time the value has: the caller's `has_time` says so, and a side without one
 * never prints a time (bws_datetime_side_shows_time()).
 *
 * @since 3.1.1 - Added timezone handling to prevent date shifting
 * @since 1.26.0 A date-only value is anchored at its day's first instant (FW-195).
 * @since 1.26.0 Takes the field's return format, not a field key and object id.
 * @since Unreleased Returns site time; takes `$on`.
 * @param mixed $date_value Date value from ACF
 * @param string|null $return_format The field's configured return format, when known
 * @param DateTime|null $on The date a time value belongs to. It replaces the parsed date
 *                          before conversion, so the value's own offset is read on that day.
 * @return DateTime|false DateTime object or false
 */
if ( ! function_exists( 'bws_parse_acf_date_value' ) ) {
function bws_parse_acf_date_value( $date_value, $return_format = null, $on = null ) {
    $date = bws_parse_date_as_written( $date_value, $return_format );
    if ( ! $date ) {
        return false;
    }
    if ( $on ) {
        $date->setDate( (int) $on->format( 'Y' ), (int) $on->format( 'm' ), (int) $on->format( 'd' ) );
    }
    return $date->setTimezone( wp_timezone() );
}
}

/**
 * bws_parse_acf_date_value()'s three attempts. A timed value comes back in the zone it
 * names, if any; a date-only one is already anchored in site time.
 *
 * @since Unreleased
 * @param mixed       $date_value    Date value.
 * @param string|null $return_format The field's return format, when known.
 * @return DateTime|false
 */
if ( ! function_exists( 'bws_parse_date_as_written' ) ) {
function bws_parse_date_as_written( $date_value, $return_format = null ) {
    if ( empty( $date_value ) ) {
        return false;
    }

    // Get WordPress timezone - CRITICAL for correct date interpretation
    // Without this, dates get parsed in server timezone (often UTC) causing date shifts
    $wp_timezone = wp_timezone();

    // First attempt: the field's configured return format (most reliable)
    if ( $return_format ) {
        // Parse date in WP timezone - prevents "2025-01-16" from being interpreted as UTC
        $date = DateTime::createFromFormat( $return_format, $date_value, $wp_timezone );
        if ( ! ( $date && $date->format( $return_format ) === $date_value ) ) {
            // A value formatted in the site's language parses once its words are English.
            // The round trip above cannot vouch for it (it would print English), so the
            // parse itself must be clean: no overflow such as 31 February, no leftover text.
            $english = bws_date_words_to_english( (string) $date_value );
            $date    = $english !== $date_value ? DateTime::createFromFormat( $return_format, $english, $wp_timezone ) : false;
            $errors  = DateTime::getLastErrors();
            if ( is_array( $errors ) && ( $errors['warning_count'] || $errors['error_count'] ) ) {
                $date = false;
            }
        }
        if ( $date ) {
            // createFromFormat() fills an unnamed time with the current one; a date-only
            // value takes its day's first instant instead.
            $utils = bws_format_utils();
            return $utils['has_time']( $return_format ) ? $date : new DateTime( $date->format( 'Y-m-d' ), $wp_timezone );
        }
    }

    // Second attempt: Common format fallbacks
    $common_formats = [
        // Date + Time formats (most specific first)
        'F j, Y, g:i A', 'F j, Y, h:i A', // Full month name formats with comma
        'F j, Y g:i A', 'F j, Y h:i A',   // Full month name without comma before time
        'm/d/Y h:i A', 'd/m/Y h:i A',     // 12-hour with leading zeros
        'm/d/Y g:i A', 'd/m/Y g:i A',     // 12-hour without leading zeros
        'm/d/Y H:i:s', 'd/m/Y H:i:s',     // 24-hour
        'Y-m-d H:i:s', 'Y-m-d\TH:i:s', 'Y-m-d h:i A', 'Y-m-d g:i A',
        // Date only formats
        'Y-m-d', 'Ymd', 'm/d/Y', 'd/m/Y', 'F j, Y',
        // Time only formats
        'h:i A', 'g:i A', 'h:i a', 'g:i a', 'H:i:s', 'H:i',
        // ISO formats
        'c', DATE_ATOM, DATE_RFC3339,
    ];

    $utils = bws_format_utils();

    foreach ( $common_formats as $format ) {
        // Parse with WP timezone for consistent date interpretation
        $date = DateTime::createFromFormat( $format, $date_value, $wp_timezone );
        if ( $date && $date->format( $format ) === $date_value ) {
            // As in the first attempt: a date-only value takes its day's first instant.
            return $utils['has_time']( $format ) ? $date : new DateTime( $date->format( 'Y-m-d' ), $wp_timezone );
        }
    }

    // Third attempt: Direct DateTime parsing
    // A date whose four-digit number the parse does not read as the year read it as
    // something else, most often a clock time ("5 mars 2027" is 20:27 on March 5 of the
    // current year): refuse it, so the tag shows its fallback and never a wrong date. A
    // value with no day or month names no date to lose a year from, and a signed number is
    // a zone offset ("10:00 +0100").
    $parsed = date_parse( $date_value );
    if ( false === $parsed['year']
        && ( false !== $parsed['month'] || false !== $parsed['day'] )
        && preg_match( '/(?<![\d+\-])\d{4}(?!\d)/', $date_value ) ) {
        return false;
    }
    try {
        // Use WP timezone for parsing - critical for correct date interpretation
        $date = new DateTime( $date_value, $wp_timezone );
        if ( $date->format( 'Y' ) > 1900 ) {
            // A date-only input is its written day in site time, even when it names a zone
            // ("2026-03-09 UTC"), which would otherwise anchor it in that zone and show the
            // previous day west of it. An input with a time, or a relative one ("+1 day",
            // which resolves to the current time), keeps its instant. Beside a written day a
            // weekday name only labels it, but date_parse() then reports a relative part and
            // hour 0, so that day is judged with the name taken out.
            $written = false === $parsed['day']
                ? $parsed
                : date_parse( preg_replace( '/\b(?:mon|tue|wed|thu|fri|sat|sun)[a-z]*\b\.?,?/i', '', $date_value ) );
            if ( false === $written['hour'] && empty( $written['relative'] ) ) {
                $date = new DateTime( $date->format( 'Y-m-d' ), $wp_timezone );
            }
            return $date;
        }
    } catch ( Exception $e ) {
        // Failed to parse
    }

    return false;
}
}

// ===============================================
// FORMAT BUILDING
// ===============================================

/**
 * Build format string for single date/time tag
 *
 * @since 3.0.0
 * @param array $options Tag options
 * @param array $result Parsed date/time result
 * @param bool $include_date Whether to include date
 * @param bool $include_time Whether to include time
 * @return string Format string
 */
if ( ! function_exists( 'bws_build_single_format' ) ) {
function bws_build_single_format( $options, $result, $include_date, $include_time ) {
    $format_type = $options['format_type'] ?? 'auto';
    $utils = bws_format_utils();

    // Custom format takes precedence
    if ( $format_type === 'custom' && ! empty( $options['custom_format'] ) ) {
        $format = $options['custom_format'];
    }
    // Auto format from ACF
    elseif ( $result['formats']['combined_format'] ) {
        $format = $result['formats']['combined_format'];
    }
    // Fallback: use WordPress date/time format settings.
    else {
        $date_fmt = get_option( 'date_format', 'F j, Y' );
        $format   = $include_time
            ? $date_fmt . ' ' . get_option( 'time_format', 'g:i A' )
            : $date_fmt;
    }

    // Apply date/time only filters
    if ( ! $include_date && $utils['has_date']( $format ) ) {
        $format = $utils['remove_date']( $format );
    }
    if ( ! $include_time && $utils['has_time']( $format ) ) {
        $format = $utils['remove_time']( $format );
    }

    // Add missing components if needed. Gap-fill style: ACF field format first,
    // then WordPress option defaults (not hardcoded constants).
    if ( $include_time && ! $utils['has_time']( $format ) ) {
        $time_format = $result['formats']['time_format'] ?: get_option( 'time_format', 'g:i A' );
        $format .= ' ' . $time_format;
    }
    if ( $include_date && ! $utils['has_date']( $format ) ) {
        $date_format = $result['formats']['date_format'] ?: get_option( 'date_format', 'F j, Y' );
        $format = $utils['remove_time']( $date_format ) . ' ' . $format;
    }

    return $utils['clean_format']( $format );
}
}

/**
 * Build format string for range date/time tag
 *
 * @since 3.0.0
 * @param array $options Tag options
 * @param array $start_result Start date/time result
 * @param array|null $end_result End date/time result
 * @param bool $include_time Whether to include time
 * @return string Format string
 */
if ( ! function_exists( 'bws_build_range_format' ) ) {
function bws_build_range_format( $options, $start_result, $end_result, $include_time ) {
    $format_type = $options['format_type'] ?? 'auto';
    $utils = bws_format_utils();

    // Custom format takes precedence
    if ( $format_type === 'custom' && ! empty( $options['custom_format'] ) ) {
        $format = $options['custom_format'];
    }
    // Auto format from ACF - prefer combined format from start
    elseif ( $start_result['formats']['combined_format'] ) {
        $format = $start_result['formats']['combined_format'];
    }
    // Fallback: use WordPress date/time format settings.
    else {
        $date_fmt = get_option( 'date_format', 'F j, Y' );
        $format   = $include_time
            ? $date_fmt . ' ' . get_option( 'time_format', 'g:i A' )
            : $date_fmt;
    }

    // Reconcile components vs. style: `as` (via $include_time / always-on date
    // for the range path) decides WHICH components render; the format string only
    // supplies their STYLE. Complete or strip the format symmetrically so a
    // date-only custom format and a time-only custom format behave consistently.
    // Gap-fill style for a missing component comes from the ACF field format
    // first, then WordPress option defaults.
    $include_date = empty( $options['time_only'] );

    // Strip components the selection excludes.
    if ( ! $include_time && $utils['has_time']( $format ) ) {
        $format = $utils['remove_time']( $format );
    }
    if ( ! $include_date && $utils['has_date']( $format ) ) {
        $format = $utils['remove_date']( $format );
    }

    // Add components the selection includes but the format omits.
    if ( $include_time && ! $utils['has_time']( $format ) ) {
        $time_format = $start_result['formats']['time_format'] ?: get_option( 'time_format', 'g:i A' );
        $format     .= ' ' . $time_format;
    }
    if ( $include_date && ! $utils['has_date']( $format ) ) {
        $date_format = $utils['remove_time']( $start_result['formats']['date_format'] ?: get_option( 'date_format', 'F j, Y' ) );
        $format      = $date_format . ' ' . $format;
    }

    return $utils['clean_format']( $format );
}
}

/**
 * Resolve the time format string for a time display — THE one place the time half of
 * a read gets its style, for a single read, a one-ended range and both
 * ends of a two-ended one.
 *
 * Precedence: a custom format string (reduced to its time tokens, if it
 * contains any) → the format of a separate time field or a time-only field →
 * the time tokens of the datetime field's own return format → the WordPress
 * time_format option. Never hardcodes 'g:i A' except as the final WP-default fallback.
 *
 * @since 1.7.4
 * @since 1.26.0 The datetime field's own return format joins the chain, ahead of
 *                   the WordPress option.
 * @param array $options      Tag options (may contain format_type / custom_format).
 * @param array $start_result Parsed start result (formats.time_format, formats.combined_format).
 * @return string A PHP date() time-format string.
 */
if ( ! function_exists( 'bws_resolve_time_only_format' ) ) {
function bws_resolve_time_only_format( $options, $start_result ) {
    $utils = bws_format_utils();

    // 1. Custom format, reduced to its time component (if it has one).
    if ( ( $options['format_type'] ?? '' ) === 'custom' && ! empty( $options['custom_format'] ) ) {
        $custom = $options['custom_format'];
        if ( $utils['has_time']( $custom ) ) {
            return $utils['remove_date']( $custom );
        }
    }

    // 2. A separate time field's (or a time-only field's) own format.
    if ( ! empty( $start_result['formats']['time_format'] ) ) {
        return $start_result['formats']['time_format'];
    }

    // 3. The datetime field's own return format, when it carries time tokens.
    $combined = $start_result['formats']['combined_format'] ?? '';
    if ( $combined && $utils['has_time']( $combined ) ) {
        return $utils['clean_format']( $utils['remove_date']( $combined ) );
    }

    // 4. WordPress option default.
    return get_option( 'time_format', 'g:i A' );
}
}

/**
 * Whether one side of a read shows a time. THE per-side rule both displays read: the time
 * display (bws_format_time_display()) and the date range (bws_format_date_range()'s flags).
 *
 * A side shows a time when its parse says it has one: a time-only read, or a dated read
 * with `has_time`. A date-only value's DateTime still holds its day's first instant (the
 * parse's anchor), which is not a time the value has, so a date-only side shows none,
 * whatever the midnight setting. Which side counts as date-only is
 * bws_parse_combined_date_time()'s to decide.
 *
 * @since 1.26.0
 * @param array|null $result A parse result, or null for a missing side.
 * @return bool
 */
if ( ! function_exists( 'bws_datetime_side_shows_time' ) ) {
function bws_datetime_side_shows_time( $result ) {
    return (bool) $result && ( $result['time_only'] || ( $result['date'] && $result['has_time'] ) );
}
}

/**
 * Format the time half of a read — THE one time display, for the single core and the
 * range core alike.
 *
 * `$start` and `$end` are parse results from bws_parse_combined_date_time(). Which side
 * shows a time is bws_datetime_side_shows_time()'s rule. A side with no time is skipped,
 * one side prints bare, two print as a time range. The style comes from
 * bws_resolve_time_only_format() for both sides; the midnight rule is the same one the
 * date-time display applies (`hide_midnight`).
 *
 * Returns '' when there is nothing to show, which the caller turns into the fallback.
 *
 * @since 1.26.0
 * @param array      $start   Parsed start result.
 * @param array|null $end     Parsed end result, or null for a one-sided read.
 * @param array      $options Normalized tag options.
 * @return string
 */
if ( ! function_exists( 'bws_format_time_display' ) ) {
function bws_format_time_display( $start, $end, $options ) {
    // No start at all means no read, even when an end exists.
    if ( ! $start['date'] && ! $start['time_only'] ) {
        return '';
    }

    // `as:date` only reaches here for a start with no date (a time-only field), which has no
    // date to show.
    if ( ! empty( $options['date_only'] ) ) {
        return '';
    }

    $moment = static function ( $result ) {
        if ( ! bws_datetime_side_shows_time( $result ) ) {
            return null;
        }
        return $result['time_only'] ?: $result['date'];
    };

    $first  = $moment( $start );
    $second = $moment( $end );
    $time_format   = bws_resolve_time_only_format( $options, $start );
    $hide_midnight = ! empty( $options['hide_midnight'] );

    if ( $first && $second ) {
        return bws_format_time_range( $first, $second, $hide_midnight, $time_format, $options['separator'] ?? '–' );
    }

    // One side alone is held to the sentinels bws_format_time_range() applies to that side of
    // a pair: 00:00 is no start time, and 23:59 on an END is no end time.
    $only = $first ?: $second;
    if ( ! $only ) {
        return '';
    }
    $no_time = $first ? array( '00:00' ) : array( '00:00', '23:59' );
    if ( $hide_midnight && in_array( $only->format( 'H:i' ), $no_time, true ) ) {
        return '';
    }
    return wp_date( $time_format, $only->getTimestamp() );
}
}

// ===============================================
// DATE/TIME FORMATTING
// ===============================================

/**
 * Format single date/time with options
 *
 * @since 3.0.0
 * @param DateTime $date Date object
 * @param string $format Date format
 * @param array $options Tag options
 * @return string Formatted date/time
 */
if ( ! function_exists( 'bws_format_single_date_time' ) ) {
function bws_format_single_date_time( $date, $format, $options ) {
    // Safety check - must have valid date
    if ( ! $date || ! is_a( $date, 'DateTime' ) ) {
        return '';
    }

    $omit_current_year = ! empty( $options['omit_current_year'] );
    $hide_midnight = ! empty( $options['hide_midnight'] );
    $current_year = wp_date( 'Y' );
    $utils = bws_format_utils();

    // Remove year if current year
    if ( $omit_current_year && $date->format( 'Y' ) === $current_year ) {
        $format = $utils['remove_year']( $format );
    }

    // Hide the time when it's midnight.
    if ( $hide_midnight && $utils['has_time']( $format ) && $date->format( 'H:i' ) === '00:00' ) {
        $format = $utils['remove_time']( $format );
    }

    return wp_date( $format, $date->getTimestamp() );
}
}

/**
 * Format date range with smart redundancy removal
 *
 * @since 3.0.0
 * @param DateTime $start_date Start date
 * @param DateTime|null $end_date End date (optional)
 * @param string $format Date format string
 * @param array $options Tag options
 * @param bool $start_has_time Whether the start side shows a time (bws_datetime_side_shows_time()).
 * @param bool $end_has_time   Whether the end side shows a time.
 * @return string Formatted date range
 * @since 1.26.0 Per-side `$start_has_time` / `$end_has_time` (FW-195).
 */
if ( ! function_exists( 'bws_format_date_range' ) ) {
function bws_format_date_range( $start_date, $end_date, $format, $options, $start_has_time = true, $end_has_time = true ) {
    // Safety check - must have valid start date
    if ( ! $start_date || ! is_a( $start_date, 'DateTime' ) ) {
        return '';
    }

    $separator = $options['separator'] ?? '–';
    $omit_current_year = ! empty( $options['omit_current_year'] );
    $hide_midnight = ! empty( $options['hide_midnight'] );
    $current_year = wp_date( 'Y' );
    $utils = bws_format_utils();

    // Single date case
    if ( ! $end_date ) {
        return bws_format_single_date( $start_date, $format, $omit_current_year, $hide_midnight, $current_year, $utils );
    }

    // Cross-year override: when the two endpoints fall in different years, the
    // year is meaningful even if one endpoint is the current year — omitting it
    // would produce lopsided output (e.g. "August 12, 2025–June 1"). Suppress
    // current-year omission for the whole range so both years render.
    if ( $start_date->format( 'Y' ) !== $end_date->format( 'Y' ) ) {
        $omit_current_year = false;
    }

    // Same day with time range
    if ( $start_date->format( 'Y-m-d' ) === $end_date->format( 'Y-m-d' ) ) {
        return bws_format_same_day_range( $start_date, $end_date, $format, $omit_current_year, $hide_midnight, $current_year, $utils, $start_has_time, $end_has_time, $separator, ! empty( $options['date_time_separator'] ) ? $options['date_time_separator'] : ', ' );
    }

    // Different days - build smart range
    return bws_format_multi_day_range( $start_date, $end_date, $format, $separator, $omit_current_year, $hide_midnight, $current_year, $utils, $start_has_time, $end_has_time );
}
}

/**
 * Format single date with options
 *
 * @since 3.0.0
 * @param DateTime $date Date object
 * @param string $format Date format
 * @param bool $omit_current_year Whether to omit current year
 * @param bool $hide_midnight Whether to hide a midnight time
 * @param string $current_year Current year
 * @param array $utils Utility functions
 * @return string Formatted date
 */
if ( ! function_exists( 'bws_format_single_date' ) ) {
function bws_format_single_date( $date, $format, $omit_current_year, $hide_midnight, $current_year, $utils ) {
    // Safety check - must have valid date
    if ( ! $date || ! is_a( $date, 'DateTime' ) ) {
        return '';
    }

    // Remove year if current year
    if ( $omit_current_year && $date->format( 'Y' ) === $current_year ) {
        $format = $utils['remove_year']( $format );
    }

    // Hide the time when it's midnight.
    if ( $hide_midnight && $utils['has_time']( $format ) && $date->format( 'H:i' ) === '00:00' ) {
        $format = $utils['remove_time']( $format );
    }

    return wp_date( $format, $date->getTimestamp() );
}
}

/**
 * Format same day range with intelligent time handling
 *
 * @since 3.0.0
 * @param DateTime $start Start date
 * @param DateTime $end End date
 * @param string $format Date format
 * @param bool $omit_current_year Whether to omit current year
 * @param bool $hide_midnight Whether to hide a midnight time
 * @param string $current_year Current year
 * @param array $utils Utility functions
 * @param bool $start_has_time Whether the start side shows a time.
 * @param bool $end_has_time   Whether the end side shows a time.
 * @param string $separator    Text between the two times: the tag's Range Separator.
 * @param string $date_time_separator Text between the date and the time: the tag's Date/Time Separator.
 * @return string Formatted date range
 * @since 1.26.0 Per-side time flags (FW-195); `$separator`, `$date_time_separator`.
 */
if ( ! function_exists( 'bws_format_same_day_range' ) ) {
function bws_format_same_day_range( $start, $end, $format, $omit_current_year, $hide_midnight, $current_year, $utils, $start_has_time = true, $end_has_time = true, $separator = '–', $date_time_separator = ', ' ) {
    // Safety checks - must have valid dates
    if ( ! $start || ! is_a( $start, 'DateTime' ) || ! $end || ! is_a( $end, 'DateTime' ) ) {
        return '';
    }

    $has_time = $utils['has_time']( $format );

    // Date part without time. A Date/Time Separator in the format leaves with the time
    // (bws_date_format_remove_codes()), so it is not printed twice.
    $date_format = $utils['remove_time']( $format );

    // Remove year if current year
    if ( $omit_current_year && $start->format( 'Y' ) === $current_year ) {
        $date_format = $utils['remove_year']( $date_format );
    }

    $date_part = wp_date( $date_format, $start->getTimestamp() );

    // A side with no time shows none, so the other side's time follows the date alone,
    // hidden by bws_format_time_display()'s one-side rule when it marks no time.
    if ( $has_time && ! ( $start_has_time && $end_has_time ) ) {
        $only    = $start_has_time ? $start : ( $end_has_time ? $end : null );
        $no_time = $start_has_time ? array( '00:00' ) : array( '00:00', '23:59' );
        if ( ! $only || ( $hide_midnight && in_array( $only->format( 'H:i' ), $no_time, true ) ) ) {
            return $date_part;
        }
        return $date_part . $date_time_separator . wp_date( $utils['extract_time']( $format ), $only->getTimestamp() );
    }

    // Handle time range if applicable. The time part of the range renders in the
    // format's own time tokens (#25) — extract_time falls back to 'g:i A' when
    // the format carries no recognizable time pattern.
    if ( $has_time && $start->format( 'H:i' ) !== $end->format( 'H:i' ) ) {
        $time_range = bws_format_time_range( $start, $end, $hide_midnight, $utils['extract_time']( $format ), $separator );

        if ( $time_range ) {
            return trim( $date_part . $date_time_separator . $time_range );
        }
    }

    // Single date with potential time
    if ( $hide_midnight && $has_time && $start->format( 'H:i' ) === '00:00' ) {
        return $date_part; // Hide midnight time
    }

    return wp_date( $format, $start->getTimestamp() );
}
}

/**
 * Format time range with smart AM/PM consolidation
 *
 * Format-aware (#25): renders both sides in $time_format. AM/PM consolidation
 * (the shared-meridiem collapse, `9:00–11:30 AM`) applies whenever the format
 * is 12-hour (an hour token g/h plus a meridiem token A/a) — a meridiem-less
 * or 24-hour format renders both sides fully. Unlike midnight suppression,
 * consolidation runs regardless of $hide_midnight (#125): it collapses a
 * redundant meridiem token, not a value the author asked to hide.
 *
 * $hide_midnight also treats `23:59`/`23:59:59` on the END side as "no end
 * time known", the mirror of `00:00` meaning "no start time known" (#126):
 * a same-day `00:00`-`23:59` range is the all-day encoding, and both ends
 * are the day's own midnight boundary.
 *
 * A start and end that are the same instant never need a range at all (an
 * outlier reachable only via direct calls to this documented helper — the
 * one production caller never passes equal instants) and collapse to a
 * single formatted value; under $hide_midnight a midnight instant collapses
 * to nothing, same as the two-sided case above.
 *
 * @since 3.0.0
 * @since 1.15.0 $time_format param — custom/ACF/WP-default chain honored
 *               two-ended (issue #25); previously hardcoded 'g:i A'.
 * @since 1.19.1 Consolidation ungated from $hide_midnight (#125); `23:59`
 *               end sentinel (#126); same-instant collapse; param renamed
 *               from $smart_time.
 * @param DateTime $start Start time
 * @param DateTime $end End time
 * @param bool $hide_midnight Whether to hide a midnight/unset time.
 * @param string $time_format Time-only PHP date format for both sides.
 * @param string $separator   Text between the two sides: the tag's Range Separator.
 * @since 1.26.0 $separator param.
 * @since Unreleased A meridiem written ahead of the hour collapses from the end side (#212).
 * @return string Formatted time range
 */
if ( ! function_exists( 'bws_format_time_range' ) ) {
function bws_format_time_range( $start, $end, $hide_midnight, $time_format = 'g:i A', $separator = '–' ) {
    // Safety checks - must have valid dates
    if ( ! $start || ! is_a( $start, 'DateTime' ) || ! $end || ! is_a( $end, 'DateTime' ) ) {
        return '';
    }

    // Same instant: nothing to range.
    if ( $start->getTimestamp() === $end->getTimestamp() ) {
        if ( $hide_midnight && $start->format( 'H:i' ) === '00:00' ) {
            return '';
        }
        return wp_date( $time_format, $start->getTimestamp() );
    }

    if ( $hide_midnight ) {
        $start_is_midnight = $start->format( 'H:i' ) === '00:00';
        $end_has_no_time   = in_array( $end->format( 'H:i' ), array( '00:00', '23:59' ), true );

        if ( $start_is_midnight && $end_has_no_time ) {
            return ''; // Neither end has a known time — all-day.
        }
        if ( $start_is_midnight ) {
            return wp_date( $time_format, $end->getTimestamp() ); // Only end time
        }
        if ( $end_has_no_time ) {
            return wp_date( $time_format, $start->getTimestamp() ); // Only start time
        }
    }

    // Consolidation: 12-hour formats only, applies whether or not midnight
    // suppression is on (#125).
    $is_twelve_hour = bws_date_format_has_code( $time_format, 'gh' ) && bws_date_format_has_code( $time_format, 'Aa' );

    if ( $is_twelve_hour && $start->format( 'A' ) === $end->format( 'A' ) ) {
        // Shared meridiem: the side away from where the format writes it sheds its meridiem
        // token, and the text that goes with it, so `g:i A` keeps it last and `A g:i` first.
        $bare          = bws_date_format_remove_codes( $time_format, 'Aa' );
        $meridiem_lead = false;
        foreach ( bws_date_format_parts( $time_format ) as $part ) {
            if ( $part['code'] && false !== strpos( 'AagGhH', $part['raw'] ) ) {
                $meridiem_lead = false !== strpos( 'Aa', $part['raw'] );
                break;
            }
        }
        return $meridiem_lead
            ? wp_date( $time_format, $start->getTimestamp() ) . $separator . wp_date( $bare, $end->getTimestamp() )
            : wp_date( $bare, $start->getTimestamp() ) . $separator . wp_date( $time_format, $end->getTimestamp() );
    }

    return wp_date( $time_format, $start->getTimestamp() ) . $separator . wp_date( $time_format, $end->getTimestamp() );
}
}

/**
 * Format multi-day range with smart redundancy removal
 *
 * Each end drops its time independently. `00:00` means "no start time known";
 * `23:59`/`23:59:59` on the END side is its mirror, so a `00:00`-`23:59`
 * multi-day span renders as bare dates (#126) — the same sentinel pair
 * bws_format_time_range() applies to a same-day span.
 *
 * @since 3.0.0
 * @since 1.19.1 `23:59` end sentinel (#126); param renamed from $smart_time.
 * @param DateTime $start Start date
 * @param DateTime $end End date
 * @param string $format Original format
 * @param string $separator Separator between dates
 * @param bool $omit_current_year Whether to omit current year
 * @param bool $hide_midnight Whether to hide a midnight/unset time
 * @param string $current_year Current year
 * @param array $utils Utility functions
 * @param bool $start_has_time Whether the start side shows a time.
 * @param bool $end_has_time   Whether the end side shows a time.
 * @return string Formatted date range
 * @since 1.26.0 Per-side time flags (FW-195).
 */
if ( ! function_exists( 'bws_format_multi_day_range' ) ) {
function bws_format_multi_day_range( $start, $end, $format, $separator, $omit_current_year, $hide_midnight, $current_year, $utils, $start_has_time = true, $end_has_time = true ) {
    // Safety checks - must have valid dates
    if ( ! $start || ! is_a( $start, 'DateTime' ) || ! $end || ! is_a( $end, 'DateTime' ) ) {
        return '';
    }

    // Determine what to show for each date
    $start_format = $format;
    $end_format = $format;
    $same_month_range = false;

    // Same-month consolidation prints "Month D–D, Year", so only a format whose codes
    // are exactly a month name, then a day, then an optional four-digit year may take
    // it. Anything else (day-first, numeric month, day name, time) would be reordered or
    // lose a part, and falls through to the same-year branch.
    $codes = '';
    foreach ( bws_date_format_parts( $format ) as $part ) {
        $codes .= $part['code'] ? $part['raw'] : '';
    }
    $can_collapse = 1 === preg_match( '/^[FM][jd]S?Y?$/', $codes );

    // Same month and year - show "Month Day–Day, Year"
    if ( $can_collapse && $start->format( 'F Y' ) === $end->format( 'F Y' ) ) {
        $same_month_range = true;
        // Start: Full date without year (e.g., "January 10")
        $start_format = $utils['remove_year']( $format );
        // End: Just the day number (e.g., "11")
        $end_format = $utils['extract_day']( $format );
    }
    // Same year - show "Month Day–Month Day, Year"
    elseif ( $start->format( 'Y' ) === $end->format( 'Y' ) ) {
        $start_format = $utils['remove_year']( $format ); // Remove year from start
        $end_format = $format; // Keep full format for end
    }

    // Apply current year omission (but not for same_month_range as we'll add year at end)
    if ( ! $same_month_range ) {
        if ( $omit_current_year && $start->format( 'Y' ) === $current_year ) {
            $start_format = $utils['remove_year']( $start_format );
        }
        if ( $omit_current_year && $end->format( 'Y' ) === $current_year ) {
            $end_format = $utils['remove_year']( $end_format );
        }
    }

    // A side with no time shows none, whatever the midnight setting.
    if ( ! $start_has_time && $utils['has_time']( $start_format ) ) {
        $start_format = $utils['remove_time']( $start_format );
    }
    if ( ! $end_has_time && $utils['has_time']( $end_format ) ) {
        $end_format = $utils['remove_time']( $end_format );
    }

    // Drop each end's time when it carries no real value. `23:59` is the END-side
    // sentinel only — as a START it is a genuine time (#126).
    if ( $hide_midnight ) {
        if ( $utils['has_time']( $start_format ) && $start->format( 'H:i' ) === '00:00' ) {
            $start_format = $utils['remove_time']( $start_format );
        }
        if ( $utils['has_time']( $end_format ) && in_array( $end->format( 'H:i' ), array( '00:00', '23:59' ), true ) ) {
            $end_format = $utils['remove_time']( $end_format );
        }
    }

    $start_formatted = wp_date( $start_format, $start->getTimestamp() );
    $end_formatted = wp_date( $end_format, $end->getTimestamp() );

    // For same month ranges, add year at the end
    if ( $same_month_range ) {
        $show_year = false !== strpos( $codes, 'Y' )
            && ( ! $omit_current_year || $start->format( 'Y' ) !== $current_year );
        if ( $show_year ) {
            return $start_formatted . $separator . $end_formatted . ', ' . $start->format( 'Y' );
        }
    }

    return $start_formatted . $separator . $end_formatted;
}
}

// ===============================================
// FALLBACK HANDLING
// ===============================================

/**
 * Handle fallback when no valid dates found
 *
 * @since 3.0.0
 * @param array $options Tag options
 * @param object $instance Block instance
 * @return string
 */
if ( ! function_exists( 'bws_handle_date_time_fallback' ) ) {
function bws_handle_date_time_fallback( $options, $instance ) {
    $fallback_text = sanitize_text_field( $options['fallback'] ?? '' );

    if ( empty( $fallback_text ) ) {
        return '';
    }

    return bws_gb_tag_output( $fallback_text, $options, $instance );
}
}
