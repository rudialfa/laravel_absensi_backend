@extends('layouts.tenant')
@section('title', 'Dashboard Sekolah')
@section('main')
    @php
        $masuk = ($ringkas['hadir'] ?? 0) + ($ringkas['terlambat'] ?? 0);
        $izin = ($ringkas['izin'] ?? 0) + ($ringkas['sakit'] ?? 0);
        $hadirPegawai = ($pegawai['hadir'] ?? 0) + ($pegawai['terlambat'] ?? 0);
        $jam = fn ($v) => $v ? substr((string) $v, 0, 5) : '–';
    @endphp
    <p class="text-muted">{{ \Carbon\Carbon::parse($tgl)->translatedFormat('l, d F Y') }}
        @if ($unit) &middot; masuk {{ $jam($unit->check_in_time) }}, alpa otomatis {{ $jam($unit->auto_absent_at) }}@endif</p>
    <div class="row">
        <div class="col-lg-3 col-6 mb-3"><a href="{{ route('school.web.attendance.index') }}" class="card mb-0 text-decoration-none"><div class="card-body tw-stat">
            <div class="ikon bg-success"><i class="fas fa-user-check"></i></div>
            <div><div class="angka">{{ $masuk }}<small class="text-muted" style="font-size:.9rem"> / {{ $jumlahSiswa }}</small></div><div class="ket">Siswa masuk ({{ $ringkas['terlambat'] ?? 0 }} terlambat)</div></div>
        </div></a></div>
        <div class="col-lg-3 col-6 mb-3"><div class="card mb-0"><div class="card-body tw-stat">
            <div class="ikon bg-info"><i class="fas fa-notes-medical"></i></div>
            <div><div class="angka">{{ $izin }}</div><div class="ket">Izin / sakit</div></div>
        </div></div></div>
        <div class="col-lg-3 col-6 mb-3"><div class="card mb-0"><div class="card-body tw-stat">
            <div class="ikon bg-danger"><i class="fas fa-user-times"></i></div>
            <div><div class="angka">{{ $ringkas['alpa'] ?? 0 }}</div><div class="ket">Alpa &middot; {{ $ringkas['belum_tercatat'] ?? 0 }} belum tercatat</div></div>
        </div></div></div>
        <div class="col-lg-3 col-6 mb-3"><a href="{{ route('school.web.staff-attendance.index') }}" class="card mb-0 text-decoration-none"><div class="card-body tw-stat">
            <div class="ikon bg-primary"><i class="fas fa-chalkboard-teacher"></i></div>
            <div><div class="angka">{{ $hadirPegawai }}<small class="text-muted" style="font-size:.9rem"> / {{ $pegawaiAktif }}</small></div><div class="ket">Guru & staf masuk</div></div>
        </div></a></div>
    </div>

    <div class="row">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header"><h4>Absensi per kelas hari ini</h4></div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped table-sm mb-0 tw-table">
                            <thead><tr><th>Kelas</th><th>Siswa</th><th>Masuk</th><th>Izin / sakit</th><th>Alpa</th><th>Belum tercatat</th></tr></thead>
                            <tbody>
                            @forelse ($perKelas as $nama => $p)
                                <tr><td class="font-weight-bold">{{ $nama }}</td><td>{{ $p['jumlah'] }}</td><td>{{ $p['masuk'] }}</td><td>{{ $p['izin'] }}</td><td>{{ $p['alpa'] }}</td>
                                    <td>{!! $p['belum'] ? '<span class="text-danger font-weight-bold">' . $p['belum'] . '</span>' : '0' !!}</td></tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted py-4">Belum ada siswa aktif. @if ($ubah)<a href="{{ route('school.web.students.import') }}">Impor siswa dari Excel</a>@endif</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header"><h4>Alat RFID</h4></div>
                <div class="card-body">
                    <div class="mb-2"><span class="font-weight-bold">{{ $alatOnline }}</span> dari {{ $alatTotal }} alat aktif sedang online.</div>
                    @foreach ($alatMati as $a)
                        <div class="small"><span class="badge badge-danger">offline</span> <a href="{{ route('school.web.devices.show', $a->id) }}">{{ $a->name }}</a>
                            <span class="text-muted">{{ $a->last_seen_at ? $a->last_seen_at->diffForHumans() : 'belum pernah terhubung' }}</span></div>
                    @endforeach
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h4>Data yang perlu dilengkapi</h4></div>
                <div class="card-body">
                    <ul class="pl-3 mb-0">
                        <li>Siswa aktif: <b>{{ $kuota['aktif'] }}</b>{{ $kuota['batas'] !== null ? ' dari kuota ' . $kuota['batas'] : '' }}</li>
                        <li><a href="{{ route('school.web.students.index', ['kelas' => 'tanpa']) }}">{{ $tanpaKelas }} siswa</a> belum punya kelas</li>
                        <li><a href="{{ route('school.web.students.index', ['kartu' => 'belum']) }}">{{ $tanpaKartu }} siswa</a> belum punya kartu RFID</li>
                        <li>{{ $kartuPegawai }} kartu pegawai aktif</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
@endsection
