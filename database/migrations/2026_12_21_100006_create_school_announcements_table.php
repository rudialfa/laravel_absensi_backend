<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S7d: pengumuman sekolah untuk wali (semua / unit / tingkat / kelas / siswa tertentu). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_announcements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('title', 150);
            $table->text('body');
            $table->string('audience', 20)->comment('semua, unit, tingkat, kelas, siswa');
            $table->foreignId('school_unit_id')->nullable()->constrained('school_units')->cascadeOnDelete();
            $table->unsignedTinyInteger('grade_level')->nullable();
            $table->foreignId('school_class_id')->nullable()->constrained('school_classes')->cascadeOnDelete();
            $table->json('target_student_ids')->nullable();
            $table->dateTime('publish_at')->comment('mulai tampil (zona waktu aplikasi)');
            $table->dateTime('expires_at')->nullable()->comment('berhenti tampil (zona waktu aplikasi)');
            $table->string('status', 20)->default('draf')->comment('draf, terbit, dibatalkan');
            $table->timestamp('published_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'status', 'publish_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_announcements');
    }
};
