<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Numbered, idempotent database migrations (1.6.0).
 *
 * Rules followed here (see the data-safety charter):
 * - The schema version (evda_schema_version) is separate from the plugin version.
 * - Migrations run only in the admin area, never on a front-end request.
 * - Every step can run twice without changing the result, and large tables are
 *   processed in batches so slow hosts do not time out.
 * - Before the step that writes to existing document rows, the administrator is
 *   asked to download a backup and must click "Run the update".
 */
class EVDA_Migrations {

    /** Latest schema version this plugin version knows about. */
    const LATEST = 170;

    /** Rows per batch. */
    const BATCH = 500;

    /** Seconds one admin request may spend on the backfill. */
    const TIME_BUDGET = 15;

    public static function register_hooks() {
        add_action( 'admin_init', array( __CLASS__, 'maybe_run' ), 5 );
        add_action( 'admin_notices', array( __CLASS__, 'admin_notice' ) );
        add_action( 'admin_post_evda_confirm_update', array( __CLASS__, 'handle_confirm' ) );
    }

    public static function current() {
        return (int) get_option( 'evda_schema_version', 0 );
    }

    public static function is_current() {
        return self::current() >= self::LATEST;
    }

    /**
     * Runs pending migrations. Called on admin_init only.
     */
    public static function maybe_run() {
        // 1.7.0 step. It only adds a column and a table, so it runs automatically
        // (also during AJAX requests) as soon as the 1.6.0 step is complete.
        if ( ! self::is_current() && self::current() >= 160 ) {
            self::migration_170();
        }

        if ( self::is_current() ) {
            if ( version_compare( (string) get_option( 'evda_db_version', '0' ), EVDA_VERSION, '<' ) ) {
                update_option( 'evda_db_version', EVDA_VERSION );
            }
            // Repair: early 1.6.0 builds could not link documents to employees when the two
            // tables use different collations. Fill any missing links once (idempotent, batched).
            if ( ! get_option( 'evda_m160_refs_checked' ) && ! wp_doing_ajax() && EVDA_Database::schema_ready() ) {
                if ( self::run_backfill( 5 ) ) {
                    update_option( 'evda_m160_refs_checked', 1, false );
                }
            }
            return;
        }

        // Step 1 (automatic): add the new columns, tables and capabilities.
        // Purely additive: no existing value is read or changed.
        if ( ! EVDA_Database::schema_ready() ) {
            self::add_schema();
        }

        if ( wp_doing_ajax() || ! EVDA_Database::schema_ready() ) {
            return;
        }

        // Step 2: backfill the new document columns from existing data.
        if ( ! EVDA_Database::has_documents() ) {
            self::finish();
            return;
        }
        if ( get_option( 'evda_m160_confirmed' ) ) {
            if ( self::run_backfill( self::TIME_BUDGET ) ) {
                self::finish();
            }
        }
    }

    /** Adds the 1.6.0 columns, tables and capabilities. */
    public static function add_schema() {
        EVDA_Database::migrate_options();
        EVDA_Database::create_tables();
        EVDA_Database::migrate_email_log();
        EVDA_Capabilities::install();

        if ( self::column_exists( EVDA_Database::documents_table(), 'status' )
            && self::column_exists( EVDA_Database::employees_table(), 'archived_at' ) ) {
            update_option( 'evda_m160_schema', 1 );
        }
        self::mark_170_schema();
    }

    /**
     * Schema step 170 (plugin 1.7.0): adds the employee "date_of_birth" column and the
     * "evda_counters" table for reference numbers. Purely additive (rules D1 to D3):
     * no existing row or value is read or changed, so no backup notice is needed (D18
     * applies to migrations that touch documents). Safe to run any number of times.
     *
     * @return bool True when the step is complete.
     */
    public static function migration_170() {
        if ( ! self::mark_170_schema() ) {
            EVDA_Database::create_tables();
            if ( ! self::mark_170_schema() ) {
                return false; // Shown as an admin notice; retried on the next admin page load.
            }
        }
        update_option( 'evda_schema_version', 170 );
        update_option( 'evda_db_version', EVDA_VERSION );
        if ( class_exists( 'EVDA_Audit_Log' ) ) {
            EVDA_Audit_Log::record( 'database_updated', 'plugin', '170', array( 'version' => EVDA_VERSION ) );
        }
        return true;
    }

