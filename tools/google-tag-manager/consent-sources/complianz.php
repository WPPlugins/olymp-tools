<?php
/**
 * Olymp Tools — Google Tag Manager: consent source "Complianz"
 *
 * Reads the visitor's choice from the Complianz category cookies
 * (cmplz_statistics, cmplz_marketing, cmplz_preferences = "allow"/"deny", plus
 * cmplz_policy_id). They are the only interface this relies on and the most
 * stable part of Complianz, since renaming them would invalidate every stored
 * consent. Reading them client-side keeps the tool correct behind full-page
 * caching and independent of when complianz.js loads (end of <body>).
 *
 * Verified against Complianz 7.5.5 (cookiebanner/js/complianz.js,
 * cookiebanner/class-banner-loader.php).
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Olymp_Tools_GTM_Source_Complianz implements Olymp_Tools_GTM_Consent_Source {

    /** Fallback Complianz cookie prefix (single sites). */
    const DEFAULT_COOKIE_PREFIX = 'cmplz_';

    public function get_id() {
        return 'complianz';
    }

    public function get_label() {
        return 'Complianz';
    }

    public function is_active() {
        return class_exists( 'COMPLIANZ' );
    }

    public function get_config() {
        return array(
            'cookiePrefix' => $this->cookie_prefix(),
            'policyId'     => $this->policy_id(),
        );
    }

    /**
     * Consent given for an older cookie policy is discarded by Complianz
     * itself, so it is not honoured here either.
     */
    public function get_reader_script() {
        return <<<'JS'
(function () {
    'use strict';

    /** Value of a Complianz cookie ("allow", "deny", …) or '' when absent. */
    function readCookie(d, prefix, name) {
        var parts = ('; ' + d.cookie).split('; ' + prefix + name + '=');
        if (parts.length < 2) {
            return '';
        }
        var value = parts.pop().split(';')[0];
        try {
            return decodeURIComponent(value);
        } catch (e) {
            return value;
        }
    }

    return function (w, d, cfg) {
        var prefix = cfg.cookiePrefix || 'cmplz_';
        var policyOk = !cfg.policyId || readCookie(d, prefix, 'policy_id') === cfg.policyId;

        return {
            statistics: policyOk && readCookie(d, prefix, 'statistics') === 'allow',
            marketing: policyOk && readCookie(d, prefix, 'marketing') === 'allow',
            preferences: policyOk && readCookie(d, prefix, 'preferences') === 'allow'
        };
    };
})()
JS;
    }

    public function get_status_rows() {
        if ( ! $this->is_active() ) {
            return array(
                array(
                    'label' => __( 'Complianz', 'olymp-tools' ),
                    'value' => __( 'Not active', 'olymp-tools' ),
                ),
            );
        }

        $policy_id = $this->policy_id();

        return array(
            array(
                'label' => __( 'Complianz', 'olymp-tools' ),
                'value' => sprintf(
                    /* translators: 1: cookie prefix, 2: cookie policy id */
                    __( 'Active — cookie prefix "%1$s", cookie policy id %2$s', 'olymp-tools' ),
                    $this->cookie_prefix(),
                    '' !== $policy_id ? $policy_id : __( '(unknown, not checked)', 'olymp-tools' )
                ),
            ),
            array(
                'label' => __( 'Complianz Consent Mode', 'olymp-tools' ),
                'value' => $this->own_consent_mode()
                    ? __( 'On — must be switched off', 'olymp-tools' )
                    : __( 'Off (correct)', 'olymp-tools' ),
            ),
        );
    }

    public function get_notices() {
        $notices = array();

        if ( ! $this->is_active() ) {
            $notices[] = array(
                'type'    => 'warning',
                'message' => __( 'Complianz is not active. The consent default (denied) is still sent while this tool is enabled, but without Complianz visitors cannot give consent, so Google tags only send cookieless pings.', 'olymp-tools' ),
            );
        }

        if ( $this->own_consent_mode() ) {
            $notices[] = array(
                'type'    => 'error',
                'message' => __( 'Complianz\' own Google Consent Mode is enabled. It sends a second consent default and its own updates. Switch it off in Complianz (Wizard → Consent → Statistics: answer "Yes, but not with one of the above services").', 'olymp-tools' ),
            );
        }

        return $notices;
    }

    public function get_setup_steps() {
        return array(
            __( 'Complianz: Wizard → Consent → Statistics → "Yes, but not with one of the above services". Complianz then only shows the banner and neither adds GTM nor its own Consent Mode.', 'olymp-tools' ),
            __( 'Complianz → Integrations → Script Center: remove entries that send gtag(\'consent\', \'update\', …) — this tool replaces them.', 'olymp-tools' ),
            __( 'After changing the cookie policy in Complianz, clear the page cache: the active policy id is part of the page.', 'olymp-tools' ),
        );
    }

    // ── Complianz internals ──────────────────────────────────────────────────

    /**
     * Complianz' banner loader, which knows the cookie prefix and the active
     * cookie policy id — or null when unavailable.
     *
     * @return object|null
     */
    private function banner_loader() {
        if ( ! $this->is_active() || ! isset( COMPLIANZ::$banner_loader ) || ! is_object( COMPLIANZ::$banner_loader ) ) {
            return null;
        }
        return COMPLIANZ::$banner_loader;
    }

    /**
     * Cookie prefix Complianz uses ("cmplz_", or "cmplz_rt_" on a multisite
     * main site that does not set cookies on the root). Restricted to
     * characters that are safe inside a cookie name and a JS string.
     *
     * @return string
     */
    private function cookie_prefix() {
        $prefix = self::DEFAULT_COOKIE_PREFIX;

        $loader = $this->banner_loader();
        if ( $loader && method_exists( $loader, 'get_cookie_prefix' ) ) {
            $prefix = (string) $loader->get_cookie_prefix();
        }

        $prefix = preg_replace( '/[^A-Za-z0-9_]/', '', $prefix );
        return '' !== $prefix ? $prefix : self::DEFAULT_COOKIE_PREFIX;
    }

    /**
     * Id of the active Complianz cookie policy, '' when unknown (then the
     * front end skips the policy check).
     *
     * Note: this id is printed into the page, so after changing the cookie
     * policy in Complianz the page cache must be cleared.
     *
     * @return string
     */
    private function policy_id() {
        $loader = $this->banner_loader();
        if ( ! $loader || ! method_exists( $loader, 'get_active_policy_id' ) ) {
            return '';
        }
        return preg_replace( '/[^0-9]/', '', (string) $loader->get_active_policy_id() );
    }

    /**
     * Whether Complianz' own Google Consent Mode is switched on.
     *
     * @return bool
     */
    private function own_consent_mode() {
        return function_exists( 'cmplz_consent_mode' ) && cmplz_consent_mode();
    }
}
