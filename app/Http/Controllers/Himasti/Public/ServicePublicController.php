<?php

namespace App\Http\Controllers\Himasti\Public;

use App\Http\Controllers\Controller;
use App\Models\Aspirasi;
use App\Models\BankSoal;
use App\Models\Divisi;
use App\Models\EventKegiatan;
use App\Models\KalenderAkademik;
use App\Models\Kelas;
use App\Models\KerjaSama;
use App\Models\MitraPartner;
use App\Models\PembayaranKasKelas;
use App\Models\Periode;
use App\Models\PeriodeKas;
use App\Models\PeriodeOprec;
use App\Models\TransaksiKeuangan;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Inertia\Inertia;

/**
 * Menangani halaman layanan publik: Kalender, Keuangan, Oprec, Aspirasi, Akademik, Kontak & Kerja Sama.
 */
class ServicePublicController extends Controller
{
    public function kalender(Request $request)
    {
        $mode = $request->query('mode', 'bulan') === 'minggu' ? 'minggu' : 'bulan';
        $refDate = $request->filled('tanggal') ? Carbon::parse($request->query('tanggal')) : Carbon::today();

        if ($mode === 'minggu') {
            $start = $refDate->copy()->startOfWeek(Carbon::MONDAY);
            $end = $refDate->copy()->endOfWeek(Carbon::SUNDAY);
            $prev = $refDate->copy()->subWeek()->toDateString();
            $next = $refDate->copy()->addWeek()->toDateString();
            $labelPeriode = $start->format('d M').' – '.$end->format('d M Y');
        } else {
            $start = $refDate->copy()->startOfMonth();
            $end = $refDate->copy()->endOfMonth();
            $prev = $refDate->copy()->subMonth()->toDateString();
            $next = $refDate->copy()->addMonth()->toDateString();
            $labelPeriode = $refDate->translatedFormat('F Y');
        }

        $gridStart = $mode === 'minggu' ? $start->copy() : $start->copy()->startOfWeek(Carbon::MONDAY);
        $gridEnd = $mode === 'minggu' ? $end->copy() : $end->copy()->endOfWeek(Carbon::SUNDAY);

        $agendas = KalenderAkademik::where('tanggal_selesai', '>=', $gridStart->toDateString())
            ->where('tanggal_mulai', '<=', $gridEnd->toDateString())
            ->orderBy('tanggal_mulai')
            ->get();

        $events = EventKegiatan::where('status', 'Terbit')
            ->whereBetween('tanggal', [$gridStart->toDateString(), $gridEnd->toDateString()])
            ->orderBy('tanggal')
            ->get();

        $cells = [];
        $cursor = $gridStart->copy();
        while ($cursor->lte($gridEnd)) {
            $curStr = $cursor->toDateString();
            $cells[] = [
                'date' => $curStr,
                'day' => (int) $cursor->format('j'),
                'isToday' => $cursor->isToday(),
                'outOfMonth' => $mode === 'bulan' && $cursor->month !== $refDate->month,
                'agendas' => $agendas->filter(fn ($a) => $curStr >= $a->tanggal_mulai->toDateString() && $curStr <= $a->tanggal_selesai->toDateString())
                    ->map(fn ($a) => ['id' => $a->id, 'judul' => $a->judul, 'jenis' => $a->jenis])->values(),
                'events' => $events->filter(fn ($e) => $e->tanggal->toDateString() === $curStr)
                    ->map(fn ($e) => ['id' => $e->id, 'judul' => $e->judul])->values(),
            ];
            $cursor->addDay();
        }

        $semuaAgenda = KalenderAkademik::orderBy('tanggal_mulai')->get()->map(fn ($a) => [
            'id' => $a->id,
            'judul' => $a->judul,
            'jenis' => $a->jenis,
            'tanggal_mulai' => $a->tanggal_mulai->format('d M Y'),
            'tanggal_selesai' => $a->tanggal_selesai->format('d M Y'),
            'sama' => $a->tanggal_mulai->eq($a->tanggal_selesai),
            'keterangan' => $a->keterangan,
        ]);

        return Inertia::render('himasti/Public/Kalender', [
            'mode' => $mode,
            'refDate' => $refDate->toDateString(),
            'prevDate' => $prev,
            'nextDate' => $next,
            'labelPeriode' => $labelPeriode,
            'cells' => $cells,
            'semuaAgenda' => $semuaAgenda,
        ]);
    }

