<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S7c: kehadiran siswa per jam pelajaran (per pertemuan). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_lesson_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('lesson_session_id')->constrained('school_lesson_sessions')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('status', 20)->comment('hadir, terlambat, izin, sakit, alpa');
            $table->string('source', 20)->default('awal')->comment('awal = isian bawaan, otomatis = dari absensi harian, guru = diisi guru');
            $table->boolean('no_gate_tap')->default(false)->comment('siswa belum tap di gerbang hari itu (perlu dicek guru)');
            $table->string('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['lesson_session_id', 'student_id']);
            $table->index(['student_id', 'lesson_session_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_lesson_attendances');
    }
};
