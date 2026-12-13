<?php

namespace App\Models\School;

use Illuminate\Database\Eloquent\Model;

/**
 * File firmware ESP32 (OTA). Milik sistem/super admin, BUKAN milik satu sekolah,
 * jadi tidak memakai filter BelongsToSchool. Dikelola lewat FirmwareService.
 */
class Firmware extends Model
{
    protected $table = 'firmwares';

    protected $guarded = ['id'];

    protected $casts = [
        'build'     => 'integer',
        'size'      => 'integer',
        'is_active' => 'boolean',
    ];

    public function fullPath(): string
    {
        return storage_path('app/' . $this->file_path);
    }
}
