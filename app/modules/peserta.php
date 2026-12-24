<?php
/**
 * Data peserta ujian.
 */
require_once APP_ROOT . '/app/spreadsheet.php';

$title = 'Peserta Ujian';
$kelasList = list_kelas();
$ua = ujian_aktif();
$importCols = ['nomor_peserta', 'nis', 'nisn', 'nama', 'jk', 'tempat_lahir', 'tgl_lahir', 'kelas', 'tingkat', 'jurusan', 'username', 'password_ujian'];

/** Cari / buat kelas berdasarkan nama (untuk impor). */
$kelasId = function (string $nama, string $tingkat = '', string $jurusan = ''): ?int {
    $nama = trim($nama);
    if ($nama === '') {
        return null;
    }
    $id = val('SELECT id FROM kelas WHERE nama = ?', [$nama]);
    if ($id) {
        return (int)$id;
    }
    return db_insert('kelas', ['nama' => $nama, 'tingkat' => nn($tingkat), 'jurusan' => nn($jurusan)]);
};

$normJk = function ($v): ?string {
    $v = strtoupper(trim((string)$v));
    if ($v === '') {
        return null;
    }
    return in_array($v, ['P', 'PEREMPUAN', 'WANITA', 'F'], true) ? 'P' : 'L';
};

