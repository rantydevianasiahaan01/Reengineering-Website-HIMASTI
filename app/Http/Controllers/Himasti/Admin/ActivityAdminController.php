<?php

namespace App\Http\Controllers\Himasti\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Himasti\Admin\Concerns\HandlesAdminContext;
use App\Models\Divisi;
use App\Models\EventKegiatan;
use App\Models\PendaftaranEvent;
use App\Models\Periode;
use App\Models\ProgramKerja;
use App\Services\ImageUploadService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Mengelola modul Program Kerja, Event & Pendaftaran, serta Verifikasi Pembayaran.
 */
class ActivityAdminController extends Controller
{
    use HandlesAdminContext;

    public function proker(Request $request)
    {
        $akun = $this->akun($request);
        $periodeAktif = Periode::where('aktif', true)->first();

        $query = ProgramKerja::with(['divisi', 'peninjau'])->orderByDesc('tanggal_mulai');
        if ($akun->peran === 'Ketua Divisi') {
            $query->where('divisi_id', $akun->divisi_id);
        }

        $divisiList = $akun->peran === 'Ketua Divisi'
            ? Divisi::whereKey($akun->divisi_id)->get(['id', 'nama'])
            : Divisi::when($periodeAktif, fn ($q) => $q->where('periode_id', $periodeAktif->id))->orderBy('nama')->get(['id', 'nama']);

        return Inertia::render('himasti/Admin/Proker', [
            'prokers' => $query->get()->map(fn (ProgramKerja $pk) => [
                'id' => $pk->id,
                'nama' => $pk->nama,
                'penanggung_jawab' => $pk->penanggung_jawab,
                'deskripsi' => $pk->deskripsi,
                'divisi_nama' => $pk->divisi?->nama,
                'tanggal_mulai' => $pk->tanggal_mulai->format('d M Y'),
                'tanggal_selesai' => $pk->tanggal_selesai->format('d M Y'),
                'status' => $pk->status,
                'status_tinjauan' => $pk->status_tinjauan,
                'catatan_tinjauan' => $pk->catatan_tinjauan,
                'peninjau_nama' => $pk->peninjau?->nama,
                'lpj_terlambat' => $pk->lpjTerlambat(),
                'hari_terlambat' => $pk->hariTerlambatLpj(),
                'proposal_url' => $pk->file_proposal ? route('file.proker', [$pk, 'proposal']) : null,
                'lpj_url' => $pk->file_lpj ? route('file.proker', [$pk, 'lpj']) : null,
                'image_url' => $pk->image_url,
            ]),
            'divisiList' => $divisiList,
            'canReview' => in_array($akun->peran, ['Super Admin', 'BPH', 'Bendahara'], true),
        ]);
    }

