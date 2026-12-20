@extends('layouts.tenant')
@section('title', 'Pinjaman Karyawan')
@php
    $C = \App\Http\Controllers\Web\Hr\HrLoanController::class;
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $warna = ['pending' => 'badge-warning', 'active' => 'badge-primary', 'paid' => 'badge-success', 'rejected' => 'badge-danger', 'canceled' => 'badge-light'];
@endphp
@section('header-action')
    <a href="{{ route('hr.loans.export', request()->query()) }}" class="btn btn-success"><i class="fas fa-file-excel"></i> Excel</a>
    <a href="{{ route('hr.loans.create') }}" class="btn btn-primary"><i class="fas fa-plus"></i> Buat pinjaman</a>
@endsection
@section('main')
    <div class="card">
        <div class="card-body pb-2">
            <ul class="nav nav-pills mb-3">
                <li class="nav-item"><a class="nav-link {{ $status === '' ? 'active' : '' }}" href="{{ route('hr.loans.index') }}">Semua</a></li>
                @foreach ($C::STATUS as $k => $v)
                    <li class="nav-item"><a class="nav-link {{ $status === $k ? 'active' : '' }}" href="{{ route('hr.loans.index', ['status' => $k]) }}">{{ $v }} @if (! empty($jumlah[$k]))<span class="badge {{ $status === $k ? 'badge-white' : 'badge-primary' }}">{{ $jumlah[$k] }}</span>@endif</a></li>
                @endforeach
            </ul>
            <div class="d-flex justify-content-between align-items-center flex-wrap">
                <form class="form-inline mb-2" method="GET">
                    <input type="hidden" name="status" value="{{ $status }}">
                    <select name="user_id" class="form-control mr-2"><option value="">Semua karyawan</option>@foreach ($karyawan as $k)<option value="{{ $k->id }}" @selected((int) request('user_id') === (int) $k->id)>{{ $k->name }}</option>@endforeach</select>
                    <button class="btn btn-primary">Filter</button>
                </form>
                <div class="mb-2 font-weight-bold">Sisa pinjaman berjalan: {{ $rp($sisa) }}</div>
            </div>
        </div>
    </div>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-striped mb-0 tw-table">
                    <thead><tr><th>Karyawan</th><th class="text-right">Pinjaman</th><th class="text-right">Sisa</th><th>Cicilan</th><th>Keperluan</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($rows as $l)
                        <tr>
                            <td class="font-weight-bold">{{ $l->user?->name }}<div class="small text-muted font-weight-normal">{{ optional($l->created_at)->format('d/m/Y') }}</div></td>
                            <td class="text-right">{{ $rp($l->amount) }}</td>
                            <td class="text-right">{{ $rp($l->balance) }}</td>
                            <td class="small">{{ $rp($l->monthly_installment) }} × {{ (int) $l->installments }}<div class="text-muted">{{ $C::CARA[$l->payment_type] ?? $l->payment_type }}</div></td>
                            <td class="small">{{ $C::KEPERLUAN[$l->purpose_category] ?? $l->purpose_category }}</td>
                            <td><span class="badge {{ $warna[$l->status] ?? 'badge-light' }}">{{ $C::STATUS[$l->status] ?? $l->status }}</span></td>
                            <td class="text-right"><a href="{{ route('hr.loans.show', $l->id) }}" class="btn btn-sm {{ $l->status === 'pending' ? 'btn-primary' : 'btn-outline-secondary' }}">{{ $l->status === 'pending' ? 'Periksa' : 'Detail' }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">Belum ada pinjaman.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @include('pages.hr._pager', ['hal' => ['sekarang' => $rows->currentPage(), 'akhir' => $rows->lastPage(), 'total' => $rows->total()]])
@endsection
