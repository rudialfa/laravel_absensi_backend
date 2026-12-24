<?php

namespace App\Http\Controllers\Web\Santri;

use App\Http\Controllers\Api\Santri\SantriMutabaahController;
use App\Http\Controllers\Api\Santri\Santriqurancontroller;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Karyawan\Concerns\PanggilApi;
use App\Support\Web\ApiBridge;
use Illuminate\Http\Request;
use Throwable;

/** C10: mutaba'ah (kartu prestasi ngaji) & Al-Qur'an santri di web — lewat API santri yang sama dengan aplikasi HP. */
class SantriNgajiController extends Controller
{
    use PanggilApi;

    public function ngaji(Request $request)
    {
        $kitab = in_array($request->query('kitab'), ['iqro', 'quran'], true) ? $request->query('kitab') : null;
        $progres = $this->api(SantriMutabaahController::class, 'progress')['body']['data'] ?? [];
        $pg = $this->api(SantriMutabaahController::class, 'index', $this->isi(['kitab' => $kitab, 'per_page' => 20, 'page' => max(1, (int) $request->query('page', 1))]))['body']['data'] ?? [];

        return view('pages.santri.ngaji', ['p' => $progres, 'isi' => $pg['data'] ?? [], 'hal' => $this->hal($pg), 'kitab' => $kitab]);
    }

    public function ngajiExport()
    {
        try {
            $h = $this->unduhApi(SantriMutabaahController::class, 'export', []);
        } catch (Throwable $e) {
            report($e);
            $h = ['ok' => false, 'body' => ['message' => 'PDF gagal dibuat. Coba lagi atau unduh dari aplikasi HP.']];
        }

        return is_array($h) ? redirect()->route('santri.web.ngaji')->with('error', ApiBridge::pesan($h, 'PDF gagal dibuat.')) : $h;
    }

    public function quran()
    {
        $h = $this->api(Santriqurancontroller::class, 'surahList');

        return view('pages.santri.quran', ['ok' => $h['ok'], 'surah' => $h['body']['data']['surah'] ?? [], 'pesan' => ApiBridge::pesan($h, 'Daftar surah belum bisa diambil.')]);
    }

    public function surah(int $number)
    {
        abort_if($number < 1 || $number > 114, 404);
        $h = $this->api(Santriqurancontroller::class, 'surahDetail', [], ['number' => $number]);

        return view('pages.santri.surah', ['ok' => $h['ok'], 's' => $h['body']['data'] ?? [], 'nomor' => $number, 'pesan' => ApiBridge::pesan($h, 'Surah belum bisa diambil.')]);
    }
}
