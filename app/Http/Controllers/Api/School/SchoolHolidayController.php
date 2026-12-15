<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Api\School\Concerns\ResponsSekolah;
use App\Http\Controllers\Controller;
use App\Models\School\SchoolHoliday;
use App\Models\School\SchoolUnit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Hari libur sekolah (tahap S4a). Libur tanpa unit = berlaku untuk semua unit.
 *
 *   GET holidays?year=2026 | POST holidays | PUT holidays/{id} | DELETE holidays/{id}
 */
class SchoolHolidayController extends Controller
{
    use ResponsSekolah;

    public function index(Request $request): JsonResponse
    {
        $q = SchoolHoliday::query()->orderBy('start_date');
        if ($request->filled('year')) {
            $tahun = (int) $request->query('year');
            $q->where('start_date', '<=', "{$tahun}-12-31")->where('end_date', '>=', "{$tahun}-01-01");
        }
        if ($request->filled('unit_id')) {
            $unit = (int) $request->query('unit_id');
            $q->where(fn ($w) => $w->whereNull('school_unit_id')->orWhere('school_unit_id', $unit));
        }

        return $this->ok($q->get());
    }

    public function store(Request $request): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $this->validasi($request, true);
        $libur = new SchoolHoliday();
        $libur->forceFill($data)->save();

        return $this->ok($libur->fresh(), 'Hari libur ditambahkan.', 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $libur = SchoolHoliday::findOrFail($id);
        $data = $this->validasi($request, false);
        $mulai = $data['start_date'] ?? $libur->start_date?->format('Y-m-d');
        $selesai = $data['end_date'] ?? $libur->end_date?->format('Y-m-d');
        if ($mulai && $selesai && $selesai < $mulai) {
            return $this->gagal('Tanggal selesai tidak boleh sebelum tanggal mulai.');
        }
        $libur->forceFill($data)->save();

        return $this->ok($libur->fresh(), 'Hari libur diperbarui.');
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        SchoolHoliday::findOrFail($id)->delete();

        return $this->ok(null, 'Hari libur dihapus.');
    }

    private function validasi(Request $request, bool $baru): array
    {
        $wajib = $baru ? 'required' : 'sometimes';
        $data = $request->validate([
            'school_unit_id' => 'sometimes|nullable|integer',
            'name'           => "{$wajib}|string|max:150",
            'start_date'     => "{$wajib}|date_format:Y-m-d",
            'end_date'       => $baru ? 'required|date_format:Y-m-d|after_or_equal:start_date' : 'sometimes|date_format:Y-m-d',
        ]);
        if (!empty($data['school_unit_id'])) {
            SchoolUnit::findOrFail($data['school_unit_id']);
        }

        return $data;
    }
}
