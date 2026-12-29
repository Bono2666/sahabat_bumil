<?php
// Helpers for the article admin (public_html/sahabat_bumil/admin) and the
// public article endpoint. Lives outside public_html.
declare(strict_types=1);
require_once __DIR__ . '/auth.php';

const SB_ARTICLE_IMG_DIR = '/home/sahaba89/public_html/sahabat_bumil/article';
const SB_ARTICLE_IMG_URL = 'https://sahabataqiqah.co.id/sahabat_bumil/article';
const SB_ARTICLE_IMG_MAX_BYTES = 5 * 1024 * 1024;
const SB_ARTICLE_IMG_MAX_WIDTH = 1200;
// Admins stay signed in on a device for 30 days after their last visit (each
// visit extends it), and must enter a new WhatsApp code at least every 90 days.
const SB_ADMIN_SESSION_IDLE_DAYS = 30;
const SB_ADMIN_SESSION_MAX_DAYS = 90;

function sb_h(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Starts the admin session with a private save path and strict cookies. */
function sb_admin_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $dir = __DIR__ . '/sessions';
    if (!is_dir($dir)) {
        mkdir($dir, 0700);
    }
    session_save_path($dir);
    session_name('sb_admin');
    $idle = SB_ADMIN_SESSION_IDLE_DAYS * 86400;
    ini_set('session.gc_maxlifetime', (string) $idle);
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => $idle,
        'path' => '/sahabat_bumil/admin/',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Lax', // Lax so links from Calendar or WhatsApp open signed in; forms carry a CSRF token.
    ]);
    session_start();
    if (!isset($_SESSION['admin_phone'])) {
        return;
    }
    $now = time();
    $seen = (int) ($_SESSION['seen_at'] ?? $_SESSION['login_at'] ?? 0);
    if ($now - $seen > $idle || $now - (int) ($_SESSION['login_at'] ?? 0) > SB_ADMIN_SESSION_MAX_DAYS * 86400) {
        $_SESSION = [];
        session_regenerate_id(true);
        return;
    }
    // Once a day (and for sessions made before seen_at existed): new session
    // id and a fresh 30-day cookie; PHP does not resend the cookie otherwise.
    if ($now - $seen > 86400 || !isset($_SESSION['seen_at'])) {
        session_regenerate_id(true);
    }
    $_SESSION['seen_at'] = $now;
}

function sb_admin_headers(): void
{
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
}

/** Returns the logged-in admin's phone, or redirects to the login page. */
function sb_admin_require(): string
{
    sb_admin_session();
    sb_admin_headers();
    $phone = $_SESSION['admin_phone'] ?? null;
    if (!$phone) {
        header('Location: login.php');
        exit;
    }
    // Access can be withdrawn at any time by clearing profile.midwife.
    if (!sb_admin_allowed($phone)) {
        $_SESSION = [];
        session_regenerate_id(true);
        header('Location: login.php?denied=1');
        exit;
    }
    return $phone;
}

/** Article editors are the accounts marked as midwife (admin) in the app. */
function sb_admin_allowed(string $phone): bool
{
    $st = sb_db()->prepare('SELECT midwife FROM profile WHERE phone = ?');
    $st->bind_param('s', $phone);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    return (int) ($row['midwife'] ?? 0) === 1;
}

function sb_csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function sb_csrf_check(): void
{
    $sent = (string) ($_POST['csrf'] ?? '');
    if ($sent === '' || !hash_equals(sb_csrf_token(), $sent)) {
        http_response_code(400);
        exit('Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.');
    }
}

/**
 * Keeps only the formatting the app renders (bold, italic, headings, lists,
 * links, line breaks, paragraphs) and drops every attribute except a safe href.
 */
