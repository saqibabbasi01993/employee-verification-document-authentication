<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class EVDA_Admin {

    public function __construct() {
        add_action( 'admin_menu',             array( $this, 'register_menus' ) );
        add_action( 'admin_menu', array( $this, 'order_menu' ), 999 ); // After add-ons (1.9.8).
        add_action( 'admin_enqueue_scripts',  array( $this, 'enqueue_assets' ) );
        add_action( 'wp_ajax_evda_save_employee',     array( $this, 'ajax_save_employee' ) );
        add_action( 'wp_ajax_evda_delete_employee',   array( $this, 'ajax_delete_employee' ) );
        add_action( 'wp_ajax_evda_generate_document', array( $this, 'ajax_generate_document' ) );
        add_action( 'wp_ajax_evda_revoke_document',   array( $this, 'ajax_revoke_document' ) );
        add_action( 'wp_ajax_evda_delete_document',   array( $this, 'ajax_delete_document' ) );
        add_action( 'wp_ajax_evda_import_csv',        array( $this, 'ajax_import_csv' ) );
        add_action( 'wp_ajax_evda_send_test_email',   array( $this, 'ajax_send_test_email' ) );
        add_action( 'admin_notices',                array( $this, 'db_admin_notice' ) );
        add_action( 'wp_ajax_evda_repair_tables',     array( $this, 'ajax_repair_tables' ) );
        add_action( 'wp_ajax_evda_run_migration',      array( $this, 'ajax_run_migration' ) );
        add_action( 'wp_ajax_evda_export_employees',    array( $this, 'ajax_export_employees' ) );
        add_action( 'wp_ajax_evda_generate_other_letter', array( $this, 'ajax_generate_other_letter' ) );
        add_action( 'wp_ajax_evda_save_letter_type',      array( $this, 'ajax_save_letter_type' ) );
        add_action( 'wp_ajax_evda_dl_employee_template',  array( $this, 'ajax_download_employee_template' ) );
        add_action( 'wp_ajax_evda_delete_letter_type',    array( $this, 'ajax_delete_letter_type' ) );
        // Document lifecycle and employee archive (1.6.0).
        add_action( 'wp_ajax_evda_reactivate_document',   array( $this, 'ajax_reactivate_document' ) );
        add_action( 'wp_ajax_evda_reissue_document',      array( $this, 'ajax_reissue_document' ) );
        add_action( 'wp_ajax_evda_freeze_document',       array( $this, 'ajax_freeze_document' ) );
        add_action( 'wp_ajax_evda_set_expiry',            array( $this, 'ajax_set_expiry' ) );
        add_action( 'wp_ajax_evda_unfreeze_document',     array( $this, 'ajax_unfreeze_document' ) );
        add_action( 'admin_post_evda_content_form',       array( $this, 'handle_content_form' ) );
        add_action( 'admin_post_evda_set_expiry_form',    array( $this, 'handle_set_expiry_form' ) );
        add_action( 'wp_ajax_evda_resend_email',          array( $this, 'ajax_resend_email' ) );
        add_action( 'wp_ajax_evda_restore_employee',      array( $this, 'ajax_restore_employee' ) );
        add_action( 'wp_ajax_evda_purge_employee',        array( $this, 'ajax_purge_employee' ) );
    }

    /** Hook suffix of the Documents screen, used to let add-ons process bulk actions before output. */
    private $documents_hook = '';

    /**
     * Puts the Employee Verify submenu in a fixed order (1.9.8). Add-on pages
     * (Pro) are registered at different moments, so the order is set once
     * everything is in. Pages not in the list keep their relative order and
     * come after the listed ones.
     */
    public function order_menu() {
        global $submenu;
        if ( empty( $submenu['evda-dashboard'] ) || ! is_array( $submenu['evda-dashboard'] ) ) {
            return;
        }
        /**
         * Filters the order of the Employee Verify submenu (page slugs).
         *
         * @since 1.9.8
         * @param string[] $slugs
         */
        $order = (array) apply_filters(
            'evda_admin_menu_order',
            array(
                'evda-dashboard',        // Employee Verify
                'evda-employees',
                'evda-documents',
                'evda-email-log',
                'evda-activity-log',
                'evda-pro-requests',     // Pro: Requests
                'evda-pro-bulk',         // Pro: Bulk Issue
                'evda-import-letters',
                'evda-pro-import',       // Pro: Import Employees
                'evda-pro-files',        // Pro: PDF Files
                'evda-pro-analytics',    // Pro: Analytics
                'evda-pro-companies',    // Pro: Companies
                'evda-pro-integrations', // Pro: Integrations
                'evda-settings',
                'evda-pro-backups',      // Pro: Backups
                'evda-pro-licence',      // Pro: Pro Licence
                'evda-pro',              // Free only: Pro add-on page
            )
        );
        $rank  = array_flip( array_values( array_map( 'strval', $order ) ) );
        $items = array_values( $submenu['evda-dashboard'] );
        $keyed = array();
        foreach ( $items as $i => $item ) {
            $slug    = isset( $item[2] ) ? (string) $item[2] : '';
            $keyed[] = array( isset( $rank[ $slug ] ) ? $rank[ $slug ] : count( $rank ) + $i, $i, $item );
        }
        usort(
            $keyed,
            static function ( $a, $b ) {
                return $a[0] === $b[0] ? $a[1] - $b[1] : $a[0] - $b[0];
            }
        );
        $submenu['evda-dashboard'] = array_column( $keyed, 2 ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- reordering our own submenu
    }

    public function register_menus() {
        // Registered under its original name, because WordPress builds the screen IDs from it.
        // EVDA_People::rename_menu() then shows the site's own word (2.2.0).
        EVDA_People::pause();
        $menu_title = __( 'Employee Verify', 'employee-verification-document-authentication' );
        EVDA_People::resume();
        add_menu_page(
            __( 'Employee Verification', 'employee-verification-document-authentication' ),
            $menu_title,
            'evda_view',
            'evda-dashboard',
            array( $this, 'page_dashboard' ),
            'dashicons-id-alt',
            30
        );
        add_submenu_page( 'evda-dashboard', __( 'Employees', 'employee-verification-document-authentication' ), __( 'Employees', 'employee-verification-document-authentication' ), 'evda_manage_employees', 'evda-employees',  array( $this, 'page_employees' ) );
        $this->documents_hook = (string) add_submenu_page( 'evda-dashboard', __( 'Documents', 'employee-verification-document-authentication' ), __( 'Documents', 'employee-verification-document-authentication' ), 'evda_view', 'evda-documents',  array( $this, 'page_documents' ) );
        add_submenu_page( 'evda-dashboard', __( 'Import Existing Letters', 'employee-verification-document-authentication' ), __( 'Import Letters', 'employee-verification-document-authentication' ), 'evda_issue_documents', 'evda-import-letters', array( 'EVDA_Import', 'render_page' ) );
        add_submenu_page( 'evda-dashboard', __( 'Email Log', 'employee-verification-document-authentication' ), __( 'Email Log', 'employee-verification-document-authentication' ), 'evda_view_logs', 'evda-email-log', array( $this, 'page_email_logs' ) );
        add_submenu_page( 'evda-dashboard', __( 'Activity Log', 'employee-verification-document-authentication' ), __( 'Activity Log', 'employee-verification-document-authentication' ), 'evda_view_logs', 'evda-activity-log', array( 'EVDA_Audit_Log', 'render_page' ) );
        add_submenu_page( 'evda-dashboard', __( 'Settings', 'employee-verification-document-authentication' ), __( 'Settings', 'employee-verification-document-authentication' ), 'evda_manage_settings', 'evda-settings',   array( 'EVDA_Settings', 'render_page' ) );
        // Tools (backup and restore) is a Settings tab since 1.8.0; old links are redirected.

        if ( $this->documents_hook ) {
            add_action( 'load-' . $this->documents_hook, array( $this, 'documents_screen_load' ) );
        }

        /**
         * Fires after the plugin's admin menu is registered. Add-ons can add submenu pages under "evda-dashboard".
         */
        do_action( 'evda_admin_menu' );
    }

    public function enqueue_assets( $hook ) {
        // Load on all EV plugin pages (slug contains 'ev-' or 'employee-verify')
        if ( strpos( $hook, 'evda-' ) === false && strpos( $hook, 'ev-' ) === false && strpos( $hook, 'employee-verify' ) === false ) return;
        // Media uploader (needed for photo upload and logo upload)
        wp_enqueue_media();
        wp_enqueue_style(  'evda-admin', EVDA_PLUGIN_URL . 'assets/css/admin.css', array(), evda_asset_version( 'assets/css/admin.css' ) );
        if ( false !== strpos( $hook, 'evda-settings' ) ) {
            wp_enqueue_editor(); // Rich text editor for letter templates (1.8.0).
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- screen only
            if ( isset( $_GET['tab'] ) && 'custom_fields' === sanitize_key( wp_unslash( $_GET['tab'] ) ) ) {
                // Custom Fields tab (1.9.7): field list with an editor card.
                wp_enqueue_script( 'evda-custom-fields', EVDA_PLUGIN_URL . 'assets/js/custom-fields.js', array( 'jquery', 'jquery-ui-sortable', 'wp-i18n' ), evda_asset_version( 'assets/js/custom-fields.js' ), true );
                wp_set_script_translations( 'evda-custom-fields', 'employee-verification-document-authentication', EVDA_PLUGIN_DIR . 'languages' );
            }
        }
        wp_enqueue_script( 'evda-admin', EVDA_PLUGIN_URL . 'assets/js/admin.js', array( 'jquery', 'wp-i18n' ), evda_asset_version( 'assets/js/admin.js' ), true );
        // Translations of the strings in admin.js (1.7.0). WordPress.org language packs
        // include them automatically; a local languages/ folder is used as a fallback.
        wp_set_script_translations( 'evda-admin', 'employee-verification-document-authentication', EVDA_PLUGIN_DIR . 'languages' );
        wp_localize_script( 'evda-admin', 'EVDA', array(
            'ajax_url'        => admin_url( 'admin-ajax.php' ),
            'nonce'           => wp_create_nonce( 'evda_admin_nonce' ),
            'migration_nonce' => wp_create_nonce( 'evda_admin_nonce' ),
            'today'           => current_time( 'Y-m-d' ),
            'validity'        => self::validity_map(),
            'default_opening' => EVDA_LetterTypes::default_opening_line(),
            'default_closing' => EVDA_LetterTypes::default_closing_line(),
        ) );
    }

    // =========================================================================
    // Dashboard
    // =========================================================================
    public function page_dashboard() {
        $total_emp   = EVDA_Employee::count();
        $total_docs  = EVDA_Document::count_all();
        $month_start = current_time( 'Y-m-01' );
        $issued_mon  = EVDA_Document::count_issued_since( $month_start );
        $verif_mon   = EVDA_Audit_Log::count_verifications_since( $month_start . ' 00:00:00' );
        $expiring    = EVDA_Document::count_expiring_within( 30 );
        $stats       = array(
            array( $total_emp, __( 'Employees', 'employee-verification-document-authentication' ) ),
            array( $total_docs, __( 'Documents issued', 'employee-verification-document-authentication' ) ),
            array( $issued_mon, __( 'Issued this month', 'employee-verification-document-authentication' ) ),
            array( $verif_mon, __( 'Verifications this month', 'employee-verification-document-authentication' ) ),
            array( $expiring, __( 'Expiring in 30 days', 'employee-verification-document-authentication' ) ),
        );
        ?>
        <div class="wrap ev-admin-wrap">
            <h1><?php esc_html_e( 'Employee Verification System', 'employee-verification-document-authentication' ); ?></h1>
            <?php EVDA_Trust::render_notice(); ?>
            <?php EVDA_Pro_Promo::render_notice(); ?>
            <?php EVDA_Notify::render_review_notice(); ?>
            <?php EVDA_Onboarding::render(); ?>
            <div class="ev-stats-row">
                <?php foreach ( $stats as $stat ) : ?>
                <div class="ev-stat-card">
                    <span class="ev-stat-num"><?php echo absint( $stat[0] ); ?></span>
                    <span class="ev-stat-label"><?php echo esc_html( $stat[1] ); ?></span>
                </div>
                <?php endforeach; ?>
            </div>
            <?php if ( $expiring > 0 ) : ?>
                <p><a href="<?php echo esc_url( admin_url( 'admin.php?page=evda-documents&doc_status=valid&orderby=issue_date&order=asc' ) ); ?>"><?php esc_html_e( 'Review documents that are about to expire', 'employee-verification-document-authentication' ); ?></a></p>
            <?php endif; ?>
            <?php $this->render_dashboard_cards(); ?>
            <h2><?php esc_html_e( 'Quick Links', 'employee-verification-document-authentication' ); ?></h2>
            <?php if ( current_user_can( 'evda_manage_employees' ) ) : ?>
            <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=evda-employees&action=add' ), 'evda_add_employee' ) ); ?>" class="ev-btn">+ <?php esc_html_e( 'Add Employee', 'employee-verification-document-authentication' ); ?></a>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=evda-employees' ) ); ?>" class="ev-btn ev-btn-secondary"><?php esc_html_e( 'View All Employees', 'employee-verification-document-authentication' ); ?></a>
            <?php endif; ?>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=evda-documents' ) ); ?>" class="ev-btn ev-btn-secondary"><?php esc_html_e( 'View All Documents', 'employee-verification-document-authentication' ); ?></a>
            <?php if ( current_user_can( 'evda_manage_settings' ) ) : ?>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=evda-settings' ) ); ?>" class="ev-btn ev-btn-secondary"><?php esc_html_e( 'Settings', 'employee-verification-document-authentication' ); ?></a>
            <a href="<?php echo esc_url( EVDA_Settings::url( 'tools' ) ); ?>" class="ev-btn ev-btn-secondary"><?php esc_html_e( 'Backup', 'employee-verification-document-authentication' ); ?></a>
            <?php endif; ?>
            <hr>
            <details class="evda-shortcode-ref">
            <summary><h2 style="display:inline;"><?php esc_html_e( 'Shortcode Reference', 'employee-verification-document-authentication' ); ?></h2></summary>
            <table class="widefat">
                <thead><tr><th><?php esc_html_e( 'Shortcode', 'employee-verification-document-authentication' ); ?></th><th><?php esc_html_e( 'Usage', 'employee-verification-document-authentication' ); ?></th></tr></thead>
                <tbody>
                    <tr><td><code>[evda_employee_verification]</code></td><td><?php esc_html_e( 'Add to any page to create the employee lookup form', 'employee-verification-document-authentication' ); ?></td></tr>
                    <tr><td><code>[evda_document_verification]</code></td><td><?php esc_html_e( 'Add to any page to create the document verification form', 'employee-verification-document-authentication' ); ?></td></tr>
                    <tr><td><code>show_form="no"</code></td><td><?php esc_html_e( 'Optional on both: show only the result, without the search form (for example on a page that QR codes link to).', 'employee-verification-document-authentication' ); ?></td></tr>
                    <tr><td><code>fields="type,issue_date,status"</code></td><td><?php esc_html_e( 'Optional on both: show only these details in the result. Document details: type, reference, employee_name, position, department, issue_date, leaving_date, expiry, verification_id, status. Employee details: photo, employee_id, position, department, joining_date, leaving_date, status. Details switched off in Settings stay hidden.', 'employee-verification-document-authentication' ); ?></td></tr>
                </tbody>
            </table>
            <p class="description"><?php esc_html_e( 'Block editor: add the "Document Verification" or "Employee Verification" block. Elementor: drag in the widget of the same name. Both have the same two options as the shortcodes.', 'employee-verification-document-authentication' ); ?></p>
            <p class="description"><?php esc_html_e( 'To change the layout of the public pages, copy a file from the plugin\'s templates folder to yourtheme/evda/ and edit the copy.', 'employee-verification-document-authentication' ); ?></p>
            </details>
        </div>
        <?php
    }

    /**
     * Dashboard cards (2.1.0): the latest public checks (users who may view logs) and
     * setup health (users who manage settings), reusing the Site Health checks.
     */
    private function render_dashboard_cards() {
        $show_checks = current_user_can( 'evda_view_logs' );
        $show_health = current_user_can( 'evda_manage_settings' );
        if ( ! $show_checks && ! $show_health ) {
            return;
        }
        echo '<div class="evda-dash-cards">';
        if ( $show_checks ) {
            $rows = EVDA_Audit_Log::page( 'verifications', 8, 0 );
            ?>
            <div class="evda-dash-card">
                <h2><?php esc_html_e( 'Recent checks', 'employee-verification-document-authentication' ); ?></h2>
                <?php if ( ! $rows ) : ?>
                    <p class="description"><?php esc_html_e( 'No public checks yet. They appear here when someone opens a verification link, scans a QR code or searches on your verification pages.', 'employee-verification-document-authentication' ); ?></p>
                <?php else : ?>
                    <table class="widefat striped evda-recent-checks">
                        <tbody>
                        <?php foreach ( $rows as $row ) : ?>
                            <?php
                            $what = '';
                            $link = '';
                            if ( 'employee' === $row->lookup_type ) {
                                $person = $row->employee_ref ? EVDA_Employee::get_by_id( (int) $row->employee_ref ) : null;
                                /* translators: %s: employee name */
                                $what = $person ? sprintf( __( 'Employee lookup: %s', 'employee-verification-document-authentication' ), $person->full_name ) : __( 'Employee lookup', 'employee-verification-document-authentication' );
                            } else {
                                $doc = $row->document_id ? EVDA_Document::get_by_id( (int) $row->document_id ) : null;
                                if ( $doc ) {
                                    $person = EVDA_Employee::get_by_employee_id( $doc->employee_id );
                                    $what   = EVDA_LetterTypes::get_label( $doc->document_type ) . ( $person ? ': ' . $person->full_name : '' );
                                    $link   = add_query_arg( array( 'page' => 'evda-documents', 'view' => 'details', 'vid' => $doc->verification_id ), admin_url( 'admin.php' ) );
                                } elseif ( '' !== (string) $row->verification_id && in_array( $row->result, array( 'not_found', 'factor_mismatch' ), true ) ) {
                                    /* translators: %s: the ID a visitor entered */
                                    $what = sprintf( __( 'Unknown ID %s', 'employee-verification-document-authentication' ), $row->verification_id );
                                } elseif ( '' !== (string) $row->verification_id ) {
                                    /* translators: %s: the ID a visitor entered */
                                    $what = sprintf( __( 'Document lookup: %s', 'employee-verification-document-authentication' ), $row->verification_id );
                                } else {
                                    $what = __( 'Document lookup', 'employee-verification-document-authentication' );
                                }
                            }
                            $good = in_array( $row->result, array( 'valid', 'found' ), true );
                            ?>
                            <tr>
                                <td class="evda-recent-checks__when"><?php
                                    /* translators: %s: time span, for example "5 mins" */
                                    echo esc_html( sprintf( __( '%s ago', 'employee-verification-document-authentication' ), human_time_diff( (int) mysql2date( 'U', $row->created_at, false ), (int) current_time( 'timestamp' ) ) ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- log times are stored in site time
                                ?></td>
                                <td><?php if ( '' !== $link ) : ?><a href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( $what ); ?></a><?php else : ?><?php echo esc_html( $what ); ?><?php endif; ?></td>
                                <td><span class="ev-status <?php echo esc_attr( $good ? 'ev-status-active' : 'ev-status-invalid' ); ?>"><?php echo esc_html( EVDA_Audit_Log::result_label( $row->result ) ); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p><a href="<?php echo esc_url( admin_url( 'admin.php?page=evda-activity-log&tab=verifications' ) ); ?>"><?php esc_html_e( 'All public verifications', 'employee-verification-document-authentication' ); ?></a></p>
                <?php endif; ?>
            </div>
            <?php
        }
        if ( $show_health ) {
            $checks   = EVDA_Health::checks();
            $problems = array_filter( $checks, function ( $c ) {
                return 'good' !== $c['status'];
            } );
            ?>
            <div class="evda-dash-card">
                <h2><?php esc_html_e( 'Setup health', 'employee-verification-document-authentication' ); ?></h2>
                <?php if ( ! $problems ) : ?>
                    <p class="evda-health-ok">✔ <?php esc_html_e( 'Everything checked looks good.', 'employee-verification-document-authentication' ); ?></p>
                <?php else : ?>
                    <ul class="evda-health-list">
                        <?php foreach ( $problems as $check ) : ?>
                            <li class="evda-health-item evda-health-item--<?php echo esc_attr( $check['status'] ); ?>">
                                <strong><?php echo esc_html( $check['label'] ); ?></strong>
                                <br><span class="description"><?php echo esc_html( $check['description'] ); ?></span>
                                <?php if ( '' !== $check['fix_url'] ) : ?>
                                    <br><a href="<?php echo esc_url( $check['fix_url'] ); ?>"><?php echo esc_html( $check['fix_label'] ); ?></a>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <p class="description">
                    <?php
                    /* translators: %d: number of checks */
                    echo esc_html( sprintf( _n( '%d check passed.', '%d checks passed.', count( $checks ) - count( $problems ), 'employee-verification-document-authentication' ), count( $checks ) - count( $problems ) ) );
                    ?>
                    <?php if ( current_user_can( 'view_site_health_checks' ) ) : ?>
                        <a href="<?php echo esc_url( admin_url( 'site-health.php' ) ); ?>"><?php esc_html_e( 'Tools > Site Health also checks whether results are cached', 'employee-verification-document-authentication' ); ?></a>
                    <?php endif; ?>
                </p>
            </div>
            <?php
        }
        echo '</div>';
    }

    // =========================================================================
    // Employees page
    // =========================================================================
    public function page_employees() {
        // Capability check must come before any input is read.
        if ( ! current_user_can( 'evda_manage_employees' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'employee-verification-document-authentication' ) );
        }

        // These are read-only admin navigation params (no state change on list view).
        // Nonce is verified below for any state-changing action (edit/add).
        $action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : 'list'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $id     = isset( $_GET['id'] )     ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

        // Verify nonce for the edit action (the link is generated with wp_nonce_url()).
        if ( 'edit' === $action && $id ) {
            if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'evda_edit_employee_' . $id ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                wp_die( esc_html__( 'Security check failed.', 'employee-verification-document-authentication' ) );
            }
        }

        // Verify nonce for the add action (the link is generated with wp_nonce_url()).
        if ( 'add' === $action ) {
            if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'evda_add_employee' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                wp_die( esc_html__( 'Security check failed.', 'employee-verification-document-authentication' ) );
            }
        }

        if ( 'add' === $action || 'edit' === $action ) {
            $this->render_employee_form( $id );
        } else {
            $this->render_employee_list();
        }
    }

    private function render_employee_list() {
        // All GET params are read-only display/filter values. Nothing is changed.
        $search     = isset( $_GET['s'] )          ? sanitize_text_field( wp_unslash( $_GET['s'] ) )          : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $paged      = isset( $_GET['paged'] )      ? max( 1, absint( $_GET['paged'] ) )                       : 1;  // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $department = isset( $_GET['department'] ) ? sanitize_text_field( wp_unslash( $_GET['department'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $status     = isset( $_GET['status'] )     ? sanitize_text_field( wp_unslash( $_GET['status'] ) )     : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $view       = ( isset( $_GET['view'] ) && 'archived' === sanitize_key( wp_unslash( $_GET['view'] ) ) ) ? 'archived' : 'active'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

        $allowed_statuses = array( 'Active', 'Intern', 'Former Employee' );
        if ( ! in_array( $status, $allowed_statuses, true ) ) {
            $status = '';
        }

        $per_page  = 20;
        $offset    = ( $paged - 1 ) * $per_page;
        $filter    = array( 'search' => $search, 'department' => $department, 'status' => $status, 'archived' => $view );
        $employees = EVDA_Employee::get_all( array_merge( $filter, array( 'limit' => $per_page, 'offset' => $offset ) ) );
        $total     = EVDA_Employee::count( $filter );
        // All letters for the employees on this page in one query (instead of one query per employee).
        $docs_map  = EVDA_Document::get_both_for_many( wp_list_pluck( (array) $employees, 'employee_id' ) );
        // Current ID card of each employee on this page (1.9.0), also in one query.
        $cards_map = EVDA_ID_Card::for_employees( wp_list_pluck( (array) $employees, 'employee_id' ) );
        $archived_count = EVDA_Database::schema_ready() ? EVDA_Employee::count( array( 'archived' => 'archived' ) ) : 0;
        $pages     = ceil( $total / $per_page );
        $depts     = EVDA_Employee::get_departments();
        ?>
        <div class="wrap ev-admin-wrap">
            <h1 class="wp-heading-inline"><?php esc_html_e( 'Employees', 'employee-verification-document-authentication' ); ?></h1>
            <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=evda-employees&action=add' ), 'evda_add_employee' ) ); ?>" class="page-title-action"><?php esc_html_e( 'Add New', 'employee-verification-document-authentication' ); ?></a>
            <hr class="wp-header-end">

            <?php if ( EVDA_Database::schema_ready() ) : ?>
            <ul class="subsubsub">
                <li><a href="<?php echo esc_url( admin_url( 'admin.php?page=evda-employees' ) ); ?>" class="<?php echo 'active' === $view ? 'current' : ''; ?>"><?php esc_html_e( 'Active', 'employee-verification-document-authentication' ); ?></a> |</li>
                <li><a href="<?php echo esc_url( admin_url( 'admin.php?page=evda-employees&view=archived' ) ); ?>" class="<?php echo 'archived' === $view ? 'current' : ''; ?>"><?php esc_html_e( 'Archived', 'employee-verification-document-authentication' ); ?> <span class="count">(<?php echo absint( $archived_count ); ?>)</span></a></li>
            </ul>
            <br class="clear">
            <?php if ( 'archived' === $view ) : ?>
                <p class="description"><?php esc_html_e( 'Archived employees are hidden from the employee list and the public employee lookup. Their letters stay verifiable.', 'employee-verification-document-authentication' ); ?></p>
            <?php endif; ?>
            <?php endif; ?>

            <!-- ── Filter & Tools Bar ── -->
            <div class="evda-toolbar">

                <!-- Search + Filters form (GET, read-only, no nonce needed) -->
                <form method="GET" class="evda-filter-form">
                    <input type="hidden" name="page" value="evda-employees">
                    <?php if ( 'archived' === $view ) : ?><input type="hidden" name="view" value="archived"><?php endif; ?>

                    <input type="text"
                           name="s"
                           value="<?php echo esc_attr( $search ); ?>"
                           placeholder="<?php esc_attr_e( 'Search name or ID…', 'employee-verification-document-authentication' ); ?>"
                           class="evda-filter-input">

                    <select name="department" class="evda-filter-select">
                        <option value=""><?php esc_html_e( 'All Departments', 'employee-verification-document-authentication' ); ?></option>
                        <?php foreach ( $depts as $dept ) : ?>
                            <option value="<?php echo esc_attr( $dept ); ?>" <?php selected( $department, $dept ); ?>>
                                <?php echo esc_html( $dept ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <select name="status" class="evda-filter-select">
                        <option value=""><?php esc_html_e( 'All Statuses', 'employee-verification-document-authentication' ); ?></option>
                        <?php foreach ( array( 'Active', 'Intern', 'Former Employee' ) as $st ) : ?>
                            <option value="<?php echo esc_attr( $st ); ?>" <?php selected( $status, $st ); ?>>
                                <?php echo esc_html( EVDA_Shortcodes::employee_status_label( $st ) ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <button type="submit" class="button evda-filter-btn">
                        🔍 <?php esc_html_e( 'Filter', 'employee-verification-document-authentication' ); ?>
                    </button>

                    <?php if ( $search || $department || $status ) : ?>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=evda-employees' ) ); ?>" class="button evda-filter-reset">
                            ✕ <?php esc_html_e( 'Clear', 'employee-verification-document-authentication' ); ?>
                        </a>
                    <?php endif; ?>
                </form>

                <!-- Right-side tools -->
                <div class="evda-toolbar-tools">

                    <!-- Export CSV -->
<?php
                    $evda_export_url = add_query_arg(
                        array(
                            'action'     => 'evda_export_employees',
                            'nonce'      => wp_create_nonce( 'evda_export_employees' ),
                            's'          => $search,
                            'department' => $department,
                            'status'     => $status,
                        ),
                        admin_url( 'admin-ajax.php' )
                    );
                    ?>
                    <a id="evda-export-csv-link" class="button evda-export-btn" href="<?php echo esc_url( $evda_export_url ); ?>">
                        📥 <?php esc_html_e( 'Export CSV', 'employee-verification-document-authentication' ); ?>
                    </a>

                    <!-- Bulk Import CSV -->
                    <div class="evda-import-inline">
                        <input type="file" id="ev-csv-file" accept=".csv" class="evda-import-file-input">
                        <select id="ev-csv-mode" title="<?php esc_attr_e( 'What to do when an Employee ID in the file already exists', 'employee-verification-document-authentication' ); ?>">
                            <option value="skip"><?php esc_html_e( 'Skip existing employees', 'employee-verification-document-authentication' ); ?></option>
                            <option value="update"><?php esc_html_e( 'Update existing employees', 'employee-verification-document-authentication' ); ?></option>
                        </select>
                        <button class="button evda-import-btn" id="ev-import-csv-btn">
                            📤 <?php esc_html_e( 'Import CSV', 'employee-verification-document-authentication' ); ?>
                        </button>
                        <a href="<?php echo esc_url( add_query_arg( array( 'action' => 'evda_dl_employee_template', 'nonce' => wp_create_nonce( 'evda_admin_nonce' ) ), admin_url( 'admin-ajax.php' ) ) ); ?>" class="evda-import-template-link"><?php esc_html_e( 'Sample file', 'employee-verification-document-authentication' ); ?></a>
                        <span id="ev-import-result" class="evda-import-result-msg"></span>
                    </div>
                </div>
            </div>

            <!-- Active filter badges -->
            <?php if ( $search || $department || $status ) : ?>
            <div class="evda-active-filters">
                <span class="evda-filter-label"><?php esc_html_e( 'Filtering by:', 'employee-verification-document-authentication' ); ?></span>
                <?php if ( $search ) : ?>
                    <span class="evda-filter-badge">🔍 <?php echo esc_html( $search ); ?></span>
                <?php endif; ?>
                <?php if ( $department ) : ?>
                    <span class="evda-filter-badge">🏢 <?php echo esc_html( $department ); ?></span>
                <?php endif; ?>
                <?php if ( $status ) : ?>
                    <span class="evda-filter-badge evda-filter-badge--status evda-status-<?php echo esc_attr( strtolower( str_replace( ' ', '-', $status ) ) ); ?>">
                        <?php echo esc_html( EVDA_Shortcodes::employee_status_label( $status ) ); ?>
                    </span>
                <?php endif; ?>
                <span class="evda-filter-count"><?php
                /* translators: %d = number of employees matching the current filter */
                printf( esc_html__( '%d employee(s) found', 'employee-verification-document-authentication' ), absint( $total ) ); ?></span>
            </div>
            <?php endif; ?>

            <!-- Import hint -->
            <p class="evda-import-hint">
                <small><?php esc_html_e( 'CSV Import headers: employee_id, full_name, position, department, joining_date, intern_start, intern_end, status', 'employee-verification-document-authentication' ); ?><?php echo EVDA_Database::schema_170_ready() ? esc_html( ', date_of_birth' ) : ''; ?></small>
            </p>

            <?php
            /**
             * Filters the bulk actions offered on the Employees list (1.8.6).
             * The free plugin has none; an add-on adds actions here and handles
             * them itself (its own script reads #evda-bulk-action and the ticked
             * .evda-emp-cb boxes). The checkbox column and the Apply button are
             * shown only when at least one action is added.
             *
             * @param array  $actions Action key => label.
             * @param string $view    List view: 'active' or 'archived'.
             */
            $evda_bulk_actions = empty( $employees ) ? array() : (array) apply_filters( 'evda_employee_bulk_actions', array(), $view );
            $evda_can_bulk     = ! empty( $evda_bulk_actions );
            if ( $evda_can_bulk ) :
                ?>
            <div class="tablenav top evda-bulk-bar">
                <div class="alignleft actions bulkactions">
                    <label for="evda-bulk-action" class="screen-reader-text"><?php esc_html_e( 'Select bulk action', 'employee-verification-document-authentication' ); ?></label>
                    <select id="evda-bulk-action">
                        <option value=""><?php esc_html_e( 'Bulk actions', 'employee-verification-document-authentication' ); ?></option>
                        <?php foreach ( $evda_bulk_actions as $evda_action_key => $evda_action_label ) : ?>
                            <option value="<?php echo esc_attr( sanitize_key( $evda_action_key ) ); ?>"><?php echo esc_html( $evda_action_label ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" class="button action" id="evda-bulk-apply"><?php esc_html_e( 'Apply', 'employee-verification-document-authentication' ); ?></button>
                    <?php
                    /**
                     * Fires after the Apply button of the Employees bulk actions (1.8.6),
                     * for an add-on's hint text.
                     *
                     * @param string $view List view: 'active' or 'archived'.
                     */
                    do_action( 'evda_employees_bulk_bar', $view );
                    ?>
                </div>
            </div>
            <?php endif; ?>

            <table class="widefat ev-table-list">
                <thead>
                    <tr>
                        <?php if ( $evda_can_bulk ) : ?>
                            <td class="manage-column check-column"><label class="screen-reader-text" for="evda-select-all"><?php esc_html_e( 'Select all', 'employee-verification-document-authentication' ); ?></label><input type="checkbox" id="evda-select-all"></td>
                        <?php endif; ?>
                        <th><?php esc_html_e( 'Photo', 'employee-verification-document-authentication' ); ?></th>
                        <th><?php esc_html_e( 'Employee ID', 'employee-verification-document-authentication' ); ?></th>
                        <th><?php esc_html_e( 'Name', 'employee-verification-document-authentication' ); ?></th>
                        <th><?php esc_html_e( 'Position / Dept', 'employee-verification-document-authentication' ); ?></th>
                        <th><?php esc_html_e( 'Status', 'employee-verification-document-authentication' ); ?></th>
                        <th class="evda-th-center">🪪 <?php esc_html_e( 'ID Card', 'employee-verification-document-authentication' ); ?></th>
                        <th class="evda-th-center">🎓 <?php esc_html_e( 'Internship Letter', 'employee-verification-document-authentication' ); ?></th>
                        <th class="evda-th-center">💼 <?php esc_html_e( 'Experience Letter', 'employee-verification-document-authentication' ); ?></th>
                        <th class="evda-th-center">📄 <?php esc_html_e( 'Other Letters', 'employee-verification-document-authentication' ); ?></th>
                        <th><?php esc_html_e( 'Actions', 'employee-verification-document-authentication' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php if ( empty( $employees ) ) : ?>
                    <tr><td colspan="11" class="evda-td-center"><?php esc_html_e( 'No employees found.', 'employee-verification-document-authentication' ); ?></td></tr>
                <?php else : ?>
                    <?php
                    $evda_other_types = EVDA_LetterTypes::get_active();
                    foreach ( $employees as $emp ) :
                        $docs = $docs_map[ $emp->employee_id ] ?? array( 'internship' => null, 'experience' => null );
                        $evda_letter_cells = array(
                            'internship' => array( $docs['internship'], __( 'Internship Letter', 'employee-verification-document-authentication' ), 'ev-btn-intern', '🎓' ),
                            'experience' => array( $docs['experience'], __( 'Experience Letter', 'employee-verification-document-authentication' ), 'ev-btn-exp', '💼' ),
                        );
                    ?>
                    <tr>
                        <?php if ( $evda_can_bulk ) : ?>
                            <th scope="row" class="check-column"><label class="screen-reader-text" for="evda-emp-cb-<?php echo absint( $emp->id ); ?>"><?php echo esc_html( sprintf( /* translators: %s: employee name */ __( 'Select %s', 'employee-verification-document-authentication' ), $emp->full_name ) ); ?></label><input type="checkbox" class="evda-emp-cb" id="evda-emp-cb-<?php echo absint( $emp->id ); ?>" value="<?php echo absint( $emp->id ); ?>" data-name="<?php echo esc_attr( $emp->full_name ); ?>"></th>
                        <?php endif; ?>
                        <td><?php if ( $emp->photo_url ) echo wp_kses( '<img src="' . esc_url( $emp->photo_url ) . '" class="ev-thumb" alt="">', array( 'img' => array( 'src' => true, 'class' => true, 'alt' => true ) ) ); else echo '<span class="ev-no-photo">👤</span>'; ?></td>
                        <td><code><?php echo esc_html($emp->employee_id); ?></code></td>
                        <td><strong><?php echo esc_html($emp->full_name); ?></strong></td>
                        <td><span class="evda-pos-text"><?php echo esc_html($emp->position); ?></span><br><small class="evda-dept-text"><?php echo esc_html($emp->department); ?></small></td>
                        <td><span class="ev-status ev-status-<?php echo esc_attr(strtolower(str_replace(' ','-',$emp->status))); ?>"><?php echo esc_html( EVDA_Shortcodes::employee_status_label( $emp->status ) ); ?></span></td>
                        <td class="ev-letter-cell evda-th-center evda-idcard-cell"><?php EVDA_ID_Card::render_cell( $emp, $cards_map[ $emp->employee_id ] ?? null ); ?></td>

                        <?php foreach ( $evda_letter_cells as $evda_type => $evda_cell ) :
                            $evda_doc = $evda_cell[0]; ?>
                        <td class="ev-letter-cell evda-th-center">
                            <?php if ( $evda_doc && 'revoked' !== EVDA_Document::effective_status( $evda_doc ) ) :
                                $evda_st = EVDA_Document::effective_status( $evda_doc ); ?>
                                <div class="ev-letter-issued">
                                    <span class="ev-issued-badge"><?php echo esc_html( 'valid' === $evda_st ? '✅ ' . __( 'Issued', 'employee-verification-document-authentication' ) : EVDA_Document::status_label( $evda_st ) ); ?></span>
                                    <div class="ev-letter-meta"><?php echo esc_html( wp_date( 'd M Y', strtotime( $evda_doc->issue_date . ' 00:00:00 UTC' ), new DateTimeZone( 'UTC' ) ) ); ?></div>
                                    <div class="ev-letter-actions">
                                        <?php if ( $evda_doc->pdf_path ) : ?>
                                            <a href="<?php echo esc_url( EVDA_PDF::get_pdf_url( $evda_doc->pdf_path ) ); ?>" target="_blank" class="ev-link-btn">📄 <?php esc_html_e( 'View', 'employee-verification-document-authentication' ); ?></a>
                                        <?php endif; ?>
                                        <a href="<?php echo esc_url( EVDA_Document::get_verification_url( $evda_doc->verification_id ) ); ?>" target="_blank" class="ev-link-btn">🔗 <?php esc_html_e( 'Verify', 'employee-verification-document-authentication' ); ?></a>
                                        <?php if ( in_array( $evda_st, array( 'valid', 'expired' ), true ) && current_user_can( 'evda_revoke_documents' ) ) : // 1.9.9: issued letters are revoked, never deleted from here. ?>
                                        <button type="button" class="ev-link-btn ev-link-delete evda-emp-revoke-doc"
                                            data-vid="<?php echo esc_attr( $evda_doc->verification_id ); ?>"
                                            data-label="<?php echo esc_attr( sprintf( /* translators: 1: letter type, 2: employee name */ __( '%1$s for %2$s', 'employee-verification-document-authentication' ), $evda_cell[1], $emp->full_name ) ); ?>">
                                            ⛔ <?php esc_html_e( 'Revoke', 'employee-verification-document-authentication' ); ?>
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php else : ?>
                                <button class="button button-small <?php echo esc_attr( $evda_cell[2] ); ?> ev-gen-doc"
                                    data-empid="<?php echo esc_attr($emp->employee_id); ?>"
                                    data-empname="<?php echo esc_attr($emp->full_name); ?>"
                                    <?php if ( 'internship' === $evda_type ) : ?>
                                    data-intern-start="<?php echo esc_attr($emp->intern_start ?? ''); ?>"
                                    data-intern-end="<?php echo esc_attr($emp->intern_end ?? ''); ?>"
                                    <?php endif; ?>
                                    data-type="<?php echo esc_attr( $evda_type ); ?>">
                                    <?php echo esc_html( $evda_cell[3] ); ?> <?php esc_html_e( 'Generate', 'employee-verification-document-authentication' ); ?>
                                </button>
                            <?php endif; ?>
                        </td>
                        <?php endforeach; ?>

                        <td class="evda-other-letters-cell evda-th-center">
                            <?php if ( ! empty( $evda_other_types ) ) : ?>
                            <div class="evda-dropdown">
                                <button type="button" class="button button-small evda-dropdown-toggle"
                                        data-emp="<?php echo esc_attr( $emp->employee_id ); ?>"
                                        data-empname="<?php echo esc_attr( $emp->full_name ); ?>">
                                    📄 <?php esc_html_e( 'Other Letters', 'employee-verification-document-authentication' ); ?> ▾
                                </button>
                                <div class="evda-dropdown-menu evda-dropdown-menu--right">
                                    <?php foreach ( $evda_other_types as $ot ) : ?>
                                        <a href="#"
                                           class="evda-dropdown-item evda-other-letter-btn"
                                           data-emp="<?php echo esc_attr( $emp->employee_id ); ?>"
                                           data-empname="<?php echo esc_attr( $emp->full_name ); ?>"
                                           data-type="<?php echo esc_attr( $ot['slug'] ); ?>"
                                           data-typename="<?php echo esc_attr( $ot['name'] ); ?>"
                                           data-fields="<?php echo esc_attr( wp_json_encode( $ot['extra_fields'] ?? array() ) ); ?>">
                                            <?php echo esc_html( $ot['name'] ); ?>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php else : ?>
                            <span style="color:#aaa;font-size:12px;">-</span>
                            <?php endif; ?>
                        </td>

                        <td class="ev-actions evda-td-actions">
                            <a href="<?php echo esc_url( wp_nonce_url( admin_url('admin.php?page=evda-employees&action=edit&id='.$emp->id), 'evda_edit_employee_'.$emp->id ) ); ?>" class="button button-small">✏️ <?php esc_html_e( 'Edit', 'employee-verification-document-authentication' ); ?></a>
                            <?php if ( 'archived' === $view ) : ?>
                                <button class="button button-small evda-restore-emp evda-delete-mt" data-id="<?php echo absint( $emp->id ); ?>">↩ <?php esc_html_e( 'Restore', 'employee-verification-document-authentication' ); ?></button>
                                <button class="button button-small button-link-delete evda-purge-emp evda-delete-mt" data-id="<?php echo absint( $emp->id ); ?>" data-empid="<?php echo esc_attr( $emp->employee_id ); ?>">🗑 <?php esc_html_e( 'Delete permanently', 'employee-verification-document-authentication' ); ?></button>
                            <?php else : ?>
                                <button class="button button-small button-link-delete ev-delete-emp evda-delete-btn evda-delete-mt" data-id="<?php echo absint( $emp->id ); ?>">🗑 <?php esc_html_e( 'Delete', 'employee-verification-document-authentication' ); ?></button>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>

            <?php if ( $pages > 1 ) : ?>
            <div class="tablenav bottom">
                <div class="tablenav-pages">
                    <?php
                    echo wp_kses_post( paginate_links( array(
                        'base'    => add_query_arg( array(
                            'paged'      => '%#%',
                            's'          => $search,
                            'department' => $department,
                            'status'     => $status,
                            'view'       => 'archived' === $view ? 'archived' : false,
                        ) ),
                        'format'  => '',
                        'current' => $paged,
                        'total'   => $pages,
                    ) ) );
                    ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <?php
        /**
         * Fires after the Employees list (1.8.6), for an add-on's dialogs.
         *
         * @param string $view          List view: 'active' or 'archived'.
         * @param bool   $has_bulk_bar  True when bulk actions are shown.
         */
        do_action( 'evda_employees_list_after', $view, $evda_can_bulk );
        ?>

        <!-- Generate Doc Modal -->
        <div id="ev-gen-doc-modal" class="ev-modal evda-hidden">
            <div class="ev-modal-content">
                <h2 id="ev-modal-title"><?php esc_html_e( 'Generate Document', 'employee-verification-document-authentication' ); ?></h2>
                <p id="ev-modal-desc" class="evda-modal-desc"></p>
                <input type="hidden" id="ev-modal-empid">
                <input type="hidden" id="ev-modal-type">

                <!-- Internship fields -->
                <div id="ev-modal-intern-wrap" class="evda-hidden">
                    <div class="evda-modal-intern-box">
                        <label class="evda-modal-label">📅 <?php esc_html_e( 'Internship Start Date:', 'employee-verification-document-authentication' ); ?></label>
                        <input type="date" id="ev-modal-intern-start" class="evda-modal-date-input-mb">
                        <label class="evda-modal-label">📅 <?php esc_html_e( 'Internship End / Completion Date:', 'employee-verification-document-authentication' ); ?></label>
                        <input type="date" id="ev-modal-intern-end" class="evda-modal-date-input">
                        <small class="evda-modal-hint"><?php esc_html_e( 'These will appear on the internship completion letter.', 'employee-verification-document-authentication' ); ?></small>
                    </div>
                </div>

                <!-- Experience fields -->
                <div id="ev-modal-leaving-wrap" class="evda-hidden">
                    <div class="evda-modal-leaving-box">
                        <label class="evda-modal-label">📅 <?php esc_html_e( 'Last Working Day (Leaving Date):', 'employee-verification-document-authentication' ); ?></label>
                        <input type="date" id="ev-modal-leaving" class="evda-modal-date-input">
                        <small class="evda-modal-hint"><?php esc_html_e( 'This will appear on the experience letter.', 'employee-verification-document-authentication' ); ?></small>
                    </div>
                </div>

                <!-- ID card (1.9.0) -->
                <div id="ev-modal-idcard-wrap" class="evda-hidden">
                    <div class="evda-modal-leaving-box">
                        <p class="evda-modal-hint" id="ev-modal-idcard-photo" style="display:none;color:#996800;">⚠️ <?php esc_html_e( 'This employee has no photo, so the card will show their initials instead. To add a photo, cancel and edit the employee first.', 'employee-verification-document-authentication' ); ?></p>
                        <small class="evda-modal-hint"><?php esc_html_e( 'The card shows the employee\'s current name, position, photo and the details chosen under Settings > ID Cards. They are fixed on the card when it is issued.', 'employee-verification-document-authentication' ); ?></small>
                    </div>
                </div>

                <div class="evda-modal-validity-box">
                    <label class="evda-modal-label" for="ev-modal-valid-until"><?php esc_html_e( 'Valid until (optional):', 'employee-verification-document-authentication' ); ?></label>
                    <input type="date" id="ev-modal-valid-until" class="evda-modal-date-input">
                    <small class="evda-modal-hint"><?php esc_html_e( 'Filled in from the letter type\'s default validity (Settings > Letters). Change it, or clear it for a letter that never expires.', 'employee-verification-document-authentication' ); ?></small>
                </div>

                <div class="evda-modal-actions">
                    <button class="button button-primary evda-modal-confirm" id="ev-modal-confirm">✅ <?php esc_html_e( 'Generate Letter', 'employee-verification-document-authentication' ); ?></button>
                    <button class="button evda-modal-cancel" id="ev-modal-cancel"><?php esc_html_e( 'Cancel', 'employee-verification-document-authentication' ); ?></button>
                </div>
                <div id="ev-modal-result" class="evda-modal-result"></div>
            </div>
        </div>

        <!-- ============================================================ -->
        <!-- Other Letters Modal                                           -->
        <!-- ============================================================ -->
        <div id="evda-other-letter-modal" class="ev-modal" style="display:none;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,.55);z-index:99999;">
            <div style="background:#fff;border-radius:8px;max-width:520px;width:94%;margin:60px auto;padding:28px 30px;box-shadow:0 8px 32px rgba(0,0,0,.18);position:relative;">
                <button type="button" id="evda-other-modal-close" style="position:absolute;top:12px;right:14px;background:none;border:none;font-size:22px;cursor:pointer;color:#888;">&times;</button>
                <h3 id="evda-other-modal-title" style="margin:0 0 6px;font-size:17px;color:#1d2327;"></h3>
                <p id="evda-other-modal-emp" style="margin:0 0 18px;color:#555;font-size:13px;"></p>
                <div id="evda-other-modal-fields"></div>
                <div class="evda-ol-field-row">
                    <label for="evda-other-valid-until"><?php esc_html_e( 'Valid until (optional)', 'employee-verification-document-authentication' ); ?></label>
                    <input type="date" id="evda-other-valid-until">
                    <small class="evda-modal-hint"><?php esc_html_e( 'Filled in from this letter type\'s default validity. Clear it for a letter that never expires.', 'employee-verification-document-authentication' ); ?></small>
                </div>
                <div style="display:flex;gap:10px;margin-top:20px;">
                    <button type="button" id="evda-other-modal-confirm" class="button button-primary" style="flex:1;padding:10px;">
                        <?php esc_html_e( 'Generate Letter', 'employee-verification-document-authentication' ); ?>
                    </button>
                    <button type="button" id="evda-other-modal-cancel" class="button" style="padding:10px 20px;">
                        <?php esc_html_e( 'Cancel', 'employee-verification-document-authentication' ); ?>
                    </button>
                </div>
                <div id="evda-other-modal-result" style="margin-top:14px;font-size:13px;"></div>
            </div>
        </div>
        <?php
    }

    private function render_employee_form( $id = 0 ) {
        $emp     = $id ? EVDA_Employee::get_by_id($id) : null;
        $cf_defs = get_option('evda_custom_field_defs', array());
        $cf_vals = $emp ? EVDA_Employee::get_custom_fields($emp) : array();
        // Index existing cf values by key for quick lookup
        $cf_map  = array();
        foreach ($cf_vals as $v) { if (!empty($v['key'])) $cf_map[$v['key']] = $v; }
        ?>
        <div class="wrap ev-admin-wrap">
            <h1><?php echo esc_html( $id ? __( 'Edit Employee', 'employee-verification-document-authentication' ) : __( 'Add Employee', 'employee-verification-document-authentication' ) ); ?></h1>
            <a href="<?php echo esc_url( admin_url('admin.php?page=evda-employees') ); ?>" class="button">← <?php esc_html_e( 'Back to list', 'employee-verification-document-authentication' ); ?></a>
            <br><br>
            <form id="ev-employee-form" class="ev-form-admin">
                <input type="hidden" name="evda_emp_id" value="<?php echo absint( $id ); ?>">

                <!-- ── Core Fields ── -->
                <div class="ev-form-section">
                    <h3 class="ev-section-title">👤 <?php esc_html_e( 'Basic Information', 'employee-verification-document-authentication' ); ?></h3>
                    <table class="form-table">
                        <tr>
                            <th><label for="evda-f-employee-id"><?php esc_html_e( 'Employee ID', 'employee-verification-document-authentication' ); ?> *</label></th>
                            <td><input type="text" id="evda-f-employee-id" name="employee_id" required class="regular-text"
                                    value="<?php echo $emp ? esc_attr($emp->employee_id) : ''; ?>"
                                    placeholder="<?php esc_attr_e( 'e.g. EMP-001', 'employee-verification-document-authentication' ); ?>"></td>
                        </tr>
                        <tr>
                            <th><label for="evda-f-full-name"><?php esc_html_e( 'Full Name', 'employee-verification-document-authentication' ); ?> *</label></th>
                            <td><input type="text" id="evda-f-full-name" name="full_name" required class="regular-text"
                                    value="<?php echo $emp ? esc_attr($emp->full_name) : ''; ?>"></td>
                        </tr>
                        <tr>
                            <th><label for="evda-f-father"><?php esc_html_e( 'Father Name', 'employee-verification-document-authentication' ); ?></label></th>
                            <td><input type="text" id="evda-f-father" name="father_name" class="regular-text"
                                    value="<?php echo $emp ? esc_attr($emp->father_name ?? '') : ''; ?>"
                                    placeholder="<?php esc_attr_e( "Father's full name", 'employee-verification-document-authentication' ); ?>"></td>
                        </tr>
                        <tr>
                            <th><label for="evda-f-cnic"><?php echo esc_html( evda_national_id_label() ); ?></label></th>
                            <td>
                                <input type="text" id="evda-f-cnic" name="cnic" class="regular-text"
                                    value="<?php echo $emp ? esc_attr($emp->cnic ?? '') : ''; ?>"
                                    placeholder="<?php echo esc_attr( 'CNIC' === evda_national_id_label() ? 'e.g. 12345-6789012-3' : '' ); ?>">
                                <p class="description"><?php esc_html_e( 'National identity card number. Change the label under Settings > Verification.', 'employee-verification-document-authentication' ); ?></p>
                            </td>
                        </tr>
                        <?php if ( EVDA_Database::schema_170_ready() ) : ?>
                        <tr>
                            <th><label for="evda-f-dob"><?php esc_html_e( 'Date of Birth', 'employee-verification-document-authentication' ); ?></label></th>
                            <td>
                                <input type="date" id="evda-f-dob" name="date_of_birth" class="regular-text"
                                    value="<?php echo $emp ? esc_attr( (string) ( $emp->date_of_birth ?? '' ) ) : ''; ?>">
                                <p class="description"><?php esc_html_e( 'Optional. Never shown publicly. Used only when Settings > Verification asks visitors for the date of birth as a second detail, and in the {date_of_birth} placeholder.', 'employee-verification-document-authentication' ); ?></p>
                            </td>
                        </tr>
                        <?php endif; ?>
                        <tr>
                            <th><label for="evda-f-email"><?php esc_html_e( 'Email Address', 'employee-verification-document-authentication' ); ?></label></th>
                            <td>
                                <input type="email" id="evda-f-email" name="email" class="regular-text"
                                    value="<?php echo $emp ? esc_attr($emp->email ?? '') : ''; ?>"
                                    placeholder="employee@example.com">
                                <p class="description"><?php esc_html_e( 'Used to auto-send letters when generated.', 'employee-verification-document-authentication' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="ev-photo-url"><?php esc_html_e( 'Profile Photo', 'employee-verification-document-authentication' ); ?></label></th>
                            <td>
                                <input type="text" name="photo_url" id="ev-photo-url" class="regular-text"
                                    value="<?php echo $emp ? esc_url( (string) $emp->photo_url ) : ''; ?>">
                                <button type="button" class="button" id="ev-upload-photo">📷 <?php esc_html_e( 'Upload Photo', 'employee-verification-document-authentication' ); ?></button>
                                <?php if ($emp && $emp->photo_url) : ?>
                                    <br><img src="<?php echo esc_url($emp->photo_url); ?>" class="evda-photo-img" alt="<?php echo esc_attr($emp->full_name); ?>">
                                <?php endif; ?>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- ── Employment Details ── -->
                <div class="ev-form-section">
                    <h3 class="ev-section-title">💼 <?php esc_html_e( 'Employment Details', 'employee-verification-document-authentication' ); ?></h3>
                    <table class="form-table">
                        <tr>
                            <th><label for="evda-f-position"><?php esc_html_e( 'Position', 'employee-verification-document-authentication' ); ?> *</label></th>
                            <td><input type="text" id="evda-f-position" name="position" required class="regular-text"
                                    value="<?php echo $emp ? esc_attr($emp->position) : ''; ?>"></td>
                        </tr>
                        <tr>
                            <th><label for="evda-f-department"><?php esc_html_e( 'Department', 'employee-verification-document-authentication' ); ?> *</label></th>
                            <td><input type="text" id="evda-f-department" name="department" required class="regular-text"
                                    value="<?php echo $emp ? esc_attr($emp->department) : ''; ?>"></td>
                        </tr>
                        <tr>
                            <th><label for="evda-f-joining"><?php esc_html_e( 'Joining Date', 'employee-verification-document-authentication' ); ?></label></th>
                            <td><input type="date" id="evda-f-joining" name="joining_date" class="regular-text"
                                    value="<?php echo $emp ? esc_attr($emp->joining_date ?? '') : ''; ?>"></td>
                        </tr>
                        <tr>
                            <th><label for="ev-status-select"><?php esc_html_e( 'Status', 'employee-verification-document-authentication' ); ?> *</label></th>
                            <td>
                                <select name="status" id="ev-status-select">
                                    <?php foreach (array('Active','Intern','Former Employee') as $st) : ?>
                                        <option value="<?php echo esc_attr( $st ); ?>" <?php selected($emp ? $emp->status : 'Active', $st); ?>><?php echo esc_html( EVDA_Shortcodes::employee_status_label( $st ) ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                        <tr class="ev-row-intern<?php echo esc_attr( ( $emp && $emp->status === 'Intern' ) ? '' : ' evda-hidden' ); ?>">
                            <th><label for="evda-f-intern-start"><?php esc_html_e( 'Internship Start', 'employee-verification-document-authentication' ); ?></label></th>
                            <td><input type="date" id="evda-f-intern-start" name="intern_start" class="regular-text"
                                    value="<?php echo $emp ? esc_attr($emp->intern_start ?? '') : ''; ?>"></td>
                        </tr>
                        <tr class="ev-row-intern<?php echo esc_attr( ( $emp && $emp->status === 'Intern' ) ? '' : ' evda-hidden' ); ?>">
                            <th><label for="evda-f-intern-end"><?php esc_html_e( 'Internship End / Completion Date', 'employee-verification-document-authentication' ); ?></label></th>
                            <td><input type="date" id="evda-f-intern-end" name="intern_end" class="regular-text"
                                    value="<?php echo $emp ? esc_attr($emp->intern_end ?? '') : ''; ?>"></td>
                        </tr>
                        <tr class="ev-row-former<?php echo esc_attr( ( $emp && $emp->status === 'Former Employee' ) ? '' : ' evda-hidden' ); ?>">
                            <th><label for="evda-f-leaving"><?php esc_html_e( 'Leaving Date', 'employee-verification-document-authentication' ); ?></label></th>
                            <td>
                                <input type="date" id="evda-f-leaving" name="leaving_date" class="regular-text"
                                    value="<?php echo $emp ? esc_attr($emp->leaving_date ?? '') : ''; ?>">
                                <p class="description"><?php esc_html_e( 'Shown publicly on the Employee Verification page.', 'employee-verification-document-authentication' ); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- ── Tasks Completed ── -->
                <div class="ev-form-section">
                    <h3 class="ev-section-title">📋 <?php esc_html_e( 'Tasks Completed', 'employee-verification-document-authentication' ); ?></h3>
                    <table class="form-table">
                        <tr>
                            <th><label for="evda-f-tasks"><?php esc_html_e( 'Tasks / Responsibilities', 'employee-verification-document-authentication' ); ?></label></th>
                            <td>
                                <textarea id="evda-f-tasks" name="tasks_completed" rows="4" class="large-text"
                                    placeholder="<?php esc_attr_e( 'e.g. Virtual Assistant, Data Entry, Email Handling, Social Media Management', 'employee-verification-document-authentication' ); ?>"><?php echo $emp ? esc_textarea($emp->tasks_completed ?? '') : ''; ?></textarea>
                                <p class="description">
                                    <?php
                                    /* translators: %s: the {tasks_section} placeholder */
                                    printf( esc_html__( 'Comma-separated list. These appear as a bullet list in the letter using the %s placeholder.', 'employee-verification-document-authentication' ), '<code>{tasks_section}</code>' );
                                    ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- ── Custom Fields ── -->
                <?php if (!empty($cf_defs)) : ?>
                <div class="ev-form-section">
                    <h3 class="ev-section-title">🔧 <?php esc_html_e( 'Custom Fields', 'employee-verification-document-authentication' ); ?></h3>
                    <table class="form-table">
                        <?php foreach ($cf_defs as $cf) :
                            $key   = $cf['key'];
                            $saved = $cf_map[$key] ?? array();
                        ?>
                        <tr>
                            <th><label for="evda-cf-<?php echo esc_attr( $key ); ?>"><?php echo esc_html($cf['label']); ?></label></th>
                            <td>
                                <input type="text" id="evda-cf-<?php echo esc_attr( $key ); ?>" name="evda_cf_val[<?php echo esc_attr($key); ?>]"
                                    class="regular-text"
                                    value="<?php echo esc_attr($saved['value'] ?? ''); ?>"<?php echo ! empty( $cf['help'] ) ? ' aria-describedby="evda-cf-help-' . esc_attr( $key ) . '"' : ''; ?>>
                                <label class="evda-cf-label-wrap">
                                    <input type="checkbox" name="evda_cf_show[<?php echo esc_attr($key); ?>]" value="1"
                                        <?php checked(!empty($saved['show_in_letter'])); ?>>
                                    <?php esc_html_e( 'Show in letter', 'employee-verification-document-authentication' ); ?>
                                </label>
                                <?php if ( ! empty( $cf['help'] ) ) : ?>
                                    <p class="description" id="evda-cf-help-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( (string) $cf['help'] ); ?></p>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </table>
                </div>
                <?php else : ?>
                <p class="evda-form-hint">
                    <?php esc_html_e( 'No custom fields defined yet.', 'employee-verification-document-authentication' ); ?>
                    <?php if ( current_user_can( 'evda_manage_settings' ) ) : ?>
                    <a href="<?php echo esc_url( EVDA_Settings::url( 'custom_fields', 'add' ) ); ?>"><?php esc_html_e( 'Add them under Settings → Custom Fields.', 'employee-verification-document-authentication' ); ?></a>
                    <?php endif; ?>
                </p>
                <?php endif; ?>

                <div class="ev-form-section evda-form-section-bare">
                    <button type="submit" class="button button-primary button-large">💾 <?php esc_html_e( 'Save Employee', 'employee-verification-document-authentication' ); ?></button>
                    <span id="ev-save-result" class="evda-save-result"></span>
                </div>
            </form>

            <?php if ( $emp ) : ?>
            <div class="ev-form-section">
                <h3 class="ev-section-title">🕑 <?php esc_html_e( 'Timeline', 'employee-verification-document-authentication' ); ?></h3>
                <?php if ( EVDA_Employee::is_archived( $emp ) ) : ?>
                    <p><strong><?php esc_html_e( 'This employee is archived.', 'employee-verification-document-authentication' ); ?></strong></p>
                <?php endif; ?>
                <?php EVDA_Audit_Log::render_timeline( EVDA_Audit_Log::for_object( 'employee', $emp->employee_id ), EVDA_Audit_Log::verifications_for_employee( $emp->id ) ); ?>
            </div>
            <?php endif; ?>
        </div>

        <?php
    }

    // =========================================================================
    // Documents page
    // =========================================================================
    public function page_documents() {
        if ( ! current_user_can( 'evda_view' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'employee-verification-document-authentication' ) );
        }
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only navigation
        $view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
        $vid  = isset( $_GET['vid'] ) ? sanitize_text_field( wp_unslash( $_GET['vid'] ) ) : '';
        $done = isset( $_GET['evda_done'] ) ? sanitize_text_field( wp_unslash( $_GET['evda_done'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if ( 'details' === $view && '' !== $vid ) {
            $this->render_document_details( $vid );
            return;
        }

        if ( ! EVDA_Database::schema_ready() ) {
            echo '<div class="wrap ev-admin-wrap"><h1>' . esc_html__( 'Issued Documents', 'employee-verification-document-authentication' ) . '</h1><p>' . esc_html__( 'The documents list becomes available after the database update shown at the top of this page.', 'employee-verification-document-authentication' ) . '</p></div>';
            return;
        }

        $table = new EVDA_Documents_Table();
        $table->prepare_items();
        ?>
        <div class="wrap ev-admin-wrap">
            <h1 class="wp-heading-inline"><?php esc_html_e( 'Issued Documents', 'employee-verification-document-authentication' ); ?></h1>
            <hr class="wp-header-end">
            <?php if ( '' !== $done ) : ?>
                <div class="notice notice-success is-dismissible"><p><?php echo esc_html( $done ); ?></p></div>
            <?php endif; ?>
            <form method="get">
                <input type="hidden" name="page" value="evda-documents">
                <?php
                $table->search_box( __( 'Search ID, reference or name', 'employee-verification-document-authentication' ), 'evda-doc-search' );
                $table->display();
                ?>
            </form>
        </div>
        <?php
    }

    /** One document with its status history and verification attempts. */
    /**
     * Action buttons at the top of Document details (2.1.0). They use the same AJAX
     * handlers and capabilities as the row actions of the Documents list.
     *
     * @param object $doc    Document row.
     * @param string $status Effective status.
     */
    private function render_detail_actions( $doc, $status ) {
        $vid     = (string) $doc->verification_id;
        $button  = function ( $action, $label, $extra = '' ) use ( $vid ) {
            return '<button type="button" class="button evda-doc-action" data-doc-action="' . esc_attr( $action ) . '" data-vid="' . esc_attr( $vid ) . '"' . $extra . '>' . esc_html( $label ) . '</button>';
        };
        $actions = array();
        if ( current_user_can( 'evda_issue_documents' ) && 'superseded' !== $status ) {
            $actions['email'] = $button( 'email', __( 'Email again', 'employee-verification-document-authentication' ) );
            if ( empty( $doc->is_manual ) ) {
                $details_base       = admin_url( 'admin.php?page=evda-documents&view=details&vid=' );
                $actions['reissue'] = $button( 'reissue', __( 'Reissue', 'employee-verification-document-authentication' ), ' data-after="details" data-details-url="' . esc_attr( $details_base ) . '"' );
            }
        }
        if ( EVDA_Database::schema_ready() ) {
            if ( current_user_can( 'evda_issue_documents' ) && ! EVDA_Snapshot::is_snapshot( $doc ) && ! empty( $doc->pdf_path ) ) {
                $actions['freeze'] = $button( 'freeze', __( 'Freeze content', 'employee-verification-document-authentication' ) );
            } elseif ( current_user_can( 'evda_revoke_documents' ) && EVDA_Snapshot::is_snapshot( $doc ) ) {
                $actions['unfreeze'] = $button( 'unfreeze', __( 'Unfreeze content', 'employee-verification-document-authentication' ) );
            }
            if ( current_user_can( 'evda_revoke_documents' ) ) {
                if ( in_array( $status, array( 'valid', 'expired' ), true ) ) {
                    $actions['revoke'] = $button( 'revoke', __( 'Revoke…', 'employee-verification-document-authentication' ) );
                } elseif ( in_array( $status, array( 'revoked', 'suspended' ), true ) ) {
                    $actions['reactivate'] = $button( 'reactivate', __( 'Reactivate', 'employee-verification-document-authentication' ) );
                }
            }
        }
        /**
         * Filters the action buttons at the top of Document details (2.1.0).
         * Add-ons can add buttons, for example PDF, signatories or approval.
         *
         * @param array  $actions Key => button or link HTML (escaped).
         * @param object $doc     Document row.
         * @param string $status  Effective status.
         */
        $actions = (array) apply_filters( 'evda_document_detail_actions', $actions, $doc, $status );
        if ( ! $actions ) {
            return;
        }
        echo '<p class="evda-detail-actions">' . implode( ' ', array_map( 'strval', $actions ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each item is escaped where it is built
    }

    private function render_document_details( $vid ) {
        $doc = EVDA_Document::get_by_verification_id( $vid );
        echo '<div class="wrap ev-admin-wrap">';
        echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=evda-documents' ) ) . '">← ' . esc_html__( 'Back to documents', 'employee-verification-document-authentication' ) . '</a></p>';
        if ( ! $doc ) {
            echo '<p>' . esc_html__( 'Document not found.', 'employee-verification-document-authentication' ) . '</p></div>';
            return;
        }
        $employee = EVDA_Employee::get_by_employee_id( $doc->employee_id );
        $status   = EVDA_Document::effective_status( $doc );
        $snapshot = EVDA_Snapshot::read( $doc );
        $rows     = array(
            __( 'Verification ID', 'employee-verification-document-authentication' ) => $doc->verification_id,
            __( 'Type', 'employee-verification-document-authentication' )            => EVDA_LetterTypes::get_label( $doc->document_type ),
            __( 'Employee', 'employee-verification-document-authentication' )        => ( $employee ? $employee->full_name . ' (' . $doc->employee_id . ')' : $doc->employee_id ),
            __( 'Issue date', 'employee-verification-document-authentication' )      => $doc->issue_date,
            __( 'Valid until', 'employee-verification-document-authentication' )     => ! empty( $doc->expires_at ) ? $doc->expires_at : __( 'No expiry', 'employee-verification-document-authentication' ),
            __( 'Status', 'employee-verification-document-authentication' )          => EVDA_Document::status_label( $status ),
        );
        if ( ! empty( $doc->revoke_reason ) ) {
            $rows[ __( 'Revoke reason', 'employee-verification-document-authentication' ) ] = $doc->revoke_reason;
        }
        if ( ! empty( $doc->superseded_by ) ) {
            $rows[ __( 'Replaced by', 'employee-verification-document-authentication' ) ] = $doc->superseded_by;
        }
        if ( ! empty( $doc->issued_by ) ) {
            $rows[ __( 'Issued by', 'employee-verification-document-authentication' ) ] = EVDA_Audit_Log::user_label( $doc->issued_by );
        }
        if ( $snapshot ) {
            $rows[ __( 'Content', 'employee-verification-document-authentication' ) ] = $snapshot['intact']
                ? __( 'Fixed at issue (integrity check passed)', 'employee-verification-document-authentication' )
                : __( 'Fixed at issue, but the stored content no longer matches its hash. The record may have been edited directly in the database.', 'employee-verification-document-authentication' );
        } else {
            $rows[ __( 'Content', 'employee-verification-document-authentication' ) ] = empty( $doc->pdf_path ) ? __( 'No letter (imported record)', 'employee-verification-document-authentication' ) : __( 'Live (built from current data each time it is opened)', 'employee-verification-document-authentication' );
        }
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only message after a redirect
        $expiry_msg = isset( $_GET['evda_expiry_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['evda_expiry_msg'] ) ) : '';
        $expiry_ok  = isset( $_GET['evda_expiry_ok'] ) && '1' === $_GET['evda_expiry_ok'];
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        ?>
        <h1><?php esc_html_e( 'Document details', 'employee-verification-document-authentication' ); ?></h1>
        <?php if ( '' !== $expiry_msg ) : ?>
            <div class="notice <?php echo $expiry_ok ? 'notice-success' : 'notice-error'; ?> is-dismissible"><p><?php echo esc_html( $expiry_msg ); ?></p></div>
        <?php endif; ?>
        <?php $this->render_detail_actions( $doc, $status ); ?>
        <table class="widefat striped" style="max-width:760px;">
            <?php foreach ( $rows as $label => $value ) : ?>
                <tr><th style="width:200px;"><?php echo esc_html( $label ); ?></th><td><?php echo esc_html( $value ); ?></td></tr>
            <?php endforeach; ?>
        </table>
        <p>
            <?php if ( ! empty( $doc->pdf_path ) ) : ?>
                <a class="button" target="_blank" href="<?php echo esc_url( EVDA_PDF::get_pdf_url( $doc->pdf_path ) ); ?>"><?php esc_html_e( 'Open letter', 'employee-verification-document-authentication' ); ?></a>
            <?php endif; ?>
            <a class="button" target="_blank" href="<?php echo esc_url( EVDA_Document::get_verification_url( $doc->verification_id ) ); ?>"><?php esc_html_e( 'Open verification page', 'employee-verification-document-authentication' ); ?></a>
        </p>
        <?php
        $can_freeze   = current_user_can( 'evda_issue_documents' ) && ! $snapshot && ! empty( $doc->pdf_path );
        $can_unfreeze = current_user_can( 'evda_revoke_documents' ) && $snapshot;
        $can_restore  = current_user_can( 'evda_revoke_documents' ) && EVDA_Document::has_stored_copy( $doc );
        if ( EVDA_Database::schema_ready() && ( $can_freeze || $can_unfreeze || $can_restore ) ) :
            ?>
            <h2 id="evda-letter-content"><?php esc_html_e( 'Letter content', 'employee-verification-document-authentication' ); ?></h2>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="evda-content-form">
                <input type="hidden" name="action" value="evda_content_form">
                <input type="hidden" name="verification_id" value="<?php echo esc_attr( $doc->verification_id ); ?>">
                <?php wp_nonce_field( 'evda_content_' . $doc->verification_id ); ?>
                <?php if ( $can_unfreeze ) : ?>
                    <p class="description"><?php esc_html_e( 'Fixed: the letter always shows the wording it had when it was issued or frozen. Unfreezing makes it follow the current employee record and template, so the text may change from what the employee received. The fixed wording is kept and can be restored.', 'employee-verification-document-authentication' ); ?></p>
                    <p><label><input type="checkbox" required> <?php esc_html_e( 'I understand the letter text may change.', 'employee-verification-document-authentication' ); ?></label></p>
                    <button type="submit" name="evda_op" value="unfreeze" class="button"><?php esc_html_e( 'Unfreeze content', 'employee-verification-document-authentication' ); ?></button>
                <?php else : ?>
                    <p class="description"><?php esc_html_e( 'Live: the letter is built from the current employee record and template each time it is opened.', 'employee-verification-document-authentication' ); ?></p>
                    <?php if ( $can_restore ) : ?>
                        <button type="submit" name="evda_op" value="restore" class="button button-primary"><?php esc_html_e( 'Restore fixed wording', 'employee-verification-document-authentication' ); ?></button>
                        <span class="description"><?php esc_html_e( 'Shows the exact wording the letter had before it was unfrozen.', 'employee-verification-document-authentication' ); ?></span><br><br>
                    <?php endif; ?>
                    <?php if ( $can_freeze ) : ?>
                        <button type="submit" name="evda_op" value="freeze" class="button"><?php esc_html_e( 'Freeze current wording', 'employee-verification-document-authentication' ); ?></button>
                        <span class="description"><?php esc_html_e( 'Fixes the letter as it reads today.', 'employee-verification-document-authentication' ); ?></span>
                    <?php endif; ?>
                <?php endif; ?>
            </form>
        <?php endif; ?>
        <?php if ( current_user_can( 'evda_revoke_documents' ) && in_array( $status, array( 'valid', 'expired' ), true ) && EVDA_Database::schema_ready() ) : ?>
            <h2 id="evda-valid-until"><?php esc_html_e( 'Valid until', 'employee-verification-document-authentication' ); ?></h2>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="evda-expiry-form">
                <input type="hidden" name="action" value="evda_set_expiry_form">
                <input type="hidden" name="verification_id" value="<?php echo esc_attr( $doc->verification_id ); ?>">
                <?php wp_nonce_field( 'evda_set_expiry_' . $doc->verification_id ); ?>
                <input type="date" name="valid_until" id="evda-details-valid-until" value="<?php echo esc_attr( (string) $doc->expires_at ); ?>" min="<?php echo esc_attr( (string) $doc->issue_date ); ?>">
                <button type="submit" class="button button-primary"><?php esc_html_e( 'Save expiry date', 'employee-verification-document-authentication' ); ?></button>
                <span class="description"><?php esc_html_e( 'Clear the date for a letter that never expires. The verification page shows the new date at once; the letter text is not changed.', 'employee-verification-document-authentication' ); ?></span>
            </form>
        <?php endif; ?>
        <h2><?php esc_html_e( 'Timeline', 'employee-verification-document-authentication' ); ?></h2>
        <?php
        EVDA_Audit_Log::render_timeline( EVDA_Audit_Log::for_object( 'document', $doc->verification_id ), EVDA_Audit_Log::verifications_for_document( $doc->id ) );
        echo '</div>';
    }

    /**
     * Runs on load-{page} of the Documents screen, before any output (1.8.6).
     * Bulk actions moved to the Pro add-on in 1.8.6; this only gives add-ons a
     * place to handle the actions they add with evda_document_bulk_actions.
     */
    public function documents_screen_load() {
        /**
         * Fires when the Documents screen loads, before any output (1.8.6).
         *
         * The list form sends action (or action2), doc[] (verification IDs) and the
         * "bulk-documents" nonce. A handler checks the nonce and the user's
         * capability, then may send a file and exit, or redirect back with
         * evda_done=<message>, which the screen shows as a notice.
         */
        do_action( 'evda_documents_screen_load' );
    }

    // =========================================================================
    // Settings page
    // =========================================================================
    public function page_email_logs() {
        $per_page = 50;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination
        $paged    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
        $total    = EVDA_Email::count_logs();
        $logs     = EVDA_Email::get_logs( $per_page, ( $paged - 1 ) * $per_page );
        ?>
        <div class="wrap ev-admin-wrap">
            <h1>📧 <?php esc_html_e( 'Email Log', 'employee-verification-document-authentication' ); ?></h1>
            <p class="evda-log-desc">
                <?php
                printf(
                    /* translators: %d: number of log entries kept */
                    esc_html__( 'Every email the plugin tried to send when a letter was issued. The most recent %d entries are kept.', 'employee-verification-document-authentication' ),
                    (int) EVDA_Email::LOG_LIMIT
                );
                ?>
            </p>
            <?php if ( empty($logs) ) : ?>
                <p><?php esc_html_e( 'No emails have been sent yet.', 'employee-verification-document-authentication' ); ?></p>
            <?php else : ?>
                <table class="widefat">
                    <thead><tr><th><?php esc_html_e( 'Employee', 'employee-verification-document-authentication' ); ?></th><th><?php esc_html_e( 'Email', 'employee-verification-document-authentication' ); ?></th><th><?php esc_html_e( 'Type', 'employee-verification-document-authentication' ); ?></th><th><?php esc_html_e( 'Verification ID', 'employee-verification-document-authentication' ); ?></th><th><?php esc_html_e( 'Status', 'employee-verification-document-authentication' ); ?></th><th><?php esc_html_e( 'Sent At', 'employee-verification-document-authentication' ); ?></th></tr></thead>
                    <tbody>
                    <?php foreach ( $logs as $log ) : ?>
                        <tr>
                            <td><code><?php echo esc_html($log['employee_id']); ?></code></td>
                            <td><?php echo esc_html($log['email']); ?></td>
                            <td><?php echo esc_html( EVDA_LetterTypes::get_label( $log['type'] ) ); ?></td>
                            <td><code><?php echo esc_html($log['vid']); ?></code></td>
                            <td>
                                <?php if($log['sent']): ?>
                                    <span class="ev-status ev-status-active"><?php esc_html_e( 'Sent', 'employee-verification-document-authentication' ); ?></span>
                                <?php else: ?>
                                    <span class="ev-status ev-status-invalid"><?php esc_html_e( 'Failed', 'employee-verification-document-authentication' ); ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo esc_html($log['sent_at']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php
                $evda_pages = (int) ceil( $total / $per_page );
                if ( $evda_pages > 1 ) {
                    echo '<div class="tablenav"><div class="tablenav-pages">';
                    echo wp_kses_post( paginate_links( array(
                        'base'      => add_query_arg( 'paged', '%#%' ),
                        'format'    => '',
                        'current'   => $paged,
                        'total'     => $evda_pages,
                        'prev_text' => '&laquo;',
                        'next_text' => '&raquo;',
                    ) ) );
                    echo '</div></div>';
                }
                ?>
            <?php endif; ?>
        </div>
        <?php
    }

    // =========================================================================
    // AJAX handlers
    // =========================================================================

    /**
     * Safely reads a POST array field: assigns to an intermediate variable,
     * applies wp_unslash() to every element, then runs the sanitize callback.
     * This satisfies the WordPress.Security.ValidatedSanitizedInput sniff which
     * requires $_POST reads to be unslashed before sanitization and not passed
     * directly into array_map() calls.
     *
     * @param string   $field    The $_POST key to read.
     * @param callable $sanitize Sanitize callback, e.g. 'sanitize_text_field'.
     * @return array Sanitized array, or empty array if field is absent/not array.
     */
    /**
     * Reads a POST array field, unslashes every element, then sanitizes each
     * with the provided callback. $_POST is accessed only inside this method
     * so the scanner's taint trace terminates here.
     * Nonce must be verified by the caller before invoking this helper.
     *
     * @param string   $field    $_POST key.
     * @param callable $sanitize Sanitize function, e.g. 'sanitize_text_field'.
     * @return array
     */
    private static function sanitize_post_array( $field, $sanitize ) {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- caller verifies nonce
        if ( ! isset( $_POST[ $field ] ) || ! is_array( $_POST[ $field ] ) ) {
            return array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing
        }
        $raw = (array) $_POST[ $field ]; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        return array_map( $sanitize, array_map( 'wp_unslash', $raw ) );
    }

    /**
     * Reads a POST array field and returns it unslashed but NOT yet sanitized.
     * Caller is responsible for sanitizing each value individually.
     * Nonce must be verified by the caller before invoking this helper.
     *
     * @param string $field $_POST key.
     * @return array Unslashed array of raw values, or empty array.
     */
    private static function read_post_array( $field ) {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- caller verifies nonce
        if ( ! isset( $_POST[ $field ] ) || ! is_array( $_POST[ $field ] ) ) {
            return array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing
        }
        $raw = (array) $_POST[ $field ]; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        return array_map( 'wp_unslash', $raw );
    }

    private function verify_ajax( $cap = 'evda_view' ) {
        check_ajax_referer( 'evda_admin_nonce', 'nonce' );
        if ( ! current_user_can( $cap ) ) wp_send_json_error( __( 'Unauthorized.', 'employee-verification-document-authentication' ) );
    }

    public function ajax_save_employee() {
        $this->verify_ajax( 'evda_manage_employees' );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $id = absint( $_POST['evda_emp_id'] ?? 0 );
        // phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput
        $data = array(
            'employee_id'     => sanitize_text_field( wp_unslash( $_POST['employee_id']  ?? '' ) ),
            'full_name'       => sanitize_text_field( wp_unslash( $_POST['full_name']    ?? '' ) ),
            'father_name'     => sanitize_text_field( wp_unslash( $_POST['father_name']  ?? '' ) ),
            'cnic'            => sanitize_text_field( wp_unslash( $_POST['cnic']         ?? '' ) ),
            'email'           => sanitize_email( wp_unslash( $_POST['email']             ?? '' ) ),
            'position'        => sanitize_text_field( wp_unslash( $_POST['position']     ?? '' ) ),
            'department'      => sanitize_text_field( wp_unslash( $_POST['department']   ?? '' ) ),
            'joining_date'    => sanitize_text_field( wp_unslash( $_POST['joining_date'] ?? '' ) ),
            'leaving_date'    => sanitize_text_field( wp_unslash( $_POST['leaving_date'] ?? '' ) ),
            'intern_start'    => sanitize_text_field( wp_unslash( $_POST['intern_start'] ?? '' ) ),
            'intern_end'      => sanitize_text_field( wp_unslash( $_POST['intern_end']   ?? '' ) ),
            'status'          => sanitize_text_field( wp_unslash( $_POST['status']       ?? 'Active' ) ),
            'photo_url'       => esc_url_raw( wp_unslash( $_POST['photo_url']            ?? '' ) ),
            'tasks_completed' => sanitize_textarea_field( wp_unslash( $_POST['tasks_completed'] ?? '' ) ),
        );
        // Date of birth (1.7.0): only when the form sent it, so older screens never clear it.
        if ( isset( $_POST['date_of_birth'] ) ) {
            $data['date_of_birth'] = sanitize_text_field( wp_unslash( $_POST['date_of_birth'] ) );
        }
        // Build custom_fields from posted ev_cf_val / ev_cf_show
        $cf_defs = get_option('evda_custom_field_defs', array());
        if (!empty($cf_defs)) {
            $cf_post_vals = array_map( 'sanitize_text_field', array_map( 'wp_unslash', $_POST['evda_cf_val']  ?? array() ) );
            $cf_post_show = array_map( 'sanitize_text_field', array_map( 'wp_unslash', $_POST['evda_cf_show'] ?? array() ) );
            $cf_arr = array();
            foreach ($cf_defs as $def) {
                $key = $def['key'];
                $cf_arr[] = array(
                    'key'            => $key,
                    'label'          => $def['label'],
                    'value'          => sanitize_text_field($cf_post_vals[$key] ?? ''),
                    'show_in_letter' => !empty($cf_post_show[$key]) ? 1 : 0,
                );
            }
            $data['custom_fields'] = $cf_arr;
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput

        if ( empty($data['employee_id']) || empty($data['full_name']) || empty($data['position']) || empty($data['department']) ) {
            wp_send_json_error( __( 'Required fields missing: Employee ID, Full Name, Position, Department.', 'employee-verification-document-authentication' ) );
            return;
        }

        global $wpdb;
        if ($id) {
            $existing = EVDA_Employee::get_by_id($id);
            if ($existing && $existing->employee_id !== $data['employee_id']) {
                if (EVDA_Employee::get_by_employee_id($data['employee_id'])) {
                    wp_send_json_error( __( 'Another employee already has that Employee ID.', 'employee-verification-document-authentication' ) ); return;
                }
            }
            EVDA_Employee::update($id, $data);
            // Keep the employee's documents linked when the Employee ID changes (1.6.0).
            if ( $existing && $existing->employee_id !== $data['employee_id'] ) {
                EVDA_Document::change_employee_id( $existing->employee_id, $data['employee_id'] );
                EVDA_Audit_Log::record( 'id_changed', 'employee', $data['employee_id'], array( 'from' => $existing->employee_id ) );
            }
            EVDA_Audit_Log::record( 'edited', 'employee', $data['employee_id'] );
            /**
             * Fires after an employee is created or updated.
             *
             * @param int   $id     Employee row ID.
             * @param array $data   Saved values.
             * @param bool  $is_new True for a new employee.
             */
            do_action( 'evda_employee_saved', $id, $data, false );
            wp_send_json_success( array( 'message' => __( 'Employee updated successfully.', 'employee-verification-document-authentication' ), 'id' => $id ) );
        } else {
            if (EVDA_Employee::get_by_employee_id($data['employee_id'])) {
                wp_send_json_error( __( 'An employee with this ID already exists.', 'employee-verification-document-authentication' ) ); return;
            }
            $new_id = EVDA_Employee::insert($data);
            if ($new_id) {
                EVDA_Audit_Log::record( 'created', 'employee', $data['employee_id'] );
                /** This action is documented above. */
                do_action( 'evda_employee_saved', $new_id, $data, true );
                wp_send_json_success( array( 'message' => __( 'Employee added successfully.', 'employee-verification-document-authentication' ), 'id' => $new_id ) );
            } else {
                wp_send_json_error( __( 'Failed to save employee. Please try again.', 'employee-verification-document-authentication' ) ); // DB error logged internally
            }
        }
    }

    public function ajax_delete_employee() {
        $this->verify_ajax( 'evda_manage_employees' );
        // phpcs:disable WordPress.Security.NonceVerification.Missing
        $id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
        if ( ! $id ) wp_send_json_error( __( 'Invalid employee ID.', 'employee-verification-document-authentication' ) );
        $employee = EVDA_Employee::get_by_id( $id );
        if ( ! $employee ) wp_send_json_error( __( 'Employee not found.', 'employee-verification-document-authentication' ) );

        // An employee with documents is archived, never silently deleted (rule D16),
        // so their documents stay verifiable.
        if ( EVDA_Database::schema_ready() && EVDA_Document::vids_for_employee( $employee->employee_id ) ) {
            EVDA_Employee::archive( $id );
            wp_send_json_success( array( 'message' => __( 'This employee has documents, so they were archived instead of deleted. Their documents stay verifiable. You can find them under "Archived".', 'employee-verification-document-authentication' ), 'archived' => true ) );
        }
        EVDA_Employee::delete( $id );
        wp_send_json_success( array( 'message' => __( 'Employee deleted.', 'employee-verification-document-authentication' ) ) );
    }

    public function ajax_restore_employee() {
        $this->verify_ajax( 'evda_manage_employees' );
        $id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
        if ( ! $id || ! EVDA_Employee::restore( $id ) ) wp_send_json_error( __( 'The employee could not be restored.', 'employee-verification-document-authentication' ) );
        wp_send_json_success( array( 'message' => __( 'Employee restored.', 'employee-verification-document-authentication' ) ) );
    }

    /**
     * Permanent delete of an archived employee. The admin must type the Employee ID
     * and choose what happens to the documents.
     */
    public function ajax_purge_employee() {
        $this->verify_ajax( 'evda_manage_employees' );
        $id       = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
        $confirm  = isset( $_POST['confirm'] ) ? sanitize_text_field( wp_unslash( $_POST['confirm'] ) ) : '';
        $docs     = ( isset( $_POST['documents'] ) && 'revoke' === sanitize_key( wp_unslash( $_POST['documents'] ) ) ) ? 'revoke' : 'keep';
        $employee = $id ? EVDA_Employee::get_by_id( $id ) : null;
        if ( ! $employee ) wp_send_json_error( __( 'Employee not found.', 'employee-verification-document-authentication' ) );
        if ( $confirm !== $employee->employee_id ) {
            wp_send_json_error( __( 'The Employee ID you typed does not match. Nothing was deleted.', 'employee-verification-document-authentication' ) );
        }
        if ( 'revoke' === $docs ) {
            if ( ! current_user_can( 'evda_revoke_documents' ) ) wp_send_json_error( __( 'Unauthorized.', 'employee-verification-document-authentication' ) );
            foreach ( EVDA_Document::vids_for_employee( $employee->employee_id ) as $vid ) {
                $doc = EVDA_Document::get_by_verification_id( $vid );
                if ( $doc && EVDA_Document::is_valid_now( $doc ) ) {
                    EVDA_Document::set_status( $vid, 'revoked', __( 'Employee record deleted', 'employee-verification-document-authentication' ) );
                }
            }
        }
        EVDA_Employee::delete( $id );
        wp_send_json_success( array( 'message' => __( 'Employee deleted permanently.', 'employee-verification-document-authentication' ) ) );
    }

    /**
     * Default validity in days per letter type slug, for pre-filling "Valid until".
     *
     * @return array
     */
    private static function validity_map() {
        $map = array(
            'internship' => EVDA_LetterTypes::validity_days( 'internship' ),
            'experience' => EVDA_LetterTypes::validity_days( 'experience' ),
        );
        $map[ EVDA_ID_Card::TYPE ] = EVDA_ID_Card::validity_days();
        foreach ( EVDA_LetterTypes::get_all() as $type ) {
            if ( ! empty( $type['slug'] ) ) {
                $map[ $type['slug'] ] = EVDA_LetterTypes::validity_days( $type['slug'] );
            }
        }
        return $map;
    }

    /**
     * Reads the optional "Valid until" field sent when issuing a letter.
     * Sends a JSON error and stops when the value is not acceptable.
     *
     * @param array $extra Extra arguments for EVDA_Document::create().
     * @return array
     */
    private static function apply_valid_until( $extra ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked by the calling AJAX handler.
        if ( ! isset( $_POST['valid_until'] ) ) {
            return $extra; // Older screens: use the letter type default.
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked by the calling AJAX handler.
        $raw    = sanitize_text_field( wp_unslash( $_POST['valid_until'] ) );
        $parsed = EVDA_Document::parse_valid_until( $raw, current_time( 'Y-m-d' ), true );
        if ( ! $parsed['ok'] ) {
            wp_send_json_error( $parsed['error'] );
        }
        $extra['expires_at'] = $parsed['value'];
        return $extra;
    }

    public function ajax_generate_document() {
        $this->verify_ajax( 'evda_issue_documents' );
        // phpcs:disable WordPress.Security.ValidatedSanitizedInput.MissingUnslash
        $employee_id  = sanitize_text_field( wp_unslash( $_POST['employee_id'] ?? '' ) );
        $type         = sanitize_text_field( wp_unslash( $_POST['doc_type'] ?? 'experience' ) );
        $leaving_date = sanitize_text_field( wp_unslash( $_POST['leaving_date'] ?? '' ) );
        $intern_start = sanitize_text_field( wp_unslash( $_POST['intern_start'] ?? '' ) );
        $intern_end   = sanitize_text_field( wp_unslash( $_POST['intern_end'] ?? '' ) );
        // phpcs:enable WordPress.Security.ValidatedSanitizedInput.MissingUnslash

        if ( empty( $employee_id ) ) {
            wp_send_json_error( __( 'Employee ID is required.', 'employee-verification-document-authentication' ) );
            return;
        }

        $employee = EVDA_Employee::get_by_employee_id( $employee_id );
        if ( ! $employee ) {
            wp_send_json_error( __( 'Employee not found.', 'employee-verification-document-authentication' ) );
            return;
        }

        // For internship letters: update intern dates on employee record if provided
        if ( $type === 'internship' ) {
            $update = array();
            if ( $intern_start ) $update['intern_start'] = $intern_start;
            if ( $intern_end )   $update['intern_end']   = $intern_end;
            if ( ! empty( $update ) ) {
                EVDA_Employee::update( $employee->id, $update );
                // Refresh employee object
                $employee = EVDA_Employee::get_by_id( $employee->id );
            }
        }

        // An ID card (1.9.0) has no leaving date.
        if ( EVDA_ID_Card::is_card( $type ) ) {
            $leaving_date = '';
        }
        $extra  = self::apply_valid_until( array( 'leaving_date' => $leaving_date ) );
        $result = EVDA_Document::create( $employee_id, $type, $extra );

        if ( $result['success'] ) {
            $vid        = $result['vid'];
            $doc        = EVDA_Document::get_by_verification_id( $vid );
            $pdf_url    = ( $doc && $doc->pdf_path )
                          ? EVDA_PDF::get_pdf_url( $doc->pdf_path ) : '';
            $verify_url = EVDA_Document::get_verification_url( $vid );
            $label      = EVDA_LetterTypes::get_label( $type );

            // Send email notification if employee has email on file
            $email_sent = false;
            $email_msg  = '';
            $email_hold = EVDA_Document::email_hold_reason( $doc );
            if ( '' !== $email_hold ) {
                $email_msg = ' ' . $email_hold;
            } elseif ( $employee && ! empty( $employee->email ) ) {
                $doc_data   = array( 'document_type' => $type, 'issue_date' => current_time('Y-m-d'), 'leaving_date' => $leaving_date );
                $email_sent = EVDA_Email::send_letter_notification( $employee, $doc_data, $vid );
                $email_msg  = $email_sent
                    ? ' ' . sprintf( /* translators: %s: employee email address */ __( 'Email sent to %s.', 'employee-verification-document-authentication' ), $employee->email )
                    : ' ' . __( '(Email failed. Check your SMTP settings.)', 'employee-verification-document-authentication' );
            }

            wp_send_json_success( array(
                'verification_id' => $vid,
                'verify_url'      => $verify_url,
                'pdf_url'         => $pdf_url,
                'email_sent'      => $email_sent,
                /* translators: %s: letter type */
                'message'         => sprintf( __( '%s generated successfully.', 'employee-verification-document-authentication' ), $label ) . $email_msg,
            ) );
        } else {
            wp_send_json_error( $result['error'] );
        }
    }

    public function ajax_revoke_document() {
        $this->verify_ajax( 'evda_revoke_documents' );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash
        $vid    = sanitize_text_field( wp_unslash( $_POST['verification_id'] ?? '' ) );
        $reason = sanitize_textarea_field( wp_unslash( $_POST['reason'] ?? '' ) );
        if ( '' === trim( $reason ) ) {
            wp_send_json_error( __( 'Please enter a reason for revoking this document.', 'employee-verification-document-authentication' ) );
        }
        if ( ! EVDA_Document::set_status( $vid, 'revoked', $reason ) ) {
            wp_send_json_error( __( 'The document could not be revoked.', 'employee-verification-document-authentication' ) );
        }
        wp_send_json_success( array( 'message' => __( 'Document revoked.', 'employee-verification-document-authentication' ) ) );
    }

    public function ajax_reactivate_document() {
        $this->verify_ajax( 'evda_revoke_documents' );
        $vid = sanitize_text_field( wp_unslash( $_POST['verification_id'] ?? '' ) );
        if ( ! EVDA_Document::reactivate( $vid ) ) wp_send_json_error( __( 'The document could not be reactivated.', 'employee-verification-document-authentication' ) );
        $doc  = EVDA_Document::get_by_verification_id( $vid );
        $note = ( $doc && 'expired' === EVDA_Document::effective_status( $doc ) ) ? ' ' . __( 'Note: its validity period has ended, so it shows as expired.', 'employee-verification-document-authentication' ) : '';
        wp_send_json_success( array( 'message' => __( 'Document reactivated.', 'employee-verification-document-authentication' ) . $note ) );
    }

    public function ajax_reissue_document() {
        $this->verify_ajax( 'evda_issue_documents' );
        $vid    = sanitize_text_field( wp_unslash( $_POST['verification_id'] ?? '' ) );
        $result = EVDA_Document::reissue( $vid );
        if ( ! $result['success'] ) wp_send_json_error( esc_html( $result['error'] ) );
        $new = EVDA_Document::get_by_verification_id( $result['vid'] );
        wp_send_json_success( array(
            'message'    => '' === EVDA_Document::email_hold_reason( $new )
                /* translators: %s: new verification ID */
                ? sprintf( __( 'New letter issued with verification ID %s. The old one is marked as replaced.', 'employee-verification-document-authentication' ), $result['vid'] )
                /* translators: 1: new verification ID, 2: status, for example "Awaiting approval" */
                : sprintf( __( 'New letter %1$s created (%2$s). The old one stays valid until the new one becomes valid.', 'employee-verification-document-authentication' ), $result['vid'], EVDA_Document::status_label( EVDA_Document::effective_status( $new ) ) ),
            'pdf_url'    => $new && $new->pdf_path ? EVDA_PDF::get_pdf_url( $new->pdf_path ) : '',
            'verify_url' => EVDA_Document::get_verification_url( $result['vid'] ),
            'vid'        => (string) $result['vid'], // 2.1.0: Document details opens the new letter.
        ) );
    }

    public function ajax_freeze_document() {
        $this->verify_ajax( 'evda_issue_documents' );
        $vid    = sanitize_text_field( wp_unslash( $_POST['verification_id'] ?? '' ) );
        $result = EVDA_Document::freeze( $vid );
        if ( true !== $result ) wp_send_json_error( esc_html( $result ) );
        wp_send_json_success( array( 'message' => __( 'The letter content is now fixed and will not change.', 'employee-verification-document-authentication' ) ) );
    }

    /** Changes the "valid until" date of an issued document. Blank = no expiry. */
    public function ajax_set_expiry() {
        $this->verify_ajax( 'evda_revoke_documents' );
        $vid = sanitize_text_field( wp_unslash( $_POST['verification_id'] ?? '' ) );
        $doc = EVDA_Document::get_by_verification_id( $vid );
        if ( ! $doc ) wp_send_json_error( __( 'Document not found.', 'employee-verification-document-authentication' ) );
        $parsed = EVDA_Document::parse_valid_until( sanitize_text_field( wp_unslash( $_POST['valid_until'] ?? '' ) ), (string) $doc->issue_date, true );
        if ( ! $parsed['ok'] ) wp_send_json_error( $parsed['error'] );
        $result = EVDA_Document::set_expiry( $vid, $parsed['value'] );
        if ( true !== $result ) wp_send_json_error( esc_html( $result ) );
        wp_send_json_success( array(
            'message' => $parsed['value']
                /* translators: %s: date */
                ? sprintf( __( 'This document is now valid until %s.', 'employee-verification-document-authentication' ), $parsed['value'] )
                : __( 'This document no longer expires.', 'employee-verification-document-authentication' ),
        ) );
    }

    /** "Save expiry date" form on the document Details screen (works without JavaScript). */
    public function handle_set_expiry_form() {
        $vid = isset( $_POST['verification_id'] ) ? sanitize_text_field( wp_unslash( $_POST['verification_id'] ) ) : '';
        check_admin_referer( 'evda_set_expiry_' . $vid );
        if ( ! current_user_can( 'evda_revoke_documents' ) ) {
            wp_die( esc_html__( 'You do not have permission to do this.', 'employee-verification-document-authentication' ) );
        }
        $doc = EVDA_Document::get_by_verification_id( $vid );
        $ok  = false;
        if ( ! $doc ) {
            $msg = __( 'Document not found.', 'employee-verification-document-authentication' );
        } else {
            $raw    = isset( $_POST['valid_until'] ) ? sanitize_text_field( wp_unslash( $_POST['valid_until'] ) ) : '';
            $parsed = EVDA_Document::parse_valid_until( $raw, (string) $doc->issue_date, true );
            if ( ! $parsed['ok'] ) {
                $msg = $parsed['error'];
            } else {
                $result = EVDA_Document::set_expiry( $vid, $parsed['value'] );
                $ok     = ( true === $result );
                if ( ! $ok ) {
                    $msg = $result;
                } elseif ( $parsed['value'] ) {
                    /* translators: %s: date */
                    $msg = sprintf( __( 'Saved. This document is now valid until %s.', 'employee-verification-document-authentication' ), $parsed['value'] );
                } else {
                    $msg = __( 'Saved. This document no longer expires.', 'employee-verification-document-authentication' );
                }
            }
        }
        wp_safe_redirect( add_query_arg( array(
            'page'            => 'evda-documents',
            'view'            => 'details',
            'vid'             => rawurlencode( $vid ),
            'evda_expiry_ok'  => $ok ? '1' : '0',
            'evda_expiry_msg' => rawurlencode( $msg ),
        ), admin_url( 'admin.php' ) ) );
        exit;
    }

    public function ajax_unfreeze_document() {
        $this->verify_ajax( 'evda_revoke_documents' );
        $vid    = sanitize_text_field( wp_unslash( $_POST['verification_id'] ?? '' ) );
        $result = EVDA_Document::unfreeze( $vid );
        if ( true !== $result ) wp_send_json_error( esc_html( $result ) );
        wp_send_json_success( array( 'message' => __( 'The letter is unfrozen. It is now built from the current employee data and template each time it is opened. Its earlier fixed wording is kept and can be restored from the Details page.', 'employee-verification-document-authentication' ) ) );
    }

    /** Freeze / Unfreeze / Restore buttons on the document Details screen (works without JavaScript). */
    public function handle_content_form() {
        $vid = isset( $_POST['verification_id'] ) ? sanitize_text_field( wp_unslash( $_POST['verification_id'] ) ) : '';
        $op  = isset( $_POST['evda_op'] ) ? sanitize_key( wp_unslash( $_POST['evda_op'] ) ) : '';
        check_admin_referer( 'evda_content_' . $vid );

        $cap = ( 'freeze' === $op ) ? 'evda_issue_documents' : 'evda_revoke_documents';
        if ( ! current_user_can( $cap ) ) {
            wp_die( esc_html__( 'You do not have permission to do this.', 'employee-verification-document-authentication' ) );
        }
        if ( 'freeze' === $op ) {
            $result = EVDA_Document::freeze( $vid );
            $done   = __( 'Saved. The letter wording is now fixed and will not change.', 'employee-verification-document-authentication' );
        } elseif ( 'unfreeze' === $op ) {
            $result = EVDA_Document::unfreeze( $vid );
            $done   = __( 'Saved. The letter is unfrozen and now follows the current employee data and template.', 'employee-verification-document-authentication' );
        } elseif ( 'restore' === $op ) {
            $result = EVDA_Document::restore_frozen( $vid );
            $done   = __( 'Saved. The letter shows its earlier fixed wording again.', 'employee-verification-document-authentication' );
        } else {
            $result = __( 'Unknown action.', 'employee-verification-document-authentication' );
            $done   = '';
        }
        $ok = ( true === $result );
        wp_safe_redirect( add_query_arg( array(
            'page'            => 'evda-documents',
            'view'            => 'details',
            'vid'             => rawurlencode( $vid ),
            'evda_expiry_ok'  => $ok ? '1' : '0',
            'evda_expiry_msg' => rawurlencode( $ok ? $done : (string) $result ),
        ), admin_url( 'admin.php' ) ) . '#evda-letter-content' );
        exit;
    }

    public function ajax_resend_email() {
        $this->verify_ajax( 'evda_issue_documents' );
        $vid = sanitize_text_field( wp_unslash( $_POST['verification_id'] ?? '' ) );
        $email_hold = EVDA_Document::email_hold_reason( EVDA_Document::get_by_verification_id( $vid ) );
        if ( '' !== $email_hold ) wp_send_json_error( $email_hold );
        if ( ! EVDA_Document::resend_email( $vid ) ) wp_send_json_error( __( 'The email could not be sent. Check that the employee has an email address and that email sending is enabled.', 'employee-verification-document-authentication' ) );
        wp_send_json_success( array( 'message' => __( 'Email sent.', 'employee-verification-document-authentication' ) ) );
    }

    public function ajax_delete_document() {
        $this->verify_ajax( 'evda_revoke_documents' );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify_ajax()
        $id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
        if ( ! $id ) wp_send_json_error( __( 'Invalid document ID.', 'employee-verification-document-authentication' ) );
        $doc = EVDA_Document::get_by_id( $id );
        if ( ! $doc ) wp_send_json_error( __( 'Document not found.', 'employee-verification-document-authentication' ) );
        // 1.9.9: a letter that may still be in someone's hands is never deleted (rule D11): anyone
        // checking it would see "Not found", which looks like a forgery. Only revoked or replaced
        // documents can be deleted, and only after typing their verification ID.
        if ( ! EVDA_Document::can_delete( $doc ) ) {
            wp_send_json_error( __( 'This document has not been revoked, so it cannot be deleted: anyone who checks it would see "Not found". Revoke it first. A revoked or replaced document can then be deleted.', 'employee-verification-document-authentication' ) );
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify_ajax()
        $typed = isset( $_POST['confirm'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['confirm'] ) ) ) : '';
        if ( '' === $typed || ! hash_equals( (string) $doc->verification_id, $typed ) ) {
            /* translators: %s: verification ID */
            wp_send_json_error( sprintf( __( 'Nothing was deleted. To delete this document, type its verification ID (%s) exactly. If this keeps happening, reload the page.', 'employee-verification-document-authentication' ), $doc->verification_id ) );
        }
        EVDA_Document::delete( $id );
        wp_send_json_success( array( 'message' => __( 'Document deleted.', 'employee-verification-document-authentication' ) ) );
    }

    public function ajax_import_csv() {
        $this->verify_ajax( 'evda_manage_employees' );
        // phpcs:disable WordPress.Security.NonceVerification.Missing
        if ( ! isset( $_FILES['csv_file'] ) || ! isset( $_FILES['csv_file']['tmp_name'] ) ) wp_send_json_error( __( 'No file uploaded.', 'employee-verification-document-authentication' ) );
        $file = sanitize_text_field( wp_unslash( $_FILES['csv_file']['tmp_name'] ) );
        if ( ! is_uploaded_file( $file ) ) wp_send_json_error( __( 'Invalid file.', 'employee-verification-document-authentication' ) );
        $mode    = ( isset( $_POST['mode'] ) && 'update' === sanitize_key( wp_unslash( $_POST['mode'] ) ) ) ? 'update' : 'skip';
        $dry_run = ! empty( $_POST['dry_run'] );
        $result  = EVDA_Employee::import_csv( $file, $mode, $dry_run );
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        wp_send_json_success( $result );
    }

    // =========================================================================
    // DB Admin Notice + Repair
    // =========================================================================
    public function db_admin_notice() {
        if ( ! current_user_can( 'evda_manage_settings' ) ) {
            return;
        }
        $missing = EVDA_Database::get_missing_tables();
        if ( empty( $missing ) ) return;
        ?>
        <div class="notice notice-error" id="ev-db-notice">
            <p>
                <strong><?php esc_html_e( 'Employee Verification Plugin:', 'employee-verification-document-authentication' ); ?></strong>
                <?php esc_html_e( 'Database tables are missing:', 'employee-verification-document-authentication' ); ?> <code><?php echo esc_html( implode( ', ', $missing ) ); ?></code><br>
                <button type="button" class="button button-primary evda-repair-btn" id="ev-repair-btn">
                    🔧 <?php esc_html_e( 'Create Tables Now', 'employee-verification-document-authentication' ); ?>
                </button>
                <span id="ev-repair-result" class="evda-repair-result"></span>
            </p>
        </div>

        <?php
    }

    public function ajax_send_test_email() {
        check_ajax_referer( 'evda_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'evda_manage_settings' ) ) wp_send_json_error( __( 'Unauthorized.', 'employee-verification-document-authentication' ) );

        $to = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
        if ( ! is_email($to) ) { wp_send_json_error( __( 'Invalid email address.', 'employee-verification-document-authentication' ) ); return; }

        $company    = get_bloginfo('name');
        $verify_url = home_url('/');
        $vid        = 'TEST-' . strtoupper( substr( md5( time() ), 0, 8 ) );
        $headers    = EVDA_Email::get_headers();

        $body_text = sprintf(
            /* translators: %s: site name (in bold) */
            __( "Dear Recipient,\n\nThis is a <strong>test email</strong> from the Employee Verification plugin on %s.\n\nIf you received this email, your mail configuration is working correctly and your email colors are displaying as expected.\n\nBest regards,", 'employee-verification-document-authentication' ),
            '<strong>' . esc_html( $company ) . '</strong>'
        ) . "\n" . esc_html( $company );

        $body = EVDA_Email::build_test_email_html( $body_text, $company, $verify_url, $vid );
        /* translators: %s: site name */
        $sent = wp_mail( $to, sprintf( __( 'Test Email: %s Employee Verification', 'employee-verification-document-authentication' ), $company ), $body, $headers );

        /* translators: %s: email address */
        if ( $sent ) wp_send_json_success( array( 'message' => sprintf( __( 'Test email sent to %s.', 'employee-verification-document-authentication' ), $to ) ) );
        else         wp_send_json_error( __( 'wp_mail() returned false. Check your hosting email/SMTP settings.', 'employee-verification-document-authentication' ) );
    }

    public function ajax_run_migration() {
        check_ajax_referer( 'evda_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'evda_manage_settings' ) ) wp_send_json_error( __( 'Unauthorized.', 'employee-verification-document-authentication' ) );
        EVDA_Database::migrate_options();
        global $wpdb;
        $emp_count  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}ev_employees" ); // phpcs:ignore
        $doc_count  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}ev_documents" );  // phpcs:ignore
        wp_send_json_success( array(
            /* translators: 1: number of employees, 2: number of documents */
            'message'    => sprintf( __( 'Migration complete! Found %1$d employees and %2$d documents.', 'employee-verification-document-authentication' ), $emp_count, $doc_count ),
            'employees'  => $emp_count,
            'documents'  => $doc_count,
        ) );
    }


    // =========================================================================
    // OTHER LETTERS: Generate
    // =========================================================================
    /**
     * Generates an "Other Letter" (any dynamic letter type).
     * Security: nonce + evda_issue_documents, checked inline so code scanners can
     * see the nonce check in the same function that reads $_POST.
     */
    public function ajax_generate_other_letter() {
        check_ajax_referer( 'evda_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'evda_issue_documents' ) ) {
            wp_send_json_error( __( 'Unauthorized.', 'employee-verification-document-authentication' ) );
        }

        $employee_id = sanitize_text_field( wp_unslash( $_POST['employee_id'] ?? '' ) );
        $type        = sanitize_key( wp_unslash( $_POST['letter_type']  ?? '' ) );

        if ( ! $employee_id || ! $type ) {
            wp_send_json_error( __( 'Employee ID and letter type are required.', 'employee-verification-document-authentication' ) );
        }

        // Validate letter type exists in registry.
        $type_def = EVDA_LetterTypes::get_by_slug( $type );
        if ( ! $type_def ) {
            wp_send_json_error( __( 'Invalid letter type.', 'employee-verification-document-authentication' ) );
        }

        $employee = EVDA_Employee::get_by_employee_id( $employee_id );
        if ( ! $employee ) {
            wp_send_json_error( __( 'Employee not found.', 'employee-verification-document-authentication' ) );
        }

        // Collect and sanitize extra field values.
        $extra_data = array();
        // Nonce verified above.
        // Use helper to read, unslash, and prepare the extra_data array.
        // Each value is then sanitized individually per-field in the foreach loop below.
        $raw_extra = self::read_post_array( 'extra_data' );

        if ( ! empty( $type_def['extra_fields'] ) ) {
            foreach ( $type_def['extra_fields'] as $field ) {
                $key = sanitize_key( $field['key'] );
                $val = isset( $raw_extra[ $key ] ) ? sanitize_textarea_field( wp_unslash( $raw_extra[ $key ] ) ) : '';
                if ( $field['required'] && '' === $val ) {
                    wp_send_json_error(
                        /* translators: %s: field label */
                        sprintf( __( 'Field "%s" is required.', 'employee-verification-document-authentication' ), sanitize_text_field( $field['label'] ) )
                    );
                }
                $extra_data[ $key ] = $val;
            }
        }

        // Create the document record. extra_data stored as JSON in notes column.
        $notes  = wp_json_encode( array( '_extra_data' => $extra_data ) );
        $result = EVDA_Document::create( $employee_id, $type, self::apply_valid_until( array( 'notes' => $notes ) ) );

        if ( ! $result['success'] ) {
            wp_send_json_error( $result['error'] );
        }

        $vid        = $result['vid'];
        $doc        = EVDA_Document::get_by_verification_id( $vid );
        $pdf_url    = $doc && $doc->pdf_path ? EVDA_PDF::get_pdf_url( $doc->pdf_path ) : '';
        $verify_url = EVDA_Document::get_verification_url( $vid );
        $label      = $type_def['name'];

        // Send email notification.
        $email_sent = false;
        $email_msg  = '';
        $email_hold = EVDA_Document::email_hold_reason( $doc );
        if ( '' !== $email_hold ) {
            $email_msg = ' ' . $email_hold;
        } elseif ( $employee && ! empty( $employee->email ) ) {
            $doc_data = array(
                'document_type' => $type,
                'issue_date'    => current_time( 'Y-m-d' ),
                'extra_data'    => $extra_data,
            );
            $email_sent = EVDA_Email::send_letter_notification( $employee, $doc_data, $vid );
            $email_msg  = $email_sent
                ? ' ' . sprintf(
                    /* translators: %s: employee email address */
                    __( 'Email sent to %s.', 'employee-verification-document-authentication' ),
                    $employee->email
                  )
                : ' ' . __( '(Email failed. Check your SMTP settings.)', 'employee-verification-document-authentication' );
        }

        wp_send_json_success( array(
            'verification_id' => $vid,
            'verify_url'      => $verify_url,
            'pdf_url'         => $pdf_url,
            'email_sent'      => $email_sent,
            /* translators: %s: letter type */
            'message'         => sprintf( __( '%s generated successfully.', 'employee-verification-document-authentication' ), $label ) . $email_msg,
        ) );
    }

    // =========================================================================
    // OTHER LETTERS: Save Letter Type (Settings)
    // =========================================================================
    public function ajax_save_letter_type() {
        check_ajax_referer( 'evda_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'evda_manage_settings' ) ) {
            wp_send_json_error( __( 'Unauthorized.', 'employee-verification-document-authentication' ) );
        }

        // phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above
        $data = array(
            'slug'           => sanitize_key( wp_unslash( $_POST['slug']          ?? '' ) ),
            'name'           => sanitize_text_field( wp_unslash( $_POST['name']   ?? '' ) ),
            'description'    => sanitize_textarea_field( wp_unslash( $_POST['description'] ?? '' ) ),
            'status'         => sanitize_text_field( wp_unslash( $_POST['status'] ?? 'active' ) ),
            'allow_multiple' => ! empty( $_POST['allow_multiple'] ),
            'template'       => wp_kses_post( wp_unslash( $_POST['template']      ?? '' ) ),
            'template_rich'  => ! empty( $_POST['template_rich'] ),
            'email_subject'  => sanitize_text_field( wp_unslash( $_POST['email_subject'] ?? '' ) ),
            'email_body'     => wp_kses_post( wp_unslash( $_POST['email_body']    ?? '' ) ),
            'is_edit'        => ! empty( $_POST['is_edit'] ),
            'validity_days'  => absint( $_POST['validity_days'] ?? 0 ),
            'ef_key'      => self::sanitize_post_array( 'ef_key',      'sanitize_key' ),
            'ef_label'    => self::sanitize_post_array( 'ef_label',    'sanitize_text_field' ),
            'ef_type'     => self::sanitize_post_array( 'ef_type',     'sanitize_text_field' ),
            'ef_required' => self::sanitize_post_array( 'ef_required', 'absint' ),
        );
        // 1.7.0 fields: only passed on when this screen sent them.
        foreach ( array( 'opening_line', 'closing_line', 'reference_pattern' ) as $evda_key ) {
            if ( isset( $_POST[ $evda_key ] ) ) {
                $data[ $evda_key ] = sanitize_text_field( wp_unslash( $_POST[ $evda_key ] ) );
            }
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        $result = EVDA_LetterTypes::save( $data );
        if ( true === $result ) {
            EVDA_Audit_Log::record( $data['is_edit'] ? 'edited' : 'created', 'letter_type', $data['slug'] );
            wp_send_json_success( array( 'message' => __( 'Letter type saved successfully.', 'employee-verification-document-authentication' ) ) );
        } else {
            wp_send_json_error( $result );
        }
    }

    // =========================================================================
    // OTHER LETTERS: Delete Letter Type (Settings)
    // =========================================================================
    public function ajax_delete_letter_type() {
        check_ajax_referer( 'evda_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'evda_manage_settings' ) ) {
            wp_send_json_error( __( 'Unauthorized.', 'employee-verification-document-authentication' ) );
        }
        $slug = sanitize_key( wp_unslash( $_POST['slug'] ?? '' ) );
        if ( ! $slug ) {
            wp_send_json_error( __( 'Slug is required.', 'employee-verification-document-authentication' ) );
        }
        $result = EVDA_LetterTypes::delete( $slug );
        if ( true === $result ) {
            EVDA_Audit_Log::record( 'deleted', 'letter_type', $slug );
            wp_send_json_success( array( 'message' => __( 'Letter type deleted.', 'employee-verification-document-authentication' ) ) );
        } else {
            wp_send_json_error( $result );
        }
    }

    /**
     * AJAX handler: export employees as CSV respecting active filters.
     * Security: nonce + evda_manage_employees capability required.
     */
    public function ajax_export_employees() {
        check_ajax_referer( 'evda_export_employees', 'nonce' );
        if ( ! current_user_can( 'evda_manage_employees' ) ) {
            wp_die( esc_html__( 'Unauthorized.', 'employee-verification-document-authentication' ), '', array( 'response' => 403 ) );
        }

        // Filters come from the download link (GET). Older cached admin pages may still POST.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- nonce verified above
        $search     = isset( $_REQUEST['s'] )          ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) )          : '';
        if ( '' === $search && isset( $_REQUEST['search'] ) ) {
            $search = sanitize_text_field( wp_unslash( $_REQUEST['search'] ) );
        }
        $department = isset( $_REQUEST['department'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['department'] ) ) : '';
        $status     = isset( $_REQUEST['status'] )     ? sanitize_text_field( wp_unslash( $_REQUEST['status'] ) )     : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $allowed_statuses = array( 'Active', 'Intern', 'Former Employee' );
        if ( ! in_array( $status, $allowed_statuses, true ) ) {
            $status = '';
        }

        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="employees-' . gmdate( 'Y-m-d' ) . '.csv"' );
        header( 'X-Content-Type-Options: nosniff' );

        // The header row uses the same column keys the importer reads, so an
        // exported file can be edited and imported again without changes.
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        $out = fopen( 'php://output', 'w' );
        fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 mark so Excel shows non-English names correctly
        fputcsv( $out, EVDA_Employee::csv_columns(), ',', '"', '\\' );

        $offset = 0;
        $batch  = 500;
        do {
            $employees = EVDA_Employee::get_all( array(
                'search'     => $search,
                'department' => $department,
                'status'     => $status,
                'limit'      => $batch,
                'offset'     => $offset,
            ) );
            if ( ! is_array( $employees ) ) {
                break;
            }
            foreach ( $employees as $emp ) {
                fputcsv( $out, EVDA_Employee::csv_row( $emp ), ',', '"', '\\' );
            }
            $offset += $batch;
        } while ( count( $employees ) === $batch );

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        fclose( $out );
        exit;
    }

    /**
     * Sample CSV for the employee importer, with the exact column names it reads.
     */
    public function ajax_download_employee_template() {
        check_ajax_referer( 'evda_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'evda_manage_employees' ) ) {
            wp_die( esc_html__( 'Unauthorized.', 'employee-verification-document-authentication' ), '', array( 'response' => 403 ) );
        }

        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="employees-sample.csv"' );

        $columns = EVDA_Employee::csv_columns();
        $sample  = array(
            'employee_id'     => 'EMP-001',
            'full_name'       => 'John Smith',
            'father_name'     => 'Robert Smith',
            'cnic'            => '12345-6789012-3',
            'email'           => 'john@example.com',
            'position'        => 'Web Developer',
            'department'      => 'IT',
            'status'          => 'Active',
            'joining_date'    => '2023-01-15',
            'leaving_date'    => '',
            'intern_start'    => '',
            'intern_end'      => '',
            'tasks_completed' => '',
        );
        $row = array();
        foreach ( $columns as $col ) {
            $row[] = isset( $sample[ $col ] ) ? $sample[ $col ] : '';
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        $out = fopen( 'php://output', 'w' );
        fputcsv( $out, $columns, ',', '"', '\\' );
        fputcsv( $out, $row, ',', '"', '\\' );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        fclose( $out );
        exit;
    }

    public function ajax_repair_tables() {
        check_ajax_referer( 'evda_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'evda_manage_settings' ) ) wp_send_json_error( __( 'Unauthorized.', 'employee-verification-document-authentication' ) );

        EVDA_Database::install();

        $missing = EVDA_Database::get_missing_tables();
        if ( empty( $missing ) ) {
            wp_send_json_success( array( 'message' => __( 'Tables created. Reloading…', 'employee-verification-document-authentication' ) ) );
        } else {
            global $wpdb;
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG && $wpdb->last_error ) {
                error_log( 'EVDA repair tables: ' . $wpdb->last_error ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
            wp_send_json_error(
                sprintf(
                    /* translators: %s: comma-separated list of database table names */
                    esc_html__( 'These tables could not be created: %s. Please ask your hosting provider to check that the database user is allowed to create tables.', 'employee-verification-document-authentication' ),
                    esc_html( implode( ', ', $missing ) )
                )
            );
        }
    }
}
