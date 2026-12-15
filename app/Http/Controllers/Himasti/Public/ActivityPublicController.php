<?php

namespace App\Http\Controllers\Himasti\Public;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Himasti\Public\Concerns\FormatsPublicContent;
use App\Models\Anggota;
use App\Models\Divisi;
use App\Models\EventKegiatan;
use App\Models\PendaftaranEvent;
use App\Models\Periode;
use App\Models\ProgramKerja;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

/**
 * Menangani halaman publik Program Kerja serta Event & Pendaftaran.
 */
class ActivityPublicController extends Controller
{
    use FormatsPublicContent;

    public function proker(Request $request)
    {
        $periodeAktif = Periode::where('aktif', true)->orderBy('id')->first();
        $query = ProgramKerja::with('divisi.periode');

        if ($request->filled('divisi_id')) {
            $query->where('divisi_id', (int) $request->input('divisi_id'));
        } elseif (! $request->filled('tahun') && $periodeAktif) {
            $query->whereHas('divisi', fn ($q) => $q->where('periode_id', $periodeAktif->id));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('tahun')) {
            $tahun = (int) $request->input('tahun');
            $query->whereBetween('tanggal_mulai', ["{$tahun}-01-01", "{$tahun}-12-31"]);
        }

        $groupOrder = ['BPH' => 0, 'Pendidikan' => 1, 'Riset & Teknologi' => 2, 'Kominfo' => 3, 'Humas' => 4, 'Minat & Bakat' => 5, 'Dana & Usaha' => 6];

        $prokers = $query->orderBy('tanggal_mulai')->get()->map(function ($pk) {
            $low = strtolower((string) ($pk->divisi?->nama ?? ''));
            [$short, $code] = match (true) {
                str_contains($low, 'kaderisasi'), $low === '' => ['BPH', 'BP'],
                str_contains($low, 'pendidikan') => ['Pendidikan', 'PD'],
                str_contains($low, 'riset') => ['Riset & Teknologi', 'RT'],
                str_contains($low, 'kominfo'), str_contains($low, 'komunikasi') => ['Kominfo', 'KM'],
                str_contains($low, 'humas'), str_contains($low, 'hubungan') => ['Humas', 'HM'],
                str_contains($low, 'minat') => ['Minat & Bakat', 'MB'],
                str_contains($low, 'dana') => ['Dana & Usaha', 'DU'],
                default => [preg_replace('/^Divisi\s+/i', '', (string) $pk->divisi?->nama), 'HM'],
            };

            return [
                'id' => $pk->id,
                'nama' => $pk->nama,
                'deskripsi' => $pk->deskripsi,
                'penanggung_jawab' => $pk->penanggung_jawab,
                'status' => $pk->status,
                'divisi_nama' => $pk->divisi?->nama,
                'divisi_short' => $short,
                'divisi_kode' => $code,
                'pelaksanaan' => optional($pk->tanggal_mulai)->translatedFormat('M Y'),
                'tanggal_mulai' => optional($pk->tanggal_mulai)->format('d M Y'),
                'tanggal_selesai' => optional($pk->tanggal_selesai)->format('d M Y'),
                'image_url' => $pk->image_url,
            ];
        })->sortBy(fn ($item) => $groupOrder[$item['divisi_short']] ?? 99)->values();

        $divisiList = Divisi::when($periodeAktif, fn ($q) => $q->where('periode_id', $periodeAktif->id))
            ->orderBy('nama')->get(['id', 'nama']);

        return Inertia::render('himasti/Public/Proker', [
            'prokers' => $prokers,
            'divisiList' => $divisiList,
            'periodeAktifNama' => $periodeAktif ? preg_replace('/^Periode\s+/i', '', $periodeAktif->nama) : '2025/2026',
            'filters' => [
                'divisi_id' => (string) $request->query('divisi_id', ''),
                'status' => (string) $request->query('status', ''),
                'tahun' => (string) $request->query('tahun', ''),
            ],
        ]);
    }

    public function prokerDetail(ProgramKerja $proker)
    {
        $proker->load('divisi.periode');

        return Inertia::render('himasti/Public/ProkerDetail', [
            'proker' => [
                'id' => $proker->id,
                'nama' => $proker->nama,
                'deskripsi' => $proker->deskripsi,
                'penanggung_jawab' => $proker->penanggung_jawab,
                'status' => $proker->status,
                'divisi_nama' => $proker->divisi?->nama,
                'periode_nama' => $proker->divisi?->periode?->nama,
                'tanggal_mulai' => $proker->tanggal_mulai->format('d M Y'),
                'tanggal_selesai' => $proker->tanggal_selesai->format('d M Y'),
                'image_url' => $proker->image_url,
            ],
        ]);
    }