/* ------------------------------------------------------------ aksi POST */
if (is_post()) {
    switch ($action) {
        case 'save':
            $id = input_int('id');
            $data = [
                'nomor_peserta'  => nn(input('nomor_peserta')),
                'nis'            => nn(input('nis')),
                'nisn'           => nn(input('nisn')),
                'nama'           => (string)input('nama'),
                'jk'             => $normJk(input('jk')),
                'tempat_lahir'   => nn(input('tempat_lahir')),
                'tgl_lahir'      => parse_tanggal((string)input('tgl_lahir')),
                'kelas_id'       => isset($kelasList[input_int('kelas_id')]) ? input_int('kelas_id') : null,
                'username'       => nn(input('username')),
                'password_ujian' => nn(input('password_ujian')),
            ];
            try {
                if ($data['nama'] === '') {
                    throw new RuntimeException('Nama peserta wajib diisi.');
                }
                if ($data['nomor_peserta'] && val('SELECT id FROM peserta WHERE nomor_peserta = ? AND id <> ?', [$data['nomor_peserta'], $id])) {
                    throw new RuntimeException('Nomor peserta sudah dipakai peserta lain.');
                }
                if ($data['username'] && val('SELECT id FROM peserta WHERE username = ? AND id <> ?', [$data['username'], $id])) {
                    throw new RuntimeException('Username ujian sudah dipakai peserta lain.');
                }
                $old = $id ? row('SELECT foto FROM peserta WHERE id = ?', [$id]) : null;
                $foto = upload_image('foto', 'foto', 'p' . $id, 1024);
                if ($foto) {
                    $data['foto'] = $foto;
                    delete_upload('foto', $old['foto'] ?? null);
                } elseif (input('hapus_foto') && $old) {
                    $data['foto'] = null;
                    delete_upload('foto', $old['foto']);
                }
                if ($id) {
                    db_update('peserta', $data, 'id = ?', [$id]);
                } else {
                    db_insert('peserta', $data);
                }
                flash('success', 'Data peserta disimpan.');
                redirect(input('lagi') ? url('peserta', ['a' => 'form', 'kelas' => $data['kelas_id']]) : url('peserta', ['kelas' => $data['kelas_id']]));
            } catch (RuntimeException $ex) {
                flash('danger', e(pesan_galat($ex)));
                redirect(url('peserta', ['a' => 'form', 'id' => $id]));
            }
            // no break
        case 'delete':
            $single = input_int('id');
            $ids = array_filter(array_map('intval', $single ? [$single] : input_arr('ids')));
            if ($ids) {
                foreach (rows('SELECT foto FROM peserta WHERE id IN (' . in_ph($ids) . ')', array_values($ids)) as $r) {
                    delete_upload('foto', $r['foto']);
                }
                q('DELETE FROM peserta WHERE id IN (' . in_ph($ids) . ')', array_values($ids));
                flash('success', count($ids) . ' peserta dihapus.');
            }
            back(url('peserta'));
            // no break
        case 'pindah':
            $ids = array_filter(array_map('intval', input_arr('ids')));
            $to = input_int('kelas_tujuan');
            if ($ids && isset($kelasList[$to])) {
                q('UPDATE peserta SET kelas_id = ? WHERE id IN (' . in_ph($ids) . ')', array_merge([$to], array_values($ids)));
                flash('success', count($ids) . ' peserta dipindahkan ke ' . e($kelasList[$to] ?? '') . '.');
            }
            back(url('peserta'));
            // no break
        case 'import':
            try {
                if (empty($_FILES['file']['tmp_name']) || !is_uploaded_file($_FILES['file']['tmp_name'])) {
                    throw new RuntimeException('Pilih file yang akan diimpor.');
                }
                $data = rows_assoc(read_spreadsheet($_FILES['file']['tmp_name'], $_FILES['file']['name']));
                $baru = $upd = 0;
                $err = [];
                db()->beginTransaction();
                foreach ($data as $i => $r) {
                    $nama = trim((string)($r['nama'] ?? $r['nama_lengkap'] ?? $r['nama_peserta'] ?? ''));
                    if ($nama === '') {
                        $err[] = 'Baris ' . ($i + 2) . ': nama kosong';
                        continue;
                    }
                    $nis = nn($r['nis'] ?? $r['nim'] ?? '');
                    $rec = [
                        'nomor_peserta'  => nn($r['nomor_peserta'] ?? $r['no_peserta'] ?? ''),
                        'nis'            => $nis,
                        'nisn'           => nn($r['nisn'] ?? $r['nik'] ?? ''),
                        'nama'           => $nama,
                        'jk'             => $normJk($r['jk'] ?? $r['jenis_kelamin'] ?? $r['l_p'] ?? ''),
                        'tempat_lahir'   => nn($r['tempat_lahir'] ?? ''),
                        'tgl_lahir'      => parse_tanggal($r['tgl_lahir'] ?? $r['tanggal_lahir'] ?? ''),
                        'kelas_id'       => $kelasId((string)($r['kelas'] ?? $r['rombel'] ?? ''), (string)($r['tingkat'] ?? $r['semester'] ?? ''), (string)($r['jurusan'] ?? $r['prodi'] ?? $r['program_studi'] ?? '')),
                        'username'       => nn($r['username'] ?? ''),
                        'password_ujian' => nn($r['password_ujian'] ?? $r['password'] ?? ''),
                    ];
                    // cocokkan data lama agar impor memperbarui, bukan menambah peserta ganda:
                    // nomor peserta, lalu NIS/NIM, lalu NISN, lalu nama yang sama di kelas yang sama
                    $exist = null;
                    if ($rec['nomor_peserta']) {
                        $exist = val('SELECT id FROM peserta WHERE nomor_peserta = ?', [$rec['nomor_peserta']]);
                    }
                    if (!$exist && $nis) {
                        $exist = val('SELECT id FROM peserta WHERE nis = ? ORDER BY id LIMIT 1', [$nis]);
                    }
                    if (!$exist && $rec['nisn']) {
                        $exist = val('SELECT id FROM peserta WHERE nisn = ? ORDER BY id LIMIT 1', [$rec['nisn']]);
                    }
                    if (!$exist) {
                        $exist = val('SELECT id FROM peserta WHERE nama = ? AND kelas_id <=> ? ORDER BY id LIMIT 1', [$nama, $rec['kelas_id']]);
                    }
                    if ($exist) {
                        // jangan timpa nilai lama dengan kosong
                        $rec = array_filter($rec, fn($v) => $v !== null);
                        if (isset($rec['nomor_peserta']) && val('SELECT id FROM peserta WHERE nomor_peserta = ? AND id <> ?', [$rec['nomor_peserta'], $exist])) {
                            $err[] = 'Baris ' . ($i + 2) . ': nomor peserta ganda';
                            continue;
                        }
                    }
                    if (!empty($rec['username']) && val('SELECT id FROM peserta WHERE username = ? AND id <> ?', [$rec['username'], (int)$exist])) {
                        $err[] = 'Baris ' . ($i + 2) . ': username "' . $rec['username'] . '" sudah dipakai peserta lain';
                        continue;
                    }
                    if ($exist) {
                        try {
                            db_update('peserta', $rec, 'id = ?', [$exist]);
                            $upd++;
                        } catch (PDOException) {
                            $err[] = 'Baris ' . ($i + 2) . ': data tidak valid atau terlalu panjang';
                        }
                    } else {
                        try {
                            db_insert('peserta', $rec);
                            $baru++;
                        } catch (PDOException) {
                            $err[] = 'Baris ' . ($i + 2) . ': data tidak valid atau terlalu panjang';
                        }
                    }
                }
                db()->commit();
                flash($err ? 'warning' : 'success', "Impor selesai: <b>$baru</b> peserta baru, <b>$upd</b> diperbarui." . ($err ? '<br><small>' . e(implode(' | ', array_slice($err, 0, 15))) . (count($err) > 15 ? ' ...' : '') . '</small>' : ''));
            } catch (Throwable $ex) {
                if (db()->inTransaction()) {
                    db()->rollBack();
                }
                flash('danger', 'Impor gagal: ' . e(pesan_galat($ex)));
            }
            redirect(url('peserta'));
            // no break
        case 'generate':
            // Buat nomor peserta otomatis
            $prefix = (string)input('prefix', '');
            $digit = max(1, min(8, input_int('digit', 4)));
            $mulai = max(0, input_int('mulai', 1));
            $urut = (string)input('urut', 'kelas');
            $perTingkat = (bool)input('per_tingkat');
            $hanyaKosong = (bool)input('hanya_kosong');
            $kelasSel = array_filter(array_map('intval', input_arr('kelas_ids')));
            $where = $kelasSel ? 'p.kelas_id IN (' . in_ph($kelasSel) . ')' : '1=1';
            $order = match ($urut) {
                'nama'  => 'p.nama',
                'nis'   => 'p.nis, p.nama',
                default => 'k.tingkat + 0, k.tingkat, k.nama, p.nama',
            };
            if ($perTingkat) {
                $order = 'k.tingkat + 0, k.tingkat, ' . $order;
            }
            $list = rows("SELECT p.id, p.nomor_peserta, k.tingkat FROM peserta p LEFT JOIN kelas k ON k.id = p.kelas_id WHERE $where ORDER BY $order", array_values($kelasSel));
            db()->beginTransaction();
            if (!$hanyaKosong) {
                // kosongkan dahulu agar tidak bentrok unique
                $ids = array_column($list, 'id');
                if ($ids) {
                    q('UPDATE peserta SET nomor_peserta = NULL WHERE id IN (' . in_ph($ids) . ')', $ids);
                }
            }
            $n = [];
            $count = 0;
            foreach ($list as $p) {
                if ($hanyaKosong && $p['nomor_peserta']) {
                    continue;
                }
                $grp = $perTingkat ? (string)$p['tingkat'] : '_';
                $n[$grp] = $n[$grp] ?? $mulai;
                do {
                    $pre = str_replace(['{TINGKAT}', '{TAHUN}'], [(string)$p['tingkat'], date('Y')], $prefix);
                    $no = $pre . str_pad((string)$n[$grp], $digit, '0', STR_PAD_LEFT);
                    $n[$grp]++;
                } while (val('SELECT id FROM peserta WHERE nomor_peserta = ? AND id <> ?', [$no, $p['id']]));
                db_update('peserta', ['nomor_peserta' => $no], 'id = ?', [$p['id']]);
                $count++;
            }
            db()->commit();
            flash('success', "Nomor peserta dibuat untuk <b>$count</b> peserta.");
            redirect(url('peserta'));
            // no break
        case 'akun':
            // Buat username/password ujian (mis. untuk CBT) bagi peserta yang belum punya
            $timpa = (bool)input('timpa');
            $sumber = input('sumber', 'nomor');
            $panjang = max(4, min(12, input_int('panjang', 6)));
            $count = 0;
            $semua = rows('SELECT id, nomor_peserta, nis, nisn, username, password_ujian FROM peserta ORDER BY id');
            // username yang tetap dipakai (tidak ditimpa) tidak boleh dipakai ulang
            $dipakai = [];
            foreach ($semua as $p) {
                if ($p['username'] && !$timpa) {
                    $dipakai[mb_strtolower($p['username'])] = true;
                }
            }
            foreach ($semua as $p) {
                $d = [];
                if ($timpa || !$p['username']) {
                    $u = match ($sumber) {
                        'nis'   => $p['nis'],
                        'nisn'  => $p['nisn'],
                        default => $p['nomor_peserta'],
                    };
                    // username harus unik agar setiap peserta bisa masuk
                    if ($u !== null && $u !== '') {
                        $dasar = $u;
                        for ($i = 2; isset($dipakai[mb_strtolower($u)]); $i++) {
                            $u = $dasar . '-' . $i;
                        }
                        $dipakai[mb_strtolower($u)] = true;
                    }
                    $d['username'] = $u ?: null;
                }
                if ($timpa || !$p['password_ujian']) {
                    $chars = 'abcdefghjkmnpqrstuvwxyz23456789';
                    $pw = '';
                    for ($i = 0; $i < $panjang; $i++) {
                        $pw .= $chars[random_int(0, strlen($chars) - 1)];
                    }
                    $d['password_ujian'] = $pw;
                }
                if ($d) {
                    db_update('peserta', $d, 'id = ?', [$p['id']]);
                    $count++;
                }
            }
            flash('success', "Akun ujian dibuat/diperbarui untuk <b>$count</b> peserta.");
            redirect(url('peserta'));
    }
}

