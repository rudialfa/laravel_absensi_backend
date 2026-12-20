<?php

namespace App\Http\Controllers\Web\School;

use App\Http\Controllers\Api\School\SchoolAnnouncementController as ApiPengumuman;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\School\Concerns\PakaiApiSekolah;
use App\Http\Controllers\Web\School\Concerns\TanggalSekolah;
use App\Models\School\AcademicYear;
use App\Models\School\Announcement;
use App\Models\School\AnnouncementRecipient;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolUnit;
use App\Models\School\Student;
use App\Services\School\AnnouncementService;
use Illuminate\Http\Request;

/**
 * W6: pengumuman sekolah ke aplikasi wali - daftar, buat (draf / langsung terbit; sasaran semua / unit / tingkat / kelas / siswa),
 * jadwal tayang & batas tayang, terbitkan, batalkan, statistik & daftar penerima (sudah dibaca / belum).
 * Lewat API sekolah (AnnouncementService): penerima & antrean notifikasi push tetap satu sumber.
 */
class AnnouncementController extends Controller
{
    use PakaiApiSekolah, TanggalSekolah;

    public const SASARAN = ['semua' => 'Semua wali', 'unit' => 'Satu unit', 'tingkat' => 'Satu tingkat', 'kelas' => 'Satu kelas', 'siswa' => 'Siswa tertentu'];

    public function index(Request $request)
    {
        $status = (string) $request->query('status', '');
        $rows = Announcement::with(['creator:id,name', 'schoolClass:id,name', 'unit:id,name'])
            ->withCount(['recipients', 'recipients as dibaca_count' => fn ($q) => $q->whereNotNull('read_at')])
            ->when(in_array($status, Announcement::STATUS, true), fn ($w) => $w->where('status', $status))
            ->orderByDesc('id')->paginate(25)->withQueryString();

        return view('pages.school.announcements.index', ['rows' => $rows, 'status' => $status, 'tz' => $this->zonaSekolah(), 'ubah' => $this->bolehUbah($request)]);
    }

    public function create(Request $request)
    {
        $this->hanyaAdmin($request);
        $tahun = AcademicYear::where('is_active', true)->value('id');

        return view('pages.school.announcements.form', [
            'units' => SchoolUnit::orderBy('id')->get(['id', 'name']),
            'kelas' => $tahun ? SchoolClass::where('academic_year_id', $tahun)->orderBy('grade_level')->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function store(Request $request)
    {
        $this->hanyaAdmin($request);
        $isi = [
            'publish'    => $request->boolean('publish'),
            'publish_at' => $this->waktu($request->input('publish_at')),
            'expires_at' => $this->waktu($request->input('expires_at')),
        ];
        // sasaran "siswa": daftar NIS (dipisah koma / baris baru) -> id siswa sekolah ini
        if ($request->input('audience') === 'siswa') {
            $nis = array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', (string) $request->input('nis_list')))));
            $ada = Student::whereIn('nis', $nis)->pluck('id', 'nis');
            $hilang = array_diff($nis, $ada->keys()->all());
            if (! $nis || $hilang) {
                return back()->withInput()->with('error', $nis ? 'NIS tidak ditemukan di sekolah ini: ' . implode(', ', array_slice($hilang, 0, 10)) : 'Isi minimal satu NIS.');
            }
            $isi['student_ids'] = $ada->values()->all();
        }
        foreach (['school_unit_id', 'grade_level', 'school_class_id'] as $k) {
            if (! $request->filled($k)) {
                $request->request->remove($k);
            }
        }
        $request->request->remove('nis_list');

        $h = $this->api($request, ApiPengumuman::class, 'store', [], $isi);
        if ($h['ok']) {
            return redirect()->route('school.web.announcements.show', $h['body']['data']['id'])->with('success', $this->pesanApi($h, 'Pengumuman disimpan.'));
        }

        return back()->withInput()->with('error', $this->pesanApi($h, 'Pengumuman gagal disimpan.'));
    }

    public function show(Request $request, int $id)
    {
        $p = Announcement::with(['creator:id,name', 'schoolClass:id,name', 'unit:id,name'])->findOrFail($id);
        $penerima = AnnouncementRecipient::where('announcement_id', $p->id)
            ->with(['guardian:id,name,phone,user_id', 'student:id,nis,name,current_class_id', 'student.currentClass:id,name'])
            ->orderByRaw('read_at is null')->orderBy('id')->paginate(50)->withQueryString();
        $siswa = $p->audience === 'siswa' ? Student::whereIn('id', $p->target_student_ids ?? [])->orderBy('name')->get(['id', 'nis', 'name']) : collect();

        return view('pages.school.announcements.show', [
            'p' => $p, 'stat' => app(AnnouncementService::class)->statistik($p), 'penerima' => $penerima, 'siswa' => $siswa,
            'tz' => $this->zonaSekolah(), 'ubah' => $this->bolehUbah($request),
        ]);
    }

    public function publish(Request $request, int $id)
    {
        $this->hanyaAdmin($request);

        return $this->selesai($this->api($request, ApiPengumuman::class, 'publish', ['id' => $id]), route('school.web.announcements.show', $id));
    }

    public function cancel(Request $request, int $id)
    {
        $this->hanyaAdmin($request);

        return $this->selesai($this->api($request, ApiPengumuman::class, 'cancel', ['id' => $id]), route('school.web.announcements.show', $id));
    }

    /** "2026-12-25T07:00" (input datetime-local) -> "2026-12-25 07:00"; kosong -> null. */
    private function waktu(?string $v): ?string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }

        return substr(str_replace('T', ' ', $v), 0, 16);
    }
}
