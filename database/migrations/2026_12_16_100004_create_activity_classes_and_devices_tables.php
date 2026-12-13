<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S5a:
 * - activity_classes : kelas peserta (untuk kegiatan dengan cakupan "kelas")
 * - activity_devices : perangkat mode kegiatan yang melayani kegiatan ini.
 *   Perangkat kegiatan yang tidak dihubungkan ke kegiatan mana pun melayani semua kegiatan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('school_activity_id')->constrained('school_activities')->cascadeOnDelete();
            $table->foreignId('school_class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['school_activity_id', 'school_class_id']);
        });

        Schema::create('activity_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('school_activity_id')->constrained('school_activities')->cascadeOnDelete();
            $table->foreignId('school_device_id')->constrained('school_devices')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['school_activity_id', 'school_device_id']);
            $table->index('school_device_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_devices');
        Schema::dropIfExists('activity_classes');
    }
};
