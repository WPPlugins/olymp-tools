<?php
/**
 * Olymp Portal: Settings
 *
 * The connection of this site to the Olymp Portal of Olymp Agency: the
 * portal's address and the customer's API key. Every portal tool (e.g. Lead
 * Tracking) sends its data through Olymp_Tools_Portal_Client with this key.
 * Landing page of the "Olymp Portal" menu.
 *
 * The key is a secret: it is never printed back into the page. The form only
 * shows its last characters, and an empty key field keeps the saved key.
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/portal-client.php';

class Olymp_Tool_Portal_Settings implements Olymp_Tool {

    /** Option: connection settings (array{url: string, key: string}). */
    const OPT_SETTINGS = 'olymp_tools_portal_settings';

    /** API keys of the portal: "olymp_" followed by a base64url string. */
    const KEY_PATTERN = '/^olymp_[A-Za-z0-9_-]{20,100}$/';

    // ── Olymp_Tool contract ───────────────────────────────────────────────────

    public function get_id() {
        return 'settings';
    }

    public function get_menu_label() {
        return __( 'Settings', 'olymp-tools' );
    }

    public function get_page_title() {
        return __( 'Olymp Portal Settings', 'olymp-tools' );
    }

    public function init() {
    }

    public function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $settings = self::get_settings();

        include __DIR__ . '/portal-settings-page.php';
    }

    /**
     * Persist address and key (shared olymp_portal_save AJAX endpoint). An empty
     * key field keeps the saved key.
     */
    public function save() {
        check_ajax_referer( Olymp_Tools::NONCE, 'nonce' );

        $url = isset( $_POST['url'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['url'] ) ) ) : '';
        $key = isset( $_POST['key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['key'] ) ) ) : '';

        if ( '' !== $url ) {
            if ( ! self::is_allowed_url( $url ) ) {
                wp_send_json_error( array( 'message' => __( 'Invalid address. Expected e.g. https://portal.example.com (http:// only for local addresses).', 'olymp-tools' ) ) );
            }
            $url = untrailingslashit( esc_url_raw( $url, array( 'https', 'http' ) ) );
        }

        if ( '' === $key ) {
            $key = self::get_settings()['key'];
        } elseif ( ! preg_match( self::KEY_PATTERN, $key ) ) {
            wp_send_json_error( array( 'message' => __( 'This is not an Olymp Portal API key (it starts with "olymp_").', 'olymp-tools' ) ) );
        }

        update_option( self::OPT_SETTINGS, array( 'url' => $url, 'key' => $key ), false );

        return array( 'message' => __( 'Olymp Portal settings saved.', 'olymp-tools' ) );
    }

    // ── Settings ──────────────────────────────────────────────────────────────

    /**
     * @return array{url: string, key: string}
     */
    public static function get_settings() {
        $saved = get_option( self::OPT_SETTINGS, array() );
        $saved = is_array( $saved ) ? $saved : array();

        return array(
            'url' => isset( $saved['url'] ) ? (string) $saved['url'] : '',
            'key' => isset( $saved['key'] ) && preg_match( self::KEY_PATTERN, (string) $saved['key'] ) ? (string) $saved['key'] : '',
        );
    }

    /**
     * Whether $url may be the portal address: it must state its scheme (esc_url_raw
     * would silently put "http://" in front of a bare host) and use https, so the
     * key never travels unencrypted — http only for local development addresses.
     *
     * @param string $url
     * @return bool
     */
    private static function is_allowed_url( $url ) {
        $scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
        $host   = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );

        if ( '' === $host || ! preg_match( '#^https?://#i', $url ) ) {
            return false;
        }

        return 'https' === $scheme
            || in_array( $host, array( 'localhost', '127.0.0.1', '[::1]' ), true )
            || (bool) preg_match( '/\.(local|test|localhost)$/', $host );
    }

    /**
     * The connection for the portal tools, or null while address or key is missing.
     *
     * @return array{url: string, key: string}|null
     */
    public static function get_connection() {
        $settings = self::get_settings();
        return '' !== $settings['url'] && '' !== $settings['key'] ? $settings : null;
    }

    /**
     * @return string URL of this settings page.
     */
    public static function page_url() {
        return admin_url( 'admin.php?page=' . Olymp_Tools::PORTAL_MENU_SLUG );
    }
}