    public function keuangan(Request $request)
    {
        $bulanFilter = $request->query('bulan', '');
        $tahunFilter = (int) $request->query('tahun', (int) date('Y'));

        // Filter ringkasan & transaksi (opsional per bulan)
        $trxQuery = TransaksiKeuangan::query()->orderByDesc('tanggal')->orderByDesc('id');
        if ($bulanFilter !== '' && preg_match('/^(\d{4})-(\d{2})$/', $bulanFilter, $m)) {
            $start = Carbon::createFromDate((int) $m[1], (int) $m[2], 1)->startOfMonth()->toDateString();
            $end = Carbon::createFromDate((int) $m[1], (int) $m[2], 1)->endOfMonth()->toDateString();
            $trxQuery->whereBetween('tanggal', [$start, $end]);
        }

        $totalPemasukan = (int) (clone $trxQuery)->where('jenis', 'Pemasukan')->sum('nominal');
        $totalPengeluaran = (int) (clone $trxQuery)->where('jenis', 'Pengeluaran')->sum('nominal');
        $saldo = $totalPemasukan - $totalPengeluaran;

        // Riwayat transaksi ringkas (TANPA bukti/nota internal & TANPA data pribadi)
        $paginated = $trxQuery->paginate(12)->withQueryString();
        $transaksis = [
            'data' => collect($paginated->items())->map(fn ($t) => [
                'id' => $t->id,
                'tanggal' => $t->tanggal->format('d M Y'),
                'jenis' => $t->jenis,
                'kategori' => $t->kategori,
                'nominal' => (int) $t->nominal,
                'keterangan' => $t->keterangan ?: '-',
            ])->values(),
            'current_page' => $paginated->currentPage(),
            'last_page' => $paginated->lastPage(),
            'total' => $paginated->total(),
            'prev_page_url' => $paginated->previousPageUrl(),
            'next_page_url' => $paginated->nextPageUrl(),
        ];

        // Uang Kas per Kelas
        $kelasAktif = Kelas::where('aktif', true)->orderBy('urutan')->orderBy('kode')->get();
        $periodeKasList = PeriodeKas::orderByDesc('tahun')->orderByDesc('bulan')->get();
        $selectedPeriodeId = (int) $request->query('periode_kas_id', $periodeKasList->first()?->id ?? 0);
        $selectedPeriode = $periodeKasList->firstWhere('id', $selectedPeriodeId) ?? $periodeKasList->first();

        $statusPerKelas = collect();
        $sudahBayarCount = 0;
        if ($selectedPeriode) {
            $bayarMap = PembayaranKasKelas::where('periode_kas_id', $selectedPeriode->id)
                ->get()->keyBy('kelas_id');

            $statusPerKelas = $kelasAktif->map(function ($k) use ($bayarMap, $selectedPeriode) {
                $row = $bayarMap->get($k->id);
                $isPaid = $row && $row->status === PembayaranKasKelas::STATUS_SUDAH;

                return [
                    'kelas_id' => $k->id,
                    'kode' => $k->kode,
                    'nama' => $k->nama,
                    'status' => $isPaid ? PembayaranKasKelas::STATUS_SUDAH : PembayaranKasKelas::STATUS_BELUM,
                    'tanggal_bayar' => $isPaid && $row->tanggal_bayar ? $row->tanggal_bayar->format('d M Y') : null,
                    'nominal' => $isPaid ? (int) $row->nominal : (int) $selectedPeriode->nominal_per_kelas,
                ];
            });
            $sudahBayarCount = $statusPerKelas->where('status', PembayaranKasKelas::STATUS_SUDAH)->count();
        }

        // Matriks Kelas x Bulan (tahun berjalan / terbaru)
        $periodeMatriks = PeriodeKas::where('tahun', $tahunFilter)->orderBy('bulan')->get();
        if ($periodeMatriks->isEmpty() && $periodeKasList->isNotEmpty()) {
            $tahunFilter = (int) $periodeKasList->first()->tahun;
            $periodeMatriks = PeriodeKas::where('tahun', $tahunFilter)->orderBy('bulan')->get();
        }
        $allBayarMatriks = PembayaranKasKelas::whereIn('periode_kas_id', $periodeMatriks->pluck('id'))->get();
        $matriksRows = $kelasAktif->map(function ($k) use ($periodeMatriks, $allBayarMatriks) {
            $sel = [];
            foreach ($periodeMatriks as $pm) {
                $r = $allBayarMatriks->first(fn ($b) => $b->periode_kas_id === $pm->id && $b->kelas_id === $k->id);
                $sel[$pm->id] = ($r && $r->status === PembayaranKasKelas::STATUS_SUDAH)
                    ? PembayaranKasKelas::STATUS_SUDAH
                    : PembayaranKasKelas::STATUS_BELUM;
            }

            return [
                'kelas_id' => $k->id,
                'kode' => $k->kode,
                'sel' => $sel,
            ];
        });

        $availableYears = PeriodeKas::select('tahun')->distinct()->orderByDesc('tahun')->pluck('tahun')->values();

        return Inertia::render('himasti/Public/Keuangan', [
            'ringkasan' => [
                'total_pemasukan' => $totalPemasukan,
                'total_pengeluaran' => $totalPengeluaran,
                'saldo' => $saldo,
            ],
            'transaksis' => $transaksis,
            'bulanFilter' => $bulanFilter,
            'periodeKasList' => $periodeKasList->map(fn ($p) => [
                'id' => $p->id,
                'nama' => $p->nama,
                'bulan' => $p->bulan,
                'tahun' => $p->tahun,
                'nominal_per_kelas' => (int) $p->nominal_per_kelas,
                'tenggat_bayar' => $p->tenggat_bayar?->format('d M Y'),
            ]),
            'selectedPeriode' => $selectedPeriode ? [
                'id' => $selectedPeriode->id,
                'nama' => $selectedPeriode->nama,
                'nominal_per_kelas' => (int) $selectedPeriode->nominal_per_kelas,
                'tenggat_bayar' => $selectedPeriode->tenggat_bayar?->format('d M Y'),
            ] : null,
            'statusPerKelas' => $statusPerKelas->values(),
            'sudahBayarCount' => $sudahBayarCount,
            'totalKelasAktif' => $kelasAktif->count(),
            'matriks' => [
                'tahun' => $tahunFilter,
                'available_years' => $availableYears,
                'columns' => $periodeMatriks->map(fn ($p) => ['id' => $p->id, 'nama' => $p->nama, 'bulan_singkat' => substr(PeriodeKas::NAMA_BULAN[$p->bulan] ?? '', 0, 3)])->values(),
                'rows' => $matriksRows->values(),
            ],
        ]);
    }

