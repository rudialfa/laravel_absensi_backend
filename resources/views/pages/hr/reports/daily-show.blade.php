@extends('layouts.tenant')
@section('title', 'Laporan Harian ' . ($r['user']['name'] ?? ''))
@section('header-action')<a href="{{ route('hr.reports.index', ['tanggal' => $r['date']]) }}" class="btn btn-outline-secondary">&laquo; Kembali</a>@endsection
@section('main')
    @include('pages.hr.reports._tabs')
    <div class="row">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header"><h4>{{ $r['date_label'] }}</h4></div>
                <div class="card-body">
                    <h6>Target pagi</h6><p style="white-space:pre-line">{{ $r['target'] }}</p>
                    <h6>Capaian sore</h6><p style="white-space:pre-line">{{ $r['achievement'] ?? 'Belum diisi.' }}</p>
                    @if ($r['achievement'] !== null)
                        <p>Status: <b>{{ $r['is_achieved'] ? 'Tercapai' : 'Tidak tercapai' }}</b></p>
                        @if (! $r['is_achieved'] && $r['reason_not_achieved'])<h6>Alasan</h6><p style="white-space:pre-line">{{ $r['reason_not_achieved'] }}</p>@endif
                    @endif
                    @if ($r['attachment_url'])<a href="{{ $r['attachment_url'] }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary"><i class="fas fa-paperclip"></i> Lampiran</a>@endif
                    <p class="small text-muted mt-3 mb-0">Diisi pagi {{ $r['submitted_morning_at'] }} · diperbarui {{ $r['updated_at'] }}</p>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h4>Absen hari itu</h4></div>
                <div class="card-body">@if ($absen) Masuk {{ substr((string) $absen->time_in, 0, 5) ?: '–' }} · Pulang {{ substr((string) $absen->time_out, 0, 5) ?: '–' }}@if ($absen->late_minutes) · telat {{ $absen->late_minutes }} mnt @endif @else <span class="text-muted">Tidak ada absen.</span>@endif</div>
            </div>
            <div class="card">
                <div class="card-header"><h4>Laporan sebelumnya</h4></div>
                <div class="card-body p-0"><table class="table table-sm mb-0"><tbody>
                    @forelse ($riwayat as $h)
                        <tr><td class="small"><a href="{{ route('hr.reports.daily.show', $h['id']) }}">{{ $h['date_label'] }}</a></td>
                            <td>@if ($h['achievement'] === null)<span class="badge badge-warning">Menunggu sore</span>@elseif ($h['is_achieved'])<span class="badge badge-success">Tercapai</span>@else<span class="badge badge-danger">Tidak</span>@endif</td></tr>
                    @empty
                        <tr><td class="text-muted text-center py-3">Belum ada.</td></tr>
                    @endforelse
                </tbody></table></div>
            </div>
        </div>
    </div>
@endsection
