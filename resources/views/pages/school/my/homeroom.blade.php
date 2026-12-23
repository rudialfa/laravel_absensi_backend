@extends('layouts.tenant')
@section('title', 'Wali Kelas')
@section('header-action')
    <a href="{{ route('school.web.my.homeroom.leaves') }}" class="btn btn-outline-primary">Izin siswa @if ($menunggu)<span class="badge badge-warning">{{ $menunggu }}</span>@endif</a>
@endsection
@section('main')
    @if ($pilihan->isEmpty())
        <div class="card"><div class="card-body text-center text-muted py-5">Anda belum menjadi wali kelas dan belum punya jadwal mengajar di semester ini.</div></div>
    @else
        <div class="card">
            <div class="card-body pb-2">
                <form class="form-row" method="GET">
                    <div class="col-md-4 mb-2"><select name="kelas" class="form-control" onchange="this.form.submit()">
                        @foreach ($pilihan as $k)<option value="{{ $k->id }}" @selected($kelasId === $k->id)>{{ $k->name }}{{ $perwalian->contains('id', $k->id) ? ' (perwalian)' : ' (diajar)' }}</option>@endforeach
                    </select></div>
                    <div class="col-md-3 mb-2"><input type="date" name="tanggal" class="form-control" value="{{ $tgl }}" max="{{ $hariIni }}" onchange="this.form.submit()"></div>
                </form>
            </div>
        </div>
        @if ($pesan)<div class="alert alert-warning">{{ $pesan }}</div>@endif
        @if ($absen)
            @php $hitung = collect($absen['students'])->countBy('status'); @endphp
            <p>Kelas <b>{{ $absen['class']['name'] }}</b> &middot; {{ \Carbon\Carbon::parse($absen['date'])->translatedFormat('l, d F Y') }} &middot; {{ count($absen['students']) }} siswa &middot;
                @foreach ($hitung as $st => $n)@include('pages.school.attendance._badge', ['st' => $st]) {{ $n }} @endforeach</p>
            <div class="card">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped table-sm mb-0 tw-table">
                            <thead><tr><th>NIS</th><th>Nama</th><th>Status</th><th>Masuk</th><th>Pulang</th><th>Keterangan</th></tr></thead>
                            <tbody>
                            @forelse ($absen['students'] as $r)
                                <tr>
                                    <td>{{ $r['nis'] }}</td>
                                    <td><a href="{{ route('school.web.my.students.show', $r['student_id']) }}">{{ $r['name'] }}</a></td>
                                    <td>@include('pages.school.attendance._badge', ['st' => $r['status']])@if ($r['late_minutes']) <span class="small text-muted">+{{ $r['late_minutes'] }} mnt</span>@endif</td>
                                    <td>{{ $r['check_in'] }}</td><td>{{ $r['check_out'] }}</td><td class="small wrap">{{ $r['notes'] }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted py-4">Belum ada siswa.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <small class="text-muted">Koreksi absensi harian dilakukan admin sekolah. Klik nama siswa untuk mencatat izin atau poin.</small>
        @endif
    @endif
@endsection
