@extends('site.layout')

@section('title', 'Harga')
@section('description', \Illuminate\Support\Str::limit($h['subtitle'], 160, ''))

@section('content')
<section class="ws-hero">
    <div class="ws-wrap ws-hero-isi tunggal" style="text-align:center;margin:0 auto">
        <div>
            <span class="ws-pil"><span class="ws-titik"></span>Harga</span>
            <h1>{{ $h['title'] }}</h1>
            <p class="ws-lead" style="margin:0 auto">{{ $h['subtitle'] }}</p>
        </div>
    </div>
</section>

<section class="ws-bagian" style="padding-top:10px">
    <div class="ws-wrap">
        @if (! $paket)
            <div class="ws-kosong">Daftar paket sedang diperbarui. Silakan <a href="{{ route('web.contact') }}" style="color:var(--pm);font-weight:700">hubungi kami</a> untuk penawaran.</div>
        @else
            @if (count($paket) > 1)
                <div class="ws-tab" role="tablist">
                    @foreach ($paket as $jenis => $daftar)
                        <button type="button" role="tab" aria-selected="{{ $loop->first ? 'true' : 'false' }}" aria-controls="paket-{{ $jenis ?: 'umum' }}">{{ \App\Support\Web\SitePages::JENIS_LEMBAGA[$jenis] ?? ucfirst($jenis) }}</button>
                    @endforeach
                </div>
            @endif
            @foreach ($paket as $jenis => $daftar)
                @include('site._paket', ['daftar' => $daftar, 'aktif' => $loop->first, 'id' => 'paket-' . ($jenis ?: 'umum')])
            @endforeach
        @endif
        @if ($h['catatan'])<p class="ws-catatan">{{ $h['catatan'] }}</p>@endif
    </div>
</section>

<section class="ws-bagian putih">
    <div class="ws-wrap">
        <div class="ws-kepala-bagian"><span class="ws-label">Semua paket termasuk</span><h2>Tanpa biaya tersembunyi</h2></div>
        <div class="ws-kisi k4">
            @foreach ([['hp', 'Aplikasi Android', 'Untuk semua pengguna lembaga Anda'], ['grafik', 'Dashboard web', 'Laporan, Excel, dan PDF kapan saja'], ['lonceng', 'Notifikasi', 'Absen, izin, dan pengumuman'], ['bantuan', 'Bantuan tim kami', 'Tiket dukungan langsung dari aplikasi']] as [$ik, $j, $s])
                <div class="ws-kartu"><span class="ws-ikon lembut">{!! \App\Support\Web\Ikon::svg($ik) !!}</span><h3>{{ $j }}</h3><p>{{ $s }}</p></div>
            @endforeach
        </div>
    </div>
</section>

@if ($faq)
<section class="ws-bagian">
    <div class="ws-wrap">
        <div class="ws-kepala-bagian"><span class="ws-label">FAQ</span><h2>Pertanyaan seputar harga & layanan</h2></div>
        <div class="ws-faq">@foreach ($faq as $f)<details><summary>{{ $f['tanya'] }}</summary><div>{{ $f['jawab'] }}</div></details>@endforeach</div>
    </div>
</section>
@endif

@include('site._ajak')
@endsection

@push('scripts')
<script>
document.querySelectorAll('.ws-tab button').forEach(function (b) {
    b.addEventListener('click', function () {
        document.querySelectorAll('.ws-tab button').forEach(function (x) { x.setAttribute('aria-selected', x === b ? 'true' : 'false'); });
        document.querySelectorAll('.ws-paket-grup').forEach(function (g) { g.classList.toggle('on', g.id === b.getAttribute('aria-controls')); });
    });
});
</script>
@endpush
