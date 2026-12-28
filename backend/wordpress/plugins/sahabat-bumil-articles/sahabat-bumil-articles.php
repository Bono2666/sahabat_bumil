<?php
/**
 * Plugin Name: Sahabat Bumil - Artikel
 * Description: Draf artikel kehamilan lewat Novamira (kategori Tips Ibu Hamil) dan sinkron otomatis ke aplikasi Sahabat Bumil saat artikel diterbitkan.
 * Version: 1.0.0
 *
 * Deployed to wp-content/plugins/sahabat-bumil-articles/ on the same server as the app API
 * (mu-plugins is write-locked by the host).
 * Source of truth: backend/wordpress/plugins/ in the sahabat_bumil repo.
 */

defined('ABSPATH') || exit;

const SBA_CATEGORY_ID = 88; // "Tips Ibu Hamil"
const SBA_APP_HELPERS = '/home/sahaba89/sahabat_bumil_private/articles.php';
const SBA_MAX_PENDING = 12;
const SBA_MAX_IMAGE_BYTES = 10 * 1024 * 1024;

/* -------------------------------------------------------------------------
 * App database bridge
 * ---------------------------------------------------------------------- */

function sba_app_ready(): bool
{
    if (!function_exists('sb_article_upsert_from_wp') && is_readable(SBA_APP_HELPERS)) {
        require_once SBA_APP_HELPERS;
    }
    return function_exists('sb_article_upsert_from_wp');
}

/** Posts touched in this request; synced once at shutdown so meta and terms are final. */
function sba_queue(int $post_id): void
{
    static $hooked = false;
    $GLOBALS['sba_sync_queue'][$post_id] = true;
    if (!$hooked) {
        $hooked = true;
        add_action('shutdown', static function (): void {
            foreach (array_keys($GLOBALS['sba_sync_queue'] ?? []) as $id) {
                sba_sync_now((int) $id);
            }
        });
    }
}

