@extends('layouts.tenant')
@section('title', ($s['class']['name'] ?? '') . ' · ' . $s['subject'])
@section('header-action')
    <a href="{{ route('school.web.my.teaching', ['tanggal' => $s['date']]) }}" class="btn btn-outline-secondary">&laquo; Mengajar</a>
@endsection
@section('main')
    @php
        $C = \App\Http\Controllers\Web\School\MyController::class;
        $kosong = $s['status'] === 'kosong';
    @endphp
    <p>{{ \Carbon\Carbon::parse($s['date'])->translatedFormat('l, d F Y') }} &middot; {{ $s['time'] }} &middot; pengampu {{ $s['teacher'] }}
        @if ($s['status'] === 'diganti')&middot; <span class="badge badge-info">diajar {{ $s['taught_by'] }}</span>@endif
        &middot; hadir {{ $s['summary']['hadir'] }}, izin/sakit {{ $s['summary']['izin_sakit'] }}, alpa {{ $s['summary']['alpa'] }}</p>
    @if ($kosong)
        <div class="alert alert-secondary">Pertemuan ini ditandai kosong: {{ $s['notes'] }}</div>
    @else
        <div class="row">
            <div class="col-lg-8">
                <form method="POST" action="{{ route('school.web.my.teaching.attendance', $s['id']) }}">
                    @csrf @method('PUT')
                    <div class="card">
                        <div class="card-header"><h4>Daftar hadir</h4></div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-striped table-sm mb-0 tw-table">
                                    <thead><tr><th>NIS</th><th>Nama</th><th>Status</th><th>Catatan</th></tr></thead>
                                    <tbody>
                                    @forelse ($s['students'] as $a)
                                        <tr>
                                            <td>{{ $a['nis'] }}</td>
                                            <td>{{ $a['name'] }}
                                                @if ($a['no_gate_tap'])<span class="badge badge-warning" title="Belum tap kartu di gerbang hari ini">belum tap gerbang</span>@endif
                                                @if ($a['source'] === 'otomatis')<span class="badge badge-light">dari absensi harian</span>@endif</td>
                                            <td><select name="status[{{ $a['student_id'] }}]" class="form-control form-control-sm" style="width:120px">
                                                @foreach ($C::STATUS_HADIR as $k => $v)<option value="{{ $k }}" @selected($a['status'] === $k)>{{ $v }}</option>@endforeach</select></td>
                                            <td><input type="text" name="catatan[{{ $a['student_id'] }}]" class="form-control form-control-sm" maxlength="255" value="{{ $a['notes'] }}"></td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="4" class="text-center text-muted py-4">Belum ada siswa di kelas ini.</td></tr>
                                    @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        @if ($s['students'])<div class="card-footer text-right"><button class="btn btn-primary">Simpan daftar hadir</button></div>@endif
                    </div>
                </form>
            </div>
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header"><h4>Jurnal mengajar</h4></div>
                    <form method="POST" action="{{ route('school.web.my.teaching.journal', $s['id']) }}">
                        @csrf @method('PUT')
                        <div class="card-body">
                            <div class="form-group"><label>Materi <span class="text-danger">*</span></label>
                                <input type="text" name="topic" class="form-control" maxlength="255" required value="{{ old('topic', $s['topic']) }}"></div>
                            <div class="form-group mb-0"><label>Catatan</label>
                                <textarea name="notes" class="form-control" rows="4" maxlength="2000" style="height:auto">{{ old('notes', $s['notes']) }}</textarea></div>
                        </div>
                        <div class="card-footer text-right"><button class="btn btn-primary">Simpan jurnal</button></div>
                    </form>
                </div>
            </div>
        </div>
    @endif
@endsection
