{{-- C2: filter & isi laporan harian per rentang tanggal (web HR & web ustadz).
     Butuh: $rg, $status, $pilih, $orangList, $mode, $routeIndex, $routeShow, $orangParam, $orangLabel;
     mode rentang: $ringkasan, $laporan --}}
@php
    $hariIni = now()->startOfDay();
    $cepat = [
        'Hari ini' => [$hariIni, $hariIni],
        '7 hari' => [$hariIni->copy()->subDays(6), $hariIni],
        'Bulan ini' => [$hariIni->copy()->startOfMonth(), $hariIni],
        'Bulan lalu' => [$hariIni->copy()->subMonthNoOverflow()->startOfMonth(), $hariIni->copy()->subMonthNoOverflow()->endOfMonth()],
    ];
    $sama = fn ($a, $b) => $rg['dari']->isSameDay($a) && $rg['sampai']->isSameDay($b);
@endphp
<div class="card">
    <div class="card-body pb-2">
        <form method="GET" class="form-row align-items-end">
            <div class="col-6 col-md-2 mb-2"><label class="small mb-1">Dari tanggal</label>
                <input type="date" name="dari" class="form-control" value="{{ $rg['dari']->toDateString() }}" max="{{ $hariIni->toDateString() }}"></div>
            <div class="col-6 col-md-2 mb-2"><label class="small mb-1">Sampai tanggal</label>
                <input type="date" name="sampai" class="form-control" value="{{ $rg['sampai']->toDateString() }}" max="{{ $hariIni->toDateString() }}"></div>
            <div class="col-12 col-md-3 mb-2"><label class="small mb-1">{{ $orangLabel }}</label>
                <select name="{{ $orangParam }}" class="form-control">
                    <option value="">Semua {{ strtolower($orangLabel) }}</option>
                    @foreach ($orangList as $o)<option value="{{ $o->id }}" @selected($pilih === $o->id)>{{ $o->name }}{{ $o->department ? ' - ' . $o->department : '' }}</option>@endforeach
                </select></div>
            <div class="col-12 col-md-3 mb-2"><label class="small mb-1">Status</label>
                <select name="status" class="form-control">
                    @foreach (\App\Support\Web\LaporanHarianRentang::STATUS as $k => $v)<option value="{{ $k }}" @selected($status === $k)>{{ $v }}</option>@endforeach
                </select></div>
            <div class="col-12 col-md-2 mb-2"><button class="btn btn-primary btn-block">Tampilkan</button></div>
        </form>
        <div class="mb-2">
            @foreach ($cepat as $nama => [$a, $b])
                <a href="{{ route($routeIndex, array_filter(['dari' => $a->toDateString(), 'sampai' => $b->toDateString(), $orangParam => $pilih ?: null, 'status' => $status ?: null])) }}"
                   class="btn btn-sm {{ $sama($a, $b) ? 'btn-info' : 'btn-outline-info' }} mb-1">{{ $nama }}</a>
            @endforeach
            <span class="small text-muted ml-1">Periode: <b>{{ \App\Support\Web\LaporanHarianRentang::label($rg['dari'], $rg['sampai']) }}</b>
                ({{ $rg['hari'] }} hari, paling lama {{ \App\Support\Web\LaporanHarianRentang::MAKS_HARI }} hari)</span>
        </div>
        @if ($rg['pesan'])<div class="alert alert-warning py-2 mb-2">{{ $rg['pesan'] }}</div>@endif
    </div>
</div>

