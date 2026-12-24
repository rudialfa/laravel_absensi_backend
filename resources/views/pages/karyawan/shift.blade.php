{{-- C7: jadwal shift 14 hari & hari libur perusahaan --}}
@extends('layouts.tenant')
@section('title', 'Shift & Hari Libur')
@php $jam = fn ($v) => $v ? substr((string) $v, 0, 5) : '–'; $sumber = ['override' => 'shift khusus', 'group_assignment' => 'grup shift', 'default_shift' => 'shift bawaan', 'none' => 'jam kantor']; @endphp
@section('main')
    <div class="row">
        <div class="col-lg-7"><div class="card">
            <div class="card-header"><h4>Shift 14 hari ke depan</h4></div>
            <div class="card-body p-0"><table class="table table-sm mb-0">
                @foreach ($jadwal as $j)
                    @php $s = (array) ($j['shift'] ?? []); @endphp
                    <tr class="{{ ($j['date'] ?? '') === now()->toDateString() ? 'table-primary' : '' }}">
                        <td>{{ \Illuminate\Support\Carbon::parse($j['date'])->translatedFormat('l, d M') }}</td>
                        <td><b>{{ $s['name'] ?? 'Jam kantor' }}</b> {{ isset($s['start_time']) ? $jam($s['start_time']) . ' – ' . $jam($s['end_time'] ?? null) : '' }}</td>
                        <td class="small text-muted">{{ $sumber[$j['source'] ?? 'none'] ?? '' }}{{ ! empty($j['meta']['shift_group_name']) ? ' · ' . $j['meta']['shift_group_name'] : '' }}</td>
                    </tr>
                @endforeach
            </table></div>
        </div></div>
        <div class="col-lg-5"><div class="card">
            <div class="card-header"><h4>Hari libur {{ now()->year }}</h4></div>
            <div class="card-body p-0"><table class="table table-sm mb-0">
                @forelse ($libur as $l)
                    <tr><td>{{ \Illuminate\Support\Carbon::parse($l['start_date'])->translatedFormat('d M') }}@if (($l['end_date'] ?? null) && $l['end_date'] !== $l['start_date']) – {{ \Illuminate\Support\Carbon::parse($l['end_date'])->translatedFormat('d M') }}@endif</td><td>{{ $l['name'] ?? '' }}</td></tr>
                @empty
                    <tr><td class="text-center text-muted py-3">Belum ada hari libur.</td></tr>
                @endforelse
            </table></div>
        </div></div>
    </div>
@endsection
