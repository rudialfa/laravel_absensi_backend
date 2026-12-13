<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S5a: jadwal berulang kegiatan (per hari dalam minggu, atau setiap hari). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('school_activity_id')->constrained('school_activities')->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week')->nullable()->comment('ISO 1=Senin ... 7=Minggu; kosong = setiap hari');
            $table->time('start_time');
            $table->time('end_time');
            $table->timestamps();

            $table->index(['school_activity_id', 'day_of_week']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_schedules');
    }
};
