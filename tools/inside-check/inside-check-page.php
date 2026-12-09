<?php
/**
 * Inside check — admin page
 *
 * Included from Olymp_Tool_Inside_Check::render_page(), which provides:
 *   $settings     (array)       tool settings (enabled)
 *   $connected    (bool)        whether portal address and API key are set
 *   $settings_url (string)      URL of the portal settings page
 *   $last_report  (array|null)  result of the last report (see send())
 *   $last_result  (string)      that result as one line
 *   $next_report  (int|false)   timestamp of the next hourly report
 *   $home_url     (string)      this site's address, as reported
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$olymp_inside_check_format   = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
$olymp_inside_check_active   = $settings['enabled'] && $connected;
$olymp_inside_check_triggers = array(
    'scheduled' => __( 'hourly', 'olymp-tools' ),
    'change'    => __( 'after a change', 'olymp-tools' ),
    'enabled'   => __( 'when switched on', 'olymp-tools' ),
    'manual'    => __( 'manual', 'olymp-tools' ),
);
?>
<div class="wrap olymp-tools-wrap">
    <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
    <p class="description">
        <?php esc_html_e( 'Reports the state of this WordPress installation to the Olymp Portal, so Olymp Agency sees there under "Websites", in the column "Innenprüfung", when something needs attention: outdated versions, pending updates, search engines blocked, debug output switched on, WP-Cron not running. Up to version 1.3.0 this tool was called "Heartbeat".', 'olymp-tools' ); ?>
    </p>

    <?php if ( ! $connected ) : ?>
        <div class="notice notice-warning inline">
            <p>
                <?php esc_html_e( 'The portal connection is not set up yet; nothing is sent until address and API key are entered.', 'olymp-tools' ); ?>
                <a href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Set up the connection', 'olymp-tools' ); ?></a>
            </p>
        </div>
    <?php endif; ?>

    <form class="olymp-tools-form" data-tool="inside-check" method="post">
        <table class="form-table" role="presentation">
            <tbody>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Reporting', 'olymp-tools' ); ?></th>
                    <td>
                        <label for="olymp-inside-check-enabled">
                            <input type="checkbox" id="olymp-inside-check-enabled" name="enabled" value="1" <?php checked( $settings['enabled'] ); ?> />
                            <?php esc_html_e( 'Report the state of this site to the Olymp Portal', 'olymp-tools' ); ?>
                        </label>
                        <p class="description">
                            <?php
                            if ( $olymp_inside_check_active ) {
                                esc_html_e( 'On: a report goes out every hour and a minute after changes.', 'olymp-tools' );
                            } else {
                                esc_html_e( 'Off: nothing is sent.', 'olymp-tools' );
                            }
                            ?>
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
    <table class="widefat striped" style="max-width: 760px;">
        <tbody>
            <tr>
                <td style="width: 240px;"><strong><?php esc_html_e( 'Address of this site', 'olymp-tools' ); ?></strong></td>
                <td><code><?php echo esc_html( $home_url ); ?></code></td>
            </tr>
            <tr>
                <td><strong><?php esc_html_e( 'Last report', 'olymp-tools' ); ?></strong></td>
                <td>
                    <?php if ( null === $last_report ) : ?>
                        <?php esc_html_e( 'None yet', 'olymp-tools' ); ?>
                    <?php else : ?>
                        <?php
                        echo esc_html(
                            sprintf(
                                /* translators: 1: date and time, 2: what made the report go out (e.g. "hourly") */
                                __( '%1$s (%2$s)', 'olymp-tools' ),
                                wp_date( $olymp_inside_check_format, (int) $last_report['time'] ),
                                isset( $olymp_inside_check_triggers[ $last_report['trigger'] ] ) ? $olymp_inside_check_triggers[ $last_report['trigger'] ] : $last_report['trigger']
                            )
                        );
                        ?>
                        <br /><span class="<?php echo esc_attr( null !== $last_report['error'] || false === $last_report['website_registered'] ? 'olymp-tools-inside-check-problem' : '' ); ?>"><?php echo esc_html( $last_result ); ?></span>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <td><strong><?php esc_html_e( 'Next hourly report', 'olymp-tools' ); ?></strong></td>
                <td>
                    <?php
                    if ( $next_report ) {
                        echo esc_html( wp_date( $olymp_inside_check_format, $next_report ) );
                    } else {
                        esc_html_e( 'Not scheduled — switch the inside check on and set up the portal connection.', 'olymp-tools' );
                    }
                    ?>
                </td>
            </tr>
        </tbody>
    </table>
    <p>
        <button type="button" class="button" id="olymp-inside-check-send-button" <?php disabled( ! $olymp_inside_check_active ); ?>><?php esc_html_e( 'Send now', 'olymp-tools' ); ?></button>
        <span class="olymp-tools-save-status" id="olymp-inside-check-send-status"></span>
    </p>
    <p class="description"><?php esc_html_e( 'Sends a report right away and shows the portal\'s answer – also a test of the connection and the API key.', 'olymp-tools' ); ?></p>

    <h2><?php esc_html_e( 'What is sent', 'olymp-tools' ); ?></h2>
    <ul class="olymp-tools-inside-check-list">
        <li><?php esc_html_e( 'WordPress: version and available update, language, time zone, search engine visibility, permalink structure, debug settings, whether file editing is disabled, whether WP-Cron events are overdue, the number of administrators.', 'olymp-tools' ); ?></li>
        <li><?php esc_html_e( 'Plugins and themes: name, version, whether active, available update, whether updated automatically. Must-use plugins and drop-ins by name.', 'olymp-tools' ); ?></li>
        <li><?php esc_html_e( 'Server: PHP and database version, web server, memory limits.', 'olymp-tools' ); ?></li>
        <li><?php esc_html_e( 'Olymp Tools: version, the state of Lead Tracking (forms selected, last sync and its result) and Traffic (on or off).', 'olymp-tools' ); ?></li>
    </ul>

    <h2><?php esc_html_e( 'How it works', 'olymp-tools' ); ?></h2>
    <ul class="olymp-tools-inside-check-list">
        <li><?php esc_html_e( 'A report goes out every hour (WP-Cron, so on sites without visitors it may be late), a minute after updates, (de)activated plugins, another theme or changed search engine visibility, when switched on, and on "Send now".', 'olymp-tools' ); ?></li>
        <li><?php esc_html_e( 'Each report replaces the previous one; the portal keeps no history. It recognizes this installation by the customer of the API key and the address above, so a staging copy or a new domain shows up as an installation of its own.', 'olymp-tools' ); ?></li>
        <li><?php esc_html_e( 'The report holds facts only; the portal decides what needs attention, so new checks need no plugin update.', 'olymp-tools' ); ?></li>
        <li><?php esc_html_e( 'No personal data: no user names, no email addresses, no content. Switched off, nothing is sent any more; the portal shows the last report until Olymp Agency removes it.', 'olymp-tools' ); ?></li>
    </ul>
</div>
