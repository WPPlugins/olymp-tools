<?php
/**
 * Olymp Tools — framework
 *
 * A lightweight, pluggable container for standalone side-features. Each
 * feature ("tool") is a class implementing the Olymp_Tool contract and
 * registered with a manager, which exposes them under its own top-level admin
 * menu — one submenu per tool. There are two managers:
 *   - "Olymp Tools": standalone tools anyone can use;
 *   - "Olymp Portal": tools that send data to the Olymp Portal of Olymp Agency
 *     and need its API key. The menu opens with the portal settings.
 *
 * To add a new tool:
 *   1. Create a class implementing Olymp_Tool in its own folder under tools/
 *      (tools/your-tool/your-tool.php, plus page template and assets/ there).
 *   2. require_once it and register it with $olymp_tools (or $olymp_portal)
 *      in olymp_tools_init() at the bottom of this file.
 * It gets its own submenu automatically — nothing else needs to change.
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Contract every Olymp Tools side-feature must implement.
 */
interface Olymp_Tool {

    /** Unique slug fragment, e.g. 'google-reviews' (becomes 'olymp-tools-google-reviews'). */
    public function get_id();

    /** Submenu label shown in the admin menu. */
    public function get_menu_label();

    /** <title> / page heading for the tool's admin screen. */
    public function get_page_title();

    /**
     * Register hooks that must run on EVERY request (front-end + admin), such
     * as add_shortcode(). Called once during plugin bootstrap.
     */
    public function init();

    /** Render the tool's admin page. */
    public function render_page();

    /**
     * Persist settings posted from this tool's form.
     *
     * Called from the shared AJAX endpoint after its nonce and capability check.
     * A tool that reads form fields re-checks the nonce itself
     * (check_ajax_referer( Olymp_Tools::NONCE, 'nonce' )) and reads only its
     * own $_POST keys, sanitizing each one.
     *
     * @return array Response data passed to wp_send_json_success().
     */
    public function save();
}

/**
 * Manager / registry for the Olymp Tools framework.
 */
class Olymp_Tools {

    const MENU_SLUG         = 'olymp-tools';
    const MENU_TITLE        = 'Olymp Tools'; // Brand label — change here to rename the menu.
    const PORTAL_MENU_SLUG  = 'olymp-portal';
    const PORTAL_MENU_TITLE = 'Olymp Portal'; // Brand label of the portal tools' menu.
    const CAPABILITY        = 'manage_options';
    const NONCE             = 'olymp_tools_nonce';
    const VERSION           = '1.0.7';        // Asset cache-busting version for the framework.

    /** @var Olymp_Tool[] Keyed by tool id. */
    private $tools = array();

    /** @var string */
    private $menu_slug;

    /** @var string */
    private $menu_title;

    /** @var string */
    private $icon;

    /** @var int */
    private $position;

    /** @var bool */
    private $overview;

    /**
     * @param string $menu_slug  Slug of the top-level menu; tool pages get "{slug}-{tool id}".
     * @param string $menu_title Label of the top-level menu (brand name, not translated).
     * @param string $icon       Dashicon of the top-level menu.
     * @param int    $position   Position in the admin menu.
     * @param bool   $overview   Whether the menu opens with an overview of its tools; otherwise
     *                           it opens with the first registered tool, under the menu's slug.
     */
    public function __construct( $menu_slug = self::MENU_SLUG, $menu_title = self::MENU_TITLE, $icon = 'dashicons-admin-tools', $position = 61, $overview = true ) {
        $this->menu_slug  = $menu_slug;
        $this->menu_title = $menu_title;
        $this->icon       = $icon;
        $this->position   = $position;
        $this->overview   = $overview;
    }

    /**
     * Register a side-feature module.
     *
     * @param Olymp_Tool $tool
     */
    public function register( Olymp_Tool $tool ) {
        $this->tools[ $tool->get_id() ] = $tool;
    }

    /**
     * Wire up hooks. Tool init() runs everywhere (front-end shortcodes); the
     * admin menu is only registered in the dashboard.
     */
    public function init() {
        foreach ( $this->tools as $tool ) {
            $tool->init();
        }

        if ( is_admin() ) {
            add_action( 'admin_menu', array( $this, 'register_menus' ) );
            add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
            add_action( 'wp_ajax_' . $this->save_action(), array( $this, 'ajax_save' ) );
        }
    }

    /**
     * Register the top-level menu plus one submenu per tool.
     */
    public function register_menus() {
        if ( empty( $this->tools ) ) {
            return;
        }

        $tools = $this->tools;

        if ( $this->overview ) {
            $landing_title = __( 'Overview', 'olymp-tools' );
            $landing_label = $landing_title;
            $landing_page  = array( $this, 'render_overview' );
        } else {
            $landing       = array_shift( $tools );
            $landing_title = $landing->get_page_title();
            $landing_label = $landing->get_menu_label();
            $landing_page  = array( $landing, 'render_page' );
        }

        add_menu_page(
            $landing_title,
            $this->menu_title,
            self::CAPABILITY,
            $this->menu_slug,
            $landing_page,
            $this->icon,
            $this->position
        );

        // Relabel the auto-created first submenu (a duplicate of the parent),
        // e.g. from "Olymp Tools" to "Overview".
        add_submenu_page(
            $this->menu_slug,
            $landing_title,
            $landing_label,
            self::CAPABILITY,
            $this->menu_slug,
            $landing_page
        );

        // One submenu per (further) registered tool.
        foreach ( $tools as $tool ) {
            add_submenu_page(
                $this->menu_slug,
                $tool->get_page_title(),
                $tool->get_menu_label(),
                self::CAPABILITY,
                $this->tool_slug( $tool->get_id() ),
                array( $tool, 'render_page' )
            );
        }
    }

