<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S2: absensi harian siswa (satu baris per siswa per hari). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('school_unit_id')->constrained('school_units')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('school_class_id')->nullable()->comment('kelas saat itu')
                ->constrained('school_classes')->nullOnDelete();
            $table->date('date')->comment('tanggal lokal unit');
            $table->string('status', 20)->comment('hadir, terlambat, izin, sakit, alpa');
            $table->unsignedSmallInteger('late_minutes')->default(0);
            $table->dateTime('check_in_at')->nullable();
            $table->dateTime('check_out_at')->nullable();
            $table->foreignId('check_in_device_id')->nullable()->constrained('school_devices')->nullOnDelete();
            $table->foreignId('check_out_device_id')->nullable()->constrained('school_devices')->nullOnDelete();
            $table->boolean('check_in_offline')->default(false);
            $table->boolean('check_out_offline')->default(false);
            $table->string('source', 20)->default('rfid')->comment('rfid, manual, otomatis');
            $table->string('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['student_id', 'date']);
            $table->index(['company_id', 'date']);
            $table->index(['school_class_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_attendances');
    }
};
