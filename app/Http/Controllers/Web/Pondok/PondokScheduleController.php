<?php

namespace App\Http\Controllers\Web\Pondok;

use App\Http\Controllers\Api\Ustadz\PesantrenSchedulesController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Hr\Concerns\PakaiApi;
use App\Models\Schedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** W9b: jadwal kegiatan pondok (web ustadz) - lewat controller API ustadz yang sama dengan aplikasi HP. Peserta: santri / ustadz pondok ini. */
class PondokScheduleController extends Controller
{
    use PakaiApi;

    public const PENGINGAT = [15 => '15 menit', 30 => '30 menit', 60 => '1 jam', 1440 => '1 hari'];

    private function jadwal(Request $request, int $id): Schedule
    {
        return Schedule::with(['user:id,name,role', 'creator:id,name', 'participants.user:id,name,role,department'])
            ->where('company_id', $request->user()->company_id)->findOrFail($id);
    }

    private function orang(Request $request)
    {
        return User::where('company_id', $request->user()->company_id)->whereIn('role', ['santri', 'ustadz'])->where('is_active', true)
            ->orderByRaw("role = 'ustadz' desc")->orderBy('name')->get(['id', 'name', 'role', 'department']);
    }

    /** id yang bukan milik pondok ini -> pesan kesalahan */
    private function cekOrang(Request $request, array $ids): ?string
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        $ada = User::where('company_id', $request->user()->company_id)->whereIn('role', ['santri', 'ustadz'])->whereIn('id', $ids)->count();

        return $ada === count($ids) ? null : 'Peserta / pemilik jadwal harus santri atau ustadz pondok ini.';
    }

    private function isi(Request $request, bool $baru): array
    {
        $isi = [
            'user_id' => (int) ($request->input('user_id') ?: $request->user()->id),
            'title' => $this->pilihan($request, 'title'), 'description' => $this->pilihan($request, 'description'),
            'type' => $this->pilihan($request, 'type') ?? 'meeting',
            'start_datetime' => $this->pilihan($request, 'start_datetime'), 'end_datetime' => $this->pilihan($request, 'end_datetime'),
            'reminder_offsets' => array_values(array_intersect(array_map('intval', (array) $request->input('reminder_offsets', [])), array_keys(self::PENGINGAT))) ?: null,
            'location' => $this->pilihan($request, 'location_name') ? ['name' => $this->pilihan($request, 'location_name')] : null,
            'is_recurring' => false,
        ];
        if ($baru) {
            $isi['participants'] = array_values(array_unique(array_map('intval', (array) $request->input('participants', [])))) ?: null;
        }

        return $isi;
    }

    public function index(Request $request)
    {
        $tampil = $request->query('tampil') === 'semua' ? 'semua' : 'mendatang';
        $rows = Schedule::with(['user:id,name', 'participants'])->where('company_id', $request->user()->company_id)
            ->when($tampil === 'mendatang', fn ($w) => $w->where('start_datetime', '>=', Carbon::today())->where('status', 'upcoming'))
            ->when(array_key_exists((string) $request->query('jenis'), Schedule::TYPE_LABELS), fn ($w) => $w->where('type', $request->query('jenis')))
            ->orderBy('start_datetime', $tampil === 'mendatang' ? 'asc' : 'desc')->paginate(20)->withQueryString();

        return view('pages.pondok.schedules.index', ['rows' => $rows, 'tampil' => $tampil]);
    }

    public function create(Request $request)
    {
        return view('pages.pondok.schedules.form', ['s' => null, 'orang' => $this->orang($request)]);
    }

    public function store(Request $request)
    {
        $isi = $this->isi($request, true);
        if ($galat = $this->cekOrang($request, array_merge([$isi['user_id']], $isi['participants'] ?? []))) {
            return back()->withInput()->with('error', $galat);
        }
        $hasil = $this->api($request, PesantrenSchedulesController::class, 'store', [], $isi);
        $id = (int) ($hasil['body']['data']['id'] ?? 0);

        return $this->selesai($hasil, $id ? route('pondok.web.schedules.show', $id) : route('pondok.web.schedules.index'), 'Jadwal dibuat.');
    }

    public function show(Request $request, int $id)
    {
        $s = $this->jadwal($request, $id);
        $sudah = $s->participants->pluck('user_id')->push($s->user_id)->map(fn ($v) => (int) $v)->all();

        return view('pages.pondok.schedules.show', ['s' => $s,
            'calon' => $this->orang($request)->reject(fn ($u) => in_array((int) $u->id, $sudah, true))->values()]);
    }

    public function edit(Request $request, int $id)
    {
        return view('pages.pondok.schedules.form', ['s' => $this->jadwal($request, $id), 'orang' => $this->orang($request)]);
    }

    public function update(Request $request, int $id)
    {
        $this->jadwal($request, $id);
        $request->request->remove('participants');
        $isi = $this->isi($request, false);
        if ($galat = $this->cekOrang($request, [$isi['user_id']])) {
            return back()->withInput()->with('error', $galat);
        }

        return $this->selesai($this->api($request, PesantrenSchedulesController::class, 'update', ['id' => $id], $isi),
            route('pondok.web.schedules.show', $id), 'Jadwal disimpan.');
    }

    public function status(Request $request, int $id)
    {
        $this->jadwal($request, $id);
        $request->replace(['status' => (string) $request->input('status')]);

        return $this->selesai($this->api($request, PesantrenSchedulesController::class, 'updateStatus', ['id' => $id]),
            route('pondok.web.schedules.show', $id), 'Status jadwal disimpan.');
    }

    public function destroy(Request $request, int $id)
    {
        $this->jadwal($request, $id);

        return $this->selesai($this->api($request, PesantrenSchedulesController::class, 'destroy', ['id' => $id]),
            route('pondok.web.schedules.index'), 'Jadwal dihapus.');
    }

    public function participantStore(Request $request, int $id)
    {
        $this->jadwal($request, $id);
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $request->input('participants', [])))));
        if (! $ids || ($galat = $this->cekOrang($request, $ids))) {
            return back()->with('error', $galat ?? 'Pilih peserta.');
        }
        $request->replace(['participants' => $ids]);

        return $this->selesai($this->api($request, PesantrenSchedulesController::class, 'addParticipants', ['id' => $id]),
            route('pondok.web.schedules.show', $id), 'Peserta ditambahkan.');
    }

    public function participantDestroy(Request $request, int $id, int $userId)
    {
        $this->jadwal($request, $id);

        return $this->selesai($this->api($request, PesantrenSchedulesController::class, 'removeParticipant', ['id' => $id, 'santriId' => $userId]),
            route('pondok.web.schedules.show', $id), 'Peserta dihapus dari jadwal.');
    }

    public function pdf(Request $request)
    {
        $request->query->replace(array_filter(['start_date' => Carbon::today()->subDays(30)->toDateString()]));

        return PondokAttendanceController::pdfAman(fn () => app()->call([app(PesantrenSchedulesController::class), 'export']));
    }
}
