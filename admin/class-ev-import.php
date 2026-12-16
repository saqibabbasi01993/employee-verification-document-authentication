<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Handles importing existing/legacy letters by manual entry.
 * Admins can register a verification ID (or URL) for letters
 * that were already issued outside the plugin so they become verifiable.
 */
class EVDA_Import {

    public static function register_hooks() {
        add_action( 'wp_ajax_evda_import_manual', array( __CLASS__, 'ajax_import_manual' ) );
        add_action( 'wp_ajax_evda_import_manual_csv', array( __CLASS__, 'ajax_import_manual_csv' ) );
    }

    // =========================================================================
    // Admin page
    // =========================================================================
    public static function render_page() {
        global $wpdb;
        $table     = esc_sql( EVDA_Database::validate_table( EVDA_Database::documents_table() ) );
        $emp_table = esc_sql( EVDA_Database::validate_table( EVDA_Database::employees_table() ) );
        $join      = esc_sql( EVDA_Database::employee_join_on() ); // Fixed SQL, no user input: see EVDA_Database::employee_join_on().

        // Fetch manually imported docs. Table names are whitelisted via validate_table() + esc_sql().
        // No user-supplied values in this query, so no prepare() args are needed.
        $manual_docs = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT d.*, e.full_name FROM `{$table}` d LEFT JOIN `{$emp_table}` e ON {$join} WHERE d.is_manual = 1 ORDER BY d.created_at DESC LIMIT 50"
        );
        ?>
        <div class="wrap ev-admin-wrap">
            <h1><?php esc_html_e( 'Import Existing Letters', 'employee-verification-document-authentication' ); ?></h1>
            <p class="evda-import-desc">
                <?php esc_html_e( 'Use this page to register verification IDs for letters that were already issued before this plugin was installed, or letters issued manually (for example Word or PDF letters with their own reference numbers). Once imported, the verification ID or URL becomes verifiable on your Document Verification page.', 'employee-verification-document-authentication' ); ?>
            </p>

            <div class="evda-import-grid">

