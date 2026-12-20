<ul class="nav nav-tabs mb-3 no-print">
    @foreach (['hr.reports.index' => ['Laporan harian', 'hr.reports.index|hr.reports.daily.*'], 'hr.reports.monthly.index' => ['Laporan bulanan', 'hr.reports.monthly.*'], 'hr.reports.kpi' => ['KPI', 'hr.reports.kpi*'], 'hr.reports.notes.index' => ['Catatan HR', 'hr.reports.notes.*']] as $rt => [$label, $pola])
        <li class="nav-item"><a class="nav-link {{ request()->routeIs(...explode('|', $pola)) ? 'active' : '' }}" href="{{ route($rt) }}">{{ $label }}</a></li>
    @endforeach
</ul>
