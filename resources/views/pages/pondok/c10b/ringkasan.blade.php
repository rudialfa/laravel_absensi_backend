{{-- C10b: ringkasan hari ini ustadz (sama dengan beranda aplikasi HP ustadz) --}}
@extends('layouts.tenant')
@section('title', 'Ringkasan Hari Ini')
@php
    $ab = (array) ($d['absensi_hari_ini']['santri'] ?? []);
    $saya = $d['absensi_hari_ini']['saya'] ?? null;
    $sh = $d['jadwal_sholat'] ?? null;
    $jd = (array) ($d['jadwal_hari_ini'] ?? []);
    $mt = (array) ($d['mutabaah_hari_ini'] ?? []);
    $iz = (array) ($d['izin_pending'] ?? []);
    $ct = (array) ($d['catatan_terbaru'] ?? []);
    $rb = (array) ($d['ringkasan_bulanan'] ?? []);
    $jam = fn ($v) => $v ? substr((string) $v, 0, 5) : '–';
    $tgl = fn ($v) => $v ? \Illuminate\Support\Carbon::parse((string) $v)->timezone(config('app.timezone'))->format('d/m/Y') : '';
    $nama = ['fajr' => 'Subuh', 'dzuhur' => 'Dzuhur', 'ashar' => 'Ashar', 'maghrib' => 'Maghrib', 'isya' => 'Isya'];
