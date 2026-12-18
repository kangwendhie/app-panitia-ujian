<?php
/** Jadwal ujian. */
$list = jadwal_list($uid);
print_begin($docTitle);
echo '<div class="sheet"><div class="page">';
echo kop() . judul('Jadwal Ujian');
if (!$list) {
    print_empty('Belum ada jadwal.');
} else {
    ?>
    <table class="grid">
      <thead><tr><th style="width:9mm">No</th><th style="width:38mm">Hari / Tanggal</th><th style="width:12mm">Sesi</th><th style="width:26mm">Waktu</th><th><?= e(L('mapel')) ?></th><th style="width:45mm"><?= e(L('kelas')) ?></th></tr></thead>
      <tbody>
      <?php $prev = null; foreach ($list as $i => $j): ?>
        <tr>
          <td class="c"><?= $i + 1 ?></td>
          <td><?= $prev !== $j['tanggal'] ? e(tgl_indo($j['tanggal'], true)) : '' ?></td>
          <td class="c"><?= (int)$j['sesi'] ?></td>
          <td class="c"><?= jam($j['jam_mulai']) ?> - <?= jam($j['jam_selesai']) ?></td>
          <td><?= e($j['mapel']) ?></td>
          <td class="small"><?= e($j['kelas_label']) ?></td>
        </tr>
      <?php $prev = $j['tanggal']; endforeach; ?>
      </tbody>
    </table>
    <div class="ttd-row">
      <div><?= setting('nama_pimpinan') ? ttd('pimpinan', null, false) : '' ?></div>
      <?= ttd('ketua') ?>
    </div>
    <?php
}
echo '</div></div>';
