<?php
/**
 * Public PHP API (1.6.0).
 *
 * Add-ons, including the Pro add-on, should use these functions and the
 * documented actions and filters instead of querying the plugin tables directly.
 * Function names and arguments are stable and will not be renamed.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Get a document by its verification ID.
 *
 * @param string $vid Verification ID.
 * @return object|null Document row with an extra "effective_status" property, or null.
 */
function evda_get_document( $vid ) {
    $doc = EVDA_Document::get_by_verification_id( $vid );
    if ( $doc ) {
        $doc->effective_status = EVDA_Document::effective_status( $doc );
    }
    return $doc;
}

/**
 * Issue a document to an employee.
 *
 * @param string $employee_id Employee ID (the text ID, e.g. "EMP-001").
 * @param string $type        Letter type slug.
 * @param array  $extra       Optional: leaving_date, extra_data (array of extra field values), expires_at (YYYY-MM-DD, or null for no expiry).
 * @return array success (bool), vid (string|null), error (string|null).
 */
function evda_issue_document( $employee_id, $type, $extra = array() ) {
    // An add-on passing an unknown or empty employee ID must not create a letter nobody owns.
    if ( '' === trim( (string) $employee_id ) || ! EVDA_Employee::get_by_employee_id( $employee_id ) ) {
        return array( 'success' => false, 'vid' => null, 'error' => __( 'Employee not found.', 'employee-verification-document-authentication' ) );
    }
    $args = array();
    if ( ! empty( $extra['leaving_date'] ) ) {
        $args['leaving_date'] = $extra['leaving_date'];
    }
    if ( ! empty( $extra['extra_data'] ) && is_array( $extra['extra_data'] ) ) {
        $clean = array();
        foreach ( $extra['extra_data'] as $key => $value ) {
            $clean[ sanitize_key( $key ) ] = sanitize_textarea_field( (string) $value );
        }
        $args['notes'] = wp_json_encode( array( '_extra_data' => $clean ) );
    }
    // Optional 'expires_at': YYYY-MM-DD, or null / '' for no expiry. Leave it out for the type default.
    if ( array_key_exists( 'expires_at', $extra ) ) {
        $parsed = EVDA_Document::parse_valid_until( (string) $extra['expires_at'], current_time( 'Y-m-d' ), true );
        if ( ! $parsed['ok'] ) {
            return array( 'success' => false, 'vid' => null, 'error' => $parsed['error'] );
        }
        $args['expires_at'] = $parsed['value'];
    }
    return EVDA_Document::create( $employee_id, $type, $args );
}

/**
 * Revoke a document.
 *
 * @param string $vid    Verification ID.
 * @param string $reason Reason, stored with the document.
 * @return bool
 */
function evda_revoke_document( $vid, $reason = '' ) {
    return EVDA_Document::set_status( $vid, 'revoked', (string) $reason );
}

/**
 * Most employees that can be selected for one bulk issue.
 *
 * Bulk issue moved to the Pro add-on in 1.8.6; the function and its filter stay
 * because add-ons use them (hook names never change).
 *
 * @return int
 */
function evda_bulk_issue_limit() {
    /**
     * Filters the bulk issue limit. Default 25.
     *
     * @param int $limit
     */
    return max( 1, (int) apply_filters( 'evda_bulk_issue_limit', 25 ) );
}

/**
 * Date formats offered in Settings > Letter Templates (1.7.0).
 *
 * "legacy" is how every version before 1.7.0 printed dates: always English,
 * for example "January 5, 2026". Existing sites keep it until the administrator
 * chooses another format, so letters that are rebuilt from live data read
 * exactly as before (rule D13). "site" follows Settings > General > Date Format
 * and the site language.
 *
 * @return array format => example label.
 */
function evda_date_format_choices() {
    $sample  = strtotime( '2026-01-05 00:00:00 UTC' );
    $utc     = new DateTimeZone( 'UTC' );
    $choices = array(
        /* translators: %s: an example date */
        'legacy' => sprintf( __( 'As before 1.7.0, always in English (%s)', 'employee-verification-document-authentication' ), gmdate( 'F j, Y', $sample ) ),
        /* translators: %s: an example date */
        'site'   => sprintf( __( 'Site date format and language (%s)', 'employee-verification-document-authentication' ), wp_date( (string) get_option( 'date_format', 'F j, Y' ), $sample, $utc ) ),
    );
    foreach ( evda_date_format_presets() as $format ) {
        $choices[ $format ] = wp_date( $format, $sample, $utc );
    }
    return $choices;
}

