<?php

namespace App\Console\Commands;

use App\Events\School\BoardingLeaveDecided;
use App\Events\School\BoardingLeaveOverdue;
use App\Events\School\BoardingLeaveSubmitted;
use App\Events\School\DormMovementRecorded;
use App\Models\School\BoardingLeave;
use App\Models\School\DormMovement;
use App\Models\School\DormResident;
use App\Models\School\DormRoom;
use App\Models\School\Dormitory;
use App\Models\School\Guardian;
use App\Models\School\SchoolDevice;
use App\Models\School\SchoolUnit;
use App\Models\School\Student;
use App\Models\User;
use App\Services\School\BoardingService;
use App\Services\School\DeviceService;
use App\Services\School\DormitoryService;
use App\Services\School\GuardianActivationService;
use App\Services\School\RfidCardService;
use App\Services\School\TapProcessor;
use App\Support\SchoolContext;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tahap S5b: uji asrama (penghuni, izin keluar/pulang, keluar-masuk asrama, perangkat mode asrama).
 *
 *   php artisan school:test-s5b        (target: "Gagal: 0")
 *   php artisan school:test-s5b -v     (tampilkan juga kode hasil tiap tap)
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN.
 */
class SchoolTestS5b extends Command
{
    protected $signature = 'school:test-s5b';

    protected $description = 'Tahap S5b: uji asrama, izin keluar/pulang, dan perangkat mode asrama (data uji otomatis dibatalkan)';

    private const TZ = 'Asia/Jakarta';

    private const TABEL = [
        'dormitories'     => ['company_id', 'school_unit_id', 'name', 'gender', 'supervisor_user_id', 'curfew_time', 'is_active'],
        'dorm_rooms'      => ['company_id', 'dormitory_id', 'name', 'capacity', 'is_active'],
        'dorm_residents'  => ['company_id', 'student_id', 'dormitory_id', 'dorm_room_id', 'start_date', 'end_date'],
        'boarding_leaves' => ['company_id', 'student_id', 'dormitory_id', 'type', 'reason', 'depart_at', 'return_due_at', 'status', 'submitted_by', 'submitted_as', 'guardian_id', 'decided_by', 'out_at', 'in_at', 'late_minutes', 'overdue_notified_at'],
        'dorm_movements'  => ['company_id', 'student_id', 'dormitory_id', 'direction', 'moved_at', 'device_id', 'is_offline', 'source', 'boarding_leave_id', 'flag', 'late_minutes', 'recorded_by'],
    ];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<string, int> */
    private array $peristiwa = ['diajukan' => 0, 'diputuskan' => 0, 'lewat_batas' => 0, 'gerak' => 0];

    private TapProcessor $tap;

    public function handle(): int
    {
        $this->info('=== Uji tahap S5b: asrama, izin keluar/pulang, perangkat mode asrama ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur tabel --</comment>');
        if (!$this->cekTabel()) {
            return $this->ringkasan();
        }

        $sebelum = $this->hitungData();
        Event::listen(BoardingLeaveSubmitted::class, function () { $this->peristiwa['diajukan']++; });
        Event::listen(BoardingLeaveDecided::class, function () { $this->peristiwa['diputuskan']++; });
        Event::listen(BoardingLeaveOverdue::class, function () { $this->peristiwa['lewat_batas']++; });
        Event::listen(DormMovementRecorded::class, function () { $this->peristiwa['gerak']++; });
        $this->tap = app(TapProcessor::class);

        DB::beginTransaction();
        try {
            $this->skenario();
        } catch (Throwable $e) {
            $this->gagal++;
            $this->error('ERROR tak terduga: ' . $e->getMessage());
            $this->line('       ' . $e->getFile() . ':' . $e->getLine());
        } finally {
            DB::rollBack();
            SchoolContext::clear();
            Carbon::setTestNow();
        }

        $this->newLine();
        $this->line('<comment>-- Pembersihan --</comment>');
        $sesudah = $this->hitungData();
        $beda = array_filter(array_keys($sebelum), fn ($t) => $sebelum[$t] !== $sesudah[$t]);
        $this->cek(!$beda, 'Database kembali persis seperti sebelum uji', implode(', ', array_map(fn ($t) => "{$t}: {$sebelum[$t]} -> {$sesudah[$t]}", $beda)));

        return $this->ringkasan();
    }

