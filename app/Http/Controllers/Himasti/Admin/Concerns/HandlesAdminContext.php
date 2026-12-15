<?php

namespace App\Http\Controllers\Himasti\Admin\Concerns;

use App\Models\AkunPengurus;
use App\Models\Divisi;
use Illuminate\Http\Request;

/**
 * Konteks pengurus login dan pemeriksaan cakupan divisi pada panel admin HIMASTI.
 */
trait HandlesAdminContext
{
    private function akun(Request $request): AkunPengurus
    {
        return $request->attributes->get('pengurus');
    }

    private function assertDivisionScope(AkunPengurus $akun, int $divisiId): void
    {
        if ($akun->peran === 'Ketua Divisi' && (int) $akun->divisi_id !== $divisiId) {
            abort(403, 'Ketua Divisi hanya dapat mengelola data milik divisinya sendiri.');
        }
    }
}
