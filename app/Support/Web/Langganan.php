<?php

namespace App\Support\Web;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\User;
use App\Support\School\SchoolGate;

/**
 * C4: status langganan lembaga untuk halaman web (perusahaan, sekolah, pondok / TPQ).
 */
class Langganan
{
    public const JENIS = ['company', 'pesantren', 'school'];

    public const BANK = ['bni' => 'BNI', 'bri' => 'BRI', 'mandiri' => 'Mandiri', 'bca' => 'BCA', 'cimb' => 'CIMB Niaga', 'permata' => 'Permata'];

    public static function aktif(Company $c): bool
    {
        if ($c->type === 'school') {
            return SchoolGate::boleh((int) $c->id);
        }
        $s = CompanySubscription::where('company_id', $c->id)->first();

        return $s ? $s->syncStatus()->isActive() : false;
    }

    public static function penagih(?User $u): bool
    {
        return (bool) ($u && $u->company && method_exists($u, 'isBillingManager') && $u->isBillingManager());
    }

    /** Penanggung jawab lembaga aktif yang langganannya belum ada / sudah berakhir (termasuk masa toleransi). */
    public static function perluBayar(?User $u): bool
    {
        $c = $u?->company;

        return $c && in_array($c->type, self::JENIS, true) && $c->is_active && self::penagih($u) && ! self::aktif($c);
    }
}
