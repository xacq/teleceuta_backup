<?php
/*
MU Plugin: Teleceuta → Ceuta24Horas Push
Versión robusta con:
- cola idempotente
- lock atómico
- sin shutdown
- run manual / cron externo
- anti-duplicados por slug
- verificación remota
- reconciliación automática de últimos posts
*/

if (!defined('ABSPATH')) exit;

/**
 * CONFIG
 */
define('TC_C24H_API', 'https://ceuta24horas.com/wp-json/wp/v2');
define('TC_C24H_USER', 'api_teleceuta');
define('TC_C24H_PASS', '2PTm TlI1 ohvz x0ir 5tZa L71Q');
define('TC_C24H_SECRET', 'tC9_4A2mQ8xZpLk72Wf');

define('TC_C24H_QUEUE_OPTION', 'tc_c24h_queue');
define('TC_C24H_LOCK_OPTION',  'tc_c24h_lock');

define('TC_C24H_BATCH', 20);
define('TC_C24H_MAX_RETRIES', 5);
define('TC_C24H_LOCK_TTL', 120);
define('TC_C24H_HTTP_TIMEOUT', 20);

/**
 * Reconciliación:
 * mirar últimos posts publicados y reencolar los que no tengan remote_id
 */
define('TC_C24H_RECONCILE_POSTS', 30);

/**
 * Log propio del plugin
 */
define('TC_C24H_DEBUG', false); // true si quieres wp-content/tc-c24h.log

/* --------------------------------------------------
LOG
-------------------------------------------------- */

function tc_c24h_logfile_path() {
    return WP_CONTENT_DIR . '/tc-c24h.log';
}

function tc_c24h_logline($level, $msg) {
    if (!TC_C24H_DEBUG) return;
    $line = '[' . gmdate('Y-m-d H:i:s') . ' UTC] [' . $level . '] ' . $msg . "\n";
    @file_put_contents(tc_c24h_logfile_path(), $line, FILE_APPEND);
}

function tc_c24h_log($msg) {
    tc_c24h_logline('INFO', $msg);
}

function tc_c24h_log_error($msg) {
    tc_c24h_logline('ERROR', $msg);
}

/* --------------------------------------------------
HELPERS
-------------------------------------------------- */

function tc_c24h_auth_headers($extra = []) {
    return array_merge([
        'Authorization' => 'Basic ' . base64_encode(TC_C24H_USER . ':' . TC_C24H_PASS),
    ], $extra);
}

/* --------------------------------------------------
LOCK ATÓMICO
-------------------------------------------------- */

function tc_c24h_acquire_lock($ttl = TC_C24H_LOCK_TTL) {
    $now = time();

    if (add_option(TC_C24H_LOCK_OPTION, (string)$now, '', false)) {
        return true;
    }

    $ts = (int) get_option(TC_C24H_LOCK_OPTION);
    if ($ts && ($now - $ts) > $ttl) {
        update_option(TC_C24H_LOCK_OPTION, (string)$now, false);
        return true;
    }

    return false;
}

function tc_c24h_release_lock() {
    delete_option(TC_C24H_LOCK_OPTION);
}

function tc_c24h_lock_is_held() {
    return (bool) get_option(TC_C24H_LOCK_OPTION);
}

/* --------------------------------------------------
QUEUE
Formato:
[
  post_id => [
    'post_id' => int,
    'retries' => int
  ]
]
-------------------------------------------------- */

function tc_c24h_get_queue() {
    $q = get_option(TC_C24H_QUEUE_OPTION, []);
    return is_array($q) ? $q : [];
}

function tc_c24h_save_queue($queue) {
    update_option(TC_C24H_QUEUE_OPTION, $queue, false);
}

function tc_c24h_enqueue_post($post_id) {
    $post_id = (int)$post_id;
    if ($post_id <= 0) return false;

    if (wp_is_post_revision($post_id)) return false;
    if (wp_is_post_autosave($post_id)) return false;

    $post = get_post($post_id);
    if (!$post || $post->post_type !== 'post') return false;
    if ($post->post_status !== 'publish') return false;

    $queue = tc_c24h_get_queue();

    if (!isset($queue[$post_id])) {
        $queue[$post_id] = [
            'post_id' => $post_id,
            'retries' => 0,
        ];
        tc_c24h_save_queue($queue);
        tc_c24h_log('enqueue post_id=' . $post_id);
        return true;
    }

    return false;
}

function tc_c24h_is_already_synced($post_id) {
    return (bool) get_post_meta((int)$post_id, 'c24h_remote_id', true);
}

