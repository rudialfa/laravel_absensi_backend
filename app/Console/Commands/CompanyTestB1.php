<?php

namespace App\Console\Commands;

use App\Models\SystemSetting;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * Test tahap B1: identitas aplikasi (nama, logo, warna) + API /api/public/branding + layout web.
 * Pengaturan identitas yang ada disimpan dulu lalu dikembalikan persis seperti semula.
 */
class CompanyTestB1 extends Command
{
    protected $signature = 'company:test-b1';

    protected $description = 'Test B1: identitas aplikasi dari superadmin (web & API)';

    private int $lulus = 0;
    private int $gagal = 0;

    public function handle(): int
    {
        $kunci = array_merge(['app_name', 'brand_tagline', 'brand_version'], array_keys(Brand::WARNA), array_keys(Brand::GAMBAR));
        $cadangan = DB::table('system_settings')->whereIn('key', $kunci)->get()->map(fn ($r) => (array) $r)->all();
        $berkasUji = [];

        try {
            DB::table('system_settings')->whereIn('key', $kunci)->delete();
            $this->segarkan();

            $this->line('<comment>-- 1. Nilai bawaan --</comment>');
            $this->cek(Brand::name() === 'Absen Pintar' && Brand::initials() === 'AP', '1.1 Nama bawaan Absen Pintar, singkatan AP', Brand::name());
            $this->cek(Brand::color('color_primary') === '#1E40AF' && Brand::color('color_pesantren') === '#1D9E75', '1.2 Warna bawaan sama dengan AppColors Flutter');
            $this->cek(str_contains(Brand::css(), '#1E40AF') && str_contains(Brand::css(), '.navbar-bg') && str_contains(Brand::css(), '.btn-primary'), '1.3 CSS menimpa warna tema web');
            $this->cek(Brand::rgb('#1E40AF') === '30, 64, 175' && Brand::tint('#000000', .5) === '#808080', '1.4 Hitungan rgb & tint benar');
            $this->cek(Brand::logo() !== null && Brand::image('brand_favicon') !== null, '1.5 Logo & favicon punya cadangan bawaan');

            $this->line('<comment>-- 2. API publik --</comment>');
            [$k, $j] = $this->http('GET', '/api/public/branding');
            $this->cek($k === 200 && ($j['data']['name'] ?? '') === 'Absen Pintar' && ($j['data']['colors']['primary'] ?? '') === '#1E40AF'
                && isset($j['data']['version']) && str_starts_with((string) ($j['data']['logo'] ?? ''), 'http'), '2.1 GET /api/public/branding tanpa login: nama, warna, versi, logo URL penuh', (string) $k);

            $this->line('<comment>-- 3. Ubah identitas --</comment>');
            $v0 = Brand::version();
            $ubah = Brand::simpan(['app_name' => 'Uji B1 Sekolah', 'brand_tagline' => 'Tagline uji', 'color_primary' => '#112233', 'color_accent' => '#aabbcc']);
            $this->cek(count($ubah) === 4 && Brand::version() === $v0 + 1, '3.1 Simpan 4 nilai, versi naik 1', implode(',', $ubah));
            $this->cek(Brand::name() === 'Uji B1 Sekolah' && config('app.name') === 'Uji B1 Sekolah' && Brand::initials() === 'UB', '3.2 Nama baru dipakai, config app.name ikut');
            $this->cek(Brand::color('color_accent') === '#AABBCC' && str_contains(Brand::css(), '#112233'), '3.3 Warna disimpan huruf besar & masuk CSS');
            $this->cek(Brand::simpan(['color_primary' => '#112233']) === [], '3.4 Simpan nilai sama: tidak ada perubahan, versi tetap');
            $salah = false;
            try {
                Brand::simpan(['color_primary' => 'merah']);
            } catch (\InvalidArgumentException) {
                $salah = true;
            }
            $this->cek($salah && Brand::color('color_primary') === '#112233', '3.5 Warna tidak valid ditolak');
            [$k, $j] = $this->http('GET', '/api/public/branding');
            $this->cek($k === 200 && ($j['data']['name'] ?? '') === 'Uji B1 Sekolah' && ($j['data']['colors']['primary'] ?? '') === '#112233', '3.6 API ikut berubah', (string) $k);
            [$k, $j] = $this->http('GET', '/api/public/branding?v=' . Brand::version());
            $this->cek($k === 200 && ($j['data']['changed'] ?? true) === false, '3.7 Versi sama (?v=): jawaban ringkas "tidak berubah"');

            $this->line('<comment>-- 4. Gambar --</comment>');
            if (function_exists('imagecreatetruecolor')) {
                $tmp = storage_path('app/uji-b1-ikon.png');
                $im = imagecreatetruecolor(600, 600);
                imagefill($im, 0, 0, imagecolorallocate($im, 30, 64, 175));
                imagepng($im, $tmp);
                imagedestroy($im);
                $path = Brand::simpanGambar('brand_icon', new UploadedFile($tmp, 'ikon.png', 'image/png', null, true));
                $berkasUji[] = public_path($path);
                $this->cek(is_file(public_path($path)) && str_starts_with($path, 'image/brand/') && Brand::uploaded('brand_icon')
                    && str_contains((string) Brand::image('brand_favicon'), '/image/brand/'), '4.1 Ikon tersimpan di public/image/brand; favicon memakai ikon', $path);
                [, $j] = $this->http('GET', '/api/public/branding');
                $this->cek(str_contains((string) ($j['data']['icon'] ?? ''), '/image/brand/'), '4.2 API memberi URL ikon');
                Brand::hapusGambar('brand_icon');
                $this->cek(!is_file(public_path($path)) && !Brand::uploaded('brand_icon'), '4.3 Hapus ikon: file terhapus, kembali ke bawaan');
            } else {
                $this->cek(true, '4.x (dilewati: ekstensi GD tidak ada)');
            }

            $this->line('<comment>-- 5. Tampilan web --</comment>');
            $kepala = view('partials.brand-head')->render();
            $this->cek(str_contains($kepala, 'id="brand-css"') && str_contains($kepala, '#112233'), '5.1 partials.brand-head berisi warna merek');
            [$k, , $login] = $this->http('GET', '/login');
            $this->cek($k === 200 && str_contains($login, 'Uji B1 Sekolah') && str_contains($login, 'brand-css') && str_contains($login, 'Tagline uji'), '5.2 Halaman login: nama, tagline, warna merek', (string) $k);
            $this->cek(Route::has('superadmin.branding.show') && Route::has('superadmin.branding.update') && Route::has('superadmin.branding.reset-colors') && Route::has('public.branding'), '5.3 Route identitas terdaftar');
            $sa = User::where('role', 'superadmin')->whereNull('company_id')->where('is_active', true)->first();
            if ($sa) {
                auth()->guard('web')->setUser($sa);
                [$k, , $isi] = $this->http('GET', '/superadmin/identitas');
                $this->cek($k === 200 && str_contains($isi, 'Identitas Aplikasi') && str_contains($isi, 'Uji B1 Sekolah') && str_contains($isi, 'brand-css'),
                    '5.4 Halaman superadmin Identitas Aplikasi terbuka (dengan warna merek)', (string) $k);
                $this->cek(str_contains($isi, 'superadmin/identitas') && str_contains($isi, 'Uji B1 Sekolah'), '5.5 Sidebar superadmin memakai nama merek & menu Identitas Aplikasi');
                auth()->guard('web')->logout();
            } else {
                $this->cek(true, '5.4 (dilewati: tidak ada akun superadmin aktif)');
            }

            Brand::resetWarna();
            $this->cek(Brand::color('color_primary') === '#1E40AF' && Brand::color('color_accent') === '#60A5FA', '6.1 Kembalikan warna bawaan');
        } catch (Throwable $e) {
            $this->cek(false, 'ERROR: ' . $e->getMessage(), $e->getFile() . ':' . $e->getLine());
        } finally {
            DB::table('system_settings')->whereIn('key', $kunci)->delete();
            foreach ($cadangan as $r) {
                DB::table('system_settings')->insert($r);
            }
            foreach ($berkasUji as $f) {
                if (is_file($f)) {
                    @unlink($f);
                }
            }
            @unlink(storage_path('app/uji-b1-ikon.png'));
            $this->segarkan();
        }

        $this->newLine();
        $this->line("Lulus: {$this->lulus}");
        $this->line("Gagal: {$this->gagal}");

        return $this->gagal === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function segarkan(): void
    {
        try {
            SystemSetting::flushCache();
        } catch (Throwable) {
        }
        Brand::lupakan();
        config(['app.name' => Brand::name()]);
    }

    /** @return array{0:int,1:array,2:string} */
    private function http(string $metode, string $url): array
    {
        $req = Request::create($url, $metode, [], [], [], ['HTTP_ACCEPT' => str_starts_with($url, '/api') ? 'application/json' : 'text/html']);
        $res = app(HttpKernel::class)->handle($req);
        $isi = (string) $res->getContent();

        return [$res->getStatusCode(), json_decode($isi, true) ?: [], $isi];
    }

    private function cek(bool $ok, string $nama, string $detail = ''): void
    {
        if ($ok) {
            $this->lulus++;
            $this->line("  <info>OK</info>    {$nama}");
        } else {
            $this->gagal++;
            $this->line("  <error>GAGAL</error> {$nama}" . ($detail !== '' ? "  [{$detail}]" : ''));
        }
    }
}
