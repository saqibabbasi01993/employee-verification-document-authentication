<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Setup health (2.1.0): WordPress Site Health tests and debug information, also
 * used by the "Setup health" card on the plugin dashboard (F-2.1-02, F-2.1-03).
 *
 * All direct checks are read-only. The cache check (async, through the REST API)
 * makes two requests from the site to its own verification page; nothing is sent
 * to an outside service.
 */
class EVDA_Health {

    /** Time (Unix) the daily maintenance last finished. */
    const MAINT_OPTION = 'evda_last_maintenance';

    /** Time the plugin started watching for a first maintenance run (sites updated from before 2.1.0). */
    const WATCH_OPTION = 'evda_maintenance_watch_since';

    /** Query argument that marks the cache check's own requests (never logged or counted). */
    const PROBE_ARG = 'evda_health_probe';

    public static function register_hooks() {
        add_filter( 'site_status_tests', array( __CLASS__, 'site_status_tests' ) );
        add_filter( 'debug_information', array( __CLASS__, 'debug_information' ) );
        add_action( 'rest_api_init', array( __CLASS__, 'rest_routes' ) );
        add_action( EVDA_Audit_Log::CRON_HOOK, array( __CLASS__, 'mark_maintenance' ), 99 );
    }

    /** Settings screen address (EVDA_Settings is loaded in the admin area only). */
    public static function settings_url( $tab = 'general', $anchor = '' ) {
        return admin_url( 'admin.php?page=evda-settings&tab=' . rawurlencode( $tab ) ) . ( $anchor ? '#' . $anchor : '' );
    }

    /** Records that the daily maintenance ran. */
    public static function mark_maintenance() {
        update_option( self::MAINT_OPTION, time(), false );
    }

    // ---------------------------------------------------------------------
    // Checks
    // ---------------------------------------------------------------------

    /**
     * All direct checks.
     *
     * @return array key => array( status good|recommended|critical, label, description, fix_url, fix_label )
     */
    public static function checks() {
        $checks = array(
            'page'        => self::check_page(),
            'https'       => self::check_https(),
            'maintenance' => self::check_maintenance(),
            'proxy'       => self::check_proxy(),
            'branding'    => self::check_branding(),
        );
        if ( get_option( 'evda_pretty_urls', 0 ) || get_option( 'evda_pretty_urls_used', 0 ) ) {
            $checks['permalinks'] = self::check_permalinks();
        }
        /**
         * Filters the setup checks shown in Site Health and on the plugin dashboard (2.1.0).
         *
         * @param array $checks key => array( status, label, description, fix_url, fix_label ).
         */
        return (array) apply_filters( 'evda_health_checks', $checks );
    }

    private static function result( $status, $label, $description, $fix_url = '', $fix_label = '' ) {
        return array(
            'status'      => $status,
            'label'       => $label,
            'description' => $description,
            'fix_url'     => $fix_url,
            'fix_label'   => $fix_label,
        );
    }

    private static function check_page() {
        $page_id = (int) get_option( 'evda_document_verification_page' );
        if ( $page_id && 'publish' === get_post_status( $page_id ) ) {
            return self::result( 'good', __( 'The document verification page is published', 'employee-verification-document-authentication' ), __( 'QR codes and verification links open the page chosen under Settings > General.', 'employee-verification-document-authentication' ) );
        }
        return self::result(
            'recommended',
            __( 'No published document verification page is selected', 'employee-verification-document-authentication' ),
            __( 'QR codes still work, but they open a plain page without your theme. Choose or create the verification page so visitors see your site.', 'employee-verification-document-authentication' ),
            self::settings_url( 'general' ),
            __( 'Choose the page', 'employee-verification-document-authentication' )
        );
    }

    private static function check_https() {
        if ( 'https' === wp_parse_url( home_url( '/' ), PHP_URL_SCHEME ) ) {
            return self::result( 'good', __( 'Verification pages use HTTPS', 'employee-verification-document-authentication' ), __( 'Visitors can see the padlock and your address, which is how they tell your verification page from a copy.', 'employee-verification-document-authentication' ) );
        }
        return self::result(
            'critical',
            __( 'Verification pages are not served over HTTPS', 'employee-verification-document-authentication' ),
            __( 'Without HTTPS a verification result can be changed on its way to the visitor, and browsers mark the page "Not secure", which makes genuine letters look doubtful. Ask your host for an SSL certificate and switch the site address to https.', 'employee-verification-document-authentication' ),
            admin_url( 'options-general.php' ),
            __( 'Open General Settings', 'employee-verification-document-authentication' )
        );
    }

