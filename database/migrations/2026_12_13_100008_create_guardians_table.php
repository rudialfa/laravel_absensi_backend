<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S1: data wali murid per sekolah. user_id menunjuk ke akun wali GLOBAL
 * (users.role = wali, users.company_id = NULL) setelah aktivasi dengan kode.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guardians', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->comment('akun wali global, terisi setelah aktivasi')
                ->constrained('users')->nullOnDelete();
            $table->string('name', 150);
            $table->string('phone', 20)->comment('format 62xxxxxxxxxx');
            $table->string('email')->nullable();
            $table->string('occupation', 100)->nullable();
            $table->string('address')->nullable();
            $table->string('activation_code_hash')->nullable();
            $table->timestamp('activation_code_expires_at')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'phone']);
            $table->index('phone');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guardians');
    }
};
