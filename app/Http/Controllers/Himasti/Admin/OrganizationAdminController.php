<?php

namespace App\Http\Controllers\Himasti\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Himasti\Admin\Concerns\HandlesAdminContext;
use App\Models\BannerBeranda;
use App\Models\Divisi;
use App\Models\PengaturanSitus;
use App\Models\Pengurus;
use App\Models\Periode;
use App\Services\ImageUploadService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Mengelola profil organisasi, periode kabinet, divisi, pengurus, dan banner beranda.
 */
class OrganizationAdminController extends Controller
{
    use HandlesAdminContext;

    public function profilKepengurusan(Request $request)
    {
        $tab = $request->query('tab', 'profil');
        $site = PengaturanSitus::aktif();
        $periodes = Periode::withCount(['divisi', 'pengurus'])->orderByDesc('tahun_mulai')->get();
        $periodeAktif = $periodes->firstWhere('aktif', true);

        return Inertia::render('himasti/Admin/ProfilKepengurusan', [
            'tab' => in_array($tab, ['profil', 'periode', 'divisi', 'pengurus', 'banner'], true) ? $tab : 'profil',
            'profilForm' => [
                'tentang' => $site->tentang ?? '',
                'visi' => $site->visi ?? '',
                'misi' => $site->misi ?? '',
            ],
            'periodeAktifId' => $periodeAktif?->id,
            'periodes' => $periodes->map(fn ($p) => [
                'id' => $p->id,
                'nama' => $p->nama,
                'tahun_mulai' => $p->tahun_mulai,
                'tahun_selesai' => $p->tahun_selesai,
                'aktif' => (bool) $p->aktif,
                'divisi_count' => $p->divisi_count,
                'pengurus_count' => $p->pengurus_count,
            ]),
            'divisis' => Divisi::with('periode')->orderByDesc('periode_id')->orderBy('id')->get()->map(fn ($d) => [
                'id' => $d->id,
                'nama' => $d->nama,
                'deskripsi' => $d->deskripsi,
                'periode_id' => $d->periode_id,
                'periode_nama' => $d->periode?->nama,
                'periode_aktif' => (bool) $d->periode?->aktif,
                'pengelola_akademik' => (bool) $d->pengelola_akademik,
                'image_url' => $d->image_url,
            ]),
            'pengurusList' => Pengurus::with(['periode', 'divisi'])->orderByDesc('periode_id')->orderBy('urutan')->get()->map(fn ($pg) => [
                'id' => $pg->id,
                'nama' => $pg->nama,
                'jabatan' => $pg->jabatan,
                'periode_nama' => $pg->periode?->nama,
                'periode_aktif' => (bool) $pg->periode?->aktif,
                'divisi_nama' => $pg->divisi?->nama ?? 'Inti',
                'image_url' => $pg->image_url,
            ]),
            'banners' => BannerBeranda::orderBy('urutan')->get()->map(fn ($b) => [
                'id' => $b->id,
                'judul' => $b->judul,
                'tautan' => $b->tautan,
                'tampil_mulai' => $b->tampil_mulai->format('d M Y'),
                'tampil_sampai' => $b->tampil_sampai->format('d M Y'),
                'urutan' => $b->urutan,
                'image_url' => $b->image_url,
            ]),
        ]);
    }

