@extends('layouts.tenant')
@section('title', 'Ubah Hari Libur')
@section('header-action')<a href="{{ route('hr.holidays.index', ['tahun' => substr($h['start_date'], 0, 4)]) }}" class="btn btn-outline-secondary">&laquo; Kembali</a>@endsection
@section('main')
    <div class="card" style="max-width:640px">
        <form method="POST" action="{{ route('hr.holidays.update', $h['id']) }}">
            @csrf @method('PUT')
            <div class="card-body">
                <div class="form-group"><label>Nama</label><input type="text" name="name" class="form-control" value="{{ old('name', $h['name']) }}" required maxlength="255"></div>
                <div class="form-row">
                    <div class="form-group col-6"><label>Mulai</label><input type="date" name="start_date" class="form-control" value="{{ old('start_date', $h['start_date']) }}" required></div>
                    <div class="form-group col-6"><label>Sampai</label><input type="date" name="end_date" class="form-control @error('end_date') is-invalid @enderror" value="{{ old('end_date', $h['end_date']) }}" required>@error('end_date')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                </div>
                <div class="form-group"><label>Jenis</label><select name="type" class="form-control">@foreach ($jenis as $k => $v)<option value="{{ $k }}" @selected(old('type', $h['type']) === $k)>{{ $v }}</option>@endforeach</select></div>
                <div class="form-group"><label>Catatan</label><input type="text" name="note" class="form-control" value="{{ old('note', $h['note']) }}" maxlength="1000"></div>
                <div class="custom-control custom-checkbox"><input type="checkbox" class="custom-control-input" id="he-notify" name="notify" value="1" checked><label class="custom-control-label" for="he-notify">Kabari karyawan bila tanggal / nama berubah</label></div>
            </div>
            <div class="card-footer text-right"><button class="btn btn-primary"><i class="fas fa-save"></i> Simpan</button></div>
        </form>
    </div>
    <div class="card" style="max-width:640px">
        <form method="POST" action="{{ route('hr.holidays.destroy', $h['id']) }}" class="card-body d-flex justify-content-between align-items-center">
            @csrf @method('DELETE')
            <div class="custom-control custom-checkbox"><input type="checkbox" class="custom-control-input" id="hd-notify" name="notify" value="1" @checked($h['time_status'] !== 'past')><label class="custom-control-label" for="hd-notify">Kabari karyawan bahwa libur dibatalkan</label></div>
            <button class="btn btn-outline-danger btn-sm" onclick="return confirm('Hapus hari libur ini?')"><i class="fas fa-trash"></i> Hapus</button>
        </form>
    </div>
@endsection
