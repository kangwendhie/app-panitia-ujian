<?php
/**
 * Berita acara pelaksanaan ujian per jadwal & ruang.
 */
$title = 'Berita Acara';
$ua = require_ujian();
$uid = (int)$ua['id'];

if (is_post() && $action === 'simpan') {
    $jid = input_int('jadwal_id');
    $rid = input_int('ruang_id');
    $j = jadwal_get($jid);
    if (!$j || (int)$j['ujian_id'] !== $uid || !in_array($rid, array_map('intval', array_column(ruang_jadwal($j), 'id')), true)) {
        flash('danger', 'Ruang tidak dipakai pada jadwal tersebut.');
        redirect(url('berita_acara'));
    }
    $peserta = peserta_jadwal_ruang($j, $rid);
    $valid = array_map('intval', array_column($peserta, 'id'));
    $absen = array_values(array_intersect($valid, array_map('intval', input_arr('absen'))));
    $ket = [];
    foreach ($absen as $pid) {
        $ket[$pid] = mb_substr(trim((string)($_POST['ket'][$pid] ?? '')), 0, 100);
    }
    $data = [
        'jml_seharusnya'  => count($valid),
        'jml_tidak_hadir' => count($absen),
        'jml_hadir'       => count($valid) - count($absen),
        'tidak_hadir'     => json_encode($ket, JSON_UNESCAPED_UNICODE | JSON_FORCE_OBJECT),
        'catatan'         => nn(input('catatan')),
        'updated_by'      => (int)$user['id'],
        'updated_at'      => date('Y-m-d H:i:s'),
    ];
    if (val('SELECT id FROM berita_acara WHERE jadwal_id = ? AND ruang_id = ?', [$jid, $rid])) {
        db_update('berita_acara', $data, 'jadwal_id = ? AND ruang_id = ?', [$jid, $rid]);
    } else {
        db_insert('berita_acara', $data + ['jadwal_id' => $jid, 'ruang_id' => $rid]);
    }
    flash('success', 'Berita acara disimpan. <a href="' . e(url('print', ['t' => 'berita_acara', 'jadwal' => $jid, 'ruang' => $rid])) . '" target="_blank" class="alert-link">Cetak sekarang</a>');
    redirect(url('berita_acara', ['tgl' => $j['tanggal']]));
}

if ($action === 'form') {
    $jid = input_int('jadwal');
    $rid = input_int('ruang');
    $j = jadwal_get($jid);
    $r = row('SELECT * FROM ruang WHERE id = ?', [$rid]);
    if (!$j || !$r || (int)$j['ujian_id'] !== $uid) {
        redirect(url('berita_acara'));
    }
    $ba = row('SELECT * FROM berita_acara WHERE jadwal_id = ? AND ruang_id = ?', [$jid, $rid]);
    $absen = $ba ? (json_decode((string)$ba['tidak_hadir'], true) ?: []) : [];
    $peserta = peserta_jadwal_ruang($j, $rid);
    $pengawas = pengawas_tugas($jid, $rid);
    $title = 'Isi Berita Acara';
    ?>
    <div class="page-head"><h1><i class="bi bi-file-earmark-text"></i> Berita Acara</h1>
      <a href="<?= e(url('print', ['t' => 'berita_acara', 'jadwal' => $jid, 'ruang' => $rid])) ?>" target="_blank" class="btn btn-outline-secondary btn-sm"><i class="bi bi-printer"></i> Cetak</a>
      <a href="<?= e(url('berita_acara', ['tgl' => $j['tanggal']])) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Kembali</a></div>
    <div class="card mb-3"><div class="card-body small">
      <div class="row">
        <div class="col-md-6"><b><?= e($j['mapel']) ?></b><br><?= e($j['kelas_label']) ?></div>
        <div class="col-md-3"><?= e(tgl_indo($j['tanggal'], true)) ?><br>Sesi <?= (int)$j['sesi'] ?>, <?= jam($j['jam_mulai']) ?> - <?= jam($j['jam_selesai']) ?></div>
        <div class="col-md-3">Ruang <b><?= e($r['kode']) ?></b> <?= e($r['nama']) ?><br>Pengawas: <?= e(implode(', ', array_column($pengawas, 'nama')) ?: '-') ?></div>
      </div>
    </div></div>
    <form method="post" action="<?= e(url('berita_acara', ['a' => 'simpan'])) ?>"><?= csrf_field() ?>
      <input type="hidden" name="jadwal_id" value="<?= $jid ?>"><input type="hidden" name="ruang_id" value="<?= $rid ?>">
      <div class="row g-3">
        <div class="col-lg-7"><div class="card"><div class="card-body">
          <h6>Centang peserta yang <span class="text-danger">TIDAK HADIR</span></h6>
          <div class="table-responsive"><table class="table table-sm table-hover">
            <thead><tr><th style="width:40px"></th><th>No</th><th>No. Peserta</th><th>Nama</th><th><?= e(L('kelas')) ?></th><th>Keterangan</th></tr></thead>
            <tbody>
            <?php foreach ($peserta as $i => $p): $abs = array_key_exists((string)$p['id'], $absen) || array_key_exists((int)$p['id'], $absen); ?>
              <tr class="<?= $abs ? 'table-danger' : '' ?>">
                <td><input type="checkbox" class="form-check-input" name="absen[]" value="<?= (int)$p['id'] ?>" <?= $abs ? 'checked' : '' ?> onchange="this.closest('tr').classList.toggle('table-danger', this.checked)"></td>
                <td><?= $i + 1 ?></td><td><?= e($p['nomor_peserta']) ?></td><td><?= e($p['nama']) ?></td><td><?= e($p['kelas']) ?></td>
                <td><input name="ket[<?= (int)$p['id'] ?>]" class="form-control form-control-sm" value="<?= e($absen[$p['id']] ?? '') ?>" placeholder="sakit/izin/alpa" list="dlKet"></td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$peserta): ?><tr><td colspan="6" class="text-muted text-center">Tidak ada peserta.</td></tr><?php endif; ?>
            </tbody>
          </table></div>
          <datalist id="dlKet"><option value="Sakit"><option value="Izin"><option value="Tanpa keterangan"><option value="Dispensasi"></datalist>
        </div></div></div>
        <div class="col-lg-5"><div class="card"><div class="card-body">
          <h6>Catatan selama pelaksanaan ujian</h6>
          <textarea name="catatan" class="form-control" rows="8" placeholder="Contoh: Ujian berjalan dengan tertib dan lancar."><?= e($ba['catatan'] ?? '') ?></textarea>
          <p class="small text-muted mt-2 mb-3">Jumlah peserta seharusnya: <b><?= count($peserta) ?></b>. Jumlah hadir dihitung otomatis.</p>
          <button class="btn btn-primary w-100"><i class="bi bi-save"></i> Simpan Berita Acara</button>
        </div></div></div>
      </div>
    </form>
    <?php
    return;
}

