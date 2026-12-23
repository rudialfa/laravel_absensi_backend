@extends('layouts.tenant')
@section('title', 'Rekap Posisi Ngaji')
@section('header-action')
    <a href="{{ route('pondok.web.mutabaah.index') }}" class="btn btn-outline-secondary">&laquo; Mutaba'ah</a>
@endsection
@section('main')
    <ul class="nav nav-pills mb-3">
        @foreach (\App\Models\MutabaahYaumiyah::SEMUA_KITAB as $k)
            <li class="nav-item"><a class="nav-link {{ $kitab === $k ? 'active' : '' }}" href="{{ route('pondok.web.mutabaah.rekap', ['kitab' => $k]) }}">{{ ucfirst($k) }}</a></li>
        @endforeach
    </ul>
    @if ($pesan)<div class="alert alert-warning">{{ $pesan }}</div>@endif
    @if ($perJilid)
        <p>Jumlah santri per jilid: @foreach ($perJilid as $j => $n)<span class="badge badge-light mr-1">Jilid {{ $j }}: {{ $n }}</span>@endforeach</p>
    @endif
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>Santri</th><th>Posisi terakhir</th><th>Nilai</th><th>Halaman berikutnya</th><th>Tanggal</th><th>Paraf</th></tr></thead>
                    <tbody>
                    @forelse ($rows as $r)
                        <tr>
                            <td>@if (! empty($r['santri']['id']))<a href="{{ route('pondok.web.mutabaah.card', $r['santri']['id']) }}">{{ $r['santri']['name'] }}</a>@endif</td>
                            <td>{{ $r['posisi_terakhir'] }}</td><td>{{ $r['keterangan'] }} <span class="small text-muted">{{ $r['is_lanjut'] ? 'lanjut' : 'ulang' }}</span></td>
                            <td>{{ $r['halaman_berikutnya'] }}</td><td>{{ \Carbon\Carbon::parse($r['tanggal_terakhir'])->format('d/m/Y') }}</td>
                            <td>{!! $r['sudah_paraf'] ? '<i class="fas fa-check text-success"></i>' : '–' !!}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">Belum ada catatan {{ $kitab }}.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
