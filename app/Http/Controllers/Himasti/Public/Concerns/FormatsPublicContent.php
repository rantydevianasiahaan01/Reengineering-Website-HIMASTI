<?php

namespace App\Http\Controllers\Himasti\Public\Concerns;

use App\Models\Berita;
use App\Models\Divisi;
use App\Models\EventKegiatan;
use Illuminate\Support\Str;

/**
 * Helper pemformatan data publik bersama untuk controller area publik HIMASTI.
 */
trait FormatsPublicContent
{
    private function normalizeDivisiLabel(string $nama): string
    {
        $low = strtolower($nama);
        if (str_contains($low, 'pendidikan')) {
            return 'Pendidikan';
        }
        if (str_contains($low, 'riset')) {
            return 'Riset dan Teknologi';
        }
        if (str_contains($low, 'kominfo') || str_contains($low, 'komunikasi')) {
            return 'Komunikasi dan Informasi';
        }
        if (str_contains($low, 'humas') || str_contains($low, 'hubungan')) {
            return 'Hubungan Masyarakat';
        }
        if (str_contains($low, 'minat')) {
            return 'Minat dan Bakat';
        }
        if (str_contains($low, 'dana')) {
            return 'Dana dan Usaha';
        }

        return preg_replace('/^Divisi\s+/i', '', $nama);
    }

    private function buildSevenDivisiLinks(?int $periodeId, string $currentKey): array
    {
        $divs = $periodeId
            ? Divisi::where('periode_id', $periodeId)->orderBy('id')->get()
            : Divisi::orderBy('id')->get();

        $findBy = function (array $keywords) use ($divs) {
            return $divs->first(function ($d) use ($keywords) {
                $low = strtolower($d->nama);
                foreach ($keywords as $kw) {
                    if (str_contains($low, $kw)) {
                        return true;
                    }
                }

                return false;
            });
        };

        $ordered = [
            ['key' => 'bph', 'label' => 'Badan Pengurus Harian', 'href' => '/divisi/bph'],
        ];

        $mapDefs = [
            ['label' => 'Pendidikan', 'kw' => ['pendidikan']],
            ['label' => 'Riset dan Teknologi', 'kw' => ['riset']],
            ['label' => 'Komunikasi dan Informasi', 'kw' => ['kominfo', 'komunikasi']],
            ['label' => 'Hubungan Masyarakat', 'kw' => ['humas', 'hubungan']],
            ['label' => 'Minat dan Bakat', 'kw' => ['minat']],
            ['label' => 'Dana dan Usaha', 'kw' => ['dana']],
        ];

        foreach ($mapDefs as $def) {
            $d = $findBy($def['kw']);
            if ($d) {
                $ordered[] = [
                    'key' => (string) $d->id,
                    'label' => $def['label'],
                    'href' => "/divisi/{$d->id}",
                ];
            }
        }

        return array_values(array_filter($ordered, fn ($item) => $item['key'] !== $currentKey));
    }

