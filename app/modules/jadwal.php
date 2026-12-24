<?php
/**
 * Jadwal ujian.
 */
require_once APP_ROOT . '/app/spreadsheet.php';

$title = 'Jadwal Ujian';
$ua = require_ujian();
$uid = (int)$ua['id'];
$mapelList = pluck(rows("SELECT id, CONCAT(COALESCE(CONCAT(kode, ' - '), ''), nama, COALESCE(CONCAT(' · ', NULLIF(pengampu, '')), '')) n FROM mapel ORDER BY nama"), 'n');
$kelasAll = kelas_all();
$sesiMap = sesi_waktu($ua);

$saveKelas = function (int $jadwalId, array $kelasIds): void {
    q('DELETE FROM jadwal_kelas WHERE jadwal_id = ?', [$jadwalId]);
    foreach (array_unique(array_filter(array_map('intval', $kelasIds))) as $k) {
        q('INSERT INTO jadwal_kelas (jadwal_id, kelas_id) VALUES (?, ?)', [$jadwalId, $k]);
    }
};

if (is_post()) {
    if ($action === 'save') {
        $id = input_int('id');
        $data = [
            'ujian_id'    => $uid,
            'mapel_id'    => input_int('mapel_id'),
            'tanggal'     => tgl_valid((string)input('tanggal')),
            'sesi'        => min(255, max(1, input_int('sesi', 1))),
            'jam_mulai'   => jam_valid((string)input('jam_mulai')),
            'jam_selesai' => jam_valid((string)input('jam_selesai')),
            'keterangan'  => nn(input('keterangan')),
        ];
        // hanya kelas & mapel yang benar-benar ada (mencegah galat foreign key)
        $kelasIds = array_values(array_intersect(array_map('intval', input_arr('kelas_ids')), array_keys($kelasAll)));
        if (!isset($mapelList[$data['mapel_id']])) {
            $data['mapel_id'] = 0;
        }
        if (($data['jam_mulai'] === '' || $data['jam_selesai'] === '') && ($w = waktu_sesi($sesiMap, $data['sesi'], $data['tanggal']))) {
            [$data['jam_mulai'], $data['jam_selesai']] = $w;
        }
        $err = null;
        if (!$data['mapel_id'] || !$data['tanggal'] || !$data['jam_mulai'] || !$data['jam_selesai']) {
            $err = L('mapel') . ', tanggal dan jam wajib diisi.';
        } elseif ($data['jam_selesai'] <= $data['jam_mulai']) {
            $err = 'Jam selesai harus setelah jam mulai.';
        } elseif (!$kelasIds) {
            $err = 'Pilih minimal satu ' . strtolower(L('kelas')) . ' peserta.';
        } elseif ($bentrok = jadwal_bentrok($uid, $data, $kelasIds, $id)) {
            $err = 'Jadwal tidak dapat disimpan:<ul class="mb-0 mt-1">' . implode('', array_map(fn($m) => '<li>' . e($m) . '</li>', $bentrok)) . '</ul>';
        }
        if ($err) {
            flash('danger', str_starts_with($err, 'Jadwal tidak dapat') ? $err : e($err));
            // simpan isian agar tidak perlu diketik ulang
            $_SESSION['jadwal_isian'] = ['id' => $id, 'data' => $data, 'kelas_ids' => array_map('intval', $kelasIds)];
            redirect(url('jadwal', ['a' => 'form', 'id' => $id ?: null]));
        }
        $baru = !$id;
        $bentrok = tanpa_bentrok($uid, function () use (&$id, $data, $kelasIds, $uid, $saveKelas) {
            if ($id) {
                db_update('jadwal', $data, 'id = ? AND ujian_id = ?', [$id, $uid]);
            } else {
                $id = db_insert('jadwal', $data);
            }
            $saveKelas($id, $kelasIds);
        });
        if ($bentrok) {
            if ($baru) {
                $id = 0;
            }
            flash('danger', daftar_bentrok('Jadwal tidak dapat disimpan karena menimbulkan bentrok ruangan/pengawas:', $bentrok)
                . '<small>Ubah waktunya, atau sesuaikan dulu pembagian ruangan / tugas pengawas.</small>');
            $_SESSION['jadwal_isian'] = ['id' => $id, 'data' => $data, 'kelas_ids' => array_map('intval', $kelasIds)];
            redirect(url('jadwal', ['a' => 'form', 'id' => $id ?: null]));
        }
        flash('success', 'Jadwal disimpan.');
        if (input('lagi')) {
            redirect(url('jadwal', ['a' => 'form', 'copy' => $id]));
        }
        redirect(url('jadwal'));
    }
    if ($action === 'sesi') {
        $map = [];
        $err = [];
        $ambilJam = fn(string $f, $i): string => jam_valid(is_string($_POST[$f][$i] ?? null) ? $_POST[$f][$i] : '');
        foreach (input_arr('mulai') as $i => $_) {
            $n = (int)$i;
            $m = $ambilJam('mulai', $i);
            $sl = $ambilJam('selesai', $i);
            $jm = $ambilJam('jumat_mulai', $i);
            $js = $ambilJam('jumat_selesai', $i);
            if ($n < 1 || ($m === '' && $sl === '')) {
                continue;
            }
            if ($m === '' || $sl === '' || $sl <= $m) {
                $err[] = "Sesi $n: jam selesai harus setelah jam mulai.";
                continue;
            }
            if (($jm !== '' || $js !== '') && ($jm === '' || $js === '' || $js <= $jm)) {
                $err[] = "Sesi $n: jam Jumat tidak lengkap atau jam selesai tidak setelah jam mulai.";
                $jm = $js = '';
            }
            $map[$n] = ['mulai' => $m, 'selesai' => $sl, 'jumat_mulai' => $jm, 'jumat_selesai' => $js];
        }
        ksort($map);
        db_update('ujian', ['sesi_waktu' => $map ? json_encode($map) : null], 'id = ?', [$uid]);
        $msg = 'Waktu sesi disimpan (' . count($map) . ' sesi).';
        if ($map && input('terapkan')) {
            $n = 0;
            $bentrok = tanpa_bentrok($uid, function () use ($uid, $map, &$n) {
                foreach (rows('SELECT id, sesi, tanggal, jam_mulai, jam_selesai FROM jadwal WHERE ujian_id = ?', [$uid]) as $j) {
                    $w = waktu_sesi($map, (int)$j['sesi'], $j['tanggal']);
                    if ($w && ([jam($j['jam_mulai']), jam($j['jam_selesai'])] !== $w)) {
                        db_update('jadwal', ['jam_mulai' => $w[0], 'jam_selesai' => $w[1]], 'id = ?', [$j['id']]);
                        $n++;
                    }
                }
            });
            if ($bentrok) {
                $err[] = '';
                $bentrokHtml = daftar_bentrok('Jam jadwal yang sudah ada tidak diperbarui karena akan menimbulkan bentrok ruangan/pengawas:', $bentrok);
            } else {
                $msg .= " Jam pada $n jadwal diperbarui.";
            }
        }
        flash($err ? 'warning' : 'success', e($msg) . ($err ? '<br><small>' . e(trim(implode(' ', $err))) . ($bentrokHtml ?? '') . '</small>' : ''));
        redirect(url('jadwal', ['a' => 'sesi']));
    }
    if ($action === 'delete') {
        $single = input_int('id');
        $ids = array_filter(array_map('intval', $single ? [$single] : input_arr('ids')));
        if ($ids) {
            q('DELETE FROM jadwal WHERE ujian_id = ? AND id IN (' . in_ph($ids) . ')', array_merge([$uid], $ids));
            soal_bersihkan();
            flash('success', count($ids) . ' jadwal dihapus.');
        }
        redirect(url('jadwal'));
    }
    if ($action === 'import') {
        try {
            if (empty($_FILES['file']['tmp_name']) || !is_uploaded_file($_FILES['file']['tmp_name'])) {
                throw new RuntimeException('Pilih file yang akan diimpor.');
            }
            $data = rows_assoc(read_spreadsheet($_FILES['file']['tmp_name'], $_FILES['file']['name']));
            $ok = 0;
            $upd = 0;
            $err = [];
            db()->beginTransaction();
            foreach ($data as $i => $r) {
                $baris = 'Baris ' . ($i + 2) . ': ';
                $tgl = parse_tanggal($r['tanggal'] ?? '');
                $mapelTxt = trim((string)($r['mapel'] ?? $r['mata_pelajaran'] ?? $r['mata_kuliah'] ?? ''));
                $jm = trim((string)($r['jam_mulai'] ?? ''));
                $js = trim((string)($r['jam_selesai'] ?? ''));
                // jam dari Excel bisa berupa pecahan hari (0.3125 = 07:30); periksa sebelum titik diubah jadi titik dua
                foreach ([&$jm, &$js] as &$jj) {
                    if (is_numeric($jj) && (float)$jj > 0 && (float)$jj < 1 && !(preg_match('/^\d{1,2}\.(\d{2})$/', $jj, $mm) && (int)$mm[1] <= 59)) {
                        $mins = (int)round((float)$jj * 1440);
                        $jj = sprintf('%02d:%02d', intdiv($mins, 60), $mins % 60);
                    }
                }
                unset($jj);
                $jm = $jm === '' ? '' : (jam_valid($jm) ?: 'x');
                $js = $js === '' ? '' : (jam_valid($js) ?: 'x');
                $sesiNo = min(255, max(1, (int)($r['sesi'] ?? 1)));
                if (($jm === '' || $js === '') && $tgl && ($w = waktu_sesi($sesiMap, $sesiNo, $tgl))) {
                    [$jm, $js] = $w;
                }
                if ($tgl && $mapelTxt !== '' && ($jm === '' || $js === '')) {
                    $err[] = $baris . "jam kosong dan waktu sesi $sesiNo belum diatur";
                    continue;
                }
                if (!$tgl || $mapelTxt === '' || !preg_match('/^\d{1,2}:\d{2}/', $jm) || !preg_match('/^\d{1,2}:\d{2}/', $js)) {
                    $err[] = $baris . 'tanggal/mapel/jam tidak valid';
                    continue;
                }
                if ($js <= $jm) {
                    $err[] = $baris . 'jam selesai harus setelah jam mulai';
                    continue;
                }
                $mid = val('SELECT id FROM mapel WHERE kode = ? OR nama = ? LIMIT 1', [$mapelTxt, $mapelTxt]);
                if (!$mid) {
                    $mid = db_insert('mapel', ['nama' => $mapelTxt]);
                }
                $kIds = [];
                foreach (preg_split('/[,;|]/', (string)($r['kelas'] ?? '')) as $kt) {
                    $kt = trim($kt);
                    if ($kt === '') {
                        continue;
                    }
                    if (strcasecmp($kt, 'semua') === 0) {
                        $kIds = array_merge($kIds, array_keys($kelasAll));
                    } elseif (preg_match('/^(tingkat|semester)\s*[: ]\s*(.+)$/i', $kt, $m)) {
                        foreach ($kelasAll as $kid => $k) {
                            if ((string)$k['tingkat'] === trim($m[2])) {
                                $kIds[] = $kid;
                            }
                        }
                    } elseif ($kid = val('SELECT id FROM kelas WHERE nama = ?', [$kt])) {
                        $kIds[] = (int)$kid;
                    } else {
                        $kIds = [];
                        $err[] = $baris . 'kelas "' . $kt . '" tidak ditemukan';
                        continue 2;
                    }
                }
                if (!$kIds) {
                    $err[] = $baris . 'kelas kosong';
                    continue;
                }
                $kIds = array_values(array_unique(array_map('intval', $kIds)));
                sort($kIds);
                // jadwal yang sama (mapel, sesi, dan kelas persis sama) diperbarui, bukan ditambah lagi
                $lama = 0;
                foreach (rows('SELECT j.id, GROUP_CONCAT(jk.kelas_id ORDER BY jk.kelas_id) k FROM jadwal j JOIN jadwal_kelas jk ON jk.jadwal_id = j.id
                    WHERE j.ujian_id = ? AND j.mapel_id = ? AND j.sesi = ? GROUP BY j.id', [$uid, $mid, $sesiNo]) as $x) {
                    if ($x['k'] === implode(',', $kIds)) {
                        $lama = (int)$x['id'];
                        break;
                    }
                }
                $calon = ['mapel_id' => $mid, 'tanggal' => $tgl, 'sesi' => $sesiNo, 'jam_mulai' => $jm, 'jam_selesai' => $js];
                if ($bentrok = jadwal_bentrok($uid, $calon, $kIds, $lama)) {
                    $err[] = $baris . implode(' ', $bentrok);
                    continue;
                }
                $ket = nn($r['keterangan'] ?? '');
                $bentrok = tanpa_bentrok($uid, function () use ($uid, $lama, $calon, $ket, $kIds, $saveKelas) {
                    if ($lama) {
                        // keterangan kosong di file tidak menghapus keterangan lama
                        db_update('jadwal', $calon + ($ket !== null ? ['keterangan' => $ket] : []), 'id = ? AND ujian_id = ?', [$lama, $uid]);
                        return;
                    }
                    $jid = db_insert('jadwal', $calon + ['ujian_id' => $uid, 'keterangan' => $ket]);
                    $saveKelas($jid, $kIds);
                });
                if ($bentrok) {
                    $err[] = $baris . implode(' ', $bentrok);
                    continue;
                }
                $lama ? $upd++ : $ok++;
            }
            db()->commit();
            flash($err ? 'warning' : 'success', "Impor selesai: <b>$ok</b> jadwal baru, <b>$upd</b> diperbarui." . ($err ? '<br><small>' . e(implode(' | ', array_slice($err, 0, 10))) . '</small>' : ''));
        } catch (Throwable $ex) {
            if (db()->inTransaction()) {
                db()->rollBack();
            }
            flash('danger', 'Impor gagal: ' . e(pesan_galat($ex)));
        }
        redirect(url('jadwal'));
    }
}

if ($action === 'export') {
    // format sama dengan template impor, sehingga bisa diubah di Excel lalu diimpor kembali untuk memperbarui
    $out = [];
    foreach (jadwal_list($uid) as $j) {
        $out[] = [$j['tanggal'], $j['sesi'], jam($j['jam_mulai']), jam($j['jam_selesai']), $j['mapel_kode'] ?: $j['mapel'],
            implode(', ', array_map(fn($k) => $kelasAll[$k]['nama'] ?? '', $j['kelas_ids'])), $j['keterangan']];
    }
    send_csv('jadwal_' . date('Ymd') . '.csv', ['tanggal', 'sesi', 'jam_mulai', 'jam_selesai', 'mapel', 'kelas', 'keterangan'], $out);
}

if ($action === 'template') {
    $contohKelas = $kelasAll ? reset($kelasAll)['nama'] : 'X-1';
    send_csv('template_jadwal.csv', ['tanggal', 'sesi', 'jam_mulai', 'jam_selesai', 'mapel', 'kelas', 'keterangan'], [
        [date('Y-m-d'), '1', '07:30', '09:30', 'Matematika', 'tingkat:10', ''],
        [date('Y-m-d'), '2', '10:00', '12:00', 'Bahasa Indonesia', $contohKelas . ', ' . $contohKelas, ''],
    ]);
}

if ($action === 'sesi') {
    $title = 'Waktu Sesi';
    $baris = max(4, ($sesiMap ? max(array_keys($sesiMap)) : 0) + 2);
    $baris = max($baris, (int)val('SELECT MAX(sesi) FROM jadwal WHERE ujian_id = ?', [$uid]));
    $baris = min($baris, 20);
    $contoh = [1 => ['07:30', '09:30'], 2 => ['10:00', '12:00'], 3 => ['13:00', '15:00']];
    ?>
    <div class="page-head"><h1><i class="bi bi-clock"></i> Waktu Sesi</h1><a href="<?= e(url('jadwal')) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Kembali</a></div>
    <div class="card" style="max-width:820px"><div class="card-body">
      <p class="small text-muted mb-3">Jam mulai dan selesai setiap sesi untuk <b><?= e($ua['nama']) ?></b>. Saat menambah atau mengubah jadwal, memilih sesi akan mengisi jam secara otomatis (jam tetap bisa diubah manual). Impor jadwal dengan kolom jam kosong juga memakai waktu ini. Kolom <b>Jumat</b> diisi bila jam hari Jumat berbeda; kosongkan bila sama.</p>
      <form method="post" action="<?= e(url('jadwal', ['a' => 'sesi'])) ?>"><?= csrf_field() ?>
        <div class="table-responsive"><table class="table table-sm align-middle mb-2">
          <thead><tr><th style="width:70px">Sesi</th><th>Mulai</th><th>Selesai</th><th class="text-muted fw-normal">Jumat mulai</th><th class="text-muted fw-normal">Jumat selesai</th></tr></thead>
          <tbody>
          <?php for ($i = 1; $i <= $baris; $i++): $w = $sesiMap[$i] ?? null; ?>
            <tr>
              <td class="fw-semibold"><?= $i ?></td>
              <td><input type="time" name="mulai[<?= $i ?>]" class="form-control form-control-sm" value="<?= e($w['mulai'] ?? '') ?>" placeholder="<?= e($contoh[$i][0] ?? '') ?>"></td>
              <td><input type="time" name="selesai[<?= $i ?>]" class="form-control form-control-sm" value="<?= e($w['selesai'] ?? '') ?>"></td>
              <td><input type="time" name="jumat_mulai[<?= $i ?>]" class="form-control form-control-sm" value="<?= e($w['jumat_mulai'] ?? '') ?>"></td>
              <td><input type="time" name="jumat_selesai[<?= $i ?>]" class="form-control form-control-sm" value="<?= e($w['jumat_selesai'] ?? '') ?>"></td>
            </tr>
          <?php endfor; ?>
          </tbody>
        </table></div>
        <p class="small text-muted">Kosongkan jam mulai dan selesai untuk menghapus sesi. Baris kosong bertambah setelah disimpan.</p>
        <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="terapkan" value="1" id="terapkan"><label class="form-check-label" for="terapkan">Perbarui juga jam pada jadwal yang sudah ada sesuai sesinya</label></div>
        <button class="btn btn-primary"><i class="bi bi-save"></i> Simpan</button>
      </form>
    </div></div>
    <?php
    return;
}

if ($action === 'form') {
    $id = input_int('id');
    $copy = input_int('copy');
    $j = $id ? jadwal_get($id) : ($copy ? jadwal_get($copy) : null);
    if ($j && $copy) {
        // salin: kosongkan mapel agar dipilih ulang, sesi berikutnya
        $j['mapel_id'] = null;
    }
    $isian = $_SESSION['jadwal_isian'] ?? null;
    unset($_SESSION['jadwal_isian']);
    if ($isian && (int)$isian['id'] === $id) {
        // kembali dari simpan yang ditolak: tampilkan isian terakhir
        $j = array_merge($j ?: [], $isian['data'], ['kelas_ids' => $isian['kelas_ids']]);
    }
    if (!$j) {
        // jadwal baru: jam mengikuti waktu sesi 1 bila sudah diatur
        $tglBaru = $ua['tgl_mulai'] ?? '';
        if ($w = waktu_sesi($sesiMap, 1, $tglBaru ?: null)) {
            $j = ['sesi' => 1, 'tanggal' => $tglBaru ?: null, 'jam_mulai' => $w[0], 'jam_selesai' => $w[1]];
        }
    }
    $title = $id ? 'Ubah Jadwal' : 'Tambah Jadwal';
    $sel = $j['kelas_ids'] ?? [];
    $tingkatList = array_values(array_unique(array_filter(array_map(fn($k) => (string)$k['tingkat'], $kelasAll), 'strlen')));
    ?>
    <div class="page-head"><h1><i class="bi bi-calendar-week"></i> <?= e($title) ?></h1><a href="<?= e(url('jadwal')) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Kembali</a></div>
    <?php if (!$mapelList): ?><div class="alert alert-warning">Belum ada data <?= e(L('mapel')) ?>. <a href="<?= e(url('mapel', ['a' => 'form'])) ?>">Tambahkan dahulu</a>.</div><?php endif; ?>
    <div class="card" style="max-width:900px"><div class="card-body">
    <form method="post" action="<?= e(url('jadwal', ['a' => 'save'])) ?>" data-sesi-waktu="<?= e(json_encode((object)$sesiMap)) ?>"><?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int)$id ?>">
      <div class="row g-3">
        <div class="col-md-6"><label class="form-label"><?= e(L('mapel')) ?> <span class="text-danger">*</span></label><select name="mapel_id" class="form-select" required data-search="Ketik kode atau nama <?= e(strtolower(L('mapel'))) ?>..." data-search-label="<?= e(strtolower(L('mapel'))) ?>"<?= empty($j['mapel_id']) ? ' autofocus' : '' ?>><?= options($mapelList, $j['mapel_id'] ?? '', '- pilih -') ?></select></div>
        <div class="col-md-3"><label class="form-label">Tanggal <span class="text-danger">*</span></label><input type="date" name="tanggal" class="form-control" value="<?= e($j['tanggal'] ?? $ua['tgl_mulai'] ?? '') ?>" min="<?= e($ua['tgl_mulai'] ?? '') ?>" required></div>
        <div class="col-md-3"><label class="form-label">Sesi</label><input type="number" name="sesi" min="1" max="20" class="form-control" value="<?= e($j['sesi'] ?? 1) ?>">
          <div class="form-text" data-sesi-info><?php if (!$sesiMap): ?>Jam belum otomatis. <a href="<?= e(url('jadwal', ['a' => 'sesi'])) ?>">Atur waktu sesi</a><?php endif; ?></div></div>
        <div class="col-md-3"><label class="form-label">Jam Mulai <span class="text-danger">*</span></label><input type="time" name="jam_mulai" class="form-control" value="<?= e(jam($j['jam_mulai'] ?? '07:30')) ?>" required></div>
        <div class="col-md-3"><label class="form-label">Jam Selesai <span class="text-danger">*</span></label><input type="time" name="jam_selesai" class="form-control" value="<?= e(jam($j['jam_selesai'] ?? '09:30')) ?>" required></div>
        <div class="col-md-6"><label class="form-label">Keterangan</label><input name="keterangan" class="form-control" value="<?= e($j['keterangan'] ?? '') ?>"></div>
        <div class="col-12">
          <label class="form-label"><?= e(L('kelas')) ?> peserta <span class="text-danger">*</span></label>
          <div class="mb-2 small">
            Pilih cepat:
            <?php foreach ($tingkatList as $t): ?><button class="btn btn-sm btn-outline-secondary py-0" data-pick-tingkat="<?= e($t) ?>" data-target=".kelas-cb"><?= e(L('tingkat') . ' ' . $t) ?></button> <?php endforeach; ?>
            <label class="ms-2"><input type="checkbox" class="form-check-input" data-check-all=".kelas-cb"> semua</label>
          </div>
          <div class="checklist row g-1 mx-0">
            <?php foreach ($kelasAll as $kid => $k): ?>
              <div class="col-6 col-md-3"><div class="form-check"><input class="form-check-input kelas-cb" type="checkbox" name="kelas_ids[]" value="<?= $kid ?>" data-tingkat="<?= e($k['tingkat']) ?>" id="k<?= $kid ?>" <?= in_array($kid, $sel, true) ? 'checked' : '' ?>><label class="form-check-label" for="k<?= $kid ?>"><?= e($k['nama']) ?></label></div></div>
            <?php endforeach; ?>
            <?php if (!$kelasAll): ?><div class="text-muted small">Belum ada data <?= e(strtolower(L('kelas'))) ?>.</div><?php endif; ?>
          </div>
        </div>
      </div>
      <div class="mt-3">
        <button class="btn btn-primary"><i class="bi bi-save"></i> Simpan</button>
        <button class="btn btn-outline-primary" name="lagi" value="1"><i class="bi bi-plus"></i> Simpan &amp; Tambah (salin isian)</button>
      </div>
    </form>
    </div></div>
    <?php
    return;
}

