<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * C17: QR dinamis + kondisi alat scan (ESP32-CAM) + update firmware jarak jauh (OTA).
 *   company_scan_settings.qr_mode : kartu_dan_aplikasi (bawaan, kartu cetak tetap berlaku) / hanya_aplikasi
 *   company_scan_stations         : versi firmware, baterai, antrean, sinyal, status OTA (semua boleh kosong)
 * Hanya MENAMBAH kolom; data lama tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('company_scan_settings', 'qr_mode')) {
            Schema::table('company_scan_settings', function (Blueprint $table) {
                $table->string('qr_mode', 20)->default('kartu_dan_aplikasi')->after('min_out_minutes')
                    ->comment('kartu_dan_aplikasi: kartu cetak & QR aplikasi; hanya_aplikasi: hanya QR dinamis aplikasi');
            });
        }

        if (! Schema::hasColumn('company_scan_stations', 'firmware_build')) {
            Schema::table('company_scan_stations', function (Blueprint $table) {
                $table->unsignedInteger('firmware_build')->nullable()->after('last_ip');
                $table->string('firmware_version', 30)->nullable()->after('firmware_build');
                $table->unsignedTinyInteger('battery_pct')->nullable()->after('firmware_version')->comment('0-100, kosong = tanpa modul baterai');
                $table->boolean('charging')->nullable()->after('battery_pct');
                $table->unsignedInteger('pending_scans')->nullable()->after('charging')->comment('antrean offline di alat');
                $table->smallInteger('rssi')->nullable()->after('pending_scans')->comment('kekuatan sinyal Wi-Fi (dBm)');
                $table->timestamp('status_at')->nullable()->after('rssi');
                $table->string('ota_channel', 20)->default('qr-cam')->after('status_at');
                $table->string('ota_status', 20)->nullable()->after('ota_channel');
                $table->string('ota_message', 255)->nullable()->after('ota_status');
                $table->timestamp('ota_at')->nullable()->after('ota_message');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('company_scan_stations', 'firmware_build')) {
            Schema::table('company_scan_stations', function (Blueprint $table) {
                $table->dropColumn(['firmware_build', 'firmware_version', 'battery_pct', 'charging', 'pending_scans', 'rssi', 'status_at', 'ota_channel', 'ota_status', 'ota_message', 'ota_at']);
            });
        }
        if (Schema::hasColumn('company_scan_settings', 'qr_mode')) {
            Schema::table('company_scan_settings', function (Blueprint $table) {
                $table->dropColumn('qr_mode');
            });
        }
    }
};
