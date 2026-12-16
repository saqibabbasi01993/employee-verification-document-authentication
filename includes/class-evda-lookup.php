<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Settings and protection for the two public lookup forms (1.5.0).
 *
 * Every default here matches how the plugin behaved before 1.5.0, so an
 * existing site works exactly as before until its administrator changes a
 * setting. Brand-new installs receive the safer "exact" name search on
 * activation (see EVDA_Database::apply_new_install_defaults()).
 */
class EVDA_Lookup {

    /** Length of the rate-limit window in seconds. */
    const WINDOW = 600;

    /** Details that can be shown or hidden on the employee result. The name is always shown. */
    public static function all_result_fields() {
        return array(
            'photo'        => __( 'Photo', 'employee-verification-document-authentication' ),
            'employee_id'  => __( 'Employee ID', 'employee-verification-document-authentication' ),
            'position'     => __( 'Position', 'employee-verification-document-authentication' ),
            'department'   => __( 'Department', 'employee-verification-document-authentication' ),
            'joining_date' => __( 'Joining date', 'employee-verification-document-authentication' ),
            'leaving_date' => __( 'Leaving / internship completion date', 'employee-verification-document-authentication' ),
            'status'       => __( 'Status', 'employee-verification-document-authentication' ),
        );
    }

    /** Whether the public employee lookup form is available at all. */
    public static function employee_lookup_enabled() {
        return (bool) get_option( 'evda_employee_lookup_enabled', 1 );
    }

    /** 'exact' or 'partial'. Sites that used the plugin before 1.5.0 default to 'partial'. */
    public static function name_search_mode() {
        return 'exact' === get_option( 'evda_name_search_mode', 'partial' ) ? 'exact' : 'partial';
    }

    /** Keys of the details shown on the employee result. Never saved = all of them. */
    public static function result_fields() {
        $saved = get_option( 'evda_employee_result_fields', false );
        $all   = array_keys( self::all_result_fields() );
        if ( ! is_array( $saved ) ) {
            return $all;
        }
        return array_values( array_intersect( $all, $saved ) );
    }

    /** Lookups allowed per visitor in each 10-minute window. 0 switches the limit off. */
    public static function rate_limit() {
        $limit = (int) get_option( 'evda_lookup_rate_limit', 10 );
        /**
         * Filters the number of public lookups one visitor may make every 10 minutes.
         *
         * @param int $limit 0 disables the limit.
         */
        return max( 0, (int) apply_filters( 'evda_lookup_rate_limit', $limit ) );
    }

    /**
     * The visitor's IP address.
     *
     * Only REMOTE_ADDR is trusted by default, because forwarded-for headers can
     * be forged. Sites behind a proxy or CDN that does not pass the real
     * address to PHP can supply it with the "evda_client_ip" filter.
     */
    public static function client_ip() {
        $ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
        return (string) apply_filters( 'evda_client_ip', $ip );
    }

    private static function bucket_key( $bucket ) {
        // The address is hashed with a site secret, so it is never stored in readable form.
        return 'evda_rl_' . substr( hash_hmac( 'sha256', sanitize_key( $bucket ) . '|' . self::client_ip(), wp_salt( 'nonce' ) ), 0, 32 );
    }

    /**
     * True when this visitor has used up their lookups for the current window.
     * Administrators are never limited.
     */
    public static function is_limited( $bucket ) {
        $limit = self::rate_limit();
        if ( 0 === $limit || current_user_can( 'evda_view' ) || '' === self::client_ip() ) {
            return false;
        }
        $state = get_transient( self::bucket_key( $bucket ) );
        return is_array( $state ) && isset( $state['count'] ) && (int) $state['count'] >= $limit;
    }

    /** Count one lookup against this visitor's allowance. */
    public static function record( $bucket ) {
        if ( 0 === self::rate_limit() || current_user_can( 'evda_view' ) || '' === self::client_ip() ) {
            return;
        }
        $key   = self::bucket_key( $bucket );
        $state = get_transient( $key );
        $now   = time();
        if ( ! is_array( $state ) || empty( $state['start'] ) || $now - (int) $state['start'] >= self::WINDOW ) {
            $state = array( 'start' => $now, 'count' => 0 );
        }
        $state['count'] = (int) $state['count'] + 1;
        // Keep the original window: the transient expires when the window that started at "start" ends.
        set_transient( $key, $state, max( 1, self::WINDOW - ( $now - (int) $state['start'] ) ) );
    }

    // =========================================================================
    // Second verification detail (1.7.0)
    // =========================================================================

    /**
     * Details that can be asked for as a second factor, key => admin label.
     *
     * @return array
     */
    public static function second_factor_choices() {
        return array(
            ''                  => __( 'None (as before 1.7.0)', 'employee-verification-document-authentication' ),
            'dob'               => __( 'Date of birth', 'employee-verification-document-authentication' ),
            'joining_date'      => __( 'Joining date', 'employee-verification-document-authentication' ),
            /* translators: %s: name of the national ID number, e.g. CNIC */
            'national_id_last4' => sprintf( __( 'Last 4 digits of the %s number', 'employee-verification-document-authentication' ), evda_national_id_label() ),
        );
    }

