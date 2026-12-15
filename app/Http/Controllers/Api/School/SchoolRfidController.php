<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Api\School\Concerns\ResponsSekolah;
use App\Http\Controllers\Controller;
use App\Models\School\RfidCard;
use App\Models\School\SchoolStaff;
use App\Models\School\Student;
use App\Models\User;
use App\Services\School\RfidCardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Kartu RFID (tahap S4a).
 *
 *   GET  cards                         daftar kartu (status, q = UID)
 *   POST students/{id}/card            pasang kartu ke siswa (kartu lama otomatis diganti)
 *   POST staff/{userId}/card           pasang kartu ke pegawai
 *   POST cards/{id}/deactivate         nonaktifkan kartu (hilang / rusak / nonaktif)
 */
class SchoolRfidController extends Controller
{
    use ResponsSekolah;

    public function index(Request $request): JsonResponse
    {
        $q = RfidCard::query()->with('cardable')->orderByDesc('id');
        if ($request->filled('status')) {
            $q->where('status', $request->query('status'));
        }
        if ($request->filled('q')) {
            $q->where('uid', 'like', '%' . RfidCard::normalizeUid((string) $request->query('q')) . '%');
        }

        $hal = $q->paginate($this->perHalaman($request));
        $hal->getCollection()->transform(fn (RfidCard $k) => $this->bentuk($k));

        return $this->ok($hal);
    }

    public function assignStudent(Request $request, int $studentId): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $request->validate(['uid' => 'required|string|max:32']);
        $siswa = Student::findOrFail($studentId);
        $kartu = app(RfidCardService::class)->assign($siswa, $data['uid'], $request->user()->id);

        return $this->ok($this->bentuk($kartu->fresh('cardable')), "Kartu dipasang ke {$siswa->name}.", 201);
    }

    public function assignStaff(Request $request, int $userId): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $request->validate(['uid' => 'required|string|max:32']);
        $pegawai = User::where('company_id', $this->lembagaId())->whereIn('role', SchoolStaff::ROLES)->findOrFail($userId);
        $kartu = app(RfidCardService::class)->assign($pegawai, $data['uid'], $request->user()->id);

        return $this->ok($this->bentuk($kartu->fresh('cardable')), "Kartu dipasang ke {$pegawai->name}.", 201);
    }

    public function deactivate(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $request->validate([
            'status' => ['required', Rule::in(['hilang', 'rusak', 'nonaktif'])],
            'reason' => 'sometimes|nullable|string|max:255',
        ]);
        $kartu = RfidCard::findOrFail($id);
        if (!$kartu->isActive()) {
            return $this->gagal('Kartu ini sudah tidak aktif.');
        }
        $kartu->deactivate($data['status'], $data['reason'] ?? null);

        return $this->ok($this->bentuk($kartu->fresh('cardable')), 'Kartu dinonaktifkan.');
    }

    private function bentuk(RfidCard $k): array
    {
        $pemegang = $k->cardable;

        return [
            'id'             => $k->id,
            'uid'            => $k->uid,
            'status'         => $k->status,
            'holder_type'    => $pemegang instanceof Student ? 'siswa' : ($pemegang instanceof User ? 'pegawai' : null),
            'holder_id'      => $pemegang?->id,
            'holder_name'    => $pemegang?->name,
            'issued_at'      => $k->issued_at,
            'deactivated_at' => $k->deactivated_at,
        ];
    }
}