    /** Records that the 1.7.0 column and table exist. */
    private static function mark_170_schema() {
        global $wpdb;
        $counters = EVDA_Database::counters_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $has_table = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $counters ) ) === $counters;
        if ( $has_table && self::column_exists( EVDA_Database::employees_table(), 'date_of_birth' ) ) {
            update_option( 'evda_m170_schema', 1 );
            return true;
        }
        return false;
    }

    private static function column_exists( $table, $column ) {
        global $wpdb;
        $table = esc_sql( EVDA_Database::validate_table( $table ) );
        if ( ! $table ) {
            return false;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (bool) $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM `{$table}` LIKE %s", $column ) );
    }

    /**
     * Copies existing data into the new document columns, in batches.
     *
     * - status: documents revoked before 1.6.0 (is_valid = 0) get status "revoked".
     * - employee_ref: the numeric row ID of the employee, found by Employee ID.
     *
     * Every existing letter keeps render_mode "live", so it looks exactly as before.
     *
     * @param int $budget Seconds available.
     * @return bool True when everything is done.
     */
    public static function run_backfill( $budget ) {
        global $wpdb;
        $start = microtime( true );
        $docs  = esc_sql( EVDA_Database::validate_table( EVDA_Database::documents_table() ) );
        $emps  = esc_sql( EVDA_Database::validate_table( EVDA_Database::employees_table() ) );
        $join  = esc_sql( EVDA_Database::employee_join_on() ); // Fixed SQL, no user input: see EVDA_Database::employee_join_on().

        // 1. status from is_valid.
        do {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $changed = (int) $wpdb->query( $wpdb->prepare( "UPDATE `{$docs}` SET status = 'revoked' WHERE is_valid = 0 AND status = 'valid' LIMIT %d", self::BATCH ) );
            if ( microtime( true ) - $start > $budget ) {
                return false;
            }
        } while ( $changed > 0 );

        // 2. employee_ref from the Employee ID text.
        do {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $rows = $wpdb->get_results( $wpdb->prepare( "SELECT d.id AS doc_id, e.id AS emp_id FROM `{$docs}` d INNER JOIN `{$emps}` e ON {$join} WHERE d.employee_ref IS NULL ORDER BY d.id ASC LIMIT %d", self::BATCH ) );
            if ( ! is_array( $rows ) ) {
                break;
            }
            foreach ( $rows as $row ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->update( EVDA_Database::documents_table(), array( 'employee_ref' => (int) $row->emp_id ), array( 'id' => (int) $row->doc_id ), array( '%d' ), array( '%d' ) );
            }
            if ( microtime( true ) - $start > $budget ) {
                return false;
            }
        } while ( count( $rows ) === self::BATCH );

        return true;
    }

    private static function finish() {
        update_option( 'evda_schema_version', 160 );
        update_option( 'evda_db_version', EVDA_VERSION );
        delete_option( 'evda_m160_confirmed' );
        update_option( 'evda_m160_refs_checked', 1, false );
        if ( EVDA_Database::has_documents() ) {
            update_option( 'evda_m160_done_notice', 1, false );
        }
        if ( class_exists( 'EVDA_Audit_Log' ) ) {
            EVDA_Audit_Log::record( 'database_updated', 'plugin', '160', array( 'version' => EVDA_VERSION ) );
        }
        // Continue straight on with the later, additive steps.
        self::migration_170();
    }

    /** "Run the update" button. */
    public static function handle_confirm() {
        check_admin_referer( 'evda_confirm_update' );
        if ( ! current_user_can( 'evda_manage_settings' ) ) {
            wp_die( esc_html__( 'You do not have permission to do this.', 'employee-verification-document-authentication' ) );
        }
        update_option( 'evda_m160_confirmed', 1, false );
        if ( EVDA_Database::schema_ready() && self::run_backfill( self::TIME_BUDGET ) ) {
            self::finish();
        }
        wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=evda-dashboard' ) );
        exit;
    }

    /** Shows the backup recommendation before the update, progress while it runs, and a one-time "done" message. */
    public static function admin_notice() {
        if ( ! current_user_can( 'evda_manage_settings' ) ) {
            return;
        }

        if ( get_option( 'evda_m160_done_notice' ) && self::is_current() ) {
            delete_option( 'evda_m160_done_notice' );
            echo '<div class="notice notice-success is-dismissible"><p><strong>' . esc_html__( 'Employee Verification:', 'employee-verification-document-authentication' ) . '</strong> '
                . esc_html__( 'The database update is complete. All existing employees, letters and verification links work as before.', 'employee-verification-document-authentication' )
                . '</p></div>';
            return;
        }

        if ( ! self::is_current() && self::current() >= 160 ) {
            echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Employee Verification:', 'employee-verification-document-authentication' ) . '</strong> '
                . esc_html__( 'The database additions for version 1.7.0 (employee date of birth and reference number counters) could not be made. Everything else keeps working. Please ask your hosting provider to check that the database user is allowed to alter and create tables, then reload this page.', 'employee-verification-document-authentication' )
                . '</p></div>';
            return;
        }

        if ( self::is_current() || ! EVDA_Database::schema_ready() ) {
            if ( ! self::is_current() && ! EVDA_Database::schema_ready() ) {
                echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Employee Verification:', 'employee-verification-document-authentication' ) . '</strong> '
                    . esc_html__( 'The new database columns for version 1.6.0 could not be added. Please ask your hosting provider to check that the database user is allowed to alter tables, then reload this page.', 'employee-verification-document-authentication' )
                    . '</p></div>';
            }
            return;
        }

        $backup_url = EVDA_Backup::export_url();
        $form       = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline;">'
            . '<input type="hidden" name="action" value="evda_confirm_update">'
            . wp_nonce_field( 'evda_confirm_update', '_wpnonce', true, false );

        if ( get_option( 'evda_m160_confirmed' ) ) {
            echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'Employee Verification:', 'employee-verification-document-authentication' ) . '</strong> '
                . esc_html__( 'The database update is still running. It continues each time an admin page loads.', 'employee-verification-document-authentication' ) . ' '
                . $form . '<button type="submit" class="button button-small">' . esc_html__( 'Continue now', 'employee-verification-document-authentication' ) . '</button></form>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above
                . '</p></div>';
            return;
        }

        echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Employee Verification & Document Authentication needs a short database update.', 'employee-verification-document-authentication' ) . '</strong></p>'
            . '<p>' . esc_html__( 'The update only fills in new columns. Your employees, letters, verification IDs, QR codes and settings are not changed. We still recommend downloading a backup of the plugin data first.', 'employee-verification-document-authentication' ) . '</p>'
            . '<p><a class="button" href="' . esc_url( $backup_url ) . '">' . esc_html__( '1. Download backup', 'employee-verification-document-authentication' ) . '</a> '
            . $form . '<button type="submit" class="button button-primary">' . esc_html__( '2. Run the update', 'employee-verification-document-authentication' ) . '</button></form></p>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above
            . '</div>';
    }
}
