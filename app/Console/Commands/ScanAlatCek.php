<?php

namespace App\Console\Commands;

use App\Services\CompanyScan\PeringatanAlat;
use Illuminate\Console\Command;

/** C18: periksa alat scan (offline, baterai lemah, antrean) lalu kirim peringatan. Terjadwal tiap 5 menit. */
class ScanAlatCek extends Command
{
    protected $signature = 'scan:alat-cek';

    protected $description = 'C18: peringatan alat scan QR (offline, baterai lemah, antrean menumpuk) ke HR & superadmin';

    public function handle(PeringatanAlat $peringatan): int
    {
        $h = $peringatan->periksa();
        $this->line(now()->format('Y-m-d H:i') . " diperiksa {$h['diperiksa']} | offline {$h['offline']} | online lagi {$h['online']} | baterai {$h['baterai']} | antrean {$h['antrean']}");

        return self::SUCCESS;
    }
}
