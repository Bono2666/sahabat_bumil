<?php
declare(strict_types=1);
require dirname(__DIR__, 3) . '/sahabat_bumil_private/products.php';

$phone = sb_admin_require();
$db = sb_db();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'wa') {
    sb_csrf_check();
    $wa = preg_replace('/\D/', '', (string) ($_POST['wa_number'] ?? ''));
    if (str_starts_with($wa, '0')) {
        $wa = '62' . substr($wa, 1);
    }
    if (!preg_match('/^62\d{8,13}$/', $wa)) {
        sb_flash('Nomor WhatsApp tidak valid. Tulis seperti 0812xxxx atau 62812xxxx.', 'err');
    } else {
        $db->query('DELETE FROM setup');
        $st = $db->prepare('INSERT INTO setup (wa_number) VALUES (?)');
        $st->bind_param('s', $wa);
        $st->execute();
        sb_flash('Nomor WhatsApp pemesanan disimpan.');
    }
    header('Location: produk.php');
    exit;
}

$packages = sb_packages();
$promos = $db->query('SELECT p.*, k.name AS package_name FROM promo p LEFT JOIN packages k ON k.id = p.package ORDER BY p.id')->fetch_all(MYSQLI_ASSOC);
$last = sb_catalog_last_sync();
$shown = array_sum(array_map(fn ($k) => (int) $k['active'] ? (int) $k['n_shown'] : 0, $packages));
$wa = sb_order_wa();

sb_admin_page_start('Produk Aqiqah', $phone);
?>
<div class="head">
  <div>
    <h1>Produk Aqiqah</h1>
    <p class="muted"><?= count(array_filter($packages, fn ($k) => (int) $k['active'])) ?> paket · <?= $shown ?> produk tampil di aplikasi</p>
  </div>
  <div class="actions">
    <a class="btn" href="paket_edit.php">+ Paket baru</a>
    <a class="btn primary" href="sinkron.php">Sinkronkan dari website</a>
  </div>
</div>

<div class="card note sync-note">
  Harga, nama, isi paket, dan foto mengikuti halaman paket di <a href="<?= SB_SITE_URL ?>" target="_blank" rel="noopener">sahabataqiqah.co.id</a>.
  Kalau harga di website berubah, tekan <b>Sinkronkan dari website</b>: perubahannya ditampilkan dulu sebelum diterapkan.
  <?php if ($last): ?>
    <br><span class="muted">Terakhir disinkronkan <?= sb_h(date('d/m/Y H:i', strtotime((string) $last['at']))) ?><?= ($last['by'] ?? '') !== '' && $last['by'] !== 'migrasi' ? ' oleh ' . sb_h(sb_admin_name((string) $last['by'])) : '' ?>.</span>
  <?php endif; ?>
</div>

<div class="settings">
  <form class="card wa-form" method="post">
    <input type="hidden" name="csrf" value="<?= sb_h(sb_csrf_token()) ?>">
    <input type="hidden" name="action" value="wa">
    <label>Nomor WhatsApp pemesanan
      <input type="tel" name="wa_number" value="<?= sb_h($wa) ?>" required>
    </label>
    <p class="hint">Tombol "Pesan Sekarang" di aplikasi membuka WhatsApp ke nomor ini.</p>
    <button class="btn" type="submit">Simpan nomor</button>
  </form>

  <div class="card promo-list">
    <span class="label">Promo di halaman Aqiqah</span>
    <?php foreach ($promos as $pr): ?>
      <a class="promo-row" href="promo_edit.php?id=<?= (int) $pr['id'] ?>">
        <img src="<?= sb_h($pr['image']) ?>" alt="" loading="lazy">
        <span><b><?= sb_h($pr['title']) ?></b><br><span class="muted"><?= sb_h($pr['price']) ?><?= $pr['package_name'] ? ' · ' . sb_h($pr['package_name']) : '' ?></span></span>
      </a>
    <?php endforeach; ?>
    <?php if (!$promos): ?><p class="muted">Belum ada promo.</p><?php endif; ?>
  </div>
</div>

<?php foreach ($packages as $k):
    $products = sb_products_of((int) $k['id']);
    $visible = array_filter($products, fn ($p) => (int) $p['active'] && (int) $p['on_site']);
    $hidden = array_filter($products, fn ($p) => !((int) $p['active'] && (int) $p['on_site']));
?>
<section class="pkg<?= (int) $k['active'] ? '' : ' off' ?>" id="paket-<?= (int) $k['id'] ?>">
  <div class="pkg-head">
    <span class="pkg-icon"><img src="<?= sb_h($k['image']) ?>" alt=""></span>
    <div class="grow">
      <h2><?= sb_h($k['name']) ?>
        <?php if (!(int) $k['active']): ?><span class="badge off">Disembunyikan</span><?php endif; ?>
        <?php if ((int) $k['recomended']): ?><span class="badge wait">Rekomendasi</span><?php endif; ?>
      </h2>
      <p class="muted"><?= sb_h($k['sub_title']) ?>
        <?php if ((string) $k['source'] !== ''): ?> · <a href="<?= sb_h($k['link'] ?: SB_SITE_URL . $k['source'] . '/') ?>" target="_blank" rel="noopener">halaman website</a><?php else: ?> · <i>diatur manual</i><?php endif; ?>
      </p>
    </div>
    <a class="btn small" href="paket_edit.php?id=<?= (int) $k['id'] ?>">Ubah paket</a>
    <a class="btn small" href="produk_edit.php?package=<?= (int) $k['id'] ?>">+ Produk</a>
  </div>
  <?php if (!$visible): ?>
    <p class="muted empty-row">Belum ada produk yang tampil di paket ini.</p>
  <?php else: ?>
    <div class="pcards">
      <?php foreach ($visible as $p): ?>
        <a class="pcard" href="produk_edit.php?id=<?= (int) $p['id'] ?>">
          <span class="pimg"><img src="<?= sb_h($p['image']) ?>" alt="" loading="lazy">
            <?php if ($p['promo'] !== ''): ?><span class="plabel"><?= sb_h($p['promo']) ?></span><?php endif; ?></span>
          <span class="pname"><?= sb_h($p['name']) ?></span>
          <span class="pdesc"><?= $p['description'] ?></span>
          <span class="pprice"><?= sb_rupiah($p['price']) ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <?php if ($hidden): ?>
    <details class="hidden-list">
      <summary><?= count($hidden) ?> produk disembunyikan</summary>
      <ul>
        <?php foreach ($hidden as $p): ?>
          <li><a href="produk_edit.php?id=<?= (int) $p['id'] ?>"><?= sb_h($p['name']) ?></a> · <?= sb_rupiah($p['price']) ?>
            <span class="muted">· <?= !(int) $p['on_site'] ? 'sudah tidak ada di website' : ((string) $p['source'] === '' ? 'produk lama' : 'disembunyikan admin') ?></span></li>
        <?php endforeach; ?>
      </ul>
    </details>
  <?php endif; ?>
</section>
<?php endforeach;
sb_admin_page_end();
