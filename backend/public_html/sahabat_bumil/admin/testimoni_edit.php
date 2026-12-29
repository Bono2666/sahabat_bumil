<?php
declare(strict_types=1);
require dirname(__DIR__, 3) . '/sahabat_bumil_private/testimoni.php';

$phone = sb_admin_require();
$db = sb_db();

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$t = null;
if ($id > 0) {
    $t = sb_testi($id);
    if (!$t) {
        sb_flash('Testimoni tidak ditemukan.', 'err');
        header('Location: testimoni.php');
        exit;
    }
}
$isNew = $t === null;
$t ??= ['id' => 0, 'name' => '', 'description' => '', 'message' => '', 'image' => '', 'active' => 1, 'time' => null];
$form = ['name' => sb_testi_text($t['name']), 'description' => sb_testi_text($t['description']), 'message' => sb_testi_text($t['message'])];

$errors = [];
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    sb_csrf_check();

    if (($_POST['action'] ?? '') === 'delete' && !$isNew) {
        $st = $db->prepare('DELETE FROM testimoni WHERE id = ?');
        $st->bind_param('i', $id);
        $st->execute();
        sb_testi_drop_image((string) $t['image']);
        sb_flash('Testimoni dari ' . $form['name'] . ' dihapus.');
        header('Location: testimoni.php');
        exit;
    }

    foreach (['name', 'description', 'message'] as $f) {
        $form[$f] = trim(str_replace("\r", '', (string) ($_POST[$f] ?? '')));
    }
    $t['name'] = sb_testi_html($form['name']);
    $t['description'] = sb_testi_html($form['description']);
    $t['message'] = sb_testi_html($form['message'], true);
    $t['active'] = ($_POST['active'] ?? '1') === '1' ? 1 : 0;
    if ($form['name'] === '') {
        $errors[] = 'Nama wajib diisi.';
    }
    if ($form['message'] === '') {
        $errors[] = 'Isi testimoni wajib diisi.';
    }
    foreach (SB_TESTI_LIMITS as $f => $max) {
        if (mb_strlen($t[$f]) > $max) {
            $errors[] = ($f === 'name' ? 'Nama' : 'Keterangan') . " terlalu panjang (maksimal $max karakter; emoji dihitung beberapa karakter).";
        }
    }
    if (mb_strlen($t['message']) > 3000) {
        $errors[] = 'Isi testimoni terlalu panjang.';
    }

    $oldImage = (string) $t['image'];
    if (!$errors) {
        [$url, $imgError] = sb_save_upload_image('image', SB_TESTI_IMG_DIR, SB_TESTI_IMG_URL, 'up_testi', 1000);
        if ($imgError !== '') {
            $errors[] = $imgError;
        } elseif ($url !== '') {
            $t['image'] = $url;
        } elseif (($_POST['no_image'] ?? '') === '1') {
            $t['image'] = '';
        }
    }

    if (!$errors) {
        if ($isNew) {
            $st = $db->prepare('INSERT INTO testimoni (name, description, time, message, image, active) VALUES (?, ?, NOW(), ?, ?, ?)');
            $st->bind_param('ssssi', $t['name'], $t['description'], $t['message'], $t['image'], $t['active']);
            $st->execute();
            sb_flash('Testimoni dari ' . $form['name'] . ' ditambahkan.');
        } else {
            $st = $db->prepare('UPDATE testimoni SET name = ?, description = ?, message = ?, image = ?, active = ? WHERE id = ?');
            $st->bind_param('ssssii', $t['name'], $t['description'], $t['message'], $t['image'], $t['active'], $id);
            $st->execute();
            sb_flash('Testimoni disimpan.');
        }
        if ($oldImage !== '' && $oldImage !== $t['image']) {
            sb_testi_drop_image($oldImage);
        }
        header('Location: testimoni.php');
        exit;
    }
}

sb_admin_page_start($isNew ? 'Testimoni Baru' : 'Ubah Testimoni', $phone);
?>
<div class="head">
  <div>
    <a class="link" href="testimoni.php">← Semua testimoni</a>
    <h1><?= $isNew ? 'Testimoni baru' : 'Testimoni ' . sb_h($form['name']) ?>
      <?php if (!$isNew && !(int) $t['active']): ?><span class="badge off">Disembunyikan</span><?php endif; ?></h1>
  </div>
