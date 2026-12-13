<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S2: perangkat ESP32 (pembaca RFID) milik sekolah. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('school_unit_id')->nullable()->comment('kosong = semua unit')
                ->constrained('school_units')->nullOnDelete();
            $table->string('code', 20)->unique()->comment('ID perangkat yang ditulis di ESP32, contoh: SD7K2M9Q');
            $table->string('api_key_hash', 64)->comment('sha256 dari kunci rahasia; kunci asli hanya ditampilkan sekali');
            $table->string('name', 100);
            $table->string('mode', 20)->default('gerbang')->comment('gerbang, kegiatan, asrama');
            $table->string('location', 150)->nullable();
            $table->boolean('is_active')->default(true);

            // Status (dilaporkan perangkat)
            $table->timestamp('last_seen_at')->nullable();
            $table->string('last_ip', 45)->nullable();
            $table->unsignedInteger('pending_taps')->default(0)->comment('jumlah tap di antrean offline perangkat');

            // Firmware & OTA
            $table->unsignedInteger('firmware_build')->nullable();
            $table->string('firmware_version', 30)->nullable();
            $table->string('ota_channel', 20)->default('stable');
            $table->string('ota_status', 20)->nullable()->comment('started, success, failed, skipped');
            $table->string('ota_message')->nullable();
            $table->timestamp('ota_at')->nullable();

            $table->timestamps();

            $table->index(['company_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_devices');
    }
};
