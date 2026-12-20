<?php

namespace App\Modules\NameCard\Models;

use Illuminate\Database\Eloquent\Model;

class CardTemplate extends Model
{
    /** Urutan dari paket terendah ke tertinggi. Paket Premium membuka semua template. */
    public const TIERS = ['free', 'basic', 'premium'];

    protected $fillable = ['slug', 'name', 'design', 'tier', 'is_active', 'sort'];

    protected $casts = ['design' => 'array', 'is_active' => 'boolean', 'sort' => 'integer'];
}