    public function event(Request $request)
    {
        $today = Carbon::today()->toDateString();
        $tab = $request->query('tab', 'mendatang');

        $mendatang = EventKegiatan::with('divisi')
            ->where('status', 'Terbit')
            ->where('tanggal', '>=', $today)
            ->orderBy('tanggal')
            ->get()
            ->map(fn ($ev) => $this->serializeEvent($ev));

        $selesai = EventKegiatan::with('divisi')
            ->where('status', 'Terbit')
            ->where('tanggal', '<', $today)
            ->orderByDesc('tanggal')
            ->get()
            ->map(fn ($ev) => $this->serializeEvent($ev));

        $semuaEvent = EventKegiatan::with('divisi')
            ->where('status', 'Terbit')
            ->orderByDesc('tanggal')
            ->get()
            ->map(fn ($ev) => $this->serializeEvent($ev));

        return Inertia::render('himasti/Public/Event', [
            'mendatang' => $mendatang,
            'selesai' => $selesai,
            'semuaEvent' => $semuaEvent,
            'tab' => $tab === 'selesai' ? 'selesai' : 'mendatang',
        ]);
    }

    public function eventDetail(Request $request, EventKegiatan $event)
    {
        abort_if($event->status !== 'Terbit', 404);
        $event->load('divisi');

        $cekNomor = trim((string) $request->query('cek_nomor', ''));
        $cekEmail = trim((string) $request->query('cek_email', ''));
        $cekHasil = null;
        $cekTidakDitemukan = false;

        if ($cekNomor !== '' && $cekEmail !== '') {
            $rec = PendaftaranEvent::with('event')
                ->where('nomor', $cekNomor)
                ->whereRaw('LOWER(email) = ?', [mb_strtolower($cekEmail)])
                ->first();
            $cekTidakDitemukan = $rec === null;
            if ($rec) {
                $cekHasil = [
                    'nomor' => $rec->nomor,
                    'email' => $rec->email,
                    'status' => $rec->status,
                    'bukti_bayar' => $rec->bukti_bayar_path
                        ? 'Sudah'
                        : (($rec->event?->biaya ?? 0) > 0 ? 'Belum' : 'Gratis'),
                ];
            }
        }

        return Inertia::render('himasti/Public/EventDetail', [
            'event' => $this->serializeEvent($event),
            'cekQuery' => ['nomor' => $cekNomor, 'email' => $cekEmail],
            'cekHasil' => $cekHasil,
            'cekTidakDitemukan' => $cekTidakDitemukan,
        ]);
    }

