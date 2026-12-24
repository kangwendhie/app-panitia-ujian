# Aplikasi Panitia Ujian

Aplikasi web untuk panitia ujian: data peserta, jadwal, pembagian ruangan, tugas pengawas, berita acara, serta cetak kartu ujian, daftar hadir, label sampul soal, label ruangan, dan label meja.
Dapat dipakai di **SD/MI, SMP/MTs, SMA/MA, SMK, dan Perguruan Tinggi**. Istilah di aplikasi menyesuaikan jenjang (Siswa/Mahasiswa, NIS/NIM, Mata Pelajaran/Mata Kuliah, Tahun Pelajaran/Tahun Akademik, Kepala Sekolah/Dekan, dan seterusnya).

- PHP 8.0 atau lebih baru (sudah diuji di PHP 8.3), MySQL 5.7+ / MariaDB 10.3+, Apache
- Tanpa Composer dan tanpa CDN: Bootstrap disertakan di `assets/vendor`, jadi tetap jalan di jaringan lokal tanpa internet
- Dokumen dicetak langsung dari browser (bisa juga disimpan sebagai PDF), dengan kertas A4, F4/Folio, Letter, atau Legal

## Fitur

| Menu | Isi |
|---|---|
| **Peserta Ujian** | Tambah/ubah/hapus, foto, impor Excel (.xlsx) atau CSV yang memperbarui peserta yang sudah ada (dicocokkan lewat nomor peserta, NIS/NIM, NISN, atau nama di kelas yang sama), ekspor, buat nomor peserta otomatis (awalan, digit, urut ulang per tingkat), buat akun ujian (username/password untuk CBT), pindah kelas massal |
| **Kelas, Mata Pelajaran/Kuliah, Ruangan, Pengawas** | Data master, bisa diimpor dan diekspor. Impor **memperbarui** data yang sudah ada (dicocokkan lewat kode/nama, username/NIP/nama pengawas), bukan menambah data ganda. Mata pelajaran/kuliah menyimpan nama **guru/dosen pengampu**, yang ikut tercetak di label amplop soal |
| **Jadwal Ujian** | Tanggal, sesi, jam, mapel (cukup ketik sebagian kode atau nama untuk mencari), dan kelas peserta (pilih cepat per tingkat). **Waktu Sesi** per kegiatan (bisa berbeda untuk hari Jumat) mengisi jam mulai/selesai otomatis saat sesi dipilih. Jadwal **ganda** (mapel dan sesi yang sama untuk kelas yang sama) atau **bentrok** (kelas yang sama sudah ujian di jam yang beririsan) ditolak saat disimpan, diimpor, maupun disalin dari kegiatan lain. Jadwal bisa disalin, diekspor, dan diimpor; impor memperbarui jadwal dengan mapel, sesi, dan kelas yang sama (cocok untuk alur ekspor → ubah di Excel → impor) |
| **Unggah Soal** | Berkas soal per jadwal ujian (per mata pelajaran/mata kuliah): naskah soal, kunci jawaban, kisi-kisi, lembar jawaban, lainnya. Format PDF, Word, Excel, PowerPoint, ODT/ODS, RTF, TXT, ZIP/RAR, JPG/PNG. Bisa dikunci sebagai **final**, diunduh satu per satu atau sekaligus dalam ZIP, dan **didistribusikan ke peserta** |
| **Pantau & Token** | Token per ruang untuk setiap jadwal, siapa saja yang sudah membuka soal, buat/ganti token semua ruang, reset akses peserta, cetak slip token |
| **Pembagian Ruangan** | Otomatis: urut per kelas, **silang antar kelas**, urut nomor, urut abjad, atau acak, mengikuti kapasitas ruang, dan bisa dibagi ke beberapa **sesi**. Manual: atur nomor kursi, pindah ruang, keluarkan atau tambah peserta. **Bentrok ruangan** ditolak: pada jam yang sama, ruang yang dipakai beberapa jadwal tidak boleh melebihi kapasitas dan satu nomor kursi tidak boleh dipakai dua peserta |
| **Tugas Pengawas** | Pembagian otomatis yang merata tanpa jadwal bentrok, bisa 1 atau 2 pengawas per ruang. Bisa diubah manual; **pengawas yang bertugas di dua ruang pada jam yang sama ditolak** (mengawasi satu ruang yang dipakai beberapa jadwal sekaligus tetap boleh) |
| **Berita Acara** | Isi peserta yang tidak hadir (beserta keterangannya) dan catatan kejadian. Jumlah hadir dihitung otomatis |
| **Cetak Dokumen** | Kartu peserta (8 per halaman), daftar hadir peserta (tanda tangan zig-zag), berita acara, label sampul soal/LJK, daftar hadir pengawas, label ruangan, label meja (12 per halaman, atau langsung di kertas label No. 103 ukuran 32 × 64 mm dengan ukuran lembar dan margin yang bisa disetel), daftar peserta per ruang, jadwal ujian, jadwal tugas pengawas |
| **Kegiatan Ujian** *(Admin)* | PTS/PAS/SAS/US/UTS/UAS, dan lain-lain. Satu kegiatan aktif; jadwal dan penempatan bisa disalin dari kegiatan lain |
| **Portal Peserta** (`peserta.php`) | Peserta login dengan akun ujiannya, lalu membuka naskah soal dengan token dari pengawas ruangnya. Soal ditampilkan di browser dengan watermark nomor dan nama peserta serta hitung mundur waktu |
| **Portal Pengawas** (`pengawas.php`) | Pengawas melihat ruang tugasnya hari ini, token ruang, dan status peserta (belum login, sudah login, sudah membuka soal) |
| **Aplikasi terpasang (PWA)** | Aplikasi panitia, portal peserta, dan portal pengawas bisa dipasang di HP, tablet, atau komputer seperti aplikasi biasa: ikon sendiri di layar utama, terbuka tanpa bilah alamat, dan menampilkan halaman *Tidak ada koneksi* bila jaringan putus |
| **Pengguna** *(Admin)* | Role **Admin** dan **Panitia** |
| **Pengaturan** *(Admin)* | Jenjang, identitas instansi, kop surat dan dua logo, penandatangan (pimpinan dan ketua panitia), gambar tanda tangan, ukuran kertas, opsi kartu, batas unggah soal, jendela waktu soal dan masa berlaku token |
| **Data & Reset** *(Admin)* | Backup dan pemulihan (.sql), hapus data per bagian |

