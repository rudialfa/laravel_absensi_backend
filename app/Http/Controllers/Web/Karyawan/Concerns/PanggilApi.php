<?php

namespace App\Http\Controllers\Web\Karyawan\Concerns;

use App\Support\Web\ApiBridge;
use Symfony\Component\HttpFoundation\Response;

/**
 * C8: halaman web karyawan memanggil method controller API karyawan yang SAMA dengan aplikasi HP.
 * Isi request diganti sementara dengan field untuk API (file unggahan ikut apa adanya), lalu dikembalikan.
 */
trait PanggilApi
{
    protected function api(string $kelas, string $metode, array $isi = [], array $arg = []): array
    {
        return $this->dengan($isi, fn () => ApiBridge::json(fn () => app()->call([app($kelas), $metode], $arg)));
    }

    protected function unduhApi(string $kelas, string $metode, array $isi = []): Response|array
    {
        return $this->dengan($isi, fn () => ApiBridge::unduh(fn () => app()->call([app($kelas), $metode])));
    }

    private function dengan(array $isi, \Closure $jalan): mixed
    {
        $r = request();
        $q = $r->query->all();
        $p = $r->request->all();
        $get = $r->isMethod('GET') || $r->isMethod('HEAD');
        $r->query->replace($get ? $isi : []);
        $r->request->replace($get ? [] : $isi);
        try {
            return $jalan();
        } finally {
            $r->query->replace($q);
            $r->request->replace($p);
        }
    }

    /** Data paginasi Laravel dari API → ['sekarang','akhir','total'] untuk pages.hr._pager */
    protected function hal(array $pg): array
    {
        return ['sekarang' => (int) ($pg['current_page'] ?? 1), 'akhir' => (int) ($pg['last_page'] ?? 1), 'total' => (int) ($pg['total'] ?? 0)];
    }

    protected function selesai(array $h, string $route, string $ok, array $param = [])
    {
        if ($h['ok']) {
            return redirect()->route($route, $param)->with('success', ApiBridge::pesan($h, $ok));
        }
        abort_if(($h['code'] ?? 0) === 404, 404);

        return redirect()->route($route, $param)->withInput()->with('error', ApiBridge::pesan($h, 'Permintaan tidak bisa diproses.'));
    }

    /** Buang isian kosong supaya aturan API (prohibited / sometimes) bekerja seperti di aplikasi. */
    protected function isi(array $d): array
    {
        return array_filter($d, fn ($v) => $v !== null && $v !== '');
    }
}
