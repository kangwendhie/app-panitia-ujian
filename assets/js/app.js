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
