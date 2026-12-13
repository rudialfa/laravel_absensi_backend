<?php

namespace App\Events\School;

use Illuminate\Foundation\Events\Dispatchable;

/** Pengajuan izin baru (menunggu keputusan). Listener notifikasi ke penyetuju dipasang di S4. */
class LeaveRequestSubmitted
{
    use Dispatchable;

    /** @param string $kind 'siswa' atau 'pegawai' */
    public function __construct(public string $kind, public int $requestId)
    {
    }
}
