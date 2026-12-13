<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S7d: siswa yang mencapai ambang poin pada satu periode (tahun ajaran / semester), beserta tindak lanjutnya. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_point_threshold_hits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('threshold_id')->constrained('school_point_thresholds')->cascadeOnDelete();
            $table->string('period_key', 30)->comment('tahun:{id} atau semester:{id}');
            $table->integer('total_points')->comment('total poin saat ambang tercapai');
            $table->timestamp('reached_at');
            $table->string('notify_status', 20)->default('menunggu')->comment('menunggu, terkirim, gagal, lewati');
            $table->timestamp('handled_at')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('handled_notes')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'threshold_id', 'period_key'], 'sch_ambang_siswa_periode_unique');
            $table->index(['company_id', 'handled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_point_threshold_hits');
    }
};
