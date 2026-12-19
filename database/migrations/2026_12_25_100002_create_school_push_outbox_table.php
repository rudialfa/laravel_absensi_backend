<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S4c: kotak keluar notifikasi wali murid. Setiap kejadian (tap masuk/pulang, terlambat, alpa,
 * izin diputuskan, pengumuman, ambang poin, terlambat kembali asrama) menjadi satu baris per akun wali.
 * dedupe_key unik -> kejadian yang sama tidak pernah terkirim dua kali. Dikirim oleh: php artisan school:push
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_push_outbox', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete()->comment('akun wali penerima');
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->string('kind', 30)->comment('absen_masuk, absen_pulang, terlambat, alpa, izin, izin_asrama, asrama_terlambat, pengumuman, poin_ambang');
            $table->string('dedupe_key', 120)->unique();
            $table->string('title', 150);
            $table->string('body', 500);
            $table->string('action', 50)->nullable()->comment('halaman tujuan di aplikasi');
            $table->json('data')->nullable();
            $table->string('reference_type', 50)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('status', 15)->default('menunggu')->comment('menunggu, terkirim, gagal, lewati');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('last_error', 255)->nullable();
            $table->unsignedBigInteger('notification_id')->nullable()->comment('baris app_notifications (kotak masuk)');
            $table->timestamp('available_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'available_at']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_push_outbox');
    }
};
