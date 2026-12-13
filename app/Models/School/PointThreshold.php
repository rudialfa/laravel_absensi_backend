<?php

namespace App\Models\School;

use App\Models\School\Concerns\Auditable;
use App\Models\School\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/** Ambang tindakan poin (tahap S7d): misalnya 25 = teguran, 50 = SP1, 100 = panggilan orang tua. */
class PointThreshold extends Model
{
    use Auditable, BelongsToSchool;

    protected $table = 'school_point_thresholds';

    protected $fillable = ['points', 'name', 'action', 'notify_guardian'];

    protected $attributes = ['notify_guardian' => true];

    protected $casts = ['points' => 'integer', 'notify_guardian' => 'boolean'];

    protected static function booted(): void
    {
        static::saving(function (PointThreshold $a) {
            $poin = $a->getAttributes()['points'] ?? null;
            if (!is_numeric($poin) || (int) $poin < 1 || (int) $poin > 10000) {
                throw new InvalidArgumentException('Poin ambang harus angka 1 - 10000.');
            }
            $a->name = mb_substr(trim((string) $a->name), 0, 100);
            if ($a->name === '') {
                throw new InvalidArgumentException('Nama ambang wajib diisi.');
            }
        });

        $cek = function (PointThreshold $a) {
            $ada = static::forSchool((int) $a->company_id)->where('points', (int) $a->points)
                ->when($a->exists, fn ($q) => $q->whereKeyNot($a->getKey()))->value('name');
            if ($ada !== null) {
                throw new InvalidArgumentException("Ambang {$a->points} poin sudah ada ({$ada}).");
            }
        };
        static::creating($cek);
        static::updating($cek);
    }
}