    private static function check_permalinks() {
        if ( '' !== (string) get_option( 'permalink_structure' ) ) {
            return self::result( 'good', __( 'Short verification links work', 'employee-verification-document-authentication' ), __( 'Pretty permalinks are on, so links such as /verify/ID/ open the verification page.', 'employee-verification-document-authentication' ) );
        }
        return self::result(
            'recommended',
            __( 'Short verification links need pretty permalinks', 'employee-verification-document-authentication' ),
            __( 'Short links (/verify/ID/) are switched on or were used before, but permalinks are set to Plain, so those links do not open. Choose any permalink setting other than Plain.', 'employee-verification-document-authentication' ),
            admin_url( 'options-permalink.php' ),
            __( 'Open Permalinks', 'employee-verification-document-authentication' )
        );
    }

    private static function check_maintenance() {
        $last = (int) get_option( self::MAINT_OPTION, 0 );
        if ( ! $last ) {
            $since = (int) get_option( self::WATCH_OPTION, 0 );
            if ( ! $since ) {
                $since = time();
                add_option( self::WATCH_OPTION, $since, '', false );
            }
            $last_known = $since; // Updated from before 2.1.0: wait 48 hours for the first run.
        } else {
            $last_known = $last;
        }
        if ( time() - $last_known <= 2 * DAY_IN_SECONDS ) {
            return self::result(
                'good',
                __( 'Daily maintenance is running', 'employee-verification-document-authentication' ),
                $last
                    /* translators: %s: time, for example "3 hours" */
                    ? sprintf( __( 'Expired documents are marked and old log entries removed every day. Last run: %s ago.', 'employee-verification-document-authentication' ), human_time_diff( $last ) )
                    : __( 'Expired documents are marked and old log entries removed every day. The first run is expected within a day.', 'employee-verification-document-authentication' )
            );
        }
        return self::result(
            'recommended',
            __( 'Daily maintenance has not run for more than two days', 'employee-verification-document-authentication' ),
            __( 'The daily task that marks expired documents in the lists and removes old log entries has not run. Verification pages still show the right status, because expiry is checked on every visit. Scheduled tasks (WP-Cron) may be switched off on this site (DISABLE_WP_CRON) without a server cron job, or the site gets very few visits. Ask your host to run wp-cron.php regularly.', 'employee-verification-document-authentication' )
        );
    }

