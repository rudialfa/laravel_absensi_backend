<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S7d: penerima pengumuman (per wali) + status dibaca + antrean notifikasi (dikirim oleh API/aplikasi di tahap S4). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_announcement_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('announcement_id')->constrained('school_announcements')->cascadeOnDelete();
            $table->foreignId('guardian_id')->constrained('guardians')->cascadeOnDelete();
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete()->comment('salah satu anak yang membuat wali ini menerima');
            $table->timestamp('read_at')->nullable();
            $table->string('notify_status', 20)->default('menunggu')->comment('menunggu, terkirim, gagal, lewati');
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();

            $table->unique(['announcement_id', 'guardian_id'], 'sch_pengumuman_wali_unique');
            $table->index(['guardian_id', 'read_at'], 'sch_pengumuman_dibaca_idx');
            $table->index(['notify_status', 'announcement_id'], 'sch_pengumuman_antrean_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_announcement_recipients');
    }
};
