<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S7a: jadwal kerja pribadi pegawai (misalnya guru honorer yang hanya masuk Senin & Rabu).
 * Pegawai yang punya jadwal di tabel ini HANYA dianggap wajib masuk di hari yang ada di jadwalnya.
 * Pegawai tanpa jadwal mengikuti hari & jam kerja pegawai unit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week')->comment('1=Senin ... 7=Minggu');
            $table->time('check_in_time')->nullable()->comment('kosong = jam bawaan unit');
            $table->time('late_after')->nullable();
            $table->time('check_out_earliest')->nullable();
            $table->time('check_out_time')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'day_of_week']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_schedules');
    }
};
