<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S7a: aturan jam sekolah yang menimpa jam bawaan unit.
 *
 * Contoh: "Jumat pulang 11:00" (hari = 5), "Sabtu setengah hari", "Ramadan" (rentang tanggal),
 * "Kelas 1-2 pulang 10:00" (target tingkat), "Shift siang" (target shift), "Kelas 6 masuk Sabtu sebelum ujian".
 * Kolom jam yang kosong = tidak diubah. is_school_day kosong = tidak diubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_hour_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('school_unit_id')->constrained('school_units')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('applies_to', 10)->default('siswa')->comment('siswa, pegawai, semua');
            $table->string('target', 10)->default('unit')->comment('unit, shift, tingkat, kelas');
            $table->foreignId('school_shift_id')->nullable()->constrained('school_shifts')->cascadeOnDelete();
            $table->unsignedTinyInteger('grade_level')->nullable();
            $table->foreignId('school_class_id')->nullable()->constrained('school_classes')->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week')->nullable()->comment('1=Senin ... 7=Minggu; kosong = semua hari');
            $table->date('start_date')->nullable()->comment('kosong = berlaku terus');
            $table->date('end_date')->nullable();
            $table->boolean('is_school_day')->nullable()->comment('true = masuk, false = libur, kosong = tidak diubah');
            $table->time('gate_open_at')->nullable();
            $table->time('check_in_time')->nullable();
            $table->time('late_after')->nullable();
            $table->time('check_out_earliest')->nullable();
            $table->time('check_out_time')->nullable();
            $table->time('auto_absent_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['school_unit_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_hour_rules');
    }
};
