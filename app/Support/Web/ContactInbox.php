<?php

namespace App\Support\Web;

use App\Mail\WebsiteContactMessage;
use App\Models\SystemSetting;
use App\Models\Website\ContactMessage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * B2: menerima pesan formulir kontak website: simpan ke contact_messages (menu superadmin Website > Pesan Masuk)
 * lalu kirim email ke admin. Email gagal tidak menggagalkan pesan (tercatat email_sent = false).
 */
class ContactInbox
{
    /** Email penerima notifikasi: Konten Website > Kontak > email notifikasi, atau email support di Pengaturan Sistem. */
    public static function emailAdmin(): ?string
    {
        $e = SiteContent::nilai('kontak', 'email_notifikasi') ?: SystemSetting::get('support_email');

        return is_string($e) && filter_var($e, FILTER_VALIDATE_EMAIL) ? $e : null;
    }

    /** WhatsApp admin (format 62...) untuk tombol WhatsApp di website. */
    public static function whatsappAdmin(): ?string
    {
        return ContactMessage::wa(SiteContent::nilai('kontak', 'whatsapp') ?: SystemSetting::get('support_whatsapp'));
    }

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    public static function terima(array $masuk, ?string $ip = null, ?string $agen = null): ContactMessage
    {
        $data = Validator::make($masuk, [
            'name'         => 'required|string|max:120',
            'email'        => 'nullable|email:filter|max:150|required_without:phone',
            'phone'        => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 \-()]{8,20}$/', 'required_without:email'],
            'organization' => 'nullable|string|max:150',
            'topic'        => ['nullable', Rule::in(array_keys(ContactMessage::TOPIK))],
            'message'      => 'required|string|min:10|max:3000',
        ], [
            'email.required_without' => 'Isi email atau nomor WhatsApp supaya kami bisa membalas.',
            'phone.required_without' => 'Isi nomor WhatsApp atau email supaya kami bisa membalas.',
            'phone.regex'            => 'Nomor WhatsApp hanya angka, contoh 0812xxxxxxx.',
            'message.min'            => 'Pesan terlalu pendek (minimal 10 huruf).',
        ], [
            'name' => 'nama', 'email' => 'email', 'phone' => 'nomor WhatsApp', 'organization' => 'nama lembaga',
            'topic' => 'keperluan', 'message' => 'pesan',
        ])->validate();

        $data = array_map(fn ($v) => is_string($v) ? trim(strip_tags($v)) : $v, $data);
        $data = array_map(fn ($v) => $v === '' ? null : $v, $data);

        // kirim ulang (klik dua kali / muat ulang) dalam 10 menit: tidak dicatat dua kali
        $sama = ContactMessage::where('message', $data['message'])
            ->where(fn ($q) => $q->where('email', $data['email'] ?? '~')->orWhere('phone', $data['phone'] ?? '~'))
            ->where('created_at', '>=', now()->subMinutes(10))->first();
        if ($sama) {
            return $sama;
        }

        $pesan = ContactMessage::create($data + [
            'status'     => 'baru',
            'ip'         => $ip ? mb_substr($ip, 0, 45) : null,
            'user_agent' => $agen ? mb_substr($agen, 0, 255) : null,
            'source'     => 'website',
        ]);

        $tujuan = self::emailAdmin();
        if ($tujuan) {
            try {
                Mail::to($tujuan)->send(new WebsiteContactMessage($pesan));
                $pesan->forceFill(['email_sent' => true])->save();
            } catch (Throwable $e) {
                Log::warning('Email pesan kontak website gagal dikirim: ' . $e->getMessage());
            }
        }

        return $pesan;
    }
}
