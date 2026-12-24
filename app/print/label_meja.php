<?php
/**
 * Label meja peserta.
 * - format biasa: 12 label per halaman A4/F4 (dipotong manual).
 * - format 103  : kertas label No. 103 (32 x 64 mm, 2 kolom x 6 baris per lembar). Ukuran lembar dan
 *                 posisi label bisa disetel agar pas dengan printer, setelan disimpan di browser.
 */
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

$format = ($_GET['format'] ?? '') === '103' ? '103' : 'biasa';

// pilihan format di toolbar (berlaku untuk kedua format)
$qFormat = $_GET;
unset($qFormat['format']);
$pilihFormat = '<form method="get" style="display:inline">';
foreach ($qFormat as $k => $v) {
    if (is_string($v) && !str_starts_with((string)$k, 'l_')) {
        $pilihFormat .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    }
}
$pilihFormat .= 'Format: <select name="format" onchange="this.form.submit()">'
    . options(['biasa' => '12 label / halaman', '103' => 'Kertas label 103 (32 x 64 mm)'], $format) . '</select></form>';

if ($format === '103') {
    $lebarLabel = 64;
    $tinggiLabel = 32;
    $kolom = 2;
    $baris = 6;
    $num = function (string $k, float $def, float $min, float $max): float {
        $v = $_GET[$k] ?? null;
        if (!is_string($v) || !is_numeric(str_replace(',', '.', $v))) {
            return $def;
        }
        return round(max($min, min($max, (float)str_replace(',', '.', $v))), 1);
    };
    $set = [
        'l_lebar' => $num('l_lebar', 165, 100, 330),
        'l_tinggi' => $num('l_tinggi', 200, 100, 330),
        'l_atas' => $num('l_atas', 4, 0, 60),
        'l_kiri' => $num('l_kiri', 17, 0, 60),
        'l_jk' => $num('l_jk', 3, 0, 30),
        'l_jb' => $num('l_jb', 0, 0, 30),
    ];
    $garis = ($_GET['l_garis'] ?? '') === '1';
    $label = ['l_lebar' => 'Lebar kertas', 'l_tinggi' => 'Tinggi kertas', 'l_atas' => 'Margin atas', 'l_kiri' => 'Margin kiri',
        'l_jk' => 'Jarak kolom', 'l_jb' => 'Jarak baris'];

    $form = '<form method="get" id="setel103" class="setel">';
    foreach ($qFormat as $k => $v) {
        if (is_string($v) && !str_starts_with((string)$k, 'l_')) {
            $form .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
        }
    }
    $form .= '<input type="hidden" name="format" value="103">';
    foreach ($set as $k => $v) {
        $form .= '<label>' . $label[$k] . ' <input type="number" name="' . $k . '" value="' . e((string)$v) . '" step="0.5" min="0" max="330"> mm</label>';
    }
    $form .= '<label><input type="checkbox" name="l_garis" value="1"' . ($garis ? ' checked' : '') . '> Garis bantu</label>'
        . '<button type="submit">Terapkan</button> <button type="button" id="setelReset">Bawaan</button></form>';

    $lebarIsi = $kolom * $lebarLabel + ($kolom - 1) * $set['l_jk'];
    $tinggiIsi = $baris * $tinggiLabel + ($baris - 1) * $set['l_jb'];
    $css = '.page.l103 { padding: 0; height: calc(' . $set['l_tinggi'] . 'mm - 0.5mm); overflow: hidden; }'
        . '.l103 .grid { position: absolute; top: ' . $set['l_atas'] . 'mm; left: ' . $set['l_kiri'] . 'mm; display: grid;'
        . ' grid-template-columns: repeat(' . $kolom . ', ' . $lebarLabel . 'mm); grid-auto-rows: ' . $tinggiLabel . 'mm;'
        . ' column-gap: ' . $set['l_jk'] . 'mm; row-gap: ' . $set['l_jb'] . 'mm; }'
        . ($garis ? '.m103 { outline: 0.2mm dashed #888; outline-offset: -0.1mm; }' : '');

    print_begin($docTitle, false, '0', $css, [$set['l_lebar'], $set['l_tinggi']], $pilihFormat);
    echo '<div class="tip no-print setel-wrap">' . $form
        . '<div>Atur printer ke ukuran kertas <b>' . $set['l_lebar'] . ' x ' . $set['l_tinggi'] . ' mm</b> (ukuran khusus/custom), <b>Margins: None</b>, <b>Scale: 100%</b>.'
        . ' Coba cetak satu lembar di kertas biasa dengan <i>Garis bantu</i>, tumpuk dengan kertas label, lalu geser margin bila belum pas. Setelan tersimpan di browser ini.'
        . ($set['l_kiri'] + $lebarIsi > $set['l_lebar'] || $set['l_atas'] + $tinggiIsi > $set['l_tinggi'] ? ' <b style="color:#b02a37">Label melebihi ukuran kertas, periksa setelan.</b>' : '')
        . '</div></div>';
    echo '<div class="sheet">';
    if (!$list) {
        print_empty('Belum ada peserta yang ditempatkan di ruangan.');
    }
    foreach (array_chunk($list, $kolom * $baris) as $chunk) {
        echo '<div class="page l103"><div class="grid">';
        foreach ($chunk as $p) {
            ?>
            <div class="m103">
              <div class="mh"><?= $logo ? '<img src="' . e($logo) . '" alt="">' : '' ?><div class="t"><b><?= e(strtoupper($ua['nama'])) ?></b><div class="ins"><span class="nm"><?= e(setting('nama_instansi')) ?></span><span class="th"><?= setting('nama_instansi') ? '&nbsp;&middot;&nbsp;' : '' ?><?= e($ua['tahun_ajaran']) ?></span></div></div></div>
              <div class="mb">
                <div class="kursi"><small>KURSI</small><b><?= e($p['no_kursi'] ?: '-') ?></b></div>
                <div class="isi">
                  <div class="nomor"><?= e($p['nomor_peserta'] ?: '-') ?></div>
                  <div class="nama"><?= e($p['nama']) ?></div>
                  <div class="ket"><?= e($p['kelas']) ?> &middot; Ruang <b><?= e($p['ruang_kode']) ?></b><?= $p['pn_sesi'] ? ' &middot; Sesi ' . (int)$p['pn_sesi'] : '' ?></div>
                </div>
              </div>
            </div>
            <?php
        }
        echo '</div></div>';
    }
    echo '</div>';
    ?>
<script>
(function () {
  var KEY = 'panitia.label103', f = document.getElementById('setel103'), nama = <?= json_encode(array_merge(array_keys($set), ['l_garis'])) ?>;
  var q = new URLSearchParams(location.search);
  // pakai setelan tersimpan bila halaman dibuka tanpa setelan
  if (!q.has('l_lebar')) {
    try {
      var s = JSON.parse(localStorage.getItem(KEY) || 'null');
      if (s) { nama.forEach(function (k) { if (s[k] !== undefined && s[k] !== '') q.set(k, s[k]); }); location.replace('?' + q.toString()); return; }
    } catch (e) {}
  } else {
    var simpan = {};
    nama.forEach(function (k) { if (q.has(k)) simpan[k] = q.get(k); });
    try { localStorage.setItem(KEY, JSON.stringify(simpan)); } catch (e) {}
  }
  document.getElementById('setelReset').addEventListener('click', function () {
    try { localStorage.removeItem(KEY); } catch (e) {}
    nama.forEach(function (k) { q.delete(k); });
    q.set('l_lebar', '165'); // tandai "sudah disetel" agar setelan lama tidak dimuat ulang
    location.href = '?' + q.toString();
  });
})();
</script>
    <?php
    return;
}

print_begin($docTitle, false, '8mm 10mm', '', null, $pilihFormat);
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
