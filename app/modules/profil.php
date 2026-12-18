<?php
$title = 'Profil & Password';
if (is_post()) {
    $nama = (string)input('nama');
    $lama = (string)($_POST['password_lama'] ?? '');
    $baru = (string)($_POST['password_baru'] ?? '');
    $ulang = (string)($_POST['password_ulang'] ?? '');
    $hash = val('SELECT password FROM users WHERE id = ?', [$user['id']]);
    if ($nama === '') {
        flash('danger', 'Nama wajib diisi.');
    } elseif ($baru !== '' && !password_verify($lama, (string)$hash)) {
        flash('danger', 'Password lama tidak sesuai.');
    } elseif ($baru !== '' && strlen($baru) < 6) {
        flash('danger', 'Password baru minimal 6 karakter.');
    } elseif ($baru !== $ulang) {
        flash('danger', 'Konfirmasi password baru tidak sama.');
    } else {
        $data = ['nama' => $nama];
        if ($baru !== '') {
            $data['password'] = password_hash($baru, PASSWORD_DEFAULT);
        }
        db_update('users', $data, 'id = ?', [$user['id']]);
        flash('success', 'Profil berhasil diperbarui.');
    }
    redirect(url('profil'));
}
?>
<div class="page-head"><h1><i class="bi bi-key"></i> Profil &amp; Password</h1></div>
<div class="card" style="max-width:560px">
  <div class="card-body">
    <form method="post"><?= csrf_field() ?>
      <div class="mb-3"><label class="form-label">Username</label><input class="form-control" value="<?= e($user['username']) ?>" disabled></div>
      <div class="mb-3"><label class="form-label">Nama</label><input name="nama" class="form-control" value="<?= e($user['nama']) ?>" required></div>
      <hr><p class="small text-muted">Kosongkan bila tidak ingin mengganti password.</p>
      <div class="mb-3"><label class="form-label">Password lama</label><input type="password" name="password_lama" class="form-control" autocomplete="current-password"></div>
      <div class="mb-3"><label class="form-label">Password baru</label><input type="password" name="password_baru" class="form-control" autocomplete="new-password"></div>
      <div class="mb-3"><label class="form-label">Ulangi password baru</label><input type="password" name="password_ulang" class="form-control" autocomplete="new-password"></div>
      <button class="btn btn-primary"><i class="bi bi-save"></i> Simpan</button>
    </form>
  </div>
</div>
