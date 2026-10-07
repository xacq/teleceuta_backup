<?php
/**
 * Handles plugin activation.
 *
 * @package WebhookPublisher
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Webhook_Publisher_Activator
 */
class Webhook_Publisher_Activator {

    /**
     * Activation callback.
     * Called when the plugin is activated.
     */
    public static function activate() {
        // Check user capabilities
        if ( ! current_user_can( 'activate_plugins' ) ) {
            return;
        }

        // Initialize empty logs if not existing.
        if ( false === get_option( 'wp_webhook_publisher_logs' ) ) {
            update_option( 'wp_webhook_publisher_logs', [] );
        }

        // You may also want to flush rewrite rules, set initial plugin options, etc.
        // flush_rewrite_rules();
    }
}
