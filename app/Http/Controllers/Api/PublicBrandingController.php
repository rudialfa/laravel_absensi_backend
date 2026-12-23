<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Brand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * B1: GET /api/public/branding - nama, tagline, logo, ikon, warna, kontak dukungan.
 * Aplikasi HP menyimpan hasilnya dan membandingkan "version"; kirim ?v=<versi> untuk jawaban ringkas bila tidak berubah.
 */
class PublicBrandingController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $data = Brand::forApi();
        $etag = '"brand-' . $data['version'] . '"';

        if ((int) $request->query('v') === $data['version']) {
            return response()->json(['status' => true, 'message' => 'Tidak berubah', 'data' => ['version' => $data['version'], 'changed' => false]])
                ->header('ETag', $etag);
        }

        return response()->json(['status' => true, 'message' => 'Identitas aplikasi', 'data' => $data + ['changed' => true]])
            ->header('Cache-Control', 'public, max-age=300')
            ->header('ETag', $etag);
    }
}
