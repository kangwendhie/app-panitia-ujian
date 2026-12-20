# Aplikasi Panitia Ujian

Aplikasi web untuk panitia ujian: data peserta, jadwal, pembagian ruangan, tugas pengawas, berita acara, serta cetak kartu ujian, daftar hadir, label sampul soal, label ruangan, dan label meja.
Dapat dipakai di **SD/MI, SMP/MTs, SMA/MA, SMK, dan Perguruan Tinggi**. Istilah di aplikasi menyesuaikan jenjang (Siswa/Mahasiswa, NIS/NIM, Mata Pelajaran/Mata Kuliah, Tahun Pelajaran/Tahun Akademik, Kepala Sekolah/Dekan, dan seterusnya).

- PHP 8.0 atau lebih baru (sudah diuji di PHP 8.3), MySQL 5.7+ / MariaDB 10.3+, Apache
- Tanpa Composer dan tanpa CDN: Bootstrap disertakan di `assets/vendor`, jadi tetap jalan di jaringan lokal tanpa internet
- Dokumen dicetak langsung dari browser (bisa juga disimpan sebagai PDF), dengan kertas A4, F4/Folio, Letter, atau Legal

## Fitur

| Menu | Isi |
|---|---|
| **Peserta Ujian** | Tambah/ubah/hapus, foto, impor Excel (.xlsx) atau CSV, ekspor, buat nomor peserta otomatis (awalan, digit, urut ulang per tingkat), buat akun ujian (username/password untuk CBT), pindah kelas massal |
| **Kelas, Mata Pelajaran/Kuliah, Ruangan, Pengawas** | Data master, bisa diimpor dan diekspor |
| **Jadwal Ujian** | Tanggal, sesi, jam, mapel, dan kelas peserta (pilih cepat per tingkat). Jadwal bisa disalin dan diimpor |
| **Unggah Soal** | Berkas soal per jadwal ujian (per mata pelajaran/mata kuliah): naskah soal, kunci jawaban, kisi-kisi, lembar jawaban, lainnya. Format PDF, Word, Excel, PowerPoint, ODT/ODS, RTF, TXT, ZIP/RAR, JPG/PNG. Bisa dikunci sebagai **final**, diunduh satu per satu atau sekaligus dalam ZIP |
| **Pembagian Ruangan** | Otomatis: urut per kelas, **silang antar kelas**, urut nomor, urut abjad, atau acak, mengikuti kapasitas ruang, dan bisa dibagi ke beberapa **sesi**. Manual: atur nomor kursi, pindah ruang, keluarkan atau tambah peserta |
| **Tugas Pengawas** | Pembagian otomatis yang merata tanpa jadwal bentrok, bisa 1 atau 2 pengawas per ruang. Bisa diubah manual, dan pengawas yang bentrok diberi tanda |
| **Berita Acara** | Isi peserta yang tidak hadir (beserta keterangannya) dan catatan kejadian. Jumlah hadir dihitung otomatis |
| **Cetak Dokumen** | Kartu peserta (8 per halaman), daftar hadir peserta (tanda tangan zig-zag), berita acara, label sampul soal/LJK, daftar hadir pengawas, label ruangan, label meja (12 per halaman), daftar peserta per ruang, jadwal ujian, jadwal tugas pengawas |
| **Kegiatan Ujian** *(Admin)* | PTS/PAS/SAS/US/UTS/UAS, dan lain-lain. Satu kegiatan aktif; jadwal dan penempatan bisa disalin dari kegiatan lain |
| **Pengguna** *(Admin)* | Role **Admin** dan **Panitia** |
| **Pengaturan** *(Admin)* | Jenjang, identitas instansi, kop surat dan dua logo, penandatangan (pimpinan dan ketua panitia), gambar tanda tangan, ukuran kertas, opsi kartu |
| **Data & Reset** *(Admin)* | Backup dan pemulihan (.sql), hapus data per bagian |

### Hak akses

- **Admin**: semua menu.
- **Panitia**: data master, peserta, jadwal, pembagian ruangan, tugas pengawas, berita acara, dan cetak. Panitia tidak bisa membuka menu pengguna, pengaturan, kegiatan ujian, maupun backup/reset.

## Pemasangan di aaPanel

1. **Buat website**: *Website → Add site*, isi domain/subdomain, lalu pilih PHP 8.x. Database bisa dibuat di langkah ini atau di langkah 2.
2. **Buat database**: *Databases → Add database*. Catat nama database, user, dan password-nya.
3. **Unggah aplikasi**: unggah semua isi repositori ke folder website (mis. `/www/wwwroot/ujian.sekolah.sch.id/`) lewat *Files*, lalu ekstrak.
4. **Izin folder**: pastikan folder `config/`, `storage/`, `uploads/`, `uploads/foto/`, dan `uploads/logo/` bisa ditulis oleh user `www` (Permission 755, owner `www`).
5. **Ekstensi PHP**: *App Store → PHP 8.x → Setting → Install extensions*. Pastikan `fileinfo` dan `zip` aktif (zip dipakai untuk impor .xlsx dan unduh soal dalam ZIP). `pdo_mysql` dan `mbstring` biasanya sudah aktif. Di *Disabled functions* tidak ada fungsi yang perlu dibuka.
   **Batas unggah**: bawaan PHP hanya 2 MB per berkas. Untuk unggah soal, naikkan di *PHP 8.x → Setting → Configuration*: `upload_max_filesize = 20M` dan `post_max_size = 25M`, lalu *Restart* PHP.
