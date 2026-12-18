<?php
/** Daftar peserta per ruang (ditempel di pintu ruang). */
$ruangList = pilih_ruang($uid);
print_begin($docTitle);
echo '<div class="sheet">';
if (!$ruangList) {
    print_empty('Belum ada ruangan yang berisi peserta.');
}
foreach ($ruangList as $r) {
    $peserta = peserta_ruang($uid, (int)$r['id']);
    $adaSesi = (bool)array_filter(array_column($peserta, 'pn_sesi'));
    ?>
    <div class="page">
      <?= kop() ?>
      <?= judul('Daftar Peserta Ruang ' . $r['kode']) ?>
      <table class="info"><tr><td class="lbl">Ruang</td><td class="sep">:</td><td><b><?= e($r['kode'] . ' - ' . $r['nama']) ?></b><?= $r['lokasi'] ? ' (' . e($r['lokasi']) . ')' : '' ?></td></tr>
        <tr><td class="lbl">Jumlah Peserta</td><td class="sep">:</td><td><?= count($peserta) ?> orang</td></tr></table>
      <table class="grid">
        <thead><tr><th style="width:9mm">No</th><th style="width:15mm">Kursi</th><?php if ($adaSesi): ?><th style="width:13mm">Sesi</th><?php endif; ?><th style="width:36mm">No. Peserta</th><th>Nama Peserta</th><th style="width:10mm">L/P</th><th style="width:28mm"><?= e(L('kelas')) ?></th></tr></thead>
        <tbody>
        <?php foreach ($peserta as $i => $p): ?>
          <tr><td class="c"><?= $i + 1 ?></td><td class="c b"><?= e($p['no_kursi']) ?></td><?php if ($adaSesi): ?><td class="c"><?= e($p['pn_sesi'] ?: 'Semua') ?></td><?php endif; ?><td class="c"><?= e($p['nomor_peserta']) ?></td><td><?= e($p['nama']) ?></td><td class="c"><?= e($p['jk']) ?></td><td class="c"><?= e($p['kelas']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <div class="ttd-row"><div></div><?= ttd('ketua') ?></div>
    </div>
    <?php
}
echo '</div>';