    /** True when the address is a private or reserved one (as seen behind a proxy or load balancer). */
    private static function is_private_ip( $ip ) {
        if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
            return false;
        }
        return false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
    }

    private static function check_proxy() {
        // phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared only, never stored or printed
        $remote    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
        $forwarded = isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) || isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) || isset( $_SERVER['HTTP_X_REAL_IP'] );
        // phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $behind_proxy = $forwarded && self::is_private_ip( $remote );
        if ( ! $behind_proxy || has_filter( 'evda_client_ip' ) || 0 === EVDA_Lookup::rate_limit() ) {
            return self::result( 'good', __( 'Visitor addresses can be told apart', 'employee-verification-document-authentication' ), __( 'The lookup limit counts each visitor separately.', 'employee-verification-document-authentication' ) );
        }
        return self::result(
            'recommended',
            __( 'The site seems to be behind a proxy that hides visitor addresses', 'employee-verification-document-authentication' ),
            __( 'Every visitor arrives with the same private address, so the lookup limit (Settings > Verification) may count all visitors together and block genuine checks. Ask your host how the real visitor address is passed on, then use the evda_client_ip filter, or set the limit to 0.', 'employee-verification-document-authentication' ),
            self::settings_url( 'verification' ),
            __( 'Open the lookup limit', 'employee-verification-document-authentication' )
        );
    }

    private static function check_branding() {
        $logo_id = absint( get_option( 'evda_company_logo', 0 ) );
        $missing = array();
        if ( ! $logo_id || ! wp_get_attachment_url( $logo_id ) ) {
            $missing[] = __( 'company logo', 'employee-verification-document-authentication' );
        }
        if ( ! EVDA_Health::signature_ok() ) {
            $missing[] = __( 'signature', 'employee-verification-document-authentication' );
        }
        if ( ! $missing ) {
            return self::result( 'good', __( 'Letters carry your logo and a signature', 'employee-verification-document-authentication' ), __( 'Verifiers can compare the letter they hold with the result on your page.', 'employee-verification-document-authentication' ) );
        }
        return self::result(
            'recommended',
            /* translators: %s: list of missing items, for example "company logo, signature" */
            sprintf( __( 'Letters are missing: %s', 'employee-verification-document-authentication' ), implode( ', ', $missing ) ),
            __( 'A logo and a named signatory make letters look official and easier to compare with the verification result.', 'employee-verification-document-authentication' ),
            in_array( __( 'company logo', 'employee-verification-document-authentication' ), $missing, true ) ? self::settings_url( 'general' ) : self::settings_url( 'letters', 'evda-signature' ),
            __( 'Open Settings', 'employee-verification-document-authentication' )
        );
    }

    /** True when signatures are switched on and have a name or an image (Settings > Letters). */
    public static function signature_ok() {
        return (bool) get_option( 'evda_signature_enabled', 0 )
            && ( '' !== trim( (string) get_option( 'evda_signature_name', '' ) ) || absint( get_option( 'evda_signature_image', 0 ) ) > 0 );
    }

    // ---------------------------------------------------------------------
    // Cache check (async)
    // ---------------------------------------------------------------------

    /** Token for the cache check's own requests; valid for about two minutes. */
    private static function probe_token( $minute = null ) {
        $minute = null === $minute ? (int) floor( time() / 60 ) : (int) $minute;
        return substr( hash_hmac( 'sha256', 'evda-health-probe|' . $minute, wp_salt( 'auth' ) ), 0, 20 );
    }

    /** True for a request made by the cache check (not logged, not counted, no emails). */
    public static function is_probe() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- signed token checked below
        $token = isset( $_GET[ self::PROBE_ARG ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::PROBE_ARG ] ) ) : '';
        if ( '' === $token ) {
            return false;
        }
        $minute = (int) floor( time() / 60 );
        return hash_equals( self::probe_token( $minute ), $token ) || hash_equals( self::probe_token( $minute - 1 ), $token );
    }

    public static function rest_routes() {
        register_rest_route(
            'evda/v1',
            '/site-health/cache',
            array(
                'methods'             => 'GET',
                'callback'            => array( __CLASS__, 'rest_cache_test' ),
                'permission_callback' => function () {
                    return current_user_can( 'view_site_health_checks' );
                },
            )
        );
    }

    /**
     * Requests a verification result twice and looks for signs of page caching.
     *
     * @return array Result: status, details (list of header lines that suggest caching), error.
     */
    public static function cache_probe() {
        $page_id = (int) get_option( 'evda_document_verification_page' );
        $base    = $page_id && 'publish' === get_post_status( $page_id ) ? get_permalink( $page_id ) : home_url( '/' );
        $args    = array( self::PROBE_ARG => self::probe_token() );
        $args[ $page_id ? 'id' : 'evda_verify_doc' ] = 'EVDAHEALTHCHECK' . wp_rand( 100, 999 );
        $url     = add_query_arg( $args, $base );

        // Same SSL setting as WordPress's own loopback requests (a core filter, so it has no plugin prefix).
        $ssl_verify = apply_filters( 'https_local_ssl_verify', false ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.

        $signs = array();
        foreach ( array( 1, 2 ) as $round ) {
            $response = wp_remote_get(
                $url,
                array(
                    'timeout'     => 10,
                    'redirection' => 2,
                    'sslverify'   => $ssl_verify,
                    'cookies'     => array(),
                )
            );
            if ( is_wp_error( $response ) ) {
                return array( 'status' => 'error', 'details' => array(), 'error' => $response->get_error_message() );
            }
            if ( 2 !== $round ) {
                continue;
            }
            $headers = wp_remote_retrieve_headers( $response );
            $cc      = strtolower( (string) ( $headers['cache-control'] ?? '' ) );
            if ( '' !== $cc && false === strpos( $cc, 'no-store' ) && false === strpos( $cc, 'no-cache' ) && false === strpos( $cc, 'private' ) && preg_match( '/(public|s-maxage=[1-9]|max-age=[1-9])/', $cc ) ) {
                $signs[] = 'Cache-Control: ' . $cc;
            }
            if ( isset( $headers['age'] ) && (int) $headers['age'] > 0 ) {
                $signs[] = 'Age: ' . (int) $headers['age'];
            }
            foreach ( array( 'x-cache', 'cf-cache-status', 'x-litespeed-cache', 'x-proxy-cache', 'x-cache-status', 'x-varnish-cache', 'x-sucuri-cache', 'x-kinsta-cache' ) as $name ) {
                if ( isset( $headers[ $name ] ) && preg_match( '/\bhit\b/i', (string) $headers[ $name ] ) ) {
                    $signs[] = $name . ': ' . sanitize_text_field( (string) $headers[ $name ] );
                }
            }
            if ( preg_match( '/<!--[^>]*(cached page|WP Super Cache|W3 Total Cache|WP Rocket|LiteSpeed Cache|Cache served)/i', (string) wp_remote_retrieve_body( $response ) ) ) {
                $signs[] = __( 'a page-cache note in the page source', 'employee-verification-document-authentication' );
            }
        }
        return array( 'status' => $signs ? 'cached' : 'ok', 'details' => $signs, 'error' => '' );
    }

    /** REST callback in the Site Health format. */
    public static function rest_cache_test() {
        $probe = self::cache_probe();
        $base  = array(
            'test'    => 'evda_result_cache',
            'badge'   => array( 'label' => __( 'Employee Verification', 'employee-verification-document-authentication' ), 'color' => 'blue' ),
            'actions' => '',
        );
        if ( 'ok' === $probe['status'] ) {
            return $base + array(
                'status'      => 'good',
                'label'       => __( 'Verification results are not served from a page cache', 'employee-verification-document-authentication' ),
                'description' => '<p>' . esc_html__( 'Each visitor gets a fresh result, so a revoked or expired letter shows its current status at once.', 'employee-verification-document-authentication' ) . '</p>',
            );
        }
        if ( 'error' === $probe['status'] ) {
            return $base + array(
                'status'      => 'recommended',
                'label'       => __( 'Could not check whether verification results are cached', 'employee-verification-document-authentication' ),
                /* translators: %s: error message */
                'description' => '<p>' . esc_html( sprintf( __( 'The site could not open its own verification page: %s', 'employee-verification-document-authentication' ), $probe['error'] ) ) . '</p>',
            );
        }
        return $base + array(
            'status'      => 'recommended',
            'label'       => __( 'Verification results may be served from a page cache', 'employee-verification-document-authentication' ),
            'description' => '<p>' . esc_html__( 'A cached result can keep showing "Valid" for a while after you revoke a letter, and checks served from the cache are not logged. Exclude the verification page (and URLs with ?id= or /verify/) from your caching plugin or host cache, or switch on Settings > Verification > "Show what was checked", which tells page caches not to store results.', 'employee-verification-document-authentication' ) . '</p>'
                . '<p>' . esc_html__( 'Seen:', 'employee-verification-document-authentication' ) . ' <code>' . esc_html( implode( ' | ', $probe['details'] ) ) . '</code></p>',
            'actions'     => '<a href="' . esc_url( self::settings_url( 'verification', 'evda-trust' ) ) . '">' . esc_html__( 'Open Settings > Verification', 'employee-verification-document-authentication' ) . '</a>',
        );
    }

    // ---------------------------------------------------------------------
    // Site Health integration
    // ---------------------------------------------------------------------

    public static function site_status_tests( $tests ) {
        foreach ( array_keys( self::checks() ) as $key ) {
            $tests['direct'][ 'evda_' . $key ] = array(
                'label' => __( 'Employee Verification setup', 'employee-verification-document-authentication' ),
                'test'  => function () use ( $key ) {
                    return self::site_health_result( $key );
                },
            );
        }
        $tests['async']['evda_result_cache'] = array(
            'label'    => __( 'Employee Verification: cached results', 'employee-verification-document-authentication' ),
            'test'     => rest_url( 'evda/v1/site-health/cache' ),
            'has_rest' => true,
        );
        return $tests;
    }

    private static function site_health_result( $key ) {
        $checks = self::checks();
        $check  = $checks[ $key ] ?? self::result( 'good', '', '' );
        $action = '' !== $check['fix_url'] ? '<a href="' . esc_url( $check['fix_url'] ) . '">' . esc_html( $check['fix_label'] ) . '</a>' : '';
        return array(
            'label'       => $check['label'],
            'status'      => in_array( $check['status'], array( 'good', 'recommended', 'critical' ), true ) ? $check['status'] : 'recommended',
            'badge'       => array(
                'label' => __( 'Employee Verification', 'employee-verification-document-authentication' ),
                'color' => 'critical' === $check['status'] ? 'red' : 'blue',
            ),
            'description' => '<p>' . esc_html( $check['description'] ) . '</p>',
            'actions'     => $action,
            'test'        => 'evda_' . $key,
        );
    }

    /** Entries under Tools > Site Health > Info, copied into support requests. */
    public static function debug_information( $info ) {
        $yes   = __( 'Yes', 'employee-verification-document-authentication' );
        $no    = __( 'No', 'employee-verification-document-authentication' );
        $flag  = function ( $value ) use ( $yes, $no ) {
            return $value ? $yes : $no;
        };
        $last  = (int) get_option( self::MAINT_OPTION, 0 );
        $page  = (int) get_option( 'evda_document_verification_page' );
        $fields = array(
            'version'        => array( 'label' => __( 'Plugin version', 'employee-verification-document-authentication' ), 'value' => EVDA_VERSION ),
            'schema'         => array( 'label' => __( 'Database schema version', 'employee-verification-document-authentication' ), 'value' => (string) get_option( 'evda_schema_version', '' ) ),
            'pro'            => array( 'label' => __( 'Pro add-on', 'employee-verification-document-authentication' ), 'value' => defined( 'EVDA_PRO_VERSION' ) ? (string) EVDA_PRO_VERSION : $no ),
            'employees'      => array( 'label' => __( 'Employees', 'employee-verification-document-authentication' ), 'value' => EVDA_Employee::count( array( 'archived' => 'all' ) ) ),
            'people'         => array( 'label' => __( 'People are called', 'employee-verification-document-authentication' ), 'value' => EVDA_People::words()['plural'] ),
            'documents'      => array( 'label' => __( 'Documents', 'employee-verification-document-authentication' ), 'value' => EVDA_Document::count_all() ),
            'page'           => array( 'label' => __( 'Document verification page', 'employee-verification-document-authentication' ), 'value' => $page ? $page . ' (' . get_post_status( $page ) . ')' : $no ),
            'pretty'         => array( 'label' => __( 'Short verification links', 'employee-verification-document-authentication' ), 'value' => $flag( get_option( 'evda_pretty_urls', 0 ) ) ),
            'rate_limit'     => array( 'label' => __( 'Lookups per visitor (10 minutes)', 'employee-verification-document-authentication' ), 'value' => EVDA_Lookup::rate_limit() ),
            'client_ip'      => array( 'label' => __( 'evda_client_ip filter in use', 'employee-verification-document-authentication' ), 'value' => $flag( has_filter( 'evda_client_ip' ) ) ),
            'second_factor'  => array( 'label' => __( 'Second detail', 'employee-verification-document-authentication' ), 'value' => '' !== EVDA_Lookup::second_factor() ? EVDA_Lookup::second_factor() : $no ),
            'name_search'    => array( 'label' => __( 'Name search', 'employee-verification-document-authentication' ), 'value' => EVDA_Lookup::name_search_mode() ),
            'employee_lookup' => array( 'label' => __( 'Employee lookup', 'employee-verification-document-authentication' ), 'value' => $flag( EVDA_Lookup::employee_lookup_enabled() ) ),
            'checks'         => array( 'label' => __( 'Show what was checked', 'employee-verification-document-authentication' ), 'value' => $flag( EVDA_Trust::show_checks() ) ),
            'footer_trust'   => array( 'label' => __( 'Fingerprint on documents', 'employee-verification-document-authentication' ), 'value' => $flag( EVDA_Trust::footer_trust() ) ),
            'emails'         => array( 'label' => __( 'Letter emails', 'employee-verification-document-authentication' ), 'value' => $flag( get_option( 'evda_email_enabled', 1 ) ) ),
            'notify_check'   => array( 'label' => __( 'Tell employees when their document is checked', 'employee-verification-document-authentication' ), 'value' => $flag( get_option( 'evda_notify_on_check', 0 ) ) ),
            'log_days'       => array( 'label' => __( 'Log retention (days)', 'employee-verification-document-authentication' ), 'value' => EVDA_Audit_Log::retention_days() ),
            'maintenance'    => array( 'label' => __( 'Daily maintenance last run', 'employee-verification-document-authentication' ), 'value' => $last ? gmdate( 'Y-m-d H:i', $last ) . ' UTC' : __( 'Not recorded yet', 'employee-verification-document-authentication' ) ),
        );
        $info['evda'] = array(
            'label'  => __( 'Employee Verification & Document Authentication', 'employee-verification-document-authentication' ),
            'fields' => $fields,
        );
        return $info;
    }
}
