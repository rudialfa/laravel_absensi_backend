{{-- C9: detail pinjaman + riwayat bayar --}}
@extends('layouts.tenant')
@section('title', 'Detail Pinjaman')
@php
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $l = (array) ($d['loan'] ?? []);
    $r = (array) ($d['summary'] ?? []);
    $tgl = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->timezone(config('app.timezone'))->format('d/m/Y') : '';
@endphp
@section('header-action')
    <a href="{{ route('karyawan.pinjaman') }}" class="btn btn-sm btn-light"><i class="fas fa-arrow-left"></i> Kembali</a>
@endsection
@section('main')
    <div class="row">
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h4>{{ $rp($l['amount'] ?? 0) }}</h4><div class="card-header-action"><span class="badge badge-primary">{{ $status[$l['status'] ?? ''] ?? ($l['status'] ?? '') }}</span></div></div>
                <div class="card-body">
                    <table class="table table-sm mb-3">
                        <tr><td>Keperluan</td><td>{{ $keperluan[$l['purpose_category'] ?? ''] ?? '' }}{{ ! empty($l['purpose_note']) ? ' — ' . $l['purpose_note'] : '' }}</td></tr>
                        <tr><td>Cara bayar</td><td>{{ $cara[$l['payment_type'] ?? ''] ?? '' }}{{ ! empty($l['payment_date_of_month']) ? ' (tgl ' . $l['payment_date_of_month'] . ')' : '' }}</td></tr>
                        <tr><td>Cicilan</td><td>{{ $rp($l['monthly_installment'] ?? 0) }} × {{ $l['installments'] ?? 0 }} bulan</td></tr>
                        <tr><td>Sudah dibayar</td><td>{{ $rp($r['total_paid'] ?? 0) }} ({{ $r['progress_percent'] ?? 0 }}%)</td></tr>
                        <tr class="font-weight-bold"><td>Sisa</td><td>{{ $rp($r['remaining'] ?? $l['balance'] ?? 0) }}</td></tr>
                    </table>
                    <div class="progress mb-3" style="height:8px"><div class="progress-bar" style="width:{{ (float) ($r['progress_percent'] ?? 0) }}%"></div></div>
                    @if (! empty($l['approval_note']))<p class="small">Catatan HR{{ ! empty($l['approved_by']['name']) ? ' (' . $l['approved_by']['name'] . ')' : '' }}: {{ $l['approval_note'] }}</p>@endif
                    @if (($l['status'] ?? '') === 'pending')
                        <form method="POST" action="{{ route('karyawan.pinjaman.cancel', $l['id']) }}" onsubmit="return confirm('Batalkan pengajuan pinjaman ini?')">
                            @csrf
                            <input name="reason" class="form-control form-control-sm mb-2" maxlength="500" placeholder="Alasan batal (opsional)">
                            <button class="btn btn-sm btn-outline-danger"><i class="fas fa-times"></i> Batalkan pengajuan</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header"><h4>Riwayat pembayaran ({{ $r['total_payments'] ?? 0 }})</h4></div>
                <div class="card-body p-0"><table class="table table-sm table-striped mb-0">
                    <thead><tr><th>Tanggal</th><th class="text-right">Dibayar</th><th class="text-right">Sisa sesudahnya</th><th>Cara</th></tr></thead>
                    @forelse ($d['payments'] ?? [] as $p)
                        <tr><td>{{ $tgl($p['payment_date'] ?? null) }}</td><td class="text-right">{{ $rp($p['amount_paid'] ?? 0) }}</td><td class="text-right">{{ $rp($p['balance_after'] ?? 0) }}</td><td class="small">{{ $p['method'] ?? '' }}{{ ! empty($p['note']) ? ' · ' . $p['note'] : '' }}</td></tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-4">Belum ada pembayaran.</td></tr>
                    @endforelse
                </table></div>
            </div>
        </div>
    </div>
@endsection
