<?php

namespace App\Http\Controllers\Web\Pondok;

use App\Http\Controllers\Api\Ustadz\PesantrenSantriController;
use App\Http\Controllers\Api\Ustadz\PesantrenUstadzAttendanceController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Hr\Concerns\PakaiApi;
use App\Models\MutabaahYaumiyah;
use App\Models\Permission;
use App\Models\User;
use App\Services\Pondok\PondokAttendanceReport;
use App\Support\Web\ApiBridge;
use App\Support\Web\Spreadsheet;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * W9a: data santri untuk ustadz (web). Simpan, ubah, hapus lewat controller API ustadz yang SAMA dengan aplikasi HP.
 *   kamar = kolom users.position, kelas / angkatan = users.department (sama seperti aplikasi).
 *   Password awal & reset password dibuat otomatis dan hanya ditampilkan SEKALI.
 *   Hapus = permanen (sama seperti aplikasi HP), wajib ketik ulang nama santri.
 */
class PondokSantriController extends Controller
{
    use PakaiApi;

    public function __construct(private PondokAttendanceReport $laporan) {}

    private function cari(Request $request)
    {
        $q = trim((string) $request->query('q', ''));

        return User::where('company_id', $request->user()->company_id)->where('role', 'santri')
            ->when($request->filled('kelas'), fn ($w) => $w->where('department', $request->query('kelas')))
            ->when($request->filled('kamar'), fn ($w) => $w->where('position', $request->query('kamar')))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%")
                ->orWhere('phone', 'like', "%{$q}%")))
            ->orderBy('name');
    }

    public static function santri(Request $request, int $id): User
    {
        return User::where('company_id', $request->user()->company_id)->where('role', 'santri')->findOrFail($id);
    }

    /** @return array{kelas: \Illuminate\Support\Collection, kamar: \Illuminate\Support\Collection} */
    public static function daftarPilihan(int $cid): array
    {
        $dasar = fn ($kolom) => User::where('company_id', $cid)->where('role', 'santri')->whereNotNull($kolom)->where($kolom, '!=', '')
            ->distinct()->orderBy($kolom)->pluck($kolom);

        return ['kelas' => $dasar('department'), 'kamar' => $dasar('position')];
    }

    public function index(Request $request)
    {
        $rows = $this->cari($request)->paginate(25)->withQueryString();

        return view('pages.pondok.santri.index', ['rows' => $rows, 'total' => User::where('company_id', $request->user()->company_id)->where('role', 'santri')->count()]
            + self::daftarPilihan((int) $request->user()->company_id));
    }

    public function export(Request $request)
    {
        return \App\Support\Pdf\PdfTabel::unduh('santri-' . now()->format('Y-m-d'), 'Santri', ['Nama', 'Email', 'No. HP', 'Kelas / angkatan', 'Kamar', 'Status'],
            $this->cari($request)->get()->map(fn ($u) => [$u->name, $u->email, $u->phone, $u->department, $u->position, $u->is_active ? 'Aktif' : 'Nonaktif']));
    }

    public function create(Request $request)
    {
        return view('pages.pondok.santri.form', ['u' => null] + self::daftarPilihan((int) $request->user()->company_id));
    }

    public function store(Request $request)
    {
        $sandi = Str::lower(Str::random(4)) . random_int(1000, 9999) . Str::lower(Str::random(2));
        $hasil = $this->api($request, PesantrenSantriController::class, 'store', [], [
            'name' => $this->pilihan($request, 'name'), 'email' => $this->pilihan($request, 'email'), 'phone' => $this->pilihan($request, 'phone'),
            'position' => $this->pilihan($request, 'position'), 'department' => $this->pilihan($request, 'department'), 'password' => $sandi,
        ]);
        $id = (int) ($hasil['body']['data']['id'] ?? 0);
        if (! $hasil['ok'] || ! $id) {
            return back()->withInput($request->except('password'))->with('error', ApiBridge::pesan($hasil, 'Santri gagal ditambahkan.'));
        }

        return redirect()->route('pondok.web.santri.show', $id)->with('success', 'Santri ditambahkan.')
            ->with('sandi_sekali', ['judul' => 'Akun santri baru', 'email' => (string) $request->input('email'), 'sandi' => $sandi]);
    }

    public function show(Request $request, int $id)
    {
        $u = self::santri($request, $id);
        $c = $request->user()->company;
        $rekap = collect($this->laporan->bulan($c, (int) now()->year, (int) now()->month, $u->id)['rows'])->first();
        $progress = [];
        foreach (MutabaahYaumiyah::SEMUA_KITAB as $k) {
            $progress[$k] = MutabaahYaumiyah::ofCompany((int) $c->id)->ofSantri($u->id)->kitab($k)
                ->orderByDesc('tanggal')->orderByDesc('sesi')->orderByDesc('id')->first();
        }

        return view('pages.pondok.santri.show', [
            'u' => $u, 'rekap' => $rekap, 'progress' => $progress,
            'izin' => Permission::where('company_id', $c->id)->where('user_id', $u->id)->orderByDesc('date_permission')->limit(10)->get(),
            'ngaji' => MutabaahYaumiyah::ofCompany((int) $c->id)->ofSantri($u->id)->with('ustadz:id,name')
                ->orderByDesc('tanggal')->orderByDesc('sesi')->limit(10)->get(),
        ]);
    }

    public function edit(Request $request, int $id)
    {
        return view('pages.pondok.santri.form', ['u' => self::santri($request, $id)] + self::daftarPilihan((int) $request->user()->company_id));
    }

    public function update(Request $request, int $id)
    {
        self::santri($request, $id);
        $request->request->remove('password');

        return $this->selesai($this->api($request, PesantrenSantriController::class, 'update', ['id' => $id], [
            'name' => $this->pilihan($request, 'name'), 'email' => $this->pilihan($request, 'email'), 'phone' => $this->pilihan($request, 'phone'),
            'position' => $this->pilihan($request, 'position'), 'department' => $this->pilihan($request, 'department'),
        ]), route('pondok.web.santri.show', $id), 'Data santri disimpan.');
    }

    /** Password baru dibuat otomatis (tampil sekali); sesi aplikasi santri yang lama dicabut. */
    public function resetPassword(Request $request, int $id)
    {
        $u = self::santri($request, $id);
        $sandi = Str::lower(Str::random(4)) . random_int(1000, 9999) . Str::lower(Str::random(2));
        $request->replace(['password' => $sandi]);
        $hasil = $this->api($request, PesantrenSantriController::class, 'update', ['id' => $id]);
        if (! $hasil['ok']) {
            return back()->with('error', ApiBridge::pesan($hasil, 'Password gagal diganti.'));
        }
        $u->tokens()->delete();

        return redirect()->route('pondok.web.santri.show', $id)->with('success', 'Password santri diganti; santri perlu masuk ulang di aplikasi.')
            ->with('sandi_sekali', ['judul' => 'Password baru ' . $u->name, 'email' => $u->email, 'sandi' => $sandi]);
    }

    /** Hapus permanen (sama seperti aplikasi HP). Wajib ketik ulang nama santri. */
    public function destroy(Request $request, int $id)
    {
        $u = self::santri($request, $id);
        if (mb_strtolower(trim((string) $request->input('konfirmasi'))) !== mb_strtolower(trim($u->name))) {
            return back()->with('error', 'Ketik nama santri persis "' . $u->name . '" untuk menghapus.');
        }
        try {
            $hasil = $this->api($request, PesantrenSantriController::class, 'destroy', ['id' => $id]);
        } catch (QueryException) {
            return back()->with('error', "{$u->name} tidak bisa dihapus karena masih punya data terkait di database. Hubungi admin Absen Pintar.");
        }
        if (! $hasil['ok']) {
            return back()->with('error', ApiBridge::pesan($hasil, 'Santri gagal dihapus.'));
        }
        $u->tokens()->delete();

        return redirect()->route('pondok.web.santri.index')->with('success', "Santri {$u->name} dihapus permanen.");
    }

    // ------------------------------------------------------------- absensi satu santri

    public function attendance(Request $request, int $id)
    {
        $u = self::santri($request, $id);
        [$tahun, $bulan] = PondokAttendanceController::bulanDari($request);
        $c = $request->user()->company;

        return view('pages.pondok.santri.attendance', [
            'u' => $u, 'bulan' => sprintf('%04d-%02d', $tahun, $bulan),
            'rekap' => collect($this->laporan->bulan($c, $tahun, $bulan, $u->id)['rows'])->first(),
            'hari' => $this->laporan->santriBulan($c, $u, $tahun, $bulan),
        ]);
    }

    /** PDF satu santri memakai pembuat PDF yang sama dengan aplikasi HP ustadz. */
    public function attendancePdf(Request $request, int $id)
    {
        self::santri($request, $id);
        [$tahun, $bulan] = PondokAttendanceController::bulanDari($request);
        $request->merge(['month' => $bulan, 'year' => $tahun]);
        return PondokAttendanceController::pdfAman(fn () => app()->call([app(PesantrenUstadzAttendanceController::class), 'exportSantriPdf'], ['id' => $id]));
    }
}
