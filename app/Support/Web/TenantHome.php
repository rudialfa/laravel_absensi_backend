<?php

namespace App\Support\Web;

use App\Models\User;
use Illuminate\Support\Facades\Route;

/** W1: halaman awal web untuk setiap peran (dipakai setelah login). */
class TenantHome
{
    public const SCHOOL_ROLES = ['admin', 'kepsek', 'guru', 'staf', 'musyrif'];

    public static function rumah(User $u): string
    {
        if ($u->role === 'superadmin' || (! $u->company_id && $u->role === 'staff')) {
            return route('superadmin.dashboard');
        }
        // C11: akun wali murid global (tanpa lembaga) memakai web wali
        if ($u->role === 'wali' && ! $u->company_id && Route::has('wali.web.home')) {
            return route('wali.web.home');
        }
        $type = $u->company?->type;
        $tujuan = match (true) {
            $type === 'company' && $u->role === 'hr' => 'company.dashboard',
            $type === 'school' && in_array($u->role, self::SCHOOL_ROLES, true) => 'school.web.dashboard',
            $type === 'pesantren' && $u->role === 'ustadz' => 'pondok.web.dashboard',
            default => 'tenant.app-only',
        };

        return Route::has($tujuan) ? route($tujuan) : route('tenant.app-only');
    }
}
