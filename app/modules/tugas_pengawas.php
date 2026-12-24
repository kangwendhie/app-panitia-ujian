<?php
/**
 * Penugasan pengawas per jadwal & ruang.
 */
$title = 'Tugas Pengawas';
$ua = require_ujian();
$uid = (int)$ua['id'];
$pengawasAll = rows('SELECT * FROM pengawas ORDER BY nama');
$pengawasOpt = pluck($pengawasAll, 'nama');
$tanggalList = tanggal_ujian($uid);
$fTgl = (string)input('tgl', '');
if ($fTgl !== '' && !in_array($fTgl, $tanggalList, true)) {
    $fTgl = '';
}

/** Jadwal yang bentrok waktunya (tanggal sama, jam beririsan) */
$overlap = fn(array $a, array $b): bool => $a['tanggal'] === $b['tanggal'] && $a['jam_mulai'] < $b['jam_selesai'] && $b['jam_mulai'] < $a['jam_selesai'];

if (is_post()) {
    if ($action === 'simpan') {
        $p1 = input_arr('p1');
        $p2 = input_arr('p2');
        $ruangAda = array_map('intval', array_column(rows('SELECT id FROM ruang'), 'id'));
        $valid = fn($v) => isset($pengawasOpt[(int)$v]) ? (int)$v : null; // abaikan id pengawas yang tidak ada
        $bentrok = tanpa_bentrok($uid, function () use ($p1, $p2, $uid, $ruangAda, $valid) {
            $st = db()->prepare('INSERT INTO jadwal_pengawas (jadwal_id, ruang_id, pengawas1_id, pengawas2_id) VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE pengawas1_id = VALUES(pengawas1_id), pengawas2_id = VALUES(pengawas2_id)');
            foreach ($p1 as $key => $v) {
                [$jid, $rid] = array_map('intval', explode('_', (string)$key) + [0, 0]);
                if (!in_array($rid, $ruangAda, true) || !val('SELECT id FROM jadwal WHERE id = ? AND ujian_id = ?', [$jid, $uid])) {
                    continue;
                }
                $a = $valid($v);
                $b = $valid($p2[$key] ?? 0);
                if ($a === $b) {
                    $b = null;
                }
                $st->execute([$jid, $rid, $a, $b]);
            }
        });
        if ($bentrok) {
            flash('danger', daftar_bentrok('Penugasan tidak disimpan karena ada pengawas yang bertugas di dua ruang pada waktu yang sama:', $bentrok)
                . '<small>Pilihan Anda masih ditampilkan; ganti pengawas pada kotak merah lalu simpan lagi.</small>');
            $_SESSION['tp_isian'] = ['p1' => array_map('intval', $p1), 'p2' => array_map('intval', $p2)];
        } else {
            flash('success', 'Penugasan pengawas disimpan.');
        }
        redirect(url('tugas_pengawas', ['tgl' => $fTgl]));
    }
    if ($action === 'auto') {
        $per = input_int('per_ruang', 1) === 2 ? 2 : 1;
        $timpa = (bool)input('timpa');
        $tglAuto = (string)input('tgl_auto', '');
        $pilih = array_filter(array_map('intval', input_arr('pengawas_ids')));
        $pool = array_values(array_intersect($pilih, array_map('intval', array_column($pengawasAll, 'id')))) ?: array_map('intval', array_column($pengawasAll, 'id'));
        if (!$pool) {
            flash('danger', 'Data pengawas masih kosong.');
            redirect(url('tugas_pengawas'));
        }
        $jadwal = jadwal_list($uid);
        // beban & riwayat tiap pengawas
        $beban = array_fill_keys($pool, 0);
        $ruangPernah = [];
        $sibuk = []; // pengawas_id => [jadwal,...]
        $exist = [];
        foreach (rows('SELECT jp.*, j.tanggal, j.jam_mulai, j.jam_selesai FROM jadwal_pengawas jp JOIN jadwal j ON j.id = jp.jadwal_id WHERE j.ujian_id = ?', [$uid]) as $r) {
            $exist[$r['jadwal_id'] . '_' . $r['ruang_id']] = $r;
        }
        $targets = [];
        foreach ($jadwal as $j) {
            if ($tglAuto !== '' && $j['tanggal'] !== $tglAuto) {
                // tetap catat beban dari tugas yang ada
                foreach (ruang_jadwal($j) as $r) {
                    $e = $exist[$j['id'] . '_' . $r['id']] ?? null;
                    foreach ([$e['pengawas1_id'] ?? null, $e['pengawas2_id'] ?? null] as $pid) {
                        if ($pid && isset($beban[$pid])) {
                            $beban[$pid]++;
                            $sibuk[$pid][] = $j;
                            $ruangPernah[$pid][$r['id']] = true;
                        }
                    }
                }
                continue;
            }
            foreach (ruang_jadwal($j) as $r) {
                $targets[] = [$j, $r];
                $e = $exist[$j['id'] . '_' . $r['id']] ?? null;
                if (!$timpa && $e) {
                    foreach ([$e['pengawas1_id'], $e['pengawas2_id']] as $pid) {
                        if ($pid && isset($beban[$pid])) {
                            $beban[$pid]++;
                            $sibuk[$pid][] = $j;
                            $ruangPernah[$pid][$r['id']] = true;
                        }
                    }
                }
            }
        }
        $st = db()->prepare('INSERT INTO jadwal_pengawas (jadwal_id, ruang_id, pengawas1_id, pengawas2_id) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE pengawas1_id = VALUES(pengawas1_id), pengawas2_id = VALUES(pengawas2_id)');
        $kurang = 0;
        $n = 0;
        db()->beginTransaction();
        foreach ($targets as [$j, $r]) {
            $key = $j['id'] . '_' . $r['id'];
            $e = $exist[$key] ?? null;
            $slot = $timpa || !$e ? [null, null] : [$e['pengawas1_id'], $e['pengawas2_id']];
            for ($s = 0; $s < $per; $s++) {
                if ($slot[$s]) {
                    continue;
                }
                $kandidat = [];
                foreach ($pool as $pid) {
                    if (in_array($pid, $slot, false)) {
                        continue;
                    }
                    $bentrok = false;
                    foreach ($sibuk[$pid] ?? [] as $sj) {
                        if ($overlap($sj, $j)) {
                            $bentrok = true;
                            break;
                        }
                    }
                    if (!$bentrok) {
                        // skor: beban lebih kecil & belum pernah di ruang ini lebih diutamakan
                        $kandidat[$pid] = $beban[$pid] * 10 + (isset($ruangPernah[$pid][$r['id']]) ? 5 : 0) + random_int(0, 4);
                    }
                }
                if (!$kandidat) {
                    $kurang++;
                    continue;
                }
                asort($kandidat);
                $pid = (int)array_key_first($kandidat);
                $slot[$s] = $pid;
                $beban[$pid]++;
                $sibuk[$pid][] = $j;
                $ruangPernah[$pid][$r['id']] = true;
            }
            $st->execute([$j['id'], $r['id'], $slot[0] ?: null, $slot[1] ?: null]);
            $n++;
        }
        db()->commit();
        $msg = "Penugasan otomatis selesai untuk <b>$n</b> ruang-jadwal.";
        if ($kurang) {
            flash('warning', $msg . " Terdapat <b>$kurang</b> posisi pengawas yang belum terisi karena jumlah pengawas tidak mencukupi pada waktu yang sama.");
        } else {
            flash('success', $msg);
        }
        redirect(url('tugas_pengawas', ['tgl' => $tglAuto]));
    }
    if ($action === 'reset') {
        q('DELETE jp FROM jadwal_pengawas jp JOIN jadwal j ON j.id = jp.jadwal_id WHERE j.ujian_id = ?' . ($fTgl ? ' AND j.tanggal = ?' : ''), $fTgl ? [$uid, $fTgl] : [$uid]);
        flash('success', 'Penugasan pengawas dikosongkan.');
        redirect(url('tugas_pengawas', ['tgl' => $fTgl]));
    }
}

