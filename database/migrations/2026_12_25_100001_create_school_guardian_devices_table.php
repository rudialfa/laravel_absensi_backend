<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S4c: token FCM per HP untuk akun wali murid (satu akun wali boleh login di beberapa HP,
 * mis. ayah & ibu). users.fcm_token tetap dipakai modul company seperti biasa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_guardian_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('personal_access_token_id')->nullable()->comment('sesi login yang mendaftarkan HP ini');
            $table->string('fcm_token', 255)->unique();
            $table->string('platform', 20)->nullable()->comment('android, ios, web');
            $table->string('device_name', 100)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
            $table->index('personal_access_token_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_guardian_devices');
    }
};
