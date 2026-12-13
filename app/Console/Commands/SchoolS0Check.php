<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Tahap S0: pemeriksa pembersihan modul sekolah lama.
 *
 *   php artisan school:s0-check --snapshot   (SEBELUM S0: simpan jumlah data company)
 *   php artisan school:s0-check              (SESUDAH S0: periksa semuanya, target "Gagal: 0")
 *
 * Perintah ini hanya MEMBACA. Satu-satunya file yang ditulis adalah
 * storage/app/s0_snapshot.json (saat --snapshot).
 */
class SchoolS0Check extends Command
{
    protected $signature = 'school:s0-check {--snapshot : Simpan jumlah data company SEBELUM tahap S0 dimulai}';

    protected $description = 'Tahap S0: periksa modul sekolah lama sudah bersih dan data company tidak berubah';

    private const SNAPSHOT_FILE = 's0_snapshot.json';

    private const DROP_MIGRATION = '2026_12_12_000001_drop_legacy_school_tables';

    /** Tabel yang isinya memang berubah-ubah sendiri: tidak ikut dibandingkan. */
    private const IGNORE_TABLES = [
        'migrations',
        'jobs',
        'failed_jobs',
        'job_batches',
        'personal_access_tokens',
        'password_reset_tokens',
        'sessions',
        'cache',
        'cache_locks',
    ];

    /** Tabel log/notifikasi yang wajar bertambah sendiri: hanya ditampilkan, tidak membuat gagal. */
    private const INFO_ONLY_TABLES = ['audit_logs', 'app_notifications', 'broadcast_notifications'];

    private const LEGACY_TABLES = [
        'academic_events',
        'assignment_submissions',
        'assignments',
        'attendance_devices',
        'bill_payments',
        'bill_types',
        'boarding_permissions',
        'class_promotions',
        'class_rooms',
        'class_teachers',
        'curricula',
        'curriculum_subjects',
        'dormitories',
        'dormitory_rooms',
        'extracurricular_attendances',
        'extracurricular_members',
        'extracurriculars',
        'grades',
        'health_records',
        'learning_materials',
        'lesson_schedules',
        'mutabaah_records',
        'ppdb_applicants',
        'ppdb_periods',
        'ppdb_test_scores',
        'room_assignments',
        'student_achievements',
        'student_attendances',
        'student_bills',
        'student_guardians',
        'student_mutations',
        'student_permissions',
        'students',
        'subjects',
        'tahfidz_setorans',
        'uks_visits',
    ];

    private const LEGACY_MIGRATIONS = [
        '2026_08_19_144628_create_class_rooms_table',
        '2026_08_20_134944_create_students_table',
        '2026_08_20_135003_create_student_guardians_table',
        '2026_08_20_135018_create_class_teachers_table',
        '2026_08_20_135033_create_attendance_devices_table',
        '2026_08_20_135043_create_student_attendances_table',
        '2026_08_20_135051_create_student_permissions_table',
        '2026_09_05_083833_create_dormitories_table',
        '2026_09_05_083851_create_dormitory_rooms_table',
        '2026_09_05_083901_create_room_assignments_table',
        '2026_09_06_204559_create_tahfidz_setorans_table',
        '2026_09_06_204628_create_mutabaah_records_table',
        '2026_09_07_085405_create_boarding_permissions_table',
        '2026_09_07_213705_create_subjects_table',
        '2026_09_08_073556_create_curricula_table',
        '2026_09_08_073609_create_curriculum_subjects_table',
        '2026_09_08_094754_create_lesson_schedules_table',
        '2026_09_08_100739_create_academic_events_table',
        '2026_09_08_112656_create_grades_table',
        '2026_09_09_085045_create_class_promotions_table',
        '2026_09_09_091038_create_learning_materials_table',
        '2026_09_09_091052_create_assignments_table',
        '2026_09_09_091103_create_assignment_submissions_table',
        '2026_09_10_130502_create_bill_types_table',
        '2026_09_10_130510_create_student_bills_table',
        '2026_09_10_130527_create_bill_payments_table',
        '2026_09_10_154331_create_student_mutations_table',
        '2026_09_10_163142_create_ppdb_periods_table',
        '2026_09_10_163156_create_ppdb_applicants_table',
        '2026_09_10_163206_create_ppdb_test_scores_table',
        '2026_09_11_081938_create_health_records_table',
        '2026_09_11_081946_create_uks_visits_table',
        '2026_09_11_082957_create_extracurriculars_table',
        '2026_09_11_083008_create_extracurricular_members_table',
        '2026_09_11_083018_create_extracurricular_attendances_table',
        '2026_09_11_083028_create_student_achievements_table',
    ];

