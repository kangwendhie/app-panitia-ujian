<?php
/** Berita acara pelaksanaan ujian. */
$pairs = pilih_jadwal_ruang($uid);
print_begin($docTitle);
echo '<div class="sheet">';
if (!$pairs) {
    print_empty('Tidak ada data. Pastikan jadwal sudah dibuat dan peserta sudah dibagi ke ruangan.');
}
foreach ($pairs as [$j, $r]) {
    $ba = row('SELECT * FROM berita_acara WHERE jadwal_id = ? AND ruang_id = ?', [$j['id'], $r['id']]);
    $peserta = peserta_jadwal_ruang($j, (int)$r['id']);
    $pengawas = pengawas_tugas((int)$j['id'], (int)$r['id']);
    $absen = $ba ? (json_decode((string)$ba['tidak_hadir'], true) ?: []) : [];
    $absenList = [];
    foreach ($peserta as $p) {
        if (array_key_exists((string)$p['id'], $absen)) {
            $absenList[] = $p + ['ket' => $absen[(string)$p['id']]];
        }
    }
    $seharusnya = count($peserta);
    $hadir = $ba ? (int)$ba['jml_hadir'] : null;
    $tidak = $ba ? (int)$ba['jml_tidak_hadir'] : null;
    $isi = fn($v) => $v === null ? '..........' : (string)$v;
    $tgl = strtotime($j['tanggal']);
    ?>
    <div class="page" style="line-height:1.5">
      <?= kop() ?>
      <?= judul('Berita Acara Pelaksanaan Ujian') ?>
      <p style="text-align:justify">Pada hari ini <b><?= e(nama_hari($j['tanggal'])) ?></b> tanggal <b><?= e(ucwords(terbilang((int)date('j', $tgl)))) ?></b> bulan <b><?= e(nama_bulan((int)date('n', $tgl))) ?></b> tahun <b><?= e(ucwords(terbilang((int)date('Y', $tgl)))) ?></b>
        (<?= date('d-m-Y', $tgl) ?>), telah diselenggarakan <?= e($ua['nama']) ?> <?= e(L('mapel')) ?> <b><?= e($j['mapel']) ?></b>
        untuk <?= e(L('kelas')) ?> <?= e($j['kelas_label']) ?>, dari pukul <b><?= jam($j['jam_mulai']) ?></b> sampai dengan pukul <b><?= jam($j['jam_selesai']) ?></b>.</p>
      <table class="info">
        <tr><td style="width:6mm">1.</td><td class="lbl" style="width:60mm">Nama <?= e(L('instansi')) ?></td><td class="sep">:</td><td><?= e(setting('nama_instansi')) ?></td></tr>
        <tr><td>2.</td><td class="lbl">Ruang / Sesi</td><td class="sep">:</td><td><?= e($r['kode'] . ' - ' . $r['nama']) ?> / Sesi <?= (int)$j['sesi'] ?></td></tr>
        <tr><td>3.</td><td class="lbl">Jumlah peserta seharusnya</td><td class="sep">:</td><td><?= $seharusnya ?> orang</td></tr>
        <tr><td>4.</td><td class="lbl">Jumlah peserta hadir</td><td class="sep">:</td><td><?= $isi($hadir) ?> orang</td></tr>
        <tr><td>5.</td><td class="lbl">Jumlah peserta tidak hadir</td><td class="sep">:</td><td><?= $isi($tidak) ?> orang</td></tr>
        <tr><td>6.</td><td class="lbl" colspan="3">Nomor peserta yang tidak hadir:</td></tr>
      </table>
      <?php if ($absenList): ?>
        <table class="grid small" style="margin:0 0 8px 6mm;width:calc(100% - 6mm)">
          <thead><tr><th style="width:9mm">No</th><th style="width:38mm">No. Peserta</th><th>Nama</th><th style="width:40mm">Keterangan</th></tr></thead>
          <?php foreach ($absenList as $i => $p): ?><tr><td class="c"><?= $i + 1 ?></td><td class="c"><?= e($p['nomor_peserta']) ?></td><td><?= e($p['nama']) ?></td><td><?= e($p['ket']) ?></td></tr><?php endforeach; ?>
        </table>
      <?php elseif ($ba): ?>
        <p style="margin:0 0 8px 6mm">- Nihil -</p>
      <?php else: ?>
        <div style="margin:0 0 8px 6mm"><?= str_repeat('<div style="border-bottom:1px dotted #000;height:7mm"></div>', 3) ?></div>
      <?php endif; ?>
      <table class="info"><tr><td style="width:6mm">7.</td><td colspan="3">Catatan selama pelaksanaan ujian:</td></tr></table>
      <div style="border:1px solid #000;min-height:32mm;padding:2mm 3mm;margin-left:6mm;white-space:pre-line"><?= $ba && $ba['catatan'] ? e($ba['catatan']) : '' ?></div>
      <p>Demikian berita acara ini dibuat dengan sesungguhnya.</p>
      <table style="width:100%;margin-top:4mm;border-collapse:collapse">
        <tr>
          <td style="width:50%"></td>
          <td style="text-align:left"><?= e(tempat_tanggal($j['tanggal'])) ?></td>
        </tr>
        <tr>
          <td style="vertical-align:top">
            <div>Mengetahui,</div><div>Ketua Panitia,</div>
            <div class="ttd-space"></div>
            <div class="ttd-nama"><?= e(setting('nama_ketua') ?: '.................................') ?></div>
            <div><?= e(L('nip')) ?>. <?= e(setting('nip_ketua') ?: str_repeat('.', 30)) ?></div>
          </td>
          <td style="vertical-align:top">
            <div>&nbsp;</div><div>Pengawas Ruang,</div>
            <?php $ps = $pengawas ?: [['nama' => '', 'nip' => '']]; foreach ($ps as $k => $pg): ?>
              <div class="ttd-space" style="height:<?= count($ps) > 1 ? '13mm' : '20mm' ?>"><?= count($ps) > 1 ? ($k + 1) . '.' : '' ?></div>
              <div class="ttd-nama"><?= e($pg['nama'] ?: '.................................') ?></div>
              <div><?= e(L('nip')) ?>. <?= e($pg['nip'] ?: str_repeat('.', 30)) ?></div>
            <?php endforeach; ?>
          </td>
        </tr>
      </table>
    </div>
    <?php
}
echo '</div>';