6. **Jalankan installer**: buka `https://domain-anda/install.php`, isi data database dan akun admin. Centang *data contoh* bila ingin mencoba dengan data latihan.
7. **Hapus `install.php`** setelah instalasi berhasil.
8. (Disarankan) Aktifkan SSL di *Website → Site → SSL → Let's Encrypt*.

Aplikasi memakai `.htaccess` (Apache 2.4) untuk menutup akses ke folder `app/`, `config/`, dan `storage/`, serta mencegah file skrip dijalankan dari folder `uploads/`. Jika server memakai **Nginx**, tambahkan aturan ini di *Site → Config*:

```nginx
location ~ ^/(app|config|storage)/ { deny all; }
location ~* ^/uploads/.*\.(php|phtml|phar)$ { deny all; }
```

## Alur kerja singkat

1. **Pengaturan**: isi jenjang, nama instansi, kop, logo, kota, pimpinan, dan ketua panitia.
2. **Kegiatan Ujian**: buat lalu aktifkan kegiatan (mis. *Sumatif Akhir Semester 2026/2027 Ganjil*).
3. Isi **Kelas, Mata Pelajaran, Ruangan (beserta kapasitas), dan Pengawas**.
4. **Peserta**: impor dari Excel, lalu klik **Buat Nomor Peserta** (dan **Buat Akun Ujian** bila perlu).
5. **Jadwal Ujian**: tambahkan jadwal per tanggal, sesi, dan kelas.
   Lalu di **Unggah Soal**, unggah naskah soal (dan kunci jawaban bila ada) untuk setiap jadwal, kemudian klik **Kunci sebagai final**.
6. **Pembagian Ruangan → Bagi Otomatis**.
7. **Tugas Pengawas → Atur Otomatis**.
8. **Cetak Dokumen**.
9. Saat ujian berlangsung: isi **Berita Acara** per ruang, lalu cetak.

### Format impor peserta

Baris pertama berisi judul kolom (urutan bebas; hanya `nama` yang wajib):

```
nomor_peserta;nis;nisn;nama;jk;tempat_lahir;tgl_lahir;kelas;tingkat;jurusan;username;password_ujian
```

Kelas yang belum ada akan dibuat otomatis. Peserta dengan nomor peserta atau NIS/NIM yang sama akan diperbarui, bukan ditambah. Template bisa diunduh dari menu impor.

### Unggah soal

- Soal diunggah **per jadwal**. Satu jadwal adalah satu mata pelajaran/mata kuliah untuk kelas tertentu pada waktu tertentu, sehingga soal Matematika kelas 10 dan kelas 11 bisa dipisah.
- Satu jadwal bisa punya beberapa berkas (mis. Paket A dan Paket B) dengan jenis: naskah soal, kunci jawaban, kisi-kisi, lembar jawaban, atau lainnya.
- **Kunci sebagai final**: setelah dikunci, berkas tidak bisa ditambah, diganti, atau dihapus. Admin dan Panitia bisa mengunci, tetapi **hanya Admin yang bisa membuka kunci**.
- Berkas disimpan di `storage/soal/` dengan nama acak dan **tidak bisa dibuka langsung lewat URL**. Berkas hanya bisa diunduh lewat aplikasi oleh pengguna yang sudah login.
- **Unduh ZIP** mengumpulkan berkas per tanggal (atau semua tanggal) ke dalam folder `tanggal sesi / mapel - kelas /`, praktis untuk diserahkan ke bagian penggandaan.
- Ukuran maksimal per berkas diatur di **Pengaturan** (bawaan 20 MB) dan tetap dibatasi oleh `upload_max_filesize`/`post_max_size` PHP.
- Menghapus jadwal atau kegiatan ujian juga menghapus berkas soalnya.

### Sesi

Jika ruang tidak cukup untuk semua peserta sekaligus (umum pada ujian berbasis komputer), centang **"Bagi ke dalam beberapa sesi"** saat membagi ruangan. Peserta sesi 1 hanya muncul di daftar hadir jadwal sesi 1, peserta sesi 2 di jadwal sesi 2, dan seterusnya. Peserta tanpa sesi ikut di semua jadwal.

## Pembaruan dari versi sebelumnya

Timpa file aplikasi dengan versi baru (kecuali `config/`, `storage/`, `uploads/`). Struktur database diperbarui otomatis saat aplikasi pertama kali dibuka; tidak perlu menjalankan installer lagi.

## Struktur folder

```
index.php          front controller (semua halaman: index.php?p=...)
install.php        installer (hapus setelah dipakai)
app/               kode aplikasi (tidak bisa diakses dari web)
  modules/         halaman aplikasi
  print/           template dokumen cetak
  layout/          header & footer
  schema.sql       struktur database
config/            config.php (dibuat installer)
storage/           log kesalahan, penanda instalasi, berkas soal (storage/soal/)
uploads/           foto peserta, logo, tanda tangan
assets/            CSS, JS, Bootstrap, Bootstrap Icons
```

## Keamanan

- Password disimpan dengan `password_hash` (bcrypt).
- Semua formulir dilindungi token CSRF, dan semua query memakai prepared statement.
- Sesi berakhir setelah 2 jam tanpa aktivitas. Login dikunci 5 menit setelah 5 kali salah.
- File unggahan diperiksa sebagai gambar dan diberi nama acak. Berkas soal dibatasi ke format dokumen yang diizinkan, ditolak bila isinya skrip, dan disimpan di luar jangkauan web.
- Untuk menampilkan detail kesalahan saat pemecahan masalah, ubah `'debug' => true` di `config/config.php`. Kembalikan ke `false` setelah selesai.

## Lisensi pihak ketiga

Bootstrap 5.3 dan Bootstrap Icons 1.11 (lisensi MIT), lihat `assets/vendor/*/LICENSE`.
