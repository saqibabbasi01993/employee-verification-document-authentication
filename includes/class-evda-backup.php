<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Backup and restore of all plugin data as one JSON file (1.6.0).
 *
 * Export: employees, documents (including content snapshots), letter types,
 * templates and settings.
 * Restore: adds the records from a backup file. Records that already exist
 * (same Employee ID or verification ID) are always skipped, never overwritten.
 * Settings and templates are replaced only when the administrator ticks the box.
 * 1.8.5: the file is written by write() (also used by add-ons for scheduled
 * backups), Restore accepts gzip-compressed files, and add-ons can add sections.
 */
class EVDA_Backup {

    const FORMAT = 1;

    /** Options never exported or restored: internal state, and the destructive uninstall switch. */
    const SKIP_OPTIONS = array(
        'evda_db_version', 'evda_schema_version', 'evda_m160_schema', 'evda_m160_confirmed',
        'evda_m160_done_notice', 'evda_m160_refs_checked', 'evda_email_log_migrated', 'evda_email_logs',
        'evda_delete_data_on_uninstall', 'evda_keep_data_on_uninstall',
        // 1.8.5: credentials an add-on keeps never go into a backup, even while the add-on is inactive.
        'evda_pro_license_key', 'evda_pro_license', 'evda_pro_signing',
    );

    public static function register_hooks() {
        add_action( 'admin_post_evda_export_backup', array( __CLASS__, 'handle_export' ) );
        add_action( 'admin_post_evda_restore_backup', array( __CLASS__, 'handle_restore' ) );
    }

    public static function export_url() {
        return wp_nonce_url( admin_url( 'admin-post.php?action=evda_export_backup' ), 'evda_export_backup' );
    }

    // ---------------------------------------------------------------------
    // Export
    // ---------------------------------------------------------------------

    public static function handle_export() {
        check_admin_referer( 'evda_export_backup' );
        if ( ! current_user_can( 'evda_manage_settings' ) ) {
            wp_die( esc_html__( 'You do not have permission to do this.', 'employee-verification-document-authentication' ), '', array( 'response' => 403 ) );
        }

        EVDA_Audit_Log::record( 'backup_exported', 'plugin', '' );

        nocache_headers();
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="employee-verification-backup-' . gmdate( 'Y-m-d-His' ) . '.json"' );
        header( 'X-Content-Type-Options: nosniff' );

        // Streamed in batches so large sites do not run out of memory.
        $out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        self::write( $out );
        fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        exit;
    }

    /** Header of a backup file. */
    public static function meta() {
        return array(
            'plugin'         => 'employee-verification-document-authentication',
            'format'         => self::FORMAT,
            'plugin_version' => EVDA_VERSION,
            'schema_version' => (int) get_option( 'evda_schema_version', 0 ),
            'exported_at'    => current_time( 'mysql' ),
            'site_url'       => home_url( '/' ),
        );
    }

    /**
     * Write a complete backup (the same JSON as the download) to an open file (1.8.5).
     *
     * Used by the download and by add-ons that keep backups, such as the Pro
     * add-on's scheduled backups, so both are always the same format and can be
     * restored with Restore. Tables are read in batches of 500 rows.
     *
     * @param resource $handle Writable stream (a file, php://output, compress.zlib://…).
     * @return array Counts: employees, documents.
     */
    public static function write( $handle ) {
        // phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- writing the backup stream
        fwrite( $handle, '{"meta":' . wp_json_encode( self::meta() ) . ',"employees":[' );
        $employees = self::stream_table( EVDA_Database::employees_table(), $handle );
        fwrite( $handle, '],"documents":[' );
        $documents = self::stream_table( EVDA_Database::documents_table(), $handle );
        fwrite( $handle, '],"options":' . wp_json_encode( (object) self::collect_options() ) );

        /**
         * Extra top-level sections an add-on adds to the backup (1.8.5): name => callback.
         * The callback receives the open stream and must write exactly one JSON value.
         * Names must not be meta, employees, documents or options. Restore passes each
         * section to the action "evda_backup_restore_section".
         *
         * @param array $sections Name => callable.
         */
        $sections = (array) apply_filters( 'evda_backup_sections', array() );
        foreach ( $sections as $name => $callback ) {
            $name = sanitize_key( (string) $name );
            if ( '' === $name || in_array( $name, array( 'meta', 'employees', 'documents', 'options' ), true ) || ! is_callable( $callback ) ) {
                continue;
            }
            fwrite( $handle, ',' . wp_json_encode( $name ) . ':' );
            call_user_func( $callback, $handle );
        }
        fwrite( $handle, '}' );
        // phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
        return array(
            'employees' => $employees,
            'documents' => $documents,
        );
    }

