@extends('layouts.tenant')
@section('title', "Mutaba'ah & Tahfidz")
@section('header-action')
    <a href="{{ route('pondok.web.mutabaah.rekap') }}" class="btn btn-outline-primary">Rekap posisi</a>
    <a href="{{ route('pondok.web.mutabaah.export', request()->query() + ['tanggal' => $tgl]) }}" class="btn btn-success"><i class="fas fa-file-excel"></i> Excel</a>
    <a href="{{ route('pondok.web.mutabaah.create', ['tanggal' => $tgl]) }}" class="btn btn-primary"><i class="fas fa-plus"></i> Catat ngaji</a>
@endsection
@section('main')
    <div class="card">
        <div class="card-body pb-2">
            <form class="form-row align-items-end" method="GET">
                <div class="col-md-3 mb-2"><label class="mb-1">Tanggal</label><input type="date" name="tanggal" class="form-control" value="{{ $tgl }}" max="{{ now()->toDateString() }}"></div>
                <div class="col-md-2 mb-2"><label class="mb-1">Sesi</label><select name="sesi" class="form-control"><option value="">Semua</option>
                    @foreach (\App\Models\MutabaahYaumiyah::SEMUA_SESI as $s)<option value="{{ $s }}" @selected(request('sesi') === $s)>{{ ucfirst($s) }}</option>@endforeach</select></div>
                <div class="col-md-2 mb-2"><label class="mb-1">Kitab</label><select name="kitab" class="form-control"><option value="">Semua</option>
                    @foreach (\App\Models\MutabaahYaumiyah::SEMUA_KITAB as $k)<option value="{{ $k }}" @selected(request('kitab') === $k)>{{ ucfirst($k) }}</option>@endforeach</select></div>
                <div class="col-md-3 mb-2"><label class="mb-1">Cari santri</label><input type="text" name="q" class="form-control" value="{{ request('q') }}"></div>
                <div class="col-md-2 mb-2"><div class="custom-control custom-checkbox mb-1"><input type="checkbox" class="custom-control-input" id="bp" name="belum_paraf" value="1" @checked(request()->boolean('belum_paraf'))>
                    <label class="custom-control-label" for="bp">Belum paraf</label></div><button class="btn btn-primary btn-block">Tampilkan</button></div>
            </form>
            <div class="mt-1">{{ \Carbon\Carbon::parse($tgl)->translatedFormat('l, d F Y') }} &middot; {{ $ringkas['sesi'] }} sesi &middot; {{ $ringkas['santri'] }} dari {{ $ringkas['total_santri'] }} santri sudah ngaji
                &middot; {{ $ringkas['belum_paraf'] }} belum diparaf
                @if ($ringkas['belum_paraf'])
                    <form method="POST" action="{{ route('pondok.web.mutabaah.sign-all') }}" class="d-inline ml-2" onsubmit="return confirm('Paraf semua catatan yang belum diparaf pada tanggal ini?')">@csrf
                        <input type="hidden" name="tanggal" value="{{ $tgl }}"><input type="hidden" name="sesi" value="{{ request('sesi') }}">
                        <button class="btn btn-sm btn-outline-success">Paraf semua</button></form>
                @endif
            </div>
        </div>
    </div>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>Sesi</th><th>Santri</th><th>Posisi</th><th>Nilai</th><th>Catatan</th><th>Ustadz</th><th>Paraf</th><th style="min-width:150px"></th></tr></thead>
                    <tbody>
                    @forelse ($rows as $m)
                        <tr>
                            <td>{{ $m->label_sesi }}</td>
                            <td><a href="{{ route('pondok.web.mutabaah.card', $m->santri_id) }}" class="font-weight-bold">{{ $m->santri?->name }}</a><div class="small text-muted">{{ $m->santri?->department }}</div></td>
                            <td>{{ $m->label_posisi }}</td>
                            <td>@include('pages.pondok.mutabaah._nilai', ['m' => $m])</td>
                            <td class="small wrap">{{ $m->catatan }}</td><td class="small">{{ $m->ustadz?->name }}</td>
                            <td>@if ($m->signed_by)<i class="fas fa-check text-success"></i> <span class="small">{{ $m->penandatangan?->name }}</span>
                                @else<form method="POST" action="{{ route('pondok.web.mutabaah.sign', $m->id) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-success">Paraf</button></form>@endif</td>
                            <td class="text-right">
                                <a href="{{ route('pondok.web.mutabaah.edit', $m->id) }}" class="btn btn-sm btn-outline-primary">Ubah</a>
                                <form method="POST" action="{{ route('pondok.web.mutabaah.destroy', $m->id) }}" class="d-inline" onsubmit="return confirm('Hapus catatan ngaji ini?')">@csrf @method('DELETE')
                                    <button class="btn btn-sm btn-link text-danger">Hapus</button></form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">Belum ada catatan ngaji pada tanggal ini.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @if ($belumNgaji->isNotEmpty())
        <div class="card">
            <div class="card-header"><h4>Belum ngaji pada tanggal ini ({{ $belumNgaji->count() }})</h4></div>
            <div class="card-body">
                @foreach ($belumNgaji as $s)
                    <a href="{{ route('pondok.web.mutabaah.create', ['santri' => $s->id, 'tanggal' => $tgl]) }}" class="btn btn-sm btn-light mb-1">{{ $s->name }}</a>
                @endforeach
            </div>
        </div>
    @endif
@endsection
