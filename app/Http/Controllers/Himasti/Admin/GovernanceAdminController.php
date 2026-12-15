<?php

namespace App\Http\Controllers\Himasti\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Himasti\Admin\Concerns\HandlesAdminContext;
use App\Models\Aspirasi;
use App\Models\Divisi;
use App\Models\HasilRapat;
use App\Models\Kandidat;
use App\Models\Pemira;
use App\Models\Periode;
use App\Models\TanggapanAspirasi;
use App\Services\ImageUploadService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;

/**
 * Mengelola modul Hasil Rapat, Pemilihan Raya (Pemira), dan Aspirasi Anggota.
 */
class GovernanceAdminController extends Controller
{
    use HandlesAdminContext;

    public function hasilRapat(Request $request)
    {
        $akun = $this->akun($request);
        $q = trim((string) $request->query('q', ''));
        $divisiId = (string) $request->query('divisi_id', '');
        $statusFilter = (string) $request->query('status', '');

        $query = HasilRapat::with(['divisi', 'pengunggah'])
            ->orderByDesc('tanggal')
            ->orderByDesc('id');

        if ($q !== '') {
            $query->where('judul', 'like', "%{$q}%");
        }
        if ($divisiId !== '' && is_numeric($divisiId)) {
            $query->where('divisi_id', (int) $divisiId);
        }
        if (in_array($statusFilter, ['Final', 'Draf', 'Arsip'], true)) {
            $query->where('status', $statusFilter);
        }

        $paginated = $query->paginate(7)->withQueryString();
        $periodeAktif = Periode::where('aktif', true)->first();

        return Inertia::render('himasti/Admin/HasilRapat', [
            'canEdit' => $akun->bolehKelola('hasil_rapat'),
            'summary' => [
                'total' => HasilRapat::count(),
                'menunggu_notulen' => HasilRapat::where(function ($sub) {
                    $sub->whereNull('ringkasan')
                        ->orWhere('ringkasan', '')
                        ->orWhere('status', 'Draf');
                })->count(),
            ],
            'rapats' => [
                'data' => collect($paginated->items())->map(fn (HasilRapat $r) => [
                    'id' => $r->id,
                    'judul' => $r->judul,
                    'jenis' => $r->jenis,
                    'divisi_id' => $r->divisi_id,
                    'divisi_nama' => $r->divisi?->nama ?? 'Umum',
                    'tanggal' => optional($r->tanggal)->format('Y-m-d') ?? '',
                    'tanggal_fmt' => optional($r->tanggal)->format('d M Y') ?? '-',
                    'jumlah_peserta' => (int) $r->jumlah_peserta,
                    'ringkasan' => $r->ringkasan ?? '',
                    'diunggah_oleh' => $r->pengunggah?->nama ?? 'BPH HIMASTI',
                    'status' => $r->status,
                ])->values(),
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'total' => $paginated->total(),
                'from' => $paginated->firstItem() ?? 0,
                'to' => $paginated->lastItem() ?? 0,
                'prev_page_url' => $paginated->previousPageUrl(),
                'next_page_url' => $paginated->nextPageUrl(),
            ],
            'divisiList' => Divisi::when($periodeAktif, fn ($sub) => $sub->where('periode_id', $periodeAktif->id))
                ->orderBy('nama')->get(['id', 'nama']),
            'filters' => [
                'q' => $q,
                'divisi_id' => $divisiId,
                'status' => $statusFilter,
            ],
        ]);
    }

