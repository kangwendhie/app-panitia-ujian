<?php
/**
 * Portal Pengawas Ujian.
 * Pengawas melihat ruang yang ditugaskan, membuat/mengganti token, dan
 * memantau peserta yang sudah membuka soal.
 */
declare(strict_types=1);

define('APP_SESSION', 'PENGAWASUJIAN');
require __DIR__ . '/app/bootstrap.php';
require APP_ROOT . '/app/portal/ruang.php';

$a = (is_string($_GET['a'] ?? null) ? $_GET['a'] : 'beranda');
if (is_post()) {
    csrf_check();
}
$self = fn(array $q = []) => 'pengawas.php' . ($q ? '?' . http_build_query($q) : '');
$ua = ujian_aktif();
$portalTitle = 'Portal Pengawas Ujian';

function pengawas_aktif(): ?array
{
    $id = (int)($_SESSION['gid'] ?? 0);
    if (!$id) {
        return null;
    }
    $g = row('SELECT * FROM pengawas WHERE id = ?', [$id]);
    if (!$g || !$g['sesi_login'] || !hash_equals((string)$g['sesi_login'], (string)($_SESSION['sl'] ?? ''))) {
        $_SESSION = [];
        if ($g) {
            flash('warning', 'Anda telah keluar karena akun ini digunakan untuk login di perangkat lain.');
        }
        return null;
    }
    return $g;
}

/* ------------------------------------------------------------ login / logout */
if ($a === 'logout') {
    if (is_post() && ($g = pengawas_aktif())) {
        db_update('pengawas', ['sesi_login' => null], 'id = ?', [$g['id']]);
    }
    $_SESSION = [];
    session_regenerate_id(true);
    redirect($self());
}

if ($a === 'login') {
    $error = null;
    $username = (string)input('username', '');
    if (is_post()) {
        $kunci = 'pengawas:' . mb_substr(mb_strtolower($username), 0, 100);
        try {
            batas_cek($kunci);
            $pw = (string)($_POST['password'] ?? '');
            $g = $username !== '' ? row('SELECT * FROM pengawas WHERE username = ?', [$username]) : null;
            if ($g && (string)$g['password_akses'] !== '' && hash_equals((string)$g['password_akses'], $pw)) {
                batas_bersih($kunci);
                session_regenerate_id(true);
                $sl = bin2hex(random_bytes(24));
                db_update('pengawas', ['sesi_login' => $sl, 'last_login' => date('Y-m-d H:i:s')], 'id = ?', [$g['id']]);
                $_SESSION['gid'] = (int)$g['id'];
                $_SESSION['sl'] = $sl;
                redirect($self());
            }
            batas_gagal($kunci);
            $error = 'Username atau password salah.';
        } catch (RuntimeException $ex) {
            $error = $ex->getMessage();
        }
    }
    $portalUser = null;
    require APP_ROOT . '/app/portal/header.php';
    ?>
    <div class="row justify-content-center mt-md-4"><div class="col-sm-9 col-md-6 col-lg-4">
      <div class="card shadow-sm"><div class="card-body p-4">
        <h1 class="h5 text-center mb-3">Masuk Pengawas</h1>
        <?php if ($error): ?><div class="alert alert-danger py-2 small"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="<?= e($self(['a' => 'login'])) ?>" autocomplete="off"><?= csrf_field() ?>
          <div class="mb-3"><label class="form-label">Username</label><input name="username" class="form-control" value="<?= e($username) ?>" required autofocus autocapitalize="off"></div>
          <div class="mb-3"><label class="form-label">Password</label><input type="password" name="password" class="form-control" required></div>
          <button class="btn btn-primary w-100"><i class="bi bi-box-arrow-in-right"></i> Masuk</button>
        </form>
        <p class="small text-muted mt-3 mb-0">Akun pengawas diberikan oleh panitia ujian.</p>
      </div></div>
    </div></div>
    <?php
    require APP_ROOT . '/app/portal/footer.php';
    exit;
}

$g = pengawas_aktif();
if (!$g) {
    redirect($self(['a' => 'login']));
}
$portalUser = $g['nama'];
$portalLogout = $self(['a' => 'logout']);
$uid = (int)($ua['id'] ?? 0);

