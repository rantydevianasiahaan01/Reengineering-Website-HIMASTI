<?php

namespace App\Http\Controllers\Himasti\Public;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Himasti\Public\Concerns\FormatsPublicContent;
use App\Models\BannerBeranda;
use App\Models\Berita;
use App\Models\Divisi;
use App\Models\EventKegiatan;
use App\Models\MitraPartner;
use App\Models\Pengurus;
use App\Models\Periode;
use App\Models\Prestasi;
use App\Models\ProgramKerja;
use Illuminate\Support\Carbon;
use Inertia\Inertia;

/**
 * Menangani halaman Beranda publik HIMASTI IT Del.
 */
class HomePublicController extends Controller
{
    use FormatsPublicContent;

    public function beranda()
    {
        $today = Carbon::today()->toDateString();

        $banners = BannerBeranda::where('tampil_mulai', '<=', $today)
            ->where('tampil_sampai', '>=', $today)
            ->orderBy('urutan')
            ->get()
            ->map(fn ($b) => [
                'id' => $b->id,
                'judul' => $b->judul,
                'tautan' => $b->tautan,
                'tampil_sampai' => $b->tampil_sampai->format('d M Y'),
                'image_url' => $b->image_url,
            ]);

        $eventsQuery = EventKegiatan::with('divisi')
            ->where('status', 'Terbit')
            ->where('tanggal', '>=', $today)
            ->orderBy('tanggal')
            ->limit(8)
            ->get();

        if ($eventsQuery->count() < 4) {
            $excludeIds = $eventsQuery->pluck('id')->all();
            $extraEvents = EventKegiatan::with('divisi')
                ->where('status', 'Terbit')
                ->whereNotIn('id', $excludeIds)
                ->orderByDesc('tanggal')
                ->limit(8 - $eventsQuery->count())
                ->get();
            $eventsQuery = $eventsQuery->concat($extraEvents);
        }

        $eventsTerdekat = $eventsQuery->map(fn ($ev) => $this->serializeEvent($ev))->values();

        $beritaTerbaru = Berita::with(['divisi', 'penulis'])
            ->where('status', 'Terbit')
            ->orderByDesc('tanggal_terbit')
            ->limit(6)
            ->get()
            ->map(fn ($br) => $this->serializeBerita($br));

        $periodeAktif = Periode::where('aktif', true)->first();

        $divisiOrder = ['pendidikan', 'riset', 'kominfo', 'komunikasi', 'humas', 'hubungan', 'minat', 'dana'];
        $rawDivisi = ($periodeAktif
            ? Divisi::withCount(['pengurus', 'programKerja'])->where('periode_id', $periodeAktif->id)->orderBy('id')->get()
            : Divisi::withCount(['pengurus', 'programKerja'])->orderBy('id')->get()
        )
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
            ->values();

        $divisiList = $rawDivisi->map(fn ($d) => [
            'id' => $d->id,
            'href' => "/divisi/{$d->id}",
            'nama' => $this->normalizeDivisiLabel($d->nama),
            'deskripsi' => $d->deskripsi,
            'pengurus_count' => $d->pengurus_count,
            'program_kerja_count' => $d->program_kerja_count,
            'image_url' => $d->image_url,
        ])->values();

        $ketuaPengurus = $periodeAktif
            ? Pengurus::where('periode_id', $periodeAktif->id)
                ->whereNull('divisi_id')
                ->orderBy('urutan')
                ->first()
            : null;

        $stats = [
            'divisi' => $periodeAktif ? Divisi::where('periode_id', $periodeAktif->id)->count() : Divisi::count(),
            'proker' => ProgramKerja::count(),
            'event' => EventKegiatan::where('status', 'Terbit')->count(),
            'prestasi' => Prestasi::where('status', 'Disetujui')->count(),
        ];

        $prestasiTerbaru = Prestasi::with('anggota')
            ->where('status', 'Disetujui')
            ->orderByDesc('tanggal')
            ->limit(4)
            ->get()
            ->map(fn ($pr) => [
                'id' => $pr->id,
                'nama_lomba' => $pr->nama_lomba,
                'capaian' => $pr->capaian,
                'tingkat' => $pr->tingkat,
                'tanggal' => optional($pr->tanggal)->format('d M Y'),
                'nama_peraih' => $pr->namaPeraih(),
                'link_bukti' => $pr->link_bukti,
            ]);

        $mitraList = MitraPartner::where('aktif', true)
            ->orderBy('urutan')
            ->orderBy('id')
            ->get()
            ->map(fn ($m) => [
                'id' => $m->id,
                'nama_instansi' => $m->nama_instansi,
                'kategori' => $m->kategori,
                'image_url' => $m->image_url,
            ])
            ->values();

        return Inertia::render('himasti/Public/Beranda', [
            'banners' => $banners,
            'divisiList' => $divisiList,
            'ketuaHimpunan' => $ketuaPengurus ? [
                'nama' => $ketuaPengurus->nama,
                'jabatan' => $ketuaPengurus->jabatan,
                'image_url' => $ketuaPengurus->image_url,
            ] : null,
            'eventsTerdekat' => $eventsTerdekat,
            'beritaTerbaru' => $beritaTerbaru,
            'periodeAktif' => $periodeAktif ? ['id' => $periodeAktif->id, 'nama' => $periodeAktif->nama] : null,
            'stats' => $stats,
            'prestasiTerbaru' => $prestasiTerbaru,
            'mitraList' => $mitraList,
        ]);
    }
}
