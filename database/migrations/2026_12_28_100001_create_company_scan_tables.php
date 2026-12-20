<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * H3: absen company dengan scan QR kartu nama.
 *   company_scan_settings  pengaturan per perusahaan (MATI secara bawaan)
 *   company_scan_stations  stasiun scan: kios web (PC/tablet + scanner USB) atau alat (ESP32) dari inventaris
 *   company_scan_logs      setiap scan (diterima / ditolak), untuk riwayat & anti dobel
 *   attendances            + cara absen masuk/pulang (app / qr) dan stasiun scan. Baris lama = NULL (= aplikasi HP).
 * Hanya MENAMBAH tabel & kolom; data absen lama tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_scan_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained('companies')->cascadeOnDelete();
            $table->boolean('enabled')->default(false)->comment('absen scan aktif');
            $table->string('phone_mode', 20)->default('dinas_luar')->comment('dinas_luar: absen HP hanya saat dinas luar; bebas: HP tetap boleh');
            $table->boolean('kiosk_photo')->default(true)->comment('kios memotret dengan webcam saat scan');
            $table->unsignedSmallInteger('min_out_minutes')->default(60)->comment('jeda minimal masuk -> pulang');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('company_scan_stations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('kind', 10)->default('kiosk')->comment('kiosk, device');
            $table->foreignId('hardware_device_id')->nullable()->unique()->constrained('hardware_devices')->nullOnDelete();
            $table->char('key_hash', 64)->unique()->comment('sha256 kunci stasiun; kunci asli hanya ditampilkan sekali');
            $table->string('key_hint', 8)->comment('4 karakter awal kunci, untuk mengenali');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_seen_at')->nullable();
            $table->string('last_ip', 45)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'is_active']);
        });

        Schema::create('company_scan_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('station_id')->nullable()->constrained('company_scan_stations')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('attendance_id')->nullable()->constrained('attendances')->nullOnDelete();
            $table->string('result', 12)->comment('masuk, pulang, ulang, ditolak');
            $table->string('reason', 40)->nullable()->comment('alasan ditolak / ulang');
            $table->string('client_ref', 64)->nullable()->comment('nomor scan dari alat, anti kirim dobel (offline)');
            $table->string('photo', 255)->nullable();
            $table->dateTime('scanned_at');
            $table->timestamps();
            $table->unique(['station_id', 'client_ref']);
            $table->index(['company_id', 'scanned_at']);
            $table->index(['user_id', 'scanned_at']);
        });

        Schema::table('attendances', function (Blueprint $table) {
            $table->string('in_method', 10)->nullable()->after('marked_by')->comment('NULL/app = aplikasi HP, qr = scan kartu');
            $table->string('out_method', 10)->nullable()->after('in_method');
            $table->foreignId('in_station_id')->nullable()->after('out_method')->constrained('company_scan_stations')->nullOnDelete();
            $table->foreignId('out_station_id')->nullable()->after('in_station_id')->constrained('company_scan_stations')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropForeign(['in_station_id']);
            $table->dropForeign(['out_station_id']);
            $table->dropColumn(['in_method', 'out_method', 'in_station_id', 'out_station_id']);
        });
        Schema::dropIfExists('company_scan_logs');
        Schema::dropIfExists('company_scan_stations');
        Schema::dropIfExists('company_scan_settings');
    }
};
