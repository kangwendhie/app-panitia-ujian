<?php
/**
 * Portal Peserta Ujian.
 * Peserta login dengan username & password ujian (tercetak di kartu peserta),
 * lalu membuka naskah soal menggunakan token dari pengawas ruang.
 */
declare(strict_types=1);

define('APP_SESSION', 'PESERTAUJIAN');
require __DIR__ . '/app/bootstrap.php';

$a = (is_string($_GET['a'] ?? null) ? $_GET['a'] : 'beranda');
if (is_post()) {
    csrf_check();
}
$self = fn(array $q = []) => 'peserta.php' . ($q ? '?' . http_build_query($q) : '');
$ua = ujian_aktif();

/** Peserta yang sedang login; satu akun hanya boleh aktif di satu perangkat. */
function peserta_aktif(): ?array
{
    $id = (int)($_SESSION['pid'] ?? 0);
    if (!$id) {
        return null;
    }
    $p = row('SELECT p.*, k.nama kelas FROM peserta p LEFT JOIN kelas k ON k.id = p.kelas_id WHERE p.id = ?', [$id]);
    if (!$p || !$p['sesi_login'] || !hash_equals((string)$p['sesi_login'], (string)($_SESSION['sl'] ?? ''))) {
        $_SESSION = [];
        if ($p) {
            flash('warning', 'Anda telah keluar karena akun ini digunakan untuk login di perangkat lain.');
        }
        return null;
    }
    return $p;
}

/* ------------------------------------------------------------ login / logout */
if ($a === 'logout') {
    if (is_post() && ($p = peserta_aktif())) {
        db_update('peserta', ['sesi_login' => null], 'id = ?', [$p['id']]);
    }
    $_SESSION = [];
    session_regenerate_id(true);
    redirect($self());
}

if ($a === 'login') {
    $error = null;
    $username = (string)input('username', '');
    if (is_post()) {
        $kunci = 'peserta:' . mb_substr(mb_strtolower($username), 0, 100);
        try {
            batas_cek($kunci);
            $pw = (string)($_POST['password'] ?? '');
            $p = $username !== '' ? row('SELECT * FROM peserta WHERE (username = ? OR (username IS NULL AND nomor_peserta = ?)) LIMIT 1', [$username, $username]) : null;
            if ($p && $p['password_ujian'] !== null && $p['password_ujian'] !== '' && hash_equals((string)$p['password_ujian'], $pw)) {
                batas_bersih($kunci);
                session_regenerate_id(true);
                $sl = bin2hex(random_bytes(24));
                db_update('peserta', ['sesi_login' => $sl, 'last_login' => date('Y-m-d H:i:s')], 'id = ?', [$p['id']]);
                $_SESSION['pid'] = (int)$p['id'];
                $_SESSION['sl'] = $sl;
                redirect($self());
            }
            batas_gagal($kunci);
            $error = 'Username atau password salah.';
        } catch (RuntimeException $ex) {
            $error = pesan_galat($ex);
        }
    }
    $portalTitle = 'Portal Peserta Ujian';
    $portalUser = null;
    require APP_ROOT . '/app/portal/header.php';
    ?>
    <div class="row justify-content-center mt-md-4"><div class="col-sm-9 col-md-6 col-lg-4">
      <div class="card shadow-sm"><div class="card-body p-4">
        <h1 class="h5 text-center mb-1">Masuk Peserta</h1>
        <p class="text-center text-muted small mb-3"><?= e($ua['nama'] ?? 'Ujian') ?></p>
        <?php if ($error): ?><div class="alert alert-danger py-2 small"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="<?= e($self(['a' => 'login'])) ?>" autocomplete="off"><?= csrf_field() ?>
          <div class="mb-3"><label class="form-label">Username</label><input name="username" class="form-control" value="<?= e($username) ?>" required autofocus autocapitalize="off"></div>
          <div class="mb-3"><label class="form-label">Password</label><input type="password" name="password" class="form-control" required></div>
          <button class="btn btn-primary w-100"><i class="bi bi-box-arrow-in-right"></i> Masuk</button>
        </form>
        <p class="small text-muted mt-3 mb-0">Username &amp; password tercantum pada <b>kartu peserta ujian</b>.</p>
      </div></div>
    </div></div>
    <?php
    require APP_ROOT . '/app/portal/footer.php';
    exit;
}

