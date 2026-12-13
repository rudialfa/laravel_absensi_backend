<?php

namespace App\Console\Commands;

use App\Models\School\AcademicYear;
use App\Models\School\AuditLog;
use App\Models\School\ClassSchedule;
use App\Models\School\LessonAttendance;
use App\Models\School\LessonSession;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolHoliday;
use App\Models\School\SchoolUnit;
use App\Models\School\Semester;
use App\Models\School\Student;
use App\Models\School\Subject;
use App\Models\User;
use App\Services\School\AttendanceService;
use App\Services\School\LessonService;
use App\Services\School\ScheduleImportService;
use App\Support\SchoolContext;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tahap S7c: uji mapel, jadwal pelajaran (bentrok), absensi per jam pelajaran, jurnal mengajar, rekap, impor jadwal.
 *
 *   php artisan school:test-s7c        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN; file uji sementara dihapus.
 */
class SchoolTestS7c extends Command
{
    protected $signature = 'school:test-s7c';

    protected $description = 'Tahap S7c: uji mapel, jadwal, absensi per jam pelajaran, jurnal (data uji otomatis dibatalkan)';

    private const TZ = 'Asia/Jakarta';

    private const TABEL = [
        'school_subjects'           => ['company_id', 'school_unit_id', 'code', 'name', 'group', 'is_active'],
        'school_class_schedules'    => ['company_id', 'school_unit_id', 'semester_id', 'school_class_id', 'subject_id', 'teacher_user_id', 'day_of_week', 'period_start', 'period_end', 'start_time', 'end_time', 'room', 'is_active'],
        'school_lesson_sessions'    => ['company_id', 'class_schedule_id', 'semester_id', 'school_class_id', 'subject_id', 'teacher_user_id', 'taught_by_user_id', 'date', 'start_time', 'end_time', 'status', 'topic', 'notes', 'recorded_by'],
        'school_lesson_attendances' => ['company_id', 'lesson_session_id', 'student_id', 'status', 'source', 'no_gate_tap', 'notes', 'recorded_by'],
    ];

    private const HITUNG = ['companies', 'users', 'students', 'school_subjects', 'school_class_schedules', 'school_lesson_sessions', 'school_lesson_attendances', 'student_attendances', 'school_audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $fileUji = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap S7c: mapel, jadwal, absensi per jam pelajaran, jurnal ===');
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
            foreach ($this->fileUji as $f) {
                if (is_file($f)) {
                    @unlink($f);
                }
            }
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
        // "Sekarang" = Selasa 15 Desember 2026 jam 10:00 WIB. Senin 14 Desember = kemarin.
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00', self::TZ));
        $pelajaran = app(LessonService::class);
        $absen = app(AttendanceService::class);

        $a = $this->buatLembaga('UJI S7c Sekolah A');
        $b = $this->buatLembaga('UJI S7c Sekolah B');
        SchoolContext::set($a);
        $smp = SchoolUnit::create(['name' => 'SMP Uji S7c', 'jenjang' => 'smp', 'timezone' => self::TZ, 'school_days' => '1,2,3,4,5']);
        $sd = SchoolUnit::create(['name' => 'SD Uji S7c', 'jenjang' => 'sd', 'timezone' => self::TZ]);
        $ta = AcademicYear::create(['name' => '2026/2027', 'start_date' => '2026-07-13', 'end_date' => '2027-06-30', 'is_active' => true]);
        $ganjil = Semester::create(['academic_year_id' => $ta->id, 'number' => 1, 'name' => 'Ganjil', 'start_date' => '2026-07-13', 'end_date' => '2026-12-19', 'is_active' => true]);
        $genap = Semester::create(['academic_year_id' => $ta->id, 'number' => 2, 'name' => 'Genap', 'start_date' => '2027-01-04', 'end_date' => '2027-06-30']);
        $taDepan = AcademicYear::create(['name' => '2027/2028', 'start_date' => '2027-07-12', 'end_date' => '2028-06-30']);
        $semDepan = Semester::create(['academic_year_id' => $taDepan->id, 'number' => 1, 'name' => 'Ganjil 27', 'start_date' => '2027-07-12', 'end_date' => '2027-12-18']);
        $k7a = SchoolClass::create(['school_unit_id' => $smp->id, 'academic_year_id' => $ta->id, 'name' => '7A', 'grade_level' => 7]);
        $k7b = SchoolClass::create(['school_unit_id' => $smp->id, 'academic_year_id' => $ta->id, 'name' => '7B', 'grade_level' => 7]);
        $admin = $this->buatUser($a, 'admin', 'Admin Uji S7c');
        $guru1 = $this->buatUser($a, 'guru', 'Guru Satu');
        $guru2 = $this->buatUser($a, 'guru', 'Guru Dua');
        $guru3 = $this->buatUser($a, 'guru', 'Guru Tiga');
        $bukanGuru = $this->buatUser($a, 'wali', 'Wali Bukan Guru');

