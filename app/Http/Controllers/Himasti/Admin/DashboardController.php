<?php

namespace App\Http\Controllers\Himasti\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Himasti\Admin\Concerns\HandlesAdminContext;
use App\Models\Anggota;
use App\Models\Aspirasi;
use App\Models\BankSoal;
use App\Models\Berita;
use App\Models\Divisi;
use App\Models\KerjaSama;
use App\Models\LogAktivitas;
use App\Models\PembayaranKasKelas;
use App\Models\Pemira;
use App\Models\PendaftaranEvent;
use App\Models\PendaftarOprec;
use App\Models\Pengurus;
use App\Models\Periode;
use App\Models\PeriodeKas;
use App\Models\PermintaanTutor;
use App\Models\Prestasi;
use App\Models\Produk;
use App\Models\ProgramKerja;
use App\Models\TransaksiKeuangan;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;

/**
 * Menampilkan ringkasan dashboard Panel Pengurus HIMASTI.
 */
class DashboardController extends Controller
{
    use HandlesAdminContext;

    public function dashboard(Request $request)
    {
        $akun = $this->akun($request);

        $prokerQuery = ProgramKerja::with('divisi');
        if ($akun->peran === 'Ketua Divisi') {
            $prokerQuery->where('divisi_id', $akun->divisi_id);
        }
        $lpjPerluTindakan = $prokerQuery->get()
            ->filter(fn (ProgramKerja $p) => $p->lpjTerlambat())
            ->map(fn (ProgramKerja $p) => [
                'id' => $p->id,
                'nama' => $p->nama,
                'divisi_nama' => $p->divisi?->nama ?? 'Divisi HIMASTI',
                'tanggal_selesai' => $p->tanggal_selesai->format('d M Y'),
                'hari_terlambat' => $p->hariTerlambatLpj(),
            ])->values();

        $pemasukan = (int) TransaksiKeuangan::where('jenis', 'Pemasukan')->sum('nominal');
        $pengeluaran = (int) TransaksiKeuangan::where('jenis', 'Pengeluaran')->sum('nominal');
        $latestPeriodeKas = PeriodeKas::orderByDesc('tahun')->orderByDesc('bulan')->first();
        $kasBelumBayar = $latestPeriodeKas
            ? PembayaranKasKelas::where('periode_kas_id', $latestPeriodeKas->id)
                ->where('status', PembayaranKasKelas::STATUS_BELUM)->count()
            : 0;

        $periodeAktifDash = Periode::where('aktif', true)->orderBy('id')->first();
        $summary = [
            'lpj_terlambat' => $lpjPerluTindakan->count(),
            'bayar_pending' => PendaftaranEvent::where('status', 'Menunggu Verifikasi')->count(),
            'bank_soal_pending' => BankSoal::where('status', 'Menunggu Persetujuan')->count(),
            'tutor_pending' => PermintaanTutor::whereIn('status', ['Menunggu', 'Mencari Tutor'])->count(),
            'prestasi_pending' => Prestasi::where('status', 'Menunggu Verifikasi')->count(),
            'aspirasi_baru' => Aspirasi::whereIn('status', ['Baru', 'Diproses'])->count(),
            'kerja_sama_baru' => KerjaSama::where('status', 'Baru')->count(),
            'oprec_pending' => PendaftarOprec::where('status', 'Diproses')->count(),
            'pemira_total' => Pemira::count(),
            'kas_belum_bayar' => $kasBelumBayar,
            'kas_periode_nama' => $latestPeriodeKas?->nama,
            'anggota_aktif' => Anggota::where('status', Anggota::STATUS_AKTIF)->count(),
            'saldo' => $pemasukan - $pengeluaran,
            'pengurus_total' => Pengurus::when($periodeAktifDash, fn ($q) => $q->where('periode_id', $periodeAktifDash->id))->count(),
            'proker_berjalan' => ProgramKerja::where('status', 'Berjalan')->count(),
            'oprec_total' => PendaftarOprec::count(),
            'oprec_perlu_seleksi' => PendaftarOprec::whereIn('status', ['Baru', 'Diproses', 'Menunggu'])->count(),
            'aspirasi_lewat_2_hari' => Aspirasi::whereIn('status', ['Baru', 'Diproses'])
                ->where('dibuat_pada', '<', Carbon::now()->subDays(2))->count(),
            'produk_perlu_update' => Produk::where('status', 'Habis')->count(),
            'konten_menunggu' => Berita::where('status', '!=', 'Terbit')->count(),
        ];

        $prokerPerDivisi = Divisi::when($periodeAktifDash, fn ($q) => $q->where('periode_id', $periodeAktifDash->id))
            ->orderBy('id')
            ->get()
            ->map(function (Divisi $d) {
                $rows = ProgramKerja::where('divisi_id', $d->id)->get();
                $selesai = $rows->where('status', 'Selesai');

                return [
                    'id' => $d->id,
                    'nama' => preg_replace('/^Divisi\s+/i', '', (string) $d->nama),
                    'total' => $rows->count(),
                    'selesai' => $selesai->count(),
                    'berjalan' => $rows->where('status', 'Berjalan')->count(),
                    'lpj_masuk' => $selesai->filter(fn ($p) => ! empty($p->file_lpj))->count(),
                    'lpj_target' => $selesai->count(),
                ];
            })->values();

        $logTerbaru = $akun->bolehAkses('log_aktivitas')
            ? LogAktivitas::with('akun')->orderByDesc('waktu')->limit(6)->get()->map(fn ($l) => [
                'id' => $l->id,
                'aktivitas' => $l->aktivitas,
                'modul' => $l->modul,
                'pengurus' => $l->akun?->nama ?? 'Sistem',
                'waktu' => optional($l->waktu)->format('d M Y H:i'),
            ])
            : collect();

        return Inertia::render('himasti/Admin/Dashboard', [
            'summary' => $summary,
            'lpjPerluTindakan' => $lpjPerluTindakan,
            'logTerbaru' => $logTerbaru,
            'prokerPerDivisi' => $prokerPerDivisi,
        ]);
    }
}
