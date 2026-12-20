<?php

use App\Http\Controllers\Web\Hr\HrApprovalController;
use App\Http\Controllers\Web\Hr\HrAttendanceController;
use App\Http\Controllers\Web\Hr\HrDashboardController;
use Illuminate\Support\Facades\Route;

// W1: web HR company (prefix /hr, middleware tenant.web:company,hr)
Route::get('/', HrDashboardController::class)->name('company.dashboard');

// W2: data karyawan, shift & grup shift, jadwal, hari libur
require __DIR__ . '/web_hr_data.php';

// W3: payroll & pinjaman
require __DIR__ . '/web_hr_finance.php';

// W3b: laporan kerja, KPI, catatan HR
require __DIR__ . '/web_hr_reports.php';

Route::prefix('absensi')->name('hr.attendance.')->controller(HrAttendanceController::class)->group(function () {
    Route::get('/', 'daily')->name('daily');
    Route::get('/unduh', 'dailyExport')->name('daily.export');
    Route::get('/rekap', 'recap')->name('recap');
    Route::get('/rekap/unduh', 'recapExport')->name('recap.export');
    Route::get('/rekap/pdf', 'recapPdf')->name('recap.pdf');
    Route::get('/karyawan/{user}', 'employee')->whereNumber('user')->name('employee');
    Route::get('/karyawan/{user}/pdf', 'employeePdf')->whereNumber('user')->name('employee.pdf');
});

foreach (['izin' => 'hr.permissions', 'cuti' => 'hr.leaves', 'lembur' => 'hr.overtimes'] as $jenis => $nama) {
    Route::prefix($jenis)->name($nama . '.')->controller(HrApprovalController::class)->group(function () use ($jenis) {
        Route::get('/', 'index')->defaults('jenis', $jenis)->name('index');
        Route::get('/{id}', 'show')->whereNumber('id')->defaults('jenis', $jenis)->name('show');
        Route::post('/{id}/setujui', 'approve')->whereNumber('id')->defaults('jenis', $jenis)->name('approve');
        Route::post('/{id}/tolak', 'reject')->whereNumber('id')->defaults('jenis', $jenis)->name('reject');
    });
}
