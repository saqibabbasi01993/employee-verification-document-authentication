<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * "People are called" (2.2.0, F-2.2-01).
 *
 * A school, club or charity can call its people Students, Members or Volunteers
 * instead of Employees (Settings > General, option evda_people_label).
 *
 * How it works: while the setting is missing or "Employees", nothing is hooked and
 * every text is exactly what it was. With another word, the plugin's own texts are
 * reworded at the moment they are translated (gettext filters for this text domain
 * only). So the source strings and existing translations stay valid, and no stored
 * value is ever changed.
 *
 * Never reworded: letter templates and the wording of letters, anything the site
 * has saved, status values in the database, placeholders such as {employee_name},
 * CSV column names, shortcodes, option keys and the plugin's own name.
 *
 * assets/js/people.js does the same for the texts in the admin scripts. Keep
 * reword() there and here in step.
 */
class EVDA_People {

    const OPTION  = 'evda_people_label';
    const DOMAIN  = 'employee-verification-document-authentication';
    const CONTEXT = 'people label'; // Texts with this context are never reworded.
    const MAX_LENGTH = 40;

    /** The plugin's name, in the places where it means the product and not a page or menu. */
    const BRAND = '/Employee Verification(?=:| &| plugin| Plugin| setup| backup|\)|\. If )/';

    /** Words after "employee" that make it an adjective ("Staff ID", not "Staff Member ID"). */
    const NOUNS = 'ID|name|photo|number|code|form|lookup|lookups|search|record|records|data|details|list|file|fields|values|screen|page|identity|verification|verify|self-service|CSV';

    /** @var int Above 0 while texts must keep their original wording. */
    private static $paused = 0;

    /** @var array Words per locale. */
    private static $words = array();