        $siswa = [];
        foreach (['Ahmad', 'Budi', 'Citra', 'Dewi'] as $i => $nama) {
            $siswa[$nama] = Student::create(['school_unit_id' => $smp->id, 'nis' => 'S7C-00' . ($i + 1), 'name' => $nama, 'gender' => $i % 2 ? 'P' : 'L']);
            $siswa[$nama]->assignToClass($k7a, 'masuk', Carbon::parse('2026-07-13'));
        }
        $eko = Student::create(['school_unit_id' => $smp->id, 'nis' => 'S7C-009', 'name' => 'Eko', 'gender' => 'L']);
        $eko->assignToClass($k7b, 'masuk', Carbon::parse('2026-07-13'));
        SchoolHoliday::create(['name' => 'Libur Uji S7c', 'start_date' => '2026-12-07', 'end_date' => '2026-12-07']);

        // ---------- 1. Mata pelajaran ----------
        $this->line('<comment>-- 1. Mata pelajaran --</comment>');
        $mtk = Subject::create(['school_unit_id' => $smp->id, 'name' => '  Matematika ', 'code' => ' mtk ', 'group' => 'Umum']);
        $this->cek($mtk->name === 'Matematika' && $mtk->code === 'MTK' && $mtk->is_active === true, '1.1 Mapel dibuat; nama & kode dirapikan (kode huruf besar)', json_encode($mtk->only(['name', 'code'])));
        $this->harusGagal(fn () => Subject::create(['school_unit_id' => $smp->id, 'name' => 'matematika']), 'sudah ada', '1.2 Nama mapel kembar di unit yang sama ditolak (huruf besar/kecil sama saja)');
        $this->harusGagal(fn () => Subject::create(['school_unit_id' => $smp->id, 'name' => 'Matematika Lanjut', 'code' => 'MTK']), 'sudah dipakai', '1.3 Kode mapel kembar ditolak');
        $mtkSd = Subject::create(['school_unit_id' => $sd->id, 'name' => 'Matematika']);
        $this->cek($mtkSd->exists, '1.4 Nama mapel yang sama boleh di unit lain');
        $ipa = Subject::create(['school_unit_id' => $smp->id, 'name' => 'IPA', 'code' => 'IPA']);

