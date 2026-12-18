# DOKUMEN TEKNIS & PANDUAN PENGEMBANGAN LANJUTAN

## Website Resmi HIMASTI Institut Teknologi Del

**Versi dokumen:** 1.0  
**Tanggal penyusunan:** 17 Desember 2026  
**Status:** Draft teknis berbasis inspeksi source code ZIP  
**Target pembaca:** Developer, System Analyst, Software Quality Assurance, dan DevOps  
**Sumber utama:** `Reengineering-Website-HIMASTI-main.zip`  
**Referensi format:** `DOKUMEN-TEKNIS-MODUL-B.md` — Dokumen Teknis Modul B KSDAS

> Dokumen ini menjelaskan implementasi teknis yang ditemukan pada snapshot source code ZIP. Informasi dari README dan berkas `docs/` proyek digunakan sebagai konteks tambahan, tetapi ketika keterangannya berbeda dengan kode, migrasi, atau konfigurasi yang aktif, dokumen ini mengutamakan implementasi yang dapat diperiksa di source code. Dokumen ini bukan pengganti validasi kebutuhan bersama klien.

\pagebreak

# Daftar Isi

Dokumen ini menggunakan struktur teknis yang mengikuti referensi Modul B: arsitektur, peta kode, basis data, kontrak route, aturan bisnis, frontend, setup, pengujian, panduan perubahan, deployment, dan handover.

\pagebreak

# 1. Gambaran Umum & Arsitektur Sistem

## 1.1 Tujuan dan Ruang Lingkup

Website HIMASTI merupakan aplikasi web full-stack untuk mendukung penyebaran informasi organisasi Himpunan Mahasiswa S1 Informatika Institut Teknologi Del dan pengelolaan layanan internal. Implementasi menyediakan tiga area utama:

1. **Website Publik** untuk menampilkan profil organisasi, struktur kepengurusan, anggota dan alumni, program kerja, event, berita, galeri, prestasi, transparansi keuangan, layanan akademik, dan informasi kolaborasi.
2. **Portal Anggota** untuk anggota S1 Informatika dengan status keanggotaan `Aktif`, meliputi profil, pendaftaran event, aspirasi, open recruitment, bank soal, tutor sebaya, dan pengajuan prestasi.
3. **Panel Pengurus** untuk mengelola data organisasi, konten, keuangan, kegiatan, akademik, aspirasi, Pemira, akun, konfigurasi situs, dan log aktivitas.

Aplikasi disusun sebagai **monolit modular Laravel**: routing, middleware, controller, model Eloquent, dan layanan integrasi berada dalam satu aplikasi Laravel. Antarmuka menggunakan React melalui Inertia.js, bukan backend API terpisah untuk seluruh fitur. PostgreSQL menjadi basis data utama; SQLite in-memory digunakan pada konfigurasi PHPUnit.

## 1.2 Tech Stack

| Lapisan | Teknologi pada proyek | Peran |
|---|---|---|
| Backend | PHP `^8.2`, Laravel `^12.0` | Routing, middleware, validasi, controller, Eloquent, session, dan file handling |
| Bridge halaman | Inertia.js Laravel `^2.0` | Mengirim props dari Laravel ke halaman React dan menangani navigasi SPA |
| Frontend | React `^19.2`, `@inertiajs/react ^2.2.15` | Halaman publik, portal, login, dan panel pengurus |
| Build tool | Vite `^7.2.2`, Laravel Vite Plugin `^2.0.0`, React Plugin `^5.1.1` | Development server dan build asset |
| Styling | Tailwind CSS `^4.1.17` dan CSS modular | Token warna, layout, responsivitas, dan tampilan halaman |
| Database | PostgreSQL (minimum operasional pada panduan: 14+, Docker: 17) | Penyimpanan data domain dan relasi |
| File & media | Laravel Storage disk `public` dan `local` | Media publik dan berkas privat |
| Integrasi identitas | SDI Service Users API dan OpenID Connect | Login anggota, TOTP, pengambilan profil, dan sinkronisasi data |
| Ekspor | PhpSpreadsheet `^5.2` | Ekspor daftar tertentu ke Excel |
| Pengujian | PHPUnit `^11.5.3`, Laravel test runner | Unit test dan feature test |
| Pemeriksaan kualitas | Larastan `^3.8`, Laravel Pint `^1.25`, ESLint 9 | Analisis statis, format PHP, dan lint JavaScript |
| Container | FrankenPHP `1-php8.4`, Caddy, Docker Compose, PostgreSQL 17 | Runtime container dan deployment |

Versi di atas mengikuti batas versi yang dideklarasikan pada `composer.json`, `package.json`, dan konfigurasi Docker. Versi runtime di lingkungan pengembang dapat berbeda.

## 1.3 Aktor dan Area Sistem

| Aktor | Cara masuk | Akses utama |
|---|---|---|
| Pengunjung publik | Tanpa login | Membaca halaman publik, mendaftar event umum, memeriksa status pendaftaran, dan mengirim permintaan kerja sama |
| Anggota Aktif | Kredensial SDI atau OIDC SDI | Portal Anggota, event khusus anggota, aspirasi, Oprec, bank soal, tutor, dan pengajuan prestasi |
| Pengurus | Username dan password lokal yang disimpan sebagai hash | Panel Pengurus berdasarkan peran dan pemeriksaan middleware |
| Sistem SDI | Token API / alur OIDC | Autentikasi, profil pengguna, TOTP, dan sumber data sinkronisasi anggota |

Enam nilai peran pengurus yang dirujuk kode adalah `Super Admin`, `BPH`, `Ketua Divisi`, `Bendahara`, `Panitia Pemira`, dan `MPH`. Status akun pengurus harus `Aktif` untuk menggunakan panel.

## 1.4 Arsitektur dan Alur Request

Pola utama request halaman adalah **Browser → Laravel Route → Middleware → Controller → Model/Service → PostgreSQL/Storage → Inertia Props → React**. Browser mengirim request ke `routes/web.php`; controller menyiapkan data dan mengembalikan `Inertia::render()`; React menerima props dan merender halaman.

![Diagram arsitektur aplikasi HIMASTI](himasti-architecture.png)

Rincian alur:

1. Browser membuka URL publik, `/portal/*`, atau `/admin/*`.
2. Laravel memetakan URL melalui `routes/web.php`; endpoint API terbatas didefinisikan di `routes/api.php`.
3. Middleware menjalankan pemeriksaan autentikasi anggota/pengurus, hak akses modul, dan pembagian props global Inertia.
4. Controller menggunakan Eloquent Model, `ImageUploadService`, layanan SDI, atau transaksi database sesuai kebutuhan.
5. Data dibaca atau ditulis ke PostgreSQL. File gambar publik disimpan ke disk `public`, sedangkan dokumen privat disimpan ke disk `local`.
6. Controller mengembalikan data sebagai props Inertia; `resources/js/app.jsx` memuat halaman React berdasarkan nama komponen.

### 1.4.1 Integrasi SDI

Integrasi identitas anggota mempunyai dua jalur yang disiapkan oleh kode:

- **Service Users API:** `ServiceUsersClient` memanggil layanan SDI untuk autentikasi kredensial, pemeriksaan informasi login, verifikasi TOTP, dan pengambilan profil pengguna. Default base URL pada konfigurasi layanan adalah `https://service-users.del.ac.id/api/v1`.
- **OpenID Connect:** `OidcService` menyiapkan Authorization Code Flow dengan PKCE S256, `state`, `nonce`, pertukaran authorization code, pengambilan UserInfo, dan verifikasi ID Token menggunakan JWKS.

Ketika login kredensial dipakai, input NIM atau email dipetakan menjadi kandidat username SDI. NIM dengan pola `11S...` dicoba sebagai username `ifs...`; untuk email, bagian sebelum `@` juga dicoba. Bila SDI mensyaratkan TOTP, sistem menyimpan token login sementara di session dan mengarahkan pengguna ke halaman verifikasi TOTP.

`AnggotaSyncService` memeriksa kelayakan program studi Informatika dan status pengguna sebelum membuat atau memperbarui data anggota lokal. Middleware Portal Anggota tetap melakukan pemeriksaan ulang terhadap data lokal: program studi harus `Informatika` dan status anggota harus `Aktif`.

> Integrasi OIDC memerlukan konfigurasi client dan redirect URI yang sah dari SDI. Keberadaan kelas dan route OIDC di source code tidak dengan sendirinya membuktikan bahwa OIDC produksi sudah diaktifkan.

## 1.5 Batas Arsitektur dan Ketergantungan

