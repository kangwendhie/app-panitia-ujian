<?php
/** Label sampul (amplop) soal: 2 label per halaman. */
$pairs = pilih_jadwal_ruang($uid);
$logo = upload_url('logo', setting('logo'));
$jenis = (is_string($_GET['jenis'] ?? null) ? $_GET['jenis'] : 'soal');
$judulAmplop = match ($jenis) {
    'jawaban' => 'Lembar Jawaban',
    'keduanya' => 'Naskah Soal & Lembar Jawaban',
    default   => 'Naskah Soal',
};
print_begin($docTitle, false, '10mm');
echo '<div class="sheet">';
if (!$pairs) {
    print_empty('Tidak ada data. Pastikan jadwal sudah dibuat dan peserta sudah dibagi ke ruangan.');
}
foreach (array_chunk($pairs, 2) as $chunk) {
    echo '<div class="page">';
    foreach ($chunk as [$j, $r]) {
        $pengawas = pengawas_tugas((int)$j['id'], (int)$r['id']);
        ?>
        <div class="sampul">
          <div class="sh">
            <?= $logo ? '<img src="' . e($logo) . '" alt="">' : '' ?>
            <div class="t"><div style="font-size:15pt;font-weight:bold"><?= e(strtoupper($ua['nama'])) ?></div>
              <div style="font-size:12pt"><?= e(strtoupper(setting('nama_instansi'))) ?></div>
              <div style="font-size:11pt"><?= e(L('tahun')) ?> <?= e($ua['tahun_ajaran']) ?><?= $ua['semester'] ? ' &middot; Semester ' . e($ua['semester']) : '' ?></div></div>
          </div>
          <div class="big"><?= e($judulAmplop) ?></div>
          <table>
            <tr><td class="l"><?= e(L('mapel')) ?></td><td>:</td><td><b style="font-size:15pt"><?= e($j['mapel']) ?></b></td></tr>
            <?php if (trim((string)($j['pengampu'] ?? '')) !== ''): ?><tr><td class="l"><?= e(L('pengampu')) ?></td><td>:</td><td><b><?= e($j['pengampu']) ?></b></td></tr><?php endif; ?>
            <tr><td class="l"><?= e(L('kelas')) ?></td><td>:</td><td><?= e($j['kelas_label']) ?></td></tr>
            <tr><td class="l">Hari / Tanggal</td><td>:</td><td><?= e(tgl_indo($j['tanggal'], true)) ?></td></tr>
            <tr><td class="l">Sesi / Waktu</td><td>:</td><td>Sesi <?= (int)$j['sesi'] ?> / <?= jam($j['jam_mulai']) ?> - <?= jam($j['jam_selesai']) ?></td></tr>
            <tr><td class="l">Ruang</td><td>:</td><td><b style="font-size:15pt"><?= e($r['kode']) ?></b> - <?= e($r['nama']) ?></td></tr>
            <tr><td class="l">No. Peserta</td><td>:</td><td><?= e($r['no_awal']) ?> s.d. <?= e($r['no_akhir']) ?></td></tr>
            <tr><td class="l">Pengawas</td><td>:</td><td><?= e(implode(', ', array_column($pengawas, 'nama')) ?: '') ?></td></tr>
          </table>
          <div class="box">
            <div>Jumlah Peserta<b><?= (int)$r['jml'] ?></b></div>
            <div>Jumlah Naskah<b>&nbsp;</b></div>
            <div>Hadir<b>&nbsp;</b></div>
            <div>Tidak Hadir<b>&nbsp;</b></div>
          </div>
        </div>
        <?php
    }
    echo '</div>';
}
echo '</div>';
