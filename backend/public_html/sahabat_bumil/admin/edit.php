<?php
declare(strict_types=1);
require dirname(__DIR__, 3) . '/sahabat_bumil_private/articles.php';

$phone = sb_admin_require();
$db = sb_db();

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$article = ['id' => 0, 'title' => '', 'image' => '', 'content' => '', 'week' => null, 'share' => '', 'published' => 1];
if ($id > 0) {
    $st = $db->prepare('SELECT id, title, image, content, week, share, published, created_at, updated_at, updated_by FROM articles WHERE id = ?');
    $st->bind_param('i', $id);
    $st->execute();
    $found = $st->get_result()->fetch_assoc();
    if (!$found) {
        sb_flash('Artikel tidak ditemukan.', 'err');
        header('Location: index.php');
        exit;
    }
    $article = $found;
}

$errors = [];
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    sb_csrf_check();

    if (($_POST['action'] ?? '') === 'delete' && $id > 0) {
        $st = $db->prepare('DELETE FROM articles WHERE id = ?');
        $st->bind_param('i', $id);
        $st->execute();
        sb_article_drop_image((string) $article['image']);
        sb_flash('Artikel "' . $article['title'] . '" dihapus.');
        header('Location: index.php');
        exit;
    }

    $article['title'] = trim((string) ($_POST['title'] ?? ''));
    $article['content'] = sb_article_sanitize((string) ($_POST['content'] ?? ''));
    $weekRaw = trim((string) ($_POST['week'] ?? ''));
    $article['week'] = $weekRaw === '' ? null : (int) $weekRaw;
    $article['share'] = trim((string) ($_POST['share'] ?? ''));
    $article['published'] = ($_POST['published'] ?? '1') === '1' ? 1 : 0;

    if ($article['title'] === '') {
        $errors[] = 'Judul wajib diisi.';
    } elseif (mb_strlen($article['title']) > 255) {
        $errors[] = 'Judul terlalu panjang (maksimal 255 karakter).';
    }
    if (trim(strip_tags($article['content'])) === '') {
        $errors[] = 'Isi artikel masih kosong.';
    }
    if ($weekRaw !== '' && (!ctype_digit($weekRaw) || (int) $weekRaw > 42)) {
        $errors[] = 'Pekan kehamilan harus angka 0–42, atau dikosongkan.';
    }
    if ($article['share'] !== '' && !preg_match('~^https?://\S+$~i', $article['share'])) {
        $errors[] = 'Tautan bagikan harus diawali http:// atau https://';
    }

    // Keeps an image uploaded on an earlier attempt whose other fields had errors.
    $cur = (string) ($_POST['image_url'] ?? '');
    if (str_starts_with($cur, SB_ARTICLE_IMG_URL . '/')) {
        $article['image'] = $cur;
    }
    [$url, $imgError] = sb_article_save_image();
    if ($imgError !== '') {
        $errors[] = $imgError;
    } elseif ($url !== '') {
        $article['image'] = $url;
    }
    if (!$errors && $article['image'] === '' && $article['published']) {
        $errors[] = 'Artikel yang tayang wajib punya gambar sampul.';
    }

    if (!$errors) {
        $oldImage = (string) ($found['image'] ?? '');
        if ($id > 0) {
            $st = $db->prepare('UPDATE articles SET title = ?, image = ?, content = ?, week = ?, share = ?, published = ?, updated_by = ? WHERE id = ?');
            $st->bind_param('sssisisi', $article['title'], $article['image'], $article['content'], $article['week'], $article['share'], $article['published'], $phone, $id);
            $st->execute();
            if ($oldImage !== '' && $oldImage !== $article['image']) {
                sb_article_drop_image($oldImage);
            }
            sb_flash('Perubahan disimpan.');
        } else {
            $st = $db->prepare('INSERT INTO articles (title, image, content, week, share, published, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $st->bind_param('sssisis', $article['title'], $article['image'], $article['content'], $article['week'], $article['share'], $article['published'], $phone);
            $st->execute();
            $id = (int) $db->insert_id;
            sb_flash($article['published'] ? 'Artikel baru diterbitkan.' : 'Artikel disimpan sebagai draf.');
        }
        header('Location: edit.php?id=' . $id);
        exit;
    }
}

$isNew = $id === 0;
sb_admin_page_start($isNew ? 'Artikel Baru' : 'Ubah Artikel', $phone);
?>
<div class="head">
  <div>
    <a class="link" href="index.php">← Semua artikel</a>
    <h1><?= $isNew ? 'Tulis artikel baru' : 'Ubah artikel' ?></h1>
    <?php if (!$isNew && isset($article['updated_at'])): ?>
      <p class="muted">Terakhir diubah <?= sb_h(date('d/m/Y H:i', strtotime((string) $article['updated_at']))) ?><?= !empty($article['updated_by']) ? ' oleh ' . sb_h(sb_admin_name((string) $article['updated_by'])) : '' ?></p>
    <?php endif; ?>
  </div>
</div>

<?php if ($errors): ?>
  <div class="flash err"><?= implode('<br>', array_map('sb_h', $errors)) ?></div>
<?php endif; ?>

