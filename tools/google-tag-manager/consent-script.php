<?php
/**
 * Olymp Tools — Google Tag Manager: consent bridge (front-end JavaScript)
 *
 * Returns the JavaScript function that Olymp_Tool_Google_Tag_Manager prints
 * INLINE at the very top of <head>, before the GTM container. It lives in a
 * PHP file so the plugin can print it inline without reading files at runtime;
 * it must never be enqueued, deferred or moved behind the container.
 *
 * It is independent of the consent banner plugin. The tool calls it as
 *   (bridge)(window, document, cfg, readChoice)
 * with
 *   cfg.interval      how often the choice is compared (ms)
 *   cfg.sourceConfig  settings of the consent source (passed to readChoice)
 *   readChoice        reader of the selected consent source (see
 *                     Olymp_Tools_GTM_Consent_Source::get_reader_script()),
 *                     returns { statistics, marketing, preferences } booleans
 *
 * 1. Sends the Consent Mode "default": everything denied except the strictly
 *    necessary functionality/security storage.
 * 2. Reads the choice the visitor has already made and, if it differs from the
 *    default, sends an "update" right away. This happens synchronously, before
 *    the container loads, so a returning visitor's known choice applies before
 *    any Google tag runs — no race against the load time of the banner plugin.
 * 3. Keeps comparing the choice and sends the complete state as an "update"
 *    whenever it changes, so accepting, rejecting or withdrawing consent on the
 *    current page takes effect immediately.
 *
 * Category mapping (fixed, as Google defines the consent types):
 *   statistics  → analytics_storage
 *   marketing   → ad_storage, ad_user_data, ad_personalization
 *   preferences → personalization_storage
 *   (functional → functionality_storage, security_storage: always granted)
 *
 * Only an explicit true counts; if the reader fails, everything is denied.
 *
 * @return string
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return <<<'JS'
function (w, d, cfg, readChoice) {
    'use strict';

    if (!cfg || typeof readChoice !== 'function' || w.olympGtmConsentRunning) {
        return;
    }
    w.olympGtmConsentRunning = true;

    var DENIED = 'denied';
    var GRANTED = 'granted';

    w.dataLayer = w.dataLayer || [];

    function gtag() {
        w.dataLayer.push(arguments);
    }

    /** Consent Mode state derived from the visitor's choice. */
    function consentState() {
        var choice;
        try {
            choice = readChoice(w, d, cfg.sourceConfig || {}) || {};
        } catch (e) {
            choice = {};
        }
        var statistics = choice.statistics === true;
        var marketing = choice.marketing === true;
        var preferences = choice.preferences === true;

        return {
            analytics_storage: statistics ? GRANTED : DENIED,
            ad_storage: marketing ? GRANTED : DENIED,
            ad_user_data: marketing ? GRANTED : DENIED,
            ad_personalization: marketing ? GRANTED : DENIED,
            personalization_storage: preferences ? GRANTED : DENIED
        };
    }

    /** Compact fingerprint of a state, used to detect changes. */
    function signature(state) {
        return state.analytics_storage + '|' + state.ad_storage + '|' + state.personalization_storage;
    }

    var defaults = {
        analytics_storage: DENIED,
        ad_storage: DENIED,
        ad_user_data: DENIED,
        ad_personalization: DENIED,
        personalization_storage: DENIED,
        functionality_storage: GRANTED,
        security_storage: GRANTED
    };

    gtag('consent', 'default', defaults);

    var last = signature(defaults);

    function sync() {
        var state = consentState();
        var sig = signature(state);
        if (sig !== last) {
            last = sig;
            gtag('consent', 'update', state);
        }
    }

    // Stored choice of a returning visitor: applied before the container loads.
    sync();

    // Changes on the current page (accept, reject, withdraw).
    w.setInterval(sync, cfg.interval);
}
JS;