$p = peserta_aktif();
if (!$p) {
    redirect($self(['a' => 'login']));
}
if (!$ua) {
    $portalTitle = 'Portal Peserta Ujian';
    $portalUser = $p['nama'];
    $portalLogout = $self(['a' => 'logout']);
    require APP_ROOT . '/app/portal/header.php';
    echo '<div class="alert alert-warning">Belum ada kegiatan ujian yang aktif.</div>';
    require APP_ROOT . '/app/portal/footer.php';
    exit;
}
$uid = (int)$ua['id'];
$pn = penempatan_peserta($uid, (int)$p['id']);
$jadwalSaya = jadwal_untuk_peserta($p, $uid, $pn);
$jadwalIds = array_map(fn($j) => (int)$j['id'], $jadwalSaya);

/** Periksa apakah peserta boleh melihat soal jadwal ini sekarang. Mengembalikan pesan galat atau null. */
$cekAkses = function (array $j, bool $butuhAkses) use ($p, $pn, $jadwalIds): ?string {
    if (!in_array((int)$j['id'], $jadwalIds, true)) {
        return 'Jadwal ini bukan untuk Anda.';
    }
    if (!$j['soal_rilis']) {
        return 'Soal untuk jadwal ini belum didistribusikan oleh panitia.';
    }
    if (!$pn) {
        return 'Anda belum ditempatkan di ruang ujian. Hubungi pengawas atau panitia.';
    }
    $st = jadwal_status($j);
    if ($st === 'belum') {
        return 'Ujian belum dimulai. Soal dapat dibuka mulai pukul ' . date('H:i', jadwal_jendela($j)[0]) . '.';
    }
    if ($st === 'selesai') {
        return 'Waktu ujian telah berakhir.';
    }
    if ($butuhAkses && !val('SELECT id FROM akses_soal WHERE jadwal_id = ? AND peserta_id = ?', [$j['id'], $p['id']])) {
        return 'Masukkan token terlebih dahulu.';
    }
    return null;
};

/* ------------------------------------------------------------ masukkan token */
if ($a === 'token' && is_post()) {
    $j = jadwal_get(input_int('jadwal_id'));
    if (!$j) {
        redirect($self());
    }
    $kunci = 'token:' . $p['id'] . ':' . $j['id'];
    try {
        if ($err = $cekAkses($j, false)) {
            throw new RuntimeException($err);
        }
        batas_cek($kunci, 5, 300);
        $input = strtoupper(preg_replace('/\s+/', '', (string)input('token')));
        $t = token_get((int)$j['id'], (int)$pn['ruang_id']);
        if (!$t || !token_masih_berlaku($t) || !hash_equals((string)$t['token'], $input)) {
            batas_gagal($kunci, 300);
            throw new RuntimeException($t && !token_masih_berlaku($t) && hash_equals((string)$t['token'], $input)
                ? 'Token sudah kedaluwarsa. Minta token terbaru kepada pengawas.'
                : 'Token salah. Periksa kembali token yang diberikan pengawas ruang ' . $pn['ruang_kode'] . '.');
        }
        batas_bersih($kunci);
        q('INSERT IGNORE INTO akses_soal (jadwal_id, peserta_id, ruang_id, dibuka_at, ip, perangkat) VALUES (?, ?, ?, ?, ?, ?)',
            [$j['id'], $p['id'], $pn['ruang_id'], date('Y-m-d H:i:s'), ip_klien(), mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250)]);
        redirect($self(['a' => 'soal', 'id' => $j['id']]));
    } catch (RuntimeException $ex) {
        flash('danger', e(pesan_galat($ex)));
        redirect($self());
    }
}

