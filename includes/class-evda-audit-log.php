<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Admin activity log and public verification log (1.6.0).
 *
 * Activity: who issued, emailed, revoked, reactivated, reissued, froze, edited,
 * archived or deleted what, and when; settings changes.
 * Verifications: every public lookup with its result, the time, a salted
 * one-way hash of the visitor address (never the address itself) and the host
 * name of the referring page.
 *
 * Entries older than the retention period (90 days by default, filter
 * "evda_log_retention_days") are removed by a daily scheduled task.
 */
class EVDA_Audit_Log {

    const CRON_HOOK = 'evda_daily_maintenance';

    public static function register_hooks() {
        add_action( self::CRON_HOOK, array( __CLASS__, 'daily_maintenance' ) );
        add_action( 'init', array( __CLASS__, 'schedule' ) );
    }

    public static function schedule() {
        if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
            wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
        }
    }

    public static function unschedule() {
        $next = wp_next_scheduled( self::CRON_HOOK );
        if ( $next ) {
            wp_unschedule_event( $next, self::CRON_HOOK );
        }
    }

    /** Daily: mark expired documents and purge old log entries. */
    public static function daily_maintenance() {
        if ( ! EVDA_Database::schema_ready() ) {
            return;
        }
        EVDA_Document::expire_due();
        self::purge();
    }

    public static function retention_days() {
        /**
         * Filters how many days log entries are kept. 0 keeps them forever.
         *
         * @param int $days Default 90.
         */
        return max( 0, (int) apply_filters( 'evda_log_retention_days', 90 ) );
    }

    // ---------------------------------------------------------------------
    // Writing
    // ---------------------------------------------------------------------

    /**
     * Record an admin action.
     *
     * @param string $action      Short action key, e.g. "issued", "revoked".
     * @param string $object_type "document", "employee", "settings", "letter_type", "plugin".
     * @param string $object_id   Verification ID, Employee ID, slug or similar.
     * @param array  $details     Extra information, stored as JSON.
     */
    public static function record( $action, $object_type, $object_id, $details = array() ) {
        if ( ! EVDA_Database::schema_ready() ) {
            return;
        }
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->insert(
            EVDA_Database::audit_log_table(),
            array(
                'created_at'  => current_time( 'mysql' ),
                'user_id'     => get_current_user_id(),
                'action'      => substr( sanitize_key( $action ), 0, 50 ),
                'object_type' => substr( sanitize_key( $object_type ), 0, 20 ),
                'object_id'   => substr( (string) $object_id, 0, 64 ),
                'details'     => $details ? wp_json_encode( $details ) : null,
            ),
            array( '%s', '%d', '%s', '%s', '%s', '%s' )
        );
    }

    /**
     * Record a public verification attempt.
     *
     * @param string      $lookup_type     "document" or "employee".
     * @param string      $verification_id ID that was looked up ('' for employee lookups).
     * @param object|null $document        Document row found, if any.
     * @param int|null    $employee_ref    Employee row ID found, if any.
     * @param string      $result          valid, revoked, expired, superseded, suspended, found, not_found, limited.
     */
    public static function record_verification( $lookup_type, $verification_id, $document, $employee_ref, $result ) {
        if ( ! EVDA_Database::schema_ready() ) {
            return 0;
        }
        global $wpdb;
        $ip       = class_exists( 'EVDA_Lookup' ) ? EVDA_Lookup::client_ip() : '';
        $ip_hash  = '' !== $ip ? hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ) : '';
        $referrer = wp_get_raw_referer();
        $host     = $referrer ? (string) wp_parse_url( $referrer, PHP_URL_HOST ) : '';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->insert(
            EVDA_Database::verification_log_table(),
            array(
                'created_at'      => current_time( 'mysql' ),
                'lookup_type'     => 'employee' === $lookup_type ? 'employee' : 'document',
                'verification_id' => substr( sanitize_text_field( (string) $verification_id ), 0, 64 ),
                'document_id'     => $document ? (int) $document->id : null,
                'employee_ref'    => $employee_ref ? (int) $employee_ref : null,
                'result'          => substr( sanitize_key( $result ), 0, 20 ),
                'ip_hash'         => $ip_hash,
                'referrer_host'   => substr( sanitize_text_field( $host ), 0, 190 ),
            ),
            array( '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s' )
        );
        // 2.0.0: the row ID is the base of the check reference on a verification receipt.
        return (int) $wpdb->insert_id;
    }

    /** Delete entries older than the retention period. */
    public static function purge() {
        $days = self::retention_days();
        global $wpdb;
        // Public verification attempts have their own retention period (1.7.0, Settings > Privacy).
        $tables = array(
            EVDA_Database::audit_log_table()        => $days,
            EVDA_Database::verification_log_table() => class_exists( 'EVDA_Privacy' ) ? EVDA_Privacy::verification_log_days() : $days,
        );
        foreach ( $tables as $raw_table => $table_days ) {
            $table = esc_sql( EVDA_Database::validate_table( $raw_table ) );
            if ( ! $table || $table_days <= 0 ) {
                continue;
            }
            $cutoff = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - $table_days * DAY_IN_SECONDS );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` WHERE created_at < %s", $cutoff ) );
        }
    }

    // ---------------------------------------------------------------------
    // Reading
    // ---------------------------------------------------------------------

    /** Activity entries for one object, newest first. */
    public static function for_object( $object_type, $object_id, $limit = 50 ) {
        if ( ! EVDA_Database::schema_ready() ) {
            return array();
        }
        global $wpdb;
        $table = esc_sql( EVDA_Database::validate_table( EVDA_Database::audit_log_table() ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE object_type = %s AND object_id = %s ORDER BY id DESC LIMIT %d", $object_type, (string) $object_id, max( 1, (int) $limit ) ) );
        return is_array( $rows ) ? $rows : array();
    }

    /** Verification attempts for one document, newest first. */
    public static function verifications_for_document( $document_id, $limit = 50 ) {
        if ( ! EVDA_Database::schema_ready() ) {
            return array();
        }
        global $wpdb;
        $table = esc_sql( EVDA_Database::validate_table( EVDA_Database::verification_log_table() ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE document_id = %d ORDER BY id DESC LIMIT %d", (int) $document_id, max( 1, (int) $limit ) ) );
        return is_array( $rows ) ? $rows : array();
    }

    /** Verification attempts that found one employee, newest first. */
    public static function verifications_for_employee( $employee_ref, $limit = 50 ) {
        if ( ! EVDA_Database::schema_ready() ) {
            return array();
        }
        global $wpdb;
        $table = esc_sql( EVDA_Database::validate_table( EVDA_Database::verification_log_table() ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE employee_ref = %d ORDER BY id DESC LIMIT %d", (int) $employee_ref, max( 1, (int) $limit ) ) );
        return is_array( $rows ) ? $rows : array();
    }

    /** Paged list for the log screen. */
    public static function page( $which, $per_page, $offset ) {
        if ( ! EVDA_Database::schema_ready() ) {
            return array();
        }
        global $wpdb;
        $raw   = 'verifications' === $which ? EVDA_Database::verification_log_table() : EVDA_Database::audit_log_table();
        $table = esc_sql( EVDA_Database::validate_table( $raw ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` ORDER BY id DESC LIMIT %d OFFSET %d", max( 1, (int) $per_page ), max( 0, (int) $offset ) ) );
        return is_array( $rows ) ? $rows : array();
    }

    /**
     * Public verifications matching a search (2.0.0): a check reference from a
     * verification receipt (exact entry) or a verification ID (all its checks).
     *
     * @param string $search Typed text.
     * @return array|null Rows, or null when the text is a check reference whose signature does not match.
     */
    public static function find_verifications( $search, $limit = 200 ) {
        if ( ! EVDA_Database::schema_ready() ) {
            return array();
        }
        global $wpdb;
        $table  = esc_sql( EVDA_Database::validate_table( EVDA_Database::verification_log_table() ) );
        $search = trim( (string) $search );
        if ( preg_match( '/^\s*chk/i', $search ) ) {
            $row_id = EVDA_Trust::parse_check_reference( $search );
            if ( ! $row_id ) {
                return null;
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id = %d", $row_id ) );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE verification_id = %s ORDER BY id DESC LIMIT %d", $search, max( 1, (int) $limit ) ) );
        }
        return is_array( $rows ) ? $rows : array();
    }

    public static function count( $which ) {
        if ( ! EVDA_Database::schema_ready() ) {
            return 0;
        }
        global $wpdb;
        $raw   = 'verifications' === $which ? EVDA_Database::verification_log_table() : EVDA_Database::audit_log_table();
        $table = esc_sql( EVDA_Database::validate_table( $raw ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" );
    }

    /** Verifications since a date (for the dashboard). */
    public static function count_verifications_since( $since ) {
        if ( ! EVDA_Database::schema_ready() ) {
            return 0;
        }
        global $wpdb;
        $table = esc_sql( EVDA_Database::validate_table( EVDA_Database::verification_log_table() ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE created_at >= %s", $since ) );
    }

    // ---------------------------------------------------------------------
    // Display helpers
    // ---------------------------------------------------------------------

    public static function action_label( $action ) {
        $labels = array(
            'issued'           => __( 'Issued', 'employee-verification-document-authentication' ),
            'imported'         => __( 'Imported', 'employee-verification-document-authentication' ),
            'emailed'          => __( 'Emailed', 'employee-verification-document-authentication' ),
            'revoked'          => __( 'Revoked', 'employee-verification-document-authentication' ),
            'reactivated'      => __( 'Reactivated', 'employee-verification-document-authentication' ),
            'reissued'         => __( 'Reissued', 'employee-verification-document-authentication' ),
            'superseded'       => __( 'Replaced by a newer letter', 'employee-verification-document-authentication' ),
            'expired'          => __( 'Expired', 'employee-verification-document-authentication' ),
            'frozen'           => __( 'Content frozen', 'employee-verification-document-authentication' ),
            'unfrozen'         => __( 'Content unfrozen', 'employee-verification-document-authentication' ),
            'frozen_restored'  => __( 'Fixed wording restored', 'employee-verification-document-authentication' ),
            'expiry_changed'   => __( 'Expiry date changed', 'employee-verification-document-authentication' ),
            'deleted'          => __( 'Deleted', 'employee-verification-document-authentication' ),
            'created'          => __( 'Created', 'employee-verification-document-authentication' ),
            'edited'           => __( 'Edited', 'employee-verification-document-authentication' ),
            'archived'         => __( 'Archived', 'employee-verification-document-authentication' ),
            'restored'         => __( 'Restored', 'employee-verification-document-authentication' ),
            'id_changed'       => __( 'Employee ID changed', 'employee-verification-document-authentication' ),
            'settings_changed' => __( 'Settings changed', 'employee-verification-document-authentication' ),
            'backup_exported'  => __( 'Backup downloaded', 'employee-verification-document-authentication' ),
            'backup_restored'  => __( 'Backup restored', 'employee-verification-document-authentication' ),
            'database_updated' => __( 'Database updated', 'employee-verification-document-authentication' ),
            'privacy_erased'   => __( 'Personal data removed (privacy request)', 'employee-verification-document-authentication' ),
            'bulk_issued'      => __( 'Letters issued in bulk', 'employee-verification-document-authentication' ),
            'approved'         => __( 'Approved', 'employee-verification-document-authentication' ),
            'check_notified'   => __( 'Employee emailed about a check', 'employee-verification-document-authentication' ),
        );
        return isset( $labels[ $action ] ) ? $labels[ $action ] : ucwords( str_replace( '_', ' ', $action ) );
    }

    /** Readable label of a public verification result (1.7.0). */
    public static function result_label( $result ) {
        $labels = array(
            'found'           => __( 'Employee found', 'employee-verification-document-authentication' ),
            'not_found'       => __( 'Not found', 'employee-verification-document-authentication' ),
            'limited'         => __( 'Blocked by the lookup limit', 'employee-verification-document-authentication' ),
            'factor_mismatch' => __( 'Second detail did not match', 'employee-verification-document-authentication' ),
            'challenge_failed' => __( 'Security check not passed (CAPTCHA)', 'employee-verification-document-authentication' ),
            'content_mismatch' => __( 'Content could not be confirmed (stored content does not match its fingerprint)', 'employee-verification-document-authentication' ),
        );
        if ( isset( $labels[ $result ] ) ) {
            return $labels[ $result ];
        }
        return EVDA_Document::status_label( $result );
    }

    public static function user_label( $user_id ) {
        if ( ! $user_id ) {
            return __( 'System', 'employee-verification-document-authentication' );
        }
        $user = get_userdata( $user_id );
        return $user ? $user->display_name : '#' . (int) $user_id;
    }

    /** Short readable summary of the JSON details column. */
    public static function details_text( $json ) {
        $data = $json ? json_decode( $json, true ) : null;
        if ( ! is_array( $data ) || ! $data ) {
            return '';
        }
        $parts = array();
        foreach ( $data as $key => $value ) {
            if ( is_scalar( $value ) && '' !== (string) $value ) {
                $parts[] = ucwords( str_replace( '_', ' ', $key ) ) . ': ' . $value;
            }
        }
        return implode( ' | ', $parts );
    }

    /**
     * Timeline HTML (activity + verifications) for a document or employee.
     *
     * @param array $activity      Rows from for_object().
     * @param array $verifications Rows from verifications_for_*().
     */
    public static function render_timeline( $activity, $verifications ) {
        $items = array();
        foreach ( $activity as $row ) {
            $items[] = array(
                'time' => $row->created_at,
                'text' => self::action_label( $row->action ) . ' (' . self::user_label( $row->user_id ) . ')',
                'more' => self::details_text( $row->details ),
            );
        }
        foreach ( $verifications as $row ) {
            $items[] = array(
                'time' => $row->created_at,
                /* translators: %s: result of a public verification, e.g. "valid" */
                'text' => sprintf( __( 'Public verification: %s', 'employee-verification-document-authentication' ), self::result_label( $row->result ) ),
                'more' => $row->referrer_host ? sprintf( /* translators: %s: website host name */ __( 'from %s', 'employee-verification-document-authentication' ), $row->referrer_host ) : '',
            );
        }
        usort( $items, function ( $a, $b ) {
            return strcmp( $b['time'], $a['time'] );
        } );

        if ( ! $items ) {
            echo '<p class="description">' . esc_html__( 'No activity recorded yet. Activity is recorded from version 1.6.0 onwards.', 'employee-verification-document-authentication' ) . '</p>';
            return;
        }
        echo '<ul class="evda-timeline">';
        foreach ( $items as $item ) {
            echo '<li><span class="evda-timeline-time">' . esc_html( $item['time'] ) . '</span> ' . esc_html( $item['text'] );
            if ( '' !== $item['more'] ) {
                echo '<br><small>' . esc_html( $item['more'] ) . '</small>';
            }
            echo '</li>';
        }
        echo '</ul>';
    }

    // ---------------------------------------------------------------------
    // Admin screen
    // ---------------------------------------------------------------------

    public static function render_page() {
        if ( ! current_user_can( 'evda_view_logs' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'employee-verification-document-authentication' ) );
        }
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only navigation
        $tab   = ( isset( $_GET['tab'] ) && 'verifications' === sanitize_key( wp_unslash( $_GET['tab'] ) ) ) ? 'verifications' : 'activity';
        $paged = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
        $find  = ( 'verifications' === $tab && isset( $_GET['find'] ) ) ? trim( sanitize_text_field( wp_unslash( $_GET['find'] ) ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $per_page = 50;
        $found    = '' !== $find ? self::find_verifications( $find ) : array();
        $rows     = '' !== $find ? (array) $found : self::page( $tab, $per_page, ( $paged - 1 ) * $per_page );
        $total    = '' !== $find ? count( $rows ) : self::count( $tab );
        $base     = admin_url( 'admin.php?page=evda-activity-log' );
        ?>
        <div class="wrap ev-admin-wrap">
            <h1><?php esc_html_e( 'Activity Log', 'employee-verification-document-authentication' ); ?></h1>
            <p class="description">
                <?php
                $days = self::retention_days();
                echo esc_html(
                    0 === $days
                        ? __( 'Entries are kept until you delete them.', 'employee-verification-document-authentication' )
                        /* translators: %d: number of days */
                        : sprintf( __( 'Entries are kept for %d days, then removed automatically. Visitor addresses are stored only as a one-way hash.', 'employee-verification-document-authentication' ), $days )
                );
                ?>
            </p>
            <h2 class="nav-tab-wrapper">
                <a href="<?php echo esc_url( $base ); ?>" class="nav-tab <?php echo 'activity' === $tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Admin activity', 'employee-verification-document-authentication' ); ?></a>
                <a href="<?php echo esc_url( add_query_arg( 'tab', 'verifications', $base ) ); ?>" class="nav-tab <?php echo 'verifications' === $tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Public verifications', 'employee-verification-document-authentication' ); ?></a>
            </h2>
            <?php if ( 'verifications' === $tab ) : ?>
                <form method="get" class="evda-log-find" style="margin:12px 0;">
                    <input type="hidden" name="page" value="evda-activity-log">
                    <input type="hidden" name="tab" value="verifications">
                    <label for="evda-log-find"><strong><?php esc_html_e( 'Find a check', 'employee-verification-document-authentication' ); ?></strong></label>
                    <input type="search" id="evda-log-find" name="find" value="<?php echo esc_attr( $find ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'CHK-… reference or verification ID', 'employee-verification-document-authentication' ); ?>">
                    <button type="submit" class="button"><?php esc_html_e( 'Find', 'employee-verification-document-authentication' ); ?></button>
                    <?php if ( '' !== $find ) : ?>
                        <a href="<?php echo esc_url( add_query_arg( 'tab', 'verifications', $base ) ); ?>"><?php esc_html_e( 'Show all', 'employee-verification-document-authentication' ); ?></a>
                    <?php endif; ?>
                    <p class="description"><?php esc_html_e( 'A verification receipt shows a check reference such as CHK-1A2B-3C4D. Enter it to see the check it records. A reference that was changed or made up is reported as not genuine.', 'employee-verification-document-authentication' ); ?></p>
                </form>
                <?php if ( '' !== $find && null === $found ) : ?>
                    <div class="notice notice-error inline"><p><?php esc_html_e( 'This check reference is not genuine: it was not issued by this site, or it was typed incorrectly.', 'employee-verification-document-authentication' ); ?></p></div>
                <?php elseif ( '' !== $find && ! $rows ) : ?>
                    <div class="notice notice-warning inline"><p><?php esc_html_e( 'No check found. Entries older than the retention period are removed automatically.', 'employee-verification-document-authentication' ); ?></p></div>
                <?php endif; ?>
            <?php endif; ?>
            <table class="widefat striped">
                <?php if ( 'activity' === $tab ) : ?>
                    <thead><tr><th><?php esc_html_e( 'Time', 'employee-verification-document-authentication' ); ?></th><th><?php esc_html_e( 'User', 'employee-verification-document-authentication' ); ?></th><th><?php esc_html_e( 'Action', 'employee-verification-document-authentication' ); ?></th><th><?php esc_html_e( 'Item', 'employee-verification-document-authentication' ); ?></th><th><?php esc_html_e( 'Details', 'employee-verification-document-authentication' ); ?></th></tr></thead>
                    <tbody>
                    <?php if ( ! $rows ) : ?>
                        <tr><td colspan="5"><?php esc_html_e( 'Nothing recorded yet.', 'employee-verification-document-authentication' ); ?></td></tr>
                    <?php endif; ?>
                    <?php foreach ( $rows as $row ) : ?>
                        <tr>
                            <td><?php echo esc_html( $row->created_at ); ?></td>
                            <td><?php echo esc_html( self::user_label( $row->user_id ) ); ?></td>
                            <td><?php echo esc_html( self::action_label( $row->action ) ); ?></td>
                            <td><?php echo esc_html( $row->object_type . ( '' !== $row->object_id ? ': ' . $row->object_id : '' ) ); ?></td>
                            <td><small><?php echo esc_html( self::details_text( $row->details ) ); ?></small></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                <?php else : ?>
                    <thead><tr><th><?php esc_html_e( 'Time', 'employee-verification-document-authentication' ); ?></th><th><?php esc_html_e( 'Check reference', 'employee-verification-document-authentication' ); ?></th><th><?php esc_html_e( 'Lookup', 'employee-verification-document-authentication' ); ?></th><th><?php esc_html_e( 'Verification ID', 'employee-verification-document-authentication' ); ?></th><th><?php esc_html_e( 'Result', 'employee-verification-document-authentication' ); ?></th><th><?php esc_html_e( 'Referring site', 'employee-verification-document-authentication' ); ?></th></tr></thead>
                    <tbody>
                    <?php if ( ! $rows ) : ?>
                        <tr><td colspan="6"><?php esc_html_e( 'Nothing recorded yet.', 'employee-verification-document-authentication' ); ?></td></tr>
                    <?php endif; ?>
                    <?php foreach ( $rows as $row ) : ?>
                        <tr>
                            <td><?php echo esc_html( $row->created_at ); ?></td>
                            <td><code><?php echo esc_html( EVDA_Trust::check_reference( $row->id ) ); ?></code></td>
                            <td><?php echo esc_html( $row->lookup_type ); ?></td>
                            <td><code><?php echo esc_html( $row->verification_id ); ?></code></td>
                            <td><?php echo esc_html( self::result_label( $row->result ) ); ?></td>
                            <td><?php echo esc_html( $row->referrer_host ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                <?php endif; ?>
            </table>
            <?php
            $pages = (int) ceil( $total / $per_page );
            if ( $pages > 1 ) {
                echo '<div class="tablenav"><div class="tablenav-pages">';
                echo wp_kses_post( paginate_links( array(
                    'base'    => add_query_arg( 'paged', '%#%' ),
                    'format'  => '',
                    'current' => $paged,
                    'total'   => $pages,
                ) ) );
                echo '</div></div>';
            }
            ?>
        </div>
        <?php
    }
}