if ($action === 'template') {
    send_csv('template_peserta.csv', $importCols, [
        ['', '12345', '0012345678', 'Contoh Nama Peserta', 'L', 'Bandung', '2008-05-17', is_pt() ? 'TI-1A' : 'X-1', is_pt() ? '1' : '10', is_pt() ? 'Teknik Informatika' : '', '', ''],
    ]);
}

if ($action === 'export') {
    $data = rows('SELECT p.nomor_peserta, p.nis, p.nisn, p.nama, p.jk, p.tempat_lahir, p.tgl_lahir, k.nama kelas, k.tingkat, k.jurusan, p.username, p.password_ujian
        FROM peserta p LEFT JOIN kelas k ON k.id = p.kelas_id ORDER BY k.tingkat + 0, k.nama, p.nama');
    send_csv('peserta_' . date('Ymd') . '.csv', $importCols, $data);
}

/* ------------------------------------------------------------ formulir */
if ($action === 'form') {
    $id = input_int('id');
    $p = $id ? row('SELECT * FROM peserta WHERE id = ?', [$id]) : ['kelas_id' => input_int('kelas')];
    $title = $id ? 'Ubah Peserta' : 'Tambah Peserta';
    $foto = upload_url('foto', $p['foto'] ?? null);
    ?>
    <div class="page-head"><h1><i class="bi bi-person"></i> <?= e($title) ?></h1>
      <a href="<?= e(url('peserta')) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Kembali</a></div>
    <div class="card" style="max-width:900px"><div class="card-body">
    <form method="post" enctype="multipart/form-data" action="<?= e(url('peserta', ['a' => 'save'])) ?>"><?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int)$id ?>">
      <div class="row g-3">
        <div class="col-md-4"><label class="form-label">Nomor Peserta</label><input name="nomor_peserta" class="form-control" value="<?= e($p['nomor_peserta'] ?? '') ?>" placeholder="boleh dikosongkan, dapat dibuat otomatis"></div>
        <div class="col-md-4"><label class="form-label"><?= e(L('nis')) ?></label><input name="nis" class="form-control" value="<?= e($p['nis'] ?? '') ?>"></div>
        <div class="col-md-4"><label class="form-label"><?= e(L('nisn')) ?></label><input name="nisn" class="form-control" value="<?= e($p['nisn'] ?? '') ?>"></div>
        <div class="col-md-8"><label class="form-label">Nama Lengkap <span class="text-danger">*</span></label><input name="nama" class="form-control" value="<?= e($p['nama'] ?? '') ?>" required></div>
        <div class="col-md-4"><label class="form-label">Jenis Kelamin</label><select name="jk" class="form-select"><?= options(['L' => 'Laki-laki', 'P' => 'Perempuan'], $p['jk'] ?? '', '-') ?></select></div>
        <div class="col-md-4"><label class="form-label">Tempat Lahir</label><input name="tempat_lahir" class="form-control" value="<?= e($p['tempat_lahir'] ?? '') ?>"></div>
        <div class="col-md-4"><label class="form-label">Tanggal Lahir</label><input type="date" name="tgl_lahir" class="form-control" value="<?= e($p['tgl_lahir'] ?? '') ?>"></div>
        <div class="col-md-4"><label class="form-label"><?= e(L('kelas')) ?></label><select name="kelas_id" class="form-select"><?= options($kelasList, $p['kelas_id'] ?? '', '- pilih -') ?></select></div>
        <div class="col-md-4"><label class="form-label">Username Ujian <small class="text-muted">(opsional, mis. CBT)</small></label><input name="username" class="form-control" value="<?= e($p['username'] ?? '') ?>"></div>
        <div class="col-md-4"><label class="form-label">Password Ujian</label><input name="password_ujian" class="form-control" value="<?= e($p['password_ujian'] ?? '') ?>"></div>
        <div class="col-md-4">
          <label class="form-label">Foto (maks. 1 MB)</label>
          <input type="file" name="foto" class="form-control" accept="image/*">
          <?php if ($foto): ?><div class="mt-2 d-flex align-items-center gap-2"><img src="<?= e($foto) ?>" class="foto-thumb" alt=""><label class="small"><input type="checkbox" name="hapus_foto" value="1"> hapus foto</label></div><?php endif; ?>
        </div>
      </div>
      <div class="mt-4">
        <button class="btn btn-primary"><i class="bi bi-save"></i> Simpan</button>
        <?php if (!$id): ?><button class="btn btn-outline-primary" name="lagi" value="1"><i class="bi bi-plus"></i> Simpan &amp; Tambah Lagi</button><?php endif; ?>
      </div>
    </form>
    </div></div>
    <?php
    return;
}

