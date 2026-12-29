<?php
declare(strict_types=1);
require dirname(__DIR__, 3) . '/sahabat_bumil_private/products.php';

$phone = sb_admin_require();
// Read the form before WordPress starts (it slashes $_POST).
$apply = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
if ($apply) {
    sb_csrf_check();
}

require sb_wp_boot();
$plan = sb_catalog_plan();
$c = sb_catalog_plan_counts($plan);
$hero = sb_hero_plan();

if ($apply) {
    $done = sb_catalog_apply($plan, $phone);
    $heroDone = sb_hero_apply($hero);
    $products = $done['add'] + $done['update'] + $done['hide'] + $done['photo'] === 0
        ? 'Produk di aplikasi sudah sama dengan website.'
        : "Sinkron selesai: {$done['add']} produk baru, {$done['update']} diperbarui, {$done['hide']} disembunyikan, {$done['photo']} foto diganti.";
    sb_flash($heroDone ? 'Hero halaman Aqiqah diperbarui. ' . $products : $products);
    header('Location: produk.php');
    exit;
}

$fieldNames = ['name' => 'nama', 'price' => 'harga', 'description' => 'isi paket', 'link' => 'tautan', 'category' => 'paket', 'source' => 'sumber', 'sort' => 'urutan', 'on_site' => 'tampil lagi'];
sb_admin_page_start('Sinkronkan Produk', $phone);
?>
<div class="head">
  <div>
    <a class="link" href="produk.php">← Semua produk</a>
    <h1>Sinkronkan dari website</h1>
    <p class="muted">Perbandingan halaman paket di sahabataqiqah.co.id dengan produk di aplikasi.</p>
  </div>
</div>

<?php $total = $c['add'] + $c['update'] + $c['hide'] + $c['photo'] + ($hero['changed'] ? 1 : 0); ?>
<div class="card note">
  <?php if ($total === 0): ?>
    Produk di aplikasi <b>sudah sama</b> dengan website.
  <?php else: ?>
    Ada <b><?= $c['add'] ?></b> produk baru, <b><?= $c['update'] ?></b> produk berubah, <b><?= $c['hide'] ?></b> produk yang sudah tidak ada di website (akan disembunyikan, tidak dihapus), dan <b><?= $c['photo'] ?></b> foto produk yang mengikuti foto paket di website<?= $hero['changed'] ? ', serta hero halaman Aqiqah' : '' ?>.
    Gambar yang Bunda unggah sendiri dan label tidak berubah.
  <?php endif; ?>
  <?php if ($c['errors']): ?><br><b class="err-text"><?= $c['errors'] ?> halaman bermasalah</b>, lihat di bawah; paket itu tidak diubah.<?php endif; ?>
</div>

<?php if ($total > 0): ?>
  <form method="post" class="sync-apply">
    <input type="hidden" name="csrf" value="<?= sb_h(sb_csrf_token()) ?>">
    <button class="btn primary" type="submit">Terapkan <?= $total ?> perubahan ke aplikasi</button>
  </form>
<?php endif; ?>

<section class="card sync-pkg<?= $hero['changed'] || !$hero['site'] ? '' : ' same' ?>">
  <h2>Hero halaman Aqiqah <a class="muted small" href="<?= sb_h(SB_SITE_URL) ?>" target="_blank" rel="noopener">beranda website</a>
    <span class="muted small"><?= $hero['changed'] ? '1 perubahan' : ($hero['site'] ? 'sama' : '') ?></span></h2>
  <?php if (!$hero['site'] || !$hero['images']): ?>
    <p class="err-text">Hero di beranda website tidak terbaca; hero di aplikasi tidak diubah.</p>
  <?php elseif ($hero['changed']): ?>
    <table class="diff">
      <tr class="upd"><td>Foto</td><td colspan="3"><span class="hero-photos"><?php foreach ($hero['site']['ids'] as $id): ?><img class="diff-photo" src="<?= sb_h((string) wp_get_attachment_image_url((int) $id, 'thumbnail')) ?>" alt=""><?php endforeach; ?></span></td></tr>
      <tr class="upd"><td>Judul</td><td colspan="3"><?= nl2br(sb_h($hero['site']['title'])) ?></td></tr>
    </table>
  <?php endif; ?>
</section>

<?php foreach ($plan as $e):
    $k = $e['package'];
    $n = count($e['add']) + count($e['update']) + count($e['hide']) + ($e['photo'] ? 1 : 0); ?>
  <section class="card sync-pkg<?= $n || $e['error'] ? '' : ' same' ?>">
    <h2><?= sb_h($k['name']) ?> <a class="muted small" href="<?= sb_h($e['url'] ?: SB_SITE_URL . $k['source'] . '/') ?>" target="_blank" rel="noopener"><?= sb_h($k['source']) ?></a>
      <span class="muted small"><?= $n ? $n . ' perubahan' : ($e['error'] ? '' : 'sama') ?><?= $e['same'] ? ' · ' . $e['same'] . ' produk sama' : '' ?></span></h2>
    <?php if ($e['error']): ?><p class="err-text"><?= sb_h($e['error']) ?></p><?php endif; ?>
    <?php if ($n): ?>
      <table class="diff">
        <?php if ($e['photo']): ?>
          <tr class="upd"><td>Foto</td><td colspan="2"><img class="diff-photo" src="<?= sb_h((string) wp_get_attachment_image_url((int) $e['photo'][0], 'thumbnail')) ?>" alt=""></td>
            <td class="muted">foto paket di website<?= $e['photo_ids'] ? ', dipakai ' . count($e['photo_ids']) . ' produk' : ' (untuk produk baru)' ?></td></tr>
        <?php endif; ?>
        <?php foreach ($e['add'] as $it): ?>
          <tr class="add"><td>Baru</td><td><?= sb_h($it['name']) ?></td><td><?= sb_rupiah($it['price']) ?></td><td class="muted"><?= sb_h(sb_desc_to_text($it['description'])) ?></td></tr>
        <?php endforeach; ?>
        <?php foreach ($e['update'] as [$p, $it, $ch]): ?>
          <tr class="upd"><td>Berubah</td><td><?= isset($ch['name']) ? '<s>' . sb_h($p['name']) . '</s> ' : '' ?><?= sb_h($it['name']) ?></td>
            <td><?= isset($ch['price']) ? '<s>' . sb_rupiah($ch['price'][0]) . '</s> ' . sb_rupiah($ch['price'][1]) : sb_rupiah($it['price']) ?></td>
            <td class="muted"><?= sb_h(implode(', ', array_map(fn ($f) => $fieldNames[$f] ?? $f, array_keys($ch)))) ?></td></tr>
        <?php endforeach; ?>
        <?php foreach ($e['hide'] as $p): ?>
          <tr class="del"><td>Tidak ada lagi</td><td><?= sb_h($p['name']) ?></td><td><?= sb_rupiah($p['price']) ?></td><td class="muted">disembunyikan dari aplikasi</td></tr>
        <?php endforeach; ?>
      </table>
    <?php endif; ?>
  </section>
<?php endforeach; ?>
<?php if (!$plan): ?><div class="card empty">Belum ada paket yang terhubung ke halaman website.</div><?php endif;
sb_admin_page_end();
