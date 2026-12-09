<?php
/**
 * Olymp Portal tool: Inside check
 *
 * Reports the state of this WordPress installation to the Olymp Portal, where Olymp Agency sees it under
 * "Websites" in the column "Innenprüfung": versions of WordPress, PHP and the database, available updates,
 * plugins and themes with their versions, settings that matter (search engine visibility, debug output,
 * permalinks), whether WP-Cron runs, and the state of the other portal tools. Its counterpart is the
 * portal's outside check ("Außenprüfung"), which requests the website from outside like a visitor.
 *
 * Up to version 1.3.0 this tool was called "Heartbeat"; take_over_heartbeat() carries its settings over.
 *
 * How it works
 * ------------
 * One report goes to POST /api/olymp-tools/inside-check with the API key of the portal settings: every hour
 * (WP-Cron), a minute after a change (updates, plugins activated or deactivated, another theme, search
 * engine visibility, portal settings), when switched on and on "Send now". Each report replaces the
 * previous one in the portal; the portal identifies the installation by the customer of the key and this
 * site's address (home URL). It answers whether the address is registered as one of the customer's
 * websites, which the tool's page shows.
 *
 * The report holds facts only; the portal decides what counts as a problem, so new checks need no plugin
 * update. No personal data: of the users only the number of administrators is sent.
 *
 * Off by default. Switched off, nothing at all is sent any more.
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Olymp_Tool_Inside_Check implements Olymp_Tool {

    /*
     * Naming convention: every identifier this tool owns carries the prefix
     * "olymp_tools_inside_check" (or "olymp-tools-inside-check" / "olympInsideCheck").
     */

    /** Option: tool settings (see get_settings()). */
    const OPT_SETTINGS = 'olymp_tools_inside_check_settings';

    /** Option: result of the last report (see send()). */
    const OPT_LAST_REPORT = 'olymp_tools_inside_check_last_report';

    /** WP-Cron hook of the hourly report. Also cleared on plugin deactivation (olymp-tools.php). */
    const CRON_HOOK = 'olymp_tools_inside_check';

    /** WP-Cron hook of the report a minute after a change (several changes in a row send one report). */
    const SOON_HOOK = 'olymp_tools_inside_check_soon';

    /** AJAX action of the "Send now" button. */
    const AJAX_SEND = 'olymp_tools_inside_check_send_now';

    /** Portal endpoint. */
    const ENDPOINT = '/api/olymp-tools/inside-check';

    /** Options and WP-Cron hooks of the tool up to version 1.3.0, when it was called "Heartbeat". */
    const HEARTBEAT_OPTIONS   = array(
        'olymp_tools_heartbeat_settings'    => self::OPT_SETTINGS,
        'olymp_tools_heartbeat_last_report' => self::OPT_LAST_REPORT,
    );
    const HEARTBEAT_CRON_HOOK = 'olymp_tools_heartbeat';
    const HEARTBEAT_SOON_HOOK = 'olymp_tools_heartbeat_soon';

    /** Format of the report; the portal reads older formats too. */
    const REPORT_VERSION = 1;

    const ASSET_VERSION = '1.0.0';

    /** Actions after which the state changed: report it a minute later. */
    const CHANGES = array(
        'upgrader_process_complete',
        '_core_updated_successfully',
        'activated_plugin',
        'deactivated_plugin',
        'deleted_plugin',
        'switch_theme',
        'update_option_blog_public',
        'update_option_permalink_structure',
    );

    // ── Olymp_Tool contract ───────────────────────────────────────────────────

    public function get_id() {
        return 'inside-check';
    }

    public function get_menu_label() {
        return __( 'Inside check', 'olymp-tools' );
    }

    public function get_page_title() {
        return __( 'Inside check', 'olymp-tools' );
    }

    public function init() {
        add_action( self::CRON_HOOK, array( $this, 'run_scheduled' ) );
        add_action( self::SOON_HOOK, array( $this, 'run_soon' ) );

        foreach ( self::CHANGES as $action ) {
            add_action( $action, array( $this, 'report_soon' ) );
        }
        add_action( 'add_option_' . Olymp_Tool_Portal_Settings::OPT_SETTINGS, array( $this, 'report_soon' ) );
        add_action( 'update_option_' . Olymp_Tool_Portal_Settings::OPT_SETTINGS, array( $this, 'report_soon' ) );

        if ( is_admin() ) {
            add_action( 'admin_init', array( $this, 'update_schedule' ) );
            add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
            add_action( 'wp_ajax_' . self::AJAX_SEND, array( $this, 'ajax_send_now' ) );
        }
    }

    public function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $settings     = $this->get_settings();
        $connected    = null !== Olymp_Tool_Portal_Settings::get_connection();
        $settings_url = Olymp_Tool_Portal_Settings::page_url();
        $last_report  = $this->get_last_report();
        $last_result  = null !== $last_report ? $this->describe_result( $last_report ) : '';
        $next_report  = wp_next_scheduled( self::CRON_HOOK );
        $home_url     = home_url();

        include __DIR__ . '/inside-check-page.php';
    }

    /**
     * Persist the switch (shared olymp_portal_save AJAX endpoint), start or stop the hourly report, and
     * send the first report right away when switched on, so the page shows whether the portal got it.
     */
    public function save() {
        check_ajax_referer( Olymp_Tools::NONCE, 'nonce' );

        $was_enabled = $this->get_settings()['enabled'];
        $enabled     = isset( $_POST['enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['enabled'] ) );

        update_option( self::OPT_SETTINGS, array( 'enabled' => $enabled ) );
        $this->update_schedule();

        if ( ! $enabled ) {
            return array( 'message' => __( 'Inside check switched off. Nothing is sent any more.', 'olymp-tools' ) );
        }
        if ( $was_enabled || null === Olymp_Tool_Portal_Settings::get_connection() ) {
            return array( 'message' => __( 'Inside check settings saved.', 'olymp-tools' ) );
        }

        return array( 'message' => $this->describe_result( $this->send( 'enabled' ) ) );
    }

    // ── Settings and schedule ─────────────────────────────────────────────────

    /**
     * @return array{enabled: bool} Whether the state is reported.
     */
    public function get_settings() {
        $saved = get_option( self::OPT_SETTINGS, array() );
        return array( 'enabled' => is_array( $saved ) && ! empty( $saved['enabled'] ) );
    }

    /**
     * @return array|null Result of the last report (see send()), null before the first one.
     */
    public function get_last_report() {
        $report = get_option( self::OPT_LAST_REPORT, null );
        return is_array( $report ) ? $report : null;
    }

    /** Whether reports go out: switched on and the portal connection set up. */
    private function is_active() {
        return $this->get_settings()['enabled'] && null !== Olymp_Tool_Portal_Settings::get_connection();
    }

    /**
     * The hourly report runs while the tool is active. Called on admin_init too, so a lost event (e.g.
     * after moving the site) comes back; switched off, a pending report is dropped as well.
     */
    public function update_schedule() {
        $wanted = $this->is_active();
        $next   = wp_next_scheduled( self::CRON_HOOK );

        if ( $wanted && ! $next ) {
            wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::CRON_HOOK );
        } elseif ( ! $wanted ) {
            if ( $next ) {
                wp_clear_scheduled_hook( self::CRON_HOOK );
            }
            if ( wp_next_scheduled( self::SOON_HOOK ) ) {
                wp_clear_scheduled_hook( self::SOON_HOOK );
            }
        }
    }

    /**
     * Once after the update from 1.3.0 or older, when this tool was called "Heartbeat": its settings and last
     * report move to the new option names, its hourly report to the new hook at the same time, and a report
     * goes out a minute later so the portal soon sees the new version. Runs on the first request after the
     * update (olymp_tools_init()), not on admin_init: sites update automatically, often without anyone
     * opening the admin. Running it again changes nothing.
     */
    public static function take_over_heartbeat() {
        foreach ( self::HEARTBEAT_OPTIONS as $old => $new ) {
            $value = get_option( $old, null );
            if ( null === $value ) {
                continue;
            }
            if ( null === get_option( $new, null ) ) {
                update_option( $new, $value, self::OPT_LAST_REPORT === $new ? false : null );
            }
            delete_option( $old );
        }

        $next = wp_next_scheduled( self::HEARTBEAT_CRON_HOOK );
        wp_clear_scheduled_hook( self::HEARTBEAT_CRON_HOOK );
        wp_clear_scheduled_hook( self::HEARTBEAT_SOON_HOOK );
        if ( $next && ! wp_next_scheduled( self::CRON_HOOK ) ) {
            wp_schedule_event( $next, 'hourly', self::CRON_HOOK );
        }
        if ( $next && ! wp_next_scheduled( self::SOON_HOOK ) ) {
            wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::SOON_HOOK );
        }
    }

    /**
     * After a change: report a minute later, once for several changes in a row (e.g. a bulk update). Not
     * when this plugin itself is being deactivated or deleted – then nothing is sent any more.
     *
     * @param mixed $subject First argument of the action (for plugins the plugin file).
     */
    public function report_soon( $subject = null ) {
        if ( OLYMP_TOOLS_PLUGIN_BASENAME === $subject ) {
            return;
        }
        if ( $this->is_active() && ! wp_next_scheduled( self::SOON_HOOK ) ) {
            wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::SOON_HOOK );
        }
    }

    // ── Sending ───────────────────────────────────────────────────────────────

    /** WP-Cron: the hourly report. */
    public function run_scheduled() {
        if ( $this->is_active() ) {
            $this->send( 'scheduled' );
        }
    }

    /** WP-Cron: the report after a change. */
    public function run_soon() {
        if ( $this->is_active() ) {
            $this->send( 'change' );
        }
    }

    /** AJAX "Send now": report and show the portal's answer. */
    public function ajax_send_now() {
        check_ajax_referer( Olymp_Tools::NONCE, 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized', 'olymp-tools' ) ), 403 );
        }
        if ( ! $this->is_active() ) {
            wp_send_json_error( array( 'message' => __( 'Switch the inside check on and set up the portal connection first.', 'olymp-tools' ) ) );
        }

        $result = $this->send( 'manual' );
        if ( null !== $result['error'] ) {
            wp_send_json_error( array( 'message' => $this->describe_result( $result ) ) );
        }
        wp_send_json_success( array( 'message' => $this->describe_result( $result ) ) );
    }

    /**
     * Send the report and keep the result as the last report.
     *
     * @param string $trigger 'scheduled', 'change', 'enabled' or 'manual'.
     * @return array{time: int, trigger: string, error: string|null, website_registered: bool|null}
     */
    public function send( $trigger ) {
        $response = Olymp_Tools_Portal_Client::post(
            self::ENDPOINT,
            array(
                'version'  => self::REPORT_VERSION,
                'home_url' => home_url(),
                'report'   => $this->collect( $trigger ),
            ),
            15
        );

        $result = array(
            'time'               => time(),
            'trigger'            => $trigger,
            'error'              => is_wp_error( $response ) ? $response->get_error_message() : null,
            'website_registered' => is_array( $response ) && isset( $response['website_registered'] ) ? (bool) $response['website_registered'] : null,
        );
        update_option( self::OPT_LAST_REPORT, $result, false );

        return $result;
    }

    /**
     * The facts about this installation (format REPORT_VERSION). Dates in ISO 8601 (UTC).
     *
     * @param string $trigger What made this report go out.
     * @return array
     */
    public function collect( $trigger ) {
        global $wpdb;

        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $users = count_users();

        return array(
            'trigger'     => $trigger,
            'olymp_tools' => array(
                'version'       => OLYMP_TOOLS_VERSION,
                'lead_tracking' => $this->lead_tracking_state(),
                'traffic'       => $this->traffic_state(),
            ),
            'wordpress'   => array(
                'version'             => get_bloginfo( 'version' ),
                'update'              => $this->core_update(),
                'updates_checked_at'  => $this->updates_checked_at(),
                'site_url'            => site_url(),
                'multisite'           => is_multisite(),
                'locale'              => get_locale(),
                'timezone'            => wp_timezone_string(),
                'blog_public'         => '0' !== (string) get_option( 'blog_public' ),
                'permalink_structure' => (string) get_option( 'permalink_structure' ),
                'wp_debug'            => defined( 'WP_DEBUG' ) && WP_DEBUG,
                'wp_debug_display'    => defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY,
                'wp_debug_log'        => defined( 'WP_DEBUG_LOG' ) ? WP_DEBUG_LOG : false,
                'disallow_file_edit'  => defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT,
                'disable_wp_cron'     => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
                'cron'                => $this->cron_state(),
                'administrators'      => isset( $users['avail_roles']['administrator'] ) ? (int) $users['avail_roles']['administrator'] : 0,
            ),
            'server'      => array(
                'php'             => PHP_VERSION,
                'database'        => (string) $wpdb->db_server_info(),
                'software'        => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : null,
                'memory_limit'    => (string) ini_get( 'memory_limit' ),
                'wp_memory_limit' => defined( 'WP_MEMORY_LIMIT' ) ? WP_MEMORY_LIMIT : null,
            ),
            'plugins'     => $this->plugins(),
            'mu_plugins'  => $this->mu_plugins(),
            'dropins'     => array_keys( get_dropins() ),
            'themes'      => $this->themes(),
        );
    }

    /** @return string|null The newest WordPress version offered as an update, null if none (or not checked yet). */
    private function core_update() {
        $updates = get_site_transient( 'update_core' );
        if ( ! is_object( $updates ) || empty( $updates->updates ) ) {
            return null;
        }
        foreach ( $updates->updates as $update ) {
            if ( isset( $update->response, $update->current ) && 'upgrade' === $update->response ) {
                return (string) $update->current;
            }
        }
        return null;
    }

    /** @return string|null When WordPress last checked for core updates, null if never. */
    private function updates_checked_at() {
        $updates = get_site_transient( 'update_core' );
        return is_object( $updates ) && ! empty( $updates->last_checked ) ? gmdate( 'c', (int) $updates->last_checked ) : null;
    }

    /**
     * WP-Cron's queue: when its oldest event was due and how many events are due now. An event overdue for
     * long means WP-Cron doesn't run (and with it the hourly Lead Tracking sync). Times without events, which
     * WordPress sometimes leaves in the queue, are skipped.
     *
     * @param array|null $crons The queue as _get_cron_array() returns it; null = this site's.
     * @return array{oldest_at: string|null, due: int}
     */
    public function cron_state( $crons = null ) {
        $crons  = null !== $crons ? $crons : _get_cron_array();
        $oldest = null;
        $due    = 0;
        foreach ( is_array( $crons ) ? $crons : array() as $time => $hooks ) {
            $events = 0;
            foreach ( (array) $hooks as $instances ) {
                $events += count( (array) $instances );
            }
            if ( 0 === $events ) {
                continue;
            }
            $oldest = null === $oldest ? (int) $time : min( $oldest, (int) $time );
            $due   += (int) $time <= time() ? $events : 0;
        }
        return array(
            'oldest_at' => null !== $oldest ? gmdate( 'c', $oldest ) : null,
            'due'       => $due,
        );
    }

    /**
     * @return array[] Every installed plugin: file, name, version, active, network_active, update (new
     *                 version or null), auto_update.
     */
    private function plugins() {
        $updates     = get_site_transient( 'update_plugins' );
        $responses   = is_object( $updates ) && isset( $updates->response ) && is_array( $updates->response ) ? $updates->response : array();
        $auto_update = $this->auto_updates( 'plugin' );

        $plugins = array();
        foreach ( get_plugins() as $file => $data ) {
            $plugins[] = array(
                'file'           => $file,
                'name'           => wp_strip_all_tags( $data['Name'] ),
                'version'        => (string) $data['Version'],
                'active'         => is_plugin_active( $file ),
                'network_active' => is_multisite() && is_plugin_active_for_network( $file ),
                'update'         => isset( $responses[ $file ]->new_version ) ? (string) $responses[ $file ]->new_version : null,
                'auto_update'    => in_array( $file, $auto_update, true ),
            );
        }
        return $plugins;
    }

    /** @return array[] Must-use plugins (always active): file, name, version. */
    private function mu_plugins() {
        $plugins = array();
        foreach ( get_mu_plugins() as $file => $data ) {
            $plugins[] = array(
                'file'    => $file,
                'name'    => wp_strip_all_tags( $data['Name'] ),
                'version' => (string) $data['Version'],
            );
        }
        return $plugins;
    }

    /**
     * @return array[] Every installed theme: stylesheet (folder), name, version, parent (folder of the
     *                 parent theme or null), active (the theme in use or its parent), update, auto_update.
     */
    private function themes() {
        $updates     = get_site_transient( 'update_themes' );
        $responses   = is_object( $updates ) && isset( $updates->response ) && is_array( $updates->response ) ? $updates->response : array();
        $auto_update = $this->auto_updates( 'theme' );

        $themes = array();
        foreach ( wp_get_themes() as $stylesheet => $theme ) {
            $parent   = $theme->get_template();
            $themes[] = array(
                'stylesheet'  => (string) $stylesheet,
                'name'        => wp_strip_all_tags( (string) $theme->get( 'Name' ) ),
                'version'     => (string) $theme->get( 'Version' ),
                'parent'      => $parent !== $stylesheet ? $parent : null,
                'active'      => get_stylesheet() === $stylesheet || get_template() === $stylesheet,
                'update'      => isset( $responses[ $stylesheet ]['new_version'] ) ? (string) $responses[ $stylesheet ]['new_version'] : null,
                'auto_update' => in_array( $stylesheet, $auto_update, true ),
            );
        }
        return $themes;
    }

    /**
     * Which plugins or themes the site updates automatically, as set on the Plugins and Themes screens.
     * Only reads that setting; nothing about updates is changed.
     *
     * @param string $type 'plugin' or 'theme'.
     * @return string[] Plugin files or theme folders.
     */
    private function auto_updates( $type ) {
        return (array) get_site_option( "auto_update_{$type}s", array() );
    }

    /** @return array The Lead Tracking tool: forms selected, last sync and its result. */
    private function lead_tracking_state() {
        $settings = get_option( Olymp_Tool_Lead_Tracking::OPT_SETTINGS, array() );
        $forms    = is_array( $settings ) && isset( $settings['forms'] ) && is_array( $settings['forms'] ) ? $settings['forms'] : array();
        $run      = get_option( Olymp_Tool_Lead_Tracking::OPT_LAST_RUN, null );
        $next     = wp_next_scheduled( Olymp_Tool_Lead_Tracking::CRON_HOOK );

        return array(
            'forms'     => count( $forms ),
            'last_sync' => is_array( $run ) ? array(
                'at'       => gmdate( 'c', (int) $run['time'] ),
                'trigger'  => (string) $run['trigger'],
                'created'  => (int) $run['created'],
                'existing' => (int) $run['existing'],
                'rejected' => (int) $run['rejected_count'],
                'error'    => isset( $run['error'] ) ? (string) $run['error'] : null,
            ) : null,
            'next_sync' => $next ? gmdate( 'c', (int) $next ) : null,
        );
    }

    /** @return array The Traffic tool: whether it counts, and editors too. */
    private function traffic_state() {
        $settings = get_option( Olymp_Tool_Traffic::OPT_SETTINGS, array() );
        return array(
            'enabled'       => is_array( $settings ) && ! empty( $settings['enabled'] ),
            'count_editors' => is_array( $settings ) && ! empty( $settings['count_editors'] ),
        );
    }

    // ── Admin page ────────────────────────────────────────────────────────────

    /**
     * One line about a report for the admin: the portal's answer or the error.
     *
     * @param array $result See send().
     * @return string
     */
    public function describe_result( $result ) {
        if ( null !== $result['error'] ) {
            /* translators: %s: error message */
            return sprintf( __( 'Not sent: %s', 'olymp-tools' ), $result['error'] );
        }
        if ( true === $result['website_registered'] ) {
            return __( 'Received by the Olymp Portal. This address is registered as one of the customer\'s websites.', 'olymp-tools' );
        }
        return __( 'Received by the Olymp Portal, but this address is not registered as one of the customer\'s websites there. Ask Olymp Agency to add it; until then, the Traffic tool counts nothing for it.', 'olymp-tools' );
    }

    public function enqueue_admin_assets( $hook ) {
        if ( false === strpos( (string) $hook, Olymp_Tools::PORTAL_MENU_SLUG . '-' . $this->get_id() ) ) {
            return;
        }

        wp_enqueue_script(
            'olymp-tools-inside-check',
            plugins_url( 'assets/inside-check.js', __FILE__ ),
            array( 'jquery', 'olymp-tools' ),
            self::ASSET_VERSION,
            true
        );

        wp_localize_script( 'olymp-tools-inside-check', 'olympInsideCheck', array(
            'action'  => self::AJAX_SEND,
            'sending' => __( 'Sending…', 'olymp-tools' ),
            'failed'  => __( 'Sending failed.', 'olymp-tools' ),
        ) );
    }
}
