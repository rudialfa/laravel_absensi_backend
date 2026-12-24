<?php

namespace App\Support\Pdf;

use App\Models\Company;
use Illuminate\Support\Facades\DB;

/**
 * C3: kop surat lembaga untuk semua PDF (perusahaan, sekolah, pondok / TPQ).
 *   nama, alamat (+ kota), kontak (telepon, email, NPSN untuk sekolah), logo (data URI, supaya dompdf tidak perlu akses berkas / internet).
 */
class Kop
{
    /** @return array{nama: ?string, alamat: ?string, kontak: ?string, logo: ?string, jenis: ?string} */
    public static function untuk($company = null): array
    {
        if (! $company instanceof Company) {
            $id = is_object($company) ? data_get($company, 'id') : (is_numeric($company) ? (int) $company : null);
            $company = $id ? Company::find($id) : null;
        }
        $company ??= auth()->user()?->company;
        if (! $company) {
            return ['nama' => null, 'alamat' => null, 'kontak' => null, 'logo' => null, 'jenis' => null];
        }

        $unit = null;
        if ($company->type === 'school') {
            $unit = DB::table('school_units')->where('company_id', $company->id)->where('is_active', true)->orderBy('id')->first();
        }

        $alamat = trim((string) ($company->address ?: $unit?->address));
        $kota = trim((string) $company->getAttribute('city'));
        if ($kota !== '' && ! str_contains(mb_strtolower($alamat), mb_strtolower($kota))) {
            $alamat = trim($alamat . ', ' . $kota, ', ');
        }
        $telp = trim((string) ($unit?->phone ?: $company->getAttribute('phone')));
        $kontak = array_values(array_filter([
            $telp !== '' ? 'Telp. ' . $telp : null,
            $company->email ? 'Email: ' . $company->email : null,
            $unit?->npsn ? 'NPSN ' . $unit->npsn : null,
        ]));

        return [
            'nama' => (string) $company->name,
            'alamat' => $alamat !== '' ? $alamat : null,
            'kontak' => $kontak ? implode('  |  ', $kontak) : null,
            'logo' => self::logo((string) $company->getAttribute('image_url')),
            'jenis' => (string) $company->type,
        ];
    }

    /** Logo lembaga sebagai data URI (png / jpg / gif). Berkas tidak ada / terlalu besar / bukan gambar = tanpa logo. */
    public static function logo(string $path): ?string
    {
        $path = ltrim(trim($path), '/');
        if ($path === '' || str_starts_with($path, 'http')) {
            return null;
        }
        $file = public_path($path);
        if (! is_file($file) || filesize($file) > 1024 * 1024) {
            return null;
        }
        $mime = @mime_content_type($file) ?: '';
        if (! in_array($mime, ['image/png', 'image/jpeg', 'image/gif'], true)) {
            return null;
        }

        return 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($file));
    }
}
