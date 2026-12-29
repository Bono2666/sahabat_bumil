<?php
// Aqiqah products shown in the app (tables `packages` and `products` in the
// app database), managed from the admin. Prices and package contents follow
// the website: each package can point at a page on sahabataqiqah.co.id whose
// Elementor "Price Table" widgets are the source of truth, and
// sb_catalog_plan()/sb_catalog_apply() copy them into the app.
//
// Fields owned by the website (overwritten by a sync): name, price,
// description, link, order. Fields owned by the admin: image, label (promo),
// shown/hidden. A product that disappears from the website is hidden with
// on_site = 0 (never deleted: order history points at it).
declare(strict_types=1);
require_once __DIR__ . '/wp_review.php';

const SB_PRODUCT_IMG_DIR = '/home/sahaba89/public_html/sahabat_bumil/products';
const SB_PRODUCT_IMG_URL = 'https://sahabataqiqah.co.id/sahabat_bumil/products';
const SB_PACKAGE_IMG_DIR = '/home/sahaba89/public_html/sahabat_bumil/packages';
const SB_PACKAGE_IMG_URL = 'https://sahabataqiqah.co.id/sahabat_bumil/packages';
const SB_SITE_URL = 'https://sahabataqiqah.co.id/';

function sb_rupiah(float|int|string $v): string
{
    return 'Rp ' . number_format((float) $v, 0, ',', '.');
}

/** Packages in app order, with product counts. */
function sb_packages(bool $withHidden = true): array
{
    $sql = 'SELECT k.*, COUNT(p.id) AS n_all, COALESCE(SUM(p.active = 1 AND p.on_site = 1), 0) AS n_shown, MIN(CASE WHEN p.active = 1 AND p.on_site = 1 THEN p.price END) AS min_price'
        . ' FROM packages k LEFT JOIN products p ON p.category = k.id'
        . ($withHidden ? '' : ' WHERE k.active = 1')
        . ' GROUP BY k.id ORDER BY k.sort, k.id';
    return sb_db()->query($sql)->fetch_all(MYSQLI_ASSOC);
}

function sb_package(int $id): ?array
{
    $st = sb_db()->prepare('SELECT * FROM packages WHERE id = ?');
    $st->bind_param('i', $id);
    $st->execute();
    return $st->get_result()->fetch_assoc() ?: null;
}

function sb_product(int $id): ?array
{
    $st = sb_db()->prepare('SELECT p.*, (SELECT COUNT(*) FROM history h WHERE h.product = p.id) AS n_orders FROM products p WHERE p.id = ?');
    $st->bind_param('i', $id);
    $st->execute();
    return $st->get_result()->fetch_assoc() ?: null;
}

function sb_products_of(int $packageId): array
{
    $st = sb_db()->prepare('SELECT * FROM products WHERE category = ? ORDER BY (active = 1 AND on_site = 1) DESC, sort, id');
    $st->bind_param('i', $packageId);
    $st->execute();
    return $st->get_result()->fetch_all(MYSQLI_ASSOC);
}

/** Tables are latin1: keep text to characters they can store. */
function sb_latin1(string $s): string
{
    $s = strtr($s, ['–' => '-', '—' => '-', '‘' => "'", '’' => "'", '“' => '"', '”' => '"', '…' => '...', "\u{00A0}" => ' ']);
    $out = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $s);
    return $out === false ? preg_replace('/[^\x20-\x7E]/', '', $s) : (string) iconv('ISO-8859-1', 'UTF-8', $out);
}

/** Product description: one item per line in the admin, <br>-separated HTML in the app. */
function sb_desc_to_html(string $text): string
{
    $lines = array_filter(array_map('trim', preg_split('/\R/', $text)), 'strlen');
    return implode("<br>\n", array_map('sb_h', $lines));
}

