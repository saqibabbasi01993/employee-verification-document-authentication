<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Issued-content snapshots (1.6.0).
 *
 * When a letter is issued, the fully merged letter text (every placeholder
 * resolved), the letter title, the employee details used and the signature
 * are stored with the document, together with a SHA-256 hash. The letter is
 * then always shown with that stored text, so later edits to the employee
 * record or the template never change a letter that has already been issued.
 *
 * Branding (logo, colours, fonts, header, footer) still comes from the current
 * settings. The signature also follows the current settings unless "Apply
 * current signature to issued letters" is switched off.
 *
 * Letters issued before 1.6.0 keep render_mode "live" and look exactly as
 * before, unless an administrator chooses "Freeze content" for them.
 */
class EVDA_Snapshot {

    /**
     * 1: title, body, employee details, signature (1.6.0).
     * 2: adds the opening and closing lines used at issue (1.7.0). Version 1 snapshots
     *    are shown with the fixed lines every letter had before 1.7.0.
     */
    const VERSION = 2;

    /** Employee fields copied into the snapshot. */
    const EMPLOYEE_FIELDS = array(
        'employee_id', 'full_name', 'father_name', 'cnic', 'position', 'department',
        'joining_date', 'leaving_date', 'intern_start', 'intern_end', 'tasks_completed',
    );

    /**
     * Build the snapshot columns for a document.
     *
     * @param object $employee Employee row.
     * @param array  $doc_data document_type, issue_date, leaving_date, extra_data.
     * @param string $vid      Verification ID.
     * @return array Column => value, ready for $wpdb->update().
     */
    public static function build( $employee, $doc_data, $vid ) {
        // ID cards (1.9.0) store the card content instead of a letter text.
        if ( EVDA_ID_Card::is_card( (string) ( $doc_data['document_type'] ?? '' ) ) ) {
            return EVDA_ID_Card::snapshot_columns( $employee, $doc_data, $vid );
        }
        $content = EVDA_PDF::build_content( $employee, $doc_data, $vid );
        $styles  = EVDA_PDF::get_all_styles();

        $employee_copy = array();
        foreach ( self::EMPLOYEE_FIELDS as $field ) {
            $employee_copy[ $field ] = isset( $employee->$field ) ? (string) $employee->$field : '';
        }

        $data = array(
            'v'             => self::VERSION,
            'title'         => $content['title'],
            'body_html'     => $content['body_html'],
            'issue_date'    => (string) $doc_data['issue_date'],
            'employee'      => $employee_copy,
            'template_hash' => md5( (string) $content['template'] ),
            'opening'       => EVDA_LetterTypes::opening_line( $doc_data['document_type'] ),
            'closing'       => EVDA_LetterTypes::closing_line( $doc_data['document_type'] ),
            'signature'     => array(
                'show'     => empty( $styles['show_signature'] ) ? 0 : 1,
                'name'     => (string) $styles['sig_name'],
                'title'    => (string) $styles['sig_title'],
                'image_id' => absint( $styles['sig_image_id'] ),
            ),
            'created_at'    => current_time( 'mysql' ),
        );

        $json = wp_json_encode( $data );

        return array(
            'render_mode'      => 'snapshot',
            'content_snapshot' => $json,
            'snapshot_hash'    => hash( 'sha256', $json ),
            'snapshot_version' => self::VERSION,
        );
    }

    /**
     * Store a snapshot on an existing document row.
     *
     * @return bool
     */
    public static function store( $document, $employee ) {
        if ( ! EVDA_Database::schema_ready() || ! $document || ! $employee ) {
            return false;
        }
        global $wpdb;
        $columns               = self::build( $employee, EVDA_PDF::doc_data_from_row( $document ), $document->verification_id );
        $columns['updated_at'] = current_time( 'mysql' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return false !== $wpdb->update( EVDA_Database::documents_table(), $columns, array( 'id' => (int) $document->id ) );
    }

    /** True when the document is shown from its stored snapshot. */
    public static function is_snapshot( $document ) {
        return isset( $document->render_mode ) && 'snapshot' === $document->render_mode && ! empty( $document->content_snapshot );
    }

    /**
     * Decode a stored snapshot.
     *
     * @return array|null Snapshot data with an extra "intact" flag, or null.
     */
    public static function read( $document ) {
        if ( ! self::is_snapshot( $document ) ) {
            return null;
        }
        $data = json_decode( $document->content_snapshot, true );
        if ( ! is_array( $data ) || ! isset( $data['body_html'], $data['title'] ) ) {
            return null;
        }
        $data['intact'] = ! empty( $document->snapshot_hash ) && hash_equals( (string) $document->snapshot_hash, hash( 'sha256', $document->content_snapshot ) );
        return $data;
    }
}
