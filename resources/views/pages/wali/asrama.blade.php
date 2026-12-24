{{-- C11: izin asrama (keluar / pulang), sama dengan aplikasi HP wali --}}
@extends('pages.wali._layout')
@section('title', 'Izin Asrama')
@section('main')
    @include('pages.wali._tab', ['aktif' => 'asrama'])
    @if (! $kunci)
        <div class="row">
            <div class="col-lg-4">
                <div class="card"><div class="card-header"><h4>Ajukan izin asrama</h4></div><div class="card-body">
                    <form method="POST" action="{{ route('wali.web.child.boarding.store', $a['id']) }}">
                        @csrf
                        <div class="form-group"><label>Jenis</label>
                            <select name="type" class="form-control" required>
                                @foreach ($jenis as $j)<option value="{{ $j }}" @selected(old('type') === $j)>{{ $j === 'pulang' ? 'Pulang ke rumah' : 'Keluar sebentar' }}</option>@endforeach
                            </select></div>
                        <div class="form-group"><label>Berangkat</label><input type="datetime-local" name="depart_at" class="form-control" value="{{ old('depart_at') }}" required></div>
                        <div class="form-group"><label>Kembali paling lambat</label><input type="datetime-local" name="return_due_at" class="form-control" value="{{ old('return_due_at') }}" required></div>
                        <div class="form-group"><label>Penjemput <small class="text-muted">(opsional)</small></label><input type="text" name="pickup_name" class="form-control" maxlength="100" value="{{ old('pickup_name') }}"></div>
                        <div class="form-group"><label>Alasan</label><textarea name="reason" class="form-control" rows="3" maxlength="1000" required>{{ old('reason') }}</textarea></div>
                        <button class="btn btn-primary btn-block"><i class="fas fa-paper-plane"></i> Kirim ke asrama</button>
                    </form>
                </div></div>
            </div>
            <div class="col-lg-8">
                <div class="card"><div class="card-header"><h4>Riwayat izin asrama</h4></div><div class="card-body p-0"><div class="table-responsive">
                    <table class="table table-sm table-striped mb-0 tw-table">
                        <thead><tr><th>Berangkat</th><th>Kembali</th><th>Alasan</th><th>Status</th><th></th></tr></thead>
                        @forelse ($isi as $x)
                            <tr>
                                <td class="small">{{ \Illuminate\Support\Carbon::parse($x['depart_at'])->format('d/m/Y H:i') }}<div class="text-muted">{{ $x['type'] === 'pulang' ? 'Pulang' : 'Keluar' }}</div></td>
                                <td class="small">{{ \Illuminate\Support\Carbon::parse($x['return_due_at'])->format('d/m/Y H:i') }}@if ($x['in_at'])<div class="text-muted">Tiba {{ \Illuminate\Support\Carbon::parse($x['in_at'])->format('d/m/Y H:i') }}</div>@endif
                                    @if ($x['late_minutes'] > 0)<div class="text-warning">terlambat {{ $x['late_minutes'] }} menit</div>@endif</td>
                                <td class="wrap small">{{ $x['reason'] }}@if ($x['pickup_name'])<div class="text-muted">Penjemput: {{ $x['pickup_name'] }}</div>@endif
                                    @if ($x['decision_note'])<div class="text-muted">Asrama: {{ $x['decision_note'] }}</div>@endif</td>
                                <td>@include('pages.wali._status', ['s' => $x['status']])</td>
                                <td>@if ($x['mine'] && $x['status'] === 'menunggu')
                                    <form method="POST" action="{{ route('wali.web.child.boarding.cancel', [$a['id'], $x['id']]) }}" onsubmit="return confirm('Batalkan izin asrama ini?')">@csrf
                                        <button class="btn btn-sm btn-outline-danger">Batalkan</button></form>
                                @endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-4">Belum ada izin asrama.</td></tr>
                        @endforelse
                    </table>
                </div></div></div>
            </div>
        </div>
    @endif
@endsection
