<?php
/**
 * Backup & reset data (khusus Admin).
 */
$title = 'Data & Reset';
$tables = ['users', 'pengaturan', 'ujian', 'kelas', 'mapel', 'ruang', 'pengawas', 'peserta', 'jadwal', 'jadwal_kelas', 'penempatan', 'jadwal_pengawas', 'berita_acara', 'soal', 'token_ujian', 'akses_soal'];

if ($action === 'backup') {
    $fn = 'backup_panitia_ujian_' . date('Ymd_His') . '.sql';
    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fn . '"');
    $pdo = db();
    echo "-- Backup " . APP_NAME . ' ' . date('Y-m-d H:i:s') . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n";
    foreach ($tables as $t) {
        echo "DELETE FROM `$t`;\n";
        $st = $pdo->query("SELECT * FROM `$t`");
        while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
            $vals = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $r);
            echo "INSERT INTO `$t` (`" . implode('`,`', array_keys($r)) . '`) VALUES (' . implode(',', $vals) . ");\n";
        }
        echo "\n";
    }
    echo "SET FOREIGN_KEY_CHECKS=1;\n";
    exit;
}

if (is_post()) {
    if ($action === 'restore') {
        try {
            if (empty($_FILES['file']['tmp_name']) || !is_uploaded_file($_FILES['file']['tmp_name'])) {
                throw new RuntimeException('Pilih file backup (.sql).');
            }
            $sql = (string)file_get_contents($_FILES['file']['tmp_name']);
            if (!str_contains($sql, '-- Backup ' . APP_NAME)) {
                throw new RuntimeException('File bukan backup dari aplikasi ini.');
            }
            // jalankan per pernyataan (format backup: satu pernyataan per baris) dalam satu transaksi,
            // sehingga bila gagal di tengah jalan data lama tetap utuh
            $pdo = db();
            $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
            $pdo->beginTransaction();
            foreach (preg_split('/;\r?\n/', $sql) as $stmt) {
                $stmt = trim($stmt);
                if ($stmt === '' || str_starts_with($stmt, '--')) {
                    $stmt = trim(preg_replace('/^--.*$/m', '', $stmt));
                    if ($stmt === '') {
                        continue;
                    }
                }
                if (!preg_match('/^(INSERT INTO|DELETE FROM|SET )/i', $stmt)) {
                    throw new RuntimeException('Pernyataan tidak dikenal di file backup.');
                }
                $pdo->exec($stmt);
            }
            $pdo->commit();
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
            flash('success', 'Data berhasil dipulihkan dari backup. Silakan login ulang bila diperlukan.');
        } catch (Throwable $ex) {
            if (db()->inTransaction()) {
                db()->rollBack();
            }
            db()->exec('SET FOREIGN_KEY_CHECKS=1');
            flash('danger', 'Pemulihan gagal: ' . e(pesan_galat($ex)));
        }
        redirect(url('data'));
    }
    if ($action === 'reset') {
        if (input('konfirmasi') !== 'HAPUS') {
            flash('danger', 'Ketik HAPUS (huruf besar) untuk konfirmasi.');
            redirect(url('data'));
        }
        $what = input_arr('apa');
        $pdo = db();
        // pemeriksaan foreign key TETAP aktif: data turunan ikut terhapus (ON DELETE CASCADE)
        // atau dikosongkan (ON DELETE SET NULL), sehingga tidak ada data yatim.
        $pdo->beginTransaction();
        $done = [];
        $map = [
            'berita_acara' => ['berita_acara'],
            'soal'       => ['soal'],
            'akses'      => ['token_ujian', 'akses_soal', 'percobaan_login'],
            'pengawas_tugas' => ['jadwal_pengawas'],
            'penempatan' => ['penempatan'],
            'jadwal'     => ['jadwal', 'jadwal_kelas', 'jadwal_pengawas', 'berita_acara', 'soal', 'token_ujian', 'akses_soal'],
            'peserta'    => ['peserta', 'penempatan', 'akses_soal'],
            'master'     => ['kelas', 'mapel', 'ruang', 'pengawas'],
            'ujian'      => ['ujian', 'jadwal', 'jadwal_kelas', 'penempatan', 'jadwal_pengawas', 'berita_acara', 'soal', 'token_ujian', 'akses_soal'],
        ];
        foreach ($what as $w) {
            foreach ($map[$w] ?? [] as $t) {
                if (!in_array($t, $done, true)) {
                    $pdo->exec("DELETE FROM `$t`");
                    $done[] = $t;
                }
            }
            if ($w === 'peserta') {
                foreach (glob(APP_ROOT . '/uploads/foto/*.{jpg,png,webp,gif}', GLOB_BRACE) ?: [] as $f) {
                    @unlink($f);
                }
            }
        }
        $pdo->commit();
        soal_bersihkan();
        flash('success', $done ? 'Data dihapus: ' . e(implode(', ', $done)) . '.' : 'Tidak ada data yang dipilih.');
        redirect(url('data'));
    }
}

