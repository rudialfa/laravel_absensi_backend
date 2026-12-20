<?php

namespace App\Modules\NameCard\Services;

use App\Models\Company;
use App\Models\User;
use App\Modules\NameCard\Contracts\CardData;

/**
 * Jembatan ke data aplikasi: perusahaan = companies (type company), karyawan = users aktif
 * dengan role di config namecard.employee_roles. Logo = companies.image_url, foto = users.image_url
 * (keduanya path relatif folder public, atau URL penuh).
 */
class UserCardData implements CardData
{
    public function companyIdFor(mixed $user): ?int
    {
        if (! $user instanceof User || ! $user->company_id) {
            return null;
        }

        return $user->company?->type === 'company' ? (int) $user->company_id : null;
    }

    public function companies(): array
    {
        return Company::where('type', 'company')->orderBy('name')->pluck('name', 'id')
            ->mapWithKeys(fn ($n, $id) => [(int) $id => (string) $n])->all();
    }

    public function company(int $companyId): array
    {
        $c = Company::where('type', 'company')->findOrFail($companyId);
        $alamat = trim(implode(', ', array_filter([trim((string) $c->address), trim((string) $c->city)])));

        return [
            'name' => $c->name,
            'address' => $alamat !== '' ? $alamat : null,
            'phone' => null,
            'email' => $c->email ?: null,
            'website' => null,
            'logo' => self::url($c->image_url),
        ];
    }

    public function employees(int $companyId): array
    {
        return $this->query($companyId)->orderBy('name')->get()->map(fn (User $u) => self::employee($u))->all();
    }

    public function ownsEmployee(int $companyId, int $employeeId): bool
    {
        return $this->query($companyId)->whereKey($employeeId)->exists();
    }

    public static function employee(User $u): array
    {
        return [
            'id' => (int) $u->id,
            'name' => $u->name,
            'code' => null,
            'position' => $u->position ?: null,
            'department' => $u->department ?: null,
            'phone' => $u->phone ?: null,
            'email' => $u->email,
            'photo' => self::url($u->image_url),
        ];
    }

    /** Path relatif folder public -> URL relatif (/image/...). URL penuh dibiarkan. */
    public static function url(?string $path): ?string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return null;
        }

        return preg_match('#^https?://#i', $path) ? $path : '/' . ltrim($path, '/');
    }

    private function query(int $companyId)
    {
        return User::query()->where('company_id', $companyId)->where('is_active', true)
            ->whereIn('role', config('namecard.employee_roles', ['employee', 'hr']));
    }
}
