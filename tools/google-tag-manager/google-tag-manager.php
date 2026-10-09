<?php
/**
 * Olymp Tool: Google Tag Manager
 *
 * Places the Google Tag Manager container and passes the consent a visitor
 * gives in the site's consent banner plugin on to Google Consent Mode v2, so
 * Google tags (GA4, Google Ads) in the container respect it — without any
 * consent logic in the container and without a separate GTM plugin.
 *
 * Consent source
 * --------------
 * Which banner plugin the consent is read from is a setting. Each supported
 * plugin is a consent source (consent-sources/, see
 * Olymp_Tools_GTM_Consent_Source); currently Complianz. With the source
 * "none" the tool sends no Consent Mode signals at all and only places the
 * container — for sites whose banner plugin sends Consent Mode itself or that
 * need no consent.
 *
 * How it works (with a consent source)
 * ------------------------------------
 * At the very top of <head> (wp_head, priority 0) one callback prints, in this
 * order:
 *
 *   1. The consent bridge (consent-script.php) with the source's reader,
 *      inline:
 *      a. sends the Consent Mode "default" (everything denied except the
 *         strictly necessary functionality/security storage);
 *      b. reads the choice the visitor has already made and applies it right
 *         away as an "update" — synchronously, so a returning visitor's known
 *         choice is in place before any Google tag runs. There is no race
 *         against the late load of the banner plugin's scripts;
 *      c. keeps comparing the choice and sends the complete state whenever it
 *         changes, so accepting, rejecting or withdrawing consent on the
 *         current page takes effect immediately.
 *   2. The GTM container (only when a container ID is set): the "gtm.js" start
 *      event and the async gtm.js loader. Printing it from the same callback
 *      guarantees it always comes after the consent commands.
 *
 * Without a consent source the container is printed later in <head> (priority
 * HEAD_PRIORITY_WITHOUT_SOURCE), so the consent default another plugin prints
 * in <head> comes first.
 *
 * The <noscript> iframe of the container is printed on wp_body_open.
 *
 * Without a container ID the tool only sends the consent signals; the
 * container must then be placed after them by other means.
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/consent-sources/interface-consent-source.php';
require_once __DIR__ . '/consent-sources/complianz.php';

class Olymp_Tool_Google_Tag_Manager implements Olymp_Tool {

    /*
     * Naming convention: every identifier this tool owns — option keys, script
     * ids, JS globals, class names — carries the tool-specific prefix
     * "olymp_tools_gtm" (or "olymp-tools-gtm" / "olympGtm" / "Olymp_Tools_GTM"),
     * so nothing can collide with other (future) Olymp Tools.
     */

    /** Option: tool settings (array — see default_settings()). */
    const OPT_SETTINGS = 'olymp_tools_gtm_settings';

    /** Id prefix of the printed script tags. */
    const HANDLE = 'olymp-tools-gtm';

    /** How often the front end compares the visitor's choice (ms). */
    const POLL_INTERVAL = 250;

    /**
     * wp_head priority with a consent source. 0 prints the consent commands
     * and the container before anything else in <head>, including other
     * plugins' Google tags.
     */
    const HEAD_PRIORITY = 0;

    /**
     * wp_head priority without a consent source: after the scripts WordPress
     * prints in <head> (priority 9) and plugin output on the default priority
     * 10, so another plugin's consent default comes before the container.
     */
    const HEAD_PRIORITY_WITHOUT_SOURCE = 20;

    /** Settings value: send no Consent Mode signals. */
    const SOURCE_NONE = 'none';

    /** Consent source for new installations. */
    const DEFAULT_SOURCE = 'complianz';

    /** GTM container ID format, e.g. "GTM-ABC1234". */
    const CONTAINER_ID_PATTERN = '/^GTM-[A-Z0-9]{4,12}$/';

    /** Google Tag Manager endpoints. */
    const GTM_SCRIPT_URL   = 'https://www.googletagmanager.com/gtm.js';
    const GTM_NOSCRIPT_URL = 'https://www.googletagmanager.com/ns.html';

    /** @var Olymp_Tools_GTM_Consent_Source[]|null Keyed by source id. */
    private $sources = null;

    // ── Olymp_Tool contract ───────────────────────────────────────────────────

    public function get_id() {
        return 'google-tag-manager';
    }

    public function get_menu_label() {
        return __( 'Google Tag Manager', 'olymp-tools' );
    }

    public function get_page_title() {
        return __( 'Google Tag Manager & Consent Mode', 'olymp-tools' );
    }

    public function init() {
        $settings = $this->get_settings();
        if ( empty( $settings['enabled'] ) ) {
            return;
        }

        $has_source = null !== $this->get_source( $settings );
        if ( ! $has_source && '' === $settings['container_id'] ) {
            return; // Nothing to print.
        }

        add_action( 'wp_head', array( $this, 'print_head' ), $has_source ? self::HEAD_PRIORITY : self::HEAD_PRIORITY_WITHOUT_SOURCE );

        if ( '' !== $settings['container_id'] ) {
            add_action( 'wp_body_open', array( $this, 'print_noscript' ) );
        }
    }

    public function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $settings = $this->get_settings();
        $sources  = $this->consent_sources();
        $source   = $this->get_source( $settings );
        $status   = $this->get_status( $source );

        include __DIR__ . '/google-tag-manager-page.php';
    }

    /**
     * Persist the tool's settings (shared olymp_tools_save AJAX endpoint).
     * The checkbox is absent from the payload when unchecked.
     */
    public function save() {
        check_ajax_referer( Olymp_Tools::NONCE, 'nonce' );

        $enabled        = isset( $_POST['enabled'] ) && '1' === sanitize_key( wp_unslash( $_POST['enabled'] ) );
        $container_id   = isset( $_POST['container_id'] ) ? sanitize_text_field( wp_unslash( $_POST['container_id'] ) ) : '';
        $container_id   = strtoupper( trim( $container_id ) );
        $consent_source = isset( $_POST['consent_source'] ) ? sanitize_key( wp_unslash( $_POST['consent_source'] ) ) : '';

        if ( '' !== $container_id && ! preg_match( self::CONTAINER_ID_PATTERN, $container_id ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid container ID. Expected format: GTM-XXXXXXX.', 'olymp-tools' ) ) );
        }

        if ( ! $this->is_valid_source_id( $consent_source ) ) {
            wp_send_json_error( array( 'message' => __( 'Unknown consent source.', 'olymp-tools' ) ) );
        }

        update_option(
            self::OPT_SETTINGS,
            array(
                'enabled'        => $enabled,
                'container_id'   => $container_id,
                'consent_source' => $consent_source,
            )
        );

        return array( 'message' => __( 'Google Tag Manager settings saved.', 'olymp-tools' ) );
    }

    // ── Settings ──────────────────────────────────────────────────────────────

    /**
     * @return array
     */
    public static function default_settings() {
        return array(
            'enabled'        => false,
            'container_id'   => '',
            'consent_source' => self::DEFAULT_SOURCE,
        );
    }

    /**
     * Saved settings merged over the defaults. The container ID and the
     * consent source are validated again on read, so only a well-formed ID and
     * a known source can ever reach the page.
     *
     * @return array
     */
    public function get_settings() {
        $saved    = get_option( self::OPT_SETTINGS, array() );
        $settings = wp_parse_args( is_array( $saved ) ? $saved : array(), self::default_settings() );

        $settings['enabled']      = (bool) $settings['enabled'];
        $settings['container_id'] = preg_match( self::CONTAINER_ID_PATTERN, (string) $settings['container_id'] )
            ? (string) $settings['container_id']
            : '';

        if ( ! $this->is_valid_source_id( (string) $settings['consent_source'] ) ) {
            $settings['consent_source'] = self::DEFAULT_SOURCE;
        }

        return $settings;
    }

    // ── Consent sources ──────────────────────────────────────────────────────

    /**
     * All supported consent sources. To add a banner plugin, add its class
     * here (see consent-sources/interface-consent-source.php).
     *
     * @return Olymp_Tools_GTM_Consent_Source[] Keyed by source id.
     */
    public function consent_sources() {
        if ( null === $this->sources ) {
            $this->sources = array();
            foreach ( array( new Olymp_Tools_GTM_Source_Complianz() ) as $source ) {
                $this->sources[ $source->get_id() ] = $source;
            }
        }
        return $this->sources;
    }

    /**
     * @param string $id
     * @return bool Whether $id is "none" or a supported source.
     */
    private function is_valid_source_id( $id ) {
        return self::SOURCE_NONE === $id || isset( $this->consent_sources()[ $id ] );
    }

    /**
     * The selected consent source, or null for "none".
     *
     * @param array $settings Result of get_settings().
     * @return Olymp_Tools_GTM_Consent_Source|null
     */
    private function get_source( $settings ) {
        $sources = $this->consent_sources();
        return isset( $sources[ $settings['consent_source'] ] ) ? $sources[ $settings['consent_source'] ] : null;
    }

    // ── Front end ─────────────────────────────────────────────────────────────

    /**
     * Print the consent bridge (when a consent source is selected) and, when
     * configured, the GTM container in <head> — in this order.
     *
     * Inline on purpose: an enqueued file would be subject to script
     * optimisation (defer, combine, delay) and could end up after the
     * container. data-cfasync / data-pagespeed-no-defer keep Cloudflare Rocket
     * Loader and PageSpeed from moving the scripts.
     */
    public function print_head() {
        $settings = $this->get_settings();
        $source   = $this->get_source( $settings );

        if ( null !== $source ) {
            $config = array(
                'source'       => $source->get_id(),
                'sourceConfig' => $source->get_config(),
                'interval'     => self::POLL_INTERVAL,
            );

            wp_print_inline_script_tag(
                'var olympGtm = ' . wp_json_encode( $config ) . ";\n"
                . '(' . $this->consent_script() . ')(window, document, window.olympGtm, ' . $source->get_reader_script() . ');',
                $this->no_defer_attributes( self::HANDLE . '-consent' )
            );
        }

        $container_id = $settings['container_id'];
        if ( '' === $container_id ) {
            return;
        }

        wp_print_inline_script_tag(
            "window.dataLayer = window.dataLayer || [];\n"
            . "window.dataLayer.push({ 'gtm.start': new Date().getTime(), event: 'gtm.js' });",
            $this->no_defer_attributes( self::HANDLE . '-start' )
        );

        wp_print_script_tag(
            array_merge(
                $this->no_defer_attributes( self::HANDLE . '-container' ),
                array(
                    'src'   => add_query_arg( 'id', rawurlencode( $container_id ), self::GTM_SCRIPT_URL ),
                    'async' => true,
                )
            )
        );
    }

    /**
     * The container's <noscript> fallback right after the opening <body>.
     */
    public function print_noscript() {
        $container_id = $this->get_settings()['container_id'];
        if ( '' === $container_id ) {
            return;
        }

        printf(
            '<noscript><iframe src="%s" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>' . "\n",
            esc_url( add_query_arg( 'id', rawurlencode( $container_id ), self::GTM_NOSCRIPT_URL ) )
        );
    }

    /**
     * @param string $id Script tag id.
     * @return array Attributes that keep script optimisers from moving the tag.
     */
    private function no_defer_attributes( $id ) {
        return array(
            'id'                      => $id,
            'data-cfasync'            => 'false',
            'data-pagespeed-no-defer' => true,
        );
    }

    /**
     * @return string The consent bridge JavaScript function (see consent-script.php).
     */
    private function consent_script() {
        return (string) require __DIR__ . '/consent-script.php';
    }

    // ── Admin status ──────────────────────────────────────────────────────────

    /**
     * Environment checks shown on the tool's admin page.
     *
     * @param Olymp_Tools_GTM_Consent_Source|null $source Selected source.
     * @return array
     */
    private function get_status( $source ) {
        return array(
            'source_active' => null !== $source && $source->is_active(),
            'source_rows'   => null !== $source ? $source->get_status_rows() : array(),
            'notices'       => null !== $source ? $source->get_notices() : array(),
            'setup_steps'   => null !== $source ? $source->get_setup_steps() : array(),
            'gtm4wp_active' => defined( 'GTM4WP_VERSION' ),
            'poll_interval' => self::POLL_INTERVAL,
        );
    }
}
