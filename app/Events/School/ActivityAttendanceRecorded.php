<?php

namespace App\Events\School;

use Illuminate\Foundation\Events\Dispatchable;

/** Siswa tercatat hadir di kegiatan (dari tap kartu). Listener notifikasi dipasang di S4. */
class ActivityAttendanceRecorded
{
    use Dispatchable;

    public function __construct(public int $attendanceId, public bool $offline)
    {
    }
}
