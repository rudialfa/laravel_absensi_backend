<?php

namespace App\Http\Controllers\Api\School\Wali;

use App\Http\Controllers\Api\School\Concerns\ResponsSekolah;
use App\Http\Controllers\Controller;
use App\Models\School\Announcement;
use App\Services\School\AnnouncementService;
use App\Support\School\SchoolGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * S4c: pengumuman sekolah untuk wali.   GET /api/wali/v1/announcements   POST /api/wali/v1/announcements/{id}/read
 * Pengumuman dari sekolah yang sedang terkunci tidak ditampilkan.
 */
class WaliAnnouncementController extends Controller
{
    use ResponsSekolah;

    public function __construct(private AnnouncementService $layanan) {}

    public function index(Request $request): JsonResponse
    {
        $semua = $this->tayang($request);
        $sekolah = DB::table('companies')->whereIn('id', $semua->pluck('company_id')->unique())->pluck('name', 'id');

        return $this->ok([
            'unread' => $semua->where('dibaca', false)->count(),
            'items'  => $semua->map(fn (Announcement $p) => [
                'id'           => $p->id,
                'school'       => ['id' => (int) $p->company_id, 'name' => $sekolah[$p->company_id] ?? null],
                'title'        => $p->title,
                'body'         => $p->body,
                'published_at' => ($p->published_at ?? $p->publish_at)?->toIso8601String(),
                'expires_at'   => $p->expires_at?->toIso8601String(),
                'is_read'      => (bool) $p->dibaca,
            ])->values(),
        ]);
    }

    public function read(Request $request, int $id): JsonResponse
    {
        $p = $this->tayang($request)->firstWhere('id', $id);
        if (!$p) {
            return $this->gagal('Pengumuman tidak ditemukan.', 404, ['code' => 'TIDAK_DITEMUKAN']);
        }
        $this->layanan->tandaiDibaca($p, $request->user());

        return $this->ok(['id' => $p->id, 'is_read' => true], 'Ditandai sudah dibaca.');
    }

    private function tayang(Request $request)
    {
        $semua = $this->layanan->untukWali($request->user());
        $boleh = [];
        foreach ($semua->pluck('company_id')->unique() as $c) {
            $boleh[$c] = SchoolGate::boleh((int) $c);
        }

        return $semua->filter(fn ($p) => $boleh[$p->company_id] ?? false)->values();
    }
}
