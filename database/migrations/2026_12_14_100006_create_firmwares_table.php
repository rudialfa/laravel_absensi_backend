<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S2: file firmware ESP32 untuk update jarak jauh (OTA). Milik sistem (super admin),
 * bukan milik satu sekolah. Satu firmware AKTIF per channel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('firmwares', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('build')->comment('sama dengan FW_BUILD di sketch');
            $table->string('version', 30)->comment('sama dengan FW_VERSION di sketch');
            $table->string('channel', 20)->default('stable');
            $table->boolean('is_active')->default(false);
            $table->string('file_path');
            $table->unsignedInteger('size');
            $table->char('md5', 32);
            $table->char('sha256', 64);
            $table->string('notes', 500)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['channel', 'build']);
            $table->index(['channel', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('firmwares');
    }
};
