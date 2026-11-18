/**
 * Heartbeat — "Send now" button
 *
 * Sends a report through the tool's AJAX action and shows the portal's answer, then reloads so the
 * status table shows the report. Relies on the shared `olympTools` object (ajaxUrl, nonce) and on
 * `olympHeartbeat` (action, strings).
 */
(function ($) {
    'use strict';

    $(function () {
        $('#olymp-heartbeat-send-button').on('click', function () {
            var $btn    = $(this);
            var $status = $('#olymp-heartbeat-send-status');

            $btn.prop('disabled', true);
            $status.removeClass('is-success is-error').text(olympHeartbeat.sending);

            $.post(olympTools.ajaxUrl, {
                action: olympHeartbeat.action,
                nonce:  olympTools.nonce
            })
                .done(function (resp) {
                    var message = (resp && resp.data && resp.data.message) || olympHeartbeat.failed;
                    $status.addClass(resp && resp.success ? 'is-success' : 'is-error').text(message);
                    setTimeout(function () { window.location.reload(); }, 2500);
                })
                .fail(function () {
                    $status.addClass('is-error').text(olympHeartbeat.failed);
                })
                .always(function () {
                    $btn.prop('disabled', false);
                });
        });
    });
})(jQuery);
