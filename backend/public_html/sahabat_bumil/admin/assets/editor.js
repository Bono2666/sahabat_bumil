(function () {
  const form = document.getElementById('article-form');
  if (!form) return;
  const editor = document.getElementById('editor');
  const html = document.getElementById('html');
  const content = document.getElementById('content');
  const toggle = document.getElementById('toggle-html');
  const pvTitle = document.getElementById('pv-title');
  const pvContent = document.getElementById('pv-content');
  const pvImg = document.getElementById('pv-img');
  const imgPreview = document.getElementById('img-preview');
  let sourceMode = false;
  let dirty = false;

  document.execCommand('defaultParagraphSeparator', false, 'p');

  function currentHtml() {
    return sourceMode ? html.value : editor.innerHTML;
  }

  function refreshPreview() {
    pvContent.innerHTML = currentHtml();
    pvTitle.textContent = form.title.value;
  }

  function changed() {
    dirty = true;
    refreshPreview();
  }

  // Remember where the caret was in the editor, so toolbar actions apply there.
  let savedRange = null;
  function saveRange() {
    const sel = window.getSelection();
    if (sel.rangeCount && editor.contains(sel.getRangeAt(0).commonAncestorContainer)) {
      savedRange = sel.getRangeAt(0).cloneRange();
    }
  }
  function restoreRange() {
    editor.focus();
    if (savedRange) {
      const sel = window.getSelection();
      sel.removeAllRanges();
      sel.addRange(savedRange);
    }
  }
  document.addEventListener('selectionchange', saveRange);

  const toolbar = document.getElementById('toolbar');
  // Keep focus (and the caret) in the editor when a toolbar button is pressed.
  toolbar.addEventListener('mousedown', (e) => {
    if (e.target.closest('button') && !sourceMode) e.preventDefault();
  });

  toolbar.addEventListener('click', (e) => {
    const b = e.target.closest('button');
    if (!b || b === toggle) return;
    if (sourceMode) return;
    restoreRange();
    if (b.dataset.cmd) {
      document.execCommand(b.dataset.cmd, false, null);
    } else if (b.dataset.block) {
      document.execCommand('formatBlock', false, b.dataset.block);
    } else if (b.hasAttribute('data-link')) {
      const range = savedRange;
      const url = prompt('Alamat tautan (https://...)', 'https://');
      savedRange = range;
      restoreRange();
      if (url && /^https?:\/\//i.test(url)) {
        document.execCommand('createLink', false, url);
      } else if (url) {
        alert('Tautan harus diawali http:// atau https://');
      }
    }
    changed();
  });

  toggle.addEventListener('click', () => {
    if (sourceMode) {
      editor.innerHTML = html.value;
      html.hidden = true;
      editor.hidden = false;
    } else {
      html.value = editor.innerHTML.replace(/(<\/(p|h\d|li|ul|ol)>|<br>)/gi, '$1\n');
      editor.hidden = true;
      html.hidden = false;
    }
    sourceMode = !sourceMode;
    toggle.classList.toggle('on', sourceMode);
    document.querySelectorAll('#toolbar button:not(#toggle-html)').forEach((x) => { x.disabled = sourceMode; });
  });

  editor.addEventListener('input', changed);
  html.addEventListener('input', changed);
  form.title.addEventListener('input', changed);
  form.querySelectorAll('input, select').forEach((el) => el.addEventListener('change', () => { dirty = true; }));

  document.getElementById('image').addEventListener('change', (e) => {
    const f = e.target.files[0];
    if (!f) return;
    if (f.size > 5 * 1024 * 1024) {
      alert('Gambar terlalu besar (maksimal 5 MB).');
      e.target.value = '';
      return;
    }
    const url = URL.createObjectURL(f);
    [imgPreview, pvImg].forEach((img) => { img.src = url; img.hidden = false; });
  });

  form.addEventListener('submit', () => {
    content.value = currentHtml();
    dirty = false;
  });

  window.addEventListener('beforeunload', (e) => {
    if (dirty) { e.preventDefault(); e.returnValue = ''; }
  });
})();