- **Tidak ada service backend terpisah** untuk modul publik, anggota, dan admin; semuanya berjalan di aplikasi Laravel yang sama.
- **Fitur utama tidak menggunakan REST API khusus untuk setiap modul.** Form dan aksi admin/portal dikirim melalui route web Laravel dan respons Inertia/redirect.
- `routes/api.php` saat ini berisi endpoint uji rate limit dan `POST /api/fetch-users`; endpoint ini dilindungi token Bearer melalui `ApiCheckTokenMiddleware`.
- Ketergantungan eksternal utama adalah SDI Service Users API dan, saat dipakai, server OpenID Connect SDI.
- PostgreSQL adalah target database lokal/produksi pada panduan proyek. Konfigurasi tes otomatis memakai SQLite `:memory:`.

---

# 2. Peta Direktori & File Kunci

## 2.1 Backend Laravel

| Lokasi | Isi dan tanggung jawab |
|---|---|
| `routes/web.php` | Route website publik, autentikasi, file privat, Portal Anggota, dan Panel Pengurus |
| `routes/api.php` | Route API eksternal terbatas: `/test-limit` dan `/fetch-users` |
| `routes/console.php` | Perintah Artisan; pada snapshot ini hanya terdapat perintah `inspire` bawaan |
| `app/Http/Controllers/Himasti/AuthController.php` | Login anggota, login pengurus, OIDC callback, TOTP, logout, dan status autentikasi |
| `app/Http/Controllers/Himasti/MemberPortalController.php` | Halaman dan aksi Portal Anggota |
| `app/Http/Controllers/Himasti/FileDownloadController.php` | Penyajian media publik dan pengunduhan berkas privat dengan pemeriksaan akses |
| `app/Http/Controllers/Himasti/Public/` | Controller publik yang dipisah berdasarkan beranda, organisasi, kegiatan, editorial, dan layanan |
| `app/Http/Controllers/Himasti/Admin/` | Controller Panel Pengurus yang dipisah berdasarkan organisasi, anggota, kegiatan, editorial, keuangan/store, akademik/prestasi, tata kelola, dan pengaturan sistem |
| `app/Http/Middleware/EnsureAnggotaAuthenticated.php` | Pemeriksaan session anggota, prodi, dan status Aktif |
| `app/Http/Middleware/EnsurePengurusAccess.php` | Pemeriksaan session pengurus serta mode akses lihat/kelola |
| `app/Http/Middleware/HandleInertiaRequests.php` | Props global seperti situs, kontak, pengguna aktif, flash message, CSRF token, dan tahun berjalan |
| `app/Http/Middleware/ApiCheckTokenMiddleware.php` | Pemeriksaan token Bearer untuk endpoint API eksternal |
| `app/Models/` | Model Eloquent domain HIMASTI dan model pendukung aplikasi |
| `app/Services/ImageUploadService.php` | Unggah, penggantian, penghapusan, resolusi URL, dan invalidasi cache media publik |
| `app/Services/Sdi/` | `ServiceUsersClient`, `OidcService`, `AnggotaSyncService`, dan exception integrasi SDI |
| `app/Providers/AppServiceProvider.php` | Force HTTPS pada kondisi konfigurasi tertentu, rate limiter, dan view composer |
| `bootstrap/app.php` | Registrasi route, middleware alias, trust proxy, dan penanganan exception API |

### 2.1.1 Kelompok Controller

| Kelompok | Controller | Area |
|---|---|---|
| Publik | `HomePublicController` | Beranda |
| Publik | `OrganizationPublicController` | Profil, kabinet, divisi, anggota dan alumni |
| Publik | `ActivityPublicController` | Program kerja, event, pendaftaran, status pendaftaran, bukti bayar |
| Publik | `EditorialPublicController` | Berita, galeri, store, prestasi, Pemira |
| Publik | `ServicePublicController` | Kalender, keuangan publik, Oprec, aspirasi publik, akademik, kontak, kerja sama |
| Portal | `MemberPortalController` | Profil anggota, event saya, aspirasi, Oprec, akademik, prestasi |
| Admin | `OrganizationAdminController`, `MemberAdminController` | Profil organisasi, periode, divisi, pengurus, banner, data anggota, sinkronisasi SDI |
| Admin | `ActivityAdminController`, `EditorialAdminController` | Program kerja, event, pendaftaran, verifikasi pembayaran, berita, galeri, Oprec |
| Admin | `FinanceStoreAdminController` | Merchandise, transaksi keuangan, uang kas kelas, ekspor dan cetak laporan |
| Admin | `AcademicAchievementAdminController` | Bank soal, tutor, kalender akademik, prestasi |
| Admin | `GovernanceAdminController` | Hasil rapat, Pemira, aspirasi |
| Admin | `SystemSettingAdminController` | Mitra, pengaturan situs/kontak, akun pengurus, log aktivitas |

## 2.2 Frontend React dan CSS

| Lokasi | Isi dan tanggung jawab |
|---|---|
| `resources/js/app.jsx` | Entry Inertia React; menemukan halaman dari `import.meta.glob('./pages/himasti/**/*.jsx')` |
| `resources/js/pages/himasti/Public/` | 29 halaman publik pada snapshot ZIP |
| `resources/js/pages/himasti/Member/` | 7 halaman Portal Anggota |
| `resources/js/pages/himasti/Admin/` | 20 halaman Panel Pengurus |
| `resources/js/pages/himasti/Auth/` | Login, Forbidden, dan halaman TOTP SDI |
| `resources/js/himasti/layouts/PublicLayout.jsx` | Kerangka halaman publik |
| `resources/js/himasti/layouts/MemberLayout.jsx` | Kerangka Portal Anggota |
| `resources/js/himasti/layouts/AdminLayout.jsx` | Kerangka Panel Pengurus |
| `resources/js/himasti/components/` | Komponen UI, feedback, media, dan field unggah gambar |
| `resources/js/himasti/lib/format.js` | Helper tampilan seperti format rupiah dan label status |
| `resources/css/app.css` | Entry CSS dan impor font eksternal serta seluruh CSS HIMASTI |
| `resources/css/himasti/` | Token/base, layout beranda, organisasi/kegiatan, editorial/layanan, store/akademik/auth, dan admin/detail |
| `resources/views/app.blade.php` | Root HTML yang memuat Vite dan Inertia |

## 2.3 Database, Seeder, dan Pengujian

| Lokasi | Isi dan tanggung jawab |
|---|---|
| `database/migrations/` | Migrasi tabel domain HIMASTI dan tabel pendukung Laravel |
| `database/seeders/DatabaseSeeder.php` | Seeder utama; memanggil seeder data dasar saat tabel anggota kosong, serta konfigurasi kontak dan kas |
| `database/seeders/HimastiReengineeringSeeder.php` | Data awal organisasi dan konten contoh |
| `database/seeders/KabinetLengkapSeeder.php` | Data pelengkap kabinet, divisi, kegiatan, berita, galeri, dan data contoh terkait |
| `database/seeders/SiteSettingSeeder.php` | Nilai default kontak/key-value |
| `database/seeders/KasKelasSeeder.php` | Master kelas dan contoh periode kas/pembayaran |
| `tests/Feature/` | Uji SRS, autentikasi kredensial SDI, integrasi SDI, dan API |
| `tests/Unit/` | Uji helper dan middleware |
| `Dockerfile`, `docker-compose.yml`, `docker/` | Build image, layanan PostgreSQL/aplikasi, entrypoint, dan konfigurasi Caddy |

---

# 3. Skema Basis Data

## 3.1 Ringkasan Skema

Berdasarkan seluruh `Schema::create()` pada migrasi, terdapat **33 tabel domain/aplikasi HIMASTI**. Jumlah tersebut terdiri dari 27 tabel pada migrasi inti, tiga tabel tambahan kas kelas, serta `site_settings`, `mitra_partner`, dan `hasil_rapat`. Laravel juga membuat delapan tabel pendukung melalui migrasi bawaan, antara lain `users`, `sessions`, `cache`, dan tabel queue.

Migrasi inti diberi komentar sebagai skema SRS dengan 27 tabel. Jumlah 33 di atas dihitung dari migrasi yang benar-benar berada pada ZIP, termasuk migrasi tambahan bertanggal 3–10 Desember 2026. Tidak ditemukan file ERD atau PDM terpisah di ZIP; daftar relasi di bawah diturunkan dari foreign key pada migrasi dan relasi Eloquent.

## 3.2 Kelompok Tabel dan Peran

### 3.2.1 Organisasi dan Konfigurasi Situs

