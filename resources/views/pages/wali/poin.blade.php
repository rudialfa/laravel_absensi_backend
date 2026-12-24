{{-- C11: poin pelanggaran & prestasi anak (periode berjalan) --}}
@extends('pages.wali._layout')
@section('title', 'Poin')
@section('main')
    @include('pages.wali._tab', ['aktif' => 'poin'])
    @if (! $kunci)
        @php $s = $poin['summary'] ?? []; @endphp
        <div class="row">
            <div class="col-md-4"><div class="card card-statistic-1"><div class="card-wrap p-3"><div class="text-muted small">Pelanggaran</div><div class="h4 mb-0 text-danger">{{ (int) ($s['pelanggaran'] ?? 0) }}</div></div></div></div>
            <div class="col-md-4"><div class="card card-statistic-1"><div class="card-wrap p-3"><div class="text-muted small">Prestasi</div><div class="h4 mb-0 text-success">{{ (int) ($s['prestasi'] ?? 0) }}</div></div></div></div>
            <div class="col-md-4"><div class="card card-statistic-1"><div class="card-wrap p-3"><div class="text-muted small">Total poin ({{ $s['periode'] ?? 'periode berjalan' }})</div><div class="h4 mb-0" id="totalPoin">{{ (int) ($s['total'] ?? 0) }}</div></div></div></div>
        </div>
        <div class="card"><div class="card-header"><h4>Riwayat poin</h4></div>
            <div class="card-body p-0"><div class="table-responsive">
                <table class="table table-sm table-striped mb-0 tw-table">
                    <thead><tr><th>Tanggal</th><th>Jenis</th><th>Kategori</th><th class="text-right">Poin</th><th>Catatan</th></tr></thead>
                    @forelse ($poin['history'] ?? [] as $p)
                        <tr>
                            <td>{{ \Illuminate\Support\Carbon::parse($p['tanggal'])->format('d/m/Y') }}</td>
                            <td class="wrap">{{ $p['jenis'] ?? '-' }}</td>
                            <td><span class="badge badge-{{ ($p['kategori'] ?? '') === 'prestasi' ? 'success' : 'danger' }}">{{ ucfirst($p['kategori'] ?? '') }}</span></td>
                            <td class="text-right">{{ $p['poin'] ?? 0 }}</td>
                            <td class="wrap small">{{ $p['catatan'] ?? '' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">Belum ada catatan poin di periode ini.</td></tr>
                    @endforelse
                </table>
            </div></div>
        </div>
    @endif
@endsection
