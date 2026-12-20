<?php

namespace App\Modules\NameCard\Contracts;

/**
 * Jembatan ke data program utama. Bila config/namecard.php tidak cukup,
 * buat class sendiri yang mengimplementasikan interface ini.
 */
interface CardData
{
    /** Perusahaan milik user yang login, atau null. */
    public function companyIdFor(mixed $user): ?int;

    /** Semua perusahaan, untuk pilihan superadmin. @return array<int, string> id => nama */
    public function companies(): array;

    /** @return array<string, string|null> name, address, phone, email, website, logo */
    public function company(int $companyId): array;

    /**
     * Karyawan milik satu perusahaan.
     *
     * @return array<int, array<string, mixed>> id, name, code, position, department, phone, photo
     */
    public function employees(int $companyId): array;

    public function ownsEmployee(int $companyId, int $employeeId): bool;
}