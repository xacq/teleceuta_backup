<?php
/**
 * Core functionality for the Webhook Publisher plugin
 *
 * @package WebhookPublisher
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Webhook_Publisher
 */
class Webhook_Publisher {

    const OPTION_WEBHOOK_URL = 'wp_webhook_publisher_url';
    const OPTION_LOGS        = 'wp_webhook_publisher_logs';
    const MAX_LOG_ENTRIES    = 100; // Limit total logs to prevent bloat.

    /**
     * Run all required hooks/filters for the core plugin functionality.
     */
    public function run() {
        // Hook into post publishing with higher priority (20) 
        // so the featured image is saved before our code runs.
        //add_action( 'save_post', [ $this, 'send_webhook_on_publish' ], 99, 3 );
        //add_action( 'publish_post', [ $this, 'send_webhook_on_publish_post' ], 10, 2 );
        add_action( 'wp_after_insert_post', [ $this, 'send_webhook_wp_after_insert_post' ], 99, 4 );
    }



    /**
     * Fires after a post, its terms and meta data have been updated.
     *
     * @param int      $post_id
     * @param WP_Post  $post
     * @param bool     $update      Whether this is an existing post being updated or not.
     * @param stdClass $post_before The old post object before the update.
     */
    public function send_webhook_wp_after_insert_post( $post_id, $post, $update, $post_before ) {
        // Make sure we are only doing this when transitioning from something to 'publish'
        if ( 'publish' === $post->post_status && 'publish' !== $post_before->post_status ) {
            
            // Skip if revision
            if ( wp_is_post_revision( $post_id ) ) {
                return;
            }

            // Build your webhook data and send
            $this->send_webhook_on_publish($post_id, $post);
        }
    }

    /**
     * Hook to send data on post publish.
     * Only send if transitioning to 'publish' from a different status.
     *
     * @param string  $new_status New post status
     * @param string  $old_status Old post status
     * @param WP_Post $post       Post object
     */
    public function send_webhook_on_publish( $post_id, $post ) {
        // 1. Skip if this is just a revision.
        if ( wp_is_post_revision( $post_id ) ) {
            return;
        }
    
        // 2. Skip if post type isn’t what we care about (assuming only 'post').
        if ( 'post' !== $post->post_type ) {
            return;
        }
    
        // 3. Only send on publish.
        if ( 'publish' !== $post->post_status ) {
            return;
        }
    
        // Now we can get the featured image, which should be fully saved by this point.
        $featured_img_url = get_the_post_thumbnail_url( $post_id, 'large' );
    
        // 5. Build your payload similarly to what you do now:
        $rendered_content   = apply_filters( 'the_content', $post->post_content );
        $plain_text_content = wp_strip_all_tags( $rendered_content );
    
        $post_data = [
            'post_id'            => $post->ID,
            'status'             => $post->post_status,
            'title'              => wp_strip_all_tags( get_the_title( $post->ID ) ),
            'content'            => wp_kses_post( $post->post_content ), // Original, safe HTML
            'rendered_only_text' => $plain_text_content,
            'permalink'          => get_permalink( $post->ID ),
            'date'               => get_the_date( 'c', $post->ID ),
            'author'             => get_the_author_meta( 'display_name', $post->post_author ),
            'featured_img'       => $featured_img_url,
        ];
    
        // 6. Send the webhook...
        $response = wp_remote_post(
            get_option( self::OPTION_WEBHOOK_URL, '' ),
            [
                'headers' => [ 'Content-Type' => 'application/json; charset=utf-8' ],
                'body'    => wp_json_encode( $post_data ),
                'timeout' => 30,
            ]
        );
    
        // 7. Log it...
        $this->add_log( $post_id, $response );
    }

    /**
     * Append a log entry for the webhook request or data.
     *
     * @param int              $post_id  The post ID
     * @param array|WP_Error   $response The data or wp_remote_post response
     */
    private function add_log( $post_id, $response ) {
        $logs = get_option( self::OPTION_LOGS, [] );
        if ( ! is_array( $logs ) ) {
            $logs = [];
        }

        if ( is_wp_error( $response ) ) {
            // If an error occurred during request.
            $response_code = 'Error';
            $response_body = sprintf( 'Error: %s', $response->get_error_message() );
        } 
        elseif ( is_array( $response ) && isset( $response['post_id'] ) ) {
            // This is a manual log entry with $post_data itself (if you decide to log it).
            $response_code = 'Data';
            $response_body = wp_json_encode( $response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
        } else {
            // This is the actual wp_remote_post response from the remote server.
            $response_code    = wp_remote_retrieve_response_code( $response );
            $response_message = wp_remote_retrieve_response_message( $response );
            $body             = wp_remote_retrieve_body( $response );
            $response_body    = sprintf(
                "HTTP %s %s\n\nBody:\n%s",
                (string) $response_code,
                (string) $response_message,
                (string) $body
            );
        }

        $logs[] = [
            'time'     => current_time( 'mysql' ), // WP local time
            'post_id'  => $post_id,
            'code'     => $response_code,
            'response' => $response_body,
        ];

        // Limit to MAX_LOG_ENTRIES to avoid bloat
        if ( count( $logs ) > self::MAX_LOG_ENTRIES ) {
            $logs = array_slice( $logs, -1 * self::MAX_LOG_ENTRIES );
        }

        update_option( self::OPTION_LOGS, $logs );
    }
}
