<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Trust features of the verification page and documents (2.0.0).
 *
 * - "What was checked" list under the result, with the content check (F-2.0-01).
 * - Official site warning (F-2.0-02).
 * - Fingerprint and verification address printed on documents (F-2.0-03).
 * - Printable verification receipt with a check reference (F-2.0-04).
 *
 * Settings (rule D9): new installs get them switched on; existing sites keep their
 * pages exactly as before until an administrator switches them on.
 *   evda_verify_show_checks   checks list, official site line and receipt (missing = off)
 *   evda_letter_footer_trust  fingerprint and address on letters and ID cards (missing = off)
 *   evda_letter_date_line     "Date:" line under the letter title (missing = on)
 *   evda_official_host        official verification address (empty = the site's own host)
 *   evda_report_contact       email address or page for "Report a suspicious document" (empty = not shown)
 */
class EVDA_Trust {

    /** Option holding the state of the one-time admin notice. */
    const NOTICE_OPTION = 'evda_verify_checks_notice';

    public static function register_hooks() {
        add_action( 'template_redirect', array( __CLASS__, 'no_cache_results' ), 1 );
        if ( is_admin() ) {
            add_action( 'admin_post_evda_trust_notice', array( __CLASS__, 'handle_notice' ) );
        }
    }

    // ---------------------------------------------------------------------
    // Settings
    // ---------------------------------------------------------------------

    /** Checks list, official site line and receipt on the verification page. */
    public static function show_checks() {
        return (bool) get_option( 'evda_verify_show_checks', 0 );
    }

    /** Fingerprint and verification address printed on letters and ID cards. */
    public static function footer_trust() {
        return (bool) get_option( 'evda_letter_footer_trust', 0 );
    }

    /** "Date:" line under the letter title. Missing option = on (letters of existing sites unchanged). */
    public static function date_line() {
        return (bool) get_option( 'evda_letter_date_line', 1 );
    }

    /** The official verification address (host name only). */
    public static function official_host() {
        $host = self::sanitize_host( (string) get_option( 'evda_official_host', '' ) );
        if ( '' === $host ) {
            $host = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
        }
        /**
         * Filters the official verification address shown on documents and the verification page.
         *
         * @param string $host Host name, for example verify.example.com.
         */
        return (string) apply_filters( 'evda_official_host', strtolower( $host ) );
    }

    /** Settings sanitizer: host name from a host or an address. */
    public static function sanitize_host( $value ) {
        $value = trim( wp_strip_all_tags( (string) $value ) );
        if ( '' === $value ) {
            return '';
        }
        if ( false === strpos( $value, '//' ) ) {
            $value = 'https://' . $value;
        }
        $host = (string) wp_parse_url( $value, PHP_URL_HOST );
        $host = strtolower( preg_replace( '/[^a-z0-9.\-]/i', '', $host ) );
        return trim( $host, '.-' );
    }

    /** Settings sanitizer: an email address, or an http(s) page address. */
    public static function sanitize_contact( $value ) {
        $value = trim( (string) $value );
        if ( '' === $value ) {
            return '';
        }
        if ( is_email( $value ) ) {
            return sanitize_email( $value );
        }
        $url = esc_url_raw( $value, array( 'http', 'https' ) );
        return $url ? $url : '';
    }

    /**
     * Link for "Report a suspicious document", or '' when no contact is set.
     *
     * @param string $vid The ID the visitor looked for.
     */
    public static function report_url( $vid = '' ) {
        $contact = self::sanitize_contact( (string) get_option( 'evda_report_contact', '' ) );
        if ( '' === $contact ) {
            return '';
        }
        if ( is_email( $contact ) ) {
            /* translators: %s: the ID the visitor entered */
            $subject = '' !== $vid ? sprintf( __( 'Suspicious document: %s', 'employee-verification-document-authentication' ), $vid ) : __( 'Suspicious document', 'employee-verification-document-authentication' );
            return 'mailto:' . $contact . '?subject=' . rawurlencode( $subject );
        }
        return $contact;
    }

    /**
     * Options new installs get (called from EVDA_Database::apply_new_install_defaults()).
     * Existing sites keep the missing-option behaviour described above.
     */
    public static function new_install_defaults() {
        add_option( 'evda_verify_show_checks', 1 );
        add_option( 'evda_letter_footer_trust', 1 );
        add_option( 'evda_letter_date_line', 0 );
    }

    /**
     * True when every verification ID on the site has the standard 16 characters, so the
     * "Not found" page can describe what an ID looks like. Sites with imported letters that
     * use other ID formats get no such hint. Cached for an hour.
     */
    public static function ids_all_standard() {
        $cached = get_transient( 'evda_ids_all_standard' );
        if ( false !== $cached ) {
            return 'yes' === $cached;
        }
        global $wpdb;
        $table = esc_sql( EVDA_Database::validate_table( EVDA_Database::documents_table() ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $other = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` WHERE LENGTH(verification_id) <> 16" );
        set_transient( 'evda_ids_all_standard', $other > 0 ? 'no' : 'yes', HOUR_IN_SECONDS );
        return 0 === $other;
    }

    // ---------------------------------------------------------------------
    // Fingerprint
    // ---------------------------------------------------------------------

    /**
     * Short fingerprint of a document's fixed content: the first 8 characters of the
     * stored SHA-256 hash, as XXXX-XXXX. '' for documents without a snapshot.
     * Computed from the stored hash; nothing is stored.
     *
     * @param object $doc Document row.
     */
    public static function fingerprint( $doc ) {
        if ( ! $doc || ! EVDA_Snapshot::is_snapshot( $doc ) || empty( $doc->snapshot_hash ) ) {
            return '';
        }
        $hex = strtoupper( substr( preg_replace( '/[^0-9a-f]/i', '', (string) $doc->snapshot_hash ), 0, 8 ) );
        return 8 === strlen( $hex ) ? substr( $hex, 0, 4 ) . '-' . substr( $hex, 4 ) : '';
    }

    /**
     * True / false when a snapshot exists (does the stored content still match its hash),
     * null for documents without a snapshot (letters issued before 1.6.0 and never frozen).
     */
    public static function content_intact( $doc ) {
        if ( ! $doc || ! EVDA_Snapshot::is_snapshot( $doc ) ) {
            return null;
        }
        return ! empty( $doc->snapshot_hash ) && hash_equals( (string) $doc->snapshot_hash, hash( 'sha256', (string) $doc->content_snapshot ) );
    }

    // ---------------------------------------------------------------------
    // Checks list (F-2.0-01)
    // ---------------------------------------------------------------------

    /**
     * What was checked for a found document.
     *
     * @param object $doc     Document row.
     * @param string $status  Effective status.
     * @param string $company Issuing organisation.
     * @return array List of array( key, state (ok|fail|warn), text ).
     */
    public static function checks( $doc, $status, $company ) {
        $checks = array();

        $checks[] = array(
            'key'   => 'found',
            'state' => 'ok',
            /* translators: %s: organisation name */
            'text'  => '' !== $company ? sprintf( __( 'Found in the document register of %s', 'employee-verification-document-authentication' ), $company ) : __( 'Found in the organisation\'s document register', 'employee-verification-document-authentication' ),
        );

        $intact = self::content_intact( $doc );
        if ( true === $intact ) {
            $checks[] = array(
                'key'   => 'content',
                'state' => 'ok',
                'text'  => __( 'Content unchanged since the document was issued', 'employee-verification-document-authentication' ),
            );
        } elseif ( false === $intact ) {
            $checks[] = array(
                'key'   => 'content',
                'state' => 'warn',
                'text'  => __( 'This document\'s content could not be confirmed. Contact the issuer.', 'employee-verification-document-authentication' ),
            );
        }

        if ( 'revoked' === $status ) {
            $text = ! empty( $doc->revoked_at )
                /* translators: %s: date */
                ? sprintf( __( 'Revoked on %s', 'employee-verification-document-authentication' ), evda_format_date( $doc->revoked_at ) )
                : __( 'Revoked by the issuer', 'employee-verification-document-authentication' );
            $checks[] = array( 'key' => 'status', 'state' => 'fail', 'text' => $text );
        } elseif ( 'superseded' === $status ) {
            $checks[] = array( 'key' => 'status', 'state' => 'fail', 'text' => __( 'Replaced by a newer document', 'employee-verification-document-authentication' ) );
        } elseif ( 'valid' === $status || 'expired' === $status ) {
            $checks[] = array( 'key' => 'status', 'state' => 'ok', 'text' => __( 'Not revoked or replaced', 'employee-verification-document-authentication' ) );
        } else {
            $checks[] = array( 'key' => 'status', 'state' => 'fail', 'text' => __( 'Not currently valid', 'employee-verification-document-authentication' ) );
        }

        if ( 'expired' === $status ) {
            $checks[] = array(
                'key'   => 'validity',
                'state' => 'fail',
                'text'  => ! empty( $doc->expires_at )
                    /* translators: %s: date */
                    ? sprintf( __( 'Validity period ended on %s', 'employee-verification-document-authentication' ), evda_format_date( $doc->expires_at ) )
                    : __( 'Validity period has ended', 'employee-verification-document-authentication' ),
            );
        } elseif ( ! empty( $doc->expires_at ) ) {
            $checks[] = array(
                'key'   => 'validity',
                'state' => 'ok',
                /* translators: %s: date */
                'text'  => sprintf( __( 'Within the validity period (until %s)', 'employee-verification-document-authentication' ), evda_format_date( $doc->expires_at ) ),
            );
        } else {
            $checks[] = array( 'key' => 'validity', 'state' => 'ok', 'text' => __( 'No expiry date', 'employee-verification-document-authentication' ) );
        }

        /**
         * Filters the "What was checked" list on the verification page (2.0.0).
         *
         * @param array  $checks List of array( key, state (ok|fail|warn), text ).
         * @param object $doc    Document row.
         */
        $checks = (array) apply_filters( 'evda_verification_checks', $checks, $doc );

        $clean = array();
        foreach ( $checks as $check ) {
            if ( is_array( $check ) && isset( $check['text'] ) && '' !== (string) $check['text'] ) {
                $clean[] = array(
                    'key'   => isset( $check['key'] ) ? sanitize_key( (string) $check['key'] ) : '',
                    'state' => in_array( $check['state'] ?? '', array( 'ok', 'fail', 'warn' ), true ) ? $check['state'] : 'warn',
                    'text'  => (string) $check['text'],
                );
            }
        }
        return $clean;
    }

    // ---------------------------------------------------------------------
    // Receipt reference (F-2.0-04)
    // ---------------------------------------------------------------------

    /** Four-character signature of a verification log row ID. */
    private static function sign( $row_id ) {
        return strtoupper( substr( hash_hmac( 'sha256', 'evda-check|' . (int) $row_id, wp_salt( 'auth' ) ), 0, 4 ) );
    }

    /**
     * Check reference for a verification log row: CHK-{row ID in base 36}-{signature}.
     *
     * @param int $row_id Verification log row ID.
     */
    public static function check_reference( $row_id ) {
        $row_id = (int) $row_id;
        if ( $row_id <= 0 ) {
            return '';
        }
        return 'CHK-' . strtoupper( base_convert( (string) $row_id, 10, 36 ) ) . '-' . self::sign( $row_id );
    }

    /**
     * Row ID from a check reference, or 0 when the reference is malformed or its signature does not match.
     *
     * @param string $reference Typed reference; case, spaces and missing dashes are tolerated.
     */
    public static function parse_check_reference( $reference ) {
        $ref = strtoupper( preg_replace( '/[^A-Z0-9]/i', '', (string) $reference ) );
        if ( ! preg_match( '/^CHK([0-9A-Z]+)([0-9A-F]{4})$/', $ref, $m ) ) {
            return 0;
        }
        $row_id = (int) base_convert( strtolower( $m[1] ), 36, 10 );
        if ( $row_id <= 0 || ! hash_equals( self::sign( $row_id ), $m[2] ) ) {
            return 0;
        }
        return $row_id;
    }

    // ---------------------------------------------------------------------
    // Page caching
    // ---------------------------------------------------------------------

    /**
     * Result pages carry a check time and a check reference while the checks are shown,
     * so they must not be stored by page-cache plugins or browsers.
     */
    public static function no_cache_results() {
        if ( ! self::show_checks() ) {
            return;
        }
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only check of the request
        $has_id = isset( $_GET['id'] ) || isset( $_GET['evda_verify_doc'] ) || '' !== (string) get_query_var( EVDA_Shortcodes::PRETTY_VAR );
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if ( ! $has_id ) {
            return;
        }
        $page_id = (int) get_option( 'evda_document_verification_page' );
        $on_page = is_page() && $page_id && (int) get_queried_object_id() === $page_id;
        if ( ! $on_page && ! isset( $_GET['evda_verify_doc'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return;
        }
        if ( ! defined( 'DONOTCACHEPAGE' ) ) {
            define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- standard constant read by page-cache plugins
        }
        nocache_headers();
    }

    // ---------------------------------------------------------------------
    // One-time admin notice for existing sites (D9)
    // ---------------------------------------------------------------------

    /** True when the recommendation notice should be shown to the current user. */
    public static function notice_due() {
        return current_user_can( 'evda_manage_settings' )
            && ! self::show_checks()
            && ! get_option( self::NOTICE_OPTION );
    }

    /** Prints the notice (Dashboard screen). */
    public static function render_notice() {
        if ( ! self::notice_due() ) {
            return;
        }
        $base = admin_url( 'admin-post.php?action=evda_trust_notice' );
        ?>
        <div class="notice notice-info evda-trust-notice">
            <p><strong><?php esc_html_e( 'New in version 2.0: show visitors what was checked', 'employee-verification-document-authentication' ); ?></strong></p>
            <p><?php esc_html_e( 'The verification page can now list what was checked (found in your register, content unchanged since issue, not revoked, within its validity), warn visitors to trust only your official site, and offer a printable verification receipt. It is off on your site so your page stays as it was until you decide.', 'employee-verification-document-authentication' ); ?></p>
            <p>
                <a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'do', 'enable', $base ), 'evda_trust_notice' ) ); ?>"><?php esc_html_e( 'Turn it on', 'employee-verification-document-authentication' ); ?></a>
                <a class="button" href="<?php echo esc_url( EVDA_Settings::url( 'verification' ) . '#evda-trust' ); ?>"><?php esc_html_e( 'See the settings', 'employee-verification-document-authentication' ); ?></a>
                <a href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'do', 'dismiss', $base ), 'evda_trust_notice' ) ); ?>"><?php esc_html_e( 'Dismiss', 'employee-verification-document-authentication' ); ?></a>
            </p>
        </div>
        <?php
    }

    /** "Turn it on" and "Dismiss" links of the notice. */
    public static function handle_notice() {
        check_admin_referer( 'evda_trust_notice' );
        if ( ! current_user_can( 'evda_manage_settings' ) ) {
            wp_die( esc_html__( 'You do not have permission to do this.', 'employee-verification-document-authentication' ) );
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked above
        $do = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
        if ( 'enable' === $do ) {
            update_option( 'evda_verify_show_checks', 1 );
            EVDA_Audit_Log::record( 'settings_changed', 'settings', 'verification', array( 'evda_verify_show_checks' => 1 ) );
        }
        update_option( self::NOTICE_OPTION, 'enable' === $do ? 'enabled' : 'dismissed', false );
        wp_safe_redirect( 'enable' === $do ? EVDA_Settings::url( 'verification' ) . '#evda-trust' : admin_url( 'admin.php?page=evda-dashboard' ) );
        exit;
    }
}
