<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class EVDA_Email {

    /**
     * Send letter notification to employee.
     * Called automatically after a letter is generated.
     */
    public static function send_letter_notification( $employee, $doc, $vid ) {
        // Check if email sending is enabled
        if ( ! get_option( 'evda_email_enabled', 1 ) ) return false;

        $to = sanitize_email( $employee->email ?? '' );
        if ( ! $to || ! is_email( $to ) ) return false;

        $type        = sanitize_key( $doc['document_type'] );
        $issuer_ctx  = array( 'vid' => (string) $vid, 'employee' => $employee, 'type' => (string) ( $doc['document_type'] ?? '' ), 'for' => 'email' );
        $company     = evda_issuer( $issuer_ctx )['name'];
        $verify_url  = EVDA_Document::get_verification_url( $vid );
        $issue_date  = evda_format_date( $doc['issue_date'] );

        // Human-readable label for any letter type.
        $label = EVDA_LetterTypes::get_label( $type );
        // A custom letter uses the title typed when it was issued.
        if ( 'custom_letter' === $type && ! empty( $doc['extra_data']['custom_title'] ) ) {
            $label = sanitize_text_field( $doc['extra_data']['custom_title'] );
        }

        // Get template from settings or use default
        $subject_tpl = get_option( 'evda_email_subject_' . $type, '' );
        $body_tpl    = get_option( 'evda_email_body_' . $type, '' );

        // Build replacements
        $replacements = array(
            '{employee_name}'   => esc_html( $employee->full_name ),
            '{employee_id}'     => esc_html( $employee->employee_id ),
            '{position}'        => esc_html( $employee->position ),
            '{department}'      => esc_html( $employee->department ),
            '{company}'         => esc_html( $company ),
            '{issue_date}'      => esc_html( $issue_date ),
            '{verification_id}' => esc_html( $vid ),
            '{verify_url}'      => esc_url( $verify_url ),
            '{letter_type}'     => esc_html( $label ),
            '{reference_no}'    => esc_html( (string) ( $doc['reference_no'] ?? '' ) ),
            // Link to the letter or ID card itself (1.9.0).
            '{document_url}'    => esc_url( EVDA_PDF::get_letter_url( $vid ) ),
        );

        // Extra fields filled in when the letter was issued (for example
        // {new_position} or {transfer_date}). Standard placeholders above win.
        if ( ! empty( $doc['extra_data'] ) && is_array( $doc['extra_data'] ) ) {
            foreach ( $doc['extra_data'] as $extra_key => $extra_val ) {
                $placeholder = '{' . sanitize_key( $extra_key ) . '}';
                if ( '{}' === $placeholder || isset( $replacements[ $placeholder ] ) || ! is_scalar( $extra_val ) ) {
                    continue;
                }
                // The letter body of a custom letter is not repeated in the email.
                if ( 'custom_content' === $extra_key ) {
                    continue;
                }
                $replacements[ $placeholder ] = esc_html( (string) $extra_val );
            }
        }

        // Subject
        if ( ! $subject_tpl ) {
            /* translators: placeholders in braces stay as they are */
            $subject_tpl = __( 'Your {letter_type} from {company}', 'employee-verification-document-authentication' );
        }
        $subject = str_replace( array_keys($replacements), array_values($replacements), $subject_tpl );

        // Body
        if ( ! $body_tpl ) {
            $body_tpl = self::default_body( $type );
        }
        $body_text = str_replace( array_keys($replacements), array_values($replacements), $body_tpl );

        // Build HTML email
        $html_body = self::wrap_html( $body_text, $label, $company, $verify_url, $vid, $type );

        /**
         * Filters the notification email before it is sent.
         *
         * @param array  $args     to, subject, body, headers, attachments.
         * @param object $employee Employee row.
         * @param array  $doc      Letter data.
         * @param string $vid      Verification ID.
         */
        $args = (array) apply_filters(
            'evda_email_args',
            array(
                'to'          => $to,
                'subject'     => $subject,
                'body'        => $html_body,
                'headers'     => self::get_headers( $issuer_ctx ),
                'attachments' => array(),
            ),
            $employee,
            $doc,
            $vid
        );

        $sent = wp_mail( $args['to'], $args['subject'], $args['body'], $args['headers'], $args['attachments'] );

        // Log the attempt
        self::log( array(
            'employee_id' => $employee->employee_id,
            'email'       => $to,
            'type'        => $type,
            'vid'         => $vid,
            'sent'        => $sent ? 1 : 0,
            'sent_at'     => current_time( 'mysql' ),
        ) );

        return $sent;
    }

    /**
     * Tells an employee that one of their documents was checked on the public
     * verification page (2.1.0, Settings > Email). Never says who checked it.
     *
     * @param object $employee   Employee row (with email).
     * @param object $doc        Document row.
     * @param string $status     Status shown to the visitor.
     * @param string $checked_at Site-local time of the check (Y-m-d H:i:s).
     * @return bool Sent.
     */
    public static function send_check_notice( $employee, $doc, $status, $checked_at ) {
        $to = sanitize_email( (string) ( $employee->email ?? '' ) );
        if ( ! $to || ! is_email( $to ) ) {
            return false;
        }
        $vid        = (string) $doc->verification_id;
        $type       = (string) $doc->document_type;
        $issuer_ctx = array( 'vid' => $vid, 'employee' => $employee, 'type' => $type, 'for' => 'email' );
        $company    = (string) evda_issuer( $issuer_ctx )['name'];
        $label      = EVDA_LetterTypes::get_label( $type );
        $verify_url = EVDA_Document::get_verification_url( $vid );
        $when       = '' !== $checked_at ? evda_format_date( substr( $checked_at, 0, 10 ) ) . ' ' . mysql2date( get_option( 'time_format' ), $checked_at ) : '';

        /* translators: %s: document type, for example "Experience Letter" */
        $subject = sprintf( __( 'Your %s was checked', 'employee-verification-document-authentication' ), $label );
        $body    = sprintf(
            /* translators: 1: employee name, 2: document type, 3: verification ID, 4: issue date, 5: organisation, 6: date and time, 7: status, for example "Valid" */
            __( "Dear %1\$s,\n\nYour %2\$s (verification ID %3\$s, issued on %4\$s) was checked on the %5\$s verification page on %6\$s.\nThe result shown was: <strong>%7\$s</strong>.\n\nThis is usually a bank, an embassy or an employer confirming the document you gave them. The person who checked it is not identified.\n\nIf you did not give this document to anyone recently, please contact %5\$s.", 'employee-verification-document-authentication' ),
            esc_html( (string) $employee->full_name ),
            esc_html( $label ),
            esc_html( $vid ),
            esc_html( evda_format_date( $doc->issue_date ) ),
            esc_html( $company ),
            esc_html( $when ),
            esc_html( EVDA_Document::status_label( $status ) )
        );
        $html = self::wrap_html( $body, $label, $company, $verify_url, $vid, $type );

        /**
         * Filters the "your document was checked" email before it is sent (2.1.0).
         *
         * @param array  $args     to, subject, body, headers, attachments.
         * @param object $employee Employee row.
         * @param object $doc      Document row.
         * @param string $status   Status shown to the visitor.
         */
        $args = (array) apply_filters(
            'evda_check_notice_email',
            array(
                'to'          => $to,
                'subject'     => $subject,
                'body'        => $html,
                'headers'     => self::get_headers( $issuer_ctx ),
                'attachments' => array(),
            ),
            $employee,
            $doc,
            $status
        );
        if ( empty( $args['to'] ) ) {
            return false;
        }
        return (bool) wp_mail( $args['to'], $args['subject'], $args['body'], $args['headers'], $args['attachments'] );
    }

    private static function default_body( $type ) {
        if ( EVDA_ID_Card::is_card( $type ) ) {
            /* translators: placeholders in braces stay as they are */
            return __( "Dear {employee_name},\n\nYour {letter_type} from {company} has been issued on {issue_date}.\n\n<strong>Employee ID:</strong> {employee_id}\n<strong>Position:</strong> {position}\n<strong>Department:</strong> {department}\n\n<a href=\"{document_url}\">View and print your ID card</a>\n\nAnyone can check that your card is genuine by scanning its QR code, or with the button below.\n\nBest regards,\n{company}", 'employee-verification-document-authentication' );
        }
        if ( $type === 'internship' ) {
            /* translators: placeholders in braces stay as they are */
            return __( "Dear {employee_name},\n\nCongratulations on completing your internship at {company}!\n\nWe are pleased to issue your Internship Completion Letter. Please find the details below:\n\n<strong>Employee ID:</strong> {employee_id}\n<strong>Position:</strong> {position}\n<strong>Department:</strong> {department}\n<strong>Issue Date:</strong> {issue_date}\n\nYou can verify this letter at any time using the button below.\n\nWe wish you all the best in your future career.\n\nBest regards,\n{company}", 'employee-verification-document-authentication' );
        }
        if ( $type === 'experience' ) {
            /* translators: placeholders in braces stay as they are */
            return __( "Dear {employee_name},\n\nPlease find your Experience Letter from {company} issued on {issue_date}.\n\n<strong>Employee ID:</strong> {employee_id}\n<strong>Position:</strong> {position}\n<strong>Department:</strong> {department}\n<strong>Issue Date:</strong> {issue_date}\n\nYou can verify this letter using the button below.\n\nWe wish you great success in your future endeavors.\n\nBest regards,\n{company}", 'employee-verification-document-authentication' );
        }
        // Generic default for other letter types.
        /* translators: placeholders in braces stay as they are */
        return __( "Dear {employee_name},\n\nPlease find your {letter_type} from {company} issued on {issue_date}.\n\n<strong>Employee ID:</strong> {employee_id}\n<strong>Position:</strong> {position}\n<strong>Department:</strong> {department}\n\nYou can verify this document using the button below.\n\nBest regards,\n{company}", 'employee-verification-document-authentication' );
    }

    /**
     * Wraps email content in HTML template.
     * Inline styles are required for email client compatibility.
     * Gmail, Outlook, and Apple Mail strip external stylesheets.
     * Inline CSS is the established industry standard for HTML emails.
     */
    private static function wrap_html( $body_text, $label, $company, $verify_url, $vid, $type = '' ) {
        $logo_id  = evda_issuer( array( 'vid' => (string) $vid, 'for' => 'email' ) )['logo_id'];
        $logo_url = $logo_id ? wp_get_attachment_image_url( $logo_id, 'medium' ) : '';
        $logo_tag = $logo_url
            ? '<img src="' . esc_url($logo_url) . '" style="max-height:70px;max-width:200px;" alt="' . esc_attr($company) . '">'
            : '<strong style="font-size:20px;color:#ffffff;">' . esc_html($company) . '</strong>';

        // Email colors from settings
        $c_header   = get_option('evda_email_color_header',   '#003366');
        $c_accent   = get_option('evda_email_color_accent',   '#003366');
        $c_button   = get_option('evda_email_color_button',   '#003366');
        $c_bg       = get_option('evda_email_color_bg',       '#f4f6f9');
        $c_text     = get_option('evda_email_color_text',     '#333333');
        $c_title_bg = get_option('evda_email_color_title_bg', '#e8f0fe');
        $c_title_tx = get_option('evda_email_color_title_tx', '#003366');

        $body_html = nl2br( $body_text );

        return '<!DOCTYPE html>
<html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"' . ( is_rtl() ? ' dir="rtl"' : '' ) . '>
<head><meta charset="UTF-8"></head>
<body style="margin:0;padding:0;background:' . esc_attr($c_bg) . ';font-family:Arial,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:' . esc_attr($c_bg) . ';padding:30px 0;">
  <tr><td align="center">
    <table width="600" cellpadding="0" cellspacing="0" style="background:#fff;border-radius:8px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,.1);">
      <tr><td style="background:' . esc_attr($c_header) . ';padding:24px 32px;text-align:center;">
        ' . $logo_tag . '
      </td></tr>
      <tr><td style="background:' . esc_attr($c_title_bg) . ';padding:14px 32px;border-bottom:3px solid ' . esc_attr($c_title_tx) . ';text-align:center;">
        <p style="margin:0;font-size:16px;font-weight:700;color:' . esc_attr($c_title_tx) . ';text-transform:uppercase;letter-spacing:1px;">' . esc_html( sprintf(
            /* translators: %s: letter type */
            __( '%s Issued', 'employee-verification-document-authentication' ),
            $label
        ) ) . '</p>
      </td></tr>
      <tr><td style="padding:28px 32px;font-size:14px;color:' . esc_attr($c_text) . ';line-height:1.8;">
        ' . $body_html . '
      </td></tr>
      <tr><td style="padding:0 32px 28px;text-align:center;">
        <a href="' . esc_url($verify_url) . '" style="display:inline-block;background:' . esc_attr($c_button) . ';color:#fff;padding:12px 32px;border-radius:6px;text-decoration:none;font-size:15px;font-weight:600;">
          🔗 ' . ( EVDA_ID_Card::is_card( (string) $type ) ? esc_html__( 'Verify This ID Card', 'employee-verification-document-authentication' ) : esc_html__( 'Verify This Letter', 'employee-verification-document-authentication' ) ) . '
        </a>
        <p style="margin-top:12px;font-size:12px;color:#888;">' . esc_html__( 'Verification ID:', 'employee-verification-document-authentication' ) . ' <strong style="font-family:monospace;color:' . esc_attr($c_accent) . ';">' . esc_html($vid) . '</strong></p>
        <p style="font-size:11px;color:#aaa;">' . esc_html__( 'Or copy this link:', 'employee-verification-document-authentication' ) . ' ' . esc_url($verify_url) . '</p>
      </td></tr>
      <tr><td style="background:#f9f9f9;padding:16px 32px;border-top:1px solid #eee;text-align:center;font-size:11px;color:#999;">
        ' . esc_html( sprintf(
            /* translators: %s: organisation name */
            __( 'This email was sent by %s', 'employee-verification-document-authentication' ),
            $company
        ) ) . ' | ' . esc_html( get_bloginfo('url') ) . '
      </td></tr>
    </table>
  </td></tr>
