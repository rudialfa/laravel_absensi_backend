<?php

namespace App\Http\Controllers\Web\Wali;

use App\Http\Controllers\Api\School\Wali\WaliAnnouncementController;
use App\Http\Controllers\Api\School\Wali\WaliAuthController;
use App\Http\Controllers\Api\School\Wali\WaliChildController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Karyawan\Concerns\PanggilApi;
use App\Models\School\BoardingLeave;
use App\Models\School\StudentLeaveRequest;
use App\Services\School\GuardianAccountService;
use App\Support\Web\ApiBridge;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;

/**
 * C11: web wali murid — semua data & aturan lewat API wali yang SAMA dengan aplikasi HP (/api/wali/v1):
 *   anak saya (absen hari ini), kehadiran per bulan, poin, izin sekolah & izin asrama (ajukan / batalkan),
 *   pengumuman (tandai dibaca), akun (ganti password, keluarkan semua HP).
 * Anak yang bukan milik akun ini -> 404; sekolah anak yang langganannya habis -> pesan terkunci (per anak).
 */
class WaliWebController extends Controller
{
    use PanggilApi;

    public function __construct(private GuardianAccountService $akun) {}

    public function home(Request $request)
    {
        $anak = $this->akun->daftarAnak($request->user())->map(function (array $a) {
            $a['hari_ini'] = $a['locked'] ? null : ($this->panggil(WaliChildController::class, 'today', [], ['studentId' => $a['id']])['body']['data'] ?? null);

            return $a;
        })->all();
        $p = $this->panggil(WaliAnnouncementController::class, 'index')['body']['data'] ?? [];

        return view('pages.wali.home', ['anak' => $anak, 'pengumuman' => array_slice($p['items'] ?? [], 0, 3), 'belumDibaca' => (int) ($p['unread'] ?? 0)]);
    }

    public function anak(Request $request, int $studentId)
    {
        $a = $this->satuAnak($request, $studentId);
        $bulan = $this->bulan($request);
        $hariIni = $this->panggil(WaliChildController::class, 'today', [], ['studentId' => $studentId]);
        $rekap = $hariIni['ok'] ? $this->panggil(WaliChildController::class, 'attendance', ['month' => $bulan->format('Y-m')], ['studentId' => $studentId]) : $hariIni;

        return view('pages.wali.anak', ['a' => $a, 'bulan' => $bulan, 'kunci' => $this->kunci($rekap),
            'hariIni' => $hariIni['body']['data'] ?? null, 'rekap' => $rekap['body']['data'] ?? []]);
    }

    public function poin(Request $request, int $studentId)
    {
        $a = $this->satuAnak($request, $studentId);
        $h = $this->panggil(WaliChildController::class, 'points', [], ['studentId' => $studentId]);

        return view('pages.wali.poin', ['a' => $a, 'kunci' => $this->kunci($h), 'poin' => $h['body']['data'] ?? []]);
    }

    // ---------------- izin sekolah ----------------
    public function izin(Request $request, int $studentId)
    {
        $a = $this->satuAnak($request, $studentId);
        $h = $this->panggil(WaliChildController::class, 'leaves', [], ['studentId' => $studentId]);

        return view('pages.wali.izin', ['a' => $a, 'kunci' => $this->kunci($h), 'isi' => $h['body']['data'] ?? [], 'jenis' => StudentLeaveRequest::TYPES]);
    }

    public function izinStore(Request $request, int $studentId)
    {
        $this->satuAnak($request, $studentId);
        $isi = $this->isi($request->only(['type', 'start_date', 'end_date', 'reason']));
        if (! empty($isi['start_date']) && empty($isi['end_date'])) {
            $isi['end_date'] = $isi['start_date']; // tanggal selesai kosong = 1 hari
        }

        return $this->hasil($this->panggil(WaliChildController::class, 'submitLeave', $isi, ['studentId' => $studentId]),
            'wali.web.child.leaves', 'Izin terkirim, menunggu persetujuan sekolah.', [$studentId]);
    }

    public function izinBatal(Request $request, int $studentId, int $id)
    {
        $this->satuAnak($request, $studentId);

        return $this->hasil($this->panggil(WaliChildController::class, 'cancelLeave', [], ['studentId' => $studentId, 'id' => $id]),
            'wali.web.child.leaves', 'Izin dibatalkan.', [$studentId]);
    }

    // ---------------- izin asrama ----------------
    public function asrama(Request $request, int $studentId)
    {
        $a = $this->satuAnak($request, $studentId);
        $h = $this->panggil(WaliChildController::class, 'boardingLeaves', [], ['studentId' => $studentId]);

        return view('pages.wali.asrama', ['a' => $a, 'kunci' => $this->kunci($h), 'isi' => $h['body']['data'] ?? [], 'jenis' => BoardingLeave::TYPES]);
    }