### Hak akses

- **Admin**: semua menu.
- **Panitia**: data master, peserta, jadwal, unggah soal, pantau & token, pembagian ruangan, tugas pengawas, berita acara, dan cetak. Panitia tidak bisa membuka menu pengguna, pengaturan, kegiatan ujian, maupun backup/reset.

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
location ~ ^/(sw\.js|offline\.html)$ { add_header Cache-Control "no-cache"; }
```

## Alur kerja singkat

1. **Pengaturan**: isi jenjang, nama instansi, kop, logo, kota, pimpinan, dan ketua panitia.
2. **Kegiatan Ujian**: buat lalu aktifkan kegiatan (mis. *Sumatif Akhir Semester 2026/2027 Ganjil*).
3. Isi **Kelas, Mata Pelajaran, Ruangan (beserta kapasitas), dan Pengawas**.
4. **Peserta**: impor dari Excel, lalu klik **Buat Nomor Peserta** (dan **Buat Akun Ujian** bila perlu).
5. **Jadwal Ujian**: atur dulu **Waktu Sesi** (jam mulai dan selesai tiap sesi), lalu tambahkan jadwal per tanggal, sesi, dan kelas. Jam terisi otomatis dari sesinya.
   Lalu di **Unggah Soal**, unggah naskah soal (dan kunci jawaban bila ada) untuk setiap jadwal, kemudian klik **Kunci sebagai final**.
6. **Pembagian Ruangan → Bagi Otomatis**.
7. **Tugas Pengawas → Atur Otomatis**.
8. **Cetak Dokumen**.
9. Bila soal dibagikan lewat aplikasi: **Data Pengawas → Akun Portal → Buat akun**, cetak daftar akunnya, lalu di **Unggah Soal** klik **Distribusikan ke peserta**.
10. Saat ujian berlangsung: pengawas membuat token dan menyampaikannya ke peserta; panitia memantau di **Pantau & Token**. Isi **Berita Acara** per ruang, lalu cetak.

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

### Distribusi soal dengan token

Naskah soal yang sudah diunggah bisa dibuka peserta langsung di browser (komputer, laptop, atau HP), tetapi **hanya dengan token yang diberikan pengawas ruang**.

1. **Kunci soal sebagai final**, lalu klik **Distribusikan ke peserta** di halaman soal jadwal tersebut. Hanya berkas berjenis **Naskah Soal** yang dikirim; kunci jawaban, kisi-kisi, dan berkas lain tidak pernah bisa dibuka peserta. Membuka kunci soal otomatis menarik distribusi.
2. Buat akun pengawas di **Data Pengawas → Akun Portal** (username dari nama, password acak), lalu cetak slipnya. Username/password juga bisa diisi manual atau diimpor.
3. Saat ujian, pengawas login di `https://domain-anda/pengawas.php`, menekan **Buat token** untuk ruangnya, lalu menuliskan token di papan tulis. Panitia juga bisa membuat token semua ruang di **Pantau & Token** atau mencetak **Slip Token Ujian** (menu Cetak) untuk diserahkan ke pengawas.
4. Peserta login di `https://domain-anda/peserta.php` dengan username/nomor peserta dan password ujian (dibuat lewat **Peserta → Buat Akun Ujian**, juga tercetak di kartu peserta), memilih mata pelajaran yang sedang berlangsung, memasukkan token, dan soal terbuka.

