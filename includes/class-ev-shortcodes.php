<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class EVDA_Shortcodes {

    public function __construct() {
        add_shortcode('evda_employee_verification', array($this, 'sc_employee'));
        add_shortcode('evda_document_verification', array($this, 'sc_document'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue'));
        add_action('template_redirect', array($this, 'handle_fallback_verify_url'));
        add_filter('wp_robots', array($this, 'noindex_results'));
    }

    /**
     * Keeps individual verification results out of search engines.
     * The verification page itself stays indexable; only URLs carrying an ID are excluded.
     */
    public function noindex_results( $robots ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check
        if ( isset( $_GET['id'] ) && is_page() && (int) get_queried_object_id() === (int) get_option( 'evda_document_verification_page' ) ) {
            $robots['noindex'] = true;
        }
        return $robots;
    }

    /**
     * Handles verification links of the form /?evda_verify_doc=ID.
     *
     * Letters carry this link when no Document Verification page had been chosen
     * in Settings at the time they were issued. If a page has been chosen since,
     * the visitor is sent there; otherwise the result is shown on a simple page,
     * so a printed QR code always leads somewhere useful.
     */
    public function handle_fallback_verify_url() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public read-only lookup
        if ( ! isset( $_GET['evda_verify_doc'] ) ) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $vid = sanitize_text_field( wp_unslash( $_GET['evda_verify_doc'] ) );

        $page_id = (int) get_option( 'evda_document_verification_page' );
        if ( $page_id && 'publish' === get_post_status( $page_id ) ) {
            wp_safe_redirect( add_query_arg( 'id', rawurlencode( $vid ), get_permalink( $page_id ) ), 302 );
            exit;
        }

        nocache_headers();
        header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
        header( 'X-Robots-Tag: noindex' );

        $css = EVDA_PLUGIN_URL . 'assets/css/public.css?ver=' . rawurlencode( EVDA_VERSION );
        echo '<!DOCTYPE html><html ' . get_language_attributes() . '><head>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core function returns escaped attributes
        echo '<meta charset="' . esc_attr( get_bloginfo( 'charset' ) ) . '">';
        echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
        echo '<meta name="robots" content="noindex">';
        echo '<title>' . esc_html__( 'Document Verification', 'employee-verification-document-authentication' ) . ' - ' . esc_html( get_bloginfo( 'name' ) ) . '</title>';
        // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- standalone page rendered outside the theme
        echo '<link rel="stylesheet" href="' . esc_url( $css ) . '">';
        echo '</head><body style="margin:0;padding:24px 16px;background:#f4f6f9;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Arial,sans-serif;">';
        echo '<div style="max-width:720px;margin:0 auto;background:#fff;padding:24px;border-radius:8px;">';
        echo $this->sc_document( array( '_evda_fallback' => 1 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shortcode output is escaped where it is built
        echo '</div></body></html>';
        exit;
    }

    public function enqueue() {
        wp_enqueue_style('evda-public', EVDA_PLUGIN_URL . 'assets/css/public.css', array(), EVDA_VERSION);
    }

    // =========================================================================
    // [evda_employee_verification]
    // =========================================================================
    public function sc_employee( $atts ) {
        // The administrator can switch the public employee lookup off (Settings > General).
        if ( ! EVDA_Lookup::employee_lookup_enabled() ) {
            return current_user_can( 'manage_options' )
                ? '<div class="ev-wrap ev-employee-verify"><p><em>' . esc_html__( 'Employee lookup is switched off in Employee Verify > Settings > General. Visitors see nothing here.', 'employee-verification-document-authentication' ) . '</em></p></div>'
                : '';
        }

        $shown        = EVDA_Lookup::result_fields();
        $name_mode    = EVDA_Lookup::name_search_mode();

        ob_start();

        // Which fields are enabled for search (set in Settings → General)
        $enabled_fields = get_option('evda_search_fields', array('employee_id'));
        // Ensure it's always an array with at least one entry
        if ( empty($enabled_fields) ) $enabled_fields = array('employee_id');

        $field_labels = array(
            'employee_id' => 'Employee ID',
            'full_name'   => 'Full Name',
            'cnic'        => 'CNIC #',
        );
        $field_placeholders = array(
            'employee_id' => 'e.g. EMP-001',
            'full_name'   => 'e.g. John Smith',
            'cnic'        => 'e.g. 12345-6789012-3',
        );

        $employee  = null;
        $error     = '';
        $submitted = false;
        $values    = array(); // posted values per field

        // This is a read-only public lookup, so no nonce is required. (A nonce here
        // breaks the form on cached pages, where the saved nonce is already stale.)
        // Abuse is limited by the per-visitor rate limit instead.
        // phpcs:disable WordPress.Security.NonceVerification.Missing
        if ( isset( $_POST['evda_search_submit'] ) ) {
            $submitted = true;

            // Collect posted values for enabled fields
            foreach ($enabled_fields as $field) {
                $values[$field] = trim( sanitize_text_field( wp_unslash( $_POST[ 'evda_search_' . $field ] ?? '' ) ) );
            }
            // phpcs:enable WordPress.Security.NonceVerification.Missing

            $filled   = array_filter( $values, function ( $v ) { return '' !== $v; } );
            $too_short = ( 'partial' === $name_mode && isset( $filled['full_name'] ) && 1 === count( $filled ) && self::text_length( $filled['full_name'] ) < 3 );

            if ( empty( $filled ) ) {
                $error = __( 'Please enter at least one search value.', 'employee-verification-document-authentication' );
            } elseif ( EVDA_Lookup::is_limited( 'employee' ) ) {
                $error = EVDA_Lookup::limited_message();
            } elseif ( $too_short ) {
                $error = __( 'Please enter at least 3 characters of the name.', 'employee-verification-document-authentication' );
            } else {
                EVDA_Lookup::record( 'employee' );

                // Try each enabled field that has a value; first match wins
                foreach ($enabled_fields as $field) {
                    $val = $values[$field] ?? '';
                    if ( $val === '' ) continue;
                    if ( 'full_name' === $field && 'partial' === $name_mode && self::text_length( $val ) < 3 ) continue;

                    $found = self::search_by_field( $field, $val, $name_mode );
                    if ($found) {
                        $employee = $found;
                        break;
                    }
                }

                // If nothing matched, build a helpful error message
                if ( ! $employee ) {
                    $labels_used = array();
                    foreach (array_keys($filled) as $f) {
                        $labels_used[] = $field_labels[$f] ?? $f;
                    }
                    $error = 'No employee found matching the provided ' . implode(' / ', $labels_used) . '.';
                }
            }
        }

        // Build dynamic placeholder text for the search hint
        $hint_parts = array_map(fn($f) => $field_labels[$f], $enabled_fields);
        $hint = 'Search by ' . implode(', or ', $hint_parts) . '.';
        ?>
        <div class="ev-wrap ev-employee-verify">
            <h2>Employee Verification</h2>
            <p><?php echo esc_html($hint); ?></p>

            <form method="POST" class="ev-form">
                <input type="hidden" name="evda_search_submit" value="1">

                <div class="ev-search-fields">
                    <?php foreach ($enabled_fields as $field) : ?>
                        <div class="ev-search-field-row">
                            <label class="ev-search-field-label" for="ev-search-<?php echo esc_attr($field); ?>">
                                <?php echo esc_html($field_labels[$field]); ?>
                            </label>
                            <input
                                type="text"
                                id="ev-search-<?php echo esc_attr($field); ?>"
                                name="evda_search_<?php echo esc_attr($field); ?>"
                                class="ev-input"
                                placeholder="<?php echo esc_attr($field_placeholders[$field]); ?>"
                                value="<?php echo esc_attr($values[$field] ?? ''); ?>"
                                autocomplete="off">
                        </div>
                    <?php endforeach; ?>

                    <?php if (count($enabled_fields) > 1) : ?>
                        <p class="ev-search-hint">Fill in one or more fields. A match on any of them will find the employee.</p>
                    <?php endif; ?>

                    <button type="submit" class="ev-btn ev-btn-search">🔍 Verify Employee</button>
                </div>
            </form>

            <?php if ($submitted && $error) : ?>
                <div class="ev-result ev-error">
                    <span class="ev-icon">✗</span> <?php echo esc_html($error); ?>
                </div>
            <?php endif; ?>

            <?php if ($employee) :
                $status_slug = strtolower(str_replace(' ', '-', $employee->status));
            ?>
                <div class="ev-result ev-success">
                    <?php if ( in_array( 'status', $shown, true ) ) : ?>
                    <div class="ev-badge ev-badge-<?php echo esc_attr($status_slug); ?>">
                        <?php echo esc_html($employee->status); ?>
                    </div>
                    <?php endif; ?>

                    <?php if ( $employee->photo_url && in_array( 'photo', $shown, true ) ) : ?>
                        <div class="ev-photo-wrap">
                            <img src="<?php echo esc_url($employee->photo_url); ?>" alt="Photo" class="ev-photo">
                        </div>
                    <?php endif; ?>

                    <table class="ev-table">
                        <tr><th>Employee Name</th><td><?php echo esc_html($employee->full_name); ?></td></tr>
                        <?php if ( in_array( 'employee_id', $shown, true ) ) : ?>
                        <tr><th>Employee ID</th>  <td><?php echo esc_html($employee->employee_id); ?></td></tr>
                        <?php endif; ?>
                        <?php if ( in_array( 'position', $shown, true ) ) : ?>
                        <tr><th>Position</th>     <td><?php echo esc_html($employee->position); ?></td></tr>
                        <?php endif; ?>
                        <?php if ( in_array( 'department', $shown, true ) ) : ?>
                        <tr><th>Department</th>   <td><?php echo esc_html($employee->department); ?></td></tr>
                        <?php endif; ?>
                        <?php if ( in_array( 'joining_date', $shown, true ) ) : ?>
                        <tr>
                            <th>Joining Date</th>
                            <td><?php echo !empty($employee->joining_date) ? esc_html(gmdate('F j, Y', strtotime($employee->joining_date))) : 'N/A'; ?></td>
                        </tr>
                        <?php endif; ?>
                        <?php if ( in_array( 'status', $shown, true ) ) : ?>
                        <tr><th>Status</th><td><?php echo esc_html($employee->status); ?></td></tr>
                        <?php endif; ?>

                        <?php if ( in_array( 'leaving_date', $shown, true ) && $employee->status === 'Former Employee') :
                            $leaving = '';
                            if (!empty($employee->leaving_date)) {
                                $leaving = gmdate('F j, Y', strtotime($employee->leaving_date));
                            } else {
                                $exp = EVDA_Document::get_existing($employee->employee_id, 'experience');
                                if ($exp && !empty($exp->leaving_date)) $leaving = gmdate('F j, Y', strtotime($exp->leaving_date));
                            }
                        ?>
                            <tr>
                                <th>Leaving Date</th>
                                <td><?php echo $leaving ? esc_html($leaving) : 'N/A'; ?></td>
                            </tr>
                        <?php endif; ?>

                        <?php if ( in_array( 'leaving_date', $shown, true ) && $employee->status === 'Intern') : ?>
                            <tr>
                                <th>Internship Completion Date</th>
                                <td><?php echo !empty($employee->intern_end) ? esc_html(gmdate('F j, Y', strtotime($employee->intern_end))) : 'N/A'; ?></td>
                            </tr>
                        <?php endif; ?>
                    </table>

                    <div class="ev-verified-stamp">✔ Verified</div>
                </div>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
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

        if ($field === 'employee_id') {
            // Exact match on employee_id
            return $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->prepare(
                    "SELECT * FROM `{$table}` WHERE employee_id = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    sanitize_text_field( $value )
                )
            );
        }

        if ( $field === 'full_name' && 'exact' === $name_mode ) {
            // Whole-name match (case-insensitive under the default database collation).
            return $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->prepare(
                    "SELECT * FROM `{$table}` WHERE full_name = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    $value
                )
            );
        }

        if ($field === 'full_name') {
            // Case-insensitive partial match on full_name
            return $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->prepare(
                    "SELECT * FROM `{$table}` WHERE full_name LIKE %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    '%' . $wpdb->esc_like( $value ) . '%'
                )
            );
        }

        if ($field === 'cnic') {
            // Exact match on CNIC (strip spaces/dashes for flexible matching)
            $clean = preg_replace('/[\s\-]/', '', $value);
            return $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->prepare(
                    "SELECT * FROM `{$table}` WHERE REPLACE(REPLACE(cnic, '-', ''), ' ', '') = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    $clean
                )
            );
        }

        return null;
    }

    // =========================================================================
    // [evda_document_verification]
    // =========================================================================
    public function sc_document( $atts ) {
        ob_start();
        $vid   = '';
        $doc   = null;
        $emp   = null;
        $error = '';

        // Read-only public lookup: no nonce (see sc_employee). The ID arrives by link or QR code
        // (?id=...), from the form below (GET), or from a form on an older cached page (POST).
        // phpcs:disable WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing
        if ( isset( $_GET['evda_verify_doc'] ) ) $vid = sanitize_text_field( wp_unslash( $_GET['evda_verify_doc'] ) );
        if ( isset( $_GET['id'] ) )              $vid = sanitize_text_field( wp_unslash( $_GET['id'] ) );
        if ( isset( $_POST['evda_doc_id'] ) )    $vid = sanitize_text_field( wp_unslash( $_POST['evda_doc_id'] ) );
        // phpcs:enable WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing
        $vid = trim( $vid );

        if ( '' !== $vid ) {
            if ( EVDA_Lookup::is_limited( 'document' ) ) {
                $error = EVDA_Lookup::limited_message();
            } else {
                $doc = EVDA_Document::get_by_verification_id( $vid );
                if ( $doc ) {
                    $emp = EVDA_Employee::get_by_employee_id( $doc->employee_id );
                } else {
                    // Only unsuccessful lookups count towards the limit, so sharing a
                    // valid link or QR code with many people is never blocked.
                    EVDA_Lookup::record( 'document' );
                    $error = __( 'Document not found. Please check the verification ID.', 'employee-verification-document-authentication' );
                }
            }
        }

        // The form uses GET so results can be bookmarked and work on cached pages.
        // Any query arguments already in the page address (for example ?page_id=12
        // on sites with plain permalinks) are carried along as hidden fields.
        $form_action = '';
        $carry_args  = array();
        $field_name  = 'id';
        $is_fallback = is_array( $atts ) && ! empty( $atts['_evda_fallback'] );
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
        ?>
        <div class="ev-wrap ev-document-verify">
            <h2>Document Verification</h2>
            <p>Enter the verification ID printed on the letter, or scan its QR code.</p>
            <form method="GET" class="ev-form" action="<?php echo esc_url( $form_action ); ?>">
                <?php foreach ( $carry_args as $carry_key => $carry_value ) : ?>
                    <?php if ( is_scalar( $carry_value ) ) : ?>
                        <input type="hidden" name="<?php echo esc_attr( $carry_key ); ?>" value="<?php echo esc_attr( $carry_value ); ?>">
                    <?php endif; ?>
                <?php endforeach; ?>
                <div class="ev-field-row">
                    <input type="text" name="<?php echo esc_attr( $field_name ); ?>" class="ev-input"
                           placeholder="Enter Verification ID"
                           value="<?php echo esc_attr($vid); ?>" required>
                    <button type="submit" class="ev-btn">Verify Document</button>
                </div>
            </form>

            <?php if ($error) : ?>
                <div class="ev-result ev-error"><span class="ev-icon">✗</span> <?php echo esc_html($error); ?></div>
            <?php endif; ?>

            <?php if ($doc) : ?>
                <div class="ev-result <?php echo esc_attr( $doc->is_valid ? 'ev-success' : 'ev-error' ); ?>">
                    <div class="ev-badge <?php echo esc_attr( $doc->is_valid ? 'ev-badge-active' : 'ev-badge-invalid' ); ?>">
                        <?php echo esc_html( $doc->is_valid ? '✔ VERIFIED' : '✗ REVOKED' ); ?>
                    </div>
                    <table class="ev-table">
                        <tr><th>Document Type</th><td><?php echo esc_html( EVDA_LetterTypes::get_label( $doc->document_type ) ); ?></td></tr>
                        <?php if ($emp) : ?>
                            <tr><th>Employee Name</th><td><?php echo esc_html($emp->full_name); ?></td></tr>
                            <tr><th>Position</th>     <td><?php echo esc_html($emp->position); ?></td></tr>
                            <tr><th>Department</th>   <td><?php echo esc_html($emp->department); ?></td></tr>
                        <?php endif; ?>
                        <tr><th>Issue Date</th>   <td><?php echo esc_html(gmdate('F j, Y', strtotime($doc->issue_date))); ?></td></tr>
                        <?php if ($doc->leaving_date) : ?>
                            <tr><th>Leaving Date</th><td><?php echo esc_html(gmdate('F j, Y', strtotime($doc->leaving_date))); ?></td></tr>
                        <?php endif; ?>
                        <tr><th>Verification ID</th><td><?php echo esc_html($doc->verification_id); ?></td></tr>
                        <tr><th>Status</th><td>
                            <?php echo wp_kses(
                                $doc->is_valid
                                    ? '<span class="evda-status-valid">Valid</span>'
                                    : '<span class="evda-status-revoked">Revoked</span>',
                                array( 'span' => array( 'class' => array() ) )
                            ); ?>
                        </td></tr>
                    </table>

                    <?php if ( ! $doc->is_valid ) : ?>
                        <p class="evda-revoked-note"><?php esc_html_e( 'This document has been revoked by the issuing organisation. It is no longer valid and should not be accepted.', 'employee-verification-document-authentication' ); ?></p>
                    <?php endif; ?>

                    <?php if ( $doc->pdf_path && $doc->is_valid ) : ?>
                        <a href="<?php echo esc_url(EVDA_PDF::get_pdf_url($doc->pdf_path)); ?>"
                           class="ev-btn ev-btn-download" target="_blank">⬇ Download Document</a>
                    <?php endif; ?>

                    <div class="ev-qr-wrap">
                        <?php
                        $vurl = EVDA_Document::get_verification_url($doc->verification_id);
                        $qr_uri = EVDA_QRCode::data_uri( $vurl );
                        if ( '' !== $qr_uri ) {
                            // The data URI is built on this server from the verification link.
                            echo '<img src="' . esc_attr( $qr_uri ) . '" width="140" height="140" alt="' . esc_attr__( 'QR Code', 'employee-verification-document-authentication' ) . '">';
                        } else {
                            echo wp_kses( '<a href="' . esc_url( $vurl ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $vurl ) . '</a>', array( 'a' => array( 'href' => true, 'target' => true, 'rel' => true ) ) );
                        }
                        ?>
                        <small>QR Code for sharing</small>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }
}