                <!-- Single import form -->
                <div class="ev-card">
                    <h2 class="evda-import-h2">➕ <?php esc_html_e( 'Add Single Letter Record', 'employee-verification-document-authentication' ); ?></h2>
                    <table class="form-table evda-import-table">
                        <tr>
                            <th><label for="ev-imp-empid"><?php esc_html_e( 'Employee', 'employee-verification-document-authentication' ); ?></label></th>
                            <td>
                                <input type="text" id="ev-imp-empid" class="regular-text" placeholder="<?php esc_attr_e( 'Employee ID (e.g. EMP-001)', 'employee-verification-document-authentication' ); ?>">
                                <p class="description"><?php esc_html_e( 'Employee must exist in the system.', 'employee-verification-document-authentication' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="ev-imp-type"><?php esc_html_e( 'Letter Type', 'employee-verification-document-authentication' ); ?></label></th>
                            <td>
                                <select id="ev-imp-type">
                                    <?php foreach ( self::importable_types() as $evda_type_slug => $evda_type_name ) : ?>
                                        <option value="<?php echo esc_attr( $evda_type_slug ); ?>"><?php echo esc_html( $evda_type_name ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="ev-imp-vid"><?php esc_html_e( 'Verification ID / Number', 'employee-verification-document-authentication' ); ?></label></th>
                            <td>
                                <input type="text" id="ev-imp-vid" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. EXP-2024-001 or leave blank to auto-generate', 'employee-verification-document-authentication' ); ?>">
                                <p class="description"><?php esc_html_e( 'Enter your existing reference number, or leave blank to generate a new one.', 'employee-verification-document-authentication' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="ev-imp-date"><?php esc_html_e( 'Issue Date', 'employee-verification-document-authentication' ); ?></label></th>
                            <td><input type="date" id="ev-imp-date" class="regular-text" value="<?php echo esc_attr( gmdate('Y-m-d') ); ?>"></td>
                        </tr>
                        <tr>
                            <th><label for="ev-imp-leaving"><?php esc_html_e( 'Leaving Date', 'employee-verification-document-authentication' ); ?></label></th>
                            <td>
                                <input type="date" id="ev-imp-leaving" class="regular-text">
                                <p class="description"><?php esc_html_e( 'For experience letters only.', 'employee-verification-document-authentication' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="ev-imp-valid-until"><?php esc_html_e( 'Valid until', 'employee-verification-document-authentication' ); ?></label></th>
                            <td>
                                <input type="text" id="ev-imp-valid-until" class="regular-text" placeholder="<?php esc_attr_e( 'YYYY-MM-DD, none, or blank', 'employee-verification-document-authentication' ); ?>">
                                <p class="description"><?php esc_html_e( 'Optional. Leave blank to use the letter type\'s default validity, or type "none" for a letter that never expires.', 'employee-verification-document-authentication' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="ev-imp-notes"><?php esc_html_e( 'Notes', 'employee-verification-document-authentication' ); ?></label></th>
                            <td>
                                <input type="text" id="ev-imp-notes" class="regular-text" placeholder="<?php esc_attr_e( 'Optional internal note', 'employee-verification-document-authentication' ); ?>">
                            </td>
                        </tr>
                    </table>
                    <div class="evda-import-actions">
                        <button class="button button-primary" id="ev-imp-submit">➕ <?php esc_html_e( 'Import Record', 'employee-verification-document-authentication' ); ?></button>
                        <span id="ev-imp-result" class="evda-import-result"></span>
                    </div>
                </div>

                <!-- Bulk CSV import -->
                <div class="ev-card">
                    <h2 class="evda-import-h2">📋 <?php esc_html_e( 'Bulk Import via CSV', 'employee-verification-document-authentication' ); ?></h2>
                    <p><?php esc_html_e( 'Upload a CSV file to import multiple existing letter records at once.', 'employee-verification-document-authentication' ); ?></p>
                    <p><strong><?php esc_html_e( 'CSV columns:', 'employee-verification-document-authentication' ); ?></strong></p>
                    <code class="evda-import-code">
                        employee_id, document_type, verification_id, issue_date, leaving_date, notes, valid_until
                    </code>
                    <p class="evda-import-note">
                        • <code>document_type</code>: <?php esc_html_e( 'one of', 'employee-verification-document-authentication' ); ?> <code><?php echo esc_html( implode( ', ', array_keys( self::importable_types() ) ) ); ?></code><br>
                        • <code>verification_id</code>: <?php esc_html_e( 'your existing reference (leave blank to auto-generate)', 'employee-verification-document-authentication' ); ?><br>
                        • <code>issue_date</code>: <?php esc_html_e( 'format YYYY-MM-DD', 'employee-verification-document-authentication' ); ?><br>
                        • <code>leaving_date</code>: <?php esc_html_e( 'for experience letters (YYYY-MM-DD or blank)', 'employee-verification-document-authentication' ); ?><br>
                        • <code>valid_until</code>: <?php esc_html_e( 'optional. YYYY-MM-DD, "none" for no expiry, or blank (or no column) for the letter type\'s default validity', 'employee-verification-document-authentication' ); ?>
                    </p>
                    <input type="file" id="ev-imp-csv" accept=".csv" class="evda-import-file">
                    <button class="button button-primary" id="ev-imp-csv-btn">📤 <?php esc_html_e( 'Upload & Import', 'employee-verification-document-authentication' ); ?></button>
                    <span id="ev-imp-csv-result" class="evda-import-csv-result"></span>

                    <hr class="evda-import-hr">
                    <p><a href="<?php echo esc_url( self::csv_template_url() ); ?>" class="button">⬇ <?php esc_html_e( 'Download CSV Template', 'employee-verification-document-authentication' ); ?></a></p>
                </div>
            </div>

            <!-- Imported records table -->
            <h2 class="evda-import-records-h2">📄 <?php esc_html_e( 'Manually Imported Records', 'employee-verification-document-authentication' ); ?></h2>
            <?php if ( empty( $manual_docs ) ) : ?>
                <p class="evda-import-none"><?php esc_html_e( 'No manually imported records yet.', 'employee-verification-document-authentication' ); ?></p>
            <?php else : ?>
                <table class="widefat ev-table-list">
                    <thead>
                        <tr>
                            <th><?php esc_html_e( 'Verification ID', 'employee-verification-document-authentication' ); ?></th><th><?php esc_html_e( 'Employee', 'employee-verification-document-authentication' ); ?></th><th><?php esc_html_e( 'Type', 'employee-verification-document-authentication' ); ?></th>
                            <th><?php esc_html_e( 'Issue Date', 'employee-verification-document-authentication' ); ?></th><th><?php esc_html_e( 'Notes', 'employee-verification-document-authentication' ); ?></th><th><?php esc_html_e( 'Status', 'employee-verification-document-authentication' ); ?></th><th><?php esc_html_e( 'Actions', 'employee-verification-document-authentication' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ( $manual_docs as $doc ) :
                        $verify_url = EVDA_Document::get_verification_url( $doc->verification_id );
                    ?>
                        <tr>
                            <td><code><?php echo esc_html($doc->verification_id); ?></code></td>
                            <td><?php echo esc_html($doc->full_name ?? $doc->employee_id); ?></td>
                            <td><?php echo esc_html( EVDA_LetterTypes::get_label( $doc->document_type ) ); ?></td>
                            <td><?php echo esc_html( wp_date( 'd M Y', strtotime( $doc->issue_date . ' 00:00:00 UTC' ), new DateTimeZone( 'UTC' ) ) ); ?></td>
                            <td class="evda-import-notes-td"><?php echo esc_html($doc->notes ?? ''); ?></td>
                            <?php $evda_st = EVDA_Document::effective_status( $doc ); ?>
                            <td><span class="ev-status <?php echo esc_attr( 'valid' === $evda_st ? 'ev-status-active' : 'ev-status-invalid' ); ?>"><?php echo esc_html( EVDA_Document::status_label( $evda_st ) ); ?></span></td>
                            <td class="ev-actions">
                                <a href="<?php echo esc_url($verify_url); ?>" target="_blank" class="button button-small">🔗 <?php esc_html_e( 'Verify', 'employee-verification-document-authentication' ); ?></a>
                                <?php if ( 'valid' === $evda_st && current_user_can( 'evda_revoke_documents' ) ) : ?>
                                    <button class="button button-small ev-revoke-doc" data-vid="<?php echo esc_attr($doc->verification_id); ?>"><?php esc_html_e( 'Revoke', 'employee-verification-document-authentication' ); ?></button>
                                <?php endif; ?>
                                <?php if ( EVDA_Document::can_delete( $doc ) && current_user_can( 'evda_revoke_documents' ) ) : // 1.9.9: revoke first, then delete with typed confirmation. ?>
                                    <button type="button" class="button button-small button-link-delete ev-delete-doc" data-id="<?php echo absint( $doc->id ); ?>" data-vid="<?php echo esc_attr( $doc->verification_id ); ?>" data-label="<?php esc_attr_e( 'this imported record', 'employee-verification-document-authentication' ); ?>" aria-label="<?php esc_attr_e( 'Delete', 'employee-verification-document-authentication' ); ?>">🗑</button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }

    // =========================================================================
    // Shared helpers
    // =========================================================================

    /**
     * Letter types a record can be imported as: the two built-in letters plus
     * every letter type defined under Settings > Other Letters.
     *
     * @return array slug => name
     */
    public static function importable_types() {
        $types = array(
            'experience' => EVDA_LetterTypes::get_label( 'experience' ),
            'internship' => EVDA_LetterTypes::get_label( 'internship' ),
        );
        foreach ( EVDA_LetterTypes::get_all() as $type ) {
            if ( ! empty( $type['slug'] ) ) {
                $types[ $type['slug'] ] = ! empty( $type['name'] ) ? $type['name'] : $type['slug'];
            }
        }
        return $types;
    }

    /**
     * Validate and store one imported letter record.
     *
     * @param array $row employee_id, document_type, verification_id, issue_date, leaving_date, notes, valid_until.
     * @return array|string Array with verification_id and employee on success, or an error message.
     */
    private static function import_record( $row ) {
        global $wpdb;

        $employee_id = sanitize_text_field( $row['employee_id'] ?? '' );
        $type        = sanitize_key( $row['document_type'] ?? '' );
        $vid         = sanitize_text_field( $row['verification_id'] ?? '' );
        $notes       = sanitize_text_field( $row['notes'] ?? '' );

        if ( '' === $employee_id ) {
            return __( 'Employee ID is required.', 'employee-verification-document-authentication' );
        }
        $employee = EVDA_Employee::get_by_employee_id( $employee_id );
        if ( ! $employee ) {
            /* translators: %s: employee ID */
            return sprintf( __( 'No employee found with ID "%s". Add the employee first.', 'employee-verification-document-authentication' ), $employee_id );
        }

        if ( '' === $type ) {
            $type = 'experience';
        }
        $types = self::importable_types();
        if ( ! isset( $types[ $type ] ) ) {
            /* translators: %s: document type from the file */
            return sprintf( __( 'Unknown document type "%s".', 'employee-verification-document-authentication' ), $type );
        }

        $issue_date = EVDA_Employee::parse_csv_date( $row['issue_date'] ?? '' );
        if ( false === $issue_date ) {
            /* translators: %s: the value found */
            return sprintf( __( 'Issue date "%s" is not a valid date. Please use YYYY-MM-DD.', 'employee-verification-document-authentication' ), sanitize_text_field( $row['issue_date'] ) );
        }
        if ( null === $issue_date ) {
            $issue_date = current_time( 'Y-m-d' );
        }
        $leaving = EVDA_Employee::parse_csv_date( $row['leaving_date'] ?? '' );
        if ( false === $leaving ) {
            /* translators: %s: the value found */
            return sprintf( __( 'Leaving date "%s" is not a valid date. Please use YYYY-MM-DD.', 'employee-verification-document-authentication' ), sanitize_text_field( $row['leaving_date'] ) );
        }

        // Valid until: a date, "none" for no expiry, or blank for the letter type default.
        $valid_until = EVDA_Document::parse_valid_until( $row['valid_until'] ?? '', $issue_date, false );
        if ( ! $valid_until['ok'] ) {
            return $valid_until['error'];
        }
        $expires_at = $valid_until['use_default'] ? EVDA_Document::expiry_for( $type, $issue_date ) : $valid_until['value'];

        // One-per-employee rule: the built-in letters, and any type not set to allow several.
        $type_def       = EVDA_LetterTypes::get_by_slug( $type );
        $allow_multiple = $type_def ? ! empty( $type_def['allow_multiple'] ) : false;
        if ( ! $allow_multiple && EVDA_Document::get_existing_active( $employee_id, $type ) ) {
            /* translators: 1: letter type name, 2: employee name */
            return sprintf( __( '%2$s already has a record of this type (%1$s).', 'employee-verification-document-authentication' ), $types[ $type ], $employee->full_name );
        }

        if ( '' === $vid ) {
            $vid = strtoupper( bin2hex( random_bytes( 8 ) ) );
        } else {
            if ( strlen( $vid ) > 64 ) {
                return __( 'The verification ID is too long (64 characters at most).', 'employee-verification-document-authentication' );
            }
            if ( EVDA_Document::get_by_verification_id( $vid ) ) {
                /* translators: %s: verification ID */
                return sprintf( __( 'Verification ID "%s" is already in use.', 'employee-verification-document-authentication' ), $vid );
            }
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $result = $wpdb->insert(
            EVDA_Database::documents_table(),
            array(
                'verification_id' => $vid,
                'employee_id'     => $employee->employee_id,
                'document_type'   => $type,
                'issue_date'      => $issue_date,
                'leaving_date'    => $leaving,
                'pdf_path'        => null, // No generated letter for records created outside the plugin.
                'is_valid'        => 1,
                'is_manual'       => 1,
                'notes'           => $notes,
            ) + ( EVDA_Database::schema_ready() ? array(
                'status'       => 'valid',
                'expires_at'   => $expires_at,
                'employee_ref' => (int) $employee->id,
                'issued_by'    => get_current_user_id(),
                'updated_at'   => current_time( 'mysql' ),
            ) : array() )
        );

        if ( ! $result ) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG && $wpdb->last_error ) {
                error_log( 'EVDA manual import: ' . $wpdb->last_error ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
            return __( 'The record could not be saved. Please check the values and try again.', 'employee-verification-document-authentication' );
        }

        $doc_id = (int) $wpdb->insert_id;
        EVDA_Audit_Log::record( 'imported', 'document', $vid, array( 'type' => $type, 'employee' => $employee->employee_id ) );
        /** This action is documented in includes/class-ev-document.php */
        do_action( 'evda_document_issued', $doc_id, $employee, $type );

        return array( 'verification_id' => $vid, 'employee' => $employee );
    }

    // =========================================================================
    // AJAX: single record import
    // =========================================================================
    public static function ajax_import_manual() {
        check_ajax_referer( 'evda_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'evda_issue_documents' ) ) wp_send_json_error( __( 'Unauthorized.', 'employee-verification-document-authentication' ) );

        $result = self::import_record( array(
            'employee_id'     => sanitize_text_field( wp_unslash( $_POST['employee_id'] ?? '' ) ),
            'document_type'   => sanitize_key( wp_unslash( $_POST['doc_type'] ?? 'experience' ) ),
            'verification_id' => sanitize_text_field( wp_unslash( $_POST['verification_id'] ?? '' ) ),
            'issue_date'      => sanitize_text_field( wp_unslash( $_POST['issue_date'] ?? '' ) ),
            'leaving_date'    => sanitize_text_field( wp_unslash( $_POST['leaving_date'] ?? '' ) ),
            'notes'           => sanitize_text_field( wp_unslash( $_POST['notes'] ?? '' ) ),
            'valid_until'     => sanitize_text_field( wp_unslash( $_POST['valid_until'] ?? '' ) ),
        ) );

        if ( ! is_array( $result ) ) {
            wp_send_json_error( $result );
        }

        $vid = $result['verification_id'];
        wp_send_json_success( array(
            'verification_id' => $vid,
            'verify_url'      => EVDA_Document::get_verification_url( $vid ),
            'employee_name'   => $result['employee']->full_name,
            /* translators: 1: employee name, 2: verification ID */
            'message'         => sprintf( __( 'Record imported for %1$s. Verification ID: %2$s', 'employee-verification-document-authentication' ), $result['employee']->full_name, $vid ),
        ) );
    }

    // =========================================================================
    // AJAX: bulk CSV import
    // =========================================================================
    public static function ajax_import_manual_csv() {
        check_ajax_referer( 'evda_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'evda_issue_documents' ) ) wp_send_json_error( __( 'Unauthorized.', 'employee-verification-document-authentication' ) );

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash
        if ( ! isset( $_FILES['csv_file']['tmp_name'] ) || ! is_uploaded_file( $_FILES['csv_file']['tmp_name'] ) ) {
            wp_send_json_error( __( 'No file was uploaded.', 'employee-verification-document-authentication' ) );
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash
        $file   = sanitize_text_field( wp_unslash( $_FILES['csv_file']['tmp_name'] ) );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        $handle = fopen( $file, 'r' );
        if ( ! $handle ) {
            wp_send_json_error( __( 'The file could not be read.', 'employee-verification-document-authentication' ) );
        }

        $header     = null;
        $success    = 0;
        $errors     = 0;
        $error_msgs = array();
        $line       = 0;

        while ( ( $row = fgetcsv( $handle, 0, ',', '"', '\\' ) ) !== false ) {
            $line++;
            if ( null === $header ) {
                $header = array();
                foreach ( $row as $cell ) {
                    $cell = (string) $cell;
                    if ( 0 === strncmp( $cell, "\xEF\xBB\xBF", 3 ) ) {
                        $cell = substr( $cell, 3 ); // Byte order mark added by Excel.
                    }
                    $header[] = preg_replace( '/[\s\-]+/', '_', strtolower( trim( $cell ) ) );
                }
                if ( ! in_array( 'employee_id', $header, true ) ) {
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
                    fclose( $handle );
                    wp_send_json_error( __( 'The first row must contain the column names, including "employee_id". Download the CSV template to see the expected layout.', 'employee-verification-document-authentication' ) );
                }
                continue;
            }
            if ( 1 === count( $row ) && ( null === $row[0] || '' === trim( (string) $row[0] ) ) ) {
                continue; // Empty line.
            }

            $cells = array_slice( array_pad( $row, count( $header ), '' ), 0, count( $header ) );
            $data  = array();
            foreach ( $header as $i => $key ) {
                $data[ $key ] = trim( (string) $cells[ $i ] );
            }

            $result = self::import_record( $data );
            if ( is_array( $result ) ) {
                $success++;
            } else {
                $errors++;
                if ( count( $error_msgs ) < 50 ) {
                    /* translators: 1: line number in the file, 2: error message */
                    $error_msgs[] = sprintf( __( 'Line %1$d: %2$s', 'employee-verification-document-authentication' ), $line, $result );
                }
            }
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        fclose( $handle );
        wp_send_json_success( array( 'success' => $success, 'errors' => $errors, 'details' => $error_msgs ) );
    }

    // =========================================================================
    // CSV template download
    // =========================================================================
    public static function csv_template_url() {
        return add_query_arg( array( 'action' => 'evda_dl_import_template', 'nonce' => wp_create_nonce('evda_admin_nonce') ), admin_url('admin-ajax.php') );
    }
}
