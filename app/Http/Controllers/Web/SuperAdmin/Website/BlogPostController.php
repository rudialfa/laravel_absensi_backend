<?php

namespace App\Http\Controllers\Web\SuperAdmin\Website;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Website\BlogCategory;
use App\Models\Website\BlogPost;
use App\Support\Web\BlogBlocks;
use App\Support\Web\SiteContent;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * B2: Website > Blog. Artikel tersusun dari blok (teks, subjudul, gambar, galeri, kutipan, video) yang bisa diurutkan.
 * Gambar disimpan di public/image/blog; gambar yang tidak dipakai lagi langsung dihapus dari server.
 */
class BlogPostController extends Controller
{
    private const TZ = 'Asia/Jakarta';

    public function index(Request $request)
    {
        $status = $request->query('status');
        $kategori = $request->query('kategori');
        $cari = trim((string) $request->query('q', ''));

        $artikel = BlogPost::with('category:id,name', 'author:id,name')
            ->when($status === 'draft', fn ($q) => $q->where('status', 'draft'))
            ->when($status === 'terbit', fn ($q) => $q->terbit())
            ->when($status === 'terjadwal', fn ($q) => $q->where('status', 'published')->where('published_at', '>', now()))
            ->when($kategori === 'tanpa', fn ($q) => $q->whereNull('blog_category_id'))
            ->when(is_numeric($kategori), fn ($q) => $q->where('blog_category_id', (int) $kategori))
            ->when($cari !== '', fn ($q) => $q->where('title', 'like', "%{$cari}%"))
            ->orderByRaw("CASE WHEN status = 'draft' THEN 0 ELSE 1 END")
            ->orderByDesc('published_at')->orderByDesc('id')
            ->paginate(20)->withQueryString();

        return view('pages.superadmin.website.posts.index', [
            'artikel'  => $artikel,
            'kategori' => BlogCategory::orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'filter'   => compact('status', 'kategori', 'cari'),
            'hitung'   => [
                'semua'     => BlogPost::count(),
                'terbit'    => BlogPost::terbit()->count(),
                'draft'     => BlogPost::where('status', 'draft')->count(),
                'terjadwal' => BlogPost::where('status', 'published')->where('published_at', '>', now())->count(),
            ],
        ]);
    }

    public function create()
    {
        return $this->form(new BlogPost(['status' => 'draft', 'blocks' => [['type' => 'text', 'html' => null]]]));
    }

    public function edit(BlogPost $post)
    {
        return $this->form($post);
    }

    public function store(Request $request)
    {
        $post = $this->simpan($request, new BlogPost());

        return redirect()->route('superadmin.website.posts.edit', $post)
            ->with('success', $post->tampil() ? 'Artikel diterbitkan dan sudah tampil di website.' : 'Artikel disimpan sebagai ' . strtolower($post->labelStatus()) . '.');
    }

    public function update(Request $request, BlogPost $post)
    {
        $this->simpan($request, $post);
        $post->refresh();

        return redirect()->route('superadmin.website.posts.edit', $post)
            ->with('success', 'Artikel disimpan (' . strtolower($post->labelStatus()) . ').');
    }

    /** Terbitkan sekarang / jadikan draf lagi. */
    public function status(Request $request, BlogPost $post)
    {
        $jadi = $request->validate(['status' => ['required', Rule::in(array_keys(BlogPost::STATUS))]])['status'];
        if ($jadi === 'published') {
            if (! BlogBlocks::punyaIsi($post->blocks)) {
                return back()->with('error', 'Artikel belum ada isinya (teks, gambar, atau video), belum bisa diterbitkan.');
            }
            if ($post->status !== 'published' || ! $post->published_at) {
                // dari draf: terbit sekarang, kecuali tanggal terbit sudah diatur ke depan (terjadwal)
                $post->published_at = $post->published_at && $post->published_at->isFuture() ? $post->published_at : now();
            }
            $post->status = 'published';
        } else {
            $post->status = 'draft';
        }
        if ($post->isDirty()) {
            $post->save();
            AuditLog::record($jadi === 'published' ? 'publish_blog_post' : 'unpublish_blog_post', $post, "Artikel \"{$post->title}\": " . $post->labelStatus());
        }

        return back()->with('success', $jadi === 'published' ? 'Artikel ' . strtolower($post->labelStatus()) . '.' : 'Artikel dijadikan draf (tidak tampil di website).');
    }

    public function destroy(BlogPost $post)
    {
        $judul = $post->title;
        $gambar = $post->semuaGambar();
        $post->delete();
        foreach ($gambar as $p) {
            SiteContent::hapusBerkas($p);
        }
        AuditLog::record('delete_blog_post', null, "Artikel \"{$judul}\" dihapus beserta " . count($gambar) . ' gambar');

        return redirect()->route('superadmin.website.posts.index')->with('success', "Artikel \"{$judul}\" dihapus.");
    }

