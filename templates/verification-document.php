<?php
/**
 * Template: document verification ([evda_document_verification]).
 *
 * To change it, copy this file to yourtheme/evda/verification-document.php.
 * Every value in $evda is plain text; escape it when you print it, as below.
 * Keep the field names (id / evda_doc_id / evda_verify_doc and evda_doc_check):
 * the plugin reads them.
 *
 * Available in $evda:
 * heading, intro, button, show_form (bool), form_action, method (get|post), carry_args (array),
 * field_name, field_label, placeholder, vid, factor (null or array: name, label, type, hint),
 * error, banner (null or array: state, title, text), doc (row or null), status,
 * rows (array of [label, value]), newer_url, download_url, verify_url, qr_uri, logo_url, company,
 * photo_url (1.9.0: the photo of a valid ID card, otherwise '').
 * 2.0.0: result_first (bool: the ID came from a link or QR code, so the result is shown above
 * the form), again_intro (form introduction under a result), trust (null, or array: checks,
 * fingerprint, official_host, receipt; printed by the verification-checks.php part),
 * not_found_help (null, or array: id_hint, report_url).
 * The search button is named evda_go so the plugin can tell a typed search from a link.
 *
 * @package employee-verification-document-authentication
 * @since   1.7.0 (the evda_document_result_actions hook since 1.8.1, photo_url since 1.9.0, 2.0.0 values above)
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$evda_icons = array(
    'valid'      => '✔',
    'revoked'    => '✖',
    'expired'    => '⏱',
    'superseded' => '↻',
    'suspended'  => '⏸',
    'not_found'  => '?',
);
?>
<?php
$evda_result_first = ! empty( $evda['result_first'] );
// The form is built first and printed above or below the result (2.0.0).
ob_start();
?>
    <?php if ( $evda['show_form'] ) : ?>
        <?php $evda_intro = $evda_result_first && ! empty( $evda['again_intro'] ) ? $evda['again_intro'] : $evda['intro']; ?>
        <?php if ( '' !== $evda_intro ) : ?>
            <p class="evda-verify__intro"><?php echo esc_html( $evda_intro ); ?></p>
        <?php endif; ?>
        <form method="<?php echo esc_attr( $evda['method'] ); ?>" class="evda-form ev-form" action="<?php echo esc_url( $evda['form_action'] ); ?>">
            <?php foreach ( $evda['carry_args'] as $evda_key => $evda_value ) : ?>
                <?php if ( is_scalar( $evda_value ) ) : ?>
                    <input type="hidden" name="<?php echo esc_attr( $evda_key ); ?>" value="<?php echo esc_attr( $evda_value ); ?>">
                <?php endif; ?>
            <?php endforeach; ?>
            <div class="evda-form__row ev-field-row">
                <div class="evda-field">
                    <label class="evda-field__label" for="evda-doc-id"><?php echo esc_html( $evda['field_label'] ); ?></label>
                    <input type="text" id="evda-doc-id" name="<?php echo esc_attr( $evda['field_name'] ); ?>" class="evda-input ev-input"
                           placeholder="<?php echo esc_attr( $evda['placeholder'] ); ?>"
                           value="<?php echo esc_attr( $evda_result_first && $evda['doc'] ? '' : $evda['vid'] ); ?>" autocomplete="off" autocapitalize="characters" spellcheck="false" required>
                </div>
                <?php if ( $evda['factor'] ) : ?>
                    <div class="evda-field">
                        <label class="evda-field__label" for="evda-doc-check"><?php echo esc_html( $evda['factor']['label'] ); ?></label>
                        <input type="<?php echo esc_attr( $evda['factor']['type'] ); ?>" id="evda-doc-check" name="<?php echo esc_attr( $evda['factor']['name'] ); ?>" class="evda-input ev-input" autocomplete="off" aria-describedby="evda-doc-check-hint"<?php echo 'text' === $evda['factor']['type'] ? ' inputmode="numeric" maxlength="4"' : ''; ?>>
                        <small class="evda-field__hint" id="evda-doc-check-hint"><?php echo esc_html( $evda['factor']['hint'] ); ?></small>
                    </div>
                <?php endif; ?>
                <?php
                /**
                 * Fires before the search button of the document form (2.1.0), for example for a CAPTCHA.
                 * Check the answer with the evda_lookup_validate filter.
                 *
                 * @param string $form "document".
                 */
                do_action( 'evda_lookup_form_fields', 'document' );
                ?>
                <button type="submit" class="evda-btn ev-btn" name="evda_go" value="1"><?php echo esc_html( $evda['button'] ); ?></button>
            </div>
        </form>
    <?php endif; ?>

    <?php if ( '' !== $evda['error'] ) : ?>
        <div class="evda-message evda-message--error ev-result ev-error" role="alert"><?php echo esc_html( $evda['error'] ); ?></div>
    <?php endif; ?>
<?php
$evda_form_html = ob_get_clean();
?>
<div class="evda-verify evda-verify--document ev-wrap ev-document-verify<?php echo $evda_result_first ? ' evda-verify--result-first' : ''; ?>">
    <h2 class="evda-verify__heading"><?php echo esc_html( $evda['heading'] ); ?></h2>
