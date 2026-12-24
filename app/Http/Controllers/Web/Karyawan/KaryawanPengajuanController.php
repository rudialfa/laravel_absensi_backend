<?php

namespace App\Http\Controllers\Web\Karyawan;

use App\Http\Controllers\Api\Employee\EmployeeLeaveController;
use App\Http\Controllers\Api\Employee\EmployeeOvertimeRequestController;
use App\Http\Controllers\Api\Employee\EmployeePermissionController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Karyawan\Concerns\PanggilApi;
use App\Models\Leaves;
use App\Models\Permission;
use Illuminate\Http\Request;

/** C8: izin, cuti & lembur karyawan di web — diajukan / dibatalkan lewat API yang sama dengan aplikasi HP (notifikasi ke HR ikut). */
class KaryawanPengajuanController extends Controller
{
    use PanggilApi;

    public const STATUS = ['pending' => 'Menunggu HR', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'canceled' => 'Dibatalkan'];

    public const CUTI = ['annual' => 'Cuti tahunan', 'sick' => 'Sakit', 'maternity' => 'Cuti melahirkan', 'paternity' => 'Cuti ayah', 'marriage' => 'Cuti menikah',
        'bereavement' => 'Cuti duka', 'unpaid' => 'Cuti tanpa gaji', 'special' => 'Cuti khusus', 'other' => 'Lainnya'];

    private function saring(Request $r, array $boleh): array
    {
        $s = (string) $r->query('status');

        return $this->isi(['status' => in_array($s, $boleh, true) ? $s : null, 'page' => max(1, (int) $r->query('page', 1))]);
    }

    // ---------------- IZIN ----------------
    public function izin(Request $request)
    {
        $pg = $this->api(EmployeePermissionController::class, 'index', $this->saring($request, ['pending', 'approved', 'rejected']))['body']['data'] ?? [];

        return view('pages.karyawan.c8.izin', ['isi' => $pg['data'] ?? [], 'hal' => $this->hal($pg), 'jenis' => Permission::TYPE_LABELS]);
    }

    public function izinStore(Request $request)
    {
        $d = $request->only(['type', 'date_permission', 'end_date', 'start_time', 'end_time', 'reason']);
        $t = (string) ($d['type'] ?? '');
        if (! in_array($t, [Permission::TYPE_TIDAK_MASUK, Permission::TYPE_DINAS_LUAR], true)) {
            unset($d['end_date']);
        }
        if (! in_array($t, [Permission::TYPE_PULANG_CEPAT, Permission::TYPE_KELUAR_KANTOR], true)) {
            unset($d['start_time']);
        }
        if (! in_array($t, [Permission::TYPE_DATANG_TERLAMBAT, Permission::TYPE_KELUAR_KANTOR], true)) {
            unset($d['end_time']);
        }

        return $this->selesai($this->api(EmployeePermissionController::class, 'store', $this->isi($d)), 'karyawan.izin', 'Izin diajukan.');
    }

    public function izinCancel(int $id)
    {
        return $this->selesai($this->api(EmployeePermissionController::class, 'cancel', [], ['id' => $id]), 'karyawan.izin', 'Izin dibatalkan.');
    }

    // ---------------- CUTI ----------------
    public function cuti(Request $request)
    {
        $pg = $this->api(EmployeeLeaveController::class, 'index', $this->saring($request, array_keys(self::STATUS)) + ['per_page' => 15])['body']['data'] ?? [];
        $jenis = [];
        foreach (Leaves::TYPES as $k) {
            $jenis[$k] = self::CUTI[$k] ?? ucfirst(str_replace('_', ' ', $k));
        }

        return view('pages.karyawan.c8.cuti', ['isi' => $pg['data'] ?? [], 'hal' => $this->hal($pg), 'jenis' => $jenis]);
    }

    public function cutiStore(Request $request)
    {
        $d = $this->isi($request->only(['start_date', 'end_date', 'type', 'reason']));

        return $this->selesai($this->api(EmployeeLeaveController::class, 'store', $d), 'karyawan.cuti', 'Cuti diajukan.');
    }

    public function cutiCancel(int $id)
    {
        return $this->selesai($this->api(EmployeeLeaveController::class, 'cancel', [], ['id' => $id]), 'karyawan.cuti', 'Cuti dibatalkan.');
    }

    // ---------------- LEMBUR ----------------
    public function lembur(Request $request)
    {
        $pg = $this->api(EmployeeOvertimeRequestController::class, 'index', $this->saring($request, array_keys(self::STATUS)) + ['per_page' => 15])['body']['data'] ?? [];

        return view('pages.karyawan.c8.lembur', ['isi' => $pg['data'] ?? [], 'hal' => $this->hal($pg)]);
    }

    public function lemburStore(Request $request)
    {
        $d = $this->isi($request->only(['date', 'start_time', 'end_time', 'reason']));

        return $this->selesai($this->api(EmployeeOvertimeRequestController::class, 'store', $d), 'karyawan.lembur', 'Lembur diajukan.');
    }

    public function lemburCancel(int $id)
    {
        return $this->selesai($this->api(EmployeeOvertimeRequestController::class, 'cancel', [], ['id' => $id]), 'karyawan.lembur', 'Lembur dibatalkan.');
    }
}
