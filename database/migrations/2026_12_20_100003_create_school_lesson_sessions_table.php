<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S7c: satu pertemuan pelajaran pada satu tanggal = jurnal mengajar.
 * Kelas, mapel, guru, dan jam disalin dari jadwal supaya riwayat tetap utuh walaupun jadwal diubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_lesson_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('class_schedule_id')->nullable()->constrained('school_class_schedules')->nullOnDelete();
            $table->foreignId('semester_id')->constrained('semesters')->cascadeOnDelete();
            $table->foreignId('school_class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('school_subjects')->restrictOnDelete();
            $table->foreignId('teacher_user_id')->nullable()->constrained('users')->nullOnDelete()->comment('guru sesuai jadwal');
            $table->foreignId('taught_by_user_id')->nullable()->constrained('users')->nullOnDelete()->comment('guru yang benar-benar mengajar');
            $table->date('date');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('status', 20)->comment('terlaksana, diganti, kosong');
            $table->string('topic', 255)->nullable()->comment('materi');
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['class_schedule_id', 'date'], 'sch_sesi_jadwal_tanggal_unique');
            $table->index(['company_id', 'date']);
            $table->index(['school_class_id', 'date']);
            $table->index(['teacher_user_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_lesson_sessions');
    }
};
