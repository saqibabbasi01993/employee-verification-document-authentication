<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Employee ID cards (1.9.0).
 *
 * An ID card is an ordinary document of the type "evda_id_card" in the documents
 * table, so it gets everything a letter has: a random verification ID, the same QR
 * code and verification page, status (valid, expired, revoked, replaced), expiry,
 * reissue for a lost card, email to the employee, the activity log, backups and the
 * add-on hooks. Nothing in the database changes.
 *
 * The card is a standard CR80 card (54 × 85.6 mm, portrait), printed from the
 * browser: both sides on an A4 or US Letter sheet to cut out, or one side per page
 * for a card printer. The Pro add-on adds a PDF of the card.
 *
 * Content fixed at issue (snapshot, like letters): name, Employee ID, position,
 * photo, the details printed on the card and the terms text. Branding (logo,
 * colours, return address) follows the current settings, like letters.
 */
class EVDA_ID_Card {

    /** Document type slug. Not a letter type: it never appears in the letter type registry. */
    const TYPE = 'evda_id_card';

    /** Card size in millimetres (ISO/IEC 7810 ID-1, the size of a bank card). */
    const WIDTH_MM  = 53.98;
    const HEIGHT_MM = 85.6;

    /** Snapshot format of a card. */
    const SNAPSHOT_VERSION = 1;

    public static function register_hooks() {
        add_action( 'wp_ajax_evda_preview_id_card', array( __CLASS__, 'ajax_preview' ) );
    }

    // =========================================================================
    // Basics
    // =========================================================================

    /** True for an ID card document row, or the ID card type slug. */
    public static function is_card( $doc_or_type ) {
        $type = is_object( $doc_or_type ) ? (string) ( $doc_or_type->document_type ?? '' ) : (string) $doc_or_type;
        return self::TYPE === $type;
    }

    public static function label() {
        return __( 'Employee ID Card', 'employee-verification-document-authentication' );
    }

    // =========================================================================
    // Settings (Settings > ID Cards). Every option is new in 1.9.0.
    // =========================================================================

    /** Option => array( default, sanitize callback ) for the ID Cards settings tab. */
    public static function option_definitions() {
        return array(
            'evda_id_card_title'           => array( '', 'sanitize_text_field' ),
            'evda_id_card_color'           => array( '', array( __CLASS__, 'sanitize_color' ) ),
            'evda_id_card_accent'          => array( '', array( __CLASS__, 'sanitize_color' ) ),
            'evda_id_card_front_fields'    => array( array( 'department', 'joining_date' ), array( __CLASS__, 'sanitize_fields' ) ),
            'evda_id_card_back_fields'     => array( array(), array( __CLASS__, 'sanitize_fields' ) ),
            'evda_id_card_terms'           => array( '', array( __CLASS__, 'sanitize_textarea' ) ),
            'evda_id_card_address'         => array( '', array( __CLASS__, 'sanitize_textarea' ) ),
            'evda_id_card_signature'       => array( 1, array( __CLASS__, 'sanitize_flag' ) ),
            'evda_id_card_verify_photo'    => array( 1, array( __CLASS__, 'sanitize_flag' ) ),
            'evda_id_card_validity_days'   => array( 365, array( __CLASS__, 'sanitize_days' ) ),
            'evda_reference_pattern_' . self::TYPE => array( '', null ), // Uses EVDA_Settings::sanitize_reference_pattern.
            'evda_email_subject_' . self::TYPE     => array( '', 'sanitize_text_field' ),
            'evda_email_body_' . self::TYPE        => array( '', null ), // Uses EVDA_Settings::sanitize_html.
        );
    }

    public static function setting( $option ) {
        $defs    = self::option_definitions();
        $default = isset( $defs[ $option ] ) ? $defs[ $option ][0] : '';
        return get_option( $option, $default );
    }

    public static function sanitize_color( $value ) {
        $color = sanitize_hex_color( (string) $value );
        return $color ? $color : '';
    }

    public static function sanitize_flag( $value ) {
        return empty( $value ) ? 0 : 1;
    }

    public static function sanitize_days( $value ) {
        return min( 36500, absint( $value ) );
    }

    public static function sanitize_textarea( $value ) {
        return sanitize_textarea_field( str_replace( array( "\r\n", "\r" ), "\n", (string) $value ) );
    }

    public static function sanitize_fields( $value ) {
        return array_values( array_intersect( array_keys( self::field_choices() ), array_map( 'sanitize_key', (array) $value ) ) );
    }

    /** Heading printed on the card. */
    public static function title() {
        $title = trim( (string) get_option( 'evda_id_card_title', '' ) );
        return '' !== $title ? $title : __( 'Employee Identity Card', 'employee-verification-document-authentication' );
    }

    /** Main colour of the card (falls back to the letter colour). */
    public static function color() {
        $color = self::sanitize_color( get_option( 'evda_id_card_color', '' ) );
        if ( '' === $color ) {
            $color = self::sanitize_color( EVDA_PDF::get_style( 'primary_color', '#003366' ) );
        }
        return '' !== $color ? $color : '#003366';
    }

    /** Accent colour (thin stripes). */
    public static function accent() {
        $color = self::sanitize_color( get_option( 'evda_id_card_accent', '' ) );
        return '' !== $color ? $color : '#c9a227';
    }

    public static function default_terms() {
        // 2.2.0: students, members and so on are not "staff" with an "employment".
        if ( ! in_array( EVDA_People::setting()['preset'], array( 'employees', 'staff' ), true ) ) {
            /* translators: {company} stays as it is; it is replaced by the organisation name. */
            return __( 'This card is the property of {company}. It must be shown on request and returned when it is no longer valid. If found, please return it to the address below.', 'employee-verification-document-authentication' );
        }
        /* translators: {company} stays as it is; it is replaced by the organisation name. */
        return __( 'This card is the property of {company}. It identifies the holder as a member of staff and must be shown on request and returned when employment ends. If found, please return it to the address below.', 'employee-verification-document-authentication' );
    }

    /** Default validity of a new card in days (0 = no expiry). */
    public static function validity_days() {
        return absint( get_option( 'evda_id_card_validity_days', 365 ) );
    }

    /**
     * Details that can be printed on the card: key => label.
     * Custom employee fields (Settings > Custom Fields) are offered as cf_{key}.
     */
    public static function field_choices() {
        $choices = array(
            'department'    => __( 'Department', 'employee-verification-document-authentication' ),
            'joining_date'  => __( 'Joining date', 'employee-verification-document-authentication' ),
            'date_of_birth' => __( 'Date of birth', 'employee-verification-document-authentication' ),
            'national_id'   => evda_national_id_label(),
            'father_name'   => __( 'Father\'s name', 'employee-verification-document-authentication' ),
            'email'         => __( 'Email', 'employee-verification-document-authentication' ),
        );
        foreach ( (array) get_option( 'evda_custom_field_defs', array() ) as $def ) {
            $key = sanitize_key( $def['key'] ?? '' );
            if ( '' !== $key ) {
                $choices[ 'cf_' . $key ] = (string) ( $def['label'] ?? $key );
            }
        }
        return $choices;
    }

    // =========================================================================
    // Card content
    // =========================================================================

