<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S5a: peserta kegiatan (untuk kegiatan dengan cakupan "anggota"). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('school_activity_id')->constrained('school_activities')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->date('joined_at')->nullable();
            $table->date('left_at')->nullable()->comment('kosong = masih aktif');
            $table->timestamps();

            $table->unique(['school_activity_id', 'student_id']);
            $table->index('student_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_members');
    }
};
