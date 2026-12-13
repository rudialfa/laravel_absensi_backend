<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S1: satu tabel untuk semua kartu RFID (siswa dan pegawai).
 * active_uid = uid selama aktif, NULL kalau dinonaktifkan; unik per lembaga.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rfid_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('uid', 32)->comment('HEX huruf besar tanpa pemisah');
            $table->string('active_uid', 32)->nullable()->comment('= uid kalau aktif, NULL kalau nonaktif');
            $table->string('cardable_type')->comment('App\\Models\\School\\Student atau App\\Models\\User');
            $table->unsignedBigInteger('cardable_id');
            $table->string('status', 20)->default('aktif')->comment('aktif, hilang, rusak, nonaktif');
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->string('deactivated_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'active_uid']);
            $table->index(['company_id', 'uid']);
            $table->index(['cardable_type', 'cardable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rfid_cards');
    }
};
