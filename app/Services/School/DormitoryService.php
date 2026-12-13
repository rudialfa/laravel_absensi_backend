<?php

namespace App\Services\School;

use App\Models\School\DormResident;
use App\Models\School\DormRoom;
use App\Models\School\Dormitory;
use App\Models\School\Student;
use App\Support\SchoolContext;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Penghuni asrama: menempatkan santri di asrama/kamar, pindah kamar, dan keluar asrama.
 * Satu santri hanya punya SATU masa tinggal aktif (end_date kosong).
 */
class DormitoryService
{
    /**
     * Tempatkan santri di asrama (dan kamar). Kalau santri sedang menghuni kamar lain,
     * masa tinggal lamanya ditutup otomatis (pindah kamar / pindah asrama).
     */
    public function assign(Student $siswa, Dormitory $asrama, ?DormRoom $kamar = null, ?string $tanggal = null, ?string $catatan = null): DormResident
    {
        if ((int) $asrama->company_id !== (int) $siswa->company_id) {
            throw new DomainException('Asrama bukan milik lembaga santri ini.');
        }

        return SchoolContext::run((int) $siswa->company_id, function () use ($siswa, $asrama, $kamar, $tanggal, $catatan) {
            return DB::transaction(function () use ($siswa, $asrama, $kamar, $tanggal, $catatan) {
                $siswa = Student::whereKey($siswa->id)->lockForUpdate()->firstOrFail();

                if ($siswa->status !== 'aktif') {
                    throw new DomainException("Santri {$siswa->name} tidak aktif ({$siswa->status}).");
                }
                if (!$asrama->is_active) {
                    throw new DomainException("Asrama {$asrama->name} tidak aktif.");
                }
                if ($asrama->gender !== null && $asrama->gender !== $siswa->gender) {
                    throw new DomainException("Asrama {$asrama->name} khusus " . $asrama->genderLabel() . '.');
                }
                if ($kamar) {
                    if ((int) $kamar->dormitory_id !== (int) $asrama->id) {
                        throw new DomainException("Kamar {$kamar->name} bukan bagian dari asrama {$asrama->name}.");
                    }
                    if (!$kamar->is_active) {
                        throw new DomainException("Kamar {$kamar->name} tidak aktif.");
                    }
                }

                $tgl = Carbon::parse($tanggal ?? now()->toDateString())->toDateString();
                $lama = DormResident::where('student_id', $siswa->id)->whereNull('end_date')->lockForUpdate()->first();

                if ($lama && (int) $lama->dormitory_id === (int) $asrama->id && (int) $lama->dorm_room_id === (int) $kamar?->id) {
                    return $lama; // sudah di kamar itu
                }

                if ($kamar && $kamar->capacity !== null) {
                    $terisi = DormResident::where('dorm_room_id', $kamar->id)->whereNull('end_date')->lockForUpdate()->count();
                    if ($terisi >= $kamar->capacity) {
                        throw new DomainException("Kamar {$kamar->name} sudah penuh ({$terisi}/{$kamar->capacity}).");
                    }
                }

                if ($lama) {
                    if ($lama->start_date->toDateString() > $tgl) {
                        throw new DomainException('Tanggal pindah tidak boleh sebelum tanggal mulai menghuni kamar sebelumnya.');
                    }
                    $lama->forceFill(['end_date' => $tgl])->save();
                }

                $baru = new DormResident();
                $baru->forceFill([
                    'company_id'   => $siswa->company_id,
                    'student_id'   => $siswa->id,
                    'dormitory_id' => $asrama->id,
                    'dorm_room_id' => $kamar?->id,
                    'start_date'   => $tgl,
                    'notes'        => $catatan,
                ])->save();

                if (!$siswa->is_boarding) {
                    $siswa->forceFill(['is_boarding' => true])->save();
                }

                return $baru;
            });
        });
    }

    /** Santri keluar dari asrama (tidak mukim lagi). */
    public function release(Student $siswa, ?string $tanggal = null): void
    {
        SchoolContext::run((int) $siswa->company_id, function () use ($siswa, $tanggal) {
            DB::transaction(function () use ($siswa, $tanggal) {
                $tgl = Carbon::parse($tanggal ?? now()->toDateString())->toDateString();
                DormResident::where('student_id', $siswa->id)->whereNull('end_date')->get()
                    ->each(fn (DormResident $r) => $r->forceFill(['end_date' => $tgl])->save());

                $segar = Student::whereKey($siswa->id)->first();
                if ($segar && $segar->is_boarding) {
                    $segar->forceFill(['is_boarding' => false])->save();
                }
            });
        });
    }

    /** Masa tinggal aktif santri (null kalau tidak menghuni asrama). */
    public function current(Student $siswa): ?DormResident
    {
        return DormResident::forSchool((int) $siswa->company_id)
            ->where('student_id', $siswa->id)
            ->whereNull('end_date')
            ->with(['dormitory', 'room'])
            ->first();
    }
}
