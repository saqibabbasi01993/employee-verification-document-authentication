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
        if ( 0 === $limit || current_user_can( 'manage_options' ) || '' === self::client_ip() ) {
            return false;
        }
        $state = get_transient( self::bucket_key( $bucket ) );
        return is_array( $state ) && isset( $state['count'] ) && (int) $state['count'] >= $limit;
    }

    /** Count one lookup against this visitor's allowance. */
    public static function record( $bucket ) {
        if ( 0 === self::rate_limit() || current_user_can( 'manage_options' ) || '' === self::client_ip() ) {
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

    /** Message shown when the limit has been reached. */
    public static function limited_message() {
        return __( 'Too many lookups from your connection. Please wait a few minutes and try again.', 'employee-verification-document-authentication' );
    }
}
