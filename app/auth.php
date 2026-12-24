<?php
/**
 * Autentikasi dan otorisasi (role: admin, panitia).
 */
declare(strict_types=1);

function current_user(): ?array
{
    static $u = false;
    if ($u === false) {
        $id = $_SESSION['uid'] ?? null;
        $u = $id ? row('SELECT id, nama, username, role, aktif FROM users WHERE id = ? AND aktif = 1', [$id]) : null;
    }
    return $u;
}

function is_admin(): bool
{
    return (current_user()['role'] ?? '') === 'admin';
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        $_SESSION = [];
        redirect(url('login'));
    }
    // batas waktu sesi tanpa aktivitas: 2 jam
    if (isset($_SESSION['last_seen']) && time() - $_SESSION['last_seen'] > 7200) {
        session_unset();
        flash('warning', 'Sesi berakhir karena tidak ada aktivitas. Silakan masuk kembali.');
        redirect(url('login'));
    }
    $_SESSION['last_seen'] = time();
    return $u;
}

function require_admin(): void
{
    if (!is_admin()) {
        http_response_code(403);
        flash('danger', 'Halaman tersebut hanya dapat diakses oleh Admin.');
        redirect(url('dashboard'));
    }
}

function attempt_login(string $username, string $password): bool
{
    // pembatas percobaan disimpan di database (bukan di sesi) agar tidak bisa dilewati dengan menghapus cookie
    // kunci per username + IP: membatasi tebak-tebakan tanpa membuat akun terkunci dari perangkat lain
    $kunci = 'panitia:' . mb_substr(mb_strtolower(trim($username)), 0, 80) . '|' . ip_klien();
    batas_cek($kunci);
    $u = row('SELECT * FROM users WHERE username = ? AND aktif = 1', [$username]);
    if ($u && password_verify($password, $u['password'])) {
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$u['id'];
        $_SESSION['last_seen'] = time();
        batas_bersih($kunci);
        if (password_needs_rehash($u['password'], PASSWORD_DEFAULT)) {
            db_update('users', ['password' => password_hash($password, PASSWORD_DEFAULT)], 'id = ?', [$u['id']]);
        }
        db_update('users', ['last_login' => date('Y-m-d H:i:s')], 'id = ?', [$u['id']]);
        return true;
    }
    batas_gagal($kunci);
    return false;
}
