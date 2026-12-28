<?php

namespace App\Console\Commands;

use App\Mail\WebsiteContactMessage;
use App\Models\User;
use App\Models\Website\BlogCategory;
use App\Models\Website\BlogPost;
use App\Models\Website\ContactMessage;
use App\Support\Web\BlogBlocks;
use App\Support\Web\ContactInbox;
use App\Support\Web\HtmlBersih;
use App\Support\Web\SiteContent;
use App\Support\Web\SiteContentSchema;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Test tahap B2: pengelola isi website (konten halaman, blog berblok, kategori, pesan masuk).
 * Semua data uji dibuat di dalam transaksi lalu DIBATALKAN; gambar uji dihapus.
 */
class CompanyTestB2 extends Command
{
    protected $signature = 'company:test-b2';

    protected $description = 'Test B2: CMS website dari superadmin (konten, blog, kategori, pesan masuk)';

    private const HITUNG = ['site_contents', 'blog_categories', 'blog_posts', 'contact_messages', 'audit_logs', 'users', 'system_settings'];
    private const ROUTE = [
        'superadmin.website.index', 'superadmin.website.content.edit', 'superadmin.website.content.update', 'superadmin.website.content.reset',
        'superadmin.website.posts.index', 'superadmin.website.posts.create', 'superadmin.website.posts.store', 'superadmin.website.posts.edit',
        'superadmin.website.posts.update', 'superadmin.website.posts.status', 'superadmin.website.posts.destroy',
        'superadmin.website.categories.index', 'superadmin.website.categories.store', 'superadmin.website.categories.update', 'superadmin.website.categories.destroy',
        'superadmin.website.messages.index', 'superadmin.website.messages.show', 'superadmin.website.messages.update', 'superadmin.website.messages.destroy',
    ];
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private int $lulus = 0;
    private int $gagal = 0;
    private array $sementara = [];
    private ?User $sa = null;

