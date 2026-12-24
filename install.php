<?php
/**
 * Installer Aplikasi Panitia Ujian.
 * Hapus file ini setelah instalasi selesai.
 */
declare(strict_types=1);

define('APP_ROOT', __DIR__);
$configFile = APP_ROOT . '/config/config.php';
$lockFile = APP_ROOT . '/storage/installed.lock';
session_start();

function h($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

$errors = [];
$done = false;
$installed = is_file($lockFile);
$req = [
    'PHP >= 8.0'               => version_compare(PHP_VERSION, '8.0.0', '>='),
    'Ekstensi PDO MySQL'        => extension_loaded('pdo_mysql'),
    'Ekstensi mbstring'         => extension_loaded('mbstring'),
    'Ekstensi fileinfo'         => extension_loaded('fileinfo'),
    'Ekstensi zip (impor XLSX)' => extension_loaded('zip'),
    'Folder config/ dapat ditulis' => is_writable(APP_ROOT . '/config'),
    'Folder storage/ dapat ditulis' => is_writable(APP_ROOT . '/storage'),
    'Folder uploads/ dapat ditulis' => is_writable(APP_ROOT . '/uploads') && is_writable(APP_ROOT . '/uploads/foto') && is_writable(APP_ROOT . '/uploads/logo'),
];

if (empty($_SESSION['inst_token'])) {
    $_SESSION['inst_token'] = bin2hex(random_bytes(16));
}

$f = [
    'db_host' => 'localhost', 'db_port' => '3306', 'db_name' => '', 'db_user' => '', 'db_pass' => '',
    'nama' => 'Administrator', 'username' => 'admin', 'password' => '',
    'instansi' => '', 'jenjang' => 'SMA', 'demo' => '',
];

if (!$installed && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    foreach ($f as $k => $_) {
        $f[$k] = trim((string)($_POST[$k] ?? ''));
    }
    $f['db_pass'] = (string)($_POST['db_pass'] ?? '');
    $f['password'] = (string)($_POST['password'] ?? '');
    if (!hash_equals($_SESSION['inst_token'], (string)($_POST['_token'] ?? ''))) {
        $errors[] = 'Token formulir tidak valid, muat ulang halaman.';
    }
    if ($f['db_name'] === '' || $f['db_user'] === '') {
        $errors[] = 'Nama database dan user database wajib diisi.';
    }
    if (!preg_match('/^[a-z0-9._-]{3,50}$/', strtolower($f['username']))) {
        $errors[] = 'Username admin 3-50 karakter (huruf, angka, titik, minus, garis bawah).';
    }
    if (strlen($f['password']) < 6) {
        $errors[] = 'Password admin minimal 6 karakter.';
    }
    if (!in_array($f['jenjang'], ['SD', 'MI', 'SMP', 'MTs', 'SMA', 'MA', 'SMK', 'Universitas'], true)) {
        $f['jenjang'] = 'SMA';
    }
    if (!$errors) {
        try {
            $pdo = new PDO(
                sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $f['db_host'], (int)$f['db_port'], $f['db_name']),
                $f['db_user'],
                $f['db_pass'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
            $schema = (string)file_get_contents(APP_ROOT . '/app/schema.sql');
            $schema = preg_replace('/^--.*$/m', '', $schema);
            foreach (array_filter(array_map('trim', explode(';', $schema))) as $stmt) {
                $pdo->exec($stmt);
            }
            $exists = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
            if (!$exists) {
                $st = $pdo->prepare('INSERT INTO users (nama, username, password, role) VALUES (?, ?, ?, ?)');
                $st->execute([$f['nama'] ?: 'Administrator', strtolower($f['username']), password_hash($f['password'], PASSWORD_DEFAULT), 'admin']);
            }
            $st = $pdo->prepare('INSERT INTO pengaturan (kunci, nilai) VALUES (?, ?) ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)');
            foreach ([
                'jenjang'       => $f['jenjang'],
                'nama_instansi' => $f['instansi'] ?: 'Nama Sekolah / Kampus',
                'kertas'        => 'A4',
                'kartu_ttd'     => 'ketua',
                'kartu_akun'    => '1',
                'schema_version' => '4',
            ] as $k => $v) {
                $st->execute([$k, $v]);
            }
            $cfg = "<?php\n// Dibuat oleh installer pada " . date('Y-m-d H:i:s') . "\nreturn " . var_export([
                'db' => [
                    'host' => $f['db_host'],
                    'port' => (int)$f['db_port'],
                    'name' => $f['db_name'],
                    'user' => $f['db_user'],
                    'pass' => $f['db_pass'],
                ],
                'timezone' => 'Asia/Jakarta',
                'debug'    => false,
            ], true) . ";\n";
            if (file_put_contents($configFile, $cfg) === false) {
                throw new RuntimeException('Tidak dapat menulis config/config.php. Periksa izin folder config/.');
            }
            @chmod($configFile, 0640);
            if ($f['demo']) {
                require APP_ROOT . '/app/seed.php';
                seed_demo($pdo, $f['jenjang']);
            }
            file_put_contents($lockFile, date('c'));
            $done = true;
        } catch (Throwable $ex) {
            $errors[] = 'Instalasi gagal: ' . $ex->getMessage();
        }
    }
}
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Instalasi Aplikasi Panitia Ujian</title>
<link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
</head>
<body class="bg-light">
<div class="container py-5" style="max-width:820px">
  <h1 class="h3 mb-1">Instalasi Aplikasi Panitia Ujian</h1>
  <p class="text-muted">PHP <?= h(PHP_VERSION) ?> &middot; untuk SD, SMP, SMA, SMK, Madrasah dan Perguruan Tinggi</p>

  <?php if ($installed && !$done): ?>
    <div class="alert alert-success">Aplikasi sudah terpasang. <b>Hapus file <code>install.php</code></b> dari server demi keamanan, lalu <a href="index.php">buka aplikasi</a>.
      <hr><small>Untuk memasang ulang, hapus file <code>storage/installed.lock</code> dan <code>config/config.php</code> terlebih dahulu.</small></div>
  <?php elseif ($done): ?>
    <div class="alert alert-success">
      <h5>Instalasi berhasil!</h5>
      <p>Masuk menggunakan username <b><?= h(strtolower($f['username'])) ?></b> dan password yang Anda buat.</p>
      <p class="mb-2"><b>Penting:</b> hapus file <code>install.php</code> dari server.</p>
      <a href="index.php" class="btn btn-success">Buka Aplikasi</a>
    </div>
  <?php else: ?>
    <div class="card mb-3"><div class="card-body">
      <h6>Pemeriksaan server</h6>
      <ul class="list-unstyled small mb-0">
        <?php foreach ($req as $k => $ok): ?><li><?= $ok ? '<span class="text-success">&#10004;</span>' : '<span class="text-danger">&#10008;</span>' ?> <?= h($k) ?></li><?php endforeach; ?>
      </ul>
    </div></div>
    <?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= h($er) ?></div><?php endforeach; ?>
    <form method="post" class="card"><div class="card-body">
      <input type="hidden" name="_token" value="<?= h($_SESSION['inst_token']) ?>">
      <h6>1. Database MySQL / MariaDB</h6>
      <p class="small text-muted">Buat database terlebih dahulu di aaPanel (menu <b>Databases &rarr; Add database</b>), lalu isikan datanya di sini.</p>
      <div class="row g-3 mb-4">
        <div class="col-md-8"><label class="form-label">Host</label><input name="db_host" class="form-control" value="<?= h($f['db_host']) ?>" required></div>
        <div class="col-md-4"><label class="form-label">Port</label><input name="db_port" class="form-control" value="<?= h($f['db_port']) ?>" required></div>
        <div class="col-md-4"><label class="form-label">Nama database</label><input name="db_name" class="form-control" value="<?= h($f['db_name']) ?>" required></div>
        <div class="col-md-4"><label class="form-label">User database</label><input name="db_user" class="form-control" value="<?= h($f['db_user']) ?>" required></div>
        <div class="col-md-4"><label class="form-label">Password database</label><input type="password" name="db_pass" class="form-control"></div>
      </div>
      <h6>2. Instansi</h6>
      <div class="row g-3 mb-4">
        <div class="col-md-8"><label class="form-label">Nama Sekolah / Perguruan Tinggi</label><input name="instansi" class="form-control" value="<?= h($f['instansi']) ?>"></div>
        <div class="col-md-4"><label class="form-label">Jenjang</label>
          <select name="jenjang" class="form-select"><?php foreach (['SD', 'MI', 'SMP', 'MTs', 'SMA', 'MA', 'SMK', 'Universitas'] as $j): ?><option<?= $f['jenjang'] === $j ? ' selected' : '' ?>><?= $j ?></option><?php endforeach; ?></select></div>
      </div>
      <h6>3. Akun Admin</h6>
      <div class="row g-3 mb-3">
        <div class="col-md-4"><label class="form-label">Nama</label><input name="nama" class="form-control" value="<?= h($f['nama']) ?>" required></div>
        <div class="col-md-4"><label class="form-label">Username</label><input name="username" class="form-control" value="<?= h($f['username']) ?>" required></div>
        <div class="col-md-4"><label class="form-label">Password (min. 6)</label><input type="password" name="password" class="form-control" minlength="6" required></div>
      </div>
      <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="demo" value="1" id="demo" <?= $f['demo'] ? 'checked' : '' ?>><label class="form-check-label" for="demo">Isi dengan <b>data contoh</b> (kelas, ruang, pengawas, peserta, jadwal) untuk mencoba aplikasi</label></div>
      <button class="btn btn-primary" <?= in_array(false, array_slice($req, 0, 2), true) ? 'disabled' : '' ?>>Pasang Sekarang</button>
    </div></form>
  <?php endif; ?>
</div>
</body>
</html>
