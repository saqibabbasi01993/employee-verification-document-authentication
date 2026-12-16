<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Capabilities and roles (1.6.0).
 *
 * Every screen and action checks one of the plugin's own capabilities instead of
 * manage_options, so HR staff can be given access without making them site
 * administrators. Anyone who can manage_options keeps full access automatically
 * (see grant_to_admins()), so nothing changes for existing sites.
 */
class EVDA_Capabilities {

    const ROLE_MANAGER = 'evda_hr_manager';
    const ROLE_OFFICER = 'evda_hr_officer';

    /** The plugin's own capabilities (labels are in all()). */
    const CAPS = array( 'evda_view', 'evda_manage_employees', 'evda_issue_documents', 'evda_revoke_documents', 'evda_manage_settings', 'evda_view_logs' );

    /**
     * Capability => label.
     *
     * @return array
     */
    public static function all() {
        $caps = array(
            'evda_view'              => __( 'View the Employee Verify dashboard and documents', 'employee-verification-document-authentication' ),
            'evda_manage_employees'  => __( 'Add, edit, import and archive employees', 'employee-verification-document-authentication' ),
            'evda_issue_documents'   => __( 'Issue, reissue and freeze letters', 'employee-verification-document-authentication' ),
            'evda_revoke_documents'  => __( 'Revoke, reactivate and delete letters', 'employee-verification-document-authentication' ),
            'evda_manage_settings'   => __( 'Change settings, letter types and use backup tools', 'employee-verification-document-authentication' ),
            'evda_view_logs'         => __( 'View the email, activity and verification logs', 'employee-verification-document-authentication' ),
        );
        /**
         * Filters the plugin's capabilities. Add-ons may add their own.
         *
         * @param array $caps Capability => label.
         */
        return (array) apply_filters( 'evda_capabilities', $caps );
    }

    public static function register_hooks() {
        add_filter( 'user_has_cap', array( __CLASS__, 'grant_to_admins' ), 10, 1 );
    }

    /**
     * Users who can manage_options always have every plugin capability, even
     * before the upgrade has added the capabilities to the Administrator role.
     *
     * @param array $allcaps The user's capabilities.
     * @return array
     */
    public static function grant_to_admins( $allcaps ) {
        if ( ! empty( $allcaps['manage_options'] ) ) {
            // Uses the fixed list, not all(): this filter can run before translations load.
            foreach ( self::CAPS as $cap ) {
                $allcaps[ $cap ] = true;
            }
        }
        return $allcaps;
    }

    /** Adds the capabilities to Administrator and creates the two HR roles. Safe to run repeatedly. */
    public static function install() {
        $caps  = array_keys( self::all() );
        $admin = get_role( 'administrator' );
        if ( $admin ) {
            foreach ( $caps as $cap ) {
                $admin->add_cap( $cap );
            }
        }

        $manager_caps = array( 'read' => true );
        foreach ( $caps as $cap ) {
            if ( 'evda_manage_settings' !== $cap ) {
                $manager_caps[ $cap ] = true;
            }
        }
        $officer_caps = array(
            'read'                  => true,
            'evda_view'             => true,
            'evda_manage_employees' => true,
            'evda_issue_documents'  => true,
        );

        self::sync_role( self::ROLE_MANAGER, __( 'HR Manager', 'employee-verification-document-authentication' ), $manager_caps );
        self::sync_role( self::ROLE_OFFICER, __( 'HR Officer', 'employee-verification-document-authentication' ), $officer_caps );
    }

    private static function sync_role( $slug, $name, $caps ) {
        $role = get_role( $slug );
        if ( ! $role ) {
            add_role( $slug, $name, $caps );
            return;
        }
        foreach ( $caps as $cap => $grant ) {
            if ( $grant && ! $role->has_cap( $cap ) ) {
                $role->add_cap( $cap );
            }
        }
    }

    /** Removes the roles and capabilities. Used only by uninstall when deletion was opted in. */
    public static function uninstall() {
        remove_role( self::ROLE_MANAGER );
        remove_role( self::ROLE_OFFICER );
        $admin = get_role( 'administrator' );
        if ( $admin ) {
            foreach ( array_keys( self::all() ) as $cap ) {
                $admin->remove_cap( $cap );
            }
        }
    }
}
