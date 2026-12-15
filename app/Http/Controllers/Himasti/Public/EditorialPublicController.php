<?php

namespace App\Http\Controllers\Himasti\Public;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Himasti\Public\Concerns\FormatsPublicContent;
use App\Models\AlbumGaleri;
use App\Models\Berita;
use App\Models\Pemira;
use App\Models\PengaturanSitus;
use App\Models\Prestasi;
use App\Models\Produk;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Menangani halaman publik Berita, Galeri, Store, Prestasi, dan Pemira.
 */
class EditorialPublicController extends Controller
{
    use FormatsPublicContent;

    public function berita(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $query = Berita::with(['divisi', 'penulis'])->where('status', 'Terbit');
        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('judul', 'like', "%{$q}%")->orWhere('isi', 'like', "%{$q}%");
            });
        }
        $paginated = $query->orderByDesc('tanggal_terbit')->paginate(9)->withQueryString();
        $beritas = [
            'data' => collect($paginated->items())->map(fn ($br) => $this->serializeBerita($br))->values(),
            'current_page' => $paginated->currentPage(),
            'last_page' => $paginated->lastPage(),
            'total' => $paginated->total(),
            'prev_page_url' => $paginated->previousPageUrl(),
            'next_page_url' => $paginated->nextPageUrl(),
        ];

        $albums = AlbumGaleri::with(['divisi', 'foto'])->orderByDesc('tanggal_kegiatan')->limit(3)->get()->map(fn ($a) => [
            'id' => $a->id,
            'judul' => $a->judul,
            'divisi_nama' => $a->divisi?->nama,
            'tanggal_kegiatan' => $a->tanggal_kegiatan->format('d M Y'),
            'foto_count' => $a->foto->count(),
            'cover_url' => $a->foto->first()?->image_url,
        ]);

        $allBeritas = Berita::with(['divisi', 'penulis'])
            ->where('status', 'Terbit')
            ->orderByDesc('tanggal_terbit')
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(fn ($br) => $this->serializeBerita($br))
            ->values();

        return Inertia::render('himasti/Public/Berita', [
            'beritas' => $beritas,
            'allBeritas' => $allBeritas,
            'albums' => $albums,
            'q' => $q,
        ]);
    }

    public function beritaDetail(Berita $berita)
    {
        abort_if($berita->status !== 'Terbit', 404);
        $berita->load(['divisi', 'penulis']);
        $lainnya = Berita::where('status', 'Terbit')->whereKeyNot($berita->id)
            ->orderByDesc('tanggal_terbit')->limit(4)->get()
            ->map(fn ($br) => $this->serializeBerita($br));

        return Inertia::render('himasti/Public/BeritaDetail', [
            'berita' => $this->serializeBerita($berita),
            'lainnya' => $lainnya,
        ]);
    }

    public function galeri()
    {
        $albums = AlbumGaleri::with(['divisi', 'foto'])->orderByDesc('tanggal_kegiatan')->orderByDesc('id')->get()->map(fn ($a) => [
            'id' => $a->id,
            'judul' => $a->judul,
            'divisi_nama' => $a->divisi?->nama,
            'tanggal_kegiatan' => $a->tanggal_kegiatan->format('d M Y'),
            'tahun' => $a->tanggal_kegiatan->format('Y'),
            'foto_count' => $a->foto->count(),
            'cover_url' => $a->foto->first()?->image_url,
        ]);

        return Inertia::render('himasti/Public/Galeri', [
            'albums' => $albums,
        ]);
    }

    public function galeriDetail(AlbumGaleri $album)
    {
        $album->load(['divisi', 'foto']);

        return Inertia::render('himasti/Public/GaleriDetail', [
            'album' => [
                'id' => $album->id,
                'judul' => $album->judul,
                'divisi_nama' => $album->divisi?->nama,
                'tanggal_kegiatan' => $album->tanggal_kegiatan->format('d M Y'),
                'foto' => $album->foto->map(fn ($f) => [
                    'id' => $f->id,
                    'image_url' => $f->image_url,
                    'keterangan' => $f->keterangan,
                ]),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $status = (string) $request->query('status', '');
        $site = PengaturanSitus::aktif();
        $produks = Produk::when($status !== '', fn ($q) => $q->where('status', $status))
            ->orderByRaw("CASE WHEN status = 'Tersedia' THEN 0 ELSE 1 END")
            ->orderBy('nama')
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'nama' => $p->nama,
                'deskripsi' => $p->deskripsi,
                'harga' => (int) $p->harga,
                'varian' => $p->varian,
                'status' => $p->status,
                'image_url' => $p->image_url,
                'galeri_urls' => $p->galeriUrls(),
                'wa_url' => $p->tautanWhatsApp($site->no_whatsapp_store),
            ]);

        return Inertia::render('himasti/Public/Store', [
            'produks' => $produks,
            'status' => $status,
            'waStore' => $site->no_whatsapp_store,
        ]);
    }

    public function produkDetail(Produk $produk)
    {
        $site = PengaturanSitus::aktif();

        return Inertia::render('himasti/Public/ProdukDetail', [
            'produk' => [
                'id' => $produk->id,
                'nama' => $produk->nama,
                'deskripsi' => $produk->deskripsi,
                'harga' => (int) $produk->harga,
                'varian' => $produk->varian,
                'status' => $produk->status,
                'image_url' => $produk->image_url,
                'galeri_urls' => $produk->galeriUrls(),
                'wa_url' => $produk->tautanWhatsApp($site->no_whatsapp_store),
            ],
        ]);
    }

    public function prestasi(Request $request)
    {
        $tingkat = (string) $request->query('tingkat', '');
        $tahun = (string) $request->query('tahun', '');
        $q = trim((string) $request->query('q', ''));

        $query = Prestasi::with('anggota')->where('status', 'Disetujui');
        if ($tingkat !== '') {
            $query->where('tingkat', $tingkat);
        }
        if ($tahun !== '' && is_numeric($tahun)) {
            $y = (int) $tahun;
            $query->whereBetween('tanggal', ["{$y}-01-01", "{$y}-12-31"]);
        }
        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('nama_lomba', 'like', "%{$q}%")
                    ->orWhere('nama_mahasiswa', 'like', "%{$q}%")
                    ->orWhere('capaian', 'like', "%{$q}%");
            });
        }

        $totalDisetujui = Prestasi::where('status', 'Disetujui')->count();
        $paginated = $query->orderByDesc('tanggal')->paginate(20)->withQueryString();

        $ringkasanTingkat = Prestasi::where('status', 'Disetujui')
            ->select('tingkat', DB::raw('COUNT(*) as total'))
            ->groupBy('tingkat')
            ->pluck('total', 'tingkat');

        $allApproved = Prestasi::with('anggota')
            ->where('status', 'Disetujui')
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->get();

        $normalizeTingkat = function (?string $t): string {
            $low = strtolower((string) $t);
            if (str_contains($low, 'internasional')) {
                return 'Internasional';
            }
            if (str_contains($low, 'nasional')) {
                return 'Nasional';
            }
            if (str_contains($low, 'regional') || str_contains($low, 'provinsi')) {
                return 'Regional';
            }

            return 'Internal';
        };

        $hallOfFame = $allApproved
            ->groupBy(fn ($pr) => strtolower(trim((string) $pr->nama_lomba)).'|'.strtolower(trim((string) $pr->capaian)).'|'.(optional($pr->tanggal)->format('Y') ?? ''))
            ->map(function ($group) use ($normalizeTingkat) {
                $first = $group->first();
                $names = $group->map(fn ($g) => $g->namaPeraih())->unique()->values()->all();
                $angkatans = $group->map(fn ($g) => $g->anggota?->angkatan)->filter()->unique()->sort()->values()->all();
                $tahun = optional($first->tanggal)->format('Y') ?: '-';
                $isPartisipan = str_contains(strtolower((string) $first->capaian), 'partisipan');

                return [
                    'id' => $first->id,
                    'capaian' => $first->capaian,
                    'nama_lomba' => $first->nama_lomba,
                    'kategori' => $first->kategori ?: 'Lomba',
                    'tingkat_pill' => $normalizeTingkat($first->tingkat),
                    'peraih_label' => implode(', ', array_slice($names, 0, 3)).(count($names) > 3 ? ' dkk.' : ''),
                    'angkatan' => count($angkatans) > 0 ? 'Angkatan '.$angkatans[0] : null,
                    'tahun' => $tahun,
                    'image_url' => $first->publicImageUrl() ?? $group->map(fn ($g) => $g->publicImageUrl())->filter()->first(),
                    'link_bukti' => $first->link_bukti,
                    'is_winner' => ! $isPartisipan,
                    'sort_date' => optional($first->tanggal)->format('Y-m-d') ?? '0000-00-00',
                ];
            })
            ->sortByDesc(fn ($item) => ($item['is_winner'] ? '1' : '0').'_'.$item['sort_date'])
            ->values();

        return Inertia::render('himasti/Public/Prestasi', [
            'prestasis' => [
                'data' => collect($paginated->items())->map(fn ($pr) => [
                    'id' => $pr->id,
                    'nama_peraih' => $pr->namaPeraih(),
                    'nama_lomba' => $pr->nama_lomba,
                    'capaian' => $pr->capaian,
                    'kategori' => $pr->kategori ?: 'Lomba',
                    'penyelenggara' => $pr->penyelenggara,
                    'tingkat' => $pr->tingkat,
                    'tanggal' => optional($pr->tanggal)->format('d M Y'),
                    'image_url' => $pr->publicImageUrl(),
                    'link_bukti' => $pr->link_bukti,
                    'has_bukti_file' => ! empty($pr->bukti),
                ])->values(),
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'total' => $paginated->total(),
                'prev_page_url' => $paginated->previousPageUrl(),
                'next_page_url' => $paginated->nextPageUrl(),
            ],
            'hallOfFame' => $hallOfFame,
            'totalDisetujui' => $totalDisetujui,
            'ringkasanTingkat' => [
                'Internasional' => (int) ($ringkasanTingkat['Internasional'] ?? 0),
                'Nasional' => (int) ($ringkasanTingkat['Nasional'] ?? 0),
                'Regional' => (int) (($ringkasanTingkat['Regional/Provinsi'] ?? 0) + ($ringkasanTingkat['Lokal/Institusi'] ?? 0)),
            ],
            'daftarTahun' => range(2026, 2020),
            'filters' => ['tingkat' => $tingkat, 'tahun' => $tahun, 'q' => $q],
        ]);
    }

    public function prestasiDetail(Prestasi $prestasi)
    {
        abort_if($prestasi->status !== 'Disetujui', 404);
        $prestasi->load('anggota');

        $tahun = optional($prestasi->tanggal)->format('Y') ?: '-';
        $peraih = $prestasi->namaPeraih();
        $penyelenggara = $prestasi->penyelenggara ?: 'Penyelenggara Resmi';
        $tanggalFmt = optional($prestasi->tanggal)->format('d M Y') ?: '-';

        $ringkasanDefault = "{$peraih} meraih capaian {$prestasi->capaian} pada ajang {$prestasi->nama_lomba} yang diselenggarakan oleh {$penyelenggara}.";
        $detailDefault = "Prestasi tingkat {$prestasi->tingkat} pada {$tanggalFmt}. Peraih: {$peraih}".($prestasi->anggota?->angkatan ? " (Angkatan {$prestasi->anggota->angkatan})" : '').'.';

        return Inertia::render('himasti/Public/PrestasiDetail', [
            'prestasi' => [
                'id' => $prestasi->id,
                'judul' => trim(($prestasi->capaian ? $prestasi->capaian.' — ' : '').$prestasi->nama_lomba),
                'nama_lomba' => $prestasi->nama_lomba,
                'capaian' => $prestasi->capaian,
                'kategori' => $prestasi->kategori ?: 'Prestasi',
                'tingkat' => $prestasi->tingkat,
                'tahun' => $tahun,
                'tanggal' => $tanggalFmt,
                'penyelenggara' => $penyelenggara,
                'nama_peraih' => $peraih,
                'angkatan' => $prestasi->anggota?->angkatan ? 'Angkatan '.$prestasi->anggota->angkatan : null,
                'image_url' => $prestasi->publicImageUrl(),
                'link_bukti' => $prestasi->link_bukti,
                'ringkasan' => $prestasi->ringkasan ?: $ringkasanDefault,
                'detail' => $prestasi->detail ?: $detailDefault,
            ],
        ]);
    }

    public function pemira()
    {
        $pemiraList = Pemira::with('kandidat')->orderByDesc('tanggal_mulai')->get()->map(fn ($pm) => [
            'id' => $pm->id,
            'nama' => $pm->nama,
            'tanggal_mulai' => $pm->tanggal_mulai->format('d M Y'),
            'tanggal_selesai' => $pm->tanggal_selesai->format('d M Y'),
            'hasil_diumumkan' => (bool) $pm->hasil_diumumkan,
            'kandidat' => $pm->kandidat->map(fn ($k) => [
                'id' => $k->id,
                'nomor_urut' => $k->nomor_urut,
                'nama' => $k->nama,
                'visi' => $k->visi,
                'misi' => $k->misi,
                'perolehan_suara' => (int) $k->perolehan_suara,
                'image_url' => $k->image_url,
            ]),
        ]);

        return Inertia::render('himasti/Public/Pemira', [
            'pemiraList' => $pemiraList,
        ]);
    }
}
