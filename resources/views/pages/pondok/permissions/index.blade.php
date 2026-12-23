@extends('layouts.tenant')
@section('title', 'Izin Santri')
@php $C = \App\Http\Controllers\Web\Pondok\PondokPermissionController::class; @endphp
@section('header-action')
    <a href="{{ route('pondok.web.permissions.pdf', ['status' => $status, 'q' => $q]) }}" class="btn btn-danger"><i class="fas fa-file-pdf"></i> PDF</a>
@endsection
@section('main')
    <ul class="nav nav-pills mb-3">
        @foreach ($C::STATUS as $k => $v)
            <li class="nav-item"><a class="nav-link {{ $status === $k ? 'active' : '' }}" href="{{ route('pondok.web.permissions.index', ['status' => $k]) }}">{{ $v }}@if ($k === 'pending' && $menunggu) <span class="badge badge-warning">{{ $menunggu }}</span>@endif</a></li>
        @endforeach
    </ul>
    <div class="card">
        <div class="card-body pb-2">
            <form class="form-row" method="GET"><input type="hidden" name="status" value="{{ $status }}">
                <div class="col-md-5 mb-2"><input type="text" name="q" class="form-control" value="{{ $q }}" placeholder="Cari nama santri / alasan"></div>
                <div class="col-md-4 mb-2"><select name="kelas" class="form-control"><option value="">Semua kelas</option>
                    @foreach ($kelas as $k)<option value="{{ $k }}" @selected(request('kelas') === $k)>{{ $k }}</option>@endforeach</select></div>
                <div class="col-md-3 mb-2"><button class="btn btn-primary btn-block">Cari</button></div>
            </form>
        </div>
    </div>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>Santri</th><th>Tanggal izin</th><th>Alasan</th><th>Foto</th><th>Diajukan</th><th>Status</th><th style="min-width:170px"></th></tr></thead>
                    <tbody>
                    @forelse ($rows as $p)
                        <tr>
                            <td>@if ($p->user)<a href="{{ route('pondok.web.santri.show', $p->user_id) }}">{{ $p->user->name }}</a><div class="small text-muted">{{ $p->user->department }}</div>@endif</td>
                            <td>{{ \Carbon\Carbon::parse($p->date_permission)->format('d/m/Y') }}{{ $p->end_date && \Carbon\Carbon::parse($p->end_date)->toDateString() !== \Carbon\Carbon::parse($p->date_permission)->toDateString() ? ' – ' . \Carbon\Carbon::parse($p->end_date)->format('d/m/Y') : '' }}</td>
                            <td class="wrap small">{{ $p->reason }}</td>
                            <td>@if ($p->image)<a href="{{ asset($p->image) }}" target="_blank" rel="noopener">lihat</a>@endif</td>
                            <td class="small">{{ $p->created_at?->format('d/m H:i') }}</td>
                            <td>@include('pages.pondok.permissions._status', ['v' => $p->is_approved])</td>
                            <td class="text-right">
                                @if ($p->is_approved === null)
                                    <form method="POST" action="{{ route('pondok.web.permissions.decide', $p->id) }}" class="d-inline">@csrf
                                        <input type="hidden" name="kembali_status" value="{{ $status }}">
                                        <button name="setuju" value="1" class="btn btn-sm btn-success">Setujui</button>
                                        <button name="setuju" value="0" class="btn btn-sm btn-outline-danger" onclick="return confirm('Tolak izin ini?')">Tolak</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">Tidak ada izin.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @include('pages.hr._pager', ['hal' => ['sekarang' => $rows->currentPage(), 'akhir' => $rows->lastPage(), 'total' => $rows->total()]])
@endsection
