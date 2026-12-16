<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class EVDA_Document {

    public static function generate_verification_id() {
        return strtoupper( bin2hex( random_bytes( 8 ) ) );
    }

    public static function get_by_verification_id( $vid ) {
        global $wpdb;
        $table = esc_sql( EVDA_Database::validate_table( EVDA_Database::documents_table() ) );
        return $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare(
                "SELECT * FROM `{$table}` WHERE verification_id = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                sanitize_text_field( $vid )
            )
        );
    }

    public static function get_by_id( $id ) {
        global $wpdb;
        $table = esc_sql( EVDA_Database::validate_table( EVDA_Database::documents_table() ) );
        return $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare(
                "SELECT * FROM `{$table}` WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                absint( $id )
            )
        );
    }

    /**
     * Returns the ONE document of a given type for an employee, or null.
     * Any status. Kept for backward compatibility.
     */
    public static function get_existing( $employee_id, $type ) {
        global $wpdb;
        $table = esc_sql( EVDA_Database::validate_table( EVDA_Database::documents_table() ) );
        return $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare(
                "SELECT * FROM `{$table}` WHERE employee_id = %s AND document_type = %s ORDER BY created_at DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                sanitize_text_field( $employee_id ),
                sanitize_text_field( $type )
            )
        );
    }

    /**
     * The document of a type that still counts for the "one per employee" rule.
     * Revoked and replaced (superseded) documents are ignored (1.6.0), so a letter
     * can be reissued without deleting the old one.
     */
    public static function get_existing_active( $employee_id, $type ) {
        if ( ! EVDA_Database::schema_ready() ) {
            return self::get_existing( $employee_id, $type );
        }
        global $wpdb;
        $table = esc_sql( EVDA_Database::validate_table( EVDA_Database::documents_table() ) );
        return $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare(
                "SELECT * FROM `{$table}` WHERE employee_id = %s AND document_type = %s AND status NOT IN ('revoked','superseded') AND NOT ( status = 'valid' AND is_valid = 0 ) ORDER BY created_at DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                sanitize_text_field( $employee_id ),
                sanitize_text_field( $type )
            )
        );
    }

    /**
     * Returns both documents (internship + experience) for an employee as associative array.
     * Keys: 'internship', 'experience'. Each value is a row object or null.
     */
    public static function get_both( $employee_id ) {
        $map = self::get_both_for_many( array( $employee_id ) );
        return isset( $map[ $employee_id ] ) ? $map[ $employee_id ] : array( 'internship' => null, 'experience' => null );
    }

    /**
     * The newest internship and experience letter for several employees, in one query.
     * Replaced (superseded) letters are skipped in favour of their replacement.
     *
     * @param array $employee_ids Employee ID strings.
     * @return array employee_id => array( 'internship' => row|null, 'experience' => row|null )
     */
    public static function get_both_for_many( $employee_ids ) {
        $employee_ids = array_values( array_unique( array_filter( array_map( 'strval', (array) $employee_ids ), 'strlen' ) ) );
        $result       = array();
        foreach ( $employee_ids as $id ) {
            $result[ $id ] = array( 'internship' => null, 'experience' => null );
        }
        if ( ! $employee_ids ) {
            return $result;
        }

        global $wpdb;
        $table        = esc_sql( EVDA_Database::validate_table( EVDA_Database::documents_table() ) );
        $placeholders = implode( ',', array_fill( 0, count( $employee_ids ), '%s' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE document_type IN ('internship','experience') AND employee_id IN ({$placeholders}) ORDER BY created_at DESC, id DESC", $employee_ids ) );

        foreach ( (array) $rows as $row ) {
            if ( ! isset( $result[ $row->employee_id ] ) ) {
                continue;
            }
            // Rows arrive newest first. Keep the newest, but prefer a letter that has not been replaced.
            $slot = $result[ $row->employee_id ][ $row->document_type ];
            if ( null === $slot || ( 'superseded' === self::effective_status( $slot ) && 'superseded' !== self::effective_status( $row ) ) ) {
                $result[ $row->employee_id ][ $row->document_type ] = $row;
            }
        }
        return $result;
    }

    public static function get_all( $limit = 20, $offset = 0 ) {
        global $wpdb;
        $table     = esc_sql( EVDA_Database::validate_table( EVDA_Database::documents_table() ) );
        $emp_table = esc_sql( EVDA_Database::validate_table( EVDA_Database::employees_table() ) );
        $join      = esc_sql( EVDA_Database::employee_join_on() ); // Fixed SQL, no user input: see EVDA_Database::employee_join_on().
        return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare(
                "SELECT d.*, e.full_name, e.position, e.department FROM `{$table}` d LEFT JOIN `{$emp_table}` e ON {$join} ORDER BY d.created_at DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $limit, $offset
            )
        );
    }

    /**
     * Filtered, sorted, paged list for the Documents screen (1.6.0).
     *
     * @param array $args search, type, status, date_from, date_to, department, orderby, order, limit, offset.
     * @return array rows, total.
     */
    public static function query_list( $args ) {
        global $wpdb;
        $table     = esc_sql( EVDA_Database::validate_table( EVDA_Database::documents_table() ) );
        $emp_table = esc_sql( EVDA_Database::validate_table( EVDA_Database::employees_table() ) );
        $join      = esc_sql( EVDA_Database::employee_join_on() ); // Fixed SQL, no user input: see EVDA_Database::employee_join_on().

        $search     = trim( (string) ( $args['search'] ?? '' ) );
        $like       = '' === $search ? '' : '%' . $wpdb->esc_like( $search ) . '%';
        $type       = sanitize_key( $args['type'] ?? '' );
        $status     = sanitize_key( $args['status'] ?? '' );
        $date_from  = self::clean_date( $args['date_from'] ?? '' );
        $date_to    = self::clean_date( $args['date_to'] ?? '' );
        $department = (string) ( $args['department'] ?? '' );
        $orderby    = in_array( ( $args['orderby'] ?? '' ), array( 'issue_date', 'employee', 'type', 'status' ), true ) ? $args['orderby'] : 'issue_date';
        $order      = ( 'asc' === strtolower( (string) ( $args['order'] ?? '' ) ) ) ? 'asc' : 'desc';
        $sort       = $orderby . '_' . $order;
        $limit      = max( 1, (int) ( $args['limit'] ?? 20 ) );
        $offset     = max( 0, (int) ( $args['offset'] ?? 0 ) );
        // Department limit of the current user (1.8.4); '' when there is none.
        $scope      = evda_department_sql_param( evda_query_departments( $args ) );

        $filter_args = array(
            $search, $search, $search, $like,
            $type, $type,
            $status, $status, $status, $status, $status,
            $date_from, ( '' === $date_from ? '1000-01-01' : $date_from ),
            $date_to, ( '' === $date_to ? '9999-12-31' : $date_to ),
            $department, $department,
            $scope, EVDA_Employee::SEP, EVDA_Employee::SEP, $scope,
        );

        // One fixed query: every filter is a placeholder that is ignored when empty.
        // Date columns are always compared with a real date (MySQL 8 strict mode
        // rejects comparing a DATE with an empty string even in a skipped branch).
        // The replacements are passed as one array (21 filter values, then 8 sort keys,
        // limit and offset), which the placeholder-count sniff cannot count.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT d.*, e.full_name, e.position, e.department FROM `{$table}` d LEFT JOIN `{$emp_table}` e ON {$join}
             WHERE ( %s = '' OR d.verification_id = %s OR d.reference_no = %s OR e.full_name LIKE %s )
               AND ( %s = '' OR d.document_type = %s )
               AND ( %s = '' OR ( %s = 'valid' AND d.status = 'valid' AND d.is_valid = 1 ) OR ( %s = 'revoked' AND ( d.status = 'revoked' OR ( d.status = 'valid' AND d.is_valid = 0 ) ) ) OR ( %s NOT IN ('valid','revoked') AND d.status = %s ) )
               AND ( %s = '' OR d.issue_date >= %s )
               AND ( %s = '' OR d.issue_date <= %s )
               AND ( %s = '' OR e.department = %s )
               AND ( %s = '' OR LOCATE( CONCAT( %s, e.department, %s ), %s ) > 0 )
             ORDER BY
               CASE WHEN %s = 'issue_date_asc'  THEN d.issue_date END ASC,
               CASE WHEN %s = 'issue_date_desc' THEN d.issue_date END DESC,
               CASE WHEN %s = 'employee_asc'    THEN e.full_name END ASC,
               CASE WHEN %s = 'employee_desc'   THEN e.full_name END DESC,
               CASE WHEN %s = 'type_asc'        THEN d.document_type END ASC,
               CASE WHEN %s = 'type_desc'       THEN d.document_type END DESC,
               CASE WHEN %s = 'status_asc'      THEN d.status END ASC,
               CASE WHEN %s = 'status_desc'     THEN d.status END DESC,
               d.id DESC
             LIMIT %d OFFSET %d",
            array_merge( $filter_args, array( $sort, $sort, $sort, $sort, $sort, $sort, $sort, $sort, $limit, $offset ) )
        ) );
        $error = (string) $wpdb->last_error;

        $total = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM `{$table}` d LEFT JOIN `{$emp_table}` e ON {$join}
             WHERE ( %s = '' OR d.verification_id = %s OR d.reference_no = %s OR e.full_name LIKE %s )
               AND ( %s = '' OR d.document_type = %s )
               AND ( %s = '' OR ( %s = 'valid' AND d.status = 'valid' AND d.is_valid = 1 ) OR ( %s = 'revoked' AND ( d.status = 'revoked' OR ( d.status = 'valid' AND d.is_valid = 0 ) ) ) OR ( %s NOT IN ('valid','revoked') AND d.status = %s ) )
               AND ( %s = '' OR d.issue_date >= %s )
               AND ( %s = '' OR d.issue_date <= %s )
               AND ( %s = '' OR e.department = %s )
               AND ( %s = '' OR LOCATE( CONCAT( %s, e.department, %s ), %s ) > 0 )",
            $filter_args
        ) );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

        return array(
            'rows'  => is_array( $rows ) ? $rows : array(),
            'total' => $total,
            'error' => $error,
        );
    }

    private static function clean_date( $value ) {
        $value = sanitize_text_field( (string) $value );
        return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? $value : '';
    }

    // =========================================================================
    // Status (1.6.0)
    // =========================================================================

    /** Status key => label, including statuses registered by add-ons (1.8.2). */
    public static function statuses() {
        $core = self::core_statuses();
        /**
         * Filters the document statuses (1.8.2). Add-ons can add statuses, for example
         * "pending" for letters waiting for approval. Built-in statuses cannot be
         * removed or renamed, and only "valid" is ever treated as valid.
         *
         * @param array $statuses Status key => label.
         */
        $all = apply_filters( 'evda_document_statuses', $core );
        $out = $core;
        foreach ( is_array( $all ) ? $all : array() as $key => $label ) {
            $key = sanitize_key( $key );
            if ( '' !== $key && ! isset( $out[ $key ] ) ) {
                $out[ $key ] = (string) $label;
            }
        }
        return $out;
    }

    /** The statuses the plugin itself defines, key => label. */
    public static function core_statuses() {
        return array(
            'valid'      => __( 'Valid', 'employee-verification-document-authentication' ),
            'revoked'    => __( 'Revoked', 'employee-verification-document-authentication' ),
            'expired'    => __( 'Expired', 'employee-verification-document-authentication' ),
            'superseded' => __( 'Replaced', 'employee-verification-document-authentication' ),
            'suspended'  => __( 'Suspended', 'employee-verification-document-authentication' ),
        );
    }

    public static function status_label( $status ) {
        $all = self::statuses();
        return isset( $all[ $status ] ) ? $all[ $status ] : ucfirst( (string) $status );
    }

    /**
     * The real status of a document right now.
     *
     * Works for rows created before 1.6.0 (only is_valid set) and for rows whose
     * expiry date has passed but the daily task has not run yet.
     * Unknown statuses (for example "pending" from an add-on) are never "valid".
     *
     * @param object $doc Document row.
     * @return string
     */
    public static function effective_status( $doc ) {
        $status = ( isset( $doc->status ) && '' !== (string) $doc->status ) ? (string) $doc->status : 'valid';
        if ( 'valid' === $status && isset( $doc->is_valid ) && 0 === (int) $doc->is_valid ) {
            $status = 'revoked';
        }
        if ( 'valid' === $status && ! empty( $doc->expires_at ) && $doc->expires_at < current_time( 'Y-m-d' ) ) {
            $status = 'expired';
        }
        if ( ! isset( self::statuses()[ $status ] ) ) {
            $status = 'suspended';
        }
        return $status;
    }

    public static function is_valid_now( $doc ) {
        return 'valid' === self::effective_status( $doc );
    }

    /**
     * Change a document's status. Always writes is_valid as well (1 only for
     * "valid"), so a site that goes back to an older plugin version still sees
     * the right result (rule D5).
     *
     * @param string $vid    Verification ID.
     * @param string $status New status.
     * @param string $reason Reason (stored for revocations).
     * @param array  $extra  Additional columns to write, e.g. superseded_by.
     * @return bool
     */
    public static function set_status( $vid, $status, $reason = '', $extra = array() ) {
        $doc = self::get_by_verification_id( $vid );
        if ( ! $doc || ! isset( self::statuses()[ $status ] ) ) {
            return false;
        }
        $old = self::effective_status( $doc );

        global $wpdb;
        $data = array( 'is_valid' => 'valid' === $status ? 1 : 0 );
        if ( EVDA_Database::schema_ready() ) {
            $data['status']     = $status;
            $data['updated_at'] = current_time( 'mysql' );
            if ( 'revoked' === $status ) {
                $data['revoked_at']    = current_time( 'mysql' );
                $data['revoked_by']    = get_current_user_id();
                $data['revoke_reason'] = sanitize_textarea_field( $reason );
            }
            foreach ( $extra as $col => $val ) {
                if ( in_array( $col, array( 'superseded_by', 'expires_at' ), true ) ) {
                    $data[ $col ] = $val;
                }
            }
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $ok = false !== $wpdb->update( EVDA_Database::documents_table(), $data, array( 'id' => (int) $doc->id ) );
        if ( ! $ok ) {
            return false;
        }

        $fresh   = self::get_by_verification_id( $vid );
        $action  = 'valid' === $status ? 'reactivated' : $status;
        // A letter leaving an add-on status (for example "Awaiting approval") is approved, not reactivated (1.8.2).
        if ( 'valid' === $status && ! isset( self::core_statuses()[ $old ] ) ) {
            $action = 'approved';
        }
        $details = array( 'from' => $old, 'to' => $status );
        if ( '' !== $reason ) {
            $details['reason'] = $reason;
        }
        if ( ! empty( $extra['superseded_by'] ) ) {
            $details['replaced_by'] = $extra['superseded_by'];
        }
        EVDA_Audit_Log::record( $action, 'document', $vid, $details );

        /**
         * Fires after a document's status changes.
         *
         * @param object $document   Document row after the change.
         * @param string $old_status Status before.
         * @param string $new_status Status after.
         * @param string $reason     Reason given, if any.
         */
        do_action( 'evda_document_status_changed', $fresh, $old, $status, $reason );
        return true;
    }

    /** Kept for backward compatibility: revoke without a reason. */
    public static function revoke( $vid, $reason = '' ) {
        return self::set_status( $vid, 'revoked', $reason );
    }

    public static function reactivate( $vid ) {
        return self::set_status( $vid, 'valid' );
    }

    /**
     * Reissue: create a new document of the same type with a fresh verification ID,
     * then mark the old one as replaced and link it to the new one.
     *
     * @return array success, vid, error
     */
    public static function reissue( $vid ) {
        $old = self::get_by_verification_id( $vid );
        if ( ! $old ) {
            return array( 'success' => false, 'vid' => null, 'error' => __( 'Document not found.', 'employee-verification-document-authentication' ) );
        }
        if ( ! EVDA_Employee::get_by_employee_id( $old->employee_id ) ) {
            return array( 'success' => false, 'vid' => null, 'error' => __( 'The employee for this document no longer exists, so it cannot be reissued.', 'employee-verification-document-authentication' ) );
        }
        $result = self::create(
            $old->employee_id,
            $old->document_type,
            array(
                'leaving_date'  => $old->leaving_date,
                'notes'         => $old->notes,
                'skip_one_rule' => true,
                'replaces'      => $old->verification_id,
            )
        );
        if ( ! $result['success'] ) {
            return $result;
        }
        // A new letter that waits for approval (add-on status) replaces the old one only
        // once it becomes valid; until then the old letter stays as it is (1.8.2).
        $new = self::get_by_verification_id( $result['vid'] );
        if ( ! $new || isset( self::core_statuses()[ self::effective_status( $new ) ] ) ) {
            self::set_status( $old->verification_id, 'superseded', '', array( 'superseded_by' => $result['vid'] ) );
        }
        EVDA_Audit_Log::record( 'reissued', 'document', $result['vid'], array( 'replaces' => $old->verification_id ) );
        return $result;
    }

    /**
     * Freeze a letter issued before 1.6.0: its current wording becomes permanent.
     *
     * @return true|string True, or an error message.
     */
    public static function freeze( $vid ) {
        if ( ! EVDA_Database::schema_ready() ) {
            return __( 'Please run the database update first.', 'employee-verification-document-authentication' );
        }
        $doc = self::get_by_verification_id( $vid );
        if ( ! $doc ) {
            return __( 'Document not found.', 'employee-verification-document-authentication' );
        }
        if ( EVDA_Snapshot::is_snapshot( $doc ) ) {
            return __( 'This letter is already fixed.', 'employee-verification-document-authentication' );
        }
        if ( empty( $doc->pdf_path ) ) {
            return __( 'This record was imported without a letter, so there is no content to freeze.', 'employee-verification-document-authentication' );
        }
        $employee = EVDA_Employee::get_by_employee_id( $doc->employee_id );
        if ( ! $employee ) {
            return __( 'The employee for this document no longer exists, so its content cannot be built.', 'employee-verification-document-authentication' );
        }
        if ( ! EVDA_Snapshot::store( $doc, $employee ) ) {
            return __( 'The letter could not be frozen. Please try again.', 'employee-verification-document-authentication' );
        }
        EVDA_Audit_Log::record( 'frozen', 'document', $vid );
        return true;
    }

    /**
     * Unfreeze a letter: it is built again from the current employee record and template
     * each time it is opened. The frozen copy is kept so it can be restored.
     *
     * @param string $vid Verification ID.
     * @return true|string True, or an error message.
     */
    public static function unfreeze( $vid ) {
        if ( ! EVDA_Database::schema_ready() ) {
            return __( 'Please run the database update first.', 'employee-verification-document-authentication' );
        }
        $doc = self::get_by_verification_id( $vid );
        if ( ! $doc ) {
            return __( 'Document not found.', 'employee-verification-document-authentication' );
        }
        if ( ! EVDA_Snapshot::is_snapshot( $doc ) ) {
            return __( 'This letter is not frozen.', 'employee-verification-document-authentication' );
        }
        if ( ! EVDA_Employee::get_by_employee_id( $doc->employee_id ) ) {
            return __( 'The employee for this document no longer exists, so the letter can only be shown from its frozen copy. It cannot be unfrozen.', 'employee-verification-document-authentication' );
        }
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->update( EVDA_Database::documents_table(), array( 'render_mode' => 'live', 'updated_at' => current_time( 'mysql' ) ), array( 'id' => (int) $doc->id ) );
        EVDA_Audit_Log::record( 'unfrozen', 'document', $vid );
        /**
         * Fires after a letter is unfrozen.
         *
         * @param string $vid Verification ID.
         */
        do_action( 'evda_document_unfrozen', $vid );
        return true;
    }

    /**
     * True when an unfrozen letter still has its earlier frozen copy, unchanged.
     *
     * @param object $doc Document row.
     * @return bool
     */
    public static function has_stored_copy( $doc ) {
        return $doc && ! EVDA_Snapshot::is_snapshot( $doc ) && ! empty( $doc->content_snapshot ) && ! empty( $doc->snapshot_hash )
            && hash_equals( (string) $doc->snapshot_hash, hash( 'sha256', (string) $doc->content_snapshot ) );
    }

    /**
     * Freeze an unfrozen letter again using its earlier frozen copy (the wording the
     * employee originally received), not the current data.
     *
     * @param string $vid Verification ID.
     * @return true|string True, or an error message.
     */
    public static function restore_frozen( $vid ) {
        $doc = self::get_by_verification_id( $vid );
        if ( ! $doc ) {
            return __( 'Document not found.', 'employee-verification-document-authentication' );
        }
        if ( ! self::has_stored_copy( $doc ) ) {
            return __( 'There is no earlier fixed copy of this letter to restore.', 'employee-verification-document-authentication' );
        }
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->update( EVDA_Database::documents_table(), array( 'render_mode' => 'snapshot', 'updated_at' => current_time( 'mysql' ) ), array( 'id' => (int) $doc->id ) );
        EVDA_Audit_Log::record( 'frozen_restored', 'document', $vid );
        return true;
    }

    /**
     * Mark documents whose expiry date has passed as expired. Runs daily.
     *
     * @return int Number of documents changed.
     */
    public static function expire_due() {
        if ( ! EVDA_Database::schema_ready() ) {
            return 0;
        }
        global $wpdb;
        $table = esc_sql( EVDA_Database::validate_table( EVDA_Database::documents_table() ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $vids  = $wpdb->get_col( $wpdb->prepare( "SELECT verification_id FROM `{$table}` WHERE status = 'valid' AND is_valid = 1 AND expires_at IS NOT NULL AND expires_at < %s LIMIT 500", current_time( 'Y-m-d' ) ) );
        $count = 0;
        foreach ( (array) $vids as $vid ) {
            if ( self::set_status( $vid, 'expired' ) ) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * Expiry date for a new document of a type, or null when the type has no validity period.
     */
    public static function expiry_for( $type, $issue_date ) {
        $days = EVDA_LetterTypes::validity_days( $type );
        if ( $days <= 0 ) {
            return null;
        }
        return gmdate( 'Y-m-d', strtotime( $issue_date . ' +' . $days . ' days' ) );
    }

    /**
     * Reads a "valid until" value typed by a user.
     *
     * Accepts YYYY-MM-DD (and the other formats the CSV importer understands).
     * "none", "never" and "no" mean no expiry. The date may not be before the issue date.
     *
     * @param string $raw        Value as typed.
     * @param string $issue_date Issue date (YYYY-MM-DD).
     * @param bool   $blank_is_none True: a blank value means no expiry. False: blank means "use the default".
     * @return array { ok: bool, use_default: bool, value: string|null, error: string }
     */
    public static function parse_valid_until( $raw, $issue_date, $blank_is_none = true ) {
        $raw = strtolower( trim( (string) $raw ) );
        if ( '' === $raw ) {
            return array( 'ok' => true, 'use_default' => ! $blank_is_none, 'value' => null, 'error' => '' );
        }
        if ( in_array( $raw, array( 'none', 'never', 'no' ), true ) ) {
            return array( 'ok' => true, 'use_default' => false, 'value' => null, 'error' => '' );
        }
        $date = EVDA_Employee::parse_csv_date( $raw );
        if ( ! $date ) {
            return array(
                'ok'          => false,
                'use_default' => false,
                'value'       => null,
                /* translators: %s: the value typed */
                'error'       => sprintf( __( 'Valid until "%s" is not a valid date. Please use YYYY-MM-DD.', 'employee-verification-document-authentication' ), sanitize_text_field( $raw ) ),
            );
        }
        if ( $date < $issue_date ) {
            return array(
                'ok'          => false,
                'use_default' => false,
                'value'       => null,
                'error'       => __( 'The "valid until" date cannot be before the issue date.', 'employee-verification-document-authentication' ),
            );
        }
        return array( 'ok' => true, 'use_default' => false, 'value' => $date, 'error' => '' );
    }

    /**
     * Changes the expiry date of an issued document.
     *
     * - A future date (or no expiry) on an "expired" document makes it valid again.
     * - A past date on a valid document marks it expired.
     * - Revoked and replaced documents keep their status; only the date is stored.
     *
     * @param string      $vid     Verification ID.
     * @param string|null $expires New date (YYYY-MM-DD) or null for no expiry.
     * @return true|string True, or an error message.
     */
    public static function set_expiry( $vid, $expires ) {
        if ( ! EVDA_Database::schema_ready() ) {
            return __( 'Please run the database update first.', 'employee-verification-document-authentication' );
        }
        $doc = self::get_by_verification_id( $vid );
        if ( ! $doc ) {
            return __( 'Document not found.', 'employee-verification-document-authentication' );
        }
        if ( null !== $expires && $expires < $doc->issue_date ) {
            return __( 'The "valid until" date cannot be before the issue date.', 'employee-verification-document-authentication' );
        }

        global $wpdb;
        $old = $doc->expires_at ? (string) $doc->expires_at : null;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->update(
            EVDA_Database::documents_table(),
            array( 'expires_at' => $expires, 'updated_at' => current_time( 'mysql' ) ),
            array( 'id' => (int) $doc->id )
        );

        $today  = current_time( 'Y-m-d' );
        $status = (string) $doc->status;
        if ( 'expired' === $status && ( null === $expires || $expires >= $today ) ) {
            self::set_status( $vid, 'valid', __( 'Expiry date changed', 'employee-verification-document-authentication' ) );
        } elseif ( 'valid' === $status && 1 === (int) $doc->is_valid && null !== $expires && $expires < $today ) {
            self::set_status( $vid, 'expired' );
        }

        EVDA_Audit_Log::record( 'expiry_changed', 'document', $vid, array( 'from' => $old ? $old : 'none', 'to' => $expires ? $expires : 'none' ) );

        /**
         * Fires after the expiry date of a document is changed.
         *
         * @param string      $vid     Verification ID.
         * @param string|null $old     Previous date or null.
         * @param string|null $expires New date or null.
         */
        do_action( 'evda_document_expiry_changed', $vid, $old, $expires );
        return true;
    }

    /**
     * Create a document. Enforces one per type per employee.
     * Returns array: ['success'=>bool, 'vid'=>string|null, 'error'=>string|null]
     */
    public static function create( $employee_id, $type, $extra = array() ) {
        global $wpdb;

        $type        = sanitize_key( $type );
        $employee_id = sanitize_text_field( $employee_id );

        // Built-in types stay as-is. Other letter slugs are accepted if they exist
        // in the EVDA_LetterTypes registry or if they are a known custom slug.
        // An employee has one current ID card (1.9.0); a lost card is replaced with Reissue.
        $built_in = array( 'internship', 'experience', EVDA_ID_Card::TYPE );

        // --- Enforce one-per-type rule for built-in types and types with allow_multiple=false ---
        $enforce_one = in_array( $type, $built_in, true );
        if ( ! $enforce_one ) {
            $type_def = EVDA_LetterTypes::get_by_slug( $type );
            if ( $type_def && empty( $type_def['allow_multiple'] ) ) {
                $enforce_one = true;
            }
        }

        if ( $enforce_one && empty( $extra['skip_one_rule'] ) ) {
            $existing = self::get_existing_active( $employee_id, $type );
            if ( $existing ) {
                $label = EVDA_LetterTypes::get_label( $type );
                if ( EVDA_ID_Card::is_card( $type ) ) {
                    return array(
                        'success' => false,
                        'vid'     => null,
                        'error'   => __( 'This employee already has an ID card. To replace it (for example a lost card), use "Reissue" in the ID Card column, or revoke the current card first.', 'employee-verification-document-authentication' ),
                    );
                }
                return array(
                    'success' => false,
                    'vid'     => null,
                    /* translators: %s: letter type name */
                    'error'   => sprintf( __( 'This employee already has a current %s. Use "Reissue" on it to replace it, or revoke it first.', 'employee-verification-document-authentication' ), $label ),
                );
            }
        }

        $employee = EVDA_Employee::get_by_employee_id( $employee_id );

        /**
         * Filters the status a new document starts with (1.8.2). Default "valid".
         * An add-on can return a status it registered with "evda_document_statuses",
         * for example "pending" so the letter waits for approval. Any other value is
         * ignored. A document that does not start as valid is not emailed and does
         * not replace the letter it reissues until it becomes valid.
         *
         * @param string $status      Status.
         * @param string $employee_id Employee ID.
         * @param string $type        Letter type slug.
         * @param array  $extra       Arguments given to create().
         */
        $start_status = (string) apply_filters( 'evda_new_document_status', 'valid', $employee_id, $type, $extra );
        if ( 'valid' !== $start_status && ( ! EVDA_Database::schema_ready() || ! isset( self::statuses()[ $start_status ] ) || isset( self::core_statuses()[ $start_status ] ) ) ) {
            $start_status = 'valid';
        }

        $vid  = self::generate_verification_id();
        $data = array(
            'verification_id' => $vid,
            'employee_id'     => $employee_id,
            'document_type'   => $type,
            'issue_date'      => current_time( 'Y-m-d' ),
            'is_valid'        => 'valid' === $start_status ? 1 : 0,
        );
        // An ID card (1.9.0) never has a leaving date, whoever issues it (bulk, API).
        if ( ! empty( $extra['leaving_date'] ) && ! EVDA_ID_Card::is_card( $type ) ) {
            $data['leaving_date'] = sanitize_text_field( $extra['leaving_date'] );
        }
        // Store extra_data (dynamic fields for other letters) as JSON in notes.
        if ( ! empty( $extra['notes'] ) ) {
            $data['notes'] = sanitize_textarea_field( $extra['notes'] );
        }
        if ( EVDA_Database::schema_ready() ) {
            $data['status']       = $start_status;
            // An expiry chosen when issuing wins over the letter type default (null = no expiry).
            $data['expires_at']   = array_key_exists( 'expires_at', $extra ) ? $extra['expires_at'] : self::expiry_for( $type, $data['issue_date'] );
            $data['employee_ref'] = $employee ? (int) $employee->id : null;
            $data['issued_by']    = get_current_user_id();
            $data['updated_at']   = current_time( 'mysql' );
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $result = $wpdb->insert( EVDA_Database::documents_table(), $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( ! $result ) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG && $wpdb->last_error ) {
                error_log( 'EVDA document create: ' . $wpdb->last_error ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
            return array(
                'success' => false,
                'vid'     => null,
                'error'   => __( 'The document could not be saved. Please try again.', 'employee-verification-document-authentication' ),
            );
        }

        $doc_id = $wpdb->insert_id;

        // Reference number (1.7.0), taken before the content is fixed so that a
        // {reference_no} placeholder in the template is filled in.
        $reference = EVDA_Reference::assign( $doc_id, $type, $data['issue_date'] );

        // Generate the letter reference and, from 1.6.0, fix its content (snapshot).
        if ( $employee ) {
            $pdf_path = EVDA_PDF::generate( $employee, $data, $vid );
            if ( $pdf_path ) {
                $wpdb->update( EVDA_Database::documents_table(), array( 'pdf_path' => $pdf_path ), array( 'id' => $doc_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            }
            if ( EVDA_Database::schema_ready() ) {
                EVDA_Snapshot::store( self::get_by_id( $doc_id ), $employee );
            }
        }

        $details = array( 'type' => $type, 'employee' => $employee_id );
        if ( ! empty( $extra['replaces'] ) ) {
            $details['replaces'] = $extra['replaces'];
        }
        EVDA_Audit_Log::record( 'issued', 'document', $vid, $details );

        /**
         * Fires after a document is issued.
         *
         * @param int         $document_id Document row ID.
         * @param object|null $employee    Employee row.
         * @param string      $type        Letter type slug.
         */
        do_action( 'evda_document_issued', $doc_id, $employee, $type );

        return array( 'success' => true, 'vid' => $vid, 'error' => null, 'reference_no' => $reference );
    }

    /**
     * Find a document by its reference number (1.7.0).
     *
     * @param string $reference Reference number.
     * @return object|null
     */
    public static function get_by_reference( $reference ) {
        $reference = trim( sanitize_text_field( (string) $reference ) );
        if ( '' === $reference || ! EVDA_Database::schema_ready() ) {
            return null;
        }
        global $wpdb;
        $table = esc_sql( EVDA_Database::validate_table( EVDA_Database::documents_table() ) );
        return $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare(
                "SELECT * FROM `{$table}` WHERE reference_no = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $reference
            )
        );
    }

    /**
     * Why a document's notification email must not be sent now, or '' (1.8.2).
     *
     * Only documents in a status added by an add-on (for example a letter waiting
     * for approval) are held; letters with the plugin's own statuses are emailed
     * exactly as before.
     *
     * @param object|null $doc Document row.
     * @return string
     */
    public static function email_hold_reason( $doc ) {
        if ( ! $doc ) {
            return '';
        }
        $status = self::effective_status( $doc );
        if ( isset( self::core_statuses()[ $status ] ) ) {
            return '';
        }
        /* translators: %s: status, for example "Awaiting approval" */
        $message = sprintf( __( 'No email was sent because the letter is not valid yet (%s).', 'employee-verification-document-authentication' ), self::status_label( $status ) );
        /**
         * Filters the message shown when a letter is not emailed because of an add-on status.
         *
         * @param string $message Message.
         * @param object $doc     Document row.
         */
        return (string) apply_filters( 'evda_email_hold_message', $message, $doc );
    }

    /** Send the notification email for an existing document again. */
    public static function resend_email( $vid ) {
        $doc = self::get_by_verification_id( $vid );
        if ( ! $doc ) {
            return false;
        }
        if ( '' !== self::email_hold_reason( $doc ) ) {
            return false;
        }
        $employee = EVDA_Employee::get_by_employee_id( $doc->employee_id );
        if ( ! $employee || empty( $employee->email ) ) {
            return false;
        }
        $sent = EVDA_Email::send_letter_notification( $employee, EVDA_PDF::doc_data_from_row( $doc ), $doc->verification_id );
        if ( $sent ) {
            EVDA_Audit_Log::record( 'emailed', 'document', $vid, array( 'to' => $employee->email ) );
        }
        return $sent;
    }

    /** Point every document of an employee at a new Employee ID (used when the ID is changed). */
    public static function change_employee_id( $old_id, $new_id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->update( EVDA_Database::documents_table(), array( 'employee_id' => $new_id ), array( 'employee_id' => $old_id ), array( '%s' ), array( '%s' ) );
    }

    /** Verification IDs of all documents of an employee. */
    public static function vids_for_employee( $employee_id ) {
        global $wpdb;
        $table = esc_sql( EVDA_Database::validate_table( EVDA_Database::documents_table() ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $vids = $wpdb->get_col( $wpdb->prepare( "SELECT verification_id FROM `{$table}` WHERE employee_id = %s", $employee_id ) );
        return is_array( $vids ) ? $vids : array();
    }

    // =========================================================================
    // Counts for the dashboard (1.6.0)
    // =========================================================================

    public static function count_all() {
        // A user limited to some departments counts only their letters (1.8.4).
        if ( null !== evda_user_departments() ) {
            return (int) self::query_list( array( 'limit' => 1 ) )['total'];
        }
        global $wpdb;
        $table = esc_sql( EVDA_Database::validate_table( EVDA_Database::documents_table() ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" );
    }
    public static function count_issued_since( $date ) {
        if ( null !== evda_user_departments() ) {
            return (int) self::query_list( array( 'date_from' => $date, 'limit' => 1 ) )['total'];
        }
        global $wpdb;
        $table = esc_sql( EVDA_Database::validate_table( EVDA_Database::documents_table() ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE issue_date >= %s", $date ) );
    }

    public static function count_expiring_within( $days ) {
        if ( ! EVDA_Database::schema_ready() ) {
            return 0;
        }
        global $wpdb;
        $table = esc_sql( EVDA_Database::validate_table( EVDA_Database::documents_table() ) );
        $today = current_time( 'Y-m-d' );
        $until = gmdate( 'Y-m-d', strtotime( $today . ' +' . (int) $days . ' days' ) );
        $scope = evda_department_sql_param( evda_user_departments() );
        if ( '' !== $scope ) {
            $emp_table = esc_sql( EVDA_Database::validate_table( EVDA_Database::employees_table() ) );
            $join      = esc_sql( EVDA_Database::employee_join_on() ); // Fixed SQL, no user input: see EVDA_Database::employee_join_on().
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` d INNER JOIN `{$emp_table}` e ON {$join} WHERE d.status = 'valid' AND d.is_valid = 1 AND d.expires_at IS NOT NULL AND d.expires_at >= %s AND d.expires_at <= %s AND LOCATE( CONCAT( %s, e.department, %s ), %s ) > 0", $today, $until, EVDA_Employee::SEP, EVDA_Employee::SEP, $scope ) );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE status = 'valid' AND is_valid = 1 AND expires_at IS NOT NULL AND expires_at >= %s AND expires_at <= %s", $today, $until ) );
    }

    /**
     * Whether a document may be deleted (1.9.9): only revoked or replaced documents.
     * Valid, expired, suspended and add-on statuses (for example "pending") are refused,
     * because the letter may be in someone's hands and deleting it makes it "Not found".
     *
     * @param object $doc Document row.
     * @return bool
     */
    public static function can_delete( $doc ) {
        if ( ! $doc ) {
            return false;
        }
        $allowed = in_array( self::effective_status( $doc ), array( 'revoked', 'superseded' ), true );
        /**
         * Filters whether a document may be deleted. Add-ons may only make this stricter.
         *
         * @param bool   $allowed Whether deleting is allowed.
         * @param object $doc     Document row.
         */
        return $allowed && (bool) apply_filters( 'evda_document_can_delete', $allowed, $doc );
    }

    public static function delete( $id ) {
        global $wpdb;
        $table = esc_sql( EVDA_Database::validate_table( EVDA_Database::documents_table() ) );
        // Also delete the file
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        $doc = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare(
                "SELECT pdf_path, verification_id FROM `{$table}` WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                absint( $id )
            )
        );
        if ( $doc && $doc->pdf_path && 0 !== strpos( $doc->pdf_path, 'dynamic:' ) && file_exists( $doc->pdf_path ) ) {
            wp_delete_file( $doc->pdf_path );
        }
        $deleted = $wpdb->delete( EVDA_Database::documents_table(), array( 'id' => absint( $id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( $deleted && $doc ) {
            EVDA_Audit_Log::record( 'deleted', 'document', $doc->verification_id );
        }
        return $deleted;
    }

    public static function get_verification_url( $vid ) {
        // Optional short address /verify/ID/ (1.7.0). The older addresses below keep working.
        if ( EVDA_Shortcodes::pretty_urls_enabled() ) {
            return home_url( user_trailingslashit( EVDA_Shortcodes::pretty_base() . '/' . rawurlencode( (string) $vid ) ) );
        }
        $page_id   = get_option( 'evda_document_verification_page' );
        $permalink = $page_id ? get_permalink( $page_id ) : false;
        if ( $permalink ) {
            return add_query_arg( 'id', $vid, $permalink );
        }
        // No (existing) verification page: the built-in address always works (rule D11).
        return home_url( '/?evda_verify_doc=' . urlencode( $vid ) );
    }
}
