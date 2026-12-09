<?php
/**
 * Plugin Installer - Handles activation and deactivation
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RSMTP_Installer {

    /**
     * Log rows rewritten per request while finishing an update.
     */
    const UPGRADE_BATCH = 500;

    /**
     * Plugin activation
     */
    public static function activate() {
        self::maybe_upgrade(); // Before create_tables() records the new version.
        self::create_tables();
        self::set_default_options();

        // Store activation time
        if ( ! get_option( 'rsmtp_activated_time' ) ) {
            update_option( 'rsmtp_activated_time', time() );
        }

        // Clear any cached data
        wp_cache_flush();

        do_action( 'rsmtp_activated' );
    }

    /**
     * Bring an existing log table up to date after an update: the recipient column holds the
     * full list, stored headers are cleared and recipient lists are rewritten as bare addresses.
     */
    public static function maybe_upgrade() {
        $installed = (string) get_option( 'rsmtp_db_version', '' );

        // Active here but never installed on this site, as on a network-activated sub-site.
        if ( '' === $installed ) {
            self::create_tables();
            self::set_default_options();
            if ( ! get_option( 'rsmtp_activated_time' ) ) {
                update_option( 'rsmtp_activated_time', time() );
            }
            return;
        }

        if ( version_compare( $installed, '1.0.2', '>=' ) ) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'rsmtp_email_log';
        self::create_tables();

        if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            return;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix.
        $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET headers = NULL WHERE headers IS NOT NULL AND id > %d", 0 ) );

        // Recipient lists are rewritten in batches, over as many requests as it takes.
        if ( false === get_option( 'rsmtp_upgrade_cursor' ) ) {
            add_option( 'rsmtp_upgrade_cursor', 0, '', false );
        }
        self::continue_upgrade();
    }

    /**
     * Rewrite the next batch of old recipient lists as bare addresses; removes the cursor when done.
     */
    public static function continue_upgrade() {
        $cursor = get_option( 'rsmtp_upgrade_cursor' );
        if ( false === $cursor ) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'rsmtp_email_log';
        if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            delete_option( 'rsmtp_upgrade_cursor' );
            return;
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix.
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, to_email FROM {$table} WHERE id > %d ORDER BY id ASC LIMIT %d", (int) $cursor, self::UPGRADE_BATCH ) );
        foreach ( (array) $rows as $row ) {
            $clean = implode( ', ', RSMTP_Logger::split_addresses( $row->to_email ) );
            if ( '' !== $clean && $clean !== $row->to_email ) {
                $wpdb->update( $table, array( 'to_email' => $clean ), array( 'id' => (int) $row->id ), array( '%s' ), array( '%d' ) );
            }
            $cursor = (int) $row->id;
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        if ( count( (array) $rows ) < self::UPGRADE_BATCH ) {
            delete_option( 'rsmtp_upgrade_cursor' );
        } else {
            update_option( 'rsmtp_upgrade_cursor', $cursor, false );
        }
    }

    /**
     * Plugin deactivation
     */
    public static function deactivate() {
        do_action( 'rsmtp_deactivated' );
    }

    /**
     * Create database tables
     */
    private static function create_tables() {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        // Email log table
        $table_email_log = $wpdb->prefix . 'rsmtp_email_log';
        $sql_email_log   = "CREATE TABLE $table_email_log (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            to_email text NOT NULL,
            subject varchar(255) NOT NULL,
            status varchar(50) NOT NULL DEFAULT 'sent',
            mailer varchar(50) NOT NULL,
            error_message text DEFAULT NULL,
            headers text DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY status (status),
            KEY created_at (created_at),
            KEY mailer (mailer)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql_email_log );

        update_option( 'rsmtp_db_version', RSMTP_VERSION );
    }

    /**
     * Set default options
     */
    private static function set_default_options() {
        $defaults = array(
            'from_email'       => get_option( 'admin_email' ),
            'from_name'        => get_bloginfo( 'name' ),
            'force_from_email' => false,
            'force_from_name'  => false,
            'mailer'           => 'other_smtp',
            'smtp_port'        => 587,
            'smtp_encryption'  => 'tls',
            'smtp_auth'        => true,
            'enable_log'       => true,
            'log_retention'    => 100,
        );

        if ( get_option( 'rsmtp_settings' ) === false ) {
            update_option( 'rsmtp_settings', $defaults );
        }
    }
}
