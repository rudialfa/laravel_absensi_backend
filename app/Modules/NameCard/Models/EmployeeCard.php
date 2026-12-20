<?php

namespace App\Modules\NameCard\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeCard extends Model
{
    protected $fillable = ['company_id', 'employee_id', 'token', 'active', 'revoked_at'];

    protected $casts = ['company_id' => 'integer', 'employee_id' => 'integer', 'revoked_at' => 'datetime'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_id');
    }
}
