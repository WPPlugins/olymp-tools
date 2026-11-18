<?php
/**
 * Olymp Portal: client
 *
 * Sends JSON to the Olymp Portal's API with the API key from the portal
 * settings (Authorization: Bearer). Used by every portal tool; the endpoints
 * are described in the portal backend's README ("Olymp Tools plugin").
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Olymp_Tools_Portal_Client {

    /**
     * POST a JSON body to a portal endpoint.
     *
     * wp_remote_post rather than wp_safe_remote_post: the address is entered
     * by an administrator, and a portal on a local address (development) must
     * work too.
     *
     * @param string $path    Endpoint path, e.g. '/api/olymp-tools/leads'.
     * @param array  $body    Request body.
     * @param int    $timeout Seconds.
     * @return array|WP_Error Decoded response body, or an error with a message for the admin.
     */
    public static function post( $path, $body, $timeout = 30 ) {
        $connection = Olymp_Tool_Portal_Settings::get_connection();
        if ( null === $connection ) {
            return new WP_Error( 'not_configured', __( 'The connection to the Olymp Portal is not set up: enter the address and the API key under Olymp Portal > Settings.', 'olymp-tools' ) );
        }

        $response = wp_remote_post(
            $connection['url'] . $path,
            array(
                'timeout'     => $timeout,
                'headers'     => array(
                    'Authorization' => 'Bearer ' . $connection['key'],
                    'Content-Type'  => 'application/json',
                ),
                'body'        => wp_json_encode( $body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
                'data_format' => 'body',
            )
        );

        if ( is_wp_error( $response ) ) {
            return new WP_Error(
                'unreachable',
                /* translators: %s: error message of the HTTP request */
                sprintf( __( 'The Olymp Portal could not be reached: %s', 'olymp-tools' ), $response->get_error_message() )
            );
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        $data = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( 200 === $code && is_array( $data ) ) {
            return $data;
        }

        if ( 401 === $code ) {
            return new WP_Error( 'unauthorized', __( 'The Olymp Portal does not accept the API key. Check it under Olymp Portal > Settings.', 'olymp-tools' ) );
        }

        if ( 429 === $code ) {
            return new WP_Error( 'rate_limited', __( 'The Olymp Portal received too many requests from this customer. The next run tries again.', 'olymp-tools' ) );
        }

        return new WP_Error(
            'http_' . $code,
            isset( $data['error'] ) && is_string( $data['error'] )
                /* translators: 1: HTTP status code, 2: error message from the portal */
                ? sprintf( __( 'The Olymp Portal returned HTTP %1$d: %2$s', 'olymp-tools' ), $code, $data['error'] )
                /* translators: %d: HTTP status code */
                : sprintf( __( 'The Olymp Portal returned HTTP %d.', 'olymp-tools' ), $code )
        );
    }
}