/** PHP date formats offered besides "legacy" and "site". */
function evda_date_format_presets() {
    return array( 'F j, Y', 'j F Y', 'd F Y', 'd M Y', 'd/m/Y', 'm/d/Y', 'd.m.Y', 'Y-m-d' );
}

/**
 * The date format setting: "legacy", "site" or a PHP date format.
 * Sites that used the plugin before 1.7.0 have no saved value and get "legacy".
 *
 * @return string
 */
function evda_date_format_setting() {
    $setting = (string) get_option( 'evda_letter_date_format', 'legacy' );
    return ( 'site' === $setting || in_array( $setting, evda_date_format_presets(), true ) ) ? $setting : 'legacy';
}

/**
 * Formats a stored date (YYYY-MM-DD) for letters, emails and the public pages.
 *
 * The date is treated as a calendar date in UTC, so it never moves by a day
 * because of the site's time zone.
 *
 * @param string $date YYYY-MM-DD (a time part is ignored).
 * @return string Formatted date, or '' for an empty or invalid date.
 */
function evda_format_date( $date ) {
    $date = substr( trim( (string) $date ), 0, 10 );
    if ( '' === $date || '0000-00-00' === $date ) {
        return '';
    }
    $timestamp = strtotime( $date . ' 00:00:00 UTC' );
    if ( false === $timestamp ) {
        return '';
    }
    $setting = evda_date_format_setting();
    if ( 'legacy' === $setting ) {
        $formatted = gmdate( 'F j, Y', $timestamp );
        $format    = 'F j, Y';
    } else {
        $format    = 'site' === $setting ? (string) get_option( 'date_format', 'F j, Y' ) : $setting;
        $format    = '' === trim( $format ) ? 'F j, Y' : $format;
        $formatted = wp_date( $format, $timestamp, new DateTimeZone( 'UTC' ) );
        if ( false === $formatted ) {
            $formatted = gmdate( 'F j, Y', $timestamp );
        }
    }
    /**
     * Filters a date printed on letters, emails and the verification pages.
     *
     * @param string $formatted Formatted date.
     * @param string $date      Stored date (YYYY-MM-DD).
     * @param string $format    PHP date format used.
     */
    return (string) apply_filters( 'evda_format_date', $formatted, $date, $format );
}

/**
 * Label for the national ID number field (1.7.0). Sites that used the plugin before
 * 1.7.0 keep "CNIC"; new installs show "National ID" in the site language.
 *
 * @return string
 */
function evda_national_id_label() {
    $label = get_option( 'evda_national_id_label', false );
    if ( false === $label ) {
        return 'CNIC';
    }
    $label = trim( (string) $label );
    return '' === $label ? __( 'National ID', 'employee-verification-document-authentication' ) : $label;
}

/**
 * Who issues a letter: name, logo, header and footer text, email sender (1.8.3).
 *
 * By default these are the site's settings, exactly as before. Add-ons can return
 * other values per letter or employee (the Pro add-on uses it for several company
 * profiles). Every value falls back to the site's setting when an add-on leaves it out.
 *
 * @param array $context Optional: vid (verification ID), employee (employee row),
 *                       type (letter type), for (content, letter, email, verify, employee).
 * @return array name, logo_id, header_info, footer_message, from_name, from_email.
 */
function evda_issuer( $context = array() ) {
    $defaults = array(
        'name'           => (string) get_bloginfo( 'name' ),
        'logo_id'        => absint( get_option( 'evda_company_logo', 0 ) ),
        'header_info'    => (string) get_option( 'evda_letter_header_info', '' ),
        'footer_message' => (string) get_option( 'evda_letter_footer_message', '' ),
        'from_name'      => (string) get_option( 'evda_email_from_name', '' ),
        'from_email'     => (string) get_option( 'evda_email_from_address', '' ),
    );
    if ( ! has_filter( 'evda_issuer' ) ) {
        return $defaults;
    }
    /**
     * Filters who issues a letter (1.8.3).
     *
     * @param array $issuer  name, logo_id, header_info, footer_message, from_name, from_email.
     * @param array $context vid, employee, type, for.
     */
    $issuer = apply_filters( 'evda_issuer', $defaults, is_array( $context ) ? $context : array() );
    return is_array( $issuer ) ? array_merge( $defaults, array_intersect_key( $issuer, $defaults ) ) : $defaults;
}

