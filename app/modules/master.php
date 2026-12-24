<?php
/**
 * Modul data master generik: kelas, mata pelajaran/kuliah, ruangan, pengawas.
 */
require_once APP_ROOT . '/app/spreadsheet.php';

$defs = [
    'kelas' => [
        'title'  => L('kelas'),
        'icon'   => 'diagram-3',
        'order'  => 't.tingkat + 0, t.tingkat, t.nama',
        'search' => ['nama', 'jurusan', 'tingkat'],
        'unique' => 'nama',
        'cocok'  => ['nama'],
        'help'   => is_pt()
            ? 'Contoh: "TI-1A" tingkat (semester) 1, program studi "Teknik Informatika".'
            : 'Contoh: "X IPA 1" tingkat 10, atau "VII-A" tingkat 7.',
        'fields' => [
            'nama'    => ['label' => 'Nama ' . L('kelas'), 'required' => true],
            'tingkat' => ['label' => L('tingkat'), 'datalist' => saran_tingkat()],
            'jurusan' => ['label' => L('jurusan')],
        ],
        'extra'  => ['Jumlah Peserta' => '(SELECT COUNT(*) FROM peserta p WHERE p.kelas_id = t.id)'],
    ],
    'mapel' => [
        'title'  => L('mapel'),
        'icon'   => 'book',
        'order'  => 't.nama',
        'search' => ['nama', 'kode', 'pengampu'],
        'unique' => null,
        'cocok'  => ['kode', 'nama'],
        'fields' => array_filter([
            'kode' => ['label' => 'Kode'],
            'nama' => ['label' => 'Nama ' . L('mapel'), 'required' => true],
            'pengampu' => ['label' => L('pengampu'), 'help' => 'Lebih dari satu nama dipisah koma. Ditampilkan pada label amplop soal.'],
            'sks'  => is_pt() ? ['label' => 'SKS'] : null,
        ]),
        'extra'  => ['Dipakai di Jadwal' => '(SELECT COUNT(*) FROM jadwal j WHERE j.mapel_id = t.id)'],
    ],
    'ruang' => [
        'title'  => 'Ruangan',
        'icon'   => 'door-open',
        'order'  => 't.kode + 0, t.kode',
        'search' => ['kode', 'nama', 'lokasi'],
        'unique' => 'kode',
        'cocok'  => ['kode'],
        'help'   => 'Kapasitas menentukan jumlah peserta maksimal saat pembagian ruangan otomatis.',
        'fields' => [
            'kode'      => ['label' => 'Kode / No. Ruang', 'required' => true],
            'nama'      => ['label' => 'Nama Ruang', 'required' => true],
            'kapasitas' => ['label' => 'Kapasitas', 'type' => 'number', 'required' => true, 'default' => 20],
            'lokasi'    => ['label' => 'Lokasi / Gedung'],
        ],
        'extra'  => [],
    ],
    'pengawas' => [
        'title'  => 'Pengawas',
        'icon'   => 'person-badge',
        'order'  => 't.nama',
        'search' => ['nama', 'nip', 'jabatan', 'username'],
        'unique' => 'username',
        'cocok'  => ['username', 'nip', 'nama'],
        'fields' => [
            'nama'    => ['label' => 'Nama Lengkap (dengan gelar)', 'required' => true],
            'nip'     => ['label' => L('nip')],
            'jabatan' => ['label' => 'Jabatan / Unit / Asal'],
            'hp'      => ['label' => 'No. HP'],
            'username'       => ['label' => 'Username Portal', 'help' => 'Untuk login di portal pengawas (token ujian). Kosongkan bila tidak perlu.'],
            'password_akses' => ['label' => 'Password Portal'],
        ],
        'extra'  => [],
    ],
];

