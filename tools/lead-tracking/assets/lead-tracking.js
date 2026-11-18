/**
 * Lead Tracking — field choice and "Sync now" button
 *
 * "Select all" / "Select none" check or clear all fields of one form (saved
 * with the form selection). "Sync now" sends the chosen date to the tool's
 * AJAX action and shows the result, then reloads so the "Last sync" panel
 * shows the run. Relies on the shared `olympTools` object (ajaxUrl, nonce) and
 * on `olympLeads` (action, strings).
 */
(function ($) {
    'use strict';

    $(function () {
        $('[data-olymp-leads-check]').on('click', function () {
            $(this).closest('details').find('input[type="checkbox"]:enabled')
                .prop('checked', $(this).data('olympLeadsCheck') === 1);
        });

        $('#olymp-leads-sync-button').on('click', function () {
            var $btn    = $(this);
            var $status = $('#olymp-leads-sync-status');

            $btn.prop('disabled', true);
            $status.removeClass('is-success is-error').text(olympLeads.syncing);

            $.post(olympTools.ajaxUrl, {
                action: olympLeads.action,
                nonce:  olympTools.nonce,
                from:   $('#olymp-leads-sync-from').val()
            })
                .done(function (resp) {
                    var message = (resp && resp.data && resp.data.message) || olympLeads.failed;
                    $status.addClass(resp && resp.success ? 'is-success' : 'is-error').text(message);
                    setTimeout(function () { window.location.reload(); }, 2500);
                })
                .fail(function () {
                    $status.addClass('is-error').text(olympLeads.failed);
                })
                .always(function () {
                    $btn.prop('disabled', false);
                });
        });
    });
})(jQuery);
