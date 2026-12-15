# Peta Struktur Proyek — Website HIMASTI IT Del

Dokumen ini merangkum struktur folder, pembagian tanggung jawab modul, alur request/data, mekanisme autentikasi, dan matriks hak akses (RBAC) pada **Website Resmi HIMASTI IT Del**.

---

## 1. Ringkasan Teknologi

| Lapisan | Teknologi |
| :--- | :--- |
| **Backend** | PHP `^8.2` (teruji PHP 8.4), Laravel `^12.0`, Inertia.js Laravel `^2.0`, PhpSpreadsheet `^5.2` |
| **Frontend** | React `^19.2`, `@inertiajs/react` `^2.2`, Vite `^7.2`, Tailwind CSS `^4.1` + CSS Modular (`resources/css/himasti/`) |
| **Database** | PostgreSQL (`db_himasti`) untuk lokal/produksi; SQLite `:memory:` untuk PHPUnit (`phpunit.xml`) |
| **Integrasi Eksternal** | SDI OpenID Connect (`Authorization Code + PKCE S256`) & Service Users API IT Del (`read-only`) |

---

## 2. Pohon Folder Utama & Fungsinya

```text
himasti-reengineered/
├── app/
│   ├── Console/Commands/
│   │   └── SyncAnggotaSdiCommand.php      # Artisan command sinkronisasi data anggota dari SDI
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Api/ApiController.php      # Endpoint API rate-limited (/api/fetch-users)
│   │   │   └── Himasti/
│   │   │       ├── AuthController.php             # Login/Logout Pengurus & OIDC PKCE Anggota
│   │   │       ├── FileDownloadController.php     # Unduh berkas privat & endpoint /media/{path}
│   │   │       ├── MemberPortalController.php     # Seluruh fitur Portal Anggota (/portal/*)
│   │   │       ├── Public/                        # Controller area publik (pecahan tematik)
│   │   │       │   ├── Concerns/FormatsPublicContent.php
│   │   │       │   ├── HomePublicController.php
│   │   │       │   ├── OrganizationPublicController.php
│   │   │       │   ├── ActivityPublicController.php
│   │   │       │   ├── EditorialPublicController.php
│   │   │       │   └── ServicePublicController.php
│   │   │       └── Admin/                         # Controller Panel Pengurus (/admin/*)
│   │   │           ├── Concerns/HandlesAdminContext.php
│   │   │           ├── DashboardController.php
│   │   │           ├── OrganizationAdminController.php
│   │   │           ├── MemberAdminController.php
│   │   │           ├── ActivityAdminController.php
│   │   │           ├── EditorialAdminController.php
│   │   │           ├── FinanceStoreAdminController.php
│   │   │           ├── AcademicAchievementAdminController.php
│   │   │           ├── GovernanceAdminController.php
│   │   │           └── SystemSettingAdminController.php
│   │   └── Middleware/
│   │       ├── EnsureAnggotaAuthenticated.php     # Alias `anggota.auth`: validasi sesi Anggota Aktif
│   │       ├── EnsurePengurusAccess.php           # Alias `pengurus.access:<modul>`: RBAC Mode Edit/Lihat
│   │       └── HandleInertiaRequests.php          # Share global props (site, contactSettings, auth, flash)
│   ├── Models/
│   │   ├── Concerns/HasPublicImage.php            # Resolver URL media publik (/media/...) & storage
│   │   └── *.php                                  # 33+ Eloquent Model domain HIMASTI + User
│   ├── Providers/AppServiceProvider.php           # HTTPS enforcement, rate limiter, Blade view composer
│   └── Services/
│       ├── ImageUploadService.php                 # Validasi, simpan, ganti gambar lokal & flush cache
│       └── Sdi/
│           ├── OidcService.php                    # Discovery, PKCE S256, token exchange, verifikasi JWKS
│           ├── ServiceUsersClient.php             # Client read-only Service Users API IT Del
│           ├── AnggotaSyncService.php             # Pemetaan & sinkronisasi anggota Aktif/Alumni
│           └── ServiceUsersException.php
├── bootstrap/app.php                              # Registrasi routing, alias middleware, exception API JSON
├── config/
│   ├── services.php                               # Konfigurasi `oidc` dan `users_service`
│   └── sdi.php                                    # Pengaturan kompatibilitas SSO & force HTTPS
├── database/
│   ├── migrations/                                # Skema tabel Laravel + HIMASTI (SRS ERD)
│   └── seeders/                                   # DatabaseSeeder, KabinetLengkapSeeder, KasKelasSeeder, dll.
├── resources/
│   ├── css/
│   │   ├── app.css                                # Entry CSS yang mengimpor modul berurutan
│   │   └── himasti/                               # 7 modul CSS (tokens, layout, public, media, admin)
│   ├── js/
│   │   ├── app.jsx                                # Entry Inertia React (`./pages/himasti/**/*.jsx`)
│   │   ├── himasti/
│   │   │   ├── components/                        # Feedback.jsx, LayoutUI.jsx, Media.jsx, SharedUI.jsx, ImageUploadField.jsx
│   │   │   ├── layouts/                           # PublicLayout.jsx, MemberLayout.jsx, AdminLayout.jsx
│   │   │   └── lib/format.js                      # Formatter rupiah & badge status
│   │   └── pages/himasti/
│   │       ├── Public/                            # 28 halaman publik (Beranda, Tentang, Event, Store, dll.)
│   │       ├── Auth/                              # Login.jsx, Forbidden.jsx
│   │       ├── Member/                            # 7 halaman Portal Anggota
│   │       └── Admin/                             # 20 halaman modul Panel Pengurus
│   └── views/
│       ├── app.blade.php                          # Root shell HTML untuk Inertia.js
│       └── himasti/admin/keuangan-cetak.blade.php # Halaman cetak laporan keuangan resmi
├── routes/
│   ├── web.php                                    # Seluruh rute Publik, Auth, Media, Portal, dan Admin
│   └── api.php                                    # Endpoint API eksternal
└── tests/Feature/
    ├── HimastiSrsTest.php                         # Uji regresi SRS, RBAC, upload, keuangan, bank soal
    └── SdiIntegrationTest.php                     # Uji alur OIDC PKCE, JWKS, dan ServiceUsersClient
```

