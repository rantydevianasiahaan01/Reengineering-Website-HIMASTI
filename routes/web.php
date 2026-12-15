<?php

use App\Http\Controllers\Himasti\Admin\AcademicAchievementAdminController;
use App\Http\Controllers\Himasti\Admin\ActivityAdminController;
use App\Http\Controllers\Himasti\Admin\DashboardController;
use App\Http\Controllers\Himasti\Admin\EditorialAdminController;
use App\Http\Controllers\Himasti\Admin\FinanceStoreAdminController;
use App\Http\Controllers\Himasti\Admin\GovernanceAdminController;
use App\Http\Controllers\Himasti\Admin\MemberAdminController;
use App\Http\Controllers\Himasti\Admin\OrganizationAdminController;
use App\Http\Controllers\Himasti\Admin\SystemSettingAdminController;
use App\Http\Controllers\Himasti\AuthController;
use App\Http\Controllers\Himasti\FileDownloadController;
use App\Http\Controllers\Himasti\MemberPortalController;
use App\Http\Controllers\Himasti\Public\ActivityPublicController;
use App\Http\Controllers\Himasti\Public\EditorialPublicController;
use App\Http\Controllers\Himasti\Public\HomePublicController;
use App\Http\Controllers\Himasti\Public\OrganizationPublicController;
use App\Http\Controllers\Himasti\Public\ServicePublicController;
use Illuminate\Support\Facades\Route;

// =========================================================================
// AREA PUBLIK (React + Inertia.js)
// =========================================================================
Route::get('/', [HomePublicController::class, 'beranda'])->name('beranda');
Route::get('/tentang', [OrganizationPublicController::class, 'tentang'])->name('tentang');
Route::get('/anggota', [OrganizationPublicController::class, 'anggotaAlumni'])->name('anggota.public');
Route::get('/divisi', [OrganizationPublicController::class, 'divisiBph'])->name('divisi.index');
Route::get('/divisi/bph', [OrganizationPublicController::class, 'divisiBph'])->name('divisi.bph');
Route::get('/divisi/{divisi}', [OrganizationPublicController::class, 'divisiDetail'])->name('divisi.detail');
Route::get('/proker', [ActivityPublicController::class, 'proker'])->name('proker');
Route::get('/proker/{proker}', [ActivityPublicController::class, 'prokerDetail'])->name('proker.detail');

Route::get('/event', [ActivityPublicController::class, 'event'])->name('event');
Route::get('/event/cek-status', [ActivityPublicController::class, 'cekStatusEvent'])->name('event.cek_status');
Route::get('/event/{event}', [ActivityPublicController::class, 'eventDetail'])->name('event.detail');
Route::post('/event/{event}/daftar', [ActivityPublicController::class, 'daftarEvent'])->name('event.daftar');
Route::post('/pendaftaran-event/{pendaftaran}/bukti-bayar', [ActivityPublicController::class, 'unggahBuktiBayar'])->name('event.bukti_bayar');

Route::get('/berita', [EditorialPublicController::class, 'berita'])->name('berita');
Route::get('/berita/{berita}', [EditorialPublicController::class, 'beritaDetail'])->name('berita.detail');
Route::get('/galeri', [EditorialPublicController::class, 'galeri'])->name('galeri');
Route::get('/galeri/{album}', [EditorialPublicController::class, 'galeriDetail'])->name('galeri.detail');

Route::get('/store', [EditorialPublicController::class, 'store'])->name('store');
Route::get('/store/{produk}', [EditorialPublicController::class, 'produkDetail'])->name('store.detail');

Route::get('/prestasi', [EditorialPublicController::class, 'prestasi'])->name('prestasi');
Route::get('/prestasi/{prestasi}', [EditorialPublicController::class, 'prestasiDetail'])->name('prestasi.detail');
Route::get('/prestasi/{prestasi}/gambar', [FileDownloadController::class, 'gambarPrestasiPublik'])->name('prestasi.gambar');
Route::get('/pemira', [EditorialPublicController::class, 'pemira'])->name('pemira');
Route::get('/kalender', [ServicePublicController::class, 'kalender'])->name('kalender');
Route::get('/keuangan', [ServicePublicController::class, 'keuangan'])->name('keuangan.public');
Route::get('/oprec', [ServicePublicController::class, 'oprec'])->name('oprec.public');
Route::get('/aspirasi', [ServicePublicController::class, 'aspirasi'])->name('aspirasi.public');
Route::get('/akademik', [ServicePublicController::class, 'akademik'])->name('akademik.public');
Route::get('/bank-soal/{slug}', [ServicePublicController::class, 'bankSoalDetail'])->name('bank_soal.detail');
Route::get('/akademik/study-club/{slug}', [ServicePublicController::class, 'studyClubDetail'])->name('akademik.study_club');
Route::get('/akademik/beasiswa-magang', [ServicePublicController::class, 'beasiswaMagang'])->name('akademik.beasiswa');

