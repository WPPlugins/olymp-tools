/**
 * Olymp Tools — Traffic (front end)
 *
 * Reports to the Olymp Portal what happens on this page: the page view; how long the page was visible
 * and how far it was scrolled (whenever the visitor leaves it or switches to another tab); and
 * conversions — clicks on phone, email and WhatsApp links, and sent Gravity Forms forms (the form's
 * confirmation message appears on the page, or its thank-you page opens).
 *
 * No cookies and nothing stored in the browser: every message carries only facts of this page (address,
 * referrer, screen); the portal derives the rest. Sent with navigator.sendBeacon, which survives leaving
 * the page and needs no answer.
 *
 * Configured by window.olympTraffic (Olymp_Tool_Traffic::script_config()):
 *   endpoint  address of the portal for the messages
 *   forms     form ID → form title, for confirmation messages
 *   pages     path of a thank-you page → title(s) of the form(s) leading there
 */
(function () {
    'use strict';

    var config = window.olympTraffic;

    // Automated browsers (tests, crawlers) are not counted, nor browsers that can't send in the background
    if (!config || !config.endpoint || !navigator.sendBeacon || navigator.webdriver) {
        return;
    }

    var VERSION = 1; // of the messages; the portal keeps accepting older versions

    // The current page view: its id, visible time so far, since when it is visible, furthest scroll depth
    var pageview, visibleMs, visibleSince, scrollDepth, lastLeave, formsSent;
    var scrollPending = false;

    function send(message) {
        message.version = VERSION;
        message.url = location.href;
        try {
            navigator.sendBeacon(config.endpoint, JSON.stringify(message));
        } catch (e) {
            // The page must never break because of the statistics
        }
    }

    /** A random UUID (crypto.randomUUID exists on https pages only). */
    function uuid() {
        if (window.crypto && crypto.randomUUID) {
            return crypto.randomUUID();
        }
        var bytes = crypto.getRandomValues(new Uint8Array(16));
        var hex = '';
        bytes[6] = (bytes[6] & 15) | 64;  // version 4
        bytes[8] = (bytes[8] & 63) | 128; // variant
        for (var i = 0; i < 16; i++) {
            hex += (bytes[i] + 256).toString(16).slice(1);
        }
        return hex.slice(0, 8) + '-' + hex.slice(8, 12) + '-' + hex.slice(12, 16) + '-' + hex.slice(16, 20) + '-' + hex.slice(20);
    }

    /** A page view or conversion; the screen tells the portal the device class (iPads by their touch points). */
    function hit(kind, id, label, referrer) {
        send({
            kind: kind,
            id: id,
            label: label,
            referrer: referrer,
            screen_width: screen.width,
            touch_points: navigator.maxTouchPoints || 0
        });
    }

    /** Starts a page view: on load, and again when the page comes back from the back/forward cache. */
    function startPageview(referrer) {
        pageview = uuid();
        visibleMs = 0;
        visibleSince = document.visibilityState === 'visible' ? Date.now() : null;
        scrollDepth = 0;
        lastLeave = '';
        formsSent = {};
        hit('pageview', pageview, null, referrer);
    }

    /** Furthest point of the page seen so far, in percent of its height. */
    function measureScroll() {
        var root = document.documentElement;
        var height = Math.max(root.scrollHeight, document.body ? document.body.scrollHeight : 0);
        var seen = (window.pageYOffset || root.scrollTop || 0) + window.innerHeight;
        var depth = height > 0 ? Math.min(100, Math.round(seen / height * 100)) : 100;
        if (depth > scrollDepth) {
            scrollDepth = depth;
        }
    }

    function onScroll() {
        if (!scrollPending) {
            scrollPending = true;
            window.requestAnimationFrame(function () {
                scrollPending = false;
                measureScroll();
            });
        }
    }

    /** Reports visible time and scroll depth so far; the portal keeps the largest values it gets. */
    function reportLeave() {
        if (visibleSince !== null) {
            visibleMs += Date.now() - visibleSince;
            visibleSince = null;
        }
        var state = visibleMs + ':' + scrollDepth;
        if (state !== lastLeave) {
            lastLeave = state;
            send({ kind: 'leave', id: pageview, visible_ms: visibleMs, scroll_depth: scrollDepth });
        }
    }

    function conversion(kind, label) {
        hit(kind, uuid(), label, document.referrer);
    }

    /** Clicks on phone, email and WhatsApp links; the portal reads the number or address from the link. */
    function onClick(event) {
        var link = event.target && event.target.closest ? event.target.closest('a[href]') : null;
        var href = link ? (link.getAttribute('href') || '').trim() : '';
        if (/^tel:/i.test(href)) {
            conversion('phone', href);
        } else if (/^mailto:/i.test(href)) {
            conversion('email', href);
        } else if (/^whatsapp:|^https?:\/\/(wa\.me|api\.whatsapp\.com|web\.whatsapp\.com)\//i.test(href)) {
            conversion('whatsapp', href);
        }
    }

    /**
     * Confirmation messages of Gravity Forms in node (or node itself): with or without AJAX, the form is
     * replaced by #gform_confirmation_wrapper_<form ID>. "Save and continue" uses the same id for its
     * message (class form_saved_message…); that is no conversion.
     */
    function findConfirmations(node) {
        if (!node || node.nodeType !== 1) {
            return;
        }
        var selector = '[id^="gform_confirmation_wrapper_"]';
        var found = node.matches && node.matches(selector) ? [node] : node.querySelectorAll(selector);
        for (var i = 0; i < found.length; i++) {
            var formId = found[i].id.replace('gform_confirmation_wrapper_', '');
            if (!/form_saved_message/.test(found[i].getAttribute('class') || '') && !formsSent[formId]) {
                formsSent[formId] = true;
                conversion('form', (config.forms && config.forms[formId]) || 'Form ' + formId);
            }
        }
    }

    /** Path as the plugin lists the thank-you pages: decoded, without trailing slash. */
    function normalPath(path) {
        try {
            path = decodeURIComponent(path);
        } catch (e) {
            // keep it as it is
        }
        return path.replace(/\/+$/, '') || '/';
    }

    /** A thank-you page counts only when reached from this site, not e.g. from a search engine. */
    function checkThankYouPage() {
        var label = config.pages && config.pages[normalPath(location.pathname)];
        var fromHere = false;
        try {
            fromHere = new URL(document.referrer).host === location.host;
        } catch (e) {
            // no or no valid referrer
        }
        if (label && fromHere) {
            conversion('form', label);
        }
    }

    function start() {
        startPageview(document.referrer);
        checkThankYouPage();
        findConfirmations(document.body);

        if (window.MutationObserver) {
            new MutationObserver(function (mutations) {
                for (var i = 0; i < mutations.length; i++) {
                    for (var j = 0; j < mutations[i].addedNodes.length; j++) {
                        findConfirmations(mutations[i].addedNodes[j]);
                    }
                }
            }).observe(document.documentElement, { childList: true, subtree: true });
        }

        // Measured once everything is loaded: before, missing images make the page look shorter
        if (document.readyState === 'complete') {
            measureScroll();
        } else {
            window.addEventListener('load', measureScroll);
        }
        window.addEventListener('scroll', onScroll, { passive: true });
        document.addEventListener('click', onClick, true);
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'hidden') {
                reportLeave();
            } else if (visibleSince === null) {
                visibleSince = Date.now();
            }
        });
        window.addEventListener('pagehide', reportLeave);
        // Back to this page from the back/forward cache: a new page view, but not from the original referrer
        window.addEventListener('pageshow', function (event) {
            if (event.persisted) {
                startPageview('');
                measureScroll();
            }
        });
    }

    // A page the browser prepares in advance (prerendering) counts only once it is shown
    if (document.prerendering) {
        document.addEventListener('prerenderingchange', start, { once: true });
    } else {
        start();
    }
})();
