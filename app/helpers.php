<?php
/**
 * Fungsi bantu umum.
 */
declare(strict_types=1);

/* ---------------------------------------------------------------- output */

function e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $page = 'dashboard', array $params = []): string
{
    $params = array_merge(['p' => $page], $params);
    return 'index.php?' . http_build_query($params);
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

function back(string $fallback = 'index.php'): never
{
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    // hanya terima referer dari host yang sama
    if ($ref !== '' && parse_url($ref, PHP_URL_HOST) === ($_SERVER['HTTP_HOST'] ?? '')) {
        redirect($ref);
    }
    redirect($fallback);
}

function asset(string $path): string
{
    $file = APP_ROOT . '/' . $path;
    $v = is_file($file) ? filemtime($file) : 1;
    return $path . '?v=' . $v;
}

/* ---------------------------------------------------------------- input */

function input(string $key, $default = null)
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    if (is_array($v) && !is_array($default)) {
        return $default; // larik dibaca dengan input_arr(); di sini dianggap tidak diisi
    }
    return is_string($v) ? trim($v) : $v;
}

function input_int(string $key, int $default = 0): int
{
    $v = input($key);
    return is_numeric($v) ? (int)$v : $default;
}

function input_arr(string $key): array
{
    $v = $_POST[$key] ?? $_GET[$key] ?? [];
    return is_array($v) ? $v : [];
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Ubah string kosong jadi null */
function nn($v)
{
    if (is_string($v)) {
        $v = trim($v);
    }
    return ($v === '' || $v === null) ? null : $v;
}

/**
 * Pesan galat yang aman ditampilkan ke pengguna. Galat database (PDOException) diterjemahkan
 * ke kalimat biasa dan detail teknisnya hanya dicatat di storage/error.log.
 */
function pesan_galat(Throwable $ex): string
{
    if (!$ex instanceof PDOException) {
        return $ex->getMessage();
    }
    error_log((string)$ex);
    return match ((int)($ex->errorInfo[1] ?? 0)) {
        1062 => 'Ada isian yang sudah dipakai data lain (duplikat).',
        1406 => 'Ada isian yang terlalu panjang.',
        1264, 1366, 1292 => 'Ada isian dengan format atau nilai yang tidak valid.',
        1451, 1452 => 'Data terkait tidak ditemukan atau masih dipakai.',
        1054 => 'Struktur data tidak cocok dengan versi aplikasi ini.',
        default => 'Terjadi kesalahan database. Detail dicatat di storage/error.log.',
    };
}

/* ---------------------------------------------------------------- flash & csrf */

function flash(string $type, string $msg): void
{
    $_SESSION['_flash'][] = [$type, $msg];
}

function flashes(): array
{
    $f = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $f;
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    // POST melebihi post_max_size: PHP mengosongkan $_POST & $_FILES
    if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash('danger', 'Ukuran data yang dikirim terlalu besar (batas server: ' . e((string)ini_get('post_max_size')) . '). Perkecil berkas atau naikkan <code>post_max_size</code> dan <code>upload_max_filesize</code> di pengaturan PHP aaPanel.');
        back('index.php');
    }
    $t = $_POST['_token'] ?? '';
    if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
        http_response_code(419);
        exit('Sesi formulir kedaluwarsa. Silakan muat ulang halaman dan coba lagi.');
    }
}

/* ---------------------------------------------------------------- pengaturan */

function settings(bool $reload = false): array
{
    static $cache = null;
    if ($cache === null || $reload) {
        $cache = [];
        foreach (rows('SELECT kunci, nilai FROM pengaturan') as $r) {
            $cache[$r['kunci']] = $r['nilai'];
        }
    }
    return $cache;
}

function setting(string $key, $default = '')
{
    $s = settings();
    return (isset($s[$key]) && $s[$key] !== '') ? $s[$key] : $default;
}

function setting_save(array $data): void
{
    $st = db()->prepare('INSERT INTO pengaturan (kunci, nilai) VALUES (?, ?) ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)');
    foreach ($data as $k => $v) {
        $st->execute([$k, $v]);
    }
    settings(true);
}

/* ---------------------------------------------------------------- jenjang & istilah */

function daftar_jenjang(): array
{
    return [
        'SD'          => 'SD / Sekolah Dasar',
        'MI'          => 'MI / Madrasah Ibtidaiyah',
        'SMP'         => 'SMP / Sekolah Menengah Pertama',
        'MTs'         => 'MTs / Madrasah Tsanawiyah',
        'SMA'         => 'SMA / Sekolah Menengah Atas',
        'MA'          => 'MA / Madrasah Aliyah',
        'SMK'         => 'SMK / Sekolah Menengah Kejuruan',
        'Universitas' => 'Perguruan Tinggi (Universitas/Institut/Sekolah Tinggi/Politeknik)',
    ];
}

function is_pt(): bool
{
    return setting('jenjang', 'SMA') === 'Universitas';
}

/**
 * Istilah yang menyesuaikan jenjang pendidikan, sehingga aplikasi dapat
 * dipakai di SD, SMP, SMA, SMK maupun perguruan tinggi.
 */
