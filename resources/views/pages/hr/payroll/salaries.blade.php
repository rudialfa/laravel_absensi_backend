@extends('layouts.tenant')
@section('title', 'Gaji Pokok Karyawan')
@section('header-action')<a href="{{ route('hr.payrolls.index') }}" class="btn btn-outline-secondary">&laquo; Payroll</a>@endsection
@section('main')
    <div class="card" style="max-width:860px">
        <form method="POST" action="{{ route('hr.payrolls.salaries.update') }}">
            @csrf @method('PUT')
            <div class="card-body">
                <p class="small text-muted">Gaji pokok per bulan. Dipakai saat payroll dibuat; payroll yang sudah ada tidak berubah. Hanya terlihat oleh HR.</p>
            </div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0 tw-table">
                    <thead><tr><th>Nama</th><th>Jabatan / departemen</th><th style="width:220px">Gaji pokok (Rp)</th></tr></thead>
                    <tbody>
                    @forelse ($rows as $u)
                        <tr>
                            <td class="font-weight-bold">{{ $u->name }}</td>
                            <td class="small">{{ $u->position ?: '–' }}@if ($u->department) · {{ $u->department }}@endif</td>
                            <td><input type="number" name="gaji[{{ $u->id }}]" class="form-control form-control-sm @error('gaji.' . $u->id) is-invalid @enderror" min="0" step="any" value="{{ old('gaji.' . $u->id, (float) $u->salary) }}"></td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-center text-muted py-4">Belum ada karyawan aktif.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-footer text-right"><button class="btn btn-primary"><i class="fas fa-save"></i> Simpan semua</button></div>
        </form>
    </div>
@endsection
