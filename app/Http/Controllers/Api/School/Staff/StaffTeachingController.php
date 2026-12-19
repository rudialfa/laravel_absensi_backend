<?php

namespace App\Http\Controllers\Api\School\Staff;

use App\Http\Controllers\Api\School\Concerns\ResponsSekolah;
use App\Http\Controllers\Controller;
use App\Models\School\ClassSchedule;
use App\Models\School\LessonAttendance;
use App\Models\School\LessonSession;
use App\Services\School\LessonService;
use App\Services\School\StaffAppService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * S4d: mengajar - jadwal guru, buka pertemuan, daftar hadir per jam pelajaran, jurnal.   Prefix: /api/school/v1/my
 * Hak (guru pengampu, guru pengganti, admin, kepsek; batas hari mundur) diperiksa oleh LessonService.
 */
class StaffTeachingController extends Controller
{
    use ResponsSekolah;

    public function __construct(private StaffAppService $akses, private LessonService $pelajaran) {}

    public function schedule(Request $request): JsonResponse
    {
        $request->validate(['date' => 'nullable|date_format:Y-m-d']);
        $u = $request->user();
        $tgl = $this->akses->tanggal($request->query('date'), $u, true);
        $jadwal = $this->pelajaran->jadwalGuru($u, $tgl);
        $sesi = LessonSession::whereIn('class_schedule_id', $jadwal->pluck('id'))->whereDate('date', $tgl)->get()->keyBy('class_schedule_id');

        return $this->ok([
            'date'  => $tgl,
            'items' => $jadwal->map(fn (ClassSchedule $j) => [
                'schedule_id' => $j->id,
                'time'        => substr((string) $j->start_time, 0, 5) . '-' . substr((string) $j->end_time, 0, 5),
                'period'      => $j->period_start ? ($j->period_start . ($j->period_end && $j->period_end != $j->period_start ? '-' . $j->period_end : '')) : null,
                'class'       => ['id' => $j->school_class_id, 'name' => $j->schoolClass?->name],
                'subject'     => $j->subject?->name,
                'room'        => $j->room,
                'session'     => ($s = $sesi->get($j->id)) ? ['id' => $s->id, 'status' => $s->status, 'topic' => $s->topic] : null,
            ])->values(),
        ]);
    }

    public function open(Request $request): JsonResponse
    {
        $data = $request->validate([
            'schedule_id' => 'required|integer',
            'date'        => 'nullable|date_format:Y-m-d',
            'substitute'  => 'nullable|boolean',
        ]);
        $j = ClassSchedule::findOrFail($data['schedule_id']);
        $tgl = $data['date'] ?? $this->akses->hariIni($request->user());
        $sesi = $this->pelajaran->bukaSesi($j, $tgl, $request->user(), (bool) ($data['substitute'] ?? false));

        return $this->ok($this->bentukSesi($sesi), 'Pertemuan dibuka. Periksa daftar hadir lalu isi jurnal.');
    }

    public function markEmpty(Request $request): JsonResponse
    {
        $data = $request->validate([
            'schedule_id' => 'required|integer',
            'date'        => 'nullable|date_format:Y-m-d',
            'reason'      => 'required|string|max:2000',
        ]);
        $j = ClassSchedule::findOrFail($data['schedule_id']);
        $sesi = $this->pelajaran->tandaiKosong($j, $data['date'] ?? $this->akses->hariIni($request->user()), $data['reason'], $request->user());

        return $this->ok($this->bentukSesi($sesi), 'Pertemuan ditandai kosong.');
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d']);
        $u = $request->user();
        $sampai = $request->query('to') ?: $this->akses->hariIni($u);
        $dari = $request->query('from') ?: date('Y-m-d', strtotime($sampai . ' -30 days'));
        if ($dari > $sampai || (strtotime($sampai) - strtotime($dari)) > 92 * 86400) {
            return $this->gagal('Rentang tanggal tidak valid (maksimal 92 hari).');
        }

        $q = LessonSession::with(['schoolClass:id,name', 'subject:id,name', 'teacher:id,name', 'taughtBy:id,name'])
            ->withCount([
                'attendances as hadir' => fn ($w) => $w->whereIn('status', ['hadir', 'terlambat']),
                'attendances as tidak_hadir' => fn ($w) => $w->whereIn('status', ['izin', 'sakit', 'alpa']),
            ])
            ->whereBetween('date', [$dari, $sampai])
            ->where(fn ($w) => $w->where('teacher_user_id', $u->id)->orWhere('taught_by_user_id', $u->id))
            ->orderByDesc('date')->orderBy('start_time');

        return $this->ok($q->limit(300)->get()->map(fn (LessonSession $s) => [
            'id'          => $s->id,
            'date'        => $s->date->toDateString(),
            'time'        => substr((string) $s->start_time, 0, 5) . '-' . substr((string) $s->end_time, 0, 5),
            'class'       => $s->schoolClass?->name,
            'subject'     => $s->subject?->name,
            'status'      => $s->status,
            'taught_by'   => $s->taughtBy?->name,
            'topic'       => $s->topic,
            'present'     => (int) $s->hadir,
            'absent'      => (int) $s->tidak_hadir,
        ])->values());
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $sesi = $this->sesiSaya($request, $id);

        return $this->ok($this->bentukSesi($sesi));
    }

