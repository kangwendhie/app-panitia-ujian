<?php
/** Slip token ujian per ruang (untuk diserahkan kepada pengawas). */
$tgl = (is_string($_GET['tgl'] ?? null) ? $_GET['tgl'] : '');
$jid = (int)($_GET['jadwal'] ?? 0);
$jadwal = $jid ? array_filter([jadwal_get($jid)], fn($j) => $j && (int)$j['ujian_id'] === $uid) : jadwal_list($uid, $tgl !== '' ? $tgl : date('Y-m-d'));
$oleh = 'Panitia: ' . (current_user()['nama'] ?? '');
print_begin($docTitle, false, '12mm 12mm 12mm 15mm', '
.slips { display: grid; grid-template-columns: 1fr 1fr; gap: 4mm; }
.slip { border: 1.5px dashed #000; padding: 3mm 4mm; font-family: Arial, Helvetica, sans-serif; font-size: 9pt; page-break-inside: avoid; break-inside: avoid; }
.slip .h { font-weight: bold; text-align: center; border-bottom: 1px solid #000; padding-bottom: 1mm; margin-bottom: 1.5mm; }
.slip .tk { font-family: "Courier New", monospace; font-size: 24pt; font-weight: bold; letter-spacing: 3mm; text-align: center; border: 1px solid #000; margin: 2mm 0; padding: 1mm; }
');
echo '<div class="sheet">';
$ada = false;
foreach ($jadwal as $j) {
    if (jadwal_status($j) === 'selesai') {
        continue;
    }
    $ruang = ruang_jadwal($j);
    if (!$ruang) {
        continue;
    }
    $ada = true;
    echo '<div class="page">' . judul('Token Ujian', $ua);
    echo '<p class="small c">' . e($j['mapel']) . ' &middot; ' . e(tgl_indo($j['tanggal'], true)) . ', Sesi ' . (int)$j['sesi'] . ' (' . jam($j['jam_mulai']) . '-' . jam($j['jam_selesai']) . ')</p>';
    echo '<div class="slips">';
    foreach ($ruang as $r) {
        $t = token_get((int)$j['id'], (int)$r['id']);
        if (!token_masih_berlaku($t)) {
            $t = token_buat((int)$j['id'], (int)$r['id'], $oleh);
        }
        $pg = array_column(pengawas_tugas((int)$j['id'], (int)$r['id']), 'nama');
        ?>
        <div class="slip">
          <div class="h">RAHASIA &middot; Token Ruang <?= e($r['kode']) ?></div>
          <div><?= e($j['mapel']) ?>, Sesi <?= (int)$j['sesi'] ?></div>
          <div class="tk"><?= e($t['token']) ?></div>
          <div class="xs">Berlaku sampai <?= e(date('d/m/Y H:i', strtotime($t['berlaku_sampai']))) ?> &middot; <?= (int)$r['jml'] ?> peserta</div>
          <div class="xs">Pengawas: <?= e($pg ? implode(', ', $pg) : '-') ?></div>
        </div>
        <?php
    }
    echo '</div></div>';
}
if (!$ada) {
    print_empty('Tidak ada jadwal (yang belum selesai) dengan peserta pada pilihan ini.');
}
echo '</div>';
