{{-- C7: beranda web karyawan --}}
@extends('layouts.tenant')
@section('title', 'Beranda')
@php
    $d = (array) ($status['data'] ?? []);
    $jam = fn ($v) => $v ? substr((string) $v, 0, 5) : '–';
    $sh = (array) ($shift['shift'] ?? []);
    $label = ['on_time' => 'Tepat waktu', 'late' => 'Terlambat', 'absent' => 'Tanpa keterangan', 'overtime' => 'Lembur', 'guest' => 'Tamu'];
    $tgl = fn ($v) => $v ? \Illuminate\Support\Carbon::parse((string) $v)->translatedFormat('D, d M') : '–';
@endphp
@section('main')
    <div class="row">
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h4>Hari ini · {{ now()->translatedFormat('l, d F Y') }}</h4></div>
                <div class="card-body">
                    <div class="d-flex justify-content-around text-center mb-3">
                        <div><div class="small text-muted">Masuk</div><div class="h4 mb-0">{{ $jam($d['time_in'] ?? null) }}</div></div>
                        <div><div class="small text-muted">Pulang</div><div class="h4 mb-0">{{ $jam($d['time_out'] ?? null) }}</div></div>
                    </div>
                    <div class="text-center small mb-3">
                        @if (! empty($d['time_in']))
                            <span class="badge badge-{{ ($d['status'] ?? '') === 'late' ? 'warning' : 'success' }}">{{ $label[$d['status'] ?? ''] ?? ($d['status'] ?? '') }}@if ((int) ($d['late_minutes'] ?? 0) > 0) {{ (int) $d['late_minutes'] }} menit @endif</span>
                        @else
                            <span class="badge badge-light">Belum absen</span>
                        @endif
                        @if (! empty($status['is_dinas_luar']))<span class="badge badge-info">Dinas luar</span>@endif
                    </div>
                    <div class="small text-muted text-center mb-3">Shift: <b>{{ $sh['name'] ?? 'Jam kantor' }}</b> {{ isset($sh['start_time']) ? $jam($sh['start_time']) . ' – ' . $jam($sh['end_time'] ?? null) : '' }}</div>
                    @if ($bolehWeb)
                        @if (empty($status['checked_out']))
                            <a href="{{ route('karyawan.absen') }}" class="btn btn-primary btn-lg btn-block"><i class="fas fa-camera"></i> {{ empty($status['checked_in']) ? 'Absen masuk' : 'Absen pulang' }}</a>
                        @else
                            <div class="alert alert-light text-center mb-0">Absen hari ini sudah lengkap.</div>
                        @endif
                    @else
                        <div class="alert alert-light small mb-0"><i class="fas fa-mobile-alt"></i> Absen masuk / pulang lewat <b>aplikasi HP</b>. Absen lewat web belum dinyalakan HR untuk akun Anda.</div>
                    @endif
                </div>
            </div>
            @if (\Illuminate\Support\Facades\Route::has('karyawan.izin'))
                {{-- C8: pintasan pengajuan & laporan kerja --}}
                <div class="card">
                    <div class="card-header"><h4>Pengajuan & laporan</h4></div>
                    <div class="card-body">
                        <a href="{{ route('karyawan.harian') }}" class="btn btn-outline-primary btn-block"><i class="fas fa-clipboard-check"></i> Laporan harian</a>
                        <div class="d-flex mt-2">
                            <a href="{{ route('karyawan.izin') }}" class="btn btn-light flex-fill mr-1"><i class="fas fa-user-clock"></i> Izin</a>
                            <a href="{{ route('karyawan.cuti') }}" class="btn btn-light flex-fill mr-1"><i class="fas fa-umbrella-beach"></i> Cuti</a>
                            <a href="{{ route('karyawan.lembur') }}" class="btn btn-light flex-fill"><i class="fas fa-business-time"></i> Lembur</a>
                        </div>
                        <a href="{{ route('karyawan.bulanan') }}" class="btn btn-light btn-block mt-2"><i class="fas fa-file-alt"></i> Laporan bulanan</a>
                    </div>
                </div>
            @endif
        </div>
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header"><h4>{{ $bulan['period']['label'] ?? 'Bulan ini' }}</h4></div>
                <div class="card-body">
                    <div class="row text-center">
                        @foreach (['hadir', 'terlambat', 'izin', 'cuti', 'alpha', 'dinas_luar'] as $k)
                            <div class="col-4 col-md-2 mb-2"><div class="h5 mb-0">{{ $bulan[$k]['count'] ?? 0 }}</div><div class="small text-muted">{{ $bulan[$k]['label'] ?? $k }}</div></div>
                        @endforeach
                    </div>
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h4>Absen terakhir</h4><div class="card-header-action"><a href="{{ route('karyawan.history') }}" class="btn btn-sm btn-light">Semua</a></div></div>
                <div class="card-body p-0"><table class="table table-sm mb-0">
                    @forelse ($riwayat as $a)
                        <tr><td>{{ $tgl($a['date'] ?? null) }}</td><td>{{ $jam($a['time_in'] ?? null) }} – {{ $jam($a['time_out'] ?? null) }}</td><td class="small">{{ $label[$a['status'] ?? ''] ?? ($a['status'] ?? '') }}</td></tr>
                    @empty
                        <tr><td class="text-center text-muted py-3">Belum ada absen.</td></tr>
                    @endforelse
                </table></div>
            </div>
            @if ($libur)
                <div class="card"><div class="card-header"><h4>Libur berikutnya</h4></div><div class="card-body small">
                    @foreach ($libur as $l)<div><b>{{ $l['name'] ?? '' }}</b> · {{ $tgl($l['start_date'] ?? null) }}@if (($l['end_date'] ?? null) && $l['end_date'] !== ($l['start_date'] ?? null)) – {{ $tgl($l['end_date']) }}@endif</div>@endforeach
                </div></div>
            @endif
        </div>
    </div>
@endsection
