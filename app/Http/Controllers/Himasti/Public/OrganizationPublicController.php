<?php

namespace App\Http\Controllers\Himasti\Public;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Himasti\Public\Concerns\FormatsPublicContent;
use App\Models\Anggota;
use App\Models\Divisi;
use App\Models\Pengurus;
use App\Models\Periode;
use App\Models\ProgramKerja;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Menangani halaman publik Tentang, Anggota & Alumni, serta Profil Divisi/BPH.
 */
class OrganizationPublicController extends Controller
{
    use FormatsPublicContent;

    public function tentang(Request $request)
    {
        $periodeAktif = Periode::where('aktif', true)->orderBy('id')->first();

        // Deduplikasi periode berdasarkan nama (mengutamakan yang aktif / paling banyak data)
        $semuaPeriodeRaw = Periode::withCount(['divisi', 'pengurus'])
            ->orderByDesc('aktif')
            ->orderByDesc('tahun_mulai')
            ->orderByDesc('divisi_count')
            ->orderByDesc('pengurus_count')
            ->orderBy('id')
            ->get();

        $semuaPeriode = $semuaPeriodeRaw
            ->unique(fn ($p) => strtolower(trim((string) $p->nama)))
            ->sortByDesc('tahun_mulai')
            ->values();

        $selectedPeriodeId = (int) $request->query('periode', $periodeAktif?->id ?? ($semuaPeriode->first()?->id ?? 0));
        $periodeTampil = Periode::find($selectedPeriodeId) ?? $periodeAktif ?? $semuaPeriode->first();

        $pengurus = $periodeTampil
            ? Pengurus::with('divisi')->where('periode_id', $periodeTampil->id)->orderBy('urutan')->orderBy('id')->get()->map(fn ($pg) => [
                'id' => $pg->id,
                'nama' => $pg->nama,
                'jabatan' => $pg->jabatan,
                'divisi_nama' => $pg->divisi?->nama ?? 'Inti / BPH & MPH',
                'is_inti' => $pg->divisi === null,
                'is_mph' => stripos((string) $pg->jabatan, 'MPH') !== false || stripos((string) $pg->jabatan, 'Majelis') !== false,
                'image_url' => $pg->image_url,
            ])
            : collect();

        $divisiOrder = ['pendidikan', 'riset', 'kominfo', 'komunikasi', 'humas', 'hubungan', 'minat', 'dana'];
        $divisiList = $periodeTampil
            ? Divisi::with(['programKerja' => fn ($q) => $q->orderByDesc('tanggal_mulai')->orderByDesc('id')])
                ->withCount(['pengurus', 'programKerja'])
                ->where('periode_id', $periodeTampil->id)
                ->orderBy('id')
                ->get()
                ->reject(fn ($d) => str_contains(strtolower((string) $d->nama), 'kaderisasi'))
                ->sortBy(function ($d) use ($divisiOrder) {
                    $low = strtolower((string) $d->nama);
                    foreach ($divisiOrder as $idx => $kw) {
                        if (str_contains($low, $kw)) {
                            return $idx;
                        }
                    }

                    return 99;
                })
                ->values()
                ->map(fn ($d) => [
                    'id' => $d->id,
                    'nama' => $this->normalizeDivisiLabel($d->nama),
                    'deskripsi' => $d->deskripsi,
                    'pengelola_akademik' => (bool) $d->pengelola_akademik,
                    'pengurus_count' => $d->pengurus_count,
                    'program_kerja_count' => $d->program_kerja_count,
                    'image_url' => $d->image_url,
                    'program_kerja_terbaru' => $d->programKerja->take(3)->map(fn ($pk) => [
                        'id' => $pk->id,
                        'nama' => $pk->nama,
                        'status' => $pk->status,
                    ])->values(),
                ])
            : collect();

        $arsipPeriode = $semuaPeriode->map(function ($p) {
            $ketua = Pengurus::where('periode_id', $p->id)
                ->whereNull('divisi_id')
                ->orderBy('urutan')
                ->orderBy('id')
                ->first();

            $divisiCount = Divisi::where('periode_id', $p->id)
                ->whereRaw('LOWER(nama) NOT LIKE ?', ['%kaderisasi%'])
                ->count();

            return [
                'id' => $p->id,
                'nama' => $p->nama,
                'aktif' => (bool) $p->aktif,
                'ketua_nama' => $ketua?->nama ?? 'Pengurus HIMASTI',
                'divisi_count' => $divisiCount,
            ];
        })->values();

        // Tugas 2: Daftar Anggota Publik dengan filter status (Aktif, Tidak Aktif, Alumni)
        $statusFilter = $request->query('status_anggota', '');
        $anggotaQuery = Anggota::with('kelas')->orderByDesc('angkatan')->orderBy('nama');
        if (in_array($statusFilter, Anggota::STATUS_LIST, true)) {
            $anggotaQuery->where('status', $statusFilter);
        }
        $anggotaList = $anggotaQuery->get()->map(fn ($a) => [
            'id' => $a->id,
            'nama' => $a->nama,
            'angkatan' => $a->angkatan,
            'kelas' => $a->kelas?->kode,
            'status' => $a->status ?? Anggota::STATUS_AKTIF,
            'bio' => $a->bio,
            'image_url' => $a->image_url,
        ]);

        $ringkasanAnggota = [
            'total' => Anggota::count(),
            'Aktif' => Anggota::where('status', Anggota::STATUS_AKTIF)->count(),
            'Tidak Aktif' => Anggota::where('status', Anggota::STATUS_TIDAK_AKTIF)->count(),
            'Alumni' => Anggota::where('status', Anggota::STATUS_ALUMNI)->count(),
        ];

        $periodeSebelumnya = Periode::where('aktif', false)->orderByDesc('tahun_mulai')->first();

        $lpjList = ProgramKerja::with(['divisi.periode'])
            ->whereNotNull('file_lpj')
            ->where('file_lpj', '!=', '')
            ->orderByDesc('tanggal_selesai')
            ->limit(6)
            ->get()
            ->map(fn ($pk) => [
                'id' => $pk->id,
                'nama' => $pk->nama,
                'divisi_nama' => $pk->divisi?->nama ?? 'HIMASTI',
                'periode_nama' => $pk->divisi?->periode?->nama ?? ($periodeSebelumnya?->nama ?? 'Arsip'),
                'tanggal_selesai' => optional($pk->tanggal_selesai)->format('d M Y'),
                'image_url' => $pk->image_url,
            ])
            ->values();

        return Inertia::render('himasti/Public/Tentang', [
            'semuaPeriode' => $arsipPeriode,
            'periodeTampil' => $periodeTampil ? ['id' => $periodeTampil->id, 'nama' => $periodeTampil->nama, 'aktif' => (bool) $periodeTampil->aktif] : null,
            'periodeSebelumnya' => $periodeSebelumnya ? ['id' => $periodeSebelumnya->id, 'nama' => $periodeSebelumnya->nama] : null,
            'lpjList' => $lpjList,
            'pengurus' => $pengurus,
            'divisiList' => $divisiList,
            'anggotaList' => $anggotaList,
            'ringkasanAnggota' => $ringkasanAnggota,
            'statusFilter' => $statusFilter,
            'statusOptions' => Anggota::STATUS_LIST,
        ]);
    }