/**
 * Departments a user may work with (1.8.4).
 *
 * Returns null when the user is not limited (the default, and always without an
 * add-on), or the list of department names the user is limited to. Add-ons set
 * limits with the filter "evda_user_departments". Lists of employees and
 * documents in the admin area (and anything else that calls EVDA_Employee::get_all(),
 * ::count(), ::get_departments() or EVDA_Document::query_list() and the
 * dashboard counts for that user) are then limited to these departments. Single
 * records are not checked here; the add-on that sets the limit checks them.
 *
 * @param int $user_id User ID; 0 = the current user.
 * @return string[]|null
 */
function evda_user_departments( $user_id = 0 ) {
    $user_id = $user_id ? (int) $user_id : get_current_user_id();
    if ( ! $user_id || ! has_filter( 'evda_user_departments' ) ) {
        return null;
    }
    /**
     * Filters the departments a user is limited to.
     *
     * @param string[]|null $departments Null = all departments.
     * @param int           $user_id     User ID.
     */
    $value = apply_filters( 'evda_user_departments', null, $user_id );
    if ( ! is_array( $value ) ) {
        return null;
    }
    $clean = array();
    foreach ( $value as $department ) {
        $department = trim( (string) $department );
        if ( '' !== $department ) {
            $clean[ evda_department_key( $department ) ] = $department;
        }
    }
    return array_values( $clean );
}

/** Department name in the form used to compare names (case and surrounding spaces ignored). */
function evda_department_key( $department ) {
    $department = trim( (string) $department );
    return function_exists( 'mb_strtolower' ) ? mb_strtolower( $department, 'UTF-8' ) : strtolower( $department );
}

/**
 * True when the user may work with employees of this department (1.8.4).
 *
 * @param string $department Department name.
 * @param int    $user_id    User ID; 0 = the current user.
 * @return bool
 */
function evda_user_can_department( $department, $user_id = 0 ) {
    $allowed = evda_user_departments( $user_id );
    if ( null === $allowed ) {
        return true;
    }
    return in_array( evda_department_key( $department ), array_map( 'evda_department_key', $allowed ), true );
}

/**
 * Departments a list query is limited to, from its arguments (1.8.4).
 *
 * "departments" (array) sets the limit; "scope" => false switches the current
 * user's limit off (for code that must see every employee, such as matching
 * a public request); otherwise the current user's limit applies.
 *
 * @param array $args Query arguments.
 * @return string[]|null
 */
function evda_query_departments( $args ) {
    if ( is_array( $args ) && array_key_exists( 'departments', $args ) && ( is_array( $args['departments'] ) || null === $args['departments'] ) ) {
        return null === $args['departments'] ? null : array_values( array_filter( array_map( 'trim', array_map( 'strval', $args['departments'] ) ), 'strlen' ) );
    }
    if ( is_array( $args ) && isset( $args['scope'] ) && false === $args['scope'] ) {
        return null;
    }
    return evda_user_departments();
}

/**
 * The department limit as one SQL parameter: '' = no limit; otherwise the names
 * between unit separators, matched with LOCATE( CONCAT( sep, department, sep ), param ).
 * An empty list gives a value that matches no department.
 *
 * @param string[]|null $departments Departments.
 * @return string
 */
function evda_department_sql_param( $departments ) {
    if ( null === $departments ) {
        return '';
    }
    if ( ! $departments ) {
        return "\x1e";
    }
    return "\x1f" . implode( "\x1f", array_map( 'trim', $departments ) ) . "\x1f";
}

/**
 * What this site calls its people (2.2.0, Settings > General): "Employees" by
 * default, or for example "Students" or "Members", in the current language.
 *
 * @param string $form "plural", "singular" or "attr" (before another noun, as in "Staff ID").
 * @return string
 */
function evda_people_label( $form = 'plural' ) {
    $words = EVDA_People::words();
    return $words[ $form ] ?? $words['plural'];
}
