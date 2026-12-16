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
        $type = self::get_by_slug( $slug );
        if ( $type && ! empty( $type['name'] ) ) {
            return $type['name'];
        }
        return '' === $slug ? __( 'Document', 'employee-verification-document-authentication' ) : ucwords( str_replace( array( '_', '-' ), ' ', $slug ) );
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
        'verify_url', 'letter_type', 'tasks_section', 'custom_fields',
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
        if ( in_array( $slug, self::RESERVED_SLUGS, true ) ) {
            return __( 'This slug is used by a built-in letter. Please choose a different one.', 'employee-verification-document-authentication' );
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
            update_option( 'evda_letter_template_' . $slug, $template );
        } elseif ( ! $is_edit ) {
            update_option( 'evda_letter_template_' . $slug, self::get_default_template( $name ) );
        }

        if ( '' !== $email_subject ) {
            update_option( 'evda_email_subject_' . $slug, $email_subject );
        } elseif ( ! $is_edit ) {
            update_option( 'evda_email_subject_' . $slug, 'Your ' . $name . ' from {company}' );
        }

        if ( '' !== $email_body ) {
            update_option( 'evda_email_body_' . $slug, $email_body );
        } elseif ( ! $is_edit ) {
            update_option( 'evda_email_body_' . $slug, 'Dear {employee_name}, your ' . $name . ' has been issued. You can view and verify it using the button below. Regards, {company}' );
        }

        return true;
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

        return true;
    }

    public static function get_default_template( $name ) {
        return "This is a default template for {$name}.\n\nEmployee: {employee_name}\nPosition: {position}\nDepartment: {department}\n\nIssued by: {company}\nDate: {issue_date}";
    }

    public static function get_placeholders( $type_def = null ) {
        return array(
            '{employee_name}'   => 'Full name of the employee',
            '{employee_id}'     => 'Employee ID',
            '{position}'        => 'Job position',
            '{department}'      => 'Department',
            '{company}'         => 'Company name',
            '{issue_date}'      => 'Issue date',
            '{verification_id}' => 'Verification ID',
        );
    }

    public static function seed_defaults() {
        // Basic seed. The full templates are written by force_reseed_templates().
        $types = array(
            array( 'slug' => 'bank_letter',       'name' => 'Bank Account Opening Letter',  'status' => 'active', 'allow_multiple' => true,  'extra_fields' => array( array( 'key' => 'bank_name', 'label' => 'Bank Name', 'type' => 'text', 'required' => true ), array( 'key' => 'branch', 'label' => 'Branch / City', 'type' => 'text', 'required' => true ), array( 'key' => 'account_type', 'label' => 'Account Type', 'type' => 'text', 'required' => false ) ), 'description' => 'Issued for bank account opening.' ),
            array( 'slug' => 'salary_certificate', 'name' => 'Salary Certificate',           'status' => 'active', 'allow_multiple' => true,  'extra_fields' => array( array( 'key' => 'salary', 'label' => 'Monthly Gross Salary', 'type' => 'text', 'required' => true ), array( 'key' => 'salary_words', 'label' => 'Salary in Words', 'type' => 'text', 'required' => true ), array( 'key' => 'allowances', 'label' => 'Allowances', 'type' => 'text', 'required' => false ), array( 'key' => 'purpose', 'label' => 'Purpose', 'type' => 'text', 'required' => false ) ), 'description' => 'Official salary certificate.' ),
            array( 'slug' => 'joining_letter',     'name' => 'Joining Letter',               'status' => 'active', 'allow_multiple' => false, 'extra_fields' => array( array( 'key' => 'joining_date', 'label' => 'Date of Joining', 'type' => 'date', 'required' => true ), array( 'key' => 'probation_period', 'label' => 'Probation Period', 'type' => 'text', 'required' => true ), array( 'key' => 'offered_salary', 'label' => 'Offered Monthly Salary', 'type' => 'text', 'required' => true ), array( 'key' => 'reporting_to', 'label' => 'Reporting To', 'type' => 'text', 'required' => false ), array( 'key' => 'work_hours', 'label' => 'Working Hours', 'type' => 'text', 'required' => false ) ), 'description' => 'Issued to new employees upon joining.' ),
            array( 'slug' => 'promotion_letter',   'name' => 'Promotion Letter',             'status' => 'active', 'allow_multiple' => true,  'extra_fields' => array( array( 'key' => 'new_position', 'label' => 'New Position', 'type' => 'text', 'required' => true ), array( 'key' => 'promotion_date', 'label' => 'Promotion Date', 'type' => 'date', 'required' => true ), array( 'key' => 'new_salary', 'label' => 'Revised Salary', 'type' => 'text', 'required' => false ), array( 'key' => 'new_department', 'label' => 'New Department', 'type' => 'text', 'required' => false ) ), 'description' => 'Issued when an employee is promoted.' ),
            array( 'slug' => 'warning_letter',     'name' => 'Warning Letter',               'status' => 'active', 'allow_multiple' => true,  'extra_fields' => array( array( 'key' => 'warning_reason', 'label' => 'Reason for Warning', 'type' => 'textarea', 'required' => true ), array( 'key' => 'incident_date', 'label' => 'Date of Incident', 'type' => 'date', 'required' => true ), array( 'key' => 'improvement_period', 'label' => 'Improvement Period', 'type' => 'text', 'required' => false ) ), 'description' => 'Formal warning issued to an employee.' ),
            array( 'slug' => 'transfer_letter',    'name' => 'Transfer Letter',              'status' => 'active', 'allow_multiple' => true,  'extra_fields' => array( array( 'key' => 'transfer_to', 'label' => 'Transfer To', 'type' => 'text', 'required' => true ), array( 'key' => 'transfer_date', 'label' => 'Effective Date', 'type' => 'date', 'required' => true ), array( 'key' => 'reporting_to', 'label' => 'New Reporting Manager', 'type' => 'text', 'required' => false ), array( 'key' => 'transfer_reason', 'label' => 'Reason for Transfer', 'type' => 'text', 'required' => false ) ), 'description' => 'Issued when an employee is transferred.' ),
            array( 'slug' => 'relieving_letter',   'name' => 'Relieving Letter',             'status' => 'active', 'allow_multiple' => false, 'extra_fields' => array( array( 'key' => 'last_working_day', 'label' => 'Last Working Day', 'type' => 'date', 'required' => true ), array( 'key' => 'notice_period', 'label' => 'Notice Period Served', 'type' => 'text', 'required' => false ), array( 'key' => 'clearance_status', 'label' => 'Clearance Status', 'type' => 'text', 'required' => false ) ), 'description' => 'Issued upon completion of notice period.' ),
            array( 'slug' => 'noc',                'name' => 'No Objection Certificate',     'status' => 'active', 'allow_multiple' => true,  'extra_fields' => array( array( 'key' => 'noc_purpose', 'label' => 'Purpose of NOC', 'type' => 'text', 'required' => true ), array( 'key' => 'destination', 'label' => 'Country / University / Body', 'type' => 'text', 'required' => false ), array( 'key' => 'duration', 'label' => 'Duration / Period', 'type' => 'text', 'required' => false ) ), 'description' => 'NOC for visa, studies, or other purposes.' ),
            array( 'slug' => 'custom_letter',      'name' => 'Custom Employee Letter',       'status' => 'active', 'allow_multiple' => true,  'extra_fields' => array( array( 'key' => 'custom_title', 'label' => 'Letter Title', 'type' => 'text', 'required' => true ), array( 'key' => 'custom_content', 'label' => 'Letter Content', 'type' => 'textarea', 'required' => true ) ), 'description' => 'A fully customizable letter.' ),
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
                'template' => "To Whom It May Concern,

This is to certify that {employee_name} (Employee ID: {employee_id}) is a permanent employee of {company} and has been working with us as {position} in the {department} department since {joining_date}.

We request you to kindly open a salary account for the above-mentioned employee at your bank.

Bank Name: {bank_name}
Branch: {branch}
Account Type: {account_type}

We confirm that the monthly salary will be credited to the above account regularly. {company} takes full responsibility for the authenticity of this letter.

Yours sincerely,
{company}",
                'email_subject' => 'Bank Account Opening Letter from {company}',
                'email_body'    => "Dear {employee_name},

Your Bank Account Opening Letter was issued by {company} on {issue_date}.

Please take a printed copy of this letter and your CNIC to the bank branch.

You can view and verify the letter using the button below.

Best regards,
HR Department
{company}",
            ),
            'salary_certificate' => array(
                'template' => "To Whom It May Concern,

SALARY CERTIFICATE

This is to certify that {employee_name} (Employee ID: {employee_id}), CNIC No. {cnic}, is employed with {company} as {position} in the {department} department since {joining_date}.

Monthly Gross Salary: {salary}
In Words: {salary_words}
Allowances / Benefits: {allowances}

This certificate is issued on {issue_date} for the purpose of {purpose}. It is valid for 30 days from the date of issuance.

Yours sincerely,
{company}",
                'email_subject' => 'Your Salary Certificate from {company}',
                'email_body'    => "Dear {employee_name},

Your Salary Certificate was issued by {company} on {issue_date}.

It confirms your employment and monthly salary and is valid for 30 days. Please contact HR if you need a revised certificate.

You can view and verify the certificate using the button below.

Best regards,
HR Department
{company}",
            ),
            'joining_letter' => array(
                'template' => "Dear {employee_name},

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
{company}",
                'email_subject' => 'Your Joining Letter from {company}',
                'email_body'    => "Dear {employee_name},

Welcome to {company}.

Your Joining Letter has been issued. Please read it, then sign a printed copy and return it to HR to confirm your acceptance.

You can view and verify the letter using the button below.

Kind regards,
HR Department
{company}",
            ),
            'promotion_letter' => array(
                'template' => "Dear {employee_name},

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
{company}",
                'email_subject' => 'Your Promotion Letter from {company}',
                'email_body'    => "Dear {employee_name},

Congratulations on your promotion to {new_position} at {company}, effective {promotion_date}.

Your Promotion Letter has been issued. You can view and verify it using the button below.

Kind regards,
HR Department
{company}",
            ),
            'warning_letter' => array(
                'template' => "Dear {employee_name},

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

Employee Acknowledgment: _____________________ Date: ___________",
                'email_subject' => 'Formal Warning Notice from {company}',
                'email_body'    => "Dear {employee_name},

A formal warning letter was issued to you by {company} on {issue_date}. You can view it using the button below.

Please read it carefully. If you would like to discuss it, contact HR to arrange a meeting.

Please acknowledge receipt as soon as possible.

Regards,
HR Department
{company}",
            ),
            'transfer_letter' => array(
                'template' => "Dear {employee_name},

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
{company}",
                'email_subject' => 'Transfer Order from {company}',
                'email_body'    => "Dear {employee_name},

Your Transfer Order from {company} was issued on {issue_date}.

You are being transferred to {transfer_to} from {transfer_date}. Please complete your handover before that date.

You can view and verify the order using the button below.

Best regards,
HR Department
{company}",
            ),
            'relieving_letter' => array(
                'template' => "Dear {employee_name},

SUBJECT: Relieving Letter

This acknowledges the resignation of {employee_name} (Employee ID: {employee_id}), serving as {position} in the {department} department at {company} since {joining_date}.

{employee_name} has completed the required notice period of {notice_period} and is hereby relieved from duties effective {last_working_day}.

Clearance Status: {clearance_status}

We appreciate the contributions made during the tenure and wish all the best for the future.

Yours sincerely,
{company}",
                'email_subject' => 'Relieving Letter from {company}',
                'email_body'    => "Dear {employee_name},

Your Relieving Letter from {company} has been issued. It confirms {last_working_day} as your last working day.

Thank you for your work with us, and best wishes for the future.

You can view and verify the letter using the button below.

Kind regards,
HR Department
{company}",
            ),
            'noc' => array(
                'template' => "TO WHOM IT MAY CONCERN

NO OBJECTION CERTIFICATE

Date: {issue_date}

This certifies that {employee_name} (Employee ID: {employee_id}), CNIC No. {cnic}, is a permanent employee of {company} as {position} in {department} since {joining_date}.

PURPOSE: {noc_purpose}
ADDRESSED TO: {destination}
DURATION: {duration}

{company} has NO OBJECTION to {employee_name} pursuing the above purpose. The employee is in good standing and employment will continue uninterrupted.

This certificate is valid for 60 days from the date of issuance.

Yours faithfully,
{company}",
                'email_subject' => 'No Objection Certificate from {company}',
                'email_body'    => "Dear {employee_name},

Your No Objection Certificate (NOC) was issued by {company} on {issue_date} for {noc_purpose}.

Please present it together with your CNIC. It is valid for 60 days.

You can view and verify the certificate using the button below.

Best regards,
HR Department
{company}",
            ),
            'custom_letter' => array(
                'template' => "{custom_title}

Dear {employee_name},

{custom_content}

Employee Details:
Employee ID: {employee_id}
Position: {position}
Department: {department}
Date of Joining: {joining_date}

This letter is issued on {issue_date} for official use.

Yours sincerely,
{company}",
                'email_subject' => '{custom_title} from {company}',
                'email_body'    => "Dear {employee_name},

{company} has issued a letter to you on {issue_date}.

Title: {custom_title}

You can view and verify it using the button below. Please contact HR if anything needs to be corrected.

Best regards,
HR Department
{company}",
            ),
        );
    }
}
