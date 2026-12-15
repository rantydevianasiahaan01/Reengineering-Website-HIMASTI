<?php

namespace App\Http\Controllers\Himasti\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Himasti\Admin\Concerns\HandlesAdminContext;
use App\Models\BankSoal;
use App\Models\KalenderAkademik;
use App\Models\PermintaanTutor;
use App\Models\Prestasi;
use App\Services\ImageUploadService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;

/**
 * Mengelola modul Akademik (Bank Soal, Tutor, Kalender) dan Prestasi Mahasiswa.
 */
class AcademicAchievementAdminController extends Controller
{
    use HandlesAdminContext;

    public function akademik(Request $request)
    {
        $tab = $request->query('tab', 'bank-soal');

        return Inertia::render('himasti/Admin/Akademik', [
            'tab' => in_array($tab, ['bank-soal', 'kalender'], true) ? $tab : 'bank-soal',
            'bankSoals' => BankSoal::with(['pengunggah', 'penyetuju'])->orderByDesc('created_at')->get()->map(fn ($b) => [
                'id' => $b->id,
                'kode' => sprintf('AKD-%03d', $b->id),
                'mata_kuliah' => $b->mata_kuliah,
                'semester' => $b->semester,
                'tahun' => $b->tahun,
                'status' => $b->status,
                'alasan_tolak' => $b->alasan_tolak,
                'pengunggah' => $b->pengunggah?->nama ?? 'Pengurus',
                'tanggal' => optional($b->created_at)->format('d M Y') ?? '-',
                'download_url' => route('file.bank_soal', $b),
            ]),
            'agendas' => KalenderAkademik::orderBy('tanggal_mulai')->get()->map(fn ($a) => [
                'id' => $a->id,
                'judul' => $a->judul,
                'jenis' => $a->jenis,
                'tanggal_mulai' => $a->tanggal_mulai->format('d M Y'),
                'tanggal_selesai' => $a->tanggal_selesai->format('d M Y'),
            ]),
        ]);
    }