    // =================================================================
    // SKENARIO
    // =================================================================
    private function skenario(): void
    {
        $this->jam('2026-12-14 08:00');
        $asramaSvc = app(DormitoryService::class);
        $izinSvc   = app(BoardingService::class);

        // ---------- Data dasar ----------
        $a = $this->buatLembaga('UJI S5b Pondok A');
        $b = $this->buatLembaga('UJI S5b Pondok B');

        SchoolContext::set($a);
        $unit = SchoolUnit::create(['name' => 'SMP Pondok Uji S5b', 'jenjang' => 'smp', 'timezone' => self::TZ, 'school_days' => '1,2,3,4,5']);

        $s = [];
        foreach ([1 => 'L', 2 => 'L', 3 => 'P', 4 => 'L', 5 => 'L'] as $n => $jk) {
            $s[$n] = Student::create(['school_unit_id' => $unit->id, 'nis' => "S5B-00{$n}", 'name' => "Santri {$n}", 'gender' => $jk])->fresh();
        }

        $admin    = $this->buatUser($a, 'admin', 'Admin Uji S5b');
        $musyrif  = $this->buatUser($a, 'musyrif', 'Musyrif Uji S5b');
        $guru     = $this->buatUser($a, 'guru', 'Guru Uji S5b');
        $pengasuh = $this->buatUser($a, 'staf', 'Pengasuh Asrama Putra');

        $aktivasi = app(GuardianActivationService::class);
        $dataWali = Guardian::create(['name' => 'Ayah Santri 1', 'phone' => '081355550001']);
        $dataWali->linkStudent($s[1], 'ayah', true);
        $wali = $aktivasi->activate('081355550001', $aktivasi->issueCode($dataWali));
        SchoolContext::set($a);

        $rfid = app(RfidCardService::class);
        foreach ($s as $n => $siswa) {
            $rfid->assign($siswa, "E500000{$n}");
        }
        $rfid->assign($musyrif, 'E5000099');

        $perangkat = app(DeviceService::class);
        [$pintu]   = $perangkat->create(['name' => 'Gerbang Pondok', 'mode' => 'asrama']);
        [$gerbang] = $perangkat->create(['name' => 'Gerbang Sekolah', 'mode' => 'gerbang', 'school_unit_id' => $unit->id]);

        // ---------- 1. Asrama & penghuni ----------
        $this->newLine();
        $this->line('<comment>-- 1. Asrama & penghuni --</comment>');
        $putra = Dormitory::create(['name' => 'Asrama Putra Uji', 'gender' => 'L', 'supervisor_user_id' => $pengasuh->id])->fresh();
        $putri = Dormitory::create(['name' => 'Asrama Putri Uji', 'gender' => 'P', 'curfew_time' => '20:30'])->fresh();
        $a101  = DormRoom::create(['dormitory_id' => $putra->id, 'name' => 'A101', 'capacity' => 2]);
        $a102  = DormRoom::create(['dormitory_id' => $putra->id, 'name' => 'A102']);
        $p201  = DormRoom::create(['dormitory_id' => $putri->id, 'name' => 'P201', 'capacity' => 4]);

        $this->cek($putra->gender === 'L' && $putra->curfew_time === '21:00:00' && $putra->is_active === true && $putri->curfew_time === '20:30:00',
            '1.1 Asrama dibuat: putra jam malam bawaan 21:00, putri 20:30 (dirapikan)');
        $this->harusGagal(fn () => Dormitory::create(['name' => 'X', 'gender' => 'X']), 'Jenis asrama', '1.2 Jenis asrama selain L/P/campur ditolak');
        $this->harusGagal(fn () => DormRoom::create(['dormitory_id' => $putra->id, 'name' => 'A999', 'capacity' => 0]), 'Kapasitas', '1.3 Kapasitas kamar 0 ditolak');

        $asramaSvc->assign($s[1], $putra, $a101, '2026-07-13');
        $kini = $asramaSvc->current($s[1]);
        $this->cek($kini && (int) $kini->dormitory_id === $putra->id && (int) $kini->dorm_room_id === $a101->id && $s[1]->fresh()->is_boarding === true,
            '1.4 Santri 1 ditempatkan di Asrama Putra kamar A101, otomatis ditandai mukim');
        $this->harusGagal(fn () => $asramaSvc->assign($s[3], $putra, null, '2026-07-13'), 'khusus putra', '1.5 Santri putri tidak bisa ditempatkan di asrama putra');
        $this->harusGagal(fn () => $asramaSvc->assign($s[1], $putra, $p201), 'bukan bagian', '1.6 Kamar dari asrama lain ditolak');
        $asramaSvc->assign($s[2], $putra, $a101, '2026-07-13');
        $this->harusGagal(fn () => $asramaSvc->assign($s[5], $putra, $a101, '2026-07-13'), 'penuh', '1.7 Kamar A101 (kapasitas 2) sudah penuh');

        $asramaSvc->assign($s[2], $putra, $a102, '2026-08-01');
        $riwayat = DormResident::where('student_id', $s[2]->id)->orderBy('id')->get();
        $this->cek($riwayat->count() === 2 && $riwayat[0]->end_date?->toDateString() === '2026-08-01' && $riwayat[1]->end_date === null && (int) $riwayat[1]->dorm_room_id === $a102->id,
            '1.8 Pindah kamar: masa tinggal lama ditutup, hanya satu yang aktif, riwayat tetap ada');

        $asramaSvc->assign($s[5], $putra, $a101, '2026-08-01');
        $asramaSvc->release($s[5], '2026-12-01');
        $this->cek($asramaSvc->current($s[5]) === null && $s[5]->fresh()->is_boarding === false, '1.9 Santri keluar asrama: tidak ada masa tinggal aktif, tanda mukim dilepas');
        $asramaSvc->assign($s[3], $putri, $p201, '2026-07-13');

        $asramaB = SchoolContext::run($b, fn () => Dormitory::create(['name' => 'Asrama Pondok B']));
        $this->harusGagal(fn () => $asramaSvc->assign($s[1], $asramaB), 'bukan milik lembaga', '1.10 Asrama milik lembaga lain ditolak');

        // ---------- 2. Izin keluar / pulang ----------
        $this->newLine();
        $this->line('<comment>-- 2. Izin keluar / pulang --</comment>');
        $izin1 = $izinSvc->submit($wali, $s[1], 'pulang', '2026-12-18 14:00', '2026-12-20 17:00', 'Acara keluarga', 'Bapak');
        $this->cek($izin1->status === 'menunggu' && $izin1->submitted_as === 'wali' && (int) $izin1->guardian_id === $dataWali->id
            && (int) $izin1->dormitory_id === $putra->id && $this->peristiwa['diajukan'] === 1,
            '2.1 Wali mengajukan izin pulang Jumat 14:00 - Minggu 17:00 -> menunggu, peristiwa terkirim');
        $this->harusGagal(fn () => $izinSvc->submit($wali, $s[2], 'keluar', '2026-12-15 10:00', '2026-12-15 12:00', 'X'), 'bukan anak', '2.2 Wali tidak bisa mengajukan untuk anak orang lain');
        $this->harusGagal(fn () => $izinSvc->decide($guru, $izin1, true), 'tidak berhak', '2.3 Guru biasa tidak bisa memutuskan izin asrama');
        $izin1 = $izinSvc->decide($pengasuh, $izin1, true, 'Hati-hati di jalan');
        $this->cek($izin1->status === 'disetujui' && (int) $izin1->decided_by === $pengasuh->id && $this->peristiwa['diputuskan'] === 1,
            '2.4 Pengasuh asrama putra menyetujui');
        $this->harusGagal(fn () => $izinSvc->decide($musyrif, $izin1, false), 'sudah diputuskan', '2.5 Izin yang sudah diputuskan tidak bisa diputuskan lagi');
        $this->harusGagal(fn () => $izinSvc->submit($musyrif, $s[2], 'keluar', '2026-12-15 12:00', '2026-12-15 10:00', 'X'), 'Waktu kembali', '2.6 Waktu kembali sebelum berangkat ditolak');
        $this->harusGagal(fn () => $izinSvc->submit($musyrif, $s[1], 'keluar', '2026-12-19 08:00', '2026-12-19 10:00', 'X'), 'bertabrakan', '2.7 Izin yang bertabrakan ditolak');
        $this->harusGagal(fn () => $izinSvc->submit($musyrif, $s[4], 'keluar', '2026-12-15 10:00', '2026-12-15 12:00', 'X'), 'bukan penghuni', '2.8 Santri yang tidak mukim tidak bisa diberi izin asrama');
        $this->harusGagal(fn () => $izinSvc->submit($musyrif, $s[2], 'jalan', '2026-12-15 10:00', '2026-12-15 12:00', 'X'), 'Jenis izin', '2.9 Jenis selain keluar/pulang ditolak');

        $izin2 = $izinSvc->submit($musyrif, $s[2], 'keluar', '2026-12-15 16:00', '2026-12-15 18:00', 'Beli kitab');
        $this->cek($izin2->status === 'disetujui' && (int) $izin2->decided_by === $musyrif->id, '2.10 Musyrif mencatat izin keluar -> langsung disetujui');

        $izin3 = $izinSvc->submit($wali, $s[1], 'pulang', '2026-12-25 08:00', '2026-12-26 17:00', 'Libur');
        $izin3 = $izinSvc->cancel($wali, $izin3, 'Tidak jadi');
        $this->cek($izin3->status === 'dibatalkan' && (int) $izin3->cancelled_by === $wali->id, '2.11 Wali membatalkan pengajuannya yang masih menunggu');
        $this->harusGagal(fn () => $izinSvc->cancel($wali, $izin1), 'sudah disetujui', '2.12 Wali tidak bisa membatalkan izin yang sudah disetujui');

        $izin4 = $izinSvc->submit($guru, $s[3], 'keluar', '2026-12-16 15:00', '2026-12-16 16:00', 'Ke dokter gigi');
        $menunggu = $izin4->status;
        $izin4 = $izinSvc->decide($admin, $izin4, false, 'Dokter datang ke pondok');
        $this->cek($menunggu === 'menunggu' && $izin4->status === 'ditolak', '2.13 Dicatat guru -> menunggu; admin menolak');

        // ---------- 3. Tap di perangkat asrama ----------
        $this->newLine();
        $this->line('<comment>-- 3. Tap di perangkat asrama --</comment>');
        $h = $this->online($pintu, 'E5000002', '2026-12-15 16:05');
        $izin2->refresh();
        $this->cek($h['code'] === 'KELUAR' && ($h['leave_id'] ?? 0) === $izin2->id && !isset($h['flag']) && $izin2->status === 'keluar' && $izin2->out_at !== null,
            '3.1 Selasa 16:05 santri 2 keluar memakai izin -> KELUAR, izin berstatus keluar', $this->ringkas($h));
        $h = $this->online($pintu, 'E5000002', '2026-12-15 16:05:30');
        $this->cek($h['code'] === 'TAP_GANDA' && DormMovement::where('student_id', $s[2]->id)->count() === 1, '3.2 Tap ulang 30 detik kemudian -> TAP_GANDA, tidak tercatat', $this->ringkas($h));
        $h = $this->online($pintu, 'E5000002', '2026-12-15 17:50');
        $izin2->refresh();
        $this->cek($h['code'] === 'KEMBALI' && $izin2->status === 'selesai' && $izin2->late_minutes === 0, '3.3 Kembali 17:50 (batas 18:00) -> KEMBALI, izin selesai', $this->ringkas($h));

        $h = $this->online($pintu, 'E5000001', '2026-12-16 10:00');
        $this->cek($h['code'] === 'KELUAR_TANPA_IZIN' && ($h['flag'] ?? '') === 'tanpa_izin', '3.4 Rabu 10:00 santri 1 keluar tanpa izin -> TETAP dicatat, ditandai tanpa_izin', $this->ringkas($h));
        $h = $this->online($pintu, 'E5000001', '2026-12-16 21:30');
        $this->cek($h['code'] === 'KEMBALI_TERLAMBAT' && ($h['flag'] ?? '') === 'terlambat' && ($h['late_minutes'] ?? 0) === 30,
            '3.5 Kembali 21:30 (jam malam 21:00) -> terlambat 30 menit', $this->ringkas($h));

        $h = $this->online($pintu, 'E5000001', '2026-12-18 13:30');
        $izin1->refresh();
        $this->cek($h['code'] === 'KELUAR' && ($h['leave_id'] ?? 0) === $izin1->id && $izin1->status === 'keluar',
            '3.6 Jumat 13:30 (izin mulai 14:00, boleh 60 menit lebih awal) -> KELUAR memakai izin pulang', $this->ringkas($h));
        $diLuar = array_map('intval', $izinSvc->outsideNow($a)->pluck('student_id')->all());
        $this->cek($diLuar === [$s[1]->id], '3.7 Daftar santri yang sedang di luar asrama = santri 1', 'di luar: ' . json_encode($diLuar));
        $h = $this->online($pintu, 'E5000001', '2026-12-20 18:15');
        $izin1->refresh();
        $this->cek($h['code'] === 'KEMBALI_TERLAMBAT' && ($h['late_minutes'] ?? 0) === 75 && $izin1->status === 'selesai' && $izin1->late_minutes === 75,
            '3.8 Minggu 18:15 (batas 17:00) -> terlambat 75 menit, izin selesai', $this->ringkas($h));

        $this->online($pintu, 'E5000003', '2026-12-17 20:00');
        $h = $this->online($pintu, 'E5000003', '2026-12-17 20:45');
        $this->cek($h['code'] === 'KEMBALI_TERLAMBAT' && ($h['late_minutes'] ?? 0) === 15, '3.9 Asrama putri memakai jam malamnya sendiri (20:30) -> terlambat 15 menit', $this->ringkas($h));

        $h1 = $this->online($pintu, 'E5000004', '2026-12-17 10:00');
        $h2 = $this->online($pintu, 'E5000099', '2026-12-17 10:01');
        $this->cek($h1['code'] === 'BUKAN_PENGHUNI' && $h2['code'] === 'BUKAN_PENGHUNI', '3.10 Santri tidak mukim & kartu pegawai -> BUKAN_PENGHUNI, tidak dicatat', $this->ringkas($h1) . ' / ' . $this->ringkas($h2));

        $o1 = $this->offline($pintu, 'E5000002', '2026-12-17 10:00', 701, 1, '2026-12-17 11:00');
        $o2 = $this->offline($pintu, 'E5000002', '2026-12-17 10:40', 701, 2, '2026-12-17 11:00');
        $o3 = $this->offline($pintu, 'E5000002', '2026-12-17 10:00', 701, 1, '2026-12-17 11:01');
        $offlineTercatat = DormMovement::where('student_id', $s[2]->id)->where('is_offline', true)->count();
        $this->cek($o1['code'] === 'KELUAR_TANPA_IZIN' && $o2['code'] === 'KEMBALI' && $o3['code'] === 'DUPLICATE' && $offlineTercatat === 2,
            '3.11 Antrean offline: keluar 10:00 & kembali 10:40 tercatat; kiriman ulang -> DUPLICATE', "{$o1['code']}, {$o2['code']}, {$o3['code']}, offline={$offlineTercatat}");

        $this->online($pintu, 'E5000002', '2026-12-18 20:00');
        $h = $this->online($pintu, 'E5000002', '2026-12-19 01:10');
        $this->cek($h['code'] === 'KEMBALI_TERLAMBAT' && ($h['late_minutes'] ?? 0) === 250, '3.12 Kembali dini hari 01:10 -> dihitung dari jam malam kemarin (terlambat 250 menit)', $this->ringkas($h));

        $this->cek($this->peristiwa['gerak'] === 12, '3.13 Peristiwa DormMovementRecorded terkirim untuk setiap catatan keluar/masuk', 'jumlah=' . $this->peristiwa['gerak']);
        $h = $this->online($gerbang, 'E5000001', '2026-12-21 06:50');
        $this->cek($h['code'] === 'OK_MASUK', '3.14 Perangkat gerbang sekolah tetap berjalan seperti S2', $this->ringkas($h));

        // ---------- 4. Lewat batas & catatan manual ----------
        $this->newLine();
        $this->line('<comment>-- 4. Lewat batas & catatan manual --</comment>');
        $this->jam('2026-12-19 07:00');
        $izin5 = $izinSvc->submit($musyrif, $s[2], 'keluar', '2026-12-19 08:00', '2026-12-19 10:00', 'Ke pasar');
        $this->online($pintu, 'E5000002', '2026-12-19 08:10');

        $n1 = $izinSvc->markOverdue($this->waktu('2026-12-19 09:30'), $a);
        $n2 = $izinSvc->markOverdue($this->waktu('2026-12-19 10:30'), $a);
        $n3 = $izinSvc->markOverdue($this->waktu('2026-12-19 10:40'), $a);
        $this->cek($n1 === 0 && $n2 === 1 && $n3 === 0 && $this->peristiwa['lewat_batas'] === 1 && $izin5->fresh()->overdue_notified_at !== null,
            '4.1 Belum kembali lewat 10:00 -> ditandai sekali (sebelum batas 0, dijalankan ulang 0)', "{$n1}, {$n2}, {$n3}");

        $this->jam('2026-12-19 11:05');
        $r = $izinSvc->recordManual($musyrif, $s[2], 'masuk', '2026-12-19 11:00', 'Lupa bawa kartu');
        $izin5->refresh();
        $this->cek($r['code'] === 'KEMBALI_TERLAMBAT' && $r['movement']->source === 'manual' && (int) $r['movement']->recorded_by === $musyrif->id
            && $r['movement']->late_minutes === 60 && $izin5->status === 'selesai',
            '4.2 Musyrif mencatat kembali manual 11:00 -> terlambat 60 menit, izin selesai');
        $this->harusGagal(fn () => $izinSvc->recordManual($musyrif, $s[2], 'masuk', '2026-12-19 11:02'), 'sudah tercatat di dalam', '4.3 Catat masuk padahal sudah di dalam ditolak');
        $this->harusGagal(fn () => $izinSvc->recordManual($wali, $s[1], 'keluar'), 'tidak berhak', '4.4 Akun wali tidak bisa mencatat keluar/masuk');
        $this->harusGagal(fn () => $izinSvc->cancel($admin, $izin5), 'tidak bisa dibatalkan', '4.5 Izin yang sudah selesai tidak bisa dibatalkan');

        // ---------- 5. Pemisahan sekolah ----------
        $this->newLine();
        $this->line('<comment>-- 5. Pemisahan sekolah --</comment>');
        [$pintuB] = SchoolContext::run($b, fn () => $perangkat->create(['name' => 'Gerbang Pondok B', 'mode' => 'asrama']));
        $h = $this->online($pintuB, 'E5000001', '2026-12-19 12:00');
        $this->cek($h['code'] === 'CARD_NOT_FOUND', '5.1 Kartu pondok A di perangkat asrama pondok B -> tidak dikenal', $this->ringkas($h));
        $lihatB = SchoolContext::run($b, fn () => [Dormitory::count(), BoardingLeave::count(), DormMovement::count()]);
        $this->cek($lihatB === [1, 0, 0] && $izinSvc->outsideNow($b)->isEmpty(), '5.2 Pondok B hanya melihat asramanya sendiri, tanpa izin & catatan pondok A', json_encode($lihatB));
    }

