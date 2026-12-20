<?php
/**
 * Fungsi bantu berkas soal. Berkas disimpan di storage/soal/ (tidak dapat
 * diakses langsung dari web) dan hanya bisa diunduh lewat aplikasi setelah login.
 */
declare(strict_types=1);

function soal_jenis(): array
{
    return [
        'naskah'       => 'Naskah Soal',
        'kunci'        => 'Kunci Jawaban',
        'kisi'         => 'Kisi-kisi',
        'lembar_jawab' => 'Lembar Jawaban',
        'lainnya'      => 'Lainnya',
    ];
}

/** Ekstensi yang diizinkan => tipe Content-Type saat diunduh. */
function soal_ekstensi(): array
{
    return [
        'pdf'  => 'application/pdf',
        'doc'  => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls'  => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'ppt'  => 'application/vnd.ms-powerpoint',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'odt'  => 'application/vnd.oasis.opendocument.text',
        'ods'  => 'application/vnd.oasis.opendocument.spreadsheet',
        'rtf'  => 'application/rtf',
        'txt'  => 'text/plain',
        'zip'  => 'application/zip',
        'rar'  => 'application/vnd.rar',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
    ];
}

function soal_dir(): string
{
    $d = APP_ROOT . '/storage/soal';
    if (!is_dir($d)) {
        mkdir($d, 0750, true);
    }
    if (!is_file($d . '/.htaccess')) {
        @file_put_contents($d . '/.htaccess', "Require all denied\n");
    }
    return $d;
}

/** Ubah nilai php.ini seperti "8M" menjadi byte. */
function ini_bytes(string $v): int
{
    $v = trim($v);
    if ($v === '') {
        return 0;
    }
    $n = (int)$v;
    return match (strtolower(substr($v, -1))) {
        'g' => $n * 1024 ** 3,
        'm' => $n * 1024 ** 2,
        'k' => $n * 1024,
        default => $n,
    };
}

/** Batas ukuran unggah efektif (byte): yang terkecil dari pengaturan aplikasi dan php.ini. */
function soal_batas_ukuran(): int
{
    $app = max(1, (int)setting('soal_maks_mb', '20')) * 1024 * 1024;
    $lim = [$app];
    foreach (['upload_max_filesize', 'post_max_size'] as $k) {
        $b = ini_bytes((string)ini_get($k));
        if ($b > 0) {
            $lim[] = $b;
        }
    }
    return min($lim);
}

function format_bytes(int $b): string
{
    if ($b >= 1048576) {
        return number_format($b / 1048576, 1, ',', '.') . ' MB';
    }
    return number_format(max(1, (int)round($b / 1024)), 0, ',', '.') . ' KB';
}

/**
 * Simpan satu berkas dari $_FILES (bentuk tunggal). Mengembalikan
 * [file, nama_asli, ukuran] atau melempar RuntimeException.
 */
function soal_simpan(array $f): array
{
    $nama = (string)($f['name'] ?? '');
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $msg = match ($f['error'] ?? 0) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'ukuran melebihi batas server (' . format_bytes(soal_batas_ukuran()) . ')',
            UPLOAD_ERR_PARTIAL => 'terunggah sebagian, coba lagi',
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'server tidak dapat menyimpan file sementara',
            default => 'gagal diunggah',
        };
        throw new RuntimeException($nama . ': ' . $msg . '.');
    }
    if (!is_uploaded_file($f['tmp_name'])) {
        throw new RuntimeException($nama . ': file tidak valid.');
    }
    if ($f['size'] > soal_batas_ukuran()) {
        throw new RuntimeException($nama . ': ukuran maksimal ' . format_bytes(soal_batas_ukuran()) . '.');
    }
    $ext = strtolower(pathinfo($nama, PATHINFO_EXTENSION));
    if (!isset(soal_ekstensi()[$ext])) {
        throw new RuntimeException($nama . ': format tidak diizinkan. Gunakan ' . implode(', ', array_keys(soal_ekstensi())) . '.');
    }
    // tolak berkas yang isinya skrip/HTML walau ekstensinya disamarkan
    $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (preg_match('#(php|html|x-sh|x-shellscript|x-executable|x-dosexec|javascript)#i', $mime)) {
        throw new RuntimeException($nama . ': isi berkas tidak diizinkan.');
    }
    $file = date('Ymd') . '_' . bin2hex(random_bytes(10)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], soal_dir() . '/' . $file)) {
        throw new RuntimeException($nama . ': gagal disimpan. Periksa izin tulis folder storage/.');
    }
    @chmod(soal_dir() . '/' . $file, 0640);
    $asli = preg_replace('/[\x00-\x1F\x7F"\\\\\/]+/u', '_', basename($nama));
    return [$file, mb_substr($asli !== '' ? $asli : $file, 0, 250), (int)$f['size']];
}

function soal_path(string $file): ?string
{
    if (!preg_match('/^[A-Za-z0-9_]+\.[a-z0-9]+$/', $file)) {
        return null;
    }
    $p = soal_dir() . '/' . $file;
    return is_file($p) ? $p : null;
}

function soal_hapus_file(?string $file): void
{
    if ($file && ($p = soal_path($file))) {
        @unlink($p);
    }
}

/** Hapus berkas di storage/soal yang tidak lagi tercatat di database (mis. setelah jadwal dihapus). */
function soal_bersihkan(): int
{
    $ada = array_flip(array_column(rows('SELECT file FROM soal'), 'file'));
    $n = 0;
    foreach (glob(soal_dir() . '/*') ?: [] as $p) {
        $b = basename($p);
        if ($b[0] !== '.' && is_file($p) && !isset($ada[$b])) {
            @unlink($p);
            $n++;
        }
    }
    return $n;
}

/** Nama berkas yang rapi untuk diunduh. */
function soal_nama_unduh(array $s, array $j): string
{
    $ext = strtolower(pathinfo($s['file'], PATHINFO_EXTENSION));
    $base = $j['mapel'] . ' - ' . $j['kelas_label'] . ' - ' . (soal_jenis()[$s['jenis']] ?? $s['jenis']);
    $base = trim(preg_replace('/[^\pL\pN ,._()-]+/u', '_', $base));
    return mb_substr($base, 0, 150) . '.' . $ext;
}

/** Kirim berkas ke browser. */
function soal_kirim(string $path, string $downloadName, bool $inline = false): never
{
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $type = soal_ekstensi()[$ext] ?? 'application/octet-stream';
    $inline = $inline && in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true);
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: ' . ($inline ? $type : 'application/octet-stream'));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    $ascii = preg_replace('/[^A-Za-z0-9 ._()-]/', '_', $downloadName);
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($downloadName));
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}
