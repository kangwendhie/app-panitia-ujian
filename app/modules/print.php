<?php
/**
 * Dispatcher halaman cetak. index.php?p=print&t=<jenis>
 */
$types = [
    'kartu'          => 'Kartu Peserta Ujian',
    'daftar_hadir'   => 'Daftar Hadir Peserta',
    'berita_acara'   => 'Berita Acara Pelaksanaan Ujian',
    'sampul'         => 'Label Sampul Soal',
    'hadir_pengawas' => 'Daftar Hadir Pengawas',
    'label_ruang'    => 'Label Ruangan',
    'label_meja'     => 'Label Meja Peserta',
    'peserta_ruang'  => 'Daftar Peserta per Ruang',
    'jadwal'         => 'Jadwal Ujian',
    'jadwal_pengawas' => 'Jadwal Tugas Pengawas',
    'akun_pengawas'  => 'Akun Portal Pengawas',
    'token'          => 'Slip Token Ujian',
];
$t = (is_string($_GET['t'] ?? null) ? $_GET['t'] : '');
if (!isset($types[$t])) {
    redirect(url('cetak'));
}
$ua = require_ujian();
$uid = (int)$ua['id'];
$docTitle = $types[$t];
require APP_ROOT . '/app/print/_common.php';
require APP_ROOT . '/app/print/' . $t . '.php';
print_end();