/* ------------------------------------------------------------ berkas soal */
if ($a === 'berkas') {
    $s = row("SELECT * FROM soal WHERE id = ? AND jenis = 'naskah'", [input_int('id')]);
    $j = $s ? jadwal_get((int)$s['jadwal_id']) : null;
    if (!$s || !$j || $cekAkses($j, true) !== null || !($path = soal_path($s['file']))) {
        http_response_code(403);
        exit('Akses ditolak.');
    }
    soal_kirim($path, $s['nama_asli'], true);
}

$portalTitle = 'Portal Peserta Ujian';
$portalUser = $p['nama'];
$portalLogout = $self(['a' => 'logout']);

/* ------------------------------------------------------------ lihat soal */
if ($a === 'soal') {
    $j = jadwal_get(input_int('id'));
    $err = $j ? $cekAkses($j, true) : 'Jadwal tidak ditemukan.';
    if ($err) {
        flash('warning', e($err));
        redirect($self());
    }
    $naskah = naskah_peserta((int)$j['id']);
    $sisa = jadwal_jendela($j)[1] - time();
    $tanda = trim(($p['nomor_peserta'] ?: $p['nis']) . ' - ' . $p['nama']);
    require APP_ROOT . '/app/portal/header.php';
    ?>
    <div class="viewer-bar card mb-2"><div class="card-body py-2 d-flex flex-wrap gap-2 align-items-center">
      <div class="me-auto"><b><?= e($j['mapel']) ?></b> <span class="small text-muted">&middot; Ruang <?= e($pn['ruang_kode']) ?></span></div>
      <span class="badge text-bg-warning fs-6"><i class="bi bi-clock"></i> Sisa waktu <span class="countdown" id="cd" data-sisa="<?= (int)$sisa ?>"><?= e(sisa_waktu($sisa)) ?></span></span>
      <div class="btn-group btn-group-sm" id="zoomBtns">
        <button class="btn btn-outline-secondary" data-zoom="-0.2" title="Perkecil"><i class="bi bi-zoom-out"></i></button>
        <button class="btn btn-outline-secondary" data-zoom="0.2" title="Perbesar"><i class="bi bi-zoom-in"></i></button>
      </div>
      <a href="<?= e($self()) ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-arrow-left"></i> Kembali</a>
    </div></div>
    <?php if (!$naskah): ?>
      <div class="alert alert-warning">Naskah soal belum tersedia. Hubungi pengawas.</div>
    <?php endif; ?>
    <?php foreach ($naskah as $i => $s): $ext = strtolower(pathinfo($s['file'], PATHINFO_EXTENSION)); $src = $self(['a' => 'berkas', 'id' => $s['id']]); ?>
      <?php if (count($naskah) > 1): ?><h6 class="mt-3"><?= e($s['keterangan'] ?: 'Naskah ' . ($i + 1)) ?></h6><?php endif; ?>
      <?php if ($ext === 'pdf'): ?>
        <div class="viewer pdf-view" data-src="<?= e($src) ?>"><div class="text-center text-white-50 py-5">Memuat soal...</div></div>
      <?php elseif (in_array($ext, ['jpg', 'jpeg', 'png'], true)): ?>
        <div class="viewer"><img src="<?= e($src) ?>" alt="Soal" draggable="false"></div>
      <?php else: ?>
        <div class="card"><div class="card-body">
          <p class="mb-2"><i class="bi bi-file-earmark"></i> <?= e($s['nama_asli']) ?> (<?= e(format_bytes((int)$s['ukuran'])) ?>)</p>
          <p class="small text-muted">Berkas ini tidak dapat ditampilkan langsung di browser.</p>
          <a class="btn btn-primary btn-sm" href="<?= e($src) ?>"><i class="bi bi-download"></i> Buka berkas</a>
        </div></div>
      <?php endif; ?>
    <?php endforeach; ?>
    <script src="<?= asset('assets/vendor/pdfjs/pdf.min.js') ?>"></script>
    <script>
    (function () {
      var tanda = <?= json_encode($tanda, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
      var scale = window.innerWidth < 700 ? 1.0 : 1.4;
      pdfjsLib.GlobalWorkerOptions.workerSrc = <?= json_encode(asset('assets/vendor/pdfjs/pdf.worker.min.js')) ?>;
      var docs = [];
      function watermark(ctx, w, h) {
        ctx.save();
        ctx.globalAlpha = 0.10; ctx.fillStyle = '#000';
        ctx.font = 'bold ' + Math.round(w / 28) + 'px sans-serif';
        ctx.translate(w / 2, h / 2); ctx.rotate(-Math.PI / 6);
        for (var y = -h; y < h; y += w / 5) { ctx.fillText(tanda, -ctx.measureText(tanda).width / 2, y); }
        ctx.restore();
      }
      function render(box, pdf) {
        box.innerHTML = '';
        var chain = Promise.resolve();
        for (var n = 1; n <= pdf.numPages; n++) {
          (function (n) {
            chain = chain.then(function () { return pdf.getPage(n); }).then(function (page) {
              var ratio = window.devicePixelRatio || 1;
              var vp = page.getViewport({ scale: scale * ratio });
              var c = document.createElement('canvas');
              c.width = vp.width; c.height = vp.height; c.style.width = (vp.width / ratio) + 'px';
              box.appendChild(c);
              var ctx = c.getContext('2d');
              return page.render({ canvasContext: ctx, viewport: vp }).promise.then(function () { watermark(ctx, c.width, c.height); });
            });
          })(n);
        }
        return chain;
      }
      document.querySelectorAll('.pdf-view').forEach(function (box) {
        pdfjsLib.getDocument({ url: box.getAttribute('data-src'), withCredentials: true }).promise
          .then(function (pdf) { docs.push([box, pdf]); return render(box, pdf); })
          .catch(function () { box.innerHTML = '<div class="text-center text-white py-5">Soal gagal dimuat. Muat ulang halaman atau hubungi pengawas.</div>'; });
      });
      document.getElementById('zoomBtns').addEventListener('click', function (e) {
        var b = e.target.closest('[data-zoom]'); if (!b) return;
        scale = Math.min(3, Math.max(0.6, scale + parseFloat(b.getAttribute('data-zoom'))));
        docs.forEach(function (d) { render(d[0], d[1]); });
      });
      document.addEventListener('contextmenu', function (e) { if (e.target.closest('.viewer')) e.preventDefault(); });
      // hitung mundur; saat habis halaman dimuat ulang sehingga soal tertutup
      var cd = document.getElementById('cd'), sisa = parseInt(cd.getAttribute('data-sisa'), 10), t0 = Date.now();
      setInterval(function () {
        var s = sisa - Math.floor((Date.now() - t0) / 1000);
        if (s <= 0) { location.href = <?= json_encode($self()) ?>; return; }
        var h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), d = s % 60;
        cd.textContent = (h ? h + ':' : '') + String(m).padStart(2, '0') + ':' + String(d).padStart(2, '0');
      }, 1000);
    })();
    </script>
    <?php
    require APP_ROOT . '/app/portal/footer.php';
    exit;
}

