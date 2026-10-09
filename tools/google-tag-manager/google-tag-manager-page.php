<?php
/**
 * Google Tag Manager — admin page
 *
 * Included from Olymp_Tool_Google_Tag_Manager::render_page(), which provides:
 *   $settings (array) tool settings (see default_settings())
 *   $sources  (Olymp_Tools_GTM_Consent_Source[]) supported consent sources, keyed by id
 *   $source   (Olymp_Tools_GTM_Consent_Source|null) selected source, null = none
 *   $status   (array) environment checks (see get_status())
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$olymp_gtm_enabled      = ! empty( $settings['enabled'] );
$olymp_gtm_container_id = (string) $settings['container_id'];
$olymp_gtm_source_id    = (string) $settings['consent_source'];
?>
<div class="wrap olymp-tools-wrap">
    <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
    <p class="description">
        <?php esc_html_e( 'Places your Google Tag Manager container and passes the consent visitors give in your consent banner plugin on to Google Consent Mode v2, so Google Analytics and Google Ads tags in the container respect it. A returning visitor\'s stored choice is applied before any Google tag runs, and changes on the current page take effect immediately. No consent logic is needed in the container and no separate GTM plugin.', 'olymp-tools' ); ?>
    </p>

    <form class="olymp-tools-form" data-tool="google-tag-manager" method="post">
        <table class="form-table" role="presentation">
            <tbody>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Enable', 'olymp-tools' ); ?></th>
                    <td>
                        <label for="olymp-gtm-enabled">
                            <input type="checkbox" id="olymp-gtm-enabled" name="enabled" value="1" <?php checked( $olymp_gtm_enabled ); ?> />
                            <?php esc_html_e( 'Load the container and send the Consent Mode signals', 'olymp-tools' ); ?>
                        </label>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="olymp-gtm-container-id"><?php esc_html_e( 'Container ID', 'olymp-tools' ); ?></label>
                    </th>
                    <td>
                        <input type="text" id="olymp-gtm-container-id" name="container_id" class="regular-text code"
                               value="<?php echo esc_attr( $olymp_gtm_container_id ); ?>" placeholder="GTM-XXXXXXX" />
                        <p class="description">
                            <?php esc_html_e( 'The ID of your Google Tag Manager web container. Leave empty to send only the Consent Mode signals — the container must then be placed after them by other means.', 'olymp-tools' ); ?>
                        </p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="olymp-gtm-consent-source"><?php esc_html_e( 'Consent source', 'olymp-tools' ); ?></label>
                    </th>
                    <td>
                        <select id="olymp-gtm-consent-source" name="consent_source">
                            <?php foreach ( $sources as $olymp_gtm_id => $olymp_gtm_source ) : ?>
                                <option value="<?php echo esc_attr( $olymp_gtm_id ); ?>" <?php selected( $olymp_gtm_source_id, $olymp_gtm_id ); ?>>
                                    <?php
                                    echo esc_html(
                                        $olymp_gtm_source->is_active()
                                            ? $olymp_gtm_source->get_label()
                                            /* translators: %s: name of the consent banner plugin */
                                            : sprintf( __( '%s (not active)', 'olymp-tools' ), $olymp_gtm_source->get_label() )
                                    );
                                    ?>
                                </option>
                            <?php endforeach; ?>
                            <option value="<?php echo esc_attr( Olymp_Tool_Google_Tag_Manager::SOURCE_NONE ); ?>" <?php selected( $olymp_gtm_source_id, Olymp_Tool_Google_Tag_Manager::SOURCE_NONE ); ?>>
                                <?php esc_html_e( 'None — send no Consent Mode signals', 'olymp-tools' ); ?>
                            </option>
                        </select>
                        <p class="description">
                            <?php esc_html_e( 'The consent banner plugin the visitor\'s choice is read from. Choose "None" if your banner plugin sends Google Consent Mode itself or the site needs no consent; the tool then only loads the container.', 'olymp-tools' ); ?>
                        </p>
                    </td>
                </tr>
            </tbody>
        </table>

        <p class="submit">
            <button type="submit" class="button button-primary olymp-tools-save-button"><?php esc_html_e( 'Save Changes', 'olymp-tools' ); ?></button>
            <span class="olymp-tools-save-status"></span>
        </p>
    </form>

    <h2><?php esc_html_e( 'Status', 'olymp-tools' ); ?></h2>

    <?php if ( $status['gtm4wp_active'] ) : ?>
        <div class="notice notice-error inline">
            <p><?php esc_html_e( 'The plugin "GTM4WP" is active. It places its own container and may send its own consent default, so both would run twice. Deactivate GTM4WP while this tool is enabled.', 'olymp-tools' ); ?></p>
        </div>
    <?php endif; ?>

    <?php if ( null === $source ) : ?>
        <div class="notice notice-warning inline">
            <p>
                <?php
                if ( '' === $olymp_gtm_container_id ) {
                    esc_html_e( 'No consent source and no container ID: the tool prints nothing.', 'olymp-tools' );
                } else {
                    esc_html_e( 'No consent source: the tool sends no Consent Mode signals. Make sure your consent banner plugin sends the Consent Mode default itself — otherwise Google tags run without consent restrictions. The container is placed later in <head> so that plugin\'s consent default comes first.', 'olymp-tools' );
                }
                ?>
            </p>
        </div>
    <?php endif; ?>

    <?php foreach ( $status['notices'] as $olymp_gtm_notice ) : ?>
        <div class="notice <?php echo esc_attr( 'error' === $olymp_gtm_notice['type'] ? 'notice-error' : 'notice-warning' ); ?> inline">
            <p><?php echo esc_html( $olymp_gtm_notice['message'] ); ?></p>
        </div>
    <?php endforeach; ?>

    <table class="widefat striped" style="max-width: 760px;">
        <tbody>
            <tr>
                <td style="width: 240px;"><strong><?php esc_html_e( 'Tool', 'olymp-tools' ); ?></strong></td>
                <td><?php echo $olymp_gtm_enabled ? esc_html__( 'Enabled', 'olymp-tools' ) : esc_html__( 'Disabled', 'olymp-tools' ); ?></td>
            </tr>
            <tr>
                <td><strong><?php esc_html_e( 'Container', 'olymp-tools' ); ?></strong></td>
                <td>
                    <?php
                    if ( '' !== $olymp_gtm_container_id ) {
                        echo esc_html( $olymp_gtm_container_id );
                    } else {
                        esc_html_e( 'No container ID — only the Consent Mode signals are sent.', 'olymp-tools' );
                    }
                    ?>
                </td>
            </tr>
            <tr>
                <td><strong><?php esc_html_e( 'Consent source', 'olymp-tools' ); ?></strong></td>
                <td><?php echo null !== $source ? esc_html( $source->get_label() ) : esc_html__( 'None', 'olymp-tools' ); ?></td>
            </tr>
            <?php foreach ( $status['source_rows'] as $olymp_gtm_row ) : ?>
                <tr>
                    <td><strong><?php echo esc_html( $olymp_gtm_row['label'] ); ?></strong></td>
                    <td><?php echo esc_html( $olymp_gtm_row['value'] ); ?></td>
                </tr>
            <?php endforeach; ?>
            <tr>
                <td><strong><?php esc_html_e( 'GTM4WP', 'olymp-tools' ); ?></strong></td>
                <td><?php echo $status['gtm4wp_active'] ? esc_html__( 'Active — must be deactivated', 'olymp-tools' ) : esc_html__( 'Not active (correct)', 'olymp-tools' ); ?></td>
            </tr>
        </tbody>
    </table>

    <h2><?php esc_html_e( 'How it works', 'olymp-tools' ); ?></h2>
    <ul style="list-style: disc; margin-left: 20px;">
        <li><?php esc_html_e( 'At the very top of <head> the consent default is sent: everything denied except functionality and security storage.', 'olymp-tools' ); ?></li>
        <li><?php esc_html_e( 'Right after that, the choice the visitor has stored in the consent banner plugin is applied as an update — before any Google tag runs.', 'olymp-tools' ); ?></li>
        <li><?php esc_html_e( 'Then the container is loaded, always after the consent commands.', 'olymp-tools' ); ?></li>
        <li>
            <?php
            echo esc_html(
                sprintf(
                    /* translators: %d: polling interval in milliseconds */
                    __( 'The choice is compared every %d ms; when a visitor accepts, rejects or withdraws consent, the complete new state is sent immediately.', 'olymp-tools' ),
                    (int) $status['poll_interval']
                )
            );
            ?>
        </li>
        <li><?php esc_html_e( 'Mapping: Statistics → analytics_storage · Marketing → ad_storage, ad_user_data, ad_personalization · Preferences → personalization_storage. Only an explicit consent counts.', 'olymp-tools' ); ?></li>
        <li><?php esc_html_e( 'With the consent source "None", none of the above is sent; only the container is loaded.', 'olymp-tools' ); ?></li>
    </ul>

    <h2><?php esc_html_e( 'Setup checklist', 'olymp-tools' ); ?></h2>
    <ol style="margin-left: 20px;">
        <li><?php esc_html_e( 'Enter the container ID above, choose the consent source and enable the tool. Remove any other GTM snippet (theme, GTM4WP, banner plugin) so the container is loaded only once.', 'olymp-tools' ); ?></li>
        <?php foreach ( $status['setup_steps'] as $olymp_gtm_step ) : ?>
            <li><?php echo esc_html( $olymp_gtm_step ); ?></li>
        <?php endforeach; ?>
        <li><?php esc_html_e( 'In GTM, no consent tags are needed. Google tags use their built-in consent checks.', 'olymp-tools' ); ?></li>
    </ol>

    <h2><?php esc_html_e( 'Testing', 'olymp-tools' ); ?></h2>
    <ol style="margin-left: 20px;">
        <li><?php esc_html_e( 'Page source: the consent script (id "olymp-tools-gtm-consent") is the first script in <head>, directly followed by the container (ids "olymp-tools-gtm-start" and "olymp-tools-gtm-container"). There is no second container and no second gtag("consent", "default", …).', 'olymp-tools' ); ?></li>
        <li><?php esc_html_e( 'GTM Preview, first visit: before the banner is answered, the consent state is "denied". After accepting, it switches to "granted" without a reload.', 'olymp-tools' ); ?></li>
        <li><?php esc_html_e( 'GTM Preview, returning visitor (open another page after accepting): the event "Consent Initialization" already shows "granted" — before the Google tag fires on "Initialization".', 'olymp-tools' ); ?></li>
        <li><?php esc_html_e( 'Withdraw consent in the banner plugin\'s settings: the state switches back to "denied" on the same page.', 'olymp-tools' ); ?></li>
    </ol>
</div>
