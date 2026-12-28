<?php
// Review and publish an article of the website (category Tips Ibu Hamil).
// Publishing here publishes on the website and, through the WordPress
// plugin, in the app.
declare(strict_types=1);
require dirname(__DIR__, 3) . '/sahabat_bumil_private/wp_review.php';

$phone = sb_admin_require();
$isPost = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
if ($isPost) {
    sb_csrf_check();
}
$id = (int) ($_GET['id'] ?? 0);

require sb_wp_boot();
sb_wp_ready();

$p = sb_wp_post($id);
if (!$p) {
    sb_flash('Artikel website tidak ditemukan, sudah dihapus, atau bukan kategori Tips Ibu Hamil.', 'err');
    header('Location: index.php');
    exit;
}

$errors = [];
$in = [];
if ($isPost) {
    $in = wp_unslash($_POST); // WordPress adds slashes to request data when it loads.
    $action = (string) ($in['action'] ?? 'save');
    if (!in_array($action, ['save', 'publish', 'unpublish', 'reject', 'regen_image'], true)) {
        $action = 'save';
    }
    [$errors, $msg] = sb_wp_apply($p, $in, $action, $phone);
    if (!$errors) {
        sb_flash($msg);
        header('Location: ' . ($action === 'reject' ? 'index.php' : 'review.php?id=' . $id));
        exit;
    }
    clean_post_cache($id);
    $p = get_post($id);
}

$published = $p->post_status === 'publish';
$title = $in['title'] ?? sb_wp_title($p);
$content = $in['content'] ?? wpautop($p->post_content);
$excerpt = $in['excerpt'] ?? $p->post_excerpt;
$weekMeta = get_post_meta($id, 'sb_week', true);
$week = $in['week'] ?? ($weekMeta === '' ? '' : (string) (int) $weekMeta);
$image = (string) (get_the_post_thumbnail_url($p, 'large') ?: '');
$scene = (string) get_post_meta($id, '_sb_image_prompt', true);
$regenPending = (bool) get_post_meta($id, '_sb_image_regen', true);
$imageFailed = (int) get_post_meta($id, '_sb_image_attempts', true) >= 2;
$sync = get_post_meta($id, '_sb_app_sync', true);
$reviewedBy = (string) get_post_meta($id, '_sb_reviewed_by', true);
[$stateClass, $stateLabel] = sb_wp_state($p);

sb_admin_page_start($published ? 'Ubah Artikel Website' : 'Tinjau Draf', $phone);
?>
<div class="head">
  <div>
    <a class="link" href="index.php">← Semua artikel</a>
    <h1><?= $published ? 'Ubah artikel website' : 'Tinjau draf' ?> <span class="badge <?= sb_h($stateClass) ?>"><?= sb_h($stateLabel) ?></span></h1>
    <p class="muted">
      <?= get_post_meta($id, '_sb_drafted_by', true) === 'claude' ? 'Draf ditulis otomatis oleh Claude' : 'Artikel website' ?>
      · dibuat <?= sb_h(get_the_date('d/m/Y H:i', $p)) ?>
      <?= $reviewedBy !== '' ? ' · terakhir ditinjau ' . sb_h(sb_admin_name($reviewedBy)) : '' ?>
      <?php if ($published): ?> · <a class="link" href="<?= sb_h((string) get_permalink($p)) ?>" target="_blank" rel="noopener">Lihat di website ↗</a><?php endif; ?>
    </p>
  </div>
</div>

<?php if ($errors): ?>
  <div class="flash err"><?= implode('<br>', array_map('sb_h', $errors)) ?></div>
<?php elseif ($published && is_array($sync) && empty($sync['ok'])): ?>
  <div class="flash err">Salinan di aplikasi gagal diperbarui terakhir kali. Simpan sekali lagi.</div>
<?php endif; ?>

<div class="note card">
  <?php if ($published): ?>
    Perubahan yang disimpan di sini langsung berlaku di <b>website</b> dan <b>aplikasi</b>.
  <?php else: ?>
    Periksa isi (terutama informasi medis) dan gambarnya. <b>Setujui &amp; Terbitkan</b> menayangkan artikel di website sahabataqiqah.co.id dan di aplikasi sekaligus.
  <?php endif; ?>
</div>