    public function updateProfilOrganisasi(Request $request)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'tentang' => ['required', 'string'],
            'visi' => ['required', 'string'],
            'misi' => ['required', 'string'],
        ]);
        PengaturanSitus::firstOrCreate([])->update($data);
        ImageUploadService::flushPublicCaches();
        $akun->catatLog('Profil & Kepengurusan', 'Memperbarui Profil, Visi & Misi', 'Profil organisasi HIMASTI diperbarui.');

        return redirect()->route('admin.profil_kepengurusan', ['tab' => 'profil'])->with('success', 'Profil, visi, dan misi HIMASTI berhasil disimpan.');
    }

    public function storePeriode(Request $request)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:120'],
            'tahun_mulai' => ['required', 'integer', 'min:2010', 'max:2040'],
            'tahun_selesai' => ['required', 'integer', 'gte:tahun_mulai', 'max:2045'],
            'aktif' => ['nullable', 'boolean'],
        ]);

        DB::transaction(function () use ($request, $data) {
            $isAktif = $request->boolean('aktif');
            if ($isAktif) {
                Periode::query()->update(['aktif' => false]);
            }
            Periode::create([
                'nama' => $data['nama'],
                'tahun_mulai' => $data['tahun_mulai'],
                'tahun_selesai' => $data['tahun_selesai'],
                'aktif' => $isAktif,
            ]);
        });

        $akun->catatLog('Profil & Kepengurusan', 'Menambah Periode Kepengurusan', "Periode {$data['nama']} ditambahkan.");

        return redirect()->route('admin.profil_kepengurusan', ['tab' => 'periode'])->with('success', 'Periode kepengurusan berhasil ditambahkan.');
    }

    public function aktifkanPeriode(Request $request, Periode $periode)
    {
        $akun = $this->akun($request);
        DB::transaction(function () use ($periode) {
            Periode::query()->update(['aktif' => false]);
            $periode->update(['aktif' => true]);
        });
        $akun->catatLog('Profil & Kepengurusan', 'Mengaktifkan Periode', "Periode aktif kini: {$periode->nama}.");

        return redirect()->route('admin.profil_kepengurusan', ['tab' => 'periode'])->with('success', "Periode {$periode->nama} kini aktif. Periode lainnya menjadi arsip hanya-baca.");
    }

    public function storeDivisi(Request $request)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'periode_id' => ['required', 'exists:periode,id'],
            'nama' => ['required', 'string', 'max:120'],
            'deskripsi' => ['nullable', 'string'],
            'pengelola_akademik' => ['nullable', 'boolean'],
            'foto' => ImageUploadService::imageRules(false, 2048),
        ], ImageUploadService::validationMessages('foto', 2));

        $periode = Periode::findOrFail($data['periode_id']);
        if ($periode->adalahArsip()) {
            return back()->with('error', 'Periode arsip bersifat hanya-baca dan tidak dapat diubah.');
        }

        $foto = $request->hasFile('foto') ? ImageUploadService::upload($request->file('foto'), 'divisi') : null;
        Divisi::create([
            'periode_id' => $periode->id,
            'nama' => $data['nama'],
            'deskripsi' => $data['deskripsi'] ?? null,
            'foto' => $foto,
            'pengelola_akademik' => $request->boolean('pengelola_akademik'),
        ]);
        $akun->catatLog('Profil & Kepengurusan', 'Menambah Divisi', "Divisi {$data['nama']} ditambahkan.");

        return redirect()->route('admin.profil_kepengurusan', ['tab' => 'divisi'])->with('success', 'Divisi berhasil ditambahkan.');
    }

    public function updateDivisiFoto(Request $request, Divisi $divisi)
    {
        $akun = $this->akun($request);
        if ($divisi->periode && $divisi->periode->adalahArsip()) {
            return back()->with('error', 'Periode arsip bersifat hanya-baca.');
        }
        $request->validate(['foto' => ImageUploadService::imageRules(true, 2048)], ImageUploadService::validationMessages('foto', 2));
        $divisi->update(['foto' => ImageUploadService::replace($divisi->foto, $request->file('foto'), 'divisi')]);
        $akun->catatLog('Profil & Kepengurusan', 'Mengganti Foto Divisi', "Foto divisi {$divisi->nama} diperbarui.");

        return redirect()->route('admin.profil_kepengurusan', ['tab' => 'divisi'])->with('success', "Foto divisi {$divisi->nama} berhasil diperbarui.");
    }

    public function deleteDivisi(Request $request, Divisi $divisi)
    {
        $akun = $this->akun($request);
        if ($divisi->periode && $divisi->periode->adalahArsip()) {
            return back()->with('error', 'Data divisi pada periode arsip bersifat hanya-baca dan tidak dapat dihapus.');
        }
        $nama = $divisi->nama;
        $divisi->delete();
        $akun->catatLog('Profil & Kepengurusan', 'Menghapus Divisi', "Divisi {$nama} dihapus.");

        return redirect()->route('admin.profil_kepengurusan', ['tab' => 'divisi'])->with('success', 'Divisi berhasil dihapus.');
    }

    public function storePengurus(Request $request)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'periode_id' => ['required', 'exists:periode,id'],
            'divisi_id' => ['nullable', 'exists:divisi,id'],
            'nama' => ['required', 'string', 'max:150'],
            'jabatan' => ['required', 'string', 'max:120'],
            'urutan' => ['nullable', 'integer', 'min:1'],
            'foto' => ImageUploadService::imageRules(false, 2048),
        ], ImageUploadService::validationMessages('foto', 2));

        $periode = Periode::findOrFail($data['periode_id']);
        if ($periode->adalahArsip()) {
            return back()->with('error', 'Tidak dapat menambah pengurus pada periode arsip (hanya-baca).');
        }

        $fotoPath = $request->hasFile('foto') ? ImageUploadService::upload($request->file('foto'), 'pengurus') : null;
        Pengurus::create([
            'periode_id' => $periode->id,
            'divisi_id' => $data['divisi_id'] ?: null,
            'nama' => $data['nama'],
            'jabatan' => $data['jabatan'],
            'urutan' => $data['urutan'] ?? 10,
            'foto' => $fotoPath,
        ]);
        $akun->catatLog('Profil & Kepengurusan', 'Menambah Pengurus', "{$data['nama']} ({$data['jabatan']}) ditambahkan.");

        return redirect()->route('admin.profil_kepengurusan', ['tab' => 'pengurus'])->with('success', 'Data pengurus berhasil ditambahkan.');
    }

    public function updatePengurusFoto(Request $request, Pengurus $pengurus)
    {
        $akun = $this->akun($request);
        if ($pengurus->periode && $pengurus->periode->adalahArsip()) {
            return back()->with('error', 'Data pengurus periode arsip tidak dapat diubah.');
        }
        $request->validate(['foto' => ImageUploadService::imageRules(true, 2048)], ImageUploadService::validationMessages('foto', 2));
        $pengurus->update(['foto' => ImageUploadService::replace($pengurus->foto, $request->file('foto'), 'pengurus')]);
        $akun->catatLog('Profil & Kepengurusan', 'Mengganti Foto Pengurus', "Foto {$pengurus->nama} diperbarui.");

        return redirect()->route('admin.profil_kepengurusan', ['tab' => 'pengurus'])->with('success', "Foto {$pengurus->nama} berhasil diperbarui.");
    }

    public function deletePengurus(Request $request, Pengurus $pengurus)
    {
        $akun = $this->akun($request);
        if ($pengurus->periode && $pengurus->periode->adalahArsip()) {
            return back()->with('error', 'Data pengurus periode arsip tidak dapat dihapus.');
        }
        $nama = $pengurus->nama;
        $pengurus->delete();
        $akun->catatLog('Profil & Kepengurusan', 'Menghapus Pengurus', "Pengurus {$nama} dihapus.");

        return redirect()->route('admin.profil_kepengurusan', ['tab' => 'pengurus'])->with('success', 'Data pengurus berhasil dihapus.');
    }

    public function storeBanner(Request $request)
    {
        $akun = $this->akun($request);
        $data = $request->validate([
            'judul' => ['required', 'string', 'max:200'],
            'tautan' => ['nullable', 'string', 'max:255'],
            'tampil_mulai' => ['required', 'date'],
            'tampil_sampai' => ['required', 'date', 'after_or_equal:tampil_mulai'],
            'urutan' => ['nullable', 'integer', 'min:1'],
            'gambar' => ImageUploadService::imageRules(false, 2048),
        ], ImageUploadService::validationMessages('gambar', 2));

        $gambar = $request->hasFile('gambar') ? ImageUploadService::upload($request->file('gambar'), 'banner') : null;
        BannerBeranda::create([
            ...$data,
            'gambar' => $gambar,
            'urutan' => $data['urutan'] ?? 1,
        ]);
        ImageUploadService::flushPublicCaches();
        $akun->catatLog('Banner Beranda', 'Menambah Banner Terjadwal', "Banner \"{$data['judul']}\" ditambahkan.");

        return redirect()->route('admin.profil_kepengurusan', ['tab' => 'banner'])->with('success', 'Banner beranda terjadwal berhasil ditambahkan.');
    }

    public function updateBannerFoto(Request $request, BannerBeranda $banner)
    {
        $akun = $this->akun($request);
        $request->validate(['gambar' => ImageUploadService::imageRules(true, 2048)], ImageUploadService::validationMessages('gambar', 2));
        $banner->update(['gambar' => ImageUploadService::replace($banner->gambar, $request->file('gambar'), 'banner')]);
        $akun->catatLog('Banner Beranda', 'Mengganti Gambar Banner', "Gambar banner \"{$banner->judul}\" diperbarui.");

        return redirect()->route('admin.profil_kepengurusan', ['tab' => 'banner'])->with('success', 'Gambar banner berhasil diganti.');
    }

    public function deleteBanner(Request $request, BannerBeranda $banner)
    {
        $akun = $this->akun($request);
        $judul = $banner->judul;
        $banner->delete();
        $akun->catatLog('Banner Beranda', 'Menghapus Banner', "Banner \"{$judul}\" dihapus.");

        return redirect()->route('admin.profil_kepengurusan', ['tab' => 'banner'])->with('success', 'Banner berhasil dihapus.');
    }
}
