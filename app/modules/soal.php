<?php
/**
 * Unggah soal per jadwal ujian (mata pelajaran / mata kuliah).
 */
$title = 'Unggah Soal';
$ua = require_ujian();
$uid = (int)$ua['id'];
$jenisList = soal_jenis();
$batas = soal_batas_ukuran();

/** Ambil jadwal milik kegiatan aktif atau kembali ke daftar. */
$ambilJadwal = function (int $id) use ($uid): array {
    $j = $id ? jadwal_get($id) : null;
    if (!$j || (int)$j['ujian_id'] !== $uid) {
        flash('warning', 'Jadwal tidak ditemukan pada kegiatan ujian aktif.');
        redirect(url('soal'));
    }
    return $j;
};

/* ------------------------------------------------------------ aksi POST */
if (is_post()) {
    if ($action === 'upload') {
        $j = $ambilJadwal(input_int('jadwal_id'));
        $back = url('soal', ['a' => 'kelola', 'id' => $j['id']]);
        if ($j['soal_kunci']) {
            flash('danger', 'Soal jadwal ini sudah dikunci. Buka kunci terlebih dahulu (Admin) untuk mengubah berkas.');
            redirect($back);
        }
        $jenis = isset($jenisList[(string)input('jenis')]) ? (string)input('jenis') : 'naskah';
        $ket = nn(mb_substr((string)input('keterangan'), 0, 250));
        $files = $_FILES['files'] ?? null;
        $ok = 0;
        $err = [];
        if ($files && is_array($files['name'])) {
            foreach ($files['name'] as $i => $_) {
                $one = ['name' => $files['name'][$i], 'type' => $files['type'][$i], 'tmp_name' => $files['tmp_name'][$i], 'error' => $files['error'][$i], 'size' => $files['size'][$i]];
                if ($one['error'] === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                try {
                    [$file, $asli, $size] = soal_simpan($one);
                    db_insert('soal', [
                        'jadwal_id'   => (int)$j['id'],
                        'jenis'       => $jenis,
                        'nama_asli'   => $asli,
                        'file'        => $file,
                        'ukuran'      => $size,
                        'keterangan'  => $ket,
                        'uploaded_by' => (int)$user['id'],
                    ]);
                    $ok++;
                } catch (RuntimeException $ex) {
                    $err[] = $ex->getMessage();
                }
            }
        }
        if (!$ok && !$err) {
            $err[] = 'Pilih minimal satu berkas.';
        }
        if ($ok) {
            flash('success', "<b>$ok</b> berkas " . e($jenisList[$jenis]) . ' berhasil diunggah.');
        }
        if ($err) {
            flash('danger', e(implode(' ', $err)));
        }
        redirect($back);
    }
    if ($action === 'hapus') {
        $s = row('SELECT s.*, j.soal_kunci, j.ujian_id FROM soal s JOIN jadwal j ON j.id = s.jadwal_id WHERE s.id = ?', [input_int('id')]);
        if ($s && (int)$s['ujian_id'] === $uid) {
            if ($s['soal_kunci']) {
                flash('danger', 'Soal jadwal ini sudah dikunci dan tidak dapat dihapus.');
            } else {
                q('DELETE FROM soal WHERE id = ?', [$s['id']]);
                soal_hapus_file($s['file']);
                flash('success', 'Berkas "' . e($s['nama_asli']) . '" dihapus.');
            }
            redirect(url('soal', ['a' => 'kelola', 'id' => $s['jadwal_id']]));
        }
        redirect(url('soal'));
    }
    if ($action === 'kunci') {
        $j = $ambilJadwal(input_int('jadwal_id'));
        $kunci = input_int('kunci') ? 1 : 0;
        if (!$kunci && !is_admin()) {
            flash('danger', 'Hanya Admin yang dapat membuka kunci soal.');
        } elseif ($kunci && !val("SELECT COUNT(*) FROM soal WHERE jadwal_id = ? AND jenis = 'naskah'", [$j['id']])) {
            flash('warning', 'Unggah naskah soal terlebih dahulu sebelum mengunci.');
        } else {
            // Membuka kunci otomatis menarik distribusi ke peserta.
            db_update('jadwal', $kunci ? ['soal_kunci' => 1] : ['soal_kunci' => 0, 'soal_rilis' => 0], 'id = ?', [$j['id']]);
            flash('success', $kunci ? 'Soal dikunci (final). Berkas tidak dapat diubah atau dihapus.' : 'Kunci soal dibuka. Distribusi ke peserta (bila ada) ikut ditarik.');
        }
        redirect(url('soal', ['a' => 'kelola', 'id' => $j['id']]));
    }
    if ($action === 'rilis') {
        $j = $ambilJadwal(input_int('jadwal_id'));
        $rilis = input_int('rilis') ? 1 : 0;
        if ($rilis && !$j['soal_kunci']) {
            flash('warning', 'Kunci soal sebagai final terlebih dahulu sebelum didistribusikan.');
        } else {
            db_update('jadwal', ['soal_rilis' => $rilis], 'id = ?', [$j['id']]);
            flash('success', $rilis
                ? 'Naskah soal didistribusikan. Peserta dapat membukanya di portal peserta saat ujian berlangsung dengan token dari pengawas ruang.'
                : 'Distribusi ditarik. Peserta tidak dapat lagi membuka naskah soal ini.');
        }
        redirect(input('back') === 'index' ? url('soal', ['tgl' => $j['tanggal']]) : url('soal', ['a' => 'kelola', 'id' => $j['id']]));
    }
}

/* ------------------------------------------------------------ unduh / lihat */
if ($action === 'unduh') {
    $s = row('SELECT s.*, j.ujian_id FROM soal s JOIN jadwal j ON j.id = s.jadwal_id WHERE s.id = ?', [input_int('id')]);
    $path = $s ? soal_path($s['file']) : null;
    if (!$s || (int)$s['ujian_id'] !== $uid || !$path) {
        flash('danger', 'Berkas tidak ditemukan.');
        redirect(url('soal'));
    }
    $j = jadwal_get((int)$s['jadwal_id']);
    soal_kirim($path, input('lihat') ? $s['nama_asli'] : soal_nama_unduh($s, $j), (bool)input('lihat'));
}

if ($action === 'zip') {
    if (!class_exists('ZipArchive')) {
        flash('danger', 'Ekstensi PHP zip belum aktif, unduh berkas satu per satu atau aktifkan ekstensi zip di aaPanel.');
        redirect(url('soal'));
    }
    $tgl = (string)input('tgl', '');
    $jenis = (string)input('jenis', '');
    $sql = 'SELECT s.* FROM soal s JOIN jadwal j ON j.id = s.jadwal_id WHERE j.ujian_id = ?';
    $p = [$uid];
    if ($tgl !== '') {
        $sql .= ' AND j.tanggal = ?';
        $p[] = $tgl;
    }
    if (isset($jenisList[$jenis])) {
        $sql .= ' AND s.jenis = ?';
        $p[] = $jenis;
    }
    $list = rows($sql . ' ORDER BY j.tanggal, j.sesi, s.id', $p);
    if (!$list) {
        flash('warning', 'Tidak ada berkas soal untuk diunduh.');
        redirect(url('soal', ['tgl' => $tgl]));
    }
    $tmp = tempnam(APP_ROOT . '/storage', 'zip');
    $zip = new ZipArchive();
    $zip->open($tmp, ZipArchive::OVERWRITE);
    $jc = [];
    $pakai = [];
    foreach ($list as $s) {
        $path = soal_path($s['file']);
        if (!$path) {
            continue;
        }
        $j = $jc[$s['jadwal_id']] ??= jadwal_get((int)$s['jadwal_id']);
        $folder = $j['tanggal'] . ' Sesi ' . $j['sesi'] . '/' . preg_replace('/[^\pL\pN ,._()-]+/u', '_', $j['mapel'] . ' - ' . $j['kelas_label']);
        $name = $folder . '/' . preg_replace('/[\/\\\\]+/', '_', ($jenisList[$s['jenis']] ?? $s['jenis']) . ' - ' . $s['nama_asli']);
        // hindari nama ganda
        $base = $name;
        for ($k = 2; isset($pakai[$name]); $k++) {
            $name = preg_replace('/(\.[^.\/]+)?$/', " ($k)$1", $base, 1);
        }
        $pakai[$name] = true;
        $zip->addFile($path, $name);
    }
    $zip->close();
    $fn = 'Soal_' . preg_replace('/[^A-Za-z0-9]+/', '_', $ua['singkatan'] ?: $ua['nama']) . ($tgl ? '_' . $tgl : '') . '.zip';
    register_shutdown_function(fn() => @unlink($tmp));
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/zip');
    header('Cache-Control: private, no-store');
    header('Content-Disposition: attachment; filename="' . $fn . '"');
    header('Content-Length: ' . filesize($tmp));
    readfile($tmp);
    exit;
}

/* ------------------------------------------------------------ kelola satu jadwal */
if ($action === 'kelola') {
    $j = $ambilJadwal(input_int('id'));
    $berkas = rows('SELECT s.*, u.nama pengunggah FROM soal s LEFT JOIN users u ON u.id = s.uploaded_by WHERE s.jadwal_id = ? ORDER BY FIELD(s.jenis, ' . in_ph(array_keys($jenisList)) . '), s.created_at', array_merge([$j['id']], array_keys($jenisList)));
    $kunci = (bool)$j['soal_kunci'];
    $title = 'Soal ' . $j['mapel'];
    ?>
    <div class="page-head"><h1><i class="bi bi-file-earmark-arrow-up"></i> Soal: <?= e($j['mapel']) ?></h1>
      <a href="<?= e(url('soal', ['tgl' => $j['tanggal']])) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Kembali</a></div>
    <div class="card mb-3"><div class="card-body small d-flex flex-wrap gap-4 align-items-center">
      <div><span class="text-muted"><?= e(L('mapel')) ?></span><br><b><?= e(($j['mapel_kode'] ? $j['mapel_kode'] . ' - ' : '') . $j['mapel']) ?></b></div>
      <div><span class="text-muted"><?= e(L('kelas')) ?></span><br><?= e($j['kelas_label']) ?></div>
      <div><span class="text-muted">Waktu</span><br><?= e(tgl_indo($j['tanggal'], true)) ?>, Sesi <?= (int)$j['sesi'] ?> (<?= jam($j['jam_mulai']) ?>-<?= jam($j['jam_selesai']) ?>)</div>
      <div class="ms-auto">
        <?php if ($kunci): ?>
          <span class="badge text-bg-success fs-6"><i class="bi bi-lock-fill"></i> Terkunci (final)</span>
          <?php if (is_admin()): ?>
            <form method="post" action="<?= e(url('soal', ['a' => 'kunci'])) ?>" class="d-inline" data-confirm="Buka kunci soal ini?"><?= csrf_field() ?><input type="hidden" name="jadwal_id" value="<?= (int)$j['id'] ?>"><input type="hidden" name="kunci" value="0"><button class="btn btn-sm btn-outline-secondary"><i class="bi bi-unlock"></i> Buka kunci</button></form>
          <?php endif; ?>
        <?php else: ?>
          <form method="post" action="<?= e(url('soal', ['a' => 'kunci'])) ?>" class="d-inline" data-confirm="Kunci soal sebagai versi final? Setelah dikunci, berkas tidak dapat diubah atau dihapus kecuali dibuka oleh Admin."><?= csrf_field() ?><input type="hidden" name="jadwal_id" value="<?= (int)$j['id'] ?>"><input type="hidden" name="kunci" value="1"><button class="btn btn-sm btn-success"><i class="bi bi-lock"></i> Kunci sebagai final</button></form>
        <?php endif; ?>
      </div>
    </div></div>
    <?php $nNaskah = count(array_filter($berkas, fn($b) => $b['jenis'] === 'naskah')); ?>
    <div class="card mb-3 border-<?= $j['soal_rilis'] ? 'success' : 'secondary-subtle' ?>"><div class="card-body d-flex flex-wrap gap-3 align-items-center">
      <div class="me-auto">
        <div class="fw-semibold"><i class="bi bi-send"></i> Distribusi ke peserta (ujian berbasis token)
          <?= $j['soal_rilis'] ? '<span class="badge text-bg-success ms-1">Didistribusikan</span>' : '<span class="badge text-bg-secondary ms-1">Belum didistribusikan</span>' ?></div>
        <div class="small text-muted">Hanya berkas berjenis <b>Naskah Soal</b> (<?= $nNaskah ?> berkas) yang dapat dibuka peserta di portal peserta, dan hanya selama ujian berlangsung setelah memasukkan token dari pengawas ruang. Kunci jawaban, kisi-kisi, dan berkas lain tidak pernah dikirim ke peserta.</div>
      </div>
      <?php if ($j['soal_rilis']): ?>
        <a href="<?= e(url('pantau', ['tgl' => $j['tanggal']])) ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-display"></i> Pantau</a>
        <form method="post" action="<?= e(url('soal', ['a' => 'rilis'])) ?>" class="d-inline" data-confirm="Tarik distribusi? Peserta tidak dapat lagi membuka naskah soal ini."><?= csrf_field() ?><input type="hidden" name="jadwal_id" value="<?= (int)$j['id'] ?>"><input type="hidden" name="rilis" value="0"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-x-circle"></i> Tarik distribusi</button></form>
      <?php elseif ($kunci): ?>
        <form method="post" action="<?= e(url('soal', ['a' => 'rilis'])) ?>" class="d-inline" data-confirm="Distribusikan naskah soal ke peserta? Peserta baru dapat membukanya saat ujian berlangsung dengan token dari pengawas."><?= csrf_field() ?><input type="hidden" name="jadwal_id" value="<?= (int)$j['id'] ?>"><input type="hidden" name="rilis" value="1"><button class="btn btn-sm btn-primary"><i class="bi bi-send"></i> Distribusikan ke peserta</button></form>
      <?php else: ?>
        <span class="small text-muted"><i class="bi bi-info-circle"></i> Kunci soal sebagai final untuk dapat mendistribusikan.</span>
      <?php endif; ?>
    </div></div>
    <div class="row g-3">
      <div class="col-lg-<?= $kunci ? '12' : '8' ?>"><div class="card"><div class="card-body">
        <h6>Berkas</h6>
        <div class="table-responsive"><table class="table table-sm table-hover align-middle">
          <thead><tr><th>Jenis</th><th>Nama berkas</th><th>Ukuran</th><th>Diunggah</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($berkas as $s): $ext = strtolower(pathinfo($s['file'], PATHINFO_EXTENSION)); $ada = soal_path($s['file']) !== null; ?>
            <tr>
              <td><span class="badge text-bg-<?= $s['jenis'] === 'naskah' ? 'primary' : 'secondary' ?>"><?= e($jenisList[$s['jenis']] ?? $s['jenis']) ?></span></td>
              <td><i class="bi bi-filetype-<?= e(in_array($ext, ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'jpg', 'png'], true) ? $ext : 'raw') ?>"></i> <?= e($s['nama_asli']) ?>
                <?= $s['keterangan'] ? '<div class="small text-muted">' . e($s['keterangan']) . '</div>' : '' ?>
                <?= $ada ? '' : '<div class="small text-danger">Berkas fisik tidak ditemukan di server.</div>' ?></td>
              <td class="small text-nowrap"><?= e(format_bytes((int)$s['ukuran'])) ?></td>
              <td class="small"><?= e(date('d/m/Y H:i', strtotime($s['created_at']))) ?><br><span class="text-muted"><?= e($s['pengunggah'] ?? '-') ?></span></td>
              <td class="text-end text-nowrap">
                <?php if ($ada && in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true)): ?><a class="btn btn-sm btn-outline-secondary" target="_blank" href="<?= e(url('soal', ['a' => 'unduh', 'id' => $s['id'], 'lihat' => 1])) ?>" title="Lihat"><i class="bi bi-eye"></i></a><?php endif; ?>
                <?php if ($ada): ?><a class="btn btn-sm btn-outline-primary" href="<?= e(url('soal', ['a' => 'unduh', 'id' => $s['id']])) ?>" title="Unduh"><i class="bi bi-download"></i></a><?php endif; ?>
                <?php if (!$kunci): ?>
                  <form method="post" action="<?= e(url('soal', ['a' => 'hapus'])) ?>" class="d-inline" data-confirm="Hapus berkas ini?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="btn btn-sm btn-outline-danger" title="Hapus"><i class="bi bi-trash"></i></button></form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$berkas): ?><tr><td colspan="5" class="text-center text-muted py-4">Belum ada berkas soal untuk jadwal ini.</td></tr><?php endif; ?>
          </tbody>
        </table></div>
      </div></div></div>
      <?php if (!$kunci): ?>
      <div class="col-lg-4"><div class="card"><div class="card-body">
        <h6><i class="bi bi-cloud-upload"></i> Unggah berkas</h6>
        <form method="post" enctype="multipart/form-data" action="<?= e(url('soal', ['a' => 'upload'])) ?>"><?= csrf_field() ?>
          <input type="hidden" name="jadwal_id" value="<?= (int)$j['id'] ?>">
          <input type="hidden" name="MAX_FILE_SIZE" value="<?= $batas ?>">
          <label class="form-label small">Jenis berkas</label>
          <select name="jenis" class="form-select form-select-sm mb-2"><?= options($jenisList, 'naskah') ?></select>
          <label class="form-label small">Berkas (bisa lebih dari satu)</label>
          <input type="file" name="files[]" class="form-control form-control-sm mb-1" multiple required accept="<?= e(implode(',', array_map(fn($x) => '.' . $x, array_keys(soal_ekstensi())))) ?>">
          <div class="form-text mb-2">PDF, Word, Excel, PowerPoint, ODT/ODS, RTF, TXT, ZIP/RAR, JPG/PNG. Maks. <?= e(format_bytes($batas)) ?> per berkas.</div>
          <label class="form-label small">Keterangan <span class="text-muted">(opsional)</span></label>
          <input name="keterangan" class="form-control form-control-sm mb-3" placeholder="mis. Paket A, versi revisi">
          <button class="btn btn-primary btn-sm w-100"><i class="bi bi-upload"></i> Unggah</button>
        </form>
      </div></div></div>
      <?php endif; ?>
    </div>
    <?php
    return;
}

