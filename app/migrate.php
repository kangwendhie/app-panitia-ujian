<?php
/**
 * Pembaruan struktur database untuk instalasi lama.
 * Dijalankan otomatis sekali setiap kali SCHEMA_VERSION naik.
 */
declare(strict_types=1);

const SCHEMA_VERSION = 2;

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
    if (!column_exists('jadwal', 'soal_kunci')) {
        db()->exec('ALTER TABLE jadwal ADD COLUMN soal_kunci TINYINT(1) NOT NULL DEFAULT 0 AFTER keterangan');
    }
    q("INSERT INTO pengaturan (kunci, nilai) VALUES ('schema_version', ?) ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)", [(string)SCHEMA_VERSION]);
}