    public function storeProker(Request $request)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'divisi_id' => ['required', 'exists:divisi,id'],
            'nama' => ['required', 'string', 'max:180'],
            'penanggung_jawab' => ['required', 'string', 'max:150'],
            'deskripsi' => ['nullable', 'string'],
            'tanggal_mulai' => ['required', 'date'],
            'tanggal_selesai' => ['required', 'date', 'after_or_equal:tanggal_mulai'],
            'status' => ['required', 'in:Rencana,Berjalan,Selesai,Batal'],
            'gambar' => ImageUploadService::imageRules(false, 2048),
        ], ImageUploadService::validationMessages('gambar', 2));

        $this->assertDivisionScope($akun, (int) $data['divisi_id']);
        $gambar = $request->hasFile('gambar') ? ImageUploadService::upload($request->file('gambar'), 'proker') : null;

        $proker = ProgramKerja::create([
            ...$data,
            'gambar' => $gambar,
            'status_tinjauan' => 'Menunggu Tinjauan',
        ]);
        $akun->catatLog('Program Kerja', 'Menambah Program Kerja', "Proker \"{$proker->nama}\" dibuat.");

        return back()->with('success', 'Program kerja berhasil ditambahkan.');
    }

    public function updateProkerFoto(Request $request, ProgramKerja $proker)
    {
        $akun = $this->akun($request);
        $this->assertDivisionScope($akun, (int) $proker->divisi_id);
        $request->validate(['gambar' => ImageUploadService::imageRules(true, 2048)], ImageUploadService::validationMessages('gambar', 2));
        $proker->update(['gambar' => ImageUploadService::replace($proker->gambar, $request->file('gambar'), 'proker')]);
        $akun->catatLog('Program Kerja', 'Mengganti Gambar Proker', "Gambar \"{$proker->nama}\" diperbarui.");

        return back()->with('success', 'Gambar program kerja berhasil diperbarui.');
    }

    public function updateProkerStatus(Request $request, ProgramKerja $proker)
    {
        $akun = $this->akun($request);
        $this->assertDivisionScope($akun, (int) $proker->divisi_id);
        $data = $request->validate(['status' => ['required', 'in:Rencana,Berjalan,Selesai,Batal']]);
        $proker->update(['status' => $data['status']]);
        $akun->catatLog('Program Kerja', 'Mengubah Status Proker', "Proker \"{$proker->nama}\" -> {$data['status']}.");

        return back()->with('success', 'Status program kerja berhasil diperbarui.');
    }

    public function uploadProkerDokumen(Request $request, ProgramKerja $proker)
    {
        $akun = $this->akun($request);
        $this->assertDivisionScope($akun, (int) $proker->divisi_id);

        $request->validate([
            'jenis' => ['required', 'in:proposal,lpj'],
            'berkas' => ['required', 'file', 'mimes:pdf', 'max:5120'],
        ], [
            'berkas.mimes' => 'Proposal dan LPJ wajib berformat PDF.',
            'berkas.max' => 'Ukuran Proposal/LPJ maksimal 5 MB.',
        ]);

        $path = $request->file('berkas')->store('private/proker', 'local');
        if ($request->input('jenis') === 'lpj') {
            $proker->update(['file_lpj' => $path, 'status_tinjauan' => 'Menunggu Tinjauan']);
            $label = 'LPJ';
        } else {
            $proker->update(['file_proposal' => $path, 'status_tinjauan' => 'Menunggu Tinjauan']);
            $label = 'Proposal';
        }

        $akun->catatLog('Program Kerja', "Mengunggah {$label}", "Unggah {$label} untuk \"{$proker->nama}\".");

        return back()->with('success', "{$label} program kerja berhasil diunggah.");
    }

    public function tinjauProker(Request $request, ProgramKerja $proker)
    {
        $akun = $this->akun($request);
        if (! in_array($akun->peran, ['Super Admin', 'BPH', 'Bendahara'], true)) {
            abort(403, 'Hanya BPH / Super Admin yang berwenang meninjau Proposal dan LPJ.');
        }

        $data = $request->validate([
            'status_tinjauan' => ['required', 'in:Disetujui,Perlu Revisi'],
            'catatan_tinjauan' => ['nullable', 'string', 'max:1500'],
        ]);

        $proker->update([
            'status_tinjauan' => $data['status_tinjauan'],
            'catatan_tinjauan' => $data['catatan_tinjauan'] ?? null,
            'ditinjau_oleh' => $akun->id,
        ]);
        $akun->catatLog('Program Kerja', 'Meninjau Dokumen Proker', "Proker \"{$proker->nama}\" ditandai {$data['status_tinjauan']}.");

        return back()->with('success', "Hasil tinjauan program kerja ({$data['status_tinjauan']}) berhasil disimpan.");
    }

    public function deleteProker(Request $request, ProgramKerja $proker)
    {
        $akun = $this->akun($request);
        $this->assertDivisionScope($akun, (int) $proker->divisi_id);
        $nama = $proker->nama;
        $proker->delete();
        $akun->catatLog('Program Kerja', 'Menghapus Program Kerja', "Proker \"{$nama}\" dihapus.");

        return back()->with('success', 'Program kerja berhasil dihapus.');
    }

    public function event(Request $request)
    {
        $akun = $this->akun($request);
        $periodeAktif = Periode::where('aktif', true)->first();

        $eventQuery = EventKegiatan::with(['divisi', 'pendaftar'])->orderByDesc('tanggal');
        if ($akun->peran === 'Ketua Divisi') {
            $eventQuery->where('divisi_id', $akun->divisi_id);
        }
        $events = $eventQuery->get();

        $selectedEventId = (int) $request->query('event_id', $events->first()?->id ?? 0);
        $selectedEvent = $events->firstWhere('id', $selectedEventId);

        $pendaftars = $selectedEvent
            ? PendaftaranEvent::where('event_id', $selectedEvent->id)->orderByDesc('dibuat_pada')->get()->map(function ($p) {
                $instansiRaw = trim((string) ($p->instansi ?? ''));
                $statusPeserta = '-';
                if (preg_match('/\((Umum|Mahasiswa)\)\s*$/i', $instansiRaw, $m)) {
                    $statusPeserta = ucfirst(strtolower($m[1]));
                } elseif (in_array(strtolower($instansiRaw), ['umum', 'mahasiswa'], true)) {
                    $statusPeserta = ucfirst(strtolower($instansiRaw));
                }

                return [
                    'id' => $p->id,
                    'nomor' => $p->nomor,
                    'nama' => $p->nama,
                    'email' => $p->email,
                    'instansi' => $p->instansi,
                    'status_peserta' => $statusPeserta,
                    'status' => $p->status,
                ];
            })
            : collect();

        $divisiList = $akun->peran === 'Ketua Divisi'
            ? Divisi::whereKey($akun->divisi_id)->get(['id', 'nama'])
            : Divisi::when($periodeAktif, fn ($q) => $q->where('periode_id', $periodeAktif->id))->orderBy('nama')->get(['id', 'nama']);

        return Inertia::render('himasti/Admin/Event', [
            'events' => $events->map(fn ($ev) => [
                'id' => $ev->id,
                'judul' => $ev->judul,
                'divisi_nama' => $ev->divisi?->nama,
                'tanggal' => $ev->tanggal->format('d M Y'),
                'terpakai' => $ev->jumlahTerpakai(),
                'kuota' => (int) $ev->kuota,
                'pendaftaran_dibuka' => (bool) $ev->pendaftaran_dibuka,
                'image_url' => $ev->image_url,
            ]),
            'selectedEvent' => $selectedEvent ? [
                'id' => $selectedEvent->id,
                'judul' => $selectedEvent->judul,
                'export_url' => route('admin.event.export', $selectedEvent),
            ] : null,
            'pendaftars' => $pendaftars,
            'divisiList' => $divisiList,
        ]);
    }

    public function storeEvent(Request $request)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'divisi_id' => ['required', 'exists:divisi,id'],
            'judul' => ['required', 'string', 'max:200'],
            'deskripsi' => ['nullable', 'string'],
            'tanggal' => ['required', 'date'],
            'waktu' => ['required', 'string', 'max:60'],
            'tempat' => ['required', 'string', 'max:200'],
            'status' => ['required', 'in:Draf,Terbit'],
            'pendaftaran_dibuka' => ['nullable', 'boolean'],
            'sasaran_peserta' => ['required', 'in:Anggota saja,Umum'],
            'kuota' => ['required', 'integer', 'min:1'],
            'batas_daftar' => ['nullable', 'date'],
            'biaya' => ['required', 'integer', 'min:0'],
            'info_pembayaran' => ['nullable', 'string'],
            'poster' => ImageUploadService::imageRules(false, 2048),
        ], ImageUploadService::validationMessages('poster', 2));

        $this->assertDivisionScope($akun, (int) $data['divisi_id']);
        $poster = $request->hasFile('poster') ? ImageUploadService::upload($request->file('poster'), 'event') : null;
        $event = EventKegiatan::create([
            ...$data,
            'pendaftaran_dibuka' => $request->boolean('pendaftaran_dibuka', true),
            'poster' => $poster,
        ]);
        $akun->catatLog('Event dan Pendaftaran', 'Menambah Event', "Event \"{$event->judul}\" ({$event->status}) ditambahkan.");

        return back()->with('success', 'Event berhasil disimpan.');
    }

    public function updateEventPoster(Request $request, EventKegiatan $event)
    {
        $akun = $this->akun($request);
        $this->assertDivisionScope($akun, (int) $event->divisi_id);
        $request->validate(['poster' => ImageUploadService::imageRules(true, 2048)], ImageUploadService::validationMessages('poster', 2));
        $event->update(['poster' => ImageUploadService::replace($event->poster, $request->file('poster'), 'event')]);
        $akun->catatLog('Event dan Pendaftaran', 'Mengganti Poster Event', "Poster \"{$event->judul}\" diperbarui.");

        return back()->with('success', 'Poster event berhasil diperbarui.');
    }

    public function toggleEventPendaftaran(Request $request, EventKegiatan $event)
    {
        $akun = $this->akun($request);
        $this->assertDivisionScope($akun, (int) $event->divisi_id);
        $event->update(['pendaftaran_dibuka' => ! $event->pendaftaran_dibuka]);
        $statusText = $event->pendaftaran_dibuka ? 'Dibuka' : 'Ditutup';
        $akun->catatLog('Event dan Pendaftaran', "Pendaftaran Event {$statusText}", "Event \"{$event->judul}\".");

        return back()->with('success', "Pendaftaran event \"{$event->judul}\" kini {$statusText}.");
    }

    public function batalkanPendaftaran(Request $request, PendaftaranEvent $pendaftaran)
    {
        $akun = $this->akun($request);
        $this->assertDivisionScope($akun, (int) $pendaftaran->event->divisi_id);
        $pendaftaran->update(['status' => 'Dibatalkan']);
        $akun->catatLog('Event dan Pendaftaran', 'Membatalkan Pendaftaran', "Nomor {$pendaftaran->nomor} dibatalkan.");

        return back()->with('success', "Pendaftaran {$pendaftaran->nomor} dibatalkan dan kuota otomatis tersedia kembali.");
    }

    public function exportPendaftarExcel(Request $request, EventKegiatan $event)
    {
        $akun = $this->akun($request);
        $this->assertDivisionScope($akun, (int) $event->divisi_id);
        $rows = PendaftaranEvent::where('event_id', $event->id)->orderBy('dibuat_pada')->get();

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Pendaftar Event');
        $sheet->fromArray(['No', 'Nomor Pendaftaran', 'Nama Lengkap', 'Email', 'No HP', 'Status Peserta', 'Instansi', 'Status', 'Tanggal Daftar'], null, 'A1');

        $r = 2;
        foreach ($rows as $i => $row) {
            $instansiRaw = trim((string) ($row->instansi ?? ''));
            $statusPeserta = '-';
            if (preg_match('/\((Umum|Mahasiswa)\)\s*$/i', $instansiRaw, $m)) {
                $statusPeserta = ucfirst(strtolower($m[1]));
            } elseif (in_array(strtolower($instansiRaw), ['umum', 'mahasiswa'], true)) {
                $statusPeserta = ucfirst(strtolower($instansiRaw));
            }
            $sheet->fromArray([
                $i + 1, $row->nomor, $row->nama, $row->email, $row->no_hp ?? '-',
                $statusPeserta, $row->instansi ?? '-', $row->status, optional($row->dibuat_pada)->format('Y-m-d H:i') ?? '-',
            ], null, "A{$r}");
            $r++;
        }

        $akun->catatLog('Event dan Pendaftaran', 'Mengunduh Excel Pendaftar', "Ekspor {$rows->count()} pendaftar untuk \"{$event->judul}\".");

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, 'Pendaftar_Event_'.$event->id.'_'.date('Ymd').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function verifikasiBayar(Request $request)
    {
        return Inertia::render('himasti/Admin/VerifikasiBayar', [
            'pending' => PendaftaranEvent::with('event')->where('status', 'Menunggu Verifikasi')->orderBy('dibuat_pada')->get()->map(fn ($p) => [
                'id' => $p->id,
                'nomor' => $p->nomor,
                'nama' => $p->nama,
                'email' => $p->email,
                'event_judul' => $p->event?->judul,
                'event_biaya' => (int) ($p->event?->biaya ?? 0),
                'bukti_url' => $p->bukti_bayar ? route('file.bukti_bayar', $p) : null,
            ]),
            'riwayat' => PendaftaranEvent::with(['event', 'verifikator'])->whereNotNull('diverifikasi_oleh')->orderByDesc('updated_at')->limit(25)->get()->map(fn ($r) => [
                'id' => $r->id,
                'nomor' => $r->nomor,
                'nama' => $r->nama,
                'event_judul' => $r->event?->judul,
                'status' => $r->status,
                'verifikator' => $r->verifikator?->nama ?? '-',
            ]),
        ]);
    }

    public function aksiVerifikasiBayar(Request $request, PendaftaranEvent $pendaftaran)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'keputusan' => ['required', 'in:setujui,tolak'],
            'alasan_tolak' => ['nullable', 'string', 'max:500'],
        ]);

        if ($data['keputusan'] === 'setujui') {
            $pendaftaran->update(['status' => 'Terdaftar', 'alasan_tolak' => null, 'diverifikasi_oleh' => $akun->id]);
            $akun->catatLog('Verifikasi Pembayaran', 'Menyetujui Bukti Bayar', "Pendaftaran {$pendaftaran->nomor} sah Terdaftar.");

            return back()->with('success', "Bukti pembayaran {$pendaftaran->nomor} disetujui. Status peserta kini: Terdaftar.");
        }

        if (empty(trim((string) ($data['alasan_tolak'] ?? '')))) {
            return back()->with('error', 'Alasan penolakan wajib diisi ketika menolak bukti pembayaran.');
        }

        $pendaftaran->update([
            'status' => 'Ditolak',
            'alasan_tolak' => trim($data['alasan_tolak']),
            'diverifikasi_oleh' => $akun->id,
        ]);
        $akun->catatLog('Verifikasi Pembayaran', 'Menolak Bukti Bayar', "Pendaftaran {$pendaftaran->nomor} ditolak: {$data['alasan_tolak']}");

        return back()->with('success', "Bukti pembayaran {$pendaftaran->nomor} ditolak dengan alasan tercatat.");
    }
}