@if ($mode === 'rentang')
    @php
        $tot = ['isi' => $ringkasan->sum('isi'), 'tercapai' => $ringkasan->sum('tercapai'), 'tidak' => $ringkasan->sum('tidak'), 'sore' => $ringkasan->sum('sore')];
        $persen = ($tot['tercapai'] + $tot['tidak']) ? round($tot['tercapai'] / ($tot['tercapai'] + $tot['tidak']) * 100, 1) : null;
    @endphp
    <div class="row">
        <div class="col-6 col-md-3"><div class="card card-body py-3 mb-3"><div class="small text-muted">Laporan masuk</div><div class="h4 mb-0">{{ $tot['isi'] }}</div></div></div>
        <div class="col-6 col-md-3"><div class="card card-body py-3 mb-3"><div class="small text-muted">Tercapai</div><div class="h4 mb-0 text-success">{{ $tot['tercapai'] }}</div></div></div>
        <div class="col-6 col-md-3"><div class="card card-body py-3 mb-3"><div class="small text-muted">Tidak tercapai</div><div class="h4 mb-0 text-danger">{{ $tot['tidak'] }}</div></div></div>
        <div class="col-6 col-md-3"><div class="card card-body py-3 mb-3"><div class="small text-muted">Menunggu sore / % tercapai</div><div class="h4 mb-0">{{ $tot['sore'] }} <small class="text-muted">/ {{ $persen === null ? '–' : $persen . '%' }}</small></div></div></div>
    </div>

    <div class="card">
        <div class="card-header"><h4>Ringkasan per {{ strtolower($orangLabel) }}</h4></div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-striped mb-0 tw-table">
                    <thead><tr><th>Nama</th><th class="text-center">Hari mengisi</th><th class="text-center">Tidak mengisi</th><th class="text-center">Tercapai</th>
                        <th class="text-center">Tidak tercapai</th><th class="text-center">Menunggu sore</th><th class="text-center">% tercapai</th></tr></thead>
                    <tbody>
                    @forelse ($ringkasan as $x)
                        <tr>
                            <td class="font-weight-bold"><a href="{{ route($routeIndex, array_filter(['dari' => $rg['dari']->toDateString(), 'sampai' => $rg['sampai']->toDateString(), $orangParam => $x['user']->id])) }}">{{ $x['user']->name }}</a>
                                <div class="small text-muted font-weight-normal">{{ $x['user']->department }}</div></td>
                            <td class="text-center">{{ $x['isi'] }}</td>
                            <td class="text-center text-muted">{{ $x['kosong'] }}</td>
                            <td class="text-center text-success">{{ $x['tercapai'] }}</td>
                            <td class="text-center text-danger">{{ $x['tidak'] }}</td>
                            <td class="text-center">{{ $x['sore'] }}</td>
                            <td class="text-center">{{ $x['persen'] === null ? '–' : $x['persen'] . '%' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">Belum ada {{ strtolower($orangLabel) }} aktif.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h4>Daftar laporan ({{ $laporan->total() }})</h4></div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-striped mb-0 tw-table">
                    <thead><tr><th>Tanggal</th><th>Nama</th><th>Target pagi</th><th>Capaian sore</th><th>Status</th></tr></thead>
                    <tbody>
                    @forelse ($laporan as $r)
                        <tr>
                            <td class="text-nowrap">{{ $r->date?->translatedFormat('D, d M Y') }}</td>
                            <td>{{ $r->user?->name }}<div class="small text-muted">{{ $r->user?->department }}</div></td>
                            <td class="wrap small">{{ \Illuminate\Support\Str::limit($r->target, 120) }}</td>
                            <td class="wrap small">{{ $r->achievement !== null ? \Illuminate\Support\Str::limit($r->achievement, 120) : '–' }}</td>
                            <td>
                                @if ($r->achievement === null)<span class="badge badge-warning">Menunggu sore</span>
                                @elseif ($r->is_achieved)<span class="badge badge-success">Tercapai</span>
                                @else<span class="badge badge-danger">Tidak tercapai</span>@endif
                                <a href="{{ route($routeShow, $r->id) }}" class="ml-1 small">detail</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">Tidak ada laporan pada periode ini.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if ($laporan->hasPages())<div class="card-footer">{{ $laporan->links() }}</div>@endif
    </div>
@endif
