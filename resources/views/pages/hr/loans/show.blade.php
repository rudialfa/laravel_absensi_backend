@extends('layouts.tenant')
@section('title', 'Pinjaman ' . $l->user?->name)
@php $C = \App\Http\Controllers\Web\Hr\HrLoanController::class; $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.'); @endphp
@section('header-action')<a href="{{ route('hr.loans.index') }}" class="btn btn-outline-secondary">&laquo; Daftar</a>@endsection
@section('main')
    <div class="row">
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header"><h4>{{ $C::KEPERLUAN[$l->purpose_category] ?? $l->purpose_category }}</h4><div class="card-header-action"><span class="badge badge-primary">{{ $C::STATUS[$l->status] ?? $l->status }}</span></div></div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-5">Karyawan</dt><dd class="col-7">{{ $l->user?->name }}<div class="small text-muted">{{ $l->user?->position }}</div></dd>
                        <dt class="col-5">Jumlah</dt><dd class="col-7">{{ $rp($l->amount) }}</dd>
                        <dt class="col-5">Sisa</dt><dd class="col-7 font-weight-bold">{{ $rp($l->balance) }}</dd>
                        <dt class="col-5">Cicilan</dt><dd class="col-7">{{ $rp($l->monthly_installment) }} × {{ (int) $l->installments }} bulan</dd>
                        <dt class="col-5">Cara bayar</dt><dd class="col-7">{{ $C::CARA[$l->payment_type] ?? $l->payment_type }}@if ($l->payment_date_of_month) (tgl {{ $l->payment_date_of_month }})@endif</dd>
                        <dt class="col-5">Keterangan</dt><dd class="col-7">{{ $l->purpose_note ?: '–' }}</dd>
                        <dt class="col-5">Diputuskan</dt><dd class="col-7">{{ $l->approvedBy?->name ?? '–' }}@if ($l->approved_at) · {{ \Illuminate\Support\Carbon::parse($l->approved_at)->format('d/m/Y H:i') }}@endif</dd>
                        @if ($l->approval_note)<dt class="col-5">Catatan</dt><dd class="col-7">{{ $l->approval_note }}</dd>@endif
                    </dl>
                    <div class="progress mt-3" style="height:8px"><div class="progress-bar bg-success" style="width: {{ $progres }}%"></div></div>
                    <div class="small text-muted mt-1">{{ $progres }}% terbayar</div>
                </div>
            </div>
            @if ($l->status === 'pending')
                <div class="card">
                    <div class="card-header"><h4>Keputusan</h4></div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('hr.loans.approve', $l->id) }}" class="mb-3">@csrf
                            <div class="form-row">
                                <div class="col-md-5 mb-2"><input type="number" name="monthly_installment" class="form-control" min="1000" placeholder="Cicilan/bulan (opsional)"></div>
                                <div class="col-md-7 mb-2"><input type="text" name="approval_note" class="form-control" placeholder="Catatan (opsional)" maxlength="500"></div>
                            </div>
                            <button class="btn btn-success btn-block" onclick="return confirm('Setujui pinjaman ini?')"><i class="fas fa-check"></i> Setujui</button>
                        </form>
                        <form method="POST" action="{{ route('hr.loans.reject', $l->id) }}">@csrf
                            <input type="text" name="approval_note" class="form-control mb-2" placeholder="Alasan penolakan (wajib)" required maxlength="500">
                            <button class="btn btn-danger btn-block" onclick="return confirm('Tolak pinjaman ini?')"><i class="fas fa-times"></i> Tolak</button>
                        </form>
                    </div>
                </div>
            @endif
            @if (in_array($l->status, ['pending', 'active'], true))
                <div class="card">
                    <form method="POST" action="{{ route('hr.loans.cancel', $l->id) }}" class="card-body">@csrf
                        <label class="small">Batalkan pinjaman (mis. salah input / karyawan berhenti)</label>
                        <div class="input-group"><input type="text" name="approval_note" class="form-control" placeholder="Alasan (wajib)" required maxlength="500">
                            <div class="input-group-append"><button class="btn btn-outline-danger" onclick="return confirm('Batalkan pinjaman ini?')">Batalkan</button></div></div>
                    </form>
                </div>
            @endif
        </div>
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header"><h4>Pembayaran</h4></div>
                @if ($l->status === 'active')
                    <div class="card-body">
                        <form method="POST" action="{{ route('hr.loans.pay', $l->id) }}" class="form-row align-items-end">@csrf
                            <div class="col-md-4 mb-2"><label class="small mb-1">Jumlah</label><input type="number" name="amount_paid" class="form-control" min="1000" step="any" value="{{ old('amount_paid', min((float) $l->monthly_installment, (float) $l->balance)) }}" required></div>
                            <div class="col-md-4 mb-2"><label class="small mb-1">Tanggal</label><input type="date" name="payment_date" class="form-control" value="{{ old('payment_date', today()->toDateString()) }}" required></div>
                            <div class="col-md-4 mb-2"><label class="small mb-1">Cara</label><select name="method" class="form-control"><option value="manual">Cicilan</option><option value="lump_sum">Pelunasan</option></select></div>
                            <div class="col-md-8 mb-2"><input type="text" name="note" class="form-control" placeholder="Catatan, mis. potong gaji Des" maxlength="500"></div>
                            <div class="col-md-4 mb-2"><button class="btn btn-primary btn-block">Catat</button></div>
                        </form>
                        <small class="text-muted">Jumlah melebihi sisa otomatis disesuaikan. Sisa 0 = lunas.</small>
                    </div>
                @endif
                <div class="card-body p-0">
                    <table class="table table-sm mb-0 tw-table">
                        <thead><tr><th>Tanggal</th><th class="text-right">Dibayar</th><th class="text-right">Sisa</th><th>Oleh</th><th></th></tr></thead>
                        <tbody>
                        @forelse ($bayar as $b)
                            <tr>
                                <td class="small">{{ optional($b->payment_date)->format('d/m/Y') }}@if ($b->note)<div class="text-muted">{{ $b->note }}</div>@endif</td>
                                <td class="text-right">{{ $rp($b->amount_paid) }}</td>
                                <td class="text-right">{{ $rp($b->balance_after) }}</td>
                                <td class="small">{{ $b->recordedBy?->name }}</td>
                                <td class="text-right"><form method="POST" action="{{ route('hr.loans.payments.destroy', [$l->id, $b->id]) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" title="Hapus (salah input)" onclick="return confirm('Hapus catatan pembayaran ini? Sisa pinjaman dikembalikan.')"><i class="fas fa-times"></i></button></form></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-3">Belum ada pembayaran.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
