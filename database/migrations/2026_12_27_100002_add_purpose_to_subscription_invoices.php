<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * H2: jenis tagihan. Semua tagihan lama otomatis 'subscription' (perilaku lama tidak berubah).
 * 'namecard' = pembelian paket kartu nama sekali bayar: dibayar lewat VA / QRIS yang sama,
 * tetapi saat lunas TIDAK memperpanjang langganan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_invoices', function (Blueprint $table) {
            $table->string('purpose', 20)->default('subscription')->after('plan_id')->comment('subscription, namecard');
            $table->index(['company_id', 'purpose', 'status'], 'idx_inv_company_purpose_status');
        });
    }

    public function down(): void
    {
        Schema::table('subscription_invoices', function (Blueprint $table) {
            $table->dropIndex('idx_inv_company_purpose_status');
            $table->dropColumn('purpose');
        });
    }
};