    private function divisiFigmaMeta(string $label): array
    {
        $low = strtolower($label);
        if (str_contains($low, 'badan pengurus')) {
            return [
                'subtitle' => 'Memimpin dan mengoordinasikan seluruh kegiatan himpunan.',
                'fungsi' => [
                    'Menjalankan program kerja Badan Pengurus Harian selama satu periode kepengurusan.',
                    'Mengembangkan bidang: koordinasi pengurus, administrasi dan arsip, keuangan dan laporan.',
                    'Berkoordinasi dengan seluruh divisi dan Majelis Permusyawaratan Himpunan (MPH).',
                    'Melaporkan pelaksanaan program kerja dan pertanggungjawaban secara terbuka.',
                ],
                'bagian' => ['Koordinasi pengurus', 'Administrasi dan arsip', 'Keuangan dan laporan'],
            ];
        }
        if (str_contains($low, 'pendidikan')) {
            return [
                'subtitle' => 'Mendukung kebutuhan akademik mahasiswa S1 Informatika IT Del.',
                'fungsi' => [
                    'Menjalankan program kerja divisi Pendidikan selama satu periode kepengurusan.',
                    'Mengembangkan bidang: tutor sebaya, bank soal dan materi, serta kelompok belajar.',
                    'Berkoordinasi dengan BPH, dosen prodi, dan divisi lain untuk peningkatan akademik.',
                    'Melaporkan pelaksanaan program kerja akademik secara terbuka.',
                ],
                'bagian' => ['Bank Soal & Materi', 'Tutor Sebaya', 'Study Club & Kalender Akademik'],
            ];
        }
        if (str_contains($low, 'riset')) {
            return [
                'subtitle' => 'Mengembangkan riset, workshop, dan inovasi teknologi mahasiswa Informatika.',
                'fungsi' => [
                    'Menjalankan program kerja divisi Riset dan Teknologi selama satu periode kepengurusan.',
                    'Mengembangkan bidang: workshop teknologi, pembinaan kompetisi, dan proyek rekayasa perangkat lunak.',
                    'Berkoordinasi dengan BPH dan divisi lain untuk mendorong budaya inovasi.',
                    'Melaporkan pelaksanaan program kerja riset dan kompetisi secara terbuka.',
                ],
                'bagian' => ['Workshop & Pelatihan Teknis', 'Pembinaan Lomba (GEMASTIK & ICPC)', 'Inovasi & Proyek Teknologi'],
            ];
        }
        if (str_contains($low, 'komunikasi')) {
            return [
                'subtitle' => 'Mengelola komunikasi, publikasi, media sosial, dan dokumentasi himpunan.',
                'fungsi' => [
                    'Menjalankan program kerja divisi Komunikasi dan Informasi selama satu periode kepengurusan.',
                    'Mengembangkan bidang: media sosial, portal website, publikasi berita, dan dokumentasi galeri.',
                    'Berkoordinasi dengan BPH dan seluruh divisi untuk penyebaran informasi resmi.',
                    'Melaporkan pelaksanaan program kerja publikasi secara terbuka.',
                ],
                'bagian' => ['Media Sosial & Desain Visual', 'Portal Website & Berita', 'Dokumentasi & Galeri Kegiatan'],
            ];
        }
        if (str_contains($low, 'hubungan')) {
            return [
                'subtitle' => 'Menjalin relasi eksternal, kemitraan industri, alumni, dan media partner.',
                'fungsi' => [
                    'Menjalankan program kerja divisi Hubungan Masyarakat selama satu periode kepengurusan.',
                    'Mengembangkan bidang: kerja sama dan sponsor, relasi alumni, serta studi banding antar-himpunan.',
                    'Berkoordinasi dengan BPH dan divisi lain dalam komunikasi pihak eksternal.',
                    'Melaporkan pelaksanaan program kerja kehumasan secara terbuka.',
                ],
                'bagian' => ['Kerja Sama & Media Partner', 'Relasi Alumni & Industri', 'Studi Banding & Kunjungan'],
            ];
        }
        if (str_contains($low, 'minat')) {
            return [
                'subtitle' => 'Mewadahi pengembangan minat, olahraga, seni, dan e-sport mahasiswa.',
                'fungsi' => [
                    'Menjalankan program kerja divisi Minat dan Bakat selama satu periode kepengurusan.',
                    'Mengembangkan bidang: olahraga, seni dan kreativitas, e-sport, serta kebersamaan angkatan.',
                    'Berkoordinasi dengan BPH dan divisi lain untuk menyemarakkan kegiatan non-akademik.',
                    'Melaporkan pelaksanaan program kerja minat dan bakat secara terbuka.',
                ],
                'bagian' => ['Olahraga & E-Sport', 'Seni & Kreativitas', 'Dies Natalis & Kebersamaan'],
            ];
        }
        if (str_contains($low, 'dana')) {
            return [
                'subtitle' => 'Mengelola pendanaan mandiri, HIMASTI Store, dan kewirausahaan mahasiswa.',
                'fungsi' => [
                    'Menjalankan program kerja divisi Dana dan Usaha selama satu periode kepengurusan.',
                    'Mengembangkan bidang: HIMASTI Store (merchandise), dana usaha event, dan kewirausahaan digital.',
                    'Berkoordinasi dengan BPH dan Bendahara dalam transparansi pemasukan dana usaha.',
                    'Melaporkan pelaksanaan program kerja pendanaan secara terbuka.',
                ],
                'bagian' => ['HIMASTI Store (Merchandise)', 'Dana Usaha (Danus) Event', 'Kewirausahaan Digital'],
            ];
        }

        return [
            'subtitle' => "Menjalankan program kerja divisi {$label} HIMASTI IT Del.",
            'fungsi' => [
                "Menjalankan program kerja divisi {$label} selama satu periode kepengurusan.",
                'Berkoordinasi dengan BPH dan divisi lain di lingkungan HIMASTI IT Del.',
                'Melaporkan pelaksanaan program kerja secara terbuka.',
            ],
            'bagian' => ['Perencanaan Program', 'Pelaksanaan Kegiatan', 'Evaluasi & Pelaporan'],
        ];
    }

