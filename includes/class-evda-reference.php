<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Reference numbers (1.7.0).
 *
 * Each letter type can have a pattern such as "{TYPE}-{YYYY}-{SEQ:4}". A new letter
 * of that type then gets a readable reference number, for example "EXP-2026-0007",
 * printed on the letter next to its verification ID.
 *
 * - Letters issued before 1.7.0, and letters of types without a pattern, get no
 *   reference number. They keep their verification ID, which always works.
 * - The sequence is kept per letter type, and per year when the pattern contains
 *   a year. Numbers are taken with a single atomic UPDATE (LAST_INSERT_ID), so two
 *   letters issued at the same moment never get the same number.
 * - A number that is already used (for example after restoring a backup) is skipped.
 * - Reference numbers are sequential and therefore guessable, so the public page
 *   accepts them only together with the second verification detail (F-1.7-05).
 */
class EVDA_Reference {

    /** Numbers tried before giving up when the next numbers are already taken. */
    const MAX_ATTEMPTS = 50;

    /** Longest pattern accepted. */
    const MAX_LENGTH = 60;

    /** Suggested pattern shown in the settings. */
    const SUGGESTED = '{TYPE}-{YYYY}-{SEQ:4}';

    /**
     * Pattern of a letter type, or '' when the type has no reference numbers.
     *
     * @param string $slug Letter type slug.
     * @return string
     */
    public static function pattern( $slug ) {
        return trim( (string) get_option( 'evda_reference_pattern_' . sanitize_key( $slug ), '' ) );
    }

    /**
     * Checks a pattern typed by an administrator.
     *
     * @param string $pattern Pattern ('' means "no reference numbers").
     * @return true|string True, or an error message.
     */
    public static function validate_pattern( $pattern ) {
        $pattern = trim( (string) $pattern );
        if ( '' === $pattern ) {
            return true;
        }
        if ( strlen( $pattern ) > self::MAX_LENGTH ) {
            /* translators: %d: maximum number of characters */
            return sprintf( __( 'A reference number pattern can be at most %d characters long.', 'employee-verification-document-authentication' ), self::MAX_LENGTH );
        }
        if ( ! preg_match( '/\{SEQ(?::[1-9])?\}/', $pattern ) ) {
            return __( 'A reference number pattern must contain {SEQ} or {SEQ:4} (the running number), otherwise every letter would get the same number.', 'employee-verification-document-authentication' );
        }
        if ( preg_match_all( '/\{([^}]*)\}/', $pattern, $matches ) ) {
            foreach ( $matches[1] as $token ) {
                if ( ! preg_match( '/^(TYPE|YYYY|YY|MM|SEQ(:[1-9])?)$/', $token ) ) {
                    /* translators: %s: the unknown placeholder */
                    return sprintf( __( 'The pattern contains an unknown placeholder: {%s}. Use {TYPE}, {YYYY}, {YY}, {MM} and {SEQ} or {SEQ:4}.', 'employee-verification-document-authentication' ), $token );
                }
            }
        }
        $literal = preg_replace( '/\{[^}]*\}/', '', $pattern );
        if ( ! preg_match( '/^[A-Za-z0-9\-_\/\. ]*$/', $literal ) ) {
            return __( 'Outside the placeholders, a reference number pattern may only contain letters A to Z, digits, spaces and the characters - _ / .', 'employee-verification-document-authentication' );
        }
        return true;
    }

    /**
     * Short code for a letter type, used by {TYPE}: INT, EXP, or the initials
     * of the slug (salary_certificate → SC), or the first three letters (noc → NOC).
     *
     * @param string $slug Letter type slug.
     * @return string
     */
    public static function type_code( $slug ) {
        $slug  = sanitize_key( $slug );
        $codes = array( 'internship' => 'INT', 'experience' => 'EXP', 'evda_id_card' => 'ID' );
        if ( isset( $codes[ $slug ] ) ) {
            $code = $codes[ $slug ];
        } else {
            $words = array_values( array_filter( preg_split( '/[_\-]+/', $slug ) ) );
            if ( count( $words ) > 1 ) {
                $code = '';
                foreach ( $words as $word ) {
                    $code .= substr( $word, 0, 1 );
                }
            } else {
                $code = substr( (string) ( $words[0] ?? 'DOC' ), 0, 3 );
            }
            $code = strtoupper( $code );
        }
        /**
         * Filters the code that replaces {TYPE} in reference numbers.
         *
         * @param string $code Code.
         * @param string $slug Letter type slug.
         */
        return (string) apply_filters( 'evda_reference_type_code', $code, $slug );
    }

    /**
     * Builds a reference number from a pattern.
     *
     * @param string $pattern    Pattern.
     * @param string $slug       Letter type slug.
     * @param int    $sequence   Running number.
     * @param string $issue_date YYYY-MM-DD.
     * @return string
     */
    public static function format( $pattern, $slug, $sequence, $issue_date ) {
        $time = strtotime( substr( (string) $issue_date, 0, 10 ) . ' 00:00:00 UTC' );
        if ( false === $time ) {
            $time = time();
        }
        $out = strtr(
            $pattern,
            array(
                '{TYPE}' => self::type_code( $slug ),
                '{YYYY}' => gmdate( 'Y', $time ),
                '{YY}'   => gmdate( 'y', $time ),
                '{MM}'   => gmdate( 'm', $time ),
            )
        );
        return (string) preg_replace_callback(
            '/\{SEQ(?::([1-9]))?\}/',
            function ( $m ) use ( $sequence ) {
                $width = isset( $m[1] ) && '' !== $m[1] ? (int) $m[1] : 1;
                return str_pad( (string) (int) $sequence, $width, '0', STR_PAD_LEFT );
            },
            $out
        );
    }