/* ------------------------------------------------------------ beranda */
$akses = [];
foreach (rows('SELECT jadwal_id FROM akses_soal WHERE peserta_id = ?', [$p['id']]) as $r) {
    $akses[(int)$r['jadwal_id']] = true;
}
$hariIni = date('Y-m-d');
$portalRefresh = 60;
require APP_ROOT . '/app/portal/header.php';
?>
<div class="card mb-3"><div class="card-body">
  <div class="row g-2 small">
    <div class="col-sm-6 col-lg-3"><span class="text-muted">Nama</span><br><b><?= e($p['nama']) ?></b></div>
    <div class="col-sm-6 col-lg-3"><span class="text-muted">No. Peserta</span><br><b><?= e($p['nomor_peserta'] ?: '-') ?></b></div>
    <div class="col-sm-6 col-lg-3"><span class="text-muted"><?= e(L('kelas')) ?></span><br><?= e($p['kelas'] ?: '-') ?></div>
    <div class="col-sm-6 col-lg-3"><span class="text-muted">Ruang</span><br><?= $pn ? '<b>' . e($pn['ruang_kode']) . '</b> ' . e($pn['ruang_nama']) . ($pn['no_kursi'] ? ' &middot; Kursi ' . (int)$pn['no_kursi'] : '') . ($pn['sesi'] ? ' &middot; Sesi ' . (int)$pn['sesi'] : '') : '<span class="text-danger">belum ditempatkan</span>' ?></div>
  </div>
