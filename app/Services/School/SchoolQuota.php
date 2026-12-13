<?php

namespace App\Services\School;

use App\Models\CompanySubscription;
use App\Models\SubscriptionPlan;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Kuota siswa dari paket langganan (tahap S8a).
 * Dihitung dari siswa berstatus "aktif" (siswa lulus / pindah / keluar / nonaktif tidak memakan kuota).
 * Paket tanpa max_students, atau sekolah tanpa langganan, dianggap tanpa batas di sini
 * (penguncian karena belum / tidak berlangganan diurus SchoolGate).
 */
class SchoolQuota
{
    public function paket(int $companyId): ?SubscriptionPlan
    {
        $planId = CompanySubscription::where('company_id', $companyId)->value('plan_id');

        return $planId ? SubscriptionPlan::find($planId) : null;
    }

    public function batasSiswa(int $companyId): ?int
    {
        $batas = $this->paket($companyId)?->max_students;

        return $batas === null ? null : (int) $batas;
    }

    public function jumlahSiswaAktif(int $companyId): int
    {
        return DB::table('students')->where('company_id', $companyId)->where('status', 'aktif')->whereNull('deleted_at')->count();
    }

    /** Sisa kuota; null = tanpa batas. */
    public function sisaSiswa(int $companyId): ?int
    {
        $batas = $this->batasSiswa($companyId);

        return $batas === null ? null : max(0, $batas - $this->jumlahSiswaAktif($companyId));
    }

    /** Lempar DomainException bila menambah $tambah siswa aktif melewati batas paket. */
    public function pastikanCukup(int $companyId, int $tambah = 1): void
    {
        $batas = $this->batasSiswa($companyId);
        if ($batas === null) {
            return;
        }
        $aktif = $this->jumlahSiswaAktif($companyId);
        if ($aktif + $tambah > $batas) {
            $paket = $this->paket($companyId)?->name ?? '-';
            throw new DomainException("Kuota siswa paket {$paket} sudah penuh ({$aktif} dari {$batas} siswa aktif). Upgrade paket, atau ubah status siswa yang sudah lulus / keluar.");
        }
    }
}
