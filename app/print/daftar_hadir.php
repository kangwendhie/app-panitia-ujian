<?php
/** Daftar hadir peserta per jadwal & ruang. */
$pairs = pilih_jadwal_ruang($uid);
print_begin($docTitle);
echo '<div class="sheet">';
if (!$pairs) {
    print_empty('Tidak ada data. Pastikan jadwal sudah dibuat dan peserta sudah dibagi ke ruangan.');
}
foreach ($pairs as [$j, $r]) {
    $peserta = peserta_jadwal_ruang($j, (int)$r['id']);
    $pengawas = pengawas_tugas((int)$j['id'], (int)$r['id']);
    ?>
    <div class="page">
      <?= kop() ?>
      <?= judul('Daftar Hadir Peserta') ?>
      <?= info_jadwal($j, $r) ?>
      <table class="grid fixed">
        <colgroup><col style="width:9mm"><col style="width:31mm"><col><col style="width:19mm"><col style="width:21mm"><col style="width:21mm"><col style="width:15mm"></colgroup>
        <thead><tr><th>No</th><th>No. Peserta</th><th>Nama Peserta</th><th><?= e(L('kelas')) ?></th><th colspan="2">Tanda Tangan</th><th>Ket.</th></tr></thead>
        <tbody>
        <?php foreach ($peserta as $i => $p): $n = $i + 1; ?>
          <tr>
            <td class="c"><?= $n ?></td>
            <td class="c"><?= e($p['nomor_peserta']) ?></td>
            <td><?= e($p['nama']) ?></td>
            <td class="c small"><?= e($p['kelas']) ?></td>
            <?php if ($n % 2): ?><td class="sig ganjil"><span class="n"><?= $n ?>.</span></td><td></td>
            <?php else: ?><td></td><td class="sig ganjil"><span class="n"><?= $n ?>.</span></td><?php endif; ?>
            <td></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <div class="ttd-row">
      <table class="info" style="margin-top:4px;align-self:flex-start">
        <tr><td class="lbl">Jumlah peserta seharusnya</td><td class="sep">:</td><td><?= count($peserta) ?> orang</td></tr>
        <tr><td class="lbl">Jumlah peserta hadir</td><td class="sep">:</td><td>........ orang</td></tr>
        <tr><td class="lbl">Jumlah tidak hadir</td><td class="sep">:</td><td>........ orang</td></tr>
      </table>
        <div>
          <div class="ttd"><div><?= e(tempat_tanggal($j['tanggal'])) ?></div><div>Pengawas Ruang,</div></div>
          <?php $ps = $pengawas ?: [['nama' => '', 'nip' => '']]; foreach ($ps as $k => $pg): ?>
            <div class="ttd" style="margin-top:2mm"><div class="ttd-space" style="height:15mm"><?= count($ps) > 1 ? ($k + 1) . '.' : '' ?></div>
              <div class="ttd-nama"><?= e($pg['nama'] ?: '.................................') ?></div><div><?= e(L('nip')) ?>. <?= e($pg['nip'] ?: str_repeat('.', 30)) ?></div></div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
    <?php
}
echo '</div>';
