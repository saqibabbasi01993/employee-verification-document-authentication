<?php
/**
 * Template: employee verification ([evda_employee_verification]).
 *
 * To change it, copy this file to yourtheme/evda/verification-employee.php.
 * Every value in $evda is plain text; escape it when you print it, as below.
 * Keep the field names (evda_search_submit, evda_search_{field}, evda_search_check):
 * the plugin reads them.
 *
 * Available in $evda:
 * heading, intro, button, show_form (bool), search_fields (array of key, name, label,
 * placeholder, value), multi_hint, factor (null or array: name, label, type, value),
 * submitted (bool), error, employee (row or null), status_slug, status_label, show_status (bool),
 * photo_url, rows (array of [label, value]), logo_url, company.
 *
 * @package employee-verification-document-authentication
 * @since   1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) exit;
?>
<div class="evda-verify evda-verify--employee ev-wrap ev-employee-verify">
    <h2 class="evda-verify__heading"><?php echo esc_html( $evda['heading'] ); ?></h2>

    <?php if ( $evda['show_form'] ) : ?>
        <?php if ( '' !== $evda['intro'] ) : ?>
            <p class="evda-verify__intro"><?php echo esc_html( $evda['intro'] ); ?></p>
        <?php endif; ?>
        <form method="post" class="evda-form ev-form">
            <input type="hidden" name="evda_search_submit" value="1">
            <div class="evda-form__fields ev-search-fields">
                <?php foreach ( $evda['search_fields'] as $evda_field ) : ?>
                    <div class="evda-field ev-search-field-row">
                        <label class="evda-field__label ev-search-field-label" for="ev-search-<?php echo esc_attr( $evda_field['key'] ); ?>"><?php echo esc_html( $evda_field['label'] ); ?></label>
                        <input type="text" id="ev-search-<?php echo esc_attr( $evda_field['key'] ); ?>" name="<?php echo esc_attr( $evda_field['name'] ); ?>" class="evda-input ev-input"
                               placeholder="<?php echo esc_attr( $evda_field['placeholder'] ); ?>"
                               value="<?php echo esc_attr( $evda_field['value'] ); ?>" autocomplete="off">
                    </div>
                <?php endforeach; ?>

                <?php if ( '' !== $evda['multi_hint'] ) : ?>
                    <p class="evda-field__hint ev-search-hint"><?php echo esc_html( $evda['multi_hint'] ); ?></p>
                <?php endif; ?>

                <?php if ( $evda['factor'] ) : ?>
                    <div class="evda-field evda-field--check">
                        <label class="evda-field__label" for="evda-search-check"><?php echo esc_html( $evda['factor']['label'] ); ?> <span class="evda-required" aria-hidden="true">*</span></label>
                        <input type="<?php echo esc_attr( $evda['factor']['type'] ); ?>" id="evda-search-check" name="<?php echo esc_attr( $evda['factor']['name'] ); ?>" class="evda-input ev-input" value="<?php echo esc_attr( $evda['factor']['value'] ); ?>" autocomplete="off" required<?php echo 'text' === $evda['factor']['type'] ? ' inputmode="numeric" maxlength="4"' : ''; ?>>
                    </div>
                <?php endif; ?>

                <?php
                /**
                 * Fires before the search button of the employee form (2.1.0), for example for a CAPTCHA.
                 * Check the answer with the evda_lookup_validate filter.
                 *
                 * @param string $form "employee".
                 */
                do_action( 'evda_lookup_form_fields', 'employee' );
                ?>
                <button type="submit" class="evda-btn ev-btn ev-btn-search"><?php echo esc_html( $evda['button'] ); ?></button>
            </div>
        </form>
    <?php endif; ?>

    <?php if ( $evda['submitted'] && '' !== $evda['error'] ) : ?>
        <div class="evda-result evda-result--not_found ev-result ev-error" role="status" aria-live="polite">
            <div class="evda-banner evda-banner--not_found">
                <span class="evda-banner__icon" aria-hidden="true">?</span>
                <span class="evda-banner__text">
                    <strong class="evda-banner__title"><?php esc_html_e( 'Not found', 'employee-verification-document-authentication' ); ?></strong>
                    <span class="evda-banner__note"><?php echo esc_html( $evda['error'] ); ?></span>
                </span>
            </div>
        </div>
    <?php endif; ?>

    <?php if ( $evda['employee'] ) : ?>
        <div class="evda-result evda-result--valid ev-result ev-success" role="status" aria-live="polite">
            <div class="evda-banner evda-banner--valid">
                <span class="evda-banner__icon" aria-hidden="true">✔</span>
                <span class="evda-banner__text">
                    <strong class="evda-banner__title"><?php esc_html_e( 'Verified', 'employee-verification-document-authentication' ); ?></strong>
                    <span class="evda-banner__note">
                        <?php
                        echo esc_html(
                            '' !== $evda['company']
                                /* translators: %s: organisation name */
                                ? sprintf( __( 'This person is in the staff records of %s.', 'employee-verification-document-authentication' ), $evda['company'] )
                                : __( 'This person is in the staff records of this organisation.', 'employee-verification-document-authentication' )
                        );
                        ?>
                    </span>
                </span>
            </div>
            <div class="evda-result__body">
                <?php if ( '' !== $evda['logo_url'] ) : ?>
                    <div class="evda-result__org">
                        <img class="evda-result__logo" src="<?php echo esc_url( $evda['logo_url'] ); ?>" alt="<?php echo esc_attr( $evda['company'] ); ?>">
                    </div>
                <?php endif; ?>
                <div class="evda-person">
                    <?php if ( '' !== $evda['photo_url'] ) : ?>
                        <img src="<?php echo esc_url( $evda['photo_url'] ); ?>" alt="<?php echo esc_attr( $evda['employee']->full_name ); ?>" class="evda-person__photo ev-photo">
                    <?php endif; ?>
                    <?php if ( $evda['show_status'] ) : ?>
                        <span class="evda-pill evda-pill--<?php echo esc_attr( $evda['status_slug'] ); ?> ev-badge ev-badge-<?php echo esc_attr( $evda['status_slug'] ); ?>"><?php echo esc_html( $evda['status_label'] ); ?></span>
                    <?php endif; ?>
                </div>
                <table class="evda-table ev-table">
                    <?php foreach ( $evda['rows'] as $evda_row ) : ?>
                        <tr><th scope="row"><?php echo esc_html( $evda_row[0] ); ?></th><td><?php echo esc_html( $evda_row[1] ); ?></td></tr>
                    <?php endforeach; ?>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>