    /**
     * The second detail visitors must give for employee lookups and for document
     * lookups by reference number, or '' when switched off (the default).
     *
     * Verification IDs and QR links never need it: the ID is 16 random characters
     * and the link that carries it can be opened by anyone who has the letter.
     *
     * @return string
     */
    public static function second_factor() {
        $factor = (string) get_option( 'evda_second_factor', '' );
        if ( ! array_key_exists( $factor, self::second_factor_choices() ) ) {
            return '';
        }
        // Date of birth is stored from 1.7.0; until its column exists the setting has no effect.
        if ( 'dob' === $factor && ! EVDA_Database::schema_170_ready() ) {
            return '';
        }
        return $factor;
    }

    /** Label of the second detail field on the public forms. */
    public static function second_factor_label() {
        switch ( self::second_factor() ) {
            case 'dob':
                return __( 'Date of birth', 'employee-verification-document-authentication' );
            case 'joining_date':
                return __( 'Joining date', 'employee-verification-document-authentication' );
            case 'national_id_last4':
                /* translators: %s: name of the national ID number, e.g. CNIC */
                return sprintf( __( 'Last 4 digits of %s', 'employee-verification-document-authentication' ), evda_national_id_label() );
        }
        return '';
    }

    /** HTML input type of the second detail field. */
    public static function second_factor_input_type() {
        return in_array( self::second_factor(), array( 'dob', 'joining_date' ), true ) ? 'date' : 'text';
    }

    /**
     * True when the value typed by a visitor matches the employee's stored detail.
     * An employee without the stored detail never matches.
     *
     * @param object $employee Employee row.
     * @param string $value    Value typed by the visitor.
     * @return bool
     */
    public static function second_factor_matches( $employee, $value ) {
        $factor = self::second_factor();
        if ( '' === $factor ) {
            return true;
        }
        if ( ! $employee ) {
            return false;
        }
        $value = trim( (string) $value );
        if ( '' === $value ) {
            return false;
        }
        if ( 'national_id_last4' === $factor ) {
            $stored = preg_replace( '/\D+/', '', (string) ( $employee->cnic ?? '' ) );
            $typed  = preg_replace( '/\D+/', '', $value );
            if ( strlen( $stored ) < 4 || 4 !== strlen( $typed ) ) {
                return false;
            }
            return hash_equals( substr( $stored, -4 ), $typed );
        }
        $column = 'dob' === $factor ? 'date_of_birth' : 'joining_date';
        $stored = substr( (string) ( $employee->$column ?? '' ), 0, 10 );
        if ( '' === $stored || '0000-00-00' === $stored ) {
            return false;
        }
        $typed = EVDA_Employee::parse_csv_date( $value );
        return is_string( $typed ) && hash_equals( $stored, $typed );
    }

    /**
     * Number of active employees who have no value for the chosen second detail,
     * and who therefore cannot be found while it is required.
     *
     * @param string $factor Second factor key.
     * @return int
     */
    public static function count_missing_detail( $factor ) {
        global $wpdb;
        $table = esc_sql( EVDA_Database::validate_table( EVDA_Database::employees_table() ) );
        $where = array(
            'dob'               => "( date_of_birth IS NULL OR date_of_birth = '0000-00-00' )",
            'joining_date'      => "( joining_date IS NULL OR joining_date = '0000-00-00' )",
            'national_id_last4' => "( cnic IS NULL OR cnic = '' )",
        );
        if ( ! isset( $where[ $factor ] ) || ( 'dob' === $factor && ! EVDA_Database::schema_170_ready() ) ) {
            return 0;
        }
        $archived = EVDA_Database::schema_ready() ? ' AND archived_at IS NULL' : '';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` WHERE {$where[ $factor ]}{$archived}" );
    }

    /** Message shown when the limit has been reached. */
    /**
     * Lets a CAPTCHA plugin or add-on check a public form submission (2.1.0).
     * Fields are added to the forms with the evda_lookup_form_fields action.
     *
     * @param string $form    "employee" or "document" (typed searches only; links and QR codes are never checked).
     * @param array  $request The searched values (sanitized).
     * @return true|string True when passed, otherwise the message to show.
     */
    public static function validate_form( $form, $request ) {
        /**
         * Filters whether a public lookup may go ahead (2.1.0).
         *
         * Return true to continue, false for the default message, or a WP_Error or
         * string with the message to show. CAPTCHA fields arrive in $_POST (employee
         * form, and the document form when a second detail is asked for) or $_GET
         * (document form otherwise).
         *
         * @param bool|WP_Error|string $ok      True by default.
         * @param string               $form    "employee" or "document".
         * @param array                $request The searched values.
         */
        $ok = apply_filters( 'evda_lookup_validate', true, $form, (array) $request );
        if ( true === $ok ) {
            return true;
        }
        if ( is_wp_error( $ok ) ) {
            return $ok->get_error_message();
        }
        if ( is_string( $ok ) && '' !== trim( $ok ) ) {
            return $ok;
        }
        if ( $ok && ! is_string( $ok ) ) {
            return true;
        }
        return __( 'The security check was not passed. Please try again.', 'employee-verification-document-authentication' );
    }

    public static function limited_message() {
        return __( 'Too many lookups from your connection. Please wait a few minutes and try again.', 'employee-verification-document-authentication' );
    }
}
