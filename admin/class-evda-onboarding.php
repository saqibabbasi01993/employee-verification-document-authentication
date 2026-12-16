<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * First-run checklist (1.8.0), shown on the plugin's Dashboard screen only.
 *
 * Steps: verification pages, company logo, signature (2.0.0), first employee, first letter. Each step
 * is ticked by looking at the real data, so a site that already uses the plugin
 * sees nothing. The checklist can be dismissed for good.
 *
 * The verification pages are created only when the administrator clicks the button
 * that says so (consent). No sample letter is ever issued: a letter for a made-up
 * person would be a real, publicly verifiable document. The "sample letter" step
 * opens a preview with sample data instead.
 */
class EVDA_Onboarding {


    public static function register_hooks() {
        add_action( 'admin_post_evda_onboarding_pages', array( __CLASS__, 'handle_create_pages' ) );
        add_action( 'admin_post_evda_onboarding_dismiss', array( __CLASS__, 'handle_dismiss' ) );
    }

    /** True when a page option points at a published page. */
    private static function page_ok( $option ) {
        $id = absint( get_option( $option, 0 ) );
        return $id && 'publish' === get_post_status( $id );
    }

    /**
     * The checklist steps with their state.
     *
     * @return array key => array( done, title, text )
     */
    public static function steps() {
        $logo_id = absint( get_option( 'evda_company_logo', 0 ) );
        return array(
            'pages'    => array(
                'done'  => self::page_ok( 'evda_document_verification_page' ) && self::page_ok( 'evda_employee_verification_page' ),
                'title' => __( 'Create the verification pages', 'employee-verification-document-authentication' ),
                'text'  => __( 'Two public pages where anyone can check a letter or an employee.', 'employee-verification-document-authentication' ),
            ),
            'logo'     => array(
                'done'  => $logo_id && wp_get_attachment_url( $logo_id ),
                'title' => __( 'Upload your company logo', 'employee-verification-document-authentication' ),
                'text'  => __( 'It appears on letters, emails and verification results.', 'employee-verification-document-authentication' ),
            ),
            // 2.0.0: new sites have no signature, and a letter without one looks less trustworthy.
            'signature' => array(
                'done'  => self::signature_ok(),
                'title' => __( 'Add a signature', 'employee-verification-document-authentication' ),
                'text'  => __( 'A name, title and optionally a signature image printed at the bottom of letters and ID cards.', 'employee-verification-document-authentication' ),
            ),
            'employee' => array(
                'done'  => EVDA_Employee::count( array( 'archived' => 'all' ) ) > 0,
                'title' => __( 'Add your first employee', 'employee-verification-document-authentication' ),
                'text'  => __( 'Add one by one or import a CSV file.', 'employee-verification-document-authentication' ),
            ),
            'letter'   => array(
                'done'  => EVDA_Document::count_all() > 0,
                'title' => __( 'Preview a sample letter, then issue your first letter', 'employee-verification-document-authentication' ),
                'text'  => __( 'The preview uses made-up data and is not saved. Issue real letters from the Employees screen.', 'employee-verification-document-authentication' ),
            ),
        );
    }

    /** True when signatures are switched on and have a name or an image (Settings > Letters). */
    public static function signature_ok() {
        return (bool) get_option( 'evda_signature_enabled', 0 )
            && ( '' !== trim( (string) get_option( 'evda_signature_name', '' ) ) || absint( get_option( 'evda_signature_image', 0 ) ) > 0 );
    }

    /** True when the checklist should be shown to the current user. */
    public static function visible() {
        if ( ! current_user_can( 'evda_manage_settings' ) || get_option( 'evda_onboarding_dismissed' ) ) {
            return false;
        }
        foreach ( self::steps() as $step ) {
            if ( ! $step['done'] ) {
                return true;
            }
        }
        return false;
    }

    /** Prints the checklist (Dashboard screen). */
    public static function render() {
        if ( ! self::visible() ) {
            return;
        }
        $steps = self::steps();
        $done  = count( array_filter( wp_list_pluck( $steps, 'done' ) ) );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
        $created = isset( $_GET['evda_pages_created'] ) ? absint( $_GET['evda_pages_created'] ) : -1;
        ?>
        <div class="ev-card evda-onboarding" role="region" aria-labelledby="evda-onboarding-title">
            <div class="evda-onboarding__head">
                <h2 id="evda-onboarding-title"><?php esc_html_e( 'Get started', 'employee-verification-document-authentication' ); ?></h2>
                <span class="evda-onboarding__progress">
                    <?php
                    /* translators: 1: steps done, 2: total steps */
                    printf( esc_html__( '%1$d of %2$d done', 'employee-verification-document-authentication' ), absint( $done ), count( $steps ) );
                    ?>
                </span>
            </div>
            <?php if ( $created >= 0 ) : ?>
                <div class="notice notice-success inline"><p>
                    <?php
                    echo esc_html(
                        $created
                            /* translators: %d: number of pages */
                            ? sprintf( _n( '%d page created and selected in Settings.', '%d pages created and selected in Settings.', $created, 'employee-verification-document-authentication' ), $created )
                            : __( 'Your verification pages were already set up. Nothing was created.', 'employee-verification-document-authentication' )
                    );
                    ?>
                </p></div>
            <?php endif; ?>
            <ol class="evda-onboarding__steps">
                <?php foreach ( $steps as $key => $step ) : ?>
                    <li class="evda-onboarding__step <?php echo $step['done'] ? 'is-done' : ''; ?>">
                        <span class="evda-onboarding__mark" aria-hidden="true"><?php echo $step['done'] ? '✔' : '○'; ?></span>
                        <span class="screen-reader-text"><?php echo esc_html( $step['done'] ? __( 'Done:', 'employee-verification-document-authentication' ) : __( 'To do:', 'employee-verification-document-authentication' ) ); ?></span>
                        <span class="evda-onboarding__body">
                            <strong><?php echo esc_html( $step['title'] ); ?></strong>
                            <span class="description"><?php echo esc_html( $step['text'] ); ?></span>
                            <?php if ( ! $step['done'] ) : ?>
                                <span class="evda-onboarding__actions"><?php self::step_actions( $key ); ?></span>
                            <?php endif; ?>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ol>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="evda-onboarding__dismiss">
                <input type="hidden" name="action" value="evda_onboarding_dismiss">
                <?php wp_nonce_field( 'evda_onboarding_dismiss' ); ?>
                <button type="submit" class="button-link"><?php esc_html_e( 'Hide this checklist', 'employee-verification-document-authentication' ); ?></button>
            </form>
        </div>
        <?php
    }

