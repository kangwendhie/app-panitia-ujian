<?php
/**
 * Fungsi bersama untuk halaman cetak.
 */

/** Ukuran kertas dari pengaturan / parameter. */
function paper(): array
{
    $k = (is_string($_GET['kertas'] ?? null) ? $_GET['kertas'] : (string)setting('kertas', 'A4'));
    return match ($k) {
        'F4'    => ['F4', '215mm', '330mm'],
        'Letter' => ['Letter', '216mm', '279mm'],
        'Legal' => ['Legal', '216mm', '356mm'],
        default => ['A4', '210mm', '297mm'],
    };
}

/**
 * @param array|null $ukuranKhusus [lebar, tinggi] dalam mm untuk kertas khusus (mis. kertas label);
 *                                  pilihan kertas A4/F4 disembunyikan dan lebar lembar mengikuti ukuran ini.
 * @param string     $toolbarExtra  HTML tambahan di toolbar (sebelum tombol cetak).
 */
function print_begin(string $title, bool $landscape = false, string $margin = '12mm 12mm 12mm 15mm', string $extraCss = '', ?array $ukuranKhusus = null, string $toolbarExtra = ''): void
{
    [$name, $w, $h] = paper();
    if ($ukuranKhusus) {
        [$w, $h] = [$ukuranKhusus[0] . 'mm', $ukuranKhusus[1] . 'mm'];
        $landscape = false;
    }
    $size = $landscape ? "$h $w" : "$w $h";
    $q = $_GET;
    ?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title><?= e($title) ?></title>
<link rel="stylesheet" href="<?= asset('assets/css/print.css') ?>">
<style>
@page { size: <?= $size ?>; margin: <?= $margin ?>; }
.sheet { width: <?= $ukuranKhusus ? $w : 'calc(' . ($landscape ? $h : $w) . ' - 27mm)' ?>; }
<?= $extraCss ?>
</style>
</head>
<body>
<div class="toolbar no-print">
  <b><?= e($title) ?></b>
  <span class="sp"></span>
  <?php if (!$ukuranKhusus): ?>
  <form method="get" style="display:inline">
    <?php foreach ($q as $k => $v): if ($k === 'kertas' || is_array($v)) continue; ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
    Kertas: <select name="kertas" onchange="this.form.submit()"><?php foreach (['A4', 'F4', 'Letter', 'Legal'] as $p): ?><option<?= $p === $name ? ' selected' : '' ?>><?= $p ?></option><?php endforeach; ?></select>
  </form>
  <?php endif; ?>
  <?= $toolbarExtra ?>
  <button onclick="window.print()">&#128424; Cetak / Simpan PDF</button>
  <button onclick="window.close()">Tutup</button>
</div>
<div class="tip no-print">Tips: pada jendela cetak, atur <b>Margins: Default</b>, <b>Scale: 100%</b>, dan aktifkan <b>Background graphics</b>. Matikan opsi <i>Headers and footers</i>.</div>
<?php
}

function print_end(): void
{
    echo "\n</body>\n</html>";
}

function print_empty(string $msg): void
{
    echo '<div class="empty">' . e($msg) . '</div>';
}

/** Kop surat lengkap. */
function kop(): string
{
    $l1 = upload_url('logo', setting('logo'));
    $l2 = upload_url('logo', setting('logo2'));
    $kontak = array_filter([
        setting('telepon') ? 'Telp. ' . setting('telepon') : '',
        setting('email') ? 'Email: ' . setting('email') : '',
        setting('website'),
    ]);
    $h = '<table class="kop"><tr>';
    $h .= '<td class="kop-logo">' . ($l1 ? '<img src="' . e($l1) . '" alt="">' : '') . '</td><td class="kop-text">';
    foreach (['kop_baris1', 'kop_baris2'] as $k) {
        if (setting($k)) {
            $h .= '<div class="k1">' . e(setting($k)) . '</div>';
        }
    }
    $h .= '<div class="k2">' . e(setting('nama_instansi', 'NAMA INSTANSI')) . '</div>';
    if (setting('npsn')) {
        $h .= '<div class="k3">' . e(L('npsn')) . ': ' . e(setting('npsn')) . (setting('akreditasi') ? ' &nbsp; Akreditasi: ' . e(setting('akreditasi')) : '') . '</div>';
    }
    $h .= '<div class="k3">' . e(setting('alamat')) . '</div>';
    if ($kontak) {
        $h .= '<div class="k3">' . e(implode(' | ', $kontak)) . '</div>';
    }
    $h .= '</td><td class="kop-logo">' . ($l2 ? '<img src="' . e($l2) . '" alt="">' : '') . '</td></tr></table><div class="kop-line"></div>';
    return $h;
}

/** Judul dokumen. */
function judul(string $judul, ?array $ua = null): string
{
    $ua = $ua ?? ujian_aktif();
    return '<div class="judul"><div class="j1">' . e(strtoupper($judul)) . '</div><div class="j2">' . e(strtoupper($ua['nama'])) . '</div>'
        . '<div class="j3">' . e(strtoupper(L('tahun') . ' ' . $ua['tahun_ajaran'] . ($ua['semester'] ? ' - Semester ' . $ua['semester'] : ''))) . '</div></div>';
}

