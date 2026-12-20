@extends('layouts.tenant')
@section('title', 'Buat Pengumuman')
@section('header-action')
    <a href="{{ route('school.web.announcements.index') }}" class="btn btn-outline-secondary">&laquo; Kembali</a>
@endsection
@section('main')
    @php $sasaran = \App\Http\Controllers\Web\School\AnnouncementController::SASARAN; @endphp
    <div class="card" style="max-width:820px">
        <form method="POST" action="{{ route('school.web.announcements.store') }}">
            @csrf
            <div class="card-body">
                <div class="form-group">
                    <label>Judul <span class="text-danger">*</span></label>
                    <input type="text" name="title" class="form-control @error('title') is-invalid @enderror" maxlength="150" required value="{{ old('title') }}">
                    @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="form-group">
                    <label>Isi <span class="text-danger">*</span></label>
                    <textarea name="body" class="form-control @error('body') is-invalid @enderror" rows="7" maxlength="10000" required style="height:auto">{{ old('body') }}</textarea>
                    @error('body')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="form-row">
                    <div class="form-group col-md-4">
                        <label>Sasaran</label>
                        <select name="audience" id="sasaran" class="form-control">@foreach ($sasaran as $k => $v)<option value="{{ $k }}" @selected(old('audience', 'semua') === $k)>{{ $v }}</option>@endforeach</select>
                    </div>
                    <div class="form-group col-md-4 pilihan pilihan-unit pilihan-tingkat">
                        <label>Unit</label>
                        <select name="school_unit_id" class="form-control">@if ($units->count() > 1)<option value="">Pilih unit</option>@endif @foreach ($units as $u)<option value="{{ $u->id }}" @selected((string) old('school_unit_id') === (string) $u->id)>{{ $u->name }}</option>@endforeach</select>
                    </div>
                    <div class="form-group col-md-4 pilihan pilihan-tingkat">
                        <label>Tingkat</label><input type="number" name="grade_level" class="form-control" min="0" max="12" value="{{ old('grade_level') }}">
                    </div>
                    <div class="form-group col-md-4 pilihan pilihan-kelas">
                        <label>Kelas</label>
                        <select name="school_class_id" class="form-control"><option value="">Pilih kelas</option>@foreach ($kelas as $k)<option value="{{ $k->id }}" @selected((string) old('school_class_id') === (string) $k->id)>{{ $k->name }}</option>@endforeach</select>
                    </div>
                    <div class="form-group col-md-8 pilihan pilihan-siswa">
                        <label>NIS siswa (pisahkan dengan koma / baris baru)</label>
                        <textarea name="nis_list" class="form-control" rows="2" style="height:auto">{{ old('nis_list') }}</textarea>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-6"><label>Mulai tayang <small class="text-muted">(kosong = sekarang)</small></label><input type="datetime-local" name="publish_at" class="form-control" value="{{ old('publish_at') }}"></div>
                    <div class="form-group col-md-6"><label>Tayang sampai <small class="text-muted">(opsional)</small></label><input type="datetime-local" name="expires_at" class="form-control" value="{{ old('expires_at') }}"></div>
                </div>
                <small class="text-muted">Penerima = wali dari siswa <b>aktif</b> yang dituju, dihitung saat diterbitkan. Notifikasi dikirim ke aplikasi wali saat waktu tayang tiba
                    (wali yang mematikan notifikasi tetap bisa membaca di aplikasi).</small>
            </div>
            <div class="card-footer text-right">
                <button name="publish" value="0" class="btn btn-outline-primary">Simpan sebagai draf</button>
                <button name="publish" value="1" class="btn btn-primary" onclick="return confirm('Terbitkan sekarang ke wali?')"><i class="fas fa-paper-plane"></i> Terbitkan</button>
            </div>
        </form>
    </div>
@endsection
@push('scripts')
    <script>
        (function () {
            var s = document.getElementById('sasaran');
            function atur() {
                document.querySelectorAll('.pilihan').forEach(function (el) { el.style.display = el.classList.contains('pilihan-' + s.value) ? '' : 'none'; });
            }
            s.addEventListener('change', atur); atur();
        })();
    </script>
@endpush
