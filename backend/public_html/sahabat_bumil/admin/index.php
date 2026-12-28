<?php
declare(strict_types=1);
require dirname(__DIR__, 3) . '/sahabat_bumil_private/wp_review.php';

$phone = sb_admin_require();
$db = sb_db();

$q = trim((string) ($_GET['q'] ?? ''));
$status = (string) ($_GET['status'] ?? '');
$where = [];
$types = '';
$args = [];
if ($q !== '') {
    $where[] = '(title LIKE ? OR content LIKE ?)';
    $like = '%' . $q . '%';
    $types .= 'ss';
    array_push($args, $like, $like);
}
if ($status === 'tayang') {
    $where[] = 'published = 1';
} elseif ($status === 'draf') {
    $where[] = 'published = 0';
}
$sql = 'SELECT id, wp_post_id, title, image, week, published, updated_at, CHAR_LENGTH(content) AS len FROM articles'
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
    . ' ORDER BY created_at DESC, id DESC';
$st = $db->prepare($sql);
if ($args) {
    $st->bind_param($types, ...$args);
}
$st->execute();
$rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
$counts = $db->query('SELECT COUNT(*) AS total, COALESCE(SUM(published = 1), 0) AS pub FROM articles')->fetch_assoc();

// Website drafts (written by the scheduled task) waiting for review. Loaded
// after the app queries, because WordPress slashes $_GET when it starts.
require sb_wp_boot();
sb_wp_ready();
$drafts = sb_wp_posts(['pending', 'draft'], 30);

sb_admin_page_start('Daftar Artikel', $phone);
?>
<div class="head">
  <div>
    <h1>Artikel</h1>
    <p class="muted"><?= (int) $counts['total'] ?> artikel · <?= (int) $counts['pub'] ?> tayang · <?= (int) $counts['total'] - (int) $counts['pub'] ?> draf</p>
  </div>
  <a class="btn primary" href="edit.php">+ Tulis artikel baru</a>
</div>

<section class="review">
  <h2>Draf website menunggu tinjauan <span class="count"><?= count($drafts) ?></span></h2>
  <?php if (!$drafts): ?>
    <p class="muted">Tidak ada draf. Draf baru ditulis otomatis setiap Senin dan Kamis pagi.</p>
  <?php else: ?>
    <div class="list">
      <?php foreach ($drafts as $d):
          $thumb = (string) (get_the_post_thumbnail_url($d, 'medium') ?: '');
          [$cls, $label] = sb_wp_state($d); ?>
        <a class="row card" href="review.php?id=<?= (int) $d->ID ?>">
          <?php if ($thumb !== ''): ?>
            <img src="<?= sb_h($thumb) ?>" alt="" loading="lazy">
          <?php else: ?>
            <span class="noimg">Tanpa gambar</span>
          <?php endif; ?>
          <span class="info">
            <span class="title"><?= sb_h(sb_wp_title($d)) ?></span>
            <span class="meta">
              <?= get_post_meta($d->ID, '_sb_drafted_by', true) === 'claude' ? 'Ditulis Claude' : 'Draf website' ?> ·
              <?= number_format(str_word_count(wp_strip_all_tags($d->post_content)), 0, ',', '.') ?> kata ·
              dibuat <?= sb_h(get_the_date('d/m/Y H:i', $d)) ?>
            </span>
          </span>
          <span class="badge <?= sb_h($cls) ?>"><?= sb_h($label) ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<h2 class="section">Artikel di aplikasi</h2>
<form class="filters" method="get">
  <input type="search" name="q" value="<?= sb_h($q) ?>" placeholder="Cari judul atau isi artikel…">
  <select name="status" onchange="this.form.submit()">
    <option value="">Semua status</option>
    <option value="tayang" <?= $status === 'tayang' ? 'selected' : '' ?>>Tayang</option>
    <option value="draf" <?= $status === 'draf' ? 'selected' : '' ?>>Draf</option>
  </select>
  <button class="btn" type="submit">Cari</button>
  <?php if ($q !== '' || $status !== ''): ?><a class="link" href="index.php">Reset</a><?php endif; ?>
</form>

<?php if (!$rows): ?>
  <div class="card empty">Belum ada artikel yang cocok.</div>
<?php else: ?>
<div class="list">
  <?php foreach ($rows as $r): ?>
    <a class="row card" href="<?= $r['wp_post_id'] ? 'review.php?id=' . (int) $r['wp_post_id'] : 'edit.php?id=' . (int) $r['id'] ?>">
      <?php if ($r['image'] !== ''): ?>
        <img src="<?= sb_h($r['image']) ?>" alt="" loading="lazy">
      <?php else: ?>
        <span class="noimg">Tanpa gambar</span>
      <?php endif; ?>
      <span class="info">
        <span class="title"><?= sb_h($r['title']) ?></span>
        <span class="meta">
          <?= $r['week'] !== null ? 'Pekan ' . (int) $r['week'] . ' · ' : '' ?>
          <?= number_format((int) $r['len'] / 1000, 1, ',', '.') ?> rb karakter ·
          diubah <?= sb_h(date('d/m/Y H:i', strtotime((string) $r['updated_at']))) ?><?= $r['wp_post_id'] ? ' · dari website' : '' ?>
        </span>
      </span>
      <span class="badge <?= (int) $r['published'] ? 'on' : 'off' ?>"><?= (int) $r['published'] ? 'Tayang' : 'Draf' ?></span>
    </a>
  <?php endforeach; ?>
</div>
<?php endif;
sb_admin_page_end();