Route::get('/kontak', [ServicePublicController::class, 'kontak'])->name('kontak');
Route::get('/kerja-sama', [ServicePublicController::class, 'kerjaSama'])->name('kerja_sama');
Route::get('/kerja-sama/{kategori}', [ServicePublicController::class, 'kolaborasiDetail'])
    ->whereIn('kategori', ['sponsorship', 'media-partner', 'studi-banding'])
    ->name('kerja_sama.detail');
Route::post('/kerja-sama', [ServicePublicController::class, 'kirimKerjaSama'])->name('kerja_sama.kirim');

// Layanan Media Publik Terpusat (gambar berita, poster, galeri, produk, banner, divisi, proker, logo, profil)
Route::get('/media/{path}', [FileDownloadController::class, 'publicMedia'])
    ->where('path', '.*')
    ->name('media.public');

// =========================================================================
// AUTENTIKASI & SYSTEM STATES
// =========================================================================
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login/anggota', [AuthController::class, 'loginAnggota'])->name('login.anggota');
Route::get('/login/sdi-totp', [AuthController::class, 'showSdiTotp'])->name('auth.sdi_totp');
Route::post('/login/sdi-totp', [AuthController::class, 'verifySdiTotp'])
    ->middleware('throttle:10,1')
    ->name('auth.sdi_totp.verify');
Route::post('/login/pengurus', [AuthController::class, 'loginPengurus'])->name('login.pengurus');
Route::get('/auth/openid/redirect', [AuthController::class, 'redirectOpenId'])->name('auth.openid.redirect');
Route::get('/auth/openid/callback', [AuthController::class, 'callbackOpenId'])->name('auth.openid.callback');
Route::get('/sso/callback', [AuthController::class, 'callbackOpenId'])->name('sso.callback');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

Route::get('/login-gagal', [AuthController::class, 'showLoginGagal'])->name('auth.login_gagal');
Route::get('/login-dikunci', [AuthController::class, 'showLoginDikunci'])->name('auth.login_dikunci');
Route::get('/session-expired', [AuthController::class, 'showSessionExpired'])->name('auth.session_expired');
Route::get('/akses-ditolak', [AuthController::class, 'showForbidden'])->name('auth.forbidden');

// =========================================================================
// UNDUH BERKAS PRIVAT TEROTENTIKASI
// =========================================================================
Route::get('/file/bank-soal/{bankSoal}', [FileDownloadController::class, 'bankSoal'])->name('file.bank_soal');
Route::get('/file/proker/{proker}/{jenis}', [FileDownloadController::class, 'proker'])
    ->whereIn('jenis', ['proposal', 'lpj'])->name('file.proker');
Route::get('/file/bukti-bayar/{pendaftaran}', [FileDownloadController::class, 'buktiBayar'])->name('file.bukti_bayar');
Route::get('/file/keuangan/{transaksi}', [FileDownloadController::class, 'buktiKeuangan'])->name('file.keuangan');
Route::get('/file/prestasi/{prestasi}', [FileDownloadController::class, 'buktiPrestasi'])->name('file.bukti_prestasi');

