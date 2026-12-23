@extends('layouts.tenant')
@section('title', $u ? 'Ubah ' . $u->name : 'Tambah Guru / Staf')
@section('header-action')
    <a href="{{ $u ? route('school.web.staff.show', $u->id) : route('school.web.staff.index') }}" class="btn btn-outline-secondary">&laquo; Kembali</a>
@endsection
@section('main')
    @php
        $C = \App\Http\Controllers\Web\School\StaffController::class;
        $v = fn ($k, $d = null) => old($k, $d);
    @endphp
    <div class="card" style="max-width:960px">
        <form method="POST" action="{{ $u ? route('school.web.staff.update', $u->id) : route('school.web.staff.store') }}">
            @csrf @if ($u) @method('PUT') @endif
            <div class="card-body">
                <h6 class="text-muted">Akun login</h6>
                <div class="form-row">
                    <div class="form-group col-md-5"><label>Nama lengkap <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control @error('name') is-invalid @enderror" maxlength="255" required value="{{ $v('name', $u?->name) }}">
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="form-group col-md-4"><label>Email (untuk login) <span class="text-danger">*</span></label>
                        <input type="email" name="email" class="form-control @error('email') is-invalid @enderror" maxlength="255" required value="{{ $v('email', $u?->email) }}">
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="form-group col-md-3"><label>No. HP</label><input type="text" name="phone" class="form-control" maxlength="20" value="{{ $v('phone', $u?->phone) }}"></div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-4"><label>Peran <span class="text-danger">*</span></label>
                        <select name="role" class="form-control">@foreach ($C::PERAN as $k => $nm)<option value="{{ $k }}" @selected($v('role', $u?->role ?? 'guru') === $k)>{{ $nm }}</option>@endforeach</select>
                        <small class="text-muted">Admin = bisa mengubah semua data; kepala sekolah = melihat semua; guru / staf / musyrif = aplikasi & menu tugasnya.</small></div>
                    @if ($units->count() > 1)
                        <div class="form-group col-md-4"><label>Unit bertugas</label>
                            <select name="school_unit_id" class="form-control"><option value="">Semua unit</option>@foreach ($units as $un)<option value="{{ $un->id }}" @selected((string) $v('school_unit_id', $s?->school_unit_id) === (string) $un->id)>{{ $un->name }}</option>@endforeach</select></div>
                    @endif
                </div>
                @unless ($u)<p class="small text-muted">Password awal dibuat otomatis dan ditampilkan <b>sekali</b> setelah disimpan.</p>@endunless

                <h6 class="text-muted mt-3">Kepegawaian</h6>
                <div class="form-row">
                    <div class="form-group col-md-4"><label>Jabatan</label><input type="text" name="position" class="form-control" maxlength="100" value="{{ $v('position', $s?->position) }}" placeholder="misal Guru Matematika"></div>
                    <div class="form-group col-md-3"><label>Status kepegawaian</label>
                        <input type="text" name="employment_status" class="form-control" maxlength="30" list="statusPeg" value="{{ $v('employment_status', $s?->employment_status) }}">
                        <datalist id="statusPeg">@foreach ($C::STATUS_PEG as $sp)<option value="{{ $sp }}">@endforeach</datalist></div>
                    <div class="form-group col-md-3"><label>NIP</label><input type="text" name="nip" class="form-control" maxlength="30" value="{{ $v('nip', $s?->nip) }}"></div>
                    <div class="form-group col-md-2"><label>Mulai bertugas</label><input type="date" name="joined_at" class="form-control" value="{{ $v('joined_at', $s?->joined_at?->toDateString()) }}"></div>
                </div>

                <h6 class="text-muted mt-3">Biodata</h6>
                <div class="form-row">
                    <div class="form-group col-md-4"><label>NIK</label>
                        <input type="text" name="nik" class="form-control" maxlength="20" inputmode="numeric" autocomplete="off" value="" placeholder="{{ $s?->nik ? \App\Support\School\Biodata::samarkan($s->nik) . ' (kosongkan = tetap)' : '16 digit' }}"></div>
                    <div class="form-group col-md-3"><label>NUPTK</label><input type="text" name="nuptk" class="form-control" maxlength="20" value="{{ $v('nuptk', $s?->nuptk) }}"></div>
                    <div class="form-group col-md-2"><label>Jenis kelamin</label>
                        <select name="gender" class="form-control"><option value="">—</option><option value="L" @selected($v('gender', $s?->gender) === 'L')>Laki-laki</option><option value="P" @selected($v('gender', $s?->gender) === 'P')>Perempuan</option></select></div>
                    <div class="form-group col-md-3"><label>Agama</label>
                        <select name="religion" class="form-control"><option value="">—</option>@foreach ($C::agama() as $a)<option value="{{ $a }}" @selected($v('religion', $s?->religion) === $a)>{{ ucfirst($a) }}</option>@endforeach</select></div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-4"><label>Tempat lahir</label><input type="text" name="birth_place" class="form-control" maxlength="100" value="{{ $v('birth_place', $s?->birth_place) }}"></div>
                    <div class="form-group col-md-3"><label>Tanggal lahir</label><input type="date" name="birth_date" class="form-control" value="{{ $v('birth_date', $s?->birth_date?->toDateString()) }}"></div>
                    <div class="form-group col-md-3"><label>Pendidikan terakhir</label>
                        <select name="education_level" class="form-control"><option value="">—</option>@foreach ($C::pendidikan() as $p)<option value="{{ $p }}" @selected($v('education_level', $s?->education_level) === $p)>{{ strtoupper($p) }}</option>@endforeach</select></div>
                </div>
            </div>
            <div class="card-footer text-right"><button class="btn btn-primary">{{ $u ? 'Simpan perubahan' : 'Tambah pegawai' }}</button></div>
        </form>
    </div>
@endsection
