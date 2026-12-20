<?php

namespace App\Modules\NameCard\Services;

use App\Modules\NameCard\Models\EmployeeCard;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class QrCardService
{
    /** 32 karakter tanpa I, L, O, U supaya tidak tertukar saat dibaca manusia. */
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    /** Kode QR aktif milik karyawan. Dibuat otomatis bila belum ada. */
    public function forEmployee(int $companyId, int $employeeId): EmployeeCard
    {
        $active = fn () => EmployeeCard::where('company_id', $companyId)
            ->where('employee_id', $employeeId)->where('active', 1)->first();

        if ($card = $active()) {
            return $card;
        }

        try {
            return $this->create($companyId, $employeeId);
        } catch (QueryException $e) {
            // Dua permintaan bersamaan: pakai kartu yang lebih dulu tersimpan.
            return $active() ?? throw $e;
        }
    }

    /** Kartu hilang atau rusak: QR lama langsung tidak berlaku, QR baru dibuat. */
    public function replace(int $companyId, int $employeeId): EmployeeCard
    {
        return DB::transaction(function () use ($companyId, $employeeId) {
            $this->revoke($companyId, $employeeId);

            return $this->create($companyId, $employeeId);
        });
    }

    /** Dipanggil juga saat karyawan keluar. */
    public function revoke(int $companyId, int $employeeId): void
    {
        EmployeeCard::where('company_id', $companyId)
            ->where('employee_id', $employeeId)
            ->where('active', 1)
            ->update(['active' => null, 'revoked_at' => now()]);
    }

    /**
     * Dipakai endpoint absensi: isi QR -> kartu aktif, atau null bila tidak sah.
     * $companyId diambil dari alat yang melakukan scan, bukan dari isi QR.
     */
    public function resolve(string $scanned, int $companyId): ?EmployeeCard
    {
        $token = strtoupper(trim($scanned));

        if (! preg_match('/^['.self::ALPHABET.']{16}$/D', $token)) {
            return null;
        }

        return EmployeeCard::where('token', $token)
            ->where('company_id', $companyId)
            ->where('active', 1)
            ->first();
    }

    private function create(int $companyId, int $employeeId): EmployeeCard
    {
        $token = '';
        for ($i = 0; $i < 16; $i++) {
            $token .= self::ALPHABET[random_int(0, 31)];
        }

        return EmployeeCard::create([
            'company_id' => $companyId,
            'employee_id' => $employeeId,
            'token' => $token,
            'active' => 1,
        ]);
    }
}