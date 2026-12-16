<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Privacy tools (1.7.0).
 *
 * - Personal data exporter (Tools > Export Personal Data): the employee record and
 *   issued letters of every employee whose email address matches the request.
 * - Personal data eraser (Tools > Erase Personal Data). By default nothing is
 *   deleted: employment records and issued letters are usually records an employer
 *   must keep, and deleting them would make printed letters fail verification. The
 *   administrator can choose "anonymise" in Settings > Privacy, which removes the
 *   details letters do not depend on (email, photo, father's name, ID number, date
 *   of birth, custom field values) and archives the employee.
 * - Suggested text for the site's privacy policy (Settings > Privacy in WordPress).
 * - How long public verification attempts are logged.
 */
class EVDA_Privacy {

    const EXPORTER = 'employee-verification-document-authentication';

    public static function register_hooks() {
        add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
        add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
        add_action( 'admin_init', array( __CLASS__, 'add_policy_text' ) );
    }

    // ---------------------------------------------------------------------
    // Settings
    // ---------------------------------------------------------------------

    /** "retain" (default: keep everything, report it) or "anonymise". */
    public static function erase_mode() {
        return 'anonymise' === get_option( 'evda_privacy_erase_mode', 'retain' ) ? 'anonymise' : 'retain';
    }

    /** Longest verification log retention the free plugin offers (follows the "evda_log_retention_days" filter). */
    public static function max_verification_log_days() {
        $max = EVDA_Audit_Log::retention_days();
        return $max > 0 ? $max : 3650;
    }

    /**
     * Days public verification attempts are kept. Defaults to the general log
     * retention (90 days), as before 1.7.0.
     *
     * @return int 0 keeps them forever (only possible when the filter allows it).
     */
    public static function verification_log_days() {
        $general = EVDA_Audit_Log::retention_days();
        $saved   = get_option( 'evda_verification_log_days', false );
        if ( false === $saved || '' === $saved ) {
            return $general;
        }
        return max( 1, min( self::max_verification_log_days(), absint( $saved ) ) );
    }

    // ---------------------------------------------------------------------
    // Exporter
    // ---------------------------------------------------------------------

    public static function register_exporter( $exporters ) {
        $exporters[ self::EXPORTER ] = array(
            'exporter_friendly_name' => __( 'Employee records (Employee Verification)', 'employee-verification-document-authentication' ),
            'callback'               => array( __CLASS__, 'export' ),
        );
        return $exporters;
    }

