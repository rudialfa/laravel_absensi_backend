<?php

namespace App\Http\Controllers\Web\School;

use App\Http\Controllers\Api\School\SchoolGuardianController as ApiWali;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\School\Concerns\PakaiApiSekolah;
use App\Models\School\AcademicYear;
use App\Models\School\Guardian;
use App\Models\School\SchoolClass;
use App\Services\School\GuardianActivationService;
use App\Support\Web\Spreadsheet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * W4: wali murid - daftar & status aplikasi wali, ubah data, kode aktivasi (satu wali, atau banyak sekaligus ke Excel).
 * Menambah / melepas wali dilakukan dari halaman siswa (API butuh siswa).
 */
class GuardianController extends Controller
{
    use PakaiApiSekolah;

    public const AKTIVASI = ['' => 'Semua', 'belum' => 'Belum memakai aplikasi', 'kode' => 'Kode sudah dibuat (belum dipakai)', 'sudah' => 'Sudah memakai aplikasi'];

    private function cari(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $angka = preg_replace('/\D+/', '', $q);
        $aktivasi = (string) $request->query('aktivasi', '');
        $kelas = (int) $request->query('kelas', 0);

        return Guardian::query()
            ->with(['students' => fn ($s) => $s->with('currentClass:id,name')->orderBy('name')])
            ->when($q !== '', fn ($w) => $w->where(function ($x) use ($q, $angka) {
                $x->where('name', 'like', "%{$q}%");
                if (strlen($angka) >= 4) {
                    $x->orWhere('phone', 'like', '%' . ltrim($angka, '0') . '%');
                }
                $x->orWhereHas('students', fn ($s) => $s->where('name', 'like', "%{$q}%")->orWhere('nis', 'like', "%{$q}%"));
            }))
            ->when($aktivasi === 'belum', fn ($w) => $w->whereNull('user_id'))
            ->when($aktivasi === 'sudah', fn ($w) => $w->whereNotNull('user_id'))
            ->when($aktivasi === 'kode', fn ($w) => $w->whereNull('user_id')->where('activation_code_expires_at', '>', now()))
            ->when($kelas > 0, fn ($w) => $w->whereHas('students', fn ($s) => $s->where('current_class_id', $kelas)))
            ->orderBy('name');
    }

    public function index(Request $request)
    {
        $tahun = AcademicYear::where('is_active', true)->value('id');

        return view('pages.school.guardians.index', [
            'rows'   => $this->cari($request)->paginate(30)->withQueryString(),
            'kelas'  => $tahun ? SchoolClass::where('academic_year_id', $tahun)->orderBy('grade_level')->orderBy('name')->get(['id', 'name']) : collect(),
            'jumlah' => [
                'semua' => Guardian::count(),
                'sudah' => Guardian::whereNotNull('user_id')->count(),
                'kode'  => Guardian::whereNull('user_id')->where('activation_code_expires_at', '>', now())->count(),
            ],
            'ubah'   => $this->bolehUbah($request),
        ]);
    }

    public function export(Request $request)
    {
        $rows = $this->cari($request)->get();

        return \App\Support\Pdf\PdfTabel::unduh('wali_murid_' . now()->format('Ymd'), 'Wali murid',
            ['Nama wali', 'No. HP', 'Email', 'Pekerjaan', 'Anak (kelas)', 'Aplikasi wali', 'Kode berlaku sampai'],
            $rows->map(fn (Guardian $g) => [
                $g->name, $g->phone, (string) $g->email, (string) $g->occupation, $this->anak($g),
                $g->user_id ? 'sudah aktif' : 'belum',
                ! $g->user_id && $g->activation_code_expires_at?->isFuture() ? $g->activation_code_expires_at->format('d/m/Y H:i') : '',
            ]));
    }