function sb_article_sanitize(string $html): string
{
    $allowed = ['b', 'strong', 'i', 'em', 'u', 'br', 'p', 'h1', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'a', 'blockquote'];
    $rename = ['div' => 'p'];
    $drop = ['script', 'style', 'iframe', 'object', 'embed', 'head', 'title', 'meta', 'link', 'svg', 'math', 'form', 'img', 'video', 'audio'];

    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?><div id="sb-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
    libxml_clear_errors();
    $root = $doc->getElementById('sb-root');
    if (!$root) {
        return '';
    }

    $walk = function (DOMNode $node) use (&$walk, $allowed, $rename, $drop, $doc): void {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMComment || $child instanceof DOMProcessingInstruction) {
                $node->removeChild($child);
                continue;
            }
            if (!$child instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            if (in_array($tag, $drop, true)) {
                $node->removeChild($child);
                continue;
            }
            $walk($child);
            if (isset($rename[$tag])) {
                $new = $doc->createElement($rename[$tag]);
                while ($child->firstChild) {
                    $new->appendChild($child->firstChild);
                }
                $node->replaceChild($new, $child);
                continue;
            }
            if (!in_array($tag, $allowed, true)) {
                // Unknown wrapper (span, font, ...): keep its text, lose the tag.
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }
            $href = $tag === 'a' ? trim($child->getAttribute('href')) : '';
            foreach (iterator_to_array($child->attributes) as $attr) {
                $child->removeAttribute($attr->name);
            }
            if ($tag === 'a') {
                if (preg_match('~^(https?://|mailto:|tel:)~i', $href)) {
                    $child->setAttribute('href', $href);
                } else {
                    while ($child->firstChild) {
                        $node->insertBefore($child->firstChild, $child);
                    }
                    $node->removeChild($child);
                }
            }
        }
    };
    $walk($root);

    $out = '';
    foreach ($root->childNodes as $child) {
        $out .= $doc->saveHTML($child);
    }
    $out = preg_replace('~<p>(\s|&nbsp;|<br>)*</p>~i', '', $out);
    return trim((string) $out);
}

/**
 * Saves the "image" upload (JPEG/PNG/WEBP, max 5 MB) into the article folder,
 * scaled down to 1200 px wide if larger. Returns [url, error]: url is '' when
 * no file was sent; error is a message for the admin, or ''.
 */
function sb_article_save_image(): array
{
    return sb_save_upload_image('image', SB_ARTICLE_IMG_DIR, SB_ARTICLE_IMG_URL, 'article', SB_ARTICLE_IMG_MAX_WIDTH);
}

/**
 * Saves upload $field (JPEG/PNG/WEBP, max 5 MB) into $dir as
 * "<prefix>_<date>_<random>.<ext>", scaled down to $maxWidth if wider.
 * Returns [url, error] as sb_article_save_image().
 */
function sb_save_upload_image(string $field, string $dir, string $baseUrl, string $prefix, int $maxWidth): array
{
    $f = $_FILES[$field] ?? null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['', ''];
    }
    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || ($f['size'] ?? 0) > SB_ARTICLE_IMG_MAX_BYTES) {
        return ['', 'Gambar terlalu besar (maksimal 5 MB).'];
    }
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        return ['', 'Gambar gagal diunggah, coba lagi.'];
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    $size = @getimagesize($f['tmp_name']);
    if ($ext === null || $size === false) {
        return ['', 'Format gambar harus JPG, PNG, atau WEBP.'];
    }

    [$w, $h] = $size;
    $in = $ext;
    // PNG photos are ~10x larger than WEBP; WEBP keeps any transparency and
    // the app (Flutter) decodes it, so PNG uploads are stored as WEBP.
    if ($ext === 'png') {
        $ext = 'webp';
    }
    $name = $prefix . '_' . date('Ymd') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    $dest = $dir . '/' . $name;
    if ($w > $maxWidth || $in !== $ext) {
        $src = match ($in) {
            'jpg' => @imagecreatefromjpeg($f['tmp_name']),
            'png' => @imagecreatefrompng($f['tmp_name']),
            'webp' => @imagecreatefromwebp($f['tmp_name']),
        };
        if (!$src) {
            return ['', 'Gambar tidak bisa dibaca.'];
        }
        $nw = min($w, $maxWidth);
        $nh = (int) round($h * $nw / $w);
        $dst = imagecreatetruecolor($nw, $nh);
        if ($ext !== 'jpg') {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
        }
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $ok = match ($ext) {
            'jpg' => imagejpeg($dst, $dest, 85),
            'png' => imagepng($dst, $dest, 8),
            'webp' => imagewebp($dst, $dest, 85),
        };
        imagedestroy($src);
        imagedestroy($dst);
    } else {
        $ok = move_uploaded_file($f['tmp_name'], $dest);
    }
    if (!$ok) {
        return ['', 'Gambar gagal disimpan di server.'];
    }
    @chmod($dest, 0644);
    return [$baseUrl . '/' . $name, ''];
}

