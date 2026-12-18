<?php
/** Kartu peserta ujian: 8 kartu per halaman. */
$kelas = (int)($_GET['kelas'] ?? 0);
$ruang = (int)($_GET['ruang'] ?? 0);
$pid = (int)($_GET['peserta'] ?? 0);
$where = ['1=1'];
$params = [$uid];
if ($kelas) { $where[] = 'p.kelas_id = ?'; $params[] = $kelas; }
if ($ruang) { $where[] = 'pn.ruang_id = ?'; $params[] = $ruang; }
if ($pid) { $where[] = 'p.id = ?'; $params[] = $pid; }
$order = $ruang ? 'r.kode, pn.sesi, pn.no_kursi' : 'k.tingkat + 0, k.nama, p.nomor_peserta, p.nama';
$list = rows('SELECT p.*, k.nama kelas, k.jurusan, r.kode ruang_kode, r.nama ruang_nama, pn.no_kursi, pn.sesi
    FROM peserta p LEFT JOIN kelas k ON k.id = p.kelas_id
    LEFT JOIN penempatan pn ON pn.peserta_id = p.id AND pn.ujian_id = ?
    LEFT JOIN ruang r ON r.id = pn.ruang_id
    WHERE ' . implode(' AND ', $where) . " ORDER BY $order", $params);

$logo = upload_url('logo', setting('logo'));
$showAkun = setting('kartu_akun', '1') === '1';
$ttdSiapa = setting('kartu_ttd', 'ketua');
$catatan = setting('kartu_catatan', 'Kartu ini wajib dibawa selama ujian berlangsung.');
print_begin($docTitle, false, '10mm 10mm 10mm 10mm');
echo '<div class="sheet">';
if (!$list) {
    print_empty('Tidak ada peserta untuk dicetak.');
}
foreach (array_chunk($list, 8) as $chunk) {
    echo '<div class="page cards">';
    foreach ($chunk as $p) {
        $foto = upload_url('foto', $p['foto']);
        ?>
        <div class="kartu">
          <div class="kh">
            <?= $logo ? '<img src="' . e($logo) . '" alt="">' : '' ?>
            <div class="t"><div class="t1">KARTU PESERTA UJIAN</div><div class="t2"><?= e(strtoupper($ua['nama'])) ?></div><div class="t2"><?= e(strtoupper(setting('nama_instansi'))) ?> &middot; <?= e(L('tahun')) ?> <?= e($ua['tahun_ajaran']) ?></div></div>
          </div>
          <div class="kb">
            <table>
              <tr><td>No. Peserta</td><td>:</td><td class="no"><?= e($p['nomor_peserta'] ?: '-') ?></td></tr>
              <tr><td>Nama</td><td>:</td><td><b><?= e($p['nama']) ?></b></td></tr>
              <tr><td><?= e(L('nis')) ?><?= $p['nisn'] ? ' / ' . e(L('nisn') === 'NISN' ? 'NISN' : 'NIK') : '' ?></td><td>:</td><td><?= e($p['nis']) ?><?= $p['nisn'] ? ' / ' . e($p['nisn']) : '' ?></td></tr>
              <tr><td><?= e(L('kelas')) ?></td><td>:</td><td><?= e($p['kelas']) ?><?= $p['jurusan'] && is_pt() ? ' (' . e($p['jurusan']) . ')' : '' ?></td></tr>
              <tr><td>Ruang</td><td>:</td><td><?= $p['ruang_kode'] ? '<b>' . e($p['ruang_kode']) . '</b>' . ($p['no_kursi'] ? ' &nbsp;Kursi <b>' . (int)$p['no_kursi'] . '</b>' : '') . ($p['sesi'] ? ' &nbsp;Sesi <b>' . (int)$p['sesi'] . '</b>' : '') : '-' ?></td></tr>
              <?php if ($showAkun && $p['username']): ?><tr><td>Username</td><td>:</td><td><span class="akun"><?= e($p['username']) ?></span></td></tr><tr><td>Password</td><td>:</td><td><span class="akun"><?= e($p['password_ujian']) ?></span></td></tr><?php endif; ?>
            </table>
            <div class="foto"><?= $foto ? '<img src="' . e($foto) . '" alt="">' : 'Foto<br>3 x 4' ?></div>
          </div>
          <div class="kf">
            <div style="max-width:42mm"><i><?= e($catatan) ?></i></div>
            <div class="ttdk">
              <div><?= e(tempat_tanggal()) ?></div>
              <div><?= e($ttdSiapa === 'pimpinan' ? L('pimpinan') : 'Ketua Panitia') ?>,</div>
              <div class="sp"><?php $ti = $ttdSiapa === 'ketua' ? upload_url('logo', setting('ttd_ketua')) : null; echo $ti ? '<img src="' . e($ti) . '" alt="">' : ''; ?></div>
              <div><b><u><?= e(($ttdSiapa === 'pimpinan' ? setting('nama_pimpinan') : setting('nama_ketua')) ?: '...........................') ?></u></b></div>
              <?php $nip = $ttdSiapa === 'pimpinan' ? setting('nip_pimpinan') : setting('nip_ketua'); if ($nip): ?><div><?= e(L('nip')) ?>. <?= e($nip) ?></div><?php endif; ?>
            </div>
          </div>
        </div>
        <?php
    }
    echo '</div>';
}
echo '</div>';