    public function exportBankSoalCsv(Request $request)
    {
        $akun = $this->akun($request);
        $rows = BankSoal::with('pengunggah')->orderByDesc('created_at')->get();

        $akun->catatLog('Akademik', 'Ekspor CSV Bank Soal', "Ekspor {$rows->count()} data bank soal.");

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Kode', 'Mata Kuliah', 'Semester', 'Tahun', 'Pengunggah', 'Tanggal', 'Status', 'Alasan Tolak']);
            foreach ($rows as $b) {
                fputcsv($out, [
                    sprintf('AKD-%03d', $b->id),
                    $b->mata_kuliah,
                    'Semester '.$b->semester,
                    $b->tahun,
                    $b->pengunggah?->nama ?? 'Pengurus',
                    optional($b->created_at)->format('Y-m-d') ?? '-',
                    $b->status,
                    $b->alasan_tolak ?? '-',
                ]);
            }
            fclose($out);
        }, 'Bank_Soal_HIMASTI_'.date('Ymd').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function storeBankSoalAdmin(Request $request)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'mata_kuliah' => ['required', 'string', 'max:150'],
            'semester' => ['required', 'integer', 'min:1', 'max:8'],
            'tahun' => ['required', 'integer', 'min:2015', 'max:2030'],
            'status' => ['nullable', 'in:Menunggu Persetujuan,Disetujui,Ditolak'],
            'alasan_tolak' => ['nullable', 'string', 'max:500'],
            'file' => ['required', 'file', 'mimes:pdf', 'max:10240'],
        ], [
            'file.mimes' => 'Berkas bank soal wajib berformat PDF.',
            'file.max' => 'Ukuran berkas bank soal maksimal 10 MB.',
        ]);

        $status = $data['status'] ?? 'Disetujui';
        if ($status === 'Ditolak' && empty(trim((string) ($data['alasan_tolak'] ?? '')))) {
            return back()->with('error', 'Alasan penolakan bank soal wajib diisi.');
        }

        $path = $request->file('file')->store('private/bank_soal', 'local');

        $bs = BankSoal::create([
            'mata_kuliah' => trim($data['mata_kuliah']),
            'semester' => (int) $data['semester'],
            'tahun' => (int) $data['tahun'],
            'file' => $path,
            'status' => $status,
            'alasan_tolak' => $status === 'Ditolak' ? trim((string) $data['alasan_tolak']) : null,
            'pengunggah_anggota_id' => null,
            'disetujui_oleh' => $status === 'Menunggu Persetujuan' ? null : $akun->id,
        ]);

        $akun->catatLog('Akademik', 'Menambah Bank Soal', "Bank soal \"{$bs->mata_kuliah}\" ({$bs->tahun}) ditambahkan.");

        return redirect()->route('admin.akademik', ['tab' => 'bank-soal'])
            ->with('success', 'Bank soal berhasil ditambahkan.');
    }

    public function updateBankSoalAdmin(Request $request, BankSoal $bankSoal)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'mata_kuliah' => ['required', 'string', 'max:150'],
            'semester' => ['required', 'integer', 'min:1', 'max:8'],
            'tahun' => ['required', 'integer', 'min:2015', 'max:2030'],
            'status' => ['required', 'in:Menunggu Persetujuan,Disetujui,Ditolak'],
            'alasan_tolak' => ['nullable', 'string', 'max:500'],
            'file' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
        ], [
            'file.mimes' => 'Berkas bank soal wajib berformat PDF.',
            'file.max' => 'Ukuran berkas bank soal maksimal 10 MB.',
        ]);

        if ($data['status'] === 'Ditolak' && empty(trim((string) ($data['alasan_tolak'] ?? '')))) {
            return back()->with('error', 'Alasan penolakan bank soal wajib diisi.');
        }

        $path = $bankSoal->file;
        if ($request->hasFile('file')) {
            $newPath = $request->file('file')->store('private/bank_soal', 'local');
            if ($path && \Illuminate\Support\Facades\Storage::disk('local')->exists($path)) {
                \Illuminate\Support\Facades\Storage::disk('local')->delete($path);
            }
            $path = $newPath;
        }

        $bankSoal->update([
            'mata_kuliah' => trim($data['mata_kuliah']),
            'semester' => (int) $data['semester'],
            'tahun' => (int) $data['tahun'],
            'file' => $path,
            'status' => $data['status'],
            'alasan_tolak' => $data['status'] === 'Ditolak' ? trim((string) $data['alasan_tolak']) : null,
            'disetujui_oleh' => $data['status'] === 'Menunggu Persetujuan' ? null : $akun->id,
        ]);

        $akun->catatLog('Akademik', 'Mengubah Bank Soal', "Bank soal \"{$bankSoal->mata_kuliah}\" diperbarui.");

        return redirect()->route('admin.akademik', ['tab' => 'bank-soal'])
            ->with('success', 'Data bank soal berhasil diperbarui.');
    }

    public function deleteBankSoalAdmin(Request $request, BankSoal $bankSoal)
    {
        $akun = $this->akun($request);
        $judul = $bankSoal->mata_kuliah;
        if ($bankSoal->file && \Illuminate\Support\Facades\Storage::disk('local')->exists($bankSoal->file)) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($bankSoal->file);
        }
        $bankSoal->delete();
        $akun->catatLog('Akademik', 'Menghapus Bank Soal', "Bank soal \"{$judul}\" dihapus.");

        return redirect()->route('admin.akademik', ['tab' => 'bank-soal'])
            ->with('success', 'Bank soal berhasil dihapus.');
    }

    public function moderasiBankSoal(Request $request, BankSoal $bankSoal)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'keputusan' => ['required', 'in:Disetujui,Ditolak'],
            'alasan_tolak' => ['nullable', 'string', 'max:500'],
        ]);

        if ($data['keputusan'] === 'Ditolak' && empty(trim((string) ($data['alasan_tolak'] ?? '')))) {
            return back()->with('error', 'Alasan penolakan bank soal wajib diisi.');
        }

        $bankSoal->update([
            'status' => $data['keputusan'],
            'alasan_tolak' => $data['keputusan'] === 'Ditolak' ? trim($data['alasan_tolak']) : null,
            'disetujui_oleh' => $akun->id,
        ]);
        $akun->catatLog('Akademik', 'Moderasi Bank Soal', "Bank soal \"{$bankSoal->mata_kuliah}\" -> {$data['keputusan']}.");

        return redirect()->route('admin.akademik', ['tab' => 'bank-soal'])->with('success', "Status bank soal diperbarui menjadi {$data['keputusan']}.");
    }

    public function prosesTutor(Request $request, PermintaanTutor $permintaan)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'status' => ['required', 'in:Menunggu,Mencari Tutor,Disetujui,Selesai,Ditolak'],
            'tutor_id' => ['nullable', 'exists:anggota,id'],
            'jadwal' => ['nullable', 'string', 'max:150'],
            'tempat_atau_tautan' => ['nullable', 'string', 'max:255'],
            'alasan_tolak' => ['nullable', 'string', 'max:500'],
        ]);

        $permintaan->update([...$data, 'ditangani_oleh' => $akun->id]);
        $akun->catatLog('Akademik', 'Memproses Permintaan Tutor', "Permintaan #{$permintaan->id} ({$permintaan->mata_kuliah}) -> {$data['status']}.");

        return redirect()->route('admin.akademik', ['tab' => 'tutor'])->with('success', 'Permintaan tutor sebaya berhasil diperbarui.');
    }

    public function buatPengumumanTutor(Request $request, PermintaanTutor $permintaan)
    {
        $akun = $this->akun($request);
        if (! $permintaan->bolehBuatPengumuman()) {
            return redirect()->route('admin.akademik', ['tab' => 'tutor'])
                ->with('error', 'Pengumuman tutor sebaya hanya dapat dibuat untuk permintaan yang berstatus Disetujui.');
        }

        $data = $request->validate(['isi_pengumuman' => ['required', 'string', 'max:2000']]);
        $permintaan->update([
            'isi_pengumuman' => $data['isi_pengumuman'],
            'diumumkan_pada' => Carbon::now(),
            'ditangani_oleh' => $akun->id,
        ]);
        $akun->catatLog('Akademik', 'Membuat Pengumuman Tutor Sebaya', "Pengumuman untuk {$permintaan->mata_kuliah} diterbitkan.");

        return redirect()->route('admin.akademik', ['tab' => 'tutor'])->with('success', 'Pengumuman Tutor Sebaya berhasil diterbitkan ke Portal Anggota.');
    }

    public function storeAgendaKalender(Request $request)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'judul' => ['required', 'string', 'max:200'],
            'jenis' => ['required', 'string', 'max:50'],
            'tanggal_mulai' => ['required', 'date'],
            'tanggal_selesai' => ['required', 'date', 'after_or_equal:tanggal_mulai'],
            'keterangan' => ['nullable', 'string'],
        ]);

        KalenderAkademik::create([...$data, 'dibuat_oleh' => $akun->id]);
        $akun->catatLog('Akademik', 'Menambah Agenda Kalender', "Agenda \"{$data['judul']}\" ditambahkan.");

        return redirect()->route('admin.akademik', ['tab' => 'kalender'])->with('success', 'Agenda kalender akademik berhasil ditambahkan.');
    }

    public function deleteAgendaKalender(Request $request, KalenderAkademik $agenda)
    {
        $akun = $this->akun($request);
        $judul = $agenda->judul;
        $agenda->delete();
        $akun->catatLog('Akademik', 'Menghapus Agenda Kalender', "Agenda \"{$judul}\" dihapus.");

        return redirect()->route('admin.akademik', ['tab' => 'kalender'])->with('success', 'Agenda kalender berhasil dihapus.');
    }

    public function prestasi(Request $request)
    {
        $paginated = Prestasi::with(['anggota', 'verifikator'])->where('status', '!=', 'Menunggu Verifikasi')->orderByDesc('tanggal')->paginate(20);

        return Inertia::render('himasti/Admin/Prestasi', [
            'pending' => Prestasi::with('anggota')->where('status', 'Menunggu Verifikasi')->orderByDesc('created_at')->get()->map(fn ($pr) => [
                'id' => $pr->id,
                'nama_lomba' => $pr->nama_lomba,
                'nama_peraih' => $pr->namaPeraih(),
                'capaian' => $pr->capaian,
                'kategori' => $pr->kategori ?? 'Lomba',
                'tingkat' => $pr->tingkat,
                'tanggal' => optional($pr->tanggal)->format('d M Y'),
                'link_bukti' => $pr->link_bukti ?? '',
                'ringkasan' => $pr->ringkasan ?? '',
                'detail' => $pr->detail ?? '',
                'bukti_url' => $pr->bukti ? route('file.bukti_prestasi', $pr) : null,
                'foto_url' => $pr->foto ? ImageUploadService::resolveUrl($pr->foto) : null,
            ]),
            'semua' => [
                'data' => collect($paginated->items())->map(fn ($s) => [
                    'id' => $s->id,
                    'kode' => 'PRS-'.str_pad((string) $s->id, 3, '0', STR_PAD_LEFT),
                    'nama_peraih' => $s->namaPeraih(),
                    'nim' => $s->anggota?->nim ?? '-',
                    'nama_lomba' => $s->nama_lomba,
                    'capaian' => $s->capaian,
                    'kategori' => $s->kategori ?? 'Lomba',
                    'tingkat' => $s->tingkat,
                    'link_bukti' => $s->link_bukti ?? '',
                    'ringkasan' => $s->ringkasan ?? '',
                    'detail' => $s->detail ?? '',
                    'bukti_url' => $s->bukti ? route('file.bukti_prestasi', $s) : null,
                    'foto_url' => $s->publicImageUrl(),
                    'public_detail_url' => $s->status === 'Disetujui' ? route('prestasi.detail', $s) : null,
                    'status' => $s->status,
                ])->values(),
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'total' => $paginated->total(),
                'prev_page_url' => $paginated->previousPageUrl(),
                'next_page_url' => $paginated->nextPageUrl(),
            ],
        ]);
    }

    public function verifikasiPrestasi(Request $request, Prestasi $prestasi)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'keputusan' => ['required', 'in:Disetujui,Ditolak'],
            'alasan_tolak' => ['nullable', 'string', 'max:500'],
            'link_bukti' => ['nullable', 'url', 'max:500'],
            'kategori' => ['nullable', 'string', 'max:60'],
            'ringkasan' => ['nullable', 'string', 'max:2000'],
            'detail' => ['nullable', 'string', 'max:5000'],
            'foto' => ImageUploadService::imageRules(false, 2048),
        ], ImageUploadService::validationMessages('foto', 2));

        if ($data['keputusan'] === 'Ditolak' && empty(trim((string) ($data['alasan_tolak'] ?? '')))) {
            return back()->with('error', 'Alasan penolakan prestasi wajib diisi.');
        }

        $fotoPath = $prestasi->foto;
        if ($request->hasFile('foto')) {
            $fotoPath = ImageUploadService::replace($prestasi->foto, $request->file('foto'), 'prestasi');
        }

        $prestasi->update([
            'status' => $data['keputusan'],
            'alasan_tolak' => $data['keputusan'] === 'Ditolak' ? trim($data['alasan_tolak']) : null,
            'link_bukti' => array_key_exists('link_bukti', $data) && $data['link_bukti'] ? trim($data['link_bukti']) : $prestasi->link_bukti,
            'kategori' => array_key_exists('kategori', $data) && $data['kategori'] ? trim($data['kategori']) : ($prestasi->kategori ?? 'Lomba'),
            'ringkasan' => array_key_exists('ringkasan', $data) && trim((string) $data['ringkasan']) !== '' ? trim($data['ringkasan']) : $prestasi->ringkasan,
            'detail' => array_key_exists('detail', $data) && trim((string) $data['detail']) !== '' ? trim($data['detail']) : $prestasi->detail,
            'foto' => $fotoPath,
            'diverifikasi_oleh' => $akun->id,
        ]);
        $akun->catatLog('Prestasi', 'Verifikasi Prestasi', "Prestasi \"{$prestasi->nama_lomba}\" -> {$data['keputusan']}.");

        return back()->with('success', "Prestasi \"{$prestasi->nama_lomba}\" kini berstatus {$data['keputusan']}.");
    }

    public function updatePrestasiDetail(Request $request, Prestasi $prestasi)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'link_bukti' => ['nullable', 'url', 'max:500'],
            'kategori' => ['nullable', 'string', 'max:60'],
            'ringkasan' => ['nullable', 'string', 'max:2000'],
            'detail' => ['nullable', 'string', 'max:5000'],
            'foto' => ImageUploadService::imageRules(false, 2048),
        ], ImageUploadService::validationMessages('foto', 2));

        $fotoPath = $prestasi->foto;
        if ($request->hasFile('foto')) {
            $fotoPath = ImageUploadService::replace($prestasi->foto, $request->file('foto'), 'prestasi');
        }

        $prestasi->update([
            'link_bukti' => ! empty(trim((string) ($data['link_bukti'] ?? ''))) ? trim($data['link_bukti']) : null,
            'kategori' => ! empty(trim((string) ($data['kategori'] ?? ''))) ? trim($data['kategori']) : ($prestasi->kategori ?? 'Lomba'),
            'ringkasan' => ! empty(trim((string) ($data['ringkasan'] ?? ''))) ? trim($data['ringkasan']) : null,
            'detail' => ! empty(trim((string) ($data['detail'] ?? ''))) ? trim($data['detail']) : null,
            'foto' => $fotoPath,
        ]);

        $akun->catatLog('Prestasi', 'Memperbarui Detail Prestasi', "Detail & tautan prestasi \"{$prestasi->nama_lomba}\" diperbarui.");

        return back()->with('success', "Detail & tautan prestasi \"{$prestasi->nama_lomba}\" berhasil disimpan.");
    }
}
