<?php

namespace App\Mail;

use App\Models\Website\ContactMessage;
use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/** B2: email ke admin saat ada pesan baru dari formulir kontak website. */
class WebsiteContactMessage extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(public ContactMessage $pesan)
    {
    }

    public function build()
    {
        $m = $this->subject('[' . Brand::name() . '] Pesan baru dari website: ' . $this->pesan->name)
            ->view('emails.website.contact', ['p' => $this->pesan, 'nama' => Brand::name(), 'warna' => Brand::color('color_primary')]);
        if ($this->pesan->email) {
            $m->replyTo($this->pesan->email, $this->pesan->name);
        }

        return $m;
    }
}
