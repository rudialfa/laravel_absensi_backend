@extends('layouts.tenant')
@section('title', 'Absen Saya')
@section('main')
    @php
        $warnaIzin = ['menunggu' => 'warning', 'disetujui' => 'success', 'ditolak' => 'danger', 'dibatalkan' => 'light'];
        $a = $today['attendance'] ?? null;
    @endphp
    <div class="row">
        <div class="col-md-5 mb-3">
            <div class="card mb-0 h-100"><div class="card-body tw-stat">
                <div class="ikon bg-primary"><i class="fas fa-user-clock"></i></div>
                <div>
                    @if ($a)
                        <div class="angka">@include('pages.school.attendance._badge', ['st' => $a['status']])</div>
                        <div class="ket">Hari ini · masuk {{ $a['check_in'] ?? '–' }} · pulang {{ $a['check_out'] ?? '–' }}{{ $a['late_minutes'] ? ' · terlambat ' . $a['late_minutes'] . ' menit' : '' }}</div>
                    @else
                        <div class="angka" style="font-size:1rem">Belum ada absen hari ini</div><div class="ket">{{ $today['note'] ?? '' }}</div>
                    @endif
                </div>
            </div></div>
        </div>
        <div class="col-md-7 mb-3">
            <div class="card mb-0 h-100"><div class="card-body">
                <form class="form-inline mb-2" method="GET"><label class="mr-2">Bulan</label>
                    <input type="month" name="bulan" class="form-control form-control-sm" value="{{ $bulan }}" max="{{ substr($hariIni, 0, 7) }}" onchange="this.form.submit()"></form>
                @foreach (($rekap['summary'] ?? []) as $st => $n)
                    @if ($st !== 'total_late_minutes')<span class="mr-2">@include('pages.school.attendance._badge', ['st' => $st]) {{ $n }}</span>@endif
                @endforeach
                <div class="small text-muted mt-1">Total terlambat {{ $rekap['summary']['total_late_minutes'] ?? 0 }} menit.</div>
            </div></div>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header"><h4>Absen {{ \Carbon\Carbon::parse($bulan . '-01')->translatedFormat('F Y') }}</h4></div>
                <div class="card-body p-0">
                    <table class="table table-striped table-sm mb-0">
                        <thead><tr><th>Tanggal</th><th>Status</th><th>Masuk</th><th>Pulang</th><th>Ket.</th></tr></thead>
                        <tbody>
                        @forelse (($rekap['days'] ?? []) as $d)
                            <tr><td>{{ \Carbon\Carbon::parse($d['date'])->translatedFormat('D, d/m') }}</td><td>@include('pages.school.attendance._badge', ['st' => $d['status']])</td>
                                <td>{{ $d['check_in'] }}</td><td>{{ $d['check_out'] }}</td><td class="small">{{ $d['notes'] }}</td></tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-3">Belum ada catatan absen.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header"><h4>Ajukan izin</h4></div>
                <form method="POST" action="{{ route('school.web.my.attendance.leave') }}" enctype="multipart/form-data">
                    @csrf
                    <div class="card-body form-row">
                        <div class="col-md-4 mb-2"><select name="type" class="form-control">@foreach ($jenis as $j)<option value="{{ $j }}" @selected(old('type') === $j)>{{ ucfirst($j) }}</option>@endforeach</select></div>
                        <div class="col-md-4 mb-2"><input type="date" name="start_date" class="form-control" required value="{{ old('start_date', $hariIni) }}"></div>
                        <div class="col-md-4 mb-2"><input type="date" name="end_date" class="form-control" value="{{ old('end_date') }}"></div>
                        <div class="col-12 mb-2"><input type="text" name="reason" class="form-control" maxlength="1000" required placeholder="Alasan" value="{{ old('reason') }}"></div>
                        <div class="col-12"><input type="file" name="attachment" class="form-control-file" accept=".jpg,.jpeg,.png,.pdf"><small class="text-muted">Lampiran opsional (surat dokter / surat tugas), maks. 2 MB.</small></div>
                    </div>
                    <div class="card-footer text-right"><button class="btn btn-primary">Kirim izin</button></div>
                </form>
            </div>
            <div class="card">
                <div class="card-header"><h4>Izin saya</h4></div>
                <div class="card-body p-0">
                    <table class="table table-striped table-sm mb-0">
                        <thead><tr><th>Jenis</th><th>Tanggal</th><th>Status</th><th></th></tr></thead>
                        <tbody>
                        @forelse ($izin as $i)
                            <tr>
                                <td>{{ ucfirst($i['type']) }}<div class="small text-muted wrap">{{ $i['reason'] }}</div></td>
                                <td class="small">{{ \Carbon\Carbon::parse($i['start_date'])->format('d/m') }}{{ $i['end_date'] !== $i['start_date'] ? ' – ' . \Carbon\Carbon::parse($i['end_date'])->format('d/m/Y') : '/' . \Carbon\Carbon::parse($i['start_date'])->format('Y') }}</td>
                                <td><span class="badge badge-{{ $warnaIzin[$i['status']] ?? 'light' }}">{{ $i['status'] }}</span>
                                    @if ($i['decision_note'])<div class="small text-muted">"{{ $i['decision_note'] }}"</div>@endif</td>
                                <td class="text-right">@if (in_array($i['status'], ['menunggu', 'disetujui'], true))
                                    <form method="POST" action="{{ route('school.web.my.attendance.leave.cancel', $i['id']) }}" onsubmit="return confirm('Batalkan izin ini?')">@csrf<button class="btn btn-sm btn-link text-danger p-0">Batalkan</button></form>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted py-3">Belum ada izin.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
