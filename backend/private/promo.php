<?php
// "Promo hari ini" on the app's Aqiqah page (api/get_promo.php): three random
// packages marked as promo in aqiqahon, the ordering system on this server
// (Django, database sahaba89_aqiqahon, tables apps_package and apps_category).
// Only packages priced at or above aqiqahon's lowest promo limit (apps_promo,
// e.g. "Transaksi di atas 2 juta") count, as aqiqahon gives no gift below it.
// The pick changes once a day (Asia/Jakarta): everyone sees the same three.
//
// aqiqahon has no photos and its own ids, so each package is matched to the
// app's catalog by name: the aqiqahon category to an app package ("Paket
// Laki-Laki"), the aqiqahon package to a product of that app package
// ("Berkah" -> "Paket Berkah"). The card opens that product in the app.
// Packages the app doesn't sell (Qurban, raw "Mentah" goats, ...) are left out.
//
// Read-only: the app's database user only needs SELECT on sahaba89_aqiqahon.
declare(strict_types=1);

const SB_AQIQAHON_DB = 'sahaba89_aqiqahon';
const SB_PROMO_COUNT = 3;
const SB_PROMO_TZ = 'Asia/Jakarta';
const SB_PROMO_APP_URL = 'https://sahabataqiqah.co.id/sahabat_bumil/';
const SB_PROMO_APP_DIR = '/home/sahaba89/public_html/sahabat_bumil/';
// The app shows the promo photo with a fixed height and no width (as wide as
// the picture comes out), so it must have the card's shape: 400×262.
const SB_PROMO_IMG_W = 400;
const SB_PROMO_IMG_H = 262;

/**
 * URL of a copy of an app photo cropped to the promo card (promo/card_<name>.jpg),
 * made once. Returns the photo itself when it can't be made.
 */
function sb_promo_card_image(string $url): string
{
    if (!str_starts_with($url, SB_PROMO_APP_URL) || !preg_match('~^(products|packages)/([\w.-]+)\.(jpe?g|png|webp)$~i', substr($url, strlen(SB_PROMO_APP_URL)), $m)) {
        return $url;
    }
    $name = 'card_' . $m[2] . '.jpg';
    $dest = SB_PROMO_APP_DIR . 'promo/' . $name;
    if (!is_file($dest)) {
        $src = @imagecreatefromstring((string) @file_get_contents(SB_PROMO_APP_DIR . $m[1] . '/' . $m[2] . '.' . $m[3]));
        if (!$src) {
            return $url;
        }
        [$w, $h] = [imagesx($src), imagesy($src)];
        $scale = max(SB_PROMO_IMG_W / $w, SB_PROMO_IMG_H / $h);
        [$cw, $ch] = [(int) round(SB_PROMO_IMG_W / $scale), (int) round(SB_PROMO_IMG_H / $scale)];
        $out = imagecreatetruecolor(SB_PROMO_IMG_W, SB_PROMO_IMG_H);
        imagecopyresampled($out, $src, 0, 0, intdiv($w - $cw, 2), intdiv($h - $ch, 2), SB_PROMO_IMG_W, SB_PROMO_IMG_H, $cw, $ch);
        $tmp = $dest . '.tmp';
        if (!imagejpeg($out, $tmp, 85) || !rename($tmp, $dest)) {
            @unlink($tmp);
            return $url;
        }
        @chmod($dest, 0644);
    }
    return SB_PROMO_APP_URL . 'promo/' . $name;
}

/** Name as compared between aqiqahon and the app: "Paket Berkah" ~ "Berkah". */
function sb_promo_norm(string $name): string
{
    $n = strtolower(trim((string) preg_replace('/\s+/', ' ', $name)));
    $n = (string) preg_replace('/ - paket /', ' ', $n);     // "Nasi Kuning - Paket A" ~ "Nasi Kuning A"
    return (string) preg_replace('/^(paket|tipe) /', '', $n);
}

/** The app product of $products (one app package) that an aqiqahon package name stands for. */
function sb_promo_match_product(string $aqName, string $aqCategory, array $aqPrices, array $products): ?array
{
    $aq = sb_promo_norm($aqName);
    // "Prasmanan A" in category "Paket Prasmanan" ~ app product "Paket A"
    $short = trim(str_replace(' ' . sb_promo_norm($aqCategory) . ' ', ' ', " $aq "));
    foreach ($products as $p) {
        $app = sb_promo_norm($p['name']);
        if ($app === $aq || $app === $short) {
            return $p;
        }
    }
    foreach ($products as $p) {
        // "VIP Laki-Laki" ~ app product "Paket VIP"
        $app = sb_promo_norm($p['name']);
        if ($aq === "$app laki-laki" || $aq === "$app perempuan") {
            return $p;
        }
    }
    // "Nasi Box A" ~ app product "Nasi Putih - Paket A": same letter, same price.
    $letter = (string) strrchr(" $aq", ' ');
    $price = sb_promo_min_price($aqPrices);
    $found = array_filter($products, fn ($p) => strlen($letter) === 2 && str_ends_with(sb_promo_norm($p['name']), $letter) && (int) $p['price'] === $price);
    return count($found) === 1 ? reset($found) : null;
}