    public function oprec()
    {
        $periodeOprecAktif = PeriodeOprec::with('periode')->orderByDesc('tanggal_buka')->first();
        $periodeAktif = Periode::where('aktif', true)->first();
        $divisiList = Divisi::when($periodeAktif, fn ($q) => $q->where('periode_id', $periodeAktif->id))
            ->orderBy('nama')->get()->map(fn ($d) => [
                'id' => $d->id,
                'nama' => $d->nama,
                'deskripsi' => $d->deskripsi,
                'image_url' => $d->image_url,
            ]);

        return Inertia::render('himasti/Public/Oprec', [
            'periodeOprecAktif' => $periodeOprecAktif ? [
                'id' => $periodeOprecAktif->id,
                'nama' => $periodeOprecAktif->nama,
                'tanggal_buka' => $periodeOprecAktif->tanggal_buka->format('d M Y'),
                'tanggal_tutup' => $periodeOprecAktif->tanggal_tutup->format('d M Y'),
                'sedang_dibuka' => $periodeOprecAktif->sedangDibuka(),
            ] : null,
            'periodeAktifNama' => $periodeAktif?->nama,
            'divisiList' => $divisiList,
        ]);
    }

    public function aspirasi()
    {
        $rows = Aspirasi::with('tanggapan')
            ->orderByDesc('dibuat_pada')
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        $totalMasuk = Aspirasi::count();
        $totalDitindaklanjuti = Aspirasi::where('status', 'Selesai')->count();

        $rekap = $rows->map(function ($a) {
            $statusLabel = match ($a->status) {
                'Selesai' => 'Ditindaklanjuti',
                'Diproses' => 'Diproses',
                default => 'Diterima',
            };

            $lastReply = $a->tanggapan->last()?->isi;
            $tindakLanjut = $lastReply ?: match ($a->status) {
                'Selesai' => 'Sudah ditindaklanjuti oleh MPH bersama pengurus terkait.',
                'Diproses' => 'Sedang dibahas dalam forum koordinasi MPH dan pengurus.',
                default => 'Aspirasi telah diterima dan menunggu peninjauan MPH.',
            };

            return [
                'id' => $a->id,
                'kode' => $a->nomor,
                'kategori' => $a->kategori,
                'judul' => $a->judul,
                'status' => $statusLabel,
                'tindak_lanjut' => $tindakLanjut,
            ];
        })->values();

        return Inertia::render('himasti/Public/Aspirasi', [
            'rekap' => $rekap,
            'ringkasan' => [
                'total_masuk' => $totalMasuk,
                'total_ditindaklanjuti' => $totalDitindaklanjuti,
                'rata_respons_hari' => 2,
            ],
        ]);
    }

