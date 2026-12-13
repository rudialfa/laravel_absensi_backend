<?php

namespace App\Models\School;

use App\Models\School\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kegiatan: ekskul, ibadah berjamaah, upacara, kajian, les.
 *
 * Peserta (participant_scope):
 * - anggota : siswa di activity_members
 * - unit    : semua siswa aktif di unit kegiatan (atau semua unit kalau unit kosong)
 * - kelas   : siswa di kelas yang terdaftar di activity_classes
 *
 * Kelola lewat App\Services\School\ActivityService.
 */
class SchoolActivity extends Model
{
    use BelongsToSchool;

    public const CATEGORIES = ['ekskul', 'ibadah', 'upacara', 'kajian', 'les', 'lainnya'];

    public const SCOPES = ['anggota', 'unit', 'kelas'];

    protected $fillable = [
        'school_unit_id', 'name', 'category', 'participant_scope', 'is_mandatory', 'skip_holidays',
        'open_before_minutes', 'late_after_minutes', 'supervisor_user_id', 'is_active',
    ];

    protected $casts = [
        'is_mandatory'        => 'boolean',
        'skip_holidays'       => 'boolean',
        'open_before_minutes' => 'integer',
        'late_after_minutes'  => 'integer',
        'is_active'           => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (SchoolActivity $k) {
            if (!in_array($k->category, self::CATEGORIES, true)) {
                throw new \InvalidArgumentException("Kategori kegiatan '{$k->category}' tidak dikenal.");
            }
            $k->participant_scope = $k->participant_scope ?: 'anggota';
            if (!in_array($k->participant_scope, self::SCOPES, true)) {
                throw new \InvalidArgumentException("Cakupan peserta '{$k->participant_scope}' tidak dikenal (anggota / unit / kelas).");
            }
        });

        $cek = fn (SchoolActivity $k) => $k->assertSameSchool([
            SchoolUnit::class => $k->school_unit_id,
            User::class       => $k->supervisor_user_id,
        ]);
        static::creating($cek);
        static::updating($cek);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(SchoolUnit::class, 'school_unit_id');
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_user_id');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(ActivitySchedule::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(ActivityMember::class);
    }

    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(SchoolClass::class, 'activity_classes')->withPivot('company_id')->withTimestamps();
    }

    public function devices(): BelongsToMany
    {
        return $this->belongsToMany(SchoolDevice::class, 'activity_devices')->withPivot('company_id')->withTimestamps();
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(ActivityAttendance::class);
    }
}
