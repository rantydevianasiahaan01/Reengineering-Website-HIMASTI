<?php

namespace App\Http\Controllers\Himasti\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Himasti\Admin\Concerns\HandlesAdminContext;
use App\Models\AlbumGaleri;
use App\Models\Berita;
use App\Models\Divisi;
use App\Models\FotoGaleri;
use App\Models\PendaftarOprec;
use App\Models\Periode;
use App\Models\PeriodeOprec;
use App\Services\ImageUploadService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;

/**
 * Mengelola modul Berita & Galeri Foto serta Open Recruitment.
 */
class EditorialAdminController extends Controller
{
    use HandlesAdminContext;

    public function beritaGaleri(Request $request)
    {
        $akun = $this->akun($request);
        $tab = $request->query('tab', 'berita');
        $periodeAktif = Periode::where('aktif', true)->first();

        $beritaQuery = Berita::with(['divisi', 'penulis'])->orderByDesc('created_at');
        $albumQuery = AlbumGaleri::with(['divisi', 'foto'])->orderByDesc('tanggal_kegiatan');
        if ($akun->peran === 'Ketua Divisi') {
            $beritaQuery->where('divisi_id', $akun->divisi_id);
            $albumQuery->where('divisi_id', $akun->divisi_id);
        }

        $divisiList = $akun->peran === 'Ketua Divisi'
            ? Divisi::whereKey($akun->divisi_id)->get(['id', 'nama'])
            : Divisi::when($periodeAktif, fn ($q) => $q->where('periode_id', $periodeAktif->id))->orderBy('nama')->get(['id', 'nama']);

        return Inertia::render('himasti/Admin/BeritaGaleri', [
            'tab' => $tab === 'galeri' ? 'galeri' : 'berita',
            'beritas' => $beritaQuery->get()->map(fn ($b) => [
                'id' => $b->id,
                'judul' => $b->judul,
                'divisi_nama' => $b->divisi?->nama,
                'status' => $b->status,
                'tanggal_terbit' => optional($b->tanggal_terbit)->format('d M Y'),
                'image_url' => $b->image_url,
            ]),
            'albums' => $albumQuery->get()->map(fn ($a) => [
                'id' => $a->id,
                'judul' => $a->judul,
                'divisi_nama' => $a->divisi?->nama,
                'tanggal_kegiatan' => $a->tanggal_kegiatan->format('d M Y'),
                'foto' => $a->foto->map(fn ($f) => [
                    'id' => $f->id,
                    'image_url' => $f->image_url,
                    'keterangan' => $f->keterangan,
                ]),
            ]),
            'divisiList' => $divisiList,
        ]);
    }