$jadwal = jadwal_list($uid, $fTgl ?: null);
$exist = [];
foreach (rows('SELECT jp.* FROM jadwal_pengawas jp JOIN jadwal j ON j.id = jp.jadwal_id WHERE j.ujian_id = ?', [$uid]) as $r) {
    $exist[$r['jadwal_id'] . '_' . $r['ruang_id']] = $r;
}
// isian yang ditolak karena bentrok: tampilkan kembali apa adanya
$isian = $_SESSION['tp_isian'] ?? null;
unset($_SESSION['tp_isian']);
if ($isian) {
    foreach ($isian['p1'] as $k => $v) {
        $exist[$k] = ['pengawas1_id' => $v ?: null, 'pengawas2_id' => ($isian['p2'][$k] ?? 0) ?: null];
    }
}
// deteksi bentrok: pengawas di dua ruang berbeda pada waktu yang beririsan
$konflik = array_filter(konflik_ruang_pengawas($uid), fn($k) => $k['jenis'] === 'pengawas');
$bentrok = [];
foreach ($konflik as $kf) {
    foreach ($kf['sel'] as $k => $pid) {
        $bentrok[$k][$pid] = true;
    }
}
if ($isian) {
    // tandai juga bentrok pada isian yang belum tersimpan
    $tugasPer = [];
    $allJ = [];
    foreach (jadwal_list($uid) as $j) {
        $allJ[(int)$j['id']] = $j;
    }
    foreach ($exist as $k => $r) {
        [$jid, $rid] = array_map('intval', explode('_', (string)$k) + [0, 0]);
        foreach (array_unique(array_filter([(int)$r['pengawas1_id'], (int)$r['pengawas2_id']])) as $pid) {
            if (isset($allJ[$jid])) {
                $tugasPer[$pid][] = [$k, $rid, $allJ[$jid]];
            }
        }
    }
    foreach ($tugasPer as $pid => $ts) {
        for ($i = 0, $n = count($ts); $i < $n; $i++) {
            for ($k = $i + 1; $k < $n; $k++) {
                if ($ts[$i][1] !== $ts[$k][1] && $overlap($ts[$i][2], $ts[$k][2])) {
                    $bentrok[$ts[$i][0]][$pid] = true;
                    $bentrok[$ts[$k][0]][$pid] = true;
                }
            }
        }
    }
}
?>
<div class="page-head">
  <h1><i class="bi bi-person-check"></i> Tugas Pengawas</h1>
  <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#mAuto"><i class="bi bi-magic"></i> Atur Otomatis</button>
  <form method="post" action="<?= e(url('tugas_pengawas', ['a' => 'reset', 'tgl' => $fTgl])) ?>" data-confirm="Kosongkan penugasan pengawas <?= $fTgl ? 'tanggal ini' : 'semua tanggal' ?>?"><?= csrf_field() ?><button class="btn btn-outline-danger btn-sm"><i class="bi bi-eraser"></i> Kosongkan</button></form>
  <a href="<?= e(url('cetak')) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-printer"></i> Cetak</a>
