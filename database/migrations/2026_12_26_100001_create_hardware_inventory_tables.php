<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * H1: inventaris alat milik penyedia Absen Pintar (RFID reader, barcode scanner, dll),
 * riwayat serah terima / pengembalian per pelanggan, dan catatan setiap kejadian.
 * Data TIDAK pernah dihapus: alat yang dikembalikan / hilang tetap tersimpan beserta riwayatnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hardware_device_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 100);
            $table->string('customer_type', 10)->nullable()->comment('school, company, atau kosong = keduanya');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('hardware_devices', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique()->comment('kode aset, mis. RFID-0001');
            $table->string('serial_number', 100)->nullable()->unique();
            $table->foreignId('device_type_id')->constrained('hardware_device_types')->restrictOnDelete();
            $table->string('brand', 100)->nullable();
            $table->string('model', 100)->nullable();
            $table->decimal('purchase_cost', 12, 2)->default(0)->comment('harga modal');
            $table->date('purchase_date')->nullable();
            $table->string('status', 20)->default('available')->comment('available, assigned, active, return_requested, returned, maintenance, damaged, lost');
            $table->string('condition', 20)->default('baru')->comment('baru, baik, cukup, rusak');
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete()->comment('pelanggan yang sedang memegang');
            $table->unsignedBigInteger('current_assignment_id')->nullable();
            $table->foreignId('school_device_id')->nullable()->unique()->constrained('school_devices')->nullOnDelete()->comment('alat sekolah (kunci API) yang terpasang');
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index(['status', 'device_type_id']);
        });

        Schema::create('hardware_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hardware_device_id')->constrained('hardware_devices')->restrictOnDelete();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('status', 20)->default('assigned')->comment('assigned, active, return_requested, returned, lost, damaged');
            $table->unsignedBigInteger('open_device_id')->nullable()->unique()->comment('= hardware_device_id selama belum ditutup: satu alat hanya satu pelanggan');
            $table->dateTime('assigned_at')->comment('tanggal penyerahan');
            $table->dateTime('activated_at')->nullable();
            $table->dateTime('return_requested_at')->nullable();
            $table->string('return_reason', 30)->nullable()->comment('langganan_berakhir, permintaan_pelanggan, penggantian, lainnya');
            $table->dateTime('returned_at')->nullable()->comment('tanggal pengembalian / ditutup');
            $table->string('return_condition', 20)->nullable();
            $table->decimal('setup_fee', 12, 2)->default(0)->comment('biaya awal (snapshot harga saat diserahkan)');
            $table->decimal('monthly_fee', 12, 2)->default(0)->comment('sewa per bulan (snapshot)');
            $table->unsignedTinyInteger('free_months')->default(0);
            $table->date('free_until')->nullable();
            $table->dateTime('setup_paid_at')->nullable();
            $table->unsignedBigInteger('setup_invoice_id')->nullable();
            $table->date('billed_until')->nullable()->comment('sewa bulanan sudah dibayar sampai tanggal ini');
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'status']);
            $table->index(['status', 'return_reason']);
        });

        Schema::create('hardware_device_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hardware_device_id')->constrained('hardware_devices')->restrictOnDelete();
            $table->unsignedBigInteger('hardware_assignment_id')->nullable();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('action', 30);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->unsignedBigInteger('user_id')->nullable()->comment('kosong = sistem (otomatis)');
            $table->text('notes')->nullable();
            $table->json('data')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['hardware_device_id', 'id']);
            $table->index(['company_id', 'id']);
        });

        $now = now();
        DB::table('hardware_device_types')->insert([
            ['code' => 'rfid_reader', 'name' => 'RFID Reader', 'customer_type' => 'school', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'barcode_scanner', 'name' => 'Barcode / QR Scanner', 'customer_type' => 'company', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'lainnya', 'name' => 'Perangkat tambahan', 'customer_type' => null, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('hardware_device_logs');
        Schema::dropIfExists('hardware_assignments');
        Schema::dropIfExists('hardware_devices');
        Schema::dropIfExists('hardware_device_types');
    }
};