<div class="editor-wrap">
  <form id="article-form" class="card form" method="post" enctype="multipart/form-data" action="review.php?id=<?= $id ?>">
    <input type="hidden" name="csrf" value="<?= sb_h(sb_csrf_token()) ?>">
    <input type="hidden" name="MAX_FILE_SIZE" value="<?= SB_ARTICLE_IMG_MAX_BYTES ?>">

    <label>Judul
      <input type="text" name="title" maxlength="200" required value="<?= sb_h($title) ?>">
    </label>

    <div class="field">
      <span class="label">Gambar sampul</span>
      <div class="image-pick">
        <img id="img-preview" src="<?= sb_h($image) ?>" alt="" <?= $image === '' ? 'hidden' : '' ?>>
        <div>
          <?php if ($regenPending): ?>
            <p class="hint warn">Sedang menunggu gambar baru dari Dreamina (dibuat di komputer admin, maksimal ±30 menit bila menyala). Muat ulang halaman nanti.</p>
          <?php elseif ($image === ''): ?>
            <p class="hint warn"><?= $imageFailed ? 'Gambar otomatis gagal dibuat 2 kali.' : 'Belum ada gambar.' ?> Artikel tanpa gambar tidak bisa diterbitkan.</p>
          <?php endif; ?>
          <input type="file" name="image" id="image" accept="image/jpeg,image/png,image/webp">
          <p class="hint">Unggah gambar pengganti (JPG, PNG, atau WEBP, maks. 5 MB), atau minta gambar baru di bawah.</p>
        </div>
      </div>
      <?php if (!$published): ?>
        <details class="regen" <?= $imageFailed ? 'open' : '' ?>>
          <summary>Buat ulang gambar dengan Dreamina</summary>
          <label>Adegan foto <span class="opt">(Bahasa Inggris; gaya foto tanpa wajah dan busana syar'i ditambahkan otomatis)</span>
            <textarea name="image_prompt" rows="3"><?= sb_h($scene) ?></textarea>
          </label>
          <button class="btn" type="submit" name="action" value="regen_image">Simpan &amp; minta gambar baru</button>
        </details>
      <?php endif; ?>
    </div>

    <div class="grid2">
      <label>Pekan kehamilan <span class="opt">(opsional)</span>
        <input type="number" name="week" min="0" max="42" value="<?= sb_h((string) $week) ?>">
      </label>
      <label>Ringkasan untuk Google <span class="opt">(maks. 160 karakter disarankan)</span>
        <input type="text" name="excerpt" maxlength="300" value="<?= sb_h((string) $excerpt) ?>">
      </label>
    </div>

    <div class="field">
      <span class="label">Isi artikel</span>
      <div class="toolbar" id="toolbar">
        <button type="button" data-cmd="bold" title="Tebal (Ctrl+B)"><b>B</b></button>
        <button type="button" data-cmd="italic" title="Miring (Ctrl+I)"><i>I</i></button>
        <span class="sep"></span>
        <button type="button" data-block="h2" title="Subjudul">H2</button>
        <button type="button" data-block="h3" title="Subjudul kecil">H3</button>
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
      <div id="editor" class="editor" contenteditable="true"><?= wp_kses_post($content) ?></div>
      <textarea id="html" class="editor html" hidden spellcheck="false"></textarea>
      <textarea name="content" id="content" hidden><?= sb_h($content) ?></textarea>
    </div>

    <div class="actions">
      <?php if ($published): ?>
        <button class="btn primary" type="submit" name="action" value="save">Simpan perubahan</button>
        <button class="btn" type="submit" name="action" value="unpublish" onclick="return confirm('Turunkan artikel ini dari website dan aplikasi? Artikel kembali menjadi draf dan bisa diterbitkan lagi.');">Turunkan</button>
      <?php else: ?>
        <button class="btn primary" type="submit" name="action" value="publish">Setujui &amp; Terbitkan</button>
        <button class="btn" type="submit" name="action" value="save">Simpan draf</button>
      <?php endif; ?>
      <a class="btn" href="index.php">Batal</a>
    </div>
  </form>

  <aside class="preview">
    <div class="phone">
      <div class="screen">
        <img id="pv-img" src="<?= sb_h($image) ?>" alt="" <?= $image === '' ? 'hidden' : '' ?>>
        <div class="pv-body">
          <h2 id="pv-title"><?= sb_h($title) ?></h2>
          <div id="pv-content"><?= wp_kses_post($content) ?></div>
        </div>
      </div>
    </div>
    <p class="hint center">Pratinjau tampilan di aplikasi</p>
  </aside>
</div>

<?php if (!$published): ?>
  <form class="danger card" method="post" action="review.php?id=<?= $id ?>" onsubmit="return confirm('Tolak draf ini? Draf dipindah ke Tong Sampah website dan tidak tayang di mana pun.');">
    <input type="hidden" name="csrf" value="<?= sb_h(sb_csrf_token()) ?>">
    <input type="hidden" name="action" value="reject">
    <div>
      <b>Tolak draf</b>
      <p class="muted">Draf dipindah ke Tong Sampah website (masih bisa dipulihkan dari WP Admin selama 30 hari).</p>
    </div>
    <button class="btn danger" type="submit">Tolak</button>
  </form>
<?php endif;
sb_admin_page_end('editor.js');
