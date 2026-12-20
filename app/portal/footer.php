</main>
<footer class="text-center small text-muted py-3"><?= e(APP_NAME) ?> &middot; <?= e(setting('nama_instansi')) ?></footer>
<script src="<?= asset('assets/vendor/bootstrap/bootstrap.bundle.min.js') ?>"></script>
<script src="<?= asset('assets/js/app.js') ?>"></script>
<?php if (!empty($portalRefresh)): ?>
<script>
// muat ulang berkala agar token & status peserta selalu terbaru (ditunda bila sedang mengetik)
setInterval(function () {
  var a = document.activeElement;
  if (!a || !/INPUT|TEXTAREA|SELECT/.test(a.tagName)) { location.reload(); }
}, <?= (int)$portalRefresh * 1000 ?>);
</script>
<?php endif; ?>
</body>
</html>
