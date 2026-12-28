<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// C20: setup alat QR lewat QR dari aplikasi HR. Kode sekali pakai (15 menit) ditukar alat dengan kunci stasiun baru.
// Yang disimpan hanya sha256 kodenya.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_scan_stations', function (Blueprint $table) {
            if (! Schema::hasColumn('company_scan_stations', 'claim_hash')) {
                $table->string('claim_hash', 64)->nullable()->after('lamp_mode')->index();
                $table->timestamp('claim_expires_at')->nullable()->after('claim_hash');
                $table->unsignedBigInteger('claim_by')->nullable()->after('claim_expires_at');
                $table->timestamp('claimed_at')->nullable()->after('claim_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('company_scan_stations', function (Blueprint $table) {
            if (Schema::hasColumn('company_scan_stations', 'claim_hash')) {
                $table->dropIndex(['claim_hash']);
                $table->dropColumn(['claim_hash', 'claim_expires_at', 'claim_by', 'claimed_at']);
            }
        });
    }
};
