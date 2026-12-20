<?php
/**
 * Kartu status satu ruang pada satu jadwal: token + daftar peserta & status buka soal.
 * Dipakai oleh portal pengawas dan halaman Pantau Ujian (panitia).
 *
 * @param string $aksiToken  URL form POST untuk membuat/mengganti token
 * @param string $aksiReset  URL form POST untuk mereset akses peserta
 */
function tampil_ruang(array $j, array $r, string $oleh, string $aksiToken, string $aksiReset, bool $lipat = false): void
{
    $st = jadwal_status($j);
    $t = token_aktif($j, (int)$r['id'], $oleh);
    $berlaku = token_masih_berlaku($t);
    $peserta = status_ruang($j, (int)$r['id']);
    $buka = count(array_filter($peserta, fn($p) => $p['akses']));
    $pengawas = pengawas_tugas((int)$j['id'], (int)$r['id']);
    $cid = 'r' . $j['id'] . '_' . $r['id'];
    ?>
    <div class="card mb-3">
      <div class="card-header bg-white d-flex flex-wrap gap-2 align-items-center">
        <div class="me-auto">
          <b>Ruang <?= e($r['kode']) ?></b> <span class="text-muted small"><?= e($r['nama']) ?></span><br>
          <span class="small"><?= e($j['mapel']) ?> &middot; Sesi <?= (int)$j['sesi'] ?> &middot; <?= jam($j['jam_mulai']) ?>-<?= jam($j['jam_selesai']) ?></span>
          <?php if ($pengawas): ?><span class="small text-muted">&middot; <?= e(implode(', ', array_column($pengawas, 'nama'))) ?></span><?php endif; ?>
        </div>
        <?= $j['soal_rilis'] ? '<span class="badge text-bg-success"><i class="bi bi-send-check"></i> Soal didistribusikan</span>' : '<span class="badge text-bg-warning"><i class="bi bi-hourglass"></i> Soal belum didistribusikan</span>' ?>
        <span class="badge text-bg-<?= $st === 'berlangsung' ? 'primary' : 'secondary' ?>"><?= $st === 'berlangsung' ? 'Berlangsung' : ($st === 'belum' ? 'Belum dimulai' : 'Selesai') ?></span>
      </div>
      <div class="card-body">
        <div class="d-flex flex-wrap gap-3 align-items-center mb-3">
          <div>
            <div class="small text-muted mb-1">Token ruang ini</div>
            <?php if ($t && $berlaku): ?>
              <span class="token-box"><?= e($t['token']) ?></span>
            <?php else: ?>
              <span class="token-box text-muted">------</span>
            <?php endif; ?>
          </div>
          <div class="small">
            <?php if ($t && $berlaku): ?>
              Dibuat <?= e(date('H:i', strtotime($t['dibuat_at']))) ?><?= $t['dibuat_oleh'] ? ' oleh ' . e($t['dibuat_oleh']) : '' ?><br>
              Berlaku sampai <b><?= e(date('d/m H:i', strtotime($t['berlaku_sampai']))) ?></b>
            <?php elseif ($t): ?>
              <span class="text-danger">Token sudah kedaluwarsa.</span>
            <?php else: ?>
              <span class="text-muted">Belum ada token.</span>
            <?php endif; ?>
            <?php if ($st !== 'selesai'): ?>
              <form method="post" action="<?= e($aksiToken) ?>" class="mt-2" <?= $t && $berlaku ? 'data-confirm="Ganti token? Peserta yang sudah membuka soal tidak terpengaruh."' : '' ?>><?= csrf_field() ?>
                <input type="hidden" name="jadwal_id" value="<?= (int)$j['id'] ?>"><input type="hidden" name="ruang_id" value="<?= (int)$r['id'] ?>">
                <button class="btn btn-sm btn-<?= $t && $berlaku ? 'outline-primary' : 'primary' ?>"><i class="bi bi-key"></i> <?= $t && $berlaku ? 'Ganti token' : 'Buat token' ?></button>
              </form>
            <?php endif; ?>
          </div>
          <div class="ms-auto text-end">
            <div class="fs-4 fw-bold"><?= $buka ?> / <?= count($peserta) ?></div>
            <div class="small text-muted">peserta sudah membuka soal</div>
          </div>
        </div>
        <button class="btn btn-sm btn-light border mb-2" type="button" data-bs-toggle="collapse" data-bs-target="#<?= $cid ?>"><i class="bi bi-people"></i> Daftar peserta</button>
        <div class="collapse<?= $lipat ? '' : ' show' ?>" id="<?= $cid ?>">
          <div class="table-responsive"><table class="table table-sm mb-0 align-middle">
            <thead><tr><th>Kursi</th><th>No. Peserta</th><th>Nama</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($peserta as $p): ?>
              <tr>
                <td><?= e($p['no_kursi']) ?></td>
                <td><?= e($p['nomor_peserta']) ?></td>
                <td><?= e($p['nama']) ?></td>
                <td class="small"><?php if ($p['akses']): ?><span class="text-success"><i class="bi bi-check-circle-fill"></i> Membuka soal <?= e(date('H:i', strtotime($p['akses']['dibuka_at']))) ?></span>
                  <?php elseif ($p['last_login'] && substr((string)$p['last_login'], 0, 10) === $j['tanggal']): ?><span class="text-primary"><i class="bi bi-person-check"></i> Sudah login</span>
                  <?php else: ?><span class="text-muted">Belum</span><?php endif; ?></td>
                <td class="text-end"><?php if ($p['akses'] && $st !== 'selesai'): ?>
                  <form method="post" action="<?= e($aksiReset) ?>" class="d-inline" data-confirm="Reset akses <?= e($p['nama']) ?>? Peserta harus memasukkan token lagi."><?= csrf_field() ?>
                    <input type="hidden" name="jadwal_id" value="<?= (int)$j['id'] ?>"><input type="hidden" name="ruang_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="peserta_id" value="<?= (int)$p['id'] ?>">
                    <button class="btn btn-sm btn-outline-secondary py-0" title="Reset akses"><i class="bi bi-arrow-counterclockwise"></i></button></form>
                <?php endif; ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table></div>
        </div>
      </div>
    </div>
    <?php
}

/**
 * Proses aksi token/reset yang sudah diverifikasi haknya.
 * Mengembalikan pesan untuk flash.
 */
function proses_aksi_ruang(string $aksi, array $j, int $ruangId, string $oleh): array
{
    if ($aksi === 'token') {
        if (jadwal_status($j) === 'selesai') {
            return ['warning', 'Ujian sudah selesai.'];
        }
        $t = token_buat((int)$j['id'], $ruangId, $oleh);
        return ['success', 'Token baru: <b class="font-monospace">' . e($t['token']) . '</b>'];
    }
    if ($aksi === 'reset') {
        $pid = input_int('peserta_id');
        $ada = array_filter(peserta_jadwal_ruang($j, $ruangId), fn($p) => (int)$p['id'] === $pid);
        if ($ada) {
            q('DELETE FROM akses_soal WHERE jadwal_id = ? AND peserta_id = ?', [$j['id'], $pid]);
            db_update('peserta', ['sesi_login' => null], 'id = ?', [$pid]);
            return ['success', 'Akses peserta direset. Peserta perlu login dan memasukkan token kembali.'];
        }
    }
    return ['danger', 'Aksi tidak valid.'];
}
