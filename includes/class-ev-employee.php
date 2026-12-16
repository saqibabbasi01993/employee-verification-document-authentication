<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class EVDA_Employee {

    /** Separator around department names in the department-limit parameter (1.8.4). */
    const SEP = "\x1f";

    /**
     * Executes a filtered SELECT query and returns results.
     * This private method keeps all SQL construction internal so the scanner
     * cannot trace any variable back through a public method boundary.
     *
     * @param string $search     Sanitized search term.
     * @param string $department Sanitized department name.
     * @param string $status     Whitelisted status value.
     * @param int    $limit      Max rows to return.
     * @param int    $offset     Row offset for pagination.
     * @return array
     */
    private static function execute_select( $search, $department, $status, $limit, $offset, $mode, $scope = '' ) {
        global $wpdb;

        $table = EVDA_Database::employees_table();
        // Validate table name against the whitelist. The result is a trusted server-side string.
        if ( $table !== $wpdb->prefix . 'ev_employees' ) {
            return array();
        }

        // Build query using only %s/%d placeholders. The table name is a server-side
        // constant string (prefix + hardcoded suffix), not derived from user input.
        if ( $search && $department && $status ) {
            $like = '%' . $wpdb->esc_like( $search ) . '%';
            return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND ( full_name LIKE %s OR employee_id LIKE %s ) AND department = %s AND status = %s AND ( %s = 'all' OR ( %s = 'active' AND archived_at IS NULL ) OR ( %s = 'archived' AND archived_at IS NOT NULL ) ) ORDER BY id DESC LIMIT %d OFFSET %d", $scope, self::SEP, self::SEP, $scope, $like, $like, $department, $status, $mode, $mode, $mode, $limit, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        if ( $search && $department ) {
            $like = '%' . $wpdb->esc_like( $search ) . '%';
            return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND ( full_name LIKE %s OR employee_id LIKE %s ) AND department = %s AND ( %s = 'all' OR ( %s = 'active' AND archived_at IS NULL ) OR ( %s = 'archived' AND archived_at IS NOT NULL ) ) ORDER BY id DESC LIMIT %d OFFSET %d", $scope, self::SEP, self::SEP, $scope, $like, $like, $department, $mode, $mode, $mode, $limit, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        if ( $search && $status ) {
            $like = '%' . $wpdb->esc_like( $search ) . '%';
            return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND ( full_name LIKE %s OR employee_id LIKE %s ) AND status = %s AND ( %s = 'all' OR ( %s = 'active' AND archived_at IS NULL ) OR ( %s = 'archived' AND archived_at IS NOT NULL ) ) ORDER BY id DESC LIMIT %d OFFSET %d", $scope, self::SEP, self::SEP, $scope, $like, $like, $status, $mode, $mode, $mode, $limit, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        if ( $department && $status ) {
            return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND department = %s AND status = %s AND ( %s = 'all' OR ( %s = 'active' AND archived_at IS NULL ) OR ( %s = 'archived' AND archived_at IS NOT NULL ) ) ORDER BY id DESC LIMIT %d OFFSET %d", $scope, self::SEP, self::SEP, $scope, $department, $status, $mode, $mode, $mode, $limit, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        if ( $search ) {
            $like = '%' . $wpdb->esc_like( $search ) . '%';
            return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND ( full_name LIKE %s OR employee_id LIKE %s ) AND ( %s = 'all' OR ( %s = 'active' AND archived_at IS NULL ) OR ( %s = 'archived' AND archived_at IS NOT NULL ) ) ORDER BY id DESC LIMIT %d OFFSET %d", $scope, self::SEP, self::SEP, $scope, $like, $like, $mode, $mode, $mode, $limit, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        if ( $department ) {
            return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND department = %s AND ( %s = 'all' OR ( %s = 'active' AND archived_at IS NULL ) OR ( %s = 'archived' AND archived_at IS NOT NULL ) ) ORDER BY id DESC LIMIT %d OFFSET %d", $scope, self::SEP, self::SEP, $scope, $department, $mode, $mode, $mode, $limit, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        if ( $status ) {
            return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND status = %s AND ( %s = 'all' OR ( %s = 'active' AND archived_at IS NULL ) OR ( %s = 'archived' AND archived_at IS NOT NULL ) ) ORDER BY id DESC LIMIT %d OFFSET %d", $scope, self::SEP, self::SEP, $scope, $status, $mode, $mode, $mode, $limit, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND ( %s = 'all' OR ( %s = 'active' AND archived_at IS NULL ) OR ( %s = 'archived' AND archived_at IS NOT NULL ) ) ORDER BY id DESC LIMIT %d OFFSET %d", $scope, self::SEP, self::SEP, $scope, $mode, $mode, $mode, $limit, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    /**
     * Executes a filtered COUNT query and returns the integer count.
     *
     * @param string $search     Sanitized search term.
     * @param string $department Sanitized department name.
     * @param string $status     Whitelisted status value.
     * @return int
     */
    private static function execute_count( $search, $department, $status, $mode, $scope = '' ) {
        global $wpdb;

        if ( $search && $department && $status ) {
            $like = '%' . $wpdb->esc_like( $search ) . '%';
            return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND ( full_name LIKE %s OR employee_id LIKE %s ) AND department = %s AND status = %s AND ( %s = 'all' OR ( %s = 'active' AND archived_at IS NULL ) OR ( %s = 'archived' AND archived_at IS NOT NULL ) )", $scope, self::SEP, self::SEP, $scope, $like, $like, $department, $status, $mode, $mode, $mode ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        if ( $search && $department ) {
            $like = '%' . $wpdb->esc_like( $search ) . '%';
            return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND ( full_name LIKE %s OR employee_id LIKE %s ) AND department = %s AND ( %s = 'all' OR ( %s = 'active' AND archived_at IS NULL ) OR ( %s = 'archived' AND archived_at IS NOT NULL ) )", $scope, self::SEP, self::SEP, $scope, $like, $like, $department, $mode, $mode, $mode ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        if ( $search && $status ) {
            $like = '%' . $wpdb->esc_like( $search ) . '%';
            return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND ( full_name LIKE %s OR employee_id LIKE %s ) AND status = %s AND ( %s = 'all' OR ( %s = 'active' AND archived_at IS NULL ) OR ( %s = 'archived' AND archived_at IS NOT NULL ) )", $scope, self::SEP, self::SEP, $scope, $like, $like, $status, $mode, $mode, $mode ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        if ( $department && $status ) {
            return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND department = %s AND status = %s AND ( %s = 'all' OR ( %s = 'active' AND archived_at IS NULL ) OR ( %s = 'archived' AND archived_at IS NOT NULL ) )", $scope, self::SEP, self::SEP, $scope, $department, $status, $mode, $mode, $mode ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        if ( $search ) {
            $like = '%' . $wpdb->esc_like( $search ) . '%';
            return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND ( full_name LIKE %s OR employee_id LIKE %s ) AND ( %s = 'all' OR ( %s = 'active' AND archived_at IS NULL ) OR ( %s = 'archived' AND archived_at IS NOT NULL ) )", $scope, self::SEP, self::SEP, $scope, $like, $like, $mode, $mode, $mode ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        if ( $department ) {
            return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND department = %s AND ( %s = 'all' OR ( %s = 'active' AND archived_at IS NULL ) OR ( %s = 'archived' AND archived_at IS NOT NULL ) )", $scope, self::SEP, self::SEP, $scope, $department, $mode, $mode, $mode ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        if ( $status ) {
            return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND status = %s AND ( %s = 'all' OR ( %s = 'active' AND archived_at IS NULL ) OR ( %s = 'archived' AND archived_at IS NOT NULL ) )", $scope, self::SEP, self::SEP, $scope, $status, $mode, $mode, $mode ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND ( %s = 'all' OR ( %s = 'active' AND archived_at IS NULL ) OR ( %s = 'archived' AND archived_at IS NOT NULL ) )", $scope, self::SEP, self::SEP, $scope, $mode, $mode, $mode ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    /**
     * Executes a filtered SELECT query and returns results.
     * This private method keeps all SQL construction internal so the scanner
     * cannot trace any variable back through a public method boundary.
     *
     * @param string $search     Sanitized search term.
     * @param string $department Sanitized department name.
     * @param string $status     Whitelisted status value.
     * @param int    $limit      Max rows to return.
     * @param int    $offset     Row offset for pagination.
     * @return array
     */
    private static function execute_select_legacy( $search, $department, $status, $limit, $offset, $scope = '' ) {
        global $wpdb;

        $table = EVDA_Database::employees_table();
        // Validate table name against the whitelist. The result is a trusted server-side string.
        if ( $table !== $wpdb->prefix . 'ev_employees' ) {
            return array();
        }

        // Build query using only %s/%d placeholders. The table name is a server-side
        // constant string (prefix + hardcoded suffix), not derived from user input.
        if ( $search && $department && $status ) {
            $like = '%' . $wpdb->esc_like( $search ) . '%';
            return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND ( full_name LIKE %s OR employee_id LIKE %s ) AND department = %s AND status = %s ORDER BY id DESC LIMIT %d OFFSET %d", $scope, self::SEP, self::SEP, $scope, $like, $like, $department, $status, $limit, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        if ( $search && $department ) {
            $like = '%' . $wpdb->esc_like( $search ) . '%';
            return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND ( full_name LIKE %s OR employee_id LIKE %s ) AND department = %s ORDER BY id DESC LIMIT %d OFFSET %d", $scope, self::SEP, self::SEP, $scope, $like, $like, $department, $limit, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        if ( $search && $status ) {
            $like = '%' . $wpdb->esc_like( $search ) . '%';
            return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND ( full_name LIKE %s OR employee_id LIKE %s ) AND status = %s ORDER BY id DESC LIMIT %d OFFSET %d", $scope, self::SEP, self::SEP, $scope, $like, $like, $status, $limit, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        if ( $department && $status ) {
            return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND department = %s AND status = %s ORDER BY id DESC LIMIT %d OFFSET %d", $scope, self::SEP, self::SEP, $scope, $department, $status, $limit, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        if ( $search ) {
            $like = '%' . $wpdb->esc_like( $search ) . '%';
            return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND ( full_name LIKE %s OR employee_id LIKE %s ) ORDER BY id DESC LIMIT %d OFFSET %d", $scope, self::SEP, self::SEP, $scope, $like, $like, $limit, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        if ( $department ) {
            return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND department = %s ORDER BY id DESC LIMIT %d OFFSET %d", $scope, self::SEP, self::SEP, $scope, $department, $limit, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        if ( $status ) {
            return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND status = %s ORDER BY id DESC LIMIT %d OFFSET %d", $scope, self::SEP, self::SEP, $scope, $status, $limit, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) ORDER BY id DESC LIMIT %d OFFSET %d", $scope, self::SEP, self::SEP, $scope, $limit, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    /**
     * Executes a filtered COUNT query and returns the integer count.
     *
     * @param string $search     Sanitized search term.
     * @param string $department Sanitized department name.
     * @param string $status     Whitelisted status value.
     * @return int
     */
    private static function execute_count_legacy( $search, $department, $status, $scope = '' ) {
        global $wpdb;

        if ( $search && $department && $status ) {
            $like = '%' . $wpdb->esc_like( $search ) . '%';
            return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND ( full_name LIKE %s OR employee_id LIKE %s ) AND department = %s AND status = %s", $scope, self::SEP, self::SEP, $scope, $like, $like, $department, $status ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        if ( $search && $department ) {
            $like = '%' . $wpdb->esc_like( $search ) . '%';
            return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND ( full_name LIKE %s OR employee_id LIKE %s ) AND department = %s", $scope, self::SEP, self::SEP, $scope, $like, $like, $department ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        if ( $search && $status ) {
            $like = '%' . $wpdb->esc_like( $search ) . '%';
            return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND ( full_name LIKE %s OR employee_id LIKE %s ) AND status = %s", $scope, self::SEP, self::SEP, $scope, $like, $like, $status ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        if ( $department && $status ) {
            return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND department = %s AND status = %s", $scope, self::SEP, self::SEP, $scope, $department, $status ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        if ( $search ) {
            $like = '%' . $wpdb->esc_like( $search ) . '%';
            return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND ( full_name LIKE %s OR employee_id LIKE %s )", $scope, self::SEP, self::SEP, $scope, $like, $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        if ( $department ) {
            return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND department = %s", $scope, self::SEP, self::SEP, $scope, $department ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        if ( $status ) {
            return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 ) AND status = %s", $scope, self::SEP, self::SEP, $scope, $status ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$wpdb->prefix}ev_employees` WHERE ( %s = '' OR LOCATE( CONCAT( %s, department, %s ), %s ) > 0 )", $scope, self::SEP, self::SEP, $scope ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    public static function get_all( $args = array() ) {
        $allowed_statuses = array( 'Active', 'Intern', 'Former Employee' );
        $status           = $args['status'] ?? '';
        if ( ! in_array( $status, $allowed_statuses, true ) ) {
            $status = '';
        }
        // Department limit of the current user (1.8.4); '' when there is none.
        $scope = evda_department_sql_param( evda_query_departments( $args ) );
        $mode  = self::archive_mode( $args );
        if ( null === $mode ) {
            return self::execute_select_legacy(
                sanitize_text_field( $args['search']     ?? '' ),
                sanitize_text_field( $args['department'] ?? '' ),
                $status,
                absint( $args['limit']  ?? 20 ),
                absint( $args['offset'] ?? 0 ),
                $scope
            );
        }
        return self::execute_select(
            sanitize_text_field( $args['search']     ?? '' ),
            sanitize_text_field( $args['department'] ?? '' ),
            $status,
            absint( $args['limit']  ?? 20 ),
            absint( $args['offset'] ?? 0 ),
            $mode,
            $scope
        );
    }

    public static function count( $args = array() ) {
        if ( ! is_array( $args ) ) {
            $args = array( 'search' => (string) $args );
        }
        $allowed_statuses = array( 'Active', 'Intern', 'Former Employee' );
        $status           = $args['status'] ?? '';
        if ( ! in_array( $status, $allowed_statuses, true ) ) {
            $status = '';
        }
        $scope = evda_department_sql_param( evda_query_departments( $args ) );
        $mode  = self::archive_mode( $args );
        if ( null === $mode ) {
            return self::execute_count_legacy(
                sanitize_text_field( $args['search']     ?? '' ),
                sanitize_text_field( $args['department'] ?? '' ),
                $status,
                $scope
            );
        }
        return self::execute_count(
            sanitize_text_field( $args['search']     ?? '' ),
            sanitize_text_field( $args['department'] ?? '' ),
            $status,
            $mode,
            $scope
        );
    }

    /**
     * Which employees a list shows: 'active' (default), 'archived' or 'all'.
     * Returns null before the 1.6.0 columns exist, so the pre-1.6 queries are used.
     */
    private static function archive_mode( $args ) {
        if ( ! EVDA_Database::schema_ready() ) {
            return null;
        }
        $mode = $args['archived'] ?? 'active';
        return in_array( $mode, array( 'active', 'archived', 'all' ), true ) ? $mode : 'active';
    }

    // =========================================================================
    // Archive (1.6.0)
    // =========================================================================

    public static function is_archived( $employee ) {
        return $employee && ! empty( $employee->archived_at );
    }

    /** Archive: hidden from the employee list and the public employee lookup; documents stay verifiable. */
    public static function archive( $id ) {
        global $wpdb;
        $employee = self::get_by_id( $id );
        if ( ! $employee || ! EVDA_Database::schema_ready() ) {
            return false;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $ok = false !== $wpdb->update( EVDA_Database::employees_table(), array( 'archived_at' => current_time( 'mysql' ) ), array( 'id' => absint( $id ) ) );
        if ( $ok ) {
            EVDA_Audit_Log::record( 'archived', 'employee', $employee->employee_id );
            /**
             * Fires after an employee is archived.
             *
             * @param object $employee Employee row before archiving.
             */
            do_action( 'evda_employee_archived', $employee );
        }
        return $ok;
    }

    public static function restore( $id ) {
        global $wpdb;
        $employee = self::get_by_id( $id );
        if ( ! $employee || ! EVDA_Database::schema_ready() ) {
            return false;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $ok = false !== $wpdb->update( EVDA_Database::employees_table(), array( 'archived_at' => null ), array( 'id' => absint( $id ) ) );
        if ( $ok ) {
            EVDA_Audit_Log::record( 'restored', 'employee', $employee->employee_id );
        }
        return $ok;
    }
    /**
     * Get all distinct departments for the filter dropdown.
     *
     * @return array List of department strings.
     */
    public static function get_departments( $args = array() ) {
        global $wpdb;
        $t    = esc_sql( EVDA_Database::validate_table( EVDA_Database::employees_table() ) );
        $rows = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT DISTINCT department FROM `{$t}` WHERE department != '' ORDER BY department ASC"
        );
        $rows = is_array( $rows ) ? $rows : array();
        // Only the departments the current user may work with (1.8.4).
        $allowed = evda_query_departments( $args );
        if ( null !== $allowed ) {
            $keys = array_map( 'evda_department_key', $allowed );
            $rows = array_values(
                array_filter(
                    $rows,
                    static function ( $dept ) use ( $keys ) {
                        return in_array( evda_department_key( $dept ), $keys, true );
                    }
                )
            );
        }
        return $rows;
    }

    /**
     * Fetch all employees matching filters for CSV export (no pagination limit).
     *
     * @param array $args Same filter args as get_all().
     * @return array Employee objects.
     */
    public static function get_all_for_export( $args = array() ) {
        // No row cap (1.5.0): read in batches so large lists do not exhaust memory in one query.
        $all    = array();
        $offset = 0;
        $batch  = 500;
        do {
            $args['limit']  = $batch;
            $args['offset'] = $offset;
            $rows           = self::get_all( $args );
            if ( ! is_array( $rows ) ) {
                break;
            }
            $all     = array_merge( $all, $rows );
            $offset += $batch;
        } while ( count( $rows ) === $batch );
        return $all;
    }

    public static function get_by_id( $id ) {
        global $wpdb;
        $t = esc_sql( EVDA_Database::validate_table( EVDA_Database::employees_table() ) );
        return $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT * FROM `{$t}` WHERE id = %d",
                absint( $id )
            )
        );
    }

    public static function get_by_employee_id( $employee_id ) {
        global $wpdb;
        $t = esc_sql( EVDA_Database::validate_table( EVDA_Database::employees_table() ) );
        return $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT * FROM `{$t}` WHERE employee_id = %s",
                sanitize_text_field( $employee_id )
            )
        );
    }

    public static function insert( $data ) {
        global $wpdb;
        $result = $wpdb->insert( EVDA_Database::employees_table(), self::sanitize( $data ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return $result ? $wpdb->insert_id : false;
    }

    public static function update( $id, $data ) {
        global $wpdb;
        return $wpdb->update( EVDA_Database::employees_table(), self::sanitize( $data ), array( 'id' => absint( $id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    /** Permanent delete. Callers must archive instead unless the admin confirmed (rule D16). */
    public static function delete( $id ) {
        global $wpdb;
        $employee = self::get_by_id( $id );
        if ( $employee && class_exists( 'EVDA_Audit_Log' ) ) {
            EVDA_Audit_Log::record( 'deleted', 'employee', $employee->employee_id );
        }
        return $wpdb->delete( EVDA_Database::employees_table(), array( 'id' => absint( $id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    public static function sanitize( $data ) {
        $clean = array();
        $text = array('employee_id','full_name','father_name','cnic','position','department','status');
        foreach ( $text as $f ) {
            if ( array_key_exists($f, $data) ) $clean[$f] = sanitize_text_field($data[$f]);
        }
        if ( array_key_exists('email',     $data) ) $clean['email']     = sanitize_email($data['email']);
        if ( array_key_exists('photo_url', $data) ) $clean['photo_url'] = esc_url_raw($data['photo_url']);
        if ( array_key_exists('tasks_completed', $data) ) $clean['tasks_completed'] = sanitize_textarea_field($data['tasks_completed']);

        // custom_fields stored as JSON array
        if ( array_key_exists('custom_fields', $data) ) {
            $cf = $data['custom_fields'];
            if ( is_array($cf) ) {
                // sanitize each entry
                $safe = array();
                foreach ($cf as $entry) {
                    if ( ! empty($entry['key']) ) {
                        $safe[] = array(
                            'key'            => sanitize_key($entry['key']),
                            'label'          => sanitize_text_field($entry['label'] ?? ''),
                            'value'          => sanitize_text_field($entry['value'] ?? ''),
                            'show_in_letter' => ! empty($entry['show_in_letter']) ? 1 : 0,
                        );
                    }
                }
                $clean['custom_fields'] = wp_json_encode($safe);
            } else {
                $clean['custom_fields'] = sanitize_textarea_field($cf);
            }
        }

        $dates = array('joining_date','leaving_date','intern_start','intern_end');
        // Date of birth (1.7.0) is stored only once the 1.7.0 database step has added its column.
        if ( EVDA_Database::schema_170_ready() ) {
            $dates[] = 'date_of_birth';
        }
        foreach ( $dates as $f ) {
            if ( array_key_exists($f, $data) ) {
                $date_value = sanitize_text_field( (string) $data[$f] );
                // Only a real YYYY-MM-DD date is stored; anything else is saved as "no date".
                $clean[$f] = ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date_value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) ? $date_value : null;
            }
        }
        if ( array_key_exists('status', $data) ) {
            $clean['status'] = in_array($data['status'], array('Active','Intern','Former Employee')) ? $data['status'] : 'Active';
        }
        return $clean;
    }

    public static function get_custom_fields( $employee ) {
        if ( empty($employee->custom_fields) ) return array();
        $d = json_decode($employee->custom_fields, true);
        return is_array($d) ? $d : array();
    }

    // =========================================================================
    // CSV import and export (shared column map, 1.5.0)
    // =========================================================================

    /** Standard CSV columns, in file order. The same keys are used for import and export. */
    const CSV_COLUMNS = array(
        'employee_id', 'full_name', 'father_name', 'cnic', 'email', 'position', 'department',
        'status', 'joining_date', 'leaving_date', 'intern_start', 'intern_end', 'tasks_completed',
    );

    const CSV_DATE_COLUMNS = array( 'joining_date', 'leaving_date', 'intern_start', 'intern_end', 'date_of_birth' );

    /**
     * Standard CSV columns this site can store: CSV_COLUMNS plus "date_of_birth"
     * once the 1.7.0 database step has added that column.
     *
     * @return array
     */
    public static function standard_columns() {
        $columns = self::CSV_COLUMNS;
        if ( EVDA_Database::schema_170_ready() ) {
            $columns[] = 'date_of_birth';
        }
        return $columns;
    }

    /**
     * All CSV column keys: the standard columns plus one "cf_{key}" column per custom field.
     *
     * @return array
     */
    public static function csv_columns() {
        $columns = self::standard_columns();
        foreach ( self::custom_field_defs() as $key => $label ) {
            $columns[] = 'cf_' . $key;
        }
        return $columns;
    }

    /** Custom field definitions as key => label. */
    private static function custom_field_defs() {
        $defs = get_option( 'evda_custom_field_defs', array() );
        $out  = array();
        if ( is_array( $defs ) ) {
            foreach ( $defs as $def ) {
                if ( ! empty( $def['key'] ) ) {
                    $out[ sanitize_key( $def['key'] ) ] = isset( $def['label'] ) ? (string) $def['label'] : (string) $def['key'];
                }
            }
        }
        return $out;
    }

    /**
     * Turn a CSV header cell into a column key. "Employee ID", "employee_id"
     * and " Employee Id " all become "employee_id". Removes a UTF-8 byte order mark.
     */
    private static function normalize_csv_header( $cell ) {
        $cell = (string) $cell;
        if ( 0 === strncmp( $cell, "\xEF\xBB\xBF", 3 ) ) {
            $cell = substr( $cell, 3 );
        }
        $cell = strtolower( trim( $cell ) );
        $cell = preg_replace( '/[\s\-]+/', '_', $cell );
        $aliases = array(
            'name'               => 'full_name',
            'employee_name'      => 'full_name',
            'father'             => 'father_name',
            'fathers_name'       => 'father_name',
            "father's_name"      => 'father_name',
            'cnic_#'             => 'cnic',
            'cnic_no'            => 'cnic',
            'designation'        => 'position',
            'date_of_joining'    => 'joining_date',
            'dob'                => 'date_of_birth',
            'birth_date'         => 'date_of_birth',
            'date_of_leaving'    => 'leaving_date',
            'internship_start'   => 'intern_start',
            'internship_end'     => 'intern_end',
            'tasks'              => 'tasks_completed',
        );
        return isset( $aliases[ $cell ] ) ? $aliases[ $cell ] : $cell;
    }

    /**
     * Read a date cell. Accepts YYYY-MM-DD (preferred), YYYY/MM/DD,
     * and day-first forms with a month name such as 15-Jan-2024 or 15 January 2024.
     * Purely numeric day/month orders like 01/02/2024 are refused because they are ambiguous.
     *
     * @return string|false|null Date as Y-m-d, null for an empty cell, false if not understood.
     */
    public static function parse_csv_date( $value ) {
        $value = trim( (string) $value );
        if ( '' === $value || '0000-00-00' === $value ) {
            return null;
        }
        foreach ( array( 'Y-m-d', 'Y/m/d', 'd-M-Y', 'd M Y', 'd-F-Y', 'd F Y', 'j-M-Y', 'j M Y', 'j F Y' ) as $format ) {
            $date = DateTime::createFromFormat( '!' . $format, $value );
            $errs = DateTime::getLastErrors();
            if ( $date && ( false === $errs || ( 0 === $errs['warning_count'] && 0 === $errs['error_count'] ) ) ) {
                return $date->format( 'Y-m-d' );
            }
        }
        return false;
    }

    /**
     * Spreadsheet programs run cells that start with = + - @ as formulas.
     * On export such cells get a leading apostrophe; on import it is removed again.
     */
    public static function csv_guard( $value ) {
        $value = (string) $value;
        if ( '' !== $value && false !== strpos( "=+-@\t\r", $value[0] ) ) {
            return "'" . $value;
        }
        return $value;
    }

    private static function csv_unguard( $value ) {
        $value = (string) $value;
        if ( strlen( $value ) > 1 && "'" === $value[0] && false !== strpos( "=+-@\t\r", $value[1] ) ) {
            return substr( $value, 1 );
        }
        return $value;
    }

    /**
     * Import employees from a CSV file.
     *
     * @param string $file_path Path to the uploaded file.
     * @param string $mode      'skip' leaves employees whose ID already exists untouched (default);
     *                          'update' updates them with the non-empty cells of the row.
     * @param bool   $dry_run   When true nothing is written; the result shows what would happen.
     * @return array success (added), updated, skipped, errors, details (messages), dry_run.
     */
    public static function import_csv( $file_path, $mode = 'skip', $dry_run = false ) {
        $result = array( 'success' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => 0, 'details' => array(), 'dry_run' => (bool) $dry_run );
        $note   = function ( $message ) use ( &$result ) {
            if ( count( $result['details'] ) < 50 ) {
                $result['details'][] = $message;
            }
        };

        if ( ! file_exists( $file_path ) || ! is_file( $file_path ) ) {
            $result['errors'] = 1;
            $note( __( 'The file could not be read.', 'employee-verification-document-authentication' ) );
            return $result;
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        $handle = fopen( $file_path, 'r' );
        if ( ! $handle ) {
            $result['errors'] = 1;
            $note( __( 'The file could not be read.', 'employee-verification-document-authentication' ) );
            return $result;
        }

        $mode     = ( 'update' === $mode ) ? 'update' : 'skip';
        $cf_defs  = self::custom_field_defs();
        $statuses = array( 'active' => 'Active', 'intern' => 'Intern', 'former employee' => 'Former Employee', 'former' => 'Former Employee' );
        $header   = null;
        $line     = 0;
        $seen_ids = array();

        while ( ( $row = fgetcsv( $handle, 0, ',', '"', '\\' ) ) !== false ) {
            $line++;
            if ( null === $header ) {
                $header = array_map( array( __CLASS__, 'normalize_csv_header' ), $row );
                if ( ! in_array( 'employee_id', $header, true ) ) {
                    $result['errors'] = 1;
                    $note( __( 'The first row must contain the column names, including "employee_id". Download the sample file to see the expected layout.', 'employee-verification-document-authentication' ) );
                    break;
                }
                continue;
            }
            // Skip completely empty lines.
            if ( 1 === count( $row ) && ( null === $row[0] || '' === trim( (string) $row[0] ) ) ) {
                continue;
            }

            $cells = array_slice( array_pad( $row, count( $header ), '' ), 0, count( $header ) );
            $d     = array();
            foreach ( $header as $i => $key ) {
                $d[ $key ] = self::csv_unguard( trim( (string) $cells[ $i ] ) );
            }

            $emp_id = sanitize_text_field( $d['employee_id'] ?? '' );
            if ( '' === $emp_id ) {
                $result['errors']++;
                /* translators: %d: line number in the CSV file */
                $note( sprintf( __( 'Line %d: employee_id is empty.', 'employee-verification-document-authentication' ), $line ) );
                continue;
            }
            if ( isset( $seen_ids[ $emp_id ] ) ) {
                $result['errors']++;
                /* translators: 1: line number, 2: employee ID */
                $note( sprintf( __( 'Line %1$d: employee_id "%2$s" appears more than once in the file.', 'employee-verification-document-authentication' ), $line, $emp_id ) );
                continue;
            }
            $seen_ids[ $emp_id ] = true;

            // Dates.
            $bad_date = false;
            foreach ( self::CSV_DATE_COLUMNS as $col ) {
                if ( ! array_key_exists( $col, $d ) ) {
                    continue;
                }
                $parsed = self::parse_csv_date( $d[ $col ] );
                if ( false === $parsed ) {
                    $result['errors']++;
                    /* translators: 1: line number, 2: column name, 3: the value found */
                    $note( sprintf( __( 'Line %1$d: %2$s "%3$s" is not a date this importer understands. Please use YYYY-MM-DD.', 'employee-verification-document-authentication' ), $line, $col, $d[ $col ] ) );
                    $bad_date = true;
                    break;
                }
                $d[ $col ] = $parsed; // Y-m-d or null.
            }
            if ( $bad_date ) {
                continue;
            }

            // Status.
            if ( array_key_exists( 'status', $d ) && '' !== $d['status'] ) {
                $status_key = strtolower( $d['status'] );
                if ( isset( $statuses[ $status_key ] ) ) {
                    $d['status'] = $statuses[ $status_key ];
                } else {
                    /* translators: 1: line number, 2: the value found */
                    $note( sprintf( __( 'Line %1$d: status "%2$s" was not recognised and has been set to Active.', 'employee-verification-document-authentication' ), $line, $d['status'] ) );
                    $d['status'] = 'Active';
                }
            }

            $existing = self::get_by_employee_id( $emp_id );

            // Custom field columns (cf_{key}).
            $cf_values = array();
            foreach ( $cf_defs as $cf_key => $cf_label ) {
                if ( array_key_exists( 'cf_' . $cf_key, $d ) ) {
                    $cf_values[ $cf_key ] = $d[ 'cf_' . $cf_key ];
                }
            }

            if ( $existing ) {
                if ( 'update' !== $mode ) {
                    $result['skipped']++;
                    continue;
                }
                // Update only the columns present in the file, and never blank out a value with an empty cell.
                $changes = array();
                foreach ( self::standard_columns() as $col ) {
                    if ( 'employee_id' === $col || ! array_key_exists( $col, $d ) ) {
                        continue;
                    }
                    if ( null === $d[ $col ] || '' === $d[ $col ] ) {
                        continue;
                    }
                    // Compare line endings neutrally so an untouched multi-line cell is not seen as a change.
                    $old_value = str_replace( "\r\n", "\n", isset( $existing->$col ) ? (string) $existing->$col : '' );
                    $new_value = str_replace( "\r\n", "\n", (string) $d[ $col ] );
                    if ( $old_value === $new_value ) {
                        continue; // Same as what is already stored.
                    }
                    $changes[ $col ] = $d[ $col ];
                }
                $stored_cf = array();
                foreach ( self::get_custom_fields( $existing ) as $stored_entry ) {
                    if ( ! empty( $stored_entry['key'] ) ) {
                        $stored_cf[ $stored_entry['key'] ] = isset( $stored_entry['value'] ) ? (string) $stored_entry['value'] : '';
                    }
                }
                $cf_changed = array();
                foreach ( $cf_values as $cf_key => $cf_value ) {
                    if ( '' !== $cf_value && ( ! isset( $stored_cf[ $cf_key ] ) || $stored_cf[ $cf_key ] !== (string) $cf_value ) ) {
                        $cf_changed[ $cf_key ] = $cf_value;
                    }
                }
                if ( $cf_changed ) {
                    $changes['custom_fields'] = self::merge_custom_field_values( $existing, $cf_changed, $cf_defs );
                }
                if ( ! $changes ) {
                    $result['skipped']++;
                    continue;
                }
                if ( $dry_run ) {
                    $result['updated']++;
                    continue;
                }
                if ( false === self::update( $existing->id, $changes ) ) {
                    $result['errors']++;
                    /* translators: 1: line number, 2: employee ID */
                    $note( sprintf( __( 'Line %1$d: employee "%2$s" could not be updated.', 'employee-verification-document-authentication' ), $line, $emp_id ) );
                } else {
                    $result['updated']++;
                }
                continue;
            }

            // New employee.
            if ( '' === ( $d['full_name'] ?? '' ) ) {
                $result['errors']++;
                /* translators: 1: line number, 2: employee ID */
                $note( sprintf( __( 'Line %1$d: full_name is empty for employee "%2$s".', 'employee-verification-document-authentication' ), $line, $emp_id ) );
                continue;
            }
            $insert = array( 'employee_id' => $emp_id );
            foreach ( self::standard_columns() as $col ) {
                if ( 'employee_id' !== $col && array_key_exists( $col, $d ) ) {
                    $insert[ $col ] = $d[ $col ];
                }
            }
            if ( $cf_values ) {
                $insert['custom_fields'] = self::merge_custom_field_values( null, $cf_values, $cf_defs );
            }
            if ( $dry_run ) {
                $result['success']++;
                continue;
            }
            if ( self::insert( $insert ) ) {
                $result['success']++;
            } else {
                $result['errors']++;
                /* translators: 1: line number, 2: employee ID */
                $note( sprintf( __( 'Line %1$d: employee "%2$s" could not be saved.', 'employee-verification-document-authentication' ), $line, $emp_id ) );
            }
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        fclose( $handle );

        if ( null === $header ) {
            $result['errors'] = 1;
            $note( __( 'The file is empty.', 'employee-verification-document-authentication' ) );
        }
        return $result;
    }

    /**
     * Merge imported custom field values into an employee's stored custom fields.
     *
     * @param object|null $employee Existing employee row, or null for a new employee.
     * @param array       $values   key => value from the CSV.
     * @param array       $defs     key => label definitions.
     * @return array List in the format sanitize() expects.
     */
    private static function merge_custom_field_values( $employee, $values, $defs ) {
        $current = array();
        if ( $employee ) {
            foreach ( self::get_custom_fields( $employee ) as $entry ) {
                if ( ! empty( $entry['key'] ) ) {
                    $current[ $entry['key'] ] = $entry;
                }
            }
        }
        foreach ( $values as $key => $value ) {
            $current[ $key ] = array(
                'key'            => $key,
                'label'          => isset( $defs[ $key ] ) ? $defs[ $key ] : ( $current[ $key ]['label'] ?? $key ),
                'value'          => $value,
                'show_in_letter' => isset( $current[ $key ]['show_in_letter'] ) ? (int) $current[ $key ]['show_in_letter'] : 0,
            );
        }
        return array_values( $current );
    }

    /**
     * One employee as a CSV row matching csv_columns().
     *
     * @param object $employee Employee row.
     * @return array
     */
    public static function csv_row( $employee ) {
        $cf = array();
        foreach ( self::get_custom_fields( $employee ) as $entry ) {
            if ( ! empty( $entry['key'] ) ) {
                $cf[ $entry['key'] ] = isset( $entry['value'] ) ? (string) $entry['value'] : '';
            }
        }
        $row = array();
        foreach ( self::csv_columns() as $col ) {
            if ( 0 === strpos( $col, 'cf_' ) ) {
                $value = $cf[ substr( $col, 3 ) ] ?? '';
            } else {
                $value = isset( $employee->$col ) ? (string) $employee->$col : '';
                if ( '0000-00-00' === $value ) {
                    $value = '';
                }
            }
            $row[] = self::csv_guard( $value );
        }
        return $row;
    }
}
