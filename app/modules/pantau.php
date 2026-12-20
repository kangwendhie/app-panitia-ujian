<?php
/**
 * Pantau ujian & token (panitia): token tiap ruang dan status peserta membuka soal.
 */
require_once APP_ROOT . '/app/portal/ruang.php';

$title = 'Pantau & Token';
$ua = require_ujian();
$uid = (int)$ua['id'];
$tanggalList = tanggal_ujian($uid);
$fTgl = (string)input('tgl', '');
if (!in_array($fTgl, $tanggalList, true)) {
    $fTgl = in_array(date('Y-m-d'), $tanggalList, true) ? date('Y-m-d') : ($tanggalList[0] ?? '');
}
$fJadwal = input_int('jadwal');
$oleh = 'Panitia: ' . $user['nama'];

$ambil = function (int $jid) use ($uid): ?array {
    $j = $jid ? jadwal_get($jid) : null;
    return $j && (int)$j['ujian_id'] === $uid ? $j : null;
};

if (is_post()) {
    $j = $ambil(input_int('jadwal_id'));
    $back = url('pantau', array_filter(['tgl' => $j['tanggal'] ?? $fTgl, 'jadwal' => (input_int('kembali_jadwal') ?: (int)($_GET['jadwal'] ?? 0)) ?: null]));
    if (!$j) {
        flash('danger', 'Jadwal tidak ditemukan.');
        redirect($back);
    }
    $ruangIds = array_map('intval', array_column(ruang_jadwal($j), 'id'));
    if ($action === 'token_semua') {
        if (jadwal_status($j) === 'selesai') {
            flash('warning', 'Ujian sudah selesai.');
        } else {
            $ganti = input_int('ganti') === 1;
            $n = 0;
            foreach ($ruangIds as $rid) {
                if ($ganti || !token_masih_berlaku(token_get((int)$j['id'], $rid))) {
                    token_buat((int)$j['id'], $rid, $oleh);
                    $n++;
                }
            }
            flash('success', $n ? "Token dibuat untuk $n ruang." : 'Semua ruang sudah memiliki token yang berlaku.');
        }
        redirect($back);
    }
    if (in_array($action, ['token', 'reset'], true)) {
        $rid = input_int('ruang_id');
        if (!in_array($rid, $ruangIds, true)) {
            flash('danger', 'Ruang tidak dipakai pada jadwal tersebut.');
        } else {
            [$type, $msg] = proses_aksi_ruang($action, $j, $rid, $oleh);
            flash($type, $msg);
        }
        redirect($back);
    }
}

$jadwal = $fTgl ? jadwal_list($uid, $fTgl) : [];
$aktif = null;
foreach ($jadwal as $j) {
    if ((int)$j['id'] === $fJadwal) {
        $aktif = $j;
    }
}
?>
<div class="page-head">
  <h1><i class="bi bi-display"></i> Pantau Ujian &amp; Token</h1>
  <div class="d-flex gap-2">
    <?php if ($fTgl): ?><a class="btn btn-sm btn-outline-secondary" target="_blank" href="<?= e(url('print', ['t' => 'token', 'tgl' => $fTgl, 'jadwal' => $aktif['id'] ?? null])) ?>"><i class="bi bi-printer"></i> Cetak slip token</a><?php endif; ?>
    <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('pantau', array_filter(['tgl' => $fTgl, 'jadwal' => $fJadwal ?: null]))) ?>"><i class="bi bi-arrow-clockwise"></i> Muat ulang</a>
  </div>
</div>
<div class="alert alert-light border small">
  <i class="bi bi-info-circle"></i> Peserta membuka naskah soal di <b><?= e(base_url()) ?>peserta.php</b> dan pengawas melihat token ruangnya di <b><?= e(base_url()) ?>pengawas.php</b>.
  Naskah hanya dapat dibuka bila soal sudah <b>didistribusikan</b> (menu Unggah Soal), ujian sedang berlangsung, dan peserta memasukkan token ruangnya.
</div>
<form class="row g-2 mb-3" method="get">
  <input type="hidden" name="p" value="pantau">
  <div class="col-auto"><select name="tgl" class="form-select form-select-sm" onchange="this.form.jadwal.value='';this.form.submit()"><?= options(array_combine($tanggalList, array_map(fn($t) => tgl_indo($t, true), $tanggalList)) ?: [], $fTgl) ?></select></div>
  <div class="col-auto"><select name="jadwal" class="form-select form-select-sm" onchange="this.form.submit()">
    <option value="">Ringkasan semua jadwal</option>
    <?php foreach ($jadwal as $j): ?><option value="<?= (int)$j['id'] ?>"<?= (int)$j['id'] === $fJadwal ? ' selected' : '' ?>>Sesi <?= (int)$j['sesi'] ?> &middot; <?= e($j['mapel']) ?></option><?php endforeach; ?>
  </select></div>
</form>

