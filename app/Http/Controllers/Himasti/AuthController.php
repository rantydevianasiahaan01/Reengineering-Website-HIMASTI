<?php

namespace App\Http\Controllers\Himasti;

use App\Http\Controllers\Controller;
use App\Models\AkunPengurus;
use App\Models\Anggota;
use App\Services\Sdi\AnggotaSyncService;
use App\Services\Sdi\OidcService;
use App\Services\Sdi\ServiceUsersClient;
use App\Services\Sdi\ServiceUsersException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class AuthController extends Controller
{
    public function __construct(
        private OidcService $oidcService,
        private ServiceUsersClient $usersClient,
        private AnggotaSyncService $anggotaSyncService,
    ) {}

    private const SDI_DIRECTORY = [
        '11S24031' => ['nama' => 'Erwin Juliandi Manurung', 'angkatan' => 2024, 'program_studi' => 'Informatika', 'email' => 'ifs24031@students.del.ac.id'],
        '11S24012' => ['nama' => 'Johan Christian Simanjuntak', 'angkatan' => 2024, 'program_studi' => 'Informatika', 'email' => 'ifs24012@students.del.ac.id'],
        '11S24019' => ['nama' => 'Yohana Grace Sihombing', 'angkatan' => 2024, 'program_studi' => 'Informatika', 'email' => 'ifs24019@students.del.ac.id'],
        '11S23005' => ['nama' => 'Dian Pratiwi Hutagalung', 'angkatan' => 2023, 'program_studi' => 'Informatika', 'email' => 'ifs23005@students.del.ac.id'],
        '11S23018' => ['nama' => 'Leona Natalia Tambunan', 'angkatan' => 2023, 'program_studi' => 'Informatika', 'email' => 'ifs23018@students.del.ac.id'],
        '11S22011' => ['nama' => 'David Parulian Napitupulu', 'angkatan' => 2022, 'program_studi' => 'Informatika', 'email' => 'ifs22011@students.del.ac.id'],
        '12S24001' => ['nama' => 'Togar Simbolon', 'angkatan' => 2024, 'program_studi' => 'Sistem Informasi', 'email' => 'iss24001@students.del.ac.id'],
        '14S24002' => ['nama' => 'Maruli Nababan', 'angkatan' => 2024, 'program_studi' => 'Teknik Elektro', 'email' => 'els24002@students.del.ac.id'],
    ];

    private const DEMO_PASSWORDS = ['himasti123', 'sdi123', 'del123'];

    public function showLogin(Request $request)
    {
        $tab = $request->query('tab', 'anggota');
        $redirectTo = $this->sanitizeInternalRedirect($request->query('redirect'));
        if ($redirectTo !== null) {
            $request->session()->put('anggota_login_redirect', $redirectTo);
            // Jika anggota aktif sudah login, langsung lewati layar login dan arahkan ke tujuan
            if ($tab !== 'pengurus' && $request->session()->get('anggota_id')) {
                $anggota = Anggota::find($request->session()->get('anggota_id'));
                if ($anggota && $anggota->adalahAktif()) {
                    $request->session()->forget('anggota_login_redirect');
                    return redirect($redirectTo);
                }
            }
        } else {
            $redirectTo = $this->sanitizeInternalRedirect($request->session()->get('anggota_login_redirect'));
        }

        return Inertia::render('himasti/Auth/Login', [
            'activeTab' => in_array($tab, ['anggota', 'pengurus'], true) ? $tab : 'anggota',
            'state' => 'normal',
            'sisaPercobaan' => null,
            'sisaMenit' => null,
            'oldUsername' => '',
            'errorMsg' => null,
            'oidcEnabled' => $this->oidcService->isEnabled(),
            'redirectTo' => $redirectTo,
        ]);
    }

    public function redirectOpenId(Request $request)
    {
        if (! $this->oidcService->isConfigured()) {
            return redirect()->route('login', ['tab' => 'anggota'])
                ->with('error', 'Autentikasi OpenID Connect SDI IT Del belum aktif atau belum dikonfigurasi pada server.');
        }

        try {
            $redirectAfter = $this->sanitizeInternalRedirect($request->query('redirect'))
                ?? $this->sanitizeInternalRedirect($request->session()->get('anggota_login_redirect'));

            $redirectUri = trim((string) config('services.oidc.redirect_uri', '')) ?: route('sso.callback');
            $authPayload = $this->oidcService->createAuthSessionPayload($redirectUri);
            $authorizeUrl = $this->oidcService->buildAuthorizationUrl($authPayload);

            $request->session()->put('oidc_auth', [
                'state' => $authPayload['state'],
                'nonce' => $authPayload['nonce'],
                'code_verifier' => $authPayload['code_verifier'],
                'redirect_uri' => $authPayload['redirect_uri'],
                'redirect_after_login' => $redirectAfter,
                'created_at' => time(),
            ]);
            // Pastikan sesi PKCE/state tersimpan sebelum 302 redirect ke IdP
            $request->session()->save();

            return redirect()->away($authorizeUrl);
        } catch (\Throwable $e) {
            Log::warning('OIDC redirect failed', ['reason' => $e->getMessage()]);
            return redirect()->route('login', ['tab' => 'anggota'])
                ->with('error', 'Tidak dapat memulai login SDI IT Del: ' . $e->getMessage());
        }
    }

    public function callbackOpenId(Request $request)
    {
        // Ambil & langsung hapus state/nonce/code_verifier dari session (sekali pakai)
        $oidcSession = $request->session()->pull('oidc_auth');
        $request->session()->save();

        $intent = is_array($oidcSession) ? (string) ($oidcSession['intent'] ?? 'login') : 'login';
        $errorRedirectRoute = $intent === 'admin_sync' ? 'admin.anggota' : 'login';
        $errorRedirectParams = $intent === 'admin_sync' ? [] : ['tab' => 'anggota'];

        $error = trim((string) $request->query('error', ''));
        if ($error !== '') {
            $desc = trim((string) $request->query('error_description', ''));
            return redirect()->route($errorRedirectRoute, $errorRedirectParams)
                ->with('error', 'Login SDI IT Del dibatalkan atau gagal: ' . ($desc !== '' ? $desc : $error));
        }

        $queryState = (string) $request->query('state', '');
        $code = trim((string) $request->query('code', ''));

        if (
            ! is_array($oidcSession)
            || empty($oidcSession['state'])
            || empty($oidcSession['nonce'])
            || empty($oidcSession['code_verifier'])
            || empty($oidcSession['redirect_uri'])
            || $queryState === ''
            || ! hash_equals((string) $oidcSession['state'], $queryState)
            || (time() - (int) ($oidcSession['created_at'] ?? 0)) > 900
        ) {
            return redirect()->route($errorRedirectRoute, $errorRedirectParams)
                ->with('error', 'Sesi autentikasi SDI tidak valid atau sudah kedaluwarsa. Silakan ulangi proses masuk.');
        }

        if ($code === '') {
            return redirect()->route($errorRedirectRoute, $errorRedirectParams)
                ->with('error', 'Kode otorisasi OIDC tidak ditemukan pada respons callback SDI.');
        }

        try {
            $tokens = $this->oidcService->exchangeCodeForToken(
                $code,
                (string) $oidcSession['code_verifier'],
                (string) $oidcSession['redirect_uri']
            );

            $idClaims = $this->oidcService->validateIdToken(
                (string) $tokens['id_token'],
                (string) $oidcSession['nonce']
            );

            $accessToken = trim((string) ($tokens['access_token'] ?? ''));

            if ($intent === 'admin_sync') {
                return $this->handleAdminSyncCallback($request, $oidcSession, $accessToken);
            }

            $userInfo = $accessToken !== '' ? $this->oidcService->fetchUserInfo($accessToken) : [];

            $serviceUser = [];
            if ($accessToken !== '') {
                try {
                    $serviceUser = $this->usersClient->me($accessToken);
                } catch (\Throwable $e) {
                    Log::info('Service Users /users/me unavailable during OIDC callback, falling back', [
                        'reason' => $e->getMessage(),
                    ]);
                }
            }

            if ($serviceUser === [] && $this->usersClient->hasServiceToken()) {
                $lookupIdentifier = (string) ($userInfo['nim']
                    ?? $idClaims['nim']
                    ?? $userInfo['preferred_username']
                    ?? $idClaims['preferred_username']
                    ?? $idClaims['sub']
                    ?? '');
                if (trim($lookupIdentifier) !== '') {
                    try {
                        $serviceUser = $this->usersClient->scanIdentifier($lookupIdentifier) ?? [];
                    } catch (\Throwable $e) {
                        Log::info('Service Users scanIdentifier fallback skipped', ['reason' => $e->getMessage()]);
                    }
                }
            }

            $email = mb_strtolower(trim((string) (
                $serviceUser['email']
                ?? $userInfo['email']
                ?? $idClaims['email']
                ?? ''
            )));

            $username = trim((string) (
                $serviceUser['username']
                ?? $userInfo['preferred_username']
                ?? $userInfo['username']
                ?? $idClaims['preferred_username']
                ?? $idClaims['username']
                ?? ($email !== '' ? explode('@', $email)[0] : '')
            ));

            $aliasRaw = $serviceUser['alias'] ?? $userInfo['alias'] ?? $idClaims['alias'] ?? null;
            $alias = $aliasRaw !== null ? trim((string) $aliasRaw) : null;

            $nim = strtoupper(trim((string) (
                $serviceUser['nim']
                ?? $userInfo['nim']
                ?? $idClaims['nim']
                ?? ''
            )));

            if ($nim === '' && $email !== '') {
                $byEmail = Anggota::whereRaw('LOWER(email) = ?', [$email])->first();
                if ($byEmail) {
                    $nim = strtoupper(trim((string) $byEmail->nim));
                }
            }

            if ($nim === '' && preg_match('/^(11[A-Z]\d{4,}|\d{2}[A-Z]\d{4,})$/i', $username)) {
                $nim = strtoupper($username);
            }

            [$eligible, $rejectReason] = $this->anggotaSyncService->checkInformatikaEligibility(
                $idClaims,
                $userInfo,
                $serviceUser,
                $nim,
                $username,
                $alias
            );

            if (! $eligible) {
                return redirect()->route('login', ['tab' => 'anggota'])
                    ->with('error', $rejectReason);
            }

            if ($nim === '') {
                return redirect()->route('login', ['tab' => 'anggota'])
                    ->with('error', 'Data NIM tidak ditemukan pada akun SDI Anda sehingga akses ke Portal Anggota tidak dapat diproses.');
            }

            $nama = trim((string) (
                $serviceUser['name']
                ?? $userInfo['name']
                ?? $idClaims['name']
                ?? $username
                ?: $nim
            ));

            if ($email === '') {
                $email = strtolower($username !== '' ? $username : $nim) . '@students.del.ac.id';
            }

            $angkatan = $this->anggotaSyncService->resolveAngkatan($idClaims, $userInfo, $serviceUser, $nim);
            $sdiPhoto = trim((string) (
                $serviceUser['photo']
                ?? $userInfo['picture']
                ?? $userInfo['photo']
                ?? $idClaims['picture']
                ?? ''
            ));

            $anggota = Anggota::where('nim', $nim)->first();
            if (! $anggota && $email !== '') {
                $anggota = Anggota::whereRaw('LOWER(email) = ?', [$email])->first();
            }

            if ($anggota) {
                if (! $anggota->adalahAktif()) {
                    return redirect()->route('login', ['tab' => 'anggota'])
                        ->with('error', 'Akses Portal Anggota hanya diperuntukkan bagi Anggota berstatus Aktif. Status keanggotaan Anda saat ini: ' . $anggota->status . '.');
                }

                $updates = [
                    'nim' => $nim,
                    'nama' => $nama,
                    'angkatan' => $angkatan,
                    'program_studi' => 'Informatika',
                    'email' => $email,
                    'terakhir_login' => Carbon::now(),
                ];

                if ($this->anggotaSyncService->shouldSyncExternalPhoto($anggota->foto, $sdiPhoto)) {
                    $updates['foto'] = $sdiPhoto;
                }

                $anggota->update($updates);
            } else {
                $createData = [
                    'nim' => $nim,
                    'nama' => $nama,
                    'angkatan' => $angkatan,
                    'program_studi' => 'Informatika',
                    'email' => $email,
                    'status' => Anggota::STATUS_AKTIF,
                    'terakhir_login' => Carbon::now(),
                ];

                if ($this->anggotaSyncService->shouldSyncExternalPhoto(null, $sdiPhoto)) {
                    $createData['foto'] = $sdiPhoto;
                }

                $anggota = Anggota::create($createData);
            }

            $request->session()->regenerate();
            $request->session()->forget('pengurus_id');
            $request->session()->put('anggota_id', $anggota->id);
            if ($accessToken !== '') {
                $request->session()->put('oidc_access_token', $accessToken);
            }

            $redirectTo = $this->sanitizeInternalRedirect($oidcSession['redirect_after_login'] ?? null)
                ?? $this->sanitizeInternalRedirect($request->session()->pull('anggota_login_redirect'));
            $request->session()->forget('anggota_login_redirect');

            $targetUrl = $redirectTo ?: route('portal.dashboard');
            return redirect()->to($targetUrl)
                ->with('success', 'Selamat datang, ' . $anggota->nama . ' (' . $anggota->nim . ').');
        } catch (\Throwable $e) {
            Log::warning('OIDC callback failed', ['reason' => $e->getMessage()]);
            return redirect()->route('login', ['tab' => 'anggota'])
                ->with('error', $e->getMessage() ?: 'Autentikasi OpenID Connect SDI IT Del gagal.');
        }
    }

    public function loginAnggota(Request $request)
    {
        if ($this->oidcService->isEnabled()) {
            return redirect()->route('login', ['tab' => 'anggota'])
                ->with('error', 'Autentikasi anggota menggunakan OpenID Connect SDI IT Del. Silakan gunakan tombol "Masuk dengan Akun SDI IT Del".');
        }

        $data = $request->validate([
            'sdi_identifier' => ['required', 'string', 'max:120'],
            'password' => ['required', 'string', 'max:120'],
        ], [
            'sdi_identifier.required' => 'NIM, username, atau email SDI wajib diisi.',
            'password.required' => 'Kata sandi SDI wajib diisi.',
        ]);

        $idRaw = trim($data['sdi_identifier']);
        $password = (string) $data['password'];

        // Mode demo lokal (tidak aktif di produksi): hanya untuk pengujian offline.
        if ($this->demoLoginAllowed() && in_array($password, self::DEMO_PASSWORDS, true)) {
            $demoRecord = $this->resolveDemoSdiRecord($idRaw);
            if ($demoRecord !== null) {
                return $this->loginDemoAnggota($request, $demoRecord);
            }
        }

        try {
            $login = $this->usersClient->loginWithIdentifier($idRaw, $password);
        } catch (ServiceUsersException $e) {
            $status = (int) $e->getCode();
            Log::info('Login kredensial SDI ditolak', [
                'identifier' => $idRaw,
                'status' => $status,
                'message' => $e->getMessage(),
            ]);

            if ($status === 429) {
                return $this->failedAnggotaLogin($request, $idRaw, 'Terlalu banyak percobaan login ke SDI IT Del. Silakan coba lagi beberapa saat lagi.');
            }

            if (($status >= 400 && $status < 500) || $e->apiStatus === 'fail') {
                return $this->failedAnggotaLogin($request, $idRaw, 'Akun SDI atau kata sandi tidak sesuai. Silakan periksa kembali data masuk Anda.');
            }

            return $this->failedAnggotaLogin($request, $idRaw, 'Layanan autentikasi SDI IT Del sedang tidak dapat diproses. Silakan coba beberapa saat lagi.');
        } catch (\Throwable $e) {
            Log::warning('Login kredensial SDI gagal', ['reason' => $e->getMessage()]);

            return $this->failedAnggotaLogin($request, $idRaw, 'Layanan autentikasi SDI IT Del sedang tidak dapat dihubungi. Silakan coba beberapa saat lagi.');
        }

        $token = trim((string) ($login['data']['token'] ?? $login['token'] ?? ''));
        if ($token === '') {
            return $this->failedAnggotaLogin($request, $idRaw, 'Respons autentikasi SDI tidak menyertakan token akses. Silakan coba lagi.');
        }

        $redirectTo = $this->sanitizeInternalRedirect($request->input('redirect'));

        // Simpan token sementara; token ini belum tentu bisa dipakai sebelum TOTP diverifikasi.
        $request->session()->put('sdi_pending_login', [
            'token' => $token,
            'identifier' => $idRaw,
            'redirect' => $redirectTo,
            'created_at' => time(),
        ]);
        $request->session()->save();

        $requiresTotp = (bool) ($login['require_totp'] ?? $login['data']['require_totp'] ?? false);
        if ($requiresTotp) {
            return redirect()->route('auth.sdi_totp');
        }

        try {
            $serviceUser = $this->usersClient->me($token);
        } catch (ServiceUsersException $e) {
            if (in_array($e->getCode(), [401, 403], true)) {
                return redirect()->route('auth.sdi_totp');
            }

            Log::warning('Profil SDI gagal diambil setelah login', [
                'identifier' => $idRaw,
                'status' => $e->getCode(),
            ]);

            return $this->failedAnggotaLogin($request, $idRaw, 'Login SDI berhasil, namun profil akun tidak dapat diambil. Silakan coba lagi.');
        }

        if ($serviceUser === []) {
            return redirect()->route('auth.sdi_totp');
        }

        return $this->completeSdiLogin($request, $serviceUser, $token, $redirectTo);
    }

    public function showSdiTotp(Request $request)
    {
        $pending = $this->pendingSdiLogin($request);
        if ($pending === null) {
            return redirect()->route('login', ['tab' => 'anggota'])
                ->with('error', 'Sesi login SDI tidak ditemukan atau sudah kedaluwarsa. Silakan masuk kembali.');
        }

        $qrCode = $pending['qr_code'] ?? null;
        if (! is_string($qrCode) || trim($qrCode) === '') {
            $qrCode = null;
            try {
                $setup = $this->usersClient->totpSetup((string) $pending['token']);
                $candidate = $setup['qrCode'] ?? $setup['qrcode'] ?? $setup['qr_code'] ?? null;
                if (is_string($candidate) && trim($candidate) !== '') {
                    $qrCode = trim($candidate);
                    $pending['qr_code'] = $qrCode;
                    $request->session()->put('sdi_pending_login', $pending);
                }
            } catch (ServiceUsersException $e) {
                // Akun yang sudah punya TOTP biasanya tidak mendapat QR baru; cukup minta kode.
                Log::info('Penyiapan TOTP tidak tersedia, lanjut verifikasi kode', ['reason' => $e->getMessage()]);
            } catch (\Throwable $e) {
                Log::warning('Penyiapan TOTP gagal', ['reason' => $e->getMessage()]);
            }
        }

        return Inertia::render('himasti/Auth/SdiTotp', [
            'identifier' => (string) ($pending['identifier'] ?? ''),
            'qrCode' => $qrCode,
        ]);
    }

    public function verifySdiTotp(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'regex:/^[0-9]{6}$/'],
        ], [
            'code.required' => 'Kode TOTP wajib diisi.',
            'code.regex' => 'Kode TOTP harus terdiri dari 6 digit.',
        ]);

        $pending = $this->pendingSdiLogin($request);
        if ($pending === null) {
            return redirect()->route('login', ['tab' => 'anggota'])
                ->with('error', 'Sesi login SDI tidak ditemukan atau sudah kedaluwarsa. Silakan masuk kembali.');
        }

        try {
            $this->usersClient->totpVerify((string) $pending['token'], $data['code']);
            $serviceUser = $this->usersClient->me((string) $pending['token']);
        } catch (ServiceUsersException $e) {
            if (in_array($e->getCode(), [400, 401, 403, 422], true)) {
                return redirect()->route('auth.sdi_totp')
                    ->with('error', 'Kode TOTP tidak valid atau sudah kedaluwarsa. Silakan coba lagi.');
            }

            Log::warning('Verifikasi TOTP SDI gagal', ['reason' => $e->getMessage()]);

            return redirect()->route('auth.sdi_totp')
                ->with('error', 'Verifikasi TOTP tidak dapat diproses saat ini. Silakan coba lagi.');
        } catch (\Throwable $e) {
            Log::warning('Verifikasi TOTP SDI error', ['reason' => $e->getMessage()]);

            return redirect()->route('auth.sdi_totp')
                ->with('error', 'Verifikasi TOTP tidak dapat diproses saat ini. Silakan coba lagi.');
        }

        if ($serviceUser === []) {
            return redirect()->route('auth.sdi_totp')
                ->with('error', 'Profil akun SDI belum dapat diambil setelah verifikasi. Silakan coba lagi.');
        }

        $redirectTo = $this->sanitizeInternalRedirect($pending['redirect'] ?? null);

        return $this->completeSdiLogin($request, $serviceUser, (string) $pending['token'], $redirectTo);
    }

    /**
     * @param  array<string, mixed>  $sdiRecord
     */
    private function loginDemoAnggota(Request $request, array $sdiRecord)
    {
        if (strcasecmp($sdiRecord['program_studi'], 'Informatika') !== 0) {
            return redirect()->route('login', ['tab' => 'anggota'])
                ->withInput($request->only('sdi_identifier'))
                ->with('error', 'Akses ditolak: Portal Anggota HIMASTI hanya dapat diakses oleh mahasiswa Program Studi Informatika IT Del. Prodi terdeteksi: '.$sdiRecord['program_studi'].'.');
        }

        $anggota = Anggota::where('nim', $sdiRecord['nim'])->first();
        if ($anggota) {
            // Tugas 2: Anggota Tidak Aktif & Alumni tidak dapat memakai fitur khusus anggota aktif
            if (! $anggota->adalahAktif()) {
                return redirect()->route('login', ['tab' => 'anggota'])
                    ->withInput($request->only('sdi_identifier'))
                    ->with('error', 'Akses Portal Anggota hanya diperuntukkan bagi Anggota berstatus Aktif. Status keanggotaan Anda saat ini: '.$anggota->status.'.');
            }
            $anggota->update([
                'nama' => $sdiRecord['nama'],
                'angkatan' => $sdiRecord['angkatan'],
                'program_studi' => 'Informatika',
                'email' => $sdiRecord['email'],
                'terakhir_login' => Carbon::now(),
            ]);
        } else {
            $anggota = Anggota::create([
                'nim' => $sdiRecord['nim'],
                'nama' => $sdiRecord['nama'],
                'angkatan' => $sdiRecord['angkatan'],
                'program_studi' => 'Informatika',
                'email' => $sdiRecord['email'],
                'status' => Anggota::STATUS_AKTIF,
                'terakhir_login' => Carbon::now(),
            ]);
        }

        $request->session()->regenerate();
        $request->session()->forget('pengurus_id');
        $request->session()->put('anggota_id', $anggota->id);

        $redirectTo = $this->sanitizeInternalRedirect($request->input('redirect'))
            ?? $this->sanitizeInternalRedirect($request->session()->pull('anggota_login_redirect'));
        $request->session()->forget('anggota_login_redirect');

        $targetUrl = $redirectTo ?: route('portal.dashboard');

        return redirect()->to($targetUrl)
            ->with('success', 'Selamat datang, '.$anggota->nama.' ('.$anggota->nim.').');
    }

    /**
     * @param  array<string, mixed>  $serviceUser
     */
    private function completeSdiLogin(Request $request, array $serviceUser, string $accessToken, ?string $redirectTo = null)
    {
        try {
            $anggota = $this->provisionAnggotaFromServiceUser($serviceUser);
        } catch (\RuntimeException $e) {
            $request->session()->forget('sdi_pending_login');

            return redirect()->route('login', ['tab' => 'anggota'])
                ->with('error', $e->getMessage());
        }

        $redirectTo = $redirectTo
            ?? $this->sanitizeInternalRedirect($request->session()->get('anggota_login_redirect'));

        $request->session()->regenerate();
        $request->session()->forget(['pengurus_id', 'sdi_pending_login', 'anggota_login_redirect']);
        $request->session()->put('anggota_id', $anggota->id);

        if ($accessToken !== '') {
            $request->session()->put('oidc_access_token', $accessToken);
        }

        $targetUrl = $redirectTo ?: route('portal.dashboard');

        return redirect()->to($targetUrl)
            ->with('success', 'Selamat datang, '.$anggota->nama.' ('.$anggota->nim.').');
    }

    /**
     * @param  array<string, mixed>  $serviceUser
     */
    private function provisionAnggotaFromServiceUser(array $serviceUser): Anggota
    {
        $username = trim((string) ($serviceUser['username'] ?? ''));
        $email = mb_strtolower(trim((string) ($serviceUser['email'] ?? '')));
        $nim = strtoupper(trim((string) ($serviceUser['nim'] ?? '')));

        if ($nim === '' && preg_match('/^[0-9]{2}[A-Z][0-9]{4,}$/i', $username)) {
            $nim = strtoupper($username);
        }

        if ($nim === '' && $email !== '') {
            $byEmail = Anggota::whereRaw('LOWER(email) = ?', [$email])->first();
            if ($byEmail) {
                $nim = strtoupper(trim((string) $byEmail->nim));
            }
        }

        $alias = isset($serviceUser['alias']) ? trim((string) $serviceUser['alias']) : null;

        [$eligible, $rejectReason] = $this->anggotaSyncService->checkInformatikaEligibility(
            [],
            [],
            $serviceUser,
            $nim,
            $username,
            $alias
        );

        if (! $eligible) {
            throw new \RuntimeException($rejectReason);
        }

        if ($nim === '') {
            throw new \RuntimeException('Data NIM tidak ditemukan pada akun SDI Anda sehingga akses ke Portal Anggota tidak dapat diproses.');
        }

        $nama = trim((string) ($serviceUser['name'] ?? ''));
        if ($nama === '') {
            $nama = $username !== '' ? $username : $nim;
        }

        if ($email === '') {
            $email = mb_strtolower($username !== '' ? $username : $nim).'@students.del.ac.id';
        }

        $angkatan = $this->anggotaSyncService->resolveAngkatan([], [], $serviceUser, $nim);
        $sdiPhoto = trim((string) ($serviceUser['photo'] ?? ''));
        $noHp = trim((string) ($serviceUser['whatsapp'] ?? ''));

        $anggota = Anggota::where('nim', $nim)->first();
        if (! $anggota && $email !== '') {
            $anggota = Anggota::whereRaw('LOWER(email) = ?', [$email])->first();
        }

        if ($anggota) {
            if (! $anggota->adalahAktif()) {
                throw new \RuntimeException('Akses Portal Anggota hanya diperuntukkan bagi Anggota berstatus Aktif. Status keanggotaan Anda saat ini: '.$anggota->status.'.');
            }

            $updates = [
                'nim' => $nim,
                'nama' => $nama,
                'angkatan' => $angkatan,
                'program_studi' => 'Informatika',
                'email' => $email,
                'terakhir_login' => Carbon::now(),
            ];

            if ($noHp !== '' && trim((string) ($anggota->no_hp ?? '')) === '') {
                $updates['no_hp'] = $noHp;
            }

            if ($this->anggotaSyncService->shouldSyncExternalPhoto($anggota->foto, $sdiPhoto)) {
                $updates['foto'] = $sdiPhoto;
            }

            $anggota->update($updates);
        } else {
            $createData = [
                'nim' => $nim,
                'nama' => $nama,
                'angkatan' => $angkatan,
                'program_studi' => 'Informatika',
                'email' => $email,
                'no_hp' => $noHp !== '' ? $noHp : null,
                'status' => Anggota::STATUS_AKTIF,
                'terakhir_login' => Carbon::now(),
            ];

            if ($this->anggotaSyncService->shouldSyncExternalPhoto(null, $sdiPhoto)) {
                $createData['foto'] = $sdiPhoto;
            }

            $anggota = Anggota::create($createData);
        }

        return $anggota;
    }

    private function demoLoginAllowed(): bool
    {
        if (! app()->environment(['local', 'testing'])) {
            return false;
        }

        return (bool) config('services.users_service.allow_demo_login', true);
    }

    /**
     * @return array{nim: string, nama: string, angkatan: int|string, program_studi: string, email: string}|null
     */
    private function resolveDemoSdiRecord(string $idRaw): ?array
    {
        $idUpper = strtoupper($idRaw);

        if (isset(self::SDI_DIRECTORY[$idUpper])) {
            return array_merge(['nim' => $idUpper], self::SDI_DIRECTORY[$idUpper]);
        }

        foreach (self::SDI_DIRECTORY as $nim => $info) {
            if (strcasecmp($info['email'], $idRaw) === 0 || strcasecmp(explode('@', $info['email'])[0], $idRaw) === 0) {
                return array_merge(['nim' => $nim], $info);
            }
        }

        $existing = Anggota::where('nim', $idUpper)
            ->orWhereRaw('LOWER(email) = ?', [mb_strtolower($idRaw)])
            ->first();

        if (! $existing) {
            return null;
        }

        return [
            'nim' => $existing->nim,
            'nama' => $existing->nama,
            'angkatan' => $existing->angkatan,
            'program_studi' => $existing->program_studi,
            'email' => $existing->email,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function pendingSdiLogin(Request $request): ?array
    {
        $pending = $request->session()->get('sdi_pending_login');

        if (! is_array($pending) || empty($pending['token'])) {
            return null;
        }

        if ((time() - (int) ($pending['created_at'] ?? 0)) > 600) {
            $request->session()->forget('sdi_pending_login');

            return null;
        }

        return $pending;
    }

    private function failedAnggotaLogin(Request $request, string $identifier, string $message)
    {
        Log::debug('Login anggota gagal', ['identifier' => $identifier]);
        $request->session()->forget('sdi_pending_login');

        return redirect()->route('login', ['tab' => 'anggota'])
            ->withInput($request->only('sdi_identifier'))
            ->with('error', $message);
    }

    public function loginPengurus(Request $request)
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:80'],
            'password' => ['required', 'string', 'max:120'],
        ], [
            'username.required' => 'Username pengurus wajib diisi.',
            'password.required' => 'Kata sandi wajib diisi.',
        ]);

        $akun = AkunPengurus::with('divisi')->where('username', trim($data['username']))->first();

        if (! $akun) {
            return Inertia::render('himasti/Auth/Login', [
                'activeTab' => 'pengurus',
                'state' => 'gagal',
                'sisaPercobaan' => 4,
                'sisaMenit' => null,
                'oldUsername' => $data['username'],
                'errorMsg' => 'Username atau kata sandi salah.',
                'oidcEnabled' => $this->oidcService->isEnabled(),
            ]);
        }

        if ($akun->status !== 'Aktif') {
            return Inertia::render('himasti/Auth/Login', [
                'activeTab' => 'pengurus',
                'state' => 'gagal',
                'sisaPercobaan' => null,
                'sisaMenit' => null,
                'oldUsername' => $data['username'],
                'errorMsg' => 'Akun pengurus Anda berstatus Nonaktif. Hubungi Super Admin atau BPH.',
                'oidcEnabled' => $this->oidcService->isEnabled(),
            ]);
        }

        if ($akun->sedangDikunci()) {
            return Inertia::render('himasti/Auth/Login', [
                'activeTab' => 'pengurus',
                'state' => 'dikunci',
                'sisaPercobaan' => 0,
                'sisaMenit' => $akun->sisaMenitKunci(),
                'oldUsername' => $data['username'],
                'errorMsg' => 'Akun Anda terkunci sementara selama ' . $akun->sisaMenitKunci() . ' menit karena 5 kali gagal login berturut-turut.',
                'oidcEnabled' => $this->oidcService->isEnabled(),
            ]);
        }

        if ($akun->dikunci_sampai !== null && $akun->dikunci_sampai->isPast()) {
            $akun->gagal_login = 0;
            $akun->dikunci_sampai = null;
        }

        if (! Hash::check($data['password'], $akun->password_hash)) {
            $akun->gagal_login = (int) $akun->gagal_login + 1;
            if ($akun->gagal_login >= 5) {
                $akun->dikunci_sampai = Carbon::now()->addMinutes(15);
                $akun->save();

                return Inertia::render('himasti/Auth/Login', [
                    'activeTab' => 'pengurus',
                    'state' => 'dikunci',
                    'sisaPercobaan' => 0,
                    'sisaMenit' => 15,
                    'oldUsername' => $data['username'],
                    'errorMsg' => 'Akun dikunci selama 15 menit setelah 5 kali percobaan login gagal.',
                    'oidcEnabled' => $this->oidcService->isEnabled(),
                ]);
            }

            $akun->save();
            $sisa = max(0, 5 - $akun->gagal_login);

            return Inertia::render('himasti/Auth/Login', [
                'activeTab' => 'pengurus',
                'state' => 'gagal',
                'sisaPercobaan' => $sisa,
                'sisaMenit' => null,
                'oldUsername' => $data['username'],
                'errorMsg' => "Username atau kata sandi salah. Sisa percobaan sebelum terkunci: {$sisa} dari 5.",
                'oidcEnabled' => $this->oidcService->isEnabled(),
            ]);
        }

        $akun->gagal_login = 0;
        $akun->dikunci_sampai = null;
        $akun->save();

        $request->session()->regenerate();
        $request->session()->put('pengurus_id', $akun->id);
        $akun->catatLog('Login dan Akun', 'Login Pengurus', "Login berhasil sebagai {$akun->peran} ({$akun->username}).");

        return redirect()->route('admin.dashboard')
            ->with('success', 'Berhasil masuk sebagai ' . $akun->nama . ' (' . $akun->peran . ').');
    }

    public function logout(Request $request)
    {
        if ($pid = $request->session()->get('pengurus_id')) {
            if ($akun = AkunPengurus::find($pid)) {
                $akun->catatLog('Login dan Akun', 'Logout Pengurus', "Pengurus {$akun->username} keluar dari sistem.");
            }
        }
        $request->session()->forget(['anggota_id', 'pengurus_id', 'oidc_access_token', 'oidc_auth', 'sdi_pending_login']);
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('beranda')->with('success', 'Anda telah keluar dari sistem HIMASTI.');
    }

    public function showLoginGagal()
    {
        return Inertia::render('himasti/Auth/Login', [
            'activeTab' => 'pengurus',
            'state' => 'gagal',
            'sisaPercobaan' => 3,
            'sisaMenit' => null,
            'oldUsername' => '',
            'errorMsg' => 'Username atau kata sandi salah. Sisa percobaan sebelum akun terkunci: 3 dari 5.',
            'oidcEnabled' => $this->oidcService->isEnabled(),
        ]);
    }

    public function showLoginDikunci()
    {
        return Inertia::render('himasti/Auth/Login', [
            'activeTab' => 'pengurus',
            'state' => 'dikunci',
            'sisaPercobaan' => 0,
            'sisaMenit' => 15,
            'oldUsername' => '',
            'errorMsg' => 'Akun terkunci sementara selama 15 menit karena 5 kali percobaan login gagal berturut-turut.',
            'oidcEnabled' => $this->oidcService->isEnabled(),
        ]);
    }

    public function showSessionExpired()
    {
        return Inertia::render('himasti/Auth/Login', [
            'activeTab' => 'pengurus',
            'state' => 'expired',
            'sisaPercobaan' => null,
            'sisaMenit' => null,
            'oldUsername' => '',
            'errorMsg' => 'Sesi login Anda telah berakhir demi keamanan. Silakan masuk kembali untuk melanjutkan.',
            'oidcEnabled' => $this->oidcService->isEnabled(),
        ]);
    }

    public function showForbidden(Request $request)
    {
        return Inertia::render('himasti/Auth/Forbidden', [
            'pesan' => 'Anda tidak memiliki izin untuk mengakses halaman atau modul ini.',
        ])->toResponse($request)->setStatusCode(403);
    }

    /**
     * Tangani callback OIDC khusus untuk menghubungkan sesi SDI admin & menyinkronkan data anggota,
     * tanpa mengubah sesi login pengurus yang sedang aktif.
     *
     * @param array<string, mixed> $oidcSession
     */
    private function handleAdminSyncCallback(Request $request, array $oidcSession, string $accessToken)
    {
        $sessionPengurusId = (int) $request->session()->get('pengurus_id', 0);
        $expectedPengurusId = (int) ($oidcSession['pengurus_id'] ?? 0);

        $akun = $sessionPengurusId > 0 ? AkunPengurus::find($sessionPengurusId) : null;
        if (! $akun || $sessionPengurusId !== $expectedPengurusId || $akun->status !== 'Aktif' || ! $akun->bolehKelola('anggota')) {
            return redirect()->route('login', ['tab' => 'pengurus'])
                ->with('error', 'Sesi pengurus tidak valid atau tidak memiliki izin mengelola Data Anggota.');
        }

        if ($accessToken === '') {
            return redirect()->route('admin.anggota')
                ->with('error', 'Server SDI tidak mengembalikan access_token yang dapat digunakan untuk sinkronisasi.');
        }

        $request->session()->put('oidc_access_token', $accessToken);
        $request->session()->save();

        try {
            $result = $this->anggotaSyncService->syncFromServiceUsers($accessToken, [
                'angkatan' => $oidcSession['angkatan'] ?? null,
                'include_alumni' => (bool) ($oidcSession['include_alumni'] ?? true),
            ]);

            $akun->catatLog(
                'Data Anggota',
                'Sinkronisasi Anggota dari SDI',
                "Berhasil menyinkronkan {$result['filtered_informatika']} data S1 Informatika ({$result['created']} baru, {$result['updated']} diperbarui)."
            );

            $msg = "Akun SDI terhubung & sinkronisasi selesai: {$result['filtered_informatika']} anggota S1 Informatika diproses ({$result['created']} baru, {$result['updated']} diperbarui).";
            if (! empty($result['warnings'])) {
                $msg .= ' Catatan: ' . implode(' ', $result['warnings']);
            }

            return redirect()->route('admin.anggota')->with('success', $msg);
        } catch (ServiceUsersException $e) {
            if ($e->getCode() === 401) {
                $request->session()->forget('oidc_access_token');
            }
            return redirect()->route('admin.anggota')
                ->with('error', 'Akun SDI terhubung, namun penarikan data Service Users gagal: ' . $e->getMessage());
        }
    }

    private function sanitizeInternalRedirect(mixed $raw): ?string
    {
        if (! is_string($raw)) {
            return null;
        }
        $trimmed = trim($raw);
        if ($trimmed === '' || strlen($trimmed) > 500) {
            return null;
        }
        if (! str_starts_with($trimmed, '/') || str_starts_with($trimmed, '//')) {
            return null;
        }

        return $trimmed;
    }
}
