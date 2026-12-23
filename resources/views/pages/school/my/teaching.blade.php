@extends('layouts.tenant')
@section('title', 'Mengajar')
@section('main')
    @php $warna = ['terlaksana' => 'success', 'diganti' => 'info', 'kosong' => 'secondary']; @endphp
    <div class="card">
        <div class="card-body pb-2">
            <form class="form-row align-items-center" method="GET">
                <div class="col-md-3 mb-2"><input type="date" name="tanggal" class="form-control" value="{{ $tgl }}" onchange="this.form.submit()"></div>
                <div class="col-md-9 mb-2 small text-muted">{{ \Carbon\Carbon::parse($tgl)->translatedFormat('l, d F Y') }}{{ $tgl === $hariIni ? ' (hari ini)' : '' }}.
                    Pertemuan yang belum tiba tidak bisa dibuka; lebih dari 7 hari ke belakang hanya bisa diubah admin.</div>
            </form>
        </div>
    </div>
    @if ($pesan)<div class="alert alert-warning">{{ $pesan }}</div>@endif

    <div class="card">
        <div class="card-header"><h4>Jadwal mengajar</h4></div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>Jam</th><th>Kelas</th><th>Mapel</th><th>Ruang</th><th>Pertemuan</th><th style="min-width:320px"></th></tr></thead>
                    <tbody>
                    @forelse ($items as $j)
                        <tr>
                            <td>{{ $j['time'] }}@if ($j['period'])<div class="small text-muted">jam {{ $j['period'] }}</div>@endif</td>
                            <td class="font-weight-bold">{{ $j['class']['name'] ?? '' }}</td><td>{{ $j['subject'] }}</td><td class="small">{{ $j['room'] }}</td>
                            <td>
                                @if ($j['session'])
                                    <span class="badge badge-{{ $warna[$j['session']['status']] ?? 'light' }}">{{ $j['session']['status'] }}</span>
                                    <div class="small text-muted wrap">{{ $j['session']['topic'] ?: ($j['session']['status'] !== 'kosong' ? 'jurnal belum diisi' : '') }}</div>
                                @else
                                    <span class="text-muted small">belum dibuka</span>
                                @endif
                            </td>
                            <td class="text-right">
                                @if ($j['session'] && $j['session']['status'] !== 'kosong')
                                    <a href="{{ route('school.web.my.teaching.show', $j['session']['id']) }}" class="btn btn-sm btn-primary">Daftar hadir &amp; jurnal</a>
                                @elseif ($tgl <= $hariIni)
                                    <form method="POST" action="{{ route('school.web.my.teaching.open') }}" class="d-inline">@csrf
                                        <input type="hidden" name="schedule_id" value="{{ $j['schedule_id'] }}"><input type="hidden" name="date" value="{{ $tgl }}">
                                        <button class="btn btn-sm btn-primary">Buka pertemuan</button></form>
                                    @unless ($j['session'])
                                        <form method="POST" action="{{ route('school.web.my.teaching.empty') }}" class="d-inline-flex ml-1">@csrf
                                            <input type="hidden" name="schedule_id" value="{{ $j['schedule_id'] }}"><input type="hidden" name="date" value="{{ $tgl }}">
                                            <input type="text" name="reason" class="form-control form-control-sm mr-1" maxlength="2000" required placeholder="Alasan kosong" style="width:130px">
                                            <button class="btn btn-sm btn-outline-secondary">Kosong</button></form>
                                    @endunless
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">Tidak ada jadwal mengajar pada tanggal ini (atau hari libur).</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @if ($lain->isNotEmpty() && $tgl <= $hariIni)
        <div class="card" style="max-width:820px">
            <div class="card-header"><h4>Menggantikan guru lain</h4></div>
            <form method="POST" action="{{ route('school.web.my.teaching.open') }}" class="card-body form-row">
                @csrf
                <input type="hidden" name="date" value="{{ $tgl }}"><input type="hidden" name="substitute" value="1">
                <div class="col-md-9 mb-2"><select name="schedule_id" class="form-control">
                    @foreach ($lain as $j)<option value="{{ $j->id }}">{{ substr($j->start_time, 0, 5) }} · {{ $j->schoolClass?->name }} · {{ $j->subject?->name }} ({{ $j->teacher?->name }})</option>@endforeach
                </select></div>
                <div class="col-md-3 mb-2"><button class="btn btn-outline-primary btn-block">Buka sebagai pengganti</button></div>
            </form>
        </div>
    @endif

    <div class="card">
        <div class="card-header"><h4>Pertemuan 14 hari terakhir</h4></div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>Tanggal</th><th>Jam</th><th>Kelas</th><th>Mapel</th><th>Status</th><th>Materi</th><th>Hadir</th><th>Tidak hadir</th></tr></thead>
                    <tbody>
                    @forelse ($riwayat as $r)
                        <tr>
                            <td><a href="{{ route('school.web.my.teaching.show', $r['id']) }}">{{ \Carbon\Carbon::parse($r['date'])->format('d/m/Y') }}</a></td>
                            <td class="small">{{ $r['time'] }}</td><td>{{ $r['class'] }}</td><td>{{ $r['subject'] }}</td>
                            <td><span class="badge badge-{{ $warna[$r['status']] ?? 'light' }}">{{ $r['status'] }}</span>{{ $r['taught_by'] && $r['status'] === 'diganti' ? ' ' . $r['taught_by'] : '' }}</td>
                            <td class="wrap small">{{ $r['topic'] }}</td><td>{{ $r['present'] }}</td><td>{{ $r['absent'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">Belum ada pertemuan.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
