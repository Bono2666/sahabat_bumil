<?php
declare(strict_types=1);
require dirname(__DIR__, 3) . '/sahabat_bumil_private/products.php';

const SB_PROMO_IMG_DIR = '/home/sahaba89/public_html/sahabat_bumil/promo';
const SB_PROMO_IMG_URL = 'https://sahabataqiqah.co.id/sahabat_bumil/promo';

$phone = sb_admin_require();
$db = sb_db();

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$st = $db->prepare('SELECT * FROM promo WHERE id = ?');
$st->bind_param('i', $id);
$st->execute();
$promo = $st->get_result()->fetch_assoc();
if (!$promo) {
    sb_flash('Promo tidak ditemukan.', 'err');
    header('Location: produk.php');
    exit;
}
$packages = sb_packages();

$errors = [];
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    sb_csrf_check();
    $limits = ['title' => [50, 'Judul'], 'description' => [80, 'Keterangan'], 'price' => [30, 'Teks harga'], 'label' => [15, 'Label']];
    foreach ($limits as $f => [$max, $label]) {
        $promo[$f] = sb_latin1(trim((string) ($_POST[$f] ?? '')));
        if (mb_strlen($promo[$f]) > $max) {
            $errors[] = "$label maksimal $max karakter.";
        }
    }
    if ($promo['title'] === '') {
        $errors[] = 'Judul wajib diisi.';
    }
    $promo['package'] = (int) ($_POST['package'] ?? 0);
    [$url, $imgError] = sb_save_upload_image('image', SB_PROMO_IMG_DIR, SB_PROMO_IMG_URL, 'up_promo', 1200);
    if ($imgError !== '') {
        $errors[] = $imgError;
    } elseif ($url !== '') {
        $promo['image'] = $url;
    }
    if (!$errors) {
        $st = $db->prepare('UPDATE promo SET title = ?, description = ?, price = ?, label = ?, image = ?, package = ? WHERE id = ?');
        $st->bind_param('sssssii', $promo['title'], $promo['description'], $promo['price'], $promo['label'], $promo['image'], $promo['package'], $id);
        $st->execute();
        sb_flash('Promo disimpan.');
        header('Location: produk.php');
        exit;
    }
}

sb_admin_page_start('Ubah Promo', $phone);
?>
<div class="head">
  <div>
    <a class="link" href="produk.php">← Semua produk</a>
    <h1>Ubah promo</h1>
    <p class="muted">Kartu promo di halaman Aqiqah aplikasi; menekannya membuka paket yang dipilih.</p>
  </div>
</div>

<?php if ($errors): ?>
  <div class="flash err"><?= implode('<br>', array_map('sb_h', $errors)) ?></div>
<?php endif; ?>

<div class="editor-wrap product-wrap">
  <form class="card form" method="post" enctype="multipart/form-data" action="promo_edit.php?id=<?= $id ?>">
    <input type="hidden" name="csrf" value="<?= sb_h(sb_csrf_token()) ?>">
    <input type="hidden" name="id" value="<?= $id ?>">
    <input type="hidden" name="MAX_FILE_SIZE" value="<?= SB_ARTICLE_IMG_MAX_BYTES ?>">
    <div class="grid2">
      <label>Judul <input type="text" name="title" maxlength="50" required value="<?= sb_h($promo['title']) ?>" data-pv="promo-title"></label>
      <label>Label <input type="text" name="label" maxlength="15" value="<?= sb_h($promo['label']) ?>" data-pv="promo-label"></label>
    </div>
    <label>Keterangan <input type="text" name="description" maxlength="80" value="<?= sb_h($promo['description']) ?>" data-pv="promo-desc"></label>
    <div class="grid2">
      <label>Teks harga <input type="text" name="price" maxlength="30" placeholder="Mulai dari Rp 1.650.000" value="<?= sb_h($promo['price']) ?>" data-pv="promo-price"></label>
      <label>Membuka paket
        <select name="package">
          <option value="0">—</option>
          <?php foreach ($packages as $k): ?>
            <option value="<?= (int) $k['id'] ?>" <?= (int) $k['id'] === (int) $promo['package'] ? 'selected' : '' ?>><?= sb_h($k['name']) ?> (mulai <?= $k['min_price'] !== null ? sb_rupiah($k['min_price']) : '-' ?>)</option>
          <?php endforeach; ?>
        </select>
      </label>
    </div>
    <div class="field">
      <span class="label">Gambar</span>
      <div class="image-pick">
        <img id="img-preview" src="<?= sb_h($promo['image']) ?>" alt="">
        <input type="file" name="image" accept="image/jpeg,image/png,image/webp" data-preview="img-preview pv-promo-img">
      </div>
    </div>
    <div class="actions">
      <button class="btn primary" type="submit">Simpan</button>
      <a class="btn" href="produk.php">Batal</a>
    </div>
  </form>
  <div class="preview">
    <div class="card promo-preview" aria-hidden="true">
      <img id="pv-promo-img" src="<?= sb_h($promo['image']) ?>" alt="">
      <span class="plabel" id="pv-promo-label"><?= sb_h($promo['label']) ?></span>
      <b id="pv-promo-title"><?= sb_h($promo['title']) ?></b>
      <span id="pv-promo-desc"><?= sb_h($promo['description']) ?></span>
      <span class="pprice" id="pv-promo-price"><?= sb_h($promo['price']) ?></span>
    </div>
  </div>
</div>
<?php
sb_admin_page_end('products.js');
