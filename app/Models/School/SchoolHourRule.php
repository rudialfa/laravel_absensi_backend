<?php

namespace App\Models\School;

use App\Models\School\Concerns\Auditable;
use App\Models\School\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aturan jam sekolah yang menimpa jam bawaan unit (lihat App\Services\School\SchoolHoursService).
 *
 * - applies_to : siswa / pegawai / semua (aturan pegawai hanya bisa untuk seluruh unit)
 * - target     : unit / shift / tingkat / kelas
 * - day_of_week: 1-7 atau kosong (semua hari);  start_date-end_date: rentang tanggal atau kosong (berlaku terus)
 * - is_school_day: true (masuk) / false (libur) / kosong (tidak diubah)
 * - kolom jam yang kosong = tidak diubah
 */
class SchoolHourRule extends Model
{
    use Auditable, BelongsToSchool;

    public const APPLIES = ['siswa', 'pegawai', 'semua'];

    public const TARGETS = ['unit', 'shift', 'tingkat', 'kelas'];

    public const JAM = ['gate_open_at', 'check_in_time', 'late_after', 'check_out_earliest', 'check_out_time', 'auto_absent_at'];

    protected $fillable = [
        'school_unit_id', 'name', 'applies_to', 'target', 'school_shift_id', 'grade_level', 'school_class_id',
        'day_of_week', 'start_date', 'end_date', 'is_school_day',
        'gate_open_at', 'check_in_time', 'late_after', 'check_out_earliest', 'check_out_time', 'auto_absent_at', 'is_active',
    ];

    protected $attributes = ['applies_to' => 'siswa', 'target' => 'unit', 'is_active' => true];

    protected $casts = [
        'grade_level'   => 'integer',
        'day_of_week'   => 'integer',
        'start_date'    => 'date',
        'end_date'      => 'date',
        'is_school_day' => 'boolean',
        'is_active'     => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (SchoolHourRule $r) {
            $r->name = trim((string) $r->name);
            if ($r->name === '') {
                throw new \InvalidArgumentException('Nama aturan jam wajib diisi.');
            }
            if (!in_array($r->applies_to, self::APPLIES, true)) {
                throw new \InvalidArgumentException("Aturan jam berlaku untuk '{$r->applies_to}' tidak dikenal (siswa / pegawai / semua).");
            }
            if (!in_array($r->target, self::TARGETS, true)) {
                throw new \InvalidArgumentException("Target aturan jam '{$r->target}' tidak dikenal (unit / shift / tingkat / kelas).");
            }
            if ($r->applies_to !== 'siswa' && $r->target !== 'unit') {
                throw new \InvalidArgumentException('Aturan jam untuk pegawai hanya bisa berlaku untuk seluruh unit.');
            }

            // Hanya kolom milik target yang dipakai.
            if ($r->target !== 'shift') {
                $r->school_shift_id = null;
            }
            if ($r->target !== 'tingkat') {
                $r->grade_level = null;
            }
            if ($r->target !== 'kelas') {
                $r->school_class_id = null;
            }
            if ($r->target === 'shift' && !$r->school_shift_id) {
                throw new \InvalidArgumentException('Pilih shift untuk aturan jam bertarget shift.');
            }
            if ($r->target === 'tingkat' && ($r->grade_level === null || $r->grade_level < 0 || $r->grade_level > 12)) {
                throw new \InvalidArgumentException('Tingkat untuk aturan jam harus 0 sampai 12.');
            }
            if ($r->target === 'kelas' && !$r->school_class_id) {
                throw new \InvalidArgumentException('Pilih kelas untuk aturan jam bertarget kelas.');
            }

            if ($r->day_of_week !== null && ($r->day_of_week < 1 || $r->day_of_week > 7)) {
                throw new \InvalidArgumentException('Hari harus 1 (Senin) sampai 7 (Minggu), atau kosong untuk semua hari.');
            }
            if ($r->start_date && !$r->end_date) {
                $r->end_date = $r->start_date;
            }
            if ($r->end_date && !$r->start_date) {
                throw new \InvalidArgumentException('Isi tanggal mulai aturan jam.');
            }
            if ($r->start_date && $r->end_date && $r->end_date->lt($r->start_date)) {
                throw new \InvalidArgumentException('Tanggal selesai aturan jam harus sesudah tanggal mulai.');
            }

            $adaJam = false;
            foreach (self::JAM as $k) {
                if ($r->{$k} === '') {
                    $r->{$k} = null;
                }
                if ($r->{$k} !== null) {
                    $r->{$k} = ActivitySchedule::rapikanJam((string) $r->{$k});
                    $adaJam = true;
                }
            }
            if (!$adaJam && $r->is_school_day === null) {
                throw new \InvalidArgumentException('Aturan jam tidak mengubah apa pun: isi jam atau status masuk/libur.');
            }
            if ($r->check_in_time && $r->late_after && $r->late_after < $r->check_in_time) {
                throw new \InvalidArgumentException('Batas terlambat tidak boleh sebelum jam masuk.');
            }
            if ($r->check_out_earliest && $r->check_out_time && $r->check_out_time < $r->check_out_earliest) {
                throw new \InvalidArgumentException('Jam pulang tidak boleh sebelum batas pulang paling awal.');
            }
        });

        $cek = function (SchoolHourRule $r) {
            $r->assertSameSchool([
                SchoolUnit::class  => $r->school_unit_id,
                SchoolShift::class => $r->school_shift_id,
                SchoolClass::class => $r->school_class_id,
            ]);
            $unitTarget = $r->school_shift_id
                ? SchoolShift::withoutGlobalScope('school')->whereKey($r->school_shift_id)->value('school_unit_id')
                : ($r->school_class_id ? SchoolClass::withoutGlobalScope('school')->whereKey($r->school_class_id)->value('school_unit_id') : null);
            if ($unitTarget !== null && (int) $unitTarget !== (int) $r->school_unit_id) {
                throw new \InvalidArgumentException('Shift / kelas pada aturan jam harus dari unit yang sama.');
            }
        };
        static::creating($cek);
        static::updating($cek);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(SchoolUnit::class, 'school_unit_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(SchoolShift::class, 'school_shift_id');
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'school_class_id');
    }
}
