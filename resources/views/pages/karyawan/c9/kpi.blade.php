{{-- C9: KPI / skor kinerja karyawan --}}
@extends('layouts.tenant')
@section('title', 'KPI Saya')
@php $nama = fn ($m, $y) => \Illuminate\Support\Carbon::create((int) $y, (int) $m, 1)->translatedFormat('F Y'); @endphp
@section('header-action')
    <form method="GET" class="form-inline">
        <select name="tahun" class="form-control form-control-sm mr-2">@for ($t = now()->year; $t >= 2024; $t--)<option value="{{ $t }}" @selected($t === $tahun)>{{ $t }}</option>@endfor</select>
        <button class="btn btn-sm btn-primary">Tampilkan</button>
    </form>
@endsection
@section('main')
    <div class="row">
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header"><h4>Skor saya {{ $tahun }}</h4></div>
                <div class="card-body p-0"><table class="table table-sm table-striped mb-0 tw-table">
                    <thead><tr><th>Bulan</th><th class="text-right">Target</th><th class="text-right">Tercapai</th><th class="text-right">Capaian</th><th class="text-right">Skor</th></tr></thead>
                    @forelse ($skor as $s)
                        <tr>
                            <td><a href="{{ route('karyawan.kpi', ['tahun' => $tahun, 'bulan' => sprintf('%04d-%02d', $s['year'], $s['month'])]) }}">{{ $nama($s['month'], $s['year']) }}</a></td>
                            <td class="text-right">{{ $s['total_targets'] ?? 0 }}</td>
                            <td class="text-right">{{ $s['targets_achieved'] ?? 0 }}</td>
                            <td class="text-right">{{ $s['achievement_rate'] ?? 0 }}%</td>
                            <td class="text-right font-weight-bold">{{ $s['final_score'] ?? 0 }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-5">Belum ada skor KPI. HR menghitungnya dari laporan harian setiap bulan.</td></tr>
                    @endforelse
                </table></div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header"><h4>Peringkat {{ $bulan->translatedFormat('F Y') }}</h4>
                    @if ($peringkat)<div class="card-header-action"><span class="badge badge-primary">Posisi saya: {{ $peringkat }}</span></div>@endif</div>
                <div class="card-body p-0"><table class="table table-sm mb-0">
                    @forelse ($papan as $x)
                        <tr class="{{ ! empty($x['is_me']) ? 'table-primary font-weight-bold' : '' }}"><td style="width:48px">#{{ $x['rank'] ?? '' }}</td><td>{{ $x['user']['name'] ?? '' }}<div class="small text-muted">{{ $x['user']['department'] ?? '' }}</div></td><td class="text-right">{{ $x['final_score'] ?? 0 }}</td></tr>
                    @empty
                        <tr><td class="text-center text-muted py-4">Belum ada peringkat untuk bulan ini.</td></tr>
                    @endforelse
                </table></div>
            </div>
        </div>
    </div>
@endsection