/** Tugas pengawas ini pada kegiatan aktif: daftar [jadwal, ruang]. */
$tugas = [];
if ($uid) {
    $ruangAll = [];
    foreach (rows('SELECT * FROM ruang') as $r) {
        $ruangAll[(int)$r['id']] = $r;
    }
    $jadwalAll = [];
    foreach (jadwal_list($uid) as $j) {
        $jadwalAll[(int)$j['id']] = $j;
    }
    foreach (rows('SELECT jp.jadwal_id, jp.ruang_id FROM jadwal_pengawas jp JOIN jadwal j ON j.id = jp.jadwal_id
        WHERE j.ujian_id = ? AND (jp.pengawas1_id = ? OR jp.pengawas2_id = ?) ORDER BY j.tanggal, j.jam_mulai', [$uid, $g['id'], $g['id']]) as $x) {
        if (isset($jadwalAll[(int)$x['jadwal_id']], $ruangAll[(int)$x['ruang_id']])) {
            $tugas[$x['jadwal_id'] . '_' . $x['ruang_id']] = [$jadwalAll[(int)$x['jadwal_id']], $ruangAll[(int)$x['ruang_id']]];
        }
    }
}

/* ------------------------------------------------------------ aksi token / reset */
if (is_post() && in_array($a, ['token', 'reset'], true)) {
    $key = input_int('jadwal_id') . '_' . input_int('ruang_id');
    if (!isset($tugas[$key])) {
        flash('danger', 'Anda tidak ditugaskan di ruang tersebut.');
    } else {
        [$type, $msg] = proses_aksi_ruang($a, $tugas[$key][0], (int)$tugas[$key][1]['id'], $g['nama']);
        flash($type, $msg);
    }
    redirect($self());
}

/* ------------------------------------------------------------ beranda */
$hariIni = date('Y-m-d');
$tugasHariIni = array_filter($tugas, fn($t) => $t[0]['tanggal'] === $hariIni);
$tugasLain = array_filter($tugas, fn($t) => $t[0]['tanggal'] > $hariIni);
$portalRefresh = 30;
require APP_ROOT . '/app/portal/header.php';
?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <h1 class="h5 mb-0 me-auto">Tugas Hari Ini <small class="text-muted fs-6">&middot; <?= e(tgl_indo($hariIni, true)) ?></small></h1>
  <a href="<?= e($self()) ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-clockwise"></i> Muat ulang</a>
</div>
<?php if (!$ua): ?><div class="alert alert-warning">Belum ada kegiatan ujian yang aktif.</div><?php endif; ?>
<div class="alert alert-info small py-2"><i class="bi bi-info-circle"></i> Sampaikan token kepada peserta di ruang Anda (mis. tulis di papan tulis) saat ujian dimulai. Peserta yang sudah membuka soal tidak terpengaruh bila token diganti. Halaman ini diperbarui otomatis setiap 30 detik.</div>
<?php foreach ($tugasHariIni as [$j, $r]) {
    tampil_ruang($j, $r, $g['nama'], $self(['a' => 'token']), $self(['a' => 'reset']));
} ?>
<?php if ($ua && !$tugasHariIni): ?><div class="card mb-3"><div class="card-body text-muted">Tidak ada tugas mengawas hari ini.</div></div><?php endif; ?>
<?php if ($tugasLain): ?>
  <h2 class="h6 mt-4">Tugas berikutnya</h2>
  <div class="card"><div class="table-responsive"><table class="table table-sm mb-0">
    <thead><tr><th>Tanggal</th><th>Waktu</th><th>Ruang</th><th><?= e(L('mapel')) ?></th></tr></thead>
    <?php foreach ($tugasLain as [$j, $r]): ?><tr><td><?= e(tgl_indo($j['tanggal'], true)) ?></td><td>Sesi <?= (int)$j['sesi'] ?>, <?= jam($j['jam_mulai']) ?>-<?= jam($j['jam_selesai']) ?></td><td><?= e($r['kode']) ?></td><td><?= e($j['mapel']) ?></td></tr><?php endforeach; ?>
  </table></div></div>
<?php endif; ?>
<?php
require APP_ROOT . '/app/portal/footer.php';
