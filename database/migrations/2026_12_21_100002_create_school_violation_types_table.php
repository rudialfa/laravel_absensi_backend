<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S7d: jenis pelanggaran / prestasi beserta bobot poinnya. auto_source = dipakai poin otomatis dari absensi. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_violation_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('school_unit_id')->nullable()->constrained('school_units')->cascadeOnDelete()->comment('kosong = semua unit');
            $table->string('code', 30)->nullable();
            $table->string('name', 150);
            $table->string('category', 20)->default('pelanggaran')->comment('pelanggaran / prestasi (prestasi mengurangi poin)');
            $table->unsignedSmallInteger('points');
            $table->string('auto_source', 30)->nullable()->comment('terlambat, alpa, alpa_pelajaran; kosong = hanya dicatat manual');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'name']);
            $table->unique(['company_id', 'auto_source']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_violation_types');
    }
};