    public function anggotaAlumni(Request $request)
    {
        $statusFilter = $request->query('status_anggota', '');
        $anggotaQuery = Anggota::with('kelas')->orderByDesc('angkatan')->orderBy('nama');
        if (in_array($statusFilter, Anggota::STATUS_LIST, true)) {
            $anggotaQuery->where('status', $statusFilter);
        }

        $anggotaList = $anggotaQuery->get()->map(fn ($a) => [
            'id' => $a->id,
            'nama' => $a->nama,
            'angkatan' => $a->angkatan,
            'kelas' => $a->kelas?->kode,
            'status' => $a->status ?? Anggota::STATUS_AKTIF,
            'bio' => $a->bio,
            'image_url' => $a->image_url,
        ]);

        $ringkasanAnggota = [
            'total' => Anggota::count(),
            'Aktif' => Anggota::where('status', Anggota::STATUS_AKTIF)->count(),
            'Tidak Aktif' => Anggota::where('status', Anggota::STATUS_TIDAK_AKTIF)->count(),
            'Alumni' => Anggota::where('status', Anggota::STATUS_ALUMNI)->count(),
        ];

        return Inertia::render('himasti/Public/AnggotaAlumni', [
            'anggotaList' => $anggotaList,
            'ringkasanAnggota' => $ringkasanAnggota,
            'statusFilter' => $statusFilter,
            'statusOptions' => Anggota::STATUS_LIST,
        ]);
    }