<?php if (!$aktif): ?>
  <?php foreach ($jadwal as $j):
      $st = jadwal_status($j);
      [$m, $s] = jadwal_jendela($j);
      $rr = ruang_jadwal($j);
      $nTok = 0;
      foreach ($rr as $r) {
          $nTok += token_masih_berlaku(token_get((int)$j['id'], (int)$r['id'])) ? 1 : 0;
      }
      $nPes = array_sum(array_column($rr, 'jml'));
      $nBuka = (int)val('SELECT COUNT(*) FROM akses_soal WHERE jadwal_id = ?', [$j['id']]);
  ?>
    <div class="card mb-3"><div class="card-body d-flex flex-wrap gap-3 align-items-center">
      <div class="me-auto">
        <div class="fw-semibold"><?= e($j['mapel']) ?> <span class="text-muted small">&middot; <?= e(kelas_label(array_map('intval', array_column(rows('SELECT kelas_id FROM jadwal_kelas WHERE jadwal_id = ?', [$j['id']]), 'kelas_id')))) ?></span></div>
        <div class="small text-muted">Sesi <?= (int)$j['sesi'] ?>, <?= jam($j['jam_mulai']) ?>-<?= jam($j['jam_selesai']) ?> &middot; soal dapat dibuka <?= date('H:i', $m) ?>-<?= date('H:i', $s) ?></div>
        <div class="mt-1">
          <?= $j['soal_rilis'] ? '<span class="badge text-bg-success"><i class="bi bi-send-check"></i> Didistribusikan</span>' : ($j['soal_kunci'] ? '<span class="badge text-bg-warning">Final, belum didistribusikan</span>' : '<span class="badge text-bg-secondary">Soal belum final</span>') ?>
          <span class="badge text-bg-<?= $st === 'berlangsung' ? 'primary' : 'light border' ?>"><?= $st === 'berlangsung' ? 'Berlangsung' : ($st === 'belum' ? 'Belum dimulai' : 'Selesai') ?></span>
        </div>
      </div>
      <div class="text-center px-2"><div class="fs-5 fw-bold"><?= $nTok ?> / <?= count($rr) ?></div><div class="small text-muted">ruang bertoken</div></div>
      <div class="text-center px-2"><div class="fs-5 fw-bold"><?= $nBuka ?> / <?= $nPes ?></div><div class="small text-muted">membuka soal</div></div>
      <div class="d-flex gap-2">
        <?php if ($st !== 'selesai' && $rr): ?>
          <form method="post" action="<?= e(url('pantau', ['a' => 'token_semua'])) ?>"><?= csrf_field() ?><input type="hidden" name="jadwal_id" value="<?= (int)$j['id'] ?>"><button class="btn btn-sm btn-outline-primary"><i class="bi bi-key"></i> Buat token semua ruang</button></form>
        <?php endif; ?>
        <a class="btn btn-sm btn-primary" href="<?= e(url('pantau', ['tgl' => $fTgl, 'jadwal' => $j['id']])) ?>"><i class="bi bi-eye"></i> Detail ruang</a>
      </div>
    </div></div>
  <?php endforeach; ?>
  <?php if (!$jadwal): ?><div class="card"><div class="card-body text-center text-muted py-5">Belum ada jadwal ujian.</div></div><?php endif; ?>
<?php else: ?>
  <div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
    <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('pantau', ['tgl' => $fTgl])) ?>"><i class="bi bi-arrow-left"></i> Ringkasan</a>
    <?php if (jadwal_status($aktif) !== 'selesai'): ?>
      <form method="post" action="<?= e(url('pantau', ['a' => 'token_semua'])) ?>" class="d-inline"><?= csrf_field() ?><input type="hidden" name="jadwal_id" value="<?= (int)$aktif['id'] ?>"><input type="hidden" name="kembali_jadwal" value="<?= (int)$aktif['id'] ?>"><button class="btn btn-sm btn-outline-primary"><i class="bi bi-key"></i> Buat token ruang yang belum</button></form>
      <form method="post" action="<?= e(url('pantau', ['a' => 'token_semua'])) ?>" class="d-inline" data-confirm="Ganti token semua ruang? Pengawas harus menyampaikan token baru."><?= csrf_field() ?><input type="hidden" name="jadwal_id" value="<?= (int)$aktif['id'] ?>"><input type="hidden" name="kembali_jadwal" value="<?= (int)$aktif['id'] ?>"><input type="hidden" name="ganti" value="1"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-arrow-repeat"></i> Ganti semua token</button></form>
    <?php endif; ?>
    <?php if (!$aktif['soal_rilis']): ?><a class="btn btn-sm btn-warning ms-auto" href="<?= e(url('soal', ['a' => 'kelola', 'id' => $aktif['id']])) ?>"><i class="bi bi-send"></i> Soal belum didistribusikan &mdash; atur</a><?php endif; ?>
  </div>
  <?php
  $aksiToken = url('pantau', ['a' => 'token', 'jadwal' => $aktif['id']]);
  $aksiReset = url('pantau', ['a' => 'reset', 'jadwal' => $aktif['id']]);
  foreach (ruang_jadwal($aktif) as $r) {
      tampil_ruang($aktif, $r, $oleh, $aksiToken, $aksiReset, true);
  }
  if (!ruang_jadwal($aktif)): ?><div class="card"><div class="card-body text-muted">Belum ada peserta yang ditempatkan untuk jadwal ini.</div></div><?php endif; ?>
<?php endif; ?>
<script>setTimeout(function () { if (!document.querySelector('input:focus,select:focus,.modal.show')) location.reload(); }, 60000);</script>