    // =================================================================
    // Pembantu
    // =================================================================

    private function waktu(string $lokal): Carbon
    {
        return Carbon::parse($lokal, self::TZ);
    }

    private function jam(string $lokal): void
    {
        Carbon::setTestNow($this->waktu($lokal));
    }

    private function online(SchoolDevice $alat, string $uid, string $lokal): array
    {
        $this->jam($lokal);
        $hasil = $this->tap->process($alat, $uid)['body'];
        $this->tampil($uid, $lokal, $hasil);

        return $hasil;
    }

    private function offline(SchoolDevice $alat, string $uid, string $lokal, int $antrean, int $urut, string $sekarang): array
    {
        $this->jam($sekarang);
        $hasil = $this->tap->process($alat, $uid, $this->waktu($lokal), true, $antrean, $urut)['body'];
        $this->tampil($uid, $lokal . ' (offline)', $hasil);

        return $hasil;
    }

    private function tampil(string $uid, string $jam, array $hasil): void
    {
        if ($this->output->isVerbose()) {
            $this->line("           <fg=gray>tap {$uid} {$jam} -> {$hasil['code']}</>");
        }
    }

    private function ringkas(array $hasil): string
    {
        return 'hasil: ' . json_encode(array_intersect_key($hasil, array_flip(['code', 'direction', 'flag', 'late_minutes', 'leave_id', 'message'])), JSON_UNESCAPED_UNICODE);
    }

