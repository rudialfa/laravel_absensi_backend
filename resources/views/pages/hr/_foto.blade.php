@php $src = $path ? (\Illuminate\Support\Str::startsWith($path, ['http://', 'https://']) ? $path : asset($path)) : null; @endphp
@if ($src)<a href="{{ $src }}" target="_blank" rel="noopener" title="{{ $judul ?? 'Foto' }}"><img src="{{ $src }}" class="tw-foto" alt="{{ $judul ?? 'Foto' }}" loading="lazy"></a>@else<span class="text-muted">&ndash;</span>@endif
