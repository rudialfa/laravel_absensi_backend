<?php

namespace App\Http\Controllers\Web\Pondok;

use App\Http\Controllers\Api\Ustadz\PesantrenMutabaahController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Hr\Concerns\PakaiApi;
use App\Models\MutabaahYaumiyah;
use App\Models\User;
use App\Support\Web\ApiBridge;
use App\Support\Web\Spreadsheet;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * W9a: mutaba'ah yaumiyah / kartu prestasi ngaji (web ustadz).
 * Catat, ubah, hapus, paraf lewat controller API ustadz yang SAMA dengan aplikasi HP
 * (satu santri satu catatan per tanggal & sesi; nilai A+..B = lanjut halaman, B-..D- = ulang, kecuali diatur manual).
 */
class PondokMutabaahController extends Controller
{
    use PakaiApi;

    public const NILAI_WARNA = ['green' => 'success', 'blue' => 'primary', 'yellow' => 'warning', 'red' => 'danger'];

    private function cid(Request $request): int
    {
        return (int) $request->user()->company_id;
    }

    private function daftar(Request $request, string $tgl)
    {
        $q = trim((string) $request->query('q', ''));

        return MutabaahYaumiyah::ofCompany($this->cid($request))->with(['santri:id,name,department,position', 'ustadz:id,name', 'penandatangan:id,name'])
            ->whereDate('tanggal', $tgl)
            ->when(in_array($request->query('sesi'), MutabaahYaumiyah::SEMUA_SESI, true), fn ($w) => $w->sesi((string) $request->query('sesi')))
            ->when(in_array($request->query('kitab'), MutabaahYaumiyah::SEMUA_KITAB, true), fn ($w) => $w->kitab((string) $request->query('kitab')))
            ->when($request->boolean('belum_paraf'), fn ($w) => $w->belumParaf())
            ->when($q !== '', fn ($w) => $w->whereHas('santri', fn ($s) => $s->where('name', 'like', "%{$q}%")))
            ->orderBy('sesi')->orderBy('created_at');
    }