<?php
if ( ! $evda_result_first ) {
    echo $evda_form_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above
}
?>

    <?php if ( $evda['banner'] ) : ?>
        <div class="evda-result evda-result--<?php echo esc_attr( $evda['banner']['state'] ); ?> ev-result <?php echo esc_attr( 'valid' === $evda['banner']['state'] ? 'ev-success' : 'ev-error' ); ?>" role="status" aria-live="polite">
            <div class="evda-banner evda-banner--<?php echo esc_attr( $evda['banner']['state'] ); ?>">
                <span class="evda-banner__icon" aria-hidden="true"><?php echo esc_html( $evda_icons[ $evda['banner']['state'] ] ?? '!' ); ?></span>
                <span class="evda-banner__text">
                    <strong class="evda-banner__title"><?php echo esc_html( $evda['banner']['title'] ); ?></strong>
                    <span class="evda-banner__note"><?php echo esc_html( $evda['banner']['text'] ); ?></span>
                </span>
            </div>
<?php if ( ! empty( $evda['not_found_help'] ) && ( '' !== $evda['not_found_help']['id_hint'] || '' !== $evda['not_found_help']['report_url'] ) ) : ?>
            <div class="evda-result__body evda-notfound">
                <?php if ( '' !== $evda['not_found_help']['id_hint'] ) : ?>
                    <p class="evda-notfound__hint"><?php echo esc_html( $evda['not_found_help']['id_hint'] ); ?></p>
                <?php endif; ?>
                <?php if ( '' !== $evda['not_found_help']['report_url'] ) : ?>
                    <p class="evda-notfound__report"><a href="<?php echo esc_url( $evda['not_found_help']['report_url'], array( 'http', 'https', 'mailto' ) ); ?>"><?php esc_html_e( 'Report a suspicious document', 'employee-verification-document-authentication' ); ?></a></p>
                <?php endif; ?>
            </div>
<?php endif; ?>
<?php if ( ! empty( $evda['trust'] ) ) : ?>
<?php EVDA_Shortcodes::part( 'verification-checks', $evda ); ?>
<?php endif; ?>

            <?php if ( $evda['doc'] ) : ?>
                <div class="evda-result__body">
                    <?php if ( '' !== $evda['logo_url'] ) : ?>
                        <div class="evda-result__org">
                            <img class="evda-result__logo" src="<?php echo esc_url( $evda['logo_url'] ); ?>" alt="<?php echo esc_attr( $evda['company'] ); ?>">
                        </div>
                    <?php endif; ?>
<?php if ( ! empty( $evda['photo_url'] ) ) : ?>
                    <div class="evda-result__photo">
                        <img src="<?php echo esc_url( $evda['photo_url'] ); ?>" alt="<?php esc_attr_e( 'Photo on the ID card', 'employee-verification-document-authentication' ); ?>">
                        <small><?php esc_html_e( 'Photo on the ID card', 'employee-verification-document-authentication' ); ?></small>
                    </div>
<?php endif; ?>

                    <?php if ( $evda['rows'] ) : ?>
                        <table class="evda-table ev-table">
                            <?php foreach ( $evda['rows'] as $evda_row ) : ?>
                                <tr><th scope="row"><?php echo esc_html( $evda_row[0] ); ?></th><td><?php echo esc_html( $evda_row[1] ); ?></td></tr>
                            <?php endforeach; ?>
                        </table>
                    <?php endif; ?>

                    <?php if ( '' !== $evda['newer_url'] ) : ?>
                        <p class="evda-result__link"><a href="<?php echo esc_url( $evda['newer_url'] ); ?>"><?php esc_html_e( 'Check the newer document', 'employee-verification-document-authentication' ); ?></a></p>
                    <?php endif; ?>

                    <div class="evda-result__actions">
                        <?php if ( '' !== $evda['download_url'] ) : ?>
                            <a href="<?php echo esc_url( $evda['download_url'] ); ?>" class="evda-btn evda-btn--secondary ev-btn ev-btn-download" target="_blank" rel="noopener"><?php esc_html_e( 'View Document', 'employee-verification-document-authentication' ); ?></a>
                        <?php endif; ?>
<?php
                        /**
                         * Fires inside the result actions, after the "View Document" button (1.8.1).
                         * Add-ons can print more buttons here, for example a PDF download.
                         *
                         * @param object $doc  Document row.
                         * @param array  $evda Template values.
                         */
                        do_action( 'evda_document_result_actions', $evda['doc'], $evda );
                        ?>
                        <div class="evda-qr ev-qr-wrap">
                            <?php if ( '' !== $evda['qr_uri'] ) : ?>
                                <img src="<?php echo esc_attr( $evda['qr_uri'] ); ?>" width="120" height="120" alt="<?php esc_attr_e( 'QR code of this verification page', 'employee-verification-document-authentication' ); ?>">
                            <?php else : ?>
                                <a href="<?php echo esc_url( $evda['verify_url'] ); ?>"><?php echo esc_html( $evda['verify_url'] ); ?></a>
                            <?php endif; ?>
                            <small><?php esc_html_e( 'QR code for sharing', 'employee-verification-document-authentication' ); ?></small>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
<?php
if ( $evda_result_first ) {
    echo $evda_form_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above
}
?>
</div>
