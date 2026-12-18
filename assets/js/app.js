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
