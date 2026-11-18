<?php
/**
 * Olymp Portal tool: Lead Tracking
 *
 * Sends the entries of selected Gravity Forms forms to the Olymp Portal, where
 * the customer sees them as leads and marks them won or lost.
 *
 * How it works
 * ------------
 * There is no hook into the form submission. Instead, one sync function sends
 * all active entries (no spam, no trash) of the selected forms from a given
 * time on, in packages of up to BATCH_SIZE, to POST /api/olymp-tools/leads. The
 * portal stores only what it does not have yet: it recognizes an entry by its
 * entry ID and exact submission time, so sending the same entries again and
 * again is harmless and never overwrites what the customer did in the portal.
 *
 *   - Every hour (WP-Cron) the entries of the last WINDOW are sent. Entries
 *     that could not be sent while the portal was unreachable simply go out
 *     with a later run.
 *   - "Sync now" on the tool's page sends everything from a chosen date, e.g.
 *     to transfer older entries once after setting up.
 *
 * Per entry the entry ID, the submission time (UTC), the form title, the page
 * it was sent from and every field with label, type and value are sent.
 * Display-only fields and fields that never belong in a lead are left out
 * (SKIPPED_TYPES), as are the fields deselected per form on the tool's page
 * (e.g. most of a long multi-page form); of uploads only the file names are
 * sent. The portal maps the first name, email, phone and paragraph field to its
 * own columns and keeps all other fields as further details.
 *
 * Nothing is sent until at least one form is selected; forms are off by
 * default.
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Olymp_Tool_Lead_Tracking implements Olymp_Tool {

    /*
     * Naming convention: every identifier this tool owns carries the prefix
     * "olymp_tools_leads" (or "olymp-tools-leads" / "olympLeads").
     */

    /** Option: tool settings (see get_settings()). */
    const OPT_SETTINGS = 'olymp_tools_leads_settings';

    /** Option: result of the last sync (see sync()). */
    const OPT_LAST_RUN = 'olymp_tools_leads_last_run';

    /** WP-Cron hook of the hourly sync. Also cleared on plugin deactivation (olymp-tools.php). */
    const CRON_HOOK = 'olymp_tools_leads_sync';

    /** Transient that keeps two syncs (hourly and manual) from running at the same time. */
    const LOCK = 'olymp_tools_leads_lock';

    /** How long the lock holds if a sync dies without releasing it. */
    const LOCK_TTL = 15 * MINUTE_IN_SECONDS;

    /** AJAX action of the "Sync now" button. */
    const AJAX_SYNC = 'olymp_tools_leads_sync_now';

    /** Portal endpoint. */
    const ENDPOINT = '/api/olymp-tools/leads';

    /** The hourly sync sends the entries of this period. */
    const WINDOW = 7 * DAY_IN_SECONDS;

    /** Entries per request (the portal accepts at most 100). */
    const BATCH_SIZE = 100;

    /** Limits of the portal; longer values would get the whole entry rejected. */
    const MAX_FIELDS       = 200;
    const MAX_LABEL        = 200;
    const MAX_VALUE        = 20000;
    const MAX_FORM_NAME    = 200;
    const MAX_LANDING_PAGE = 2000;

    /** Rejected entries kept for display in the last run. */
    const MAX_REJECTED_SHOWN = 20;

    /** Field types never sent: display-only fields, and fields that do not belong in a lead. */
    const SKIPPED_TYPES = array( 'html', 'section', 'page', 'captcha', 'password', 'creditcard' );

    const ASSET_VERSION = '1.0.1';

    // ── Olymp_Tool contract ───────────────────────────────────────────────────

    public function get_id() {
        return 'lead-tracking';
    }

    public function get_menu_label() {
        return __( 'Lead Tracking', 'olymp-tools' );
    }

    public function get_page_title() {
        return __( 'Lead Tracking', 'olymp-tools' );
    }

    public function init() {
        add_action( self::CRON_HOOK, array( $this, 'run_scheduled_sync' ) );

        if ( is_admin() ) {
            add_action( 'admin_init', array( $this, 'update_schedule' ) );
            add_action( 'admin_init', array( $this, 'add_privacy_policy_content' ) );
            add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
            add_action( 'wp_ajax_' . self::AJAX_SYNC, array( $this, 'ajax_sync_now' ) );
        }
    }

    public function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $gf_active    = class_exists( 'GFAPI' );
        $settings     = $this->get_settings();
        $forms        = $gf_active ? $this->get_forms( $settings['excluded'] ) : array();
        $connected    = null !== Olymp_Tool_Portal_Settings::get_connection();
        $settings_url = Olymp_Tool_Portal_Settings::page_url();
        $last_run     = $this->get_last_run();
        $last_result  = null !== $last_run ? $this->describe_result( $last_run ) : '';
        $next_run     = wp_next_scheduled( self::CRON_HOOK );
        $window_days  = (int) ( self::WINDOW / DAY_IN_SECONDS );

        include __DIR__ . '/lead-tracking-page.php';
    }

    /**
     * Persist the selected forms and the fields left out (shared
     * olymp_portal_save AJAX endpoint) and start or stop the hourly sync
     * accordingly.
     *
     * The page posts the checked fields of every form it lists (fields[<form
     * ID>][], with listed_forms[] naming the forms, so a form with no field
     * checked is recognized); stored are the fields not checked. Fields added
     * to a form later are therefore sent until someone deselects them. Forms
     * not on the page keep their stored choice.
     */
    public function save() {
        check_ajax_referer( Olymp_Tools::NONCE, 'nonce' );

        $posted   = isset( $_POST['forms'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['forms'] ) ) : array();
        $listed   = isset( $_POST['listed_forms'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['listed_forms'] ) ) : array();
        $checked  = isset( $_POST['fields'] ) && is_array( $_POST['fields'] ) ? map_deep( wp_unslash( $_POST['fields'] ), 'absint' ) : array();
        $forms    = array();
        $excluded = $this->get_settings()['excluded'];

        if ( class_exists( 'GFAPI' ) ) {
            foreach ( array_unique( $posted ) as $form_id ) {
                if ( $form_id > 0 && GFAPI::get_form( $form_id ) ) {
                    $forms[] = $form_id;
                }
            }

            foreach ( array_unique( $listed ) as $form_id ) {
                $form = $form_id > 0 ? GFAPI::get_form( $form_id ) : false;
                if ( ! $form ) {
                    continue;
                }
                $sent = isset( $checked[ $form_id ] ) ? (array) $checked[ $form_id ] : array();
                $left = array();
                foreach ( $form['fields'] as $field ) {
                    if ( $this->is_sent( $field ) && ! in_array( (int) $field->id, $sent, true ) ) {
                        $left[] = (int) $field->id;
                    }
                }
                if ( empty( $left ) ) {
                    unset( $excluded[ $form_id ] );
                } else {
                    $excluded[ $form_id ] = $left;
                }
            }
        }

        update_option( self::OPT_SETTINGS, array( 'forms' => $forms, 'excluded' => $excluded ) );
        $this->update_schedule();

        return array( 'message' => __( 'Lead Tracking settings saved.', 'olymp-tools' ) );
    }

    // ── Settings ──────────────────────────────────────────────────────────────

    /**
     * @return array{forms: int[], excluded: array<int, int[]>} The selected
     *         forms, and per form ID the IDs of the fields not sent.
     */
    public function get_settings() {
        $saved    = get_option( self::OPT_SETTINGS, array() );
        $forms    = is_array( $saved ) && isset( $saved['forms'] ) && is_array( $saved['forms'] ) ? $saved['forms'] : array();
        $excluded = array();

        if ( is_array( $saved ) && isset( $saved['excluded'] ) && is_array( $saved['excluded'] ) ) {
            foreach ( $saved['excluded'] as $form_id => $field_ids ) {
                $field_ids = array_values( array_filter( array_map( 'absint', (array) $field_ids ) ) );
                if ( absint( $form_id ) > 0 && ! empty( $field_ids ) ) {
                    $excluded[ absint( $form_id ) ] = $field_ids;
                }
            }
        }

        return array(
            'forms'    => array_values( array_filter( array_map( 'absint', $forms ) ) ),
            'excluded' => $excluded,
        );
    }

    /**
     * @return array|null Result of the last sync (see sync()), null before the first one.
     */
    public function get_last_run() {
        $run = get_option( self::OPT_LAST_RUN, null );
        return is_array( $run ) ? $run : null;
    }

    /**
     * The hourly sync runs while at least one form is selected. Called on
     * admin_init too, so a lost event (e.g. after moving the site) comes back.
     */
    public function update_schedule() {
        $wanted = ! empty( $this->get_settings()['forms'] );
        $next   = wp_next_scheduled( self::CRON_HOOK );

        if ( $wanted && ! $next ) {
            wp_schedule_event( time() + MINUTE_IN_SECONDS, 'hourly', self::CRON_HOOK );
        } elseif ( ! $wanted && $next ) {
            wp_clear_scheduled_hook( self::CRON_HOOK );
        }
    }

    // ── Sync ──────────────────────────────────────────────────────────────────

    /**
     * WP-Cron: send the entries of the last WINDOW.
     */
    public function run_scheduled_sync() {
        $this->sync( wp_date( 'Y-m-d H:i:s', time() - self::WINDOW ), 'scheduled' );
    }

    /**
     * AJAX "Sync now": send all entries from the chosen date (site time zone).
     */
    public function ajax_sync_now() {
        check_ajax_referer( Olymp_Tools::NONCE, 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized', 'olymp-tools' ) ), 403 );
        }

        $from = isset( $_POST['from'] ) ? sanitize_text_field( wp_unslash( $_POST['from'] ) ) : '';
        $date = DateTime::createFromFormat( '!Y-m-d', $from, wp_timezone() );
        if ( ! $date || $date->format( 'Y-m-d' ) !== $from ) {
            wp_send_json_error( array( 'message' => __( 'Choose a valid date.', 'olymp-tools' ) ) );
        }

        $run = $this->sync( $from . ' 00:00:00', 'manual' );
        if ( is_wp_error( $run ) ) {
            wp_send_json_error( array( 'message' => $run->get_error_message() ) );
        }

        if ( null !== $run['error'] ) {
            wp_send_json_error( array( 'message' => $this->describe_result( $run ) ) );
        }

        wp_send_json_success( array( 'message' => $this->describe_result( $run ) ) );
    }

    /**
     * Send all active entries of the selected forms submitted since $from and
     * store the result as the last run.
     *
     * @param string $from    'Y-m-d H:i:s' in the site's time zone (Gravity Forms converts it to UTC).
     * @param string $trigger 'scheduled' or 'manual'.
     * @return array|WP_Error The run: array{time: int, trigger: string, from: string, sent: int,
     *                        created: int, existing: int, rejected: array, rejected_count: int,
     *                        error: string|null}; WP_Error while another sync is running.
     */
    public function sync( $from, $trigger ) {
        if ( get_transient( self::LOCK ) ) {
            return new WP_Error( 'locked', __( 'A sync is already running. Try again in a few minutes.', 'olymp-tools' ) );
        }
        set_transient( self::LOCK, time(), self::LOCK_TTL );

        $run = array(
            'time'           => time(),
            'trigger'        => $trigger,
            'from'           => $from,
            'sent'           => 0,
            'created'        => 0,
            'existing'       => 0,
            'rejected'       => array(),
            'rejected_count' => 0,
            'error'          => null,
        );

        try {
            $error = $this->send_entries( $from, $run );
            if ( is_wp_error( $error ) ) {
                $run['error'] = $error->get_error_message();
            }
        } finally {
            delete_transient( self::LOCK );
        }

        update_option( self::OPT_LAST_RUN, $run, false );

        return $run;
    }

    /**
     * Read the entries form by form, page by page, and send them in packages.
     * Stops at the first failed request; the next run sends everything again.
     *
     * @param string $from
     * @param array  $run  Counters, updated in place.
     * @return true|WP_Error
     */
    private function send_entries( $from, &$run ) {
        if ( ! class_exists( 'GFAPI' ) ) {
            return new WP_Error( 'no_gravity_forms', __( 'Gravity Forms is not active.', 'olymp-tools' ) );
        }

        $settings = $this->get_settings();
        $form_ids = $settings['forms'];
        if ( empty( $form_ids ) ) {
            return new WP_Error( 'no_forms', __( 'No form is selected.', 'olymp-tools' ) );
        }

        if ( null === Olymp_Tool_Portal_Settings::get_connection() ) {
            return new WP_Error( 'not_configured', __( 'The connection to the Olymp Portal is not set up: enter the address and the API key under Olymp Portal > Settings.', 'olymp-tools' ) );
        }

        $criteria = array(
            'status'     => 'active',
            'start_date' => $from,
        );
        $sorting  = array(
            'key'        => 'date_created',
            'direction'  => 'ASC',
            'is_numeric' => false,
        );
        $batch    = array();

        foreach ( $form_ids as $form_id ) {
            $form = GFAPI::get_form( $form_id );
            if ( ! $form ) {
                continue; // Deleted since it was selected.
            }
            $excluded = isset( $settings['excluded'][ $form_id ] ) ? $settings['excluded'][ $form_id ] : array();

            $offset = 0;
            do {
                $entries = GFAPI::get_entries( $form_id, $criteria, $sorting, array( 'offset' => $offset, 'page_size' => self::BATCH_SIZE ) );
                if ( is_wp_error( $entries ) ) {
                    return $entries;
                }

                foreach ( $entries as $entry ) {
                    $batch[] = $this->entry_payload( $form, $entry, $excluded );
                    if ( count( $batch ) === self::BATCH_SIZE ) {
                        $sent = $this->send_batch( $batch, $run );
                        if ( is_wp_error( $sent ) ) {
                            return $sent;
                        }
                        $batch = array();
                    }
                }

                $offset += self::BATCH_SIZE;
            } while ( count( $entries ) === self::BATCH_SIZE );
        }

        return empty( $batch ) ? true : $this->send_batch( $batch, $run );
    }

    /**
     * @param array $batch Entry payloads.
     * @param array $run   Counters, updated in place.
     * @return true|WP_Error
     */
    private function send_batch( $batch, &$run ) {
        $response = Olymp_Tools_Portal_Client::post(
            self::ENDPOINT,
            array(
                'domain'  => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
                'entries' => $batch,
            )
        );
        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $rejected = isset( $response['rejected'] ) && is_array( $response['rejected'] ) ? $response['rejected'] : array();

        $run['sent']           += count( $batch );
        $run['created']        += isset( $response['created'] ) ? (int) $response['created'] : 0;
        $run['existing']       += isset( $response['existing'] ) ? (int) $response['existing'] : 0;
        $run['rejected_count'] += count( $rejected );

        foreach ( $rejected as $item ) {
            if ( count( $run['rejected'] ) >= self::MAX_REJECTED_SHOWN ) {
                break;
            }
            $run['rejected'][] = array(
                'entry_id' => isset( $item['entry_id'] ) && is_scalar( $item['entry_id'] ) ? (string) $item['entry_id'] : '',
                'error'    => isset( $item['error'] ) && is_string( $item['error'] ) ? $item['error'] : '',
            );
        }

        return true;
    }

    // ── Entries ───────────────────────────────────────────────────────────────

    /**
     * One entry as the portal expects it.
     *
     * @param array $form
     * @param array $entry
     * @param int[] $excluded IDs of the fields deselected on the tool's page.
     * @return array
     */
    private function entry_payload( $form, $entry, $excluded = array() ) {
        $fields = array();
        foreach ( $form['fields'] as $field ) {
            if ( ! $this->is_sent( $field, $excluded ) ) {
                continue;
            }

            $value = $this->field_value( $field, $entry );
            if ( '' === $value ) {
                continue;
            }

            $fields[] = array(
                'label' => $this->truncate( $this->field_label( $field ), self::MAX_LABEL ),
                'type'  => $field->get_input_type(),
                'value' => $this->truncate( $value, self::MAX_VALUE ),
            );
            if ( count( $fields ) === self::MAX_FIELDS ) {
                break;
            }
        }

        $payload = array(
            'entry_id'    => (string) $entry['id'],
            'received_at' => str_replace( ' ', 'T', $entry['date_created'] ) . 'Z', // date_created is UTC
            'form_name'   => $this->truncate( (string) $form['title'], self::MAX_FORM_NAME ),
            'fields'      => $fields,
        );

        if ( ! empty( $entry['source_url'] ) ) {
            $payload['landing_page'] = $this->truncate( (string) $entry['source_url'], self::MAX_LANDING_PAGE );
        }

        return $payload;
    }

    /**
     * @param GF_Field $field
     * @param int[]    $excluded IDs of the fields deselected on the tool's page.
     * @return bool Whether the field's value is sent.
     */
    private function is_sent( $field, $excluded = array() ) {
        return ! in_array( $field->type, self::SKIPPED_TYPES, true ) && ! in_array( (int) $field->id, $excluded, true );
    }

    /**
     * The field's value as plain text, as Gravity Forms exports it (e.g. the
     * parts of a name joined, checked boxes comma-separated). Uploads: only the
     * file names.
     *
     * @param GF_Field $field
     * @param array    $entry
     * @return string
     */
    private function field_value( $field, $entry ) {
        if ( 'fileupload' === $field->type ) {
            $raw   = (string) rgar( $entry, (string) $field->id );
            $urls  = ! empty( $field->multipleFiles ) ? json_decode( $raw, true ) : array( $raw );
            $names = array();
            foreach ( is_array( $urls ) ? $urls : array() as $url ) {
                $path = wp_parse_url( (string) $url, PHP_URL_PATH );
                if ( $path ) {
                    $names[] = wp_basename( $path );
                }
            }
            return implode( ', ', $names );
        }

        $value = (string) $field->get_value_export( $entry, (string) $field->id, true );
        if ( ! empty( $field->useRichTextEditor ) ) {
            $value = wp_strip_all_tags( $value );
        }

        return trim( $value );
    }

    /**
     * @param GF_Field $field
     * @return string Label, else admin label, else "Field <id>".
     */
    private function field_label( $field ) {
        foreach ( array( 'label', 'adminLabel' ) as $property ) {
            $label = isset( $field->$property ) ? trim( wp_strip_all_tags( (string) $field->$property ) ) : '';
            if ( '' !== $label ) {
                return $label;
            }
        }
        /* translators: %d: field ID */
        return sprintf( __( 'Field %d', 'olymp-tools' ), $field->id );
    }

    /**
     * @param string $text
     * @param int    $max Characters.
     * @return string
     */
    private function truncate( $text, $max ) {
        return mb_strlen( $text ) > $max ? mb_substr( $text, 0, $max - 1 ) . '…' : $text;
    }

    // ── Admin page data ───────────────────────────────────────────────────────

    /**
     * All forms (not in the trash) for the page, with entry count and the
     * fields as the portal will file them.
     *
     * @param array<int, int[]> $excluded Per form ID the fields deselected (see get_settings()).
     * @return array[] array{id, title, is_active, entries, fields: array[] (see describe_fields()),
     *                 field_count: int, sent_count: int}
     */
    private function get_forms( $excluded ) {
        $forms = array();
        foreach ( GFAPI::get_forms( null, false, 'title' ) as $form ) {
            $fields  = $this->describe_fields( $form, isset( $excluded[ (int) $form['id'] ] ) ? $excluded[ (int) $form['id'] ] : array() );
            $choices = wp_list_filter( $fields, array( 'kind' => 'field', 'sendable' => true ) );
            $forms[] = array(
                'id'          => (int) $form['id'],
                'title'       => (string) $form['title'],
                'is_active'   => ! empty( $form['is_active'] ),
                'entries'     => (int) GFAPI::count_entries( $form['id'], array( 'status' => 'active' ) ),
                'fields'      => $fields,
                'field_count' => count( $choices ),
                'sent_count'  => count( wp_list_filter( $choices, array( 'sent' => true ) ) ),
            );
        }
        return $forms;
    }

    /**
     * The form's fields in order, for choosing which ones are sent: where each
     * sent field ends up in the portal (the first name, email, phone and
     * paragraph field sent in its own column, as the portal maps them, every
     * other one as a further detail), with page breaks and sections as
     * headings to find one's way in a long form. HTML blocks are left out.
     *
     * @param array $form
     * @param int[] $excluded IDs of the fields deselected on the tool's page.
     * @return array[] array{kind: 'page'|'section', label: string} or
     *                 array{kind: 'field', id: int, label: string, sendable: bool, sent: bool, target: string}
     */
    private function describe_fields( $form, $excluded = array() ) {
        $columns = array(
            'name'     => __( 'Name', 'olymp-tools' ),
            'email'    => __( 'Email', 'olymp-tools' ),
            'phone'    => __( 'Phone', 'olymp-tools' ),
            'textarea' => __( 'Message', 'olymp-tools' ),
        );
        $taken   = array();
        $rows    = array();
        $pages   = isset( $form['pagination']['pages'] ) && is_array( $form['pagination']['pages'] ) ? $form['pagination']['pages'] : array();
        $page    = 1;

        if ( ! empty( wp_list_filter( $form['fields'], array( 'type' => 'page' ) ) ) ) {
            $rows[] = $this->page_heading( $page, $pages );
        }

        foreach ( $form['fields'] as $field ) {
            if ( 'page' === $field->type ) {
                $rows[] = $this->page_heading( ++$page, $pages );
                continue;
            }
            if ( 'section' === $field->type ) {
                $label = trim( wp_strip_all_tags( (string) $field->label ) );
                if ( '' !== $label ) {
                    $rows[] = array( 'kind' => 'section', 'label' => $label );
                }
                continue;
            }
            if ( 'html' === $field->type ) {
                continue; // Display only, nothing to choose.
            }

            $type     = $field->get_input_type();
            $sendable = $this->is_sent( $field );
            $sent     = $sendable && $this->is_sent( $field, $excluded );

            if ( ! $sendable ) {
                $target = __( 'never sent', 'olymp-tools' );
            } elseif ( ! $sent ) {
                $target = __( 'not sent', 'olymp-tools' );
            } elseif ( isset( $columns[ $type ] ) && ! isset( $taken[ $type ] ) ) {
                $taken[ $type ] = true;
                $target         = $columns[ $type ];
            } else {
                $target = __( 'further detail', 'olymp-tools' );
            }

            $rows[] = array(
                'kind'     => 'field',
                'id'       => (int) $field->id,
                'label'    => $this->field_label( $field ),
                'sendable' => $sendable,
                'sent'     => $sent,
                'target'   => $target,
            );
        }

        return $rows;
    }

    /**
     * @param int      $number Page number, from 1.
     * @param string[] $names  Page names as set in the form's pagination settings.
     * @return array{kind: 'page', label: string} E.g. "Page 2: Your project".
     */
    private function page_heading( $number, $names ) {
        /* translators: %d: page number of a multi-page form */
        $label = sprintf( __( 'Page %d', 'olymp-tools' ), $number );
        $name  = isset( $names[ $number - 1 ] ) ? trim( wp_strip_all_tags( (string) $names[ $number - 1 ] ) ) : '';

        return array(
            'kind'  => 'page',
            'label' => '' !== $name ? $label . ': ' . $name : $label,
        );
    }

    /**
     * One line about a run for the admin, e.g. "12 entries sent: 2 new, 10
     * already in the portal."
     *
     * @param array $run
     * @return string
     */
    private function describe_result( $run ) {
        $result = sprintf(
            /* translators: 1: number of entries sent, 2: new leads, 3: entries the portal already had */
            _n( '%1$d entry sent: %2$d new, %3$d already in the portal.', '%1$d entries sent: %2$d new, %3$d already in the portal.', $run['sent'], 'olymp-tools' ),
            $run['sent'],
            $run['created'],
            $run['existing']
        );

        if ( $run['rejected_count'] > 0 ) {
            $result .= ' ' . sprintf(
                /* translators: %d: number of rejected entries */
                _n( '%d entry rejected.', '%d entries rejected.', $run['rejected_count'], 'olymp-tools' ),
                $run['rejected_count']
            );
        }

        if ( null !== $run['error'] ) {
            $result = ( $run['sent'] > 0 ? $result . ' ' : '' ) . sprintf(
                /* translators: %s: error message */
                __( 'Stopped: %s', 'olymp-tools' ),
                $run['error']
            );
        }

        return $result;
    }

    // ── Admin assets, privacy ─────────────────────────────────────────────────

    /**
     * The "Sync now" script on the tool's page.
     *
     * @param string $hook Current admin page hook suffix.
     */
    public function enqueue_admin_assets( $hook ) {
        if ( false === strpos( (string) $hook, Olymp_Tools::PORTAL_MENU_SLUG . '-' . $this->get_id() ) ) {
            return;
        }

        wp_enqueue_script(
            'olymp-tools-leads',
            plugins_url( 'assets/lead-tracking.js', __FILE__ ),
            array( 'jquery', 'olymp-tools' ),
            self::ASSET_VERSION,
            true
        );

        wp_localize_script( 'olymp-tools-leads', 'olympLeads', array(
            'action'  => self::AJAX_SYNC,
            'syncing' => __( 'Syncing… this can take a moment.', 'olymp-tools' ),
            'failed'  => __( 'The sync failed.', 'olymp-tools' ),
        ) );
    }

    /**
     * Suggested text for the site's privacy policy (Settings > Privacy), while
     * at least one form is selected.
     */
    public function add_privacy_policy_content() {
        if ( ! function_exists( 'wp_add_privacy_policy_content' ) || empty( $this->get_settings()['forms'] ) ) {
            return;
        }

        $content = '<p class="privacy-policy-tutorial">'
            . esc_html__( 'Olymp Tools sends the entries of the contact forms selected under Olymp Portal > Lead Tracking to the Olymp Portal of the web agency Olymp Agency.', 'olymp-tools' )
            . '</p><p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'olymp-tools' ) . ' </strong>'
            . esc_html__( 'When you send us an inquiry through a contact form on this website, the data you enter (for example your name, email address, phone number and message), the time of submission and the page you sent it from are also transmitted to the customer portal of our web agency, Olymp Agency, which processes them on our behalf. We use the portal to keep track of inquiries and to evaluate which of them lead to an order.', 'olymp-tools' )
            . '</p>';

        wp_add_privacy_policy_content( 'Olymp Tools', wp_kses_post( $content ) );
    }
}
