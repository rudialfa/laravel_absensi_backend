@extends('layouts.tenant')
@section('title', 'Kelas ' . $k->name)
@section('header-action')
    <a href="{{ route('school.web.classes.index', ['tahun' => $k->academic_year_id]) }}" class="btn btn-outline-secondary">&laquo; Daftar kelas</a>
    <a href="{{ route('school.web.classes.export', $k->id) }}" class="btn btn-success"><i class="fas fa-file-excel"></i> Unduh Excel</a>
    @if ($ubah)
        <a href="{{ route('school.web.classes.edit', $k->id) }}" class="btn btn-outline-primary"><i class="fas fa-edit"></i> Ubah kelas</a>
        <a href="{{ route('school.web.students.create', ['kelas' => $k->id]) }}" class="btn btn-primary"><i class="fas fa-plus"></i> Tambah siswa</a>
    @endif
@endsection
@section('main')
    <div class="card">
        <div class="card-body">
            <div class="row">
                <div class="col-md-3 mb-2"><div class="small text-muted">Tahun ajaran</div>{{ $k->academicYear?->name }}{{ $k->academicYear?->is_active ? ' (aktif)' : '' }}</div>
                <div class="col-md-3 mb-2"><div class="small text-muted">Tingkat / unit</div>{{ $k->grade_level }}{{ $k->major ? ' ' . $k->major : '' }} &middot; {{ $k->unit?->name }}</div>
                <div class="col-md-3 mb-2"><div class="small text-muted">Wali kelas</div>{{ $k->homeroomTeacher?->name ?? '–' }}</div>
                <div class="col-md-3 mb-2"><div class="small text-muted">Siswa aktif</div>{{ $siswa->count() }}{{ $k->capacity ? ' / ' . $k->capacity : '' }}@unless ($k->is_active) <span class="badge badge-light">kelas nonaktif</span>@endunless</div>
            </div>
        </div>
    </div>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>No</th><th>NIS</th><th>Nama</th><th>JK</th><th>Kartu</th><th>Wali utama</th><th>Aplikasi wali</th></tr></thead>
                    <tbody>
                    @forelse ($siswa as $i => $s)
                        @php $w = $wali[$s->id] ?? null; @endphp
                        <tr>
                            <td>{{ $i + 1 }}</td>
                            <td>{{ $s->nis }}</td>
                            <td><a href="{{ route('school.web.students.show', $s->id) }}" class="font-weight-bold">{{ $s->name }}</a></td>
                            <td>{{ $s->gender }}</td>
                            <td class="small">{!! $s->activeCard ? '<code>' . e($s->activeCard->uid) . '</code>' : '<span class="text-muted">belum</span>' !!}</td>
                            <td>{!! $w ? '<a href="' . route('school.web.guardians.show', $w->id) . '">' . e($w->name) . '</a> <span class="small text-muted">' . e($w->phone) . '</span>' : '<span class="text-muted">–</span>' !!}</td>
                            <td>{!! $w ? ($w->user_id ? '<span class="badge badge-success">aktif</span>' : '<span class="badge badge-light">belum</span>') : '' !!}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">Belum ada siswa di kelas ini.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
