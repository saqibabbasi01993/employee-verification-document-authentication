<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Settings screen (1.8.0).
 *
 * Built on the WordPress Settings API: every option is registered with its own
 * sanitize callback and saved by options.php. Each tab is its own form, so saving
 * one tab never changes another. Option keys are exactly those of earlier
 * versions (rule D8).
 *
 * Tabs: General, Verification, Letters, ID Cards (1.9.0), Email, Advanced, Tools. Add-ons can add
 * tabs with the "evda_settings_tabs" filter; see register_addon_tabs().
 */
class EVDA_Settings {

    const PAGE = 'evda-settings';

    /** Text domain, kept short here. */

    /** Letter style keys stored as evda_letter_style_{key}. */
    const STYLE_KEYS = array(
        'primary_color', 'text_color', 'bg_color', 'border_color', 'font_family',
        'font_size_body', 'font_size_title', 'line_height', 'page_padding',
        'show_border', 'title_underline', 'show_qr', 'print_bar_color',
    );

    public static function register_hooks() {
        add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
        add_action( 'admin_init', array( __CLASS__, 'watch_options_php' ) );
        add_action( 'evda_admin_menu', array( __CLASS__, 'register_old_tools_page' ) );
        add_action( 'wp_ajax_evda_preview_template', array( __CLASS__, 'ajax_preview' ) );
        add_action( 'update_option_evda_pretty_urls', array( __CLASS__, 'pretty_urls_changed' ), 10, 2 );
        add_action( 'add_option_evda_pretty_urls', array( __CLASS__, 'pretty_urls_added' ), 10, 2 );
    }

    // =========================================================================
    // Tabs
    // =========================================================================

    /** Built-in tabs, slug => label. */
    public static function tabs() {
        return array(
            'general'      => __( 'General', 'employee-verification-document-authentication' ),
            'verification' => __( 'Verification', 'employee-verification-document-authentication' ),
            'letters'      => __( 'Letters', 'employee-verification-document-authentication' ),
            'id_cards'     => __( 'ID Cards', 'employee-verification-document-authentication' ),
            'custom_fields' => __( 'Custom Fields', 'employee-verification-document-authentication' ),
            'email'        => __( 'Email', 'employee-verification-document-authentication' ),
            'advanced'     => __( 'Advanced', 'employee-verification-document-authentication' ),
            'tools'        => __( 'Tools', 'employee-verification-document-authentication' ),
        );
    }

    /**
     * Tabs added by add-ons through the "evda_settings_tabs" filter (slug => label).
     *
     * Contract (1.8.0): an add-on registers its options with
     * register_setting( 'evda_settings_{slug}', $option, $args ) and prints its fields on
     * the "evda_settings_tab_{slug}" action. The plugin wraps them in a form for that
     * group, so options.php saves them. "evda_settings_saved" fires after any tab is saved.
     */
    public static function addon_tabs() {
        /**
         * Filters extra settings tabs (slug => label).
         *
         * @param array $tabs
         */
        $tabs = (array) apply_filters( 'evda_settings_tabs', array() );
        $out  = array();
        foreach ( $tabs as $slug => $label ) {
            $slug = sanitize_key( $slug );
            if ( '' !== $slug && ! isset( self::tabs()[ $slug ] ) ) {
                $out[ $slug ] = (string) $label;
            }
        }
        return $out;
    }

    /** Settings group (option_page) of a tab. */
    public static function group( $tab ) {
        return 'evda_settings_' . sanitize_key( $tab );
    }

    /** URL of a settings tab. */
    public static function url( $tab = 'general', $anchor = '' ) {
        return admin_url( 'admin.php?page=' . self::PAGE . '&tab=' . rawurlencode( $tab ) ) . ( $anchor ? '#' . $anchor : '' );
    }

    // =========================================================================
    // Registration
    // =========================================================================

    /**
     * Option => array( tab, sanitize callback ). Every key existed before 1.8.0
     * except evda_letter_margins (new).
     */
    public static function definitions() {
        $defs = array(
            // General.
            'evda_company_logo'               => array( 'general', 'absint' ),
            'evda_document_verification_page' => array( 'general', 'absint' ),
            'evda_employee_verification_page' => array( 'general', 'absint' ),
            'evda_people_label'               => array( 'general', array( 'EVDA_People', 'sanitize' ) ), // 2.2.0
            // Verification.
            'evda_search_fields'              => array( 'verification', array( __CLASS__, 'sanitize_search_fields' ) ),
            'evda_employee_lookup_enabled'    => array( 'verification', array( __CLASS__, 'sanitize_flag' ) ),
            'evda_name_search_mode'           => array( 'verification', array( __CLASS__, 'sanitize_name_mode' ) ),
            'evda_employee_result_fields'     => array( 'verification', array( __CLASS__, 'sanitize_result_fields' ) ),
            'evda_lookup_rate_limit'          => array( 'verification', array( __CLASS__, 'sanitize_rate_limit' ) ),
            'evda_show_revoke_reason_public'  => array( 'verification', array( __CLASS__, 'sanitize_flag' ) ),
            'evda_second_factor'              => array( 'verification', array( __CLASS__, 'sanitize_second_factor' ) ),
            'evda_national_id_label'          => array( 'verification', 'sanitize_text_field' ),
            'evda_verify_show_logo'           => array( 'verification', array( __CLASS__, 'sanitize_flag' ) ),
            'evda_pretty_urls'                => array( 'verification', array( __CLASS__, 'sanitize_flag' ) ),
            // 2.0.0: trust on the verification page.
            'evda_verify_show_checks'         => array( 'verification', array( __CLASS__, 'sanitize_flag' ) ),
            'evda_official_host'              => array( 'verification', array( 'EVDA_Trust', 'sanitize_host' ) ),
            'evda_report_contact'             => array( 'verification', array( 'EVDA_Trust', 'sanitize_contact' ) ),
            // Letters.
            'evda_letter_date_format'         => array( 'letters', array( __CLASS__, 'sanitize_date_format' ) ),
            'evda_letter_margins'             => array( 'letters', array( __CLASS__, 'sanitize_margins' ) ),
            // 2.0.0: fingerprint and address on documents, date line under the title.
            'evda_letter_footer_trust'        => array( 'letters', array( __CLASS__, 'sanitize_flag' ) ),
            'evda_letter_date_line'           => array( 'letters', array( __CLASS__, 'sanitize_flag' ) ),
            'evda_signature_enabled'          => array( 'letters', array( __CLASS__, 'sanitize_flag' ) ),
            'evda_signature_name'             => array( 'letters', 'sanitize_text_field' ),
            'evda_signature_title'            => array( 'letters', 'sanitize_text_field' ),
            'evda_signature_image'            => array( 'letters', 'absint' ),
            'evda_apply_current_signature'    => array( 'letters', array( __CLASS__, 'sanitize_flag' ) ),
            'evda_letter_header_info'         => array( 'letters', array( __CLASS__, 'sanitize_textarea' ) ),
            'evda_letter_footer_message'      => array( 'letters', array( __CLASS__, 'sanitize_textarea' ) ),
            // Email. (evda_email_color_accent has no field and is left untouched.)
            'evda_email_enabled'              => array( 'email', array( __CLASS__, 'sanitize_flag' ) ),
            'evda_notify_on_check'            => array( 'email', array( __CLASS__, 'sanitize_flag' ) ), // 2.1.0
            'evda_email_from_name'            => array( 'email', 'sanitize_text_field' ),
            'evda_email_from_address'         => array( 'email', array( __CLASS__, 'sanitize_from_address' ) ),
            'evda_email_subject_internship'   => array( 'email', 'sanitize_text_field' ),
            'evda_email_subject_experience'   => array( 'email', 'sanitize_text_field' ),
            'evda_email_body_internship'      => array( 'email', array( __CLASS__, 'sanitize_html' ) ),
            'evda_email_body_experience'      => array( 'email', array( __CLASS__, 'sanitize_html' ) ),
            // Custom Fields (own tab since 1.9.7; same option key as before, D8).
            'evda_custom_field_defs'          => array( 'custom_fields', array( __CLASS__, 'sanitize_custom_fields' ) ),
            // Advanced.
            'evda_delete_data_on_uninstall'   => array( 'advanced', array( __CLASS__, 'sanitize_flag' ) ),
            'evda_verification_log_days'      => array( 'advanced', array( __CLASS__, 'sanitize_log_days' ) ),
            'evda_privacy_erase_mode'         => array( 'advanced', array( __CLASS__, 'sanitize_erase_mode' ) ),
        );
        foreach ( array( 'header', 'button', 'bg', 'text', 'title_bg', 'title_tx' ) as $color ) {
            $defs[ 'evda_email_color_' . $color ] = array( 'email', array( __CLASS__, 'sanitize_color' ) );
        }
        foreach ( array_keys( EVDA_Shortcodes::label_defaults() ) as $label ) {
            $defs[ 'evda_label_' . $label ] = array( 'verification', 'sanitize_text_field' );
        }
        foreach ( self::STYLE_KEYS as $key ) {
            $defs[ 'evda_letter_style_' . $key ] = array( 'letters', 'sanitize_text_field' );
        }
        // ID cards (1.9.0): new options only.
        foreach ( EVDA_ID_Card::option_definitions() as $option => $def ) {
            $callback = $def[1];
            if ( null === $callback ) {
                $callback = 0 === strpos( $option, 'evda_reference_pattern_' ) ? array( __CLASS__, 'sanitize_reference_pattern' ) : array( __CLASS__, 'sanitize_html' );
            }
            $defs[ $option ] = array( 'id_cards', $callback );
        }
        foreach ( EVDA_LetterTypes::RESERVED_SLUGS as $slug ) {
            $defs[ 'evda_letter_template_' . $slug ]   = array( 'letters', array( __CLASS__, 'sanitize_html' ) );
            $defs[ 'evda_validity_days_' . $slug ]     = array( 'letters', array( __CLASS__, 'sanitize_validity' ) );
            $defs[ 'evda_opening_line_' . $slug ]      = array( 'letters', 'sanitize_text_field' );
            $defs[ 'evda_closing_line_' . $slug ]      = array( 'letters', 'sanitize_text_field' );
            $defs[ 'evda_reference_pattern_' . $slug ] = array( 'letters', array( __CLASS__, 'sanitize_reference_pattern' ) );
        }
        return $defs;
    }

    public static function register_settings() {
        foreach ( self::definitions() as $option => $def ) {
            register_setting(
                self::group( $def[0] ),
                $option,
                array(
                    'sanitize_callback' => $def[1],
                    'show_in_rest'      => false,
                )
            );
            // Guards that keep stored values exactly as they are when nothing really changed.
            if ( 0 === strpos( $option, 'evda_letter_template_' ) ) {
                add_filter( 'pre_update_option_' . $option, array( __CLASS__, 'keep_unchanged_template' ), 10, 3 );
            } elseif ( 0 === strpos( $option, 'evda_opening_line_' ) || 0 === strpos( $option, 'evda_closing_line_' ) ) {
                add_filter( 'pre_update_option_' . $option, array( __CLASS__, 'keep_default_line_unsaved' ), 10, 3 );
            } elseif ( EVDA_People::OPTION === $option ) {
                add_filter( 'pre_update_option_' . $option, array( 'EVDA_People', 'keep_default_unsaved' ), 10, 2 );
            }
        }
        // Settings saved through options.php need the plugin capability, not manage_options.
        foreach ( array_merge( array_keys( self::tabs() ), array_keys( self::addon_tabs() ) ) as $tab ) {
            add_filter( 'option_page_capability_' . self::group( $tab ), array( __CLASS__, 'capability' ) );
        }
    }

    public static function capability() {
        return 'evda_manage_settings';
    }

    /**
     * After options.php has saved one of the plugin's tabs it redirects back here.
     * That moment is used to record the change and to fire "evda_settings_saved".
     */
    public static function watch_options_php() {
        global $pagenow;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- options.php checks the nonce itself.
        $group = isset( $_POST['option_page'] ) ? sanitize_key( wp_unslash( $_POST['option_page'] ) ) : '';
        if ( 'options.php' !== $pagenow || 0 !== strpos( $group, 'evda_settings_' ) ) {
            return;
        }
        $tab = substr( $group, strlen( 'evda_settings_' ) );
        add_filter(
            'wp_redirect',
            function ( $location ) use ( $tab ) {
                static $done = false;
                if ( ! $done ) {
                    $done = true;
                    EVDA_Audit_Log::record( 'settings_changed', 'settings', $tab );
                    /**
                     * Fires after a settings tab is saved.
                     *
                     * @param string $tab Tab slug (1.8.0; earlier versions passed nothing).
                     */
                    do_action( 'evda_settings_saved', $tab );
                }
                return $location;
            }
        );
    }

    /**
     * admin.php?page=evda-tools (1.6.0 to 1.7.0) now lives in the Tools tab. The page
     * stays registered (hidden from the menu) so old links and bookmarks redirect there.
     */
    public static function register_old_tools_page() {
        // An empty parent registers the page without a menu entry.
        $hook = add_submenu_page( '', __( 'Tools', 'employee-verification-document-authentication' ), __( 'Tools', 'employee-verification-document-authentication' ), 'evda_manage_settings', 'evda-tools', array( 'EVDA_Backup', 'render_page' ) );
        if ( $hook ) {
            add_action(
                'load-' . $hook,
                function () {
                    wp_safe_redirect( self::url( 'tools' ) );
                    exit;
                }
            );
        }
    }

    // =========================================================================
    // Guards
    // =========================================================================

    /** Text with all whitespace runs collapsed, for "did anything really change?" checks. */
    public static function normalize_text( $text ) {
        return trim( (string) preg_replace( '/\s+/u', ' ', str_replace( array( '&nbsp;', "\xC2\xA0" ), ' ', (string) $text ) ) );
    }

    /**
     * A template whose text did not change (only line endings or spacing differ, as
     * happens when the rich editor reformats it) keeps its stored value. A template
     * never saved that still equals the built-in default stays unsaved (D10).
     */
    public static function keep_unchanged_template( $value, $old_value, $option ) {
        if ( false === $old_value ) {
            $slug    = substr( $option, strlen( 'evda_letter_template_' ) );
            $default = in_array( $slug, EVDA_LetterTypes::RESERVED_SLUGS, true ) ? EVDA_PDF::get_default_template( $slug ) : '';
            if ( self::normalize_text( $value ) === self::normalize_text( $default ) ) {
                return $old_value;
            }
            self::mark_rich( $option );
            return $value;
        }
        if ( self::normalize_text( $value ) === self::normalize_text( $old_value ) ) {
            return $old_value;
        }
        self::mark_rich( $option );
        return $value;
    }

    /** A template changed in the rich text editor is laid out as rich text from now on. */
    private static function mark_rich( $option ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- options.php checks the nonce
        if ( isset( $_POST['option_page'] ) && self::group( 'letters' ) === $_POST['option_page'] ) {
            EVDA_LetterTypes::set_template_format( substr( $option, strlen( 'evda_letter_template_' ) ), 'rich' );
        }
    }

