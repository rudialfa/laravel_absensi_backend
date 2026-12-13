<?php

namespace App\Console\Commands;

use App\Models\School\AcademicYear;
use App\Models\School\Announcement;
use App\Models\School\AnnouncementRecipient;
use App\Models\School\ClassSchedule;
use App\Models\School\Guardian;
use App\Models\School\PointThreshold;
use App\Models\School\PointThresholdHit;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolUnit;
use App\Models\School\Semester;
use App\Models\School\Student;
use App\Models\School\StudentPoint;
use App\Models\School\Subject;
use App\Models\School\ViolationType;
use App\Models\User;
use App\Services\School\AnnouncementService;
use App\Services\School\AttendanceService;
use App\Services\School\GuardianActivationService;
use App\Services\School\LessonService;
use App\Services\School\PointService;
use App\Support\SchoolContext;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tahap S7d: uji poin pelanggaran (manual, otomatis dari absensi, ambang, rekap) dan pengumuman ke wali.
 *
 *   php artisan school:test-s7d        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN.
 */
class SchoolTestS7d extends Command
{
    protected $signature = 'school:test-s7d';

    protected $description = 'Tahap S7d: uji poin pelanggaran & pengumuman ke wali (data uji otomatis dibatalkan)';

    private const TZ = 'Asia/Jakarta';

    private const TABEL = [
        'school_units'                   => ['point_period'],
        'school_violation_types'         => ['company_id', 'school_unit_id', 'code', 'name', 'category', 'points', 'auto_source', 'is_active'],
        'school_student_points'          => ['company_id', 'student_id', 'violation_type_id', 'category', 'points', 'date', 'academic_year_id', 'semester_id', 'source', 'source_type', 'source_id', 'voided_at', 'void_reason'],
        'school_point_thresholds'        => ['company_id', 'points', 'name', 'action', 'notify_guardian'],
        'school_point_threshold_hits'    => ['company_id', 'student_id', 'threshold_id', 'period_key', 'total_points', 'reached_at', 'notify_status', 'handled_at'],
        'school_announcements'           => ['company_id', 'title', 'body', 'audience', 'school_unit_id', 'grade_level', 'school_class_id', 'target_student_ids', 'publish_at', 'expires_at', 'status'],
        'school_announcement_recipients' => ['company_id', 'announcement_id', 'guardian_id', 'student_id', 'read_at', 'notify_status', 'notified_at'],
    ];

