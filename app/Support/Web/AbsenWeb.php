<?php

namespace App\Support\Web;

use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** C7: siapa yang boleh absen lewat web (dinyalakan HR; mati secara bawaan). */
class AbsenWeb
{
    public const MODE = ['off' => 'Mati (absen hanya lewat aplikasi HP)', 'all' => 'Semua karyawan', 'selected' => 'Karyawan tertentu saja'];

    public static function mode(?Company $c): string
    {
        if (! $c || ! Schema::hasTable('company_web_absen_settings')) {
            return 'off';
        }
        $m = DB::table('company_web_absen_settings')->where('company_id', $c->id)->value('mode');

        return array_key_exists((string) $m, self::MODE) ? (string) $m : 'off';
    }

    /** @return array<int, int> */
    public static function terpilih(Company $c): array
    {
        return DB::table('company_web_absen_users')->where('company_id', $c->id)->pluck('user_id')->map(fn ($v) => (int) $v)->all();
    }

    public static function boleh(?User $u): bool
    {
        $c = $u?->company;
        if (! $u || ! $c || $c->type !== 'company' || $u->role !== 'employee' || ! $u->is_active) {
            return false;
        }

        return match (self::mode($c)) {
            'all' => true,
            'selected' => DB::table('company_web_absen_users')->where('company_id', $c->id)->where('user_id', $u->id)->exists(),
            default => false,
        };
    }

    /** @param array<int, int> $userIds */
    public static function simpan(Company $c, string $mode, array $userIds, ?int $oleh): void
    {
        $mode = array_key_exists($mode, self::MODE) ? $mode : 'off';
        $sah = User::where('company_id', $c->id)->where('role', 'employee')->whereIn('id', $userIds)->pluck('id')->all();
        DB::transaction(function () use ($c, $mode, $sah, $oleh) {
            $ada = DB::table('company_web_absen_settings')->where('company_id', $c->id)->exists();
            $ada ? DB::table('company_web_absen_settings')->where('company_id', $c->id)->update(['mode' => $mode, 'updated_by' => $oleh, 'updated_at' => now()])
                 : DB::table('company_web_absen_settings')->insert(['company_id' => $c->id, 'mode' => $mode, 'updated_by' => $oleh, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('company_web_absen_users')->where('company_id', $c->id)->whereNotIn('user_id', $sah ?: [0])->delete();
            foreach ($sah as $id) {
                DB::table('company_web_absen_users')->insertOrIgnore(['company_id' => $c->id, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            }
        });
    }
}