    private function serializeEvent(EventKegiatan $ev): array
    {
        return [
            'id' => $ev->id,
            'judul' => $ev->judul,
            'deskripsi' => $ev->deskripsi,
            'divisi_nama' => $ev->divisi?->nama,
            'divisi_short' => $ev->divisi ? $this->shortDivisiLabel($ev->divisi->nama) : 'HIMASTI',
            'tanggal' => $ev->tanggal->format('d M Y'),
            'hari' => $ev->tanggal->format('d'),
            'bulan_singkat' => $ev->tanggal->format('M'),
            'waktu' => $ev->waktu,
            'tempat' => $ev->tempat,
            'sasaran_peserta' => $ev->sasaran_peserta,
            'kuota' => (int) $ev->kuota,
            'sisa_kuota' => $ev->sisaKuota(),
            'pendaftar_count' => (int) ($ev->pendaftar_count ?? max(0, (int) $ev->kuota - $ev->sisaKuota())),
            'batas_daftar' => $ev->batas_daftar?->format('d M Y'),
            'batas_daftar_iso' => ($ev->batas_daftar ?? $ev->tanggal)?->copy()->endOfDay()->toIso8601String(),
            'biaya' => (int) $ev->biaya,
            'info_pembayaran' => $ev->info_pembayaran,
            'pendaftaran_masih_dibuka' => $ev->pendaftaranMasihDibuka(),
            'image_url' => $ev->image_url,
        ];
    }

    private function shortDivisiLabel(string $nama): string
    {
        $low = strtolower($nama);
        if (str_contains($low, 'pendidikan')) {
            return 'Pendidikan';
        }
        if (str_contains($low, 'riset')) {
            return 'Riset & Teknologi';
        }
        if (str_contains($low, 'kominfo') || str_contains($low, 'komunikasi')) {
            return 'Kominfo';
        }
        if (str_contains($low, 'humas') || str_contains($low, 'hubungan')) {
            return 'Humas';
        }
        if (str_contains($low, 'minat')) {
            return 'Minat & Bakat';
        }
        if (str_contains($low, 'dana')) {
            return 'Dana & Usaha';
        }
        if (str_contains($low, 'kaderisasi')) {
            return 'BPH';
        }

        return preg_replace('/^Divisi\s+/i', '', $nama);
    }

    private function serializeBerita(Berita $br): array
    {
        $judulLow = strtolower((string) $br->judul);
        $kategori = 'Berita';
        if (str_contains($judulLow, 'lomba') || str_contains($judulLow, 'hackathon') || str_contains($judulLow, 'pendaftaran') || str_contains($judulLow, 'kompetisi')) {
            $kategori = 'Info Lomba';
        } elseif (str_contains($judulLow, 'tips') || str_contains($judulLow, 'kajian') || str_contains($judulLow, 'artikel') || str_contains($judulLow, 'panduan') || str_contains($judulLow, 'karier')) {
            $kategori = 'Artikel';
        }

        $wordCount = str_word_count(strip_tags((string) $br->isi));

        return [
            'id' => $br->id,
            'judul' => $br->judul,
            'isi' => $br->isi,
            'excerpt' => Str::limit(strip_tags((string) $br->isi), 125),
            'kategori' => $kategori,
            'divisi_nama' => $br->divisi?->nama ?? 'HIMASTI',
            'divisi_short' => $br->divisi ? $this->shortDivisiLabel($br->divisi->nama) : 'Kominfo',
            'penulis_nama' => $br->penulis?->nama ?? 'Pengurus HIMASTI',
            'tanggal_terbit' => optional($br->tanggal_terbit)->format('d M Y'),
            'menit_baca' => max(2, (int) ceil($wordCount / 160)),
            'image_url' => $br->image_url,
        ];
    }
}
