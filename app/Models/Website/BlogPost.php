<?php

namespace App\Models\Website;

use App\Models\User;
use App\Support\Web\BlogBlocks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * B2: artikel blog website. Isi artikel = blok berurutan (lihat App\Support\Web\BlogBlocks).
 * status: draft | published. published + published_at di masa depan = terjadwal.
 */
class BlogPost extends Model
{
    public const STATUS = ['draft' => 'Draf', 'published' => 'Terbit'];

    protected $table = 'blog_posts';

    protected $fillable = ['blog_category_id', 'title', 'slug', 'excerpt', 'cover', 'blocks', 'status', 'published_at',
        'author_id', 'meta_title', 'meta_description', 'is_featured'];

    protected $casts = [
        'blocks'       => 'array',
        'published_at' => 'datetime',
        'is_featured'  => 'boolean',
        'view_count'   => 'integer',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(BlogCategory::class, 'blog_category_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** Artikel yang tampil di website (terbit & tanggal terbit sudah lewat). */
    public function scopeTerbit(Builder $q): Builder
    {
        return $q->where('status', 'published')->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    public function tampil(): bool
    {
        return $this->status === 'published' && $this->published_at && $this->published_at->lte(now());
    }

    public function labelStatus(): string
    {
        if ($this->status === 'published' && $this->published_at && $this->published_at->isFuture()) {
            return 'Terjadwal';
        }

        return self::STATUS[$this->status] ?? $this->status;
    }

    public function url(): string
    {
        return Route::has('web.blog.show') ? route('web.blog.show', $this->slug) : url('/blog/' . $this->slug);
    }

    public function coverUrl(): ?string
    {
        if ($this->cover && is_file(public_path($this->cover))) {
            return asset($this->cover);
        }
        foreach (BlogBlocks::gambar($this->blocks) as $p) {
            if (is_file(public_path($p))) {
                return asset($p);
            }
        }

        return null;
    }

    public function ringkasan(int $batas = 200): string
    {
        return $this->excerpt ?: BlogBlocks::ringkasan($this->blocks, $batas);
    }

    public function menitBaca(): int
    {
        return max(1, (int) ceil(BlogBlocks::jumlahKata($this->blocks) / 200));
    }

    /** Semua gambar milik artikel (sampul + blok). */
    public function semuaGambar(): array
    {
        return array_values(array_unique(array_filter(array_merge([$this->cover], BlogBlocks::gambar($this->blocks)))));
    }

    public static function slugUnik(string $teks, ?int $kecuali = null): string
    {
        $dasar = Str::limit(Str::slug($teks) ?: 'artikel', 180, '');
        $dasar = rtrim($dasar, '-');
        $slug = $dasar;
        $n = 2;
        while (static::where('slug', $slug)->when($kecuali, fn ($q) => $q->whereKeyNot($kecuali))->exists()) {
            $slug = $dasar . '-' . $n++;
        }

        return $slug;
    }
}
