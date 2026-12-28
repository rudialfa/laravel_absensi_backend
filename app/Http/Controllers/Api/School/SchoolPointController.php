<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Api\School\Concerns\ResponsSekolah;
use App\Http\Controllers\Controller;
use App\Models\School\PointThreshold;
use App\Models\School\PointThresholdHit;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolUnit;
use App\Models\School\Student;
use App\Models\School\StudentPoint;
use App\Models\School\ViolationType;
use App\Services\School\PointService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Poin pelanggaran & prestasi (tahap S4a-3).
 *
 *   GET  violation-types                 jenis pelanggaran / prestasi
 *   POST violation-types                 tambah jenis (auto_source + effective_from = poin otomatis dari absensi mulai tanggal)
 *   PUT  violation-types/{id}            ubah jenis
 *   GET  point-thresholds                ambang tindakan (mis. 50 poin = panggilan orang tua)
 *   POST point-thresholds                tambah ambang
 *   PUT  point-thresholds/{id}           ubah ambang
 *   DELETE point-thresholds/{id}         hapus ambang (hanya bila belum pernah tercapai)
 *   GET  students/{id}/points            total + riwayat poin siswa (periode dari ?date)
 *   POST students/{id}/points            catat poin manual
 *   POST points/{id}/void                batalkan poin (alasan wajib)
 *   GET  classes/{id}/points             rekap poin satu kelas
 *   GET  point-alerts                    ambang yang tercapai (bawaan: belum ditangani; ?all=1 semua)
 *   POST point-alerts/{id}/handle        tandai ambang sudah ditindaklanjuti
 *   POST points/sync                     samakan poin otomatis dengan absensi (rentang maks. 92 hari)
 */
class SchoolPointController extends Controller
{
    use ResponsSekolah;

    public function __construct(private PointService $poin)
    {
    }

    // ---------------- Jenis pelanggaran ----------------

    public function types(Request $request): JsonResponse
    {
        $q = ViolationType::query()->orderBy('category')->orderBy('name');
        if ($request->filled('category')) {
            $q->where('category', $request->query('category'));
        }
        if ($request->has('active')) {
            $q->where('is_active', $request->boolean('active'));
        }

        return $this->ok($q->get()->map(fn (ViolationType $t) => $this->bentukJenis($t))->values());
    }

    public function storeType(Request $request): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $this->validasiJenis($request, true);
        $t = new ViolationType();
        $t->forceFill($data + ['is_active' => true])->save();