$def = $defs[$page];
$table = $page;
$title = $def['title'];
$ua = ujian_aktif();
if ($page === 'ruang' && $ua) {
    $def['extra']['Peserta Ditempatkan'] = '(SELECT COUNT(*) FROM penempatan pn WHERE pn.ruang_id = t.id AND pn.ujian_id = ' . (int)$ua['id'] . ')';
}
if ($page === 'pengawas' && $ua) {
    $def['extra']['Jumlah Tugas'] = '(SELECT COUNT(*) FROM jadwal_pengawas jp JOIN jadwal j ON j.id = jp.jadwal_id WHERE j.ujian_id = ' . (int)$ua['id'] . ' AND (jp.pengawas1_id = t.id OR jp.pengawas2_id = t.id))';
}

// panjang maksimal tiap kolom teks, agar isian terlalu panjang ditolak dengan pesan yang jelas
$maxLen = array_column(rows('SELECT COLUMN_NAME c, CHARACTER_MAXIMUM_LENGTH n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]), 'n', 'c');

/** Validasi & ambil data formulir */
$collect = function (array $src) use ($def, $maxLen): array {
    $data = [];
    foreach ($def['fields'] as $k => $f) {
        $v = $src[$k] ?? '';
        $v = trim(is_scalar($v) ? (string)$v : '');
        if (($f['type'] ?? '') === 'number') {
            $v = $v === '' ? ($f['default'] ?? 0) : min(100000, max(0, (int)$v));
        } elseif (!empty($maxLen[$k]) && mb_strlen($v) > (int)$maxLen[$k]) {
            throw new RuntimeException($f['label'] . ' maksimal ' . (int)$maxLen[$k] . ' karakter.');
        }
        if (!empty($f['required']) && ($v === '' || $v === null)) {
            throw new RuntimeException($f['label'] . ' wajib diisi.');
        }
        $data[$k] = is_string($v) ? nn($v) : $v;
    }
    return $data;
};

/* ------------------------------------------------------------ aksi POST */
if (is_post()) {
    if ($action === 'save') {
        $id = input_int('id');
        try {
            $data = $collect($_POST);
            if ($page === 'pengawas') {
                if ($data['username'] !== null && !preg_match('/^[A-Za-z0-9._-]{3,60}$/', $data['username'])) {
                    throw new RuntimeException('Username hanya boleh huruf, angka, titik, garis bawah, atau strip (3-60 karakter).');
                }
                if ($data['username'] !== null && $data['password_akses'] === null) {
                    $data['password_akses'] = strtolower(token_acak(6));
                }
            }
            if ($def['unique'] && $data[$def['unique']] !== null) {
                $dup = val("SELECT id FROM `$table` WHERE `{$def['unique']}` = ? AND id <> ?", [$data[$def['unique']], $id]);
                if ($dup) {
                    throw new RuntimeException($def['fields'][$def['unique']]['label'] . ' "' . $data[$def['unique']] . '" sudah digunakan.');
                }
            }
            if ($id) {
                db_update($table, $data, 'id = ?', [$id]);
            } else {
                db_insert($table, $data);
            }
            flash('success', 'Data ' . e($def['title']) . ' berhasil disimpan.');
            if (input('lagi')) {
                redirect(url($page, ['a' => 'form']));
            }
            redirect(url($page));
        } catch (RuntimeException $ex) {
            flash('danger', e(pesan_galat($ex)));
            redirect(url($page, ['a' => 'form', 'id' => $id]));
        }
    }
    if ($action === 'akun' && $page === 'pengawas') {
        $semua = input_int('reset') === 1;
        $dipakai = array_flip(array_map('strtolower', array_filter(array_column(rows('SELECT username FROM pengawas'), 'username'))));
        $n = 0;
        foreach (rows('SELECT * FROM pengawas ORDER BY nama') as $g) {
            $upd = [];
            if (!$g['username']) {
                $nama = preg_replace('/,.*$/', '', (string)$g['nama']);
                $kata = array_values(array_filter(preg_split('/\s+/', $nama), fn($w) => $w !== '' && !str_ends_with($w, '.')));
                $dasar = strtolower(preg_replace('/[^A-Za-z0-9]/', '', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $kata[0] ?? '') ?: '')) ?: 'pengawas';
                $dasar = substr($dasar, 0, 20);
                $u = $dasar;
                for ($i = 2; isset($dipakai[$u]); $i++) {
                    $u = $dasar . $i;
                }
                $dipakai[$u] = true;
                $upd['username'] = $u;
            }
            if ($semua || !$g['password_akses'] || isset($upd['username'])) {
                $upd['password_akses'] = strtolower(token_acak(6));
                $upd['sesi_login'] = null;
            }
            if ($upd) {
                db_update('pengawas', $upd, 'id = ?', [$g['id']]);
                $n++;
            }
        }
        flash('success', $n ? "Akun portal dibuat/diperbarui untuk $n pengawas. Cetak daftar akun untuk dibagikan." : 'Semua pengawas sudah memiliki akun portal.');
        redirect(url($page));
    }
    if ($action === 'delete') {
        $single = input_int('id');
        $ids = array_filter(array_map('intval', $single ? [$single] : input_arr('ids')));
        if ($ids) {
            q("DELETE FROM `$table` WHERE id IN (" . in_ph($ids) . ')', array_values($ids));
            if ($page === 'mapel') {
                soal_bersihkan(); // berkas soal dari jadwal yang ikut terhapus
            }
            flash('success', count($ids) . ' data dihapus.');
        }
        redirect(url($page));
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
                try {
                    $rec = $collect($r);
                    // cocokkan dengan data lama (kolom kunci berurutan) agar impor memperbarui, bukan menggandakan
                    $exist = null;
                    foreach ($def['cocok'] as $kk) {
                        if (($rec[$kk] ?? null) !== null && ($exist = val("SELECT id FROM `$table` WHERE `$kk` = ? ORDER BY id LIMIT 1", [$rec[$kk]]))) {
                            break;
                        }
                    }
                    if ($exist) {
                        // sel kosong di file tidak menghapus isian lama
                        $rec = array_filter($rec, fn($v) => $v !== null);
                        if ($def['unique'] && isset($rec[$def['unique']]) && val("SELECT id FROM `$table` WHERE `{$def['unique']}` = ? AND id <> ?", [$rec[$def['unique']], $exist])) {
                            throw new RuntimeException($def['fields'][$def['unique']]['label'] . ' "' . $rec[$def['unique']] . '" sudah dipakai data lain.');
                        }
                        db_update($table, $rec, 'id = ?', [$exist]);
                        $upd++;
                    } else {
                        db_insert($table, $rec);
                        $ok++;
                    }
                } catch (RuntimeException $ex) {
                    $err[] = 'Baris ' . ($i + 2) . ': ' . pesan_galat($ex);
                }
            }
            db()->commit();
            flash($err ? 'warning' : 'success', "Impor selesai: $ok data baru, $upd diperbarui." . ($err ? '<br><small>' . e(implode(' | ', array_slice($err, 0, 10))) . '</small>' : ''));
        } catch (RuntimeException $ex) {
            if (db()->inTransaction()) {
                db()->rollBack();
            }
            flash('danger', e(pesan_galat($ex)));
        }
        redirect(url($page));
    }
}

