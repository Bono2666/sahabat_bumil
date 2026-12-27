<?php
declare(strict_types=1);
require dirname(__DIR__, 3) . '/sahabat_bumil_private/articles.php';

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
$sql = 'SELECT id, title, image, week, published, updated_at, CHAR_LENGTH(content) AS len FROM articles'
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
    . ' ORDER BY created_at DESC, id DESC';
$st = $db->prepare($sql);
if ($args) {
    $st->bind_param($types, ...$args);
}
$st->execute();
$rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
$counts = $db->query('SELECT COUNT(*) AS total, COALESCE(SUM(published = 1), 0) AS pub FROM articles')->fetch_assoc();

sb_admin_page_start('Daftar Artikel', $phone);
?>
<div class="head">
  <div>
    <h1>Artikel</h1>
    <p class="muted"><?= (int) $counts['total'] ?> artikel · <?= (int) $counts['pub'] ?> tayang · <?= (int) $counts['total'] - (int) $counts['pub'] ?> draf</p>
  </div>
  <a class="btn primary" href="edit.php">+ Tulis artikel baru</a>
</div>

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
    <a class="row card" href="edit.php?id=<?= (int) $r['id'] ?>">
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
          diubah <?= sb_h(date('d/m/Y H:i', strtotime((string) $r['updated_at']))) ?>
        </span>
      </span>
      <span class="badge <?= (int) $r['published'] ? 'on' : 'off' ?>"><?= (int) $r['published'] ? 'Tayang' : 'Draf' ?></span>
    </a>
  <?php endforeach; ?>
</div>
<?php endif;
sb_admin_page_end();
