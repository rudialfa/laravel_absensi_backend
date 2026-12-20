<?php

namespace App\Http\Controllers\Web\Hr;

use App\Http\Controllers\Api\HrCompany\HrCompanyNotesController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Hr\Concerns\HasilApi;
use App\Http\Controllers\Web\Hr\Concerns\PakaiApi;
use App\Models\Note;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * W3b: catatan HR untuk karyawan (teguran, apresiasi, kinerja, kehadiran, umum), bisa dengan gambar.
 * Karyawan membaca catatannya di aplikasi HP. Simpan / ubah / hapus lewat controller API yang sama.
 */
class HrNoteController extends Controller
{
    use PakaiApi;
    use HasilApi;

    private function cid(Request $request): int
    {
        return (int) $request->user()->company_id;
    }

    private function karyawan(Request $request)
    {
        return User::where('company_id', $this->cid($request))->where('role', 'employee')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'department']);
    }

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $rows = Note::with(['user:id,name,position,department,image_url', 'creator:id,name,position,department,image_url'])
            ->where('company_id', $this->cid($request))
            ->when($request->filled('type'), fn ($w) => $w->where('type', $request->query('type')))
            ->when($request->filled('user_id'), fn ($w) => $w->where('user_id', (int) $request->query('user_id')))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('title', 'like', "%{$q}%")->orWhere('note', 'like', "%{$q}%")))
            ->orderByDesc('created_at')->paginate(20)->withQueryString();
        $rows->getCollection()->transform(fn ($n) => $n->toApiArray());

        return view('pages.hr.reports.notes', ['rows' => $rows, 'karyawan' => $this->karyawan($request), 'jenis' => Note::TYPE_LABELS]);
    }

    public function store(Request $request)
    {
        return $this->selesaiApi($this->api($request, HrCompanyNotesController::class, 'store', [], [
            'user_id' => (int) $request->input('user_id'), 'title' => $this->pilihan($request, 'title'), 'note' => $this->pilihan($request, 'note'),
            'type' => $this->pilihan($request, 'type') ?? 'general', 'reason' => $this->pilihan($request, 'reason'),
            'target_achievement' => $this->pilihan($request, 'target_achievement'),
        ]), route('hr.reports.notes.index'), 'Catatan dikirim ke karyawan.');
    }

    public function edit(Request $request, int $id)
    {
        $n = Note::with(['user:id,name,position,department,image_url'])->where('company_id', $this->cid($request))->findOrFail($id);

        return view('pages.hr.reports.note-edit', ['n' => $n->toApiArray(), 'jenis' => Note::TYPE_LABELS]);
    }

    public function update(Request $request, int $id)
    {
        Note::where('company_id', $this->cid($request))->findOrFail($id);

        return $this->selesaiApi($this->api($request, HrCompanyNotesController::class, 'update', ['id' => $id], [
            'title' => $this->pilihan($request, 'title'), 'note' => $this->pilihan($request, 'note'), 'type' => $this->pilihan($request, 'type') ?? 'general',
            'reason' => $this->pilihan($request, 'reason'), 'target_achievement' => $this->pilihan($request, 'target_achievement'),
            'remove_image' => $request->boolean('remove_image'),
        ]), route('hr.reports.notes.index'), 'Catatan disimpan; karyawan melihatnya sebagai catatan belum dibaca.');
    }

    public function destroy(Request $request, int $id)
    {
        Note::where('company_id', $this->cid($request))->findOrFail($id);

        return $this->selesaiApi($this->api($request, HrCompanyNotesController::class, 'destroy', ['id' => $id]), route('hr.reports.notes.index'), 'Catatan dihapus.');
    }
}
