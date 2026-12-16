<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Things that happen after a public check (2.1.0).
 *
 * - F-2.1-04: after the first successful public check of a letter issued on this site
 *   (by a visitor who is not logged in), the Dashboard asks once for a review.
 *   Option evda_review_notice: missing = not yet, "due", "reviewed" or "dismissed".
 * - F-2.1-05: optional email to the employee when one of their documents is checked
 *   (option evda_notify_on_check, off by default). At most one email per document per
 *   day, sent in the background by WP-Cron, without the visitor's address.
 */
class EVDA_Notify {

    const REVIEW_OPTION = 'evda_review_notice';
    const CHECK_HOOK    = 'evda_send_check_notice';

    public static function register_hooks() {
        add_action( self::CHECK_HOOK, array( __CLASS__, 'send_check_notice' ), 10, 3 );
        if ( is_admin() ) {
            add_action( 'admin_post_evda_review_notice', array( __CLASS__, 'handle_review_notice' ) );
        }
    }

    /** "Tell employees when their document is checked". */
    public static function notify_on_check() {
        return (bool) get_option( 'evda_notify_on_check', 0 );
    }

    /**
     * Called by the document verification shortcode after a document was found.
     *
     * @param object $doc    Document row.
     * @param string $status Effective status shown to the visitor.
     */
    public static function after_public_check( $doc, $status ) {
        if ( ! $doc ) {
            return;
        }
        $staff = is_user_logged_in() && current_user_can( 'evda_view' );

        // F-2.1-04: a real visitor checked a letter this site issued (imported records do not count).
        if ( ! is_user_logged_in() && 'valid' === $status && empty( $doc->is_manual ) && false === get_option( self::REVIEW_OPTION, false ) ) {
            add_option( self::REVIEW_OPTION, 'due', '', false );
        }

        // F-2.1-05.
        if ( $staff || ! self::notify_on_check() ) {
            return;
        }
        $key = 'evda_chk_' . (int) $doc->id;
        if ( false !== get_transient( $key ) ) {
            return; // Already told today.
        }
        set_transient( $key, 1, DAY_IN_SECONDS );
        wp_schedule_single_event( time(), self::CHECK_HOOK, array( (int) $doc->id, (string) $status, current_time( 'mysql' ) ) );
    }

    /**
     * WP-Cron: emails the employee that one of their documents was checked.
     *
     * @param int    $doc_id     Document row ID.
     * @param string $status     Status shown to the visitor.
     * @param string $checked_at Site-local time of the check (Y-m-d H:i:s).
     */
    public static function send_check_notice( $doc_id, $status, $checked_at ) {
        if ( ! self::notify_on_check() ) {
            return; // Switched off since the check was scheduled.
        }
        $doc = EVDA_Document::get_by_id( (int) $doc_id );
        if ( ! $doc ) {
            return;
        }
        $employee = EVDA_Employee::get_by_employee_id( $doc->employee_id );
        if ( ! $employee || empty( $employee->email ) || ! is_email( $employee->email ) ) {
            return;
        }
        $sent = EVDA_Email::send_check_notice( $employee, $doc, (string) $status, (string) $checked_at );
        EVDA_Audit_Log::record( 'check_notified', 'document', $doc->verification_id, array( 'email' => $employee->email, 'sent' => $sent ? 1 : 0 ) );
    }

    // ---------------------------------------------------------------------
    // Review request (F-2.1-04)
    // ---------------------------------------------------------------------

    /** True when the review request should be shown (never together with the Pro notice). */
    public static function review_due() {
        return 'due' === get_option( self::REVIEW_OPTION, false )
            && current_user_can( 'evda_manage_settings' )
            && ! ( class_exists( 'EVDA_Pro_Promo' ) && EVDA_Pro_Promo::notice_due() );
    }

    /** Prints the review request (Dashboard screen). */
    public static function render_review_notice() {
        if ( ! self::review_due() ) {
            return;
        }
        $base = admin_url( 'admin-post.php?action=evda_review_notice' );
        ?>
        <div class="notice notice-success evda-review-notice">
            <p><strong><?php esc_html_e( 'Someone just checked one of your letters on your verification page.', 'employee-verification-document-authentication' ); ?></strong></p>
            <p><?php esc_html_e( 'That is the plugin doing its job: one less call or email for your HR team. If it helps you, a short review on WordPress.org helps other organisations find it. This message is shown only once.', 'employee-verification-document-authentication' ); ?></p>
            <p>
                <a class="button button-primary" target="_blank" rel="noopener" href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'do', 'review', $base ), 'evda_review_notice' ) ); ?>"><?php esc_html_e( 'Leave a review', 'employee-verification-document-authentication' ); ?></a>
                <a href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'do', 'dismiss', $base ), 'evda_review_notice' ) ); ?>"><?php esc_html_e( 'No thanks', 'employee-verification-document-authentication' ); ?></a>
            </p>
        </div>
        <?php
    }

    /** "Leave a review" (opens the review form) and "No thanks". Either way the notice is gone for good. */
    public static function handle_review_notice() {
        check_admin_referer( 'evda_review_notice' );
        if ( ! current_user_can( 'evda_manage_settings' ) ) {
            wp_die( esc_html__( 'You do not have permission to do this.', 'employee-verification-document-authentication' ) );
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked above
        $do = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
        update_option( self::REVIEW_OPTION, 'review' === $do ? 'reviewed' : 'dismissed', false );
        if ( 'review' === $do ) {
            // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the review form is on wordpress.org
            wp_redirect( esc_url_raw( EVDA_Pro_Promo::review_url() ) );
            exit;
        }
        wp_safe_redirect( admin_url( 'admin.php?page=evda-dashboard' ) );
        exit;
    }
}
