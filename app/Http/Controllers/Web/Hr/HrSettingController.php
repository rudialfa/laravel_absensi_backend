<?php

namespace App\Http\Controllers\Web\Hr;

use App\Http\Controllers\Api\HrCompany\HrCompanyAttendanceController;
use App\Http\Controllers\Api\HrCompany\HrCompanyNotificationSettingController;
use App\Http\Controllers\Api\HrCompany\HrCompanySettingController;
use App\Http\Controllers\Controller;
use App\Support\Web\ApiBridge;
use Illuminate\Http\Request;

/**
 * C5: pengaturan perusahaan di web HR — memakai controller API yang SAMA dengan aplikasi HP:
 * profil & logo (settings/company), lokasi & jam absen (attendances/settings), hari kerja & notifikasi (settings/notifications).
 */
class HrSettingController extends Controller
{
    public const ZONA = ['Asia/Jakarta' => 'WIB (Asia/Jakarta)', 'Asia/Makassar' => 'WITA (Asia/Makassar)', 'Asia/Jayapura' => 'WIT (Asia/Jayapura)'];

    public const NOTIF = [
        'checkin_reminder' => ['Pengingat absen masuk', 'Dikirim ke karyawan sebelum jam masuk'],
        'late_reminder' => ['Pengingat belum absen (terlambat)', 'Dikirim ke karyawan yang belum absen setelah jam masuk'],
        'checkout_reminder' => ['Pengingat absen pulang', 'Dikirim ke karyawan setelah jam pulang bila belum absen pulang'],
        'shift_tomorrow' => ['Info shift besok', 'Dikirim ke karyawan setiap hari pada jam yang dipilih'],
        'holiday_reminder' => ['Pengingat hari libur', 'Dikirim sehari sebelum hari libur perusahaan'],
        'hr_instant_approval' => ['Notifikasi pengajuan ke HR', 'HR langsung diberi tahu saat ada izin / cuti / lembur baru'],
        'hr_daily_digest' => ['Ringkasan harian untuk HR', 'Rekap pengajuan yang menunggu, dikirim pada jam yang dipilih'],
    ];

    private function api(string $kelas, string $metode, ?array $isi = null): array
    {
        if ($isi !== null) {
            request()->replace($isi); // hanya isian yang diizinkan diteruskan ke API (mis. jenis lembaga tidak bisa diubah dari web)
        }

        return ApiBridge::json(fn () => app()->call([app($kelas), $metode]));
    }

    private function balik(array $h, string $ok, string $gagal)
    {
        return back()->with($h['ok'] ? 'success' : 'error', $h['ok'] ? $ok : ApiBridge::pesan($h, $gagal));
    }

    // ---------------- profil & logo ----------------
    public function company(Request $request)
    {
        $data = $this->api(HrCompanySettingController::class, 'show')['body']['data'] ?? [];

        return view('pages.hr.c5.company', ['c' => (array) $data, 'zona' => self::ZONA]);
    }

    public function companyUpdate(Request $request)
    {
        $d = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'address' => 'required|string|max:500',
            'city' => 'nullable|string|max:100',
            'timezone' => 'required|in:' . implode(',', array_keys(self::ZONA)),
        ], [], ['name' => 'nama perusahaan', 'address' => 'alamat', 'city' => 'kota', 'timezone' => 'zona waktu']);

        $kota = $d['city'] ?? null;
        unset($d['city']);
        $h = $this->api(HrCompanySettingController::class, 'update', $d);
        if ($h['ok']) {
            $request->user()->company->forceFill(['city' => $kota])->save(); // kota dipakai di kop PDF
        }

        return $this->balik($h, 'Profil perusahaan disimpan.', 'Profil gagal disimpan.');
    }

    public function logo(Request $request)
    {
        $request->validate(['image' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048'], [
            'image.required' => 'Pilih file logo.', 'image.max' => 'Ukuran logo maksimal 2 MB.', 'image.mimes' => 'Logo harus JPG, PNG, atau WEBP.',
        ]);

        return $this->balik($this->api(HrCompanySettingController::class, 'uploadLogo'), 'Logo perusahaan diganti.', 'Logo gagal diunggah.');
    }

    // ---------------- lokasi & jam absen ----------------
    public function attendance()
    {
        $data = $this->api(HrCompanyAttendanceController::class, 'settings')['body']['data'] ?? [];

        return view('pages.hr.c5.attendance', ['s' => (array) $data]);
    }

    public function attendanceUpdate(Request $request)
    {
        $d = $request->validate([
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'radius_km' => 'required|numeric|min:0.01|max:50',
            'time_in' => 'required|date_format:H:i',
            'time_out' => 'required|date_format:H:i',
        ], ['latitude.required' => 'Tentukan titik kantor di peta.', 'longitude.required' => 'Tentukan titik kantor di peta.'],
            ['radius_km' => 'radius', 'time_in' => 'jam masuk', 'time_out' => 'jam pulang']);

        return $this->balik($this->api(HrCompanyAttendanceController::class, 'updateSettings', $d), 'Lokasi & jam absen disimpan.', 'Pengaturan absen gagal disimpan.');
    }

    // ---------------- hari kerja & notifikasi ----------------
    public function notifications()
    {
        $data = $this->api(HrCompanyNotificationSettingController::class, 'show')['body']['data'] ?? [];

        return view('pages.hr.c5.notifications', ['s' => (array) $data, 'label' => self::NOTIF]);
    }

    public function notificationsUpdate(Request $request)
    {
        $request->validate(['work_days' => 'required|array|min:1', 'work_days.*' => 'integer|between:1,7'],
            ['work_days.required' => 'Pilih minimal 1 hari kerja.', 'work_days.min' => 'Pilih minimal 1 hari kerja.']);

        $notif = [];
        foreach ((array) $request->input('notif', []) as $kunci => $isi) {
            if (! array_key_exists($kunci, self::NOTIF) || ! is_array($isi)) {
                continue;
            }
            $notif[$kunci] = ['enabled' => ! empty($isi['enabled'])];
            foreach (['minutes_before', 'minutes_after', 'time'] as $k) {
                if (array_key_exists($k, $isi) && $isi[$k] !== null && $isi[$k] !== '') {
                    $notif[$kunci][$k] = $isi[$k];
                }
            }
        }
        $hari = array_values(array_unique(array_map('intval', (array) $request->input('work_days'))));
        sort($hari);

        return $this->balik($this->api(HrCompanyNotificationSettingController::class, 'update', ['work_days' => $hari, 'notification' => $notif]),
            'Hari kerja & notifikasi disimpan.', 'Pengaturan gagal disimpan.');
    }

    public function notificationsReset()
    {
        return $this->balik($this->api(HrCompanyNotificationSettingController::class, 'reset', []), 'Hari kerja & notifikasi dikembalikan ke bawaan.', 'Gagal mengembalikan bawaan.');
    }
}