    public function daftarEvent(Request $request, EventKegiatan $event)
    {
        abort_if($event->status !== 'Terbit', 404);

        $anggotaId = $request->session()->get('anggota_id');
        $anggota = $anggotaId ? Anggota::find($anggotaId) : null;

        if ($event->sasaran_peserta === 'Anggota saja') {
            if (! $anggota) {
                return redirect()->route('login', ['tab' => 'anggota'])
                    ->with('error', 'Event ini khusus Anggota Aktif HIMASTI (S1 Informatika). Silakan masuk menggunakan Akun SDI terlebih dahulu.');
            }
            if (! $anggota->adalahAktif()) {
                return back()->with('error', 'Event khusus anggota hanya dapat diikuti oleh Anggota berstatus Aktif (status Anda: '.$anggota->status.').');
            }
        }

        $validated = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150'],
            'no_hp' => ['required', 'string', 'max:30'],
            'instansi' => ['nullable', 'string', 'max:150'],
        ]);

        try {
            $pendaftaran = DB::transaction(function () use ($event, $anggota, $validated) {
                $lockedEvent = EventKegiatan::whereKey($event->id)->lockForUpdate()->firstOrFail();

                if (! $lockedEvent->pendaftaran_dibuka) {
                    throw new \RuntimeException('Pendaftaran untuk event ini sudah ditutup.');
                }

                if ($lockedEvent->batas_daftar && $lockedEvent->batas_daftar->endOfDay()->isPast()) {
                    throw new \RuntimeException('Batas waktu pendaftaran event sudah berakhir.');
                }

                $terpakai = PendaftaranEvent::where('event_id', $lockedEvent->id)
                    ->whereNotIn('status', ['Ditolak', 'Dibatalkan'])
                    ->count();

                if ($terpakai >= (int) $lockedEvent->kuota) {
                    throw new \RuntimeException('Maaf, kuota peserta event ini sudah penuh.');
                }

                $duplikatQuery = PendaftaranEvent::where('event_id', $lockedEvent->id)
                    ->whereNotIn('status', ['Dibatalkan'])
                    ->where(function ($q) use ($validated, $anggota) {
                        $q->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($validated['email']))]);
                        if ($anggota) {
                            $q->orWhere('anggota_id', $anggota->id);
                        }
                    });

                if ($duplikatQuery->exists()) {
                    throw new \RuntimeException('Email atau NIM Anda sudah terdaftar pada event ini.');
                }

                $statusAwal = $lockedEvent->biaya > 0 ? 'Menunggu Pembayaran' : 'Terdaftar';
                $nomor = 'EVT-'.date('Y').'-'.strtoupper(Str::random(6));

                $instansiInput = trim((string) ($validated['instansi'] ?? ''));

                return PendaftaranEvent::create([
                    'nomor' => $nomor,
                    'event_id' => $lockedEvent->id,
                    'anggota_id' => $anggota?->id,
                    'nama' => $anggota ? $anggota->nama : trim($validated['nama']),
                    'email' => $anggota ? $anggota->email : mb_strtolower(trim($validated['email'])),
                    'no_hp' => trim($validated['no_hp']),
                    'instansi' => $instansiInput !== '' ? $instansiInput : ($anggota ? "Institut Teknologi Del ({$anggota->nim}) - (Mahasiswa)" : '(Umum)'),
                    'status' => $statusAwal,
                    'dibuat_pada' => Carbon::now(),
                ]);
            });
        } catch (\RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('event.cek_status', [
            'nomor' => $pendaftaran->nomor,
            'email' => $pendaftaran->email,
        ])->with('success', "Pendaftaran berhasil! Nomor pendaftaran Anda: {$pendaftaran->nomor}. ".($pendaftaran->status === 'Menunggu Pembayaran' ? 'Silakan unggah bukti pembayaran agar diverifikasi Bendahara.' : 'Status Anda: Terdaftar.'));
    }

    public function cekStatusEvent(Request $request)
    {
        $nomor = trim((string) $request->query('nomor', ''));
        $email = trim((string) $request->query('email', ''));
        $hasil = null;
        $tidakDitemukan = false;

        if ($nomor !== '' && $email !== '') {
            $rec = PendaftaranEvent::with('event')
                ->where('nomor', $nomor)
                ->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])
                ->first();
            $tidakDitemukan = $rec === null;
            if ($rec) {
                $hasil = [
                    'id' => $rec->id,
                    'nomor' => $rec->nomor,
                    'nama' => $rec->nama,
                    'email' => $rec->email,
                    'status' => $rec->status,
                    'alasan_tolak' => $rec->alasan_tolak,
                    'event_judul' => $rec->event?->judul,
                    'event_biaya' => (int) ($rec->event?->biaya ?? 0),
                    'info_pembayaran' => $rec->event?->info_pembayaran,
                ];
            }
        }

        return Inertia::render('himasti/Public/EventStatus', [
            'nomor' => $nomor,
            'email' => $email,
            'hasil' => $hasil,
            'tidakDitemukan' => $tidakDitemukan,
        ]);
    }

    public function unggahBuktiBayar(Request $request, PendaftaranEvent $pendaftaran)
    {
        $request->validate([
            'email_verifikasi' => ['required', 'email'],
            'bukti_bayar' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:2048'],
        ], [
            'bukti_bayar.mimes' => 'Format bukti bayar harus JPG, PNG, WEBP, atau PDF.',
            'bukti_bayar.max' => 'Ukuran berkas bukti bayar maksimal 2 MB.',
        ]);

        if (strcasecmp($pendaftaran->email, trim($request->input('email_verifikasi'))) !== 0) {
            return back()->with('error', 'Email verifikasi tidak cocok dengan data pendaftaran.');
        }

        if (! in_array($pendaftaran->status, ['Menunggu Pembayaran', 'Ditolak'], true)) {
            return back()->with('error', 'Bukti pembayaran tidak dapat diunggah pada status saat ini ('.$pendaftaran->status.').');
        }

        $path = $request->file('bukti_bayar')->store('private/bukti_bayar', 'local');
        $pendaftaran->update([
            'bukti_bayar' => $path,
            'status' => 'Menunggu Verifikasi',
            'alasan_tolak' => null,
        ]);

        return back()->with('success', 'Bukti pembayaran berhasil diunggah. Status Anda kini: Menunggu Verifikasi Bendahara.');
    }
}
