<?php

namespace App\Events\School;

use Illuminate\Foundation\Events\Dispatchable;

/** Izin keluar/pulang disetujui, ditolak, atau dibatalkan. Listener notifikasi dipasang di S4. */
class BoardingLeaveDecided
{
    use Dispatchable;

    public function __construct(public int $leaveId, public string $status)
    {
    }
}