Aturan yang berlaku:

- Token berbeda untuk setiap ruang dan setiap jadwal. Token ruang lain tidak bisa dipakai.
- Soal hanya bisa dibuka **selama jam ujian** (bisa diberi kelonggaran di **Pengaturan → Distribusi Soal & Token**: menit sebelum mulai dan tambahan setelah selesai). Setelah waktu habis, soal tertutup otomatis.
- Masa berlaku token bawaannya sampai ujian selesai. Bila diisi (mis. 15 menit), token berganti otomatis, sehingga peserta yang terlambat perlu token terbaru dari pengawas. Peserta yang sudah membuka soal tidak terpengaruh penggantian token.
- Satu akun hanya aktif di satu perangkat. Login di perangkat lain mengeluarkan sesi sebelumnya.
- 5 kali salah token atau password memblokir percobaan selama 5 menit.
- Pengawas bisa **mereset** peserta (mis. pindah perangkat atau dicurigai berbagi akun); peserta harus login dan memasukkan token lagi.
- PDF ditampilkan dengan pdf.js disertai watermark nomor dan nama peserta; gambar JPG/PNG ditampilkan langsung; format lain (Word, dll.) diunduh. Gunakan **PDF** agar tampilan sama di semua perangkat.

Keterbatasan yang perlu diketahui: aplikasi ini **membagikan naskah soal**, bukan aplikasi ujian dengan lembar jawaban daring. Peserta tetap bisa memotret layar; watermark membantu menelusuri sumber kebocoran. Password akun pengawas dan peserta disimpan apa adanya (tidak di-hash) agar bisa dicetak di kartu/slip, jadi jangan pakai password yang sama dengan akun lain.

### Memasang sebagai aplikasi (PWA)

Ada tiga aplikasi yang bisa dipasang terpisah, masing-masing dengan ikon berbeda:

| Aplikasi | Dipasang dari | Ikon |
|---|---|---|
| Panitia Ujian | halaman login atau aplikasi panitia | biru, topi wisuda |
| Ujian Peserta | `peserta.php` | hijau, lembar soal |
| Pengawas Ujian | `pengawas.php` | oranye, kunci |

