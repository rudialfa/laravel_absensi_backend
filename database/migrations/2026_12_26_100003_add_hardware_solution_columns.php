<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * H1: cara absen per pelanggan + paket langganan khusus pelanggan hardware.
 *   companies.attendance_solution  : software (bawaan, semua pelanggan lama), rfid, barcode
 *   subscription_plans.solution     : kosong = paket umum (semua paket lama), rfid / barcode = khusus pelanggan hardware
 * Hanya MENAMBAH kolom dengan nilai bawaan; data lama tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('attendance_solution', 20)->default('software')->after('type');
        });
        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->string('solution', 20)->nullable()->after('company_type')->index();
        });
    }

    public function down(): void
    {
        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->dropIndex(['solution']);
            $table->dropColumn('solution');
        });
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('attendance_solution');
        });
    }
};