    /**
     * Options left out of backups and never restored: internal state, the uninstall
     * switches and anything an add-on names (1.8.5: for example licence keys).
     */
    public static function skip_options() {
        /**
         * Option names left out of backups and ignored on restore.
         *
         * @param string[] $names Option names.
         */
        return array_values( array_unique( array_merge( self::SKIP_OPTIONS, array_map( 'strval', (array) apply_filters( 'evda_backup_skip_options', array() ) ) ) ) );
    }

    /**
     * Writes all rows of a table as JSON objects separated by commas.
     *
     * @return int Rows written.
     */
    private static function stream_table( $raw_table, $handle ) {
        global $wpdb;
        $table  = esc_sql( EVDA_Database::validate_table( $raw_table ) );
        $offset = 0;
        $first  = true;
        $count  = 0;
        do {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` ORDER BY id ASC LIMIT 500 OFFSET %d", $offset ), ARRAY_A );
            foreach ( (array) $rows as $row ) {
                fwrite( $handle, ( $first ? '' : ',' ) . wp_json_encode( $row ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
                $first = false;
                $count++;
            }
            $offset += 500;
        } while ( is_array( $rows ) && 500 === count( $rows ) );
        return $count;
    }

    /** Every evda_ option except internal state. */
    private static function collect_options() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'evda_' ) . '%' ) );
        $out   = array();
        $skip  = self::skip_options();
        foreach ( (array) $names as $name ) {
            if ( in_array( $name, $skip, true ) || 0 === strpos( $name, 'evda_rl_' ) ) {
                continue;
            }
            $out[ $name ] = get_option( $name );
        }
        ksort( $out );
        return $out;
    }

    // ---------------------------------------------------------------------
    // Restore
    // ---------------------------------------------------------------------

    public static function handle_restore() {
        check_admin_referer( 'evda_restore_backup' );
        if ( ! current_user_can( 'evda_manage_settings' ) ) {
            wp_die( esc_html__( 'You do not have permission to do this.', 'employee-verification-document-authentication' ), '', array( 'response' => 403 ) );
        }

        $back = class_exists( 'EVDA_Settings' ) ? EVDA_Settings::url( 'tools' ) : admin_url( 'admin.php?page=evda-settings' );

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash
        if ( empty( $_FILES['evda_backup_file']['tmp_name'] ) || ! is_uploaded_file( $_FILES['evda_backup_file']['tmp_name'] ) ) {
            self::flash( 'error', __( 'Please choose a backup file.', 'employee-verification-document-authentication' ) );
            wp_safe_redirect( $back );
            exit;
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash
        $path = sanitize_text_field( wp_unslash( $_FILES['evda_backup_file']['tmp_name'] ) );
        $json = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- uploaded temp file
        // Backups saved compressed (.json.gz, for example by the Pro add-on) are unpacked first (1.8.5).
        if ( is_string( $json ) && "\x1f\x8b" === substr( $json, 0, 2 ) && function_exists( 'gzdecode' ) ) {
            $json = gzdecode( $json );
        }
        $data = is_string( $json ) ? json_decode( $json, true ) : null;

        if ( ! is_array( $data ) || ( $data['meta']['plugin'] ?? '' ) !== 'employee-verification-document-authentication' ) {
            self::flash( 'error', __( 'This file is not an Employee Verification backup.', 'employee-verification-document-authentication' ) );
            wp_safe_redirect( $back );
            exit;
        }

        $with_settings = ! empty( $_POST['evda_restore_settings'] );
        $result        = self::restore( $data, $with_settings );

        EVDA_Audit_Log::record( 'backup_restored', 'plugin', '', $result );

        $message = sprintf(
            /* translators: 1-4: numbers of records */
            __( 'Backup restored. Employees added: %1$d (already present, skipped: %2$d). Documents added: %3$d (already present, skipped: %4$d).', 'employee-verification-document-authentication' ),
            $result['employees_added'],
            $result['employees_skipped'],
            $result['documents_added'],
            $result['documents_skipped']
        ) . ( $with_settings ? ' ' . __( 'Settings and templates were restored.', 'employee-verification-document-authentication' ) : '' );
        /**
         * Filters the message shown after a restore (1.8.5), so add-ons can report
         * what they restored from their own sections.
         *
         * @param string $message Message.
         * @param array  $result  Counts, plus anything add-ons added.
         */
        self::flash( 'success', (string) apply_filters( 'evda_backup_restore_message', $message, $result ) );
        wp_safe_redirect( $back );
        exit;
    }

    /**
     * Restore records from decoded backup data. Existing records are never changed.
     *
     * @param array $data          Decoded backup.
     * @param bool  $with_settings Replace settings and templates too.
     * @return array Counts.
     */
    public static function restore( $data, $with_settings ) {
        global $wpdb;
        $result = array( 'employees_added' => 0, 'employees_skipped' => 0, 'documents_added' => 0, 'documents_skipped' => 0 );

        $emp_columns = self::columns( EVDA_Database::employees_table() );
        $doc_columns = self::columns( EVDA_Database::documents_table() );

        foreach ( (array) ( $data['employees'] ?? array() ) as $row ) {
            if ( ! is_array( $row ) || empty( $row['employee_id'] ) ) {
                continue;
            }
            if ( EVDA_Employee::get_by_employee_id( $row['employee_id'] ) ) {
                $result['employees_skipped']++;
                continue;
            }
            $insert = self::filter_row( $row, $emp_columns );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            if ( $wpdb->insert( EVDA_Database::employees_table(), $insert ) ) {
                $result['employees_added']++;
            }
        }

        foreach ( (array) ( $data['documents'] ?? array() ) as $row ) {
            if ( ! is_array( $row ) || empty( $row['verification_id'] ) ) {
                continue;
            }
            if ( EVDA_Document::get_by_verification_id( $row['verification_id'] ) ) {
                $result['documents_skipped']++;
                continue;
            }
            $insert = self::filter_row( $row, $doc_columns );
            // Link to the employee row on this site.
            if ( in_array( 'employee_ref', $doc_columns, true ) ) {
                $employee               = EVDA_Employee::get_by_employee_id( (string) ( $row['employee_id'] ?? '' ) );
                $insert['employee_ref'] = $employee ? (int) $employee->id : null;
            }
            // A reference number is unique; drop it if this site already uses it.
            if ( ! empty( $insert['reference_no'] ) && self::reference_taken( $insert['reference_no'] ) ) {
                $insert['reference_no'] = null;
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            if ( $wpdb->insert( EVDA_Database::documents_table(), $insert ) ) {
                $result['documents_added']++;
            }
        }

        $options = (array) ( $data['options'] ?? array() );
        $skip    = self::skip_options();
        foreach ( $options as $name => $value ) {
            $name = (string) $name;
            if ( 0 !== strpos( $name, 'evda_' ) || in_array( $name, $skip, true ) ) {
                continue;
            }
            // Page and image settings point to posts of the original site. Keep them
            // only if the same post exists here; otherwise the current setting stays.
            if ( in_array( $name, array( 'evda_document_verification_page', 'evda_employee_verification_page', 'evda_company_logo', 'evda_signature_image' ), true )
                && ( ! absint( $value ) || ! get_post( absint( $value ) ) ) ) {
                continue;
            }
            if ( $with_settings ) {
                update_option( $name, $value );
            } else {
                add_option( $name, $value ); // Only fills in settings this site does not have yet.
            }
        }

        // Sections added by add-ons (1.8.5), after employees, documents and settings.
        foreach ( $data as $name => $section ) {
            if ( in_array( $name, array( 'meta', 'employees', 'documents', 'options' ), true ) ) {
                continue;
            }
            /**
             * Restores a backup section the free plugin does not know (1.8.5). An add-on
             * restores its own data here and returns the counts with its own keys added.
             *
             * @param array  $result        Counts so far.
             * @param string $name          Section name.
             * @param mixed  $section       Decoded section.
             * @param bool   $with_settings True when settings are replaced too.
             */
            $result = (array) apply_filters( 'evda_backup_restore_section', $result, (string) $name, $section, (bool) $with_settings );
        }

        return $result;
    }

    private static function columns( $raw_table ) {
        global $wpdb;
        $table = esc_sql( EVDA_Database::validate_table( $raw_table ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $cols = $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`" );
        return is_array( $cols ) ? $cols : array();
    }

    /** Keep only columns this site's table has; never copy the row ID. */
    private static function filter_row( $row, $columns ) {
        $out = array();
        foreach ( $row as $key => $value ) {
            if ( 'id' === $key || ! in_array( $key, $columns, true ) ) {
                continue;
            }
            $out[ $key ] = ( null === $value || is_scalar( $value ) ) ? $value : wp_json_encode( $value );
        }
        return $out;
    }

    private static function reference_taken( $reference ) {
        global $wpdb;
        $table = esc_sql( EVDA_Database::validate_table( EVDA_Database::documents_table() ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$table}` WHERE reference_no = %s LIMIT 1", $reference ) );
    }

    private static function flash( $type, $message ) {
        set_transient( 'evda_tools_notice_' . get_current_user_id(), array( 'type' => $type, 'message' => $message ), 120 );
    }

    // ---------------------------------------------------------------------
    // Tools screen
    // ---------------------------------------------------------------------

    /** Kept for add-ons that linked to it: the screen is now the Settings > Tools tab. */
    public static function render_page() {
        if ( ! current_user_can( 'evda_manage_settings' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'employee-verification-document-authentication' ) );
        }
        echo '<div class="wrap ev-admin-wrap"><h1>' . esc_html__( 'Tools', 'employee-verification-document-authentication' ) . '</h1>';
        self::render_body();
        echo '</div>';
    }

    /** Backup and restore, shown on Settings > Tools (1.8.0). */
    public static function render_body() {
        if ( ! current_user_can( 'evda_manage_settings' ) ) {
            return;
        }
        $notice = get_transient( 'evda_tools_notice_' . get_current_user_id() );
        if ( $notice ) {
            delete_transient( 'evda_tools_notice_' . get_current_user_id() );
        }
        $empty_site = ( 0 === EVDA_Employee::count( array( 'archived' => 'all' ) ) ) && ( 0 === EVDA_Document::count_all() );
        ?>
        <div class="evda-tools">
            <?php if ( $notice ) : ?>
                <div class="notice notice-<?php echo esc_attr( 'error' === $notice['type'] ? 'error' : 'success' ); ?> is-dismissible"><p><?php echo esc_html( $notice['message'] ); ?></p></div>
            <?php endif; ?>

            <div class="ev-card" style="max-width:760px;margin-bottom:20px;">
                <h2><?php esc_html_e( 'Download a backup', 'employee-verification-document-authentication' ); ?></h2>
                <p><?php esc_html_e( 'One JSON file with all employees, all documents (including the fixed letter content), letter types, templates and settings. Keep it somewhere safe, especially before updating the plugin.', 'employee-verification-document-authentication' ); ?></p>
                <p><a class="button button-primary" href="<?php echo esc_url( self::export_url() ); ?>"><?php esc_html_e( 'Download backup', 'employee-verification-document-authentication' ); ?></a></p>
                <p class="description"><?php esc_html_e( 'The file contains personal data about your employees. Store and share it with care.', 'employee-verification-document-authentication' ); ?></p>
            </div>

            <div class="ev-card" style="max-width:760px;">
                <h2><?php esc_html_e( 'Restore from a backup', 'employee-verification-document-authentication' ); ?></h2>
                <p><?php esc_html_e( 'Adds the employees and documents from a backup file. Anything that already exists here (same Employee ID or verification ID) is skipped and left unchanged, so restoring never overwrites your current records.', 'employee-verification-document-authentication' ); ?></p>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="evda_restore_backup">
                    <?php wp_nonce_field( 'evda_restore_backup' ); ?>
                    <p><input type="file" name="evda_backup_file" accept=".json,.gz,application/json,application/gzip" required></p>
                    <p>
                        <label>
                            <input type="checkbox" name="evda_restore_settings" value="1" <?php checked( $empty_site ); ?>>
                            <?php esc_html_e( 'Also replace settings, letter types and templates with the ones in the backup', 'employee-verification-document-authentication' ); ?>
                        </label>
                        <br><span class="description"><?php esc_html_e( 'Leave unticked to keep your current settings. Ticked by default only on a site with no employees or documents yet.', 'employee-verification-document-authentication' ); ?></span>
                    </p>
                    <p><button type="submit" class="button"><?php esc_html_e( 'Restore', 'employee-verification-document-authentication' ); ?></button></p>
                </form>
                <p class="description"><?php esc_html_e( 'Verification IDs and QR codes from the backup work on this site once restored. Letter links contain a security code tied to the original site, so letters opened from old links on a different site must be reopened from the Documents screen. Choose the logo and signature image again if this is a different site.', 'employee-verification-document-authentication' ); ?></p>
            </div>
            <?php
            /**
             * Fires at the end of Settings > Tools (1.8.5), for example to show the
             * Pro add-on's scheduled backups.
             */
            do_action( 'evda_tools_after' );
            ?>
        </div>
        <?php
    }
}
