<?php
/**
 * Runs when the plugin is deleted from wp-admin.
 * Removes plugin settings. Registrations are kept on purpose:
 * deleting participant data should be a deliberate decision, not a side effect.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('er_settings');
