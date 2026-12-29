<?php
declare(strict_types=1);
require dirname(__DIR__, 3) . '/sahabat_bumil_private/products.php';

$phone = sb_admin_require();
$db = sb_db();

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$product = null;
if ($id > 0) {
    $product = sb_product($id);
    if (!$product) {
        sb_flash('Produk tidak ditemukan.', 'err');
        header('Location: produk.php');
        exit;
    }
}
$packages = sb_packages();
$pkgId = (int) ($product['category'] ?? ($_GET['package'] ?? $_POST['category'] ?? 0));
$pkg = $pkgId > 0 ? sb_package($pkgId) : null;
if (!$product) {
    $product = ['id' => 0, 'name' => '', 'description' => '', 'price' => '', 'promo' => '', 'category' => $pkgId,
        'image' => (string) ($pkg['product_image'] ?? ''), 'link' => (string) ($pkg['link'] ?? ''), 'active' => 1, 'on_site' => 1,
        'source' => null, 'n_orders' => 0, 'total_order' => 0];
}
$synced = (string) $product['source'] !== '';
$descText = sb_desc_to_text((string) $product['description']);

$errors = [];
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    sb_csrf_check();
    $back = 'Location: produk.php#paket-' . (int) $product['category'];

    if (($_POST['action'] ?? '') === 'delete' && $id > 0) {
        if ($synced || (int) $product['n_orders'] > 0) {
            sb_flash('Produk ini tidak bisa dihapus (dari website atau sudah pernah dipesan). Sembunyikan saja.', 'err');
            header('Location: produk_edit.php?id=' . $id);
            exit;
        }
        $st = $db->prepare('DELETE FROM fav_prods WHERE prod_id = ?');
        $st->bind_param('i', $id);
        $st->execute();
        $st = $db->prepare('DELETE FROM products WHERE id = ?');
        $st->bind_param('i', $id);
        $st->execute();
        sb_catalog_drop_image((string) $product['image']);
        sb_flash('Produk "' . $product['name'] . '" dihapus.');
        header($back);
        exit;
    }

    $old = $product;
    $product['promo'] = sb_latin1(trim((string) ($_POST['promo'] ?? '')));
    $product['active'] = ($_POST['active'] ?? '1') === '1' ? 1 : 0;
    if (!$synced) {
        $product['name'] = sb_latin1(trim((string) ($_POST['name'] ?? '')));
        $product['category'] = (int) ($_POST['category'] ?? 0);
        $priceRaw = preg_replace('/[^\d]/', '', (string) ($_POST['price'] ?? ''));
        $product['price'] = $priceRaw === '' ? '' : (int) $priceRaw;
        $descText = sb_latin1(trim((string) ($_POST['description'] ?? '')));
        $product['description'] = sb_desc_to_html($descText);
        $product['link'] = trim((string) ($_POST['link'] ?? ''));
        if ($product['name'] === '') {
            $errors[] = 'Nama produk wajib diisi.';
        } elseif (mb_strlen($product['name']) > 60) {
            $errors[] = 'Nama produk maksimal 60 karakter.';
        }
        if (!sb_package((int) $product['category'])) {
            $errors[] = 'Pilih paket untuk produk ini.';
        }
        if ($product['price'] === '' || $product['price'] <= 0) {
            $errors[] = 'Harga wajib diisi (angka rupiah).';
        }
        if ($product['link'] !== '' && !preg_match('~^https?://\S+$~i', $product['link'])) {
            $errors[] = 'Tautan harus diawali http:// atau https://';
        } elseif (strlen($product['link']) > 120) {
            $errors[] = 'Tautan terlalu panjang (maksimal 120 karakter).';
        }
    }
    if (mb_strlen($product['promo']) > 20) {
        $errors[] = 'Label maksimal 20 karakter.';
    }

    $cur = (string) ($_POST['image_url'] ?? '');
    if (str_starts_with($cur, SB_PRODUCT_IMG_URL . '/')) {
        $product['image'] = $cur;
    }
    [$url, $imgError] = sb_save_upload_image('image', SB_PRODUCT_IMG_DIR, SB_PRODUCT_IMG_URL, 'up_product', 900);
    if ($imgError !== '') {
        $errors[] = $imgError;
    } elseif ($url !== '') {
        $product['image'] = $url;
    }
    if (!$errors && $product['image'] === '') {
        $errors[] = 'Produk wajib punya gambar.';
    }

    if (!$errors) {
        $price = (float) $product['price'];
        $cat = (int) $product['category'];
        if ($id > 0) {
            $st = $db->prepare('UPDATE products SET name = ?, description = ?, price = ?, promo = ?, category = ?, image = ?, link = ?, active = ? WHERE id = ?');
            $st->bind_param('ssdsissii', $product['name'], $product['description'], $price, $product['promo'], $cat, $product['image'], $product['link'], $product['active'], $id);
            $st->execute();
            if ($old['image'] !== $product['image']) {
                sb_catalog_drop_image((string) $old['image']);
            }
            sb_flash('Produk disimpan.');
        } else {
            $sort = (int) $db->query('SELECT COALESCE(MAX(sort), 0) + 1 AS s FROM products WHERE category = ' . $cat)->fetch_assoc()['s'];
            $st = $db->prepare('INSERT INTO products (name, description, price, promo, category, image, total_order, link, active, on_site, source, sort) VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, 1, NULL, ?)');
            $st->bind_param('ssdsissii', $product['name'], $product['description'], $price, $product['promo'], $cat, $product['image'], $product['link'], $product['active'], $sort);
            $st->execute();
            $id = (int) $db->insert_id;
            sb_flash('Produk baru ditambahkan.');
        }
        header('Location: produk_edit.php?id=' . $id);
        exit;
    }
}