if ($action === 'template') {
    $cols = array_keys($def['fields']);
    send_csv('template_' . $page . '.csv', $cols, []);
}

if ($action === 'export') {
    $cols = array_keys($def['fields']);
    send_csv($page . '_' . date('Ymd') . '.csv', $cols, rows('SELECT `' . implode('`,`', $cols) . "` FROM `$table` t ORDER BY {$def['order']}"));
}

/* ------------------------------------------------------------ formulir */
if ($action === 'form') {
    $id = input_int('id');
    $rec = $id ? row("SELECT * FROM `$table` WHERE id = ?", [$id]) : null;
    $title = ($rec ? 'Ubah ' : 'Tambah ') . $def['title'];
    ?>
    <div class="page-head"><h1><i class="bi bi-<?= $def['icon'] ?>"></i> <?= e($title) ?></h1>
      <a href="<?= e(url($page)) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Kembali</a></div>
    <div class="card" style="max-width:640px"><div class="card-body">
      <?php if (!empty($def['help'])): ?><div class="alert alert-info py-2 small"><?= e($def['help']) ?></div><?php endif; ?>
      <form method="post" action="<?= e(url($page, ['a' => 'save'])) ?>"><?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int)$id ?>">
        <?php foreach ($def['fields'] as $k => $f): ?>
          <div class="mb-3">
            <label class="form-label"><?= e($f['label']) ?><?= !empty($f['required']) ? ' <span class="text-danger">*</span>' : '' ?></label>
            <input type="<?= $f['type'] ?? 'text' ?>" name="<?= $k ?>" class="form-control" value="<?= e($rec[$k] ?? ($f['default'] ?? '')) ?>"<?= !empty($maxLen[$k]) ? ' maxlength="' . (int)$maxLen[$k] . '"' : '' ?><?= ($f['type'] ?? '') === 'number' ? ' min="0" max="100000"' : '' ?> <?= !empty($f['required']) ? 'required' : '' ?> <?= !empty($f['datalist']) ? 'list="dl_' . $k . '"' : '' ?>>
            <?php if (!empty($f['help'])): ?><div class="form-text"><?= e($f['help']) ?></div><?php endif; ?>
            <?php if (!empty($f['datalist'])): ?><datalist id="dl_<?= $k ?>"><?php foreach ($f['datalist'] as $o): ?><option value="<?= e($o) ?>"><?php endforeach; ?></datalist><?php endif; ?>
          </div>
        <?php endforeach; ?>
        <button class="btn btn-primary"><i class="bi bi-save"></i> Simpan</button>
        <?php if (!$rec): ?><button class="btn btn-outline-primary" name="lagi" value="1"><i class="bi bi-plus"></i> Simpan &amp; Tambah Lagi</button><?php endif; ?>
      </form>
    </div></div>
    <?php
    return;
}