        return $this->ok($this->bentukJenis($t->fresh()), "Jenis \"{$t->name}\" ditambahkan.", 201);
    }

    public function updateType(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $t = ViolationType::findOrFail($id);
        $data = $this->validasiJenis($request, false);
        if (isset($data['points']) && (int) $data['points'] !== (int) $t->points && StudentPoint::where('violation_type_id', $t->id)->exists()) {
            // Poin lama tetap memakai nilai saat dicatat; perubahan hanya berlaku untuk catatan baru.
            $pesan = 'Jenis diperbarui. Nilai poin baru hanya berlaku untuk catatan berikutnya.';
        }
        $t->forceFill($data)->save();

        return $this->ok($this->bentukJenis($t->fresh()), $pesan ?? 'Jenis diperbarui.');
    }

    // ---------------- Ambang ----------------

    public function thresholds(): JsonResponse
    {
        return $this->ok(PointThreshold::orderBy('points')->get());
    }

    public function storeThreshold(Request $request): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $this->validasiAmbang($request, true);
        $a = new PointThreshold();
        $a->forceFill($data)->save();

        return $this->ok($a->fresh(), "Ambang {$a->points} poin ditambahkan.", 201);
    }

    public function updateThreshold(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $a = PointThreshold::findOrFail($id);
        $a->forceFill($this->validasiAmbang($request, false))->save();

        return $this->ok($a->fresh(), 'Ambang diperbarui.');
    }

    public function destroyThreshold(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $a = PointThreshold::findOrFail($id);
        if (PointThresholdHit::where('threshold_id', $a->id)->exists()) {
            return $this->gagal('Ambang ini sudah pernah tercapai oleh siswa; ubah saja nilainya, jangan dihapus.');
        }
        $a->delete();

        return $this->ok(null, 'Ambang dihapus.');
    }

    // ---------------- Poin siswa ----------------

    public function studentPoints(Request $request, int $id): JsonResponse
    {
        $siswa = Student::withTrashed()->findOrFail($id);
        $tgl = $this->tanggal($request->query('date'));

        return $this->ok([
            'student_id' => $siswa->id,
            'name'       => $siswa->name,
            'ringkasan'  => $this->poin->total($siswa, $tgl),
            'riwayat'    => $this->riwayatDenganId($siswa, $tgl),
        ]);
    }

    public function record(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $request->validate([
            'violation_type_id' => 'required|integer',
            'date'              => 'sometimes|nullable|date_format:Y-m-d',
            'notes'             => 'sometimes|nullable|string|max:255',
        ]);
        $siswa = Student::findOrFail($id);
        $jenis = ViolationType::findOrFail($data['violation_type_id']);
        $tgl = $data['date'] ?? $this->tanggal(null);

        $p = $this->poin->catatManual($siswa, $jenis, $tgl, $request->user(), $data['notes'] ?? null);

        return $this->ok([
            'point'     => ['id' => $p->id, 'date' => $p->date->toDateString(), 'type' => $jenis->name, 'points' => $p->nilai],
            'ringkasan' => $this->poin->total($siswa, $tgl),
        ], "Poin \"{$jenis->name}\" dicatat untuk {$siswa->name}.", 201);
    }

    public function void(Request $request, int $pointId): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $request->validate(['reason' => 'required|string|max:255']);
        $p = StudentPoint::findOrFail($pointId);
        $p = $this->poin->batalkan($p, $request->user(), $data['reason']);
        $siswa = Student::withTrashed()->find($p->student_id);

        return $this->ok([
            'point'     => ['id' => $p->id, 'voided_at' => $p->voided_at, 'void_reason' => $p->void_reason],
            'ringkasan' => $siswa ? $this->poin->total($siswa, $p->date->toDateString()) : null,
        ], 'Poin dibatalkan.');
    }

    public function classPoints(Request $request, int $id): JsonResponse
    {
        $kelas = SchoolClass::findOrFail($id);
        $baris = $this->poin->rekapKelas($kelas, $this->tanggal($request->query('date')));

        return $this->ok(array_map(fn ($r) => ['student_id' => $r['_student_id']] + array_diff_key($r, ['_student_id' => 1]), $baris));
    }

    public function alerts(Request $request): JsonResponse
    {
        $baris = $this->poin->daftarAmbang($this->lembagaId(), $request->boolean('all'));

        return $this->ok(array_map(fn ($r) => ['id' => $r['_hit_id']] + array_diff_key($r, ['_hit_id' => 1]), $baris));
    }

    public function handleAlert(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $request->validate(['notes' => 'required|string|max:2000']);
        $hit = PointThresholdHit::findOrFail($id);
        $hit = $this->poin->tandaiDitangani($hit, $request->user(), $data['notes']);

        return $this->ok(['id' => $hit->id, 'handled_at' => $hit->handled_at, 'handled_notes' => $hit->handled_notes], 'Ambang ditandai sudah ditindaklanjuti.');
    }

    public function sync(Request $request): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $request->validate([
            'from' => 'required|date_format:Y-m-d',
            'to'   => 'required|date_format:Y-m-d|after_or_equal:from',
        ]);
        if ((int) Carbon::parse($data['from'])->diffInDays(Carbon::parse($data['to']), true) > 91) {
            return $this->gagal('Rentang sinkron paling panjang 92 hari.');
        }
        $hasil = $this->poin->sinkron($this->lembagaId(), $data['from'], $data['to']);

        return $this->ok($hasil, "Sinkron poin otomatis selesai: {$hasil['dibuat']} dibuat, {$hasil['dibatalkan']} dibatalkan, {$hasil['dipulihkan']} dipulihkan.");
    }

    // ============================================================
    // PEMBANTU
    // ============================================================

    private function tanggal(?string $v): string
    {
        if ($v !== null && $v !== '') {
            $t = Carbon::createFromFormat('!Y-m-d', $v);
            if (!$t || $t->format('Y-m-d') !== $v) {
                throw new \InvalidArgumentException('Format tanggal harus Y-m-d.');
            }

            return $v;
        }
        $tz = SchoolUnit::orderBy('id')->value('timezone') ?: config('app.timezone');

        return now($tz)->toDateString();
    }

    private function riwayatDenganId(Student $siswa, string $tgl): array
    {
        [, $kunci, $kolom, $periodeId] = $this->poin->periode($siswa, $tgl);
        if ($kunci === null) {
            return [];
        }

        return StudentPoint::with(['type:id,name', 'recorder:id,name'])
            ->where('student_id', $siswa->id)->where($kolom, $periodeId)->orderBy('date')->orderBy('id')->get()
            ->map(fn (StudentPoint $p) => [
                'id'          => $p->id,
                'date'        => $p->date->toDateString(),
                'type'        => $p->type?->name,
                'category'    => $p->category,
                'points'      => $p->nilai,
                'source'      => $p->source,
                'recorded_by' => $p->recorder?->name ?? 'sistem',
                'notes'       => $p->notes,
                'voided'      => $p->voided_at !== null,
                'void_reason' => $p->void_reason,
            ])->values()->all();
    }

    private function validasiJenis(Request $request, bool $baru): array
    {
        $wajib = $baru ? 'required' : 'sometimes';
        $data = $request->validate([
            'school_unit_id' => 'sometimes|nullable|integer',
            'code'           => 'sometimes|nullable|string|max:30',
            'name'           => "{$wajib}|string|max:150",
            'category'       => [$wajib, Rule::in(ViolationType::KATEGORI)],
            'points'         => "{$wajib}|integer|min:1|max:1000",
            'auto_source'    => ['sometimes', 'nullable', Rule::in(ViolationType::SUMBER_OTOMATIS)],
            'effective_from' => 'sometimes|nullable|date_format:Y-m-d',
            'description'    => 'sometimes|nullable|string|max:2000',
            'is_active'      => 'sometimes|boolean',
        ]);
        if (!empty($data['school_unit_id'])) {
            SchoolUnit::findOrFail($data['school_unit_id']);
        }

        return $data;
    }

    private function validasiAmbang(Request $request, bool $baru): array
    {
        $wajib = $baru ? 'required' : 'sometimes';

        return $request->validate([
            'points'          => "{$wajib}|integer|min:1|max:10000",
            'name'            => "{$wajib}|string|max:100",
            'action'          => 'sometimes|nullable|string|max:2000',
            'notify_guardian' => 'sometimes|boolean',
        ]);
    }

    private function bentukJenis(ViolationType $t): array
    {
        return [
            'id'             => $t->id,
            'school_unit_id' => $t->school_unit_id,
            'code'           => $t->code,
            'name'           => $t->name,
            'category'       => $t->category,
            'points'         => (int) $t->points,
            'auto_source'    => $t->auto_source,
            'effective_from' => $t->effective_from?->toDateString(),
            'description'    => $t->description,
            'is_active'      => (bool) $t->is_active,
        ];
    }
}