<div class="editor-wrap">
  <form id="article-form" class="card form" method="post" enctype="multipart/form-data" action="edit.php<?= $isNew ? '' : '?id=' . $id ?>">
    <input type="hidden" name="csrf" value="<?= sb_h(sb_csrf_token()) ?>">
    <input type="hidden" name="id" value="<?= $id ?>">
    <input type="hidden" name="image_url" value="<?= sb_h($article['image']) ?>">
    <input type="hidden" name="MAX_FILE_SIZE" value="<?= SB_ARTICLE_IMG_MAX_BYTES ?>">

    <label>Judul
      <input type="text" name="title" maxlength="255" required value="<?= sb_h($article['title']) ?>">
    </label>

    <div class="field">
      <span class="label">Gambar sampul</span>
      <div class="image-pick">
        <img id="img-preview" src="<?= sb_h($article['image']) ?>" alt="" <?= $article['image'] === '' ? 'hidden' : '' ?>>
        <div>
          <input type="file" name="image" id="image" accept="image/jpeg,image/png,image/webp">
          <p class="hint">JPG, PNG, atau WEBP, maksimal 5 MB. Gambar lebar otomatis diperkecil ke 1200 px; PNG disimpan sebagai WEBP agar ringan. Disarankan rasio 4:3 seperti artikel lama.</p>
        </div>
      </div>
    </div>

    <div class="grid2">
      <label>Pekan kehamilan <span class="opt">(opsional)</span>
        <input type="number" name="week" min="0" max="42" value="<?= $article['week'] === null ? '' : (int) $article['week'] ?>">
      </label>
      <label>Status
        <select name="published">
          <option value="1" <?= (int) $article['published'] ? 'selected' : '' ?>>Tayang di aplikasi</option>
          <option value="0" <?= (int) $article['published'] ? '' : 'selected' ?>>Draf (disembunyikan)</option>
        </select>
      </label>
    </div>

    <label>Tautan bagikan <span class="opt">(opsional — dikirim saat Bunda menekan tombol Bagikan)</span>
      <input type="url" name="share" placeholder="https://sahabataqiqah.co.id/..." value="<?= sb_h($article['share']) ?>">
    </label>

    <div class="field">
      <span class="label">Isi artikel</span>
      <div class="toolbar" id="toolbar">
        <button type="button" data-cmd="bold" title="Tebal (Ctrl+B)"><b>B</b></button>
        <button type="button" data-cmd="italic" title="Miring (Ctrl+I)"><i>I</i></button>
        <span class="sep"></span>
        <button type="button" data-block="h2" title="Subjudul">H2</button>
        <button type="button" data-block="h4" title="Subjudul kecil">H4</button>
        <button type="button" data-block="p" title="Paragraf biasa">¶</button>
        <span class="sep"></span>
        <button type="button" data-cmd="insertUnorderedList" title="Daftar berpoin">• Daftar</button>
        <button type="button" data-cmd="insertOrderedList" title="Daftar bernomor">1. Daftar</button>
        <span class="sep"></span>
        <button type="button" data-link title="Sisipkan tautan">Tautan</button>
        <button type="button" data-cmd="removeFormat" title="Hapus format">Hapus format</button>
        <span class="grow"></span>
        <button type="button" id="toggle-html" title="Lihat/ubah kode HTML">&lt;/&gt; HTML</button>
      </div>
      <div id="editor" class="editor" contenteditable="true"><?= $article['content'] ?></div>
      <textarea id="html" class="editor html" hidden spellcheck="false"></textarea>
      <textarea name="content" id="content" hidden><?= sb_h($article['content']) ?></textarea>
      <p class="hint">Teks yang ditempel dari Word atau situs lain akan dirapikan otomatis: hanya tebal, miring, subjudul, daftar, dan tautan yang dipertahankan.</p>
    </div>

    <div class="actions">
      <button class="btn primary" type="submit">Simpan</button>
      <a class="btn" href="index.php">Batal</a>
    </div>
  </form>

  <aside class="preview">
    <div class="phone">
      <div class="screen">
        <img id="pv-img" src="<?= sb_h($article['image']) ?>" alt="" <?= $article['image'] === '' ? 'hidden' : '' ?>>
        <div class="pv-body">
          <h2 id="pv-title"><?= sb_h($article['title']) ?></h2>
          <div id="pv-content"><?= $article['content'] ?></div>
        </div>
      </div>
    </div>
    <p class="hint center">Pratinjau tampilan di aplikasi</p>
  </aside>
</div>

<?php if (!$isNew): ?>
  <form class="danger card" method="post" action="edit.php?id=<?= $id ?>" onsubmit="return confirm('Hapus artikel ini secara permanen? Tindakan ini tidak bisa dibatalkan. Jika hanya ingin menyembunyikan, ubah status menjadi Draf.');">
    <input type="hidden" name="csrf" value="<?= sb_h(sb_csrf_token()) ?>">
    <input type="hidden" name="action" value="delete">
    <div>
      <b>Hapus artikel</b>
      <p class="muted">Artikel hilang dari aplikasi dan tidak bisa dikembalikan. Untuk menyembunyikan sementara, pilih status Draf.</p>
    </div>
    <button class="btn danger" type="submit">Hapus</button>
  </form>
<?php endif;
sb_admin_page_end('editor.js');
