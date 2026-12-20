@extends('layouts.tenant')
@section('title', 'Tahun Ajaran & Semester')
@section('header-action')
    <a href="{{ route('school.web.classes.index') }}" class="btn btn-outline-secondary">&laquo; Daftar kelas</a>
@endsection
@section('main')
    @php
        $bulan = (int) now()->format('n');
        $awal = $bulan >= 7 ? (int) now()->format('Y') : (int) now()->format('Y') - 1;
    @endphp
    <div class="row">
        <div class="{{ $ubah ? 'col-lg-7' : 'col-12' }}">
            @forelse ($rows as $t)
                <div class="card">
                    <div class="card-header">
                        <h4>{{ $t->name }} @if ($t->is_active)<span class="badge badge-success">aktif</span>@endif</h4>
                        <div class="card-header-action">
                            @if ($ubah && ! $t->is_active)
                                <form method="POST" action="{{ route('school.web.classes.years.activate', $t->id) }}" onsubmit="return confirm('Jadikan {{ $t->name }} tahun ajaran aktif? Tahun ajaran lain otomatis tidak aktif.')">
                                    @csrf <button class="btn btn-sm btn-success">Jadikan aktif</button>
                                </form>
                            @endif
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="small text-muted mb-2">{{ $t->start_date?->format('d/m/Y') }} – {{ $t->end_date?->format('d/m/Y') }} &middot;
                            <a href="{{ route('school.web.classes.index', ['tahun' => $t->id]) }}">{{ $t->classes_count }} kelas</a></div>
                        <table class="table table-sm mb-0">
                            @forelse ($t->semesters as $sm)
                                <tr>
                                    <td>Semester {{ $sm->number }} ({{ $sm->name }})</td>
                                    <td class="small">{{ $sm->start_date?->format('d/m/Y') }} – {{ $sm->end_date?->format('d/m/Y') }}</td>
                                    <td class="text-right">
                                        @if ($sm->is_active)<span class="badge badge-success">aktif</span>
                                        @elseif ($ubah)
                                            <form method="POST" action="{{ route('school.web.classes.semesters.activate', $sm->id) }}" class="d-inline">@csrf <button class="btn btn-sm btn-outline-success">Jadikan aktif</button></form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td class="text-muted">Belum ada semester.</td></tr>
                            @endforelse
                        </table>
                    </div>
                </div>
            @empty
                <div class="card"><div class="card-body text-muted">Belum ada tahun ajaran.</div></div>
            @endforelse
        </div>
        @if ($ubah)
            <div class="col-lg-5">
                <div class="card">
                    <div class="card-header"><h4>Tambah tahun ajaran</h4></div>
                    <form method="POST" action="{{ route('school.web.classes.years.store') }}">
                        @csrf
                        <div class="card-body">
                            <div class="form-group">
                                <label>Nama</label>
                                <input type="text" name="name" class="form-control @error('name') is-invalid @enderror" maxlength="20" required value="{{ old('name', $awal . '/' . ($awal + 1)) }}">
                                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="form-row">
                                <div class="form-group col-6"><label>Mulai</label><input type="date" name="start_date" class="form-control @error('start_date') is-invalid @enderror" required value="{{ old('start_date', $awal . '-07-01') }}"></div>
                                <div class="form-group col-6"><label>Selesai</label><input type="date" name="end_date" class="form-control @error('end_date') is-invalid @enderror" required value="{{ old('end_date', ($awal + 1) . '-06-30') }}">
                                    @error('end_date')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                            </div>
                            <div class="custom-control custom-checkbox">
                                <input type="checkbox" class="custom-control-input" id="aktifTahun" name="aktifkan" value="1" @checked($rows->isEmpty())>
                                <label class="custom-control-label" for="aktifTahun">Langsung jadikan aktif</label>
                            </div>
                        </div>
                        <div class="card-footer text-right"><button class="btn btn-primary">Simpan</button></div>
                    </form>
                </div>
                @if ($rows->count())
                    <div class="card">
                        <div class="card-header"><h4>Tambah semester</h4></div>
                        <form method="POST" action="{{ route('school.web.classes.semesters.store') }}">
                            @csrf
                            <div class="card-body">
                                <div class="form-row">
                                    <div class="form-group col-7">
                                        <label>Tahun ajaran</label>
                                        <select name="academic_year_id" class="form-control">@foreach ($rows as $t)<option value="{{ $t->id }}" @selected($t->is_active)>{{ $t->name }}</option>@endforeach</select>
                                    </div>
                                    <div class="form-group col-5">
                                        <label>Semester</label>
                                        <select name="number" class="form-control"><option value="1">1 (Ganjil)</option><option value="2">2 (Genap)</option></select>
                                    </div>
                                </div>
                                <div class="form-row">
                                    <div class="form-group col-6"><label>Mulai</label><input type="date" name="start_date" class="form-control" required></div>
                                    <div class="form-group col-6"><label>Selesai</label><input type="date" name="end_date" class="form-control" required></div>
                                </div>
                                <div class="custom-control custom-checkbox">
                                    <input type="checkbox" class="custom-control-input" id="aktifSem" name="aktifkan" value="1">
                                    <label class="custom-control-label" for="aktifSem">Langsung jadikan aktif</label>
                                </div>
                            </div>
                            <div class="card-footer text-right"><button class="btn btn-primary">Simpan</button></div>
                        </form>
                    </div>
                @endif
            </div>
        @endif
    </div>
@endsection
