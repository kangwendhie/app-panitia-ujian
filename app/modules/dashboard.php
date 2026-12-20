<?php
/**
 * Beranda.
 */
$title = 'Dashboard';
$ua = ujian_aktif();
$uid = (int)($ua['id'] ?? 0);
$s = [
    'peserta'  => (int)val('SELECT COUNT(*) FROM peserta'),
    'kelas'    => (int)val('SELECT COUNT(*) FROM kelas'),
    'ruang'    => (int)val('SELECT COUNT(*) FROM ruang'),
    'pengawas' => (int)val('SELECT COUNT(*) FROM pengawas'),
    'mapel'    => (int)val('SELECT COUNT(*) FROM mapel'),
    'jadwal'   => $uid ? (int)val('SELECT COUNT(*) FROM jadwal WHERE ujian_id = ?', [$uid]) : 0,
    'tempat'   => $uid ? (int)val('SELECT COUNT(*) FROM penempatan WHERE ujian_id = ?', [$uid]) : 0,
    'kapasitas' => (int)val('SELECT COALESCE(SUM(kapasitas), 0) FROM ruang'),
    'tanpa_no' => (int)val('SELECT COUNT(*) FROM peserta WHERE nomor_peserta IS NULL'),
    'soal'     => $uid ? (int)val("SELECT COUNT(DISTINCT s.jadwal_id) FROM soal s JOIN jadwal j ON j.id = s.jadwal_id WHERE j.ujian_id = ? AND s.jenis = 'naskah'", [$uid]) : 0,
];
$tugasKosong = 0;
$baIsi = 0;
$baTotal = 0;
$hariIni = [];
if ($uid) {
    foreach (jadwal_list($uid) as $j) {
        foreach (ruang_jadwal($j) as $r) {
            $baTotal++;
            $jp = row('SELECT pengawas1_id FROM jadwal_pengawas WHERE jadwal_id = ? AND ruang_id = ?', [$j['id'], $r['id']]);
            if (!$jp || !$jp['pengawas1_id']) {
                $tugasKosong++;
            }
        }
        if ($j['tanggal'] === date('Y-m-d')) {
            $hariIni[] = $j;
        }
    }
    $baIsi = (int)val('SELECT COUNT(*) FROM berita_acara ba JOIN jadwal j ON j.id = ba.jadwal_id WHERE j.ujian_id = ?', [$uid]);
}

// Langkah persiapan
$langkah = [
    ['Atur identitas ' . strtolower(L('instansi')) . ' & penandatangan', (bool)setting('nama_ketua'), url('pengaturan'), true],
    ['Buat kegiatan ujian', (bool)$ua, url('ujian'), true],
    ['Isi data ' . strtolower(L('kelas')) . ', ' . strtolower(L('mapel')) . ', ruangan & pengawas', $s['kelas'] && $s['mapel'] && $s['ruang'] && $s['pengawas'], url('kelas'), false],
    ['Impor / isi data peserta & buat nomor peserta', $s['peserta'] > 0 && !$s['tanpa_no'], url('peserta'), false],
    ['Susun jadwal ujian', $s['jadwal'] > 0, url('jadwal'), false],
    ['Unggah naskah soal setiap ' . strtolower(L('mapel')), $s['jadwal'] > 0 && $s['soal'] >= $s['jadwal'], url('soal'), false],
    ['Bagi peserta ke ruangan', $s['peserta'] > 0 && $s['tempat'] >= $s['peserta'], url('penempatan'), false],
    ['Tugaskan pengawas', $baTotal > 0 && !$tugasKosong, url('tugas_pengawas'), false],
    ['Cetak kartu, daftar hadir, label & dokumen lain', false, url('cetak'), false],
];
$stat = function (string $icon, string $color, $num, string $label, ?string $link = null) {
    echo '<div class="col-6 col-md-4 col-xl-3"><div class="card h-100"><div class="card-body stat">'
        . '<div class="ico bg-' . $color . '-subtle text-' . $color . '"><i class="bi bi-' . $icon . '"></i></div>'
        . '<div><div class="num">' . e($num) . '</div><small class="text-muted">' . ($link ? '<a class="text-reset" href="' . e($link) . '">' . e($label) . '</a>' : e($label)) . '</small></div></div></div></div>';
};
?>
<div class="page-head"><h1>Selamat datang, <?= e($user['nama']) ?></h1></div>
<?php if (!$ua): ?>
  <div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i> Belum ada kegiatan ujian yang aktif.
    <?= is_admin() ? '<a href="' . e(url('ujian', ['a' => 'form'])) . '" class="alert-link">Buat kegiatan ujian sekarang</a>.' : 'Hubungi Admin untuk membuat kegiatan ujian.' ?></div>
