<?php
/**
 * Runs only when the plugin is deleted from the WordPress admin (Plugins > Delete).
 * Deactivating the plugin never runs this file, so no data is lost on deactivation.
 *
 * Data safety (1.4.3+):
 * Employees, issued documents and settings are KEPT unless the administrator has
 * explicitly ticked "Delete all plugin data when the plugin is deleted" in
 * Employee Verify > Settings > General and saved the settings.
 * If that option was never saved, nothing is deleted.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

/**
 * Removes this plugin's data from the current site, but only when the
 * administrator of that site has opted in to deletion.
 */
function evda_uninstall_current_site() {
    global $wpdb;

    // Explicit opt-in required. Anything other than a saved "1" keeps all data.
    if ( '1' !== (string) get_option( 'evda_delete_data_on_uninstall', '0' ) ) {
        return;
    }

    // ------------------------------------------------------------------
    // 1. Drop custom database tables
    // ------------------------------------------------------------------
    // Table names use $wpdb->prefix (trusted server-side value). No user input is involved.
    $evda_emp_table = esc_sql( $wpdb->prefix . 'ev_employees' );
    $evda_doc_table = esc_sql( $wpdb->prefix . 'ev_documents' );
    $wpdb->query( "DROP TABLE IF EXISTS `{$evda_emp_table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $wpdb->query( "DROP TABLE IF EXISTS `{$evda_doc_table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $evda_log_table = esc_sql( $wpdb->prefix . 'evda_email_log' );
    $wpdb->query( "DROP TABLE IF EXISTS `{$evda_log_table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    foreach ( array( 'evda_audit_log', 'evda_verification_log', 'evda_counters' ) as $evda_extra_table ) {
        $evda_extra_table = esc_sql( $wpdb->prefix . $evda_extra_table );
        $wpdb->query( "DROP TABLE IF EXISTS `{$evda_extra_table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    // Roles and capabilities added in 1.6.0.
    remove_role( 'evda_hr_manager' );
    remove_role( 'evda_hr_officer' );
    $evda_admin_role = get_role( 'administrator' );
    if ( $evda_admin_role ) {
        foreach ( array( 'evda_view', 'evda_manage_employees', 'evda_issue_documents', 'evda_revoke_documents', 'evda_manage_settings', 'evda_view_logs' ) as $evda_cap ) {
            $evda_admin_role->remove_cap( $evda_cap );
        }
    }

    // ------------------------------------------------------------------
    // 2. Delete all plugin options
    // ------------------------------------------------------------------
    // Every option this plugin stores starts with "evda_". This covers settings,
    // letter types and the per-letter-type templates and email text, whose names
    // depend on the letter types the administrator created.
    $evda_option_names = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->prepare(
            "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like( 'evda_' ) . '%'
        )
    );
    if ( is_array( $evda_option_names ) ) {
        foreach ( $evda_option_names as $evda_option_name ) {
            delete_option( $evda_option_name );
        }
    }

    // Short-lived rate-limit counters for the public lookup forms.
    $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            $wpdb->esc_like( '_transient_evda_rl_' ) . '%',
            $wpdb->esc_like( '_transient_timeout_evda_rl_' ) . '%'
        )
    );
    // 2.0.0: cached answer to "do all verification IDs have 16 characters?".
    delete_transient( 'evda_ids_all_standard' );
    // 2.1.0: "employee already told about a check today" markers.
    $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            $wpdb->esc_like( '_transient_evda_chk_' ) . '%',
            $wpdb->esc_like( '_transient_timeout_evda_chk_' ) . '%'
        )
    );

    // Options left by very old versions, which used the shorter "ev_" prefix.
    // These are listed by name because "ev_" is too short to match safely with a wildcard.
    $evda_legacy_options = array(
        'ev_db_version', 'ev_company_logo', 'ev_document_verification_page',
        'ev_employee_verification_page', 'ev_keep_data_on_uninstall',
        'ev_email_enabled', 'ev_email_subject_internship', 'ev_email_subject_experience',
        'ev_email_body_internship', 'ev_email_body_experience', 'ev_email_logs',
        'ev_email_color_header', 'ev_email_color_accent', 'ev_email_color_button',
        'ev_email_color_bg', 'ev_email_color_text', 'ev_email_color_title_bg',
        'ev_email_color_title_tx', 'ev_letter_template_internship',
        'ev_letter_template_experience', 'ev_letter_footer_message',
        'ev_letter_header_info', 'ev_signature_enabled', 'ev_signature_name',
        'ev_signature_title', 'ev_signature_image', 'ev_custom_field_defs',
        'ev_search_fields', 'ev_letter_style_primary_color', 'ev_letter_style_text_color',
        'ev_letter_style_bg_color', 'ev_letter_style_border_color',
        'ev_letter_style_font_family', 'ev_letter_style_font_size_body',
        'ev_letter_style_font_size_title', 'ev_letter_style_line_height',
        'ev_letter_style_page_padding', 'ev_letter_style_show_border',
        'ev_letter_style_title_underline', 'ev_letter_style_show_qr',
        'ev_letter_style_print_bar_color',
    );
    foreach ( $evda_legacy_options as $evda_legacy_opt ) {
        delete_option( $evda_legacy_opt );
    }

    // ------------------------------------------------------------------
    // 3. Delete letter files written by very old versions
    // ------------------------------------------------------------------
    $evda_upload_dir = wp_upload_dir();
    $evda_dir        = $evda_upload_dir['basedir'] . '/ev-documents';

    if ( is_dir( $evda_dir ) ) {
        $evda_files = array_merge(
            (array) glob( $evda_dir . '/*' ),
            array( $evda_dir . '/.htaccess', $evda_dir . '/index.php' )
        );
        if ( $evda_files ) {
            foreach ( $evda_files as $evda_file ) {
                if ( is_file( $evda_file ) ) {
                    wp_delete_file( $evda_file );
                }
            }
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
        @rmdir( $evda_dir );
    }
}

// The daily maintenance task is removed whatever the data setting is.
wp_clear_scheduled_hook( 'evda_daily_maintenance' );
wp_clear_scheduled_hook( 'evda_send_check_notice' ); // 2.1.0

if ( is_multisite() ) {
    // Each site keeps or deletes its own data according to its own setting.
    $evda_site_ids = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
    foreach ( $evda_site_ids as $evda_site_id ) {
        switch_to_blog( $evda_site_id );
        evda_uninstall_current_site();
        restore_current_blog();
    }
} else {
    evda_uninstall_current_site();
}
