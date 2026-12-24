<?php

namespace App\Http\Controllers\Web\Hr;

use App\Http\Controllers\Api\HrCompany\HrCompanyHolidayController;
use App\Http\Controllers\Api\HrCompany\HrCompanyLeaveController;
use App\Http\Controllers\Api\HrCompany\HrCompanyNotesController;
use App\Http\Controllers\Api\HrCompany\HrCompanyOvertimeRequestController;
use App\Http\Controllers\Api\HrCompany\HrCompanyPermissionController;
use App\Http\Controllers\Api\HrCompany\HrCompanyScheduleController;
use App\Http\Controllers\Api\HrCompany\HrCompanyShiftController;
use App\Http\Controllers\Controller;
use App\Support\Web\ApiBridge;
use Illuminate\Http\Request;

/**
 * C5: unduhan PDF berkop yang dulu hanya ada di aplikasi HP HR — dibuat oleh pembuat PDF API yang sama.
 * (Absensi, rekap, karyawan, laporan kerja, KPI, payroll & pinjaman sudah punya tombol unduh di halamannya masing-masing.)
 */
class HrDownloadController extends Controller
{
    /** jenis => [judul, keterangan, controller API, isian: bulan / tahun / status, pilihan status] */
    public const JENIS = [
        'izin' => ['Izin karyawan', 'Daftar izin per bulan / tahun', HrCompanyPermissionController::class, ['bulan', 'tahun', 'status'], ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak']],
        'cuti' => ['Cuti karyawan', 'Daftar cuti per bulan / tahun', HrCompanyLeaveController::class, ['bulan', 'tahun', 'status'], ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak']],
        'lembur' => ['Lembur', 'Pengajuan lembur satu bulan', HrCompanyOvertimeRequestController::class, ['bulan', 'tahun', 'status'], ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'canceled' => 'Dibatalkan']],
        'libur' => ['Hari libur perusahaan', 'Daftar hari libur satu tahun', HrCompanyHolidayController::class, ['tahun'], []],
        'catatan' => ['Catatan HR untuk karyawan', 'Teguran, apresiasi & catatan lain', HrCompanyNotesController::class, ['bulan', 'tahun'], []],
        'shift' => ['Daftar shift', 'Semua shift kerja & jamnya', HrCompanyShiftController::class, [], []],
        'jadwal' => ['Jadwal & agenda', 'Rapat, kegiatan & agenda perusahaan', HrCompanyScheduleController::class, ['status'], ['upcoming' => 'Akan datang', 'done' => 'Selesai', 'canceled' => 'Dibatalkan']],
    ];

    public function index()
    {
        return view('pages.hr.c5.downloads', ['jenis' => self::JENIS]);
    }

    public function get(Request $request, string $jenis)
    {
        abort_unless(isset(self::JENIS[$jenis]), 404);
        [, , $kelas, $isian, $status] = self::JENIS[$jenis];
        $d = $request->validate([
            'bulan' => 'nullable|integer|between:1,12',
            'tahun' => 'nullable|integer|between:2020,2099',
            'status' => 'nullable|in:' . implode(',', array_keys($status) ?: ['-']),
        ]);

        $q = [];
        if (in_array('bulan', $isian, true) && ! empty($d['bulan'])) {
            $q['month'] = (int) $d['bulan'];
        }
        if (in_array('tahun', $isian, true)) {
            $q['year'] = (int) ($d['tahun'] ?? now()->year);
        }
        if ($jenis === 'lembur') {
            $q['month'] ??= (int) now()->month; // API lembur wajib per bulan
        }
        if (in_array('status', $isian, true) && ! empty($d['status'])) {
            $q['status'] = $d['status'];
        }
        $request->replace($q);
        $request->query->replace($q);

        $hasil = ApiBridge::unduh(fn () => app()->call([app($kelas), 'export']));

        return is_array($hasil) ? back()->with('error', ApiBridge::pesan($hasil, 'PDF gagal dibuat.')) : $hasil;
    }
}
