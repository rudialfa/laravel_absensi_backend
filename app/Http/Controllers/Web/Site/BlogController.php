<?php

namespace App\Http\Controllers\Web\Site;

use App\Http\Controllers\Controller;
use App\Models\Website\BlogCategory;
use App\Models\Website\BlogPost;
use Illuminate\Http\Request;

/** B3: blog website publik: daftar, kategori, cari, detail artikel. */
class BlogController extends Controller
{
    public function index(Request $request)
    {
        $cari = mb_substr(trim((string) $request->query('q', '')), 0, 80);

        return $this->daftar($request, null, $cari);
    }

    public function category(Request $request, string $slug)
    {
        $kat = BlogCategory::where('slug', $slug)->firstOrFail();

        return $this->daftar($request, $kat, '');
    }

    public function show(Request $request, string $slug)
    {
        $a = BlogPost::with('category:id,name,slug', 'author:id,name')->where('slug', $slug)->firstOrFail();
        $pratinjau = false;
        if (! $a->tampil()) {
            // draf / terjadwal hanya bisa dilihat superadmin (pratinjau)
            abort_unless(optional($request->user())->role === 'superadmin', 404);
            $pratinjau = true;
        } else {
            $kunci = 'blog_dibaca_' . $a->id;
            if ($request->hasSession() && ! $request->session()->has($kunci)) {
                $request->session()->put($kunci, 1);
                BlogPost::whereKey($a->id)->increment('view_count');
            }
        }

        $terkait = BlogPost::terbit()->whereKeyNot($a->id)
            ->when($a->blog_category_id, fn ($q) => $q->orderByRaw('CASE WHEN blog_category_id = ? THEN 0 ELSE 1 END', [$a->blog_category_id]))
            ->orderByDesc('published_at')->limit(3)->get();

        return view('site.blog.show', ['a' => $a, 'terkait' => $terkait, 'pratinjau' => $pratinjau]);
    }

    private function daftar(Request $request, ?BlogCategory $kat, string $cari)
    {
        $q = BlogPost::terbit()->with('category:id,name,slug')
            ->when($kat, fn ($w) => $w->where('blog_category_id', $kat->id))
            ->when($cari !== '', fn ($w) => $w->where(fn ($x) => $x->where('title', 'like', '%' . addcslashes($cari, '%_\\') . '%')
                ->orWhere('excerpt', 'like', '%' . addcslashes($cari, '%_\\') . '%')));

        $unggulan = null;
        if (! $kat && $cari === '' && (int) $request->query('page', 1) <= 1) {
            $unggulan = (clone $q)->orderByDesc('is_featured')->orderByDesc('published_at')->first();
        }
        $artikel = $q->when($unggulan, fn ($w) => $w->whereKeyNot($unggulan->id))
            ->orderByDesc('published_at')->paginate(9)->withQueryString();

        return view('site.blog.index', [
            'artikel'  => $artikel,
            'unggulan' => $unggulan,
            'kat'      => $kat,
            'cari'     => $cari,
            'kategori' => BlogCategory::whereHas('posts', fn ($w) => $w->terbit())->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'slug']),
        ]);
    }
}