function L(string $key): string
{
    static $map = null;
    if ($map === null) {
        $j = setting('jenjang', 'SMA');
        $pt = $j === 'Universitas';
        $map = [
            'peserta_didik' => $pt ? 'Mahasiswa' : 'Siswa',
            'nis'           => $pt ? 'NIM' : 'NIS',
            'nisn'          => $pt ? 'NIK / No. Registrasi' : 'NISN',
            'kelas'         => 'Kelas',
            'tingkat'       => $pt ? 'Semester' : 'Tingkat',
            'jurusan'       => match ($j) {
                'Universitas' => 'Program Studi',
                'SMK'         => 'Kompetensi Keahlian',
                'SMA', 'MA'   => 'Jurusan / Peminatan',
                default       => 'Keterangan',
            },
            'mapel'         => $pt ? 'Mata Kuliah' : 'Mata Pelajaran',
            'tahun'         => $pt ? 'Tahun Akademik' : 'Tahun Pelajaran',
            'pimpinan'      => setting('jabatan_pimpinan', $pt ? 'Dekan' : (in_array($j, ['MI', 'MTs', 'MA'], true) ? 'Kepala Madrasah' : 'Kepala Sekolah')),
            'instansi'      => $pt ? 'Perguruan Tinggi' : (in_array($j, ['MI', 'MTs', 'MA'], true) ? 'Madrasah' : 'Sekolah'),
            'npsn'          => $pt ? 'Kode PT' : (in_array($j, ['MI', 'MTs', 'MA'], true) ? 'NSM / NPSN' : 'NPSN'),
            'nip'           => $pt ? 'NIP/NIDN' : 'NIP',
            'pengampu'      => $pt ? 'Dosen Pengampu' : 'Guru Pengampu',
        ];
    }
    return $map[$key] ?? $key;
}

/** Saran tingkat sesuai jenjang (untuk datalist pada formulir kelas). */
function saran_tingkat(): array
{
    return match (setting('jenjang', 'SMA')) {
        'SD', 'MI'          => ['1', '2', '3', '4', '5', '6'],
        'SMP', 'MTs'        => ['7', '8', '9'],
        'SMA', 'MA', 'SMK'  => ['10', '11', '12', '13'],
        'Universitas'       => ['1', '2', '3', '4', '5', '6', '7', '8'],
        default             => [],
    };
}

/* ---------------------------------------------------------------- ujian aktif */

function ujian_aktif(): ?array
{
    static $u = false;
    if ($u === false) {
        $u = row('SELECT * FROM ujian WHERE aktif = 1 ORDER BY id DESC LIMIT 1');
    }
    return $u;
}

function require_ujian(): array
{
    $u = ujian_aktif();
    if (!$u) {
        if (is_admin()) {
            flash('warning', 'Belum ada kegiatan ujian yang aktif. Buat atau aktifkan kegiatan ujian terlebih dahulu.');
            redirect(url('ujian'));
        }
        flash('warning', 'Belum ada kegiatan ujian yang aktif. Hubungi Admin untuk membuat/mengaktifkan kegiatan ujian.');
        redirect(url('dashboard'));
    }
    return $u;
}

/* ---------------------------------------------------------------- tanggal */

function nama_hari(?string $tgl): string
{
    if (!$tgl) {
        return '';
    }
    $t = strtotime($tgl);
    if ($t === false) {
        return '';
    }
    $h = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    return $h[(int)date('w', $t)];
}

function nama_bulan(int $m): string
{
    return ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'][$m] ?? '';
}

function tgl_indo(?string $tgl, bool $hari = false): string
{
    if (!$tgl || str_starts_with($tgl, '0000')) {
        return '';
    }
    $t = strtotime($tgl);
    if ($t === false) {
        return $tgl; // bukan tanggal: tampilkan apa adanya
    }
    $s = date('j', $t) . ' ' . nama_bulan((int)date('n', $t)) . ' ' . date('Y', $t);
    return $hari ? nama_hari($tgl) . ', ' . $s : $s;
}

function jam(?string $t): string
{
    return $t ? substr($t, 0, 5) : '';
}

/** Mengeja angka (untuk berita acara). */
function terbilang(int $n): string
{
    $a = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];
    if ($n < 0) {
        return 'minus ' . terbilang(-$n);
    }
    if ($n < 12) {
        return $n === 0 ? 'nol' : $a[$n];
    }
    if ($n < 20) {
        return terbilang($n - 10) . ' belas';
    }
    if ($n < 100) {
        return trim(terbilang(intdiv($n, 10)) . ' puluh ' . ($n % 10 ? terbilang($n % 10) : ''));
    }
    if ($n < 200) {
        return trim('seratus ' . ($n - 100 ? terbilang($n - 100) : ''));
    }
    if ($n < 1000) {
        return trim(terbilang(intdiv($n, 100)) . ' ratus ' . ($n % 100 ? terbilang($n % 100) : ''));
    }
    if ($n < 2000) {
        return trim('seribu ' . ($n - 1000 ? terbilang($n - 1000) : ''));
    }
    if ($n < 1000000) {
        return trim(terbilang(intdiv($n, 1000)) . ' ribu ' . ($n % 1000 ? terbilang($n % 1000) : ''));
    }
    return (string)$n;
}

