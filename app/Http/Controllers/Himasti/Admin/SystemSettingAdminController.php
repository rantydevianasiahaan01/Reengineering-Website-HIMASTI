<?php

namespace App\Http\Controllers\Himasti\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Himasti\Admin\Concerns\HandlesAdminContext;
use App\Models\AkunPengurus;
use App\Models\Divisi;
use App\Models\KerjaSama;
use App\Models\LogAktivitas;
use App\Models\MitraPartner;
use App\Models\PengaturanSitus;
use App\Models\Pengurus;
use App\Models\Periode;
use App\Models\SiteSetting;
use App\Services\ImageUploadService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;

/**
 * Mengelola Kerja Sama & Mitra, Akun Pengurus, Pengaturan Situs/Kontak, serta Log Aktivitas.
 */
class SystemSettingAdminController extends Controller
{
    use HandlesAdminContext;

    public function kerjaSama(Request $request)
    {
        $akun = $this->akun($request);
        $canManageMitra = $akun->bolehKelola('kerja_sama');

        return Inertia::render('himasti/Admin/KerjaSama', [
            'canManageMitra' => $canManageMitra,
            'mitraList' => MitraPartner::orderBy('urutan')->orderBy('id')->get()->map(fn ($m) => [
                'id' => $m->id,
                'nama_instansi' => $m->nama_instansi,
                'kategori' => $m->kategori,
                'urutan' => (int) $m->urutan,
                'aktif' => (bool) $m->aktif,
                'image_url' => $m->image_url,
            ]),
            'daftar' => KerjaSama::orderByDesc('created_at')->get()->map(fn ($k) => [
                'id' => $k->id,
                'nama' => $k->nama,
                'email' => $k->email,
                'instansi' => $k->instansi,
                'jenis' => $k->jenis,
                'pesan' => $k->pesan,
                'status' => $k->status,
                'catatan' => $k->catatan ?? '',
            ]),
        ]);
    }

    public function storeMitraPartner(Request $request)
    {
        $akun = $this->akun($request);
        abort_unless($akun->bolehKelola('kerja_sama'), 403, 'Peran Anda hanya memiliki akses lihat pada modul Kerja Sama.');

        $data = $request->validate([
            'nama_instansi' => ['required', 'string', 'max:160'],
            'kategori' => ['required', 'in:Mitra,Media Partner,Sponsor'],
            'urutan' => ['nullable', 'integer', 'min:1', 'max:999'],
            'logo' => ImageUploadService::imageRules(true, 2048),
        ], ImageUploadService::validationMessages('logo', 2));

        $path = ImageUploadService::upload($request->file('logo'), 'mitra');

        $mitra = MitraPartner::create([
            'nama_instansi' => trim($data['nama_instansi']),
            'kategori' => $data['kategori'],
            'logo' => $path,
            'urutan' => (int) ($data['urutan'] ?? (MitraPartner::max('urutan') + 1)),
            'aktif' => true,
        ]);

        $akun->catatLog('Kerja Sama', 'Menambah Logo Mitra', "Logo mitra \"{$mitra->nama_instansi}\" ({$mitra->kategori}) ditambahkan ke Beranda.");

        return back()->with('success', "Logo mitra \"{$mitra->nama_instansi}\" berhasil diunggah dan tampil di Beranda.");
    }

    public function updateMitraPartnerLogo(Request $request, MitraPartner $mitra)
    {
        $akun = $this->akun($request);
        abort_unless($akun->bolehKelola('kerja_sama'), 403, 'Peran Anda hanya memiliki akses lihat pada modul Kerja Sama.');

        $request->validate([
            'logo' => ImageUploadService::imageRules(true, 2048),
        ], ImageUploadService::validationMessages('logo', 2));

        $newPath = ImageUploadService::upload($request->file('logo'), 'mitra', $mitra->logo);
        $mitra->update(['logo' => $newPath]);

        $akun->catatLog('Kerja Sama', 'Mengganti Logo Mitra', "Logo mitra \"{$mitra->nama_instansi}\" diperbarui.");

        return back()->with('success', "Logo \"{$mitra->nama_instansi}\" berhasil diperbarui.");
    }

    public function toggleMitraPartner(Request $request, MitraPartner $mitra)
    {
        $akun = $this->akun($request);
        abort_unless($akun->bolehKelola('kerja_sama'), 403, 'Peran Anda hanya memiliki akses lihat pada modul Kerja Sama.');

        $mitra->update(['aktif' => ! $mitra->aktif]);
        $statusLabel = $mitra->aktif ? 'Ditampilkan' : 'Disembunyikan';
        $akun->catatLog('Kerja Sama', 'Mengubah Status Logo Mitra', "\"{$mitra->nama_instansi}\" -> {$statusLabel}.");

        return back()->with('success', "Logo \"{$mitra->nama_instansi}\" sekarang {$statusLabel} di Beranda.");
    }

