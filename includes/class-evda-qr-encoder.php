<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * QR code encoder.
 *
 * A small, self-contained implementation of the QR Code Model 2 standard
 * (ISO/IEC 18004), written for this plugin so that QR codes are generated on
 * the site's own server. It needs no PHP extensions and makes no HTTP requests.
 *
 * Scope: byte mode, error correction level M, versions 1 to 25 (up to 997
 * bytes), which is far more than a verification URL needs.
 *
 * Usage:
 *   $matrix = EVDA_QR_Encoder::encode( 'https://example.com/verify/?id=ABC' );
 *   // $matrix is an array of rows, each an array of 0/1 (1 = dark), or false.
 */
class EVDA_QR_Encoder {

    /** Highest symbol version this encoder produces. */
    const MAX_VERSION = 25;

    /** Error correction codewords per block at level M, indexed by version. */
    private static $ecc_per_block = array(
        0, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26, 26, 28, 28, 28, 28,
    );

    /** Number of error correction blocks at level M, indexed by version. */
    private static $num_blocks = array(
        0, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16, 17, 17, 18, 20, 21,
    );

    /** GF(256) exponent and logarithm tables, built on first use. */
    private static $gf_exp = null;
    private static $gf_log = null;

    /**
     * Encode a string as a QR code.
     *
     * @param string $text Text to encode (treated as raw bytes; UTF-8 is fine).
     * @return array|false Square matrix of 0/1 values, or false if the text is empty or too long.
     */
    public static function encode( $text ) {
        $text = (string) $text;
        $len  = strlen( $text );
        if ( 0 === $len ) {
            return false;
        }

        // Pick the smallest version that fits.
        $version = 0;
        for ( $v = 1; $v <= self::MAX_VERSION; $v++ ) {
            $count_bits = $v < 10 ? 8 : 16;
            $needed     = 4 + $count_bits + 8 * $len;
            if ( $needed <= self::data_codewords( $v ) * 8 ) {
                $version = $v;
                break;
            }
        }
        if ( 0 === $version ) {
            return false;
        }

        $codewords = self::build_data_codewords( $text, $version );
        $all       = self::add_error_correction( $codewords, $version );

        $size = $version * 4 + 17;
        $mods = array();
        $func = array();
        for ( $y = 0; $y < $size; $y++ ) {
            $mods[ $y ] = array_fill( 0, $size, 0 );
            $func[ $y ] = array_fill( 0, $size, 0 );
        }

        self::draw_function_patterns( $mods, $func, $version, $size );
        self::draw_codewords( $mods, $func, $all, $size );

        // Try all eight masks and keep the one with the lowest penalty.
        $best      = null;
        $best_mask = 0;
        $best_pen  = PHP_INT_MAX;
        for ( $mask = 0; $mask < 8; $mask++ ) {
            $trial = $mods;
            self::apply_mask( $trial, $func, $mask, $size );
            self::draw_format_bits( $trial, $func, $mask, $size );
            $pen = self::penalty( $trial, $size );
            if ( $pen < $best_pen ) {
                $best_pen  = $pen;
                $best_mask = $mask;
                $best      = $trial;
            }
        }

        return $best;
    }

