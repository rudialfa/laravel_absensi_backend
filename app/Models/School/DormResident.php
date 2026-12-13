<?php

namespace App\Models\School;

use App\Models\School\Concerns\Auditable;
use App\Models\School\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Penghuni asrama (satu baris per masa tinggal di satu kamar). end_date kosong = masih menghuni. */
class DormResident extends Model
{
    use Auditable, BelongsToSchool;

    protected $guarded = ['id'];

    protected $casts = [
        'start_date' => 'date',
        'end_date'   => 'date',
    ];

    protected static function booted(): void
    {
        $cek = fn (DormResident $r) => $r->assertSameSchool([
            Student::class   => $r->student_id,
            Dormitory::class => $r->dormitory_id,
            DormRoom::class  => $r->dorm_room_id,
        ]);
        static::creating($cek);
        static::updating($cek);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function dormitory(): BelongsTo
    {
        return $this->belongsTo(Dormitory::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(DormRoom::class, 'dorm_room_id');
    }
}
