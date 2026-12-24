<?php
/**
 * Pembaruan struktur database untuk instalasi lama.
 * Dijalankan otomatis sekali setiap kali SCHEMA_VERSION naik.
 */
declare(strict_types=1);

const SCHEMA_VERSION = 6;

function column_exists(string $table, string $column): bool
{
    return (bool)val('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column]);
}

function migrate(): void
{
    $current = (int)(val("SELECT nilai FROM pengaturan WHERE kunci = 'schema_version'") ?? 1);
    if ($current >= SCHEMA_VERSION) {
        return;
    }
    // cegah dua permintaan menjalankan migrasi bersamaan (mis. beberapa pengguna membuka aplikasi tepat setelah pembaruan)
    $lock = (int)val("SELECT GET_LOCK('panitia_ujian_migrate', 30)");
    try {
        $current = (int)(val("SELECT nilai FROM pengaturan WHERE kunci = 'schema_version'") ?? 1);
        if ($current < SCHEMA_VERSION) {
            migrate_jalankan($current);
        }
    } finally {
        if ($lock) {
            val("SELECT RELEASE_LOCK('panitia_ujian_migrate')");
        }
    }
}

function migrate_jalankan(int $current): void
{
    // semua CREATE TABLE memakai IF NOT EXISTS sehingga aman diulang
    $schema = preg_replace('/^--.*$/m', '', (string)file_get_contents(APP_ROOT . '/app/schema.sql'));
    foreach (array_filter(array_map('trim', explode(';', $schema))) as $stmt) {
        db()->exec($stmt);
    }
    $kolom = [
        ['jadwal', 'soal_kunci', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER keterangan'],
        ['jadwal', 'soal_rilis', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER soal_kunci'],
        ['pengawas', 'username', 'VARCHAR(60) NULL'],
        ['pengawas', 'password_akses', 'VARCHAR(60) NULL'],
        ['pengawas', 'sesi_login', 'VARCHAR(64) NULL'],
        ['pengawas', 'last_login', 'DATETIME NULL'],
        ['peserta', 'sesi_login', 'VARCHAR(64) NULL'],
        ['peserta', 'last_login', 'DATETIME NULL'],
        ['ujian', 'sesi_waktu', 'TEXT NULL AFTER keterangan'],
        ['mapel', 'pengampu', 'VARCHAR(255) NULL AFTER nama'],
    ];
    foreach ($kolom as [$t, $c, $def]) {
        if (!column_exists($t, $c)) {
            db()->exec("ALTER TABLE `$t` ADD COLUMN `$c` $def");
        }
    }
    if (!val("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengawas' AND INDEX_NAME = 'uk_pengawas_username'")) {
        db()->exec('ALTER TABLE pengawas ADD UNIQUE KEY uk_pengawas_username (username)');
    }
    if ($current < 6) {
        // versi lama mereset data dengan pemeriksaan foreign key dimatikan sehingga bisa tersisa data yatim
        foreach ([
            'DELETE j FROM jadwal j LEFT JOIN mapel m ON m.id = j.mapel_id LEFT JOIN ujian u ON u.id = j.ujian_id WHERE m.id IS NULL OR u.id IS NULL',
            'DELETE jk FROM jadwal_kelas jk LEFT JOIN jadwal j ON j.id = jk.jadwal_id LEFT JOIN kelas k ON k.id = jk.kelas_id WHERE j.id IS NULL OR k.id IS NULL',
            'DELETE pn FROM penempatan pn LEFT JOIN ujian u ON u.id = pn.ujian_id LEFT JOIN peserta p ON p.id = pn.peserta_id LEFT JOIN ruang r ON r.id = pn.ruang_id WHERE u.id IS NULL OR p.id IS NULL OR r.id IS NULL',
            'DELETE jp FROM jadwal_pengawas jp LEFT JOIN jadwal j ON j.id = jp.jadwal_id LEFT JOIN ruang r ON r.id = jp.ruang_id WHERE j.id IS NULL OR r.id IS NULL',
            'UPDATE jadwal_pengawas jp LEFT JOIN pengawas g ON g.id = jp.pengawas1_id SET jp.pengawas1_id = NULL WHERE jp.pengawas1_id IS NOT NULL AND g.id IS NULL',
            'UPDATE jadwal_pengawas jp LEFT JOIN pengawas g ON g.id = jp.pengawas2_id SET jp.pengawas2_id = NULL WHERE jp.pengawas2_id IS NOT NULL AND g.id IS NULL',
            'DELETE b FROM berita_acara b LEFT JOIN jadwal j ON j.id = b.jadwal_id LEFT JOIN ruang r ON r.id = b.ruang_id WHERE j.id IS NULL OR r.id IS NULL',
            'DELETE s FROM soal s LEFT JOIN jadwal j ON j.id = s.jadwal_id WHERE j.id IS NULL',
            'DELETE t FROM token_ujian t LEFT JOIN jadwal j ON j.id = t.jadwal_id LEFT JOIN ruang r ON r.id = t.ruang_id WHERE j.id IS NULL OR r.id IS NULL',
            'DELETE a FROM akses_soal a LEFT JOIN jadwal j ON j.id = a.jadwal_id LEFT JOIN peserta p ON p.id = a.peserta_id WHERE j.id IS NULL OR p.id IS NULL',
            'UPDATE peserta p LEFT JOIN kelas k ON k.id = p.kelas_id SET p.kelas_id = NULL WHERE p.kelas_id IS NOT NULL AND k.id IS NULL',
        ] as $sql) {
            db()->exec($sql);
        }
    }
    q("INSERT INTO pengaturan (kunci, nilai) VALUES ('schema_version', ?) ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)", [(string)SCHEMA_VERSION]);
}
