<?php
declare(strict_types=1);
require dirname(__DIR__, 3) . '/sahabat_bumil_private/products.php';

$phone = sb_admin_require();
$db = sb_db();

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$pkg = $id > 0 ? sb_package($id) : null;
if ($id > 0 && !$pkg) {
    sb_flash('Paket tidak ditemukan.', 'err');
    header('Location: produk.php');
    exit;
}
$pkg ??= ['id' => 0, 'name' => '', 'sub_title' => '', 'image' => '', 'recomended' => 0, 'active' => 1,
    'source' => '', 'sort' => 0, 'link' => '', 'product_image' => ''];
$nProducts = 0;
if ($id > 0) {
    $nProducts = (int) $db->query('SELECT COUNT(*) AS n FROM products WHERE category = ' . $id)->fetch_assoc()['n'];
}

$errors = [];
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    sb_csrf_check();
    if (($_POST['action'] ?? '') === 'delete' && $id > 0) {
        $refs = (int) $db->query("SELECT (SELECT COUNT(*) FROM promo WHERE package = $id) + (SELECT COUNT(*) FROM banner WHERE package = $id) AS n")->fetch_assoc()['n'];
        if ($nProducts > 0 || $refs > 0) {
            sb_flash('Paket yang masih punya produk, promo, atau banner tidak bisa dihapus. Sembunyikan saja.', 'err');
            header('Location: paket_edit.php?id=' . $id);
            exit;
        }
        $db->query('DELETE FROM packages WHERE id = ' . $id);
        sb_catalog_drop_image((string) $pkg['image']);
        sb_catalog_drop_image((string) $pkg['product_image']);
        sb_flash('Paket "' . $pkg['name'] . '" dihapus.');
        header('Location: produk.php');
        exit;
    }

    $old = $pkg;
    $pkg['name'] = sb_latin1(trim((string) ($_POST['name'] ?? '')));
    $pkg['sub_title'] = sb_latin1(trim((string) ($_POST['sub_title'] ?? '')));
    $pkg['recomended'] = isset($_POST['recomended']) ? 1 : 0;
    $pkg['active'] = ($_POST['active'] ?? '1') === '1' ? 1 : 0;
    $pkg['sort'] = (int) ($_POST['sort'] ?? 0);
    $pkg['source'] = sb_site_slug((string) ($_POST['source'] ?? ''));
    if ($pkg['name'] === '') {
        $errors[] = 'Nama paket wajib diisi.';
    } elseif (mb_strlen($pkg['name']) > 40) {
        $errors[] = 'Nama paket maksimal 40 karakter.';
    }
    if (mb_strlen($pkg['sub_title']) > 60) {
        $errors[] = 'Keterangan maksimal 60 karakter.';
    }
    if ($pkg['source'] !== '' && !preg_match('~^[a-z0-9_/-]+$~i', $pkg['source'])) {
        $errors[] = 'Halaman website harus berupa alamat halaman di sahabataqiqah.co.id.';
    }
    if ($pkg['source'] !== '') {
        $st = $db->prepare('SELECT name FROM packages WHERE source = ? AND id <> ?');
        $st->bind_param('si', $pkg['source'], $id);
        $st->execute();
        if ($dup = $st->get_result()->fetch_assoc()) {
            $errors[] = 'Halaman itu sudah dipakai paket "' . $dup['name'] . '".';
        }
    }

    foreach ([['image', 'icon', 'up_package', SB_PACKAGE_IMG_DIR, SB_PACKAGE_IMG_URL, 400], ['product_image', 'product_image_file', 'up_product', SB_PRODUCT_IMG_DIR, SB_PRODUCT_IMG_URL, 900]] as [$col, $field, $prefix, $dir, $base, $w]) {
        $cur = (string) ($_POST[$col . '_url'] ?? '');
        if (str_starts_with($cur, $base . '/')) {
            $pkg[$col] = $cur;
        }
        [$url, $imgError] = sb_save_upload_image($field, $dir, $base, $prefix, $w);
        if ($imgError !== '') {
            $errors[] = $imgError;
        } elseif ($url !== '') {
            $pkg[$col] = $url;
        }
    }
    if (!$errors && $pkg['image'] === '') {
        $errors[] = 'Paket wajib punya ikon.';
    }

    if (!$errors) {
        $src = $pkg['source'] === '' ? null : $pkg['source'];
        if ($id > 0) {
            $st = $db->prepare('UPDATE packages SET name = ?, sub_title = ?, image = ?, recomended = ?, active = ?, sort = ?, source = ?, product_image = ? WHERE id = ?');
            $st->bind_param('sssiiissi', $pkg['name'], $pkg['sub_title'], $pkg['image'], $pkg['recomended'], $pkg['active'], $pkg['sort'], $src, $pkg['product_image'], $id);
            $st->execute();
            foreach (['image', 'product_image'] as $col) {
                if ($old[$col] !== $pkg[$col]) {
                    sb_catalog_drop_image((string) $old[$col]);
                }
            }
        } else {
            if ($pkg['sort'] === 0) {
                $pkg['sort'] = (int) $db->query('SELECT COALESCE(MAX(sort), 0) + 1 AS s FROM packages')->fetch_assoc()['s'];
            }
            $st = $db->prepare('INSERT INTO packages (name, sub_title, image, recomended, active, sort, source, product_image) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $st->bind_param('sssiiiss', $pkg['name'], $pkg['sub_title'], $pkg['image'], $pkg['recomended'], $pkg['active'], $pkg['sort'], $src, $pkg['product_image']);
            $st->execute();
            $id = (int) $db->insert_id;
        }
        $msg = 'Paket disimpan.';
        if ($src !== null && $src !== (string) $old['source']) {
            $msg .= ' Tekan "Sinkronkan dari website" untuk mengambil produk dari halaman ' . $src . '.';
        }
        sb_flash($msg);
        header('Location: produk.php#paket-' . $id);
        exit;
    }
}

