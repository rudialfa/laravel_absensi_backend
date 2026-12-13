<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S1: kelas (rombel) per tahun ajaran. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('school_unit_id')->constrained('school_units')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->string('name', 50)->comment('contoh: 7A, XI IPA 2');
            $table->unsignedTinyInteger('grade_level')->comment('0 = TK, 1-12 = kelas');
            $table->string('major', 50)->nullable()->comment('jurusan (SMA/SMK)');
            $table->foreignId('homeroom_user_id')->nullable()->comment('wali kelas')
                ->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['academic_year_id', 'school_unit_id', 'name']);
            $table->index(['company_id', 'academic_year_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_classes');
    }
};
