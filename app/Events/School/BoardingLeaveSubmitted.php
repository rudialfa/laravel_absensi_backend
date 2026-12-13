<?php

namespace App\Events\School;

use Illuminate\Foundation\Events\Dispatchable;

/** Pengajuan izin keluar/pulang baru (menunggu keputusan). Listener notifikasi dipasang di S4. */
class BoardingLeaveSubmitted
{
    use Dispatchable;

    public function __construct(public int $leaveId)
    {
    }
}
