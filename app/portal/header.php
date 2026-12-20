<?php
/**
 * Kerangka halaman portal peserta & pengawas.
 * Variabel: $portalTitle, $portalUser (nama|null), $portalLogout (url|null), $portalRefresh (detik|0)
 */
$logo = upload_url('logo', setting('logo'));
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?= pwa_head(basename((string)$_SERVER['SCRIPT_NAME'], '.php')) ?><meta name="robots" content="noindex, nofollow">
<title><?= e($portalTitle) ?> - <?= e(setting('nama_instansi', APP_NAME)) ?></title>
<link rel="stylesheet" href="<?= asset('assets/vendor/bootstrap/bootstrap.min.css') ?>">
<link rel="stylesheet" href="<?= asset('assets/vendor/bootstrap-icons/bootstrap-icons.min.css') ?>">
<link rel="stylesheet" href="<?= asset('assets/css/app.css') ?>">
</head>
<body class="portal">
<nav class="navbar navbar-dark" style="background:var(--sb-bg)">
  <div class="container-lg">
    <span class="navbar-brand d-flex align-items-center gap-2 mb-0">
      <?php if ($logo): ?><img src="<?= e($logo) ?>" alt="" style="height:32px;background:#fff;border-radius:4px;padding:2px"><?php else: ?><i class="bi bi-mortarboard-fill"></i><?php endif; ?>
      <span class="lh-sm"><span class="d-block fs-6 fw-semibold"><?= e($portalTitle) ?></span><small class="text-white-50" style="font-size:.75rem"><?= e(setting('nama_instansi')) ?></small></span>
    </span>
    <div class="d-flex align-items-center gap-2 text-white small">
      <?= pwa_install_button() ?>
    <?php if (!empty($portalUser)): ?>
        <span class="d-none d-sm-inline"><i class="bi bi-person-circle"></i> <?= e($portalUser) ?></span>
        <form method="post" action="<?= e($portalLogout) ?>" class="m-0"><?= csrf_field() ?><button class="btn btn-sm btn-outline-light"><i class="bi bi-box-arrow-right"></i> Keluar</button></form>
    <?php endif; ?>
    </div>
  </div>
</nav>
<main class="container-lg py-3">
<?php foreach (flashes() as [$type, $msg]): ?>
  <div class="alert alert-<?= e($type) ?> alert-dismissible fade show"><?= $msg ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endforeach; ?>
