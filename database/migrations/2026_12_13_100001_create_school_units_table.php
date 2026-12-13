<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S1: unit/jenjang dalam satu lembaga sekolah + pengaturan absensi per unit. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('jenjang', 20)->comment('tk, sd, mi, smp, mts, sma, ma, smk, lainnya');
            $table->boolean('is_boarding')->default(false)->comment('unit pondok/berasrama');
            $table->string('npsn', 20)->nullable();
            $table->string('address')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('timezone', 64)->default('Asia/Jakarta');

            // Absensi siswa (jam lokal unit)
            $table->string('school_days', 20)->default('1,2,3,4,5')->comment('ISO: 1=Senin ... 7=Minggu');
            $table->time('gate_open_at')->default('05:30:00')->comment('tap sebelum jam ini ditolak');
            $table->time('check_in_time')->default('07:00:00');
            $table->time('late_after')->default('07:15:00')->comment('tap masuk sesudah jam ini = terlambat');
            $table->time('check_out_earliest')->default('12:00:00')->comment('tap pulang paling awal');
            $table->time('check_out_time')->default('14:00:00');
            $table->time('auto_absent_at')->default('10:00:00')->comment('belum tap sampai jam ini = alpa');
            $table->unsignedSmallInteger('tap_cooldown_seconds')->default(60)->comment('tap ganda dalam rentang ini diabaikan');

            // Absensi pegawai
            $table->time('staff_check_in_time')->default('07:00:00');
            $table->time('staff_late_after')->default('07:15:00');
            $table->time('staff_check_out_time')->default('15:00:00');

            // Notifikasi ke wali
            $table->boolean('notify_guardian_check_in')->default(true);
            $table->boolean('notify_guardian_check_out')->default(true);
            $table->boolean('notify_guardian_late')->default(true);
            $table->boolean('notify_guardian_absent')->default(true);

            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_units');
    }
};
