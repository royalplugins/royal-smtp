<?php
/**
 * Personal data tools for the email log: exporter, eraser and suggested privacy policy text.
 *
 * @package Royal_SMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * RSMTP_Privacy class
 */
class RSMTP_Privacy {

    /**
     * Register the hooks.
     */
    public static function init() {
        add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
        add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
        add_action( 'admin_init', array( __CLASS__, 'add_policy_text' ) );
    }

    /**
     * @param array $exporters Registered exporters.
     * @return array
     */
    public static function register_exporter( $exporters ) {
        $exporters['royal-smtp'] = array(
            'exporter_friendly_name' => __( 'Royal SMTP email log', 'royal-smtp' ),
            'callback'               => array( __CLASS__, 'export' ),
        );
        return $exporters;
    }

    /**
     * @param array $erasers Registered erasers.
     * @return array
     */
    public static function register_eraser( $erasers ) {
        $erasers['royal-smtp'] = array(
            'eraser_friendly_name' => __( 'Royal SMTP email log', 'royal-smtp' ),
            'callback'             => array( __CLASS__, 'erase' ),
        );
        return $erasers;
    }

    /**
     * Log rows whose recipient list contains this exact address. The log is capped at
     * 1000 rows by the retention setting, so one query covers it.
     *
     * @param string $email Address.
     * @return object[]
     */
    private static function rows_for( $email ) {
        global $wpdb;
        $table = $wpdb->prefix . 'rsmtp_email_log';
        $email = strtolower( trim( (string) $email ) );

        if ( ! is_email( $email ) || $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            return array();
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix.
        $candidates = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE to_email LIKE %s ORDER BY id ASC", '%' . $wpdb->esc_like( $email ) . '%' ) );

        $rows = array();
        foreach ( (array) $candidates as $row ) {
            if ( in_array( $email, RSMTP_Logger::split_addresses( $row->to_email ), true ) ) {
                $rows[] = $row;
            }
        }
        return $rows;
    }

    /**
     * Personal data exporter.
     *
     * @param string $email Address.
     * @param int    $page  Page (everything is returned on the first).
     * @return array
     */
    public static function export( $email, $page = 1 ) {
        $items = array();
        if ( 1 === (int) $page ) {
            foreach ( self::rows_for( $email ) as $row ) {
                $items[] = array(
                    'group_id'    => 'royal-smtp-email-log',
                    'group_label' => __( 'Emails sent from this site', 'royal-smtp' ),
                    'item_id'     => 'rsmtp-log-' . (int) $row->id,
                    'data'        => array(
                        array( 'name' => __( 'Date', 'royal-smtp' ), 'value' => $row->created_at ),
                        array( 'name' => __( 'Recipient', 'royal-smtp' ), 'value' => strtolower( trim( $email ) ) ),
                        array( 'name' => __( 'Subject', 'royal-smtp' ), 'value' => $row->subject ),
                        array( 'name' => __( 'Status', 'royal-smtp' ), 'value' => $row->status ),
                    ),
                );
            }
        }
        return array( 'data' => $items, 'done' => true );
    }

    /**
     * Personal data eraser: deletes every log row sent to the address.
     *
     * @param string $email Address.
     * @param int    $page  Page (everything is erased on the first).
     * @return array
     */
    public static function erase( $email, $page = 1 ) {
        global $wpdb;
        $table   = $wpdb->prefix . 'rsmtp_email_log';
        $removed = 0;
        foreach ( self::rows_for( $email ) as $row ) {
            $removed += (int) $wpdb->delete( $table, array( 'id' => (int) $row->id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
        return array(
            'items_removed'  => $removed > 0,
            'items_retained' => false,
            'messages'       => array(),
            'done'           => true,
        );
    }

    /**
     * Suggested privacy policy text.
     */
    public static function add_policy_text() {
        // Core accepts policy text only on wp-admin screens; admin_init also fires for AJAX and CLI.
        if ( ! function_exists( 'wp_add_privacy_policy_content' ) || ! is_admin() || wp_doing_ajax() ) {
            return;
        }
        wp_add_privacy_policy_content(
            'Royal SMTP',
            wp_kses_post( wpautop( __( 'When this site sends you an email, Royal SMTP may keep a log entry with the recipient addresses, the subject, the delivery status and the time it was sent, so the site owner can check that email is being delivered. The email body is not stored. The log keeps only the most recent entries and older ones are deleted automatically. The email is delivered through the email service the site owner has chosen, which processes it under its own privacy policy.', 'royal-smtp' ) ) )
        );
    }
}