    /** An opening or closing line that was never saved and still reads as the default stays unsaved. */
    public static function keep_default_line_unsaved( $value, $old_value, $option ) {
        if ( false !== $old_value ) {
            return $value;
        }
        $default = 0 === strpos( $option, 'evda_opening_line_' ) ? EVDA_LetterTypes::default_opening_line() : EVDA_LetterTypes::default_closing_line();
        return trim( (string) $value ) === $default ? $old_value : $value;
    }

    // =========================================================================
    // Side effects
    // =========================================================================

    public static function pretty_urls_added( $option, $value ) {
        self::pretty_urls_changed( 0, $value );
    }

    /** Short links: remember they were used (D11) and rebuild the rewrite rules. */
    public static function pretty_urls_changed( $old, $new ) {
        if ( (int) $new ) {
            update_option( 'evda_pretty_urls_used', 1 );
        }
        if ( (int) $old !== (int) $new ) {
            EVDA_Shortcodes::add_rewrite_rule();
            flush_rewrite_rules( false );
        }
    }

    // =========================================================================
    // Sanitize callbacks
    // =========================================================================

    /** Checkbox: 1 when ticked, 0 when not (options.php sends null for an unticked box). */
    public static function sanitize_flag( $value ) {
        return empty( $value ) ? 0 : 1;
    }

    /** Browsers send line breaks as CRLF; they are stored as LF, as before, so letters do not change. */
    private static function lf( $value ) {
        return str_replace( array( "\r\n", "\r" ), "\n", (string) $value );
    }

    public static function sanitize_textarea( $value ) {
        return sanitize_textarea_field( self::lf( $value ) );
    }

    public static function sanitize_html( $value ) {
        return wp_kses_post( self::lf( $value ) );
    }

    public static function sanitize_color( $value ) {
        $color = sanitize_hex_color( (string) $value );
        return $color ? $color : '';
    }

    public static function sanitize_from_address( $value ) {
        $email = sanitize_email( (string) $value );
        return is_email( $email ) ? $email : '';
    }

    public static function sanitize_search_fields( $value ) {
        $fields = array_values( array_intersect( array( 'employee_id', 'full_name', 'cnic' ), array_map( 'sanitize_key', (array) $value ) ) );
        return $fields ? $fields : array( 'employee_id' ); // At least one field, as before.
    }

    public static function sanitize_result_fields( $value ) {
        return array_values( array_intersect( array_keys( EVDA_Lookup::all_result_fields() ), array_map( 'sanitize_key', (array) $value ) ) );
    }

    public static function sanitize_name_mode( $value ) {
        return 'exact' === sanitize_key( (string) $value ) ? 'exact' : 'partial';
    }

    public static function sanitize_rate_limit( $value ) {
        return min( 1000, absint( $value ) );
    }

    public static function sanitize_second_factor( $value ) {
        $value = sanitize_key( (string) $value );
        return array_key_exists( $value, EVDA_Lookup::second_factor_choices() ) ? $value : '';
    }

    public static function sanitize_date_format( $value ) {
        $value = sanitize_text_field( (string) $value );
        return array_key_exists( $value, evda_date_format_choices() ) ? $value : evda_date_format_setting();
    }

    public static function sanitize_validity( $value ) {
        return min( 36500, absint( $value ) );
    }

