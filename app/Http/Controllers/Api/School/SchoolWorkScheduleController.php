<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Api\School\Concerns\ResponsSekolah;
use App\Http\Controllers\Controller;
use App\Models\School\SchoolStaff;
use App\Models\School\StaffSchedule;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Jadwal kerja pegawai per hari (tahap S4a-2). Hari yang tidak diisi memakai jam pegawai bawaan unit.
 *
 *   GET staff/{userId}/work-schedule   jadwal kerja pegawai
 *   PUT staff/{userId}/work-schedule   ganti seluruh jadwal kerja: {"days": [{"day_of_week":1,"check_in_time":"07:00",...}]}
 *                                      kirim "days": [] untuk kembali ke jam bawaan unit
 */
class SchoolWorkScheduleController extends Controller
{
    use ResponsSekolah;

    public function show(int $userId): JsonResponse
    {
        $u = $this->pegawai($userId);

        return $this->ok($this->daftar($u));
    }

    public function update(Request $request, int $userId): JsonResponse
    {
        $this->hanyaAdmin($request);
        $u = $this->pegawai($userId);
        $data = $request->validate([
            'days'                      => 'present|array|max:7',
            'days.*.day_of_week'        => 'required|integer|min:1|max:7|distinct',
            'days.*.check_in_time'      => 'sometimes|nullable|date_format:H:i',
            'days.*.late_after'         => 'sometimes|nullable|date_format:H:i',
            'days.*.check_out_earliest' => 'sometimes|nullable|date_format:H:i',
            'days.*.check_out_time'     => 'sometimes|nullable|date_format:H:i',
        ]);

        DB::transaction(function () use ($u, $data) {
            StaffSchedule::where('user_id', $u->id)->get()->each->delete();
            foreach ($data['days'] as $hari) {
                $j = new StaffSchedule();
                $j->forceFill([
                    'user_id'            => $u->id,
                    'day_of_week'        => (int) $hari['day_of_week'],
                    'check_in_time'      => $this->jam($hari['check_in_time'] ?? null),
                    'late_after'         => $this->jam($hari['late_after'] ?? null),
                    'check_out_earliest' => $this->jam($hari['check_out_earliest'] ?? null),
                    'check_out_time'     => $this->jam($hari['check_out_time'] ?? null),
                ])->save();
            }
        });

        return $this->ok($this->daftar($u), $data['days'] ? 'Jadwal kerja disimpan.' : 'Jadwal kerja dikosongkan; pegawai memakai jam bawaan unit.');
    }

    private function pegawai(int $userId): User
    {
        return User::where('company_id', $this->lembagaId())->whereIn('role', SchoolStaff::ROLES)->findOrFail($userId);
    }

    private function daftar(User $u): array
    {
        return [
            'user_id' => $u->id,
            'name'    => $u->name,
            'days'    => StaffSchedule::where('user_id', $u->id)->orderBy('day_of_week')->get()->map(fn (StaffSchedule $j) => [
                'day_of_week'        => $j->day_of_week,
                'check_in_time'      => $j->check_in_time ? substr((string) $j->check_in_time, 0, 5) : null,
                'late_after'         => $j->late_after ? substr((string) $j->late_after, 0, 5) : null,
                'check_out_earliest' => $j->check_out_earliest ? substr((string) $j->check_out_earliest, 0, 5) : null,
                'check_out_time'     => $j->check_out_time ? substr((string) $j->check_out_time, 0, 5) : null,
            ])->values()->all(),
        ];
    }
}
