@extends('layouts.app')

@section('title', 'Alat Harus Ditarik')

@section('main')
    @php $alasan = \App\Models\Hardware\Assignment::REASONS; @endphp
    <div class="main-content">
        <section class="section">
            <div class="section-header">
                <h1>Hardware</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('superadmin.dashboard') }}">Dashboard</a></div>
                    <div class="breadcrumb-item"><a href="{{ route('superadmin.hardware.index') }}">Hardware</a></div>
                    <div class="breadcrumb-item">Harus Ditarik</div>
                </div>
            </div>
            <div class="section-body">
                @include('layouts.alert')
                @include('pages.superadmin.hardware._nav')
                <h2 class="section-title">Alat yang harus ditarik ({{ $items->count() }})</h2>
                <p class="section-lead">Alat milik penyedia di pelanggan yang langganannya berakhir atau diminta kembali. Data pelanggan & riwayat absensi tetap tersimpan. Bila pelanggan membayar lagi sebelum alat diambil, tanda "langganan berakhir" dibatalkan otomatis.</p>
                <div class="card">
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-striped mb-0">
                                <thead><tr><th>Alat</th><th>Pelanggan</th><th>Alamat</th><th>Sejak</th><th>Alasan</th><th class="text-center">Aksi</th></tr></thead>
                                <tbody>
                                    @forelse ($items as $a)
                                        <tr>
                                            <td><a href="{{ route('superadmin.hardware.show', $a->hardware_device_id) }}" class="font-weight-bold">{{ $a->device->code ?? '-' }}</a>
                                                <div class="text-small text-muted">{{ $a->device->type->name ?? '' }}{{ $a->device?->serial_number ? ' · SN ' . $a->device->serial_number : '' }}</div></td>
                                            <td>{{ $a->company->name ?? '-' }}<div class="text-small text-muted">{{ $a->company->email ?? '' }}</div></td>
                                            <td class="text-small">{{ trim(($a->company->address ?? '') . ' ' . ($a->company->city ?? '')) ?: '-' }}</td>
                                            <td>{{ optional($a->return_requested_at)->format('d M Y') }}
                                                <div class="text-small text-muted">{{ optional($a->return_requested_at)->diffForHumans() }}</div></td>
                                            <td>{{ $alasan[$a->return_reason] ?? $a->return_reason }}</td>
                                            <td class="text-center"><a href="{{ route('superadmin.hardware.show', $a->hardware_device_id) }}" class="btn btn-sm btn-info"><i class="fas fa-box"></i> Proses</a></td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="6" class="text-center text-muted py-4">Tidak ada alat yang harus ditarik.</td></tr>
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
