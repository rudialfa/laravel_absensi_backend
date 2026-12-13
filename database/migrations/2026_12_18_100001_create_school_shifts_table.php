<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S7a: shift sekolah (misalnya "Pagi" dan "Siang") + kolom shift di kelas.
 * Jam tiap shift diatur lewat school_hour_rules (target = shift).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('school_unit_id')->constrained('school_units')->cascadeOnDelete();
            $table->string('name', 50);
            $table->timestamps();

            $table->unique(['school_unit_id', 'name']);
        });

        Schema::table('school_classes', function (Blueprint $table) {
            $table->foreignId('school_shift_id')->nullable()->after('grade_level')->comment('kosong = tanpa shift')
                ->constrained('school_shifts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('school_classes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('school_shift_id');
        });
        Schema::dropIfExists('school_shifts');
    }
};
