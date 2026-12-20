@extends('layouts.tenant')
@section('title', 'Buat Pinjaman')
@php $C = \App\Http\Controllers\Web\Hr\HrLoanController::class; @endphp
@section('header-action')<a href="{{ route('hr.loans.index') }}" class="btn btn-outline-secondary">&laquo; Kembali</a>@endsection
@section('main')
    <div class="card" style="max-width:760px">
        <form method="POST" action="{{ route('hr.loans.store') }}">
            @csrf
            <div class="card-body">
                <p class="small text-muted">Pinjaman yang dibuat HR langsung berstatus <b>Berjalan</b>. Satu karyawan hanya boleh punya satu pinjaman yang belum lunas.</p>
                <div class="form-group"><label>Karyawan <span class="text-danger">*</span></label>
                    <select name="user_id" class="form-control @error('user_id') is-invalid @enderror" required><option value="">Pilih...</option>@foreach ($karyawan as $k)<option value="{{ $k->id }}" @selected((int) old('user_id') === (int) $k->id)>{{ $k->name }}{{ $k->department ? ' — ' . $k->department : '' }}</option>@endforeach</select>
                    @error('user_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="form-row">
                    <div class="form-group col-md-6"><label>Jumlah pinjaman (Rp) <span class="text-danger">*</span></label><input type="number" name="amount" class="form-control" min="10000" step="1000" value="{{ old('amount') }}" required></div>
                    <div class="form-group col-md-6"><label>Keperluan <span class="text-danger">*</span></label><select name="purpose_category" class="form-control" required>@foreach ($C::KEPERLUAN as $k => $v)<option value="{{ $k }}" @selected(old('purpose_category') === $k)>{{ $v }}</option>@endforeach</select></div>
                </div>
                <div class="form-group"><label>Keterangan keperluan</label><input type="text" name="purpose_note" class="form-control" maxlength="500" value="{{ old('purpose_note') }}"></div>
                <div class="form-row">
                    <div class="form-group col-md-4"><label>Cara bayar <span class="text-danger">*</span></label><select name="payment_type" class="form-control" required>@foreach ($C::CARA as $k => $v)<option value="{{ $k }}" @selected(old('payment_type', 'salary_deduction') === $k)>{{ $v }}</option>@endforeach</select></div>
                    <div class="form-group col-md-4"><label>Tenor (bulan)</label><input type="number" name="installments" class="form-control" min="1" max="60" value="{{ old('installments', 10) }}"><small class="text-muted">Diabaikan bila "Sekali lunas".</small></div>
                    <div class="form-group col-md-4"><label>Tanggal bayar tiap bulan</label><input type="number" name="payment_date_of_month" class="form-control" min="1" max="28" value="{{ old('payment_date_of_month') }}"><small class="text-muted">Wajib untuk "Bayar tiap tanggal".</small></div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-6"><label>Cicilan per bulan (Rp)</label><input type="number" name="monthly_installment" class="form-control" min="1000" value="{{ old('monthly_installment') }}"><small class="text-muted">Kosongkan = jumlah ÷ tenor.</small></div>
                    <div class="form-group col-md-6"><label>Catatan HR</label><input type="text" name="approval_note" class="form-control" maxlength="500" value="{{ old('approval_note') }}"></div>
                </div>
            </div>
            <div class="card-footer text-right"><button class="btn btn-primary"><i class="fas fa-save"></i> Simpan</button></div>
        </form>
    </div>
@endsection
