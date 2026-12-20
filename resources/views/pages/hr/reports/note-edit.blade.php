@extends('layouts.tenant')
@section('title', 'Ubah Catatan')
@section('header-action')<a href="{{ route('hr.reports.notes.index') }}" class="btn btn-outline-secondary">&laquo; Kembali</a>@endsection
@section('main')
    @include('pages.hr.reports._tabs')
    <div class="card" style="max-width:720px">
        <form method="POST" action="{{ route('hr.reports.notes.update', $n['id']) }}" enctype="multipart/form-data">
            @csrf @method('PUT')
            <div class="card-body">
                <p class="small text-muted">Untuk <b>{{ $n['user']['name'] ?? '–' }}</b>. Bila judul / isi / jenis diubah, catatan ditandai belum dibaca lagi.</p>
                <div class="form-group"><label>Jenis</label><select name="type" class="form-control">@foreach ($jenis as $k => $v)<option value="{{ $k }}" @selected(old('type', $n['type']) === $k)>{{ $v }}</option>@endforeach</select></div>
                <div class="form-group"><label>Judul</label><input type="text" name="title" class="form-control" maxlength="255" value="{{ old('title', $n['title']) }}" required></div>
                <div class="form-group"><label>Isi catatan</label><textarea name="note" class="form-control" rows="5" style="height:auto" maxlength="5000" required>{{ old('note', $n['note']) }}</textarea></div>
                <div class="form-group"><label>Alasan</label><input type="text" name="reason" class="form-control" maxlength="2000" value="{{ old('reason', $n['reason']) }}"></div>
                <div class="form-group"><label>Target perbaikan</label><input type="text" name="target_achievement" class="form-control" maxlength="2000" value="{{ old('target_achievement', $n['target_achievement']) }}"></div>
                <div class="form-group">
                    @if ($n['image_url'])<img src="{{ $n['image_url'] }}" alt="Lampiran" class="rounded mb-2" style="max-height:120px"><div class="custom-control custom-checkbox mb-2"><input type="checkbox" class="custom-control-input" id="rm-img" name="remove_image" value="1"><label class="custom-control-label" for="rm-img">Hapus gambar</label></div>@endif
                    <label>Ganti gambar</label><input type="file" name="image_url" class="form-control-file" accept="image/jpeg,image/png">
                </div>
            </div>
            <div class="card-footer d-flex justify-content-between">
                <span></span><button class="btn btn-primary"><i class="fas fa-save"></i> Simpan</button>
            </div>
        </form>
    </div>
    <div class="card" style="max-width:720px">
        <form method="POST" action="{{ route('hr.reports.notes.destroy', $n['id']) }}" class="card-body text-right">@csrf @method('DELETE')
            <button class="btn btn-outline-danger btn-sm" onclick="return confirm('Hapus catatan ini? Karyawan tidak akan melihatnya lagi.')"><i class="fas fa-trash"></i> Hapus catatan</button>
        </form>
    </div>
@endsection
