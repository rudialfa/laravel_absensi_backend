{{-- C10: izin santri --}}
@extends('layouts.tenant')
@section('title', 'Izin')
@section('main')
    <div class="row">
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header"><h4>Ajukan izin</h4></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('santri.web.izin.store') }}" enctype="multipart/form-data">
                        @csrf
                        <div class="form-group"><label>Tanggal</label><input type="date" name="date_permission" class="form-control" value="{{ old('date_permission', now()->toDateString()) }}" required></div>
                        <div class="form-group"><label>Alasan</label><textarea name="reason" class="form-control" rows="3" maxlength="500" required>{{ old('reason') }}</textarea></div>
                        <div class="form-group"><label>Lampiran <small class="text-muted">(JPG/PNG, maks 2 MB, opsional)</small></label><input type="file" name="image" accept="image/jpeg,image/png" class="form-control-file"></div>
                        <button class="btn btn-primary btn-block"><i class="fas fa-paper-plane"></i> Ajukan ke ustadz</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-8">
            <div class="card"><div class="card-body p-0"><div class="table-responsive">
                <table class="table table-sm table-striped mb-0 tw-table">
                    <thead><tr><th>Tanggal</th><th>Alasan</th><th>Status</th><th></th></tr></thead>
                    @forelse ($isi as $x)
                        <tr>
                            <td class="small">{{ ! empty($x['date_permission']) ? \Illuminate\Support\Carbon::parse($x['date_permission'])->format('d/m/Y') : '' }}</td>
                            <td class="wrap small">{{ $x['reason'] ?? '' }}@if (! empty($x['image'])) <a href="{{ asset($x['image']) }}" target="_blank" rel="noopener"><i class="fas fa-paperclip"></i></a> @endif
                                @if (! empty($x['approval_note']))<div class="text-muted">Ustadz: {{ $x['approval_note'] }}</div>@endif</td>
                            <td>@include('pages.santri._status', ['s' => $x['status_label'] ?? 'pending'])</td>
                            <td>@if (($x['status_label'] ?? '') !== 'approved')
                                <form method="POST" action="{{ route('santri.web.izin.cancel', $x['id']) }}" onsubmit="return confirm('Batalkan izin ini?')">@csrf<button class="btn btn-sm btn-light text-danger" title="Batalkan"><i class="fas fa-times"></i></button></form>
                            @endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-5">Belum ada pengajuan izin.</td></tr>
                    @endforelse
                </table>
            </div></div></div>
            @include('pages.hr._pager', ['hal' => $hal])
        </div>
    </div>
@endsection