/* --------------------------------------------------
HOOKS
-------------------------------------------------- */

add_action('save_post', function($post_id) {
    tc_c24h_enqueue_post($post_id);
}, 20);

/* --------------------------------------------------
RECONCILIACIÓN AUTOMÁTICA
Busca últimos posts publicados y reencola los que no tengan remote_id
-------------------------------------------------- */

function tc_c24h_reconcile_recent_posts($limit = TC_C24H_RECONCILE_POSTS) {
    $limit = max(1, (int)$limit);

    $posts = get_posts([
        'post_type'           => 'post',
        'post_status'         => 'publish',
        'posts_per_page'      => $limit,
        'orderby'             => 'date',
        'order'               => 'DESC',
        'suppress_filters'    => false,
        'ignore_sticky_posts' => true,
        'fields'              => 'ids',
    ]);

    if (empty($posts) || !is_array($posts)) {
        return 0;
    }

    $added = 0;

    foreach ($posts as $post_id) {
        $post_id = (int)$post_id;
        if ($post_id <= 0) continue;

        if (!tc_c24h_is_already_synced($post_id)) {
            if (tc_c24h_enqueue_post($post_id)) {
                $added++;
            }
        }
    }

    if ($added > 0) {
        tc_c24h_log('reconcile added=' . $added);
    }

    return $added;
}

/* --------------------------------------------------
REMOTE LOOKUP / VERIFY
-------------------------------------------------- */

function tc_c24h_find_remote_post_id_by_slug($slug, &$lookup_ok = null) {
    $lookup_ok = false;

    $slug = trim((string)$slug);
    if ($slug === '') return 0;

    $url = TC_C24H_API . '/posts?slug=' . rawurlencode($slug) . '&status=any&per_page=1';

    $response = wp_remote_get($url, [
        'headers' => tc_c24h_auth_headers([
            'Cache-Control' => 'no-cache',
            'Pragma'        => 'no-cache',
        ]),
        'timeout' => TC_C24H_HTTP_TIMEOUT,
    ]);

    if (is_wp_error($response)) {
        tc_c24h_log_error('find_by_slug WP_Error slug=' . $slug . ' msg=' . $response->get_error_message());
        return 0;
    }

    $code = (int) wp_remote_retrieve_response_code($response);
    $raw  = wp_remote_retrieve_body($response);

    if ($code !== 200) {
        $snippet = is_string($raw) ? substr($raw, 0, 200) : '';
        tc_c24h_log_error('find_by_slug non-200 code=' . $code . ' slug=' . $slug . ' body=' . $snippet);
        return 0;
    }

    $lookup_ok = true;

    $body = json_decode($raw, true);
    if (!is_array($body)) return 0;

    return !empty($body[0]['id']) ? (int)$body[0]['id'] : 0;
}

function tc_c24h_verify_remote_post_by_id($remote_id, $expected_slug = '') {
    $remote_id = (int)$remote_id;
    if ($remote_id <= 0) return false;

    $url = TC_C24H_API . '/posts/' . $remote_id . '?context=edit';

    $response = wp_remote_get($url, [
        'headers' => tc_c24h_auth_headers([
            'Cache-Control' => 'no-cache',
            'Pragma'        => 'no-cache',
        ]),
        'timeout' => TC_C24H_HTTP_TIMEOUT,
    ]);

    if (is_wp_error($response)) {
        tc_c24h_log_error('verify_by_id WP_Error remote_id=' . $remote_id . ' msg=' . $response->get_error_message());
        return false;
    }

    $code = (int) wp_remote_retrieve_response_code($response);
    if ($code !== 200) {
        $raw = wp_remote_retrieve_body($response);
        $snippet = is_string($raw) ? substr($raw, 0, 200) : '';
        tc_c24h_log_error('verify_by_id non-200 code=' . $code . ' remote_id=' . $remote_id . ' body=' . $snippet);
        return false;
    }

    $body = json_decode(wp_remote_retrieve_body($response), true);
    if (!is_array($body) || empty($body['id'])) {
        tc_c24h_log_error('verify_by_id invalid_body remote_id=' . $remote_id);
        return false;
    }

    if ($expected_slug !== '') {
        $remote_slug = isset($body['slug']) ? (string)$body['slug'] : '';
        if ($remote_slug === '') {
            tc_c24h_log_error('verify_by_id missing_slug remote_id=' . $remote_id);
            return false;
        }

        if ($remote_slug !== $expected_slug && strpos($remote_slug, $expected_slug . '-') !== 0) {
            tc_c24h_log_error('verify_by_id slug_mismatch remote_id=' . $remote_id . ' expected=' . $expected_slug . ' got=' . $remote_slug);
            return false;
        }
    }

    return true;
}

