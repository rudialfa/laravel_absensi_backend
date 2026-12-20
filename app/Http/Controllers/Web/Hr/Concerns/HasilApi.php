<?php

namespace App\Http\Controllers\Web\Hr\Concerns;

/**
 * W3: sebagian controller API lama (pinjaman) mengembalikan kesalahan validasi sebagai
 * {"success": false, "errors": {...}} tanpa "message". Trait ini mengambil pesan pertama yang bisa dibaca.
 */
trait HasilApi
{
    protected function pesanApi(array $hasil, string $bawaan): string
    {
        $b = $hasil['body'] ?? [];
        if (! empty($b['errors']) && is_array($b['errors'])) {
            $pertama = collect($b['errors'])->flatten()->first();
            if ($pertama) {
                return (string) $pertama;
            }
        }
        $m = (string) ($b['message'] ?? '');

        return $m !== '' && $m !== 'Validasi gagal' ? $m : $bawaan;
    }

    protected function selesaiApi(array $hasil, string $tujuan, string $pesanOk)
    {
        if ($hasil['ok']) {
            return redirect($tujuan)->with('success', (string) ($hasil['body']['message'] ?? $pesanOk));
        }

        return back()->withInput()->with('error', $this->pesanApi($hasil, 'Gagal disimpan.'));
    }
}
