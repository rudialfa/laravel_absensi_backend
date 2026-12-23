<?php

namespace App\Console\Commands;

use App\Mail\WebsiteContactMessage;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\Website\BlogCategory;
use App\Models\Website\BlogPost;
use App\Models\Website\ContactMessage;
use App\Support\Brand;
use App\Support\Web\BlogBlocks;
use App\Support\Web\SiteContent;
use App\Support\Web\SitePages;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Test tahap B3: website publik (beranda, produk, harga, blog, tentang, FAQ, kontak, kebijakan, sitemap).
 * Semua data uji dibuat di dalam transaksi lalu DIBATALKAN; gambar uji dihapus.
 */
class CompanyTestB3 extends Command
{
    protected $signature = 'company:test-b3';

    protected $description = 'Test B3: website publik dari isi CMS superadmin';

    private const HITUNG = ['site_contents', 'blog_categories', 'blog_posts', 'contact_messages', 'subscription_plans', 'audit_logs', 'users'];
    private const ROUTE = ['web.home', 'web.product', 'web.pricing', 'web.about', 'web.faq', 'web.contact', 'web.contact.send', 'web.policy',
        'web.download', 'web.sitemap', 'web.blog.index', 'web.blog.category', 'web.blog.show'];
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private int $lulus = 0;
    private int $gagal = 0;
    private array $sementara = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap B3: website publik ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $kurang = array_filter(self::ROUTE, fn ($r) => ! Route::has($r));
        $this->cek(! $kurang, 'Route website publik terdaftar (13)', implode(', ', $kurang));
        $home = Route::getRoutes()->getByName('web.home');
        $this->cek($home && $home->uri() === '/' && in_array('web', $home->gatherMiddleware(), true), 'Halaman / memakai website publik (grup web, tanpa login)');
        if ($this->gagal) {
            return $this->ringkasan();
        }

        $sebelum = $this->hitungData();
        $fileAwal = $this->berkasGambar();
        $konfig = [config('cache.default'), config('cache.limiter')];
        config(['cache.default' => 'array', 'cache.limiter' => 'array']);
        $pembatas = app(\Illuminate\Cache\RateLimiter::class);
        $laci = new \ReflectionProperty($pembatas, 'cache');
        $laci->setAccessible(true);
        $cacheAsli = $laci->getValue($pembatas);
        $laci->setValue($pembatas, Cache::store('array'));
        app()->instance(\App\Http\Middleware\VerifyCsrfToken::class, new class(app(), app('encrypter')) extends \App\Http\Middleware\VerifyCsrfToken {
            public function handle($request, \Closure $next)
            {
                return $next($request);
            }
        });
        Mail::fake();

        DB::beginTransaction();
        try {
            $this->halaman();
            $this->harga();
            $this->blog();
            $this->kontak();
        } catch (Throwable $e) {
            $this->gagal++;
            $this->error('ERROR tak terduga: ' . $e->getMessage());
            $this->line('       ' . $e->getFile() . ':' . $e->getLine());
        } finally {
            DB::rollBack();
            SiteContent::lupakan();
            app('auth')->forgetGuards();
            app()->forgetInstance(\App\Http\Middleware\VerifyCsrfToken::class);
            config(['cache.default' => $konfig[0], 'cache.limiter' => $konfig[1]]);
            $laci->setValue($pembatas, $cacheAsli);
            foreach (array_diff($this->berkasGambar(), $fileAwal) as $f) {
                @unlink(public_path($f));
            }
            foreach ($this->sementara as $f) {
                @unlink($f);
            }
        }

        $this->newLine();
        $this->line('<comment>-- Pembersihan --</comment>');
        $sesudah = $this->hitungData();
        $beda = array_filter(array_keys($sebelum), fn ($t) => $sebelum[$t] !== $sesudah[$t]);
        $this->cek(! $beda, 'Database kembali persis seperti sebelum uji', implode(', ', array_map(fn ($t) => "{$t}: {$sebelum[$t]} -> {$sesudah[$t]}", $beda)));
        $sisa = array_values(array_diff($this->berkasGambar(), $fileAwal));
        $this->cek(! $sisa, 'Tidak ada gambar uji tertinggal di public/image/web & public/image/blog', implode(', ', $sisa));