$isNew = $id === 0;
$pkgName = '';
foreach ($packages as $k) {
    if ((int) $k['id'] === (int) $product['category']) {
        $pkgName = (string) $k['name'];
    }
}
sb_admin_page_start($isNew ? 'Produk Baru' : 'Ubah Produk', $phone);
?>
<div class="head">
  <div>
    <a class="link" href="produk.php#paket-<?= (int) $product['category'] ?>">← Semua produk</a>
    <h1><?= $isNew ? 'Produk baru' : sb_h($product['name']) ?>
      <?php if (!$isNew && !(int) $product['on_site']): ?><span class="badge off">Sudah tidak ada di website</span>
      <?php elseif (!$isNew && !(int) $product['active']): ?><span class="badge off">Disembunyikan</span><?php endif; ?></h1>
    <?php if (!$isNew): ?><p class="muted"><?= sb_h($pkgName) ?> · dipesan <?= (int) $product['total_order'] ?> kali lewat aplikasi</p><?php endif; ?>
  </div>
</div>

<?php if ($errors): ?>
  <div class="flash err"><?= implode('<br>', array_map('sb_h', $errors)) ?></div>
<?php endif; ?>

<?php if ($synced): ?>
  <div class="card note">Nama, harga, dan isi produk ini diambil dari
    <a href="<?= sb_h($product['link']) ?>" target="_blank" rel="noopener">halaman paket di website</a>.
    Untuk mengubahnya, ubah di website lalu tekan <b>Sinkronkan dari website</b>. Fotonya mengikuti foto paket di website, kecuali Bunda mengunggah gambar sendiri di sini. Label dan status tampil juga bisa diatur di sini.</div>
<?php endif; ?>

