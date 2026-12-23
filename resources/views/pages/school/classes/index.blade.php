@extends('layouts.tenant')
@section('title', 'Kelas')
@section('header-action')
    <a href="{{ route('school.web.classes.years') }}" class="btn btn-outline-primary"><i class="fas fa-calendar-alt"></i> Tahun ajaran &amp; semester</a>
    <a href="{{ route('school.web.classes.promotion') }}" class="btn btn-outline-primary"><i class="fas fa-level-up-alt"></i> Kenaikan kelas</a>
    @if ($ubah && $tahun)<a href="{{ route('school.web.classes.create', ['tahun' => $tahun->id]) }}" class="btn btn-primary"><i class="fas fa-plus"></i> Tambah kelas</a>@endif
@endsection
@section('main')
    @if (! $tahun)
        <div class="card"><div class="card-body text-center py-5">
            <p class="mb-3">Belum ada tahun ajaran. Kelas selalu milik satu tahun ajaran (misalnya 7A tahun 2026/2027).</p>
            <a href="{{ route('school.web.classes.years') }}" class="btn btn-primary">Buat tahun ajaran</a>
        </div></div>
    @else
        <div class="card">
            <div class="card-body pb-2">
                <form class="form-row" method="GET">
                    <div class="col-md-4 mb-2">
                        <select name="tahun" class="form-control" onchange="this.form.submit()">
                            @foreach ($semuaTahun as $t)<option value="{{ $t->id }}" @selected($t->id === $tahun->id)>Tahun ajaran {{ $t->name }}{{ $t->is_active ? ' (aktif)' : '' }}</option>@endforeach
                        </select>
                    </div>
                    @if ($units->count() > 1)
                        <div class="col-md-3 mb-2">
                            <select name="unit" class="form-control" onchange="this.form.submit()">
                                <option value="">Semua unit</option>
                                @foreach ($units as $u)<option value="{{ $u->id }}" @selected((string) request('unit') === (string) $u->id)>{{ $u->name }}</option>@endforeach
                            </select>
                        </div>
                    @endif
                </form>
                @if (! $tahun->is_active)<div class="alert alert-light mb-2">Tahun ajaran ini tidak aktif. Absensi dan impor memakai kelas tahun ajaran yang aktif.</div>@endif
                @if ($tanpaKelas)<div class="small text-muted mb-2"><a href="{{ route('school.web.students.index', ['kelas' => 'tanpa']) }}">{{ $tanpaKelas }} siswa aktif belum punya kelas</a> &middot; centang di daftar siswa lalu "Pindahkan ke kelas".</div>@endif
            </div>
        </div>
        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-striped table-sm mb-0 tw-table">
                        <thead><tr><th>Kelas</th><th>Tingkat</th>@if ($units->count() > 1)<th>Unit</th>@endif<th>Wali kelas</th><th>Siswa</th><th>Shift</th><th>Status</th><th></th></tr></thead>
                        <tbody>
                        @forelse ($rows as $k)
                            <tr>
                                <td><a href="{{ route('school.web.classes.show', $k->id) }}" class="font-weight-bold">{{ $k->name }}</a>@if ($k->major)<span class="text-muted small"> &middot; {{ $k->major }}</span>@endif</td>
                                <td>{{ $k->grade_level }}</td>
                                @if ($units->count() > 1)<td class="small">{{ $k->unit?->name }}</td>@endif
                                <td>{!! $k->homeroomTeacher ? e($k->homeroomTeacher->name) : '<span class="text-muted">–</span>' !!}</td>
                                <td>{{ $k->students_count }}@if ($k->capacity)<span class="text-muted"> / {{ $k->capacity }}</span>@endif</td>
                                <td class="small">{{ $k->shift?->name ?? '–' }}</td>
                                <td>@if ($k->is_active)<span class="badge badge-success">Aktif</span>@else<span class="badge badge-light">Nonaktif</span>@endif</td>
                                <td class="text-right">
                                    <a href="{{ route('school.web.classes.show', $k->id) }}" class="btn btn-sm btn-outline-primary">Siswa</a>
                                    @if ($ubah)<a href="{{ route('school.web.classes.edit', $k->id) }}" class="btn btn-sm btn-outline-secondary">Ubah</a>@endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-4">Belum ada kelas di tahun ajaran {{ $tahun->name }}.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
@endsection