/* ------------------------------------------------------------ daftar */
$tanggalList = tanggal_ujian($uid);
$fTgl = (string)input('tgl', '');
$fStatus = (string)input('status', '');
$jadwal = jadwal_list($uid, $fTgl !== '' ? $fTgl : null);
$hitung = [];
foreach (rows('SELECT s.jadwal_id, s.jenis, COUNT(*) n FROM soal s JOIN jadwal j ON j.id = s.jadwal_id WHERE j.ujian_id = ? GROUP BY s.jadwal_id, s.jenis', [$uid]) as $r) {
    $hitung[(int)$r['jadwal_id']][$r['jenis']] = (int)$r['n'];
}
$semua = jadwal_list($uid);
$total = count($semua);
$adaNaskah = count(array_filter($semua, fn($j) => !empty($hitung[(int)$j['id']]['naskah'])));
$terkunci = count(array_filter($semua, fn($j) => (int)$j['soal_kunci'] === 1));
$jadwal = array_values(array_filter($jadwal, function ($j) use ($fStatus, $hitung) {
    $n = !empty($hitung[(int)$j['id']]['naskah']);
    return match ($fStatus) {
        'belum'  => !$n,
        'sudah'  => $n,
        'kunci'  => (int)$j['soal_kunci'] === 1,
        'rilis'  => (int)$j['soal_rilis'] === 1,
        default  => true,
    };
}));
$byDate = [];
foreach ($jadwal as $j) {
    $byDate[$j['tanggal']][] = $j;
}
?>
<div class="page-head">
  <h1><i class="bi bi-file-earmark-arrow-up"></i> Unggah Soal</h1>
  <div class="dropdown">
    <button class="btn btn-outline-primary btn-sm dropdown-toggle" data-bs-toggle="dropdown"><i class="bi bi-file-zip"></i> Unduh ZIP</button>
    <ul class="dropdown-menu dropdown-menu-end">
      <li><a class="dropdown-item" href="<?= e(url('soal', ['a' => 'zip', 'tgl' => $fTgl, 'jenis' => 'naskah'])) ?>">Naskah soal <?= $fTgl ? 'tanggal ini' : 'semua tanggal' ?></a></li>
      <li><a class="dropdown-item" href="<?= e(url('soal', ['a' => 'zip', 'tgl' => $fTgl])) ?>">Semua berkas <?= $fTgl ? 'tanggal ini' : 'semua tanggal' ?></a></li>
    </ul>
  </div>
