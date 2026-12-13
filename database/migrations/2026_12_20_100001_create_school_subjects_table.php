<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S7c: mata pelajaran per unit (misalnya "Matematika", "Bahasa Arab", "Fiqih"). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('school_unit_id')->constrained('school_units')->cascadeOnDelete();
            $table->string('code', 20)->nullable()->comment('kode singkat, misalnya MTK');
            $table->string('name', 100);
            $table->string('group', 50)->nullable()->comment('kelompok bebas: umum, mulok, diniyah, ...');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['school_unit_id', 'name']);
            $table->unique(['school_unit_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_subjects');
    }
};