    public function akademik()
    {
        $bankSoalRows = collect($this->buildBankSoalCatalog())->map(fn ($c) => [
            'slug' => $c['slug'],
            'mata_kuliah' => $c['mata_kuliah'],
            'semester' => $c['semester'],
            'tersedia' => $c['tersedia'],
            'jumlah_file' => $c['jumlah_file'],
            'diperbarui' => $c['diperbarui'],
            'download_id' => $c['download_id'],
        ])->values();

        // Kalender Informatika bulan berjalan (gabungan agenda akademik & kegiatan HIMASTI)
        $refDate = Carbon::today();
        $gridStart = $refDate->copy()->startOfMonth()->startOfWeek(Carbon::MONDAY);
        $gridEnd = $refDate->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);

        $agendas = KalenderAkademik::whereDate('tanggal_selesai', '>=', $gridStart->toDateString())
            ->whereDate('tanggal_mulai', '<=', $gridEnd->toDateString())
            ->orderBy('tanggal_mulai')
            ->get();

        $events = EventKegiatan::where('status', 'Terbit')
            ->whereBetween('tanggal', [$gridStart->toDateString(), $gridEnd->toDateString()])
            ->orderBy('tanggal')
            ->get();

        $cells = [];
        $cursor = $gridStart->copy();
        while ($cursor->lte($gridEnd)) {
            $curStr = $cursor->toDateString();
            $outOfMonth = $cursor->month !== $refDate->month;
            $items = [];
            if (! $outOfMonth) {
                foreach ($agendas as $a) {
                    if ($curStr >= $a->tanggal_mulai->toDateString() && $curStr <= $a->tanggal_selesai->toDateString()) {
                        $items[] = [
                            'id' => 'ag-'.$a->id,
                            'label' => Str::limit($a->judul, 24),
                            'jenis' => 'akademik',
                            'href' => '/kalender',
                        ];
                    }
                }
                foreach ($events as $ev) {
                    if ($ev->tanggal->toDateString() === $curStr) {
                        $isBesar = str_contains(strtolower($ev->judul), 'dies') || str_contains(strtolower($ev->judul), 'makrab') || str_contains(strtolower($ev->judul), 'cup') || str_contains(strtolower($ev->judul), 'seminar nasional');
                        $items[] = [
                            'id' => 'ev-'.$ev->id,
                            'label' => Str::limit($ev->judul, 24),
                            'jenis' => $isBesar ? 'besar' : 'kegiatan',
                            'href' => '/event/'.$ev->id,
                        ];
                    }
                }
            }
            $cells[] = [
                'date' => $curStr,
                'day' => (int) $cursor->format('j'),
                'outOfMonth' => $outOfMonth,
                'items' => $items,
            ];
            $cursor->addDay();
        }