@endphp
@section('main')
    <div class="row">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header"><h4>Santri hari ini · {{ now()->translatedFormat('l, d F Y') }}</h4><div class="card-header-action"><a href="{{ route('pondok.web.attendance.index') }}" class="btn btn-sm btn-light">Absensi</a></div></div>
                <div class="card-body"><div class="row text-center">
                    @foreach (['total' => 'Santri', 'hadir' => 'Hadir', 'telat' => 'Terlambat', 'izin' => 'Izin', 'absent' => 'Belum / tidak hadir'] as $k => $v)
                        <div class="col"><div class="h4 mb-0">{{ $ab[$k] ?? 0 }}</div><div class="small text-muted">{{ $v }}</div></div>
                    @endforeach
                    <div class="col"><div class="h4 mb-0">{{ $ab['persen_hadir'] ?? 0 }}%</div><div class="small text-muted">Kehadiran</div></div>
                </div></div>
            </div>
            <div class="row">
                <div class="col-md-6">
                    <div class="card"><div class="card-header"><h4>Mutaba'ah hari ini</h4><div class="card-header-action"><a href="{{ route('pondok.web.mutabaah.index') }}" class="btn btn-sm btn-light">Buka</a></div></div>
                        <div class="card-body small">
                            <div>{{ $mt['total_sesi'] ?? 0 }} sesi · {{ $mt['santri_ngaji'] ?? 0 }} santri · sudah paraf {{ $mt['sudah_paraf'] ?? 0 }} · belum {{ $mt['belum_paraf'] ?? 0 }}</div>
                            @if (! empty($mt['distribusi_nilai']))<div class="mt-1">@foreach ($mt['distribusi_nilai'] as $n => $j)<span class="badge badge-light mr-1">{{ $n }}: {{ $j }}</span>@endforeach</div>@endif
                            @if (! empty($mt['antrian_paraf']))
                                <div class="font-weight-bold mt-2">Antrean paraf</div>
                                @foreach ($mt['antrian_paraf'] as $a)<div>{{ $a['santri']['name'] ?? '' }} · {{ ucfirst((string) ($a['kitab'] ?? '')) }} {{ $a['jilid'] ?? '' }} hal. {{ $a['halaman'] ?? '' }} ({{ $a['keterangan'] ?? '' }})</div>@endforeach
                            @endif
                        </div></div>
                </div>
                <div class="col-md-6">
                    <div class="card"><div class="card-header"><h4>Izin menunggu ({{ $iz['total'] ?? 0 }})</h4><div class="card-header-action"><a href="{{ route('pondok.web.permissions.index') }}" class="btn btn-sm btn-light">Buka</a></div></div>
                        <div class="card-body small">
                            @forelse ($iz['list'] ?? [] as $p)<div>{{ $tgl($p['date_permission'] ?? null) }} · <b>{{ $p['santri']['name'] ?? '' }}</b> · {{ \Illuminate\Support\Str::limit((string) ($p['reason'] ?? ''), 60) }}</div>
                            @empty<div class="text-muted">Tidak ada izin menunggu.</div>@endforelse
                        </div></div>
                </div>
            </div>
            <div class="card"><div class="card-header"><h4>{{ $rb['periode'] ?? 'Bulan ini' }}</h4></div><div class="card-body">
                <div class="row text-center mb-3">
                    <div class="col"><div class="h5 mb-0">{{ $rb['total_hadir'] ?? 0 }}</div><div class="small text-muted">Kehadiran santri</div></div>
                    <div class="col"><div class="h5 mb-0">{{ $rb['rata_hadir_harian'] ?? 0 }}</div><div class="small text-muted">Rata-rata hadir / hari</div></div>
                    <div class="col"><div class="h5 mb-0">{{ $rb['total_mutabaah'] ?? 0 }}</div><div class="small text-muted">Sesi ngaji</div></div>
                </div>
                <div class="row small">
                    <div class="col-md-6"><b>Nilai A terbanyak</b>@forelse ($rb['santri_terbaik'] ?? [] as $x)<div>{{ $x['santri']['name'] ?? '' }} · {{ $x['nilai_bagus'] ?? 0 }}×</div>@empty<div class="text-muted">–</div>@endforelse</div>
                    <div class="col-md-6"><b>Izin terbanyak</b>@forelse ($rb['top_izin'] ?? [] as $x)<div>{{ $x['santri']['name'] ?? '' }} · {{ $x['total_izin'] ?? 0 }}×</div>@empty<div class="text-muted">–</div>@endforelse</div>
                </div>
            </div></div>
        </div>
        <div class="col-lg-4">
            <div class="card"><div class="card-header"><h4>Absen saya</h4></div><div class="card-body small">
                @if ($saya)Masuk {{ $jam($saya['time_in'] ?? null) }} · Pulang {{ $jam($saya['time_out'] ?? null) }}@else<span class="text-muted">Belum absen hari ini (absen ustadz lewat aplikasi HP).</span>@endif
            </div></div>
            @if ($sh)
                <div class="card"><div class="card-header"><h4>Jadwal sholat</h4><div class="card-header-action"><a href="{{ route('pondok.web.sholat') }}" class="btn btn-sm btn-light">Sebulan</a></div></div><div class="card-body p-0"><table class="table table-sm mb-0">
                    @foreach ($nama as $k => $v)<tr class="{{ ($sh['berikutnya']['nama'] ?? '') === $v ? 'table-primary font-weight-bold' : '' }}"><td>{{ $v }}</td><td class="text-right">{{ $jam($sh[$k] ?? null) }}</td></tr>@endforeach
                </table></div></div>
            @endif
            <div class="card"><div class="card-header"><h4>Jadwal hari ini</h4></div><div class="card-body small">
                @forelse ($jd['list'] ?? [] as $j)<div><a href="{{ route('pondok.web.schedules.show', $j['id']) }}">{{ substr((string) ($j['start_datetime'] ?? ''), 11, 5) }} · {{ $j['title'] ?? '' }}</a></div>
                @empty<div class="text-muted">Tidak ada jadwal hari ini.</div>@endforelse
            </div></div>
            <div class="card"><div class="card-header"><h4>Catatan terbaru</h4></div><div class="card-body small">
                @forelse ($ct['list'] ?? [] as $n)<div><b>{{ $n['penerima']['name'] ?? '' }}</b> · {{ $n['title'] ?? '' }}</div>
                @empty<div class="text-muted">Belum ada catatan.</div>@endforelse
            </div></div>
        </div>
    </div>
@endsection