    /** Buttons and links for one step. */
    private static function step_actions( $key ) {
        switch ( $key ) {
            case 'pages':
                ?>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
                    <input type="hidden" name="action" value="evda_onboarding_pages">
                    <?php wp_nonce_field( 'evda_onboarding_pages' ); ?>
                    <button type="submit" class="button button-primary"><?php esc_html_e( 'Create the two pages for me', 'employee-verification-document-authentication' ); ?></button>
                </form>
                <span class="description"><?php esc_html_e( 'Publishes "Document Verification" and "Employee Verification" pages with the shortcodes and selects them in Settings. Pages you already chose are kept.', 'employee-verification-document-authentication' ); ?></span>
                <a href="<?php echo esc_url( EVDA_Settings::url( 'general' ) ); ?>"><?php esc_html_e( 'Or choose existing pages', 'employee-verification-document-authentication' ); ?></a>
                <?php
                break;
            case 'logo':
                ?>
                <a class="button" href="<?php echo esc_url( EVDA_Settings::url( 'general' ) ); ?>"><?php esc_html_e( 'Choose a logo', 'employee-verification-document-authentication' ); ?></a>
                <?php
                break;
            case 'signature':
                ?>
                <a class="button" href="<?php echo esc_url( EVDA_Settings::url( 'letters' ) . '#evda-signature' ); ?>"><?php esc_html_e( 'Add a signature', 'employee-verification-document-authentication' ); ?></a>
                <?php
                break;
            case 'employee':
                if ( current_user_can( 'evda_manage_employees' ) ) :
                    ?>
                    <a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=evda-employees&action=add' ), 'evda_add_employee' ) ); ?>"><?php esc_html_e( 'Add an employee', 'employee-verification-document-authentication' ); ?></a>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=evda-employees' ) ); ?>"><?php esc_html_e( 'Import a CSV file', 'employee-verification-document-authentication' ); ?></a>
                    <?php
                endif;
                break;
            case 'letter':
                ?>
                <a class="button" target="_blank" rel="noopener" href="<?php echo esc_url( EVDA_Settings::preview_url( 'experience' ) ); ?>"><?php esc_html_e( 'Preview a sample letter', 'employee-verification-document-authentication' ); ?></a>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=evda-employees' ) ); ?>"><?php esc_html_e( 'Issue a letter', 'employee-verification-document-authentication' ); ?></a>
                <?php
                break;
        }
    }

    /**
     * "Create the two pages for me": creates only the pages that are missing and
     * selects them. Existing choices are never replaced.
     */
    public static function handle_create_pages() {
        check_admin_referer( 'evda_onboarding_pages' );
        if ( ! current_user_can( 'evda_manage_settings' ) || ! current_user_can( 'publish_pages' ) ) {
            wp_die( esc_html__( 'You do not have permission to do this.', 'employee-verification-document-authentication' ) );
        }
        $pages   = array(
            'evda_document_verification_page' => array( __( 'Document Verification', 'employee-verification-document-authentication' ), '[evda_document_verification]' ),
            'evda_employee_verification_page' => array( __( 'Employee Verification', 'employee-verification-document-authentication' ), '[evda_employee_verification]' ),
        );
        $created = 0;
        foreach ( $pages as $option => $page ) {
            if ( self::page_ok( $option ) ) {
                continue;
            }
            $id = wp_insert_post(
                array(
                    'post_type'    => 'page',
                    'post_status'  => 'publish',
                    'post_title'   => $page[0],
                    'post_content' => '<!-- wp:shortcode -->' . $page[1] . '<!-- /wp:shortcode -->',
                ),
                true
            );
            if ( ! is_wp_error( $id ) && $id ) {
                update_option( $option, (int) $id );
                $created++;
            }
        }
        if ( $created ) {
            EVDA_Audit_Log::record( 'settings_changed', 'settings', 'onboarding_pages', array( 'pages_created' => $created ) );
        }
        wp_safe_redirect( add_query_arg( 'evda_pages_created', $created, admin_url( 'admin.php?page=evda-dashboard' ) ) );
        exit;
    }

    public static function handle_dismiss() {
        check_admin_referer( 'evda_onboarding_dismiss' );
        if ( ! current_user_can( 'evda_manage_settings' ) ) {
            wp_die( esc_html__( 'You do not have permission to do this.', 'employee-verification-document-authentication' ) );
        }
        update_option( 'evda_onboarding_dismissed', 1, false );
        wp_safe_redirect( admin_url( 'admin.php?page=evda-dashboard' ) );
        exit;
    }
}