    public function storeHasilRapat(Request $request)
    {
        $akun = $this->akun($request);
        abort_if(! $akun->bolehKelola('hasil_rapat'), 403, 'Hanya BPH dan Super Admin yang dapat mengunggah hasil rapat.');

        $data = $request->validate([
            'judul' => ['required', 'string', 'max:200'],
            'jenis' => ['required', 'string', 'max:60'],
            'divisi_id' => ['nullable', 'exists:divisi,id'],
            'tanggal' => ['nullable', 'date'],
            'jumlah_peserta' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'ringkasan' => ['nullable', 'string', 'max:10000'],
            'status' => ['nullable', 'in:Final,Draf,Arsip'],
        ]);

        $ringkasan = trim((string) ($data['ringkasan'] ?? ''));
        $status = $data['status'] ?? ($ringkasan !== '' ? 'Final' : 'Draf');

        HasilRapat::create([
            'judul' => trim($data['judul']),
            'jenis' => trim($data['jenis']),
            'divisi_id' => $data['divisi_id'] ?: null,
            'tanggal' => $data['tanggal'] ?: Carbon::today()->toDateString(),
            'jumlah_peserta' => (int) ($data['jumlah_peserta'] ?? 0),
            'ringkasan' => $ringkasan !== '' ? $ringkasan : null,
            'status' => $status,
            'diunggah_oleh' => $akun->id,
        ]);

        $akun->catatLog('Hasil Rapat', 'Mengunggah Hasil Rapat', "Hasil rapat \"{$data['judul']}\" ditambahkan.");

        return redirect()->route('admin.hasil_rapat')->with('success', 'Hasil rapat berhasil disimpan.');
    }

    public function updateHasilRapat(Request $request, HasilRapat $rapat)
    {
        $akun = $this->akun($request);
        abort_if(! $akun->bolehKelola('hasil_rapat'), 403, 'Hanya BPH dan Super Admin yang dapat mengubah hasil rapat.');

        $data = $request->validate([
            'judul' => ['required', 'string', 'max:200'],
            'jenis' => ['required', 'string', 'max:60'],
            'divisi_id' => ['nullable', 'exists:divisi,id'],
            'tanggal' => ['nullable', 'date'],
            'jumlah_peserta' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'ringkasan' => ['nullable', 'string', 'max:10000'],
            'status' => ['nullable', 'in:Final,Draf,Arsip'],
        ]);

        $ringkasan = trim((string) ($data['ringkasan'] ?? ''));
        $status = $data['status'] ?? ($ringkasan !== '' ? 'Final' : 'Draf');

        $rapat->update([
            'judul' => trim($data['judul']),
            'jenis' => trim($data['jenis']),
            'divisi_id' => $data['divisi_id'] ?: null,
            'tanggal' => $data['tanggal'] ?: $rapat->tanggal,
            'jumlah_peserta' => (int) ($data['jumlah_peserta'] ?? 0),
            'ringkasan' => $ringkasan !== '' ? $ringkasan : null,
            'status' => $status,
        ]);

        $akun->catatLog('Hasil Rapat', 'Memperbarui Hasil Rapat', "Hasil rapat \"{$rapat->judul}\" diperbarui.");

        return redirect()->route('admin.hasil_rapat')
            ->with('success', 'Hasil rapat berhasil diperbarui.');
    }

    public function pemira(Request $request)
    {
        return Inertia::render('himasti/Admin/Pemira', [
            'pemiraList' => Pemira::with('kandidat')->orderByDesc('tanggal_mulai')->get()->map(fn ($pm) => [
                'id' => $pm->id,
                'nama' => $pm->nama,
                'tanggal_mulai' => $pm->tanggal_mulai->format('d M Y'),
                'tanggal_selesai' => $pm->tanggal_selesai->format('d M Y'),
                'hasil_diumumkan' => (bool) $pm->hasil_diumumkan,
                'boleh_umumkan' => $pm->bolehUmumkanHasil(),
                'kandidat' => $pm->kandidat->map(fn ($k) => [
                    'id' => $k->id,
                    'nomor_urut' => $k->nomor_urut,
                    'nama' => $k->nama,
                    'visi' => $k->visi,
                    'misi' => $k->misi,
                    'perolehan_suara' => (int) $k->perolehan_suara,
                    'image_url' => $k->image_url,
                ]),
            ]),
        ]);
    }

