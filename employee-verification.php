<?php
/**
 * Plugin Name:       Employee Verification & Document Authentication
 * Plugin URI:        https://skfreelancers.com/
 * Description:       Issue experience, internship and other HR letters with QR codes, and let anyone check on your website if a letter or employee is genuine. Add employees, generate letters, and place two shortcodes on your pages.
 * Version:           1.5.1
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            SKFreelancers
 * Author URI:        https://skfreelancers.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       employee-verification-document-authentication
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'EVDA_VERSION',     '1.5.1' );
define( 'EVDA_PLUGIN_DIR',  plugin_dir_path( __FILE__ ) );
define( 'EVDA_PLUGIN_URL',  plugin_dir_url( __FILE__ ) );
define( 'EVDA_PLUGIN_FILE', __FILE__ );

require_once EVDA_PLUGIN_DIR . 'includes/class-ev-database.php';
require_once EVDA_PLUGIN_DIR . 'includes/class-ev-employee.php';
require_once EVDA_PLUGIN_DIR . 'includes/class-ev-document.php';
require_once EVDA_PLUGIN_DIR . 'includes/class-ev-pdf.php';
require_once EVDA_PLUGIN_DIR . 'includes/class-evda-qr-encoder.php';
require_once EVDA_PLUGIN_DIR . 'includes/class-ev-qrcode.php';
require_once EVDA_PLUGIN_DIR . 'includes/class-evda-lookup.php';
require_once EVDA_PLUGIN_DIR . 'includes/class-ev-shortcodes.php';
require_once EVDA_PLUGIN_DIR . 'includes/class-ev-email.php';
require_once EVDA_PLUGIN_DIR . 'includes/class-ev-letter-types.php';
require_once EVDA_PLUGIN_DIR . 'admin/class-ev-admin.php';
require_once EVDA_PLUGIN_DIR . 'admin/class-ev-import.php';

// Activation: only run DB install.
register_activation_hook( __FILE__, array( 'EVDA_Database', 'install' ) );

register_deactivation_hook( __FILE__, function() {} );

// ============================================================================
// Bootstrap on plugins_loaded
// ============================================================================
add_action( 'plugins_loaded', 'evda_init' );
function evda_init() {
    EVDA_Database::migrate_options();

    $stored_ver = get_option( 'evda_db_version', get_option( 'ev_db_version', '0' ) );
    $missing    = EVDA_Database::get_missing_tables();

    if ( ! empty( $missing ) || version_compare( $stored_ver, EVDA_VERSION, '<' ) ) {
        EVDA_Database::install();
    }

    EVDA_Import::register_hooks();
    new EVDA_Admin();
    new EVDA_Shortcodes();
    EVDA_PDF::register_endpoint();
}

// Seed Other Letter types on admin_init so this never runs during activation.
add_action( 'admin_init', 'evda_seed_letter_types' );
function evda_seed_letter_types() {
    if ( false === get_option( EVDA_LetterTypes::OPTION_KEY, false ) ) {
        EVDA_LetterTypes::seed_defaults();
    }
}

// ============================================================================
// AJAX endpoints
// ============================================================================

add_action( 'wp_ajax_evda_patch_old_letters', 'evda_patch_old_letters' );
function evda_patch_old_letters() {
    check_ajax_referer( 'evda_admin_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized' );

    global $wpdb;
    $table = esc_sql( EVDA_Database::validate_table( EVDA_Database::documents_table() ) );

    $docs = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        "SELECT id, pdf_path, verification_id FROM `{$table}` WHERE pdf_path != '' AND pdf_path IS NOT NULL" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    );
    $cleaned = 0;

    foreach ( $docs as $doc ) {
        if ( strpos( $doc->pdf_path, 'dynamic:' ) === 0 ) continue;
        if ( file_exists( $doc->pdf_path ) ) {
            wp_delete_file( $doc->pdf_path );
        }
        $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $table,
            array( 'pdf_path' => 'dynamic:' . $doc->verification_id ),
            array( 'id' => $doc->id ),
            array( '%s' ),
            array( '%d' )
        );
        $cleaned++;
    }

    $msg = $cleaned > 0
        ? $cleaned . ' old static letter file(s) converted to live rendering.'
        : 'All letters are already using live rendering. No changes needed.';

    wp_send_json_success( array( 'patched' => $cleaned, 'message' => $msg ) );
}

add_action( 'wp_ajax_evda_preview_letter', 'evda_preview_letter' );
function evda_preview_letter() {
    check_ajax_referer( 'evda_admin_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );

    $type = sanitize_text_field( wp_unslash( $_GET['type'] ?? 'experience' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

    $emp = (object) array(
        'full_name'       => 'John Smith',
        'employee_id'     => 'EMP-001',
        'father_name'     => 'Robert Smith',
        'cnic'            => '12345-6789012-3',
        'email'           => 'john@example.com',
        'position'        => 'Web Developer',
        'department'      => 'IT & Programming',
        'joining_date'    => '2023-01-15',
        'leaving_date'    => '2024-12-31',
        'intern_start'    => '2023-06-01',
        'intern_end'      => '2023-08-31',
        'status'          => $type === 'internship' ? 'Intern' : 'Former Employee',
        'photo_url'       => '',
        'tasks_completed' => 'Virtual Assistant, Data Entry, Email Handling',
        'custom_fields'   => '',
    );
    $doc_data = array(
        'document_type' => $type,
        'issue_date'    => current_time( 'Y-m-d' ),
        'leaving_date'  => '2024-12-31',
    );
    $vid = 'PREVIEW-' . strtoupper( substr( md5( time() ), 0, 8 ) );
    EVDA_PDF::output_letter( EVDA_PDF::build_letter( $emp, $doc_data, $vid ) );
}

add_action( 'wp_ajax_evda_dl_import_template', 'evda_download_import_template' );
function evda_download_import_template() {
    check_ajax_referer( 'evda_admin_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Unauthorized', '', array( 'response' => 403 ) );
    }
    header( 'Content-Type: text/csv' );
    header( 'Content-Disposition: attachment; filename="ev-import-template.csv"' );
    echo "employee_id,document_type,verification_id,issue_date,leaving_date,notes\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    echo "EMP-001,experience,EXP-2024-001,2024-01-15,2024-12-31,Sample\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    exit;
}

add_action( 'wp_ajax_evda_reseed_lt_templates', 'evda_reseed_lt_templates' );
function evda_reseed_lt_templates() {
    check_ajax_referer( 'evda_admin_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Unauthorized' );
    }
    EVDA_LetterTypes::force_reseed_templates();
    wp_send_json_success( array( 'message' => 'Letter templates and email text have been reset to the defaults.' ) );
}

add_action( 'wp_ajax_evda_get_lt_data', 'evda_get_lt_data' );
function evda_get_lt_data() {
    check_ajax_referer( 'evda_admin_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Unauthorized' );
    }
    $slug = sanitize_key( wp_unslash( $_POST['slug'] ?? '' ) );
    wp_send_json_success( array(
        'template'      => get_option( 'evda_letter_template_' . $slug, '' ),
        'email_subject' => get_option( 'evda_email_subject_'   . $slug, '' ),
        'email_body'    => get_option( 'evda_email_body_'      . $slug, '' ),
    ) );
}

add_action( 'wp_ajax_evda_qr_image',        'evda_serve_qr_image' );
add_action( 'wp_ajax_nopriv_evda_qr_image', 'evda_serve_qr_image' );
function evda_serve_qr_image() {
    $raw_data  = isset( $_GET['data'] )  ? sanitize_text_field( wp_unslash( $_GET['data'] ) )  : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $raw_token = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

    if ( ! $raw_data || ! $raw_token ) {
        wp_die( 'Missing required parameters.', '', array( 'response' => 400 ) );
    }
    if ( ! hash_equals( wp_hash( $raw_data ), $raw_token ) ) {
        wp_die( 'Invalid security token.', '', array( 'response' => 403 ) );
    }

    $data      = esc_url_raw( $raw_data );
    $site_host = wp_parse_url( home_url(), PHP_URL_HOST );
    $data_host = wp_parse_url( $data, PHP_URL_HOST );

    if ( empty( $data_host ) || strtolower( $data_host ) !== strtolower( $site_host ) ) {
        wp_die( 'Invalid request target.', '', array( 'response' => 403 ) );
    }

    // Generated on this server. No external service is contacted.
    $svg = EVDA_QRCode::svg( $data );
    if ( '' === $svg ) {
        wp_die( 'QR code could not be generated.', '', array( 'response' => 404 ) );
    }

    header( 'Content-Type: image/svg+xml; charset=utf-8' );
    header( 'Cache-Control: public, max-age=604800' );
    header( 'X-Content-Type-Options: nosniff' );
    echo $svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG built by EVDA_QR_Encoder from numbers only
    exit;
}