    private const HITUNG = ['companies', 'users', 'students', 'guardians', 'guardian_student', 'student_attendances', 'school_lesson_attendances',
        'school_violation_types', 'school_student_points', 'school_point_thresholds', 'school_point_threshold_hits',
        'school_announcements', 'school_announcement_recipients', 'school_audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    public function handle(): int
    {
        $this->info('=== Uji tahap S7d: poin pelanggaran & pengumuman ke wali ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur tabel --</comment>');
        if (!$this->cekTabel()) {
            return $this->ringkasan();
        }

        $sebelum = $this->hitungData();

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
        // "Sekarang" = Selasa 15 Desember 2026 jam 10:00 WIB.
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00', self::TZ));
        $poin = app(PointService::class);
        $absen = app(AttendanceService::class);
        $pelajaran = app(LessonService::class);
        $umum = app(AnnouncementService::class);

        $a = $this->buatLembaga('UJI S7d Sekolah A');
        $b = $this->buatLembaga('UJI S7d Sekolah B');
        SchoolContext::set($a);
        $smp = SchoolUnit::create(['name' => 'SMP Uji S7d', 'jenjang' => 'smp', 'timezone' => self::TZ, 'school_days' => '1,2,3,4,5']);
        $ta = AcademicYear::create(['name' => '2026/2027', 'start_date' => '2026-07-13', 'end_date' => '2027-06-30', 'is_active' => true]);
        $ganjil = Semester::create(['academic_year_id' => $ta->id, 'number' => 1, 'name' => 'Ganjil', 'start_date' => '2026-07-13', 'end_date' => '2026-12-19', 'is_active' => true]);
        Semester::create(['academic_year_id' => $ta->id, 'number' => 2, 'name' => 'Genap', 'start_date' => '2027-01-04', 'end_date' => '2027-06-30']);
        $admin = $this->buatUser($a, 'admin', 'Admin Uji S7d');
        $guru1 = $this->buatUser($a, 'guru', 'Guru Wali 7A');
        $guru2 = $this->buatUser($a, 'guru', 'Guru Biasa');
        $k7a = SchoolClass::create(['school_unit_id' => $smp->id, 'academic_year_id' => $ta->id, 'name' => '7A', 'grade_level' => 7, 'homeroom_user_id' => $guru1->id]);
        $k7b = SchoolClass::create(['school_unit_id' => $smp->id, 'academic_year_id' => $ta->id, 'name' => '7B', 'grade_level' => 7]);

        $siswa = [];
        foreach (['Ahmad' => $k7a, 'Budi' => $k7a, 'Citra' => $k7a, 'Dewi' => $k7b] as $nama => $kelas) {
            $siswa[$nama] = Student::create(['school_unit_id' => $smp->id, 'nis' => 'S7D-' . $nama, 'name' => $nama, 'gender' => in_array($nama, ['Citra', 'Dewi'], true) ? 'P' : 'L']);
            $siswa[$nama]->assignToClass($kelas, 'masuk', Carbon::parse('2026-07-13'));
            $siswa[$nama] = $siswa[$nama]->fresh();
        }

        // ---------- 1. Jenis pelanggaran & ambang ----------
        $this->line('<comment>-- 1. Jenis pelanggaran & ambang --</comment>');
        $kode = Artisan::call('school:points-setup', ['--company' => (string) $a]);
        $keluar = Artisan::output();
        $this->cek($kode === 0 && ViolationType::count() === 7 && PointThreshold::count() === 4 && str_contains($keluar, 'Terlambat masuk sekolah'),
            '1.1 school:points-setup membuat 7 jenis bawaan (3 otomatis dari absensi) dan 4 ambang tindakan', mb_substr($keluar, 0, 150));
        $jenis = fn (string $k) => ViolationType::where('code', $k)->first();
        [$srg, $klh, $prs] = [$jenis('SRG'), $jenis('KLH'), $jenis('PRS')];
        $this->harusGagal(fn () => ViolationType::create(['name' => 'terlambat masuk sekolah', 'points' => 3]), 'sudah ada', '1.2 Nama jenis kembar ditolak');
        $this->harusGagal(fn () => ViolationType::create(['name' => 'Telat lagi', 'points' => 3, 'auto_source' => 'terlambat']), 'sudah dipakai', '1.3 Satu sumber otomatis hanya untuk satu jenis');
        $this->harusGagal(fn () => ViolationType::create(['name' => 'Rajin', 'category' => 'prestasi', 'points' => 5, 'auto_source' => 'alpa']), 'hanya untuk kategori pelanggaran', '1.4 Prestasi tidak boleh otomatis dari absensi');
        $this->harusGagal(fn () => ViolationType::create(['name' => 'Nol', 'points' => 0]), 'Poin harus', '1.5 Poin 0 ditolak');
        $this->harusGagal(fn () => PointThreshold::create(['points' => 50, 'name' => 'Dobel']), 'sudah ada', '1.6 Ambang dengan poin yang sama ditolak');

        // ---------- 2. Poin manual ----------
        $this->newLine();
        $this->line('<comment>-- 2. Poin manual --</comment>');
        $p1 = $poin->catatManual($siswa['Ahmad'], $srg, '2026-12-15', $guru1, 'Tidak memakai dasi');
        $this->cek($p1->points === 5 && $p1->category === 'pelanggaran' && $p1->source === 'manual' && (int) $p1->academic_year_id === $ta->id && (int) $p1->semester_id === $ganjil->id && (int) $p1->recorded_by === $guru1->id,
            '2.1 Poin manual tercatat dengan bobot, tahun ajaran, semester, dan pencatatnya');
        $this->cek($poin->total($siswa['Ahmad'], '2026-12-15')['total'] === 5, '2.2 Total poin Ahmad = 5');
        $this->harusGagal(fn () => $poin->catatManual($siswa['Ahmad'], $srg, '2026-12-15', $this->buatUser($a, 'wali', 'Bukan Pegawai')), 'Hanya pegawai', '2.3 Akun bukan pegawai sekolah tidak bisa mencatat poin');
        $this->harusGagal(fn () => $poin->catatManual($siswa['Ahmad'], $jenis('TLB'), '2026-12-15', $guru1), 'dicatat otomatis', '2.4 Jenis otomatis tidak bisa dicatat manual');
        $this->harusGagal(fn () => $poin->catatManual($siswa['Ahmad'], $srg, '2026-12-16', $guru1), 'masa depan', '2.5 Tanggal masa depan ditolak');
        $jenisB = SchoolContext::run($b, fn () => ViolationType::create(['name' => 'Jenis sekolah B', 'points' => 5]));
        $this->harusGagal(fn () => $poin->catatManual($siswa['Ahmad'], $jenisB, '2026-12-15', $guru1), 'bukan milik sekolah', '2.6 Jenis milik sekolah lain ditolak');
        $poin->catatManual($siswa['Ahmad'], $prs, '2026-12-15', $guru1, 'Juara 2 lomba pidato');
        $t = $poin->total($siswa['Ahmad'], '2026-12-15');
        $this->cek($t['pelanggaran'] === 5 && $t['prestasi'] === 10 && $t['total'] === -5, '2.7 Prestasi mengurangi poin (5 - 10 = -5)', json_encode($t));

        // ---------- 3. Ambang & pembatalan ----------
        $this->newLine();
        $this->line('<comment>-- 3. Ambang tindakan & pembatalan --</comment>');
        $hitBudi = fn () => PointThresholdHit::where('student_id', $siswa['Budi']->id)->with('threshold')->get();
        $pk = $poin->catatManual($siswa['Budi'], $klh, '2026-12-15', $guru1, 'Berkelahi di kantin');
        $this->cek($hitBudi()->pluck('threshold.points')->sort()->values()->all() === [25, 50] && $hitBudi()->every(fn ($h) => $h->notify_status === 'menunggu' && $h->period_key === "tahun:{$ta->id}"),
            '3.1 Budi 50 poin: ambang 25 & 50 tercatat (periode tahun ajaran), menunggu dikabarkan ke wali', json_encode($hitBudi()->pluck('threshold.points')));
        $this->harusGagal(fn () => $poin->batalkan($pk, $guru2, 'Salah'), 'Hanya admin', '3.2 Guru lain (bukan pencatat) tidak bisa membatalkan poin');
        $this->harusGagal(fn () => $poin->batalkan($pk, $guru1, '  '), 'Alasan', '3.3 Pembatalan wajib dengan alasan');
        $poin->batalkan($pk, $admin, 'Salah input siswa');
        $this->cek($pk->fresh()->voided_at !== null && $poin->total($siswa['Budi'], '2026-12-15')['total'] === 0 && $hitBudi()->isEmpty(),
            '3.4 Poin dibatalkan: total kembali 0 dan ambang yang belum ditangani ikut hilang');
        $pk2 = $poin->catatManual($siswa['Budi'], $klh, '2026-12-15', $guru1, 'Berkelahi (benar)');
        $h25 = $hitBudi()->first(fn ($h) => $h->threshold->points === 25);
        $this->harusGagal(fn () => $poin->tandaiDitangani($h25, $guru1, ''), 'wajib', '3.5 Tindak lanjut ambang wajib dengan catatan');
        $poin->tandaiDitangani($h25, $guru1, 'Sudah dibina wali kelas');
        $poin->batalkan($pk2, $admin, 'Uji pembatalan');
        $sisa = $hitBudi();
        $this->cek($sisa->count() === 1 && $sisa->first()->threshold->points === 25 && $sisa->first()->handled_at !== null,
            '3.6 Ambang yang SUDAH ditangani tetap tersimpan sebagai riwayat walaupun poinnya dibatalkan');

        // ---------- 4. Poin otomatis dari absensi ----------
        $this->newLine();
        $this->line('<comment>-- 4. Poin otomatis dari absensi --</comment>');
        $senin = '2026-12-14';
        $absen->setStudentStatus($siswa['Ahmad'], $senin, 'terlambat');
        $absen->setStudentStatus($siswa['Budi'], $senin, 'hadir');
        $absen->setStudentStatus($siswa['Citra'], $senin, 'alpa');
        $absen->setStudentStatus($siswa['Dewi'], $senin, 'hadir');
        $mtk = Subject::create(['school_unit_id' => $smp->id, 'name' => 'Matematika']);
        $j7a = ClassSchedule::create(['semester_id' => $ganjil->id, 'school_class_id' => $k7a->id, 'subject_id' => $mtk->id, 'teacher_user_id' => $guru1->id, 'day_of_week' => 1, 'start_time' => '07:00', 'end_time' => '08:00']);
        $j7b = ClassSchedule::create(['semester_id' => $ganjil->id, 'school_class_id' => $k7b->id, 'subject_id' => $mtk->id, 'teacher_user_id' => $guru1->id, 'day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '09:00']);
        $pelajaran->bukaSesi($j7a, $senin, $admin); // Citra otomatis alpa di pelajaran (karena alpa harian)
        $sesi7b = $pelajaran->bukaSesi($j7b, $senin, $admin);
        $pelajaran->aturKehadiran($sesi7b, $siswa['Dewi'], 'alpa', $admin, 'Tidak ada di kelas'); // hadir di sekolah, bolos pelajaran

        $otomatis = fn () => StudentPoint::where('source', 'otomatis')->get();
        $h = $poin->sinkron($a, '2026-12-01', '2026-12-15');
        $o = $otomatis();
        $milik = fn (string $n) => $o->where('student_id', $siswa[$n]->id);
        $this->cek($h['dibuat'] === 3 && $milik('Ahmad')->first()?->points === 5 && $milik('Citra')->count() === 1 && $milik('Citra')->first()->points === 10 && $milik('Dewi')->first()?->points === 5,
            '4.1 Sinkron: terlambat (5), alpa (10), bolos jam pelajaran (5) masing-masing satu poin', json_encode($h));
        $this->cek((int) $milik('Citra')->first()->violation_type_id === $jenis('ALP')->id && (int) $milik('Dewi')->first()->violation_type_id === $jenis('BLS')->id,
            '4.2 Alpa seharian TIDAK ikut dihitung lagi per jam pelajaran; bolos dihitung hanya bila hadir di sekolah');
        $h = $poin->sinkron($a, '2026-12-01', '2026-12-15');
        $this->cek($h === ['dibuat' => 0, 'dipulihkan' => 0, 'dibatalkan' => 0] && $otomatis()->count() === 3, '4.3 Sinkron diulang tidak membuat poin dobel', json_encode($h));

        $absen->setStudentStatus($siswa['Citra'], $senin, 'izin', 'Surat menyusul');
        $h = $poin->sinkron($a, '2026-12-01', '2026-12-15');
        $pc = StudentPoint::where('student_id', $siswa['Citra']->id)->where('source', 'otomatis')->first();
        $this->cek($h['dibatalkan'] === 1 && $pc->voided_at !== null && str_starts_with($pc->void_reason, 'otomatis:') && $poin->total($siswa['Citra'], $senin)['total'] === 0,
            '4.4 Alpa dikoreksi jadi izin: poinnya dibatalkan otomatis', json_encode($h));
        $absen->setStudentStatus($siswa['Citra'], $senin, 'alpa');
        $h = $poin->sinkron($a, '2026-12-01', '2026-12-15');
        $this->cek($h['dipulihkan'] === 1 && $pc->fresh()->voided_at === null && StudentPoint::where('student_id', $siswa['Citra']->id)->count() === 1,
            '4.5 Kembali jadi alpa: poin yang sama dipulihkan (tidak membuat baris baru)', json_encode($h));
        $pa = $milik('Ahmad')->first();
        $poin->batalkan($pa, $admin, 'Bus sekolah terlambat, dimaklumi');
        $h = $poin->sinkron($a, '2026-12-01', '2026-12-15');
        $this->cek($h === ['dibuat' => 0, 'dipulihkan' => 0, 'dibatalkan' => 0] && $pa->fresh()->voided_at !== null,
            '4.6 Poin otomatis yang dibatalkan manual oleh admin TIDAK dipulihkan lagi oleh sinkron');

        $smp->forceFill(['point_period' => 'semester'])->save();
        $tSem = $poin->total($siswa['Citra'], $senin);
        $tGenap = $poin->total($siswa['Citra'], '2027-01-05');
        $smp->forceFill(['point_period' => 'tahun'])->save();
        $tTahun = $poin->total($siswa['Citra'], '2027-01-05');
        $this->cek($tSem['total'] === 10 && $tSem['kunci'] === "semester:{$ganjil->id}" && $tGenap['total'] === 0 && $tTahun['total'] === 10,
            '4.7 Periode poin: "semester" mulai dari 0 di semester baru, "tahun" berlanjut sampai akhir tahun ajaran', json_encode([$tSem['total'], $tGenap['total'], $tTahun['total']]));

        // ---------- 5. Rekap & perintah ----------
        $this->newLine();
        $this->line('<comment>-- 5. Rekap & perintah --</comment>');
        $rekap = $poin->rekapKelas($k7a, '2026-12-15');
        $this->cek(array_column($rekap, 'nama') === ['Citra', 'Budi', 'Ahmad'] && array_column($rekap, 'total') === [10, 0, -5],
            '5.1 Rekap kelas 7A urut total poin terbesar (Citra 10, Budi 0, Ahmad -5)', json_encode(array_map(fn ($r) => [$r['nama'], $r['total']], $rekap)));
        $riwayat = $poin->riwayat($siswa['Ahmad'], '2026-12-15');
        $this->cek(count($riwayat) === 3 && count(array_filter($riwayat, fn ($r) => str_starts_with($r['batal'], 'BATAL'))) === 1,
            '5.2 Riwayat Ahmad memuat 3 catatan termasuk yang dibatalkan (bertanda BATAL)');
        $this->cek(count($poin->daftarAmbang($a)) === 0 && count($poin->daftarAmbang($a, true)) === 1, '5.3 Daftar ambang: belum ditangani 0, semuanya 1');
        $k1 = Artisan::call('school:points-report', ['jenis' => 'kelas', '--company' => (string) $a, '--class' => '7A', '--date' => '2026-12-15']);
        $o1 = Artisan::output();
        $k2 = Artisan::call('school:points-sync', ['--company' => (string) $a]);
        $this->cek($k1 === 0 && str_contains($o1, 'Citra') && $k2 === 0 && $otomatis()->count() === 3,
            '5.4 Perintah school:points-report & school:points-sync berjalan', mb_substr($o1, 0, 150));

        // ---------- 6. Pengumuman ke wali ----------
        $this->newLine();
        $this->line('<comment>-- 6. Pengumuman ke wali --</comment>');
        $g1 = Guardian::create(['name' => 'Ayah Ahmad', 'phone' => '081377001001']);
        $g2 = Guardian::create(['name' => 'Ibu Budi & Dewi', 'phone' => '081377001002']);
        $g3 = Guardian::create(['name' => 'Ibu Citra', 'phone' => '081377001003']);
        $g1->linkStudent($siswa['Ahmad'], 'ayah', true);
        $g2->linkStudent($siswa['Budi'], 'ibu', true);
        $g2->linkStudent($siswa['Dewi'], 'ibu', true);
        $g3->linkStudent($siswa['Citra'], 'ibu', true, false);
        $aktivasi = app(GuardianActivationService::class);
        $akunG2 = $aktivasi->activate('081377001002', $aktivasi->issueCode($g2));

        $semua = $umum->buat($admin, ['title' => 'Libur akhir semester', 'body' => 'Libur mulai 21 Desember 2026.', 'audience' => 'semua']);
        $this->cek($semua->status === 'draf' && $umum->untukWali($akunG2)->isEmpty(), '6.1 Pengumuman baru berstatus draf dan belum terlihat wali');
        $n = $umum->terbitkan($semua, $admin);
        $pen = AnnouncementRecipient::where('announcement_id', $semua->id)->get()->keyBy('guardian_id');
        $this->cek($n === 3 && $pen->get($g3->id)?->notify_status === 'lewati' && $pen->get($g1->id)?->notify_status === 'menunggu' && (int) $pen->get($g2->id)?->student_id === $siswa['Budi']->id,
            '6.2 Terbit: 3 wali penerima (wali 2 anak tetap 1 baris); wali yang mematikan notifikasi = lewati', "penerima={$n}");
        $lihat = $umum->untukWali($akunG2);
        $this->cek($lihat->count() === 1 && $lihat->first()->dibaca === false, '6.3 Wali melihat pengumuman yang tayang (belum dibaca)');
        $umum->tandaiDibaca($semua, $akunG2);
        $st = $umum->statistik($semua);
        $this->cek($st['penerima'] === 3 && $st['dibaca'] === 1 && $st['persen_dibaca'] === 33.3 && $umum->untukWali($akunG2)->first()->dibaca === true,
            '6.4 Tandai dibaca: statistik 1 dari 3 wali (33.3%)', json_encode($st));

        $this->harusGagal(fn () => $umum->buat($guru1, ['title' => 'Info 7B', 'body' => 'x', 'audience' => 'kelas', 'school_class_id' => $k7b->id]), 'kelas perwaliannya', '6.5 Guru tidak bisa membuat pengumuman untuk kelas yang bukan perwaliannya');
        $this->harusGagal(fn () => $umum->buat($guru2, ['title' => 'Info semua', 'body' => 'x', 'audience' => 'semua']), 'kelas perwaliannya', '6.6 Guru biasa tidak bisa mengumumkan ke semua wali');
        $kelas7a = $umum->buat($guru1, ['title' => 'Rapat wali murid 7A', 'body' => 'Sabtu jam 08.00', 'audience' => 'kelas', 'school_class_id' => $k7a->id]);
        $this->cek($umum->terbitkan($kelas7a, $guru1) === 3, '6.7 Wali kelas 7A mengumumkan ke kelasnya: 3 wali penerima');
        $kelas7b = $umum->buat($admin, ['title' => 'Info kelas 7B', 'body' => 'Bawa buku gambar', 'audience' => 'kelas', 'school_class_id' => $k7b->id]);
        $this->cek($umum->terbitkan($kelas7b, $admin) === 1, '6.8 Sasaran kelas 7B: hanya wali Dewi');
        $tingkat = $umum->buat($admin, ['title' => 'Info kelas 7', 'body' => 'Study tour', 'audience' => 'tingkat', 'grade_level' => 7, 'school_unit_id' => $smp->id]);
        $this->cek($umum->terbitkan($tingkat, $admin) === 3, '6.9 Sasaran tingkat 7 (7A + 7B): 3 wali');
        $khusus = $umum->buat($admin, ['title' => 'Panggilan wali Citra', 'body' => 'Mohon datang ke sekolah', 'audience' => 'siswa', 'student_ids' => [$siswa['Citra']->id]]);
        $this->cek($umum->terbitkan($khusus, $admin) === 1, '6.10 Sasaran siswa tertentu: hanya wali Citra');
        $this->harusGagal(fn () => $umum->tandaiDibaca($khusus, $akunG2), 'tidak ditujukan', '6.11 Wali tidak bisa membuka pengumuman yang bukan untuknya');

        $nanti = $umum->buat($admin, ['title' => 'Jadwal semester genap', 'body' => 'Mulai 4 Januari', 'audience' => 'semua', 'publish_at' => '2026-12-20 07:00']);
        $umum->terbitkan($nanti, $admin);
        $lewat = $umum->buat($admin, ['title' => 'Pengumuman lama', 'body' => 'Sudah lewat', 'audience' => 'semua', 'publish_at' => '2026-12-01 07:00', 'expires_at' => '2026-12-10 07:00']);
        $umum->terbitkan($lewat, $admin);
        $umum->batalkan($kelas7b, $admin);
        $idTayang = $umum->untukWali($akunG2)->pluck('id')->sort()->values()->all();
        $harapan = collect([$semua->id, $kelas7a->id, $tingkat->id])->sort()->values()->all();
        $this->cek($idTayang === $harapan, '6.12 Wali hanya melihat yang sedang tayang: terjadwal, kedaluwarsa, dan dibatalkan tidak muncul', json_encode($idTayang));
        $antrean = $umum->antreanNotifikasi(5000)->whereIn('announcement_id', [$semua->id, $kelas7a->id, $kelas7b->id, $tingkat->id, $khusus->id, $nanti->id, $lewat->id]);
        $this->cek($antrean->isNotEmpty() && $antrean->every(fn ($r) => in_array((int) $r->announcement_id, $harapan, true) && $r->notify_status === 'menunggu'),
            '6.13 Antrean notifikasi hanya berisi pengumuman yang sedang tayang & wali yang menerima notifikasi', "jumlah={$antrean->count()}");

        $this->harusGagal(fn () => $umum->buat($admin, ['title' => 'Hi', 'body' => 'x', 'audience' => 'semua']), 'Judul', '6.14 Judul terlalu pendek ditolak');
        $this->harusGagal(fn () => $umum->buat($admin, ['title' => 'Info unit', 'body' => 'x', 'audience' => 'unit']), 'pilih unitnya', '6.15 Sasaran unit tanpa memilih unit ditolak');
        $this->harusGagal(fn () => $umum->buat($admin, ['title' => 'Info waktu', 'body' => 'x', 'audience' => 'semua', 'publish_at' => '2026-12-20 07:00', 'expires_at' => '2026-12-19 07:00']), 'Batas tayang', '6.16 Batas tayang sebelum waktu mulai ditolak');
        $this->harusGagal(fn () => $umum->terbitkan($semua->fresh(), $admin), 'tidak bisa diterbitkan', '6.17 Pengumuman yang sudah terbit tidak bisa diterbitkan ulang');
        $k3 = Artisan::call('school:announcements', ['--company' => (string) $a]);
        $o3 = Artisan::output();
        $this->cek($k3 === 0 && str_contains($o3, 'Libur akhir semester') && str_contains($o3, '33.3%'), '6.18 Perintah school:announcements menampilkan statistik dibaca', mb_substr($o3, 0, 150));
    }

    // =================================================================
    // Pembantu
    // =================================================================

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
        foreach (self::HITUNG as $tabel) {
            $hasil[$tabel] = Schema::hasTable($tabel) ? DB::table($tabel)->count() : -1;
        }

        return $hasil;
    }

    private function buatLembaga(string $nama): int
    {
        return (int) DB::table('companies')->insertGetId([
            'name'       => $nama,
            'email'      => 'uji-s7d-' . Str::lower(Str::random(8)) . '@sekolah.test',
            'address'    => 'Alamat uji S7d',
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
            'email'      => 'uji-s7d-' . Str::lower(Str::random(8)) . '@sekolah.test',
            'role'       => $role,
            'company_id' => $companyId,
            'is_active'  => true,
            'password'   => 'rahasia-uji-s7d',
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
