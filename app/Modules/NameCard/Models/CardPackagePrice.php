<?php

namespace App\Modules\NameCard\Models;

use Illuminate\Database\Eloquent\Model;

/** Harga paket Basic & Premium (sekali bayar). Diatur superadmin. */
class CardPackagePrice extends Model
{
    protected $fillable = ['package', 'price', 'is_active'];

    protected $casts = ['price' => 'decimal:2', 'is_active' => 'boolean'];
}