$count = [];
foreach ($tables as $t) {
    $count[$t] = (int)val("SELECT COUNT(*) FROM `$t`");
}
?>
<div class="page-head"><h1><i class="bi bi-database"></i> Data &amp; Reset</h1></div>
<div class="row g-3">
  <div class="col-lg-6">
    <div class="card mb-3"><div class="card-body">
      <h6><i class="bi bi-cloud-download"></i> Backup</h6>
      <p class="small text-muted">Unduh seluruh isi database dalam bentuk file .sql. Lakukan secara berkala, terutama sebelum reset data. Foto peserta &amp; logo (folder <code>uploads/</code>) serta berkas soal (folder <code>storage/soal/</code>) tidak ikut di file ini; cadangkan kedua folder tersebut lewat File Manager aaPanel.</p>
      <a href="<?= e(url('data', ['a' => 'backup'])) ?>" class="btn btn-primary btn-sm"><i class="bi bi-download"></i> Unduh Backup</a>
    </div></div>
    <div class="card mb-3"><div class="card-body">
      <h6><i class="bi bi-cloud-upload"></i> Pulihkan dari backup</h6>
      <form method="post" enctype="multipart/form-data" action="<?= e(url('data', ['a' => 'restore'])) ?>" data-confirm="Seluruh data saat ini akan diganti dengan isi backup. Lanjutkan?"><?= csrf_field() ?>
        <input type="file" name="file" class="form-control form-control-sm mb-2" accept=".sql" required>
        <button class="btn btn-warning btn-sm"><i class="bi bi-upload"></i> Pulihkan</button>
      </form>
    </div></div>
    <div class="card"><div class="card-body">
      <h6>Jumlah data</h6>
      <table class="table table-sm small mb-0"><?php foreach ($count as $t => $n): ?><tr><td><?= e($t) ?></td><td class="text-end"><?= $n ?></td></tr><?php endforeach; ?></table>
    </div></div>
  </div>
  <div class="col-lg-6">
    <div class="card border-danger"><div class="card-body">
      <h6 class="text-danger"><i class="bi bi-exclamation-octagon"></i> Reset / Hapus Data</h6>
      <p class="small">Data yang dihapus tidak dapat dikembalikan kecuali dari backup.</p>
      <form method="post" action="<?= e(url('data', ['a' => 'reset'])) ?>" data-confirm="Yakin menghapus data yang dipilih?"><?= csrf_field() ?>
        <?php foreach ([
            'berita_acara'   => 'Berita acara (semua kegiatan)',
            'soal'           => 'Berkas soal yang diunggah (semua kegiatan)',
            'akses'          => 'Token ujian & log peserta membuka soal (semua kegiatan)',
            'pengawas_tugas' => 'Penugasan pengawas (semua kegiatan)',
            'penempatan'     => 'Pembagian ruangan (semua kegiatan)',
            'jadwal'         => 'Jadwal ujian beserta berkas soal, tugas pengawas & berita acara',
            'peserta'        => 'Seluruh data peserta (termasuk foto & penempatan)',
            'master'         => 'Data master: ' . L('kelas') . ', ' . L('mapel') . ', ruangan, pengawas (jadwal, pembagian ruangan & tugas pengawas yang memakainya ikut terhapus)',
            'ujian'          => 'Seluruh kegiatan ujian beserta jadwal, penempatan & berita acara',
        ] as $k => $lbl): ?>
          <div class="form-check"><input class="form-check-input" type="checkbox" name="apa[]" value="<?= $k ?>" id="r<?= $k ?>"><label class="form-check-label small" for="r<?= $k ?>"><?= e($lbl) ?></label></div>
        <?php endforeach; ?>
        <div class="input-group input-group-sm mt-3" style="max-width:340px"><span class="input-group-text">Ketik HAPUS</span><input name="konfirmasi" class="form-control" autocomplete="off"><button class="btn btn-danger">Hapus</button></div>
      </form>
    </div></div>
  </div>
</div>
