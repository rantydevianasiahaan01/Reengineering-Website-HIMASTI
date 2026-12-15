<?php

namespace App\Http\Controllers\Himasti\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Himasti\Admin\Concerns\HandlesAdminContext;
use App\Models\Anggota;
use App\Models\Kelas;
use App\Services\ImageUploadService;
use App\Services\Sdi\AnggotaSyncService;
use App\Services\Sdi\OidcService;
use App\Services\Sdi\ServiceUsersClient;
use App\Services\Sdi\ServiceUsersException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

/**
 * Mengelola data anggota HIMASTI serta sinkronisasi dari SDI/CIS.
 */
class MemberAdminController extends Controller
{
    use HandlesAdminContext;

    public function anggota(Request $request, OidcService $oidcService, ServiceUsersClient $usersClient)
    {
        $statusFilter = (string) $request->query('status', '');
        $kelasFilter = (string) $request->query('kelas_id', '');
        $q = trim((string) $request->query('q', ''));

        $query = Anggota::with('kelas')->orderByDesc('angkatan')->orderBy('nama');
        if (in_array($statusFilter, Anggota::STATUS_LIST, true)) {
            $query->where('status', $statusFilter);
        }
        if ($kelasFilter !== '' && is_numeric($kelasFilter)) {
            $query->where('kelas_id', (int) $kelasFilter);
        }
        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('nama', 'like', "%{$q}%")->orWhere('nim', 'like', "%{$q}%");
            });
        }

        $sessionToken = trim((string) $request->session()->get('oidc_access_token', ''));
        $hasServiceToken = $usersClient->hasServiceToken();

        return Inertia::render('himasti/Admin/Anggota', [
            'anggotas' => $query->get()->map(fn ($a) => [
                'id' => $a->id,
                'nim' => $a->nim,
                'nama' => $a->nama,
                'angkatan' => $a->angkatan,
                'kelas_id' => $a->kelas_id,
                'kelas_kode' => $a->kelas?->kode,
                'email' => $a->email,
                'no_hp' => $a->no_hp,
                'status' => $a->status ?? Anggota::STATUS_AKTIF,
                'image_url' => $a->image_url,
            ]),
            'kelasList' => Kelas::orderBy('urutan')->orderBy('kode')->get(['id', 'kode', 'nama', 'aktif']),
            'statusOptions' => Anggota::STATUS_LIST,
            'ringkasan' => [
                'total' => Anggota::count(),
                'Aktif' => Anggota::where('status', Anggota::STATUS_AKTIF)->count(),
                'Tidak Aktif' => Anggota::where('status', Anggota::STATUS_TIDAK_AKTIF)->count(),
                'Alumni' => Anggota::where('status', Anggota::STATUS_ALUMNI)->count(),
            ],
            'filters' => [
                'status' => $statusFilter,
                'kelas_id' => $kelasFilter,
                'q' => $q,
            ],
            'sdiSync' => [
                'hasToken' => $sessionToken !== '' || $hasServiceToken,
                'hasSessionToken' => $sessionToken !== '',
                'hasServiceToken' => $hasServiceToken,
                'oidcEnabled' => $oidcService->isEnabled(),
                'prodiIdsConfigured' => ! empty(config('services.users_service.informatika_prodi_ids', [])),
            ],
        ]);
    }

    public function connectSdiAnggota(Request $request, OidcService $oidcService)
    {
        $akun = $this->akun($request);
        if (! $akun->bolehKelola('anggota')) {
            return Inertia::render('himasti/Auth/Forbidden', [
                'pesan' => 'Peran Anda ('.$akun->peran.') hanya memiliki akses lihat (hanya baca) pada modul ini.',
            ])->toResponse($request)->setStatusCode(403);
        }

        if (! $oidcService->isConfigured()) {
            return redirect()->route('admin.anggota')
                ->with('error', 'OpenID Connect SDI IT Del belum aktif atau belum dikonfigurasi.');
        }

        try {
            $redirectUri = trim((string) config('services.oidc.redirect_uri', '')) ?: route('sso.callback');
            $authPayload = $oidcService->createAuthSessionPayload($redirectUri);
            $authorizeUrl = $oidcService->buildAuthorizationUrl($authPayload);

            $angkatan = trim((string) $request->query('angkatan', ''));
            $request->session()->put('oidc_auth', [
                'state' => $authPayload['state'],
                'nonce' => $authPayload['nonce'],
                'code_verifier' => $authPayload['code_verifier'],
                'redirect_uri' => $authPayload['redirect_uri'],
                'created_at' => time(),
                'intent' => 'admin_sync',
                'pengurus_id' => $akun->id,
                'angkatan' => is_numeric($angkatan) ? (int) $angkatan : null,
                'include_alumni' => $request->query('include_alumni', '1') !== '0',
            ]);
            $request->session()->save();

            return redirect()->away($authorizeUrl);
        } catch (\Throwable $e) {
            Log::warning('Admin SDI connect redirect failed', ['reason' => $e->getMessage()]);

            return redirect()->route('admin.anggota')
                ->with('error', 'Gagal menghubungkan ke SDI IT Del: '.$e->getMessage());
        }
    }

    public function syncAnggotaSdi(Request $request, AnggotaSyncService $syncService, ServiceUsersClient $usersClient)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'angkatan' => ['nullable', 'integer', 'min:2010', 'max:2035'],
            'include_alumni' => ['nullable', 'boolean'],
        ]);

        $sessionToken = trim((string) $request->session()->get('oidc_access_token', ''));
        $serviceToken = trim((string) config('services.users_service.token', ''));
        $token = $sessionToken !== '' ? $sessionToken : $serviceToken;

        if ($token === '') {
            return back()->with('error', 'Token SDI belum tersedia pada sesi ini. Silakan klik "Hubungkan Akun SDI & Sinkronkan" terlebih dahulu.');
        }

        $options = [
            'angkatan' => $data['angkatan'] ?? null,
            'include_alumni' => array_key_exists('include_alumni', $data) ? (bool) $data['include_alumni'] : true,
        ];

        try {
            $result = $syncService->syncFromServiceUsers($token, $options);
        } catch (ServiceUsersException $e) {
            // Jika token sesi OIDC kedaluwarsa (401) dan masih ada USERS_SERVICE_TOKEN, coba fallback sekali lagi
            if ($e->getCode() === 401 && $sessionToken !== '' && $serviceToken !== '' && $token === $sessionToken) {
                $request->session()->forget('oidc_access_token');
                try {
                    $result = $syncService->syncFromServiceUsers($serviceToken, $options);
                } catch (ServiceUsersException $fallbackError) {
                    return back()->with('error', 'Sinkronisasi Service Users gagal: '.$fallbackError->getMessage());
                }
            } else {
                if ($e->getCode() === 401 && $sessionToken !== '') {
                    $request->session()->forget('oidc_access_token');

                    return back()->with('error', 'Sesi token SDI telah kedaluwarsa atau ditolak ('.$e->getMessage().'). Silakan klik "Hubungkan Ulang Akun SDI".');
                }

                return back()->with('error', 'Sinkronisasi Service Users gagal: '.$e->getMessage());
            }
        }

        $akun->catatLog(
            'Data Anggota',
            'Sinkronisasi Anggota dari SDI',
            "Sinkronisasi {$result['filtered_informatika']} anggota S1 Informatika ({$result['created']} baru, {$result['updated']} diperbarui)."
        );

        $msg = "Sinkronisasi SDI selesai: {$result['filtered_informatika']} anggota S1 Informatika diproses ({$result['created']} baru, {$result['updated']} diperbarui; {$result['skipped_non_informatika']} non-Informatika dilewati).";
        if (! empty($result['warnings'])) {
            $msg .= ' Catatan: '.implode(' ', $result['warnings']);
        }

        return back()->with('success', $msg);
    }

    public function storeAnggota(Request $request)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'nim' => ['required', 'string', 'max:30', 'unique:anggota,nim'],
            'nama' => ['required', 'string', 'max:150'],
            'angkatan' => ['required', 'integer', 'min:2010', 'max:2035'],
            'kelas_id' => ['nullable', 'exists:kelas,id'],
            'email' => ['required', 'email', 'max:150'],
            'no_hp' => ['nullable', 'string', 'max:30'],
            'status' => ['required', 'in:'.implode(',', Anggota::STATUS_LIST)],
            'foto' => ImageUploadService::imageRules(false, 2048),
        ], ImageUploadService::validationMessages('foto', 2));

        $foto = $request->hasFile('foto') ? ImageUploadService::upload($request->file('foto'), 'profil') : null;
        $anggota = Anggota::create([
            'nim' => strtoupper(trim($data['nim'])),
            'nama' => $data['nama'],
            'angkatan' => $data['angkatan'],
            'kelas_id' => $data['kelas_id'] ?: null,
            'program_studi' => 'Informatika',
            'email' => $data['email'],
            'no_hp' => $data['no_hp'] ?? null,
            'status' => $data['status'],
            'foto' => $foto,
        ]);

        $akun->catatLog('Data Anggota', 'Menambah Anggota', "{$anggota->nama} ({$anggota->nim}) · Status: {$anggota->status}.");

        return back()->with('success', "Anggota {$anggota->nama} berhasil ditambahkan.");
    }

    public function updateAnggota(Request $request, Anggota $anggota)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'angkatan' => ['required', 'integer', 'min:2010', 'max:2035'],
            'kelas_id' => ['nullable', 'exists:kelas,id'],
            'status' => ['required', 'in:'.implode(',', Anggota::STATUS_LIST)],
            'no_hp' => ['nullable', 'string', 'max:30'],
            'foto' => ImageUploadService::imageRules(false, 2048),
        ], ImageUploadService::validationMessages('foto', 2));

        $updates = [
            'nama' => $data['nama'],
            'angkatan' => $data['angkatan'],
            'kelas_id' => $data['kelas_id'] ?: null,
            'status' => $data['status'],
            'no_hp' => $data['no_hp'] ?? $anggota->no_hp,
        ];

        if ($request->hasFile('foto')) {
            $updates['foto'] = ImageUploadService::replace($anggota->foto, $request->file('foto'), 'profil');
        }

        $anggota->update($updates);
        $akun->catatLog('Data Anggota', 'Memperbarui Status/Data Anggota', "{$anggota->nama} ({$anggota->nim}) → Status: {$anggota->status}.");

        return back()->with('success', "Data anggota {$anggota->nama} diperbarui (Status: {$anggota->status}).");
    }

    public function bulkStatusAnggota(Request $request)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'anggota_ids' => ['required', 'array', 'min:1'],
            'anggota_ids.*' => ['integer', 'exists:anggota,id'],
            'status' => ['required', 'in:'.implode(',', Anggota::STATUS_LIST)],
        ], [
            'anggota_ids.required' => 'Pilih minimal satu anggota untuk diubah statusnya.',
        ]);

        $count = Anggota::whereIn('id', $data['anggota_ids'])->update(['status' => $data['status']]);
        $akun->catatLog('Data Anggota', 'Ubah Status Massal Anggota', "{$count} anggota diubah menjadi status {$data['status']}.");

        return back()->with('success', "Berhasil mengubah status {$count} anggota menjadi {$data['status']}.");
    }
}
