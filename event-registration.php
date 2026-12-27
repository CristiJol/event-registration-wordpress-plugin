<?php
/**
 * Plugin Name: Event Registration (Portfolio Project)
 * Description: Simple, secure event registration form via shortcode: [event_registration event="My Event"]
 * Version: 1.0.0
 * Author: Cristian Joltea
 */

if (!defined('ABSPATH')) {
    exit; // No direct access.
}

/**
 * Register a private post type to store registrations.
 */
add_action('init', function () {
    register_post_type('event_registration', [
        'labels' => [
            'name'          => 'Event Registrations',
            'singular_name' => 'Event Registration',
        ],
        'public'       => false,
        'show_ui'      => true,
        'show_in_menu' => true,
        'supports'     => ['title'],
        'capability_type' => 'post',
        'map_meta_cap' => true,
    ]);
});

/**
 * Shortcode: [event_registration event="Congress 2026"]
 */
add_shortcode('event_registration', function ($atts) {
    $atts = shortcode_atts(['event' => 'Event'], $atts, 'event_registration');
    $event = sanitize_text_field($atts['event']);
    $message = '';

    if (isset($_POST['er_submit'])) {
        // Security: verify nonce before processing anything.
        if (!isset($_POST['er_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['er_nonce'])), 'er_register')) {
            $message = 'Security check failed. Please try again.';
        } else {
            $name  = isset($_POST['er_name']) ? sanitize_text_field(wp_unslash($_POST['er_name'])) : '';
            $email = isset($_POST['er_email']) ? sanitize_email(wp_unslash($_POST['er_email'])) : '';

            if ($name === '' || !is_email($email)) {
                $message = 'Please enter a valid name and email address.';
            } else {
                $post_id = wp_insert_post([
                    'post_type'   => 'event_registration',
                    'post_status' => 'publish',
                    'post_title'  => $name . ' — ' . $event,
                ]);

                if ($post_id && !is_wp_error($post_id)) {
                    update_post_meta($post_id, '_er_email', $email);
                    update_post_meta($post_id, '_er_event', $event);
                    $message = 'Thank you! Your registration for ' . esc_html($event) . ' was received.';
                } else {
                    $message = 'Something went wrong. Please try again later.';
                }
            }
        }
    }

    ob_start();
    if ($message !== '') {
        echo '<p class="er-message">' . esc_html($message) . '</p>';
    }
    ?>
    <form method="post" class="er-form">
        <?php wp_nonce_field('er_register', 'er_nonce'); ?>
        <p>
            <label for="er_name">Full name</label><br>
            <input type="text" id="er_name" name="er_name" required>
        </p>
        <p>
            <label for="er_email">Email</label><br>
            <input type="email" id="er_email" name="er_email" required>
        </p>
        <p><button type="submit" name="er_submit" value="1">Register for <?php echo esc_html($event); ?></button></p>
    </form>
    <?php
    return ob_get_clean();
});

/**
 * Show email + event columns in the admin list.
 */
add_filter('manage_event_registration_posts_columns', function ($columns) {
    $columns['er_email'] = 'Email';
    $columns['er_event'] = 'Event';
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
