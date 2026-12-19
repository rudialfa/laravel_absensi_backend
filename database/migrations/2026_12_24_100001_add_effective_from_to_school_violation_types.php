<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S4a-3: poin otomatis dari absensi bisa diatur "berlaku mulai tanggal".
 * Absensi sebelum tanggal ini tidak menghasilkan poin otomatis (supaya mengaktifkan fitur di tengah tahun
 * tidak menghukum keterlambatan lama). Kosong = berlaku untuk semua tanggal.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('school_violation_types', 'effective_from')) {
            return;
        }
        Schema::table('school_violation_types', function (Blueprint $table) {
            $table->date('effective_from')->nullable()->after('auto_source')->comment('poin otomatis hanya untuk absensi mulai tanggal ini; kosong = semua tanggal');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('school_violation_types', 'effective_from')) {
            Schema::table('school_violation_types', function (Blueprint $table) {
                $table->dropColumn('effective_from');
            });
        }
    }
};
