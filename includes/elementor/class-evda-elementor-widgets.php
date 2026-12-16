<?php
/**
 * Elementor widgets for the two verification forms (1.9.6). Loaded only when
 * Elementor 3.5 or later is active (EVDA_Blocks::load_elementor_classes()).
 *
 * @package EmployeeVerification
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Shared base: one switch (show the search form) and one list (details to show),
 * the same options as the shortcode attributes show_form and fields.
 */
abstract class EVDA_Elementor_Verification_Widget extends \Elementor\Widget_Base {

    /** Shortcode tag this widget runs. */
    abstract protected function evda_tag();

    public function get_categories() {
        return array( 'general' );
    }

    public function get_style_depends() {
        return array( 'evda-public' );
    }

    protected function register_controls() {
        $this->start_controls_section( 'evda_content', array(
            'label' => __( 'Verification form', 'employee-verification-document-authentication' ),
            'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
        ) );

        $this->add_control( 'show_form', array(
            'label'        => __( 'Show the search form', 'employee-verification-document-authentication' ),
            'type'         => \Elementor\Controls_Manager::SWITCHER,
            'label_on'     => __( 'Yes', 'employee-verification-document-authentication' ),
            'label_off'    => __( 'No', 'employee-verification-document-authentication' ),
            'return_value' => 'yes',
            'default'      => 'yes',
        ) );

        $this->add_control( 'fields', array(
            'label'       => __( 'Details to show', 'employee-verification-document-authentication' ),
            'type'        => \Elementor\Controls_Manager::SELECT2,
            'multiple'    => true,
            'label_block' => true,
            'options'     => EVDA_Blocks::field_options( $this->evda_tag() ),
            'default'     => array(),
            'description' => __( 'Leave empty to show every detail allowed in Employee Verify > Settings > Verification. You can hide details here, never show more than the settings allow.', 'employee-verification-document-authentication' ),
        ) );

        $this->add_control( 'evda_page_note', array(
            'type'            => \Elementor\Controls_Manager::RAW_HTML,
            'raw'             => esc_html__( 'Headings, button texts and colours follow the plugin settings. Choose this page in Employee Verify > Settings > General so verification links and QR codes open it.', 'employee-verification-document-authentication' ),
            'content_classes' => 'elementor-panel-alert elementor-panel-alert-info',
        ) );

        $this->end_controls_section();
    }

    protected function render() {
        $settings  = $this->get_settings_for_display();
        $show_form = ! isset( $settings['show_form'] ) || 'yes' === $settings['show_form'];
        $fields    = isset( $settings['fields'] ) ? (array) $settings['fields'] : array();
        echo EVDA_Blocks::render_for_elementor( $this->evda_tag(), $show_form, $fields ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shortcode output is escaped in its template
    }
}

class EVDA_Elementor_Document_Widget extends EVDA_Elementor_Verification_Widget {

    protected function evda_tag() {
        return EVDA_Blocks::DOCUMENT;
    }

    public function get_name() {
        return 'evda_document_verification';
    }

    public function get_title() {
        return __( 'Document Verification', 'employee-verification-document-authentication' );
    }

    public function get_icon() {
        return 'eicon-check-circle';
    }

    public function get_keywords() {
        return array( 'verification', 'verify', 'document', 'letter', 'certificate', 'qr', 'evda' );
    }
}

class EVDA_Elementor_Employee_Widget extends EVDA_Elementor_Verification_Widget {

    protected function evda_tag() {
        return EVDA_Blocks::EMPLOYEE;
    }

    public function get_name() {
        return 'evda_employee_verification';
    }

    public function get_title() {
        return __( 'Employee Verification', 'employee-verification-document-authentication' );
    }

    public function get_icon() {
        return 'eicon-person';
    }

    public function get_keywords() {
        return array( 'verification', 'verify', 'employee', 'staff', 'lookup', 'evda' );
    }
}
