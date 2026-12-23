{{-- W9b: tab laporan santri. Butuh $aktif --}}
<ul class="nav nav-pills mb-3">
    <li class="nav-item"><a class="nav-link {{ $aktif === 'harian' ? 'active' : '' }}" href="{{ route('pondok.web.reports.index') }}">Laporan harian</a></li>
    <li class="nav-item"><a class="nav-link {{ $aktif === 'bulanan' ? 'active' : '' }}" href="{{ route('pondok.web.reports.monthly.index') }}">Laporan bulanan</a></li>
    <li class="nav-item"><a class="nav-link {{ $aktif === 'nilai' ? 'active' : '' }}" href="{{ route('pondok.web.reports.kpi') }}">Nilai</a></li>
</ul>
