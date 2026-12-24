{{-- C9: daftar slip gaji karyawan --}}
@extends('layouts.tenant')
@section('title', 'Slip Gaji')
@php
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $warna = ['draft' => 'light', 'approved' => 'info', 'paid' => 'success'];
@endphp
@section('main')
    <div class="card"><div class="card-body p-0"><div class="table-responsive">
        <table class="table table-sm table-striped mb-0 tw-table">
            <thead><tr><th>Periode</th><th class="text-right">Gaji bersih</th><th>Status</th><th></th></tr></thead>
            @forelse ($isi as $p)
                <tr>
                    <td>{{ \Illuminate\Support\Carbon::parse($p['period_start'])->translatedFormat('F Y') }}<div class="small text-muted">{{ \Illuminate\Support\Carbon::parse($p['period_start'])->format('d/m/Y') }} – {{ \Illuminate\Support\Carbon::parse($p['period_end'])->format('d/m/Y') }}</div></td>
                    <td class="text-right">{{ $rp($p['net_pay'] ?? 0) }}</td>
                    <td><span class="badge badge-{{ $warna[$p['status'] ?? ''] ?? 'light' }}">{{ \App\Http\Controllers\Web\Karyawan\KaryawanGajiController::STATUS_GAJI[$p['status'] ?? ''] ?? ($p['status'] ?? '') }}</span></td>
                    <td><a href="{{ route('karyawan.slip.show', $p['id']) }}" target="_blank" class="btn btn-sm btn-light"><i class="fas fa-print"></i> Slip</a></td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-center text-muted py-5">Belum ada slip gaji.</td></tr>
            @endforelse
        </table>
    </div></div></div>
    @include('pages.hr._pager', ['hal' => $hal])
    <p class="small text-muted">Slip berstatus Draft masih bisa diubah HR. Angka final setelah Disetujui / Dibayar.</p>
@endsection
