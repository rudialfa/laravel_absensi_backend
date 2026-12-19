<?php

namespace App\Models\School;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** S4c: HP yang terdaftar untuk notifikasi akun wali (lintas sekolah, jadi tanpa filter sekolah). */
class GuardianDevice extends Model
{
    protected $table = 'school_guardian_devices';

    protected $fillable = ['user_id', 'personal_access_token_id', 'fcm_token', 'platform', 'device_name', 'last_seen_at'];

    protected $hidden = ['fcm_token'];

    protected $casts = ['last_seen_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
