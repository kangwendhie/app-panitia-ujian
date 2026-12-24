<?php
/**
 * Distribusi soal ke peserta & token ujian.
 *
 * Alur: panitia mengunci soal (final) lalu mendistribusikannya. Pada hari ujian
 * pengawas membuat token untuk ruangnya. Peserta login di portal peserta,
 * memasukkan token, dan naskah soal terbuka selama jam ujian berlangsung.
 */
declare(strict_types=1);

const TOKEN_HURUF = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

/** Pengaturan waktu (menit). */
function cbt_menit(string $key): int
{
    $def = ['cbt_buka_sebelum' => 0, 'cbt_tambahan' => 0, 'cbt_token_menit' => 0];
    return max(0, (int)setting($key, (string)($def[$key] ?? 0)));
}

/** Jendela waktu soal dapat dibuka: [mulai, selesai] sebagai timestamp. */
function jadwal_jendela(array $j): array
{
    $mulai = strtotime($j['tanggal'] . ' ' . $j['jam_mulai']) - cbt_menit('cbt_buka_sebelum') * 60;
    $selesai = strtotime($j['tanggal'] . ' ' . $j['jam_selesai']) + cbt_menit('cbt_tambahan') * 60;
    return [$mulai, $selesai];
}

/** 'belum' | 'berlangsung' | 'selesai' */
function jadwal_status(array $j, ?int $now = null): string
{
    $now = $now ?? time();
    [$a, $b] = jadwal_jendela($j);
    return $now < $a ? 'belum' : ($now > $b ? 'selesai' : 'berlangsung');
}

function token_acak(int $len = 6): string
{
    $t = '';
    for ($i = 0; $i < $len; $i++) {
        $t .= TOKEN_HURUF[random_int(0, strlen(TOKEN_HURUF) - 1)];
    }
    return $t;
}

/** Buat (atau ganti) token untuk jadwal + ruang. */
function token_buat(int $jadwalId, int $ruangId, string $oleh): array
{
    $j = jadwal_get($jadwalId);
    $menit = cbt_menit('cbt_token_menit');
    $berlaku = $menit > 0 ? date('Y-m-d H:i:s', time() + $menit * 60) : null;
    if (!$berlaku && $j) {
        // tanpa rotasi: berlaku sampai akhir jendela ujian
        $berlaku = date('Y-m-d H:i:s', jadwal_jendela($j)[1]);
    }
    $token = token_acak();
    q('INSERT INTO token_ujian (jadwal_id, ruang_id, token, dibuat_at, berlaku_sampai, dibuat_oleh) VALUES (?, ?, ?, ?, ?, ?)
       ON DUPLICATE KEY UPDATE token = VALUES(token), dibuat_at = VALUES(dibuat_at), berlaku_sampai = VALUES(berlaku_sampai), dibuat_oleh = VALUES(dibuat_oleh)',
        [$jadwalId, $ruangId, $token, date('Y-m-d H:i:s'), $berlaku, mb_substr($oleh, 0, 150)]);
    return token_get($jadwalId, $ruangId);
}

function token_get(int $jadwalId, int $ruangId): ?array
{
    return row('SELECT * FROM token_ujian WHERE jadwal_id = ? AND ruang_id = ?', [$jadwalId, $ruangId]);
}

function token_masih_berlaku(?array $t): bool
{
    return $t && (!$t['berlaku_sampai'] || strtotime($t['berlaku_sampai']) >= time());
}

/**
 * Token yang sedang berlaku. Bila rotasi aktif dan token sudah kedaluwarsa
 * selama ujian berlangsung, token baru dibuat otomatis.
 */
function token_aktif(array $j, int $ruangId, string $oleh): ?array
{
    $t = token_get((int)$j['id'], $ruangId);
    if ($t && !token_masih_berlaku($t) && cbt_menit('cbt_token_menit') > 0 && jadwal_status($j) === 'berlangsung') {
        $t = token_buat((int)$j['id'], $ruangId, $oleh . ' (otomatis)');
    }
    return $t;
}