    /** File & folder yang harus sudah dipindah ke arsip (path relatif dari folder proyek). */
    private const LEGACY_PATHS = [
        'app/Http/Controllers/Api/School',
        'app/Http/Controllers/Web/SuperAdmin/School',
        'app/Http/Controllers/Web/SuperAdmin/Boarding',
        'app/Http/Requests/School',
        'app/Enums/School',
        'resources/views/pages/superadmin/school',
        'resources/views/pages/superadmin/boarding',
        'app/Models/AcademicEvent.php',
        'app/Policies/AcademicEventPolicy.php',
        'app/Models/Assignment.php',
        'app/Policies/AssignmentPolicy.php',
        'app/Models/AssignmentSubmission.php',
        'app/Policies/AssignmentSubmissionPolicy.php',
        'app/Models/AttendanceDevice.php',
        'app/Policies/AttendanceDevicePolicy.php',
        'database/factories/AttendanceDeviceFactory.php',
        'app/Models/BillPayment.php',
        'app/Models/BillType.php',
        'app/Policies/BillTypePolicy.php',
        'app/Models/BoardingPermission.php',
        'app/Policies/BoardingPermissionPolicy.php',
        'app/Models/ClassPromotion.php',
        'app/Policies/ClassPromotionPolicy.php',
        'app/Models/ClassRoom.php',
        'app/Policies/ClassRoomPolicy.php',
        'database/factories/ClassRoomFactory.php',
        'app/Models/ClassTeacher.php',
        'app/Models/Curriculum.php',
        'app/Policies/CurriculumPolicy.php',
        'app/Models/CurriculumSubject.php',
        'app/Models/Dormitory.php',
        'app/Policies/DormitoryPolicy.php',
        'app/Models/DormitoryRoom.php',
        'app/Policies/DormitoryRoomPolicy.php',
        'app/Models/Extracurricular.php',
        'app/Policies/ExtracurricularPolicy.php',
        'app/Models/ExtracurricularAttendance.php',
        'app/Models/ExtracurricularMember.php',
        'app/Models/Grade.php',
        'app/Policies/GradePolicy.php',
        'app/Models/HealthRecord.php',
        'app/Policies/HealthRecordPolicy.php',
        'app/Models/LearningMaterial.php',
        'app/Policies/LearningMaterialPolicy.php',
        'app/Models/LessonSchedule.php',
        'app/Policies/LessonSchedulePolicy.php',
        'app/Models/MutabaahRecord.php',
        'app/Policies/MutabaahRecordPolicy.php',
        'app/Models/PpdbApplicant.php',
        'app/Policies/PpdbApplicantPolicy.php',
        'app/Models/PpdbPeriod.php',
        'app/Policies/PpdbPeriodPolicy.php',
        'app/Models/PpdbTestScore.php',
        'app/Models/RoomAssignment.php',
        'app/Models/Student.php',
        'app/Policies/StudentPolicy.php',
        'database/factories/StudentFactory.php',
        'app/Models/StudentAchievement.php',
        'app/Models/StudentAttendance.php',
        'database/factories/StudentAttendanceFactory.php',
        'app/Models/StudentBill.php',
        'app/Policies/StudentBillPolicy.php',
        'app/Models/StudentGuardian.php',
        'app/Models/StudentMutation.php',
        'app/Policies/StudentMutationPolicy.php',
        'app/Models/StudentPermission.php',
        'app/Policies/StudentPermissionPolicy.php',
        'database/factories/StudentPermissionFactory.php',
        'app/Models/Subject.php',
        'app/Policies/SubjectPolicy.php',
        'app/Models/TahfidzSetoran.php',
        'app/Policies/TahfidzSetoranPolicy.php',
        'app/Models/UksVisit.php',
        'app/Policies/UksVisitPolicy.php',
        'database/seeders/SchoolDemoSeeder.php',
        'config/school.php',
        'app/Console/Commands/CleanupOldAttendancePhotos.php',
        'app/Http/Middleware/VerifyDeviceToken.php',
        'database/migrations/2026_08_19_144628_create_class_rooms_table.php',
        'database/migrations/2026_08_20_134944_create_students_table.php',
        'database/migrations/2026_08_20_135003_create_student_guardians_table.php',
        'database/migrations/2026_08_20_135018_create_class_teachers_table.php',
        'database/migrations/2026_08_20_135033_create_attendance_devices_table.php',
        'database/migrations/2026_08_20_135043_create_student_attendances_table.php',
        'database/migrations/2026_08_20_135051_create_student_permissions_table.php',
        'database/migrations/2026_09_05_083833_create_dormitories_table.php',
        'database/migrations/2026_09_05_083851_create_dormitory_rooms_table.php',
        'database/migrations/2026_09_05_083901_create_room_assignments_table.php',
        'database/migrations/2026_09_06_204559_create_tahfidz_setorans_table.php',
        'database/migrations/2026_09_06_204628_create_mutabaah_records_table.php',
        'database/migrations/2026_09_07_085405_create_boarding_permissions_table.php',
        'database/migrations/2026_09_07_213705_create_subjects_table.php',
        'database/migrations/2026_09_08_073556_create_curricula_table.php',
        'database/migrations/2026_09_08_073609_create_curriculum_subjects_table.php',
        'database/migrations/2026_09_08_094754_create_lesson_schedules_table.php',
        'database/migrations/2026_09_08_100739_create_academic_events_table.php',
        'database/migrations/2026_09_08_112656_create_grades_table.php',
        'database/migrations/2026_09_09_085045_create_class_promotions_table.php',
        'database/migrations/2026_09_09_091038_create_learning_materials_table.php',
        'database/migrations/2026_09_09_091052_create_assignments_table.php',
        'database/migrations/2026_09_09_091103_create_assignment_submissions_table.php',
        'database/migrations/2026_09_10_130502_create_bill_types_table.php',
        'database/migrations/2026_09_10_130510_create_student_bills_table.php',
        'database/migrations/2026_09_10_130527_create_bill_payments_table.php',
        'database/migrations/2026_09_10_154331_create_student_mutations_table.php',
        'database/migrations/2026_09_10_163142_create_ppdb_periods_table.php',
        'database/migrations/2026_09_10_163156_create_ppdb_applicants_table.php',
        'database/migrations/2026_09_10_163206_create_ppdb_test_scores_table.php',
        'database/migrations/2026_09_11_081938_create_health_records_table.php',
        'database/migrations/2026_09_11_081946_create_uks_visits_table.php',
        'database/migrations/2026_09_11_082957_create_extracurriculars_table.php',
        'database/migrations/2026_09_11_083008_create_extracurricular_members_table.php',
        'database/migrations/2026_09_11_083018_create_extracurricular_attendances_table.php',
        'database/migrations/2026_09_11_083028_create_student_achievements_table.php',
    ];

