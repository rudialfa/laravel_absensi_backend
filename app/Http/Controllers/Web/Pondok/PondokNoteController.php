<?php

namespace App\Http\Controllers\Web\Pondok;

use App\Http\Controllers\Api\Ustadz\PesantrenNotesController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Hr\Concerns\PakaiApi;
use App\Models\Note;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * W9b: catatan untuk santri (teguran, apresiasi, kinerja, kehadiran, umum) - web ustadz.
 * Simpan / ubah / hapus lewat controller API ustadz yang sama dengan aplikasi HP; santri membacanya di aplikasinya.
 */
class PondokNoteController extends Controller
{
    use PakaiApi;

    private function catatan(Request $request, int $id): Note
    {
        return Note::with('user:id,name')->where('company_id', $request->user()->company_id)
            ->whereHas('user', fn ($q) => $q->where('role', 'santri'))->findOrFail($id);
    }

    public static function santriList(Request $request)
    {
        return User::where('company_id', $request->user()->company_id)->where('role', 'santri')->where('is_active', true)
            ->orderBy('name')->get(['id', 'name', 'department']);
    }

    public function index(Request $request)
    {
        $cid = (int) $request->user()->company_id;
        $q = trim((string) $request->query('q', ''));
        $rows = Note::with(['user:id,name,department', 'creator:id,name'])->where('company_id', $cid)
            ->whereHas('user', fn ($w) => $w->where('role', 'santri'))
            ->when($request->filled('santri'), fn ($w) => $w->where('user_id', (int) $request->query('santri')))
            ->when(in_array($request->query('jenis'), Note::TYPES, true), fn ($w) => $w->where('type', $request->query('jenis')))
            ->when($request->query('dibaca') === 'belum', fn ($w) => $w->where('is_read', false))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('title', 'like', "%{$q}%")->orWhere('note', 'like', "%{$q}%")))
            ->orderByDesc('created_at')->paginate(25)->withQueryString();

        return view('pages.pondok.notes.index', ['rows' => $rows, 'santriList' => self::santriList($request), 'q' => $q]);
    }

    public function create(Request $request)
    {
        return view('pages.pondok.notes.form', ['n' => null, 'santriList' => self::santriList($request), 'santriId' => (int) $request->query('santri', 0)]);
    }

    private function isi(Request $request, bool $baru): array
    {
        $isi = [
            'title' => $this->pilihan($request, 'title'), 'note' => $this->pilihan($request, 'note'), 'type' => $this->pilihan($request, 'type'),
            'target_achievement' => $this->pilihan($request, 'target_achievement'), 'reason' => $this->pilihan($request, 'reason'),
        ];
        if ($baru) {
            $isi['user_id'] = (int) $request->input('user_id');
        }
        if (! $request->hasFile('image_url')) {
            $request->request->remove('image_url');
        }

        return $isi;
    }

    public function store(Request $request)
    {
        $sid = (int) $request->input('user_id');
        if (! User::where('company_id', $request->user()->company_id)->where('role', 'santri')->whereKey($sid)->exists()) {
            return back()->withInput()->with('error', 'Pilih santri dari pondok ini.');
        }

        return $this->selesai($this->api($request, PesantrenNotesController::class, 'store', [], $this->isi($request, true)),
            route('pondok.web.notes.index'), 'Catatan dikirim ke santri.');
    }

    public function edit(Request $request, int $id)
    {
        return view('pages.pondok.notes.form', ['n' => $this->catatan($request, $id), 'santriList' => collect(), 'santriId' => 0]);
    }

    public function update(Request $request, int $id)
    {
        $this->catatan($request, $id);

        return $this->selesai($this->api($request, PesantrenNotesController::class, 'update', ['id' => $id], $this->isi($request, false)),
            route('pondok.web.notes.index'), 'Catatan disimpan.');
    }

    public function destroy(Request $request, int $id)
    {
        $this->catatan($request, $id);

        return $this->selesai($this->api($request, PesantrenNotesController::class, 'destroy', ['id' => $id]),
            route('pondok.web.notes.index'), 'Catatan dihapus.');
    }

    public function pdf(Request $request)
    {
        [$tahun, $bulan] = PondokAttendanceController::bulanDari($request);
        $request->query->replace(array_filter(['month' => $bulan, 'year' => $tahun,
            'type' => in_array($request->query('jenis'), Note::TYPES, true) ? $request->query('jenis') : null]));

        return PondokAttendanceController::pdfAman(fn () => app()->call([app(PesantrenNotesController::class), 'export']));
    }
}
