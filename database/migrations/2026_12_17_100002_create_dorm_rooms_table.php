<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S5b: kamar di dalam asrama. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dorm_rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('dormitory_id')->constrained('dormitories')->cascadeOnDelete();
            $table->string('name', 50);
            $table->unsignedSmallInteger('capacity')->nullable()->comment('kosong = tanpa batas');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['dormitory_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dorm_rooms');
    }
};
