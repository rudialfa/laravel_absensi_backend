<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * C18: peringatan alat scan (offline, baterai lemah, antrean menumpuk).
 *   company_scan_settings.alert_enabled : HR menerima peringatan (bawaan: ya). Superadmin selalu menerima.
 *   company_scan_stations.alert_*_at    : kapan peringatan terakhir dikirim (supaya satu kejadian = satu peringatan).
 * Hanya MENAMBAH kolom; data lama tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('company_scan_settings', 'alert_enabled')) {
            Schema::table('company_scan_settings', function (Blueprint $table) {
                $table->boolean('alert_enabled')->default(true)->after('qr_mode');
            });
        }
        if (! Schema::hasColumn('company_scan_stations', 'alert_offline_at')) {
            Schema::table('company_scan_stations', function (Blueprint $table) {
                $table->timestamp('alert_offline_at')->nullable()->after('ota_at');
                $table->timestamp('alert_battery_at')->nullable()->after('alert_offline_at');
                $table->timestamp('alert_queue_at')->nullable()->after('alert_battery_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('company_scan_stations', 'alert_offline_at')) {
            Schema::table('company_scan_stations', function (Blueprint $table) {
                $table->dropColumn(['alert_offline_at', 'alert_battery_at', 'alert_queue_at']);
            });
        }
        if (Schema::hasColumn('company_scan_settings', 'alert_enabled')) {
            Schema::table('company_scan_settings', function (Blueprint $table) {
                $table->dropColumn('alert_enabled');
            });
        }
    }
};
