<?php
/**
 * Olymp Portal tool: Traffic
 *
 * Counts the visitors of this site for the Olymp Portal, where the customer sees them on the page
 * "Traffic". The portal's traffic script on every page reports page views, how long a page was visible
 * and how far it was scrolled, and conversions — clicks on phone, email and WhatsApp links, and sent
 * Gravity Forms forms — straight from the visitor's browser to the portal.
 *
 * How it works
 * ------------
 * The script comes from the portal ({portal address}/api/olymp-tools/v1/olymp.js, since 1.3.0; before,
 * the plugin had its own copy): one script for all websites of the agency, kept up to date with the
 * portal, so a fix needs no plugin release. This tool only puts it on the page, with the configuration
 * only WordPress knows (script_config()).
 *
 * No cookies, nothing stored in the visitor's browser, no request to this server: the script sends each
 * message to POST /api/olymp-tools/p. The portal finds the website by the page's domain, derives browser,
 * operating system and approximate location, counts visitors by an identifier that changes daily, and
 * keeps neither IP address nor user agent. So only the portal address of the settings is needed, not the
 * API key, and page caches don't matter.
 *
 * Forms: a confirmation message is recognized on the page by Gravity Forms' markup; for confirmations
 * that open a thank-you page on this site the script gets the list "page → form" (script_config()).
 *
 * Off by default. Visits of logged-in users who can edit posts (editors, administrators …) are not
 * counted unless enabled; customers and subscribers who are logged in are counted.
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Olymp_Tool_Traffic implements Olymp_Tool {

    /*
     * Naming convention: every identifier this tool owns carries the prefix
     * "olymp_tools_traffic" (or "olymp-tools-traffic" / "olympTraffic").
     */

    /** Option: tool settings (see get_settings()). */
    const OPT_SETTINGS = 'olymp_tools_traffic_settings';

    /** Transient: the forms part of the script's configuration, rebuilt when forms change. */
    const CACHE = 'olymp_tools_traffic_forms';

    /** Portal endpoint. A neutral name: ad blockers block paths like /collect or /track. */
    const ENDPOINT = '/api/olymp-tools/p';

    /** The portal's traffic script. /v1/ changes only in ways that keep working on every site. */
    const SCRIPT = '/api/olymp-tools/v1/olymp.js';

    /** Gravity Forms actions after which forms or confirmations may have changed. */
    const FORM_CHANGES = array(
        'gform_after_save_form',
        'gform_post_update_form_meta',
        'gform_post_form_trashed',
        'gform_post_form_restored',
        'gform_post_form_activated',
        'gform_post_form_deactivated',
        'gform_post_form_duplicated',
        'gform_after_delete_form',
        'gform_forms_post_import',
    );

    // ── Olymp_Tool contract ───────────────────────────────────────────────────

    public function get_id() {
        return 'traffic';
    }

    public function get_menu_label() {
        return __( 'Traffic', 'olymp-tools' );
    }

    public function get_page_title() {
        return __( 'Traffic', 'olymp-tools' );
    }

    public function init() {
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_script' ) );
        add_filter( 'sgo_javascript_combine_exclude_ids', array( $this, 'exclude_from_combining' ) );

        foreach ( self::FORM_CHANGES as $action ) {
            add_action( $action, array( $this, 'forget_forms' ) );
        }

        if ( is_admin() ) {
            add_action( 'admin_init', array( $this, 'add_privacy_policy_content' ) );
        }
    }

    public function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $settings     = $this->get_settings();
        $portal_url   = Olymp_Tool_Portal_Settings::get_settings()['url'];
        $settings_url = Olymp_Tool_Portal_Settings::page_url();
        $gf_active    = class_exists( 'GFAPI' );
        $forms        = $this->form_conversions();
        $script_url   = $portal_url . self::SCRIPT;

        include __DIR__ . '/traffic-page.php';
    }

    /**
     * Persist the settings (shared olymp_portal_save AJAX endpoint). Unchecked boxes are not posted.
     */
    public function save() {
        check_ajax_referer( Olymp_Tools::NONCE, 'nonce' );

        update_option(
            self::OPT_SETTINGS,
            array(
                'enabled'       => isset( $_POST['enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['enabled'] ) ),
                'count_editors' => isset( $_POST['count_editors'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['count_editors'] ) ),
            )
        );

        return array( 'message' => __( 'Traffic settings saved.', 'olymp-tools' ) );
    }

    // ── Settings ──────────────────────────────────────────────────────────────

    /**
     * @return array{enabled: bool, count_editors: bool} Whether visitors are counted, and whether
     *         logged-in users who can edit posts are counted too.
     */
    public function get_settings() {
        $saved = get_option( self::OPT_SETTINGS, array() );
        $saved = is_array( $saved ) ? $saved : array();

        return array(
            'enabled'       => ! empty( $saved['enabled'] ),
            'count_editors' => ! empty( $saved['count_editors'] ),
        );
    }

    // ── Front end ─────────────────────────────────────────────────────────────

    /**
     * Put the portal's script on the page (deferred, in the footer) with its configuration, while the tool
     * is on and the portal address is set. Not in previews, the Customizer, or for the site's editors.
     * The version is fixed to that of /v1/: the portal decides how long browsers keep the script.
     */
    public function enqueue_script() {
        $settings   = $this->get_settings();
        $portal_url = Olymp_Tool_Portal_Settings::get_settings()['url'];

        if ( ! $settings['enabled'] || '' === $portal_url || is_preview() || is_customize_preview() ) {
            return;
        }
        if ( ! $settings['count_editors'] && current_user_can( 'edit_posts' ) ) {
            return;
        }

        wp_enqueue_script(
            'olymp-tools-traffic',
            $portal_url . self::SCRIPT,
            array(),
            '1',
            array(
                'in_footer' => true,
                'strategy'  => 'defer',
            )
        );
        wp_add_inline_script( 'olymp-tools-traffic', 'window.olympTraffic = ' . wp_json_encode( $this->script_config( $portal_url ) ) . ';', 'before' );
    }

    /**
     * Keep the script and its configuration out of the file SiteGround Speed Optimizer makes with "Combine
     * JavaScript Files". It copies them in there, where the copy goes stale until the file is made again, and
     * the portal's outside check no longer finds the script on the page. The optimizer's own exclusion list
     * applies only to scripts from this site, so this filter on the elements' IDs: the script and the
     * configuration before it.
     *
     * @param mixed $ids IDs of the script elements not to combine.
     * @return array
     */
    public function exclude_from_combining( $ids ) {
        $ids   = is_array( $ids ) ? $ids : array();
        $ids[] = 'olymp-tools-traffic-js-before';
        $ids[] = 'olymp-tools-traffic-js';
        return $ids;
    }

    /**
     * Configuration of the script (window.olympTraffic): the endpoint, the titles of the active forms
     * (for their confirmation messages) and the thank-you pages on this site with the forms leading there.
     * The forms part is cached until a form changes.
     *
     * @param string $portal_url
     * @return array{endpoint: string, forms: object, pages: object}
     */
    public function script_config( $portal_url ) {
        $cached = get_transient( self::CACHE );

        if ( ! is_array( $cached ) ) {
            $cached = array(
                'forms' => array(),
                'pages' => array(),
            );
            foreach ( $this->form_conversions() as $form ) {
                $cached['forms'][ $form['id'] ] = $form['title'];
                foreach ( $form['pages'] as $path ) {
                    $cached['pages'][ $path ][] = $form['title'];
                }
            }
            $cached['pages'] = array_map(
                function ( $titles ) {
                    return implode( ', ', array_unique( $titles ) );
                },
                $cached['pages']
            );
            set_transient( self::CACHE, $cached, DAY_IN_SECONDS );
        }

        return array(
            'endpoint' => $portal_url . self::ENDPOINT,
            // Objects, also when empty or numbered like a list
            'forms'    => (object) $cached['forms'],
            'pages'    => (object) $cached['pages'],
        );
    }

    /** Drop the cached forms part of the configuration (a form or its confirmations changed). */
    public function forget_forms() {
        delete_transient( self::CACHE );
    }

    /**
     * How each active Gravity Forms form is recognized as sent, from its confirmations: a message on the
     * page, or a thank-you page on this site (its path). Not recognizable: redirects to the home page (no
     * different from any other visit there) and to other sites (no script there).
     *
     * @return array[] Per form: id, title, message (bool), pages (string[] paths), home (bool),
     *                 external (string[] URLs).
     */
    public function form_conversions() {
        if ( ! class_exists( 'GFAPI' ) ) {
            return array();
        }

        $forms = array();
        foreach ( GFAPI::get_forms( true, false ) as $form ) {
            $entry = array(
                'id'       => (int) $form['id'],
                'title'    => (string) $form['title'],
                'message'  => false,
                'pages'    => array(),
                'home'     => false,
                'external' => array(),
            );

            $confirmations = isset( $form['confirmations'] ) && is_array( $form['confirmations'] ) ? $form['confirmations'] : array();
            foreach ( $confirmations as $confirmation ) {
                if ( isset( $confirmation['isActive'] ) && ! $confirmation['isActive'] ) {
                    continue;
                }
                $type = isset( $confirmation['type'] ) ? $confirmation['type'] : 'message';
                if ( 'page' === $type ) {
                    $url = ! empty( $confirmation['pageId'] ) ? (string) get_permalink( (int) $confirmation['pageId'] ) : '';
                } elseif ( 'redirect' === $type ) {
                    $url = isset( $confirmation['url'] ) ? trim( (string) $confirmation['url'] ) : '';
                } else {
                    $entry['message'] = true;
                    continue;
                }

                $path = $this->local_path( $url );
                if ( '/' === $path ) {
                    $entry['home'] = true;
                } elseif ( null !== $path ) {
                    $entry['pages'][] = $path;
                } elseif ( '' !== $url ) {
                    $entry['external'][] = $url;
                }
            }

            $entry['pages'] = array_values( array_unique( $entry['pages'] ) );
            $forms[]        = $entry;
        }

        return $forms;
    }

    /**
     * The path of a URL on this site, as the script compares it (decoded, without trailing slash, "/"
     * for the home page); null for other sites and for addresses built from merge tags. Merge tags in the
     * query string (e.g. "?name={Name:1}") don't matter: the script ignores it.
     *
     * @param string $url
     * @return string|null
     */
    private function local_path( $url ) {
        $parts = '' !== $url ? wp_parse_url( $url ) : false;
        if ( ! is_array( $parts ) ) {
            return null;
        }

        $host = isset( $parts['host'] ) ? $parts['host'] : '';
        $path = isset( $parts['path'] ) ? $parts['path'] : '';
        if ( false !== strpos( $host . $path, '{' ) ) {
            return null;
        }
        if ( '' !== $host ) {
            $site = (string) wp_parse_url( home_url(), PHP_URL_HOST );
            if ( preg_replace( '/^www\./', '', strtolower( $host ) ) !== preg_replace( '/^www\./', '', strtolower( $site ) ) ) {
                return null;
            }
        }

        $path = rawurldecode( $path );
        $path = rtrim( $path, '/' );
        return '' === $path ? '/' : $path;
    }

    // ── Privacy ───────────────────────────────────────────────────────────────

    /**
     * Suggested text for the site's privacy policy (Settings > Privacy), while the tool is on.
     */
    public function add_privacy_policy_content() {
        if ( ! function_exists( 'wp_add_privacy_policy_content' ) || ! $this->get_settings()['enabled'] ) {
            return;
        }

        $content = '<p class="privacy-policy-tutorial">'
            . esc_html__( 'Olymp Tools counts the visitors of this site for the Olymp Portal of the web agency Olymp Agency (Olymp Portal > Traffic). It sets no cookies and stores nothing in the visitor\'s browser.', 'olymp-tools' )
            . '</p><p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'olymp-tools' ) . ' </strong>'
            . esc_html__( 'To see which pages are read and how visitors find us, every page of this website loads a script from the customer portal of our web agency, Olymp Agency, which processes this data on our behalf. The script sends the following to the portal: the address of the page viewed with its parameters (e.g. utm_source) and whether the page was found, the website you came from, the screen width, how long the page was visible and how far you scrolled, and clicks on phone, email and WhatsApp links and sent forms. The parameters of the address are kept for 90 days to find faulty links; values that could identify you, such as email addresses, are removed before they are stored. No cookies are set and nothing is stored on your device. Your IP address and the identification of your browser are only used to determine your approximate location (country, region, city), the type of browser and operating system, and an identifier that changes every day, so that the page views of one day can be counted as one visit; they are not stored, and once the day is over the identifier can no longer be traced back to you.', 'olymp-tools' )
            . '</p>';

        wp_add_privacy_policy_content( 'Olymp Tools (Traffic)', wp_kses_post( $content ) );
    }
}
