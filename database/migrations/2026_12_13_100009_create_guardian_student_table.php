<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S1: hubungan wali - siswa (satu siswa bisa punya ayah, ibu, dan wali). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guardian_student', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('guardian_id')->constrained('guardians')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('relationship', 20)->default('wali')->comment('ayah, ibu, wali, kakek, nenek, saudara, lainnya');
            $table->boolean('is_primary')->default(false)->comment('kontak utama');
            $table->boolean('receive_notifications')->default(true);
            $table->timestamps();

            $table->unique(['guardian_id', 'student_id']);
            $table->index('student_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guardian_student');
    }
};
