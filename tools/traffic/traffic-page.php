<?php
/**
 * Traffic — admin page
 *
 * Included from Olymp_Tool_Traffic::render_page(), which provides:
 *   $settings     (array)    tool settings (enabled, count_editors)
 *   $portal_url   (string)   portal address from the portal settings ('' if not set)
 *   $settings_url (string)   URL of the portal settings page
 *   $gf_active    (bool)     whether Gravity Forms is active
 *   $forms        (array[])  active forms and how each is recognized as sent (see form_conversions())
 *   $script_url   (string)   address of the portal's script (only its path without portal address), for
 *                            caching plugins that delay JavaScript
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$olymp_traffic_active = $settings['enabled'] && '' !== $portal_url;
?>
<div class="wrap olymp-tools-wrap">
    <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
    <p class="description">
        <?php esc_html_e( 'Counts the visitors of this site for the Olymp Portal, where they appear on the page "Traffic": page views, time on page, scroll depth, where visitors come from, and conversions. Without cookies and without storing anything in the visitor\'s browser.', 'olymp-tools' ); ?>
    </p>

    <?php if ( '' === $portal_url ) : ?>
        <div class="notice notice-warning inline">
            <p>
                <?php esc_html_e( 'The portal address is not set yet; nothing is counted until it is.', 'olymp-tools' ); ?>
                <a href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Enter the portal address', 'olymp-tools' ); ?></a>
            </p>
        </div>
    <?php endif; ?>

    <form class="olymp-tools-form" data-tool="traffic" method="post">
        <table class="form-table" role="presentation">
            <tbody>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Counting', 'olymp-tools' ); ?></th>
                    <td>
                        <label for="olymp-traffic-enabled">
                            <input type="checkbox" id="olymp-traffic-enabled" name="enabled" value="1" <?php checked( $settings['enabled'] ); ?> />
                            <?php esc_html_e( 'Count the visitors of this site', 'olymp-tools' ); ?>
                        </label>
                        <p class="description">
                            <?php
                            if ( $olymp_traffic_active ) {
                                esc_html_e( 'On: every page loads a small script that reports to the portal.', 'olymp-tools' );
                            } else {
                                esc_html_e( 'Off: no script on the pages, nothing is sent.', 'olymp-tools' );
                            }
                            ?>
                        </p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Logged-in users', 'olymp-tools' ); ?></th>
                    <td>
                        <label for="olymp-traffic-count-editors">
                            <input type="checkbox" id="olymp-traffic-count-editors" name="count_editors" value="1" <?php checked( $settings['count_editors'] ); ?> />
                            <?php esc_html_e( 'Also count editors and administrators while they are logged in', 'olymp-tools' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( 'Off by default, so your own visits don\'t count. Logged-in customers and subscribers are always counted.', 'olymp-tools' ); ?></p>
                    </td>
                </tr>
            </tbody>
        </table>

        <p class="submit">
            <button type="submit" class="button button-primary olymp-tools-save-button"><?php esc_html_e( 'Save Changes', 'olymp-tools' ); ?></button>
            <span class="olymp-tools-save-status"></span>
        </p>
    </form>

    <h2><?php esc_html_e( 'What is sent', 'olymp-tools' ); ?></h2>
    <ul class="olymp-tools-traffic-list">
        <li><?php esc_html_e( 'Page views: the address of the page, the website the visitor came from, the screen width.', 'olymp-tools' ); ?></li>
        <li><?php esc_html_e( 'When the visitor leaves a page or switches tabs: how long it was visible and how far it was scrolled.', 'olymp-tools' ); ?></li>
        <li><?php esc_html_e( 'Conversions: clicks on phone, email and WhatsApp links, and sent forms (Gravity Forms, see below).', 'olymp-tools' ); ?></li>
    </ul>
    <p class="description">
        <?php esc_html_e( 'The portal keeps of the address only the path and campaign parameters (utm_*), and derives browser, operating system and approximate location from the request. It stores neither IP address nor browser identification; visitors are counted per day by an identifier that changes daily.', 'olymp-tools' ); ?>
    </p>

    <h2><?php esc_html_e( 'Forms as conversions', 'olymp-tools' ); ?></h2>
    <?php if ( ! $gf_active ) : ?>
        <p><?php esc_html_e( 'Gravity Forms is not active. Sent forms are recognized for Gravity Forms only; clicks on phone, email and WhatsApp links are counted anyway.', 'olymp-tools' ); ?></p>
    <?php elseif ( empty( $forms ) ) : ?>
        <p><?php esc_html_e( 'This site has no active Gravity Forms forms.', 'olymp-tools' ); ?></p>
    <?php else : ?>
        <p class="description"><?php esc_html_e( 'Every active form counts when it is sent. How the script recognizes that depends on the form\'s confirmations:', 'olymp-tools' ); ?></p>
        <table class="widefat striped olymp-tools-traffic-forms">
            <thead>
                <tr>
                    <th scope="col"><?php esc_html_e( 'Form', 'olymp-tools' ); ?></th>
                    <th scope="col"><?php esc_html_e( 'Counted when', 'olymp-tools' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $forms as $olymp_traffic_form ) : ?>
                    <tr>
                        <td>
                            <strong><?php echo esc_html( $olymp_traffic_form['title'] ); ?></strong>
                            <br /><span class="description">
                                <?php
                                /* translators: %d: form ID */
                                echo esc_html( sprintf( __( 'ID %d', 'olymp-tools' ), $olymp_traffic_form['id'] ) );
                                ?>
                            </span>
                        </td>
                        <td>
                            <ul class="olymp-tools-traffic-rules">
                                <?php if ( $olymp_traffic_form['message'] ) : ?>
                                    <li><?php esc_html_e( 'its confirmation message appears on the page', 'olymp-tools' ); ?></li>
                                <?php endif; ?>
                                <?php foreach ( $olymp_traffic_form['pages'] as $olymp_traffic_path ) : ?>
                                    <li>
                                        <?php
                                        /* translators: %s: path of the thank-you page, e.g. /danke */
                                        echo esc_html( sprintf( __( 'the thank-you page %s opens after it', 'olymp-tools' ), $olymp_traffic_path ) );
                                        ?>
                                    </li>
                                <?php endforeach; ?>
                                <?php if ( $olymp_traffic_form['home'] ) : ?>
                                    <li class="olymp-tools-traffic-warning"><?php esc_html_e( 'Not recognized after a redirect to the home page: that looks like any other visit there. Use a confirmation message or a thank-you page instead.', 'olymp-tools' ); ?></li>
                                <?php endif; ?>
                                <?php foreach ( $olymp_traffic_form['external'] as $olymp_traffic_url ) : ?>
                                    <li class="olymp-tools-traffic-warning">
                                        <?php
                                        /* translators: %s: URL of another website */
                                        echo esc_html( sprintf( __( 'Not recognized after the redirect to %s (another website).', 'olymp-tools' ), $olymp_traffic_url ) );
                                        ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <p class="description"><?php esc_html_e( 'A thank-you page counts only when it is opened from this site, not when someone reaches it from a search engine. The exact number of inquiries is shown by Lead Tracking; ad blockers keep some visitors from being counted here.', 'olymp-tools' ); ?></p>
    <?php endif; ?>

    <h2><?php esc_html_e( 'Caching and optimization plugins', 'olymp-tools' ); ?></h2>
    <p>
        <?php esc_html_e( 'The script is loaded from the Olymp Portal. If a plugin delays JavaScript until the visitor interacts with the page (e.g. "Delay JavaScript execution" in WP Rocket), visitors who leave without scrolling or clicking are not counted. Exclude this script from delaying:', 'olymp-tools' ); ?>
        <code><?php echo esc_html( $script_url ); ?></code>
    </p>
</div>
