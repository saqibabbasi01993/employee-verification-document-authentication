<?php
/**
 * Template part: "What was checked", official site and verification receipt (2.0.0).
 *
 * Printed inside the document result by verification-document.php when
 * Settings > Verification > "Show what was checked" is on.
 * To change it, copy this file to yourtheme/evda/verification-checks.php.
 *
 * Available in $evda['trust']:
 * checks (list of array: key, state ok|fail|warn, text), fingerprint ('' or XXXX-XXXX),
 * official_host (host name), receipt (null, or array: reference, checked_at, page_url, site).
 * Every value is plain text; escape it when you print it.
 *
 * @package employee-verification-document-authentication
 * @since   2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$evda_trust = $evda['trust'];
$evda_marks = array(
    'ok'   => '✔',
    'fail' => '✖',
    'warn' => '!',
);
?>
            <div class="evda-checks">
                <?php if ( ! empty( $evda_trust['receipt'] ) ) : ?>
                    <div class="evda-receipt" aria-hidden="true">
                        <p class="evda-receipt__title"><?php esc_html_e( 'Verification receipt', 'employee-verification-document-authentication' ); ?></p>
                        <p>
                            <?php
                            /* translators: 1: date and time, 2: address of the verification page */
                            echo esc_html( sprintf( __( 'Checked on %1$s at %2$s', 'employee-verification-document-authentication' ), $evda_trust['receipt']['checked_at'], $evda_trust['receipt']['page_url'] ) );
                            ?>
                        </p>
                        <p>
                            <?php esc_html_e( 'Check reference:', 'employee-verification-document-authentication' ); ?>
                            <strong class="evda-receipt__ref"><?php echo esc_html( $evda_trust['receipt']['reference'] ); ?></strong>
                        </p>
                        <p class="evda-receipt__note">
                            <?php
                            /* translators: %s: organisation or site name */
                            echo esc_html( sprintf( __( '%s can confirm this check from its records with the check reference.', 'employee-verification-document-authentication' ), $evda_trust['receipt']['site'] ) );
                            ?>
                        </p>
                    </div>
                <?php endif; ?>

                <h3 class="evda-checks__title"><?php esc_html_e( 'What was checked', 'employee-verification-document-authentication' ); ?></h3>
                <ul class="evda-checks__list">
                    <?php foreach ( $evda_trust['checks'] as $evda_check ) : ?>
                        <li class="evda-check evda-check--<?php echo esc_attr( $evda_check['state'] ); ?>">
                            <span class="evda-check__mark" aria-hidden="true"><?php echo esc_html( $evda_marks[ $evda_check['state'] ] ?? '!' ); ?></span>
                            <span class="screen-reader-text">
                                <?php
                                echo esc_html(
                                    'ok' === $evda_check['state'] ? __( 'Passed:', 'employee-verification-document-authentication' )
                                    : ( 'fail' === $evda_check['state'] ? __( 'Failed:', 'employee-verification-document-authentication' ) : __( 'Warning:', 'employee-verification-document-authentication' ) )
                                );
                                ?>
                            </span>
                            <span class="evda-check__text"><?php echo esc_html( $evda_check['text'] ); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <?php if ( '' !== $evda_trust['fingerprint'] ) : ?>
                    <p class="evda-checks__fingerprint">
                        <?php esc_html_e( 'Fingerprint:', 'employee-verification-document-authentication' ); ?>
                        <strong class="evda-mono"><?php echo esc_html( $evda_trust['fingerprint'] ); ?></strong>
                        <span><?php esc_html_e( 'If the document shows a fingerprint, it must be the same.', 'employee-verification-document-authentication' ); ?></span>
                    </p>
                <?php endif; ?>

                <p class="evda-official">
                    <?php
                    /* translators: 1: official host name, for example verify.example.com, 2: the same host name */
                    echo esc_html( sprintf( __( 'Official site: %1$s. Only trust this result if the address bar of your browser shows %2$s and it matches the address printed on the document.', 'employee-verification-document-authentication' ), $evda_trust['official_host'], $evda_trust['official_host'] ) );
                    ?>
                </p>

                <?php if ( ! empty( $evda_trust['receipt'] ) ) : ?>
                    <p class="evda-checks__receipt">
                        <button type="button" class="evda-btn evda-btn--secondary evda-receipt-btn"><?php esc_html_e( 'Print verification receipt', 'employee-verification-document-authentication' ); ?></button>
                    </p>
                <?php endif; ?>
            </div>
