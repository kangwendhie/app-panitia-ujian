<?php
/**
 * Kegiatan ujian (mis. PTS Ganjil, PAS, UAS, Ujian Sekolah). Hanya satu yang aktif.
 */
$title = 'Kegiatan Ujian';

if (is_post()) {
    if ($action === 'save') {
        $id = input_int('id');
        $data = [
            'nama'         => (string)input('nama'),
            'singkatan'    => nn(input('singkatan')),
            'tahun_ajaran' => nn(input('tahun_ajaran')),
            'semester'     => nn(input('semester')),
            'tgl_mulai'    => nn(tgl_valid((string)input('tgl_mulai'))),
            'tgl_selesai'  => nn(tgl_valid((string)input('tgl_selesai'))),
            'keterangan'   => nn(input('keterangan')),
        ];
        if ($data['nama'] === '') {
            flash('danger', 'Nama kegiatan wajib diisi.');
            redirect(url('ujian', ['a' => 'form', 'id' => $id]));
        }
        if ($data['tgl_mulai'] && $data['tgl_selesai'] && $data['tgl_selesai'] < $data['tgl_mulai']) {
            flash('danger', 'Tanggal selesai tidak boleh sebelum tanggal mulai.');
            redirect(url('ujian', ['a' => 'form', 'id' => $id]));
        }
        if ($id) {
            db_update('ujian', $data, 'id = ?', [$id]);
        } else {
            $id = db_insert('ujian', $data);
        }
        if (input('aktif') || !val('SELECT COUNT(*) FROM ujian WHERE aktif = 1')) {
            q('UPDATE ujian SET aktif = (id = ?)', [$id]);
        }
        flash('success', 'Kegiatan ujian disimpan.');
        redirect(url('ujian'));
    }
    if ($action === 'aktifkan') {
        if (val('SELECT id FROM ujian WHERE id = ?', [input_int('id')])) {
            q('UPDATE ujian SET aktif = (id = ?)', [input_int('id')]);
            flash('success', 'Kegiatan ujian aktif telah diganti.');
        }
        redirect(url('ujian'));
    }
    if ($action === 'salin') {
        // salin jadwal & penempatan dari kegiatan lain ke kegiatan aktif
        $from = input_int('dari');
        $to = (int)(ujian_aktif()['id'] ?? 0);
        if ($from && $to && $from !== $to) {
            db()->beginTransaction();
            $dilewati = [];
            if (input('jadwal')) {
                foreach (rows('SELECT * FROM jadwal WHERE ujian_id = ?', [$from]) as $j) {
                    $old = $j['id'];
                    $kids = array_map('intval', array_column(rows('SELECT kelas_id FROM jadwal_kelas WHERE jadwal_id = ?', [$old]), 'kelas_id'));
                    if ($bentrok = jadwal_bentrok($to, $j, $kids)) {
                        $dilewati[] = $bentrok[0];
                        continue;
                    }
                    unset($j['id']);
                    $j['ujian_id'] = $to;
                    // berkas soal tidak ikut disalin, jadi status kunci/distribusi dimulai dari awal
                    $j['soal_kunci'] = 0;
                    $j['soal_rilis'] = 0;
                    $nid = db_insert('jadwal', $j);
                    q('INSERT INTO jadwal_kelas (jadwal_id, kelas_id) SELECT ?, kelas_id FROM jadwal_kelas WHERE jadwal_id = ?', [$nid, $old]);
                }
                // waktu sesi ikut disalin bila kegiatan aktif belum mengaturnya
                q('UPDATE ujian t JOIN ujian f ON f.id = ? SET t.sesi_waktu = f.sesi_waktu WHERE t.id = ? AND (t.sesi_waktu IS NULL OR t.sesi_waktu = \'\')', [$from, $to]);
            }
            if (input('penempatan')) {
                q('DELETE FROM penempatan WHERE ujian_id = ?', [$to]);
                q('INSERT INTO penempatan (ujian_id, peserta_id, ruang_id, no_kursi, sesi) SELECT ?, peserta_id, ruang_id, no_kursi, sesi FROM penempatan WHERE ujian_id = ?', [$to, $from]);
            }
            db()->commit();
            flash('success', 'Data berhasil disalin ke kegiatan aktif.');
            if ($dilewati) {
                flash('warning', count($dilewati) . ' jadwal tidak disalin karena sama/bentrok dengan jadwal yang sudah ada:<br><small>' . e(implode(' | ', array_slice($dilewati, 0, 10))) . '</small>');
            }
        }
        redirect(url('ujian'));
    }
    if ($action === 'delete') {
        $id = input_int('id');
        q('DELETE FROM ujian WHERE id = ?', [$id]);
        soal_bersihkan();
        // bila yang dihapus adalah kegiatan aktif, aktifkan kegiatan terbaru yang tersisa
        if (!val('SELECT COUNT(*) FROM ujian WHERE aktif = 1')) {
            q('UPDATE ujian SET aktif = 1 ORDER BY id DESC LIMIT 1');
        }
        flash('success', 'Kegiatan ujian beserta jadwal, berkas soal, penempatan, dan berita acaranya telah dihapus.');
        redirect(url('ujian'));
    }
}

