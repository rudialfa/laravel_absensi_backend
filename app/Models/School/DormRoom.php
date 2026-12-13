<?php

namespace App\Models\School;

use App\Models\School\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Kamar asrama. capacity kosong = tanpa batas. */
class DormRoom extends Model
{
    use BelongsToSchool;

    protected $fillable = ['dormitory_id', 'name', 'capacity', 'is_active'];

    /** Bawaan saat dibuat lewat create() (sama dengan default kolom di database). */
    protected $attributes = ['is_active' => true];

    protected $casts = [
        'capacity'  => 'integer',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (DormRoom $k) {
            $k->name = trim((string) $k->name);
            if ($k->name === '') {
                throw new \InvalidArgumentException('Nama kamar wajib diisi.');
            }
            if ($k->capacity !== null && (int) $k->capacity < 1) {
                throw new \InvalidArgumentException('Kapasitas kamar minimal 1, atau kosong untuk tanpa batas.');
            }
        });

        $cek = fn (DormRoom $k) => $k->assertSameSchool([Dormitory::class => $k->dormitory_id]);
        static::creating($cek);
        static::updating($cek);
    }

    public function dormitory(): BelongsTo
    {
        return $this->belongsTo(Dormitory::class);
    }

    public function residents(): HasMany
    {
        return $this->hasMany(DormResident::class);
    }

    public function activeResidents(): HasMany
    {
        return $this->hasMany(DormResident::class)->whereNull('end_date');
    }
}
