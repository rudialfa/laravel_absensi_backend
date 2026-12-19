<?php

namespace App\Services\School;

use App\Models\School\Guardian;
use App\Models\School\GuardianDevice;
use App\Models\School\Student;
use App\Models\User;
use App\Support\School\SchoolGate;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * S4c: akun wali murid lintas sekolah - daftar anak, akses per anak, sesi login & HP terdaftar.
 */
class GuardianAccountService
{
    public const MAKS_SESI = 5;

    public const MAKS_HP = 10;

    /**
     * Semua anak yang terhubung dengan akun wali ini (bisa dari beberapa sekolah).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function daftarAnak(User $akun): Collection
    {
        $wali = Guardian::withoutGlobalScope('school')->where('user_id', $akun->id)->get(['id', 'company_id']);
        if ($wali->isEmpty()) {
            return collect();
        }

        $pivot = DB::table('guardian_student')->whereIn('guardian_id', $wali->pluck('id'))->get();
        $siswa = Student::withoutGlobalScope('school')->with([
            'currentClass' => fn ($q) => $q->withoutGlobalScope('school'),
            'unit'         => fn ($q) => $q->withoutGlobalScope('school'),
        ])->whereIn('id', $pivot->pluck('student_id'))->orderBy('name')->get();
        $sekolah = DB::table('companies')->whereIn('id', $siswa->pluck('company_id')->unique())->pluck('name', 'id');
        $gerbang = [];

        return $siswa->map(function (Student $s) use ($pivot, $sekolah, &$gerbang) {
            $p = $pivot->firstWhere('student_id', $s->id);
            $g = $gerbang[$s->company_id] ??= SchoolGate::status((int) $s->company_id);

            return [
                'id'                    => $s->id,
                'nis'                   => $s->nis,
                'name'                  => $s->name,
                'gender'                => $s->gender,
                'status'                => $s->status,
                'is_boarding'           => (bool) $s->is_boarding,
                'class'                 => $s->currentClass?->name,
                'unit'                  => $s->unit?->name,
                'school'                => ['id' => (int) $s->company_id, 'name' => $sekolah[$s->company_id] ?? null],
                'relationship'          => $p?->relationship,
                'is_primary'            => (bool) ($p?->is_primary),
                'receive_notifications' => (bool) ($p?->receive_notifications),
                'locked'                => !$g['boleh'],
                'lock_code'             => $g['boleh'] ? null : $g['kode'],
                'lock_message'          => $g['boleh'] ? null : $g['pesan'],
            ];
        })->values();
    }

    /**
     * Anak milik akun wali ini; selain itu dianggap tidak ada (404) supaya data anak orang lain tidak bisa ditebak.
     *
     * @return array{0: Student, 1: Guardian}
     */
    public function anak(User $akun, int $studentId): array
    {
        $baris = DB::table('guardian_student as gs')
            ->join('guardians as g', 'g.id', '=', 'gs.guardian_id')
            ->where('g.user_id', $akun->id)
            ->where('gs.student_id', $studentId)
            ->first(['g.id as guardian_id']);
        if (!$baris) {
            throw (new ModelNotFoundException())->setModel(Student::class, [$studentId]);
        }

        return [
            Student::withoutGlobalScope('school')->findOrFail($studentId),
            Guardian::withoutGlobalScope('school')->findOrFail($baris->guardian_id),
        ];
    }

    /** Buat token login baru; sesi paling lama di atas batas dihapus bersama HP-nya. */
    public function buatToken(User $akun, ?string $namaHp): string
    {
        $token = $akun->createToken('wali:' . mb_substr(trim((string) $namaHp) ?: 'hp', 0, 60))->plainTextToken;

        $lama = $akun->tokens()->orderByDesc('id')->skip(self::MAKS_SESI)->take(100)->pluck('id');
        if ($lama->isNotEmpty()) {
            GuardianDevice::whereIn('personal_access_token_id', $lama)->delete();
            PersonalAccessToken::whereIn('id', $lama)->delete();
        }

        return $token;
    }

    /** Daftarkan / perbarui HP untuk push. Satu HP hanya untuk satu akun wali. */
    public function daftarHp(User $akun, ?int $tokenId, string $fcm, ?string $platform, ?string $nama): GuardianDevice
    {
        return DB::transaction(function () use ($akun, $tokenId, $fcm, $platform, $nama) {
            $hp = GuardianDevice::where('fcm_token', $fcm)->lockForUpdate()->first() ?? new GuardianDevice(['fcm_token' => $fcm]);
            $hp->forceFill([
                'user_id'                  => $akun->id,
                'personal_access_token_id' => $tokenId,
                'platform'                 => $platform,
                'device_name'              => $nama ? mb_substr($nama, 0, 100) : $hp->device_name,
                'last_seen_at'             => now(),
            ])->save();

            $lebih = GuardianDevice::where('user_id', $akun->id)->orderByDesc('last_seen_at')->orderByDesc('id')->skip(self::MAKS_HP)->take(100)->pluck('id');
            if ($lebih->isNotEmpty()) {
                GuardianDevice::whereIn('id', $lebih)->delete();
            }

            return $hp;
        });
    }

    /** Keluar dari HP ini saja: token sesi ini dan HP yang didaftarkan lewat sesi ini dihapus. */
    public function keluar(User $akun, ?int $tokenId, ?string $fcm = null): void
    {
        GuardianDevice::where('user_id', $akun->id)
            ->where(fn ($q) => $q->where('personal_access_token_id', $tokenId ?? 0)->when($fcm, fn ($w) => $w->orWhere('fcm_token', $fcm)))
            ->delete();
        if ($tokenId) {
            PersonalAccessToken::whereKey($tokenId)->delete();
        }
    }

    /** Keluarkan semua sesi lain (setelah ganti password, bila diminta). */
    public function keluarkanSesiLain(User $akun, ?int $tokenId): int
    {
        $lain = $akun->tokens()->where('id', '!=', $tokenId ?? 0)->pluck('id');
        GuardianDevice::where('user_id', $akun->id)->where(fn ($q) => $q->whereIn('personal_access_token_id', $lain)->orWhereNull('personal_access_token_id'))->delete();
        PersonalAccessToken::whereIn('id', $lain)->delete();

        return $lain->count();
    }
}
