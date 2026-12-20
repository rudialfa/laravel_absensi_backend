<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * H1: harga hardware (terpisah sekolah / company, per jenis alat) dan rincian baris tagihan.
 * Tagihan lama tidak berubah: rincian hanya ditambahkan untuk biaya hardware di tagihan baru.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hardware_prices', function (Blueprint $table) {
            $table->id();
            $table->string('customer_type', 10)->comment('school atau company');
            $table->foreignId('device_type_id')->constrained('hardware_device_types')->cascadeOnDelete();
            $table->decimal('setup_fee', 12, 2)->default(0)->comment('biaya awal pendaftaran + penyediaan alat, sekali bayar');
            $table->decimal('monthly_fee', 12, 2)->default(0)->comment('sewa tambahan per bulan (0 = sudah termasuk langganan)');
            $table->unsignedTinyInteger('free_months')->default(0)->comment('bulan gratis sewa tambahan');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['customer_type', 'device_type_id']);
        });

        Schema::create('subscription_invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('subscription_invoices')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('kind', 30)->comment('hardware_setup, hardware_rental');
            $table->unsignedBigInteger('hardware_assignment_id')->nullable();
            $table->string('description', 255);
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('amount', 12, 2)->default(0);
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->timestamps();
            $table->index(['hardware_assignment_id', 'kind']);
        });

        $now = now();
        foreach (DB::table('hardware_device_types')->get(['id', 'code']) as $t) {
            foreach (['school', 'company'] as $jenis) {
                DB::table('hardware_prices')->insert([
                    'customer_type' => $jenis, 'device_type_id' => $t->id,
                    'setup_fee' => $t->code === 'lainnya' ? 0 : 100000, 'monthly_fee' => 0, 'free_months' => 0,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_invoice_items');
        Schema::dropIfExists('hardware_prices');
    }
};
