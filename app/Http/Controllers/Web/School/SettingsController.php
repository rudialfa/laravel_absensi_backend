<?php

namespace App\Http\Controllers\Web\School;

use App\Http\Controllers\Api\School\SchoolAcademicController as ApiAkademik;
use App\Http\Controllers\Api\School\SchoolHolidayController as ApiLibur;
use App\Http\Controllers\Api\School\SchoolUnitController as ApiUnit;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\School\Concerns\PakaiApiSekolah;
use App\Http\Controllers\Web\School\Concerns\TanggalSekolah;
use App\Models\School\AcademicYear;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolHoliday;
use App\Models\School\SchoolHourRule;
use App\Models\School\SchoolShift;
use App\Models\School\SchoolUnit;
use App\Services\School\SchoolHoursService;
use Illuminate\Http\Request;

/**
 * W5: jam sekolah & hari libur - pengaturan jam per unit (siswa & pegawai, hari sekolah, notifikasi wali),
 * aturan jam khusus (per hari / shift / tingkat / kelas / rentang tanggal), shift, hari libur,
 * dan cek "jam yang berlaku" untuk satu tanggal & kelas. Semua perubahan lewat API sekolah.
 */
class SettingsController extends Controller
{
    use PakaiApiSekolah, TanggalSekolah;

    public const HARI = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];

    public const JAM_SISWA = ['gate_open_at' => 'Gerbang dibuka', 'check_in_time' => 'Jam masuk', 'late_after' => 'Terlambat setelah',
        'check_out_earliest' => 'Pulang paling awal', 'check_out_time' => 'Jam pulang', 'auto_absent_at' => 'Alpa otomatis jam'];

    public const JAM_PEGAWAI = ['staff_check_in_time' => 'Jam masuk', 'staff_late_after' => 'Terlambat setelah',
        'staff_check_out_earliest' => 'Pulang paling awal (boleh kosong)', 'staff_check_out_time' => 'Jam pulang', 'staff_auto_absent_at' => 'Alpa otomatis jam'];

    public function index(Request $request)
    {
        $units = SchoolUnit::orderBy('id')->get();
        $unit = $request->filled('unit') ? $units->firstWhere('id', (int) $request->query('unit')) : $units->first();
        abort_if(! $unit, 404);
        $tahunLibur = (int) ($request->query('tahun') ?: substr($this->hariIni(), 0, 4));
        $tahunAjar = AcademicYear::where('is_active', true)->value('id');
        $kelas = $tahunAjar ? SchoolClass::where('academic_year_id', $tahunAjar)->where('school_unit_id', $unit->id)->orderBy('grade_level')->orderBy('name')->get() : collect();

        // Cek jam yang berlaku untuk satu tanggal & kelas
        $cekTgl = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('cek_tanggal')) ? $request->query('cek_tanggal') : $this->hariIni();
        $cekKelas = $request->filled('cek_kelas') ? $kelas->firstWhere('id', (int) $request->query('cek_kelas')) : null;
        $berlaku = app(SchoolHoursService::class)->siswa($unit, $cekKelas, $cekTgl);

        return view('pages.school.settings.index', [
            'units' => $units, 'unit' => $unit, 'kelas' => $kelas,
            'aturan' => SchoolHourRule::where('school_unit_id', $unit->id)->with(['shift:id,name', 'schoolClass:id,name'])->orderBy('id')->get(),
            'shifts' => SchoolShift::where('school_unit_id', $unit->id)->withCount('classes')->orderBy('name')->get(),
            'libur' => SchoolHoliday::with('unit:id,name')->where('start_date', '<=', "{$tahunLibur}-12-31")->where('end_date', '>=', "{$tahunLibur}-01-01")
                ->where(fn ($w) => $w->whereNull('school_unit_id')->orWhere('school_unit_id', $unit->id))->orderBy('start_date')->get(),
            'tahunLibur' => $tahunLibur, 'cekTgl' => $cekTgl, 'cekKelas' => $cekKelas, 'berlaku' => $berlaku,
            'ubah' => $this->bolehUbah($request),
        ]);
    }

    private function kembali(Request $request, int $unitId, string $jangkar = ''): string
    {
        return route('school.web.settings.index', ['unit' => $unitId]) . $jangkar;
    }

    public function updateUnit(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        $isi = [
            'school_days'     => implode(',', array_map('intval', (array) $request->input('hari_sekolah', []))),
            'staff_work_days' => implode(',', array_map('intval', (array) $request->input('hari_kerja', []))),
        ];
        foreach (['is_boarding', 'notify_guardian_check_in', 'notify_guardian_check_out', 'notify_guardian_late', 'notify_guardian_absent'] as $k) {
            $isi[$k] = $request->boolean($k);
        }
        $request->request->remove('hari_sekolah');
        $request->request->remove('hari_kerja');

        return $this->selesai($this->api($request, ApiUnit::class, 'update', ['id' => $id], $isi), $this->kembali($request, $id), 'Pengaturan unit disimpan.');
    }

    public function storeRule(Request $request)
    {
        $this->hanyaAdmin($request);
        $unitId = (int) $request->input('school_unit_id');
        $isSchoolDay = $request->input('is_school_day');
        $request->merge(['is_school_day' => $isSchoolDay === null || $isSchoolDay === '' ? null : (bool) (int) $isSchoolDay]);

        return $this->selesai($this->api($request, ApiUnit::class, 'storeHourRule'), $this->kembali($request, $unitId, '#aturan'), 'Aturan jam ditambahkan.');
    }

    public function toggleRule(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        $r = SchoolHourRule::findOrFail($id);

        return $this->selesai($this->api($request, ApiUnit::class, 'updateHourRule', ['id' => $id], ['is_active' => ! $r->is_active]),
            $this->kembali($request, (int) $r->school_unit_id, '#aturan'), $r->is_active ? 'Aturan dimatikan.' : 'Aturan diaktifkan.');
    }

    public function destroyRule(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        $unitId = (int) SchoolHourRule::findOrFail($id)->school_unit_id;

        return $this->selesai($this->api($request, ApiUnit::class, 'destroyHourRule', ['id' => $id]), $this->kembali($request, $unitId, '#aturan'));
    }

    public function storeShift(Request $request)
    {
        $this->hanyaAdmin($request);

        return $this->selesai($this->api($request, ApiAkademik::class, 'storeShift'), $this->kembali($request, (int) $request->input('school_unit_id'), '#shift'));
    }

    public function destroyShift(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        $unitId = (int) SchoolShift::findOrFail($id)->school_unit_id;

        return $this->selesai($this->api($request, ApiAkademik::class, 'destroyShift', ['id' => $id]), $this->kembali($request, $unitId, '#shift'));
    }

    public function storeHoliday(Request $request)
    {
        $this->hanyaAdmin($request);
        $unitHalaman = (int) $request->input('unit_halaman');
        if (! $request->filled('end_date')) {
            $request->merge(['end_date' => $request->input('start_date')]);
        }
        $request->request->remove('unit_halaman');

        return $this->selesai($this->api($request, ApiLibur::class, 'store'), $this->kembali($request, $unitHalaman, '#libur'));
    }

    public function destroyHoliday(Request $request, int $id)
    {
        $this->hanyaAdmin($request);

        return $this->selesai($this->api($request, ApiLibur::class, 'destroy', ['id' => $id]), url()->previous(route('school.web.settings.index')) . '#libur');
    }
}
