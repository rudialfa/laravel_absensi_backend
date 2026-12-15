<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Api\School\Concerns\ResponsSekolah;
use App\Http\Controllers\Controller;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolHourRule;
use App\Models\School\SchoolShift;
use App\Models\School\SchoolUnit;
use App\Services\School\PointService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Pengaturan unit sekolah & aturan jam khusus (tahap S4a).
 *
 *   GET  units                     daftar unit + pengaturannya
 *   GET  units/{id}                detail unit
 *   PUT  units/{id}                ubah pengaturan (jam masuk/pulang, terlambat, alpa otomatis, hari sekolah, notifikasi wali, periode poin)
 *   GET  units/{id}/hour-rules     aturan jam khusus unit (per hari / shift / tingkat / kelas / rentang tanggal)
 *   POST hour-rules                tambah aturan jam
 *   PUT  hour-rules/{id}           ubah aturan jam
 *   DELETE hour-rules/{id}         hapus aturan jam
 */
class SchoolUnitController extends Controller
{
    use ResponsSekolah;

    private const JAM_SISWA = ['gate_open_at', 'check_in_time', 'late_after', 'check_out_earliest', 'check_out_time', 'auto_absent_at'];
    private const JAM_PEGAWAI = ['staff_check_in_time', 'staff_late_after', 'staff_check_out_time', 'staff_check_out_earliest', 'staff_auto_absent_at'];
    private const JAM_BOLEH_KOSONG = ['staff_check_out_earliest'];

    public function index(): JsonResponse
    {
        return $this->ok(SchoolUnit::orderBy('id')->get());
    }

    public function show(int $id): JsonResponse
    {
        return $this->ok(SchoolUnit::findOrFail($id));
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $unit = SchoolUnit::findOrFail($id);

        $jenjang = array_is_list(SchoolUnit::JENJANG) ? SchoolUnit::JENJANG : array_keys(SchoolUnit::JENJANG);
        $aturan = [
            'name'                      => 'sometimes|string|max:150',
            'jenjang'                   => ['sometimes', Rule::in($jenjang)],
            'npsn'                      => 'sometimes|nullable|string|max:20',
            'address'                   => 'sometimes|nullable|string|max:255',
            'phone'                     => 'sometimes|nullable|string|max:30',
            'timezone'                  => 'sometimes|timezone',
            'school_days'               => 'sometimes|string|max:20',
            'staff_work_days'           => 'sometimes|nullable|string|max:20',
            'tap_cooldown_seconds'      => 'sometimes|integer|min:0|max:3600',
            'is_boarding'               => 'sometimes|boolean',
            'is_active'                 => 'sometimes|boolean',
            'point_period'              => ['sometimes', Rule::in(PointService::PERIODE)],
            'notify_guardian_check_in'  => 'sometimes|boolean',
            'notify_guardian_check_out' => 'sometimes|boolean',
            'notify_guardian_late'      => 'sometimes|boolean',
            'notify_guardian_absent'    => 'sometimes|boolean',
        ];
        foreach (array_merge(self::JAM_SISWA, self::JAM_PEGAWAI) as $j) {
            $aturan[$j] = 'sometimes|nullable|date_format:H:i';
        }
        $data = $request->validate($aturan);

        foreach (array_merge(self::JAM_SISWA, self::JAM_PEGAWAI) as $j) {
            if (array_key_exists($j, $data)) {
                $data[$j] = $this->jam($data[$j]);
                if ($data[$j] === null && !in_array($j, self::JAM_BOLEH_KOSONG, true)) {
                    return $this->gagal("Jam {$j} wajib diisi.");
                }
            }
        }
        foreach (['school_days', 'staff_work_days'] as $k) {
            if (!empty($data[$k])) {
                $data[$k] = implode(',', SchoolUnit::parseSchoolDays($data[$k]));
            }
        }

        $calon = array_merge($unit->only(array_merge(self::JAM_SISWA, self::JAM_PEGAWAI)), $data);
        if ($salah = $this->cekUrutanJam($calon)) {
            return $this->gagal($salah);
        }

        $unit->forceFill($data)->save();

        return $this->ok($unit->fresh(), 'Pengaturan unit disimpan.');
    }

    // ============================================================
    // ATURAN JAM KHUSUS
    // ============================================================