</div>
<div class="row g-3 mb-3">
  <div class="col-md-4"><div class="card"><div class="card-body stat"><div class="ico bg-primary-subtle text-primary"><i class="bi bi-calendar-week"></i></div><div><div class="num"><?= $total ?></div><small class="text-muted">Jadwal ujian</small></div></div></div></div>
  <div class="col-md-4"><div class="card"><div class="card-body stat"><div class="ico bg-success-subtle text-success"><i class="bi bi-file-earmark-check"></i></div><div><div class="num"><?= $adaNaskah ?> / <?= $total ?></div><small class="text-muted">Sudah ada naskah soal</small></div></div></div></div>
  <div class="col-md-4"><div class="card"><div class="card-body stat"><div class="ico bg-warning-subtle text-warning"><i class="bi bi-lock"></i></div><div><div class="num"><?= $terkunci ?> / <?= $total ?></div><small class="text-muted">Dikunci (final)</small></div></div></div></div>
</div>
<form class="row g-2 mb-3" method="get">
  <input type="hidden" name="p" value="soal">
  <div class="col-auto"><select name="tgl" class="form-select form-select-sm" onchange="this.form.submit()"><?= options(array_combine($tanggalList, array_map(fn($t) => tgl_indo($t, true), $tanggalList)) ?: [], $fTgl, 'Semua tanggal') ?></select></div>
  <div class="col-auto"><select name="status" class="form-select form-select-sm" onchange="this.form.submit()"><?= options(['belum' => 'Belum ada naskah soal', 'sudah' => 'Sudah ada naskah soal', 'kunci' => 'Sudah dikunci', 'rilis' => 'Sudah didistribusikan'], $fStatus, 'Semua status') ?></select></div>