/* ---------------------------------------------------------------- upload */

/**
 * Simpan gambar yang diunggah. Mengembalikan nama file, null bila tidak ada
 * file, atau melempar RuntimeException bila file tidak valid.
 */
function upload_image(string $field, string $subdir, string $prefix, int $maxKb = 2048): ?string
{
    if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Gagal mengunggah file (kode ' . $f['error'] . ').');
    }
    if ($f['size'] > $maxKb * 1024) {
        throw new RuntimeException('Ukuran gambar maksimal ' . $maxKb . ' KB.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'][$mime] ?? null;
    if (!$ext || @getimagesize($f['tmp_name']) === false) {
        throw new RuntimeException('File harus berupa gambar JPG, PNG, WEBP atau GIF.');
    }
    $dir = APP_ROOT . '/uploads/' . $subdir;
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $name = preg_replace('/[^a-z0-9_-]/i', '', $prefix) . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) {
        throw new RuntimeException('Tidak dapat menyimpan file. Periksa izin tulis folder uploads/.');
    }
    return $name;
}

function delete_upload(?string $subdir, ?string $name): void
{
    if ($name && preg_match('/^[a-z0-9_.-]+$/i', $name)) {
        $p = APP_ROOT . '/uploads/' . $subdir . '/' . $name;
        if (is_file($p)) {
            @unlink($p);
        }
    }
}

function upload_url(string $subdir, ?string $name): ?string
{
    if (!$name || !is_file(APP_ROOT . '/uploads/' . $subdir . '/' . $name)) {
        return null;
    }
    return 'uploads/' . $subdir . '/' . rawurlencode($name);
}

/* ---------------------------------------------------------------- halaman */

function paginate(int $total, int $perPage = 25): array
{
    $pages = max(1, (int)ceil($total / $perPage));
    $page = min(max(1, input_int('hal', 1)), $pages);
    return ['page' => $page, 'pages' => $pages, 'offset' => ($page - 1) * $perPage, 'limit' => $perPage, 'total' => $total];
}

function pagination_links(array $pg): string
{
    if ($pg['pages'] <= 1) {
        return '';
    }
    $q = $_GET;
    $html = '<nav><ul class="pagination pagination-sm mb-0">';
    $start = max(1, $pg['page'] - 3);
    $end = min($pg['pages'], $pg['page'] + 3);
    $link = function (int $p, string $label, bool $active = false, bool $disabled = false) use ($q) {
        $q['hal'] = $p;
        $cls = 'page-item' . ($active ? ' active' : '') . ($disabled ? ' disabled' : '');
        return '<li class="' . $cls . '"><a class="page-link" href="index.php?' . e(http_build_query($q)) . '">' . $label . '</a></li>';
    };
    $html .= $link(max(1, $pg['page'] - 1), '&laquo;', false, $pg['page'] === 1);
    if ($start > 1) {
        $html .= $link(1, '1') . ($start > 2 ? '<li class="page-item disabled"><span class="page-link">…</span></li>' : '');
    }
    for ($i = $start; $i <= $end; $i++) {
        $html .= $link($i, (string)$i, $i === $pg['page']);
    }
    if ($end < $pg['pages']) {
        $html .= ($end < $pg['pages'] - 1 ? '<li class="page-item disabled"><span class="page-link">…</span></li>' : '') . $link($pg['pages'], (string)$pg['pages']);
    }
    $html .= $link(min($pg['pages'], $pg['page'] + 1), '&raquo;', false, $pg['page'] === $pg['pages']);
    return $html . '</ul></nav>';
}

/* ---------------------------------------------------------------- form */

function options(array $items, $selected = null, ?string $placeholder = null): string
{
    $html = $placeholder !== null ? '<option value="">' . e($placeholder) . '</option>' : '';
    $sel = is_array($selected) ? array_map('strval', $selected) : [(string)$selected];
    foreach ($items as $k => $v) {
        $html .= '<option value="' . e($k) . '"' . (in_array((string)$k, $sel, true) ? ' selected' : '') . '>' . e($v) . '</option>';
    }
    return $html;
}

function pluck(array $rows, string $val, string $key = 'id'): array
{
    $o = [];
    foreach ($rows as $r) {
        $o[$r[$key]] = $r[$val];
    }
    return $o;
}

function list_kelas(): array
{
    $o = [];
    foreach (rows('SELECT id, nama, jurusan FROM kelas ORDER BY tingkat + 0, tingkat, nama') as $r) {
        $o[$r['id']] = $r['nama'];
    }
    return $o;
}

function list_ruang(): array
{
    $o = [];
    foreach (rows('SELECT id, kode, nama FROM ruang ORDER BY kode') as $r) {
        $o[$r['id']] = $r['kode'] . ' - ' . $r['nama'];
    }
    return $o;
}

/** Nomor urut natural (mis. R2 sebelum R10). */
function natsort_by(array &$rows, string $key): void
{
    usort($rows, fn($a, $b) => strnatcasecmp((string)$a[$key], (string)$b[$key]));
}
