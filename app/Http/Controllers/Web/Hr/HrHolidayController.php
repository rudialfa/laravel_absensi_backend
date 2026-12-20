<?php

namespace App\Http\Controllers\Web\Hr;

use App\Http\Controllers\Api\HrCompany\HrCompanyHolidayController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Hr\Concerns\PakaiApi;
use App\Models\CompanyHoliday;
use Illuminate\Http\Request;

/** W2: hari libur perusahaan (web HR). Notifikasi ke karyawan dikirim oleh controller API yang sama dengan aplikasi HP. */
class HrHolidayController extends Controller
{
    use PakaiApi;

    private function libur(Request $request, int $id): CompanyHoliday
    {
        return CompanyHoliday::where('company_id', $request->user()->company_id)->findOrFail($id);
    }

    private function isi(Request $request): array
    {
        return [
            'name' => $this->pilihan($request, 'name'), 'start_date' => $this->pilihan($request, 'start_date'),
            'end_date' => $this->pilihan($request, 'end_date') ?? $this->pilihan($request, 'start_date'),
            'type' => $this->pilihan($request, 'type') ?? 'company', 'note' => $this->pilihan($request, 'note'),
            'notify' => $request->boolean('notify'),
        ];
    }

    public function index(Request $request)
    {
        $tahun = (int) $request->query('tahun', now()->year);
        if ($tahun < 2020 || $tahun > 2099) {
            $tahun = (int) now()->year;
        }
        $rows = CompanyHoliday::where('company_id', $request->user()->company_id)
            ->where(fn ($q) => $q->whereYear('start_date', $tahun)->orWhereYear('end_date', $tahun))
            ->orderBy('start_date')->get();

        return view('pages.hr.holidays.index', [
            'tahun' => $tahun,
            'rows' => $rows->map(fn ($h) => $h->toApiArray()),
            'jenis' => CompanyHoliday::TYPE_LABELS,
        ]);
    }

    public function store(Request $request)
    {
        return $this->selesai($this->api($request, HrCompanyHolidayController::class, 'store', [], $this->isi($request)),
            route('hr.holidays.index', ['tahun' => substr((string) $request->input('start_date'), 0, 4) ?: null]), 'Hari libur disimpan.');
    }

    public function edit(Request $request, int $id)
    {
        return view('pages.hr.holidays.edit', ['h' => $this->libur($request, $id)->toApiArray(), 'jenis' => CompanyHoliday::TYPE_LABELS]);
    }

    public function update(Request $request, int $id)
    {
        $this->libur($request, $id);

        return $this->selesai($this->api($request, HrCompanyHolidayController::class, 'update', ['id' => $id], $this->isi($request)),
            route('hr.holidays.index', ['tahun' => substr((string) $request->input('start_date'), 0, 4) ?: null]), 'Hari libur disimpan.');
    }

    public function destroy(Request $request, int $id)
    {
        $h = $this->libur($request, $id);

        return $this->selesai($this->api($request, HrCompanyHolidayController::class, 'destroy', ['id' => $id], ['notify' => $request->boolean('notify')]),
            route('hr.holidays.index', ['tahun' => $h->start_date?->format('Y')]), 'Hari libur dihapus.');
    }

    public function notify(Request $request, int $id)
    {
        $this->libur($request, $id);

        return $this->selesai($this->api($request, HrCompanyHolidayController::class, 'notify', ['id' => $id]),
            route('hr.holidays.index'), 'Notifikasi dikirim.');
    }
}