    private function cekTabel(): bool
    {
        $ok = true;
        foreach (self::TABEL as $tabel => $kolom) {
            if (!Schema::hasTable($tabel)) {
                $this->cek(false, "Tabel {$tabel} ada", 'belum ada, jalankan: php artisan migrate');
                $ok = false;
                continue;
            }
            $kurang = array_values(array_filter($kolom, fn ($k) => !Schema::hasColumn($tabel, $k)));
            $this->cek(!$kurang, "Tabel {$tabel} lengkap", 'kolom kurang: ' . implode(', ', $kurang));
            $ok = $ok && !$kurang;
        }

        return $ok;
    }

    private function hitungData(): array
    {
        $hasil = [];
        foreach (array_merge(['companies', 'users', 'students', 'guardians', 'device_taps', 'student_attendances'], array_keys(self::TABEL)) as $tabel) {
            $hasil[$tabel] = Schema::hasTable($tabel) ? DB::table($tabel)->count() : -1;
        }

        return $hasil;
    }

    private function buatLembaga(string $nama): int
    {
        return (int) DB::table('companies')->insertGetId([
            'name'       => $nama,
            'email'      => 'uji-s5b-' . Str::lower(Str::random(8)) . '@sekolah.test',
            'address'    => 'Alamat uji S5b',
            'latitude'   => '-7.0',
            'longitude'  => '110.0',
            'radius_km'  => '0.1',
            'time_in'    => '07:00',
            'time_out'   => '15:00',
            'timezone'   => self::TZ,
            'type'       => 'school',
            'is_active'  => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function buatUser(int $companyId, string $role, string $nama): User
    {
        $user = new User();
        $user->forceFill([
            'name'       => $nama,
            'email'      => 'uji-s5b-' . Str::lower(Str::random(8)) . '@sekolah.test',
            'role'       => $role,
            'company_id' => $companyId,
            'is_active'  => true,
            'password'   => 'rahasia-uji-s5b',
        ])->save();

        return $user->fresh();
    }

    private function harusGagal(callable $aksi, string $pesanHarusMemuat, string $nama): void
    {
        try {
            $aksi();
            $this->cek(false, $nama, 'TIDAK ditolak, padahal seharusnya ditolak');
        } catch (Throwable $e) {
            $cocok = stripos($e->getMessage(), $pesanHarusMemuat) !== false;
            $this->cek($cocok, $nama, 'ditolak dengan alasan lain: ' . mb_substr($e->getMessage(), 0, 160));
        }
    }

    private function cek(bool $ok, string $nama, string $detail = ''): void
    {
        if ($ok) {
            $this->lulus++;
            $this->line("  <info>LULUS</info>  {$nama}");
        } else {
            $this->gagal++;
            $this->line("  <error>GAGAL</error>  {$nama}" . ($detail !== '' ? "  ({$detail})" : ''));
        }
    }

    private function ringkasan(): int
    {
        $this->newLine();
        $this->line("Lulus: {$this->lulus}");
        $this->{$this->gagal ? 'error' : 'info'}("Gagal: {$this->gagal}");

        return $this->gagal ? self::FAILURE : self::SUCCESS;
    }
}
