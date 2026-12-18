<?php
/** Label meja peserta: 12 label per halaman. */
$ruangList = pilih_ruang($uid);
$kelas = (int)($_GET['kelas'] ?? 0);
$logo = upload_url('logo', setting('logo'));
$list = [];
foreach ($ruangList as $r) {
    foreach (peserta_ruang($uid, (int)$r['id']) as $p) {
        if ($kelas && (int)$p['kelas_id'] !== $kelas) {
            continue;
        }
        $list[] = $p + ['ruang_kode' => $r['kode'], 'ruang_nama' => $r['nama']];
    }
}
print_begin($docTitle, false, '8mm 10mm');
echo '<div class="sheet">';
if (!$list) {
    print_empty('Belum ada peserta yang ditempatkan di ruangan.');
}
foreach (array_chunk($list, 12) as $chunk) {
    echo '<div class="page mejas">';
    foreach ($chunk as $p) {
        ?>
        <div class="meja">
          <div class="mh"><?= $logo ? '<img src="' . e($logo) . '" alt="">' : '' ?><div class="t"><b><?= e(strtoupper($ua['nama'])) ?></b><br><?= e(setting('nama_instansi')) ?> &middot; <?= e($ua['tahun_ajaran']) ?></div></div>
          <div class="mb">
            <div class="kursi"><small>KURSI</small><b><?= e($p['no_kursi'] ?: '-') ?></b></div>
            <div style="flex:1;min-width:0">
              <div class="nomor"><?= e($p['nomor_peserta'] ?: '-') ?></div>
              <div class="nama"><?= e($p['nama']) ?></div>
              <div class="ket"><?= e(L('kelas')) ?>: <?= e($p['kelas']) ?> &nbsp;|&nbsp; Ruang: <b><?= e($p['ruang_kode']) ?></b><?= $p['pn_sesi'] ? ' &nbsp;|&nbsp; Sesi: ' . (int)$p['pn_sesi'] : '' ?></div>
            </div>
          </div>
        </div>
        <?php
    }
    echo '</div>';
}
echo '</div>';
