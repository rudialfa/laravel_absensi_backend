@extends('layouts.tenant')
@section('title', 'Laporan Bulanan ' . ($r['user']['name'] ?? ''))
@php $c = $r['context'] ?? []; $a = $c['attendance'] ?? []; $bulan = sprintf('%04d-%02d', $r['year'] ?? now()->year, $r['month'] ?? now()->month); @endphp
@section('header-action')<a href="{{ route('hr.reports.monthly.index', ['bulan' => $bulan]) }}" class="btn btn-outline-secondary">&laquo; Daftar</a>@endsection
@section('main')
    @include('pages.hr.reports._tabs')
    <div class="row">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header"><h4>{{ $r['period_label'] }}</h4><div class="card-header-action"><span class="badge badge-primary">{{ $r['status_label'] }}</span></div></div>
                <div class="card-body">
                    @foreach (['target' => 'Target', 'achievement' => 'Capaian', 'problem' => 'Kendala', 'solution' => 'Solusi'] as $k => $l)
                        <h6>{{ $l }}</h6><p style="white-space:pre-line">{{ $r[$k] ?: '–' }}</p>
                    @endforeach
                    @if ($r['attachment_url'])<a href="{{ $r['attachment_url'] }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary"><i class="fas fa-paperclip"></i> Lampiran</a>@endif
                    @if ($r['status'] !== 'submitted')
                        <hr><p class="mb-0">Dinilai {{ $r['approved_by']['name'] ?? '–' }} · {{ $r['approved_at'] }}@if ($r['status'] === 'approved') · nilai <b>{{ $r['score'] }}</b>@endif</p>
                        @if ($r['approval_note'])<p class="small text-muted">{{ $r['approval_note'] }}</p>@endif
                    @endif
                </div>
            </div>
            @if (! empty($r['can_approve']))
                <div class="card">
                    <div class="card-header"><h4>Penilaian</h4></div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('hr.reports.monthly.approve', $r['id']) }}" class="mb-4">@csrf
                            <div class="form-row">
                                <div class="col-md-3 mb-2"><label class="small mb-1">Nilai (0–100)</label><input type="number" name="score" class="form-control" min="0" max="100" step="0.01" value="{{ old('score') }}" required></div>
                                <div class="col-md-9 mb-2"><label class="small mb-1">Catatan</label><input type="text" name="note" class="form-control" maxlength="1000"></div>
                            </div>
                            <button class="btn btn-success btn-block"><i class="fas fa-check"></i> Setujui</button>
                        </form>
                        <form method="POST" action="{{ route('hr.reports.monthly.reject', $r['id']) }}">@csrf
                            <input type="text" name="note" class="form-control mb-2" placeholder="Alasan penolakan / yang perlu diperbaiki (wajib)" required minlength="3" maxlength="1000">
                            <button class="btn btn-danger btn-block" onclick="return confirm('Tolak laporan ini? Karyawan bisa memperbaiki & mengirim ulang.')"><i class="fas fa-times"></i> Tolak</button>
                        </form>
                    </div>
                </div>
            @endif
        </div>
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h4>Data pendukung bulan ini</h4></div>
                <div class="card-body">
                    <table class="table table-sm mb-0">
                        <tr><td>Hadir</td><td class="text-right">{{ $a['hadir'] ?? 0 }} hari</td></tr>
                        <tr><td>Terlambat</td><td class="text-right">{{ $a['terlambat'] ?? 0 }} kali ({{ $a['total_late_minutes'] ?? 0 }} mnt)</td></tr>
                        <tr><td>Izin / cuti disetujui</td><td class="text-right">{{ $c['izin_approved'] ?? 0 }} / {{ $c['cuti_approved'] ?? 0 }}</td></tr>
                        <tr><td>Lembur</td><td class="text-right">{{ $a['total_overtime_min'] ?? 0 }} mnt</td></tr>
                        <tr><td>Laporan harian tercapai</td><td class="text-right">{{ $c['daily_reports']['achieved'] ?? 0 }} / {{ $c['daily_reports']['total'] ?? 0 }} ({{ $c['daily_reports']['achievement_rate'] ?? 0 }}%)</td></tr>
                    </table>
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h4>Nilai sebelumnya</h4></div>
                <div class="card-body p-0"><table class="table table-sm mb-0"><tbody>
                    @forelse ($r['history'] ?? [] as $h)
                        <tr><td><a href="{{ route('hr.reports.monthly.show', $h['id']) }}">{{ $h['period_label'] }}</a></td><td>{{ \App\Models\MonthlyReport::STATUS_LABELS[$h['status']] ?? $h['status'] }}</td><td class="text-right">{{ $h['status'] === 'approved' ? $h['score'] : '–' }}</td></tr>
                    @empty
                        <tr><td class="text-muted text-center py-3">Belum ada.</td></tr>
                    @endforelse
                </tbody></table></div>
            </div>
        </div>
    </div>
@endsection
