<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S5b: catatan keluar / masuk asrama (dari tap perangkat mode asrama atau dicatat manual).
 * Keluar tanpa izin dan kembali terlambat TETAP dicatat, hanya diberi tanda (flag).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dorm_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('dormitory_id')->nullable()->constrained('dormitories')->nullOnDelete();
            $table->string('direction', 10)->comment('keluar, masuk');
            $table->dateTime('moved_at');
            $table->foreignId('device_id')->nullable()->constrained('school_devices')->nullOnDelete();
            $table->boolean('is_offline')->default(false);
            $table->string('source', 20)->default('rfid')->comment('rfid, manual');
            $table->foreignId('boarding_leave_id')->nullable()->constrained('boarding_leaves')->nullOnDelete();
            $table->string('flag', 20)->nullable()->comment('tanpa_izin, terlambat');
            $table->unsignedSmallInteger('late_minutes')->default(0);
            $table->string('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['student_id', 'moved_at']);
            $table->index(['company_id', 'moved_at']);
            $table->index(['company_id', 'flag']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dorm_movements');
    }
};
