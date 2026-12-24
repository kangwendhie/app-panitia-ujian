<?php
/**
 * Aplikasi Panitia Ujian - front controller.
 * Semua halaman diakses melalui index.php?p=<halaman>
 */
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';

// role: null = cukup login, 'admin' = khusus admin, false = tanpa login
$routes = [
    'login'          => ['role' => false],
    'logout'         => ['role' => false],
    'dashboard'      => ['role' => null],
    'profil'         => ['role' => null],
    'users'          => ['role' => 'admin'],
    'pengaturan'     => ['role' => 'admin'],
    'ujian'          => ['role' => 'admin'],
    'data'           => ['role' => 'admin'],
    'kelas'          => ['role' => null, 'file' => 'master'],
    'mapel'          => ['role' => null, 'file' => 'master'],
    'ruang'          => ['role' => null, 'file' => 'master'],
    'pengawas'       => ['role' => null, 'file' => 'master'],
    'peserta'        => ['role' => null],
    'jadwal'         => ['role' => null],
    'soal'           => ['role' => null],
    'pantau'         => ['role' => null],
    'penempatan'     => ['role' => null],
    'tugas_pengawas' => ['role' => null],
    'berita_acara'   => ['role' => null],
    'cetak'          => ['role' => null],
    'print'          => ['role' => null, 'layout' => false],
];

$page = is_string($_GET['p'] ?? null) ? $_GET['p'] : 'dashboard';
if (!isset($routes[$page])) {
    http_response_code(404);
    $page = 'dashboard';
    flash('warning', 'Halaman tidak ditemukan.');
}
$route = $routes[$page];

if ($route['role'] !== false) {
    $user = require_login();
    if ($route['role'] === 'admin') {
        require_admin();
    }
}

if (is_post()) {
    csrf_check();
}

$action = is_string($_GET['a'] ?? null) ? $_GET['a'] : 'index';
$title = '';
$moduleFile = __DIR__ . '/app/modules/' . ($route['file'] ?? $page) . '.php';

if (($route['layout'] ?? true) === false || in_array($page, ['login', 'logout'], true)) {
    require $moduleFile;
    exit;
}

ob_start();
require $moduleFile;
$content = ob_get_clean();

require __DIR__ . '/app/layout/header.php';
echo $content;
require __DIR__ . '/app/layout/footer.php';
