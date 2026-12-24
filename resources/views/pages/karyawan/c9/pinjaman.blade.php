{{-- C9: pinjaman karyawan --}}
@extends('layouts.tenant')
@section('title', 'Pinjaman')
@php
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $warna = ['pending' => 'warning', 'active' => 'info', 'paid' => 'success', 'rejected' => 'danger', 'canceled' => 'secondary'];
@endphp
@section('main')
    <div class="row">
        <div class="col-lg-4">
            @if ($aktif)
                <div class="card">
                    <div class="card-header"><h4>Pinjaman {{ ($aktif['status'] ?? '') === 'pending' ? 'menunggu HR' : 'berjalan' }}</h4></div>
                    <div class="card-body">
                        <div class="h4">{{ $rp($aktif['amount'] ?? 0) }}</div>
                        <div class="small text-muted mb-2">Sisa {{ $rp($aktif['summary']['remaining'] ?? $aktif['balance'] ?? 0) }} · cicilan {{ $rp($aktif['monthly_installment'] ?? 0) }} × {{ $aktif['installments'] ?? 0 }}</div>
                        <div class="progress mb-3" style="height:8px"><div class="progress-bar" style="width:{{ (float) ($aktif['summary']['progress_percent'] ?? 0) }}%"></div></div>
                        <a href="{{ route('karyawan.pinjaman.show', $aktif['id']) }}" class="btn btn-light btn-block">Lihat detail</a>
                    </div>
                </div>
            @else
                <div class="card">
                    <div class="card-header"><h4>Ajukan pinjaman</h4></div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('karyawan.pinjaman.store') }}">
                            @csrf
                            <div class="form-group"><label>Jumlah (Rp)</label><input type="number" name="amount" class="form-control" min="10000" step="1000" value="{{ old('amount') }}" required></div>
                            <div class="form-group"><label>Lama cicilan (bulan)</label><input type="number" name="installments" class="form-control" min="1" max="60" value="{{ old('installments', 6) }}" required></div>
                            <div class="form-group"><label>Keperluan</label><select name="purpose_category" class="form-control">@foreach ($keperluan as $k => $v)<option value="{{ $k }}" @selected(old('purpose_category') === $k)>{{ $v }}</option>@endforeach</select></div>
                            <div class="form-group"><label>Keterangan <small class="text-muted">(opsional)</small></label><input name="purpose_note" class="form-control" maxlength="500" value="{{ old('purpose_note') }}"></div>
                            <div class="form-group"><label>Cara bayar</label><select name="payment_type" class="form-control" id="caraBayar">@foreach ($cara as $k => $v)<option value="{{ $k }}" @selected(old('payment_type', 'salary_deduction') === $k)>{{ $v }}</option>@endforeach</select></div>
                            <div class="form-group" id="tglBayar"><label>Tanggal bayar tiap bulan (1–28)</label><input type="number" name="payment_date_of_month" class="form-control" min="1" max="28" value="{{ old('payment_date_of_month') }}"></div>
                            <button class="btn btn-primary btn-block"><i class="fas fa-paper-plane"></i> Ajukan ke HR</button>
                        </form>
                        <p class="small text-muted mt-2 mb-0">Hanya satu pinjaman yang boleh berjalan / menunggu persetujuan.</p>
                    </div>
                </div>
            @endif
        </div>
        <div class="col-lg-8">
            <div class="card"><div class="card-body p-0"><div class="table-responsive">
                <table class="table table-sm table-striped mb-0 tw-table">
                    <thead><tr><th>Diajukan</th><th class="text-right">Jumlah</th><th class="text-right">Sisa</th><th>Keperluan</th><th>Status</th><th></th></tr></thead>
                    @forelse ($isi as $l)
                        <tr>
                            <td class="small">{{ ! empty($l['created_at']) ? \Illuminate\Support\Carbon::parse($l['created_at'])->timezone(config('app.timezone'))->format('d/m/Y') : '' }}</td>
                            <td class="text-right">{{ $rp($l['amount'] ?? 0) }}</td>
                            <td class="text-right">{{ $rp($l['balance'] ?? 0) }}</td>
                            <td class="small">{{ $keperluan[$l['purpose_category'] ?? ''] ?? ($l['purpose_category'] ?? '') }}</td>
                            <td><span class="badge badge-{{ $warna[$l['status'] ?? ''] ?? 'light' }}">{{ $status[$l['status'] ?? ''] ?? ($l['status'] ?? '') }}</span></td>
                            <td><a href="{{ route('karyawan.pinjaman.show', $l['id']) }}" class="btn btn-sm btn-light">Detail</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-5">Belum ada pinjaman.</td></tr>
                    @endforelse
                </table>
            </div></div></div>
        </div>
    </div>
@endsection
@push('scripts')
    <script>
        (function () {
            var c = document.getElementById('caraBayar'), t = document.getElementById('tglBayar');
            if (!c) { return; }
            var atur = function () { var on = c.value === 'scheduled_date'; t.style.display = on ? '' : 'none'; t.querySelector('input').required = on; };
            c.addEventListener('change', atur); atur();
        })();
    </script>
@endpush
