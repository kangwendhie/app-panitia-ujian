-- Skema database Aplikasi Panitia Ujian
-- MySQL 5.7+/MariaDB 10.3+ , utf8mb4

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(100) NOT NULL,
  username VARCHAR(50) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  role ENUM('admin','panitia') NOT NULL DEFAULT 'panitia',
  aktif TINYINT(1) NOT NULL DEFAULT 1,
  last_login DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pengaturan (
  kunci VARCHAR(60) NOT NULL PRIMARY KEY,
  nilai TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ujian (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(150) NOT NULL,
  singkatan VARCHAR(30) NULL,
  tahun_ajaran VARCHAR(20) NULL,
  semester VARCHAR(20) NULL,
  tgl_mulai DATE NULL,
  tgl_selesai DATE NULL,
  aktif TINYINT(1) NOT NULL DEFAULT 0,
  keterangan TEXT NULL,
  sesi_waktu TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS kelas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(60) NOT NULL,
  tingkat VARCHAR(20) NULL,
  jurusan VARCHAR(100) NULL,
  UNIQUE KEY uk_kelas_nama (nama)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mapel (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kode VARCHAR(20) NULL,
  nama VARCHAR(150) NOT NULL,
  pengampu VARCHAR(255) NULL,
  sks VARCHAR(10) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ruang (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kode VARCHAR(20) NOT NULL,
  nama VARCHAR(100) NOT NULL,
  kapasitas INT UNSIGNED NOT NULL DEFAULT 20,
  lokasi VARCHAR(150) NULL,
  UNIQUE KEY uk_ruang_kode (kode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pengawas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(150) NOT NULL,
  nip VARCHAR(40) NULL,
  jabatan VARCHAR(100) NULL,
  hp VARCHAR(30) NULL,
  username VARCHAR(60) NULL,
  password_akses VARCHAR(60) NULL,
  sesi_login VARCHAR(64) NULL,
  last_login DATETIME NULL,
  UNIQUE KEY uk_pengawas_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS peserta (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nomor_peserta VARCHAR(40) NULL,
  nis VARCHAR(30) NULL,
  nisn VARCHAR(30) NULL,
  nama VARCHAR(150) NOT NULL,
  jk ENUM('L','P') NULL,
  tempat_lahir VARCHAR(80) NULL,
  tgl_lahir DATE NULL,
  kelas_id INT UNSIGNED NULL,
  username VARCHAR(60) NULL,
  password_ujian VARCHAR(60) NULL,
  foto VARCHAR(150) NULL,
  sesi_login VARCHAR(64) NULL,
  last_login DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_nomor_peserta (nomor_peserta),
  KEY idx_peserta_kelas (kelas_id),
  CONSTRAINT fk_peserta_kelas FOREIGN KEY (kelas_id) REFERENCES kelas(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS jadwal (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ujian_id INT UNSIGNED NOT NULL,
  mapel_id INT UNSIGNED NOT NULL,
  tanggal DATE NOT NULL,
  sesi TINYINT UNSIGNED NOT NULL DEFAULT 1,
  jam_mulai TIME NOT NULL,
  jam_selesai TIME NOT NULL,
  keterangan VARCHAR(255) NULL,
  soal_kunci TINYINT(1) NOT NULL DEFAULT 0,
  soal_rilis TINYINT(1) NOT NULL DEFAULT 0,
  KEY idx_jadwal_ujian (ujian_id, tanggal),
  CONSTRAINT fk_jadwal_ujian FOREIGN KEY (ujian_id) REFERENCES ujian(id) ON DELETE CASCADE,
  CONSTRAINT fk_jadwal_mapel FOREIGN KEY (mapel_id) REFERENCES mapel(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS jadwal_kelas (
  jadwal_id INT UNSIGNED NOT NULL,
  kelas_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (jadwal_id, kelas_id),
  CONSTRAINT fk_jk_jadwal FOREIGN KEY (jadwal_id) REFERENCES jadwal(id) ON DELETE CASCADE,
  CONSTRAINT fk_jk_kelas FOREIGN KEY (kelas_id) REFERENCES kelas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS penempatan (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ujian_id INT UNSIGNED NOT NULL,
  peserta_id INT UNSIGNED NOT NULL,
  ruang_id INT UNSIGNED NOT NULL,
  no_kursi INT UNSIGNED NULL,
  sesi TINYINT UNSIGNED NULL,
  UNIQUE KEY uk_penempatan (ujian_id, peserta_id),
  KEY idx_penempatan_ruang (ujian_id, ruang_id),
  CONSTRAINT fk_pn_ujian FOREIGN KEY (ujian_id) REFERENCES ujian(id) ON DELETE CASCADE,
  CONSTRAINT fk_pn_peserta FOREIGN KEY (peserta_id) REFERENCES peserta(id) ON DELETE CASCADE,
  CONSTRAINT fk_pn_ruang FOREIGN KEY (ruang_id) REFERENCES ruang(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS jadwal_pengawas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  jadwal_id INT UNSIGNED NOT NULL,
  ruang_id INT UNSIGNED NOT NULL,
  pengawas1_id INT UNSIGNED NULL,
  pengawas2_id INT UNSIGNED NULL,
  UNIQUE KEY uk_jp (jadwal_id, ruang_id),
  CONSTRAINT fk_jp_jadwal FOREIGN KEY (jadwal_id) REFERENCES jadwal(id) ON DELETE CASCADE,
  CONSTRAINT fk_jp_ruang FOREIGN KEY (ruang_id) REFERENCES ruang(id) ON DELETE CASCADE,
  CONSTRAINT fk_jp_p1 FOREIGN KEY (pengawas1_id) REFERENCES pengawas(id) ON DELETE SET NULL,
  CONSTRAINT fk_jp_p2 FOREIGN KEY (pengawas2_id) REFERENCES pengawas(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS berita_acara (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  jadwal_id INT UNSIGNED NOT NULL,
  ruang_id INT UNSIGNED NOT NULL,
  jml_seharusnya INT UNSIGNED NOT NULL DEFAULT 0,
  jml_hadir INT UNSIGNED NOT NULL DEFAULT 0,
  jml_tidak_hadir INT UNSIGNED NOT NULL DEFAULT 0,
  tidak_hadir TEXT NULL,
  catatan TEXT NULL,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NULL,
  UNIQUE KEY uk_ba (jadwal_id, ruang_id),
  CONSTRAINT fk_ba_jadwal FOREIGN KEY (jadwal_id) REFERENCES jadwal(id) ON DELETE CASCADE,
  CONSTRAINT fk_ba_ruang FOREIGN KEY (ruang_id) REFERENCES ruang(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS soal (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  jadwal_id INT UNSIGNED NOT NULL,
  jenis VARCHAR(30) NOT NULL DEFAULT 'naskah',
  nama_asli VARCHAR(255) NOT NULL,
  file VARCHAR(120) NOT NULL,
  ukuran INT UNSIGNED NOT NULL DEFAULT 0,
  keterangan VARCHAR(255) NULL,
  uploaded_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_soal_jadwal (jadwal_id),
  CONSTRAINT fk_soal_jadwal FOREIGN KEY (jadwal_id) REFERENCES jadwal(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS token_ujian (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  jadwal_id INT UNSIGNED NOT NULL,
  ruang_id INT UNSIGNED NOT NULL,
  token VARCHAR(12) NOT NULL,
  dibuat_at DATETIME NOT NULL,
  berlaku_sampai DATETIME NULL,
  dibuat_oleh VARCHAR(150) NULL,
  UNIQUE KEY uk_token (jadwal_id, ruang_id),
  CONSTRAINT fk_tk_jadwal FOREIGN KEY (jadwal_id) REFERENCES jadwal(id) ON DELETE CASCADE,
  CONSTRAINT fk_tk_ruang FOREIGN KEY (ruang_id) REFERENCES ruang(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS akses_soal (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  jadwal_id INT UNSIGNED NOT NULL,
  peserta_id INT UNSIGNED NOT NULL,
  ruang_id INT UNSIGNED NULL,
  dibuka_at DATETIME NOT NULL,
  ip VARCHAR(45) NULL,
  perangkat VARCHAR(255) NULL,
  UNIQUE KEY uk_akses (jadwal_id, peserta_id),
  CONSTRAINT fk_as_jadwal FOREIGN KEY (jadwal_id) REFERENCES jadwal(id) ON DELETE CASCADE,
  CONSTRAINT fk_as_peserta FOREIGN KEY (peserta_id) REFERENCES peserta(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS percobaan_login (
  kunci VARCHAR(150) NOT NULL PRIMARY KEY,
  jumlah INT UNSIGNED NOT NULL DEFAULT 0,
  terakhir DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
