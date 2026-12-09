<?php
/**
 * Mailgun Mailer - API-based email sending
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RSMTP_Mailer_Mailgun extends RSMTP_Mailer {

    /**
     * Get mailer ID
     *
     * @return string
     */
    public function get_id() {
        return 'mailgun';
    }

    /**
     * Get mailer name
     *
     * @return string
     */
    public function get_name() {
        return 'Mailgun';
    }

    /**
     * Get mailer description
     *
     * @return string
     */
    public function get_description() {
        return __( 'Mailgun - powerful email APIs for developers.', 'royal-smtp' );
    }

    /**
     * Get settings fields
     *
     * @return array
     */
    public function get_settings_fields() {
        return array(
            'mailgun_api_key' => array(
                'label'       => __( 'API Key', 'royal-smtp' ),
                'type'        => 'password',
                'placeholder' => 'key-xxxxxxxx',
                'description' => sprintf(
                    /* translators: %s: Mailgun API keys URL */
                    __( 'Get your API key from %s', 'royal-smtp' ),
                    '<a href="https://app.mailgun.com/app/account/security/api_keys" target="_blank" rel="noopener noreferrer">Mailgun Dashboard</a>'
                ),
            ),
            'mailgun_domain' => array(
                'label'       => __( 'Sending Domain', 'royal-smtp' ),
                'type'        => 'text',
                'placeholder' => 'mg.yourdomain.com',
                'description' => __( 'Your verified Mailgun sending domain.', 'royal-smtp' ),
            ),
            'mailgun_region' => array(
                'label'   => __( 'Region', 'royal-smtp' ),
                'type'    => 'select',
                'default' => 'us',
                'options' => array(
                    'us' => __( 'US', 'royal-smtp' ),
                    'eu' => __( 'EU', 'royal-smtp' ),
                ),
                'description' => __( 'Select the region where your Mailgun account is hosted.', 'royal-smtp' ),
            ),
        );
    }

    /**
     * Check if mailer is configured
     *
     * @return bool
     */
    public function is_configured() {
        $api_key = rsmtp_get_settings( 'mailgun_api_key' );
        $domain  = rsmtp_get_settings( 'mailgun_domain' );
        return '' !== (string) $api_key && ! empty( $domain );
    }

    /**
     * Get API URL based on region
     *
     * @return string
     */
    private function get_api_url() {
        $region = rsmtp_get_settings( 'mailgun_region', 'us' );
        $domain = rawurlencode( (string) rsmtp_get_settings( 'mailgun_domain' ) );

        if ( 'eu' === $region ) {
            return 'https://api.eu.mailgun.net/v3/' . $domain . '/messages';
        }

        return 'https://api.mailgun.net/v3/' . $domain . '/messages';
    }

    /**
     * Build a multipart/form-data body with the form fields and one "attachment" part per file.
     *
     * @param array  $fields   Form fields.
     * @param array  $files    Files from read_attachments().
     * @param string $boundary Boundary.
     * @return string
     */
    private function multipart_body( $fields, $files, $boundary ) {
        $clean = function ( $value ) {
            return str_replace( array( "\r", "\n", '"', '\\' ), '', (string) $value );
        };
        $out = '';
        foreach ( $fields as $name => $value ) {
            $out .= "--{$boundary}\r\n";
            $out .= 'Content-Disposition: form-data; name="' . $clean( $name ) . "\"\r\n\r\n";
            $out .= (string) $value . "\r\n";
        }
        foreach ( $files as $file ) {
            $out .= "--{$boundary}\r\n";
            $out .= 'Content-Disposition: form-data; name="attachment"; filename="' . $clean( $file['filename'] ) . "\"\r\n";
            $out .= 'Content-Type: ' . $clean( $file['type'] ) . "\r\n\r\n";
            $out .= $file['content'] . "\r\n";
        }
        return $out . "--{$boundary}--\r\n";
    }

    /**
     * Send email via Mailgun API
     *
     * @param array $atts Email attributes.
     * @return bool|WP_Error
     */
    public function send( $atts ) {
        $api_key = rsmtp_get_settings( 'mailgun_api_key' );
        $domain  = rsmtp_get_settings( 'mailgun_domain' );

        if ( '' === (string) $api_key || empty( $domain ) ) {
            return new WP_Error( 'missing_credentials', __( 'Mailgun API key or domain is not configured.', 'royal-smtp' ) );
        }

        if ( ! self::is_hostname( strtolower( (string) $domain ) ) ) {
            return new WP_Error( 'invalid_domain', __( 'The Mailgun sending domain is not a valid domain name. Enter it again in Royal SMTP settings.', 'royal-smtp' ) );
        }

        $headers = $this->parse_headers( isset( $atts['headers'] ) ? $atts['headers'] : array() );

        // Build from
        $from_email = isset( $atts['from_email'] ) ? $atts['from_email'] : rsmtp_get_settings( 'from_email' );
        $from_name  = isset( $atts['from_name'] ) ? $atts['from_name'] : rsmtp_get_settings( 'from_name' );
        $from       = ! empty( $from_name ) ? "{$from_name} <{$from_email}>" : $from_email;

        // Build recipients
        $to = $atts['to'];
        if ( is_array( $to ) ) {
            $to = implode( ', ', $to );
        }

        // Build form data
        $body = array(
            'from'    => $from,
            'to'      => $to,
            'subject' => isset( $atts['subject'] ) ? $atts['subject'] : '',
        );

        // Set content based on type
        if ( $headers['content_type'] === 'text/html' ) {
            $body['html'] = isset( $atts['message'] ) ? $atts['message'] : '';
        } else {
            $body['text'] = isset( $atts['message'] ) ? $atts['message'] : '';
        }

        // Add CC
        if ( ! empty( $headers['cc'] ) ) {
            $cc_list = array();
            foreach ( $headers['cc'] as $cc ) {
                $cc_list[] = ! empty( $cc['name'] ) ? "{$cc['name']} <{$cc['email']}>" : $cc['email'];
            }
            $body['cc'] = implode( ', ', $cc_list );
        }

        // Add BCC
        if ( ! empty( $headers['bcc'] ) ) {
            $bcc_list = array();
            foreach ( $headers['bcc'] as $bcc ) {
                $bcc_list[] = ! empty( $bcc['name'] ) ? "{$bcc['name']} <{$bcc['email']}>" : $bcc['email'];
            }
            $body['bcc'] = implode( ', ', $bcc_list );
        }

        // Add reply-to
        if ( ! empty( $headers['reply_to'] ) ) {
            $reply_to = $headers['reply_to'][0];
            $body['h:Reply-To'] = ! empty( $reply_to['name'] ) ? "{$reply_to['name']} <{$reply_to['email']}>" : $reply_to['email'];
        }

        // Custom headers, such as one-click unsubscribe
        foreach ( $headers['custom'] as $name => $value ) {
            $body[ 'h:' . $name ] = $value;
        }

        // Attachments
        $files = $this->read_attachments( $atts );
        if ( is_wp_error( $files ) ) {
            return $files;
        }

        $request_headers = array(
            'Authorization' => 'Basic ' . base64_encode( 'api:' . $api_key ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth.
        );

        // Form-urlencoded without files; multipart when there are files.
        if ( $files ) {
            $boundary                        = 'rsmtp-' . wp_generate_password( 24, false );
            $request_headers['Content-Type'] = 'multipart/form-data; boundary=' . $boundary;
            $body                            = $this->multipart_body( $body, $files, $boundary );
        }

        $response = wp_remote_post( $this->get_api_url(), array(
            'timeout' => 30,
            'headers' => $request_headers,
            'body'    => $body,
        ) );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $code = wp_remote_retrieve_response_code( $response );
        $data = json_decode( wp_remote_retrieve_body( $response ), true );

        // Mailgun returns 200 for success
        if ( $code >= 200 && $code < 300 ) {
            return true;
        }

        $error_message = __( 'Mailgun API error', 'royal-smtp' );
        if ( isset( $data['message'] ) ) {
            $error_message = $data['message'];
        }

        return new WP_Error( 'api_error', $error_message );
    }
}
