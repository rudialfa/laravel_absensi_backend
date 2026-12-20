@extends('layouts.tenant')
@section('title', 'Payroll ' . $awal->translatedFormat('F Y'))
@php $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.'); $warna = ['draft' => 'badge-light', 'approved' => 'badge-primary', 'paid' => 'badge-success']; @endphp
@section('header-action')
    <a href="{{ route('hr.payrolls.salaries') }}" class="btn btn-outline-primary"><i class="fas fa-wallet"></i> Gaji pokok</a>
    <a href="{{ route('hr.payrolls.export', ['bulan' => $bulan]) }}" class="btn btn-success"><i class="fas fa-file-excel"></i> Excel</a>
@endsection
@section('main')
    @if ($tanpaGaji)
        <div class="alert alert-warning">{{ $tanpaGaji }} karyawan aktif belum punya gaji pokok. <a href="{{ route('hr.payrolls.salaries') }}" class="alert-link">Isi gaji pokok</a> sebelum membuat payroll.</div>
    @endif
    <div class="row">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-body">
                    <form method="GET" class="form-inline mb-3">
                        <input type="month" name="bulan" class="form-control mr-2" value="{{ $bulan }}">
                        <select name="status" class="form-control mr-2"><option value="">Semua status</option>@foreach (\App\Http\Controllers\Web\Hr\HrPayrollController::STATUS as $k => $v)<option value="{{ $k }}" @selected($status === $k)>{{ $v }}</option>@endforeach</select>
                        <button class="btn btn-primary">Tampilkan</button>
                    </form>
                    <div>
                        <span class="badge badge-light">{{ $ringkas['jumlah'] }} payroll</span>
                        @foreach (\App\Http\Controllers\Web\Hr\HrPayrollController::STATUS as $k => $v)<span class="badge {{ $warna[$k] }}">{{ $v }} {{ $ringkas['per_status'][$k] }}</span> @endforeach
                        <span class="ml-2 font-weight-bold">Total gaji bersih: {{ $rp($ringkas['bersih']) }}</span>
                    </div>
                </div>
            </div>
            <div class="card">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-striped mb-0 tw-table">
                            <thead><tr><th>Nama</th><th class="text-right">Gaji pokok</th><th class="text-right">Lembur + bonus</th><th class="text-right">Tunjangan</th><th class="text-right">Potongan</th><th class="text-right">Bersih</th><th>Status</th></tr></thead>
                            <tbody>
                            @forelse ($rows as $p)
                                <tr>
                                    <td><a href="{{ route('hr.payrolls.show', $p->id) }}" class="font-weight-bold">{{ $p->user?->name }}</a><div class="small text-muted">{{ $p->user?->department }}</div></td>
                                    <td class="text-right">{{ $rp($p->base_salary) }}</td>
                                    <td class="text-right">{{ $rp((float) $p->overtime_pay + (float) $p->bonus) }}</td>
                                    <td class="text-right">{{ $rp($p->allowance) }}</td>
                                    <td class="text-right">{{ $rp($p->deductions) }}</td>
                                    <td class="text-right font-weight-bold">{{ $rp($p->net_pay) }}</td>
                                    <td><span class="badge {{ $warna[$p->status] ?? 'badge-light' }}">{{ \App\Http\Controllers\Web\Hr\HrPayrollController::STATUS[$p->status] ?? $p->status }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center text-muted py-4">Belum ada payroll bulan ini.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header"><h4>Buat payroll semua karyawan</h4></div>
                <form method="POST" action="{{ route('hr.payrolls.generate') }}">
                    @csrf
                    <input type="hidden" name="bulan" value="{{ $bulan }}">
                    <div class="card-body">
                        <p class="small text-muted">Untuk {{ $awal->translatedFormat('F Y') }} ({{ $awal->format('d/m') }}–{{ $akhir->format('d/m/Y') }}). Karyawan yang sudah punya payroll bulan ini dilewati.</p>
                        <div class="form-group"><label>Upah lembur per jam (Rp)</label><input type="number" name="upah_lembur_per_jam" class="form-control" min="0" step="100" value="{{ old('upah_lembur_per_jam', 0) }}">
                            <small class="text-muted">Dikalikan dengan lembur yang sudah disetujui di bulan ini.</small></div>
                        <p class="small text-muted mb-0">Cicilan pinjaman berjenis "potong gaji" ikut tampil sebagai potongan. Pembayarannya tetap dicatat di menu Pinjaman.</p>
                    </div>
                    <div class="card-footer"><button class="btn btn-primary btn-block" onclick="return confirm('Buat payroll {{ $awal->translatedFormat('F Y') }} untuk semua karyawan aktif?')"><i class="fas fa-cogs"></i> Buat payroll</button></div>
                </form>
            </div>
            @if ($belum->isNotEmpty())
                <div class="card">
                    <div class="card-header"><h4>Tambah satu karyawan</h4></div>
                    <form method="POST" action="{{ route('hr.payrolls.store') }}">
                        @csrf
                        <input type="hidden" name="bulan" value="{{ $bulan }}">
                        <div class="card-body">
                            <div class="form-group"><select name="user_id" class="form-control" required><option value="">Pilih karyawan...</option>@foreach ($belum as $u)<option value="{{ $u->id }}">{{ $u->name }} — {{ $rp($u->salary) }}</option>@endforeach</select></div>
                            <div class="form-row">
                                <div class="col-6"><label class="small">Upah lembur</label><input type="number" name="overtime_pay" class="form-control" min="0" value="0"></div>
                                <div class="col-6"><label class="small">Bonus</label><input type="number" name="bonus" class="form-control" min="0" value="0"></div>
                            </div>
                        </div>
                        <div class="card-footer"><button class="btn btn-outline-primary btn-block">Buat</button></div>
                    </form>
                </div>
            @endif
        </div>
    </div>
@endsection