<?php endif; ?>
<div class="row g-3 mb-3">
  <?php
  $stat('people', 'primary', $s['peserta'], 'Peserta', url('peserta'));
  $stat('diagram-3', 'success', $s['kelas'], L('kelas'), url('kelas'));
  $stat('door-open', 'warning', $s['ruang'] . ' (' . $s['kapasitas'] . ' kursi)', 'Ruangan', url('ruang'));
  $stat('person-badge', 'info', $s['pengawas'], 'Pengawas', url('pengawas'));
  $stat('book', 'secondary', $s['mapel'], L('mapel'), url('mapel'));
  $stat('calendar-week', 'danger', $s['jadwal'], 'Jadwal ujian', url('jadwal'));
  $stat('file-earmark-arrow-up', 'warning', $s['soal'] . ' / ' . $s['jadwal'], 'Jadwal sudah ada soal', url('soal'));
  $stat('grid-3x3-gap', 'success', $s['tempat'] . ' / ' . $s['peserta'], 'Peserta mendapat ruang', url('penempatan'));
  $stat('file-earmark-check', 'primary', $baIsi . ' / ' . $baTotal, 'Berita acara terisi', url('berita_acara'));
  ?>
</div>
<div class="row g-3">
  <div class="col-lg-6">
    <div class="card h-100"><div class="card-body">
      <h6 class="mb-3"><i class="bi bi-list-ol"></i> Langkah persiapan ujian</h6>
      <ol class="list-group list-group-numbered list-group-flush">
        <?php foreach ($langkah as [$txt, $done, $link, $admin]): ?>
          <li class="list-group-item d-flex justify-content-between align-items-start px-0">
            <div class="ms-2 me-auto"><?php if (!$admin || is_admin()): ?><a href="<?= e($link) ?>" class="text-reset"><?= e($txt) ?></a><?php else: ?><?= e($txt) ?> <small class="text-muted">(Admin)</small><?php endif; ?></div>
            <?php if ($done): ?><i class="bi bi-check-circle-fill text-success"></i><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ol>
      <?php if ($s['tanpa_no']): ?><div class="alert alert-warning small py-2 mt-3 mb-0"><?= $s['tanpa_no'] ?> peserta belum memiliki nomor peserta.</div><?php endif; ?>
      <?php if ($tugasKosong): ?><div class="alert alert-warning small py-2 mt-2 mb-0"><?= $tugasKosong ?> ruang-jadwal belum memiliki pengawas.</div><?php endif; ?>
    </div></div>
  </div>
  <div class="col-lg-6">
    <div class="card h-100"><div class="card-body">
      <h6 class="mb-3"><i class="bi bi-calendar-day"></i> Jadwal hari ini (<?= e(tgl_indo(date('Y-m-d'), true)) ?>)</h6>
      <?php if ($hariIni): ?>
        <table class="table table-sm">
          <thead><tr><th>Sesi</th><th>Waktu</th><th><?= e(L('mapel')) ?></th><th><?= e(L('kelas')) ?></th></tr></thead>
          <?php foreach ($hariIni as $j): ?><tr><td><?= (int)$j['sesi'] ?></td><td><?= jam($j['jam_mulai']) ?>-<?= jam($j['jam_selesai']) ?></td><td><?= e($j['mapel']) ?></td><td class="small"><?= e($j['kelas_label']) ?></td></tr><?php endforeach; ?>
        </table>
        <a href="<?= e(url('berita_acara', ['tgl' => date('Y-m-d')])) ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-file-earmark-text"></i> Isi berita acara hari ini</a>
      <?php else: ?>
        <p class="text-muted small">Tidak ada jadwal ujian hari ini.</p>
      <?php endif; ?>
      <?php if ($ua): ?>
        <hr>
        <div class="small"><b><?= e($ua['nama']) ?></b><br><?= e(L('tahun')) ?> <?= e($ua['tahun_ajaran']) ?> <?= e($ua['semester']) ?>
          <?php if ($ua['tgl_mulai']): ?><br><?= e(tgl_indo($ua['tgl_mulai'])) ?> s.d. <?= e(tgl_indo($ua['tgl_selesai'])) ?><?php endif; ?></div>
      <?php endif; ?>
    </div></div>
  </div>
</div>
