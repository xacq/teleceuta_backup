<?php
/**
 * Plugin Name: Post published webhook
 * Plugin URI:  https://maistik.studio
 * Description: Sends post data via a webhook on each publish. Adds a settings page with config and logs tabs.
 * Version:     1.1.0
 * Author:      Maistik Studio
 * Author URI:  https://maistik.studio
 * License:     GPLv2 or later
 * Text Domain: webhook-publisher
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Define plugin constants (optional, but helpful).
define( 'WEBHOOK_PUBLISHER_VERSION', '1.1.0' );
define( 'WEBHOOK_PUBLISHER_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WEBHOOK_PUBLISHER_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// Include core plugin classes.
require_once WEBHOOK_PUBLISHER_PLUGIN_DIR . 'includes/class-webhook-publisher-activator.php';
require_once WEBHOOK_PUBLISHER_PLUGIN_DIR . 'includes/class-webhook-publisher-deactivator.php';
require_once WEBHOOK_PUBLISHER_PLUGIN_DIR . 'includes/class-webhook-publisher-admin.php';
require_once WEBHOOK_PUBLISHER_PLUGIN_DIR . 'includes/class-webhook-publisher.php';

/**
 * Activation/Deactivation hooks
 */
register_activation_hook( __FILE__, [ 'Webhook_Publisher_Activator', 'activate' ] );
register_deactivation_hook( __FILE__, [ 'Webhook_Publisher_Deactivator', 'deactivate' ] );

/**
 * Initialize the plugin.
 */
function run_webhook_publisher() {
    // Main plugin class
    $plugin = new Webhook_Publisher();
    // Admin class
    $plugin_admin = new Webhook_Publisher_Admin( $plugin );
    
    // Run any code needed on every page load.
    $plugin->run();

    // Initialize admin functionality (hooks, etc.).
    $plugin_admin->run();
}
run_webhook_publisher();
