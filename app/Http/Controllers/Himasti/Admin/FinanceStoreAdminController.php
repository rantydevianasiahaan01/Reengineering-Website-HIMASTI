<?php

namespace App\Http\Controllers\Himasti\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Himasti\Admin\Concerns\HandlesAdminContext;
use App\Models\AkunPengurus;
use App\Models\Kelas;
use App\Models\PembayaranKasKelas;
use App\Models\PengaturanSitus;
use App\Models\Periode;
use App\Models\PeriodeKas;
use App\Models\Produk;
use App\Models\TransaksiKeuangan;
use App\Services\ImageUploadService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Mengelola modul HIMASTI Store (Merchandise) serta Keuangan & Kas per Kelas.
 */
class FinanceStoreAdminController extends Controller
{
    use HandlesAdminContext;

    public function merchandise(Request $request)
    {
        $site = PengaturanSitus::aktif();

        return Inertia::render('himasti/Admin/Merchandise', [
            'produks' => Produk::orderByDesc('created_at')->get()->map(fn ($p) => [
                'id' => $p->id,
                'nama' => $p->nama,
                'harga' => (int) $p->harga,
                'varian' => $p->varian,
                'status' => $p->status,
                'image_url' => $p->image_url,
                'galeri_count' => count($p->galeriUrls()),
            ]),
            'waStore' => $site->no_whatsapp_store ?? '',
        ]);
    }