function sb_admin_name(string $phone): string
{
    $st = sb_db()->prepare('SELECT name FROM profile WHERE phone = ?');
    $st->bind_param('s', $phone);
    $st->execute();
    $name = trim((string) ($st->get_result()->fetch_assoc()['name'] ?? ''));
    // Profiles without a name show the number in local form (08...).
    return $name !== '' ? $name : preg_replace('/^\+62/', '0', $phone);
}

function sb_flash(?string $msg = null, string $kind = 'ok'): ?array
{
    if ($msg !== null) {
        $_SESSION['flash'] = [$kind, $msg];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

/** Opens the admin page; $phone null renders the bare layout (login page). */
function sb_admin_page_start(string $title, ?string $phone = null): void
{
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow">'
        . '<meta name="theme-color" content="#FF8C42">'
        . '<title>' . sb_h($title) . ' · Admin Sahabat Bumil</title>'
        . '<link rel="icon" type="image/png" href="assets/icon.png">'
        . '<link rel="preload" href="assets/fonts/Ubuntu-R.woff" as="font" type="font/woff" crossorigin>'
        . '<link rel="stylesheet" href="assets/admin.css?v=11"></head><body' . ($phone === null ? ' class="bare"' : '') . '>';
    if ($phone !== null) {
        echo '<header class="top"><a class="brand" href="index.php"><img class="logo" src="assets/logo.png" alt="">'
            . '<span>Sahabat Bumil <small>Admin</small></span></a>'
            . sb_admin_tabs()
            . '<div class="who"><span>' . sb_h(sb_admin_name($phone)) . '</span>'
            . '<form method="post" action="logout.php"><input type="hidden" name="csrf" value="' . sb_h(sb_csrf_token()) . '">'
            . '<button class="link" type="submit">Keluar</button></form></div></header>';
    }
    echo '<main>';
    $f = $phone !== null ? sb_flash() : null;
    if ($f) {
        echo '<div class="flash ' . sb_h($f[0]) . '">' . sb_h($f[1]) . '</div>';
    }
}

/** Header tabs: Artikel / Produk / Testimoni. */
function sb_admin_tabs(): string
{
    $page = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''), '.php');
    $tab = match (true) {
        in_array($page, ['produk', 'produk_edit', 'paket_edit', 'sinkron', 'promo_edit'], true) => 'produk',
        in_array($page, ['testimoni', 'testimoni_edit'], true) => 'testimoni',
        default => 'artikel',
    };
    $out = '<nav class="tabs">';
    foreach (['artikel' => ['index.php', 'Artikel'], 'produk' => ['produk.php', 'Produk'], 'testimoni' => ['testimoni.php', 'Testimoni']] as $k => [$href, $label]) {
        $out .= '<a href="' . $href . '"' . ($tab === $k ? ' class="on"' : '') . '>' . $label . '</a>';
    }
    return $out . '</nav>';
}

function sb_admin_page_end(string $script = ''): void
{
    echo '</main>';
    if ($script !== '') {
        echo '<script src="assets/' . sb_h($script) . '?v=8"></script>';
    }
    echo '</body></html>';
}

/** Up to 3 random published app articles, for the "Artikel lainnya" row of the preview. */
function sb_admin_related(int $excludeAppId = 0): array
{
    $st = sb_db()->prepare("SELECT title, image FROM articles WHERE published = 1 AND id <> ? AND image <> '' ORDER BY RAND() LIMIT 3");
    $st->bind_param('i', $excludeAppId);
    $st->execute();
    return $st->get_result()->fetch_all(MYSQLI_ASSOC);
}

/**
 * Phone preview that mirrors the app's article screen (lib/pages/viewarticle.dart).
 * $contentHtml must already be sanitized. editor.js updates #pv-img, #pv-title
 * and #pv-content while typing.
 */
