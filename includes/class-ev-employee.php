<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class EVDA_Employee {

    public static function get_all( $args = array() ) {
        global $wpdb;
        $t      = esc_sql( EVDA_Database::validate_table( EVDA_Database::employees_table() ) );
        $search = $args['search']  ?? '';
        $limit  = absint( $args['limit']  ?? 20 );
        $offset = absint( $args['offset'] ?? 0 );

        if ( $search ) {
            $like = '%' . $wpdb->esc_like( $search ) . '%';
            return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    "SELECT * FROM `{$t}` WHERE full_name LIKE %s OR employee_id LIKE %s ORDER BY id DESC LIMIT %d OFFSET %d",
                    $like, $like, $limit, $offset
                )
            );
        }

        return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT * FROM `{$t}` ORDER BY id DESC LIMIT %d OFFSET %d",
                $limit, $offset
            )
        );
    }

    public static function count( $search = '' ) {
        global $wpdb;
        $t = esc_sql( EVDA_Database::validate_table( EVDA_Database::employees_table() ) );

        if ( $search ) {
            $like = '%' . $wpdb->esc_like( $search ) . '%';
            return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    "SELECT COUNT(*) FROM `{$t}` WHERE full_name LIKE %s OR employee_id LIKE %s",
                    $like, $like
                )
            );
        }

        return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE 1=%d", 1 ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        );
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

    public static function delete( $id ) {
        global $wpdb;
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
        foreach ( $dates as $f ) {
            if ( array_key_exists($f, $data) ) $clean[$f] = sanitize_text_field($data[$f]) ?: null;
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

    public static function import_csv( $file_path ) {
        if ( ! file_exists( $file_path ) || ! is_file( $file_path ) ) {
            return array( 'success' => 0, 'errors' => 1 );
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        $handle = fopen( $file_path, 'r' );
        if ( ! $handle ) return array( 'success' => 0, 'errors' => 1 );
        $header = null; $ok = 0; $err = 0;
        while ( ( $row = fgetcsv( $handle ) ) !== false ) {
            if ( ! $header ) { $header = array_map( 'trim', $row ); continue; }
            $d = array_combine( $header, array_pad( $row, count( $header ), '' ) );
            if ( ! empty( $d['employee_id'] ) && ! empty( $d['full_name'] ) ) {
                self::insert( $d ) ? $ok++ : $err++;
            } else { $err++; }
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        fclose( $handle );
        return array( 'success' => $ok, 'errors' => $err );
    }
}
