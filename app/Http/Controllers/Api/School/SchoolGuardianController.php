<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Api\School\Concerns\ResponsSekolah;
use App\Http\Controllers\Controller;
use App\Models\School\Guardian;
use App\Models\School\Student;
use App\Services\School\GuardianActivationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Wali murid (tahap S4a).
 *
 *   GET    students/{id}/guardians                wali milik siswa
 *   POST   students/{id}/guardians                tambah / hubungkan wali (nomor HP yang sama dipakai ulang)
 *   DELETE students/{id}/guardians/{guardianId}   lepas hubungan wali dari siswa
 *   PUT    guardians/{id}                         ubah data wali
 *   POST   guardians/{id}/activation-code         buat kode aktivasi aplikasi wali (ditampilkan sekali)
 */
class SchoolGuardianController extends Controller
{
    use ResponsSekolah;

    public function index(int $studentId): JsonResponse
    {
        $siswa = Student::findOrFail($studentId);

        return $this->ok($this->daftar($siswa));
    }

    public function store(Request $request, int $studentId): JsonResponse
    {
        $this->hanyaAdmin($request);
        $siswa = Student::findOrFail($studentId);
        $data = $request->validate([
            'name'                  => 'required|string|max:150',
            'phone'                 => 'required|string|max:20',
            'email'                 => 'sometimes|nullable|email|max:255',
            'occupation'            => 'sometimes|nullable|string|max:100',
            'address'               => 'sometimes|nullable|string|max:255',
            'relationship'          => ['sometimes', Rule::in(Guardian::RELATIONSHIPS)],
            'is_primary'            => 'sometimes|boolean',
            'receive_notifications' => 'sometimes|boolean',
        ]);

        $wali = DB::transaction(function () use ($data, $siswa) {
            $hp = Guardian::normalizePhone($data['phone']);
            $wali = Guardian::where('phone', $hp)->first();
            if (!$wali) {
                $wali = new Guardian();
                $wali->fill(array_intersect_key($data, array_flip(['name', 'phone', 'email', 'occupation', 'address'])))->save();
            }
            $wali->linkStudent($siswa, $data['relationship'] ?? 'wali', (bool) ($data['is_primary'] ?? false), (bool) ($data['receive_notifications'] ?? true));

            return $wali;
        });

        return $this->ok($this->daftar($siswa), "Wali {$wali->name} terhubung ke {$siswa->name}.", 201);
    }

    public function detach(Request $request, int $studentId, int $guardianId): JsonResponse
    {
        $this->hanyaAdmin($request);
        $siswa = Student::findOrFail($studentId);
        $wali = Guardian::findOrFail($guardianId);

        $hapus = DB::table('guardian_student')
            ->where('company_id', $this->lembagaId())
            ->where('student_id', $siswa->id)
            ->where('guardian_id', $wali->id)
            ->delete();

        if (!$hapus) {
            return $this->gagal('Wali ini tidak terhubung ke siswa tersebut.', 404);
        }

        return $this->ok($this->daftar($siswa), 'Hubungan wali dilepas.');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $wali = Guardian::findOrFail($id);
        $data = $request->validate([
            'name'       => 'sometimes|string|max:150',
            'phone'      => 'sometimes|string|max:20',
            'email'      => 'sometimes|nullable|email|max:255',
            'occupation' => 'sometimes|nullable|string|max:100',
            'address'    => 'sometimes|nullable|string|max:255',
        ]);

        if (!empty($data['phone'])) {
            $hp = Guardian::normalizePhone($data['phone']);
            if (Guardian::where('phone', $hp)->where('id', '!=', $wali->id)->exists()) {
                return $this->gagal('Nomor HP ini sudah dipakai wali lain di sekolah ini.');
            }
        }
        $wali->fill($data)->save();

        return $this->ok($wali->fresh(), 'Data wali diperbarui.');
    }

    public function activationCode(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $wali = Guardian::findOrFail($id);
        $kode = app(GuardianActivationService::class)->issueCode($wali);

        return $this->ok([
            'guardian_id' => $wali->id,
            'name'        => $wali->name,
            'phone'       => $wali->phone,
            'code'        => $kode,
            'valid_days'  => GuardianActivationService::CODE_TTL_DAYS,
        ], 'Kode aktivasi dibuat. Kode hanya ditampilkan sekali; berikan langsung ke wali.');
    }

    private function daftar(Student $siswa): array
    {
        $pivot = DB::table('guardian_student')->where('company_id', $this->lembagaId())->where('student_id', $siswa->id)->get()->keyBy('guardian_id');

        return Guardian::whereIn('id', $pivot->keys())->orderBy('name')->get()->map(fn (Guardian $g) => [
            'id'                    => $g->id,
            'name'                  => $g->name,
            'phone'                 => $g->phone,
            'email'                 => $g->email,
            'occupation'            => $g->occupation,
            'relationship'          => $pivot[$g->id]->relationship,
            'is_primary'            => (bool) $pivot[$g->id]->is_primary,
            'receive_notifications' => (bool) $pivot[$g->id]->receive_notifications,
            'activated'             => $g->isActivated(),
        ])->values()->all();
    }
}
