<?php

namespace Beky\CachePilot\Intelligence;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades Intelligence Engine custom tables.
 */
final class Schema
{
    public const DB_VERSION = '1.0.0';

    public const OPTION_DB_VERSION = 'beky_cachepilot_intel_db_version';

    public static function tableReports(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'beky_cp_intel_reports';
    }

    public static function tableVitals(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'beky_cp_vitals';
    }

    public static function tableModuleState(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'beky_cp_module_state';
    }

    public static function install(): void
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset = $wpdb->get_charset_collate();
        $reports = self::tableReports();
        $vitals = self::tableVitals();
        $state = self::tableModuleState();

        $sql_reports = "CREATE TABLE {$reports} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            url_path varchar(512) NOT NULL DEFAULT '',
            report_type varchar(32) NOT NULL DEFAULT '',
            source varchar(16) NOT NULL DEFAULT 'lab',
            score double NOT NULL DEFAULT 0,
            element_tag varchar(64) NOT NULL DEFAULT '',
            element_selector varchar(512) NOT NULL DEFAULT '',
            element_id varchar(191) NOT NULL DEFAULT '',
            element_classes varchar(512) NOT NULL DEFAULT '',
            media_url text NULL,
            category varchar(64) NOT NULL DEFAULT '',
            plugin_guess varchar(191) NOT NULL DEFAULT '',
            suggested_fix varchar(64) NOT NULL DEFAULT '',
            status varchar(32) NOT NULL DEFAULT 'open',
            fingerprint varchar(64) NOT NULL DEFAULT '',
            payload longtext NULL,
            created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            PRIMARY KEY  (id),
            KEY url_type (url_path(191), report_type),
            KEY fingerprint (fingerprint),
            KEY status (status)
        ) {$charset};";

        $sql_vitals = "CREATE TABLE {$vitals} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            url_path varchar(512) NOT NULL DEFAULT '',
            device_class varchar(16) NOT NULL DEFAULT 'unknown',
            sample_count int(11) unsigned NOT NULL DEFAULT 0,
            lcp_p50 double NULL,
            lcp_p75 double NULL,
            cls_p50 double NULL,
            cls_p75 double NULL,
            inp_p50 double NULL,
            inp_p75 double NULL,
            fcp_p50 double NULL,
            fcp_p75 double NULL,
            ttfb_p50 double NULL,
            ttfb_p75 double NULL,
            last_lab_json longtext NULL,
            last_seen datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            PRIMARY KEY  (id),
            UNIQUE KEY url_device (url_path(191), device_class)
        ) {$charset};";

        $sql_state = "CREATE TABLE {$state} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            module_id varchar(64) NOT NULL DEFAULT '',
            report_id bigint(20) unsigned NOT NULL DEFAULT 0,
            url_path varchar(512) NOT NULL DEFAULT '',
            status varchar(32) NOT NULL DEFAULT 'applied',
            rollback_payload longtext NULL,
            baseline_lcp double NULL,
            baseline_cls double NULL,
            baseline_fcp double NULL,
            baseline_inp double NULL,
            baseline_ttfb double NULL,
            post_lcp double NULL,
            post_cls double NULL,
            post_fcp double NULL,
            post_inp double NULL,
            post_ttfb double NULL,
            verification_status varchar(32) NOT NULL DEFAULT 'pending',
            meta_json longtext NULL,
            applied_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            PRIMARY KEY  (id),
            KEY module_url (module_id, url_path(191)),
            KEY report_id (report_id),
            KEY verification (verification_status)
        ) {$charset};";

        dbDelta( $sql_reports );
        dbDelta( $sql_vitals );
        dbDelta( $sql_state );

        update_option( self::OPTION_DB_VERSION, self::DB_VERSION, false );
    }

    public static function maybeUpgrade(): void
    {
        $installed = (string) get_option( self::OPTION_DB_VERSION, '' );
        if ( self::DB_VERSION === $installed ) {
            return;
        }

        self::install();
    }

    public static function dropTables(): void
    {
        global $wpdb;

        $tables = [
            self::tableModuleState(),
            self::tableVitals(),
            self::tableReports(),
        ];

        foreach ( $tables as $table ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall drops plugin-owned tables via %i.
            $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) );
        }

        delete_option( self::OPTION_DB_VERSION );
    }
}
