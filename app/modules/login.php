<?php
if (current_user()) {
    redirect(url('dashboard'));
}
$error = null;
$username = '';
if (is_post()) {
    $username = (string)input('username', '');
    try {
        if (attempt_login($username, (string)($_POST['password'] ?? ''))) {
            redirect(url('dashboard'));
        }
        $error = 'Username atau password salah.';
    } catch (RuntimeException $ex) {
        $error = $ex->getMessage();
    }
}
$logo = upload_url('logo', setting('logo'));
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?= pwa_head('panitia') ?><title>Masuk - <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="<?= asset('assets/vendor/bootstrap/bootstrap.min.css') ?>">
<link rel="stylesheet" href="<?= asset('assets/vendor/bootstrap-icons/bootstrap-icons.min.css') ?>">
<link rel="stylesheet" href="<?= asset('assets/css/app.css') ?>">
</head>
<body class="login-page">
<div class="card shadow-lg" style="width:100%;max-width:380px">
  <div class="card-body p-4">
    <div class="text-center mb-3">
      <?php if ($logo): ?><img src="<?= e($logo) ?>" alt="" style="height:72px"><?php else: ?><i class="bi bi-mortarboard-fill text-primary" style="font-size:3rem"></i><?php endif; ?>
      <h1 class="h5 mt-2 mb-0"><?= e(APP_NAME) ?></h1>
      <div class="text-muted small"><?= e(setting('nama_instansi')) ?></div>
    </div>
    <?php foreach (flashes() as [$type, $msg]): ?><div class="alert alert-<?= e($type) ?> py-2 small"><?= $msg ?></div><?php endforeach; ?>
    <?php if ($error): ?><div class="alert alert-danger py-2 small"><?= e($error) ?></div><?php endif; ?>
    <form method="post" action="<?= e(url('login')) ?>" autocomplete="off">
      <?= csrf_field() ?>
      <div class="mb-3">
        <label class="form-label">Username</label>
        <input type="text" name="username" class="form-control" value="<?= e($username) ?>" required autofocus>
      </div>
      <div class="mb-3">
        <label class="form-label">Password</label>
        <input type="password" name="password" class="form-control" required>
      </div>
      <button class="btn btn-primary w-100"><i class="bi bi-box-arrow-in-right"></i> Masuk</button>
    </form>
    <hr>
    <div class="d-flex gap-2 small">
      <a href="peserta.php" class="btn btn-sm btn-outline-secondary flex-fill"><i class="bi bi-person"></i> Portal Peserta</a>
      <a href="pengawas.php" class="btn btn-sm btn-outline-secondary flex-fill"><i class="bi bi-person-badge"></i> Portal Pengawas</a>
    </div>
    <div class="text-center mt-2"><?= pwa_install_button('btn btn-sm btn-link', true) ?></div>
  </div>
</div>
<script src="<?= asset('assets/js/app.js') ?>"></script>
</body>
</html>
