<?php
/** Label pintu ruangan (A4 landscape). */
$ruangList = pilih_ruang($uid);
$logo = upload_url('logo', setting('logo'));
print_begin($docTitle, true, '10mm');
echo '<div class="sheet">';
if (!$ruangList) {
    print_empty('Belum ada ruangan yang berisi peserta.');
}
foreach ($ruangList as $r) {
    $info = rows('SELECT pn.sesi, COUNT(*) n, MIN(p.nomor_peserta) a, MAX(p.nomor_peserta) b, GROUP_CONCAT(DISTINCT k.nama ORDER BY k.nama SEPARATOR \', \') kls
        FROM penempatan pn JOIN peserta p ON p.id = pn.peserta_id LEFT JOIN kelas k ON k.id = p.kelas_id
        WHERE pn.ujian_id = ? AND pn.ruang_id = ? GROUP BY pn.sesi ORDER BY pn.sesi', [$uid, $r['id']]);
    ?>
    <div class="page" style="height:180mm">
      <div class="lruang">
        <?= $logo ? '<img src="' . e($logo) . '" alt="">' : '' ?>
        <div class="ins"><?= e(setting('nama_instansi')) ?></div>
        <div class="uj"><?= e($ua['nama']) ?> &middot; <?= e(L('tahun')) ?> <?= e($ua['tahun_ajaran']) ?></div>
        <div class="rg">RUANG</div>
        <div class="no"><?= e($r['kode']) ?></div>
        <div class="nm"><?= e($r['nama']) ?></div>
        <table>
          <tr><?php if (count($info) > 1 || ($info[0]['sesi'] ?? null)): ?><th>Sesi</th><?php endif; ?><th><?= e(L('kelas')) ?></th><th>Nomor Peserta</th><th>Jumlah</th></tr>
          <?php foreach ($info as $x): ?>
            <tr><?php if (count($info) > 1 || $x['sesi']): ?><td><?= $x['sesi'] ? (int)$x['sesi'] : 'Semua' ?></td><?php endif; ?><td><?= e($x['kls']) ?></td><td><?= e($x['a']) ?> s.d. <?= e($x['b']) ?></td><td><?= (int)$x['n'] ?> orang</td></tr>
          <?php endforeach; ?>
        </table>
      </div>
    </div>
    <?php
}
echo '</div>';