    public function show(Request $request, int $id)
    {
        $g = Guardian::findOrFail($id);
        $pivot = DB::table('guardian_student')->where('guardian_id', $g->id)->get()->keyBy('student_id');
        $anak = $g->students()->with(['currentClass:id,name', 'unit:id,name'])->orderBy('name')->get();

        return view('pages.school.guardians.show', [
            'g' => $g, 'anak' => $anak, 'pivot' => $pivot, 'kode' => session('kode_aktivasi'), 'ubah' => $this->bolehUbah($request),
        ]);
    }

    public function update(Request $request, int $id)
    {
        $this->hanyaAdmin($request);

        return $this->selesai($this->api($request, ApiWali::class, 'update', ['id' => $id]), route('school.web.guardians.show', $id));
    }

    /** Kode aktivasi untuk satu wali (ditampilkan sekali di halaman wali). */
    public function code(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        $hasil = $this->api($request, ApiWali::class, 'activationCode', ['id' => $id]);
        if (! $hasil['ok']) {
            return back()->with('error', $this->pesanApi($hasil, 'Kode aktivasi gagal dibuat.'));
        }
        $d = $hasil['body']['data'];

        return redirect()->route('school.web.guardians.show', $id)
            ->with('kode_aktivasi', ['code' => $d['code'], 'valid_days' => $d['valid_days'], 'phone' => $d['phone']])
            ->with('success', 'Kode aktivasi dibuat. Kode hanya tampil sekali.');
    }

    /**
     * Kode aktivasi banyak wali sekaligus -> langsung diunduh sebagai Excel (kode hanya ada di file ini).
     * Hanya wali yang belum memakai aplikasi dan punya anak aktif. Kode lama yang masih berlaku tidak diganti,
     * kecuali "buat ulang" dicentang.
     */
    public function codes(Request $request)
    {
        $this->hanyaAdmin($request);
        $data = $request->validate(['kelas' => 'nullable|integer', 'ulang' => 'sometimes|boolean']);
        $kelas = ! empty($data['kelas']) ? SchoolClass::findOrFail($data['kelas']) : null;
        $ulang = $request->boolean('ulang');

        $wali = Guardian::query()->whereNull('user_id')
            ->whereHas('students', fn ($s) => $s->where('status', 'aktif')->when($kelas, fn ($w) => $w->where('current_class_id', $kelas->id)))
            ->when(! $ulang, fn ($w) => $w->where(fn ($x) => $x->whereNull('activation_code_expires_at')->orWhere('activation_code_expires_at', '<=', now())))
            ->with(['students' => fn ($s) => $s->with('currentClass:id,name')->orderBy('name')])
            ->orderBy('name')->limit(2000)->get();

        if ($wali->isEmpty()) {
            return back()->with('error', 'Tidak ada wali yang perlu dibuatkan kode' . ($kelas ? " di kelas {$kelas->name}" : '')
                . ($ulang ? '.' : '. Wali yang kodenya masih berlaku dilewati; centang "buat ulang" untuk mengganti kodenya.'));
        }

        $svc = app(GuardianActivationService::class);
        $baris = DB::transaction(fn () => $wali->map(function (Guardian $g) use ($svc) {
            $kode = $svc->issueCode($g);

            return [$g->name, $g->phone, $this->anak($g), $kode, now()->addDays(GuardianActivationService::CODE_TTL_DAYS)->format('d/m/Y')];
        })->all());

        return Spreadsheet::unduh('kode_aktivasi_wali_' . ($kelas ? preg_replace('/[^A-Za-z0-9]+/', '_', $kelas->name) . '_' : '') . now()->format('Ymd_His'),
            'Kode aktivasi', ['Nama wali', 'No. HP', 'Anak (kelas)', 'Kode aktivasi', 'Berlaku sampai'], $baris);
    }

    private function anak(Guardian $g): string
    {
        return $g->students->map(fn ($s) => $s->name . ($s->currentClass ? " ({$s->currentClass->name})" : ($s->status !== 'aktif' ? " ({$s->status})" : '')))->implode(', ');
    }
}