function sb_admin_preview(string $image, string $title, string $contentHtml, array $related): void
{
    ?>
  <aside class="preview">
    <div class="phone">
      <div class="app-screen">
        <div class="app-scroll">
          <div class="app-hero"><img id="pv-img" src="<?= sb_h($image) ?>" alt="" <?= $image === '' ? 'hidden' : '' ?>></div>
          <h1 class="app-title" id="pv-title"><?= sb_h($title) ?></h1>
          <div class="app-body" id="pv-content"><?= $contentHtml ?></div>
          <?php if ($related): ?>
            <div class="app-more"><img src="assets/ic_article.png" alt="">Artikel lainnya</div>
            <div class="app-related">
              <?php foreach ($related as $r): ?>
                <div class="app-card"><div class="img"><img src="<?= sb_h($r['image']) ?>" alt="" loading="lazy"></div><p><?= sb_h($r['title']) ?></p></div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
          <div class="app-end"></div>
        </div>
        <div class="app-back" aria-hidden="true"><svg viewBox="0 0 24 24" width="19" height="19"><path d="M15.5 4.5 8 12l7.5 7.5" fill="none" stroke="#fff" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
        <div class="app-share" aria-hidden="true"><span></span><img src="assets/ic_share.png" alt=""></div>
      </div>
    </div>
    <p class="hint center">Pratinjau persis seperti di aplikasi</p>
  </aside>
<?php
}

/**
 * Removes an image uploaded through the admin once no article points at it.
 * Only files the admin created (article_YYYYMMDD_...) are ever touched; the
 * images that came with the old Firestore articles are left alone.
 */
function sb_article_drop_image(string $url): void
{
    $name = basename((string) parse_url($url, PHP_URL_PATH));
    if (!str_starts_with($url, SB_ARTICLE_IMG_URL . '/') || !preg_match('/^article_\d{8}_[0-9a-f]{12}\.(jpg|png|webp)$/', $name)) {
        return;
    }
    $st = sb_db()->prepare('SELECT COUNT(*) AS n FROM articles WHERE image = ?');
    $st->bind_param('s', $url);
    $st->execute();
    if ((int) $st->get_result()->fetch_assoc()['n'] === 0) {
        @unlink(SB_ARTICLE_IMG_DIR . '/' . $name);
    }
}

/**
 * Mirrors a published post from the WordPress site (category "Tips Ibu
 * Hamil") into the app. Called by the WordPress mu-plugin
 * sahabat-bumil-articles.php, which runs on the same server.
 *
 * @param array{wp_post_id:int,title:string,content:string,image:string,share:string,week:?int} $post
 */
function sb_article_upsert_from_wp(array $post): int
{
    $title = mb_substr(trim($post['title']), 0, 255);
    $content = sb_article_sanitize($post['content']);
    $week = $post['week'];
    $db = sb_db();
    $st = $db->prepare(
        'INSERT INTO articles (wp_post_id, title, image, content, week, share, published, updated_by)
         VALUES (?, ?, ?, ?, ?, ?, 1, ?)
         ON DUPLICATE KEY UPDATE title = VALUES(title), image = VALUES(image), content = VALUES(content),
           week = VALUES(week), share = VALUES(share), published = 1, updated_by = VALUES(updated_by)'
    );
    $by = 'wordpress';
    $st->bind_param('isssiss', $post['wp_post_id'], $title, $post['image'], $content, $week, $post['share'], $by);
    $st->execute();
    $st = $db->prepare('SELECT id FROM articles WHERE wp_post_id = ?');
    $st->bind_param('i', $post['wp_post_id']);
    $st->execute();
    return (int) ($st->get_result()->fetch_assoc()['id'] ?? 0);
}

/** Hides the app copy of a WordPress post that was unpublished, moved or deleted. */
function sb_article_unpublish_wp(int $wpPostId): void
{
    $by = 'wordpress';
    $st = sb_db()->prepare('UPDATE articles SET published = 0, updated_by = ? WHERE wp_post_id = ? AND published = 1');
    $st->bind_param('si', $by, $wpPostId);
    $st->execute();
}

/** Titles already in the app, so new drafts do not repeat a topic. */
function sb_article_titles(): array
{
    $res = sb_db()->query('SELECT title FROM articles ORDER BY created_at DESC');
    return array_column($res->fetch_all(MYSQLI_ASSOC), 'title');
}