    /**
     * Page margins in millimetres (1.8.0): top, right, bottom, left. All empty means
     * "as before 1.8.0" (padding from the Page Padding setting, fixed print margins).
     */
    public static function sanitize_margins( $value ) {
        $value = is_array( $value ) ? $value : array();
        $out   = array();
        foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
            $raw          = isset( $value[ $side ] ) ? trim( (string) $value[ $side ] ) : '';
            $out[ $side ] = ( '' === $raw || ! is_numeric( $raw ) ) ? '' : (string) min( 60, max( 0, round( (float) $raw, 1 ) ) );
        }
        return $out;
    }

    public static function sanitize_reference_pattern( $value ) {
        $pattern = trim( sanitize_text_field( (string) $value ) );
        $check   = EVDA_Reference::validate_pattern( $pattern );
        if ( true === $check ) {
            return $pattern;
        }
        $option = current_filter();
        $option = 0 === strpos( $option, 'sanitize_option_' ) ? substr( $option, strlen( 'sanitize_option_' ) ) : '';
        $slug   = substr( $option, strlen( 'evda_reference_pattern_' ) );
        add_settings_error( self::PAGE, 'evda_pattern_' . $slug, EVDA_LetterTypes::get_label( $slug ) . ': ' . $check . ' ' . __( 'This value was not saved.', 'employee-verification-document-authentication' ) );
        return (string) get_option( $option, '' );
    }

    public static function sanitize_custom_fields( $value ) {
        $value  = is_array( $value ) ? $value : array();
        // WordPress sanitizes an option twice when it is saved for the first time
        // (update_option() then add_option()). The second pass receives the list
        // returned by the first, so that format is accepted too (fixed in 1.9.0:
        // before, the very first save of custom fields stored an empty list).
        if ( ! isset( $value['label'] ) && ! isset( $value['key'] ) ) {
            $pairs = array( 'label' => array(), 'key' => array(), 'help' => array() );
            foreach ( $value as $item ) {
                if ( is_array( $item ) ) {
                    $pairs['label'][] = (string) ( $item['label'] ?? '' );
                    $pairs['key'][]   = (string) ( $item['key'] ?? '' );
                    $pairs['help'][]  = (string) ( $item['help'] ?? '' );
                }
            }
            $value = $pairs;
        }
        $labels = isset( $value['label'] ) ? (array) $value['label'] : array();
        $keys   = isset( $value['key'] ) ? (array) $value['key'] : array();
        $helps  = isset( $value['help'] ) ? (array) $value['help'] : array();
        $defs   = array();
        $seen   = array();
        foreach ( $labels as $i => $label ) {
            $label = sanitize_text_field( (string) $label );
            $key   = isset( $keys[ $i ] ) ? sanitize_key( (string) $keys[ $i ] ) : '';
            // A key can be used once: two fields with one key would share one stored value.
            if ( '' === $label || '' === $key || isset( $seen[ $key ] ) ) {
                continue;
            }
            $seen[ $key ] = true;
            $def          = array( 'label' => $label, 'key' => $key );
            // Help text (1.9.7): optional, shown under the field on the employee screen.
            $help = isset( $helps[ $i ] ) ? sanitize_text_field( (string) $helps[ $i ] ) : '';
            if ( '' !== $help ) {
                $def['help'] = $help;
            }
            $defs[] = $def;
        }
        return $defs;
    }

    // =========================================================================
    // Custom Fields tab (1.9.7)
    // =========================================================================

    /**
     * Field types offered in the field editor, slug => label.
     *
     * The free plugin stores every custom field as one line of text. An add-on can
     * add types here; it then stores the chosen type itself (see
     * custom_field_type_input_name()), because evda_custom_field_defs keeps only
     * label, key and help text.
     *
     * @return array
     */
    public static function custom_field_types() {
        /**
         * Filters the field types offered in Settings > Custom Fields.
         *
         * @since 1.9.7
         * @param array $types slug => label. Always contains "text".
         */
        $types = (array) apply_filters( 'evda_custom_field_types', array( 'text' => __( 'Text', 'employee-verification-document-authentication' ) ) );
        $out   = array( 'text' => __( 'Text', 'employee-verification-document-authentication' ) );
        foreach ( $types as $slug => $label ) {
            $slug = sanitize_key( $slug );
            if ( '' !== $slug ) {
                $out[ $slug ] = (string) $label;
            }
        }
        return $out;
    }

    /**
     * Name of the form value that stores a field's type, with "%key%" standing for
     * the field key, or '' when nothing stores it (free plugin alone: always text).
     *
     * @return string
     */
    public static function custom_field_type_input_name() {
        /**
         * Filters the name of the posted value that stores a custom field's type.
         *
         * @since 1.9.7
         * @param string $name For example "my_addon_rules[%key%][type]". Empty = not stored.
         */
        return (string) apply_filters( 'evda_custom_field_type_input_name', '' );
    }

    /**
     * Saved add-on values of one field, as posted form name => value.
     *
     * @param string $key Field key.
     * @return array
     */
    public static function custom_field_values( $key ) {
        /**
         * Filters the add-on values kept with a custom field in the Custom Fields list.
         *
         * They are printed as hidden inputs in the field's row, loaded into the field
         * editor when the field is edited and posted again when the tab is saved, so
         * the option they belong to must be registered in the settings group
         * "evda_settings_custom_fields".
         *
         * @since 1.9.7
         * @param array  $values Form name => value, for example "my_addon_rules[salary][required]" => "1".
         * @param string $key    Field key.
         */
        $values = (array) apply_filters( 'evda_custom_field_values', array(), $key );
        $out    = array();
        foreach ( $values as $name => $value ) {
            if ( is_scalar( $value ) && '' !== (string) $name ) {
                $out[ (string) $name ] = (string) $value;
            }
        }
        return $out;
    }

    /**
     * The Custom Fields tab: a list of fields with an editor card.
     *
     * Contract for add-ons (extra settings inside the field editor), printed on the
     * action "evda_custom_field_editor":
     * - a row is a ".evda-cf-editor__row" element; data-types="dropdown number"
     *   shows it only for those types (values in hidden rows are not saved);
     * - an input, select or textarea with class "evda-cf-prop" and
     *   data-name="option[%key%][prop]" is saved with the field ("%key%" becomes
     *   the field key); a checkbox is saved only when ticked;
     * - data-badge="Label" on a checkbox shows that label in the list when ticked.
     * Saved values come back through the filter "evda_custom_field_values".
     *
     * @param array $cf_defs Saved definitions.
     */
    public static function render_custom_fields_tab( $cf_defs ) {
        $cf_defs   = is_array( $cf_defs ) ? $cf_defs : array();
        $types     = self::custom_field_types();
        $type_name = self::custom_field_type_input_name();
        ?>
        <div class="evda-cf" id="evda-cf">
            <div class="evda-cf__head">
                <h2 class="evda-cf__title"><?php esc_html_e( 'Custom employee fields', 'employee-verification-document-authentication' ); ?></h2>
                <button type="button" class="button evda-cf__add" id="evda-cf-add"><?php esc_html_e( 'Add New Field', 'employee-verification-document-authentication' ); ?></button>
            </div>
            <p class="evda-cf__intro"><?php esc_html_e( 'Extra details you keep for every employee, such as a blood group, an emergency contact or a cost centre. They appear in the Add/Edit Employee form, in the employee CSV file (as cf_{key} columns), as details you can print on ID cards, and in letters through {custom_fields} when "Show in letter" is ticked for the employee.', 'employee-verification-document-authentication' ); ?></p>

            <?php
            /**
             * Fires above the field list in Settings > Custom Fields.
             *
             * @since 1.9.7
             */
            do_action( 'evda_custom_fields_before' );
            ?>

            <div class="evda-cf-editor" id="evda-cf-editor" hidden>
                <h3 class="evda-cf-editor__title" id="evda-cf-editor-title" data-add="<?php esc_attr_e( 'Add New Custom Field', 'employee-verification-document-authentication' ); ?>" data-edit="<?php esc_attr_e( 'Edit Custom Field', 'employee-verification-document-authentication' ); ?>"><?php esc_html_e( 'Add New Custom Field', 'employee-verification-document-authentication' ); ?></h3>
                <div class="evda-cf-editor__error notice notice-error inline" id="evda-cf-error" role="alert" hidden><p></p></div>

                <div class="evda-cf-editor__row">
                    <label class="evda-cf-editor__label" for="evda-cf-f-label"><?php esc_html_e( 'Field Label', 'employee-verification-document-authentication' ); ?> <span class="evda-cf-req" aria-hidden="true">*</span></label>
                    <div class="evda-cf-editor__control">
                        <input type="text" id="evda-cf-f-label" class="regular-text" maxlength="100" autocomplete="off" aria-required="true">
                        <p class="description"><?php esc_html_e( 'Shown on the employee screen and in letters, e.g. Blood Group.', 'employee-verification-document-authentication' ); ?></p>
                    </div>
                </div>

                <div class="evda-cf-editor__row">
                    <label class="evda-cf-editor__label" for="evda-cf-f-key"><?php esc_html_e( 'Field Key', 'employee-verification-document-authentication' ); ?> <span class="evda-cf-req" aria-hidden="true">*</span></label>
                    <div class="evda-cf-editor__control">
                        <input type="text" id="evda-cf-f-key" class="regular-text code" maxlength="60" autocomplete="off" spellcheck="false" aria-required="true" aria-describedby="evda-cf-key-help evda-cf-key-locked">
                        <p class="description" id="evda-cf-key-help"><?php esc_html_e( 'Unique identifier: lowercase letters, numbers and underscores, e.g. blood_group. Filled in from the label; also the CSV column name (cf_blood_group).', 'employee-verification-document-authentication' ); ?></p>
                        <p class="description evda-cf-editor__lock" id="evda-cf-key-locked" hidden><?php esc_html_e( 'The key of a saved field cannot be changed, because employee values are stored under it. To use another key, add a new field.', 'employee-verification-document-authentication' ); ?></p>
                    </div>
                </div>

                <div class="evda-cf-editor__row">
                    <label class="evda-cf-editor__label" for="evda-cf-f-type"><?php esc_html_e( 'Field Type', 'employee-verification-document-authentication' ); ?> <span class="evda-cf-req" aria-hidden="true">*</span></label>
                    <div class="evda-cf-editor__control">
                        <select id="evda-cf-f-type" class="evda-cf-prop"<?php echo '' !== $type_name ? ' data-name="' . esc_attr( $type_name ) . '"' : ''; ?>>
                            <?php foreach ( $types as $slug => $label ) : ?>
                                <option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $label ); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="description"><?php esc_html_e( 'How the value is entered on the employee screen. Text is a single line of text.', 'employee-verification-document-authentication' ); ?></p>
                    </div>
                </div>

                <?php
                /**
                 * Fires inside the field editor, after the type, for add-on settings.
                 * See EVDA_Settings::render_custom_fields_tab() for the markup contract.
                 *
                 * @since 1.9.7
                 */
                do_action( 'evda_custom_field_editor' );
                ?>

                <div class="evda-cf-editor__row">
                    <label class="evda-cf-editor__label" for="evda-cf-f-help"><?php esc_html_e( 'Help Text', 'employee-verification-document-authentication' ); ?></label>
                    <div class="evda-cf-editor__control">
                        <input type="text" id="evda-cf-f-help" class="large-text" maxlength="200" autocomplete="off">
                        <p class="description"><?php esc_html_e( 'Optional hint shown under the field on the employee screen.', 'employee-verification-document-authentication' ); ?></p>
                    </div>
                </div>

                <div class="evda-cf-editor__actions">
                    <button type="button" class="button button-primary" id="evda-cf-apply" data-add="<?php esc_attr_e( 'Add Field', 'employee-verification-document-authentication' ); ?>" data-edit="<?php esc_attr_e( 'Update Field', 'employee-verification-document-authentication' ); ?>"><?php esc_html_e( 'Add Field', 'employee-verification-document-authentication' ); ?></button>
                    <button type="button" class="button" id="evda-cf-cancel"><?php esc_html_e( 'Cancel', 'employee-verification-document-authentication' ); ?></button>
                    <span class="evda-cf-editor__note"><?php esc_html_e( 'The field is saved straight away.', 'employee-verification-document-authentication' ); ?></span>
                </div>
            </div>

            <div class="notice notice-info inline evda-cf__empty" id="evda-cf-empty"<?php echo $cf_defs ? ' hidden' : ''; ?>>
                <p><?php esc_html_e( 'No custom fields found. Click "Add New Field" to create your first custom field.', 'employee-verification-document-authentication' ); ?></p>
            </div>

            <table class="widefat evda-cf-list" id="evda-cf-list"<?php echo $cf_defs ? '' : ' hidden'; ?>>
                <thead>
                    <tr>
                        <th class="evda-cf-list__order"><span class="screen-reader-text"><?php esc_html_e( 'Order', 'employee-verification-document-authentication' ); ?></span></th>
                        <th class="evda-cf-list__field"><?php esc_html_e( 'Field', 'employee-verification-document-authentication' ); ?></th>
                        <th class="evda-cf-list__type"><?php esc_html_e( 'Type', 'employee-verification-document-authentication' ); ?></th>
                        <th class="evda-cf-list__rules"><?php esc_html_e( 'Details', 'employee-verification-document-authentication' ); ?></th>
                        <th class="evda-cf-list__actions"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'employee-verification-document-authentication' ); ?></span></th>
                    </tr>
                </thead>
                <tbody id="evda-cf-rows">
                    <?php foreach ( $cf_defs as $cf ) : ?>
                        <?php
                        if ( ! is_array( $cf ) || empty( $cf['key'] ) ) {
                            continue;
                        }
                        $key    = (string) $cf['key'];
                        $values = self::custom_field_values( $key );
                        $type   = 'text';
                        if ( '' !== $type_name ) {
                            $stored = $values[ str_replace( '%key%', $key, $type_name ) ] ?? 'text';
                            $type   = isset( $types[ $stored ] ) ? $stored : 'text';
                        }
                        self::custom_field_row( $key, (string) ( $cf['label'] ?? $key ), (string) ( $cf['help'] ?? '' ), $types[ $type ], $values, true );
                        ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p class="evda-cf__hint" id="evda-cf-sort-hint"<?php echo count( $cf_defs ) > 1 ? '' : ' hidden'; ?>><?php esc_html_e( 'Drag the handle (or use the arrows) to change the order of the fields on the employee screen, then click Save Changes.', 'employee-verification-document-authentication' ); ?></p>
            <div class="notice notice-warning inline evda-cf__dirty" id="evda-cf-dirty" hidden><p><?php esc_html_e( 'You have unsaved changes to the order of the fields. Click Save Changes to keep them.', 'employee-verification-document-authentication' ); ?></p></div>

            <template id="evda-cf-row-template">
                <?php self::custom_field_row( '', '', '', $types['text'], array(), false ); ?>
            </template>

            <?php
            /**
             * Fires below the field list in Settings > Custom Fields.
             *
             * @since 1.9.7
             */
            do_action( 'evda_custom_fields_after' );
            ?>
        </div>
        <?php
    }

    /**
     * One row of the Custom Fields list, with the hidden inputs that are saved.
     *
     * @param string $key       Field key ('' in the row template).
     * @param string $label     Field label.
     * @param string $help      Help text.
     * @param string $type      Type label.
     * @param array  $values    Add-on values, name => value.
     * @param bool   $saved     True for a field that is already saved (its key is locked).
     */
    private static function custom_field_row( $key, $label, $help, $type, $values, $saved ) {
        ?>
        <tr class="evda-cf-item" data-key="<?php echo esc_attr( $key ); ?>" data-saved="<?php echo $saved ? '1' : '0'; ?>">
            <td class="evda-cf-list__order">
                <span class="evda-cf-handle dashicons dashicons-menu" aria-hidden="true" title="<?php esc_attr_e( 'Drag to reorder', 'employee-verification-document-authentication' ); ?>"></span>
                <span class="evda-cf-move">
                    <button type="button" class="button-link evda-cf-up" aria-label="<?php esc_attr_e( 'Move up', 'employee-verification-document-authentication' ); ?>"><span class="dashicons dashicons-arrow-up-alt2" aria-hidden="true"></span></button>
                    <button type="button" class="button-link evda-cf-down" aria-label="<?php esc_attr_e( 'Move down', 'employee-verification-document-authentication' ); ?>"><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>
                </span>
            </td>
            <td class="evda-cf-list__field">
                <strong class="evda-cf-item__label"><?php echo esc_html( $label ); ?></strong>
                <code class="evda-cf-item__key"><?php echo esc_html( $key ); ?></code>
                <span class="evda-cf-item__help"><?php echo esc_html( $help ); ?></span>
                <input type="hidden" class="evda-cf-in-label" name="evda_custom_field_defs[label][]" value="<?php echo esc_attr( $label ); ?>">
                <input type="hidden" class="evda-cf-in-key" name="evda_custom_field_defs[key][]" value="<?php echo esc_attr( $key ); ?>">
                <input type="hidden" class="evda-cf-in-help" name="evda_custom_field_defs[help][]" value="<?php echo esc_attr( $help ); ?>">
                <span class="evda-cf-item__props">
                    <?php foreach ( $values as $name => $value ) : ?>
                        <input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>">
                    <?php endforeach; ?>
                </span>
            </td>
            <td class="evda-cf-list__type"><span class="evda-cf-type"><?php echo esc_html( $type ); ?></span></td>
            <td class="evda-cf-list__rules"><span class="evda-cf-badges"></span></td>
            <td class="evda-cf-list__actions">
                <button type="button" class="button button-small evda-cf-edit"><?php esc_html_e( 'Edit', 'employee-verification-document-authentication' ); ?></button>
                <button type="button" class="button button-small button-link-delete evda-cf-delete"><?php esc_html_e( 'Delete', 'employee-verification-document-authentication' ); ?></button>
            </td>
        </tr>
        <?php
    }

    public static function sanitize_log_days( $value ) {
        $days = absint( $value );
        return max( 1, min( EVDA_Privacy::max_verification_log_days(), $days ? $days : EVDA_Audit_Log::retention_days() ) );
    }

    public static function sanitize_erase_mode( $value ) {
        return 'anonymise' === sanitize_key( (string) $value ) ? 'anonymise' : 'retain';
    }

    // =========================================================================
    // Preview (F-1.8-01)
    // =========================================================================

    /**
     * Opens a letter of one type with sample data, using the values currently in the
     * form (template, lines, reference pattern, styling, margins, header, footer,
     * signature, date format) without saving them. Nothing is stored.
     */
    public static function ajax_preview() {
        check_ajax_referer( 'evda_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'evda_manage_settings' ) ) {
            wp_die( esc_html__( 'You do not have permission to do this.', 'employee-verification-document-authentication' ), '', array( 'response' => 403 ) );
        }
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified above; a GET link opens a preview of the saved settings
        $type   = isset( $_REQUEST['letter_type'] ) ? sanitize_key( wp_unslash( $_REQUEST['letter_type'] ) ) : 'experience';
        $values = isset( $_POST['values'] ) && is_array( $_POST['values'] ) ? wp_unslash( $_POST['values'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is sanitized below
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        if ( ! in_array( $type, EVDA_LetterTypes::RESERVED_SLUGS, true ) && ! EVDA_LetterTypes::get_by_slug( $type ) ) {
            wp_die( esc_html__( 'Invalid letter type.', 'employee-verification-document-authentication' ), '', array( 'response' => 400 ) );
        }

        $defs = self::definitions();
        foreach ( $values as $option => $raw ) {
            $option = (string) $option;
            if ( isset( $defs[ $option ] ) && 'letters' === $defs[ $option ][0] ) {
                $clean = call_user_func( $defs[ $option ][1], $raw );
            } elseif ( preg_match( '/^evda_(letter_template|opening_line|closing_line|reference_pattern)_' . preg_quote( $type, '/' ) . '$/', $option, $m ) ) {
                $clean = 'letter_template' === $m[1] ? wp_kses_post( (string) $raw ) : sanitize_text_field( (string) $raw );
                if ( 'reference_pattern' === $m[1] && true !== EVDA_Reference::validate_pattern( $clean ) ) {
                    $clean = '';
                }
            } else {
                continue;
            }
            if ( 'evda_letter_template_' . $type === $option && '' === trim( (string) $clean ) ) {
                continue; // Empty template = the default, as on save.
            }
            $stored = get_option( $option, '' ); // Read before the override below.
            add_filter( 'pre_option_' . $option, function () use ( $clean ) {
                return $clean;
            } );
            if ( 'evda_letter_template_' . $type === $option && self::normalize_text( $clean ) !== self::normalize_text( (string) $stored ) ) {
                // Changed in the rich text editor: preview it as it will look once saved.
                add_filter( 'pre_option_evda_template_format_' . $type, function () {
                    return 'rich';
                } );
            }
        }

        $employee = self::sample_employee( $type );
        $pattern  = EVDA_Reference::pattern( $type );
        $doc_data = array(
            'document_type' => $type,
            'issue_date'    => current_time( 'Y-m-d' ),
            'leaving_date'  => '',
            'extra_data'    => self::sample_extra_data( $type ),
            'reference_no'  => ( '' !== $pattern && true === EVDA_Reference::validate_pattern( $pattern ) ) ? EVDA_Reference::example( $pattern, $type ) : '',
        );
        EVDA_PDF::output_letter( EVDA_PDF::build_letter( $employee, $doc_data, 'PREVIEW-0000000000' ) );
    }

    /** Link that opens a preview of a letter type with the saved settings. */
    public static function preview_url( $type = 'experience' ) {
        return add_query_arg(
            array(
                'action'      => 'evda_preview_template',
                'letter_type' => $type,
                'nonce'       => wp_create_nonce( 'evda_admin_nonce' ),
            ),
            admin_url( 'admin-ajax.php' )
        );
    }

    /** Made-up employee used for previews. */
    public static function sample_employee( $type = 'experience' ) {
        return (object) array(
            'id'              => 0,
            'full_name'       => __( 'Sample Employee', 'employee-verification-document-authentication' ),
            'employee_id'     => 'EMP-001',
            'father_name'     => __( 'Sample Father Name', 'employee-verification-document-authentication' ),
            'cnic'            => '12345-6789012-3',
            'email'           => 'employee@example.com',
            'position'        => __( 'Web Developer', 'employee-verification-document-authentication' ),
            'department'      => __( 'IT', 'employee-verification-document-authentication' ),
            'joining_date'    => gmdate( 'Y-m-d', strtotime( '-3 years' ) ),
            'leaving_date'    => current_time( 'Y-m-d' ),
            'intern_start'    => gmdate( 'Y-m-d', strtotime( '-3 months' ) ),
            'intern_end'      => current_time( 'Y-m-d' ),
            'date_of_birth'   => '1995-05-15',
            'status'          => 'internship' === $type ? 'Intern' : 'Former Employee',
            'photo_url'       => '',
            'tasks_completed' => __( 'Data Entry, Reporting, Customer Support', 'employee-verification-document-authentication' ),
            'custom_fields'   => '',
        );
    }

    /** Sample values for a letter type's extra fields: the field label in brackets. */
    public static function sample_extra_data( $type ) {
        $def   = EVDA_LetterTypes::get_by_slug( $type );
        $extra = array();
        foreach ( (array) ( $def['extra_fields'] ?? array() ) as $field ) {
            $key = sanitize_key( $field['key'] ?? '' );
            if ( '' === $key ) {
                continue;
            }
            $extra[ $key ] = 'date' === ( $field['type'] ?? '' ) ? current_time( 'Y-m-d' ) : '[' . (string) ( $field['label'] ?? $key ) . ']';
        }
        return $extra;
    }

    // =========================================================================
    // Screen
    // =========================================================================

    public static function render_page() {
        if ( ! current_user_can( 'evda_manage_settings' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'employee-verification-document-authentication' ) );
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only
        $tab    = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';
        $addons = self::addon_tabs();
        if ( ! isset( self::tabs()[ $tab ] ) && ! isset( $addons[ $tab ] ) ) {
            $tab = 'general';
        }
                $s           = EVDA_PDF::get_all_styles();
        $logo_id     = absint( get_option( 'evda_company_logo', 0 ) );
        // Same lookup the letters use (EVDA_PDF::build_letter), so the Settings
        // preview shows exactly the logo that appears on letters. The full-size
        // file is the fallback for images without a "medium" size (e.g. SVG).
        $logo_url    = $logo_id ? wp_get_attachment_image_url( $logo_id, 'medium' ) : '';
        if ( $logo_id && ! $logo_url ) {
            $logo_url = wp_get_attachment_url( $logo_id );
        }
        $doc_page_id = get_option('evda_document_verification_page', 0);
        $emp_page_id = get_option('evda_employee_verification_page', 0);
        $delete_data = (int) get_option('evda_delete_data_on_uninstall', 0); // default OFF: data is kept
        $email_on    = get_option('evda_email_enabled', 1);
        $from_name   = get_option( 'evda_email_from_name', '' );
        $from_addr   = get_option( 'evda_email_from_address', '' );
        $lookup_on   = EVDA_Lookup::employee_lookup_enabled();
        $name_mode   = EVDA_Lookup::name_search_mode();
        $res_fields  = EVDA_Lookup::result_fields();
        $rate_limit  = (int) get_option( 'evda_lookup_rate_limit', 10 );
        $si          = get_option('evda_email_subject_internship', 'Your Internship Completion Letter from {company}');
        $se          = get_option('evda_email_subject_experience',  'Your Experience Letter from {company}');
        $bi          = get_option('evda_email_body_internship', '');
        $be          = get_option('evda_email_body_experience', '');
        $ec_header   = get_option('evda_email_color_header',   '#003366');
        $ec_accent   = get_option('evda_email_color_accent',   '#003366');
        $ec_button   = get_option('evda_email_color_button',   '#003366');
        $ec_bg       = get_option('evda_email_color_bg',       '#f4f6f9');
        $ec_text     = get_option('evda_email_color_text',     '#333333');
        $ec_title_bg = get_option('evda_email_color_title_bg', '#e8f0fe');
        $ec_title_tx = get_option('evda_email_color_title_tx', '#003366');
        $ti          = get_option('evda_letter_template_internship', '');
        $te          = get_option('evda_letter_template_experience', '');
        $cf_defs       = get_option('evda_custom_field_defs', array());
        $search_fields    = get_option('evda_search_fields', array('employee_id'));
        $sig_enabled      = get_option('evda_signature_enabled', 0);
        $sig_name         = get_option('evda_signature_name', '');
        $sig_title        = get_option('evda_signature_title', '');
        $sig_image_id     = get_option('evda_signature_image', 0);
        $footer_msg       = get_option('evda_letter_footer_message', '');
        $header_info      = get_option('evda_letter_header_info', '');

        $letter_ph = '{employee_name}, {employee_id}, {father_name}, {cnic}, {position}, {department}, {company}, {joining_date}, {leaving_date}, {intern_start}, {intern_end}, {issue_date}, {verification_id}, {reference_no}, {date_of_birth}, {tasks_section}, {custom_fields}';
        $email_ph  = '{employee_name}, {employee_id}, {position}, {department}, {company}, {issue_date}, {verification_id}, {reference_no}, {verify_url}, {document_url}, {letter_type}';

        $fonts = array(
            'Segoe UI, Arial, sans-serif'  => __( 'Segoe UI (Default)', 'employee-verification-document-authentication' ),
            'Arial, sans-serif'            => 'Arial',
            'Georgia, serif'              => 'Georgia',
            'Times New Roman, serif'      => 'Times New Roman',
            'Calibri, sans-serif'         => 'Calibri',
            'Helvetica, Arial, sans-serif'=> 'Helvetica',
            'Tahoma, sans-serif'          => 'Tahoma',
            'Verdana, sans-serif'         => 'Verdana',
        );
        ?>
        <div class="wrap ev-admin-wrap evda-settings">
            <h1>⚙️ <?php esc_html_e( 'Settings', 'employee-verification-document-authentication' ); ?></h1>
            <nav class="nav-tab-wrapper evda-nav-tabs" aria-label="<?php esc_attr_e( 'Settings sections', 'employee-verification-document-authentication' ); ?>">
                <?php foreach ( array_merge( self::tabs(), $addons ) as $slug => $label ) : ?>
                    <a href="<?php echo esc_url( self::url( $slug ) ); ?>" class="nav-tab <?php echo $tab === $slug ? 'nav-tab-active' : ''; ?>"<?php echo $tab === $slug ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
                <?php endforeach; ?>
            </nav>
            <?php settings_errors( self::PAGE ); ?>
            <?php
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only, set by options.php
            if ( isset( $_GET['settings-updated'] ) && 'tools' !== $tab ) :
                ?>
                <div class="notice notice-success is-dismissible"><p>✅ <?php esc_html_e( 'Settings saved.', 'employee-verification-document-authentication' ); ?></p></div>
            <?php endif; ?>

            <?php if ( 'tools' === $tab ) : ?>
                <?php EVDA_Backup::render_body(); ?>
            <?php elseif ( isset( $addons[ $tab ] ) ) : ?>
                <form method="post" action="options.php">
                    <?php settings_fields( self::group( $tab ) ); ?>
                    <?php do_action( 'evda_settings_tab_' . $tab ); ?>
                    <?php submit_button( __( 'Save Changes', 'employee-verification-document-authentication' ) ); ?>
                </form>
            <?php else : ?>
                <form method="post" action="options.php" id="evda-settings-form" class="evda-settings-form evda-settings-form--<?php echo esc_attr( $tab ); ?>">
                    <?php settings_fields( self::group( $tab ) ); ?>
                    <?php
                    switch ( $tab ) {
                        case 'verification':
                            ?>
            <h2><?php esc_html_e( 'Public lookup', 'employee-verification-document-authentication' ); ?></h2>
            <table class="form-table">
                <tr>
                    <th class="evda-settings-th-top"><?php esc_html_e( 'Employee Search Fields', 'employee-verification-document-authentication' ); ?></th>
                    <td>
                        <p class="evda-search-fields-desc">
                            <?php esc_html_e( 'Choose which fields visitors can use to search on the [evda_employee_verification] shortcode page. At least one must be selected.', 'employee-verification-document-authentication' ); ?>
                        </p>
                        <div class="evda-search-fields-wrap">
                            <label class="ev-search-opt">
                                <input type="checkbox" name="evda_search_fields[]" value="employee_id"
                                    <?php checked(in_array('employee_id', $search_fields)); ?>>
                                <span class="ev-search-label">
                                    <strong><?php esc_html_e( 'Employee ID', 'employee-verification-document-authentication' ); ?></strong>
                                    <small><?php esc_html_e( 'Search by the unique employee code (e.g. EMP-001)', 'employee-verification-document-authentication' ); ?></small>
                                </span>
                            </label>
                            <label class="ev-search-opt">
                                <input type="checkbox" name="evda_search_fields[]" value="full_name"
                                    <?php checked(in_array('full_name', $search_fields)); ?>>
                                <span class="ev-search-label">
                                    <strong><?php esc_html_e( 'Full Name', 'employee-verification-document-authentication' ); ?></strong>
                                    <small><?php esc_html_e( 'Search by the employee\'s name (see "Name search" below for exact or partial matching)', 'employee-verification-document-authentication' ); ?></small>
                                </span>
                            </label>
                            <label class="ev-search-opt">
                                <input type="checkbox" name="evda_search_fields[]" value="cnic"
                                    <?php checked(in_array('cnic', $search_fields)); ?>>
                                <span class="ev-search-label">
                                    <strong><?php echo esc_html( evda_national_id_label() ); ?></strong>
                                    <small><?php esc_html_e( 'Search by national identity card number', 'employee-verification-document-authentication' ); ?></small>
                                </span>
                            </label>
                        </div>
                        <p class="description">
                            <?php esc_html_e( 'Enabled fields show as separate inputs on the verification page. Only one needs to match to find the employee.', 'employee-verification-document-authentication' ); ?>
                        </p>
                    </td>
                </tr>
                <tr>
                    <th class="evda-settings-th-top"><?php esc_html_e( 'Public Lookup Protection', 'employee-verification-document-authentication' ); ?></th>
                    <td>
                        <label class="ev-search-opt">
                            <input type="checkbox" name="evda_employee_lookup_enabled" value="1" <?php checked( $lookup_on ); ?>>
                            <span class="ev-search-label">
                                <strong><?php esc_html_e( 'Allow visitors to look up employees', 'employee-verification-document-authentication' ); ?></strong>
                                <small><?php esc_html_e( 'Untick to switch off the [evda_employee_verification] form. Document verification by ID and QR code keeps working.', 'employee-verification-document-authentication' ); ?></small>
                            </span>
                        </label>

                        <p style="margin:14px 0 6px;"><strong><?php esc_html_e( 'Name search', 'employee-verification-document-authentication' ); ?></strong></p>
                        <label style="display:block;margin-bottom:4px;">
                            <input type="radio" name="evda_name_search_mode" value="exact" <?php checked( $name_mode, 'exact' ); ?>>
                            <?php esc_html_e( 'Exact: the visitor must type the full name (recommended)', 'employee-verification-document-authentication' ); ?>
                        </label>
                        <label style="display:block;">
                            <input type="radio" name="evda_name_search_mode" value="partial" <?php checked( $name_mode, 'partial' ); ?>>
                            <?php esc_html_e( 'Partial: any 3 or more letters of the name', 'employee-verification-document-authentication' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( 'Applies when "Full Name" is ticked above. Partial search lets anyone discover staff by typing a few letters, so Exact is the safer choice.', 'employee-verification-document-authentication' ); ?></p>

                        <p style="margin:14px 0 6px;"><strong><?php esc_html_e( 'Details shown when an employee is found', 'employee-verification-document-authentication' ); ?></strong></p>
                        <?php foreach ( EVDA_Lookup::all_result_fields() as $evda_rf_key => $evda_rf_label ) : ?>
                            <label style="display:inline-block;margin:0 14px 4px 0;">
                                <input type="checkbox" name="evda_employee_result_fields[]" value="<?php echo esc_attr( $evda_rf_key ); ?>" <?php checked( in_array( $evda_rf_key, $res_fields, true ) ); ?>>
                                <?php echo esc_html( $evda_rf_label ); ?>
                            </label>
                        <?php endforeach; ?>
                        <p class="description"><?php esc_html_e( 'The employee name is always shown. Untick anything you do not want the public to see.', 'employee-verification-document-authentication' ); ?></p>

                        <p style="margin:14px 0 6px;"><strong><?php esc_html_e( 'Lookups per visitor', 'employee-verification-document-authentication' ); ?></strong></p>
                        <input type="number" name="evda_lookup_rate_limit" value="<?php echo esc_attr( $rate_limit ); ?>" min="0" max="1000" step="1" class="small-text">
                        <?php esc_html_e( 'every 10 minutes', 'employee-verification-document-authentication' ); ?>
                        <p class="description"><?php esc_html_e( 'Stops people working through names or IDs one after another. Employee lookups all count; for documents only failed attempts count, so a valid link or QR code can be opened any number of times. Enter 0 to switch the limit off (for example if your whole site sits behind a proxy that hides visitor addresses).', 'employee-verification-document-authentication' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th class="evda-settings-th-top"><?php esc_html_e( 'Revoked documents', 'employee-verification-document-authentication' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="evda_show_revoke_reason_public" value="1" <?php checked( (int) get_option( 'evda_show_revoke_reason_public', 0 ), 1 ); ?>>
                            <?php esc_html_e( 'Show the reason for revoking on the public verification page', 'employee-verification-document-authentication' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( 'Off by default: visitors see only that the document was revoked and when. The reason is always visible to staff.', 'employee-verification-document-authentication' ); ?></p>
                    </td>
                </tr>
            </table>
            <h2 id="evda-trust"><?php esc_html_e( 'Trust on the verification page', 'employee-verification-document-authentication' ); ?></h2>
            <table class="form-table">
                <tr>
                    <th class="evda-settings-th-top"><?php esc_html_e( 'Show what was checked', 'employee-verification-document-authentication' ); ?></th>
                    <td>
                        <label>
                            <input type="hidden" name="evda_verify_show_checks" value="0">
                            <input type="checkbox" name="evda_verify_show_checks" value="1" <?php checked( EVDA_Trust::show_checks() ); ?>>
                            <?php esc_html_e( 'List what was checked under the result, warn visitors to trust only the official site, and offer a printable verification receipt', 'employee-verification-document-authentication' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( 'The list shows: found in your register; content unchanged since issue (letters issued from version 1.6.0 onwards, or frozen); not revoked or replaced; within the validity period. A receipt carries the time of the check and a check reference that you can look up under Activity Log > Public verifications. While this is on, result pages are not stored by page-cache plugins.', 'employee-verification-document-authentication' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="evda-official-host"><?php esc_html_e( 'Official verification address', 'employee-verification-document-authentication' ); ?></label></th>
                    <td>
                        <input type="text" class="regular-text code" name="evda_official_host" id="evda-official-host" value="<?php echo esc_attr( (string) get_option( 'evda_official_host', '' ) ); ?>" placeholder="<?php echo esc_attr( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ); ?>">
                        <p class="description"><?php esc_html_e( 'The site name visitors should see in the address bar, for example verify.example.com. Leave empty to use this site\'s address (shown in grey). Used on the verification page and, when switched on under Settings > Letters, on documents.', 'employee-verification-document-authentication' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="evda-report-contact"><?php esc_html_e( 'Report a suspicious document', 'employee-verification-document-authentication' ); ?></label></th>
                    <td>
                        <input type="text" class="regular-text" name="evda_report_contact" id="evda-report-contact" value="<?php echo esc_attr( (string) get_option( 'evda_report_contact', '' ) ); ?>" placeholder="<?php esc_attr_e( 'hr@example.com or https://example.com/contact/', 'employee-verification-document-authentication' ); ?>">
                        <p class="description"><?php esc_html_e( 'An email address or a page address. When set, a "Not found" result offers a "Report a suspicious document" link. Leave empty to show no link.', 'employee-verification-document-authentication' ); ?></p>
                    </td>
                </tr>
            </table>
            <h2><?php esc_html_e( 'Verification pages', 'employee-verification-document-authentication' ); ?></h2>
                <?php
                $evda_factor        = (string) get_option( 'evda_second_factor', '' );
                $evda_label_values  = EVDA_Shortcodes::label_defaults();
                $evda_label_names   = array(
                    'doc_heading' => __( 'Document page: heading', 'employee-verification-document-authentication' ),
                    'doc_intro'   => __( 'Document page: introduction', 'employee-verification-document-authentication' ),
                    'doc_button'  => __( 'Document page: button', 'employee-verification-document-authentication' ),
                    'emp_heading' => __( 'Employee page: heading', 'employee-verification-document-authentication' ),
                    'emp_intro'   => __( 'Employee page: introduction', 'employee-verification-document-authentication' ),
                    'emp_button'  => __( 'Employee page: button', 'employee-verification-document-authentication' ),
                );
                $evda_permalinks_on = '' !== (string) get_option( 'permalink_structure' );
                ?>
                <table class="form-table">
                    <tr>
                        <th class="evda-settings-th-top"><label for="evda-second-factor"><?php esc_html_e( 'Second detail', 'employee-verification-document-authentication' ); ?></label></th>
                        <td>
                            <select name="evda_second_factor" id="evda-second-factor">
                                <?php foreach ( EVDA_Lookup::second_factor_choices() as $evda_fk => $evda_fl ) : ?>
                                    <?php if ( 'dob' === $evda_fk && ! EVDA_Database::schema_170_ready() ) { continue; } ?>
                                    <option value="<?php echo esc_attr( $evda_fk ); ?>" <?php selected( $evda_factor, $evda_fk ); ?>><?php echo esc_html( $evda_fl ); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description"><?php esc_html_e( 'When set, visitors must also give this detail to find an employee, and to check a letter by its reference number. Letters checked by verification ID or QR code never need it: that ID is 16 random characters and cannot be guessed.', 'employee-verification-document-authentication' ); ?></p>
                            <?php
                            foreach ( array( 'dob', 'joining_date', 'national_id_last4' ) as $evda_fk ) :
                                if ( $evda_factor !== $evda_fk ) {
                                    continue;
                                }
                                $evda_missing = EVDA_Lookup::count_missing_detail( $evda_fk );
                                if ( $evda_missing > 0 ) :
                                    ?>
                                    <p class="description" style="color:#b32d2e;font-weight:600;">
                                        <?php
                                        /* translators: %d: number of employees */
                                        printf( esc_html( _n( '%d active employee has no value for this detail, so the public lookup cannot find them until it is filled in.', '%d active employees have no value for this detail, so the public lookup cannot find them until it is filled in.', $evda_missing, 'employee-verification-document-authentication' ) ), absint( $evda_missing ) );
                                        ?>
                                    </p>
                                    <?php
                                endif;
                            endforeach;
                            ?>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="evda-national-id-label"><?php esc_html_e( 'Name of the national ID number', 'employee-verification-document-authentication' ); ?></label></th>
                        <td>
                            <input type="text" class="regular-text" name="evda_national_id_label" id="evda-national-id-label" value="<?php echo esc_attr( (string) get_option( 'evda_national_id_label', 'CNIC' ) ); ?>" placeholder="<?php esc_attr_e( 'National ID', 'employee-verification-document-authentication' ); ?>">
                            <p class="description"><?php esc_html_e( 'For example CNIC, Emirates ID, SSN or Passport. Used on the employee form and the public pages. Leave empty for "National ID". The {cnic} placeholder keeps its name.', 'employee-verification-document-authentication' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th class="evda-settings-th-top"><?php esc_html_e( 'Wording on the public pages', 'employee-verification-document-authentication' ); ?></th>
                        <td>
                            <?php foreach ( $evda_label_names as $evda_lk => $evda_ln ) : ?>
                                <p style="margin:0 0 8px;">
                                    <label for="evda-label-<?php echo esc_attr( $evda_lk ); ?>" style="display:block;font-weight:600;"><?php echo esc_html( $evda_ln ); ?></label>
                                    <input type="text" class="large-text" name="evda_label_<?php echo esc_attr( $evda_lk ); ?>" id="evda-label-<?php echo esc_attr( $evda_lk ); ?>" value="<?php echo esc_attr( (string) get_option( 'evda_label_' . $evda_lk, '' ) ); ?>" placeholder="<?php echo esc_attr( '' !== $evda_label_values[ $evda_lk ] ? $evda_label_values[ $evda_lk ] : __( 'Built from the search fields', 'employee-verification-document-authentication' ) ); ?>">
                                </p>
                            <?php endforeach; ?>
                            <p class="description"><?php esc_html_e( 'Leave a field empty to use the default wording (shown in grey) in the site language.', 'employee-verification-document-authentication' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Company logo', 'employee-verification-document-authentication' ); ?></th>
                        <td><label><input type="checkbox" name="evda_verify_show_logo" value="1" <?php checked( (int) get_option( 'evda_verify_show_logo', 1 ), 1 ); ?>> <?php esc_html_e( 'Show the company logo (Settings > General) on verification results', 'employee-verification-document-authentication' ); ?></label></td>
                    </tr>
                    <tr>
                        <th class="evda-settings-th-top"><?php esc_html_e( 'Short verification links', 'employee-verification-document-authentication' ); ?></th>
                        <td>
                            <label><input type="checkbox" name="evda_pretty_urls" value="1" <?php checked( (int) get_option( 'evda_pretty_urls', 0 ), 1 ); ?> <?php disabled( ! $evda_permalinks_on ); ?>>
                            <?php
                            /* translators: %s: example address */
                            printf( esc_html__( 'Use short links such as %s on letters and QR codes', 'employee-verification-document-authentication' ), '<code>' . esc_html( home_url( user_trailingslashit( EVDA_Shortcodes::pretty_base() . '/AB12CD34EF56AB78' ) ) ) . '</code>' );
                            ?></label>
                            <p class="description"><?php esc_html_e( 'Off by default. Letters and QR codes printed earlier keep their current links, which always keep working. Once switched on, the short links also keep working if you switch this off again later.', 'employee-verification-document-authentication' ); ?></p>
                            <?php if ( ! $evda_permalinks_on ) : ?>
                                <p class="description" style="color:#b32d2e;"><?php esc_html_e( 'Short links need "pretty" permalinks (Settings > Permalinks, any option other than Plain).', 'employee-verification-document-authentication' ); ?></p>
                            <?php endif; ?>
                        </td>
                    </tr>
                </table>
<?php
                            break;
                        case 'letters':
                            /**
                             * Fires at the top of Settings > Letters, inside its form (1.9.2). Add-ons
                             * print extra fields here and register their options in the group
                             * "evda_settings_letters" (the Pro add-on's letter designs).
                             */
                            do_action( 'evda_letter_settings' );
                            ?>
            <h2 id="evda-templates"><?php esc_html_e( 'Letter templates', 'employee-verification-document-authentication' ); ?></h2>
            <div class="ev-ph-box"><strong><?php esc_html_e( 'Available Placeholders:', 'employee-verification-document-authentication' ); ?></strong><br><?php echo esc_html($letter_ph); ?></div>
            <p class="description evda-template-desc">
                <strong>{tasks_section}</strong>: <?php esc_html_e( 'bulleted list built from the "Tasks Completed" field.', 'employee-verification-document-authentication' ); ?><br>
                <strong>{custom_fields}</strong>: <?php esc_html_e( 'custom fields marked "Show in letter".', 'employee-verification-document-authentication' ); ?><br>
                <strong>{reference_no}</strong>: <?php esc_html_e( 'the letter\'s reference number, when its type has a pattern (see below).', 'employee-verification-document-authentication' ); ?><br>
                <?php esc_html_e( 'Bold, italic, lists and links are supported. Use the buttons to insert placeholders.', 'employee-verification-document-authentication' ); ?>
            </p>
            <h3 class="ev-section-title">🎓 <?php esc_html_e( 'Internship Completion Letter', 'employee-verification-document-authentication' ); ?></h3>
            <?php self::template_editor( 'internship', $ti ?: EVDA_PDF::get_default_template( 'internship' ) ); ?>
            <p class="description"><?php esc_html_e( 'Edit freely. Leave completely blank and save to reset to default.', 'employee-verification-document-authentication' ); ?></p>

            <h3 class="ev-section-title evda-section-mt">💼 <?php esc_html_e( 'Experience Letter', 'employee-verification-document-authentication' ); ?></h3>
            <?php self::template_editor( 'experience', $te ?: EVDA_PDF::get_default_template( 'experience' ) ); ?>

            <h3 class="ev-section-title evda-section-mt">⏳ <?php esc_html_e( 'Validity period', 'employee-verification-document-authentication' ); ?></h3>
            <table class="form-table">
                <tr>
                    <th><?php esc_html_e( 'Internship Completion Letter', 'employee-verification-document-authentication' ); ?></th>
                    <td><input type="number" min="0" max="36500" name="evda_validity_days_internship" class="small-text" value="<?php echo esc_attr( (int) get_option( 'evda_validity_days_internship', 0 ) ); ?>"> <?php esc_html_e( 'days', 'employee-verification-document-authentication' ); ?></td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Experience Letter', 'employee-verification-document-authentication' ); ?></th>
                    <td><input type="number" min="0" max="36500" name="evda_validity_days_experience" class="small-text" value="<?php echo esc_attr( (int) get_option( 'evda_validity_days_experience', 0 ) ); ?>"> <?php esc_html_e( 'days', 'employee-verification-document-authentication' ); ?></td>
                </tr>
            </table>
            <p class="description"><?php esc_html_e( 'Letters issued from now on expire this many days after their issue date. 0 means they never expire. Letters already issued are not changed. Set the period for other letter types under Other Letter Types below.', 'employee-verification-document-authentication' ); ?></p>

            <h3 class="ev-section-title evda-section-mt">✉️ <?php esc_html_e( 'Opening and closing lines', 'employee-verification-document-authentication' ); ?></h3>
            <p class="description"><?php esc_html_e( 'The opening line is printed above the letter text; the closing line above the signature (only when the signature is switched on under Letter styling). Leave a line empty to leave it out, for example when the template already starts with "Dear ..." or ends with "Yours sincerely". Letters already issued keep the lines they were issued with.', 'employee-verification-document-authentication' ); ?></p>
            <table class="form-table evda-lines-table">
                <tr>
                    <th></th>
                    <td><strong><?php esc_html_e( 'Opening line', 'employee-verification-document-authentication' ); ?></strong></td>
                    <td><strong><?php esc_html_e( 'Closing line', 'employee-verification-document-authentication' ); ?></strong></td>
                </tr>
                <?php foreach ( EVDA_LetterTypes::RESERVED_SLUGS as $evda_slug ) : ?>
                <tr>
                    <th><?php echo esc_html( EVDA_LetterTypes::get_label( $evda_slug ) ); ?></th>
                    <td><input type="text" class="regular-text evda-opening-input" data-slug="<?php echo esc_attr( $evda_slug ); ?>" name="evda_opening_line_<?php echo esc_attr( $evda_slug ); ?>" value="<?php echo esc_attr( EVDA_LetterTypes::opening_line( $evda_slug ) ); ?>"></td>
                    <td><input type="text" class="regular-text evda-closing-input" data-slug="<?php echo esc_attr( $evda_slug ); ?>" name="evda_closing_line_<?php echo esc_attr( $evda_slug ); ?>" value="<?php echo esc_attr( EVDA_LetterTypes::closing_line( $evda_slug ) ); ?>"></td>
                </tr>
                <tr class="evda-salutation-warning evda-hidden" data-slug="<?php echo esc_attr( $evda_slug ); ?>">
                    <td colspan="3">
                        <div class="notice notice-warning inline"><p>
                            <span class="evda-salutation-warning-text"></span>
                            <button type="button" class="button button-small evda-salutation-fix" data-slug="<?php echo esc_attr( $evda_slug ); ?>"><?php esc_html_e( 'Remove the duplicate line', 'employee-verification-document-authentication' ); ?></button>
                        </p></div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table>

            <h3 class="ev-section-title evda-section-mt">#️⃣ <?php esc_html_e( 'Reference numbers', 'employee-verification-document-authentication' ); ?></h3>
            <p class="description">
                <?php esc_html_e( 'Give new letters a readable reference number such as EXP-2026-0007, printed on the letter next to the verification ID. Leave empty for no reference numbers. Letters already issued keep their verification ID and get no reference number.', 'employee-verification-document-authentication' ); ?><br>
                <?php
                /* translators: %s: suggested pattern */
                printf( esc_html__( 'Placeholders: {TYPE} letter type code, {YYYY} or {YY} year, {MM} month, {SEQ} running number ({SEQ:4} = 4 digits, 0001). The number starts again at 1 each year when the pattern contains the year. Suggested: %s', 'employee-verification-document-authentication' ), '<code>' . esc_html( EVDA_Reference::SUGGESTED ) . '</code>' );
                ?>
            </p>
            <table class="form-table">
                <?php foreach ( EVDA_LetterTypes::RESERVED_SLUGS as $evda_slug ) :
                    $evda_pattern = EVDA_Reference::pattern( $evda_slug ); ?>
                <tr>
                    <th><?php echo esc_html( EVDA_LetterTypes::get_label( $evda_slug ) ); ?></th>
                    <td>
                        <input type="text" class="regular-text code" name="evda_reference_pattern_<?php echo esc_attr( $evda_slug ); ?>" value="<?php echo esc_attr( $evda_pattern ); ?>" placeholder="<?php echo esc_attr( EVDA_Reference::SUGGESTED ); ?>" maxlength="<?php echo absint( EVDA_Reference::MAX_LENGTH ); ?>">
                        <?php if ( '' !== $evda_pattern && true === EVDA_Reference::validate_pattern( $evda_pattern ) ) : ?>
                            <span class="description"><?php
                            /* translators: %s: example reference number */
                            printf( esc_html__( 'Next letters look like: %s', 'employee-verification-document-authentication' ), '<code>' . esc_html( EVDA_Reference::example( $evda_pattern, $evda_slug ) ) . '</code>' ); ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table>
            <p class="description"><?php esc_html_e( 'Set the pattern for other letter types with Edit under Other Letter Types below.', 'employee-verification-document-authentication' ); ?></p>
            <?php if ( ! EVDA_Database::schema_170_ready() ) : ?>
                <p class="description" style="color:#b32d2e;"><?php esc_html_e( 'Reference numbers start working once the database update shown at the top of the page has finished.', 'employee-verification-document-authentication' ); ?></p>
            <?php endif; ?>

            <h3 class="ev-section-title evda-section-mt">📅 <?php esc_html_e( 'Date format on letters', 'employee-verification-document-authentication' ); ?></h3>
            <select name="evda_letter_date_format" id="evda-letter-date-format">
                <?php foreach ( evda_date_format_choices() as $evda_df_key => $evda_df_label ) : ?>
                    <option value="<?php echo esc_attr( $evda_df_key ); ?>" <?php selected( evda_date_format_setting(), $evda_df_key ); ?>><?php echo esc_html( $evda_df_label ); ?></option>
                <?php endforeach; ?>
            </select>
            <p class="description"><?php esc_html_e( 'Used for dates on letters, in emails and on the verification pages. Letters issued from version 1.6.0 onwards keep the dates written in their text; the date in the letter header follows this setting.', 'employee-verification-document-authentication' ); ?></p>
            <p>
                <label>
                    <input type="hidden" name="evda_letter_date_line" value="0">
                    <input type="checkbox" name="evda_letter_date_line" value="1" <?php checked( EVDA_Trust::date_line() ); ?>>
                    <?php esc_html_e( 'Show the date line under the title ("Date: …")', 'employee-verification-document-authentication' ); ?>
                </label>
                <br><span class="description"><?php esc_html_e( 'The date is already printed in the letter header, so most letters do not need it twice. Applies to every letter page, including letters issued earlier.', 'employee-verification-document-authentication' ); ?></span>
            </p>

            <h3 class="ev-section-title evda-section-mt">🔏 <?php esc_html_e( 'Fingerprint and verification address', 'employee-verification-document-authentication' ); ?></h3>
            <label>
                <input type="hidden" name="evda_letter_footer_trust" value="0">
                <input type="checkbox" name="evda_letter_footer_trust" value="1" <?php checked( EVDA_Trust::footer_trust() ); ?>>
                <?php esc_html_e( 'Print the fingerprint and verification address on documents', 'employee-verification-document-authentication' ); ?>
            </label>
            <p class="description"><?php esc_html_e( 'Adds a line to the letter footer such as "Fingerprint: 3F2A-9C1B | Check this document only at example.com", and the fingerprint to the back of ID cards. The fingerprint is a short code of the wording fixed when the document was issued; the verification page shows the same code. Documents issued before version 1.6.0 that were never frozen have no fingerprint and get only the address. Applies to every document page, including documents issued earlier. Pro letter designs and Pro PDFs show it once Pro supports it.', 'employee-verification-document-authentication' ); ?></p>

            <p class="evda-italic-hint">
                ⚠ <?php esc_html_e( 'Letters issued from version 1.6.0 onwards keep the wording they had when they were issued; template changes apply to new letters only. Letters issued earlier are still built from the current template each time they are opened, until you choose "Freeze content" for them in the Documents list.', 'employee-verification-document-authentication' ); ?>
            </p>
            <h2 id="evda-styling" class="evda-section-mt"><?php esc_html_e( 'Letter styling', 'employee-verification-document-authentication' ); ?></h2>
            <div class="evda-grid-2col-wide">
                <!-- Colors -->
                <div>
                    <h3 class="ev-section-title evda-section-title-0">🎨 <?php esc_html_e( 'Colors', 'employee-verification-document-authentication' ); ?></h3>
                    <?php
                    $color_fields = array(
                        'primary_color'   => array( __( 'Primary / Accent Color', 'employee-verification-document-authentication' ), __( 'Title, borders, links, strong text', 'employee-verification-document-authentication' ) ),
                        'text_color'      => array( __( 'Body Text Color', 'employee-verification-document-authentication' ), __( 'Main paragraph text', 'employee-verification-document-authentication' ) ),
                        'bg_color'        => array( __( 'Page Background', 'employee-verification-document-authentication' ), __( 'Letter background', 'employee-verification-document-authentication' ) ),
                        'border_color'    => array( __( 'Header Border', 'employee-verification-document-authentication' ), __( 'Line under the header', 'employee-verification-document-authentication' ) ),
                        'print_bar_color' => array( __( 'Print Bar Color', 'employee-verification-document-authentication' ), __( 'Background of the "Print / Save as PDF" bar at the top', 'employee-verification-document-authentication' ) ),
                    );
                    foreach ($color_fields as $key => [$label, $desc]) :
                    ?>
                    <div class="evda-color-row">
                        <input type="color" name="evda_letter_style_<?php echo esc_attr( $key ); ?>"
                            id="ev-color-<?php echo esc_attr( $key ); ?>"
                            value="<?php echo esc_attr($s[$key]); ?>"
                            class="evda-color-swatch evda-color-picker"
                            data-target="ev-colortext-<?php echo esc_attr( $key ); ?>">
                        <input type="text" id="ev-colortext-<?php echo esc_attr( $key ); ?>"
                            value="<?php echo esc_attr($s[$key]); ?>"
                            class="evda-hex-field evda-hex-text"
                            data-target="ev-color-<?php echo esc_attr( $key ); ?>">
                        <span><strong><?php echo esc_html($label); ?></strong><br><small class="evda-dept-text"><?php echo esc_html($desc); ?></small></span>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- Typography -->
                <div>
                    <h3 class="ev-section-title evda-section-title-0">🔤 <?php esc_html_e( 'Typography', 'employee-verification-document-authentication' ); ?></h3>
                    <table class="form-table evda-form-table-0">
                        <tr>
                            <th class="evda-th-160"><?php esc_html_e( 'Font Family', 'employee-verification-document-authentication' ); ?></th>
                            <td>
                                <select name="evda_letter_style_font_family">
                                    <?php foreach ($fonts as $val => $lbl) : ?>
                                        <option value="<?php echo esc_attr($val); ?>"
                                            <?php selected($s['font_family'],$val); ?>
                                            data-font="<?php echo esc_attr($val); ?>">
                                            <?php echo esc_html($lbl); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th><?php esc_html_e( 'Body Font Size', 'employee-verification-document-authentication' ); ?></th>
                            <td><input type="number" name="evda_letter_style_font_size_body" value="<?php echo esc_attr($s['font_size_body']); ?>" min="10" max="22" class="evda-number-input-sm"> px</td>
                        </tr>
                        <tr>
                            <th><?php esc_html_e( 'Title Font Size', 'employee-verification-document-authentication' ); ?></th>
                            <td><input type="number" name="evda_letter_style_font_size_title" value="<?php echo esc_attr($s['font_size_title']); ?>" min="14" max="36" class="evda-number-input-sm"> px</td>
                        </tr>
                        <tr>
                            <th><?php esc_html_e( 'Line Height', 'employee-verification-document-authentication' ); ?></th>
                            <td><input type="number" name="evda_letter_style_line_height" value="<?php echo esc_attr($s['line_height']); ?>" min="1.0" max="3.0" step="0.1" class="evda-lh-input"></td>
                        </tr>
                    </table>

                    <h3 class="ev-section-title evda-section-title-24">📐 <?php esc_html_e( 'Layout', 'employee-verification-document-authentication' ); ?></h3>
                    <table class="form-table evda-form-table-0">
                        <tr>
                            <th><?php esc_html_e( 'Page Padding', 'employee-verification-document-authentication' ); ?></th>
                            <td>
                                <input type="text" name="evda_letter_style_page_padding" value="<?php echo esc_attr($s['page_padding']); ?>" class="evda-padding-input-wide" placeholder="50px 60px">
                                <p class="description"><?php
                                /* translators: %s: example value */
                                printf( esc_html__( 'e.g. %s (top/bottom left/right)', 'employee-verification-document-authentication' ), '<code>50px 60px</code>' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th><?php esc_html_e( 'Page margins (mm)', 'employee-verification-document-authentication' ); ?></th>
                            <td>
                                <?php
                                $evda_margins = (array) get_option( 'evda_letter_margins', array() );
                                $evda_sides   = array(
                                    'top'    => array( __( 'Top', 'employee-verification-document-authentication' ), '14' ),
                                    'right'  => array( __( 'Right', 'employee-verification-document-authentication' ), '18' ),
                                    'bottom' => array( __( 'Bottom', 'employee-verification-document-authentication' ), '12' ),
                                    'left'   => array( __( 'Left', 'employee-verification-document-authentication' ), '18' ),
                                );
                                ?>
                                <div class="evda-margin-grid">
                                <?php
                                foreach ( $evda_sides as $evda_side => $evda_side_def ) :
                                    ?>
                                    <label class="evda-margin-field"><span class="evda-margin-field__label"><?php echo esc_html( $evda_side_def[0] ); ?></span>
                                        <input type="number" min="0" max="60" step="0.5" class="small-text" name="evda_letter_margins[<?php echo esc_attr( $evda_side ); ?>]" value="<?php echo esc_attr( (string) ( $evda_margins[ $evda_side ] ?? '' ) ); ?>" placeholder="<?php echo esc_attr( $evda_side_def[1] ); ?>">
                                    </label>
                                <?php endforeach; ?>
                                </div>
                                <p class="description"><?php esc_html_e( 'A4 page margins for the letter on screen and when printed. Leave all four empty to keep the layout used before 1.8.0 (Page Padding on screen; 14, 18, 12 and 18 mm when printed). Empty sides use the grey value.', 'employee-verification-document-authentication' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th><?php esc_html_e( 'Border & Shadow', 'employee-verification-document-authentication' ); ?></th>
                            <td><label><input type="checkbox" name="evda_letter_style_show_border" value="1" <?php checked($s['show_border'],'1'); ?>> <?php esc_html_e( 'Show border & drop shadow around letter', 'employee-verification-document-authentication' ); ?></label></td>
                        </tr>
                        <tr>
                            <th><?php esc_html_e( 'Underline Title', 'employee-verification-document-authentication' ); ?></th>
                            <td><label><input type="checkbox" name="evda_letter_style_title_underline" value="1" <?php checked($s['title_underline'],'1'); ?>> <?php esc_html_e( 'Underline the letter title text', 'employee-verification-document-authentication' ); ?></label></td>
                        </tr>
                        <tr>
                            <th><?php esc_html_e( 'QR Code', 'employee-verification-document-authentication' ); ?></th>
                            <td><label><input type="checkbox" name="evda_letter_style_show_qr" value="1" <?php checked($s['show_qr'],'1'); ?>> <?php esc_html_e( 'Show QR code on letter', 'employee-verification-document-authentication' ); ?></label></td>
                        </tr>
                    </table>
                </div>
            </div>

            <!-- Signature section: full width below the two columns -->
            <div class="evda-section-divider" id="evda-signature">
                <h3 class="ev-section-title evda-section-title-0">✍️ <?php esc_html_e( 'Signature Block', 'employee-verification-document-authentication' ); ?></h3>
                <table class="form-table evda-form-table-0">
                    <tr>
                        <th class="evda-th-200"><?php esc_html_e( 'Show Signature on Letters', 'employee-verification-document-authentication' ); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="evda_signature_enabled" value="1"
                                    id="ev-sig-toggle"
                                    <?php checked($sig_enabled, 1); ?>>
                                <?php esc_html_e( 'Display a signature block (name, title, image) at the bottom of letters', 'employee-verification-document-authentication' ); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th class="evda-th-200"><?php esc_html_e( 'Issued letters', 'employee-verification-document-authentication' ); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="evda_apply_current_signature" value="1" <?php checked( (int) get_option( 'evda_apply_current_signature', 1 ), 1 ); ?>>
                                <?php esc_html_e( 'Apply the current signature to letters that were already issued', 'employee-verification-document-authentication' ); ?>
                            </label>
                            <p class="description"><?php esc_html_e( 'Untick to keep, on each letter issued from version 1.6.0 onwards, the signature that was in use when it was issued (useful when the signatory changes).', 'employee-verification-document-authentication' ); ?></p>
                        </td>
                    </tr>
                </table>
                <div id="ev-sig-fields" class="evda-sig-fields<?php echo esc_attr( $sig_enabled ? '' : ' evda-hidden' ); ?>">
                    <table class="form-table evda-form-table-0">
                        <tr>
                            <th class="evda-th-200"><?php esc_html_e( 'Signatory Name', 'employee-verification-document-authentication' ); ?></th>
                            <td>
                                <input type="text" name="evda_signature_name" class="regular-text"
                                    value="<?php echo esc_attr($sig_name); ?>"
                                    placeholder="<?php esc_attr_e( 'e.g. Muhammad Ali', 'employee-verification-document-authentication' ); ?>">
                                <p class="description"><?php esc_html_e( 'Printed in bold under the signature image.', 'employee-verification-document-authentication' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th><?php esc_html_e( 'Signatory Title / Role', 'employee-verification-document-authentication' ); ?></th>
                            <td>
                                <input type="text" name="evda_signature_title" class="regular-text"
                                    value="<?php echo esc_attr($sig_title); ?>"
                                    placeholder="<?php esc_attr_e( 'e.g. CEO / HR Manager / Director', 'employee-verification-document-authentication' ); ?>">
                            </td>
                        </tr>
                        <tr>
                            <th><?php esc_html_e( 'Signature Image', 'employee-verification-document-authentication' ); ?></th>
                            <td>
                                <input type="hidden" name="evda_signature_image"
                                    id="ev-sig-image-id" value="<?php echo absint( $sig_image_id ); ?>">
                                <button type="button" class="button" id="ev-upload-signature">
                                    🖊 <?php esc_html_e( 'Upload Signature Image', 'employee-verification-document-authentication' ); ?>
                                </button>
                                <button type="button" class="button evda-remove-sig-btn<?php echo esc_attr( $sig_image_id ? '' : ' evda-hidden' ); ?>" id="ev-remove-signature">
                                    ✕ <?php esc_html_e( 'Remove', 'employee-verification-document-authentication' ); ?>
                                </button>
                                <div id="ev-sig-preview" class="evda-sig-preview">
                                    <?php if ($sig_image_id) : ?>
                                        <?php echo wp_get_attachment_image($sig_image_id, array(200,80),
                                            false, array('style'=>'max-height:80px;max-width:200px;display:block;')); ?>
                                    <?php endif; ?>
                                </div>
                                <p class="description"><?php esc_html_e( 'Optional. Upload a PNG with transparent background for best results. Recommended size: 400×160px.', 'employee-verification-document-authentication' ); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>

            <!-- Header top-right info -->
            <div class="evda-section-divider">
                <h3 class="ev-section-title evda-section-title-0">📋 <?php esc_html_e( 'Letter Header (Top Right)', 'employee-verification-document-authentication' ); ?></h3>
                <p class="evda-subtext">
                    <?php esc_html_e( 'This text appears in the top-right corner of every letter, next to the logo. Use it for your address, phone, website, or any other info you want visible in the header. The issue date (and the reference number, if any) is shown automatically below this text.', 'employee-verification-document-authentication' ); ?>
                </p>
                <textarea name="evda_letter_header_info" rows="3" class="large-text"
                    class="evda-textarea-wide"
                    placeholder="e.g. 123 Main Street, Karachi&#10;Phone: +92-300-1234567&#10;www.skfreelancers.com"><?php echo esc_textarea($header_info); ?></textarea>
                <p class="description evda-desc-mt">
                    <?php esc_html_e( 'Leave blank to show only the date. Each line break creates a new line in the header.', 'employee-verification-document-authentication' ); ?>
                </p>
            </div>

            <!-- Footer custom message -->
            <div class="evda-section-divider">
                <h3 class="ev-section-title evda-section-title-0">📌 <?php esc_html_e( 'Letter Footer Message', 'employee-verification-document-authentication' ); ?></h3>
                <p class="evda-subtext">
                    <?php esc_html_e( 'This text appears at the very bottom of every letter, above the Verification ID strip. Use it for your office address, phone number, website, or any other contact info.', 'employee-verification-document-authentication' ); ?>
                </p>
                <textarea name="evda_letter_footer_message" rows="3" class="large-text"
                    class="evda-textarea-wide"
                    placeholder="e.g. Office: 123 Main Street, Karachi | Phone: +92-300-1234567 | www.yourcompany.com"><?php echo esc_textarea($footer_msg); ?></textarea>
                <p class="description evda-desc-mt">
                    <?php esc_html_e( 'Leave blank for no footer message. Each line you enter shows as a separate line in the footer.', 'employee-verification-document-authentication' ); ?>
                </p>
            </div>
<?php
                            break;
                        case 'id_cards':
                            EVDA_ID_Card::render_settings();
                            break;
                        case 'email':
                            ?>
            <div class="ev-ph-box"><strong><?php esc_html_e( 'Email Placeholders:', 'employee-verification-document-authentication' ); ?></strong><br><?php echo esc_html($email_ph); ?></div>
            <table class="form-table">
                <tr>
                    <th><?php esc_html_e( 'Enable Emails', 'employee-verification-document-authentication' ); ?></th>
                    <td>
                        <label><input type="checkbox" name="evda_email_enabled" value="1" <?php checked($email_on,1); ?>>
                        <?php esc_html_e( 'Auto-email employees when a letter is issued', 'employee-verification-document-authentication' ); ?></label>
                        <p class="description"><?php esc_html_e( 'Sent with WordPress wp_mail(). If emails don\'t arrive, install an SMTP plugin.', 'employee-verification-document-authentication' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Checks', 'employee-verification-document-authentication' ); ?></th>
                    <td>
                        <label>
                            <input type="hidden" name="evda_notify_on_check" value="0">
                            <input type="checkbox" name="evda_notify_on_check" value="1" <?php checked( EVDA_Notify::notify_on_check() ); ?>>
                            <?php esc_html_e( 'Tell employees when their document is checked', 'employee-verification-document-authentication' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( 'Off by default. Emails the employee when someone checks one of their documents on your verification page: at most one email per document per day, without the visitor\'s address. Checks by logged-in staff are not reported. Sent in the background by WordPress scheduled tasks; works even when letter emails above are off.', 'employee-verification-document-authentication' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'From Name', 'employee-verification-document-authentication' ); ?></th>
                    <td>
                        <input type="text" name="evda_email_from_name" class="regular-text" value="<?php echo esc_attr( $from_name ); ?>" placeholder="<?php echo esc_attr( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ); ?>">
                        <p class="description"><?php esc_html_e( 'Leave empty to use the site name.', 'employee-verification-document-authentication' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'From Address', 'employee-verification-document-authentication' ); ?></th>
                    <td>
                        <input type="email" name="evda_email_from_address" class="regular-text" value="<?php echo esc_attr( $from_addr ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>">
                        <p class="description"><?php esc_html_e( 'Leave empty to use the site admin email. For reliable delivery use an address on your own website domain, for example hr@yourcompany.com.', 'employee-verification-document-authentication' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th>🎓 <?php esc_html_e( 'Internship Subject', 'employee-verification-document-authentication' ); ?></th>
                    <td><input type="text" name="evda_email_subject_internship" class="large-text" value="<?php echo esc_attr($si); ?>"></td>
                </tr>
                <tr>
                    <th>🎓 <?php esc_html_e( 'Internship Body', 'employee-verification-document-authentication' ); ?></th>
                    <td>
                        <textarea name="evda_email_body_internship" rows="7" class="large-text"><?php echo esc_textarea($bi); ?></textarea>
                        <p class="description"><?php esc_html_e( 'Leave blank to use the built-in default.', 'employee-verification-document-authentication' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th>💼 <?php esc_html_e( 'Experience Subject', 'employee-verification-document-authentication' ); ?></th>
                    <td><input type="text" name="evda_email_subject_experience" class="large-text" value="<?php echo esc_attr($se); ?>"></td>
                </tr>
                <tr>
                    <th>💼 <?php esc_html_e( 'Experience Body', 'employee-verification-document-authentication' ); ?></th>
                    <td>
                        <textarea name="evda_email_body_experience" rows="7" class="large-text"><?php echo esc_textarea($be); ?></textarea>
                    </td>
                </tr>
            </table>

            <h3 class="ev-section-title evda-section-title-28">🎨 <?php esc_html_e( 'Email Template Colors', 'employee-verification-document-authentication' ); ?></h3>
            <p class="evda-email-subtext">
                <?php esc_html_e( 'Customize the colors used in the HTML email sent to employees when a letter is issued.', 'employee-verification-document-authentication' ); ?>
            </p>
            <table class="form-table">
                <?php
                $email_color_fields = array(
                    'evda_email_color_header'   => array( $ec_header,   __( 'Header Background', 'employee-verification-document-authentication' ), __( 'Background color of the email header bar', 'employee-verification-document-authentication' ) ),
                    'evda_email_color_title_bg' => array( $ec_title_bg, __( 'Title Bar Background', 'employee-verification-document-authentication' ), __( 'Background of the "Letter Issued" heading bar', 'employee-verification-document-authentication' ) ),
                    'evda_email_color_title_tx' => array( $ec_title_tx, __( 'Title Bar Text & Border', 'employee-verification-document-authentication' ), __( 'Text color of the heading and the bottom border', 'employee-verification-document-authentication' ) ),
                    'evda_email_color_button'   => array( $ec_button,   __( 'Verify Button', 'employee-verification-document-authentication' ), __( 'Background color of the "Verify This Letter" button', 'employee-verification-document-authentication' ) ),
                    'evda_email_color_bg'       => array( $ec_bg,       __( 'Email Background', 'employee-verification-document-authentication' ), __( 'Outer background behind the email card', 'employee-verification-document-authentication' ) ),
                    'evda_email_color_text'     => array( $ec_text,     __( 'Body Text', 'employee-verification-document-authentication' ), __( 'Main body text color', 'employee-verification-document-authentication' ) ),
                );
                foreach ($email_color_fields as $name => [$val, $label, $desc]) : ?>
                <tr>
                    <th class="evda-th-200-dyn"><?php echo esc_html($label); ?></th>
                    <td>
                        <div class="evda-color-row-email">
                            <input type="color" name="<?php echo esc_attr($name); ?>"
                                value="<?php echo esc_attr($val); ?>"
                                class="evda-color-swatch-email">
                            <input type="text" name="<?php echo esc_attr($name); ?>_hex"
                                value="<?php echo esc_attr($val); ?>"
                                class="evda-hex-field-email evda-hex-sibling">
                            <span class="evda-color-label-desc"><?php echo esc_html($desc); ?></span>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table>

            <h3 class="ev-section-title evda-section-title-28">📤 <?php esc_html_e( 'Send Test Email', 'employee-verification-document-authentication' ); ?></h3>
            <table class="form-table">
                <tr>
                    <th><?php esc_html_e( 'Test Recipient', 'employee-verification-document-authentication' ); ?></th>
                    <td>
                        <input type="email" id="ev-test-email-addr" class="regular-text" placeholder="test@example.com">
                        <button type="button" class="button button-primary evda-test-email-btn" id="ev-send-test-email">📤 <?php esc_html_e( 'Send Test Email', 'employee-verification-document-authentication' ); ?></button>
                        <span id="ev-test-email-result" class="evda-test-email-result"></span>
                        <p class="description"><?php esc_html_e( 'Sends a test email with your current color settings so you can see how it looks in an inbox.', 'employee-verification-document-authentication' ); ?></p>
                    </td>
                </tr>
            </table>
<?php
                            break;
                        case 'custom_fields':
                            self::render_custom_fields_tab( $cf_defs );
                            break;
                        case 'advanced':
                            ?>
            <p class="evda-cf-moved">
                <?php esc_html_e( 'Custom employee fields have moved to their own tab.', 'employee-verification-document-authentication' ); ?>
                <a href="<?php echo esc_url( self::url( 'custom_fields' ) ); ?>"><?php esc_html_e( 'Open Custom Fields', 'employee-verification-document-authentication' ); ?></a>
            </p>
            <h2><?php esc_html_e( 'Privacy', 'employee-verification-document-authentication' ); ?></h2>
                <table class="form-table">
                    <tr>
                        <th><label for="evda-verification-log-days"><?php esc_html_e( 'Keep public verification log for', 'employee-verification-document-authentication' ); ?></label></th>
                        <td>
                            <input type="number" class="small-text" min="1" max="<?php echo absint( EVDA_Privacy::max_verification_log_days() ); ?>" name="evda_verification_log_days" id="evda-verification-log-days" value="<?php echo absint( EVDA_Privacy::verification_log_days() ); ?>"> <?php esc_html_e( 'days', 'employee-verification-document-authentication' ); ?>
                            <p class="description">
                                <?php
                                /* translators: %d: maximum number of days */
                                printf( esc_html__( 'Each public check of a letter or employee is logged with its time, result, referring website and a one-way hash of the visitor\'s IP address. Older entries are deleted every day. Maximum %d days.', 'employee-verification-document-authentication' ), absint( EVDA_Privacy::max_verification_log_days() ) );
                                ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th class="evda-settings-th-top"><?php esc_html_e( 'Personal data erasure requests', 'employee-verification-document-authentication' ); ?></th>
                        <td>
                            <label style="display:block;margin-bottom:6px;"><input type="radio" name="evda_privacy_erase_mode" value="retain" <?php checked( EVDA_Privacy::erase_mode(), 'retain' ); ?>> <?php esc_html_e( 'Keep employee records and letters, and report that they were kept (recommended: issued letters stay verifiable)', 'employee-verification-document-authentication' ); ?></label>
                            <label style="display:block;"><input type="radio" name="evda_privacy_erase_mode" value="anonymise" <?php checked( EVDA_Privacy::erase_mode(), 'anonymise' ); ?>> <?php esc_html_e( 'Anonymise: remove email, photo, father name, ID number, date of birth and custom field values, and archive the employee. Name, employment details and letters are kept.', 'employee-verification-document-authentication' ); ?></label>
                            <p class="description">
                                <?php esc_html_e( 'Employees are matched by their email address.', 'employee-verification-document-authentication' ); ?>
                                <a href="<?php echo esc_url( admin_url( 'export-personal-data.php' ) ); ?>"><?php esc_html_e( 'Export Personal Data', 'employee-verification-document-authentication' ); ?></a> |
                                <a href="<?php echo esc_url( admin_url( 'erase-personal-data.php' ) ); ?>"><?php esc_html_e( 'Erase Personal Data', 'employee-verification-document-authentication' ); ?></a> |
                                <a href="<?php echo esc_url( admin_url( 'options-privacy.php?tab=policyguide' ) ); ?>"><?php esc_html_e( 'Suggested privacy policy text', 'employee-verification-document-authentication' ); ?></a>
                            </p>
                        </td>
                    </tr>
                </table>
            <h2 class="evda-section-mt"><?php esc_html_e( 'Data safety', 'employee-verification-document-authentication' ); ?></h2>
            <table class="form-table">
                <tr>
                    <th class="evda-settings-th-top">🛡️ <?php esc_html_e( 'Data Safety', 'employee-verification-document-authentication' ); ?></th>
                    <td>
                        <label class="ev-search-opt evda-keep-data-opt">
                            <input type="checkbox" name="evda_delete_data_on_uninstall" id="evda-delete-data-on-uninstall" value="1"
                                <?php checked( $delete_data, 1 ); ?>>
                            <span class="ev-search-label">
                                <strong><?php esc_html_e( 'Delete all plugin data when the plugin is deleted', 'employee-verification-document-authentication' ); ?></strong>
                                <small><?php esc_html_e( 'Leave this unticked to keep your employees, documents and settings if the plugin is ever deleted. This is the safe default: issued letters stay verifiable after you reinstall. Tick it only if you want a complete, permanent removal.', 'employee-verification-document-authentication' ); ?></small>
                            </span>
                        </label>
                        <?php if ( $delete_data ) : ?>
                            <p class="description" style="color:#b32d2e;font-weight:600;">
                                <?php esc_html_e( 'Warning: deleting the plugin will permanently erase every employee, every issued document and all settings. Printed verification IDs and QR codes will stop working.', 'employee-verification-document-authentication' ); ?>
                            </p>
                        <?php endif; ?>
                    </td>
                </tr>
            </table>
<?php
                            break;
                        default:
                            ?>
            <table class="form-table">
                <tr>
                    <th><?php esc_html_e( 'Company Logo', 'employee-verification-document-authentication' ); ?></th>
                    <td>
                        <input type="hidden" name="evda_company_logo" id="ev-settings-logo-id" value="<?php echo absint( $logo_id ); ?>">
                        <button type="button" class="button" id="ev-upload-logo">📷 <?php esc_html_e( 'Upload / Change Logo', 'employee-verification-document-authentication' ); ?></button>
                        <?php if ( $logo_url ) : ?>
                            <?php // Same id and style as the preview admin.js inserts, so picking a new logo replaces this one. ?>
                            <img id="ev-logo-preview" src="<?php echo esc_url( $logo_url ); ?>" alt="<?php esc_attr_e( 'Current company logo', 'employee-verification-document-authentication' ); ?>" style="max-height:60px;max-width:220px;display:block;margin-top:8px;">
                        <?php elseif ( $logo_id ) : ?>
                            <p class="description" style="color:#b32d2e;"><?php esc_html_e( 'The saved logo can no longer be found in the Media Library. Please choose it again.', 'employee-verification-document-authentication' ); ?></p>
                        <?php endif; ?>
                        <p class="description"><?php esc_html_e( 'Appears in all generated letters and on verification results.', 'employee-verification-document-authentication' ); ?></p>
                    </td>
                </tr>
                <?php EVDA_People::render_setting(); // 2.2.0 ?>
                <tr>
                    <th><?php esc_html_e( 'Employee Verification Page', 'employee-verification-document-authentication' ); ?></th>
                    <td>
                        <?php wp_dropdown_pages(array('name'=>'evda_employee_verification_page','selected'=>absint($emp_page_id),'show_option_none'=>esc_html__( 'Select a page', 'employee-verification-document-authentication' ),'option_none_value'=>0)); ?>
                        <p class="description"><?php
                        /* translators: %s: shortcode */
                        printf( esc_html__( 'Page containing the %s shortcode, or the matching block or Elementor widget.', 'employee-verification-document-authentication' ), '<code>[evda_employee_verification]</code>' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Document Verification Page', 'employee-verification-document-authentication' ); ?></th>
                    <td>
                        <?php wp_dropdown_pages(array('name'=>'evda_document_verification_page','selected'=>absint($doc_page_id),'show_option_none'=>esc_html__( 'Select a page', 'employee-verification-document-authentication' ),'option_none_value'=>0)); ?>
                        <p class="description"><?php
                        /* translators: %s: shortcode */
                        printf( esc_html__( 'Page containing the %s shortcode, or the matching block or Elementor widget.', 'employee-verification-document-authentication' ), '<code>[evda_document_verification]</code>' ); ?></p>
                    </td>
                </tr>
            </table>
<?php
                    }
                    ?>
                    <?php submit_button( __( 'Save Changes', 'employee-verification-document-authentication' ) ); ?>
                </form>
                <?php if ( 'letters' === $tab ) : ?>
                    <div class="evda-other-letters-section" id="evda-other-letters">
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;">
                    <h2 style="margin:0;"><?php esc_html_e( 'Other Letter Types', 'employee-verification-document-authentication' ); ?></h2>
                    <div style="display:flex;gap:10px;align-items:center;">
                        <button type="button" class="button" id="evda-reseed-templates-btn"
                                title="<?php esc_attr_e( 'Restore the default templates and email text for the included letter types. Letter types you created and your other settings are not changed.', 'employee-verification-document-authentication' ); ?>">
                            🔄 <?php esc_html_e( 'Reset Templates to Default', 'employee-verification-document-authentication' ); ?>
                        </button>
                        <button type="button" class="button button-primary" id="evda-add-letter-type-btn">
                            ➕ <?php esc_html_e( 'Add New Letter Type', 'employee-verification-document-authentication' ); ?>
                        </button>
                    </div>
                </div>
                <p style="color:#555;margin-bottom:16px;">
                    <?php esc_html_e( 'Add and edit letter types here. Active types appear in the "Other Letters" menu on the Employees page.', 'employee-verification-document-authentication' ); ?>
                </p>

                <?php
                $other_types    = EVDA_LetterTypes::get_all();
                $builtin_labels = array(
                    'internship' => __( 'Internship Completion Letter (built-in)', 'employee-verification-document-authentication' ),
                    'experience' => __( 'Experience Letter (built-in)', 'employee-verification-document-authentication' ),
                );
                ?>
                <table class="wp-list-table widefat fixed striped evda-letter-types-table">
                    <thead>
                        <tr>
                            <th style="width:28%;"><?php esc_html_e( 'Letter Name', 'employee-verification-document-authentication' ); ?></th>
                            <th style="width:12%;"><?php esc_html_e( 'Slug', 'employee-verification-document-authentication' ); ?></th>
                            <th style="width:10%;"><?php esc_html_e( 'Status', 'employee-verification-document-authentication' ); ?></th>
                            <th style="width:14%;"><?php esc_html_e( 'Multiple?', 'employee-verification-document-authentication' ); ?></th>
                            <th style="width:20%;"><?php esc_html_e( 'Extra Fields', 'employee-verification-document-authentication' ); ?></th>
                            <th style="width:16%;"><?php esc_html_e( 'Actions', 'employee-verification-document-authentication' ); ?></th>
                        </tr>
                    </thead>
                    <tbody id="evda-letter-types-list">
                        <?php foreach ( $builtin_labels as $slug => $label ) : ?>
                        <tr>
                            <td><strong><?php echo esc_html( $label ); ?></strong></td>
                            <td><code><?php echo esc_html( $slug ); ?></code></td>
                            <td><span class="evda-filter-badge"><?php esc_html_e( 'Active', 'employee-verification-document-authentication' ); ?></span></td>
                            <td><?php esc_html_e( 'No', 'employee-verification-document-authentication' ); ?></td>
                            <td>-</td>
                            <td><em style="color:#888;"><?php esc_html_e( 'Built-in', 'employee-verification-document-authentication' ); ?></em></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php foreach ( $other_types as $lt ) : ?>
                        <tr id="evda-lt-row-<?php echo esc_attr( $lt['slug'] ); ?>">
                            <td><strong><?php echo esc_html( $lt['name'] ); ?></strong>
                                <?php if ( ! empty( $lt['description'] ) ) : ?>
                                <br><small style="color:#888;"><?php echo esc_html( $lt['description'] ); ?></small>
                                <?php endif; ?>
                            </td>
                            <td><code><?php echo esc_html( $lt['slug'] ); ?></code></td>
                            <td>
                                <span class="evda-filter-badge <?php echo $lt['status'] === 'active' ? '' : 'evda-filter-badge--inactive'; ?>">
                                    <?php echo $lt['status'] === 'active' ? esc_html__( 'Active', 'employee-verification-document-authentication' ) : esc_html__( 'Inactive', 'employee-verification-document-authentication' ); ?>
                                </span>
                            </td>
                            <td><?php echo ! empty( $lt['allow_multiple'] ) ? esc_html__( 'Yes', 'employee-verification-document-authentication' ) : esc_html__( 'No', 'employee-verification-document-authentication' ); ?></td>
                            <td>
                                <?php if ( ! empty( $lt['extra_fields'] ) ) : ?>
                                    <?php foreach ( $lt['extra_fields'] as $ef ) : ?>
                                        <span style="display:inline-block;background:#f0f0f1;padding:2px 7px;border-radius:4px;font-size:11px;margin:2px;">
                                            <?php echo esc_html( $ef['label'] ); ?>
                                            <?php echo $ef['required'] ? '<sup style="color:red;">*</sup>' : ''; ?>
                                        </span>
                                    <?php endforeach; ?>
                                <?php else : ?>
                                    <em style="color:#aaa;"><?php esc_html_e( 'None', 'employee-verification-document-authentication' ); ?></em>
                                <?php endif; ?>
                            </td>
                            <td>
                                <button type="button" class="button button-small evda-edit-lt-btn"
                                        data-lt="<?php echo esc_attr( wp_json_encode( $lt ) ); ?>">
                                    ✏️ <?php esc_html_e( 'Edit', 'employee-verification-document-authentication' ); ?>
                                </button>
                                <button type="button" class="button button-small button-link-delete evda-delete-lt-btn"
                                        data-slug="<?php echo esc_attr( $lt['slug'] ); ?>"
                                        data-name="<?php echo esc_attr( $lt['name'] ); ?>">
                                    🗑 <?php esc_html_e( 'Delete', 'employee-verification-document-authentication' ); ?>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if ( empty( $other_types ) ) : ?>
                        <tr id="evda-lt-empty-row">
                            <td colspan="6" style="text-align:center;color:#888;padding:20px;">
                                <?php esc_html_e( 'No custom letter types yet. Click "Add New Letter Type" to create one.', 'employee-verification-document-authentication' ); ?>
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
                </div>
                    <form id="evda-preview-form" method="post" target="_blank" action="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" style="display:none;">
                        <input type="hidden" name="action" value="evda_preview_template">
                        <input type="hidden" name="nonce" value="<?php echo esc_attr( wp_create_nonce( 'evda_admin_nonce' ) ); ?>">
                    </form>
                <?php endif; ?>
                <?php if ( 'advanced' === $tab ) : ?>
                                <!-- One-click fix for existing letters -->
            <div class="evda-warning-box">
                <strong>⚙️ <?php esc_html_e( 'Migrate Old Letters to Live Rendering', 'employee-verification-document-authentication' ); ?></strong>
                <p class="evda-warning-text">
                    <?php esc_html_e( 'Letters generated before v1.1.4 were saved as static HTML files that don\'t update when you change settings. Click the button below to convert them to live rendering. After that, every letter uses your current settings (typography, signature, footer and so on).', 'employee-verification-document-authentication' ); ?>
                </p>
                <button type="button" class="button button-primary" id="ev-patch-letters">⚡ <?php esc_html_e( 'Convert to Live Rendering', 'employee-verification-document-authentication' ); ?></button>
                <span id="ev-patch-result" class="evda-patch-result"></span>
            </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php if ( 'letters' === $tab ) : ?>
                <div id="evda-lt-modal" style="display:none;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,.6);z-index:99999;overflow-y:auto;">
            <div style="background:#fff;border-radius:8px;max-width:740px;width:96%;margin:40px auto;padding:30px 32px;box-shadow:0 8px 32px rgba(0,0,0,.2);position:relative;">
                <button type="button" id="evda-lt-modal-close" style="position:absolute;top:14px;right:16px;background:none;border:none;font-size:22px;cursor:pointer;color:#888;">&times;</button>
                <h2 id="evda-lt-modal-heading" style="margin:0 0 20px;font-size:18px;"><?php esc_html_e( 'Add New Letter Type', 'employee-verification-document-authentication' ); ?></h2>
                <input type="hidden" id="evda-lt-is-edit" value="0">

                <table class="form-table" style="margin:0;">
                    <tr>
                        <th style="width:170px;"><?php esc_html_e( 'Letter Name', 'employee-verification-document-authentication' ); ?> <span style="color:red;">*</span></th>
                        <td><input type="text" id="evda-lt-name" class="large-text" placeholder="<?php esc_attr_e( 'e.g. Salary Certificate', 'employee-verification-document-authentication' ); ?>"></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Slug', 'employee-verification-document-authentication' ); ?> <span style="color:red;">*</span></th>
                        <td>
                            <input type="text" id="evda-lt-slug" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. salary_certificate', 'employee-verification-document-authentication' ); ?>">
                            <p class="description"><?php esc_html_e( 'Auto-generated from name. Lowercase, numbers, underscores only. Cannot be changed after creation.', 'employee-verification-document-authentication' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Description', 'employee-verification-document-authentication' ); ?></th>
                        <td><textarea id="evda-lt-description" rows="2" class="large-text"></textarea></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Status', 'employee-verification-document-authentication' ); ?></th>
                        <td>
                            <select id="evda-lt-status">
                                <option value="active"><?php esc_html_e( 'Active (visible in Other Letters dropdown)', 'employee-verification-document-authentication' ); ?></option>
                                <option value="inactive"><?php esc_html_e( 'Inactive (hidden)', 'employee-verification-document-authentication' ); ?></option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Validity', 'employee-verification-document-authentication' ); ?></th>
                        <td>
                            <input type="number" id="evda-lt-validity" min="0" max="36500" class="small-text" value="0"> <?php esc_html_e( 'days (0 = never expires)', 'employee-verification-document-authentication' ); ?>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Allow Multiple', 'employee-verification-document-authentication' ); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" id="evda-lt-allow-multiple" value="1" checked>
                                <?php esc_html_e( 'Allow issuing multiple letters of this type to the same employee', 'employee-verification-document-authentication' ); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th style="vertical-align:top;padding-top:14px;"><?php esc_html_e( 'Letter Template', 'employee-verification-document-authentication' ); ?></th>
                        <td>
                            <?php self::placeholder_picker( 'evda-lt-template' ); ?>
                            <textarea id="evda-lt-template" rows="12" class="large-text evda-salutation-check" data-slug="__editor" style="font-family:monospace;font-size:13px;line-height:1.6;"></textarea>
                            <p><button type="button" class="button evda-preview-btn" data-type="__editor">👁 <?php esc_html_e( 'Preview with sample data', 'employee-verification-document-authentication' ); ?></button>
                            <span class="description"><?php esc_html_e( 'Uses the text in this window. Save the letter type first if you have just added new extra fields.', 'employee-verification-document-authentication' ); ?></span></p>
                            <p class="description">
                                <strong><?php esc_html_e( 'Available placeholders:', 'employee-verification-document-authentication' ); ?></strong><br>
                                <code>{employee_name}</code> <code>{employee_id}</code> <code>{father_name}</code> <code>{cnic}</code>
                                <code>{position}</code> <code>{department}</code> <code>{company}</code>
                                <code>{joining_date}</code> <code>{leaving_date}</code> <code>{issue_date}</code>
                                <code>{verification_id}</code> <code>{reference_no}</code> <code>{tasks_section}</code> <code>{custom_fields}</code><br>
                                <em><?php esc_html_e( 'Extra fields you define below also become placeholders, e.g. {salary}, {bank_name}', 'employee-verification-document-authentication' ); ?></em>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="evda-lt-opening"><?php esc_html_e( 'Opening line', 'employee-verification-document-authentication' ); ?></label></th>
                        <td>
                            <input type="text" id="evda-lt-opening" class="large-text evda-opening-input" data-slug="__editor">
                            <p class="description"><?php esc_html_e( 'Printed above the letter text. Leave empty for none.', 'employee-verification-document-authentication' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="evda-lt-closing"><?php esc_html_e( 'Closing line', 'employee-verification-document-authentication' ); ?></label></th>
                        <td>
                            <input type="text" id="evda-lt-closing" class="large-text evda-closing-input" data-slug="__editor">
                            <p class="description"><?php esc_html_e( 'Printed above the signature when the signature is switched on. Leave empty for none.', 'employee-verification-document-authentication' ); ?></p>
                        </td>
                    </tr>
                    <tr class="evda-salutation-warning evda-hidden" data-slug="__editor">
                        <td colspan="2">
                            <div class="notice notice-warning inline"><p>
                                <span class="evda-salutation-warning-text"></span>
                                <button type="button" class="button button-small evda-salutation-fix" data-slug="__editor"><?php esc_html_e( 'Remove the duplicate line', 'employee-verification-document-authentication' ); ?></button>
                            </p></div>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="evda-lt-reference"><?php esc_html_e( 'Reference number pattern', 'employee-verification-document-authentication' ); ?></label></th>
                        <td>
                            <input type="text" id="evda-lt-reference" class="regular-text code" maxlength="<?php echo absint( EVDA_Reference::MAX_LENGTH ); ?>" placeholder="<?php echo esc_attr( EVDA_Reference::SUGGESTED ); ?>">
                            <p class="description"><?php esc_html_e( 'Optional, for example {TYPE}-{YYYY}-{SEQ:4}. Leave empty for no reference numbers. Placeholders are explained under Settings > Letters.', 'employee-verification-document-authentication' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Email Subject', 'employee-verification-document-authentication' ); ?></th>
                        <td><input type="text" id="evda-lt-email-subject" class="large-text" placeholder="<?php esc_attr_e( 'Your {letter_type} from {company}', 'employee-verification-document-authentication' ); ?>"></td>
                    </tr>
                    <tr>
                        <th style="vertical-align:top;padding-top:14px;"><?php esc_html_e( 'Email Body', 'employee-verification-document-authentication' ); ?></th>
                        <td><textarea id="evda-lt-email-body" rows="6" class="large-text" placeholder="<?php esc_attr_e( 'Dear {employee_name}, ...', 'employee-verification-document-authentication' ); ?>"></textarea></td>
                    </tr>
                </table>

                <!-- Extra Fields Section -->
                <div style="margin-top:24px;padding:20px;background:#f8f9fa;border:1px solid #e0e8f5;border-radius:6px;">
                    <h3 style="margin:0 0 8px;font-size:15px;color:#1d2327;"><?php esc_html_e( 'Extra Fields', 'employee-verification-document-authentication' ); ?></h3>
                    <p style="color:#555;font-size:13px;margin:0 0 14px;">
                        <?php esc_html_e( 'Fields shown to the admin when generating this letter. Each field key becomes a {placeholder} in the template above.', 'employee-verification-document-authentication' ); ?>
                    </p>
                    <table class="widefat" style="margin-bottom:10px;background:#fff;">
                        <thead>
                            <tr>
                                <th style="width:22%;"><?php esc_html_e( 'Key (→ {placeholder})', 'employee-verification-document-authentication' ); ?></th>
                                <th style="width:28%;"><?php esc_html_e( 'Label (shown to admin)', 'employee-verification-document-authentication' ); ?></th>
                                <th style="width:20%;"><?php esc_html_e( 'Input Type', 'employee-verification-document-authentication' ); ?></th>
                                <th style="width:15%;text-align:center;"><?php esc_html_e( 'Required', 'employee-verification-document-authentication' ); ?></th>
                                <th style="width:15%;"></th>
                            </tr>
                        </thead>
                        <tbody id="evda-lt-ef-rows">
                            <!-- Rows injected by JS -->
                        </tbody>
                    </table>
                    <button type="button" class="button" id="evda-lt-add-ef">
                        ➕ <?php esc_html_e( 'Add Field', 'employee-verification-document-authentication' ); ?>
                    </button>
                </div>

                <!-- Action Buttons -->
                <div style="display:flex;align-items:center;gap:12px;margin-top:24px;padding-top:18px;border-top:1px solid #eee;">
                    <button type="button" id="evda-lt-save-btn" class="button button-primary" style="padding:8px 28px;font-size:14px;">
                        💾 <?php esc_html_e( 'Save Letter Type', 'employee-verification-document-authentication' ); ?>
                    </button>
                    <button type="button" id="evda-lt-modal-cancel" class="button" style="padding:8px 18px;">
                        <?php esc_html_e( 'Cancel', 'employee-verification-document-authentication' ); ?>
                    </button>
                    <span id="evda-lt-save-result" style="font-size:13px;flex:1;"></span>
                </div>
            </div>
        </div>
        <?php endif; ?>
        <?php
    }

    /**
     * Rich text editor for a letter template, with a placeholder picker and a preview
     * button. The content stays compatible with plain-text templates: paragraphs are
     * stored as blank lines, as before.
     *
     * @param string $slug    Letter type slug.
     * @param string $content Template text.
     */
    public static function template_editor( $slug, $content ) {
        $id = 'evda_tpl_' . $slug;
        self::placeholder_picker( $id, $slug );
        wp_editor(
            $content,
            $id,
            array(
                'textarea_name' => 'evda_letter_template_' . $slug,
                'textarea_rows' => 14,
                'media_buttons' => false,
                'wpautop'       => true,
                'editor_class'  => 'evda-template-textarea evda-salutation-check',
                'tinymce'       => array(
                    'toolbar1' => 'bold,italic,underline,bullist,numlist,alignleft,aligncenter,alignright,link,unlink,undo,redo',
                    'toolbar2' => '',
                ),
                'quicktags'     => array( 'buttons' => 'strong,em,ul,ol,li,link,close' ),
            )
        );
        ?>
        <p>
            <button type="button" class="button evda-preview-btn" data-type="<?php echo esc_attr( $slug ); ?>">👁 <?php esc_html_e( 'Preview with sample data', 'employee-verification-document-authentication' ); ?></button>
            <span class="description"><?php esc_html_e( 'Opens in a new tab and uses what is on this screen now, including unsaved changes to the styling below. Nothing is saved or issued.', 'employee-verification-document-authentication' ); ?></span>
        </p>
        <?php
    }

    /** Buttons that insert placeholders into the template editor with the given id. */
    public static function placeholder_picker( $editor_id, $slug = '' ) {
        $groups = array(
            __( 'Employee', 'employee-verification-document-authentication' ) => array( '{employee_name}', '{employee_id}', '{father_name}', '{cnic}', '{date_of_birth}', '{position}', '{department}' ),
            __( 'Dates', 'employee-verification-document-authentication' )    => array( '{joining_date}', '{leaving_date}', '{intern_start}', '{intern_end}', '{issue_date}' ),
            __( 'Letter', 'employee-verification-document-authentication' )   => array( '{company}', '{verification_id}', '{reference_no}', '{tasks_section}', '{custom_fields}' ),
        );
        ?>
        <div class="evda-ph-picker" data-editor="<?php echo esc_attr( $editor_id ); ?>">
            <strong><?php esc_html_e( 'Insert placeholder:', 'employee-verification-document-authentication' ); ?></strong>
            <?php foreach ( $groups as $group_label => $placeholders ) : ?>
                <span class="evda-ph-group">
                    <span class="evda-ph-group-label"><?php echo esc_html( $group_label ); ?>:</span>
                    <?php foreach ( $placeholders as $ph ) : ?>
                        <button type="button" class="button button-small evda-ph-insert" data-ph="<?php echo esc_attr( $ph ); ?>"><?php echo esc_html( $ph ); ?></button>
                    <?php endforeach; ?>
                </span>
            <?php endforeach; ?>
            <span class="evda-ph-group evda-ph-extra"></span>
        </div>
        <?php
    }
}
