<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S5b: penghuni asrama beserta riwayat pindah kamar. end_date kosong = masih menghuni. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dorm_residents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('dormitory_id')->constrained('dormitories')->cascadeOnDelete();
            $table->foreignId('dorm_room_id')->nullable()->constrained('dorm_rooms')->nullOnDelete();
            $table->date('start_date');
            $table->date('end_date')->nullable()->comment('kosong = masih menghuni');
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'end_date']);
            $table->index(['dorm_room_id', 'end_date']);
            $table->index(['dormitory_id', 'end_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dorm_residents');
    }
};
