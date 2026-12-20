<?php

namespace App\Http\Controllers\Web\Hr\Concerns;

use App\Support\Web\ApiBridge;
use Illuminate\Http\Request;

/**
 * W2: halaman web HR menyimpan data lewat controller API yang SAMA dengan aplikasi HP
 * (validasi, cek bentrok, notifikasi ke karyawan tetap satu sumber).
 * Kesalahan validasi dari API otomatis kembali ke form (nama field form = nama field API).
 */
trait PakaiApi
{
    /** @return array{ok: bool, code: int, body: array} */
    protected function api(Request $request, string $kelas, string $method, array $arg = [], array $isi = []): array
    {
        if ($isi) {
            $request->merge($isi);
        }

        return ApiBridge::json(fn () => app()->call([app($kelas), $method], $arg));
    }

    protected function selesai(array $hasil, string $tujuan, string $pesanOk = 'Tersimpan.')
    {
        if ($hasil['ok']) {
            return redirect($tujuan)->with('success', ApiBridge::pesan($hasil, $pesanOk));
        }

        return back()->withInput()->with('error', ApiBridge::pesan($hasil, 'Gagal disimpan.'));
    }

    protected function pilihan(Request $request, string $nama): ?string
    {
        $v = trim((string) $request->input($nama, ''));

        return $v === '' ? null : $v;
    }
}
