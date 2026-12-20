{{-- H2: menu atas halaman kartu nama (HR / superadmin) --}}
<nav class="nc-nav">
  <strong>Absen Pintar</strong>
  @if (\App\Modules\NameCard\Http\Controllers\NameCardController::isSuperAdmin(request()))
    <a href="{{ route('superadmin.namecard.index') }}">Panel superadmin</a>
    <a href="{{ route('namecard.index') }}" @class(['on' => request()->routeIs('namecard.index')])>Kartu nama perusahaan</a>
    <a href="{{ route('namecard.admin.index') }}" @class(['on' => request()->routeIs('namecard.admin.*')])>Kelola template</a>
  @else
    <a href="{{ route('company.dashboard') }}">Dashboard HR</a>
    <a href="{{ route('namecard.index') }}" @class(['on' => request()->routeIs('namecard.index')])>Kartu nama</a>
    <a href="{{ route('namecard.packages') }}" @class(['on' => request()->routeIs('namecard.packages', 'namecard.invoice')])>Paket &amp; pembelian</a>
    <a href="{{ route('company.scan.index') }}" @class(['on' => request()->routeIs('company.scan.*')])>Absen scan</a>
  @endif
  <span class="nc-who">{{ auth()->user()->name }}</span>
  <form method="post" action="{{ route('logout') }}">@csrf <button>Keluar</button></form>
</nav>
@if (session('nc_ok'))<div class="nc-wrap nc-flash"><p class="nc-note" role="status">{{ session('nc_ok') }}</p></div>@endif
@if (session('nc_bad'))<div class="nc-wrap nc-flash"><p class="nc-note bad" role="alert">{{ session('nc_bad') }}</p></div>@endif