/* --------------------------------------------------
CATEGORIES
-------------------------------------------------- */

function tc_c24h_prepare_categories($post_id) {
    $terms = wp_get_post_terms($post_id, 'category');
    if (is_wp_error($terms) || empty($terms)) return [];

    $ids = [];

    foreach ($terms as $term) {
        if (!isset($term->slug, $term->name)) continue;
        $remote = tc_c24h_get_or_create_category($term->slug, $term->name);
        if ($remote) $ids[] = (int)$remote;
    }

    return array_values(array_unique(array_filter($ids)));
}

function tc_c24h_get_or_create_category($slug, $name) {
    $slug = trim((string)$slug);
    $name = trim((string)$name);

    if ($slug === '' || $name === '') return 0;

    $url = TC_C24H_API . '/categories?slug=' . rawurlencode($slug) . '&per_page=1';

    $response = wp_remote_get($url, [
        'headers' => tc_c24h_auth_headers(),
        'timeout' => TC_C24H_HTTP_TIMEOUT,
    ]);

    if (!is_wp_error($response)) {
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (!empty($body[0]['id'])) {
            return (int)$body[0]['id'];
        }
    }

    $create = wp_remote_post(TC_C24H_API . '/categories', [
        'headers' => tc_c24h_auth_headers([
            'Content-Type' => 'application/json',
        ]),
        'body'    => wp_json_encode([
            'name' => $name,
            'slug' => $slug,
        ]),
        'timeout' => TC_C24H_HTTP_TIMEOUT,
    ]);

    if (is_wp_error($create)) {
        tc_c24h_log_error('create_category WP_Error slug=' . $slug . ' msg=' . $create->get_error_message());
        return 0;
    }

    $code = (int) wp_remote_retrieve_response_code($create);
    if ($code !== 200 && $code !== 201) {
        $raw = wp_remote_retrieve_body($create);
        $snippet = is_string($raw) ? substr($raw, 0, 200) : '';
        tc_c24h_log_error('create_category non-2xx code=' . $code . ' slug=' . $slug . ' body=' . $snippet);
        return 0;
    }

    $body = json_decode(wp_remote_retrieve_body($create), true);
    return !empty($body['id']) ? (int)$body['id'] : 0;
}

/* --------------------------------------------------
FEATURED IMAGE
-------------------------------------------------- */

function tc_c24h_maybe_push_featured_image($post_id, $remote_post_id) {
    $thumb_id = (int) get_post_thumbnail_id($post_id);
    $last_thumb_id = (int) get_post_meta($post_id, 'c24h_last_thumb_id', true);

    if (!$thumb_id) return true;
    if ($thumb_id === $last_thumb_id) return true;

    $ok = tc_c24h_push_featured_image($thumb_id, $remote_post_id);

    if ($ok) {
        update_post_meta($post_id, 'c24h_last_thumb_id', $thumb_id);
        return true;
    }

    return false;
}

