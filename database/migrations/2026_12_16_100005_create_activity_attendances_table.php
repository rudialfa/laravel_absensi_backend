<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S5a: kehadiran kegiatan, satu baris per siswa per sesi (jadwal + tanggal). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('school_activity_id')->constrained('school_activities')->cascadeOnDelete();
            $table->foreignId('activity_schedule_id')->constrained('activity_schedules')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->date('date')->comment('tanggal lokal');
            $table->string('status', 20)->comment('hadir, terlambat, izin, sakit, alpa');
            $table->unsignedSmallInteger('late_minutes')->default(0);
            $table->dateTime('tapped_at')->nullable();
            $table->foreignId('device_id')->nullable()->constrained('school_devices')->nullOnDelete();
            $table->boolean('is_offline')->default(false);
            $table->string('source', 20)->default('rfid')->comment('rfid, manual, otomatis, izin');
            $table->string('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['activity_schedule_id', 'date', 'student_id'], 'activity_attendance_unik');
            $table->index(['company_id', 'date']);
            $table->index(['student_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_attendances');
    }
};