$list = jadwal_list($uid);
// jumlah peserta & ruang per jadwal
foreach ($list as &$j) {
    [$c, $p] = jadwal_peserta_cond($j);
    $agg = row("SELECT COUNT(*) n, COUNT(DISTINCT pn.ruang_id) r FROM penempatan pn JOIN peserta p ON p.id = pn.peserta_id WHERE $c", $p);
    $j['jml'] = (int)$agg['n'];
    $j['jml_ruang'] = (int)$agg['r'];
    $kids = $j['kelas_ids'] ?: [0];
    $j['jml_total'] = (int)val('SELECT COUNT(*) FROM peserta WHERE kelas_id IN (' . in_ph($kids) . ')', $kids);
    $j['jml_soal'] = (int)val("SELECT COUNT(*) FROM soal WHERE jadwal_id = ? AND jenis = 'naskah'", [$j['id']]);
    $j['bentrok'] = jadwal_bentrok($uid, $j, $j['kelas_ids'], (int)$j['id']);
}
unset($j);
$byDate = [];
foreach ($list as $j) {
    $byDate[$j['tanggal']][] = $j;
}
?>
<div class="page-head">
  <h1><i class="bi bi-calendar-week"></i> Jadwal Ujian</h1>
  <a href="<?= e(url('jadwal', ['a' => 'form'])) ?>" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> Tambah Jadwal</a>
  <button class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#mImport"><i class="bi bi-file-earmark-arrow-up"></i> Impor</button>
  <a href="<?= e(url('jadwal', ['a' => 'export'])) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-download"></i> Ekspor</a>
  <a href="<?= e(url('jadwal', ['a' => 'sesi'])) ?>" class="btn btn-outline-primary btn-sm"><i class="bi bi-clock"></i> Waktu Sesi<?= $sesiMap ? ' (' . count($sesiMap) . ')' : '' ?></a>
  <a href="<?= e(url('print', ['t' => 'jadwal'])) ?>" target="_blank" class="btn btn-outline-secondary btn-sm"><i class="bi bi-printer"></i> Cetak Jadwal</a>
