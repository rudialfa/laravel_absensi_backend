<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S8b: pembayaran invoice langganan lewat QRIS Midtrans.
 * Satu invoice boleh punya beberapa percobaan QRIS (kode QR kedaluwarsa / dibuat ulang),
 * masing-masing dengan order_id Midtrans sendiri: nomor invoice + "-Q1", "-Q2", dst.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qris_payments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('invoice_id')
                ->constrained('subscription_invoices')
                ->cascadeOnDelete();

            $table->foreignId('company_id')
                ->constrained('companies')
                ->cascadeOnDelete();

            $table->string('order_id', 50)->unique()->comment('order_id Midtrans: nomor invoice + -Q1, -Q2, ...');
            $table->decimal('amount', 12, 2);

            // pending -> paid / expired / cancelled
            $table->enum('status', ['pending', 'paid', 'expired', 'cancelled'])->default('pending');

            $table->string('acquirer', 20)->default('gopay');
            $table->text('qr_url')->nullable()->comment('URL gambar QR dari Midtrans');
            $table->text('qr_string')->nullable()->comment('Isi QR mentah, bisa dirender sendiri di aplikasi');
            $table->string('transaction_id', 100)->nullable();

            $table->timestamp('expired_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('paid_via', 20)->nullable()->comment('callback | cek_status | scheduler');

            $table->json('midtrans_response')->nullable();
            $table->timestamps();

            $table->index(['invoice_id', 'status'], 'idx_qris_invoice_status');
            $table->index(['status', 'expired_at'], 'idx_qris_status_expired');
            $table->index(['company_id', 'status'], 'idx_qris_company_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qris_payments');
    }
};