    public function handle(): int
    {
        $this->info('=== Uji tahap B2: CMS website dari superadmin ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $tabel = array_filter(['site_contents', 'blog_categories', 'blog_posts', 'contact_messages'], fn ($t) => ! Schema::hasTable($t));
        $this->cek(! $tabel, 'Tabel website ada (migrasi): site_contents, blog_categories, blog_posts, contact_messages', implode(', ', $tabel));
        $kurang = array_filter(self::ROUTE, fn ($r) => ! Route::has($r));
        $this->cek(! $kurang, 'Route superadmin Website terdaftar (19: konten, blog, kategori, pesan)', implode(', ', $kurang));
        $this->sa = User::where('role', 'superadmin')->whereNull('company_id')->where('is_active', true)->first();
        $this->cek($this->sa !== null, 'Ada akun superadmin aktif untuk uji halaman');
        if ($this->gagal) {
            $this->error('Struktur belum lengkap; uji dihentikan.');

            return $this->ringkasan();
        }

        $sebelum = $this->hitungData();
        $fileAwal = $this->berkasGambar();
        app()->instance(\App\Http\Middleware\VerifyCsrfToken::class, new class(app(), app('encrypter')) extends \App\Http\Middleware\VerifyCsrfToken {
            public function handle($request, \Closure $next)
            {
                return $next($request);
            }
        });
        Mail::fake();

        DB::beginTransaction();
        try {
            $this->konten();
            $this->kategori();
            $this->blog();
            $this->pesan();
            $this->akses();
        } catch (Throwable $e) {
            $this->gagal++;
            $this->error('ERROR tak terduga: ' . $e->getMessage());
            $this->line('       ' . $e->getFile() . ':' . $e->getLine());
        } finally {
            DB::rollBack();
            SiteContent::lupakan();
            app('auth')->forgetGuards();
            app()->forgetInstance(\App\Http\Middleware\VerifyCsrfToken::class);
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

    private function konten(): void
    {
        $this->line('<comment>-- 1. Konten halaman --</comment>');
        $bawaan = SiteContentSchema::bawaan();
        $cocok = true;
        foreach (SiteContentSchema::bagian() as $k => $b) {
            $cocok = $cocok && isset($bawaan[$k]) && array_keys($b[2]) === array_keys($bawaan[$k]);
        }
        DB::table('site_contents')->delete();
        SiteContent::lupakan();
        $this->cek($cocok && SiteContent::get('beranda')['hero_title'] === $bawaan['beranda']['hero_title'] && count(SiteContent::get('faq')['items']) >= 5,
            '1.1 Semua bagian punya isi bawaan (beranda, 4 produk, harga, tentang, FAQ, kontak, SEO)');

        [$k, $isi] = $this->web('GET', '/superadmin/website');
        [$k2, $isi2] = $this->web('GET', '/superadmin/website/konten/beranda');
        $this->cek($k === 200 && str_contains($isi, 'Produk: Sekolah') && str_contains($isi, 'SEO &amp; Media Sosial') && $k2 === 200 && str_contains($isi2, 'f[hero_title]'),
            '1.2 Halaman Website & form konten beranda terbuka', "{$k}/{$k2}");

        [$k, , $ke] = $this->web('PUT', '/superadmin/website/konten/beranda', ['f' => [
            'hero_title'  => 'Judul uji B2',
            'hero_points' => ['Poin A', '  ', 'Poin B'],
            'alasan'      => ['judul' => ['Alasan X', ''], 'isi' => ['Isi alasan X', '']],
        ]]);
        $b = SiteContent::get('beranda');
        $this->cek($k === 302 && str_contains($ke, '/konten/beranda') && $b['hero_title'] === 'Judul uji B2' && $b['hero_points'] === ['Poin A', 'Poin B']
            && $b['alasan'] === [['judul' => 'Alasan X', 'isi' => 'Isi alasan X']] && $b['hero_subtitle'] === $bawaan['beranda']['hero_subtitle'],
            '1.3 Simpan beranda: judul, poin (baris kosong dibuang), alasan; isian kosong tetap memakai bawaan', (string) $k);

        $this->web('PUT', '/superadmin/website/konten/tentang', ['f' => [
            'body' => '<p onclick="x()">Halo <b>tim</b><script>alert(1)</script> <a href="javascript:alert(1)">jahat</a> <a href="https://contoh.id">situs</a></p><img src=x onerror=alert(1)><div>baris dua</div>',
        ]]);
        $html = (string) SiteContent::get('tentang')['body'];
        $this->cek(str_contains($html, 'Halo <strong>tim</strong>') && ! str_contains($html, 'script') && ! str_contains($html, 'onclick') && ! str_contains($html, 'javascript')
            && ! str_contains($html, '<img') && str_contains($html, 'href="https://contoh.id" target="_blank"') && str_contains($html, '<p>baris dua</p>'),
            '1.4 Teks kaya dibersihkan: script, onclick, javascript:, img dibuang; tautan aman tetap', mb_substr($html, 0, 160));

        $salah = false;
        try {
            SiteContent::rapikan('kontak', ['email' => 'bukan-email', 'maps_url' => 'javascript:alert(1)']);
        } catch (ValidationException $e) {
            $salah = isset($e->errors()['f.email'], $e->errors()['f.maps_url']);
        }
        [$k] = $this->web('PUT', '/superadmin/website/konten/kontak', ['f' => ['email' => 'bukan-email', 'telepon' => '021-123']]);
        $this->cek($salah && $k === 302 && ! SiteContent::diubah('kontak'), '1.5 Email & tautan peta salah ditolak, kontak tidak tersimpan');

        [$k] = $this->web('PUT', '/superadmin/website/konten/tentang', ['f' => ['nama_usaha' => 'CV Uji']], ['gambar' => ['gambar' => $this->png('tim.png')]]);
        $p = SiteContent::get('tentang')['gambar'];
        $ada = is_string($p) && str_starts_with($p, 'image/web/') && is_file(public_path($p));
        $url = SiteContent::gambar('tentang', 'gambar');
        $this->web('PUT', '/superadmin/website/konten/tentang', ['f' => ['nama_usaha' => 'CV Uji'], 'hapus' => ['gambar']]);
        $this->cek($k === 302 && $ada && str_contains((string) $url, '/image/web/') && SiteContent::get('tentang')['gambar'] === null && ! is_file(public_path((string) $p))
            && SiteContent::get('tentang')['nama_usaha'] === 'CV Uji', '1.6 Unggah gambar tentang kami ke public/image/web; hapus gambar = file ikut terhapus', (string) $p);

        [$k] = $this->web('POST', '/superadmin/website/konten/beranda/reset');
        [$k404] = $this->web('GET', '/superadmin/website/konten/ngawur');
        $this->cek($k === 302 && ! SiteContent::diubah('beranda') && SiteContent::get('beranda')['hero_title'] === $bawaan['beranda']['hero_title'] && $k404 === 404,
            '1.7 Kembalikan ke bawaan; bagian tak dikenal 404', "{$k}/{$k404}");
    }

    private function kategori(): void
    {
        $this->line('<comment>-- 2. Kategori blog --</comment>');
        [$k] = $this->web('POST', '/superadmin/website/kategori', ['name' => 'Tips Absensi Uji B2', 'description' => 'uji']);
        $kat = BlogCategory::where('name', 'Tips Absensi Uji B2')->first();
        $jml = BlogCategory::count();
        [$k2] = $this->web('POST', '/superadmin/website/kategori', ['name' => 'Tips Absensi Uji B2']);
        $this->cek($k === 302 && $kat && $kat->slug === 'tips-absensi-uji-b2' && $k2 === 302 && BlogCategory::count() === $jml,
            '2.1 Tambah kategori (alamat otomatis); nama kembar ditolak', ($kat->slug ?? '-') . " / {$k} / {$k2} / {$jml}");
        $this->web('PUT', "/superadmin/website/kategori/{$kat->id}", ['name' => 'Kabar Uji B2', 'slug' => '', 'sort_order' => 3]);
        $kat->refresh();
        [$k] = $this->web('GET', '/superadmin/website/kategori');
        $this->cek($kat->name === 'Kabar Uji B2' && $kat->slug === 'kabar-uji-b2' && $kat->sort_order === 3 && $k === 200, '2.2 Ubah kategori: nama, alamat ikut nama, urutan', "{$kat->name} / {$kat->slug} / {$kat->sort_order} / {$k}");
    }

    private function blog(): void
    {
        $this->line('<comment>-- 3. Blog berblok --</comment>');
        $kat = BlogCategory::where('name', 'Kabar Uji B2')->first();
        $blok = [
            ['uid' => 't1', 'type' => 'text', 'html' => '<p>Paragraf pembuka <script>alert(1)</script>yang cukup panjang untuk ringkasan.</p>'],
            ['uid' => 'i1', 'type' => 'image', 'caption' => 'Gerbang sekolah', 'alt' => 'gerbang', 'wide' => true],
            ['uid' => 't2', 'type' => 'text', 'html' => '<p>Teks di bawah gambar.</p>'],
            ['uid' => 'g1', 'type' => 'gallery', 'items' => [], 'caption' => 'Galeri kegiatan'],
            ['uid' => 'h1', 'type' => 'heading', 'text' => 'Subjudul uji', 'level' => 3],
            ['uid' => 'q1', 'type' => 'quote', 'text' => 'Absen jadi rapi.', 'by' => 'Kepala sekolah'],
            ['uid' => 'v1', 'type' => 'video', 'url' => 'https://youtu.be/dQw4w9WgXcQ', 'caption' => 'Video'],
            ['uid' => 'x1', 'type' => 'text', 'html' => '<p>   </p>'],
        ];
        [$k, , $ke] = $this->web('POST', '/superadmin/website/blog', [
            'title' => 'Artikel Uji B2', 'status' => 'draft', 'blog_category_id' => $kat->id, 'blocks' => json_encode($blok),
        ], ['gambar' => ['i1' => $this->png('a.png')], 'galeri' => ['g1' => [$this->png('g1.png'), $this->png('g2.png')]]]);
        $a = BlogPost::where('title', 'Artikel Uji B2')->first();
        $b = $a ? $a->blocks : [];
        $gm = BlogBlocks::gambar($b);
        $semuaAda = count($gm) === 3 && ! array_filter($gm, fn ($p) => ! str_starts_with($p, 'image/blog/') || ! is_file(public_path($p)));
        $this->cek($k === 302 && $a && str_contains($ke, "/blog/{$a->id}/ubah") && $a->status === 'draft' && $a->published_at === null && $a->slug === 'artikel-uji-b2'
            && count($b) === 7 && array_column($b, 'type') === ['text', 'image', 'text', 'gallery', 'heading', 'quote', 'video'] && $a->author_id === $this->sa->id,
            '3.1 Artikel draf dibuat: 7 blok berurutan (teks, gambar, teks, galeri, subjudul, kutipan, video), blok kosong dibuang', $a ? implode(',', array_column($b, 'type')) : (string) $k);
        if (! $a) {
            return;
        }
        $this->cek($semuaAda && ! str_contains($b[0]['html'], 'script') && $b[1]['wide'] === true && $b[1]['caption'] === 'Gerbang sekolah' && count($b[3]['items']) === 2
            && $b[6]['youtube'] === 'dQw4w9WgXcQ' && $b[4]['level'] === 3 && str_starts_with($a->ringkasan(), 'Paragraf pembuka') && $a->blog_category_id === $kat->id,
            '3.2 Gambar & galeri tersimpan di public/image/blog; teks dibersihkan; video YouTube dikenali; ringkasan otomatis', implode(', ', $gm));

        $n = BlogPost::count();
        [$k] = $this->web('POST', '/superadmin/website/blog', ['title' => 'Artikel Uji B2', 'status' => 'published', 'blocks' => json_encode([['uid' => 'a', 'type' => 'text', 'html' => '<p>Isi kedua</p>']])]);
        $a2 = BlogPost::where('slug', 'artikel-uji-b2-2')->first();
        $this->cek($k === 302 && $a2 && $a2->status === 'published' && $a2->published_at && $a2->tampil() && BlogPost::terbit()->whereKey($a2->id)->exists() && BlogPost::count() === $n + 1,
            '3.3 Judul sama: alamat jadi artikel-uji-b2-2; langsung terbit & tampil');

        $n = BlogPost::count();
        $tolak = [];
        foreach ([
            'terbit tanpa isi'     => ['status' => 'published', 'blocks' => json_encode([['uid' => 'a', 'type' => 'text', 'html' => '<p> </p>']])],
            'video salah'          => ['status' => 'draft', 'blocks' => json_encode([['uid' => 'a', 'type' => 'video', 'url' => 'https://vimeo.com/123']])],
            'gambar orang lain'    => ['status' => 'draft', 'blocks' => json_encode([['uid' => 'a', 'type' => 'image', 'src' => $gm[0]]])],
            'jenis tak dikenal'    => ['status' => 'draft', 'blocks' => json_encode([['uid' => 'a', 'type' => 'html', 'html' => '<p>x</p>']])],
            'blok bukan JSON'      => ['status' => 'draft', 'blocks' => 'bukan json'],
        ] as $nama => $isi) {
            [$k] = $this->web('POST', '/superadmin/website/blog', ['title' => 'Artikel tolak B2'] + $isi);
            if ($k !== 302 || BlogPost::count() !== $n) {
                $tolak[] = $nama;
            }
        }
        $berkasPalsu = false;
        try {
            BlogBlocks::periksa([['uid' => 'z', 'type' => 'image']], ['z' => $this->png('palsu.php', 'application/x-php', '<?php echo 1;')], [], []);
        } catch (ValidationException) {
            $berkasPalsu = true;
        }
        $this->cek(! $tolak && $berkasPalsu, '3.4 Ditolak: terbit tanpa isi, video bukan YouTube, gambar milik artikel lain, jenis blok asing, data rusak, file bukan gambar', implode(', ', $tolak));

        // ubah: buang blok gambar, galeri tinggal 1 gambar lama, tambah 1 gambar baru ke galeri, sampul baru
        $lama = $a->blocks;
        $simpanGaleri = $lama[3]['items'][0]['src'];
        $buangGaleri = $lama[3]['items'][1]['src'];
        $buangGambar = $lama[1]['src'];
        $baru = [$lama[2], ['uid' => 'g1', 'type' => 'gallery', 'items' => [['src' => $simpanGaleri]], 'caption' => 'Galeri baru'], $lama[0]];
        [$k] = $this->web('PUT', "/superadmin/website/blog/{$a->id}", [
            'title' => 'Artikel Uji B2 diubah', 'slug' => 'alamat-uji-b2', 'status' => 'draft', 'blog_category_id' => $kat->id, 'blocks' => json_encode($baru),
        ], ['galeri' => ['g1' => [$this->png('g3.png')]], 'cover' => $this->png('sampul.png')]);
        $a->refresh();
        $gm2 = BlogBlocks::gambar($a->blocks);
        $this->cek($k === 302 && $a->title === 'Artikel Uji B2 diubah' && $a->slug === 'alamat-uji-b2' && array_column($a->blocks, 'type') === ['text', 'gallery', 'text']
            && count($a->blocks[1]['items']) === 2 && $a->blocks[1]['items'][0]['src'] === $simpanGaleri && is_file(public_path($simpanGaleri))
            && ! is_file(public_path($buangGaleri)) && ! is_file(public_path($buangGambar)) && $a->cover && is_file(public_path($a->cover)) && count($gm2) === 2,
            '3.5 Ubah artikel: urutan blok baru, gambar yang dibuang langsung terhapus dari server, gambar baru & sampul tersimpan', (string) $k);

        [$k] = $this->web('POST', "/superadmin/website/blog/{$a->id}/status", ['status' => 'published']);
        $a->refresh();
        $terbit = $a->tampil() && $a->published_at && (int) $a->published_at->diffInMinutes(now(), true) < 5;
        $this->web('POST', "/superadmin/website/blog/{$a->id}/status", ['status' => 'draft']);
        $a->refresh();
        $draf = ! $a->tampil() && $a->status === 'draft';
        $this->web('PUT', "/superadmin/website/blog/{$a->id}", [
            'title' => $a->title, 'slug' => $a->slug, 'status' => 'published', 'published_at' => now('Asia/Jakarta')->addDays(3)->format('Y-m-d\TH:i'),
            'blocks' => json_encode($a->blocks),
        ]);
        $a->refresh();
        $this->cek($k === 302 && $terbit && $draf && $a->labelStatus() === 'Terjadwal' && ! BlogPost::terbit()->whereKey($a->id)->exists() && count(BlogBlocks::gambar($a->blocks)) === 2,
            '3.6 Terbitkan sekarang, jadikan draf, lalu jadwalkan 3 hari lagi (belum tampil); gambar lama tetap', $a->labelStatus());

        [$k, $isi] = $this->web('GET', '/superadmin/website/blog');
        [$k2, $isi2] = $this->web('GET', "/superadmin/website/blog/{$a->id}/ubah");
        [$k3, $isi3] = $this->web('GET', '/superadmin/website/blog/buat');
        $this->cek($k === 200 && str_contains($isi, 'Artikel Uji B2 diubah') && str_contains($isi, 'Terjadwal') && $k2 === 200 && str_contains($isi2, 'tpl-sisip')
            && str_contains($isi2, 'Galeri baru') && $k3 === 200 && str_contains($isi3, 'blok-daftar'), '3.7 Halaman daftar artikel, editor ubah & tulis baru terbuka', "{$k}/{$k2}/{$k3}");

        $semua = $a->semuaGambar();
        [$k] = $this->web('DELETE', "/superadmin/website/blog/{$a->id}");
        $this->cek($k === 302 && ! BlogPost::whereKey($a->id)->exists() && count($semua) === 3 && ! array_filter($semua, fn ($p) => is_file(public_path($p))),
            '3.8 Hapus artikel: semua gambarnya (sampul + blok) ikut terhapus');

        $a2->forceFill(['blog_category_id' => $kat->id])->save();
        [$k] = $this->web('DELETE', "/superadmin/website/kategori/{$kat->id}");
        $this->cek($k === 302 && ! BlogCategory::whereKey($kat->id)->exists() && $a2->fresh()->blog_category_id === null && $a2->fresh() !== null,
            '3.9 Hapus kategori: artikelnya tetap ada, jadi tanpa kategori');
    }

    private function pesan(): void
    {
        $this->line('<comment>-- 4. Pesan masuk (formulir kontak) --</comment>');
        SiteContent::simpan('kontak', ['email_notifikasi' => 'admin-uji-b2@contoh.test']);
        $p = ContactInbox::terima([
            'name' => '<b>Budi Uji B2</b>', 'email' => 'budi-b2@contoh.test', 'phone' => '0812-3456-7890', 'organization' => 'SMP Uji',
            'topic' => 'demo', 'message' => 'Saya ingin demo aplikasi absensi untuk sekolah kami.',
        ], '10.1.2.3', 'Uji');
        $this->cek($p->exists && $p->name === 'Budi Uji B2' && $p->status === 'baru' && $p->email_sent && $p->nomorWa() === '6281234567890' && $p->ip === '10.1.2.3'
            && ContactInbox::emailAdmin() === 'admin-uji-b2@contoh.test', '4.1 Pesan tersimpan (status baru, tag HTML dibuang), nomor WhatsApp 62..., email notifikasi ditandai terkirim');
        $terkirim = Mail::sent(WebsiteContactMessage::class, fn ($m) => $m->hasTo('admin-uji-b2@contoh.test') && $m->pesan->id === $p->id)->count();
        $html = (new WebsiteContactMessage($p))->render();
        $this->cek($terkirim === 1 && str_contains($html, 'Budi Uji B2') && str_contains($html, 'wa.me/6281234567890'), '4.2 Email ke admin berisi pesan, tombol balas WhatsApp & tautan superadmin');

        $n = ContactMessage::count();
        $sama = ContactInbox::terima(['name' => 'Budi Uji B2', 'email' => 'budi-b2@contoh.test', 'message' => 'Saya ingin demo aplikasi absensi untuk sekolah kami.']);
        $tolak = 0;
        foreach ([
            ['name' => 'Tanpa kontak', 'message' => 'Pesan tanpa email dan HP sama sekali.'],
            ['name' => 'Pendek', 'email' => 'a@contoh.test', 'message' => 'halo'],
            ['name' => 'HP salah', 'phone' => 'abc', 'message' => 'Nomor HP bukan angka sama sekali.'],
            ['name' => 'Topik', 'email' => 'a@contoh.test', 'topic' => 'ngawur', 'message' => 'Topik tidak ada di daftar.'],
        ] as $x) {
            try {
                ContactInbox::terima($x);
            } catch (ValidationException) {
                $tolak++;
            }
        }
        $this->cek($sama->id === $p->id && $tolak === 4 && ContactMessage::count() === $n, '4.3 Kirim ulang dalam 10 menit tidak dobel; tanpa email & HP, pesan pendek, HP bukan angka, keperluan asing ditolak');

        [$k, $isi] = $this->web('GET', '/superadmin/website/pesan');
        $this->cek($k === 200 && str_contains($isi, 'Budi Uji B2') && str_contains($isi, 'admin-uji-b2@contoh.test') && str_contains($isi, 'superadmin/website/pesan'),
            '4.4 Daftar pesan masuk tampil (email tujuan notifikasi terlihat)');
        [$k, $isi] = $this->web('GET', "/superadmin/website/pesan/{$p->id}");
        $dibaca = $p->fresh()->status === 'dibaca';
        [$k2] = $this->web('PUT', "/superadmin/website/pesan/{$p->id}", ['status' => 'dibalas', 'admin_note' => 'sudah ditelepon']);
        $p->refresh();
        $this->cek($k === 200 && str_contains($isi, 'wa.me/6281234567890') && $dibaca && $k2 === 302 && $p->status === 'dibalas' && $p->handled_by === $this->sa->id && $p->admin_note === 'sudah ditelepon',
            '4.5 Buka pesan = dibaca; tombol balas WhatsApp; ubah status dibalas + catatan (tercatat siapa)');
        [$k] = $this->web('DELETE', "/superadmin/website/pesan/{$p->id}");
        $this->cek($k === 302 && ! ContactMessage::whereKey($p->id)->exists(), '4.6 Hapus pesan');
    }

    private function akses(): void
    {
        $this->line('<comment>-- 5. Akses & menu --</comment>');
        [$k, $isi] = $this->web('GET', '/superadmin/website');
        $this->cek($k === 200 && str_contains($isi, 'Konten Website') && str_contains($isi, 'superadmin/website/blog') && str_contains($isi, 'Pesan Masuk'),
            '5.1 Menu superadmin grup Website: Konten Website, Blog, Kategori Blog, Pesan Masuk');

        $hr = User::where('role', 'hr')->where('is_active', true)->whereNotNull('company_id')->first();
        if ($hr) {
            [$k] = $this->web('GET', '/superadmin/website', [], [], $hr);
            [$k2] = $this->web('PUT', '/superadmin/website/konten/beranda', ['f' => ['hero_title' => 'Dibobol']], [], $hr);
            $this->cek($k !== 200 && in_array($k2, [302, 403, 404], true) && ! SiteContent::diubah('beranda'), '5.2 Akun HR tidak bisa membuka / mengubah konten website', "{$k}/{$k2}");
        } else {
            $this->cek(true, '5.2 (dilewati: tidak ada akun HR aktif)');
        }
        app('auth')->forgetGuards();
        $res = app(HttpKernel::class)->handle(Request::create('/superadmin/website', 'GET', [], [], [], ['HTTP_ACCEPT' => 'text/html']));
        $this->cek($res->getStatusCode() === 302 && str_contains((string) $res->headers->get('Location'), 'login'), '5.3 Tanpa login dialihkan ke halaman login');
    }

    /** @return array{0: int, 1: string, 2: string} status, html, alamat redirect */
    private function web(string $metode, string $url, array $isi = [], array $berkas = [], ?User $u = null): array
    {
        app('auth')->forgetGuards();
        app('auth')->guard('web')->setUser(($u ?? $this->sa)->fresh());
        $server = ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.7', 'HTTP_REFERER' => url('/superadmin/website')];
        if (! in_array($metode, ['GET', 'POST'], true)) {
            $isi['_method'] = $metode;
            $metode = 'POST';
        }
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], $berkas, $server));
        app('auth')->forgetGuards();
        SiteContent::lupakan();
        Cache::store('array')->flush();

        return [$res->getStatusCode(), $res instanceof Response ? (string) $res->getContent() : '', (string) $res->headers->get('Location', '')];
    }

    private function png(string $nama, string $mime = 'image/png', ?string $isi = null): UploadedFile
    {
        $f = tempnam(sys_get_temp_dir(), 'b2');
        file_put_contents($f, $isi ?? base64_decode(self::PNG));
        $this->sementara[] = $f;

        return new UploadedFile($f, $nama, $mime, null, true);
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
