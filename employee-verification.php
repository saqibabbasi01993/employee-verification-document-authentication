<?php
/**
 * Plugin Name:       Employee Verification & Document Authentication
 * Plugin URI:        https://skfreelancers.com/
 * Description:       Manage employees, issue verifiable internship and experience letters with QR codes, and let visitors verify staff and documents on your website using simple shortcodes.
 * Version:           1.3.4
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

define( 'EVDA_VERSION',     '1.3.4' );
define( 'EVDA_PLUGIN_DIR',  plugin_dir_path( __FILE__ ) );
define( 'EVDA_PLUGIN_URL',  plugin_dir_url( __FILE__ ) );
define( 'EVDA_PLUGIN_FILE', __FILE__ );

// Core includes
require_once EVDA_PLUGIN_DIR . 'includes/class-ev-database.php';
require_once EVDA_PLUGIN_DIR . 'includes/class-ev-employee.php';
require_once EVDA_PLUGIN_DIR . 'includes/class-ev-document.php';
require_once EVDA_PLUGIN_DIR . 'includes/class-ev-pdf.php';
require_once EVDA_PLUGIN_DIR . 'includes/class-ev-qrcode.php';
require_once EVDA_PLUGIN_DIR . 'includes/class-ev-shortcodes.php';
require_once EVDA_PLUGIN_DIR . 'includes/class-ev-email.php';
require_once EVDA_PLUGIN_DIR . 'admin/class-ev-admin.php';
require_once EVDA_PLUGIN_DIR . 'admin/class-ev-import.php';

register_activation_hook( __FILE__, array( 'EVDA_Database', 'install' ) );
register_deactivation_hook( __FILE__, function() {
    // Intentionally left blank.
    // Data (employees, documents, settings) is preserved on deactivation.
    // It is only removed when the plugin is fully deleted (uninstall.php).
} );

// Patch existing generated letters (remove old Authorized Signatory block)
add_action( 'wp_ajax_evda_patch_old_letters', 'evda_patch_old_letters' );
function evda_patch_old_letters() {
    check_ajax_referer( 'evda_admin_nonce', 'nonce' );
    if ( ! current_user_can('manage_options') ) wp_send_json_error('Unauthorized');

    global $wpdb;
    $table = esc_sql( EVDA_Database::validate_table( EVDA_Database::documents_table() ) );

    $docs = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        "SELECT id, pdf_path, verification_id FROM `{$table}` WHERE pdf_path != '' AND pdf_path IS NOT NULL"
    );
    $cleaned = 0;

    foreach ( $docs as $doc ) {
        // Already dynamic — nothing to do
        if ( strpos($doc->pdf_path, 'dynamic:') === 0 ) continue;

        // It's an old static file — delete it from disk and update the record
        if ( file_exists($doc->pdf_path) ) {
            wp_delete_file( $doc->pdf_path );
        }

        // Convert to dynamic reference
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->update( $table,
            array('pdf_path' => 'dynamic:' . $doc->verification_id),
            array('id' => $doc->id),
            array('%s'), array('%d')
        );
        $cleaned++;
    }

    $msg = $cleaned > 0
        ? $cleaned . ' old static letter file(s) converted to live rendering.'
        : 'All letters are already using live rendering. No changes needed.';

    wp_send_json_success( array('patched' => $cleaned, 'message' => $msg) );
}

// Letter preview endpoint
add_action( 'wp_ajax_evda_preview_letter', 'evda_preview_letter' );
function evda_preview_letter() {
    check_ajax_referer( 'evda_admin_nonce', 'nonce' );
    if ( ! current_user_can('manage_options') ) wp_die('Unauthorized');
    $type = sanitize_text_field( wp_unslash( $_GET['type'] ?? 'experience' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- protected by check_ajax_referer() above
    // Build a dummy employee for preview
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
        'tasks_completed' => 'Virtual Assistant, Data Entry, Email Handling, Social Media Management',
        'custom_fields'   => '',
    );
    $doc_data = array(
        'document_type' => $type,
        'issue_date'    => current_time('Y-m-d'),
        'leaving_date'  => '2024-12-31',
    );
    $vid = 'PREVIEW-' . strtoupper(substr(md5(time()),0,8));
    // build_letter() builds a complete standalone HTML document. Every dynamic value
    // inside it is escaped at the point of output using esc_html(), esc_attr(), esc_url().
    // The content is sent via EVDA_PDF::output_letter() which sets correct headers and
    // outputs the pre-escaped HTML through a dedicated output function.
    EVDA_PDF::output_letter( EVDA_PDF::build_letter( $emp, $doc_data, $vid ) );
}

// CSV template download
add_action( 'wp_ajax_evda_dl_import_template', 'evda_download_import_template' );
function evda_download_import_template() {
    check_ajax_referer( 'evda_admin_nonce', 'nonce' );
    header( 'Content-Type: text/csv' );
    header( 'Content-Disposition: attachment; filename="ev-import-template.csv"' );
    echo "employee_id,document_type,verification_id,issue_date,leaving_date,notes\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hardcoded CSV headers
    echo "EMP-001,experience,EXP-2024-001,2024-01-15,2024-12-31,Issued before plugin install\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hardcoded CSV example row
    echo "EMP-002,internship,INT-2024-001,2024-06-01,,Summer internship 2024\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hardcoded CSV example row
    exit;
}

function evda_init() {
    // Always run option migration first — copies ev_ prefixed options to evda_ for
    // existing installs upgrading from older versions. Safe and idempotent.
    EVDA_Database::migrate_options();

    // After migration, evda_db_version may now be set from the old ev_db_version.
    // Fall back to old key as well so upgrades without reactivation are handled.
    $stored_ver = get_option( 'evda_db_version', get_option( 'ev_db_version', '0' ) );

    // Run install/upgrade if:
    // 1. Tables are physically missing (fresh install or manual upload without activation)
    // 2. Stored version is older than current (upgrade — adds new columns safely)
    $missing       = EVDA_Database::get_missing_tables();
    $needs_install = ! empty( $missing ) || version_compare( $stored_ver, EVDA_VERSION, '<' );

    if ( $needs_install ) {
        EVDA_Database::install(); // always uses CREATE TABLE IF NOT EXISTS — never drops data
    }

    EVDA_Import::register_hooks();
    new EVDA_Admin();
    new EVDA_Shortcodes();
    EVDA_PDF::register_endpoint();
}
add_action( 'plugins_loaded', 'evda_init' );

// QR image AJAX endpoint — serves a QR image for any URL, used in PDF letters
add_action( 'wp_ajax_evda_qr_image',        'evda_serve_qr_image' );
add_action( 'wp_ajax_nopriv_evda_qr_image', 'evda_serve_qr_image' );
function evda_serve_qr_image() {
    // PUBLIC ENDPOINT — No nonce used intentionally.
    // This endpoint serves QR code images embedded in letter documents viewed by
    // unauthenticated visitors. wp_verify_nonce() requires a logged-in session and
    // cannot be used for nopriv endpoints. Security is enforced via an HMAC token
    // (wp_hash) generated server-side — unforgeable without the WordPress secret key.
    // The token is validated BEFORE the data parameter is used in any way.

    // Read raw values first — token validated immediately before any use.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public nopriv endpoint; HMAC token used instead (see above)
    $raw_data  = isset( $_GET['data'] )  ? sanitize_text_field( wp_unslash( $_GET['data'] ) )  : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public nopriv endpoint; HMAC token used instead (see above)
    $raw_token = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

    // SECURITY: Validate HMAC token BEFORE using $raw_data for anything.
    // Any request with missing or invalid token is immediately rejected.
    if ( ! $raw_data || ! $raw_token ) {
        wp_die( 'Missing required parameters.', '', array( 'response' => 400 ) );
    }
    if ( ! hash_equals( wp_hash( $raw_data ), $raw_token ) ) {
        wp_die( 'Invalid security token.', '', array( 'response' => 403 ) );
    }

    // Token validated — safe to use as URL.
    $data = esc_url_raw( $raw_data );

    // Validate that $data is a URL on this WordPress site — only our own verify URLs
    // should be encoded into QR codes. The HMAC token already prevents forgery,
    // this check adds an extra layer ensuring only local site URLs are QR-encoded.
    $site_host  = wp_parse_url( home_url(), PHP_URL_HOST );
    $data_host  = wp_parse_url( $data, PHP_URL_HOST );
    if ( empty( $data_host ) || strtolower( $data_host ) !== strtolower( $site_host ) ) {
        wp_die( 'Invalid request target.', '', array( 'response' => 403 ) );
    }

    // Try live APIs
    $apis = array(
        'https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=' . urlencode($data),
        'https://chart.googleapis.com/chart?chs=200x200&cht=qr&chl=' . urlencode($data),
    );
    foreach ( $apis as $api_url ) {
        $resp = wp_remote_get( $api_url, array('timeout'=>5) );
        if ( ! is_wp_error($resp) && wp_remote_retrieve_response_code($resp) === 200 ) {
            header('Content-Type: image/png');
            header('Cache-Control: public, max-age=86400');
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo wp_remote_retrieve_body( $resp ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary PNG image data from trusted QR API
            exit;
        }
    }

    // GD fallback
    if ( extension_loaded('gd') ) {
        $size  = 200;
        $img   = imagecreatetruecolor($size, $size);
        $white = imagecolorallocate($img, 255,255,255);
        $black = imagecolorallocate($img, 0,0,0);
        $blue  = imagecolorallocate($img, 0,51,102);
        imagefill($img,0,0,$white);
        imagerectangle($img,0,0,$size-1,$size-1,$black);
        imagerectangle($img,4,4,$size-5,$size-5,$black);

        // Finder-pattern-like squares
        foreach([[10,10],[150,10],[10,150]] as $pos){
            imagefilledrectangle($img,$pos[0],$pos[1],$pos[0]+40,$pos[1]+40,$black);
            imagefilledrectangle($img,$pos[0]+4,$pos[1]+4,$pos[0]+36,$pos[1]+36,$white);
            imagefilledrectangle($img,$pos[0]+10,$pos[1]+10,$pos[0]+30,$pos[1]+30,$black);
        }
        $hash = md5($data);
        for($i=0;$i<32;$i++){
            $v=$i<strlen($hash)?hexdec($hash[$i]):0;
            $x=70+($i%8)*10; $y=70+(int)($i/8)*10;
            if($v>8) imagefilledrectangle($img,$x,$y,$x+8,$y+8,$black);
        }
        imagestring($img,1,55,185,'Verify: '.substr($data,-20),$blue);
        header('Content-Type: image/png');
        header('Cache-Control: public, max-age=86400');
        imagepng($img);
        imagedestroy($img);
        exit;
    }

    // Ultimate fallback: 1x1 transparent PNG
    header('Content-Type: image/png');
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static base64-encoded 1x1 transparent PNG fallback
    exit;
}