/* ------------------------------------------------------------ daftar */
$fKelas = input_int('kelas');
$cari = (string)input('cari', '');
$where = ['1=1'];
$params = [];
if ($fKelas) {
    $where[] = 'p.kelas_id = ?';
    $params[] = $fKelas;
}
if ($cari !== '') {
    $where[] = '(p.nama LIKE ? OR p.nomor_peserta LIKE ? OR p.nis LIKE ? OR p.nisn LIKE ?)';
    array_push($params, "%$cari%", "%$cari%", "%$cari%", "%$cari%");
}
$w = implode(' AND ', $where);
$total = (int)val("SELECT COUNT(*) FROM peserta p WHERE $w", $params);
$perPage = in_array(input_int('n', 50), [25, 50, 100, 500], true) ? input_int('n', 50) : 50;
$pg = paginate($total, $perPage);
$uaId = (int)($ua['id'] ?? 0);
$list = rows("SELECT p.*, k.nama kelas, r.kode ruang_kode, pn.no_kursi, pn.sesi
    FROM peserta p
    LEFT JOIN kelas k ON k.id = p.kelas_id
    LEFT JOIN penempatan pn ON pn.peserta_id = p.id AND pn.ujian_id = $uaId
    LEFT JOIN ruang r ON r.id = pn.ruang_id
    WHERE $w ORDER BY k.tingkat + 0, k.nama, p.nomor_peserta, p.nama LIMIT {$pg['limit']} OFFSET {$pg['offset']}", $params);
$tanpaNomor = (int)val('SELECT COUNT(*) FROM peserta WHERE nomor_peserta IS NULL');
?>
<div class="page-head">
  <h1><i class="bi bi-people"></i> Peserta Ujian</h1>
  <a href="<?= e(url('peserta', ['a' => 'form', 'kelas' => $fKelas ?: null])) ?>" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> Tambah</a>
  <button class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#mImport"><i class="bi bi-file-earmark-arrow-up"></i> Impor Excel/CSV</button>
  <div class="btn-group btn-group-sm">
    <button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#mGen"><i class="bi bi-123"></i> Buat Nomor Peserta</button>
    <button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#mAkun"><i class="bi bi-key"></i> Buat Akun Ujian</button>
  </div>
  <a href="<?= e(url('peserta', ['a' => 'export'])) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-download"></i> Ekspor</a>
</div>
<?php if ($tanpaNomor): ?><div class="alert alert-warning py-2 small"><i class="bi bi-exclamation-triangle"></i> <?= $tanpaNomor ?> peserta belum memiliki nomor peserta. Gunakan tombol <b>Buat Nomor Peserta</b>.</div><?php endif; ?>
<div class="card"><div class="card-body">
  <form class="row g-2 mb-3" method="get">
    <input type="hidden" name="p" value="peserta">
    <div class="col-sm-4 col-md-3"><select name="kelas" class="form-select form-select-sm" onchange="this.form.submit()"><?= options($kelasList, $fKelas, 'Semua ' . L('kelas')) ?></select></div>
    <div class="col-sm-5 col-md-4"><input name="cari" class="form-control form-control-sm" placeholder="Cari nama / nomor / <?= e(L('nis')) ?>" value="<?= e($cari) ?>"></div>
    <div class="col-auto"><select name="n" class="form-select form-select-sm" onchange="this.form.submit()"><?= options([25 => 25, 50 => 50, 100 => 100, 500 => 500], $perPage) ?></select></div>
    <div class="col-auto"><button class="btn btn-sm btn-secondary"><i class="bi bi-search"></i></button></div>
    <div class="col-auto ms-auto small text-muted align-self-center">Total: <?= $total ?> peserta</div>
  </form>
  <form method="post" id="fBulk"><?= csrf_field() ?>
  <div class="table-responsive">
    <table class="table table-sm table-hover">
      <thead><tr>
        <th><input type="checkbox" class="form-check-input" data-check-all=".cb-row"></th><th>No</th><th>Foto</th><th>No. Peserta</th><th><?= e(L('nis')) ?></th><th>Nama</th><th>L/P</th><th><?= e(L('kelas')) ?></th><th>Ruang</th><th>Akun Ujian</th><th></th>
      </tr></thead>
      <tbody>
      <?php foreach ($list as $i => $r): $f = upload_url('foto', $r['foto']); ?>
        <tr>
          <td><input type="checkbox" class="form-check-input cb-row" name="ids[]" value="<?= (int)$r['id'] ?>"></td>
          <td><?= $pg['offset'] + $i + 1 ?></td>
          <td><?php if ($f): ?><img src="<?= e($f) ?>" class="foto-thumb" alt=""><?php else: ?><span class="foto-thumb d-inline-block"></span><?php endif; ?></td>
          <td class="fw-semibold"><?= e($r['nomor_peserta']) ?: '<span class="text-danger small">belum ada</span>' ?></td>
          <td><?= e($r['nis']) ?></td>
          <td><?= e($r['nama']) ?></td>
          <td><?= e($r['jk']) ?></td>
          <td><?= e($r['kelas']) ?></td>
          <td><?= $r['ruang_kode'] ? e($r['ruang_kode']) . ' <small class="text-muted">#' . (int)$r['no_kursi'] . ($r['sesi'] ? ' S' . (int)$r['sesi'] : '') . '</small>' : '<span class="text-muted small">-</span>' ?></td>
          <td class="small"><?= $r['username'] ? e($r['username']) . ' / ' . e($r['password_ujian']) : '' ?></td>
          <td class="text-end text-nowrap">
            <a class="btn btn-sm btn-outline-primary" href="<?= e(url('peserta', ['a' => 'form', 'id' => $r['id']])) ?>"><i class="bi bi-pencil"></i></a>
            <button class="btn btn-sm btn-outline-danger" name="id" value="<?= (int)$r['id'] ?>" formaction="<?= e(url('peserta', ['a' => 'delete'])) ?>" onclick="return confirm('Hapus peserta ini?')"><i class="bi bi-trash"></i></button>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$list): ?><tr><td colspan="11" class="text-center text-muted py-4">Belum ada data peserta. Tambahkan manual atau impor dari Excel/CSV.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
  <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center">
    <div class="d-flex flex-wrap gap-2 align-items-center">
      <span class="small text-muted">Yang dipilih:</span>
      <select name="kelas_tujuan" class="form-select form-select-sm" style="width:auto"><?= options($kelasList, null, 'Pindah ke ' . L('kelas') . '...') ?></select>
      <button class="btn btn-sm btn-outline-secondary" formaction="<?= e(url('peserta', ['a' => 'pindah'])) ?>"><i class="bi bi-arrow-left-right"></i> Pindahkan</button>
      <button class="btn btn-sm btn-outline-danger" formaction="<?= e(url('peserta', ['a' => 'delete'])) ?>" onclick="return confirm('Hapus semua peserta yang dipilih?')"><i class="bi bi-trash"></i> Hapus</button>
    </div>
    <?= pagination_links($pg) ?>
  </div>
  </form>
