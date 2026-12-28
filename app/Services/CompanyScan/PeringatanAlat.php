<?php

namespace App\Services\CompanyScan;

use App\Models\CompanyScan\ScanSetting;
use App\Models\CompanyScan\ScanStation;
use App\Models\User;
use App\Services\NotificationService;
use App\Support\CompanySettings;
use App\Support\JamKerja;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * C18: peringatan alat scan, dijalankan "php artisan scan:alat-cek" tiap 5 menit.
 *
 *   Offline        : 15 menit tanpa kabar, HANYA di jam kerja perusahaan hari itu (1 jam sebelum masuk s/d 1 jam sesudah pulang,
 *                    hari kerja saja) -> HR (bila diaktifkan) + superadmin. Online lagi -> pemberitahuan "online lagi".
 *   Baterai lemah  : alat (bukan kios) < 20% dan tidak mengisi, data baterai <= 15 menit -> HR + superadmin.
 *                    Peringatan bisa muncul lagi setelah baterai >= 30% atau sedang mengisi.
 *   Antrean        : > 50 scan tersimpan di alat -> superadmin saja. Bisa muncul lagi setelah <= 10.
 * Stasiun yang tidak menerima scan (nonaktif, scan dimatikan HR, langganan habis, alat ditarik) dan stasiun yang
 * belum pernah terhubung tidak diperiksa. Satu kejadian = satu peringatan (kolom alert_*_at).
 */
class PeringatanAlat
{
    public const OFFLINE_MENIT = 15;
    public const BATERAI_LEMAH = 20;
    public const BATERAI_PULIH = 30;
    public const ANTREAN_BANYAK = 50;
    public const ANTREAN_PULIH = 10;
    public const DATA_SEGAR_MENIT = 15;

    public function __construct(private NotificationService $notif, private ScanService $scan) {}

    /** @return array{diperiksa:int, offline:int, online:int, baterai:int, antrean:int} */
    public function periksa(): array
    {
        $hasil = ['diperiksa' => 0, 'offline' => 0, 'online' => 0, 'baterai' => 0, 'antrean' => 0];
        $sekarang = now();

        ScanStation::with('company')->where('is_active', true)->whereNotNull('last_seen_at')->orderBy('id')
            ->chunkById(200, function ($daftar) use (&$hasil, $sekarang) {
                foreach ($daftar as $st) {
                    try {
                        $this->satu($st, $sekarang, $hasil);
                    } catch (Throwable $e) {
                        Log::error('Peringatan alat scan gagal', ['station' => $st->id, 'error' => $e->getMessage()]);
                    }
                }
            });

        return $hasil;
    }

    private function satu(ScanStation $st, Carbon $sekarang, array &$hasil): void
    {
        if ($this->scan->alasanTutup($st) !== null) {
            return;
        }
        $hasil['diperiksa']++;
        $c = $st->company;
        $isi = [];

        // ---------- online / offline ----------
        $offline = $st->last_seen_at->lt($sekarang->copy()->subMinutes(self::OFFLINE_MENIT));
        if (! $offline && $st->alert_offline_at) {
            $menit = (int) $st->alert_offline_at->diffInMinutes($st->last_seen_at, true) + self::OFFLINE_MENIT;
            $this->kirim($st, true, 'scan_device.online', '✅ Alat scan online lagi',
                "Stasiun {$st->name} tersambung kembali pukul " . $st->last_seen_at->copy()->timezone(config('app.timezone'))->format('H:i') . " (sekitar {$menit} menit offline).");
            $isi['alert_offline_at'] = null;
            $hasil['online']++;
        } elseif ($offline && ! $st->alert_offline_at && $this->jamKerja($c, $sekarang)) {
            $jam = $st->last_seen_at->copy()->timezone(config('app.timezone'))->format('H:i');
            $body = $st->kind === 'device'
                ? "Stasiun {$st->name} tidak terhubung sejak pukul {$jam}. Cek listrik dan Wi-Fi alat. Scan karyawan tetap tersimpan di alat dan terkirim saat online lagi."
                : "Kios {$st->name} tidak terhubung sejak pukul {$jam}. Pastikan PC / tablet kios menyala dan tersambung internet.";
            $this->kirim($st, true, 'scan_device.offline', '⚠️ Alat scan offline', $body);
            $isi['alert_offline_at'] = $sekarang;
            $hasil['offline']++;
        }

        // ---------- baterai ----------
        $segar = $st->status_at && $st->status_at->gte($sekarang->copy()->subMinutes(self::DATA_SEGAR_MENIT));
        if ($st->kind === 'device' && $segar && $st->battery_pct !== null) {
            $lemah = $st->battery_pct < self::BATERAI_LEMAH && $st->charging !== true;
            if ($lemah && ! $st->alert_battery_at) {
                $this->kirim($st, true, 'scan_device.battery_low', '🔋 Baterai alat scan lemah',
                    "Stasiun {$st->name}: baterai {$st->battery_pct}% dan tidak sedang mengisi. Kemungkinan listrik mati; pastikan adaptor alat tersambung.");
                $isi['alert_battery_at'] = $sekarang;
                $hasil['baterai']++;
            } elseif ($st->alert_battery_at && ($st->battery_pct >= self::BATERAI_PULIH || $st->charging === true)) {
                $isi['alert_battery_at'] = null;
            }
        }

        // ---------- antrean (superadmin saja) ----------
        if ($st->kind === 'device' && $segar && $st->pending_scans !== null) {
            if ($st->pending_scans > self::ANTREAN_BANYAK && ! $st->alert_queue_at) {
                $this->kirim($st, false, 'scan_device.queue', '📦 Antrean alat scan menumpuk',
                    "Stasiun {$st->name} menyimpan {$st->pending_scans} scan yang belum terkirim ke server.");
                $isi['alert_queue_at'] = $sekarang;
                $hasil['antrean']++;
            } elseif ($st->alert_queue_at && $st->pending_scans <= self::ANTREAN_PULIH) {
                $isi['alert_queue_at'] = null;
            }
        }

        if ($isi) {
            $st->forceFill($isi)->saveQuietly();
        }
    }

