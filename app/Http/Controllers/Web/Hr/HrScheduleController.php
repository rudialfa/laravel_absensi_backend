<?php

namespace App\Http\Controllers\Web\Hr;

use App\Http\Controllers\Api\HrCompany\HrCompanyScheduleController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Hr\Concerns\PakaiApi;
use App\Models\Schedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** W2: jadwal / agenda karyawan (rapat, tugas, kunjungan, training) dari web HR. Notifikasi lewat controller API yang sama dengan aplikasi HP. */
class HrScheduleController extends Controller
{
    use PakaiApi;

    public const PENGINGAT = [15 => '15 menit', 30 => '30 menit', 60 => '1 jam', 1440 => '1 hari'];

    private const RELASI = ['user:id,name,position,department,image_url', 'creator:id,name,position,department,image_url', 'participants.user:id,name,position,department,image_url'];

    private function jadwal(Request $request, int $id): Schedule
    {
        return Schedule::with(self::RELASI)->where('company_id', $request->user()->company_id)->findOrFail($id);
    }

    private function karyawan(Request $request)
    {
        return User::where('company_id', $request->user()->company_id)->where('role', 'employee')->where('is_active', true)
            ->orderBy('name')->get(['id', 'name', 'position', 'department']);
    }

    private function isi(Request $request, bool $baru): array
    {
        $ulang = $request->boolean('is_recurring');
        $isi = [
            'user_id' => (int) $request->input('user_id'),
            'title' => $this->pilihan($request, 'title'),
            'description' => $this->pilihan($request, 'description'),
            'type' => $this->pilihan($request, 'type') ?? 'meeting',
            'start_datetime' => $this->pilihan($request, 'start_datetime'),
            'end_datetime' => $this->pilihan($request, 'end_datetime'),
            'reminder_offsets' => array_values(array_intersect(array_map('intval', (array) $request->input('reminder_offsets', [])), array_keys(self::PENGINGAT))) ?: null,
            'location' => $this->pilihan($request, 'location_name') ? ['name' => $this->pilihan($request, 'location_name')] : null,
            'is_recurring' => $ulang,
            'recurrence_type' => $ulang ? $this->pilihan($request, 'recurrence_type') : null,
            'recurrence_end_date' => $ulang ? $this->pilihan($request, 'recurrence_end_date') : null,
        ];
        if ($baru) {
            $isi['participants'] = array_values(array_unique(array_map('intval', (array) $request->input('participants', [])))) ?: null;
        }

        return $isi;
    }

    public function index(Request $request)
    {
        $cid = $request->user()->company_id;
        $tampil = $request->query('tampil', 'mendatang');
        $q = trim((string) $request->query('q', ''));
        $rows = Schedule::with(self::RELASI)->where('company_id', $cid)
            ->when($tampil === 'mendatang', fn ($w) => $w->where('start_datetime', '>=', Carbon::today())->where('status', 'upcoming'))
            ->when($request->filled('type'), fn ($w) => $w->where('type', $request->query('type')))
            ->when($request->filled('user_id'), fn ($w) => $w->where(fn ($x) => $x->where('user_id', (int) $request->query('user_id'))
                ->orWhereHas('participants', fn ($p) => $p->where('user_id', (int) $request->query('user_id')))))
            ->when($q !== '', fn ($w) => $w->where('title', 'like', "%{$q}%"))
            ->orderBy('start_datetime', $tampil === 'mendatang' ? 'asc' : 'desc')
            ->paginate(20)->withQueryString();
        $rows->getCollection()->transform(fn ($s) => $s->toApiArray());

        return view('pages.hr.schedules.index', [
            'rows' => $rows, 'tampil' => $tampil, 'karyawan' => $this->karyawan($request), 'jenis' => Schedule::TYPE_LABELS,
        ]);
    }

    public function create(Request $request)
    {
        return view('pages.hr.schedules.form', ['s' => null, 'karyawan' => $this->karyawan($request), 'jenis' => Schedule::TYPE_LABELS]);
    }

    public function store(Request $request)
    {
        $hasil = $this->api($request, HrCompanyScheduleController::class, 'store', [], $this->isi($request, true));
        $id = (int) ($hasil['body']['data']['id'] ?? 0);

        return $this->selesai($hasil, $id ? route('hr.schedules.show', $id) : route('hr.schedules.index'), 'Jadwal dibuat, notifikasi dikirim ke karyawan.');
    }

    public function show(Request $request, int $id)
    {
        $s = $this->jadwal($request, $id);
        $sudah = $s->participants->pluck('user_id')->push($s->user_id)->map(fn ($v) => (int) $v)->all();

        return view('pages.hr.schedules.show', [
            's' => $s->toApiArray(),
            'calon' => $this->karyawan($request)->reject(fn ($u) => in_array((int) $u->id, $sudah, true))->values(),
        ]);
    }

    public function edit(Request $request, int $id)
    {
        return view('pages.hr.schedules.form', [
            's' => $this->jadwal($request, $id)->toApiArray(), 'karyawan' => $this->karyawan($request), 'jenis' => Schedule::TYPE_LABELS,
        ]);
    }

    public function update(Request $request, int $id)
    {
        $this->jadwal($request, $id);
        $request->request->remove('participants');

        return $this->selesai($this->api($request, HrCompanyScheduleController::class, 'update', ['id' => $id], $this->isi($request, false)),
            route('hr.schedules.show', $id), 'Jadwal disimpan.');
    }

    /** Tandai selesai / batalkan (pembatalan dikirim sebagai notifikasi). */
    public function status(Request $request, int $id)
    {
        $this->jadwal($request, $id);
        $status = $request->input('status');
        abort_unless(in_array($status, ['done', 'canceled', 'upcoming'], true), 422);
        $request->replace(['status' => $status]);

        return $this->selesai($this->api($request, HrCompanyScheduleController::class, 'update', ['id' => $id]),
            route('hr.schedules.show', $id), Schedule::STATUS_LABELS[$status] ?? 'Tersimpan.');
    }

    public function destroy(Request $request, int $id)
    {
        $this->jadwal($request, $id);

        return $this->selesai($this->api($request, HrCompanyScheduleController::class, 'destroy', ['id' => $id]),
            route('hr.schedules.index'), 'Jadwal dihapus.');
    }

    public function participantStore(Request $request, int $id)
    {
        $this->jadwal($request, $id);

        return $this->selesai($this->api($request, HrCompanyScheduleController::class, 'addParticipants', ['id' => $id], [
            'participants' => array_values(array_unique(array_map('intval', (array) $request->input('participants', [])))),
        ]), route('hr.schedules.show', $id), 'Peserta ditambahkan & diundang.');
    }

    public function participantDestroy(Request $request, int $id, int $userId)
    {
        $this->jadwal($request, $id);

        return $this->selesai($this->api($request, HrCompanyScheduleController::class, 'removeParticipant', ['id' => $id, 'userId' => $userId]),
            route('hr.schedules.show', $id), 'Peserta dihapus dari jadwal.');
    }
}