function tc_c24h_push_featured_image($attachment_id, $remote_post_id) {
    $attachment_id = (int)$attachment_id;
    $remote_post_id = (int)$remote_post_id;

    if ($attachment_id <= 0 || $remote_post_id <= 0) return false;

    $img_url = wp_get_attachment_url($attachment_id);
    if (!$img_url) return false;

    $bits = wp_remote_get($img_url, [
        'timeout' => TC_C24H_HTTP_TIMEOUT,
    ]);

    if (is_wp_error($bits)) {
        tc_c24h_log_error('download_image WP_Error attachment_id=' . $attachment_id . ' msg=' . $bits->get_error_message());
        return false;
    }

    $binary = wp_remote_retrieve_body($bits);
    if (!is_string($binary) || $binary === '') {
        tc_c24h_log_error('download_image empty_body attachment_id=' . $attachment_id);
        return false;
    }

    $filename = basename(parse_url($img_url, PHP_URL_PATH) ?: ('image-' . $attachment_id . '.jpg'));

    $upload = wp_remote_post(TC_C24H_API . '/media', [
        'headers' => tc_c24h_auth_headers([
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]),
        'body'    => $binary,
        'timeout' => TC_C24H_HTTP_TIMEOUT,
    ]);

    if (is_wp_error($upload)) {
        tc_c24h_log_error('upload_media WP_Error attachment_id=' . $attachment_id . ' msg=' . $upload->get_error_message());
        return false;
    }

    $code = (int) wp_remote_retrieve_response_code($upload);
    if ($code !== 200 && $code !== 201) {
        $raw = wp_remote_retrieve_body($upload);
        $snippet = is_string($raw) ? substr($raw, 0, 200) : '';
        tc_c24h_log_error('upload_media non-2xx code=' . $code . ' attachment_id=' . $attachment_id . ' body=' . $snippet);
        return false;
    }

    $body = json_decode(wp_remote_retrieve_body($upload), true);
    if (empty($body['id'])) {
        tc_c24h_log_error('upload_media missing_media_id attachment_id=' . $attachment_id);
        return false;
    }

    $media_id = (int)$body['id'];

    $set = wp_remote_post(TC_C24H_API . '/posts/' . $remote_post_id, [
        'headers' => tc_c24h_auth_headers([
            'Content-Type' => 'application/json',
        ]),
        'body'    => wp_json_encode([
            'featured_media' => $media_id,
        ]),
        'timeout' => TC_C24H_HTTP_TIMEOUT,
    ]);

    if (is_wp_error($set)) {
        tc_c24h_log_error('set_featured_media WP_Error remote_post_id=' . $remote_post_id . ' msg=' . $set->get_error_message());
        return false;
    }

    $set_code = (int) wp_remote_retrieve_response_code($set);
    if ($set_code !== 200) {
        $raw = wp_remote_retrieve_body($set);
        $snippet = is_string($raw) ? substr($raw, 0, 200) : '';
        tc_c24h_log_error('set_featured_media non-200 code=' . $set_code . ' remote_post_id=' . $remote_post_id . ' body=' . $snippet);
        return false;
    }

    return true;
}

/* --------------------------------------------------
PUSH POST
-------------------------------------------------- */

function tc_c24h_push_post($post_id) {
    $post_id = (int)$post_id;

    $post = get_post($post_id);
    if (!$post) return false;
    if ($post->post_type !== 'post') return true;
    if ($post->post_status !== 'publish') return true;

    $slug = (string) $post->post_name;
    if ($slug === '') {
        tc_c24h_log_error('push_post empty_slug post_id=' . $post_id);
        return false;
    }

    $remote_id = (int) get_post_meta($post_id, 'c24h_remote_id', true);

    if (!$remote_id) {
        $lookup_ok = false;
        $remote_id = tc_c24h_find_remote_post_id_by_slug($slug, $lookup_ok);

        if (!$lookup_ok) {
            tc_c24h_log_error('push_post lookup_failed post_id=' . $post_id . ' slug=' . $slug);
            return false;
        }

        if ($remote_id) {
            update_post_meta($post_id, 'c24h_remote_id', $remote_id);
        }
    }

    $categories = tc_c24h_prepare_categories($post_id);

    $data = [
        'title'      => $post->post_title,
        'content'    => $post->post_content,
        'status'     => 'publish',
        'slug'       => $slug,
        'categories' => $categories,
    ];

    $url = $remote_id ? (TC_C24H_API . '/posts/' . $remote_id) : (TC_C24H_API . '/posts');

    $response = wp_remote_post($url, [
        'headers' => tc_c24h_auth_headers([
            'Content-Type' => 'application/json',
            'X-TC-Push'    => '1',
            'Cache-Control'=> 'no-cache',
            'Pragma'       => 'no-cache',
        ]),
        'body'    => wp_json_encode($data),
        'timeout' => TC_C24H_HTTP_TIMEOUT,
    ]);

    if (is_wp_error($response)) {
        tc_c24h_log_error('push_post WP_Error post_id=' . $post_id . ' msg=' . $response->get_error_message());
        return false;
    }

    $code = (int) wp_remote_retrieve_response_code($response);
    if ($code !== 200 && $code !== 201) {
        $raw = wp_remote_retrieve_body($response);
        $snippet = is_string($raw) ? substr($raw, 0, 200) : '';
        tc_c24h_log_error('push_post non-2xx code=' . $code . ' post_id=' . $post_id . ' body=' . $snippet);
        return false;
    }

    $body = json_decode(wp_remote_retrieve_body($response), true);

    if (!$remote_id && is_array($body) && !empty($body['id'])) {
        $remote_id = (int)$body['id'];
        update_post_meta($post_id, 'c24h_remote_id', $remote_id);
    }

    if (!$remote_id) {
        $lookup_ok_after = false;
        $remote_id = tc_c24h_find_remote_post_id_by_slug($slug, $lookup_ok_after);

        if (!$lookup_ok_after || !$remote_id) {
            tc_c24h_log_error('push_post post_create_no_remote_id post_id=' . $post_id . ' slug=' . $slug);
            return false;
        }

        update_post_meta($post_id, 'c24h_remote_id', $remote_id);
    }

    if (!tc_c24h_verify_remote_post_by_id($remote_id, $slug)) {
        tc_c24h_log_error('push_post verify_failed post_id=' . $post_id . ' remote_id=' . $remote_id . ' slug=' . $slug);
        return false;
    }

    if (!tc_c24h_maybe_push_featured_image($post_id, $remote_id)) {
        tc_c24h_log_error('push_post featured_image_failed post_id=' . $post_id . ' remote_id=' . $remote_id);
        return false;
    }

    tc_c24h_log('push_post success post_id=' . $post_id . ' remote_id=' . $remote_id . ' slug=' . $slug);
    return true;
}