    public function deleteMitraPartner(Request $request, MitraPartner $mitra)
    {
        $akun = $this->akun($request);
        abort_unless($akun->bolehKelola('kerja_sama'), 403, 'Peran Anda hanya memiliki akses lihat pada modul Kerja Sama.');

        $nama = $mitra->nama_instansi;
        $mitra->delete();
        $akun->catatLog('Kerja Sama', 'Menghapus Logo Mitra', "Logo mitra \"{$nama}\" dihapus.");

        return back()->with('success', "Logo mitra \"{$nama}\" berhasil dihapus.");
    }

    public function updateKerjaSama(Request $request, KerjaSama $kerjaSama)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'status' => ['required', 'in:Baru,Dihubungi,Selesai'],
            'catatan' => ['nullable', 'string', 'max:1500'],
        ]);
        $kerjaSama->update($data);
        $akun->catatLog('Kerja Sama', 'Memperbarui Status Kerja Sama', "Pengajuan dari {$kerjaSama->instansi} -> {$data['status']}.");

        return back()->with('success', 'Status & catatan tindak lanjut kerja sama diperbarui.');
    }

    public function akunPengurus(Request $request)
    {
        $akun = $this->akun($request);
        $periodeAktif = Periode::where('aktif', true)->first();

        return Inertia::render('himasti/Admin/AkunPengurus', [
            'akuns' => AkunPengurus::with('divisi')->orderBy('id')->get()->map(fn ($a) => [
                'id' => $a->id,
                'nama' => $a->nama,
                'username' => $a->username,
                'peran' => $a->peran,
                'divisi_nama' => $a->divisi?->nama,
                'status' => $a->status,
                'is_self' => $a->id === $akun->id,
                'locked_superadmin' => $a->peran === 'Super Admin' && $akun->peran !== 'Super Admin',
            ]),
            'divisiList' => Divisi::when($periodeAktif, fn ($q) => $q->where('periode_id', $periodeAktif->id))
                ->orderBy('nama')->get(['id', 'nama', 'pengelola_akademik']),
            'isSuperAdmin' => $akun->peran === 'Super Admin',
        ]);
    }

    public function storeAkunPengurus(Request $request)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'username' => ['required', 'string', 'max:80', 'unique:akun_pengurus,username'],
            'password' => ['required', 'string', 'min:8'],
            'peran' => ['required', 'in:Super Admin,BPH,Ketua Divisi,Bendahara,Panitia Pemira,MPH'],
            'divisi_id' => ['nullable', 'exists:divisi,id'],
        ]);

        if ($data['peran'] === 'Super Admin' && $akun->peran !== 'Super Admin') {
            abort(403, 'Hanya Super Admin yang dapat membuat akun Super Admin.');
        }

        if ($data['peran'] === 'Ketua Divisi' && empty($data['divisi_id'])) {
            return back()->withInput()->with('error', 'Peran Ketua Divisi wajib memilih divisi yang dikelola.');
        }

        AkunPengurus::create([
            'nama' => $data['nama'],
            'username' => $data['username'],
            'password_hash' => Hash::make($data['password']),
            'peran' => $data['peran'],
            'divisi_id' => $data['peran'] === 'Ketua Divisi' ? $data['divisi_id'] : null,
            'status' => 'Aktif',
        ]);
        $akun->catatLog('Akun Pengurus', 'Membuat Akun Pengurus', "Akun {$data['username']} ({$data['peran']}) dibuat.");

        return back()->with('success', "Akun pengurus {$data['username']} ({$data['peran']}) berhasil dibuat.");
    }

    public function toggleAkunStatus(Request $request, AkunPengurus $target)
    {
        $akun = $this->akun($request);
        if ($target->peran === 'Super Admin' && $akun->peran !== 'Super Admin') {
            abort(403, 'Akun Super Admin hanya dapat diubah atau dinonaktifkan oleh Super Admin.');
        }
        if ($target->id === $akun->id) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
        }

        $target->update([
            'status' => $target->status === 'Aktif' ? 'Nonaktif' : 'Aktif',
            'gagal_login' => 0,
            'dikunci_sampai' => null,
        ]);
        $akun->catatLog('Akun Pengurus', 'Mengubah Status Akun', "Akun {$target->username} -> {$target->status}.");

        return back()->with('success', "Status akun {$target->username} kini {$target->status}.");
    }

    public function pengaturanSitus(Request $request)
    {
        $site = PengaturanSitus::aktif();

        return Inertia::render('himasti/Admin/PengaturanSitus', [
            'form' => [
                'nama_situs' => $site->nama_situs ?? 'HIMASTI IT Del',
                'no_whatsapp_store' => $site->no_whatsapp_store ?? '',
                'logo_url' => $site->image_url ?: asset('img/himasti-logo.png'),
            ],
        ]);
    }

    public function updatePengaturanSitus(Request $request)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'nama_situs' => ['required', 'string', 'max:150'],
            'no_whatsapp_store' => ['nullable', 'string', 'max:30'],
            'logo' => ImageUploadService::imageRules(false, 2048),
        ], ImageUploadService::validationMessages('logo', 2));

        $site = PengaturanSitus::firstOrCreate([]);
        $updates = [
            'nama_situs' => $data['nama_situs'],
            'no_whatsapp_store' => $data['no_whatsapp_store'] ?? $site->no_whatsapp_store,
        ];
        if ($request->hasFile('logo')) {
            $updates['logo'] = ImageUploadService::replace($site->logo, $request->file('logo'), 'logo');
        }
        $site->update($updates);
        ImageUploadService::flushPublicCaches();
        $akun->catatLog('Pengaturan Situs', 'Memperbarui Pengaturan Situs', 'Nama situs, logo, dan kontak store diperbarui.');

        return back()->with('success', 'Pengaturan situs berhasil diperbarui.');
    }

    public function pengaturanKontak(Request $request)
    {
        return Inertia::render('himasti/Admin/PengaturanKontak', [
            'fields' => SiteSetting::CONTACT_FIELDS,
            'values' => SiteSetting::allCached(),
        ]);
    }

    public function updatePengaturanKontak(Request $request)
    {
        $akun = $this->akun($request);
        $fields = SiteSetting::CONTACT_FIELDS;

        $rules = [];
        $messages = [];
        foreach ($fields as $key => $meta) {
            if ($meta['type'] === 'url') {
                $rules[$key] = ['nullable', 'string', 'max:500', 'url', 'starts_with:https://'];
                $messages["{$key}.url"] = "{$meta['label']} harus berupa URL yang valid (contoh: https://...).";
                $messages["{$key}.starts_with"] = "{$meta['label']} wajib diawali dengan https://.";
            } elseif ($meta['type'] === 'email') {
                $rules[$key] = ['nullable', 'email', 'max:150'];
                $messages["{$key}.email"] = "{$meta['label']} harus berupa alamat email yang valid.";
            } else {
                $rules[$key] = ['nullable', 'string', 'max:500'];
            }
        }

        $validated = $request->validate($rules, $messages);
        SiteSetting::saveMany($validated);

        $akun->catatLog('Pengaturan Kontak & Media Sosial', 'Memperbarui Kontak & Media Sosial', 'Alamat sekretariat, kontak resmi, dan tautan media sosial diperbarui.');

        return back()->with('success', 'Pengaturan Kontak & Media Sosial berhasil disimpan dan langsung diperbarui di halaman publik.');
    }

    public function logAktivitas(Request $request)
    {
        $akunId = (string) $request->query('akun_id', '');
        $modul = (string) $request->query('modul', '');
        $tanggal = (string) $request->query('tanggal', '');

        $query = LogAktivitas::with('akun')->orderByDesc('waktu');
        if ($akunId !== '') {
            $query->where('akun_id', (int) $akunId);
        }
        if ($modul !== '') {
            $query->where('modul', $modul);
        }
        if ($tanggal !== '') {
            $query->whereDate('waktu', $tanggal);
        }

        $paginated = $query->paginate(30)->withQueryString();

        return Inertia::render('himasti/Admin/LogAktivitas', [
            'logs' => [
                'data' => collect($paginated->items())->map(fn ($l) => [
                    'id' => $l->id,
                    'waktu' => optional($l->waktu)->format('Y-m-d H:i:s'),
                    'pengurus' => $l->akun?->nama ?? 'Sistem',
                    'peran' => $l->akun?->peran ?? '',
                    'modul' => $l->modul,
                    'aktivitas' => $l->aktivitas,
                    'keterangan' => $l->keterangan ?: '-',
                ])->values(),
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'total' => $paginated->total(),
                'prev_page_url' => $paginated->previousPageUrl(),
                'next_page_url' => $paginated->nextPageUrl(),
            ],
            'pengurusList' => AkunPengurus::orderBy('nama')->get(['id', 'nama', 'peran']),
            'modulList' => LogAktivitas::select('modul')->distinct()->orderBy('modul')->pluck('modul')->values(),
            'filters' => ['akun_id' => $akunId, 'modul' => $modul, 'tanggal' => $tanggal],
        ]);
    }
}
