<?php

namespace App\Models\Website;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** B2: pesan dari formulir kontak website. */
class ContactMessage extends Model
{
    public const STATUS = ['baru' => 'Baru', 'dibaca' => 'Dibaca', 'dibalas' => 'Sudah dibalas', 'selesai' => 'Selesai', 'spam' => 'Spam'];
    public const WARNA = ['baru' => 'danger', 'dibaca' => 'warning', 'dibalas' => 'info', 'selesai' => 'success', 'spam' => 'secondary'];
    public const TOPIK = [
        'demo'      => 'Minta demo',
        'harga'     => 'Tanya harga / penawaran',
        'perangkat' => 'Alat RFID / kartu',
        'bantuan'   => 'Bantuan pemakaian',
        'kerjasama' => 'Kerja sama',
        'lainnya'   => 'Lainnya',
    ];

    protected $table = 'contact_messages';

    protected $fillable = ['name', 'email', 'phone', 'organization', 'topic', 'message', 'status', 'admin_note',
        'handled_by', 'handled_at', 'email_sent', 'ip', 'user_agent', 'source'];

    protected $casts = [
        'handled_at' => 'datetime',
        'email_sent' => 'boolean',
    ];

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function labelTopik(): string
    {
        return self::TOPIK[$this->topic] ?? ($this->topic ?: '-');
    }

    /** Nomor WhatsApp format 62xxx untuk tautan wa.me (null bila tidak valid). */
    public function nomorWa(): ?string
    {
        return self::wa($this->phone);
    }

    public static function wa(?string $hp): ?string
    {
        $d = preg_replace('/\D/', '', (string) $hp);
        if (str_starts_with($d, '0')) {
            $d = '62' . substr($d, 1);
        } elseif (str_starts_with($d, '8')) {
            $d = '62' . $d;
        }

        return strlen($d) >= 10 && strlen($d) <= 15 ? $d : null;
    }
}