| Tabel | Kolom utama | Relasi/peran |
|---|---|---|
| `periode` | `id`, `nama`, `tahun_mulai`, `tahun_selesai`, `aktif` | Induk periode kepengurusan dan periode Oprec |
| `divisi` | `id`, `periode_id`, `nama`, `deskripsi`, `foto`, `pengelola_akademik` | Terhubung ke periode; menjadi unit program kerja, event, berita, galeri, dan akun pengurus |
| `pengurus` | `id`, `periode_id`, `divisi_id`, `nama`, `jabatan`, `foto`, `urutan` | Data struktur/pengurus organisasi per periode |
| `pengaturan_situs` | `nama_situs`, `logo`, `tentang`, `visi`, `misi`, email, WhatsApp, Instagram | Profil dan informasi identitas situs |
| `site_settings` | `key`, `value` | Konfigurasi kontak/media sosial key-value; dibaca melalui cache |
| `banner` | `judul`, `gambar`, `tautan`, `tampil_mulai`, `tampil_sampai`, `urutan` | Banner beranda berdasarkan rentang tanggal tampil |
| `mitra_partner` | `nama_instansi`, `kategori`, `logo`, `urutan`, `aktif` | Logo mitra/sponsor/media partner yang dapat dikelola admin |
| `hasil_rapat` | `judul`, `jenis`, `divisi_id`, `tanggal`, `jumlah_peserta`, `ringkasan`, `status`, `diunggah_oleh` | Dokumentasi hasil rapat organisasi |

### 3.2.2 Keanggotaan dan Hak Akses

| Tabel | Kolom utama | Relasi/peran |
|---|---|---|
| `anggota` | `nim` (unik), `nama`, `angkatan`, `program_studi`, `email`, `no_hp`, `foto`, `bio`, `status`, `kelas_id`, `terakhir_login` | Data anggota/alumni; status `Aktif`, `Tidak Aktif`, atau `Alumni` |
| `kelas` | `kode` (unik), `nama`, `angkatan`, `aktif`, `urutan` | Master kelas; satu kelas dapat mempunyai banyak anggota dan pembayaran kas |
| `akun_pengurus` | `username` (unik), `password_hash`, `peran`, `divisi_id`, `status`, `gagal_login`, `dikunci_sampai` | Akun login pengurus dan data konfigurasi RBAC |
| `log_aktivitas` | `akun_id`, `modul`, `aktivitas`, `keterangan`, `waktu` | Audit trail aktivitas pengurus |

### 3.2.3 Program Kerja, Event, Publikasi, dan Galeri

| Tabel | Kolom utama | Relasi/peran |
|---|---|---|
| `program_kerja` | `divisi_id`, `nama`, `penanggung_jawab`, tanggal mulai/selesai, `status`, proposal, LPJ, `status_tinjauan`, `catatan_tinjauan`, `ditinjau_oleh`, `gambar` | Program kerja tiap divisi dan proses review |
| `event` | `divisi_id`, `judul`, `tanggal`, `waktu`, `tempat`, `poster`, `status`, `pendaftaran_dibuka`, `sasaran_peserta`, `kuota`, `batas_daftar`, `biaya` | Data event dan ketentuan pendaftaran |
| `pendaftaran_event` | `nomor` (unik), `event_id`, `anggota_id`, nama/email/no. HP/instansi, `status`, `bukti_bayar`, `diverifikasi_oleh` | Pendaftaran publik atau anggota ke suatu event |
| `berita` | `divisi_id`, `penulis_id`, `judul`, `isi`, `gambar`, `status`, `tanggal_terbit` | Artikel/berita organisasi |
| `album_galeri` | `divisi_id`, `judul`, `tanggal_kegiatan` | Induk album dokumentasi |
| `foto_galeri` | `album_id`, `file`, `keterangan` | Foto di dalam album |

### 3.2.4 Layanan Anggota dan Akademik

| Tabel | Kolom utama | Relasi/peran |
|---|---|---|
| `periode_oprec` | `periode_id`, `nama`, `tanggal_buka`, `tanggal_tutup` | Periode open recruitment |
| `pendaftar_oprec` | `periode_oprec_id`, `anggota_id`, `divisi_pilihan_id`, `alasan`, `status`, `catatan` | Pendaftaran Oprec; unik untuk kombinasi periode dan anggota |
| `aspirasi` | `nomor` (unik), `anggota_id`, `kategori`, `judul`, `isi`, `anonim`, `status` | Aspirasi dari anggota |
| `tanggapan_aspirasi` | `aspirasi_id`, `akun_id`, `isi`, `dibuat_pada` | Tanggapan pengurus terhadap aspirasi |
| `bank_soal` | `mata_kuliah`, `semester`, `tahun`, `file`, `status`, `alasan_tolak`, `pengunggah_anggota_id`, `disetujui_oleh` | Materi/bank soal dengan moderasi |
| `permintaan_tutor` | `anggota_id`, `mata_kuliah`, `topik`, `waktu_luang`, `mode`, `status`, `tutor_id`, jadwal, tempat/tautan, penanganan | Pengajuan tutor sebaya |
| `kalender_akademik` | `judul`, `jenis`, `tanggal_mulai`, `tanggal_selesai`, `keterangan`, `dibuat_oleh` | Agenda akademik dan organisasi |
| `prestasi` | `anggota_id`, `nama_mahasiswa`, `nama_lomba`, `capaian`, `kategori`, `penyelenggara`, `tingkat`, `tanggal`, bukti, `link_bukti`, foto, ringkasan, detail, `status`, `diverifikasi_oleh` | Prestasi anggota maupun data historis yang tidak terhubung ke akun anggota |

### 3.2.5 Store, Keuangan, Pemira, dan Permintaan Kerja Sama

| Tabel | Kolom utama | Relasi/peran |
|---|---|---|
| `produk` | `nama`, `deskripsi`, `harga`, `varian`, `foto`, `galeri_foto`, `status` | Katalog produk HIMASTI Store |
| `transaksi_keuangan` | `tanggal`, `jenis`, `kategori`, `nominal`, `keterangan`, `bukti`, `dicatat_oleh` | Transaksi pemasukan/pengeluaran organisasi |
| `periode_kas` | `nama`, `bulan`, `tahun`, `nominal_per_kelas`, `tenggat_bayar` | Periode iuran kas; kombinasi bulan-tahun unik |
| `pembayaran_kas_kelas` | `periode_kas_id`, `kelas_id`, `status`, `tanggal_bayar`, `nominal`, `catatan`, `transaksi_keuangan_id`, `dicatat_oleh` | Status kas per kelas; unik per periode dan kelas |
| `pemira` | `nama`, `tanggal_mulai`, `tanggal_selesai`, `hasil_diumumkan` | Periode pemilihan raya |
| `kandidat` | `pemira_id`, `nomor_urut`, `nama`, `foto`, `visi`, `misi`, `perolehan_suara` | Kandidat dan rekap suara Pemira |
| `kerja_sama` | `nama`, `email`, `instansi`, `jenis`, `pesan`, `status`, `catatan` | Formulir permintaan kolaborasi dari publik |

## 3.3 Relasi Utama

Relasi utama yang terlihat pada foreign key migrasi:

- `periode` 1:N `divisi`, `pengurus`, dan `periode_oprec`.
- `divisi` 1:N `pengurus`, `program_kerja`, `event`, `berita`, `album_galeri`, dan akun pengurus yang terikat divisi.
- `event` 1:N `pendaftaran_event`; `album_galeri` 1:N `foto_galeri`.
- `anggota` 1:N `pendaftaran_event`, `pendaftar_oprec`, `aspirasi`, `permintaan_tutor`, dan `prestasi`; anggota juga dapat mengunggah bank soal.
- `periode_oprec` 1:N `pendaftar_oprec`; kombinasi `periode_oprec_id` dan `anggota_id` dibatasi unik.
- `aspirasi` 1:N `tanggapan_aspirasi`.
- `kelas` 1:N `anggota` dan `pembayaran_kas_kelas`; `periode_kas` 1:N `pembayaran_kas_kelas`.
- `pembayaran_kas_kelas` dapat menunjuk `transaksi_keuangan` agar status kas dan saldo transaksi tetap terkait.
- `pemira` 1:N `kandidat`.
- `akun_pengurus` menjadi pencatat atau verifikator pada beberapa tabel, termasuk transaksi, pembayaran kas, prestasi, dan log aktivitas.

## 3.4 Constraint, Status, dan Catatan Skema