    /** Jam kerja perusahaan hari ini: hari kerja, 1 jam sebelum masuk s/d 1 jam sesudah pulang (bawaan 06:00-19:00). */
    public function jamKerja($company, Carbon $waktu): bool
    {
        $lokal = $waktu->copy()->timezone(config('app.timezone'));
        $tgl = $lokal->toDateString();
        if (! in_array($lokal->dayOfWeekIso, CompanySettings::workDays($company), true)) {
            return false;
        }
        $masuk = JamKerja::waktuMasuk($company, $tgl) ?? Carbon::parse($tgl . ' 07:00:00', config('app.timezone'));
        $pulang = JamKerja::waktuPulang($company, $tgl) ?? Carbon::parse($tgl . ' 18:00:00', config('app.timezone'));
        if ($pulang->lte($masuk)) {
            $pulang->addDay();   // jam kerja melewati tengah malam
        }

        return $lokal->betweenIncluded($masuk->copy()->subHour(), $pulang->copy()->addHour());
    }

    /** Ke HR perusahaan (bila $keHr dan HR mengaktifkan) dan semua superadmin. */
    private function kirim(ScanStation $st, bool $keHr, string $jenis, string $judul, string $isi): void
    {
        $c = $st->company;
        $opsi = ['category' => 'system', 'action' => 'hr_scan_station', 'reference' => $st,
            'data' => ['station_id' => $st->id, 'company_id' => $st->company_id, 'kind' => $st->kind]];

        if ($keHr && ScanSetting::untuk((int) $st->company_id)->alert_enabled !== false) {
            $this->kirimAman($this->notif->hrOf((int) $st->company_id), $jenis, $judul, $isi, $opsi);
        }
        $this->kirimAman($this->superadmin(), $jenis, $judul, $isi . ' (' . ($c->name ?? 'perusahaan #' . $st->company_id) . ')', $opsi);
    }

    private function kirimAman(Collection $penerima, string $jenis, string $judul, string $isi, array $opsi): void
    {
        if ($penerima->isEmpty()) {
            return;
        }
        try {
            $this->notif->send($penerima, $jenis, $judul, $isi, $opsi);
        } catch (Throwable $e) {
            // mis. kotak masuk tidak menerima akun tanpa lembaga: tetap kirim push saja
            Log::warning('Peringatan alat: simpan kotak masuk gagal, kirim push saja', ['jenis' => $jenis, 'error' => $e->getMessage()]);
            $this->notif->send($penerima, $jenis, $judul, $isi, $opsi + ['store' => false]);
        }
    }

    private function superadmin(): Collection
    {
        return User::where('role', 'superadmin')->whereNull('company_id')->where('is_active', true)->get(['id', 'company_id', 'fcm_token']);
    }
}