/** Tempat & tanggal tanda tangan. */
function tempat_tanggal(?string $tgl = null): string
{
    $tgl = $tgl ?: (setting('tanggal_ttd') ?: date('Y-m-d'));
    return trim(setting('kota') . ', ' . tgl_indo($tgl), ', ');
}

/** Blok tanda tangan pejabat: 'ketua' atau 'pimpinan'. */
function ttd(string $siapa = 'ketua', ?string $tgl = null, bool $withPlace = true): string
{
    if ($siapa === 'pimpinan') {
        $jab = L('pimpinan');
        $nama = setting('nama_pimpinan');
        $nip = setting('nip_pimpinan');
    } else {
        $jab = 'Ketua Panitia';
        $nama = setting('nama_ketua');
        $nip = setting('nip_ketua');
    }
    $ttdImg = $siapa === 'ketua' ? upload_url('logo', setting('ttd_ketua')) : null;
    return '<div class="ttd">' . ($withPlace ? '<div>' . e(tempat_tanggal($tgl)) . '</div>' : '')
        . '<div>' . e($jab) . ',</div>'
        . '<div class="ttd-space">' . ($ttdImg ? '<img src="' . e($ttdImg) . '" alt="">' : '') . '</div>'
        . '<div class="ttd-nama">' . e($nama ?: '.................................') . '</div>'
        . ($nip ? '<div>' . e(L('nip')) . '. ' . e($nip) . '</div>' : '<div>' . e(L('nip')) . '. ' . str_repeat('.', 30) . '</div>')
        . '</div>';
}

/** Jadwal yang dipilih via parameter: jadwal=<id> | tgl=<Y-m-d> | semua */
function pilih_jadwal(int $uid): array
{
    $jid = (int)($_GET['jadwal'] ?? 0);
    if ($jid) {
        $j = jadwal_get($jid);
        return $j && (int)$j['ujian_id'] === $uid ? [$j] : [];
    }
    $tgl = (is_string($_GET['tgl'] ?? null) ? $_GET['tgl'] : '');
    return jadwal_list($uid, $tgl !== '' ? $tgl : null);
}

/** Pasangan (jadwal, ruang) yang dipilih. */
function pilih_jadwal_ruang(int $uid): array
{
    $rid = (int)($_GET['ruang'] ?? 0);
    $out = [];
    foreach (pilih_jadwal($uid) as $j) {
        foreach (ruang_jadwal($j) as $r) {
            if ($rid && (int)$r['id'] !== $rid) {
                continue;
            }
            $out[] = [$j, $r];
        }
    }
    return $out;
}

/** Ruang yang dipilih (ruang=<id> atau semua yang terisi). */
function pilih_ruang(int $uid): array
{
    $rid = (int)($_GET['ruang'] ?? 0);
    $list = rows('SELECT r.*, COUNT(pn.id) jml FROM ruang r JOIN penempatan pn ON pn.ruang_id = r.id AND pn.ujian_id = ?' . ($rid ? ' WHERE r.id = ' . $rid : '') . ' GROUP BY r.id', [$uid]);
    natsort_by($list, 'kode');
    return $list;
}

/** Peserta di sebuah ruang (semua sesi), opsional filter sesi. */
function peserta_ruang(int $uid, int $rid, ?int $sesi = null): array
{
    $sql = 'SELECT p.*, k.nama kelas, k.tingkat, k.jurusan, pn.no_kursi, pn.sesi pn_sesi FROM penempatan pn JOIN peserta p ON p.id = pn.peserta_id LEFT JOIN kelas k ON k.id = p.kelas_id
        WHERE pn.ujian_id = ? AND pn.ruang_id = ?';
    $p = [$uid, $rid];
    if ($sesi) {
        $sql .= ' AND (pn.sesi IS NULL OR pn.sesi = ?)';
        $p[] = $sesi;
    }
    return rows($sql . ' ORDER BY pn.sesi, pn.no_kursi, p.nomor_peserta', $p);
}

/** Info header jadwal (tabel kecil). */
function info_jadwal(array $j, array $r, array $extra = []): string
{
    $rows = array_merge([
        L('mapel')        => $j['mapel'],
        L('kelas')        => $j['kelas_label'],
        'Hari / Tanggal'  => tgl_indo($j['tanggal'], true),
        'Sesi / Waktu'    => 'Sesi ' . $j['sesi'] . ' / ' . jam($j['jam_mulai']) . ' - ' . jam($j['jam_selesai']),
        'Ruang'           => $r['kode'] . ' - ' . $r['nama'],
    ], $extra);
    $h = '<table class="info">';
    foreach ($rows as $k => $v) {
        $h .= '<tr><td class="lbl">' . e($k) . '</td><td class="sep">:</td><td>' . e($v) . '</td></tr>';
    }
    return $h . '</table>';
}
