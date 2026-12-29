<?php
// One-off: prepares the app's product tables for the admin and the website
// sync, then copies the website's prices into the app.
//
//   ssh aqiqahon php -- --dry-run < backend/tools/products_migrate.php   (report only)
//   ssh aqiqahon php < backend/tools/products_migrate.php                (apply)
//
// Safe to run again: columns and packages are only added when missing, and
// the backup tables are made once.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
$dry = in_array('--dry-run', $argv, true);
require getenv('HOME') . '/sahabat_bumil_private/products.php';
$db = sb_db();

function cols(mysqli $db, string $table): array
{
    return array_column($db->query("SHOW COLUMNS FROM `$table`")->fetch_all(MYSQLI_ASSOC), 'Type', 'Field');
}

// Website page => package. Existing packages keep their id (banners, promos
// and order history point at them); the rest are added.
// [id or null, name (max 40), subtitle (max 60), icon file, default product image, recommended]
$map = [
    'laki-laki' => [1, 'Paket Laki-Laki', 'Paket aqiqah untuk sang buah hati laki-laki.', null, 'product_laki_m.webp', 1],
    'perempuan' => [2, 'Paket Perempuan', 'Paket aqiqah untuk sang buah hati perempuan.', null, 'product_perempuan2_m.webp', 0],
    'vip' => [3, 'Paket VIP & Sultan', 'Pilihan paket aqiqah premium untuk sang buah hati.', null, 'product_vip_m.webp', 0],
    'kambing' => [4, 'Paket Kambing', 'Berbagai pilihan paket masakan kambing.', null, 'product_kambing_m.webp', 0],
    'snackbox_laki-laki' => [null, 'Snack Box Laki-Laki', 'Paket aqiqah nasi box + snack box, 2 ekor kambing.', 'ic_snack.png', 'product_snack box_m.webp', 0],
    'snackbox_perempuan' => [null, 'Snack Box Perempuan', 'Paket aqiqah nasi box + snack box, 1 ekor kambing.', 'ic_snack.png', 'product_snack box_m.webp', 0],
    'kebulinesia' => [9, 'Paket Kebulinesia', 'Paket nasi kebuli, menggunakan beras basmati.', null, 'product_kebulinesia_m.webp', 0],
    'nasibox' => [5, 'Paket Nasi Box', 'Pilihan nasi box aneka menu (tanpa masakan kambing).', null, 'product_nasi box_m.webp', 0],
    'mantul' => [null, 'Paket Mantul', 'Paket hemat, rasanya mantul.', 'ic_komplit.png', 'product_pahe_m.webp', 0],
    'dekorasi' => [10, 'Paket Dekorasi', 'Paket dekorasi aqiqah sesuai keinginan Anda.', null, 'product_dekorasi_m.webp', 0],
    'prasmanan' => [7, 'Paket Prasmanan', 'Pilihan paket aneka hidangan prasmanan.', null, 'product_prasmanan_m.webp', 0],
    'kambing_guling' => [8, 'Kambing Guling', 'Aneka pilihan paket kambing guling, cincang atau ekoran.', null, 'product_kambing guling_m.webp', 0],
    'dekorasi_laki-laki' => [null, 'Dekorasi Laki-Laki', 'Paket aqiqah 2 ekor kambing, free dekorasi.', 'ic_dekorasi.png', 'product_dekorasi_m.webp', 0],
    'dekorasi_perempuan' => [null, 'Dekorasi Perempuan', 'Paket aqiqah 1 ekor kambing, free dekorasi.', 'ic_dekorasi.png', 'product_dekorasi_m.webp', 0],
    'mantul1ekor' => [null, 'Paket Mantul 1 Ekor', 'Khusus Bekasi, Cikarang, Karawang. 1 ekor kambing betina.', 'ic_komplit.png', 'product_pahe_m.webp', 0],
    'mantul2ekor' => [null, 'Paket Mantul 2 Ekor', 'Khusus Bekasi, Cikarang, Karawang. 2 ekor kambing betina.', 'ic_komplit.png', 'product_pahe_m.webp', 0],
];

$pc = cols($db, 'products');
$kc = cols($db, 'packages');
$first = !isset($pc['source']);
echo $first ? "Kolom baru belum ada: migrasi pertama.\n" : "Kolom sudah ada.\n";