/** Penempatan peserta pada kegiatan aktif. */
function penempatan_peserta(int $ujianId, int $pesertaId): ?array
{
    return row('SELECT pn.*, r.kode ruang_kode, r.nama ruang_nama FROM penempatan pn JOIN ruang r ON r.id = pn.ruang_id WHERE pn.ujian_id = ? AND pn.peserta_id = ?', [$ujianId, $pesertaId]);
}

/** Jadwal yang diikuti seorang peserta (sesuai kelas & sesi). */
function jadwal_untuk_peserta(array $peserta, int $ujianId, ?array $pn): array
{
    $out = [];
    foreach (jadwal_list($ujianId) as $j) {
        if (!in_array((int)$peserta['kelas_id'], $j['kelas_ids'], true)) {
            continue;
        }
        if ($pn && $pn['sesi'] !== null && (int)$pn['sesi'] !== (int)$j['sesi']) {
            continue;
        }
        $out[] = $j;
    }
    return $out;
}

/** Naskah soal yang didistribusikan ke peserta (hanya jenis naskah). */
function naskah_peserta(int $jadwalId): array
{
    return rows("SELECT * FROM soal WHERE jadwal_id = ? AND jenis = 'naskah' ORDER BY created_at", [$jadwalId]);
}

/** Status akses soal peserta di satu jadwal + ruang (untuk pengawas). */
function status_ruang(array $j, int $ruangId): array
{
    $list = peserta_jadwal_ruang($j, $ruangId);
    $akses = [];
    foreach (rows('SELECT * FROM akses_soal WHERE jadwal_id = ?', [$j['id']]) as $a) {
        $akses[(int)$a['peserta_id']] = $a;
    }
    foreach ($list as &$p) {
        $p['akses'] = $akses[(int)$p['id']] ?? null;
    }
    unset($p);
    return $list;
}

/* ---------------------------------------------------------------- pembatas percobaan */

/** Lempar RuntimeException bila kunci sudah terlalu sering gagal. */
function batas_cek(string $kunci, int $maks = 5, int $detik = 300): void
{
    $r = row('SELECT jumlah, terakhir FROM percobaan_login WHERE kunci = ?', [$kunci]);
    if ($r && (int)$r['jumlah'] >= $maks && time() - strtotime($r['terakhir']) < $detik) {
        $sisa = (int)ceil(($detik - (time() - strtotime($r['terakhir']))) / 60);
        throw new RuntimeException("Terlalu banyak percobaan yang salah. Coba lagi dalam $sisa menit.");
    }
}

function batas_gagal(string $kunci, int $detik = 300): void
{
    $r = row('SELECT jumlah, terakhir FROM percobaan_login WHERE kunci = ?', [$kunci]);
    $n = ($r && time() - strtotime($r['terakhir']) < $detik) ? (int)$r['jumlah'] + 1 : 1;
    q('INSERT INTO percobaan_login (kunci, jumlah, terakhir) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE jumlah = VALUES(jumlah), terakhir = VALUES(terakhir)', [$kunci, $n, date('Y-m-d H:i:s')]);
}

function batas_bersih(string $kunci): void
{
    q('DELETE FROM percobaan_login WHERE kunci = ?', [$kunci]);
}

function ip_klien(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

/** URL dasar aplikasi, mis. https://ujian.sekolah.sch.id/ */
function base_url(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return ($https ? 'https' : 'http') . '://' . $host . $dir . '/';
}

/** Durasi tersisa yang mudah dibaca. */
function sisa_waktu(int $detik): string
{
    if ($detik <= 0) {
        return '0 menit';
    }
    $j = intdiv($detik, 3600);
    $m = (int)ceil(($detik % 3600) / 60);
    if ($m === 60) {
        $j++;
        $m = 0;
    }
    return trim(($j ? $j . ' jam ' : '') . ($m ? $m . ' menit' : ''));
}
