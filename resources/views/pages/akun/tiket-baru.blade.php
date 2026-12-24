{{-- C6: buat tiket bantuan --}}
@extends('layouts.tenant')
@section('title', 'Tiket Bantuan Baru')
@section('main')
    <div class="card" style="max-width:720px"><div class="card-body">
        <form method="POST" action="{{ route('akun.tickets.store') }}">
            @csrf
            <div class="form-group"><label>Judul</label><input name="subject" class="form-control" minlength="5" maxlength="150" required value="{{ old('subject') }}" placeholder="mis. Tidak bisa absen pulang"></div>
            <div class="form-row">
                <div class="form-group col-md-6"><label>Kategori</label><select name="category" class="form-control">@foreach ($kategori as $k => $l)<option value="{{ $k }}" @selected(old('category') === $k)>{{ $l }}</option>@endforeach</select></div>
                <div class="form-group col-md-6"><label>Prioritas</label><select name="priority" class="form-control">@foreach ($prioritas as $k => $l)<option value="{{ $k }}" @selected(old('priority', 'medium') === $k)>{{ $l }}</option>@endforeach</select></div>
            </div>
            <div class="form-group"><label>Ceritakan kendalanya</label><textarea name="message" class="form-control" rows="6" minlength="10" maxlength="5000" required>{{ old('message') }}</textarea></div>
            <button class="btn btn-primary"><i class="fas fa-paper-plane"></i> Kirim tiket</button>
            <a href="{{ route('akun.tickets') }}" class="btn btn-light">Batal</a>
        </form>
    </div></div>
@endsection
