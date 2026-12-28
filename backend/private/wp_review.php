<?php
// Review of website articles (WordPress category "Tips Ibu Hamil") from the
// article admin. WordPress runs on the same server; pages that need it load it
// in global scope with:   require sb_wp_boot();
// Publishing goes through wp_update_post(), so the sahabat-bumil-articles
// plugin copies the post into the app exactly as when it is published in WP Admin.
declare(strict_types=1);
require_once __DIR__ . '/articles.php';

const SB_WP_ROOT = '/home/sahaba89/public_html/';
const SB_WP_CATEGORY = 88;
// WordPress account recorded as the editor of posts reviewed here (the
// account Novamira uses). The midwife who reviewed is kept in post meta.
const SB_WP_EDITOR_USER = 2;

/** Returns the wp-load.php path; the caller must `require` it in global scope. */
function sb_wp_boot(): string
{
    // Admin pages must never end up in WP Rocket's page cache.
    defined('DONOTCACHEPAGE') || define('DONOTCACHEPAGE', true);
    defined('WP_USE_THEMES') || define('WP_USE_THEMES', false);
    return SB_WP_ROOT . 'wp-load.php';
}

/** Call right after loading WordPress. */
function sb_wp_ready(): void
{
    if (!function_exists('sba_attach_file')) {
        http_response_code(500);
        exit('Plugin Sahabat Bumil - Artikel tidak aktif di WordPress.');
    }
    wp_set_current_user(SB_WP_EDITOR_USER);
}

/** Posts in the category, newest first. $statuses: WordPress post statuses. */
function sb_wp_posts(array $statuses, int $limit = 50): array
{
    return get_posts([
        'category' => SB_WP_CATEGORY,
        'post_status' => $statuses,
        'numberposts' => $limit,
        'orderby' => 'date',
        'order' => 'DESC',
        'suppress_filters' => true,
    ]);
}

function sb_wp_post(int $id): ?WP_Post
{
    $p = $id > 0 ? get_post($id) : null;
    $ok = $p instanceof WP_Post && $p->post_type === 'post'
        && in_array($p->post_status, ['pending', 'draft', 'publish'], true)
        && has_category(SB_WP_CATEGORY, $p);
    return $ok ? $p : null;
}

