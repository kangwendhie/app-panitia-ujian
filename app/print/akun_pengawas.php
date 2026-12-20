<?php
/** Daftar akun portal pengawas (untuk dibagikan). */
$list = rows('SELECT * FROM pengawas ORDER BY nama');
$portal = base_url() . 'pengawas.php';
print_begin($docTitle, false, '12mm 12mm 12mm 15mm', '
.slips { display: grid; grid-template-columns: 1fr 1fr; gap: 4mm; }
.slip { border: 1px dashed #000; padding: 3mm 4mm; font-family: Arial, Helvetica, sans-serif; font-size: 9pt; page-break-inside: avoid; break-inside: avoid; }
.slip .h { font-weight: bold; border-bottom: 1px solid #000; margin-bottom: 1.5mm; padding-bottom: 1mm; }
.slip .ak { font-family: "Courier New", monospace; font-size: 11pt; font-weight: bold; }
');
echo '<div class="sheet"><div class="page">';
echo kop() . judul('Akun Portal Pengawas', $ua);
$akun = array_filter($list, fn($g) => $g['username'] && $g['password_akses']);
if (!$akun) {
    echo '</div>';
    print_empty('Belum ada pengawas yang memiliki akun portal. Buat akun di menu Data Pengawas > Akun Portal.');
    echo '</div>';
    return;
}
?>
<p class="small">Alamat portal pengawas: <b><?= e($portal) ?></b>. Gunting dan bagikan kepada masing-masing pengawas. Jangan berikan akun pengawas kepada peserta.</p>
<div class="slips">
<?php foreach ($akun as $g): ?>
  <div class="slip">
    <div class="h"><?= e(setting('nama_instansi')) ?> &middot; Portal Pengawas</div>
    <div><b><?= e($g['nama']) ?></b><?= $g['nip'] ? ' <span class="xs">(' . e(L('nip')) . ' ' . e($g['nip']) . ')</span>' : '' ?></div>
    <div class="xs" style="margin:1mm 0"><?= e($portal) ?></div>
    <table><tr><td style="width:22mm">Username</td><td>: <span class="ak"><?= e($g['username']) ?></span></td></tr>
      <tr><td>Password</td><td>: <span class="ak"><?= e($g['password_akses']) ?></span></td></tr></table>
  </div>
<?php endforeach; ?>
</div>
<?php
echo '</div></div>';