// =========================================================================
// PORTAL ANGGOTA (Hanya Anggota S1 Informatika berstatus Aktif)
// =========================================================================
Route::prefix('portal')->name('portal.')->middleware('anggota.auth')->group(function () {
    Route::get('/dashboard', [MemberPortalController::class, 'dashboard'])->name('dashboard');
    Route::get('/profil', [MemberPortalController::class, 'profil'])->name('profil');
    Route::post('/profil', [MemberPortalController::class, 'updateProfil'])->name('profil.update');

    Route::get('/event-saya', [MemberPortalController::class, 'eventSaya'])->name('event_saya');

    Route::get('/aspirasi', [MemberPortalController::class, 'aspirasi'])->name('aspirasi');
    Route::post('/aspirasi', [MemberPortalController::class, 'kirimAspirasi'])->name('aspirasi.kirim');

    Route::get('/oprec', [MemberPortalController::class, 'oprec'])->name('oprec');
    Route::post('/oprec', [MemberPortalController::class, 'daftarOprec'])->name('oprec.daftar');

    Route::get('/akademik', [MemberPortalController::class, 'akademik'])->name('akademik');
    Route::post('/akademik/bank-soal', [MemberPortalController::class, 'unggahBankSoal'])->name('akademik.bank_soal');
    Route::post('/akademik/tutor', [MemberPortalController::class, 'ajukanTutor'])->name('akademik.tutor');

    Route::get('/prestasi', [MemberPortalController::class, 'prestasi'])->name('prestasi');
    Route::post('/prestasi', [MemberPortalController::class, 'tambahPrestasi'])->name('prestasi.tambah');
});

