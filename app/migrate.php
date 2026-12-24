<?php
/**
 * Pembaruan struktur database untuk instalasi lama.
 * Dijalankan otomatis sekali setiap kali SCHEMA_VERSION naik.
 */
declare(strict_types=1);

const SCHEMA_VERSION = 5;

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
    q("INSERT INTO pengaturan (kunci, nilai) VALUES ('schema_version', ?) ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)", [(string)SCHEMA_VERSION]);
}
