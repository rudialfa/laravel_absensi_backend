<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S7b: catatan perubahan data (audit log): siapa, kapan, dari mana, nilai lama & baru.
 * related_type/related_id = orang yang datanya berubah (siswa / pegawai), supaya riwayat satu orang mudah dicari.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained('companies')->cascadeOnDelete();
            $table->string('auditable_type', 150);
            $table->unsignedBigInteger('auditable_id');
            $table->string('event', 20)->comment('created, updated, deleted, restored');
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('related_type', 150)->nullable();
            $table->unsignedBigInteger('related_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source', 20)->comment('web, api, artisan, perangkat, sistem');
            $table->string('ip', 45)->nullable();
            $table->string('url', 255)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['auditable_type', 'auditable_id']);
            $table->index(['related_type', 'related_id']);
            $table->index(['company_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_audit_logs');
    }
};