/* ------------------------------------------------------------ daftar */
$cari = (string)input('cari', '');
$where = '1=1';
$params = [];
if ($cari !== '') {
    $where = '(' . implode(' OR ', array_map(fn($c) => "t.`$c` LIKE ?", $def['search'])) . ')';
    $params = array_fill(0, count($def['search']), '%' . $cari . '%');
}
$total = (int)val("SELECT COUNT(*) FROM `$table` t WHERE $where", $params);
$pg = paginate($total, 50);
$extraSql = '';
foreach ($def['extra'] as $lbl => $sql) {
    $extraSql .= ", $sql AS `" . md5($lbl) . '`';
}
$list = rows("SELECT t.* $extraSql FROM `$table` t WHERE $where ORDER BY {$def['order']} LIMIT {$pg['limit']} OFFSET {$pg['offset']}", $params);
?>
<div class="page-head">
  <h1><i class="bi bi-<?= $def['icon'] ?>"></i> Data <?= e($def['title']) ?></h1>
  <a href="<?= e(url($page, ['a' => 'form'])) ?>" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> Tambah</a>
  <button class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#mImport"><i class="bi bi-file-earmark-arrow-up"></i> Impor</button>
  <a href="<?= e(url($page, ['a' => 'export'])) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-download"></i> Ekspor CSV</a>
  <?php if ($page === 'pengawas'): ?>
    <div class="dropdown d-inline-block">
      <button class="btn btn-outline-primary btn-sm dropdown-toggle" data-bs-toggle="dropdown"><i class="bi bi-key"></i> Akun Portal</button>
      <div class="dropdown-menu dropdown-menu-end p-2" style="min-width:280px">
        <form method="post" action="<?= e(url($page, ['a' => 'akun'])) ?>" class="mb-2"><?= csrf_field() ?><button class="btn btn-sm btn-primary w-100"><i class="bi bi-person-plus"></i> Buat akun yang belum ada</button></form>
        <form method="post" action="<?= e(url($page, ['a' => 'akun'])) ?>" class="mb-2" data-confirm="Buat password baru untuk SEMUA pengawas? Password lama tidak berlaku lagi."><?= csrf_field() ?><input type="hidden" name="reset" value="1"><button class="btn btn-sm btn-outline-danger w-100"><i class="bi bi-arrow-repeat"></i> Reset semua password</button></form>
        <a class="btn btn-sm btn-outline-secondary w-100" target="_blank" href="<?= e(url('print', ['t' => 'akun_pengawas'])) ?>"><i class="bi bi-printer"></i> Cetak daftar akun</a>
        <div class="small text-muted mt-2">Portal pengawas: <?= e(base_url()) ?>pengawas.php</div>
      </div>
    </div>
  <?php endif; ?>
