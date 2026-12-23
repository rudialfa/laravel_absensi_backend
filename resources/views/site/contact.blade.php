@extends('site.layout')

@section('title', $k['title'])
@section('description', \Illuminate\Support\Str::limit($k['subtitle'], 160, ''))

@php($I = fn (string $n) => \App\Support\Web\Ikon::svg($n))

@section('content')
<section class="ws-hero">
    <div class="ws-wrap ws-hero-isi tunggal">
        <div>
            <span class="ws-pil"><span class="ws-titik"></span>Kontak</span>
            <h1>{{ $k['title'] }}</h1>
            <p class="ws-lead">{{ $k['subtitle'] }}</p>
            @if ($kontak['wa_url'])
                <div class="ws-hero-aksi"><a class="ws-btn ws-btn-wa" href="{{ $kontak['wa_url'] }}" target="_blank" rel="noopener">{!! $I('chat') !!} Chat lewat WhatsApp</a></div>
            @endif
        </div>
    </div>
</section>

<section class="ws-bagian" style="padding-top:10px">
    <div class="ws-wrap ws-kontak">
        <div class="ws-info-kontak">
            @if ($kontak['wa_url'])
                <a href="{{ $kontak['wa_url'] }}" target="_blank" rel="noopener"><span class="ws-ikon" style="background:#25D366;margin:0">{!! $I('chat') !!}</span><div><b>WhatsApp</b><span>+{{ $kontak['wa'] }}</span></div></a>
            @endif
            @if ($kontak['email'])
                <a href="mailto:{{ $kontak['email'] }}"><span class="ws-ikon" style="margin:0">{!! $I('surat') !!}</span><div><b>Email</b><span>{{ $kontak['email'] }}</span></div></a>
            @endif
            @if ($kontak['telepon'])
                <a href="tel:{{ preg_replace('/[^0-9+]/', '', $kontak['telepon']) }}"><span class="ws-ikon" style="margin:0">{!! $I('telepon') !!}</span><div><b>Telepon</b><span>{{ $kontak['telepon'] }}</span></div></a>
            @endif
            @if ($kontak['alamat'])
                <div><span class="ws-ikon" style="margin:0">{!! $I('lokasi') !!}</span><div><b>Alamat</b><span style="white-space:pre-line">{{ $kontak['alamat'] }}</span>
                    @if ($kontak['peta'])<br><a href="{{ $kontak['peta'] }}" target="_blank" rel="noopener" style="color:var(--pm);font-weight:700;font-size:14px">Buka di Google Maps</a>@endif
                </div></div>
            @endif
            @if ($kontak['jam'])
                <div><span class="ws-ikon" style="margin:0">{!! $I('jam') !!}</span><div><b>Jam layanan</b><span>{{ $kontak['jam'] }}</span></div></div>
            @endif
            <a href="{{ route('web.faq') }}"><span class="ws-ikon lembut" style="margin:0">{!! $I('bantuan') !!}</span><div><b>Pertanyaan umum</b><span>Mungkin jawabannya sudah ada di FAQ</span></div></a>
        </div>

        <form class="ws-form" id="formulir" method="POST" action="{{ route('web.contact.send') }}" novalidate>
            @csrf
            <h2>Kirim pesan</h2>
            <p style="color:var(--teks2);margin-bottom:20px">Isi email atau nomor WhatsApp supaya kami bisa membalas.</p>
            @if (session('terkirim'))
                <div class="ws-sukses" role="status">{{ session('terkirim') }}</div>
            @endif
            @if ($errors->any() && ! $errors->hasAny(['name', 'email', 'phone', 'organization', 'topic']))
                <div class="galat" style="margin-bottom:14px">{{ $errors->first() }}</div>
            @endif
            <input type="hidden" name="jejak" value="{{ $jejak }}">
            <div class="ws-jebak" aria-hidden="true"><label>Jangan diisi <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
            <div class="ws-isian">
                <div>
                    <label for="k-nama">Nama</label>
                    <input id="k-nama" type="text" name="name" maxlength="120" required value="{{ old('name') }}" class="{{ $errors->has('name') ? 'salah' : '' }}" autocomplete="name">
                    @error('name')<div class="galat">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label for="k-lembaga">Nama lembaga <span style="color:var(--redup);font-weight:500">(opsional)</span></label>
                    <input id="k-lembaga" type="text" name="organization" maxlength="150" value="{{ old('organization') }}" autocomplete="organization">
                </div>
                <div>
                    <label for="k-email">Email</label>
                    <input id="k-email" type="email" name="email" maxlength="150" value="{{ old('email') }}" class="{{ $errors->has('email') ? 'salah' : '' }}" autocomplete="email">
                    @error('email')<div class="galat">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label for="k-hp">Nomor WhatsApp</label>
                    <input id="k-hp" type="tel" name="phone" maxlength="30" value="{{ old('phone') }}" class="{{ $errors->has('phone') ? 'salah' : '' }}" placeholder="08xxxxxxxxxx" autocomplete="tel">
                    @error('phone')<div class="galat">{{ $message }}</div>@enderror
                </div>
                <div class="penuh">
                    <label for="k-topik">Keperluan</label>
                    @php($pilihTopik = old('topic', request('keperluan')))
                    <select id="k-topik" name="topic">
                        @foreach ($topik as $kode => $label)<option value="{{ $kode }}" @selected($pilihTopik === $kode)>{{ $label }}</option>@endforeach
                    </select>
                </div>
                <div class="penuh">
                    <label for="k-pesan">Pesan</label>
                    <textarea id="k-pesan" name="message" maxlength="3000" required class="{{ $errors->has('message') ? 'salah' : '' }}" placeholder="Ceritakan kebutuhan lembaga Anda, misalnya jumlah karyawan / siswa dan cara absen yang diinginkan.">{{ old('message') }}</textarea>
                    @error('message')<div class="galat">{{ $message }}</div>@enderror
                </div>
            </div>
            <button type="submit" class="ws-btn ws-btn-utama" style="margin-top:18px;width:100%">{!! $I('surat') !!} Kirim pesan</button>
            <p style="color:var(--redup);font-size:13px;margin-top:12px">Dengan mengirim formulir ini Anda menyetujui <a href="{{ route('web.policy', 'privasi') }}" style="text-decoration:underline">Kebijakan Privasi</a> kami.</p>
        </form>
    </div>
</section>
@endsection