- `anggota.nim`, `akun_pengurus.username`, nomor pendaftaran event, nomor aspirasi, dan kombinasi periode-kelas memiliki constraint unik sesuai migrasi.
- Status anggota: `Aktif`, `Tidak Aktif`, `Alumni`.
- Status program kerja: `Rencana`, `Berjalan`, `Selesai`, `Batal`; status tinjauan: `Menunggu Tinjauan`, `Disetujui`, `Perlu Revisi`.
- Status event: `Draf` atau `Terbit`; sasaran peserta: `Umum` atau `Anggota saja`.
- Status pendaftaran event mencakup `Terdaftar`, `Menunggu Pembayaran`, `Menunggu Verifikasi`, `Ditolak`, dan `Dibatalkan`.
- Status bank soal: `Menunggu Persetujuan`, `Disetujui`, `Ditolak`; status prestasi: `Menunggu Verifikasi`, `Disetujui`, `Ditolak`.
- Tabel `site_settings` dan `pengaturan_situs` memiliki fungsi berbeda: `site_settings` merupakan penyimpanan key-value yang digunakan untuk kontak, sedangkan `pengaturan_situs` menyimpan profil situs/organisasi.
- Tabel `banner` dipetakan oleh model `BannerBeranda`; nama model tidak sama dengan nama tabel.

## 3.5 Seeder

`DatabaseSeeder` menjalankan `HimastiReengineeringSeeder` apabila tabel `anggota` masih kosong, kemudian menjalankan `SiteSettingSeeder` dan `KasKelasSeeder`. `KabinetLengkapSeeder` tersedia sebagai seeder tambahan dan dapat dijalankan terpisah. Seeder kas membuat master delapan kelas contoh (`11IF1` sampai `14IF2`) dan beberapa periode pembayaran untuk kebutuhan awal/pengujian.

Data yang dibuat oleh seeder harus diperlakukan sebagai data awal/contoh sampai pengurus memasukkan dan memvalidasi informasi organisasi yang resmi.

---

# 4. Kontrak Route, API, dan Keamanan

## 4.1 Route Website Publik

| Area | Route penting | Controller utama |
|---|---|---|
| Beranda dan organisasi | `GET /`, `/tentang`, `/anggota`, `/divisi`, `/divisi/{divisi}` | `HomePublicController`, `OrganizationPublicController` |
| Program kerja | `GET /proker`, `/proker/{proker}` | `ActivityPublicController` |
| Event | `GET /event`, `/event/{event}`, `/event/cek-status`; `POST /event/{event}/daftar`, `/pendaftaran-event/{pendaftaran}/bukti-bayar` | `ActivityPublicController` |
| Editorial dan store | `GET /berita`, `/berita/{berita}`, `/galeri`, `/galeri/{album}`, `/store`, `/store/{produk}` | `EditorialPublicController` |
| Prestasi dan Pemira | `GET /prestasi`, `/prestasi/{prestasi}`, `/pemira` | `EditorialPublicController` |
| Layanan | `GET /kalender`, `/keuangan`, `/oprec`, `/aspirasi`, `/akademik`, `/bank-soal/{slug}`, `/akademik/study-club/{slug}`, `/akademik/beasiswa-magang` | `ServicePublicController` |
| Kontak/kolaborasi | `GET /kontak`, `/kerja-sama`, `/kerja-sama/{kategori}`; `POST /kerja-sama` | `ServicePublicController` |
| Media publik | `GET /media/{path}` | `FileDownloadController::publicMedia` |

Akses publik dibatasi pada konten yang memang dipublikasikan oleh controller. Contohnya berita, event, dan prestasi menggunakan filter status sebelum data dikirim ke halaman publik.

## 4.2 Autentikasi dan Session

| Method | Route | Fungsi |
|---|---|---|
| `GET` | `/login` | Menampilkan halaman login anggota/pengurus |
| `POST` | `/login/anggota` | Login anggota melalui kredensial SDI jika jalur OIDC tidak diaktifkan |
| `GET` / `POST` | `/login/sdi-totp` | Menampilkan dan memverifikasi kode TOTP SDI |
| `POST` | `/login/pengurus` | Login akun pengurus lokal |
| `GET` | `/auth/openid/redirect` | Memulai OIDC authorization redirect |
| `GET` | `/auth/openid/callback`, `/sso/callback` | Callback OIDC |
| `POST` | `/logout` | Mengakhiri sesi |

Session aplikasi menyimpan identitas anggota di `anggota_id` dan pengurus di `pengurus_id`. Session diregenerasi setelah login pengurus; proses login anggota diselesaikan melalui metode provisioning/login SDI. Route TOTP dibatasi dengan `throttle:10,1`.

Login pengurus menggunakan `Hash::check()` terhadap `password_hash`. Setelah lima kegagalan berurutan, akun dikunci selama 15 menit melalui `gagal_login` dan `dikunci_sampai`. Saat login berhasil, penghitung kegagalan dan masa kunci direset serta aktivitas login dicatat.

## 4.3 Portal Anggota

Seluruh route `/portal/*` berada dalam grup middleware `anggota.auth`.

| Method | Route | Fungsi |
|---|---|---|
| `GET` / `POST` | `/portal/profil` | Lihat dan perbarui profil |
| `GET` | `/portal/dashboard` | Ringkasan layanan anggota |
| `GET` | `/portal/event-saya` | Daftar event yang diikuti |
| `GET` / `POST` | `/portal/aspirasi` | Lihat dan kirim aspirasi |
| `GET` / `POST` | `/portal/oprec` | Lihat periode dan mendaftar Oprec |
| `GET` / `POST` | `/portal/akademik`, `/portal/akademik/bank-soal`, `/portal/akademik/tutor` | Materi, unggah bank soal, permintaan tutor |
| `GET` / `POST` | `/portal/prestasi` | Lihat dan ajukan prestasi |

Middleware mengharuskan session anggota valid, record anggota tersedia, `program_studi` sama dengan `Informatika` (case-insensitive), dan status `Aktif`. Jika anggota tidak aktif/alumni atau tidak lagi ditemukan, session anggota dibersihkan dan akses ditolak.

## 4.4 Panel Pengurus

Route admin berada pada prefix `/admin` dan menerapkan middleware `pengurus.access:<modul>` untuk setiap kelompok modul.

| Modul | Route dasar |
|---|---|
| Dashboard | `/admin/dashboard` |
| Profil & kepengurusan | `/admin/profil-kepengurusan`, `/admin/periode`, `/admin/divisi`, `/admin/pengurus`, `/admin/banner` |
| Data anggota | `/admin/anggota`, `/admin/anggota/connect-sdi`, `/admin/anggota/sync-sdi`, `/admin/anggota/bulk-status` |
| Program kerja | `/admin/proker` |
| Event | `/admin/event`, `/admin/pendaftaran` |
| Verifikasi pembayaran event | `/admin/verifikasi-bayar` |
| Berita dan galeri | `/admin/berita-galeri`, `/admin/berita`, `/admin/album`, `/admin/foto-galeri` |
| Open recruitment | `/admin/oprec` |
| Merchandise | `/admin/merchandise` |
| Akademik | `/admin/akademik` |
| Hasil rapat | `/admin/hasil-rapat` |
| Prestasi | `/admin/prestasi` |
| Kerja sama | `/admin/kerja-sama` |
| Keuangan dan kas | `/admin/keuangan` |
| Pemira | `/admin/pemira` |
| Aspirasi | `/admin/aspirasi` |
| Akun pengurus | `/admin/akun-pengurus` |
| Pengaturan situs/kontak | `/admin/pengaturan-situs`, `/admin/pengaturan-kontak` |
| Audit | `/admin/log-aktivitas` |

**Catatan hitungan:** route dan halaman React pada ZIP menunjukkan 20 modul/halaman admin (termasuk dashboard dan log aktivitas), bukan 19 sebagaimana beberapa catatan proyek sebelumnya.

## 4.5 RBAC: Mode Lihat dan Mode Kelola

Middleware `EnsurePengurusAccess` menjalankan dua pemeriksaan:

1. Pengurus harus memiliki session valid dan status akun `Aktif`.
2. `bolehAkses($modul)` harus bernilai benar. Untuk request selain `GET`/`HEAD`, `bolehKelola($modul)` juga harus bernilai benar.

Implementasi `AkunPengurus::bolehAkses()` pada snapshot ini mengembalikan akses untuk **seluruh 20 kunci modul yang terdaftar bagi setiap akun pengurus berstatus Aktif**. Dengan demikian, pemeriksaan pembeda peran terutama dilakukan pada operasi tulis melalui `bolehKelola()`. Perilaku ini penting diperhatikan saat menilai kerahasiaan tampilan modul.

Aturan kelola yang tertulis pada kode:

| Modul/kelompok operasi | Peran yang dapat mengelola |
|---|---|
| `dashboard`, `log_aktivitas` | Tidak ada (lihat saja) |
| Akun pengurus, pengaturan situs/kontak, profil kepengurusan, anggota, Oprec, merchandise, prestasi, kerja sama | Super Admin, BPH, Bendahara |
| Program kerja, event, berita/galeri | Super Admin, BPH, Ketua Divisi, Bendahara |
| Akademik | Super Admin, BPH, Bendahara, serta Ketua Divisi jika divisinya ditandai `pengelola_akademik` |
| Keuangan, verifikasi pembayaran | Super Admin, Bendahara |
| Aspirasi | Super Admin, MPH |
| Pemira | Super Admin, Panitia Pemira |
| Hasil rapat | Super Admin, BPH |

