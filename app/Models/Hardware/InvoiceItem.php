<?php

namespace App\Models\Hardware;

use App\Models\SubscriptionInvoice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** H1: rincian baris tagihan langganan (biaya awal hardware, sewa alat). */
class InvoiceItem extends Model
{
    protected $table = 'subscription_invoice_items';

    public const KIND_LABEL = ['hardware_setup' => 'Biaya awal hardware', 'hardware_rental' => 'Sewa alat'];

    protected $guarded = ['id'];

    protected $casts = [
        'unit_price'   => 'decimal:2',
        'amount'       => 'decimal:2',
        'period_start' => 'date',
        'period_end'   => 'date',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SubscriptionInvoice::class, 'invoice_id');
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class, 'hardware_assignment_id');
    }
}
