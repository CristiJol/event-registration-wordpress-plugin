<?php
/**
 * Plugin Name: Event Registration (Portfolio Project)
 * Description: Secure event registration form via shortcode, with seat limits, confirmation emails, CSV export and a settings page.
 * Version: 2.0.0
 * Author: Cristian Joltea
 * Text Domain: event-registration
 */

if (!defined('ABSPATH')) {
    exit; // No direct access.
}

define('ER_VERSION', '2.0.0');
define('ER_OPTION', 'er_settings');

/**
 * Default settings, merged with the saved option.
 */
function er_get_settings() {
    $defaults = [
        'admin_email'        => get_option('admin_email'),
        'send_confirmation'  => 1,
        'notify_admin'       => 1,
        'default_capacity'   => 0, // 0 = unlimited
    ];
    $saved = get_option(ER_OPTION, []);
    return wp_parse_args(is_array($saved) ? $saved : [], $defaults);
}

/**
 * Register a private post type to store registrations.
 */
add_action('init', function () {
    register_post_type('event_registration', [
        'labels' => [
            'name'          => __('Event Registrations', 'event-registration'),
            'singular_name' => __('Event Registration', 'event-registration'),
        ],
        'public'          => false,
        'show_ui'         => true,
        'show_in_menu'    => true,
        'supports'        => ['title'],
        'capability_type' => 'post',
        'map_meta_cap'    => true,
        'menu_icon'       => 'dashicons-tickets-alt',
    ]);
});

/**
 * Front-end stylesheet, enqueued only when the shortcode is rendered.
 */
add_action('wp_enqueue_scripts', function () {
    wp_register_style(
        'er-form',
        plugins_url('assets/er.css', __FILE__),
        [],
        ER_VERSION
    );
});

/**
 * Count registrations for one event.
 */
function er_count_registrations($event) {
    $query = new WP_Query([
        'post_type'      => 'event_registration',
        'post_status'    => 'publish',
        'posts_per_page' => 1,
        'fields'         => 'ids',
        'meta_query'     => [[
            'key'   => '_er_event',
            'value' => $event,
        ]],
    ]);
    return (int) $query->found_posts;
}

/**
 * Has this email already registered for this event?
 */
function er_email_already_registered($event, $email) {
    $query = new WP_Query([
        'post_type'      => 'event_registration',
        'post_status'    => 'publish',
        'posts_per_page' => 1,
        'fields'         => 'ids',
        'meta_query'     => [
            'relation' => 'AND',
            ['key' => '_er_event', 'value' => $event],
            ['key' => '_er_email', 'value' => $email],
        ],
    ]);
    return $query->found_posts > 0;
}

/**
 * Send the confirmation email to the participant and/or the admin.
 */
function er_send_emails($name, $email, $event) {
    $settings = er_get_settings();
    $site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);

    if (!empty($settings['send_confirmation'])) {
        $subject = sprintf(
            /* translators: %s: event name */
            __('Registration confirmed: %s', 'event-registration'),
            $event
        );
        $body = sprintf(
            /* translators: 1: participant name, 2: event name, 3: site name */
            __("Hello %1\$s,\n\nYour registration for %2\$s has been received.\nWe look forward to seeing you!\n\n— %3\$s", 'event-registration'),
            $name,
            $event,
            $site
        );
        wp_mail($email, $subject, $body);
    }

    if (!empty($settings['notify_admin']) && is_email($settings['admin_email'])) {
        $subject = sprintf(
            /* translators: %s: event name */
            __('New registration: %s', 'event-registration'),
            $event
        );
        $body = sprintf(
            /* translators: 1: participant name, 2: participant email, 3: event name */
            __("New registration received.\n\nName: %1\$s\nEmail: %2\$s\nEvent: %3\$s", 'event-registration'),
            $name,
            $email,
            $event
        );
        wp_mail($settings['admin_email'], $subject, $body);
    }
}

/**
 * Shortcode: [event_registration event="Congress 2026" capacity="100"]
 * capacity="0" (or omitted, with no default in settings) means unlimited.
 */
