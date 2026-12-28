<?php
/**
 * Server-side helper for tools/article_images.py (runs on the admin's Mac).
 * Usage, script piped over SSH:
 *   ssh aqiqahon php -- list                         < wp_article_images.php
 *   ssh aqiqahon php -- get <post_id>                < wp_article_images.php
 *   ssh aqiqahon php -- attach <post_id> <file> <alt> [replace] < wp_article_images.php
 *   ssh aqiqahon php -- fail <post_id>               < wp_article_images.php
 * Prints one JSON object.
 */
$_SERVER['HTTP_HOST'] = 'sahabataqiqah.co.id';
$_SERVER['REQUEST_URI'] = '/';
define('WP_USE_THEMES', false);
require '/home/sahaba89/public_html/wp-load.php';

const SBI_UPLOAD_DIR = '/home/sahaba89/sahabat_bumil_private/tmp';
const SBI_MAX_ATTEMPTS = 2;

function sbi_out(array $data, int $code = 0): never
{
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
    exit($code);
}

function sbi_draft(int $id): ?WP_Post
{
    $p = get_post($id);
    $ok = $p && $p->post_type === 'post' && in_array($p->post_status, ['pending', 'draft'], true) && has_category(SBA_CATEGORY_ID, $p);
    return $ok ? $p : null;
}

if (!function_exists('sba_attach_file')) {
    sbi_out(['ok' => false, 'error' => 'plugin sahabat-bumil-articles is not active'], 1);
}

$cmd = $argv[1] ?? '';
switch ($cmd) {
    case 'list':
        $items = [];
        foreach (get_posts([
            'category' => SBA_CATEGORY_ID,
            'post_status' => ['pending', 'draft'],
            'numberposts' => 50,
            'orderby' => 'date',
            'order' => 'ASC',
            'suppress_filters' => true,
        ]) as $p) {
            if (get_post_thumbnail_id($p) || (int) get_post_meta($p->ID, '_sb_image_attempts', true) >= SBI_MAX_ATTEMPTS) {
                continue;
            }
            $items[] = [
                'id' => $p->ID,
                'title' => html_entity_decode($p->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'prompt' => (string) get_post_meta($p->ID, '_sb_image_prompt', true),
            ];
        }
        sbi_out(['ok' => true, 'items' => $items]);

    case 'get':
        $p = sbi_draft((int) ($argv[2] ?? 0));
        if (!$p) {
            sbi_out(['ok' => false, 'error' => 'post is not a Tips Ibu Hamil draft'], 1);
        }
        sbi_out(['ok' => true, 'items' => [[
            'id' => $p->ID,
            'title' => html_entity_decode($p->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'prompt' => (string) get_post_meta($p->ID, '_sb_image_prompt', true),
        ]]]);

    case 'attach':
        $id = (int) ($argv[2] ?? 0);
        $file = (string) ($argv[3] ?? '');
        $alt = (string) ($argv[4] ?? '');
        if (!preg_match('~^' . preg_quote(SBI_UPLOAD_DIR, '~') . '/sb-\d+\.(jpg|png|webp)$~', $file) || !is_file($file)) {
            sbi_out(['ok' => false, 'error' => 'bad file path'], 1);
        }
        $post = sbi_draft($id);
        if (!$post) {
            @unlink($file);
            sbi_out(['ok' => false, 'error' => 'post is not a Tips Ibu Hamil draft'], 1);
        }
        $replace = ($argv[5] ?? '') === 'replace';
        $old = (int) get_post_thumbnail_id($post);
        if ($old && !$replace) {
            @unlink($file);
            sbi_out(['ok' => false, 'error' => 'post already has a featured image'], 1);
        }
        $tmp = wp_tempnam('sahabat-bumil');
        rename($file, $tmp);
        $att = sba_attach_file($id, $tmp, $alt, 'dreamina');
        if (is_wp_error($att)) {
            sbi_out(['ok' => false, 'error' => $att->get_error_message()], 1);
        }
        delete_post_meta($id, '_sb_image_attempts');
        // Remove the replaced image only if this pipeline made it and nothing else uses it.
        if ($old && $old !== $att && get_post_meta($old, '_sb_generated', true)) {
            global $wpdb;
            $used = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value = %d", $old));
            if ($used === 0) {
                wp_delete_attachment($old, true);
            }
        }
        sbi_out(['ok' => true, 'post_id' => $id, 'attachment_id' => $att, 'url' => wp_get_attachment_image_url($att, 'large')]);

    case 'fail':
        $id = (int) ($argv[2] ?? 0);
        if (!sbi_draft($id)) {
            sbi_out(['ok' => false, 'error' => 'not a draft'], 1);
        }
        $n = (int) get_post_meta($id, '_sb_image_attempts', true) + 1;
        update_post_meta($id, '_sb_image_attempts', $n);
        sbi_out(['ok' => true, 'attempts' => $n]);

    default:
        sbi_out(['ok' => false, 'error' => 'usage: list | get <id> | attach <id> <file> <alt> [replace] | fail <id>'], 2);
}
