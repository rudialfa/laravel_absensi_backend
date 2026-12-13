<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tahap S0: hapus SEMUA tabel modul sekolah lama (kiosk foto, akademik, keuangan,
 * PPDB, UKS, ekskul, asrama). Modul sekolah dibangun ulang dari nol mulai tahap S1.
 *
 * - Tabel modul company/pesantren TIDAK disentuh (tidak ada tabel company yang
 *   punya foreign key ke tabel-tabel di bawah ini, sudah dicek dari skema database).
 * - Baris catatan migration lama ikut dihapus dari tabel `migrations`, karena
 *   file migration-nya juga dipindahkan ke arsip.
 * - TIDAK BISA di-rollback. Kalau perlu kembali, pulihkan dari backup database.
 */
return new class extends Migration
{
    /** 36 tabel modul sekolah lama. */
    private const TABLES = [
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

    /** 36 file migration lama (dipindah ke arsip di BAGIAN 4). */
    private const OLD_MIGRATIONS = [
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

    public function up(): void
    {
        Schema::disableForeignKeyConstraints();

        try {
            foreach (self::TABLES as $table) {
                Schema::dropIfExists($table);
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        DB::table('migrations')->whereIn('migration', self::OLD_MIGRATIONS)->delete();
    }

    public function down(): void
    {
        throw new RuntimeException(
            'Migration S0 tidak bisa di-rollback. Pulihkan tabel sekolah lama dari backup database (BAGIAN 1.4).'
        );
    }
};
