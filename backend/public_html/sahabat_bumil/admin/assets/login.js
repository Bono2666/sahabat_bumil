(function () {
  const $ = (s) => document.querySelector(s);
  const msg = $('#msg');
  const phoneForm = $('#step-phone');
  const codeForm = $('#step-code');
  let phone = '';

  function show(text) {
    msg.textContent = text;
    msg.hidden = !text;
  }

  async function post(url, data) {
    const res = await fetch(url, {
      method: 'POST',
      body: new URLSearchParams(data),
      credentials: 'same-origin',
    });
    let body = {};
    try { body = await res.json(); } catch (e) { /* not JSON */ }
    if (!body.message && !res.ok) {
      body.message = res.status >= 500
        ? 'Layanan pengiriman kode WhatsApp sedang bermasalah. Coba lagi nanti atau hubungi pengelola.'
        : 'Permintaan ditolak server (kode ' + res.status + ').';
    }
    return { ok: res.ok && body.success !== false, body };
  }

  function busy(form, on) {
    form.querySelectorAll('button, input').forEach((el) => { el.disabled = on; });
  }

  phoneForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    show('');
    phone = phoneForm.phone.value.trim();
    busy(phoneForm, true);
    try {
      const r = await post('../api/send_otp.php', { phone });
      if (!r.ok) { show(r.body.message || 'Kode gagal dikirim, coba lagi.'); return; }
      $('#sent-to').textContent = phone;
      phoneForm.hidden = true;
      codeForm.hidden = false;
      codeForm.code.focus();
    } catch (err) {
      show('Tidak bisa terhubung ke server. Periksa koneksi internet.');
    } finally {
      busy(phoneForm, false);
    }
  });

  codeForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    show('');
    busy(codeForm, true);
    try {
      const v = await post('../api/verify_otp.php', { phone, code: codeForm.code.value.trim() });
      if (!v.ok || !v.body.token) { show(v.body.message || 'Kode tidak valid.'); return; }
      const s = await post('login.php', { token: v.body.token });
      if (!s.ok) { show(s.body.message || 'Login gagal, coba lagi.'); return; }
      location.href = 'index.php';
    } catch (err) {
      show('Tidak bisa terhubung ke server. Periksa koneksi internet.');
    } finally {
      busy(codeForm, false);
    }
  });

  $('#back').addEventListener('click', () => {
    codeForm.hidden = true;
    phoneForm.hidden = false;
    codeForm.code.value = '';
    show('');
  });
})();
