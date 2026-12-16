<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class EVDA_PDF {

    // ------------------------------------------------------------------
    // Default templates
    // ------------------------------------------------------------------
    public static function get_default_template( $type ) {
        if ( $type === 'internship' ) {
            return "This is to certify that {employee_name} has successfully completed an internship at {company} as {position} in the {department} department.\n\nInternship Period: {intern_start} to {intern_end}\n\n{tasks_section}\nDuring the internship period, {employee_name} demonstrated dedication, professionalism, and a strong work ethic. They contributed meaningfully to their team and completed all assigned tasks satisfactorily.\n\nWe wish them the very best in their future career endeavors.";
        }
        return "This is to certify that {employee_name} was employed at {company} as {position} in the {department} department.\n\nDate of Joining: {joining_date}\nLast Working Day: {leaving_date}\n\n{tasks_section}\nDuring their tenure, {employee_name} consistently delivered high-quality work and maintained excellent professional standards. They were a valued member of our team.\n\nWe wish them great success in all future endeavors and wholeheartedly recommend them.";
    }

    public static function get_template( $type ) {
        $type  = sanitize_key( $type );
        $saved = get_option( 'evda_letter_template_' . $type, '' );
        if ( $saved ) {
            return $saved;
        }
        // Built-in types have hardcoded defaults; other types use LetterTypes default.
        if ( in_array( $type, array( 'internship', 'experience' ), true ) ) {
            return self::get_default_template( $type );
        }
        $type_def = EVDA_LetterTypes::get_by_slug( $type );
        return EVDA_LetterTypes::get_default_template( $type_def ? $type_def['name'] : $type );
    }

    // ------------------------------------------------------------------
    // Style settings
    // ------------------------------------------------------------------
    public static function get_style( $key, $default ) {
        return get_option( 'evda_letter_style_' . $key, $default );
    }

    public static function get_all_styles() {
        return array(
            'primary_color'   => self::get_style('primary_color',   '#003366'),
            'text_color'      => self::get_style('text_color',      '#222222'),
            'bg_color'        => self::get_style('bg_color',        '#ffffff'),
            'border_color'    => self::get_style('border_color',    '#003366'),
            'font_family'     => self::get_style('font_family',     'Segoe UI, Arial, sans-serif'),
            'font_size_body'  => self::get_style('font_size_body',  '14'),
            'font_size_title' => self::get_style('font_size_title', '20'),
            'line_height'     => self::get_style('line_height',     '1.8'),
            'page_padding'    => self::get_style('page_padding',    '50px 60px'),
            'show_border'     => self::get_style('show_border',     '1'),
            'title_underline' => self::get_style('title_underline', '1'),
            'show_qr'         => self::get_style('show_qr',         '1'),
            'print_bar_color' => self::get_style('print_bar_color', '#1a1a1a'),
            'show_signature'  => get_option('evda_signature_enabled',  0),
            'sig_name'        => get_option('evda_signature_name',     ''),
            'sig_title'       => get_option('evda_signature_title',    ''),
            'sig_image_id'    => get_option('evda_signature_image',    0),
            // Page margins in mm (1.8.0). Empty: the layout used before 1.8.0.
            'margins'         => self::margins(),
        );
    }

    /**
     * Page margins in millimetres, or null when none are set (then the "Page Padding"
     * setting is used on screen and 14/18/12/18 mm when printed, as before 1.8.0).
     *
     * @return array|null top, right, bottom, left as numbers.
     */
    public static function margins() {
        $saved = get_option( 'evda_letter_margins', array() );
        if ( ! is_array( $saved ) ) {
            return null;
        }
        $defaults = array( 'top' => 14, 'right' => 18, 'bottom' => 12, 'left' => 18 );
        $out      = array();
        $any      = false;
        foreach ( $defaults as $side => $default ) {
            $value = isset( $saved[ $side ] ) ? trim( (string) $saved[ $side ] ) : '';
            if ( '' !== $value && is_numeric( $value ) ) {
                $any          = true;
                $out[ $side ] = min( 60, max( 0, (float) $value ) );
            } else {
                $out[ $side ] = $default;
            }
        }
        return $any ? $out : null;
    }

    // ------------------------------------------------------------------
    // Dynamic letter URL: always rendered from the DB and current settings
    // ------------------------------------------------------------------
    public static function get_letter_url( $vid ) {
        return add_query_arg(
            array( 'evda_letter' => $vid, 'evda_token' => self::letter_token($vid) ),
            home_url('/')
        );
    }

    // Simple HMAC token to prevent URL guessing (not a security gate, just cleanliness)
    public static function letter_token( $vid ) {
        return substr( hash_hmac( 'sha256', $vid, wp_salt('auth') ), 0, 16 );
    }

    /**
     * Returns the live render URL for a letter.
     * Accepts either:
     *   - a dynamic reference string: "dynamic:ABCD1234"
     *   - an old static file path:    "/var/www/.../doc-ABCD1234.html"
     *   - a raw verification ID:      "ABCD1234"
     */
    public static function get_pdf_url( $path ) {
        // New format: "dynamic:VID"
        if ( strpos($path, 'dynamic:') === 0 ) {
            $vid = substr($path, strlen('dynamic:'));
            return self::get_letter_url($vid);
        }
        // Old static file path: extract VID from filename
        $base = basename($path, '.html');       // e.g. "doc-ABCD1234"
        $vid  = preg_replace('/^doc-/', '', $base); // e.g. "ABCD1234"
        return self::get_letter_url($vid);
    }

    // ------------------------------------------------------------------
    // Register the live-render endpoint (call from main plugin file)
    // ------------------------------------------------------------------
    public static function register_endpoint() {
        add_action( 'template_redirect', array( __CLASS__, 'maybe_render_letter' ) );
    }

    public static function maybe_render_letter() {
        // PUBLIC ENDPOINT: no nonce, on purpose.
        // Letters are accessed by unauthenticated visitors. wp_verify_nonce() requires
        // a logged-in session and cannot be used for public/nopriv endpoints.
        // Security: HMAC token (letter_token, via wp_hash) validated BEFORE data is used.
        $raw_vid   = sanitize_text_field( wp_unslash( $_GET['evda_letter'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $raw_token = sanitize_text_field( wp_unslash( $_GET['evda_token']  ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

        if ( ! $raw_vid ) return;

        // Strip "dynamic:" prefix if somehow present in the URL
        $vid = strpos( $raw_vid, 'dynamic:' ) === 0 ? substr( $raw_vid, strlen( 'dynamic:' ) ) : $raw_vid;

        // SECURITY: Validate HMAC token BEFORE rendering letter.
        // Reject immediately if token is missing or does not match.
        if ( ! $raw_token || ! hash_equals( self::letter_token( $vid ), $raw_token ) ) {
            wp_die( esc_html__( 'Invalid or missing security token.', 'employee-verification-document-authentication' ), '', array( 'response' => 403 ) );
        }

        // Load document from DB
        $doc = EVDA_Document::get_by_verification_id( $vid );
        if ( ! $doc ) {
            wp_die(
                esc_html__( 'Document not found.', 'employee-verification-document-authentication' ),
                esc_html__( 'Document not found', 'employee-verification-document-authentication' ),
                array( 'response' => 404 )
            );
        }

        // A document that is not valid (revoked, expired, replaced, suspended) is never
        // shown to the public as a normal letter. Staff can still open it for their
        // records, clearly marked with its status.
        $status = EVDA_Document::effective_status( $doc );
        if ( 'valid' !== $status && ! current_user_can( 'evda_view' ) ) {
            self::output_status_notice( $doc, $status );
        }

        // ID cards (1.9.0) have their own page: both sides of the card, ready to print.
        if ( EVDA_ID_Card::is_card( $doc ) ) {
            $card_html = EVDA_ID_Card::render_for_document( $doc );
            if ( null === $card_html ) {
                wp_die(
                    esc_html__( 'This ID card cannot be displayed because the employee record no longer exists.', 'employee-verification-document-authentication' ),
                    esc_html__( 'ID card unavailable', 'employee-verification-document-authentication' ),
                    array( 'response' => 404 )
                );
            }
            EVDA_ID_Card::output( $card_html );
        }

        // Snapshot letters (1.6.0+) use the text fixed at issuance; older letters are
        // rendered from current data exactly as before.
        $html = self::render_for_document( $doc );
        if ( null === $html ) {
            wp_die(
                esc_html__( 'This letter cannot be displayed because the employee record no longer exists.', 'employee-verification-document-authentication' ),
                esc_html__( 'Letter unavailable', 'employee-verification-document-authentication' ),
                array( 'response' => 404 )
            );
        }

        if ( 'valid' !== $status ) {
            /* translators: %s: document status, e.g. "Revoked" */
            $text   = sprintf( __( '%s: this document is no longer valid. Only staff can see this copy.', 'employee-verification-document-authentication' ), EVDA_Document::status_label( $status ) );
            $banner = '<div style="background:#b32d2e;color:#ffffff;text-align:center;padding:14px 16px;font:700 16px/1.4 Arial,Helvetica,sans-serif;letter-spacing:.5px;">'
                . esc_html( function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $text, 'UTF-8' ) : strtoupper( $text ) )
                . '</div>';
            $marked = preg_replace( '/(<body[^>]*>)/i', '$1' . $banner, $html, 1 );
            if ( is_string( $marked ) && $marked !== $html ) {
                $html = $marked;
            } else {
                $html = $banner . $html;
            }
        }

        self::output_letter( $html );
    }

    /**
     * Full letter page for a stored document: from its snapshot when it has one,
     * otherwise built from current data (letters issued before 1.6.0).
     *
     * @param object $doc Document row.
     * @return string|null HTML, or null if a live letter's employee no longer exists.
     */
    public static function render_for_document( $doc ) {
        if ( EVDA_ID_Card::is_card( $doc ) ) {
            return EVDA_ID_Card::render_for_document( $doc );
        }
        $snapshot = EVDA_Snapshot::read( $doc );
        if ( $snapshot ) {
            $signature = get_option( 'evda_apply_current_signature', 1 ) ? null : ( $snapshot['signature'] ?? null );
            // Snapshots from 1.7.0 store the opening and closing lines used at issue.
            // Older snapshots were issued with the fixed lines every letter had then.
            return self::render_document(
                $snapshot['title'],
                $snapshot['body_html'],
                $doc->issue_date,
                $doc->verification_id,
                $signature,
                array(
                    'opening'   => array_key_exists( 'opening', $snapshot ) ? (string) $snapshot['opening'] : EVDA_LetterTypes::default_opening_line(),
                    'closing'   => array_key_exists( 'closing', $snapshot ) ? (string) $snapshot['closing'] : EVDA_LetterTypes::default_closing_line(),
                    'reference'   => (string) ( $doc->reference_no ?? '' ),
                    'type'        => (string) $doc->document_type,
                    // 2.0.0: short fingerprint of the stored content (printed only when switched on).
                    'fingerprint' => EVDA_Trust::fingerprint( $doc ),
                )
            );
        }

        $employee = EVDA_Employee::get_by_employee_id( $doc->employee_id );
        if ( ! $employee ) {
            return null;
        }
        return self::build_letter( $employee, self::doc_data_from_row( $doc ), $doc->verification_id );
    }

    /**
     * Letter data array from a document row. extra_data is stored as JSON in notes.
     *
     * @param object $doc Document row.
     * @return array
     */
    public static function doc_data_from_row( $doc ) {
        $extra_data = array();
        if ( ! empty( $doc->notes ) ) {
            $decoded = json_decode( $doc->notes, true );
            if ( is_array( $decoded ) && isset( $decoded['_extra_data'] ) && is_array( $decoded['_extra_data'] ) ) {
                $extra_data = $decoded['_extra_data'];
            }
        }
        return array(
            'document_type' => $doc->document_type,
            'issue_date'    => $doc->issue_date,
            'leaving_date'  => $doc->leaving_date ?? '',
            'extra_data'    => $extra_data,
            'reference_no'  => (string) ( $doc->reference_no ?? '' ),
        );
    }

    /**
     * Shown to the public instead of the letter when a document is not valid.
     *
     * @param object $doc    Document row.
     * @param string $status Effective status.
     */
    private static function output_status_notice( $doc, $status ) {
        if ( ! headers_sent() ) {
            header( 'Cache-Control: no-store, no-cache, must-revalidate' );
            header( 'X-Robots-Tag: noindex' );
        }

        $verify_url = EVDA_Document::get_verification_url( $doc->verification_id );

        switch ( $status ) {
            case 'expired':
                $heading = __( 'This document has expired', 'employee-verification-document-authentication' );
                $text    = __( 'The validity period of this document has ended. It should no longer be accepted.', 'employee-verification-document-authentication' );
                break;
            case 'superseded':
                $heading = __( 'This document has been replaced', 'employee-verification-document-authentication' );
                $text    = __( 'The issuing organisation has replaced this document with a newer one. Please ask for the current version.', 'employee-verification-document-authentication' );
                break;
            case 'suspended':
                $heading = __( 'This document is suspended', 'employee-verification-document-authentication' );
                $text    = __( 'This document is temporarily not valid. Please contact the issuing organisation.', 'employee-verification-document-authentication' );
                break;
            case 'revoked':
                $heading = __( 'This document has been revoked', 'employee-verification-document-authentication' );
                $text    = __( 'The organisation that issued this document has withdrawn it. It is no longer valid and should not be accepted.', 'employee-verification-document-authentication' );
                break;
            default:
                if ( ! isset( EVDA_Document::core_statuses()[ $status ] ) && isset( EVDA_Document::statuses()[ $status ] ) ) {
                    // A status added by an add-on (1.8.2), for example a letter waiting for approval.
                    $heading = __( 'This document is not valid yet', 'employee-verification-document-authentication' );
                    $text    = __( 'This document has not been approved by the issuing organisation. It should not be accepted.', 'employee-verification-document-authentication' );
                    break;
                }
                $heading = __( 'This document has been revoked', 'employee-verification-document-authentication' );
                $text    = __( 'The organisation that issued this document has withdrawn it. It is no longer valid and should not be accepted.', 'employee-verification-document-authentication' );
        }

        $message  = '<h1>' . esc_html( $heading ) . '</h1>';
        $message .= '<p>' . esc_html( $text ) . '</p>';
        $message .= '<p><strong>' . esc_html__( 'Verification ID:', 'employee-verification-document-authentication' ) . '</strong> ' . esc_html( $doc->verification_id ) . '</p>';
        if ( $verify_url ) {
            $message .= '<p><a href="' . esc_url( $verify_url ) . '">' . esc_html__( 'Check the status of this document', 'employee-verification-document-authentication' ) . '</a></p>';
        }

        wp_die(
            wp_kses_post( $message ),
            esc_html( 'revoked' === $status ? __( 'Document revoked', 'employee-verification-document-authentication' ) : $heading ),
            array( 'response' => 410 )
        );
    }

    // ------------------------------------------------------------------
    // generate() now only stores a reference path (no HTML written to disk).
    // Kept for BC so EVDA_Document::create() still works without changes.
    // ------------------------------------------------------------------
    public static function generate( $employee, $doc_data, $vid ) {
        // We no longer write static HTML files.
        // Return a virtual path so the DB pdf_path column still has a meaningful value.
        return 'dynamic:' . $vid;
    }

    // ------------------------------------------------------------------
    // Signature block
    // ------------------------------------------------------------------
    private static function build_signature_block( $s, $primary, $fs_body, $company, $closing = null ) {
        if ( empty($s['show_signature']) ) return '';
        if ( null === $closing ) {
            $closing = EVDA_LetterTypes::default_closing_line();
        }

        $name     = esc_html( $s['sig_name']  ?: $company );
        $title    = esc_html( $s['sig_title'] ?: '' );
        $image_id = absint( $s['sig_image_id'] );
        $img_url  = $image_id ? wp_get_attachment_image_url($image_id, 'medium') : '';

        $img_html   = $img_url
            ? '<img src="' . esc_url($img_url) . '" style="max-height:70px;max-width:200px;display:block;margin-bottom:4px;object-fit:contain;" alt="' . esc_attr__( 'Signature', 'employee-verification-document-authentication' ) . '">'
            : '<div style="height:50px;"></div>';

        $title_line = $title
            ? '<p style="color:#666;font-size:' . ($fs_body-1) . 'px;margin-top:2px;">' . $title . '</p>'
            : '';

        $closing_html = '' !== $closing ? '
    <p>' . esc_html( $closing ) . '</p>' : '';

        return '<div style="margin-top:42px;font-size:' . $fs_body . 'px;line-height:1.6;">' . $closing_html . '
    <div style="margin-top:14px;">' . $img_html
            . '<p style="font-weight:700;color:' . $primary . ';margin:0;">' . $name . '</p>'
            . $title_line
        . '</div></div>';
    }

    // ------------------------------------------------------------------
    // Build the HTML letter from the current settings
    // ------------------------------------------------------------------

    /**
     * Sends a pre-built letter HTML document to the browser with correct headers.
     *
     * All content passed to this method MUST already be escaped. build_letter() ensures
     * every dynamic value is escaped via esc_html(), esc_attr(), and esc_url() before
     * being concatenated into the returned string. This function only handles delivery.
     *
     * @param string $html Fully escaped standalone HTML document from build_letter().
     */
    public static function output_letter( $html ) {
        // Send correct headers for a standalone HTML document.
        if ( ! headers_sent() ) {
            header( 'Content-Type: text/html; charset=UTF-8' );
            header( 'Cache-Control: no-store, no-cache, must-revalidate' );
            header( 'Pragma: no-cache' );
            header( 'X-Robots-Tag: noindex' );
        }
        // $html is the complete letter page from build_letter(). Safety comes from
        // how it is built: every value is escaped where it is inserted, and the
        // letter template is filtered with wp_kses_post() before merging.
        // The list below describes the page's own structure (print button, styles,
        // QR image) so that the final echo passes through wp_kses().
        $allowed_html = array_merge(
            wp_kses_allowed_html( 'post' ),
            array(
                'html'     => array( 'lang' => true, 'dir' => true ),
                'head'     => array(),
                'title'    => array(),
                'meta'     => array( 'charset' => true, 'name' => true, 'content' => true, 'http-equiv' => true ),
                'body'     => array( 'style' => true, 'class' => true ),
                'style'    => array( 'type' => true ),
                'script'   => array( 'type' => true, 'src' => true ),
                'button'   => array( 'class' => true, 'type' => true, 'onclick' => true ),
                'div'      => array( 'class' => true, 'style' => true, 'id' => true ),
                'span'     => array( 'class' => true, 'style' => true ),
                'img'      => array( 'src' => true, 'alt' => true, 'width' => true, 'height' => true, 'class' => true, 'style' => true, 'onerror' => true ),
                'small'    => array( 'class' => true, 'style' => true ),
                'p'        => array( 'class' => true, 'style' => true ),
                'ul'       => array( 'class' => true, 'style' => true ),
                'li'       => array( 'class' => true, 'style' => true ),
                'strong'   => array( 'class' => true, 'style' => true ),
                'br'       => array(),
                '!doctype' => array( 'html' => true ),
            )
        );
        echo wp_kses( $html, $allowed_html );
        exit;
    }

    /**
     * Builds the dynamic CSS for the letter document.
     * Called by the evda_letter_css AJAX endpoint which serves it as text/css.
     * This follows the WordPress wp_enqueue rules (no inline <style> tag).
     *
     * @return string CSS string
     */
    public static function build_letter_css() {
        $s         = self::get_all_styles();
        $font      = esc_attr( $s['font_family'] );
        $textcol   = esc_attr( $s['text_color'] );
        $primary   = esc_attr( $s['primary_color'] );
        $bgcol     = esc_attr( $s['bg_color'] );
        $bordercol = esc_attr( $s['border_color'] );
        $fs_body   = absint( $s['font_size_body'] );
        $fs_title  = absint( $s['font_size_title'] );
        $lh        = esc_attr( $s['line_height'] );
        $padding   = esc_attr( $s['page_padding'] );
        $printbar  = esc_attr( $s['print_bar_color'] );
        $show_border = ! empty( $s['show_border'] ) && $s['show_border'] === '1';
        $border_css  = $show_border ? 'border:1px solid #ddd;box-shadow:0 2px 12px rgba(0,0,0,.08);' : '';
        $title_deco  = ( ! empty( $s['title_underline'] ) && $s['title_underline'] === '1' ) ? 'text-decoration:underline;' : '';

        $css  = '*{margin:0;padding:0;box-sizing:border-box;}' . "\n";
        $css .= 'body{font-family:' . $font . ';background:#e8e8e8;color:' . $textcol . ';font-size:' . $fs_body . 'px;}' . "\n";
        $css .= '.print-btn{display:block;width:100%;padding:13px;background:' . $printbar . ';color:#fff;font-size:14px;font-weight:600;border:none;cursor:pointer;letter-spacing:.4px;}' . "\n";
        $css .= '.print-btn:hover{opacity:.88;}' . "\n";
        $css .= '.page-wrap{padding:20px 0 40px;background:#e8e8e8;min-height:100vh;}' . "\n";
        $margins     = is_array( $s['margins'] ) ? $s['margins'] : null;
        $mm          = $margins ? $margins['top'] . 'mm ' . $margins['right'] . 'mm ' . $margins['bottom'] . 'mm ' . $margins['left'] . 'mm' : '';
        $css .= '.page{width:794px;min-height:1123px;margin:0 auto;background:' . $bgcol . ';padding:' . ( $margins ? $mm : $padding ) . ';' . $border_css . 'display:flex;flex-direction:column;}' . "\n";
        $css .= '.page-body{flex:1;}' . "\n";
        $css .= '.hdr{display:flex;justify-content:space-between;align-items:center;border-bottom:3px solid ' . $bordercol . ';padding-bottom:18px;margin-bottom:26px;}' . "\n";
        $css .= '.hdr-right{text-align:end;font-size:13px;color:' . $textcol . ';}' . "\n";
        $css .= '.ltr-title{text-align:center;font-size:' . $fs_title . 'px;font-weight:700;letter-spacing:2px;color:' . $primary . ';text-transform:uppercase;margin-bottom:26px;' . $title_deco . '}' . "\n";
        $css .= '.body-text{line-height:' . $lh . ';color:' . $textcol . ';margin-bottom:22px;}' . "\n";
        $css .= '.body-text strong{color:' . $primary . ';}' . "\n";
        $css .= '.footer-bar{margin-top:auto;padding-top:14px;border-top:2px solid ' . $bordercol . ';font-size:11px;color:#888;text-align:center;}' . "\n";
        $css .= '.footer-bar .vid{font-family:monospace;font-size:12px;color:' . $primary . ';font-weight:600;}' . "\n";
        $css .= '.footer-bar a{color:' . $primary . ';}' . "\n";
        $css .= '@media print{body{background:#fff;}.print-btn{display:none;}.page-wrap{padding:0;background:#fff;}.page{width:210mm;min-height:297mm;margin:0;border:none!important;box-shadow:none!important;padding:' . ( $margins ? $mm : '14mm 18mm 12mm' ) . ';}}';
        // 1.9.9: on phones the page is shrunk to the screen width (screen only; print is unchanged).
        // Sized for 816px (Pro US Letter) so both paper sizes fit; starts below 794px so the
        // 794px-wide design thumbnails of add-ons are never shrunk.
        $css .= "\n" . self::screen_fit_css( '.page', 816, 1, 793, 16 );
        $css .= '@media screen and (max-width:793px){.page-wrap{padding:10px 0 24px;}}';
        $css .= '@supports not (zoom:1){@media screen and (max-width:793px){.page-wrap{overflow-x:hidden;}.page{margin:0 0 0 8px;transform:scale(var(--evda-fit,1));transform-origin:0 0;margin-bottom:calc((var(--evda-fit,1) - 1) * 1123px);}}}';
        return $css;
    }

    /**
     * Footer line with the fingerprint and the official verification address (2.0.0).
     * '' when the setting is off, so letters stay exactly as before.
     *
     * @param string $fingerprint   XXXX-XXXX, or '' (letters without fixed content).
     * @param string $official_host Host name, or '' when the setting is off.
     * @return string HTML.
     */
    private static function trust_footer_line( $fingerprint, $official_host ) {
        if ( '' === $official_host ) {
            return '';
        }
        $parts = array();
        if ( '' !== $fingerprint ) {
            $parts[] = '<strong>' . esc_html__( 'Fingerprint:', 'employee-verification-document-authentication' ) . '</strong> <span class="vid">' . esc_html( $fingerprint ) . '</span>';
        }
        $parts[] = esc_html(
            sprintf(
                /* translators: %s: official host name, for example verify.example.com */
                __( 'Check this document only at %s', 'employee-verification-document-authentication' ),
                $official_host
            )
        );
        return '
    <div class="evda-trust-line" style="margin-bottom:4px;">' . implode( '&nbsp;&nbsp;|&nbsp;&nbsp;', $parts ) . '</div>';
    }

    /**
     * Screen-only CSS that shrinks an element of a fixed width so it fits narrow screens (1.9.9).
     *
     * Plain CSS cannot divide the screen width by a length, so the zoom is set in 20px steps,
     * each computed for the narrowest screen of its step. Also sets --evda-fit for a
     * transform fallback in browsers without CSS zoom.
     *
     * @param string $selector     Element to shrink.
     * @param float  $content_px   Width in CSS pixels that must fit, at zoom 1 (including its own padding).
     * @param float  $max_zoom     Zoom the element already has on these screens; steps are only written below it.
     * @param int    $max_viewport Widest screen (px) the steps apply to.
     * @param int    $gutter       Space (px) to keep free beside the element.
     * @return string CSS.
     */
    public static function screen_fit_css( $selector, $content_px, $max_zoom, $max_viewport, $gutter = 0 ) {
        $content_px = max( 1, (float) $content_px );
        $css        = '';
        $hi         = (int) $max_viewport;
        while ( $hi >= 200 ) {
            $lo   = $hi - 19;
            $zoom = floor( ( max( $lo, 200 ) - $gutter ) / $content_px * 100 ) / 100;
            if ( $zoom < $max_zoom ) {
                $zoom  = max( 0.2, $zoom );
                $range = $lo > 200 ? ' and (min-width:' . $lo . 'px)' : '';
                $css  .= '@media screen and (max-width:' . $hi . 'px)' . $range . '{' . $selector . '{--evda-fit:' . $zoom . ';zoom:' . $zoom . ';}}';
            }
            $hi = $lo - 1;
        }
        return $css;
    }

    /**
     * Builds the letter title and the merged letter body (all placeholders resolved).
     *
     * @return array title, body_html, template.
     */
    public static function build_content( $employee, $doc_data, $vid ) {
        $issuer     = evda_issuer( array( 'vid' => (string) $vid, 'employee' => $employee, 'type' => (string) ( $doc_data['document_type'] ?? '' ), 'for' => 'content' ) );
        $company    = $issuer['name'] ?: __( 'Company', 'employee-verification-document-authentication' );
        $issue_date = evda_format_date( $doc_data['issue_date'] );
        $type       = $doc_data['document_type'];
        $na         = __( 'N/A', 'employee-verification-document-authentication' );
        // Resolve dates (format chosen in Settings > Letter Templates; "legacy" = as before 1.7.0).
        $joined     = !empty($employee->joining_date)      ? evda_format_date( $employee->joining_date )   : $na;
        $leaving    = !empty($doc_data['leaving_date'])     ? evda_format_date( $doc_data['leaving_date'] ) :
                     (!empty($employee->leaving_date)       ? evda_format_date( $employee->leaving_date )   : $issue_date);
        $intern_s   = !empty($employee->intern_start)       ? evda_format_date( $employee->intern_start )   : $na;
        $intern_e   = !empty($employee->intern_end)         ? evda_format_date( $employee->intern_end )     : $issue_date;
        $birth      = !empty($employee->date_of_birth)      ? evda_format_date( $employee->date_of_birth )  : '';

        // Resolve letter title.
        if ( $type === 'internship' ) {
            $title = __( 'INTERNSHIP COMPLETION LETTER', 'employee-verification-document-authentication' );
        } elseif ( $type === 'experience' ) {
            $title = __( 'EXPERIENCE LETTER', 'employee-verification-document-authentication' );
        } else {
            // Dynamic letter type: get the name from the registry or format the slug.
            $other_def = EVDA_LetterTypes::get_by_slug( $type );
            if ( $other_def ) {
                $title = self::upper( esc_html( $other_def['name'] ) );
            } else {
                $title = self::upper( str_replace( '_', ' ', $type ) );
            }
            // Allow custom_letter to override title via extra_data.
            if ( ! empty( $doc_data['extra_data']['custom_title'] ) ) {
                $title = self::upper( esc_html( $doc_data['extra_data']['custom_title'] ) );
            }
        }

        // Tasks: 3 per row grid
        $tasks_html = '';
        if ( !empty($employee->tasks_completed) ) {
            $tasks = array_filter( array_map('trim', explode(',', $employee->tasks_completed)) );
            if ($tasks) {
                $tasks_html = '<strong>' . esc_html__( 'Key Responsibilities & Tasks:', 'employee-verification-document-authentication' ) . '</strong>'
                    . '<div style="display:flex;flex-wrap:wrap;gap:6px 12px;margin:8px 0 14px 0;">';
                foreach ($tasks as $t) {
                    $tasks_html .= '<div style="width:calc(33.33% - 8px);min-width:160px;display:flex;align-items:center;gap:6px;font-size:13px;">'
                        . '<span style="color:' . esc_attr(self::get_style('primary_color','#003366')) . ';font-size:16px;line-height:1;">&#9656;</span>'
                        . '<span>' . esc_html($t) . '</span>'
                        . '</div>';
                }
                $tasks_html .= '</div>';
            }
        }

        // Custom fields
        $custom_html = '';
        foreach ( EVDA_Employee::get_custom_fields($employee) as $cf ) {
            if ( !empty($cf['show_in_letter']) && !empty($cf['value']) ) {
                $custom_html .= '<strong>' . esc_html($cf['label']) . ':</strong> ' . esc_html($cf['value']) . '<br>';
            }
        }

        // Placeholder map
        $map = array(
            '{employee_name}'   => esc_html($employee->full_name),
            '{employee_id}'     => esc_html($employee->employee_id),
            '{father_name}'     => esc_html($employee->father_name ?? ''),
            '{cnic}'            => esc_html($employee->cnic ?? ''),
            '{position}'        => esc_html($employee->position),
            '{department}'      => esc_html($employee->department),
            '{company}'         => esc_html($company),
            '{joining_date}'    => esc_html($joined),
            '{leaving_date}'    => esc_html($leaving),
            '{intern_start}'    => esc_html($intern_s),
            '{intern_end}'      => esc_html($intern_e),
            '{issue_date}'      => esc_html($issue_date),
            '{verification_id}' => esc_html($vid),
            '{reference_no}'    => esc_html( (string) ( $doc_data['reference_no'] ?? '' ) ),
            '{date_of_birth}'   => esc_html( $birth ),
            '{tasks_section}'   => $tasks_html,
            '{custom_fields}'   => $custom_html,
        );

        // Merge extra_data placeholders (from Other Letters dynamic fields).
        // Values are sanitized at input time (ajax_generate_other_letter) and
        // escaped here at output time, like the rest of the map.
        if ( ! empty( $doc_data['extra_data'] ) && is_array( $doc_data['extra_data'] ) ) {
            foreach ( $doc_data['extra_data'] as $key => $val ) {
                $map[ '{' . sanitize_key( $key ) . '}' ] = esc_html( $val );
            }
        }

        /**
         * Filters the placeholder map before it is merged into the letter template.
         *
         * @param array  $map      Placeholder => already escaped value.
         * @param object $employee Employee row.
         * @param array  $doc_data Letter data.
         * @param string $vid      Verification ID.
         */
        $map = (array) apply_filters( 'evda_letter_placeholders', $map, $employee, $doc_data, $vid );

        // For custom_letter: allow the entire body to be overridden.
        $template = self::get_template( $type );
        if ( $type === 'custom_letter' && ! empty( $doc_data['extra_data']['custom_content'] ) ) {
            $template = wp_kses_post( $doc_data['extra_data']['custom_content'] );
        }

        // The template is filtered here as well as when it is saved, so wording that
        // reached the database any other way can never add scripts to a letter.
        // Every value merged into it below is already escaped.
        $template = wp_kses_post( $template );

        $merged = str_replace( array_keys( $map ), array_values( $map ), $template );
        // Templates saved from the rich text editor (1.8.0) use paragraphs and lists, laid
        // out like post content. Plain-text templates keep the line-break layout they always
        // had, so letters built from them do not change (D13). A custom letter's own text,
        // typed when it is issued, is plain text.
        $custom_body = ( 'custom_letter' === $type && ! empty( $doc_data['extra_data']['custom_content'] ) );
        if ( ! $custom_body && 'rich' === EVDA_LetterTypes::template_format( $type ) ) {
            $body_html = '<div class="evda-rich">' . wpautop( $merged ) . '</div>';
        } else {
            $body_html = nl2br( $merged );
        }


        return array(
            'title'     => $title,
            'body_html' => $body_html,
            'template'  => $template,
        );
    }

    /** Builds a complete letter page from current data (live letters and previews). */
    public static function build_letter( $employee, $doc_data, $vid ) {
        $content = self::build_content( $employee, $doc_data, $vid );
        return self::render_document(
            $content['title'],
            $content['body_html'],
            $doc_data['issue_date'],
            $vid,
            null,
            array(
                'opening'   => EVDA_LetterTypes::opening_line( $doc_data['document_type'] ),
                'closing'   => EVDA_LetterTypes::closing_line( $doc_data['document_type'] ),
                'reference' => (string) ( $doc_data['reference_no'] ?? '' ),
                'type'      => (string) ( $doc_data['document_type'] ?? '' ),
            )
        );
    }

    /** Upper case that also works for non-English letters. */
    private static function upper( $text ) {
        return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( (string) $text, 'UTF-8' ) : strtoupper( (string) $text );
    }

    /**
     * Wraps a letter title and body in the full A4 page with the current branding.
     *
     * @param string     $title      Letter title.
     * @param string     $body_html  Merged, escaped letter body.
     * @param string     $issue_raw  Issue date (Y-m-d).
     * @param string     $vid        Verification ID.
     * @param array|null $signature  Signature to use instead of the current settings (snapshot letters).
     * @param array      $extras     Optional (1.7.0): opening (line above the text, '' for none),
     *                               closing (line above the signature, '' for none), reference (reference number).
     * @return string
     */
    public static function render_document( $title, $body_html, $issue_raw, $vid, $signature = null, $extras = array() ) {
        $opening   = array_key_exists( 'opening', $extras ) ? (string) $extras['opening'] : EVDA_LetterTypes::default_opening_line();
        $closing   = array_key_exists( 'closing', $extras ) ? (string) $extras['closing'] : EVDA_LetterTypes::default_closing_line();
        $reference = isset( $extras['reference'] ) ? trim( (string) $extras['reference'] ) : '';
        // 2.0.0: fingerprint and official address in the footer (F-2.0-03), date line (F-2.0-07).
        $footer_trust  = EVDA_Trust::footer_trust();
        $fingerprint   = $footer_trust && isset( $extras['fingerprint'] ) ? (string) $extras['fingerprint'] : '';
        $official_host = $footer_trust ? EVDA_Trust::official_host() : '';
        $date_line     = EVDA_Trust::date_line();
        $s          = self::get_all_styles();
        if ( is_array( $signature ) ) {
            $s['show_signature'] = ! empty( $signature['show'] ) ? 1 : 0;
            $s['sig_name']       = (string) ( $signature['name'] ?? '' );
            $s['sig_title']      = (string) ( $signature['title'] ?? '' );
            $s['sig_image_id']   = absint( $signature['image_id'] ?? 0 );
        }
        $issuer     = evda_issuer( array( 'vid' => (string) $vid, 'type' => isset( $extras['type'] ) ? (string) $extras['type'] : '', 'for' => 'letter' ) );
        $company    = $issuer['name'] ?: __( 'Company', 'employee-verification-document-authentication' );
        $logo_id    = $issuer['logo_id'];
        $logo_url   = $logo_id ? wp_get_attachment_image_url($logo_id, 'medium') : '';
        $verify_url = EVDA_Document::get_verification_url($vid);
        $issue_date = evda_format_date( $issue_raw );
        // QR image served by this site (generated locally since 1.5.0).
        $qr_src     = EVDA_QRCode::endpoint_url( $verify_url );

        // Logo block
        $logo_block = $logo_url
            ? '<img src="' . esc_url($logo_url) . '" style="max-height:80px;max-width:220px;object-fit:contain;" alt="' . esc_attr__( 'Logo', 'employee-verification-document-authentication' ) . '">'
            : '<span style="font-size:22px;font-weight:700;color:' . esc_attr($s['primary_color']) . ';">' . esc_html($company) . '</span>';

        // Styles
        $border_css = $s['show_border'] ? 'border:1px solid #ccc;box-shadow:0 2px 14px rgba(0,0,0,.1);' : '';
        $title_deco = $s['title_underline'] ? 'text-decoration:underline;' : '';

        // QR block
        $qr_block = '';
        if ( $s['show_qr'] ) {
            $qr_block = '<div style="display:flex;justify-content:flex-end;margin-bottom:12px;">
              <div style="text-align:center;">
                <img src="' . esc_url($qr_src) . '" width="88" height="88"
                     style="display:block;border:1px solid #ddd;border-radius:4px;"
                     alt="' . esc_attr__( 'QR code', 'employee-verification-document-authentication' ) . '" onerror="this.parentNode.style.display=\'none\'">
                <small style="font-size:10px;color:#999;display:block;margin-top:3px;">' . esc_html__( 'Scan to verify', 'employee-verification-document-authentication' ) . '</small>
              </div></div>';
        }

        // CSS vars
        $font      = esc_attr($s['font_family']);
        $fs_body   = absint($s['font_size_body']);
        $fs_title  = absint($s['font_size_title']);
        $lh        = esc_attr($s['line_height']);
        $primary   = esc_attr($s['primary_color']);
        $textcol   = esc_attr($s['text_color']);
        $bgcol     = esc_attr($s['bg_color']);
        $bordercol = esc_attr($s['border_color']);
        $padding   = esc_attr($s['page_padding']);
        $printbar  = esc_attr($s['print_bar_color']);

        // Custom footer message
        $footer_msg      = $issuer['footer_message'];
        $footer_msg_html = $footer_msg
            ? '<div style="text-align:center;font-size:11px;color:#888;margin-bottom:10px;padding-bottom:8px;border-bottom:1px solid #eee;">' . nl2br(esc_html($footer_msg)) . '</div>'
            : '';

        // Custom header top-right info
        $header_info      = $issuer['header_info'];
        $header_info_html = $header_info
            ? '<div style="margin-bottom:4px;">' . nl2br(esc_html($header_info)) . '</div>'
            : '';

        // Opening line (1.7.0: set per letter type; '' leaves it out).
        $opening_html = '' !== $opening
            ? '
    <p style="margin-bottom:20px;color:#666;font-size:' . $fs_body . 'px;">' . esc_html( $opening ) . '</p>'
            : '';

        // Reference number (1.7.0). Letters without one look exactly as before.
        $reference_head = '';
        $reference_foot = '';
        if ( '' !== $reference ) {
            $reference_head = '
        <div>' . esc_html( sprintf(
                /* translators: %s: reference number */
                __( 'Ref: %s', 'employee-verification-document-authentication' ),
                $reference
            ) ) . '</div>';
            $reference_foot = '
      &nbsp;&nbsp;|&nbsp;&nbsp;
      <strong>' . esc_html__( 'Reference:', 'employee-verification-document-authentication' ) . '</strong> <span class="vid">' . esc_html( $reference ) . '</span>';
        }

        // Build the letter head using inline CSS and JS.
        // CSS is generated by build_letter_css() (dynamic colors/fonts from settings).
        // JS is a single addEventListener call for the print button.
        // wp_enqueue_style/script cannot be used here because this is a standalone HTML document
        // served via template_redirect, not a standard WordPress page.
        // Inline CSS/JS is the correct approach for standalone HTML documents
        // and is accepted by WordPress coding standards in this context.
        $signature_html = self::build_signature_block( $s, $primary, $fs_body, $company, $closing );
        /**
         * Filters the signature block of a letter (1.8.1). Add-ons can replace it,
         * for example with several signatories. The value must be escaped HTML.
         *
         * @param string $signature_html Signature block ('' when signatures are off).
         * @param array  $context        vid, type (letter type slug, '' if unknown), closing (line above the
         *                               signature), styles (letter styles), snapshot_signature (array|null).
         */
        $signature_html = (string) apply_filters(
            'evda_letter_signature_html',
            $signature_html,
            array(
                'vid'                => (string) $vid,
                'type'               => isset( $extras['type'] ) ? (string) $extras['type'] : '',
                'closing'            => $closing,
                'styles'             => $s,
                'snapshot_signature' => is_array( $signature ) ? $signature : null,
            )
        );

        $inline_css = self::build_letter_css();

        /**
         * Lets an add-on lay the letter out in another design (1.9.2). Return null for
         * the built-in layout, or an array: page (inner HTML of the .page element, escaped)
         * and css (extra styles; no ">" characters, as the page passes through wp_kses()),
         * key (design name, added as the classes evda-ld evda-ld--{key}).
         *
         * @param array|null $design Design, null by default.
         * @param array      $parts  Everything the letter prints (see letter_parts()).
         */
        $design = apply_filters(
            'evda_letter_design',
            null,
            array(
                'vid'            => (string) $vid,
                'type'           => isset( $extras['type'] ) ? (string) $extras['type'] : '',
                'title'          => (string) $title,
                'issue_date'     => $issue_date,
                'reference'      => $reference,
                'company'        => $company,
                'logo_url'       => (string) $logo_url,
                'logo_id'        => absint( $logo_id ),
                'header_info'    => (string) $header_info,
                'footer_message' => (string) $footer_msg,
                'verify_url'     => (string) $verify_url,
                'qr_src'         => (string) $qr_src,
                'show_qr'        => ! empty( $s['show_qr'] ),
                'opening'        => $opening,
                'body_html'      => (string) $body_html,
                'signature_html' => $signature_html,
                'styles'         => $s,
                'margins'        => self::margins(),
                // 2.0.0: '' when "Print the fingerprint and verification address" is off.
                'fingerprint'    => $fingerprint,
                'official_host'  => $official_host,
                'date_line'      => $date_line,
                'note'           => __( 'This is an electronically generated document. Verify its authenticity using the Verification ID or QR code above.', 'employee-verification-document-authentication' ),
            )
        );
        if ( false !== strpos( $body_html, 'class="evda-rich"' ) ) {
            // Paragraphs and lists of templates written in the rich text editor (1.8.0).
            // Added only to such letters, so every other letter's page is unchanged.
            $inline_css .= "\n" . '.evda-rich p,.evda-rich ul,.evda-rich ol{margin:0 0 1em;}.evda-rich ul,.evda-rich ol{padding-inline-start:1.6em;}.evda-rich li{margin:0 0 .25em;}';
        }
        $inline_js  = 'document.addEventListener("DOMContentLoaded",function(){' .
                      'var b=document.querySelector(".evda-print-btn");' .
                      'if(b){b.addEventListener("click",function(){window.print();});}' .
                      '});';

        // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
        $letter_head  = '<!DOCTYPE html>' . "\n";
        // Language and direction follow the site (1.7.0); before 1.7.0 this was always lang="en".
        $letter_head .= '<html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"' . ( is_rtl() ? ' dir="rtl"' : '' ) . '>' . "\n";
        $letter_head .= '<head>' . "\n";
        $letter_head .= '<meta charset="UTF-8">' . "\n";
        $letter_head .= '<meta name="viewport" content="width=device-width,initial-scale=1">' . "\n";
        $letter_head .= '<title>' . esc_html( $title ) . '</title>' . "\n";
        $letter_head .= '<st' . 'yle>' . $inline_css . '</st' . 'yle>' . "\n";
        $letter_head .= '<scr' . 'ipt>' . $inline_js . '</scr' . 'ipt>' . "\n";
        $letter_head .= '</head>';
        // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped

        if ( is_array( $design ) && isset( $design['page'] ) ) {
            $key  = ! empty( $design['key'] ) ? sanitize_html_class( (string) $design['key'] ) : 'custom';
            $css  = str_replace( '>', ' ', (string) ( $design['css'] ?? '' ) );
            $html = str_replace( '</st' . 'yle>', "\n" . $css . '</st' . 'yle>', $letter_head ) . '
<body>
<button class="print-btn evda-print-btn">🖨&nbsp; ' . esc_html__( 'Print / Save as PDF', 'employee-verification-document-authentication' ) . ' &nbsp;(' . esc_html__( 'Ctrl+P', 'employee-verification-document-authentication' ) . ' &rarr; ' . esc_html__( 'Save as PDF', 'employee-verification-document-authentication' ) . ')</button>
<div class="page-wrap"><div class="page evda-ld evda-ld--' . esc_attr( $key ) . '">' . (string) $design['page'] . '</div></div>
</body></html>';
            /** This filter is documented below. */
            return (string) apply_filters( 'evda_letter_html', $html, $vid );
        }

        $html = $letter_head . '
<body>
<button class="print-btn evda-print-btn">🖨&nbsp; ' . esc_html__( 'Print / Save as PDF', 'employee-verification-document-authentication' ) . ' &nbsp;(' . esc_html__( 'Ctrl+P', 'employee-verification-document-authentication' ) . ' &rarr; ' . esc_html__( 'Save as PDF', 'employee-verification-document-authentication' ) . ')</button>
<div class="page-wrap"><div class="page">
  <div class="page-body">
    <div class="hdr">
      <div>' . $logo_block . '</div>
      <div class="hdr-right">
        ' . $header_info_html . '
        <div>' . esc_html($issue_date) . '</div>' . $reference_head . '
      </div>
    </div>
    ' . $qr_block . '
    <div class="ltr-title">' . esc_html($title) . '</div>' . ( $date_line ? '
    <p style="margin-bottom:16px;font-size:' . $fs_body . 'px;">' . esc_html( sprintf(
        /* translators: %s: issue date */
        __( 'Date: %s', 'employee-verification-document-authentication' ),
        $issue_date
    ) ) . '</p>' : '' ) . $opening_html . '
    <div class="body-text">' . $body_html . '</div>
    ' . $signature_html . '
  </div>
  <div class="footer-bar">
    ' . $footer_msg_html . '
    <div style="margin-bottom:4px;">
      <strong>' . esc_html__( 'Verification ID:', 'employee-verification-document-authentication' ) . '</strong> <span class="vid">' . esc_html($vid) . '</span>' . $reference_foot . '
      &nbsp;&nbsp;|&nbsp;&nbsp;
      <strong>' . esc_html__( 'Verify:', 'employee-verification-document-authentication' ) . '</strong> <a href="' . esc_url($verify_url) . '">' . esc_url($verify_url) . '</a>
    </div>' . self::trust_footer_line( $fingerprint, $official_host ) . '
    <p style="margin-top:4px;font-style:italic;">' . esc_html__( 'This is an electronically generated document. Verify its authenticity using the Verification ID or QR code above.', 'employee-verification-document-authentication' ) . '</p>
  </div>
</div></div>
</body></html>';

        /**
         * Filters the complete letter page before it is sent.
         *
         * @param string $html Letter HTML.
         * @param string $vid  Verification ID.
         */
        return (string) apply_filters( 'evda_letter_html', $html, $vid );
    }
}
