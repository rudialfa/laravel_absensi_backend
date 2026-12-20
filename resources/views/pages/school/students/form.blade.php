@extends('layouts.tenant')
@section('title', $s ? 'Ubah Data Siswa' : 'Tambah Siswa')
@section('header-action')
    <a href="{{ $s ? route('school.web.students.show', $s->id) : route('school.web.students.index') }}" class="btn btn-outline-secondary">&laquo; Kembali</a>
@endsection
@section('main')
@php
    $v = fn ($k, $bawaan = null) => old($k, $s ? ($s->{$k} instanceof \Carbon\CarbonInterface ? $s->{$k}->format('Y-m-d') : $s->{$k}) : $bawaan);
    $tinggal = ['orang_tua' => 'Bersama orang tua', 'wali' => 'Bersama wali', 'asrama' => 'Asrama / pondok', 'kos' => 'Kos', 'panti' => 'Panti asuhan', 'lainnya' => 'Lainnya'];
@endphp
    <form method="POST" action="{{ $s ? route('school.web.students.update', $s->id) : route('school.web.students.store') }}" style="max-width:900px">
        @csrf
        @if ($s) @method('PUT') @endif
        <div class="card">
            <div class="card-header"><h4>Data utama</h4></div>
            <div class="card-body">
                <div class="form-row">
                    <div class="form-group col-md-3">
                        <label>NIS <span class="text-danger">*</span></label>
                        <input type="text" name="nis" class="form-control @error('nis') is-invalid @enderror" value="{{ $v('nis') }}" required maxlength="30">
                        @error('nis')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="form-group col-md-3">
                        <label>NISN</label>
                        <input type="text" name="nisn" class="form-control @error('nisn') is-invalid @enderror" value="{{ $v('nisn') }}" maxlength="20">
                        @error('nisn')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="form-group col-md-6">
                        <label>Nama lengkap <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ $v('name') }}" required maxlength="150">
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-3">
                        <label>Jenis kelamin <span class="text-danger">*</span></label>
                        <select name="gender" class="form-control @error('gender') is-invalid @enderror" required>
                            <option value="">Pilih</option>
                            <option value="L" @selected($v('gender') === 'L')>Laki-laki</option>
                            <option value="P" @selected($v('gender') === 'P')>Perempuan</option>
                        </select>
                        @error('gender')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    @if (! $s)
                        @if ($units->count() > 1)
                            <div class="form-group col-md-4">
                                <label>Unit <span class="text-danger">*</span></label>
                                <select name="school_unit_id" class="form-control" required>
                                    @foreach ($units as $u)<option value="{{ $u->id }}" @selected((string) old('school_unit_id') === (string) $u->id)>{{ $u->name }}</option>@endforeach
                                </select>
                            </div>
                        @else
                            <input type="hidden" name="school_unit_id" value="{{ $units->first()?->id }}">
                        @endif
                        <div class="form-group col-md-5">
                            <label>Kelas</label>
                            <select name="class_id" class="form-control @error('class_id') is-invalid @enderror">
                                <option value="">Belum ditentukan</option>
                                @foreach ($kelas as $k)<option value="{{ $k->id }}" @selected((string) old('class_id', $kelasAwal ?: '') === (string) $k->id)>{{ $k->name }}@if ($units->count() > 1) &middot; {{ $k->unit?->name }}@endif</option>@endforeach
                            </select>
                            <small class="text-muted">Kelas tahun ajaran aktif. Unit siswa mengikuti unit kelas.</small>
                        </div>
                    @endif
                    <div class="form-group col-md-4">
                        <label>Tanggal masuk</label>
                        <input type="date" name="entered_at" class="form-control @error('entered_at') is-invalid @enderror" value="{{ $v('entered_at') }}">
                        @error('entered_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-4">
                        <label>Tempat lahir</label>
                        <input type="text" name="birth_place" class="form-control" value="{{ $v('birth_place') }}" maxlength="100">
                    </div>
                    <div class="form-group col-md-4">
                        <label>Tanggal lahir</label>
                        <input type="date" name="birth_date" class="form-control @error('birth_date') is-invalid @enderror" value="{{ $v('birth_date') }}">
                        @error('birth_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="form-group col-md-4 d-flex align-items-end">
                        <input type="hidden" name="is_boarding" value="0">
                        <div class="custom-control custom-checkbox mb-2">
                            <input type="checkbox" class="custom-control-input" id="mukim" name="is_boarding" value="1" @checked((bool) $v('is_boarding', false))>
                            <label class="custom-control-label" for="mukim">Siswa mukim (asrama / pondok)</label>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h4>Biodata (Dapodik)</h4></div>
            <div class="card-body">
                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label>NIK</label>
                        <input type="text" name="nik" class="form-control" inputmode="numeric" maxlength="20" autocomplete="off" value="" placeholder="{{ $nik ?: '16 digit' }}">
                        @if ($s && $nik)<small class="text-muted">Tersimpan: {{ $nik }}. Kosongkan bila tidak diubah.</small>@endif
                    </div>
                    <div class="form-group col-md-6">
                        <label>No. Kartu Keluarga</label>
                        <input type="text" name="kk_number" class="form-control" inputmode="numeric" maxlength="20" autocomplete="off" value="" placeholder="{{ $kk ?: '16 digit' }}">
                        @if ($s && $kk)<small class="text-muted">Tersimpan: {{ $kk }}. Kosongkan bila tidak diubah.</small>@endif
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-4">
                        <label>Agama</label>
                        <select name="religion" class="form-control">
                            <option value="">–</option>
                            @foreach (\App\Support\School\Biodata::AGAMA as $a)<option value="{{ $a }}" @selected($v('religion') === $a)>{{ ucfirst($a) }}</option>@endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-4">
                        <label>Kewarganegaraan</label>
                        <select name="citizenship" class="form-control">
                            <option value="WNI" @selected($v('citizenship', 'WNI') === 'WNI')>WNI</option>
                            <option value="WNA" @selected($v('citizenship') === 'WNA')>WNA</option>
                        </select>
                    </div>
                    <div class="form-group col-md-4">
                        <label>Anak ke-</label>
                        <input type="number" name="child_order" class="form-control @error('child_order') is-invalid @enderror" min="1" max="30" value="{{ $v('child_order') }}">
                        @error('child_order')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-4">
                        <label>Nama ayah</label>
                        <input type="text" name="father_name" class="form-control" value="{{ $v('father_name') }}" maxlength="150">
                    </div>
                    <div class="form-group col-md-4">
                        <label>Nama ibu</label>
                        <input type="text" name="mother_name" class="form-control" value="{{ $v('mother_name') }}" maxlength="150">
                    </div>
                    <div class="form-group col-md-4">
                        <label>Tinggal bersama</label>
                        <select name="living_with" class="form-control">
                            <option value="">–</option>
                            @foreach ($tinggal as $k => $t)<option value="{{ $k }}" @selected($v('living_with') === $k)>{{ $t }}</option>@endforeach
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label>Alamat</label>
                    <textarea name="address" class="form-control" rows="2" maxlength="500" style="height:auto">{{ $v('address') }}</textarea>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-2"><label>RT</label><input type="text" name="rt" class="form-control" maxlength="3" value="{{ $v('rt') }}"></div>
                    <div class="form-group col-md-2"><label>RW</label><input type="text" name="rw" class="form-control" maxlength="3" value="{{ $v('rw') }}"></div>
                    <div class="form-group col-md-4"><label>Kelurahan / desa</label><input type="text" name="village" class="form-control" maxlength="100" value="{{ $v('village') }}"></div>
                    <div class="form-group col-md-4"><label>Kecamatan</label><input type="text" name="district" class="form-control" maxlength="100" value="{{ $v('district') }}"></div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-5"><label>Kabupaten / kota</label><input type="text" name="regency" class="form-control" maxlength="100" value="{{ $v('regency') }}"></div>
                    <div class="form-group col-md-4"><label>Provinsi</label><input type="text" name="province" class="form-control" maxlength="100" value="{{ $v('province') }}"></div>
                    <div class="form-group col-md-3"><label>Kode pos</label><input type="text" name="postal_code" class="form-control" maxlength="5" value="{{ $v('postal_code') }}"></div>
                </div>
                <div class="form-group mb-0">
                    <label>Catatan</label>
                    <textarea name="notes" class="form-control" rows="2" maxlength="1000" style="height:auto">{{ $v('notes') }}</textarea>
                </div>
            </div>
            <div class="card-footer text-right"><button class="btn btn-primary"><i class="fas fa-save"></i> Simpan</button></div>
        </div>
    </form>
@endsection
