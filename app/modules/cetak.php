<?php
/**
 * Menu cetak dokumen.
 */
$title = 'Cetak Dokumen';
$ua = require_ujian();
$uid = (int)$ua['id'];
$kelasList = list_kelas();
$ruangIsi = [];
foreach (rows('SELECT DISTINCT r.id, r.kode, r.nama FROM ruang r JOIN penempatan pn ON pn.ruang_id = r.id AND pn.ujian_id = ?', [$uid]) as $r) {
    $ruangIsi[$r['id']] = $r['kode'] . ' - ' . $r['nama'];
}
uasort($ruangIsi, 'strnatcasecmp');
$jadwal = jadwal_list($uid);
$jadwalOpt = [];
foreach ($jadwal as $j) {
    $jadwalOpt[$j['id']] = jadwal_text($j);
}
$tglOpt = [];
foreach (tanggal_ujian($uid) as $t) {
    $tglOpt[$t] = tgl_indo($t, true);
}

/** Kartu menu cetak dengan formulir parameter. */
$card = function (string $t, string $icon, string $judul, string $desc, string $fields, string $color = 'primary') {
    ?>
    <div class="col-md-6 col-xl-4">
      <div class="card h-100 print-card">
        <div class="card-body d-flex flex-column">
          <div class="d-flex gap-3 align-items-start mb-2">
            <div class="stat"><div class="ico bg-<?= $color ?>-subtle text-<?= $color ?>"><i class="bi bi-<?= $icon ?>"></i></div></div>
            <div><h6 class="mb-1"><?= e($judul) ?></h6><p class="small text-muted mb-0"><?= e($desc) ?></p></div>
          </div>
          <form method="get" action="index.php" target="_blank" class="mt-auto">
            <input type="hidden" name="p" value="print"><input type="hidden" name="t" value="<?= e($t) ?>">
            <?= $fields ?>
            <button class="btn btn-sm btn-<?= $color ?> w-100 mt-2"><i class="bi bi-printer"></i> Tampilkan &amp; Cetak</button>
          </form>
        </div>
      </div>
    </div>
    <?php
};
$sel = fn(string $name, array $opt, string $ph) => '<select name="' . $name . '" class="form-select form-select-sm mb-1">' . options($opt, null, $ph) . '</select>';
?>
<div class="page-head"><h1><i class="bi bi-printer"></i> Cetak Dokumen</h1></div>
<div class="alert alert-info small py-2">Dokumen dibuka di tab baru. Gunakan tombol <b>Cetak / Simpan PDF</b> pada halaman tersebut. Ukuran kertas (A4/F4) dapat diganti di bagian atas halaman cetak. Kop surat, logo &amp; penandatangan diatur di menu <b>Pengaturan</b>.</div>
<?php if (!$jadwal): ?><div class="alert alert-warning small py-2">Belum ada jadwal ujian &mdash; dokumen yang berbasis jadwal belum dapat dicetak.</div><?php endif; ?>
<?php if (!$ruangIsi): ?><div class="alert alert-warning small py-2">Belum ada pembagian ruangan &mdash; lakukan di menu <a href="<?= e(url('penempatan')) ?>">Pembagian Ruangan</a>.</div><?php endif; ?>
<div class="row g-3">
<?php
$card('kartu', 'person-vcard', 'Kartu Peserta Ujian', '8 kartu per halaman, lengkap dengan foto, ruang, nomor kursi dan akun ujian.',
    $sel('kelas', $kelasList, 'Semua ' . L('kelas')) . $sel('ruang', $ruangIsi, 'Semua ruang'));
$card('daftar_hadir', 'list-check', 'Daftar Hadir Peserta', 'Per jadwal & ruang, tanda tangan zig-zag, kolom pengawas.',
    $sel('jadwal', $jadwalOpt, 'Semua jadwal') . $sel('tgl', $tglOpt, 'Semua tanggal') . $sel('ruang', $ruangIsi, 'Semua ruang'), 'success');
$card('berita_acara', 'file-earmark-text', 'Berita Acara', 'Terisi otomatis bila sudah diisi di menu Berita Acara, atau kosong untuk diisi manual.',
    $sel('jadwal', $jadwalOpt, 'Semua jadwal') . $sel('tgl', $tglOpt, 'Semua tanggal') . $sel('ruang', $ruangIsi, 'Semua ruang'), 'danger');
$card('sampul', 'envelope-paper', 'Label Sampul Soal', '2 label per halaman untuk amplop naskah soal / lembar jawaban.',
    $sel('jadwal', $jadwalOpt, 'Semua jadwal') . $sel('tgl', $tglOpt, 'Semua tanggal') . $sel('ruang', $ruangIsi, 'Semua ruang')
    . '<select name="jenis" class="form-select form-select-sm">' . options(['soal' => 'Amplop Naskah Soal', 'jawaban' => 'Amplop Lembar Jawaban', 'keduanya' => 'Naskah Soal & Lembar Jawaban']) . '</select>', 'warning');
$card('hadir_pengawas', 'person-lines-fill', 'Daftar Hadir Pengawas', 'Satu halaman per tanggal ujian, sesuai penugasan pengawas.',
    $sel('tgl', $tglOpt, 'Semua tanggal'), 'info');
$card('label_ruang', 'signpost-2', 'Label Ruangan', 'Label pintu ruang (A4 mendatar): nomor ruang, ' . strtolower(L('kelas')) . ', rentang nomor peserta.',
    $sel('ruang', $ruangIsi, 'Semua ruang'), 'secondary');
$card('label_meja', 'tags', 'Label Meja Peserta', 'Nomor kursi, nomor peserta, nama, ' . strtolower(L('kelas')) . ', ruang. 12 label per halaman A4/F4, atau langsung di kertas label 103.',
    $sel('ruang', $ruangIsi, 'Semua ruang') . $sel('kelas', $kelasList, 'Semua ' . L('kelas'))
    . '<select name="format" class="form-select form-select-sm">' . options(['biasa' => '12 label per halaman (A4/F4)', '103' => 'Kertas label 103 (32 x 64 mm)']) . '</select>', 'dark');
$card('peserta_ruang', 'people', 'Daftar Peserta per Ruang', 'Daftar peserta untuk ditempel di pintu ruang, urut nomor kursi.',
    $sel('ruang', $ruangIsi, 'Semua ruang'), 'primary');
$card('jadwal', 'calendar-week', 'Jadwal Ujian', 'Jadwal lengkap kegiatan ujian aktif.', '', 'success');
$card('jadwal_pengawas', 'person-check', 'Jadwal Tugas Pengawas', 'Rekap tugas setiap pengawas (tanggal, waktu, ruang).', '', 'info');
$card('token', 'key', 'Slip Token Ujian', 'Token per ruang untuk diserahkan kepada pengawas (dibuat otomatis bila belum ada). Bersifat rahasia.',
    $sel('jadwal', $jadwalOpt, 'Semua jadwal pada tanggal') . $sel('tgl', $tglOpt, 'Hari ini'), 'danger');
$card('akun_pengawas', 'person-lock', 'Akun Portal Pengawas', 'Slip username & password pengawas untuk portal token ujian.', '', 'secondary');
?>
</div>