/** Lowest price of an aqiqahon package (male/female goat; 0 = not sold), or 0. */
function sb_promo_min_price(array $aq): int
{
    $prices = array_filter([(int) $aq['male_price'], (int) $aq['female_price']], fn ($v) => $v > 0);
    return $prices ? min($prices) : 0;
}

function sb_promo_price(array $aq): string
{
    $text = 'Rp ' . number_format(sb_promo_min_price($aq), 0, ',', '.');
    $prices = array_filter([(int) $aq['male_price'], (int) $aq['female_price']], fn ($v) => $v > 0);
    return count(array_unique($prices)) > 1 ? 'Mulai dari ' . $text : $text;
}

/**
 * Every promo card that can be shown, one per app product (aqiqahon has a
 * copy of some packages per sales area). $aqRows: active promo packages of
 * active categories; $appPackages/$appProducts: what the app shows;
 * $minPrice: the lowest promo limit (a package counts from its lowest price).
 */
function sb_promo_candidates(array $aqRows, array $appPackages, array $appProducts, int $minPrice = 1): array
{
    $packages = [];
    foreach ($appPackages as $k) {
        $packages[sb_promo_norm($k['name'])] = $k;
    }
    $products = [];
    foreach ($appProducts as $p) {
        $products[$p['category']][] = $p;
    }

    $out = [];
    foreach ($aqRows as $aq) {
        $k = $packages[sb_promo_norm($aq['category_name'])] ?? null;
        $p = $k && sb_promo_min_price($aq) >= max(1, $minPrice)
            ? sb_promo_match_product($aq['package_name'], $aq['category_name'], $aq, $products[$k['id']] ?? [])
            : null;
        if ($p === null) {
            continue;
        }
        $box = (int) $aq['box'];
        $out['p' . $p['id']] ??= [
            'group' => (string) $k['id'],
            'title' => $p['name'],
            'description' => $k['name'] . ($box > 0 ? " · $box box" : ''),
            'price' => sb_promo_price($aq),
            'label' => trim((string) $p['promo']) !== '' ? trim($p['promo']) : 'Promo',
            'image' => (string) $p['image'] !== '' ? $p['image'] : $k['product_image'],
            'package' => '0',
            'product' => (string) $p['id'],
        ];
    }
    ksort($out); // same order every time, so a day's pick stays the same
    return array_values($out);
}

function sb_promo_today(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone(SB_PROMO_TZ)))->format('Y-m-d');
}

/**
 * $n random cards, from different app packages while there are enough of
 * them. The same $day and candidates always give the same cards.
 */
function sb_promo_pick(array $candidates, int $n = SB_PROMO_COUNT, ?string $day = null): array
{
    $random = new \Random\Randomizer(new \Random\Engine\Mt19937(crc32('sb-promo-' . ($day ?? sb_promo_today()))));
    $candidates = $random->shuffleArray($candidates);
    $picked = [];
    $groups = [];
    foreach ($candidates as $i => $c) {
        if (count($picked) < $n && !isset($groups[$c['group']])) {
            $picked[] = $c;
            $groups[$c['group']] = true;
            unset($candidates[$i]);
        }
    }
    foreach ($candidates as $c) {
        if (count($picked) >= $n) {
            break;
        }
        $picked[] = $c;
    }
    foreach ($picked as $i => &$c) {
        unset($c['group']);
        $c['image'] = sb_promo_card_image($c['image']);
        $c = ['id' => (string) ($i + 1)] + $c;
    }
    return $picked;
}

/** Today's promo cards from aqiqahon (none when it has no promo), or null when it can't be read. */
function sb_promo_from_aqiqahon(mysqli $con): ?array
{
    try {
        $db = SB_AQIQAHON_DB;
        $aq = $con->query(
            "SELECT p.package_name, p.male_price, p.female_price, p.box, c.category_name
               FROM `$db`.apps_package p JOIN `$db`.apps_category c ON c.category_id = p.category_id
              WHERE p.promo = 1 AND p.active = 1 AND c.active = 1
              ORDER BY p.package_id"
        )->fetch_all(MYSQLI_ASSOC);
        $min = $con->query("SELECT MIN(promo_limit) AS m FROM `$db`.apps_promo WHERE promo_limit > 0")->fetch_assoc()['m'];
        $packages = $con->query('SELECT id, name, product_image FROM packages WHERE active = 1')->fetch_all(MYSQLI_ASSOC);
        $products = $con->query('SELECT id, category, name, price, promo, image FROM products WHERE active = 1 AND on_site = 1')->fetch_all(MYSQLI_ASSOC);
    } catch (Throwable $t) {
        return null;
    }
    if (str_starts_with($con->character_set_name(), 'latin1')) {
        // The app's API connection is latin1 (legacy.php); build the cards in UTF-8.
        $utf8 = fn (array $rows) => array_map(fn ($r) => array_map(fn ($v) => is_string($v) ? mb_convert_encoding($v, 'UTF-8', 'ISO-8859-1') : $v, $r), $rows);
        [$aq, $packages, $products] = [$utf8($aq), $utf8($packages), $utf8($products)];
    }
    if ($min === null) {
        return []; // no promo limits: aqiqahon gives no promo gifts at all
    }
    return sb_promo_pick(sb_promo_candidates($aq, $packages, $products, (int) $min));
}