add_shortcode('event_registration', function ($atts) {
    $settings = er_get_settings();
    $atts = shortcode_atts([
        'event'    => 'Event',
        'capacity' => (string) $settings['default_capacity'],
    ], $atts, 'event_registration');

    $event    = sanitize_text_field($atts['event']);
    $capacity = max(0, (int) $atts['capacity']);
    $message  = '';
    $is_error = false;

    wp_enqueue_style('er-form');

    if (isset($_POST['er_submit'])) {
        if (!isset($_POST['er_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['er_nonce'])), 'er_register')) {
            $message  = __('Security check failed. Please try again.', 'event-registration');
            $is_error = true;
        } elseif (!empty($_POST['er_website'])) {
            // Honeypot filled in: almost certainly a bot. Pretend success.
            $message = __('Thank you! Your registration was received.', 'event-registration');
        } else {
            $name  = isset($_POST['er_name']) ? sanitize_text_field(wp_unslash($_POST['er_name'])) : '';
            $email = isset($_POST['er_email']) ? sanitize_email(wp_unslash($_POST['er_email'])) : '';

            if ($name === '' || !is_email($email)) {
                $message  = __('Please enter a valid name and email address.', 'event-registration');
                $is_error = true;
            } elseif (er_email_already_registered($event, $email)) {
                $message  = __('This email address is already registered for this event.', 'event-registration');
                $is_error = true;
            } elseif ($capacity > 0 && er_count_registrations($event) >= $capacity) {
                $message  = __('Sorry, this event is fully booked.', 'event-registration');
                $is_error = true;
            } else {
                $post_id = wp_insert_post([
                    'post_type'   => 'event_registration',
                    'post_status' => 'publish',
                    'post_title'  => $name . ' — ' . $event,
                ]);

                if ($post_id && !is_wp_error($post_id)) {
                    update_post_meta($post_id, '_er_email', $email);
                    update_post_meta($post_id, '_er_event', $event);
                    er_send_emails($name, $email, $event);
                    $message = sprintf(
                        /* translators: %s: event name */
                        __('Thank you! Your registration for %s was received. A confirmation email is on its way.', 'event-registration'),
                        $event
                    );
                } else {
                    $message  = __('Something went wrong. Please try again later.', 'event-registration');
                    $is_error = true;
                }
            }
        }
    }

    $registered = er_count_registrations($event);
    $sold_out   = $capacity > 0 && $registered >= $capacity;

    ob_start();
    if ($message !== '') {
        printf(
            '<p class="er-message %s">%s</p>',
            $is_error ? 'er-message--error' : 'er-message--success',
            esc_html($message)
        );
    }

    if ($sold_out) {
        echo '<p class="er-sold-out">' . esc_html__('This event is fully booked.', 'event-registration') . '</p>';
        return ob_get_clean();
    }
    ?>
    <form method="post" class="er-form">
        <?php wp_nonce_field('er_register', 'er_nonce'); ?>
        <p class="er-field">
            <label for="er_name"><?php esc_html_e('Full name', 'event-registration'); ?></label>
            <input type="text" id="er_name" name="er_name" required>
        </p>
        <p class="er-field">
            <label for="er_email"><?php esc_html_e('Email', 'event-registration'); ?></label>
            <input type="email" id="er_email" name="er_email" required>
        </p>
        <p class="er-honeypot" aria-hidden="true">
            <label>Website <input type="text" name="er_website" tabindex="-1" autocomplete="off"></label>
        </p>
        <?php if ($capacity > 0) : ?>
            <p class="er-seats">
                <?php
                printf(
                    /* translators: %d: number of seats left */
                    esc_html(_n('%d seat left', '%d seats left', $capacity - $registered, 'event-registration')),
                    (int) ($capacity - $registered)
                );
                ?>
            </p>
        <?php endif; ?>
        <p>
            <button type="submit" name="er_submit" value="1">
                <?php
                printf(
                    /* translators: %s: event name */
                    esc_html__('Register for %s', 'event-registration'),
                    esc_html($event)
                );
                ?>
            </button>
        </p>
    </form>
    <?php
    return ob_get_clean();
});

/**
 * Admin list columns: email + event.
 */
add_filter('manage_event_registration_posts_columns', function ($columns) {
    $columns['er_email'] = __('Email', 'event-registration');
    $columns['er_event'] = __('Event', 'event-registration');
    return $columns;
});

add_action('manage_event_registration_posts_custom_column', function ($column, $post_id) {
    if ($column === 'er_email') {
        echo esc_html(get_post_meta($post_id, '_er_email', true));
    }
    if ($column === 'er_event') {
        echo esc_html(get_post_meta($post_id, '_er_event', true));
    }
}, 10, 2);

/**
 * Settings page under the Event Registrations menu.
 */
add_action('admin_menu', function () {
    add_submenu_page(
        'edit.php?post_type=event_registration',
        __('Event Registration Settings', 'event-registration'),
        __('Settings & Export', 'event-registration'),
        'manage_options',
        'er-settings',
        'er_render_settings_page'
    );
});

add_action('admin_init', function () {
    register_setting('er_settings_group', ER_OPTION, [
        'sanitize_callback' => 'er_sanitize_settings',
    ]);
});

function er_sanitize_settings($input) {
    $settings = er_get_settings();
    if (isset($input['admin_email'])) {
        $email = sanitize_email($input['admin_email']);
        if (is_email($email)) {
            $settings['admin_email'] = $email;
        }
    }
    $settings['send_confirmation'] = !empty($input['send_confirmation']) ? 1 : 0;
    $settings['notify_admin']      = !empty($input['notify_admin']) ? 1 : 0;
    $settings['default_capacity']  = isset($input['default_capacity'])
        ? max(0, (int) $input['default_capacity'])
        : 0;
    return $settings;
}

function er_render_settings_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    $settings = er_get_settings();
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('Event Registration Settings', 'event-registration'); ?></h1>
        <form method="post" action="options.php">
            <?php settings_fields('er_settings_group'); ?>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="er_admin_email"><?php esc_html_e('Admin notification email', 'event-registration'); ?></label></th>
                    <td><input type="email" id="er_admin_email" class="regular-text"
                               name="<?php echo esc_attr(ER_OPTION); ?>[admin_email]"
                               value="<?php echo esc_attr($settings['admin_email']); ?>"></td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e('Emails', 'event-registration'); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="<?php echo esc_attr(ER_OPTION); ?>[send_confirmation]" value="1"
                                <?php checked($settings['send_confirmation']); ?>>
                            <?php esc_html_e('Send a confirmation email to participants', 'event-registration'); ?>
                        </label><br>
                        <label>
                            <input type="checkbox" name="<?php echo esc_attr(ER_OPTION); ?>[notify_admin]" value="1"
                                <?php checked($settings['notify_admin']); ?>>
                            <?php esc_html_e('Notify the admin about new registrations', 'event-registration'); ?>
                        </label>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="er_default_capacity"><?php esc_html_e('Default seat limit', 'event-registration'); ?></label></th>
                    <td>
                        <input type="number" id="er_default_capacity" min="0"
                               name="<?php echo esc_attr(ER_OPTION); ?>[default_capacity]"
                               value="<?php echo esc_attr($settings['default_capacity']); ?>">
                        <p class="description"><?php esc_html_e('0 means unlimited. Can be overridden per shortcode with capacity="…".', 'event-registration'); ?></p>
                    </td>
                </tr>
            </table>
            <?php submit_button(); ?>
        </form>

        <h2><?php esc_html_e('Export participants', 'event-registration'); ?></h2>
        <p><?php esc_html_e('Download all registrations as a CSV file (name, email, event, date).', 'event-registration'); ?></p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="er_export_csv">
            <?php wp_nonce_field('er_export_csv'); ?>
            <?php submit_button(__('Download CSV', 'event-registration'), 'secondary', 'submit', false); ?>
        </form>
    </div>
    <?php
}

/**
 * CSV export, protected by capability check + nonce.
 */
add_action('admin_post_er_export_csv', function () {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have permission to do this.', 'event-registration'));
    }
    check_admin_referer('er_export_csv');

    $registrations = get_posts([
        'post_type'      => 'event_registration',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => 'date',
        'order'          => 'ASC',
    ]);

    nocache_headers();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=event-registrations-' . gmdate('Y-m-d') . '.csv');

    $output = fopen('php://output', 'w');
    // UTF-8 BOM so Excel displays Romanian diacritics correctly.
    fwrite($output, "\xEF\xBB\xBF");
    fputcsv($output, ['Name', 'Email', 'Event', 'Registered on']);

    foreach ($registrations as $registration) {
        $event = get_post_meta($registration->ID, '_er_event', true);
        $name  = $registration->post_title;
        $suffix = ' — ' . $event;
        if ($event !== '' && substr($name, -strlen($suffix)) === $suffix) {
            $name = substr($name, 0, -strlen($suffix));
        }
        fputcsv($output, [
            $name,
            get_post_meta($registration->ID, '_er_email', true),
            $event,
            $registration->post_date,
        ]);
    }

    fclose($output);
    exit;
});