    /**
     * Build the admin page slug for a tool id.
     *
     * @param string $id
     * @return string e.g. 'olymp-tools-google-reviews'
     */
    private function tool_slug( $id ) {
        return $this->menu_slug . '-' . $id;
    }

    /**
     * @return string AJAX action of this menu's save endpoint, e.g. 'olymp_tools_save'.
     */
    private function save_action() {
        return str_replace( '-', '_', $this->menu_slug ) . '_save';
    }

    /**
     * Render the landing/overview page listing the available tools.
     */
    public function render_overview() {
        if ( ! current_user_can( self::CAPABILITY ) ) {
            return;
        }
        ?>
        <div class="wrap">
            <h1><?php echo esc_html( $this->menu_title ); ?></h1>
            <p class="description">
                <?php esc_html_e( 'A collection of standalone marketing tools.', 'olymp-tools' ); ?>
            </p>
            <ul class="olymp-tools-overview-list" style="list-style: disc; margin-left: 20px;">
                <?php foreach ( $this->tools as $tool ) : ?>
                    <li>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $this->tool_slug( $tool->get_id() ) ) ); ?>">
                            <?php echo esc_html( $tool->get_menu_label() ); ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php
    }

    /**
     * Enqueue shared admin JS/CSS on this menu's pages (top-level + tool submenus).
     *
     * @param string $hook Current admin page hook suffix.
     */
    public function enqueue_assets( $hook ) {
        if ( strpos( $hook, $this->menu_slug ) === false ) {
            return;
        }

        wp_enqueue_style(
            'olymp-tools',
            plugins_url( 'assets/olymp-tools.css', __FILE__ ),
            array(),
            self::VERSION
        );

        wp_enqueue_script(
            'olymp-tools',
            plugins_url( 'assets/olymp-tools.js', __FILE__ ),
            array( 'jquery' ),
            self::VERSION,
            true
        );

        wp_localize_script( 'olymp-tools', 'olympTools', array(
            'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
            'saveAction' => $this->save_action(),
            'nonce'      => wp_create_nonce( self::NONCE ),
            'saving'     => __( 'Saving...', 'olymp-tools' ),
            'saved'      => __( 'Saved!', 'olymp-tools' ),
            'error'      => __( 'Error saving settings.', 'olymp-tools' ),
            'copied'     => __( 'Copied!', 'olymp-tools' ),
        ) );
    }

    /**
     * AJAX save endpoint of this menu. Routes the POST to the addressed tool's save().
     */
    public function ajax_save() {
        check_ajax_referer( self::NONCE, 'nonce' );

        if ( ! current_user_can( self::CAPABILITY ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized', 'olymp-tools' ) ), 403 );
        }

        $id = isset( $_POST['tool'] ) ? sanitize_key( wp_unslash( $_POST['tool'] ) ) : '';

        if ( ! isset( $this->tools[ $id ] ) ) {
            wp_send_json_error( array( 'message' => __( 'Unknown tool.', 'olymp-tools' ) ) );
        }

        // The tool reads and sanitizes its own fields (behind its own nonce check).
        wp_send_json_success( $this->tools[ $id ]->save() );
    }
}

/**
 * Bootstrap the Olymp Tools framework: load tools, register them, and wire hooks.
 * Called on 'plugins_loaded' from the plugin's main file (olymp-tools.php).
 *
 * To add a tool: require its file and register it here — nothing else changes.
 *
 * @return Olymp_Tools The manager of the standalone tools.
 */
function olymp_tools_init() {
    global $olymp_tools, $olymp_portal;

    require_once __DIR__ . '/tools/google-reviews/google-reviews.php';
    require_once __DIR__ . '/tools/visitor-location/visitor-location.php';
    require_once __DIR__ . '/tools/ai-image-marker/ai-image-marker.php';
    require_once __DIR__ . '/tools/google-tag-manager/google-tag-manager.php';
    require_once __DIR__ . '/tools/portal-settings/portal-settings.php';
    require_once __DIR__ . '/tools/lead-tracking/lead-tracking.php';
    require_once __DIR__ . '/tools/traffic/traffic.php';
    require_once __DIR__ . '/tools/inside-check/inside-check.php';

    $olymp_tools = new Olymp_Tools();
    $olymp_tools->register( new Olymp_Tool_Google_Reviews() );
    $olymp_tools->register( new Olymp_Tool_Visitor_Location() );
    $olymp_tools->register( new Olymp_Tool_AI_Image_Marker() );
    $olymp_tools->register( new Olymp_Tool_Google_Tag_Manager() );
    $olymp_tools->init();

    // Portal tools; the first one (the settings) is the menu's landing page.
    $olymp_portal = new Olymp_Tools( Olymp_Tools::PORTAL_MENU_SLUG, Olymp_Tools::PORTAL_MENU_TITLE, 'dashicons-cloud', 62, false );
    $olymp_portal->register( new Olymp_Tool_Portal_Settings() );
    $olymp_portal->register( new Olymp_Tool_Lead_Tracking() );
    $olymp_portal->register( new Olymp_Tool_Traffic() );
    $olymp_portal->register( new Olymp_Tool_Inside_Check() );
    $olymp_portal->init();

    // Once on the first request of a new version (the option is autoloaded, so the check costs nothing):
    // carry over what the update renamed.
    if ( OLYMP_TOOLS_VERSION !== get_option( 'olymp_tools_version' ) ) {
        Olymp_Tool_Inside_Check::take_over_heartbeat();
        update_option( 'olymp_tools_version', OLYMP_TOOLS_VERSION, true );
    }

    return $olymp_tools;
}
