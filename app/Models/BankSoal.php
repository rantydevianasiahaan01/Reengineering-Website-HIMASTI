<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankSoal extends Model
{
    protected $table = 'bank_soal';

    protected $fillable = [
        'mata_kuliah', 'semester', 'tahun', 'file', 'status',
        'alasan_tolak', 'pengunggah_anggota_id', 'disetujui_oleh',
    ];

    protected $casts = [
        'semester' => 'integer',
        'tahun' => 'integer',
    ];

    public const JENIS_LIST = ['UTS', 'UAS', 'Kuis', 'Tugas', 'Proyek', 'Praktikum', 'Materi'];

    public function pengunggah(): BelongsTo
    {
        return $this->belongsTo(Anggota::class, 'pengunggah_anggota_id');
    }

    public function penyetuju(): BelongsTo
    {
        return $this->belongsTo(AkunPengurus::class, 'disetujui_oleh');
    }

    /**
     * Tentukan kategori/jenis berkas (UTS, UAS, Kuis, Tugas, Proyek, Praktikum, Materi)
     * dari path berkas & judul mata kuliah tanpa mengubah skema tabel `bank_soal`.
     */
    public function inferJenis(): string
    {
        return self::inferJenisFromText($this->file, $this->mata_kuliah);
    }

    public static function inferJenisFromText(?string $file, ?string $mataKuliah = null): string
    {
        $hay = strtolower(trim(($file ?? '') . ' ' . ($mataKuliah ?? '')));

        if (preg_match('/\buas\b|uas[_-]/i', $hay)) {
            return 'UAS';
        }
        if (preg_match('/\buts\b|uts[_-]/i', $hay)) {
            return 'UTS';
        }
        if (preg_match('/\b(kuis|quiz)\b|kuis[_-]|quiz[_-]/i', $hay)) {
            return 'Kuis';
        }
        if (preg_match('/\btugas\b|tugas[_-]/i', $hay)) {
            return 'Tugas';
        }
        if (preg_match('/\b(proyek|project|tubes)\b|proyek[_-]/i', $hay)) {
            return 'Proyek';
        }
        if (preg_match('/\bpraktikum\b|praktikum[_-]/i', $hay)) {
            return 'Praktikum';
        }

        return 'Materi';
    }

    public static function jenisSortOrder(string $jenis): int
    {
        return match (strtolower(trim($jenis))) {
            'uts' => 1,
            'uas' => 2,
            'kuis', 'quiz' => 3,
            'tugas' => 4,
            'proyek', 'project' => 5,
            'praktikum' => 6,
            default => 7,
        };
    }
}