    public function storeProduk(Request $request)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:180'],
            'deskripsi' => ['nullable', 'string'],
            'harga' => ['required', 'integer', 'min:0'],
            'varian' => ['nullable', 'string', 'max:180'],
            'status' => ['required', 'in:Tersedia,Habis'],
            'foto' => ImageUploadService::imageRules(false, 2048),
            'galeri' => ['nullable', 'array'],
            'galeri.*' => ImageUploadService::imageRules(true, 2048),
        ], ImageUploadService::validationMessages('foto', 2));

        $foto = $request->hasFile('foto') ? ImageUploadService::upload($request->file('foto'), 'produk') : null;
        $galeriPaths = [];
        if ($request->hasFile('galeri')) {
            foreach ($request->file('galeri') as $gFile) {
                $galeriPaths[] = ImageUploadService::upload($gFile, 'produk');
            }
        }
        unset($data['galeri']);
        Produk::create([...$data, 'foto' => $foto, 'galeri_foto' => $galeriPaths ?: null]);
        $akun->catatLog('Store Merchandise', 'Menambah Produk', "Produk \"{$data['nama']}\" ditambahkan.");

        return back()->with('success', 'Produk merchandise berhasil ditambahkan.');
    }

    public function updateProdukFoto(Request $request, Produk $produk)
    {
        $akun = $this->akun($request);
        $request->validate(['foto' => ImageUploadService::imageRules(true, 2048)], ImageUploadService::validationMessages('foto', 2));
        $produk->update(['foto' => ImageUploadService::replace($produk->foto, $request->file('foto'), 'produk')]);
        $akun->catatLog('Store Merchandise', 'Mengganti Foto Produk', "Foto \"{$produk->nama}\" diperbarui.");

        return back()->with('success', 'Foto produk berhasil diperbarui.');
    }

    public function toggleProdukStatus(Request $request, Produk $produk)
    {
        $akun = $this->akun($request);
        $produk->update(['status' => $produk->status === 'Tersedia' ? 'Habis' : 'Tersedia']);
        $akun->catatLog('Store Merchandise', 'Mengubah Status Stok', "Produk \"{$produk->nama}\" -> {$produk->status}.");

        return back()->with('success', "Status stok produk \"{$produk->nama}\" kini {$produk->status}.");
    }

    public function updateWaStore(Request $request)
    {
        $akun = $this->akun($request);
        $data = $request->validate(['no_whatsapp_store' => ['required', 'string', 'max:30']]);
        PengaturanSitus::firstOrCreate([])->update($data);
        $akun->catatLog('Store Merchandise', 'Memperbarui Nomor WhatsApp Penjual', "Nomor WA Store: {$data['no_whatsapp_store']}.");

        return back()->with('success', 'Nomor WhatsApp penjual HIMASTI Store berhasil diperbarui.');
    }

    public function deleteProduk(Request $request, Produk $produk)
    {
        $akun = $this->akun($request);
        $nama = $produk->nama;
        $produk->delete();
        $akun->catatLog('Store Merchandise', 'Menghapus Produk', "Produk \"{$nama}\" dihapus.");

        return back()->with('success', 'Produk berhasil dihapus.');
    }

    public function keuangan(Request $request)
    {
        $tab = $request->query('tab', 'kas');
        $tahunMatriks = (int) $request->query('tahun', (int) date('Y'));

        $transaksis = TransaksiKeuangan::with('pencatat')->orderByDesc('tanggal')->orderByDesc('id')->get()->map(fn ($t) => [
            'id' => $t->id,
            'tanggal' => $t->tanggal->format('d M Y'),
            'jenis' => $t->jenis,
            'kategori' => $t->kategori,
            'nominal' => (int) $t->nominal,
            'keterangan' => $t->keterangan,
            'bukti_url' => $t->bukti ? route('file.keuangan', $t) : null,
            'is_kas_kelas' => PembayaranKasKelas::where('transaksi_keuangan_id', $t->id)->exists(),
        ]);

        $totalPemasukan = (int) TransaksiKeuangan::where('jenis', 'Pemasukan')->sum('nominal');
        $totalPengeluaran = (int) TransaksiKeuangan::where('jenis', 'Pengeluaran')->sum('nominal');
        $saldo = $totalPemasukan - $totalPengeluaran;

        $bulanan = [];
        for ($i = 5; $i >= 0; $i--) {
            $m = Carbon::now()->subMonths($i);
            $start = $m->copy()->startOfMonth()->toDateString();
            $end = $m->copy()->endOfMonth()->toDateString();
            $bulanan[] = [
                'label' => $m->translatedFormat('M Y'),
                'pemasukan' => (int) TransaksiKeuangan::where('jenis', 'Pemasukan')->whereBetween('tanggal', [$start, $end])->sum('nominal'),
                'pengeluaran' => (int) TransaksiKeuangan::where('jenis', 'Pengeluaran')->whereBetween('tanggal', [$start, $end])->sum('nominal'),
            ];
        }

        // Master Kelas & Periode Kas Bulanan
        $kelasList = Kelas::orderBy('urutan')->orderBy('kode')->get();
        $kelasAktif = $kelasList->where('aktif', true)->values();
        $periodeKasList = PeriodeKas::orderByDesc('tahun')->orderByDesc('bulan')->get();
        $selectedPeriodeId = (int) $request->query('periode_kas_id', $periodeKasList->first()?->id ?? 0);
        $selectedPeriode = $periodeKasList->firstWhere('id', $selectedPeriodeId) ?? $periodeKasList->first();

        $pembayaranBulan = collect();
        $rekapBulan = ['terkumpul' => 0, 'sudah_bayar' => 0, 'belum_bayar' => 0, 'total_kelas' => 0];
        if ($selectedPeriode) {
            $rows = PembayaranKasKelas::with('kelas')
                ->where('periode_kas_id', $selectedPeriode->id)
                ->get()
                ->sortBy(fn ($r) => $r->kelas?->urutan ?? 999)
                ->values();

            $pembayaranBulan = $rows->map(fn ($r) => [
                'id' => $r->id,
                'kelas_id' => $r->kelas_id,
                'kelas_kode' => $r->kelas?->kode,
                'kelas_nama' => $r->kelas?->nama,
                'status' => $r->status,
                'tanggal_bayar' => $r->tanggal_bayar?->format('Y-m-d'),
                'tanggal_bayar_fmt' => $r->tanggal_bayar?->format('d M Y'),
                'nominal' => (int) ($r->nominal ?: $selectedPeriode->nominal_per_kelas),
                'catatan' => $r->catatan ?? '',
            ]);

            $rekapBulan = [
                'terkumpul' => (int) $rows->where('status', PembayaranKasKelas::STATUS_SUDAH)->sum('nominal'),
                'sudah_bayar' => $rows->where('status', PembayaranKasKelas::STATUS_SUDAH)->count(),
                'belum_bayar' => $rows->where('status', PembayaranKasKelas::STATUS_BELUM)->count(),
                'total_kelas' => $rows->count(),
            ];
        }

        // Matriks Kelas x Bulan
        $periodeMatriks = PeriodeKas::where('tahun', $tahunMatriks)->orderBy('bulan')->get();
        if ($periodeMatriks->isEmpty() && $periodeKasList->isNotEmpty()) {
            $tahunMatriks = (int) $periodeKasList->first()->tahun;
            $periodeMatriks = PeriodeKas::where('tahun', $tahunMatriks)->orderBy('bulan')->get();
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

            return ['kelas_id' => $k->id, 'kode' => $k->kode, 'sel' => $sel];
        })->values();

        return Inertia::render('himasti/Admin/Keuangan', [
            'tab' => in_array($tab, ['kas', 'matriks', 'transaksi', 'kelas'], true) ? $tab : 'kas',
            'ringkasan' => [
                'total_pemasukan' => $totalPemasukan,
                'total_pengeluaran' => $totalPengeluaran,
                'saldo' => $saldo,
            ],
            'bulanan' => $bulanan,
            'transaksis' => $transaksis,
            'kelasList' => $kelasList->map(fn ($k) => [
                'id' => $k->id,
                'kode' => $k->kode,
                'nama' => $k->nama,
                'angkatan' => $k->angkatan,
                'aktif' => (bool) $k->aktif,
                'urutan' => $k->urutan,
            ]),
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
            'pembayaranBulan' => $pembayaranBulan,
            'rekapBulan' => $rekapBulan,
            'matriks' => [
                'tahun' => $tahunMatriks,
                'available_years' => PeriodeKas::select('tahun')->distinct()->orderByDesc('tahun')->pluck('tahun')->values(),
                'columns' => $periodeMatriks->map(fn ($p) => [
                    'id' => $p->id,
                    'nama' => $p->nama,
                    'bulan_singkat' => substr(PeriodeKas::NAMA_BULAN[$p->bulan] ?? '', 0, 3),
                ])->values(),
                'rows' => $matriksRows,
            ],
            'namaBulanOptions' => PeriodeKas::NAMA_BULAN,
            'exportTransaksiUrl' => route('admin.keuangan.export'),
            'exportKasUrl' => route('admin.keuangan.kas.export'),
            'cetakUrl' => route('admin.keuangan.cetak'),
        ]);
    }

    public function storeKelas(Request $request)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:30', 'unique:kelas,kode'],
            'nama' => ['required', 'string', 'max:100'],
            'angkatan' => ['nullable', 'integer', 'min:2010', 'max:2040'],
            'urutan' => ['nullable', 'integer', 'min:1'],
        ]);

        $kelas = Kelas::create([
            'kode' => strtoupper(trim($data['kode'])),
            'nama' => $data['nama'],
            'angkatan' => $data['angkatan'] ?? null,
            'aktif' => true,
            'urutan' => $data['urutan'] ?? (Kelas::count() + 1),
        ]);
        $akun->catatLog('Keuangan', 'Menambah Master Kelas', "Kelas {$kelas->kode} ditambahkan.");

        return redirect()->route('admin.keuangan', ['tab' => 'kelas'])->with('success', "Kelas {$kelas->kode} berhasil ditambahkan.");
    }

    public function toggleKelas(Request $request, Kelas $kelas)
    {
        $akun = $this->akun($request);
        $kelas->update(['aktif' => ! $kelas->aktif]);
        $st = $kelas->aktif ? 'Aktif' : 'Nonaktif';
        $akun->catatLog('Keuangan', 'Mengubah Status Kelas', "Kelas {$kelas->kode} kini {$st}.");

        return redirect()->route('admin.keuangan', ['tab' => 'kelas'])->with('success', "Status kelas {$kelas->kode} diubah menjadi {$st}.");
    }

    public function storePeriodeKas(Request $request)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'bulan' => ['required', 'integer', 'min:1', 'max:12'],
            'tahun' => ['required', 'integer', 'min:2020', 'max:2040'],
            'nominal_per_kelas' => ['required', 'integer', 'min:1000'],
            'tenggat_bayar' => ['nullable', 'date'],
        ]);

        if (PeriodeKas::where('bulan', $data['bulan'])->where('tahun', $data['tahun'])->exists()) {
            $nama = PeriodeKas::formatNama((int) $data['bulan'], (int) $data['tahun']);

            return back()->with('error', "Periode kas {$nama} sudah pernah dibuat. Satu bulan hanya dapat memiliki satu periode kas.");
        }

        $periode = DB::transaction(function () use ($data) {
            $nama = PeriodeKas::formatNama((int) $data['bulan'], (int) $data['tahun']);
            $p = PeriodeKas::create([
                'nama' => $nama,
                'bulan' => (int) $data['bulan'],
                'tahun' => (int) $data['tahun'],
                'nominal_per_kelas' => (int) $data['nominal_per_kelas'],
                'tenggat_bayar' => $data['tenggat_bayar'] ?? null,
            ]);

            $kelasAktif = Kelas::where('aktif', true)->orderBy('urutan')->get();
            foreach ($kelasAktif as $k) {
                PembayaranKasKelas::create([
                    'periode_kas_id' => $p->id,
                    'kelas_id' => $k->id,
                    'status' => PembayaranKasKelas::STATUS_BELUM,
                    'nominal' => 0,
                ]);
            }

            return $p;
        });

        $akun->catatLog('Keuangan', 'Membuat Periode Kas Bulanan', "Periode kas {$periode->nama} (Rp ".number_format($periode->nominal_per_kelas, 0, ',', '.').'/kelas) dibuat.');

        return redirect()->route('admin.keuangan', ['tab' => 'kas', 'periode_kas_id' => $periode->id])
            ->with('success', "Periode kas {$periode->nama} berhasil dibuat dengan status Belum Bayar untuk seluruh kelas aktif.");
    }

    public function bayarKasKelas(Request $request, PembayaranKasKelas $pembayaran)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'tanggal_bayar' => ['required', 'date'],
            'nominal' => ['required', 'integer', 'min:100'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ]);

        $this->markKasPaid($pembayaran, $akun, $data['tanggal_bayar'], (int) $data['nominal'], $data['catatan'] ?? null);

        return back()->with('success', "Kas kelas {$pembayaran->kelas->kode} ({$pembayaran->periodeKas->nama}) ditandai Sudah Bayar dan otomatis dicatat sebagai Pemasukan.");
    }

    public function bayarKasKelasBulk(Request $request)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'pembayaran_ids' => ['required', 'array', 'min:1'],
            'pembayaran_ids.*' => ['integer', 'exists:pembayaran_kas_kelas,id'],
            'tanggal_bayar' => ['required', 'date'],
            'nominal' => ['nullable', 'integer', 'min:100'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ], [
            'pembayaran_ids.required' => 'Pilih minimal satu kelas untuk ditandai Sudah Bayar.',
        ]);

        $count = 0;
        $rows = PembayaranKasKelas::with(['kelas', 'periodeKas'])->whereIn('id', $data['pembayaran_ids'])->get();
        foreach ($rows as $row) {
            if ($row->status === PembayaranKasKelas::STATUS_SUDAH) {
                continue;
            }
            $nom = (int) ($data['nominal'] ?: $row->periodeKas->nominal_per_kelas);
            $this->markKasPaid($row, $akun, $data['tanggal_bayar'], $nom, $data['catatan'] ?? null);
            $count++;
        }

        return back()->with('success', "{$count} kelas berhasil ditandai Sudah Bayar dan otomatis dicatat sebagai Pemasukan Uang Kas.");
    }

    private function markKasPaid(PembayaranKasKelas $pembayaran, AkunPengurus $akun, string $tanggalBayar, int $nominal, ?string $catatan): void
    {
        DB::transaction(function () use ($pembayaran, $akun, $tanggalBayar, $nominal, $catatan) {
            $locked = PembayaranKasKelas::with(['kelas', 'periodeKas'])->whereKey($pembayaran->id)->lockForUpdate()->firstOrFail();
            $ket = "Kas {$locked->kelas->kode} – {$locked->periodeKas->nama}";

            if ($locked->transaksi_keuangan_id) {
                // Sudah ada transaksi terkait -> perbarui agar tidak pernah terjadi pencatatan ganda
                TransaksiKeuangan::whereKey($locked->transaksi_keuangan_id)->update([
                    'tanggal' => $tanggalBayar,
                    'nominal' => $nominal,
                    'keterangan' => $ket.($catatan ? " ({$catatan})" : ''),
                ]);
                $trxId = $locked->transaksi_keuangan_id;
            } else {
                $trx = TransaksiKeuangan::create([
                    'tanggal' => $tanggalBayar,
                    'jenis' => 'Pemasukan',
                    'kategori' => 'Uang Kas',
                    'nominal' => $nominal,
                    'keterangan' => $ket.($catatan ? " ({$catatan})" : ''),
                    'bukti' => null,
                    'dicatat_oleh' => $akun->id,
                ]);
                $trxId = $trx->id;
            }

            $locked->update([
                'status' => PembayaranKasKelas::STATUS_SUDAH,
                'tanggal_bayar' => $tanggalBayar,
                'nominal' => $nominal,
                'catatan' => $catatan,
                'transaksi_keuangan_id' => $trxId,
                'dicatat_oleh' => $akun->id,
            ]);

            $akun->catatLog('Keuangan', 'Mencatat Kas Kelas Sudah Bayar', "{$ket} · Rp ".number_format($nominal, 0, ',', '.'));
        });
    }

    public function batalkanKasKelas(Request $request, PembayaranKasKelas $pembayaran)
    {
        $akun = $this->akun($request);

        DB::transaction(function () use ($pembayaran, $akun) {
            $locked = PembayaranKasKelas::with(['kelas', 'periodeKas'])->whereKey($pembayaran->id)->lockForUpdate()->firstOrFail();
            $trxId = $locked->transaksi_keuangan_id;

            $locked->update([
                'status' => PembayaranKasKelas::STATUS_BELUM,
                'tanggal_bayar' => null,
                'nominal' => 0,
                'catatan' => null,
                'transaksi_keuangan_id' => null,
                'dicatat_oleh' => $akun->id,
            ]);

            if ($trxId) {
                TransaksiKeuangan::whereKey($trxId)->delete();
            }

            $akun->catatLog('Keuangan', 'Membatalkan Status Kas Kelas', "Pembayaran Kas {$locked->kelas->kode} – {$locked->periodeKas->nama} dibatalkan (pemasukan dibalik).");
        });

        return back()->with('success', 'Status pembayaran kas kelas berhasil dibatalkan dan catatan pemasukan terkait telah dihapus.');
    }

    public function exportKasKelasExcel(Request $request)
    {
        $akun = $this->akun($request);
        $kelasList = Kelas::where('aktif', true)->orderBy('urutan')->orderBy('kode')->get();
        $periodes = PeriodeKas::orderBy('tahun')->orderBy('bulan')->get();
        $all = PembayaranKasKelas::all();

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Rekap Kas Per Kelas');

        $headers = array_merge(['Kelas'], $periodes->pluck('nama')->all());
        $sheet->fromArray($headers, null, 'A1');

        $r = 2;
        foreach ($kelasList as $k) {
            $row = [$k->kode];
            foreach ($periodes as $p) {
                $rec = $all->first(fn ($b) => $b->periode_kas_id === $p->id && $b->kelas_id === $k->id);
                $row[] = ($rec && $rec->status === PembayaranKasKelas::STATUS_SUDAH)
                    ? 'Sudah Bayar ('.($rec->tanggal_bayar?->format('d/m/Y') ?? '-').')'
                    : 'Belum Bayar';
            }
            $sheet->fromArray($row, null, "A{$r}");
            $r++;
        }

        $akun->catatLog('Keuangan', 'Mengunduh Rekap Kas Kelas Excel', "Ekspor matriks kas {$kelasList->count()} kelas x {$periodes->count()} bulan.");

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, 'Rekap_Kas_Kelas_HIMASTI_'.date('Ymd').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function storeTransaksi(Request $request)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'tanggal' => ['required', 'date'],
            'jenis' => ['required', 'in:Pemasukan,Pengeluaran'],
            'kategori' => ['required', 'string', 'max:80'],
            'nominal' => ['required', 'integer', 'min:100'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'bukti' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:2048'],
        ]);

        $buktiPath = $request->hasFile('bukti') ? $request->file('bukti')->store('private/keuangan', 'local') : null;
        TransaksiKeuangan::create([...$data, 'bukti' => $buktiPath, 'dicatat_oleh' => $akun->id]);
        $akun->catatLog('Keuangan', "Mencatat {$data['jenis']}", 'Nominal Rp '.number_format($data['nominal'], 0, ',', '.')." ({$data['kategori']}).");

        return redirect()->route('admin.keuangan', ['tab' => 'transaksi'])->with('success', 'Transaksi keuangan berhasil dicatat.');
    }

    public function deleteTransaksi(Request $request, TransaksiKeuangan $transaksi)
    {
        $akun = $this->akun($request);
        if (PembayaranKasKelas::where('transaksi_keuangan_id', $transaksi->id)->exists()) {
            return back()->with('error', 'Transaksi ini berasal dari Uang Kas Kelas. Batalkan melalui tab Uang Kas per Kelas agar sinkron.');
        }
        $info = "{$transaksi->jenis} Rp ".number_format($transaksi->nominal, 0, ',', '.');
        $transaksi->delete();
        $akun->catatLog('Keuangan', 'Menghapus Transaksi', "Transaksi {$info} dihapus.");

        return redirect()->route('admin.keuangan', ['tab' => 'transaksi'])->with('success', 'Transaksi berhasil dihapus.');
    }

    public function exportKeuanganExcel(Request $request)
    {
        $akun = $this->akun($request);
        $rows = TransaksiKeuangan::with('pencatat')->orderBy('tanggal')->get();

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Laporan Keuangan HIMASTI');
        $sheet->fromArray(['No', 'Tanggal', 'Jenis', 'Kategori', 'Nominal (Rp)', 'Keterangan', 'Dicatat Oleh'], null, 'A1');

        $r = 2;
        foreach ($rows as $i => $row) {
            $sheet->fromArray([
                $i + 1, optional($row->tanggal)->format('Y-m-d'), $row->jenis, $row->kategori,
                (int) $row->nominal, $row->keterangan ?? '-', $row->pencatat?->nama ?? '-',
            ], null, "A{$r}");
            $r++;
        }

        $akun->catatLog('Keuangan', 'Mengunduh Laporan Keuangan Excel', "Ekspor {$rows->count()} transaksi.");

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, 'Laporan_Keuangan_HIMASTI_'.date('Ymd').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function cetakLaporanKeuangan(Request $request)
    {
        $akun = $this->akun($request);
        $transaksis = TransaksiKeuangan::with('pencatat')->orderBy('tanggal')->get();
        $totalPemasukan = (int) $transaksis->where('jenis', 'Pemasukan')->sum('nominal');
        $totalPengeluaran = (int) $transaksis->where('jenis', 'Pengeluaran')->sum('nominal');
        $saldo = $totalPemasukan - $totalPengeluaran;

        return view('himasti.admin.keuangan-cetak', compact('akun', 'transaksis', 'totalPemasukan', 'totalPengeluaran', 'saldo'));
    }
}
