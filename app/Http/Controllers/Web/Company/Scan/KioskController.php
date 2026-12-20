<?php

namespace App\Http\Controllers\Web\Company\Scan;

use App\Http\Controllers\Controller;

/**
 * H3: halaman kios /kios (tanpa login). Kunci stasiun disimpan di browser PC kios
 * dan dikirim ke API lewat header X-Station-Key; halaman ini sendiri tidak berisi data apa pun.
 */
class KioskController extends Controller
{
    public function __invoke()
    {
        return response()->view('pages.company-scan.kiosk')
            ->header('X-Frame-Options', 'DENY')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'no-store');
    }
}