if ($action === 'form') {
    $id = input_int('id');
    $u = $id ? row('SELECT * FROM ujian WHERE id = ?', [$id]) : [];
    $title = $id ? 'Ubah Kegiatan Ujian' : 'Tambah Kegiatan Ujian';
    $saranNama = is_pt()
        ? ['Ujian Tengah Semester (UTS)', 'Ujian Akhir Semester (UAS)', 'Ujian Susulan', 'Ujian Semester Pendek']
        : ['Penilaian Tengah Semester (PTS)', 'Penilaian Akhir Semester (PAS)', 'Penilaian Akhir Tahun (PAT)', 'Sumatif Tengah Semester (STS)', 'Sumatif Akhir Semester (SAS)', 'Sumatif Akhir Tahun (SAT)', 'Ujian Sekolah (US)', 'Asesmen Madrasah (AM)', 'Uji Kompetensi Keahlian (UKK)', 'Try Out'];
    $y = (int)date('Y');
    $m = (int)date('n');
    $ta = $m >= 7 ? "$y/" . ($y + 1) : ($y - 1) . "/$y";
    ?>
    <div class="page-head"><h1><i class="bi bi-flag"></i> <?= e($title) ?></h1><a href="<?= e(url('ujian')) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Kembali</a></div>
    <div class="card" style="max-width:760px"><div class="card-body">
    <form method="post" action="<?= e(url('ujian', ['a' => 'save'])) ?>"><?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int)$id ?>">
      <div class="row g-3">
        <div class="col-md-8"><label class="form-label">Nama Kegiatan <span class="text-danger">*</span></label>
          <input name="nama" class="form-control" list="dlNama" value="<?= e($u['nama'] ?? '') ?>" required>
          <datalist id="dlNama"><?php foreach ($saranNama as $s): ?><option value="<?= e($s) ?>"><?php endforeach; ?></datalist></div>
        <div class="col-md-4"><label class="form-label">Singkatan</label><input name="singkatan" class="form-control" value="<?= e($u['singkatan'] ?? '') ?>" placeholder="mis. PAS"></div>
        <div class="col-md-4"><label class="form-label"><?= e(L('tahun')) ?></label><input name="tahun_ajaran" class="form-control" value="<?= e($u['tahun_ajaran'] ?? $ta) ?>"></div>
        <div class="col-md-4"><label class="form-label">Semester</label><select name="semester" class="form-select"><?= options(['Ganjil' => 'Ganjil', 'Genap' => 'Genap', '' => '-'], $u['semester'] ?? ($m >= 7 ? 'Ganjil' : 'Genap')) ?></select></div>
        <div class="col-md-4"></div>
        <div class="col-md-4"><label class="form-label">Tanggal Mulai</label><input type="date" name="tgl_mulai" class="form-control" value="<?= e($u['tgl_mulai'] ?? '') ?>"></div>
        <div class="col-md-4"><label class="form-label">Tanggal Selesai</label><input type="date" name="tgl_selesai" class="form-control" value="<?= e($u['tgl_selesai'] ?? '') ?>"></div>
        <div class="col-12"><label class="form-label">Keterangan</label><textarea name="keterangan" class="form-control" rows="2"><?= e($u['keterangan'] ?? '') ?></textarea></div>
        <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="aktif" value="1" id="ak" <?= !empty($u['aktif']) || !$id ? 'checked' : '' ?>><label class="form-check-label" for="ak">Jadikan kegiatan aktif</label></div></div>
      </div>
      <button class="btn btn-primary mt-3"><i class="bi bi-save"></i> Simpan</button>
    </form>
    </div></div>
    <?php
    return;
}

