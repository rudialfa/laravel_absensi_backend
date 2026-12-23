<?php

namespace App\Http\Controllers\Web\Site;

use App\Http\Controllers\Controller;
use App\Models\AppPolicy;
use App\Models\Website\BlogCategory;
use App\Models\Website\BlogPost;
use App\Support\Web\ContactInbox;
use App\Support\Web\SiteContent;
use App\Support\Web\SitePages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * B3: halaman website publik (tanpa login). Isi dari menu superadmin Website (B2),
 * nama / logo / warna dari Identitas Aplikasi (B1), harga dari Paket Langganan aktif.
 */
class SiteController extends Controller
{
    public function home()
    {
        return view('site.home', [
            'b'       => SiteContent::get('beranda'),
            'tentang' => SiteContent::get('tentang'),
            'faq'     => array_slice((array) SiteContent::get('faq')['items'], 0, 5),
            'produk'  => $this->produkRingkas(),
            'paket'   => SitePages::paket(),
            'artikel' => BlogPost::terbit()->with('category:id,name,slug')->orderByDesc('is_featured')->orderByDesc('published_at')->limit(3)->get(),
        ]);
    }

    public function product(string $slug)
    {
        abort_unless(isset(SitePages::PRODUK[$slug]), 404);
        [$bagian, $nama, $ikon, $tema] = SitePages::PRODUK[$slug];

        return view('site.product', [
            'slug'   => $slug,
            'nama'   => $nama,
            'ikon'   => $ikon,
            'tema'   => $tema,
            'p'      => SiteContent::get($bagian),
            'gambar' => SiteContent::gambar($bagian, 'gambar'),
            'lain'   => array_filter($this->produkRingkas(), fn ($x) => $x['slug'] !== $slug),
        ]);
    }

    public function pricing()
    {
        return view('site.pricing', ['h' => SiteContent::get('harga'), 'paket' => SitePages::paket(), 'faq' => array_slice((array) SiteContent::get('faq')['items'], 0, 6)]);
    }

    public function about()
    {
        return view('site.about', ['t' => SiteContent::get('tentang'), 'gambar' => SiteContent::gambar('tentang', 'gambar'), 'produk' => $this->produkRingkas()]);
    }

    public function faq()
    {
        return view('site.faq', ['f' => SiteContent::get('faq')]);
    }

    public function contact()
    {
        return view('site.contact', [
            'k'      => SiteContent::get('kontak'),
            'kontak' => SitePages::kontak(),
            'topik'  => \App\Models\Website\ContactMessage::TOPIK,
            'jejak'  => Crypt::encryptString((string) time()),
        ]);
    }

    public function sendContact(Request $request)
    {
        // jebakan robot: isian tersembunyi harus kosong & formulir tidak dikirim terlalu cepat
        $bot = filled($request->input('website'));
        try {
            $mulai = (int) Crypt::decryptString((string) $request->input('jejak'));
        } catch (Throwable) {
            $mulai = 0;
        }
        if ($bot || $mulai <= 0 || time() - $mulai < 3 || time() - $mulai > 86400) {
            if ($bot) {
                // pura-pura berhasil supaya robot tidak mencoba lagi
                return redirect()->to(route('web.contact') . '#formulir')->with('terkirim', SiteContent::nilai('kontak', 'terima_kasih'));
            }
            throw ValidationException::withMessages(['message' => 'Formulir kedaluwarsa atau terkirim terlalu cepat. Silakan muat ulang halaman lalu kirim lagi.']);
        }

        ContactInbox::terima($request->only(['name', 'email', 'phone', 'organization', 'topic', 'message']), $request->ip(), (string) $request->userAgent());

        return redirect()->to(route('web.contact') . '#formulir')->with('terkirim', SiteContent::nilai('kontak', 'terima_kasih'));
    }

    public function policy(string $jenis)
    {
        $tipe = ['privasi' => 'privacy_policy', 'syarat' => 'terms_of_service'][$jenis] ?? null;
        abort_unless($tipe, 404);
        $p = null;
        try {
            $p = AppPolicy::where('type', $tipe)->where('is_active', true)->latest('published_at')->latest('id')->first();
        } catch (Throwable) {
        }

        return view('site.policy', [
            'judul'  => $p->title ?? ($tipe === 'privacy_policy' ? 'Kebijakan Privasi' : 'Syarat & Ketentuan'),
            'isi'    => $p ? $p->content : null,
            'versi'  => $p->version ?? null,
            'tanggal' => $p?->published_at ?? $p?->updated_at,
            'jenis'  => $jenis,
        ]);
    }

    public function download()
    {
        return redirect()->away(SitePages::playStore());
    }

    public function sitemap()
    {
        $url = [];
        foreach (['web.home' => [1.0, 'weekly'], 'web.pricing' => [.9, 'weekly'], 'web.blog.index' => [.8, 'daily'], 'web.about' => [.6, 'monthly'],
            'web.faq' => [.6, 'monthly'], 'web.contact' => [.6, 'monthly']] as $r => [$prio, $freq]) {
            $url[] = ['loc' => route($r), 'prio' => $prio, 'freq' => $freq, 'mod' => null];
        }
        foreach (array_keys(SitePages::PRODUK) as $s) {
            $url[] = ['loc' => route('web.product', $s), 'prio' => .9, 'freq' => 'monthly', 'mod' => null];
        }
        foreach (['privasi', 'syarat'] as $s) {
            $url[] = ['loc' => route('web.policy', $s), 'prio' => .3, 'freq' => 'yearly', 'mod' => null];
        }
        foreach (BlogCategory::whereHas('posts', fn ($q) => $q->terbit())->get(['slug', 'updated_at']) as $k) {
            $url[] = ['loc' => route('web.blog.category', $k->slug), 'prio' => .5, 'freq' => 'weekly', 'mod' => null];
        }
        foreach (BlogPost::terbit()->orderByDesc('published_at')->limit(2000)->get(['slug', 'updated_at', 'published_at']) as $a) {
            $url[] = ['loc' => route('web.blog.show', $a->slug), 'prio' => .7, 'freq' => 'monthly', 'mod' => ($a->updated_at ?? $a->published_at)?->toAtomString()];
        }

        return response()->view('site.sitemap', ['url' => $url])->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    private function produkRingkas(): array
    {
        $hasil = [];
        foreach (SitePages::PRODUK as $slug => [$bagian, $nama, $ikon, $tema]) {
            $p = SiteContent::get($bagian);
            $hasil[] = ['slug' => $slug, 'nama' => $nama, 'ikon' => $ikon, 'tema' => $tema, 'judul' => $p['title'], 'sub' => $p['subtitle'],
                'fitur' => array_slice(array_column((array) $p['fitur'], 'judul'), 0, 4)];
        }

        return $hasil;
    }
}