function sba_sync_now(int $post_id): void
{
    $post = get_post($post_id);
    if ($post && ($post->post_type !== 'post' || wp_is_post_revision($post) || wp_is_post_autosave($post))) {
        return;
    }
    $linked = $post ? (int) get_post_meta($post_id, '_sb_app_article_id', true) : 1;
    $eligible = $post
        && $post->post_status === 'publish'
        && $post->post_password === ''
        && has_category(SBA_CATEGORY_ID, $post)
        && get_post_thumbnail_id($post);

    if (!$eligible && !$linked) {
        return; // Never in the app: nothing to do, and no app DB connection for unrelated posts.
    }

    try {
        if (!sba_app_ready()) {
            throw new RuntimeException('Helper aplikasi tidak ditemukan.');
        }
        if ($eligible) {
            $week = get_post_meta($post_id, 'sb_week', true);
            $content = wpautop(strip_shortcodes($post->post_content));
            $share = (string) get_permalink($post);
            if ($post->post_name === '' || untrailingslashit($share) === untrailingslashit(home_url())) {
                $share = home_url('/?p=' . $post_id);
            }
            $app_id = sb_article_upsert_from_wp([
                'wp_post_id' => $post_id,
                'title' => html_entity_decode($post->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'content' => $content,
                'image' => (string) wp_get_attachment_image_url(get_post_thumbnail_id($post), 'large'),
                'share' => $share,
                'week' => $week === '' || $week === null ? null : max(0, min(42, (int) $week)),
            ]);
            update_post_meta($post_id, '_sb_app_article_id', $app_id);
            update_post_meta($post_id, '_sb_app_sync', ['ok' => true, 'state' => 'live', 'at' => time()]);
        } else {
            sb_article_unpublish_wp($post_id);
            if ($post) {
                update_post_meta($post_id, '_sb_app_sync', ['ok' => true, 'state' => 'hidden', 'at' => time()]);
            }
        }
    } catch (Throwable $e) {
        error_log('[sahabat-bumil-articles] sync ' . $post_id . ': ' . $e->getMessage());
        if ($post) {
            update_post_meta($post_id, '_sb_app_sync', ['ok' => false, 'at' => time(), 'msg' => $e->getMessage()]);
        }
    }
}

add_action('wp_after_insert_post', static fn(int $post_id) => sba_queue($post_id), 20, 1);
add_action('trashed_post', static fn(int $post_id) => sba_queue($post_id));
add_action('untrashed_post', static fn(int $post_id) => sba_queue($post_id));
add_action('before_delete_post', static function (int $post_id): void {
    if (get_post_meta($post_id, '_sb_app_article_id', true) && sba_app_ready()) {
        try {
            sb_article_unpublish_wp($post_id);
        } catch (Throwable $e) {
            error_log('[sahabat-bumil-articles] delete ' . $post_id . ': ' . $e->getMessage());
        }
    }
});
foreach (['added_post_meta', 'updated_post_meta', 'deleted_post_meta'] as $sba_hook) {
    add_action($sba_hook, static function ($meta_id, $post_id, $key): void {
        if (in_array($key, ['_thumbnail_id', 'sb_week'], true) && get_post_type((int) $post_id) === 'post') {
            sba_queue((int) $post_id);
        }
    }, 10, 3);
}
unset($sba_hook);

/* -------------------------------------------------------------------------
 * Editor: week field and status notice
 * ---------------------------------------------------------------------- */

add_action('acf/include_fields', static function (): void {
    if (!function_exists('acf_add_local_field_group')) {
        return;
    }
    acf_add_local_field_group([
        'key' => 'group_sahabat_bumil_article',
        'title' => 'Sahabat Bumil',
        'fields' => [[
            'key' => 'field_sb_week',
            'label' => 'Minggu kehamilan',
            'name' => 'sb_week',
            'type' => 'number',
            'instructions' => 'Isi 1-42 bila artikel untuk minggu kehamilan tertentu. Kosongkan untuk artikel umum.',
            'min' => 0,
            'max' => 42,
            'step' => 1,
        ]],
        'location' => [[['param' => 'post_category', 'operator' => '==', 'value' => 'category:tips-ibu-hamil']]],
        'position' => 'side',
    ]);
});

add_action('admin_notices', static function (): void {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    $post = get_post();
    if (!$screen || $screen->base !== 'post' || !$post || $post->post_type !== 'post' || !has_category(SBA_CATEGORY_ID, $post)) {
        return;
    }
    $sync = get_post_meta($post->ID, '_sb_app_sync', true);
    if (!get_post_thumbnail_id($post)) {
        $msg = 'Artikel ini belum punya <strong>Gambar Unggulan</strong>. Artikel tanpa gambar tidak dimasukkan ke aplikasi Sahabat Bumil.';
        $class = 'notice-warning';
    } elseif (is_array($sync) && empty($sync['ok'])) {
        $msg = 'Gagal menyalin ke aplikasi Sahabat Bumil: ' . esc_html((string) ($sync['msg'] ?? '')) . ' Coba Perbarui lagi.';
        $class = 'notice-error';
    } elseif (is_array($sync) && ($sync['state'] ?? '') === 'live' && $post->post_status === 'publish') {
        $msg = 'Artikel ini juga tayang di aplikasi Sahabat Bumil. Perubahan yang Anda simpan ikut diperbarui di aplikasi.';
        $class = 'notice-success';
    } else {
        $msg = 'Begitu diterbitkan (dengan Gambar Unggulan), artikel ini otomatis tayang juga di aplikasi Sahabat Bumil.';
        $class = 'notice-info';
    }
    echo '<div class="notice ' . esc_attr($class) . '"><p>' . wp_kses($msg, ['strong' => []]) . '</p></div>';
});

/* -------------------------------------------------------------------------
 * Abilities (exposed to Novamira MCP)
 * ---------------------------------------------------------------------- */

function sba_can_write(): bool
{
    return current_user_can('edit_others_posts') && current_user_can('upload_files');
}

/** @return int|WP_Error attachment id */
function sba_attach_image(int $post_id, array $input)
{
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';

    $tmp = wp_tempnam('sahabat-bumil');
    if (!empty($input['image_base64'])) {
        $bytes = base64_decode(preg_replace('~^data:image/[a-z]+;base64,~i', '', (string) $input['image_base64']), true);
        if ($bytes === false || strlen($bytes) > SBA_MAX_IMAGE_BYTES) {
            return new WP_Error('bad_image', 'image_base64 tidak valid atau lebih dari 10 MB.');
        }
        file_put_contents($tmp, $bytes);
    } elseif (!empty($input['image_url'])) {
        $url = (string) $input['image_url'];
        if (!preg_match('~^https://~i', $url)) {
            return new WP_Error('bad_image', 'image_url harus https.');
        }
        @unlink($tmp);
        $tmp = download_url($url, 90); // wp_safe_remote_get: rejects local/private addresses
        if (is_wp_error($tmp)) {
            return $tmp;
        }
    } else {
        return new WP_Error('no_image', 'Kirim image_url atau image_base64.');
    }
    return sba_attach_file($post_id, $tmp, (string) ($input['image_alt'] ?? ''));
}

/**
 * Moves an image file into the Media Library and makes it the post's featured
 * image. Used by the abilities and by tools/wp_article_images.php (CLI).
 *
 * @return int|WP_Error attachment id
 */
function sba_attach_file(int $post_id, string $tmp, string $alt = '', string $source = '')
{
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';

    $mime = wp_get_image_mime($tmp);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext || filesize($tmp) > SBA_MAX_IMAGE_BYTES) {
        @unlink($tmp);
        return new WP_Error('bad_image', 'Gambar harus JPG, PNG, atau WEBP dan maksimal 10 MB.');
    }
    $slug = sanitize_title(get_the_title($post_id)) ?: 'artikel';
    $file = ['name' => 'sahabat-bumil-' . mb_substr($slug, 0, 60) . '.' . $ext, 'tmp_name' => $tmp];
    $old = (int) get_post_thumbnail_id($post_id);
    $att_id = media_handle_sideload($file, $post_id, get_the_title($post_id));
    if (is_wp_error($att_id)) {
        @unlink($tmp);
        return $att_id;
    }
    $alt = sanitize_text_field($alt) ?: get_the_title($post_id);
    update_post_meta($att_id, '_wp_attachment_image_alt', $alt);
    update_post_meta($att_id, '_sb_generated', 1);
    if ($source !== '') {
        update_post_meta($att_id, '_sb_image_source', sanitize_text_field($source));
    }
    set_post_thumbnail($post_id, $att_id);
    sba_drop_replaced_image($old, $att_id);
    return $att_id;
}