    public function divisiBph()
    {
        $periodeAktif = Periode::where('aktif', true)->orderBy('id')->first();

        $bphPengurus = $periodeAktif
            ? Pengurus::where('periode_id', $periodeAktif->id)
                ->whereNull('divisi_id')
                ->orderBy('urutan')
                ->orderBy('id')
                ->get()
                ->filter(fn ($pg) => stripos((string) $pg->jabatan, 'MPH') === false && stripos((string) $pg->jabatan, 'Majelis') === false)
                ->values()
            : collect();

        $kaderisasiDiv = $periodeAktif
            ? Divisi::where('periode_id', $periodeAktif->id)
                ->whereRaw('LOWER(nama) LIKE ?', ['%kaderisasi%'])
                ->first()
            : null;

        $prokers = $kaderisasiDiv
            ? ProgramKerja::where('divisi_id', $kaderisasiDiv->id)->orderByDesc('tanggal_mulai')->get()
            : ProgramKerja::orderByDesc('tanggal_mulai')->limit(4)->get();

        $meta = $this->divisiFigmaMeta('Badan Pengurus Harian');
        $kepala = $bphPengurus->first()?->nama;
        $wakil = $bphPengurus->skip(1)->first()?->nama;

        return Inertia::render('himasti/Public/DivisiDetail', [
            'divisi' => [
                'id' => 'bph',
                'nama' => 'Badan Pengurus Harian',
                'deskripsi' => 'Memimpin dan mengoordinasikan seluruh kegiatan himpunan.',
                'periode_id' => $periodeAktif?->id,
                'periode_nama' => $periodeAktif?->nama,
                'kepala' => $kepala,
                'wakil' => $wakil,
                'fungsi_tujuan' => $meta['fungsi'],
                'bagian_divisi' => $meta['bagian'],
                'pengurus' => $bphPengurus->map(fn ($pg) => [
                    'id' => $pg->id,
                    'nama' => $pg->nama,
                    'jabatan' => $pg->jabatan,
                    'image_url' => $pg->image_url,
                ])->values(),
                'program_kerja' => $prokers->map(fn ($pk) => [
                    'id' => $pk->id,
                    'nama' => $pk->nama,
                    'deskripsi' => $pk->deskripsi,
                    'penanggung_jawab' => $pk->penanggung_jawab,
                    'status' => $pk->status,
                    'tanggal_mulai' => optional($pk->tanggal_mulai)->format('M Y'),
                    'image_url' => $pk->image_url,
                ])->values(),
            ],
            'divisiLain' => $this->buildSevenDivisiLinks($periodeAktif?->id, 'bph'),
        ]);
    }

    public function divisiDetail(Divisi $divisi)
    {
        $divisi->load(['periode', 'pengurus' => fn ($q) => $q->orderBy('urutan')->orderBy('id'), 'programKerja' => fn ($q) => $q->orderByDesc('tanggal_mulai')]);
        $displayName = $this->normalizeDivisiLabel($divisi->nama);
        $meta = $this->divisiFigmaMeta($displayName);

        $kepala = $divisi->pengurus->first()?->nama;
        $wakil = $divisi->pengurus->skip(1)->first()?->nama;

        return Inertia::render('himasti/Public/DivisiDetail', [
            'divisi' => [
                'id' => $divisi->id,
                'nama' => $displayName,
                'deskripsi' => $divisi->deskripsi ?: $meta['subtitle'],
                'periode_id' => $divisi->periode_id,
                'periode_nama' => $divisi->periode?->nama,
                'pengelola_akademik' => (bool) $divisi->pengelola_akademik,
                'image_url' => $divisi->image_url,
                'kepala' => $kepala,
                'wakil' => $wakil,
                'fungsi_tujuan' => $meta['fungsi'],
                'bagian_divisi' => $meta['bagian'],
                'pengurus' => $divisi->pengurus->map(fn ($pg) => [
                    'id' => $pg->id,
                    'nama' => $pg->nama,
                    'jabatan' => $pg->jabatan,
                    'image_url' => $pg->image_url,
                ])->values(),
                'program_kerja' => $divisi->programKerja->map(fn ($pk) => [
                    'id' => $pk->id,
                    'nama' => $pk->nama,
                    'deskripsi' => $pk->deskripsi,
                    'penanggung_jawab' => $pk->penanggung_jawab,
                    'status' => $pk->status,
                    'tanggal_mulai' => optional($pk->tanggal_mulai)->format('M Y'),
                    'image_url' => $pk->image_url,
                ])->values(),
            ],
            'divisiLain' => $this->buildSevenDivisiLinks($divisi->periode_id, (string) $divisi->id),
        ]);
    }
}