Untuk modul yang tidak cocok dengan kasus khusus di atas, `bolehKelola()` menggunakan aturan default Super Admin.

> **Validasi kebijakan yang disarankan:** beberapa ringkasan kebutuhan lama menyebut akses lihat yang lebih terbatas per peran, sedangkan implementasi `bolehAkses()` saat ini membuka GET seluruh modul untuk semua pengurus aktif. Konfirmasikan dengan pemilik sistem apakah pola “semua dapat melihat, peran tertentu dapat mengubah” memang keputusan yang diinginkan. Jangan menyimpulkan tabel menu frontend sebagai pengganti pemeriksaan server.

## 4.6 File Publik dan Privat

- **Media publik:** gambar disimpan pada disk `public` (`storage/app/public`) dan dilayani melalui `/media/{path}`. `ImageUploadService` menggunakan nama file UUID, mendukung JPG/JPEG/PNG/WEBP, serta memiliki aturan default maksimal 2 MB untuk upload gambar.
- **Berkas privat:** disk `local` diarahkan ke `storage/app/private`. Pengunduhan dilakukan lewat route khusus dan `Storage::disk('local')->download()` setelah pemeriksaan session/owner/peran.
- Bank soal hanya dapat diunduh anggota yang login atau pengurus; anggota hanya dapat mengunduh item berstatus `Disetujui`.
- Proposal/LPJ program kerja diperiksa hak akses modul; untuk Ketua Divisi, controller unduhan juga memeriksa kecocokan `divisi_id` dengan dokumen.
- Bukti pembayaran, transaksi keuangan, dan bukti prestasi memiliki pemeriksaan akses yang berbeda berdasarkan pemilik atau peran.

## 4.7 API Terpisah

`routes/api.php` pada snapshot ini hanya mendefinisikan:

| Method | Endpoint | Middleware | Fungsi |
|---|---|---|---|
| `GET` | `/api/test-limit` | `throttle:req-limit` | Uji rate limiter |
| `POST` | `/api/fetch-users` | `throttle:req-limit`, `api.check.auth` | Mengambil daftar pengguna dari Service Users API |

`req-limit` dikonfigurasi menjadi 300 request per lima menit per alamat IP. Middleware API meminta token Bearer, memvalidasi token melalui `UserApi::getMe()`, lalu melampirkan atribut user dan hak akses dari `HakAksesModel`. API ini berbeda dari alur Inertia utama.

---

# 5. Aturan Bisnis Utama

## 5.1 Anggota dan Kelayakan Portal

1. Status anggota disimpan sebagai `Aktif`, `Tidak Aktif`, atau `Alumni`.
2. Portal Anggota hanya untuk record dengan `program_studi = Informatika` dan status `Aktif`.
3. Login SDI melakukan pemeriksaan kelayakan sebelum menyelesaikan sesi anggota. Data yang disinkronkan dari SDI dapat membuat atau memperbarui record anggota lokal.
4. Anggota tidak aktif dan alumni tetap dapat muncul pada direktori publik, tetapi tidak dapat memakai fitur yang dibatasi untuk anggota aktif.

## 5.2 Pendaftaran Event

1. Hanya event berstatus `Terbit` yang dapat ditampilkan pada detail dan diproses pendaftarannya.
2. Event `Anggota saja` memerlukan sesi anggota dengan status Aktif. Event `Umum` dapat didaftarkan oleh publik.
3. Pendaftaran ditolak bila pendaftaran ditutup, tenggat berakhir, atau kuota sudah habis.
4. Pemeriksaan kuota menggunakan transaksi database dan `lockForUpdate()` pada record event agar pendaftaran paralel tidak melewati kuota.
5. Email yang sama atau anggota yang sama tidak dapat mendaftar ulang pada event yang sama selama pendaftaran lama belum dibatalkan.
6. Event gratis dimulai dengan status `Terdaftar`; event berbayar dimulai dengan `Menunggu Pembayaran`.
7. Bukti pembayaran harus JPG/JPEG/PNG/WEBP/PDF dan maksimal 2 MB. Email verifikasi harus cocok dengan email pendaftaran; unggahan hanya diperbolehkan pada status `Menunggu Pembayaran` atau `Ditolak`. Setelah unggah, status berubah menjadi `Menunggu Verifikasi`.

## 5.3 Program Kerja dan LPJ

1. Program kerja terhubung dengan satu divisi.
2. Status program kerja meliputi `Rencana`, `Berjalan`, `Selesai`, dan `Batal`.
3. Tinjauan pengurus memakai status `Menunggu Tinjauan`, `Disetujui`, atau `Perlu Revisi` beserta catatan tinjauan.
4. Method `lpjTerlambat()` menandai LPJ terlambat apabila status program kerja `Selesai`, file LPJ belum tersedia, dan tanggal selesai telah lewat lebih dari 14 hari.

## 5.4 Keuangan dan Uang Kas Kelas

1. Satu periode kas unik untuk kombinasi bulan dan tahun.
2. Setiap periode kas memiliki baris pembayaran untuk kelas yang aktif; kombinasi periode-kelas bersifat unik.
3. Ketika kas ditandai `Sudah Bayar`, sistem membuat transaksi pemasukan berjenis `Uang Kas` dan menyimpan relasi transaksi pada `pembayaran_kas_kelas`.
4. Jika pembayaran ditandai ulang, transaksi terkait diperbarui dan tidak dibuat duplikat.
5. Saat pembayaran dibatalkan, status kembali `Belum Bayar`, relasi transaksi dilepas, dan transaksi pemasukan terkait dihapus dalam transaksi database.
6. Operasi penandaan kas menggunakan database transaction dan row lock.
7. Halaman publik `/keuangan` menampilkan ringkasan publik; detail transaksi dan data kas lebih terbatas di UI berdasarkan status login. Data pribadi dan bukti transaksi tidak semestinya dikirim ke payload publik.

## 5.5 Open Recruitment

- Oprec mempunyai periode yang dihubungkan ke periode kepengurusan.
- Pendaftaran menghubungkan anggota ke divisi pilihan dan menyimpan alasan serta status seleksi.
- Constraint unik `(periode_oprec_id, anggota_id)` mencegah pendaftaran berulang oleh anggota yang sama dalam satu periode.
- Status seleksi pada skema awal: `Diproses`, `Wawancara`, `Diterima`, `Tidak Diterima`.

## 5.6 Aspirasi

- Aspirasi dikirim oleh anggota melalui Portal Anggota dan mempunyai flag `anonim`.
- Status awal adalah `Baru`; pengelolaan/tanggapan dilakukan oleh pengurus melalui tabel `tanggapan_aspirasi`.
- Tampilan publik dirancang untuk menampilkan rekap tanpa mengungkap identitas pengirim pada aspirasi anonim.

## 5.7 Bank Soal dan Tutor Sebaya

- Bank soal mempunyai status moderasi `Menunggu Persetujuan`, `Disetujui`, atau `Ditolak`.
- Pengunggah anggota disimpan pada `pengunggah_anggota_id`; pengurus yang menyetujui disimpan pada `disetujui_oleh`.
- Unduhan untuk anggota hanya diizinkan bila status bank soal `Disetujui`; pengurus menggunakan pemeriksaan sesi pengurus pada controller file.
- Kategori file seperti UTS, UAS, Kuis, Tugas, Proyek, Praktikum, dan Materi dapat diinferensikan dari path/nama mata kuliah melalui `BankSoal::inferJenisFromText()`.
- Permintaan tutor menyimpan mata kuliah, topik, waktu luang, mode, status, tutor, jadwal, tempat/tautan, dan informasi penanganan.

## 5.8 Prestasi

- Prestasi yang diajukan anggota masuk dengan status menunggu verifikasi.
- Pengurus memilih keputusan `Disetujui` atau `Ditolak`; penolakan harus menyertakan alasan.
- Data publik hanya menampilkan prestasi yang disetujui.
- Skema mendukung data historis tanpa foreign key anggota melalui `nama_mahasiswa`.

## 5.9 Store, Pemira, dan Kerja Sama

- HIMASTI Store merupakan katalog informasi produk dan mengarahkan pemesanan melalui tautan WhatsApp; tidak ditemukan implementasi keranjang/checkout pada rute yang diperiksa.
- Pemira menyimpan periode, kandidat, visi/misi, dan angka perolehan suara. Route admin menyediakan pembaruan angka serta pengumuman hasil; tidak ditemukan route pemungutan suara publik pada `routes/web.php`.
- Formulir kerja sama publik menyimpan nama, email, instansi, jenis permintaan, pesan, dan status tindak lanjut.