    /**
     * Value of one card detail for an employee ('' when empty).
     *
     * @param object $employee Employee row.
     * @param string $key      Key from field_choices().
     * @return string
     */
    private static function field_value( $employee, $key ) {
        switch ( $key ) {
            case 'department':
                return (string) ( $employee->department ?? '' );
            case 'joining_date':
                return ! empty( $employee->joining_date ) ? evda_format_date( $employee->joining_date ) : '';
            case 'date_of_birth':
                return ! empty( $employee->date_of_birth ) ? evda_format_date( $employee->date_of_birth ) : '';
            case 'national_id':
                return (string) ( $employee->cnic ?? '' );
            case 'father_name':
                return (string) ( $employee->father_name ?? '' );
            case 'email':
                return (string) ( $employee->email ?? '' );
        }
        if ( 0 === strpos( $key, 'cf_' ) ) {
            $cf_key = substr( $key, 3 );
            foreach ( EVDA_Employee::get_custom_fields( $employee ) as $cf ) {
                if ( isset( $cf['key'] ) && $cf['key'] === $cf_key ) {
                    return (string) ( $cf['value'] ?? '' );
                }
            }
        }
        return '';
    }

    /**
     * The content of a card for an employee, from the current settings. Stored in the
     * snapshot when the card is issued, so the card never changes afterwards.
     *
     * @param object $employee Employee row.
     * @param string $vid      Verification ID.
     * @param string $type     Document type (for the issuer lookup).
     * @return array
     */
    public static function build_card( $employee, $vid, $type = self::TYPE ) {
        $choices = self::field_choices();
        $rows    = array( 'front' => array(), 'back' => array() );
        foreach ( array( 'front', 'back' ) as $side ) {
            $keys = (array) self::setting( 'evda_id_card_' . $side . '_fields' );
            foreach ( self::sanitize_fields( $keys ) as $key ) {
                $value = trim( self::field_value( $employee, $key ) );
                if ( '' !== $value ) {
                    $rows[ $side ][] = array( $choices[ $key ], $value );
                }
            }
        }

        $issuer  = evda_issuer( array( 'vid' => (string) $vid, 'employee' => $employee, 'type' => (string) $type, 'for' => 'content' ) );
        $company = '' !== (string) $issuer['name'] ? (string) $issuer['name'] : __( 'Company', 'employee-verification-document-authentication' );
        $terms   = trim( (string) get_option( 'evda_id_card_terms', '' ) );
        $terms   = '' !== $terms ? $terms : self::default_terms();
        $styles  = EVDA_PDF::get_all_styles();

        $card = array(
            'title'       => self::title(),
            'name'        => (string) $employee->full_name,
            'employee_id' => (string) $employee->employee_id,
            'position'    => (string) ( $employee->position ?? '' ),
            'photo_url'   => (string) ( $employee->photo_url ?? '' ),
            'front'       => $rows['front'],
            'back'        => $rows['back'],
            'terms'       => str_replace( '{company}', $company, $terms ),
            'signature'   => array(
                'show'     => ( self::setting( 'evda_id_card_signature' ) && ! empty( $styles['show_signature'] ) ) ? 1 : 0,
                'name'     => (string) $styles['sig_name'],
                'title'    => (string) $styles['sig_title'],
                'image_id' => absint( $styles['sig_image_id'] ),
            ),
        );

        /**
         * Filters the content of a new ID card before it is stored (1.9.0).
         *
         * @param array  $card     title, name, employee_id, position, photo_url, front and back
         *                         (lists of [label, value]), terms, signature.
         * @param object $employee Employee row.
         * @param string $vid      Verification ID.
         */
        return (array) apply_filters( 'evda_id_card_content', $card, $employee, $vid );
    }

    /**
     * Snapshot columns for a new card (called by EVDA_Snapshot::build()).
     * "title" and "body_html" are there too, so every place that reads letter
     * snapshots (document details, add-ons) still works.
     *
     * @return array Column => value.
     */
    public static function snapshot_columns( $employee, $doc_data, $vid ) {
        $card = self::build_card( $employee, $vid, (string) ( $doc_data['document_type'] ?? self::TYPE ) );

        $employee_copy = array();
        foreach ( EVDA_Snapshot::EMPLOYEE_FIELDS as $field ) {
            $employee_copy[ $field ] = isset( $employee->$field ) ? (string) $employee->$field : '';
        }

        $data = array(
            'v'          => EVDA_Snapshot::VERSION,
            'kind'       => 'id_card',
            'card_v'     => self::SNAPSHOT_VERSION,
            'title'      => $card['title'],
            'body_html'  => self::summary_html( $card ),
            'issue_date' => (string) $doc_data['issue_date'],
            'employee'   => $employee_copy,
            'card'       => $card,
            'signature'  => $card['signature'],
            'created_at' => current_time( 'mysql' ),
        );
        $json = wp_json_encode( $data );

        return array(
            'render_mode'      => 'snapshot',
            'content_snapshot' => $json,
            'snapshot_hash'    => hash( 'sha256', $json ),
            'snapshot_version' => EVDA_Snapshot::VERSION,
        );
    }

    /** Plain summary of a card's content (for places that show a letter body). */
    public static function summary_html( $card ) {
        $rows = array_merge(
            array(
                array( __( 'Name', 'employee-verification-document-authentication' ), $card['name'] ),
                array( __( 'Employee ID', 'employee-verification-document-authentication' ), $card['employee_id'] ),
                array( __( 'Position', 'employee-verification-document-authentication' ), $card['position'] ),
            ),
            (array) $card['front'],
            (array) $card['back']
        );
        $html = '';
        foreach ( $rows as $row ) {
            if ( '' !== (string) $row[1] ) {
                $html .= '<strong>' . esc_html( $row[0] ) . ':</strong> ' . esc_html( $row[1] ) . '<br>';
            }
        }
        return $html;
    }

    /**
     * Card content of a document: the content fixed at issue, or (for a card whose
     * content was unfrozen) the current employee data.
     *
     * @param object $doc Document row.
     * @return array|null Card data, or null when nothing can be shown.
     */
    public static function card_for_document( $doc ) {
        $snapshot = EVDA_Snapshot::read( $doc );
        if ( $snapshot && isset( $snapshot['card'] ) && is_array( $snapshot['card'] ) ) {
            $card = $snapshot['card'];
            if ( ! get_option( 'evda_apply_current_signature', 1 ) ) {
                $card['signature_fixed'] = 1;
            }
            return $card;
        }
        $employee = EVDA_Employee::get_by_employee_id( $doc->employee_id );
        return $employee ? self::build_card( $employee, (string) $doc->verification_id, (string) $doc->document_type ) : null;
    }

    /**
     * The signature printed on a card: the one fixed at issue when "Apply current
     * signature to issued letters" is off, otherwise the current one.
     */
    public static function signature_for( $card ) {
        $show = ! empty( $card['signature']['show'] );
        if ( ! empty( $card['signature_fixed'] ) ) {
            return array(
                'show'     => $show,
                'name'     => (string) ( $card['signature']['name'] ?? '' ),
                'title'    => (string) ( $card['signature']['title'] ?? '' ),
                'image_id' => absint( $card['signature']['image_id'] ?? 0 ),
            );
        }
        $styles = EVDA_PDF::get_all_styles();
        return array(
            'show'     => $show && ! empty( $styles['show_signature'] ),
            'name'     => (string) $styles['sig_name'],
            'title'    => (string) $styles['sig_title'],
            'image_id' => absint( $styles['sig_image_id'] ),
        );
    }

    /** Return address printed on the back: the ID card setting, or the letter header details. */
    public static function return_address( $issuer ) {
        $address = trim( (string) get_option( 'evda_id_card_address', '' ) );
        return '' !== $address ? $address : trim( (string) $issuer['header_info'] );
    }

