<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S1: siswa / santri versi baru (tanpa akun login, identitas = kartu RFID). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('school_unit_id')->comment('hapus unit dicegah di aplikasi bila masih ada siswa')->constrained('school_units')->cascadeOnDelete();
            $table->foreignId('current_class_id')->nullable()->constrained('school_classes')->nullOnDelete();
            $table->string('nis', 30);
            $table->string('nisn', 20)->nullable();
            $table->string('name', 150);
            $table->enum('gender', ['L', 'P']);
            $table->string('birth_place', 100)->nullable();
            $table->date('birth_date')->nullable();
            $table->text('address')->nullable();
            $table->string('photo_path')->nullable();
            $table->boolean('is_boarding')->default(false)->comment('santri mukim / tinggal di asrama');
            $table->string('status', 20)->default('aktif')->comment('aktif, lulus, pindah, keluar, nonaktif');
            $table->date('entered_at')->nullable();
            $table->date('left_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'nis']);
            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'school_unit_id']);
            $table->index('nisn');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('students');
    }
};
