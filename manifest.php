<?php
/** Web App Manifest (PWA). manifest.php?app=panitia|peserta|pengawas */
declare(strict_types=1);

define('APP_SESSION', ''); // tanpa sesi
require __DIR__ . '/app/bootstrap.php';

header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: no-cache');
echo json_encode(pwa_manifest((string)($_GET['app'] ?? 'panitia')), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