    private const LEGACY_MODELS = [
        'AcademicEvent',
        'Assignment',
        'AssignmentSubmission',
        'AttendanceDevice',
        'BillPayment',
        'BillType',
        'BoardingPermission',
        'ClassPromotion',
        'ClassRoom',
        'ClassTeacher',
        'Curriculum',
        'CurriculumSubject',
        'Dormitory',
        'DormitoryRoom',
        'Extracurricular',
        'ExtracurricularAttendance',
        'ExtracurricularMember',
        'Grade',
        'HealthRecord',
        'LearningMaterial',
        'LessonSchedule',
        'MutabaahRecord',
        'PpdbApplicant',
        'PpdbPeriod',
        'PpdbTestScore',
        'RoomAssignment',
        'Student',
        'StudentAchievement',
        'StudentAttendance',
        'StudentBill',
        'StudentGuardian',
        'StudentMutation',
        'StudentPermission',
        'Subject',
        'TahfidzSetoran',
        'UksVisit',
    ];

    private int $lulus = 0;
    private int $gagal = 0;
    private int $peringatan = 0;

    public function handle(): int
    {
        return $this->option('snapshot') ? $this->snapshot() : $this->check();
    }

    // =================================================================
    // SNAPSHOT (sebelum S0)
    // =================================================================
    private function snapshot(): int
    {
        $path = storage_path('app/' . self::SNAPSHOT_FILE);

        if (File::exists($path)) {
            $lama = json_decode((string) File::get($path), true);
            $this->error('Snapshot sudah ada (dibuat ' . ($lama['taken_at'] ?? '?') . ').');
            $this->line('Snapshot hanya boleh dibuat SEKALI, sebelum S0. Kalau memang mau membuat ulang');
            $this->line('(misalnya S0 belum dikerjakan sama sekali), hapus dulu file ini: ' . $path);
            return self::FAILURE;
        }

        if (!Schema::hasTable('students')) {
            $this->error('Tabel sekolah lama sudah tidak ada. Snapshot harus dibuat SEBELUM migrate S0.');
            return self::FAILURE;
        }

        $schoolIds     = DB::table('companies')->where('type', 'school')->pluck('id')->map(fn($v) => (int) $v)->all();
        $schoolUserIds = $schoolIds
            ? DB::table('users')->whereIn('company_id', $schoolIds)->pluck('id')->map(fn($v) => (int) $v)->all()
            : [];

        $data = [
            'taken_at'        => now()->toIso8601String(),
            'school_ids'      => $schoolIds,
            'school_user_ids' => $schoolUserIds,
            'counts'          => $this->countAll($schoolIds, $schoolUserIds),
            'view_routes_missing' => $this->missingViewRoutes(),
        ];

        File::put($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $this->info('Snapshot tersimpan: ' . $path);
        $this->line('Lembaga sekolah lama : ' . count($schoolIds));
        $this->line('Akun di sekolah lama : ' . count($schoolUserIds));
        $this->line('Tabel company dicatat: ' . count($data['counts']));
        if ($data['view_routes_missing']) {
            $this->warn('Catatan: sudah ada ' . count($data['view_routes_missing']) . ' nama route di view yang TIDAK ADA sejak sebelum S0 (bukan akibat S0):');
            foreach ($data['view_routes_missing'] as $name => $file) {
                $this->line("  - {$name}  ({$file})");
            }
        }

        return self::SUCCESS;
    }

    // =================================================================
    // PEMERIKSAAN (sesudah S0)
    // =================================================================
    private function check(): int
    {
        $this->info('=== Pemeriksaan tahap S0: bersih-bersih modul sekolah lama ===');
        $this->newLine();

        try {
            $snap = $this->loadSnapshot();

            $this->line('<comment>-- Database --</comment>');
            $this->cekTabelLama();
            $this->cekCatatanMigration();
            $this->cekLembagaSekolah();

            $this->newLine();
            $this->line('<comment>-- File & kode --</comment>');
            $this->cekFileLama();
            $this->cekSisaReferensi();

            $this->newLine();
            $this->line('<comment>-- Route & tampilan --</comment>');
            $this->cekRoute();
            $this->cekViewRoute($snap);

            $this->newLine();
            $this->line('<comment>-- Data company tidak berubah --</comment>');
            $this->cekDataCompany($snap);
        } catch (Throwable $e) {
            $this->gagal++;
            $this->error('ERROR: ' . $e->getMessage());
            $this->line($e->getFile() . ':' . $e->getLine());
        }

        $this->newLine();
        $this->line("Lulus: {$this->lulus}");
        if ($this->peringatan) {
            $this->warn("Peringatan: {$this->peringatan} (dibaca, tapi tidak membuat gagal)");
        }
        $this->{$this->gagal ? 'error' : 'info'}("Gagal: {$this->gagal}");

        return $this->gagal ? self::FAILURE : self::SUCCESS;
    }

    private function loadSnapshot(): ?array
    {
        $path = storage_path('app/' . self::SNAPSHOT_FILE);

        if (!File::exists($path)) {
            $this->cek(false, '0. Snapshot sebelum S0 ada', 'file ' . $path . ' tidak ditemukan (BAGIAN 3.5 belum dijalankan)');
            return null;
        }

        $snap = json_decode((string) File::get($path), true);
        $this->cek(is_array($snap) && isset($snap['counts']), '0. Snapshot sebelum S0 ada (dibuat ' . ($snap['taken_at'] ?? '?') . ')', 'isi file rusak');

        return is_array($snap) ? $snap : null;
    }

    private function cekTabelLama(): void
    {
        $sisa = array_values(array_filter(self::LEGACY_TABLES, fn($t) => Schema::hasTable($t)));
        $this->cek(!$sisa, '1. Ke-36 tabel sekolah lama sudah terhapus', 'masih ada: ' . implode(', ', $sisa));

        $jalan = DB::table('migrations')->where('migration', self::DROP_MIGRATION)->exists();
        $this->cek($jalan, '2. Migration S0 (' . self::DROP_MIGRATION . ') sudah dijalankan', 'belum ada di tabel migrations, jalankan: php artisan migrate');
    }

    private function cekCatatanMigration(): void
    {
        $sisa = DB::table('migrations')->whereIn('migration', self::LEGACY_MIGRATIONS)->pluck('migration')->all();
        $this->cek(!$sisa, '3. Catatan 36 migration lama sudah hilang dari tabel migrations', count($sisa) . ' masih ada, contoh: ' . ($sisa[0] ?? ''));
    }

    private function cekLembagaSekolah(): void
    {
        $sisa = DB::table('companies')->where('type', 'school')->count();
        $this->cek($sisa === 0, '4. Lembaga sekolah lama (data demo) sudah dibersihkan', "{$sisa} lembaga type school masih ada, jalankan: php artisan school:s0-purge --force");

        $yatim = DB::table('users')->whereIn('role', ['guru', 'wali'])->count();
        if ($yatim > 0) {
            $this->peringatan++;
            $this->warn("  INFO  Masih ada {$yatim} akun role guru/wali di lembaga lain (bukan sekolah). Biarkan, kecuali memang data uji.");
        }
    }

    private function cekFileLama(): void
    {
        $sisa = array_values(array_filter(self::LEGACY_PATHS, fn($p) => File::exists(base_path($p))));
        $this->cek(!$sisa, '5. 107 file + 7 folder sekolah lama (total 224 file) sudah dipindah ke arsip', count($sisa) . ' masih ada, contoh: ' . implode(', ', array_slice($sisa, 0, 3)));

        $lain = array_values(array_filter(
            ['app/Http/Controllers/Api/School', 'app/Enums/School', 'app/Http/Requests/School'],
            fn($p) => File::isDirectory(base_path($p))
        ));
        $this->cek(!$lain, '6. Folder sekolah lama tidak ada lagi', 'masih ada: ' . implode(', ', $lain));
    }

    private function cekSisaReferensi(): void
    {
        $models = implode('|', self::LEGACY_MODELS);
        $pola = [
            '/App\\\\Models\\\\(' . $models . ')\b(?!\w)/',
            '/(?<![\w\\\\])(' . $models . ')::(class|query|where|find|findOrFail|create|firstOrCreate|updateOrCreate|with)\b/',
            '/Controllers\\\\(Api\\\\School|Web\\\\SuperAdmin\\\\School|Web\\\\SuperAdmin\\\\Boarding)\\\\/',
            '/Enums\\\\School\\\\/',
            '/Requests\\\\School\\\\/',
            '/VerifyDeviceToken|verify\.device|SchoolDemoSeeder|school:cleanup-attendance-photos|config\([\'"]school\./',
        ];

        $abaikan = [
            'app/Console/Commands/SchoolS0Check.php',
            'app/Console/Commands/SchoolS0Purge.php',
            'database/migrations/' . self::DROP_MIGRATION . '.php',
        ];

        $temuan = [];
        foreach (['app', 'routes', 'database', 'config', 'resources/views'] as $dir) {
            if (!File::isDirectory(base_path($dir))) {
                continue;
            }
            foreach (File::allFiles(base_path($dir)) as $file) {
                $rel = str_replace('\\', '/', $file->getRelativePathname());
                $rel = $dir . '/' . $rel;
                if (!str_ends_with($rel, '.php') || in_array($rel, $abaikan, true)) {
                    continue;
                }
                foreach (preg_split('/\R/', (string) File::get($file->getPathname())) as $no => $baris) {
                    foreach ($pola as $p) {
                        if (preg_match($p, $baris)) {
                            $temuan[] = $rel . ':' . ($no + 1) . '  ' . trim(mb_substr($baris, 0, 120));
                            break;
                        }
                    }
                }
            }
        }

        $this->cek(!$temuan, '7. Tidak ada kode yang masih memanggil kelas/route sekolah lama', count($temuan) . ' baris');
        foreach (array_slice($temuan, 0, 20) as $t) {
            $this->line('        ' . $t);
        }
    }

    private function cekRoute(): void
    {
        $dilarang = ['api/school', 'api/kiosk', 'api/public/ppdb', 'superadmin/school', 'superadmin/boarding'];
        $routes   = Route::getRoutes()->getRoutes();

        $sisa = [];
        $rusak = [];
        $login = false;

        foreach ($routes as $route) {
            $uri = ltrim($route->uri(), '/');

            foreach ($dilarang as $awal) {
                if ($uri === $awal || str_starts_with($uri, $awal . '/')) {
                    $sisa[] = $uri;
                }
            }

            if (str_ends_with($uri, 'auth/login')) {
                $login = true;
            }

            $aksi = $route->getActionName();
            if ($aksi !== 'Closure' && !str_starts_with($aksi, 'Closure')) {
                $kelas = explode('@', $aksi)[0];
                ob_start();
                try {
                    $ada = class_exists($kelas);
                } catch (Throwable $e) {
                    $ada = false;
                }
                $bocor = ob_get_clean();
                if (!$ada || $bocor !== '') {
                    $rusak[$kelas] = $bocor !== '' ? 'file mencetak teks (kemungkinan tanpa <?php)' : 'kelas tidak ditemukan';
                }
            }
        }

        $this->cek(!$sisa, '8. Tidak ada route /api/school, /api/kiosk, /api/public/ppdb, /superadmin/school, /superadmin/boarding', count($sisa) . ' route, contoh: ' . ($sisa[0] ?? ''));
        $this->cek(count($routes) > 50 && $login, '9. Route company masih terdaftar (' . count($routes) . ' route, ada auth/login)', 'jumlah route ' . count($routes) . ($login ? '' : ', auth/login tidak ditemukan'));

        $this->cek(!$rusak, '10. Semua controller yang dipakai route bisa dimuat', count($rusak) . ' controller bermasalah');
        foreach ($rusak as $kelas => $alasan) {
            $this->line("        {$kelas}: {$alasan}");
        }
    }

    private function cekViewRoute(?array $snap): void
    {
        $sebelum = array_keys($snap['view_routes_missing'] ?? []);
        $baru = array_diff_key($this->missingViewRoutes(), array_flip($sebelum));

        $this->cek(!$baru, '11. Tidak ada tampilan (blade) yang memanggil route yang sudah dihapus', count($baru) . ' nama route hilang');
        foreach ($baru as $nama => $file) {
            $this->line("        {$nama}  ←  {$file}");
        }
    }

    private function cekDataCompany(?array $snap): void
    {
        if (!$snap) {
            $this->cek(false, '12. Jumlah data company sama dengan sebelum S0', 'snapshot tidak ada');
            return;
        }

        $sekarang = $this->countAll($snap['school_ids'] ?? [], $snap['school_user_ids'] ?? []);
        $beda = [];
        $info = [];

        foreach ($snap['counts'] as $tabel => $lama) {
            if (!array_key_exists($tabel, $sekarang)) {
                $beda[] = "{$tabel}: tabel hilang!";
                continue;
            }
            if ($sekarang[$tabel]['count'] !== $lama['count']) {
                $teks = "{$tabel}: {$lama['count']} → {$sekarang[$tabel]['count']}";
                if ($lama['mode'] === 'total') {
                    $info[] = $teks;
                } else {
                    $beda[] = $teks;
                }
            }
        }

        $this->cek(!$beda, '12. Data company/pesantren tidak berubah (' . count($snap['counts']) . ' tabel dibandingkan)', count($beda) . ' tabel berbeda');
        foreach ($beda as $b) {
            $this->line('        ' . $b);
        }

        if ($info) {
            $this->peringatan++;
            $this->warn('  INFO  Tabel tanpa company_id/user_id yang jumlahnya berubah (biasanya karena data demo sekolah ikut terhapus, atau ada aktivitas baru):');
            foreach ($info as $i) {
                $this->line('        ' . $i);
            }
        }
    }

    // =================================================================
    // Pembantu
    // =================================================================

    /**
     * Hitung baris yang BUKAN milik sekolah lama, per tabel.
     * - companies : semua kecuali id sekolah lama
     * - users     : semua kecuali akun sekolah lama
     * - tabel dengan company_id : company_id kosong atau bukan sekolah lama
     * - tabel dengan user_id    : user_id kosong atau bukan akun sekolah lama
     * - log/notifikasi dan tabel lainnya : total (hanya informasi)
     */
    private function countAll(array $schoolIds, array $schoolUserIds): array
    {
        $sid = $schoolIds ?: [0];
        $uid = $schoolUserIds ?: [0];
        $hasil = [];

        foreach (DB::select('SHOW FULL TABLES') as $row) {
            [$tabel, $jenis] = array_values((array) $row);
            if ($jenis !== 'BASE TABLE' || in_array($tabel, self::IGNORE_TABLES, true) || in_array($tabel, self::LEGACY_TABLES, true)) {
                continue;
            }

            $kolom = Schema::getColumnListing($tabel);
            $q = DB::table($tabel);

            if (in_array($tabel, self::INFO_ONLY_TABLES, true)) {
                $mode = 'total';
            } elseif ($tabel === 'companies') {
                $q->whereNotIn('id', $sid);
                $mode = 'company';
            } elseif ($tabel === 'users') {
                $q->whereNotIn('id', $uid);
                $mode = 'user';
            } elseif (in_array('company_id', $kolom, true)) {
                $q->where(fn($w) => $w->whereNull('company_id')->orWhereNotIn('company_id', $sid));
                $mode = 'company_id';
            } elseif (in_array('user_id', $kolom, true)) {
                $q->where(fn($w) => $w->whereNull('user_id')->orWhereNotIn('user_id', $uid));
                $mode = 'user_id';
            } else {
                $mode = 'total';
            }

            $hasil[$tabel] = ['mode' => $mode, 'count' => $q->count()];
        }

        ksort($hasil);

        return $hasil;
    }

    /** Nama route di route('...') pada semua blade yang tidak terdaftar. [nama => file] */
    private function missingViewRoutes(): array
    {
        $hilang = [];
        $dir = resource_path('views');

        if (!File::isDirectory($dir)) {
            return [];
        }

        foreach (File::allFiles($dir) as $file) {
            if (!str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            preg_match_all('/route\(\s*[\'"]([A-Za-z0-9_.\-]+)[\'"]/', (string) File::get($file->getPathname()), $m);
            foreach (array_unique($m[1]) as $nama) {
                if (!Route::has($nama) && !isset($hilang[$nama])) {
                    $hilang[$nama] = 'resources/views/' . str_replace('\\', '/', $file->getRelativePathname());
                }
            }
        }

        ksort($hilang);

        return $hilang;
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
}
