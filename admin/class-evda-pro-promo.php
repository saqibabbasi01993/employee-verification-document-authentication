<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Information about the Pro add-on (1.8.0), within the limits the plan sets
 * (section 4) and the WordPress.org guidelines allow:
 *
 * - one "Pro" item at the end of the plugin menu, leading to a comparison page;
 * - one dismissible notice, only on the plugin's own Dashboard, only after 10
 *   documents have been issued, never again once dismissed;
 * - nothing in the free plugin is locked, disabled or badged, nothing is tracked,
 *   and nothing is shown at all while the Pro add-on is active.
 *
 * The link goes to EVDA_PRO_URL (constant) or the "evda_pro_url" filter.
 *
 * Plugins screen (1.9.3): a "Go Pro" link next to Deactivate (hidden while Pro is
 * active) and five stars after "View details" that open the WordPress.org review
 * form (address from the "evda_review_url" filter).
 */
class EVDA_Pro_Promo {


    /** Documents issued before the notice may appear. */
    const NOTICE_AFTER = 10;

    public static function register_hooks() {
        add_action( 'evda_admin_menu', array( __CLASS__, 'add_menu' ), 99 );
        add_action( 'admin_post_evda_dismiss_pro_notice', array( __CLASS__, 'handle_dismiss' ) );
        add_filter( 'plugin_action_links_' . plugin_basename( EVDA_PLUGIN_FILE ), array( __CLASS__, 'action_links' ) );
        add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'plugins_screen_style' ) );
    }

    /** Address of the WordPress.org "add a review" form (1.9.3). */
    public static function review_url() {
        $url = 'https://wordpress.org/support/plugin/employee-verification-document-authentication/reviews/#new-post';
        /**
         * Filters the address the five stars on the Plugins screen open.
         *
         * @param string $url
         */
        return (string) apply_filters( 'evda_review_url', $url );
    }

    /**
     * "Go Pro" after Settings / Deactivate on the Plugins screen (1.9.3).
     *
     * @param array $links
     * @return array
     */
    public static function action_links( $links ) {
        if ( self::pro_active() || ! is_array( $links ) ) {
            return $links;
        }
        $links['evda_go_pro'] = sprintf(
            '<a href="%1$s" class="evda-go-pro" target="_blank" rel="noopener noreferrer" aria-label="%2$s">%3$s</a>',
            esc_url( self::url() ),
            esc_attr__( 'Go Pro: Employee Verification & Document Authentication Pro (opens in a new tab)', 'employee-verification-document-authentication' ),
            esc_html__( 'Go Pro', 'employee-verification-document-authentication' )
        );
        return $links;
    }

    /**
     * Five stars after "View details" on this plugin's row (1.9.3).
     *
     * @param array  $meta
     * @param string $file
     * @return array
     */
    public static function row_meta( $meta, $file ) {
        if ( plugin_basename( EVDA_PLUGIN_FILE ) !== $file || ! is_array( $meta ) ) {
            return $meta;
        }
        $label   = __( 'Rate Employee Verification & Document Authentication on WordPress.org (opens in a new tab)', 'employee-verification-document-authentication' );
        $meta[] = sprintf(
            '<a href="%1$s" class="evda-rate-stars" target="_blank" rel="noopener noreferrer" aria-label="%2$s" title="%3$s">%4$s</a>',
            esc_url( self::review_url() ),
            esc_attr( $label ),
            esc_attr__( 'Rate this plugin', 'employee-verification-document-authentication' ),
            str_repeat( '<span class="dashicons dashicons-star-filled" aria-hidden="true"></span>', 5 )
        );
        return $meta;
    }

    /** Styles for the two links, only on the Plugins screen (1.9.3). */
    public static function plugins_screen_style( $hook ) {
        if ( 'plugins.php' !== $hook ) {
            return;
        }
        wp_enqueue_style( 'evda-plugins-screen', EVDA_PLUGIN_URL . 'assets/css/plugins-screen.css', array( 'dashicons' ), evda_asset_version( 'assets/css/plugins-screen.css' ) );
    }

    /** True when the Pro add-on is installed and active. */
    public static function pro_active() {
        return defined( 'EVDA_PRO_VERSION' ) || class_exists( 'EVDA_Pro' );
    }

    /** Address of the Pro information page. */
    public static function url() {
        $url = defined( 'EVDA_PRO_URL' ) ? (string) EVDA_PRO_URL : 'https://skfreelancers.com/evda-pro/';
        /**
         * Filters the address of the Pro information page.
         *
         * @param string $url
         */
        return (string) apply_filters( 'evda_pro_url', $url );
    }

    public static function add_menu() {
        if ( self::pro_active() ) {
            return;
        }
        add_submenu_page( 'evda-dashboard', __( 'Pro add-on', 'employee-verification-document-authentication' ), __( 'Pro', 'employee-verification-document-authentication' ), 'evda_manage_settings', 'evda-pro', array( __CLASS__, 'render_page' ) );
    }

    /** Free and Pro features side by side (plan section 4). */
    public static function comparison() {
        return array(
            __( 'Employees', 'employee-verification-document-authentication' )     => array( __( 'Unlimited employees, custom fields, archive, CSV import and export', 'employee-verification-document-authentication' ), __( 'Dropdown, file and image fields, validation rules, import with column mapping', 'employee-verification-document-authentication' ) ),
            __( 'Letters', 'employee-verification-document-authentication' )       => array( __( 'All built-in letter types, unlimited custom types, extra fields, rich template editor with preview, print to PDF from the browser', 'employee-verification-document-authentication' ), __( 'Four more letter designs (Modern, Executive, Sidebar, Contemporary), real PDF download, PDF attached to emails, letterhead background, several signatories, A4 or US Letter', 'employee-verification-document-authentication' ) ),
            __( 'ID cards', 'employee-verification-document-authentication' )      => array( __( 'Employee ID cards with photo and QR code, printed from the browser on A4, US Letter or a card printer, emailed to the employee, revoke and reissue', 'employee-verification-document-authentication' ), __( 'Four more card designs (Modern, Sidebar, Corporate landscape, Campus), PDF of the card, PDF attached to the email, company branding per card, issue ID cards to many employees at once', 'employee-verification-document-authentication' ) ),
            __( 'Issuing', 'employee-verification-document-authentication' )       => array( __( 'One letter at a time', 'employee-verification-document-authentication' ), __( 'Bulk actions: issue a letter to many selected employees at once, unlimited background bulk issue, CSV-driven issue with per-row fields, scheduled issue', 'employee-verification-document-authentication' ) ),
            __( 'Documents', 'employee-verification-document-authentication' )     => array( __( 'Search, filters, details and history; revoke, reactivate, reissue, freeze and email again one letter at a time', 'employee-verification-document-authentication' ), __( 'Bulk actions on many letters at once: revoke with one reason, freeze content, email again, export to CSV', 'employee-verification-document-authentication' ) ),
            __( 'Integrity', 'employee-verification-document-authentication' )     => array( __( 'Wording fixed at issue, statuses, expiry, revoke with reason, reissue, reference numbers', 'employee-verification-document-authentication' ), __( 'Check of PDF files against the original, digitally signed PDFs', 'employee-verification-document-authentication' ) ),
            __( 'Verification', 'employee-verification-document-authentication' )  => array( __( 'Two shortcodes, QR codes, second detail, rate limiting, short links, responsive result pages', 'employee-verification-document-authentication' ), __( 'Verification page builder, custom result layouts, white label', 'employee-verification-document-authentication' ) ),
            __( 'Logs', 'employee-verification-document-authentication' )          => array( __( 'Activity and verification logs, kept up to 90 days', 'employee-verification-document-authentication' ), __( 'Unlimited retention, CSV export, alerts on failed attempts, analytics and scheduled reports', 'employee-verification-document-authentication' ) ),
            __( 'Email', 'employee-verification-document-authentication' )         => array( __( 'Templates per letter type, From name and address, test email, log', 'employee-verification-document-authentication' ), __( 'Expiry reminders, revocation notices to the employee', 'employee-verification-document-authentication' ) ),
            __( 'People', 'employee-verification-document-authentication' )        => array( __( 'HR Manager and HR Officer roles', 'employee-verification-document-authentication' ), __( 'Department-scoped permissions, approval workflow', 'employee-verification-document-authentication' ) ),
            __( 'Workflow', 'employee-verification-document-authentication' )      => array( __( 'Not included', 'employee-verification-document-authentication' ), __( 'Verification requests portal, employee self-service portal', 'employee-verification-document-authentication' ) ),
            __( 'Integrations', 'employee-verification-document-authentication' )  => array( __( 'Developer actions and filters', 'employee-verification-document-authentication' ), __( 'REST API with keys, webhooks', 'employee-verification-document-authentication' ) ),
            __( 'Organisations', 'employee-verification-document-authentication' ) => array( __( 'One company profile', 'employee-verification-document-authentication' ), __( 'Several company profiles (branches or legal entities)', 'employee-verification-document-authentication' ) ),
            __( 'Privacy', 'employee-verification-document-authentication' )       => array( __( 'Personal data export and erase, log retention setting', 'employee-verification-document-authentication' ), __( 'Automatic anonymising of former employees after a set time', 'employee-verification-document-authentication' ) ),
            __( 'Backup', 'employee-verification-document-authentication' )        => array( __( 'Full export and restore', 'employee-verification-document-authentication' ), __( 'Scheduled automatic backups', 'employee-verification-document-authentication' ) ),
        );
    }

    public static function render_page() {
        if ( ! current_user_can( 'evda_manage_settings' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'employee-verification-document-authentication' ) );
        }
        ?>
        <div class="wrap ev-admin-wrap evda-pro-page">
            <h1><?php esc_html_e( 'Pro add-on', 'employee-verification-document-authentication' ); ?></h1>
            <p class="evda-pro-intro"><?php esc_html_e( 'The free plugin is complete: everything needed to issue, verify and protect letters is free, and stays free. Pro is a separate add-on for organisations that issue many letters, have several HR staff or need to connect other systems. Your data always stays in this plugin, so adding or removing Pro never moves or deletes anything.', 'employee-verification-document-authentication' ); ?></p>
            <table class="widefat striped evda-pro-table">
                <thead>
                    <tr>
                        <th scope="col"><?php esc_html_e( 'Area', 'employee-verification-document-authentication' ); ?></th>
                        <th scope="col"><?php esc_html_e( 'Free (this plugin)', 'employee-verification-document-authentication' ); ?></th>
                        <th scope="col"><?php esc_html_e( 'Pro add-on', 'employee-verification-document-authentication' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( self::comparison() as $area => $cols ) : ?>
                        <tr>
                            <th scope="row"><?php echo esc_html( $area ); ?></th>
                            <td><?php echo esc_html( $cols[0] ); ?></td>
                            <td><?php echo esc_html( $cols[1] ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p><a class="button button-primary button-hero" href="<?php echo esc_url( self::url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Learn more about Pro', 'employee-verification-document-authentication' ); ?> <span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'employee-verification-document-authentication' ); ?></span></a></p>
            <p class="description"><?php esc_html_e( 'Security features are never part of Pro. Support for the free plugin is on the WordPress.org forum.', 'employee-verification-document-authentication' ); ?></p>
        </div>
        <?php
    }

    /** True when the one-time notice may be shown. */
    public static function notice_due() {
        return ! self::pro_active()
            && current_user_can( 'evda_manage_settings' )
            && ! get_option( 'evda_pro_notice_dismissed' )
            && EVDA_Document::count_all() >= self::NOTICE_AFTER;
    }

    /** Prints the notice (Dashboard screen only). */
    public static function render_notice() {
        if ( ! self::notice_due() ) {
            return;
        }
        ?>
        <div class="notice notice-info evda-pro-notice">
            <p>
                <?php
                printf(
                    /* translators: %d: number of documents */
                    esc_html__( 'You have issued %d or more letters with Employee Verification. If you issue letters in large batches, need PDF attachments or want verification requests from employers, the Pro add-on may help.', 'employee-verification-document-authentication' ),
                    absint( self::NOTICE_AFTER )
                );
                ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=evda-pro' ) ); ?>"><?php esc_html_e( 'Compare free and Pro', 'employee-verification-document-authentication' ); ?></a>
            </p>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="evda_dismiss_pro_notice">
                <?php wp_nonce_field( 'evda_dismiss_pro_notice' ); ?>
                <p><button type="submit" class="button button-small"><?php esc_html_e( 'Dismiss, don\'t show again', 'employee-verification-document-authentication' ); ?></button></p>
            </form>
        </div>
        <?php
    }

    public static function handle_dismiss() {
        check_admin_referer( 'evda_dismiss_pro_notice' );
        if ( ! current_user_can( 'evda_manage_settings' ) ) {
            wp_die( esc_html__( 'You do not have permission to do this.', 'employee-verification-document-authentication' ) );
        }
        update_option( 'evda_pro_notice_dismissed', 1, false );
        wp_safe_redirect( admin_url( 'admin.php?page=evda-dashboard' ) );
        exit;
    }
}
