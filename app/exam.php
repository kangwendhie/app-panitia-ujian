<?php
/**
 * Fungsi domain: jadwal, ruang, peserta per jadwal.
 */
declare(strict_types=1);

/** Semua kelas: id => row */
function kelas_all(): array
{
    static $k = null;
    if ($k === null) {
        $k = [];
        foreach (rows('SELECT * FROM kelas ORDER BY tingkat + 0, tingkat, nama') as $r) {
            $k[(int)$r['id']] = $r;
        }
    }
    return $k;
}

/** Ringkas daftar kelas: bila seluruh kelas pada suatu tingkat dipilih, tampilkan "Tingkat X". */
function kelas_label(array $ids): string
{
    $all = kelas_all();
    $ids = array_map('intval', $ids);
    if (!$ids) {
        return '-';
    }
    if (count($ids) === count($all)) {
        return 'Semua ' . L('kelas');
    }
    $byT = [];
    foreach ($all as $id => $k) {
        $byT[(string)$k['tingkat']][] = $id;
    }
    $out = [];
    $used = [];
    foreach ($byT as $t => $kids) {
        if ($t !== '' && count($kids) > 1 && !array_diff($kids, $ids)) {
            $out[] = L('tingkat') . ' ' . $t;
            $used = array_merge($used, $kids);
        }
    }
    foreach ($ids as $id) {
        if (!in_array($id, $used, true) && isset($all[$id])) {
            $out[] = $all[$id]['nama'];
        }
    }
    return implode(', ', $out);
}

/** Ambil satu jadwal lengkap dengan nama mapel & kelas. */
function jadwal_get(int $id): ?array
{
    $j = row('SELECT j.*, m.nama mapel, m.kode mapel_kode FROM jadwal j JOIN mapel m ON m.id = j.mapel_id WHERE j.id = ?', [$id]);
    if ($j) {
        $j['kelas_ids'] = array_map('intval', array_column(rows('SELECT kelas_id FROM jadwal_kelas WHERE jadwal_id = ?', [$id]), 'kelas_id'));
        $j['kelas_label'] = kelas_label($j['kelas_ids']);
    }
    return $j;
}

/** Semua jadwal untuk ujian tertentu. */
function jadwal_list(int $ujianId, ?string $tanggal = null): array
{
    $sql = 'SELECT j.*, m.nama mapel, m.kode mapel_kode FROM jadwal j JOIN mapel m ON m.id = j.mapel_id WHERE j.ujian_id = ?';
    $p = [$ujianId];
    if ($tanggal) {
        $sql .= ' AND j.tanggal = ?';
        $p[] = $tanggal;
    }
    $list = rows($sql . ' ORDER BY j.tanggal, j.sesi, j.jam_mulai, m.nama', $p);
    if (!$list) {
        return [];
    }
    $map = [];
    foreach (rows('SELECT jk.* FROM jadwal_kelas jk JOIN jadwal j ON j.id = jk.jadwal_id WHERE j.ujian_id = ?', [$ujianId]) as $r) {
        $map[(int)$r['jadwal_id']][] = (int)$r['kelas_id'];
    }
    foreach ($list as &$j) {
        $j['kelas_ids'] = $map[(int)$j['id']] ?? [];
        $j['kelas_label'] = kelas_label($j['kelas_ids']);
    }
    return $list;
}

/** Label singkat jadwal untuk dropdown. */
function jadwal_text(array $j): string
{
    return tgl_indo($j['tanggal']) . ' | Sesi ' . $j['sesi'] . ' ' . jam($j['jam_mulai']) . '-' . jam($j['jam_selesai']) . ' | ' . $j['mapel'] . ' (' . $j['kelas_label'] . ')';
}

/** Syarat SQL peserta (alias pn = penempatan, p = peserta) yang mengikuti jadwal. */
function jadwal_peserta_cond(array $j): array
{
    $kids = $j['kelas_ids'] ?: [0];
    return [
        'pn.ujian_id = ? AND p.kelas_id IN (' . in_ph($kids) . ') AND (pn.sesi IS NULL OR pn.sesi = ?)',
        array_merge([(int)$j['ujian_id']], $kids, [(int)$j['sesi']]),
    ];
}

