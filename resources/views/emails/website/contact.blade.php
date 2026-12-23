<!DOCTYPE html>
<html lang="id">
<head><meta charset="utf-8"><title>Pesan baru dari website</title></head>
<body style="margin:0;padding:24px;background:#f4f6fb;font-family:Arial,Helvetica,sans-serif;color:#1f2937">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden">
    <tr><td style="background:{{ $warna }};color:#ffffff;padding:18px 22px;font-size:16px;font-weight:bold">{{ $nama }} &middot; Pesan baru dari website</td></tr>
    <tr><td style="padding:22px">
        <table role="presentation" width="100%" cellpadding="6" cellspacing="0" style="font-size:14px">
            <tr><td style="color:#6b7280;width:130px">Nama</td><td><b>{{ $p->name }}</b></td></tr>
            @if ($p->organization)<tr><td style="color:#6b7280">Lembaga</td><td>{{ $p->organization }}</td></tr>@endif
            @if ($p->email)<tr><td style="color:#6b7280">Email</td><td>{{ $p->email }}</td></tr>@endif
            @if ($p->phone)<tr><td style="color:#6b7280">WhatsApp</td><td>{{ $p->phone }}</td></tr>@endif
            <tr><td style="color:#6b7280">Keperluan</td><td>{{ $p->labelTopik() }}</td></tr>
            <tr><td style="color:#6b7280">Waktu</td><td>{{ $p->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</td></tr>
        </table>
        <div style="margin-top:14px;padding:14px;background:#f4f6fb;border-radius:8px;font-size:14px;line-height:1.6;white-space:pre-line">{{ $p->message }}</div>
        <p style="margin-top:18px;font-size:13px">
            @if ($p->nomorWa())<a href="https://wa.me/{{ $p->nomorWa() }}" style="color:{{ $warna }}">Balas lewat WhatsApp</a> &nbsp;·&nbsp; @endif
            @if (Route::has('superadmin.website.messages.show'))<a href="{{ route('superadmin.website.messages.show', $p) }}" style="color:{{ $warna }}">Buka di superadmin</a>@endif
        </p>
        <p style="font-size:12px;color:#9ca3af;margin-top:18px">Email ini dikirim otomatis dari formulir kontak website. @if ($p->email)Membalas email ini langsung ke pengirim.@endif</p>
    </td></tr>
</table>
</body>
</html>
