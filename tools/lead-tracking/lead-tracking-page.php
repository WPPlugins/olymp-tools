<?php
/**
 * Lead Tracking — admin page
 *
 * Included from Olymp_Tool_Lead_Tracking::render_page(), which provides:
 *   $gf_active    (bool)       whether Gravity Forms is active
 *   $forms        (array[])    forms with id, title, is_active, entries, fields and counts (see get_forms())
 *   $settings     (array)      tool settings (selected form IDs, fields left out)
 *   $connected    (bool)       whether address and API key are set in the portal settings
 *   $settings_url (string)     URL of the portal settings page
 *   $last_run     (array|null) result of the last sync (see sync())
 *   $last_result  (string)     the last sync's result in one line
 *   $next_run     (int|false)  timestamp of the next hourly sync
 *   $window_days  (int)        days the hourly sync looks back
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$olymp_leads_selected  = $settings['forms'];
$olymp_leads_can_sync  = $gf_active && $connected && ! empty( $olymp_leads_selected );
$olymp_leads_format    = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
$olymp_leads_from_date = wp_date( 'Y-m-d', time() - 30 * DAY_IN_SECONDS );
?>
<div class="wrap olymp-tools-wrap">
    <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
    <p class="description">
        <?php esc_html_e( 'Sends the entries of the selected Gravity Forms forms to the Olymp Portal, where they appear as leads and can be marked as won or lost. Spam and entries in the trash are never sent.', 'olymp-tools' ); ?>
    </p>

    <?php if ( ! $gf_active ) : ?>
        <div class="notice notice-error inline">
            <p><?php esc_html_e( 'Gravity Forms is not active. Lead Tracking works with Gravity Forms forms only.', 'olymp-tools' ); ?></p>
        </div>
    <?php endif; ?>

    <?php if ( ! $connected ) : ?>
        <div class="notice notice-warning inline">
            <p>
                <?php esc_html_e( 'The connection to the Olymp Portal is not set up yet.', 'olymp-tools' ); ?>
                <a href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Enter address and API key', 'olymp-tools' ); ?></a>
            </p>
        </div>
    <?php endif; ?>

    <?php if ( $gf_active ) : ?>
        <h2><?php esc_html_e( 'Forms', 'olymp-tools' ); ?></h2>

        <?php if ( empty( $forms ) ) : ?>
            <p><?php esc_html_e( 'This site has no Gravity Forms forms yet.', 'olymp-tools' ); ?></p>
        <?php else : ?>
            <form class="olymp-tools-form" data-tool="lead-tracking" method="post">
                <table class="widefat striped olymp-tools-leads-forms">
                    <thead>
                        <tr>
                            <th scope="col" class="check-column"><span class="screen-reader-text"><?php esc_html_e( 'Track', 'olymp-tools' ); ?></span></th>
                            <th scope="col"><?php esc_html_e( 'Form', 'olymp-tools' ); ?></th>
                            <th scope="col"><?php esc_html_e( 'Entries', 'olymp-tools' ); ?></th>
                            <th scope="col"><?php esc_html_e( 'Fields sent', 'olymp-tools' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $forms as $olymp_leads_form ) : ?>
                            <?php $olymp_leads_input = 'olymp-leads-form-' . $olymp_leads_form['id']; ?>
                            <tr>
                                <th scope="row" class="check-column">
                                    <input type="checkbox" id="<?php echo esc_attr( $olymp_leads_input ); ?>" name="forms[]"
                                           value="<?php echo esc_attr( $olymp_leads_form['id'] ); ?>" <?php checked( in_array( $olymp_leads_form['id'], $olymp_leads_selected, true ) ); ?> />
                                </th>
                                <td>
                                    <label for="<?php echo esc_attr( $olymp_leads_input ); ?>"><strong><?php echo esc_html( $olymp_leads_form['title'] ); ?></strong></label>
                                    <br /><span class="description">
                                        <?php
                                        /* translators: %d: form ID */
                                        echo esc_html( sprintf( __( 'ID %d', 'olymp-tools' ), $olymp_leads_form['id'] ) );
                                        if ( ! $olymp_leads_form['is_active'] ) {
                                            echo ' · ' . esc_html__( 'inactive', 'olymp-tools' );
                                        }
                                        ?>
                                    </span>
                                </td>
                                <td><?php echo esc_html( number_format_i18n( $olymp_leads_form['entries'] ) ); ?></td>
                                <td>
                                    <?php if ( 0 === $olymp_leads_form['field_count'] ) : ?>
                                        <span class="description"><?php esc_html_e( 'No fields', 'olymp-tools' ); ?></span>
                                    <?php else : ?>
                                        <details>
                                            <summary>
                                                <?php
                                                echo esc_html(
                                                    sprintf(
                                                        /* translators: 1: number of fields sent, 2: number of fields that can be sent */
                                                        _n( '%1$d of %2$d field', '%1$d of %2$d fields', $olymp_leads_form['field_count'], 'olymp-tools' ),
                                                        $olymp_leads_form['sent_count'],
                                                        $olymp_leads_form['field_count']
                                                    )
                                                );
                                                ?>
                                            </summary>
                                            <input type="hidden" name="listed_forms[]" value="<?php echo esc_attr( $olymp_leads_form['id'] ); ?>" />
                                            <p class="olymp-tools-leads-field-actions">
                                                <button type="button" class="button-link" data-olymp-leads-check="1"><?php esc_html_e( 'Select all', 'olymp-tools' ); ?></button>
                                                ·
                                                <button type="button" class="button-link" data-olymp-leads-check="0"><?php esc_html_e( 'Select none', 'olymp-tools' ); ?></button>
                                            </p>
                                            <ul class="olymp-tools-leads-fields">
                                                <?php foreach ( $olymp_leads_form['fields'] as $olymp_leads_field ) : ?>
                                                    <?php if ( 'field' !== $olymp_leads_field['kind'] ) : ?>
                                                        <li class="olymp-tools-leads-<?php echo esc_attr( $olymp_leads_field['kind'] ); ?>"><?php echo esc_html( $olymp_leads_field['label'] ); ?></li>
                                                    <?php else : ?>
                                                        <li>
                                                            <label>
                                                                <?php if ( $olymp_leads_field['sendable'] ) : ?>
                                                                    <input type="checkbox" name="fields[<?php echo esc_attr( $olymp_leads_form['id'] ); ?>][]"
                                                                           value="<?php echo esc_attr( $olymp_leads_field['id'] ); ?>" <?php checked( $olymp_leads_field['sent'] ); ?> />
                                                                <?php else : ?>
                                                                    <input type="checkbox" disabled="disabled" />
                                                                <?php endif; ?>
                                                                <?php echo esc_html( $olymp_leads_field['label'] ); ?>
                                                            </label>
                                                            → <em><?php echo esc_html( $olymp_leads_field['target'] ); ?></em>
                                                        </li>
                                                    <?php endif; ?>
                                                <?php endforeach; ?>
                                            </ul>
                                        </details>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <p class="description">
                    <?php esc_html_e( 'Select the forms whose entries are leads, e.g. contact and quote forms — not newsletter sign-ups or job applications. Under "Fields sent", single fields can be deselected: they never leave the site. Fields added to a form later are sent until deselected. The portal files the first name, email, phone and paragraph field sent in its own columns and keeps all other fields as further details. Of uploads, only the file names are sent.', 'olymp-tools' ); ?>
                </p>

                <p class="submit">
                    <button type="submit" class="button button-primary olymp-tools-save-button"><?php esc_html_e( 'Save Changes', 'olymp-tools' ); ?></button>
                    <span class="olymp-tools-save-status"></span>
                </p>
            </form>
        <?php endif; ?>
    <?php endif; ?>

    <h2><?php esc_html_e( 'Sync', 'olymp-tools' ); ?></h2>
    <p class="description">
        <?php
        echo esc_html(
            sprintf(
                /* translators: %d: number of days */
                _n(
                    'Every hour, the entries of the last %d day are sent automatically. The portal skips entries it already has, so nothing is stored twice and nothing the customer did in the portal is overwritten.',
                    'Every hour, the entries of the last %d days are sent automatically. The portal skips entries it already has, so nothing is stored twice and nothing the customer did in the portal is overwritten.',
                    $window_days,
                    'olymp-tools'
                ),
                $window_days
            )
        );
        ?>
    </p>

    <table class="widefat striped" style="max-width: 760px;">
        <tbody>
            <tr>
                <td style="width: 240px;"><strong><?php esc_html_e( 'Last sync', 'olymp-tools' ); ?></strong></td>
                <td>
                    <?php if ( null === $last_run ) : ?>
                        <?php esc_html_e( 'None yet', 'olymp-tools' ); ?>
                    <?php else : ?>
                        <?php
                        echo esc_html(
                            sprintf(
                                /* translators: 1: date and time, 2: "hourly" or "manual", 3: date and time the entries were sent from */
                                __( '%1$s (%2$s, entries from %3$s)', 'olymp-tools' ),
                                wp_date( $olymp_leads_format, (int) $last_run['time'] ),
                                'manual' === $last_run['trigger'] ? __( 'manual', 'olymp-tools' ) : __( 'hourly', 'olymp-tools' ),
                                mysql2date( $olymp_leads_format, (string) $last_run['from'] )
                            )
                        );
                        ?>
                        <br /><span class="<?php echo esc_attr( null !== $last_run['error'] ? 'olymp-tools-leads-error' : '' ); ?>"><?php echo esc_html( $last_result ); ?></span>
                        <?php if ( ! empty( $last_run['rejected'] ) ) : ?>
                            <ul class="olymp-tools-leads-rejected">
                                <?php foreach ( $last_run['rejected'] as $olymp_leads_rejected ) : ?>
                                    <li>
                                        <?php
                                        echo esc_html(
                                            sprintf(
                                                /* translators: 1: entry ID, 2: reason given by the portal */
                                                __( 'Entry %1$s: %2$s', 'olymp-tools' ),
                                                $olymp_leads_rejected['entry_id'],
                                                $olymp_leads_rejected['error']
                                            )
                                        );
                                        ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <td><strong><?php esc_html_e( 'Next hourly sync', 'olymp-tools' ); ?></strong></td>
                <td>
                    <?php
                    if ( $next_run ) {
                        echo esc_html( wp_date( $olymp_leads_format, $next_run ) );
                    } else {
                        esc_html_e( 'Not scheduled — select at least one form.', 'olymp-tools' );
                    }
                    ?>
                </td>
            </tr>
        </tbody>
    </table>

    <h3><?php esc_html_e( 'Sync now', 'olymp-tools' ); ?></h3>
    <p class="description">
        <?php esc_html_e( 'Sends all entries of the selected forms from the chosen date on, e.g. to transfer older entries once after setting up. Can be repeated any time.', 'olymp-tools' ); ?>
    </p>
    <p>
        <label for="olymp-leads-sync-from"><?php esc_html_e( 'Entries from', 'olymp-tools' ); ?></label>
        <input type="date" id="olymp-leads-sync-from" value="<?php echo esc_attr( $olymp_leads_from_date ); ?>"
               max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" <?php disabled( ! $olymp_leads_can_sync ); ?> />
        <button type="button" class="button" id="olymp-leads-sync-button" <?php disabled( ! $olymp_leads_can_sync ); ?>><?php esc_html_e( 'Sync now', 'olymp-tools' ); ?></button>
        <span class="olymp-tools-save-status" id="olymp-leads-sync-status"></span>
    </p>
    <?php if ( ! $olymp_leads_can_sync ) : ?>
        <p class="description"><?php esc_html_e( 'Available once Gravity Forms is active, the portal connection is set up and at least one form is selected and saved.', 'olymp-tools' ); ?></p>
    <?php endif; ?>
</div>
