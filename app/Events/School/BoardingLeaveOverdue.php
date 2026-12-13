<?php

namespace App\Events\School;

use Illuminate\Foundation\Events\Dispatchable;

/** Santri belum kembali padahal batas waktu izinnya sudah lewat. Listener notifikasi dipasang di S4. */
class BoardingLeaveOverdue
{
    use Dispatchable;

    public function __construct(public int $leaveId)
    {
    }
}