        return Inertia::render('himasti/Public/Akademik', [
            'bankSoalRows' => $bankSoalRows,
            'kalenderLabel' => $refDate->translatedFormat('F Y'),
            'kalenderCells' => $cells,
        ]);
    }

    public function bankSoalDetail(string $slug)
    {
        $catalog = collect($this->buildBankSoalCatalog());
        $course = $catalog->firstWhere('slug', $slug);
        abort_if(! $course, 404);

        return Inertia::render('himasti/Public/BankSoalDetail', [
            'course' => $course,
        ]);
    }

    private function buildBankSoalCatalog(): array
    {
        $approved = BankSoal::where('status', 'Disetujui')
            ->orderByDesc('tahun')
            ->orderByDesc('updated_at')
            ->get()
            ->groupBy(fn ($b) => strtolower(trim((string) $b->mata_kuliah)));

        $defaultCourses = [
            ['mata_kuliah' => 'Algoritma & Pemrograman', 'semester' => 1, 'tersedia' => 'UTS · UAS · Kuis'],
            ['mata_kuliah' => 'Struktur Data', 'semester' => 2, 'tersedia' => 'UTS · UAS'],
            ['mata_kuliah' => 'Basis Data', 'semester' => 3, 'tersedia' => 'UTS · UAS · Praktikum'],
            ['mata_kuliah' => 'Sistem Operasi', 'semester' => 3, 'tersedia' => 'UTS · UAS'],
            ['mata_kuliah' => 'Jaringan Komputer', 'semester' => 4, 'tersedia' => 'UTS · UAS'],
            ['mata_kuliah' => 'Rekayasa Perangkat Lunak', 'semester' => 4, 'tersedia' => 'UTS · UAS · Tugas'],
            ['mata_kuliah' => 'Kecerdasan Buatan', 'semester' => 5, 'tersedia' => 'UTS · UAS'],
            ['mata_kuliah' => 'Pemrograman Web', 'semester' => 5, 'tersedia' => 'UTS · Proyek'],
        ];

        $matchedKeys = [];
        $courses = [];

        foreach ($defaultCourses as $course) {
            $key = strtolower($course['mata_kuliah']);
            $grp = $approved->get($key);
            if (! $grp) {
                $foundKey = $approved->keys()->first(fn ($k) => str_contains($k, $key) || str_contains($key, $k));
                if ($foundKey && ! in_array($foundKey, $matchedKeys, true)) {
                    $grp = $approved->get($foundKey);
                    $matchedKeys[] = $foundKey;
                }
            } else {
                $matchedKeys[] = $key;
            }

            $files = $this->buildCourseFileEntries($course['mata_kuliah'], $grp, $course['tersedia']);
            $latest = $grp?->first();

            $courses[] = [
                'slug' => Str::slug($course['mata_kuliah']),
                'mata_kuliah' => $course['mata_kuliah'],
                'semester' => $course['semester'],
                'tersedia' => $course['tersedia'],
                'jumlah_file' => count($files),
                'diperbarui' => $latest?->updated_at?->format('d M Y') ?? '02 Des 2026',
                'download_id' => $latest?->id,
                'files' => $files,
            ];
        }

        // Sertakan mata kuliah tambahan dari database yang belum masuk daftar default
        foreach ($approved as $key => $grp) {
            if (in_array($key, $matchedKeys, true)) {
                continue;
            }
            $first = $grp->first();
            $jenisLabels = $grp->map(fn ($b) => $b->inferJenis())->unique()->values()->all();
            $tersedia = implode(' · ', $jenisLabels ?: ['Bank Soal']);
            $files = $this->buildCourseFileEntries($first->mata_kuliah, $grp, $tersedia);

            $courses[] = [
                'slug' => Str::slug($first->mata_kuliah),
                'mata_kuliah' => $first->mata_kuliah,
                'semester' => $first->semester,
                'tersedia' => $tersedia,
                'jumlah_file' => count($files),
                'diperbarui' => $first->updated_at?->format('d M Y') ?? '-',
                'download_id' => $first->id,
                'files' => $files,
            ];
        }

        return $courses;
    }

    private function buildCourseFileEntries(string $courseName, ?\Illuminate\Support\Collection $grp, string $tersedia): array
    {
        $entries = [];
        $coveredJenis = [];

        if ($grp) {
            foreach ($grp as $b) {
                $jenis = $b->inferJenis();
                $coveredJenis[] = $jenis;
                $labelNama = match ($jenis) {
                    'UTS' => "Soal UTS — {$b->mata_kuliah} ({$b->tahun}) (PDF)",
                    'UAS' => "Soal UAS — {$b->mata_kuliah} ({$b->tahun}) (PDF)",
                    'Kuis' => "Kuis — {$b->mata_kuliah} ({$b->tahun}) (PDF)",
                    'Tugas' => "Tugas — {$b->mata_kuliah} ({$b->tahun}) (PDF)",
                    'Proyek' => "Proyek / tugas besar — {$b->mata_kuliah} ({$b->tahun}) (PDF)",
                    'Praktikum' => "Modul Praktikum — {$b->mata_kuliah} ({$b->tahun}) (PDF)",
                    default => "Materi — {$b->mata_kuliah} ({$b->tahun}) (PDF)",
                };

                $entries[] = [
                    'id' => 'db-'.$b->id,
                    'bank_soal_id' => $b->id,
                    'jenis_label' => $jenis,
                    'filter_jenis' => $jenis,
                    'nama_berkas' => $labelNama,
                    'sort_order' => BankSoal::jenisSortOrder($jenis),
                ];
            }
        }

        $tokens = array_values(array_filter(array_map('trim', explode('·', $tersedia))));
        foreach ($tokens as $tok) {
            $normalized = match (strtolower($tok)) {
                'uts' => 'UTS',
                'uas' => 'UAS',
                'kuis' => 'Kuis',
                'tugas' => 'Tugas',
                'proyek' => 'Proyek',
                'praktikum' => 'Praktikum',
                default => null,
            };
            if ($normalized !== null && ! in_array($normalized, $coveredJenis, true)) {
                $coveredJenis[] = $normalized;
                $namaBerkas = match ($normalized) {
                    'UTS' => 'Soal UTS — Ganjil 2025/2026 (PDF)',
                    'UAS' => 'Soal UAS — Ganjil 2025/2026 (PDF)',
                    'Kuis' => 'Kuis 1–3 (gabungan) (PDF)',
                    'Tugas' => 'Kumpulan Tugas Terstruktur (PDF)',
                    'Proyek' => 'Proyek / tugas besar (PDF)',
                    'Praktikum' => 'Modul & Soal Praktikum (PDF)',
                };
                $entries[] = [
                    'id' => 'curated-'.strtolower($normalized),
                    'bank_soal_id' => null,
                    'jenis_label' => $normalized,
                    'filter_jenis' => $normalized,
                    'nama_berkas' => $namaBerkas,
                    'sort_order' => BankSoal::jenisSortOrder($normalized),
                ];
            }
        }

        if (! in_array('Materi', $coveredJenis, true)) {
            $entries[] = [
                'id' => 'curated-materi-1',
                'bank_soal_id' => null,
                'jenis_label' => 'Minggu 1',
                'filter_jenis' => 'Materi',
                'nama_berkas' => 'Materi Minggu 1 — Pengantar (PDF)',
                'sort_order' => 10,
            ];
            $entries[] = [
                'id' => 'curated-materi-2',
                'bank_soal_id' => null,
                'jenis_label' => 'Minggu 2–14',
                'filter_jenis' => 'Materi',
                'nama_berkas' => 'Materi Minggu 2–14 (arsip) (PDF)',
                'sort_order' => 11,
            ];
        }

        usort($entries, fn ($a, $b) => $a['sort_order'] <=> $b['sort_order']);

        return array_values(array_map(function ($item) use ($courseName) {
            $item['portal_url'] = '/portal/akademik?'.http_build_query([
                'tab' => 'bank-soal',
                'q' => $courseName,
                'jenis' => $item['filter_jenis'],
            ]);
            unset($item['sort_order']);

            return $item;
        }, $entries));
    }

    public function studyClubDetail(string $slug)
    {
        $clubs = [
            'web-development' => [
                'slug' => 'web-development',
                'nama' => 'Web Development',
                'jadwal' => 'Kamis · 19.00 · Lab 1 / Daring',
                'mentor' => 'Joshua Sinaga (Divisi Ristek)',
                'peserta' => 32,
                'deskripsi' => 'Pembelajaran terstruktur pengembangan web modern mulai dari HTML/CSS, React, Laravel, hingga deployment aplikasi siap produksi.',
                'materi' => [
                    ['tag' => 'Slide', 'judul' => 'Pertemuan 1 — Fundamental HTML, CSS Modern & Responsive Layout'],
                    ['tag' => 'Slide', 'judul' => 'Pertemuan 2 — Arsitektur React, REST API & Laravel Backend'],
                    ['tag' => 'Repo', 'judul' => 'Repositori kode — himasti-itdel/study-club-web'],
                ],
            ],
            'mobile-flutter' => [
                'slug' => 'mobile-flutter',
                'nama' => 'Mobile (Flutter)',
                'jadwal' => 'Selasa · 19.00 · Lab 2',
                'mentor' => 'Reinhard Samosir (Divisi Ristek)',
                'peserta' => 24,
                'deskripsi' => 'Membangun aplikasi mobile lintas platform Android & iOS menggunakan Dart, Flutter, state management, dan integrasi API.',
                'materi' => [
                    ['tag' => 'Slide', 'judul' => 'Pertemuan 1 — Pengenalan Dart & Widget Tree Flutter'],
                    ['tag' => 'Slide', 'judul' => 'Pertemuan 2 — Navigasi, State Management & Konsumsi API'],
                    ['tag' => 'Repo', 'judul' => 'Repositori kode — himasti-itdel/study-club-flutter'],
                ],
            ],
            'ai-data' => [
                'slug' => 'ai-data',
                'nama' => 'AI & Data',
                'jadwal' => 'Rabu · 19.00 · Daring',
                'mentor' => 'Agnes Siahaan (Divisi Ristek)',
                'peserta' => 28,
                'deskripsi' => 'Eksplorasi pengolahan data, visualisasi, machine learning, dan deep learning menggunakan Python untuk riset dan kompetisi.',
                'materi' => [
                    ['tag' => 'Slide', 'judul' => 'Pertemuan 1 — Exploratory Data Analysis dengan Pandas & NumPy'],
                    ['tag' => 'Slide', 'judul' => 'Pertemuan 2 — Supervised Learning & Evaluasi Model Scikit-Learn'],
                    ['tag' => 'Repo', 'judul' => 'Repositori kode — himasti-itdel/study-club-ai-data'],
                ],
            ],
            'competitive-programming' => [
                'slug' => 'competitive-programming',
                'nama' => 'Competitive Programming',
                'jadwal' => 'Sabtu · 09.00 · Lab 3',
                'mentor' => 'Rina Silitonga (Divisi Pendidikan)',
                'peserta' => 30,
                'deskripsi' => 'Latihan pemecahan masalah algoritmik, struktur data lanjutan, dan strategi kompetisi ICPC serta GEMASTIK.',
                'materi' => [
                    ['tag' => 'Slide', 'judul' => 'Pertemuan 1 — Kompleksitas Waktu, Greedy & Binary Search'],
                    ['tag' => 'Slide', 'judul' => 'Pertemuan 2 — Graph Traversal (BFS/DFS) & Dynamic Programming'],
                    ['tag' => 'Repo', 'judul' => 'Repositori kode — himasti-itdel/study-club-cp'],
                ],
            ],
            'ui-ux' => [
                'slug' => 'ui-ux',
                'nama' => 'UI/UX',
                'jadwal' => 'Jumat · 16.00 · Daring',
                'mentor' => 'Maria Siregar (Divisi Kominfo)',
                'peserta' => 22,
                'deskripsi' => 'Merancang antarmuka dan pengalaman pengguna yang intuitif mulai dari riset pengguna, wireframing, hingga prototipe Figma.',
                'materi' => [
                    ['tag' => 'Slide', 'judul' => 'Pertemuan 1 — Design Thinking, User Flow & Wireframing'],
                    ['tag' => 'Slide', 'judul' => 'Pertemuan 2 — Design System, Auto Layout & Interactive Prototype'],
                    ['tag' => 'Repo', 'judul' => 'Repositori kode — himasti-itdel/study-club-uiux-kit'],
                ],
            ],
            'cyber-security' => [
                'slug' => 'cyber-security',
                'nama' => 'Cyber Security',
                'jadwal' => 'Senin · 19.00 · Lab Jarkom',
                'mentor' => 'Felix Tobing (Divisi Ristek)',
                'peserta' => 20,
                'deskripsi' => 'Dasar keamanan jaringan, kriptografi, web security, dan latihan Capture the Flag (CTF) untuk kompetisi nasional.',
                'materi' => [
                    ['tag' => 'Slide', 'judul' => 'Pertemuan 1 — Linux Fundamentals, Networking & Cryptography'],
                    ['tag' => 'Slide', 'judul' => 'Pertemuan 2 — Web Exploitation (OWASP Top 10) & Forensics'],
                    ['tag' => 'Repo', 'judul' => 'Repositori kode — himasti-itdel/study-club-ctf'],
                ],
            ],
        ];

        $club = $clubs[$slug] ?? $clubs['web-development'];

        return Inertia::render('himasti/Public/StudyClubDetail', [
            'club' => $club,
        ]);
    }

    public function beasiswaMagang()
    {
        return Inertia::render('himasti/Public/BeasiswaMagang', [
            'diperbarui' => '08 Des 2026',
            'items' => [
                ['tag' => 'Beasiswa', 'judul' => 'Beasiswa Unggulan & Prestasi Informatika — batas daftar 30 Des 2026'],
                ['tag' => 'Beasiswa', 'judul' => 'Beasiswa Bank Indonesia & Djarum Plus — batas daftar 10 Jan 2027'],
                ['tag' => 'Magang', 'judul' => 'GoTo / Tokopedia — Magang Software Engineer (Backend & Frontend)'],
                ['tag' => 'Magang', 'judul' => 'Telkom Indonesia / Kampus Merdeka — Magang Data & Cloud Engineer'],
            ],
        ]);
    }

    public function kontak()
    {
        return Inertia::render('himasti/Public/Kontak');
    }

    public function kerjaSama()
    {
        return Inertia::render('himasti/Public/KerjaSama');
    }

    public function kolaborasiDetail(string $kategori)
    {
        $mitraAktif = MitraPartner::where('aktif', true)->orderBy('urutan')->orderBy('id')->get();

        $padCards = function (array $real, string $prefix, string $subLabel, int $target = 3): array {
            $out = array_slice($real, 0, $target);
            for ($i = count($out) + 1; $i <= $target; $i++) {
                $out[] = [
                    'id' => "slot-{$prefix}-{$i}",
                    'nama' => "{$prefix} {$i}",
                    'sub' => $subLabel,
                    'logo_url' => null,
                ];
            }

            return $out;
        };

        if ($kategori === 'sponsorship') {
            $himastiSponsors = $mitraAktif
                ->filter(fn ($m) => ! str_contains(strtolower((string) $m->jenis), 'media'))
                ->map(fn ($m) => ['id' => $m->id, 'nama' => $m->nama, 'sub' => 'Sponsor', 'logo_url' => $m->logo_url])
                ->values()->all();

            $payload = [
                'crumb' => 'Sponsorship',
                'title' => 'Sponsorship',
                'subtitle' => 'Sponsor yang mendukung kegiatan IT Del dan HIMASTI.',
                'sections' => [
                    [
                        'heading' => 'Sponsor IT Del',
                        'items' => $padCards([], '[Nama sponsor IT Del]', 'Sponsor'),
                    ],
                    [
                        'heading' => 'Sponsor HIMASTI',
                        'items' => $padCards($himastiSponsors, '[Nama sponsor HIMASTI]', 'Sponsor'),
                    ],
                ],
            ];
        } elseif ($kategori === 'media-partner') {
            $himastiMedia = $mitraAktif
                ->filter(fn ($m) => str_contains(strtolower((string) $m->jenis), 'media'))
                ->map(fn ($m) => ['id' => $m->id, 'nama' => $m->nama, 'sub' => 'Media', 'logo_url' => $m->logo_url])
                ->values()->all();

            $payload = [
                'crumb' => 'Media Partner',
                'title' => 'Media Partner',
                'subtitle' => 'Media yang bekerja sama dengan IT Del dan HIMASTI.',
                'sections' => [
                    [
                        'heading' => 'Media partner IT Del',
                        'items' => $padCards([], '[Nama media partner IT Del]', 'Media'),
                    ],
                    [
                        'heading' => 'Media partner HIMASTI',
                        'items' => $padCards($himastiMedia, '[Nama media partner HIMASTI]', 'Media'),
                    ],
                ],
            ];
        } else {
            $payload = [
                'crumb' => 'Studi Banding & Kunjungan',
                'title' => 'Studi Banding & Kunjungan',
                'subtitle' => 'Kegiatan studi banding dan kunjungan IT Del dan HIMASTI.',
                'sections' => [
                    [
                        'heading' => 'Studi banding & kunjungan IT Del',
                        'items' => $padCards([], '[Nama institusi IT Del]', '[Tanggal] · [Kota]'),
                    ],
                    [
                        'heading' => 'Studi banding & kunjungan HIMASTI',
                        'items' => $padCards([], '[Nama institusi HIMASTI]', '[Tanggal] · [Kota]'),
                    ],
                ],
            ];
        }

        return Inertia::render('himasti/Public/KolaborasiDetail', $payload);
    }

    public function kirimKerjaSama(Request $request)
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150'],
            'instansi' => ['required', 'string', 'max:180'],
            'jenis' => ['required', 'string', 'max:60'],
            'pesan' => ['required', 'string', 'max:3000'],
        ]);

        KerjaSama::create([
            ...$data,
            'status' => 'Baru',
        ]);

        return back()->with('success', 'Pengajuan kerja sama / pesan Anda berhasil dikirim. Pengurus BPH HIMASTI akan segera menindaklanjuti melalui email Anda.');
    }
}
