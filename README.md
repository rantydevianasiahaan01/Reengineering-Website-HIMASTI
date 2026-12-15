# Website Resmi HIMASTI IT Del

Portal resmi **Himpunan Mahasiswa S1 Informatika (HIMASTI) Institut Teknologi Del**, dibangun menggunakan **Laravel 12**, **React 19**, **Inertia.js**, dan **PostgreSQL** (`db_himasti`), serta terintegrasi dengan **SDI OpenID Connect (PKCE)** dan **Service Users API IT Del**.

---

## Ringkasan Fitur

- **Halaman Publik**: Beranda, Profil & Kepengurusan (BPH, MPH, Divisi, Kabinet), Direktori Anggota & Alumni, Program Kerja, Event & Pendaftaran, Berita & Galeri, HIMASTI Store (informasi katalog), Prestasi Mahasiswa, Pemira, Kalender Akademik, Transparansi Keuangan, Open Recruitment, Aspirasi, Bank Soal & Materi Akademik, serta Kontak & Kerja Sama.
- **Portal Anggota (`/portal/*`)**: Dashboard, Profil, Event Saya, Aspirasi, Open Recruitment, Bank Soal & Permintaan Tutor, serta Pengajuan Prestasi.
- **Panel Pengurus (`/admin/*`)**: 19 modul pengelolaan organisasi dengan kontrol akses berbasis peran (RBAC) sisi server (`Super Admin`, `BPH`, `Ketua Divisi`, `Bendahara`, `MPH`, `Panitia Pemira`).

---

## Dokumentasi Terkait

- Peta struktur proyek, alur request, autentikasi OIDC, dan matriks RBAC siap presentasi: [STRUKTUR_PROYEK.md](STRUKTUR_PROYEK.md).
- Panduan spesifikasi & serah terima awal: folder `docs/` (`00`–`05`).

---

## Perintah Pengembangan & Pengujian Lokal

```bash
# 1. Jalankan server Laravel & Vite
php artisan serve --host=127.0.0.1 --port=8000
npm run dev

# 2. Build aset produksi
npm run build

# 3. Pemeriksaan kualitas kode & pengujian
npx eslint resources/js/himasti resources/js/pages/himasti resources/js/app.jsx --format table
php -d memory_limit=512M vendor/bin/phpstan analyse app/Http/Controllers/Himasti app/Services/Sdi app/Services/ImageUploadService.php
php vendor/bin/pint --test app/Http/Controllers/Himasti
php artisan test --filter="HimastiSrsTest|SdiIntegrationTest"
```

---

## Cara Menjalankan dengan Docker

### 1. Prasyarat & Konfigurasi Environment
Pastikan Docker Engine / Docker Desktop beserta `docker compose` sudah terpasang. Jangan pernah menyimpan secret asli (`APP_KEY`, `DB_PASSWORD`, `OIDC_CLIENT_SECRET`, `USERS_SERVICE_TOKEN`) ke dalam Git.

```bash
cp .env.example .env
```

Isi minimal variabel berikut di `.env`:
- `DB_PASSWORD`: password PostgreSQL untuk layanan `db`
- `APP_KEY`: buat dengan `php artisan key:generate` (atau setelah container naik: `docker compose exec app php artisan key:generate --show`)
- Kredensial `OIDC_CLIENT_ID`, `OIDC_CLIENT_SECRET`, dan `USERS_SERVICE_TOKEN` bila `OIDC_ENABLED=true`

### 2. Port & Volume Persisten
- **Port HTTP Aplikasi**: `8080` (`http://localhost:8080`)
- **Port PostgreSQL Internal**: `5432` (antar-container pada network Compose)
- **Volume Persisten**:
  - `himasti_pgdata` -> data PostgreSQL (`/var/lib/postgresql/data`)
  - `himasti_storage` -> file unggahan lokal (`/var/www/html/storage/app`)

### 3. Build, Jalankan & Inisialisasi Database

```bash
# Build image aplikasi (multi-stage: Vite + Composer + PHP 8.4 FPM/Nginx non-root)
docker compose build

# Jalankan layanan app + PostgreSQL di background
docker compose up -d

# Jalankan migrasi & seeder awal (sekali saat database baru dibuat)
docker compose exec app php artisan migrate --force --seed
```

### 4. Memeriksa Container Berjalan dengan Benar

```bash
# Pastikan status container `healthy`
docker compose ps

# Cek endpoint health check bawaan Laravel (/up)
curl -f http://localhost:8080/up

# Pantau log aplikasi & database bila diperlukan
docker compose logs -f app
```