    public function attendance(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'items'              => 'required|array|min:1|max:100',
            'items.*.student_id' => 'required|integer',
            'items.*.status'     => ['required', Rule::in(LessonAttendance::STATUS)],
            'items.*.notes'      => 'nullable|string|max:255',
        ]);
        $sesi = $this->sesiSaya($request, $id);
        $status = [];
        $catatan = [];
        foreach ($data['items'] as $b) {
            $status[(int) $b['student_id']] = $b['status'];
            if (array_key_exists('notes', $b)) {
                $catatan[(int) $b['student_id']] = (string) $b['notes'];
            }
        }
        $this->pelajaran->aturBanyak($sesi, $status, $request->user(), $catatan);

        return $this->ok($this->bentukSesi($sesi->fresh()), 'Daftar hadir disimpan.');
    }

    public function journal(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['topic' => 'required|string|max:255', 'notes' => 'nullable|string|max:2000']);
        $sesi = $this->pelajaran->isiJurnal($this->sesiSaya($request, $id), $data['topic'], $data['notes'] ?? null, $request->user());

        return $this->ok($this->bentukSesi($sesi->fresh()), 'Jurnal disimpan.');
    }

    // =================================================================

    /** Pertemuan milik guru ini (pengampu / pengganti); pimpinan boleh semua. Lainnya 404. */
    private function sesiSaya(Request $request, int $id): LessonSession
    {
        $u = $request->user();

        return LessonSession::when(!$this->akses->pimpinan($u), fn ($q) => $q->where(fn ($w) => $w->where('teacher_user_id', $u->id)->orWhere('taught_by_user_id', $u->id)))
            ->findOrFail($id);
    }

    private function bentukSesi(LessonSession $s): array
    {
        $s->loadMissing(['schoolClass:id,name', 'subject:id,name', 'teacher:id,name', 'taughtBy:id,name']);
        $hadir = LessonAttendance::with('student:id,nis,name')->where('lesson_session_id', $s->id)->get()
            ->sortBy(fn ($a) => $a->student?->name)->values();

        return [
            'id'        => $s->id,
            'date'      => $s->date->toDateString(),
            'time'      => substr((string) $s->start_time, 0, 5) . '-' . substr((string) $s->end_time, 0, 5),
            'class'     => ['id' => $s->school_class_id, 'name' => $s->schoolClass?->name],
            'subject'   => $s->subject?->name,
            'teacher'   => $s->teacher?->name,
            'taught_by' => $s->taughtBy?->name,
            'status'    => $s->status,
            'topic'     => $s->topic,
            'notes'     => $s->notes,
            'summary'   => [
                'hadir'      => $hadir->whereIn('status', ['hadir', 'terlambat'])->count(),
                'izin_sakit' => $hadir->whereIn('status', ['izin', 'sakit'])->count(),
                'alpa'       => $hadir->where('status', 'alpa')->count(),
            ],
            'students'  => $hadir->map(fn (LessonAttendance $a) => [
                'student_id'  => $a->student_id,
                'nis'         => $a->student?->nis,
                'name'        => $a->student?->name,
                'status'      => $a->status,
                'source'      => $a->source,
                'no_gate_tap' => (bool) $a->no_gate_tap,
                'notes'       => $a->notes,
            ])->values(),
        ];
    }
}
