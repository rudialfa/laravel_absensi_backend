@extends('layouts.app')

@section('title', 'Cara Absen Pelanggan')

@section('main')
    @php
        $solusi = \App\Services\Hardware\HardwareSolution::LABEL;
        $langganan = ['trial' => 'info', 'active' => 'success', 'grace' => 'warning', 'expired' => 'danger', 'cancelled' => 'secondary'];
    @endphp
    <div class="main-content">
        <section class="section">
            <div class="section-header">
                <h1>Hardware</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('superadmin.dashboard') }}">Dashboard</a></div>
                    <div class="breadcrumb-item"><a href="{{ route('superadmin.hardware.index') }}">Hardware</a></div>
                    <div class="breadcrumb-item">Cara Absen Pelanggan</div>
                </div>
            </div>
            <div class="section-body">
                @include('layouts.alert')
                @include('pages.superadmin.hardware._nav')
                <h2 class="section-title">Cara absen per pelanggan</h2>
                <p class="section-lead">Software = absen lewat aplikasi HP (semua pelanggan lama, tidak berubah). RFID untuk sekolah, Barcode / QR untuk company.
                    Pilihan ini menentukan paket langganan yang muncul untuk pelanggan dan harga hardware yang berlaku. Absen foto company tetap bisa dipakai.</p>
                <div class="card">
                    <div class="card-body pb-0">
                        <form method="GET" class="form-row">
                            <div class="col-md-4 mb-3"><input type="text" name="q" value="{{ request('q') }}" class="form-control" placeholder="Cari nama pelanggan"></div>
                            <div class="col-md-1 mb-3"><button class="btn btn-primary btn-block"><i class="fas fa-search"></i></button></div>
                        </form>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-striped mb-0">
                                <thead><tr><th>Pelanggan</th><th>Jenis</th><th>Langganan</th><th>Alat dipegang</th><th style="width:330px">Cara absen</th></tr></thead>
                                <tbody>
                                    @forelse ($customers as $c)
                                        <tr class="{{ $c['is_active'] ? '' : 'text-muted' }}">
                                            <td>{{ $c['name'] }} @if (!$c['is_active'])<span class="badge badge-secondary">nonaktif</span>@endif</td>
                                            <td>{{ $c['type'] }}</td>
                                            <td>
                                                @if ($c['subscription'])
                                                    <span class="badge badge-{{ $langganan[$c['subscription']->status] ?? 'light' }}">{{ $c['subscription']->status }}</span>
                                                    <div class="text-small text-muted">s/d {{ \Carbon\Carbon::parse($c['subscription']->expires_at)->format('d M Y') }}</div>
                                                @else
                                                    -
                                                @endif
                                            </td>
                                            <td><a href="{{ route('superadmin.hardware.index', ['company_id' => $c['id']]) }}">{{ $c['devices'] }}</a></td>
                                            <td>
                                                <form method="POST" action="{{ route('superadmin.hardware.customers.solution', $c['id']) }}" class="form-inline">
                                                    @csrf
                                                    @method('PUT')
                                                    <select name="attendance_solution" class="form-control form-control-sm mr-2">
                                                        @foreach ($solusi as $k => $l)
                                                            @if ($k === 'software' || ($k === 'rfid' && $c['type'] !== 'company') || ($k === 'barcode' && $c['type'] === 'company'))
                                                                <option value="{{ $k }}" @selected($c['attendance_solution'] === $k)>{{ $l }}</option>
                                                            @endif
                                                        @endforeach
                                                    </select>
                                                    <button class="btn btn-sm btn-primary">Simpan</button>
                                                </form>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="text-center text-muted py-4">Tidak ada pelanggan.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection
