<?php
/** Daftar hadir pengawas per tanggal. */
$tgl = (is_string($_GET['tgl'] ?? null) ? $_GET['tgl'] : '');
$tanggal = $tgl !== '' ? [$tgl] : tanggal_ujian($uid);
print_begin($docTitle);
echo '<div class="sheet">';
$ada = false;
foreach ($tanggal as $t) {
    $jadwal = jadwal_list($uid, $t);
    if (!$jadwal) {
        continue;
    }
    $ada = true;
    $rowsP = [];
    foreach ($jadwal as $j) {
        foreach (ruang_jadwal($j) as $r) {
            $pg = pengawas_tugas((int)$j['id'], (int)$r['id']);
            foreach ($pg ?: [['nama' => '', 'nip' => '']] as $p) {
                $rowsP[] = [$j, $r, $p];
            }
        }
    }
    ?>
    <div class="page">
      <?= kop() ?>
      <?= judul('Daftar Hadir Pengawas') ?>
      <table class="info"><tr><td class="lbl">Hari / Tanggal</td><td class="sep">:</td><td><b><?= e(tgl_indo($t, true)) ?></b></td></tr></table>
      <table class="grid">
        <thead><tr><th style="width:9mm">No</th><th>Nama Pengawas</th><th style="width:16mm">Ruang</th><th style="width:42mm"><?= e(L('mapel')) ?></th><th style="width:24mm">Sesi / Waktu</th><th colspan="2" style="width:44mm">Tanda Tangan</th></tr></thead>
        <tbody>
        <?php foreach ($rowsP as $i => [$j, $r, $p]): $n = $i + 1; ?>
          <tr style="height:10mm">
            <td class="c"><?= $n ?></td>
            <td><?= e($p['nama']) ?><?= $p['nip'] ? '<div class="xs">' . e(L('nip')) . '. ' . e($p['nip']) . '</div>' : '' ?></td>
            <td class="c b"><?= e($r['kode']) ?></td>
            <td class="small"><?= e($j['mapel']) ?></td>
            <td class="c small"><?= (int)$j['sesi'] ?> / <?= jam($j['jam_mulai']) ?>-<?= jam($j['jam_selesai']) ?></td>
            <?php if ($n % 2): ?><td class="sig ganjil" style="width:22mm"><span class="n"><?= $n ?>.</span></td><td style="width:22mm"></td>
            <?php else: ?><td style="width:22mm"></td><td class="sig ganjil" style="width:22mm"><span class="n"><?= $n ?>.</span></td><?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <div class="ttd-row"><div></div><?= ttd('ketua', $t) ?></div>
    </div>
    <?php
}
if (!$ada) {
    print_empty('Belum ada jadwal ujian.');
}
echo '</div>';