---

# 6. Struktur Frontend & Konvensi UI

## 6.1 Inertia dan Pemuatan Halaman

`resources/js/app.jsx` memanggil `createInertiaApp()`. Nama komponen Inertia dicari melalui glob `./pages/himasti/**/*.jsx`; karena itu halaman baru harus berada di bawah direktori tersebut dan nama komponen yang dikirim controller harus sesuai dengan path halaman. Contoh: `himasti/Public/Beranda` dipetakan ke `resources/js/pages/himasti/Public/Beranda.jsx`.

Root HTML berada di `resources/views/app.blade.php` dan memuat `resources/css/app.css` serta `resources/js/app.jsx` lewat Laravel Vite Plugin.

## 6.2 Layout dan Komponen Bersama

Tiga layout utama:

- `PublicLayout.jsx` untuk navigasi dan footer publik.
- `MemberLayout.jsx` untuk area anggota.
- `AdminLayout.jsx` untuk navigasi Panel Pengurus.

Komponen reusable berada di `resources/js/himasti/components/`, misalnya komponen feedback, layout UI, media, shared UI, dan `ImageUploadField.jsx`. Sebelum membuat komponen baru, periksa folder ini untuk menghindari duplikasi pola tampilan.

## 6.3 Styling dan Design Tokens

`resources/css/app.css` mengimpor tujuh berkas CSS tematik di `resources/css/himasti/`. Token warna dan gaya dasar berada di `tokens-and-base.css`; halaman dipisah ke file layout, organisasi/kegiatan, editorial/layanan, store/akademik/auth, dan admin/detail.

Font yang dimuat melalui Google Fonts pada entry CSS adalah Nunito, Plus Jakarta Sans, dan JetBrains Mono. Jika environment produksi membatasi akses ke Google Fonts, tampilan akan menggunakan fallback font yang tersedia.

## 6.4 Build dan Konvensi

- Development: `npm run dev`.
- Build: `npm run build`.
- Pemeriksaan ESLint dilakukan dengan perintah `npx eslint ...`; `package.json` pada ZIP tidak mendefinisikan script `lint`.
- Gunakan Ziggy untuk helper route sisi JavaScript bila sesuai dengan pola yang sudah ada.
- Props dari Laravel perlu dibatasi pada data yang diperlukan oleh layar; jangan mengirim atribut privat seperti hash password, file bukti, atau informasi pribadi ke halaman publik.

---

# 7. Setup Lokal, Pengujian, dan Troubleshooting

## 7.1 Prasyarat

| Komponen | Kebutuhan yang tercantum di proyek |
|---|---|
| PHP | `>= 8.2`; Docker menggunakan PHP 8.4 |
| Composer | `>= 2.x` |
| Node.js | `>= 20.x`; Docker build memakai Node 22 |
| npm | Versi yang kompatibel dengan Node yang dipakai |
| PostgreSQL | `>= 14` untuk lingkungan lokal; Docker memakai PostgreSQL 17 |
| Ekstensi PHP | `pdo_pgsql`, `pgsql`, `pdo_sqlite`, `mbstring`, `openssl`, `fileinfo`, `gd`, `zip`; runtime Docker juga menginstal `intl`, `bcmath`, `opcache`, `redis`, dan `pcntl` |

## 7.2 Instalasi Lokal (PowerShell)

Jalankan perintah dari root folder proyek:

```powershell
# 1. Pasang dependency PHP dan JavaScript
composer install
npm install

# 2. Siapkan environment
Copy-Item .env.example .env
php artisan key:generate

# 3. Atur koneksi PostgreSQL di .env:
# DB_CONNECTION=pgsql
# DB_HOST=127.0.0.1
# DB_PORT=5432
# DB_DATABASE=db_himasti
# DB_USERNAME=<user_database>
# DB_PASSWORD=<password_database>

# 4. Migrasi dan seed data dasar
php artisan migrate
php artisan db:seed

# 5. Seeder data kabinet tambahan (opsional sesuai kebutuhan demo)
php artisan db:seed --class=KabinetLengkapSeeder --force

# 6. Symlink storage (bila dibutuhkan) dan build aset
php artisan storage:link
npm run build

# 7. Jalankan backend
php artisan serve --host=127.0.0.1 --port=8000

# 8. Terminal terpisah untuk hot reload frontend
npm run dev
```

Jangan menyimpan kredensial database, `APP_KEY`, client secret OIDC, maupun token Service Users API ke repository. Isi `.env` lokal dengan nilai yang diberikan administrator layanan.

## 7.3 Variabel Environment Penting

| Kelompok | Variabel |
|---|---|
| Aplikasi | `APP_NAME`, `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_URL`, `ASSET_URL`, `APP_TIMEZONE`, `FORCE_HTTPS` |
| Database | `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` |
| Session/cache/storage | `SESSION_DRIVER`, `SESSION_LIFETIME`, `SESSION_ENCRYPT`, `FILESYSTEM_DISK`, `QUEUE_CONNECTION`, `CACHE_STORE` |
| Mail | `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` |
| OIDC | `OIDC_ENABLED`, `OIDC_ISSUER`, endpoint authorize/token/userinfo/JWKS, `OIDC_CLIENT_ID`, `OIDC_CLIENT_SECRET`, `OIDC_REDIRECT_URI`, `OIDC_SCOPES` |
| Service Users | `USERS_SERVICE_BASE_URL`, `USERS_SERVICE_TOKEN`, `USERS_SERVICE_SYSTEM_ID`, `USERS_SERVICE_INFORMATIKA_PRODI_IDS` |
| Mode demo | `SDI_ALLOW_DEMO_LOGIN` (tetap nonaktifkan di produksi) |
| Docker | `APP_PORT`, `RUN_MIGRATIONS` |

Nama variabel di atas dibaca dari `.env.example`, `config/services.php`, `config/sdi.php`, dan `docker-compose.yml`. Nilai rahasia tidak ditulis pada dokumen ini.

## 7.4 Pengujian dan Pemeriksaan Kualitas

Konfigurasi `phpunit.xml` menjalankan tes dengan `APP_ENV=testing`, SQLite `:memory:`, session array, cache array, mail array, dan `OIDC_ENABLED=false`. Dengan konfigurasi ini, tes tidak menggunakan database PostgreSQL lokal.

Perintah yang tersedia/tercantum pada proyek:

```powershell
# Semua unit dan feature test
php artisan test

# Suite utama website
php artisan test --filter=HimastiSrsTest

# Tes integrasi SDI
php artisan test --filter=SdiIntegrationTest

# Tes login kredensial SDI
php artisan test --filter=SdiCredentialLoginTest

# Build frontend
npm run build

# ESLint (tidak ada script npm run lint pada package.json)
npx eslint resources/js/himasti resources/js/pages/himasti resources/js/app.jsx --format table

# PHP static analysis dan style check
php -d memory_limit=512M vendor/bin/phpstan analyse app/Http/Controllers/Himasti app/Services/Sdi app/Services/ImageUploadService.php
php vendor/bin/pint --test app/Http/Controllers/Himasti
```

Berkas test yang tersedia:

- Feature: `HimastiSrsTest.php`, `SdiCredentialLoginTest.php`, `SdiIntegrationTest.php`, `Controllers/Api/ApiControllerTest.php`.
- Unit: `ToolsHelperTest.php`, `ApiCheckTokenMiddlewareTest.php`, `CheckAuthMiddlewareTest.php`.

Dokumen ini tidak menyatakan bahwa seluruh tes dijalankan pada saat penyusunan; daftar tersebut menunjukkan cakupan test yang tersedia di ZIP.

## 7.5 Troubleshooting

