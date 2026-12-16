<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class EVDA_Database {

    /**
     * Creates every table, or adds what is missing to existing ones.
     *
     * dbDelta() only ever adds tables, columns and indexes. It never drops,
     * renames or shrinks anything, so running this on an existing site keeps
     * every row exactly as it is (data-safety rules D1 to D3).
     */
    public static function create_tables() {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $emp     = $wpdb->prefix . 'ev_employees';
        $doc     = $wpdb->prefix . 'ev_documents';

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        dbDelta( "CREATE TABLE {$emp} (
            `id`               BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            `employee_id`      VARCHAR(50)  NOT NULL,
            `full_name`        VARCHAR(200) NOT NULL,
            `email`            VARCHAR(200) DEFAULT NULL,
            `father_name`      VARCHAR(200) DEFAULT NULL,
            `cnic`             VARCHAR(20)  DEFAULT NULL,
            `tasks_completed`  TEXT         DEFAULT NULL,
            `custom_fields`    TEXT         DEFAULT NULL,
            `position`         VARCHAR(200) NOT NULL DEFAULT '',
            `department`       VARCHAR(200) NOT NULL DEFAULT '',
            `joining_date`     DATE         DEFAULT NULL,
            `leaving_date`     DATE         DEFAULT NULL,
            `intern_start`     DATE         DEFAULT NULL,
            `intern_end`       DATE         DEFAULT NULL,
            `status`           VARCHAR(50)  NOT NULL DEFAULT 'Active',
            `photo_url`        TEXT         DEFAULT NULL,
            `created_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            `archived_at`      DATETIME     DEFAULT NULL,
            `user_id`          BIGINT(20) UNSIGNED DEFAULT NULL,
            `date_of_birth`    DATE         DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY employee_id (employee_id),
            KEY department (department(100)),
            KEY status (status),
            KEY cnic (cnic),
            KEY archived_at (archived_at)
        ) {$charset};" );

        dbDelta( "CREATE TABLE {$doc} (
            `id`               BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            `verification_id`  VARCHAR(64)  NOT NULL,
            `employee_id`      VARCHAR(50)  NOT NULL,
            `document_type`    VARCHAR(100) NOT NULL DEFAULT 'internship',
            `issue_date`       DATE         NOT NULL,
            `leaving_date`     DATE         DEFAULT NULL,
            `pdf_path`         TEXT         DEFAULT NULL,
            `is_valid`         TINYINT(1)   NOT NULL DEFAULT 1,
            `is_manual`        TINYINT(1)   NOT NULL DEFAULT 0,
            `notes`            TEXT         DEFAULT NULL,
            `created_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `status`           VARCHAR(20)  NOT NULL DEFAULT 'valid',
            `expires_at`       DATE         DEFAULT NULL,
            `revoked_at`       DATETIME     DEFAULT NULL,
            `revoked_by`       BIGINT(20) UNSIGNED DEFAULT NULL,
            `revoke_reason`    TEXT         DEFAULT NULL,
            `superseded_by`    VARCHAR(64)  DEFAULT NULL,
            `employee_ref`     BIGINT(20) UNSIGNED DEFAULT NULL,
            `render_mode`      VARCHAR(10)  NOT NULL DEFAULT 'live',
            `content_snapshot` LONGTEXT     DEFAULT NULL,
            `snapshot_hash`    CHAR(64)     DEFAULT NULL,
            `snapshot_version` SMALLINT(5)  DEFAULT NULL,
            `reference_no`     VARCHAR(64)  DEFAULT NULL,
            `issued_by`        BIGINT(20) UNSIGNED DEFAULT NULL,
            `updated_at`       DATETIME     DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY verification_id (verification_id),
            UNIQUE KEY reference_no (reference_no),
            KEY employee_id (employee_id),
            KEY status (status),
            KEY document_type (document_type),
            KEY issue_date (issue_date),
            KEY employee_ref (employee_ref),
            KEY expires_at (expires_at)
        ) {$charset};" );

        // Email log (1.5.0). Its own table, so the log no longer lives in an autoloaded option.
        $log = $wpdb->prefix . 'evda_email_log';
        dbDelta( "CREATE TABLE {$log} (
            `id`           BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            `employee_id`  VARCHAR(50)  NOT NULL DEFAULT '',
            `email`        VARCHAR(200) NOT NULL DEFAULT '',
            `type`         VARCHAR(100) NOT NULL DEFAULT '',
            `vid`          VARCHAR(64)  NOT NULL DEFAULT '',
            `sent`         TINYINT(1)   NOT NULL DEFAULT 0,
            `sent_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY sent_at (sent_at)
        ) {$charset};" );

        // Admin action log (1.6.0).
        $audit = $wpdb->prefix . 'evda_audit_log';
        dbDelta( "CREATE TABLE {$audit} (
            `id`           BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            `created_at`   DATETIME     NOT NULL,
            `user_id`      BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            `action`       VARCHAR(50)  NOT NULL DEFAULT '',
            `object_type`  VARCHAR(20)  NOT NULL DEFAULT '',
            `object_id`    VARCHAR(64)  NOT NULL DEFAULT '',
            `details`      TEXT         DEFAULT NULL,
            PRIMARY KEY (id),
            KEY created_at (created_at),
            KEY object_lookup (object_type, object_id)
        ) {$charset};" );

        // Public verification attempts (1.6.0). Visitor addresses are stored only as a salted hash.
        $vlog = $wpdb->prefix . 'evda_verification_log';
        dbDelta( "CREATE TABLE {$vlog} (
            `id`               BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            `created_at`       DATETIME     NOT NULL,
            `lookup_type`      VARCHAR(20)  NOT NULL DEFAULT 'document',
            `verification_id`  VARCHAR(64)  NOT NULL DEFAULT '',
            `document_id`      BIGINT(20) UNSIGNED DEFAULT NULL,
            `employee_ref`     BIGINT(20) UNSIGNED DEFAULT NULL,
            `result`           VARCHAR(20)  NOT NULL DEFAULT '',
            `ip_hash`          CHAR(64)     NOT NULL DEFAULT '',
            `referrer_host`    VARCHAR(190) NOT NULL DEFAULT '',
            PRIMARY KEY (id),
            KEY created_at (created_at),
            KEY verification_id (verification_id),
            KEY document_id (document_id),
            KEY employee_ref (employee_ref)
        ) {$charset};" );

        // Reference number counters (1.7.0). One row per letter type (and year, when the
        // pattern contains a year). Incremented atomically with LAST_INSERT_ID().
        $counters = $wpdb->prefix . 'evda_counters';
        dbDelta( "CREATE TABLE {$counters} (
            `counter_key`  VARCHAR(120) NOT NULL,
            `value`        BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (counter_key)
        ) {$charset};" );
    }

    /**
     * Activation and repair (missing tables). Not used for upgrades: those run
     * through EVDA_Migrations, in the admin area only (rules D6 and D7).
     */
    public static function install() {
        // Migrate options from old ev_ prefix to evda_ (preserves existing user data).
        self::migrate_options();

        $is_new_site = ( false === get_option( 'evda_db_version', false ) && false === get_option( 'ev_db_version', false ) );

        self::create_tables();
        self::apply_new_install_defaults();
        self::migrate_email_log();

        if ( $is_new_site && false === get_option( 'evda_schema_version', false ) && ! self::has_documents() ) {
            // Brand-new install: nothing to backfill, so the database is already current.
            update_option( 'evda_schema_version', EVDA_Migrations::LATEST );
            update_option( 'evda_m160_schema', 1 );
            update_option( 'evda_m170_schema', 1 );
            update_option( 'evda_db_version', EVDA_VERSION );
        } elseif ( false === get_option( 'evda_db_version', false ) ) {
            update_option( 'evda_db_version', EVDA_VERSION );
        }
        EVDA_Capabilities::install();

        $upload_dir = wp_upload_dir();
        $ev_dir     = $upload_dir['basedir'] . '/ev-documents';
        if ( ! file_exists($ev_dir) ) {
            wp_mkdir_p($ev_dir);
            file_put_contents( $ev_dir . '/.htaccess', "Options -Indexes\n" );
        }
    }

    /** True when the documents table holds at least one row. */
    public static function has_documents() {
        global $wpdb;
        $doc = esc_sql( $wpdb->prefix . 'ev_documents' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $doc ) ) !== $doc ) {
            return false;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$doc}`" ) > 0;
    }

    /**
     * True once the 1.6.0 columns and tables exist. Code that reads the new
     * columns checks this, so nothing breaks in the short window between
     * uploading 1.6.0 and the first admin page load (rule D7).
     */
    public static function schema_ready() {
        return (bool) get_option( 'evda_m160_schema', false ) || (int) get_option( 'evda_schema_version', 0 ) >= 160;
    }

    /**
     * True once the 1.7.0 additions exist (employee date of birth and the
     * reference number counters table). Features that use them check this.
     */
    public static function schema_170_ready() {
        return (bool) get_option( 'evda_m170_schema', false ) || (int) get_option( 'evda_schema_version', 0 ) >= 170;
    }

    /**
     * Safer defaults that apply to brand-new installs only.
     *
     * A site that already used the plugin keeps its current behaviour (for
     * example partial name search) until the administrator changes the setting.
     * A new install is one with no stored version and no employees.
     */
    private static function apply_new_install_defaults() {
        if ( false !== get_option( 'evda_db_version', false ) || false !== get_option( 'ev_db_version', false ) ) {
            return; // Existing site: leave everything as it is.
        }

        global $wpdb;
        $emp = esc_sql( $wpdb->prefix . 'ev_employees' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $has_employees = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$emp}`" ) > 0;
        if ( $has_employees ) {
            return; // Data kept from an earlier install: treat as an existing site.
        }

        add_option( 'evda_name_search_mode', 'exact' );
        // 1.7.0: new installs use the site's own date format and a neutral ID label.
        // Existing sites keep the English "January 5, 2026" format and the "CNIC" label.
        add_option( 'evda_letter_date_format', 'site' );
        add_option( 'evda_national_id_label', '' ); // Empty = the translated words "National ID".
        // 2.0.0: "What was checked" on the verification page, fingerprint on documents, no extra date line.
        EVDA_Trust::new_install_defaults();
    }

    /**
     * One-time copy of the old email log (stored in the "evda_email_logs" option)
     * into the email log table. The old option is left in place, untouched.
     */
    public static function migrate_email_log() {
        if ( get_option( 'evda_email_log_migrated' ) ) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'evda_email_log';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
            return; // Table could not be created; try again on the next upgrade check.
        }

        $old = get_option( 'evda_email_logs', array() );
        if ( is_array( $old ) && $old ) {
            // The option stores newest first; insert oldest first so ids follow time order.
            foreach ( array_reverse( $old ) as $row ) {
                if ( ! is_array( $row ) ) {
                    continue;
                }
                $sent_at = isset( $row['sent_at'] ) ? (string) $row['sent_at'] : '';
                if ( ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $sent_at ) ) {
                    $sent_at = current_time( 'mysql' );
                }
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->insert(
                    $table,
                    array(
                        'employee_id' => substr( sanitize_text_field( $row['employee_id'] ?? '' ), 0, 50 ),
                        'email'       => substr( sanitize_text_field( $row['email'] ?? '' ), 0, 200 ),
                        'type'        => substr( sanitize_key( $row['type'] ?? '' ), 0, 100 ),
                        'vid'         => substr( sanitize_text_field( $row['vid'] ?? '' ), 0, 64 ),
                        'sent'        => empty( $row['sent'] ) ? 0 : 1,
                        'sent_at'     => $sent_at,
                    ),
                    array( '%s', '%s', '%s', '%s', '%d', '%s' )
                );
            }
        }

        // Stop WordPress loading the old log on every page. Its contents are not changed.
        if ( function_exists( 'wp_set_option_autoload' ) ) {
            wp_set_option_autoload( 'evda_email_logs', false );
        }

        update_option( 'evda_email_log_migrated', 1, false );
    }

    public static function get_missing_tables() {
        global $wpdb;
        $missing = array();
        foreach ( array('ev_employees','ev_documents') as $t ) {
            $table = $wpdb->prefix . $t;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table ) ) !== $table ) $missing[] = $table;
        }
        return $missing;
    }


    /**
     * Migrates options from old ev_ prefix to evda_ prefix.
     * Runs once on activation/upgrade to preserve existing user data.
     */
    public static function migrate_options() {
        $option_map = array(
            'ev_db_version'                    => 'evda_db_version',
            'ev_company_logo'                  => 'evda_company_logo',
            'ev_document_verification_page'    => 'evda_document_verification_page',
            'ev_employee_verification_page'    => 'evda_employee_verification_page',
            'ev_keep_data_on_uninstall'        => 'evda_keep_data_on_uninstall',
            'ev_email_enabled'                 => 'evda_email_enabled',
            'ev_email_subject_internship'      => 'evda_email_subject_internship',
            'ev_email_subject_experience'      => 'evda_email_subject_experience',
            'ev_email_body_internship'         => 'evda_email_body_internship',
            'ev_email_body_experience'         => 'evda_email_body_experience',
            'ev_email_color_header'            => 'evda_email_color_header',
            'ev_email_color_accent'            => 'evda_email_color_accent',
            'ev_email_color_button'            => 'evda_email_color_button',
            'ev_email_color_bg'                => 'evda_email_color_bg',
            'ev_email_color_text'              => 'evda_email_color_text',
            'ev_email_color_title_bg'          => 'evda_email_color_title_bg',
            'ev_email_color_title_tx'          => 'evda_email_color_title_tx',
            'ev_email_logs'                    => 'evda_email_logs',
            'ev_letter_template_internship'    => 'evda_letter_template_internship',
            'ev_letter_template_experience'    => 'evda_letter_template_experience',
            'ev_letter_footer_message'         => 'evda_letter_footer_message',
            'ev_letter_header_info'            => 'evda_letter_header_info',
            'ev_signature_enabled'             => 'evda_signature_enabled',
            'ev_signature_name'                => 'evda_signature_name',
            'ev_signature_title'               => 'evda_signature_title',
            'ev_signature_image'               => 'evda_signature_image',
            'ev_custom_field_defs'             => 'evda_custom_field_defs',
            'ev_search_fields'                 => 'evda_search_fields',
            'ev_letter_style_primary_color'    => 'evda_letter_style_primary_color',
            'ev_letter_style_text_color'       => 'evda_letter_style_text_color',
            'ev_letter_style_bg_color'         => 'evda_letter_style_bg_color',
            'ev_letter_style_border_color'     => 'evda_letter_style_border_color',
            'ev_letter_style_font_family'      => 'evda_letter_style_font_family',
            'ev_letter_style_font_size_body'   => 'evda_letter_style_font_size_body',
            'ev_letter_style_font_size_title'  => 'evda_letter_style_font_size_title',
            'ev_letter_style_line_height'      => 'evda_letter_style_line_height',
            'ev_letter_style_page_padding'     => 'evda_letter_style_page_padding',
            'ev_letter_style_show_border'      => 'evda_letter_style_show_border',
            'ev_letter_style_title_underline'  => 'evda_letter_style_title_underline',
            'ev_letter_style_show_qr'          => 'evda_letter_style_show_qr',
            'ev_letter_style_print_bar_color'  => 'evda_letter_style_print_bar_color',
            'ev_letter_style_header_bg'        => 'evda_letter_style_header_bg',
            'ev_letter_style_header_text'      => 'evda_letter_style_header_text',
        );

        $sentinel = '~~evda_not_set~~';
        foreach ( $option_map as $old_key => $new_key ) {
            // Only migrate if old value exists AND new key is not already set
            $new_value = get_option( $new_key, $sentinel );
            if ( $new_value === $sentinel ) {
                // New key doesn't exist yet, so check if the old key has a value
                $old_value = get_option( $old_key, $sentinel );
                if ( $old_value !== $sentinel ) {
                    // Old value exists, so copy it across
                    update_option( $new_key, $old_value );
                }
            }
        }
    }


    /**
     * Whether WordPress runs on SQLite (the SQLite Database Integration drop-in, used
     * by WordPress Playground and the WordPress.org Live Preview). 1.9.6.
     *
     * @return bool
     */
    public static function is_sqlite() {
        global $wpdb;
        return ( defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE )
            || ( defined( 'DATABASE_TYPE' ) && 'sqlite' === DATABASE_TYPE )
            || ( class_exists( 'WP_SQLite_DB' ) && $wpdb instanceof WP_SQLite_DB );
    }

    /**
     * ON condition joining letters (alias d) to employees (alias e) by Employee ID.
     *
     * MySQL / MariaDB: the expression used since 1.6.0, unchanged, which compares
     * both columns as utf8mb4_unicode_ci so tables with different collations still
     * join. SQLite has no such collation (Playground showed "no such collation
     * sequence"), so there the columns are compared directly.
     *
     * @return string SQL, no user input.
     */
    public static function employee_join_on() {
        if ( self::is_sqlite() ) {
            return 'd.employee_id = e.employee_id';
        }
        return 'CONVERT( d.employee_id USING utf8mb4 ) COLLATE utf8mb4_unicode_ci = CONVERT( e.employee_id USING utf8mb4 ) COLLATE utf8mb4_unicode_ci';
    }

    /**
     * Returns a validated, escaped table name.
     * Ensures only our own plugin tables can be used in queries.
     *
     * @param string $table Raw table name.
     * @return string|false Escaped table name or false if not whitelisted.
     */
    public static function validate_table( $table ) {
        global $wpdb;
        $allowed = array(
            $wpdb->prefix . 'ev_employees',
            $wpdb->prefix . 'ev_documents',
            $wpdb->prefix . 'evda_email_log',
            $wpdb->prefix . 'evda_audit_log',
            $wpdb->prefix . 'evda_verification_log',
            $wpdb->prefix . 'evda_counters',
        );
        if ( in_array( $table, $allowed, true ) ) {
            return esc_sql( $table );
        }
        return false;
    }

    public static function employees_table() { global $wpdb; return $wpdb->prefix . 'ev_employees'; }
    public static function documents_table()  { global $wpdb; return $wpdb->prefix . 'ev_documents'; }
    public static function email_log_table()  { global $wpdb; return $wpdb->prefix . 'evda_email_log'; }
    public static function audit_log_table()  { global $wpdb; return $wpdb->prefix . 'evda_audit_log'; }
    public static function verification_log_table() { global $wpdb; return $wpdb->prefix . 'evda_verification_log'; }
    public static function counters_table() { global $wpdb; return $wpdb->prefix . 'evda_counters'; }
}