// =========================================================================
// PANEL PENGURUS (RBAC Server-Side)
// =========================================================================
Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'dashboard'])
        ->middleware('pengurus.access:dashboard')->name('dashboard');

    Route::middleware('pengurus.access:profil_kepengurusan')->group(function () {
        Route::get('/profil-kepengurusan', [OrganizationAdminController::class, 'profilKepengurusan'])->name('profil_kepengurusan');
        Route::post('/profil-organisasi', [OrganizationAdminController::class, 'updateProfilOrganisasi'])->name('profil_organisasi.update');
        Route::post('/periode', [OrganizationAdminController::class, 'storePeriode'])->name('periode.store');
        Route::post('/periode/{periode}/aktifkan', [OrganizationAdminController::class, 'aktifkanPeriode'])->name('periode.aktifkan');
        Route::post('/divisi', [OrganizationAdminController::class, 'storeDivisi'])->name('divisi.store');
        Route::post('/divisi/{divisi}/foto', [OrganizationAdminController::class, 'updateDivisiFoto'])->name('divisi.foto');
        Route::delete('/divisi/{divisi}', [OrganizationAdminController::class, 'deleteDivisi'])->name('divisi.delete');
        Route::post('/pengurus', [OrganizationAdminController::class, 'storePengurus'])->name('pengurus.store');
        Route::post('/pengurus/{pengurus}/foto', [OrganizationAdminController::class, 'updatePengurusFoto'])->name('pengurus.foto');
        Route::delete('/pengurus/{pengurus}', [OrganizationAdminController::class, 'deletePengurus'])->name('pengurus.delete');
        Route::post('/banner', [OrganizationAdminController::class, 'storeBanner'])->name('banner.store');
        Route::post('/banner/{banner}/foto', [OrganizationAdminController::class, 'updateBannerFoto'])->name('banner.foto');
        Route::delete('/banner/{banner}', [OrganizationAdminController::class, 'deleteBanner'])->name('banner.delete');
    });

    // Data & Status Anggota (Aktif, Tidak Aktif, Alumni + Bulk Update + Sync SDI)
    Route::middleware('pengurus.access:anggota')->group(function () {
        Route::get('/anggota', [MemberAdminController::class, 'anggota'])->name('anggota');
        Route::get('/anggota/connect-sdi', [MemberAdminController::class, 'connectSdiAnggota'])->name('anggota.connect_sdi');
        Route::post('/anggota/sync-sdi', [MemberAdminController::class, 'syncAnggotaSdi'])->name('anggota.sync_sdi');
        Route::post('/anggota', [MemberAdminController::class, 'storeAnggota'])->name('anggota.store');
        Route::post('/anggota/bulk-status', [MemberAdminController::class, 'bulkStatusAnggota'])->name('anggota.bulk_status');
        Route::post('/anggota/{anggota}', [MemberAdminController::class, 'updateAnggota'])->name('anggota.update');
    });

    Route::middleware('pengurus.access:proker')->group(function () {
        Route::get('/proker', [ActivityAdminController::class, 'proker'])->name('proker');
        Route::post('/proker', [ActivityAdminController::class, 'storeProker'])->name('proker.store');
        Route::post('/proker/{proker}/foto', [ActivityAdminController::class, 'updateProkerFoto'])->name('proker.foto');
        Route::post('/proker/{proker}/status', [ActivityAdminController::class, 'updateProkerStatus'])->name('proker.status');
        Route::post('/proker/{proker}/dokumen', [ActivityAdminController::class, 'uploadProkerDokumen'])->name('proker.dokumen');
        Route::post('/proker/{proker}/tinjau', [ActivityAdminController::class, 'tinjauProker'])->name('proker.tinjau');
        Route::delete('/proker/{proker}', [ActivityAdminController::class, 'deleteProker'])->name('proker.delete');
    });

    Route::middleware('pengurus.access:event')->group(function () {
        Route::get('/event', [ActivityAdminController::class, 'event'])->name('event');
        Route::post('/event', [ActivityAdminController::class, 'storeEvent'])->name('event.store');
        Route::post('/event/{event}/poster', [ActivityAdminController::class, 'updateEventPoster'])->name('event.poster');
        Route::post('/event/{event}/toggle', [ActivityAdminController::class, 'toggleEventPendaftaran'])->name('event.toggle');
        Route::post('/pendaftaran/{pendaftaran}/batal', [ActivityAdminController::class, 'batalkanPendaftaran'])->name('event.pendaftar.batal');
        Route::get('/event/{event}/export-excel', [ActivityAdminController::class, 'exportPendaftarExcel'])->name('event.export');
    });

    Route::middleware('pengurus.access:verifikasi_bayar')->group(function () {
        Route::get('/verifikasi-bayar', [ActivityAdminController::class, 'verifikasiBayar'])->name('verifikasi_bayar');
        Route::post('/verifikasi-bayar/{pendaftaran}', [ActivityAdminController::class, 'aksiVerifikasiBayar'])->name('verifikasi_bayar.aksi');
    });

    Route::middleware('pengurus.access:berita_galeri')->group(function () {
        Route::get('/berita-galeri', [EditorialAdminController::class, 'beritaGaleri'])->name('berita_galeri');
        Route::post('/berita', [EditorialAdminController::class, 'storeBerita'])->name('berita.store');
        Route::post('/berita/{berita}/foto', [EditorialAdminController::class, 'updateBeritaFoto'])->name('berita.foto');
        Route::delete('/berita/{berita}', [EditorialAdminController::class, 'deleteBerita'])->name('berita.delete');
        Route::post('/album', [EditorialAdminController::class, 'storeAlbum'])->name('album.store');
        Route::post('/album/{album}/foto', [EditorialAdminController::class, 'uploadFotoAlbum'])->name('album.foto');
        Route::delete('/foto-galeri/{foto}', [EditorialAdminController::class, 'deleteFotoGaleri'])->name('album.foto.delete');
    });

    Route::middleware('pengurus.access:oprec')->group(function () {
        Route::get('/oprec', [EditorialAdminController::class, 'oprec'])->name('oprec');
        Route::post('/oprec/periode', [EditorialAdminController::class, 'storePeriodeOprec'])->name('oprec.periode.store');
        Route::post('/oprec/pendaftar/{pendaftar}', [EditorialAdminController::class, 'updateStatusOprec'])->name('oprec.pendaftar.update');
    });

    Route::middleware('pengurus.access:merchandise')->group(function () {
        Route::get('/merchandise', [FinanceStoreAdminController::class, 'merchandise'])->name('merchandise');
        Route::post('/merchandise/produk', [FinanceStoreAdminController::class, 'storeProduk'])->name('merchandise.store');
        Route::post('/merchandise/produk/{produk}/foto', [FinanceStoreAdminController::class, 'updateProdukFoto'])->name('merchandise.foto');
        Route::post('/merchandise/produk/{produk}/toggle', [FinanceStoreAdminController::class, 'toggleProdukStatus'])->name('merchandise.toggle');
        Route::delete('/merchandise/produk/{produk}', [FinanceStoreAdminController::class, 'deleteProduk'])->name('merchandise.delete');
        Route::post('/merchandise/whatsapp', [FinanceStoreAdminController::class, 'updateWaStore'])->name('merchandise.whatsapp');
    });

    Route::middleware('pengurus.access:akademik')->group(function () {
        Route::get('/akademik', [AcademicAchievementAdminController::class, 'akademik'])->name('akademik');
        Route::get('/akademik/bank-soal/export', [AcademicAchievementAdminController::class, 'exportBankSoalCsv'])->name('akademik.bank_soal.export');
        Route::post('/akademik/bank-soal', [AcademicAchievementAdminController::class, 'storeBankSoalAdmin'])->name('akademik.bank_soal.store');
        Route::post('/akademik/bank-soal/{bankSoal}/moderasi', [AcademicAchievementAdminController::class, 'moderasiBankSoal'])->name('akademik.bank_soal.moderasi');
        Route::post('/akademik/bank-soal/{bankSoal}', [AcademicAchievementAdminController::class, 'updateBankSoalAdmin'])->name('akademik.bank_soal.update');
        Route::delete('/akademik/bank-soal/{bankSoal}', [AcademicAchievementAdminController::class, 'deleteBankSoalAdmin'])->name('akademik.bank_soal.delete');
        Route::post('/akademik/tutor/{permintaan}/proses', [AcademicAchievementAdminController::class, 'prosesTutor'])->name('akademik.tutor.proses');
        Route::post('/akademik/tutor/{permintaan}/pengumuman', [AcademicAchievementAdminController::class, 'buatPengumumanTutor'])->name('akademik.tutor.pengumuman');
        Route::post('/akademik/kalender', [AcademicAchievementAdminController::class, 'storeAgendaKalender'])->name('akademik.kalender.store');
        Route::delete('/akademik/kalender/{agenda}', [AcademicAchievementAdminController::class, 'deleteAgendaKalender'])->name('akademik.kalender.delete');
    });

    Route::middleware('pengurus.access:hasil_rapat')->group(function () {
        Route::get('/hasil-rapat', [GovernanceAdminController::class, 'hasilRapat'])->name('hasil_rapat');
        Route::post('/hasil-rapat', [GovernanceAdminController::class, 'storeHasilRapat'])->name('hasil_rapat.store');
        Route::post('/hasil-rapat/{rapat}', [GovernanceAdminController::class, 'updateHasilRapat'])->name('hasil_rapat.update');
    });

    Route::middleware('pengurus.access:prestasi')->group(function () {
        Route::get('/prestasi', [AcademicAchievementAdminController::class, 'prestasi'])->name('prestasi');
        Route::post('/prestasi/{prestasi}/verifikasi', [AcademicAchievementAdminController::class, 'verifikasiPrestasi'])->name('prestasi.verifikasi');
        Route::post('/prestasi/{prestasi}/detail', [AcademicAchievementAdminController::class, 'updatePrestasiDetail'])->name('prestasi.detail');
    });

    Route::middleware('pengurus.access:kerja_sama')->group(function () {
        Route::get('/kerja-sama', [SystemSettingAdminController::class, 'kerjaSama'])->name('kerja_sama');
        Route::post('/kerja-sama/mitra', [SystemSettingAdminController::class, 'storeMitraPartner'])->name('kerja_sama.mitra.store');
        Route::post('/kerja-sama/mitra/{mitra}/logo', [SystemSettingAdminController::class, 'updateMitraPartnerLogo'])->name('kerja_sama.mitra.logo');
        Route::post('/kerja-sama/mitra/{mitra}/toggle', [SystemSettingAdminController::class, 'toggleMitraPartner'])->name('kerja_sama.mitra.toggle');
        Route::delete('/kerja-sama/mitra/{mitra}', [SystemSettingAdminController::class, 'deleteMitraPartner'])->name('kerja_sama.mitra.delete');
        Route::post('/kerja-sama/{kerjaSama}', [SystemSettingAdminController::class, 'updateKerjaSama'])->name('kerja_sama.update');
    });

    // Keuangan + Uang Kas per Kelas + Master Kelas (KHUSUS Bendahara & Super Admin)
    Route::middleware('pengurus.access:keuangan')->group(function () {
        Route::get('/keuangan', [FinanceStoreAdminController::class, 'keuangan'])->name('keuangan');
        Route::post('/keuangan/transaksi', [FinanceStoreAdminController::class, 'storeTransaksi'])->name('keuangan.store');
        Route::delete('/keuangan/transaksi/{transaksi}', [FinanceStoreAdminController::class, 'deleteTransaksi'])->name('keuangan.delete');
        Route::get('/keuangan/export-excel', [FinanceStoreAdminController::class, 'exportKeuanganExcel'])->name('keuangan.export');
        Route::get('/keuangan/cetak', [FinanceStoreAdminController::class, 'cetakLaporanKeuangan'])->name('keuangan.cetak');

        Route::post('/keuangan/kelas', [FinanceStoreAdminController::class, 'storeKelas'])->name('keuangan.kelas.store');
        Route::post('/keuangan/kelas/{kelas}/toggle', [FinanceStoreAdminController::class, 'toggleKelas'])->name('keuangan.kelas.toggle');
        Route::post('/keuangan/periode-kas', [FinanceStoreAdminController::class, 'storePeriodeKas'])->name('keuangan.periode.store');
        Route::post('/keuangan/kas/bulk-bayar', [FinanceStoreAdminController::class, 'bayarKasKelasBulk'])->name('keuangan.kas.bulk');
        Route::post('/keuangan/kas/{pembayaran}/bayar', [FinanceStoreAdminController::class, 'bayarKasKelas'])->name('keuangan.kas.bayar');
        Route::post('/keuangan/kas/{pembayaran}/batal', [FinanceStoreAdminController::class, 'batalkanKasKelas'])->name('keuangan.kas.batal');
        Route::get('/keuangan/kas/export-excel', [FinanceStoreAdminController::class, 'exportKasKelasExcel'])->name('keuangan.kas.export');
    });

    Route::middleware('pengurus.access:pemira')->group(function () {
        Route::get('/pemira', [GovernanceAdminController::class, 'pemira'])->name('pemira');
        Route::post('/pemira', [GovernanceAdminController::class, 'storePemira'])->name('pemira.store');
        Route::post('/pemira/{pemira}/kandidat', [GovernanceAdminController::class, 'storeKandidat'])->name('pemira.kandidat.store');
        Route::post('/pemira/kandidat/{kandidat}/suara', [GovernanceAdminController::class, 'updateSuaraKandidat'])->name('pemira.kandidat.suara');
        Route::post('/pemira/{pemira}/umumkan', [GovernanceAdminController::class, 'umumkanHasilPemira'])->name('pemira.umumkan');
    });

    Route::middleware('pengurus.access:aspirasi')->group(function () {
        Route::get('/aspirasi', [GovernanceAdminController::class, 'aspirasi'])->name('aspirasi');
        Route::post('/aspirasi/{aspirasi}/tanggapi', [GovernanceAdminController::class, 'tanggapiAspirasi'])->name('aspirasi.tanggapi');
    });

    Route::middleware('pengurus.access:akun_pengurus')->group(function () {
        Route::get('/akun-pengurus', [SystemSettingAdminController::class, 'akunPengurus'])->name('akun_pengurus');
        Route::post('/akun-pengurus', [SystemSettingAdminController::class, 'storeAkunPengurus'])->name('akun_pengurus.store');
        Route::post('/akun-pengurus/{target}/toggle', [SystemSettingAdminController::class, 'toggleAkunStatus'])->name('akun_pengurus.toggle');
    });

    Route::middleware('pengurus.access:pengaturan_situs')->group(function () {
        Route::get('/pengaturan-situs', [SystemSettingAdminController::class, 'pengaturanSitus'])->name('pengaturan_situs');
        Route::post('/pengaturan-situs', [SystemSettingAdminController::class, 'updatePengaturanSitus'])->name('pengaturan_situs.update');
    });

    Route::middleware('pengurus.access:pengaturan_kontak')->group(function () {
        Route::get('/pengaturan-kontak', [SystemSettingAdminController::class, 'pengaturanKontak'])->name('pengaturan_kontak');
        Route::post('/pengaturan-kontak', [SystemSettingAdminController::class, 'updatePengaturanKontak'])->name('pengaturan_kontak.update');
    });

    Route::get('/log-aktivitas', [SystemSettingAdminController::class, 'logAktivitas'])
        ->middleware('pengurus.access:log_aktivitas')->name('log_aktivitas');
});

// Alias URL prototipe (.html)
Route::redirect('/index.html', '/');
Route::redirect('/tentang.html', '/tentang');
Route::redirect('/proker.html', '/proker');
Route::redirect('/event.html', '/event');
Route::redirect('/berita.html', '/berita');
Route::redirect('/galeri.html', '/galeri');
Route::redirect('/store.html', '/store');
Route::redirect('/prestasi.html', '/prestasi');
Route::redirect('/pemira.html', '/pemira');
Route::redirect('/kalender.html', '/kalender');
Route::redirect('/keuangan.html', '/keuangan');
Route::redirect('/kerja-sama.html', '/kerja-sama');
Route::redirect('/login.html', '/login');
Route::redirect('/portal-anggota.html', '/portal/dashboard');
Route::redirect('/admin-dashboard.html', '/admin/dashboard');