function sb_wp_title(WP_Post $p): string
{
    return html_entity_decode($p->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/** Small status for lists: [css class, label]. */
function sb_wp_state(WP_Post $p): array
{
    if ($p->post_status === 'publish') {
        return ['on', 'Tayang'];
    }
    if (get_post_meta($p->ID, '_sb_image_regen', true) || !get_post_thumbnail_id($p)) {
        return ['wait', 'Menunggu gambar'];
    }
    return ['wait', 'Perlu ditinjau'];
}

/**
 * Applies the review form to the post. $in is the unslashed POST data.
 * $action: save | publish | unpublish | reject | regen_image (save, then ask the Mac for a new image).
 * Returns [errors, flash message].
 */
function sb_wp_apply(WP_Post $p, array $in, string $action, string $phone): array
{
    $id = $p->ID;
    $errors = [];

    if ($action === 'reject') {
        if ($p->post_status === 'publish') {
            return [['Artikel yang sudah tayang tidak bisa ditolak. Gunakan "Turunkan".'], ''];
        }
        wp_trash_post($id);
        return [[], 'Draf "' . sb_wp_title($p) . '" ditolak dan dipindah ke Tong Sampah website.'];
    }

    // Asking for a new image also saves the edits made so far.
    $regen = $action === 'regen_image';
    if ($regen && $p->post_status === 'publish') {
        return [['Gambar artikel yang sudah tayang tidak dibuat ulang otomatis. Unggah gambar pengganti.'], ''];
    }

    $title = trim(wp_strip_all_tags((string) ($in['title'] ?? '')));
    $content = wp_kses_post((string) ($in['content'] ?? ''));
    $excerpt = trim((string) ($in['excerpt'] ?? ''));
    $weekRaw = trim((string) ($in['week'] ?? ''));
    if ($title === '') {
        $errors[] = 'Judul wajib diisi.';
    } elseif (mb_strlen($title) > 200) {
        $errors[] = 'Judul maksimal 200 karakter.';
    }
    if (trim(wp_strip_all_tags($content)) === '') {
        $errors[] = 'Isi artikel tidak boleh kosong.';
    }
    if ($weekRaw !== '' && (!ctype_digit($weekRaw) || (int) $weekRaw > 42)) {
        $errors[] = 'Pekan kehamilan harus angka 0-42.';
    }
    if (mb_strlen($excerpt) > 300) {
        $errors[] = 'Ringkasan maksimal 300 karakter.';
    }
    if ($errors) {
        return [$errors, ''];
    }

    $update = ['ID' => $id, 'post_title' => $title, 'post_content' => $content, 'post_excerpt' => $excerpt];
    if ($action === 'publish' && $p->post_status !== 'publish') {
        $update['post_status'] = 'publish';
    } elseif ($action === 'unpublish' && $p->post_status === 'publish') {
        $update['post_status'] = 'draft';
    }

    // Image first, so a publish carries it into the app in the same request.
    [$imgError, $hasNewImage] = sb_wp_take_upload($id, $title);
    if ($imgError !== '') {
        return [[$imgError], ''];
    }
    if (($update['post_status'] ?? '') === 'publish' && !get_post_thumbnail_id($id)) {
        return [['Pasang gambar dulu sebelum menerbitkan: artikel tanpa gambar tidak masuk aplikasi.'], ''];
    }

    if ($weekRaw === '') {
        delete_post_meta($id, 'sb_week');
    } else {
        update_post_meta($id, 'sb_week', (int) $weekRaw);
        update_post_meta($id, '_sb_week', 'field_sb_week');
    }
    if ($excerpt !== '') {
        update_post_meta($id, 'rank_math_description', sanitize_text_field($excerpt));
    }
    update_post_meta($id, '_sb_reviewed_by', $phone);
    update_post_meta($id, '_sb_reviewed_at', time());

    $r = wp_update_post(wp_slash($update), true);
    if (is_wp_error($r)) {
        return [['Gagal menyimpan ke website: ' . $r->get_error_message()], ''];
    }
    if ($regen) {
        $scene = trim((string) ($in['image_prompt'] ?? ''));
        if ($scene !== '') {
            update_post_meta($id, '_sb_image_prompt', sanitize_textarea_field($scene));
        }
        update_post_meta($id, '_sb_image_regen', 1);
        delete_post_meta($id, '_sb_image_attempts');
        return [[], 'Draf disimpan. Gambar baru dibuat di komputer admin (Dreamina) dalam 30 menit bila komputernya menyala; muat ulang halaman ini nanti.'];
    }

    $msg = match ($update['post_status'] ?? '') {
        'publish' => 'Artikel diterbitkan di website dan aplikasi.',
        'draft' => 'Artikel diturunkan dari website dan aplikasi (kembali menjadi draf).',
        default => $p->post_status === 'publish'
            ? 'Perubahan disimpan di website dan aplikasi.'
            : 'Draf disimpan' . ($hasNewImage ? ' dengan gambar baru' : '') . '.',
    };
    return [[], $msg];
}

/** Saves an "image" upload as the post's featured image. Returns [error, uploaded]. */
function sb_wp_take_upload(int $id, string $title): array
{
    $f = $_FILES['image'] ?? null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['', false];
    }
    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || ($f['size'] ?? 0) > SB_ARTICLE_IMG_MAX_BYTES) {
        return ['Gambar terlalu besar (maksimal 5 MB).', false];
    }
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        return ['Gambar gagal diunggah, coba lagi.', false];
    }
    $tmp = wp_tempnam('sahabat-bumil');
    if (!move_uploaded_file($f['tmp_name'], $tmp)) {
        return ['Gambar gagal diunggah, coba lagi.', false];
    }
    $att = sba_attach_file($id, $tmp, $title, 'admin-upload');
    if (is_wp_error($att)) {
        @unlink($tmp);
        return ['Gambar ditolak: ' . $att->get_error_message(), false];
    }
    delete_post_meta($id, '_sb_image_regen');
    return ['', true];
}
