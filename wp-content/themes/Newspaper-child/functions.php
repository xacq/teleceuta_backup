<?php
    function newspaper_child_enqueue_styles() {
        $parent_style = 'newspaper-style';

        wp_enqueue_style($parent_style, get_template_directory_uri() . '/style.css');
        wp_enqueue_style('newspaper-child-style', get_stylesheet_directory_uri() . '/style.css', array($parent_style), wp_get_theme()->get('Version'));
    }

    add_action('wp_enqueue_scripts', 'newspaper_child_enqueue_styles');

    // Function to flush all caches
    function custom_w3tc_flush_cache() {
        if (function_exists('w3tc_flush_all')) {
            w3tc_flush_all();
        }
    }

    // Schedule the cache flush event
    function schedule_w3tc_cache_flush() {
        if (!wp_next_scheduled('custom_w3tc_flush_cache_event')) {
            wp_schedule_event(time(), 'hourly', 'custom_w3tc_flush_cache_event');
        }
    }

    // Hook into the 'save_post' action
    add_action('save_post', 'custom_w3tc_flush_cache');

    // Hook into WordPress initialization
    add_action('init', 'schedule_w3tc_cache_flush');

    // Hook the cache flush function to our scheduled event
    add_action('custom_w3tc_flush_cache_event', 'custom_w3tc_flush_cache');

