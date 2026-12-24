@extends('layouts.tenant')
@section('title', 'Dashboard Pondok')
@php $r = $hari['ringkas']; @endphp
@section('main')
    <p class="text-muted">{{ $c->name }} &middot; {{ now()->translatedFormat('l, d F Y') }}@if ($hari['libur']) &middot; <span class="badge badge-kode-libur">Libur: {{ $hari['libur'] }}</span>@endif</p>
    <div class="row">
        @foreach ([['Hadir', $r['hadir'], 'bg-success', 'fa-user-check', ['status' => 'hadir']], ['Terlambat', $r['terlambat'], 'bg-warning', 'fa-user-clock', ['status' => 'terlambat']],
            ['Izin', $r['izin'], 'bg-info', 'fa-user-tag', ['status' => 'izin']], ['Belum absen', $r['belum'] + $r['tidak_hadir'], 'bg-secondary', 'fa-user-times', ['status' => 'belum']]] as [$ket, $n, $bg, $ik, $q])
            <div class="col-6 col-lg-3 mb-3">
                <a href="{{ route('pondok.web.attendance.index', $q) }}" class="card mb-0 h-100 text-decoration-none"><div class="card-body tw-stat">
                    <div class="ikon {{ $bg }}"><i class="fas {{ $ik }}"></i></div><div><div class="angka">{{ $n }}</div><div class="ket">{{ $ket }} hari ini</div></div>
                </div></a>
            </div>
        @endforeach
    </div>
    <div class="row">
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header"><h4>Izin santri menunggu ({{ $izinTotal }})</h4>
                    <div class="card-header-action"><a href="{{ route('pondok.web.permissions.index') }}" class="btn btn-sm btn-outline-primary">Buka</a></div></div>
                <div class="card-body p-0">
                    <table class="table table-sm mb-0">
                        @forelse ($izin as $p)
                            <tr><td>{{ $p->user?->name }}<div class="small text-muted">{{ $p->user?->department }}</div></td>
                                <td class="small">{{ \Carbon\Carbon::parse($p->date_permission)->format('d/m/Y') }}</td><td class="small wrap">{{ \Illuminate\Support\Str::limit($p->reason, 60) }}</td></tr>
                        @empty
                            <tr><td class="text-center text-muted py-3">Tidak ada izin yang menunggu.</td></tr>
                        @endforelse
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header"><h4>Mutaba'ah hari ini</h4>
                    <div class="card-header-action"><a href="{{ route('pondok.web.mutabaah.create') }}" class="btn btn-sm btn-primary">Catat ngaji</a></div></div>
                <div class="card-body">
                    <p class="mb-1">{{ $ngaji['sesi'] }} sesi tercatat dari {{ $ngaji['santri'] }} santri.</p>
                    <p class="mb-0">@if ($ngaji['belum_paraf'])<a href="{{ route('pondok.web.mutabaah.index', ['belum_paraf' => 1]) }}">{{ $ngaji['belum_paraf'] }} belum diparaf</a>@else Semua sudah diparaf.@endif</p>
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h4>Absen saya hari ini</h4>
                    @if (\Illuminate\Support\Facades\Route::has('pondok.web.absen.self')) {{-- C10c --}}
                        <div class="card-header-action"><a href="{{ route('pondok.web.absen.self') }}" class="btn btn-sm btn-primary"><i class="fas fa-camera"></i> Absen lewat web</a></div>
                    @endif
                </div>
                <div class="card-body">
                    @if ($saya && $saya->time_in)
                        Masuk {{ substr((string) $saya->time_in, 0, 5) }}{{ $saya->late_minutes ? ' (terlambat ' . $saya->late_minutes . ' menit)' : '' }} &middot; pulang {{ $saya->time_out ? substr((string) $saya->time_out, 0, 5) : '–' }}
                    @else
                        <span class="text-muted">Belum absen. Absen masuk / pulang ustadz lewat aplikasi HP (memakai lokasi).</span>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
