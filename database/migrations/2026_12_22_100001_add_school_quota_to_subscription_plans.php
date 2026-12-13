<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S8a: paket langganan bisa dibatasi jumlah siswa aktif dan dikhususkan untuk jenis lembaga tertentu.
 * Kedua kolom boleh kosong, jadi paket yang sudah ada (perusahaan / pesantren) tidak berubah perilakunya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->unsignedInteger('max_students')->nullable()->after('duration_days')->comment('S8a: batas siswa aktif (sekolah); kosong = tanpa batas');
            $table->string('company_type', 30)->nullable()->after('max_students')->comment('S8a: kosong = semua jenis lembaga; "school" = paket khusus sekolah');
            $table->index('company_type');
        });
    }

    public function down(): void
    {
        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->dropIndex(['company_type']);
            $table->dropColumn(['max_students', 'company_type']);
        });
    }
};