    /** Initials for a card without a photo. */
    public static function initials( $name ) {
        $words = preg_split( '/\s+/u', trim( (string) $name ) );
        $out   = '';
        foreach ( array_slice( array_values( array_filter( (array) $words ) ), 0, 2 ) as $word ) {
            $out .= function_exists( 'mb_substr' ) ? mb_substr( $word, 0, 1, 'UTF-8' ) : substr( $word, 0, 1 );
        }
        $out = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $out, 'UTF-8' ) : strtoupper( $out );
        return '' !== $out ? $out : '?';
    }

    /** CSS class that makes long names smaller so they fit on the card. */
    public static function name_size_class( $name ) {
        $len = function_exists( 'mb_strlen' ) ? mb_strlen( (string) $name, 'UTF-8' ) : strlen( (string) $name );
        if ( $len > 34 ) {
            return ' idc-name--xs';
        }
        if ( $len > 22 ) {
            return ' idc-name--sm';
        }
        return '';
    }

    /**
     * Photo shown on the verification page of a valid card, so the person checking
     * can compare it with the card holder. '' when switched off or not a card.
     *
     * @param object $doc    Document row.
     * @param string $status Effective status.
     * @return string URL.
     */
    public static function verification_photo( $doc, $status ) {
        if ( ! $doc || ! self::is_card( $doc ) || 'valid' !== $status || ! self::setting( 'evda_id_card_verify_photo' ) ) {
            return '';
        }
        $card = self::card_for_document( $doc );
        return $card ? (string) ( $card['photo_url'] ?? '' ) : '';
    }

    // =========================================================================
    // Card page (browser printing)
    // =========================================================================

    /**
     * Full card page for a stored document.
     *
     * @param object $doc Document row.
     * @return string|null HTML, or null when the card has no content and no employee.
     */
    public static function render_for_document( $doc ) {
        $card = self::card_for_document( $doc );
        if ( ! $card ) {
            return null;
        }
        return self::render_page( $card, $doc );
    }

    /**
     * Builds the card page: both sides, a print bar and the print layouts.
     *
     * @param array  $card Card content.
     * @param object $doc  Document row (verification_id, issue_date, expires_at, reference_no, document_type),
     *                     or an object with the same fields for a preview.
     * @param array  $args Optional: preview (bool) adds "SPECIMEN" and leaves out the QR target.
     * @return string
     */
    public static function render_page( $card, $doc, $args = array() ) {
        $preview = ! empty( $args['preview'] );
        $vid     = (string) $doc->verification_id;
        $status  = $preview ? 'valid' : EVDA_Document::effective_status( $doc );

        /**
         * Lets an add-on draw the card in another design (1.9.1). Return null for the
         * built-in design, or an array: front, back (inner HTML of each side, escaped),
         * css (card styles), width and height (card size in mm, default 53.98 × 85.6),
         * key (design name, added as the class idc-design--{key}).
         *
         * @param array|null $design Design, null by default.
         * @param array      $card   Card content.
         * @param object     $doc    Document row or preview object.
         * @param array      $args   preview (bool).
         */
        $design   = apply_filters( 'evda_id_card_design', null, $card, $doc, $args );
        $card_css = null;
        $w        = self::WIDTH_MM;
        $h        = self::HEIGHT_MM;
        $design_class = '';
        if ( is_array( $design ) && isset( $design['front'], $design['back'] ) ) {
            $parts        = array( 'front' => (string) $design['front'], 'back' => (string) $design['back'] );
            $card_css     = (string) ( $design['css'] ?? '' );
            $w            = ! empty( $design['width'] ) ? (float) $design['width'] : $w;
            $h            = ! empty( $design['height'] ) ? (float) $design['height'] : $h;
            $design_class = ! empty( $design['key'] ) ? ' idc-design--' . sanitize_html_class( (string) $design['key'] ) : '';
        } else {
            $parts = self::parts( $card, $doc, $preview );
        }

        $font    = esc_attr( (string) EVDA_PDF::get_style( 'font_family', 'Segoe UI, Arial, sans-serif' ) );
        $primary = esc_attr( self::color() );
        $accent  = esc_attr( self::accent() );
        $printbar = esc_attr( (string) EVDA_PDF::get_style( 'print_bar_color', '#1a1a1a' ) );

        $css = self::page_css( $font, $primary, $accent, $printbar, $w, $h, $card_css );

        $banner = '';
        if ( 'valid' !== $status ) {
            /* translators: %s: document status, e.g. "Revoked" */
            $text   = sprintf( __( '%s: this ID card is no longer valid. Only staff can see this copy.', 'employee-verification-document-authentication' ), EVDA_Document::status_label( $status ) );
            $banner = '<div class="idc-staff-banner">' . esc_html( $text ) . '</div>';
        }
        $void = 'valid' !== $status
            ? '<div class="idc-void" aria-hidden="true">' . esc_html( function_exists( 'mb_strtoupper' ) ? mb_strtoupper( EVDA_Document::status_label( $status ), 'UTF-8' ) : strtoupper( EVDA_Document::status_label( $status ) ) ) . '</div>'
            : '';
        $specimen = $preview ? '<div class="idc-void idc-void--specimen" aria-hidden="true">' . esc_html__( 'SPECIMEN', 'employee-verification-document-authentication' ) . '</div>' : '';

        $layouts = array(
            'a4'     => __( 'A4 sheet (cut out)', 'employee-verification-document-authentication' ),
            'letter' => __( 'US Letter sheet (cut out)', 'employee-verification-document-authentication' ),
            'card'   => __( 'Card printer (CR80, one side per page)', 'employee-verification-document-authentication' ),
        );
        $options = '';
        foreach ( $layouts as $key => $label ) {
            $options .= '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>';
        }

        $page_rules = array(
            'a4'     => '@page{size:A4 portrait;margin:12mm;}',
            'letter' => '@page{size:letter portrait;margin:12mm;}',
            'card'   => '@page{size:' . $w . 'mm ' . $h . 'mm;margin:0;}',
        );
        $js = 'document.addEventListener("DOMContentLoaded",function(){'
            . 'var r=' . wp_json_encode( $page_rules ) . ';'
            . 'var s=document.getElementById("idc-page-rule"),sel=document.getElementById("idc-layout"),b=document.querySelector(".evda-print-btn");'
            . 'function set(v){if(!r[v]){v="a4";}s.textContent=r[v];document.body.setAttribute("data-layout",v);try{localStorage.setItem("evdaIdcLayout",v);}catch(e){}}'
            . 'var saved="a4";try{saved=localStorage.getItem("evdaIdcLayout")||"a4";}catch(e){}'
            . 'var q=(location.search.match(/[?&]evda_layout=(a4|letter|card)/)||[])[1];if(q){saved=q;}'
            . 'if(sel){sel.value=r[saved]?saved:"a4";set(sel.value);sel.addEventListener("change",function(){set(sel.value);});}'
            . 'if(b){b.addEventListener("click",function(){window.print();});}'
            . '});';

        $title = $card['title'] . ' - ' . $card['name'];

        // Thumbnail (1.9.1): only the front, no toolbar; used by the Pro design picker.
        $thumb = ! empty( $args['thumb'] );
        if ( $thumb ) {
            $css .= 'html,body{background:transparent!important;overflow:hidden;}@media screen{.idc-sheet{zoom:1!important;}}.idc-sheet{padding:1.5mm!important;justify-content:flex-start;}.idc-card{box-shadow:0 .3mm 1.2mm rgba(0,0,0,.25);}';
        }

        // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
        $html  = '<!DOCTYPE html>' . "\n";
        $html .= '<html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"' . ( is_rtl() ? ' dir="rtl"' : '' ) . '>' . "\n";
        $html .= '<head>' . "\n" . '<meta charset="UTF-8">' . "\n";
        $html .= '<meta name="viewport" content="width=device-width,initial-scale=1">' . "\n";
        $html .= '<meta name="robots" content="noindex,nofollow">' . "\n";
        $html .= '<title>' . esc_html( $title ) . '</title>' . "\n";
        $html .= '<st' . 'yle>' . $css . '</st' . 'yle>' . "\n";
        $html .= '<st' . 'yle id="idc-page-rule">' . $page_rules['a4'] . '</st' . 'yle>' . "\n";
        $html .= '<scr' . 'ipt>' . $js . '</scr' . 'ipt>' . "\n";
        $html .= '</head>' . "\n";
        // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
        $html .= '<body data-layout="a4">' . "\n";
        if ( $thumb ) {
            $html .= '<div class="idc-sheet"><div class="idc-card idc-front' . $design_class . '">' . $parts['front'] . $void . $specimen . '</div></div></body></html>';
            /** This filter is documented below. */
            return (string) apply_filters( 'evda_id_card_html', $html, $vid, $doc );
        }
        $html .= '<button class="print-btn evda-print-btn">🖨&nbsp; ' . esc_html__( 'Print ID card', 'employee-verification-document-authentication' ) . ' &nbsp;(' . esc_html__( 'Ctrl+P', 'employee-verification-document-authentication' ) . ')</button>' . "\n";
        $html .= '<div class="idc-toolbar"><label for="idc-layout">' . esc_html__( 'Print layout:', 'employee-verification-document-authentication' ) . '</label> <select id="idc-layout">' . $options . '</select>'
            /**
             * Extra controls in the card page toolbar (1.9.1), for example a design
             * switch. Must be escaped HTML.
             *
             * @param string $html Extra HTML, '' by default.
             * @param object $doc  Document row or preview object.
             * @param array  $args preview (bool).
             */
            . (string) apply_filters( 'evda_id_card_toolbar', '', $doc, $args )
            . '<span class="idc-hint">' . esc_html__( 'Print at 100% (actual size) with background graphics on. On a sheet, cut along the dotted lines and glue or laminate the two sides back to back.', 'employee-verification-document-authentication' ) . '</span></div>' . "\n";
        $html .= $banner;
        $html .= '<div class="idc-sheet">' . "\n";
        $html .= '<div class="idc-card idc-front' . $design_class . '">' . $parts['front'] . $void . $specimen . '</div>' . "\n";
        $html .= '<div class="idc-card idc-back' . $design_class . '">' . $parts['back'] . $void . $specimen . '</div>' . "\n";
        $html .= '</div>' . "\n";
        $html .= '</body></html>';

        /**
         * Filters the complete ID card page before it is sent (1.9.0). Letters use
         * "evda_letter_html"; ID cards use this filter instead.
         *
         * @param string $html Card page HTML.
         * @param string $vid  Verification ID.
         * @param object $doc  Document row.
         */
        return (string) apply_filters( 'evda_id_card_html', $html, $vid, $doc );
    }

    /**
     * Inner HTML of both sides. Every value is escaped here.
     *
     * @return array front, back.
     */
    /**
     * Everything a card design prints, worked out once (1.9.1). Used by the default
     * design below and by add-on designs (the Pro add-on's card designs and PDFs).
     * Values are plain text (not escaped).
     *
     * @param array  $card    Card content.
     * @param object $doc     Document row, or a preview object with the same fields.
     * @param bool   $preview True for the sample card.
     * @return array vid, company, issuer, logo_id, logo_url, verify_url, qr_uri, reference, expires,
     *               issued, front_rows, back_rows (lists of [label, value]), address, signature
     *               (show, name, title, image_id, image_url), fingerprint (2.0.0, '' when not printed).
     */
    public static function context( $card, $doc, $preview = false ) {
        $vid      = (string) $doc->verification_id;
        $issuer   = evda_issuer( array( 'vid' => $preview ? '' : $vid, 'type' => self::TYPE, 'for' => 'letter' ) );
        $logo_id  = absint( $issuer['logo_id'] );
        $logo_url = $logo_id ? wp_get_attachment_image_url( $logo_id, 'medium' ) : '';
        if ( $logo_id && ! $logo_url ) {
            $logo_url = wp_get_attachment_url( $logo_id );
        }
        $verify_url = $preview ? home_url( '/' ) : EVDA_Document::get_verification_url( $vid );
        $reference  = trim( (string) ( $doc->reference_no ?? '' ) );
        $expires    = ! empty( $doc->expires_at ) ? evda_format_date( $doc->expires_at ) : '';
        $issued     = evda_format_date( $doc->issue_date );

        $front_rows = array_merge(
            array( array( __( 'ID No.', 'employee-verification-document-authentication' ), $card['employee_id'] ) ),
            (array) $card['front']
        );
        if ( '' !== $expires ) {
            $front_rows[] = array( __( 'Valid until', 'employee-verification-document-authentication' ), $expires );
        }
        $back_rows   = (array) $card['back'];
        $back_rows[] = array( __( 'Issued', 'employee-verification-document-authentication' ), $issued );
        if ( '' !== $reference ) {
            $back_rows[] = array( __( 'Reference', 'employee-verification-document-authentication' ), $reference );
        }
        // 2.0.0: fingerprint of the fixed card content, when "Print the fingerprint" is on (F-2.0-03).
        $fingerprint = ( ! $preview && EVDA_Trust::footer_trust() ) ? EVDA_Trust::fingerprint( $doc ) : '';
        if ( '' !== $fingerprint ) {
            $back_rows[] = array( __( 'Fingerprint', 'employee-verification-document-authentication' ), $fingerprint );
        }

        $sig              = self::signature_for( $card );
        $sig['image_url'] = ( $sig['show'] && $sig['image_id'] ) ? (string) wp_get_attachment_image_url( $sig['image_id'], 'medium' ) : '';

        return array(
            'vid'        => $vid,
            'company'    => '' !== (string) $issuer['name'] ? (string) $issuer['name'] : __( 'Company', 'employee-verification-document-authentication' ),
            'issuer'     => $issuer,
            'logo_id'    => $logo_id,
            'logo_url'   => (string) $logo_url,
            'verify_url' => $verify_url,
            'qr_uri'     => EVDA_QRCode::data_uri( $verify_url ),
            'reference'  => $reference,
            'expires'    => $expires,
            'issued'     => $issued,
            'front_rows' => $front_rows,
            'back_rows'  => $back_rows,
            'address'    => self::return_address( $issuer ),
            'signature'  => $sig,
            'fingerprint' => $fingerprint,
        );
    }

    private static function parts( $card, $doc, $preview ) {
        $c          = self::context( $card, $doc, $preview );
        $vid        = $c['vid'];
        $company    = $c['company'];
        $logo_url   = $c['logo_url'];
        $verify_url = $c['verify_url'];
        $qr_uri     = $c['qr_uri'];

        // ---- Front ---------------------------------------------------------
        $logo = $logo_url
            ? '<img class="idc-logo" src="' . esc_url( $logo_url ) . '" alt="' . esc_attr( $company ) . '">'
            : '';
        $photo = '' !== (string) ( $card['photo_url'] ?? '' )
            ? '<img class="idc-photo" src="' . esc_url( $card['photo_url'] ) . '" alt="' . esc_attr( $card['name'] ) . '">'
            : '<div class="idc-photo idc-photo--none" aria-hidden="true">' . esc_html( self::initials( $card['name'] ) ) . '</div>';

        $rows_html = '';
        foreach ( $c['front_rows'] as $row ) {
            $rows_html .= '<tr><th>' . esc_html( $row[0] ) . '</th><td><span>' . esc_html( $row[1] ) . '</span></td></tr>';
        }
        $qr = '' !== $qr_uri
            ? '<img class="idc-qr" src="' . esc_attr( $qr_uri ) . '" alt="' . esc_attr__( 'QR code', 'employee-verification-document-authentication' ) . '">'
            : '';

        $front = '<div class="idc-head">'
            . '<div class="idc-head-in">' . ( $logo ? '<div class="idc-logo-box">' . $logo . '</div>' : '' )
            . '<div class="idc-company">' . esc_html( $company ) . '</div>'
            . '<div class="idc-title">' . esc_html( $card['title'] ) . '</div></div>'
            . '<div class="idc-wave idc-wave--accent"></div><div class="idc-wave"></div>'
            . '</div>'
            . '<div class="idc-photo-wrap">' . $photo . '</div>'
            . '<div class="idc-name' . esc_attr( self::name_size_class( $card['name'] ) ) . '">' . esc_html( $card['name'] ) . '</div>'
            . ( '' !== (string) $card['position'] ? '<div class="idc-position">' . esc_html( $card['position'] ) . '</div>' : '' )
            . '<div class="idc-info"><table class="idc-rows">' . $rows_html . '</table>'
            . ( $qr ? '<div class="idc-qr-box">' . $qr . '<span>' . esc_html__( 'Scan to verify', 'employee-verification-document-authentication' ) . '</span></div>' : '' )
            . '</div>'
            . '<div class="idc-foot"><span class="idc-foot-label">' . esc_html__( 'Verification ID', 'employee-verification-document-authentication' ) . '</span> <span class="idc-mono">' . esc_html( $vid ) . '</span></div>';

        // ---- Back ----------------------------------------------------------
        $back_html = '';
        foreach ( $c['back_rows'] as $row ) {
            $back_html .= '<tr><th>' . esc_html( $row[0] ) . '</th><td><span>' . esc_html( $row[1] ) . '</span></td></tr>';
        }

        $address  = $c['address'];
        $sig      = $c['signature'];
        $sig_html = '';
        if ( $sig['show'] ) {
            $img_url  = $sig['image_url'];
            $sig_html = '<div class="idc-sign">'
                . ( $img_url ? '<img src="' . esc_url( $img_url ) . '" alt="' . esc_attr__( 'Signature', 'employee-verification-document-authentication' ) . '">' : '<div class="idc-sign-space"></div>' )
                . '<div class="idc-sign-line"></div>'
                . '<div class="idc-sign-name">' . esc_html( '' !== $sig['name'] ? $sig['name'] : __( 'Authorised signatory', 'employee-verification-document-authentication' ) ) . '</div>'
                . ( '' !== $sig['title'] ? '<div class="idc-sign-title">' . esc_html( $sig['title'] ) . '</div>' : '' )
                . '</div>';
        }

        $back = '<div class="idc-back-head"><span>' . esc_html( $company ) . '</span></div>'
            . '<div class="idc-back-body">'
            . '<table class="idc-rows idc-rows--back">' . $back_html . '</table>'
            . '<p class="idc-terms">' . nl2br( esc_html( (string) $card['terms'] ) ) . '</p>'
            . ( '' !== $address ? '<div class="idc-return"><strong>' . esc_html__( 'If found, please return to:', 'employee-verification-document-authentication' ) . '</strong><br>' . esc_html( $company ) . '<br>' . nl2br( esc_html( $address ) ) . '</div>' : '' )
            . $sig_html
            . '</div>'
            . '<div class="idc-back-foot">' . esc_html__( 'Verify this card:', 'employee-verification-document-authentication' ) . '<br><span class="idc-url">' . esc_html( $verify_url ) . '</span></div>';

        return array( 'front' => $front, 'back' => $back );
    }

    /** Page and card styles. Card sizes are in millimetres so printing is exact. */
    private static function page_css( $font, $primary, $accent, $printbar, $w, $h, $card_css = null ) {
        $card_rules = null !== $card_css ? $card_css : self::default_card_css( $primary, $accent );
        return '*{margin:0;padding:0;box-sizing:border-box;}'
            . 'html,body{background:#e8e8e8;font-family:' . $font . ';color:#1d2327;}'
            . '.print-btn{display:block;width:100%;padding:13px;background:' . $printbar . ';color:#fff;font-size:14px;font-weight:600;border:none;cursor:pointer;letter-spacing:.4px;}'
            . '.print-btn:hover{opacity:.88;}'
            . '.idc-toolbar{display:flex;flex-wrap:wrap;align-items:center;justify-content:center;gap:8px 12px;padding:10px 16px;background:#fff;border-bottom:1px solid #ddd;font-size:13px;}'
            . '.idc-toolbar select{font-size:13px;padding:3px 6px;}'
            . '.idc-hint{color:#666;font-size:12px;max-width:640px;}'
            . '.idc-staff-banner{background:#b32d2e;color:#fff;text-align:center;padding:12px 16px;font:700 15px/1.4 Arial,Helvetica,sans-serif;letter-spacing:.4px;text-transform:uppercase;}'
            . '.idc-sheet{display:flex;flex-wrap:wrap;justify-content:center;align-items:flex-start;gap:10mm;padding:28px 12px 48px;}'
            . '@media screen{.idc-sheet{zoom:1.75;}}'
            . '@media screen and (max-width:760px){.idc-sheet{zoom:1.2;}}'
            // 1.9.9: smaller zoom on screens too narrow for the card at 1.2 (landscape designs, small phones).
            . EVDA_PDF::screen_fit_css( '.idc-sheet', (float) $w * 96 / 25.4 + 24, 1.2, 760, 0 )
            . '.idc-card{position:relative;display:flex;flex-direction:column;width:' . $w . 'mm;height:' . $h . 'mm;overflow:hidden;background:#fff;border-radius:3.2mm;box-shadow:0 1mm 4mm rgba(0,0,0,.18);font-size:2.3mm;line-height:1.25;-webkit-print-color-adjust:exact;print-color-adjust:exact;}'
            . '.idc-card>*{flex-shrink:0;}'
            . $card_rules
            // Not valid / preview.
            . '.idc-void{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;z-index:9;pointer-events:none;font:900 8mm/1 Arial,Helvetica,sans-serif;color:rgba(179,45,46,.55);transform:rotate(-35deg);letter-spacing:.6mm;}'
            . '.idc-void--specimen{color:rgba(0,0,0,.13);}'
            // Printing.
            . '@media print{'
            . 'html,body{background:#fff;}'
            . '.print-btn,.idc-toolbar,.evda-pdf-btn{display:none!important;}'
            . '.idc-sheet{zoom:1;padding:0;gap:8mm;justify-content:flex-start;}'
            . '.idc-card{box-shadow:none;break-inside:avoid;page-break-inside:avoid;}'
            . 'body[data-layout=a4] .idc-card,body[data-layout=letter] .idc-card{outline:.2mm dashed #8c8f94;outline-offset:.8mm;}'
            . 'body[data-layout=card] .idc-sheet{display:block;}'
            . 'body[data-layout=card] .idc-card{border-radius:0;page-break-after:always;break-after:page;}'
            . 'body[data-layout=card] .idc-card:last-child{page-break-after:auto;break-after:auto;}'
            . '}';
    }

    /** Styles of the built-in card design. */
    private static function default_card_css( $primary, $accent ) {
        return ''
            // Front.
            . '.idc-head{position:relative;flex:0 0 26.5mm;height:26.5mm;background:' . $primary . ';color:#fff;text-align:center;}'
            . '.idc-head-in{position:relative;z-index:2;padding:2.4mm 3mm 0;}'
            . '.idc-logo-box{display:inline-block;background:#fff;border-radius:1.6mm;padding:.9mm 1.8mm;margin-bottom:1mm;}'
            . '.idc-logo{display:block;max-height:6.2mm;max-width:30mm;object-fit:contain;}'
            . '.idc-company{font-weight:700;font-size:2.7mm;letter-spacing:.15mm;text-transform:uppercase;line-height:1.15;overflow-wrap:anywhere;}'
            . '.idc-title{margin-top:.6mm;font-size:1.8mm;letter-spacing:.35mm;text-transform:uppercase;opacity:.92;}'
            . '.idc-wave{position:absolute;left:0;right:0;bottom:-6.2mm;height:9mm;background:#fff;transform:skewY(-5deg);z-index:1;}'
            . '.idc-wave--accent{bottom:-5mm;background:' . $accent . ';}'
            . '.idc-photo-wrap{position:relative;z-index:3;text-align:center;margin-top:-4.6mm;}'
            . '.idc-photo{display:inline-block;width:21mm;height:25mm;object-fit:cover;border:.8mm solid #fff;border-radius:2mm;box-shadow:0 .5mm 1.6mm rgba(0,0,0,.25);background:#f0f0f1;vertical-align:top;}'
            . '.idc-photo--none{line-height:23.4mm;font-size:8mm;font-weight:700;color:#fff;background:' . $primary . ';}'
            . '.idc-name{flex:0 0 auto;margin:1.6mm 2.5mm 0;text-align:center;font-weight:800;font-size:3.6mm;line-height:1.15;color:' . $primary . ';overflow-wrap:anywhere;max-height:8.4mm;overflow:hidden;}'
            . '.idc-name--sm{font-size:3mm;}.idc-name--xs{font-size:2.5mm;}'
            . '.idc-position{flex:0 0 auto;margin:.6mm 3mm 0;text-align:center;font-size:2.1mm;font-weight:600;letter-spacing:.2mm;text-transform:uppercase;color:#50575e;overflow-wrap:anywhere;max-height:5.4mm;overflow:hidden;}'
            . '.idc-info{margin:auto 3mm 1.3mm;padding-top:1mm;display:flex;align-items:flex-end;gap:1.4mm;}'
            . '.idc-rows{flex:1;border-collapse:collapse;font-size:1.85mm;}'
            . '.idc-rows th{text-align:start;font-weight:600;font-size:1.7mm;color:#787c82;white-space:nowrap;padding:.4mm 1.2mm .3mm 0;vertical-align:top;}'
            . '.idc-rows td{color:#1d2327;font-weight:600;padding:.3mm 0;overflow-wrap:anywhere;vertical-align:top;}.idc-rows td span{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;}'
            . '.idc-qr-box{text-align:center;font-size:1.45mm;color:#787c82;}'
            . '.idc-qr{display:block;width:14.5mm;height:14.5mm;margin-bottom:.3mm;}'
            . '.idc-foot{flex:0 0 4.6mm;height:4.6mm;background:' . $primary . ';border-top:.7mm solid ' . $accent . ';color:#fff;font-size:1.7mm;line-height:3.9mm;text-align:center;letter-spacing:.1mm;}'
            . '.idc-foot-label{opacity:.8;}'
            . '.idc-mono{font-family:Consolas,Menlo,monospace;font-weight:700;letter-spacing:.2mm;}'
            // Back.
            . '.idc-back{background:#fbfbfc;}.idc-back-body{flex:1 1 auto;}'
            . '.idc-back-head{flex:0 0 9mm;height:9mm;background:' . $primary . ';border-bottom:.7mm solid ' . $accent . ';color:#fff;text-align:center;font-weight:700;font-size:2.4mm;letter-spacing:.2mm;text-transform:uppercase;display:flex;align-items:center;justify-content:center;padding:0 3mm;line-height:1.15;}'
            . '.idc-back-body{padding:3mm 3.4mm 0;}'
            . '.idc-rows--back{width:100%;margin-bottom:2.4mm;}'
            . '.idc-terms{font-size:1.85mm;line-height:1.35;color:#3c434a;text-align:justify;margin-bottom:2.2mm;}'
            . '.idc-return{font-size:1.85mm;line-height:1.35;color:#3c434a;margin-bottom:2mm;}'
            . '.idc-return strong{color:' . $primary . ';}'
            . '.idc-sign{text-align:center;margin-top:1mm;}'
            . '.idc-sign img{display:block;margin:0 auto;max-height:8mm;max-width:28mm;object-fit:contain;}'
            . '.idc-sign-space{height:6mm;}'
            . '.idc-sign-line{width:26mm;margin:.4mm auto .6mm;border-top:.25mm solid #50575e;}'
            . '.idc-sign-name{font-size:1.9mm;font-weight:700;color:' . $primary . ';}'
            . '.idc-sign-title{font-size:1.7mm;color:#646970;}'
            . '.idc-back-foot{flex:0 0 auto;padding:1.3mm 2.5mm 1.5mm;background:#f0f0f1;border-top:.3mm solid #dcdcde;text-align:center;font-size:1.6mm;color:#646970;line-height:1.3;}'
            . '.idc-url{color:' . $primary . ';font-weight:600;overflow-wrap:anywhere;}';
    }

    /**
     * Sends a card page to the browser. Every value in the page was escaped when it
     * was built (see parts()); the page structure itself is the plugin's own.
     *
     * @param string $html Card page.
     */
    public static function output( $html ) {
        if ( ! headers_sent() ) {
            header( 'Content-Type: text/html; charset=UTF-8' );
            header( 'Cache-Control: no-store, no-cache, must-revalidate' );
            header( 'Pragma: no-cache' );
            header( 'X-Robots-Tag: noindex' );
        }
        echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in render_page()
        exit;
    }

    // =========================================================================
    // Preview (Settings > ID Cards)
    // =========================================================================

    /** URL of the sample card preview. */
    public static function preview_url( $extra = array() ) {
        return add_query_arg(
            array_merge(
                array(
                    'action' => 'evda_preview_id_card',
                    'nonce'  => wp_create_nonce( 'evda_preview_id_card' ),
                ),
                (array) $extra
            ),
            admin_url( 'admin-ajax.php' )
        );
    }

    /** A sample card with the current settings. Nothing is saved. */
    public static function ajax_preview() {
        check_ajax_referer( 'evda_preview_id_card', 'nonce' );
        if ( ! current_user_can( 'evda_manage_settings' ) && ! current_user_can( 'evda_issue_documents' ) ) {
            wp_die( esc_html__( 'You do not have permission to do this.', 'employee-verification-document-authentication' ), '', array( 'response' => 403 ) );
        }
        $employee = EVDA_Settings::sample_employee();
        $sample   = array();
        foreach ( (array) get_option( 'evda_custom_field_defs', array() ) as $def ) {
            $key = sanitize_key( $def['key'] ?? '' );
            if ( '' !== $key ) {
                $sample[] = array( 'key' => $key, 'label' => (string) ( $def['label'] ?? $key ), 'value' => '[' . (string) ( $def['label'] ?? $key ) . ']', 'show_in_letter' => 0 );
            }
        }
        $employee->custom_fields = wp_json_encode( $sample );
        $employee->status        = 'Active';

        $vid     = 'PREVIEW0000000000';
        $days    = self::validity_days();
        $pattern = EVDA_Reference::pattern( self::TYPE );
        $doc     = (object) array(
            'verification_id' => $vid,
            'document_type'   => self::TYPE,
            'issue_date'      => current_time( 'Y-m-d' ),
            'expires_at'      => $days ? gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' +' . $days . ' days' ) ) : null,
            'reference_no'    => '' !== $pattern ? EVDA_Reference::example( $pattern, self::TYPE ) : '',
            'status'          => 'valid',
            'is_valid'        => 1,
        );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked above
        $thumb = ! empty( $_GET['evda_thumb'] );
        self::output( self::render_page( self::build_card( $employee, $vid ), $doc, array( 'preview' => true, 'thumb' => $thumb ) ) );
    }

    // =========================================================================
    // Employees list
    // =========================================================================

    /**
     * The current ID card of several employees, in one query. Replaced cards are
     * skipped in favour of their replacement.
     *
     * @param array $employee_ids Employee ID strings.
     * @return array employee_id => row|null
     */
    public static function for_employees( $employee_ids ) {
        $employee_ids = array_values( array_unique( array_filter( array_map( 'strval', (array) $employee_ids ), 'strlen' ) ) );
        $result       = array_fill_keys( $employee_ids, null );
        if ( ! $employee_ids ) {
            return $result;
        }
        global $wpdb;
        $table        = esc_sql( EVDA_Database::validate_table( EVDA_Database::documents_table() ) );
        $placeholders = implode( ',', array_fill( 0, count( $employee_ids ), '%s' ) );
        $args         = array_merge( array( self::TYPE ), $employee_ids );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE document_type = %s AND employee_id IN ({$placeholders}) ORDER BY created_at DESC, id DESC", $args ) );
        foreach ( (array) $rows as $row ) {
            if ( ! array_key_exists( $row->employee_id, $result ) ) {
                continue;
            }
            $slot = $result[ $row->employee_id ];
            if ( null === $slot || ( 'superseded' === EVDA_Document::effective_status( $slot ) && 'superseded' !== EVDA_Document::effective_status( $row ) ) ) {
                $result[ $row->employee_id ] = $row;
            }
        }
        return $result;
    }

    /**
     * The "ID Card" cell of the Employees list.
     *
     * @param object      $emp Employee row.
     * @param object|null $doc The employee's current card, or null.
     */
    public static function render_cell( $emp, $doc ) {
        $status = $doc ? EVDA_Document::effective_status( $doc ) : '';
        if ( $doc && 'revoked' !== $status ) {
            $actions = array(
                'view'   => '<a href="' . esc_url( EVDA_PDF::get_letter_url( $doc->verification_id ) ) . '" target="_blank" class="ev-link-btn">🪪 ' . esc_html__( 'View / Print', 'employee-verification-document-authentication' ) . '</a>',
                'verify' => '<a href="' . esc_url( EVDA_Document::get_verification_url( $doc->verification_id ) ) . '" target="_blank" class="ev-link-btn">🔗 ' . esc_html__( 'Verify', 'employee-verification-document-authentication' ) . '</a>',
            );
            if ( current_user_can( 'evda_issue_documents' ) && 'superseded' !== $status ) {
                $actions['reissue'] = '<a href="#" class="ev-link-btn evda-doc-action" data-doc-action="reissue" data-vid="' . esc_attr( $doc->verification_id ) . '">↻ ' . esc_html__( 'Reissue', 'employee-verification-document-authentication' ) . '</a>';
            }
            /**
             * Filters the links in the "ID Card" cell of the Employees list (1.9.0).
             * The Pro add-on adds a PDF link here. Values must be escaped HTML.
             *
             * @param array  $actions Key => HTML.
             * @param object $doc     Card document row.
             * @param object $emp     Employee row.
             */
            $actions = (array) apply_filters( 'evda_id_card_cell_actions', $actions, $doc, $emp );
            ?>
            <div class="ev-letter-issued">
                <span class="ev-issued-badge"><?php echo esc_html( 'valid' === $status ? '✅ ' . __( 'Issued', 'employee-verification-document-authentication' ) : EVDA_Document::status_label( $status ) ); ?></span>
                <div class="ev-letter-meta"><?php
                    echo esc_html( wp_date( 'd M Y', strtotime( $doc->issue_date . ' 00:00:00 UTC' ), new DateTimeZone( 'UTC' ) ) );
                    if ( ! empty( $doc->expires_at ) ) {
                        /* translators: %s: date */
                        echo '<br>' . esc_html( sprintf( __( 'Valid until %s', 'employee-verification-document-authentication' ), wp_date( 'd M Y', strtotime( $doc->expires_at . ' 00:00:00 UTC' ), new DateTimeZone( 'UTC' ) ) ) );
                    }
                ?></div>
                <div class="ev-letter-actions"><?php echo wp_kses_post( implode( ' ', $actions ) ); ?></div>
            </div>
            <?php
            return;
        }
        if ( ! current_user_can( 'evda_issue_documents' ) ) {
            echo '<span class="evda-muted">-</span>';
            return;
        }
        ?>
        <button type="button" class="button button-small evda-btn-idcard ev-gen-doc"
            data-empid="<?php echo esc_attr( $emp->employee_id ); ?>"
            data-empname="<?php echo esc_attr( $emp->full_name ); ?>"
            data-photo="<?php echo empty( $emp->photo_url ) ? '0' : '1'; ?>"
            data-type="<?php echo esc_attr( self::TYPE ); ?>">
            🪪 <?php esc_html_e( 'Generate', 'employee-verification-document-authentication' ); ?>
        </button>
        <?php
    }

    // =========================================================================
    // Settings tab
    // =========================================================================

    /** Fields of Settings > ID Cards (inside the tab's options.php form). */
    public static function render_settings() {
        $choices = self::field_choices();
        $front   = self::sanitize_fields( (array) self::setting( 'evda_id_card_front_fields' ) );
        $back    = self::sanitize_fields( (array) self::setting( 'evda_id_card_back_fields' ) );
        $subject = (string) get_option( 'evda_email_subject_' . self::TYPE, '' );
        $body    = (string) get_option( 'evda_email_body_' . self::TYPE, '' );
        ?>
        <h2><?php esc_html_e( 'Employee ID cards', 'employee-verification-document-authentication' ); ?></h2>
        <p class="description" style="max-width:760px;"><?php esc_html_e( 'Issue ID cards from the "ID Card" column on the Employees screen. Each card has its own verification ID and the same QR code as letters, so anyone can scan it to check that the card is genuine and still valid. Cards are the standard bank-card size (54 × 85.6 mm) and print from the browser on an A4 or US Letter sheet, or on a card printer.', 'employee-verification-document-authentication' ); ?></p>
        <p><a class="button" href="<?php echo esc_url( self::preview_url() ); ?>" target="_blank" rel="noopener">👁 <?php esc_html_e( 'Preview a sample card', 'employee-verification-document-authentication' ); ?></a> <span class="description"><?php esc_html_e( 'Save first to see your changes.', 'employee-verification-document-authentication' ); ?></span></p>
        <?php
        /**
         * Fires near the top of Settings > ID Cards, inside its form (1.9.1). Add-ons
         * print extra fields here and register their options in the group
         * "evda_settings_id_cards" (the Pro add-on's card designs).
         */
        do_action( 'evda_id_card_settings' );
        ?>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><label for="evda_id_card_title"><?php esc_html_e( 'Card heading', 'employee-verification-document-authentication' ); ?></label></th>
                <td><input type="text" class="regular-text" id="evda_id_card_title" name="evda_id_card_title" value="<?php echo esc_attr( (string) get_option( 'evda_id_card_title', '' ) ); ?>" placeholder="<?php echo esc_attr__( 'Employee Identity Card', 'employee-verification-document-authentication' ); ?>">
                <p class="description"><?php esc_html_e( 'Printed under the organisation name, for example "Staff ID Card" or "Student ID Card". Leave empty for the default.', 'employee-verification-document-authentication' ); ?></p></td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e( 'Colours', 'employee-verification-document-authentication' ); ?></th>
                <td>
                    <label><input type="color" name="evda_id_card_color" value="<?php echo esc_attr( self::color() ); ?>"> <?php esc_html_e( 'Main colour', 'employee-verification-document-authentication' ); ?></label>
                    &nbsp;&nbsp;
                    <label><input type="color" name="evda_id_card_accent" value="<?php echo esc_attr( self::accent() ); ?>"> <?php esc_html_e( 'Accent stripe', 'employee-verification-document-authentication' ); ?></label>
                    <p class="description"><?php esc_html_e( 'The logo and organisation name come from Settings > General (or the employee\'s company profile in Pro).', 'employee-verification-document-authentication' ); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e( 'Details on the front', 'employee-verification-document-authentication' ); ?></th>
                <td>
                    <p class="description"><?php esc_html_e( 'The photo, name, position, Employee ID, "valid until" date and QR code are always printed.', 'employee-verification-document-authentication' ); ?></p>
                    <?php foreach ( $choices as $key => $label ) : ?>
                        <label style="display:inline-block;min-width:180px;margin:4px 0;"><input type="checkbox" name="evda_id_card_front_fields[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $front, true ) ); ?>> <?php echo esc_html( $label ); ?></label>
                    <?php endforeach; ?>
                    <input type="hidden" name="evda_id_card_front_fields[]" value="">
                    <p class="description"><?php esc_html_e( 'Two or three details fit on the front. Empty details are left out.', 'employee-verification-document-authentication' ); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e( 'Details on the back', 'employee-verification-document-authentication' ); ?></th>
                <td>
                    <?php foreach ( $choices as $key => $label ) : ?>
                        <label style="display:inline-block;min-width:180px;margin:4px 0;"><input type="checkbox" name="evda_id_card_back_fields[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $back, true ) ); ?>> <?php echo esc_html( $label ); ?></label>
                    <?php endforeach; ?>
                    <input type="hidden" name="evda_id_card_back_fields[]" value="">
                    <p class="description"><?php esc_html_e( 'The issue date and reference number are always printed on the back. Custom employee fields (for example a blood group or emergency contact) are added under Settings > Custom Fields. Think twice before printing a date of birth or ID number on a card that is worn in public.', 'employee-verification-document-authentication' ); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="evda_id_card_terms"><?php esc_html_e( 'Text on the back', 'employee-verification-document-authentication' ); ?></label></th>
                <td><textarea id="evda_id_card_terms" name="evda_id_card_terms" rows="3" class="large-text" placeholder="<?php echo esc_attr( self::default_terms() ); ?>"><?php echo esc_textarea( (string) get_option( 'evda_id_card_terms', '' ) ); ?></textarea>
                <p class="description"><?php esc_html_e( '{company} is replaced by the organisation name. Leave empty for the default text. Keep it short: about 40 words fit.', 'employee-verification-document-authentication' ); ?></p></td>
            </tr>
            <tr>
                <th scope="row"><label for="evda_id_card_address"><?php esc_html_e( 'Return address', 'employee-verification-document-authentication' ); ?></label></th>
                <td><textarea id="evda_id_card_address" name="evda_id_card_address" rows="3" class="large-text" placeholder="<?php echo esc_attr( (string) get_option( 'evda_letter_header_info', '' ) ); ?>"><?php echo esc_textarea( (string) get_option( 'evda_id_card_address', '' ) ); ?></textarea>
                <p class="description"><?php esc_html_e( 'Printed on the back under "If found, please return to". Leave empty to use the letter header details (Settings > Letters).', 'employee-verification-document-authentication' ); ?></p></td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e( 'Signature', 'employee-verification-document-authentication' ); ?></th>
                <td><input type="hidden" name="evda_id_card_signature" value="0"><label><input type="checkbox" name="evda_id_card_signature" value="1" <?php checked( (int) self::setting( 'evda_id_card_signature' ), 1 ); ?>> <?php esc_html_e( 'Print the letter signature on the back of the card', 'employee-verification-document-authentication' ); ?></label>
                <p class="description"><?php esc_html_e( 'Uses the signature set under Settings > Letters, when it is switched on there.', 'employee-verification-document-authentication' ); ?></p></td>
            </tr>
            <tr>
                <th scope="row"><label for="evda_id_card_validity_days"><?php esc_html_e( 'Valid for', 'employee-verification-document-authentication' ); ?></label></th>
                <td><input type="number" min="0" max="36500" id="evda_id_card_validity_days" name="evda_id_card_validity_days" value="<?php echo esc_attr( (string) self::validity_days() ); ?>" class="small-text"> <?php esc_html_e( 'days', 'employee-verification-document-authentication' ); ?>
                <p class="description"><?php esc_html_e( 'Fills in the "valid until" date when a card is issued (it can be changed then). 0 = cards do not expire. After that date the card shows as expired when it is scanned.', 'employee-verification-document-authentication' ); ?></p></td>
            </tr>
            <tr>
                <th scope="row"><label for="evda_reference_pattern_<?php echo esc_attr( self::TYPE ); ?>"><?php esc_html_e( 'Reference numbers', 'employee-verification-document-authentication' ); ?></label></th>
                <td><input type="text" class="regular-text" id="evda_reference_pattern_<?php echo esc_attr( self::TYPE ); ?>" name="evda_reference_pattern_<?php echo esc_attr( self::TYPE ); ?>" value="<?php echo esc_attr( EVDA_Reference::pattern( self::TYPE ) ); ?>" placeholder="<?php echo esc_attr( EVDA_Reference::SUGGESTED ); ?>">
                <p class="description"><?php esc_html_e( 'Optional, for example {TYPE}-{YYYY}-{SEQ:4} (gives ID-2026-0001). Printed on the back. Leave empty for none.', 'employee-verification-document-authentication' ); ?></p></td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e( 'Verification page', 'employee-verification-document-authentication' ); ?></th>
                <td><input type="hidden" name="evda_id_card_verify_photo" value="0"><label><input type="checkbox" name="evda_id_card_verify_photo" value="1" <?php checked( (int) self::setting( 'evda_id_card_verify_photo' ), 1 ); ?>> <?php esc_html_e( 'Show the card photo when a valid card is verified', 'employee-verification-document-authentication' ); ?></label>
                <p class="description"><?php esc_html_e( 'Lets the person who scans the card compare the photo with the card holder.', 'employee-verification-document-authentication' ); ?></p></td>
            </tr>
        </table>

        <h2><?php esc_html_e( 'Email to the employee', 'employee-verification-document-authentication' ); ?></h2>
        <p class="description"><?php esc_html_e( 'Sent when a card is issued, like letters (when emails are switched on under Settings > Email and the employee has an email address). Placeholders: {employee_name}, {employee_id}, {position}, {department}, {company}, {issue_date}, {verification_id}, {reference_no}, {verify_url}, {document_url}, {letter_type}.', 'employee-verification-document-authentication' ); ?></p>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><label for="evda_email_subject_idc"><?php esc_html_e( 'Subject', 'employee-verification-document-authentication' ); ?></label></th>
                <td><input type="text" id="evda_email_subject_idc" name="evda_email_subject_<?php echo esc_attr( self::TYPE ); ?>" class="large-text" value="<?php echo esc_attr( $subject ); ?>" placeholder="<?php echo esc_attr__( 'Your {letter_type} from {company}', 'employee-verification-document-authentication' ); ?>"></td>
            </tr>
            <tr>
                <th scope="row"><label for="evda_email_body_idc"><?php esc_html_e( 'Body', 'employee-verification-document-authentication' ); ?></label></th>
                <td><textarea id="evda_email_body_idc" name="evda_email_body_<?php echo esc_attr( self::TYPE ); ?>" rows="8" class="large-text"><?php echo esc_textarea( $body ); ?></textarea>
                <p class="description"><?php esc_html_e( 'Leave blank to use the built-in default, which links to the card so the employee can print it.', 'employee-verification-document-authentication' ); ?></p></td>
            </tr>
        </table>
        <?php
    }
}