</div></div>

<!-- Modal impor -->
<div class="modal fade" id="mImport" tabindex="-1"><div class="modal-dialog modal-lg"><div class="modal-content">
  <form method="post" enctype="multipart/form-data" action="<?= e(url('peserta', ['a' => 'import'])) ?>"><?= csrf_field() ?>
    <div class="modal-header"><h5 class="modal-title">Impor Peserta dari Excel / CSV</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body small">
      <p>Baris pertama berisi judul kolom berikut (urutan bebas, kolom yang tidak dipakai boleh dihapus; hanya <b>nama</b> yang wajib):</p>
      <table class="table table-sm table-bordered">
        <tr><td><code>nomor_peserta</code></td><td>Nomor peserta (boleh kosong, bisa dibuat otomatis)</td></tr>
        <tr><td><code>nis</code></td><td><?= e(L('nis')) ?></td></tr>
        <tr><td><code>nisn</code></td><td><?= e(L('nisn')) ?></td></tr>
        <tr><td><code>nama</code></td><td>Nama lengkap <b>(wajib)</b></td></tr>
        <tr><td><code>jk</code></td><td>L / P</td></tr>
        <tr><td><code>tempat_lahir</code>, <code>tgl_lahir</code></td><td>Tanggal format YYYY-MM-DD atau DD/MM/YYYY</td></tr>
        <tr><td><code>kelas</code>, <code>tingkat</code>, <code>jurusan</code></td><td><?= e(L('kelas')) ?> dibuat otomatis bila belum ada. <?= e(L('tingkat')) ?> &amp; <?= e(L('jurusan')) ?> opsional.</td></tr>
        <tr><td><code>username</code>, <code>password_ujian</code></td><td>Akun ujian (opsional)</td></tr>
      </table>
      <p>Peserta yang sudah ada <b>diperbarui</b>, bukan ditambah lagi. Peserta dianggap sama bila nomor peserta, <?= e(L('nis')) ?>, <?= e(L('nisn')) ?>, atau nama di <?= e(strtolower(L('kelas'))) ?> yang sama cocok (dicek berurutan). Sel yang dikosongkan tidak menghapus isian lama.</p>
      <a href="<?= e(url('peserta', ['a' => 'template'])) ?>" class="btn btn-sm btn-outline-success mb-3"><i class="bi bi-download"></i> Unduh template</a>
      <input type="file" name="file" class="form-control" accept=".xlsx,.csv" required>
    </div>
    <div class="modal-footer"><button class="btn btn-success"><i class="bi bi-upload"></i> Impor</button></div>
  </form>