<div class="editor-wrap product-wrap">
  <form class="card form" method="post" enctype="multipart/form-data" action="produk_edit.php<?= $isNew ? '' : '?id=' . $id ?>">
    <input type="hidden" name="csrf" value="<?= sb_h(sb_csrf_token()) ?>">
    <input type="hidden" name="id" value="<?= $id ?>">
    <input type="hidden" name="image_url" value="<?= sb_h($product['image']) ?>">
    <input type="hidden" name="MAX_FILE_SIZE" value="<?= SB_ARTICLE_IMG_MAX_BYTES ?>">

    <?php if ($synced): ?>
      <div class="readonly">
        <div><span class="label">Nama</span><?= sb_h($product['name']) ?></div>
        <div><span class="label">Harga</span><?= sb_rupiah($product['price']) ?></div>
        <div><span class="label">Paket</span><?= sb_h($pkgName) ?></div>
      </div>
      <div class="field"><span class="label">Isi paket</span><div class="desc-box"><?= $product['description'] ?></div></div>
    <?php else: ?>
      <label>Nama produk
        <input type="text" name="name" maxlength="60" required value="<?= sb_h($product['name']) ?>" data-pv="name">
      </label>
      <div class="grid2">
        <label>Paket
          <select name="category" required>
            <option value="">Pilih paket…</option>
            <?php foreach ($packages as $k): ?>
              <option value="<?= (int) $k['id'] ?>" <?= (int) $k['id'] === (int) $product['category'] ? 'selected' : '' ?>><?= sb_h($k['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Harga (Rp)
          <input type="text" inputmode="numeric" name="price" required value="<?= $product['price'] === '' ? '' : number_format((float) $product['price'], 0, ',', '.') ?>" data-pv="price">
        </label>
      </div>
      <label>Isi paket <span class="opt">(satu baris satu poin)</span>
        <textarea name="description" rows="8" data-pv="desc"><?= sb_h($descText) ?></textarea>
      </label>
      <label>Tautan di pesan WhatsApp <span class="opt">(opsional, misalnya halaman paket di website)</span>
        <input type="url" name="link" maxlength="120" value="<?= sb_h($product['link']) ?>">
      </label>
    <?php endif; ?>

    <div class="field">
      <span class="label">Gambar</span>
      <div class="image-pick">
        <img id="img-preview" class="square" src="<?= sb_h($product['image']) ?>" alt="" <?= $product['image'] === '' ? 'hidden' : '' ?>>
        <div>
          <input type="file" name="image" id="image" data-preview="img-preview pv-img" accept="image/jpeg,image/png,image/webp">
          <p class="hint">JPG, PNG, atau WEBP, maksimal 5 MB. Gambar hampir persegi (seperti 400 × 412 px) paling pas di aplikasi.</p>
        </div>
      </div>
    </div>

    <div class="grid2">
      <label>Label <span class="opt">(opsional, pita oranye di pojok gambar)</span>
        <input type="text" name="promo" maxlength="20" placeholder="Misalnya: Terlaris" value="<?= sb_h($product['promo']) ?>" data-pv="label">
      </label>
      <label>Status
        <select name="active">
          <option value="1" <?= (int) $product['active'] ? 'selected' : '' ?>>Tampil di aplikasi</option>
          <option value="0" <?= (int) $product['active'] ? '' : 'selected' ?>>Disembunyikan</option>
        </select>
      </label>
    </div>
    <?php if (!(int) $product['on_site']): ?>
      <p class="hint warn">Produk ini sudah tidak ada di website, jadi tidak tampil di aplikasi walaupun statusnya "Tampil".</p>
    <?php endif; ?>

    <div class="actions">
      <button class="btn primary" type="submit">Simpan</button>
      <a class="btn" href="produk.php#paket-<?= (int) $product['category'] ?>">Batal</a>
    </div>
  </form>

  <div class="preview">
    <div class="pcard big" aria-hidden="true">
      <span class="pimg"><img id="pv-img" src="<?= sb_h($product['image']) ?>" alt="">
        <span class="plabel" id="pv-label" <?= $product['promo'] === '' ? 'hidden' : '' ?>><?= sb_h($product['promo']) ?></span></span>
      <span class="pname" id="pv-name"><?= sb_h($product['name'] ?: 'Nama produk') ?></span>
      <span class="pdesc" id="pv-desc"><?= $product['description'] ?></span>
      <span class="pprice" id="pv-price"><?= $product['price'] === '' ? 'Rp 0' : sb_rupiah($product['price']) ?></span>
    </div>
    <p class="hint center">Kartu produk seperti di halaman paket aplikasi</p>
  </div>
</div>

<?php if (!$isNew && !$synced && (int) $product['n_orders'] === 0): ?>
  <form class="danger card" method="post" action="produk_edit.php?id=<?= $id ?>" onsubmit="return confirm('Hapus produk ini secara permanen? Tindakan ini tidak bisa dibatalkan.');">
    <input type="hidden" name="csrf" value="<?= sb_h(sb_csrf_token()) ?>">
    <input type="hidden" name="action" value="delete">
    <div><b>Hapus produk</b><p class="muted">Produk hilang dari aplikasi dan tidak bisa dikembalikan. Untuk menyembunyikan sementara, ubah status.</p></div>
    <button class="btn danger" type="submit">Hapus</button>
  </form>
<?php endif;
sb_admin_page_end('products.js');