</div>
<?php $nBentrok = count(array_filter($list, fn($j) => $j['bentrok'])); ?>
<?php $kRP = konflik_ruang_pengawas($uid); $nR = count(array_filter($kRP, fn($k) => $k['jenis'] !== 'pengawas')); $nP = count($kRP) - $nR; ?>
<?php if ($nR || $nP): ?><div class="alert alert-danger small py-2"><i class="bi bi-exclamation-octagon"></i> Ada bentrok:
  <?php if ($nR): ?><a href="<?= e(url('penempatan')) ?>" class="alert-link"><?= $nR ?> bentrok ruangan</a><?php endif; ?><?= $nR && $nP ? ' &middot; ' : '' ?><?php if ($nP): ?><a href="<?= e(url('tugas_pengawas')) ?>" class="alert-link"><?= $nP ?> bentrok pengawas</a><?php endif; ?>.
  Buka tautan untuk rinciannya.</div><?php endif; ?>
<?php if ($nBentrok): ?><div class="alert alert-danger small py-2"><i class="bi bi-exclamation-octagon"></i> <b><?= $nBentrok ?> jadwal</b> ganda atau bentrok (bertanda merah). Arahkan kursor ke tanda untuk melihat rinciannya, lalu ubah atau hapus salah satunya.</div><?php endif; ?>
<form method="post" action="<?= e(url('jadwal', ['a' => 'delete'])) ?>"><?= csrf_field() ?>
<?php foreach ($byDate as $tgl => $items): ?>
  <div class="card mb-3">
    <div class="card-header bg-white fw-semibold"><i class="bi bi-calendar-event"></i> <?= e(tgl_indo($tgl, true)) ?></div>
    <div class="table-responsive">
      <table class="table table-sm table-hover mb-0">
        <thead><tr><th style="width:30px"></th><th style="width:70px">Sesi</th><th style="width:120px">Waktu</th><th><?= e(L('mapel')) ?></th><th><?= e(L('kelas')) ?></th><th class="text-center">Peserta (ditempatkan/total)</th><th class="text-center">Ruang</th><th class="text-center">Soal</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($items as $j): ?>
          <tr>
            <td><input type="checkbox" class="form-check-input cb-row" name="ids[]" value="<?= (int)$j['id'] ?>"></td>
            <td><?= (int)$j['sesi'] ?></td>
            <td><?= jam($j['jam_mulai']) ?> - <?= jam($j['jam_selesai']) ?></td>
            <td><b><?= e($j['mapel']) ?></b><?= $j['pengampu'] ? '<br><small class="text-muted"><i class="bi bi-person"></i> ' . e($j['pengampu']) . '</small>' : '' ?><?php if ($j['bentrok']): ?> <span class="badge text-bg-danger" title="<?= e(implode("\n", $j['bentrok'])) ?>"><i class="bi bi-exclamation-octagon"></i> <?= str_starts_with($j['bentrok'][0], 'Jadwal sama') ? 'Ganda' : 'Bentrok' ?></span><?php endif; ?><?= $j['keterangan'] ? '<br><small class="text-muted">' . e($j['keterangan']) . '</small>' : '' ?></td>
            <td class="small"><?= e($j['kelas_label']) ?></td>
            <td class="text-center"><?= $j['jml'] ?> / <?= $j['jml_total'] ?><?= $j['jml'] < $j['jml_total'] ? ' <i class="bi bi-exclamation-triangle text-warning" title="Ada peserta yang belum ditempatkan di ruang"></i>' : '' ?></td>
            <td class="text-center"><?= $j['jml_ruang'] ?></td>
            <td class="text-center"><a href="<?= e(url('soal', ['a' => 'kelola', 'id' => $j['id']])) ?>" title="Kelola soal"><?= $j['soal_kunci'] ? '<span class="badge text-bg-success"><i class="bi bi-lock-fill"></i> Final</span>' : ($j['jml_soal'] ? '<span class="badge text-bg-info">Ada</span>' : '<span class="badge text-bg-warning">Belum</span>') ?></a></td>
            <td class="text-end text-nowrap">
              <a class="btn btn-sm btn-outline-secondary" title="Salin" href="<?= e(url('jadwal', ['a' => 'form', 'copy' => $j['id']])) ?>"><i class="bi bi-copy"></i></a>
              <a class="btn btn-sm btn-outline-primary" href="<?= e(url('jadwal', ['a' => 'form', 'id' => $j['id']])) ?>"><i class="bi bi-pencil"></i></a>
              <button class="btn btn-sm btn-outline-danger" name="id" value="<?= (int)$j['id'] ?>" onclick="return confirm('Hapus jadwal ini? Tugas pengawas, berita acara & berkas soal jadwal ini ikut terhapus.')"><i class="bi bi-trash"></i></button>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endforeach; ?>
