@php
    $pesanBaruNav = \App\Models\Website\ContactMessage::where('status', 'baru')->count();
    $tabWeb = [
        ['superadmin.website.index', 'superadmin.website.index,superadmin.website.content.*', 'fa-pen-nib', 'Konten Halaman', 0],
        ['superadmin.website.posts.index', 'superadmin.website.posts.*', 'fa-newspaper', 'Blog', 0],
        ['superadmin.website.categories.index', 'superadmin.website.categories.*', 'fa-folder', 'Kategori Blog', 0],
        ['superadmin.website.messages.index', 'superadmin.website.messages.*', 'fa-inbox', 'Pesan Masuk', $pesanBaruNav],
    ];
@endphp
<ul class="nav nav-pills mb-4 flex-wrap" style="gap:6px">
    @foreach ($tabWeb as [$r, $aktif, $ikon, $label, $badge])
        <li class="nav-item">
            <a class="nav-link {{ request()->routeIs(...explode(',', $aktif)) ? 'active' : '' }}" href="{{ route($r) }}">
                <i class="fas {{ $ikon }} mr-1"></i> {{ $label }}
                @if ($badge)<span class="badge badge-danger ml-1">{{ $badge }}</span>@endif
            </a>
        </li>
    @endforeach
    @if (Route::has('web.home'))
        <li class="nav-item ml-auto"><a class="nav-link" href="{{ route('web.home') }}" target="_blank"><i class="fas fa-external-link-alt mr-1"></i> Lihat website</a></li>
    @endif
</ul>