        // ---------- 2. Jadwal ----------
        $this->newLine();
        $this->line('<comment>-- 2. Jadwal pelajaran & bentrok --</comment>');
        $jadwal = fn (array $isi) => ClassSchedule::create($isi + ['semester_id' => $ganjil->id, 'school_class_id' => $k7a->id, 'subject_id' => $mtk->id, 'teacher_user_id' => $guru1->id]);
        $jMtk = $jadwal(['day_of_week' => 'Senin', 'start_time' => '7.00', 'end_time' => '08.20', 'period_start' => 1, 'period_end' => 2, 'room' => ' R-7A '])->fresh();
        $this->cek($jMtk->day_of_week === 1 && $jMtk->start_time === '07:00:00' && $jMtk->end_time === '08:20:00' && (int) $jMtk->school_unit_id === $smp->id && $jMtk->room === 'R-7A'
            && $jMtk->waktu === 'Senin 07:00-08:20 (jam 1-2)', '2.1 Jadwal dibuat: hari "Senin" -> 1, jam "7.00" -> 07:00:00, unit diambil dari kelas', $jMtk->waktu);
        $this->harusGagal(fn () => $jadwal(['day_of_week' => 2, 'start_time' => '09:00', 'end_time' => '08:00']), 'harus sesudah', '2.2 Jam selesai sebelum jam mulai ditolak');
        $this->harusGagal(fn () => $jadwal(['day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '08:40', 'subject_id' => $ipa->id, 'teacher_user_id' => $guru2->id]), 'Bentrok: kelas 7A', '2.3 Bentrok kelas: 7A sudah ada pelajaran di jam itu');
        $this->harusGagal(fn () => $jadwal(['day_of_week' => 1, 'start_time' => '07:40', 'end_time' => '08:20', 'school_class_id' => $k7b->id]), 'Bentrok: Guru Satu', '2.4 Bentrok guru: Guru Satu sedang mengajar di 7A');
        $jIpa = $jadwal(['day_of_week' => 1, 'start_time' => '08:20', 'end_time' => '09:00', 'subject_id' => $ipa->id, 'teacher_user_id' => $guru2->id, 'period_start' => 3]);
        $this->cek($jIpa->exists && $jIpa->period_end === 3, '2.5 Jadwal yang bersambung (08:20 tepat setelah 08:20) tidak dianggap bentrok');
        $diGenap = $jadwal(['day_of_week' => 1, 'start_time' => '07:00', 'end_time' => '08:20', 'semester_id' => $genap->id]);
        $this->cek($diGenap->exists, '2.6 Jam yang sama di semester lain tidak bentrok');
        $jIpa->forceFill(['is_active' => false])->save();
        $sementara = $jadwal(['day_of_week' => 1, 'start_time' => '08:20', 'end_time' => '09:00', 'subject_id' => $ipa->id, 'teacher_user_id' => $guru3->id]);
        $this->harusGagal(fn () => $jIpa->forceFill(['is_active' => true])->save(), 'Bentrok: kelas 7A', '2.7 Jadwal nonaktif tidak bentrok; mengaktifkan lagi diperiksa ulang');
        $sementara->delete();
        $jIpa->forceFill(['is_active' => true])->save();
        $this->harusGagal(fn () => $jadwal(['day_of_week' => 2, 'start_time' => '07:00', 'end_time' => '08:00', 'teacher_user_id' => $bukanGuru->id]), 'bukan guru', '2.8 Akun yang bukan pegawai sekolah tidak bisa jadi pengajar');
        $this->harusGagal(fn () => $jadwal(['day_of_week' => 2, 'start_time' => '07:00', 'end_time' => '08:00', 'subject_id' => $mtkSd->id]), 'bukan milik unit', '2.9 Mapel unit lain (SD) tidak bisa dipakai di kelas SMP');
        $this->harusGagal(fn () => $jadwal(['day_of_week' => 2, 'start_time' => '07:00', 'end_time' => '08:00', 'semester_id' => $semDepan->id]), 'bukan bagian dari tahun ajaran', '2.10 Semester dari tahun ajaran lain ditolak');
        $this->harusGagal(fn () => $jadwal(['day_of_week' => 'Senen', 'start_time' => '07:00', 'end_time' => '08:00']), 'tidak dikenal', '2.11 Nama hari salah ditolak');
        $mapelB = SchoolContext::run($b, function () {
            $u = SchoolUnit::create(['name' => 'SMP B', 'jenjang' => 'smp', 'timezone' => self::TZ]);

            return Subject::create(['school_unit_id' => $u->id, 'name' => 'Matematika']);
        });
        $this->harusGagal(fn () => $jadwal(['day_of_week' => 2, 'start_time' => '07:00', 'end_time' => '08:00', 'subject_id' => $mapelB->id]), 'bukan milik lembaga', '2.12 Mapel milik sekolah lain ditolak');
        $jIpaRabu = $jadwal(['day_of_week' => 'rabu', 'start_time' => '07:00', 'end_time' => '08:20', 'subject_id' => $ipa->id, 'teacher_user_id' => $guru2->id]);

        // ---------- 3. Absensi per jam pelajaran & jurnal ----------
        $this->newLine();
        $this->line('<comment>-- 3. Absensi per jam pelajaran & jurnal --</comment>');
        $senin = '2026-12-14';
        $absen->setStudentStatus($siswa['Ahmad'], $senin, 'hadir');
        $absen->setStudentStatus($siswa['Budi'], $senin, 'izin', 'Acara keluarga');
        $absen->setStudentStatus($siswa['Dewi'], $senin, 'terlambat');
        // Citra belum tap gerbang

        $hariIni = $pelajaran->jadwalKelas($k7a, $senin);
        $this->cek($hariIni->pluck('subject.name')->all() === ['Matematika', 'IPA'], '3.1 Jadwal kelas 7A hari Senin: Matematika lalu IPA', json_encode($hariIni->pluck('subject.name')));
        $this->cek($pelajaran->jadwalGuru($guru1, $senin)->pluck('id')->all() === [$jMtk->id] && $pelajaran->jadwalKelas($k7a, '2026-12-07')->isEmpty(),
            '3.2 Jadwal Guru Satu hari Senin hanya Matematika 7A; tanggal libur tidak punya jadwal');

        $sesi = $pelajaran->bukaSesi($jMtk, $senin, $guru1);
        $daftar = LessonAttendance::where('lesson_session_id', $sesi->id)->get()->keyBy('student_id');
        $st = fn (string $n) => $daftar->get($siswa[$n]->id);
        $this->cek($sesi->status === 'terlaksana' && (int) $sesi->taught_by_user_id === $guru1->id && $daftar->count() === 4 && !$daftar->has($eko->id),
            '3.3 Sesi dibuka guru pengampu: 4 siswa 7A masuk daftar, siswa 7B tidak', "jumlah={$daftar->count()}");
        $this->cek($st('Ahmad')->status === 'hadir' && !$st('Ahmad')->no_gate_tap
            && $st('Budi')->status === 'izin' && $st('Budi')->source === 'otomatis'
            && $st('Citra')->status === 'hadir' && $st('Citra')->no_gate_tap
            && $st('Dewi')->status === 'hadir',
            '3.4 Isian awal mengikuti absensi harian: izin terbawa, terlambat gerbang = hadir, belum tap diberi tanda', json_encode($daftar->map->only(['status', 'source', 'no_gate_tap'])));

        $pelajaran->aturKehadiran($sesi, $siswa['Citra'], 'alpa', $guru1, 'Tidak ada di kelas');
        $absen->setStudentStatus($siswa['Citra'], $senin, 'sakit');
        $absen->setStudentStatus($siswa['Ahmad'], $senin, 'izin', 'Dijemput');
        $pelajaran->bukaSesi($jMtk, $senin, $guru1);
        $daftar = LessonAttendance::where('lesson_session_id', $sesi->id)->get()->keyBy('student_id');
        $st = fn (string $n) => $daftar->get($siswa[$n]->id); // fn menyalin $daftar saat dibuat, jadi dibuat ulang
        $this->cek($st('Citra')->status === 'alpa' && $st('Citra')->source === 'guru' && $st('Citra')->notes === 'Tidak ada di kelas' && $st('Ahmad')->status === 'izin',
            '3.5 Buka ulang: isian bawaan ikut absensi harian terbaru, isian guru TIDAK ditimpa', json_encode([$st('Citra')->status, $st('Ahmad')->status]));

        $this->harusGagal(fn () => $pelajaran->aturBanyak($sesi, [$siswa['Dewi']->id => 'terlambat', $siswa['Ahmad']->id => 'bolos'], $guru1), 'tidak dikenal', '3.6 Status salah ditolak');
        $this->cek(LessonAttendance::where('lesson_session_id', $sesi->id)->where('student_id', $siswa['Dewi']->id)->value('status') === 'hadir', '3.7 ... dan tidak ada yang tersimpan sebagian (Dewi tetap hadir)');
        $this->harusGagal(fn () => $pelajaran->aturKehadiran($sesi, $eko, 'hadir', $guru1), 'bukan peserta', '3.8 Siswa kelas lain tidak bisa diisi di sesi ini');
        $this->harusGagal(fn () => $pelajaran->isiJurnal($sesi, '   ', null, $guru1), 'wajib', '3.9 Materi jurnal wajib diisi');
        $pelajaran->isiJurnal($sesi, 'Persamaan  linear satu variabel', 'Latihan hal. 45', $guru1);
        $this->cek($sesi->fresh()->topic === 'Persamaan linear satu variabel' && $sesi->fresh()->notes === 'Latihan hal. 45', '3.10 Jurnal mengajar tersimpan (materi & catatan)');

        $this->harusGagal(fn () => $pelajaran->bukaSesi($jMtk, $senin, $guru2), 'Hanya guru pengampu', '3.11 Guru lain tanpa status pengganti tidak bisa membuka sesi');
        $this->harusGagal(fn () => $pelajaran->aturKehadiran($sesi, $siswa['Dewi'], 'alpa', $guru2), 'Hanya guru pengampu', '3.12 Guru lain tidak bisa mengubah daftar hadir');
        $this->harusGagal(fn () => $pelajaran->bukaSesi($jMtk, '2026-12-15', $guru1), 'bukan hari Senin', '3.13 Tanggal yang harinya tidak sesuai jadwal ditolak');
        $this->harusGagal(fn () => $pelajaran->bukaSesi($jIpaRabu, '2026-12-16', $guru2), 'belum tiba', '3.14 Pertemuan yang belum tiba tidak bisa diisi');
        $this->harusGagal(fn () => $pelajaran->bukaSesi($jMtk, '2026-12-07', $admin), 'libur', '3.15 Tanggal libur tidak bisa diisi');
        $this->harusGagal(fn () => $pelajaran->bukaSesi($jMtk, '2026-11-30', $guru1), 'lebih dari 7 hari', '3.16 Guru tidak bisa mengisi pertemuan lebih dari 7 hari lalu');
        $sesiLama = $pelajaran->bukaSesi($jMtk, '2026-11-30', $admin);
        $this->cek($sesiLama->status === 'terlaksana' && (int) $sesiLama->taught_by_user_id === $guru1->id, '3.17 Admin boleh mengisi pertemuan lama (tercatat diajar guru pengampu)');
        $this->harusGagal(fn () => $pelajaran->bukaSesi($jMtk, '2026-07-06', $admin), 'di luar semester', '3.18 Tanggal di luar semester ditolak');

        $sesiIpa = $pelajaran->bukaSesi($jIpa, $senin, $guru3, true);
        $pelajaran->isiJurnal($sesiIpa, 'Klasifikasi makhluk hidup', null, $guru3);
        $this->cek($sesiIpa->status === 'diganti' && (int) $sesiIpa->taught_by_user_id === $guru3->id && (int) $sesiIpa->teacher_user_id === $guru2->id
            && LessonAttendance::where('lesson_session_id', $sesiIpa->id)->count() === 4,
            '3.19 Guru pengganti membuka sesi: status "diganti", tercatat siapa yang mengajar');
        $pelajaran->aturKehadiran($sesiIpa->fresh(), $siswa['Dewi'], 'terlambat', $guru2);
        $this->cek(LessonAttendance::where('lesson_session_id', $sesiIpa->id)->where('student_id', $siswa['Dewi']->id)->value('status') === 'terlambat', '3.20 Guru pengampu asli tetap boleh mengoreksi sesi yang digantikan');

        $this->harusGagal(fn () => $pelajaran->tandaiKosong($jMtk, '2026-11-30', ' ', $admin), 'Alasan', '3.21 Menandai pelajaran kosong wajib dengan alasan');
        $kosong = $pelajaran->tandaiKosong($jMtk, '2026-11-30', 'Rapat guru', $admin);
        $this->cek($kosong->id === $sesiLama->id && $kosong->status === 'kosong' && $kosong->notes === 'Rapat guru' && $kosong->attendances()->count() === 0,
            '3.22 Pelajaran ditandai kosong: daftar hadir dihapus, alasan tersimpan');
        $this->harusGagal(fn () => $pelajaran->isiJurnal($kosong, 'Materi', null, $admin), 'ditandai kosong', '3.23 Jurnal tidak bisa diisi pada pertemuan kosong');
        $buka = $pelajaran->bukaSesi($jMtk, '2026-11-30', $admin);
        $this->cek($buka->status === 'terlaksana' && $buka->notes === null && $buka->attendances()->count() === 4, '3.24 Pertemuan kosong bisa dibuka lagi (daftar hadir terisi ulang)');

        $logCitra = AuditLog::where('auditable_type', (new LessonAttendance())->getMorphClass())->where('related_id', $siswa['Citra']->id)->where('event', 'updated')->get();
        $this->cek($logCitra->contains(fn ($l) => ($l->new_values['status'] ?? null) === 'alpa' && ($l->old_values['status'] ?? null) === 'hadir'),
            '3.25 Perubahan kehadiran per jam pelajaran tercatat di audit log siswa');

        // ---------- 4. Rekap ----------
        $this->newLine();
        $this->line('<comment>-- 4. Rekap --</comment>');
        $rekap = collect($pelajaran->rekapMapel($k7a, '2026-11-01', '2026-12-15'));
        $citraMtk = $rekap->first(fn ($r) => $r['nama'] === 'Citra' && $r['mapel'] === 'Matematika');
        $budiMtk = $rekap->first(fn ($r) => $r['nama'] === 'Budi' && $r['mapel'] === 'Matematika');
        $dewiIpa = $rekap->first(fn ($r) => $r['nama'] === 'Dewi' && $r['mapel'] === 'IPA');
        $this->cek($citraMtk && $citraMtk['pertemuan'] === 2 && $citraMtk['alpa'] === 1 && $citraMtk['hadir'] === 1 && $citraMtk['persen_hadir'] === 50.0
            && $budiMtk['izin'] === 1 && $dewiIpa['terlambat'] === 1 && $dewiIpa['persen_hadir'] === 100.0,
            '4.1 Rekap per mapel: jumlah pertemuan, status, dan persen hadir per siswa', json_encode([$citraMtk, $budiMtk]));

        $guru = collect($pelajaran->rekapGuru($a, '2026-11-30', '2026-12-15'))->keyBy('_user_id');
        $g1 = $guru->get($guru1->id);
        $g2 = $guru->get($guru2->id);
        $g3 = $guru->get($guru3->id);
        $this->cek($g1 && $g1['jadwal'] === 2 && $g1['terlaksana'] === 2 && $g1['belum_diisi'] === 0 && $g1['persen_terisi'] === 100.0,
            '4.2 Rekap Guru Satu: 2 jadwal Senin (tanggal libur tidak dihitung), semuanya terisi', json_encode($g1));
        $this->cek($g2 && $g2['jadwal'] === 4 && $g2['digantikan'] === 1 && $g2['belum_diisi'] === 3 && $g2['persen_terisi'] === 25.0,
            '4.3 Rekap Guru Dua: 4 jadwal (Senin & Rabu), 1 digantikan, 3 belum diisi', json_encode($g2));
        $this->cek($g3 && $g3['menggantikan'] === 1 && $g3['jadwal'] === 0, '4.4 Rekap Guru Tiga: tercatat 1 kali menggantikan', json_encode($g3));

        $jurnal = $pelajaran->daftarJurnal($a, $senin, $senin, $k7a->id);
        $this->cek(count($jurnal) === 2 && $jurnal[0]['materi'] === 'Persamaan linear satu variabel' && $jurnal[1]['status'] === 'diganti' && $jurnal[1]['diajar_oleh'] === 'Guru Tiga',
            '4.5 Daftar jurnal kelas 7A urut jam: materi, status, dan guru yang mengajar', json_encode(array_map(fn ($j) => [$j['mapel'], $j['status']], $jurnal)));

        $kode = Artisan::call('school:lesson-report', ['jenis' => 'guru', '--company' => (string) $a, '--from' => '2026-11-30', '--to' => '2026-12-15']);
        $keluar = Artisan::output();
        $kode2 = Artisan::call('school:schedule', ['--company' => (string) $a, '--class' => '7A']);
        $keluar2 = Artisan::output();
        $this->cek($kode === 0 && str_contains($keluar, 'Guru Satu') && $kode2 === 0 && str_contains($keluar2, 'Matematika') && str_contains($keluar2, 'Senin'),
            '4.6 Perintah school:lesson-report & school:schedule berjalan', mb_substr($keluar . $keluar2, 0, 200));

        // ---------- 5. Impor jadwal ----------
        $this->newLine();
        $this->line('<comment>-- 5. Impor jadwal --</comment>');
        $impor = app(ScheduleImportService::class);
        $judul = "Jadwal Pelajaran Semester Ganjil;;;\r\nkelas;hari;jam_ke;mulai;selesai;mapel;kode_mapel;guru;ruang\r\n";
        file_put_contents($this->temp('jadwal.csv'), $judul
            . "7B;Selasa;1-2;07:00;08:20;Matematika;MTK;{$guru1->email};R-7B\r\n"
            . "7B;Selasa;3;08:20;09:00;Bahasa Arab;BAR;Guru Dua;\r\n");
        $jumlahJadwal = ClassSchedule::count();
        $h = $impor->import($a, $this->temp('jadwal.csv'), true);
        $this->cek(!$h['disimpan'] && str_contains(implode(' ', $h['errors']), 'belum ada') && ClassSchedule::count() === $jumlahJadwal,
            '5.1 Mapel yang belum ada ditolak bila tidak memakai opsi buat mapel; tidak ada yang tersimpan', implode(' | ', $h['errors']));
        $h = $impor->import($a, $this->temp('jadwal.csv'), false, ['buat_mapel' => true]);
        $this->cek(!$h['errors'] && $h['dibuat'] === 2 && $h['mapel_baru'] === 1 && ClassSchedule::count() === $jumlahJadwal && !Subject::where('name', 'Bahasa Arab')->exists(),
            '5.2 Uji coba: semua baris diperiksa (termasuk mapel baru) tetapi tidak ada yang disimpan', json_encode($h));
        $h = $impor->import($a, $this->temp('jadwal.csv'), true, ['buat_mapel' => true]);
        $arab = Subject::where('name', 'Bahasa Arab')->first();
        $this->cek($h['disimpan'] && $h['dibuat'] === 2 && $arab?->code === 'BAR' && ClassSchedule::where('school_class_id', $k7b->id)->where('is_active', true)->count() === 2,
            '5.3 Impor dengan --buat-mapel menyimpan 2 jadwal 7B dan membuat mapel Bahasa Arab', json_encode($h['errors']));

        file_put_contents($this->temp('bentrok.csv'), $judul
            . "7B;Kamis;;07:00;08:00;MTK;;{$guru1->email};\r\n"
            . "7A;Kamis;;07:30;08:30;Matematika;;{$guru1->email};\r\n"
            . "7C;Kamis;;09:00;10:00;IPA;;Guru Dua;\r\n"
            . "7A;Senen;;10:00;11:00;IPA;;Guru Dua;\r\n"
            . "7A;Jumat;;10:00;11:00;IPA;;Guru Tak Ada;\r\n");
        $jumlahJadwal = ClassSchedule::count();
        $h = $impor->import($a, $this->temp('bentrok.csv'), true);
        $semua = implode(' | ', $h['errors']);
        $this->cek(!$h['disimpan'] && ClassSchedule::count() === $jumlahJadwal && count($h['errors']) === 4 && str_contains($semua, 'Bentrok: Guru Satu')
            && str_contains($semua, 'kelas "7C" tidak ada') && str_contains($semua, 'Hari "Senen"') && str_contains($semua, 'guru "Guru Tak Ada" tidak ditemukan'),
            '5.4 Bentrok di dalam file sendiri, kelas/hari/guru salah dilaporkan per baris; tidak ada yang tersimpan', $semua);

        file_put_contents($this->temp('ganti.csv'), "kelas;hari;mulai;selesai;mapel;guru\r\n7B;Selasa;07:00;08:30;Matematika;{$guru1->email}\r\n");
        $h = $impor->import($a, $this->temp('ganti.csv'), true, ['ganti' => true]);
        $this->cek($h['disimpan'] && $h['dinonaktifkan'] === 2 && $h['dibuat'] === 1 && ClassSchedule::where('school_class_id', $k7b->id)->where('is_active', true)->count() === 1
            && ClassSchedule::where('school_class_id', $k7a->id)->where('semester_id', $ganjil->id)->where('is_active', true)->count() === 3,
            '5.5 Opsi ganti: jadwal lama 7B dinonaktifkan lalu diganti; jadwal kelas lain tidak tersentuh', json_encode($h));
    }

    // =================================================================
    // Pembantu
    // =================================================================

    private function temp(string $nama): string
    {
        $path = rtrim(sys_get_temp_dir(), '\\/') . DIRECTORY_SEPARATOR . 'uji_s7c_' . getmypid() . '_' . $nama;
        if (!in_array($path, $this->fileUji, true)) {
            $this->fileUji[] = $path;
        }

        return $path;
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
        foreach (self::HITUNG as $tabel) {
            $hasil[$tabel] = Schema::hasTable($tabel) ? DB::table($tabel)->count() : -1;
        }

        return $hasil;
    }

    private function buatLembaga(string $nama): int
    {
        return (int) DB::table('companies')->insertGetId([
            'name'       => $nama,
            'email'      => 'uji-s7c-' . Str::lower(Str::random(8)) . '@sekolah.test',
            'address'    => 'Alamat uji S7c',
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
            'email'      => 'uji-s7c-' . Str::lower(Str::random(8)) . '@sekolah.test',
            'role'       => $role,
            'company_id' => $companyId,
            'is_active'  => true,
            'password'   => 'rahasia-uji-s7c',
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
