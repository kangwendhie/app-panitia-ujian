<?php
/**
 * Inisialisasi aplikasi.
 */
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('APP_NAME', 'Aplikasi Panitia Ujian');
define('APP_VERSION', '1.6.6');

$configFile = APP_ROOT . '/config/config.php';
if (!is_file($configFile)) {
    header('Location: install.php');
    exit;
}
$GLOBALS['APP_CONFIG'] = require $configFile;

date_default_timezone_set($GLOBALS['APP_CONFIG']['timezone'] ?? 'Asia/Jakarta');

$debug = !empty($GLOBALS['APP_CONFIG']['debug']);
error_reporting(E_ALL);
ini_set('display_errors', $debug ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', APP_ROOT . '/storage/error.log');

require APP_ROOT . '/app/db.php';
require APP_ROOT . '/app/helpers.php';
require APP_ROOT . '/app/auth.php';
require APP_ROOT . '/app/exam.php';
require APP_ROOT . '/app/migrate.php';
require APP_ROOT . '/app/soal.php';
require APP_ROOT . '/app/cbt.php';
require APP_ROOT . '/app/pwa.php';

// APP_SESSION === '' berarti tanpa sesi (mis. manifest PWA)
if (session_status() !== PHP_SESSION_ACTIVE && (!defined('APP_SESSION') || APP_SESSION !== '')) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    // tiap portal (panitia, peserta, pengawas) memakai sesi terpisah
    session_name(defined('APP_SESSION') ? APP_SESSION : 'PANITIAUJIAN');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

set_exception_handler(function (Throwable $ex) use ($debug) {
    error_log((string)$ex);
    // buang keluaran halaman yang setengah jadi agar pesan galat tidak menempel di bawahnya
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    try {
        if (function_exists('db') && db()->inTransaction()) {
            db()->rollBack();
        }
    } catch (Throwable) {
    }
    // galat data saat menyimpan formulir: tampilkan pesan yang dapat dipahami lalu kembali
    if ($ex instanceof PDOException && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
        $pesan = match ((int)($ex->errorInfo[1] ?? 0)) {
            1062 => 'Data tidak disimpan karena ada isian yang sudah dipakai data lain (duplikat).',
            1406 => 'Data tidak disimpan karena ada isian yang terlalu panjang.',
            1264, 1366, 1292 => 'Data tidak disimpan karena ada isian dengan format atau nilai yang tidak valid.',
            1451, 1452 => 'Data tidak disimpan karena data terkait tidak ditemukan atau masih dipakai.',
            default => null,
        };
        if ($pesan) {
            flash('danger', $pesan);
            back('index.php');
        }
    }
    http_response_code(500);
    echo '<!doctype html><meta charset="utf-8"><title>Terjadi kesalahan</title>'
        . '<div style="font-family:sans-serif;max-width:720px;margin:60px auto;padding:20px;border:1px solid #f5c2c7;background:#f8d7da;border-radius:8px">'
        . '<h3 style="margin-top:0">Terjadi kesalahan</h3><p>Permintaan tidak dapat diproses. Detail kesalahan dicatat di <code>storage/error.log</code>.</p>'
        . ($debug ? '<pre style="white-space:pre-wrap;font-size:12px">' . htmlspecialchars((string)$ex) . '</pre>' : '')
        . '<p><a href="index.php">Kembali ke beranda</a></p></div>';
});

migrate();