/** Deletes a featured image this plugin added once it is replaced and no post uses it. */
function sba_drop_replaced_image(int $old, int $new): void
{
    global $wpdb;
    if (!$old || $old === $new || !get_post_meta($old, '_sb_generated', true)) {
        return;
    }
    $used = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value = %d",
        $old
    ));
    if ($used === 0) {
        wp_delete_attachment($old, true);
    }
}

function sba_ability_list(array $input = []): array
{
    $posts = get_posts([
        'category' => SBA_CATEGORY_ID,
        'post_status' => ['publish', 'pending', 'draft', 'future', 'private'],
        'numberposts' => 400,
        'orderby' => 'date',
        'order' => 'DESC',
        'suppress_filters' => true,
    ]);
    $website = array_map(static fn(WP_Post $p): array => [
        'id' => $p->ID,
        'title' => html_entity_decode(get_the_title($p), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        'status' => $p->post_status,
        'date' => get_the_date('Y-m-d', $p),
        'week' => get_post_meta($p->ID, 'sb_week', true),
        'has_image' => (bool) get_post_thumbnail_id($p),
    ], $posts);

    $app = [];
    try {
        if (sba_app_ready()) {
            $app = sb_article_titles();
        }
    } catch (Throwable $e) {
        error_log('[sahabat-bumil-articles] list: ' . $e->getMessage());
    }
    $pending = count(array_filter($website, static fn($p) => $p['status'] === 'pending'));
    return [
        'website' => $website,
        'app_titles' => $app,
        'pending_count' => $pending,
        'max_pending' => SBA_MAX_PENDING,
    ];
}

function sba_ability_create(array $input)
{
    $title = sanitize_text_field((string) ($input['title'] ?? ''));
    $content = wp_kses_post((string) ($input['content'] ?? ''));
    if (mb_strlen($title) < 10 || mb_strlen($title) > 120) {
        return new WP_Error('bad_title', 'Judul harus 10-120 karakter.');
    }
    if (mb_strlen(trim(wp_strip_all_tags($content))) < 1500) {
        return new WP_Error('too_short', 'Isi artikel terlalu pendek (minimal sekitar 1.500 karakter teks).');
    }
    $existing = sba_ability_list();
    if ($existing['pending_count'] >= SBA_MAX_PENDING) {
        return new WP_Error('too_many_pending', 'Sudah ada ' . $existing['pending_count'] . ' draf menunggu tinjauan. Draf baru tidak dibuat sampai sebagian ditinjau.');
    }
    $norm = static fn(string $t): string => mb_strtolower(trim(preg_replace('~\s+~', ' ', $t)));
    $taken = array_map($norm, array_merge(array_column($existing['website'], 'title'), $existing['app_titles']));
    if (in_array($norm($title), $taken, true)) {
        return new WP_Error('duplicate', 'Judul ini sudah ada. Pilih topik lain.');
    }

    $post_id = wp_insert_post(wp_slash([
        'post_type' => 'post',
        'post_status' => 'pending',
        'post_title' => $title,
        'post_content' => $content,
        'post_excerpt' => sanitize_text_field((string) ($input['meta_description'] ?? '')),
        'post_category' => [SBA_CATEGORY_ID],
        'post_author' => get_current_user_id(),
    ]), true);
    if (is_wp_error($post_id)) {
        return $post_id;
    }

    if (isset($input['week']) && $input['week'] !== null && $input['week'] !== '') {
        update_post_meta($post_id, 'sb_week', max(0, min(42, (int) $input['week'])));
        update_post_meta($post_id, '_sb_week', 'field_sb_week');
    }
    if (!empty($input['meta_description'])) {
        update_post_meta($post_id, 'rank_math_description', sanitize_text_field((string) $input['meta_description']));
    }
    if (!empty($input['focus_keyword'])) {
        update_post_meta($post_id, 'rank_math_focus_keyword', sanitize_text_field((string) $input['focus_keyword']));
    }
    update_post_meta($post_id, '_sb_drafted_by', 'claude');
    if (!empty($input['image_prompt'])) {
        update_post_meta($post_id, '_sb_image_prompt', sanitize_textarea_field((string) $input['image_prompt']));
    }

    $image = null;
    if (!empty($input['image_url']) || !empty($input['image_base64'])) {
        $att = sba_attach_image($post_id, $input);
        $image = is_wp_error($att) ? $att->get_error_message() : 'ok';
    }

    return [
        'post_id' => $post_id,
        'status' => 'pending',
        'edit_url' => admin_url('post.php?post=' . $post_id . '&action=edit'),
        'preview_url' => get_preview_post_link($post_id),
        'image' => $image ?? 'none',
    ];
}

function sba_ability_set_image(array $input)
{
    $post_id = (int) ($input['post_id'] ?? 0);
    $post = get_post($post_id);
    if (!$post || $post->post_type !== 'post' || !has_category(SBA_CATEGORY_ID, $post) || !in_array($post->post_status, ['pending', 'draft'], true)) {
        return new WP_Error('bad_post', 'Hanya untuk draf/menunggu tinjauan di kategori Tips Ibu Hamil.');
    }
    $att = sba_attach_image($post_id, $input);
    if (is_wp_error($att)) {
        return $att;
    }
    return ['post_id' => $post_id, 'attachment_id' => $att, 'image_url' => wp_get_attachment_image_url($att, 'large')];
}

add_action('wp_abilities_api_categories_init', static function (): void {
    wp_register_ability_category('sahabat-bumil', [
        'label' => 'Sahabat Bumil',
        'description' => 'Artikel kehamilan untuk website Sahabat Aqiqah dan aplikasi Sahabat Bumil.',
    ]);
});

add_action('wp_abilities_api_init', static function (): void {
    $image_props = [
        'image_url' => ['type' => 'string', 'description' => 'URL https gambar (JPG/PNG/WEBP, maks 10 MB).'],
        'image_base64' => ['type' => 'string', 'description' => 'Alternatif image_url: isi gambar dalam base64 (boleh data URI).'],
        'image_alt' => ['type' => 'string', 'description' => 'Teks alternatif gambar dalam Bahasa Indonesia.'],
    ];
    $meta = static fn(bool $readonly): array => [
        'show_in_rest' => true,
        'annotations' => ['readonly' => $readonly, 'destructive' => false, 'idempotent' => $readonly],
        'mcp' => ['public' => true, 'type' => 'tool'],
    ];

    wp_register_ability('sahabat-bumil/list-articles', [
        'label' => 'Daftar artikel Sahabat Bumil',
        'description' => 'Daftar judul artikel kategori Tips Ibu Hamil di website (semua status) dan judul yang sudah ada di aplikasi, plus jumlah draf yang menunggu tinjauan. Panggil sebelum menulis draf agar topik tidak berulang.',
        'category' => 'sahabat-bumil',
        'input_schema' => [
            'type' => 'object',
            'properties' => ['include_app' => ['type' => 'boolean', 'description' => 'Sertakan judul artikel di aplikasi (default true).']],
            'default' => [],
        ],
        'execute_callback' => static fn($input = []) => sba_ability_list((array) $input),
        'permission_callback' => static fn(): bool => current_user_can('edit_posts'),
        'meta' => $meta(true),
    ]);

    wp_register_ability('sahabat-bumil/create-draft', [
        'label' => 'Buat draf artikel Sahabat Bumil',
        'description' => 'Membuat artikel berstatus "Menunggu Tinjauan" di kategori Tips Ibu Hamil. Tidak pernah menerbitkan: admin meninjau lalu menerbitkan di WP Admin, dan artikel yang terbit dengan Gambar Unggulan otomatis tayang di aplikasi Sahabat Bumil.',
        'category' => 'sahabat-bumil',
        'input_schema' => [
            'type' => 'object',
            'properties' => array_merge([
                'title' => ['type' => 'string', 'description' => 'Judul, 10-120 karakter.'],
                'content' => ['type' => 'string', 'description' => 'Isi HTML: p, h2, h3, ul, ol, li, strong, em, a, blockquote.'],
                'week' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 42, 'description' => 'Minggu kehamilan 1-42 bila spesifik; hilangkan untuk artikel umum.'],
                'meta_description' => ['type' => 'string', 'description' => 'Ringkasan SEO, maks 160 karakter.'],
                'focus_keyword' => ['type' => 'string', 'description' => 'Kata kunci utama untuk Rank Math.'],
                'image_prompt' => ['type' => 'string', 'description' => 'Adegan ilustrasi untuk Gambar Unggulan, Bahasa Inggris, 1-3 kalimat: siapa, sedang apa, di mana. Gaya dan aturan busana syar\'i ditambahkan otomatis oleh pembuat gambar di Mac admin.'],
            ], $image_props),
            'required' => ['title', 'content'],
        ],
        'execute_callback' => static fn($input) => sba_ability_create((array) $input),
        'permission_callback' => 'sba_can_write',
        'meta' => $meta(false),
    ]);

    wp_register_ability('sahabat-bumil/set-draft-image', [
        'label' => 'Pasang gambar unggulan draf Sahabat Bumil',
        'description' => 'Mengunggah gambar ke Media Library dan menjadikannya Gambar Unggulan sebuah draf/menunggu tinjauan di kategori Tips Ibu Hamil.',
        'category' => 'sahabat-bumil',
        'input_schema' => [
            'type' => 'object',
            'properties' => array_merge(['post_id' => ['type' => 'integer']], $image_props),
            'required' => ['post_id'],
        ],
        'execute_callback' => static fn($input) => sba_ability_set_image((array) $input),
        'permission_callback' => 'sba_can_write',
        'meta' => $meta(false),
    ]);
});
