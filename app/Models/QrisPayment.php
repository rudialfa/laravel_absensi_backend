<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu percobaan pembayaran invoice langganan lewat QRIS Midtrans (tahap S8b).
 */
class QrisPayment extends Model
{
    protected $table = 'qris_payments';

    protected $guarded = [];

    protected $casts = [
        'amount'            => 'decimal:2',
        'midtrans_response' => 'array',
        'expired_at'        => 'datetime',
        'paid_at'           => 'datetime',
    ];

    public function invoice()
    {
        return $this->belongsTo(SubscriptionInvoice::class, 'invoice_id');
    }

    public function company()
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    /** Masih menunggu bayar dan kode QR belum kedaluwarsa */
    public function masihBerlaku(): bool
    {
        return $this->isPending() && $this->expired_at && now()->lessThan($this->expired_at);
    }
}
