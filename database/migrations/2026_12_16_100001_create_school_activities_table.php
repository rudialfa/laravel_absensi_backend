<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S5a: kegiatan sekolah/pondok (ekskul, ibadah berjamaah, upacara, kajian, les). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('school_unit_id')->nullable()->comment('kosong = semua unit')
                ->constrained('school_units')->nullOnDelete();
            $table->string('name', 150);
            $table->string('category', 20)->comment('ekskul, ibadah, upacara, kajian, les, lainnya');
            $table->string('participant_scope', 20)->default('anggota')->comment('anggota = daftar peserta, unit = semua siswa unit, kelas = siswa kelas tertentu');
            $table->boolean('is_mandatory')->default(true)->comment('peserta yang tidak tap ditandai alpa otomatis');
            $table->boolean('skip_holidays')->default(true)->comment('tidak berjalan di hari libur sekolah');
            $table->unsignedSmallInteger('open_before_minutes')->default(15)->comment('tap dibuka sekian menit sebelum mulai');
            $table->unsignedSmallInteger('late_after_minutes')->default(10)->comment('tap lewat sekian menit dari mulai = terlambat');
            $table->foreignId('supervisor_user_id')->nullable()->comment('pembina / musyrif')
                ->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_activities');
    }
};