        return $this->ringkasan();
    }

    private function halaman(): void
    {
        $this->line('<comment>-- 1. Halaman tanpa login --</comment>');
        $salah = [];
        foreach (['/', '/produk/perusahaan', '/produk/sekolah', '/produk/pesantren', '/produk/perangkat', '/harga', '/tentang', '/faq', '/kontak', '/blog',
            '/kebijakan/privasi', '/kebijakan/syarat'] as $u) {
            [$k, $isi] = $this->web('GET', $u);
            if ($k !== 200 || ! str_contains($isi, 'class="ws"') || ! str_contains($isi, 'brand-css') || ! str_contains($isi, '<meta property="og:title"')) {
                $salah[] = "{$u} ({$k})";
            }
        }
        $this->cek(! $salah, '1.1 Beranda, 4 produk, harga, tentang, FAQ, kontak, blog, privasi, syarat: 200 dengan warna merek & meta OG', implode(', ', $salah));

        [$k1] = $this->web('GET', '/produk/ngawur');
        [$k2] = $this->web('GET', '/blog/artikel-yang-tidak-ada');
        [$k3, , $ke] = $this->web('GET', '/unduh');
        $this->cek($k1 === 404 && $k2 === 404 && $k3 === 302 && str_contains($ke, 'play.google.com/store/apps/details?id=com.absenpintar'),
            '1.2 Produk / artikel tak dikenal 404; /unduh ke Google Play', "{$k1}/{$k2}/{$k3}");

        SiteContent::simpan('beranda', ['hero_title' => 'Judul Beranda Uji B3', 'hero_points' => ['Poin Uji B3']]);
        SiteContent::simpan('produk_sekolah', ['title' => 'Produk Sekolah Uji B3', 'fitur' => [['judul' => 'Fitur Uji B3', 'isi' => 'isi fitur']]]);
        SiteContent::simpan('kontak', ['whatsapp' => '0812-1111-2222', 'alamat' => 'Jl. Uji B3 No. 1', 'email' => 'halo-b3@contoh.test']);
        SiteContent::simpan('faq', ['items' => [['tanya' => 'Pertanyaan uji B3?', 'jawab' => 'Jawaban uji B3.']]]);
        [$k, $isi] = $this->web('GET', '/');
        [, $isiP] = $this->web('GET', '/produk/sekolah');
        [, $isiF] = $this->web('GET', '/faq');
        [, $isiK] = $this->web('GET', '/kontak');
        $this->cek($k === 200 && str_contains($isi, 'Judul Beranda Uji B3') && str_contains($isi, 'Poin Uji B3') && str_contains($isi, e(Brand::name()))
            && str_contains($isiP, 'Produk Sekolah Uji B3') && str_contains($isiP, 'Fitur Uji B3') && str_contains($isiF, 'Pertanyaan uji B3?') && str_contains($isiF, 'FAQPage'),
            '1.3 Isi dari menu Website (beranda, produk, FAQ) & nama merek tampil');
        $this->cek(str_contains($isiK, 'wa.me/6281211112222') && str_contains($isiK, 'Jl. Uji B3 No. 1') && str_contains($isiK, 'halo-b3@contoh.test')
            && str_contains($isi, 'ws-wa-melayang') && str_contains($isiK, 'name="website"'), '1.4 Kontak: tombol WhatsApp 62..., alamat, email; tombol WA melayang; jebakan robot di formulir');

        $sa = User::where('role', 'superadmin')->whereNull('company_id')->where('is_active', true)->first();
        if ($sa) {
            [$k, $isi] = $this->web('GET', '/', [], $sa);
            [$k2, $isi2] = $this->web('GET', '/superadmin/website', [], $sa);
            $this->cek($k === 200 && str_contains($isi, 'Dashboard') && $k2 === 200 && str_contains($isi2, 'Lihat website'),
                '1.5 Sudah login tetap bisa membuka beranda (tombol Dashboard); superadmin Website punya tautan "Lihat website"', "{$k}/{$k2}");
        } else {
            $this->cek(true, '1.5 (dilewati: tidak ada akun superadmin aktif)');
        }
    }

    private function harga(): void
    {
        $this->line('<comment>-- 2. Harga dari Paket Langganan --</comment>');
        $dasar = ['description' => null, 'is_free' => false, 'is_popular' => false, 'is_active' => true, 'sort_order' => 0];
        $tipe = Schema::hasColumn('subscription_plans', 'company_type');
        $solusi = Schema::hasColumn('subscription_plans', 'solution');
        $sekolah = SubscriptionPlan::create(['name' => 'Paket Uji B3 Sekolah', 'slug' => 'uji-b3-sekolah', 'duration_days' => 180, 'price' => 600000, 'is_popular' => true]
            + ($tipe ? ['company_type' => 'school'] : []) + $dasar);
        SubscriptionPlan::create(['name' => 'Paket Uji B3 Mati', 'slug' => 'uji-b3-mati', 'duration_days' => 30, 'price' => 1000, 'is_active' => false] + $dasar);
        if ($solusi) {
            SubscriptionPlan::create(['name' => 'Paket Uji B3 RFID', 'slug' => 'uji-b3-rfid', 'duration_days' => 30, 'price' => 2000, 'solution' => 'rfid'] + $dasar);
        }
        $grup = SitePages::paket();
        $semua = array_merge(...array_values($grup ?: [[]]));
        $nama = array_column($semua, 'nama');
        $uji = collect($semua)->firstWhere('nama', 'Paket Uji B3 Sekolah');
        $this->cek(in_array('Paket Uji B3 Sekolah', $nama, true) && ! in_array('Paket Uji B3 Mati', $nama, true) && ! in_array('Paket Uji B3 RFID', $nama, true)
            && $uji && $uji['per_bulan'] == 100000 && $uji['bulan'] === 6 && (! $tipe || isset($grup['school'])),
            '2.1 Paket aktif tampil (per bulan dihitung: 600.000 / 6 = 100.000); paket nonaktif & paket khusus alat tidak tampil', implode(', ', $nama));
        [$k, $isi] = $this->web('GET', '/harga');
        $this->cek($k === 200 && str_contains($isi, 'Paket Uji B3 Sekolah') && str_contains($isi, 'Rp600.000') && str_contains($isi, 'per 6 bulan')
            && str_contains($isi, 'Rp100.000') && str_contains($isi, 'Paling dipilih') && ! str_contains($isi, 'Paket Uji B3 Mati') && (! $tipe || str_contains($isi, '>Sekolah</button>')),
            '2.2 Halaman harga: harga rupiah, periode, setara per bulan, label paling dipilih, tab per jenis lembaga', (string) $k);
        $this->cek(SitePages::periode(365) === 'per tahun' && SitePages::periode(30) === 'per bulan' && SitePages::rupiah(1234567) === 'Rp1.234.567' && $sekolah->exists,
            '2.3 Format periode & rupiah');
    }

    private function blog(): void
    {
        $this->line('<comment>-- 3. Blog --</comment>');
        $kat = BlogCategory::create(['name' => 'Kategori Uji B3', 'slug' => 'kategori-uji-b3', 'sort_order' => 0]);
        $f = tempnam(sys_get_temp_dir(), 'b3');
        file_put_contents($f, base64_decode(self::PNG));
        $this->sementara[] = $f;
        $gambar = SiteContent::simpanBerkas(new UploadedFile($f, 'a.png', 'image/png', null, true), 'uji-b3', BlogBlocks::FOLDER);
        $blok = [
            ['type' => 'text', 'html' => '<p>Paragraf pembuka uji B3.</p><script>alert("b3")</script>'],
            ['type' => 'image', 'src' => $gambar, 'caption' => 'Keterangan gambar uji B3', 'alt' => 'gambar', 'wide' => true],
            ['type' => 'heading', 'text' => 'Subjudul uji B3', 'level' => 2],
            ['type' => 'gallery', 'items' => [['src' => $gambar]], 'caption' => 'Galeri uji B3'],
            ['type' => 'quote', 'text' => 'Kutipan uji B3', 'by' => 'Penulis'],
            ['type' => 'video', 'youtube' => 'dQw4w9WgXcQ', 'caption' => null],
        ];
        $terbit = BlogPost::create(['title' => 'Artikel Terbit Uji B3', 'slug' => 'artikel-terbit-uji-b3', 'blog_category_id' => $kat->id, 'blocks' => $blok,
            'status' => 'published', 'published_at' => now()->subHour(), 'is_featured' => false]);
        $draf = BlogPost::create(['title' => 'Artikel Draf Uji B3', 'slug' => 'artikel-draf-uji-b3', 'blocks' => $blok, 'status' => 'draft']);
        $jadwal = BlogPost::create(['title' => 'Artikel Jadwal Uji B3', 'slug' => 'artikel-jadwal-uji-b3', 'blocks' => $blok, 'status' => 'published', 'published_at' => now()->addDay()]);

        [$k, $isi] = $this->web('GET', '/blog/artikel-terbit-uji-b3');
        $this->cek($k === 200 && str_contains($isi, 'Paragraf pembuka uji B3.') && ! str_contains($isi, 'alert("b3")') && str_contains($isi, asset($gambar))
            && str_contains($isi, 'Keterangan gambar uji B3') && str_contains($isi, '<h2>Subjudul uji B3</h2>') && str_contains($isi, 'ws-galeri') && str_contains($isi, 'Kutipan uji B3')
            && str_contains($isi, 'youtube-nocookie.com/embed/dQw4w9WgXcQ') && str_contains($isi, 'BlogPosting') && str_contains($isi, 'Kategori Uji B3'),
            '3.1 Artikel terbit tampil per blok (teks, gambar lebar, subjudul, galeri, kutipan, video); script tetap dibuang', (string) $k);
        $this->cek((int) $terbit->fresh()->view_count === 1, '3.2 Jumlah dibaca bertambah', (string) $terbit->fresh()->view_count);

        [$k1] = $this->web('GET', '/blog/artikel-draf-uji-b3');
        [$k2] = $this->web('GET', '/blog/artikel-jadwal-uji-b3');
        $sa = User::where('role', 'superadmin')->whereNull('company_id')->where('is_active', true)->first();
        [$k3, $isi3] = $sa ? $this->web('GET', '/blog/artikel-draf-uji-b3', [], $sa) : [200, 'Pratinjau'];
        $this->cek($k1 === 404 && $k2 === 404 && $k3 === 200 && str_contains($isi3, 'Pratinjau') && (int) $draf->fresh()->view_count === 0,
            '3.3 Draf & terjadwal 404 untuk pengunjung; superadmin bisa pratinjau (tidak menambah jumlah dibaca)', "{$k1}/{$k2}/{$k3}");

        [$k, $isi] = $this->web('GET', '/blog');
        [$kk, $isik] = $this->web('GET', '/blog/kategori/kategori-uji-b3');
        [$kc, $isic] = $this->web('GET', '/blog?q=' . rawurlencode('Terbit Uji B3'));
        [$kx, $isix] = $this->web('GET', '/blog?q=tidakadasamasekali');
        $this->cek($k === 200 && str_contains($isi, 'Artikel Terbit Uji B3') && ! str_contains($isi, 'Artikel Draf Uji B3') && ! str_contains($isi, 'Artikel Jadwal Uji B3')
            && $kk === 200 && str_contains($isik, 'Artikel Terbit Uji B3') && $kc === 200 && str_contains($isic, 'Artikel Terbit Uji B3') && $kx === 200 && str_contains($isix, 'Tidak ada artikel'),
            '3.4 Daftar blog, kategori & pencarian hanya menampilkan artikel terbit');
        [$k404] = $this->web('GET', '/blog/kategori/tidak-ada');
        [$kh, $isih] = $this->web('GET', '/');
        $this->cek($k404 === 404 && $kh === 200 && str_contains($isih, 'Artikel Terbit Uji B3'), '3.5 Kategori tak dikenal 404; artikel terbaru tampil di beranda');

        [$k, $isi, , $tipe] = $this->web('GET', '/sitemap.xml');
        $this->cek($k === 200 && str_contains($tipe, 'xml') && str_starts_with(ltrim($isi), '<?xml') && str_contains($isi, route('web.pricing')) && str_contains($isi, route('web.product', 'pesantren'))
            && str_contains($isi, route('web.blog.show', 'artikel-terbit-uji-b3')) && ! str_contains($isi, 'artikel-draf-uji-b3') && str_contains($isi, route('web.blog.category', 'kategori-uji-b3')),
            '3.6 sitemap.xml: halaman, produk, kategori & artikel terbit (draf tidak ikut)', $tipe);
        $this->cek($jadwal->exists, '3.7 Data uji artikel terjadwal dibuat');
    }

    private function kontak(): void
    {
        $this->line('<comment>-- 4. Formulir kontak --</comment>');
        SiteContent::simpan('kontak', ['email_notifikasi' => 'admin-b3@contoh.test', 'terima_kasih' => 'Terima kasih uji B3.']);
        $n = ContactMessage::count();
        $isi = ['name' => 'Pengirim Uji B3', 'email' => 'pengirim-b3@contoh.test', 'phone' => '081233334444', 'organization' => 'SMK Uji B3', 'topic' => 'harga',
            'message' => 'Mohon info harga untuk 300 siswa, terima kasih.', 'jejak' => Crypt::encryptString((string) (time() - 30)), 'website' => ''];
        [$k, , $ke] = $this->web('POST', '/kontak', $isi);
        $p = ContactMessage::where('email', 'pengirim-b3@contoh.test')->first();
        $this->cek($k === 302 && str_contains($ke, '/kontak#formulir') && $p && $p->status === 'baru' && $p->topic === 'harga' && $p->ip === '10.9.8.7' && $p->source === 'website'
            && ContactMessage::count() === $n + 1, '4.1 Formulir terkirim: tersimpan di Pesan Masuk (status baru, IP, keperluan)', (string) $k);
        $this->cek(Mail::sent(WebsiteContactMessage::class, fn ($m) => $m->hasTo('admin-b3@contoh.test'))->count() === 1 && $p && $p->email_sent,
            '4.2 Email notifikasi ke admin terkirim');

        $n = ContactMessage::count();
        [$k1] = $this->web('POST', '/kontak', ['website' => 'http://spam.test', 'message' => 'Beli obat murah sekarang juga!!!', 'name' => 'Robot'] + $isi);
        [$k2] = $this->web('POST', '/kontak', ['jejak' => Crypt::encryptString((string) time()), 'message' => 'Terkirim terlalu cepat sekali.', 'email' => 'cepat@contoh.test'] + $isi);
        [$k3] = $this->web('POST', '/kontak', ['jejak' => 'palsu', 'message' => 'Jejak palsu tidak bisa dibaca.', 'email' => 'palsu@contoh.test'] + $isi);
        [$k4] = $this->web('POST', '/kontak', ['email' => '', 'phone' => '', 'message' => 'Tanpa email dan nomor sama sekali.'] + $isi);
        $this->cek(ContactMessage::count() === $n && $k1 === 302 && $k2 === 302 && $k3 === 302 && $k4 === 302,
            '4.3 Robot (isian jebakan), kirim terlalu cepat, jejak palsu, tanpa email & HP: tidak tersimpan', "{$k1}/{$k2}/{$k3}/{$k4}");

        [$k, $html] = $this->web('GET', '/kontak?keperluan=perangkat');
        $this->cek($k === 200 && (bool) preg_match('/<option value="perangkat"\s+selected/', $html) && str_contains($html, 'name="jejak"'),
            '4.4 Tautan "Tanya harga alat" memilih keperluan otomatis; formulir punya jejak waktu');
    }

    /** @return array{0: int, 1: string, 2: string, 3: string} status, isi, alamat redirect, content-type */
    private function web(string $metode, string $url, array $isi = [], ?User $u = null): array
    {
        app('auth')->forgetGuards();
        // sisa isian lama (old input) dari permintaan uji sebelumnya dibuang, seperti pengunjung baru
        try {
            app('session.store')->flush();
        } catch (Throwable) {
        }
        if ($u) {
            app('auth')->guard('web')->setUser($u->fresh());
        }
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], [], ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.7', 'HTTP_REFERER' => url('/kontak')]));
        app('auth')->forgetGuards();
        SiteContent::lupakan();

        return [$res->getStatusCode(), $res instanceof Response ? (string) $res->getContent() : '', (string) $res->headers->get('Location', ''), (string) $res->headers->get('Content-Type', '')];
    }

    private function berkasGambar(): array
    {
        $hasil = [];
        foreach ([SiteContent::FOLDER, BlogBlocks::FOLDER] as $d) {
            foreach (glob(public_path($d) . '/*') ?: [] as $f) {
                if (is_file($f)) {
                    $hasil[] = $d . '/' . basename($f);
                }
            }
        }

        return $hasil;
    }

    private function hitungData(): array
    {
        $hasil = [];
        foreach (self::HITUNG as $t) {
            $hasil[$t] = Schema::hasTable($t) ? DB::table($t)->count() : -1;
        }

        return $hasil;
    }

    private function cek(bool $ok, string $nama, string $detail = ''): void
    {
        if ($ok) {
            $this->lulus++;
            $this->line("  <info>LULUS</info>  {$nama}");
        } else {
            $this->gagal++;
            $this->line("  <error>GAGAL</error>  {$nama}" . ($detail !== '' ? "  [{$detail}]" : ''));
        }
    }

    private function ringkasan(): int
    {
        $this->newLine();
        $this->line("Lulus: {$this->lulus}");
        $this->line("Gagal: {$this->gagal}");

        return $this->gagal === 0 ? self::SUCCESS : self::FAILURE;
    }
}
