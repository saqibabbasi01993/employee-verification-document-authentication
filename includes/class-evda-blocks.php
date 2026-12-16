<?php
/**
 * Block editor blocks and Elementor widgets for the two verification forms (1.9.6).
 *
 * Both are thin wrappers: they build the same shortcode and run it through
 * do_shortcode(), so the result is exactly what [evda_document_verification] and
 * [evda_employee_verification] print (rule D14), including add-on output hooked to
 * do_shortcode_tag (the Pro file check). Verification URLs, QR codes, the chosen
 * verification page and every setting work the same with a block, a widget or a
 * shortcode.
 *
 * @package EmployeeVerification
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class EVDA_Blocks {

    const DOCUMENT = 'evda_document_verification';
    const EMPLOYEE = 'evda_employee_verification';

    public static function register_hooks() {
        add_action( 'init', array( __CLASS__, 'register_public_style' ), 5 );
        add_action( 'init', array( __CLASS__, 'register_blocks' ) );
        // Fires only when Elementor 3.5 or later is active.
        add_action( 'elementor/widgets/register', array( __CLASS__, 'register_elementor_widgets' ) );
    }

    /**
     * Registers the public stylesheet early, so blocks (block.json "style") and
     * Elementor widgets (get_style_depends) can depend on it. Same handle, file and
     * version as EVDA_Shortcodes::enqueue(); registering twice is harmless.
     */
    public static function register_public_style() {
        if ( ! wp_style_is( 'evda-public', 'registered' ) ) {
            wp_register_style( 'evda-public', EVDA_PLUGIN_URL . 'assets/css/public.css', array(), evda_asset_version( 'assets/css/public.css' ) );
        }
    }

    // =========================================================================
    // Shared
    // =========================================================================

    /**
     * Details each form can show, key => label (the shortcode "fields" values).
     *
     * @param string $tag Shortcode tag.
     * @return array
     */
    public static function field_options( $tag ) {
        return self::DOCUMENT === $tag ? EVDA_Shortcodes::document_result_fields() : EVDA_Lookup::all_result_fields();
    }

    /**
     * Runs the shortcode with the given options.
     *
     * @param string $tag       self::DOCUMENT or self::EMPLOYEE.
     * @param bool   $show_form Show the search form.
     * @param array  $fields    Detail keys to show; empty = every detail the settings allow.
     * @return string HTML.
     */
    public static function render_shortcode( $tag, $show_form, $fields ) {
        if ( ! in_array( $tag, array( self::DOCUMENT, self::EMPLOYEE ), true ) || ! shortcode_exists( $tag ) ) {
            return '';
        }
        $fields = array_values( array_intersect( array_keys( self::field_options( $tag ) ), array_map( 'sanitize_key', (array) $fields ) ) );
        $code   = '[' . $tag;
        if ( ! $show_form ) {
            $code .= ' show_form="no"';
        }
        if ( $fields ) {
            $code .= ' fields="' . implode( ',', $fields ) . '"';
        }
        return do_shortcode( $code . ']' );
    }

    /**
     * Note shown to editors (block editor preview, Elementor editor) when the form
     * prints nothing on its own, so the block or widget never looks broken.
     *
     * @param string $tag Shortcode tag.
     * @return string HTML.
     */
    public static function editor_note( $tag ) {
        if ( self::EMPLOYEE === $tag && ! EVDA_Lookup::employee_lookup_enabled() ) {
            $text = __( 'Employee lookup is switched off in Employee Verify > Settings > Verification. Visitors see nothing here.', 'employee-verification-document-authentication' );
        } elseif ( self::DOCUMENT === $tag ) {
            $text = __( 'Document verification (search form hidden). Visitors who open a verification link or scan a QR code see the result here.', 'employee-verification-document-authentication' );
        } else {
            $text = __( 'Employee verification (search form hidden). A result appears here only for searches sent from an employee verification form on another page.', 'employee-verification-document-authentication' );
        }
        return '<div class="evda-verify evda-editor-note"><p><em>' . esc_html( $text ) . '</em></p></div>';
    }

    /** Whether some HTML prints anything a visitor would see. */
    private static function is_blank( $html ) {
        return '' === trim( wp_strip_all_tags( (string) $html ) );
    }

    // =========================================================================
    // Block editor
    // =========================================================================

    public static function register_blocks() {
        if ( ! function_exists( 'register_block_type' ) ) {
            return;
        }
        wp_register_script(
            'evda-blocks',
            EVDA_PLUGIN_URL . 'assets/js/blocks.js',
            array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render', 'wp-data', 'wp-shortcode' ),
            evda_asset_version( 'assets/js/blocks.js' ),
            true
        );
        wp_register_style( 'evda-blocks-editor', EVDA_PLUGIN_URL . 'assets/css/blocks-editor.css', array( 'evda-public' ), evda_asset_version( 'assets/css/blocks-editor.css' ) );
        if ( function_exists( 'wp_set_script_translations' ) ) {
            wp_set_script_translations( 'evda-blocks', 'employee-verification-document-authentication', EVDA_PLUGIN_DIR . 'languages' );
        }

        $data = array(
            'documentFields' => self::options_for_js( self::DOCUMENT ),
            'employeeFields' => self::options_for_js( self::EMPLOYEE ),
            'documentPage'   => (int) get_option( 'evda_document_verification_page', 0 ),
            'employeePage'   => (int) get_option( 'evda_employee_verification_page', 0 ),
            'settingsUrl'    => admin_url( 'admin.php?page=evda-settings&tab=general' ),
        );
        wp_add_inline_script( 'evda-blocks', 'window.EVDA_BLOCKS = ' . wp_json_encode( $data ) . ';', 'before' );

        register_block_type( EVDA_PLUGIN_DIR . 'blocks/document-verification', array(
            'render_callback' => array( __CLASS__, 'render_document_block' ),
        ) );
        register_block_type( EVDA_PLUGIN_DIR . 'blocks/employee-verification', array(
            'render_callback' => array( __CLASS__, 'render_employee_block' ),
        ) );
    }

    /** Field options as a list of { value, label } for the editor script. */
    private static function options_for_js( $tag ) {
        $out = array();
        foreach ( self::field_options( $tag ) as $key => $label ) {
            $out[] = array( 'value' => $key, 'label' => $label );
        }
        return $out;
    }

    public static function render_document_block( $attributes ) {
        return self::render_block( self::DOCUMENT, (array) $attributes );
    }

    public static function render_employee_block( $attributes ) {
        return self::render_block( self::EMPLOYEE, (array) $attributes );
    }

    private static function render_block( $tag, $attributes ) {
        $show_form = ! isset( $attributes['showForm'] ) || (bool) $attributes['showForm'];
        $fields    = isset( $attributes['fields'] ) && is_array( $attributes['fields'] ) ? $attributes['fields'] : array();
        $html      = self::render_shortcode( $tag, $show_form, $fields );
        // The editor preview is a REST request (block renderer, needs edit rights).
        $preview   = defined( 'REST_REQUEST' ) && REST_REQUEST && current_user_can( 'edit_posts' );

        if ( self::is_blank( $html ) && ! $preview ) {
            return '';
        }
        if ( $preview && ( ! $show_form || self::is_blank( $html ) ) ) {
            // Without the form the preview would show only a heading: explain what visitors see.
            $html = ( self::is_blank( $html ) ? '' : $html ) . self::editor_note( $tag );
        }
        $wrapper = function_exists( 'get_block_wrapper_attributes' ) ? get_block_wrapper_attributes() : 'class="wp-block-evda"';
        return '<div ' . $wrapper . '>' . $html . '</div>';
    }

    // =========================================================================
    // Elementor
    // =========================================================================

    /** Loads the widget classes only when Elementor's base class exists. */
    private static function load_elementor_classes() {
        if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
            return false;
        }
        require_once EVDA_PLUGIN_DIR . 'includes/elementor/class-evda-elementor-widgets.php';
        return true;
    }

    /** Elementor 3.5 and later (`elementor/widgets/register`). */
    public static function register_elementor_widgets( $widgets_manager ) {
        if ( ! self::load_elementor_classes() || ! is_object( $widgets_manager ) || ! method_exists( $widgets_manager, 'register' ) ) {
            return;
        }
        $widgets_manager->register( new EVDA_Elementor_Document_Widget() );
        $widgets_manager->register( new EVDA_Elementor_Employee_Widget() );
    }

    /**
     * Output of an Elementor widget, with a note in the Elementor editor when the
     * form would print nothing.
     */
    public static function render_for_elementor( $tag, $show_form, $fields ) {
        $html    = self::render_shortcode( $tag, $show_form, $fields );
        $editing = class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->editor )
            && \Elementor\Plugin::$instance->editor->is_edit_mode();
        $preview = class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->preview )
            && \Elementor\Plugin::$instance->preview->is_preview_mode();
        if ( ( $editing || $preview ) && ( ! $show_form || self::is_blank( $html ) ) ) {
            // Inside the Elementor editor only: explain what visitors see.
            return ( self::is_blank( $html ) ? '' : $html ) . self::editor_note( $tag );
        }
        return self::is_blank( $html ) ? '' : $html;
    }
}
