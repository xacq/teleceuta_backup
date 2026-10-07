<?php
/**
 * Handles plugin deactivation.
 *
 * @package WebhookPublisher
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Webhook_Publisher_Deactivator
 */
class Webhook_Publisher_Deactivator {

    /**
     * Deactivation callback.
     * Called when the plugin is deactivated.
     */
    public static function deactivate() {
        // Check user capabilities
        if ( ! current_user_can( 'activate_plugins' ) ) {
            return;
        }

        // Decide whether to remove or keep plugin data
        // delete_option( 'wp_webhook_publisher_logs' );
        // delete_option( 'wp_webhook_publisher_url' );
        // flush_rewrite_rules();
    }
}
