<?php
/**
 * Data contoh untuk mencoba aplikasi (dipanggil dari installer).
 */
declare(strict_types=1);

function seed_demo(PDO $pdo, string $jenjang): void
{
    $pt = $jenjang === 'Universitas';
    $kelas = match ($jenjang) {
        'SD', 'MI'         => [['6A', '6', ''], ['6B', '6', ''], ['5A', '5', ''], ['5B', '5', '']],
        'SMP', 'MTs'       => [['IX-A', '9', ''], ['IX-B', '9', ''], ['VIII-A', '8', ''], ['VIII-B', '8', '']],
        'SMK'              => [['XII TKJ 1', '12', 'Teknik Komputer dan Jaringan'], ['XII AKL 1', '12', 'Akuntansi dan Keuangan Lembaga'], ['XI TKJ 1', '11', 'Teknik Komputer dan Jaringan'], ['XI AKL 1', '11', 'Akuntansi dan Keuangan Lembaga']],
        'Universitas'      => [['TI-1A', '1', 'Teknik Informatika'], ['TI-1B', '1', 'Teknik Informatika'], ['SI-3A', '3', 'Sistem Informasi'], ['SI-3B', '3', 'Sistem Informasi']],
        default            => [['XII-1', '12', 'IPA'], ['XII-2', '12', 'IPS'], ['XI-1', '11', 'IPA'], ['XI-2', '11', 'IPS']],
    };
    $mapel = $pt
        ? [['IF101', 'Algoritma dan Pemrograman', '3'], ['IF102', 'Matematika Diskrit', '3'], ['SI301', 'Basis Data', '3'], ['SI302', 'Analisis Sistem', '3']]
        : [['MTK', 'Matematika', null], ['BIN', 'Bahasa Indonesia', null], ['BIG', 'Bahasa Inggris', null], ['IPA', 'Ilmu Pengetahuan Alam', null]];

    $st = $pdo->prepare('INSERT INTO kelas (nama, tingkat, jurusan) VALUES (?, ?, ?)');
    $kelasIds = [];
    foreach ($kelas as $k) {
        $st->execute([$k[0], $k[1], $k[2] ?: null]);
        $kelasIds[] = [(int)$pdo->lastInsertId(), $k[1]];
    }
    $st = $pdo->prepare('INSERT INTO mapel (kode, nama, sks) VALUES (?, ?, ?)');
    $mapelIds = [];
    foreach ($mapel as $m) {
        $st->execute($m);
        $mapelIds[] = (int)$pdo->lastInsertId();
    }
    $st = $pdo->prepare('INSERT INTO ruang (kode, nama, kapasitas, lokasi) VALUES (?, ?, ?, ?)');
    for ($i = 1; $i <= 5; $i++) {
        $st->execute([sprintf('R%02d', $i), ($pt ? 'Ruang Kuliah ' : 'Ruang Kelas ') . $i, 20, 'Gedung ' . ($i <= 3 ? 'A' : 'B')]);
    }
    $st = $pdo->prepare('INSERT INTO pengawas (nama, nip, jabatan) VALUES (?, ?, ?)');
    foreach (['Ahmad Fauzi, S.Pd.', 'Siti Rahmawati, S.Pd.', 'Budi Santoso, M.Pd.', 'Dewi Lestari, S.Si.', 'Eko Prasetyo, S.Kom.', 'Fitri Handayani, S.E.', 'Gunawan, S.Pd.I.', 'Hana Pertiwi, M.Si.'] as $i => $n) {
        $st->execute([$n, '1980' . sprintf('%02d', $i + 1) . '1220050110' . ($i + 1), $pt ? 'Dosen' : 'Guru']);
    }
    $depan = ['Adi', 'Bayu', 'Citra', 'Dian', 'Eka', 'Fajar', 'Gita', 'Hendra', 'Indah', 'Joko', 'Kartika', 'Lukman', 'Maya', 'Nanda', 'Oki', 'Putri', 'Rizky', 'Sari', 'Taufik', 'Umi', 'Vina', 'Wahyu', 'Yusuf', 'Zahra'];
    $belakang = ['Pratama', 'Saputra', 'Wulandari', 'Hidayat', 'Nugroho', 'Permata', 'Kurniawan', 'Maharani', 'Setiawan', 'Anggraini', 'Ramadhan', 'Safitri'];
    $st = $pdo->prepare('INSERT INTO peserta (nis, nisn, nama, jk, tempat_lahir, tgl_lahir, kelas_id) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $n = 0;
    mt_srand(42);
    foreach ($kelasIds as [$kid]) {
        for ($i = 0; $i < 24; $i++) {
            $n++;
            $d = $depan[mt_rand(0, count($depan) - 1)];
            $jk = in_array($d, ['Citra', 'Dian', 'Gita', 'Indah', 'Kartika', 'Maya', 'Putri', 'Sari', 'Umi', 'Vina', 'Zahra'], true) ? 'P' : 'L';
            $st->execute([
                ($pt ? '2026' : '') . sprintf('%05d', 1000 + $n),
                '00' . sprintf('%08d', 9000000 + $n * 37),
                $d . ' ' . $belakang[mt_rand(0, count($belakang) - 1)],
                $jk,
                ['Bandung', 'Jakarta', 'Surabaya', 'Semarang', 'Medan'][mt_rand(0, 4)],
                sprintf('%04d-%02d-%02d', $pt ? 2006 : 2009, mt_rand(1, 12), mt_rand(1, 28)),
                $kid,
            ]);
        }
    }
    // kegiatan ujian aktif mulai Senin depan
    $mulai = date('Y-m-d', strtotime('next monday'));
    $y = (int)date('Y');
    $ta = (int)date('n') >= 7 ? "$y/" . ($y + 1) : ($y - 1) . "/$y";
    $pdo->prepare('INSERT INTO ujian (nama, singkatan, tahun_ajaran, semester, tgl_mulai, tgl_selesai, aktif) VALUES (?, ?, ?, ?, ?, ?, 1)')
        ->execute([$pt ? 'Ujian Akhir Semester' : 'Sumatif Akhir Semester', $pt ? 'UAS' : 'SAS', $ta, (int)date('n') >= 7 ? 'Ganjil' : 'Genap', $mulai, date('Y-m-d', strtotime($mulai . ' +1 day'))]);
    $uid = (int)$pdo->lastInsertId();
    $sj = $pdo->prepare('INSERT INTO jadwal (ujian_id, mapel_id, tanggal, sesi, jam_mulai, jam_selesai) VALUES (?, ?, ?, ?, ?, ?)');
    $sk = $pdo->prepare('INSERT INTO jadwal_kelas (jadwal_id, kelas_id) VALUES (?, ?)');
    $slot = [[0, 1, '07:30', '09:30'], [0, 2, '10:00', '12:00'], [1, 1, '07:30', '09:30'], [1, 2, '10:00', '12:00']];
    foreach ($slot as $i => [$day, $sesi, $a, $b]) {
        $sj->execute([$uid, $mapelIds[$i], date('Y-m-d', strtotime("$mulai +$day day")), $sesi, $a, $b]);
        $jid = (int)$pdo->lastInsertId();
        foreach ($kelasIds as [$kid]) {
            $sk->execute([$jid, $kid]);
        }
    }
    $pdo->prepare('INSERT INTO pengaturan (kunci, nilai) VALUES (?, ?) ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)')->execute(['kota', 'Bandung']);
    $pdo->prepare('INSERT INTO pengaturan (kunci, nilai) VALUES (?, ?) ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)')->execute(['nama_ketua', 'Budi Santoso, M.Pd.']);
}