$tanggalList = tanggal_ujian($uid);
$fTgl = (string)input('tgl', $tanggalList[0] ?? '');
if (in_array(date('Y-m-d'), $tanggalList, true) && !isset($_GET['tgl'])) {
    $fTgl = date('Y-m-d');
}
$jadwal = $fTgl ? jadwal_list($uid, $fTgl) : [];
$baAll = [];
foreach (rows('SELECT ba.* FROM berita_acara ba JOIN jadwal j ON j.id = ba.jadwal_id WHERE j.ujian_id = ?', [$uid]) as $b) {
    $baAll[$b['jadwal_id'] . '_' . $b['ruang_id']] = $b;
}
?>
<div class="page-head"><h1><i class="bi bi-file-earmark-text"></i> Berita Acara Pelaksanaan</h1>
  <?php if ($fTgl): ?><a href="<?= e(url('print', ['t' => 'berita_acara', 'tgl' => $fTgl])) ?>" target="_blank" class="btn btn-outline-secondary btn-sm"><i class="bi bi-printer"></i> Cetak semua tanggal ini</a><?php endif; ?></div>
<ul class="nav nav-pills mb-3 small">
  <?php foreach ($tanggalList as $t): ?><li class="nav-item"><a class="nav-link<?= $fTgl === $t ? ' active' : '' ?>" href="<?= e(url('berita_acara', ['tgl' => $t])) ?>"><?= e(nama_hari($t) . ', ' . date('d/m', strtotime($t))) ?></a></li><?php endforeach; ?>
</ul>
<?php foreach ($jadwal as $j): $ruangJ = ruang_jadwal($j); ?>
  <div class="card mb-3">
    <div class="card-header bg-white"><b><?= e($j['mapel']) ?></b> <span class="small text-muted">&middot; <?= e($j['kelas_label']) ?> &middot; Sesi <?= (int)$j['sesi'] ?> &middot; <?= jam($j['jam_mulai']) ?>-<?= jam($j['jam_selesai']) ?></span></div>
    <div class="table-responsive"><table class="table table-sm mb-0">
      <thead><tr><th>Ruang</th><th class="text-center">Seharusnya</th><th class="text-center">Hadir</th><th class="text-center">Tidak Hadir</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($ruangJ as $r): $b = $baAll[$j['id'] . '_' . $r['id']] ?? null; ?>
        <tr>
          <td><b><?= e($r['kode']) ?></b> <span class="small text-muted"><?= e($r['nama']) ?></span></td>
          <td class="text-center"><?= (int)$r['jml'] ?></td>
          <td class="text-center"><?= $b ? (int)$b['jml_hadir'] : '-' ?></td>
          <td class="text-center"><?= $b ? (int)$b['jml_tidak_hadir'] : '-' ?></td>
          <td><?= $b ? '<span class="badge text-bg-success">Sudah diisi</span>' : '<span class="badge text-bg-secondary">Belum</span>' ?></td>
          <td class="text-end text-nowrap">
            <a class="btn btn-sm btn-outline-primary" href="<?= e(url('berita_acara', ['a' => 'form', 'jadwal' => $j['id'], 'ruang' => $r['id']])) ?>"><i class="bi bi-pencil-square"></i> Isi</a>
            <a class="btn btn-sm btn-outline-secondary" target="_blank" href="<?= e(url('print', ['t' => 'berita_acara', 'jadwal' => $j['id'], 'ruang' => $r['id']])) ?>"><i class="bi bi-printer"></i></a>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$ruangJ): ?><tr><td colspan="6" class="text-muted small text-center">Belum ada pembagian ruangan.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>
<?php endforeach; ?>
<?php if (!$tanggalList): ?><div class="card"><div class="card-body text-center text-muted py-5">Belum ada jadwal ujian.</div></div><?php endif; ?>
