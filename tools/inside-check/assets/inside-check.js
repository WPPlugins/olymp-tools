/**
 * Inside check — "Send now" button
 *
 * Sends a report through the tool's AJAX action and shows the portal's answer, then reloads so the
 * status table shows the report. Relies on the shared `olympTools` object (ajaxUrl, nonce) and on
 * `olympInsideCheck` (action, strings).
 */
(function ($) {
    'use strict';

    $(function () {
        $('#olymp-inside-check-send-button').on('click', function () {
            var $btn    = $(this);
            var $status = $('#olymp-inside-check-send-status');

            $btn.prop('disabled', true);
            $status.removeClass('is-success is-error').text(olympInsideCheck.sending);

            $.post(olympTools.ajaxUrl, {
                action: olympInsideCheck.action,
                nonce:  olympTools.nonce
            })
                .done(function (resp) {
                    var message = (resp && resp.data && resp.data.message) || olympInsideCheck.failed;
                    $status.addClass(resp && resp.success ? 'is-success' : 'is-error').text(message);
                    setTimeout(function () { window.location.reload(); }, 2500);
                })
                .fail(function () {
                    $status.addClass('is-error').text(olympInsideCheck.failed);
                })
                .always(function () {
                    $btn.prop('disabled', false);
                });
        });
    });
})(jQuery);
