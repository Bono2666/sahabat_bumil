// Live preview for the product, package, promo and testimonial forms.
(function () {
  'use strict';
  var $ = function (id) { return document.getElementById(id); };
  var rupiah = function (v) {
    var n = parseInt(String(v).replace(/\D/g, ''), 10) || 0;
    return 'Rp ' + n.toLocaleString('id-ID');
  };
  var esc = function (s) {
    return s.replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
  };

  document.querySelectorAll('[data-pv]').forEach(function (el) {
    var update = function () {
      var v = el.value;
      switch (el.dataset.pv) {
        case 'name': if ($('pv-name')) $('pv-name').textContent = v || 'Nama produk'; break;
        case 'price':
          if ($('pv-price')) $('pv-price').textContent = rupiah(v);
          break;
        case 'desc':
          if ($('pv-desc')) $('pv-desc').innerHTML = v.split(/\r?\n/).filter(function (l) { return l.trim(); }).map(esc).join('<br>');
          break;
        case 'tname': if ($('pv-tname')) $('pv-tname').textContent = v.trim() || 'Nama'; break;
        case 'tdesc': if ($('pv-tdesc')) $('pv-tdesc').textContent = v.trim() ? ' | ' + v.trim() : ''; break;
        case 'tmsg':
          if ($('pv-tmsg')) $('pv-tmsg').innerHTML = v.trim() ? esc(v.trim()).replace(/\r?\n/g, '<br>') : 'Isi testimoni…';
          break;
        case 'tnoimg':
          if ($('pv-timg')) $('pv-timg').hidden = el.checked;
          if ($('img-preview')) $('img-preview').hidden = el.checked;
          break;
        case 'label':
          if ($('pv-label')) { $('pv-label').textContent = v; $('pv-label').hidden = !v.trim(); }
          break;
        default:
          var t = $('pv-' + el.dataset.pv);
          if (t) t.textContent = v;
      }
    };
    el.addEventListener(el.type === 'checkbox' ? 'change' : 'input', update);
  });

  // Price field: show thousands separators while typing.
  document.querySelectorAll('input[name=price][inputmode=numeric]').forEach(function (el) {
    el.addEventListener('input', function () {
      var digits = el.value.replace(/\D/g, '');
      el.value = digits ? parseInt(digits, 10).toLocaleString('id-ID') : '';
    });
  });

  // Picked image shows at once in the form and the preview.
  document.querySelectorAll('input[type=file][data-preview]').forEach(function (input) {
    input.addEventListener('change', function () {
      var f = input.files && input.files[0];
      if (!f) return;
      var url = URL.createObjectURL(f);
      input.dataset.preview.split(' ').forEach(function (id) {
        var img = $(id);
        if (img) { img.src = url; img.hidden = false; }
      });
    });
  });
})();
