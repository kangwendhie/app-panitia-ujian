<?php
/**
 * Pembagian ruangan (penempatan peserta ke ruang & nomor kursi).
 */
$title = 'Pembagian Ruangan';
$ua = require_ujian();
$uid = (int)$ua['id'];
$kelasAll = kelas_all();
$ruangAll = rows('SELECT * FROM ruang');
natsort_by($ruangAll, 'kode');
$ruangIdAll = array_map('intval', array_column($ruangAll, 'id'));

if (is_post()) {
    switch ($action) {
        case 'auto':
            $kelasIds = array_values(array_filter(array_map('intval', input_arr('kelas_ids'))));
            $ruangIds = array_values(array_intersect(array_map('intval', input_arr('ruang_ids')), $ruangIdAll));
            $mode = (string)input('mode', 'kelas');
            $pakaiSesi = (bool)input('pakai_sesi');
            $maxSesi = min(20, max(1, input_int('max_sesi', 1)));
            if (!$kelasIds || !$ruangIds) {
                flash('danger', 'Pilih minimal satu ' . strtolower(L('kelas')) . ' dan satu ruangan.');
                redirect(url('penempatan', ['a' => 'auto']));
            }
            $order = match ($mode) {
                'nomor' => 'p.nomor_peserta, p.nama',
                'nama'  => 'p.nama',
                default => 'k.tingkat + 0, k.tingkat, k.nama, p.nomor_peserta, p.nama',
            };
            $peserta = rows('SELECT p.id, p.kelas_id FROM peserta p LEFT JOIN kelas k ON k.id = p.kelas_id WHERE p.kelas_id IN (' . in_ph($kelasIds) . ") ORDER BY $order", $kelasIds);
            if ($mode === 'acak') {
                shuffle($peserta);
            } elseif ($mode === 'silang') {
                // selang-seling antar kelas agar peserta yang berdekatan berbeda kelas
                $grp = [];
                foreach ($peserta as $p) {
                    $grp[$p['kelas_id']][] = $p;
                }
                $grp = array_values($grp);
                $peserta = [];
                for ($i = 0, $max = max(array_map('count', $grp ?: [[]])); $i < $max; $i++) {
                    foreach ($grp as $g) {
                        if (isset($g[$i])) {
                            $peserta[] = $g[$i];
                        }
                    }
                }
            }
            $ruangSel = array_values(array_filter($ruangAll, fn($r) => in_array((int)$r['id'], $ruangIds, true)));
            // urutkan ruang sesuai urutan kode
            db()->beginTransaction();
            $pids = array_column($peserta, 'id');
            if ($pids) {
                q('DELETE FROM penempatan WHERE ujian_id = ? AND peserta_id IN (' . in_ph($pids) . ')', array_merge([$uid], $pids));
            }
            // hitung kursi yang sudah terisi per (ruang, sesi)
            $occ = [];
            $lastSeat = [];
            foreach (rows('SELECT ruang_id, sesi, COUNT(*) n, MAX(no_kursi) mx FROM penempatan WHERE ujian_id = ? GROUP BY ruang_id, sesi', [$uid]) as $o) {
                $occ[(int)$o['ruang_id']][$o['sesi'] === null ? 0 : (int)$o['sesi']] = (int)$o['n'];
                $lastSeat[(int)$o['ruang_id']][$o['sesi'] === null ? 0 : (int)$o['sesi']] = (int)$o['mx'];
            }
            $used = function (int $rid, int $s) use (&$occ): int {
                // sesi 0 = tanpa sesi (menempati semua sesi)
                $o = $occ[$rid] ?? [];
                $tanpaSesi = $o[0] ?? 0;
                unset($o[0]);
                return $tanpaSesi + ($s === 0 ? (int)max($o ?: [0]) : ($o[$s] ?? 0));
            };
            $seat = function (int $rid, int $s) use (&$lastSeat): int {
                $l = $lastSeat[$rid] ?? [];
                return $s === 0 ? (int)max($l ?: [0]) : max((int)($l[0] ?? 0), (int)($l[$s] ?? 0));
            };
            $ins = db()->prepare('INSERT INTO penempatan (ujian_id, peserta_id, ruang_id, no_kursi, sesi) VALUES (?, ?, ?, ?, ?)');
            $idx = 0;
            $n = count($peserta);
            $sesiList = $pakaiSesi ? range(1, $maxSesi) : [0];
            foreach ($sesiList as $s) {
                foreach ($ruangSel as $r) {
                    $rid = (int)$r['id'];
                    $sisa = (int)$r['kapasitas'] - $used($rid, $s);
                    while ($sisa > 0 && $idx < $n) {
                        $no = $seat($rid, $s) + 1;
                        $ins->execute([$uid, $peserta[$idx]['id'], $rid, $no, $s ?: null]);
                        $occ[$rid][$s] = ($occ[$rid][$s] ?? 0) + 1;
                        $lastSeat[$rid][$s] = $no;
                        $sisa--;
                        $idx++;
                    }
                }
            }
            db()->commit();
            $msg = "<b>$idx</b> dari <b>$n</b> peserta berhasil ditempatkan.";
            if ($idx < $n) {
                flash('warning', $msg . ' <b>' . ($n - $idx) . '</b> peserta belum mendapat ruang karena kapasitas tidak cukup. Tambahkan ruangan, naikkan kapasitas, atau gunakan pembagian sesi.');
            } else {
                flash('success', $msg);
            }
            redirect(url('penempatan'));
            // no break
        case 'tambah':
            $rid = input_int('ruang_id');
            $sesi = min(255, max(0, input_int('sesi'))) ?: null;
            $ids = array_filter(array_map('intval', input_arr('ids')));
            if (!in_array($rid, $ruangIdAll, true)) {
                flash('danger', 'Ruang tidak ditemukan.');
                redirect(url('penempatan'));
            }
            // hanya peserta yang ada
            $ids = $ids ? array_map('intval', array_column(rows('SELECT id FROM peserta WHERE id IN (' . in_ph($ids) . ')', array_values($ids)), 'id')) : [];
            $mx = (int)val('SELECT COALESCE(MAX(no_kursi), 0) FROM penempatan WHERE ujian_id = ? AND ruang_id = ?' . ($sesi ? ' AND (sesi IS NULL OR sesi = ?)' : ''), $sesi ? [$uid, $rid, $sesi] : [$uid, $rid]);
            $bentrok = tanpa_bentrok($uid, function () use ($ids, $uid, $rid, $sesi, &$mx) {
                foreach ($ids as $pid) {
                    q('INSERT INTO penempatan (ujian_id, peserta_id, ruang_id, no_kursi, sesi) VALUES (?, ?, ?, ?, ?)
                       ON DUPLICATE KEY UPDATE ruang_id = VALUES(ruang_id), no_kursi = VALUES(no_kursi), sesi = VALUES(sesi)', [$uid, $pid, $rid, ++$mx, $sesi]);
                }
            });
            if ($bentrok) {
                flash('danger', daftar_bentrok('Peserta tidak ditambahkan karena menimbulkan bentrok ruangan:', $bentrok));
            } else {
                flash('success', count($ids) . ' peserta ditambahkan ke ruang.');
            }
            redirect(url('penempatan', ['a' => 'ruang', 'id' => $rid]));
            // no break
        case 'simpan_ruang':
            $rid = input_int('ruang_id');
            $bentrok = tanpa_bentrok($uid, function () use ($uid, $rid, $ruangIdAll) {
                foreach (input_arr('kursi') as $pnId => $no) {
                    $sesi = $_POST['sesi'][$pnId] ?? '';
                    $pindah = (int)($_POST['pindah'][$pnId] ?? 0);
                    if ($pindah && !in_array($pindah, $ruangIdAll, true)) {
                        $pindah = 0;
                    }
                    db_update('penempatan', [
                        'no_kursi' => min(9999, max(0, (int)$no)) ?: null,
                        'sesi'     => $sesi === '' ? null : min(255, max(1, (int)$sesi)),
                        'ruang_id' => $pindah ?: $rid,
                    ], 'id = ? AND ujian_id = ?', [(int)$pnId, $uid]);
                }
            });
            if ($bentrok) {
                flash('danger', daftar_bentrok('Perubahan tidak disimpan karena menimbulkan bentrok ruangan:', $bentrok));
            } else {
                flash('success', 'Perubahan disimpan.');
            }
            redirect(url('penempatan', ['a' => 'ruang', 'id' => $rid]));
            // no break
        case 'keluarkan':
            $rid = input_int('ruang_id');
            $single = input_int('pn_id');
            $ids = array_filter(array_map('intval', $single ? [$single] : input_arr('pn_ids')));
            if ($ids) {
                q('DELETE FROM penempatan WHERE ujian_id = ? AND id IN (' . in_ph($ids) . ')', array_merge([$uid], $ids));
                flash('success', count($ids) . ' peserta dikeluarkan dari ruang.');
            }
            redirect(url('penempatan', ['a' => 'ruang', 'id' => $rid]));
            // no break
        case 'urut_ulang':
            $rid = input_int('ruang_id');
            $by = input('by', 'kursi') === 'nomor' ? 'p.nomor_peserta, p.nama' : 'pn.no_kursi, p.nomor_peserta';
            $list = rows("SELECT pn.id, pn.sesi FROM penempatan pn JOIN peserta p ON p.id = pn.peserta_id WHERE pn.ujian_id = ? AND pn.ruang_id = ? ORDER BY pn.sesi, $by", [$uid, $rid]);
            $c = [];
            foreach ($list as $r) {
                $k = (string)$r['sesi'];
                $c[$k] = ($c[$k] ?? 0) + 1;
                db_update('penempatan', ['no_kursi' => $c[$k]], 'id = ?', [$r['id']]);
            }
            flash('success', 'Nomor kursi telah diurutkan ulang.');
            redirect(url('penempatan', ['a' => 'ruang', 'id' => $rid]));
            // no break
        case 'reset':
            $kelasIds = array_filter(array_map('intval', input_arr('kelas_ids')));
            if ($kelasIds) {
                q('DELETE pn FROM penempatan pn JOIN peserta p ON p.id = pn.peserta_id WHERE pn.ujian_id = ? AND p.kelas_id IN (' . in_ph($kelasIds) . ')', array_merge([$uid], $kelasIds));
            } else {
                q('DELETE FROM penempatan WHERE ujian_id = ?', [$uid]);
            }
            flash('success', 'Pembagian ruangan telah dikosongkan.');
            redirect(url('penempatan'));
    }
}

/* ------------------------------------------------------------ form otomatis */
if ($action === 'auto') {
    $title = 'Pembagian Ruangan Otomatis';
    $belum = [];
    foreach (rows('SELECT p.kelas_id, COUNT(*) total, SUM(pn.id IS NOT NULL) sudah FROM peserta p LEFT JOIN penempatan pn ON pn.peserta_id = p.id AND pn.ujian_id = ? GROUP BY p.kelas_id', [$uid]) as $r) {
        $belum[(int)$r['kelas_id']] = $r;
    }
    $isi = [];
    foreach (rows('SELECT ruang_id, COUNT(*) n FROM penempatan WHERE ujian_id = ? GROUP BY ruang_id', [$uid]) as $r) {
        $isi[(int)$r['ruang_id']] = (int)$r['n'];
    }
    $tingkatList = array_values(array_unique(array_filter(array_map(fn($k) => (string)$k['tingkat'], $kelasAll), 'strlen')));
    ?>
    <div class="page-head"><h1><i class="bi bi-magic"></i> Pembagian Ruangan Otomatis</h1><a href="<?= e(url('penempatan')) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Kembali</a></div>
    <form method="post" action="<?= e(url('penempatan', ['a' => 'auto'])) ?>" data-confirm="Proses pembagian ruangan? Penempatan lama untuk peserta pada <?= e(strtolower(L('kelas'))) ?> terpilih akan diganti."><?= csrf_field() ?>
    <div class="row g-3">
      <div class="col-lg-6"><div class="card h-100"><div class="card-body">
        <h6>1. Pilih <?= e(L('kelas')) ?> peserta</h6>
        <div class="mb-2 small">Pilih cepat:
          <?php foreach ($tingkatList as $t): ?><button class="btn btn-sm btn-outline-secondary py-0" data-pick-tingkat="<?= e($t) ?>" data-target=".kelas-cb"><?= e(L('tingkat') . ' ' . $t) ?></button> <?php endforeach; ?>
          <label class="ms-2"><input type="checkbox" class="form-check-input" data-check-all=".kelas-cb"> semua</label></div>
        <div class="checklist" style="max-height:380px">
          <?php foreach ($kelasAll as $kid => $k): $b = $belum[$kid] ?? ['total' => 0, 'sudah' => 0]; ?>
            <div class="form-check d-flex justify-content-between"><div><input class="form-check-input kelas-cb" type="checkbox" name="kelas_ids[]" value="<?= $kid ?>" data-tingkat="<?= e($k['tingkat']) ?>" id="k<?= $kid ?>"><label class="form-check-label" for="k<?= $kid ?>"><?= e($k['nama']) ?></label></div>
              <small class="text-muted"><?= (int)$b['total'] ?> peserta<?= (int)$b['sudah'] ? ', ' . (int)$b['sudah'] . ' sudah ditempatkan' : '' ?></small></div>
          <?php endforeach; ?>
        </div>
      </div></div></div>
      <div class="col-lg-6"><div class="card h-100"><div class="card-body">
        <h6>2. Pilih ruangan (diisi berurutan sesuai kode)</h6>
        <div class="mb-2 small"><label><input type="checkbox" class="form-check-input" data-check-all=".ruang-cb"> semua ruang</label></div>
        <div class="checklist" style="max-height:380px">
          <?php foreach ($ruangAll as $r): ?>
            <div class="form-check d-flex justify-content-between"><div><input class="form-check-input ruang-cb" type="checkbox" name="ruang_ids[]" value="<?= (int)$r['id'] ?>" id="r<?= (int)$r['id'] ?>"><label class="form-check-label" for="r<?= (int)$r['id'] ?>"><?= e($r['kode'] . ' - ' . $r['nama']) ?></label></div>
              <small class="text-muted">kapasitas <?= (int)$r['kapasitas'] ?><?= !empty($isi[$r['id']]) ? ', terisi ' . $isi[$r['id']] : '' ?></small></div>
          <?php endforeach; ?>
          <?php if (!$ruangAll): ?><div class="text-muted small">Belum ada data ruangan. <a href="<?= e(url('ruang', ['a' => 'form'])) ?>">Tambah ruangan</a></div><?php endif; ?>
        </div>
      </div></div></div>
      <div class="col-12"><div class="card"><div class="card-body">
        <h6>3. Aturan pembagian</h6>
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label small">Urutan peserta</label>
            <?php foreach ([
                'kelas'  => 'Per ' . strtolower(L('kelas')) . ' (urut nomor peserta/nama)',
                'silang' => 'Silang antar ' . strtolower(L('kelas')) . ' — peserta yang duduk berdekatan berbeda ' . strtolower(L('kelas')),
                'nomor'  => 'Urut nomor peserta',
                'nama'   => 'Urut abjad nama',
                'acak'   => 'Acak',
            ] as $k => $v): ?>
              <div class="form-check"><input class="form-check-input" type="radio" name="mode" value="<?= $k ?>" id="m<?= $k ?>" <?= $k === 'kelas' ? 'checked' : '' ?>><label class="form-check-label small" for="m<?= $k ?>"><?= e($v) ?></label></div>
            <?php endforeach; ?>
          </div>
          <div class="col-md-6">
            <div class="form-check"><input class="form-check-input" type="checkbox" name="pakai_sesi" value="1" id="ps" onchange="document.getElementById('ms').disabled=!this.checked"><label class="form-check-label small" for="ps">Bagi ke dalam beberapa <b>sesi</b> bila kapasitas ruang tidak cukup (mis. ujian berbasis komputer)</label></div>
            <div class="input-group input-group-sm mt-2" style="max-width:240px"><span class="input-group-text">Jumlah sesi maks.</span><input type="number" id="ms" name="max_sesi" class="form-control" value="2" min="1" max="10" disabled></div>
            <p class="small text-muted mt-2 mb-0">Tanpa sesi: setiap peserta menempati ruang yang sama untuk semua jadwal. Dengan sesi: peserta hanya tercantum pada jadwal dengan nomor sesi yang sama.</p>
          </div>
        </div>
        <button class="btn btn-primary mt-3"><i class="bi bi-magic"></i> Proses Pembagian</button>
      </div></div></div>
    </div>
    </form>
    <?php
    return;
}

/* ------------------------------------------------------------ detail ruang */
if ($action === 'ruang') {
    $rid = input_int('id');
    $r = row('SELECT * FROM ruang WHERE id = ?', [$rid]);
    if (!$r) {
        redirect(url('penempatan'));
    }
    $title = 'Ruang ' . $r['kode'];
    $list = rows('SELECT pn.id pn_id, pn.no_kursi, pn.sesi, p.*, k.nama kelas FROM penempatan pn JOIN peserta p ON p.id = pn.peserta_id LEFT JOIN kelas k ON k.id = p.kelas_id
        WHERE pn.ujian_id = ? AND pn.ruang_id = ? ORDER BY pn.sesi, pn.no_kursi, p.nomor_peserta', [$uid, $rid]);
    $fk = input_int('kelas');
    $belum = $fk ? rows('SELECT p.id, p.nomor_peserta, p.nama FROM peserta p LEFT JOIN penempatan pn ON pn.peserta_id = p.id AND pn.ujian_id = ? WHERE pn.id IS NULL AND p.kelas_id = ? ORDER BY p.nomor_peserta, p.nama', [$uid, $fk]) : [];
    $belumKelas = [];
    foreach (rows('SELECT p.kelas_id, COUNT(*) n FROM peserta p LEFT JOIN penempatan pn ON pn.peserta_id = p.id AND pn.ujian_id = ? WHERE pn.id IS NULL GROUP BY p.kelas_id', [$uid]) as $b) {
        if (isset($kelasAll[(int)$b['kelas_id']])) {
            $belumKelas[(int)$b['kelas_id']] = $kelasAll[(int)$b['kelas_id']]['nama'] . ' (' . $b['n'] . ')';
        }
    }
    $ruangOpt = [];
    foreach ($ruangAll as $ro) {
        $ruangOpt[$ro['id']] = $ro['kode'];
    }
    ?>
    <div class="page-head"><h1><i class="bi bi-door-open"></i> Ruang <?= e($r['kode'] . ' - ' . $r['nama']) ?></h1>
      <?php // terisi = peserta tanpa sesi + sesi terbanyak (peserta beda sesi tidak duduk bersamaan)
      $perSesi = array_count_values(array_map(fn($x) => (string)$x['sesi'], $list));
      $tanpaSesi = $perSesi[''] ?? 0;
      unset($perSesi['']);
      $terisi = $tanpaSesi + ($perSesi ? max($perSesi) : 0); ?>
      <span class="badge text-bg-<?= $terisi > $r['kapasitas'] ? 'danger' : 'secondary' ?> fs-6" title="<?= $perSesi ? e(count($list) . ' peserta di ' . count($perSesi) . ' sesi') : '' ?>"><?= $terisi ?> / <?= (int)$r['kapasitas'] ?></span>
      <a href="<?= e(url('penempatan')) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Kembali</a></div>
    <?= alert_bentrok(array_filter(konflik_ruang_pengawas($uid), fn($k) => ($k['ruang_id'] ?? 0) === $rid), 'bentrok di ruang ini') ?>
    <div class="row g-3">
      <div class="col-lg-8"><div class="card"><div class="card-body">
        <form method="post" id="fRuang"><?= csrf_field() ?><input type="hidden" name="ruang_id" value="<?= $rid ?>">
        <div class="table-responsive"><table class="table table-sm table-hover">
          <thead><tr><th><input type="checkbox" class="form-check-input" data-check-all=".cb-pn"></th><th style="width:80px">Kursi</th><th style="width:80px">Sesi</th><th>No. Peserta</th><th>Nama</th><th><?= e(L('kelas')) ?></th><th style="width:100px">Pindah ke</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($list as $p): ?>
            <tr>
              <td><input type="checkbox" class="form-check-input cb-pn" name="pn_ids[]" value="<?= (int)$p['pn_id'] ?>"></td>
              <td><input type="number" name="kursi[<?= (int)$p['pn_id'] ?>]" value="<?= e($p['no_kursi']) ?>" class="form-control form-control-sm" min="0"></td>
              <td><input type="number" name="sesi[<?= (int)$p['pn_id'] ?>]" value="<?= e($p['sesi']) ?>" class="form-control form-control-sm" min="1" placeholder="semua"></td>
              <td><?= e($p['nomor_peserta']) ?></td>
              <td><?= e($p['nama']) ?></td>
              <td><?= e($p['kelas']) ?></td>
              <td><select name="pindah[<?= (int)$p['pn_id'] ?>]" class="form-select form-select-sm"><?= options($ruangOpt, $rid) ?></select></td>
              <td><button class="btn btn-sm btn-outline-danger" name="pn_id" value="<?= (int)$p['pn_id'] ?>" formaction="<?= e(url('penempatan', ['a' => 'keluarkan'])) ?>" title="Keluarkan"><i class="bi bi-x-lg"></i></button></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$list): ?><tr><td colspan="8" class="text-center text-muted py-4">Ruang ini belum berisi peserta.</td></tr><?php endif; ?>
          </tbody>
        </table></div>
        <?php if ($list): ?>
        <div class="d-flex flex-wrap gap-2">
          <button class="btn btn-sm btn-primary" formaction="<?= e(url('penempatan', ['a' => 'simpan_ruang'])) ?>"><i class="bi bi-save"></i> Simpan Perubahan</button>
          <button class="btn btn-sm btn-outline-danger" formaction="<?= e(url('penempatan', ['a' => 'keluarkan'])) ?>" onclick="return confirm('Keluarkan peserta terpilih dari ruang?')"><i class="bi bi-x-lg"></i> Keluarkan terpilih</button>
          <button class="btn btn-sm btn-outline-secondary" formaction="<?= e(url('penempatan', ['a' => 'urut_ulang', 'by' => 'kursi'])) ?>"><i class="bi bi-sort-numeric-down"></i> Rapikan no. kursi</button>
          <button class="btn btn-sm btn-outline-secondary" formaction="<?= e(url('penempatan', ['a' => 'urut_ulang', 'by' => 'nomor'])) ?>"><i class="bi bi-sort-alpha-down"></i> Urutkan menurut no. peserta</button>
        </div>
        <?php endif; ?>
        </form>
      </div></div></div>
      <div class="col-lg-4"><div class="card"><div class="card-body">
        <h6><i class="bi bi-person-plus"></i> Tambah peserta yang belum punya ruang</h6>
        <form method="get" class="mb-2"><input type="hidden" name="p" value="penempatan"><input type="hidden" name="a" value="ruang"><input type="hidden" name="id" value="<?= $rid ?>">
          <select name="kelas" class="form-select form-select-sm" onchange="this.form.submit()"><?= options($belumKelas, $fk, '- pilih ' . strtolower(L('kelas')) . ' -') ?></select></form>
        <?php if ($fk): ?>
          <form method="post" action="<?= e(url('penempatan', ['a' => 'tambah'])) ?>"><?= csrf_field() ?><input type="hidden" name="ruang_id" value="<?= $rid ?>">
            <div class="checklist small mb-2">
              <label class="d-block border-bottom mb-1"><input type="checkbox" class="form-check-input" data-check-all=".cb-add"> semua</label>
              <?php foreach ($belum as $b): ?><label class="d-block"><input type="checkbox" class="form-check-input cb-add" name="ids[]" value="<?= (int)$b['id'] ?>"> <?= e(($b['nomor_peserta'] ? $b['nomor_peserta'] . ' - ' : '') . $b['nama']) ?></label><?php endforeach; ?>
              <?php if (!$belum): ?><span class="text-muted">Semua peserta sudah ditempatkan.</span><?php endif; ?>
            </div>
            <div class="input-group input-group-sm"><span class="input-group-text">Sesi</span><input type="number" name="sesi" class="form-control" min="1" placeholder="semua"><button class="btn btn-primary"><i class="bi bi-plus"></i> Tambahkan</button></div>
          </form>
        <?php endif; ?>
      </div></div></div>
    </div>
    <?php
    return;
}

/* ------------------------------------------------------------ ringkasan */
$totalPeserta = (int)val('SELECT COUNT(*) FROM peserta');
$sudah = (int)val('SELECT COUNT(*) FROM penempatan WHERE ujian_id = ?', [$uid]);
$ringkas = [];
foreach (rows('SELECT pn.ruang_id, pn.sesi, COUNT(*) n, MIN(p.nomor_peserta) a, MAX(p.nomor_peserta) b, GROUP_CONCAT(DISTINCT k.nama ORDER BY k.nama SEPARATOR \', \') kls
    FROM penempatan pn JOIN peserta p ON p.id = pn.peserta_id LEFT JOIN kelas k ON k.id = p.kelas_id WHERE pn.ujian_id = ? GROUP BY pn.ruang_id, pn.sesi ORDER BY pn.sesi', [$uid]) as $r) {
    $ringkas[(int)$r['ruang_id']][] = $r;
}
$belumPerKelas = rows('SELECT k.nama, COUNT(*) n FROM peserta p LEFT JOIN kelas k ON k.id = p.kelas_id LEFT JOIN penempatan pn ON pn.peserta_id = p.id AND pn.ujian_id = ? WHERE pn.id IS NULL GROUP BY k.id, k.nama ORDER BY k.nama', [$uid]);
?>
<div class="page-head">
  <h1><i class="bi bi-grid-3x3-gap"></i> Pembagian Ruangan</h1>
  <a href="<?= e(url('penempatan', ['a' => 'auto'])) ?>" class="btn btn-primary btn-sm"><i class="bi bi-magic"></i> Bagi Otomatis</a>
  <button class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#mReset"><i class="bi bi-eraser"></i> Kosongkan</button>
</div>
<div class="row g-3 mb-3">
  <div class="col-md-4"><div class="card"><div class="card-body stat"><div class="ico bg-primary-subtle text-primary"><i class="bi bi-people"></i></div><div><div class="num"><?= $totalPeserta ?></div><small class="text-muted">Total peserta</small></div></div></div></div>
  <div class="col-md-4"><div class="card"><div class="card-body stat"><div class="ico bg-success-subtle text-success"><i class="bi bi-check2-circle"></i></div><div><div class="num"><?= $sudah ?></div><small class="text-muted">Sudah mendapat ruang</small></div></div></div></div>
  <div class="col-md-4"><div class="card"><div class="card-body stat"><div class="ico bg-warning-subtle text-warning"><i class="bi bi-hourglass-split"></i></div><div><div class="num"><?= $totalPeserta - $sudah ?></div><small class="text-muted">Belum mendapat ruang</small></div></div></div></div>
</div>
<?= alert_bentrok(array_filter(konflik_ruang_pengawas($uid), fn($k) => $k['jenis'] !== 'pengawas'), 'bentrok ruangan', 'Pada waktu yang sama, ruang berikut dipakai beberapa jadwal melebihi kapasitas atau ada nomor kursi ganda. Pindahkan peserta, ubah nomor kursi/sesi, atau ubah waktu jadwal.') ?>
<?php if ($belumPerKelas): ?>
  <div class="alert alert-warning small py-2">Belum mendapat ruang:
    <?php foreach ($belumPerKelas as $b): ?><span class="badge text-bg-light border"><?= e($b['nama'] ?? 'Tanpa ' . L('kelas')) ?>: <?= (int)$b['n'] ?></span> <?php endforeach; ?></div>
<?php endif; ?>
<div class="card"><div class="card-body table-responsive">
  <table class="table table-sm table-hover">
    <thead><tr><th>Ruang</th><th class="text-center">Kapasitas</th><th class="text-center">Sesi</th><th class="text-center">Terisi</th><th><?= e(L('kelas')) ?></th><th>No. Peserta</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($ruangAll as $r): $rs = $ringkas[(int)$r['id']] ?? [null]; foreach ($rs as $i => $x): ?>
      <tr>
        <?php if ($i === 0): ?><td rowspan="<?= count($rs) ?>"><b><?= e($r['kode']) ?></b> <span class="text-muted"><?= e($r['nama']) ?></span></td>
        <td rowspan="<?= count($rs) ?>" class="text-center"><?= (int)$r['kapasitas'] ?></td><?php endif; ?>
        <td class="text-center"><?= $x ? ($x['sesi'] ? (int)$x['sesi'] : 'semua') : '-' ?></td>
        <td class="text-center"><?php if ($x): ?><span class="badge text-bg-<?= $x['n'] > $r['kapasitas'] ? 'danger' : ($x['n'] == $r['kapasitas'] ? 'success' : 'primary') ?>"><?= (int)$x['n'] ?></span><?php else: ?>0<?php endif; ?></td>
        <td class="small"><?= e($x['kls'] ?? '') ?></td>
        <td class="small"><?= $x && $x['a'] ? e($x['a']) . ' s.d. ' . e($x['b']) : ($x ? '<span class="text-muted">belum ada nomor</span>' : '') ?></td>
        <?php if ($i === 0): ?><td rowspan="<?= count($rs) ?>" class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= e(url('penempatan', ['a' => 'ruang', 'id' => $r['id']])) ?>"><i class="bi bi-pencil-square"></i> Atur</a></td><?php endif; ?>
      </tr>
    <?php endforeach; endforeach; ?>
    <?php if (!$ruangAll): ?><tr><td colspan="7" class="text-center text-muted py-4">Belum ada ruangan. <a href="<?= e(url('ruang', ['a' => 'form'])) ?>">Tambah ruangan</a>.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div></div>

<div class="modal fade" id="mReset" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
  <form method="post" action="<?= e(url('penempatan', ['a' => 'reset'])) ?>" data-confirm="Kosongkan pembagian ruangan?"><?= csrf_field() ?>
    <div class="modal-header"><h5 class="modal-title">Kosongkan Pembagian Ruangan</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
      <p class="small">Pilih <?= e(strtolower(L('kelas'))) ?> yang akan dikosongkan. Bila tidak ada yang dipilih, <b>seluruh</b> pembagian ruangan kegiatan ini dikosongkan.</p>
      <div class="checklist small"><?php foreach ($kelasAll as $kid => $k): ?><label class="d-block"><input type="checkbox" class="form-check-input" name="kelas_ids[]" value="<?= $kid ?>"> <?= e($k['nama']) ?></label><?php endforeach; ?></div>
    </div>
    <div class="modal-footer"><button class="btn btn-danger"><i class="bi bi-eraser"></i> Kosongkan</button></div>
  </form>
</div></div></div>
