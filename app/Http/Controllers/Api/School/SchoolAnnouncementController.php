<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Api\School\Concerns\ResponsSekolah;
use App\Http\Controllers\Controller;
use App\Models\School\Announcement;
use App\Services\School\AnnouncementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Pengumuman sekolah untuk wali (tahap S4a-3). Notifikasi push FCM dikirim dari antrean di tahap S4c.
 *
 *   GET  announcements                 daftar (status: draf / terbit / dibatalkan)
 *   GET  announcements/{id}            detail + statistik dibaca
 *   POST announcements                 buat draf; "publish": true langsung terbit
 *   POST announcements/{id}/publish    terbitkan draf
 *   POST announcements/{id}/cancel     batalkan (hilang dari aplikasi wali)
 */
class SchoolAnnouncementController extends Controller
{
    use ResponsSekolah;

    public function __construct(private AnnouncementService $pengumuman)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $q = Announcement::query()->with('creator:id,name')->orderByDesc('id');
        if ($request->filled('status')) {
            $q->where('status', $request->query('status'));
        }
        $hal = $q->paginate($this->perHalaman($request));
        $hal->getCollection()->transform(fn (Announcement $p) => $this->bentuk($p));

        return $this->ok($hal);
    }

    public function show(int $id): JsonResponse
    {
        $p = Announcement::with('creator:id,name')->findOrFail($id);

        return $this->ok($this->bentuk($p, true));
    }

    public function store(Request $request): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $request->validate([
            'title'           => 'required|string|max:150',
            'body'            => 'required|string|max:10000',
            'audience'        => ['required', Rule::in(Announcement::AUDIENCE)],
            'school_unit_id'  => 'sometimes|nullable|integer',
            'grade_level'     => 'sometimes|nullable|integer|min:0|max:12',
            'school_class_id' => 'sometimes|nullable|integer',
            'student_ids'     => 'sometimes|array|max:1000',
            'student_ids.*'   => 'integer',
            'publish_at'      => 'sometimes|nullable|date_format:Y-m-d H:i',
            'expires_at'      => 'sometimes|nullable|date_format:Y-m-d H:i',
            'publish'         => 'sometimes|boolean',
        ]);

        // Satu transaksi: kalau langsung terbit tetapi gagal (mis. belum ada wali), draf juga tidak tersimpan
        [$p, $pesan] = DB::transaction(function () use ($request, $data) {
            $p = $this->pengumuman->buat($request->user(), $data);
            if (!$request->boolean('publish')) {
                return [$p, 'Draf pengumuman disimpan.'];
            }
            $n = $this->pengumuman->terbitkan($p, $request->user());

            return [$p, "Pengumuman diterbitkan ke {$n} wali."];
        });

        return $this->ok($this->bentuk($p->fresh('creator'), true), $pesan, 201);
    }

    public function publish(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $p = Announcement::findOrFail($id);
        $n = $this->pengumuman->terbitkan($p, $request->user());

        return $this->ok($this->bentuk($p->fresh('creator'), true), "Pengumuman diterbitkan ke {$n} wali.");
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $p = Announcement::findOrFail($id);
        $this->pengumuman->batalkan($p, $request->user());

        return $this->ok($this->bentuk($p->fresh('creator'), true), 'Pengumuman dibatalkan.');
    }

    private function bentuk(Announcement $p, bool $lengkap = false): array
    {
        $data = [
            'id'              => $p->id,
            'title'           => $p->title,
            'audience'        => $p->audience,
            'school_unit_id'  => $p->school_unit_id,
            'grade_level'     => $p->grade_level,
            'school_class_id' => $p->school_class_id,
            'status'          => $p->status,
            'publish_at'      => $p->publish_at,
            'expires_at'      => $p->expires_at,
            'published_at'    => $p->published_at,
            'created_by'      => $p->creator ? ['id' => $p->creator->id, 'name' => $p->creator->name] : null,
        ];
        if ($lengkap) {
            $data['body'] = $p->body;
            $data['target_student_ids'] = $p->target_student_ids;
            $data['statistik'] = $this->pengumuman->statistik($p);
        }

        return $data;
    }
}
