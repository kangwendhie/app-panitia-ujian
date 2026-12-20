<?php
/** @var string $page */
$u = current_user();
$ua = ujian_aktif();
$logo = upload_url('logo', setting('logo'));
$menu = [
    ['dashboard', 'speedometer2', 'Dashboard', null],
    ['#', null, 'Data Master', null],
    ['peserta', 'people', 'Peserta Ujian', null],
    ['kelas', 'diagram-3', L('kelas'), null],
    ['mapel', 'book', L('mapel'), null],
    ['ruang', 'door-open', 'Ruangan', null],
    ['pengawas', 'person-badge', 'Pengawas', null],
    ['#', null, 'Pelaksanaan', null],
    ['jadwal', 'calendar-week', 'Jadwal Ujian', null],
    ['soal', 'file-earmark-arrow-up', 'Unggah Soal', null],
    ['pantau', 'display', 'Pantau & Token', null],
    ['penempatan', 'grid-3x3-gap', 'Pembagian Ruangan', null],
    ['tugas_pengawas', 'person-check', 'Tugas Pengawas', null],
    ['berita_acara', 'file-earmark-text', 'Berita Acara', null],
    ['cetak', 'printer', 'Cetak Dokumen', null],
    ['#', null, 'Administrasi', 'admin'],
    ['ujian', 'flag', 'Kegiatan Ujian', 'admin'],
    ['users', 'shield-lock', 'Pengguna', 'admin'],
    ['pengaturan', 'gear', 'Pengaturan', 'admin'],
    ['data', 'database', 'Data & Reset', 'admin'],
];
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?= pwa_head('panitia') ?><title><?= e(($title ? $title . ' - ' : '') . APP_NAME) ?></title>
<link rel="stylesheet" href="<?= asset('assets/vendor/bootstrap/bootstrap.min.css') ?>">
<link rel="stylesheet" href="<?= asset('assets/vendor/bootstrap-icons/bootstrap-icons.min.css') ?>">
<link rel="stylesheet" href="<?= asset('assets/css/app.css') ?>">
</head>
<body>
<div class="app-wrap">
  <aside class="sidebar" id="sidebar">
    <div class="brand">
      <?php if ($logo): ?><img src="<?= e($logo) ?>" alt=""><?php else: ?><i class="bi bi-mortarboard-fill fs-3"></i><?php endif; ?>
      <div>
        <div class="fw-semibold lh-sm">Panitia Ujian</div>
        <small class="text-white-50 d-block text-truncate" style="max-width:170px"><?= e(setting('nama_instansi', 'Nama Instansi')) ?></small>
      </div>
    </div>
    <nav class="nav flex-column">
      <?php foreach ($menu as [$p, $icon, $label, $role]):
          if ($role === 'admin' && !is_admin()) continue;
          if ($p === '#'): ?>
        <div class="nav-head"><?= e($label) ?></div>
      <?php else: ?>
        <a class="nav-link<?= $page === $p ? ' active' : '' ?>" href="<?= e(url($p)) ?>"><i class="bi bi-<?= $icon ?>"></i> <?= e($label) ?></a>
      <?php endif; endforeach; ?>
    </nav>
  </aside>
  <div class="main">
    <header class="topbar d-flex align-items-center gap-2">
      <button class="btn btn-sm btn-outline-secondary d-lg-none" type="button" onclick="document.getElementById('sidebar').classList.toggle('show')"><i class="bi bi-list"></i></button>
      <div class="me-auto small">
        <?php if ($ua): ?>
          <span class="badge text-bg-success"><i class="bi bi-flag-fill"></i> Aktif</span>
          <span class="fw-semibold"><?= e($ua['nama']) ?></span>
          <span class="text-muted d-none d-md-inline">&middot; <?= e(L('tahun')) ?> <?= e($ua['tahun_ajaran']) ?> <?= e($ua['semester']) ?></span>
        <?php else: ?>
          <span class="badge text-bg-warning">Belum ada kegiatan ujian aktif</span>
        <?php endif; ?>
      </div>
      <?= pwa_install_button('btn btn-sm btn-outline-primary') ?>
      <div class="dropdown">
        <button class="btn btn-sm btn-light dropdown-toggle" data-bs-toggle="dropdown"><i class="bi bi-person-circle"></i> <?= e($u['nama']) ?></button>
        <ul class="dropdown-menu dropdown-menu-end">
          <li><span class="dropdown-item-text small text-muted">Masuk sebagai <b><?= e(ucfirst($u['role'])) ?></b></span></li>
          <li><a class="dropdown-item" href="<?= e(url('profil')) ?>"><i class="bi bi-key"></i> Profil &amp; Password</a></li>
          <li><hr class="dropdown-divider"></li>
          <li>
            <form method="post" action="<?= e(url('logout')) ?>"><?= csrf_field() ?>
              <button class="dropdown-item text-danger"><i class="bi bi-box-arrow-right"></i> Keluar</button>
            </form>
          </li>
        </ul>
      </div>
    </header>
    <main class="content">
      <?php foreach (flashes() as [$type, $msg]): ?>
        <div class="alert alert-<?= e($type) ?> alert-dismissible fade show"><?= $msg ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
      <?php endforeach; ?>
