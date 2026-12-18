<?php
/** Jadwal tugas pengawas (rekap per pengawas). */
$rowsAll = rows('SELECT j.id jadwal_id, jp.ruang_id, jp.pengawas1_id, jp.pengawas2_id FROM jadwal_pengawas jp JOIN jadwal j ON j.id = jp.jadwal_id WHERE j.ujian_id = ?', [$uid]);
$jadwal = [];
foreach (jadwal_list($uid) as $j) {
    $jadwal[(int)$j['id']] = $j;
}
$ruang = [];
foreach (rows('SELECT * FROM ruang') as $r) {
    $ruang[(int)$r['id']] = $r;
}
$per = [];
foreach ($rowsAll as $x) {
    foreach ([$x['pengawas1_id'], $x['pengawas2_id']] as $pid) {
        if ($pid && isset($jadwal[(int)$x['jadwal_id']])) {
            $per[(int)$pid][] = [$jadwal[(int)$x['jadwal_id']], $ruang[(int)$x['ruang_id']] ?? ['kode' => '?']];
        }
    }
}
$pengawas = rows('SELECT * FROM pengawas ORDER BY nama');
print_begin($docTitle);
echo '<div class="sheet"><div class="page">' . kop() . judul('Jadwal Tugas Pengawas');
?>
<table class="grid small">
  <thead><tr><th style="width:9mm">No</th><th style="width:55mm">Nama Pengawas</th><th style="width:36mm">Hari / Tanggal</th><th style="width:24mm">Sesi / Waktu</th><th style="width:14mm">Ruang</th><th><?= e(L('mapel')) ?></th></tr></thead>
  <tbody>
  <?php $no = 0; foreach ($pengawas as $p): $ts = $per[(int)$p['id']] ?? [];
      usort($ts, fn($a, $b) => strcmp($a[0]['tanggal'] . $a[0]['jam_mulai'], $b[0]['tanggal'] . $b[0]['jam_mulai']));
      if (!$ts) continue; $no++;
      foreach ($ts as $i => [$j, $r]): ?>
    <tr>
      <?php if ($i === 0): ?><td class="c" rowspan="<?= count($ts) ?>"><?= $no ?></td><td rowspan="<?= count($ts) ?>"><b><?= e($p['nama']) ?></b><?= $p['nip'] ? '<div class="xs">' . e(L('nip')) . '. ' . e($p['nip']) . '</div>' : '' ?><div class="xs"><?= count($ts) ?> kali tugas</div></td><?php endif; ?>
      <td><?= e(tgl_indo($j['tanggal'], true)) ?></td>
      <td class="c"><?= (int)$j['sesi'] ?> / <?= jam($j['jam_mulai']) ?>-<?= jam($j['jam_selesai']) ?></td>
      <td class="c b"><?= e($r['kode']) ?></td>
      <td><?= e($j['mapel']) ?></td>
    </tr>
  <?php endforeach; endforeach; ?>
  <?php if (!$no): ?><tr><td colspan="6" class="c">Belum ada penugasan pengawas.</td></tr><?php endif; ?>
  </tbody>
</table>
<div class="ttd-row"><div></div><?= ttd('ketua') ?></div>
<?php
echo '</div></div>';