</div></div>
<h2 class="h6 mb-2"><?= e($ua['nama']) ?> &middot; Jadwal Ujian Anda</h2>
<?php
$adaHariIni = false;
foreach ($jadwalSaya as $j):
    $st = jadwal_status($j);
    $isToday = $j['tanggal'] === $hariIni;
    $adaHariIni = $adaHariIni || $isToday;
    [$mulai, $akhir] = jadwal_jendela($j);
?>
  <div class="card mb-2<?= $isToday && $st === 'berlangsung' ? ' border-primary border-2' : '' ?>"><div class="card-body">
    <div class="d-flex flex-wrap gap-2 align-items-start">
      <div class="me-auto">
        <div class="fw-semibold"><?= e($j['mapel']) ?></div>
        <div class="small text-muted"><?= e(tgl_indo($j['tanggal'], true)) ?> &middot; Sesi <?= (int)$j['sesi'] ?> &middot; <?= jam($j['jam_mulai']) ?>-<?= jam($j['jam_selesai']) ?></div>
      </div>
      <?php if ($st === 'selesai'): ?><span class="badge text-bg-secondary">Selesai</span>
      <?php elseif ($st === 'belum'): ?><span class="badge text-bg-light border">Dibuka <?= $isToday ? 'pukul ' . date('H:i', $mulai) : tgl_indo($j['tanggal']) ?></span>
      <?php else: ?><span class="badge text-bg-success">Berlangsung &middot; sisa <?= e(sisa_waktu($akhir - time())) ?></span><?php endif; ?>
    </div>
    <?php if ($st === 'berlangsung'): ?>
      <hr class="my-2">
      <?php if (!$j['soal_rilis']): ?>
        <div class="small text-muted"><i class="bi bi-hourglass-split"></i> Soal belum didistribusikan oleh panitia. Halaman ini diperbarui otomatis.</div>
      <?php elseif (!$pn): ?>
        <div class="small text-danger">Anda belum ditempatkan di ruang ujian. Hubungi pengawas atau panitia.</div>
      <?php elseif (!empty($akses[(int)$j['id']])): ?>
        <a href="<?= e($self(['a' => 'soal', 'id' => $j['id']])) ?>" class="btn btn-primary"><i class="bi bi-file-earmark-text"></i> Buka Soal</a>
      <?php else: ?>
        <form method="post" action="<?= e($self(['a' => 'token'])) ?>" class="row g-2 align-items-center" autocomplete="off"><?= csrf_field() ?>
          <input type="hidden" name="jadwal_id" value="<?= (int)$j['id'] ?>">
          <div class="col-12 small">Masukkan <b>token</b> yang diberikan pengawas ruang <b><?= e($pn['ruang_kode']) ?></b>:</div>
          <div class="col-8 col-sm-5 col-md-4"><input name="token" class="form-control token-input" maxlength="12" required autocapitalize="characters" spellcheck="false"></div>
          <div class="col-4 col-sm-auto"><button class="btn btn-primary w-100"><i class="bi bi-unlock"></i> Buka</button></div>
        </form>
      <?php endif; ?>
    <?php endif; ?>
  </div></div>
<?php endforeach; ?>
<?php if (!$jadwalSaya): ?><div class="alert alert-info">Belum ada jadwal ujian untuk Anda.</div><?php endif; ?>
<?php
require APP_ROOT . '/app/portal/footer.php';