/* --------------------------------------------------
PROCESS QUEUE
-------------------------------------------------- */

function tc_c24h_process_queue($limit = 20) {
    $limit = max(1, (int)$limit);

    $queue = tc_c24h_get_queue();
    if (!$queue) return;

    $processed = 0;

    foreach ($queue as $key => $item) {
        if ($processed >= $limit) break;

        $post_id = (int)($item['post_id'] ?? 0);
        if ($post_id <= 0) {
            unset($queue[$key]);
            $processed++;
            continue;
        }

        $ok = tc_c24h_push_post($post_id);

        if ($ok === true) {
            unset($queue[$key]);
        } else {
            $queue[$key]['retries'] = (int)($queue[$key]['retries'] ?? 0) + 1;

            if ($queue[$key]['retries'] >= TC_C24H_MAX_RETRIES) {
                tc_c24h_log_error('drop_from_queue post_id=' . $post_id . ' retries=' . $queue[$key]['retries']);
                unset($queue[$key]);
            }
        }

        $processed++;
    }

    tc_c24h_save_queue($queue);
}

/* --------------------------------------------------
STATUS ENDPOINT
-------------------------------------------------- */

add_action('init', function() {
    if (!isset($_GET['tc_c24h_status'])) return;

    if (!isset($_GET['secret']) || $_GET['secret'] !== TC_C24H_SECRET) {
        status_header(403);
        exit('Forbidden');
    }

    header('Content-Type:text/plain; charset=utf-8');

    $queue = tc_c24h_get_queue();

    echo "TC→C24H STATUS\n";
    echo "-----------------\n";
    echo "Queue length: " . count($queue) . "\n";
    echo "Locked: " . (tc_c24h_lock_is_held() ? 'YES' : 'NO') . "\n";
    echo "Debug: " . (TC_C24H_DEBUG ? 'ON' : 'OFF') . "\n";
    echo "Reconcile recent posts: " . TC_C24H_RECONCILE_POSTS . "\n\n";

    $i = 0;
    foreach ($queue as $item) {
        if ($i++ >= 50) break;
        echo "- post_id=" . (int)$item['post_id'] . " retries=" . (int)($item['retries'] ?? 0) . "\n";
    }

    exit;
});

/* --------------------------------------------------
RUN ENDPOINT
Hace:
1) reconciliar últimos posts
2) procesar cola
-------------------------------------------------- */

add_action('init', function() {
    if (!isset($_GET['tc_c24h_run'])) return;

    if (!isset($_GET['secret']) || $_GET['secret'] !== TC_C24H_SECRET) {
        status_header(403);
        exit('Forbidden');
    }

    $n = isset($_GET['n']) ? max(1, (int)$_GET['n']) : TC_C24H_BATCH;

    header('Content-Type:text/plain; charset=utf-8');

    if (!tc_c24h_acquire_lock()) {
        echo "RUN batch: refused (locked)\n";
        exit;
    }

    try {
        $before = count(tc_c24h_get_queue());
        $reconciled = tc_c24h_reconcile_recent_posts(TC_C24H_RECONCILE_POSTS);
        $after_reconcile = count(tc_c24h_get_queue());

        echo "RUN batch: start (n={$n})\n";
        echo "Queue before: {$before}\n";
        echo "Reconciled added: {$reconciled}\n";
        echo "Queue after reconcile: {$after_reconcile}\n";

        tc_c24h_process_queue($n);

        $after = count(tc_c24h_get_queue());

        echo "Queue after process: {$after}\n";
        echo "RUN batch: end\n";
    } finally {
        tc_c24h_release_lock();
    }

    exit;
});