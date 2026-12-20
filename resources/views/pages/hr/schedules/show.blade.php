@extends('layouts.tenant')
@section('title', $s['title'])
@php $st = ['invited' => ['Diundang', 'badge-light'], 'accepted' => ['Menerima', 'badge-success'], 'declined' => ['Menolak', 'badge-danger']]; @endphp
@section('header-action')
    <a href="{{ route('hr.schedules.index') }}" class="btn btn-outline-secondary">&laquo; Daftar</a>
    @if ($s['status'] === 'upcoming')<a href="{{ route('hr.schedules.edit', $s['id']) }}" class="btn btn-primary"><i class="fas fa-edit"></i> Ubah</a>@endif
@endsection
@section('main')
    <div class="row">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header"><h4>{{ $s['type_label'] }}</h4><div class="card-header-action"><span class="badge badge-primary">{{ $s['status_label'] }}</span></div></div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-4">Waktu</dt><dd class="col-8">{{ $s['date_label'] }}, {{ $s['time_label'] }}</dd>
                        <dt class="col-4">Untuk</dt><dd class="col-8">{{ $s['user']['name'] ?? '–' }}</dd>
                        <dt class="col-4">Tempat</dt><dd class="col-8">{{ $s['location']['name'] ?? '–' }}</dd>
                        @if ($s['is_recurring'])<dt class="col-4">Berulang</dt><dd class="col-8">{{ ['daily' => 'Setiap hari', 'weekly' => 'Setiap minggu', 'monthly' => 'Setiap bulan'][$s['recurrence_type']] ?? $s['recurrence_type'] }} s/d {{ $s['recurrence_end_date'] }}</dd>@endif
                        <dt class="col-4">Pengingat</dt><dd class="col-8">{{ collect($s['reminder_offsets'])->map(fn ($m) => \App\Http\Controllers\Web\Hr\HrScheduleController::PENGINGAT[$m] ?? $m . ' menit')->implode(', ') ?: '–' }}</dd>
                        <dt class="col-4">Keterangan</dt><dd class="col-8" style="white-space:pre-line">{{ $s['description'] ?: '–' }}</dd>
                        <dt class="col-4">Dibuat oleh</dt><dd class="col-8">{{ $s['creator']['name'] ?? '–' }} · {{ $s['created_at'] }}</dd>
                    </dl>
                </div>
                <div class="card-footer d-flex flex-wrap" style="gap:.5rem">
                    @if ($s['status'] === 'upcoming')
                        <form method="POST" action="{{ route('hr.schedules.status', $s['id']) }}">@csrf<input type="hidden" name="status" value="done"><button class="btn btn-success btn-sm"><i class="fas fa-check"></i> Tandai selesai</button></form>
                        <form method="POST" action="{{ route('hr.schedules.status', $s['id']) }}">@csrf<input type="hidden" name="status" value="canceled"><button class="btn btn-warning btn-sm" onclick="return confirm('Batalkan jadwal? Pemilik & peserta diberi tahu.')"><i class="fas fa-ban"></i> Batalkan</button></form>
                    @endif
                    <form method="POST" action="{{ route('hr.schedules.destroy', $s['id']) }}" class="ml-auto">@csrf @method('DELETE')<button class="btn btn-outline-danger btn-sm" onclick="return confirm('Hapus jadwal ini?')"><i class="fas fa-trash"></i> Hapus</button></form>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h4>Peserta ({{ $s['participant_counts']['total'] ?? 0 }})</h4></div>
                <div class="card-body p-0">
                    <table class="table table-sm mb-0 tw-table"><tbody>
                    @forelse ($s['participants'] ?? [] as $p)
                        <tr>
                            <td>{{ $p['user']['name'] ?? '–' }}@if ($p['note'])<div class="small text-muted">{{ $p['note'] }}</div>@endif</td>
                            <td><span class="badge {{ $st[$p['status']][1] ?? 'badge-light' }}">{{ $st[$p['status']][0] ?? $p['status'] }}</span></td>
                            <td class="text-right">
                                <form method="POST" action="{{ route('hr.schedules.participants.destroy', [$s['id'], $p['user_id']]) }}">@csrf @method('DELETE')
                                    <button class="btn btn-sm btn-outline-danger" title="Hapus peserta"><i class="fas fa-times"></i></button></form>
                            </td>
                        </tr>
                    @empty
                        <tr><td class="text-center text-muted py-3">Belum ada peserta lain.</td></tr>
                    @endforelse
                    </tbody></table>
                </div>
                @if ($s['status'] === 'upcoming' && $calon->isNotEmpty())
                    <div class="card-footer">
                        <form method="POST" action="{{ route('hr.schedules.participants.store', $s['id']) }}">
                            @csrf
                            <div class="border rounded p-2 mb-2" style="max-height:220px;overflow:auto">
                                @foreach ($calon as $k)
                                    <div class="custom-control custom-checkbox"><input type="checkbox" class="custom-control-input" id="tp-{{ $k->id }}" name="participants[]" value="{{ $k->id }}"><label class="custom-control-label" for="tp-{{ $k->id }}">{{ $k->name }}</label></div>
                                @endforeach
                            </div>
                            <button class="btn btn-primary btn-sm btn-block"><i class="fas fa-user-plus"></i> Undang</button>
                        </form>
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
