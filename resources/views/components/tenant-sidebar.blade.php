@php
    $me = auth()->user();
    $menuLembaga = \App\Support\Web\TenantMenu::untuk($me);
    if (! $menuLembaga && class_exists(\App\Support\Web\KaryawanMenu::class)) {
        $menuLembaga = \App\Support\Web\KaryawanMenu::untuk($me); // C7: menu web karyawan perusahaan
    }
    if (! $menuLembaga && class_exists(\App\Support\Web\SantriMenu::class)) {
        $menuLembaga = \App\Support\Web\SantriMenu::untuk($me); // C10: menu web santri pondok / TPQ
    }
    $rumah = \App\Support\Web\TenantHome::rumah($me);
@endphp
<div class="main-sidebar sidebar-style-2">
    <aside id="sidebar-wrapper">
        <div class="sidebar-brand"><a href="{{ $rumah }}">{{ \Illuminate\Support\Str::limit($me->company?->name ?? \App\Support\Brand::name(), 22) }}</a></div>
        <div class="sidebar-brand sidebar-brand-sm"><a href="{{ $rumah }}">{{ strtoupper(mb_substr($me->company?->name ?? 'AP', 0, 2)) }}</a></div>
        <ul class="sidebar-menu">
            @foreach ($menuLembaga as $grup => $items)
                <li class="menu-header">{{ $grup }}</li>
                @foreach ($items as $item)
                    <li class="{{ request()->routeIs($item['active']) ? 'active' : '' }}">
                        <a href="{{ route($item['route']) }}" class="nav-link">
                            <i class="fas {{ $item['icon'] }}"></i><span>{{ $item['label'] }}</span>
                            @if (! empty($item['badge']))
                                <span class="badge badge-warning ml-auto" style="position:static;width:auto;padding:2px 7px">{{ $item['badge'] > 99 ? '99+' : $item['badge'] }}</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            @endforeach
        </ul>
    </aside>
</div>
