<?php

namespace App\Events\School;

use Illuminate\Foundation\Events\Dispatchable;

/** Santri tercatat keluar/masuk asrama (flag tanpa_izin / terlambat / kosong). Listener notifikasi dipasang di S4. */
class DormMovementRecorded
{
    use Dispatchable;

    public function __construct(public int $movementId, public bool $offline)
    {
    }
}
