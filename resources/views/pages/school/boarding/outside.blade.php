@extends('layouts.tenant')
@section('title', 'Keluar-Masuk Asrama')
@section('header-action')
    <a href="{{ route('school.web.boarding.index') }}" class="btn btn-outline-secondary">&laquo; Asrama</a>
@endsection
@section('main')
    <div class="card">
        <div class="card-body pb-2">
            <form class="form-row" method="GET">
                <div class="col-md-4 mb-2"><select name="asrama" class="form-control" onchange="this.form.submit()"><option value="">Semua asrama</option>
                    @foreach ($semua as $a)<option value="{{ $a->id }}" @selected($asramaId === $a->id)>{{ $a->name }}</option>@endforeach</select></div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h4>Sedang di luar asrama ({{ $diLuar->count() }})</h4></div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>Santri</th><th>Asrama</th><th>Keluar</th><th>Izin</th><th>Batas kembali</th></tr></thead>
                    <tbody>
                    @forelse ($diLuar as $m)
                        @php $lewat = $m->leave?->return_due_at && $m->leave->return_due_at->isPast(); @endphp
                        <tr class="{{ $m->flag === 'tanpa_izin' || $lewat ? 'table-warning' : '' }}">
                            <td>{{ $m->student?->name }} <span class="small text-muted">{{ $m->student?->nis }}{{ $m->student?->currentClass ? ' · ' . $m->student->currentClass->name : '' }}</span></td>
                            <td>{{ $m->dormitory?->name }}</td>
                            <td class="small">{{ $m->moved_at->copy()->setTimezone($tz)->format('d/m H:i') }}</td>
                            <td>{!! $m->leave ? e(ucfirst($m->leave->type)) : '<span class="badge badge-danger">tanpa izin</span>' !!}</td>
                            <td class="small {{ $lewat ? 'text-danger font-weight-bold' : '' }}">{{ $m->leave?->return_due_at?->copy()->setTimezone($tz)->format('d/m H:i') }}{{ $lewat ? ' (lewat)' : '' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">Semua santri berada di asrama.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @if ($ubah)
        <div class="card" style="max-width:900px">
            <div class="card-header"><h4>Catat keluar / masuk manual</h4></div>
            <form method="POST" action="{{ route('school.web.boarding.movements.store') }}">
                @csrf
                <div class="card-body">
                    <div class="form-row">
                        <div class="form-group col-md-3"><label>NIS</label><input type="text" name="nis" class="form-control" maxlength="30" required value="{{ old('nis') }}"></div>
                        <div class="form-group col-md-2"><label>Arah</label><select name="arah" class="form-control"><option value="keluar">Keluar</option><option value="masuk" @selected(old('arah') === 'masuk')>Masuk</option></select></div>
                        <div class="form-group col-md-3"><label>Jam</label><input type="datetime-local" name="jam" class="form-control" value="{{ old('jam', $sekarang) }}" max="{{ $sekarang }}"></div>
                        <div class="form-group col-md-4"><label>Catatan</label><input type="text" name="catatan" class="form-control" maxlength="255" value="{{ old('catatan') }}" placeholder="misal lupa kartu"></div>
                    </div>
                    <small class="text-muted">Untuk santri yang lupa / kehilangan kartu. Keluar memakai izin yang sudah disetujui bila ada; tanpa izin tetap dicatat dan ditandai. Masuk melewati batas izin / jam malam ditandai terlambat.</small>
                </div>
                <div class="card-footer text-right"><button class="btn btn-primary">Catat</button></div>
            </form>
        </div>
    @endif

    <div class="card">
        <div class="card-header"><h4>Riwayat terakhir</h4></div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>Waktu</th><th>Santri</th><th>Asrama</th><th>Arah</th><th>Tanda</th><th>Sumber</th><th>Catatan</th></tr></thead>
                    <tbody>
                    @forelse ($riwayat as $m)
                        <tr>
                            <td class="small">{{ $m->moved_at->copy()->setTimezone($tz)->format('d/m H:i') }}</td>
                            <td>{{ $m->student?->name }} <span class="small text-muted">{{ $m->student?->nis }}</span></td>
                            <td class="small">{{ $m->dormitory?->name }}</td>
                            <td>{{ $m->direction }}</td>
                            <td>@if ($m->flag === 'tanpa_izin')<span class="badge badge-danger">tanpa izin</span>@elseif ($m->flag === 'terlambat')<span class="badge badge-warning">terlambat {{ $m->late_minutes }} mnt</span>@elseif ($m->leave)<span class="badge badge-info">izin {{ $m->leave->type }}</span>@endif</td>
                            <td class="small">{{ $m->source === 'manual' ? 'manual: ' . ($m->recorder?->name ?? '') : 'kartu' }}</td>
                            <td class="small wrap">{{ $m->notes }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">Belum ada catatan keluar-masuk.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
