<?php
/**
 * Olymp Tools — Google Tag Manager: consent source contract
 *
 * A consent source connects the tool to one consent banner plugin (Complianz,
 * …). It tells the shared consent bridge (consent-script.php) how to read the
 * visitor's choice in the browser and tells the admin page what to check.
 *
 * To support another banner plugin:
 *   1. Add a class implementing this interface in this folder.
 *   2. require_once it and add it in Olymp_Tool_Google_Tag_Manager::consent_sources().
 * The id is stored in the settings, so it must never change once released.
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

interface Olymp_Tools_GTM_Consent_Source {

    /** Stored in the settings, e.g. 'complianz' (sanitize_key format). */
    public function get_id();

    /** Name of the banner plugin, shown in the source select. */
    public function get_label();

    /** Whether the banner plugin is active on this site. */
    public function is_active();

    /**
     * Settings the reader script needs (printed as JSON, passed to it as cfg).
     * Only scalar values that are safe to expose in the page source.
     *
     * @return array
     */
    public function get_config();

    /**
     * JavaScript function expression `function (w, d, cfg) { … }` that returns
     * the visitor's current choice as
     *   { statistics: bool, marketing: bool, preferences: bool }.
     * Only an explicit consent may yield true. It runs synchronously at the top
     * of <head> and then every few hundred milliseconds, so it must be cheap and
     * must not rely on the banner plugin's own scripts having loaded.
     *
     * @return string
     */
    public function get_reader_script();

    /**
     * Rows for the status table on the admin page.
     *
     * @return array[] Each array( 'label' => string, 'value' => string ).
     */
    public function get_status_rows();

    /**
     * Problems to show on the admin page.
     *
     * @return array[] Each array( 'type' => 'error'|'warning', 'message' => string ).
     */
    public function get_notices();

    /**
     * Source-specific steps for the setup checklist on the admin page.
     *
     * @return string[]
     */
    public function get_setup_steps();
}
