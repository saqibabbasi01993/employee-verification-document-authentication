<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * The two public shortcodes and the public verification addresses.
 *
 * Shortcode names never change (rule D14): [evda_employee_verification] and
 * [evda_document_verification]. Every verification address ever printed keeps
 * working (rule D11): ?id=ID on the verification page, /?evda_verify_doc=ID and,
 * from 1.7.0, the optional /verify/ID/ address.
 *
 * Since 1.7.0 the markup lives in templates/ and can be overridden from a theme
 * (yourtheme/evda/verification-document.php and verification-employee.php).
 */
class EVDA_Shortcodes {

    /** Query variable used by the /verify/ID/ address. */
    const PRETTY_VAR = 'evda_vid';

    public function __construct() {
        add_shortcode('evda_employee_verification', array($this, 'sc_employee'));
        add_shortcode('evda_document_verification', array($this, 'sc_document'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue'));
        add_action('template_redirect', array($this, 'handle_fallback_verify_url'));
        add_filter('wp_robots', array($this, 'noindex_results'));

        // Optional /verify/ID/ addresses (1.7.0).
        add_action( 'init', array( __CLASS__, 'add_rewrite_rule' ) );
        add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
        add_filter( 'request', array( __CLASS__, 'route_pretty_request' ) );
        add_filter( 'redirect_canonical', array( __CLASS__, 'keep_pretty_url' ) );
    }

    // =========================================================================
    // /verify/ID/ addresses (1.7.0)
    // =========================================================================

    /** URL segment of the short addresses, for example "verify" in /verify/ID/. */
    public static function pretty_base() {
        /**
         * Filters the first part of the short verification address (/verify/ID/).
         * Change it only before any letter with a short address has been printed.
         *
         * @param string $base Default "verify".
         */
        $base = trim( (string) apply_filters( 'evda_pretty_url_base', 'verify' ), '/' );
        return '' === $base ? 'verify' : $base;
    }

    /** True when new verification links use /verify/ID/. */
    public static function pretty_urls_enabled() {
        return (bool) get_option( 'evda_pretty_urls', 0 ) && '' !== (string) get_option( 'permalink_structure' );
    }

    /**
     * The rule is registered for as long as short addresses have ever been switched on,
     * even after they are switched off again, so that printed letters keep working (D11).
     */
    public static function add_rewrite_rule() {
        if ( get_option( 'evda_pretty_urls', 0 ) || get_option( 'evda_pretty_urls_used', 0 ) ) {
            add_rewrite_rule( '^' . preg_quote( self::pretty_base(), '#' ) . '/([^/]+)/?$', 'index.php?' . self::PRETTY_VAR . '=$matches[1]', 'top' );
        }
    }

    public static function query_vars( $vars ) {
        $vars[] = self::PRETTY_VAR;
        return $vars;
    }

    /** /verify/ID/ shows the Document Verification page when one is chosen in Settings. */
    public static function route_pretty_request( $vars ) {
        if ( ! empty( $vars[ self::PRETTY_VAR ] ) ) {
            $page_id = (int) get_option( 'evda_document_verification_page' );
            if ( $page_id && 'publish' === get_post_status( $page_id ) ) {
                $vars['page_id'] = $page_id;
            }
        }
        return $vars;
    }

    /** WordPress must not "correct" a /verify/ID/ address to the page's own address. */
    public static function keep_pretty_url( $redirect ) {
        return get_query_var( self::PRETTY_VAR ) ? false : $redirect;
    }

    // =========================================================================
    // Assets and helpers
    // =========================================================================

    /**
     * Keeps individual verification results out of search engines.
     * The verification page itself stays indexable; only URLs carrying an ID are excluded.
     */
    public function noindex_results( $robots ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check
        if ( ( isset( $_GET['id'] ) || get_query_var( self::PRETTY_VAR ) ) && is_page() && (int) get_queried_object_id() === (int) get_option( 'evda_document_verification_page' ) ) {
            $robots['noindex'] = true;
        }
        return $robots;
    }

    /**
     * Handles verification links of the form /?evda_verify_doc=ID (and /verify/ID/
     * when no verification page is chosen).
     *
     * Letters carry this link when no Document Verification page had been chosen
     * in Settings at the time they were issued. If a page has been chosen since,
     * the visitor is sent there; otherwise the result is shown on a simple page,
     * so a printed QR code always leads somewhere useful.
     */
    public function handle_fallback_verify_url() {
        $pretty = (string) get_query_var( self::PRETTY_VAR );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public read-only lookup
        if ( ! isset( $_GET['evda_verify_doc'] ) && '' === $pretty ) {
            return;
        }
        $page_id = (int) get_option( 'evda_document_verification_page' );
        $has_page = $page_id && 'publish' === get_post_status( $page_id );
        if ( '' !== $pretty && $has_page ) {
            return; // Shown on the verification page itself (see route_pretty_request()).
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $vid = '' !== $pretty ? sanitize_text_field( rawurldecode( $pretty ) ) : sanitize_text_field( wp_unslash( $_GET['evda_verify_doc'] ) );

        if ( $has_page ) {
            wp_safe_redirect( add_query_arg( 'id', rawurlencode( $vid ), get_permalink( $page_id ) ), 302 );
            exit;
        }

        nocache_headers();
        header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
        header( 'X-Robots-Tag: noindex' );

        $css = EVDA_PLUGIN_URL . 'assets/css/public.css?ver=' . rawurlencode( evda_asset_version( 'assets/css/public.css' ) );
        echo '<!DOCTYPE html><html ' . get_language_attributes() . '><head>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core function returns escaped attributes
        echo '<meta charset="' . esc_attr( get_bloginfo( 'charset' ) ) . '">';
        echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
        echo '<meta name="robots" content="noindex">';
        echo '<title>' . esc_html( self::label( 'doc_heading' ) ) . ' - ' . esc_html( get_bloginfo( 'name' ) ) . '</title>';
        // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- standalone page rendered outside the theme
        echo '<link rel="stylesheet" href="' . esc_url( $css ) . '">';
        echo '</head><body class="evda-standalone">';
        echo '<main class="evda-standalone-main">';
        echo $this->sc_document( array( '_evda_fallback' => 1, '_evda_vid' => $vid ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shortcode output is escaped in the template
        echo '</main>';
        if ( self::$receipt_script ) {
            // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- standalone page rendered outside the theme
            echo '<script src="' . esc_url( EVDA_PLUGIN_URL . 'assets/js/receipt.js?ver=' . rawurlencode( evda_asset_version( 'assets/js/receipt.js' ) ) ) . '"></script>';
        }
        echo '</body></html>';
        exit;
    }

    /** Registers the public stylesheet; loads it only on pages that use a shortcode (1.7.0) or block (1.9.6). */
    public function enqueue() {
        wp_register_style( 'evda-public', EVDA_PLUGIN_URL . 'assets/css/public.css', array(), evda_asset_version( 'assets/css/public.css' ) );
        $post = is_singular() ? get_post() : null;
        if ( $post && ( has_shortcode( $post->post_content, 'evda_document_verification' ) || has_shortcode( $post->post_content, 'evda_employee_verification' )
            || has_block( 'evda/document-verification', $post ) || has_block( 'evda/employee-verification', $post ) ) ) {
            wp_enqueue_style( 'evda-public' );
        }
    }

    /**
     * Loads the stylesheet when a shortcode is rendered somewhere the check above
     * cannot see (widgets, page builders). WordPress then prints it in the footer.
     */
    private static function enqueue_style() {
        if ( ! wp_style_is( 'evda-public', 'registered' ) ) {
            wp_register_style( 'evda-public', EVDA_PLUGIN_URL . 'assets/css/public.css', array(), evda_asset_version( 'assets/css/public.css' ) );
        }
        wp_enqueue_style( 'evda-public' );
    }

    /**
     * Headings, introductions and button texts of the public pages. Empty settings
     * use the default wording in the site language.
     *
     * @param string $key doc_heading, doc_intro, doc_button, emp_heading, emp_intro, emp_button.
     * @return string
     */
    public static function label( $key ) {
        $defaults = self::label_defaults();
        $saved    = trim( (string) get_option( 'evda_label_' . $key, '' ) );
        return '' !== $saved ? $saved : ( $defaults[ $key ] ?? '' );
    }

    /** Default wording of the public labels. */
    public static function label_defaults() {
        return array(
            'doc_heading' => __( 'Document Verification', 'employee-verification-document-authentication' ),
            'doc_intro'   => __( 'Enter the verification ID printed on the letter, or scan its QR code.', 'employee-verification-document-authentication' ),
            'doc_button'  => __( 'Verify Document', 'employee-verification-document-authentication' ),
            'emp_heading' => __( 'Employee Verification', 'employee-verification-document-authentication' ),
            'emp_intro'   => '',
            'emp_button'  => __( 'Verify Employee', 'employee-verification-document-authentication' ),
        );
    }

    /**
     * Path of a public template. A copy in yourtheme/evda/ wins over the plugin's own.
     *
     * @param string $name verification-document or verification-employee.
     * @return string
     */
    public static function locate_template( $name ) {
        $name  = sanitize_file_name( $name );
        $theme = locate_template( array( 'evda/' . $name . '.php' ) );
        $file  = $theme ? $theme : EVDA_PLUGIN_DIR . 'templates/' . $name . '.php';
        /**
         * Filters the template file used for a public verification view.
         *
         * @param string $file Full path.
         * @param string $name Template name.
         */
        return (string) apply_filters( 'evda_template_path', $file, $name );
    }

    /**
     * Prints a template part (2.0.0), for example verification-checks.php. Theme
     * copies in yourtheme/evda/ are used first, like the main templates.
     *
     * @param string $name Part name without .php.
     * @param array  $evda Template values.
     */
    public static function part( $name, $evda ) {
        $file = self::locate_template( $name );
        if ( $file ) {
            include $file;
        }
    }

    /** Small script for the "Print verification receipt" button (2.0.0). */
    private static function enqueue_receipt_script() {
        wp_enqueue_script( 'evda-receipt', EVDA_PLUGIN_URL . 'assets/js/receipt.js', array(), evda_asset_version( 'assets/js/receipt.js' ), true );
        self::$receipt_script = true;
    }

    /** True once the receipt script was asked for (the standalone page prints it itself). */
    public static $receipt_script = false;

    /**
     * Renders a public template with the given data.
     *
     * @param string $name Template name.
     * @param array  $evda Data for the template.
     * @return string
     */
    private static function render_template( $name, $evda ) {
        $file = self::locate_template( $name );
        if ( ! is_readable( $file ) ) {
            return '';
        }
        ob_start();
        include $file;
        return (string) ob_get_clean();
    }

    /** Company logo shown on results, or ''. */
    private static function logo_url( $issuer = null ) {
        if ( ! get_option( 'evda_verify_show_logo', 1 ) ) {
            return '';
        }
        $logo_id = absint( is_array( $issuer ) ? $issuer['logo_id'] : get_option( 'evda_company_logo', 0 ) );
        if ( ! $logo_id ) {
            return '';
        }
        $url = wp_get_attachment_image_url( $logo_id, 'medium' );
        return $url ? $url : (string) wp_get_attachment_url( $logo_id );
    }

    /** Reads a yes/no shortcode attribute. */
    private static function att_yes( $value ) {
        return ! in_array( strtolower( trim( (string) $value ) ), array( 'no', 'false', '0', 'off' ), true );
    }

    /**
     * Fields named in a shortcode "fields" attribute, limited to what is allowed.
     * A shortcode can hide details, never show more than the settings allow.
     */
    private static function att_fields( $value, $allowed ) {
        $value = trim( (string) $value );
        if ( '' === $value ) {
            return $allowed;
        }
        $asked = array_filter( array_map( 'sanitize_key', array_map( 'trim', explode( ',', $value ) ) ) );
        return array_values( array_intersect( $allowed, $asked ) );
    }

    // =========================================================================
    // [evda_employee_verification]
    // =========================================================================
    public function sc_employee( $atts ) {
        $atts = shortcode_atts( array( 'show_form' => 'yes', 'fields' => '' ), (array) $atts, 'evda_employee_verification' );

        // The administrator can switch the public employee lookup off (Settings > General).
        if ( ! EVDA_Lookup::employee_lookup_enabled() ) {
            return current_user_can( 'evda_view' )
                ? '<div class="evda-verify ev-wrap ev-employee-verify"><p><em>' . esc_html__( 'Employee lookup is switched off in Employee Verify > Settings > Verification. Visitors see nothing here.', 'employee-verification-document-authentication' ) . '</em></p></div>'
                : '';
        }
        self::enqueue_style();

        /**
         * Filters which employee details the public result shows.
         *
         * @param array $fields Keys from EVDA_Lookup::all_result_fields().
         */
        $shown     = (array) apply_filters( 'evda_verification_result_fields', EVDA_Lookup::result_fields() );
        $shown     = self::att_fields( $atts['fields'], $shown );
        $name_mode = EVDA_Lookup::name_search_mode();
        $factor    = EVDA_Lookup::second_factor();

        // Which fields are enabled for search (set in Settings → General)
        $enabled_fields = array_values( array_intersect( (array) get_option( 'evda_search_fields', array( 'employee_id' ) ), array( 'employee_id', 'full_name', 'cnic' ) ) );
        if ( empty( $enabled_fields ) ) {
            $enabled_fields = array( 'employee_id' );
        }

        $id_label     = evda_national_id_label();
        $field_labels = array(
            'employee_id' => __( 'Employee ID', 'employee-verification-document-authentication' ),
            'full_name'   => __( 'Full Name', 'employee-verification-document-authentication' ),
            'cnic'        => $id_label,
        );
        $field_placeholders = array(
            /* translators: example employee ID */
            'employee_id' => __( 'e.g. EMP-001', 'employee-verification-document-authentication' ),
            /* translators: example name */
            'full_name'   => __( 'e.g. John Smith', 'employee-verification-document-authentication' ),
            'cnic'        => 'CNIC' === $id_label ? 'e.g. 12345-6789012-3' : '',
        );

        $employee  = null;
        $error     = '';
        $submitted = false;
        $values    = array(); // posted values per field
        $check     = '';

        // This is a read-only public lookup, so no nonce is required. (A nonce here
        // breaks the form on cached pages, where the saved nonce is already stale.)
        // Abuse is limited by the per-visitor rate limit instead.
        // phpcs:disable WordPress.Security.NonceVerification.Missing
        if ( isset( $_POST['evda_search_submit'] ) ) {
            $submitted = true;

            foreach ( $enabled_fields as $field ) {
                $values[ $field ] = trim( sanitize_text_field( wp_unslash( $_POST[ 'evda_search_' . $field ] ?? '' ) ) );
            }
            $check = trim( sanitize_text_field( wp_unslash( $_POST['evda_search_check'] ?? '' ) ) );
            // phpcs:enable WordPress.Security.NonceVerification.Missing

            $filled    = array_filter( $values, function ( $v ) { return '' !== $v; } );
            $too_short = ( 'partial' === $name_mode && isset( $filled['full_name'] ) && 1 === count( $filled ) && self::text_length( $filled['full_name'] ) < 3 );

            if ( empty( $filled ) ) {
                $error = __( 'Please enter at least one search value.', 'employee-verification-document-authentication' );
            } elseif ( '' !== $factor && '' === $check ) {
                /* translators: %s: name of the second detail, e.g. "Date of birth" */
                $error = sprintf( __( 'Please also enter the %s.', 'employee-verification-document-authentication' ), self::lower_first( EVDA_Lookup::second_factor_label() ) );
            } elseif ( true !== ( $challenge = EVDA_Lookup::validate_form( 'employee', $values + array( 'check' => $check ) ) ) ) {
                // 2.1.0: a CAPTCHA (or other check) added through evda_lookup_validate was not passed.
                $error = $challenge;
                EVDA_Audit_Log::record_verification( 'employee', '', null, null, 'challenge_failed' );
            } elseif ( EVDA_Lookup::is_limited( 'employee' ) ) {
                $error = EVDA_Lookup::limited_message();
                EVDA_Audit_Log::record_verification( 'employee', '', null, null, 'limited' );
            } elseif ( $too_short ) {
                $error = __( 'Please enter at least 3 characters of the name.', 'employee-verification-document-authentication' );
            } else {
                EVDA_Lookup::record( 'employee' );

                // Try each enabled field that has a value; first match wins
                foreach ( $enabled_fields as $field ) {
                    $val = $values[ $field ] ?? '';
                    if ( '' === $val ) continue;
                    if ( 'full_name' === $field && 'partial' === $name_mode && self::text_length( $val ) < 3 ) continue;

                    $found = self::search_by_field( $field, $val, $name_mode );
                    if ( $found ) {
                        $employee = $found;
                        break;
                    }
                }

                $result = $employee ? 'found' : 'not_found';
                // The second detail must match too (1.7.0). A mismatch looks exactly like "not found".
                if ( $employee && '' !== $factor && ! EVDA_Lookup::second_factor_matches( $employee, $check ) ) {
                    $result   = 'factor_mismatch';
                    $employee = null;
                }
                EVDA_Audit_Log::record_verification( 'employee', '', null, 'found' === $result ? (int) $employee->id : null, $result );

                if ( ! $employee ) {
                    $labels_used = array();
                    foreach ( array_keys( $filled ) as $f ) {
                        $labels_used[] = $field_labels[ $f ] ?? $f;
                    }
                    if ( '' !== $factor ) {
                        $labels_used[] = EVDA_Lookup::second_factor_label();
                    }
                    /* translators: %s: the search fields used, e.g. "Employee ID / Full Name" */
                    $error = sprintf( __( 'No employee found matching the provided %s.', 'employee-verification-document-authentication' ), implode( ' / ', $labels_used ) );
                }
            }
        }

        $hint_parts = array();
        foreach ( $enabled_fields as $f ) {
            $hint_parts[] = $field_labels[ $f ];
        }
        $intro = self::label( 'emp_intro' );
        if ( '' === $intro ) {
            /* translators: %s: the search fields, e.g. "Employee ID, or Full Name" */
            $intro = sprintf( __( 'Search by %s.', 'employee-verification-document-authentication' ), implode( __( ', or ', 'employee-verification-document-authentication' ), $hint_parts ) );
        }

        $rows = array();
        if ( $employee ) {
            $na = __( 'N/A', 'employee-verification-document-authentication' );
            $rows[] = array( __( 'Employee Name', 'employee-verification-document-authentication' ), $employee->full_name );
            if ( in_array( 'employee_id', $shown, true ) ) {
                $rows[] = array( __( 'Employee ID', 'employee-verification-document-authentication' ), $employee->employee_id );
            }
            if ( in_array( 'position', $shown, true ) ) {
                $rows[] = array( __( 'Position', 'employee-verification-document-authentication' ), $employee->position );
            }
            if ( in_array( 'department', $shown, true ) ) {
                $rows[] = array( __( 'Department', 'employee-verification-document-authentication' ), $employee->department );
            }
            if ( in_array( 'joining_date', $shown, true ) ) {
                $rows[] = array( __( 'Joining Date', 'employee-verification-document-authentication' ), ! empty( $employee->joining_date ) ? evda_format_date( $employee->joining_date ) : $na );
            }
            if ( in_array( 'status', $shown, true ) ) {
                $rows[] = array( __( 'Status', 'employee-verification-document-authentication' ), self::employee_status_label( $employee->status ) );
            }
            if ( in_array( 'leaving_date', $shown, true ) && 'Former Employee' === $employee->status ) {
                $leaving = '';
                if ( ! empty( $employee->leaving_date ) ) {
                    $leaving = evda_format_date( $employee->leaving_date );
                } else {
                    $exp = EVDA_Document::get_existing( $employee->employee_id, 'experience' );
                    if ( $exp && ! empty( $exp->leaving_date ) ) {
                        $leaving = evda_format_date( $exp->leaving_date );
                    }
                }
                $rows[] = array( __( 'Leaving Date', 'employee-verification-document-authentication' ), $leaving ? $leaving : $na );
            }
            if ( in_array( 'leaving_date', $shown, true ) && 'Intern' === $employee->status ) {
                $rows[] = array( __( 'Internship Completion Date', 'employee-verification-document-authentication' ), ! empty( $employee->intern_end ) ? evda_format_date( $employee->intern_end ) : $na );
            }
        }

        $search_fields = array();
        foreach ( $enabled_fields as $field ) {
            $search_fields[] = array(
                'key'         => $field,
                'name'        => 'evda_search_' . $field,
                'label'       => $field_labels[ $field ],
                'placeholder' => $field_placeholders[ $field ],
                'value'       => $values[ $field ] ?? '',
            );
        }

        $issuer = evda_issuer( array( 'employee' => $employee ? $employee : null, 'for' => 'employee' ) );

        return self::render_template(
            'verification-employee',
            array(
                'heading'       => self::label( 'emp_heading' ),
                'intro'         => $intro,
                'button'        => self::label( 'emp_button' ),
                'show_form'     => self::att_yes( $atts['show_form'] ),
                'search_fields' => $search_fields,
                'multi_hint'    => count( $enabled_fields ) > 1 ? __( 'Fill in one or more fields. A match on any of them will find the employee.', 'employee-verification-document-authentication' ) : '',
                'factor'        => '' === $factor ? null : array(
                    'name'  => 'evda_search_check',
                    'label' => EVDA_Lookup::second_factor_label(),
                    'type'  => EVDA_Lookup::second_factor_input_type(),
                    'value' => 'date' === EVDA_Lookup::second_factor_input_type() ? $check : '',
                ),
                'submitted'     => $submitted,
                'error'         => $error,
                'employee'      => $employee,
                'status_slug'   => $employee ? strtolower( str_replace( ' ', '-', $employee->status ) ) : '',
                'status_label'  => $employee ? self::employee_status_label( $employee->status ) : '',
                'show_status'   => in_array( 'status', $shown, true ),
                'photo_url'     => ( $employee && $employee->photo_url && in_array( 'photo', $shown, true ) ) ? $employee->photo_url : '',
                'rows'          => $rows,
                'logo_url'      => self::logo_url( $issuer ),
                'company'       => $issuer['name'],
            )
        );
    }

    /** Translated label of an employee status (the stored value stays in English). */
    public static function employee_status_label( $status ) {
        $labels = array(
            'Active'          => __( 'Active', 'employee-verification-document-authentication' ),
            'Intern'          => __( 'Intern', 'employee-verification-document-authentication' ),
            'Former Employee' => __( 'Former Employee', 'employee-verification-document-authentication' ),
        );
        return $labels[ $status ] ?? (string) $status;
    }

    /** "Date of birth" → "date of birth", for use inside a sentence (English only). */
    private static function lower_first( $text ) {
        return 0 === strpos( get_locale(), 'en' ) && ! preg_match( '/^[A-Z]{2}/', $text ) ? lcfirst( $text ) : $text;
    }

    // -------------------------------------------------------------------------
    // Search employee by a specific field
    // -------------------------------------------------------------------------
    /** Character count that also works for non-English names. */
    private static function text_length( $text ) {
        return function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
    }

    private static function search_by_field( $field, $value, $name_mode = 'partial' ) {
        global $wpdb;
        $table = esc_sql( EVDA_Database::validate_table( EVDA_Database::employees_table() ) );
        // Archived employees (1.6.0) are not found by the public lookup.
        // Before the 1.6.0 columns exist, $mode 'all' keeps the old behaviour.
        $mode  = EVDA_Database::schema_ready() ? 'active' : 'all';

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        if ( 'all' === $mode ) {
            if ( 'employee_id' === $field ) {
                return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE employee_id = %s LIMIT 1", sanitize_text_field( $value ) ) );
            }
            if ( 'full_name' === $field && 'exact' === $name_mode ) {
                return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE full_name = %s LIMIT 1", $value ) );
            }
            if ( 'full_name' === $field ) {
                return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE full_name LIKE %s LIMIT 1", '%' . $wpdb->esc_like( $value ) . '%' ) );
            }
            if ( 'cnic' === $field ) {
                return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE REPLACE(REPLACE(cnic, '-', ''), ' ', '') = %s LIMIT 1", preg_replace( '/[\s\-]/', '', $value ) ) );
            }
            return null;
        }

        if ( 'employee_id' === $field ) {
            // Exact match on employee_id
            return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE employee_id = %s AND archived_at IS NULL LIMIT 1", sanitize_text_field( $value ) ) );
        }
        if ( 'full_name' === $field && 'exact' === $name_mode ) {
            // Whole-name match (case-insensitive under the default database collation).
            return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE full_name = %s AND archived_at IS NULL LIMIT 1", $value ) );
        }
        if ( 'full_name' === $field ) {
            // Case-insensitive partial match on full_name
            return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE full_name LIKE %s AND archived_at IS NULL LIMIT 1", '%' . $wpdb->esc_like( $value ) . '%' ) );
        }
        if ( 'cnic' === $field ) {
            // Exact match on CNIC (strip spaces/dashes for flexible matching)
            return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE REPLACE(REPLACE(cnic, '-', ''), ' ', '') = %s AND archived_at IS NULL LIMIT 1", preg_replace( '/[\s\-]/', '', $value ) ) );
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        return null;
    }

    // =========================================================================
    // [evda_document_verification]
    // =========================================================================

    /** Details that can be shown on a document result, key => label. */
    public static function document_result_fields() {
        return array(
            'type'            => __( 'Document Type', 'employee-verification-document-authentication' ),
            'reference'       => __( 'Reference Number', 'employee-verification-document-authentication' ),
            'employee_name'   => __( 'Employee Name', 'employee-verification-document-authentication' ),
            'position'        => __( 'Position', 'employee-verification-document-authentication' ),
            'department'      => __( 'Department', 'employee-verification-document-authentication' ),
            'issue_date'      => __( 'Issue Date', 'employee-verification-document-authentication' ),
            'leaving_date'    => __( 'Leaving Date', 'employee-verification-document-authentication' ),
            'expiry'          => __( 'Valid Until', 'employee-verification-document-authentication' ),
            'verification_id' => __( 'Verification ID', 'employee-verification-document-authentication' ),
            'status'          => __( 'Status', 'employee-verification-document-authentication' ),
        );
    }

    public function sc_document( $atts ) {
        $atts = shortcode_atts(
            array( 'show_form' => 'yes', 'fields' => '', '_evda_fallback' => 0, '_evda_vid' => '' ),
            (array) $atts,
            'evda_document_verification'
        );
        self::enqueue_style();

        $vid    = '';
        $doc    = null;
        $emp    = null;
        $error  = '';
        $status = '';
        $check  = '';
        $factor = EVDA_Lookup::second_factor();

        // Read-only public lookup: no nonce (see sc_employee). The ID arrives by link or QR code
        // (?id=..., /verify/ID/), from the form below (GET, or POST when a second detail is asked
        // for, so that detail never appears in addresses or server logs), or from a form on an
        // older cached page (POST).
        // phpcs:disable WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing
        if ( isset( $_GET['evda_verify_doc'] ) ) $vid = sanitize_text_field( wp_unslash( $_GET['evda_verify_doc'] ) );
        if ( get_query_var( self::PRETTY_VAR ) )  $vid = sanitize_text_field( rawurldecode( (string) get_query_var( self::PRETTY_VAR ) ) );
        if ( '' !== (string) $atts['_evda_vid'] ) $vid = sanitize_text_field( (string) $atts['_evda_vid'] );
        if ( isset( $_GET['id'] ) )              $vid = sanitize_text_field( wp_unslash( $_GET['id'] ) );
        if ( isset( $_POST['evda_doc_id'] ) )    $vid = sanitize_text_field( wp_unslash( $_POST['evda_doc_id'] ) );
        if ( isset( $_POST['evda_doc_check'] ) ) $check = trim( sanitize_text_field( wp_unslash( $_POST['evda_doc_check'] ) ) );
        // 2.0.0: an ID typed into the form (the search button is named evda_go; the POST form is
        // always typed). An ID that arrives any other way came from a link or QR code.
        $typed = isset( $_GET['evda_go'] ) || isset( $_POST['evda_doc_id'] );
        // phpcs:enable WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing
        $vid = trim( $vid );

        $not_found = __( 'Document not found. Please check the verification ID.', 'employee-verification-document-authentication' );
        if ( '' !== $factor ) {
            /* translators: %s: name of the second detail, e.g. "Date of birth" */
            $not_found = sprintf( __( 'Document not found. Please check the verification ID. If you entered a reference number, also enter the correct %s.', 'employee-verification-document-authentication' ), self::lower_first( EVDA_Lookup::second_factor_label() ) );
        }

        $log_id     = 0;
        $limited    = false;
        $challenged = false;
        if ( '' !== $vid ) {
            if ( EVDA_Health::is_probe() ) {
                // 2.1.0: the Site Health cache check's own request: answered, never logged or counted.
                $error = $not_found;
            } elseif ( EVDA_Lookup::is_limited( 'document' ) ) {
                $limited = true;
                $error   = EVDA_Lookup::limited_message();
                EVDA_Audit_Log::record_verification( 'document', $vid, null, null, 'limited' );
            } elseif ( $typed && true !== ( $challenge = EVDA_Lookup::validate_form( 'document', array( 'id' => $vid, 'check' => $check ) ) ) ) {
                // 2.1.0: a CAPTCHA (or other check) added through evda_lookup_validate was not passed.
                // Only typed searches are checked; links and QR codes never are.
                $challenged = true;
                $error      = $challenge;
                EVDA_Audit_Log::record_verification( 'document', $vid, null, null, 'challenge_failed' );
            } else {
                $result = 'not_found';
                $doc    = EVDA_Document::get_by_verification_id( $vid );
                if ( ! $doc && '' !== $factor ) {
                    // Reference numbers are sequential, so they are only accepted together
                    // with the second detail (1.7.0). Without that setting they are not looked up.
                    $by_ref = EVDA_Document::get_by_reference( $vid );
                    if ( $by_ref ) {
                        $owner = EVDA_Employee::get_by_employee_id( $by_ref->employee_id );
                        if ( EVDA_Lookup::second_factor_matches( $owner, $check ) ) {
                            $doc = $by_ref;
                        } else {
                            $result = 'factor_mismatch';
                        }
                    }
                }
                if ( $doc ) {
                    $emp    = EVDA_Employee::get_by_employee_id( $doc->employee_id );
                    $status = EVDA_Document::effective_status( $doc );
                    $result = $status;
                } else {
                    // Only unsuccessful lookups count towards the limit, so sharing a
                    // valid link or QR code with many people is never blocked.
                    EVDA_Lookup::record( 'document' );
                    $error = $not_found;
                }
                // 2.0.0: a letter whose stored content no longer matches its hash is logged as such.
                $logged = ( $doc && false === EVDA_Trust::content_intact( $doc ) ) ? 'content_mismatch' : $result;
                $log_id = EVDA_Audit_Log::record_verification( 'document', $doc ? $doc->verification_id : $vid, $doc, $doc && ! empty( $doc->employee_ref ) ? (int) $doc->employee_ref : null, $logged );
                /**
                 * Fires after a public document verification attempt.
                 *
                 * @param object|null $document Document row, or null when not found.
                 * @param string      $result   Effective status, "not_found" or "factor_mismatch".
                 * @param array       $context  Extra information.
                 */
                do_action( 'evda_document_verified', $doc, $doc ? $status : $result, array( 'verification_id' => $vid ) );
                if ( $doc ) {
                    // 2.1.0: review request and optional email to the employee.
                    EVDA_Notify::after_public_check( $doc, $status );
                }
            }
        }

        // The form uses GET so results can be bookmarked and work on cached pages.
        // Any query arguments already in the page address (for example ?page_id=12
        // on sites with plain permalinks) are carried along as hidden fields.
        $form_action = '';
        $carry_args  = array();
        $field_name  = 'id';
        $is_fallback = ! empty( $atts['_evda_fallback'] );
        $permalink   = $is_fallback ? false : get_permalink();
        if ( $is_fallback ) {
            // Standalone page shown for /?evda_verify_doc=ID links.
            $form_action = home_url( '/' );
            $field_name  = 'evda_verify_doc';
        } elseif ( $permalink ) {
            $form_action = strtok( $permalink, '?' );
            $query       = wp_parse_url( $permalink, PHP_URL_QUERY );
            if ( $query ) {
                wp_parse_str( $query, $carry_args );
                unset( $carry_args['id'] );
            }
        }
        $method = 'get';
        if ( '' !== $factor ) {
            $method     = 'post';
            $field_name = 'evda_doc_id';
            if ( $is_fallback ) {
                $form_action = home_url( '/?evda_verify_doc=' );
            }
        }

        $banner = null;
        $rows   = array();
        $notes  = array(
            'valid'      => __( 'This document is genuine and currently valid.', 'employee-verification-document-authentication' ),
            'revoked'    => __( 'This document has been revoked by the issuing organisation. It is no longer valid and should not be accepted.', 'employee-verification-document-authentication' ),
            'expired'    => __( 'The validity period of this document has ended. It should no longer be accepted.', 'employee-verification-document-authentication' ),
            'superseded' => __( 'This document has been replaced by a newer one. Only the newer document is valid.', 'employee-verification-document-authentication' ),
            'suspended'  => __( 'This document is temporarily not valid. Please contact the issuing organisation.', 'employee-verification-document-authentication' ),
        );
        $titles = array(
            'valid'      => __( 'Valid', 'employee-verification-document-authentication' ),
            'revoked'    => __( 'Revoked', 'employee-verification-document-authentication' ),
            'expired'    => __( 'Expired', 'employee-verification-document-authentication' ),
            'superseded' => __( 'Replaced', 'employee-verification-document-authentication' ),
            'suspended'  => __( 'Suspended', 'employee-verification-document-authentication' ),
            'not_found'  => __( 'Not found', 'employee-verification-document-authentication' ),
        );

        if ( $doc ) {
            $state  = isset( $notes[ $status ] ) ? $status : 'revoked';
            $banner = array(
                'state' => $state,
                'title' => $titles[ $state ],
                'text'  => $notes[ $state ],
            );
            // A status added by an add-on (1.8.2), for example a letter waiting for approval.
            if ( ! isset( EVDA_Document::core_statuses()[ $status ] ) && isset( EVDA_Document::statuses()[ $status ] ) ) {
                $banner = array(
                    'state' => 'suspended',
                    'title' => EVDA_Document::status_label( $status ),
                    'text'  => __( 'This document is not valid yet. Please contact the issuing organisation.', 'employee-verification-document-authentication' ),
                );
            }

            /**
             * Filters which details a document result shows.
             *
             * @param array  $fields Keys from EVDA_Shortcodes::document_result_fields().
             * @param object $doc    Document row.
             */
            $shown  = (array) apply_filters( 'evda_document_result_fields', array_keys( self::document_result_fields() ), $doc );
            $shown  = self::att_fields( $atts['fields'], $shown );
            $labels = self::document_result_fields();
            $add    = function ( $key, $value, $label = null ) use ( &$rows, $shown, $labels ) {
                if ( in_array( $key, $shown, true ) && '' !== (string) $value ) {
                    $rows[] = array( null === $label ? $labels[ $key ] : $label, (string) $value );
                }
            };
            $add( 'type', EVDA_LetterTypes::get_label( $doc->document_type ) );
            $add( 'reference', (string) ( $doc->reference_no ?? '' ) );
            if ( $emp ) {
                $add( 'employee_name', $emp->full_name );
                $add( 'position', $emp->position );
                $add( 'department', $emp->department );
            }
            $add( 'issue_date', evda_format_date( $doc->issue_date ) );
            if ( $doc->leaving_date ) {
                $add( 'leaving_date', evda_format_date( $doc->leaving_date ) );
            }
            if ( ! empty( $doc->expires_at ) ) {
                $add( 'expiry', evda_format_date( $doc->expires_at ), 'expired' === $status ? __( 'Expired On', 'employee-verification-document-authentication' ) : null );
            }
            $add( 'verification_id', $doc->verification_id );
            $add( 'status', EVDA_Document::status_label( $status ) );
            if ( 'revoked' === $status && ! empty( $doc->revoked_at ) ) {
                $rows[] = array( __( 'Revoked On', 'employee-verification-document-authentication' ), evda_format_date( $doc->revoked_at ) );
            }
            if ( 'revoked' === $status && ! empty( $doc->revoke_reason ) && get_option( 'evda_show_revoke_reason_public', 0 ) ) {
                $rows[] = array( __( 'Reason', 'employee-verification-document-authentication' ), $doc->revoke_reason );
            }
        } elseif ( '' !== $error && '' !== $vid && ! $challenged ) {
            $banner = array(
                'state' => 'not_found',
                'title' => $titles['not_found'],
                // 2.0.0: say plainly what "not found" may mean (not when the lookup limit was reached).
                'text'  => $limited ? $error : $error . ' ' . __( 'If someone gave you this document, it may not be genuine.', 'employee-verification-document-authentication' ),
            );
            $error = '';
        }

        // 2.0.0: help on "Not found" (F-2.0-06).
        $not_found_help = null;
        if ( $banner && 'not_found' === $banner['state'] && ! $limited ) {
            $not_found_help = array(
                'id_hint'    => EVDA_Trust::ids_all_standard() ? __( 'A verification ID has 16 characters: the digits 0 to 9 and the letters A to F. Check for typing mistakes, such as the letter O instead of the number 0.', 'employee-verification-document-authentication' ) : '',
                'report_url' => EVDA_Trust::report_url( $vid ),
            );
        }

        // 2.0.0: what was checked, official site and receipt (F-2.0-01, 02, 04), only when switched on.
        $trust = null;
        if ( $doc && $banner && EVDA_Trust::show_checks() ) {
            $trust_issuer = evda_issuer( array( 'vid' => (string) $doc->verification_id, 'type' => (string) $doc->document_type, 'for' => 'verify' ) );
            $reference    = EVDA_Trust::check_reference( $log_id );
            $trust        = array(
                'checks'        => EVDA_Trust::checks( $doc, $status, (string) $trust_issuer['name'] ),
                'fingerprint'   => true === EVDA_Trust::content_intact( $doc ) ? EVDA_Trust::fingerprint( $doc ) : '',
                'official_host' => EVDA_Trust::official_host(),
                'receipt'       => '' === $reference ? null : array(
                    'reference'  => $reference,
                    'checked_at' => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) . ' T' ),
                    'page_url'   => EVDA_Document::get_verification_url( $doc->verification_id ),
                    'site'       => (string) get_bloginfo( 'name' ),
                ),
            );
            if ( $trust['receipt'] ) {
                self::enqueue_receipt_script();
            }
        }

        $vurl   = $doc ? EVDA_Document::get_verification_url( $doc->verification_id ) : '';
        $qr_uri = $doc ? EVDA_QRCode::data_uri( $vurl ) : '';
        $issuer = evda_issuer( array( 'vid' => $doc ? (string) $doc->verification_id : '', 'type' => $doc ? (string) $doc->document_type : '', 'for' => 'verify' ) );

        return self::render_template(
            'verification-document',
            array(
                'heading'      => self::label( 'doc_heading' ),
                'intro'        => self::label( 'doc_intro' ),
                'button'       => self::label( 'doc_button' ),
                'show_form'    => self::att_yes( $atts['show_form'] ) || ( $is_fallback && '' === $vid ),
                'form_action'  => $form_action,
                'method'       => $method,
                'carry_args'   => $carry_args,
                'field_name'   => $field_name,
                'field_label'  => '' !== $factor ? __( 'Verification ID or reference number', 'employee-verification-document-authentication' ) : __( 'Verification ID', 'employee-verification-document-authentication' ),
                'placeholder'  => __( 'Enter Verification ID', 'employee-verification-document-authentication' ),
                'vid'          => $vid,
                'factor'       => '' === $factor ? null : array(
                    'name'  => 'evda_doc_check',
                    'label' => EVDA_Lookup::second_factor_label(),
                    'type'  => EVDA_Lookup::second_factor_input_type(),
                    'hint'  => __( 'Only needed when you enter a reference number instead of the verification ID.', 'employee-verification-document-authentication' ),
                ),
                'error'        => $error,
                'banner'       => $banner,
                'doc'          => $doc,
                'status'       => $status,
                'rows'         => $rows,
                'newer_url'    => ( $doc && 'superseded' === $status && ! empty( $doc->superseded_by ) ) ? EVDA_Document::get_verification_url( $doc->superseded_by ) : '',
                'download_url' => ( $doc && $doc->pdf_path && 'valid' === $status ) ? EVDA_PDF::get_pdf_url( $doc->pdf_path ) : '',
                'verify_url'   => $vurl,
                'qr_uri'       => $qr_uri,
                'logo_url'     => self::logo_url( $issuer ),
                'company'      => $issuer['name'],
                // Photo of a valid ID card (1.9.0), '' for letters.
                'photo_url'    => $doc ? EVDA_ID_Card::verification_photo( $doc, $status ) : '',
                // 2.0.0.
                'result_first'   => '' !== $vid && ! $typed && null !== $banner,
                'again_intro'    => __( 'Check another document', 'employee-verification-document-authentication' ),
                'trust'          => $trust,
                'not_found_help' => $not_found_help,
            )
        );
    }
}
