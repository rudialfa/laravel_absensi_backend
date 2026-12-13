<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S1: data kepegawaian sekolah untuk akun users (admin, kepsek, guru, staf, musyrif). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_staff', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->foreignId('school_unit_id')->nullable()->comment('kosong = semua unit')
                ->constrained('school_units')->nullOnDelete();
            $table->string('nip', 30)->nullable();
            $table->string('position', 100)->nullable()->comment('jabatan, misal: Wali Kelas 7A, TU');
            $table->string('employment_status', 30)->nullable()->comment('PNS, GTY, GTT, honorer, ...');
            $table->date('joined_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['company_id', 'school_unit_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_staff');
    }
};