| Gejala | Penyebab yang mungkin | Penanganan |
|---|---|---|
| Halaman menampilkan error Vite manifest | Asset belum dibuild atau manifest tidak tersedia | Jalankan `npm install` lalu `npm run build`; pada mode development pastikan `npm run dev` tetap aktif |
| Perubahan `site_settings` tidak segera terlihat | Data key-value di-cache dengan key `himasti_site_settings_map` selama 3600 detik | Simpan melalui form pengaturan kontak atau jalankan `php artisan cache:clear` |
| Login anggota gagal meskipun format NIM benar | Service Users API tidak dapat dijangkau, pemetaan username tidak cocok, status/prodi tidak memenuhi syarat, atau perlu TOTP | Periksa `USERS_SERVICE_BASE_URL`, token, log Laravel, status SDI, dan alur TOTP |
| OIDC redirect gagal | Client ID/secret, issuer, endpoint, atau redirect URI belum dikonfigurasi sesuai SDI | Cocokkan seluruh `OIDC_*` dengan konfigurasi client SDI dan URL callback |
| Gambar tidak tampil setelah deploy | File disk `public` tidak ikut dipersistenkan atau path media tidak ditemukan | Pastikan volume storage persisten, path file benar, dan route `/media/{path}` aktif |
| Dokumen privat menghasilkan 403 | Session pemilik/pengurus tidak ada atau peran tidak memenuhi pemeriksaan file | Periksa session dan hak akses route unduhan; jangan mengubah dokumen privat menjadi media publik sebagai jalan pintas |
| Container app tidak dapat mengakses PostgreSQL | Network eksternal `sdi_network` belum dibuat atau `DB_HOST`/kredensial salah | Periksa network Docker, `docker compose ps`, health check PostgreSQL, dan environment |
| Perubahan langsung DB tidak muncul di beranda/kontak | Cache beranda atau cache kontak belum dibersihkan | Gunakan mekanisme update admin atau bersihkan cache aplikasi |

---

# 8. Panduan Pengembangan Rutin (How-To)

## 8.1 Menambahkan Halaman Publik Baru

1. Tambahkan method pada controller di `app/Http/Controllers/Himasti/Public/` yang sesuai dengan domain.
2. Tambahkan route `GET` di `routes/web.php` dan beri nama route yang konsisten.
3. Tambahkan halaman React di `resources/js/pages/himasti/Public/`.
4. Pastikan nama komponen di `Inertia::render()` cocok dengan path halaman React.
5. Gunakan `PublicLayout` dan komponen bersama yang sudah tersedia.
6. Ambil data melalui Eloquent; filter status publik sebelum mengirim props.
7. Tambahkan feature test untuk status HTTP, props, dan pencegahan kebocoran data.
8. Jalankan `php artisan test` dan `npm run build`.

## 8.2 Menambahkan Fitur Portal Anggota

1. Tambahkan route ke grup `Route::prefix('portal')->middleware('anggota.auth')`.
2. Tambahkan method pada `MemberPortalController` atau pecah controller bila tanggung jawab bertambah besar.
3. Tambahkan halaman React di `resources/js/pages/himasti/Member/`.
4. Gunakan anggota yang telah disediakan middleware; jangan menerima `anggota_id` dari input pengguna sebagai identitas utama.
5. Validasi data, relasi, dan kepemilikan record sebelum menulis/membaca.
6. Tambahkan tes untuk Anggota Aktif, Tidak Aktif, Alumni, dan pengguna tanpa sesi.

## 8.3 Menambahkan Modul Admin

1. Tambahkan route di grup `/admin` menggunakan `pengurus.access:<modul>`.
2. Daftarkan kunci modul baru pada `AkunPengurus::bolehAkses()`, `bolehKelola()`, `allowedModules()`, dan `editableModules()` bila menambah modul baru.
3. Buat atau perbarui controller admin tematik.
4. Tambahkan halaman React di `resources/js/pages/himasti/Admin/` dan gunakan `AdminLayout`.
5. Validasi operasi tulis pada server. Kontrol tombol frontend tidak menggantikan middleware.
6. Catat perubahan penting melalui `AkunPengurus::catatLog()`.
7. Uji operasi GET dan operasi tulis untuk seluruh peran yang relevan.

## 8.4 Menambahkan Tabel atau Kolom Database

1. Buat migration baru dengan nama yang menunjukkan perubahan.
2. Definisikan PK, FK, index, unique key, nullability, dan default value secara eksplisit.
3. Perbarui `$fillable`, `$casts`, relasi, dan nama tabel model Eloquent terkait.
4. Perbarui controller, validasi, serta props Inertia.
5. Buat atau perbarui seeder untuk data referensi yang diperlukan.
6. Tambahkan test migration/constraint dan skenario utama.
7. Jalankan tes pada SQLite in-memory dan, bila fitur terkait PostgreSQL, verifikasi juga pada PostgreSQL lokal.

## 8.5 Menambahkan Unggah File

1. Tentukan apakah file bersifat **publik** atau **privat** sebelum menentukan disk.
2. Untuk gambar publik, gunakan `ImageUploadService::imageRules()`, `upload()`, `replace()`, dan `delete()`.
3. Untuk berkas privat, simpan di disk `local` dan buat route unduhan yang melakukan verifikasi session, kepemilikan, status, dan peran sebelum `download()`.
4. Jangan mengirim path internal penyimpanan privat kepada pengunjung publik.
5. Tambahkan tes untuk format, ukuran, path, akses tidak sah, serta penghapusan/penggantian file lama.

## 8.6 Menambahkan Endpoint API

1. Tambahkan route pada `routes/api.php` dan tentukan middleware rate limit serta autentikasi.
2. Jika endpoint memerlukan token Service Users, gunakan atau perluas `ApiCheckTokenMiddleware`/`UserApi` sesuai kontrak layanan.
3. Kembalikan JSON dengan format yang konsisten (`status`, `message`, dan `data` pada API yang ada).
4. Tambahkan test sukses, token kosong, token tidak valid, dan kegagalan layanan eksternal.

---

# 9. Deployment Produksi (Docker) dan Operasional

## 9.1 Komponen Container

| Komponen | Implementasi | Peran |
|---|---|---|
| Database | `postgres:17`, container `s1if-himasti-postgres` | PostgreSQL dengan volume `pg_data` |
| Aplikasi | FrankenPHP 1 + PHP 8.4 + Caddy | Laravel pada port internal 8000 |
| Asset build | Node 22 dalam tahap build Docker | Menjalankan `npm ci` dan `npm run build` |
| PHP dependencies | Composer 2 | `composer install --no-dev` dan optimized autoload |
| Volume aplikasi | `himasti-app` di `/app` | Menyimpan kode runtime dan storage persisten |
| Network | External network `sdi_network` | Menghubungkan aplikasi dengan layanan SDI dan PostgreSQL |

**Catatan runtime:** Dockerfile aktif memakai FrankenPHP dan Caddy, bukan konfigurasi PHP-FPM/Nginx. Caddyfile aplikasi melayani root `/app/public` pada port 8000. HTTPS dapat disediakan pada lapisan reverse proxy di luar container sesuai topologi server.

## 9.2 Persiapan Environment dan Network

1. Buat `.env` dari `.env.example` dan isi nilai produksi, termasuk `APP_KEY`, password DB, konfigurasi OIDC, serta token Service Users bila diperlukan.
2. Pastikan `APP_ENV=production`, `APP_DEBUG=false`, URL aplikasi benar, serta `SDI_ALLOW_DEMO_LOGIN=false`.
3. Pastikan Docker network eksternal `sdi_network` tersedia sebelum menjalankan Compose. Catatan pada `docker-compose.yml` memberikan contoh subnet `10.11.0.0/16`; periksa terlebih dahulu agar tidak bertabrakan dengan network server yang sudah ada.
4. Pastikan password database tersedia karena `docker-compose.yml` mewajibkan `DB_PASSWORD`.

## 9.3 Build dan Jalankan

```bash
# Build image

docker compose build

# Jalankan PostgreSQL dan aplikasi

docker compose up -d

# Jalankan migrasi dan seeder awal pada database baru

docker compose exec app php artisan migrate --force --seed

# Periksa status container

docker compose ps

# Periksa health endpoint Laravel

curl -f http://localhost:8080/up

# Lihat log aplikasi

docker compose logs -f app
```

Port host default adalah `8080` dan dapat diganti melalui `APP_PORT`. Port PostgreSQL internal adalah `5432`. `docker-compose.yml` hanya mendefinisikan service database dan app; tidak terlihat service worker queue atau scheduler terpisah.

## 9.4 Perilaku Entrypoint

`docker/entrypoint.sh` melakukan hal berikut:

1. Menyalin source dari image ke volume `/app` saat volume kosong.
2. Saat volume sudah berisi aplikasi, menyinkronkan source image tanpa menimpa folder `storage/` dan `bootstrap/cache/`.
3. Membuat direktori storage/cache yang diperlukan.
4. Menjalankan Composer install hanya jika `vendor/autoload.php` belum ada.
5. Membuat symlink storage bila belum tersedia.
6. Menjalankan migrasi hanya ketika `RUN_MIGRATIONS=true`; default pada Compose adalah `false`.
7. Menjalankan `php artisan optimize:clear`, `php artisan optimize`, lalu FrankenPHP.

Karena migrasi otomatis dinonaktifkan secara default, lakukan migrasi secara eksplisit atau atur `RUN_MIGRATIONS=true` sesuai prosedur rilis yang disetujui.

