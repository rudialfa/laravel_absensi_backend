<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S7a: hari kerja, batas pulang, dan jam alpa otomatis untuk PEGAWAI per unit. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('school_units', function (Blueprint $table) {
            $table->string('staff_work_days', 20)->nullable()->after('staff_check_out_time')->comment('kosong = sama dengan school_days');
            $table->time('staff_check_out_earliest')->nullable()->after('staff_work_days')->comment('kosong = sama dengan check_out_earliest');
            $table->time('staff_auto_absent_at')->default('12:00:00')->after('staff_check_out_earliest')->comment('pegawai belum tap sampai jam ini = alpa');
        });
    }

    public function down(): void
    {
        Schema::table('school_units', function (Blueprint $table) {
            $table->dropColumn(['staff_work_days', 'staff_check_out_earliest', 'staff_auto_absent_at']);
        });
    }
};