</div>
<?= $isian ? '' : alert_bentrok($konflik, 'bentrok pengawas', 'Satu pengawas tidak boleh bertugas di dua ruang pada waktu yang sama.') ?>
<?php if (!$pengawasAll): ?><div class="alert alert-warning">Belum ada data pengawas. <a href="<?= e(url('pengawas', ['a' => 'form'])) ?>">Tambah pengawas</a>.</div><?php endif; ?>
<ul class="nav nav-pills mb-3 small">
  <li class="nav-item"><a class="nav-link<?= $fTgl === '' ? ' active' : '' ?>" href="<?= e(url('tugas_pengawas')) ?>">Semua tanggal</a></li>
  <?php foreach ($tanggalList as $t): ?><li class="nav-item"><a class="nav-link<?= $fTgl === $t ? ' active' : '' ?>" href="<?= e(url('tugas_pengawas', ['tgl' => $t])) ?>"><?= e(nama_hari($t) . ', ' . date('d/m', strtotime($t))) ?></a></li><?php endforeach; ?>
</ul>
<form method="post" action="<?= e(url('tugas_pengawas', ['a' => 'simpan', 'tgl' => $fTgl])) ?>"><?= csrf_field() ?>
<?php $adaRuang = false; foreach ($jadwal as $j): $ruangJ = ruang_jadwal($j); ?>
  <div class="card mb-3">
    <div class="card-header bg-white d-flex flex-wrap gap-2 justify-content-between">
      <div><b><?= e($j['mapel']) ?></b> <span class="text-muted small">&middot; <?= e($j['kelas_label']) ?></span></div>
      <div class="small text-muted"><?= e(tgl_indo($j['tanggal'], true)) ?> &middot; Sesi <?= (int)$j['sesi'] ?> &middot; <?= jam($j['jam_mulai']) ?>-<?= jam($j['jam_selesai']) ?></div>
    </div>
    <div class="card-body p-0"><div class="table-responsive">
      <table class="table table-sm mb-0">
        <thead><tr><th style="width:200px">Ruang</th><th style="width:80px" class="text-center">Peserta</th><th>Pengawas 1</th><th>Pengawas 2 (opsional)</th></tr></thead>
        <tbody>
        <?php foreach ($ruangJ as $r): $adaRuang = true; $k = $j['id'] . '_' . $r['id']; $e = $exist[$k] ?? []; ?>
          <tr>
            <td><b><?= e($r['kode']) ?></b> <span class="small text-muted"><?= e($r['nama']) ?></span></td>
            <td class="text-center"><?= (int)$r['jml'] ?></td>
            <td><select name="p1[<?= $k ?>]" class="form-select form-select-sm<?= !empty($bentrok[$k][$e['pengawas1_id'] ?? 0]) ? ' is-invalid' : '' ?>"><?= options($pengawasOpt, $e['pengawas1_id'] ?? '', '-') ?></select></td>
            <td><select name="p2[<?= $k ?>]" class="form-select form-select-sm<?= !empty($bentrok[$k][$e['pengawas2_id'] ?? 0]) ? ' is-invalid' : '' ?>"><?= options($pengawasOpt, $e['pengawas2_id'] ?? '', '-') ?></select></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$ruangJ): ?><tr><td colspan="4" class="text-muted small text-center py-3">Belum ada peserta jadwal ini yang ditempatkan di ruang. Lakukan <a href="<?= e(url('penempatan')) ?>">pembagian ruangan</a> terlebih dahulu.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div></div>
  </div>
