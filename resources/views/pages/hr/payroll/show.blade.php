@extends('layouts.tenant')
@section('title', 'Payroll ' . $p->user?->name)
@php
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $draft = $p->status === 'draft';
    $bulan = \Illuminate\Support\Carbon::parse($p->period_start)->format('Y-m');
@endphp
@section('header-action')
    <a href="{{ route('hr.payrolls.index', ['bulan' => $bulan]) }}" class="btn btn-outline-secondary">&laquo; Daftar</a>
    <a href="{{ route('hr.payrolls.slip', $p->id) }}" target="_blank" class="btn btn-primary"><i class="fas fa-print"></i> Slip gaji</a>
@endsection
@section('main')
    <div class="row">
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header"><h4>{{ \Illuminate\Support\Carbon::parse($p->period_start)->format('d/m/Y') }} – {{ \Illuminate\Support\Carbon::parse($p->period_end)->format('d/m/Y') }}</h4>
                    <div class="card-header-action"><span class="badge badge-primary">{{ \App\Http\Controllers\Web\Hr\HrPayrollController::STATUS[$p->status] ?? $p->status }}</span></div></div>
                <div class="card-body">
                    <table class="table table-sm mb-0">
                        <tr><td>Gaji pokok</td><td class="text-right">{{ $rp($p->base_salary) }}</td></tr>
                        <tr><td>Upah lembur</td><td class="text-right">{{ $rp($p->overtime_pay) }}</td></tr>
                        <tr><td>Bonus</td><td class="text-right">{{ $rp($p->bonus) }}</td></tr>
                        <tr><td>Tunjangan</td><td class="text-right">{{ $rp($p->allowance) }}</td></tr>
                        <tr><td>Potongan</td><td class="text-right text-danger">– {{ $rp($p->deductions) }}</td></tr>
                        <tr class="font-weight-bold"><td>Gaji bersih</td><td class="text-right">{{ $rp($p->net_pay) }}</td></tr>
                    </table>
                </div>
                @if ($draft)
                    <div class="card-footer">
                        <form method="POST" action="{{ route('hr.payrolls.update', $p->id) }}" class="form-row align-items-end">
                            @csrf @method('PUT')
                            <div class="col-5"><label class="small mb-1">Upah lembur</label><input type="number" name="overtime_pay" class="form-control" min="0" step="any" value="{{ old('overtime_pay', (float) $p->overtime_pay) }}"></div>
                            <div class="col-4"><label class="small mb-1">Bonus</label><input type="number" name="bonus" class="form-control" min="0" step="any" value="{{ old('bonus', (float) $p->bonus) }}"></div>
                            <div class="col-3"><button class="btn btn-primary btn-block">Simpan</button></div>
                        </form>
                    </div>
                @endif
            </div>
            <div class="card">
                <div class="card-body d-flex flex-wrap" style="gap:.5rem">
                    @if ($draft)
                        <form method="POST" action="{{ route('hr.payrolls.approve', $p->id) }}">@csrf<button class="btn btn-primary" onclick="return confirm('Setujui payroll ini? Setelah disetujui, angka tidak bisa diubah lagi.')"><i class="fas fa-check"></i> Setujui</button></form>
                        <form method="POST" action="{{ route('hr.payrolls.destroy', $p->id) }}" class="ml-auto">@csrf @method('DELETE')<button class="btn btn-outline-danger" onclick="return confirm('Hapus payroll draft ini?')"><i class="fas fa-trash"></i> Hapus</button></form>
                    @elseif ($p->status === 'approved')
                        <form method="POST" action="{{ route('hr.payrolls.paid', $p->id) }}">@csrf<button class="btn btn-success" onclick="return confirm('Tandai gaji ini sudah dibayar?')"><i class="fas fa-money-bill-wave"></i> Tandai dibayar</button></form>
                    @else
                        <span class="text-success"><i class="fas fa-check-circle"></i> Sudah dibayar.</span>
                    @endif
                </div>
            </div>
            @if ($pinjamanAktif->isNotEmpty())
                <div class="alert alert-light small">
                    Pinjaman berjalan:
                    @foreach ($pinjamanAktif as $l)<a href="{{ route('hr.loans.show', $l->id) }}">#{{ $l->id }} sisa {{ $rp($l->balance) }}</a>@if (! $loop->last), @endif @endforeach.
                    Potongan cicilan di payroll tidak mengurangi saldo pinjaman; catat pembayarannya di menu Pinjaman.
                </div>
            @endif
        </div>
        <div class="col-lg-6">
            @foreach (['tambahan' => ['Tunjangan / tambahan', $tambahan, 'addition'], 'potongan' => ['Potongan', $potongan, 'deduction']] as $kunci => [$judul, $daftar, $jenis])
                <div class="card">
                    <div class="card-header"><h4>{{ $judul }}</h4></div>
                    <div class="card-body p-0">
                        <table class="table table-sm mb-0 tw-table"><tbody>
                        @forelse ($daftar as $c)
                            <tr>
                                <td>{{ $c->name }}@if ($c->note)<div class="small text-muted">{{ $c->note }}</div>@endif</td>
                                <td class="text-right">{{ $rp($c->amount) }}</td>
                                <td class="text-right">@if ($draft)<form method="POST" action="{{ route('hr.payrolls.components.destroy', [$p->id, $c->id]) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" title="Hapus"><i class="fas fa-times"></i></button></form>@endif</td>
                            </tr>
                        @empty
                            <tr><td class="text-muted text-center py-3">Belum ada.</td></tr>
                        @endforelse
                        </tbody></table>
                    </div>
                    @if ($draft)
                        <div class="card-footer">
                            <form method="POST" action="{{ route('hr.payrolls.components.store', $p->id) }}" class="form-row">
                                @csrf
                                <input type="hidden" name="type" value="{{ $jenis }}">
                                <div class="col-md-5 mb-2"><input type="text" name="name" class="form-control" placeholder="{{ $jenis === 'addition' ? 'mis. Tunjangan makan' : 'mis. BPJS' }}" required maxlength="100"></div>
                                <div class="col-md-4 mb-2"><input type="number" name="amount" class="form-control" placeholder="Jumlah" min="0" step="any" required></div>
                                <div class="col-md-3 mb-2"><button class="btn btn-outline-primary btn-block">Tambah</button></div>
                                <div class="col-12"><input type="text" name="note" class="form-control form-control-sm" placeholder="Catatan (opsional)" maxlength="255"></div>
                            </form>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
@endsection