<?php if (!$list): ?><div class="card"><div class="card-body text-center text-muted py-5">Belum ada jadwal untuk kegiatan ini.</div></div><?php else: ?>
  <button class="btn btn-sm btn-outline-danger" onclick="return confirm('Hapus jadwal yang dipilih?')"><i class="bi bi-trash"></i> Hapus yang dipilih</button>
<?php endif; ?>
</form>

<div class="modal fade" id="mImport" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
  <form method="post" enctype="multipart/form-data" action="<?= e(url('jadwal', ['a' => 'import'])) ?>"><?= csrf_field() ?>
    <div class="modal-header"><h5 class="modal-title">Impor Jadwal</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body small">
      <p>Kolom: <code>tanggal, sesi, jam_mulai, jam_selesai, mapel, kelas, keterangan</code>.</p>
      <ul>
        <li><code>jam_mulai</code>, <code>jam_selesai</code>: boleh dikosongkan bila <a href="<?= e(url('jadwal', ['a' => 'sesi'])) ?>">waktu sesi</a> sudah diatur; jam diambil dari sesinya.</li>
        <li><code>mapel</code>: kode atau nama <?= e(strtolower(L('mapel'))) ?> (dibuat otomatis bila belum ada).</li>
        <li><code>kelas</code>: nama <?= e(strtolower(L('kelas'))) ?> dipisah koma, atau <code>tingkat:10</code>, atau <code>semua</code>.</li>
        <li>Jadwal yang sudah ada <b>diperbarui</b> (tanggal, jam, keterangan), bukan ditambah lagi, bila <?= e(strtolower(L('mapel'))) ?>, sesi, dan <?= e(strtolower(L('kelas'))) ?>-nya sama persis.</li>
      </ul>
      <a href="<?= e(url('jadwal', ['a' => 'template'])) ?>" class="btn btn-sm btn-outline-success mb-3"><i class="bi bi-download"></i> Unduh template</a>
      <a href="<?= e(url('jadwal', ['a' => 'export'])) ?>" class="btn btn-sm btn-outline-secondary mb-3"><i class="bi bi-download"></i> Unduh jadwal yang ada</a>
      <input type="file" name="file" class="form-control" accept=".xlsx,.csv" required>
    </div>
    <div class="modal-footer"><button class="btn btn-success"><i class="bi bi-upload"></i> Impor</button></div>
  </form>
</div></div></div>
