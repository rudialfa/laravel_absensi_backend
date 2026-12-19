<?php

namespace App\Http\Controllers\Api\School\Staff;

use App\Http\Controllers\Api\School\Concerns\ResponsSekolah;
use App\Http\Controllers\Controller;
use App\Models\School\ActivityAttendance;
use App\Models\School\ActivitySchedule;
use App\Models\School\BoardingLeave;
use App\Models\School\DormMovement;
use App\Models\School\SchoolActivity;
use App\Models\School\Student;
use App\Services\School\ActivityService;
use App\Services\School\BoardingService;
use App\Services\School\StaffAppService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * S4d: pembina kegiatan & pengasuh asrama.   Prefix: /api/school/v1/my
 *   kegiatan : daftar binaan, daftar hadir per tanggal, isi kehadiran manual
 *   asrama   : izin asrama (lihat / putuskan), santri yang sedang di luar, catat keluar / masuk manual
 */
class StaffSupervisorController extends Controller
{
    use ResponsSekolah;

    public function __construct(private StaffAppService $akses) {}

    // ------------------------------------------------------------- kegiatan

    public function activities(Request $request): JsonResponse
    {
        return $this->ok($this->akses->kegiatanBinaan($request->user())->load('schedules')->map(fn (SchoolActivity $k) => [
            'id'        => $k->id,
            'name'      => $k->name,
            'category'  => $k->category,
            'scope'     => $k->participant_scope,
            'schedules' => $k->schedules->sortBy(fn ($j) => sprintf('%d %s', $j->day_of_week ?? 0, $j->start_time))->map(fn ($j) => [
                'id' => $j->id, 'day_of_week' => $j->day_of_week === null ? null : (int) $j->day_of_week,
                'time' => substr((string) $j->start_time, 0, 5) . '-' . substr((string) $j->end_time, 0, 5),
            ])->values(),
        ])->values());
    }

    public function activityAttendance(Request $request, int $id, ActivityService $kegiatan): JsonResponse
    {
        $request->validate(['date' => 'nullable|date_format:Y-m-d']);
        $u = $request->user();
        $k = $this->kegiatanSaya($u, $id);
        $tgl = $this->akses->tanggal($request->query('date'), $u);
        $peserta = $kegiatan->participants($k, $tgl)->orderBy('name')->get(['id', 'nis', 'name']);
        $hari = Carbon::parse($tgl)->dayOfWeekIso;
        $jadwal = $k->schedules()->where(fn ($w) => $w->where('day_of_week', $hari)->orWhereNull('day_of_week'))->orderBy('start_time')->get();
        $isi = ActivityAttendance::whereIn('activity_schedule_id', $jadwal->pluck('id'))->whereDate('date', $tgl)->get()
            ->groupBy('activity_schedule_id');

        return $this->ok([
            'date'      => $tgl,
            'activity'  => ['id' => $k->id, 'name' => $k->name],
            'schedules' => $jadwal->map(function (ActivitySchedule $j) use ($peserta, $isi) {
                $baris = ($isi->get($j->id) ?? collect())->keyBy('student_id');

                return [
                    'schedule_id' => $j->id,
                    'time'        => substr((string) $j->start_time, 0, 5) . '-' . substr((string) $j->end_time, 0, 5),
                    'students'    => $peserta->map(fn ($s) => [
                        'student_id' => $s->id,
                        'nis'        => $s->nis,
                        'name'       => $s->name,
                        'status'     => $baris->get($s->id)?->status,
                        'source'     => $baris->get($s->id)?->source,
                        'notes'      => $baris->get($s->id)?->notes,
                    ])->values(),
                ];
            })->values(),
        ]);
    }

    public function setActivityAttendance(Request $request, int $id, ActivityService $kegiatan): JsonResponse
    {
        $data = $request->validate([
            'schedule_id'        => 'required|integer',
            'date'               => 'nullable|date_format:Y-m-d',
            'items'              => 'required|array|min:1|max:300',
            'items.*.student_id' => 'required|integer',
            'items.*.status'     => ['required', Rule::in(ActivityAttendance::STATUS)],
            'items.*.notes'      => 'nullable|string|max:255',
        ]);
        $u = $request->user();
        $k = $this->kegiatanSaya($u, $id);
        $tgl = $this->akses->tanggal($data['date'] ?? null, $u);
        $j = $k->schedules()->findOrFail($data['schedule_id']);
        if ($j->day_of_week !== null && (int) $j->day_of_week !== Carbon::parse($tgl)->dayOfWeekIso) {
            throw new DomainException("Jadwal kegiatan ini bukan untuk hari tanggal {$tgl}.");
        }
        $boleh = $kegiatan->participants($k, $tgl)->pluck('id')->map(fn ($v) => (int) $v)->all();
        $siswa = Student::whereIn('id', array_column($data['items'], 'student_id'))->get()->keyBy('id');

        DB::transaction(function () use ($data, $boleh, $siswa, $kegiatan, $j, $tgl, $u) {
            foreach ($data['items'] as $b) {
                $sid = (int) $b['student_id'];
                if (!in_array($sid, $boleh, true) || !$siswa->has($sid)) {
                    throw new DomainException("Siswa #{$sid} bukan peserta kegiatan ini pada {$tgl}.");
                }
                $kegiatan->setStatus($j, $siswa->get($sid), $tgl, $b['status'], $b['notes'] ?? null, $u);
            }
        });

        return $this->ok(['saved' => count($data['items'])], 'Kehadiran kegiatan disimpan.');
    }