</div></div></div>

<!-- Modal generate nomor -->
<div class="modal fade" id="mGen" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
  <form method="post" action="<?= e(url('peserta', ['a' => 'generate'])) ?>" data-confirm="Buat nomor peserta sekarang?"><?= csrf_field() ?>
    <div class="modal-header"><h5 class="modal-title">Buat Nomor Peserta Otomatis</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
      <div class="row g-2">
        <div class="col-8"><label class="form-label small">Awalan (prefix)</label><input name="prefix" class="form-control" value="<?= e(($ua['singkatan'] ?? 'UJ') . '-{TINGKAT}-') ?>"><div class="form-text">Kode yang tersedia: <code>{TINGKAT}</code>, <code>{TAHUN}</code></div></div>
        <div class="col-4"><label class="form-label small">Jumlah digit</label><input type="number" name="digit" class="form-control" value="4" min="1" max="8"></div>
        <div class="col-6"><label class="form-label small">Mulai dari</label><input type="number" name="mulai" class="form-control" value="1" min="0"></div>
        <div class="col-6"><label class="form-label small">Urutkan</label><select name="urut" class="form-select"><?= options(['kelas' => L('kelas') . ', lalu nama', 'nama' => 'Nama (abjad)', 'nis' => L('nis')], 'kelas') ?></select></div>
      </div>
      <div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="per_tingkat" value="1" id="pt" checked><label class="form-check-label small" for="pt">Nomor urut diulang dari awal untuk setiap <?= e(strtolower(L('tingkat'))) ?></label></div>
      <div class="form-check"><input class="form-check-input" type="checkbox" name="hanya_kosong" value="1" id="hk"><label class="form-check-label small" for="hk">Hanya peserta yang belum punya nomor</label></div>
      <label class="form-label small mt-2">Batasi pada <?= e(L('kelas')) ?> (kosongkan = semua):</label>
      <div class="checklist small">
        <?php foreach ($kelasList as $kid => $kn): ?><div class="form-check"><input class="form-check-input" type="checkbox" name="kelas_ids[]" value="<?= $kid ?>" id="gk<?= $kid ?>"><label class="form-check-label" for="gk<?= $kid ?>"><?= e($kn) ?></label></div><?php endforeach; ?>
      </div>
      <div class="form-text">Contoh hasil: <code><?= e(($ua['singkatan'] ?? 'UJ')) ?>-10-0001</code></div>
    </div>
    <div class="modal-footer"><button class="btn btn-primary"><i class="bi bi-gear"></i> Proses</button></div>
  </form>
</div></div></div>

<!-- Modal akun -->
<div class="modal fade" id="mAkun" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
  <form method="post" action="<?= e(url('peserta', ['a' => 'akun'])) ?>"><?= csrf_field() ?>
    <div class="modal-header"><h5 class="modal-title">Buat Akun Ujian (Username/Password)</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
      <p class="small text-muted">Akun dapat dicetak pada kartu ujian, berguna untuk ujian berbasis komputer (CBT).</p>
      <label class="form-label small">Username diambil dari</label>
      <select name="sumber" class="form-select mb-2"><?= options(['nomor' => 'Nomor peserta', 'nis' => L('nis'), 'nisn' => L('nisn')]) ?></select>
      <label class="form-label small">Panjang password acak</label>
      <input type="number" name="panjang" class="form-control mb-2" value="6" min="4" max="12">
      <div class="form-check"><input class="form-check-input" type="checkbox" name="timpa" value="1" id="tp"><label class="form-check-label small" for="tp">Timpa akun yang sudah ada</label></div>
    </div>
    <div class="modal-footer"><button class="btn btn-primary"><i class="bi bi-gear"></i> Proses</button></div>
  </form>
</div></div></div>