$isNew = $id === 0;
sb_admin_page_start($isNew ? 'Paket Baru' : 'Ubah Paket', $phone);
?>
<div class="head">
  <div>
    <a class="link" href="produk.php<?= $isNew ? '' : '#paket-' . $id ?>">← Semua produk</a>
    <h1><?= $isNew ? 'Paket baru' : 'Ubah paket' ?></h1>
    <?php if (!$isNew): ?><p class="muted"><?= $nProducts ?> produk</p><?php endif; ?>
  </div>
</div>

<?php if ($errors): ?>
  <div class="flash err"><?= implode('<br>', array_map('sb_h', $errors)) ?></div>
<?php endif; ?>

<div class="editor-wrap product-wrap">
  <form class="card form" method="post" enctype="multipart/form-data" action="paket_edit.php<?= $isNew ? '' : '?id=' . $id ?>">
    <input type="hidden" name="csrf" value="<?= sb_h(sb_csrf_token()) ?>">
    <input type="hidden" name="id" value="<?= $id ?>">
    <input type="hidden" name="image_url" value="<?= sb_h($pkg['image']) ?>">
    <input type="hidden" name="product_image_url" value="<?= sb_h($pkg['product_image']) ?>">
    <input type="hidden" name="MAX_FILE_SIZE" value="<?= SB_ARTICLE_IMG_MAX_BYTES ?>">

    <label>Nama paket
      <input type="text" name="name" maxlength="40" required value="<?= sb_h($pkg['name']) ?>" data-pv="pkg-name">
    </label>
    <label>Keterangan singkat <span class="opt">(maksimal 60 karakter)</span>
      <input type="text" name="sub_title" maxlength="60" value="<?= sb_h($pkg['sub_title']) ?>" data-pv="pkg-sub">
    </label>
    <label>Halaman paket di website <span class="opt">(kosongkan jika produknya diatur manual di sini)</span>
      <input type="text" name="source" placeholder="https://sahabataqiqah.co.id/laki-laki/" value="<?= $pkg['source'] ? sb_h(SB_SITE_URL . $pkg['source'] . '/') : '' ?>">
    </label>
    <p class="hint">Produk diambil dari kotak harga (Price Table Elementor) di halaman ini saat sinkronisasi.</p>

    <div class="grid2">
      <div class="field">
        <span class="label">Ikon paket</span>
        <div class="image-pick">
          <img id="icon-preview" class="icon" src="<?= sb_h($pkg['image']) ?>" alt="" <?= $pkg['image'] === '' ? 'hidden' : '' ?>>
          <input type="file" name="icon" accept="image/jpeg,image/png,image/webp" data-preview="icon-preview pv-icon">
        </div>
      </div>
      <div class="field">
        <span class="label">Gambar bawaan produk baru</span>
        <div class="image-pick">
          <img id="pimg-preview" class="square" src="<?= sb_h($pkg['product_image']) ?>" alt="" <?= $pkg['product_image'] === '' ? 'hidden' : '' ?>>
          <input type="file" name="product_image_file" accept="image/jpeg,image/png,image/webp" data-preview="pimg-preview">
        </div>
      </div>
    </div>
    <p class="hint">Gambar bawaan dipakai untuk produk yang baru masuk dari website; gambar tiap produk bisa diganti sendiri.</p>

    <div class="grid2">
      <label>Status
        <select name="active">
          <option value="1" <?= (int) $pkg['active'] ? 'selected' : '' ?>>Tampil di aplikasi</option>
          <option value="0" <?= (int) $pkg['active'] ? '' : 'selected' ?>>Disembunyikan</option>
        </select>
      </label>
      <label>Urutan <span class="opt">(kecil tampil lebih dulu)</span>
        <input type="number" name="sort" min="0" max="999" value="<?= (int) $pkg['sort'] ?>">
      </label>
    </div>
    <label class="check"><input type="checkbox" name="recomended" value="1" <?= (int) $pkg['recomended'] ? 'checked' : '' ?>>
      Tampilkan produknya di bagian <b>Rekomendasi</b> halaman Aqiqah</label>

    <div class="actions">
      <button class="btn primary" type="submit">Simpan</button>
      <a class="btn" href="produk.php">Batal</a>
    </div>
  </form>

  <div class="preview">
    <div class="pkg-head card pkg-preview" aria-hidden="true">
      <span class="pkg-icon"><img id="pv-icon" src="<?= sb_h($pkg['image']) ?>" alt=""></span>
      <div><h2 id="pv-pkg-name"><?= sb_h($pkg['name'] ?: 'Nama paket') ?></h2><p class="muted" id="pv-pkg-sub"><?= sb_h($pkg['sub_title']) ?></p></div>
    </div>
  </div>
</div>

<?php if (!$isNew && $nProducts === 0): ?>
  <form class="danger card" method="post" action="paket_edit.php?id=<?= $id ?>" onsubmit="return confirm('Hapus paket ini secara permanen?');">
    <input type="hidden" name="csrf" value="<?= sb_h(sb_csrf_token()) ?>">
    <input type="hidden" name="action" value="delete">
    <div><b>Hapus paket</b><p class="muted">Hanya bisa untuk paket tanpa produk, promo, atau banner.</p></div>
    <button class="btn danger" type="submit">Hapus</button>
  </form>
<?php endif;
sb_admin_page_end('products.js');
