<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S3: tandai baris absensi yang diisi dari izin yang disetujui, supaya bisa
 * dikembalikan persis kalau izinnya dibatalkan.
 * - leave_request_id    : izin yang mengisi baris ini
 * - status_before_leave : status sebelum diisi izin (NULL = baris dibuat oleh izin)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_attendances', function (Blueprint $table) {
            $table->foreignId('leave_request_id')->nullable()->after('source')
                ->constrained('student_leave_requests')->nullOnDelete();
            $table->string('status_before_leave', 20)->nullable()->after('leave_request_id');
        });

        Schema::table('staff_attendances', function (Blueprint $table) {
            $table->foreignId('leave_request_id')->nullable()->after('source')
                ->constrained('staff_leave_requests')->nullOnDelete();
            $table->string('status_before_leave', 20)->nullable()->after('leave_request_id');
        });
    }

    public function down(): void
    {
        Schema::table('student_attendances', function (Blueprint $table) {
            $table->dropConstrainedForeignId('leave_request_id');
            $table->dropColumn('status_before_leave');
        });

        Schema::table('staff_attendances', function (Blueprint $table) {
            $table->dropConstrainedForeignId('leave_request_id');
            $table->dropColumn('status_before_leave');
        });
    }
};
