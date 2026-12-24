<?php
/**
 * Pengaturan instansi, kop surat, penandatangan & dokumen (khusus Admin).
 */
$title = 'Pengaturan';
$keys = ['jenjang', 'nama_instansi', 'npsn', 'akreditasi', 'kop_baris1', 'kop_baris2', 'alamat', 'kota', 'telepon', 'email', 'website',
    'jabatan_pimpinan', 'nama_pimpinan', 'nip_pimpinan', 'nama_ketua', 'nip_ketua',
    'kertas', 'tanggal_ttd', 'kartu_ttd', 'kartu_akun', 'kartu_catatan', 'soal_maks_mb',
    'cbt_buka_sebelum', 'cbt_tambahan', 'cbt_token_menit'];

if (is_post()) {
    $data = [];
    foreach ($keys as $k) {
        $data[$k] = is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';
    }
    if (!array_key_exists($data['jenjang'], daftar_jenjang())) {
        $data['jenjang'] = 'SMA';
    }
    $data['kartu_akun'] = input('kartu_akun') ? '1' : '0';
    $data['tanggal_ttd'] = tgl_valid($data['tanggal_ttd']);
    $data['kertas'] = in_array($data['kertas'], ['A4', 'F4', 'Letter', 'Legal'], true) ? $data['kertas'] : 'A4';
    $data['soal_maks_mb'] = (string)max(1, min(500, (int)$data['soal_maks_mb'] ?: 20));
    foreach (['cbt_buka_sebelum', 'cbt_tambahan', 'cbt_token_menit'] as $k) {
        $data[$k] = (string)max(0, min(600, (int)$data[$k]));
    }
    try {
        foreach (['logo', 'logo2', 'ttd_ketua'] as $img) {
            if (input('hapus_' . $img)) {
                delete_upload('logo', setting($img));
                $data[$img] = '';
            }
            $f = upload_image($img, 'logo', $img, 2048);
            if ($f) {
                delete_upload('logo', setting($img));
                $data[$img] = $f;
            }
        }
        setting_save($data);
        flash('success', 'Pengaturan disimpan.');
    } catch (RuntimeException $ex) {
        setting_save($data);
        flash('danger', e(pesan_galat($ex)));
    }
    redirect(url('pengaturan'));
}