</div>
<div class="card">
  <div class="card-body">
    <form class="row g-2 mb-3" method="get">
      <input type="hidden" name="p" value="<?= e($page) ?>">
      <div class="col-sm-6 col-md-4"><input name="cari" class="form-control form-control-sm" placeholder="Cari..." value="<?= e($cari) ?>"></div>
      <div class="col-auto"><button class="btn btn-sm btn-secondary"><i class="bi bi-search"></i></button></div>
      <div class="col-auto ms-auto small text-muted align-self-center">Total: <?= $total ?> data</div>
    </form>
    <form method="post" action="<?= e(url($page, ['a' => 'delete'])) ?>" data-confirm="Hapus data yang dipilih? Data terkait juga akan terhapus."><?= csrf_field() ?>
    <div class="table-responsive">
      <table class="table table-sm table-hover">
        <thead><tr>
          <th style="width:30px"><input type="checkbox" class="form-check-input" data-check-all=".cb-row"></th>
          <th style="width:40px">No</th>
          <?php foreach ($def['fields'] as $f): ?><th><?= e($f['label']) ?></th><?php endforeach; ?>
          <?php foreach ($def['extra'] as $lbl => $_): ?><th class="text-center"><?= e($lbl) ?></th><?php endforeach; ?>
          <th style="width:90px"></th>
        </tr></thead>
        <tbody>
        <?php foreach ($list as $i => $r): ?>
          <tr>
            <td><input type="checkbox" class="form-check-input cb-row" name="ids[]" value="<?= (int)$r['id'] ?>"></td>
            <td><?= $pg['offset'] + $i + 1 ?></td>
            <?php foreach ($def['fields'] as $k => $f): ?><td><?= e($r[$k]) ?></td><?php endforeach; ?>
            <?php foreach ($def['extra'] as $lbl => $_): ?><td class="text-center"><?= (int)$r[md5($lbl)] ?></td><?php endforeach; ?>
            <td class="text-end text-nowrap">
              <a class="btn btn-sm btn-outline-primary" href="<?= e(url($page, ['a' => 'form', 'id' => $r['id']])) ?>" title="Ubah"><i class="bi bi-pencil"></i></a>
              <button class="btn btn-sm btn-outline-danger" name="id" value="<?= (int)$r['id'] ?>" title="Hapus"><i class="bi bi-trash"></i></button>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$list): ?><tr><td colspan="20" class="text-center text-muted py-4">Belum ada data.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
    <div class="d-flex justify-content-between align-items-center">
      <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i> Hapus yang dipilih</button>
      <?= pagination_links($pg) ?>
    </div>
    </form>
  </div>
</div>

<div class="modal fade" id="mImport" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
  <form method="post" enctype="multipart/form-data" action="<?= e(url($page, ['a' => 'import'])) ?>"><?= csrf_field() ?>
    <div class="modal-header"><h5 class="modal-title">Impor <?= e($def['title']) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
      <p class="small">Gunakan file <b>.xlsx</b> atau <b>.csv</b> dengan baris pertama berisi judul kolom:
        <code><?= e(implode(', ', array_keys($def['fields']))) ?></code>.
        Data yang sudah ada <b>diperbarui</b>, bukan ditambah lagi. Data dianggap sama bila
        <?= implode(' atau ', array_map(fn($k) => '<code>' . e($k) . '</code>', $def['cocok'])) ?> sama (dicek berurutan). Sel yang dikosongkan tidak menghapus isian lama.</p>
      <a href="<?= e(url($page, ['a' => 'template'])) ?>" class="btn btn-sm btn-outline-success mb-3"><i class="bi bi-download"></i> Unduh template</a>
      <input type="file" name="file" class="form-control" accept=".xlsx,.csv" required>
    </div>
    <div class="modal-footer"><button class="btn btn-success"><i class="bi bi-upload"></i> Impor</button></div>
  </form>
</div></div></div>
