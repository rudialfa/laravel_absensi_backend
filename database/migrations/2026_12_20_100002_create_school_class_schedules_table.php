<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S7c: jadwal pelajaran mingguan per semester.
 * Satu baris = satu kelas, satu mapel, satu guru, satu hari, satu rentang jam (boleh beberapa jam pelajaran berurutan).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_class_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('school_unit_id')->constrained('school_units')->cascadeOnDelete();
            $table->foreignId('semester_id')->constrained('semesters')->cascadeOnDelete();
            $table->foreignId('school_class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('school_subjects')->restrictOnDelete();
            $table->foreignId('teacher_user_id')->constrained('users')->cascadeOnDelete()->comment('akun guru dihapus = jadwalnya ikut terhapus; jurnal tetap ada');
            $table->unsignedTinyInteger('day_of_week')->comment('1=Senin ... 7=Minggu');
            $table->unsignedTinyInteger('period_start')->nullable()->comment('jam pelajaran ke-');
            $table->unsignedTinyInteger('period_end')->nullable();
            $table->time('start_time');
            $table->time('end_time');
            $table->string('room', 50)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['semester_id', 'day_of_week', 'school_class_id'], 'sch_jadwal_kelas_idx');
            $table->index(['semester_id', 'day_of_week', 'teacher_user_id'], 'sch_jadwal_guru_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_class_schedules');
    }
};
