{{-- H1: tab menu halaman Hardware --}}
<ul class="nav nav-pills mb-4">
    <li class="nav-item"><a class="nav-link {{ request()->routeIs('superadmin.hardware.index', 'superadmin.hardware.show', 'superadmin.hardware.create', 'superadmin.hardware.edit') ? 'active' : '' }}" href="{{ route('superadmin.hardware.index') }}"><i class="fas fa-microchip"></i> Inventaris</a></li>
    <li class="nav-item"><a class="nav-link {{ request()->routeIs('superadmin.hardware.withdrawals') ? 'active' : '' }}" href="{{ route('superadmin.hardware.withdrawals') }}"><i class="fas fa-truck-loading"></i> Harus Ditarik</a></li>
    <li class="nav-item"><a class="nav-link {{ request()->routeIs('superadmin.hardware.customers') ? 'active' : '' }}" href="{{ route('superadmin.hardware.customers') }}"><i class="fas fa-building"></i> Cara Absen Pelanggan</a></li>
    <li class="nav-item"><a class="nav-link {{ request()->routeIs('superadmin.hardware.prices') ? 'active' : '' }}" href="{{ route('superadmin.hardware.prices') }}"><i class="fas fa-tags"></i> Harga & Paket</a></li>
</ul>