    public function hourRules(int $id): JsonResponse
    {
        $unit = SchoolUnit::findOrFail($id);

        return $this->ok(SchoolHourRule::where('school_unit_id', $unit->id)->orderBy('id')->get());
    }

    public function storeHourRule(Request $request): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $this->validasiAturanJam($request, true);
        $aturan = new SchoolHourRule();
        $aturan->forceFill($data + ['is_active' => true])->save();

        return $this->ok($aturan->fresh(), 'Aturan jam ditambahkan.', 201);
    }

    public function updateHourRule(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $aturan = SchoolHourRule::findOrFail($id);
        $data = $this->validasiAturanJam($request, false);
        $aturan->forceFill($data)->save();

        return $this->ok($aturan->fresh(), 'Aturan jam diperbarui.');
    }

    public function destroyHourRule(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        SchoolHourRule::findOrFail($id)->delete();

        return $this->ok(null, 'Aturan jam dihapus.');
    }

    // ============================================================
    // PEMBANTU
    // ============================================================

    private function validasiAturanJam(Request $request, bool $baru): array
    {
        $wajib = $baru ? 'required' : 'sometimes';
        $aturan = [
            'school_unit_id'  => "{$wajib}|integer",
            'name'            => "{$wajib}|string|max:100",
            'applies_to'      => [$wajib, Rule::in(SchoolHourRule::APPLIES)],
            'target'          => [$wajib, Rule::in(SchoolHourRule::TARGETS)],
            'school_shift_id' => 'sometimes|nullable|integer',
            'grade_level'     => 'sometimes|nullable|integer|min:1|max:13',
            'school_class_id' => 'sometimes|nullable|integer',
            'day_of_week'     => 'sometimes|nullable|integer|min:1|max:7',
            'start_date'      => 'sometimes|nullable|date_format:Y-m-d',
            'end_date'        => 'sometimes|nullable|date_format:Y-m-d|after_or_equal:start_date',
            'is_school_day'   => 'sometimes|nullable|boolean',
            'is_active'       => 'sometimes|boolean',
        ];
        foreach (SchoolHourRule::JAM as $j) {
            $aturan[$j] = 'sometimes|nullable|date_format:H:i';
        }
        $data = $request->validate($aturan);

        foreach (SchoolHourRule::JAM as $j) {
            if (array_key_exists($j, $data)) {
                $data[$j] = $this->jam($data[$j]);
            }
        }

        // Rujukan harus milik sekolah ini (findOrFail memakai filter sekolah otomatis -> 404 bila bukan)
        if (!empty($data['school_unit_id'])) {
            SchoolUnit::findOrFail($data['school_unit_id']);
        }
        if (!empty($data['school_shift_id'])) {
            SchoolShift::findOrFail($data['school_shift_id']);
        }
        if (!empty($data['school_class_id'])) {
            SchoolClass::findOrFail($data['school_class_id']);
        }

        return $data;
    }

    private function cekUrutanJam(array $j): ?string
    {
        $urut = [
            ['gate_open_at', 'check_in_time', 'Jam buka gerbang harus sebelum atau sama dengan jam masuk.'],
            ['check_in_time', 'late_after', 'Batas terlambat tidak boleh sebelum jam masuk.'],
            ['late_after', 'auto_absent_at', 'Jam alpa otomatis harus setelah batas terlambat.', true],
            ['check_out_earliest', 'check_out_time', 'Jam pulang paling awal tidak boleh setelah jam pulang.'],
            ['staff_check_in_time', 'staff_late_after', 'Batas terlambat pegawai tidak boleh sebelum jam masuk pegawai.'],
            ['staff_late_after', 'staff_auto_absent_at', 'Jam alpa otomatis pegawai harus setelah batas terlambat pegawai.', true],
            ['staff_check_out_earliest', 'staff_check_out_time', 'Jam pulang paling awal pegawai tidak boleh setelah jam pulang pegawai.'],
        ];
        foreach ($urut as $u) {
            [$a, $b, $pesan] = $u;
            $ketat = $u[3] ?? false;
            $va = isset($j[$a]) ? substr((string) $j[$a], 0, 8) : null;
            $vb = isset($j[$b]) ? substr((string) $j[$b], 0, 8) : null;
            if ($va === null || $vb === null) {
                continue;
            }
            if ($ketat ? $va >= $vb : $va > $vb) {
                return $pesan;
            }
        }

        return null;
    }
}
