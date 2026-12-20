@extends('layouts.tenant')
@section('title', 'Poin ' . $s->name)
@section('header-action')
    <a href="{{ route('school.web.points.index', $s->current_class_id ? ['kelas' => $s->current_class_id] : []) }}" class="btn btn-outline-secondary">&laquo; Rekap poin</a>
    <a href="{{ route('school.web.students.show', $s->id) }}" class="btn btn-outline-primary">Data siswa</a>
@endsection
@section('main')
    <div class="row">
        <div class="col-md-4 mb-3"><div class="card mb-0"><div class="card-body tw-stat">
            <div class="ikon bg-danger"><i class="fas fa-exclamation-triangle"></i></div>
            <div><div class="angka">{{ $total['total'] }}</div><div class="ket">Total poin {{ $total['periode'] }}</div></div>
        </div></div></div>
        <div class="col-md-4 mb-3"><div class="card mb-0"><div class="card-body tw-stat">
            <div class="ikon bg-warning"><i class="fas fa-minus-circle"></i></div>
            <div><div class="angka">{{ $total['pelanggaran'] }}</div><div class="ket">Pelanggaran</div></div>
        </div></div></div>
        <div class="col-md-4 mb-3"><div class="card mb-0"><div class="card-body tw-stat">
            <div class="ikon bg-success"><i class="fas fa-trophy"></i></div>
            <div><div class="angka">{{ $total['prestasi'] }}</div><div class="ket">Prestasi (mengurangi)</div></div>
        </div></div></div>
    </div>

    @if ($ubah && $s->status === 'aktif')
        <div class="card">
            <div class="card-header"><h4>Catat poin</h4></div>
            <div class="card-body">
                @if ($jenis->isEmpty())
                    <p class="text-muted mb-0">Belum ada jenis yang bisa dicatat manual. <a href="{{ route('school.web.points.types') }}">Atur jenis</a>.</p>
                @else
                    <form method="POST" action="{{ route('school.web.points.record', $s->id) }}" class="form-row">
                        @csrf
                        <div class="col-md-4 mb-2">
                            <select name="violation_type_id" class="form-control" required>
                                @foreach ($jenis as $j)<option value="{{ $j->id }}">{{ $j->category === 'prestasi' ? '★ ' : '' }}{{ $j->name }} ({{ $j->category === 'prestasi' ? '-' : '+' }}{{ $j->points }})</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-2 mb-2"><input type="date" name="date" class="form-control" value="{{ $hariIni }}" max="{{ $hariIni }}"></div>
                        <div class="col-md-4 mb-2"><input type="text" name="notes" class="form-control" maxlength="255" placeholder="Catatan (opsional)"></div>
                        <div class="col-md-2 mb-2"><button class="btn btn-primary btn-block">Catat</button></div>
                    </form>
                    <small class="text-muted">Poin terlambat / alpa / bolos dicatat otomatis dari absensi, tidak perlu dicatat di sini.</small>
                @endif
            </div>
        </div>
    @endif

    <div class="card">
        <div class="card-header"><h4>Riwayat poin {{ $total['periode'] }}</h4></div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>Tanggal</th><th>Jenis</th><th>Poin</th><th>Sumber</th><th>Dicatat oleh</th><th>Catatan</th>@if ($ubah)<th></th>@endif</tr></thead>
                    <tbody>
                    @forelse ($riwayat as $p)
                        <tr class="{{ $p->voided_at ? 'text-muted' : '' }}">
                            <td>{{ $p->date->format('d/m/Y') }}</td>
                            <td>{!! $p->voided_at ? '<del>' . e($p->type?->name) . '</del>' : e($p->type?->name) !!}</td>
                            <td class="font-weight-bold">{{ $p->nilai > 0 ? '+' . $p->nilai : $p->nilai }}</td>
                            <td>{{ $p->source === 'otomatis' ? 'otomatis' : 'manual' }}</td>
                            <td class="small">{{ $p->recorder?->name ?? 'sistem' }}</td>
                            <td class="small wrap">{{ $p->notes }}@if ($p->voided_at)<div class="text-danger">Dibatalkan: {{ $p->void_reason }}</div>@endif</td>
                            @if ($ubah)
                                <td>
                                    @unless ($p->voided_at)
                                        <form method="POST" action="{{ route('school.web.points.void', $p->id) }}" class="form-inline" onsubmit="return confirm('Batalkan poin ini?')">
                                            @csrf
                                            <input type="text" name="reason" class="form-control form-control-sm mr-1" maxlength="255" required placeholder="Alasan batal" style="width:140px">
                                            <button class="btn btn-sm btn-outline-danger">Batalkan</button>
                                        </form>
                                    @endunless
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">Belum ada poin pada periode ini.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