    /**
     * Render a matrix as an SVG image.
     *
     * @param array $matrix Matrix from encode().
     * @param int   $border Quiet zone width in modules (the standard asks for 4).
     * @return string SVG markup.
     */
    public static function to_svg( $matrix, $border = 4 ) {
        $size   = count( $matrix );
        $border = max( 0, (int) $border );
        $dim    = $size + 2 * $border;

        $path = '';
        for ( $y = 0; $y < $size; $y++ ) {
            $x = 0;
            while ( $x < $size ) {
                if ( $matrix[ $y ][ $x ] ) {
                    $run = 1;
                    while ( $x + $run < $size && $matrix[ $y ][ $x + $run ] ) {
                        $run++;
                    }
                    $path .= 'M' . ( $x + $border ) . ' ' . ( $y + $border ) . 'h' . $run . 'v1h-' . $run . 'z';
                    $x    += $run;
                } else {
                    $x++;
                }
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $dim . ' ' . $dim . '" shape-rendering="crispEdges">'
            . '<rect width="' . $dim . '" height="' . $dim . '" fill="#ffffff"/>'
            . '<path d="' . $path . '" fill="#000000"/>'
            . '</svg>';
    }

    // ---------------------------------------------------------------------
    // Capacity
    // ---------------------------------------------------------------------

    /** Number of data and error correction bits a version can hold. */
    private static function raw_data_modules( $ver ) {
        $result = ( 16 * $ver + 128 ) * $ver + 64;
        if ( $ver >= 2 ) {
            $num_align = intdiv( $ver, 7 ) + 2;
            $result   -= ( 25 * $num_align - 10 ) * $num_align - 55;
            if ( $ver >= 7 ) {
                $result -= 36;
            }
        }
        return $result;
    }

    /** Number of data codewords (bytes) a version holds at level M. */
    private static function data_codewords( $ver ) {
        return intdiv( self::raw_data_modules( $ver ), 8 ) - self::$ecc_per_block[ $ver ] * self::$num_blocks[ $ver ];
    }

    // ---------------------------------------------------------------------
    // Data encoding
    // ---------------------------------------------------------------------

    private static function build_data_codewords( $text, $version ) {
        $capacity_bits = self::data_codewords( $version ) * 8;
        $len           = strlen( $text );

        $bits = array();
        self::append_bits( $bits, 4, 4 );                       // Byte mode indicator.
        self::append_bits( $bits, $len, $version < 10 ? 8 : 16 ); // Character count.
        for ( $i = 0; $i < $len; $i++ ) {
            self::append_bits( $bits, ord( $text[ $i ] ), 8 );
        }

        // Terminator, then pad to a whole byte.
        $terminator = min( 4, $capacity_bits - count( $bits ) );
        self::append_bits( $bits, 0, $terminator );
        $remainder = count( $bits ) % 8;
        if ( $remainder ) {
            self::append_bits( $bits, 0, 8 - $remainder );
        }

        // Alternating pad bytes until the capacity is reached.
        $pad = 0xEC;
        while ( count( $bits ) < $capacity_bits ) {
            self::append_bits( $bits, $pad, 8 );
            $pad = ( 0xEC === $pad ) ? 0x11 : 0xEC;
        }

        $codewords = array();
        $total     = count( $bits );
        for ( $i = 0; $i < $total; $i += 8 ) {
            $byte = 0;
            for ( $j = 0; $j < 8; $j++ ) {
                $byte = ( $byte << 1 ) | $bits[ $i + $j ];
            }
            $codewords[] = $byte;
        }
        return $codewords;
    }

    private static function append_bits( &$bits, $value, $length ) {
        for ( $i = $length - 1; $i >= 0; $i-- ) {
            $bits[] = ( $value >> $i ) & 1;
        }
    }

    // ---------------------------------------------------------------------
    // Reed-Solomon error correction
    // ---------------------------------------------------------------------

    private static function init_gf() {
        if ( null !== self::$gf_exp ) {
            return;
        }
        self::$gf_exp = array_fill( 0, 512, 0 );
        self::$gf_log = array_fill( 0, 256, 0 );
        $x            = 1;
        for ( $i = 0; $i < 255; $i++ ) {
            self::$gf_exp[ $i ] = $x;
            self::$gf_log[ $x ] = $i;
            $x                <<= 1;
            if ( $x & 0x100 ) {
                $x ^= 0x11D;
            }
        }
        for ( $i = 255; $i < 512; $i++ ) {
            self::$gf_exp[ $i ] = self::$gf_exp[ $i - 255 ];
        }
    }

    private static function gf_mul( $a, $b ) {
        if ( 0 === $a || 0 === $b ) {
            return 0;
        }
        return self::$gf_exp[ self::$gf_log[ $a ] + self::$gf_log[ $b ] ];
    }

    /** Coefficients of the generator polynomial, highest power omitted. */
    private static function rs_divisor( $degree ) {
        self::init_gf();
        $result                 = array_fill( 0, $degree, 0 );
        $result[ $degree - 1 ]  = 1;
        $root                   = 1;
        for ( $i = 0; $i < $degree; $i++ ) {
            for ( $j = 0; $j < $degree; $j++ ) {
                $result[ $j ] = self::gf_mul( $result[ $j ], $root );
                if ( $j + 1 < $degree ) {
                    $result[ $j ] ^= $result[ $j + 1 ];
                }
            }
            $root = self::gf_mul( $root, 2 );
        }
        return $result;
    }

    private static function rs_remainder( $data, $divisor ) {
        $degree = count( $divisor );
        $result = array_fill( 0, $degree, 0 );
        foreach ( $data as $byte ) {
            $factor   = $byte ^ array_shift( $result );
            $result[] = 0;
            for ( $i = 0; $i < $degree; $i++ ) {
                $result[ $i ] ^= self::gf_mul( $divisor[ $i ], $factor );
            }
        }
        return $result;
    }

    /** Split data into blocks, add error correction, and interleave. */
    private static function add_error_correction( $data, $version ) {
        $num_blocks  = self::$num_blocks[ $version ];
        $ecc_len     = self::$ecc_per_block[ $version ];
        $raw         = intdiv( self::raw_data_modules( $version ), 8 );
        $num_short   = $num_blocks - $raw % $num_blocks;
        $short_len   = intdiv( $raw, $num_blocks );
        $divisor     = self::rs_divisor( $ecc_len );

        $data_blocks = array();
        $ecc_blocks  = array();
        $k           = 0;
        for ( $i = 0; $i < $num_blocks; $i++ ) {
            $data_len      = $short_len - $ecc_len + ( $i < $num_short ? 0 : 1 );
            $block         = array_slice( $data, $k, $data_len );
            $k            += $data_len;
            $data_blocks[] = $block;
            $ecc_blocks[]  = self::rs_remainder( $block, $divisor );
        }

        $result       = array();
        $max_data_len = $short_len - $ecc_len + 1;
        for ( $i = 0; $i < $max_data_len; $i++ ) {
            foreach ( $data_blocks as $block ) {
                if ( isset( $block[ $i ] ) ) {
                    $result[] = $block[ $i ];
                }
            }
        }
        for ( $i = 0; $i < $ecc_len; $i++ ) {
            foreach ( $ecc_blocks as $block ) {
                $result[] = $block[ $i ];
            }
        }
        return $result;
    }

    // ---------------------------------------------------------------------
    // Matrix construction
    // ---------------------------------------------------------------------

    private static function set_function( &$mods, &$func, $x, $y, $dark ) {
        $mods[ $y ][ $x ] = $dark ? 1 : 0;
        $func[ $y ][ $x ] = 1;
    }

    private static function alignment_positions( $version, $size ) {
        if ( 1 === $version ) {
            return array();
        }
        $num  = intdiv( $version, 7 ) + 2;
        $step = ( 32 === $version ) ? 26 : (int) ceil( ( $size - 13 ) / ( $num * 2 - 2 ) ) * 2;

        $result = array( 6 );
        $pos    = $size - 7;
        $tail   = array();
        while ( count( $tail ) < $num - 1 ) {
            array_unshift( $tail, $pos );
            $pos -= $step;
        }
        return array_merge( $result, $tail );
    }

    private static function draw_function_patterns( &$mods, &$func, $version, $size ) {
        // Timing patterns.
        for ( $i = 0; $i < $size; $i++ ) {
            self::set_function( $mods, $func, 6, $i, 0 === $i % 2 );
            self::set_function( $mods, $func, $i, 6, 0 === $i % 2 );
        }

        // Finder patterns with their separators.
        $centres = array( array( 3, 3 ), array( $size - 4, 3 ), array( 3, $size - 4 ) );
        foreach ( $centres as $c ) {
            for ( $dy = -4; $dy <= 4; $dy++ ) {
                for ( $dx = -4; $dx <= 4; $dx++ ) {
                    $x = $c[0] + $dx;
                    $y = $c[1] + $dy;
                    if ( $x < 0 || $x >= $size || $y < 0 || $y >= $size ) {
                        continue;
                    }
                    $dist = max( abs( $dx ), abs( $dy ) );
                    self::set_function( $mods, $func, $x, $y, 2 !== $dist && 4 !== $dist );
                }
            }
        }

        // Alignment patterns, skipping the three finder corners.
        $positions = self::alignment_positions( $version, $size );
        $count     = count( $positions );
        for ( $i = 0; $i < $count; $i++ ) {
            for ( $j = 0; $j < $count; $j++ ) {
                if ( ( 0 === $i && 0 === $j ) || ( 0 === $i && $count - 1 === $j ) || ( $count - 1 === $i && 0 === $j ) ) {
                    continue;
                }
                for ( $dy = -2; $dy <= 2; $dy++ ) {
                    for ( $dx = -2; $dx <= 2; $dx++ ) {
                        self::set_function( $mods, $func, $positions[ $i ] + $dx, $positions[ $j ] + $dy, 1 !== max( abs( $dx ), abs( $dy ) ) );
                    }
                }
            }
        }

        // Reserve the format areas (real values are written per mask), and write the version.
        self::draw_format_bits( $mods, $func, 0, $size );
        self::draw_version( $mods, $func, $version, $size );
    }

    private static function draw_format_bits( &$mods, &$func, $mask, $size ) {
        // Level M has format indicator 0, so the data is just the mask number.
        $data = $mask;
        $rem  = $data;
        for ( $i = 0; $i < 10; $i++ ) {
            $rem = ( $rem << 1 ) ^ ( ( $rem >> 9 ) * 0x537 );
        }
        $bits = ( ( $data << 10 ) | $rem ) ^ 0x5412;

        // First copy, around the top-left finder.
        for ( $i = 0; $i <= 5; $i++ ) {
            self::set_function( $mods, $func, 8, $i, ( $bits >> $i ) & 1 );
        }
        self::set_function( $mods, $func, 8, 7, ( $bits >> 6 ) & 1 );
        self::set_function( $mods, $func, 8, 8, ( $bits >> 7 ) & 1 );
        self::set_function( $mods, $func, 7, 8, ( $bits >> 8 ) & 1 );
        for ( $i = 9; $i < 15; $i++ ) {
            self::set_function( $mods, $func, 14 - $i, 8, ( $bits >> $i ) & 1 );
        }

        // Second copy, split between the other two finders.
        for ( $i = 0; $i < 8; $i++ ) {
            self::set_function( $mods, $func, $size - 1 - $i, 8, ( $bits >> $i ) & 1 );
        }
        for ( $i = 8; $i < 15; $i++ ) {
            self::set_function( $mods, $func, 8, $size - 15 + $i, ( $bits >> $i ) & 1 );
        }
        self::set_function( $mods, $func, 8, $size - 8, 1 ); // Always dark.
    }

    private static function draw_version( &$mods, &$func, $version, $size ) {
        if ( $version < 7 ) {
            return;
        }
        $rem = $version;
        for ( $i = 0; $i < 12; $i++ ) {
            $rem = ( $rem << 1 ) ^ ( ( $rem >> 11 ) * 0x1F25 );
        }
        $bits = ( $version << 12 ) | $rem;

        for ( $i = 0; $i < 18; $i++ ) {
            $bit = ( $bits >> $i ) & 1;
            $a   = $size - 11 + $i % 3;
            $b   = intdiv( $i, 3 );
            self::set_function( $mods, $func, $a, $b, $bit );
            self::set_function( $mods, $func, $b, $a, $bit );
        }
    }

    /** Place the codeword bits in the zigzag pattern, skipping function modules. */
    private static function draw_codewords( &$mods, $func, $data, $size ) {
        $total = count( $data ) * 8;
        $i     = 0;
        for ( $right = $size - 1; $right >= 1; $right -= 2 ) {
            if ( 6 === $right ) {
                $right = 5;
            }
            for ( $vert = 0; $vert < $size; $vert++ ) {
                for ( $j = 0; $j < 2; $j++ ) {
                    $x      = $right - $j;
                    $upward = 0 === ( ( $right + 1 ) & 2 );
                    $y      = $upward ? $size - 1 - $vert : $vert;
                    if ( ! $func[ $y ][ $x ] && $i < $total ) {
                        $mods[ $y ][ $x ] = ( $data[ $i >> 3 ] >> ( 7 - ( $i & 7 ) ) ) & 1;
                        $i++;
                    }
                }
            }
        }
    }

    private static function apply_mask( &$mods, $func, $mask, $size ) {
        for ( $y = 0; $y < $size; $y++ ) {
            for ( $x = 0; $x < $size; $x++ ) {
                if ( $func[ $y ][ $x ] ) {
                    continue;
                }
                switch ( $mask ) {
                    case 0:
                        $invert = 0 === ( $x + $y ) % 2;
                        break;
                    case 1:
                        $invert = 0 === $y % 2;
                        break;
                    case 2:
                        $invert = 0 === $x % 3;
                        break;
                    case 3:
                        $invert = 0 === ( $x + $y ) % 3;
                        break;
                    case 4:
                        $invert = 0 === ( intdiv( $x, 3 ) + intdiv( $y, 2 ) ) % 2;
                        break;
                    case 5:
                        $invert = 0 === ( $x * $y ) % 2 + ( $x * $y ) % 3;
                        break;
                    case 6:
                        $invert = 0 === ( ( $x * $y ) % 2 + ( $x * $y ) % 3 ) % 2;
                        break;
                    default:
                        $invert = 0 === ( ( $x + $y ) % 2 + ( $x * $y ) % 3 ) % 2;
                        break;
                }
                if ( $invert ) {
                    $mods[ $y ][ $x ] ^= 1;
                }
            }
        }
    }

    // ---------------------------------------------------------------------
    // Mask evaluation
    // ---------------------------------------------------------------------

    private static function penalty( $mods, $size ) {
        $result = 0;

        // Rule 1 (runs of five or more) and rule 3 (finder-like patterns), rows then columns.
        for ( $pass = 0; $pass < 2; $pass++ ) {
            for ( $a = 0; $a < $size; $a++ ) {
                $line = '';
                for ( $b = 0; $b < $size; $b++ ) {
                    $line .= $pass ? $mods[ $b ][ $a ] : $mods[ $a ][ $b ];
                }
                $run   = 1;
                for ( $b = 1; $b < $size; $b++ ) {
                    if ( $line[ $b ] === $line[ $b - 1 ] ) {
                        $run++;
                    } else {
                        if ( $run >= 5 ) {
                            $result += $run - 2;
                        }
                        $run = 1;
                    }
                }
                if ( $run >= 5 ) {
                    $result += $run - 2;
                }
                $result += 40 * ( substr_count( $line, '10111010000' ) + substr_count( $line, '00001011101' ) );
            }
        }

        // Rule 2: 2x2 blocks of one colour.
        for ( $y = 0; $y < $size - 1; $y++ ) {
            for ( $x = 0; $x < $size - 1; $x++ ) {
                $c = $mods[ $y ][ $x ];
                if ( $c === $mods[ $y ][ $x + 1 ] && $c === $mods[ $y + 1 ][ $x ] && $c === $mods[ $y + 1 ][ $x + 1 ] ) {
                    $result += 3;
                }
            }
        }

        // Rule 4: balance of dark and light modules.
        $dark = 0;
        foreach ( $mods as $row ) {
            $dark += array_sum( $row );
        }
        $total   = $size * $size;
        $percent = $dark * 100 / $total;
        $result += 10 * (int) floor( abs( $percent - 50 ) / 5 );

        return $result;
    }
}