    private function santriAktif(Request $request)
    {
        return User::where('company_id', $this->cid($request))->where('role', 'santri')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'department']);
    }

    public function index(Request $request)
    {
        $tgl = PondokAttendanceController::tanggalDari($request)->toDateString();
        $rows = $this->daftar($request, $tgl)->get();
        $semua = MutabaahYaumiyah::ofCompany($this->cid($request))->whereDate('tanggal', $tgl)->get(['id', 'santri_id', 'sesi', 'signed_by']);
        $santri = $this->santriAktif($request);
        $sudah = $semua->pluck('santri_id')->unique();

        return view('pages.pondok.mutabaah.index', [
            'tgl' => $tgl, 'rows' => $rows,
            'ringkas' => ['sesi' => $semua->count(), 'santri' => $sudah->count(), 'belum_paraf' => $semua->whereNull('signed_by')->count(), 'total_santri' => $santri->count()],
            'belumNgaji' => $santri->whereNotIn('id', $sudah)->values(),
        ]);
    }

    public function export(Request $request)
    {
        $tgl = PondokAttendanceController::tanggalDari($request)->toDateString();

        return \App\Support\Pdf\PdfTabel::unduh('mutabaah-' . $tgl, 'Mutabaah ' . $tgl,
            ['Tanggal', 'Sesi', 'Santri', 'Kelas', 'Kitab', 'Jilid', 'Halaman', 'Nilai', 'Lanjut / ulang', 'Catatan', 'Ustadz', 'Paraf'],
            $this->daftar($request, $tgl)->get()->map(fn ($m) => [$m->tanggal->format('Y-m-d'), $m->label_sesi, $m->santri?->name, $m->santri?->department,
                ucfirst($m->kitab), $m->jilid, $m->label_halaman, $m->keterangan, $m->is_lanjut ? 'Lanjut' : 'Ulang', $m->catatan, $m->ustadz?->name,
                $m->penandatangan?->name]));
    }

    /** Posisi berikutnya santri untuk mengisi form (kitab terakhir, jilid, halaman berikutnya). */
    public static function posisiBerikutnya(int $cid, int $santriId): ?array
    {
        $r = MutabaahYaumiyah::ofCompany($cid)->ofSantri($santriId)->orderByDesc('tanggal')->orderByDesc('sesi')->orderByDesc('id')->first();

        return $r ? ['kitab' => $r->kitab, 'jilid' => $r->jilid, 'halaman_dari' => MutabaahYaumiyah::halamanBerikutnya($r), 'terakhir' => $r] : null;
    }

    public function create(Request $request)
    {
        $santriId = (int) $request->query('santri', 0);
        $posisi = null;
        if ($santriId) {
            PondokSantriController::santri($request, $santriId);
            $posisi = self::posisiBerikutnya($this->cid($request), $santriId);
        }

        return view('pages.pondok.mutabaah.form', [
            'm' => null, 'santriList' => $this->santriAktif($request), 'santriId' => $santriId, 'posisi' => $posisi,
            'tgl' => PondokAttendanceController::tanggalDari($request)->toDateString(),
            'sesi' => in_array($request->query('sesi'), MutabaahYaumiyah::SEMUA_SESI, true) ? $request->query('sesi') : (now()->hour < 12 ? 'pagi' : 'sore'),
        ]);
    }

    /** Isian form -> isian API (lanjut/ulang kosong = otomatis dari nilai). */
    private function isian(Request $request, bool $baru): array
    {
        $isi = [
            'kitab' => $this->pilihan($request, 'kitab'), 'jilid' => $this->pilihan($request, 'jilid'),
            'halaman_dari' => $this->pilihan($request, 'halaman_dari'), 'halaman_sampai' => $this->pilihan($request, 'halaman_sampai'),
            'sesi' => $this->pilihan($request, 'sesi'), 'keterangan' => $this->pilihan($request, 'keterangan'), 'catatan' => $this->pilihan($request, 'catatan'),
        ];
        if ($baru) {
            $isi += ['santri_id' => $this->pilihan($request, 'santri_id'), 'tanggal' => $this->pilihan($request, 'tanggal')];
        }
        $lanjut = (string) $request->input('lanjut', '');
        $request->request->remove('lanjut');
        $request->request->remove('is_lanjut');
        if ($lanjut === '1' || $lanjut === '0') {
            $isi['is_lanjut'] = $lanjut === '1';
        }

        return $isi;
    }

    public function store(Request $request)
    {
        $hasil = $this->api($request, PesantrenMutabaahController::class, 'store', [], $this->isian($request, true));
        if (! $hasil['ok']) {
            return back()->withInput()->with('error', ApiBridge::pesan($hasil, 'Catatan ngaji gagal disimpan.'));
        }
        $tujuan = $request->boolean('lagi')
            ? route('pondok.web.mutabaah.create', ['tanggal' => $request->input('tanggal'), 'sesi' => $request->input('sesi')])
            : route('pondok.web.mutabaah.index', ['tanggal' => $request->input('tanggal')]);

        return redirect($tujuan)->with('success', ApiBridge::pesan($hasil, 'Sesi ngaji dicatat.'));
    }

    private function catatan(Request $request, int $id): MutabaahYaumiyah
    {
        return MutabaahYaumiyah::ofCompany($this->cid($request))->with('santri:id,name')->findOrFail($id);
    }

    public function edit(Request $request, int $id)
    {
        $m = $this->catatan($request, $id);

        return view('pages.pondok.mutabaah.form', ['m' => $m, 'santriList' => collect(), 'santriId' => $m->santri_id, 'posisi' => null,
            'tgl' => $m->tanggal->format('Y-m-d'), 'sesi' => $m->sesi]);
    }

    public function update(Request $request, int $id)
    {
        $m = $this->catatan($request, $id);

        return $this->selesai($this->api($request, PesantrenMutabaahController::class, 'update', ['id' => $id], $this->isian($request, false)),
            route('pondok.web.mutabaah.index', ['tanggal' => $m->tanggal->format('Y-m-d')]), 'Catatan ngaji diperbarui.');
    }

    public function destroy(Request $request, int $id)
    {
        $m = $this->catatan($request, $id);

        return $this->selesai($this->api($request, PesantrenMutabaahController::class, 'destroy', ['id' => $id]),
            route('pondok.web.mutabaah.index', ['tanggal' => $m->tanggal->format('Y-m-d')]), 'Catatan ngaji dihapus.');
    }

    public function sign(Request $request, int $id)
    {
        $m = $this->catatan($request, $id);

        return $this->selesai($this->api($request, PesantrenMutabaahController::class, 'sign', ['id' => $id]),
            url()->previous() ?: route('pondok.web.mutabaah.index', ['tanggal' => $m->tanggal->format('Y-m-d')]), 'Diparaf.');
    }

    /** Paraf semua catatan yang belum diparaf pada satu tanggal (opsional satu sesi). */
    public function signAll(Request $request)
    {
        $tgl = (string) $request->input('tanggal');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) {
            return back()->with('error', 'Tanggal tidak valid.');
        }
        $ids = MutabaahYaumiyah::ofCompany($this->cid($request))->whereDate('tanggal', $tgl)->belumParaf()
            ->when(in_array($request->input('sesi'), MutabaahYaumiyah::SEMUA_SESI, true), fn ($w) => $w->sesi((string) $request->input('sesi')))
            ->pluck('id');
        $n = 0;
        foreach ($ids as $id) {
            $n += $this->api($request, PesantrenMutabaahController::class, 'sign', ['id' => (int) $id])['ok'] ? 1 : 0;
        }

        return redirect()->route('pondok.web.mutabaah.index', ['tanggal' => $tgl])
            ->with($n ? 'success' : 'error', $n ? "{$n} catatan ngaji diparaf." : 'Tidak ada catatan yang perlu diparaf.');
    }

    /** Kartu prestasi ngaji satu santri: posisi terakhir per kitab, ringkasan per jilid, catatan per bulan. */
    public function card(Request $request, int $santriId)
    {
        $u = PondokSantriController::santri($request, $santriId);
        $cid = $this->cid($request);
        [$tahun, $bulan] = PondokAttendanceController::bulanDari($request);
        $progress = [];
        foreach (MutabaahYaumiyah::SEMUA_KITAB as $k) {
            $r = MutabaahYaumiyah::ofCompany($cid)->ofSantri($u->id)->kitab($k)->orderByDesc('tanggal')->orderByDesc('sesi')->orderByDesc('id')->first();
            $progress[$k] = $r ? ['r' => $r, 'berikutnya' => MutabaahYaumiyah::halamanBerikutnya($r)] : null;
        }

        return view('pages.pondok.mutabaah.card', [
            'u' => $u, 'bulan' => sprintf('%04d-%02d', $tahun, $bulan), 'progress' => $progress,
            'jilid' => MutabaahYaumiyah::ofCompany($cid)->ofSantri($u->id)
                ->selectRaw('kitab, jilid, count(*) as total_sesi, sum(is_lanjut) as total_lanjut, min(tanggal) as mulai, max(tanggal) as akhir')
                ->groupBy('kitab', 'jilid')->orderBy('kitab')->orderBy('jilid')->get(),
            'rows' => MutabaahYaumiyah::ofCompany($cid)->ofSantri($u->id)->bulan($bulan, $tahun)->with(['ustadz:id,name', 'penandatangan:id,name'])
                ->orderByDesc('tanggal')->orderByDesc('sesi')->get(),
        ]);
    }

    /** Rekap posisi terakhir semua santri per kitab (API yang sama dengan aplikasi). */
    public function rekap(Request $request)
    {
        $kitab = in_array($request->query('kitab'), MutabaahYaumiyah::SEMUA_KITAB, true) ? (string) $request->query('kitab') : 'iqro';
        $request->query->replace(['kitab' => $kitab]);
        $h = $this->api($request, PesantrenMutabaahController::class, 'rekap');

        return view('pages.pondok.mutabaah.rekap', ['kitab' => $kitab, 'perJilid' => $h['body']['per_jilid'] ?? [], 'rows' => $h['body']['santri'] ?? [],
            'pesan' => $h['ok'] ? null : ApiBridge::pesan($h, 'Rekap tidak bisa dimuat.')]);
    }
}
