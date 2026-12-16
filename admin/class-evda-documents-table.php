<?php
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Documents screen (1.6.0): pagination, search, filters, sortable columns,
 * row actions; bulk actions come from add-ons (filter evda_document_bulk_actions, 1.8.6).
 */
class EVDA_Documents_Table extends WP_List_Table {

    /** Database error from the last list query, if any. */
    private $db_error = '';

    /** Current filter values, read once from the request. */
    public $filters = array();

    public function __construct() {
        parent::__construct( array(
            'singular' => 'document',
            'plural'   => 'documents',
            'ajax'     => false,
        ) );
    }

    /** Read-only list filters from the URL. */
    public static function read_filters() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters
        $get = function ( $key ) {
            return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
        };
        $filters = array(
            'search'     => $get( 's' ),
            'type'       => sanitize_key( $get( 'doc_type' ) ),
            'status'     => sanitize_key( $get( 'doc_status' ) ),
            'date_from'  => $get( 'date_from' ),
            'date_to'    => $get( 'date_to' ),
            'department' => $get( 'department' ),
            'orderby'    => sanitize_key( $get( 'orderby' ) ),
            'order'      => sanitize_key( $get( 'order' ) ),
        );
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        return $filters;
    }

    public function get_columns() {
        $columns = array(
            'cb'              => '<input type="checkbox">',
            'verification_id' => __( 'Verification ID', 'employee-verification-document-authentication' ),
            'employee'        => __( 'Employee', 'employee-verification-document-authentication' ),
            'type'            => __( 'Type', 'employee-verification-document-authentication' ),
            'issue_date'      => __( 'Issue Date', 'employee-verification-document-authentication' ),
            'expires_at'      => __( 'Valid Until', 'employee-verification-document-authentication' ),
            'status'          => __( 'Status', 'employee-verification-document-authentication' ),
            'content'         => __( 'Content', 'employee-verification-document-authentication' ),
        );
        if ( ! $this->get_bulk_actions() ) {
            unset( $columns['cb'] );
        }
        return $columns;
    }

    protected function get_sortable_columns() {
        return array(
            'employee'   => array( 'employee', false ),
            'type'       => array( 'type', false ),
            'issue_date' => array( 'issue_date', true ),
            'status'     => array( 'status', false ),
        );
    }

    protected function get_bulk_actions() {
        /**
         * Filters the bulk actions of the Documents list (1.8.6). The free plugin
         * has none (they are in the Pro add-on); the checkbox column is shown only
         * when an action is added. Handle the actions on evda_documents_screen_load.
         *
         * @param array $actions Action key => label.
         */
        return (array) apply_filters( 'evda_document_bulk_actions', array() );
    }

    public function prepare_items() {
        $this->filters = self::read_filters();
        $per_page      = 20;
        $paged         = $this->get_pagenum();
        $result        = EVDA_Document::query_list( array_merge( $this->filters, array(
            'limit'  => $per_page,
            'offset' => ( $paged - 1 ) * $per_page,
        ) ) );

        $this->db_error        = isset( $result['error'] ) ? (string) $result['error'] : '';
        $this->items           = $result['rows'];
        $this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'verification_id' );
        $this->set_pagination_args( array(
            'total_items' => $result['total'],
            'per_page'    => $per_page,
            'total_pages' => (int) ceil( $result['total'] / $per_page ),
        ) );
    }

    public function no_items() {
        if ( '' !== $this->db_error ) {
            echo '<strong>' . esc_html__( 'The documents list could not be loaded because of a database error. Your documents are not affected.', 'employee-verification-document-authentication' ) . '</strong><br><code>' . esc_html( $this->db_error ) . '</code>';
            return;
        }
        esc_html_e( 'No documents found.', 'employee-verification-document-authentication' );
    }

    protected function column_cb( $item ) {
        return '<input type="checkbox" name="doc[]" value="' . esc_attr( $item->verification_id ) . '">';
    }

    protected function column_verification_id( $item ) {
        $out = '<code>' . esc_html( $item->verification_id ) . '</code>';
        if ( ! empty( $item->reference_no ) ) {
            $out .= '<br><small>' . esc_html( $item->reference_no ) . '</small>';
        }
        if ( ! empty( $item->is_manual ) ) {
            $out .= '<br><small class="evda-dept-text">' . esc_html__( 'Imported', 'employee-verification-document-authentication' ) . '</small>';
        }
        return $out . $this->row_actions( $this->actions_for( $item ) );
    }

    /** Row actions for one document. */
    private function actions_for( $item ) {
        $status  = EVDA_Document::effective_status( $item );
        $vid     = esc_attr( $item->verification_id );
        $actions = array();

        $actions['details'] = '<a href="' . esc_url( add_query_arg( array( 'page' => 'evda-documents', 'view' => 'details', 'vid' => $item->verification_id ), admin_url( 'admin.php' ) ) ) . '">' . esc_html__( 'Details', 'employee-verification-document-authentication' ) . '</a>';
        if ( ! empty( $item->pdf_path ) ) {
            $actions['letter'] = '<a href="' . esc_url( EVDA_PDF::get_pdf_url( $item->pdf_path ) ) . '" target="_blank">' . esc_html__( 'Letter', 'employee-verification-document-authentication' ) . '</a>';
        }
        $actions['verify'] = '<a href="' . esc_url( EVDA_Document::get_verification_url( $item->verification_id ) ) . '" target="_blank">' . esc_html__( 'Verify page', 'employee-verification-document-authentication' ) . '</a>';

        if ( current_user_can( 'evda_issue_documents' ) ) {
            if ( 'superseded' !== $status && empty( $item->is_manual ) ) {
                $actions['reissue'] = '<a href="#" class="evda-doc-action" data-doc-action="reissue" data-vid="' . $vid . '">' . esc_html__( 'Reissue', 'employee-verification-document-authentication' ) . '</a>';
            }
            if ( ! EVDA_Snapshot::is_snapshot( $item ) && ! empty( $item->pdf_path ) ) {
                $actions['freeze'] = '<a href="#" class="evda-doc-action" data-doc-action="freeze" data-vid="' . $vid . '">' . esc_html__( 'Freeze content', 'employee-verification-document-authentication' ) . '</a>';
            }
            if ( 'superseded' !== $status ) {
                // 1.8.6: the "Email again" bulk action moved to Pro; one letter at a time stays free.
                $actions['email'] = '<a href="#" class="evda-doc-action" data-doc-action="email" data-vid="' . $vid . '">' . esc_html__( 'Email again', 'employee-verification-document-authentication' ) . '</a>';
            }
        }
        if ( current_user_can( 'evda_revoke_documents' ) && EVDA_Snapshot::is_snapshot( $item ) ) {
            $actions['unfreeze'] = '<a href="#" class="evda-doc-action" data-doc-action="unfreeze" data-vid="' . $vid . '">' . esc_html__( 'Unfreeze content', 'employee-verification-document-authentication' ) . '</a>';
        }
        if ( current_user_can( 'evda_revoke_documents' ) ) {
            if ( in_array( $status, array( 'valid', 'expired' ), true ) && EVDA_Database::schema_ready() ) {
                $expiry_url        = add_query_arg( array( 'page' => 'evda-documents', 'view' => 'details', 'vid' => $item->verification_id ), admin_url( 'admin.php' ) ) . '#evda-valid-until';
                $actions['expiry'] = '<a href="' . esc_url( $expiry_url ) . '" class="evda-set-expiry-link">' . esc_html__( 'Set expiry', 'employee-verification-document-authentication' ) . '</a>';
            }
            if ( 'valid' === $status ) {
                $actions['revoke'] = '<a href="#" class="evda-doc-action" data-doc-action="revoke" data-vid="' . $vid . '">' . esc_html__( 'Revoke', 'employee-verification-document-authentication' ) . '</a>';
            } elseif ( in_array( $status, array( 'revoked', 'suspended' ), true ) ) {
                $actions['reactivate'] = '<a href="#" class="evda-doc-action" data-doc-action="reactivate" data-vid="' . $vid . '">' . esc_html__( 'Reactivate', 'employee-verification-document-authentication' ) . '</a>';
            }
            // 1.9.9: only revoked or replaced documents can be deleted (typed confirmation).
            if ( EVDA_Document::can_delete( $item ) ) {
                $actions['delete'] = '<a href="#" class="evda-doc-action evda-doc-delete" data-doc-action="delete" data-id="' . absint( $item->id ) . '" data-vid="' . $vid . '">' . esc_html__( 'Delete', 'employee-verification-document-authentication' ) . '</a>';
            }
        }

        /**
         * Filters the row actions in the Documents list.
         *
         * @param array  $actions Action key => HTML link.
         * @param object $item    Document row.
         */
        return (array) apply_filters( 'evda_document_row_actions', $actions, $item );
    }

    protected function column_employee( $item ) {
        $name = ! empty( $item->full_name ) ? $item->full_name : __( '(employee not found)', 'employee-verification-document-authentication' );
        $out  = esc_html( $name ) . '<br><small class="evda-dept-text">' . esc_html( $item->employee_id ) . '</small>';
        return $out;
    }

    protected function column_type( $item ) {
        return esc_html( EVDA_LetterTypes::get_label( $item->document_type ) );
    }

    protected function column_issue_date( $item ) {
        return esc_html( $item->issue_date );
    }

    protected function column_expires_at( $item ) {
        return ! empty( $item->expires_at ) ? esc_html( $item->expires_at ) : '<span class="evda-dept-text">-</span>';
    }

    protected function column_status( $item ) {
        $status = EVDA_Document::effective_status( $item );
        $class  = 'valid' === $status ? 'ev-status-active' : ( 'superseded' === $status || 'expired' === $status ? 'ev-status-intern' : 'ev-status-invalid' );
        $out    = '<span class="ev-status ' . esc_attr( $class ) . '">' . esc_html( EVDA_Document::status_label( $status ) ) . '</span>';
        if ( 'revoked' === $status && ! empty( $item->revoke_reason ) ) {
            $out .= '<br><small title="' . esc_attr( $item->revoke_reason ) . '">' . esc_html( wp_trim_words( $item->revoke_reason, 8 ) ) . '</small>';
        }
        if ( 'superseded' === $status && ! empty( $item->superseded_by ) ) {
            $out .= '<br><small>' . esc_html__( 'by', 'employee-verification-document-authentication' ) . ' <code>' . esc_html( $item->superseded_by ) . '</code></small>';
        }
        return $out;
    }

    protected function column_content( $item ) {
        if ( EVDA_Snapshot::is_snapshot( $item ) ) {
            return '<span title="' . esc_attr__( 'The letter text was fixed when it was issued (or frozen) and does not change.', 'employee-verification-document-authentication' ) . '">' . esc_html__( 'Fixed', 'employee-verification-document-authentication' ) . '</span>';
        }
        if ( empty( $item->pdf_path ) ) {
            return '<span class="evda-dept-text">' . esc_html__( 'No letter', 'employee-verification-document-authentication' ) . '</span>';
        }
        return '<span title="' . esc_attr__( 'Built from the current employee data and template each time it is opened. Use Freeze content to fix the wording.', 'employee-verification-document-authentication' ) . '">' . esc_html__( 'Live', 'employee-verification-document-authentication' ) . '</span>';
    }

    protected function extra_tablenav( $which ) {
        if ( 'top' !== $which ) {
            return;
        }
        $f      = $this->filters;
        $types  = EVDA_Import::importable_types();
        $types[ EVDA_ID_Card::TYPE ] = EVDA_ID_Card::label();
        $depts  = EVDA_Employee::get_departments();
        ?>
        <div class="alignleft actions evda-docs-filters">
            <select name="doc_type">
                <option value=""><?php esc_html_e( 'All types', 'employee-verification-document-authentication' ); ?></option>
                <?php foreach ( $types as $slug => $name ) : ?>
                    <option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $f['type'], $slug ); ?>><?php echo esc_html( $name ); ?></option>
                <?php endforeach; ?>
            </select>
            <select name="doc_status">
                <option value=""><?php esc_html_e( 'All statuses', 'employee-verification-document-authentication' ); ?></option>
                <?php foreach ( EVDA_Document::statuses() as $key => $label ) : ?>
                    <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $f['status'], $key ); ?>><?php echo esc_html( $label ); ?></option>
                <?php endforeach; ?>
            </select>
            <select name="department">
                <option value=""><?php esc_html_e( 'All departments', 'employee-verification-document-authentication' ); ?></option>
                <?php foreach ( $depts as $dept ) : ?>
                    <option value="<?php echo esc_attr( $dept ); ?>" <?php selected( $f['department'], $dept ); ?>><?php echo esc_html( $dept ); ?></option>
                <?php endforeach; ?>
            </select>
            <label class="screen-reader-text" for="evda-date-from"><?php esc_html_e( 'Issued from', 'employee-verification-document-authentication' ); ?></label>
            <input type="date" id="evda-date-from" name="date_from" value="<?php echo esc_attr( $f['date_from'] ); ?>" title="<?php esc_attr_e( 'Issued from', 'employee-verification-document-authentication' ); ?>">
            <label class="screen-reader-text" for="evda-date-to"><?php esc_html_e( 'Issued until', 'employee-verification-document-authentication' ); ?></label>
            <input type="date" id="evda-date-to" name="date_to" value="<?php echo esc_attr( $f['date_to'] ); ?>" title="<?php esc_attr_e( 'Issued until', 'employee-verification-document-authentication' ); ?>">
            <?php submit_button( __( 'Filter', 'employee-verification-document-authentication' ), '', 'filter_action', false ); ?>
        </div>
        <?php
        /**
         * Fires at the end of the filter bar above the Documents list (1.8.6),
         * inside the list form, for an add-on's bulk action fields.
         *
         * @param string $which Always 'top'.
         */
        do_action( 'evda_documents_tablenav', $which );
    }
}