</div>

<?php if ($errors): ?>
  <div class="flash err"><?= implode('<br>', array_map('sb_h', $errors)) ?></div>
<?php endif; ?>

<div class="editor-wrap product-wrap testi-wrap">
  <form class="card form" method="post" enctype="multipart/form-data" action="testimoni_edit.php<?= $isNew ? '' : '?id=' . $id ?>">
    <input type="hidden" name="csrf" value="<?= sb_h(sb_csrf_token()) ?>">
    <input type="hidden" name="id" value="<?= (int) $id ?>">
    <input type="hidden" name="MAX_FILE_SIZE" value="<?= SB_ARTICLE_IMG_MAX_BYTES ?>">
    <div class="grid2">
      <label>Nama <input type="text" name="name" maxlength="<?= SB_TESTI_LIMITS['name'] ?>" required value="<?= sb_h($form['name']) ?>" data-pv="tname"></label>
      <label>Keterangan <span class="opt">(opsional: kota, profesi)</span>
        <input type="text" name="description" maxlength="<?= SB_TESTI_LIMITS['description'] ?>" placeholder="Misalnya: Tangerang" value="<?= sb_h($form['description']) ?>" data-pv="tdesc"></label>
    </div>
    <label>Isi testimoni
      <textarea name="message" rows="8" required data-pv="tmsg"><?= sb_h($form['message']) ?></textarea>
    </label>
    <div class="field">
      <span class="label">Foto <span class="opt">(opsional)</span></span>
      <div class="image-pick">
        <img id="img-preview" class="wide" src="<?= sb_h($t['image']) ?>" alt="" <?= $t['image'] === '' ? 'hidden' : '' ?>>
        <div>
          <input type="file" name="image" id="image" data-preview="img-preview pv-timg" accept="image/jpeg,image/png,image/webp">
          <p class="hint">JPG, PNG, atau WEBP, maksimal 5 MB. Di aplikasi foto dipotong melebar (2 : 1).</p>
          <?php if ($t['image'] !== ''): ?>
            <label class="check"><input type="checkbox" name="no_image" value="1" data-pv="tnoimg"> Tanpa foto</label>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <label>Status
      <select name="active">
        <option value="1" <?= (int) $t['active'] ? 'selected' : '' ?>>Tampil di aplikasi</option>
        <option value="0" <?= (int) $t['active'] ? '' : 'selected' ?>>Disembunyikan</option>
      </select>
    </label>
    <div class="actions">
      <button class="btn primary" type="submit">Simpan</button>
      <a class="btn" href="testimoni.php">Batal</a>
    </div>
  </form>

  <div class="preview">
    <div class="tcard big" aria-hidden="true">
      <img class="timg" id="pv-timg" src="<?= sb_h($t['image']) ?>" alt="" <?= $t['image'] === '' ? 'hidden' : '' ?>>
      <span class="tbody">
        <span class="twho"><span class="tavatar"><img src="assets/ic_profil.png" alt=""></span>
          <span class="tname"><b id="pv-tname"><?= sb_h($form['name'] ?: 'Nama') ?></b><span id="pv-tdesc"><?= $form['description'] !== '' ? ' | ' . sb_h($form['description']) : '' ?></span></span></span>
        <span class="tmsg" id="pv-tmsg"><?= nl2br(sb_h($form['message'] ?: 'Isi testimoni…')) ?></span>
      </span>
    </div>
    <p class="hint center">Kartu testimoni seperti di aplikasi</p>
  </div>
</div>

<?php if (!$isNew): ?>
  <form class="danger card" method="post" action="testimoni_edit.php?id=<?= $id ?>" onsubmit="return confirm('Hapus testimoni ini secara permanen? Tindakan ini tidak bisa dibatalkan.');">
    <input type="hidden" name="csrf" value="<?= sb_h(sb_csrf_token()) ?>">
    <input type="hidden" name="action" value="delete">
    <div><b>Hapus testimoni</b><p class="muted">Testimoni hilang dari aplikasi dan tidak bisa dikembalikan. Untuk menyembunyikan sementara, ubah status.</p></div>
    <button class="btn danger" type="submit">Hapus</button>
  </form>
<?php endif;
sb_admin_page_end('products.js');
