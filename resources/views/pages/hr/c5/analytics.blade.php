{{-- C5: analitik kehadiran bulanan (web HR) --}}
@extends('layouts.tenant')
@section('title', 'Analitik Kehadiran')
@php
    $s = (array) ($d['summary'] ?? []);
    $hari = collect($d['per_hari'] ?? []);
    $maks = max(1, (int) $hari->max(fn ($x) => (int) ($x['hadir'] ?? 0) + (int) ($x['terlambat'] ?? 0) + (int) ($x['alpha'] ?? 0) + (int) ($x['izin'] ?? 0)));
    $kartu = [['Karyawan', $s['total_karyawan'] ?? 0, 'fa-users', 'bg-primary'], ['Hadir tepat waktu', $s['total_hadir'] ?? 0, 'fa-user-check', 'bg-success'],
        ['Terlambat', $s['total_terlambat'] ?? 0, 'fa-user-clock', 'bg-warning'], ['Tanpa keterangan', $s['total_alpha'] ?? 0, 'fa-user-times', 'bg-danger'],
        ['Izin', $s['total_izin'] ?? 0, 'fa-envelope-open-text', 'bg-info'], ['Cuti', $s['total_cuti'] ?? 0, 'fa-umbrella-beach', 'bg-secondary'],
        ['Lembur', round(((int) ($s['total_lembur_menit'] ?? 0)) / 60, 1) . ' jam', 'fa-business-time', 'bg-dark']];
@endphp
@section('header-action')
    <form method="GET" class="form-inline">
        <input type="month" name="bulan" class="form-control form-control-sm mr-2" value="{{ $bulan }}">
        <button class="btn btn-sm btn-primary">Tampilkan</button>
    </form>
@endsection
@section('main')
    @if (! $ok)<div class="alert alert-danger">{{ $pesan }}</div>@endif
    <h6 class="mb-3">{{ $d['period']['label'] ?? $bulan }}</h6>
    <div class="row">
        @foreach ($kartu as [$l, $n, $ik, $w])
            <div class="col-6 col-md-4 col-xl mb-3"><div class="card mb-0 h-100"><div class="card-body tw-stat">
                <div class="ikon {{ $w }}"><i class="fas {{ $ik }}"></i></div><div><div class="angka">{{ $n }}</div><div class="ket">{{ $l }}</div></div>
            </div></div></div>
        @endforeach
    </div>
    <div class="card">
        <div class="card-header"><h4>Per hari</h4>
            <div class="card-header-action small">
                <span class="badge badge-success">hadir</span> <span class="badge badge-warning">terlambat</span> <span class="badge badge-danger">tanpa ket.</span> <span class="badge badge-info">izin</span>
            </div></div>
        <div class="card-body p-0"><div class="table-responsive">
            <table class="table table-sm mb-0 tw-table">
                <tbody>
                @foreach ($hari as $x)
                    @php $tot = (int) $x['hadir'] + (int) $x['terlambat'] + (int) $x['alpha'] + (int) $x['izin']; @endphp
                    <tr>
                        <td style="width:150px" class="small">{{ \Illuminate\Support\Carbon::parse($x['date'])->format('d/m') }} · {{ $x['hari'] ?? '' }}</td>
                        <td>
                            <div class="d-flex" style="height:14px;width:{{ round($tot / $maks * 100) }}%;min-width:2px">
                                @foreach (['hadir' => '#47c363', 'terlambat' => '#ffa426', 'alpha' => '#fc544b', 'izin' => '#3abaf4'] as $k => $warna)
                                    @if ((int) $x[$k] > 0)<div title="{{ $k }}: {{ $x[$k] }}" style="background:{{ $warna }};flex:{{ (int) $x[$k] }}"></div>@endif
                                @endforeach
                            </div>
                        </td>
                        <td style="width:220px" class="small text-muted">{{ $x['hadir'] }} hadir · {{ $x['terlambat'] }} telat · {{ $x['alpha'] }} tk · {{ $x['izin'] }} izin</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div></div>
    </div>
    <div class="row">
        @foreach ([['Paling sering terlambat', $d['top_terlambat'] ?? []], ['Paling sering tanpa keterangan', $d['top_alpha'] ?? []]] as [$judul, $daftar])
            <div class="col-md-6"><div class="card">
                <div class="card-header"><h4>{{ $judul }}</h4></div>
                <div class="card-body p-0"><table class="table table-sm mb-0">
                    @forelse ($daftar as $t)
                        <tr><td><a href="{{ route('hr.analytics.employee', ['user' => $t['user_id'], 'bulan' => $bulan]) }}">{{ $t['name'] ?? '–' }}</a><div class="small text-muted">{{ $t['position'] ?? '' }}</div></td><td class="text-right align-middle"><b>{{ $t['count'] }}</b> kali</td></tr>
                    @empty
                        <tr><td class="text-center text-muted py-3">Tidak ada.</td></tr>
                    @endforelse
                </table></div>
            </div></div>
        @endforeach
    </div>
    <div class="card"><div class="card-body">
        <form method="GET" action="{{ route('hr.analytics.index') }}" class="form-inline" onsubmit="var v=this.querySelector('select').value; if(v){ window.location='{{ url('hr/analitik/karyawan') }}/'+v+'?bulan={{ $bulan }}'; } return false;">
            <label class="mr-2">Detail per karyawan</label>
            <select class="form-control form-control-sm mr-2"><option value="">— pilih —</option>@foreach ($karyawan as $k)<option value="{{ $k->id }}">{{ $k->name }}</option>@endforeach</select>
            <button class="btn btn-sm btn-outline-primary">Buka</button>
        </form>
    </div></div>
@endsection
