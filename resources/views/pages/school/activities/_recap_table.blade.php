{{-- Tabel rekap umum (dipakai rekap kegiatan & rekap asrama). Butuh: $dari, $sampai, $rows, $aksi, $unduh, $filterNama, $filterPilih, $filterSemua, $pilihan --}}
<div class="card">
    <div class="card-body pb-2">
        <form class="form-row" method="GET" action="{{ $aksi }}">
            <div class="col-md-3 mb-2"><input type="date" name="dari" class="form-control" value="{{ $dari }}"></div>
            <div class="col-md-3 mb-2"><input type="date" name="sampai" class="form-control" value="{{ $sampai }}"></div>
            <div class="col-md-4 mb-2"><select name="{{ $filterNama }}" class="form-control"><option value="">{{ $filterSemua }}</option>
                @foreach ($pilihan as $p)<option value="{{ $p->id }}" @selected((int) $filterPilih === $p->id)>{{ $p->name }}</option>@endforeach</select></div>
            <div class="col-md-2 mb-2"><button class="btn btn-primary btn-block">Tampilkan</button></div>
        </form>
    </div>
</div>
@php
    $kolom = $rows ? array_values(array_filter(array_keys($rows[0]), fn ($x) => ! str_starts_with((string) $x, '_'))) : [];
@endphp
<div class="card">
    <div class="card-header"><h4>{{ \Carbon\Carbon::parse($dari)->format('d/m/Y') }} – {{ \Carbon\Carbon::parse($sampai)->format('d/m/Y') }} <small class="text-muted">{{ count($rows) }} baris</small></h4>
        <div class="card-header-action"><a href="{{ $unduh }}" class="btn btn-sm btn-success"><i class="fas fa-file-excel"></i> Unduh Excel</a></div></div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-striped table-sm mb-0 tw-table">
                <thead><tr>@foreach ($kolom as $c)<th>{{ ucfirst(str_replace('_', ' ', $c)) }}</th>@endforeach</tr></thead>
                <tbody>
                @forelse ($rows as $r)
                    <tr>@foreach ($kolom as $c)<td>{{ is_bool($r[$c]) ? ($r[$c] ? 'ya' : '') : $r[$c] }}</td>@endforeach</tr>
                @empty
                    <tr><td class="text-center text-muted py-4">Tidak ada data pada rentang ini.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
