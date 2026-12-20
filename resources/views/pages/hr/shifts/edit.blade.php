@extends('layouts.tenant')
@section('title', 'Ubah Shift')
@section('header-action')<a href="{{ route('hr.shifts.index') }}" class="btn btn-outline-secondary">&laquo; Kembali</a>@endsection
@section('main')
    <div class="card" style="max-width:640px">
        <form method="POST" action="{{ route('hr.shifts.update', $s->id) }}">
            @csrf @method('PUT')
            <div class="card-body">
                <div class="form-group"><label>Nama shift</label><input type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $s->name) }}" required maxlength="80">@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="form-row">
                    <div class="form-group col-4"><label>Jam masuk</label><input type="time" name="start_time" class="form-control @error('start_time') is-invalid @enderror" value="{{ old('start_time', substr((string) $s->start_time, 0, 5)) }}" required></div>
                    <div class="form-group col-4"><label>Jam pulang</label><input type="time" name="end_time" class="form-control @error('end_time') is-invalid @enderror" value="{{ old('end_time', substr((string) $s->end_time, 0, 5)) }}" required></div>
                    <div class="form-group col-4"><label>Toleransi telat (menit)</label><input type="number" name="grace_period_minutes" class="form-control" value="{{ old('grace_period_minutes', $s->grace_period_minutes) }}" min="0" max="180"></div>
                </div>
                <p class="small text-muted mb-0">Perubahan jam berlaku untuk absen berikutnya; absen yang sudah tercatat tidak dihitung ulang.</p>
            </div>
            <div class="card-footer d-flex justify-content-between">
                <span></span>
                <button class="btn btn-primary"><i class="fas fa-save"></i> Simpan</button>
            </div>
        </form>
    </div>
    <div class="card" style="max-width:640px">
        <div class="card-body d-flex justify-content-between align-items-center">
            <div class="small text-muted">Dipakai: {{ $pakai['grup'] }} jadwal grup · {{ $pakai['khusus'] }} shift khusus · {{ $pakai['absen'] }} catatan absen.
                @if ($s->is_default) Shift default tidak bisa dihapus. @elseif (array_sum($pakai)) Shift yang masih dipakai tidak bisa dihapus. @endif</div>
            @if (! $s->is_default && ! array_sum($pakai))
                <form method="POST" action="{{ route('hr.shifts.destroy', $s->id) }}">@csrf @method('DELETE')
                    <button class="btn btn-outline-danger btn-sm" onclick="return confirm('Hapus shift ini?')"><i class="fas fa-trash"></i> Hapus</button>
                </form>
            @endif
        </div>
    </div>
@endsection
