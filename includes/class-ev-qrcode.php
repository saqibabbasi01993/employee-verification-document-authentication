<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * QR codes for verification links.
 *
 * Since 1.5.0 every QR code is generated on this site by EVDA_QR_Encoder.
 * No external service is contacted, so codes work on intranets and offline
 * hosts, pages load faster, and verification links are never sent to a third party.
 *
 * The image format is SVG, which stays sharp at any print size.
 */
class EVDA_QRCode {

    /**
     * SVG markup of the QR code for a URL.
     *
     * @param string $url URL to encode.
     * @return string SVG markup, or an empty string if the URL cannot be encoded.
     */
    public static function svg( $url ) {
        $url = (string) $url;
        if ( '' === $url ) {
            return '';
        }

        $cache_key = 'qr_' . md5( $url );
        $cached    = wp_cache_get( $cache_key, 'evda' );
        if ( is_string( $cached ) && '' !== $cached ) {
            return $cached;
        }

        $matrix = EVDA_QR_Encoder::encode( $url );
        if ( ! is_array( $matrix ) ) {
            return '';
        }

        $svg = EVDA_QR_Encoder::to_svg( $matrix, 4 );
        wp_cache_set( $cache_key, $svg, 'evda', DAY_IN_SECONDS );
        return $svg;
    }

    /**
     * The QR code as a data: URI for use in an <img> tag.
     *
     * @param string $url URL to encode.
     * @return string data URI, or an empty string on failure.
     */
    public static function data_uri( $url ) {
        $svg = self::svg( $url );
        return '' === $svg ? '' : 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- image data URI
    }

    /**
     * Base64 of the QR image. Kept for backward compatibility.
     * Note: since 1.5.0 the image is SVG (image/svg+xml), not PNG.
     *
     * @param string $url URL to encode.
     * @return string Base64 string, or an empty string on failure.
     */
    public static function generate_base64( $url ) {
        $svg = self::svg( $url );
        return '' === $svg ? '' : base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- image data
    }

    /**
     * An <img> tag for pages, or a plain link if the code could not be generated.
     *
     * @param string $url  URL to encode.
     * @param int    $size Width and height in pixels.
     * @return string HTML.
     */
    public static function img_tag( $url, $size = 120 ) {
        $uri = self::data_uri( $url );
        if ( '' !== $uri ) {
            return '<img src="' . esc_attr( $uri ) . '" width="' . absint( $size ) . '" height="' . absint( $size ) . '" alt="' . esc_attr__( 'QR Code', 'employee-verification-document-authentication' ) . '">';
        }
        return '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $url ) . '</a>';
    }

    /**
     * URL of the QR image endpoint on this site for a verification URL.
     * Used by letters, where the image is referenced by URL.
     *
     * @param string $url Verification URL to encode.
     * @return string Endpoint URL.
     */
    public static function endpoint_url( $url ) {
        return admin_url( 'admin-ajax.php' ) . '?action=evda_qr_image&data=' . rawurlencode( $url ) . '&token=' . rawurlencode( wp_hash( $url ) );
    }

    /**
     * For letters: an <img> tag pointing at this site's own QR endpoint.
     *
     * @param string $url  URL to encode.
     * @param int    $size Width and height in pixels.
     * @return string HTML.
     */
    public static function pdf_img_tag( $url, $size = 90 ) {
        return '<img src="' . esc_url( self::endpoint_url( $url ) ) . '" width="' . absint( $size ) . '" height="' . absint( $size ) . '" class="evda-qr-img" alt="' . esc_attr__( 'QR Code', 'employee-verification-document-authentication' ) . '">';
    }
}