</form>
<?php foreach ($byDate as $tgl => $items): ?>
  <div class="card mb-3">
    <div class="card-header bg-white fw-semibold"><i class="bi bi-calendar-event"></i> <?= e(tgl_indo($tgl, true)) ?></div>
    <div class="table-responsive"><table class="table table-sm table-hover mb-0 align-middle">
      <thead><tr><th style="width:120px">Sesi / Waktu</th><th><?= e(L('mapel')) ?></th><th><?= e(L('kelas')) ?></th><th>Berkas</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($items as $j): $h = $hitung[(int)$j['id']] ?? []; ?>
        <tr>
          <td class="small"><?= (int)$j['sesi'] ?> &middot; <?= jam($j['jam_mulai']) ?>-<?= jam($j['jam_selesai']) ?></td>
          <td><b><?= e($j['mapel']) ?></b></td>
          <td class="small"><?= e($j['kelas_label']) ?></td>
          <td class="small"><?php foreach ($h as $jn => $n): ?><span class="badge text-bg-<?= $jn === 'naskah' ? 'primary' : 'light border' ?> me-1"><?= e($jenisList[$jn] ?? $jn) ?>: <?= $n ?></span><?php endforeach; ?><?= $h ? '' : '<span class="text-muted">-</span>' ?></td>
          <td><?php if ($j['soal_rilis']): ?><span class="badge text-bg-primary"><i class="bi bi-send-check"></i> Didistribusikan</span>
            <?php elseif ($j['soal_kunci']): ?><span class="badge text-bg-success"><i class="bi bi-lock-fill"></i> Final</span>
            <?php elseif (!empty($h['naskah'])): ?><span class="badge text-bg-info">Terunggah</span>
            <?php else: ?><span class="badge text-bg-warning">Belum ada soal</span><?php endif; ?></td>
          <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= e(url('soal', ['a' => 'kelola', 'id' => $j['id']])) ?>"><i class="bi bi-<?= $j['soal_kunci'] ? 'folder2-open' : 'cloud-upload' ?>"></i> <?= $j['soal_kunci'] ? 'Lihat' : 'Kelola' ?></a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
<?php endforeach; ?>
<?php if (!$jadwal): ?><div class="card"><div class="card-body text-center text-muted py-5"><?= $total ? 'Tidak ada jadwal yang sesuai filter.' : 'Belum ada jadwal ujian. Soal diunggah per jadwal, buat jadwal terlebih dahulu di menu <a href="' . e(url('jadwal')) . '">Jadwal Ujian</a>.' ?></div></div><?php endif; ?>
