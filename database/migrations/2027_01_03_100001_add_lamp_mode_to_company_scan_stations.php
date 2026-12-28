<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// C19: lampu flash alat scan QR (ESP32-CAM GPIO4) diatur dari server: mati / redup / terang. Bawaan: mati.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('company_scan_stations', 'lamp_mode')) {
            Schema::table('company_scan_stations', function (Blueprint $table) {
                $table->string('lamp_mode', 10)->default('mati')->after('ota_channel');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('company_scan_stations', 'lamp_mode')) {
            Schema::table('company_scan_stations', function (Blueprint $table) {
                $table->dropColumn('lamp_mode');
            });
        }
    }
};