/** Peserta suatu jadwal di satu ruang (urut nomor kursi). */
function peserta_jadwal_ruang(array $j, int $ruangId): array
{
    [$c, $p] = jadwal_peserta_cond($j);
    return rows("SELECT p.*, k.nama kelas, pn.no_kursi, pn.sesi pn_sesi
        FROM penempatan pn JOIN peserta p ON p.id = pn.peserta_id LEFT JOIN kelas k ON k.id = p.kelas_id
        WHERE $c AND pn.ruang_id = ? ORDER BY pn.no_kursi, p.nomor_peserta, p.nama", array_merge($p, [$ruangId]));
}

/** Ruang yang dipakai suatu jadwal beserta jumlah pesertanya. */
function ruang_jadwal(array $j): array
{
    [$c, $p] = jadwal_peserta_cond($j);
    $list = rows("SELECT r.*, COUNT(*) jml, MIN(p.nomor_peserta) no_awal, MAX(p.nomor_peserta) no_akhir
        FROM penempatan pn JOIN peserta p ON p.id = pn.peserta_id JOIN ruang r ON r.id = pn.ruang_id
        WHERE $c GROUP BY r.id ORDER BY r.kode", $p);
    natsort_by($list, 'kode');
    return $list;
}

/** Pengawas yang ditugaskan pada jadwal + ruang. */
function pengawas_tugas(int $jadwalId, int $ruangId): array
{
    $r = row('SELECT p1.nama n1, p1.nip nip1, p2.nama n2, p2.nip nip2 FROM jadwal_pengawas jp
        LEFT JOIN pengawas p1 ON p1.id = jp.pengawas1_id LEFT JOIN pengawas p2 ON p2.id = jp.pengawas2_id
        WHERE jp.jadwal_id = ? AND jp.ruang_id = ?', [$jadwalId, $ruangId]);
    $o = [];
    if ($r && $r['n1']) {
        $o[] = ['nama' => $r['n1'], 'nip' => $r['nip1']];
    }
    if ($r && $r['n2']) {
        $o[] = ['nama' => $r['n2'], 'nip' => $r['nip2']];
    }
    return $o;
}

/** Daftar tanggal ujian dari jadwal. */
function tanggal_ujian(int $ujianId): array
{
    return array_column(rows('SELECT DISTINCT tanggal FROM jadwal WHERE ujian_id = ? ORDER BY tanggal', [$ujianId]), 'tanggal');
}

/* ------------------------------------------------------------ waktu sesi */

/**
 * Waktu tiap sesi untuk satu kegiatan ujian:
 * [sesi => ['mulai' => 'HH:MM', 'selesai' => 'HH:MM', 'jumat_mulai' => ?, 'jumat_selesai' => ?]]
 */
function sesi_waktu(?array $ujian): array
{
    $raw = json_decode((string)($ujian['sesi_waktu'] ?? ''), true);
    $out = [];
    foreach (is_array($raw) ? $raw : [] as $s => $w) {
        if ((int)$s > 0 && is_array($w) && !empty($w['mulai']) && !empty($w['selesai'])) {
            $out[(int)$s] = [
                'mulai'         => (string)$w['mulai'],
                'selesai'       => (string)$w['selesai'],
                'jumat_mulai'   => (string)($w['jumat_mulai'] ?? ''),
                'jumat_selesai' => (string)($w['jumat_selesai'] ?? ''),
            ];
        }
    }
    ksort($out);
    return $out;
}

/** Jam [mulai, selesai] untuk sesi pada tanggal tertentu (jam khusus Jumat bila diatur), atau null. */
function waktu_sesi(array $map, int $sesi, ?string $tanggal = null): ?array
{
    $w = $map[$sesi] ?? null;
    if (!$w) {
        return null;
    }
    if ($tanggal && $w['jumat_mulai'] !== '' && $w['jumat_selesai'] !== '' && date('N', strtotime($tanggal)) === '5') {
        return [$w['jumat_mulai'], $w['jumat_selesai']];
    }
    return [$w['mulai'], $w['selesai']];
}

/** Normalisasi jam "7.30" / "07:30:00" menjadi "07:30", atau '' bila tidak valid. */
function jam_valid(string $v): string
{
    $v = str_replace('.', ':', trim($v));
    if (!preg_match('/^(\d{1,2}):(\d{2})/', $v, $m) || (int)$m[1] > 23 || (int)$m[2] > 59) {
        return '';
    }
    return sprintf('%02d:%02d', (int)$m[1], (int)$m[2]);
}

/* ------------------------------------------------------------ jadwal sama / bentrok */

/**
 * Cari jadwal lain pada kegiatan yang sama yang tidak boleh berdampingan dengan $data:
 * - "sama":    mapel dan sesi yang sama untuk kelas yang sama (jadwal ganda);
 * - "bentrok": kelas yang sama sudah ada ujian di tanggal itu pada jam yang beririsan.
 * $data berisi mapel_id, tanggal, sesi, jam_mulai, jam_selesai. Mengembalikan daftar pesan.
 */
function jadwal_bentrok(int $ujianId, array $data, array $kelasIds, int $kecualiId = 0): array
{
    $kelasIds = array_values(array_unique(array_filter(array_map('intval', $kelasIds))));
    if (!$kelasIds) {
        return [];
    }
    $mulai = jam((string)$data['jam_mulai']) . ':00';
    $selesai = jam((string)$data['jam_selesai']) . ':00';
    $rows = rows('SELECT j.id, j.mapel_id, j.tanggal, j.sesi, j.jam_mulai, j.jam_selesai, m.nama mapel,
            GROUP_CONCAT(k.nama ORDER BY k.nama SEPARATOR \', \') kelas
        FROM jadwal j
        JOIN mapel m ON m.id = j.mapel_id
        JOIN jadwal_kelas jk ON jk.jadwal_id = j.id AND jk.kelas_id IN (' . in_ph($kelasIds) . ')
        JOIN kelas k ON k.id = jk.kelas_id
        WHERE j.ujian_id = ? AND j.id <> ?
          AND ((j.mapel_id = ? AND j.sesi = ?) OR (j.tanggal = ? AND j.jam_mulai < ? AND j.jam_selesai > ?))
        GROUP BY j.id ORDER BY j.tanggal, j.jam_mulai',
        array_merge($kelasIds, [$ujianId, $kecualiId, (int)$data['mapel_id'], (int)$data['sesi'], (string)$data['tanggal'], $selesai, $mulai]));
    $pesan = [];
    foreach ($rows as $r) {
        $waktu = tgl_indo($r['tanggal'], true) . ', sesi ' . (int)$r['sesi'] . ' (' . jam($r['jam_mulai']) . '-' . jam($r['jam_selesai']) . ')';
        if ((int)$r['mapel_id'] === (int)$data['mapel_id'] && (int)$r['sesi'] === (int)$data['sesi']) {
            $pesan[] = 'Jadwal sama: ' . $r['mapel'] . ' sesi ' . (int)$r['sesi'] . ' untuk ' . $r['kelas'] . ' sudah ada pada ' . $waktu . '.';
        } else {
            $pesan[] = 'Bentrok: ' . $r['kelas'] . ' sudah ada ujian ' . $r['mapel'] . ' pada ' . $waktu . '.';
        }
    }
    return $pesan;
}
