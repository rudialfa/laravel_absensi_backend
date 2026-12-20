@extends('layouts.tenant')
@section('title', 'Jadwal & Agenda')
@section('header-action')<a href="{{ route('hr.schedules.create') }}" class="btn btn-primary"><i class="fas fa-plus"></i> Buat jadwal</a>@endsection
@php $warna = ['upcoming' => 'badge-primary', 'done' => 'badge-success', 'canceled' => 'badge-light']; @endphp
@section('main')
    <div class="card">
        <div class="card-body pb-2">
            <ul class="nav nav-pills mb-3">
                @foreach (['mendatang' => 'Akan datang', 'semua' => 'Semua'] as $k => $v)
                    <li class="nav-item"><a class="nav-link {{ $tampil === $k ? 'active' : '' }}" href="{{ route('hr.schedules.index', ['tampil' => $k]) }}">{{ $v }}</a></li>
                @endforeach
            </ul>
            <form class="form-row" method="GET">
                <input type="hidden" name="tampil" value="{{ $tampil }}">
                <div class="col-sm-4 mb-2"><input type="text" name="q" class="form-control" value="{{ request('q') }}" placeholder="Cari judul"></div>
                <div class="col-sm-3 mb-2"><select name="type" class="form-control"><option value="">Semua jenis</option>@foreach ($jenis as $k => $v)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $v }}</option>@endforeach</select></div>
                <div class="col-sm-3 mb-2"><select name="user_id" class="form-control"><option value="">Semua karyawan</option>@foreach ($karyawan as $k)<option value="{{ $k->id }}" @selected((int) request('user_id') === (int) $k->id)>{{ $k->name }}</option>@endforeach</select></div>
                <div class="col-sm-2 mb-2"><button class="btn btn-primary btn-block"><i class="fas fa-search"></i></button></div>
            </form>
        </div>
    </div>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>Waktu</th><th>Judul</th><th>Jenis</th><th>Untuk</th><th>Peserta</th><th>Status</th></tr></thead>
                    <tbody>
                    @forelse ($rows as $s)
                        <tr>
                            <td class="small">{{ $s['date_label'] }}<div class="text-muted">{{ $s['time_label'] }}</div></td>
                            <td class="wrap"><a href="{{ route('hr.schedules.show', $s['id']) }}" class="font-weight-bold">{{ $s['title'] }}</a>
                                @if (! empty($s['location']['name']))<div class="small text-muted"><i class="fas fa-map-marker-alt"></i> {{ $s['location']['name'] }}</div>@endif</td>
                            <td>{{ $s['type_label'] }}</td>
                            <td class="small">{{ $s['user']['name'] ?? '–' }}</td>
                            <td class="small">{{ $s['participant_counts']['total'] ?? 0 }}@if (($s['participant_counts']['accepted'] ?? 0) > 0) <span class="text-success">({{ $s['participant_counts']['accepted'] }} terima)</span>@endif</td>
                            <td><span class="badge {{ $warna[$s['status']] ?? 'badge-light' }}">{{ $s['status_label'] }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">Belum ada jadwal.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @include('pages.hr._pager', ['hal' => ['sekarang' => $rows->currentPage(), 'akhir' => $rows->lastPage(), 'total' => $rows->total()]])
@endsection
