<?php

namespace App\Models\Website;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** B2: kategori artikel blog website. */
class BlogCategory extends Model
{
    protected $table = 'blog_categories';

    protected $fillable = ['name', 'slug', 'description', 'sort_order'];

    protected $casts = ['sort_order' => 'integer'];

    public function posts(): HasMany
    {
        return $this->hasMany(BlogPost::class, 'blog_category_id');
    }

    public static function slugUnik(string $teks, ?int $kecuali = null): string
    {
        $dasar = Str::limit(Str::slug($teks) ?: 'kategori', 90, '');
        $slug = $dasar;
        $n = 2;
        while (static::where('slug', $slug)->when($kecuali, fn ($q) => $q->whereKeyNot($kecuali))->exists()) {
            $slug = $dasar . '-' . $n++;
        }

        return $slug;
    }
}
