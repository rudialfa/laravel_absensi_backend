<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S7b: biodata siswa standar Dapodik (semua opsional). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->string('nik', 16)->nullable()->after('nisn');
            $table->string('kk_number', 16)->nullable()->after('nik')->comment('nomor kartu keluarga');
            $table->string('religion', 20)->nullable()->after('birth_date')->comment('islam, kristen, katolik, hindu, buddha, konghucu, lainnya');
            $table->string('citizenship', 3)->default('WNI')->after('religion')->comment('WNI / WNA');
            $table->unsignedTinyInteger('child_order')->nullable()->after('citizenship')->comment('anak ke-');
            $table->string('father_name', 150)->nullable()->after('child_order');
            $table->string('mother_name', 150)->nullable()->after('father_name')->comment('nama ibu kandung');
            $table->string('living_with', 20)->nullable()->after('mother_name')->comment('orang_tua, wali, asrama, kos, panti, lainnya');
            $table->string('rt', 3)->nullable()->after('address');
            $table->string('rw', 3)->nullable()->after('rt');
            $table->string('village', 100)->nullable()->after('rw')->comment('kelurahan / desa');
            $table->string('district', 100)->nullable()->after('village')->comment('kecamatan');
            $table->string('regency', 100)->nullable()->after('district')->comment('kabupaten / kota');
            $table->string('province', 100)->nullable()->after('regency');
            $table->string('postal_code', 5)->nullable()->after('province');

            $table->unique(['company_id', 'nik']);
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'nik']);
            $table->dropColumn(['nik', 'kk_number', 'religion', 'citizenship', 'child_order', 'father_name', 'mother_name', 'living_with',
                'rt', 'rw', 'village', 'district', 'regency', 'province', 'postal_code']);
        });
    }
};