if ($dry) {
    echo "\n[dry-run] Paket yang akan dipakai:\n";
    foreach ($map as $slug => $m) {
        echo '  ' . ($m[0] ? '#' . $m[0] : 'baru') . "  $slug  →  {$m[1]}\n";
    }
    if ($first) {
        echo "Produk lama yang akan disembunyikan: " . $db->query('SELECT COUNT(*) AS n FROM products')->fetch_assoc()['n'] . "\n\n";
        require sb_wp_boot();
        $total = 0;
        foreach ($map as $slug => $m) {
            $site = sb_site_page_items($slug);
            echo "{$m[1]}  ({$site['url']}) {$site['error']}\n";
            foreach ($site['items'] as $it) {
                $total++;
                printf("    + %-36s %13s  %s\n", $it['name'], $it['price'] === null ? '?? ' . $it['price_raw'] : sb_rupiah($it['price']), $it['ribbon'] . ($it['bonus'] !== '' ? ' [bonus]' : ''));
            }
        }
        echo "Total produk dari website: $total\n";
        exit(0);
    }
} else {
    // 1. Backups (once)
    foreach (['products', 'packages', 'promo'] as $t) {
        $bak = $t . '_bak_20261229';
        if (!$db->query("SHOW TABLES LIKE '$bak'")->num_rows) {
            $db->query("CREATE TABLE `$bak` AS SELECT * FROM `$t`");
            echo "Backup $bak dibuat.\n";
        }
    }
    // 2. Columns
    $alter = [];
    if (!isset($pc['active'])) {
        $alter[] = 'ADD active TINYINT(1) NOT NULL DEFAULT 1';
    }
    if (!isset($pc['on_site'])) {
        $alter[] = 'ADD on_site TINYINT(1) NOT NULL DEFAULT 1';
    }
    if (!isset($pc['source'])) {
        $alter[] = 'ADD source VARCHAR(100) NULL DEFAULT NULL, ADD UNIQUE KEY uniq_source (source)';
    }
    if (!isset($pc['sort'])) {
        $alter[] = 'ADD sort INT NOT NULL DEFAULT 0';
    }
    if ($pc['name'] !== 'varchar(60)') {
        $alter[] = 'MODIFY name VARCHAR(60) NOT NULL';
    }
    if ($alter) {
        $db->query('ALTER TABLE products ' . implode(', ', $alter));
        echo "products: " . implode('; ', $alter) . "\n";
    }
    $alter = [];
    if (!isset($kc['active'])) {
        $alter[] = 'ADD active TINYINT(1) NOT NULL DEFAULT 1';
    }
    if (!isset($kc['source'])) {
        $alter[] = 'ADD source VARCHAR(100) NULL DEFAULT NULL';
    }
    if (!isset($kc['sort'])) {
        $alter[] = 'ADD sort INT NOT NULL DEFAULT 0';
    }
    if (!isset($kc['link'])) {
        $alter[] = "ADD link VARCHAR(160) NOT NULL DEFAULT ''";
    }
    if (!isset($kc['product_image'])) {
        $alter[] = "ADD product_image VARCHAR(160) NOT NULL DEFAULT ''";
    }
    if ($kc['name'] !== 'varchar(40)') {
        $alter[] = 'MODIFY name VARCHAR(40) NOT NULL';
    }
    if ($alter) {
        $db->query('ALTER TABLE packages ' . implode(', ', $alter));
        echo "packages: " . implode('; ', $alter) . "\n";
    }
    $db->query("CREATE TABLE IF NOT EXISTS sb_settings (name VARCHAR(40) NOT NULL PRIMARY KEY, value TEXT NOT NULL) DEFAULT CHARSET=utf8mb4");

    // 3. Packages
    $sort = 0;
    foreach ($map as $slug => [$id, $name, $sub, $icon, $img, $rec]) {
        $sort++;
        $imgUrl = SB_PRODUCT_IMG_URL . '/' . $img;
        $st = $db->prepare('SELECT id FROM packages WHERE source = ?');
        $st->bind_param('s', $slug);
        $st->execute();
        $have = $st->get_result()->fetch_assoc();
        if ($have) {
            continue; // already mapped in an earlier run: leave admin edits alone
        }
        if ($id !== null) {
            $st = $db->prepare('UPDATE packages SET name = ?, sub_title = ?, source = ?, sort = ?, product_image = ?, recomended = ?, active = 1 WHERE id = ?');
            $st->bind_param('sssisii', $name, $sub, $slug, $sort, $imgUrl, $rec, $id);
            $st->execute();
            echo "Paket #$id → $name ($slug)\n";
        } else {
            $iconUrl = SB_PACKAGE_IMG_URL . '/' . $icon;
            $st = $db->prepare('INSERT INTO packages (name, sub_title, image, recomended, source, sort, product_image, active) VALUES (?, ?, ?, ?, ?, ?, ?, 1)');
            $st->bind_param('sssisis', $name, $sub, $iconUrl, $rec, $slug, $sort, $imgUrl);
            $st->execute();
            echo "Paket baru #" . $db->insert_id . " $name ($slug)\n";
        }
    }

    // 4. The old app products are not on the website any more: hide them
    //    (kept for order history and favourites).
    if ($first) {
        $db->query('UPDATE products SET active = 0 WHERE source IS NULL');
        echo "Produk lama disembunyikan: " . $db->affected_rows . "\n";
    }
}

