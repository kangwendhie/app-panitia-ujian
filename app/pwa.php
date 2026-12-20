<?php
/**
 * Progressive Web App: tiga aplikasi terpasang terpisah (panitia, peserta, pengawas)
 * dengan manifest, ikon, dan service worker yang sama.
 */

const PWA_THEME = '#12355b';

/** Definisi aplikasi PWA. */
function pwa_apps(): array
{
    return [
        'panitia'  => ['name' => 'Panitia Ujian',  'short' => 'Panitia Ujian', 'start' => 'index.php?p=dashboard', 'color' => '#12355b',
            'desc' => 'Pengelolaan ujian: peserta, jadwal, soal, ruang, pengawas, berita acara, dan cetak dokumen.'],
        'peserta'  => ['name' => 'Portal Peserta Ujian', 'short' => 'Ujian Peserta', 'start' => 'peserta.php', 'color' => '#146c43',
            'desc' => 'Peserta membuka naskah soal dengan token dari pengawas.'],
        'pengawas' => ['name' => 'Portal Pengawas Ujian', 'short' => 'Pengawas Ujian', 'start' => 'pengawas.php', 'color' => '#b45309',
            'desc' => 'Pengawas melihat token ruang dan memantau peserta.'],
    ];
}

/** Isi manifest untuk satu aplikasi. */
function pwa_manifest(string $app): array
{
    $apps = pwa_apps();
    $a = $apps[$app] ?? $apps['panitia'];
    $app = isset($apps[$app]) ? $app : 'panitia';
    $instansi = trim((string)setting('nama_instansi', ''));
    $ic = fn(string $v, string $size, string $purpose = 'any') => ['src' => "assets/icons/$app-$v.png", 'sizes' => $size, 'type' => 'image/png', 'purpose' => $purpose];
    $m = [
        'id'               => $a['start'],
        'name'             => $a['name'] . ($instansi !== '' ? ' - ' . $instansi : ''),
        'short_name'       => $a['short'],
        'description'      => $a['desc'],
        'lang'             => 'id',
        'dir'              => 'ltr',
        'start_url'        => $a['start'],
        'scope'            => './',
        'display'          => 'standalone',
        'display_override' => ['standalone', 'minimal-ui'],
        'orientation'      => 'any',
        'background_color' => '#f3f5f9',
        'theme_color'      => PWA_THEME,
        'categories'       => ['education', 'productivity'],
        'icons'            => [$ic('192', '192x192'), $ic('512', '512x512'), $ic('maskable-512', '512x512', 'maskable')],
    ];
    if ($app === 'panitia') {
        $sc = fn(string $name, string $p) => ['name' => $name, 'url' => 'index.php?p=' . $p, 'icons' => [['src' => 'assets/icons/panitia-192.png', 'sizes' => '192x192', 'type' => 'image/png']]];
        $m['shortcuts'] = [$sc('Pantau & Token', 'pantau'), $sc('Unggah Soal', 'soal'), $sc('Berita Acara', 'berita_acara'), $sc('Cetak Dokumen', 'cetak')];
    }
    return $m;
}

/** Tag <head> untuk PWA. */
function pwa_head(string $app): string
{
    $apps = pwa_apps();
    $app = isset($apps[$app]) ? $app : 'panitia';
    return '<link rel="manifest" href="manifest.php?app=' . $app . '">' . "\n"
        . '<meta name="theme-color" content="' . PWA_THEME . '">' . "\n"
        . '<meta name="mobile-web-app-capable" content="yes">' . "\n"
        . '<meta name="apple-mobile-web-app-capable" content="yes">' . "\n"
        . '<meta name="apple-mobile-web-app-status-bar-style" content="default">' . "\n"
        . '<meta name="apple-mobile-web-app-title" content="' . e($apps[$app]['short']) . '">' . "\n"
        . '<link rel="icon" type="image/png" sizes="32x32" href="' . asset("assets/icons/$app-32.png") . '">' . "\n"
        . '<link rel="apple-touch-icon" href="' . asset("assets/icons/$app-180.png") . '">' . "\n";
}

/** Tombol "Pasang aplikasi" (disembunyikan sampai browser mengizinkan pemasangan). */
function pwa_install_button(string $class = 'btn btn-sm btn-outline-light', bool $selaluLabel = false): string
{
    return '<button type="button" class="' . e($class) . ' d-none" data-pwa-install title="Pasang sebagai aplikasi di perangkat ini"><i class="bi bi-download"></i> <span class="' . ($selaluLabel ? '' : 'd-none d-sm-inline') . '">Pasang aplikasi</span></button>';
}