## 9.5 Persistensi dan Batas Operasional

- Volume `pg_data` harus dibackup secara terjadwal sesuai kebijakan administrator database.
- Volume `himasti-app` menyimpan storage aplikasi; pastikan file gambar publik dan dokumen privat tidak hilang saat container diganti.
- Caddyfile menetapkan `upload_max_filesize=20M`, `post_max_size=25M`, `memory_limit=1024M`, dan batas waktu eksekusi yang panjang. Aturan validasi aplikasi tetap dapat lebih kecil, misalnya gambar 2 MB dan bukti pembayaran 2 MB.
- File `routes/console.php` pada snapshot ini hanya mendaftarkan command `inspire`. Tidak ditemukan jadwal otomatis domain HIMASTI pada file tersebut.
- `docker-compose.yml` tidak mendefinisikan container scheduler/queue worker. Bila kelak proses background atau notifikasi terjadwal diperlukan, desain dan konfigurasi layanan tersebut perlu ditambahkan serta diuji.

---

# 10. Catatan Handover dan Saran Pengembangan

## 10.1 Pekerjaan yang Perlu Dilanjutkan

Dokumen status proyek pada ZIP menyebut sejumlah hal yang masih memerlukan perhatian. Status rinci ini tetap perlu divalidasi terhadap data dan keputusan terbaru pemilik sistem:

1. **Verifikasi visual Portal Anggota dan Panel Pengurus:** fungsi internal tersedia, namun dokumen status menyatakan penyelarasan visual 1:1 dengan Figma belum selesai diverifikasi.
2. **Pengisian data organisasi riil:** nama pengurus periode arsip, foto dokumentasi, poster, foto produk, kandidat, mitra, dan materi pendukung perlu dikonfirmasi serta dilengkapi oleh pengurus.
3. **Data Study Club, beasiswa/magang, dan detail studi banding:** `ServicePublicController` memiliki pembangun data katalog/detail; dokumen status menyebut data detail tertentu masih berupa array di controller dan belum mempunyai CRUD admin khusus.
4. **Pendaftaran OIDC produksi:** route dan layanan OIDC tersedia, tetapi aktivasi produksi bergantung pada pendaftaran client SDI, secret, issuer, endpoint, dan redirect URI yang sesuai.
5. **Peta kontak:** halaman kontak pada catatan status masih berupa placeholder, belum berupa embed peta operasional.
6. **Konfirmasi kebijakan RBAC:** evaluasi apakah seluruh pengurus aktif memang boleh membaca seluruh 20 modul atau perlu pembatasan baca berdasarkan peran.

## 10.2 Catatan Teknis yang Perlu Diperhatikan

- **Perbedaan jumlah tabel:** dokumen arsitektur lama di folder `docs/` menyebut 32 tabel, sedangkan migrasi dalam ZIP menghasilkan 33 tabel domain HIMASTI setelah memperhitungkan migrasi tambahan.
- **Perbedaan jumlah modul admin:** dokumentasi sebelumnya menyebut 19 halaman/modul admin; direktori React dan daftar modul dalam model RBAC saat ini berisi 20 modul termasuk dashboard dan log aktivitas.
- **Pemisahan controller:** implementasi aktif yang diperiksa sudah dipecah ke controller `Public`, `Admin`, `Auth`, `MemberPortal`, dan `FileDownload`, tidak hanya satu `PublicController`/`AdminPanelController` seperti ilustrasi struktur lama.
- **Script lint:** `package.json` tidak menyediakan `npm run lint`; gunakan perintah ESLint langsung atau tambahkan script secara eksplisit.
- **Runtime Docker:** Dockerfile menggunakan FrankenPHP/Caddy. Catatan README yang menyebut PHP-FPM/Nginx tidak sesuai dengan Dockerfile saat ini.
- **Route API:** mayoritas fitur menggunakan route web + Inertia; jangan mengasumsikan setiap modul mempunyai REST API.
- **Scheduler:** tidak ditemukan jadwal bisnis di `routes/console.php` dan tidak ada service scheduler pada Compose saat ini.
- **Relasi event:** model `EventKegiatan` menyediakan relasi `pendaftar()`, bukan `pendaftaran()`. Gunakan nama relasi yang ada sebelum menambahkan eager loading atau agregasi.
- **Cache kontak:** `SiteSetting::allCached()` memakai cache satu jam dengan key `himasti_site_settings_map`; perubahan langsung ke database perlu diikuti invalidasi cache.

## 10.3 Prioritas Pengembangan yang Disarankan

1. **Validasi keamanan RBAC dan akses data sensitif** bersama pemilik sistem. Uji seluruh peran terhadap endpoint GET dan operasi tulis, serta akses bukti file.
2. **Selesaikan integrasi SDI produksi** dengan kredensial environment yang dikelola secara aman dan uji alur login, TOTP, OIDC, sinkronisasi, serta pemulihan kegagalan layanan.
3. **Pisahkan data statis yang perlu dikelola admin** menjadi tabel dan CRUD apabila pemilik sistem memang membutuhkan pembaruan tanpa perubahan kode.
4. **Lengkapi data organisasi resmi** dan lakukan verifikasi visual per halaman publik, portal, dan admin.
5. **Siapkan operasi produksi**: backup PostgreSQL, backup storage, prosedur migrasi, pemantauan log, pengelolaan secret, dan strategi rollback.
6. **Tambahkan pengujian akses file dan isolasi per divisi** yang lebih rinci, terutama pada halaman admin dan endpoint unduh privat.
7. **Evaluasi queue/scheduler** bila notifikasi, pengiriman email, sinkronisasi berkala, atau tugas terjadwal menjadi kebutuhan produksi.

## 10.4 Batasan Dokumen

Dokumen disusun dari pembacaan file dalam snapshot ZIP, termasuk route, middleware, controller, model, migration, konfigurasi, seeder, dan test. Dokumen ini tidak melakukan koneksi ke server SDI, database produksi, atau server Docker milik organisasi. Karena itu, dokumen tidak menyatakan bahwa integrasi eksternal, deployment produksi, maupun seluruh test sudah berhasil dijalankan pada saat penyusunan.

---

# Lampiran A. Daftar Referensi Source Code

| Topik | Berkas utama |
|---|---|
| Versi dependency | `composer.json`, `package.json`, `composer.lock`, `package-lock.json` |
| Routing | `routes/web.php`, `routes/api.php`, `routes/console.php` |
| Middleware | `app/Http/Middleware/EnsureAnggotaAuthenticated.php`, `EnsurePengurusAccess.php`, `HandleInertiaRequests.php`, `ApiCheckTokenMiddleware.php` |
| Autentikasi SDI/OIDC | `app/Http/Controllers/Himasti/AuthController.php`, `app/Services/Sdi/ServiceUsersClient.php`, `OidcService.php`, `AnggotaSyncService.php` |
| Hak akses | `app/Models/AkunPengurus.php` |
| File | `app/Http/Controllers/Himasti/FileDownloadController.php`, `app/Services/ImageUploadService.php`, `config/filesystems.php` |
| Database | `database/migrations/`, `app/Models/`, `database/seeders/` |
| Frontend | `resources/js/app.jsx`, `resources/js/pages/himasti/`, `resources/js/himasti/`, `resources/css/` |
| Testing | `phpunit.xml`, `tests/Feature/`, `tests/Unit/` |
| Docker | `Dockerfile`, `docker-compose.yml`, `docker/entrypoint.sh`, `docker/Caddyfile` |
| Dokumen proyek | `README.md`, `STRUKTUR_PROYEK.md`, `docs/00-ringkasan-proyek.md` s.d. `docs/05-cara-menjalankan.md` |

# Lampiran B. Istilah

| Istilah | Arti dalam proyek |
|---|---|
| HIMASTI | Himpunan Mahasiswa S1 Informatika Institut Teknologi Del |
| SDI | Sistem identitas/layanan pengguna Institut Teknologi Del yang dipakai untuk login dan sinkronisasi anggota |
| OIDC | OpenID Connect, lapisan identitas di atas OAuth 2.0 |
| PKCE | Proof Key for Code Exchange, proteksi pada Authorization Code Flow |
| TOTP | Time-based One-Time Password untuk verifikasi tambahan |
| RBAC | Role-Based Access Control, pembatasan kemampuan berdasarkan peran |
| Inertia.js | Penghubung Laravel dan React untuk pola aplikasi halaman tanpa API terpisah pada setiap layar |
| Seeder | Program pengisian data awal/contoh ke basis data |
| Disk public | Penyimpanan media yang dapat dilayani melalui route media publik |
| Disk local | Penyimpanan file privat yang harus melewati pemeriksaan akses sebelum diunduh |
