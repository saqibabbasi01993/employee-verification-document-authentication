<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class EVDA_LetterTypes {

    const OPTION_KEY = 'evda_other_letter_types';

    public static function get_all() {
        $types = get_option( self::OPTION_KEY, array() );
        return is_array( $types ) ? $types : array();
    }

    public static function get_active() {
        return array_values( array_filter( self::get_all(), function( $t ) {
            return isset( $t['status'] ) && $t['status'] === 'active';
        } ) );
    }

    public static function get_by_slug( $slug ) {
        $slug = sanitize_key( $slug );
        foreach ( self::get_all() as $type ) {
            if ( isset( $type['slug'] ) && $type['slug'] === $slug ) {
                return $type;
            }
        }
        return null;
    }

    /**
     * Human-readable name of any document type, built-in or custom.
     *
     * @param string $slug Document type slug as stored on a document.
     * @return string
     */
    public static function get_label( $slug ) {
        $slug = sanitize_key( $slug );
        if ( 'internship' === $slug ) {
            return __( 'Internship Completion Letter', 'employee-verification-document-authentication' );
        }
        if ( 'experience' === $slug ) {
            return __( 'Experience Letter', 'employee-verification-document-authentication' );
        }
        if ( EVDA_ID_Card::TYPE === $slug ) {
            return EVDA_ID_Card::label();
        }
        $type = self::get_by_slug( $slug );
        if ( $type && ! empty( $type['name'] ) ) {
            return $type['name'];
        }
        return '' === $slug ? __( 'Document', 'employee-verification-document-authentication' ) : ucwords( str_replace( array( '_', '-' ), ' ', $slug ) );
    }

    /**
     * Number of days a newly issued letter of this type stays valid. 0 = no expiry.
     * Built-in types use a setting; other types store it in their definition.
     *
     * @param string $slug Letter type slug.
     * @return int
     */
    public static function validity_days( $slug ) {
        $slug = sanitize_key( $slug );
        if ( in_array( $slug, self::RESERVED_SLUGS, true ) ) {
            return absint( get_option( 'evda_validity_days_' . $slug, 0 ) );
        }
        if ( EVDA_ID_Card::TYPE === $slug ) {
            return EVDA_ID_Card::validity_days();
        }
        $type = self::get_by_slug( $slug );
        return $type ? absint( $type['validity_days'] ?? 0 ) : 0;
    }

    /**
     * Slugs used by the two built-in letters. They are not stored in the
     * registry and can never be created, edited or deleted through it.
     */
    const RESERVED_SLUGS = array( 'internship', 'experience' );

    /** Field types the letter type editor offers. */
    const FIELD_TYPES = array( 'text', 'textarea', 'number', 'date', 'email' );

    /**
     * Placeholders that identify the employee, the company and the document.
     * An extra field may not reuse one of these, otherwise the value typed
     * when issuing a letter would replace the real one. (Other standard
     * placeholders, such as {joining_date}, may be overridden on purpose.)
     */
    const RESERVED_FIELD_KEYS = array(
        'employee_name', 'employee_id', 'company', 'issue_date', 'verification_id',
        'verify_url', 'letter_type', 'tasks_section', 'custom_fields', 'reference_no',
    );

    /**
     * Create or update a letter type.
     *
     * @param array $data Sanitized values from the letter type editor.
     * @return true|string True on success, or an error message.
     */
    public static function save( $data ) {
        $slug    = isset( $data['slug'] ) ? sanitize_key( $data['slug'] ) : '';
        $slug    = str_replace( '-', '_', $slug );
        $name    = isset( $data['name'] ) ? trim( sanitize_text_field( $data['name'] ) ) : '';
        $is_edit = ! empty( $data['is_edit'] );

        if ( '' === $name ) {
            return __( 'Please enter a name for the letter type.', 'employee-verification-document-authentication' );
        }
        if ( '' === $slug ) {
            return __( 'Please enter a slug for the letter type.', 'employee-verification-document-authentication' );
        }
        if ( ! preg_match( '/^[a-z][a-z0-9_]{1,49}$/', $slug ) ) {
            return __( 'The slug must start with a letter and use only lowercase letters, numbers and underscores (2 to 50 characters).', 'employee-verification-document-authentication' );
        }
        if ( in_array( $slug, self::RESERVED_SLUGS, true ) || ( ! $is_edit && EVDA_ID_Card::TYPE === $slug ) ) {
            return __( 'This slug is used by a built-in letter. Please choose a different one.', 'employee-verification-document-authentication' );
        }

        // Reference number pattern (1.7.0). Checked before anything is saved.
        if ( array_key_exists( 'reference_pattern', $data ) ) {
            $pattern_check = EVDA_Reference::validate_pattern( (string) $data['reference_pattern'] );
            if ( true !== $pattern_check ) {
                return $pattern_check;
            }
        }

        $types = self::get_all();
        $index = null;
        foreach ( $types as $i => $type ) {
            if ( isset( $type['slug'] ) && $type['slug'] === $slug ) {
                $index = $i;
                break;
            }
        }

        if ( $is_edit && null === $index ) {
            return __( 'This letter type no longer exists. Please reload the page and try again.', 'employee-verification-document-authentication' );
        }
        if ( ! $is_edit && null !== $index ) {
            return __( 'A letter type with this slug already exists. Please choose a different slug.', 'employee-verification-document-authentication' );
        }

        // Extra fields.
        $keys     = isset( $data['ef_key'] )      && is_array( $data['ef_key'] )      ? array_values( $data['ef_key'] )      : array();
        $labels   = isset( $data['ef_label'] )    && is_array( $data['ef_label'] )    ? array_values( $data['ef_label'] )    : array();
        $ftypes   = isset( $data['ef_type'] )     && is_array( $data['ef_type'] )     ? array_values( $data['ef_type'] )     : array();
        $required = isset( $data['ef_required'] ) && is_array( $data['ef_required'] ) ? array_values( $data['ef_required'] ) : array();

        // Keys this type already uses stay allowed, so an existing type can always be re-saved.
        $existing_keys = array();
        if ( null !== $index && ! empty( $types[ $index ]['extra_fields'] ) && is_array( $types[ $index ]['extra_fields'] ) ) {
            foreach ( $types[ $index ]['extra_fields'] as $existing_field ) {
                if ( isset( $existing_field['key'] ) ) {
                    $existing_keys[] = $existing_field['key'];
                }
            }
        }

        $extra_fields = array();
        $seen         = array();
        foreach ( $keys as $i => $raw_key ) {
            $key   = str_replace( '-', '_', sanitize_key( $raw_key ) );
            $label = isset( $labels[ $i ] ) ? trim( sanitize_text_field( $labels[ $i ] ) ) : '';

            // A completely empty row is ignored.
            if ( '' === $key && '' === $label ) {
                continue;
            }
            if ( '' === $key ) {
                /* translators: %s: field label */
                return sprintf( __( 'The extra field "%s" needs a key.', 'employee-verification-document-authentication' ), $label );
            }
            if ( in_array( $key, self::RESERVED_FIELD_KEYS, true ) && ! in_array( $key, $existing_keys, true ) ) {
                /* translators: %s: field key */
                return sprintf( __( 'The field key "%s" is already used by a standard placeholder. Please choose a different key.', 'employee-verification-document-authentication' ), $key );
            }
            if ( isset( $seen[ $key ] ) ) {
                /* translators: %s: field key */
                return sprintf( __( 'The field key "%s" is used more than once.', 'employee-verification-document-authentication' ), $key );
            }
            $seen[ $key ] = true;

            $ftype = isset( $ftypes[ $i ] ) ? sanitize_key( $ftypes[ $i ] ) : 'text';
            if ( ! in_array( $ftype, self::FIELD_TYPES, true ) ) {
                $ftype = 'text';
            }

            $extra_fields[] = array(
                'key'      => $key,
                'label'    => '' !== $label ? $label : ucwords( str_replace( '_', ' ', $key ) ),
                'type'     => $ftype,
                'required' => ! empty( $required[ $i ] ),
            );
        }

        $status = ( isset( $data['status'] ) && 'inactive' === $data['status'] ) ? 'inactive' : 'active';

        $definition = array(
            'slug'           => $slug,
            'name'           => $name,
            'status'         => $status,
            'allow_multiple' => ! empty( $data['allow_multiple'] ),
            'extra_fields'   => $extra_fields,
            'description'    => isset( $data['description'] ) ? sanitize_textarea_field( $data['description'] ) : '',
            // Days a letter of this type stays valid after issue; 0 = no expiry (1.6.0).
            'validity_days'  => isset( $data['validity_days'] ) ? min( 36500, absint( $data['validity_days'] ) ) : 0,
        );

        if ( null === $index ) {
            $types[] = $definition;
        } else {
            $types[ $index ] = $definition;
        }
        update_option( self::OPTION_KEY, array_values( $types ) );

        // Template and email text. When editing, an empty value means
        // "leave what is saved alone", so saved wording is never wiped by accident.
        $template      = isset( $data['template'] )      ? trim( (string) $data['template'] )      : '';
        $email_subject = isset( $data['email_subject'] ) ? trim( (string) $data['email_subject'] ) : '';
        $email_body    = isset( $data['email_body'] )    ? trim( (string) $data['email_body'] )    : '';

        if ( '' !== $template ) {
            // 1.8.0: the rich editor may reformat spacing; a template whose words did not
            // change keeps its stored value, so letters built from it stay the same (D10, D13).
            if ( ! self::same_text( $template, get_option( 'evda_letter_template_' . $slug, '' ) ) ) {
                update_option( 'evda_letter_template_' . $slug, $template );
                if ( ! empty( $data['template_rich'] ) ) {
                    self::set_template_format( $slug, 'rich' );
                }
            }
        } elseif ( ! $is_edit ) {
            update_option( 'evda_letter_template_' . $slug, self::get_default_template( $name ) );
        }

        if ( '' !== $email_subject ) {
            update_option( 'evda_email_subject_' . $slug, $email_subject );
        } elseif ( ! $is_edit ) {
            /* translators: %s: letter type name */
            update_option( 'evda_email_subject_' . $slug, sprintf( __( 'Your %s from {company}', 'employee-verification-document-authentication' ), $name ) );
        }

        if ( '' !== $email_body ) {
            update_option( 'evda_email_body_' . $slug, $email_body );
        } elseif ( ! $is_edit ) {
            /* translators: %s: letter type name */
            update_option( 'evda_email_body_' . $slug, sprintf( __( 'Dear {employee_name}, your %s has been issued. You can view and verify it using the button below. Regards, {company}', 'employee-verification-document-authentication' ), $name ) );
        }

        // Opening and closing lines (1.7.0). Only written when the editor sent them,
        // so an older screen can never clear them. An empty value means "no line".
        if ( array_key_exists( 'opening_line', $data ) || array_key_exists( 'closing_line', $data ) ) {
            self::save_lines(
                $slug,
                array_key_exists( 'opening_line', $data ) ? $data['opening_line'] : self::opening_line( $slug ),
                array_key_exists( 'closing_line', $data ) ? $data['closing_line'] : self::closing_line( $slug )
            );
        }
        if ( array_key_exists( 'reference_pattern', $data ) ) {
            update_option( 'evda_reference_pattern_' . $slug, trim( sanitize_text_field( (string) $data['reference_pattern'] ) ) );
        }

        return true;
    }

    /**
     * "rich" for templates saved from the rich text editor (1.8.0), "plain" for all
     * others. Plain templates are laid out line by line, exactly as before 1.8.0.
     */
    public static function template_format( $slug ) {
        return 'rich' === get_option( 'evda_template_format_' . sanitize_key( $slug ), '' ) ? 'rich' : 'plain';
    }

    /** Records the format of a template that was just saved. */
    public static function set_template_format( $slug, $format ) {
        $slug = sanitize_key( $slug );
        if ( 'rich' === $format ) {
            update_option( 'evda_template_format_' . $slug, 'rich' );
        } else {
            delete_option( 'evda_template_format_' . $slug );
        }
    }

    /** True when two texts differ only in whitespace or line endings. */
    public static function same_text( $a, $b ) {
        $norm = function ( $text ) {
            return trim( (string) preg_replace( '/\s+/u', ' ', str_replace( array( '&nbsp;', "\xC2\xA0" ), ' ', (string) $text ) ) );
        };
        return $norm( $a ) === $norm( $b );
    }

    // =========================================================================
    // Opening and closing lines (1.7.0)
    // =========================================================================

    /** The line printed above the letter text on every letter before 1.7.0. */
    public static function default_opening_line() {
        return __( 'To Whom It May Concern,', 'employee-verification-document-authentication' );
    }

    /** The line printed above the signature on every letter before 1.7.0. */
    public static function default_closing_line() {
        return __( 'Sincerely,', 'employee-verification-document-authentication' );
    }

    /**
     * Line printed above the letter text for a letter type. Types never saved
     * keep the line every letter had before 1.7.0. An empty string means none.
     *
     * @param string $slug Letter type slug.
     * @return string
     */
    public static function opening_line( $slug ) {
        $saved = get_option( 'evda_opening_line_' . sanitize_key( $slug ), false );
        return false === $saved ? self::default_opening_line() : (string) $saved;
    }

    /**
     * Line printed above the signature for a letter type (shown only when the
     * signature block is switched on, as before). An empty string means none.
     *
     * @param string $slug Letter type slug.
     * @return string
     */
    public static function closing_line( $slug ) {
        $saved = get_option( 'evda_closing_line_' . sanitize_key( $slug ), false );
        return false === $saved ? self::default_closing_line() : (string) $saved;
    }

    /** Saves both lines of a letter type. */
    public static function save_lines( $slug, $opening, $closing ) {
        $slug  = sanitize_key( $slug );
        $lines = array(
            'evda_opening_line_' . $slug => array( trim( sanitize_text_field( (string) $opening ) ), self::default_opening_line() ),
            'evda_closing_line_' . $slug => array( trim( sanitize_text_field( (string) $closing ) ), self::default_closing_line() ),
        );
        foreach ( $lines as $option => $line ) {
            // A line never saved that still reads as the default stays unsaved, so it keeps
            // following the site language.
            if ( false === get_option( $option, false ) && $line[0] === $line[1] ) {
                continue;
            }
            update_option( $option, $line[0] );
        }
    }

    /**
     * True when a template already starts with its own salutation
     * ("To Whom It May Concern" or "Dear ..."), so a separate opening line repeats it.
     */
    public static function template_has_salutation( $template ) {
        $text = ltrim( wp_strip_all_tags( (string) $template ) );
        return (bool) preg_match( '/^(to whom it may concern|dear\b)/i', $text );
    }

    /**
     * True when a template already ends with its own sign-off
     * ("Yours sincerely, {company}" and similar), so a separate closing line repeats it.
     */
    public static function template_has_signoff( $template ) {
        $text = rtrim( wp_strip_all_tags( (string) $template ) );
        return (bool) preg_match( '/(sincerely|faithfully|regards|truly)\s*,?\s*(\R[^\r\n]{0,80})?$/i', $text );
    }

    /**
     * Number of issued documents that use a letter type.
     *
     * @param string $slug Letter type slug.
     * @return int
     */
    public static function count_documents( $slug ) {
        global $wpdb;
        $table = esc_sql( EVDA_Database::validate_table( EVDA_Database::documents_table() ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return (int) $wpdb->get_var(
            $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE document_type = %s", sanitize_key( $slug ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        );
    }

    /**
     * Delete a letter type.
     *
     * A type that already has issued documents is never deleted, because those
     * documents still need its name and template. Set it to Inactive instead.
     *
     * @param string $slug Letter type slug.
     * @return true|string True on success, or an error message.
     */
    public static function delete( $slug ) {
        $slug = sanitize_key( $slug );

        if ( '' === $slug || in_array( $slug, self::RESERVED_SLUGS, true ) ) {
            return __( 'Built-in letter types cannot be deleted.', 'employee-verification-document-authentication' );
        }

        $types = self::get_all();
        $found = false;
        foreach ( $types as $i => $type ) {
            if ( isset( $type['slug'] ) && $type['slug'] === $slug ) {
                $found = true;
                unset( $types[ $i ] );
                break;
            }
        }
        if ( ! $found ) {
            return __( 'This letter type no longer exists. Please reload the page.', 'employee-verification-document-authentication' );
        }

        $in_use = self::count_documents( $slug );
        if ( $in_use > 0 ) {
            return sprintf(
                /* translators: %d: number of issued documents */
                _n(
                    '%d issued document uses this letter type, so it cannot be deleted. Edit it and set its status to Inactive to stop new letters being issued.',
                    '%d issued documents use this letter type, so it cannot be deleted. Edit it and set its status to Inactive to stop new letters being issued.',
                    $in_use,
                    'employee-verification-document-authentication'
                ),
                $in_use
            );
        }

        update_option( self::OPTION_KEY, array_values( $types ) );
        delete_option( 'evda_letter_template_' . $slug );
        delete_option( 'evda_email_subject_' . $slug );
        delete_option( 'evda_email_body_' . $slug );
        delete_option( 'evda_opening_line_' . $slug );
        delete_option( 'evda_closing_line_' . $slug );
        delete_option( 'evda_reference_pattern_' . $slug );
        delete_option( 'evda_template_format_' . $slug );

        return true;
    }

    public static function get_default_template( $name ) {
        return "This is a default template for {$name}.\n\nEmployee: {employee_name}\nPosition: {position}\nDepartment: {department}\n\nIssued by: {company}\nDate: {issue_date}";
    }

    public static function get_placeholders( $type_def = null ) {
        return array(
            '{employee_name}'   => __( 'Full name of the employee', 'employee-verification-document-authentication' ),
            '{employee_id}'     => __( 'Employee ID', 'employee-verification-document-authentication' ),
            '{position}'        => __( 'Job position', 'employee-verification-document-authentication' ),
            '{department}'      => __( 'Department', 'employee-verification-document-authentication' ),
            '{company}'         => __( 'Company name', 'employee-verification-document-authentication' ),
            '{issue_date}'      => __( 'Issue date', 'employee-verification-document-authentication' ),
            '{verification_id}' => __( 'Verification ID', 'employee-verification-document-authentication' ),
        );
    }

    public static function seed_defaults() {
        // Basic seed. The full templates are written by force_reseed_templates().
        $types = array(
            array( 'slug' => 'bank_letter',       'name' => __( 'Bank Account Opening Letter', 'employee-verification-document-authentication' ),  'status' => 'active', 'allow_multiple' => true,  'extra_fields' => array( array( 'key' => 'bank_name', 'label' => __( 'Bank Name', 'employee-verification-document-authentication' ), 'type' => 'text', 'required' => true ), array( 'key' => 'branch', 'label' => __( 'Branch / City', 'employee-verification-document-authentication' ), 'type' => 'text', 'required' => true ), array( 'key' => 'account_type', 'label' => __( 'Account Type', 'employee-verification-document-authentication' ), 'type' => 'text', 'required' => false ) ), 'description' => __( 'Issued for bank account opening.', 'employee-verification-document-authentication' ) ),
            array( 'slug' => 'salary_certificate', 'name' => __( 'Salary Certificate', 'employee-verification-document-authentication' ),           'status' => 'active', 'allow_multiple' => true,  'extra_fields' => array( array( 'key' => 'salary', 'label' => __( 'Monthly Gross Salary', 'employee-verification-document-authentication' ), 'type' => 'text', 'required' => true ), array( 'key' => 'salary_words', 'label' => __( 'Salary in Words', 'employee-verification-document-authentication' ), 'type' => 'text', 'required' => true ), array( 'key' => 'allowances', 'label' => __( 'Allowances', 'employee-verification-document-authentication' ), 'type' => 'text', 'required' => false ), array( 'key' => 'purpose', 'label' => __( 'Purpose', 'employee-verification-document-authentication' ), 'type' => 'text', 'required' => false ) ), 'description' => __( 'Official salary certificate.', 'employee-verification-document-authentication' ) ),
            array( 'slug' => 'joining_letter',     'name' => __( 'Joining Letter', 'employee-verification-document-authentication' ),               'status' => 'active', 'allow_multiple' => false, 'extra_fields' => array( array( 'key' => 'joining_date', 'label' => __( 'Date of Joining', 'employee-verification-document-authentication' ), 'type' => 'date', 'required' => true ), array( 'key' => 'probation_period', 'label' => __( 'Probation Period', 'employee-verification-document-authentication' ), 'type' => 'text', 'required' => true ), array( 'key' => 'offered_salary', 'label' => __( 'Offered Monthly Salary', 'employee-verification-document-authentication' ), 'type' => 'text', 'required' => true ), array( 'key' => 'reporting_to', 'label' => __( 'Reporting To', 'employee-verification-document-authentication' ), 'type' => 'text', 'required' => false ), array( 'key' => 'work_hours', 'label' => __( 'Working Hours', 'employee-verification-document-authentication' ), 'type' => 'text', 'required' => false ) ), 'description' => __( 'Issued to new employees upon joining.', 'employee-verification-document-authentication' ) ),
            array( 'slug' => 'promotion_letter',   'name' => __( 'Promotion Letter', 'employee-verification-document-authentication' ),             'status' => 'active', 'allow_multiple' => true,  'extra_fields' => array( array( 'key' => 'new_position', 'label' => __( 'New Position', 'employee-verification-document-authentication' ), 'type' => 'text', 'required' => true ), array( 'key' => 'promotion_date', 'label' => __( 'Promotion Date', 'employee-verification-document-authentication' ), 'type' => 'date', 'required' => true ), array( 'key' => 'new_salary', 'label' => __( 'Revised Salary', 'employee-verification-document-authentication' ), 'type' => 'text', 'required' => false ), array( 'key' => 'new_department', 'label' => __( 'New Department', 'employee-verification-document-authentication' ), 'type' => 'text', 'required' => false ) ), 'description' => __( 'Issued when an employee is promoted.', 'employee-verification-document-authentication' ) ),
            array( 'slug' => 'warning_letter',     'name' => __( 'Warning Letter', 'employee-verification-document-authentication' ),               'status' => 'active', 'allow_multiple' => true,  'extra_fields' => array( array( 'key' => 'warning_reason', 'label' => __( 'Reason for Warning', 'employee-verification-document-authentication' ), 'type' => 'textarea', 'required' => true ), array( 'key' => 'incident_date', 'label' => __( 'Date of Incident', 'employee-verification-document-authentication' ), 'type' => 'date', 'required' => true ), array( 'key' => 'improvement_period', 'label' => __( 'Improvement Period', 'employee-verification-document-authentication' ), 'type' => 'text', 'required' => false ) ), 'description' => __( 'Formal warning issued to an employee.', 'employee-verification-document-authentication' ) ),
            array( 'slug' => 'transfer_letter',    'name' => __( 'Transfer Letter', 'employee-verification-document-authentication' ),              'status' => 'active', 'allow_multiple' => true,  'extra_fields' => array( array( 'key' => 'transfer_to', 'label' => __( 'Transfer To', 'employee-verification-document-authentication' ), 'type' => 'text', 'required' => true ), array( 'key' => 'transfer_date', 'label' => __( 'Effective Date', 'employee-verification-document-authentication' ), 'type' => 'date', 'required' => true ), array( 'key' => 'reporting_to', 'label' => __( 'New Reporting Manager', 'employee-verification-document-authentication' ), 'type' => 'text', 'required' => false ), array( 'key' => 'transfer_reason', 'label' => __( 'Reason for Transfer', 'employee-verification-document-authentication' ), 'type' => 'text', 'required' => false ) ), 'description' => __( 'Issued when an employee is transferred.', 'employee-verification-document-authentication' ) ),
            array( 'slug' => 'relieving_letter',   'name' => __( 'Relieving Letter', 'employee-verification-document-authentication' ),             'status' => 'active', 'allow_multiple' => false, 'extra_fields' => array( array( 'key' => 'last_working_day', 'label' => __( 'Last Working Day', 'employee-verification-document-authentication' ), 'type' => 'date', 'required' => true ), array( 'key' => 'notice_period', 'label' => __( 'Notice Period Served', 'employee-verification-document-authentication' ), 'type' => 'text', 'required' => false ), array( 'key' => 'clearance_status', 'label' => __( 'Clearance Status', 'employee-verification-document-authentication' ), 'type' => 'text', 'required' => false ) ), 'description' => __( 'Issued upon completion of notice period.', 'employee-verification-document-authentication' ) ),
            array( 'slug' => 'noc',                'name' => __( 'No Objection Certificate', 'employee-verification-document-authentication' ),     'status' => 'active', 'allow_multiple' => true,  'extra_fields' => array( array( 'key' => 'noc_purpose', 'label' => __( 'Purpose of NOC', 'employee-verification-document-authentication' ), 'type' => 'text', 'required' => true ), array( 'key' => 'destination', 'label' => __( 'Country / University / Body', 'employee-verification-document-authentication' ), 'type' => 'text', 'required' => false ), array( 'key' => 'duration', 'label' => __( 'Duration / Period', 'employee-verification-document-authentication' ), 'type' => 'text', 'required' => false ) ), 'description' => __( 'NOC for visa, studies, or other purposes.', 'employee-verification-document-authentication' ) ),
            array( 'slug' => 'custom_letter',      'name' => __( 'Custom Employee Letter', 'employee-verification-document-authentication' ),       'status' => 'active', 'allow_multiple' => true,  'extra_fields' => array( array( 'key' => 'custom_title', 'label' => __( 'Letter Title', 'employee-verification-document-authentication' ), 'type' => 'text', 'required' => true ), array( 'key' => 'custom_content', 'label' => __( 'Letter Content', 'employee-verification-document-authentication' ), 'type' => 'textarea', 'required' => true ) ), 'description' => __( 'A fully customizable letter.', 'employee-verification-document-authentication' ) ),
        );
        update_option( self::OPTION_KEY, $types );

        // New installs get the complete default wording straight away (1.5.0).
        // Anything already saved is never overwritten here.
        $defaults = self::default_templates();
        foreach ( $types as $def ) {
            $slug = $def['slug'];
            $full = isset( $defaults[ $slug ] ) ? $defaults[ $slug ] : array();

            if ( false === get_option( 'evda_letter_template_' . $slug, false ) ) {
                update_option( 'evda_letter_template_' . $slug, ! empty( $full['template'] ) ? $full['template'] : self::get_default_template( $def['name'] ) );
            }
            if ( false === get_option( 'evda_email_subject_' . $slug, false ) ) {
                update_option( 'evda_email_subject_' . $slug, ! empty( $full['email_subject'] ) ? $full['email_subject'] : 'Your ' . $def['name'] . ' from {company}' );
            }
            if ( false === get_option( 'evda_email_body_' . $slug, false ) ) {
                update_option( 'evda_email_body_' . $slug, ! empty( $full['email_body'] ) ? $full['email_body'] : 'Dear {employee_name}, your ' . $def['name'] . ' has been issued. You can view and verify it using the button below. Regards, {company}' );
            }
        }
    }

    /**
     * Replace the templates and email text of the included letter types with
     * the defaults. Only runs when the administrator clicks "Reset Templates to Default".
     */
    public static function force_reseed_templates() {
        foreach ( self::default_templates() as $slug => $data ) {
            if ( ! empty( $data['template'] ) ) {
                update_option( 'evda_letter_template_' . $slug, $data['template'] );
                self::set_template_format( $slug, 'plain' ); // The defaults are plain text.
            }
            if ( ! empty( $data['email_subject'] ) ) {
                update_option( 'evda_email_subject_' . $slug, $data['email_subject'] );
            }
            if ( ! empty( $data['email_body'] ) ) {
                update_option( 'evda_email_body_' . $slug, $data['email_body'] );
            }
        }
    }

    /**
     * Default letter and email wording for the included letter types.
     *
     * @return array Keyed by slug; each entry has template, email_subject and email_body.
     */
    public static function default_templates() {
        return array(
            'bank_letter' => array(
                'template' => __( "To Whom It May Concern,

This is to certify that {employee_name} (Employee ID: {employee_id}) is a permanent employee of {company} and has been working with us as {position} in the {department} department since {joining_date}.

We request you to kindly open a salary account for the above-mentioned employee at your bank.

Bank Name: {bank_name}
Branch: {branch}
Account Type: {account_type}

We confirm that the monthly salary will be credited to the above account regularly. {company} takes full responsibility for the authenticity of this letter.

Yours sincerely,
{company}", 'employee-verification-document-authentication' ),
                'email_subject' => __( 'Bank Account Opening Letter from {company}', 'employee-verification-document-authentication' ),
                'email_body'    => __( "Dear {employee_name},

Your Bank Account Opening Letter was issued by {company} on {issue_date}.

Please take a printed copy of this letter and your CNIC to the bank branch.

You can view and verify the letter using the button below.

Best regards,
HR Department
{company}", 'employee-verification-document-authentication' ),
            ),
            'salary_certificate' => array(
                'template' => __( "To Whom It May Concern,

SALARY CERTIFICATE

This is to certify that {employee_name} (Employee ID: {employee_id}), CNIC No. {cnic}, is employed with {company} as {position} in the {department} department since {joining_date}.

Monthly Gross Salary: {salary}
In Words: {salary_words}
Allowances / Benefits: {allowances}

This certificate is issued on {issue_date} for the purpose of {purpose}. It is valid for 30 days from the date of issuance.

Yours sincerely,
{company}", 'employee-verification-document-authentication' ),
                'email_subject' => __( 'Your Salary Certificate from {company}', 'employee-verification-document-authentication' ),
                'email_body'    => __( "Dear {employee_name},

Your Salary Certificate was issued by {company} on {issue_date}.

It confirms your employment and monthly salary and is valid for 30 days. Please contact HR if you need a revised certificate.

You can view and verify the certificate using the button below.

Best regards,
HR Department
{company}", 'employee-verification-document-authentication' ),
            ),
            'joining_letter' => array(
                'template' => __( "Dear {employee_name},

SUBJECT: Letter of Appointment

We are pleased to offer you the position of {position} in the {department} department at {company}, effective {joining_date}.

Position: {position}
Department: {department}
Date of Joining: {joining_date}
Reporting To: {reporting_to}
Monthly Salary: {offered_salary}
Probation Period: {probation_period}
Working Hours: {work_hours}

During probation, your performance will be evaluated. Upon successful completion, your employment will be confirmed.

Please confirm acceptance by signing and returning a copy of this letter.

We look forward to welcoming you to our team.

Sincerely,
{company}", 'employee-verification-document-authentication' ),
                'email_subject' => __( 'Your Joining Letter from {company}', 'employee-verification-document-authentication' ),
                'email_body'    => __( "Dear {employee_name},

Welcome to {company}.

Your Joining Letter has been issued. Please read it, then sign a printed copy and return it to HR to confirm your acceptance.

You can view and verify the letter using the button below.

Kind regards,
HR Department
{company}", 'employee-verification-document-authentication' ),
            ),
            'promotion_letter' => array(
                'template' => __( "Dear {employee_name},

SUBJECT: Promotion Letter

Based on your exceptional performance and contributions to {company}, management has decided to promote you to {new_position}, effective {promotion_date}.

Current Position: {position}
New Position: {new_position}
New Department: {new_department}
Revised Salary: {new_salary}
Effective Date: {promotion_date}

This promotion reflects the confidence {company} has in your abilities. We expect you to take on the additional responsibilities with the same dedication you have always shown.

Congratulations on this well-deserved achievement.

Sincerely,
{company}", 'employee-verification-document-authentication' ),
                'email_subject' => __( 'Your Promotion Letter from {company}', 'employee-verification-document-authentication' ),
                'email_body'    => __( "Dear {employee_name},

Congratulations on your promotion to {new_position} at {company}, effective {promotion_date}.

Your Promotion Letter has been issued. You can view and verify it using the button below.

Kind regards,
HR Department
{company}", 'employee-verification-document-authentication' ),
            ),
            'warning_letter' => array(
                'template' => __( "Dear {employee_name},

SUBJECT: Written Warning Notice

Date: {issue_date}
Employee ID: {employee_id}
Department: {department}

This letter serves as a formal written warning regarding your conduct on {incident_date}.

REASON FOR WARNING:
{warning_reason}

This behavior violates {company} policies. You are required to show significant improvement within {improvement_period}. Failure to do so may result in further disciplinary action including termination.

Please sign and return a copy as acknowledgment of receipt.

Yours sincerely,
{company}

Employee Acknowledgment: _____________________ Date: ___________", 'employee-verification-document-authentication' ),
                'email_subject' => __( 'Formal Warning Notice from {company}', 'employee-verification-document-authentication' ),
                'email_body'    => __( "Dear {employee_name},

A formal warning letter was issued to you by {company} on {issue_date}. You can view it using the button below.

Please read it carefully. If you would like to discuss it, contact HR to arrange a meeting.

Please acknowledge receipt as soon as possible.

Regards,
HR Department
{company}", 'employee-verification-document-authentication' ),
            ),
            'transfer_letter' => array(
                'template' => __( "Dear {employee_name},

SUBJECT: Transfer Order

The management of {company} has decided to transfer you from the {department} department to {transfer_to}, effective {transfer_date}.

Employee ID: {employee_id}
Current Position: {position}
Transfer To: {transfer_to}
Effective Date: {transfer_date}
New Reporting Manager: {reporting_to}
Reason: {transfer_reason}

Your designation, salary, and all other terms remain unchanged.

Please complete handover of all pending tasks before {transfer_date}.

Yours sincerely,
{company}", 'employee-verification-document-authentication' ),
                'email_subject' => __( 'Transfer Order from {company}', 'employee-verification-document-authentication' ),
                'email_body'    => __( "Dear {employee_name},

Your Transfer Order from {company} was issued on {issue_date}.

You are being transferred to {transfer_to} from {transfer_date}. Please complete your handover before that date.

You can view and verify the order using the button below.

Best regards,
HR Department
{company}", 'employee-verification-document-authentication' ),
            ),
            'relieving_letter' => array(
                'template' => __( "Dear {employee_name},

SUBJECT: Relieving Letter

This acknowledges the resignation of {employee_name} (Employee ID: {employee_id}), serving as {position} in the {department} department at {company} since {joining_date}.

{employee_name} has completed the required notice period of {notice_period} and is hereby relieved from duties effective {last_working_day}.

Clearance Status: {clearance_status}

We appreciate the contributions made during the tenure and wish all the best for the future.

Yours sincerely,
{company}", 'employee-verification-document-authentication' ),
                'email_subject' => __( 'Relieving Letter from {company}', 'employee-verification-document-authentication' ),
                'email_body'    => __( "Dear {employee_name},

Your Relieving Letter from {company} has been issued. It confirms {last_working_day} as your last working day.

Thank you for your work with us, and best wishes for the future.

You can view and verify the letter using the button below.

Kind regards,
HR Department
{company}", 'employee-verification-document-authentication' ),
            ),
            'noc' => array(
                'template' => __( "TO WHOM IT MAY CONCERN

NO OBJECTION CERTIFICATE

Date: {issue_date}

This certifies that {employee_name} (Employee ID: {employee_id}), CNIC No. {cnic}, is a permanent employee of {company} as {position} in {department} since {joining_date}.

PURPOSE: {noc_purpose}
ADDRESSED TO: {destination}
DURATION: {duration}

{company} has NO OBJECTION to {employee_name} pursuing the above purpose. The employee is in good standing and employment will continue uninterrupted.

This certificate is valid for 60 days from the date of issuance.

Yours faithfully,
{company}", 'employee-verification-document-authentication' ),
                'email_subject' => __( 'No Objection Certificate from {company}', 'employee-verification-document-authentication' ),
                'email_body'    => __( "Dear {employee_name},

Your No Objection Certificate (NOC) was issued by {company} on {issue_date} for {noc_purpose}.

Please present it together with your CNIC. It is valid for 60 days.

You can view and verify the certificate using the button below.

Best regards,
HR Department
{company}", 'employee-verification-document-authentication' ),
            ),
            'custom_letter' => array(
                'template' => __( "{custom_title}

Dear {employee_name},

{custom_content}

Employee Details:
Employee ID: {employee_id}
Position: {position}
Department: {department}
Date of Joining: {joining_date}

This letter is issued on {issue_date} for official use.

Yours sincerely,
{company}", 'employee-verification-document-authentication' ),
                'email_subject' => __( '{custom_title} from {company}', 'employee-verification-document-authentication' ),
                'email_body'    => __( "Dear {employee_name},

{company} has issued a letter to you on {issue_date}.

Title: {custom_title}

You can view and verify it using the button below. Please contact HR if anything needs to be corrected.

Best regards,
HR Department
{company}", 'employee-verification-document-authentication' ),
            ),
        );
    }
}
