@extends('layouts.tenant')
@section('title', 'Persetujuan ' . $j['judul'])
@php
    $status = request('status', '');
    $tab = ['' => 'Semua', 'pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'];
@endphp
@section('main')
    <div class="card">
        <div class="card-body pb-2">
            <ul class="nav nav-pills mb-3">
                @foreach ($tab as $k => $v)
                    <li class="nav-item">
                        <a class="nav-link {{ $status === $k ? 'active' : '' }}" href="{{ route($j['route'] . '.index', array_filter(['status' => $k, 'q' => request('q')])) }}">
                            {{ $v }}
                            @if ($k !== '' && isset($counts[$k]))<span class="badge {{ $status === $k ? 'badge-white' : 'badge-primary' }}">{{ $counts[$k] }}</span>@endif
                        </a>
                    </li>
                @endforeach
            </ul>
            <form class="form-inline" method="GET">
                <input type="hidden" name="status" value="{{ $status }}">
                <input type="text" name="q" class="form-control mr-2 mb-2" value="{{ request('q') }}" placeholder="Cari nama / email">
                <button class="btn btn-primary mb-2"><i class="fas fa-search"></i> Cari</button>
            </form>
        </div>
    </div>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>Nama</th><th>Jenis</th><th>Tanggal</th><th>Lama</th><th>Alasan</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($rows as $x)
                        <tr>
                            <td><span class="font-weight-bold">{{ $x['nama'] }}</span><div class="small text-muted">{{ $x['jabatan'] }}</div></td>
                            <td>{{ $x['jenis'] }}</td>
                            <td>{{ $x['tanggal'] }}</td>
                            <td>{{ $x['lama'] }}</td>
                            <td class="wrap small">{{ \Illuminate\Support\Str::limit($x['alasan'], 90) }}</td>
                            <td><span class="badge badge-st-{{ $x['status'] }}">{{ $x['status_label'] }}</span></td>
                            <td class="text-right">
                                <a href="{{ route($j['route'] . '.show', $x['id']) }}" class="btn btn-sm {{ $x['status'] === 'pending' ? 'btn-primary' : 'btn-outline-secondary' }}">
                                    {{ $x['status'] === 'pending' ? 'Periksa' : 'Detail' }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">Tidak ada pengajuan {{ strtolower($j['judul']) }}.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @include('pages.hr._pager')
@endsection
