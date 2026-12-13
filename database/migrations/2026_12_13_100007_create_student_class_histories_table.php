<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S1: riwayat kelas siswa (naik kelas, pindah kelas, lulus). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_class_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('school_class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->date('started_at');
            $table->date('ended_at')->nullable()->comment('kosong = masih di kelas ini');
            $table->string('reason', 20)->default('masuk')->comment('masuk, naik, tinggal, pindah_kelas, lulus, keluar');
            $table->timestamps();

            $table->unique(['student_id', 'school_class_id']);
            $table->index(['student_id', 'ended_at']);
            $table->index(['company_id', 'academic_year_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_class_histories');
    }
};
