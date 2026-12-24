{{-- C10: beranda web santri (data dari API dashboard santri, sama dengan aplikasi HP) --}}
@extends('layouts.tenant')
@section('title', 'Beranda')
@php
    $a = (array) ($d['absensi_hari_ini'] ?? []);
    $st = (array) ($d['statistik_bulan_ini'] ?? []);
    $lh = (array) ($d['laporan_harian'] ?? []);
    $mt = (array) ($d['mutabaah_hari_ini'] ?? []);
    $ng = $d['progress_ngaji'] ?? null;
    $sk = $d['skor_bulan_ini'] ?? null;
    $sh = $d['prayers_today'] ?? null;
    $jam = fn ($v) => $v ? substr((string) $v, 0, 5) : '–';
    $label = ['on_time' => 'Tepat waktu', 'late' => 'Terlambat', 'absent' => 'Tidak hadir'];
    $nama = ['fajr' => 'Subuh', 'dzuhur' => 'Dzuhur', 'ashar' => 'Ashar', 'maghrib' => 'Maghrib', 'isya' => 'Isya'];
@endphp
@section('main')
    <div class="row">
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h4>Hari ini · {{ now()->translatedFormat('l, d F Y') }}</h4></div>
                <div class="card-body">
                    <div class="d-flex justify-content-around text-center mb-3">
                        <div><div class="small text-muted">Masuk</div><div class="h4 mb-0">{{ $jam($a['time_in'] ?? null) }}</div></div>
                        <div><div class="small text-muted">Pulang</div><div class="h4 mb-0">{{ $jam($a['time_out'] ?? null) }}</div></div>
                    </div>
                    <div class="text-center mb-3">
                        @if (! empty($a['time_in']))<span class="badge badge-{{ ($a['status'] ?? '') === 'late' ? 'warning' : 'success' }}">{{ $label[$a['status'] ?? ''] ?? ($a['status'] ?? '') }}</span>@else<span class="badge badge-light">Belum absen</span>@endif
                    </div>
                    <div class="alert alert-light small mb-0"><i class="fas fa-mobile-alt"></i> Absen masuk / pulang santri memakai <b>aplikasi HP</b> (verifikasi wajah).</div>
                </div>
            </div>
            @if ($sh)
                <div class="card"><div class="card-header"><h4>Jadwal sholat</h4></div><div class="card-body p-0"><table class="table table-sm mb-0">
                    @foreach ($nama as $k => $v)<tr class="{{ ($sh['berikutnya'] ?? '') === $k ? 'table-primary font-weight-bold' : '' }}"><td>{{ $v }}</td><td class="text-right">{{ $sh[$k] ?? '–' }}</td></tr>@endforeach
                </table></div></div>
            @endif
        </div>
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header"><h4>{{ $st['label'] ?? 'Bulan ini' }}</h4></div>
                <div class="card-body"><div class="row text-center">
                    @foreach (['hadir' => 'Hadir', 'terlambat' => 'Terlambat', 'alpha' => 'Tidak hadir', 'izin_pending' => 'Izin menunggu'] as $k => $v)
                        <div class="col-3"><div class="h5 mb-0">{{ $st[$k] ?? 0 }}</div><div class="small text-muted">{{ $v }}</div></div>
                    @endforeach
                </div></div>
            </div>
            <div class="row">
                <div class="col-md-6">
                    <div class="card"><div class="card-header"><h4>Laporan harian</h4></div><div class="card-body small">
                        <div>Target pagi: <b>{{ ! empty($lh['submitted_morning']) ? 'sudah' : 'belum' }}</b></div>
                        <div class="mb-2">Pencapaian sore: <b>{{ ! empty($lh['submitted_evening']) ? 'sudah' : 'belum' }}</b></div>
                        <a href="{{ route('santri.web.harian') }}" class="btn btn-sm btn-outline-primary">Buka laporan harian</a>
                    </div></div>
                </div>
                <div class="col-md-6">
                    <div class="card"><div class="card-header"><h4>Ngaji</h4></div><div class="card-body small">
                        @if ($ng)
                            <div><b>{{ ucfirst($ng['kitab'] ?? '') }} jilid {{ $ng['jilid'] ?? '' }}</b> · {{ $ng['halaman_terakhir'] ?? '' }} ({{ $ng['keterangan'] ?? '' }})</div>
                            <div class="text-muted mb-2">Berikutnya halaman {{ $ng['halaman_berikutnya'] ?? '' }}</div>
                        @else
                            <div class="text-muted mb-2">Belum ada catatan ngaji.</div>
                        @endif
                        <div class="mb-2">Hari ini: {{ $mt['total_sesi'] ?? 0 }} sesi</div>
                        <a href="{{ route('santri.web.ngaji') }}" class="btn btn-sm btn-outline-primary">Mutaba'ah</a>
                    </div></div>
                </div>
            </div>
            @if ($sk)
                <div class="card"><div class="card-body d-flex justify-content-between align-items-center"><span>Nilai bulan ini</span><span class="h4 mb-0">{{ $sk['final_score'] ?? 0 }}</span></div></div>
            @endif
            @if ($jadwalHariIni)
                <div class="card"><div class="card-header"><h4>Jadwal hari ini</h4></div><div class="list-group list-group-flush">
                    @foreach ($jadwalHariIni as $j)<a href="{{ route('santri.web.jadwal.show', $j['id']) }}" class="list-group-item list-group-item-action">{{ substr((string) ($j['start_datetime'] ?? ''), 11, 5) }} · {{ $j['title'] ?? '' }}</a>@endforeach
                </div></div>
            @endif
        </div>
    </div>
@endsection