// 5. Website → app
require sb_wp_boot();
$plan = sb_catalog_plan();
foreach ($plan as $e) {
    printf("%-22s +%d ~%d -%d =%d %s\n", $e['package']['name'], count($e['add']), count($e['update']), count($e['hide']), $e['same'], $e['error']);
    foreach ($e['add'] as $it) {
        printf("    + %-34s %12s\n", $it['name'], sb_rupiah($it['price']));
    }
    foreach ($e['update'] as [$p, $it, $ch]) {
        printf("    ~ %-34s %s\n", $it['name'], implode(', ', array_keys($ch)));
    }
}
if ($dry) {
    exit(0);
}
$c = sb_catalog_apply($plan, 'migrasi');
echo "Sinkron: +{$c['add']} ~{$c['update']} -{$c['hide']}\n";

if ($first) {
    // 6. Nicer pictures for the tiers that have their own photo.
    $tier = ['Berkah' => 'product_berkah2_m.webp', 'Hemat' => 'product_pahe_m.webp', 'Ekonomis' => 'product_ekonomis2_m.webp', 'Medium' => 'product_medium_m.webp', 'Premium' => 'product_premium_m.webp'];
    foreach ($tier as $word => $file) {
        $url = SB_PRODUCT_IMG_URL . '/' . $file;
        $like = 'Paket ' . $word . '%';
        $st = $db->prepare("UPDATE products p JOIN packages k ON k.id = p.category SET p.image = ? WHERE k.source IN ('laki-laki', 'perempuan') AND p.name LIKE ?");
        $st->bind_param('ss', $url, $like);
        $st->execute();
    }
    $db->query("UPDATE products p JOIN packages k ON k.id = p.category SET p.image = '" . SB_PRODUCT_IMG_URL . "/product_sultan_m.webp' WHERE k.source = 'vip' AND p.name LIKE '%Sultan%'");
    $db->query("UPDATE products p JOIN packages k ON k.id = p.category SET p.image = '" . SB_PRODUCT_IMG_URL . "/product_snack box_m.webp' WHERE k.source = 'nasibox' AND p.name LIKE '%Snack Box%'");
    $db->query("UPDATE products p JOIN packages k ON k.id = p.category SET p.image = '" . SB_PRODUCT_IMG_URL . "/product_kebulinesia_m.webp' WHERE k.source = 'nasibox' AND p.name LIKE 'Nasi Kebuli%'");

    // 7. Keep the order counts of the old "Aqiqah Perempuan" tiers (same
    //    names on the website's Paket Perempuan) so "terlaris" stays meaningful.
    foreach ($db->query("SELECT id, name, total_order FROM products WHERE category = 2 AND source IS NULL AND total_order > 0")->fetch_all(MYSQLI_ASSOC) as $old) {
        $word = trim((string) preg_replace('/\s*\d+$/', '', $old['name']));
        $like = 'Paket ' . $word;
        $st = $db->prepare('UPDATE products SET total_order = total_order + ? WHERE category = 2 AND source IS NOT NULL AND name = ?');
        $n = (int) $old['total_order'];
        $st->bind_param('is', $n, $like);
        $st->execute();
        if ($st->affected_rows) {
            echo "Jumlah pesanan {$old['name']} ($n) → $like\n";
        }
    }
}

// 8. Promo prices ("Mulai dari ...") follow the cheapest product of their package.
foreach ($db->query('SELECT id, package, price FROM promo WHERE package > 0')->fetch_all(MYSQLI_ASSOC) as $pr) {
    $st = $db->prepare('SELECT MIN(price) AS m FROM products WHERE category = ? AND active = 1 AND on_site = 1');
    $pid = (int) $pr['package'];
    $st->bind_param('i', $pid);
    $st->execute();
    $m = $st->get_result()->fetch_assoc()['m'];
    if ($m !== null) {
        $txt = 'Mulai dari ' . sb_rupiah($m);
        if ($txt !== $pr['price']) {
            $st = $db->prepare('UPDATE promo SET price = ? WHERE id = ?');
            $id = (int) $pr['id'];
            $st->bind_param('si', $txt, $id);
            $st->execute();
            echo "Promo #$id: {$pr['price']} → $txt\n";
        }
    }
}
echo "Selesai.\n";
