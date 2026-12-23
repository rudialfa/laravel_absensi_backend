{{-- B3: kartu artikel di daftar blog --}}
<a class="ws-artikel ws-anim" href="{{ $a->url() }}">
    <div class="smpl">
        @if ($c = $a->coverUrl())<img src="{{ $c }}" alt="{{ $a->title }}" loading="lazy">@else{!! \App\Support\Web\Ikon::svg('dokumen') !!}@endif
    </div>
    <div class="isi">
        <div class="ws-meta">
            @if ($a->category)<span class="kat">{{ $a->category->name }}</span>@endif
            <span>{{ $a->published_at?->timezone('Asia/Jakarta')->locale('id')->translatedFormat('j M Y') }}</span>
            <span>· {{ $a->menitBaca() }} menit baca</span>
        </div>
        <h3>{{ $a->title }}</h3>
        <p>{{ \Illuminate\Support\Str::limit($a->ringkasan(), 140) }}</p>
        <span class="ws-tautan">Baca {!! \App\Support\Web\Ikon::svg('panah') !!}</span>
    </div>
</a>
