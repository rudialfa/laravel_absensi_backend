@extends('layouts.tenant')
@section('title', 'Kehadiran ' . $k->name)
@section('header-action')
    <a href="{{ route('school.web.activities.show', $k->id) }}" class="btn btn-outline-secondary">&laquo; {{ $k->name }}</a>
@endsection
@section('main')
    @php
        $C = \App\Http\Controllers\Web\School\ActivityController::class;
        $warna = ['hadir' => 'success', 'terlambat' => 'warning', 'izin' => 'info', 'sakit' => 'primary', 'alpa' => 'danger'];
    @endphp
    <div class="card">
        <div class="card-body pb-2">
            <form class="form-row" method="GET">
                <div class="col-md-3 mb-2"><input type="date" name="tanggal" class="form-control" value="{{ $tanggal }}" max="{{ $hariIni }}" onchange="this.form.submit()"></div>
                @if ($sesi->count() > 1)
                    <div class="col-md-3 mb-2"><select name="jadwal" class="form-control" onchange="this.form.submit()">
                        @foreach ($sesi as $s)<option value="{{ $s->id }}" @selected($j?->id === $s->id)>{{ substr($s->start_time, 0, 5) }}–{{ substr($s->end_time, 0, 5) }}</option>@endforeach</select></div>
                @endif
            </form>
        </div>
    </div>
    @if (! $j)
        <div class="card"><div class="card-body text-center text-muted py-5">Tidak ada jadwal {{ $k->name }} pada {{ \Carbon\Carbon::parse($tanggal)->translatedFormat('l, d/m/Y') }}.</div></div>
    @else
        @php
            $milikPeserta = $hadir->only($peserta->pluck('id')->all());
            $rekap = $milikPeserta->countBy('status');
        @endphp
        <p>Sesi {{ substr($j->start_time, 0, 5) }}–{{ substr($j->end_time, 0, 5) }} &middot; {{ $peserta->count() }} peserta &middot;
            @foreach ($C::STATUS as $kk => $v)<span class="badge badge-{{ $warna[$kk] }}">{{ $v }} {{ $rekap[$kk] ?? 0 }}</span> @endforeach
            <span class="badge badge-light">belum {{ $peserta->count() - $milikPeserta->count() }}</span></p>
        <form method="POST" action="{{ route('school.web.activities.attendance.save', $k->id) }}">
            @csrf @method('PUT')
            <input type="hidden" name="tanggal" value="{{ $tanggal }}"><input type="hidden" name="jadwal" value="{{ $j->id }}">
            <div class="card">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped table-sm mb-0 tw-table">
                            <thead><tr><th>NIS</th><th>Nama</th><th>Kelas</th><th>Tap</th><th>Status</th>@if ($ubah)<th>Catatan</th>@endif</tr></thead>
                            <tbody>
                            @forelse ($peserta as $s)
                                @php $a = $hadir->get($s->id); @endphp
                                <tr>
                                    <td>{{ $s->nis }}</td><td>{{ $s->name }}</td><td>{{ $s->currentClass?->name }}</td>
                                    <td class="small">{{ $a?->tapped_at ? $a->tapped_at->copy()->setTimezone($tz)->format('H:i') : '' }}{{ $a?->late_minutes ? ' (+' . $a->late_minutes . ')' : '' }}</td>
                                    <td>
                                        @if ($ubah)
                                            <select name="status[{{ $s->id }}]" class="form-control form-control-sm" style="width:130px">
                                                <option value="">{{ $a ? '' : 'belum' }}</option>
                                                @foreach ($C::STATUS as $kk => $v)<option value="{{ $kk }}" @selected($a?->status === $kk)>{{ $v }}</option>@endforeach
                                            </select>
                                        @else
                                            {!! $a ? '<span class="badge badge-' . ($warna[$a->status] ?? 'light') . '">' . e($a->status) . '</span>' : '<span class="text-muted">belum</span>' !!}
                                        @endif
                                    </td>
                                    @if ($ubah)<td><input type="text" name="catatan[{{ $s->id }}]" class="form-control form-control-sm" maxlength="255" value="{{ $a?->notes }}"></td>@endif
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted py-4">Belum ada peserta pada tanggal ini.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                @if ($ubah && $peserta->isNotEmpty())
                    <div class="card-footer text-right"><button class="btn btn-primary">Simpan kehadiran</button></div>
                @endif
            </div>
        </form>
        <small class="text-muted">Tap kartu di alat kegiatan tercatat otomatis. Untuk kegiatan wajib, yang belum tercatat setelah sesi selesai otomatis alpa (atau izin/sakit bila ada izin sekolah disetujui).</small>
    @endif
@endsection