    /** Example of the first number a pattern produces this year. */
    public static function example( $pattern, $slug ) {
        return self::format( $pattern, $slug, 1, current_time( 'Y-m-d' ) );
    }

    /**
     * Counter used for a pattern: one per letter type, and one per year when the
     * pattern shows the year (otherwise the numbers would repeat every year).
     */
    private static function counter_key( $pattern, $slug, $issue_date ) {
        $key = sanitize_key( $slug );
        if ( false !== strpos( $pattern, '{YYYY}' ) || false !== strpos( $pattern, '{YY}' ) ) {
            $key .= '|' . substr( (string) $issue_date, 0, 4 );
        }
        return substr( $key, 0, 120 );
    }

    /**
     * Takes the next number of a counter. One statement, so it is safe when two
     * letters are issued at the same moment.
     *
     * @return int 0 on failure.
     */
    private static function next_number( $key ) {
        global $wpdb;
        $table = esc_sql( EVDA_Database::validate_table( EVDA_Database::counters_table() ) );
        if ( ! $table ) {
            return 0;
        }
        if ( EVDA_Database::is_sqlite() ) {
            return self::next_number_sqlite( $key );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $ok = $wpdb->query( $wpdb->prepare( "INSERT INTO `{$table}` (counter_key, value) VALUES (%s, LAST_INSERT_ID(1)) ON DUPLICATE KEY UPDATE value = LAST_INSERT_ID(value + 1)", $key ) );
        if ( false === $ok ) {
            return 0;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' );
    }

    /**
     * Counter for SQLite (WordPress Playground, Live Preview), which has no
     * LAST_INSERT_ID( expr ). SQLite lets one connection write at a time, so
     * increment-then-read is safe there. 1.9.6.
     *
     * @param string $key Counter key.
     * @return int 0 on failure.
     */
    private static function next_number_sqlite( $key ) {
        global $wpdb;
        $table = esc_sql( EVDA_Database::validate_table( EVDA_Database::counters_table() ) );
        if ( ! $table ) {
            return 0;
        }
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $updated = $wpdb->query( $wpdb->prepare( "UPDATE `{$table}` SET value = value + 1 WHERE counter_key = %s", $key ) );
        if ( false === $updated ) {
            return 0;
        }
        if ( 0 === (int) $updated ) {
            $ok = $wpdb->query( $wpdb->prepare( "INSERT INTO `{$table}` (counter_key, value) VALUES (%s, 1)", $key ) );
            if ( false === $ok ) {
                return 0;
            }
        }
        $value = $wpdb->get_var( $wpdb->prepare( "SELECT value FROM `{$table}` WHERE counter_key = %s", $key ) );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (int) $value;
    }

    /** True when a reference number is already used by a document. */
    public static function exists( $reference ) {
        global $wpdb;
        $table = esc_sql( EVDA_Database::validate_table( EVDA_Database::documents_table() ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$table}` WHERE reference_no = %s LIMIT 1", $reference ) );
    }

    /**
     * Gives a newly issued document its reference number, if its type has a pattern.
     *
     * @param int    $doc_id     Document row ID.
     * @param string $slug       Letter type slug.
     * @param string $issue_date YYYY-MM-DD.
     * @return string|null The reference number, or null when none was assigned.
     */
    public static function assign( $doc_id, $slug, $issue_date ) {
        if ( ! EVDA_Database::schema_170_ready() ) {
            return null;
        }
        /**
         * Filters the reference pattern used for a new document (1.8.3), for example a
         * pattern of the issuing company. Return '' for no reference number.
         *
         * @param string $pattern The letter type's pattern.
         * @param string $slug    Letter type.
         * @param int    $doc_id  Document row ID.
         */
        $pattern = trim( (string) apply_filters( 'evda_reference_pattern', self::pattern( $slug ), $slug, (int) $doc_id ) );
        if ( '' === $pattern || true !== self::validate_pattern( $pattern ) ) {
            return null;
        }
        global $wpdb;
        /**
         * Filters the counter a reference number is taken from (1.8.3). Add-ons can keep
         * separate counters, for example one per company.
         *
         * @param string $key     Counter key (letter type, and year when the pattern shows it).
         * @param string $pattern Pattern.
         * @param string $slug    Letter type.
         * @param int    $doc_id  Document row ID.
         */
        $key = substr( (string) apply_filters( 'evda_reference_counter_key', self::counter_key( $pattern, $slug, $issue_date ), $pattern, $slug, (int) $doc_id ), 0, 120 );
        for ( $attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++ ) {
            $number = self::next_number( $key );
            if ( $number < 1 ) {
                return null;
            }
            $reference = self::format( $pattern, $slug, $number, $issue_date );
            if ( self::exists( $reference ) ) {
                continue; // Used already (restored backup, changed pattern): take the next number.
            }
            $suppress = $wpdb->suppress_errors( true );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $updated = $wpdb->update( EVDA_Database::documents_table(), array( 'reference_no' => $reference ), array( 'id' => (int) $doc_id ) );
            $wpdb->suppress_errors( $suppress );
            if ( $updated ) {
                return $reference;
            }
        }
        return null;
    }
}
