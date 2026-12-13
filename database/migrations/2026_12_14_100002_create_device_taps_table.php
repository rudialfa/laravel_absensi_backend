<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S2: catatan SETIAP tap kartu (online maupun dari antrean offline), termasuk yang ditolak.
 * - (device_id, queue_id, seq) unik: tap offline yang dikirim ulang tidak tercatat dua kali.
 * - Tap pulang yang datang sebelum tap masuknya disimpan dengan kode BELUM_MASUK
 *   dan diterapkan otomatis begitu tap masuk (dari antrean offline) tiba.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_taps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('device_id')->nullable()->constrained('school_devices')->nullOnDelete();
            $table->unsignedInteger('queue_id')->nullable()->comment('ID antrean offline di ESP32');
            $table->unsignedInteger('seq')->nullable()->comment('nomor urut tap di antrean');
            $table->string('uid', 32);
            $table->string('cardable_type')->nullable();
            $table->unsignedBigInteger('cardable_id')->nullable();
            $table->dateTime('tapped_at')->comment('jam kartu ditempel (zona waktu aplikasi)');
            $table->boolean('is_offline')->default(false);
            $table->string('result_code', 40);
            $table->string('message')->nullable();
            $table->timestamps();

            $table->unique(['device_id', 'queue_id', 'seq']);
            $table->index(['cardable_type', 'cardable_id', 'tapped_at']);
            $table->index(['company_id', 'created_at']);
            $table->index(['company_id', 'result_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_taps');
    }
};
