<?php

namespace App\Services\School;

use App\Models\School\RfidCard;
use App\Models\School\SchoolStaff;
use App\Models\School\Student;
use App\Models\User;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Memberi, mengganti, dan mencari kartu RFID siswa maupun pegawai. */
class RfidCardService
{
    /**
     * Pasang kartu ke siswa atau pegawai.
     * - Kartu aktif lain milik orang yang sama otomatis dinonaktifkan (alasan "diganti").
     * - Kalau UID masih aktif dipakai orang lain di lembaga yang sama, ditolak.
     */
    public function assign(Model $pemegang, string $uid, ?int $olehUserId = null): RfidCard
    {
        $this->pastikanPemegangSah($pemegang);

        $companyId = (int) $pemegang->company_id;
        $uid       = RfidCard::normalizeUid($uid);

        return DB::transaction(function () use ($pemegang, $companyId, $uid, $olehUserId) {
            $dipakai = RfidCard::forSchool($companyId)
                ->where('active_uid', $uid)
                ->lockForUpdate()
                ->first();

            if ($dipakai) {
                if ($dipakai->cardable_type === $pemegang->getMorphClass() && (int) $dipakai->cardable_id === (int) $pemegang->getKey()) {
                    return $dipakai;
                }
                $nama = $dipakai->cardable?->name ?? '(tidak diketahui)';
                throw new DomainException("Kartu {$uid} masih aktif dipakai oleh {$nama}. Nonaktifkan dulu kartu itu.");
            }

            RfidCard::forSchool($companyId)
                ->where('cardable_type', $pemegang->getMorphClass())
                ->where('cardable_id', $pemegang->getKey())
                ->whereNotNull('active_uid')
                ->lockForUpdate()
                ->get()
                ->each(fn (RfidCard $lama) => $lama->deactivate('nonaktif', 'diganti'));

            $kartu = new RfidCard();
            $kartu->forceFill([
                'company_id'    => $companyId,
                'uid'           => $uid,
                'cardable_type' => $pemegang->getMorphClass(),
                'cardable_id'   => $pemegang->getKey(),
                'status'        => 'aktif',
                'issued_at'     => now(),
                'created_by'    => $olehUserId,
            ])->save();

            return $kartu;
        });
    }

    /** Cari kartu AKTIF berdasarkan UID di satu lembaga (dipakai saat tap di tahap berikutnya). */
    public function findActive(int $companyId, string $uid): ?RfidCard
    {
        return RfidCard::forSchool($companyId)
            ->where('active_uid', RfidCard::normalizeUid($uid))
            ->with('cardable')
            ->first();
    }

    private function pastikanPemegangSah(Model $pemegang): void
    {
        if ($pemegang instanceof Student) {
            if ($pemegang->status !== 'aktif') {
                throw new DomainException("Siswa {$pemegang->name} berstatus {$pemegang->status}; kartu hanya untuk siswa aktif.");
            }
            return;
        }

        if ($pemegang instanceof User) {
            if ($pemegang->company_id === null || !in_array($pemegang->role, SchoolStaff::ROLES, true)) {
                throw new DomainException('Kartu pegawai hanya untuk akun sekolah dengan role ' . implode('/', SchoolStaff::ROLES) . '.');
            }
            return;
        }

        throw new DomainException('Pemegang kartu hanya siswa atau pegawai.');
    }
}
