<?php

namespace App\Modules\NameCard\Models;

use App\Models\Company;
use App\Models\SubscriptionInvoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Paket kartu nama milik perusahaan. Tidak ada baris = Gratis. Sekali beli, berlaku selamanya. */
class CardPackage extends Model
{
    protected $fillable = ['company_id', 'package', 'invoice_id', 'reference', 'granted_by', 'note', 'purchased_at'];

    protected $casts = ['company_id' => 'integer', 'invoice_id' => 'integer', 'purchased_at' => 'datetime'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SubscriptionInvoice::class, 'invoice_id');
    }

    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }
}
