@extends('layouts.tenant')
@section('title', 'Dashboard')
@php
    $r = $hari['ringkas'];
    $total = count($hari['rows']);
    $kartu = [
        ['Karyawan aktif', $total, 'fa-users', 'bg-primary', null],
        ['Hadir', $r['hadir'], 'fa-user-check', 'bg-success', 'hadir'],
        ['Terlambat', $r['terlambat'], 'fa-user-clock', 'bg-warning', 'terlambat'],
        ['Izin / cuti', $r['izin'] + $r['cuti'], 'fa-envelope-open-text', 'bg-info', 'izin'],
        ['Belum / tidak hadir', $r['belum'] + $r['tidak_hadir'], 'fa-user-times', 'bg-danger', 'belum'],
    ];
@endphp
@section('main')
    @if ($hari['libur'])
        <div class="alert alert-light"><i class="fas fa-umbrella-beach"></i> Hari ini libur: <b>{{ $hari['libur'] }}</b></div>
    @endif
    <div class="row">
        @foreach ($kartu as [$label, $angka, $ikon, $warna, $filter])
            <div class="col-6 col-md-4 col-lg mb-3">
                <a class="card mb-0 h-100 text-decoration-none" href="{{ route('hr.attendance.daily', $filter ? ['status' => $filter] : []) }}">
                    <div class="card-body tw-stat">
                        <div class="ikon {{ $warna }}"><i class="fas {{ $ikon }}"></i></div>
                        <div><div class="angka">{{ $angka }}</div><div class="ket">{{ $label }}</div></div>
                    </div>
                </a>
            </div>
        @endforeach
    </div>

    <div class="row">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header">
                    <h4>Absen masuk terbaru &middot; {{ $hari['tanggal']->translatedFormat('l, d F Y') }}</h4>
                    <div class="card-header-action"><a href="{{ route('hr.attendance.daily') }}" class="btn btn-primary btn-sm">Lihat semua</a></div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-striped mb-0 tw-table">
                            <thead><tr><th>Nama</th><th>Masuk</th><th>Pulang</th><th>Status</th><th>Cara</th></tr></thead>
                            <tbody>
                            @forelse ($terbaru as $x)
                                <tr>
                                    <td><a href="{{ route('hr.attendance.employee', $x['user']->id) }}">{{ $x['user']->name }}</a></td>
                                    <td>{{ $x['masuk'] }}</td><td>{{ $x['pulang'] ?? '–' }}</td>
                                    <td><span class="badge badge-kode-{{ $x['kode'] }}">{{ $x['label'] }}</span></td>
                                    <td>{{ $x['cara'] }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted py-4">Belum ada yang absen hari ini.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h4>Menunggu persetujuan</h4></div>
                <div class="card-body">
                    @foreach ([['Izin', $pending['izin'], 'hr.permissions.index', 'fa-user-check'], ['Cuti', $pending['cuti'], 'hr.leaves.index', 'fa-umbrella-beach'], ['Lembur', $pending['lembur'], 'hr.overtimes.index', 'fa-business-time']] as [$l, $n, $rt, $ik])
                        <a href="{{ route($rt, ['status' => 'pending']) }}" class="d-flex justify-content-between align-items-center py-2 border-bottom text-decoration-none">
                            <span><i class="fas {{ $ik }} mr-2 text-muted"></i>{{ $l }}</span>
                            <span class="badge {{ $n ? 'badge-warning' : 'badge-light' }}">{{ $n }}</span>
                        </a>
                    @endforeach
                    @if ($izinTerbaru->isNotEmpty())
                        <div class="mt-3 small text-muted">Izin terdekat:</div>
                        @foreach ($izinTerbaru as $p)
                            <a href="{{ route('hr.permissions.show', $p->id) }}" class="d-block small py-1">
                                {{ $p->user?->name ?? '-' }} &middot; {{ $p->type_label }} &middot; {{ $p->date_permission?->format('d/m/Y') }}
                            </a>
                        @endforeach
                    @endif
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h4>Belum absen</h4></div>
                <div class="card-body">
                    @forelse ($belum as $x)
                        <span class="badge badge-light mb-1">{{ $x['user']->name }}</span>
                    @empty
                        <span class="text-muted">Semua karyawan sudah tercatat hari ini.</span>
                    @endforelse
                    @if ($r['belum'] + $r['tidak_hadir'] > 12)
                        <div class="mt-2"><a href="{{ route('hr.attendance.daily', ['status' => 'belum']) }}">dan {{ $r['belum'] + $r['tidak_hadir'] - 12 }} lainnya</a></div>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
