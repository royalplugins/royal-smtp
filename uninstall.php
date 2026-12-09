<?php
/**
 * Royal SMTP Uninstall
 *
 * Fired when the plugin is uninstalled. On a network, every site is visited and
 * follows its own "Delete Data on Uninstall" setting.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

if ( ! function_exists( 'rsmtp_uninstall_current_site' ) ) {
/**
 * Remove this site's settings, credentials and email log if the site asked for it.
 */
function rsmtp_uninstall_current_site() {
    global $wpdb;

    // Settings and the email log are kept unless the owner asked for removal.
    $settings = get_option( 'rsmtp_settings', array() );
    $remove   = ( is_array( $settings ) && ! empty( $settings['delete_data_on_uninstall'] ) )
        || ( defined( 'RSMTP_ALLOW_UNINSTALL' ) && RSMTP_ALLOW_UNINSTALL );

    if ( ! $remove ) {
        return;
    }

    // Delete options
    delete_option( 'rsmtp_settings' );
    delete_option( 'rsmtp_secrets' );
    delete_option( 'rsmtp_db_version' );
    delete_option( 'rsmtp_upgrade_cursor' );
    delete_option( 'rsmtp_activated_time' );

    // Drop custom table
    $table = $wpdb->prefix . 'rsmtp_email_log';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL -- Table name from $wpdb->prefix is safe.
    $wpdb->query( "DROP TABLE IF EXISTS {$table}" );
}
}

if ( is_multisite() ) {
    foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $rsmtp_site_id ) {
        switch_to_blog( (int) $rsmtp_site_id );
        rsmtp_uninstall_current_site();
        restore_current_blog();
    }
} else {
    rsmtp_uninstall_current_site();
}

// Clear any cached data
wp_cache_flush();