function sb_desc_to_text(string $html): string
{
    $t = preg_replace('~<br\s*/?>\s*~i', "\n", $html);
    $t = preg_replace('~</(p|div|li)>~i', "\n", (string) $t);
    return trim(html_entity_decode(strip_tags((string) $t), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

/** Deletes an image this admin uploaded earlier, if nothing else uses it. */
function sb_catalog_drop_image(string $url): void
{
    foreach ([[SB_PRODUCT_IMG_URL, SB_PRODUCT_IMG_DIR], [SB_PACKAGE_IMG_URL, SB_PACKAGE_IMG_DIR]] as [$base, $dir]) {
        $name = basename($url);
        // Only files uploaded from the admin (prefix "up_"); the original
        // images are shared by many products.
        if (!str_starts_with($url, $base . '/up_') || !preg_match('/^up_[a-z]+_\d{8}_[0-9a-f]{12}\.(jpg|png|webp)$/', $name)) {
            continue;
        }
        $db = sb_db();
        $st = $db->prepare('SELECT (SELECT COUNT(*) FROM products WHERE image = ?) + (SELECT COUNT(*) FROM packages WHERE image = ? OR product_image = ?) AS n');
        $st->bind_param('sss', $url, $url, $url);
        $st->execute();
        if ((int) $st->get_result()->fetch_assoc()['n'] === 0) {
            @unlink($dir . '/' . $name);
        }
    }
}

// ---------------------------------------------------------------------------
// Website catalog (needs WordPress loaded: require sb_wp_boot() first)

/** "3,1.Juta" → 3100000, "22,5.Ribu" → 22500, "250.Ribu" → 250000, "1.500.000" → 1500000. */
function sb_parse_site_price(string $raw): ?int
{
    $s = strtolower(trim(strip_tags($raw)));
    $mult = 1;
    if (preg_match('/(juta|jt)\s*$/', $s)) {
        $mult = 1000000;
    } elseif (preg_match('/(ribu|rb|k)\s*$/', $s)) {
        $mult = 1000;
    }
    $num = trim((string) preg_replace('/[^0-9,.]/', '', preg_replace('/(juta|jt|ribu|rb|k)\s*$/', '', $s)), '.,');
    if ($num === '') {
        return null;
    }
    if ($mult > 1) {
        // Website style: comma is the decimal mark, a dot separates the unit.
        $num = str_replace(',', '.', str_replace('.', '', $num));
    } else {
        $num = str_replace(['.', ','], '', $num);
    }
    return is_numeric($num) ? (int) round((float) $num * $mult) : null;
}

function sb_site_text(string $s): string
{
    $s = preg_replace('~<br\s*/?>~i', ' ', $s);
    $s = html_entity_decode(strip_tags((string) $s), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim((string) preg_replace('/\s+/', ' ', sb_latin1($s)));
}

/**
 * Price tables on one website page, in page order. Returns
 * ['ok' => bool, 'error' => string, 'url' => permalink, 'items' => [...]].
 * Each item: key, name, price, description (HTML), ribbon, bonus.
 */
function sb_site_page_items(string $slug): array
{
    $page = get_page_by_path($slug, OBJECT, ['page', 'post']);
    if (!$page || $page->post_status !== 'publish') {
        return ['ok' => false, 'error' => 'Halaman "' . $slug . '" tidak ditemukan atau belum tayang di website.', 'url' => '', 'items' => []];
    }
    $data = json_decode((string) get_post_meta($page->ID, '_elementor_data', true), true);
    if (!is_array($data)) {
        return ['ok' => false, 'error' => 'Halaman "' . $slug . '" tidak dibuat dengan Elementor.', 'url' => '', 'items' => []];
    }

    $raw = [];
    $section = '';
    $walk = function (array $els) use (&$walk, &$raw, &$section): void {
        foreach ($els as $e) {
            $type = $e['widgetType'] ?? '';
            $s = $e['settings'] ?? [];
            if ($type === 'heading') {
                $t = sb_site_text((string) ($s['title'] ?? ''));
                // Short headings between groups of price tables name the group
                // ("Nasi Kuning"); long ones are page intros.
                $section = mb_strlen($t) <= 30 ? $t : '';
            } elseif ($type === 'price-table') {
                $raw[] = ['id' => (string) ($e['id'] ?? ''), 's' => $s, 'section' => $section];
            }
            if (!empty($e['elements']) && is_array($e['elements'])) {
                $walk($e['elements']);
            }
        }
    };
    $walk($data);

    // Names must tell apart tables with the same heading on one page:
    // "Tipe A" betina/jantan get the animal from the sub heading; on pages
    // split into groups ("Nasi Kuning", "Nasi Kebuli") every product of a
    // group with a repeated heading gets the group name; anything still
    // repeated gets a number.
    $heads = $subs = $byHeading = [];
    foreach ($raw as $i => $r) {
        $heads[$i] = sb_site_text((string) ($r['s']['heading'] ?? ''));
        $subs[$i] = sb_site_text((string) ($r['s']['sub_heading'] ?? ''));
        $byHeading[$heads[$i]][] = $i;
    }
    $subRule = $prefixGroups = [];
    $multiSection = count(array_unique(array_column($raw, 'section'))) > 1;
    foreach ($byHeading as $dups) {
        if (count($dups) < 2) {
            continue;
        }
        $distinct = array_unique(array_map(fn ($j) => $subs[$j], $dups));
        if (!in_array('', $distinct, true) && count($distinct) === count($dups)) {
            foreach ($dups as $j) {
                $subRule[$j] = true;
            }
        } elseif ($multiSection) {
            foreach ($dups as $j) {
                $prefixGroups[$raw[$j]['section']] = true;
            }
        }
    }
    $items = [];
    $taken = [];
    foreach ($raw as $i => $r) {
        $s = $r['s'];
        $heading = $heads[$i];
        $sub = $subs[$i];
        $features = [];
        foreach ((array) ($s['features_list'] ?? []) as $f) {
            $t = sb_site_text((string) ($f['item_text'] ?? ''));
            if ($t !== '') {
                $features[] = $t;
            }
        }
        $name = $heading;
        if (isset($subRule[$i])) {
            $name .= ' ' . (preg_match('/\b(Betina|Jantan)\b/i', $sub, $m) ? ucfirst(strtolower($m[1])) : $sub);
        } elseif (isset($prefixGroups[$r['section']])) {
            $label = $r['section'] !== '' ? $r['section'] : ($features[0] ?? '');
            $name = $label !== '' ? $label . ' - ' . $heading : $heading;
        }
        $base = $name;
        for ($n = 2; isset($taken[strtolower($name)]); $n++) {
            $name = $base . ' (' . $n . ')';
        }
        $taken[strtolower($name)] = true;
        $lines = [];
        if ($sub !== '') {
            $lines[] = '<b>' . sb_h($sub) . '</b>';
        }
        foreach ($features as $f) {
            $lines[] = sb_h($f);
        }
        $bonus = sb_site_text((string) ($s['footer_additional_info'] ?? ''));
        if ($bonus !== '') {
            $lines[] = '<i>' . sb_h($bonus) . '</i>';
        }
        $period = sb_site_text((string) ($s['period'] ?? ''));
        $items[$i] = [
            'key' => $slug . '#' . $r['id'],
            'name' => mb_substr($name, 0, 60),
            'price' => sb_parse_site_price((string) ($s['price'] ?? '')),
            'price_raw' => trim((string) ($s['price'] ?? '') . ' ' . $period),
            'description' => implode("<br>\n", $lines),
            'ribbon' => ($s['show_ribbon'] ?? '') === 'yes' ? sb_site_text((string) ($s['ribbon_title'] ?? '')) : '',
            'bonus' => $bonus,
        ];
    }
    return ['ok' => true, 'error' => '', 'url' => (string) get_permalink($page), 'items' => array_values($items)];
}

/** Normalises a package's website field (slug or full URL) to a page slug. */
function sb_site_slug(string $v): string
{
    $v = trim($v);
    if (preg_match('~^https?://(www\.)?sahabataqiqah\.co\.id/(.*)$~i', $v, $m)) {
        $v = $m[2];
    }
    return trim((string) preg_replace('~[?#].*$~', '', $v), '/');
}

/**
 * Package photos on the website: the cards on the home page ("Menu Masakan
 * Lainnya") are containers with a background photo and one link to the
 * package page. Returns [slug => attachment id].
 */
function sb_site_package_photos(): array
{
    $front = (int) get_option('page_on_front');
    $data = $front ? json_decode((string) get_post_meta($front, '_elementor_data', true), true) : null;
    if (!is_array($data)) {
        return [];
    }
    $links = function (array $e, array &$out) use (&$links): void {
        foreach (($e['settings'] ?? []) as $v) {
            if (is_array($v) && is_string($v['url'] ?? null) && preg_match('~^https?://(www\.)?sahabataqiqah\.co\.id/(?!wp-)~i', $v['url'])) {
                $out[sb_site_slug($v['url'])] = true;
            }
        }
        foreach (($e['elements'] ?? []) as $c) {
            $links($c, $out);
        }
    };
    $map = [];
    $walk = function (array $els) use (&$walk, &$map, $links): void {
        foreach ($els as $e) {
            $bg = $e['settings']['background_image']['id'] ?? null;
            if (($e['elType'] ?? '') === 'container' && $bg) {
                $out = [];
                $links($e, $out);
                if (count($out) === 1) {
                    $map[(string) array_key_first($out)] ??= (int) $bg;
                }
            }
            if (!empty($e['elements']) && is_array($e['elements'])) {
                $walk($e['elements']);
            }
        }
    };
    $walk($data);
    return $map;
}

/** App URL of the app's copy of a website photo (made by sb_site_photo_copy()). */
function sb_site_photo_url(int $attachmentId): ?string
{
    $file = (string) get_attached_file($attachmentId);
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    if ($file === '' || !in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        return null;
    }
    return SB_PRODUCT_IMG_URL . '/site_' . $attachmentId . '.' . $ext;
}

/** Copies a website photo into the app's product folder (once). */
function sb_site_photo_copy(int $attachmentId): bool
{
    $url = sb_site_photo_url($attachmentId);
    if ($url === null) {
        return false;
    }
    $dest = SB_PRODUCT_IMG_DIR . '/' . basename($url);
    if (!is_file($dest) && !@copy((string) get_attached_file($attachmentId), $dest)) {
        return false;
    }
    @chmod($dest, 0644);
    return true;
}

/** Product images set by an admin upload are kept; all others follow the website. */
function sb_is_admin_image(string $url): bool
{
    return str_starts_with($url, SB_PRODUCT_IMG_URL . '/up_');
}

/**
 * Compares the website with the app. Returns a list of packages:
 * ['package' => row, 'error' => '', 'url' => permalink, 'add' => [item...],
 *  'update' => [[product, item, changed fields]...], 'hide' => [product...],
 *  'same' => n, 'photo' => [attachment id, url] or null, 'photo_ids' => [product id...]}.
 */
function sb_catalog_plan(): array
{
    $db = sb_db();
    $plan = [];
    $photos = sb_site_package_photos();
    foreach ($db->query("SELECT * FROM packages WHERE source IS NOT NULL AND source <> '' ORDER BY sort, id")->fetch_all(MYSQLI_ASSOC) as $pkg) {
        $site = sb_site_page_items((string) $pkg['source']);
        $entry = ['package' => $pkg, 'error' => $site['error'], 'url' => $site['url'], 'add' => [], 'update' => [], 'hide' => [], 'same' => 0, 'photo' => null, 'photo_ids' => []];
        if (!$site['ok']) {
            $plan[] = $entry; // nothing is hidden when the page cannot be read
            continue;
        }
        $st = $db->prepare('SELECT * FROM products WHERE category = ? OR (source IS NOT NULL AND source LIKE ?)');
        $like = $pkg['source'] . '#%';
        $pid = (int) $pkg['id'];
        $st->bind_param('is', $pid, $like);
        $st->execute();
        $existing = $st->get_result()->fetch_all(MYSQLI_ASSOC);
        $bySource = [];
        foreach ($existing as $p) {
            if ((string) $p['source'] !== '') {
                $bySource[$p['source']] = $p;
            }
        }
        $used = [];
        foreach ($site['items'] as $sort => $item) {
            if ($item['price'] === null) {
                $entry['error'] = trim($entry['error'] . ' Harga "' . $item['price_raw'] . '" (' . $item['name'] . ') tidak terbaca, produk ini dilewati.');
                continue;
            }
            $p = $bySource[$item['key']] ?? null;
            if ($p === null) {
                // Same product re-created on the website (new widget id): match by name.
                foreach ($existing as $q) {
                    if (!isset($used[$q['id']]) && (int) $q['category'] === $pid && strcasecmp(trim($q['name']), $item['name']) === 0
                        && ((string) $q['source'] === '' || !in_array($q['source'], array_column($site['items'], 'key'), true))) {
                        $p = $q;
                        break;
                    }
                }
            }
            $item['sort'] = $sort + 1;
            $item['link'] = $site['url'];
            if ($p === null) {
                $entry['add'][] = $item;
                continue;
            }
            $used[$p['id']] = true;
            $changed = [];
            if ($p['name'] !== $item['name']) {
                $changed['name'] = [$p['name'], $item['name']];
            }
            if ((int) round((float) $p['price']) !== $item['price']) {
                $changed['price'] = [(int) $p['price'], $item['price']];
            }
            if (trim(str_replace("\r", '', $p['description'])) !== $item['description']) {
                $changed['description'] = [$p['description'], $item['description']];
            }
            if ($p['link'] !== $item['link']) {
                $changed['link'] = [$p['link'], $item['link']];
            }
            if ((int) $p['category'] !== $pid) {
                $changed['category'] = [(int) $p['category'], $pid];
            }
            if ((string) $p['source'] !== $item['key']) {
                $changed['source'] = [(string) $p['source'], $item['key']];
            }
            if ((int) $p['sort'] !== $item['sort']) {
                $changed['sort'] = [(int) $p['sort'], $item['sort']];
            }
            if (!(int) $p['on_site']) {
                $changed['on_site'] = [0, 1];
            }
            if ($changed) {
                $entry['update'][] = [$p, $item, $changed];
            } else {
                $entry['same']++;
            }
        }
        foreach ($existing as $p) {
            if (!isset($used[$p['id']]) && (string) $p['source'] !== '' && (int) $p['on_site'] && str_starts_with((string) $p['source'], $pkg['source'] . '#')) {
                $entry['hide'][] = $p;
            }
        }
        // Photos: the package's card photo on the website.
        $att = $photos[(string) $pkg['source']] ?? null;
        $photoUrl = $att ? sb_site_photo_url($att) : null;
        if ($photoUrl !== null) {
            $hidden = array_column($entry['hide'], 'id');
            foreach ($existing as $p) {
                if (isset($used[$p['id']]) && !in_array($p['id'], $hidden, true) && $p['image'] !== $photoUrl && !sb_is_admin_image((string) $p['image'])) {
                    $entry['photo_ids'][] = (int) $p['id'];
                }
            }
            if ($entry['photo_ids'] || $pkg['product_image'] !== $photoUrl) {
                $entry['photo'] = [$att, $photoUrl];
            }
        }
        $plan[] = $entry;
    }
    return $plan;
}

function sb_catalog_plan_counts(array $plan): array
{
    $c = ['add' => 0, 'update' => 0, 'hide' => 0, 'photo' => 0, 'errors' => 0];
    foreach ($plan as $e) {
        $c['photo'] += count($e['photo_ids'] ?? []) + (($e['photo'] ?? null) && !($e['photo_ids'] ?? []) ? 1 : 0);
        $c['add'] += count($e['add']);
        $c['update'] += count($e['update']);
        $c['hide'] += count($e['hide']);
        $c['errors'] += $e['error'] !== '' ? 1 : 0;
    }
    return $c;
}

/** Applies a plan from sb_catalog_plan() in one transaction. Returns counts. */
function sb_catalog_apply(array $plan, string $by): array
{
    $db = sb_db();
    // DDL would end the transaction, so the settings table is made first.
    $db->query("CREATE TABLE IF NOT EXISTS sb_settings (name VARCHAR(40) NOT NULL PRIMARY KEY, value TEXT NOT NULL) DEFAULT CHARSET=utf8mb4");
    $db->begin_transaction();
    try {
        $ins = $db->prepare('INSERT INTO products (name, description, price, promo, category, image, total_order, link, active, on_site, source, sort) VALUES (?, ?, ?, ?, ?, ?, 0, ?, 1, 1, ?, ?)');
        // A product first linked to the website (an older app product with the
        // same name) is shown again; MySQL applies SET left to right, so this
        // reads the old source.
        $upd = $db->prepare('UPDATE products SET active = IF(source IS NULL OR source = \'\', 1, active), name = ?, description = ?, price = ?, link = ?, category = ?, source = ?, sort = ?, on_site = 1 WHERE id = ?');
        $hide = $db->prepare('UPDATE products SET on_site = 0 WHERE id = ?');
        $link = $db->prepare('UPDATE packages SET link = ? WHERE id = ?');
        foreach ($plan as $e) {
            $pid = (int) $e['package']['id'];
            if ($e['url'] !== '' && $e['url'] !== (string) $e['package']['link']) {
                $link->bind_param('si', $e['url'], $pid);
                $link->execute();
            }
            $img = (string) $e['package']['product_image'];
            if ($e['photo'] && sb_site_photo_copy((int) $e['photo'][0])) {
                $img = $e['photo'][1];
                $st = $db->prepare('UPDATE packages SET product_image = ? WHERE id = ?');
                $st->bind_param('si', $img, $pid);
                $st->execute();
                $pic = $db->prepare('UPDATE products SET image = ? WHERE id = ?');
                foreach ($e['photo_ids'] as $id) {
                    $pic->bind_param('si', $img, $id);
                    $pic->execute();
                }
            }
            foreach ($e['add'] as $it) {
                $label = $it['ribbon'] !== '' ? $it['ribbon'] : (stripos($it['bonus'], 'hadiah') !== false ? 'Bonus Hadiah' : '');
                $price = (float) $it['price'];
                $ins->bind_param('ssdsisssi', $it['name'], $it['description'], $price, $label, $pid, $img, $it['link'], $it['key'], $it['sort']);
                $ins->execute();
            }
            foreach ($e['update'] as [$p, $it]) {
                $price = (float) $it['price'];
                $id = (int) $p['id'];
                $upd->bind_param('ssdsisii', $it['name'], $it['description'], $price, $it['link'], $pid, $it['key'], $it['sort'], $id);
                $upd->execute();
            }
            foreach ($e['hide'] as $p) {
                $id = (int) $p['id'];
                $hide->bind_param('i', $id);
                $hide->execute();
            }
        }
        // Promo prices written as "Mulai dari Rp ..." follow the cheapest product.
        foreach ($db->query("SELECT id, package, price FROM promo WHERE package > 0 AND price LIKE 'Mulai dari Rp%'")->fetch_all(MYSQLI_ASSOC) as $pr) {
            $m = $db->query('SELECT MIN(price) AS m FROM products WHERE active = 1 AND on_site = 1 AND category = ' . (int) $pr['package'])->fetch_assoc()['m'];
            $txt = $m !== null ? 'Mulai dari ' . sb_rupiah($m) : '';
            if ($txt !== '' && $txt !== $pr['price']) {
                $st = $db->prepare('UPDATE promo SET price = ? WHERE id = ?');
                $pid = (int) $pr['id'];
                $st->bind_param('si', $txt, $pid);
                $st->execute();
            }
        }
        $c = sb_catalog_plan_counts($plan);
        $note = json_encode(['at' => date('c'), 'by' => $by] + $c);
        $st = $db->prepare("REPLACE INTO sb_settings (name, value) VALUES ('catalog_sync', ?)");
        $st->bind_param('s', $note);
        $st->execute();
        $db->commit();
        return $c;
    } catch (Throwable $t) {
        $db->rollback();
        throw $t;
    }
}

function sb_catalog_last_sync(): ?array
{
    try {
        $r = sb_db()->query("SELECT value FROM sb_settings WHERE name = 'catalog_sync'");
    } catch (mysqli_sql_exception) {
        return null; // no sync yet
    }
    $row = $r ? $r->fetch_assoc() : null;
    return $row ? json_decode((string) $row['value'], true) : null;
}

const SB_HERO_IMG_DIR = '/home/sahaba89/public_html/sahabat_bumil/banner';
const SB_HERO_IMG_URL = 'https://sahabataqiqah.co.id/sahabat_bumil/banner';

/**
 * The website's home-page hero: the first section of the front page, a
 * background slideshow (or one background photo) under a heading. Returns
 * ['ids' => [attachment id...], 'title' => "line 1\nline 2"] or null.
 */
function sb_site_hero(): ?array
{
    $front = (int) get_option('page_on_front');
    $data = $front ? json_decode((string) get_post_meta($front, '_elementor_data', true), true) : null;
    if (!is_array($data)) {
        return null;
    }
    foreach ($data as $sec) {
        $s = $sec['settings'] ?? [];
        $ids = array_values(array_filter(array_map(fn ($g) => (int) ($g['id'] ?? 0), $s['background_slideshow_gallery'] ?? [])));
        if (!$ids && !empty($s['background_image']['id'])) {
            $ids = [(int) $s['background_image']['id']];
        }
        if (!$ids) {
            continue;
        }
        $title = '';
        $find = function (array $els) use (&$find, &$title): void {
            foreach ($els as $e) {
                if ($title === '' && ($e['widgetType'] ?? '') === 'heading') {
                    $t = preg_replace('~<br\s*/?>~i', "\n", (string) ($e['settings']['title'] ?? ''));
                    $t = html_entity_decode(strip_tags((string) $t), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $title = implode("\n", array_filter(array_map('trim', explode("\n", $t)), 'strlen'));
                }
                if (!empty($e['elements']) && is_array($e['elements'])) {
                    $find($e['elements']);
                }
            }
        };
        $find($sec['elements'] ?? []);
        return ['ids' => $ids, 'title' => $title];
    }
    return null;
}

/** The hero the app shows now (table sb_settings, name "hero"), or null. */
function sb_hero_saved(): ?array
{
    try {
        $r = sb_db()->query("SELECT value FROM sb_settings WHERE name = 'hero'");
    } catch (mysqli_sql_exception) {
        return null;
    }
    $row = $r ? $r->fetch_assoc() : null;
    return $row ? json_decode((string) $row['value'], true) : null;
}

/**
 * Website hero compared with the app's: ['site' => hero or null, 'images' =>
 * [app url...], 'changed' => bool].
 */
function sb_hero_plan(): array
{
    $site = sb_site_hero();
    $images = [];
    foreach ($site['ids'] ?? [] as $id) {
        $file = (string) get_attached_file($id);
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if ($file !== '' && in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $images[] = SB_HERO_IMG_URL . '/hero_' . $id . '.' . $ext;
        }
    }
    $saved = sb_hero_saved();
    $changed = $site !== null && $images
        && (($saved['images'] ?? null) !== $images || ($saved['title'] ?? null) !== $site['title']);
    return ['site' => $site, 'images' => $images, 'changed' => $changed];
}

/** Copies the website's hero photos for the app and saves the hero. */
function sb_hero_apply(array $plan): bool
{
    if (!$plan['changed']) {
        return false;
    }
    foreach ($plan['site']['ids'] as $id) {
        $file = (string) get_attached_file($id);
        $dest = SB_HERO_IMG_DIR . '/hero_' . $id . '.' . strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if (!is_file($dest)) {
            if (!@copy($file, $dest)) {
                throw new RuntimeException('Foto hero tidak bisa disalin: ' . basename($file));
            }
            @chmod($dest, 0644);
        }
    }
    $db = sb_db();
    $db->query("CREATE TABLE IF NOT EXISTS sb_settings (name VARCHAR(40) NOT NULL PRIMARY KEY, value TEXT NOT NULL) DEFAULT CHARSET=utf8mb4");
    $v = json_encode(['images' => $plan['images'], 'title' => $plan['site']['title']], JSON_UNESCAPED_SLASHES);
    $st = $db->prepare("REPLACE INTO sb_settings (name, value) VALUES ('hero', ?)");
    $st->bind_param('s', $v);
    $st->execute();
    return true;
}

/** WhatsApp number the app sends orders to (table `setup`). */
function sb_order_wa(): string
{
    $r = sb_db()->query('SELECT wa_number FROM setup LIMIT 1')->fetch_assoc();
    return (string) ($r['wa_number'] ?? '');
}
