<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S5b: asrama / pondok (gedung asrama putra, putri, atau campur). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dormitories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('school_unit_id')->nullable()->comment('kosong = dipakai semua unit')
                ->constrained('school_units')->nullOnDelete();
            $table->string('name', 100);
            $table->char('gender', 1)->nullable()->comment('L = putra, P = putri, kosong = campur');
            $table->foreignId('supervisor_user_id')->nullable()->comment('musyrif / pengasuh penanggung jawab')
                ->constrained('users')->nullOnDelete();
            $table->time('curfew_time')->nullable()->default('21:00:00')->comment('jam malam: masuk sesudah ini tanpa izin = terlambat; kosong = tanpa jam malam');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dormitories');
    }
};