    /** Employees whose email address matches, archived ones included. */
    private static function employees_by_email( $email ) {
        $email = sanitize_email( (string) $email );
        if ( '' === $email ) {
            return array();
        }
        global $wpdb;
        $table = esc_sql( EVDA_Database::validate_table( EVDA_Database::employees_table() ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE email = %s ORDER BY id ASC LIMIT 50", $email ) );
        return is_array( $rows ) ? $rows : array();
    }

    /** All documents of an employee. */
    private static function documents_of( $employee_id ) {
        global $wpdb;
        $table = esc_sql( EVDA_Database::validate_table( EVDA_Database::documents_table() ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE employee_id = %s ORDER BY id ASC LIMIT 1000", $employee_id ) );
        return is_array( $rows ) ? $rows : array();
    }

    /**
     * Personal data exporter callback.
     *
     * @param string $email Email address of the request.
     * @param int    $page  Page (all data fits on page 1).
     * @return array
     */
    public static function export( $email, $page = 1 ) {
        $items = array();
        if ( (int) $page > 1 ) {
            return array( 'data' => $items, 'done' => true );
        }
        foreach ( self::employees_by_email( $email ) as $employee ) {
            $fields = array(
                __( 'Employee ID', 'employee-verification-document-authentication' )       => $employee->employee_id,
                __( 'Full name', 'employee-verification-document-authentication' )         => $employee->full_name,
                __( 'Father name', 'employee-verification-document-authentication' )       => $employee->father_name ?? '',
                evda_national_id_label()                                                    => $employee->cnic ?? '',
                __( 'Email', 'employee-verification-document-authentication' )             => $employee->email ?? '',
                __( 'Date of birth', 'employee-verification-document-authentication' )     => $employee->date_of_birth ?? '',
                __( 'Position', 'employee-verification-document-authentication' )          => $employee->position,
                __( 'Department', 'employee-verification-document-authentication' )        => $employee->department,
                __( 'Status', 'employee-verification-document-authentication' )            => $employee->status,
                __( 'Joining date', 'employee-verification-document-authentication' )      => $employee->joining_date ?? '',
                __( 'Leaving date', 'employee-verification-document-authentication' )      => $employee->leaving_date ?? '',
                __( 'Internship start', 'employee-verification-document-authentication' )  => $employee->intern_start ?? '',
                __( 'Internship end', 'employee-verification-document-authentication' )    => $employee->intern_end ?? '',
                __( 'Tasks completed', 'employee-verification-document-authentication' )   => $employee->tasks_completed ?? '',
                __( 'Photo', 'employee-verification-document-authentication' )             => $employee->photo_url ?? '',
            );
            foreach ( EVDA_Employee::get_custom_fields( $employee ) as $cf ) {
                if ( ! empty( $cf['label'] ) ) {
                    $fields[ (string) $cf['label'] ] = (string) ( $cf['value'] ?? '' );
                }
            }
            $data = array();
            foreach ( $fields as $name => $value ) {
                if ( '' !== (string) $value && '0000-00-00' !== (string) $value ) {
                    $data[] = array( 'name' => $name, 'value' => (string) $value );
                }
            }
            $items[] = array(
                'group_id'    => 'evda-employee',
                'group_label' => __( 'Employee record', 'employee-verification-document-authentication' ),
                'item_id'     => 'evda-employee-' . (int) $employee->id,
                'data'        => $data,
            );

            foreach ( self::documents_of( $employee->employee_id ) as $doc ) {
                $doc_data = array(
                    array( 'name' => __( 'Verification ID', 'employee-verification-document-authentication' ), 'value' => $doc->verification_id ),
                    array( 'name' => __( 'Letter type', 'employee-verification-document-authentication' ), 'value' => EVDA_LetterTypes::get_label( $doc->document_type ) ),
                    array( 'name' => __( 'Issue date', 'employee-verification-document-authentication' ), 'value' => (string) $doc->issue_date ),
                    array( 'name' => __( 'Status', 'employee-verification-document-authentication' ), 'value' => EVDA_Document::status_label( EVDA_Document::effective_status( $doc ) ) ),
                    array( 'name' => __( 'Verification page', 'employee-verification-document-authentication' ), 'value' => EVDA_Document::get_verification_url( $doc->verification_id ) ),
                );
                if ( ! empty( $doc->reference_no ) ) {
                    $doc_data[] = array( 'name' => __( 'Reference number', 'employee-verification-document-authentication' ), 'value' => (string) $doc->reference_no );
                }
                if ( ! empty( $doc->expires_at ) ) {
                    $doc_data[] = array( 'name' => __( 'Valid until', 'employee-verification-document-authentication' ), 'value' => (string) $doc->expires_at );
                }
                $items[] = array(
                    'group_id'    => 'evda-documents',
                    'group_label' => __( 'Issued letters', 'employee-verification-document-authentication' ),
                    'item_id'     => 'evda-document-' . (int) $doc->id,
                    'data'        => $doc_data,
                );
            }
        }
        return array( 'data' => $items, 'done' => true );
    }

    // ---------------------------------------------------------------------
    // Eraser
    // ---------------------------------------------------------------------

    public static function register_eraser( $erasers ) {
        $erasers[ self::EXPORTER ] = array(
            'eraser_friendly_name' => __( 'Employee records (Employee Verification)', 'employee-verification-document-authentication' ),
            'callback'             => array( __CLASS__, 'erase' ),
        );
        return $erasers;
    }

    /**
     * Personal data eraser callback.
     *
     * @param string $email Email address of the request.
     * @param int    $page  Page (everything is handled on page 1).
     * @return array
     */
    public static function erase( $email, $page = 1 ) {
        $result = array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true );
        if ( (int) $page > 1 ) {
            return $result;
        }
        $employees = self::employees_by_email( $email );
        if ( ! $employees ) {
            return $result;
        }
        $mode = self::erase_mode();
        foreach ( $employees as $employee ) {
            if ( 'retain' === $mode ) {
                $result['items_retained'] = true;
                $result['messages'][]     = sprintf(
                    /* translators: %s: employee ID */
                    __( 'Employee record %s and its issued letters were kept. They are employment records that letters are verified against. To remove some personal details automatically, choose "Anonymise" under Employee Verify > Settings > Advanced; to delete the record, use the Employees screen.', 'employee-verification-document-authentication' ),
                    $employee->employee_id
                );
                continue;
            }

            $custom = array();
            foreach ( EVDA_Employee::get_custom_fields( $employee ) as $cf ) {
                $cf['value']          = '';
                $cf['show_in_letter'] = 0;
                $custom[]             = $cf;
            }
            $changes = array(
                'email'         => '',
                'photo_url'     => '',
                'father_name'   => '',
                'cnic'          => '',
                'custom_fields' => $custom,
            );
            if ( EVDA_Database::schema_170_ready() ) {
                $changes['date_of_birth'] = '';
            }
            EVDA_Employee::update( $employee->id, $changes );
            if ( EVDA_Database::schema_ready() && empty( $employee->archived_at ) ) {
                EVDA_Employee::archive( $employee->id );
            }
            EVDA_Audit_Log::record( 'privacy_erased', 'employee', $employee->employee_id );

            $result['items_removed']  = true;
            $result['items_retained'] = true;
            $result['messages'][]     = sprintf(
                /* translators: %s: employee ID */
                __( 'Employee record %s: email, photo, father name, ID number, date of birth and custom field values were removed and the employee was archived. The name, employment details and issued letters were kept so that letters can still be verified.', 'employee-verification-document-authentication' ),
                $employee->employee_id
            );
        }
        return $result;
    }

    // ---------------------------------------------------------------------
    // Privacy policy text
    // ---------------------------------------------------------------------

    public static function add_policy_text() {
        if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
            return;
        }
        $days = self::verification_log_days();
        $text = '<p class="privacy-policy-tutorial">' . esc_html__( 'Suggested text for organisations that use Employee Verification & Document Authentication. Adjust it to what you actually do.', 'employee-verification-document-authentication' ) . '</p>'
            . '<h2>' . esc_html__( 'Employee records and letter verification', 'employee-verification-document-authentication' ) . '</h2>'
            . '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'employee-verification-document-authentication' ) . ' </strong>'
            . esc_html__( 'We keep records of our employees and interns (such as name, employee ID, position, department and employment dates) and of the letters we issue to them, so that anyone who receives one of our letters can check on this website that it is genuine. A letter verification shows the details printed on that letter and whether it is still valid.', 'employee-verification-document-authentication' ) . '</p>'
            . '<p>' . esc_html(
                $days > 0
                    /* translators: %d: number of days */
                    ? sprintf( __( 'When you check a letter or an employee on our verification pages, we record the time, the result, the website you came from and a one-way coded form of your IP address (the address itself is not stored). These entries are deleted after %d days. They help us detect misuse, such as someone trying many IDs one after another.', 'employee-verification-document-authentication' ), $days )
                    : __( 'When you check a letter or an employee on our verification pages, we record the time, the result, the website you came from and a one-way coded form of your IP address (the address itself is not stored). They help us detect misuse, such as someone trying many IDs one after another.', 'employee-verification-document-authentication' )
            ) . '</p>'
            . '<p>' . esc_html__( 'If you work or worked for us, you can ask for a copy of the personal data we hold about you. Because issued letters must remain verifiable, we may keep your name, employment details and letter records after a request to delete your data, but we will remove details that are not needed for verification.', 'employee-verification-document-authentication' ) . '</p>';
        wp_add_privacy_policy_content( __( 'Employee Verification & Document Authentication', 'employee-verification-document-authentication' ), wp_kses_post( $text ) );
    }
}