$s = settings();
$v = fn($k, $d = '') => e($s[$k] ?? $d);
$img = function (string $k, string $label, string $help) {
    $u = upload_url('logo', setting($k));
    ?>
    <div class="col-md-4">
      <label class="form-label"><?= e($label) ?></label>
      <?php if ($u): ?><div class="mb-2 p-2 border rounded bg-light text-center"><img src="<?= e($u) ?>" alt="" style="max-height:70px;max-width:100%"></div><?php endif; ?>
      <input type="file" name="<?= $k ?>" class="form-control form-control-sm" accept="image/*">
      <div class="form-text"><?= e($help) ?></div>
      <?php if ($u): ?><label class="small"><input type="checkbox" name="hapus_<?= $k ?>" value="1"> hapus</label><?php endif; ?>
    </div>
    <?php
};
?>
<div class="page-head"><h1><i class="bi bi-gear"></i> Pengaturan</h1></div>
<form method="post" enctype="multipart/form-data"><?= csrf_field() ?>
<div class="row g-3">
  <div class="col-xl-6">
    <div class="card mb-3"><div class="card-body">
      <h6 class="mb-3"><i class="bi bi-building"></i> Identitas Instansi</h6>
      <div class="row g-3">
        <div class="col-md-12"><label class="form-label">Jenjang Pendidikan</label>
          <select name="jenjang" class="form-select"><?= options(daftar_jenjang(), $s['jenjang'] ?? 'SMA') ?></select>
          <div class="form-text">Istilah di aplikasi menyesuaikan jenjang (mis. Siswa/Mahasiswa, NIS/NIM, Mata Pelajaran/Mata Kuliah, Kepala Sekolah/Dekan).</div></div>
        <div class="col-md-8"><label class="form-label">Nama Sekolah / Perguruan Tinggi</label><input name="nama_instansi" class="form-control" value="<?= $v('nama_instansi') ?>"></div>
        <div class="col-md-4"><label class="form-label"><?= e(L('npsn')) ?></label><input name="npsn" class="form-control" value="<?= $v('npsn') ?>"></div>
        <div class="col-md-4"><label class="form-label">Akreditasi</label><input name="akreditasi" class="form-control" value="<?= $v('akreditasi') ?>"></div>
        <div class="col-md-8"><label class="form-label">Kota / Kabupaten (untuk tanda tangan)</label><input name="kota" class="form-control" value="<?= $v('kota') ?>"></div>
        <div class="col-12"><label class="form-label">Alamat</label><input name="alamat" class="form-control" value="<?= $v('alamat') ?>"></div>
        <div class="col-md-4"><label class="form-label">Telepon</label><input name="telepon" class="form-control" value="<?= $v('telepon') ?>"></div>
        <div class="col-md-4"><label class="form-label">Email</label><input name="email" class="form-control" value="<?= $v('email') ?>"></div>
        <div class="col-md-4"><label class="form-label">Website</label><input name="website" class="form-control" value="<?= $v('website') ?>"></div>
      </div>
    </div></div>
    <div class="card mb-3"><div class="card-body">
      <h6 class="mb-3"><i class="bi bi-card-heading"></i> Kop Surat</h6>
      <div class="row g-3">
        <div class="col-12"><label class="form-label">Baris 1 <small class="text-muted">(opsional)</small></label><input name="kop_baris1" class="form-control" value="<?= $v('kop_baris1') ?>" placeholder="<?= is_pt() ? 'KEMENTERIAN PENDIDIKAN TINGGI, SAINS, DAN TEKNOLOGI' : 'PEMERINTAH PROVINSI ... / YAYASAN ...' ?>"></div>
        <div class="col-12"><label class="form-label">Baris 2 <small class="text-muted">(opsional)</small></label><input name="kop_baris2" class="form-control" value="<?= $v('kop_baris2') ?>" placeholder="<?= is_pt() ? 'FAKULTAS ...' : 'DINAS PENDIDIKAN' ?>"></div>
        <?php $img('logo', 'Logo Instansi (kiri)', 'Dipakai di kop, kartu, label. PNG transparan disarankan.'); ?>
        <?php $img('logo2', 'Logo Kanan (opsional)', 'mis. logo pemda/yayasan/kementerian.'); ?>
        <?php $img('ttd_ketua', 'Tanda Tangan Ketua (opsional)', 'Gambar tanda tangan (PNG transparan) untuk kartu & dokumen.'); ?>
      </div>
    </div></div>
  </div>
  <div class="col-xl-6">
    <div class="card mb-3"><div class="card-body">
      <h6 class="mb-3"><i class="bi bi-pen"></i> Penandatangan</h6>
      <div class="row g-3">
        <div class="col-md-12"><label class="form-label">Jabatan Pimpinan</label><input name="jabatan_pimpinan" class="form-control" value="<?= $v('jabatan_pimpinan') ?>" placeholder="<?= e(L('pimpinan')) ?>" list="dlJab">
          <datalist id="dlJab"><option value="Kepala Sekolah"><option value="Kepala Madrasah"><option value="Rektor"><option value="Dekan"><option value="Direktur"><option value="Ketua Program Studi"></datalist></div>
        <div class="col-md-7"><label class="form-label">Nama Pimpinan</label><input name="nama_pimpinan" class="form-control" value="<?= $v('nama_pimpinan') ?>"></div>
        <div class="col-md-5"><label class="form-label"><?= e(L('nip')) ?> Pimpinan</label><input name="nip_pimpinan" class="form-control" value="<?= $v('nip_pimpinan') ?>"></div>
        <div class="col-md-7"><label class="form-label">Nama Ketua Panitia</label><input name="nama_ketua" class="form-control" value="<?= $v('nama_ketua') ?>"></div>
        <div class="col-md-5"><label class="form-label"><?= e(L('nip')) ?> Ketua Panitia</label><input name="nip_ketua" class="form-control" value="<?= $v('nip_ketua') ?>"></div>
      </div>
    </div></div>
    <div class="card mb-3"><div class="card-body">
      <h6 class="mb-3"><i class="bi bi-printer"></i> Dokumen Cetak</h6>
      <div class="row g-3">
        <div class="col-md-6"><label class="form-label">Ukuran kertas bawaan</label><select name="kertas" class="form-select"><?= options(['A4' => 'A4 (210 x 297 mm)', 'F4' => 'F4 / Folio (215 x 330 mm)', 'Letter' => 'Letter', 'Legal' => 'Legal'], $s['kertas'] ?? 'A4') ?></select></div>
        <div class="col-md-6"><label class="form-label">Tanggal tanda tangan</label><input type="date" name="tanggal_ttd" class="form-control" value="<?= $v('tanggal_ttd') ?>"><div class="form-text">Kosongkan = tanggal hari ini. Daftar hadir &amp; berita acara memakai tanggal ujian.</div></div>
        <div class="col-md-6"><label class="form-label">Penandatangan kartu peserta</label><select name="kartu_ttd" class="form-select"><?= options(['ketua' => 'Ketua Panitia', 'pimpinan' => L('pimpinan')], $s['kartu_ttd'] ?? 'ketua') ?></select></div>
        <div class="col-md-6 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" name="kartu_akun" value="1" id="ka" <?= ($s['kartu_akun'] ?? '1') === '1' ? 'checked' : '' ?>><label class="form-check-label" for="ka">Tampilkan username/password ujian di kartu</label></div></div>
        <div class="col-12"><label class="form-label">Catatan pada kartu peserta</label><input name="kartu_catatan" class="form-control" value="<?= $v('kartu_catatan', 'Kartu ini wajib dibawa selama ujian berlangsung.') ?>"></div>
      </div>
    </div></div>
    <div class="card mb-3"><div class="card-body">
      <h6 class="mb-3"><i class="bi bi-file-earmark-arrow-up"></i> Unggah Soal</h6>
      <div class="row g-3 align-items-end">
        <div class="col-md-6"><label class="form-label">Ukuran maksimal per berkas (MB)</label><input type="number" name="soal_maks_mb" class="form-control" min="1" max="500" value="<?= $v('soal_maks_mb', '20') ?>"></div>
        <div class="col-md-6 small text-muted">Batas PHP server: <code>upload_max_filesize</code> = <?= e((string)ini_get('upload_max_filesize')) ?>, <code>post_max_size</code> = <?= e((string)ini_get('post_max_size')) ?>. Batas yang berlaku adalah yang terkecil.</div>
      </div>
    </div></div>
    <div class="card mb-3"><div class="card-body">
      <h6 class="mb-3"><i class="bi bi-key"></i> Distribusi Soal &amp; Token</h6>
      <div class="row g-3">
        <div class="col-md-4"><label class="form-label">Soal dapat dibuka sebelum jam mulai (menit)</label><input type="number" name="cbt_buka_sebelum" class="form-control" min="0" max="600" value="<?= $v('cbt_buka_sebelum', '0') ?>"></div>
        <div class="col-md-4"><label class="form-label">Tambahan waktu setelah jam selesai (menit)</label><input type="number" name="cbt_tambahan" class="form-control" min="0" max="600" value="<?= $v('cbt_tambahan', '0') ?>"></div>
        <div class="col-md-4"><label class="form-label">Masa berlaku token (menit)</label><input type="number" name="cbt_token_menit" class="form-control" min="0" max="600" value="<?= $v('cbt_token_menit', '0') ?>"><div class="form-text">0 = berlaku sampai ujian selesai. Bila diisi, token berganti otomatis setelah masa berlakunya habis.</div></div>
        <div class="col-12 small">
          Portal peserta: <a href="<?= e(base_url()) ?>peserta.php" target="_blank"><?= e(base_url()) ?>peserta.php</a><br>
          Portal pengawas: <a href="<?= e(base_url()) ?>pengawas.php" target="_blank"><?= e(base_url()) ?>pengawas.php</a>
        </div>
      </div>
    </div></div>
  </div>
</div>
<button class="btn btn-primary"><i class="bi bi-save"></i> Simpan Pengaturan</button>
</form>
