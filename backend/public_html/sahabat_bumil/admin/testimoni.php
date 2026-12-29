<?php
declare(strict_types=1);
require dirname(__DIR__, 3) . '/sahabat_bumil_private/testimoni.php';

$phone = sb_admin_require();
$all = sb_testi_all();
$shown = array_values(array_filter($all, fn ($t) => (int) $t['active'] === 1));
$hidden = array_values(array_filter($all, fn ($t) => (int) $t['active'] !== 1));

/** One card, as in the app ("Apa kata mereka?"). */
function sb_testi_card(array $t): void
{
    ?>
    <a class="tcard" href="testimoni_edit.php?id=<?= (int) $t['id'] ?>">
      <?php if ($t['image'] !== ''): ?><img class="timg" src="<?= sb_h($t['image']) ?>" alt="" loading="lazy"><?php endif; ?>
      <span class="tbody">
        <span class="twho"><span class="tavatar"><img src="assets/ic_profil.png" alt=""></span>
          <span class="tname"><b><?= $t['name'] ?></b><?= $t['description'] !== '' ? ' | ' . $t['description'] : '' ?></span></span>
        <span class="tmsg"><?= $t['message'] ?></span>
      </span>
    </a>
    <?php
}

sb_admin_page_start('Testimoni', $phone);
?>
<div class="head">
  <div>
    <h1>Testimoni</h1>
    <p class="muted">Halaman Aqiqah di aplikasi menampilkan 3 testimoni acak; halaman Testimoni menampilkan semuanya, yang terbaru di atas.</p>
  </div>
  <a class="btn primary" href="testimoni_edit.php">+ Testimoni</a>
</div>

<?php if (!$shown): ?>
  <div class="card note">Belum ada testimoni yang tampil di aplikasi.</div>
<?php endif; ?>
<div class="tcards">
  <?php foreach ($shown as $t) { sb_testi_card($t); } ?>
</div>

<?php if ($hidden): ?>
  <details class="hidden-list">
    <summary><?= count($hidden) ?> testimoni disembunyikan</summary>
    <div class="tcards off">
      <?php foreach ($hidden as $t) { sb_testi_card($t); } ?>
    </div>
  </details>
<?php endif;
sb_admin_page_end();
