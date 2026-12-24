<?php
/**
 * Manajemen pengguna (khusus Admin).
 */
$title = 'Pengguna';

if (is_post()) {
    if ($action === 'save') {
        $id = input_int('id');
        $data = [
            'nama'     => (string)input('nama'),
            'username' => strtolower((string)input('username')),
            'role'     => input('role') === 'admin' ? 'admin' : 'panitia',
            'aktif'    => input('aktif') ? 1 : 0,
        ];
        $pw = (string)($_POST['password'] ?? '');
        $err = null;
        if ($data['nama'] === '' || !preg_match('/^[a-z0-9._-]{3,50}$/', $data['username'])) {
            $err = 'Nama wajib diisi; username 3-50 karakter (huruf kecil, angka, titik, minus, garis bawah).';
        } elseif (val('SELECT id FROM users WHERE username = ? AND id <> ?', [$data['username'], $id])) {
            $err = 'Username sudah digunakan.';
        } elseif (!$id && strlen($pw) < 6) {
            $err = 'Password minimal 6 karakter.';
        } elseif ($id && $pw !== '' && strlen($pw) < 6) {
            $err = 'Password minimal 6 karakter.';
        } elseif ($id === (int)$user['id'] && ($data['role'] !== 'admin' || !$data['aktif'])) {
            $err = 'Anda tidak dapat menonaktifkan atau menurunkan role akun Anda sendiri.';
        }
        if ($err) {
            flash('danger', e($err));
            redirect(url('users', ['a' => 'form', 'id' => $id]));
        }
        if ($pw !== '') {
            $data['password'] = password_hash($pw, PASSWORD_DEFAULT);
        }
        if ($id) {
            db_update('users', $data, 'id = ?', [$id]);
        } else {
            db_insert('users', $data);
        }
        flash('success', 'Pengguna disimpan.');
        redirect(url('users'));
    }
    if ($action === 'delete') {
        $id = input_int('id');
        if ($id === (int)$user['id']) {
            flash('danger', 'Tidak dapat menghapus akun sendiri.');
        } else {
            q('DELETE FROM users WHERE id = ?', [$id]);
            flash('success', 'Pengguna dihapus.');
        }
        redirect(url('users'));
    }
}

if ($action === 'form') {
    $id = input_int('id');
    $u = $id ? row('SELECT * FROM users WHERE id = ?', [$id]) : null;
    if ($id && !$u) {
        flash('warning', 'Pengguna tidak ditemukan.');
        redirect(url('users'));
    }
    $u = $u ?? ['role' => 'panitia', 'aktif' => 1];
    $title = $id ? 'Ubah Pengguna' : 'Tambah Pengguna';
    ?>
    <div class="page-head"><h1><i class="bi bi-shield-lock"></i> <?= e($title) ?></h1><a href="<?= e(url('users')) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Kembali</a></div>
    <div class="card" style="max-width:560px"><div class="card-body">
    <form method="post" action="<?= e(url('users', ['a' => 'save'])) ?>" autocomplete="off"><?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int)$id ?>">
      <div class="mb-3"><label class="form-label">Nama Lengkap</label><input name="nama" class="form-control" value="<?= e($u['nama'] ?? '') ?>" required></div>
      <div class="mb-3"><label class="form-label">Username</label><input name="username" class="form-control" value="<?= e($u['username'] ?? '') ?>" required pattern="[a-zA-Z0-9._\-]{3,50}"></div>
      <div class="mb-3"><label class="form-label">Password <?= $id ? '<small class="text-muted">(kosongkan bila tidak diganti)</small>' : '' ?></label><input type="password" name="password" class="form-control" <?= $id ? '' : 'required' ?> minlength="6" autocomplete="new-password"></div>
      <div class="mb-3"><label class="form-label">Role</label>
        <select name="role" class="form-select"><?= options(['panitia' => 'Panitia', 'admin' => 'Admin'], $u['role']) ?></select>
        <div class="form-text"><b>Admin</b>: seluruh menu termasuk pengguna, pengaturan, kegiatan ujian &amp; reset data. <b>Panitia</b>: data master, peserta, jadwal, pembagian ruang, pengawas, berita acara &amp; cetak.</div></div>
      <div class="form-check mb-3"><input type="checkbox" class="form-check-input" name="aktif" value="1" id="ak" <?= $u['aktif'] ? 'checked' : '' ?>><label class="form-check-label" for="ak">Aktif (dapat login)</label></div>
      <button class="btn btn-primary"><i class="bi bi-save"></i> Simpan</button>
    </form>
    </div></div>
    <?php
    return;
}

$list = rows('SELECT * FROM users ORDER BY role, nama');
?>
<div class="page-head"><h1><i class="bi bi-shield-lock"></i> Pengguna</h1><a href="<?= e(url('users', ['a' => 'form'])) ?>" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> Tambah Pengguna</a></div>
<div class="card"><div class="card-body table-responsive">
  <table class="table table-hover">
    <thead><tr><th>Nama</th><th>Username</th><th>Role</th><th>Status</th><th>Login terakhir</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($list as $u): ?>
      <tr>
        <td><?= e($u['nama']) ?></td><td><?= e($u['username']) ?></td>
        <td><span class="badge text-bg-<?= $u['role'] === 'admin' ? 'danger' : 'primary' ?>"><?= e(ucfirst($u['role'])) ?></span></td>
        <td><?= $u['aktif'] ? '<span class="badge text-bg-success">Aktif</span>' : '<span class="badge text-bg-secondary">Nonaktif</span>' ?></td>
        <td class="small"><?= $u['last_login'] ? e(date('d/m/Y H:i', strtotime($u['last_login']))) : '-' ?></td>
        <td class="text-end text-nowrap">
          <a class="btn btn-sm btn-outline-primary" href="<?= e(url('users', ['a' => 'form', 'id' => $u['id']])) ?>"><i class="bi bi-pencil"></i></a>
          <?php if ((int)$u['id'] !== (int)$user['id']): ?>
          <form method="post" action="<?= e(url('users', ['a' => 'delete'])) ?>" class="d-inline" data-confirm="Hapus pengguna ini?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div></div>
