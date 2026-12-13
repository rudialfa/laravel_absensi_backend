<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S5b: izin keluar / pulang santri (perizinan pondok, terpisah dari izin tidak masuk sekolah di S3). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('boarding_leaves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('dormitory_id')->nullable()->constrained('dormitories')->nullOnDelete();
            $table->string('type', 20)->comment('keluar = keluar sebentar, pulang = pulang ke rumah / bermalam');
            $table->text('reason');
            $table->dateTime('depart_at')->comment('rencana berangkat');
            $table->dateTime('return_due_at')->comment('batas kembali');
            $table->string('pickup_name', 100)->nullable()->comment('penjemput');
            $table->string('status', 20)->default('menunggu')->comment('menunggu, disetujui, ditolak, dibatalkan, keluar, selesai');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('submitted_as', 20)->comment('wali, admin, kepsek, guru, staf, musyrif');
            $table->foreignId('guardian_id')->nullable()->constrained('guardians')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->dateTime('out_at')->nullable()->comment('jam keluar sebenarnya (tap / manual)');
            $table->dateTime('in_at')->nullable()->comment('jam kembali sebenarnya');
            $table->unsignedSmallInteger('late_minutes')->default(0);
            $table->timestamp('overdue_notified_at')->nullable()->comment('sudah diberi tahu belum kembali');
            $table->timestamps();

            $table->index(['company_id', 'status']);
            $table->index(['student_id', 'status']);
            $table->index(['status', 'return_due_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('boarding_leaves');
    }
};
