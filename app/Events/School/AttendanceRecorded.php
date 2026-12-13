<?php

namespace App\Events\School;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Dikirim setiap tap berhasil mencatat absen masuk/pulang.
 * Tahap S4 memasang listener untuk notifikasi FCM ke wali murid.
 */
class AttendanceRecorded
{
    use Dispatchable;

    /**
     * @param string $kind    'siswa' atau 'pegawai'
     * @param int    $attendanceId id di student_attendances / staff_attendances
     * @param string $type    'masuk' atau 'pulang'
     */
    public function __construct(
        public string $kind,
        public int $attendanceId,
        public string $type,
        public bool $offline,
    ) {
    }
}