    public function storeBerita(Request $request)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'divisi_id' => ['required', 'exists:divisi,id'],
            'judul' => ['required', 'string', 'max:220'],
            'isi' => ['required', 'string'],
            'status' => ['required', 'in:Draf,Terbit'],
            'tanggal_terbit' => ['nullable', 'date'],
            'gambar' => ImageUploadService::imageRules(false, 2048),
        ], ImageUploadService::validationMessages('gambar', 2));

        $this->assertDivisionScope($akun, (int) $data['divisi_id']);
        $gambar = $request->hasFile('gambar') ? ImageUploadService::upload($request->file('gambar'), 'berita') : null;

        Berita::create([
            'divisi_id' => $data['divisi_id'],
            'penulis_id' => $akun->id,
            'judul' => $data['judul'],
            'isi' => $data['isi'],
            'gambar' => $gambar,
            'status' => $data['status'],
            'tanggal_terbit' => $data['tanggal_terbit'] ?? Carbon::today()->toDateString(),
        ]);
        ImageUploadService::flushPublicCaches();
        $akun->catatLog('Berita dan Galeri', 'Menambah Berita', "Berita \"{$data['judul']}\" ({$data['status']}) disimpan.");

        return redirect()->route('admin.berita_galeri', ['tab' => 'berita'])->with('success', 'Berita berhasil disimpan.');
    }

    public function updateBeritaFoto(Request $request, Berita $berita)
    {
        $akun = $this->akun($request);
        $this->assertDivisionScope($akun, (int) $berita->divisi_id);
        $request->validate(['gambar' => ImageUploadService::imageRules(true, 2048)], ImageUploadService::validationMessages('gambar', 2));
        $berita->update(['gambar' => ImageUploadService::replace($berita->gambar, $request->file('gambar'), 'berita')]);
        $akun->catatLog('Berita dan Galeri', 'Mengganti Gambar Berita', "Gambar berita \"{$berita->judul}\" diperbarui.");

        return redirect()->route('admin.berita_galeri', ['tab' => 'berita'])->with('success', 'Gambar berita berhasil diperbarui.');
    }

    public function deleteBerita(Request $request, Berita $berita)
    {
        $akun = $this->akun($request);
        $this->assertDivisionScope($akun, (int) $berita->divisi_id);
        $judul = $berita->judul;
        $berita->delete();
        $akun->catatLog('Berita dan Galeri', 'Menghapus Berita', "Berita \"{$judul}\" dihapus.");

        return redirect()->route('admin.berita_galeri', ['tab' => 'berita'])->with('success', 'Berita berhasil dihapus.');
    }

    public function storeAlbum(Request $request)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'divisi_id' => ['required', 'exists:divisi,id'],
            'judul' => ['required', 'string', 'max:200'],
            'tanggal_kegiatan' => ['required', 'date'],
        ]);
        $this->assertDivisionScope($akun, (int) $data['divisi_id']);
        AlbumGaleri::create($data);
        $akun->catatLog('Berita dan Galeri', 'Membuat Album Galeri', "Album \"{$data['judul']}\" dibuat.");

        return redirect()->route('admin.berita_galeri', ['tab' => 'galeri'])->with('success', 'Album galeri berhasil dibuat.');
    }

    public function uploadFotoAlbum(Request $request, AlbumGaleri $album)
    {
        $akun = $this->akun($request);
        $this->assertDivisionScope($akun, (int) $album->divisi_id);

        $uploaded = [];
        if ($request->hasFile('files')) {
            $request->validate([
                'files' => ['required', 'array', 'min:1'],
                'files.*' => ImageUploadService::imageRules(true, 2048),
                'keterangan' => ['nullable', 'string', 'max:255'],
            ], [
                'files.*.image' => 'Semua berkas galeri harus berupa gambar.',
                'files.*.mimes' => 'Format foto galeri yang didukung hanya JPG, PNG, atau WEBP.',
                'files.*.max' => 'Ukuran setiap foto galeri maksimal 2 MB.',
            ]);
            $uploaded = $request->file('files');
        } else {
            $request->validate([
                'file' => ImageUploadService::imageRules(true, 2048),
                'keterangan' => ['nullable', 'string', 'max:255'],
            ], ImageUploadService::validationMessages('file', 2));
            $uploaded = [$request->file('file')];
        }

        $ket = $request->input('keterangan');
        foreach ($uploaded as $img) {
            $path = ImageUploadService::upload($img, 'galeri');
            FotoGaleri::create([
                'album_id' => $album->id,
                'file' => $path,
                'keterangan' => $ket ?: null,
            ]);
        }

        $jml = count($uploaded);
        $akun->catatLog('Berita dan Galeri', 'Mengunggah Foto Galeri', "{$jml} foto ditambahkan ke album \"{$album->judul}\".");

        return redirect()->route('admin.berita_galeri', ['tab' => 'galeri'])->with('success', "{$jml} foto berhasil diunggah ke album \"{$album->judul}\".");
    }

    public function deleteFotoGaleri(Request $request, FotoGaleri $foto)
    {
        $akun = $this->akun($request);
        $album = $foto->album;
        if ($album) {
            $this->assertDivisionScope($akun, (int) $album->divisi_id);
        }
        $foto->delete();
        $akun->catatLog('Berita dan Galeri', 'Menghapus Foto Galeri', '1 foto galeri dihapus.');

        return redirect()->route('admin.berita_galeri', ['tab' => 'galeri'])->with('success', 'Foto galeri berhasil dihapus.');
    }

    public function oprec(Request $request)
    {
        return Inertia::render('himasti/Admin/Oprec', [
            'periodes' => PeriodeOprec::withCount('pendaftar')->orderByDesc('tanggal_buka')->get()->map(fn ($po) => [
                'id' => $po->id,
                'nama' => $po->nama,
                'tanggal_buka' => $po->tanggal_buka->format('d M Y'),
                'tanggal_tutup' => $po->tanggal_tutup->format('d M Y'),
                'pendaftar_count' => $po->pendaftar_count,
                'sedang_dibuka' => $po->sedangDibuka(),
            ]),
            'pendaftars' => PendaftarOprec::with(['periodeOprec', 'anggota', 'divisiPilihan'])->orderByDesc('created_at')->get()->map(fn ($pf) => [
                'id' => $pf->id,
                'anggota_nama' => $pf->anggota?->nama,
                'anggota_nim' => $pf->anggota?->nim,
                'periode_nama' => $pf->periodeOprec?->nama,
                'divisi_nama' => $pf->divisiPilihan?->nama,
                'alasan' => $pf->alasan,
                'status' => $pf->status,
                'catatan' => $pf->catatan ?? '',
            ]),
        ]);
    }

    public function storePeriodeOprec(Request $request)
    {
        $akun = $this->akun($request);
        $periodeAktif = Periode::where('aktif', true)->firstOrFail();

        $data = $request->validate([
            'nama' => ['required', 'string', 'max:180'],
            'tanggal_buka' => ['required', 'date'],
            'tanggal_tutup' => ['required', 'date', 'after_or_equal:tanggal_buka'],
        ]);

        PeriodeOprec::create(['periode_id' => $periodeAktif->id, ...$data]);
        $akun->catatLog('Open Recruitment', 'Membuka Periode Oprec', "Periode \"{$data['nama']}\" dibuat.");

        return back()->with('success', 'Periode Open Recruitment berhasil ditambahkan.');
    }

    public function updateStatusOprec(Request $request, PendaftarOprec $pendaftar)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'status' => ['required', 'in:Diproses,Wawancara,Diterima,Tidak Diterima'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ]);
        $pendaftar->update($data);
        $akun->catatLog('Open Recruitment', 'Mengubah Status Pendaftar', "Pendaftar #{$pendaftar->id} -> {$data['status']}.");

        return back()->with('success', 'Status pendaftaran Open Recruitment diperbarui.');
    }
}