    // ------------------------------------------------------------- asrama

    public function boardingLeaves(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(array_merge(BoardingLeave::STATUS, ['semua', 'berjalan']))]]);
        $u = $request->user();
        $status = $request->query('status', 'menunggu');
        $q = BoardingLeave::with(['student:id,nis,name', 'dormitory:id,name', 'submitter:id,name', 'decider:id,name'])
            ->when($status === 'berjalan', fn ($w) => $w->whereIn('status', BoardingLeave::STATUS_BERJALAN))
            ->when(!in_array($status, ['semua', 'berjalan'], true), fn ($w) => $w->where('status', $status))
            ->orderByDesc('depart_at')->orderByDesc('id');
        if (!$this->semuaAsrama($u)) {
            $q->whereIn('dormitory_id', $this->akses->asramaAsuhan($u)->pluck('id'));
        }

        return $this->ok($q->limit(100)->get()->map(fn ($i) => $this->bentukIzinAsrama($i))->values());
    }

    public function decideBoardingLeave(Request $request, int $id, BoardingService $asrama): JsonResponse
    {
        $data = $request->validate(['approve' => 'required|boolean', 'note' => 'nullable|string|max:255']);
        $i = $asrama->decide($request->user(), BoardingLeave::findOrFail($id), (bool) $data['approve'], $data['note'] ?? null);

        return $this->ok($this->bentukIzinAsrama($i->fresh(['student', 'dormitory', 'submitter', 'decider'])), $data['approve'] ? 'Izin asrama disetujui.' : 'Izin asrama ditolak.');
    }

    public function outside(Request $request, BoardingService $asrama): JsonResponse
    {
        $u = $request->user();
        $hasil = collect();
        if ($this->semuaAsrama($u)) {
            $hasil = $asrama->outsideNow($this->lembagaId());
        } else {
            foreach ($this->akses->asramaAsuhan($u) as $d) {
                $hasil = $hasil->merge($asrama->outsideNow($this->lembagaId(), $d->id));
            }
        }

        return $this->ok($hasil->map(fn (DormMovement $m) => [
            'student_id'    => $m->student_id,
            'name'          => $m->student?->name,
            'nis'           => $m->student?->nis,
            'out_at'        => $m->moved_at?->format('Y-m-d H:i'),
            'leave_id'      => $m->boarding_leave_id,
            'return_due_at' => $m->leave?->return_due_at?->format('Y-m-d H:i'),
            'overdue'       => $m->leave?->return_due_at ? $m->leave->return_due_at->lt(now()) : null,
            'flag'          => $m->flag,
        ])->values());
    }

    public function movement(Request $request, BoardingService $asrama): JsonResponse
    {
        $data = $request->validate([
            'student_id' => 'required|integer',
            'direction'  => ['required', Rule::in(DormMovement::DIRECTIONS)],
            'time'       => 'nullable|date_format:Y-m-d H:i',
            'notes'      => 'nullable|string|max:255',
        ]);
        $u = $request->user();
        $s = Student::findOrFail($data['student_id']);
        $dorm = $this->akses->asramaSiswa($s);
        if (!$this->semuaAsrama($u) && ($dorm === null || !$this->akses->asramaAsuhan($u)->contains('id', $dorm))) {
            throw new DomainException("{$s->name} bukan santri asrama yang Anda asuh.");
        }
        $r = $asrama->recordManual($u, $s, $data['direction'], $data['time'] ?? null, $data['notes'] ?? null);

        return $this->ok([
            'code'        => $r['code'],
            'movement_id' => $r['movement']?->id,
            'leave_id'    => $r['leave']?->id,
        ], $r['message'], 201);
    }

    // =================================================================

    private function kegiatanSaya($u, int $id): SchoolActivity
    {
        $k = SchoolActivity::findOrFail($id);
        if (!$this->akses->pimpinan($u) && (int) $k->supervisor_user_id !== (int) $u->id) {
            throw new DomainException("Anda bukan pembina kegiatan {$k->name}.");
        }

        return $k;
    }

    private function semuaAsrama($u): bool
    {
        return $this->akses->pimpinan($u) || $u->role === 'musyrif';
    }

    private function bentukIzinAsrama(BoardingLeave $i): array
    {
        return [
            'id'            => $i->id,
            'student'       => $i->student ? ['id' => $i->student->id, 'nis' => $i->student->nis, 'name' => $i->student->name] : null,
            'dormitory'     => $i->dormitory?->name,
            'type'          => $i->type,
            'depart_at'     => $i->depart_at?->format('Y-m-d H:i'),
            'return_due_at' => $i->return_due_at?->format('Y-m-d H:i'),
            'pickup_name'   => $i->pickup_name,
            'reason'        => $i->reason,
            'status'        => $i->status,
            'submitted_as'  => $i->submitted_as,
            'submitted_by'  => $i->submitter?->name,
            'decided_by'    => $i->decider?->name,
            'decision_note' => $i->decision_note,
            'out_at'        => $i->out_at?->format('Y-m-d H:i'),
            'in_at'         => $i->in_at?->format('Y-m-d H:i'),
            'late_minutes'  => (int) $i->late_minutes,
        ];
    }
}