---

## 3. Alur Request & Data (End-to-End)

```text
Browser / Pengguna
   │
   ▼
[1] routes/web.php
   │  Memetakan URL ke Controller domain (Public / Auth / Portal / Admin / FileDownload)
   ▼
[2] Middleware Layer
   │  ├── HandleInertiaRequests  → Membagikan prop global (`site`, `contactSettings`, `auth`, `flash`)
   │  ├── anggota.auth           → Memastikan session `anggota_id` milik Anggota berstatus `Aktif`
   │  └── pengurus.access:<mod>  → Memeriksa peran aktif (`bolehAkses` untuk GET, `bolehKelola` untuk POST/PUT/DELETE)
   ▼
[3] Controller & Service Layer
   │  ├── Validasi input & pemeriksaan scope divisi (`HandlesAdminContext`)
   │  ├── ImageUploadService / PhpSpreadsheet / Sdi\{OidcService, ServiceUsersClient, AnggotaSyncService}
   │  └── Eloquent Models (`app/Models/*.php`) ↔ PostgreSQL (`db_himasti`)
   ▼
[4] Response Inertia / Download
   └── Inertia::render('himasti/...') → React 19 (`resources/js/pages/himasti/...`) di dalam layout terkait
       (khusus `/admin/keuangan/cetak` merender Blade `himasti.admin.keuangan-cetak`, dan `/media/{path}` men-stream berkas dari `storage/app`)
```

---

## 4. Alur Autentikasi

1. **Anggota Aktif (`/auth/openid/redirect` -> `/sso/callback`)**:
   - Server membuat `state`, `nonce`, dan `code_verifier` (`PKCE S256`) lalu menyimpan ke session sebelum redirect ke IdP SDI (`https://sdi.del.ac.id/api/openId`).
   - Saat callback, server menukar `code` -> token, memverifikasi signature JWT `id_token` via JWKS IdP, mengambil profil `/userinfo` (dan `/users/me`), memvalidasi mahasiswa S1 Informatika (`11S*` / `ifs*`), melakukan *JIT provisioning* ke tabel `anggota` (`Aktif`), menolak akun `Tidak Aktif` / `Alumni`, lalu menetapkan session `anggota_id`.
   - Jalur ini hanya aktif jika `OIDC_ENABLED=true` dan client OIDC HIMASTI sudah terdaftar di SDI.
2. **Anggota via kredensial SDI (`POST /login/anggota`)** — dipakai saat `OIDC_ENABLED=false`:
   - Server memanggil `POST /auth/login` Service Users API dengan username SDI (NIM Informatika `11Sxxxxx` dipetakan ke username `ifsxxxxx`, email dipetakan ke bagian sebelum `@`) + kata sandi SDI, lalu mengambil profil dari `GET /users/me`.
   - Jika akun memerlukan 2FA, pengguna diarahkan ke `/login/sdi-totp` untuk penyiapan (`/auth/totp/setup`) dan verifikasi (`/auth/totp/verify`) kode 6 digit.
   - Hanya mahasiswa S1 Informatika berstatus `Aktif` yang diprovisikan/diperbarui ke tabel `anggota`. Mode demo lokal (`himasti123`/`sdi123`/`del123`) hanya aktif saat `APP_ENV=local/testing`.
3. **Pengurus (`/login/pengurus`)**:
   - Autentikasi lokal terhadap tabel `akun_pengurus` menggunakan `username` + `Hash::check` (`password_hash`), dilengkapi pembatasan percobaan gagal (`gagal_login` & `dikunci_sampai`).

---

## 5. Matriks Hak Akses Panel Pengurus (`AkunPengurus::bolehKelola`)

Semua **6 peran pengurus aktif** dapat membuka modul Panel Admin (`bolehAkses`), namun hak **Mode Edit** (`POST/PUT/DELETE`) dibatasi per modul (`Mode Lihat` hanya dapat `GET` dan mengembalikan `403` pada mutasi):

| Modul (`pengurus.access:<modul>`) | Super Admin | BPH | Ketua Divisi | Bendahara | MPH | Panitia Pemira |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: |
| `dashboard`, `log_aktivitas` | Lihat | Lihat | Lihat | Lihat | Lihat | Lihat |
| `profil_kepengurusan`, `anggota`, `oprec`, `merchandise`, `prestasi`, `kerja_sama`, `akun_pengurus`, `pengaturan_situs`, `pengaturan_kontak` | **Edit** | **Edit** | Lihat | **Edit** | Lihat | Lihat |
| `proker`, `event`, `berita_galeri` | **Edit** | **Edit** | **Edit** (divisi sendiri) | **Edit** | Lihat | Lihat |
| `akademik` | **Edit** | **Edit** | **Edit** (khusus Divisi Pendidikan) | **Edit** | Lihat | Lihat |
| `keuangan`, `verifikasi_bayar` | **Edit** | Lihat | Lihat | **Edit** | Lihat | Lihat |
| `hasil_rapat` | **Edit** | **Edit** | Lihat | Lihat | Lihat | Lihat |
| `aspirasi` | **Edit** | Lihat | Lihat | Lihat | **Edit** | Lihat |
| `pemira` | **Edit** | Lihat | Lihat | Lihat | Lihat | **Edit** |