    public function asramaStore(Request $request, int $studentId)
    {
        $this->satuAnak($request, $studentId);
        $isi = $this->isi($request->only(['type', 'reason', 'pickup_name']));
        foreach (['depart_at', 'return_due_at'] as $k) {
            $v = (string) $request->input($k);
            if ($v !== '') {
                $isi[$k] = str_replace('T', ' ', substr($v, 0, 16)); // <input type="datetime-local"> -> "Y-m-d H:i"
            }
        }

        return $this->hasil($this->panggil(WaliChildController::class, 'submitBoardingLeave', $isi, ['studentId' => $studentId]),
            'wali.web.child.boarding', 'Izin asrama terkirim, menunggu persetujuan.', [$studentId]);
    }

    public function asramaBatal(Request $request, int $studentId, int $id)
    {
        $this->satuAnak($request, $studentId);

        return $this->hasil($this->panggil(WaliChildController::class, 'cancelBoardingLeave', [], ['studentId' => $studentId, 'id' => $id]),
            'wali.web.child.boarding', 'Izin asrama dibatalkan.', [$studentId]);
    }

    // ---------------- pengumuman & akun ----------------
    public function pengumuman()
    {
        $p = $this->panggil(WaliAnnouncementController::class, 'index')['body']['data'] ?? [];

        return view('pages.wali.pengumuman', ['isi' => $p['items'] ?? [], 'belumDibaca' => (int) ($p['unread'] ?? 0)]);
    }

    public function pengumumanBaca(int $id)
    {
        return $this->hasil($this->panggil(WaliAnnouncementController::class, 'read', [], ['id' => $id]), 'wali.web.announcements', 'Ditandai sudah dibaca.');
    }

    public function akunSaya(Request $request)
    {
        return view('pages.wali.akun', ['u' => $request->user(), 'anak' => $this->akun->daftarAnak($request->user())->all(),
            'sesiHp' => $request->user()->tokens()->count()]);
    }

    public function password(Request $request)
    {
        $request->validate([
            'current_password' => ['required', 'string'],
            'password'         => ['required', 'string', 'min:8', 'max:100', 'confirmed'],
        ], [
            'current_password.required' => 'Password lama wajib diisi.',
            'password.required'          => 'Password baru wajib diisi.',
            'password.min'               => 'Password baru minimal 8 karakter.',
            'password.confirmed'         => 'Ulangi password baru tidak sama.',
        ]);
        $h = $this->panggil(WaliAuthController::class, 'password', [
            'current_password'      => (string) $request->input('current_password'),
            'password'              => (string) $request->input('password'),
            'password_confirmation' => (string) $request->input('password_confirmation'),
            'logout_other_devices'  => $request->boolean('logout_other_devices'),
        ]);
        if ($h['ok']) {
            $n = (int) ($h['body']['data']['other_sessions_closed'] ?? 0);
            $h['body']['message'] = 'Password berhasil diganti.' . ($n ? " {$n} sesi aplikasi HP dikeluarkan." : '');
        }

        return $this->hasil($h, 'wali.web.account', 'Password berhasil diganti.');
    }

    // =================================================================

    /**
     * Panggil API wali. Galat aturan (DomainException / InvalidArgumentException) jadi pesan seperti di aplikasi;
     * anak / data yang bukan milik akun ini -> 404.
     */
    private function panggil(string $kelas, string $metode, array $isi = [], array $arg = []): array
    {
        try {
            return $this->api($kelas, $metode, $isi, $arg);
        } catch (ModelNotFoundException) {
            abort(404);
        } catch (\DomainException|\InvalidArgumentException $e) {
            return ['ok' => false, 'code' => 422, 'body' => ['message' => $e->getMessage()]];
        }
    }

    /** Anak milik akun ini (selain itu 404), dari daftar anak API. */
    private function satuAnak(Request $request, int $studentId): array
    {
        $a = $this->akun->daftarAnak($request->user())->firstWhere('id', $studentId);
        abort_unless($a, 404);

        return $a;
    }

    /** Pesan sekolah terkunci (402 langganan habis / 403 sekolah nonaktif), atau null. */
    private function kunci(array $h): ?string
    {
        return in_array($h['code'] ?? 0, [402, 403], true) ? ApiBridge::pesan($h, 'Layanan sekolah sedang terkunci.') : null;
    }

    private function bulan(Request $r): Carbon
    {
        $b = preg_match('/^\d{4}-\d{2}$/', (string) $r->query('bulan')) ? Carbon::parse($r->query('bulan') . '-01') : now()->startOfMonth();

        return $b->greaterThan(now()) ? now()->startOfMonth() : $b;
    }

    private function hasil(array $h, string $route, string $ok, array $param = [])
    {
        abort_if(($h['code'] ?? 0) === 404, 404);
        if ($h['ok']) {
            return redirect()->route($route, $param)->with('success', ApiBridge::pesan($h, $ok));
        }
        $e = $h['body']['errors'] ?? null;
        $pesan = is_array($e) && $e ? (string) (is_array($p = reset($e)) ? reset($p) : $p) : ApiBridge::pesan($h, 'Permintaan tidak bisa diproses.');

        return redirect()->route($route, $param)->withInput()->with('error', $pesan);
    }
}
