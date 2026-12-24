<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * C7: absen lewat web (selfie + GPS) untuk karyawan perusahaan — MATI secara bawaan.
 * HR memilih: mati / semua karyawan / karyawan tertentu. Tabel baru saja; tabel lama tidak diubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_web_absen_settings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->unique()->constrained('companies')->cascadeOnDelete();
            $t->string('mode', 10)->default('off'); // off | all | selected
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('company_web_absen_users', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['company_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_web_absen_users');
        Schema::dropIfExists('company_web_absen_settings');
    }
};
