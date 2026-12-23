<?php

namespace App\Http\Controllers\Web\Pondok;

use App\Http\Controllers\Api\Ustadz\PesantrenHolidayController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Hr\Concerns\PakaiApi;
use App\Models\CompanyHoliday;
use Illuminate\Http\Request;

/** W9b: hari libur pondok (web ustadz) - lewat controller API ustadz yang sama; dipakai juga oleh laporan absensi santri. */
class PondokHolidayController extends Controller
{
    use PakaiApi;

    public const JENIS = ['company' => 'Libur pondok', 'national' => 'Libur nasional'];

    private function libur(Request $request, int $id): CompanyHoliday
    {
        return CompanyHoliday::where('company_id', $request->user()->company_id)->findOrFail($id);
    }

    private function isi(Request $request): array
    {
        return ['name' => $this->pilihan($request, 'name'), 'start_date' => $this->pilihan($request, 'start_date'),
            'end_date' => $this->pilihan($request, 'end_date') ?? $this->pilihan($request, 'start_date'),
            'type' => $this->pilihan($request, 'type') ?? 'company', 'note' => $this->pilihan($request, 'note')];
    }

    private function tahun(Request $request): int
    {
        $t = (int) $request->query('tahun', now()->year);

        return $t >= 2020 && $t <= 2099 ? $t : (int) now()->year;
    }

    public function index(Request $request)
    {
        $tahun = $this->tahun($request);

        return view('pages.pondok.holidays.index', ['tahun' => $tahun,
            'rows' => CompanyHoliday::where('company_id', $request->user()->company_id)
                ->where(fn ($q) => $q->whereYear('start_date', $tahun)->orWhereYear('end_date', $tahun))->orderBy('start_date')->get()]);
    }

    public function store(Request $request)
    {
        return $this->selesai($this->api($request, PesantrenHolidayController::class, 'store', [], $this->isi($request)),
            route('pondok.web.holidays.index', ['tahun' => substr((string) $request->input('start_date'), 0, 4) ?: null]), 'Hari libur disimpan.');
    }

    public function edit(Request $request, int $id)
    {
        return view('pages.pondok.holidays.edit', ['h' => $this->libur($request, $id)]);
    }

    public function update(Request $request, int $id)
    {
        $this->libur($request, $id);

        return $this->selesai($this->api($request, PesantrenHolidayController::class, 'update', ['id' => $id], $this->isi($request)),
            route('pondok.web.holidays.index', ['tahun' => substr((string) $request->input('start_date'), 0, 4) ?: null]), 'Hari libur disimpan.');
    }

    public function destroy(Request $request, int $id)
    {
        $h = $this->libur($request, $id);

        return $this->selesai($this->api($request, PesantrenHolidayController::class, 'destroy', ['id' => $id]),
            route('pondok.web.holidays.index', ['tahun' => $h->start_date?->format('Y')]), 'Hari libur dihapus.');
    }

    public function pdf(Request $request)
    {
        $request->query->replace(['year' => $this->tahun($request)]);

        return PondokAttendanceController::pdfAman(fn () => app()->call([app(PesantrenHolidayController::class), 'export']));
    }
}
