<?php
// Login for the article admin. The browser gets a WhatsApp code through the
// app's own send_otp.php / verify_otp.php, then trades the app token it
// receives for an admin session here (POST token). Only midwife accounts pass.
declare(strict_types=1);
require dirname(__DIR__, 3) . '/sahabat_bumil_private/articles.php';

sb_admin_session();
sb_admin_headers();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $token = strtolower((string) ($_POST['token'] ?? ''));
    if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
        sb_json(['success' => false, 'message' => 'Login gagal, coba lagi.'], 400);
    }
    $db = sb_db();
    $hash = hash('sha256', $token);
    $st = $db->prepare('SELECT phone FROM auth_tokens WHERE token_hash = ? AND revoked = 0 AND created_at > NOW() - INTERVAL 10 MINUTE');
    $st->bind_param('s', $hash);
    $st->execute();
    $phone = $st->get_result()->fetch_assoc()['phone'] ?? null;

    // The app token was only a stepping stone: revoke it either way.
    $st = $db->prepare('UPDATE auth_tokens SET revoked = 1 WHERE token_hash = ?');
    $st->bind_param('s', $hash);
    $st->execute();

    if (!$phone) {
        sb_json(['success' => false, 'message' => 'Login gagal, coba lagi.'], 400);
    }
    if (!sb_admin_allowed($phone)) {
        sb_json(['success' => false, 'message' => 'Nomor ini tidak punya akses ke admin artikel.'], 403);
    }
    session_regenerate_id(true);
    $_SESSION = ['admin_phone' => $phone, 'login_at' => time(), 'seen_at' => time()];
    sb_json(['success' => true]);
}

if (!empty($_SESSION['admin_phone'])) {
    header('Location: index.php');
    exit;
}

sb_admin_page_start('Masuk');
?>
<section class="login card">
  <div class="app-icon"><img src="assets/logo.png" alt=""></div>
  <div class="brand big">Sahabat Bumil</div>
  <h1>Admin Artikel &amp; Produk</h1>
  <p class="muted">Masuk dengan nomor WhatsApp akun bidan/admin Sahabat Bumil. Kode verifikasi dikirim lewat WhatsApp.</p>
  <?php if (isset($_GET['denied'])): ?>
    <div class="flash err">Akses admin untuk nomor ini sudah dicabut.</div>
  <?php endif; ?>
  <div id="msg" class="flash err" hidden></div>

  <form id="step-phone">
    <label>Nomor WhatsApp
      <input type="tel" name="phone" placeholder="08xxxxxxxxxx" autocomplete="tel" required>
    </label>
    <button class="btn primary" type="submit">Kirim kode</button>
  </form>

  <form id="step-code" hidden>
    <p class="muted">Kode 6 angka sudah dikirim ke <b id="sent-to"></b>.</p>
    <label>Kode verifikasi
      <input type="text" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
    </label>
    <button class="btn primary" type="submit">Masuk</button>
    <button class="link" type="button" id="back">Ganti nomor</button>
  </form>
</section>
<?php
sb_admin_page_end('login.js');
