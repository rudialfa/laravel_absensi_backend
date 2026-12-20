<?php

namespace App\Http\Controllers\Web\School\Concerns;

use App\Support\Web\ApiBridge;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use LogicException;

/**
 * W4: halaman web admin sekolah menyimpan data lewat controller API sekolah yang SAMA dengan aplikasi HP
 * (validasi, kuota paket, aturan kartu/wali, audit tetap satu sumber).
 *
 *  - Jawaban JSON diubah menjadi array (ApiBridge).
 *  - ValidationException dibiarkan lewat: otomatis kembali ke form dengan pesan per kolom.
 *  - Penolakan aturan model/layanan (DomainException, InvalidArgumentException, LogicException) -> pesan, bukan error 500.
 *  - Data milik sekolah lain / tidak ada -> 404 (sama seperti API).
 */
trait PakaiApiSekolah
{
    /** @return array{ok: bool, code: int, body: array} */
    protected function api(Request $request, string $kelas, string $method, array $arg = [], array $isi = []): array
    {
        if ($isi) {
            $request->merge($isi);
        }

        try {
            return ApiBridge::json(fn () => app()->call([app($kelas), $method], $arg));
        } catch (ModelNotFoundException) {
            abort(404);
        } catch (LogicException $e) {
            return ['ok' => false, 'code' => 422, 'body' => ['status' => false, 'message' => $e->getMessage()]];
        }
    }

    protected function pesanApi(array $hasil, string $bawaan): string
    {
        $b = $hasil['body'] ?? [];
        if (! empty($b['errors']) && is_array($b['errors'])) {
            $pertama = collect($b['errors'])->flatten()->first();
            if ($pertama) {
                return (string) $pertama;
            }
        }
        $m = trim((string) ($b['message'] ?? ''));

        return $m !== '' ? $m : $bawaan;
    }

    protected function selesai(array $hasil, string $tujuan, string $pesanOk = 'Tersimpan.')
    {
        if ($hasil['ok']) {
            return redirect($tujuan)->with('success', (string) ($hasil['body']['message'] ?? $pesanOk));
        }

        return back()->withInput(request()->except(['nik', 'kk_number', 'file', '_token']))->with('error', $this->pesanApi($hasil, 'Gagal disimpan.'));
    }

    /** Hanya admin sekolah yang boleh mengubah data (kepala sekolah hanya melihat) - untuk aksi web yang tidak lewat API. */
    protected function hanyaAdmin(Request $request): void
    {
        if ($request->user()->role !== 'admin') {
            abort(403, 'Hanya admin sekolah yang boleh mengubah data ini.');
        }
    }

    protected function bolehUbah(Request $request): bool
    {
        return $request->user()->role === 'admin';
    }
}