- **Android / Chrome / Edge (termasuk komputer)**: klik tombol **Pasang aplikasi** yang muncul di bilah atas (atau ikon pasang di bilah alamat browser).
- **iPhone / iPad**: buka di **Safari**, ketuk **Bagikan**, lalu **Tambahkan ke Layar Utama**. Tombol *Pasang aplikasi* menampilkan petunjuk ini.
- Syarat: situs harus memakai **HTTPS** (di aaPanel: **Website → Situs → SSL → Let's Encrypt**, lalu aktifkan *Force HTTPS*). Tanpa HTTPS, aplikasi tetap bisa dipakai di browser tetapi tidak bisa dipasang.

Data ujian **tidak disimpan di perangkat**. Service worker (`sw.js`) hanya menyimpan berkas tampilan (CSS, JS, ikon) agar aplikasi lebih cepat dibuka; semua halaman, data, dan naskah soal selalu diambil dari server, sehingga aman dipakai di perangkat bersama. Karena itu aplikasi tetap membutuhkan koneksi ke server.

### Sesi

Jika ruang tidak cukup untuk semua peserta sekaligus (umum pada ujian berbasis komputer), centang **"Bagi ke dalam beberapa sesi"** saat membagi ruangan. Peserta sesi 1 hanya muncul di daftar hadir jadwal sesi 1, peserta sesi 2 di jadwal sesi 2, dan seterusnya. Peserta tanpa sesi ikut di semua jadwal.

## Pembaruan dari versi sebelumnya

Timpa file aplikasi dengan versi baru (kecuali `config/`, `storage/`, `uploads/`). Struktur database diperbarui otomatis saat aplikasi pertama kali dibuka; tidak perlu menjalankan installer lagi. Versi 1.6 menambah kolom `mapel.pengampu` untuk guru/dosen pengampu dan, sekali saat pembaruan, membersihkan data yatim yang mungkin tertinggal dari fitur reset versi sebelumnya. Versi 1.4 menambah kolom `ujian.sesi_waktu` untuk waktu sesi. Versi 1.3 menambah dukungan PWA tanpa perubahan database. Versi 1.2 menambah tabel `token_ujian`, `akses_soal`, `percobaan_login` serta kolom akun di tabel `pengawas`.

## Struktur folder

```
index.php          front controller (semua halaman: index.php?p=...)
peserta.php        portal peserta (buka soal dengan token)
pengawas.php       portal pengawas (token ruang & pemantauan)
manifest.php       manifest PWA (manifest.php?app=panitia|peserta|pengawas)
sw.js              service worker PWA (hanya menyimpan aset statis)
offline.html       halaman saat koneksi terputus
install.php        installer (hapus setelah dipakai)
app/               kode aplikasi (tidak bisa diakses dari web)
  modules/         halaman aplikasi
  print/           template dokumen cetak
  layout/          header & footer
  portal/          tampilan bersama portal peserta & pengawas
  schema.sql       struktur database
config/            config.php (dibuat installer)
storage/           log kesalahan, penanda instalasi, berkas soal (storage/soal/)
uploads/           foto peserta, logo, tanda tangan
assets/            CSS, JS, ikon aplikasi, Bootstrap, Bootstrap Icons, pdf.js
```

## Keamanan

- Password disimpan dengan `password_hash` (bcrypt).
- Semua formulir dilindungi token CSRF, dan semua query memakai prepared statement.
- Sesi berakhir setelah 2 jam tanpa aktivitas. Login dikunci 5 menit setelah 5 kali salah.
- File unggahan diperiksa sebagai gambar dan diberi nama acak. Berkas soal dibatasi ke format dokumen yang diizinkan, ditolak bila isinya skrip, dan disimpan di luar jangkauan web.
- Untuk menampilkan detail kesalahan saat pemecahan masalah, ubah `'debug' => true` di `config/config.php`. Kembalikan ke `false` setelah selesai.

## Lisensi pihak ketiga

Bootstrap 5.3 dan Bootstrap Icons 1.11 (lisensi MIT), pdf.js 3.11 (lisensi Apache 2.0), lihat `assets/vendor/*/LICENSE`.
