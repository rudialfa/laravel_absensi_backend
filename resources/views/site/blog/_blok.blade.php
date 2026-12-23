{{-- B3: tampilkan isi artikel per blok (teks, subjudul, gambar, galeri, kutipan, video) --}}
@foreach ((array) $blok as $b)
    @switch($b['type'] ?? '')
        @case('text')
            {!! \App\Support\Web\HtmlBersih::bersihkan($b['html'] ?? '') !!}
            @break
        @case('heading')
            @if (($b['level'] ?? 2) == 3)<h3>{{ $b['text'] }}</h3>@else<h2>{{ $b['text'] }}</h2>@endif
            @break
        @case('image')
            @if (! empty($b['src']) && is_file(public_path($b['src'])))
                <figure class="{{ ! empty($b['wide']) ? 'lebar' : '' }}">
                    <img src="{{ asset($b['src']) }}" alt="{{ $b['alt'] ?? ($b['caption'] ?? $judul) }}" loading="lazy">
                    @if (! empty($b['caption']))<figcaption>{{ $b['caption'] }}</figcaption>@endif
                </figure>
            @endif
            @break
        @case('gallery')
            @php($gl = array_filter((array) ($b['items'] ?? []), fn ($g) => ! empty($g['src']) && is_file(public_path($g['src']))))
            @if ($gl)
                <figure>
                    <div class="ws-galeri">
                        @foreach ($gl as $g)<a href="{{ asset($g['src']) }}" target="_blank" rel="noopener"><img src="{{ asset($g['src']) }}" alt="{{ $b['caption'] ?? $judul }}" loading="lazy"></a>@endforeach
                    </div>
                    @if (! empty($b['caption']))<figcaption>{{ $b['caption'] }}</figcaption>@endif
                </figure>
            @endif
            @break
        @case('quote')
            <blockquote class="ws-kutip"><p>{{ $b['text'] }}</p>@if (! empty($b['by']))<cite>{{ $b['by'] }}</cite>@endif</blockquote>
            @break
        @case('video')
            @if (preg_match('/^[A-Za-z0-9_\-]{11}$/', (string) ($b['youtube'] ?? '')))
                <figure>
                    <div class="ws-video"><iframe src="https://www.youtube-nocookie.com/embed/{{ $b['youtube'] }}" title="{{ $b['caption'] ?? 'Video' }}" loading="lazy"
                        allow="accelerometer; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe></div>
                    @if (! empty($b['caption']))<figcaption>{{ $b['caption'] }}</figcaption>@endif
                </figure>
            @endif
            @break
    @endswitch
@endforeach