<?php endforeach; ?>
<?php if (!$jadwal): ?><div class="card"><div class="card-body text-center text-muted py-5">Belum ada jadwal. <a href="<?= e(url('jadwal', ['a' => 'form'])) ?>">Tambah jadwal</a>.</div></div><?php endif; ?>
<?php if ($adaRuang): ?>
  <div class="position-sticky bottom-0 bg-white border rounded p-2 shadow-sm d-flex gap-2 align-items-center">
    <button class="btn btn-primary"><i class="bi bi-save"></i> Simpan Penugasan</button>
    <?php if ($bentrok): ?><span class="text-danger small"><i class="bi bi-exclamation-triangle"></i> Kotak merah: pengawas bertugas di dua ruang pada waktu yang sama.</span><?php endif; ?>
  </div>
<?php endif; ?>
</form>

<div class="modal fade" id="mAuto" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
  <form method="post" action="<?= e(url('tugas_pengawas', ['a' => 'auto'])) ?>"><?= csrf_field() ?>
    <div class="modal-header"><h5 class="modal-title">Atur Pengawas Otomatis</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body small">
      <p>Pengawas dibagi merata: yang tugasnya paling sedikit didahulukan, tidak bertugas di dua ruang pada waktu bersamaan, dan sebisa mungkin tidak mengawasi ruang yang sama berulang kali.</p>
      <div class="row g-2 mb-2">
        <div class="col-6"><label class="form-label">Pengawas per ruang</label><select name="per_ruang" class="form-select form-select-sm"><?= options([1 => '1 orang', 2 => '2 orang']) ?></select></div>
        <div class="col-6"><label class="form-label">Tanggal</label><select name="tgl_auto" class="form-select form-select-sm"><?= options(array_combine($tanggalList, array_map(fn($t) => tgl_indo($t, true), $tanggalList)) ?: [], $fTgl, 'Semua tanggal') ?></select></div>
      </div>
      <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="timpa" value="1" id="tm"><label class="form-check-label" for="tm">Timpa penugasan yang sudah ada</label></div>
      <label class="form-label">Pengawas yang diikutkan (kosongkan = semua)</label>
      <div class="checklist">
        <label class="d-block border-bottom mb-1"><input type="checkbox" class="form-check-input" data-check-all=".cb-pg"> semua</label>
        <?php foreach ($pengawasAll as $p): ?><label class="d-block"><input type="checkbox" class="form-check-input cb-pg" name="pengawas_ids[]" value="<?= (int)$p['id'] ?>"> <?= e($p['nama']) ?></label><?php endforeach; ?>
      </div>
    </div>
    <div class="modal-footer"><button class="btn btn-primary"><i class="bi bi-magic"></i> Proses</button></div>
  </form>
</div></div></div>
