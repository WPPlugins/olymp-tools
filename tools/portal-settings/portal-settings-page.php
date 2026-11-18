<?php
/**
 * Olymp Portal Settings — admin page
 *
 * Included from Olymp_Tool_Portal_Settings::render_page(), which provides:
 *   $settings (array{url: string, key: string}) saved connection settings
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$olymp_portal_url = $settings['url'];
$olymp_portal_key = $settings['key'];
?>
<div class="wrap olymp-tools-wrap">
    <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
    <p class="description">
        <?php esc_html_e( 'Connects this site to the Olymp Portal, the customer portal of the web agency Olymp Agency. The tools in this menu (e.g. Lead Tracking) send their data to the portal with this API key. For customers of Olymp Agency: you receive the address and the key from us.', 'olymp-tools' ); ?>
    </p>

    <form class="olymp-tools-form" data-tool="settings" method="post">
        <table class="form-table" role="presentation">
            <tbody>
                <tr>
                    <th scope="row">
                        <label for="olymp-portal-url"><?php esc_html_e( 'Portal address', 'olymp-tools' ); ?></label>
                    </th>
                    <td>
                        <input type="url" id="olymp-portal-url" name="url" class="regular-text code"
                               value="<?php echo esc_attr( $olymp_portal_url ); ?>" placeholder="https://portal.example.com" />
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="olymp-portal-key"><?php esc_html_e( 'API key', 'olymp-tools' ); ?></label>
                    </th>
                    <td>
                        <input type="password" id="olymp-portal-key" name="key" class="regular-text code" value="" autocomplete="new-password"
                               placeholder="<?php echo esc_attr( '' !== $olymp_portal_key ? __( 'Leave empty to keep the saved key', 'olymp-tools' ) : 'olymp_…' ); ?>" />
                        <p class="description">
                            <?php
                            if ( '' !== $olymp_portal_key ) {
                                echo esc_html(
                                    sprintf(
                                        /* translators: %s: last characters of the saved API key */
                                        __( 'Saved key ends in …%s. Enter a new key only to replace it.', 'olymp-tools' ),
                                        substr( $olymp_portal_key, -4 )
                                    )
                                );
                            } else {
                                esc_html_e( 'No key saved yet. The key is created in the Olymp Portal (customer record → Settings → API keys) and shown only once.', 'olymp-tools' );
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

    <p class="description">
        <?php esc_html_e( 'Whether the connection works is shown by the portal tools themselves, e.g. on the Lead Tracking page after a sync.', 'olymp-tools' ); ?>
    </p>
</div>
