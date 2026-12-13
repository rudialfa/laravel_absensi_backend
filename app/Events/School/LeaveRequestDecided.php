<?php

namespace App\Events\School;

use Illuminate\Foundation\Events\Dispatchable;

/** Izin disetujui / ditolak / dibatalkan. Listener notifikasi ke wali / pegawai dipasang di S4. */
class LeaveRequestDecided
{
    use Dispatchable;

    /**
     * @param string $kind   'siswa' atau 'pegawai'
     * @param string $status 'disetujui', 'ditolak', atau 'dibatalkan'
     */
    public function __construct(public string $kind, public int $requestId, public string $status)
    {
    }
}