</table>
</body>
</html>';
    }

    /**
     * Lighten a hex color by mixing with white.
     * $amount: 0 = original, 1 = white
     */
    private static function hex_lighten( $hex, $amount ) {
        $hex = ltrim($hex, '#');
        if ( strlen($hex) !== 6 ) return '#e8f0fe';
        $r = hexdec(substr($hex,0,2));
        $g = hexdec(substr($hex,2,2));
        $b = hexdec(substr($hex,4,2));
        $r = (int) round($r + (255 - $r) * $amount);
        $g = (int) round($g + (255 - $g) * $amount);
        $b = (int) round($b + (255 - $b) * $amount);
        return sprintf('#%02x%02x%02x', $r, $g, $b);
    }

    public static function build_test_email_html( $body_text, $company, $verify_url, $vid ) {
        return self::wrap_html( $body_text, __( 'Test Email', 'employee-verification-document-authentication' ), $company, $verify_url, $vid );
    }

    /**
     * Headers for every email the plugin sends.
     *
     * The From name and address come from Settings > Email Settings. When they
     * are left empty the previous behaviour applies: site name and admin email.
     *
     * @return array
     */
    public static function get_headers( $context = array() ) {
        // 1.8.3: the sender can depend on who issues the letter (see evda_issuer()).
        $issuer     = evda_issuer( is_array( $context ) ? $context : array() );
        $from_name  = trim( (string) $issuer['from_name'] );
        $from_email = sanitize_email( (string) $issuer['from_email'] );

        if ( '' === $from_name ) {
            $from_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
        }
        if ( ! $from_email || ! is_email( $from_email ) ) {
            $from_email = sanitize_email( get_option( 'admin_email' ) );
        }

        // A header value must stay on one line and must not contain angle brackets or quotes.
        $from_name = trim( preg_replace( '/[\r\n<>"]+/', ' ', $from_name ) );

        return array(
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . $from_name . ' <' . $from_email . '>',
        );
    }

    /** Number of log rows to keep. Older rows are removed as new ones arrive. */
    const LOG_LIMIT = 500;

    private static function log( $data ) {
        global $wpdb;
        $table = EVDA_Database::email_log_table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $ok = $wpdb->insert(
            $table,
            array(
                'employee_id' => substr( (string) ( $data['employee_id'] ?? '' ), 0, 50 ),
                'email'       => substr( (string) ( $data['email'] ?? '' ), 0, 200 ),
                'type'        => substr( sanitize_key( $data['type'] ?? '' ), 0, 100 ),
                'vid'         => substr( (string) ( $data['vid'] ?? '' ), 0, 64 ),
                'sent'        => empty( $data['sent'] ) ? 0 : 1,
                'sent_at'     => $data['sent_at'] ?? current_time( 'mysql' ),
            ),
            array( '%s', '%s', '%s', '%s', '%d', '%s' )
        );
        if ( ! $ok ) {
            return;
        }

        // Keep the table small: drop everything older than the newest LOG_LIMIT rows.
        $safe_table = esc_sql( EVDA_Database::validate_table( $table ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $cutoff = (int) $wpdb->get_var(
            $wpdb->prepare( "SELECT id FROM `{$safe_table}` ORDER BY id DESC LIMIT 1 OFFSET %d", self::LOG_LIMIT ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        );
        if ( $cutoff > 0 ) {
            // A trailing phpcs:ignore replaces one on the line above, so every code is listed here.
            $wpdb->query( $wpdb->prepare( "DELETE FROM `{$safe_table}` WHERE id <= %d", $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- log pruning; nothing to cache
        }
    }

    /**
     * Email log rows, newest first.
     *
     * @param int $limit  Rows per page.
     * @param int $offset Rows to skip.
     * @return array List of associative arrays (employee_id, email, type, vid, sent, sent_at).
     */
    public static function get_logs( $limit = 100, $offset = 0 ) {
        global $wpdb;
        $table = esc_sql( EVDA_Database::validate_table( EVDA_Database::email_log_table() ) );
        if ( ! $table ) {
            return array();
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare( "SELECT employee_id, email, type, vid, sent, sent_at FROM `{$table}` ORDER BY id DESC LIMIT %d OFFSET %d", max( 1, (int) $limit ), max( 0, (int) $offset ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            ARRAY_A
        );
        return is_array( $rows ) ? $rows : array();
    }

    /** Total number of email log rows. */
    public static function count_logs() {
        global $wpdb;
        $table = esc_sql( EVDA_Database::validate_table( EVDA_Database::email_log_table() ) );
        if ( ! $table ) {
            return 0;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" );
    }
}