    private function form(BlogPost $post)
    {
        $kb = fn (string $v) => (int) (preg_match('/^(\d+)\s*([KMG]?)/i', trim($v), $m)
            ? $m[1] * ['' => 1 / 1024, 'K' => 1, 'M' => 1024, 'G' => 1048576][strtoupper($m[2])] : 0);

        return view('pages.superadmin.website.posts.form', [
            'post'     => $post,
            'kategori' => BlogCategory::orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'jenis'    => BlogBlocks::JENIS,
            'batas'    => [
                'file_kb' => min(BlogBlocks::GAMBAR_MAKS_KB, $kb((string) ini_get('upload_max_filesize')) ?: BlogBlocks::GAMBAR_MAKS_KB),
                'post_kb' => $kb((string) ini_get('post_max_size')) ?: 8192,
                'jumlah'  => (int) ini_get('max_file_uploads') ?: 20,
            ],
            'tz'       => self::TZ,
        ]);
    }

    private function simpan(Request $request, BlogPost $post): BlogPost
    {
        $data = $request->validate([
            'title'            => 'required|string|max:200',
            'slug'             => 'nullable|string|max:200',
            'blog_category_id' => 'nullable|integer|exists:blog_categories,id',
            'excerpt'          => 'nullable|string|max:400',
            'meta_title'       => 'nullable|string|max:200',
            'meta_description' => 'nullable|string|max:300',
            'is_featured'      => 'nullable|boolean',
            'status'           => ['required', Rule::in(array_keys(BlogPost::STATUS))],
            'published_at'     => 'nullable|date',
            'blocks'           => 'required|string|max:400000',
            'cover'            => 'nullable|file|mimes:jpg,jpeg,png,webp|max:' . BlogBlocks::GAMBAR_MAKS_KB,
            'hapus_cover'      => 'nullable|boolean',
        ], [
            'cover.mimes' => 'Gambar sampul harus JPG, PNG, atau WEBP.',
            'cover.max'   => 'Gambar sampul maksimal 4 MB.',
        ], [
            'title' => 'judul', 'excerpt' => 'ringkasan', 'blog_category_id' => 'kategori', 'published_at' => 'tanggal terbit', 'cover' => 'gambar sampul',
        ]);

        $mentah = json_decode($data['blocks'], true);
        if (! is_array($mentah)) {
            throw ValidationException::withMessages(['blocks' => 'Isi artikel tidak terbaca. Muat ulang halaman lalu coba lagi.']);
        }
        $lama = $post->exists ? $post->semuaGambar() : [];
        $gambar = array_filter((array) $request->file('gambar', []), fn ($f) => $f instanceof UploadedFile);
        $galeri = (array) $request->file('galeri', []);
        [$blok, $tunda] = BlogBlocks::periksa($mentah, $gambar, $galeri, BlogBlocks::gambar($post->blocks));

        $terbit = $data['status'] === 'published';
        if ($terbit && ! BlogBlocks::punyaIsi($blok)) {
            throw ValidationException::withMessages(['blocks' => 'Artikel yang diterbitkan harus punya isi (teks, gambar, atau video).']);
        }
        $tanggal = ! empty($data['published_at']) ? Carbon::parse($data['published_at'], self::TZ)->setTimezone(config('app.timezone')) : null;
        if ($terbit) {
            $tanggal ??= ($post->status === 'published' && $post->published_at ? $post->published_at : now());
        }

        $baru = [];
        try {
            [$blok, $baru] = BlogBlocks::simpanTertunda($blok, $tunda, 'blog-' . mb_substr($data['title'], 0, 40));
            if ($request->hasFile('cover')) {
                $baru[] = $sampul = SiteContent::simpanBerkas($request->file('cover'), 'sampul-' . mb_substr($data['title'], 0, 40), BlogBlocks::FOLDER);
            } else {
                $sampul = ! empty($data['hapus_cover']) ? null : $post->cover;
            }

            $sebelum = $post->exists ? $post->only(['title', 'status', 'published_at']) : null;
            DB::transaction(function () use ($post, $data, $blok, $sampul, $tanggal) {
                $post->fill([
                    'title'            => $data['title'],
                    'slug'             => BlogPost::slugUnik(trim((string) ($data['slug'] ?? '')) ?: $data['title'], $post->id),
                    'blog_category_id' => $data['blog_category_id'] ?? null,
                    'excerpt'          => SiteContent::teks($data['excerpt'] ?? null),
                    'cover'            => $sampul,
                    'blocks'           => $blok,
                    'status'           => $data['status'],
                    'published_at'     => $tanggal,
                    'meta_title'       => SiteContent::teks($data['meta_title'] ?? null),
                    'meta_description' => SiteContent::teks($data['meta_description'] ?? null),
                    'is_featured'      => ! empty($data['is_featured']),
                ]);
                if (! $post->exists) {
                    $post->author_id = auth()->id();
                }
                $post->save();
            });
        } catch (Throwable $e) {
            foreach ($baru as $p) {
                SiteContent::hapusBerkas($p);
            }
            throw $e;
        }

        // gambar lama yang tidak dipakai lagi dihapus dari server
        foreach (array_diff($lama, $post->semuaGambar()) as $p) {
            SiteContent::hapusBerkas($p);
        }

        AuditLog::record($sebelum ? 'update_blog_post' : 'create_blog_post', $post,
            ($sebelum ? 'Artikel diubah' : 'Artikel dibuat') . ": \"{$post->title}\" (" . $post->labelStatus() . ', ' . count($blok) . ' blok)');

        return $post;
    }
}