    public function storePemira(Request $request)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:180'],
            'tanggal_mulai' => ['required', 'date'],
            'tanggal_selesai' => ['required', 'date', 'after_or_equal:tanggal_mulai'],
        ]);
        Pemira::create([...$data, 'hasil_diumumkan' => false]);
        $akun->catatLog('Pemira', 'Membuat Jadwal Pemira', "Pemira \"{$data['nama']}\" ditambahkan.");

        return back()->with('success', 'Jadwal Pemira berhasil dibuat.');
    }

    public function storeKandidat(Request $request, Pemira $pemira)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'nomor_urut' => ['required', 'integer', 'min:1'],
            'nama' => ['required', 'string', 'max:180'],
            'visi' => ['required', 'string'],
            'misi' => ['required', 'string'],
            'foto' => ImageUploadService::imageRules(false, 2048),
        ], ImageUploadService::validationMessages('foto', 2));

        $foto = $request->hasFile('foto') ? ImageUploadService::upload($request->file('foto'), 'kandidat') : null;
        Kandidat::create(['pemira_id' => $pemira->id, ...$data, 'foto' => $foto, 'perolehan_suara' => 0]);
        $akun->catatLog('Pemira', 'Menambah Kandidat', "Kandidat #{$data['nomor_urut']} {$data['nama']} ditambahkan.");

        return back()->with('success', 'Kandidat Pemira berhasil ditambahkan.');
    }

    public function updateSuaraKandidat(Request $request, Kandidat $kandidat)
    {
        $akun = $this->akun($request);
        $data = $request->validate(['perolehan_suara' => ['required', 'integer', 'min:0']]);
        $kandidat->update(['perolehan_suara' => $data['perolehan_suara']]);
        $akun->catatLog('Pemira', 'Memperbarui Perolehan Suara', "Kandidat {$kandidat->nama}: {$data['perolehan_suara']} suara.");

        return back()->with('success', 'Perolehan suara kandidat diperbarui.');
    }

    public function umumkanHasilPemira(Request $request, Pemira $pemira)
    {
        $akun = $this->akun($request);
        if (! $pemira->bolehUmumkanHasil()) {
            return back()->with('error', 'Hasil Pemira belum dapat diumumkan sebelum tanggal selesai Pemira ('.$pemira->tanggal_selesai->format('d M Y').') berlalu.');
        }

        $pemira->update(['hasil_diumumkan' => true]);
        $akun->catatLog('Pemira', 'Mengumumkan Hasil Pemira', "Hasil \"{$pemira->nama}\" resmi dipublikasikan.");

        return back()->with('success', "Hasil \"{$pemira->nama}\" resmi diumumkan di halaman publik!");
    }

    public function aspirasi(Request $request)
    {
        $kategori = (string) $request->query('kategori', '');
        $status = (string) $request->query('status', '');

        $query = Aspirasi::with(['anggota', 'tanggapan.akun'])->orderByDesc('dibuat_pada');
        if ($kategori !== '') {
            $query->where('kategori', $kategori);
        }
        if ($status !== '') {
            $query->where('status', $status);
        }

        return Inertia::render('himasti/Admin/Aspirasi', [
            'aspirasis' => $query->get()->map(fn (Aspirasi $a) => [
                'id' => $a->id,
                'kategori' => $a->kategori,
                'kategori_class' => $a->kategoriBadgeClass(),
                'status' => $a->status,
                'status_class' => $a->statusBadgeClass(),
                'judul' => $a->judul,
                'isi' => $a->isi,
                'pengirim' => $a->namaPengirimAman(),
                'dibuat_pada' => optional($a->dibuat_pada)->format('d M Y, H:i'),
                'tanggapan' => $a->tanggapan->map(fn ($t) => [
                    'id' => $t->id,
                    'isi' => $t->isi,
                    'oleh' => $t->akun?->nama ?? 'MPH',
                    'waktu' => optional($t->dibuat_pada)->format('d M Y H:i'),
                ]),
            ]),
            'filters' => ['kategori' => $kategori, 'status' => $status],
        ]);
    }

    public function tanggapiAspirasi(Request $request, Aspirasi $aspirasi)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'isi' => ['required', 'string', 'max:2500'],
            'status' => ['required', 'in:Baru,Diproses,Selesai'],
        ]);

        TanggapanAspirasi::create([
            'aspirasi_id' => $aspirasi->id,
            'akun_id' => $akun->id,
            'isi' => $data['isi'],
            'dibuat_pada' => Carbon::now(),
        ]);
        $aspirasi->update(['status' => $data['status']]);
        $akun->catatLog('Aspirasi', 'Menanggapi Aspirasi', "Aspirasi \"{$aspirasi->judul}\" ditanggapi & diubah menjadi {$data['status']}.");

        return back()->with('success', 'Tanggapan aspirasi berhasil dikirim.');
    }
}