$list = rows('SELECT u.*,
    (SELECT COUNT(*) FROM jadwal j WHERE j.ujian_id = u.id) jml_jadwal,
    (SELECT COUNT(*) FROM penempatan p WHERE p.ujian_id = u.id) jml_tempat
    FROM ujian u ORDER BY u.aktif DESC, u.id DESC');
$aktif = ujian_aktif();
?>
<div class="page-head"><h1><i class="bi bi-flag"></i> Kegiatan Ujian</h1>
  <a href="<?= e(url('ujian', ['a' => 'form'])) ?>" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> Tambah Kegiatan</a></div>
<div class="alert alert-info small">Semua jadwal, pembagian ruangan, tugas pengawas, berita acara dan dokumen cetak mengikuti <b>kegiatan yang aktif</b>. Data peserta, <?= e(strtolower(L('kelas'))) ?>, ruangan dan pengawas dipakai bersama oleh semua kegiatan.</div>
<div class="card"><div class="card-body table-responsive">
  <table class="table table-hover">
    <thead><tr><th>Kegiatan</th><th><?= e(L('tahun')) ?></th><th>Pelaksanaan</th><th class="text-center">Jadwal</th><th class="text-center">Peserta ditempatkan</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($list as $u): ?>
      <tr class="<?= $u['aktif'] ? 'table-success' : '' ?>">
        <td><b><?= e($u['nama']) ?></b> <?= $u['singkatan'] ? '<span class="text-muted">(' . e($u['singkatan']) . ')</span>' : '' ?></td>
        <td><?= e($u['tahun_ajaran']) ?> <?= e($u['semester']) ?></td>
        <td class="small"><?= e(tgl_indo($u['tgl_mulai'])) ?><?= $u['tgl_selesai'] ? ' s.d. ' . e(tgl_indo($u['tgl_selesai'])) : '' ?></td>
        <td class="text-center"><?= (int)$u['jml_jadwal'] ?></td>
        <td class="text-center"><?= (int)$u['jml_tempat'] ?></td>
        <td><?= $u['aktif'] ? '<span class="badge text-bg-success">Aktif</span>' : '' ?></td>
        <td class="text-end text-nowrap">
          <?php if (!$u['aktif']): ?>
            <form method="post" action="<?= e(url('ujian', ['a' => 'aktifkan'])) ?>" class="d-inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="btn btn-sm btn-outline-success"><i class="bi bi-check2-circle"></i> Aktifkan</button></form>
          <?php endif; ?>
          <a class="btn btn-sm btn-outline-primary" href="<?= e(url('ujian', ['a' => 'form', 'id' => $u['id']])) ?>"><i class="bi bi-pencil"></i></a>
          <form method="post" action="<?= e(url('ujian', ['a' => 'delete'])) ?>" class="d-inline" data-confirm="Hapus kegiatan ini? Semua jadwal, berkas soal, penempatan, tugas pengawas dan berita acara kegiatan ini ikut terhapus."><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$list): ?><tr><td colspan="7" class="text-center text-muted py-4">Belum ada kegiatan ujian.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div></div>

<?php if ($aktif && count($list) > 1): ?>
<div class="card mt-3" style="max-width:640px"><div class="card-body">
  <h6><i class="bi bi-copy"></i> Salin data dari kegiatan lain ke kegiatan aktif</h6>
  <form method="post" action="<?= e(url('ujian', ['a' => 'salin'])) ?>" class="row g-2 align-items-end" data-confirm="Salin data ke kegiatan aktif?"><?= csrf_field() ?>
    <div class="col-md-6"><select name="dari" class="form-select form-select-sm" required><?php foreach ($list as $u): if ($u['aktif']) continue; ?><option value="<?= (int)$u['id'] ?>"><?= e($u['nama'] . ' ' . $u['tahun_ajaran']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-6 small">
      <label class="me-2"><input type="checkbox" name="jadwal" value="1" checked> Jadwal</label>
      <label><input type="checkbox" name="penempatan" value="1"> Pembagian ruangan (menimpa)</label>
    </div>
    <div class="col-12"><button class="btn btn-sm btn-outline-primary">Salin</button></div>
  </form>
</div></div>
<?php endif; ?>
