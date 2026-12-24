// Konfirmasi sebelum aksi berbahaya: <form data-confirm="Pesan">
document.addEventListener('submit', function (e) {
  var msg = e.target.getAttribute('data-confirm');
  if (msg && !window.confirm(msg)) { e.preventDefault(); }
}, true);

// Centang semua: <input type="checkbox" data-check-all=".selector">
document.addEventListener('change', function (e) {
  var sel = e.target.getAttribute && e.target.getAttribute('data-check-all');
  if (sel) {
    document.querySelectorAll(sel).forEach(function (c) { if (!c.disabled) c.checked = e.target.checked; });
  }
});

// Pilih kelas berdasarkan tingkat: <button data-pick-tingkat="10" data-target=".kelas-cb">
document.addEventListener('click', function (e) {
  var b = e.target.closest('[data-pick-tingkat]');
  if (!b) return;
  e.preventDefault();
  var t = b.getAttribute('data-pick-tingkat');
  document.querySelectorAll(b.getAttribute('data-target')).forEach(function (c) {
    if (c.getAttribute('data-tingkat') === t) c.checked = true;
  });
});

// ---------------------------------------------------------------- PWA
// Service worker hanya aktif di HTTPS (atau localhost).
if ('serviceWorker' in navigator && (location.protocol === 'https:' || /^(localhost|127\.0\.0\.1|\[::1\])$/.test(location.hostname))) {
  window.addEventListener('load', function () {
    navigator.serviceWorker.register('sw.js').catch(function (err) { console.warn('Service worker gagal didaftarkan:', err); });
  });
}

// Tombol "Pasang aplikasi": <button data-pwa-install class="d-none">
(function () {
  var prompt = null;
  var standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
  var ios = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  function buttons() { return document.querySelectorAll('[data-pwa-install]'); }
  function show(on) { buttons().forEach(function (b) { b.classList.toggle('d-none', !on); }); }

  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault();
    prompt = e;
    show(true);
  });
  window.addEventListener('appinstalled', function () { prompt = null; show(false); });
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-pwa-install]');
    if (!b) return;
    if (prompt) {
      prompt.prompt();
      prompt.userChoice.finally(function () { prompt = null; show(false); });
    } else if (ios) {
      alert('Untuk memasang aplikasi ini di iPhone/iPad: buka di Safari, ketuk tombol Bagikan (kotak dengan panah ke atas), lalu pilih "Tambahkan ke Layar Utama".');
    }
  });
  // Safari iOS tidak punya beforeinstallprompt: tampilkan petunjuk manual.
  if (ios && !standalone) {
    document.addEventListener('DOMContentLoaded', function () { show(true); });
  }
})();

