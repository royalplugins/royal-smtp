<?php
/**
 * Admin Class - Handles admin interface
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RSMTP_Admin {

    /**
     * Singleton instance
     *
     * @var RSMTP_Admin
     */
    private static $instance = null;

    /**
     * Get singleton instance
     *
     * @return RSMTP_Admin
     */
    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
            self::$instance->init();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    private function __construct() {
        // Private constructor for singleton
    }

    /**
     * Initialize admin
     */
    private function init() {
        add_action( 'admin_menu', array( $this, 'add_menu' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
        add_filter( 'admin_footer_text', array( $this, 'admin_footer_text' ) );
        add_action( 'admin_notices', array( $this, 'setup_notice' ) );
    }

    /**
     * Add admin menu
     */
    public function add_menu() {
        add_menu_page(
            __( 'Royal SMTP', 'royal-smtp' ),
            __( 'Royal SMTP', 'royal-smtp' ),
            'manage_options',
            'royal-smtp',
            array( $this, 'settings_page' ),
            'dashicons-email-alt',
            81
        );

        add_submenu_page(
            'royal-smtp',
            __( 'Settings', 'royal-smtp' ),
            __( 'Settings', 'royal-smtp' ),
            'manage_options',
            'royal-smtp',
            array( $this, 'settings_page' )
        );

        add_submenu_page(
            'royal-smtp',
            __( 'Email Log', 'royal-smtp' ),
            __( 'Email Log', 'royal-smtp' ),
            'manage_options',
            'rsmtp-email-log',
            array( $this, 'email_log_page' )
        );
    }

    /**
     * Enqueue admin assets
     *
     * @param string $hook Current admin page hook.
     */
    public function enqueue_assets( $hook ) {
        if ( strpos( $hook, 'royal-smtp' ) === false && strpos( $hook, 'rsmtp-' ) === false ) {
            return;
        }

        $css_file = RSMTP_PLUGIN_DIR . 'admin/css/admin.css';
        $js_file  = RSMTP_PLUGIN_DIR . 'admin/js/admin.js';

        $css_version = file_exists( $css_file ) ? filemtime( $css_file ) : RSMTP_VERSION;
        $js_version  = file_exists( $js_file ) ? filemtime( $js_file ) : RSMTP_VERSION;

        wp_enqueue_style( 'rsmtp-admin', RSMTP_PLUGIN_URL . 'admin/css/admin.css', array(), $css_version );
        wp_enqueue_script( 'rsmtp-admin', RSMTP_PLUGIN_URL . 'admin/js/admin.js', array( 'jquery' ), $js_version, true );

        wp_localize_script( 'rsmtp-admin', 'rsmtp_ajax', array(
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'rsmtp_nonce' ),
            'strings'  => array(
                'sending'        => __( 'Sending...', 'royal-smtp' ),
                'send_test'      => __( 'Send Test Email', 'royal-smtp' ),
                'test_success'   => __( 'Test email sent successfully!', 'royal-smtp' ),
                'test_failed'    => __( 'Test email failed:', 'royal-smtp' ),
                'saving'         => __( 'Saving...', 'royal-smtp' ),
                'save_settings'  => __( 'Save Settings', 'royal-smtp' ),
                'saved'          => __( 'Settings saved!', 'royal-smtp' ),
                'confirm_clear'  => __( 'Are you sure you want to clear all email logs?', 'royal-smtp' ),
                'clearing'       => __( 'Clearing...', 'royal-smtp' ),
                'cleared'        => __( 'Email log cleared!', 'royal-smtp' ),
            ),
        ) );
    }

    /**
     * Render settings page
     */
    public function settings_page() {
        // Handle settings save
        if ( isset( $_POST['rsmtp_save_settings'] ) && check_admin_referer( 'rsmtp_settings', 'rsmtp_settings_nonce' ) ) {
            $problems = $this->save_settings();
            if ( false === $problems ) {
                echo '<div class="notice notice-error"><p>' . esc_html__( 'You do not have permission to change these settings.', 'royal-smtp' ) . '</p></div>';
            } else {
                echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'royal-smtp' ) . '</p></div>';
                foreach ( $problems as $problem ) {
                    echo '<div class="notice notice-warning"><p>' . esc_html( $problem ) . '</p></div>';
                }
            }
        }

        include RSMTP_PLUGIN_DIR . 'admin/views/settings.php';
    }

    /**
     * Warn on the plugin's screens, the Dashboard and Plugins when the chosen mailer cannot send.
     */
    public function setup_notice() {
        if ( ! current_user_can( 'manage_options' ) ) { // audit:multisite-manage-options-safe -- per-site scope: this site's own mail settings
            return;
        }
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        $id     = $screen ? (string) $screen->id : '';
        if ( false === strpos( $id, 'royal-smtp' ) && false === strpos( $id, 'rsmtp-' ) && ! in_array( $id, array( 'dashboard', 'plugins' ), true ) ) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- only skips the notice on the request that saves settings; the save itself checks the nonce.
        if ( isset( $_POST['rsmtp_save_settings'] ) ) {
            return;
        }
        $problem = RSMTP_Core::instance()->get_setup_problem();
        if ( '' === $problem ) {
            return;
        }
        printf(
            '<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
            esc_html( $problem ),
            esc_url( admin_url( 'admin.php?page=royal-smtp' ) ),
            esc_html__( 'Open Royal SMTP settings', 'royal-smtp' )
        );
    }

    /**
     * Render email log page
     */
    public function email_log_page() {
        include RSMTP_PLUGIN_DIR . 'admin/views/email-log.php';
    }

    /**
     * Save settings
     *
     * Note: This method is only called after nonce verification in settings_page().
     * phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in settings_page() before calling this method.
     */
    private function save_settings() {
        if ( ! current_user_can( 'manage_options' ) ) { // audit:multisite-manage-options-safe -- per-site scope: this site's own mail settings
            return false;
        }

        $settings = rsmtp_get_settings();
        $problems = array();

        // From settings
        $from_typed = trim( self::posted_text( 'from_email' ) );
        $from_email = sanitize_email( $from_typed );
        // Saved only as typed: input that sanitizing would change into another address is refused.
        if ( '' === $from_typed || ( $from_email === $from_typed && is_email( $from_email ) ) ) {
            $settings['from_email'] = $from_email;
        } else {
            $problems[] = __( 'The From email was not saved: enter a valid email address.', 'royal-smtp' );
        }
        $settings['from_name']        = self::posted_text( 'from_name' );
        $settings['force_from_email'] = isset( $_POST['force_from_email'] );
        $settings['force_from_name']  = isset( $_POST['force_from_name'] );

        // Mailer selection: an unknown value keeps the current mailer.
        $mailer = sanitize_key( self::posted_text( 'mailer' ) );
        if ( isset( self::get_mailer_options()[ $mailer ] ) ) {
            $settings['mailer'] = $mailer;
        }

        // Credentials: a blank field keeps the saved value; Remove clears it; a wp-config.php constant wins.
        $remove = isset( $_POST['rsmtp_remove_secret'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['rsmtp_remove_secret'] ) ) : array();
        foreach ( array_keys( rsmtp_secret_keys() ) as $secret_key ) {
            if ( null !== rsmtp_secret_constant_value( $secret_key ) ) {
                unset( $settings[ $secret_key ] );
                continue;
            }
            $raw = isset( $_POST[ $secret_key ] ) && is_string( $_POST[ $secret_key ] ) ? wp_unslash( $_POST[ $secret_key ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- API keys lose whitespace and control characters below; the SMTP password is kept byte-for-byte.
            $new = 'smtp_password' === $secret_key ? $raw : (string) preg_replace( '/[\s\x00-\x1F\x7F]+/', '', $raw );
            if ( strlen( $new ) > 1024 ) {
                $problems[] = __( 'A credential was not saved: it is longer than 1024 characters.', 'royal-smtp' );
            } elseif ( '' !== $new ) {
                $settings[ $secret_key ] = $new; // A newly typed value wins over a ticked Remove box.
            } elseif ( in_array( $secret_key, $remove, true ) ) {
                $settings[ $secret_key ] = '';
            }
        }

        // Mailgun
        $mailgun_domain = strtolower( trim( self::posted_text( 'mailgun_domain' ) ) );
        if ( '' === $mailgun_domain || self::is_hostname( $mailgun_domain ) ) {
            $settings['mailgun_domain'] = $mailgun_domain;
        } else {
            $problems[] = __( 'The Mailgun domain was not saved: enter a domain name such as mg.example.com.', 'royal-smtp' );
        }
        $region                     = sanitize_key( self::posted_text( 'mailgun_region' ) );
        $settings['mailgun_region'] = in_array( $region, array( 'us', 'eu' ), true ) ? $region : 'us';

        // SMTP.com
        $settings['smtpcom_sender'] = self::posted_text( 'smtpcom_sender' );

        // Other SMTP
        $settings['smtp_host']       = self::posted_text( 'smtp_host' );
        $port                        = absint( self::posted_text( 'smtp_port' ) );
        $settings['smtp_port']       = ( $port >= 1 && $port <= 65535 ) ? $port : 587;
        $encryption                  = sanitize_key( self::posted_text( 'smtp_encryption' ) );
        $settings['smtp_encryption'] = in_array( $encryption, array( 'none', 'ssl', 'tls' ), true ) ? $encryption : 'tls';
        $settings['smtp_auth']       = isset( $_POST['smtp_auth'] );
        $settings['smtp_username']   = self::posted_text( 'smtp_username' );

        // Logging
        $settings['enable_log']    = isset( $_POST['enable_log'] );
        $retention                 = absint( self::posted_text( 'log_retention' ) );
        $settings['log_retention'] = 0 === $retention ? 100 : min( 1000, max( 10, $retention ) );

        // Data removal on delete (off unless the owner ticks it)
        $settings['delete_data_on_uninstall'] = isset( $_POST['delete_data_on_uninstall'] );

        rsmtp_update_settings( $settings );
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        return $problems;
    }

    /**
     * A posted text field: sanitized, at most 255 characters, '' when missing or not a string.
     *
     * @param string $key Field name.
     * @return string
     */
    private static function posted_text( $key ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read only from save_settings(), after the nonce check.
        if ( ! isset( $_POST[ $key ] ) || ! is_string( $_POST[ $key ] ) ) {
            return '';
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized here.
        $value = sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
        return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, 255 ) : substr( $value, 0, 255 );
    }

    /**
     * Whether a value is a plain DNS host name (letters, digits, hyphens, dots; at least one dot).
     *
     * @param string $host Host name.
     * @return bool
     */
    public static function is_hostname( $host ) {
        return RSMTP_Mailer::is_hostname( $host );
    }

    /**
     * Customize admin footer text on plugin pages
     *
     * @param string $text Default footer text.
     * @return string
     */
    public function admin_footer_text( $text ) {
        $screen = get_current_screen();

        if ( $screen && ( strpos( $screen->id, 'royal-smtp' ) !== false || strpos( $screen->id, 'rsmtp-' ) !== false ) ) {
            return 'Built by <a href="https://royalplugins.com" target="_blank" rel="noopener noreferrer">Royal Plugins</a> | Thank you for creating with WordPress.';
        }

        return $text;
    }

    /**
     * Get available mailers for dropdown
     *
     * @return array
     */
    public static function get_mailer_options() {
        $options = array(
            'other_smtp' => __( 'Other SMTP (Gmail, custom)', 'royal-smtp' ),
            'sendgrid'   => 'SendGrid',
            'brevo'      => 'Brevo (Sendinblue)',
            'mailgun'    => 'Mailgun',
            'resend'     => 'Resend',
            'smtpcom'    => 'SMTP.com',
        );

        // Mailers added through the rsmtp_mailers filter.
        foreach ( RSMTP_Core::instance()->get_mailers() as $id => $mailer ) {
            if ( ! isset( $options[ $id ] ) ) {
                $options[ $id ] = $mailer->get_name();
            }
        }

        return $options;
    }
}
