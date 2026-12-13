<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S7d: catatan poin siswa (pelanggaran / prestasi), manual atau otomatis dari absensi.
 * Poin otomatis menunjuk ke baris absensi sumbernya (source_type/source_id) supaya tidak pernah dobel
 * dan bisa dibatalkan otomatis bila status absensinya dikoreksi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_student_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('violation_type_id')->constrained('school_violation_types')->restrictOnDelete();
            $table->string('category', 20)->comment('salinan dari jenis: pelanggaran / prestasi');
            $table->unsignedSmallInteger('points')->comment('salinan bobot saat dicatat');
            $table->date('date');
            $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
            $table->foreignId('semester_id')->nullable()->constrained('semesters')->nullOnDelete();
            $table->string('source', 20)->default('manual')->comment('manual / otomatis');
            $table->string('source_type', 150)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason')->nullable();
            $table->timestamps();

            $table->unique(['source_type', 'source_id', 'violation_type_id'], 'sch_poin_sumber_unique');
            $table->index(['student_id', 'date']);
            $table->index(['company_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_student_points');
    }
};