    public static function register_hooks() {
        add_action( 'init', array( __CLASS__, 'attach' ), 0 );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin' ), 20 );
        add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue_script' ), 0 );
        add_action( 'admin_menu', array( __CLASS__, 'rename_menu' ), 1000 );
        add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'reset' ) );
        add_action( 'add_option_' . self::OPTION, array( __CLASS__, 'reset' ) );
    }

    // =========================================================================
    // Setting
    // =========================================================================

    /** Choices in Settings > General, key => label in the site language. */
    public static function choices() {
        $out = array();
        foreach ( self::presets() as $key => $words ) {
            $out[ $key ] = $words['plural'];
        }
        $out['custom'] = _x( 'Other (your own words)', 'people label', 'employee-verification-document-authentication' );
        return $out;
    }

    /** Ready-made words. "attr" is the form before another noun ("Staff ID"). */
    private static function presets() {
        return array(
            'employees'  => array( 'singular' => _x( 'Employee', 'people label', 'employee-verification-document-authentication' ), 'plural' => _x( 'Employees', 'people label', 'employee-verification-document-authentication' ) ),
            'staff'      => array( 'singular' => _x( 'Staff Member', 'people label', 'employee-verification-document-authentication' ), 'plural' => _x( 'Staff', 'people label', 'employee-verification-document-authentication' ), 'attr' => _x( 'Staff', 'people label', 'employee-verification-document-authentication' ) ),
            'students'   => array( 'singular' => _x( 'Student', 'people label', 'employee-verification-document-authentication' ), 'plural' => _x( 'Students', 'people label', 'employee-verification-document-authentication' ) ),
            'members'    => array( 'singular' => _x( 'Member', 'people label', 'employee-verification-document-authentication' ), 'plural' => _x( 'Members', 'people label', 'employee-verification-document-authentication' ) ),
            'trainees'   => array( 'singular' => _x( 'Trainee', 'people label', 'employee-verification-document-authentication' ), 'plural' => _x( 'Trainees', 'people label', 'employee-verification-document-authentication' ) ),
            'volunteers' => array( 'singular' => _x( 'Volunteer', 'people label', 'employee-verification-document-authentication' ), 'plural' => _x( 'Volunteers', 'people label', 'employee-verification-document-authentication' ) ),
        );
    }

    /**
     * The saved setting, always complete and safe to use.
     *
     * @return array preset, singular, plural (the last two only used with "custom").
     */
    public static function setting() {
        return self::clean( get_option( self::OPTION, array() ) );
    }

    /** Turns any stored or posted value into a valid setting ("employees" when in doubt). */
    private static function clean( $value ) {
        $value  = is_array( $value ) ? $value : array( 'preset' => is_string( $value ) ? $value : '' );
        $preset = isset( $value['preset'] ) && is_string( $value['preset'] ) ? sanitize_key( $value['preset'] ) : '';
        $out    = array(
            'preset'   => $preset,
            'singular' => self::clean_word( $value['singular'] ?? '' ),
            'plural'   => self::clean_word( $value['plural'] ?? '' ),
        );
        $known  = in_array( $preset, array( 'employees', 'staff', 'students', 'members', 'trainees', 'volunteers' ), true );
        if ( ! $known && ( 'custom' !== $preset || '' === $out['singular'] || '' === $out['plural'] ) ) {
            $out['preset'] = 'employees';
        }
        return $out;
    }

    /**
     * One word or short phrase. Characters with a meaning in the texts it is put into
     * (% in printf formats, brackets in placeholders and shortcodes, quotes and HTML) are removed.
     */
    private static function clean_word( $word ) {
        $word = is_scalar( $word ) ? sanitize_text_field( (string) $word ) : '';
        $word = str_replace( "'", "\u{2019}", $word );
        $word = trim( (string) preg_replace( '/[%{}\[\]<>"\\\\]+/u', '', $word ) );
        return function_exists( 'mb_substr' ) ? trim( mb_substr( $word, 0, self::MAX_LENGTH, 'UTF-8' ) ) : trim( substr( $word, 0, self::MAX_LENGTH ) );
    }

    /** Sanitize callback (Settings API). */
    public static function sanitize( $value ) {
        if ( ! is_array( $value ) ) {
            return self::setting(); // The field was not on the form that was sent: keep what is saved.
        }
        $clean = self::clean( $value );
        if ( 'custom' === ( $value['preset'] ?? '' ) && 'custom' !== $clean['preset'] ) {
            add_settings_error( 'evda-settings', 'evda_people_label', __( 'People are called: please enter both words, for one person and for several. The earlier choice was kept.', 'employee-verification-document-authentication' ) );
            return self::setting();
        }
        return $clean;
    }

    /** Saving the General tab without choosing another word stores nothing new. */
    public static function keep_default_unsaved( $value, $old_value ) {
        return ( false === $old_value && is_array( $value ) && 'employees' === ( $value['preset'] ?? '' ) ) ? $old_value : $value;
    }

    /** True when the site calls its people something other than "Employees". */
    public static function active() {
        return 'employees' !== self::setting()['preset'];
    }

    // =========================================================================
    // Words
    // =========================================================================

    /**
     * The words in the current language.
     *
     * @return array singular, plural, attr (before another noun).
     */
    public static function words() {
        $locale = determine_locale();
        if ( ! isset( self::$words[ $locale ] ) ) {
            $setting = self::setting();
            $presets = self::presets();
            $words   = 'custom' === $setting['preset'] ? $setting : $presets[ $setting['preset'] ];
            // Translated words come from outside too, so they get the same cleaning.
            $singular = self::clean_word( $words['singular'] );
            $plural   = self::clean_word( $words['plural'] );
            $attr     = self::clean_word( $words['attr'] ?? '' );
            self::$words[ $locale ] = array(
                'singular' => self::ucfirst( $singular ),
                'plural'   => self::ucfirst( $plural ),
                'attr'     => self::ucfirst( '' !== $attr ? $attr : $singular ),
            );
        }
        return self::$words[ $locale ];
    }

    public static function reset() {
        self::$words = array();
    }

    /** Texts created until resume() keep their original wording (letter templates). */
    public static function pause() {
        self::$paused++;
    }

    public static function resume() {
        self::$paused = max( 0, self::$paused - 1 );
    }

    // =========================================================================
    // Rewording
    // =========================================================================

    /** Hooks the text filters, only when another word is chosen. */
    public static function attach() {
        if ( ! self::active() ) {
            return;
        }
        /**
         * Filters the text domains that are reworded (2.2.0). Add-ons add their own.
         *
         * @param string[] $domains
         */
        $domains = (array) apply_filters( 'evda_people_text_domains', array( self::DOMAIN ) );
        foreach ( array_unique( array_map( 'strval', $domains ) ) as $domain ) {
            add_filter( 'gettext_' . $domain, array( __CLASS__, 'filter_text' ), 20, 2 );
            add_filter( 'gettext_with_context_' . $domain, array( __CLASS__, 'filter_text_with_context' ), 20, 3 );
            add_filter( 'ngettext_' . $domain, array( __CLASS__, 'filter_plural' ), 20, 4 );
        }
    }

    public static function filter_text( $translation, $text ) {
        return self::apply( $translation, array( $text ) );
    }

    public static function filter_text_with_context( $translation, $text, $context ) {
        return self::CONTEXT === $context ? $translation : self::apply( $translation, array( $text ) );
    }

    public static function filter_plural( $translation, $single, $plural, $number ) {
        return self::apply( $translation, array( $single, $plural ) );
    }

    /**
     * @param string   $translation Text about to be shown.
     * @param string[] $sources     The English source text(s).
     */
    private static function apply( $translation, $sources ) {
        if ( self::$paused || ! is_string( $translation ) ) {
            return $translation;
        }
        // Quick way out: most texts do not mention people at all.
        if ( false === stripos( implode( ' ', $sources ), 'employee' ) && false === stripos( $sources[0], 'staff' ) ) {
            return $translation;
        }
        if ( in_array( $translation, $sources, true ) || 0 === strpos( determine_locale(), 'en' ) ) {
            return self::reword( $translation, self::words() );
        }
        // Another language: only texts whose wording the translators provided a pattern for.
        $exact = self::translated_texts();
        return $exact[ $sources[0] ] ?? $translation;
    }

    /**
     * For sites in another language: the most visible texts, built from patterns that
     * translators can put in the right order. A pattern without a translation is left
     * out, so the existing translation is shown instead of a mix of two languages.
     *
     * @return array English source text => text with the chosen word.
     */
    private static function translated_texts() {
        static $cache = array();
        $w   = self::words();
        $key = determine_locale() . '|' . implode( '|', $w );
        if ( isset( $cache[ $key ] ) ) {
            return $cache[ $key ];
        }
        self::pause();
        $patterns = array(
            /* translators: %s: what the site calls a person, for example "Student" */
            'Employee ID'            => array( '%s ID', _x( '%s ID', 'people label', 'employee-verification-document-authentication' ), 'attr' ),
            /* translators: %s: what the site calls a person, for example "Student" */
            'Employee Name'          => array( '%s Name', _x( '%s Name', 'people label', 'employee-verification-document-authentication' ), 'attr' ),
            /* translators: %s: what the site calls a person, for example "Student" */
            'Employee Verification'  => array( '%s Verification', _x( '%s Verification', 'people label', 'employee-verification-document-authentication' ), 'attr' ),
            /* translators: %s: what the site calls a person, for example "Student" */
            'Employee ID Card'       => array( '%s ID Card', _x( '%s ID Card', 'people label', 'employee-verification-document-authentication' ), 'attr' ),
            /* translators: %s: what the site calls a person, for example "Student" */
            'Employee Identity Card' => array( '%s Identity Card', _x( '%s Identity Card', 'people label', 'employee-verification-document-authentication' ), 'attr' ),
            /* translators: %s: what the site calls a person, for example "Student" */
            'Verify Employee'        => array( 'Verify %s', _x( 'Verify %s', 'people label', 'employee-verification-document-authentication' ), 'singular' ),
            /* translators: %s: what the site calls a person, for example "Student" */
            'Add Employee'           => array( 'Add %s', _x( 'Add %s', 'people label', 'employee-verification-document-authentication' ), 'singular' ),
            /* translators: %s: what the site calls a person, for example "Student" */
            'Edit Employee'          => array( 'Edit %s', _x( 'Edit %s', 'people label', 'employee-verification-document-authentication' ), 'singular' ),
            /* translators: %s: what the site calls a person, for example "Student" */
            'Save Employee'          => array( 'Save %s', _x( 'Save %s', 'people label', 'employee-verification-document-authentication' ), 'singular' ),
            /* translators: %s: what the site calls a person, for example "Student" */
            'Former Employee'        => array( 'Former %s', _x( 'Former %s', 'people label', 'employee-verification-document-authentication' ), 'singular' ),
            /* translators: %s: what the site calls its people, for example "Students" */
            'View All Employees'     => array( 'View All %s', _x( 'View All %s', 'people label', 'employee-verification-document-authentication' ), 'plural' ),
        );
        self::resume();
        $out = array(
            'Employee'  => $w['singular'],
            'Employees' => $w['plural'],
        );
        foreach ( $patterns as $source => $p ) {
            if ( $p[1] !== $p[0] && 1 === substr_count( $p[1], '%s' ) ) {
                $out[ $source ] = str_replace( '%s', $w[ $p[2] ], $p[1] );
            }
        }
        $cache[ $key ] = $out;
        return $out;
    }

    /**
     * Rewords an English text. The same steps are in assets/js/people.js.
     *
     * @param string $text Text.
     * @param array  $w    singular, plural, attr.
     * @return string
     */
    public static function reword( $text, $w ) {
        // The two "staff" texts that mean the people on record, not the HR staff.
        $text = str_replace(
            array( 'in the staff records of', 'discover staff by' ),
            array( 'in the ' . self::lower( $w['attr'] ) . ' records of', 'discover ' . self::lower( $w['plural'] ) . ' by' ),
            $text
        );
        if ( false === stripos( $text, 'employee' ) ) {
            return $text;
        }

        // Keep the plugin's own name.
        $text = (string) preg_replace( self::BRAND, "\x01", $text );

        $text = (string) preg_replace_callback(
            '/(?<![\w{\[])(?:(an?)(\s+))?(employee)(\(s\)|s(?!\w))?(?![\w}])(?=(\s+(?:' . self::NOUNS . ')\b)?)/i',
            static function ( $m ) use ( $w, $text ) {
                $word    = $m[3][0];
                $suffix  = strtolower( $m[4][0] ?? '' );
                $is_noun = isset( $m[5] ) && '' !== $m[5][0] && $m[5][1] >= 0;
                $upper   = 'E' === $word[0];
                if ( 's' === $suffix ) {
                    $new = $w['plural'];
                } elseif ( '(s)' === $suffix ) {
                    $new = $w['plural'] === $w['singular'] . 's' ? $w['singular'] . '(s)' : $w['plural'];
                } else {
                    $new = $is_noun ? $w['attr'] : $w['singular'];
                }
                if ( ! $upper ) {
                    $new = self::lower( $new );
                } else {
                    // "Staff member saved." at the start of a sentence, "Edit Staff Member" in a title.
                    $before = substr( $text, 0, $m[3][1] );
                    $after  = substr( $text, $m[3][1] + strlen( $word ) + strlen( $suffix ) );
                    if ( preg_match( '/(^|[.!?]\s+|\n)$/', $before ) && preg_match( '/^\s+[a-z%]/', $after ) ) {
                        $new = self::ucfirst( self::lower( $new ) );
                    }
                }
                $article = $m[1][0] ?? '';
                if ( '' === $article || $m[1][1] < 0 ) {
                    return $new;
                }
                return $article[0] . ( self::takes_an( $new ) ? 'n' : '' ) . $m[2][0] . $new;
            },
            $text,
            -1,
            $count,
            PREG_OFFSET_CAPTURE
        );

        return str_replace( "\x01", 'Employee Verification', $text );
    }

    /** "an apprentice", "a member", "a user", "an HR contact". */
    private static function takes_an( $word ) {
        if ( preg_match( '/^(uni|us[aeu]|eu|one\b|once\b)/i', $word ) ) {
            return false;
        }
        if ( preg_match( '/^(hour|honou?r|honest|heir)/i', $word ) || preg_match( '/^[FHLMNRSX][A-Z]/', $word ) ) {
            return true;
        }
        return (bool) preg_match( '/^[aeiou]/i', $word );
    }

    /** Lower case, except words with capitals of their own ("HR contact", "MBA student"). */
    private static function lower( $text ) {
        return (string) preg_replace_callback(
            '/\S+/u',
            static function ( $m ) {
                $rest = function_exists( 'mb_substr' ) ? mb_substr( $m[0], 1, null, 'UTF-8' ) : substr( $m[0], 1 );
                if ( preg_match( '/\p{Lu}/u', $rest ) ) {
                    return $m[0];
                }
                return function_exists( 'mb_strtolower' ) ? mb_strtolower( $m[0], 'UTF-8' ) : strtolower( $m[0] );
            },
            $text
        );
    }

    private static function ucfirst( $text ) {
        if ( ! function_exists( 'mb_substr' ) ) {
            return ucfirst( $text );
        }
        return mb_strtoupper( mb_substr( $text, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_substr( $text, 1, null, 'UTF-8' );
    }

    // =========================================================================
    // Admin menu, scripts and the settings field
    // =========================================================================

    /**
     * Renames the top-level menu. EVDA_Admin registers it with its original name,
     * because WordPress builds the screen IDs of all submenu pages from that name
     * (saved screen options and add-ons depend on them).
     */
    public static function rename_menu() {
        global $menu, $submenu;
        if ( ! self::active() ) {
            return;
        }
        $title = __( 'Employee Verify', 'employee-verification-document-authentication' );
        foreach ( (array) $menu as $i => $item ) {
            if ( isset( $item[2] ) && 'evda-dashboard' === $item[2] ) {
                $menu[ $i ][0] = $title; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the label of our own menu
            }
        }
        foreach ( (array) ( $submenu['evda-dashboard'] ?? array() ) as $i => $item ) {
            if ( isset( $item[2] ) && 'evda-dashboard' === $item[2] ) {
                $submenu['evda-dashboard'][ $i ][0] = $title; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the label of our own menu
            }
        }
    }

    /** On the plugin's own admin screens (wherever admin.js is loaded). */
    public static function enqueue_admin() {
        if ( wp_script_is( 'evda-admin', 'enqueued' ) ) {
            self::enqueue_script();
        }
    }

    /** Loads the script version of reword(); in the page head, so it runs before the scripts that need it. */
    public static function enqueue_script() {
        if ( ! self::active() ) {
            return;
        }
        $english = 0 === strpos( determine_locale(), 'en' );
        wp_enqueue_script( 'evda-people', EVDA_PLUGIN_URL . 'assets/js/people.js', array( 'wp-hooks', 'wp-i18n' ), evda_asset_version( 'assets/js/people.js' ), false );
        wp_add_inline_script(
            'evda-people',
            'window.EVDA_PEOPLE = ' . wp_json_encode(
                array(
                    'words'   => self::words(),
                    'english' => $english,
                    'exact'   => (object) ( $english ? array() : self::translated_texts() ),
                    'domains' => array_values( (array) apply_filters( 'evda_people_text_domains', array( self::DOMAIN ) ) ),
                    'nouns'   => self::NOUNS,
                ),
                JSON_HEX_TAG | JSON_HEX_AMP
            ) . ';',
            'before'
        );
    }

    /** The row in Settings > General. */
    public static function render_setting() {
        $setting = self::setting();
        $custom  = 'custom' === $setting['preset'];
        ?>
        <tr>
            <th class="evda-settings-th-top"><label for="evda-people-preset"><?php esc_html_e( 'People are called', 'employee-verification-document-authentication' ); ?></label></th>
            <td>
                <select name="evda_people_label[preset]" id="evda-people-preset">
                    <?php foreach ( self::choices() as $key => $label ) : ?>
                        <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $setting['preset'], $key ); ?>><?php echo esc_html( $label ); ?></option>
                    <?php endforeach; ?>
                </select>
                <div id="evda-people-custom" class="evda-people-custom<?php echo $custom ? '' : ' evda-hidden'; ?>">
                    <label for="evda-people-singular"><?php esc_html_e( 'One person', 'employee-verification-document-authentication' ); ?>
                        <input type="text" class="regular-text" id="evda-people-singular" name="evda_people_label[singular]" maxlength="<?php echo absint( self::MAX_LENGTH ); ?>" value="<?php echo esc_attr( $setting['singular'] ); ?>" placeholder="<?php echo esc_attr_x( 'Teacher', 'people label', 'employee-verification-document-authentication' ); ?>">
                    </label>
                    <label for="evda-people-plural"><?php esc_html_e( 'Several people', 'employee-verification-document-authentication' ); ?>
                        <input type="text" class="regular-text" id="evda-people-plural" name="evda_people_label[plural]" maxlength="<?php echo absint( self::MAX_LENGTH ); ?>" value="<?php echo esc_attr( $setting['plural'] ); ?>" placeholder="<?php echo esc_attr_x( 'Teachers', 'people label', 'employee-verification-document-authentication' ); ?>">
                    </label>
                </div>
                <p class="description"><?php esc_html_e( 'The word used in the menu, on the plugin\'s screens, in the public lookup, in the standard emails and as the standard heading of new ID cards. Issued documents, letter templates, texts you wrote yourself, placeholders, shortcodes and CSV column names do not change.', 'employee-verification-document-authentication' ); ?></p>
            </td>
        </tr>
        <?php
    }
}
