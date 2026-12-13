<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S7d: periode penghitungan poin pelanggaran per unit: "tahun" (reset tiap tahun ajaran) atau "semester". */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('school_units', function (Blueprint $table) {
            $table->string('point_period', 10)->default('tahun')->comment('tahun / semester');
        });
    }

    public function down(): void
    {
        Schema::table('school_units', function (Blueprint $table) {
            $table->dropColumn('point_period');
        });
    }
};
