<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S7b: biodata pegawai standar Dapodik (semua opsional). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('school_staff', function (Blueprint $table) {
            $table->string('nik', 16)->nullable()->after('nip');
            $table->string('nuptk', 16)->nullable()->after('nik');
            $table->char('gender', 1)->nullable()->after('nuptk')->comment('L / P');
            $table->string('birth_place', 100)->nullable()->after('gender');
            $table->date('birth_date')->nullable()->after('birth_place');
            $table->string('religion', 20)->nullable()->after('birth_date');
            $table->string('education_level', 10)->nullable()->after('religion')->comment('sd, smp, sma, d1-d4, s1, s2, s3, lainnya');

            $table->unique(['company_id', 'nik']);
            $table->unique(['company_id', 'nuptk']);
        });
    }

    public function down(): void
    {
        Schema::table('school_staff', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'nik']);
            $table->dropUnique(['company_id', 'nuptk']);
            $table->dropColumn(['nik', 'nuptk', 'gender', 'birth_place', 'birth_date', 'religion', 'education_level']);
        });
    }
};
