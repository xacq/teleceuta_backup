<?php
/**
 * Admin functionality for the Webhook Publisher plugin
 *
 * @package WebhookPublisher
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Webhook_Publisher_Admin
 * Handles all admin-related functionality (settings page, logs, etc.).
 */
class Webhook_Publisher_Admin {

    /**
     * Reference to the main plugin object.
     *
     * @var Webhook_Publisher
     */
    private $plugin;

    /**
     * Constructor
     *
     * @param Webhook_Publisher $plugin Main plugin instance.
     */
    public function __construct( $plugin ) {
        $this->plugin = $plugin;
    }

    /**
     * Initialize admin hooks.
     */
    public function run() {
        // Create plugin's admin menu.
        add_action( 'admin_menu', [ $this, 'add_admin_menu' ] );

        // Handle saving the webhook URL form.
        add_action( 'admin_init', [ $this, 'handle_save_webhook_url' ] );
    }

    /**
     * Register the submenu page under "Settings" in WordPress admin.
     */
    public function add_admin_menu() {
        add_options_page(
            esc_html__( 'Webhook Publisher Settings', 'webhook-publisher' ),
            esc_html__( 'Webhook Publisher', 'webhook-publisher' ),
            'manage_options',
            'webhook-publisher',
            [ $this, 'render_admin_page' ]
        );
    }

    /**
     * Render the main plugin admin page with tabs.
     */
    public function render_admin_page() {
        // Check capabilities.
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'webhook-publisher' ) );
        }

        // Determine active tab.
        $active_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'config';
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Webhook Publisher', 'webhook-publisher' ); ?></h1>
            <h2 class="nav-tab-wrapper">
                <a href="<?php echo esc_url( admin_url( 'options-general.php?page=webhook-publisher&tab=config' ) ); ?>" 
                   class="nav-tab <?php echo ( 'config' === $active_tab ) ? 'nav-tab-active' : ''; ?>">
                   <?php esc_html_e( 'Config', 'webhook-publisher' ); ?>
                </a>
                <a href="<?php echo esc_url( admin_url( 'options-general.php?page=webhook-publisher&tab=logs' ) ); ?>" 
                   class="nav-tab <?php echo ( 'logs' === $active_tab ) ? 'nav-tab-active' : ''; ?>">
                   <?php esc_html_e( 'Logs', 'webhook-publisher' ); ?>
                </a>
            </h2>

            <?php
            if ( 'logs' === $active_tab ) {
                $this->render_logs_tab();
            } else {
                $this->render_config_tab();
            }
            ?>
        </div>
        <?php
    }

    /**
     * Render the Config tab: form to set the webhook URL.
     */
    private function render_config_tab() {
        $webhook_url = get_option( 'wp_webhook_publisher_url', '' );
        ?>
        <form method="POST" action="">
            <?php wp_nonce_field( 'save_webhook_url', 'webhook_publisher_nonce' ); ?>
            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="webhook_url"><?php esc_html_e( 'Webhook URL', 'webhook-publisher' ); ?></label>
                    </th>
                    <td>
                        <input 
                            type="url" 
                            name="webhook_url" 
                            id="webhook_url"
                            value="<?php echo esc_url( $webhook_url ); ?>" 
                            style="width: 400px;"
                            placeholder="https://example.com/your-webhook-endpoint"
                        />
                        <p class="description">
                            <?php esc_html_e( 'Enter the webhook URL to which post data will be sent when a post is published.', 'webhook-publisher' ); ?>
                        </p>
                    </td>
                </tr>
            </table>
            <?php submit_button( __( 'Save Webhook URL', 'webhook-publisher' ) ); ?>
        </form>
        <?php
    }

    /**
     * Render the Logs tab: show stored logs of requests made.
     */
    private function render_logs_tab() {
        $logs = get_option( 'wp_webhook_publisher_logs', [] );
        if ( ! is_array( $logs ) ) {
            $logs = [];
        }
        ?>
        <h3><?php esc_html_e( 'Webhook Logs', 'webhook-publisher' ); ?></h3>
        <p>
            <?php esc_html_e( 'Most recent calls appear at the top. Limited to 100 entries.', 'webhook-publisher' ); ?>
        </p>
        <table class="widefat fixed" cellspacing="0">
            <thead>
                <tr>
                    <th style="width:20%;"><?php esc_html_e( 'Time', 'webhook-publisher' ); ?></th>
                    <th style="width:10%;"><?php esc_html_e( 'Post ID', 'webhook-publisher' ); ?></th>
                    <th style="width:70%;"><?php esc_html_e( 'Response', 'webhook-publisher' ); ?></th>
                </tr>
            </thead>
            <tbody>
            <?php if ( empty( $logs ) ) : ?>
                <tr>
                    <td colspan="3"><?php esc_html_e( 'No logs available.', 'webhook-publisher' ); ?></td>
                </tr>
            <?php else : ?>
                <?php
                $logs_reversed = array_reverse( $logs ); // newest first
                foreach ( $logs_reversed as $log ) :
                    ?>
                    <tr>
                        <td><?php echo esc_html( $log['time'] ); ?></td>
                        <td><?php echo intval( $log['post_id'] ); ?></td>
                        <td>
                            <textarea readonly style="width:100%;height:80px;"><?php echo esc_textarea( $log['response'] ); ?></textarea>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
        <?php
    }

    /**
     * Handle saving the webhook URL from the config tab.
     */
    public function handle_save_webhook_url() {
        if (
            ! empty( $_POST ) &&
            isset( $_POST['webhook_publisher_nonce'] ) &&
            check_admin_referer( 'save_webhook_url', 'webhook_publisher_nonce' )
        ) {
            // Check user capabilities
            if ( ! current_user_can( 'manage_options' ) ) {
                wp_die( esc_html__( 'You are not allowed to perform this action.', 'webhook-publisher' ) );
            }

            // Validate and sanitize the incoming URL
            $url = isset( $_POST['webhook_url'] ) ? esc_url_raw( wp_unslash( $_POST['webhook_url'] ) ) : '';

            update_option( 'wp_webhook_publisher_url', $url );

            // Redirect to avoid resubmission
            wp_safe_redirect(
                add_query_arg(
                    [
                        'page' => 'webhook-publisher',
                        'tab'  => 'config',
                        'saved' => 'true',
                    ],
                    admin_url( 'options-general.php' )
                )
            );
            exit;
        }
    }
}
