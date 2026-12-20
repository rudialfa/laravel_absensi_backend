@extends('layouts.app')

@section('title', 'Inventaris Hardware')

@section('main')
    @php
        $rupiah = fn($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
        $label = \App\Models\Hardware\Device::STATUS_LABEL;
        $badge = \App\Models\Hardware\Device::STATUS_BADGE;
    @endphp

    <div class="main-content">
        <section class="section">
            <div class="section-header">
                <h1>Hardware</h1>
                <div class="section-header-button">
                    <a href="{{ route('superadmin.hardware.create') }}" class="btn btn-primary"><i class="fas fa-plus"></i> Tambah Alat</a>
                </div>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('superadmin.dashboard') }}">Dashboard</a></div>
                    <div class="breadcrumb-item">Hardware</div>
                </div>
            </div>

            <div class="section-body">
                @include('layouts.alert')
                @include('pages.superadmin.hardware._nav')

                <div class="row">
                    <div class="col-lg-3 col-md-6">
                        <div class="card card-statistic-1">
                            <div class="card-icon bg-primary"><i class="fas fa-microchip"></i></div>
                            <div class="card-wrap"><div class="card-header"><h4>Total alat</h4></div><div class="card-body">{{ $ringkasan['total'] }}</div></div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6">
                        <div class="card card-statistic-1">
                            <div class="card-icon bg-info"><i class="fas fa-building"></i></div>
                            <div class="card-wrap"><div class="card-header"><h4>Di pelanggan</h4></div><div class="card-body">{{ $ringkasan['at_customers'] }} <small class="text-muted">/ {{ $ringkasan['customers'] }} pelanggan</small></div></div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6">
                        <div class="card card-statistic-1">
                            <div class="card-icon bg-warning"><i class="fas fa-truck-loading"></i></div>
                            <div class="card-wrap"><div class="card-header"><h4>Harus ditarik</h4></div><div class="card-body"><a href="{{ route('superadmin.hardware.withdrawals') }}">{{ $ringkasan['to_withdraw'] }}</a></div></div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6">
                        <div class="card card-statistic-1">
                            <div class="card-icon bg-success"><i class="fas fa-coins"></i></div>
                            <div class="card-wrap"><div class="card-header"><h4>Nilai aset</h4></div><div class="card-body" style="font-size:16px">{{ $rupiah($ringkasan['asset_value']) }}</div></div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-body pb-0">
                        <div class="mb-3">
                            @foreach ($ringkasan['per_status'] as $s => $n)
                                <a href="{{ route('superadmin.hardware.index', ['status' => $s]) }}" class="badge badge-{{ $badge[$s] ?? 'light' }} mr-1 mb-1">{{ $label[$s] ?? $s }}: {{ $n }}</a>
                            @endforeach
                        </div>
                        <form method="GET" action="{{ route('superadmin.hardware.index') }}">
                            <div class="form-row">
                                <div class="col-md-3 mb-3"><input type="text" name="q" value="{{ request('q') }}" class="form-control" placeholder="Kode, seri, merek, model"></div>
                                <div class="col-md-2 mb-3">
                                    <select name="status" class="form-control">
                                        <option value="">Semua status</option>
                                        @foreach ($label as $s => $l)
                                            <option value="{{ $s }}" @selected(request('status') === $s)>{{ $l }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-2 mb-3">
                                    <select name="type" class="form-control">
                                        <option value="">Semua jenis</option>
                                        @foreach ($types as $t)
                                            <option value="{{ $t->id }}" @selected((string) request('type') === (string) $t->id)>{{ $t->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <select name="company_id" class="form-control">
                                        <option value="">Semua pelanggan</option>
                                        @foreach ($companies as $c)
                                            <option value="{{ $c->id }}" @selected((string) request('company_id') === (string) $c->id)>{{ $c->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-1 mb-3"><button class="btn btn-primary btn-block" title="Cari"><i class="fas fa-search"></i></button></div>
                            </div>
                        </form>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-striped mb-0">
                                <thead>
                                    <tr>
                                        <th>Kode</th>
                                        <th>Jenis</th>
                                        <th>Merek / Model</th>
                                        <th>Status</th>
                                        <th>Kondisi</th>
                                        <th>Pelanggan</th>
                                        <th>Diserahkan</th>
                                        <th class="text-right">Harga modal</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($devices as $d)
                                        <tr>
                                            <td><a href="{{ route('superadmin.hardware.show', $d->id) }}" class="font-weight-bold">{{ $d->code }}</a>
                                                @if ($d->serial_number)<div class="text-small text-muted">SN {{ $d->serial_number }}</div>@endif
                                            </td>
                                            <td>{{ $d->type->name ?? '-' }}</td>
                                            <td>{{ trim(($d->brand ?? '') . ' ' . ($d->model ?? '')) ?: '-' }}</td>
                                            <td><span class="badge badge-{{ $badge[$d->status] ?? 'light' }}">{{ $label[$d->status] ?? $d->status }}</span></td>
                                            <td>{{ ucfirst($d->condition) }}</td>
                                            <td>{{ $d->company->name ?? '-' }}</td>
                                            <td>{{ optional($d->currentAssignment?->assigned_at)->format('d M Y') ?? '-' }}</td>
                                            <td class="text-right">{{ $rupiah($d->purchase_cost) }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="8" class="text-center text-muted py-4">Belum ada alat. Klik "Tambah Alat" untuk mencatat alat pertama.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                    @if ($devices->hasPages())
                        <div class="card-footer text-right">{{ $devices->links() }}</div>
                    @endif
                </div>
            </div>
        </section>
    </div>
@endsection