// ---------------------------------------------------------------- Pilihan dengan pencarian
// <select data-search="Ketik untuk mencari..."> menjadi kotak isian yang menyaring daftar
// sambil mengetik (cocok dengan semua kata, tidak peka huruf besar/kecil).
// Panah atas/bawah untuk berpindah, Enter/Tab untuk memilih, Esc untuk menutup.
(function () {
  function norm(s) { return (s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }
  function esc(s) { return s.replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  // tandai bagian teks yang cocok dengan kata kunci (posisi dihitung pada teks asli, lalu di-escape sekali)
  function sorot(it, words) {
    var text = it.text;
    if (!words.length || it.key.length !== text.length) return esc(text);
    var on = [];
    words.forEach(function (w) {
      var idx = it.key.indexOf(w);
      for (var k = idx; idx !== -1 && k < idx + w.length; k++) on[k] = true;
    });
    var out = '', buka = false;
    for (var k = 0; k < text.length; k++) {
      if (on[k] && !buka) { out += '<mark>'; buka = true; }
      if (!on[k] && buka) { out += '</mark>'; buka = false; }
      out += esc(text[k]);
    }
    return out + (buka ? '</mark>' : '');
  }

  function enhance(sel) {
    if (sel.dataset.searchReady) return;
    sel.dataset.searchReady = '1';
    var items = Array.prototype.filter.call(sel.options, function (o) { return o.value !== ''; })
      .map(function (o) { return { value: o.value, text: o.text, key: norm(o.text) }; });
    var wrap = document.createElement('div');
    wrap.className = 'search-select';
    var input = document.createElement('input');
    input.type = 'text';
    input.className = sel.className.replace(/\bform-select\b/, 'form-control');
    input.placeholder = sel.getAttribute('data-search') || 'Ketik untuk mencari...';
    input.autocomplete = 'off';
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-expanded', 'false');
    if (sel.id) { input.id = sel.id; sel.removeAttribute('id'); }
    var list = document.createElement('div');
    list.className = 'ss-list list-group shadow d-none';
    list.setAttribute('role', 'listbox');
    var required = sel.required;
    sel.required = false; // validasi dipindah ke kotak isian (select tersembunyi tidak bisa difokus)
    input.required = required;
    sel.classList.add('d-none');
    sel.parentNode.insertBefore(wrap, sel);
    wrap.appendChild(input); wrap.appendChild(list); wrap.appendChild(sel);

    var shown = [], active = -1;
    function current() { var o = sel.options[sel.selectedIndex]; return o && o.value !== '' ? o.text : ''; }
    function validate() { input.setCustomValidity(input.value.trim() !== '' && sel.value === '' ? 'Pilih ' + (sel.getAttribute('data-search-label') || 'salah satu') + ' dari daftar.' : ''); }
    function close() { list.classList.add('d-none'); input.setAttribute('aria-expanded', 'false'); active = -1; }
    function pick(it) {
      sel.value = it.value;
      input.value = it.text;
      validate(); close();
      sel.dispatchEvent(new Event('change', { bubbles: true }));
    }
    function setActive(i) {
      var els = list.querySelectorAll('.list-group-item-action');
      if (!els.length) return;
      active = (i + els.length) % els.length;
      els.forEach(function (el, k) { el.classList.toggle('active', k === active); });
      els[active].scrollIntoView({ block: 'nearest' });
    }
    function render() {
      var q = norm(input.value).trim();
      var words = q.split(/\s+/).filter(Boolean);
      // saat isian sama dengan pilihan sekarang, tampilkan semua
      if (input.value === current()) words = [];
      shown = items.filter(function (it) { return words.every(function (w) { return it.key.indexOf(w) !== -1; }); });
      // yang diawali kata kunci tampil lebih dulu
      if (words.length) shown.sort(function (a, b) { return (b.key.indexOf(words[0]) === 0) - (a.key.indexOf(words[0]) === 0); });
      var html = shown.slice(0, 100).map(function (it, i) {
        return '<button type="button" class="list-group-item list-group-item-action py-1" role="option" data-i="' + i + '">' + sorot(it, words) + '</button>';
      }).join('');
      if (!shown.length) html = '<div class="list-group-item text-muted small">Tidak ditemukan.</div>';
      else if (shown.length > 100) html += '<div class="list-group-item text-muted small">' + (shown.length - 100) + ' lainnya, ketik lebih spesifik...</div>';
      list.innerHTML = html;
      list.classList.remove('d-none');
      input.setAttribute('aria-expanded', 'true');
      active = -1;
      if (words.length && shown.length) setActive(0);
    }

    input.value = current();
    // daftar terbuka saat diklik atau mulai mengetik (bukan saat autofocus)
    input.addEventListener('focus', function () { input.select(); });
    input.addEventListener('click', function () { if (list.classList.contains('d-none')) render(); });
    input.addEventListener('input', function () {
      if (input.value !== current()) sel.value = '';
      validate(); render();
    });
    input.addEventListener('keydown', function (e) {
      var open = !list.classList.contains('d-none');
      if (e.key === 'ArrowDown') { e.preventDefault(); if (!open) render(); setActive(active + 1); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); if (!open) render(); setActive(active - 1); }
      else if (e.key === 'Enter') { if (open && active >= 0 && shown[active]) { e.preventDefault(); pick(shown[active]); } else if (open && sel.value === '') { e.preventDefault(); } }
      else if (e.key === 'Tab') { if (open && active >= 0 && shown[active] && sel.value === '') pick(shown[active]); else close(); }
      else if (e.key === 'Escape') { if (open) { e.preventDefault(); close(); } }
    });
    list.addEventListener('mousedown', function (e) { e.preventDefault(); }); // agar input tidak kehilangan fokus
    list.addEventListener('click', function (e) {
      var b = e.target.closest('[data-i]');
      if (b) pick(shown[+b.getAttribute('data-i')]);
    });
    input.addEventListener('blur', function () {
      if (sel.value === '' && shown.length === 1 && input.value.trim() !== '') pick(shown[0]);
      else if (sel.value !== '') input.value = current();
      validate(); close();
    });
    if (sel.autofocus) { sel.autofocus = false; input.focus(); }
  }

  document.querySelectorAll('select[data-search]').forEach(enhance);
})();

// ---------------------------------------------------------------- Jam otomatis dari waktu sesi
// <form data-sesi-waktu='{"1":{"mulai":"07:30","selesai":"09:30","jumat_mulai":"","jumat_selesai":""}}'>
// Mengganti sesi selalu mengisi jam; mengganti tanggal hanya mengisi ulang bila jam belum diubah manual.
document.querySelectorAll('form[data-sesi-waktu]').forEach(function (f) {
  var map = {};
  try { map = JSON.parse(f.getAttribute('data-sesi-waktu')) || {}; } catch (e) { return; }
  var sesi = f.elements['sesi'], tgl = f.elements['tanggal'], jm = f.elements['jam_mulai'], js = f.elements['jam_selesai'];
  var info = f.querySelector('[data-sesi-info]');
  if (!sesi || !jm || !js || !Object.keys(map).length) return;
  function waktu() {
    var w = map[parseInt(sesi.value, 10)];
    if (!w) return null;
    var jumat = tgl && tgl.value && new Date(tgl.value + 'T00:00:00').getDay() === 5;
    return (jumat && w.jumat_mulai && w.jumat_selesai) ? [w.jumat_mulai, w.jumat_selesai, true] : [w.mulai, w.selesai, false];
  }
  var auto = null; // jam terakhir yang diisi otomatis
  function tampilInfo(w) {
    if (!info) return;
    if (w) info.textContent = 'Waktu sesi ' + sesi.value + ': ' + w[0] + '–' + w[1] + (w[2] ? ' (Jumat)' : '');
    else info.textContent = 'Waktu sesi ' + (sesi.value || '?') + ' belum diatur; isi jam manual.';
  }
  function terapkan(paksa) {
    var w = waktu();
    tampilInfo(w);
    if (!w) return;
    var belumDiubah = auto && jm.value === auto[0] && js.value === auto[1];
    if (paksa || belumDiubah) {
      jm.value = w[0]; js.value = w[1];
      auto = [w[0], w[1]];
      [jm, js].forEach(function (el) { el.classList.add('is-valid'); setTimeout(function () { el.classList.remove('is-valid'); }, 900); });
    }
  }
  // saat dibuka: anggap jam "otomatis" bila sama dengan waktu sesinya
  var w0 = waktu();
  if (w0 && jm.value === w0[0] && js.value === w0[1]) auto = [w0[0], w0[1]];
  tampilInfo(w0);
  sesi.addEventListener('input', function () { terapkan(true); });
  sesi.addEventListener('change', function () { terapkan(true); });
  if (tgl) tgl.addEventListener('change', function () { terapkan(false); });
});
