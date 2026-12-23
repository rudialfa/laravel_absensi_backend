@extends('layouts.tenant')
@section('title', 'Asrama')
@section('header-action')
    <a href="{{ route('school.web.boarding.outside') }}" class="btn btn-outline-primary"><i class="fas fa-door-open"></i> Keluar-masuk</a>
    <a href="{{ route('school.web.permissions.index', ['jenis' => 'asrama']) }}" class="btn btn-outline-primary">Izin asrama @if ($menunggu)<span class="badge badge-warning">{{ $menunggu }}</span>@endif</a>
    <a href="{{ route('school.web.boarding.recap') }}" class="btn btn-outline-primary">Rekap</a>
@endsection
@section('main')
    @php $J = \App\Http\Controllers\Web\School\BoardingController::JENIS; @endphp
    <div class="row">
        <div class="col-md-4 mb-3"><div class="card mb-0"><div class="card-body tw-stat">
            <div class="ikon bg-primary"><i class="fas fa-bed"></i></div>
            <div><div class="angka">{{ $penghuni->sum() }}</div><div class="ket">Penghuni di {{ $asrama->where('is_active', true)->count() }} asrama</div></div>
        </div></div></div>
        <div class="col-md-4 mb-3"><a href="{{ route('school.web.boarding.outside') }}" class="text-reset"><div class="card mb-0"><div class="card-body tw-stat">
            <div class="ikon bg-warning"><i class="fas fa-walking"></i></div>
            <div><div class="angka">{{ $jumlahDiLuar }}</div><div class="ket">Sedang di luar asrama</div></div>
        </div></div></a></div>
        <div class="col-md-4 mb-3"><a href="{{ route('school.web.permissions.index', ['jenis' => 'asrama']) }}" class="text-reset"><div class="card mb-0"><div class="card-body tw-stat">
            <div class="ikon bg-info"><i class="fas fa-envelope-open-text"></i></div>
            <div><div class="angka">{{ $menunggu }}</div><div class="ket">Izin asrama menunggu</div></div>
        </div></div></a></div>
    </div>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>Asrama</th><th>Jenis</th><th>Pengasuh</th><th>Jam malam</th><th>Kamar</th><th>Penghuni</th><th>Di luar</th><th>Status</th></tr></thead>
                    <tbody>
                    @forelse ($asrama as $d)
                        @php $kapasitas = $d->rooms->where('is_active', true)->every(fn ($r) => $r->capacity) ? $d->rooms->where('is_active', true)->sum('capacity') : null; @endphp
                        <tr class="{{ $d->is_active ? '' : 'text-muted' }}">
                            <td><a href="{{ route('school.web.boarding.show', $d->id) }}" class="font-weight-bold">{{ $d->name }}</a>
                                @if ($units->count() > 1 && $d->unit)<div class="small text-muted">{{ $d->unit->name }}</div>@endif</td>
                            <td>{{ $J[$d->gender ?? ''] ?? $d->gender }}</td>
                            <td class="small">{{ $d->supervisor?->name }}</td>
                            <td>{{ $d->curfew_time ? substr($d->curfew_time, 0, 5) : '–' }}</td>
                            <td>{{ $d->rooms->where('is_active', true)->count() }}</td>
                            <td>{{ $penghuni[$d->id] ?? 0 }}{{ $kapasitas ? ' / ' . $kapasitas : '' }}</td>
                            <td class="{{ ($diLuar[$d->id] ?? 0) ? 'text-warning font-weight-bold' : '' }}">{{ $diLuar[$d->id] ?? 0 }}</td>
                            <td>{!! $d->is_active ? '<span class="badge badge-success">aktif</span>' : '<span class="badge badge-light">nonaktif</span>' !!}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">Belum ada asrama.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @if ($ubah)
        <div class="card" style="max-width:900px">
            <div class="card-header"><h4>Tambah asrama</h4></div>
            <form method="POST" action="{{ route('school.web.boarding.store') }}">
                @csrf
                <div class="card-body">
                    <div class="form-row">
                        <div class="form-group col-md-4"><label>Nama asrama</label><input type="text" name="name" class="form-control" maxlength="100" required value="{{ old('name') }}"></div>
                        <div class="form-group col-md-2"><label>Jenis</label><select name="gender" class="form-control">@foreach ($J as $k => $v)<option value="{{ $k }}" @selected(old('gender') === $k)>{{ $v }}</option>@endforeach</select></div>
                        <div class="form-group col-md-4"><label>Pengasuh / musyrif</label>
                            <select name="supervisor_user_id" class="form-control"><option value="">—</option>@foreach ($pengasuh as $p)<option value="{{ $p->id }}">{{ $p->name }} ({{ $p->role }})</option>@endforeach</select></div>
                        <div class="form-group col-md-2"><label>Jam malam</label><input type="time" name="curfew_time" class="form-control" value="{{ old('curfew_time') }}"></div>
                    </div>
                    @if ($units->count() > 1)
                        <div class="form-group" style="max-width:300px"><label>Unit</label><select name="school_unit_id" class="form-control"><option value="">—</option>@foreach ($units as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select></div>
                    @endif
                    <small class="text-muted">Jenis putra/putri: santri lain jenis kelamin tidak bisa ditempatkan. Masuk sesudah jam malam tanpa izin dicatat terlambat. Pengasuh bisa memutuskan izin santri asramanya dari aplikasi HP.</small>
                </div>
                <div class="card-footer text-right"><button class="btn btn-primary"><i class="fas fa-plus"></i> Tambah asrama</button></div>
            </form>
        </div>
    @endif
@endsection
